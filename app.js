/**
 * Agapornis Gene-Forge v6.8
 * メインアプリケーション JavaScript
 * 11言語対応（文言は lang.php の T と、各ファイルの表）
 */

// ========================================
// 多言語サポート
// ========================================
// Note: LANG (language code string like 'ja') is defined in index.php
// T_DICT holds the translation dictionary
let T_DICT = {};

function initLang(dict) {
    T_DICT = dict || {};
    // Also ensure window.T is set for compatibility
    if (!window.T) window.T = T_DICT;

}

function t(key) {
    return T_DICT[key] || window.T?.[key] || key;
}

/**
 * v7.3.20: 鳥の表現型表示名を動的に取得
 * observed.baseColor（色キー）から現在の言語でラベルを生成
 * キャッシュされたphenotypeではなく、常に現在の言語設定を使用
 */
function getPhenotypeDisplay(bird) {
    // observed.baseColorがあれば、それを動的に翻訳
    if (bird.observed?.baseColor && typeof keyToLabel === 'function') {
        return keyToLabel(bird.observed.baseColor);
    }
    // フォールバック: 保存済みのphenotypeを使用
    return BirdDB.phenotypeLabel(bird) || '?';
}

// ========================================
// タブ切替
// ========================================
/** 機能の画面を開く。開いた画面は URL の # に残すので、「戻る」・再読み込み・言語の切り替えで同じ画面に戻る */
function showTab(tabId, fromHistory = false) {
    const tab = document.getElementById(tabId);
    if (!tab || !tab.classList.contains('tab-content')) return;
    const changed = !tab.classList.contains('active');
    document.querySelectorAll('.tab-content').forEach(x => x.classList.toggle('active', x === tab));
    markActiveCard();
    if (changed && !fromHistory) history.pushState(null, '', '#' + tabId);
    shownUrl = location.href;
    // v7.3.11: スクロールを復元
    if (!fromHistory) setTimeout(() => tab.scrollIntoView({ behavior: 'smooth', block: 'start' }), 50);
    if (tabId === 'family' && typeof FamilyMap !== 'undefined' && FamilyMap.showStale) FamilyMap.showStale();
    if (tabId === 'birddb') {
        refreshBirdList();
        refreshDBSelectors();
    }
}

/** いま開いている機能のカードに印を付ける */
function markActiveCard() {
    const active = document.querySelector('.tab-content.active')?.id;
    document.querySelectorAll('.guide-item[data-tab]').forEach(card => {
        const on = card.dataset.tab === active;
        card.classList.toggle('active', on);
        if (on) card.setAttribute('aria-current', 'page'); else card.removeAttribute('aria-current');
    });
}

/** URL の # が指す画面を開く（# が無い・計算結果の位置なら、ページを開いたときの画面） */
let initialTab = null;
let shownUrl = location.href;   // いま出している画面の URL
function showTabFromUrl() {
    const id = location.hash.slice(1), el = document.getElementById(id);
    showTab(el?.classList.contains('tab-content') ? id : (el?.closest('.tab-content')?.id || initialTab), true);
}
window.addEventListener('popstate', () => {
    // 確認の窓やモーダルが開いているときの「戻る」は、それを閉じるだけ（入力の途中なら × と同じく聞く）。後ろの画面は動かさない
    const asking = document.querySelector('.custom-confirm-overlay'), modal = [...document.querySelectorAll('.modal.active')].pop();
    if (asking || modal) {
        history.pushState(null, '', shownUrl);
        if (asking) asking.dismiss(); else modal.querySelector('.modal-close')?.click();
        return;
    }
    showTabFromUrl();
});

// ========================================
// トースト通知
// ========================================
function showToast(msg, type = 'info') {
    const toast = document.createElement('div');
    toast.className = 'toast';
    if (type === 'error') toast.classList.add('toast-error');
    else if (type === 'success') toast.classList.add('toast-success');
    toast.setAttribute('role', type === 'error' ? 'alert' : 'status');
    toast.textContent = msg;
    let stack = document.getElementById('toasts');   // 続けて出た知らせは積む（以前は重なって、前の文が読めなかった）
    if (!stack) { stack = document.createElement('div'); stack.id = 'toasts'; document.body.appendChild(stack); }
    // 同じ文が出ていれば、出し直す
    [...stack.children].filter(el => el.textContent === toast.textContent).forEach(el => el.remove());
    stack.appendChild(toast);
    setTimeout(() => toast.classList.add('show'), 10);
    setTimeout(() => {
        toast.classList.remove('show');
        setTimeout(() => toast.remove(), 300);
    }, type === 'error' ? 6000 : msg.includes('\n') ? 5000 : 2000);   // 直し方を書いたエラーは、読み終わる前に消さない
}

// ========================================
// モーダル（登録・血統書・家系図の入力）のキーボード操作
// ========================================
/**
 * フォーカスの場所の目印。一覧や家系図は描き直すと要素が入れ替わるので、同じ欄・同じボタンを探し直して戻す
 * （以前はページの先頭に落ち、キーボードでは最初からやり直しだった）
 */
function focusKey(el) {
    if (!el || el === document.body) return null;
    if (el.id) return '#' + CSS.escape(el.id);
    const place = el.closest('[data-position], [data-id]'), attr = place && (place.dataset.position ? 'position' : 'id');
    const at = place ? `[data-${attr}="${CSS.escape(place.dataset[attr])}"]` : '';
    if (place === el) return at;
    if (at && el.dataset.act) return `${at} [data-act="${el.dataset.act}"]`;
    const cls = ['card-body', 'child-body', 'del', 'act-btn', 'target-select-btn', 'child-target-btn'].find(c => el.classList.contains(c));
    if (cls && at) return `${at} .${cls}`;
    return el.getAttribute('onclick') ? `[onclick="${CSS.escape(el.getAttribute('onclick'))}"]` : null;
}
function restoreFocus(opener, key) {
    const el = opener?.isConnected ? opener : (key && document.querySelector(key)) || document.querySelector('.tab-content.active');
    if (!el) return;
    if (el.classList.contains('tab-content')) el.tabIndex = -1;
    el.focus({ preventScroll: true });
}

/** 開いたモーダルへフォーカスを移す（最初の欄ではなく枠に当てる: スマホで開くたびにキーボードを出さない）。閉じたときに戻す場所も覚える */
function focusModal(modal) {
    const box = modal.querySelector('.modal-content');
    if (!box) return;
    box.setAttribute('role', 'dialog');
    box.setAttribute('aria-modal', 'true');
    box.tabIndex = -1;
    if (!modal.contains(document.activeElement)) { modal._opener = document.activeElement; modal._openerKey = focusKey(document.activeElement); }
    const title = box.querySelector('.modal-header h2, .modal-header h3');
    if (title) { if (!title.id) title.id = modal.id + 'Heading'; box.setAttribute('aria-labelledby', title.id); }
    box.focus({ preventScroll: true });
}

/** 欄の見出し（.form-group の label）を、その欄に結ぶ: 読み上げで欄の名前が出て、見出しを押しても欄に入れる */
let labelSeq = 0;
function linkLabels(root) {
    root.querySelectorAll('.form-group').forEach(group => {
        const label = group.querySelector('label');
        const field = group.querySelector('select, textarea, input:not([type="hidden"])');
        if (!label || !field || label.control) return;
        if (!field.id) field.id = 'field_' + (++labelSeq);
        label.htmlFor = field.id;
    });
}

/** 閉じたモーダルを開いた場所へ、フォーカスを戻す */
function releaseModal(modal) {
    const opener = modal._opener, key = modal._openerKey;
    modal._opener = null;
    // 閉じたあとに一覧や家系図が描き直されることもあるので、描き終わってから戻す
    if (opener) { restoreFocus(opener, key); setTimeout(() => { if (document.activeElement === document.body) restoreFocus(opener, key); }, 0); }
}

/** Tab で、開いている画面（確認の窓・モーダル）の外へ出ない */
function keepFocusInDialog(e) {
    const box = document.querySelector('.custom-confirm-modal') || [...document.querySelectorAll('.modal.active .modal-content')].pop();
    if (!box) return;
    const items = [...box.querySelectorAll('button, select, textarea, input:not([type="hidden"]), summary, a[href]')].filter(el => !el.disabled && el.offsetParent);
    const first = items[0], last = items[items.length - 1], now = document.activeElement;
    if (!first) return;
    if (!box.contains(now) || (e.shiftKey ? now === first || now === box : now === last)) { e.preventDefault(); (e.shiftKey ? last : first).focus(); }
}

/** 入力の途中で閉じるときだけ、破棄してよいか聞く（入力したかは、開いてからの入力の有無で見る） */
function trackInput(modal) {
    modal._edited = false;
    if (!modal._tracked) { modal._tracked = true; modal.addEventListener('input', () => { modal._edited = true; }); }
}
async function confirmDiscard(modal) {
    return !modal || !modal._edited || customConfirm(t('discard_changes'));
}

document.addEventListener('keydown', e => {
    // Esc: いちばん手前のモーダルを × と同じ手順で閉じる。日本語の変換の取り消しと、確認ダイアログ（自分で Esc を受ける）には割り込まない
    if (e.key === 'Escape' && !e.isComposing && !document.querySelector('.custom-confirm-overlay')) {
        const open = [...document.querySelectorAll('.modal.active')].pop();
        if (open) open.querySelector('.modal-close')?.click();
        const more = !open && document.activeElement?.closest?.('details.fmap-more[open]');
        if (more) { more.open = false; more.querySelector('summary').focus(); }
    }
    if (e.key === 'Tab') keepFocusInDialog(e);
    // 機能のカード・家系図の個体の欄: Enter・Space でも開く
    if ((e.key === 'Enter' || e.key === ' ') && e.target.matches?.('[role="button"][tabindex]')) {
        e.preventDefault();
        e.target.click();
        // 機能のカード: 開いた画面の先頭へ移る
        if (e.target.matches('.guide-item[data-tab]')) restoreFocus(null, '#' + e.target.dataset.tab);
    }
});

// ========================================
// 個体DB管理
// ========================================
let currentEditBirdId = null;
let editedVersion = '';   // 編集を始めたときの記録の版（updatedAt）。保存のときに違えば、別のタブで変わっている

/** 個体の一覧。登録・編集・削除のあとも、絞り込みを保つ */
function refreshBirdList() {
    const stats = BirdDB.getStats();
    
    const statsEl = document.getElementById('dbStats');
    if (statsEl) {
        statsEl.innerHTML = `
            <div class="stat-card"><span class="stat-num">${stats.totalBirds}</span><span class="stat-label">${t('total_birds')}</span></div>
            <div class="stat-card"><span class="stat-num">${stats.males}</span><span class="stat-label">♂ ${t('males')}</span></div>
            <div class="stat-card"><span class="stat-num">${stats.females}</span><span class="stat-label">♀ ${t('females')}</span></div>
            <div class="stat-card"><span class="stat-num">${stats.lineages.length}</span><span class="stat-label">${t('lineages')}</span></div>
        `;
    }
    
    const lineageSelect = document.getElementById('birdFilterLineage');
    if (lineageSelect) {
        const currentVal = lineageSelect.value;
        lineageSelect.innerHTML = `<option value="">${t('all_lineage')}</option>`
            + stats.lineages.map(l => `<option value="${escapeHtml(l)}">${escapeHtml(l)}</option>`).join('');
        lineageSelect.value = stats.lineages.includes(currentVal) ? currentVal : '';
    }
    filterBirds();
}

/** 検索・性別・系統の欄に合う個体のカードを出す */
function filterBirds() {
    const listEl = document.getElementById('birdList');
    if (!listEl) return;
    const value = id => document.getElementById(id)?.value || '';
    const birds = BirdDB.searchBirds({ query: value('birdSearch').trim(), sex: value('birdFilterSex'), lineage: value('birdFilterLineage') });
    
    if (birds.length === 0) {
        const none = BirdDB.getAllBirds().length === 0;
        listEl.innerHTML = `<div class="empty-state"><div class="empty-icon">${none ? '🐣' : '🔍'}</div><p>${t(none ? 'no_birds' : 'no_match')}</p></div>`;
        return;
    }
    
    // 親の名前: 登録済みの親は、いまの名前（以前は登録したときの写しで、親の名前を直しても古い名前のままだった）
    const byId = new Map(BirdDB.getAllBirds().map(b => [b.id, b]));
    const parentName = (bird, side) => {
        const id = bird.pedigree?.[side] || bird[side]?.id, parent = byId.get(id) || bird[side];
        return parent?.name || parent?.code || id || '';
    };
    listEl.innerHTML = birds.map(bird => {
        const id = escapeHtml(bird.id), name = escapeHtml(bird.name || bird.code || '');
        const sire = escapeHtml(parentName(bird, 'sire')), dam = escapeHtml(parentName(bird, 'dam'));
        return `
        <div class="bird-card" data-id="${id}">
            <div class="bird-card-header">
                <span class="bird-name">${name}</span>
                <span class="bird-code">${escapeHtml(bird.code)}</span>
                <span class="sex-badge sex-${escapeHtml(bird.sex)}">${bird.sex === 'male' ? '♂' : bird.sex === 'female' ? '♀' : '?'}</span>
            </div>
            <div class="bird-phenotype">${escapeHtml(getPhenotypeDisplay(bird))}</div>
            <div class="bird-meta">
                ${bird.lineage ? `<span class="bird-lineage">${escapeHtml(bird.lineage)}</span>` : ''}
                ${bird.birthDate ? `<span class="bird-date">${escapeHtml(bird.birthDate)}</span>` : ''}
                ${sire ? `<span class="parent-info">${t('father')}: ${sire}</span>` : ''}
                ${dam ? `<span class="parent-info">${t('mother')}: ${dam}</span>` : ''}
            </div>
            <div class="bird-actions">
                <button type="button" class="btn btn-tiny" data-act="edit" aria-label="${name}: ${t('edit')}">✏️ ${t('edit')}</button>
                <button type="button" class="btn btn-tiny" data-act="pedigree" aria-label="${name}: ${t('pedigree')}">📜 ${t('pedigree')}</button>
                <button type="button" class="btn btn-tiny btn-danger" data-act="delete" aria-label="${name}: ${t('delete')}">🗑️ ${t('delete')}</button>
            </div>
        </div>`;
    }).join('');
}

document.addEventListener('click', e => {
    const button = e.target.closest?.('#birdList [data-act]');
    if (!button) return;
    const id = button.closest('[data-id]').dataset.id;
    ({ edit: editBird, pedigree: showPedigree, delete: deleteBird })[button.dataset.act](id);
});

function openBirdForm(birdId = null) {
    currentEditBirdId = birdId;
    editedVersion = (birdId && BirdDB.getBird(birdId)?.updatedAt) || '';
    const modal = document.getElementById('birdModal');
    const title = document.getElementById('birdModalTitle');
    const form = document.getElementById('birdForm');
    
    if (!modal || !form) return;
    
    document.getElementById('birdBirthDate').max = PedigreeGenerator.localDate(new Date());   // まだ来ていない日は選べない
    updateParentSelectors();
    fillColourField();
    generateGenotypeFields();
    phaseEstimate = null;
    // 親と羽色を変えたら相の推定をやり直す
    ['birdSire', 'birdDam'].forEach(id => { const el = document.getElementById(id); if (el) el.onchange = () => { refreshPedigreeFields(); estimatePhase(); }; });
    
    if (birdId) {
        title.textContent = t('edit');
        const bird = BirdDB.getBird(birdId);
        if (bird) {
            document.getElementById('birdName').value = bird.name;
            document.getElementById('birdCode').value = bird.code;
            document.getElementById('birdSex').value = bird.sex;
            document.getElementById('birdBirthDate').value = bird.birthDate || '';
            document.getElementById('birdLineage').value = bird.lineage || '';
            document.getElementById('birdNotes').value = bird.notes || '';
            document.getElementById('birdInbreedingGen').value = bird.inbreedingGen || 0;
            
            // 父・母: 血統欄にだけ書かれた親や、登録されていない親の ID も出す（以前は空欄になり、保存すると親が消えた）
            [['birdSire', 'sire'], ['birdDam', 'dam']].forEach(([id, side]) => {
                const el = document.getElementById(id), parent = bird.pedigree?.[side] || bird[side]?.id || '';
                if (parent && ![...el.options].some(o => o.value === parent)) el.add(new Option(bird[side]?.name || parent, parent));
                el.value = parent;
            });
            
            // 欄は、記録の性別の選択肢で作り直してから値を入れる
            generateGenotypeFields();
            if (bird.genotype) {
                // 欄ごとに座位の遺伝子型を読む（ハプロタイプ・旧キーも BirdDB.locusGenotype が読む）。「不明」と記録した座位は空欄
                const unknown = BirdDB.unknownLoci(bird) || [];
                UI_GENOTYPE_LOCI.forEach(config => {
                    const el = document.getElementById('geno_' + config.key);
                    if (el) el.value = unknown.includes(config.source) ? '' : BirdDB.locusGenotype(bird.genotype, config.source, bird.sex);
                });
                refreshPhaseFields(currentPhaseChoices(bird.genotype, bird.sex));
            }
            // 羽色の欄: 入力した羽色なら表示し、遺伝子型から導いた羽色なら「遺伝子型から導く」
            const colourEl = document.getElementById('birdColor');
            if (colourEl) colourEl.value = (bird.observed && bird.observed.source !== 'genotype' && bird.observed.baseColor) || '';
        }
    } else {
        title.textContent = t('register');
        form.reset();
        generateGenotypeFields();   // 前に開いた個体の性別の選択肢を残さない
        refreshPhaseFields({});
    }
    refreshPedigreeFields((birdId && BirdDB.getBird(birdId)?.pedigree) || BirdDB.createEmptyPedigree());
    
    modal.classList.add('active');
    modal.querySelector('.modal-content').scrollTop = 0;
    trackInput(modal);
    focusModal(modal);
}

/** × ・キャンセル・Esc: 入力の途中なら、破棄してよいか聞いてから閉じる */
async function requestCloseBirdForm() {
    if (await confirmDiscard(document.getElementById('birdModal'))) closeBirdForm();
}

/** 羽色（見た目）の欄。色の分類ごとに並べる。眼の色とダーク因子は、羽色と遺伝子型から決まるので欄を分けない */
function fillColourField() {
    const el = document.getElementById('birdColor');
    if (!el || el.options.length > 1 || typeof COLOR_GROUPED === 'undefined') return;
    el.innerHTML = `<option value="">${t('reg_color_from_genotype')}</option>` + Object.entries(COLOR_GROUPED).map(([category, keys]) =>
        `<optgroup label="${escapeHtml(CATEGORY_LABELS[category] || category)}">${keys.map(key => `<option value="${escapeHtml(key)}">${escapeHtml(keyToLabel(key))}</option>`).join('')}</optgroup>`).join('');
}

/** 選択肢・祖先の欄に出す個体の名前とコード */

/**
 * 祖先の欄に書かれた文字 → 個体の ID。登録済みなら、識別コード・名前・「名前 (コード)」のどれでもその個体につなぐ
 * （内部の ID は画面に出ないので、以前は見えているコードを入れても、登録済みの個体につながらなかった）。登録に無ければ書かれた文字のまま持つ
 */
function ancestorFromEntry(text) {
    const s = text.trim().toLowerCase(), birds = BirdDB.getAllBirds(), same = v => String(v || '').trim().toLowerCase() === s;
    if (!s) return null;
    const named = birds.filter(b => same(b.name));
    const found = birds.find(b => same(b.id)) || birds.find(b => same(birdTag(b))) || birds.find(b => same(b.code)) || (named.length === 1 ? named[0] : null);
    return found ? found.id : text.trim();
}

/** 登録画面の血統（父・母の欄と、祖父母・曾祖父母の欄）。祖父母以前は手で入力した個体か、登録済みの親の記録の写し */
function formPedigree() {
    const pedigree = BirdDB.createEmptyPedigree();
    BirdDB.withSnapshot(() => Object.keys(pedigree).forEach(k => {
        const el = document.getElementById({ sire: 'birdSire', dam: 'birdDam' }[k] || 'pedigree_' + k);
        if (!el) return;
        if (k === 'sire' || k === 'dam') pedigree[k] = el.value || null;
        else pedigree[k] = el.dataset.id && el.value === el.dataset.shown ? el.dataset.id : ancestorFromEntry(el.value);
    }));
    return pedigree;
}

/** 登録画面に出ている血統（父・母を選び直したとき、前の親の記録から写した祖先を外すために持つ） */
let shownPedigree = null;

/**
 * 祖父母・曾祖父母の欄を、保存済みの血統（stored）か、いま選んでいる父・母に合わせて書き直す。
 * 登録済みの親の記録にある祖先は、その記録の写しを出し、ここでは直せない（直すのは親の記録）
 */
function refreshPedigreeFields(stored) {
    const form = formPedigree();
    const base = stored ? { ...stored, sire: form.sire, dam: form.dam } : BirdDB.dropReplacedParent(form, shownPedigree);
    const merged = BirdDB.mergePedigree(base);
    const derived = BirdDB.buildPedigreeFromParents(merged.sire, merged.dam);
    Object.keys(merged).filter(k => k !== 'sire' && k !== 'dam').forEach(k => {
        const el = document.getElementById('pedigree_' + k);
        if (!el) return;
        const bird = merged[k] ? BirdDB.getBird(merged[k]) : null;
        const kept = !bird && merged[k] ? BirdDB.keptRef(merged[k]) : null;   // 登録から消した祖先は、内部の ID ではなく残っている名前で出す
        el.value = bird ? birdTag(bird) : kept ? birdTag(kept) : merged[k] || '';
        el.dataset.id = bird ? bird.id : kept ? merged[k] : '';
        el.dataset.shown = el.value;
        el.readOnly = !!derived[k];
        el.style.opacity = derived[k] ? '0.6' : '';
    });
    shownPedigree = merged;
}

/**
 * 交配結果の子を個体として登録する（結果の「見た目 × 性別」の組ごとのボタンから呼ぶ）。
 * 下書き（genetics.php の offspringRecordTemplate）: 組の子すべてで同じ座位は記録し、子によって違う座位は「不明」。
 * 相は、組の子すべてで同じハプロタイプなら確定として選び、違えば「不明」のまま。羽色・性別・DB から選んだ親も入れる。
 * 名前を付けて保存するのは使う人（保存の検証は saveBird と同じ）。
 */
function registerOffspring(btn) {
    let d;
    try { d = JSON.parse(btn.dataset.offspring || ''); } catch (e) { return; }
    if (!d || !d.record) return;
    if (typeof showTab === 'function') showTab('birddb');
    openBirdForm();
    document.getElementById('birdSex').value = d.sex === 'female' ? 'female' : 'male';
    updateGenotypeOptions();
    const rec = d.record;
    UI_GENOTYPE_LOCI.forEach(config => {
        const el = document.getElementById('geno_' + config.key);
        const v = (rec.genotype || {})[config.source];
        if (el) el.value = v && [...el.options].some(o => o.value === v) ? v : '';
    });
    const colourEl = document.getElementById('birdColor');
    if (colourEl) colourEl.value = d.colour || '';
    ['birdSire', 'birdDam'].forEach((id, i) => {
        const el = document.getElementById(id), want = i === 0 ? d.sire : d.dam;
        if (el && want && [...el.options].some(o => o.value === want)) el.value = want;
    });
    refreshPedigreeFields();
    // 確定した相: 下書きのハプロタイプが、相の並べ方の何番目かを選ぶ
    const genotype = formGenotype();
    Object.entries(rec.haplotypes || {}).forEach(([group, haps]) => {
        const [f1, f2] = BirdDB.HAPLOTYPE_FIELDS[group] || [];
        if (!f1) return;
        genotype[group] = { [f1]: haps[0], [f2]: haps[1] || null };
        genotype[BirdDB.PHASE_FLAGS[group]] = true;
    });
    refreshPhaseFields(currentPhaseChoices(genotype, d.sex));
}

function closeBirdForm() {
    const modal = document.getElementById('birdModal');
    if (modal) { modal.classList.remove('active'); releaseModal(modal); }
    currentEditBirdId = null;
}

function generateGenotypeFields() {
    const container = document.getElementById('genotypeFields');
    if (!container) return;

    const sex = document.getElementById('birdSex')?.value || 'male';

    // SSOT: Use global constants from genetics.php
    if (typeof GENOTYPE_OPTIONS === 'undefined' || typeof UI_GENOTYPE_LOCI === 'undefined') {
        console.warn('[App] GENOTYPE_OPTIONS or UI_GENOTYPE_LOCI not defined');
        return;
    }

    const loci = UI_GENOTYPE_LOCI.map(config => {
        const source = GENOTYPE_OPTIONS[config.source];
        let options;
        if (source.male && source.female) {
            // Sex-linked locus
            options = sex === 'male' ? source.male : source.female;
        } else {
            // Autosomal locus
            options = source.options;
        }
        return {
            key: config.key,
            label: (LOCI_MASTER[config.source]?.name || {})[LANG === 'ja' ? 'ja' : 'en'] || config.label,
            options: options
        };
    });

    // 座位ごとの欄。「不明」が既定（入力しない座位を野生型として保存しない）
    container.innerHTML = loci.map(locus => `
        <div class="form-group">
            <label class="form-label">${locus.label}</label>
            <select id="geno_${locus.key}" onchange="refreshPhaseFields()">
                <option value="">${t('unknown')}</option>
                ${locus.options.map(([val, label]) => `<option value="${val}">${label}</option>`).join('')}
            </select>
        </div>
    `).join('');
    linkLabels(container);
    refreshPhaseFields();
}

/** 登録画面の遺伝子型の欄を、座位キーの genotype にする（「不明」の座位は入れない） */
function formGenotype() {
    const genotype = {};
    UI_GENOTYPE_LOCI.forEach(config => {
        const el = document.getElementById('geno_' + config.key);
        if (el && el.value) genotype[config.source] = el.value;
    });
    return genotype;
}

/** 登録画面で「不明」のままの座位 */
function formUnknownLoci() {
    return UI_GENOTYPE_LOCI.filter(config => {
        const el = document.getElementById('geno_' + config.key);
        return el && !el.value;
    }).map(config => config.source);
}

/** 記録のハプロタイプが、相の並べ方の何番目にあたるか（相が未確定なら null） */
function currentPhaseChoices(genotype, sex) {
    const choices = {};
    Object.keys(BirdDB.HAPLOTYPE_FIELDS).forEach(group => {
        const [f1, f2] = BirdDB.HAPLOTYPE_FIELDS[group];
        const store = (genotype || {})[group];
        if (!store || !store[f1] || genotype[BirdDB.PHASE_FLAGS[group]] === false) { choices[group] = null; return; }
        // 並べ方の番号は、相の欄（refreshPhaseFields）と同じ座位ごとの値から数える。座位の値をハプロタイプにだけ持つ記録
        // （デモ・旧形式から移した記録）では、先に写さないと全座位が野生型に見え、確定した相が編集で「不明」に変わっていた
        const base = { ...genotype };
        (GenoData.linkageLoci(group) || []).forEach(l => { base[l] = BirdDB.locusGenotype(genotype, l, sex); });
        delete base[group];
        const { pairs } = BirdDB.linkedPairs(base, group, sex);
        const key = h => GenoData.haplotypeKey(group, h);
        const stored = [key(store[f1]), key(store[f2] || {})].sort().join('/');
        const idx = GenoData.phaseArrangements(group, pairs).findIndex(a => a.haps.map(key).sort().join('/') === stored);
        choices[group] = idx >= 0 ? idx : null;
    });
    return choices;
}

/**
 * 相の入力欄。連鎖する組でヘテロの座位が2つ以上あるときだけ、並べ方（各染色体が持つ変異アレル）を選ばせる。
 * 「不明」のまま保存すると、繁殖計画は並べ方の平均と幅を出す。
 */
function refreshPhaseFields(selected) {
    const container = document.getElementById('phaseFields');
    if (!container) return;
    const keep = selected || {}, marks = {};   // marks: 利用者が選んだ・推定が選んだ印（欄を作り直しても残す）
    if (!selected) {
        container.querySelectorAll('select[data-group]').forEach(el => { keep[el.dataset.group] = el.value === '' ? null : Number(el.value); marks[el.dataset.group] = { ...el.dataset }; });
    }
    const sex = document.getElementById('birdSex')?.value || 'male';
    const genotype = formGenotype();
    const lang = (typeof LANG !== 'undefined' && LANG === 'ja') ? 'ja' : 'en';
    const html = Object.keys(BirdDB.HAPLOTYPE_FIELDS).map(group => {
        const { pairs } = BirdDB.linkedPairs(genotype, group, sex);
        if (!pairs[0] || pairs[0].length === 1) return '';
        const arr = GenoData.phaseArrangements(group, pairs);
        if (arr.length < 2) return '';
        const loci = GenoData.linkageLoci(group);
        const label = loci.map(l => (LOCI_MASTER[l]?.name || {})[lang] || l).join('–');
        const sel = keep[group];
        return `<div class="form-group">
            <label class="form-label">${t('phase')}（${escapeHtml(label)}）</label>
            <select data-group="${group}">
                <option value=""${sel === null || sel === undefined ? ' selected' : ''}>${t('unknown')}</option>
                ${arr.map((a, i) => `<option value="${i}"${sel === i ? ' selected' : ''}>${escapeHtml(BirdDB.phaseArrangementLabel(group, a))}</option>`).join('')}
            </select>
            <div class="phase-estimate" data-group="${group}" style="font-size:.8rem;color:var(--text-muted);margin-top:.25rem;"></div>
        </div>`;
    }).join('');
    container.innerHTML = html;
    linkLabels(container);
    container.querySelectorAll('select[data-group]').forEach(sel => {
        ['chosen', 'auto'].forEach(k => { if (marks[sel.dataset.group]?.[k]) sel.dataset[k] = '1'; });
        sel.addEventListener('change', () => { sel.dataset.chosen = '1'; delete sel.dataset.auto; });
    });
    if (html) estimatePhase();
}

/** infer.php に聞いて答えの JSON を返す。つながらない・20秒待っても返らない・JSON でないときは例外 */
async function askServer(body, wait = 20000) {
    const response = await fetch('infer.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body, signal: AbortSignal.timeout?.(wait) });
    return response.json();
}

/** 相の推定の結果（推定に使った入力の署名つき）。保存のときに、入力が変わっていなければ確率を記録に残す */
let phaseEstimate = null;

/** 相の推定の要求（infer.php の phase）を JSON にしたもの: 登録画面の個体、選んだ父・母、編集中ならこの個体が親である子と相手 */
function phaseRequestSignature(record, sex) {
    const bird = { sex, phenotype: record.observed, genotype: record.genotype };
    const sire = BirdDB.getBird(document.getElementById('birdSire')?.value || '');
    const dam = BirdDB.getBird(document.getElementById('birdDam')?.value || '');
    const children = [];
    if (currentEditBirdId) {
        BirdDB.getAllBirds().forEach(b => {
            const ped = b.pedigree || {};
            const s = ped.sire || (b.sire && b.sire.id), d = ped.dam || (b.dam && b.dam.id);
            if (s === currentEditBirdId || d === currentEditBirdId) {
                children.push({ bird: phaseRecordOf(b), mate: phaseRecordOf(BirdDB.getBird(s === currentEditBirdId ? d : s)) });
            }
        });
    }
    return JSON.stringify({ action: 'phase', bird, sire: phaseRecordOf(sire), dam: phaseRecordOf(dam), children });
}

/** 推定に使う記録の形（性別・羽色・遺伝子型） */
function phaseRecordOf(bird) {
    return bird ? { sex: bird.sex, phenotype: bird.observed || {}, genotype: bird.genotype || {} } : null;
}

/**
 * 登録画面の個体の相（連鎖する組の並べ方）を、父・母と、この個体が親である子の記録から推定する（計算は infer.php の phase）。
 * 欄の下に並べ方ごとの確率を出す。1つに決まれば、欄が「不明」のときはその並べ方を選ぶ。
 */
async function estimatePhase() {
    const container = document.getElementById('phaseFields');
    if (!container || !container.querySelector('select[data-group]')) return null;
    const sex = document.getElementById('birdSex')?.value || 'male';
    const record = BirdDB.recordFromForm(formGenotype(), formUnknownLoci(), sex, document.getElementById('birdColor')?.value || '');
    if (record.error) return null;
    const sig = phaseRequestSignature(record, sex);
    let groups;
    try {
        groups = (await askServer(sig)).groups || {};
    } catch (e) { return null; }
    // 待つ間に、別の個体を開いた・入力を変えた: 前の入力の答えは使わず、いまの入力で推定し直す（以前は、別の個体の相が入って保存できた）
    const nowSex = document.getElementById('birdSex')?.value || 'male';
    const now = BirdDB.recordFromForm(formGenotype(), formUnknownLoci(), nowSex, document.getElementById('birdColor')?.value || '');
    if (now.error || phaseRequestSignature(now, nowSex) !== sig) return document.querySelector('#birdModal.active') ? estimatePhase() : null;
    phaseEstimate = { sig, groups };
    const pct = p => (Math.round(p * 1000) / 10) + '%';
    container.querySelectorAll('select[data-group]').forEach(sel => {
        const group = sel.dataset.group, g = groups[group] || {}, out = container.querySelector(`.phase-estimate[data-group="${group}"]`);
        if (!out) return;
        // 前の推定で選んだ相は、根拠の親や子が替わったら取り消す（1つに決まれば、下でまた選ぶ）
        if (sel.dataset.auto) { sel.value = ''; delete sel.dataset.auto; }
        if (g.consistent === false) { out.textContent = t('phase_estimate_conflict'); return; }
        if (!g.informative) { out.textContent = ''; return; }
        const { pairs } = BirdDB.linkedPairs(record.genotype, group, sex);
        const arr = GenoData.phaseArrangements(group, pairs);
        const key = (h1, h2) => [GenoData.haplotypeKey(group, h1), GenoData.haplotypeKey(group, h2 || {})].sort().join('/');
        const rows = g.arrangements.map(a => ({ p: a.probability, i: arr.findIndex(x => key(x.haps[0], x.haps[1]) === key(a.haps[0], a.haps[1])) }))
            .filter(r => r.i >= 0).sort((x, y) => y.p - x.p);
        const fixed = rows.length && rows[0].p > 1 - 1e-9;
        out.textContent = (fixed ? t('phase_estimate_fixed') : t('phase_estimate')) + ': '
            + rows.map(r => `${BirdDB.phaseArrangementLabel(group, arr[r.i])} ${pct(r.p)}`).join(' / ');
        // 親・子の記録から1つに決まる相は、この画面で利用者が選んだのでなければ、それに替える（以前は、親の取り違えを直しても前の親から決めた相が残った）
        if (fixed && !sel.dataset.chosen) { sel.value = String(rows[0].i); sel.dataset.auto = '1'; }
    });
    return groups;
}

/**
 * 保存する記録に、相が「不明」の組の推定の確率を入れる（推定が入力と同じ状態で求めたもので、情報があるときだけ）。
 * 交配計算と繁殖計画は、相が不明な組の並べ方をこの確率で平均する。
 */
function attachPhaseWeights(genotype, choices) {
    const key = (GenoData.data() || {}).recordPhaseWeights;
    delete genotype[key];
    if (!phaseEstimate) return;
    const weights = {};
    Object.entries(phaseEstimate.groups || {}).forEach(([group, g]) => {
        if (choices[group] !== null || !g.consistent || !g.informative) return;
        weights[group] = g.arrangements.map(a => [a.haps[0], a.haps[1], a.probability]);
    });
    if (Object.keys(weights).length) genotype[key] = weights;
}

/** 性別を変えたとき: 座位の欄を作り直し、羽色と、新しい性別の選択肢にある遺伝子型は残す（以前は入力が全部消えた） */
function updateGenotypeOptions() {
    const container = document.getElementById('genotypeFields');
    const kept = container ? [...container.querySelectorAll('select')].map(el => [el.id, el.value]) : [];
    generateGenotypeFields();
    kept.forEach(([id, value]) => {
        const el = document.getElementById(id);
        if (el && [...el.options].some(o => o.value === value)) el.value = value;
    });
    refreshPhaseFields();
}

function updateParentSelectors() {
    const birds = BirdDB.getAllBirds().filter(b => b.id !== currentEditBirdId);   // 自分を自分の親には選べない
    const males = birds.filter(b => b.sex === 'male');
    const females = birds.filter(b => b.sex === 'female');
    
    const sireSelect = document.getElementById('birdSire');
    const damSelect = document.getElementById('birdDam');
    
    if (sireSelect) {
        sireSelect.innerHTML = `<option value="">${t('unknown_or_external')}</option>` + 
            males.map(b => `<option value="${escapeHtml(b.id)}">${escapeHtml(b.name)} (${escapeHtml(b.code)})</option>`).join('');
    }
    
    if (damSelect) {
        damSelect.innerHTML = `<option value="">${t('unknown_or_external')}</option>` + 
            females.map(b => `<option value="${escapeHtml(b.id)}">${escapeHtml(b.name)} (${escapeHtml(b.code)})</option>`).join('');
    }
    
    // 祖先の欄の候補
    [['ancestorMales', males], ['ancestorFemales', females]].forEach(([id, list]) => {
        const el = document.getElementById(id);
        if (el) el.innerHTML = list.map(b => `<option value="${escapeHtml(birdTag(b))}">`).join('');
    });

    const stats = BirdDB.getStats();
    const lineageList = document.getElementById('lineageList');
    if (lineageList) {
        lineageList.innerHTML = stats.lineages.map(l => `<option value="${escapeHtml(l)}">`).join('');
    }
}

/** 記録に書く親 {id, name, code}。登録に無い親は、いまの記録にある名前を残す */
function parentRef(id, side) {
    if (!id) return null;
    const kept = currentEditBirdId ? BirdDB.getBird(currentEditBirdId)?.[side] : null;
    const { name = '', code = '' } = BirdDB.getBird(id) || (kept?.id === id ? kept : {});
    return { id, name, code };
}

async function saveBird(event) {
    event.preventDefault();
    
    const name = document.getElementById('birdName').value.trim();
    const sex = document.getElementById('birdSex').value;
    
    if (!name) {
        showToast(t('enter_name_required'), 'error');
        document.getElementById('birdName').focus();
        return;
    }
    
    // 座位キーで保存し、連鎖する組のハプロタイプと相の印を書き込む（相の欄が「不明」なら未確定）。
    // 「不明」の座位は一覧に残す。羽色は、選んだならそれ、「遺伝子型から導く」なら遺伝子型から（不明があれば羽色が要る）
    const colour = document.getElementById('birdColor')?.value || '';
    const record = BirdDB.recordFromForm(formGenotype(), formUnknownLoci(), sex, colour);
    if (record.error) {
        showToast(t(record.error), 'error');
        // 登録画面は長いので、直す欄（羽色）まで動かす
        const colourEl = document.getElementById('birdColor');
        if (colourEl) { colourEl.scrollIntoView({ block: 'center' }); colourEl.focus({ preventScroll: true }); }
        return;
    }
    const genotype = record.genotype;
    const phaseSig = phaseRequestSignature(record, sex);   // 相の推定と同じ入力か（ハプロタイプを書き込む前に取る）
    const choices = {};
    document.querySelectorAll('#phaseFields select[data-group]').forEach(el => {
        choices[el.dataset.group] = el.value === '' ? null : Number(el.value);
    });
    BirdDB.applyPhase(genotype, sex, choices);
    if (phaseEstimate && phaseEstimate.sig !== phaseSig) phaseEstimate = null;   // 推定の後に入力が変わった
    attachPhaseWeights(genotype, choices);
    
    const sireId = document.getElementById('birdSire').value;
    const damId = document.getElementById('birdDam').value;

    // 親と祖先に、自分自身や自分の子孫を入れさせない
    const pedigree = formPedigree(), loopError = BirdDB.validatePedigree(currentEditBirdId, pedigree);
    if (loopError) {
        showToast(loopError.error, 'error');
        return;
    }

    const birdData = {
        name,
        code: document.getElementById('birdCode').value.trim(),
        sex,
        birthDate: document.getElementById('birdBirthDate').value,
        lineage: document.getElementById('birdLineage').value.trim(),
        genotype,
        observed: record.observed,
        notes: document.getElementById('birdNotes').value.trim(),
        inbreedingGen: Math.max(0, parseInt(document.getElementById('birdInbreedingGen').value, 10) || 0),
        // 親は ID と名前だけ持つ（登録に無くなったときの表示用）。記録を丸ごと写すと、世代を重ねるたびに祖先の写しが入れ子で増える
        sire: parentRef(sireId, 'sire'),
        dam: parentRef(damId, 'dam'),
        pedigree
    };

    // 保存できなかったら（ブラウザの保存の上限など）、画面を閉じずに入力を残す。理由は BirdDB.save が知らせる
    let editing = currentEditBirdId;
    if (editing) {
        const now = BirdDB.getBird(editing);
        // 編集を始めたあとに、別のタブで消された・直された: 黙って捨てず、上書きもせず、聞く
        if (!now) { if (!await customConfirm(t('edit_gone'))) return; editing = null; }
        else if ((now.updatedAt || '') !== editedVersion && !await customConfirm(t('edit_conflict'))) return;
        else if (now.sex !== sex) {
            const side = now.sex === 'male' ? 'sire' : 'dam', young = BirdDB.getAllBirds().filter(b => (b.pedigree?.[side] || b[side]?.id) === now.id).length;
            if (young && !await customConfirm(t('parent_sex').replace('{n}', young))) return;
        }
    }
    if (!(editing ? BirdDB.updateBird(editing, birdData) : BirdDB.addBird(birdData))) return;
    showToast(t(editing ? 'updated' : 'registered'), 'success');
    
    closeBirdForm();
    refreshBirdList();
    refreshDBSelectors();
}

/** 一覧に出ているが、もう登録に無い個体（別のタブで消した）を押したとき */
function birdGone() {
    showToast(t('bird_not_found'), 'error');
    refreshBirdList();
    refreshDBSelectors();
}

function editBird(id) {
    if (!BirdDB.getBird(id)) { birdGone(); return; }
    openBirdForm(id);
}

async function deleteBird(id) {
    const bird = BirdDB.getBird(id);
    if (!bird) { birdGone(); return; }
    if (!await customConfirm(`${birdTag(bird)}\n${t('confirm_delete')}`)) return;
    if (!BirdDB.deleteBird(id)) return;
    showToast(t('deleted'), 'success');
    refreshBirdList();
    refreshDBSelectors();
}

// ========================================
// 血統書表示
// ========================================
let currentPedigreeBirdId = null;

/** 画面で選んだ世代の数。プレビュー・印刷・HTML で同じ値を使う（以前は印刷と HTML だけ、いつも4世代だった） */
function pedigreeGenerations() {
    return parseInt(document.querySelector('input[name="pedigreeGen"]:checked')?.value || '3', 10);
}

function showPedigree(birdId) {
    currentPedigreeBirdId = birdId;
    const modal = document.getElementById('pedigreeModal');
    const preview = document.getElementById('pedigreePreview');
    
    if (!modal || !preview) return;
    
    const html = PedigreeGenerator.generateHTML(birdId, { generations: pedigreeGenerations() });
    
    if (!html) { closePedigreeModal(); birdGone(); return; }
    preview.innerHTML = `<iframe srcdoc="${escapeHtml(html)}" title="${escapeHtml(t('pedigree_preview'))}"></iframe>`;
    // 血統書の中を押したあとも、Esc で閉じる（キーの入力が枠の中へ行くので、中でも受ける）
    const frame = preview.firstElementChild;
    frame.onload = () => frame.contentDocument.addEventListener('keydown', e => { if (e.key === 'Escape') closePedigreeModal(); });
    
    modal.classList.add('active');
    focusModal(modal);
}

function closePedigreeModal() {
    const modal = document.getElementById('pedigreeModal');
    if (modal) { modal.classList.remove('active'); releaseModal(modal); }
    currentPedigreeBirdId = null;
}

function printPedigree() {
    if (currentPedigreeBirdId) {
        PedigreeGenerator.print(currentPedigreeBirdId, { generations: pedigreeGenerations() });
    }
}

function downloadPedigreeHTML() {
    if (currentPedigreeBirdId) {
        PedigreeGenerator.downloadHTML(currentPedigreeBirdId, { generations: pedigreeGenerations() });
    }
}

// ========================================
// インポート/エクスポート
// ========================================
/** 書き出すファイルの名前に付ける日時（端末の時刻。例 2026-03-15_0930）と、名前に使えない文字の置き換え */
function fileStamp() {
    const d = new Date(), two = n => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${two(d.getMonth() + 1)}-${two(d.getDate())}_${two(d.getHours())}${two(d.getMinutes())}`;
}
const fileWord = text => String(text || '').trim().replace(/[\\/:*?"<>|\s]+/g, '_').slice(0, 60);

function exportBirdDB() {
    const json = BirdDB.exportJSON();
    const blob = new Blob([json], { type: 'application/json' });
    const url = URL.createObjectURL(blob);
    
    const a = document.createElement('a');
    a.href = url;
    a.download = `geneforge_birds_${fileStamp()}.json`;
    a.click();
    
    URL.revokeObjectURL(url);
    showToast(t('exported'));
}

/** 個体の読み込み（JSON・CSV）。文字コードは UTF-8 で読めなければ、Excel が使う地域の文字コードで読む */
async function importBirdDB(input) {
    const file = input.files[0];
    if (!file) return;
    // 欄は先に空にする（読めなかったファイルを、同じ名前で直して選び直せるように）
    const reading = file.arrayBuffer();
    input.value = '';
    let bytes, text;
    try { bytes = await reading; } catch (e) { showToast(t('import_invalid'), 'error'); return; }
    try { text = new TextDecoder('utf-8', { fatal: true }).decode(bytes); }
    catch (e) { text = new TextDecoder(LANG === 'ja' ? 'shift_jis' : 'windows-1252').decode(bytes); }
    let result = /\.csv$/i.test(file.name) ? BirdDB.importCSV(text) : BirdDB.importJSON(text, 'merge');
    if (!result.success) { showToast(t('error') + ': ' + result.error, 'error'); return; }
    // 登録済みの個体の中身がファイルと違う: ファイルの中身に替えるかを聞く（控えから戻せるように）
    const added = result.count;
    let left = result.existing || 0;
    if (result.changed) {
        refreshBirdList();
        if (await customConfirm(t('import_changed').replace('{n}', result.changed))) {
            const replaced = BirdDB.importJSON(text, 'update');
            if (!replaced.success) { showToast(t('error') + ': ' + replaced.error, 'error'); return; }
            left -= result.changed;
            showToast(t('import_replaced').replace('{n}', result.changed), 'success');
        }
    }
    const rows = list => list.slice(0, 10).join(', ') + (list.length > 10 ? '…' : ''), skipped = result.skipped || [], badDates = result.badDates || [];
    const notes = [];
    if (left + (result.repeated || 0)) notes.push(t('import_existing').replace('{n}', left + (result.repeated || 0)));
    if (skipped.length) notes.push(t('import_skipped').replace('{n}', skipped.length).replace('{rows}', rows(skipped)));
    if (result.maps) notes.push(t('import_maps').replace('{n}', result.maps));
    const unreadable = result.unreadable || [];
    if (unreadable.length) notes.push(t('import_unreadable').replace('{birds}', () => rows(unreadable)));
    if (badDates.length) notes.push(t('import_bad_dates').replace('{rows}', rows(badDates)));
    showToast([`${added} ${t('imported_count')}`, ...notes].join('\n'), skipped.length || badDates.length || unreadable.length ? 'error' : notes.length ? 'info' : 'success');
    refreshBirdList();
    refreshDBSelectors();
}

/** 表計算ソフトが式として読む値（= + - @ で始まる）の前に付ける印。読み込むときに外す（birds.js の importCSV） */
const csvCell = value => String(value).replace(/^(?='*[=+\-@\t\r])/, "'");

/** CSV の本文。どの欄の引用符も二重にする（以前はメモの欄だけで、名前に " があると列がずれて読み戻せなかった） */
function csvText(headers, rows) {
    return [headers, ...rows].map(row => row.map(cell => `"${csvCell(cell).replace(/"/g, '""')}"`).join(',')).join('\n');
}

function exportBirdsCSV() {
    const birds = BirdDB.getAllBirds();
    if (birds.length === 0) {
        showToast(t('no_export_data'));
        return;
    }
    
    const headers = ['ID', t('name'), t('code'), t('sex'), t('birth_date'), t('lineage'), t('reg_color'), t('notes')];
    const rows = birds.map(b => [
        b.id,
        b.name || '',
        b.code || '',
        b.sex === 'male' ? t('male') : b.sex === 'female' ? t('female') : t('unknown'),
        b.birthDate || '',
        b.lineage || '',
        getPhenotypeDisplay(b),
        b.notes || ''
    ]);
    
    const csv = csvText(headers, rows);
    const bom = '\uFEFF';
    const blob = new Blob([bom + csv], { type: 'text/csv;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    
    const a = document.createElement('a');
    a.href = url;
    a.download = `geneforge_birds_${fileStamp()}.csv`;
    a.click();
    
    URL.revokeObjectURL(url);
    // 色の定義に無い組み合わせの名前は、表からは読み戻せない
    const unnamed = birds.filter(b => !b.observed?.baseColor).length;
    showToast([t('csv_exported'), t('csv_no_genotype'), ...(unnamed ? [t('csv_unnamed').replace('{n}', unnamed)] : [])].join('\n'));
}

/**
 * v7.3.20: インポート用テンプレートファイルをダウンロード
 * @param {string} format - 'json' or 'csv'
 */
function downloadImportTemplate(format) {
    // 5羽分のサンプルデータ。名前は、日本語の画面では日本語、ほかは英語
    const label = (ja, en) => (LANG === 'ja' ? ja : en);
    // ssot-data:begin テンプレート用サンプル個体の記録。表記は scripts/ssot-literal-check が正本と照合する
    const sampleBirds = [
        {
            id: 'sample-001',
            name: label('サンプル太郎', 'Sample Taro'),
            code: 'M001',
            sex: 'male',
            birthDate: '2022-01-15',
            lineage: 'Sample Line A',
            observed: { baseColor: 'darkgreen', eyeColor: 'black', darkness: 'sf' },
            genotype: { parblue: '++', ino: '++', dark: 'Dd', opaline: '++', cinnamon: '++', pied_rec: '++' },
            notes: 'Sample male bird'
        },
        {
            id: 'sample-002',
            name: label('サンプル花子', 'Sample Hanako'),
            code: 'F001',
            sex: 'female',
            birthDate: '2022-02-20',
            lineage: 'Sample Line A',
            observed: { baseColor: 'aqua', eyeColor: 'black', darkness: 'none' },
            genotype: { parblue: 'aqaq', ino: '+W', dark: 'dd', opaline: '+W', cinnamon: '+W', pied_rec: '++' },
            notes: 'Sample female bird (Aqua)'
        },
        {
            id: 'sample-003',
            name: label('ルチノー君', 'Lutino Boy'),
            code: 'M002',
            sex: 'male',
            birthDate: '2024-03-10',
            lineage: 'Sample Line B',
            observed: { baseColor: 'lutino', eyeColor: 'red', darkness: 'none' },
            genotype: { parblue: '++', ino: 'inoino', dark: 'dd', opaline: '++', cinnamon: '++', pied_rec: '++' },
            notes: 'Lutino male'
        },
        {
            id: 'sample-004',
            name: label('オパーリンちゃん', 'Opaline Girl'),
            code: 'F002',
            sex: 'female',
            birthDate: '2024-04-05',
            lineage: 'Sample Line B',
            observed: { baseColor: 'opaline_green', eyeColor: 'black', darkness: 'none' },
            genotype: { parblue: '++', ino: '+W', dark: 'dd', opaline: 'opW', cinnamon: '+W', pied_rec: '++' },
            notes: 'Opaline female'
        },
        {
            id: 'sample-005',
            name: label('ダークグリーン', 'Dark Green'),
            code: 'M003',
            sex: 'male',
            birthDate: '2024-05-01',
            lineage: 'Sample Line A',
            observed: { baseColor: 'darkgreen', eyeColor: 'black', darkness: 'sf' },
            genotype: { parblue: '+aq', ino: '++', dark: 'Dd', opaline: '++', cinnamon: '++', pied_rec: '++' },
            sire: { id: 'sample-001', name: label('サンプル太郎', 'Sample Taro') },
            dam: { id: 'sample-002', name: label('サンプル花子', 'Sample Hanako') },
            notes: 'Offspring of sample-001 and sample-002'
        }
    ];
    // ssot-data:end

    if (format === 'json') {
        // JSON形式
        const data = {
            version: BirdDB.VERSION,
            mode: BirdDB.getMode(),
            exportedAt: new Date().toISOString(),
            description: 'Gene-Forge Import Template - 5 sample birds',
            // 見本に書いていない座位は「不明」（一覧が無いと、読み込んだときに野生型で埋まる）
            birds: sampleBirds.map(b => ({ ...b, genotype: { ...b.genotype, [GENOTYPE_DATA.recordUnknownLoci]: Object.keys(GENOTYPE_DATA.loci).filter(l => !b.genotype[l]) } }))
        };
        const json = JSON.stringify(data, null, 2);
        const blob = new Blob([json], { type: 'application/json' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'geneforge_import_template.json';
        a.click();
        URL.revokeObjectURL(url);
    } else if (format === 'csv') {
        // CSV形式（簡易版）
        const headers = ['id', 'name', 'code', 'sex', 'birthDate', 'lineage', 'baseColor', 'eyeColor', 'darkness', 'notes'];
        const rows = sampleBirds.map(b => [
            b.id,
            b.name,
            b.code,
            b.sex,
            b.birthDate || '',
            b.lineage || '',
            b.observed?.baseColor || '',
            b.observed?.eyeColor || '',
            b.observed?.darkness || '',
            b.notes || ''
        ]);
        const csv = csvText(headers, rows);
        const bom = '\uFEFF';
        const blob = new Blob([bom + csv], { type: 'text/csv;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'geneforge_import_template.csv';
        a.click();
        URL.revokeObjectURL(url);
    }

    showToast(t('exported'));
}

// ========================================
// DB連携セレクタ更新
// ========================================
/** 健康評価の父・母の欄。選んであった個体は、まだ登録にあれば選んだまま */
function refreshHealthSelectors() {
    const birds = BirdDB.getAllBirds();
    [['healthSire', 'male'], ['healthDam', 'female']].forEach(([id, sex]) => {
        const el = document.getElementById(id);
        if (!el) return;
        const current = el.value;
        el.innerHTML = `<option value="">${escapeHtml(t('select_placeholder'))}</option>` + birds.filter(b => b.sex === sex).map(b =>
            `<option value="${escapeHtml(b.id)}">${escapeHtml(b.name || b.id)} - ${escapeHtml(getPhenotypeDisplay(b))}${/^\?/.test(BirdDB.shortGenotype(b)) ? '' : ` (${escapeHtml(BirdDB.shortGenotype(b))})`}${b.lineage ? ` [${escapeHtml(b.lineage)}]` : ''}</option>`).join('');
        el.value = birds.some(b => b.id === current) ? current : '';
    });
}
const initHealthSelectors = refreshHealthSelectors;

/** 登録した個体を選ぶ欄をすべて新しくする（配合結果・健康評価）。登録が変わったら、前の登録で出した計画と健康評価の結果は消す */
let resultsFor = null;
function refreshDBSelectors() {
    if (typeof populateDbSelect === 'function') { populateDbSelect('f'); populateDbSelect('m'); }
    refreshHealthSelectors();
    const now = BirdDB.getMode() + ':' + (BirdDB._revision || 0);
    if (resultsFor !== null && resultsFor !== now) {
        const plan = document.getElementById('plannerResult'), empty = document.getElementById('plannerEmpty'), health = document.getElementById('healthCheckResult');
        if (plan) { plan.innerHTML = ''; plan.style.display = 'none'; }
        if (empty) empty.style.display = '';
        if (health) health.innerHTML = '';
        checkCalcResult();   // 配合結果: DB から選んだ親の記録が変わったとき（ほかの個体の登録では、結果は古くならない）
    }
    resultsFor = now;
}

// ========================================
// 健康評価（Health Guardian連携）
// ========================================
async function checkPairingHealth() {
    const sireId = document.getElementById('healthSire').value;
    const damId = document.getElementById('healthDam').value;
    const resultEl = document.getElementById('healthCheckResult');
    const T = window.T || {};

    // 選べる個体が居ないときは、選べと言わずに、登録が要ることを伝える
    const lacks = ['male', 'female'].filter(sex => !BirdDB.getAllBirds().some(b => b.sex === sex));
    if (lacks.length) {
        resultEl.innerHTML = `<div class="warning-box"><p>${escapeHtml(T.bp_no_birds)} (${lacks.map(s => (s === 'male' ? '♂' : '♀')).join(' ')})</p><p>${escapeHtml(T.bp_register_hint)}</p>${registerFirstButton()}</div>`;
        return;
    }
    
    if (!sireId || !damId) {
        resultEl.innerHTML = '<div class="warning-box">' + (T.select_both_parents || 'Please select both sire and dam') + '</div>';
        return;
    }
    
    const sire = BirdDB.getBird(sireId);
    const dam = BirdDB.getBird(damId);
    
    if (!sire || !dam) {
        resultEl.innerHTML = '<div class="warning-box">' + (T.bird_not_found || 'Bird not found') + '</div>';
        return;
    }
    
    // 近交係数と健康の評価はサーバー（genetics.php）が計算する。待つ間に組や登録が変わったら、前の組の答えは出さない
    const asked = [sireId, damId, BirdDB.getMode(), BirdDB._revision || 0].join();
    const current = () => asked === [document.getElementById('healthSire').value, document.getElementById('healthDam').value, BirdDB.getMode(), BirdDB._revision || 0].join();
    resultEl.innerHTML = `<div class="loading">⏳ ${escapeHtml(T.calculating)}</div>`;
    let evaluation, ic;
    try {
        ({ health: evaluation, f: ic } = await PairJudge.ask(sire, dam));
    } catch (e) {
        if (current()) resultEl.innerHTML = `<div class="warning-box">${escapeHtml(T.server_unreachable)}</div>`;
        return;
    }
    if (!current()) return;
    
    let html = '<div class="health-result" style="margin-top:1rem;padding:1rem;background:' + evaluation.riskStyle.bg + ';border-radius:8px;border-left:4px solid ' + evaluation.riskStyle.color + ';">';
    html += '<div style="font-size:1.2rem;font-weight:bold;color:' + evaluation.riskStyle.color + ';">' + evaluation.riskStyle.icon + ' ' + evaluation.riskStyle.label + '</div>';
    html += '<div style="margin-top:0.5rem;color:#e0e0e0;">' + evaluation.summary + '</div>';
    html += '<div style="margin-top:0.5rem;font-size:0.9rem;color:#aaa;">' + (T.inbreeding_coefficient || 'Inbreeding Coefficient') + ': F = ' + (ic * 100).toFixed(2) + '%</div>';
    
    if (evaluation.blocks && evaluation.blocks.length > 0) {
        html += '<div style="margin-top:1rem;"><strong style="color:#ef4444;">🚫 ' + (T.risk_critical || 'Breeding Prohibited') + ':</strong><ul style="margin:0.5rem 0;padding-left:1.5rem;">';
        evaluation.blocks.forEach(function(b) {
            html += '<li style="color:#fca5a5;margin:0.25rem 0;">' + b.message + '<br><span style="font-size:0.85rem;color:#a5b0bb;">' + b.detail + '</span></li>';
        });
        html += '</ul></div>';
    }
    
    // 見出しは、項目ごとの重さで分ける（以前は「注意」の項目も「高リスク」の見出しに入り、総合の判定と食い違った）
    const cautions = [...evaluation.warnings, ...evaluation.risks];
    [['high', '⚠️', T.risk_high, '#f59e0b', '#fcd34d'], ['moderate', '⚡', T.risk_moderate, '#eab308', '#fef08a']].forEach(([level, icon, label, head, text]) => {
        const items = cautions.filter(w => (w.severity === 'high') === (level === 'high'));
        if (items.length) html += `<div style="margin-top:1rem;"><strong style="color:${head};">${icon} ${label}:</strong><ul style="margin:0.5rem 0;padding-left:1.5rem;">`
            + items.map(w => `<li style="color:${text};margin:0.25rem 0;">${w.message}<br><span style="font-size:0.85rem;color:#a5b0bb;">${w.detail}</span></li>`).join('') + '</ul></div>';
    });

    if ((!evaluation.blocks || evaluation.blocks.length === 0) && (!evaluation.warnings || evaluation.warnings.length === 0) && (!evaluation.risks || evaluation.risks.length === 0)) {
        html += '<div style="margin-top:0.5rem;color:#10b981;">✓ ' + (T.low_health_risk || 'No health issues detected') + '</div>';
    }
    
    html += '</div>';
    resultEl.innerHTML = html;
}

/** 登録が1羽も無いときに、登録の画面へ進むボタン */
function registerFirstButton() {
    return `<p><button type="button" class="btn btn-small btn-outline" onclick="showTab('birddb')">📁 ${escapeHtml(t('tab0'))}</button></p>`;
}

// ========================================
// 計算の3つの画面（配合結果・育成経路・遺伝子型推定）: 入力の控えと、結果との食い違い
// ========================================
const CALC_DRAFTS = 'geneforge_calc_forms';   // このブラウザのタブの中だけの控え { calculate: [[名前, 値], …], pathfind: …, estimate: … }
const CALC_PARENTS = 'geneforge_calc_parents';   // 計算したときの親の版 { 結果の URL の引数: 版の並び }
const readSession = key => { try { return JSON.parse(sessionStorage.getItem(key) || '{}') || {}; } catch (e) { return {}; } };
const writeSession = (key, value) => { try { sessionStorage.setItem(key, JSON.stringify(value)); } catch (e) { console.warn('[App] draft not kept:', e.message); } };

let checkCalcResult = () => {};   // 出ている結果が、いまの入力・親の記録と合うかを見直す

/** どれかを計算するとページが読み直される。ほかの画面の入力は控えから戻し、計算した画面は URL の値のまま（結果と食い違わせない） */
function setupCalcForms() {
    const ran = new URLSearchParams(location.search).get('action'), drafts = readSession(CALC_DRAFTS);
    document.querySelectorAll('form input[name="action"]').forEach(action => {
        const form = action.form, key = action.value;
        const entries = () => [...new FormData(form)].filter(([name]) => !/_db_(genotype|baseColor|eyeColor|darkness)$/.test(name));
        if (ran !== key && Array.isArray(drafts[key])) {
            drafts[key].forEach(([name, value]) => {
                if (typeof dbSelected !== 'undefined' && /^[fm]_db_id$/.test(name)) dbSelected[name[0]] = value;
                form.querySelectorAll(`[name="${name}"]`).forEach(el => {
                    if (el.type === 'radio') el.checked = el.value === value;
                    else if (el.type !== 'hidden' && (el.tagName !== 'SELECT' || [...el.options].some(o => o.value === value))) el.value = value;
                });
            });
            if (key === 'calculate') ['f', 'm'].forEach(toggleInputMode);
        }
        const result = ran === key ? form.parentElement.querySelector('[id$="-result"]') : null, calculated = JSON.stringify(entries());
        const parents = () => JSON.stringify([...document.querySelectorAll('#resultParents [data-bird]')].map(el => (el.dataset.bird ? BirdDB.getBird(el.dataset.bird)?.updatedAt || 'gone' : '')));
        // 計算したときの親の版。読み直し・言語の切り替えでも引き継ぐ（以前は開き直すと「いまの版」と比べ、古い結果の印が消えた）
        const query = new URLSearchParams(location.search); query.delete('lang');
        const versions = readSession(CALC_PARENTS), crossed = versions[query] || parents();
        if (ran === key && key === 'calculate' && !versions[query]) writeSession(CALC_PARENTS, { ...versions, [query]: crossed });
        if (result) checkCalcResult = () => markStale(result, JSON.stringify(entries()) !== calculated || (key === 'calculate' && parents() !== crossed));
        const changed = () => {
            writeSession(CALC_DRAFTS, { ...readSession(CALC_DRAFTS), [key]: entries() });
            if (result) checkCalcResult();
        };
        form.addEventListener('change', changed);
        form.addEventListener('submit', changed);
        if (key === 'calculate') form.addEventListener('submit', () => writeSession(CALC_PARENTS, {}));
        // 羽色を選んだら、眼の色と濃さを、その色の定義に合わせる（違う組を選ぶと、結果の「前提」に出る）
        form.querySelectorAll('select[name$="_baseColor"]').forEach(select => select.addEventListener('change', () => {
            const def = COLOR_MASTER[select.value], prefix = select.name.replace('baseColor', '');
            const set = (field, value) => { const el = form.querySelector(`select[name="${prefix}${field}"]`); if (el) el.value = value; };
            if (!def) return;
            set('eyeColor', def.eye || 'black');
            const dark = (def.genotype || {}).dark;
            set('darkness', dark ? GenoData.data().darknessByDark[GenoData.canonical('dark', dark)] || 'none' : 'unknown');
            changed();
        }));
    });
    // 結果の見出し: DB から選んだ親は、登録の名前で出す
    document.querySelectorAll('#resultParents [data-bird]').forEach(el => {
        const bird = el.dataset.bird && BirdDB.getBird(el.dataset.bird);
        if (bird) el.textContent = `${bird.name || bird.code} (${el.textContent})`;
    });
}

/** 計算のあとに入力を変えた: 前の入力の結果だと示し、その結果からの登録を止める */
function markStale(result, stale) {
    let note = result.querySelector('.stale-note');
    if (stale && !note && result.firstElementChild) {
        note = document.createElement('div');
        note.className = 'warning-box stale-note';
        note.setAttribute('role', 'status');
        note.textContent = '⚠️ ' + t('result_stale');
        result.prepend(note);
    } else if (!stale && note) note.remove();
    result.querySelectorAll('.register-offspring').forEach(b => { b.disabled = stale; });
}

/** 言語の切り替えで読み直しても、健康評価と繁殖計画の選択・結果を戻す（どちらも URL に無い） */
const LANG_CARRY = 'geneforge_lang_carry';
function carryOverLanguage() {
    const carry = readSession(LANG_CARRY);
    try { sessionStorage.removeItem(LANG_CARRY); } catch (e) { return; }
    Object.entries(carry.values || {}).forEach(([id, value]) => { const el = document.getElementById(id); if (el && [...el.options].some(o => o.value === value)) el.value = value; });
    if (carry.health) checkPairingHealth();
    if (carry.plan) runPlanner();
}
function keepForLanguage() {
    const values = Object.fromEntries(['healthSire', 'healthDam', 'plannerTarget'].map(id => [id, document.getElementById(id)?.value || '']));
    writeSession(LANG_CARRY, { values, health: !!document.getElementById('healthCheckResult')?.innerHTML.trim(), plan: !!document.getElementById('plannerResult')?.innerHTML.trim() });
}

// ========================================
// ユーティリティ
// ========================================
function escapeHtml(str) {
    if (!str) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

// ========================================
// 初期化
// ========================================
document.addEventListener('DOMContentLoaded', () => {
    linkLabels(document);
    refreshBirdList();
    refreshDBSelectors();
    if (typeof updatePhaseUI === 'function') updatePhaseUI(BirdDB.getBird(document.getElementById('f_db_select')?.value || ''));
    setupCalcForms();
    carryOverLanguage();
    initialTab = document.querySelector('.tab-content.active')?.id;
    showTabFromUrl();
    // 計算・推定の結果を開いたとき: 結果の位置まで動かす
    const target = location.hash && document.getElementById(location.hash.slice(1));
    if (target) setTimeout(() => target.scrollIntoView({ behavior: 'smooth', block: 'start' }), 100);
    // 言語の切り替え: いまの画面・計算結果のまま、言語だけを替える
    document.querySelectorAll('.lang-switch a').forEach(a => a.addEventListener('click', () => { a.hash = location.hash; keepForLanguage(); }));
    // 別のタブで登録が変わったら、一覧と選ぶ欄を新しくする（開いている入力画面は触らない。保存のときに聞く）
    window.addEventListener('storage', e => { if (e.key === BirdDB.STORAGE_KEY) { BirdDB._revision = (BirdDB._revision || 0) + 1; refreshBirdList(); if (!document.querySelector('#birdModal.active')) refreshDBSelectors(); } });
    // 「戻る」でブラウザが前の画面をそのまま復元したとき: 保存データを読み直す
    window.addEventListener('pageshow', e => { if (e.persisted) { BirdDB._revision = (BirdDB._revision || 0) + 1; refreshBirdList(); refreshDBSelectors(); FamilyMap.reread(); } });
    // 入力の途中でページを離れるとき: ブラウザの確認を出す
    window.addEventListener('beforeunload', e => { if ([...document.querySelectorAll('.modal.active')].some(m => m._edited)) e.preventDefault(); });
    // 保存できないブラウザ: 入力を始める前に、消えない形で伝える
    document.getElementById('storageBlocked').hidden = BirdDB.canStore();
    // 読めなかった保存データ: 元の中身を残したことを知らせる
    if (BirdDB.brokenKeys.length) showToast(t('storage_broken').replace('{key}', BirdDB.brokenKeys.join(', ')), 'error');
    
    // 健康評価: 父・母を選び直したら、前の組の結果は消す
    ['healthSire', 'healthDam'].forEach(id => document.getElementById(id)?.addEventListener('change', () => { document.getElementById('healthCheckResult').innerHTML = ''; }));

    document.querySelectorAll('input[name="pedigreeGen"]').forEach(radio => {
        radio.addEventListener('change', () => {
            if (currentPedigreeBirdId) {
                showPedigree(currentPedigreeBirdId);
            }
        });
    });
});

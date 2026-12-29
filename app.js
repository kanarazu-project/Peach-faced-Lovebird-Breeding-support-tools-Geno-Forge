/**
 * Agapornis Geno-Forge v6.8
 * メインアプリケーション JavaScript
 * 11言語対応（文言は lang.php の T と、各ファイルの表）
 */

// ========================================
// 多言語サポート
// ========================================
function t(key) {
    return uiText(key);
}

/**
 * v7.3.20: 鳥の表現型表示名を動的に取得
 * 羽色の記録から、いまの言語の名前を作る
 */
function getPhenotypeDisplay(bird) {
    return BirdDB.phenotypeLabel(bird) || '?';
}

// ========================================
// タブ切替
// ========================================
/** 画面の移動のしかた（動きを減らす設定なら、すぐ移る） */
const smooth = () => (matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth');

/** 機能の画面を開く。開いた画面は URL の # に残すので、「戻る」・再読み込み・言語の切り替えで同じ画面に戻る */
function showTab(tabId, fromHistory = false) {
    const tab = document.getElementById(tabId);
    if (!tab || !tab.classList.contains('tab-content')) return;
    const changed = !tab.classList.contains('active');
    document.querySelectorAll('.tab-content').forEach(x => x.classList.toggle('active', x === tab));
    markActiveCard();
    // 答えを待つ間に別の画面へ移ったら、頼んだ編集画面・血統書は開かない
    if (changed && !document.querySelector('.modal.active')) { formOpened++; currentPedigreeBirdId = null; }
    if (changed && !fromHistory) history.pushState(null, '', '#' + tabId);
    shownUrl = location.href;
    // v7.3.11: スクロールを復元
    if (!fromHistory) setTimeout(() => tab.scrollIntoView({ behavior: smooth(), block: 'start' }), 50);
    if (tabId === 'birddb') {
        redrawBirds();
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
// つながり直したら、済んでいない用意と、読めなかった記録の読みをやり直す
window.addEventListener('online', () => { BirdDB.prepared(true); BirdDB._retry(); });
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
    // 隠れたタブに移ったボタン（推論結果の「編集」など）には戻せないので、いまの画面に当てる
    const shown = el => el && el.getClientRects().length && el, el = shown(opener) || shown(key && document.querySelector(key)) || document.querySelector('.tab-content.active');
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
/** 保存の答えを待つ間、欄を止める（待つ間に書き足した分は、保存されずに消えていた）。返す関数で元に戻す */
function lockInputs(form) {
    const focused = document.activeElement, fields = [...form.elements].filter(el => el.tagName !== 'BUTTON' && !el.disabled);
    fields.forEach(el => { el.disabled = true; });
    return () => { fields.forEach(el => { el.disabled = false; }); if (form.contains(focused) && document.activeElement === document.body) focused.focus({ preventScroll: true }); };
}
/** 「破棄しますか」などの確認が出ていれば、答えるまで待つ（聞いている間に、裏で保存しない） */
async function confirmAnswered() {
    while (document.querySelector('.custom-confirm-overlay')) await new Promise(go => setTimeout(go, 50));
}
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

/**
 * 登録した個体の出ているところ（一覧・選ぶ欄）を描き直す。登録が変わると BirdDB.onChange から呼ばれるので、登録を変えた側では呼ばない。
 * 登録画面を開いている間は、選ぶ欄を触らずに待たせ、閉じたときに描く（closeBirdForm）
 */
let selectorsWait = false;
function redrawBirds() {
    selectorsWait = !!document.querySelector('#birdModal.active'); refreshBirdList();
    if (!selectorsWait) refreshDBSelectors();
    // 開いている血統書の個体や祖先が、別の窓で直された: プレビューも新しくする
    if (currentPedigreeBirdId && pedigreeFor !== (BirdDB._revision || 0) && BirdDB.getBird(currentPedigreeBirdId)) showPedigree(currentPedigreeBirdId);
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
    
    // 親の名前は BirdDB が、いまの親の記録（消した親は控え）から付ける。性別が欄と合わない親には印を付ける
    const sexOf = new Map(BirdDB.getAllBirds().map(b => [b.id, b.sex])), bornOf = new Map(BirdDB.getAllBirds().filter(b => b.birthDate).map(b => [b.id, b.birthDate]));
    const parentName = (bird, side) => {
        const id = bird.pedigree[side], sex = sexOf.get(id);
        const wrong = ['male', 'female'].includes(sex) && sex !== (side === 'sire' ? 'male' : 'female') ? '⚠️ ' + (sex === 'male' ? '♂ ' : '♀ ') : '';
        const young = !wrong && bird.birthDate && bornOf.get(id) >= bird.birthDate ? '⚠️ ' : '';   // 子より後に生まれた親（取り込んだ記録など）
        return wrong + young + (bird[side]?.name || bird[side]?.code ? birdTag(bird[side]) : id || '');   // 同じ名前の親が居ても、どちらか分かるように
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
                ${BirdDB.isAway(bird) ? `<span class="bird-lineage bird-status">${escapeHtml(t('status_' + bird.status))}</span>` : ''}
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

async function openBirdForm(birdId = null) {
    const screen = ++formOpened;
    let view = null;   // 欄に入れる遺伝子型の読み。まだなら聞いてから開く
    if (birdId) {
        if (!BirdDB.getBird(birdId)) { birdGone(); return; }
        for (let bird; !view;) {
            bird = BirdDB.getBird(birdId);
            if (screen !== formOpened) return;
            if (!bird) { birdGone(); return; }   // 待つ間に、別のタブで消された
            view = BirdDB.knownView(bird);
            if (!view) try { await whileAsking(BirdDB.views([bird])); } catch (e) { showToast(askFailure(e), 'error'); return; }
        }
        if (screen !== formOpened) return;
    }
    currentEditBirdId = birdId;
    editedVersion = (birdId && BirdDB.getBird(birdId)?.updatedAt) || '';
    const modal = document.getElementById('birdModal');
    const title = document.getElementById('birdModalTitle');
    const form = document.getElementById('birdForm');
    
    if (!modal || !form) return;
    
    document.getElementById('birdBirthDate').min = BirdDB.OLDEST_BIRTH;
    document.getElementById('birdBirthDate').max = PedigreeGenerator.localDate(new Date());   // まだ来ていない日は選べない
    updateParentSelectors();
    fillColourField();
    phaseStored = null; phaseChosen = {}; setAside = {}; derivedLoci = new Set();
    document.getElementById('phaseFields')?.replaceChildren();   // 前に開いた個体の相を残さない
    generateGenotypeFields();
    // 親と羽色を変えたら相の推定をやり直す
    ['birdSire', 'birdDam'].forEach(id => { const el = document.getElementById(id); if (el) el.onchange = () => { refreshPedigreeFields(); refreshPhaseFields(); if (derivedLoci.size) showToast(t('derived_review').replace('{items}', [...derivedLoci].map(locusLabel).join(', '))); }; });
    
    if (birdId) {
        title.textContent = t('edit');
        const bird = BirdDB.getBird(birdId);
        if (bird) {
            document.getElementById('birdName').value = bird.name || '';
            document.getElementById('birdCode').value = bird.code || '';
            document.getElementById('birdSex').value = bird.sex;
            const born = document.getElementById('birdBirthDate');
            if (BirdDB.isLater(bird.birthDate)) born.max = bird.birthDate;   // 日付の遅れた端末でも、ほかの欄を直して保存できるように
            born.value = bird.birthDate || '';
            document.getElementById('birdLineage').value = bird.lineage || '';
            document.getElementById('birdNotes').value = bird.notes || '';
            document.getElementById('birdInbreedingGen').value = bird.inbreedingGen || 0;
            document.getElementById('birdStatus').value = BirdDB.isAway(bird) ? bird.status : '';
            derivedLoci = new Set((Array.isArray(bird.fromParents) ? bird.fromParents : []).filter(l => LOCI_MASTER[l]));
            
            // 父・母: 血統欄にだけ書かれた親や、登録されていない親の ID も出す（以前は空欄になり、保存すると親が消えた）
            [['birdSire', 'sire'], ['birdDam', 'dam']].forEach(([id, side]) => {
                const el = document.getElementById(id), parent = bird.pedigree?.[side] || bird[side]?.id || '';
                if (parent && ![...el.options].some(o => o.value === parent)) { const ref = bird[side] || {}, option = new Option(ref.name || ref.code || parent, parent); Object.assign(option.dataset, { name: ref.name || '', code: ref.code || '' }); el.add(option); }   // 名前も持つ: 開いている間に別の窓で記録が無くなっても、名前の無い親にしない
                el.value = parent;
            });
            
            // 欄は、記録の性別の選択肢で作り直してから値を入れる
            generateGenotypeFields();
            formSex = bird.sex;
            if (bird.genotype) {
                // 「不明」と記録した座位と、記録に書かれていない座位は空欄（野生型と確かめた記録に変えない）
                UI_GENOTYPE_LOCI.forEach(config => {
                    const el = document.getElementById('geno_' + config.key), v = view.recorded[config.source] || '';
                    if (el) setGenotype(el, config.source, v);
                });
                showDerivedMarks();
                phaseStored = bird.genotype;
                refreshPhaseFields();
            }
            // 羽色の欄: 入力した羽色なら表示し、遺伝子型から導いた羽色なら「遺伝子型から導く」
            const colourEl = document.getElementById('birdColor');
            const open = UI_GENOTYPE_LOCI.some(c => !document.getElementById('geno_' + c.key)?.value);   // 「不明」の座位があれば、羽色は遺伝子型から導けないので、記録の羽色を出す
            if (colourEl) colourEl.value = (bird.observed && (open || bird.observed.source !== 'genotype') && bird.observed.baseColor) || '';
        }
    } else {
        title.textContent = t('register');
        form.reset();
        formSex = document.getElementById('birdSex').value;
        generateGenotypeFields();   // 前に開いた個体の性別の選択肢を残さない
    }
    refreshPedigreeFields((birdId && BirdDB.getBird(birdId)?.pedigree) || BirdDB.createEmptyPedigree());
    
    formAtOpen = JSON.stringify(formRequest());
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
 * （内部の ID は画面に出ないので、以前は見えているコードを入れても、登録済みの個体につながらなかった）。登録から消した個体の控えも同じに探す。
 * どれにも無ければ書かれた文字のまま持つ。「不明」と書いた欄は、空欄と同じ
 */
function ancestorFromEntry(text, field = '') {
    if (BirdDB.isUnknownName(text)) return null;
    const list = ancestorMatches(text, field);
    return list.length === 1 ? list[0].id : text.trim();   // 2羽に当てはまる文字では、どちらとも決めない（保存のときに聞く）
}

/** 祖先の欄（field）の文字に当てはまる個体。番号・「名前 (コード)」・コード・名前の順に見て、当てはまった段の個体を返す。2羽以上なら、欄の性別に合うものを先に取る */
function ancestorMatches(text, field) {
    // 名前だけが同じ、欄と逆の性別の個体は別の鳥。黙って結ぶと、性別が合わないと断られて、祖先の名前を書けない
    const other = !field ? null : /sire$/.test(field) ? 'female' : 'male';
    const s = BirdDB.nameKey(text), same = v => !!v && BirdDB.nameKey(v) === s, all = [...BirdDB.getAllBirds(), ...BirdDB.leftBirds().filter(k => !k.written)];   // 手で書いた祖先は、書いた文字のまま BirdDB が見分ける
    const list = [b => same(b.id), b => same(birdTag(b)), b => same(b.code), b => same(b.name) && b.sex !== other].map(fits => all.filter(fits)).find(l => l.length) || [];
    const fitting = list.filter(b => b.sex === (/sire$/.test(field) ? 'male' : 'female'));
    return list.length > 1 && field && fitting.length ? fitting : list;
}

/** 登録画面で入力した血統（父・母の欄と、手で書いた祖父母・曾祖父母）。親の記録から出している欄（readOnly）は入力ではないので入れない */
function formPedigree() {
    const pedigree = BirdDB.createEmptyPedigree();
    BirdDB.withSnapshot(() => Object.keys(pedigree).forEach(k => {
        const el = document.getElementById({ sire: 'birdSire', dam: 'birdDam' }[k] || 'pedigree_' + k);
        if (!el || el.readOnly) return;
        if (k === 'sire' || k === 'dam') pedigree[k] = el.value || null;
        // 触っていない欄は、記録のまま返す（手で書いた祖先を、あとから登録した同じ名前の別の個体に、黙ってつながない）
        else pedigree[k] = el.value === el.dataset.shown ? el.dataset.id || null : ancestorFromEntry(el.value, k);
    }));
    return pedigree;
}

/** 登録画面に出ている血統（父・母を選び直したとき、前の親につながる、手で書いた祖先を外すために持つ） */
let shownPedigree = null;
/** 欄に出したときの、登録にある血統。利用者が、見えていた祖先を直した・消したのかを、これと比べて決める */
let recordedPedigree = null;

/**
 * 祖父母・曾祖父母の欄を、保存済みの血統（stored）か、いま選んでいる父・母に合わせて書き直す。
 * 登録済みの親の記録にある祖先は、その記録から出し、ここでは直せない（直すのは親の記録）
 */
function refreshPedigreeFields(stored) {
    const form = formPedigree();
    const base = stored ? { ...stored, sire: form.sire, dam: form.dam } : BirdDB.dropReplacedParent(form, shownPedigree);
    const { pedigree: merged, fixed, recorded } = BirdDB.tryPedigree(currentEditBirdId, base, stored || recordedPedigree || {});
    Object.keys(merged).filter(k => k !== 'sire' && k !== 'dam').forEach(k => {
        const el = document.getElementById('pedigree_' + k);
        if (!el) return;
        const bird = merged[k] ? BirdDB.getBird(merged[k]) : null;
        const kept = !bird && merged[k] ? BirdDB.keptRef(merged[k]) : null;   // 登録から消した祖先は、内部の ID ではなく残っている名前で出す
        el.value = bird ? birdTag(bird) : kept ? birdTag(kept) : merged[k] || '';
        el.dataset.id = merged[k] || '';
        el.dataset.shown = el.value;
        el.readOnly = fixed.includes(k);
        el.style.opacity = el.readOnly ? '0.6' : '';
    });
    shownPedigree = merged;
    recordedPedigree = recorded;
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
        if (el?.value) derivedLoci.add(config.source);
    });
    showDerivedMarks();
    const colourEl = document.getElementById('birdColor');
    if (colourEl) colourEl.value = d.colour || '';
    ['birdSire', 'birdDam'].forEach((id, i) => {
        const el = document.getElementById(id), want = i === 0 ? d.sire : d.dam;
        if (el && want && [...el.options].some(o => o.value === want)) el.value = want;
    });
    refreshPedigreeFields();
    // 相: 父も母も登録の個体なら、登録の記録から求める。手で入力した親の子は、記録からは分からないので、交配表から決まった並べ方を選んでおく
    phaseStored = d.sire && d.dam ? {} : rec.haplotypes || {};
    refreshPhaseFields();
}

function closeBirdForm() {
    const modal = document.getElementById('birdModal');
    if (modal) { modal.classList.remove('active'); releaseModal(modal); }
    currentEditBirdId = null;
    releaseSave?.();   // 保存の答えを待っている間に閉じた: 欄を解く（次に開いた個体の欄が、止まったままだった）
    phaseAsk++;
    formOpened++;
    if (selectorsWait) redrawBirds();   // 開いている間に変わった登録（別のタブなど）を、選ぶ欄と結果に反映する
}

/** 直してほしい血統の欄を開き、そこへ動かす */
function goToPedigreeField(field) {
    const el = document.getElementById({ sire: 'birdSire', dam: 'birdDam', '': 'birdBirthDate' }[field] || 'pedigree_' + field);
    if (!el) return;
    if (el.closest('details')) el.closest('details').open = true;
    el.scrollIntoView({ block: 'center' });
    el.focus({ preventScroll: true });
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
            options = sex === 'male' ? source.male : sex === 'female' ? source.female : [];   // 性別不明では選べない（オスとメスで、ありうる値が違う）
        } else {
            // Autosomal locus
            options = source.options;
        }
        return {
            key: config.key, source: config.source,
            label: (LOCI_MASTER[config.source]?.name || {})[LANG === 'ja' ? 'ja' : 'en'] || config.label,
            options: options
        };
    });

    // 座位ごとの欄。「不明」が既定（入力しない座位を野生型として保存しない）
    container.innerHTML = loci.map(locus => `
        <div class="form-group">
            <label class="form-label">${locus.label}</label>
            <select id="geno_${locus.key}" data-locus="${locus.source}" onchange="derivedLoci.delete(this.dataset.locus); showDerivedMarks(); refreshPhaseFields()">
                <option value="">${t('unknown')}</option>
                ${locus.options.map(([val, label]) => `<option value="${val}">${label}</option>`).join('')}
            </select>
        </div>
    `).join('');
    linkLabels(container);
    showDerivedMarks();
    refreshPhaseFields();
}

/** 親の欄の値: 番号が無く、名前だけが記録にある親 */

/** 親の記録から導いた値の座位（交配結果からの登録）。利用者が選び直した座位は外す */
let derivedLoci = new Set();
const locusLabel = l => (LOCI_MASTER[l]?.name || {})[LANG === 'ja' ? 'ja' : 'en'] || l;
function showDerivedMarks() {
    document.querySelectorAll('#genotypeFields select').forEach(el => {
        const on = derivedLoci.has(el.dataset.locus) && el.value, mark = el.parentElement.querySelector('.derived-mark');
        if (!on) mark?.remove();
        else if (!mark) el.insertAdjacentHTML('afterend', `<div class="derived-mark" style="font-size:.75rem;color:var(--text-muted);">👪 ${escapeHtml(t('derived_mark'))}</div>`);
    });
}

/** 座位の欄に値を入れる。いまの性別の選択肢に無い記録の値（性別不明の個体の、伴性の座位）は、選択肢に足して見せる */
function setGenotype(el, locus, v) {
    if (v && ![...el.options].some(o => o.value === v)) {
        const source = GENOTYPE_OPTIONS[locus], found = [...(source.male || []), ...(source.female || []), ...(source.options || [])].find(([key]) => key === v);
        el.add(new Option(found ? found[1] : v, v));
    }
    el.value = v;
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

/** 相を選ぶ欄: 開いた個体の記録（ハプロタイプが示す相を、選ばれた状態で出す）と、最後の問い合わせの番号 */
let phaseStored = null, phaseAsk = 0;
/** 登録画面を開いた・閉じた回数（待つ間に画面が替わったかを見る）と、保存の答えを待っているか */
let formAtOpen = '';   // 開いたときの、登録の入力（formRequest）
let formOpened = 0, savingBird = false, releaseSave = null;   // releaseSave: 止めた欄とボタンを元に戻す

/** 利用者が選んだ相（組 → 並べ方の名前、「不明」は null）の、ただ1つの置き場所。欄は、いつもここから描く。いまの遺伝子型に無い並べ方は、サーバーが使わない */
let phaseChosen = {};

/** 登録画面の入力（BirdDB.recordsFromForm に渡す形）。相の推定に使う近い親子の記録（いま選んである父・母でつないだもの）を添える */
function formRequest(unseen = false) {
    const value = id => document.getElementById(id)?.value || '';
    return { sex: value('birdSex') || 'male', known: formGenotype(), unknown: formUnknownLoci(), colour: value('birdColor'), choices: phaseChosen, stored: phaseStored,
        ...BirdDB.kinOf({ id: currentEditBirdId, sex: value('birdSex') || 'male', pedigree: { sire: value('birdSire'), dam: value('birdDam') } }), ...(unseen ? { unseen } : {}) };
}

/**
 * 相の入力欄を、いまの入力に合わせて作り直す。並べ方・父母と子の記録からの推定・選ばれている相は、サーバー（genetics.php の BirdForm）が決める。
 * 「不明」のまま保存すると、繁殖計画は並べ方の平均と幅を出す。
 */
async function refreshPhaseFields() {
    const container = document.getElementById('phaseFields'), ask = ++phaseAsk;
    if (!container) return;
    await null;   // 続けて欄を直したとき（画面を開くときなど）は、最後の1回だけ聞く
    if (ask !== phaseAsk) return;
    // 連鎖する組の座位が2つ以上入力されていなければ、相は無い
    const known = formGenotype();
    let phases = {};
    if (Object.values(GenoData.linkageLoci()).some(loci => loci.filter(l => known[l]).length > 1)) {
        let failed = false;
        try { phases = (await BirdDB.recordsFromForm([formRequest()]))[0].phases; } catch (e) { failed = true; }
        if (ask !== phaseAsk) return;   // 待つ間に、入力を変えた・別の個体を開いた: 前の答えは使わない
        if (failed) {
            container.innerHTML = `<div class="form-group phase-failed"><span class="form-label">${t('phase')}</span> <button type="button" class="btn btn-small btn-outline" onclick="refreshPhaseFields()">🔄 ${escapeHtml(t('server_unreachable'))}</button></div>`;
            return;
        }
    }
    const focused = container.contains(document.activeElement) && (document.activeElement.dataset.group || 'retry');
    const name = l => (LOCI_MASTER[l]?.name || {})[LANG === 'ja' ? 'ja' : 'en'] || l;
    container.innerHTML = Object.entries(phases).map(([group, g]) => {
        const e = g.estimate;
        const note = !e ? '' : !e.consistent ? t('phase_estimate_conflict') : !e.informative ? ''
            : t(e.fixed ? 'phase_estimate_fixed' : 'phase_estimate') + ': ' + e.options.map(([label, p]) => `${label} ${p}%`).join(' / ') + (e.noDouble ? ` — ${t('phase_no_double')}` : '') + (e.priorSensitive ? ` ※${t('fam_prior_sensitive').replace(/^[※*]\s*/, '')}` : '');
        return `<div class="form-group">
            <label class="form-label">${t('phase')}（${escapeHtml(g.loci.map(name).join('–'))}）</label>
            <select data-group="${group}">
                ${['', ...g.labels].map(l => `<option value="${escapeHtml(l)}"${l === (g.selected || '') ? ' selected' : ''}>${l ? escapeHtml(l) : t('unknown')}</option>`).join('')}
            </select>
            <div class="phase-estimate" data-group="${group}" style="font-size:.8rem;color:var(--text-muted);margin-top:.25rem;">${escapeHtml(note)}</div>
        </div>`;
    }).join('');
    linkLabels(container);
    container.querySelectorAll('select').forEach(sel => { sel.onchange = () => { phaseChosen[sel.dataset.group] = sel.value || null; }; if (sel.dataset.group === focused) sel.focus(); });
    if (focused === 'retry') container.querySelector('select')?.focus();
}

/** 性別を替えて選べなくなり、よけてある伴性の値（性別 → 欄 → 値）と、欄を作ったときの性別 */
let setAside = {}, formSex = 'male';

/**
 * 性別を替えて遺伝子型の欄を作り直したとき（登録画面・家系図の共通）: 新しい選択肢にある値は残し、無くなった値だけをよける。
 * 性別を戻したら、よけた値を戻す。どちらの性別でも選べる座位は、よけないので、消した値が戻ることは無い。
 * before は作り直す前の値（欄 → 値）、selects は新しい欄 [欄, 要素]。よけた値の欄の並びを返す
 */
function carryBySex(aside, from, to, before, selects) {
    const lost = [];
    if (from) aside[from] = {};
    selects.forEach(([key, el]) => {
        const value = before[key] || '', has = v => !!v && [...el.options].some(o => o.value === v);
        if (has(value)) el.value = value;
        else if (value) { if (from) aside[from][key] = value; lost.push(el); }
        else if (has(aside[to]?.[key])) el.value = aside[to][key];
    });
    return lost;
}

/** 性別を変えたとき: 座位の欄を作り直し、羽色と、新しい性別の選択肢にある遺伝子型は残す。無くなった値は知らせ、性別を戻せば戻す */
function updateGenotypeOptions() {
    const container = document.getElementById('genotypeFields'), sex = document.getElementById('birdSex').value, fields = () => [...container.querySelectorAll('select')].map(el => [el.id, el]);
    const before = Object.fromEntries(fields().map(([id, el]) => [id, el.value]));
    generateGenotypeFields();
    const lost = carryBySex(setAside, formSex, sex, before, fields());
    formSex = sex;
    if (lost.length) showToast(t('sex_loci_cleared').replace('{loci}', lost.map(el => el.closest('.form-group').querySelector('label').textContent).join(', ')));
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
            males.map(b => `<option value="${escapeHtml(b.id)}" data-name="${escapeHtml(b.name || '')}" data-code="${escapeHtml(b.code || '')}">${escapeHtml(birdTag(b) + statusTag(b))}</option>`).join('');
    }
    
    if (damSelect) {
        damSelect.innerHTML = `<option value="">${t('unknown_or_external')}</option>` + 
            females.map(b => `<option value="${escapeHtml(b.id)}" data-name="${escapeHtml(b.name || '')}" data-code="${escapeHtml(b.code || '')}">${escapeHtml(birdTag(b) + statusTag(b))}</option>`).join('');
    }
    
    // 祖先の欄の候補
    const left = BirdDB.leftBirds().filter(b => b.name || b.code);   // 登録から消した個体も、祖先の欄では選べる
    [['ancestorMales', [...males, ...left.filter(b => b.sex !== 'female')]], ['ancestorFemales', [...females, ...left.filter(b => b.sex !== 'male')]]].forEach(([id, list]) => {
        const el = document.getElementById(id);
        if (el) el.innerHTML = list.map(b => `<option value="${escapeHtml(birdTag(b))}">`).join('');
    });

    const stats = BirdDB.getStats();
    const lineageList = document.getElementById('lineageList');
    if (lineageList) {
        lineageList.innerHTML = stats.lineages.map(l => `<option value="${escapeHtml(l)}">`).join('');
    }
}

/** 確認の文に出す個体の名前（5羽まで） */
const namesOf = birds => birds.slice(0, 5).map(b => birdTag(b)).join(', ') + (birds.length > 5 ? '…' : '');

/** 記録に書く親 {id, name, code}。登録に無い親は、いまの記録にある名前を残す */
function parentRef(id, side) {
    if (!id) return null;
    const kept = currentEditBirdId ? BirdDB.getBird(currentEditBirdId)?.[side] : null;
    // 開いている間に別の窓で消された親は、開いたときの名前で書く（以前は、内部の番号が確認の文に出て、名前の無い親として残った）
    const shown = document.getElementById({ sire: 'birdSire', dam: 'birdDam' }[side])?.selectedOptions[0]?.dataset;
    const { name = '', code = '' } = BirdDB.getBird(id) || (kept?.id === id ? kept : null) || BirdDB.keptRef(id) || shown || {};
    return { id, name, code };
}

/** 名前・コードが同じか（書き方の違いは見ない）。どちらかが空なら、同じではない */
const sameName = (a, b) => !!BirdDB.nameKey(a) && BirdDB.nameKey(a) === BirdDB.nameKey(b);

async function saveBird(event) {
    event.preventDefault();
    
    const name = document.getElementById('birdName').value.trim();
    const sex = document.getElementById('birdSex').value;
    
    if (!name) {
        showToast(t('enter_name_required'), 'error');
        document.getElementById('birdName').focus();
        return;
    }
    
    const sireId = document.getElementById('birdSire').value;
    const damId = document.getElementById('birdDam').value;

    // 親と祖先に、自分自身や自分の子孫を入れさせない
    const shown = recordedPedigree || {}, entered = formPedigree(), force = !!currentEditBirdId && (BirdDB.getBird(currentEditBirdId)?.updatedAt || '') !== editedVersion, tried = BirdDB.tryPedigree(currentEditBirdId, entered, shown, force), { pedigree } = tried;
    // 輪になるかは、保存したらどうなるか（tryPedigree）だけで決める
    const loopIn = ({ loop }, id) => loop && { ...BirdDB.loopError(loop.id, id), field: loop.field };
    // 直す前からあった食い違いでは、名前だけを直す保存まで断らない（一覧に ⚠️ が出る）
    const birthDate = document.getElementById('birdBirthDate').value, stored = currentEditBirdId && BirdDB.getBird(currentEditBirdId), old = [];
    if (stored) for (let x; (x = BirdDB.pedigreeProblem(currentEditBirdId, stored.pedigree, stored.birthDate, old));) old.push(x.key);
    const wrong = loopIn(tried, currentEditBirdId) || BirdDB.pedigreeProblem(currentEditBirdId, pedigree, birthDate, old);
    if (wrong) {
        showToast(wrong.error, 'error');
        goToPedigreeField(wrong.field);
        return;
    }

    // 祖先の欄の文字が2羽以上に当てはまる: 黙って切り離さず、「名前 (コード)」で選び直せることを言う
    for (const [field, text] of Object.entries(pedigree)) {
        const el = document.getElementById('pedigree_' + field), many = text && el && !el.readOnly && el.value !== el.dataset.shown && el.value.trim() === text ? ancestorMatches(text, field) : [];
        if (many.length > 1 && !await customConfirm(t('ancestor_many').replace('{role}', BirdDB.positionName(field)).replace('{text}', () => text).replace('{names}', () => namesOf(many)))) { goToPedigreeField(field); return; }
    }

    // 書いた祖先が、登録済みの子の記録にある親と違う: 記録のほうを使うので、黙って捨てずに言う
    const unused = tried.unused.filter(x => x.kept), clash = tried.unused.filter(x => !x.kept), nameOf = id => { const bird = BirdDB.getBird(id) || BirdDB.keptRef(id); return bird ? birdTag(bird) : id; };
    if (unused.length && !await customConfirm(t('ancestor_recorded').replace('{items}', () => unused.map(x => `${BirdDB.positionName(x.field)}: ${nameOf(x.id)} → ${nameOf(x.kept)}`).join('\n')))) { goToPedigreeField(unused[0].field); return; }
    // 同じ祖先を2か所に書いて、その親が違う: どちらが正しいか分からないので、どちらも使わない
    if (clash.length && !await customConfirm(t('ancestor_clash').replace('{items}', () => clash.map(x => `${BirdDB.positionName(x.field)}: ${x.name}`).join('\n')))) { goToPedigreeField(clash[0].field); return; }
    // 手で書いた祖先の名前を直した。ほかの個体の祖先でもあれば、同じ1羽の名前の直しか、別の鳥かを聞く
    const others = x => BirdDB.withSnapshot(() => BirdDB.writersOf(x.id)).filter(b => b.id !== currentEditBirdId && !b.away), shared = tried.renamed.filter(x => x.places.length || others(x).length);
    const apart = shared.length > 0 && !await customConfirm(t('ancestor_rename').replace('{items}', () => shared.map(x => `${x.was} → ${x.name} (${[...x.places.map(k => BirdDB.positionName(k)), namesOf(others(x))].filter(Boolean).join(', ')})`).join('\n')));

    const birdData = {
        name,
        code: document.getElementById('birdCode').value.trim(),
        sex,
        birthDate,
        lineage: document.getElementById('birdLineage').value.trim(),
        notes: document.getElementById('birdNotes').value.trim(),
        inbreedingGen: Math.max(0, parseInt(document.getElementById('birdInbreedingGen').value, 10) || 0),
        status: document.getElementById('birdStatus').value,
        fromParents: [...derivedLoci].filter(l => formGenotype()[l]),
        // 親は ID と名前だけ持つ（登録に無くなったときの表示用）。記録を丸ごと写すと、世代を重ねるたびに祖先の写しが入れ子で増える
        sire: parentRef(sireId, 'sire'),
        dam: parentRef(damId, 'dam'),
        pedigree: entered, shown, apart, force   // 書いたまま渡す（下見で付けた番号を渡すと、それを書いた文字と読んでしまう）
    };

    // 記録（座位・羽色・相）はサーバー（genetics.php の BirdForm）が作る。「不明」の座位があれば羽色が要る
    const screen = formOpened, button = event.submitter;
    if (savingBird) return;
    savingBird = true;
    if (button) button.disabled = true;
    const asked = BirdDB.recordsFromForm([formRequest()]), unlock = lockInputs(document.getElementById('birdForm'));
    const release = releaseSave = () => { releaseSave = null; savingBird = false; if (button) button.disabled = false; unlock(); };
    let record, conflicts = [];
    try {
        [record] = await asked;
        // 選べる羽色が無い組み合わせ: 「不明」の座位の変異が見た目に出ていないかを聞いてから登録する
        if (record.combination && !(stored && JSON.stringify(formRequest()) === formAtOpen) && await customConfirm(t('reg_combination').replace('{name}', () => record.name[LANG === 'ja' ? 'ja' : 'en'] || '')) && screen === formOpened) [record] = await BirdDB.recordsFromForm([formRequest(true)]);
        // 親子の記録が遺伝として成り立つか。親・羽色・遺伝子型・性別のどれも変えない保存では聞かない
        if (!record.error) conflicts = await recordConflicts({ ...birdData, pedigree, genotype: record.genotype, observed: record.observed, id: currentEditBirdId });
    }
    catch (e) { if (screen === formOpened) showToast(askFailure(e), 'error'); return; }
    finally { if (releaseSave === release) release(); }   // 待つ間に閉じたら、閉じた側が解いている
    await confirmAnswered();
    if (screen !== formOpened) return;   // 待つ間に画面を閉じた・別の個体を開いた
    // 羽色も「不明」の印も無い古い記録では、羽色・遺伝子型・親に触っていなければ、書いてあるまま残す（メモを足すだけの保存を断らない）
    if (record.error && stored && JSON.stringify(formRequest()) === formAtOpen) record = { genotype: stored.genotype, observed: stored.observed };
    if (record.error) {
        showToast(t(record.error), 'error');
        // 登録画面は長いので、直す欄（羽色）まで動かす
        const colourEl = document.getElementById('birdColor');
        if (colourEl) { colourEl.scrollIntoView({ block: 'center' }); colourEl.focus({ preventScroll: true }); }
        return;
    }
    Object.assign(birdData, { genotype: record.genotype, observed: record.observed });
    // 性別・羽色・遺伝子型の入力に触っていない: 書き方がそろうだけなので、個体に付いている独自の色の名前を残す
    const looks = r => JSON.stringify([r.sex, r.known, r.unknown, r.colour]);
    if (stored?.phenotype && looks(formRequest()) === looks(JSON.parse(formAtOpen))) birdData.phenotype = stored.phenotype;
    if (conflicts.length && !await customConfirm(t('save_conflict').replace('{items}', () => conflicts.join('\n')))) return;
    // 選んである親が、開いている間に別の窓で登録から消された
    const told = new Set(), lostParents = () => [birdData.sire, birdData.dam].filter(p => p?.id && !told.has(p.id) && !BirdDB.getBird(p.id) && ![stored?.sire?.id, stored?.dam?.id].includes(p.id));
    const agreeLost = async lost => { lost.forEach(p => told.add(p.id)); return !lost.length || customConfirm(t('parent_gone').replace('{names}', () => lost.map(birdTag).join(', '))); };
    if (!await agreeLost(lostParents())) return;

    // 保存できなかったら（ブラウザの保存の上限など）、画面を閉じずに入力を残す。理由は BirdDB.save が知らせる
    let editing = currentEditBirdId, agreed = editedVersion;   // agreed: 上書きしてよいと分かっている、記録の版
    if (editing) {
        const now = BirdDB.getBird(editing);
        if (now && (now.updatedAt || '') !== agreed) agreed = now.updatedAt || '';
        // 編集を始めたあとに、別のタブで消された・直された: 黙って捨てず、上書きもせず、聞く
        if (!now) { if (!await customConfirm(t('edit_gone'))) return; birdData.relink = editing; birdData.whole = true; editing = null; }   // 同じ個体なので、同じ番号で戻す
        else if ((now.updatedAt || '') !== editedVersion && !await customConfirm(t('edit_conflict'))) return;
        else if (now.sex !== sex) {
            // 新しい性別と合わない欄に居る子（不明 → メスで、父の欄に居るときも）。不明にするときは、いまの性別の欄の子
            const side = { male: 'dam', female: 'sire' }[sex] || (now.sex === 'male' ? 'sire' : 'dam'), young = BirdDB.getAllBirds().filter(b => (b.pedigree?.[side] || b[side]?.id) === now.id);
            if (young.length && !await customConfirm(t('parent_sex').replace('{n}', young.length).replace('{names}', () => namesOf(young)))) return;
        }
    }
    if (!editing && !birdData.relink) {
        // 消した親と同じ名前・コード: 同じ鳥なら、子孫の記録とのつながりを戻す（別の番号で登録すると、親子の組が「血縁なし」になる）
        const gone = BirdDB.goneBird({ name, code: birdData.code, sex }), looped = gone && BirdDB.validatePedigree(gone.id, pedigree);
        if (gone && !looped && await customConfirm(t('relink_parent').replace('{name}', () => gone.name).replace('{n}', gone.birds.length).replace('{names}', () => namesOf(gone.birds)))) birdData.relink = gone.id;
        else {
            const twin = BirdDB.getAllBirds().find(b => (sameName(b.name, name) && b.sex === sex) || sameName(b.code, birdData.code));
            if (twin && !await customConfirm(t('same_name').replace('{name}', () => birdTag(twin)))) return;
        }
    }
    if (editing && birdData.code && birdData.code !== stored?.code) {
        const twin = BirdDB.getAllBirds().find(b => b.id !== editing && sameName(b.code, birdData.code));
        if (twin && !await customConfirm(t('same_code').replace('{code}', () => birdData.code).replace('{name}', () => birdTag(twin)))) return;
    }
    // 手で書いた祖先に、この個体と同じ名前・コードがある: 同じ鳥なら、血縁をつなぐ
    // 性別が分かったときにも聞く（性別が不明のあいだは、父の欄か母の欄かが決まらないので聞けない）
    const renamed = !editing || name !== stored?.name || birdData.code !== stored?.code || sex !== stored?.sex, links = [];
    const back = editing && renamed ? BirdDB.goneBird({ ...birdData, id: editing }) : null;
    if (back && await customConfirm(t('relink_parent').replace('{name}', () => back.name).replace('{n}', back.birds.length).replace('{names}', () => namesOf(back.birds)))) links.push({ id: back.id });
    const written = renamed ? BirdDB.handwrittenAncestor({ ...birdData, pedigree, id: editing }) : null;
    if (written && await customConfirm(t('link_ancestor').replace('{text}', () => written.text).replace('{n}', written.birds.length).replace('{names}', () => namesOf(written.birds)))) links.push(written);
    if (links.length) birdData.links = links;
    // 聞いている間にも、別の窓は動く: 親が消えた・この個体が直された・控えから戻されたなら、保存の直前にもう一度聞く（以前は、別の窓の直しを黙って上書きした）
    for (let again = true; again && screen === formOpened;) {
        again = false;
        if (birdData.relink && BirdDB.getBird(birdData.relink)) { editing = birdData.relink; delete birdData.relink; agreed = null; }   // もう戻っている: 2羽にせず、その記録を直す
        const lost = lostParents(), now = editing && BirdDB.getBird(editing);
        if (lost.length) { if (!await agreeLost(lost)) return; again = true; }
        else if (now && (now.updatedAt || '') !== agreed) { agreed = now.updatedAt || ''; if (!await customConfirm(t('edit_conflict'))) return; again = true; }
    }
    if (screen !== formOpened) return;
    // 聞いている間に、別の窓で血統が変わって輪になった・この個体が消された
    const late = loopIn(BirdDB.tryPedigree(editing, entered, shown, force), editing);
    if (late) { showToast(late.error, 'error'); goToPedigreeField(late.field); return; }
    if (editing && !BirdDB.getBird(editing)) { showToast(t('bird_not_found'), 'error'); return; }
    const was = editing && BirdDB.getBird(editing), saved = editing ? BirdDB.updateBird(editing, birdData) : BirdDB.addBird(birdData);
    if (!saved) return;
    document.querySelectorAll('#toasts .toast-error').forEach(el => el.remove());   // 直して保存できた: 前の「直してください」を残さない
    showToast(t(editing ? 'updated' : 'registered'), 'success');
    // 親の記録を直した: その記録から導いた値を持つ子を、見直す個体として言う（子の値は、黙って替えない）
    if (was) derivedFrom([[was, saved]]).then(review => { if (review.length) showToast(t('derived_review').replace('{items}', () => review.slice(0, 5).join(' / ') + (review.length > 5 ? '…' : '')), 'info'); });

    closeBirdForm();
}

/**
 * 直した親（[直す前, 直したあと] の並び）の子のうち、変わった座位の値を親の記録から導いてあるもの。「名前 (座位, …)」の並び。
 * 記録に書かれた遺伝子型は、BirdRecord::view の読み（recorded）で比べる（座位の欄とハプロタイプのどちらに書かれていても同じ）。
 * 読みを聞けなければ、変わっていないとは言えないので、導いた座位をすべて挙げる
 */
async function derivedFrom(edits) {
    const told = b => (Array.isArray(b.fromParents) ? b.fromParents : []).filter(l => LOCI_MASTER[l]);
    const pairs = edits.map(([was, now]) => [was, now, BirdDB.getOffspring(now.id).filter(b => told(b).length)]).filter(([, , young]) => young.length);
    let views = null;
    try { views = await BirdDB.views(pairs.flatMap(([was, now]) => [was, now])); } catch (e) { console.warn('derivedFrom:', e.message); }
    return pairs.flatMap(([was, now, young], i) => {
        const all = !views || was.observed?.baseColor !== now.observed?.baseColor || was.sex !== now.sex, moved = l => views[2 * i].recorded[l] !== views[2 * i + 1].recorded[l];
        return young.map(b => [b, told(b).filter(l => all || moved(l))]).filter(([, loci]) => loci.length).map(([b, loci]) => `${birdTag(b)} (${loci.map(locusLabel).join(', ')})`);
    });
}

/**
 * これから保存する個体と、その親・子の組で、遺伝として成り立たないもの（判定は genetics.php）。文の一覧。
 * 親・子の片方しか登録に無ければ、もう一方は「何も分からない個体」として聞く
 */
async function recordConflicts(bird) {
    const before = bird.id && BirdDB.getBird(bird.id), key = b => JSON.stringify([BirdDB._viewKey(b), b.sire?.id || null, b.dam?.id || null]);
    return before && key(before) === key(bird) ? [] : trioConflicts(triosOf(bird));
}

/** 個体 bird が子か親である、[子, 父, 母] の組 */
function triosOf(bird) {
    const at = id => (id && id === bird.id ? bird : id ? BirdDB.getBird(id) : null);
    return [bird, ...(bird.id ? BirdDB.getOffspring(bird.id) : [])].map(c => [c, at(c.sire?.id || c.pedigree?.sire), at(c.dam?.id || c.pedigree?.dam)]).filter(([, s, d]) => s || d);
}

/** [子, 父, 母] の組のうち、遺伝として成り立たないもの。文の一覧（同じ組は1度だけ聞く） */
async function trioConflicts(all) {
    const trios = [...new Map(all.map(x => [x.map(b => b?.id || '').join(' '), x])).values()], record = (b, sex) => ({ sex: b?.sex || sex, phenotype: b?.observed || {}, genotype: b?.genotype || {}, fromDB: !!b });
    const out = [], size = GenoData.data().maxOffspring;
    // 同じ父母の子たち（これから保存する個体は、保存する内容で見る）
    const saving = new Map(trios.map(([c]) => [c.id || '', c])), broods = [...new Map(trios.filter(([, s, d]) => s && d).map(([, s, d]) => [`${s.id} ${d.id}`, [s, d]])).entries()].map(([key, [s, d]]) => {
        const mine = trios.filter(([, x, y]) => x && y && `${x.id} ${y.id}` === key).map(([c]) => c), own = new Set(mine);
        const rest = s.id && d.id ? BirdDB.getOffspring(s.id).filter(b => !saving.has(b.id) && (b.sire?.id || b.pedigree?.sire) === s.id && (b.dam?.id || b.pedigree?.dam) === d.id) : [];
        return { s, d, children: [...own, ...rest].slice(0, size) };
    }).filter(b => b.children.length > 1);
    for (let i = 0; i < trios.length; i += size) {
        const part = trios.slice(i, i + size), answer = await askServer(JSON.stringify({ action: 'checkConsistency', trios: part.map(([c, s, d]) => ({ sire: record(s, 'male'), dam: record(d, 'female'), child: record(c, 'unknown') })) }));
        if (!answer.success) throw new Error(answer.error);
        answer.results.forEach((r, j) => { if (r.consistent === false) out.push(`⛔ ${part[j].filter(Boolean).map(birdTag).reduce((c, p, k) => (k === 1 ? `${c} ← ${p}` : `${c} × ${p}`))}: ${(r.loci || []).map(locusLabel).join(', ')}${(r.nonPenetranceLoci || []).length ? ` (ℹ️ ${t('fam_non_penetrance')})` : ''}`); });
    }
    for (let i = 0; i < broods.length; i += size) {
        const part = broods.slice(i, i + size), answer = await askServer(JSON.stringify({ action: 'checkConsistency', trios: [], broods: part.map(b => ({ sire: record(b.s, 'male'), dam: record(b.d, 'female'), children: b.children.map(c => record(c, 'unknown')) })) }));
        if (!answer.success) throw new Error(answer.error);
        answer.broods.forEach((loci, j) => { if (loci.length) out.push('⛔ ' + broodText(part[j].children, part[j].s, part[j].d, loci)); });
    }
    return out;
}

/** きょうだいどうしが合わないことの文。1羽ずつなら成り立つ子が、同じ父母からそろっては生まれない */
function broodText(children, sire, dam, loci) {
    return t('brood_conflict').replace('{names}', () => namesOf(children)).replace('{parents}', () => `${birdTag(sire)} × ${birdTag(dam)}`).replace('{loci}', () => loci.map(locusLabel).join(', '));
}

/** 一覧に出ているが、もう登録に無い個体（別のタブで消した）を押したとき */
function birdGone() {
    showToast(t('bird_not_found'), 'error');
    BirdDB.changed();
}

function editBird(id) {
    if (!BirdDB.getBird(id)) { birdGone(); return; }
    openBirdForm(id);
}

async function deleteBird(id) {
    const bird = BirdDB.getBird(id);
    if (!bird) { birdGone(); return; }
    const young = BirdDB.descendantsOnRecord(id);
    let note = young.length ? '\n' + t('delete_parent').replace('{n}', young.length).replace('{names}', () => namesOf(young)) : '';
    // 父母の相の証拠になっている子: 消すと、その分の証拠も消える
    const parents = [bird.pedigree?.sire, bird.pedigree?.dam].map(p => p && BirdDB.getBird(p)).filter(Boolean);
    const open = parents.filter(p => BirdDB.knownView(p)?.phaseOpen.length);   // もう読んである分だけで決める（答えを待つと、削除を押しても確認が出ない間ができる）
    if (open.length) note += '\n' + t('delete_evidence').replace('{names}', () => namesOf(open));
    if (!await customConfirm(`${birdTag(bird)}${note}\n${t('confirm_delete')}`)) return;
    if (!BirdDB.getBird(id)) { birdGone(); return; }   // 聞いている間に、別のタブで消された
    if (!BirdDB.deleteBird(id)) return;
    showToast(t('deleted'), 'success');
}

// ========================================
// 血統書表示
// ========================================
let currentPedigreeBirdId = null, pedigreeFor = 0;   // pedigreeFor: プレビューを作ったときの登録の版

/** 画面で選んだ世代の数。プレビュー・印刷・HTML で同じ値を使う（以前は印刷と HTML だけ、いつも4世代だった） */
function pedigreeGenerations() {
    return parseInt(document.querySelector('input[name="pedigreeGen"]:checked')?.value || '3', 10);
}

async function showPedigree(birdId) {
    currentPedigreeBirdId = birdId; pedigreeFor = BirdDB._revision || 0;
    const bird = BirdDB.getBird(birdId);
    // 祖先も、定義に無い組み合わせの羽色の名前はサーバーが遺伝子型から作るので、先に聞いておく
    const drawn = node => (node ? [...(node.bird ? [node.bird] : []), ...drawn(node.sire), ...drawn(node.dam)] : []);
    const unread = !bird ? [] : [bird, ...drawn(BirdDB.getAncestors(birdId, 5)).filter(b => !b.observed?.baseColor)].filter(b => !BirdDB.knownView(b));
    if (unread.length) {
        try { await whileAsking(BirdDB.views(unread)); } catch (e) { showToast(askFailure(e), 'error'); return; }
        if (currentPedigreeBirdId !== birdId) return;   // 待つ間に別の個体を開いた・閉じた
    }
    const modal = document.getElementById('pedigreeModal');
    const preview = document.getElementById('pedigreePreview');
    
    if (!modal || !preview) return;
    
    const html = PedigreeGenerator.generateHTML(birdId, { generations: pedigreeGenerations() });
    
    if (!html) { closePedigreeModal(); birdGone(); return; }
    const reopened = modal.classList.contains('active');
    preview.innerHTML = `<iframe srcdoc="${escapeHtml(html)}" title="${escapeHtml(t('pedigree_preview'))}"></iframe>`;
    // 血統書の中を押したあとも、Esc で閉じる（キーの入力が枠の中へ行くので、中でも受ける）
    const frame = preview.firstElementChild;
    frame.onload = () => frame.contentDocument.addEventListener('keydown', e => { if (e.key === 'Escape') closePedigreeModal(); });
    
    modal.classList.add('active');
    if (!reopened) focusModal(modal);   // 世代を替えただけなら、選んでいた欄に留まる
}

function closePedigreeModal() {
    const modal = document.getElementById('pedigreeModal');
    if (modal) { modal.classList.remove('active'); releaseModal(modal); }
    currentPedigreeBirdId = null;
}

/** 血統書を開いている間に、別のタブでその個体が消された: 知らせて閉じる */
function pedigreeGone() {
    if (!currentPedigreeBirdId || BirdDB.getBird(currentPedigreeBirdId)) return false;
    closePedigreeModal(); birdGone();
    return true;
}

function printPedigree() {
    if (!pedigreeGone() && currentPedigreeBirdId) {
        PedigreeGenerator.print(currentPedigreeBirdId, { generations: pedigreeGenerations() });
    }
}

function downloadPedigreeHTML() {
    if (!pedigreeGone() && currentPedigreeBirdId) {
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

/** ファイルとして保存する。保存の確認を出すブラウザ（iPhone など）があるので、しばらくしてから片づける（すぐ片づけると、保存できないことがある） */
function saveFile(blob, name) {
    try {
        const a = document.createElement('a'), url = URL.createObjectURL(blob);
        a.href = url;
        a.download = name;
        a.click();
        setTimeout(() => URL.revokeObjectURL(url), 60000);
        return true;
    } catch (e) { console.error('saveFile:', e); showToast(t('save_file_failed'), 'error'); return false; }
}

function exportBirdDB() {
    const json = BirdDB.exportJSON();
    if (json === null) { showToast(t(BirdDB.lockReason() || 'no_export_data'), 'error'); return; }
    const blob = new Blob([json], { type: 'application/json' });
    if (saveFile(blob, `genoforge_${BirdDB.getMode() === 'demo' ? 'demo' : 'birds'}_${fileStamp()}.json`)) showToast(t('exported'));
}

/** デモの個体を、最初の状態に戻す */
async function resetDemo() {
    if (!await customConfirm(t('demo_reset_confirm'))) return;
    if (!await BirdDB.resetDemoData()) return;
    FamilyMap.leaveMode();
    FamilyMap.enterMode();
}

/** 個体の読み込み（JSON・CSV）。文字コードは UTF-8 で読めなければ、Excel が使う地域の文字コードで読む */
async function importBirdDB(input) {
    const file = input.files[0];
    if (!file) return;
    // 欄は先に空にする（読めなかったファイルを、同じ名前で直して選び直せるように）
    const reading = file.arrayBuffer();
    input.value = '';
    let bytes, text;
    try { bytes = await reading; } catch (e) { showToast(t('file_unreadable'), 'error'); return; }
    try { text = new TextDecoder('utf-8', { fatal: true }).decode(bytes); }
    catch (e) {
        const encoding = { ja: 'shift_jis', th: 'windows-874' }[LANG] || 'windows-1252';
        text = new TextDecoder(encoding).decode(bytes);
        // 文字コードは当て推量なので、名前が正しく読めているかを見てもらう
        const rows = BirdDB.parseCSV(text), at = rows[0].findIndex(h => /^\s*name\s*$/i.test(h) || h.trim().toLowerCase() === t('name').toLowerCase());
        const first = /\.csv$/i.test(file.name) ? (rows[1] || [])[at < 0 ? 0 : at] : /"name"\s*:\s*"([^"]*)"/.exec(text)?.[1];
        if (!await customConfirm(t('import_encoding').replace('{encoding}', encoding).replace('{name}', () => first || '—'))) return;
    }
    // デモの控えを、自分の登録に黙って混ぜない（1羽ずつしか消せない）
    if (!/\.csv$/i.test(file.name) && BirdDB.getMode() === 'user') {
        let kept = null;
        try { kept = JSON.parse(text); } catch (e) { /* 読めないことは、このあと知らせる */ }
        if (kept?.mode === 'demo' && Array.isArray(kept.birds) && kept.birds.length
            && !await customConfirm(t('import_demo').replace('{n}', kept.birds.length))) return;
    }
    // デモの画面で、自分の登録の控えを読もうとしている
    if (!/\.csv$/i.test(file.name) && BirdDB.getMode() === 'demo') {
        let own = null;
        try { own = JSON.parse(text); } catch (e) { /* 読めないことは、このあと知らせる */ }
        if (own && own.mode !== 'demo' && Array.isArray(own.birds) && own.birds.length
            && !await customConfirm(t('import_into_demo').replace('{n}', own.birds.length).replace('{m}', Array.isArray(own.familyMaps) ? own.familyMaps.length : 0))) return;
    }
    const sameCodes = () => { const met = new Map(); BirdDB.getAllBirds().forEach(b => { const k = BirdDB.nameKey(b.code); if (k) met.set(k, [...(met.get(k) || []), b.code]); }); return [...met.values()].filter(l => l.length > 1).map(l => l[0]); }, codesBefore = sameCodes(), before = new Map([...BirdDB.leftBirds(), ...BirdDB.getAllBirds()].map(b => [b.id, b])), touched = [];
    let result = /\.csv$/i.test(file.name) ? await whileAsking(BirdDB.importCSV(text)) : await whileAsking(BirdDB.importJSON(text, 'merge'));
    if (!result.success) { showToast(t('error') + ': ' + result.error, 'error'); return; }
    // 登録済みの個体の中身がファイルと違う: ファイルの中身に替えるかを聞く（控えから戻せるように）
    const added = result.count;
    touched.push(...(result.touched || []));
    let left = result.existing || 0, failed = '';
    // 替えるのは、名前を見せて聞いた個体だけ。聞いている間に別の窓で直された個体は、もう一度聞く
    for (let ask = result; ask.changed;) {
        if (!await customConfirm(t('import_changed').replace('{n}', ask.changed).replace('{names}', () => ask.changedNames.slice(0, 5).join(', ') + (ask.changed > 5 ? '…' : ''))
            + (ask.newer ? '\n' + t('import_newer').replace('{n}', ask.newer) : ''))) break;
        const replaced = await whileAsking(BirdDB.importJSON(text, 'update', ask.versions));
        if (!replaced.success) { failed = t('error') + ': ' + replaced.error; break; }   // 足した分は入っている。その知らせと一覧の更新は続ける
        left -= replaced.replaced;
        touched.push(...(replaced.touched || []));
        ['loops', 'ignored'].forEach(k => { result[k] = [...new Set([...(result[k] || []), ...(replaced[k] || [])])]; });   // 置き換えで血統が輪になり、親の欄を外した個体と、使わなかった祖先
        if (replaced.replaced) showToast(t('import_replaced').replace('{n}', replaced.replaced), 'success');
        ask = replaced;
    }
    const rows = list => list.slice(0, 10).join(', ') + (list.length > 10 ? '…' : ''), skipped = result.skipped || [], badDates = result.badDates || [], badDarkness = result.badDarkness || [];
    const notes = failed ? [failed] : [];
    const wrong = await reviewImported([...new Set(touched)], before, notes);
    if (left) notes.push(t('import_existing').replace('{n}', left));
    if (result.repeated?.length) notes.push(t('import_repeated').replace('{names}', () => rows(result.repeated)));
    const doubled = sameCodes().filter(c => !codesBefore.includes(c));
    if (doubled.length) notes.push(t('import_same_code').replace('{codes}', () => rows(doubled)));
    if (result.sameIds?.length) notes.push(t('import_csv_same_id').replace('{rows}', rows(result.sameIds)));
    if (result.ignoredColumns?.length) notes.push(t('import_ignored_columns').replace('{columns}', () => rows(result.ignoredColumns)));
    if (result.twoNames?.length) notes.push(t('import_albs_name').replace('{names}', () => rows(result.twoNames)));
    if (result.badEyes?.length) notes.push(t('import_bad_eye').replace('{rows}', rows(result.badEyes)));
    if (result.ignored?.length) notes.push(t('import_ignored').replace('{birds}', () => rows(result.ignored)));
    if (result.clashing?.length) notes.push(t('import_colour_mismatch').replace('{birds}', () => rows(result.clashing)));
    const unused = ['sameIds', 'ignoredColumns', 'badEyes', 'ignored', 'clashing'].some(k => result[k]?.length);
    if (badDarkness.length) notes.push(t('import_bad_darkness').replace('{n}', badDarkness.length).replace('{rows}', rows(badDarkness)));
    if (skipped.length) notes.push(t('import_skipped').replace('{n}', skipped.length).replace('{rows}', rows(skipped)));
    if (result.maps) notes.push(t('import_maps').replace('{n}', result.maps));
    if (result.mapsUnread) notes.push(t('import_maps_unread').replace('{n}', result.mapsUnread));
    if (result.mapsFailed) notes.push(t('import_maps_failed').replace('{n}', result.mapsFailed));
    const unreadable = result.unreadable || [], loops = result.loops || [], badBirths = result.badBirths || [];
    if (loops.length) notes.push(t('import_loop').replace('{names}', () => rows(loops)));
    if (result.mapsStrange) notes.push(t('import_maps_strange').replace('{birds}', () => rows(result.mapsStrange)));
    const later = result.laterBirths || [];
    if (later.length) notes.push(t('import_later_birth').replace('{today}', PedigreeGenerator.localDate(new Date())).replace('{names}', () => rows(later)));
    if (badBirths.length) notes.push(t('import_bad_birth').replace('{names}', () => rows(badBirths)));
    if (unreadable.length) notes.push(t('import_unreadable').replace('{birds}', () => rows(unreadable)));
    if (badDates.length) notes.push(t('import_bad_dates').replace('{rows}', rows(badDates)));
    showToast([`${added} ${t('imported_count')}`, ...notes].join('\n'), failed || wrong || unused || skipped.length || badDates.length || badDarkness.length || unreadable.length || loops.length || badBirths.length || result.mapsFailed || result.mapsUnread || result.mapsStrange || later.length || result.repeated?.length || doubled.length ? 'error' : notes.length ? 'info' : 'success');
}

/**
 * 読み込んだ個体（ids）も、登録画面の保存と同じことを確かめる: 手で書いた祖先・消した親と同じ名前ならつなぐかを聞き、遺伝として成り立たない親子と、
 * 直した親の記録から導いてある子を知らせる（notes に足す）。成り立たない親子があれば true
 */
async function reviewImported(ids, before, notes) {
    const birds = BirdDB.withSnapshot(() => ids.map(id => BirdDB.getBird(id)).filter(Boolean)), pairs = [], said = [];
    BirdDB.withSnapshot(() => birds.forEach(b => {
        const now = { ...b, code: b.code }, gone = BirdDB.goneBird(now), text = BirdDB.handwrittenAncestor(now);
        if (gone) { pairs.push([b.id, { id: gone.id }]); said.push(b); }
        if (text) { pairs.push([b.id, text]); if (!gone) said.push(b); }
    }));
    // ファイルの2羽以上が、同じ祖先に当てはまる: 先の1羽を黙って選ばない
    const claims = new Map();
    pairs.forEach(([id, link]) => (link.ids || [link.id]).forEach(k => claims.set(k, new Set([...(claims.get(k) || []), id]))));
    const doubtful = [...claims].filter(([, who]) => who.size > 1), clear = pairs.filter(([, link]) => (link.ids || [link.id]).every(k => claims.get(k).size === 1));
    doubtful.forEach(([k, who]) => notes.push(t('import_ancestor_many').replace('{text}', () => birdTag(BirdDB.keptRef(k) || { name: k })).replace('{names}', () => namesOf([...who].map(id => BirdDB.getBird(id))))));
    pairs.splice(0, pairs.length, ...clear);
    said.splice(0, said.length, ...said.filter(b => clear.some(([id]) => id === b.id)));
    if (pairs.length && await customConfirm(t('import_link').replace('{n}', said.length).replace('{names}', () => namesOf(said)))) BirdDB.linkAncestors(pairs);
    // 逆の向き: 読み込んだ個体の祖先の欄に手で書かれた名前が、前から登録してある個体か、登録から消した個体のもの（以前はこの向きを見ず、読み込む順番で近交係数が変わった）
    const added = new Set(ids), fits = new Map();   // 手で書いた祖先の番号 → 当てはまる登録の個体
    BirdDB.withSnapshot(() => {
        const texts = new Set(birds.flatMap(b => Object.values(b.pedigree || {})).filter(Boolean).map(v => BirdDB.nameKey(v)));
        [...BirdDB.getAllBirds(), ...BirdDB.leftBirds().filter(k => !k.written)].filter(r => !added.has(r.id) && [r.name, r.code, birdTag(r)].some(v => texts.has(BirdDB.nameKey(v)))).forEach(r => {
            const found = BirdDB.handwrittenAncestor({ ...r, code: r.code }), mine = found && found.birds.filter(b => added.has(b.id) || (BirdDB.keptRef(b.id) && !BirdDB.getBird(b.id) && !before.has(b.id)));   // ファイルの、登録していない祖先も
            if (mine?.length) found.ids.forEach(id => fits.set(id, [...(fits.get(id) || []), { bird: r, text: BirdDB.keptRef(id).name || id, link: { ids: [id] } }]));
        });
    });
    const up = [...fits.values()].filter(list => list.length === 1).map(([x]) => x);
    if (up.length && await customConfirm(t('import_link_up').replace('{names}', () => namesOf([...new Set(up.map(x => x.bird))])))) BirdDB.linkAncestors(up.map(x => [x.bird.id, x.link]));
    [...fits.values()].filter(list => list.length > 1).forEach(list => notes.push(t('import_ancestor_many').replace('{text}', () => list[0].text).replace('{names}', () => namesOf(list.map(x => x.bird)))));
    let conflicts = [], unchecked = false;
    // 取り込みは済んでいるので、つながらなければ照合だけをやり直せるようにする（以前は「もう一度押して」と出て、押しても照合はされなかった）
    for (let checked = false; !checked;) {
        try { conflicts = await whileAsking(trioConflicts(BirdDB.withSnapshot(() => birds.flatMap(b => { const now = BirdDB.getBird(b.id); return now ? triosOf(now) : []; })))); checked = true; }
        catch (e) { console.warn('reviewImported:', e); if (!await customConfirm(t('import_check_retry'))) { notes.push(t('import_unchecked')); unchecked = true; break; } }
    }
    const cut = list => list.slice(0, 5).join(' / ') + (list.length > 5 ? '…' : '');
    if (conflicts.length) notes.push(t('import_conflicts').replace('{n}', conflicts.length).replace('{items}', () => cut(conflicts)));
    const review = await derivedFrom(birds.filter(b => before.has(b.id)).map(b => [before.get(b.id), b]));
    if (review.length) notes.push(t('derived_review').replace('{items}', () => cut(review)));
    return unchecked || conflicts.length > 0;
}

/** 表計算ソフトが式として読む値（= + - @ で始まる）の前に付ける印。区切りが ; の地域の表計算では、欄の途中の「;」「タブ」の後ろも欄の先頭になるので、そこにも付ける。読み込むときに外す（birds.js の importCSV） */
const csvCell = value => String(value).replace(/(^|[;\t\r\n])(?='*[=+\-@\t\r])/g, "$1'");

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
    if (!saveFile(blob, `genoforge_birds_${fileStamp()}.csv`)) return;
    // 色の定義に無い組み合わせの名前は、表からは読み戻せない
    const unnamed = birds.filter(b => !b.observed?.baseColor).length;
    const unsexed = birds.filter(b => !['male', 'female'].includes(b.sex)).length;
    showToast([t('csv_exported'), t('csv_no_genotype'), ...(unsexed ? [t('csv_unknown_sex').replace('{n}', unsexed)] : []), ...(unnamed ? [t('csv_unnamed').replace('{n}', unnamed)] : [])].join('\n'));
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
            observed: { baseColor: 'darkgreen', eyeColor: 'black' },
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
            observed: { baseColor: 'aqua', eyeColor: 'black' },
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
            observed: { baseColor: 'lutino', eyeColor: 'red' },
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
            observed: { baseColor: 'opaline_green', eyeColor: 'black' },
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
            observed: { baseColor: 'darkgreen', eyeColor: 'black' },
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
            description: `${APP_NAME} Import Template - 5 sample birds`,
            // 見本に書いていない座位は「不明」（一覧が無いと、読み込んだときに野生型で埋まる）
            birds: sampleBirds.map(b => ({ ...b, genotype: { ...b.genotype, [GENOTYPE_DATA.recordUnknownLoci]: Object.keys(GENOTYPE_DATA.loci).filter(l => !b.genotype[l]) } }))
        };
        const json = JSON.stringify(data, null, 2);
        const blob = new Blob([json], { type: 'application/json' });
        saveFile(blob, 'genoforge_import_template.json');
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
            GENOTYPE_DATA.darknessByDark[b.genotype.dark],
            b.notes || ''
        ]);
        const csv = csvText(headers, rows);
        const bom = '\uFEFF';
        const blob = new Blob([bom + csv], { type: 'text/csv;charset=utf-8' });
        saveFile(blob, 'genoforge_import_template.csv');
    }

    showToast(t('exported'));
}

// ========================================
// DB連携セレクタ更新
// ========================================
/** サーバーが読んだ記録（定義に無い羽色の名前・デモの個体）が届いた: 個体の出ているところを描き直す */
function recordsRead(prepared = false) {
    redrawBirds();
    if (typeof FamilyMap === 'undefined' || !document.getElementById('familyMapContainer')) return;
    // デモの個体を作り終えたときだけ、何も置いていない家系図にデモの家系を出す（祖先だけ残した作業は替えない）
    if (prepared && FamilyMap.demoMode && !Object.values(FamilyMap.data).flat().some(Boolean)) { FamilyMap.loadDemoPedigree(); return; }
    FamilyMap.recordsChanged();   // 置いてある個体の記録が変わっていれば、ここで前の結果が消える
    const result = document.getElementById('inferenceResult')?.innerHTML;
    FamilyMap.renderUI();
    if (result) document.getElementById('inferenceResult').innerHTML = result;   // 描き直しても、出ている推論の結果は消さない
}

/** 健康評価の父・母の欄。選んであった個体は、まだ登録にあれば選んだまま */
function refreshHealthSelectors() {
    const birds = BirdDB.getAllBirds();
    [['healthSire', 'male'], ['healthDam', 'female']].forEach(([id, sex]) => {
        const el = document.getElementById(id);
        if (!el) return;
        const current = el.value || el.dataset.kept || '';
        el.dataset.kept = birds.some(b => b.id === current) ? '' : current;   // いまの登録に居ない個体（デモと実運用を替えた）は、戻ったときに選び直す
        el.innerHTML = `<option value="">${escapeHtml(t('select_placeholder'))}</option>` + birds.filter(b => b.sex === sex).map(b =>
            `<option value="${escapeHtml(b.id)}">${escapeHtml(birdTag(b))} - ${escapeHtml(getPhenotypeDisplay(b))}${/^\?/.test(BirdDB.shortGenotype(b)) ? '' : ` (${escapeHtml(BirdDB.shortGenotype(b))})`}${b.lineage ? ` [${escapeHtml(b.lineage)}]` : ''}${escapeHtml(statusTag(b))}</option>`).join('');
        el.value = birds.some(b => b.id === current) ? current : '';
    });
}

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
        showCalcKinship();   // 血縁は祖先の記録でも変わる
        checkCalcResult();   // 配合結果: DB から選んだ親の記録が変わったとき（ほかの個体の登録では、親の相の証拠になる子などを除いて、結果は古くならない）
        checkCalcPhases();
    }
    resultsFor = now;
}

// ========================================
// 健康評価（Health Guardian連携）
// ========================================
let healthAsked = 0;   // 最後の問い合わせの番号。先に聞いた分が、あとから失敗して結果を消さないように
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
        resultEl.innerHTML = '<div class="warning-box">' + uiText('select_both_parents') + '</div>';
        return;
    }
    
    const sire = BirdDB.getBird(sireId);
    const dam = BirdDB.getBird(damId);
    
    if (!sire || !dam) {
        resultEl.innerHTML = '<div class="warning-box">' + uiText('bird_not_found') + '</div>';
        return;
    }
    
    // 近交係数と健康の評価はサーバー（genetics.php）が計算する。待つ間に組や登録が変わったら、前の組の答えは出さない
    const turn = ++healthAsked, asked = [sireId, damId, BirdDB.getMode(), BirdDB._revision || 0].join();
    const current = () => turn === healthAsked && asked === [document.getElementById('healthSire').value, document.getElementById('healthDam').value, BirdDB.getMode(), BirdDB._revision || 0].join();
    resultEl.innerHTML = `<div class="loading">⏳ ${escapeHtml(T.calculating)}</div>`;
    let pair, evaluation, ic, unrecorded, ifUnknown;
    try {
        pair = await PairJudge.ask(sire, dam);
        ({ health: evaluation, f: ic, unrecorded, ifUnknown } = pair);
    } catch (e) {
        if (current()) resultEl.innerHTML = `<div class="warning-box">${escapeHtml(askFailure(e))}</div>`;
        return;
    }
    if (!current()) return;
    
    // 父母の記録が無い個体は、血縁の無い始祖と仮定している。不明な親どうしは、別の個体と仮定している。調べ済みのように「安全」とは言わない
    const notes = PairJudge.kinshipNotes(pair, sire, dam);
    const assumed = evaluation.canBreed && ifUnknown.some(x => x.severity === 'critical') ? 'health_unknown_critical' : evaluation.riskLevel === 'safe' && (unrecorded.length ? 'health_no_record' : notes.length ? 'health_parent_unknown' : '');
    // 確かめていない組を、安全の緑で出さない
    const look = assumed ? HealthGuardian.getRiskStyle(assumed === 'health_unknown_critical' ? 'high' : 'moderate') : evaluation.riskStyle;
    let html = '<div class="health-result" style="margin-top:1rem;padding:1rem;background:' + look.bg + ';border-radius:8px;border-left:4px solid ' + look.color + ';">';
    html += '<div style="font-size:1.2rem;font-weight:bold;color:' + look.color + ';">' + (assumed ? 'ℹ️ ' + escapeHtml(t(assumed)) : evaluation.riskStyle.icon + ' ' + evaluation.riskStyle.label) + '</div>';
    if (!assumed) html += '<div style="margin-top:0.5rem;color:#e0e0e0;">' + evaluation.summary + '</div>';
    html += '<div style="margin-top:0.5rem;font-size:0.9rem;color:#aaa;">' + uiText('inbreeding_coefficient') + ': F = ' + (ic * 100).toFixed(2) + '%</div>';
    html += `<div class="notation-f" style="font-size:.8rem;color:#a5b0bb;">${escapeHtml(t('notation_f'))}</div>`;
    notes.forEach(({ id, text }) => { html += `<div id="health${id}" style="margin-top:.5rem;font-size:.9rem;color:#fcd34d;">⚠️ ${escapeHtml(text)}</div>`; });
    if (ifUnknown.length) html += `<div id="healthIfUnknown" style="margin-top:.5rem;font-size:.9rem;color:#fcd34d;">${escapeHtml(PairJudge.unsureText({ ifUnknown }))}</div>`;
    if (evaluation.blocks && evaluation.blocks.length > 0) {
        html += '<div style="margin-top:1rem;"><strong style="color:#ef4444;">🚫 ' + uiText('risk_critical') + ':</strong><ul style="margin:0.5rem 0;padding-left:1.5rem;">';
        evaluation.blocks.forEach(function(b) {
            html += '<li style="color:#fca5a5;margin:0.25rem 0;">' + b.message + '<br><span style="font-size:0.85rem;color:#a5b0bb;">' + b.detail + '<br>→ ' + escapeHtml(b.action) + '</span></li>';
        });
        html += '</ul></div>';
    }
    
    // 見出しは、項目ごとの重さで分ける（以前は「注意」の項目も「高リスク」の見出しに入り、総合の判定と食い違った）
    const cautions = [...evaluation.warnings, ...evaluation.risks];
    [['high', '⚠️', T.risk_high, '#f59e0b', '#fcd34d'], ['moderate', '⚡', T.risk_moderate, '#eab308', '#fef08a']].forEach(([level, icon, label, head, text]) => {
        const items = cautions.filter(w => (w.severity === 'high') === (level === 'high'));
        if (items.length) html += `<div style="margin-top:1rem;"><strong style="color:${head};">${icon} ${label}:</strong><ul style="margin:0.5rem 0;padding-left:1.5rem;">`
            + items.map(w => `<li style="color:${text};margin:0.25rem 0;">${w.message}<br><span style="font-size:0.85rem;color:#a5b0bb;">${w.detail}<br>→ ${escapeHtml(w.action)}</span></li>`).join('') + '</ul></div>';
    });

    if ((!evaluation.blocks || evaluation.blocks.length === 0) && (!evaluation.warnings || evaluation.warnings.length === 0) && (!evaluation.risks || evaluation.risks.length === 0)) {
        if (!assumed && !ifUnknown.length) html += '<div style="margin-top:0.5rem;color:#10b981;">✓ ' + uiText('low_health_risk') + '</div>';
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
const CALC_DRAFTS = 'genoforge_calc_forms';   // このブラウザのタブの中だけの控え { calculate: [[名前, 値], …], pathfind: …, estimate: … }
const CALC_PARENTS = 'genoforge_calc_parents';   // 計算したときの親の版 { 結果の URL の引数: 版の並び }
const readSession = key => { try { return JSON.parse(sessionStorage.getItem(key) || '{}') || {}; } catch (e) { return {}; } };
const writeSession = (key, value) => { try { sessionStorage.setItem(key, JSON.stringify(value)); } catch (e) { console.warn('[App] draft not kept:', e.message); } };

let checkCalcResult = () => {};   // 出ている結果が、いまの入力・親の記録と合うかを見直す

/** 親の相は、その親子の記録から求める。結果を出したあとに子などの記録が変わって、計算に使った並べ方と違ってきたら、古い結果の印を付ける */
let calcPhasesMoved = false, calcPhasesAsked = 0;
async function checkCalcPhases() {
    const query = new URLSearchParams(location.search), asked = ++calcPhasesAsked;
    if (query.get('action') !== 'calculate') return;
    const parents = ['f', 'm'].filter(x => query.get(x + '_mode') === 'fromdb').map(x => [BirdDB.getBird(query.get(x + '_db_id')), query.get(x + '_db_genotype')]).filter(([bird]) => bird);
    let now;
    try { now = await Promise.all(parents.map(([bird]) => BirdDB.phasedGenotype(bird))); } catch (e) { console.warn('[App] phases not checked:', e.message); return; }   // 次に記録が変わったときに、もう一度見る
    if (asked !== calcPhasesAsked) return;
    calcPhasesMoved = parents.some(([, used], i) => used !== JSON.stringify(now[i]));
    checkCalcResult();
}

/** 羽色を選んだら、同じ個体の眼の色を、その色の定義に合わせる（配合結果・推定・家系図の入力）。
 *  ダーク因子は「羽色から読む」に戻すだけ: 数を入れると利用者の申告になり、「バイオレットかもしれない」読みと断りが消える */
function matchColour(select) {
    const def = COLOR_MASTER[select.value], prefix = select.name.replace('baseColor', '');
    if (!def) return;
    const set = (field, value) => { const el = select.form.querySelector(`select[name="${prefix}${field}"]`); if (el) el.value = value; };
    set('eyeColor', def.eye || 'black');
    set('darkness', 'unknown');
}

/** どれかを計算するとページが読み直される。ほかの画面の入力は控えから戻し、計算した画面は URL の値のまま（結果と食い違わせない） */
function setupCalcForms() {
    const ran = new URLSearchParams(location.search).get('action'), drafts = readSession(CALC_DRAFTS);
    document.querySelectorAll('form input[name="action"]').forEach(action => {
        const form = action.form, key = action.value;
        // 相は、父ごとに選んだ値の持ち主（fatherPhase）から取る。欄は、父の記録の読みを待つ間は止まっていて、値が抜ける（以前は控えから相が消え、戻すと「不明」になった）
        const entries = () => [...[...new FormData(form)].filter(([name]) => name !== 'f_z_phase' && !/_db_(genotype|baseColor|eyeColor)$/.test(name)), ...(key === 'calculate' ? [['f_z_phase', fatherPhase()]] : [])];
        if (ran !== key && Array.isArray(drafts[key])) {
            drafts[key].forEach(([name, value]) => {
                if (typeof dbSelected !== 'undefined' && /^[fm]_db_id$/.test(name)) dbSelected[name[0]] = value;
                form.querySelectorAll(`[name="${name}"]`).forEach(el => {
                    if (name === 'f_z_phase') return;   // 相は、父が決まってから setFatherPhase で入れる
                    if (el.type === 'radio') el.checked = el.value === value;
                    else if (el.type !== 'hidden' && (el.tagName !== 'SELECT' || [...el.options].some(o => o.value === value))) el.value = value;
                });
            });
            if (key === 'calculate') { ['f', 'm'].forEach(x => { toggleInputMode(x); if (form.querySelector(`[name="${x}_mode"]:checked`)?.value === 'fromdb') loadBirdToForm(x, document.getElementById(`${x}_db_select`).value); }); setFatherPhase(Object.fromEntries(drafts[key]).f_z_phase || 'unknown'); }
        }
        const result = ran === key ? form.parentElement.querySelector('[id$="-result"]') : null;
        const asked = () => JSON.stringify(entries()), calculated = asked();
        const parents = () => JSON.stringify([...document.querySelectorAll('#resultParents [data-bird]')].map(el => (el.dataset.bird ? BirdDB.getBird(el.dataset.bird)?.updatedAt || 'gone' : '')));
        // 計算したときの親の版。読み直し・言語の切り替えでも引き継ぐ（以前は開き直すと「いまの版」と比べ、古い結果の印が消えた）
        const query = new URLSearchParams(location.search); query.delete('lang');
        const versions = readSession(CALC_PARENTS), crossed = versions[query] || parents();
        if (ran === key && key === 'calculate' && !versions[query]) writeSession(CALC_PARENTS, { ...versions, [query]: crossed });
        if (result) checkCalcResult = () => markStale(result, asked() !== calculated || (key === 'calculate' && (calcPhasesMoved || parents() !== crossed)));
        const changed = () => {
            writeSession(CALC_DRAFTS, { ...readSession(CALC_DRAFTS), [key]: entries() });
            if (result) checkCalcResult();
        };
        form.addEventListener('change', changed);
        form.addEventListener('submit', changed);
        // 同じ条件をもう一度計算したら、その結果の親は、いまの版。ほかの結果の控えは残す（「戻る」で開き直したときに見比べる）
        form.addEventListener('submit', e => {
            // つながっていないように見えるとき（自分の機械で動かしていれば、回線が無くてもつながる）は、届くかを確かめてから送る。届かなければ送らない（ブラウザのエラーの画面に替わり、画面が消える）
            if (navigator.onLine === false && !form._reached) {
                e.preventDefault(); e.stopImmediatePropagation();
                const button = e.submitter;
                fetch(location.pathname, { method: 'HEAD', cache: 'no-store' }).then(() => { form._reached = true; form.requestSubmit(button); }, () => showToast(t('server_unreachable'), 'error')).finally(() => { form._reached = false; });
                return;
            }
            if (e.defaultPrevented) return;   // 親を選んでいない
            const next = new URLSearchParams([...new FormData(form)].filter(([name]) => name !== 'lang')), kept = readSession(CALC_PARENTS);
            delete kept[next];
            if (key === 'calculate') writeSession(CALC_PARENTS, Object.fromEntries(Object.entries(kept).slice(-20)));
            // 送る値がいまの URL と同じだと、ブラウザは結果の位置へ動くだけで計算し直さない（「もう一度計算してください」に従っても、何も起きなかった）
            keepForLanguage();
            if (String(next) === String(query)) { e.preventDefault(); location.reload(); }
        });
        // 羽色を選んだら、眼の色と濃さを、その色の定義に合わせる（違う組を選ぶと、結果の「前提」に出る）
        form.querySelectorAll('select[name$="_baseColor"]').forEach(select => select.addEventListener('change', () => { matchColour(select); changed(); }));
    });
    // 結果の見出し: DB から選んだ親は、登録の名前で出す
    document.querySelectorAll('#resultParents [data-bird]').forEach(el => {
        const bird = el.dataset.bird && BirdDB.getBird(el.dataset.bird);
        if (bird) el.textContent = `${birdTag(bird)} (${el.textContent})`;
    });
    checkCalcResult();   // 開き直した結果が、もう古くなっているとき
    checkCalcPhases();
    showCalcKinship();
}

/** 読めなかった保存データ: 元の中身を残したことを、1つにつき1度だけ知らせる（開いたときと、モードを替えたとき） */
const brokenTold = new Set();
function warnBroken() {
    const fresh = BirdDB.brokenKeys.filter(k => !brokenTold.has(k));
    if (!fresh.length) return;
    fresh.forEach(k => brokenTold.add(k));
    showToast(t('storage_broken').replace('{key}', fresh.join(', ')), 'error');
}

/** 配合結果: 登録した2羽の組なら、近い血縁・健康の規則に掛かる組だと、子の割合の上で知らせる（以前は、全兄弟でもふつうの結果に見えた） */
let kinshipAsked = 0;
async function showCalcKinship() {
    const [sire, dam] = [...document.querySelectorAll('#resultParents [data-bird]')].map(el => el.dataset.bird && BirdDB.getBird(el.dataset.bird));
    const asked = ++kinshipAsked;
    if (!sire || !dam) { document.getElementById('calcKinship')?.remove(); return; }
    let pair, failed;
    try { pair = await PairJudge.ask(sire, dam); } catch (e) { failed = e; }
    if (asked !== kinshipAsked) return;   // あとから聞いた分がある
    document.getElementById('calcKinship')?.remove();
    if (!pair) {   // 黙っていると、注意の無い組に見える
        const note = document.createElement('div');
        note.id = 'calcKinship'; note.className = 'warning-box'; note.setAttribute('role', 'status');
        note.textContent = '❓ ' + t('pair_unchecked').replace('{reason}', () => askFailure(failed));
        document.getElementById('resultParents').after(note);
        return;
    }
    const h = pair.health, items = [...h.blocks, ...h.warnings, ...h.risks], unsure = PairJudge.unsureText(pair);
    // 親の分からない個体: 健康評価の画面と同じ断りを、ここでも言う
    const blank = PairJudge.kinshipNotes(pair, sire, dam).map(n => '⚠️ ' + n.text).join('\n');
    if (!items.length && !unsure && !blank) return;
    const box = document.createElement('div');
    box.id = 'calcKinship';
    box.className = 'warning-box';
    box.setAttribute('role', 'status');
    box.innerHTML = `${items.length ? `<strong>${h.riskStyle.icon} ${escapeHtml(h.riskStyle.label)}</strong><ul style="margin:.5rem 0;padding-left:1.5rem;">${items.map(x => `<li>${escapeHtml(x.message)}</li>`).join('')}</ul>` : ''}${unsure ? `<p id="calcIfUnknown" style="margin:.5rem 0;">${escapeHtml(unsure)}</p>` : ''}${blank ? `<p id="calcUnrecorded" style="margin:.5rem 0;">${escapeHtml(blank).replace(/\n/g, "<br>")}</p>` : ''}
        <button type="button" class="btn btn-small btn-outline">🩺 ${escapeHtml(t('health_check'))}</button>`;
    box.querySelector('button').onclick = () => {
        showTab('health');
        document.getElementById('healthSire').value = sire.id; document.getElementById('healthDam').value = dam.id;
        checkPairingHealth();
    };
    document.getElementById('resultParents').after(box);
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

/** 言語の切り替えや、ほかの画面の計算で読み直しても、健康評価と繁殖計画の選択・結果を戻す（どちらも URL に無い） */
const LANG_CARRY = 'genoforge_lang_carry';
function carryOverLanguage() {
    const carry = readSession(LANG_CARRY);
    try { sessionStorage.removeItem(LANG_CARRY); } catch (e) { return; }
    Object.entries(carry.values || {}).forEach(([id, value]) => { const el = document.getElementById(id); if (el && (!el.options || [...el.options].some(o => o.value === value))) el.value = value; });
    if (carry.health) checkPairingHealth();
    if (carry.filter) filterBirds();
    // 計画を家系図で見ていたら、いまの言語で立て直してから開く
    // 待つ間に画面を触っていたら、いましている作業に割り込まない
    let touched = false;
    ['pointerdown', 'keydown'].forEach(type => document.addEventListener(type, () => { touched = true; }, { once: true, capture: true }));
    if (carry.plan) Promise.resolve(runPlanner()).then(() => { if (carry.planView && !touched) openPlanInFamilyMap(); });
    if (carry.infer && !carry.planView) FamilyMap.runInference(false);
}
function keepForLanguage() {
    const values = Object.fromEntries(['healthSire', 'healthDam', 'plannerTarget', 'birdSearch', 'birdFilterSex', 'birdFilterLineage'].map(id => [id, document.getElementById(id)?.value || '']));
    writeSession(LANG_CARRY, { values, health: !!document.getElementById('healthCheckResult')?.innerHTML.trim(), plan: !!document.getElementById('plannerResult')?.innerHTML.trim(),
        filter: !!(values.birdSearch || values.birdFilterSex || values.birdFilterLineage), planView: FamilyMap.readOnly, infer: !!document.querySelector('#inferenceResult .inference-success') });
}

// ========================================
// ユーティリティ
// ========================================

// ========================================
// 初期化
// ========================================
document.addEventListener('DOMContentLoaded', () => {
    linkLabels(document);
    // 計画のあとで目標を替えた: 下の計画は前の目標のものだと示す
    const goal = document.getElementById('plannerTarget'), plan = document.getElementById('plannerResult');
    if (goal && plan) goal.addEventListener('change', () => markStale(plan, !!plan.querySelector('.output-header') && plan.dataset.target !== goal.value));
    BirdDB.onChange(redrawBirds);
    redrawBirds();
    if (typeof updatePhaseUI === 'function') updatePhaseUI();
    setupCalcForms();
    carryOverLanguage();
    initialTab = document.querySelector('.tab-content.active')?.id;
    showTabFromUrl();
    // 計算・推定の結果を開いたとき: 結果の位置まで動かす
    const target = location.hash && document.getElementById(location.hash.slice(1));
    if (target) setTimeout(() => target.scrollIntoView({ behavior: smooth(), block: 'start' }), 100);
    // 言語の切り替え: いまの画面・計算結果のまま、言語だけを替える
    document.querySelectorAll('.lang-switch a').forEach(a => a.addEventListener('click', e => { a.hash = location.hash; if (!(e.ctrlKey || e.metaKey || e.shiftKey)) keepForLanguage(); }));
    // 別のタブで登録が変わったら、一覧と選ぶ欄を新しくする（開いている入力画面は触らない。保存のときに聞く）
    window.addEventListener('storage', e => { if (e.key === BirdDB.STORAGE_KEY) BirdDB.changed(); });
    // 「戻る」でブラウザが前の画面をそのまま復元したとき: 保存データを読み直す
    window.addEventListener('pagehide', () => FamilyMap.leavePage());
    window.addEventListener('pageshow', e => { if (e.persisted) { FamilyMap.returnToPage(); BirdDB.changed(); FamilyMap.reread(); } });
    // 入力の途中でページを離れるとき: ブラウザの確認を出す
    window.addEventListener('beforeunload', e => { if (FamilyMap.onlyHere() || [...document.querySelectorAll('.modal.active')].some(m => m._edited)) e.preventDefault(); });
    // 保存できないブラウザ: 入力を始める前に、消えない形で伝える
    const blocked = document.getElementById('storageBlocked'), locked = BirdDB.lockReason();
    if (locked) blocked.textContent = '⚠️ ' + t(locked);
    blocked.hidden = !locked && BirdDB.canStore();
    // 読めなかった保存データ: 元の中身を残したことを知らせる
    if (BirdDB.brokenKeys.length) warnBroken();
    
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

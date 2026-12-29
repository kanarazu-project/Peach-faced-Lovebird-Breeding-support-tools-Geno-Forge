/**
 * Agapornis Geno-Forge v6.8
 * メインアプリケーション JavaScript
 * 11言語対応（文言は lang.php の T と、各ファイルの表）
 */

// ========================================

// ========================================
// タブ切替
// ========================================
/** 画面の移動のしかた（動きを減らす設定なら、すぐ移る） */
const smooth = () => (matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth');

/** 機能の画面を開く。開いた画面は URL の # に残すので、「戻る」・再読み込み・言語の切り替えで同じ画面に戻る */
function showTab(tabId, fromHistory = false) {
    const tab = document.getElementById(tabId);
    if (!tab?.matches('.tab-content')) return;
    const changed = !isOpen(tab);
    document.querySelectorAll('.tab-content').forEach(x => x.classList.toggle('active', x === tab));
    markActiveCard();
    // 答えを待つ間に別の画面へ移ったら、頼んだ編集画面・血統書は開かない
    if (changed && !openModals().length) { birdForm = newBirdForm(); openPedigree = null; }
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
    document.querySelectorAll('.guide-item[data-tab]').forEach(card => {
        const on = isOpen(document.getElementById(card.dataset.tab));
        card.classList.toggle('active', on);
        if (on) card.setAttribute('aria-current', 'page'); else card.removeAttribute('aria-current');
    });
}

/** URL の # が指す画面を開く（# が無い・計算結果の位置なら、ページを開いたときの画面） */
const initialTab = openTab()?.id;
let shownUrl = location.href;   // いま出している画面の URL
function showTabFromUrl() {
    const el = document.getElementById(location.hash.slice(1));
    showTab(el?.closest('.tab-content')?.id || initialTab, true);
}
// つながり直したら、済んでいない用意と、読めなかった記録の読みをやり直す
window.addEventListener('online', () => { BirdDB.prepared(true); BirdDB._readQueue(true); });
window.addEventListener('popstate', () => {
    // 確認の窓やモーダルが開いているときの「戻る」は、それを閉じるだけ（入力の途中なら × と同じく聞く）。後ろの画面は動かさない
    const asking = document.querySelector('.custom-confirm-overlay'), modal = openModals().pop();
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

// ========================================
// モーダル（登録・血統書・家系図の入力）のキーボード操作
// ========================================

/** Tab で、開いている画面（確認の窓・モーダル）の外へ出ない */
function keepFocusInDialog(e) {
    const box = document.querySelector('.custom-confirm-modal') || openModals().pop()?.querySelector('.modal-content');
    if (!box) return;
    const items = [...box.querySelectorAll('button, select, textarea, input:not([type="hidden"]), summary, a[href]')].filter(el => !el.disabled && el.offsetParent);
    const first = items[0], last = items[items.length - 1], now = document.activeElement;
    if (!first) return;
    if (!box.contains(now) || (e.shiftKey ? now === first || now === box : now === last)) { e.preventDefault(); (e.shiftKey ? last : first).focus(); }
}

document.addEventListener('keydown', e => {
    // Esc: いちばん手前のモーダルを × と同じ手順で閉じる。日本語の変換の取り消しと、確認ダイアログ（自分で Esc を受ける）には割り込まない
    if (e.key === 'Escape' && !e.isComposing && !document.querySelector('.custom-confirm-overlay')) {
        const open = openModals().pop();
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
/**
 * 登録画面で開いている1羽の作業。開くたび・閉じるたびに新しく作るので、前の個体の物は残らず、待つ間に画面が替わったかも、これが同じ物かで分かる。
 *   bird 編集している個体の番号（登録なら null）／version 編集を始めたときの記録の版（保存のときに違えば、別の窓で変わっている）／atOpen 開いたときの入力（formRequest）
 *   sex 遺伝子型の欄を作ったときの性別／aside 性別を替えて選べなくなり、よけてある伴性の値（性別 → 欄 → 値）／derived 親の記録から導いた値の座位（利用者が選び直した座位は外す）
 *   stored 開いた個体の記録（ハプロタイプが示す相を、選ばれた状態で出す）／chosen 利用者が選んだ相（組 → 並べ方の名前、「不明」は null）。欄は、いつもここから描く
 *   pedigree 欄に出ている血統（父母を選び直したとき、前の親につながる、手で書いた祖先を外すために持つ）・texts その欄に出した文字・fixed 親の記録から出していて直せない欄
 *   names 選べる親の、画面を開いたときの名前とコード（番号 → {name, code}）
 *   recorded 欄に出したときの、登録にある血統（見えていた祖先を直した・消したのかを、これと比べて決める）
 *   release 保存の答えを待つ間に止めた欄とボタンを、元に戻す（待っていなければ null）
 */
const newBirdForm = (bird = null) => ({ bird, version: (bird && BirdDB.getBird(bird)?.updatedAt) || '', atOpen: '', sex: 'male', aside: {}, derived: new Set(), stored: null, chosen: {}, pedigree: null, texts: {}, fixed: [], names: {}, recorded: {}, release: null });
let birdForm = newBirdForm();

/** 個体の一覧。登録・編集・削除のあとも、絞り込みを保つ */
function refreshBirdList() {
    const stats = BirdDB.getStats();
    
    const statsEl = document.getElementById('dbStats');
    if (statsEl) {
        statsEl.innerHTML = `
            <div class="stat-card"><span class="stat-num">${stats.totalBirds}</span><span class="stat-label">${uiText('total_birds')}</span></div>
            <div class="stat-card"><span class="stat-num">${stats.males}</span><span class="stat-label">♂ ${uiText('males')}</span></div>
            <div class="stat-card"><span class="stat-num">${stats.females}</span><span class="stat-label">♀ ${uiText('females')}</span></div>
            <div class="stat-card"><span class="stat-num">${stats.lineages.length}</span><span class="stat-label">${uiText('lineages')}</span></div>
        `;
    }
    
    const lineageSelect = document.getElementById('birdFilterLineage');
    if (lineageSelect) {
        const currentVal = fieldValue('birdFilterLineage');
        lineageSelect.innerHTML = `<option value="">${uiText('all_lineage')}</option>`
            + stats.lineages.map(l => `<option value="${escapeHtml(l)}">${escapeHtml(l)}</option>`).join('');
        lineageSelect.value = stats.lineages.includes(currentVal) ? currentVal : '';
    }
    filterBirds();
}

/**
 * 登録した個体の出ているところ（一覧・選ぶ欄）を描き直す。登録が変わると BirdDB.onChange から呼ばれるので、登録を変えた側では呼ばない。
 * 登録画面を開いている間は、選ぶ欄を触らずに待たせ、閉じたときに描く（closeBirdForm）
 */
function redrawBirds() {
    refreshBirdList(); if (!isOpen(document.getElementById('birdModal'))) refreshDBSelectors();
    // 開いている血統書の個体や祖先が、別の窓で直された: プレビューも新しくする
    if (openPedigree && openPedigree.stamp !== BirdDB.stamp() && BirdDB.getBird(openPedigree.bird)) showPedigree(openPedigree.bird);
}

/** 検索・性別・系統の欄に合う個体のカードを出す */
function filterBirds() {
    const listEl = document.getElementById('birdList');
    if (!listEl) return;
    const birds = BirdDB.searchBirds({ query: fieldValue('birdSearch').trim(), sex: fieldValue('birdFilterSex'), lineage: fieldValue('birdFilterLineage') });
    
    if (birds.length === 0) {
        const none = BirdDB.getAllBirds().length === 0;
        listEl.innerHTML = `<div class="empty-state"><div class="empty-icon">${none ? '🐣' : '🔍'}</div><p>${uiText(none ? 'no_birds' : 'no_match')}</p></div>`;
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
                ${BirdDB.isAway(bird) ? `<span class="bird-lineage bird-status">${escapeHtml(uiText('status_' + bird.status))}</span>` : ''}
            </div>
            <div class="bird-phenotype">${escapeHtml(getPhenotypeDisplay(bird))}</div>
            <div class="bird-meta">
                ${bird.lineage ? `<span class="bird-lineage">${escapeHtml(bird.lineage)}</span>` : ''}
                ${bird.birthDate ? `<span class="bird-date">${escapeHtml(bird.birthDate)}</span>` : ''}
                ${sire ? `<span class="parent-info">${uiText('father')}: ${sire}</span>` : ''}
                ${dam ? `<span class="parent-info">${uiText('mother')}: ${dam}</span>` : ''}
            </div>
            <div class="bird-actions">
                <button type="button" class="btn btn-tiny" data-act="edit" aria-label="${name}: ${uiText('edit')}">✏️ ${uiText('edit')}</button>
                <button type="button" class="btn btn-tiny" data-act="pedigree" aria-label="${name}: ${uiText('pedigree')}">📜 ${uiText('pedigree')}</button>
                <button type="button" class="btn btn-tiny btn-danger" data-act="delete" aria-label="${name}: ${uiText('delete')}">🗑️ ${uiText('delete')}</button>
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
    const screen = birdForm = newBirdForm();
    let view = null;   // 欄に入れる遺伝子型の読み。まだなら聞いてから開く
    if (birdId) {
        if (!BirdDB.getBird(birdId)) { birdGone(); return; }
        for (let bird; !view;) {
            bird = BirdDB.getBird(birdId);
            if (screen !== birdForm) return;
            if (!bird) { birdGone(); return; }   // 待つ間に、別のタブで消された
            view = BirdDB.knownView(bird);
            if (!view) try { await whileAsking(BirdDB.views([bird])); } catch (e) { showToast(askFailure(e), 'error'); return; }
        }
        if (screen !== birdForm) return;
    }
    birdForm = newBirdForm(birdId);
    const modal = document.getElementById('birdModal');
    const title = document.getElementById('birdModalTitle');
    const form = document.getElementById('birdForm');
    
    if (!modal || !form) return;
    
    document.getElementById('birdBirthDate').min = BirdDB.OLDEST_BIRTH;
    document.getElementById('birdBirthDate').max = localDate(new Date());   // まだ来ていない日は選べない
    updateParentSelectors();
    fillColourField();
    document.getElementById('phaseFields')?.replaceChildren();   // 前に開いた個体の相を残さない
    generateGenotypeFields();
    // 親と羽色を変えたら相の推定をやり直す
    ['birdSire', 'birdDam'].forEach(id => { const el = document.getElementById(id); if (el) el.onchange = () => { refreshPedigreeFields(); refreshPhaseFields(); if (birdForm.derived.size) showToast(uiText('derived_review').replace('{items}', [...birdForm.derived].map(l => locusLabel(l)).join(', '))); }; });
    
    if (birdId) {
        title.textContent = uiText('edit');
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
            birdForm.derived = new Set((Array.isArray(bird.fromParents) ? bird.fromParents : []).filter(l => LOCI_MASTER[l]));
            
            // 父・母: 血統欄にだけ書かれた親や、登録されていない親の ID も出す（以前は空欄になり、保存すると親が消えた）
            [['birdSire', 'sire'], ['birdDam', 'dam']].forEach(([id, side]) => {
                const el = document.getElementById(id), parent = bird.pedigree?.[side] || bird[side]?.id || '';
                if (parent && !hasOption(el, parent)) {   // 名前も持つ: 開いている間に別の窓で記録が無くなっても、名前の無い親にしない
                    const { name = '', code = '' } = bird[side] || {};
                    birdForm.names[parent] = { name, code };
                    el.add(new Option(name || code || parent, parent));
                }
                el.value = parent;
            });
            
            // 欄は、記録の性別の選択肢で作り直してから値を入れる
            generateGenotypeFields();
            birdForm.sex = bird.sex;
            if (bird.genotype) {
                // 「不明」と記録した座位と、記録に書かれていない座位は空欄（野生型と確かめた記録に変えない）
                genotypeSelects().forEach(([locus, el]) => setGenotype(el, locus, view.recorded[locus] || ''));
                showDerivedMarks();
                birdForm.stored = bird.genotype;
                refreshPhaseFields();
            }
            // 羽色の欄: 入力した羽色なら表示し、遺伝子型から導いた羽色なら「遺伝子型から導く」
            const colourEl = document.getElementById('birdColor');
            const open = formUnknownLoci().length > 0;   // 「不明」の座位があれば、羽色は遺伝子型から導けないので、記録の羽色を出す
            if (colourEl) colourEl.value = (bird.observed && (open || bird.observed.source !== 'genotype') && bird.observed.baseColor) || '';
        }
    } else {
        title.textContent = uiText('register');
        form.reset();
        birdForm.sex = fieldValue('birdSex');
        generateGenotypeFields();   // 前に開いた個体の性別の選択肢を残さない
    }
    refreshPedigreeFields((birdId && BirdDB.getBird(birdId)?.pedigree) || BirdDB.createEmptyPedigree());
    
    birdForm.atOpen = JSON.stringify(formRequest());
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
    el.innerHTML = `<option value="">${uiText('reg_color_from_genotype')}</option>` + Object.entries(COLOR_GROUPED).map(([category, keys]) =>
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

/** 登録画面で入力した血統（父・母の欄と、手で書いた祖父母・曾祖父母）。親の記録から出している欄（birdForm.fixed）は入力ではないので入れない */
function formPedigree() {
    const pedigree = BirdDB.createEmptyPedigree();
    BirdDB.withSnapshot(() => Object.keys(pedigree).forEach(k => {
        const el = document.getElementById({ sire: 'birdSire', dam: 'birdDam' }[k] || 'pedigree_' + k);
        const text = fieldValue(el?.id);
        if (!el || birdForm.fixed.includes(k)) return;
        if (k === 'sire' || k === 'dam') pedigree[k] = text || null;
        // 触っていない欄は、記録のまま返す（手で書いた祖先を、あとから登録した同じ名前の別の個体に、黙ってつながない）
        else pedigree[k] = text === birdForm.texts[k] ? birdForm.pedigree[k] || null : ancestorFromEntry(text, k);
    }));
    return pedigree;
}


/**
 * 祖父母・曾祖父母の欄を、保存済みの血統（stored）か、いま選んでいる父・母に合わせて書き直す。
 * 登録済みの親の記録にある祖先は、その記録から出し、ここでは直せない（直すのは親の記録）
 */
function refreshPedigreeFields(stored) {
    const form = formPedigree();
    const base = stored ? { ...stored, sire: form.sire, dam: form.dam } : BirdDB.dropReplacedParent(form, birdForm.pedigree);
    const { pedigree: merged, fixed, recorded } = BirdDB.tryPedigree(birdForm.bird, base, stored || birdForm.recorded);
    Object.keys(merged).filter(k => k !== 'sire' && k !== 'dam').forEach(k => {
        const el = document.getElementById('pedigree_' + k);
        if (!el) return;
        const bird = merged[k] ? BirdDB.getBird(merged[k]) : null;
        const kept = !bird && merged[k] ? BirdDB.keptRef(merged[k]) : null;   // 登録から消した祖先は、内部の ID ではなく残っている名前で出す
        el.value = birdForm.texts[k] = bird ? birdTag(bird) : kept ? birdTag(kept) : merged[k] || '';
        el.readOnly = fixed.includes(k);
        el.style.opacity = fixed.includes(k) ? '0.6' : '';
    });
    birdForm.pedigree = merged;
    birdForm.fixed = fixed;
    birdForm.recorded = recorded;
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
    genotypeSelects().forEach(([locus, el]) => {
        const v = (rec.genotype || {})[locus] || '';
        setGenotype(el, locus, v);
        if (v) birdForm.derived.add(locus);
    });
    showDerivedMarks();
    const colourEl = document.getElementById('birdColor');
    if (colourEl) colourEl.value = d.colour || '';
    ['birdSire', 'birdDam'].forEach((id, i) => {
        const el = document.getElementById(id), want = i === 0 ? d.sire : d.dam;
        if (el && want && hasOption(el, want)) el.value = want;
    });
    refreshPedigreeFields();
    // 相: 父も母も登録の個体なら、登録の記録から求める。手で入力した親の子は、記録からは分からないので、交配表から決まった並べ方を選んでおく
    birdForm.stored = d.sire && d.dam ? {} : rec.haplotypes || {};
    refreshPhaseFields();
}

function closeBirdForm() {
    const modal = document.getElementById('birdModal');
    if (modal) { modal.classList.remove('active'); releaseModal(modal); }
    birdForm.release?.();   // 保存の答えを待っている間に閉じた: 欄を解く（次に開いた個体の欄が、止まったままだった）
    newest('phases');
    birdForm = newBirdForm();
    if (selectorsFor !== BirdDB.stamp()) redrawBirds();   // 開いている間に変わった登録（別のタブなど）を、選ぶ欄と結果に反映する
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

    const sex = fieldValue('birdSex') || 'male';

    // 座位ごとの欄。「不明」が既定（入力しない座位を野生型として保存しない）
    container.innerHTML = genotypeFields(sex, locus => `id="geno_${locus}" onchange="birdForm.derived.delete('${locus}'); showDerivedMarks(); refreshPhaseFields()"`, uiText('unknown'));
    linkLabels(container);
    showDerivedMarks();
    refreshPhaseFields();
}

/** 親の欄の値: 番号が無く、名前だけが記録にある親 */

/** 登録画面の遺伝子型の欄 [座位, 欄] */
const genotypeSelects = () => Object.keys(GENOTYPE_OPTIONS).map(locus => [locus, document.getElementById(`geno_${locus}`)]).filter(([, el]) => el);
function showDerivedMarks() {
    const known = formGenotype();
    genotypeSelects().forEach(([locus, el]) => {
        const on = birdForm.derived.has(locus) && known[locus], mark = el.parentElement.querySelector('.derived-mark');
        if (!on) mark?.remove();
        else if (!mark) el.insertAdjacentHTML('afterend', `<div class="derived-mark" style="font-size:.75rem;color:var(--text-muted);">👪 ${escapeHtml(uiText('derived_mark'))}</div>`);
    });
}

/** 登録画面の遺伝子型の欄を、座位キーの genotype にする（「不明」の座位は入れない） */
function formGenotype() {
    return Object.fromEntries(Object.entries(fieldValues(genotypeSelects())).filter(([, v]) => v));
}

/** 登録画面で「不明」のままの座位 */
function formUnknownLoci() {
    const known = formGenotype();
    return genotypeSelects().map(([locus]) => locus).filter(locus => !known[locus]);
}

/** 登録画面の入力（BirdDB.recordsFromForm に渡す形）。相の推定に使う近い親子の記録（いま選んである父・母でつないだもの）を添える */
function formRequest(unseen = false) {
    const sex = fieldValue('birdSex') || 'male';
    return { sex, known: formGenotype(), unknown: formUnknownLoci(), colour: fieldValue('birdColor'), choices: birdForm.chosen, stored: birdForm.stored,
        ...BirdDB.kinOf({ id: birdForm.bird, sex, pedigree: { sire: fieldValue('birdSire'), dam: fieldValue('birdDam') } }), ...(unseen ? { unseen } : {}) };
}

/**
 * 相の入力欄を、いまの入力に合わせて作り直す。並べ方・父母と子の記録からの推定・選ばれている相は、サーバー（genetics.php の BirdForm）が決める。
 * 「不明」のまま保存すると、繁殖計画は並べ方の平均と幅を出す。
 */
async function refreshPhaseFields() {
    const container = document.getElementById('phaseFields'), current = newest('phases');
    if (!container) return;
    await null;   // 続けて欄を直したとき（画面を開くときなど）は、最後の1回だけ聞く
    if (!current()) return;
    // 連鎖する組の座位が2つ以上入力されていなければ、相は無い
    const known = formGenotype();
    let phases = {};
    if (Object.values(GenoData.linkageLoci()).some(loci => loci.filter(l => known[l]).length > 1)) {
        let failed = false;
        try { phases = (await BirdDB.recordsFromForm([formRequest()]))[0].phases; } catch (e) { failed = true; }
        if (!current()) return;   // 待つ間に、入力を変えた・別の個体を開いた: 前の答えは使わない
        if (failed) {
            container.innerHTML = `<div class="form-group phase-failed"><span class="form-label">${uiText('phase')}</span> <button type="button" class="btn btn-small btn-outline" onclick="refreshPhaseFields()">🔄 ${escapeHtml(uiText('server_unreachable'))}</button></div>`;
            return;
        }
    }
    const focused = container.contains(document.activeElement) && (document.activeElement.dataset.group || 'retry');
    container.innerHTML = Object.entries(phases).map(([group, g]) => {
        const e = g.estimate;
        const note = !e ? '' : !e.consistent ? uiText('phase_estimate_conflict') : !e.informative ? ''
            : uiText(e.fixed ? 'phase_estimate_fixed' : 'phase_estimate') + ': ' + e.options.map(([label, p]) => `${label} ${p}%`).join(' / ') + (e.noDouble ? ` — ${uiText('phase_no_double')}` : '') + (e.priorSensitive ? ` ※${uiText('fam_prior_sensitive').replace(/^[※*]\s*/, '')}` : '');
        return `<div class="form-group">
            <label class="form-label">${uiText('phase')}（${escapeHtml(g.loci.map(l => locusLabel(l)).join('–'))}）</label>
            <select data-group="${group}" onchange="birdForm.chosen['${group}'] = this.value || null">
                ${['', ...g.labels].map(l => `<option value="${escapeHtml(l)}"${l === (g.selected || '') ? ' selected' : ''}>${l ? escapeHtml(l) : uiText('unknown')}</option>`).join('')}
            </select>
            <div class="phase-estimate" data-group="${group}" style="font-size:.8rem;color:var(--text-muted);margin-top:.25rem;">${escapeHtml(note)}</div>
        </div>`;
    }).join('');
    linkLabels(container);
    if (focused && focused !== 'retry') container.querySelector(`select[data-group="${focused}"]`)?.focus();
    if (focused === 'retry') container.querySelector('select')?.focus();
}

/** 性別を変えたとき: 座位の欄を作り直し、羽色と、新しい性別の選択肢にある遺伝子型は残す。無くなった値は知らせ、性別を戻せば戻す */
function updateGenotypeOptions() {
    const sex = fieldValue('birdSex'), before = formGenotype();
    generateGenotypeFields();
    const lost = carryBySex(birdForm.aside, birdForm.sex, sex, before, genotypeSelects());
    birdForm.sex = sex;
    if (lost) showToast(uiText('sex_loci_cleared').replace('{loci}', () => lost));
    refreshPhaseFields();
}

function updateParentSelectors() {
    const birds = BirdDB.getAllBirds().filter(b => b.id !== birdForm.bird);   // 自分を自分の親には選べない
    const males = birds.filter(b => b.sex === 'male');
    const females = birds.filter(b => b.sex === 'female');
    
    birdForm.names = Object.fromEntries(birds.map(({ id, name = '', code = '' }) => [id, { name, code }]));
    [['birdSire', males], ['birdDam', females]].forEach(([id, list]) => {
        const select = document.getElementById(id);
        if (select) select.innerHTML = `<option value="">${uiText('unknown_or_external')}</option>` +
            list.map(b => `<option value="${escapeHtml(b.id)}">${escapeHtml(birdTag(b) + statusTag(b))}</option>`).join('');
    });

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

/** 記録に書く親 {id, name, code}。登録に無い親は、いまの記録にある名前を残す */
function parentRef(id, side) {
    if (!id) return null;
    const kept = birdForm.bird ? BirdDB.getBird(birdForm.bird)?.[side] : null;
    // 開いている間に別の窓で消された親は、開いたときの名前で書く（以前は、内部の番号が確認の文に出て、名前の無い親として残った）
    const { name = '', code = '' } = BirdDB.getBird(id) || (kept?.id === id ? kept : null) || BirdDB.keptRef(id) || birdForm.names[id] || {};
    return { id, name, code };
}

/** 名前・コードが同じか（書き方の違いは見ない）。どちらかが空なら、同じではない */
const sameName = (a, b) => !!BirdDB.nameKey(a) && BirdDB.nameKey(a) === BirdDB.nameKey(b);

async function saveBird(event) {
    event.preventDefault();
    const screen = birdForm;
    
    const name = fieldValue('birdName').trim();
    const sex = fieldValue('birdSex');
    
    if (!name) {
        showToast(uiText('enter_name_required'), 'error');
        document.getElementById('birdName').focus();
        return;
    }
    
    const sireId = fieldValue('birdSire');
    const damId = fieldValue('birdDam');

    // 親と祖先に、自分自身や自分の子孫を入れさせない
    const shown = screen.recorded, entered = formPedigree(), force = !!screen.bird && (BirdDB.getBird(screen.bird)?.updatedAt || '') !== screen.version, tried = BirdDB.tryPedigree(screen.bird, entered, shown, force), { pedigree } = tried;
    // 輪になるかは、保存したらどうなるか（tryPedigree）だけで決める
    const loopIn = ({ loop }, id) => loop && { ...BirdDB.loopError(loop.id, id), field: loop.field };
    // 直す前からあった食い違いでは、名前だけを直す保存まで断らない（一覧に ⚠️ が出る）
    const birthDate = fieldValue('birdBirthDate'), stored = screen.bird && BirdDB.getBird(screen.bird), old = [];
    if (stored) for (let x; (x = BirdDB.pedigreeProblem(screen.bird, stored.pedigree, stored.birthDate, old));) old.push(x.key);
    const wrong = loopIn(tried, screen.bird) || BirdDB.pedigreeProblem(screen.bird, pedigree, birthDate, old);
    if (wrong) {
        showToast(wrong.error, 'error');
        goToPedigreeField(wrong.field);
        return;
    }

    // 祖先の欄の文字が2羽以上に当てはまる: 黙って切り離さず、「名前 (コード)」で選び直せることを言う
    for (const [field, text] of Object.entries(pedigree)) {
        const written = fieldValue('pedigree_' + field), many = text && !screen.fixed.includes(field) && written !== screen.texts[field] && written.trim() === text ? ancestorMatches(text, field) : [];
        if (many.length > 1 && !await customConfirm(uiText('ancestor_many').replace('{role}', BirdDB.positionName(field)).replace('{text}', () => text).replace('{names}', () => namesOf(many)))) { goToPedigreeField(field); return; }
    }

    // 書いた祖先が、登録済みの子の記録にある親と違う: 記録のほうを使うので、黙って捨てずに言う
    const unused = tried.unused.filter(x => x.kept), clash = tried.unused.filter(x => !x.kept), nameOf = id => { const bird = BirdDB.getBird(id) || BirdDB.keptRef(id); return bird ? birdTag(bird) : id; };
    if (unused.length && !await customConfirm(uiText('ancestor_recorded').replace('{items}', () => unused.map(x => `${BirdDB.positionName(x.field)}: ${nameOf(x.id)} → ${nameOf(x.kept)}`).join('\n')))) { goToPedigreeField(unused[0].field); return; }
    // 同じ祖先を2か所に書いて、その親が違う: どちらが正しいか分からないので、どちらも使わない
    if (clash.length && !await customConfirm(uiText('ancestor_clash').replace('{items}', () => clash.map(x => `${BirdDB.positionName(x.field)}: ${x.name}`).join('\n')))) { goToPedigreeField(clash[0].field); return; }
    // 手で書いた祖先の名前を直した。ほかの個体の祖先でもあれば、同じ1羽の名前の直しか、別の鳥かを聞く
    const others = x => BirdDB.withSnapshot(() => BirdDB.writersOf(x.id)).filter(b => b.id !== screen.bird && !b.away), shared = tried.renamed.filter(x => x.places.length || others(x).length);
    const apart = shared.length > 0 && !await customConfirm(uiText('ancestor_rename').replace('{items}', () => shared.map(x => `${x.was} → ${x.name} (${[...x.places.map(k => BirdDB.positionName(k)), namesOf(others(x))].filter(Boolean).join(', ')})`).join('\n')));

    const birdData = {
        name,
        code: fieldValue('birdCode').trim(),
        sex,
        birthDate,
        lineage: fieldValue('birdLineage').trim(),
        notes: fieldValue('birdNotes').trim(),
        inbreedingGen: Math.max(0, parseInt(fieldValue('birdInbreedingGen'), 10) || 0),
        status: fieldValue('birdStatus'),
        fromParents: [...screen.derived].filter(l => formGenotype()[l]),
        // 親は ID と名前だけ持つ（登録に無くなったときの表示用）。記録を丸ごと写すと、世代を重ねるたびに祖先の写しが入れ子で増える
        sire: parentRef(sireId, 'sire'),
        dam: parentRef(damId, 'dam'),
        pedigree: entered, shown, apart, force   // 書いたまま渡す（下見で付けた番号を渡すと、それを書いた文字と読んでしまう）
    };

    // 記録（座位・羽色・相）はサーバー（genetics.php の BirdForm）が作る。「不明」の座位があれば羽色が要る
    const button = event.submitter;
    if (screen.release) return;
    if (button) button.disabled = true;
    const asked = BirdDB.recordsFromForm([formRequest()]), unlock = lockInputs(document.getElementById('birdForm'));
    screen.release = () => { screen.release = null; if (button) button.disabled = false; unlock(); };
    let record, conflicts = [];
    try {
        [record] = await asked;
        // 選べる羽色が無い組み合わせ: 「不明」の座位の変異が見た目に出ていないかを聞いてから登録する
        if (record.combination && !(stored && JSON.stringify(formRequest()) === screen.atOpen) && await customConfirm(uiText('reg_combination').replace('{name}', () => record.name[LANG === 'ja' ? 'ja' : 'en'] || '')) && screen === birdForm) [record] = await BirdDB.recordsFromForm([formRequest(true)]);
        // 親子の記録が遺伝として成り立つか。親・羽色・遺伝子型・性別のどれも変えない保存では聞かない
        if (!record.error) conflicts = await recordConflicts({ ...birdData, pedigree, genotype: record.genotype, observed: record.observed, id: screen.bird });
    }
    catch (e) { if (screen === birdForm) showToast(askFailure(e), 'error'); return; }
    finally { screen.release?.(); }   // 待つ間に閉じたら、閉じた側が解いている
    await confirmAnswered();
    if (screen !== birdForm) return;   // 待つ間に画面を閉じた・別の個体を開いた
    // 羽色も「不明」の印も無い古い記録では、羽色・遺伝子型・親に触っていなければ、書いてあるまま残す（メモを足すだけの保存を断らない）
    if (record.error && stored && JSON.stringify(formRequest()) === screen.atOpen) record = { genotype: stored.genotype, observed: stored.observed };
    if (record.error) {
        showToast(uiText(record.error), 'error');
        // 登録画面は長いので、直す欄（羽色）まで動かす
        const colourEl = document.getElementById('birdColor');
        if (colourEl) { colourEl.scrollIntoView({ block: 'center' }); colourEl.focus({ preventScroll: true }); }
        return;
    }
    Object.assign(birdData, { genotype: record.genotype, observed: record.observed });
    // 性別・羽色・遺伝子型の入力に触っていない: 書き方がそろうだけなので、個体に付いている独自の色の名前を残す
    const looks = r => JSON.stringify([r.sex, r.known, r.unknown, r.colour]);
    if (stored?.phenotype && looks(formRequest()) === looks(JSON.parse(screen.atOpen))) birdData.phenotype = stored.phenotype;
    if (conflicts.length && !await customConfirm(uiText('save_conflict').replace('{items}', () => conflicts.join('\n')))) return;
    // 選んである親が、開いている間に別の窓で登録から消された
    const told = new Set(), lostParents = () => [birdData.sire, birdData.dam].filter(p => p?.id && !told.has(p.id) && !BirdDB.getBird(p.id) && ![stored?.sire?.id, stored?.dam?.id].includes(p.id));
    const agreeLost = async lost => { lost.forEach(p => told.add(p.id)); return !lost.length || customConfirm(uiText('parent_gone').replace('{names}', () => lost.map(birdTag).join(', '))); };
    if (!await agreeLost(lostParents())) return;

    // 保存できなかったら（ブラウザの保存の上限など）、画面を閉じずに入力を残す。理由は BirdDB.save が知らせる
    let editing = screen.bird, agreed = screen.version;   // agreed: 上書きしてよいと分かっている、記録の版
    if (editing) {
        const now = BirdDB.getBird(editing);
        if (now && (now.updatedAt || '') !== agreed) agreed = now.updatedAt || '';
        // 編集を始めたあとに、別のタブで消された・直された: 黙って捨てず、上書きもせず、聞く
        if (!now) { if (!await customConfirm(uiText('edit_gone'))) return; birdData.relink = editing; birdData.whole = true; editing = null; }   // 同じ個体なので、同じ番号で戻す
        else if ((now.updatedAt || '') !== screen.version && !await customConfirm(uiText('edit_conflict'))) return;
        else if (now.sex !== sex) {
            // 新しい性別と合わない欄に居る子（不明 → メスで、父の欄に居るときも）。不明にするときは、いまの性別の欄の子
            const side = { male: 'dam', female: 'sire' }[sex] || (now.sex === 'male' ? 'sire' : 'dam'), young = BirdDB.getAllBirds().filter(b => (b.pedigree?.[side] || b[side]?.id) === now.id);
            if (young.length && !await customConfirm(uiText('parent_sex').replace('{n}', young.length).replace('{names}', () => namesOf(young)))) return;
        }
    }
    if (!editing && !birdData.relink) {
        // 消した親と同じ名前・コード: 同じ鳥なら、子孫の記録とのつながりを戻す（別の番号で登録すると、親子の組が「血縁なし」になる）
        const gone = BirdDB.goneBird({ name, code: birdData.code, sex }), looped = gone && BirdDB.validatePedigree(gone.id, pedigree);
        if (gone && !looped && await customConfirm(uiText('relink_parent').replace('{name}', () => gone.name).replace('{n}', gone.birds.length).replace('{names}', () => namesOf(gone.birds)))) birdData.relink = gone.id;
        else {
            const twin = BirdDB.getAllBirds().find(b => (sameName(b.name, name) && b.sex === sex) || sameName(b.code, birdData.code));
            if (twin && !await customConfirm(uiText('same_name').replace('{name}', () => birdTag(twin)))) return;
        }
    }
    if (editing && birdData.code && birdData.code !== stored?.code) {
        const twin = BirdDB.getAllBirds().find(b => b.id !== editing && sameName(b.code, birdData.code));
        if (twin && !await customConfirm(uiText('same_code').replace('{code}', () => birdData.code).replace('{name}', () => birdTag(twin)))) return;
    }
    // 手で書いた祖先に、この個体と同じ名前・コードがある: 同じ鳥なら、血縁をつなぐ
    // 性別が分かったときにも聞く（性別が不明のあいだは、父の欄か母の欄かが決まらないので聞けない）
    const renamed = !editing || name !== stored?.name || birdData.code !== stored?.code || sex !== stored?.sex, links = [];
    const back = editing && renamed ? BirdDB.goneBird({ ...birdData, id: editing }) : null;
    if (back && await customConfirm(uiText('relink_parent').replace('{name}', () => back.name).replace('{n}', back.birds.length).replace('{names}', () => namesOf(back.birds)))) links.push({ id: back.id });
    const written = renamed ? BirdDB.handwrittenAncestor({ ...birdData, pedigree, id: editing }) : null;
    if (written && await customConfirm(uiText('link_ancestor').replace('{text}', () => written.text).replace('{n}', written.birds.length).replace('{names}', () => namesOf(written.birds)))) links.push(written);
    if (links.length) birdData.links = links;
    // 聞いている間にも、別の窓は動く: 親が消えた・この個体が直された・控えから戻されたなら、保存の直前にもう一度聞く（以前は、別の窓の直しを黙って上書きした）
    for (let again = true; again && screen === birdForm;) {
        again = false;
        if (birdData.relink && BirdDB.getBird(birdData.relink)) { editing = birdData.relink; delete birdData.relink; agreed = null; }   // もう戻っている: 2羽にせず、その記録を直す
        const lost = lostParents(), now = editing && BirdDB.getBird(editing);
        if (lost.length) { if (!await agreeLost(lost)) return; again = true; }
        else if (now && (now.updatedAt || '') !== agreed) { agreed = now.updatedAt || ''; if (!await customConfirm(uiText('edit_conflict'))) return; again = true; }
    }
    if (screen !== birdForm) return;
    // 聞いている間に、別の窓で血統が変わって輪になった・この個体が消された
    const late = loopIn(BirdDB.tryPedigree(editing, entered, shown, force), editing);
    if (late) { showToast(late.error, 'error'); goToPedigreeField(late.field); return; }
    if (editing && !BirdDB.getBird(editing)) { showToast(uiText('bird_not_found'), 'error'); return; }
    const was = editing && BirdDB.getBird(editing), saved = editing ? BirdDB.updateBird(editing, birdData) : BirdDB.addBird(birdData);
    if (!saved) return;
    document.querySelectorAll('#toasts .toast-error').forEach(el => el.remove());   // 直して保存できた: 前の「直してください」を残さない
    showToast(uiText(editing ? 'updated' : 'registered'), 'success');
    // 親の記録を直した: その記録から導いた値を持つ子を、見直す個体として言う（子の値は、黙って替えない）
    if (was) derivedFrom([[was, saved]]).then(review => { if (review.length) showToast(uiText('derived_review').replace('{items}', () => review.slice(0, 5).join(' / ') + (review.length > 5 ? '…' : '')), 'info'); });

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
        return young.map(b => [b, told(b).filter(l => all || moved(l))]).filter(([, loci]) => loci.length).map(([b, loci]) => `${birdTag(b)} (${loci.map(l => locusLabel(l)).join(', ')})`);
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
        answer.results.forEach((r, j) => { if (r.consistent === false) out.push(`⛔ ${part[j].filter(Boolean).map(birdTag).reduce((c, p, k) => (k === 1 ? `${c} ← ${p}` : `${c} × ${p}`))}: ${(r.loci || []).map(l => locusLabel(l)).join(', ')}${(r.nonPenetranceLoci || []).length ? ` (ℹ️ ${uiText('fam_non_penetrance')})` : ''}`); });
    }
    for (let i = 0; i < broods.length; i += size) {
        const part = broods.slice(i, i + size), answer = await askServer(JSON.stringify({ action: 'checkConsistency', trios: [], broods: part.map(b => ({ sire: record(b.s, 'male'), dam: record(b.d, 'female'), children: b.children.map(c => record(c, 'unknown')) })) }));
        if (!answer.success) throw new Error(answer.error);
        answer.broods.forEach((loci, j) => { if (loci.length) out.push('⛔ ' + broodText(part[j].children, part[j].s, part[j].d, loci)); });
    }
    return out;
}

/** 一覧に出ているが、もう登録に無い個体（別のタブで消した）を押したとき */
function birdGone() {
    showToast(uiText('bird_not_found'), 'error');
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
    let note = young.length ? '\n' + uiText('delete_parent').replace('{n}', young.length).replace('{names}', () => namesOf(young)) : '';
    // 父母の相の証拠になっている子: 消すと、その分の証拠も消える
    const parents = [bird.pedigree?.sire, bird.pedigree?.dam].map(p => p && BirdDB.getBird(p)).filter(Boolean);
    const open = parents.filter(p => BirdDB.knownView(p)?.phaseOpen.length);   // もう読んである分だけで決める（答えを待つと、削除を押しても確認が出ない間ができる）
    if (open.length) note += '\n' + uiText('delete_evidence').replace('{names}', () => namesOf(open));
    if (!await customConfirm(`${birdTag(bird)}${note}\n${uiText('confirm_delete')}`)) return;
    if (!BirdDB.getBird(id)) { birdGone(); return; }   // 聞いている間に、別のタブで消された
    if (!BirdDB.deleteBird(id)) return;
    showToast(uiText('deleted'), 'success');
}

// ========================================
// 血統書表示
// ========================================
let openPedigree = null;   // 開いている（開こうとしている）血統書 { bird: 個体の番号, stamp: プレビューを作ったときの登録の版 }

/** 画面で選んだ世代の数。プレビュー・印刷・HTML で同じ値を使う（以前は印刷と HTML だけ、いつも4世代だった） */
function pedigreeGenerations() {
    return parseInt(chosenRadio('pedigreeGen') || '3', 10);
}

async function showPedigree(birdId) {
    const mine = openPedigree = { bird: birdId, stamp: BirdDB.stamp() };
    const bird = BirdDB.getBird(birdId);
    // 祖先も、定義に無い組み合わせの羽色の名前はサーバーが遺伝子型から作るので、先に聞いておく
    const drawn = node => (node ? [...(node.bird ? [node.bird] : []), ...drawn(node.sire), ...drawn(node.dam)] : []);
    const unread = !bird ? [] : [bird, ...drawn(BirdDB.getAncestors(birdId, 5)).filter(b => !b.observed?.baseColor)].filter(b => !BirdDB.knownView(b));
    if (unread.length) {
        try { await whileAsking(BirdDB.views(unread)); } catch (e) { showToast(askFailure(e), 'error'); return; }
        if (openPedigree !== mine) return;   // 待つ間に別の個体を開いた・閉じた
    }
    const modal = document.getElementById('pedigreeModal');
    const preview = document.getElementById('pedigreePreview');
    
    if (!modal || !preview) return;
    
    const html = PedigreeGenerator.generateHTML(birdId, { generations: pedigreeGenerations() });
    
    if (!html) { closePedigreeModal(); birdGone(); return; }
    const reopened = isOpen(modal);
    preview.innerHTML = `<iframe srcdoc="${escapeHtml(html)}" title="${escapeHtml(uiText('pedigree_preview'))}"></iframe>`;
    // 血統書の中を押したあとも、Esc で閉じる（キーの入力が枠の中へ行くので、中でも受ける）
    const frame = preview.firstElementChild;
    frame.onload = () => frame.contentDocument.addEventListener('keydown', e => { if (e.key === 'Escape') closePedigreeModal(); });
    
    modal.classList.add('active');
    if (!reopened) focusModal(modal);   // 世代を替えただけなら、選んでいた欄に留まる
}

function closePedigreeModal() {
    const modal = document.getElementById('pedigreeModal');
    if (modal) { modal.classList.remove('active'); releaseModal(modal); }
    openPedigree = null;
}

/** 血統書を開いている間に、別のタブでその個体が消された: 知らせて閉じる */
function pedigreeGone() {
    if (!openPedigree || BirdDB.getBird(openPedigree.bird)) return false;
    closePedigreeModal(); birdGone();
    return true;
}

function printPedigree() {
    if (!pedigreeGone() && openPedigree) {
        PedigreeGenerator.print(openPedigree.bird, { generations: pedigreeGenerations() });
    }
}

function downloadPedigreeHTML() {
    if (!pedigreeGone() && openPedigree) {
        PedigreeGenerator.downloadHTML(openPedigree.bird, { generations: pedigreeGenerations() });
    }
}

// ========================================
// インポート/エクスポート
// ========================================

function exportBirdDB() {
    const json = BirdDB.exportJSON();
    if (json === null) { showToast(uiText(BirdDB.lockReason() || 'no_export_data'), 'error'); return; }
    const blob = new Blob([json], { type: 'application/json' });
    if (saveFile(blob, `genoforge_${BirdDB.getMode() === 'demo' ? 'demo' : 'birds'}_${fileStamp()}.json`)) showToast(uiText('exported'));
}

/** デモの個体を、最初の状態に戻す */
async function resetDemo() {
    if (!await customConfirm(uiText('demo_reset_confirm'))) return;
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
    try { bytes = await reading; } catch (e) { showToast(uiText('file_unreadable'), 'error'); return; }
    try { text = new TextDecoder('utf-8', { fatal: true }).decode(bytes); }
    catch (e) {
        const encoding = { ja: 'shift_jis', th: 'windows-874' }[LANG] || 'windows-1252';
        text = new TextDecoder(encoding).decode(bytes);
        // 文字コードは当て推量なので、名前が正しく読めているかを見てもらう
        const rows = BirdDB.parseCSV(text), at = rows[0].findIndex(h => /^\s*name\s*$/i.test(h) || h.trim().toLowerCase() === uiText('name').toLowerCase());
        const first = /\.csv$/i.test(file.name) ? (rows[1] || [])[at < 0 ? 0 : at] : /"name"\s*:\s*"([^"]*)"/.exec(text)?.[1];
        if (!await customConfirm(uiText('import_encoding').replace('{encoding}', encoding).replace('{name}', () => first || '—'))) return;
    }
    // デモの控えを、自分の登録に黙って混ぜない（1羽ずつしか消せない）
    if (!/\.csv$/i.test(file.name) && BirdDB.getMode() === 'user') {
        let kept = null;
        try { kept = JSON.parse(text); } catch (e) { /* 読めないことは、このあと知らせる */ }
        if (kept?.mode === 'demo' && Array.isArray(kept.birds) && kept.birds.length
            && !await customConfirm(uiText('import_demo').replace('{n}', kept.birds.length))) return;
    }
    // デモの画面で、自分の登録の控えを読もうとしている
    if (!/\.csv$/i.test(file.name) && BirdDB.getMode() === 'demo') {
        let own = null;
        try { own = JSON.parse(text); } catch (e) { /* 読めないことは、このあと知らせる */ }
        if (own && own.mode !== 'demo' && Array.isArray(own.birds) && own.birds.length
            && !await customConfirm(uiText('import_into_demo').replace('{n}', own.birds.length).replace('{m}', Array.isArray(own.familyMaps) ? own.familyMaps.length : 0))) return;
    }
    const sameCodes = () => { const met = new Map(); BirdDB.getAllBirds().forEach(b => { const k = BirdDB.nameKey(b.code); if (k) met.set(k, [...(met.get(k) || []), b.code]); }); return [...met.values()].filter(l => l.length > 1).map(l => l[0]); }, codesBefore = sameCodes(), before = new Map([...BirdDB.leftBirds(), ...BirdDB.getAllBirds()].map(b => [b.id, b])), touched = [];
    let result = /\.csv$/i.test(file.name) ? await whileAsking(BirdDB.importCSV(text)) : await whileAsking(BirdDB.importJSON(text, 'merge'));
    if (!result.success) { showToast(uiText('error') + ': ' + result.error, 'error'); return; }
    // 登録済みの個体の中身がファイルと違う: ファイルの中身に替えるかを聞く（控えから戻せるように）
    const added = result.count;
    touched.push(...(result.touched || []));
    let left = result.existing || 0, failed = '';
    // 替えるのは、名前を見せて聞いた個体だけ。聞いている間に別の窓で直された個体は、もう一度聞く
    for (let ask = result; ask.changed;) {
        if (!await customConfirm(uiText('import_changed').replace('{n}', ask.changed).replace('{names}', () => ask.changedNames.slice(0, 5).join(', ') + (ask.changed > 5 ? '…' : ''))
            + (ask.newer ? '\n' + uiText('import_newer').replace('{n}', ask.newer) : ''))) break;
        const replaced = await whileAsking(BirdDB.importJSON(text, 'update', ask.versions));
        if (!replaced.success) { failed = uiText('error') + ': ' + replaced.error; break; }   // 足した分は入っている。その知らせと一覧の更新は続ける
        left -= replaced.replaced;
        touched.push(...(replaced.touched || []));
        ['loops', 'ignored'].forEach(k => { result[k] = [...new Set([...(result[k] || []), ...(replaced[k] || [])])]; });   // 置き換えで血統が輪になり、親の欄を外した個体と、使わなかった祖先
        if (replaced.replaced) showToast(uiText('import_replaced').replace('{n}', replaced.replaced), 'success');
        ask = replaced;
    }
    const rows = list => list.slice(0, 10).join(', ') + (list.length > 10 ? '…' : ''), skipped = result.skipped || [], badDates = result.badDates || [], badDarkness = result.badDarkness || [];
    const notes = failed ? [failed] : [];
    const wrong = await reviewImported([...new Set(touched)], before, notes);
    if (left) notes.push(uiText('import_existing').replace('{n}', left));
    if (result.repeated?.length) notes.push(uiText('import_repeated').replace('{names}', () => rows(result.repeated)));
    const doubled = sameCodes().filter(c => !codesBefore.includes(c));
    if (doubled.length) notes.push(uiText('import_same_code').replace('{codes}', () => rows(doubled)));
    if (result.sameIds?.length) notes.push(uiText('import_csv_same_id').replace('{rows}', rows(result.sameIds)));
    if (result.ignoredColumns?.length) notes.push(uiText('import_ignored_columns').replace('{columns}', () => rows(result.ignoredColumns)));
    if (result.twoNames?.length) notes.push(uiText('import_albs_name').replace('{names}', () => rows(result.twoNames)));
    if (result.badEyes?.length) notes.push(uiText('import_bad_eye').replace('{rows}', rows(result.badEyes)));
    if (result.ignored?.length) notes.push(uiText('import_ignored').replace('{birds}', () => rows(result.ignored)));
    if (result.clashing?.length) notes.push(uiText('import_colour_mismatch').replace('{birds}', () => rows(result.clashing)));
    const unused = ['sameIds', 'ignoredColumns', 'badEyes', 'ignored', 'clashing'].some(k => result[k]?.length);
    if (badDarkness.length) notes.push(uiText('import_bad_darkness').replace('{n}', badDarkness.length).replace('{rows}', rows(badDarkness)));
    if (skipped.length) notes.push(uiText('import_skipped').replace('{n}', skipped.length).replace('{rows}', rows(skipped)));
    if (result.maps) notes.push(uiText('import_maps').replace('{n}', result.maps));
    if (result.mapsUnread) notes.push(uiText('import_maps_unread').replace('{n}', result.mapsUnread));
    if (result.mapsFailed) notes.push(uiText('import_maps_failed').replace('{n}', result.mapsFailed));
    const unreadable = result.unreadable || [], loops = result.loops || [], badBirths = result.badBirths || [];
    if (loops.length) notes.push(uiText('import_loop').replace('{names}', () => rows(loops)));
    if (result.mapsStrange) notes.push(uiText('import_maps_strange').replace('{birds}', () => rows(result.mapsStrange)));
    const later = result.laterBirths || [];
    if (later.length) notes.push(uiText('import_later_birth').replace('{today}', localDate(new Date())).replace('{names}', () => rows(later)));
    if (badBirths.length) notes.push(uiText('import_bad_birth').replace('{names}', () => rows(badBirths)));
    if (unreadable.length) notes.push(uiText('import_unreadable').replace('{birds}', () => rows(unreadable)));
    if (badDates.length) notes.push(uiText('import_bad_dates').replace('{rows}', rows(badDates)));
    showToast([`${added} ${uiText('imported_count')}`, ...notes].join('\n'), failed || wrong || unused || skipped.length || badDates.length || badDarkness.length || unreadable.length || loops.length || badBirths.length || result.mapsFailed || result.mapsUnread || result.mapsStrange || later.length || result.repeated?.length || doubled.length ? 'error' : notes.length ? 'info' : 'success');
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
    doubtful.forEach(([k, who]) => notes.push(uiText('import_ancestor_many').replace('{text}', () => birdTag(BirdDB.keptRef(k) || { name: k })).replace('{names}', () => namesOf([...who].map(id => BirdDB.getBird(id))))));
    pairs.splice(0, pairs.length, ...clear);
    said.splice(0, said.length, ...said.filter(b => clear.some(([id]) => id === b.id)));
    if (pairs.length && await customConfirm(uiText('import_link').replace('{n}', said.length).replace('{names}', () => namesOf(said)))) BirdDB.linkAncestors(pairs);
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
    if (up.length && await customConfirm(uiText('import_link_up').replace('{names}', () => namesOf([...new Set(up.map(x => x.bird))])))) BirdDB.linkAncestors(up.map(x => [x.bird.id, x.link]));
    [...fits.values()].filter(list => list.length > 1).forEach(list => notes.push(uiText('import_ancestor_many').replace('{text}', () => list[0].text).replace('{names}', () => namesOf(list.map(x => x.bird)))));
    let conflicts = [], unchecked = false;
    // 取り込みは済んでいるので、つながらなければ照合だけをやり直せるようにする（以前は「もう一度押して」と出て、押しても照合はされなかった）
    for (let checked = false; !checked;) {
        try { conflicts = await whileAsking(trioConflicts(BirdDB.withSnapshot(() => birds.flatMap(b => { const now = BirdDB.getBird(b.id); return now ? triosOf(now) : []; })))); checked = true; }
        catch (e) { console.warn('reviewImported:', e); if (!await customConfirm(uiText('import_check_retry'))) { notes.push(uiText('import_unchecked')); unchecked = true; break; } }
    }
    const cut = list => list.slice(0, 5).join(' / ') + (list.length > 5 ? '…' : '');
    if (conflicts.length) notes.push(uiText('import_conflicts').replace('{n}', conflicts.length).replace('{items}', () => cut(conflicts)));
    const review = await derivedFrom(birds.filter(b => before.has(b.id)).map(b => [before.get(b.id), b]));
    if (review.length) notes.push(uiText('derived_review').replace('{items}', () => cut(review)));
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
        showToast(uiText('no_export_data'));
        return;
    }
    
    const headers = ['ID', uiText('name'), uiText('code'), uiText('sex'), uiText('birth_date'), uiText('lineage'), uiText('reg_color'), uiText('notes')];
    const rows = birds.map(b => [
        b.id,
        b.name || '',
        b.code || '',
        b.sex === 'male' ? uiText('male') : b.sex === 'female' ? uiText('female') : uiText('unknown'),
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
    showToast([uiText('csv_exported'), uiText('csv_no_genotype'), ...(unsexed ? [uiText('csv_unknown_sex').replace('{n}', unsexed)] : []), ...(unnamed ? [uiText('csv_unnamed').replace('{n}', unnamed)] : [])].join('\n'));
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
            observed: { baseColor: 'darkgreen' },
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
            observed: { baseColor: 'aqua' },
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
            observed: { baseColor: 'lutino' },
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
            observed: { baseColor: 'opaline_green' },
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
            observed: { baseColor: 'darkgreen' },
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
        const headers = ['id', 'name', 'code', 'sex', 'birthDate', 'lineage', 'baseColor', 'darkness', 'notes'];
        const rows = sampleBirds.map(b => [
            b.id,
            b.name,
            b.code,
            b.sex,
            b.birthDate || '',
            b.lineage || '',
            b.observed?.baseColor || '',
            GENOTYPE_DATA.darknessByDark[b.genotype.dark],
            b.notes || ''
        ]);
        const csv = csvText(headers, rows);
        const bom = '\uFEFF';
        const blob = new Blob([bom + csv], { type: 'text/csv;charset=utf-8' });
        saveFile(blob, 'genoforge_import_template.csv');
    }

    showToast(uiText('exported'));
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
    FamilyMap.renderUI();
}

/** 選んであったのに、いまの登録に居ない個体 { 欄の id: 番号 }。デモと自分の登録を替えて戻ったときに、選び直す。最初の1回は、計算に使った個体 */
const awaited = { f_db_select: PAGE_QUERY.get('f_db_id'), m_db_select: PAGE_QUERY.get('m_db_id') };
/** 登録した個体を選ぶ欄。選んであった個体は、まだ登録にあれば選んだまま */
function fillBirdSelect(id, sex, label) {
    const el = document.getElementById(id);
    if (!el) return;
    const birds = BirdDB.getAllBirds().filter(b => b.sex === sex), chosen = fieldValue(id) || awaited[id] || '', here = birds.some(b => b.id === chosen);
    awaited[id] = here ? '' : chosen;
    el.replaceChildren(new Option(uiText('select_placeholder'), ''), ...birds.map(b => new Option(label(b), b.id)));
    el.value = here ? chosen : '';
}

/** 健康評価の父・母の欄 */
function refreshHealthSelectors() {
    const label = b => {
        const genotype = BirdDB.shortGenotype(b, refreshHealthSelectors);
        return `${birdTag(b)} - ${getPhenotypeDisplay(b)}${/^\?/.test(genotype) ? '' : ` (${genotype})`}${b.lineage ? ` [${b.lineage}]` : ''}${statusTag(b)}`;
    };
    fillBirdSelect('healthSire', 'male', label);
    fillBirdSelect('healthDam', 'female', label);
}

/** 登録した個体を選ぶ欄をすべて新しくする（配合結果・健康評価）。登録が変わったら、前の登録で出した計画と健康評価の結果は消す */
let selectorsFor = null;   // 選ぶ欄と結果を、どの登録の版（BirdDB.stamp）に合わせてあるか
function refreshDBSelectors() {
    ['f', 'm'].forEach(fillParentSelect);
    refreshHealthSelectors();
    const now = BirdDB.stamp();
    if (selectorsFor !== null && selectorsFor !== now) {
        if (shownPlan && shownPlan.stamp !== now) dropPlan();
        if (shownHealth && shownHealth.stamp !== now) showHealth(null, '');
        showCalcKinship();   // 血縁は祖先の記録でも変わる
        calcResult?.check();   // 配合結果: DB から選んだ親の記録が変わったとき（ほかの個体の登録では、親の相の証拠になる子などを除いて、結果は古くならない）
        checkCalcPhases();
    }
    selectorsFor = now;
}

// ========================================
// 健康評価（Health Guardian連携）
// ========================================
/** 健康評価の画面に出ている評価{ stamp: 評価したときの登録の版 }（1回の評価ごとに新しい物。出ていなければ null）。待つ間に組や登録が変わって消えた・聞き直したかは、これが同じ物かで分かる */
let shownHealth = null;
function showHealth(which, html) { shownHealth = which; document.getElementById('healthCheckResult').innerHTML = html; }

async function checkPairingHealth() {
    const mine = { stamp: BirdDB.stamp() }, show = html => showHealth(mine, html);
    const T = window.T || {};

    // 選べる個体が居ないときは、選べと言わずに、登録が要ることを伝える
    const lacks = ['male', 'female'].filter(sex => !BirdDB.getAllBirds().some(b => b.sex === sex));
    if (lacks.length) {
        show(`<div class="warning-box"><p>${escapeHtml(T.bp_no_birds)} (${lacks.map(s => (s === 'male' ? '♂' : '♀')).join(' ')})</p><p>${escapeHtml(T.bp_register_hint)}</p>${registerFirstButton()}</div>`);
        return;
    }
    
    const [sire, dam] = ['healthSire', 'healthDam'].map(id => BirdDB.getBird(fieldValue(id)));
    if (!sire || !dam) { show(`<div class="warning-box">${escapeHtml(uiText(fieldValue('healthSire') && fieldValue('healthDam') ? 'bird_not_found' : 'select_both_parents'))}</div>`); return; }
    
    // 近交係数と健康の評価はサーバー（genetics.php）が計算する。待つ間に組や登録が変わったら、前の組の答えは出さない
    const current = () => shownHealth === mine && mine.stamp === BirdDB.stamp();
    show(`<div class="loading">⏳ ${escapeHtml(T.calculating)}</div>`);
    let pair, evaluation, ic, unrecorded, ifUnknown;
    try {
        pair = await PairJudge.ask(sire, dam);
        ({ health: evaluation, f: ic, unrecorded, ifUnknown } = pair);
    } catch (e) {
        if (current()) show(`<div class="warning-box">${escapeHtml(askFailure(e))}</div>`);
        return;
    }
    if (!current()) return;
    
    // 父母の記録が無い個体は、血縁の無い始祖と仮定している。不明な親どうしは、別の個体と仮定している。調べ済みのように「安全」とは言わない
    const notes = PairJudge.kinshipNotes(pair, sire, dam);
    const assumed = evaluation.canBreed && ifUnknown.some(x => x.severity === 'critical') ? 'health_unknown_critical' : evaluation.riskLevel === 'safe' && (unrecorded.length ? 'health_no_record' : notes.length ? 'health_parent_unknown' : '');
    // 確かめていない組を、安全の緑で出さない
    const look = assumed ? HealthGuardian.getRiskStyle(assumed === 'health_unknown_critical' ? 'high' : 'moderate') : evaluation.riskStyle;
    let html = '<div class="health-result" style="margin-top:1rem;padding:1rem;background:' + look.bg + ';border-radius:8px;border-left:4px solid ' + look.color + ';">';
    html += '<div style="font-size:1.2rem;font-weight:bold;color:' + look.color + ';">' + (assumed ? 'ℹ️ ' + escapeHtml(uiText(assumed)) : evaluation.riskStyle.icon + ' ' + evaluation.riskStyle.label) + '</div>';
    if (!assumed) html += '<div style="margin-top:0.5rem;color:#e0e0e0;">' + evaluation.summary + '</div>';
    html += '<div style="margin-top:0.5rem;font-size:0.9rem;color:#aaa;">' + uiText('inbreeding_coefficient') + ': F = ' + (ic * 100).toFixed(2) + '%</div>';
    html += `<div class="notation-f" style="font-size:.8rem;color:#a5b0bb;">${escapeHtml(uiText('notation_f'))}</div>`;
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
    show(html);
}

// ========================================
// 計算の3つの画面（配合結果・育成経路・遺伝子型推定）: 入力の控えと、結果との食い違い
// ========================================
const readSession = key => { try { return JSON.parse(Disk.read('session', key) || '{}') || {}; } catch (e) { return {}; } };
const writeSession = (key, value) => { try { Disk.write('session', key, JSON.stringify(value)); } catch (e) { console.warn('[App] draft not kept:', e.message); } };

// 配合結果の父（f）・母（m）
const calcMode = side => chosenRadio(`${side}_mode`);
/** 登録から選んである親。選んでいなければ null */
const calcParent = side => (calcMode(side) === 'fromdb' && BirdDB.getBird(fieldValue(`${side}_db_select`))) || null;
/** 出ている結果の親。登録から選んだ親でなければ null。消した個体は undefined */
const resultParent = side => (PAGE_QUERY.get(side + '_mode') === 'fromdb' && PAGE_QUERY.get(side + '_db_id') ? BirdDB.getBird(PAGE_QUERY.get(side + '_db_id')) || undefined : null);

function fillParentSelect(side) { fillBirdSelect(`${side}_db_select`, side === 'f' ? 'male' : 'female', b => `${birdTag(b)} - ${getPhenotypeDisplay(b)}${statusTag(b)}`); }

function toggleInputMode(side) {
    const mode = calcMode(side);
    Object.entries({ phenotype: 'phenotype', genotype: 'genotype', db: 'fromdb' }).forEach(([panel, when]) => { document.getElementById(`${side}_${panel}_inputs`).style.display = mode === when ? '' : 'none'; });
    if (mode === 'fromdb') fillParentSelect(side);
}

/** 計算の前: DB から選ぶ親は、選んであることを確かめ、いまの記録を送る欄に入れる。入れられたら true */
function prepareFeasibility(form) {
    const chosen = ['f', 'm'].filter(side => calcMode(side) === 'fromdb');
    for (const side of chosen) {
        if (calcParent(side)) continue;
        const select = document.getElementById(`${side}_db_select`), male = side === 'f';
        // その性別の登録が1羽も無ければ、選べと言わずに、登録が要ることを伝える
        showToast(select.options.length < 2 ? `${uiText('bp_no_birds')} (${male ? '♂' : '♀'})\n${uiText('bp_register_hint')}` : `${uiText('select_placeholder')}: ${uiText(male ? 'registered_males' : 'registered_females')}`, 'error');
        select.scrollIntoView({ block: 'center' });
        select.focus({ preventScroll: true });
        return false;
    }
    // 相の決まっていない親: 登録の親子の記録から求めた並べ方を聞き終えてから送る。聞けなければ送らない（並べ方を平均した答えを、記録から求めた答えのように出さない）
    const father = calcParent('f'), phased = side => { const bird = calcParent(side); return bird && { ...bird, genotype: BirdDB.phases(bird).genotype }; };
    if (chosen.some(side => !phased(side).genotype) || (father && !BirdDB.knownView(phased('f')))) {
        Promise.all(chosen.map(side => BirdDB.phases(calcParent(side)).wait))
            .then(() => father && BirdDB.views([phased('f')]))   // 相の欄を出すかどうかを、送る前に決められるように
            .then(() => { updatePhaseUI(); form.requestSubmit(); }, e => showToast(askFailure(e), 'error'));
        return false;
    }
    ['f', 'm'].forEach(side => {
        const bird = phased(side);
        form.elements[`${side}_db_genotype`].value = bird ? JSON.stringify(bird.genotype) : '';
        form.elements[`${side}_db_baseColor`].value = bird?.observed?.baseColor || '';   // 色の定義に無い組み合わせの記録は、羽色が空（グリーンとみなさない）
    });
    return true;
}

/**
 * 父の Z 染色体の相（cis / trans）の選択欄を出すかどうか。
 * 相を決めるのは計算エンジン（genetics.php）で、ここは「相が分からない入力か」を見て欄を出すだけ:
 * - DB から選んだ個体: 個体の読み（BirdRecord::view の phaseOpen）で、Z の並べ方が決まっていないとき
 * - 遺伝子型を直接入力: 伴性3座位のうち2つ以上がヘテロのとき
 * 欄で「不明」のままなら、エンジンは並べ方を平均し、結果の「前提」にそう表示する。
 */
const PHASES = ['cis', 'trans'];
/** 父の遺伝子型ごとに選んだ相の、ただ1つの置き場所 { 父の目印: 相 }。ラジオは、いつもここから描く。目印 '' は、出ている結果の父の相で、その父が決まったら移す */
const fatherPhases = { '': PAGE_QUERY.get('f_z_phase') };
const fatherLoci = () => Object.entries(fieldValues(GenoData.linkageLoci('Z_linked').map(l => [l, document.querySelector(`#f_genotype_inputs select[name="f_${l}"]`)])));
/** 相を選ぶ相手の目印: 個体の番号と Z の座位の遺伝子型（メモの編集では変わらない）。選ぶ相手が居なければ null */
function fatherKey() {
    if (calcMode('f') === 'genotype') return JSON.stringify(fatherLoci());
    const bird = calcParent('f');
    return bird && JSON.stringify([bird.id, ['Z_linked', ...GenoData.linkageLoci('Z_linked')].map(k => bird.genotype?.[k] ?? null)]);
}
/** いまの父に選んである相。送る値・控え・結果との見比べは、欄ではなくここから取る（答えを待つ間の欄は止まっていて、値が読めない） */
const fatherPhase = () => { const phase = fatherPhases[fatherKey()]; return PHASES.includes(phase) ? phase : 'unknown'; };
function setFatherPhase(phase) { const key = fatherKey(); if (key) fatherPhases[key] = phase; updatePhaseUI(); }
function updatePhaseUI() {
    const phaseUI = document.getElementById('fatherPhaseUI');
    if (!phaseUI) return;
    const key = fatherKey(), bird = calcParent('f');
    if (key && '' in fatherPhases) {
        if (!bird || bird.id === PAGE_QUERY.get('f_db_id')) fatherPhases[key] ??= fatherPhases[''];
        delete fatherPhases[''];
    }
    let open = false;   // 並べ方の決まっていない父か
    if (bird) {
        // 記録から並べ方が1つに決まった父は、選ぶ欄を出さない（親子の記録から求めた並べ方が届いてから見る）
        const { genotype, wait } = BirdDB.phases(bird);
        if (genotype) open = !!BirdDB.view({ ...bird, genotype }, updatePhaseUI)?.phaseOpen.includes('Z_linked');
        else wait.then(updatePhaseUI, () => {});   // つながらなければ、計算を押したときに知らせる
    } else if (key) {
        open = fatherLoci().filter(([l, v]) => { const al = GenoData.alleles(l, v); return al && al.length === 2 && al[0] !== al[1]; }).length >= 2;
    }
    phaseUI.style.display = open ? 'block' : 'none';
    document.querySelectorAll('input[name="f_z_phase"]').forEach(r => { r.checked = r.value === fatherPhase(); r.disabled = !open; });   // 出ていない欄の値は送らない
}
// 相の欄は、同じ操作で控えを書く form の処理より先に入れる・直す
document.addEventListener('change', e => {
    if (e.target.name === 'f_z_phase') setFatherPhase(e.target.value);
    else if (e.target.closest?.('#f_genotype_inputs') || ['f_mode', 'f_db_id'].includes(e.target.name)) updatePhaseUI();
}, true);

/**
 * v7.3.15: 全件CSV出力（確率フィルタリングなし）
 * 表示中の計算と同じ条件で計算し、CSVをダウンロード
 */
async function downloadFullCSV(button) {
    button.disabled = true;   // 待つ間に押しても、同じファイルを何度も作らない
    // 画面に出ている結果と同じ条件（URL）で書き出す。計算のあとに欄を変えても、結果と CSV が食い違わない
    const params = new URLSearchParams(PAGE_QUERY);
    params.set('action', 'calculate_csv');

    // CSVダウンロードURL生成
    const url = 'index.php?' + params.toString();

    // 受け取ってから保存する（リンクを押すだけだと、つながらないときに何も出ない）
    try {
        const response = await fetch(url).catch(e => { e.unreachable = true; throw e; });
        // 計算が打ち切られたときは、CSV の代わりに理由のページ（calcCut）が返る
        if (!response.ok || !/csv/.test(response.headers.get('Content-Type') || '')) throw new Error(/id="calcCut"/.test(await response.text()) ? 'calc_too_long' : String(response.status));
        saveFile(await response.blob(), `breeding_${[fileWord(document.getElementById('resultParents')?.textContent.replace(/\s+/g, '')), fileStamp()].filter(Boolean).join('_')}.csv`);
    } catch (e) { showToast(askFailure(e), 'error'); }
    finally { button.disabled = false; }
}

/** 出ている計算の結果 { check: いまの入力・親の記録と合うかを見直す, moved: 親の相が、計算に使った並べ方と違ってきたか }。結果が無ければ null */
let calcResult = null;

/** 親の相は、その親子の記録から求める。結果を出したあとに子などの記録が変わって、計算に使った並べ方と違ってきたら、古い結果の印を付ける */
async function checkCalcPhases() {
    const current = newest('parents');
    if (PAGE_QUERY.get('action') !== 'calculate' || !calcResult) return;
    const parents = ['f', 'm'].map(side => [resultParent(side), PAGE_QUERY.get(side + '_db_genotype')]).filter(([bird]) => bird);
    let now;
    try { now = await Promise.all(parents.map(([bird]) => BirdDB.phasedGenotype(bird))); } catch (e) { console.warn('[App] phases not checked:', e.message); return; }   // 次に記録が変わったときに、もう一度見る
    if (!current()) return;
    calcResult.moved = parents.some(([, used], i) => used !== JSON.stringify(now[i]));
    calcResult?.check();
}

/** 羽色を選んだら、眼の色を出し直し、濃さ欄を戻す（配合結果・推定・家系図の入力）。
 *  ダーク因子は「羽色から読む」に戻すだけ: 数を入れると利用者の申告になり、「バイオレットかもしれない」読みと断りが消える */
function matchColour(select) {
    showEyes();
    const darkness = select.form.elements[select.name.replace('baseColor', 'darkness')];
    if (darkness && COLOR_MASTER[select.value]) darkness.value = 'unknown';
}

/** どれかを計算するとページが読み直される。ほかの画面の入力は控えから戻し、計算した画面は URL の値のまま（結果と食い違わせない） */
function setupCalcForms() {
    const ran = PAGE_QUERY.get('action'), drafts = readSession(SAVED.FORMS);
    document.querySelectorAll('form input[name="action"]').forEach(action => {
        const form = action.form, key = action.value;
        // 相は、父ごとに選んだ値の持ち主（fatherPhase）から取る。欄は、父の記録の読みを待つ間は止まっていて、値が抜ける（以前は控えから相が消え、戻すと「不明」になった）
        const entries = () => [...[...new FormData(form)].filter(([name]) => name !== 'f_z_phase' && !/_db_(genotype|baseColor)$/.test(name)), ...(key === 'calculate' ? [['f_z_phase', fatherPhase()]] : [])];
        if (ran !== key && Array.isArray(drafts[key])) {
            drafts[key].forEach(([name, value]) => {
                if (/^[fm]_db_id$/.test(name)) awaited[`${name[0]}_db_select`] = value;
                form.querySelectorAll(`[name="${name}"]`).forEach(el => {
                    if (name === 'f_z_phase') return;   // 相は、父が決まってから setFatherPhase で入れる
                    if (el.type === 'radio') el.checked = el.value === value;
                    else if (el.type !== 'hidden' && (el.tagName !== 'SELECT' || hasOption(el, value))) el.value = value;
                });
            });
            if (key === 'calculate') { ['f', 'm'].forEach(toggleInputMode); setFatherPhase(Object.fromEntries(drafts[key]).f_z_phase || 'unknown'); }
        }
        const result = ran === key ? form.parentElement.querySelector('[id$="-result"]') : null;
        const asked = () => JSON.stringify(entries()), calculated = asked();
        const parents = () => JSON.stringify(['f', 'm'].map(resultParent).map(bird => (bird === null ? '' : bird?.updatedAt || 'gone')));
        // 計算したときの親の版。読み直し・言語の切り替えでも引き継ぐ（以前は開き直すと「いまの版」と比べ、古い結果の印が消えた）
        const query = new URLSearchParams(PAGE_QUERY); query.delete('lang');
        const versions = readSession(SAVED.PARENTS), crossed = versions[query] || parents();
        if (ran === key && key === 'calculate' && !versions[query]) writeSession(SAVED.PARENTS, { ...versions, [query]: crossed });
        if (result) calcResult = { moved: false, check: () => markStale(result, asked() !== calculated || (key === 'calculate' && (calcResult.moved || parents() !== crossed))) };
        const changed = () => {
            writeSession(SAVED.FORMS, { ...readSession(SAVED.FORMS), [key]: entries() });
            if (result) calcResult.check();
        };
        form.addEventListener('change', changed);
        form.addEventListener('submit', changed);
        // 同じ条件をもう一度計算したら、その結果の親は、いまの版。ほかの結果の控えは残す（「戻る」で開き直したときに見比べる）
        form.addEventListener('submit', e => {
            // つながっていないように見えるとき（自分の機械で動かしていれば、回線が無くてもつながる）は、届くかを確かめてから送る。届かなければ送らない（ブラウザのエラーの画面に替わり、画面が消える）
            if (navigator.onLine === false && !form._reached) {
                e.preventDefault(); e.stopImmediatePropagation();
                const button = e.submitter;
                fetch(location.pathname, { method: 'HEAD', cache: 'no-store' }).then(() => { form._reached = true; form.requestSubmit(button); }, () => showToast(uiText('server_unreachable'), 'error')).finally(() => { form._reached = false; });
                return;
            }
            if (e.defaultPrevented) return;   // 親を選んでいない
            const next = new URLSearchParams([...new FormData(form)].filter(([name]) => name !== 'lang')), kept = readSession(SAVED.PARENTS);
            delete kept[next];
            if (key === 'calculate') writeSession(SAVED.PARENTS, Object.fromEntries(Object.entries(kept).slice(-20)));
            // 送る値がいまの URL と同じだと、ブラウザは結果の位置へ動くだけで計算し直さない（「もう一度計算してください」に従っても、何も起きなかった）
            keepForLanguage();
            if (String(next) === String(query)) { e.preventDefault(); location.reload(); }
        });
        // 羽色を選んだら、眼の色を出し直し、濃さ欄を「羽色から読む」に戻す
        form.querySelectorAll('select[name$="_baseColor"]').forEach(select => select.addEventListener('change', () => { matchColour(select); changed(); }));
    });
    showEyes();
    // 結果の見出し: DB から選んだ親は、登録の名前で出す
    document.querySelectorAll('#resultParents > span').forEach((el, i) => {
        const bird = resultParent('fm'[i]);
        if (bird) { el.prepend(`${birdTag(bird)} (`); el.append(')'); }
    });
    calcResult?.check();   // 開き直した結果が、もう古くなっているとき
    checkCalcPhases();
    showCalcKinship();
}

/** 読めなかった保存データ: 元の中身を残したことを、1つにつき1度だけ知らせる（開いたときと、モードを替えたとき） */
function warnBroken() {
    const fresh = BirdDB.takeBroken();
    if (fresh.length) showToast(uiText('storage_broken').replace('{key}', fresh.join(', ')), 'error');
}

/** 配合結果: 登録した2羽の組なら、近い血縁・健康の規則に掛かる組だと、子の割合の上で知らせる（以前は、全兄弟でもふつうの結果に見えた） */
async function showCalcKinship(sire = resultParent('f'), dam = resultParent('m')) {
    const current = newest('kinship');
    if (!sire || !dam) { document.getElementById('calcKinship')?.remove(); return; }
    let pair, failed;
    try { pair = await PairJudge.ask(sire, dam); } catch (e) { failed = e; }
    if (!current()) return;   // あとから聞いた分がある
    document.getElementById('calcKinship')?.remove();
    if (!pair) {   // 黙っていると、注意の無い組に見える
        const note = document.createElement('div');
        note.id = 'calcKinship'; note.className = 'warning-box'; note.setAttribute('role', 'status');
        note.textContent = '❓ ' + uiText('pair_unchecked').replace('{reason}', () => askFailure(failed));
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
        <button type="button" class="btn btn-small btn-outline">🩺 ${escapeHtml(uiText('health_check'))}</button>`;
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
        note.textContent = '⚠️ ' + uiText('result_stale');
        result.prepend(note);
    } else if (!stale && note) note.remove();
    result.querySelectorAll('.register-offspring').forEach(b => { b.disabled = stale; });
}

/** 言語の切り替えや、ほかの画面の計算で読み直しても、健康評価と繁殖計画の選択・結果を戻す（どちらも URL に無い） */
function carryOverLanguage() {
    const carry = readSession(SAVED.LANG);
    try { Disk.drop('session', SAVED.LANG); } catch (e) { return; }
    Object.entries(carry.values || {}).forEach(([id, value]) => { const el = document.getElementById(id); if (el && (!el.options || hasOption(el, value))) el.value = value; });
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
    const values = Object.fromEntries(['healthSire', 'healthDam', 'plannerTarget', 'birdSearch', 'birdFilterSex', 'birdFilterLineage'].map(id => [id, fieldValue(id)]));
    writeSession(SAVED.LANG, { values, health: !!shownHealth, plan: !!shownPlan,
        filter: !!(values.birdSearch || values.birdFilterSex || values.birdFilterLineage), planView: FamilyMap.readOnly, infer: FamilyMap.hasInference() });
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
    if (goal && plan) goal.addEventListener('change', () => markStale(plan, !!shownPlan?.answered && shownPlan.target !== fieldValue('plannerTarget')));
    BirdDB.onChange(redrawBirds);
    redrawBirds();
    updatePhaseUI();
    setupCalcForms();
    carryOverLanguage();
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
    window.addEventListener('beforeunload', e => { if (FamilyMap.onlyHere() || openModals().some(m => m._edited)) e.preventDefault(); });
    // 保存できないブラウザ: 入力を始める前に、消えない形で伝える
    const blocked = document.getElementById('storageBlocked'), locked = BirdDB.lockReason();
    if (locked) blocked.textContent = '⚠️ ' + uiText(locked);
    blocked.hidden = !locked && BirdDB.canStore();
    // 読めなかった保存データ: 元の中身を残したことを知らせる
    warnBroken();
    
    // 健康評価: 父・母を選び直したら、前の組の結果は消す
    ['healthSire', 'healthDam'].forEach(id => document.getElementById(id)?.addEventListener('change', () => showHealth(null, '')));

    document.querySelectorAll('input[name="pedigreeGen"]').forEach(radio => {
        radio.addEventListener('change', () => {
            if (openPedigree) {
                showPedigree(openPedigree.bird);
            }
        });
    });
});

/**
 * v7.1: 計画をFamilyMapタブで開く
 * v7.3.18: readOnlyモードで開く（閲覧専用）
 * v7.3.24: デモモード時もプランデータを正しくロード（v7.3.19のバグ修正）
 */
function openPlanInFamilyMap() {
    if (!shownPlan?.map) return;

    // 作業中の家系図は残したまま、計画を閲覧専用で出す（「自分の家系図に戻る」で戻る）
    FamilyMap.showPlan(shownPlan.map);

    showTab('family');
}

BirdDB.on('read', recordsRead);
BirdDB.on('broken', warnBroken);

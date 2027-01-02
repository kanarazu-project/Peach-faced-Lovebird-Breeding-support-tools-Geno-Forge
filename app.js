/**
 * Agapornis Geno-Forge
 * メインアプリケーション JavaScript
 * 全言語対応（文言の正本は辞書 T）
 */
'use strict';

// ========================================
// タブ切替
// ========================================
/** 画面の移動のしかた（動きを減らす設定なら、すぐ移る） */
const smooth = () => (matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth');

/** 保存できない理由の帯。保存のたび・別の窓が書いたときに描き直す（以前は開いたときの1回だけで、あとから断られるようになっても、保存を押すまで分からなかった） */
function drawBlocked() { showBlocked(BirdDB.blockedWhy()); }

/** 機能の画面を開く。開いた画面は URL の # に残すので、「戻る」・再読み込み・言語の切り替えで同じ画面に戻る */
function showTab(tabId, fromHistory = false) {
    const tab = document.getElementById(tabId);
    if (!tab?.matches('.tab-content')) return;
    const changed = !isOpen(tab);
    document.querySelectorAll('.tab-content').forEach(x => setOpen(x, x === tab));
    markActiveCard();
    // 答えを待つ間に別の画面へ移ったら、頼んだ編集画面・血統書・家系図の入力は開かない
    if (changed) newest('submit');
    if (changed && !openModals().length) { Latest.begin('birdForm', newBirdForm()); Latest.end('openPedigree'); FamilyMap.closeInputModal(); }
    if (changed && !fromHistory) history.pushState(null, '', '#' + tabId);
    shownUrl = location.href;
    // スクロールを復元
    if (!fromHistory) setTimeout(() => tab.scrollIntoView({ behavior: smooth(), block: 'start' }), 50);
    if (tabId === 'birddb') {
        redrawBirds();
    }
}

/** いま開いている機能のカードに印を付ける */
function markActiveCard() {
    document.querySelectorAll('.guide-item[data-tab]').forEach(card => {
        const on = isOpen(document.getElementById(card.dataset.tab));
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
// つながり直したら、失敗して済んでいない仕事（用意・記録の読み・血縁の確かめ）を、待たずにやり直す
window.addEventListener('online', retryNow);
window.addEventListener('popstate', () => {
    // 確認の窓やモーダルが開いているときの「戻る」は、それを閉じるだけ（入力の途中なら × と同じく聞く）。後ろの画面は動かさない
    const question = asking(), modal = openModals().pop();
    if (question || modal) {
        history.pushState(null, '', shownUrl);
        if (question) dismissQuestions(); else pressClose(modal);
        return;
    }
    showTabFromUrl();
});

// ========================================
// モーダル（登録・血統書・家系図の入力）のキーボード操作
// ========================================

/** Tab で、開いている画面（確認の窓・モーダル）の外へ出ない */
function keepFocusInDialog(e) {
    const box = asking() || openModals().pop()?.querySelector('.modal-content');
    if (!box) return;
    const items = [...box.querySelectorAll(':is(button, select, textarea, input:not([type="hidden"])):enabled, summary, a[href]')].filter(canFocus);
    const first = items[0], last = items[items.length - 1], now = document.activeElement;
    if (!first) return;
    if (!box.contains(now) || (e.shiftKey ? now === first || now === box : now === last)) { e.preventDefault(); (e.shiftKey ? last : first).focus(); }
}

document.addEventListener('keydown', e => {
    // Esc: いちばん手前のモーダルを × と同じ手順で閉じる。日本語の変換の取り消しと、確認ダイアログ（自分で Esc を受ける）には割り込まない
    if (e.key === 'Escape' && !e.isComposing && !asking()) {
        const open = openModals().pop();
        if (open) pressClose(open);
        const more = !open && document.activeElement?.closest('details[data-esc-closes]');   // 閉じている欄では、見出しにしかフォーカスが無いので、何も変わらない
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
const newBirdForm = (bird = null) => ({ bird, version: BirdDB.versionOf(bird && BirdDB.getBird(bird)), atOpen: '', sex: 'male', aside: {}, derived: new Set(), stored: null, chosen: {}, pedigree: null, texts: {}, fixed: [], names: {}, recorded: {}, release: null });
Latest.begin('birdForm', newBirdForm());

/** 個体の一覧。登録・編集・削除のあとも、絞り込みを保つ */
function refreshBirdList() {
    const stats = BirdDB.getStats();
    
    const statsEl = document.getElementById('dbStats');
    if (statsEl) {
        statsEl.innerHTML = `
            <div class="stat-card"><span class="stat-num">${stats.totalBirds}</span><span class="stat-label">${uiText('total_birds')}</span></div>
            <div class="stat-card"><span class="stat-num">${stats.males}</span><span class="stat-label">${GenoData.sexMark('male')} ${uiText('males')}</span></div>
            <div class="stat-card"><span class="stat-num">${stats.females}</span><span class="stat-label">${GenoData.sexMark('female')} ${uiText('females')}</span></div>
            <div class="stat-card"><span class="stat-num">${stats.lineages.length}</span><span class="stat-label">${uiText('lineages')}</span></div>
        `;
    }
    
    const lineageSelect = document.getElementById('birdFilterLineage');
    if (lineageSelect) {
        const currentVal = fieldValue('birdFilterLineage');
        fillOptions(lineageSelect, stats.lineages.map(l => [l, l]));
        lineageSelect.value = stats.lineages.find(l => nameKey(l) === nameKey(currentVal)) || '';   // 同じ系統の、別の書き方が代表に替わっても、選びは残す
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
    const pedigree = Latest.now('openPedigree');
    if (pedigree && pedigree.stamp !== BirdDB.stamp() && BirdDB.getBird(pedigree.bird)) showPedigree(pedigree.bird);
}

/** 親の位置 → 選ぶ欄の id（登録の画面・健康評価）。登録の画面の、祖先の1つの位置の欄は pedigreeField で引く */
const BIRD_PARENT = { sire: 'birdSire', dam: 'birdDam' }, HEALTH_PARENT = { sire: 'healthSire', dam: 'healthDam' };
const pedigreeField = place => BIRD_PARENT[place] || 'pedigree_' + place;
/** 個体の一覧を絞る欄: 条件の名前 → 欄。条件を足すときは、ここと BirdDB.searchBirds に足す */
const BIRD_FILTER = { query: 'birdSearch', sex: 'birdFilterSex', lineage: 'birdFilterLineage' };
const birdFilter = () => Object.fromEntries(Object.entries(BIRD_FILTER).map(([key, id]) => [key, fieldValue(id).trim()]));

/** 検索・性別・系統の欄に合う個体のカードを出す。記録の読みが届いたときにも描き直すので、カードのボタンにあるフォーカスは戻す */
function filterBirds() {
    const listEl = document.getElementById('birdList');
    if (listEl) keepFocus(listEl, () => { listEl.innerHTML = birdCards(); });
}
function birdCards() {
    const birds = BirdDB.searchBirds(birdFilter());
    
    if (birds.length === 0) {
        const none = BirdDB.getAllBirds().length === 0;
        return `<div class="empty-state"><div class="empty-icon" aria-hidden="true">${none ? '🐣' : '🔍'}</div><p>${uiText(none ? 'no_birds' : 'no_match')}</p></div>`;
    }
    
    // 親の名前は BirdDB が、いまの親の記録（消した親は控え）から付ける。性別が欄と合わない親には印を付ける
    const parentName = (bird, side) => {
        const id = bird.pedigree[side], parent = BirdDB.getBird(id), wrong = BirdDB.wrongSex(parent, side) ? `${MARKS.caution} ${GenoData.sexMark(parent.sex)} ` : '';
        const young = !wrong && BirdDB.bornAfter(parent, bird) ? MARKS.caution + ' ' : '';   // 子より後に生まれた親（取り込んだ記録など）
        return wrong + young + (bird[side]?.name || bird[side]?.code ? birdTag(bird[side]) : id || '');   // 同じ名前の親が居ても、どちらか分かるように
    };
    return BirdDB.withSnapshot(() => birds.map(bird => {   // 1羽ごとに保存データを読み直さない
        const id = escapeHtml(bird.id), name = escapeHtml(bird.name || bird.code || '');
        const sire = escapeHtml(parentName(bird, 'sire')), dam = escapeHtml(parentName(bird, 'dam'));
        return `
        <div class="bird-card" data-id="${id}">
            <div class="bird-card-header">
                <span class="bird-name">${name}</span>
                <span class="bird-code">${escapeHtml(bird.code)}</span>
                <span class="sex-badge sex-${escapeHtml(bird.sex)}">${GenoData.sexMark(bird.sex) || NONE.unknown}</span>
                ${BirdDB.isAway(bird) ? `<span>${escapeHtml(uiText('status_' + bird.status))}</span>` : ''}
            </div>
            <div class="bird-phenotype">${escapeHtml(getPhenotypeDisplay(bird))}</div>
            ${BirdDB.clashes(bird) ? `<p class="caution">${MARKS.caution} ${escapeHtml(uiText('note_clashing', { birds: birdTag(bird) }))}</p>` : ''}
            <div class="bird-meta">
                ${bird.lineage ? `<span>${escapeHtml(bird.lineage)}</span>` : ''}
                ${bird.birthDate ? `<span>${escapeHtml(bird.birthDate)}</span>` : ''}
                ${sire ? `<span class="parent-info">${labelled(uiText('father'), sire)}</span>` : ''}
                ${dam ? `<span class="parent-info">${labelled(uiText('mother'), dam)}</span>` : ''}
            </div>
            <div class="bird-actions">
                <button type="button" class="btn btn-tiny" data-act="edit" aria-label="${labelled(name, uiText('edit'))}">✏️ ${uiText('edit')}</button>
                <button type="button" class="btn btn-tiny" data-act="pedigree" aria-label="${labelled(name, uiText('pedigree'))}">📜 ${uiText('pedigree')}</button>
                <button type="button" class="btn btn-tiny btn-danger" data-act="delete" aria-label="${labelled(name, uiText('delete'))}">🗑️ ${uiText('delete')}</button>
            </div>
        </div>`;
    }).join(''));
}

/** data-act の印 → 押したときにすること（渡すのは、いちばん近い data-id）。下の段のファイルは印だけを書く。書いた印とこの表がちょうど同じかは、ssot-doors が確かめる */
const ACTS = { edit: editBird, pedigree: showPedigree, delete: deleteBird, tab: showTab, plan: openPlanInFamilyMap, record: id => { showTab('birddb'); editBird(id); } };
document.addEventListener('click', e => {
    const button = e.target.closest?.('[data-act]');
    if (!button) return;
    const id = button.closest('[data-id]')?.dataset.id;
    ACTS[button.dataset.act](id);
});

async function openBirdForm(birdId = null) {
    const screen = Latest.begin('birdForm', newBirdForm());
    let view = null;   // 欄に入れる遺伝子型の読み。まだなら聞いてから開く
    if (birdId) {
        if (!BirdDB.getBird(birdId)) { birdGone(); return; }
        for (let bird; !view;) {
            bird = BirdDB.getBird(birdId);
            if (!Latest.is('birdForm', screen)) return;
            if (!bird) { birdGone(); return; }   // 待つ間に、別のタブで消された
            view = BirdDB.knownView(bird);
            if (!view) try { await whileAsking(BirdDB.views([bird])); } catch (e) { Latest.failed('birdForm', screen, e); return; }
        }
        if (!Latest.is('birdForm', screen)) return;
    }
    Latest.begin('birdForm', newBirdForm(birdId));
    const modal = document.getElementById('birdModal');
    const title = document.getElementById('birdModalTitle');
    const form = document.getElementById('birdForm');
    
    if (!modal || !form) return;
    
    const born = document.getElementById('birdBirthDate'), limits = () => { const today = localDate(new Date()), had = BirdDB.getBird(birdId)?.birthDate; Object.assign(born, { min: BirdDB.OLDEST_BIRTH, max: had > today ? had : today }); };
    limits(); born.onfocus = born.oninput = limits;   // まだ来ていない日は選べない（記録の日付が先なら、そこまで: 日付の遅れた端末でも、ほかの欄を直して保存できるように）。開いたまま日をまたいでも、触れたときの今日まで
    updateParentSelectors();
    document.getElementById('phaseFields')?.replaceChildren();   // 前に開いた個体の相を残さない
    generateGenotypeFields();
    // 親と羽色を変えたら相の推定をやり直す
    Object.values(BIRD_PARENT).forEach(id => { const el = document.getElementById(id); if (el) el.onchange = () => { refreshPedigreeFields(); refreshPhaseFields(); if (Latest.now('birdForm').derived.size) showToast(uiText('derived_review', { items: listed([...Latest.now('birdForm').derived].map(l => locusLabel(l))) })); }; });
    
    if (birdId) {
        title.textContent = uiText('edit');
        const bird = BirdDB.getBird(birdId);
        if (bird) {
            BIRD_INPUTS.forEach(([k, id, show]) => { document.getElementById(id).value = show ? show(bird) : bird[k] || ''; });
            Latest.now('birdForm').derived = new Set(BirdDB.derivedLoci(bird));
            
            // 父・母: 血統欄にだけ書かれた親や、登録されていない親の ID も出す（以前は空欄になり、保存すると親が消えた）
            Object.entries(BIRD_PARENT).forEach(([side, id]) => {
                const el = document.getElementById(id), parent = bird.pedigree?.[side] || bird[side]?.id || '';
                if (parent && !hasOption(el, parent)) {   // 名前も持つ: 開いている間に別の窓で記録が無くなっても、名前の無い親にしない
                    const { name = '', code = '' } = bird[side] || {};
                    Latest.now('birdForm').names[parent] = { name, code };
                    el.add(new Option(birdTag({ name, code, id: parent }), parent));
                }
                el.value = parent;
            });
            
            // 欄は、記録の性別の選択肢で作り直してから値を入れる
            generateGenotypeFields();
            Latest.now('birdForm').sex = bird.sex;
            if (bird.genotype) {
                // 「不明」と記録した座位と、記録に書かれていない座位は空欄（野生型と確かめた記録に変えない）
                genotypeSelects().forEach(([locus, el]) => setGenotype(el, locus, view.recorded[locus] || ''));
                showDerivedMarks();
                Latest.now('birdForm').stored = bird.genotype;
                refreshPhaseFields();
            }
            // 羽色の欄: 入力した羽色なら表示し、遺伝子型から導いた羽色なら「遺伝子型から導く」
            const colourEl = document.getElementById('birdColor');
            const { derived } = view;   // 導けないなら、記録の羽色を出す
            if (colourEl) colourEl.value = (!derived && bird.observed?.baseColor) || '';
        }
    } else {
        title.textContent = uiText('register');
        form.reset();
        Latest.now('birdForm').sex = fieldValue('birdSex');
        generateGenotypeFields();   // 前に開いた個体の性別の選択肢を残さない
    }
    refreshPedigreeFields((birdId && BirdDB.getBird(birdId)?.pedigree) || BirdDB.createEmptyPedigree());
    
    Latest.now('birdForm').atOpen = JSON.stringify(formSaid());
    trackInput(modal);
    openModal(modal);
}

/** × ・キャンセル・Esc: 入力の途中なら、破棄してよいか聞いてから閉じる */
async function requestCloseBirdForm() {
    if (await confirmDiscard(document.getElementById('birdModal'))) closeBirdForm();
}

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

/** 登録画面で入力した血統（父・母の欄と、手で書いた祖父母・曾祖父母）。親の記録から出している欄（Latest.now('birdForm').fixed）は入力ではないので入れない */
function formPedigree() {
    const pedigree = BirdDB.createEmptyPedigree();
    BirdDB.withSnapshot(() => Object.keys(pedigree).forEach(k => {
        const el = document.getElementById(pedigreeField(k));
        const text = fieldValue(el?.id);
        if (Latest.now('birdForm').fixed.includes(k)) return;
        if (!el) { pedigree[k] = Latest.now('birdForm').pedigree[k] || null; return; }   // 欄の無い位置は、空にしたのではない
        if (GenoData.parents().includes(k)) pedigree[k] = text || null;
        // 触っていない欄は、記録のまま返す（手で書いた祖先を、あとから登録した同じ名前の別の個体に、黙ってつながない）
        else pedigree[k] = text === Latest.now('birdForm').texts[k] ? Latest.now('birdForm').pedigree[k] || null : ancestorFromEntry(text, k);
    }));
    return pedigree;
}


/**
 * 祖父母・曾祖父母の欄を、保存済みの血統（stored）か、いま選んでいる父・母に合わせて書き直す。
 * 登録済みの親の記録にある祖先は、その記録から出し、ここでは直せない（直すのは親の記録）
 */
function refreshPedigreeFields(stored) {
    const form = formPedigree();
    const base = stored ? { ...stored, sire: form.sire, dam: form.dam } : BirdDB.dropReplacedParent(form, Latest.now('birdForm').pedigree);
    const { pedigree: merged, fixed, recorded, renamed } = BirdDB.tryPedigree(Latest.now('birdForm').bird, base, stored || Latest.now('birdForm').recorded);
    renamed.forEach(x => { merged[x.field] = x.name; });   // この画面で名前を直した手書きの祖先は、書いた名前のまま持つ（下見の番号で引くと、保存してある前の名前に戻り、直しが消えた）
    Object.keys(merged).filter(k => !GenoData.parents().includes(k)).forEach(k => {
        const el = document.getElementById(pedigreeField(k));
        if (!el) return;
        const bird = merged[k] ? BirdDB.getBird(merged[k]) : null;
        const kept = !bird && merged[k] ? BirdDB.keptRef(merged[k]) : null;   // 登録から消した祖先は、内部の ID ではなく残っている名前で出す
        el.value = Latest.now('birdForm').texts[k] = bird ? birdTag(bird) : kept ? birdTag(kept) : merged[k] || '';
        el.readOnly = fixed.includes(k);
       
    });
    Latest.now('birdForm').pedigree = merged;
    Latest.now('birdForm').fixed = fixed;
    Latest.now('birdForm').recorded = recorded;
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
    if (!d) return;
    showTab('birddb');
    openBirdForm();
    document.getElementById('birdSex').value = d.sex;
    updateGenotypeOptions();
    genotypeSelects().forEach(([locus, el]) => {
        const v = d.genotype[locus] || '';
        setGenotype(el, locus, v);
        if (v) Latest.now('birdForm').derived.add(locus);
    });
    showDerivedMarks();
    const colourEl = document.getElementById('birdColor');
    if (colourEl) colourEl.value = d.colour || '';
    const parents = PARENT_SIDES.map(resultParent);
    GenoData.parents().forEach((side, i) => { const el = document.getElementById(BIRD_PARENT[side]), bird = parents[i]; if (bird && hasOption(el, bird.id)) el.value = bird.id; });
    refreshPedigreeFields();
    // 相: 父も母も、いま登録に居る個体なら、登録の記録から求める。手で入力した親・この登録に居ない親（共有された URL）の子は、記録からは分からないので、交配表から決まった並べ方を選んでおく
    Latest.now('birdForm').stored = parents.every(Boolean) ? {} : d.haplotypes;
    refreshPhaseFields();
}

function closeBirdForm() {
    closeModal(document.getElementById('birdModal'));
    Latest.now('birdForm').release?.();   // 保存の答えを待っている間に閉じた: 欄を解く（次に開いた個体の欄が、止まったままだった）
    newest('phases');
    Latest.begin('birdForm', newBirdForm());
    redrawBirds();   // 開いている間に変わった登録（別のタブなど）と、届いた読みを、選ぶ欄と結果に反映する
}

/** 直してほしい血統の欄を開き、そこへ動かす */
function goToPedigreeField(field) {
    const el = document.getElementById(field ? pedigreeField(field) : 'birdBirthDate');
    if (!el) return;
    if (el.closest('details')) el.closest('details').open = true;
    el.scrollIntoView({ block: 'center' });
    el.focus({ preventScroll: true });
}

function generateGenotypeFields() {
    const container = document.getElementById('genotypeFields');
    if (!container) return;

    const sex = fieldValue('birdSex');

    // 座位ごとの欄。「不明」が既定（入力しない座位を野生型として保存しない）
    genotypeFields(container, sex, locus => ({ id: `geno_${locus}`, onchange: () => { Latest.now('birdForm').derived.delete(locus); showDerivedMarks(); refreshPhaseFields(); } }));
    linkLabels(container);
    showDerivedMarks();
    refreshPhaseFields();
}

/** 登録画面の遺伝子型の欄 [座位, 欄] */
const genotypeSelects = () => GenoData.loci().map(locus => [locus, document.getElementById(`geno_${locus}`)]).filter(([, el]) => el);
function showDerivedMarks() {
    const known = formGenotype();
    genotypeSelects().forEach(([locus, el]) => {
        const on = Latest.now('birdForm').derived.has(locus) && known[locus], mark = el.parentElement.querySelector('.derived-mark');
        if (!on) mark?.remove();
        else if (!mark) el.insertAdjacentHTML('afterend', `<div class="derived-mark">👪 ${escapeHtml(uiText('derived_mark'))}</div>`);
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

/** 登録画面の、見た目と遺伝子型の欄 */
const formLooks = () => ({ sex: fieldValue('birdSex'), known: formGenotype(), unknown: formUnknownLoci(), colour: fieldValue('birdColor') });
/** 登録画面の、記録に効く欄の値。利用者が触ったかは、これだけで比べる（親子の記録は、別の窓でも替わる） */
const formSaid = () => ({ ...formLooks(), choices: { ...Latest.now('birdForm').chosen }, sire: fieldValue(BIRD_PARENT.sire), dam: fieldValue(BIRD_PARENT.dam) });

/** 登録画面の入力（BirdDB.recordsFromForm に渡す形）。相の推定に使う近い親子の記録（いま書いてある父母・祖先でつないだもの）を添える */
function formRequest(unseen = false, picks = {}) {
    const { sire, dam, ...said } = formSaid();
    return { ...said, stored: Latest.now('birdForm').stored, ...BirdDB.draftKin(Latest.now('birdForm').bird, said.sex, formPedigree(), Latest.now('birdForm').recorded, picks), ...(unseen ? { unseen } : {}) };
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
    let phases = null, failure = null;
    try { phases = (await BirdDB.recordsFromForm([formRequest()]))[0].phases; } catch (e) { failure = e; }
    if (!current()) return;   // 待つ間に、入力を変えた・別の個体を開いた: 前の答えは使わない
    if (!phases) {
        container.innerHTML = `<div class="form-group phase-failed"><span class="form-label">${uiText('phase')}</span>${failureBox(failure)}<button type="button" class="btn btn-small btn-outline" onclick="refreshPhaseFields()">🔄 ${uiText('btn_retry')}</button></div>`;
        return;
    }
    const focused = container.contains(document.activeElement) && (document.activeElement.dataset.group || 'retry');
    container.innerHTML = Object.entries(phases).map(([group, g]) => {
        const e = g.estimate;
        const note = e ? phaseEstimateText(e) : '';
        return `<div class="form-group">
            <label class="form-label">${escapeHtml(withNote(uiText('phase'), lociLabel(g.loci)))}</label>
            <select data-group="${group}" onchange="chooseFormPhase('${group}', this.value)">
                ${['', ...g.labels].map(l => `<option value="${escapeHtml(l)}"${l === (g.selected || '') ? ' selected' : ''}>${l ? escapeHtml(l) : uiText('unknown')}</option>`).join('')}
            </select>
            <div class="phase-estimate hint-small" data-group="${group}">${escapeHtml(note)}</div>
        </div>`;
    }).join('');
    linkLabels(container);
    if (focused && focused !== 'retry') container.querySelector(`select[data-group="${focused}"]`)?.focus();
    if (focused === 'retry') container.querySelector('select')?.focus();
}

/** 登録画面で相を選んだ。選びの持ち主は Latest.now('birdForm').chosen で、欄はそれで作り直す（前の問い合わせの答えで、選ぶ前の欄に戻さない） */
function chooseFormPhase(group, phase) { Latest.now('birdForm').chosen[group] = phase || null; refreshPhaseFields(); }

/** 性別を変えたとき: 座位の欄を作り直し、羽色と、新しい性別の選択肢にある遺伝子型は残す。無くなった値は知らせ、性別を戻せば戻す */
function updateGenotypeOptions() {
    const sex = fieldValue('birdSex'), before = formGenotype();
    generateGenotypeFields();
    const lost = carryBySex(Latest.now('birdForm').aside, Latest.now('birdForm').sex, sex, before, genotypeSelects());
    Latest.now('birdForm').sex = sex;
    showDerivedMarks();   // 値を戻してから
    if (lost) showToast(uiText('sex_loci_cleared', { loci: lost }));
    refreshPhaseFields();
}

function updateParentSelectors() {
    const birds = BirdDB.getAllBirds().filter(b => b.id !== Latest.now('birdForm').bird);   // 自分を自分の親には選べない
    const left = BirdDB.leftBirds().filter(b => b.name || b.code);   // 登録から消した個体も、祖先の欄では選べる
    const fit = (list, side) => list.filter(b => !BirdDB.wrongSex(b, side));
    
    Latest.now('birdForm').names = Object.fromEntries(birds.map(({ id, name = '', code = '' }) => [id, { name, code }]));
    Object.entries(BIRD_PARENT).forEach(([side, id]) => {
        const select = document.getElementById(id);
        if (select) fillOptions(select, fit(birds, side).map(b => [b.id, birdTag(b) + statusTag(b)]));
    });

    // 祖先の欄の候補
    [['ancestorMales', 'sire'], ['ancestorFemales', 'dam']].forEach(([id, side]) => {
        const el = document.getElementById(id);
        if (el) fillOptions(el, fit([...birds, ...left], side).map(b => [birdTag(b), '']));
    });

    const stats = BirdDB.getStats();
    const lineageList = document.getElementById('lineageList');
    if (lineageList) {
        fillOptions(lineageList, stats.lineages.map(l => [l, '']));
    }
}

/** 記録に書く親 {id, name, code}。登録に無い親は、いまの記録にある名前を残す */
function parentRef(id) {
    if (!id) return null;
    // 開いている間に別の窓で消された親は、開いたときの名前で書く（以前は、内部の番号が確認の文に出て、名前の無い親として残った）
    const { name = '', code = '' } = BirdDB.known(id) || Latest.now('birdForm').names[id] || {};
    return { id, name, code };
}

/** 消した親と同じ名前・コードの個体を、同じ鳥として子孫とつなぐかを聞く */
const sameBird = gone => customConfirm(uiText('relink_parent', { name: gone.name, n: gone.birds.length, names: namesOf(gone.birds) }));
/** 登録から消した個体のうち、この個体と同じ鳥だと利用者が答えたもの。当てはまるものを1羽ずつ聞く。無ければ null */
async function whichGone(bird) { for (const gone of BirdDB.goneBirds(bird)) if (await sameBird(gone)) return gone; return null; }

/** 登録の画面の、記録の欄と入力欄の対 [欄, 入力欄, 開いたときの値（個体から）, 保存する値（文字から）]。開くのも保存するのも、この表を回す（片方だけに足すと、開いて保存しただけで欄が消える）。親・祖先・羽色・遺伝子型は、それぞれの持ち主 */
const BIRD_INPUTS = [['name', 'birdName'], ['code', 'birdCode'], ['sex', 'birdSex'], ['birthDate', 'birdBirthDate'], ['lineage', 'birdLineage'], ['notes', 'birdNotes'],
    ['inbreedingGen', 'birdInbreedingGen', bird => bird.inbreedingGen || 0, text => BirdDB.readGenerations(text)], ['status', 'birdStatus', bird => (BirdDB.isAway(bird) ? bird.status : '')]];

/**
 * 祖先の欄に文字で書いた鳥が、どの鳥かを聞いて、答え（位置 → もうある記録の番号・同じ1羽の印・別の鳥）を返す。聞く相手は BirdDB.tryPedigree の ask。
 * 前に答えた文字は、聞き直さない（ほかの欄を直して保存し直しても）。screen: 登録画面の状態
 * 1回に答えるのは、もうある祖先と同じ名前の欄を1つ（ask.hands の先頭）。それが無くなってから、同じ文字の2か所（ask.twice）を全部。
 * 次の欄で聞く相手は、ここまでの答えを入れた下見（tryPedigree）が決め直す（先に「同じ鳥」と答えた祖先を、その真上・真下の欄で聞かない）
 */
async function sameBirdAnswers(screen, ask) {
    const kept = screen.answers || (screen.answers = { hands: {}, twice: {} }), picks = {}, apart = BirdDB.PICK_APART;
    for (const x of ask.hands.slice(0, 1)) {
        const key = JSON.stringify([x.field, x.text, x.kin.map(k => k.id)]);
        if (!(key in kept.hands)) {
            let pick = apart;
            for (const k of x.kin) {
                if (await customConfirm(uiText('ancestor_same', { role: BirdDB.positionName(x.field), text: x.text, name: k.tag, names: listed([...k.places.map(at => BirdDB.positionName(at)), namesOf(k.birds)].filter(Boolean)) }))) { pick = k.id; break; }
                if (!Latest.is('birdForm', screen)) return picks;
            }
            kept.hands[key] = pick;
        }
        picks[x.field] = kept.hands[key];
    }
    for (const g of ask.hands.length ? [] : ask.twice) {
        const open = g.fields, key = JSON.stringify([g.text, open]);
        if (!(key in kept.twice)) {
            kept.twice[key] = await customConfirm(uiText('ancestor_twice', { text: g.text, roles: listed(open.map(f => BirdDB.positionName(f))) }));
            if (!Latest.is('birdForm', screen)) return picks;
        }
        open.forEach(f => { picks[f] = kept.twice[key] ? BirdDB.PICK_NEW + open[0] : apart; });
    }
    return picks;
}

async function saveBird(event) {
    event.preventDefault();
    const screen = Latest.now('birdForm');
    
    const typed = Object.fromEntries(BIRD_INPUTS.map(([k, id, , read]) => [k, read ? read(fieldValue(id)) : writtenText(fieldValue(id))])), { name, sex, birthDate } = typed;

    if (!name) {
        showToast(uiText('enter_name_required'), 'error');
        document.getElementById('birdName').focus();
        return;
    }
    
    const [sireId, damId] = Object.values(BIRD_PARENT).map(fieldValue);

    // 親と祖先に、自分自身や自分の子孫を入れさせない
    const shown = screen.recorded, entered = formPedigree(), versionOf = id => BirdDB.versionOf(BirdDB.getBird(id)), stale = !!screen.bird && versionOf(screen.bird) !== screen.version, first = BirdDB.tryPedigree(screen.bird, entered, shown, stale);
    // 祖先の欄に文字で書いた鳥が、もう書いてある祖先と同じ名前・同じ画面の2か所に同じ名前: 同じ鳥かを聞く。答えなければ、別の鳥（文字から、同じ鳥と決めない）
    const picks = {}; let tried = first;
    for (let ask = first.ask; ask.hands.length || ask.twice.length;) {
        const last = !ask.hands.length; Object.assign(picks, await sameBirdAnswers(screen, ask));
        if (!Latest.is('birdForm', screen)) return;
        tried = BirdDB.tryPedigree(screen.bird, entered, shown, stale, picks); ask = tried.ask;
        if (last) break;
    }
    const { pedigree } = tried;
    // 輪になるかは、保存したらどうなるか（tryPedigree）だけで決める
    const loopIn = ({ loop }, id) => loop && { ...BirdDB.loopError(loop.id, id, loop.name), field: loop.field };   // 名前は、保存したつもりの記録のもの（この画面で直した名前）
    // 直す前からあった食い違いでは、名前だけを直す保存まで断らない（一覧に ⚠️ が出る）
    const stored = screen.bird && BirdDB.getBird(screen.bird), old = stored ? BirdDB.pedigreeProblems(screen.bird, stored.pedigree, stored.birthDate).map(x => x.key) : [];
    const wrong = loopIn(tried, screen.bird) || BirdDB.pedigreeProblems(screen.bird, pedigree, birthDate).find(x => !old.includes(x.key));
    if (wrong) {
        showToast(wrong.error, 'error');
        goToPedigreeField(wrong.field);
        return;
    }

    // 祖先の欄の文字が2羽以上に当てはまる: 黙って切り離さず、「名前 (コード)」で選び直せることを言う
    for (const [field, text] of Object.entries(pedigree)) {
        const written = fieldValue(pedigreeField(field)), many = text && !screen.fixed.includes(field) && written !== screen.texts[field] && written.trim() === text ? ancestorMatches(text, field) : [];
        if (many.length > 1 && !await customConfirm(uiText('ancestor_many', { role: BirdDB.positionName(field), text, names: namesOf(many), form: BirdDB.refForm() }))) { goToPedigreeField(field); return; }
    }

    // 書いた祖先が、登録済みの子の記録にある親と違う: 記録のほうを使うので、黙って捨てずに言う
    const unused = tried.unused.filter(x => x.kept), clash = tried.unused.filter(x => !x.kept), nameOf = id => { const bird = BirdDB.known(id); return bird ? birdTag(bird) : id; };
    if (unused.length && !await customConfirm(uiText('ancestor_recorded', { items: unused.map(x => labelled(BirdDB.positionName(x.field), `${x.name} → ${nameOf(x.kept)}`)).join('\n') }))) { goToPedigreeField(unused[0].field); return; }
    // 同じ祖先を2か所に書いて、その親が違う: どちらが正しいか分からないので、どちらも使わない
    if (clash.length && !await customConfirm(uiText('ancestor_clash', { items: clash.map(x => labelled(BirdDB.positionName(x.field), x.name)).join('\n') }))) { goToPedigreeField(clash[0].field); return; }
    // 手で書いた祖先の名前を直した。ほかの個体の祖先でもあれば、同じ1羽の名前の直しか、別の鳥かを聞く
    const others = x => BirdDB.withSnapshot(() => BirdDB.writersOf(x.id)).filter(b => b.id !== screen.bird), shared = tried.renamed.filter(x => x.places.length || others(x).length);
    const apart = shared.length > 0 && !await customConfirm(uiText('ancestor_rename', { items: shared.map(x => withNote(`${x.was} → ${x.name}`, listed([...x.places.map(k => BirdDB.positionName(k)), namesOf(others(x))].filter(Boolean)))).join('\n') }));

    if (typed.inbreedingGen === null) { document.getElementById('birdInbreedingGen').reportValidity(); return; }   // 読めない数を、0 と記録しない
    const birdData = {
        ...typed,
        fromParents: [...screen.derived].filter(l => formGenotype()[l]),
        // 親は ID と名前だけ持つ（登録に無くなったときの表示用）。記録を丸ごと写すと、世代を重ねるたびに祖先の写しが入れ子で増える
        sire: parentRef(sireId),
        dam: parentRef(damId),
        pedigree: entered, shown, apart, picks   // 書いたまま渡す（下見で付けた番号を渡すと、それを書いた文字と読んでしまう）
    };

    // 記録（座位・羽色・相）はサーバー（genetics.php の BirdForm）が作る。「不明」の座位があれば羽色が要る
    const button = event.submitter;
    if (screen.release) return;
    const held = job => answered(holdForm(screen, document.getElementById('birdForm'), button, job)), asked = BirdDB.recordsFromForm([formRequest(false, picks)]);   // 送る値は、欄を止める前に読む
    let record, conflicts = [], checked;   // checked: 親子の照合をした登録の版
    const check = async () => { checked = BirdDB.stamp(); return recordConflicts({ ...birdData, pedigree, genotype: record.genotype, observed: record.observed, id: screen.bird }); };
    const agreeConflicts = async () => !conflicts.length || customConfirm(uiText('save_conflict', { items: conflicts.join('\n') }));
    try { await held(async () => {
        [record] = await answered(asked);
        if (!Latest.is('birdForm', screen)) return;   // 待つ間に「破棄」と答えた
        // 選べる羽色が無い組み合わせ: 「不明」の座位の変異が見た目に出ていないかを聞いてから登録する
        if (record.combination && !(stored && JSON.stringify(formSaid()) === screen.atOpen) && await customConfirm(uiText('reg_combination', { name: localName(record.name) || '' })) && Latest.is('birdForm', screen)) [record] = await BirdDB.recordsFromForm([formRequest(true, picks)]);
        // 親子の記録が遺伝として成り立つか。親・羽色・遺伝子型・性別のどれも変えない保存では聞かない
        if (!record.error) conflicts = await check();
    }); }
    catch (e) { Latest.failed('birdForm', screen, e); return; }
    if (!Latest.is('birdForm', screen)) return;   // 待つ間に画面を閉じた・別の個体を開いた
    // 羽色も遺伝子型も分かっていない個体（名前だけを取り込んだもの）では、羽色・遺伝子型・親に触っていなければ、書いてあるまま残す（メモを足すだけの保存を断らない）
    if (record.error && stored && JSON.stringify(formSaid()) === screen.atOpen) record = { genotype: stored.genotype, observed: stored.observed };
    if (record.error) {
        showToast(recordRefusal(record), 'error');
        // 登録画面は長いので、直す欄（羽色）まで動かす
        const colourEl = document.getElementById('birdColor');
        if (colourEl) { colourEl.scrollIntoView({ block: 'center' }); colourEl.focus({ preventScroll: true }); }
        return;
    }
    Object.assign(birdData, { genotype: record.genotype, observed: record.observed });
    // 性別・羽色・遺伝子型の入力に触っていない: 書き方がそろうだけなので、個体に付いている独自の色の名前を残す
    if (stored?.phenotype && Object.entries(formLooks()).every(([k, v]) => JSON.stringify(v) === JSON.stringify(JSON.parse(screen.atOpen)[k]))) birdData.phenotype = stored.phenotype;
    if (!await agreeConflicts()) return;
    // 選んである親が、開いている間に別の窓で登録から消された
    const told = new Set(), lostParents = () => [birdData.sire, birdData.dam].filter(p => p?.id && !told.has(p.id) && !BirdDB.getBird(p.id) && ![stored?.sire?.id, stored?.dam?.id].includes(p.id));
    const agreeLost = async lost => { lost.forEach(p => told.add(p.id)); return !lost.length || customConfirm(uiText('parent_gone', { names: listed(lost.map(birdTag)) })); };
    if (!await agreeLost(lostParents())) return;

    // 保存できなかったら（ブラウザの保存の上限など）、画面を閉じずに入力を残す。理由は BirdDB.save が知らせる
    let editing = screen.bird, agreed = screen.version, twinSeen = null;   // twinSeen: 同じ名前・コードの個体として、もう聞いた相手。agreed: 上書きしてよいと分かっている、記録の版
    if (editing) {
        const now = BirdDB.getBird(editing);
        if (now && BirdDB.versionOf(now) !== agreed) agreed = BirdDB.versionOf(now);
        // 編集を始めたあとに、別のタブで消された・直された: 黙って捨てず、上書きもせず、聞く
        if (!now) { if (!await customConfirm(uiText('edit_gone'))) return; birdData.relink = editing; birdData.whole = true; editing = null; }   // 同じ個体なので、同じ番号で戻す
        else if (BirdDB.versionOf(now) !== screen.version && !await customConfirm(uiText('edit_conflict'))) return;
        else if (now.sex !== sex && GenoData.isSexed(sex)) {
            // 新しい性別と合わない欄に居る子（不明 → メスで、父の欄に居るときも）。不明にするときは、子の記録は変わらないので聞かない
            const side = GenoData.sideOf(GenoData.otherSex(sex)), young = BirdDB.getOffspring(now.id).filter(b => b.pedigree[side] === now.id);
            if (young.length && !await customConfirm(uiText('parent_sex', { n: young.length, names: namesOf(young) }))) return;
        }
    }
    if (!editing && !birdData.relink) {
        // 消した親と同じ名前・コード: 同じ鳥なら、子孫の記録とのつながりを戻す（別の番号で登録すると、親子の組が「血縁なし」になる）
        const gone = await whichGone({ ...birdData, pedigree });
        if (gone) birdData.relink = gone.id;
        else {
            const twin = BirdDB.twinOf({ name, code: birdData.code, sex }); twinSeen = twin?.id || null;
            if (twin && !await customConfirm(uiText('same_name', { name: birdTag(twin) }))) return;
        }
    }
    if (editing && birdData.code && birdData.code !== stored?.code) {
        const twin = BirdDB.twinOf({ id: editing, code: birdData.code, sex });
        if (twin && !await customConfirm(uiText('same_code', { code: birdData.code, name: birdTag(twin) }))) return;
    }
    // 手で書いた祖先に、この個体と同じ名前・コードがある: 同じ鳥なら、血縁をつなぐ
    // 性別が分かったときにも聞く（性別が不明のあいだは、父の欄か母の欄かが決まらないので聞けない）
    const renamed = !editing || name !== stored?.name || birdData.code !== stored?.code || sex !== stored?.sex, links = [];
    const back = editing && renamed ? await whichGone({ ...birdData, pedigree, id: editing }) : null;
    if (back) links.push({ id: back.id });
    for (const written of renamed ? BirdDB.handwrittenAncestors({ ...birdData, pedigree, id: editing }) : []) {   // コードの違う同じ名前が2羽以上なら、1羽ずつ聞く。つなぐのは1羽
        if (await customConfirm(uiText('link_ancestor', { text: written.text, n: written.birds.length, names: namesOf(written.birds) }))) { links.push(written); break; }
    }
    if (links.length) birdData.links = links;
    // 聞いている間にも、別の窓は動く: 親が消えた・この個体が直された・控えから戻されたなら、保存の直前にもう一度聞く（以前は、別の窓の直しを黙って上書きした）
    for (let again = true; again && Latest.is('birdForm', screen);) {
        again = false;
        if (birdData.relink && BirdDB.getBird(birdData.relink)) { editing = birdData.relink; delete birdData.relink; agreed = null; }   // もう戻っている: 2羽にせず、その記録を直す
        const lost = lostParents(), now = editing && BirdDB.getBird(editing);
        if (lost.length) { if (!await agreeLost(lost)) return; again = true; }
        else if (now && BirdDB.versionOf(now) !== agreed) { agreed = BirdDB.versionOf(now); if (!await customConfirm(uiText('edit_conflict'))) return; again = true; }
        else if (!editing && !birdData.relink && (BirdDB.twinOf({ name, code: birdData.code, sex })?.id || null) !== twinSeen && BirdDB.twinOf({ name, code: birdData.code, sex })) {   // 聞いている間に、同じ名前・コードの個体が登録された（つなぐと答えた祖先を、先につないだ個体も）
            const twin = BirdDB.twinOf({ name, code: birdData.code, sex }); twinSeen = twin.id;
            if (!await customConfirm(uiText('same_name', { name: birdTag(twin) }))) return;
            again = true;
        }
        else if (checked !== undefined && checked !== BirdDB.stamp()) {
            const before = conflicts.join('\n');
            try { conflicts = await held(check); } catch (e) { Latest.failed('birdForm', screen, e); return; }
            if (!Latest.is('birdForm', screen)) return;
            if (conflicts.join('\n') !== before && !await agreeConflicts()) return;
            again = true;
        }
    }
    if (!Latest.is('birdForm', screen)) return;
    // 聞いている間に、別の窓で血統が変わって輪になった・この個体が消された
    birdData.force = !!editing && agreed !== screen.version;   // 開いたあとに別の窓で直された記録を、上書きしてよいと答えた
    const late = loopIn(BirdDB.tryPedigree(editing, entered, shown, birdData.force, picks), editing);
    if (late) { showToast(late.error, 'error'); goToPedigreeField(late.field); return; }
    if (editing && !BirdDB.getBird(editing)) { showToast(uiText('bird_not_found'), 'error'); return; }
    const was = editing && BirdDB.getBird(editing), saved = editing ? BirdDB.updateBird(editing, birdData) : BirdDB.addBird(birdData);
    if (!saved) return;
    clearErrors();
    showToast(uiText(editing ? 'updated' : 'registered'), 'success');
    // 親の記録を直した: その記録から導いた値を持つ子を、見直す個体として言う（子の値は、黙って替えない）
    if (was) derivedFrom([[was, saved]]).then(review => { if (review.length) showToast(uiText('derived_review', { items: shortList(review, GenoData.data().joins.any) }), 'info'); });

    closeBirdForm();
}

/**
 * 直した親（[直す前, 直したあと] の並び）の子のうち、変わった座位の値を親の記録から導いてあるもの。「名前 (座位, …)」の並び。
 * 記録に書かれた遺伝子型は、BirdRecord::view の読み（recorded）で比べる（座位の欄とハプロタイプのどちらに書かれていても同じ）。
 * 読みを聞けなければ、変わっていないとは言えないので、導いた座位をすべて挙げる
 */
async function derivedFrom(edits) {
    const told = b => BirdDB.derivedLoci(b);
    const pairs = edits.map(([was, now]) => [was, now, BirdDB.getOffspring(now.id).filter(b => told(b).length)]).filter(([, , young]) => young.length);
    let views = null;
    try { views = await BirdDB.views(pairs.flatMap(([was, now]) => [was, now])); } catch (e) { console.warn('derivedFrom:', e.message); }
    return pairs.flatMap(([was, now, young], i) => {
        const all = !views || was.observed?.baseColor !== now.observed?.baseColor || was.sex !== now.sex, moved = l => views[2 * i].recorded[l] !== views[2 * i + 1].recorded[l];
        return young.map(b => [b, told(b).filter(l => all || moved(l))]).filter(([, loci]) => loci.length).map(([b, loci]) => withNote(birdTag(b), listed(loci.map(l => locusLabel(l)))));
    });
}

/**
 * これから保存する個体と、その親・子の組で、遺伝として成り立たないもの（判定は genetics.php）。文の一覧。
 * 親・子の片方しか登録に無ければ、もう一方は「何も分からない個体」として聞く
 */
async function recordConflicts(bird) {
    const before = bird.id && BirdDB.getBird(bird.id), key = b => JSON.stringify([BirdDB.viewKey(b), b.sire?.id || null, b.dam?.id || null]);
    return before && key(before) === key(bird) ? [] : trioConflicts(triosOf(bird));
}

/** 個体 bird が子か親である、[子, 父, 母] の組（個体は BirdDB.mapBird の形。登録から消した親・手で書いた親も、残してある記録で見る）。bird は、これから保存する内容で見る */
function triosOf(bird) {
    const at = id => (id && id === bird.id ? bird : id ? BirdDB.recordOf(id) : null), put = b => b && BirdDB.mapBird(b);
    return [bird, ...(bird.id ? BirdDB.getOffspring(bird.id) : [])].map(c => [c, at(c.sire?.id || c.pedigree?.sire), at(c.dam?.id || c.pedigree?.dam)].map(put)).filter(([, s, d]) => s || d);
}

/** [子, 父, 母] の組のうち、遺伝として成り立たないもの。文の一覧（同じ子の組は1度だけ聞く。登録済みのきょうだいも合わせて見る） */
async function trioConflicts(all) {
    const trios = [...new Map(all.map(x => [x[0].id || '', x])).values()], asked = new Set(trios.map(([c]) => c.id));
    const others = BirdDB.withSnapshot(() => trios.filter(([, s, d]) => s?.id && d?.id).flatMap(([, s, d]) => BirdDB.childrenOf(s.id, d.id).filter(b => !asked.has(b.id)).map(b => [BirdDB.mapBird(b), s, d])));
    return (await familyConflicts(trios, others)).map(x => conflictText(x));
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
    const current = newest('submit'), young = () => { const all = BirdDB.descendantsOnRecord(id); return all.length ? '\n' + uiText('delete_parent', { n: all.length, names: namesOf(all) }) : ''; };
    let note = '';
    // 父母の相の証拠になっている子: 消すと、その分の証拠も消える
    const parents = [bird.pedigree?.sire, bird.pedigree?.dam].map(p => p && BirdDB.getBird(p)).filter(Boolean);
    try {
        const now = parents.map(p => BirdDB.phases(p)), after = [], told = x => JSON.stringify([x.genotype, x.phases]);
        await whileAsking(Promise.all([...now.map(x => x.wait), ...parents.map((p, i) => BirdDB.phasesWithout(id, p).then(x => { after[i] = x; }))]));
        const open = parents.filter((_, i) => told(now[i]) !== told(after[i]));
        if (open.length) note += '\n' + uiText('delete_evidence', { names: namesOf(open) });
    } catch (e) { note += '\n' + askFailure(e); }
    if (!current()) return;   // 待つ間に、別の画面へ移った
    for (let told = null; told !== young();) {   // 聞いている間に、別の窓で子が付いたら、もう一度聞く
        if (!BirdDB.getBird(id)) { birdGone(); return; }
        told = young();
        if (!await customConfirm(`${birdTag(bird)}${told}${note}\n${uiText('confirm_delete')}`)) return;
    }
    if (!BirdDB.getBird(id)) { birdGone(); return; }   // 聞いている間に、別のタブで消された
    if (!BirdDB.deleteBird(id)) return;
    showToast(uiText('deleted'), 'success');
}

// ========================================
// 血統書表示
// ========================================
// 開いている（開こうとしている）血統書は Latest の 'openPedigree': { bird: 個体の番号, stamp: プレビューを作ったときの登録の版 }

/** 画面で選んだ世代の数。プレビュー・印刷・HTML で同じ値を使う（以前は印刷と HTML だけ、いつも4世代だった） */
function pedigreeGenerations() {
    return Number(chosenRadio('pedigreeGen'));
}

/** 血統書に出す個体の読みをそろえる（表示・印刷・HTML のどれも、先にここを通る。祖先も、定義に無い組み合わせの羽色の名前は、サーバーが遺伝子型から作る）。聞けなければ、知らせて false */
async function pedigreeRead(birdId) {
    const bird = BirdDB.getBird(birdId), drawn = node => (node ? [...(node.bird ? [node.bird] : []), ...drawn(node.sire), ...drawn(node.dam)] : []);
    const unread = !bird ? [] : [bird, ...drawn(BirdDB.getAncestors(birdId, pedigreeGenerations())).filter(b => !b.observed?.baseColor)].filter(b => !BirdDB.knownView(b));
    if (!unread.length) return true;
    const mine = Latest.now('openPedigree');
    try { await whileAsking(BirdDB.views(unread)); return true; } catch (e) { Latest.failed('openPedigree', mine, e); return false; }   // 待つ間に別の画面へ移ったら、そこでは知らせない
}

async function showPedigree(birdId) {
    const mine = Latest.begin('openPedigree', { bird: birdId, stamp: null }), stamp = BirdDB.stamp();   // 版は、描き終えてから（聞けなかったら、前のプレビューは前の版のまま）
    const read = await pedigreeRead(birdId);
    if (!Latest.is('openPedigree', mine)) return;   // 待つ間に別の個体を開いた・閉じた
    if (!read) { if (!isOpen(document.getElementById('pedigreeModal'))) Latest.end('openPedigree'); return; }   // 開けなかった窓を、あとの描き直しで勝手に開かない
    const modal = document.getElementById('pedigreeModal');
    const preview = document.getElementById('pedigreePreview');
    
    if (!modal || !preview) return;
    
    const html = PedigreeGenerator.generateHTML(birdId, pedigreeGenerations());
    
    if (!html) { closePedigreeModal(); birdGone(); return; }
    preview.innerHTML = `<iframe srcdoc="${escapeHtml(html)}" title="${escapeHtml(uiText('pedigree_preview'))}"></iframe>`;
    mine.stamp = stamp;
    // 血統書の中を押したあとも、Esc で閉じる（キーの入力が枠の中へ行くので、中でも受ける）
    const frame = preview.firstElementChild;
    frame.onload = () => frame.contentDocument.addEventListener('keydown', e => { if (e.key === 'Escape') closePedigreeModal(); });
    
    openModal(modal);
}

function closePedigreeModal() {
    closeModal(document.getElementById('pedigreeModal'));
    Latest.end('openPedigree');
}

/** 血統書を開いている間に、別のタブでその個体が消された: 知らせて閉じる */
function pedigreeGone() {
    const open = Latest.now('openPedigree');
    if (!open || BirdDB.getBird(open.bird)) return false;
    closePedigreeModal(); birdGone();
    return true;
}

/** 開いている血統書を、読みをそろえてから make に渡す（印刷・HTML） */
async function withPedigree(make) {
    const open = Latest.now('openPedigree');
    if (!pedigreeGone() && open && await pedigreeRead(open.bird) && Latest.now('openPedigree')?.bird === open.bird && !pedigreeGone()) make(open.bird, pedigreeGenerations());
}
function printPedigree() { return withPedigree((bird, generations) => PedigreeGenerator.print(bird, generations, document.querySelector('#pedigreePreview iframe'))); }
function downloadPedigreeHTML() { return withPedigree((bird, generations) => PedigreeGenerator.downloadHTML(bird, generations)); }

// ========================================
// インポート/エクスポート
// ========================================

/** 登録の控えのファイルの名前（JSON・CSV）。どちらの登録かが分かるように */
const backupName = () => (BirdDB.isDemo() ? 'demo' : 'birds');

function exportBirdDB() {
    const no = BirdDB.exportLock(true), json = BirdDB.exportJSON(), noMaps = BirdDB.exportMapsLock();
    if (no) { showToast(uiText(no), 'error'); return; }
    if (saveJson(json, [backupName(), fileStamp()])) showToast(noMaps ? uiText('exported_no_maps', { reason: uiText(noMaps) }) : uiText('exported'), noMaps ? 'error' : 'success');
}

/** デモの個体を、最初の状態に戻す */
async function resetDemo() {
    if (!await customConfirm(uiText('demo_reset_confirm'))) return;
    await BirdDB.resetDemoData();   // 画面の作業の開き直しは、BirdDB の 'leave'・'enter' の知らせで
}

/** 取り込みの確認。待つ間に「戻る」で別の画面へ移っていたら、個体管理へ戻してから聞く（足した分はもう入っているので、黙ってやめない） */
function askInRegister(message) { if (!isOpen(document.getElementById(TABS.birddb.id))) showTab(TABS.birddb.id); return customConfirm(message); }

/** 個体の読み込み（JSON・CSV）。文字コードは UTF-8 で読めなければ、Excel が使う地域の文字コードで読む */
async function importBirdDB(input) {
    const file = input.files[0];
    if (!file) return;
    const isCSV = /\.csv$/i.test(file.name), reading = readFileText(file, text => (isCSV ? BirdDB.nameInCSV(text) : nameInJSON(text)));
    input.value = '';   // 読めなかったファイルを、同じ名前で直して選び直せるように
    const text = await reading;
    if (text === null) return;
    // デモの控えを自分の登録に、自分の登録の控えをデモに、黙って混ぜない（1羽ずつしか消せない）
    const copy = BirdDB.backupOf(text, isCSV);
    if ((copy.birds || copy.maps) && copy.mode && copy.mode !== BirdDB.getMode() && !await askInRegister(uiText(BirdDB.isDemo() ? 'import_into_demo' : 'import_demo', { n: copy.birds, m: copy.maps }))) return;
    const sameCodes = () => { const met = new Map(); BirdDB.getAllBirds().forEach(b => { const k = nameKey(b.code); if (!BirdDB.isUnknownName(b.code)) met.set(k, [...(met.get(k) || []), b.code]); }); return [...met.values()].filter(l => l.length > 1).map(l => l[0]); }, codesBefore = sameCodes(), before = new Map([...BirdDB.leftBirds(), ...BirdDB.getAllBirds()].map(b => [b.id, b])), touched = [];
    // 文字だけで書いた祖先が、同じ名前: 同じ鳥かを聞いてから読む（文字からは決めない。答えるまで、何も足していない。答え names を渡せば、もう聞かれない）
    let result, names;
    for (;;) {
        result = isCSV ? await whileAsking(BirdDB.importCSV(text)) : await whileAsking(BirdDB.importJSON(text, 'merge', {}, names));
        if (!result.ask) break;
        names = { ...names };
        for (const k of Object.keys(result.ask)) if (result.ask[k].length) names[k] = await askInRegister(uiText('import_names_' + k, { n: result.ask[k].length, names: shortList(result.ask[k]) }));
    }
    if (!result.success) { showToast(labelled(uiText('error'), result.error), 'error'); return; }
    // 登録済みの個体の中身がファイルと違う: ファイルの中身に替えるかを聞く（控えから戻せるように）
    const added = result.count;
    touched.push(...(result.touched || []));
    let left = result.existing || 0, failed = '';
    // 替えるのは、名前を見せて聞いた個体だけ。聞いている間に別の窓で直された個体は、もう一度聞く
    for (let ask = result; ask.changed;) {
        if (!await askInRegister(uiText('import_changed', { n: ask.changed, names: shortList(ask.changedNames) })
            + (ask.newer ? '\n' + uiText('import_newer', { n: ask.newer }) : ''))) break;
        const replaced = await whileAsking(BirdDB.importJSON(text, 'update', ask.versions, result.names));
        if (!replaced.success) { failed = labelled(uiText('error'), replaced.error); break; }   // 足した分は入っている。その知らせと一覧の更新は続ける
        left -= replaced.replaced;
        touched.push(...(replaced.touched || []));
        result.notes = [...result.notes, ...replaced.notes];
        if (replaced.replaced) showToast(uiText('import_replaced', { n: replaced.replaced }), 'success');
        ask = replaced;
    }
    const skipped = result.skipped || [];
    const notes = failed ? [failed] : [];
    const wrong = await reviewImported([...new Set(touched)], before, notes);
    if (left) notes.push(uiText('import_existing', { n: left }));
    if (result.repeated?.length) notes.push(uiText('import_repeated', { names: shortList(result.repeated) }));
    const doubled = sameCodes().filter(c => !codesBefore.includes(c));
    if (doubled.length) notes.push(uiText('import_same_code', { codes: shortList(doubled) }));
    if (result.sameIds?.length) notes.push(uiText('import_csv_same_id', { rows: shortList(result.sameIds) }));
    if (result.ignoredColumns?.length) notes.push(uiText('import_ignored_columns', { columns: shortList(result.ignoredColumns) }));
    notes.push(...importNotes(result.notes));
    const unused = result.notes.some(n => noteWeight(n.kind) === 'error') || ['sameIds', 'ignoredColumns'].some(k => result[k]?.length);
    if (skipped.length) notes.push(uiText('import_skipped', { n: skipped.length, rows: shortList(skipped) }));
    if (result.maps) notes.push(uiText('import_maps', { n: result.maps }));
    if (result.mapsUnread?.length) notes.push(uiText('import_maps_unread', { list: shortList(result.mapsUnread) }));
    if (result.mapsFailed) notes.push(uiText('import_maps_failed', { n: result.mapsFailed, reason: result.mapsReason }));
    showToast([uiText('imported_count', { n: added }), ...notes].join('\n'), failed || wrong || unused || skipped.length || result.mapsFailed || result.mapsUnread?.length || result.repeated?.length || doubled.length ? 'error' : notes.length ? 'info' : 'success');
}

/**
 * 読み込んだ個体（ids）も、登録画面の保存と同じことを確かめる: 手で書いた祖先・消した親と同じ名前ならつなぐかを聞き、遺伝として成り立たない親子と、
 * 直した親の記録から導いてある子を知らせる（notes に足す）。性別の合わない親・子より後に生まれた祖先も知らせる（登録画面なら断る）。どれかがあれば true
 */
async function reviewImported(ids, before, notes) {
    const birds = BirdDB.withSnapshot(() => ids.map(id => BirdDB.getBird(id)).filter(Boolean)), pairs = [], said = [], partner = new Map();   // partner: 個体の番号 → つなぐ相手の呼び名（聞く文に出す）
    const many = (text, names) => notes.push(uiText('import_ancestor_many', { text, names }));   // 当てはまる相手が2羽以上: どれかを黙って選ばない
    BirdDB.withSnapshot(() => birds.forEach(b => {
        const all = BirdDB.goneBirds(b), gone = all.length === 1 && all[0], hands = BirdDB.handwrittenAncestors(b), text = hands.length === 1 && hands[0];
        if (hands.length > 1) many(birdTag(b), listed(hands.map(x => x.text)));
        if (all.length > 1) many(b.name, listed(all.map(x => x.name)));
        if (gone) { pairs.push([b.id, { id: gone.id }]); partner.set(b.id, gone.name); said.push(b); }
        if (text) { pairs.push([b.id, text]); if (!gone) { partner.set(b.id, text.text); said.push(b); } }
    }));
    // ファイルの2羽以上が、同じ祖先に当てはまる: 先の1羽を黙って選ばない
    const claims = new Map();
    pairs.forEach(([id, link]) => (link.ids || [link.id]).forEach(k => claims.set(k, new Set([...(claims.get(k) || []), id]))));
    const doubtful = [...claims].filter(([, who]) => who.size > 1), clear = pairs.filter(([, link]) => (link.ids || [link.id]).every(k => claims.get(k).size === 1));
    doubtful.forEach(([k, who]) => many(birdTag(BirdDB.keptRef(k) || { name: k }), namesOf([...who].map(id => BirdDB.getBird(id)))));
    pairs.splice(0, pairs.length, ...clear);
    said.splice(0, said.length, ...said.filter(b => clear.some(([id]) => id === b.id)));
    if (pairs.length && await askInRegister(uiText('import_link', { n: said.length, names: listed(said.map(b => `${birdTag(b)} = ${partner.get(b.id)}`)) }))) BirdDB.linkAncestors(pairs);
    // 逆の向き: 読み込んだ個体の祖先の欄に手で書かれた名前が、前から登録してある個体か、登録から消した個体のもの（以前はこの向きを見ず、読み込む順番で近交係数が変わった）
    const added = new Set(ids), fits = new Map();   // 手で書いた祖先の番号 → 当てはまる登録の個体
    BirdDB.withSnapshot(() => {
        [...BirdDB.getAllBirds(), ...BirdDB.onceBirds()].filter(r => !added.has(r.id)).forEach(r => {
            const isNew = found => found.birds.some(b => added.has(b.id) || (BirdDB.keptRef(b.id) && !BirdDB.getBird(b.id) && !before.has(b.id)));   // ファイルの、登録していない祖先も
            const mine = BirdDB.handwrittenAncestors(r).filter(isNew);
            if (mine.length > 1) many(birdTag(r), listed(mine.map(x => x.text)));
            else mine.forEach(found => found.ids.forEach(id => fits.set(id, [...(fits.get(id) || []), { bird: r, text: BirdDB.keptRef(id).name || id, link: { ids: [id] } }])));
        });
    });
    const up = [...fits.values()].filter(list => list.length === 1).map(([x]) => x);
    if (up.length && await askInRegister(uiText('import_link_up', { names: namesOf([...new Set(up.map(x => x.bird))]) }))) BirdDB.linkAncestors(up.map(x => [x.bird.id, x.link]));
    [...fits.values()].filter(list => list.length > 1).forEach(list => notes.push(uiText('import_ancestor_many', { text: list[0].text, names: namesOf(list.map(x => x.bird)) })));
    let conflicts = [], unchecked = false;
    // 取り込みは済んでいるので、つながらなければ照合だけをやり直せるようにする（以前は「もう一度押して」と出て、押しても照合はされなかった）
    for (let checked = false; !checked;) {
        try { conflicts = await whileAsking(trioConflicts(BirdDB.withSnapshot(() => birds.flatMap(b => { const now = BirdDB.getBird(b.id); return now ? triosOf(now) : []; })))); checked = true; }
        catch (e) { console.warn('reviewImported:', e); if (!canRetry(e) || !await askInRegister(uiText('import_check_retry'))) { notes.push(uiText('import_unchecked')); unchecked = true; break; } }
    }
    if (conflicts.length) notes.push(uiText('import_conflicts', { n: conflicts.length, items: shortList(conflicts, GenoData.data().joins.any) }));
    const odd = BirdDB.withSnapshot(() => ids.map(id => BirdDB.getBird(id)).filter(Boolean).flatMap(b => BirdDB.pedigreeProblems(b.id, b.pedigree, b.birthDate).map(x => labelled(birdTag(b), x.error))));
    if (odd.length) notes.push(uiText('import_odd', { items: shortList(odd, GenoData.data().joins.any) }));
    const review = await derivedFrom(birds.filter(b => before.has(b.id)).map(b => [before.get(b.id), b]));
    if (review.length) notes.push(uiText('derived_review', { items: shortList(review, GenoData.data().joins.any) }));
    return unchecked || odd.length > 0 || conflicts.length > 0;
}

/** CSV の本文。どの欄の引用符も二重にする（以前はメモの欄だけで、名前に " があると列がずれて読み戻せなかった） */
function csvFile(headers, rows) {
    const text = [headers, ...rows].map(row => row.map(cell => `"${csvGuard(cell).replace(/"/g, '""')}"`).join(',')).join('\n');
    return new Blob(['\uFEFF' + text], { type: 'text/csv;charset=utf-8' });   // 先頭の印: 表計算ソフトが UTF-8 と読む
}

function exportBirdsCSV() {
    const no = BirdDB.exportLock(), birds = BirdDB.getAllBirds();
    if (no) { showToast(uiText(no), 'error'); return; }
    
    const cells = { ...Object.fromEntries(Object.keys(CSV_WORDS.fields).map(k => [k, b => b[k] || ''])), sex: b => uiText(BirdDB.recordedSex(b)), colour: getPhenotypeDisplay };
    const headers = [CSV_WORDS.marks.id, ...Object.values(CSV_WORDS.fields).map(key => uiText(key)), CSV_WORDS.marks.mode], rows = birds.map(b => [b.id, ...Object.keys(CSV_WORDS.fields).map(k => cells[k](b)), BirdDB.getMode()]);   // mode: どちらの登録の控えか（読み込むときに確かめる）
    const blob = csvFile(headers, rows);
    if (!saveFile(blob, [backupName(), fileStamp()], 'csv')) return;
    // 一覧にある羽色の書かれていない個体は、表からは読み戻せない（importCSV が、その行を足さない）
    const unnamed = birds.filter(b => !b.observed?.baseColor).length;
    showToast([uiText('csv_exported'), uiText('csv_no_genotype', { fields: listed(Object.values(BirdDB.CSV_LACKS).flat().map(k => uiText(k))) }), ...(unnamed ? [uiText('csv_unnamed', { n: unnamed })] : [])].join('\n'));
}

/**
 * インポート用テンプレートファイルをダウンロード
 * @param {string} format - 'json' or 'csv'
 */
function downloadImportTemplate(format) {
    let saved = false;
    // 見本の個体。名前は、羽色の名前（いまの言語）と番号
    // ssot-data:begin テンプレート用サンプル個体の記録。表記は scripts/ssot-literal-check が正本と照合する
    const samples = [
        {
            id: 'sample-001',
            code: 'M001',
            sex: 'male',
            birthDate: '2022-01-15',
            lineage: 'A',
            observed: { baseColor: 'darkgreen' },
            genotype: { parblue: '++', ino: '++', dark: 'Dd', opaline: '++', cinnamon: '++', pied_rec: '++' }
        },
        {
            id: 'sample-002',
            code: 'F001',
            sex: 'female',
            birthDate: '2022-02-20',
            lineage: 'A',
            observed: { baseColor: 'aqua' },
            genotype: { parblue: 'aqaq', ino: '+W', dark: 'dd', opaline: '+W', cinnamon: '+W', pied_rec: '++' }
        },
        {
            id: 'sample-003',
            code: 'M002',
            sex: 'male',
            birthDate: '2024-03-10',
            lineage: 'B',
            observed: { baseColor: 'lutino' },
            genotype: { parblue: '++', ino: 'inoino', dark: 'dd', opaline: '++', cinnamon: '++', pied_rec: '++' }
        },
        {
            id: 'sample-004',
            code: 'F002',
            sex: 'female',
            birthDate: '2024-04-05',
            lineage: 'B',
            observed: { baseColor: 'opaline_green' },
            genotype: { parblue: '++', ino: '+W', dark: 'dd', opaline: 'opW', cinnamon: '+W', pied_rec: '++' }
        },
        {
            id: 'sample-005',
            code: 'M003',
            sex: 'male',
            birthDate: '2024-05-01',
            lineage: 'A',
            observed: { baseColor: 'darkgreen' },
            genotype: { parblue: '+aq', ino: '++', dark: 'Dd', opaline: '++', cinnamon: '++', pied_rec: '++' },
            sire: { id: 'sample-001' },
            dam: { id: 'sample-002' }
        }
    ];
    // ssot-data:end
    const sampleBirds = samples.map((b, n) => ({ ...b, name: `${keyToLabel(b.observed.baseColor)} ${n + 1}` }));

    if (format === 'json') {
        // JSON形式
        const data = {
            birds: sampleBirds.map(b => ({ ...b, genotype: GenoData.sampleGenotype(b.genotype) }))
        };
        const json = JSON.stringify(data, null, 2);
        saved = saveJson(json, ['import_template']);
    } else if (format === 'csv') {
        // 欄は、読み込みが読む見出し（CSV_WORDS.template）。羽色と濃さのほかは、記録の同じ名前の欄
        const cell = { colour: b => b.observed?.baseColor, darkness: b => GenoData.darknessOf(b.genotype) };
        const blob = csvFile(CSV_WORDS.template, sampleBirds.map(b => CSV_WORDS.template.map(k => CSV_WORDS.columns[k]).map(k => (cell[k] || (o => o[k]))(b) || '')));
        saved = saveFile(blob, ['import_template'], 'csv');
    }

    if (saved) showToast(uiText('exported'));
}

// ========================================
// DB連携セレクタ更新
// ========================================
/** 登録から選んだ親の番号の欄の名前 */
const idField = side => parentField(side, PARENT_RECORD.id), modeField = side => parentField(side, PARENT_MODE);
/** その欄は、どちらの親の番号か（番号の欄でなければ undefined） */
const sideOfId = name => PARENT_SIDES.find(side => idField(side) === name);

/** この窓のあいだだけの控えの読み書き（読めない・書けないときは、空・残さない） */
const readSession = key => { try { return readTable(Disk.read('session', key)); } catch (e) { return {}; } };
const writeSession = (key, value) => { try { Disk.write('session', key, JSON.stringify(value)); } catch (e) { console.warn('[App] draft not kept:', e.message); } };

/** 出ている結果の条件で、その側の親に選んである登録の番号。登録から選んだ親でなければ '' */
const askedParent = side => (PAGE_QUERY.get(modeField(side)) === PARENT_MODES.record && PAGE_QUERY.get(idField(side))) || '';

/** 登録した個体を選ぶ欄で、選んである個体 { モード: { 欄の id: 番号 } }（登録ごとに1つ）。欄は、いつもここから描く。最初は、入力の控えと、計算に使った個体 */
const askedRegister = PAGE_QUERY.get(PARENT_REGISTER) || BirdDB.getMode();   // 計算に使った親は、どちらの登録の個体か
const selectId = side => `${side}_db_select`;
const picks = Object.fromEntries(Object.keys(BirdDB.MODES).map(mode => [mode, { ...readSession(SAVED.FORMS).picks?.[mode] }]));
if (Object.keys(picks).includes(askedRegister)) PARENT_SIDES.filter(askedParent).forEach(side => { picks[askedRegister][selectId(side)] = askedParent(side); });
document.addEventListener('change', e => { if (e.target.matches?.('select[data-birds]')) pickBird(e.target.id, fieldValue(e.target.id)); }, true);   // どの処理が欄を読むより先に
/** 登録した個体を選ぶ欄で、個体を選ぶ。picks を書くのはここだけ（利用者が欄を替えたときも） */
function pickBird(id, bird) { picks[BirdDB.getMode()][id] = bird; writeSession(SAVED.FORMS, { ...readSession(SAVED.FORMS), picks }); document.getElementById(id).value = bird; }
/** 登録した個体を選ぶ欄。選んである個体が、いまの登録に居なければ空に見せる（選んだことは残す） */
function fillBirdSelect(id, side, label) {
    const el = document.getElementById(id);
    if (!el) return;
    const birds = BirdDB.getAllBirds().filter(b => GenoData.fitsSide(b, side)), chosen = picks[BirdDB.getMode()][id];
    fillOptions(el, birds.map(b => [b.id, label(b)]));
    el.value = birds.some(b => b.id === chosen) ? chosen : '';
}
/** 健康評価の父・母の欄 */
function refreshHealthSelectors() {
    const label = b => {
        const genotype = BirdDB.shortGenotype(b, refreshHealthSelectors);
        return birdLine(b, `${BirdDB.view(b)?.told ? ` (${genotype})` : ''}${b.lineage ? ` [${b.lineage}]` : ''}`);
    };
    Object.entries(HEALTH_PARENT).forEach(([side, id]) => fillBirdSelect(id, side, label));
}

/** 登録した個体を選ぶ欄をすべて新しくする（配合結果・健康評価）。登録が変わったら、前の登録で出した計画と健康評価の結果は消す */
let selectorsFor = null;   // 選ぶ欄と結果を合わせてある登録の版（BirdDB.stamp）
function refreshDBSelectors() {
    PARENT_SIDES.forEach(fillParentSelect);
    refreshHealthSelectors();
    const now = BirdDB.stamp(), drawn = selectorsFor;
    selectorsFor = now;
    updatePhaseUI();   // 父の欄が替わった・父の記録が直された
    if (drawn && drawn !== now) {
        if (Latest.now('shownPlan') && Latest.now('shownPlan').stamp !== now) dropPlan();
        if (Latest.now('shownHealth') && Latest.now('shownHealth').stamp !== now) endHealth();
        showCalcKinship();   // 血縁は祖先の記録でも変わる
        calcResult?.check();   // 配合結果: DB から選んだ親の記録が変わったとき（ほかの個体の登録では、親の相の証拠になる子などを除いて、結果は古くならない）
    }
}

// ========================================
// 健康評価（Health Guardian連携）
// ========================================
/** 健康評価の画面に出ている評価は Latest の 'shownHealth': { stamp: 評価したときの登録の版 }（1回の評価ごとに新しい物。出ていなければ無い）。待つ間に組や登録が変わって消えた・聞き直したかは、これが同じ物かで分かる */
function endHealth() { Latest.end('shownHealth'); document.getElementById('healthCheckResult').innerHTML = ''; }

async function checkPairingHealth() {
    const mine = Latest.begin('shownHealth', { stamp: BirdDB.stamp() }), show = html => { document.getElementById('healthCheckResult').innerHTML = html; };

    // 選べる個体が居ないときは、選べと言わずに、登録が要ることを伝える
    const lack = BirdDB.lack(BirdDB.getAllBirds());
    if (lack) {
        show(lackBox(lack));
        return;
    }
    
    const chosen = Object.values(HEALTH_PARENT).map(fieldValue), [sire, dam] = chosen.map(id => BirdDB.getBird(id));
    if (!sire || !dam) { show(noticeBox('caution', escapeHtml(uiText(chosen.every(Boolean) ? 'bird_not_found' : 'select_both_parents')))); return; }
    
    // 近交係数と健康の評価はサーバー（genetics.php）が計算する。待つ間に組や登録が変わったら、前の組の答えは出さない
    const current = () => Latest.is('shownHealth', mine) && mine.stamp === BirdDB.stamp();
    show(waitingBox(uiText('calculating')));
    let pair, evaluation, ic;
    try {
        pair = await PairJudge.ask(sire, dam);
        ({ health: evaluation, f: ic } = pair);
    } catch (e) {
        if (current()) show(failureBox(e));
        return;
    }
    if (!current()) return;
    
    // 父母の記録が無い個体は、血縁の無い始祖と仮定している。不明な親どうしは、別の個体と仮定している。調べ済みのように「安全」とは言わない
    const notes = PairJudge.notes(pair, sire, dam);
    const { unsure } = pair;
    // 確かめていない組を、安全の緑で出さない
    let html = `<p class="result-parents">${paired([sire, dam].map(b => escapeHtml(sexTag(b))))}</p>` + (unsure ? '' : `<div class="health-line">${evaluation.summary}</div>`);
    html += `<div class="health-line">${labelled(uiText('inbreeding_coefficient'), withSign(GenoData.percentF(ic)))}</div>`;
    html += `<div class="hint-small">${escapeHtml(uiText('notation_f'))}</div>`;
    html += PairJudge.notesHtml(notes, 'pair');
    const items = evaluation.items;
    html += PairJudge.lines(items, w => `<div class="rec-detail">${w.detail}<br>→ ${escapeHtml(w.action)}</div>`);
    if (!items.length && !unsure) html += `<div class="health-line pair-title">${evaluation.riskStyle.icon} ${uiText('low_health_risk')}</div>`;
    show(PairJudge.box(pair, html));
}

// ========================================
// 計算の3つの画面（配合結果・育成経路・遺伝子型推定）: 入力の控えと、結果との食い違い
// ========================================

// 配合結果の父（f）・母（m）
const calcMode = side => chosenRadio(modeField(side));
/** 登録から選んである親。選んでいなければ null */
const calcParent = side => (calcMode(side) === PARENT_MODES.record && BirdDB.getBird(fieldValue(selectId(side)))) || null;
/** 出ている結果の親。登録から選んだ親でなければ null。消した個体・いま見ていないほうの登録の個体は undefined（同じ番号でも、別の登録の個体は別の鳥） */
const resultParent = side => (askedParent(side) ? (askedRegister === BirdDB.getMode() && BirdDB.getBird(askedParent(side))) || undefined : null);

/**
 * 欄で選んである登録の親 [登録のモード, 番号]（無ければ、どちらも空: 登録を使わない計算は、登録を替えても同じ）。いまの登録で選んでいなければ、もう一方の登録で選んで待っている親（登録を替えただけでは、選んだことは替わらない）。
 * 送る値・入力の控え・結果との見比べは、これを使う
 */
function pickedParent(side) {
    const register = [BirdDB.getMode(), ...Object.keys(picks)].find(mode => picks[mode][selectId(side)]);
    return register ? [register, picks[register][selectId(side)]] : ['', ''];
}

function fillParentSelect(side) { fillBirdSelect(selectId(side), side, b => birdLine(b)); }

/** 親の入れ方ごとの、入力欄の囲み */
const inputsId = (side, mode) => `${side}_${mode}_inputs`;
function toggleInputMode(side) {
    const mode = calcMode(side);
    Object.values(PARENT_MODES).forEach(when => { document.getElementById(inputsId(side, when)).hidden = mode !== when; });
    if (mode === PARENT_MODES.record) fillParentSelect(side);
}

/**
 * 登録から選んだ親について、計算に送る値 { 欄の名前: 値 }。相の答えが届くまで、遺伝子型は null。出ている結果（URL の値）がいまの記録のものかも、これと見比べる。
 * 羽色は、色の定義に無い組み合わせの記録なら空（グリーンとみなさない）
 */
function sentOf(bird) {
    const genotype = bird && BirdDB.phases(bird).genotype;
    return { [PARENT_RECORD.genotype]: !bird ? '' : genotype && JSON.stringify(genotype), [PARENT_RECORD.look]: BirdDB.lookOf(bird || {}).baseColor };
}

/** 登録から選んだ父母の、並べ方の組の重みを聞く相手 [父, 母]。片方でも登録の個体でなければ無い */
const recordPair = birds => (birds.every(Boolean) ? birds : null);
/** その欄に送る値。組の重みが無い（2羽の並べ方が独立な）ら空、答えが届くまで null */
function pairOf(both) {
    const answer = both && BirdDB.phases(...both);
    return !both ? '' : !answer.genotype ? null : Object.keys(answer.pair).length ? JSON.stringify(answer.pair) : '';
}

/** 計算の前: DB から選ぶ親は、選んであることを確かめ、いまの記録を送る欄に入れる。入れられたら true */
function prepareFeasibility(form) {
    const current = newest('submit');   // 前に押した計算の待ちは、ここで終わる（1度の計算を2度送らない）。待つ間に「戻る」で別の画面へ移っても、送らない（欄・モード・言語は、待つ間は触れない）
    const chosen = PARENT_SIDES.filter(side => calcMode(side) === PARENT_MODES.record);
    for (const side of chosen) {
        if (calcParent(side)) continue;
        const select = document.getElementById(selectId(side)), sex = GenoData.sexAt(side);
        // その性別の登録が1羽も無ければ、選べと言わずに、登録が要ることを伝える
        const all = BirdDB.getAllBirds(), lack = !all.some(b => GenoData.fitsSide(b, side)) && BirdDB.lack(all);
        showToast(lack ? `${lack.error}\n${lack.suggestion}` : labelled(uiText('select_placeholder'), uiText(`registered_${sex}s`)), 'error');
        select.scrollIntoView({ block: 'center' });
        select.focus({ preventScroll: true });
        return false;
    }
    // 相の決まっていない親: 登録の親子の記録から求めた並べ方を聞き終えてから送る。聞けなければ送らない（並べ方を平均した答えを、記録から求めた答えのように出さない）
    // 遺伝子型を直接入力した父も、相を選ぶ父かを聞き終えてから送る（届く前は相の欄が止まっていて、選んだ相が送られない）
    const typed = calcMode(FATHER_PHASE.side) === PARENT_MODES.typed && typedFather();
    const both = recordPair(PARENT_SIDES.map(calcParent));
    if (chosen.some(side => !BirdDB.phases(calcParent(side)).genotype) || pairOf(both) === null || (typed && !BirdDB.knownView(typed))) {
        whileAsking(Promise.all([...chosen.map(side => BirdDB.phases(calcParent(side)).wait), both && BirdDB.phases(...both).wait, typed && BirdDB.views([typed])]))
            .then(() => { updatePhaseUI(); if (current()) form.requestSubmit(); }, e => { if (current()) showToast(askFailure(e), 'error'); });
        return false;
    }
    PARENT_SIDES.forEach(side => Object.entries(sentOf(calcParent(side))).forEach(([k, v]) => { form.elements[parentField(side, k)].value = v; }));
    form.elements[PAIR_PHASE].value = pairOf(both);
    form.elements[PARENT_REGISTER].value = chosen.length ? pickedParent(chosen[0])[0] : '';
    return true;
}

/**
 * 父の Z 染色体の相（cis / trans）の選択欄を出すかどうか。
 * 相を決めるのは計算エンジン（genetics.php）で、ここは「相が分からない入力か」を見て欄を出すだけ:
 * - DB から選んだ個体: 自分の記録にも親子の記録にも、Z の並べ方が決まっていないとき（BirdDB.phases）
 * - 遺伝子型を直接入力: 伴性3座位のうち2つ以上がヘテロのとき
 * 欄で「不明」のままなら、エンジンは並べ方を平均し、結果の「前提」にそう表示する。
 *
 * 父ごとに選んだ相の、ただ1つの置き場所 { 父の目印: { phase: 相, loci: 選んだときの、その父の Z の座位 } }。ラジオは、いつもここから描く。
 * 入力の控え（FORMS）には、この表のまま残す。相だけを残すと、読み直したとき、別の父・座位を直したあとの父に付く
 */
const fatherPhases = readSession(SAVED.FORMS).fatherPhases || {};
const fatherInputs = `#${inputsId(FATHER_PHASE.side, PARENT_MODES.typed)}`;
const fatherLoci = () => Object.entries(fieldValues(FATHER_PHASE.loci.map(l => [l, document.querySelector(`${fatherInputs} select[name="${parentField(FATHER_PHASE.side, l)}"]`)])));
/** 相を選ぶ相手の目印: 登録から選んだ父は [登録, 番号]、直接入力は Z の座位の遺伝子型。選ぶ相手が居なければ空 */
const fatherKey = () => (calcMode(FATHER_PHASE.side) === PARENT_MODES.typed ? JSON.stringify(fatherLoci()) : calcMode(FATHER_PHASE.side) === PARENT_MODES.record ? pickedParent(FATHER_PHASE.side).join('/') : '');
/** 選んだ相が、どの座位の並べ方のことか。いつも、計算に送る遺伝子型（親子の記録で補ったもの）から作る。登録の記録から作ると、結果の条件（URL）から作ったものと食い違う */
const zLoci = genotype => JSON.stringify(FATHER_PHASE.loci.map(l => genotype[l] ?? null));
/** いまの父に選んだ相の記録。選んだあとに父の Z の座位が変わっていれば、無い（メモの編集では変わらない）。送る遺伝子型が届くまでは、選んだときのまま（届くまで計算へは送らない） */
function chosenPhase() {
    const kept = fatherPhases[fatherKey()], bird = calcParent(FATHER_PHASE.side);
    const genotype = kept && bird && BirdDB.phases(bird).genotype;
    return !genotype || kept.loci === zLoci(genotype) ? kept : undefined;
}
/** いまの父に選んである相。送る値・控え・結果との見比べは、欄ではなくここから取る（答えを待つ間の欄は止まっていて、値が読めない） */
const fatherPhase = () => { const phase = chosenPhase()?.phase; return FATHER_PHASE.choices.includes(phase) ? phase : FATHER_PHASE.none; };
function setFatherPhase(phase) {
    const bird = calcParent(FATHER_PHASE.side);
    fatherPhases[fatherKey()] = { phase, loci: zLoci((bird && BirdDB.phases(bird).genotype) || {}) };   // 選ぶ欄は、送る遺伝子型が届いてから出る
    updatePhaseUI();
}
/** 出ている結果の条件の相を、計算に使った父（登録と番号）と、そのときの座位で入れる。欄に入力した父は、欄が URL の値のまま */
function takeAskedPhase() {
    const side = FATHER_PHASE.side, id = askedParent(side), phase = PAGE_QUERY.get(FATHER_PHASE.field);
    if (!id) { setFatherPhase(phase); return; }
    fatherPhases[[askedRegister, id].join('/')] = { phase, loci: zLoci(readTable(PAGE_QUERY.get(parentField(side, PARENT_RECORD.genotype)))) };
    updatePhaseUI();
}
/** 遺伝子型を直接入力した父の記録 */
const typedFather = () => ({ sex: FATHER_PHASE.sex, genotype: GenoData.sampleGenotype(Object.fromEntries(fatherLoci())) });
/** 親子の記録から求めた並べ方（BirdDB.phases の wait）が届いたら、父の相の欄と、出ている結果の「古い」の印を見直す。届かなければ、つながるまで自分で繰り返す */
function whenPhased(wait) {
    const look = () => { retryLater('phases'); updatePhaseUI(); calcResult?.check(); };
    wait.then(look, e => { console.warn('[App] phases not read:', e.message); retryLater('phases', e, look); });
}
function updatePhaseUI() {
    const phaseUI = document.getElementById('fatherPhaseUI');
    if (!phaseUI) return;
    const bird = calcParent(FATHER_PHASE.side);
    let open = false;   // 並べ方の決まっていない父か
    if (bird) {
        // 記録から並べ方が1つに決まった父は、選ぶ欄を出さない（親子の記録から求めた並べ方が届いてから見る）
        const { genotype, phases, wait } = BirdDB.phases(bird);
        if (genotype) open = phases[FATHER_PHASE.group] === false;
        else whenPhased(wait);
    } else if (calcMode(FATHER_PHASE.side) === PARENT_MODES.typed) {
        open = !!BirdDB.view(typedFather(), updatePhaseUI)?.phaseOpen.includes(FATHER_PHASE.group);
    }
    phaseUI.hidden = !open;
    document.querySelectorAll(`input[name="${FATHER_PHASE.field}"]`).forEach(r => { r.checked = r.value === fatherPhase(); r.disabled = !open; });   // 出ていない欄の値は送らない
}
// 相の欄は、同じ操作で控えを書く form の処理より先に入れる・直す
document.addEventListener('change', e => {
    if (e.target.name === FATHER_PHASE.field) setFatherPhase(e.target.value);
    else if (e.target.closest?.(fatherInputs) || [modeField(FATHER_PHASE.side), idField(FATHER_PHASE.side)].includes(e.target.name)) updatePhaseUI();
}, true);

/**
 * 全件CSV出力（確率フィルタリングなし）
 * 表示中の計算と同じ条件で計算し、CSVをダウンロード
 */
async function downloadFullCSV(button) {
    // 画面に出ている結果と同じ条件（URL）で書き出す。計算のあとに欄を変えても、結果と CSV が食い違わない
    const params = new URLSearchParams(PAGE_QUERY);
    params.set('action', 'calculate_csv');
    params.set('lang', LANG);   // この窓の言語（URL に書いていない窓で、別の窓が替えた言語になっていた）

    // CSVダウンロードURL生成
    const url = 'index.php?' + params.toString();

    // 受け取ってから保存する（リンクを押すだけだと、つながらないときに何も出ない）
    try {
        const file = await holdForm({}, null, button, () => fetchApp(url, {}, async (response, body) => {   // 待つ間に押しても、同じファイルを何度も作らない
            if (response.ok && /csv/.test(response.headers.get('Content-Type') || '')) return body;
            // 計算が打ち切られたときは、CSV の代わりに理由のページが返り、符号は応答ヘッダーにある。ほかの断りは、理由の符号だけの答え
            const text = await body.text();
            throw refusal(response, response.headers.get('X-Refused') || (/^\w+$/.test(text) ? text : ''));
        }));
        saveFile(file, ['breeding', document.getElementById('resultParents')?.textContent.replace(/\s+/g, ''), fileStamp()], 'csv');
    } catch (e) { showToast(askFailure(e), 'error'); }
}

/** 出ている計算の結果 { check: いまの入力・親の記録と合うかを見直す }。結果が無ければ null */
let calcResult = null;

/**
 * 出ている配合結果の親が、いまの記録と違うか: 計算に使った値（URL）と、いま送る値を見比べる。登録に居ない親は、見比べる記録が無い（結果は、URL の遺伝子型のもの）。
 * 相は親子の記録から求めるので、聞き終えたら、もう一度見る（つながらなければ、次に記録が変わったときに見る）
 */
function parentMoved(side) {
    const bird = resultParent(side);
    if (!bird) return bird === undefined && askedRegister !== BirdDB.getMode();   // もう一方の登録の親で計算した結果は、いまの登録の結果ではない
    if (!GenoData.fitsSide(bird, side)) return true;   // 性別を直した: もう、この側の親には選べない
    const sent = sentOf(bird);
    if (sent[PARENT_RECORD.genotype] === null) whenPhased(BirdDB.phases(bird).wait);
    return Object.entries(sent).some(([k, v]) => v !== null && v !== (PAGE_QUERY.get(parentField(side, k)) || ''));
}

/** 出ている配合結果の父母の、並べ方の組の重みが、いまの記録と違うか */
function pairMoved() {
    const both = recordPair(PARENT_SIDES.map(resultParent)), now = pairOf(both);
    if (now === null) whenPhased(BirdDB.phases(...both).wait);
    return !!both && now !== null && now !== (PAGE_QUERY.get(PAIR_PHASE) || '');
}

/** 羽色を選んだら、眼の色を出し直し、濃さ欄を戻す（配合結果・推定・家系図の入力）。
 *  ダーク因子は「羽色から読む」に戻すだけ: 数を入れると利用者の申告になり、「バイオレットかもしれない」読みと断りが消える */
function matchColour(select) {
    showEyes();
    const darkness = select.form.querySelector(`[data-darkness-of="${select.name}"]`);
    if (darkness && GenoData.colour(select.value)) darkness.value = GenoData.unsaid();
}

// どの画面の羽色の欄でも同じ。入力の控えを取る側（form の change）より先に、濃さ欄を戻す
document.addEventListener('change', e => { if (e.target.matches?.(`select[name$="${parentField('', INPUT_LOOK.colour)}"]`)) matchColour(e.target); }, true);

/** どれかを計算するとページが読み直される。ほかの画面の入力は控えから戻し、計算した画面は URL の値のまま（結果と食い違わせない）。言語を替えただけなら、計算した画面の直しかけも戻す（結果には「古い」の印が付く） */
function setupCalcForms() {
    const ran = PAGE_QUERY.get('action'), drafts = readSession(SAVED.FORMS);
    document.querySelectorAll('form input[name="action"]').forEach(action => {
        const form = action.form, key = action.value;
        // 相の欄は見ない: 父の記録の読みを待つ間は止まっていて、値が抜ける。控えには fatherPhases を、結果との見比べには fatherPhase() を使う
        const shown = name => { const el = form.elements[name]; return !(el.tagName ? el : el[0]).closest('[hidden]'); };   // 選んでいない入力元の欄は隠れている
        const entries = (used = () => true) => [...[...new FormData(form)].filter(([name]) => name !== FATHER_PHASE.field && form.elements[name].type !== 'hidden' && used(name)).map(([name, value]) => [name, sideOfId(name) ? pickedParent(sideOfId(name)).join('/') : value])];
        const keep = () => writeSession(SAVED.FORMS, { ...readSession(SAVED.FORMS), [key]: entries(),
            ...(key === 'calculate' ? { fatherPhases, picks } : {}) });   // 登録から選んだ親は、登録ごとに残す
        window.addEventListener('pageshow', e => { if (e.persisted) keep(); });   // 「戻る」でそのまま戻った画面: 控えも、見えている入力に合わせる
        const restore = () => {
            (Array.isArray(drafts[key]) ? drafts[key] : []).forEach(([name, value]) => {
                if (sideOfId(name)) return;   // 登録から選んだ親は picks が持ち、選択肢を作るとき（fillBirdSelect）に出る
                form.querySelectorAll(`[name="${name}"]`).forEach(el => {
                    if (el.type === 'hidden') return;
                    if (el.type === 'radio') el.checked = el.value === value;
                    else if (el.tagName !== 'SELECT' || hasOption(el, value)) el.value = value;
                });
            });
            if (key === 'calculate') { PARENT_SIDES.forEach(toggleInputMode); updatePhaseUI(); }
        };
        if (ran !== key) restore();
        if (ran === key && key === 'calculate') takeAskedPhase();
        const result = ran === key ? form.parentElement.querySelector('[id$="-result"]') : null;
        const asked = () => JSON.stringify([entries(shown), key === 'calculate' && fatherPhase()]), calculated = asked();
        if (result && readSession(SAVED.LANG).values) {   // 言語を替えて来た: 結果の条件を覚えたあとで、直しかけに戻す
            if (key === 'calculate') {
                Object.assign(fatherPhases, drafts.fatherPhases);
                Object.entries(picks).forEach(([mode, chosen]) => Object.assign(chosen, drafts.picks?.[mode]));
                redrawBirds();
            }
            restore();
        }
        if (ran === key) keep();   // 出ている結果の条件を、入力の控えにもする（「戻る」で開いた前の結果から別の計算をすると、後の結果の入力に替わった）
        if (result) calcResult = { check: () => {
            PARENT_SIDES.forEach(side => { const el = document.querySelector(`#resultParents [data-side="${side}"]`), bird = resultParent(side); if (el) el.textContent = bird ? birdTag(bird) + ' ' : ''; });   // 登録から選んだ親は、登録の名前も出す
            const stale = asked() !== calculated || (key === 'calculate' && (PARENT_SIDES.some(parentMoved) || pairMoved()));
            markStale(result, stale);
            result.querySelectorAll('.register-offspring').forEach(b => { b.disabled = stale; });   // 前の条件の子は登録させない
        } };
        const changed = () => {
            keep();
            if (result) calcResult.check();
        };
        form.addEventListener('change', () => { newest('submit'); changed(); });
        form.addEventListener('submit', changed);
        if (result) calcResult.check();
        form.addEventListener('submit', e => {
            // つながっていないように見えるとき（自分の機械で動かしていれば、回線が無くてもつながる）は、届くかを確かめてから送る。届かなければ送らない（ブラウザのエラーの画面に替わり、画面が消える）
            if (navigator.onLine === false && !form._reached) {
                e.preventDefault(); e.stopImmediatePropagation();
                const button = e.submitter, current = newest('submit');   // 待つ間に「戻る」で画面を移ったら、送らない
                whileAsking(fetchApp(location.pathname, { method: 'HEAD', cache: 'no-store' }, () => true)).then(() => { if (!current()) return; form._reached = true; form.requestSubmit(button); }, e => { if (current()) showToast(askFailure(e), 'error'); }).finally(() => { form._reached = false; });
                return;
            }
            if (e.defaultPrevented) return;   // 親を選んでいない
            // 送る値がいまの URL と同じだと、ブラウザは結果の位置へ動くだけで計算し直さない（「もう一度計算してください」に従っても、何も起きず、待つ覆いだけが残った）。見比べるのは URL そのもの（サーバーが読みそろえた PAGE_QUERY は、書き方が違うことがある）
            carryOnLeave(); holdUntilLeft();
            if (String(new URLSearchParams(new FormData(form))) === String(new URL(shownUrl).searchParams)) { e.preventDefault(); location.reload(); }
        });
    });
    showEyes();
    calcResult?.check();   // 開き直した結果が、もう古くなっているとき
    showCalcKinship();
}

/** 読めなかった保存データ: 元の中身を残したことを、1つにつき1度だけ知らせる（開いたときと、読んで初めて分かったとき） */
function warnBroken() {
    const fresh = BirdDB.takeBroken();
    const parts = fresh.reduce((n, x) => n + x.count, 0);
    if (fresh.length) showToast((parts ? uiText('records_broken', { n: parts }) + '\n' : '') + uiText('storage_broken', { key: listed(fresh.map(x => x.name)) }), 'error');
}

/** 配合結果: 登録した2羽の組なら、近い血縁・健康の規則に掛かる組だと、子の割合の上で知らせる（以前は、全兄弟でもふつうの結果に見えた） */
async function showCalcKinship([sire, dam] = PARENT_SIDES.map(resultParent)) {
    const current = newest('kinship');
    const place = document.getElementById('resultParents');   // 計算できなかった答えには無い
    if (!sire || !dam || !place) { document.getElementById('calcKinship')?.remove(); return; }
    let pair, failed;
    try { pair = await PairJudge.ask(sire, dam); } catch (e) { failed = e; }
    if (!current()) return;   // あとから聞いた分がある
    retryLater('kinship', failed, () => showCalcKinship());
    const was = document.getElementById('calcKinship'), box = document.createElement('div');
    box.id = 'calcKinship';
    if (!pair) { if (!was) place.after(box); return sayOnce(was || box, failureBox(failed, 'pair_unchecked')); }   // 黙っていると、注意の無い組に見える
    was?.remove();
    const notes = PairJudge.notes(pair, sire, dam).filter(n => n.id !== 'Clashing');   // 羽色と遺伝子型の食い違いは、結果の前提がもう言っている（片方の親だけ登録から選んだときも言う）
    if (!pair.health.items.length && !notes.length) return;
    const more = `${PairJudge.notesHtml(notes, 'calc')}
        <button type="button" class="btn btn-small btn-outline">${TABS.health.icon} ${escapeHtml(uiText('health_check'))}</button>`;
    box.setAttribute('role', 'status');
    box.innerHTML = PairJudge.brief(pair, more) || noticeBox('caution', escapeHtml(uiText('health_check')), more);
    box.querySelector('button').onclick = () => {
        showTab('health');
        pickBird(HEALTH_PARENT.sire, sire.id); pickBird(HEALTH_PARENT.dam, dam.id);
        checkPairingHealth();
    };
    place.after(box);
}

/** 言語の切り替えや、ほかの画面の計算で読み直しても、健康評価と繁殖計画の選択・結果を戻す（どちらも URL に無い） */
function carryOverLanguage() {
    const carry = readSession(SAVED.LANG);
    try { Disk.drop('session', SAVED.LANG); } catch (e) { return; }
    Object.entries(carry.values || {}).forEach(([id, value]) => { const el = document.getElementById(id); if (!el || (el.options && !hasOption(el, value))) return; el.value = value; });
    if (carry.health) checkPairingHealth();
    if (carry.values) filterBirds();
    // 計画を家系図で見ていたら、いまの言語で立て直して、家系図に戻す（どの画面を開くかは、URL の # だけが決める）。家系図の計画は、計画の画面の計画と別のことがある
    // 立て直している途中の計画は、引き継ぎの控えに残す（もう一度替えても、続きを引き継ぐ。ページを離れて途中で切れた計画も、答えは来ないので残す）。待つ間に画面を触っていたら、いましている作業に割り込まない: 控えを消す
    const { mapPlan, mapAt, infer } = carry, forget = () => { try { Disk.drop('session', SAVED.LANG); } catch (e) { console.warn('[App] carry not dropped:', e.message); } };
    if (mapPlan) {
        writeSession(SAVED.LANG, { mapPlan, mapAt, infer });
        ['pointerdown', 'input', 'click'].forEach(type => document.addEventListener(type, e => { if (!e.target.closest?.('.lang-switch')) forget(); }, { capture: true }));
    }
    const planned = Promise.resolve(carry.plan && runPlanner(carry.plan));
    if (mapPlan) planned.then(shown => planMap(mapPlan, shown)).then(plan => { const wanted = !!readSession(SAVED.LANG).mapPlan; if (!plan.map) return; forget(); if (wanted) { FamilyMap.showPlan(plan, mapAt); if (infer) FamilyMap.runInference(false); } }).catch(e => console.warn('[App] plan map not restored:', e.message));
    if (infer && !mapPlan) FamilyMap.runInference(false);
}
/** このページを離れるとき、次のページへ選択と結果を引き継ぐ。値は離れるときに書く（先に書くと、計算をやめたときに古い控えが残る） */
function carryOnLeave() { window.addEventListener('pagehide', keepForLanguage, { once: true }); }
function keepForLanguage() {
    const values = Object.fromEntries([...PLAN_FIELDS, ...Object.values(BIRD_FILTER)].map(id => [id, fieldValue(id)]));
    const left = readSession(SAVED.LANG);   // 立て直している途中の計画（values の無い控え）は、そのまま次へ
    writeSession(SAVED.LANG, { values, health: !!Latest.now('shownHealth'), plan: Latest.now('shownPlan')?.chosen,
        mapPlan: FamilyMap.readOnly ? FamilyMap.plan.target : null, mapAt: FamilyMap.targetPosition, infer: FamilyMap.askedInference(), ...(left.values ? {} : left) });
}

// ========================================
// 初期化
// ========================================
document.addEventListener('DOMContentLoaded', () => {
    linkLabels(document);
    const search = document.getElementById(BIRD_FILTER.query);
    search.placeholder = uiText('search_placeholder', { fields: listed(Object.keys(BirdDB.SEARCHED).map(k => uiText(k))) });
    search.setAttribute('aria-label', search.placeholder);
    PARENT_SIDES.forEach(toggleInputMode);   // 見せる入力の欄は、選んである入力元から決める（控えから戻したときは setupCalcForms がもう一度）
    BirdDB.onChange(redrawBirds);
    redrawBirds();
    updatePhaseUI();
    setupCalcForms();
    showTabFromUrl();   // 引き継ぎより先: 計画の待つ窓は、計画の画面が開いているときに出る
    carryOverLanguage();
    // 計算・推定の結果を開いたとき: 結果の位置まで動かす
    const target = location.hash && document.getElementById(location.hash.slice(1));
    if (target) setTimeout(() => target.scrollIntoView({ behavior: smooth(), block: 'start' }), 100);
    // この窓の言語は URL が持つ（書いていないと、別の窓で替えた言語に、読み込み直しで替わる）
    if (!PAGE_QUERY.get('lang')) { const url = new URL(location.href); url.searchParams.set('lang', LANG); history.replaceState(history.state, '', url); shownUrl = location.href; }
    // 言語の切り替え: いまの画面・計算結果のまま、言語だけを替える
    document.querySelectorAll('.lang-switch a').forEach(a => a.addEventListener('click', e => { a.hash = location.hash; if (!(e.ctrlKey || e.metaKey || e.shiftKey)) { carryOnLeave(); if (a.href !== shownUrl) holdUntilLeft(); } }));
    // 別のタブで登録が変わったら、一覧と選ぶ欄を新しくする（開いている入力画面は触らない。保存のときに聞く）
    window.addEventListener('storage', e => {
        if (e.key === SAVED.PROBE) return;   // 別の窓が、書けるかを試しただけ。ここで試し返すと、窓どうしで終わらない
        BirdDB.storageChanged(e.key); FamilyMap.storageChanged(e.key); drawBlocked();
    });
    // 「戻る」でブラウザが前の画面をそのまま復元したとき: 保存データを読み直す
    window.addEventListener('pagehide', () => FamilyMap.leavePage());
    window.addEventListener('pageshow', e => { if (Object.values(birdFilter()).some(Boolean)) filterBirds(); if (e.persisted) { FamilyMap.returnToPage(); FamilyMap.reread(); BirdDB.reopened(); } });
    // 入力の途中でページを離れるとき: ブラウザの確認を出す
    window.addEventListener('beforeunload', e => { if (FamilyMap.onlyHere() || openModals().some(hasEdits)) e.preventDefault(); });
    // 保存できないブラウザ: 入力を始める前に、消えない形で伝える
    BirdDB.on('written', drawBlocked);
    BirdDB.on('locked', drawBlocked);
    BirdDB.on('changed', drawBlocked);
    drawBlocked();
    // 読めなかった保存データ: 元の中身を残したことを知らせる
    warnBroken();
    
    // 健康評価: 父・母を選び直したら、前の組の結果は消す
    Object.values(HEALTH_PARENT).forEach(id => document.getElementById(id)?.addEventListener('change', endHealth));

    document.querySelectorAll('input[name="pedigreeGen"]').forEach(radio => {
        radio.addEventListener('change', () => {
            if (Latest.now('openPedigree')) {
                showPedigree(Latest.now('openPedigree').bird);
            }
        });
    });
});

/**
 * 計画をFamilyMapタブで開く
 * readOnlyモードで開く（閲覧専用）
 * デモモード時もプランデータを正しくロード
 */
function openPlanInFamilyMap() {
    if (!Latest.now('shownPlan')?.map) return;

    // 作業中の家系図は残したまま、計画を閲覧専用で出す（「自分の家系図に戻る」で戻る）
    FamilyMap.showPlan(Latest.now('shownPlan'));

    showTab('family');
}

/** モードのボタンと、デモを戻すボタン */
function drawMode() {
    const reset = document.getElementById('demoReset');
    if (reset) reset.hidden = !BirdDB.isDemo();
    Object.keys(BirdDB.MODES).forEach(m => { const b = document.querySelector(`.mode-btn[data-mode="${m}"]`), on = m === BirdDB.getMode(); b?.setAttribute('aria-pressed', String(on)); });
}

BirdDB.on('notice', (text, kind) => showToast(text, kind));
BirdDB.on('enter', drawMode);
drawMode();
BirdDB.on('read', redrawBirds);   // サーバーが読んだ記録（定義に無い羽色の名前・デモの個体）が届いた
BirdDB.on('broken', warnBroken);

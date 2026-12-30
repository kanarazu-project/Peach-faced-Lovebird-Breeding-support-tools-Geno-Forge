/**
 * Agapornis Geno-Forge — genodata.js
 * 遺伝の事実の引き出し（GENOTYPE_DATA の表引きだけを行う）
 *
 * 整合性原理（SSOT）:
 * - 遺伝の事実と判定規則は genetics.php にだけある（AgapornisLoci::genotypeData()）
 * - index.php がそれを GENOTYPE_DATA として注入し、このファイルは表を引くだけ
 * - 遺伝子型の文字列・規則をこのファイルに書かない（scripts/ssot-literal-check が検査する）
 */
/** 画面の文（lang.php の辞書 T が正本。訳が無いときの文をここやほかのファイルに書かない）。{名前} に values を差し込む */
function uiText(key, values = {}) {
    return Object.entries(values).reduce((s, [k, v]) => s.split(`{${k}}`).join(v), window.T?.[key] || key);
}

/** 座位の名前（日本語の画面は日本語、ほかは英語） */
const locusLabel = (locus, lang = LANG) => (LOCI_MASTER[locus]?.name || {})[lang === 'ja' ? 'ja' : 'en'] || locus;

/** 羽色の名前（COLOR_LABELS。genetics.php の labels() が作ったもの。英語は ALBS 名つき） */
const keyToLabel = key => key ? COLOR_LABELS[key] || key : '';

/** 遺伝子型の入力欄（登録画面・家系図の共通）: 座位ごとの名前と、その性別で選べる値。性別不明では、伴性の座位は選べない（オスとメスで書き方が違う）。
 *  attributes(座位) はその画面の select の属性、empty は選んでいないときの言葉 */
function genotypeFields(sex, attributes, empty) {
    return Object.entries(GENOTYPE_OPTIONS).map(([locus, sets]) => `<div class="form-group"><label class="form-label">${locusLabel(locus)}</label><select ${attributes(locus)}>${[['', empty], ...(sets.options || sets[sex] || [])].map(([val, label]) => `<option value="${val}">${label}</option>`).join('')}</select></div>`).join('');
}

/** 座位の欄に値を入れる。いまの性別の選択肢に無い記録の値（性別不明の個体の、伴性の座位）は、選択肢に足して見せる */
function setGenotype(el, locus, v) {
    if (v && !hasOption(el, v)) {
        const found = Object.values(GENOTYPE_OPTIONS[locus]).flat().find(([key]) => key === v);
        el.add(new Option(found ? found[1] : v, v));
    }
    el.value = v;
}

const GenoData = {
    data() {
        return (typeof GENOTYPE_DATA !== 'undefined') ? GENOTYPE_DATA : null;
    },

    /** 祖先14か所の位置（genetics.php の AgapornisLoci::PEDIGREE_PARENTS）。親 → 祖父母 → 曾祖父母の順 */
    ancestors() {
        return this.data().ancestors;
    },

    /** 健康と近交の規則（genetics.php の AgapornisLoci::HEALTH_RULES） */
    health() {
        return this.data().health;
    },

    /** 近交係数（0〜1）の、% での書き方。どの画面もこれを使う */
    percentF(f) {
        return (100 * (f || 0)).toFixed(2);
    },

    locus(locusKey) {
        const d = this.data();
        return d ? (d.loci[locusKey] || null) : null;
    },

    /** 遺伝子型の情報 {canonical, alleles, mutant, dose, wild, expressed, bySex}。未知の表記は null */
    info(locusKey, genotype) {
        const l = this.locus(locusKey);
        return (l && genotype) ? (l.genotypes[genotype] || null) : null;
    },

    /** 正規の表記（並び順違い・旧表記をそろえる）。未知の表記はそのまま返す */
    canonical(locusKey, genotype) {
        const i = this.info(locusKey, genotype);
        return i ? i.canonical : genotype;
    },

    /** 野生型か。未入力は野生型、未知の表記は野生型ではないとみなす */
    isWild(locusKey, genotype) {
        if (!genotype) return true;
        const i = this.info(locusKey, genotype);
        return i ? i.wild : false;
    },

    /** 表現型に現れるか */
    isExpressed(locusKey, genotype) {
        const i = this.info(locusKey, genotype);
        return i ? i.expressed : false;
    },

    /** 変異アレルの数 */
    dose(locusKey, genotype) {
        const i = this.info(locusKey, genotype);
        return i ? i.dose : 0;
    },

    /** 変異アレルの一覧 */
    mutantAlleles(locusKey, genotype) {
        const i = this.info(locusKey, genotype);
        return i ? i.mutant : [];
    },

    /** アレルの一覧（正規の並び） */
    alleles(locusKey, genotype) {
        const i = this.info(locusKey, genotype);
        return i ? i.alleles : null;
    },

    /** 野生型の遺伝子型 */
    wildGenotype(locusKey, sex = 'male') {
        const l = this.locus(locusKey);
        return l ? (sex === 'female' ? l.wild.female : l.wild.male) : '';
    },

    /** アレルの組から正規の遺伝子型を引く（伴性メスは1アレル） */
    fromAlleles(locusKey, alleles) {
        const l = this.locus(locusKey);
        if (!l || !alleles || !alleles.length) return null;
        const key = alleles.slice().sort().join('|') + (alleles.length === 1 ? '|W' : '');
        return l.byAlleles[key] || null;
    },

    /** 連鎖する組の座位（LINKAGE_GROUPS の順）。group を省くと {組: [座位...]} */
    linkageLoci(group) {
        const d = this.data();
        const groups = d ? (d.linkageGroups || {}) : {};
        return group ? (groups[group] || null) : groups;
    },

    /** 座位が属する連鎖する組。無ければ null */
    linkageGroupOf(locusKey) {
        const groups = this.linkageLoci();
        return Object.keys(groups).find(g => groups[g].includes(locusKey)) || null;
    },

    /** 変異アレルを1つ持つ保因の遺伝子型（targetGenotype の変異アレルと野生型アレルの組。伴性メスはヘミ接合） */
    carrier(locusKey, targetGenotype, sex = 'male') {
        const mutant = this.mutantAlleles(locusKey, targetGenotype)[0];
        const wild = (this.alleles(locusKey, this.wildGenotype(locusKey, 'male')) || [])[0];
        if (!mutant || !wild) return null;
        const l = this.locus(locusKey);
        if (l && l.sexLinked && sex === 'female') return this.fromAlleles(locusKey, [mutant]);
        return this.fromAlleles(locusKey, [wild, mutant]);
    },

    /** 色の定義の遺伝子型（伴性メスはヘミ接合） */
    colorGenotype(colorKey, sex = 'male') {
        const d = this.data();
        const row = d ? d.byColor[colorKey] : null;
        return row ? (sex === 'female' ? row.female : row.male) : null;
    }
};

/** 画面・血統書の HTML に入れる文字を無害にする（書き方はここだけ）。値が無ければ空文字 */
/** 表（配列でも null でもない）か */
const isRecord = v => !!v && typeof v === 'object' && !Array.isArray(v);

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

/** infer.php に聞いて答えの JSON を返す。つながらない・サーバーの計算の上限を過ぎても返らない・JSON でないときは例外 */
const timedOut = () => Object.assign(new Error('no answer in time'), { name: 'TimeoutError' });   // 理由つきの中断を知らないブラウザは、AbortError を投げる
async function askServer(body, wait = (CALC_SECONDS + 10) * 1000) {   // 10 秒: 届くまでと、混んでいるサーバーの順番待ち
    // 途中で切れた絵文字など（対にならないサロゲート）は PHP が JSON として読めず、1羽のために全羽の問い合わせが失敗する。置き換えて送る
    body = body.replace(/\\(\\|ud[89a-f][0-9a-f]{2})/g, (whole, what) => (what === '\\' ? whole : '\ufffd'));
    let response;
    const stop = new AbortController(), timer = setTimeout(() => stop.abort(), wait);   // AbortSignal.timeout の無いブラウザでも、待ち続けない
    try {
        try { response = await fetch('infer.php', { method: 'POST', headers: { 'Content-Type': 'application/json', ...(typeof APP_BUILD === 'undefined' ? {} : { 'X-App-Build': APP_BUILD }) }, body, signal: stop.signal }); }
        catch (e) { if (stop.signal.aborted) throw timedOut(); e.unreachable = true; throw e; }
        try {
            const answer = await response.json();
            if (answer?.error === 'page_outdated') throw new Error(answer.error);   // 開いたあとに、サーバーのアプリが新しくなった
            return answer;
        } catch (e) { throw stop.signal.aborted ? timedOut() : e; }
    } finally { clearTimeout(timer); }
}

/** 問い合わせの失敗を画面の言葉にする。計算が打ち切られた・時間内に返らない・サーバーが失敗を返したのは、つながらないのとは別の理由 */
function askFailure(e) {
    const T = window.T || {};
    return e?.name === 'TimeoutError' || e?.message === 'calc_too_long' ? T.calc_too_long : e?.message === 'page_outdated' ? T.page_outdated : e?.unreachable ? T.server_unreachable : T.server_failed;
}

/**
 * 答えを待つ間、画面を触れないようにする（待つ間に消した・替えた個体へ、あとから書き込まない）。すぐ終わらなければ、待っていることを出す。
 * 入力の途中の画面（登録・家系図の入力の保存）は、やめられるようにこれを使わず、欄だけを止める（lockInputs）
 */
let waitingJobs = 0;
const holdKeys = e => { if (!e.ctrlKey && !e.metaKey && !/^F\d/.test(e.key)) { e.preventDefault(); e.stopImmediatePropagation(); } };
async function whileAsking(job) {
    if (typeof document === 'undefined' || !document.body) return job;
    if (!waitingJobs++) {
        const cover = Object.assign(document.createElement('div'), { id: 'askingCover' });
        cover.setAttribute('role', 'status');
        document.body.appendChild(cover);
        setTimeout(() => { cover.textContent = '⏳ ' + (window.T?.asking_server || ''); cover.className = 'shown'; }, 300);
        document.addEventListener('keydown', holdKeys, true);
    }
    try { return await job; }
    finally { if (!--waitingJobs) { document.getElementById('askingCover')?.remove(); document.removeEventListener('keydown', holdKeys, true); } }
}

// ── 画面の共通の道具 ── どのファイルからも使うので、いちばん下の段に置く（app.js に置くと、下の段が上の段を呼ぶ輪になる）

/** 計算のあとに入力を変えた: 前の入力の結果だと示す */
function markStale(result, stale) {
    let note = result.querySelector('.stale-note');
    if (stale && !note && result.firstElementChild) {
        note = document.createElement('div');
        note.className = 'warning-box stale-note';
        note.setAttribute('role', 'status');
        note.textContent = '⚠️ ' + uiText('result_stale');
        result.prepend(note);
    } else if (!stale && note) note.remove();
}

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
    const cls = ['card-body', 'child-body', 'del', 'act-btn', 'target-select-btn', 'child-target-btn'].find(c => el.matches('.' + c));
    if (cls && at) return `${at} .${cls}`;
    return el.getAttribute('onclick') ? `[onclick="${CSS.escape(el.getAttribute('onclick'))}"]` : null;
}

function restoreFocus(opener, key) {
    // 隠れたタブに移ったボタン（推論結果の「編集」など）には戻せないので、いまの画面に当てる
    const shown = el => el && el.getClientRects().length && el, el = shown(opener) || shown(key && document.querySelector(key)) || openTab();
    if (!el) return;
    if (el.matches('.tab-content')) el.tabIndex = -1;
    el.focus({ preventScroll: true });
}

/** 開いたモーダルへフォーカスを移す（最初の欄ではなく枠に当てる: スマホで開くたびにキーボードを出さない）。閉じたときに戻す場所も覚える */
function focusModal(modal) {
    const box = modal.querySelector('.modal-content');
    if (!box) return;
    box.setAttribute('role', 'dialog');
    box.setAttribute('aria-modal', 'true');
    box.tabIndex = -1;
    if (!modal.contains(document.activeElement)) modal._opener = { el: document.activeElement, key: focusKey(document.activeElement) };
    const title = box.querySelector('.modal-header h2, .modal-header h3');
    if (title) { if (!title.id) title.id = modal.id + 'Heading'; box.setAttribute('aria-labelledby', title.id); }
    box.focus({ preventScroll: true });
}

/** 欄の見出し（.form-group の label）を、その欄に結ぶ: 読み上げで欄の名前が出て、見出しを押しても欄に入れる */

function linkLabels(root) {
    root.querySelectorAll('.form-group').forEach(group => {
        const label = group.querySelector('label');
        const field = group.querySelector('select, textarea, input:not([type="hidden"])');
        if (!label || !field || label.control) return;
        if (!field.id) field.id = 'field_' + crypto.getRandomValues(new Uint32Array(1))[0];
        label.htmlFor = field.id;
    });
}

/** 閉じたモーダルを開いた場所へ、フォーカスを戻す */
function releaseModal(modal) {
    const { el, key } = modal._opener || {};
    modal._opener = null;
    // 閉じたあとに一覧や家系図が描き直されることもあるので、描き終わってから戻す
    if (el) { restoreFocus(el, key); setTimeout(() => { if (document.activeElement === document.body) restoreFocus(el, key); }, 0); }
}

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

/** 入力の途中で閉じるときだけ、破棄してよいか聞く（入力したかは、開いてからの入力の有無で見る） */
function trackInput(modal) {
    modal._edited = false;
    modal.oninput = () => { modal._edited = true; };
}

async function confirmDiscard(modal) {
    return !modal || !modal._edited || customConfirm(uiText('discard_changes'));
}

/**
 * 性別を替えて遺伝子型の欄を作り直したとき（登録画面・家系図の共通）: 新しい選択肢にある値は残し、無くなった値だけをよける。
 * 性別を戻したら、よけた値を戻す。どちらの性別でも選べる座位は、よけないので、消した値が戻ることは無い。
 * before は作り直す前の値（座位 → 値）、selects は新しい欄 [座位, 要素]。よけた値の座位を、画面に出す名前で返す
 */
function carryBySex(aside, from, to, before, selects) {
    const lost = [];
    if (from) aside[from] = {};
    selects.forEach(([key, el]) => {
        const value = before[key] || '', has = v => !!v && hasOption(el, v);
        if (has(value)) el.value = value;
        else if (value) { if (from) aside[from][key] = value; lost.push(key); }
        else if (has(aside[to]?.[key])) el.value = aside[to][key];
    });
    return lost.map(locus => locusLabel(locus)).join(', ');
}

/** 個体の呼び名（名前とコード）。同じ名前の個体を見分けられるようにする */
const birdTag = b => (b.code ? `${b.name || ''} (${b.code})`.trim() : b.name || b.id);

/** ファイルとして保存する。名前は parts（空は飛ばす）をつなぎ、名前に使えない文字を置き換える（どのファイルの名前も、ここだけで作る）。保存の確認を出すブラウザ（iPhone など）があるので、しばらくしてから片づける（すぐ片づけると、保存できないことがある） */
function saveFile(blob, parts, extension) {
    try {
        const a = document.createElement('a'), url = URL.createObjectURL(blob);
        a.href = url;
        const word = text => String(text || '').trim().replace(/[\\/:*?"<>|\s]+/g, '_').slice(0, 60);
        a.download = `${parts.map(word).filter(Boolean).join('_')}.${extension}`;
        a.click();
        setTimeout(() => URL.revokeObjectURL(url), 60000);
        return true;
    } catch (e) { console.error('saveFile:', e); showToast(uiText('save_file_failed'), 'error'); return false; }
}

/** 眼の色の欄（data-eye-of = 羽色の欄の名前）に、いま選んである羽色の眼の色を出す。眼の色は羽色から決まるので、選ばせない・記録しない */
function showEyes() {
    document.querySelectorAll('output[data-eye-of]').forEach(out => { const eye = COLOR_MASTER[out.closest('form').elements[out.dataset.eyeOf].value]?.eye; out.textContent = eye ? uiText('eye_' + eye) : '—'; });
}

/** 登録が1羽も無いときに、登録の画面へ進むボタン */
function registerFirstButton() {
    return `<p><button type="button" class="btn btn-small btn-outline" onclick="showTab('birddb')">📁 ${escapeHtml(uiText('tab0'))}</button></p>`;
}

/** 端末の地域の日付 YYYY-MM-DD（言語の書き方に任せると、タイ語だけ仏暦になる） */
function localDate(d) {
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

/** 端末の時刻 HH:MM と、日付を付けたもの。保存するファイルの名前には、いまの日時（例 2026-03-15_0930） */
function localClock(d) { return `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`; }
function localTime(d) { return `${localDate(d)} ${localClock(d)}`; }
function fileStamp() { const now = new Date(); return `${localDate(now)}_${localClock(now).replace(':', '')}`; }

if (typeof window !== 'undefined') {
    window.GenoData = GenoData;
}

/** 同じ種類の問い合わせのうち、最後のもの。使い方: const current = newest('health'); …待つ…; if (!current()) return;   // あとから聞いた分がある */
const newestAsked = {};
function newest(kind) {
    const mine = newestAsked[kind] = {};
    return () => newestAsked[kind] === mine;
}

/** ブラウザに保存する物の名前。新しく保存する物は、ここに足す */
const SAVED = {
    USER: 'genoforge_birds_user', DEMO: 'genoforge_birds_demo',   // 登録（自分・デモ）
    MODE: 'genoforge_mode',             // 選んだモード
    BUILD: 'genoforge_build',           // いちばん新しく開いた窓のアプリの版
    PROBE: 'genoforge_probe',           // 書き込めるかを試すだけ
    MAPS: 'familyMaps',                 // 名前を付けて保存した家系図
    WORK: 'genoforge_family_work',      // 作業中の家系図
    WINDOW: 'genoforge_window',         // この窓の印（ページを離れるときに次のページへ渡す）
    FORMS: 'genoforge_calc_forms',      // 計算の入力の控え { calculate: [[名前, 値], …], pathfind: …, estimate: … }
    LANG: 'genoforge_lang_carry',       // 言語の切り替えで引き継ぐ選択
};

/** ブラウザの保存への、ただ1つの出入口。area: 'local'（このブラウザ）・'session'（この窓）。読めない・書けないときは例外（知らせ方は呼ぶ側が決める） */
const Disk = {
    _at: area => (area === 'local' ? localStorage : sessionStorage),
    read(area, name) { return this._at(area).getItem(name); },
    write(area, name, value) { this._at(area).setItem(name, value); },
    drop(area, name) { this._at(area).removeItem(name); },
    names(area) { return Object.keys(this._at(area)); },
};

/** つながらなかった仕事を、15秒後にもう一度行う。同じ種類の前の予約は取り消す（job を省くと、取り消すだけ） */
const retries = {};
function retryLater(kind, job) {
    clearTimeout(retries[kind]);
    retries[kind] = job && setTimeout(job, 15000);
}

/** 開いているページの URL の条件（出ている計算・推定・経路は、この条件の答え） */
const PAGE_QUERY = new URLSearchParams(typeof location === 'undefined' ? '' : location.search);

// ── 画面から読む入口 ── 入力欄の値と、開いているかは、画面が持ち主。ほかの物（記録・答え・選んだ対象）は、画面から読み戻さず、その持ち主から取る
/** 入力欄に、いま入っている値。欄が無ければ空文字 */
function fieldValue(id) { return document.getElementById(id)?.value || ''; }
/** いま選んであるラジオの値。無ければ空文字 */
function chosenRadio(name) { return document.querySelector(`input[name="${name}"]:checked`)?.value || ''; }
/** 欄の並び { 名前: 値 } */
function fieldValues(entries) { return Object.fromEntries(entries.map(([name, el]) => [name, el.value])); }
/** 羽色を選ぶ欄の選択肢: 正本の全色を、色の分類ごとに並べる（登録の画面も家系図の入力も、同じ一覧） */
const colourOptions = () => Object.entries(COLOR_GROUPED).map(([category, keys]) =>
    `<optgroup label="${escapeHtml(CATEGORY_LABELS[category] || category)}">${keys.map(key => `<option value="${escapeHtml(key)}">${escapeHtml(keyToLabel(key))}</option>`).join('')}</optgroup>`).join('');
/** その値を選べる欄か */
function hasOption(el, value) { return [...el.options].some(o => o.value === value); }
/** 画面・窓が開いているか。開いている画面（タブ）と、開いている窓（開いた順ではなく、ページの並び） */
function isOpen(el) { return !!el && el.classList.contains('active'); }
function openTab() { return [...document.querySelectorAll('.tab-content')].find(isOpen); }
function openModals() { return [...document.querySelectorAll('.modal')].filter(isOpen); }

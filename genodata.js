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

/** 値の無い欄の書き方。どの画面もこれを使う: unknown は「分かっていない」、empty は「書かれていない・値が出ない」 */
const NONE = { unknown: '?', empty: '—' };
/** 遺伝の名前 {ja, en} のうち、画面の言語で読むほう（日本語の画面は日本語、ほかは英語）。どちらを読むかは、ここだけで決める */
const localName = (name, lang = LANG) => name?.[lang === 'ja' ? 'ja' : 'en'] || '';

/** 座位の名前 */
const locusLabel = (locus, lang = LANG) => localName(LOCI_MASTER[locus]?.name, lang) || locus;

/** 羽色の名前（COLOR_LABELS。genetics.php の labels() が作ったもの。英語は ALBS 名つき） */
const keyToLabel = key => key ? COLOR_LABELS[key] || key : '';

/** 遺伝子型の入力欄（登録画面・家系図の共通）を、index.php が描いたひな形（性別ごと）から作る。settings(座位) は、その画面の欄の名前など */
const genotypeTemplate = sex => document.getElementById(`genotypeFields-${sex}`).content;
function genotypeFields(container, sex, settings) {
    const copy = genotypeTemplate(sex).cloneNode(true);
    GenoData.loci().forEach(locus => Object.assign(copy.querySelector(`[data-locus="${locus}"]`), settings(locus)));
    container.replaceChildren(copy);
}

/** 座位の欄に値を入れる。いまの性別の選択肢に無い記録の値（性別不明の個体の、伴性の座位）は、選択肢に足して見せる */
function setGenotype(el, locus, v) {
    if (v && !hasOption(el, v)) {
        const known = GenoData.sexes().map(sex => genotypeTemplate(sex).querySelector(`[data-locus="${locus}"] option[value="${CSS.escape(v)}"]`)).find(Boolean);
        el.add(known?.cloneNode(true) || new Option(v, v));
    }
    el.value = v;
}

const GenoData = {
    data() {
        return GENOTYPE_DATA;
    },

    /** 座位の名前（正本の順） */
    loci() {
        return Object.keys(LOCI_MASTER);
    },

    /** 羽色のキーの定義（名前・眼の色）。定義に無いキーは null */
    colour(key) {
        return Object.prototype.hasOwnProperty.call(COLOR_MASTER, key) ? COLOR_MASTER[key] : null;
    },

    /** 遺伝子型の表が書いている濃さ（濃さ欄の値）。書いていなければ undefined */
    darknessOf(genotype) {
        return this.data().darknessByDark[genotype?.[this.data().darknessLocus]];
    },

    /** 配る見本の記録: 書いた座位は確かめた値、書いていない座位は「不明」の一覧に入れる（一覧が無いと、書いた野生型も、確かめたものか分からないと読まれる） */
    sampleGenotype(genotype) {
        return { ...genotype, [this.data().recordUnknownLoci]: this.loci().filter(l => !genotype[l]) };
    },

    /** 性別の一覧（これ以外の値は「性別が分からない」） */
    sexes() { return Object.keys(this.data().sexMarks); },
    isSexed(sex) { return this.sexes().includes(sex); },
    /** 性別の記号（分からなければ空） */
    sexMark(sex) { return this.isSexed(sex) ? this.data().sexMarks[sex] : ''; },
    otherSex(sex) { return this.sexes().find(s => s !== sex); },
    /** 子の並びの番号 ↔ 家系図の位置の名前。子の位置でなければ番号は null */
    childPlace(i) { return this.data().childPlace + i; },
    childIndex(place) { const head = this.data().childPlace, i = String(place ?? '').startsWith(head) ? place.slice(head.length) : ''; return /^\d+$/.test(i) ? Number(i) : null; },
    /** 親や祖先の欄（位置の名前）に入る個体の性別。子の位置は決まらないので undefined */
    sexAt(place) { return this.data().placeSex[place.split('_').pop()]; },
    /** その性別の個体が入る親の欄（sire・dam）。性別が分からなければ undefined */
    sideOf(sex) { return ['sire', 'dam'].find(side => this.sexAt(side) === sex); },

    /** 祖先14か所の位置（genetics.php の AgapornisLoci::PEDIGREE_PARENTS）。親 → 祖父母 → 曾祖父母の順 */
    ancestors() {
        return this.data().ancestors;
    },

    /** 健康と近交の規則（genetics.php の AgapornisLoci::HEALTH_RULES） */
    health() {
        return this.data().health;
    },
    /** 組ませない重さ（いちばん重いもの） */
    barred() { return this.health().severities.slice(-1)[0]; },

    /** 近交係数（0〜1）の、% での書き方。どの画面もこれを使う */
    percentF(f) {
        return (100 * (f || 0)).toFixed(2);
    },
};

/** 狭い画面か。境目の幅は style.css だけが持つ（狭いときの書式が --narrow を立てる） */
function isNarrow() { return getComputedStyle(document.documentElement).getPropertyValue('--narrow').trim() === '1'; }

/** 表（配列でも null でもない）か */
const isRecord = v => !!v && typeof v === 'object' && !Array.isArray(v);

/** 知らせに並べる一覧: 長ければ先頭だけを出し、省いたことを「…」で示す（書き方はここだけ） */
function shortList(list, sep = ', ', most = 5) {
    return list.slice(0, most).join(sep) + (list.length > most ? '…' : '');
}

/** 画面・血統書の HTML に入れる文字を無害にする（書き方はここだけ）。値が無ければ空文字 */
function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

/** サーバーが断った・失敗したことを表す例外。why は理由の符号。番号が 400 台なら、送った内容を断っている（refused） */
const refusal = (response, why) => Object.assign(new Error(why || `HTTP ${response.status}`), { refused: String(response.status).startsWith('4') });
/** infer.php に聞いて答えの JSON を返す。つながらない・サーバーの計算の上限を過ぎても返らない・JSON でない・サーバーが断ったときは例外（呼ぶ側は、答えの良し悪しを見なくてよい） */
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
            if (!answer?.success) throw refusal(response, answer?.error);
            return answer;
        } catch (e) { throw stop.signal.aborted ? timedOut() : e; }
    } finally { clearTimeout(timer); }
}

/** 問い合わせの失敗を画面の言葉にする。理由の符号と同じ名前の文（calc_too_long・page_outdated）があれば、それ。無ければ、つながらない・送った内容を断られた・途中で失敗した、の3つ */
function askFailure(e) {
    const why = e?.name === 'TimeoutError' ? 'calc_too_long' : String(e?.message || '');
    return (/^[a-z]+(_[a-z]+)+$/.test(why) && window.T?.[why]) || uiText(e?.unreachable ? 'server_unreachable' : e?.refused ? 'server_refused' : 'calc_failed');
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

/** 出ている失敗の知らせを消す（直して保存できた: 前の「直してください」を残さない） */
function clearErrors() { document.querySelectorAll('#toasts .toast-error').forEach(el => el.remove()); }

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
    document.querySelectorAll('output[data-eye-of]').forEach(out => { const eye = GenoData.colour(out.closest('form').elements[out.dataset.eyeOf].value)?.eye; out.textContent = eye ? uiText('eye_' + eye) : NONE.empty; });
}

/** 登録が1羽も無いときに、登録の画面へ進むボタン */
function registerFirstButton() {
    return `<p><button type="button" class="btn btn-small btn-outline" data-act="tab" data-id="birddb">📁 ${escapeHtml(uiText('tab0'))}</button></p>`;
}

/** 文字を比べるための形: 全角半角・大小文字・空白の数・濁点の分け方・見えない文字の違いを無くす。保存してある文字は書き換えない */
function nameKey(value) {
    return String(value ?? '').normalize('NFKC').replace(/[\u00ad\u200b-\u200f\u2060\ufe00-\ufe0f\ufeff]/g, '').replace(/\s+/g, ' ').trim().toLowerCase();
}

/**
 * 確認・入力・選択の窓の共通部分（ブラウザの confirm() / prompt() の置き換え）。
 * 文は文字として入れる（個体の名前などの記号を HTML として読まない）。Esc・外側のクリックで取り消し、閉じたら元の場所へフォーカスを戻す
 * @param setup 窓の中身を組み立てて、最初にフォーカスを当てる要素を返す
 */
function openDialog(message, cls, bodyHtml, buttonsHtml, cancelled, setup) {
    return new Promise((resolve) => {
        dismissQuestions();
        const opener = document.activeElement, openerKey = focusKey(opener);
        const overlay = document.createElement('div');
        overlay.className = 'custom-confirm-overlay';
        overlay.innerHTML = `<div class="custom-confirm-modal ${cls}" role="dialog" aria-modal="true">
            <div class="custom-confirm-message"></div>${bodyHtml}
            <div class="custom-confirm-buttons"><button type="button" class="btn-confirm-cancel">${T.cancel}</button>${buttonsHtml}</div>
        </div>`;
        const text = overlay.querySelector('.custom-confirm-message');
        text.textContent = message;
        overlay.firstElementChild.setAttribute('aria-label', message);
        const finish = (result) => {
            document.removeEventListener('keydown', onEscape);
            overlay.remove();
            if (opener && opener.isConnected) opener.focus({ preventScroll: true });
            resolve(result);
            // 答えのあとに一覧や家系図が描き直されて、元のボタンが無くなったとき
            setTimeout(() => { if (document.activeElement === document.body) restoreFocus(opener, openerKey); }, 0);
        };
        const onEscape = (e) => { if (e.key === 'Escape' && !e.isComposing) finish(cancelled); };
        overlay.dismiss = () => finish(cancelled);
        overlay.querySelector('.btn-confirm-cancel').addEventListener('click', () => finish(cancelled));
        overlay.addEventListener('click', (e) => { if (e.target === overlay) finish(cancelled); });
        // 開くボタンのダブルクリックの2回目が、窓の「OK」に当たって確認を飛ばさないように
        const openedAt = performance.now();
        overlay.addEventListener('click', (e) => { if (e.detail > 1 && performance.now() - openedAt < 600) { e.stopPropagation(); e.preventDefault(); } }, true);
        // Enter・Space の押しっぱなしと2度押しも同じ（文字を打つ欄の中は、押しっぱなしだけを止める）
        overlay.addEventListener('keydown', (e) => {
            const typing = e.target.matches('input, textarea');
            if ((e.key === 'Enter' || (e.key === ' ' && !typing)) && (e.repeat || (!typing && performance.now() - openedAt < 600))) { e.stopPropagation(); e.preventDefault(); }
        }, true);
        document.addEventListener('keydown', onEscape);
        document.body.appendChild(overlay);
        setup(overlay, finish).focus({ preventScroll: true });   // 長い文でも先頭（どの個体のことか）から見せる
    });
}

const DIALOG_OK = () => `<button type="button" class="btn-confirm-ok">${T.ok}</button>`;

/** はい・いいえを聞く。結果は true / false */
function customConfirm(message) {
    return openDialog(message, '', '', DIALOG_OK(), false, (overlay, finish) => {
        const ok = overlay.querySelector('.btn-confirm-ok');
        ok.addEventListener('click', () => finish(true));
        return ok;
    });
}

/**
 * 長い計算を待つ間、砂時計の窓を出す（すぐ終わる計算では出さない）。経過した秒を見せ、キャンセル・Esc・「戻る」でやめられる。
 * 結果は job の答え。やめたら CalcStopped。サーバーの計算は止まらないが、答えは使わない
 */
class CalcStopped extends Error {}
async function withHourglass(job) {
    const since = performance.now(), seconds = new Intl.NumberFormat(document.documentElement.lang || 'en', { style: 'unit', unit: 'second', unitDisplay: 'long' });
    let close = null, clock = 0, wait = 0;
    const cancel = new Promise((_, stop) => {
        wait = setTimeout(() => {
            if (document.querySelector('.custom-confirm-overlay')) return;
            openDialog(T.calculating, 'calc-dialog', `<div class="calc-glass" aria-hidden="true">⏳</div><div class="calc-time" aria-hidden="true"></div><div class="calc-hint">${T.calc_wait}</div>`, '', 'cancelled', (overlay, finish) => {
                close = () => finish('done');
                const show = () => { overlay.querySelector('.calc-time').textContent = seconds.format(Math.floor((performance.now() - since) / 1000)); };
                show(); clock = setInterval(show, 1000);
                // 窓の外に触れただけでは、計算をやめない
                overlay.addEventListener('click', e => { if (e.target === overlay) e.stopImmediatePropagation(); }, true);
                // 押しっぱなしの Enter がキャンセルに当たらないよう、フォーカスは窓そのものに置く
                return Object.assign(overlay.firstElementChild, { tabIndex: -1 });
            }).then(how => { if (how === 'cancelled') stop(new CalcStopped()); });
        }, 300);
    });
    try { return await Promise.race([job, cancel]); }
    finally { clearTimeout(wait); clearInterval(clock); close?.(); }
}

/** 1行の文字を聞く。結果は入力した文字か、取り消しなら null */
function customPrompt(message, defaultValue = '') {
    return openDialog(message, 'custom-prompt-modal', '<input type="text" class="custom-prompt-input">', DIALOG_OK(), null, (overlay, finish) => {
        const input = overlay.querySelector('.custom-prompt-input');
        input.value = defaultValue;
        input.setAttribute('aria-label', message);
        overlay.querySelector('.btn-confirm-ok').addEventListener('click', () => finish(input.value));
        // 日本語などの変換を確定する Enter では閉じない
        input.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.isComposing) { e.preventDefault(); finish(input.value); } });
        input.select();
        return input;
    });
}

/** 一覧から1つ選ぶ。結果は番号（0 から）か、取り消しなら null。多ければ絞り込みの欄を出す。removable なら、各行の 🗑 で { remove: 番号 } */
function customSelect(message, options, removable = false) {
    const many = options.length > 12;
    return openDialog(message, 'custom-select-modal', (many ? '<input type="search" class="custom-prompt-input">' : '') + '<div class="custom-select-options"></div>', '', null, (overlay, finish) => {
        const list = overlay.querySelector('.custom-select-options');
        options.forEach((opt, i) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'custom-select-option';
            button.textContent = `${i + 1}. ${opt.label || opt}`;
            button.addEventListener('click', () => finish(i));
            const row = document.createElement('div');
            row.className = 'custom-select-row';
            row.appendChild(button);
            if (removable) {
                const del = document.createElement('button');
                del.type = 'button'; del.className = 'btn btn-small btn-outline'; del.textContent = '🗑';
                del.title = T.delete; del.setAttribute('aria-label', `${T.delete}: ${opt.label || opt}`);
                del.addEventListener('click', () => finish({ remove: i }));
                row.appendChild(del);
            }
            list.appendChild(row);
        });
        const search = overlay.querySelector('input[type="search"]');
        if (search) {
            const none = Object.assign(document.createElement('p'), { className: 'custom-select-none', textContent: T.no_match, hidden: true });
            none.setAttribute('role', 'status'); list.after(none);
            search.placeholder = T.search_placeholder; search.setAttribute('aria-label', T.search_placeholder);
            search.addEventListener('input', () => {
                const q = nameKey(search.value), fits = options.map(o => nameKey(o.label || o).includes(q));
                [...list.children].forEach((row, i) => { row.hidden = !fits[i]; });
                none.hidden = fits.includes(true);
            });
            return search;
        }
        return list.querySelector('button') || overlay.querySelector('.btn-confirm-cancel');
    });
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
/** 登録から作る選択肢 [値, 文字] を欄に入れる。index.php が書いた先頭の1行（値が空の「選択してください」など）は残す */
function fillOptions(el, items) { el.replaceChildren(...el.querySelectorAll('option[value=""]'), ...items.map(([value, text]) => new Option(text, value))); }
/** その値を選べる欄か */
function hasOption(el, value) { return [...el.options].some(o => o.value === value); }
/** 画面・窓が開いているか。開いている画面（タブ）と、開いている窓（開いた順ではなく、ページの並び） */
function isOpen(el) { return !!el && el.classList.contains('active'); }
function openTab() { return [...document.querySelectorAll('.tab-content')].find(isOpen); }
/** 開いている確認の窓の中身（無ければ null） */
function asking() { return document.querySelector('.custom-confirm-modal'); }
/** 確認の窓を、答えずに閉じる（取り消しと同じ） */
function dismissQuestions() { document.querySelectorAll('.custom-confirm-overlay').forEach(o => o.dismiss?.()); }
function openModals() { return [...document.querySelectorAll('.modal')].filter(isOpen); }

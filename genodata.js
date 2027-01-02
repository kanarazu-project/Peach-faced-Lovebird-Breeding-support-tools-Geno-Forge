/**
 * Agapornis Geno-Forge — genodata.js
 * 受け持ちは page_data.php の fileList に書いてある
 *
 * 整合性原理（SSOT）:
 * - 遺伝の事実と判定規則は genetics.php にだけある。画面へ渡す欄を決めるのは PageData::genotypes()（GENOTYPE_DATA）。GenoData はその表を引くだけ
 * - 遺伝子型の文字列・規則をこのファイルに書かない（scripts/ssot-literal-check が検査する）
 */
'use strict';
/** 画面の文（lang.php の辞書 T が正本。訳が無いときの文をここやほかのファイルに書かない）。{名前} に values を差し込む */
function uiText(key, values = {}) {
    return (T[key] || key).replace(/\{(\w+)\}/g, (mark, k) => (k in values ? values[k] : mark));   // 1回で差し込む: 値の中に書いてある { } は、文字のまま
}

/** 名札と中身（コロンの書き方は言語で違う。辞書の labelled が持つ）。中身を後ろに続けて書くときは、名札だけを渡す */
const labelled = (label, value = '') => uiText('labelled', { label, value }).trimEnd();
/** 文と、かっこの中の補足 */
const withNote = (text, note) => uiText('with_note', { text, note });
/** 注があるときだけ添える */
const noted = (text, note) => (note ? withNote(text, note) : text);

/** 相の推定（genetics.php の phaseAnswer の答え）の文。言えることが無ければ空。登録の画面も家系図も、これを出す */
function phaseEstimateText(e) {
    if (!e.consistent) return uiText('phase_estimate_conflict');
    if (!e.informative) return '';
    return labelled(uiText(e.fixed ? 'phase_estimate_fixed' : 'phase_estimate'), eachOf(e.options.map(([label, p]) => `${label} ${withSign(p)}`)))
        + (e.noDouble ? ` — ${uiText('phase_no_double')}` : '') + (e.priorSensitive ? ` ${MARKS.info} ${uiText('fam_prior_sensitive')}` : '');
}

/** 割合の数（文字）に % を付ける。画面が組み立てる文は、どれもここで付ける */
const withSign = number => number + GenoData.data().percentSign;

/** 遺伝の名前 {言語: 名前} のうち、画面の言語で読むもの。無ければ英語。どれを読むかは、ここだけで決める */
const localName = (name, lang = LANG) => name?.[lang] || name?.en || '';

/** 連鎖する座位の組の名前 */
const lociLabel = (loci, lang = LANG) => (loci || []).map(l => locusLabel(l, lang)).join(GenoData.data().joins.linked);
/** 変異が重なった座位の並び */
const mixedLabel = loci => loci.map(l => locusLabel(l)).join(GenoData.data().joins.mixed);
/** 組の2羽を並べる（父・母の順） */
const paired = parents => parents.join(GenoData.data().joins.pair);
/** 並ぶ物の、どれでもよい・場合ごとの答え */
const eachOf = items => items.join(GenoData.data().joins.any);
/** 名前などを並べて書く（区切りの正本は genetics.php の JOINS） */
const listed = items => items.join(GenoData.data().joins.list);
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

    /** 性別・濃さ・相の欄で「言っていない」を表す値（genetics.php の AgapornisLoci::UNSAID） */
    unsaid() { return this.data().unsaid; },

    /** 遺伝子型の表が書いている濃さ（濃さ欄の値）。書いていなければ undefined */
    darknessOf(genotype) {
        return this.data().darknessByDark[genotype?.[this.data().darknessLocus]];
    },

    /** 記録に書いてある「不明」の座位の一覧 */
    unknownLoci(genotype) { return genotype?.[this.data().recordUnknownLoci] || []; },

    /** 同じ1羽について2つ以上に書いてある遺伝子型を、1つにする。値は先に書いた方。「不明」は、どれもが不明と書いた座位だけ */
    oneBird(genotypes) {
        const told = genotypes.filter(g => Object.keys(g).length), [first = {}, ...more] = told;
        return told.length < 2 ? first : this.sampleGenotype(Object.assign({}, ...[...told].reverse()), more.reduce((left, g) => left.filter(l => this.unknownLoci(g).includes(l)), this.unknownLoci(first)));
    },

    /** 書いた座位だけが分かっている記録（デモ・配る見本・欄に入れた父）: 書いた座位は確かめた値、書いていない座位は「不明」の一覧に入れる（一覧が無いと、書いた野生型も、確かめたものか分からないと読まれる） */
    sampleGenotype(genotype, unknown = this.loci().filter(l => !genotype[l])) {
        return { ...genotype, [this.data().recordUnknownLoci]: unknown };
    },

    /**
     * 遺伝子型の記録を、その性別の書き方にする（genetics.php の AgapornisLoci::sexForms の表）。その性別で成り立たない座位があれば null。
     * 相（連鎖する組の並び）の書いてある記録は、書き方が替わるなら null（並びを作り直すのはサーバーだけ）
     */
    ofSex(genotype, sex) {
        const table = this.data().ofSex[sex] || {}, out = { ...genotype }, moved = Object.keys(table).filter(l => out[l] && table[l][out[l]] !== out[l]);
        if (moved.some(l => !table[l][out[l]]) || (moved.length && out[FATHER_PHASE.group])) return null;
        moved.forEach(l => { out[l] = table[l][out[l]]; });
        return out;
    },

    /** 性別が書かれていない記録で、ありうる性別の一覧（genetics.php の AgapornisLoci::sexesOf と同じ表を引く） */
    sexesOf(genotype) {
        const { zKinds, sexesByZ } = this.data(), kinds = Object.keys(zKinds).map(l => zKinds[l][genotype?.[l]]).filter(Boolean);
        return sexesByZ[[...new Set(kinds)].sort().join()];
    },

    /** 名前 { 言語: 名前 } の、持っている言語の分（どの言語の名前で書いてあっても見分ける） */
    namesIn(names) { return this.data().nameLanguages.map(lang => names?.[lang]).filter(Boolean); },
    /** 性別の一覧（これ以外の値は「性別が分からない」） */
    sexes() { return Object.keys(this.data().sexMarks); },
    isSexed(sex) { return this.sexes().includes(sex); },
    /** 性別の記号（分からなければ空） */
    sexMark(sex) { return this.isSexed(sex) ? this.data().sexMarks[sex] : ''; },
    otherSex(sex) { return this.sexes().find(s => s !== sex); },
    /** 子の並びの番号 ↔ 家系図の位置の名前。子の位置でなければ番号は null */
    childPlace(i) { return this.data().childPlace + i; },
    childIndex(place) { const head = this.data().childPlace, i = String(place ?? '').startsWith(head) ? place.slice(head.length) : ''; return /^\d+$/.test(i) ? Number(i) : null; },
    /** 位置が何世代前か（父母は1） */
    placeDepth(place) { return this.placeSteps(place).length; },
    /** 位置を、子の側から1つずつの親の側（sire・dam）に分けたもの */
    placeSteps(place) { return place.split('_'); },
    /** 位置 → [1つ下の位置（父・母の位置なら空）, その個体から見てどちらの親か] */
    placeStep(place) { const steps = this.placeSteps(place), side = steps.pop(); return [steps.join('_'), side]; },
    /** 位置の、親の位置（side は sire・dam か、その先の祖先の位置）。place が空なら side */
    upPlace(place, side) { return place ? `${place}_${side}` : side; },
    /** upper は、place の祖先の位置か（血統の上下は、ここに聞く） */
    isAbove(upper, place) { return upper.startsWith(place + '_'); },
    /** 2つの位置が、親子の並び（片方が、もう片方の真上）か。同じ1羽は、親子の並びの2か所には居ない */
    lineal(a, b) { return this.isAbove(a, b) || this.isAbove(b, a); },
    /** 親や祖先の欄（位置の名前）に入る個体の性別。子の位置は決まらないので undefined */
    sexAt(place) { return this.data().placeSex[this.placeStep(place)[1]]; },
    /** その親・祖先の欄に選べる個体か（性別の分かっている個体だけ） */
    fitsSide(bird, place) { return bird.sex === this.sexAt(place); },
    /** その性別の個体が入る親の欄（sire・dam）。性別が分からなければ undefined */
    sideOf(sex) { return this.parents().find(side => this.sexAt(side) === sex); },

    /** 親の位置（父・母） */
    parents() { return this.data().parents; },
    /** 祖先の位置（genetics.php の AgapornisLoci::ancestorPlaces）。親 → 祖父母 → 曾祖父母の順 */
    ancestors() {
        return this.data().ancestors;
    },

    /** 健康と近交の、画面が使う分（genetics.php の PageData::genotypes の health） */
    health() {
        return this.data().health;
    },
    /** 組ませない重さ（いちばん重いもの） */
    barred() { return this.health().severities.slice(-1)[0]; },

    /** 近交係数（0〜1）の、% での書き方。どの画面もこれを使う。値の無い組を 0% と書かない（出さないと決めるのは呼ぶ側） */
    percentF(f) {
        if (typeof f !== 'number') throw new Error('no inbreeding coefficient');
        const { fDigits, fSpare } = this.data();
        return (100 * f).toFixed(fDigits + fSpare).slice(0, -fSpare);   // 丸めず切り捨てる: 境目に届かない値を、境目と同じ数に書かない
    },
};

/** 狭い画面か。境目の幅は style.css だけが持つ（狭いときの書式が --narrow を立てる） */
function isNarrow() { return getComputedStyle(document.documentElement).getPropertyValue('--narrow').trim() === '1'; }

/** 表（配列でも null でもない）か */
const isRecord = v => !!v && typeof v === 'object' && !Array.isArray(v);

/** 先頭の n 字。絵文字などを半分に割らない（文字を切るのは、ここだけ） */
const firstChars = (text, n) => [...String(text)].slice(0, n).join('');

/** 知らせに並べる一覧: 長ければ先頭だけを出し、省いたことを「…」で示す（書き方はここだけ） */
function shortList(list, sep = GenoData.data().joins.list, most = 5) {
    return list.slice(0, most).join(sep) + (list.length > most ? '…' : '');
}

/** 画面・血統書の HTML に入れる文字を無害にする（書き方はここだけ）。値が無ければ空文字 */
function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

/** サーバーが断った・失敗したことを表す例外。why は理由の符号。番号が 400 台なら、送った内容を断っている（refused）。同じものを送り直しても、答えは変わらない。408（時間切れ）と 429（回数の上限）だけは、内容でなく混み具合の断りなので、待って送り直せる */
function refusal(response, why) {
    if (why === 'page_outdated') { Disk._outdate(); showBlocked(why); }
    const refused = String(response.status).startsWith('4') && ![408, 429].includes(response.status);
    return Object.assign(new Error(why || `HTTP ${response.status}`), { refused, settled: refused || !!why });   // settled: サーバーが理由を答えた。同じ問い合わせには、同じ答えが返る
}
/**
 * このアプリのサーバーへの依頼は、全部ここを通る。画面の版（APP_BUILD）を添え、答えの本文を受け切るまで、待つ時間に上限を付ける。
 * つながらなければ unreachable の付いた例外、上限まで答えが来なければ server_silent（つながっているかは分からない。計算が長すぎたときは、サーバーが先に calc_too_long と答える）
 */
async function fetchApp(url, { headers, ...options }, read) {
    const wait = (CALC_SECONDS + 10) * 1000;   // 10 秒: 届くまでと、混んでいるサーバーの順番待ち
    const stop = new AbortController(), timer = setTimeout(() => stop.abort(), wait);   // AbortSignal.timeout の無いブラウザでも、待ち続けない
    try {
        const response = await fetch(url, { ...options, headers: { 'X-App-Build': APP_BUILD, ...headers }, signal: stop.signal }).catch(e => { e.unreachable = true; throw e; });
        const body = await response.blob().catch(e => { e.unreachable = true; throw e; });   // 本文の途中で切れたのも、通信の切れ
        return await read(response, body);
    } catch (e) { throw stop.signal.aborted ? new Error('server_silent') : e; }
    finally { clearTimeout(timer); }
}
/** infer.php に聞いて答えの JSON を返す。whole(答え) は、使う側が要る欄がそろっているか。つながらない・答えが来ない・JSON でない・欄が足りない・サーバーが断ったときは例外（呼ぶ側は、答えの良し悪しを見なくてよい） */
async function askServer(body, whole = () => true) {
    // 途中で切れた絵文字など（対にならないサロゲート）は PHP が JSON として読めず、1羽のために全羽の問い合わせが失敗する。置き換えて送る
    body = body.replace(/\\(\\|ud[89a-f][0-9a-f]{2})/g, (what, code) => (code === '\\' ? what : '\ufffd'));
    return fetchApp('infer.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body }, async (response, body) => {
        const answer = await body.text().then(JSON.parse).catch(() => { throw refusal(response); });   // JSON でない答え（手前の Web サーバーの断りなど）も、番号で読む
        if (!answer?.success) throw refusal(response, answer?.error);
        if (!whole(answer)) throw new Error('incomplete answer');   // 読みの無い答えを受けると、待つ側が同じ問い合わせを繰り返し続ける
        return answer;
    });
}

/** 問い合わせの失敗を画面の言葉にする。理由の符号と同じ名前の文（calc_too_long・calc_too_big・server_silent・page_outdated）があれば、それ。無ければ、つながらない・送った内容を断られた・途中で失敗した、の3つ */
function askFailure(e) {
    const why = String(e?.message || '');
    return (/^[a-z]+(_[a-z]+)+$/.test(why) && T[why]) || uiText(e?.unreachable ? 'server_unreachable' : e?.refused ? 'server_refused' : 'calc_failed');
}

/** サーバーが記録を断った理由の文（登録・家系図の入力）。羽色と合わない座位が分かれば、その名前を添える */
const recordRefusal = ({ error, clashing = [] }) => (clashing.length ? withNote(uiText(error), listed(clashing.map(l => locusLabel(l)))) : uiText(error));

/** 聞けなかったことを、箱 el に書く。同じ文をもう言ってあれば、やり直すたびに読み上げない。理由が替わったら（つながったが断られた）、書き替える */
function sayOnce(el, html) {
    if (!el) return;
    const next = el.cloneNode(false); next.innerHTML = html;
    if (!el.isEqualNode(next)) el.innerHTML = html;
}

/** サーバーに聞けなかったことを、画面の中に出す箱。どの画面も、これで出す。key は、{reason} に理由が入る文の鍵 */
function failureBox(e, key = '') {
    return filledBox('failure', { icon: MARKS.caution, title: escapeHtml(key ? uiText(key, { reason: askFailure(e) }) : askFailure(e)), attrs: '' });
}
/** サーバーと同じひな形（BOXES）の箱。値は HTML */
function filledBox(box, values) { return BOXES[box].replace(/\{(\w+)\}/g, (_, k) => values[k]); }
/** 画面の中の知らせの箱: 印の名前（サーバーの NOTICES）・見出し・続き・id などの属性。見出しと続きは HTML。PHP の noticeBox と同じひな形 */
const noticeBox = (mark, title, body = '', attrs = '') => filledBox('notice', { mark, icon: MARKS[mark], title, body, attrs: attrs && ' ' + attrs });
/** 計算の結果の見出し。印は、その画面の印。tab は TABS の1行 */
const resultHead = (tab, title) => filledBox('head', { icon: tab.icon, title: escapeHtml(title) });
/** 答えを待っていることを、画面の中に出す箱 */
function waitingBox(text) { return `<div class="empty-state" role="status"><p>⏳ ${escapeHtml(text)}</p></div>`; }

/**
 * 答えを待つ間、画面を触れないようにする（待つ間に消した・替えた個体へ、あとから書き込まない）。すぐ終わらなければ、待っていることを出す。
 * 入力の途中の画面（登録・家系図の入力の保存）は、やめられるようにこれを使わず、欄だけを止める（lockInputs）。cancel: やめる処理（あれば、やめるボタンも出す）
 */
let waitingJobs = 0;
/**
 * 画面ごとの「いちばん新しい問い」の、ただ1つの持ち主（血統書・健康評価・繁殖計画・家系図の取り込み・推論・親子の矛盾と、newest の種類ごとの問い合わせ）。
 * 1つの画面（slot）に出ている・待っている問いは1つ。新しく立てると、前の問いは古くなる。待ったあとは、is で確かめてから画面に書く（画面ごとに旗を作らない）。
 * begin(slot, facts): 新しい問い（facts を持つ物）を立てて返す。now(slot): いまの問い（無ければ null）。is(slot, q): q が、いまの問いか。end(slot): 問いを無くす
 */
const Latest = {
    _held: new Map(),   // 画面 → いまの問い
    begin(slot, facts = {}) { const q = { ...facts }; this._held.set(slot, q); return q; },
    now(slot) { return this._held.get(slot) || null; },
    is(slot, q) { return !!q && this._held.get(slot) === q; },
    end(slot) { this._held.delete(slot); },
    /** 聞けなかった理由 e を知らせる。q が、もう画面 slot のいまの問いでなければ（閉じた・別の物を開いた）、知らせない */
    failed(slot, q, e) { if (this.is(slot, q)) showToast(askFailure(e), 'error'); },
};
/** 待っていることを出すまでの時間・2度押しの2回目とみなす時間（ミリ秒） */
const SLOW_MS = 300, DOUBLE_PRESS_MS = 600;
const holdKeys = e => { if (!e.ctrlKey && !e.metaKey && !/^F\d/.test(e.key)) { e.preventDefault(); e.stopImmediatePropagation(); } };
async function whileAsking(job, cancel = null) {
    if (!document.body) return job;
    if (!waitingJobs++) {
        const cover = Object.assign(document.createElement('div'), { id: 'askingCover' });
        cover.setAttribute('role', 'status');
        document.body.appendChild(cover);
        setTimeout(() => { cover.textContent = '⏳ ' + uiText('asking_server'); cover.className = 'shown'; if (cancel) cover.appendChild(Object.assign(document.createElement('button'), { type: 'button', className: 'btn btn-small btn-outline', textContent: uiText('cancel'), onclick: cancel })); }, SLOW_MS);
        document.addEventListener('keydown', holdKeys, true);
    }
    try { return await job; }
    finally { if (!--waitingJobs) { document.getElementById('askingCover')?.remove(); document.removeEventListener('keydown', holdKeys, true); } }
}

/**
 * ページが替わるのを待つ間（計算を送った・言語を替えた）も触れないようにする: このあとに書いた入力は、確認も無しに消える。Esc か「キャンセル」でやめる。
 * 移動が取りやめになったとき（「このページに残る」・ブラウザの「中止」。navigateerror）、「戻る」で画面だけが動いたとき（popstate）、復元されたとき（pageshow）は解く
 */
function holdUntilLeft() {
    const over = new AbortController(), { signal } = over, left = new Promise(go => signal.addEventListener('abort', go)), done = () => over.abort(), cancel = () => { stop(); done(); };
    window.addEventListener('keydown', e => { if (e.key === 'Escape') cancel(); }, { capture: true, signal });
    ['popstate', 'pageshow'].forEach(type => window.addEventListener(type, done, { signal }));
    window.navigation?.addEventListener('navigateerror', done, { signal });
    whileAsking(left, cancel);   // Esc の無い端末のために、ボタンも出す
}

// ── 画面の共通の道具 ── どのファイルからも使うので、いちばん下の段に置く（上の段に置くと、下の段が上の段を呼ぶ輪になる）

/** 計算のあとに入力を変えた: 前の入力の結果だと示す */
function markStale(result, stale) {
    const note = result.querySelector('[data-stale]');
    if (stale && !note && result.firstElementChild) {
        result.insertAdjacentHTML('afterbegin', noticeBox('caution', escapeHtml(uiText('result_stale')), '', 'data-stale role="status"'));
    } else if (!stale && note) note.remove();
}

/** 配合の画面の、親の側（f・m）の欄の名前。PHP の GeneticsCalculator::fieldOf と同じ形（js-check が照らす） */
const parentField = (side, field) => `${side}_${field}`;

/** 画面の部品がそろうまで待つ */
const pageReady = () => (document.readyState === 'loading' ? new Promise(go => document.addEventListener('DOMContentLoaded', go)) : Promise.resolve());

/** 保存できない理由（画面の文の名前。無ければ ''）の帯を出す */
function showBlocked(why) {
    const box = document.getElementById('storageBlocked');
    if (!box) return;
    box.hidden = !why;
    box.innerHTML = why && noticeBox('caution', escapeHtml(uiText(why)));
}

/** 出ている失敗の知らせを消す（直して保存できた: 前の「直してください」を残さない） */
function clearErrors() { document.querySelectorAll('#toasts .toast-error').forEach(el => el.remove()); }

function showToast(msg, type = 'info') {
    const toast = document.createElement('div');
    if (!TOASTS[type]) throw new Error('no toast type: ' + type);
    toast.className = `toast toast-${type}`;
    toast.setAttribute('role', TOASTS[type]);
    toast.textContent = msg;
    let stack = document.getElementById('toasts');   // 続けて出た知らせは積む（以前は重なって、前の文が読めなかった）
    if (!stack) { stack = document.createElement('div'); stack.id = 'toasts'; document.body.appendChild(stack); }
    // 同じ文が出ていれば、出し直す
    [...stack.children].filter(el => el.textContent === String(msg)).forEach(el => el.remove());
    stack.appendChild(toast);
    setTimeout(() => toast.classList.add('show'), 10);
    setTimeout(() => {
        toast.classList.remove('show');
        Promise.all(toast.getAnimations().map(a => a.finished)).catch(() => {}).then(() => toast.remove());   // 消える動き（style.css）が終わってから外す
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
    const does = el.getAttribute('onclick');   // 同じ個体の中で、同じことをするもの（部品の見た目の名前では探さない）
    return does ? `${at} ${el.localName}[onclick="${CSS.escape(does)}"]:is(button, a, input, select, textarea, summary, [tabindex])`.trim() : null;   // 同じことをする部品が並ぶとき（家系図の欄の見出しと本体）は、フォーカスを受けられるほう
}

/** フォーカスを当てられる所に居るか（隠れたタブ・たたんだ欄の中の部品には当てられない） */
function canFocus(el) { return el.getClientRects().length > 0 && !el.closest('details:not([open]) > :not(summary)'); }

function restoreFocus(opener, key) {
    // 隠れたタブに移ったボタン（推論結果の「編集」など）には戻せないので、いまの画面に当てる
    const shown = el => el && canFocus(el) && el, el = shown(opener) || shown(key && document.querySelector(key)) || openTab();
    if (!el) return;
    if (el.matches('.tab-content')) el.tabIndex = -1;
    el.focus({ preventScroll: true });
}
/** 欄やボタンのある所（box）を描き直す（draw）。中にフォーカスがあれば、同じ欄・同じボタンへ戻す。無くなっていれば spare（欄の id）へ */
function keepFocus(box, draw, spare = '') {
    const at = box.contains(document.activeElement) ? focusKey(document.activeElement) : null;
    draw();
    if (at) restoreFocus(document.querySelector(at) || document.getElementById(spare));
}

/** 画面・窓を出す・しまう（読むのは isOpen）。印を付け外しするのは、ここだけ */
function setOpen(el, on) { el.classList.toggle('active', on); }
/** 窓を開き、フォーカスを移す（最初の欄ではなく枠に当てる: スマホで開くたびにキーボードを出さない）。閉じたときに戻す場所も覚える。もう開いている窓なら、選んでいた欄に留まる */
function openModal(modal) {
    if (isOpen(modal)) return;
    const box = modal.querySelector('.modal-content');
    setOpen(modal, true);
    box.scrollTop = 0;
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
        const field = group.querySelector('select, textarea, output, input:not([type="hidden"])');
        if (!label || !field || label.control) return;
        if (!field.id) field.id = 'field_' + crypto.getRandomValues(new Uint32Array(1))[0];
        label.htmlFor = field.id;
    });
}

/** 窓を閉じ、開いた場所へフォーカスを戻す */
function closeModal(modal) {
    if (!modal) return;
    setOpen(modal, false);
    const { el, key } = modal._opener || {};
    modal._opener = null;
    if (el) restoreFocus(el, key);   // このあと一覧や家系図が描き直されても、描き直す側（keepFocus）が戻す
}

/** 答えを待つ間、欄（form。無ければ null）と押したボタンを止める（待つ間に書き足した分は、保存されずに消えていた）。待つ間に作り直された欄（相）も止める。返す関数で、焦点も含めて元に戻す */
function lockInputs(form, button) {
    const focused = document.activeElement, mine = focused === button || !!form?.contains(focused), fields = [];
    const lock = list => list.forEach(el => { el.disabled = true; fields.push(el); }), lockForm = () => lock([...form.querySelectorAll(':is(input, select, textarea):enabled')]), redrawn = new MutationObserver(lockForm);
    if (form) { lockForm(); redrawn.observe(form, { childList: true, subtree: true }); }
    if (button) lock([button]);
    return () => { redrawn.disconnect(); fields.forEach(el => { el.disabled = false; }); if (mine && document.activeElement === document.body) focused.focus({ preventScroll: true }); };
}

/** 入力の画面（screen。閉じる側が release を呼ぶ。画面でなければ {}）の欄とボタンを止めて、答え（job）を待つ。済んだら解く（待つ間に閉じたら、閉じた側が解いている） */
async function holdForm(screen, form, button, job) {
    const unlock = lockInputs(form, button);
    screen.release = () => { screen.release = null; unlock(); };
    try { return await job(); } finally { screen.release?.(); }
}

/** 「破棄しますか」などの確認が出ていれば、答えるまで待つ（聞いている間に、裏で保存しない） */
async function confirmAnswered() {
    while (document.querySelector('.custom-confirm-overlay')) await new Promise(go => setTimeout(go, 50));
}

/** 答え（job）を待つ。待つ間に「破棄しますか」と聞いていたら、それに答えるまで待つ（このあとに出す別の確認へ、差し替わらないように。呼ぶ側は、このあとに閉じたかを見る） */
async function answered(job) { try { return await job; } finally { await confirmAnswered(); } }

/** 入力の途中で閉じるときだけ、破棄してよいか聞く（入力したかは、開いてからの入力の有無で見る） */
function trackInput(modal) {
    modal._edited = false;
    modal.oninput = () => { modal._edited = true; };
}

/** 開いてから入力したか */
function hasEdits(modal) { return !!modal._edited; }

async function confirmDiscard(modal) {
    return !modal || !hasEdits(modal) || customConfirm(uiText('discard_changes'));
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
    return listed(lost.map(locus => locusLabel(locus)));
}

/** 個体の呼び名（名前とコード）。同じ名前の個体を見分けられるようにする */
const birdTag = b => (b.code ? `${b.name || ''} (${b.code})`.trim() : b.name || b.id);
/** 性別の印と呼び名 */
const sexTag = b => `${GenoData.sexMark(b.sex)} ${birdTag(b)}`.trim();

/** 選んだファイルを文字にする。UTF-8 で読めなければ、Excel などが使う地域の文字コードで読み、最初の名前（nameIn が本文から取る）を見せて、正しく読めているかを聞く。読めない・やめたときは null */
async function readFileText(file, nameIn) {
    let bytes;
    try { bytes = await file.arrayBuffer(); } catch (e) { showToast(uiText('file_unreadable'), 'error'); return null; }
    const [a, b] = new Uint8Array(bytes), wide = a === 0xFF && b === 0xFE ? 'utf-16le' : a === 0xFE && b === 0xFF ? 'utf-16be' : 'utf-8';   // Excel などの「Unicode テキスト」は、頭の2バイトで名乗る
    try { return new TextDecoder(wide, { fatal: true }).decode(bytes); }
    catch (e) {
        const encoding = uiText('csv_encoding'), text = new TextDecoder(encoding).decode(bytes);
        return await customConfirm(uiText('import_encoding', { encoding, name: nameIn(text) || NONE.empty })) ? text : null;
    }
}
/** JSON の本文に、最初に出てくる名前 */
const nameInJSON = text => /"name"\s*:\s*"([^"]*)"/.exec(text)?.[1];

/** ファイルとして保存する。名前はアプリの名前と parts（空は飛ばす）をつなぎ、名前に使えない文字を置き換える（どのファイルの名前も、ここだけで作る）。保存の確認を出すブラウザ（iPhone など）があるので、しばらくしてから片づける（すぐ片づけると、保存できないことがある） */
function saveFile(blob, parts, extension) {
    try {
        const a = document.createElement('a'), url = URL.createObjectURL(blob);
        a.href = url;
        const word = text => String(text || '').trim().replace(/[\\/:*?"<>|\s]+/g, '_'), short = text => firstChars(word(text), 60);
        a.download = `${[APP_NAME, ...parts].map(short).filter(Boolean).join('_')}.${extension}`;
        a.click();
        setTimeout(() => URL.revokeObjectURL(url), 60000);
        return true;
    } catch (e) { console.error('saveFile:', e); showToast(uiText('save_file_failed'), 'error'); return false; }
}

/** JSON の本文を、ファイルとして保存する */
const saveJson = (json, parts, file = new Blob([json], { type: 'application/json' })) => saveFile(file, parts, 'json');

/** 眼の色の欄（data-eye-of = 羽色の欄の名前）に、いま選んである羽色の眼の色を出す。眼の色は羽色から決まるので、選ばせない・記録しない */
function showEyes() {
    document.querySelectorAll('output[data-eye-of]').forEach(out => { const eye = GenoData.colour(out.closest('form').elements[out.dataset.eyeOf].value)?.eye; out.textContent = eye ? uiText('eye_' + eye) : NONE.empty; });
}

/** 画面の印と呼び名。TABS（正本は genetics.php の PageData::TABS）の1行を渡す */
function tabName({ id, icon }) { return `${icon} ${escapeHtml(uiText('tab_' + id))}`; }

/** 書かれた文字の、全角半角・空白の数・濁点の分け方・見えない文字の違いを無くす */
function plainText(value) {
    return String(value ?? '').normalize('NFKC').replace(/[\u00ad\u200b-\u200f\u2060\ufe00-\ufe0f\ufeff]/g, '').replace(/\s+/g, ' ').trim();
}
/** 欄に書いた文字。前後の空白を除き、見える字が1つも無ければ（ゼロ幅の文字だけなど）空とする */
const writtenText = value => (plainText(value) ? String(value).trim() : '');
/** 文字を比べるための形（大小文字の違いも無くす）。保存してある文字は書き換えない */
const nameKey = value => plainText(value).toLowerCase();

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
            <div class="custom-confirm-buttons"><button type="button" class="btn btn-small btn-outline btn-confirm-cancel">${uiText('cancel')}</button>${buttonsHtml}</div>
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
        overlay.addEventListener('click', (e) => { if (e.detail > 1 && performance.now() - openedAt < DOUBLE_PRESS_MS) { e.stopPropagation(); e.preventDefault(); } }, true);
        // Enter・Space の押しっぱなしと2度押しも同じ（文字を打つ欄の中は、押しっぱなしだけを止める）
        overlay.addEventListener('keydown', (e) => {
            const typing = e.target.matches('input, textarea');
            if ((e.key === 'Enter' || (e.key === ' ' && !typing)) && (e.repeat || (!typing && performance.now() - openedAt < DOUBLE_PRESS_MS))) { e.stopPropagation(); e.preventDefault(); }
        }, true);
        document.addEventListener('keydown', onEscape);
        document.body.appendChild(overlay);
        setup(overlay, finish).focus({ preventScroll: true });   // 長い文でも先頭（どの個体のことか）から見せる
    });
}

const DIALOG_OK = () => `<button type="button" class="btn btn-small btn-primary btn-confirm-ok">${uiText('ok')}</button>`;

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
 * shown: その計算の画面が開いているか。窓を出す瞬間に聞き、ほかの画面を見ている間は割り込まない
 */
class CalcStopped extends Error {}
async function withHourglass(job, shown) {
    const since = performance.now(), seconds = new Intl.NumberFormat(document.documentElement.lang || 'en', { style: 'unit', unit: 'second', unitDisplay: 'long' });
    let close = null, clock = 0, wait = 0;
    const cancel = new Promise((_, stop) => {
        wait = setTimeout(() => {
            if (!shown() || document.querySelector('.custom-confirm-overlay')) return;
            openDialog(uiText('calculating'), 'calc-dialog', `<div class="calc-glass" aria-hidden="true">⏳</div><div class="calc-time" aria-hidden="true"></div><div class="calc-hint">${uiText('calc_wait')}</div>`, '', 'cancelled', (overlay, finish) => {
                close = () => finish('done');
                const show = () => { overlay.querySelector('.calc-time').textContent = seconds.format(Math.floor((performance.now() - since) / 1000)); };
                show(); clock = setInterval(show, 1000);
                // 窓の外に触れただけでは、計算をやめない
                overlay.addEventListener('click', e => { if (e.target === overlay) e.stopImmediatePropagation(); }, true);
                // 押しっぱなしの Enter がキャンセルに当たらないよう、フォーカスは窓そのものに置く
                return Object.assign(overlay.firstElementChild, { tabIndex: -1 });
            }).then(how => { if (how === 'cancelled') stop(new CalcStopped()); });
        }, SLOW_MS);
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

/** 一覧から1つ選ぶ。結果は番号（0 から）か、取り消しなら null。多ければ絞り込みの欄を出す。removable なら、各行の 🗑️ で { remove: 番号 } */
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
                del.type = 'button'; del.className = 'btn btn-small btn-outline'; del.textContent = '🗑️';
                del.title = uiText('delete'); del.setAttribute('aria-label', labelled(uiText('delete'), opt.label || opt));
                del.addEventListener('click', () => finish({ remove: i }));
                row.appendChild(del);
            }
            list.appendChild(row);
        });
        const search = overlay.querySelector('input[type="search"]');
        if (search) {
            const none = Object.assign(document.createElement('p'), { className: 'custom-select-none', textContent: uiText('no_match'), hidden: true });
            none.setAttribute('role', 'status'); list.after(none);
            search.placeholder = uiText('search_placeholder'); search.setAttribute('aria-label', uiText('search_placeholder'));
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

/** 同じ種類の問い合わせのうち、最後のもの。使い方: const current = newest('health'); …待つ…; if (!current()) return;   // あとから聞いた分がある。'submit' は、画面を移ってもやめる（画面を移ると、新しくなる） */
function newest(kind) {
    const mine = Latest.begin(kind);
    return () => Latest.is(kind, mine);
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
    FORMS: 'genoforge_calc_forms',      // 計算の入力の控え { calculate: [[名前, 値], …], pathfind: …, estimate: …, picks: 登録から選んだ個体, fatherPhases: 父ごとに選んだ相 }
    LANG: 'genoforge_lang_carry',       // 言語の切り替えで引き継ぐ選択
};

/** ブラウザの保存への、ただ1つの出入口。area: 'local'（このブラウザ）・'session'（この窓）。読めない・書けないときは例外（知らせ方は呼ぶ側が決める） */
const Disk = {
    _at: area => (area === 'local' ? localStorage : sessionStorage),
    read(area, name) { return this._at(area).getItem(name); },
    write(area, name, value) { this._at(area).setItem(name, value); },
    drop(area, name) { this._at(area).removeItem(name); },
    names(area) { return Object.keys(this._at(area)); },
    /** サーバーに「この版は古い」と断られた: 同じ版で開いた窓が、もう上書きしないように、保存してある版の印を替える（新しい版の窓がもう替えていれば、そのまま） */
    _outdate() { try { if (this.read('local', SAVED.BUILD) === APP_BUILD) { this.write('local', SAVED.BUILD, `after ${APP_BUILD}`); } } catch (e) { /* 読めない・書けないブラウザでは、保存そのものができない */ } },
};

/** 失敗 e で済まなかった仕事を、15秒後にもう一度行う。同じ種類の前の予約は取り消す（e を省くと、取り消すだけ）。サーバーが理由を答えたもの（断り・時間内に終わらない計算）は、送り直しても同じなので、予約しない */
const retries = {};
function retryLater(kind, e, job) {
    clearTimeout(retries[kind]?.timer);
    if (canRetry(e)) retries[kind] = { job, timer: setTimeout(job, 15000) }; else delete retries[kind];
}
/** 予約してあるやり直しを、待たずに全部行う（つながり直したとき） */
function retryNow() { Object.values(retries).forEach(({ job, timer }) => { clearTimeout(timer); job(); }); }
/** やり直せば済みうる失敗か */
const canRetry = e => !!e && !e.settled;

/** 開いているページの URL の条件（出ている計算・推定・経路は、この条件の答え）。サーバーが読みそろえた値（ASKED）を使い、URL を自分で読まない */
const PAGE_QUERY = new URLSearchParams(ASKED);
/** JSON の表を読む。書いていない・壊れていれば {} */
function readTable(text) { try { return JSON.parse(text || '{}') || {}; } catch (e) { return {}; } }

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
/** 下に固定した帯の高さを、style.css の変数に伝える（知らせと、キーボードで移った欄が避ける。中身・言語・幅で変わるので、測る） */
function tellHeight(el, name) {
    if (el && window.ResizeObserver) new ResizeObserver(([seen]) => document.documentElement.style.setProperty(`--${name}`, seen.borderBoxSize[0].blockSize + 'px')).observe(el);
}

/** 確認の窓を、答えずに閉じる（取り消しと同じ） */
function dismissQuestions() { document.querySelectorAll('.custom-confirm-overlay').forEach(o => o.dismiss?.()); }
/** 窓を、× を押したのと同じ手順で閉じる（入力の途中なら聞く）。× の無い窓は、Esc と「戻る」で閉じられない */
function pressClose(modal) {
    const cross = modal.querySelector('.modal-close');
    if (!cross) throw new Error('modal without a close button: ' + modal.id);
    cross.click();
}
function openModals() { return [...document.querySelectorAll('.modal')].filter(isOpen); }

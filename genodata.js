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
function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

/** infer.php に聞いて答えの JSON を返す。つながらない・20秒待っても返らない・JSON でないときは例外 */
const timedOut = () => Object.assign(new Error('no answer in time'), { name: 'TimeoutError' });   // 理由つきの中断を知らないブラウザは、AbortError を投げる
async function askServer(body, wait = 20000) {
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
 * 入力の途中の画面（登録・家系図の入力の保存）は、やめられるようにこれを使わず、欄だけを止める（app.js の lockInputs）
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

if (typeof window !== 'undefined') {
    window.GenoData = GenoData;
}

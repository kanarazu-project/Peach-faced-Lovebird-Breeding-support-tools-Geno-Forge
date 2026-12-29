/**
 * 組の評価（近交係数・交配の可否・健康の規則）を画面に出す
 *
 * 計算は genetics.php の PairEvaluator にだけある（infer.php の action: pair）。
 * ここに置くのは、送る記録の用意と、返った符号・数値を画面の言語の文にすることだけ。
 */

// ============================================================
// BreedingValidator - 交配の可否の文言と、家系図の「事実・計画」の区別（判定は genetics.php の PairEvaluator）
// ============================================================

const BreedingValidator = {
    
    // v7.0: 翻訳対応メッセージ取得
    _msg(key, fallback) {
        const T = window.T || {};
        return T[key] || fallback;
    },

    // メッセージ定義（翻訳キー対応）
    get MESSAGES() {
        return {
            DANGER: this._msg('bv_danger', 'These birds are too closely related'),
            WARNING: this._msg('bv_warning', 'These birds are closely related'),
            SEX_MALE: this._msg('bv_sex_male', 'Please select a male for sire'),
            SEX_FEMALE: this._msg('bv_sex_female', 'Please select a female for dam'),
            SAME_BIRD: this._msg('bv_same_bird', 'Same individual'),
            PEDIGREE_CONFLICT: this._msg('bv_pedigree_conflict', 'This bird cannot be placed. Please manually modify the pedigree data.')
        };
    },
    
    /**
     * 遺伝情報推定の可否を判定
     * @param {string} mode - 'fact' | 'plan'
     * @returns {boolean}
     */
    canEstimateGenetics(mode) {
        return mode === 'plan';
    }
};


// ============================================================
// HealthGuardian - 健康評価の文言と色（判定は genetics.php の PairEvaluator）
// ============================================================

const HealthGuardian = {
    // 重さの呼び名はこの4つだけ（以前は同じ重さを「危険」「繁殖非推奨」「交配禁止」「繁殖禁止レベル」と呼んでいた）。critical は禁止（canBreed が false）と同じ
    get RISK_LEVELS() {
        return {
            critical: { color: '#ef4444', bg: 'rgba(239,68,68,0.15)', icon: '🚫', label: uiText('risk_critical') },
            high: { color: '#f59e0b', bg: 'rgba(245,158,11,0.15)', icon: '⚠️', label: uiText('risk_high') },
            moderate: { color: '#eab308', bg: 'rgba(234,179,8,0.15)', icon: '⚡', label: uiText('risk_moderate') },
            safe: { color: '#10b981', bg: 'rgba(16,185,129,0.15)', icon: '✓', label: uiText('risk_safe') }
        };
    },

    // v7.0: 翻訳対応サマリー
    _generateSummary(canBreed, riskLevel, blocks, warnings) {
        if (!canBreed) return `⛔ ${uiText('risk_critical')}: ${blocks[0].message}`;
        if (riskLevel === 'high') return `⚠️ ${uiText('risk_high')}: ${warnings.find(w => w.severity === 'high').message}`;
        if (riskLevel === 'moderate') return `⚡ ${uiText('risk_moderate')}`;
        return `✓ ${uiText('summary_safe')}`;
    },

    getRiskStyle(level) { return this.RISK_LEVELS[level] || this.RISK_LEVELS.safe; }
};

// グローバル公開
window.BreedingValidator = BreedingValidator;
window.HealthGuardian = HealthGuardian;

// ============================================================
// PairJudge - 組の評価をサーバー（genetics.php の PairEvaluator）に聞き、答えの符号を画面の言葉にする
// ============================================================

const PairJudge = {
    /**
     * 2羽の近交係数・交配の可否・健康の評価。送るのは、2羽と祖先の番号（その場かぎりの通し番号）・性別・羽色・遺伝子型・血統欄・近親の世代数だけで、
     * 名前・コード・メモは送らない。つながらない・答えが読めないときは例外
     * around: 登録の記録の代わりに使う個体（家系図の上の祖先。FamilyMap.placedBirds）
     * @returns {Promise<{f: number, validation: Object, health: Object}>}
     */
    async ask(sire, dam, mode = 'plan', around = []) {
        const answer = await askServer(JSON.stringify(this.request(sire, dam, mode, around)));
        if (!answer || !answer.success) throw new Error(answer?.error || 'pair');
        return { f: answer.f, unrecorded: answer.unrecorded, halfRecorded: answer.halfRecorded, sharedParents: answer.sharedParents, ancestorF: answer.ancestorF, validation: this._validation(answer.validation), health: this._health(answer.health),
            ifUnknown: (answer.ifUnknown || []).map(x => ({ ...x, ...this._text(x) })) };
    },

    /** 近交係数が拠っている仮定の断り [{id, text}]。組の評価を出すどの画面も、これを出す（以前は画面ごとに書いていて、配合結果は親が不明でも黙っていた） */
    kinshipNotes({ unrecorded, halfRecorded, sharedParents, ancestorF }, sire, dam) {
        const names = sides => () => sides.map(s => (s === 'sire' ? '♂ ' + (sire.name || uiText('sire')) : '♀ ' + (dam.name || uiText('dam')))).join(', ');
        return [unrecorded.length && { id: 'Unrecorded', text: uiText('health_unrecorded').replace('{names}', names(unrecorded)) },
            halfRecorded.length && !sharedParents.length && { id: 'HalfRecorded', text: uiText('health_partly').replace('{names}', names(halfRecorded)) },
            sharedParents.length && { id: 'SharedParent', text: uiText('shared_parent_unknown') },
            ancestorF != null && { id: 'SharedAncestor', text: uiText('shared_ancestor_unknown').replace('{f}', (ancestorF * 100).toFixed(2)) }].filter(Boolean);
    },

    /** 「不明」の座位しだいで当てはまる注意の文。無ければ空 */
    unsureText({ ifUnknown }) {
        return ifUnknown.length ? `❓ ${uiText('health_if_unknown')}: ${ifUnknown.map(x => x.message).join(' / ')}` : '';
    },

    PLACE: 'place:',   // 家系図の、名前の無い個体の番号の頭（FamilyMap.placedBirds）

    /** その場かぎりの通し番号。of(id) は番号、record(bird) は送る形（性別・羽色・遺伝子型・血統欄・近親の世代数だけ） */
    numbering() {
        // 血統欄の、手で書いた祖先は、同じ鳥の名前（BirdDB.nameKey）なら同じ番号。「不明」と書いた祖先は、書いていないのと同じ
        const known = BirdDB.knownIds(), numbers = new Map(), number = k => { if (!numbers.has(k)) numbers.set(k, 'b' + (numbers.size + 1)); return numbers.get(k); };
        // at は、その名前が書いてある欄（sire_dam など）。雄の欄と雌の欄に同じ名前があっても、同じ1羽ではない
        const of = id => number('#' + id), ancestor = (id, at) => (!id ? null : known.has(String(id)) || String(id).startsWith(this.PLACE) ? of(id) : BirdDB.isUnknownName(id) ? null : number((/dam$/.test(at) ? '♀' : '♂') + BirdDB.nameKey(id)));
        const pedigree = bird => (bird.pedigree ? Object.fromEntries(Object.entries(bird.pedigree).map(([k, id]) => [k, ancestor(id, k)]).filter(([, n]) => n)) : undefined);
        const sideOf = bird => (bird.sex === 'female' ? 'dam' : 'sire');
        const record = bird => ({ id: bird.id == null ? undefined : ancestor(bird.id, sideOf(bird)) || of(bird.id), sex: bird.sex, inbreedingGen: bird.inbreedingGen || 0,
            genotype: bird.genotype || {}, observed: bird.observed || (bird.phenotype && typeof bird.phenotype === 'object' ? bird.phenotype : {}), pedigree: pedigree(bird), ...(bird.away || BirdDB.isAway(bird) ? { away: true } : {}) });
        return { of, ancestor, pedigree, record, sideOf };
    },

    request(sire, dam, mode, around = []) {
        const { of, ancestor, pedigree, record, sideOf } = this.numbering();
        // 祖先: 血統欄に出てくる登録済みの個体を、たどれるだけ（同じ系統の続けがけを数えるので、性別・羽色・遺伝子型も送る）
        // 登録から消した個体は控えから引く。登録に無い、手で書いた祖先と、親の欄が空いている登録済みの祖先は、
        // その父母を血統欄に書いている個体も送る（父母が、別の子の記録にだけあることがある）
        const found = new Map(), asked = new Set(), queue = [sire, dam].filter(b => b.id != null).map(b => [b.id, sideOf(b)]), placed = new Map(around.map(b => [b.id, b]));
        BirdDB.withSnapshot(() => {
            const left = new Map(BirdDB.leftBirds().map(b => [b.id, b])), all = [...around, ...[...BirdDB.getAllBirds(), ...left.values()].filter(b => !placed.has(b.id))];
            const line = b => Object.entries(b.pedigree || {}).filter(([, id]) => id).map(([k, id]) => [id, k]), writers = new Map();
            all.forEach(b => line(b).forEach(([id, k]) => {
                if (!b.pedigree[k + '_sire'] && !b.pedigree[k + '_dam']) return;
                const n = ancestor(id, k); if (n) writers.set(n, (writers.get(n) || new Set()).add(b));
            }));
            [sire, dam].forEach(b => queue.push(...line(b)));
            while (queue.length) {
                const [id, k] = queue.pop(), n = ancestor(id, k);
                if (!n || asked.has(n)) continue;
                asked.add(n);
                const bird = placed.get(id) || BirdDB.getBird(id) || left.get(id);
                [...(bird ? [bird] : []), ...(bird?.pedigree?.sire && bird.pedigree.dam ? [] : writers.get(n) || [])].forEach(b => {
                    if (found.has(b.id)) return;
                    found.set(b.id, b); queue.push([b.id, sideOf(b)], ...line(b));
                });
            }
        });
        return { action: 'pair', mode, sire: record(sire), dam: record(dam), birds: [...found.values()].map(b => ({ ...record(b), pedigree: pedigree(b) || {} })) };
    },

    /** 可否の符号 → { allowed, type, reason?, warning? } */
    _validation({ allowed, type, rule }) {
        const text = rule && BreedingValidator.MESSAGES[rule.toUpperCase()];
        return { allowed, type: type || undefined, ...(allowed ? (text ? { warning: '⚠️ ' + text } : {}) : { reason: text }) };
    },

    /** 健康の評価の符号 → 項目ごとの文 { message, detail, action } と、総合の見出し */
    _health(h) {
        const items = list => list.map(x => ({ ...x, ...this._text(x) }));
        const blocks = items(h.blocks), warnings = items(h.warnings), risks = items(h.risks);
        return { ...h, blocks, warnings, risks, riskStyle: HealthGuardian.getRiskStyle(h.riskLevel),
            summary: HealthGuardian._generateSummary(h.canBreed, h.riskLevel, blocks, [...warnings, ...risks]) };
    },

    /** 続けがけの系統の名前（INO・パリッド・ファロー） */
    lineageName(key) { return GenoData.health().lineages[key].name[typeof LANG !== 'undefined' && LANG === 'ja' ? 'ja' : 'en']; },

    _text(x) {
        if (x.lineage) {
            const p = { type: x.colour ? keyToLabel(x.colour) : this.lineageName(x.lineage), gen: x.gen }, key = `${x.lineage}_limit_`;
            // 色名だけを書くと、色違いの INO（ルチノーの代わりのクリーミノ）なら良いと読める
            const action = name => uiText(key + name, { ...p, type: this.lineageName(x.lineage) }) + (x.colour ? ' — ' + uiText('ino_same_lineage', p) : '');
            return x.rule === 'lineage_exceeded'
                ? { message: uiText(key + 'exceeded', p), detail: uiText(`hg_${x.lineage}_reason`, p), action: action('action') }
                : { message: uiText(key + 'warning', p), detail: uiText(key + 'detail', p), action: action('action_plan') };
        }
        const pct = ((x.f || 0) * 100).toFixed(2);
        return {
            double_factor: () => ({ message: uiText('dark_df_message'), detail: uiText('dark_df_detail'), action: uiText('dark_df_action') }),
            f_critical: () => ({ message: uiText('f_critical_message', { f: pct }), detail: uiText('f_critical_detail'), action: uiText('f_critical_action') }),
            f_high: () => ({ message: uiText('f_high_message', { f: pct }), detail: uiText('f_high_detail'), action: uiText('f_high_action') }),
            f_moderate: () => ({ message: uiText('f_moderate_message', { f: pct }), detail: uiText('f_moderate_detail'), action: uiText('f_moderate_action') }),
            many_splits: () => ({ message: uiText('multi_split_message', { m: x.male, f: x.female }), detail: uiText('multi_split_detail'), action: uiText('multi_split_action') }),
            general_limit: () => ({ message: uiText('general_limit_message', { gen: x.gen }), detail: uiText('general_limit_detail'), action: uiText('general_limit_action') })
        }[x.rule]();
    }
};

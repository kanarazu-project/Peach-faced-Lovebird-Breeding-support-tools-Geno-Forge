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
            DANGER: this._msg('bv_danger', 'Dangerous pairing. Reduced survival rate is inevitable.'),
            WARNING: this._msg('bv_warning', 'This pairing is considered taboo in competitive breeding'),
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
    // v7.0: 翻訳対応ヘルパー
    _t(key, fallback) {
        const T = window.T || {};
        return T[key] || fallback;
    },

    // v7.0: パラメータ置換付き翻訳 (例: "{type}系近親{gen}世代目" → "ルチノー系近親2世代目")
    _tp(key, params, fallback) {
        let text = this._t(key, fallback);
        if (params) {
            Object.keys(params).forEach(k => {
                text = text.replace(new RegExp(`\\{${k}\\}`, 'g'), params[k]);
            });
        }
        return text;
    },

    // 系統ごとの、訳が無いときの英文
    LINEAGE_TEXT: {
        ino: { reason: 'Immune vulnerability due to melanin deficiency (Lutino/Creamino/Pure White)', over: 'Immune collapse risk',
            detail: 'Different bloodline required for next generation' },
        pallid: { name: 'Pallid', reason: 'Immune vulnerability due to reduced melanin', over: 'Weakness risk',
            detail: 'Different bloodline required for next generation' },
        fallow: { name: 'Fallow', reason: 'Weakness due to melanin synthesis disorder', over: 'Weakness fixation risk',
            detail: 'Risk of weakness becoming fixed' }
    },
    // 重さの呼び名はこの4つだけ（以前は同じ重さを「危険」「繁殖非推奨」「交配禁止」「繁殖禁止レベル」と呼んでいた）。critical は禁止（canBreed が false）と同じ
    get RISK_LEVELS() {
        return {
            critical: { color: '#ef4444', bg: 'rgba(239,68,68,0.15)', icon: '🚫', label: this._t('risk_critical', 'Breeding prohibited') },
            high: { color: '#f59e0b', bg: 'rgba(245,158,11,0.15)', icon: '⚠️', label: this._t('risk_high', 'High Risk') },
            moderate: { color: '#eab308', bg: 'rgba(234,179,8,0.15)', icon: '⚡', label: this._t('risk_moderate', 'Caution') },
            safe: { color: '#10b981', bg: 'rgba(16,185,129,0.15)', icon: '✓', label: this._t('risk_safe', 'Safe') }
        };
    },

    // v7.0: 翻訳対応サマリー
    _generateSummary(canBreed, riskLevel, blocks, warnings) {
        if (!canBreed) return `⛔ ${this._t('risk_critical', 'Breeding prohibited')}: ${blocks[0].message}`;
        if (riskLevel === 'high') return `⚠️ ${this._t('risk_high', 'High Risk')}: ${warnings[0].message}`;
        if (riskLevel === 'moderate') return `⚡ ${this._t('risk_moderate', 'Caution')}`;
        return `✓ ${this._t('summary_safe', 'Health Risk: Low')}`;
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
     * @returns {Promise<{f: number, validation: Object, health: Object}>}
     */
    async ask(sire, dam, mode = 'plan') {
        const answer = await askServer(JSON.stringify(this.request(sire, dam, mode)));
        if (!answer || !answer.success) throw new Error(answer?.error || 'pair');
        return { f: answer.f, unrecorded: answer.unrecorded, validation: this._validation(answer.validation), health: this._health(answer.health) };
    },

    /** その場かぎりの通し番号。of(id) は番号、record(bird) は送る形（性別・羽色・遺伝子型・血統欄・近親の世代数だけ） */
    numbering() {
        const numbers = new Map(), of = id => { const k = String(id); if (!numbers.has(k)) numbers.set(k, 'b' + (numbers.size + 1)); return numbers.get(k); };
        const pedigree = bird => (bird.pedigree ? Object.fromEntries(Object.entries(bird.pedigree).filter(([, id]) => id).map(([k, id]) => [k, of(id)])) : undefined);
        const record = bird => ({ id: bird.id == null ? undefined : of(bird.id), sex: bird.sex, inbreedingGen: bird.inbreedingGen || 0,
            genotype: bird.genotype || {}, observed: bird.observed || {}, pedigree: pedigree(bird) });
        return { of, pedigree, record };
    },

    request(sire, dam, mode) {
        const { of: number, pedigree, record } = this.numbering();
        // 祖先: 血統欄に出てくる登録済みの個体を、たどれるだけ（同じ系統の続けがけを数えるので、性別・羽色・遺伝子型も送る）
        const found = new Map(), queue = [sire, dam].filter(b => b.id != null).map(b => b.id);
        BirdDB.withSnapshot(() => {
            [sire, dam].forEach(b => queue.push(...Object.values(b.pedigree || {})));
            while (queue.length) {
                const id = queue.pop(), bird = id && !found.has(id) ? BirdDB.getBird(id) : null;
                if (!bird) continue;
                found.set(id, bird);
                queue.push(...Object.values(bird.pedigree || {}));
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
            summary: HealthGuardian._generateSummary(h.canBreed, h.riskLevel, blocks, warnings) };
    },

    _text(x) {
        const t = (key, params, fallback) => HealthGuardian._tp(key, params, fallback);
        if (x.lineage) {
            const text = HealthGuardian.LINEAGE_TEXT[x.lineage], type = x.colour ? keyToLabel(x.colour) : text.name, p = { type, gen: x.gen };
            return x.rule === 'lineage_exceeded'
                ? { message: t(`${x.lineage}_limit_exceeded`, p, `${type} lineage generation ${x.gen} - ${text.over}`), detail: t(`hg_${x.lineage}_reason`, p, text.reason),
                    action: t(`${x.lineage}_limit_action`, p, `Please introduce ${type} from a different bloodline`) }
                : { message: t(`${x.lineage}_limit_warning`, p, `${type} lineage generation ${x.gen} - Limit reached next generation`), detail: t(`${x.lineage}_limit_detail`, p, text.detail),
                    action: t(`${x.lineage}_limit_action_plan`, p, `Plan to acquire ${type} from different bloodline before next breeding`) };
        }
        const pct = ((x.f || 0) * 100).toFixed(2);
        return {
            double_factor: () => ({ message: t('dark_df_message', {}, 'DF×DF pairing - Reduced body size risk'), detail: t('dark_df_detail', {}, 'All offspring will be DF(D/D) with tendency for reduced body size'), action: t('dark_df_action', {}, 'Recommend introducing SF/Light individuals') }),
            f_critical: () => ({ message: t('f_critical_message', { f: pct }, `Inbreeding coefficient F=${pct}% - Breeding prohibited`), detail: t('f_critical_detail', {}, 'Equivalent to parent-child or full siblings'), action: t('f_critical_action', {}, 'Please introduce individuals from completely different bloodline') }),
            f_high: () => ({ message: t('f_high_message', { f: pct }, `Inbreeding coefficient F=${pct}% - High risk`), detail: t('f_high_detail', {}, 'Equivalent to half-siblings'), action: t('f_high_action', {}, 'Strongly recommend introducing different bloodline') }),
            f_moderate: () => ({ message: t('f_moderate_message', { f: pct }, `Inbreeding coefficient F=${pct}%`), detail: t('f_moderate_detail', {}, 'Equivalent to cousins'), action: t('f_moderate_action', {}, 'Continuous pedigree management required') }),
            many_splits: () => ({ message: t('multi_split_message', { m: x.male, f: x.female }, `Multi-split pairing (${x.male}×${x.female})`), detail: t('multi_split_detail', {}, 'Risk of unpredictable results or weak offspring'), action: t('multi_split_action', {}, 'Narrow target traits and fix gradually') }),
            general_limit: () => ({ message: t('general_limit_message', { gen: x.gen }, `General trait generation ${x.gen}`), detail: t('general_limit_detail', {}, 'Possible reduced vitality'), action: t('general_limit_action', {}, 'Consider refreshing entire bloodline') })
        }[x.rule]();
    }
};

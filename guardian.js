/**
 * Agapornis Gene-Forge v7.0
 * 虚弱体質回避ガードレール (Health Guardian)
 *
 * v7.0変更点:
 * - i18n: 不足していた翻訳キー追加（summary_no_breed, summary_caution）
 *
 * v6.7.5変更点:
 * - SSOT化: _getINOTypeName()をCOLOR_LABELS参照に変更
 * - genetics.phpのAgapornisLoci::labels()がSSOT
 * - INO/Creamino/Pure White の健康リスク管理強化
 * - parblue短縮形統一: bb→aqaq, tqb→tqaq, +b→+aq
 */

// ============================================================
// BreedingValidator - 近親交配制御システム
// ============================================================

const BreedingValidator = {
    
    // 閾値定義
    THRESHOLDS: {
        ABSOLUTE: 0.25,    // 親子・全兄弟（絶対禁止）
        HIGH_RISK: 0.125   // 半兄弟・祖父孫（計画モードで禁止）
    },
    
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
     * 交配の妥当性を検証
     * @param {Object} sire - 父個体
     * @param {Object} dam - 母個体
     * @param {string} mode - 'fact' | 'plan'
     * @returns {Object} { allowed, reason?, warning?, type? }
     */
    validate(sire, dam, mode = 'plan') {
        
        // ========================================
        // 事実矛盾チェック（両モード共通）
        // ========================================
        
        if (sire.sex !== 'male') {
            return { allowed: false, reason: this.MESSAGES.SEX_MALE, type: 'fact' };
        }
        if (dam.sex !== 'female') {
            return { allowed: false, reason: this.MESSAGES.SEX_FEMALE, type: 'fact' };
        }
        // 手で入力した個体には ID が無い。どちらも無いことを「同じ個体」とは読まない
        if (sire.id != null && sire.id === dam.id) {
            return { allowed: false, reason: this.MESSAGES.SAME_BIRD, type: 'fact' };
        }
        
        // 循環参照チェック: 矛盾は、互いが互いの祖先になっているときだけ。一方だけが他方の祖先（父 × 娘・祖父 × 孫）は
        // 実際にありうる交配なので、下の近交の基準（近交係数）で判定する。以前は「血統データを直してください」と拒んでいた
        if (this._isAncestorOf(sire, dam) && this._isAncestorOf(dam, sire)) {
            return { allowed: false, reason: this.MESSAGES.PEDIGREE_CONFLICT, type: 'fact' };
        }
        
        // ========================================
        // 絶対禁止（両モードで阻止）
        // ========================================
        
        if (this._isParentChild(sire, dam)) {
            return { allowed: false, reason: this.MESSAGES.DANGER, type: 'absolute' };
        }
        if (this._isFullSibling(sire, dam)) {
            return { allowed: false, reason: this.MESSAGES.DANGER, type: 'absolute' };
        }
        
        // ========================================
        // 近交係数チェック
        // ========================================
        
        const ic = this.calcInbreedingCoefficient(sire, dam);
        
        // 25%以上（計算で検出された場合）
        if (ic >= this.THRESHOLDS.ABSOLUTE) {
            return { allowed: false, reason: this.MESSAGES.DANGER, type: 'absolute' };
        }
        
        // 12.5%以上
        if (ic >= this.THRESHOLDS.HIGH_RISK) {
            if (mode === 'fact') {
                return { allowed: true, warning: '⚠️ ' + this.MESSAGES.WARNING };
            } else {
                return { allowed: false, reason: this.MESSAGES.WARNING, type: 'ethics' };
            }
        }
        
        // ========================================
        // 通過
        // ========================================
        return { allowed: true };
    },
    
    /**
     * 遺伝情報推定の可否を判定
     * @param {string} mode - 'fact' | 'plan'
     * @returns {boolean}
     */
    canEstimateGenetics(mode) {
        return mode === 'plan';
    },
    
    /**
     * この父母から生まれる子の近交係数（Wright の F）＝ 父と母の血縁係数（kinship）。
     * 血統は、2羽の記録の血統欄（曽祖父母まで）と、登録済みの個体の記録（BirdDB）をつないで親子の表にし、
     *   φ(a, a) = (1 + F_a) / 2、φ(a, b) = (φ(aの父, b) + φ(aの母, b)) / 2（a は b の祖先でない側）
     * で求める。共通祖先を経路ごとに数えるので、共通祖先の祖先を二重に数えず、一方が他方の祖先である組も数える。
     * 親が記録に無い個体は、血縁の無い始祖として扱う。
     * @param {Object} sire - 父個体
     * @param {Object} dam - 母個体
     * @returns {number} 近交係数（0.0 - 1.0）
     */
    calcInbreedingCoefficient(sire, dam) {
        if (!sire || !dam) return 0;
        // まとめて読むあいだ（BirdDB.withSnapshot。記録は変わらない）は、登録済みの同じ2羽を1度だけ計算する。繁殖計画は同じ組を何度も調べる
        const snapshot = typeof BirdDB !== 'undefined' && BirdDB._snapshot;
        const registered = bird => { const own = BirdDB.getBird(bird.id); return !!own && own.pedigree === bird.pedigree; };
        if (!snapshot || !registered(sire) || !registered(dam)) return this._kinship(sire, dam);
        if (!this._pairs.has(snapshot)) this._pairs.set(snapshot, new Map());
        const known = this._pairs.get(snapshot), pair = JSON.stringify([sire.id, dam.id]);
        if (!known.has(pair)) known.set(pair, this._sharedKinship(snapshot, sire, dam));
        return known.get(pair);
    },

    _pairs: new WeakMap(),
    _shared: new WeakMap(),

    /**
     * まとめて読むあいだの血縁係数。個体ごとの親子の表を1つにまとめ、世代の深さと途中の値を全部の組で使い回す
     * （以前は組ごとに表を作り直し、200羽の繁殖計画に十数秒かかった）。表が食い違う個体・仮の祖先を置いた個体は、組ごとの計算（_kinship）に回す
     */
    _sharedKinship(snapshot, sire, dam) {
        if (!this._shared.has(snapshot)) this._shared.set(snapshot, { rows: {}, depth: {}, kin: {}, clean: new Map() });
        const all = this._shared.get(snapshot);
        const clean = bird => {
            const id = String(bird.id);
            if (!all.clean.has(id)) {
                const own = this._parentTable([bird]), rows = { [id]: [null, null] };
                Object.values(own).forEach(row => row.forEach(p => { if (p) rows[p] = [null, null]; }));
                Object.assign(rows, own);
                const ids = Object.keys(rows), ok = ids.every(x => x[0] !== '(' && (!all.rows[x] || (all.rows[x][0] === rows[x][0] && all.rows[x][1] === rows[x][1])));
                if (ok) ids.forEach(x => { all.rows[x] = rows[x]; });
                all.clean.set(id, ok);
            }
            return all.clean.get(id);
        };
        return clean(sire) && clean(dam) ? this._kin(all.rows, all.depth, all.kin, String(sire.id), String(dam.id)) : this._kinship(sire, dam);
    },

    _kinship(sire, dam) {
        // ID の無い個体（手で入力した個体）は、ほかのどの個体とも別の個体として扱う
        const own = (bird, id) => (bird.id == null ? { ...bird, id } : bird);
        sire = own(sire, '(sire)'); dam = own(dam, '(dam)');
        return this._kin(this._parentTable([sire, dam]), {}, {}, String(sire.id), String(dam.id));
    },

    /** 親子の表 parents の上での、a と b の血縁係数。depthMemo・kinMemo は途中の値の控え */
    _kin(parents, depthMemo, kinMemo, one, other) {
        // 世代の深さ（始祖 0）。血統の循環は 0 で打ち切る
        const depth = (id, seen = new Set()) => {
            if (id in depthMemo) return depthMemo[id];
            if (seen.has(id)) return 0;
            seen.add(id);
            const p = parents[id];
            const d = p ? 1 + Math.max(...p.map(x => (x ? depth(x, seen) : -1)), -1) : 0;
            seen.delete(id);
            return (depthMemo[id] = d);
        };
        const kin = (a, b) => {
            if (!a || !b) return 0;
            const key = a < b ? a + '|' + b : b + '|' + a;
            if (key in kinMemo) return kinMemo[key];
            kinMemo[key] = 0;
            let v;
            if (a === b) {
                const p = parents[a];
                v = 0.5 * (1 + (p ? kin(p[0], p[1]) : 0));
            } else {
                // 深い側（もう一方の祖先ではあり得ない側）を親へ展開する
                const [x, y] = depth(a) >= depth(b) ? [a, b] : [b, a];
                const p = parents[x];
                v = p ? 0.5 * (kin(p[0], y) + kin(p[1], y)) : 0;
            }
            return (kinMemo[key] = v);
        };
        return kin(one, other);
    },

    /**
     * 親子の表 { 個体のID: [父のID, 母のID] }。起点の個体の血統欄（父・母・祖父母・曽祖父母）と、
     * そこに出てくる個体のうち登録済みのものの記録を、たどれるだけつなぐ。
     *   登録済みの個体の父母は、その個体自身の記録を優先する。子孫の血統欄はその写しなので、食い違えば古い写しとして、その先を使わない
     *   途中の個体が空欄で、その先の祖先だけ書いてあるとき（父が不明で、父方の祖父母だけ分かる）は、空欄に仮の個体を置いてつなぐ
     *   （以前はそこで切れて、同じ祖父母を持つ2羽が F = 0 になっていた。2羽の不明な父どうしは、別の個体として数える）
     */
    _parentTable(birds) {
        const table = {}, assumed = new Set();
        const found = new Map();   // 1回の計算の中では、同じ個体の記録を1度だけ読む
        const lookup = id => {
            if (!found.has(id)) found.set(id, (typeof BirdDB !== 'undefined' && BirdDB.getBird) ? BirdDB.getBird(id) : null);
            return found.get(id);
        };
        const SIDES = ['sire', 'dam'];
        // 血統欄を持たない個体（家系図の画面で選んだ個体は ID だけを渡す）は、登録済みの自分の記録からたどる
        const start = birds.map(b => (b.pedigree ? b : lookup(b.id) || b));
        const own = id => (start.find(b => String(b.id) === String(id)) || lookup(id) || {}).pedigree || {};
        const queue = [...start], done = new Set();
        while (queue.length) {
            const b = queue.shift();
            if (!b || b.id == null || done.has(String(b.id))) continue;
            done.add(String(b.id));
            const p = b.pedigree || {}, fields = Object.keys(p).filter(k => p[k]);
            // id の父母を表に入れ、祖先へ進む。path は b の血統欄での id の位置（b 自身は ''）
            const walk = (id, path) => SIDES.forEach((side, i) => {
                const field = path ? path + '_' + side : side, copy = p[field] || null, real = own(id)[side] || copy;
                const row = table[id] || (table[id] = [null, null]), current = row[i];
                let parent = real && String(real);
                if (!parent) {
                    if (!fields.some(k => k.startsWith(field + '_'))) return;
                    parent = current || `(${id}:${side})`;
                    if (!current) assumed.add(parent);
                }
                if (!current || (assumed.has(current) && !assumed.has(parent))) {
                    if (current && !table[parent]) table[parent] = table[current];   // 仮の個体が誰か分かったら、その父母を引き継ぐ
                    row[i] = parent;
                }
                const r = lookup(parent);
                if (r && !done.has(parent)) queue.push(r);
                // b の血統欄は曾祖父母（3段）まで。その先は、登録済みの祖先の記録を起点にしてたどる
                if ((!copy || String(copy) === parent) && field.split('_').length < 3) walk(parent, field);
            });
            if (fields.length) walk(String(b.id), '');
        }
        return table;
    },

    /**
     * 近交係数の評価メッセージを取得
     * @param {number} ic - 近交係数
     * @returns {Object} { level, message }
     */
    evaluateInbreeding(ic) {
        if (ic >= this.THRESHOLDS.ABSOLUTE) {
            return { 
                level: 'danger', 
                message: this.MESSAGES.DANGER
            };
        }
        if (ic >= this.THRESHOLDS.HIGH_RISK) {
            return { 
                level: 'warning', 
                message: this.MESSAGES.WARNING
            };
        }
        return { level: 'ok', message: null };
    },
    
    // ========================================
    // 内部メソッド - 血縁関係判定
    // ========================================
    
    _isAncestorOf(ancestor, descendant) {
        if (!descendant.pedigree) return false;
        const ancestorIds = this._getAllAncestorIds(descendant);
        return ancestorIds.includes(ancestor.id);
    },
    
    _getAllAncestorIds(bird) {
        if (!bird.pedigree) return [];
        return [
            bird.pedigree.sire,
            bird.pedigree.dam,
            bird.pedigree.sire_sire,
            bird.pedigree.sire_dam,
            bird.pedigree.dam_sire,
            bird.pedigree.dam_dam,
            bird.pedigree.sire_sire_sire,
            bird.pedigree.sire_sire_dam,
            bird.pedigree.sire_dam_sire,
            bird.pedigree.sire_dam_dam,
            bird.pedigree.dam_sire_sire,
            bird.pedigree.dam_sire_dam,
            bird.pedigree.dam_dam_sire,
            bird.pedigree.dam_dam_dam
        ].filter(Boolean);
    },
    
    _isParentChild(sire, dam) {
        // sireがdamの親、またはdamがsireの親
        const sireParents = [sire.pedigree?.sire, sire.pedigree?.dam].filter(Boolean);
        const damParents = [dam.pedigree?.sire, dam.pedigree?.dam].filter(Boolean);
        
        return sireParents.includes(dam.id) || damParents.includes(sire.id);
    },
    
    _isFullSibling(sire, dam) {
        // 父母が両方同じ
        if (!sire.pedigree?.sire || !sire.pedigree?.dam) return false;
        if (!dam.pedigree?.sire || !dam.pedigree?.dam) return false;
        
        return sire.pedigree.sire === dam.pedigree.sire && 
               sire.pedigree.dam === dam.pedigree.dam;
    },
    
    _isHalfSibling(sire, dam) {
        // 父または母が同じ（全兄弟は除く）
        if (this._isFullSibling(sire, dam)) return false;
        
        const shareSire = sire.pedigree?.sire && sire.pedigree.sire === dam.pedigree?.sire;
        const shareDam = sire.pedigree?.dam && sire.pedigree.dam === dam.pedigree?.dam;
        
        return shareSire || shareDam;
    },
    
    _isGrandparentGrandchild(sire, dam) {
        // sireがdamの祖父母、またはdamがsireの祖父母
        const sireGrandparents = [
            sire.pedigree?.sire_sire, sire.pedigree?.sire_dam,
            sire.pedigree?.dam_sire, sire.pedigree?.dam_dam
        ].filter(Boolean);
        const damGrandparents = [
            dam.pedigree?.sire_sire, dam.pedigree?.sire_dam,
            dam.pedigree?.dam_sire, dam.pedigree?.dam_dam
        ].filter(Boolean);
        
        return sireGrandparents.includes(dam.id) || damGrandparents.includes(sire.id);
    },
    
    _isCousin(sire, dam) {
        // 祖父母を共有（親は共有しない）
        if (this._isHalfSibling(sire, dam)) return false;
        
        const sireGrandparents = [
            sire.pedigree?.sire_sire, sire.pedigree?.sire_dam,
            sire.pedigree?.dam_sire, sire.pedigree?.dam_dam
        ].filter(Boolean);
        const damGrandparents = [
            dam.pedigree?.sire_sire, dam.pedigree?.sire_dam,
            dam.pedigree?.dam_sire, dam.pedigree?.dam_dam
        ].filter(Boolean);
        
        return sireGrandparents.some(gp => damGrandparents.includes(gp));
    }
};


// ============================================================
// HealthGuardian - 虚弱体質回避ガードレール（既存）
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

    // v7.0: 翻訳対応 INBREEDING_LIMITS
    get INBREEDING_LIMITS() {
        return {
            ino: { limit: 2, risk: 'critical', reason: this._t('hg_ino_reason', 'Immune vulnerability due to melanin deficiency (Lutino/Creamino/Pure White)'), icon: '🧬' },
            pallid: { limit: 2, risk: 'critical', reason: this._t('hg_pallid_reason', 'Immune vulnerability due to reduced melanin'), icon: '🧬' },
            fallow: { limit: 2, risk: 'high', reason: this._t('hg_fallow_reason', 'Weakness due to melanin synthesis disorder'), icon: '⚗️' },
            general: { limit: 4, risk: 'low', reason: this._t('hg_general_reason', 'Reduced vitality'), icon: '💪' }
        };
    },
    F_THRESHOLDS: { critical: 0.25, high: 0.125, moderate: 0.0625, safe: 0 },
    // v7.0: 翻訳対応 RISK_LEVELS
    get RISK_LEVELS() {
        return {
            critical: { color: '#ef4444', bg: 'rgba(239,68,68,0.15)', icon: '🚫', label: this._t('risk_critical', 'Critical') },
            high: { color: '#f59e0b', bg: 'rgba(245,158,11,0.15)', icon: '⚠️', label: this._t('risk_high', 'High Risk') },
            moderate: { color: '#eab308', bg: 'rgba(234,179,8,0.15)', icon: '⚡', label: this._t('risk_moderate', 'Caution') },
            safe: { color: '#10b981', bg: 'rgba(16,185,129,0.15)', icon: '✓', label: this._t('risk_safe', 'Safe') }
        };
    },

    evaluateHealth(male, female, inbreedingCoef, options = {}) {
        // 羽色だけで登録した個体も、見た目から確定する座位（INO など）は読む
        if (typeof BirdDB !== 'undefined' && BirdDB.withSeenLoci) [male, female] = [male, female].map(b => b && BirdDB.withSeenLoci(b));
        const risks = [], warnings = [], blocks = [];
        const mGeno = this._flatGenotype(male), fGeno = this._flatGenotype(female);
        const mGen = male.inbreedingGen || 0, fGen = female.inbreedingGen || 0;
        this._checkINOLimit(mGeno, fGeno, mGen, fGen, blocks, warnings);
        this._checkPallidLimit(mGeno, fGeno, mGen, fGen, blocks, warnings);
        this._checkFallowLimit(mGeno, fGeno, mGen, fGen, blocks, warnings);
        this._checkDarkDFAccumulation(mGeno, fGeno, warnings);
        this._checkInbreedingCoefficient(inbreedingCoef, blocks, warnings, risks);
        this._checkMultiSplitCross(mGeno, fGeno, warnings);
        this._checkGeneralLimit(mGen, fGen, risks);
        const riskLevel = this._calculateOverallRisk(blocks, warnings, risks);
        return { canBreed: blocks.length === 0, riskLevel, riskStyle: this.RISK_LEVELS[riskLevel], blocks, warnings, risks,
            recommendations: this._generateRecommendations(blocks, warnings, risks, mGeno, fGeno),
            summary: this._generateSummary(blocks.length === 0, riskLevel, blocks, warnings) };
    },

    // v7.0: 翻訳対応チェック関数
    _checkINOLimit(mGeno, fGeno, mGen, fGen, blocks, warnings) {
        if (!this._hasINOGenes(mGeno) || !this._hasINOGenes(fGeno)) return;
        const nextGen = Math.max(mGen, fGen) + 1, limit = this.INBREEDING_LIMITS.ino.limit;
        const inoType = this._getINOTypeName(mGeno, fGeno);
        const p = { type: inoType, gen: nextGen };
        if (nextGen > limit) blocks.push({ type: 'INO_LIMIT_EXCEEDED', severity: 'critical',
            message: this._tp('ino_limit_exceeded', p, `${inoType} lineage generation ${nextGen} - Immune collapse risk`),
            detail: this.INBREEDING_LIMITS.ino.reason,
            action: this._tp('ino_limit_action', p, `Please introduce ${inoType} from a different bloodline`) });
        else if (nextGen === limit) warnings.push({ type: 'INO_LIMIT_WARNING', severity: 'high',
            message: this._tp('ino_limit_warning', p, `${inoType} lineage generation ${nextGen} - Limit reached next generation`),
            detail: this._t('ino_limit_detail', 'Different bloodline required for next generation'),
            action: this._tp('ino_limit_action_plan', p, `Plan to acquire ${inoType} from different bloodline before next breeding`) });
    },
    _checkPallidLimit(mGeno, fGeno, mGen, fGen, blocks, warnings) {
        if (!this._hasPallidGenes(mGeno) || !this._hasPallidGenes(fGeno)) return;
        const nextGen = Math.max(mGen, fGen) + 1, limit = this.INBREEDING_LIMITS.pallid.limit;
        const p = { gen: nextGen };
        if (nextGen > limit) blocks.push({ type: 'PALLID_LIMIT_EXCEEDED', severity: 'critical',
            message: this._tp('pallid_limit_exceeded', p, `Pallid lineage generation ${nextGen} - Weakness risk`),
            detail: this.INBREEDING_LIMITS.pallid.reason,
            action: this._t('pallid_limit_action', 'Please introduce Pallid from a different bloodline') });
        else if (nextGen === limit) warnings.push({ type: 'PALLID_LIMIT_WARNING', severity: 'high',
            message: this._tp('pallid_limit_warning', p, `Pallid lineage generation ${nextGen} - Limit reached next generation`),
            detail: this._t('pallid_limit_detail', 'Different bloodline required for next generation'),
            action: this._t('pallid_limit_action_plan', 'Plan to acquire Pallid from different bloodline before next breeding') });
    },
    _checkFallowLimit(mGeno, fGeno, mGen, fGen, blocks, warnings) {
        if (!this._hasFallowGenes(mGeno) || !this._hasFallowGenes(fGeno)) return;
        const nextGen = Math.max(mGen, fGen) + 1, limit = this.INBREEDING_LIMITS.fallow.limit;
        const p = { gen: nextGen };
        if (nextGen > limit) blocks.push({ type: 'FALLOW_LIMIT_EXCEEDED', severity: 'high',
            message: this._tp('fallow_limit_exceeded', p, `Fallow lineage generation ${nextGen} - Weakness fixation risk`),
            detail: this.INBREEDING_LIMITS.fallow.reason,
            action: this._t('fallow_limit_action', 'Please introduce Fallow from a different bloodline') });
        else if (nextGen === limit) warnings.push({ type: 'FALLOW_LIMIT_WARNING', severity: 'moderate',
            message: this._tp('fallow_limit_warning', p, `Fallow lineage generation ${nextGen} - Limit reached next generation`),
            detail: this._t('fallow_limit_detail', 'Risk of weakness becoming fixed'),
            action: this._t('fallow_limit_action_plan', 'Consider acquiring Fallow from different bloodline') });
    },
    _checkDarkDFAccumulation(mGeno, fGeno, warnings) {
        if (this._hasDarkDF(mGeno) && this._hasDarkDF(fGeno)) warnings.push({ type: 'DARK_DF_ACCUMULATION', severity: 'moderate',
            message: this._t('dark_df_message', 'DF×DF pairing - Reduced body size risk'),
            detail: this._t('dark_df_detail', 'All offspring will be DF(D/D) with tendency for reduced body size'),
            action: this._t('dark_df_action', 'Recommend introducing SF/Light individuals') });
    },
    _checkInbreedingCoefficient(F, blocks, warnings, risks) {
        const pct = (F * 100).toFixed(2);
        // v7.0: プレースホルダーを{f}に統一（lang_guardian.phpと一致）
        if (F >= this.F_THRESHOLDS.critical) blocks.push({ type: 'F_CRITICAL', severity: 'critical',
            message: this._tp('f_critical_message', { f: pct }, `Inbreeding coefficient F=${pct}% - Breeding prohibited`),
            detail: this._t('f_critical_detail', 'Equivalent to parent-child or full siblings'),
            action: this._t('f_critical_action', 'Please introduce individuals from completely different bloodline') });
        else if (F >= this.F_THRESHOLDS.high) warnings.push({ type: 'F_HIGH', severity: 'high',
            message: this._tp('f_high_message', { f: pct }, `Inbreeding coefficient F=${pct}% - High risk`),
            detail: this._t('f_high_detail', 'Equivalent to half-siblings'),
            action: this._t('f_high_action', 'Strongly recommend introducing different bloodline') });
        else if (F >= this.F_THRESHOLDS.moderate) risks.push({ type: 'F_MODERATE', severity: 'moderate',
            message: this._tp('f_moderate_message', { f: pct }, `Inbreeding coefficient F=${pct}%`),
            detail: this._t('f_moderate_detail', 'Equivalent to cousins'),
            action: this._t('f_moderate_action', 'Continuous pedigree management required') });
    },
    _checkMultiSplitCross(mGeno, fGeno, warnings) {
        const mSplits = this._countSplits(mGeno), fSplits = this._countSplits(fGeno);
        if (mSplits >= 3 && fSplits >= 3) warnings.push({ type: 'MULTI_SPLIT_CROSS', severity: 'moderate',
            message: this._tp('multi_split_message', { m: mSplits, f: fSplits }, `Multi-split pairing (${mSplits}×${fSplits})`),
            detail: this._t('multi_split_detail', 'Risk of unpredictable results or weak offspring'),
            action: this._t('multi_split_action', 'Narrow target traits and fix gradually') });
    },
    _checkGeneralLimit(mGen, fGen, risks) {
        const nextGen = Math.max(mGen, fGen) + 1;
        if (nextGen >= this.INBREEDING_LIMITS.general.limit) risks.push({ type: 'GENERAL_LIMIT', severity: 'low',
            message: this._tp('general_limit_message', { gen: nextGen }, `General trait generation ${nextGen}`),
            detail: this._t('general_limit_detail', 'Possible reduced vitality'),
            action: this._t('general_limit_action', 'Consider refreshing entire bloodline') });
    },

    /**
     * 個体の記録を、座位ごとの遺伝子型（正規の表記）にそろえる。記録の読み方は BirdDB.locusGenotype の1か所:
     * 連鎖する組のハプロタイプ（Z_linked / autosomal_1）にだけ書かれたアレルも読む。以前は geno.ino などの欄を直接読んでいて、
     * デモの個体・旧形式から移した記録（ino が Z の中にだけある）で、INO・パリッドの世代制限と健康スコアを見逃していた
     * （ルチノー × ルチノー、2 世代目が「安全」）
     */
    _flatGenotype(bird) {
        const g = (bird && bird.genotype) || {};
        if (typeof BirdDB === 'undefined' || !BirdDB.locusGenotype) return g;
        const out = { ...g };
        Object.keys((GenoData.data() || {}).loci || {}).forEach(l => { out[l] = BirdDB.locusGenotype(g, l, bird.sex); });
        return out;
    },

    // SSOT: 遺伝子型の中身は genodata.js（GENOTYPE_DATA）で引く。座位名・アレル名で問い合わせる
    _hasINOGenes(geno) { return GenoData.mutantAlleles('ino', geno.ino).includes('ino'); },
    _hasPallidGenes(geno) { return GenoData.mutantAlleles('ino', geno.ino).includes('pld'); },
    _hasFallowGenes(geno) {
        return GenoData.dose('fallow_pale', geno.fallow_pale) > 0 || GenoData.dose('fallow_bronze', geno.fallow_bronze) > 0;
    },
    _hasDarkDF(geno) { return GenoData.dose('dark', geno.dark) === 2; },
    
    /**
     * v6.7.5: INO系色名取得（SSOT対応）
     * COLOR_LABELSから色名を取得、フォールバックあり
     * @param {Object} mGeno - オス遺伝子型
     * @param {Object} fGeno - メス遺伝子型
     * @returns {string} INO系色名
     */
    _getINOTypeName(mGeno, fGeno) {
        // SSOT: パーブルー → INO 色の対応と優先順は GENOTYPE_DATA.inoTypes（genetics.php が色の定義から導く）
        const parblues = [GenoData.canonical('parblue', mGeno.parblue), GenoData.canonical('parblue', fGeno.parblue)];
        const types = (GenoData.data() || {}).inoTypes || [];
        const hit = types.find(([pb]) => parblues.includes(pb));
        const fallback = types.find(([pb]) => pb === GenoData.wildGenotype('parblue'));
        const colorKey = hit ? hit[1] : (fallback ? fallback[1] : '');
        
        // v7.3: keyToLabel関数でローカライズ（動的変換対応）
        if (typeof keyToLabel === 'function') {
            return keyToLabel(colorKey);
        }
        // フォールバック
        return colorKey;
    },
    
    /**
     * 隠し持っている（見た目に出ていない）変異のある座位の数。全座位を GENOTYPE_DATA から数える。
     * 以前は座位の一覧をここに書いていて、エッジドとオレンジフェイスの保因を数えていなかった
     */
    _countSplits(geno) {
        return Object.keys((GenoData.data() || {}).loci || {})
            .filter(l => GenoData.mutantAlleles(l, geno[l]).length > 0 && !GenoData.isExpressed(l, geno[l])).length;
    },
    _calculateOverallRisk(blocks, warnings, risks) {
        if (blocks.length > 0) return 'critical';
        if (warnings.some(w => w.severity === 'high')) return 'high';
        if (warnings.length > 0 || risks.length > 0) return 'moderate';
        return 'safe';
    },
    _generateRecommendations(blocks, warnings, risks, mGeno, fGeno) { return []; },
    // v7.0: 翻訳対応サマリー
    _generateSummary(canBreed, riskLevel, blocks, warnings) {
        if (!canBreed) return `⛔ ${this._t('summary_no_breed', 'Breeding not recommended')}: ${blocks[0].message}`;
        if (riskLevel === 'high') return `⚠️ ${this._t('risk_high', 'High Risk')}: ${warnings[0].message}`;
        if (riskLevel === 'moderate') return `⚡ ${this._t('summary_caution', 'Caution')}`;
        return `✓ ${this._t('summary_safe', 'Health Risk: Low')}`;
    },

    // v7.0: 翻訳対応リフレッシュ判定
    needsRefresh(bird) {
        const gen = bird.inbreedingGen || 0, geno = this._flatGenotype(bird);
        if (this._hasINOGenes(geno) && gen >= 2) return { needed: true, reason: this._t('refresh_ino', 'INO lineage (Lutino/Creamino/Pure White) reached 2 generations'), urgency: 'critical' };
        if (this._hasPallidGenes(geno) && gen >= 2) return { needed: true, reason: this._t('refresh_pallid', 'Pallid lineage reached 2 generations'), urgency: 'critical' };
        if (this._hasFallowGenes(geno) && gen >= 2) return { needed: true, reason: this._t('refresh_fallow', 'Fallow lineage reached 2 generations'), urgency: 'high' };
        if (gen >= 4) return { needed: true, reason: this._t('refresh_general', 'General trait reached 4 generations'), urgency: 'moderate' };
        return { needed: false };
    },
    calculateHealthScore(bird) {
        let score = 100;
        const geno = this._flatGenotype(bird), gen = bird.inbreedingGen || 0;
        if (this._hasINOGenes(geno)) score -= gen * 15;
        if (this._hasPallidGenes(geno)) score -= gen * 12;
        if (this._hasFallowGenes(geno)) score -= gen * 10;
        if (this._hasDarkDF(geno)) score -= 5;
        score -= gen * 3;
        return Math.max(0, Math.min(100, score));
    },
    getRiskStyle(level) { return this.RISK_LEVELS[level] || this.RISK_LEVELS.safe; },
    generateWarningHTML(evaluation) { return ''; },
    generateRecommendationsHTML(recommendations) { return ''; }
};

// グローバル公開
window.BreedingValidator = BreedingValidator;
window.HealthGuardian = HealthGuardian;

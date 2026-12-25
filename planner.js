/**
 * Agapornis Gene-Forge v7.3
 * 目標逆算計画エンジン (Target Breeding Planner)
 *
 * v7.3変更点:
 * - Z_linkedハプロタイプ形式から伴性遺伝子を正しく読み取るよう修正
 * - getSLRGenotypeFromZLinked()ヘルパー追加
 * - calculateGeneScore, calculateTargetProbability, analyzeGeneGap対応
 * - findBestPairingsForGene Z_linked対応
 *
 * v7.0変更点:
 * - 連鎖遺伝対応: 相（Phase: Cis/Trans）を考慮したペアリング評価
 * - Cis配置個体優先推奨ロジック追加
 * - 組み換え率を考慮した確率計算
 * - LINKAGE_GROUPS, RECOMBINATION_RATES参照
 *
 * v6.7.5変更点:
 * - SSOT化: TARGET_REQUIREMENTSからnameフィールド削除
 * - 表示時はCOLOR_LABELS参照に統一
 * - genetics.phpのAgapornisLoci::labels()がSSOT
 *
 * v6.7.4変更点:
 * - 近親交配フィルタリング追加（12.5%未満のみ出力）
 * - BreedingValidator連携
 * - ルート全世代の近交係数チェック
 */
const BreedingPlanner = {

    // v7.0: 翻訳対応ヘルパー
    _t(key, fallback) {
        const T = window.T || {};
        return T[key] || fallback;
    },
    _tp(key, params, fallback) {
        let text = this._t(key, fallback);
        if (params) {
            Object.keys(params).forEach(k => {
                text = text.replace(new RegExp(`\\{${k}\\}`, 'g'), params[k]);
            });
        }
        return text;
    },

    // 計画に出さない近交係数の区切り（正本は genetics.php の AgapornisLoci::HEALTH_RULES）
    get INBREEDING_THRESHOLD() { return GenoData.health().inbreeding.high; },
    
    // SSOT: 繁殖計画の目標（必要な遺伝子型・世代数・難易度・近交制限）は genetics.php が色の定義から作る
    // （AgapornisLoci::genotypeData()['targets']。index.php が GENOTYPE_DATA として注入）
    get TARGET_REQUIREMENTS() {
        return (typeof GENOTYPE_DATA !== 'undefined') ? GENOTYPE_DATA.targets : {};
    },

    /** 繁殖計画の伴性キー（ino / cin / op）→ 座位（GENOTYPE_DATA.plannerSlrKeys） */
    _slrLocus(slrKey) {
        const keys = (GenoData.data() || {}).plannerSlrKeys || {};
        return keys[slrKey] || slrKey;
    },

    /**
     * v7.3: 色名取得ヘルパー（keyToLabel対応）
     * 動的変換で任意のカラーキーをローカライズ
     * @param {string} colorKey - 色キー
     * @returns {string} 表示用色名
     */
    getColorName(colorKey) {
        // v7.3: keyToLabel関数でローカライズ（動的変換対応）
        if (typeof keyToLabel === 'function') {
            return keyToLabel(colorKey);
        }
        // フォールバック
        if (typeof COLOR_LABELS !== 'undefined' && COLOR_LABELS[colorKey]) {
            return COLOR_LABELS[colorKey];
        }
        return colorKey;
    },

    /**
     * v7.0: COLOR_MASTERから動的に要件を生成
     * TARGET_REQUIREMENTSにない色でもCOLOR_MASTERから計算可能
     * @param {string} colorKey - 色キー
     * @returns {object|null} 要件オブジェクト
     */
    generateRequirementsFromMaster(colorKey) {
        return this.TARGET_REQUIREMENTS[colorKey] || null;
    },

    // v7.0: 翻訳対応plan関数
    plan(targetKey) {
        // TARGET_REQUIREMENTSを優先、なければCOLOR_MASTERから動的生成
        let target = this.TARGET_REQUIREMENTS[targetKey];
        if (!target) {
            target = this.generateRequirementsFromMaster(targetKey);
        }
        if (!target) return { error: this._t('bp_unsupported_target', 'Unsupported target trait') };
        const birds = this._birds();
        if (birds.length === 0) return { error: this._t('bp_no_birds', 'No birds registered'), suggestion: this._t('bp_register_hint', 'Register birds in the Bird Management tab first') };
        const males = birds.filter(b => b.sex === 'male'), females = birds.filter(b => b.sex === 'female');
        if (males.length === 0 || females.length === 0) return { error: this._t('bp_need_both_sex', 'Both males and females are required'), suggestion: this._tp('bp_current_count', { m: males.length, f: females.length }, `Current: ${males.length} males, ${females.length} females`) };

        let pairings = [];
        males.forEach(m => females.forEach(f => pairings.push(this.evaluatePairing(m, f, target, targetKey))));

        // v6.7.4: 近親交配フィルタリング
        pairings = this.filterByInbreeding(pairings);

        // v7.0: 確率0%のペアを除外（貢献度がないペアは推奨しない）
        const viablePairings = pairings.filter(p => p.probability > 0);

        // 並べ替え: 交配できる組を先に、目標の子が出る確率の高い順。同じ確率なら近交係数の低い組、それも同じなら遺伝子の得点。
        // 以前は遺伝子の得点（座位ごとに最大100点）を足した値で並べていて、確率 50% の組が 100% の組より上に来ていた
        const byProbability = (a, b) => (b.canBreed - a.canBreed)
            || (Math.abs(b.probability - a.probability) > 1e-12 ? b.probability - a.probability : 0)
            || (Math.abs(a.inbreedingCoef - b.inbreedingCoef) > 1e-12 ? a.inbreedingCoef - b.inbreedingCoef : 0)
            || (b.score - a.score);
        pairings.sort(byProbability);
        viablePairings.sort(byProbability);

        // v6.7.4: フィルタリング後に候補がない場合
        if (pairings.length === 0) {
            return {
                error: this._t('bp_no_ethical_pairs', 'No pairs meet ethical standards'),
                suggestion: this._t('bp_introduce_new_blood', 'No pairs with inbreeding coefficient below 12.5%. Introduce unrelated bloodlines.'),
                filteredOut: true
            };
        }

        // v7.0: 確率>0のペアがない場合
        if (viablePairings.length === 0) {
            return {
                error: this._t('bp_no_viable_pairs', 'No pairs can produce target trait'),
                suggestion: this._t('bp_need_carriers', 'Register birds that carry the required genes for this target.'),
                noViable: true
            };
        }
        
        // v6.7.5: targetNameをCOLOR_LABELSから取得
        const targetName = this.getColorName(targetKey);
        
        return {
            target,
            targetKey,
            targetName,  // v6.7.5: SSOT対応
            topPairings: viablePairings.slice(0, 5),  // v7.0: 確率>0のみ
            allPairings: pairings,
            roadmap: this.generateRoadmap(viablePairings[0], target, targetKey, []),
            totalBirds: birds.length,
            maleCount: males.length,
            femaleCount: females.length
        };
    },
    
    /**
     * v6.7.4: 近親交配フィルタリング
     * 近交係数12.5%以上のペアを除外
     * @param {Array} pairings - ペアリング候補
     * @returns {Array} フィルタリング済みペアリング
     */
    filterByInbreeding(pairings) {
        return pairings.filter(pairing => {
            // 近交係数が閾値未満のみ許可
            if (pairing.inbreedingCoef >= this.INBREEDING_THRESHOLD) {
                return false;
            }
            
            // BreedingValidator が利用可能な場合は追加チェック
            if (typeof BreedingValidator !== 'undefined') {
                const validation = BreedingValidator.validate(pairing.male, pairing.female, 'plan');
                if (!validation.allowed) {
                    return false;
                }
            }
            
            return true;
        });
    },
    
    /**
     * v6.7.4: ルート全体の近親交配チェック
     * 複数世代のルートで1回でも12.5%以上があればNG
     * @param {Array} route - 交配ルート（breedings配列を含む）
     * @returns {boolean} 許可されるか
     */
    validateRoute(route) {
        if (!route.breedings || !Array.isArray(route.breedings)) {
            return true;
        }
        
        for (const breeding of route.breedings) {
            let ic;
            
            // BreedingValidator が利用可能な場合
            if (typeof BreedingValidator !== 'undefined') {
                ic = BreedingValidator.calcInbreedingCoefficient(breeding.sire, breeding.dam);
            } else if (typeof BirdDB !== 'undefined') {
                const result = BirdDB.calculateInbreedingCoefficient(breeding.sire.id, breeding.dam.id);
                ic = result.coefficient;
            } else {
                ic = 0;
            }
            
            if (ic >= this.INBREEDING_THRESHOLD) {
                return false;
            }
        }
        
        return true;
    },
    
    /**
     * v6.7.4: 複数ルートのフィルタリング
     * @param {Array} routes - ルート候補
     * @returns {Array} フィルタリング済みルート
     */
    filterRoutes(routes) {
        return routes.filter(route => this.validateRoute(route));
    },
    
    /** 健康評価の画面と同じ判定。cautions は札に出す理由（禁止・注意） */
    _health(male, female, ic) {
        if (typeof HealthGuardian === 'undefined') return { canBreed: true, riskLevel: 'safe', cautions: [] };
        const h = HealthGuardian.evaluateHealth(male, female, ic);
        return { ...h, cautions: [...h.blocks.map(b => '🚫 ' + b.message), ...h.warnings.map(w => (w.severity === 'high' ? '⚠️ ' : '⚡ ') + w.message)] };
    },

    evaluatePairing(male, female, target, targetKey) {
        let score = this.calculateGeneScore(male, target) + this.calculateGeneScore(female, target);
        // 確率は連鎖の相まで含めて計算する（相が不明なら相の並べ方の平均。幅は probabilityRange）
        const detail = this.calculateTargetProbabilityDetail(male, female, target);
        const prob = detail.mean;
        score += prob * 100;

        // 近交係数計算
        let inbreedingCoef = 0;
        let warningLevel = { level: 'safe' };
        
        // BreedingValidator優先、なければBirdDB
        if (typeof BreedingValidator !== 'undefined') {
            inbreedingCoef = BreedingValidator.calcInbreedingCoefficient(male, female);
        } else if (typeof BirdDB !== 'undefined') {
            const result = BirdDB.calculateInbreedingCoefficient(male.id, female.id);
            inbreedingCoef = result.coefficient;
            warningLevel = result.warningLevel;
        }
        
        let canBreed = true, healthRisk = 'safe', warnings = [], cautions = [];
        
        // v6.7.4: BreedingValidator による検証
        if (typeof BreedingValidator !== 'undefined') {
            const validation = BreedingValidator.validate(male, female, 'plan');
            if (!validation.allowed) {
                canBreed = false;
                warnings.push('🚫 ' + validation.reason);
                score = -1000;
            } else if (validation.warning) {
                warnings.push(validation.warning);
            }
        }
        
        // HealthGuardian による追加チェック
        if (canBreed) {
            const health = this._health(male, female, inbreedingCoef);
            if (!health.canBreed) {
                canBreed = false;
                score = -1000;
            }
            healthRisk = health.riskLevel;
            cautions = health.cautions;
            warnings.push(...cautions);
        }
        
        // v7.0: 翻訳対応推奨メッセージ
        let recommendation;
        if (!canBreed) {
            recommendation = '🚫 ' + this._t('bp_breeding_prohibited', 'Breeding prohibited');
        } else if (inbreedingCoef >= this.INBREEDING_THRESHOLD) {
            recommendation = '⚠️ ' + this._t('bp_ethics_warning', 'Prohibited in thoroughbred breeding');
        } else if (prob >= 0.5 && !cautions.length) {   // 健康評価で注意の付く組を「最適」とは言わない
            recommendation = '🌟 ' + this._t('bp_optimal_pair', 'Optimal pair');
        } else if (prob > 0) {
            recommendation = '✓ ' + this._t('bp_possible', 'Possible');
        } else {
            recommendation = '✗ ' + this._t('bp_low_contribution', 'Low contribution to target');
        }

        // 遺伝子型が「不明」の座位（記録では野生型を仮に入れてある）を読んだ確率は、そのことを添える（Unknown ≠ Wild Type）
        const assumesUnknown = this._unknownWantLoci([male, female], this._want(target));
        if (assumesUnknown.length) {
            const note = '⚠ ' + this._tp('bp_unknown_assumed_wild', { loci: assumesUnknown.map(l => this._locusName(l)).join(', ') },
                `${assumesUnknown.map(l => this._locusName(l)).join(', ')}: genotype unknown — this probability assumes wild type`);
            warnings.push(note);
            recommendation = (canBreed && prob > 0 ? '✓ ' + this._t('bp_possible', 'Possible') : recommendation) + ' / ' + note;
        }

        // 羽色の名前どおりに読んだ座位（因子の数は確かめていない）
        const named = Object.keys(this._want(target)).filter(l => [male, female].some(b => (b.readAsNamed || []).includes(l)));
        if (named.length) recommendation += ' / ℹ️ ' + this._tp('bp_read_from_colour', { loci: named.map(l => this._locusName(l)).join(', ') }, `${named.join(', ')}: read from the colour name`);

        // v7.0: 連鎖遺伝に関する推奨
        const linkageRec = this.generateLinkageRecommendation(male, female, targetKey);
        if (linkageRec) {
            warnings.push(linkageRec);
        }

        return {
            male,
            female,
            score,
            probability: prob,
            estimatedGenerations: target.minGen + (prob < 0.5 ? 1 : 0),
            inbreedingCoef,
            canBreed,
            healthRisk,
            warnings,
            cautions,
            recommendation,
            targetKey,  // v6.7.5: targetKeyを保持
            probabilityRange: detail.phaseUnknown ? { min: detail.min, max: detail.max } : null,
            assumesUnknown,
            maleGenes: { hasRequired: [], carrierOf: [], missing: [] },
            femaleGenes: { hasRequired: [], carrierOf: [], missing: [] }
        };
    },
    
    /**
     * v7.3: Z_linked形式から伴性遺伝子型を読み取る
     * TARGET_REQUIREMENTS.slr のキー (ino, cin, op) → Z_linked のキー (ino, cinnamon, opaline)
     * @param {Object} geno - bird.genotype
     * @param {string} slrKey - slr座位キー (ino, cin, op)
     * @param {string} sex - 'male' or 'female'
     * @returns {string} 遺伝子型 (e.g., 'inoino', '+ino', '+W', '++')
     */
    getSLRGenotypeFromZLinked(geno, slrKey, sex) {
        const zKey = this._slrLocus(slrKey);
        const wildGeno = GenoData.wildGenotype(zKey, sex);

        // v7形式の Z_linked がある場合: ハプロタイプのアレルから正規の遺伝子型を引く（GENOTYPE_DATA）
        if (geno.Z_linked && geno.Z_linked.Z1) {
            const z1 = geno.Z_linked.Z1 || {};
            const z2 = geno.Z_linked.Z2 || null;
            const wildAllele = (GenoData.alleles(zKey, GenoData.wildGenotype(zKey, 'female')) || [])[0];
            const alleles = sex === 'female'
                ? [z1[zKey] || wildAllele]
                : [z1[zKey] || wildAllele, (z2 ? z2[zKey] : null) || wildAllele];
            return GenoData.fromAlleles(zKey, alleles) || wildGeno;
        }

        // 旧形式（座位キーか伴性キーで直接持つ）
        const oldFormatVal = geno[slrKey] || geno[zKey];
        if (oldFormatVal) return GenoData.canonical(zKey, oldFormatVal);
        return wildGeno;
    },

    /**
     * v7.3.19: スプリットのアレルが必要なアレルと互換性があるかチェック
     * INO座位には ino と pld の2つの異なるアレルがあり、混同してはいけない
     * @param {string} val - 鳥の遺伝子型 (e.g., '+ino', 'pldpld', '+pld')
     * @param {Array} requiredVals - 必要な遺伝子型の配列 (e.g., ['pldpld', 'pldW'])
     * @returns {boolean} スプリットが目標アレルと互換性があるか
     */
    isCompatibleSplit(val, requiredVals, slrKey) {
        // SSOT: アレルの中身は GENOTYPE_DATA で引く（ino と pld を区別する）
        const locus = this._slrLocus(slrKey);
        if (GenoData.isWild(locus, val)) return false;
        const required = new Set(requiredVals.flatMap(v => GenoData.mutantAlleles(locus, v)));
        return GenoData.mutantAlleles(locus, val).some(a => required.has(a));
    },

    calculateGeneScore(bird, target) {
        let score = 0;
        const geno = bird.genotype || {};

        // 常染色体遺伝子
        for (const [locus, vals] of Object.entries(target.required)) {
            const v = this._locusGenotype(geno, locus, bird.sex);
            if (vals.includes(v)) score += 100;
            else if (!GenoData.isWild(locus, v)) score += 50;
        }

        // v7.3.19: 伴性遺伝子 - Z_linked形式対応 + アレル互換性チェック
        for (const [locus, vals] of Object.entries(target.slr)) {
            const v = this.getSLRGenotypeFromZLinked(geno, locus, bird.sex);
            if (vals.includes(v)) score += 100;
            else if (this.isCompatibleSplit(v, vals, locus)) score += 50;
            // v7.3.19: 互換性のないアレル (例: pld目標にino保有) はスコア0
        }
        return score;
    },

    /** 子が目標の色になる確率（相が不明な親は、相の並べ方の平均） */
    calculateTargetProbability(male, female, target) {
        return this.calculateTargetProbabilityDetail(male, female, target).mean;
    },

    /**
     * 子が目標の色になる確率の詳細 {mean, min, max, phaseUnknown}。
     * 独立した座位は CROSS_TABLE、連鎖する組（Z 上の cin–ino–op、dark–parblue）は LINKED_CROSS_TABLE から引く。
     * どちらも PHP の GeneticsCalculator が計算した表で、JS は雌雄ごとに組どうしを掛け、雌雄を平均するだけ。
     * 親の相が記録に無い組は、相の並べ方を等しい重みで並べ、平均を mean、最小・最大を min・max とする。
     */
    calculateTargetProbabilityDetail(male, female, target) {
        if (male.readings || female.readings) {
            const parts = this._readings(male).flatMap(m => this._readings(female).map(f => this.calculateTargetProbabilityDetail(m, f, target)));
            return { mean: parts.reduce((a, p) => a + p.mean, 0) / parts.length, min: Math.min(...parts.map(p => p.min)), max: Math.max(...parts.map(p => p.max)), phaseUnknown: true };
        }
        const mGeno = male.genotype || {}, fGeno = female.genotype || {};
        // 目標の色は見た目の完全一致（target.allowed: 座位ごとに目標と同じ見た目の遺伝子型。genetics.php が作る）。
        // allowed が無い目標（旧い形）だけ、必要な座位（required / slr）で判定する
        const want = this._want(target);

        const groups = (typeof LINKED_CROSS_TABLE !== 'undefined') ? Object.keys(LINKED_CROSS_TABLE) : [];
        const linked = new Set(groups.flatMap(g => GenoData.linkedGroup(g).loci));
        const usedGroups = groups.filter(g => GenoData.linkedGroup(g).loci.some(l => want[l]));

        // 独立した座位
        let combos = [{ w: 1, male: 1, female: 1 }];
        for (const locus of Object.keys(want).filter(l => !linked.has(l))) {
            const mv = this._locusGenotype(mGeno, locus, 'male'), fv = this._locusGenotype(fGeno, locus, 'female');
            combos[0].male *= GenoData.crossProbability(locus, mv, fv, want[locus], 'male');
            combos[0].female *= GenoData.crossProbability(locus, mv, fv, want[locus], 'female');
        }
        // 連鎖する組（相の並べ方ごとに分ける）
        for (const group of usedGroups) {
            const gWant = {};
            for (const l of GenoData.linkedGroup(group).loci) if (want[l]) gWant[l] = want[l];
            const mOpts = this._haplotypeOptions(mGeno, group, 'male');
            const fOpts = this._haplotypeOptions(fGeno, group, 'female');
            const next = [];
            for (const c of combos) for (const mo of mOpts) for (const fo of fOpts) {
                const q = sex => GenoData.linkedProbability(group, mo.haps, fo.haps, gWant, sex) || 0;
                next.push({ w: c.w * mo.w * fo.w, male: c.male * q('male'), female: c.female * q('female') });
            }
            combos = next;
        }
        const values = combos.map(c => ({ w: c.w, v: (c.male + c.female) / 2 }));
        return {
            mean: values.reduce((a, x) => a + x.w * x.v, 0),
            min: Math.min(...values.map(x => x.v)),
            max: Math.max(...values.map(x => x.v)),
            phaseUnknown: values.length > 1
        };
    },

    /**
     * 目標の色の、座位ごとの「見た目が目標と同じ遺伝子型」（target.allowed。genetics.php が作る）。
     * allowed が無い目標（旧い形）だけ、必要な座位（required / slr）で代える
     */
    _want(target) {
        if (target.allowed) return target.allowed;
        const want = { ...target.required };
        for (const [slrKey, vals] of Object.entries(target.slr || {})) want[this._slrLocus(slrKey)] = vals;
        return want;
    },

    /** 計画に使う個体（「不明」の座位は、羽色の名前どおりに読む） */
    _birds() { return typeof BirdDB === 'undefined' ? [] : BirdDB.getAllBirds().map(b => BirdDB.calcView(b)); },

    /** 個体の読み方（2通りあるときは等しい重みの2羽、ふつうは1羽） */
    _readings(bird) { return bird.readings || [bird]; },

    /** 目標の色に関わる座位のうち、個体のどれかで遺伝子型が「不明」と記録されている座位（正本の座位の順） */
    _unknownWantLoci(birds, want) {
        const unknown = new Set(birds.flatMap(b => BirdDB.unknownLoci(b) || []));
        return Object.keys(want).filter(l => unknown.has(l));
    },

    /**
     * 確率（0〜1）の表示用の文字列（%、小数1桁）。丸めで「ありえない」「確実」に見せない: 0 より大きいのに 0.0 に丸まる値は「<0.1」、
     * 1 に届かないのに 100.0 に丸まる値は「>99.9」（PHP の GeneticsCalculator::displayPercent と同じ規則。js-check が照合する）
     */
    _pct(fraction) {
        const percent = (fraction || 0) * 100;
        if (percent > 1e-9 && percent < 0.05) return '<0.1';
        if (percent < 100 - 1e-9 && percent >= 99.95) return '>99.9';
        return percent.toFixed(1);
    },

    /** 個体の座位の遺伝子型（記録の読み方は BirdDB.locusGenotype） */
    _locusGenotype(geno, locus, sex) {
        return BirdDB.locusGenotype(geno, locus, sex);
    },

    /**
     * 親の連鎖する組のハプロタイプの候補 [{haps, w}]。相が確定していればその1通り、
     * 未確定なら GenoData.phaseArrangements の並べ方を、記録の推定の確率（phase_weights）か等しい重みで返す。
     */
    _haplotypeOptions(geno, group, sex) {
        const loci = GenoData.linkageLoci(group) || [];
        const { pairs, known } = BirdDB.linkedPairs(geno, group, sex);
        if (pairs[0] && pairs[0].length === 1) return [{ haps: [Object.fromEntries(loci.map((l, i) => [l, pairs[i][0]]))], w: 1 }];
        if (known) return [{ haps: [Object.fromEntries(loci.map((l, i) => [l, pairs[i][0]])), Object.fromEntries(loci.map((l, i) => [l, pairs[i][1]]))], w: 1 }];
        const arr = GenoData.phaseArrangements(group, pairs);
        // 記録に親・子の記録から推定した並べ方の確率があれば、それで重み付けする（並べ方と1対1に合わなければ使わない）
        const stored = ((geno || {})[(GenoData.data() || {}).recordPhaseWeights] || {})[group];
        if (Array.isArray(stored) && stored.length === arr.length) {
            const key = (h1, h2) => [GenoData.haplotypeKey(group, h1), GenoData.haplotypeKey(group, h2 || {})].sort().join('/');
            const byKey = new Map(stored.map(r => [key(r[0], r[1]), Number(r[2])]));
            const w = arr.map(a => byKey.get(key(a.haps[0], a.haps[1])));
            if (w.every(x => Number.isFinite(x) && x >= 0) && Math.abs(w.reduce((x, y) => x + y, 0) - 1) < 1e-6) {
                return arr.map((a, i) => ({ haps: a.haps, w: w[i] }));
            }
        }
        return arr.map(a => ({ haps: a.haps, w: 1 / arr.length }));
    },

    // v7.0: 翻訳対応
    generateRoadmap(topPairing, target, targetKey, missingGenes) {
        if (!topPairing) return [{ generation: 0, action: this._t('bp_no_breedable_pair', 'No breedable pairs available'), goal: this._t('bp_introduce_healthy', 'Introduce birds with low health risk') }];
        // v6.7.5: COLOR_LABELSから色名取得
        const targetName = this.getColorName(targetKey);
        const goalText = this._tp('bp_goal_produce', { name: targetName }, 'Produce ' + targetName);
        return [{ generation: 1, action: `${topPairing.male.name} × ${topPairing.female.name}`, goal: goalText, probability: `${this._pct(topPairing.probability)}%` }];
    },

    // ========================================
    // v7.0: 連鎖遺伝（相/Phase）評価
    // ========================================

    /**
     * 個体の連鎖する組の相（目標の色に要る変異アレルの並び）。
     * 記録の読み方は確率の計算（_haplotypeOptions）と同じ BirdDB.linkedPairs: 相が未確定の記録は、
     * ハプロタイプの欄に仮の並べ方が入っていても 'unknown' とする（確率は並べ方の平均で出しているため）。
     * @returns {Object} { available, Z_linked: {phase, ...}, autosomal_1: {phase, ...} }
     */
    evaluateLinkagePhase(bird, targetKey) {
        const target = this.TARGET_REQUIREMENTS[targetKey];
        if (!target || typeof BirdDB === 'undefined' || !GenoData.linkageLoci('Z_linked')) return { available: false };
        const want = this._want(target);
        return {
            available: true,
            Z_linked: this._groupPhase(bird, 'Z_linked', want),
            autosomal_1: this._groupPhase(bird, 'autosomal_1', want)
        };
    },

    /**
     * 連鎖する組の相。目標の色に野生型でない遺伝子型が要る座位のうち、この個体がヘテロで、
     * 要る変異アレルを片方の染色体にだけ持つ座位を数える。
     *   2座位未満 → 'not_applicable'（相は結果を変えない）／メスの Z → 'hemizygous'
     *   相が未確定 → 'unknown'／要るアレルが同じ染色体にそろう → 'cis'／分かれる → 'trans'
     */
    _groupPhase(bird, group, want) {
        const loci = GenoData.linkageLoci(group) || [];
        const { pairs, known } = BirdDB.linkedPairs(bird.genotype || {}, group, bird.sex);
        if (pairs[0] && pairs[0].length === 1) {
            return { phase: 'hemizygous', note: this._t('bp_female_hemizygous', 'メスは相の概念なし') };
        }
        const sides = [];
        loci.forEach((locus, i) => {
            const vals = want[locus];
            if (!vals || vals.includes(GenoData.wildGenotype(locus, 'male'))) return;
            const needed = new Set(vals.flatMap(v => GenoData.mutantAlleles(locus, v)));
            const [a, b] = pairs[i];
            if (a === b || needed.has(a) === needed.has(b)) return;
            sides.push(needed.has(a) ? 0 : 1);
        });
        if (sides.length < 2) {
            return { phase: 'not_applicable', note: this._t('bp_linkage_not_needed', '連鎖考慮不要') };
        }
        if (!known) {
            return { phase: 'unknown', note: this._t('bp_phase_unknown', '相不明') };
        }
        const cis = sides.every(x => x === sides[0]);
        return cis
            ? { phase: 'cis', advantage: true, note: this._t('bp_phase_cis', 'Cis配置（効率的）') }
            : { phase: 'trans', advantage: false, note: this._t('bp_phase_trans', 'Trans配置（非効率）') };
    },

    /**
     * v7.0: 連鎖に関する推奨メッセージ生成
     */
    generateLinkageRecommendation(male, female, targetKey) {
        const mPhase = this.evaluateLinkagePhase(male, targetKey);

        if (!mPhase.available || !mPhase.Z_linked) {
            return null;
        }

        if (mPhase.Z_linked.phase === 'cis') {
            return '✓ ' + this._t('bp_male_cis_efficient', 'オスがCis配置 → 効率的');
        }

        if (mPhase.Z_linked.phase === 'trans') {
            return '⚠ ' + this._t('bp_male_trans_inefficient', 'オスがTrans配置 → 非効率（Cis個体推奨）');
        }

        if (mPhase.Z_linked.phase === 'unknown') {
            return '? ' + this._t('bp_male_phase_unknown', 'オスの相不明 → テスト交配で確認推奨');
        }

        return null;
    },

    // ========================================
    // v7.1: 多世代計画エンジン
    // 最大4世代の配合計画を FamilyMap 形式で出力
    // ========================================

    /**
     * 目標の色と、いまの手持ちの個体との差。数え方はすべて交配表（CROSS_TABLE・LINKED_CROSS_TABLE）の実計算で、
     * 記録は BirdDB.locusGenotype で読む（座位ごとの形・ハプロタイプの形のどちらでも同じ）。
     *   canProduceInOneGen  どれかのオス × メスで、子が目標の色になる確率が 0 より大きい
     *   missing             どのペアでも、その座位だけを見ても目標の遺伝子型の子が出ない座位
     *     status 'absent'           目標の遺伝子型に要るアレルが、手持ちのどの個体にも無い（導入が要る）
     *     status 'needs_generation' アレルは手持ちにあるが、いまのペアからは出ない（間に1世代以上が要る）
     *     status 'unknown'          分かっている個体には要るアレルが無く、その座位が「不明」の個体が居る（無いとは言えない）
     *   maxGenerationsNeeded 1（1世代で出る）か 2（2世代以上。下限であって、見積もりではない）
     * @returns {Object} { target, want, missing, canProduceInOneGen, maxGenerationsNeeded, ... }
     */
    analyzeGeneGap(targetKey, birds) {
        let target = this.TARGET_REQUIREMENTS[targetKey];
        if (!target) {
            target = this.generateRequirementsFromMaster(targetKey);
        }
        if (!target) {
            if (typeof COLOR_MASTER === 'undefined') {
                console.error('[Planner] COLOR_MASTER is undefined');
                return { error: this._t('bp_color_master_undefined', 'System error: COLOR_MASTER not loaded') };
            }
            return { error: this._t('bp_unknown_target', 'Unknown target') + (COLOR_MASTER[targetKey] ? '' : ': ' + targetKey) };
        }

        const want = this._want(target);
        const males = birds.filter(b => b.sex === 'male');
        const females = birds.filter(b => b.sex === 'female');
        const reads = (b, locus) => this._readings(b).map(r => this._locusGenotype(r.genotype || {}, locus, b.sex === 'female' ? 'female' : 'male'));
        const allelesOf = (locus, g) => (GenoData.alleles(locus, g) || []).filter(a => a !== 'W');

        const missing = [];
        for (const [locus, vals] of Object.entries(want)) {
            const ready = males.some(m => females.some(f => ['male', 'female'].some(sex =>
                reads(m, locus).some(mv => reads(f, locus).some(fv => GenoData.crossProbability(locus, mv, fv, vals, sex) > 0)))));
            if (ready) continue;
            // 手持ちのアレルは、その座位の遺伝子型が分かっている個体だけで数える（「不明」の座位の仮の野生型は数えない）
            const isUnknown = b => (BirdDB.unknownLoci(b) || []).includes(locus);
            const pool = new Set(birds.filter(b => !isUnknown(b)).flatMap(b => reads(b, locus).flatMap(g => allelesOf(locus, g))));
            const reachable = vals.filter(v => allelesOf(locus, v).every(a => pool.has(a)));
            // 要るアレル: 手持ちで組める目標の遺伝子型があればそのアレル、無ければ目標の遺伝子型のうち手持ちに無いアレル
            const needed = [...new Set((reachable.length ? reachable : vals).flatMap(v => allelesOf(locus, v)))]
                .filter(a => reachable.length ? true : !pool.has(a));
            missing.push({
                locus,
                required: vals,
                status: reachable.length ? 'needs_generation' : (birds.some(isUnknown) ? 'unknown' : 'absent'),
                alleles: needed
            });
        }

        // 1世代で出るか: 実際のペアの確率（連鎖・相まで含む）で決める
        const canProduceInOneGen = males.some(m => females.some(f => this.calculateTargetProbability(m, f, target) > 0));

        return {
            target,
            want,
            required: { ...target.required },
            slr: { ...target.slr },
            missing,
            canProduceInOneGen,
            // 座位ごとには出るのに、全部そろった子を出すペアが無い（別々の個体・別々の染色体に分かれている）
            combinationOnly: !canProduceInOneGen && missing.length === 0,
            maxGenerationsNeeded: canProduceInOneGen ? 1 : 2,
            generationsAtLeast: !canProduceInOneGen,
            totalBirds: birds.length,
            males: males.length,
            females: females.length
        };
    },

    /**
     * 繁殖計画。1世代で出るなら実際のペアを確率の順に、出ないなら「間の世代で何を残すか」を返す。
     * 2世代以上の計画の最終世代は、どの子を残すかで確率が変わるので、確率を出さない（probability: null）。
     * @param {string} targetKey - 目標色キー
     * @returns {Object} 多世代計画（FamilyMap互換形式を含む）
     */
    planMultiGeneration(targetKey) {
        const birds = this._birds();
        if (birds.length === 0) {
            return {
                error: this._t('bp_no_birds', 'No birds registered'),
                suggestion: this._t('bp_register_hint', 'Register birds first')
            };
        }

        const gap = this.analyzeGeneGap(targetKey, birds);
        if (gap.error) {
            return { error: gap.error };
        }

        const targetName = this.getColorName(targetKey);
        const plan = {
            targetKey,
            targetName,
            analysis: gap,
            generations: [],
            familyMapData: null,
            totalGenerations: gap.maxGenerationsNeeded
        };

        // 1世代の計画（実際のペア）。雌雄がそろわない・倫理基準で全部外れた、は理由をそのまま返す
        const singleGenPlan = this.plan(targetKey);
        if (singleGenPlan.error && (!singleGenPlan.noViable || gap.canProduceInOneGen)) {
            return singleGenPlan.noViable
                ? { error: this._t('bp_no_ethical_pairs', 'No pairs meet ethical standards'),
                    suggestion: this._t('bp_introduce_new_blood', 'No pairs with inbreeding coefficient below 12.5%. Introduce unrelated bloodlines.') }
                : { error: singleGenPlan.error, suggestion: singleGenPlan.suggestion };
        }
        if (!singleGenPlan.error) {
            plan.generations.push({
                genNumber: 1,
                goal: this._tp('bp_goal_produce', { name: targetName }, `Produce ${targetName}`),
                pairings: singleGenPlan.topPairings,
                probability: singleGenPlan.topPairings[0].probability
            });
            plan.familyMapData = this.convertToFamilyMapFormat(plan, birds);
            return plan;
        }

        // 2世代以上: 間の世代（第2世代）で残す子と、そのためのペア
        const goals = this.generateIntermediateGoals(gap, targetKey);
        const pairings = this.findBestPairingsForGene(gap, birds);
        goals.filter(g => g.needsNewBlood).forEach(g => pairings.push({
            recommendation: '🔴 ' + g.description + ' — ' + this._t('bp_need_new_bird', 'Need to acquire bird with this gene'),
            probability: 0
        }));
        goals.filter(g => g.needsRecord).forEach(g => pairings.push({ recommendation: '❓ ' + g.description, probability: 0 }));
        const label = goals.map(g => g.label).join(' + ');
        plan.generations.push({
            genNumber: 2,
            goal: goals.map(g => g.description).join(' / '),
            targetGene: label,
            pairings,
            probability: null
        });

        const offspring = this._tp('bp_offspring_with_gene', { gene: label }, `Generation 2 offspring with ${label}`);
        plan.generations.push({
            genNumber: 1,
            goal: this._tp('bp_goal_produce', { name: targetName }, `Produce ${targetName}`),
            note: this._tp('bp_final_breeding_note', { gene: label, gen: 2 }, `Breed ${label} individuals from Gen 2 together`),
            pairings: [{
                male: { name: `${offspring} ♂`, isPlanned: true, geneLabel: label },
                female: { name: `${offspring} ♀`, isPlanned: true, geneLabel: label },
                // どの子を残すかで変わるので、確率は出さない
                probability: null,
                inbreedingCoef: this.estimateFinalInbreeding(plan.generations, goals.some(g => g.needsNewBlood)),
                isEstimatedIC: true,
                recommendation: this._tp('bp_select_offspring', { gene: label, gen: 2 }, `Select ${label} offspring from Generation 2`)
            }],
            probability: null
        });

        plan.familyMapData = this.convertToFamilyMapFormat(plan, birds);
        return plan;
    },

    /** 座位の名前（LOCI_MASTER。画面の言語が日本語なら日本語、ほかは英語） */
    _locusName(locus) {
        const names = (typeof LOCI_MASTER !== 'undefined' && LOCI_MASTER[locus] || {}).name || {};
        return names[typeof LANG !== 'undefined' && LANG === 'ja' ? 'ja' : 'en'] || locus;
    },

    /** 座位の表示名と、要るアレル（例: PARBLUE (tq)） */
    _geneLabel(m) {
        return this._locusName(m.locus) + (m.alleles && m.alleles.length ? ` (${m.alleles.join(', ')})` : '');
    },

    /** 目標の色に、野生型でない遺伝子型が要る座位と、そのアレル */
    _wantedLoci(gap) {
        return Object.entries(gap.want).filter(([locus, vals]) => !vals.includes(GenoData.wildGenotype(locus, 'male')))
            .map(([locus, vals]) => ({ locus, alleles: [...new Set(vals.flatMap(v => GenoData.mutantAlleles(locus, v)))] }));
    },

    /**
     * 間の世代の目標。手持ちに無いアレルは導入、手持ちにあるアレルは「そのアレルを持つ子を残す」。
     * 座位ごとには出るのに1ペアでそろわないときは、組み合わせを1つの目標にする
     */
    generateIntermediateGoals(gap, targetKey) {
        const goals = gap.missing.map(m => {
            const label = this._geneLabel(m);
            if (m.status === 'unknown') {
                return { locus: m.locus, label, alleles: m.alleles, strategy: 'resolve_unknown', needsNewBlood: false, needsRecord: true,
                    description: label + ': ' + this._t('bp_gene_unknown', 'not known — some birds have this locus recorded as unknown (check by test mating or records)') };
            }
            return m.status === 'absent'
                ? { locus: m.locus, label, alleles: m.alleles, strategy: 'need_introduction', needsNewBlood: true,
                    description: this._tp('bp_introduce_gene', { gene: label }, `Introduce ${label} gene`) }
                : { locus: m.locus, label, alleles: m.alleles, strategy: 'raise_carriers', needsNewBlood: false,
                    description: this._tp('bp_raise_carriers', { gene: label }, `Keep offspring that carry ${label}`) };
        });
        if (gap.combinationOnly) {
            goals.push({ locus: null, label: this._wantedLoci(gap).map(t => this._geneLabel(t)).join(' + '), strategy: 'combine',
                needsNewBlood: false, description: this._t('bp_combination_needed', 'Gene combination needed') });
        }
        return goals;
    },

    /**
     * 組1の子と組2の子を交配したときの、次の子の近交係数。まだ居ない2羽の子に両親だけを持たせ、
     * 近交係数の唯一の計算（BreedingValidator.calcInbreedingCoefficient）に渡す。同じ組を2度渡せば、全兄弟どうしの交配。
     * 以前は、最終世代の表示は親の共有だけ、組の選択は共通祖先の数だけを見る別々の概算で、いとこ・おじめいの組を 0% と表示していた
     */
    offspringPairInbreeding(pair1, pair2) {
        const child = (id, sex, pair) => ({ id, sex, pedigree: { sire: pair.male.id, dam: pair.female.id } });
        return BreedingValidator.calcInbreedingCoefficient(child('(planned sire)', 'male', pair1), child('(planned dam)', 'female', pair2));
    },

    /**
     * 最終世代（第2世代の子どうしの交配）の近交係数。第2世代の最初の2組（父を作る組・母を作る組）から求める。
     * 組が1つだけなら、その組の子どうし（全兄弟）になる。第2世代の片方を外から導入するとき・組が無いときは、相手が決まらないので null（0 とは書かない）
     */
    estimateFinalInbreeding(generations, needsNewBlood = false) {
        const intermediateGen = generations.find(g => g.genNumber === 2);
        const pairings = ((intermediateGen && intermediateGen.pairings) || []).filter(p => p.male && p.female && !p.male.isPlanned && !p.isWarning);
        if (!pairings.length || (pairings.length === 1 && needsNewBlood)) return null;
        return this.offspringPairInbreeding(pairings[0], pairings[1] || pairings[0]);
    },

    /**
     * v7.1: 特定遺伝子を得るための最適ペアリングを探す
     */
    findBestPairingsForGene(gap, birds) {
        const males = birds.filter(b => b.sex === 'male');
        const females = birds.filter(b => b.sex === 'female');
        const reads = (b, locus, sex) => this._readings(b).map(r => this._locusGenotype(r.genotype || {}, locus, sex));
        // 手持ちにアレルがあるのに、いまのペアからは出ない座位
        const loci = gap.missing.filter(m => m.status === 'needs_generation');
        const pairings = [];
        // 導入が要る座位しか無いときは、いまの個体どうしで進められる世代が無い
        if (!loci.length && !gap.combinationOnly) return pairings;

        males.forEach(m => females.forEach(f => {
            let ic = 0;
            if (typeof BreedingValidator !== 'undefined') {
                ic = BreedingValidator.calcInbreedingCoefficient(m, f);
            }
            if (ic >= this.INBREEDING_THRESHOLD) return;
            // 健康評価が禁止する組は、間の世代でも勧めない
            const health = this._health(m, f, ic);
            if (!health.canBreed) return;
            const cautions = health.cautions;
            // 子がその座位の要るアレルを1つ以上持つ確率（1座位の交配表の実計算。雌雄の平均）
            const carry = mis => {
                const tables = reads(m, mis.locus, 'male').flatMap(mv => reads(f, mis.locus, 'female').map(fv => GenoData.cross(mis.locus, mv, fv) || {}));
                const p = (c, sex) => Object.entries(c[sex] || {}).reduce((a, [g, q]) =>
                    a + ((GenoData.alleles(mis.locus, g) || []).some(x => mis.alleles.includes(x)) ? q : 0), 0);
                return tables.reduce((a, c) => a + (p(c, 'male') + p(c, 'female')) / 2, 0) / tables.length;
            };
            if (loci.length === 1) {
                const prob = carry(loci[0]);
                if (prob > 0) pairings.push({ male: m, female: f, probability: prob, inbreedingCoef: ic, cautions,
                    recommendation: `${m.name} × ${f.name} → ${this._pct(prob)}% ${this._geneLabel(loci[0])}` });
                return;
            }
            // 2座位以上・組み合わせだけが足りないとき: 連鎖があるので座位ごとの確率を掛けず、確率は出さない。
            // 子が持ち得る座位の数で並べる（組み合わせだけのときは、目標の色に野生型でない遺伝子型が要る座位）
            const targets = loci.length ? loci : this._wantedLoci(gap);
            const covered = targets.filter(t => carry(t) > 0);
            if (covered.length) pairings.push({ male: m, female: f, probability: null, coverage: covered.length, inbreedingCoef: ic, cautions,
                recommendation: `${m.name} × ${f.name} → ${covered.map(t => this._geneLabel(t)).join(' + ')}` });
        }));

        pairings.sort((a, b) => (b.coverage || 0) - (a.coverage || 0) || (b.probability || 0) - (a.probability || 0) || a.inbreedingCoef - b.inbreedingCoef);

        // v7.3.13: 最終世代の半兄弟婚を避けるため、異なるオス/メスを優先選択
        return this.selectDiversifiedPairings(pairings, 3);
    },

    /** 2組の親の重なり: 両親とも同じ 'full_siblings'、片親が同じ 'half_siblings'、それ以外 'other' */
    _sharedParents(pair1, pair2) {
        const n = [pair1.male.id, pair1.female.id].filter(id => id === pair2.male.id || id === pair2.female.id).length;
        return n === 2 ? 'full_siblings' : n === 1 ? 'half_siblings' : 'other';
    },

    /**
     * 最終世代の近交係数が最も低くなる組を、2番目に置く（1番目は、要る遺伝子が最も出やすい組）。同じ値なら元の並びの先のほう。
     * それでも血縁が残るときは、近交係数を添えて知らせる。残りの枠は、参考として元の並びの順に埋める
     */
    selectDiversifiedPairings(pairings, maxCount) {
        if (pairings.length <= 1) return pairings;

        const first = pairings[0];
        const ranked = pairings.slice(1).map(p => ({ pairing: p, ic: this.offspringPairInbreeding(first, p) })).sort((a, b) => a.ic - b.ic);
        const { pairing: second, ic } = ranked[0];
        const selected = [first, second];
        if (ic > 0) {
            const f = String(+(ic * 100).toFixed(2));
            const warn = (icon, key, fallback) => selected.push({ recommendation: icon + ' ' + this._tp(key, { f }, fallback), probability: 0, isWarning: true });
            const shared = this._sharedParents(first, second);
            if (shared === 'full_siblings') warn('🚫', 'bp_same_parents_warning', `All pairings use the same parents. The final generation will be a full-sibling mating (F=${f}%). Must introduce new bloodlines.`);
            else if (shared === 'half_siblings') warn('⚠️', 'bp_half_sibling_warning', `The final generation will be a half-sibling mating (F=${f}%). Consider introducing new bloodlines.`);
            else warn('⚠️', 'bp_cousin_warning', `The final generation will be a mating between related birds (F=${f}%). Consider introducing new bloodlines.`);
        }
        for (const p of pairings) {
            if (selected.length >= maxCount) break;
            if (!selected.includes(p)) selected.push(p);
        }
        return selected;
    },

    /**
     * v7.1.2: 計画をFamilyMap形式に変換（目標を子として逆算）
     * G0: 目標個体（作出予定）
     * G1: 親（最終交配ペア）
     * G2: 祖父母（中間世代1）
     * G3: 曾祖父母（中間世代2）
     */
    convertToFamilyMapFormat(plan, birds) {
        const data = {
            name: `${plan.targetName} ${this._t('bp_breeding_plan', 'Breeding Plan')}`,
            savedAt: new Date().toISOString(),
            isBreedingPlan: true,
            targetKey: plan.targetKey,
            totalGenerations: plan.totalGenerations,
            // G0: 目標（作出予定）
            offspring: [{
                id: 'plan_target',
                name: `🎯 ${plan.targetName}`,
                sex: 'unknown',
                phenotype: { baseColor: plan.targetKey },
                genotype: plan.analysis.target.required,
                isPlanned: true,
                isTarget: true
            }],
            // G1-G3: 初期化
            sire: null, dam: null,
            sire_sire: null, sire_dam: null,
            dam_sire: null, dam_dam: null,
            sire_sire_sire: null, sire_sire_dam: null,
            sire_dam_sire: null, sire_dam_dam: null,
            dam_sire_sire: null, dam_sire_dam: null,
            dam_dam_sire: null, dam_dam_dam: null
        };

        // 世代ごとのペアリングをFamilyMapの位置にマッピング
        // Gen1 → sire/dam
        // Gen2 → sire_sire/sire_dam (sireを作る) または dam_sire/dam_dam (damを作る)
        // Gen3 → great-grandparents

        const generations = plan.generations || [];

        // 最終世代（Gen1）: 目標を直接作出するペア
        const gen1 = generations.find(g => g.genNumber === 1);
        if (gen1 && gen1.pairings && gen1.pairings.length > 0) {
            const topPair = gen1.pairings[0];
            if (topPair.male) {
                // v7.3.2: isPlanned フラグをチェック
                if (topPair.male.isPlanned) {
                    data.sire = this.createPlannedBird('sire', topPair.male.geneLabel || gen1.targetGene, '♂', 1);
                    data.sire.name = topPair.male.name || data.sire.name;
                } else {
                    data.sire = this.birdToFamilyMapFormat(topPair.male, 'sire', false);
                }
            } else {
                // 中間個体（まだ作出されていない）
                data.sire = this.createPlannedBird('sire', gen1.targetGene, '♂', 1);
            }
            if (topPair.female) {
                // v7.3.2: isPlanned フラグをチェック
                if (topPair.female.isPlanned) {
                    data.dam = this.createPlannedBird('dam', topPair.female.geneLabel || gen1.targetGene, '♀', 1);
                    data.dam.name = topPair.female.name || data.dam.name;
                } else {
                    data.dam = this.birdToFamilyMapFormat(topPair.female, 'dam', false);
                }
            } else {
                data.dam = this.createPlannedBird('dam', gen1.targetGene, '♀', 1);
            }
        }

        // 第2世代（Gen2）: G1の親を作出するペア
        const gen2 = generations.find(g => g.genNumber === 2);
        if (gen2 && gen2.pairings && gen2.pairings.length > 0) {
            // v7.3.17: 最初のペアリングをsireの親、2番目をdamの親として配置
            const pair1 = gen2.pairings[0];
            if (pair1.male && pair1.female) {
                // sireの親として配置
                data.sire_sire = this.birdToFamilyMapFormat(pair1.male, 'sire_sire', true);
                data.sire_dam = this.birdToFamilyMapFormat(pair1.female, 'sire_dam', true);

                // sireが未作出の場合、プランとしてマーク
                if (data.sire && !data.sire.isExisting) {
                    data.sire.fromPairing = { sire: pair1.male.name, dam: pair1.female.name };
                }
            } else if (pair1.recommendation) {
                // 導入が必要な場合
                data.sire_sire = this.createPlannedBird('sire_sire', gen2.targetGene, '♂', 2, pair1.recommendation);
            }

            // v7.3.17: 2番目のペアリングがあればdamの親として配置（異なるペアから子を取ることでいとこ婚を回避）
            const pair2 = gen2.pairings.length > 1 ? gen2.pairings[1] : null;
            if (pair2 && pair2.male && pair2.female) {
                data.dam_sire = this.birdToFamilyMapFormat(pair2.male, 'dam_sire', true);
                data.dam_dam = this.birdToFamilyMapFormat(pair2.female, 'dam_dam', true);

                // damが未作出の場合、プランとしてマーク
                if (data.dam && !data.dam.isExisting) {
                    data.dam.fromPairing = { sire: pair2.male.name, dam: pair2.female.name };
                }
            }
        }

        // 第3世代（Gen3）: G2の親を作出するペア
        const gen3 = generations.find(g => g.genNumber === 3);
        if (gen3 && gen3.pairings && gen3.pairings.length > 0) {
            const pair = gen3.pairings[0];
            if (pair.male && pair.female) {
                data.sire_sire_sire = this.birdToFamilyMapFormat(pair.male, 'sire_sire_sire', true);
                data.sire_sire_dam = this.birdToFamilyMapFormat(pair.female, 'sire_sire_dam', true);
            }
        }

        // 第4世代（Gen4）: 最大4世代
        const gen4 = generations.find(g => g.genNumber === 4);
        if (gen4 && gen4.pairings && gen4.pairings.length > 0) {
            // G4は表示限界外だが、メモとして保存
            data.gen4Note = gen4.goal;
        }

        return data;
    },

    /**
     * v7.1.2: 作出予定の個体を作成
     */
    createPlannedBird(position, targetGene, sex, generation, note) {
        const sexLabel = sex === '♂' ? 'male' : 'female';
        return {
            id: `plan_${position}`,
            name: `📋 ${this._t('bp_planned_bird', 'Planned')} (G${generation})`,
            sex: sexLabel,
            phenotype: { baseColor: 'unknown' },
            genotype: {},
            position: position,
            isPlanned: true,
            isExisting: false,
            targetGene: targetGene,
            generation: generation,
            note: note || null
        };
    },

    /**
     * v7.1.2: 鳥データをFamilyMap用にフォーマット
     * v7.3.13: BirdDBのデータは observed に羽色情報を持つため優先
     */
    birdToFamilyMapFormat(bird, position, isFoundation) {
        // BirdDBのデータは observed.baseColor に羽色を持つ
        // phenotype が文字列の場合もある（旧形式）
        let phenotype;
        if (bird.observed && bird.observed.baseColor) {
            phenotype = bird.observed;
        } else if (typeof bird.phenotype === 'string') {
            phenotype = { baseColor: bird.phenotype };
        } else if (bird.phenotype && bird.phenotype.baseColor) {
            phenotype = bird.phenotype;
        } else {
            phenotype = {};   // 羽色の記録なし（不明のまま渡す。グリーンとみなさない）
        }

        return {
            id: bird.id,
            name: bird.name,
            sex: bird.sex,
            phenotype: phenotype,
            genotype: bird.genotype || {},
            position: position,
            isExisting: true,
            isFoundation: isFoundation || false
        };
    }
};

/**
 * v7.1: runPlanner() - 多世代計画対応版
 * 1世代で不可能な場合は多世代計画を表示
 */
function runPlanner() {
    const T = window.T || {};
    const _t = (key, fallback) => T[key] || fallback;

    const targetSelect = document.getElementById('plannerTarget');
    const resultPanel = document.getElementById('plannerResult');
    const emptyPanel = document.getElementById('plannerEmpty');
    if (!targetSelect || !resultPanel) return;
    const targetKey = targetSelect.value;
    if (!targetKey) { showToast(_t('bp_select_target', 'Please select a target trait'), 'error'); targetSelect.focus(); return; }

    // v7.0: 空パネルを非表示
    if (emptyPanel) emptyPanel.style.display = 'none';

    // v7.1: まず多世代計画を試行
    const multiGenPlan = BirdDB.withSnapshot(() => BreedingPlanner.planMultiGeneration(targetKey));

    if (multiGenPlan.error) {
        let errorHtml = `<div class="empty-state"><p>⚠️ ${multiGenPlan.error}</p>`;
        if (multiGenPlan.suggestion) errorHtml += `<p>${multiGenPlan.suggestion}</p>`;
        if (!BirdDB.getAllBirds().length) errorHtml += registerFirstButton();
        errorHtml += '</div>';
        resultPanel.innerHTML = errorHtml;
        resultPanel.style.display = 'block';
        return;
    }

    const targetName = multiGenPlan.targetName;
    const analysis = multiGenPlan.analysis;

    let html = `<div class="output-header"><span class="output-title" style="color: #4fc3f7 !important;">🎯 ${targetName} ${_t('bp_production_plan', 'Production Plan')}</span></div>`;

    // 目標との差（実計算）。1世代で出るときだけ「1世代で作出可能」を出す
    const finalPairs = ((multiGenPlan.generations || []).find(g => g.genNumber === 1) || {}).pairings || [];
    if (analysis && analysis.canProduceInOneGen && finalPairs.every(p => p.canBreed === false)) {
        html += `<div class="warning-box" id="planBlocked">🚫 ${escapeHtml(_t('bp_only_blocked', 'The target colour can appear in one generation, but none of the current pairs may be bred for health reasons'))}</div>`;
    } else if (analysis && analysis.canProduceInOneGen) {
        html += `<div style="background: rgba(40,167,69,.12) !important; border: 1px solid #28a745 !important; padding: 10px; border-radius: 8px; margin-bottom: 15px;">`;
        html += `<p style="margin:0; color: #8ee6b0 !important;">✅ ${_t('bp_one_gen_possible', 'Can be produced in 1 generation!')}</p>`;
        html += `</div>`;
    } else if (analysis) {
        html += `<div class="gene-gap-analysis" style="background: rgba(255,171,64,.1) !important; border: 1px solid #ffc107 !important; padding: 12px; border-radius: 8px; margin-bottom: 15px; color: #e0e0e0 !important;">`;
        html += `<h4 style="margin-top:0; color: #ffd27a !important;">📊 ${_t('bp_gene_analysis', 'Gene Analysis')}</h4>`;
        html += `<p style="color: #e0e0e0 !important;"><strong style="color: #e0e0e0 !important;">${_t('bp_generations_needed', 'Generations needed')}:</strong> ${multiGenPlan.totalGenerations}+</p>`;
        if (analysis.missing.length > 0) {
            html += `<p style="color: #e0e0e0 !important;"><strong style="color: #e0e0e0 !important;">${_t('bp_missing_genes', 'Missing genes')}:</strong></p><ul style="margin: 5px 0; padding-left: 20px; color: #e0e0e0 !important;">`;
            analysis.missing.forEach(m => {
                const statusText = m.status === 'unknown'
                    ? _t('bp_gene_unknown', 'not known — some birds have this locus recorded as unknown (check by test mating or records)')
                    : m.status === 'absent'
                    ? _t('bp_gene_absent', 'absent (need to introduce)')
                    : _t('bp_in_stock_needs_gen', 'in stock, but no current pair can produce it (needs a generation in between)');
                html += `<li style="color: #e0e0e0 !important;"><strong style="color: #e0e0e0 !important;">${BreedingPlanner._geneLabel(m)}</strong>: ${statusText}</li>`;
            });
            html += `</ul>`;
        }
        if (analysis.combinationOnly) {
            html += `<p style="color: #e0e0e0 !important;"><strong style="color: #e0e0e0 !important;">🔗 ${_t('bp_combination_needed', 'Gene combination needed')}</strong></p>`;
        }
        html += `</div>`;
    }

    // v7.1: 各世代の計画を表示
    if (multiGenPlan.generations && multiGenPlan.generations.length > 0) {
        html += `<div class="generation-plans">`;

        // 世代番号の大きい順（早い世代から）に表示
        const sortedGens = [...multiGenPlan.generations].sort((a, b) => b.genNumber - a.genNumber);

        sortedGens.forEach(gen => {
            const genLabel = gen.genNumber === 1
                ? _t('bp_final_generation', 'Final Generation')
                : _t('bp_generation_n', `Generation ${gen.genNumber}`).replace('{n}', gen.genNumber);

            html += `<div class="generation-card" style="border: 1px solid var(--border-subtle) !important; border-radius: 8px; padding: 12px; margin-bottom: 10px; background: var(--bg-elevated) !important; color: #e0e0e0 !important;">`;
            html += `<h4 style="margin-top: 0; border-bottom: 1px solid var(--border-subtle) !important; padding-bottom: 8px; color: #e0e0e0 !important;">📅 ${genLabel}</h4>`;
            html += `<p style="color: #e0e0e0 !important;"><strong style="color: #e0e0e0 !important;">${_t('bp_goal', 'Goal')}:</strong> ${escapeHtml(gen.goal)}</p>`;

            if (gen.note) {
                html += `<p style="color: #a5b0bb !important; font-style: italic;">${escapeHtml(gen.note)}</p>`;
            }

            if (gen.pairings && gen.pairings.length > 0) {
                html += `<div class="pairing-list">`;
                gen.pairings.forEach((p, i) => {
                    if (p.male && p.female) {
                        const icPercent = p.inbreedingCoef == null ? '—' : (p.inbreedingCoef * 100).toFixed(2) + '%';
                        // インラインスタイルでIC値の色を設定（CSSクラスに依存しない）
                        const icColor = p.inbreedingCoef == null ? '#a5b0bb' : p.inbreedingCoef >= GenoData.health().inbreeding.high ? '#ff8a80' : (p.inbreedingCoef >= GenoData.health().inbreeding.moderate ? '#ffb74d' : '#7ee2a8');

                        html += `<div class="pairing-card" style="background: var(--bg-tertiary) !important; padding: 10px; margin: 5px 0; border-radius: 5px; color: #e0e0e0 !important;">`;
                        html += `<div class="pairing-header" style="color: #e0e0e0 !important; font-weight: bold;">#${i+1} ♂${escapeHtml(p.male.name)} × ♀${escapeHtml(p.female.name)}</div>`;
                        const icLabel = p.isEstimatedIC ? `${_t('bp_f_value', 'F-value')}: ${icPercent} (${_t('bp_estimated', '推定')})` : `${_t('bp_f_value', 'F-value')}: ${icPercent}`;
                        html += `<div class="pairing-stats" style="color: #e0e0e0 !important;">${_t('bp_probability', 'Probability')}: ${p.probability == null ? '—' : BreedingPlanner._pct(p.probability) + '%'}${p.probabilityRange ? ` (? ${BreedingPlanner._pct(p.probabilityRange.min)}–${BreedingPlanner._pct(p.probabilityRange.max)}%)` : ''} | <span style="color: ${icColor} !important; font-weight: bold;">${icLabel}</span></div>`;
                        if (p.recommendation) {
                            html += `<div class="pairing-recommendation" style="color: #d5dbe2 !important;">${escapeHtml(p.recommendation)}</div>`;
                        }
                        (p.cautions || []).forEach(c => { html += `<div class="pairing-caution" style="color: #ffb4ab !important; overflow-wrap: anywhere;">${escapeHtml(c)}</div>`; });
                        html += '</div>';
                    } else if (p.recommendation) {
                        html += `<div class="pairing-card" style="background: rgba(244,67,54,.12) !important; padding: 10px; margin: 5px 0; border-radius: 5px; color: #e0e0e0 !important;">`;
                        html += `<p style="margin: 0; color: #e0e0e0 !important;">${escapeHtml(p.recommendation)}</p>`;
                        html += '</div>';
                    }
                });
                html += '</div>';
            }
            html += '</div>';
        });

        html += '</div>';
    }

    // v7.1: FamilyMapで開くボタン
    if (multiGenPlan.familyMapData) {
        html += `<div style="margin-top: 15px; text-align: center;">`;
        html += `<button type="button" onclick="openPlanInFamilyMap()" class="btn btn-primary" style="padding: 10px 20px; ">`;
        html += `📊 ${_t('bp_open_in_familymap', 'Open in FamilyMap')}</button>`;
        html += `</div>`;

        // グローバルに保存して FamilyMap で使えるように
        window._currentBreedingPlan = multiGenPlan.familyMapData;
    }

    // v6.7.4: 倫理基準の警告を追加（12.5%以上のペアが存在する場合のみ）
    let hasHighInbreeding = false;
    if (multiGenPlan.generations && multiGenPlan.generations.length > 0) {
        for (const gen of multiGenPlan.generations) {
            if (gen.pairings && gen.pairings.length > 0) {
                for (const p of gen.pairings) {
                    if ((p.inbreedingCoef || 0) >= BreedingPlanner.INBREEDING_THRESHOLD) {
                        hasHighInbreeding = true;
                        break;
                    }
                }
            }
            if (hasHighInbreeding) break;
        }
    }

    if (hasHighInbreeding) {
        html += `<div class="ethics-note" style="margin-top: 15px; padding: 10px; background: rgba(244,67,54,.12) !important; border-radius: 5px; font-size: 0.85em; border: 1px solid #a33 !important; color: #ffb4ab !important;">`;
        html += `<p style="margin: 0; color: #ffb4ab !important;"><strong>${_t('bp_ethics_standard', '⚠️ Warning')}:</strong> ${_t('bp_ethics_description', 'Contains pairs violating ethical standards (IC ≥12.5% prohibited). High risk of deformity, weakness, and cognitive impairment')}</p>`;
        html += `</div>`;
    }

    // v7.3.19: 多世代計画（2世代以上）では2系統維持のアドバイスを表示
    // 兄弟婚・従兄弟婚を避けるため、最終世代直前で合流させる戦略を推奨
    if (multiGenPlan.totalGenerations >= 2) {
        html += `<div class="lineage-advice" style="margin-top: 15px; padding: 12px; background: rgba(0,229,255,.08) !important; border-radius: 8px; font-size: 0.9em; border: 1px solid #2a6f8f !important; color: #9fd8ff !important;">`;
        html += `<p style="margin: 0; color: #9fd8ff !important;">${_t('pf_lineage_advice', '💡 Inbreeding avoidance tip: Create 2 separate lineages (sire-line and dam-line) in Phase 1-2, then merge them in Phase 3 to avoid sibling/cousin mating.')}</p>`;
        html += `</div>`;
    }

    // v7.3.20: 近親交配制限セクションを追加
    html += renderInbreedingLimitSectionJS(_t);

    resultPanel.innerHTML = html;
    resultPanel.style.display = 'block';
}

/**
 * v7.3.20: JavaScript用近親交配制限セクション生成
 * @param {Function} _t - 翻訳関数
 * @returns {string} HTML文字列
 */
function renderInbreedingLimitSectionJS(_t) {
    const limits = GenoData.health().lineages;
    return `
    <div class="card inbreeding-limit-section" style="margin-top: 1.5rem; background: #1a2332 !important; border-radius: 8px; padding: 1rem;">
        <h3 class="card-title" style="color: #fff !important; margin-bottom: 1rem;">${_t('inbreeding_limit', 'Inbreeding Limits')}</h3>
        <div class="health-recommendations">
            <ul style="list-style: none; padding: 0; margin: 0;">
                <li class="urgency-critical" style="padding: 0.75rem; margin-bottom: 0.5rem; border-left: 4px solid #f44336; background: rgba(244, 67, 54, 0.1); border-radius: 4px;">
                    <strong style="color: #fff !important;">INO (${_t('lutino', 'Lutino')}/${_t('creamino', 'Creamino')}/${_t('pure_white', 'Pure White')}): ${limits.ino.limit} ${_t('generation', 'gen')}</strong>
                    <span class="rec-detail" style="display: block; margin-top: 0.25rem; color: rgba(255,255,255,0.7); font-size: 0.9em;">${_t('static_ino_limit_desc', 'INO: Immune weakness risk after 2 generations of inbreeding')}</span>
                </li>
                <li class="urgency-critical" style="padding: 0.75rem; margin-bottom: 0.5rem; border-left: 4px solid #f44336; background: rgba(244, 67, 54, 0.1); border-radius: 4px;">
                    <strong style="color: #fff !important;">${_t('pallid', 'Pallid')}: ${limits.pallid.limit} ${_t('generation', 'gen')}</strong>
                    <span class="rec-detail" style="display: block; margin-top: 0.25rem; color: rgba(255,255,255,0.7); font-size: 0.9em;">${_t('static_pallid_limit_desc', 'Pallid: 2 generation limit')}</span>
                </li>
                <li class="urgency-high" style="padding: 0.75rem; margin-bottom: 0.5rem; border-left: 4px solid #ff9800; background: rgba(255, 152, 0, 0.1); border-radius: 4px;">
                    <strong style="color: #fff !important;">${_t('fallow', 'Fallow')}: ${limits.fallow.limit} ${_t('generation', 'gen')}</strong>
                    <span class="rec-detail" style="display: block; margin-top: 0.25rem; color: rgba(255,255,255,0.7); font-size: 0.9em;">${_t('static_fallow_limit_desc', 'Fallow: Watch for vision problems')}</span>
                </li>
                <li class="urgency-moderate" style="padding: 0.75rem; margin-bottom: 0.5rem; border-left: 4px solid #ffc107; background: rgba(255, 193, 7, 0.1); border-radius: 4px;">
                    <strong style="color: #fff !important;">${_t('static_dark_df_title', 'Avoid dark DF x DF')}</strong>
                    <span class="rec-detail" style="display: block; margin-top: 0.25rem; color: rgba(255,255,255,0.7); font-size: 0.9em;">${_t('static_dark_df_desc', 'Feather quality and size suffer. To produce DF, pair two single factor birds; pair a DF bird with one without a dark factor')}</span>
                </li>
                <li style="padding: 0.75rem; border-left: 4px solid #4caf50; background: rgba(76, 175, 80, 0.1); border-radius: 4px;">
                    <strong style="color: #fff !important;">${_t('static_general_limit', 'Others: 4 generations')}</strong>
                </li>
            </ul>
        </div>
    </div>`;
}

/**
 * v7.1: 計画をFamilyMapタブで開く
 * v7.3.18: readOnlyモードで開く（閲覧専用）
 * v7.3.24: デモモード時もプランデータを正しくロード（v7.3.19のバグ修正）
 */
function openPlanInFamilyMap() {
    if (!window._currentBreedingPlan) return;

    if (typeof FamilyMap !== 'undefined') {
        // 作業中の家系図は残したまま、計画を閲覧専用で出す（「自分の家系図に戻る」で戻る）
        FamilyMap.showPlan(window._currentBreedingPlan);

        // FamilyMapタブに切り替え
        if (typeof showTab === 'function') {
            showTab('family');
        }
    }
}

if (typeof window !== 'undefined') {
    window.BreedingPlanner = BreedingPlanner;
}

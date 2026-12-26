/**
 * Agapornis Gene-Forge
 * 目標逆算計画エンジンの画面（Target Breeding Planner）
 *
 * 計画（組の確率・近交係数・健康の規則・足りない遺伝子・間の世代の組）は genetics.php の BreedingPlan が立てる。
 * ここは、登録した個体を送り、返った符号と数値を画面の言葉にし、家系図の位置に並べるだけ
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
     * 繁殖計画。計算は infer.php の plan（genetics.php の BreedingPlan）。つながらないときは例外
     * 2世代以上の計画の最終世代は、どの子を残すかで確率が変わるので、確率を出さない（probability: null）。
     * @param {string} targetKey - 目標色キー
     * @returns {Promise<Object>} 計画（FamilyMap互換形式を含む）か { error, suggestion }
     */
    async planMultiGeneration(targetKey) {
        if (!this.TARGET_REQUIREMENTS[targetKey]) return { error: this._t('bp_unsupported_target', 'Unsupported target trait') };
        const birds = BirdDB.getAllBirds(), numbers = PairJudge.numbering();
        const answer = birds.length ? await askServer(JSON.stringify({ action: 'plan', targetKey, birds: birds.map(b => numbers.record(b)) }), 60000) : { success: true, error: 'no_birds' };
        if (!answer || !answer.success) throw new Error(answer?.error || 'plan');
        if (answer.error) return this._errorText(answer);
        const byNumber = new Map(birds.map(b => [numbers.of(b.id), b]));
        const pair = p => {
            const male = byNumber.get(p.male), female = byNumber.get(p.female), h = PairJudge._health(p.health);
            const cautions = [...h.blocks.map(b => '🚫 ' + b.message), ...h.warnings.map(w => (w.severity === 'high' ? '⚠️ ' : '⚡ ') + w.message)];
            return { male, female, probability: p.probability, percent: p.percent, probabilityRange: p.range, inbreedingCoef: p.f, canBreed: h.canBreed, cautions,
                assumesUnknown: p.assumed || [],
                recommendation: p.carries ? this._carryText(male, female, p) : this._recommendation(p, h.canBreed, cautions) };
        };
        const targetName = this.getColorName(targetKey), pairings = answer.pairs.map(pair);
        const goal = this._tp('bp_goal_produce', { name: targetName }, `Produce ${targetName}`);
        const plan = {
            targetKey, targetName, unrecorded: answer.unrecorded, familyMapData: null, generations: [], totalGenerations: answer.oneGeneration ? 1 : 2,
            analysis: { target: this.TARGET_REQUIREMENTS[targetKey], missing: answer.missing, canProduceInOneGen: answer.oneGeneration, combinationOnly: answer.combinationOnly }
        };
        if (answer.oneGeneration) {
            plan.generations.push({ genNumber: 1, goal, pairings, probability: pairings[0].probability });
        } else {
            // 2世代以上: 間の世代（第2世代）で残す子と、そのためのペア
            if (answer.relatedness) pairings.splice(2, 0, this._relatednessWarning(answer.relatedness));
            const goals = this.generateIntermediateGoals(answer), label = goals.map(g => g.label).join(' + ');
            goals.filter(g => g.needsNewBlood).forEach(g => pairings.push({ recommendation: '🔴 ' + g.description + ' — ' + this._t('bp_need_new_bird', 'Need to acquire bird with this gene'), probability: 0 }));
            goals.filter(g => g.needsRecord).forEach(g => pairings.push({ recommendation: '❓ ' + g.description, probability: 0 }));
            plan.generations.push({ genNumber: 2, goal: goals.map(g => g.description).join(' / '), targetGene: label, pairings, probability: null });
            const offspring = this._tp('bp_offspring_with_gene', { gene: label }, `Generation 2 offspring with ${label}`);
            const planned = mark => ({ name: `${offspring} ${mark}`, isPlanned: true, geneLabel: label });
            plan.generations.push({
                genNumber: 1, goal, probability: null,
                note: this._tp('bp_final_breeding_note', { gene: label, gen: 2 }, `Breed ${label} individuals from Gen 2 together`),
                pairings: [{ male: planned('♂'), female: planned('♀'), probability: null, inbreedingCoef: answer.finalF, isEstimatedIC: true,
                    recommendation: this._tp('bp_select_offspring', { gene: label, gen: 2 }, `Select ${label} offspring from Generation 2`),
                    cautions: answer.finalF === null ? [] : ['ℹ️ ' + this._tp(answer.pairs.length > 1 ? 'bp_final_f_of' : 'bp_final_f_siblings', { f: String(+(100 * answer.siblingF).toFixed(2)) }, '')] }]
            });
        }
        plan.familyMapData = this.convertToFamilyMapFormat(plan);
        return plan;
    },

    /** 計画を立てられない理由の符号 → 知らせの文 */
    _errorText({ error, males, females }) {
        if (error === 'no_birds') return { error: this._t('bp_no_birds', 'No birds registered'), suggestion: this._t('bp_register_hint', 'Register birds in the Bird Management tab first') };
        if (error === 'need_both_sex') return { error: this._t('bp_need_both_sex', 'Both males and females are required'), suggestion: this._tp('bp_current_count', { m: males, f: females }, `Current: ${males} males, ${females} females`) };
        return { error: this._t('bp_no_ethical_pairs', 'No pairs meet ethical standards'),
            suggestion: this._t('bp_introduce_new_blood', 'No pairs with inbreeding coefficient below 12.5%. Introduce unrelated bloodlines.') };
    },

    /** 目標の子が出る組に添える文 */
    _recommendation(p, canBreed, cautions) {
        const possible = '✓ ' + this._t('bp_possible', 'Possible');
        // 健康評価で注意の付く組を「最適」とは言わない
        let text = !canBreed ? '🚫 ' + this._t('bp_breeding_prohibited', 'Breeding prohibited')
            : p.probability >= 0.5 && !cautions.length ? '🌟 ' + this._t('bp_optimal_pair', 'Optimal pair') : possible;
        const names = loci => loci.map(l => this._locusName(l)).join(', ');
        // 遺伝子型が「不明」の座位を野生型と仮定した確率には、そのことを添える（Unknown ≠ Wild Type）
        if (p.assumed.length) text = (canBreed ? possible : text) + ' / ⚠ ' + this._tp('bp_unknown_assumed_wild', { loci: names(p.assumed) }, `${names(p.assumed)}: genotype unknown — this probability assumes wild type`);
        // 羽色の名前どおりに読んだ座位（因子の数は確かめていない）
        if (p.named.length) text += ' / ℹ️ ' + this._tp('bp_read_from_colour', { loci: names(p.named) }, `${names(p.named)}: read from the colour name`);
        return text;
    },

    /** 間の世代の組に添える文（子に残せる遺伝子） */
    _carryText(male, female, p) {
        return `${male.name} × ${female.name} → ${p.percent === null ? '' : p.percent + '% '}${p.carries.map(c => this._geneLabel(c)).join(' + ')}`;
    },

    /** 間の世代の2組の子どうしに血縁が残るときの知らせ */
    _relatednessWarning({ kind, f }) {
        const pct = String(+(f * 100).toFixed(2));
        const [icon, key, fallback] = {
            full_siblings: ['🚫', 'bp_same_parents_warning', `All pairings use the same parents. The final generation will be a full-sibling mating (F=${pct}%). Must introduce new bloodlines.`],
            half_siblings: ['⚠️', 'bp_half_sibling_warning', `The final generation will be a half-sibling mating (F=${pct}%). Consider introducing new bloodlines.`],
            related: ['⚠️', 'bp_cousin_warning', `The final generation will be a mating between related birds (F=${pct}%). Consider introducing new bloodlines.`]
        }[kind];
        return { recommendation: icon + ' ' + this._tp(key, { f: pct }, fallback), probability: 0, isWarning: true };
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

    /**
     * 間の世代の目標。手持ちに無いアレルは導入、手持ちにあるアレルは「そのアレルを持つ子を残す」。
     * 座位ごとには出るのに1ペアでそろわないときは、組み合わせを1つの目標にする
     */
    generateIntermediateGoals(gap) {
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
            goals.push({ locus: null, label: gap.wanted.map(t => this._geneLabel(t)).join(' + '), strategy: 'combine',
                needsNewBlood: false, description: this._t('bp_combination_needed', 'Gene combination needed') });
        }
        return goals;
    },

    /**
     * v7.1.2: 計画をFamilyMap形式に変換（目標を子として逆算）
     * G0: 目標個体（作出予定）
     * G1: 親（最終交配ペア）
     * G2: 祖父母（中間世代1）
     * G3: 曾祖父母（中間世代2）
     */
    convertToFamilyMapFormat(plan) {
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
            phenotype: {},   // 羽色は未定（以前は 'unknown' と書き、画面に英語のまま出た）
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
            dbUpdated: bird.updatedAt || '',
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
let plannerAsked = 0;
async function runPlanner() {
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
    // 計画はサーバー（genetics.php）が立てる。待つ間に目標・登録が変わったら、前の計画は出さない
    const asked = ++plannerAsked, stamp = () => [targetSelect.value, BirdDB.getMode(), BirdDB._revision || 0].join(), before = stamp();
    resultPanel.innerHTML = `<div class="empty-state"><p>⏳ ${escapeHtml(T.calculating)}</p></div>`;
    resultPanel.style.display = 'block';
    let multiGenPlan;
    try {
        multiGenPlan = await BreedingPlanner.planMultiGeneration(targetKey);
    } catch (e) {
        multiGenPlan = { error: escapeHtml(T.server_unreachable) };
    }
    if (asked !== plannerAsked) return;
    if (stamp() !== before) { resultPanel.innerHTML = ''; resultPanel.style.display = 'none'; if (emptyPanel) emptyPanel.style.display = ''; return; }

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
                        html += `<div class="pairing-header" style="color: #e0e0e0 !important; font-weight: bold;">#${i+1} ♂${escapeHtml(p.male.isPlanned ? p.male.name : birdTag(p.male))} × ♀${escapeHtml(p.female.isPlanned ? p.female.name : birdTag(p.female))}</div>`;
                        const icLabel = p.isEstimatedIC ? `${_t('bp_f_value', 'F-value')}: ${icPercent} (${_t('bp_estimated', '推定')})` : `${_t('bp_f_value', 'F-value')}: ${icPercent}`;
                        html += `<div class="pairing-stats" style="color: #e0e0e0 !important;">${_t('bp_probability', 'Probability')}: ${p.percent == null ? '—' : escapeHtml(p.percent) + '%'}${p.probabilityRange ? ` (? ${escapeHtml(p.probabilityRange[0])}–${escapeHtml(p.probabilityRange[1])}%)` : ''} | <span style="color: ${icColor} !important; font-weight: bold;">${icLabel}</span></div>`;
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

    if (multiGenPlan.unrecorded) html += `<p id="planUnrecorded" style="font-size:.85rem;color:var(--text-muted);">⚠️ ${escapeHtml(T.plan_unrecorded)}</p>`;
    if (finalPairs.some(p => p.percent != null)) html += `<p style="font-size:.85rem;color:var(--text-muted);">${escapeHtml(T.plan_share_note)}</p>`;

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
    resultPanel.dataset.target = targetKey;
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

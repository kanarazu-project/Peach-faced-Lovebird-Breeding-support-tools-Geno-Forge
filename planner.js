/**
 * Agapornis Geno-Forge
 * 目標逆算計画エンジンの画面（Target Breeding Planner）
 *
 * 計画（組の確率・近交係数・健康の規則・足りない遺伝子・間の世代の組）は genetics.php の BreedingPlan が立てる。
 * ここは、登録した個体を送り、返った符号と数値を画面の言葉にし、家系図の位置に並べるだけ
 */
const BreedingPlanner = {

    // v7.0: 翻訳対応ヘルパー
    // 計画に出さない近交係数の区切り（正本は genetics.php の AgapornisLoci::HEALTH_RULES）
    get INBREEDING_THRESHOLD() { return GenoData.health().inbreeding.high; },
    
    // SSOT: 繁殖計画の目標（必要な遺伝子型・世代数・難易度・近交制限）は genetics.php が色の定義から作る
    // （PathFinder::targets()。index.php が PLAN_TARGETS として注入）
    get TARGET_REQUIREMENTS() {
        return (typeof PLAN_TARGETS !== 'undefined') ? PLAN_TARGETS : {};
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
        if (!this.TARGET_REQUIREMENTS[targetKey]) return { error: uiText('bp_unsupported_target') };
        // 登録から消した個体と、休ませている・譲った・死んだ個体は、血縁を数えるためだけに送る（候補にはならない。印は numbering の record が付ける）
        const kept = BirdDB.getAllBirds(), birds = [...kept, ...BirdDB.leftBirds()], numbers = PairJudge.numbering(), away = kept.filter(b => BirdDB.isAway(b)).length, unsexed = kept.filter(b => !BirdDB.isAway(b) && !['male', 'female'].includes(b.sex)).length;
        const answer = kept.length ? await askServer(JSON.stringify({ action: 'plan', targetKey, birds: birds.map(b => numbers.record(b)) }), 60000) : { success: true, error: 'no_birds' };
        if (!answer || !answer.success) throw new Error(answer?.error || 'plan');
        if (answer.error && answer.error !== 'no_ethical_pairs') return { ...this._errorText(kept.length ? answer : { error: 'no_birds' }), away, unsexed };
        const byNumber = new Map(birds.map(b => [numbers.of(b.id), b]));
        // 目標の遺伝子（導入する個体・残す子が持つもの）
        const genes = (answer.wanted.length ? answer.wanted : answer.missing).map(w => this._geneLabel(w)).join(', ') || this.getColorName(targetKey), need = uiText('plan_need_gene', { gene: genes });
        if (answer.error === 'no_ethical_pairs') { const said = this._errorText(answer); return { ...said, suggestion: this._and(said.suggestion, need), away, unsexed }; }
        const cautionsOf = h => [...h.blocks.map(b => '🚫 ' + b.message), ...[...h.warnings, ...h.risks].map(w => (w.severity === 'high' ? '⚠️ ' : '⚡ ') + w.message)];
        const pair = p => {
            const male = byNumber.get(p.male), female = byNumber.get(p.female), h = PairJudge._health(p.health), cautions = cautionsOf(h);
            const unsure = PairJudge.unsureText({ ifUnknown: p.ifUnknown.map(x => ({ ...x, ...PairJudge._text(x) })) });   // 「不明」の座位しだいで当てはまる注意
            return { male, female, probability: p.probability, percent: p.percent, probabilityRange: p.range, inbreedingCoef: p.f, unrecorded: !!p.unrecorded, parentUnknown: !!p.parentUnknown, canBreed: h.canBreed,
                cautions: unsure ? [...cautions, unsure] : cautions, assumesUnknown: p.assumed || [], readAsWild: p.entered || [],
                recommendation: p.carries ? this._carryText(male, female, p) + this._basisText(p) : this._recommendation(p, h.canBreed, cautions.length > 0 || !!unsure) };
        };
        const targetName = this.getColorName(targetKey), pairings = answer.pairs.map(pair);
        const goal = uiText('bp_goal_produce', { name: targetName });
        const plan = {
            targetKey, targetName, candidates: answer.candidates, shown: answer.pairs.length, unrecorded: answer.unrecorded, halfRecorded: answer.halfRecorded.map(n => byNumber.get(n)).filter(Boolean), sharedParents: answer.sharedParents, ancestorF: answer.ancestorF, away, unsexed, familyMapData: null, generations: [], onlyRelated: answer.onlyRelated,
            totalGenerations: answer.oneGeneration ? 1 : answer.finalStop === 'later' ? 3 : 2,
            analysis: { target: this.TARGET_REQUIREMENTS[targetKey], missing: answer.missing, canProduceInOneGen: answer.oneGeneration, combinationOnly: answer.combinationOnly }
        };
        if (answer.oneGeneration) {
            plan.generations.push({ genNumber: 1, goal, pairings, probability: pairings[0].probability });
        } else {
            // 2世代以上: 間の世代（第2世代）で残す子と、そのためのペア
            if (answer.relatedness) pairings.splice(2, 0, this._relatednessWarning(answer.relatedness));
            if (!pairings.length && answer.blocked) pairings.push({ recommendation: '🚫 ' + (answer.limited === answer.blocked ? uiText('bp_mid_blocked_run') : this._and(uiText('bp_mid_blocked'), need)), probability: 0 });
            const goals = this.generateIntermediateGoals(answer), label = goals.map(g => g.label).join(' + ');
            goals.filter(g => g.needsNewBlood).forEach(g => pairings.push({ recommendation: '🔴 ' + g.description + ' — ' + uiText('bp_need_new_bird'), probability: 0 }));
            goals.filter(g => g.needsRecord).forEach(g => pairings.push({ recommendation: '❓ ' + g.description, probability: 0 }));
            plan.generations.push({ genNumber: 2, goal: goals.map(g => g.description).join(' / '), targetGene: label, pairings, probability: null });
            const offspring = uiText('bp_offspring_with_gene', { gene: label });
            // 最終の組は、雄・雌それぞれ、どの組の何を持つ子かを書く（シーグリーンの tq と aq は、別々の子に残す）
            const planned = (mark, at) => {
                const from = answer.finalParents?.[at];
                if (from?.bird) return byNumber.get(from.bird);   // 子を、手持ちの個体に掛ける
                const gene = from ? from.carries.map(c => this._geneLabel(c)).join(' + ') : label;
                return { name: `${from ? uiText(gene ? 'bp_chick_of_pair' : 'plan_any_chick', { n: from.pair, gene }) : offspring} ${mark}`, isPlanned: true, geneLabel: gene };
            };
            const last = answer.finalHealth && PairJudge._health(answer.finalHealth);
            // この組では終われないとき（まだ目標が出ない・計画で認める近交係数を越える）は、「最終世代」「この子を選べ」と言わない
            const stop = answer.finalStop && this._and(uiText({ later: 'plan_final_later', related: 'plan_final_related' }[answer.finalStop], { f: String(+(100 * (answer.finalF || 0)).toFixed(2)), limit: String(100 * this.INBREEDING_THRESHOLD) }), answer.finalStop === 'related' ? need : uiText('plan_later_note', { gene: genes }));
            const allowed = !last || last.canBreed;
            plan.generations.push({
                genNumber: 1, goal: answer.finalStop === 'later' ? goals.map(g => g.description).join(' / ') : goal, probability: null, later: answer.finalStop === 'later',
                note: stop ? '' : uiText('bp_final_breeding_note', { gene: label, gen: 2 }),
                pairings: [{ male: planned('♂', 0), female: planned('♀', 1), probability: null, inbreedingCoef: answer.finalF, isEstimatedIC: true, unrecorded: answer.unrecorded, canBreed: allowed && answer.finalStop !== 'related',
                    recommendation: !allowed ? '🚫 ' + uiText('risk_critical') : stop ? (answer.finalStop === 'related' ? '🚫 ' : 'ℹ️ ') + stop : uiText('bp_select_offspring', { gene: label, gen: 2 }),
                    cautions: answer.finalF === null ? [] : [...(last ? cautionsOf(last) : []), ...(answer.finalHealth?.carriers || []).map(k => '⚠️ ' + uiText('plan_final_carrier', { gene: PairJudge.lineageName(k) })), ...(answer.siblingF === null ? [] : ['ℹ️ ' + uiText(answer.pairs.length > 1 ? 'bp_final_f_of' : 'bp_final_f_siblings', { f: String(+(100 * answer.siblingF).toFixed(2)) })])] }]
            });
        }
        // 残す子が、見た目では選べない
        const hidden = [...(answer.finalParents || []).flatMap(x => x.carries), ...(answer.oneGeneration || answer.finalParents ? [] : answer.pairs.flatMap(x => x.carries))].filter(c => c.hidden);
        plan.hidden = [...new Set(hidden.map(c => this._geneLabel(c)))].join(', ');
        plan.mixed = answer.mixed.map(l => this._locusName(l)).join(' + ');
        plan.familyMapData = this.convertToFamilyMapFormat(plan);
        return plan;
    },

    /** 計画を立てられない理由の符号 → 知らせの文 */
    _errorText({ error, males, females }) {
        if (error === 'no_birds') return { error: uiText('bp_no_birds'), suggestion: uiText('bp_register_hint') };
        if (error === 'need_both_sex') return { error: uiText('bp_need_both_sex'), suggestion: uiText('bp_current_count', { m: males, f: females }) };
        return { error: uiText('bp_no_ethical_pairs'),
            suggestion: uiText('bp_introduce_new_blood') };
    },

    /** 目標の子が出る組に添える文 */
    _recommendation(p, canBreed, cautioned) {
        const possible = '✓ ' + uiText('bp_possible');
        // 健康評価で注意の付く組・血縁の記録が無い組・仮定で数えた組を「最適」とは言わない
        const text = !canBreed ? '🚫 ' + uiText('risk_critical')
            : p.probability >= 0.5 && !cautioned && !p.parentUnknown && !p.entered.length && !p.assumed.length && !p.averaged.length ? '🌟 ' + uiText('bp_optimal_pair') : possible;
        return text + this._basisText(p);
    },

    /** 確率が拠っている読み方の断り（仮定した座位・羽色から読んだ座位・2通りの平均・並べ方の平均） */
    _basisText(p) {
        const names = loci => loci.map(l => this._locusName(l)).join(', ');
        let text = '';
        // 遺伝子型が「不明」の座位を野生型と仮定した確率には、そのことを添える（Unknown ≠ Wild Type）
        if (p.assumed.length) text += ' / ⚠ ' + uiText('bp_unknown_assumed_wild', { loci: names(p.assumed) });
        // 「不明」の一覧が無い記録（手で書いたファイルなど）の、野生型として読んだ座位: 確かめた値かどうかが分からない
        if (p.entered.length) text += ' / ⚠ ' + uiText('bp_entered_assumed', { loci: names(p.entered) });
        // 羽色の名前どおりに読んだ座位（因子の数は確かめていない）
        if (p.named.length) text += ' / ℹ️ ' + uiText('bp_read_from_colour', { loci: names(p.named) });
        if (p.averaged.length) text += ' / ⚠ ' + uiText('plan_averaged', { loci: names(p.averaged) });
        if (p.phaseOpen) text += ' / ⚠ ' + uiText('plan_phase_average');
        return text;
    },

    /** 間の世代の組に添える文（子に残せる遺伝子） */
    _carryText(male, female, p) {
        return `${male.name} × ${female.name} → ${p.percent === null ? '' : p.percent + '% ' + (p.sexPercent ? `(♂ ${p.sexPercent[0]}% / ♀ ${p.sexPercent[1]}%) ` : '')}${p.carries.map(c => this._geneLabel(c)).join(' + ')}`;
    },

    /** 間の世代の2組の子どうしに血縁が残るときの知らせ */
    _relatednessWarning({ kind, f }) {
        const pct = String(+(f * 100).toFixed(2));
        const [icon, key] = { full_siblings: ['🚫', 'bp_same_parents_warning'], half_siblings: ['⚠️', 'bp_half_sibling_warning'], related: ['⚠️', 'bp_cousin_warning'] }[kind];
        return { recommendation: icon + ' ' + uiText(key, { f: pct }), probability: 0, isWarning: true };
    },

    /** 2つの文をつなぐ（文の終わりの印が無い文も、続けて読める形にする） */
    _and(a, b) { return a.replace(/[.。]?$/, LANG === 'ja' ? '。' : '. ') + b; },

    /** 座位の名前（LOCI_MASTER。画面の言語が日本語なら日本語、ほかは英語） */
    _locusName(locus) {
        const names = (typeof LOCI_MASTER !== 'undefined' && LOCI_MASTER[locus] || {}).name || {};
        return names[typeof LANG !== 'undefined' && LANG === 'ja' ? 'ja' : 'en'] || locus;
    },

    /** 座位の表示名と、要るアレル（例: PARBLUE (tq)） */
    _geneLabel(m) {
        return this._locusName(m.locus) + (m.alleles && m.alleles.length ? ` (${m.alleles.join(m.anyOf ? ' / ' : ', ')}${m.single ? ', ' + uiText('plan_one_factor') : ''})` : '');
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
                    description: label + ': ' + uiText('bp_gene_unknown') };
            }
            return m.status === 'absent'
                ? { locus: m.locus, label, alleles: m.alleles, strategy: 'need_introduction', needsNewBlood: true,
                    description: uiText('bp_introduce_gene', { gene: label }) }
                : { locus: m.locus, label, alleles: m.alleles, strategy: 'raise_carriers', needsNewBlood: false,
                    description: uiText('bp_raise_carriers', { gene: label }) };
        });
        if (gap.combinationOnly) {
            goals.push({ locus: null, label: gap.wanted.map(t => this._geneLabel(t)).join(' + '), strategy: 'combine',
                needsNewBlood: false, description: uiText('bp_combination_needed') });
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
            name: `${plan.targetName} ${uiText('bp_breeding_plan')}`,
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
            ...BirdDB.createEmptyPedigree()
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
            name: `📋 ${uiText('bp_planned_bird')} (G${generation})`,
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

    /** 登録の個体を、計画の家系図に置く形にする（記録の読み方は BirdDB.mapBird） */
    birdToFamilyMapFormat(bird, position, isFoundation) {
        return { ...BirdDB.mapBird(bird), position, isExisting: true, isFoundation: isFoundation || false };
    }
};

/**
 * v7.1: runPlanner() - 多世代計画対応版
 * 1世代で不可能な場合は多世代計画を表示
 */
let plannerAsked = 0, planUnderWay = null;
/** 同じ目標・同じ登録の計画を立てている間の2度押しは、いまの計算を待つ（サーバーの計算を2つ走らせない） */
function runPlanner() {
    const same = [document.getElementById('plannerTarget')?.value, BirdDB.getMode(), BirdDB._revision || 0].join();
    if (planUnderWay?.same === same) return planUnderWay.job;
    const mine = planUnderWay = { same, job: drawPlan().finally(() => { if (planUnderWay === mine) planUnderWay = null; }) };
    return mine.job;
}
async function drawPlan() {
    const T = window.T || {};

    const targetSelect = document.getElementById('plannerTarget');
    const resultPanel = document.getElementById('plannerResult');
    const emptyPanel = document.getElementById('plannerEmpty');
    if (!targetSelect || !resultPanel) return;
    const targetKey = targetSelect.value;
    if (!targetKey) { showToast(uiText('bp_select_target'), 'error'); targetSelect.focus(); return; }

    // v7.0: 空パネルを非表示
    if (emptyPanel) emptyPanel.style.display = 'none';

    // v7.1: まず多世代計画を試行
    // 計画はサーバー（genetics.php）が立てる。待つ間に目標・登録が変わったら、前の計画は出さない
    const asked = ++plannerAsked, stamp = () => [targetSelect.value, BirdDB.getMode(), BirdDB._revision || 0].join(), before = stamp();
    resultPanel.innerHTML = `<div class="empty-state"><p>⏳ ${escapeHtml(T.calculating)}</p></div>`;
    resultPanel.style.display = 'block';
    let multiGenPlan;
    let cancelled = false;
    try {
        // ほかの画面を見ている間（言語の切り替えのあとの立て直しなど）は、窓で割り込まない
        const job = BreedingPlanner.planMultiGeneration(targetKey);
        multiGenPlan = await (resultPanel.offsetParent ? withHourglass(job) : job);
    } catch (e) {
        cancelled = e.message === 'cancelled';
        multiGenPlan = { error: escapeHtml(askFailure(e)) };
    }
    if (asked !== plannerAsked) return;
    if (cancelled || stamp() !== before) { resultPanel.innerHTML = ''; resultPanel.style.display = 'none'; if (emptyPanel) emptyPanel.style.display = ''; return; }

    if (multiGenPlan.error) {
        let errorHtml = `<div class="empty-state"><p>⚠️ ${multiGenPlan.error}</p>`;
        if (multiGenPlan.suggestion) errorHtml += `<p>${multiGenPlan.suggestion}</p>`;
        if (multiGenPlan.away) errorHtml += `<p id="planAway">ℹ️ ${escapeHtml(uiText('plan_away', { n: multiGenPlan.away }))}</p>`;
        if (multiGenPlan.unsexed) errorHtml += `<p id="planUnsexed">ℹ️ ${escapeHtml(uiText('plan_unsexed', { n: multiGenPlan.unsexed }))}</p>`;
        if (!BirdDB.getAllBirds().length) errorHtml += registerFirstButton();
        errorHtml += '</div>';
        resultPanel.innerHTML = errorHtml;
        resultPanel.style.display = 'block';
        return;
    }

    const targetName = multiGenPlan.targetName;
    const analysis = multiGenPlan.analysis;

    let html = `<div class="output-header"><span class="output-title" style="color: #4fc3f7 !important;">🎯 ${targetName} ${uiText('bp_production_plan')}</span></div>`;

    // 目標との差（実計算）。1世代で出るときだけ「1世代で作出可能」を出す
    const finalPairs = ((multiGenPlan.generations || []).find(g => g.genNumber === 1) || {}).pairings || [];
    if (analysis && analysis.canProduceInOneGen && finalPairs.every(p => p.canBreed === false)) {
        html += `<div class="warning-box" id="planBlocked">🚫 ${escapeHtml(uiText('bp_only_blocked'))}</div>`;
    } else if (analysis && analysis.canProduceInOneGen) {
        html += `<div style="background: rgba(40,167,69,.12) !important; border: 1px solid #28a745 !important; padding: 10px; border-radius: 8px; margin-bottom: 15px;">`;
        html += `<p style="margin:0; color: #8ee6b0 !important;">✅ ${uiText('bp_one_gen_possible')}</p>`;
        html += `</div>`;
    } else if (analysis) {
        html += `<div class="gene-gap-analysis" style="background: rgba(255,171,64,.1) !important; border: 1px solid #ffc107 !important; padding: 12px; border-radius: 8px; margin-bottom: 15px; color: #e0e0e0 !important;">`;
        html += `<h4 style="margin-top:0; color: #ffd27a !important;">📊 ${uiText('bp_gene_analysis')}</h4>`;
        html += `<p style="color: #e0e0e0 !important;"><strong style="color: #e0e0e0 !important;">${uiText('bp_generations_needed')}:</strong> ${multiGenPlan.totalGenerations}+</p>`;
        if (analysis.missing.length > 0) {
            html += `<p style="color: #e0e0e0 !important;"><strong style="color: #e0e0e0 !important;">${uiText('bp_missing_genes')}:</strong></p><ul style="margin: 5px 0; padding-left: 20px; color: #e0e0e0 !important;">`;
            analysis.missing.forEach(m => {
                const statusText = m.status === 'unknown'
                    ? uiText('bp_gene_unknown')
                    : m.status === 'absent'
                    ? uiText('bp_gene_absent')
                    : m.maybe ? uiText('plan_maybe_held') : uiText('bp_in_stock_needs_gen');
                html += `<li style="color: #e0e0e0 !important;"><strong style="color: #e0e0e0 !important;">${BreedingPlanner._geneLabel(m)}</strong>: ${statusText}</li>`;
            });
            html += `</ul>`;
        }
        if (multiGenPlan.onlyRelated) html += `<p id="planOnlyRelated" style="color: #e0e0e0 !important;">⚠️ ${escapeHtml(uiText('plan_only_related'))}</p>`;
        if (analysis.combinationOnly) {
            html += `<p style="color: #e0e0e0 !important;"><strong style="color: #e0e0e0 !important;">🔗 ${uiText('bp_combination_needed')}</strong></p>`;
        }
        html += `</div>`;
    }

    // v7.1: 各世代の計画を表示
    if (multiGenPlan.generations && multiGenPlan.generations.length > 0) {
        html += `<div class="generation-plans">`;

        // 世代番号の大きい順（早い世代から）に表示
        const sortedGens = [...multiGenPlan.generations].sort((a, b) => b.genNumber - a.genNumber);

        sortedGens.forEach(gen => {
            const genLabel = gen.later ? uiText('plan_next_generation') : gen.genNumber === 1
                ? uiText('bp_final_generation')
                : uiText('bp_generation_n').replace('{n}', gen.genNumber);

            html += `<div class="generation-card" style="border: 1px solid var(--border-subtle) !important; border-radius: 8px; padding: 12px; margin-bottom: 10px; background: var(--bg-elevated) !important; color: #e0e0e0 !important;">`;
            html += `<h4 style="margin-top: 0; border-bottom: 1px solid var(--border-subtle) !important; padding-bottom: 8px; color: #e0e0e0 !important;">📅 ${genLabel}</h4>`;
            html += `<p style="color: #e0e0e0 !important;"><strong style="color: #e0e0e0 !important;">${uiText('bp_goal')}:</strong> ${escapeHtml(gen.goal)}</p>`;

            if (gen.note) {
                html += `<p style="color: #a5b0bb !important; font-style: italic;">${escapeHtml(gen.note)}</p>`;
            }

            if (gen.pairings && gen.pairings.length > 0) {
                html += `<div class="pairing-list">`;
                gen.pairings.forEach((p, i) => {
                    if (p.male && p.female) {
                        const icPercent = p.inbreedingCoef == null ? '—' : (p.inbreedingCoef * 100).toFixed(2) + '%';
                        // インラインスタイルでIC値の色を設定（CSSクラスに依存しない）
                        const icColor = p.inbreedingCoef == null ? '#a5b0bb' : p.inbreedingCoef >= GenoData.health().inbreeding.high ? '#ff8a80' : (p.inbreedingCoef >= GenoData.health().inbreeding.moderate ? '#ffb74d' : p.unrecorded || p.parentUnknown ? '#a5b0bb' : '#7ee2a8');   // 緑は、血縁の記録がある組だけ

                        html += `<div class="pairing-card" style="background: var(--bg-tertiary) !important; padding: 10px; margin: 5px 0; border-radius: 5px; color: #e0e0e0 !important;">`;
                        html += `<div class="pairing-header" style="color: #e0e0e0 !important; font-weight: bold;">#${i+1} ♂${escapeHtml(p.male.isPlanned ? p.male.name : birdTag(p.male))} × ♀${escapeHtml(p.female.isPlanned ? p.female.name : birdTag(p.female))}</div>`;
                        const icLabel = p.isEstimatedIC ? `${uiText('bp_f_value')}: ${icPercent} (${uiText('bp_estimated')})` : `${uiText('bp_f_value')}: ${icPercent}${p.unrecorded || p.parentUnknown ? ` (${uiText('pair_unrecorded')})` : ''}`;
                        html += `<div class="pairing-stats" style="color: #e0e0e0 !important;">${uiText('bp_probability')}: ${p.percent == null ? '—' : escapeHtml(p.percent) + '%'}${p.probabilityRange ? ` (? ${escapeHtml(p.probabilityRange[0])}–${escapeHtml(p.probabilityRange[1])}%)` : ''} | <span style="color: ${icColor} !important; font-weight: bold;">${icLabel}</span></div>`;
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

    if (multiGenPlan.candidates > multiGenPlan.shown) html += `<p id="planMore" style="font-size:.85rem;color:var(--text-muted);">ℹ️ ${escapeHtml(uiText('plan_more', { n: multiGenPlan.candidates, k: multiGenPlan.shown }))}</p>`;
    if (multiGenPlan.hidden) html += `<p id="planHidden" class="warning-box" style="font-size:.85rem;">❓ ${escapeHtml(uiText('plan_hidden_note', { gene: multiGenPlan.hidden }))}</p>`;
    if (multiGenPlan.mixed) html += `<p id="planMixed" class="warning-box" style="font-size:.85rem;">⚠️ ${escapeHtml(uiText('calc_mixed', { loci: multiGenPlan.mixed }))}</p>`;
    if (multiGenPlan.away) html += `<p id="planAway" style="font-size:.85rem;color:var(--text-muted);">ℹ️ ${escapeHtml(uiText('plan_away', { n: multiGenPlan.away }))}</p>`;
    if (multiGenPlan.unsexed) html += `<p id="planUnsexed" style="font-size:.85rem;color:var(--text-muted);">ℹ️ ${escapeHtml(uiText('plan_unsexed', { n: multiGenPlan.unsexed }))}</p>`;
    if (multiGenPlan.unrecorded) html += `<p id="planUnrecorded" style="font-size:.85rem;color:var(--text-muted);">⚠️ ${escapeHtml(T.plan_unrecorded)}</p>`;
    if (multiGenPlan.halfRecorded.length && !multiGenPlan.sharedParents) html += `<p id="planHalfRecorded" style="font-size:.85rem;color:var(--text-muted);">⚠️ ${escapeHtml(T.health_partly.replace('{names}', () => namesOf(multiGenPlan.halfRecorded)))}</p>`;
    if (multiGenPlan.sharedParents) html += `<p id="planSharedParent" style="font-size:.85rem;color:var(--text-muted);">⚠️ ${escapeHtml(T.shared_parent_unknown)}</p>`;
    if (multiGenPlan.ancestorF != null) html += `<p id="planSharedAncestor" style="font-size:.85rem;color:var(--text-muted);">⚠️ ${escapeHtml(T.shared_ancestor_unknown.replace('{f}', (multiGenPlan.ancestorF * 100).toFixed(2)))}</p>`;
    if (finalPairs.some(p => p.percent != null)) html += `<p style="font-size:.85rem;color:var(--text-muted);">${escapeHtml(T.plan_share_note)}</p>`;

    // v7.1: FamilyMapで開くボタン
    if (multiGenPlan.familyMapData) {
        html += `<div style="margin-top: 15px; text-align: center;">`;
        html += `<button type="button" onclick="openPlanInFamilyMap()" class="btn btn-primary" style="padding: 10px 20px; ">`;
        html += `📊 ${uiText('bp_open_in_familymap')}</button>`;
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
        html += `<p style="margin: 0; color: #ffb4ab !important;"><strong>${uiText('bp_ethics_standard')}:</strong> ${uiText('bp_ethics_description')}</p>`;
        html += `</div>`;
    }

    // v7.3.19: 多世代計画（2世代以上）では2系統維持のアドバイスを表示
    // 兄弟婚・従兄弟婚を避けるため、最終世代直前で合流させる戦略を推奨
    if (multiGenPlan.totalGenerations >= 2) {
        html += `<div class="lineage-advice" style="margin-top: 15px; padding: 12px; background: rgba(0,229,255,.08) !important; border-radius: 8px; font-size: 0.9em; border: 1px solid #2a6f8f !important; color: #9fd8ff !important;">`;
        html += `<p style="margin: 0; color: #9fd8ff !important;">${uiText('pf_lineage_advice')}</p>`;
        html += `</div>`;
    }

    // 近親交配の世代の上限の欄は、ページにあるもの（index.php の renderInbreedingLimitSection）をそのまま出す
    html += document.querySelector('.inbreeding-limit-section')?.outerHTML || '';

    resultPanel.innerHTML = html;
    resultPanel.style.display = 'block';
    resultPanel.dataset.target = targetKey;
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

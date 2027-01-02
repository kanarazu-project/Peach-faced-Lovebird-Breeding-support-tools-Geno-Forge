/**
 * Agapornis Geno-Forge
 * 目標逆算計画エンジンの画面（Target Breeding Planner）
 *
 * 計画（組の確率・近交係数・健康の規則・足りない遺伝子・間の世代の組）は genetics.php の BreedingPlan が立てる。
 * ここは、登録した個体を送り、返った符号と数値を画面の言葉にし、家系図の位置に並べるだけ
 */
'use strict';
const BreedingPlanner = {

    /**
     * 繁殖計画。計算は infer.php の plan（genetics.php の BreedingPlan）。つながらないときは例外
     * 2世代以上の計画の最終世代は、どの子を残すかで確率が変わるので、確率を出さない。
     * @param {string} targetKey - 目標色キー
     * @returns {Promise<Object>} 計画（FamilyMap互換形式を含む）か { error, suggestion }
     */
    async planMultiGeneration(targetKey) {
        // 登録から消した個体と、休ませている・譲った・死んだ個体は、血縁を数えるためだけに送る（away: 候補にはならない）
        const kept = BirdDB.getAllBirds(), birds = [...kept, ...BirdDB.leftBirds()], numbers = BirdDB.numbering(), live = new Set(kept.filter(b => !BirdDB.isAway(b)).map(b => numbers.of(b.id))), away = kept.filter(b => BirdDB.isAway(b)).length, unsexed = kept.filter(b => !BirdDB.isAway(b) && !GenoData.isSexed(b.sex)).length;
        if (!kept.length) return { ...BirdDB.lack(kept), away, unsexed };
        const answer = await askServer(JSON.stringify({ action: 'plan', targetKey, birds: numbers.everyone().map(r => (live.has(r.id) ? r : { ...r, away: true })) }));
        if (answer.errors) return { error: eachOf(answer.errors.map(({ code, value }) => uiText('calc_' + code, { parent: uiText('target_trait'), value }))) };
        const byNumber = new Map(birds.map(b => [numbers.of(b.id), b]));
        if (answer.error === 'need_both_sex') return { ...BirdDB.needBoth(answer.males, answer.females), away, unsexed };
        // 目標の遺伝子（導入する個体・残す子が持つもの）
        const genes = listed((answer.wanted.length ? answer.wanted : answer.missing).map(w => this._geneLabel(w))) || keyToLabel(targetKey), need = uiText('plan_need_gene', { gene: genes });
        if (answer.error) { const said = this._errorText(answer); return { ...said, suggestion: this._and(said.suggestion, need), away, unsexed }; }
        const unsureOf = of => [PairJudge.unsureText(of)].filter(Boolean);   // 「不明」の座位しだいで当てはまる注意
        const pair = (p, i) => {
            const male = byNumber.get(p.male), female = byNumber.get(p.female), h = PairJudge.healthText(p.health);
            return { male, female, percent: p.percent, probabilityRange: p.range, inbreedingCoef: p.f, kin: h.kin, kinUnsure: p.kinUnsure, canBreed: h.canBreed,
                items: h.items, notes: unsureOf(p),
                recommendation: p.carries ? eachOf([this._carryText(male, female, p, i + 1), ...this._basisText(p)]) : this._recommendation(p, h.canBreed) };
        };
        const targetName = keyToLabel(targetKey), pairings = answer.pairs.map(pair);
        const goal = uiText('bp_goal_produce', { name: targetName });
        const plan = {
            targetKey, targetName, candidates: answer.candidates, shown: answer.pairs.length, kinNotes: PairJudge.kinshipNotes(answer, ids => namesOf(ids.map(n => byNumber.get(n)))),
            away, unsexed, detour: answer.onlyRelated ? 'plan_only_related' : answer.onlyBarred ? 'bp_only_blocked' : null, familyMapData: null, generations: [], totalGenerations: answer.generations, advice: answer.advice, atLeast: answer.atLeast,
            analysis: { missing: answer.missing, byNewBird: !!answer.mate, canProduceInOneGen: answer.oneGeneration, combinationOnly: answer.combinationOnly }
        };
        if (answer.oneGeneration) {
            plan.generations.push({ final: true, goal, pairings, notices: [] });
        } else {
            // 2世代以上: 間の世代（第2世代）で残す子と、そのためのペア
            const kin = answer.relatedness ? [this._relatednessWarning(answer.relatedness, answer.finalF, answer.finalHealth?.kin)] : [];   // 組ではない知らせ
            const notices = [];
            if (!pairings.length && answer.blocked) notices.push({ severity: GenoData.barred(), recommendation: HealthGuardian.barredStyle().icon + ' ' + (answer.limited ? uiText('bp_mid_blocked_run') : this._and(uiText('bp_mid_blocked'), need)) });
            const goals = this._generateIntermediateGoals(answer);
            goals.filter(g => g.needsNewBlood).forEach(g => notices.push({ recommendation: MARKS.caution + ' ' + g.description + ' — ' + uiText('bp_need_new_bird') }));
            goals.filter(g => g.needsRecord).forEach(g => notices.push({ recommendation: MARKS.unsure + ' ' + g.description }));
            const unsettled = () => ({ final: true, goal, pairings: [], notices: [] });   // 迎える個体か、確かめる座位が決まるまで、最後の組は言えない
            // いまの組から目標は出るが間に1世代をはさむときは、足りない遺伝子が無い。出した組に残すものを、目標にする
            const aims = goals.length ? goals.map(g => g.description) : [...new Set(answer.pairs.map((p, i) => (p.carries.length ? uiText('bp_raise_carriers', { gene: this._geneOf(p.carries) }) : uiText('plan_any_chick', { n: i + 1 }))))];
            if (answer.mate) {
                // 迎える1羽を手持ちに掛ければ、次の世代で目標が出る
                plan.generations.push({ ...unsettled(), notices, note: uiText('plan_mate_note', { bird: sexTag(byNumber.get(answer.mate)), sex: GenoData.sexMark(GenoData.sexes().find(sex => sex !== byNumber.get(answer.mate).sex)) }) });
                plan.mixed = mixedLabel(answer.mixed);
                return plan;
            }
            plan.generations.push({ goal: eachOf(aims), pairings, notices: [...kin, ...notices] });
            if (!answer.finalParents) {
                plan.generations.push({ ...unsettled(), note: uiText('bp_final_breeding_note') });
                plan.lookalike = this._unseen(answer.pairs); plan.mixed = mixedLabel(answer.mixed);
                return plan;
            }
            // 最終の組は、雄・雌それぞれ、どの組の何を持つ子かを書く（シーグリーンの tq と aq は、別々の子に残す）
            const planned = sex => {
                const from = answer.finalParents[sex];
                if (from.bird) return byNumber.get(from.bird);   // 子を、手持ちの個体に掛ける
                const of = answer.pairs[from.pair - 1], gene = this._geneOf(from.carries);
                return { name: uiText(gene ? 'bp_chick_of_pair' : 'plan_any_chick', { n: from.pair, gene }), sex, isPlanned: true, from: { male: byNumber.get(of.male), female: byNumber.get(of.female) } };
            };
            const last = answer.finalHealth && PairJudge.healthText(answer.finalHealth);
            // この組では終われないとき（まだ目標が出ない・計画で認める近交係数を越える）は、「最終世代」「この子を選べ」と言わない
            const stop = answer.finalStop && this._and(uiText('plan_final_' + answer.finalStop, { f: GenoData.percentF(answer.finalF), gen: answer.generations }), answer.finalStop === 'related' ? need : uiText('plan_later_note', { gene: genes }));
            const allowed = !last || last.canBreed;
            // 残す子の遺伝子は、答えの finalParents が言う
            const kept = [...new Set(GenoData.sexes().map(sex => answer.finalParents[sex]).filter(x => x.pair && x.carries.length).map(x => this._geneOf(x.carries)))];
            plan.generations.push({
                final: true, goal: answer.finalStop === 'later' ? eachOf(goals.map(g => g.description)) : goal, later: answer.finalStop === 'later',
                notices: [],
                pairings: [{ male: planned('male'), female: planned('female'), inbreedingCoef: answer.finalF, kin: last?.kin, isEstimatedIC: true, kinUnsure: answer.kinUnsure, canBreed: allowed && answer.finalStop !== 'related',
                    recommendation: !allowed ? this._banned() : stop ? (answer.finalStop === 'related' ? HealthGuardian.barredStyle().icon + ' ' : MARKS.info + ' ') + stop : eachOf(kept.map(gene => uiText('bp_select_offspring', { gene, gen: 1 }))),
                    items: last ? last.items : [], notes: answer.finalF === null ? [] : [...(last ? [...unsureOf(answer.finalHealth), ...answer.finalHealth.carriers.map(k => MARKS.caution + ' ' + uiText('plan_final_carrier', { gene: PairJudge.lineageName(k), risk: PairJudge.overLabel(k) }))] : []), ...(answer.siblingF === null ? [] : [MARKS.info + ' ' + uiText(answer.siblingF.length > 1 ? 'bp_final_f_of' : 'bp_final_f_siblings', { f: this._siblingF(answer.siblingF) })])] }]
            });
        }
        // 残す子が、見た目では選べない
        plan.lookalike = this._unseen(Object.values(answer.finalParents || {}));
        plan.mixed = mixedLabel(answer.mixed);
        plan.familyMapData = this._convertToFamilyMapFormat(plan);
        return plan;
    },

    /** 残すもの（carries）のうち、見た目では選べないものの名前 */
    _unseen(of) { return listed([...new Set(of.flatMap(x => x.carries).filter(c => c.lookalike).map(c => this._geneLabel(c)))]); },

    /** 計画を立てられない理由の符号 → 知らせの文 */
    _errorText({ error }) {
        return { error: uiText('plan_' + error), suggestion: uiText(`plan_${error}_hint`) };
    },

    /** 目標の子が出る組に添える文 */
    _recommendation(p, canBreed) {
        const possible = MARKS.safe + ' ' + uiText('bp_possible');
        const text = !canBreed ? this._banned()
            : p.optimal ? '🌟 ' + uiText('bp_optimal_pair') : possible;
        return eachOf([text, ...this._basisText(p), ...(p.phaseOpen ? [MARKS.caution + ' ' + uiText('plan_phase_average')] : [])]);   // 並べ方で割合が変わるのは、目標の子が出る組だけ（間の世代の割合は、子で分かれる座位が1つのときだけ出る）
    },

    /** 同じ組の子どうしの近交係数を、組ごとに書く */
    _siblingF: list => list.length === 1 ? withSign(GenoData.percentF(list[0])) : eachOf(list.map((f, i) => `#${i + 1} ${withSign(GenoData.percentF(f))}`)),
    /** 確率が拠っている読み方の断り（仮定した座位・羽色から読んだ座位・2通りの平均） */
    _basisText(p) {
        const names = loci => listed(loci.map(l => locusLabel(l)));
        const said = [];
        // 遺伝子型が「不明」の座位を野生型と仮定した確率には、そのことを添える（Unknown ≠ Wild Type）
        if (p.assumed.length) said.push(MARKS.caution + ' ' + uiText('bp_unknown_assumed_wild', { loci: names(p.assumed) }));
        // 羽色の名前どおりに読んだ座位（因子の数は確かめていない）
        if (p.named.length) said.push(MARKS.info + ' ' + uiText('bp_read_from_colour', { loci: names(p.named) }));
        if (p.averaged.length) said.push(MARKS.caution + ' ' + uiText('plan_averaged', { loci: names(p.averaged) }));
        return said;
    },

    /** 間の世代の組に添える文（子に残せる遺伝子） */
    _carryText(male, female, p, n) {
        return `${paired([male, female].map(sexTag))} → ${p.percent === null ? '' : withSign(p.percent) + ' ' + (p.sexPercent ? `(${eachOf(GenoData.sexes().map(s => `${GenoData.sexMark(s)} ${withSign(p.sexPercent[s])}`))}) ` : '')}${p.carries.length ? this._geneOf(p.carries) : uiText('plan_any_chick', { n })}`;
    },

    /** 1羽の子に残すもの（keepOf の一覧）の名前 */
    _geneOf(carries) { return carries.map(c => this._geneLabel(c)).join(GenoData.data().joins.mixed); },

    /** 繁殖を勧めない重さの、印と呼び名 */
    _banned() { const s = HealthGuardian.barredStyle(); return `${s.icon} ${s.label}`; },

    /** 間の世代の2組の子どうしに血縁が残るときの知らせ */
    _relatednessWarning(kind, f, severity) {
        return { severity, recommendation: (severity ? HealthGuardian.getRiskStyle(severity).icon : MARKS.info) + ' ' + uiText('plan_kin_' + kind, { f: GenoData.percentF(f) }) };
    },

    /** 2つの文をつなぐ（文の終わりの印が無い文も、続けて読める形にする） */
    _and(a, b) { return uiText('two_sentences', { first: a.replace(/[.。]$/, ''), second: b }); },

    /** 座位の表示名と、要るアレル（例: PARBLUE (tq)） */
    _geneLabel(m) {
        return noted(locusLabel(m.locus), m.alleles.length ? listed([m.alleles.join(GenoData.data().joins[m.anyOf ? 'any' : 'list']), ...(m.single ? [uiText('plan_one_factor')] : [])]) : '');
    },

    /**
     * 間の世代の目標。手持ちに無いアレルは導入、手持ちにあるアレルは「そのアレルを持つ子を残す」。
     * 座位ごとには出るのに1ペアでそろわないときは、組み合わせを1つの目標にする
     */
    _generateIntermediateGoals(gap) {
        const goals = gap.missing.map(m => {
            const label = this._geneLabel(m);
            if (m.status === 'unknown') {
                return { needsNewBlood: false, needsRecord: true,
                    description: labelled(label, uiText('bp_gene_unknown')) };
            }
            return m.status === 'absent'
                ? { needsNewBlood: true,
                    description: uiText('bp_introduce_gene', { gene: label }) }
                : { needsNewBlood: false,
                    description: uiText('bp_raise_carriers', { gene: label }) };
        });
        if (gap.combinationOnly) {
            goals.push({ needsNewBlood: false, description: uiText('bp_combination_needed') });
        }
        return goals;
    },

    /**
     * 計画を家系図の形にする。目標を子の欄に置き、最終の組を親、その親（間の世代の組）を祖父母の欄に置く。
     * 残す子の親は、その子が書かれた組（from）からだけ引く。手持ちの個体の親は、ここで作らない（登録の記録が持ち主）
     */
    _convertToFamilyMapFormat(plan) {
        const data = BirdDB.familyOf({
            name: uiText('bp_breeding_plan', { name: plan.targetName }),
            offspring: [{ id: 'plan_target', name: `${MARKS.target} ${plan.targetName}`, sex: GenoData.unsaid(), observed: { baseColor: plan.targetKey } }]
        });
        const last = plan.generations.find(g => g.final).pairings[0];
        [['sire', last.male], ['dam', last.female]].forEach(([at, bird]) => {
            data[at] = bird.isPlanned ? { id: `plan_${at}`, name: bird.name, sex: bird.sex, observed: {}, genotype: {} } : BirdDB.mapBird(bird);   // 残す子の羽色は未定
            if (!bird.from) return;
            data[GenoData.upPlace(at, GenoData.sideOf('male'))] = BirdDB.mapBird(bird.from.male);
            data[GenoData.upPlace(at, GenoData.sideOf('female'))] = BirdDB.mapBird(bird.from.female);
        });
        return data;
    }
};

// 計画の画面に出ている計画は Latest の 'shownPlan'（無ければ null）:
//   chosen・target・stamp 立てた条件（計画の欄の id → 値。planChoices）・そのうち目標の羽色・登録の版／asked 立て始めたときに画面の欄に出ていた値／job 立てている間の約束（立て終えたら null）／map 家系図に出す形

/** 計画の欄。言語を切り替えても残し、どれかを替えたら、出ている計画は前の条件のもの */
const PLAN_FIELDS = ['plannerTarget'];
const planChoices = () => Object.fromEntries(PLAN_FIELDS.map(id => [id, fieldValue(id)]));
const sameChoices = (a, b) => PLAN_FIELDS.every(id => a[id] === b[id]);

/** chosen の条件（言わなければ、いま欄に出ている値）で計画を立てる。同じ条件・同じ登録の計画を立てている間の2度押しは、いまの計算を待つ（サーバーの計算を2つ走らせない） */
function runPlanner(chosen = planChoices()) {
    const stamp = BirdDB.stamp(), target = chosen.plannerTarget;
    if (!target) { showToast(uiText('bp_select_target'), 'error'); document.getElementById('plannerTarget').focus(); return; }
    const shown = Latest.now('shownPlan');
    if (shown?.job && shown.stamp === stamp && sameChoices(shown.chosen, chosen)) return shown.job;
    const mine = Latest.begin('shownPlan', { chosen, target, stamp, asked: planChoices(), job: null, map: null });
    return mine.job = drawPlan(mine).then(() => mine).finally(() => { mine.job = null; markPlanStale(); });
}
/** 目標の計画の家系図 { target, stamp, map }。shown（runPlanner の答え）が同じ目標なら、それを使う（失敗した・やめた計画を、もう一度頼まない。map は無い） */
async function planMap(target, shown) {
    const stamp = BirdDB.stamp();
    return shown?.target === target ? shown : { target, stamp, map: (await BreedingPlanner.planMultiGeneration(target)).familyMapData };
}
/** 計画の欄が、立てたときと違う: 前の条件の計画だと示す */
document.addEventListener('change', e => { if (PLAN_FIELDS.includes(e.target.id)) markPlanStale(); });
function markPlanStale() { const shown = Latest.now('shownPlan'); markStale(document.getElementById('plannerResult'), !!shown && !shown.job && !sameChoices(shown.chosen, planChoices())); }
/** 出ている計画を消し、最初の案内に戻す */
function dropPlan() {
    const panel = document.getElementById('plannerResult');
    Latest.end('shownPlan');
    panel.innerHTML = ''; panel.hidden = true;
    document.getElementById('plannerEmpty').hidden = false;
}
/** 計画に使えなかった個体の数（手元に居ない・性別が分からない）。計画を立てられたときも、立てられないときも、これで出す */
const leftOutNotes = ({ away, unsexed }) => [['planAway', 'plan_away', away], ['planUnsexed', 'plan_unsexed', unsexed]].filter(([, , n]) => n).map(([id, key, n]) => `<p id="${id}" class="hint">${MARKS.info} ${escapeHtml(uiText(key, { n }))}</p>`).join('');
async function drawPlan(mine) {

    const resultPanel = document.getElementById('plannerResult'), targetKey = mine.target;
    document.getElementById('plannerEmpty').hidden = true;

    // まず多世代計画を試行
    // 計画はサーバー（genetics.php）が立てる。待つ間に目標・登録が変わったら、前の計画は出さない
    resultPanel.innerHTML = waitingBox(uiText('calculating'));
    resultPanel.hidden = false;
    let multiGenPlan, failed = null;
    try {
        // ほかの画面を見ている間（言語の切り替えのあとの立て直しなど）は、窓で割り込まない
        const job = BreedingPlanner.planMultiGeneration(targetKey);
        multiGenPlan = await withHourglass(job, () => isOpen(document.getElementById('planner')));
    } catch (e) {
        failed = e;
    }
    if (!Latest.is('shownPlan', mine)) return;
    if (failed instanceof CalcStopped || !sameChoices(mine.asked, planChoices()) || BirdDB.stamp() !== mine.stamp) { dropPlan(); return; }

    if (failed) { resultPanel.innerHTML = failureBox(failed); return; }
    if (multiGenPlan.error) {
        resultPanel.innerHTML = lackBox(multiGenPlan, leftOutNotes(multiGenPlan));
        return;
    }

    const targetName = multiGenPlan.targetName;
    const analysis = multiGenPlan.analysis;

    let html = resultHead(TABS.planner, uiText('bp_production_plan', { name: targetName }));

    // 目標との差（実計算）。1世代で出るときだけ「1世代で作出可能」を出す
    const finalPairs = multiGenPlan.generations.find(g => g.final).pairings;
    if (analysis.canProduceInOneGen && finalPairs.every(p => p.canBreed === false)) {
        html += `<div id="planBlocked">${HealthGuardian.box(GenoData.barred(), '', uiText('bp_only_blocked'))}</div>`;
    } else if (analysis.canProduceInOneGen) {
        html += HealthGuardian.box('safe', '', uiText('bp_one_gen_possible'));
    } else {
        html += `<div class="plan-box">`;
        html += `<h4>📊 ${uiText('bp_gene_analysis')}</h4>`;
        html += `<p><strong>${labelled(uiText('bp_generations_needed'))}</strong> ${multiGenPlan.totalGenerations}${multiGenPlan.atLeast ? '+' : ''}</p>`;
        if (analysis.missing.length > 0) {
            html += `<p><strong>${labelled(uiText('bp_missing_genes'))}</strong></p><ul>`;
            analysis.missing.forEach(m => {
                const statusText = m.status === 'unknown'
                    ? uiText('bp_gene_unknown')
                    : m.status === 'absent'
                    ? uiText('bp_gene_absent')
                    : m.maybe ? uiText('plan_maybe_held') : uiText(analysis.byNewBird ? 'plan_new_bird_has_too' : 'bp_in_stock_needs_gen');
                html += `<li><strong>${labelled(BreedingPlanner._geneLabel(m))}</strong> ${statusText}</li>`;
            });
            html += `</ul>`;
        }
        if (multiGenPlan.detour) html += `<p id="planOnlyRelated">${MARKS.caution} ${escapeHtml(BreedingPlanner._and(uiText(multiGenPlan.detour), uiText('plan_detour')))}</p>`;
        if (analysis.combinationOnly) {
            html += `<p><strong>🔗 ${uiText('bp_combination_needed')}</strong></p>`;
        }
        html += `</div>`;
    }

    // 各世代の計画を表示
    html += `<div>`;

    multiGenPlan.generations.forEach((gen, i) => {   // 早い世代から
        const genLabel = gen.later ? uiText('plan_next_generation') : gen.final
            ? uiText('bp_final_generation')
            : uiText('bp_generation_n', { n: i + 1 });

        html += `<div class="generation-card">`;
        html += `<h4>📅 ${genLabel}</h4>`;
        html += `<p><strong>${labelled(uiText('bp_goal'))}</strong> ${escapeHtml(gen.goal)}</p>`;

        if (gen.note) {
            html += `<p class="generation-note">${escapeHtml(gen.note)}</p>`;
        }

        if (gen.pairings.length > 0) {
            html += `<div>`;
            gen.pairings.forEach((p, i) => {
                const icPercent = p.inbreedingCoef == null ? NONE.empty : withSign(GenoData.percentF(p.inbreedingCoef));
                const icClass = p.kin ? HealthGuardian.getRiskStyle(p.kin).cls : p.inbreedingCoef == null || p.kinUnsure ? '' : HealthGuardian.getRiskStyle('safe').cls;   // 緑は、血縁を確かめてある組だけ

                html += `<div class="pairing-card">`;
                html += `<div class="pairing-header">#${i+1} ${paired([p.male, p.female].map(b => escapeHtml(sexTag(b))))}</div>`;
                const icLabel = labelled(uiText('inbreeding_coefficient'), [p.isEstimatedIC && 'bp_estimated', p.kinUnsure && 'pair_unrecorded'].filter(Boolean).reduce((text, k) => withNote(text, uiText(k)), icPercent));
                html += `<div class="pairing-stats">${labelled(uiText('bp_probability'))} ${p.percent == null ? NONE.empty : escapeHtml(withSign(p.percent))}${p.probabilityRange ? ` (? ${escapeHtml(p.probabilityRange[0])}–${escapeHtml(withSign(p.probabilityRange[1]))})` : ''}${GenoData.data().joins.any}<span class="risk-title ${icClass}">${icLabel}</span></div>`;
                if (p.recommendation) html += `<div class="pairing-recommendation">${escapeHtml(p.recommendation)}</div>`;
                html += PairJudge.lines(p.items);
                html += PairJudge.notesHtml(p.notes.map(text => ({ text })));
                html += '</div>';
            });
            html += '</div>';
        }
        gen.notices.forEach(x => { html += `<div class="pairing-card ${x.severity ? HealthGuardian.getRiskStyle(x.severity).cls : ''}"><p>${escapeHtml(x.recommendation)}</p></div>`; });
        html += '</div>';
    });

    html += '</div>';

    if (multiGenPlan.candidates > multiGenPlan.shown) html += `<p id="planMore" class="hint">${MARKS.info} ${escapeHtml(uiText('plan_more', { n: multiGenPlan.candidates, k: multiGenPlan.shown }))}</p>`;
    if (multiGenPlan.lookalike) html += noticeBox('unsure', escapeHtml(uiText('plan_hidden_note', { gene: multiGenPlan.lookalike })), '', 'id="planHidden"');
    if (multiGenPlan.mixed) html += noticeBox('caution', escapeHtml(uiText('calc_mixed', { loci: multiGenPlan.mixed })), '', 'id="planMixed"');
    html += leftOutNotes(multiGenPlan);
    html += PairJudge.notesHtml(multiGenPlan.kinNotes, 'plan');
    if (finalPairs.some(p => p.percent != null)) html += `<p class="hint">${escapeHtml(uiText('plan_share_note'))}</p>`;

    // FamilyMapで開くボタン
    if (multiGenPlan.familyMapData) {
        html += `<div class="plan-open">`;
        html += `<button type="button" data-act="plan" class="btn btn-primary">`;
        html += `${TABS.family.icon} ${uiText('bp_open_in_familymap')}</button>`;
        html += `</div>`;
    }

    // 倫理基準の警告を追加（計画で認めない近さの組があるとき）
    if (multiGenPlan.generations.some(g => g.pairings.some(p => p.kin === GenoData.barred()))) {
        html += HealthGuardian.box(GenoData.barred(), `<p>${uiText('bp_ethics_description')}</p>`, uiText('bp_ethics_standard'));
    }

    // 2系統を分けておく助言。付けるかはサーバーが決める
    if (multiGenPlan.advice) {
        html += `<div class="advice">`;
        html += `<p>💡 ${uiText(multiGenPlan.advice)}</p>`;
        html += `</div>`;
    }

    html += LIMITS_HTML;   // 続けがけの上限（page_data.php の renderInbreedingLimitSection）

    resultPanel.innerHTML = html;
    mine.map = multiGenPlan.familyMapData;
}

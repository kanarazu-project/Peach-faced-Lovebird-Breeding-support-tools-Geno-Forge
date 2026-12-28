<?php
/**
 * PathFinder 翻訳キー
 * Geno-Forge v6.8.2
 * 
 * 対応言語: ja, en, de, fr, it, es
 * 
 * 使用方法:
 * lang.php の末尾で require_once して array_merge
 */

// ============================================================
// 日本語 (Japanese)
// ============================================================
$pf_ja = [
    'pf_prev_gen_carrier' => '前の世代の保因個体',
    'pf_multi_carrier' => '必要な変異をすべて受け継いだ個体',
    'pf_multi_carrier_or_expressing' => '必要な変異をすべて受け継いだ個体（発現個体でもよい）',
    'pf_warning_dd_pairing' => '⚠️ ダーク2因子（DD）どうしの交配は避けてください。羽がややゆるくなり、羽並みが整いにくくなります（羽の質の話で、致死や虚弱の報告ではありません）。DD を作るなら1因子どうし、DD を使うならダークなしの相手と組みます。',
    // ステップタイトル
    'pf_wild_type' => '野生型',
    'pf_wild_type_result' => '基本色は追加因子不要',
    'pf_introduce_slr' => '{locus_name}因子の導入',
    'pf_introduce_ar' => '{locus_name}因子の導入（世代{gen}）',
    'pf_introduce_dominant' => '{locus_name}因子の導入',

    // 親の説明
    'pf_expressed_female' => '発現メス',

    // 結果説明
    'pf_slr_result' => '♂子は100%スプリット、♀子の発現は0%',
    'pf_ar_result' => '子は100%スプリット → 兄妹交配で25%発現',
    'pf_dominant_result' => '子の{pct}%が{locus_name}因子を持つ',

    // 警告
    'pf_warning_ino' => '⚠️ INO・パリッド系どうしの交配は、血縁が無くても続けて{GEN_INO}世代までにしてください（用心のための上限）',
    'pf_warning_fallow' => '⚠️ ファロー系は健康リスクに注意してください',
    'pf_warning_complex' => '⚠️ 複合形質（Tier {tier}）：複数世代が必要です',

    // エラー
    'pf_unsupported_target' => '未対応の目標形質です: {target}',

    // その他
    'pf_estimated_gen' => '推定世代数',

    // ============================================================
    // BreedingPlanner 翻訳キー
    // ============================================================
    'bp_production_plan' => '生産計画',
    'bp_probability' => '確率',
    'bp_f_value' => '近交係数',
    'bp_estimated' => '推定',
    'bp_optimal_pair' => '最適ペア',
    'bp_possible' => '可能',
    'bp_ethics_standard' => '⚠️ 警告',
    'bp_ethics_description' => '倫理基準（近交係数{F_LIMIT}%以上は禁止）に抵触するペアが含まれています。血縁の近い組では、弱い子や育たない子が増えるおそれがあります（近交弱勢）',
    'bp_select_target' => '目標形質を選択してください',
    'bp_unsupported_target' => '未対応の目標形質です',
    'bp_no_birds' => '登録された個体がありません',
    'bp_register_hint' => '個体管理タブで個体を登録してください',
    'bp_need_both_sex' => '♂と♀の両方が必要です',
    'bp_current_count' => '現在: ♂{m}羽、♀{f}羽',
    'bp_no_ethical_pairs' => '倫理基準を満たすペアがありません',
    'bp_goal_produce' => '{name}を生産',

    // v7.1: 多世代計画キー
    'bp_gene_analysis' => '遺伝子分析',
    'bp_generations_needed' => '必要世代数',
    'bp_missing_genes' => '不足遺伝子',
    'bp_gene_absent' => '未保有（導入が必要）',
    'bp_gene_unknown' => '分からない（この座位が「不明」の個体が居る。試し交配か記録で確かめる）',
    'bp_unknown_assumed_wild' => '{loci}: 遺伝子型が不明 — この確率は野生型と仮定した値',
    'bp_in_stock_needs_gen' => '手持ちにあるが、いまのペアからは出ない（間に1世代以上が必要）',
    'bp_raise_carriers' => '{gene}を持つ子を残す',
    'bp_one_gen_possible' => '1世代で作出可能！',
    'bp_final_generation' => '最終世代（目標作出）',
    'bp_generation_n' => '第{n}世代',
    'bp_goal' => '目標',
    'bp_need_new_bird' => 'この遺伝子を持つ個体の導入が必要',
    'bp_introduce_gene' => '{gene}遺伝子を導入',
    'bp_breeding_plan' => '配合計画',
    'bp_open_in_familymap' => '一族推論で開く',

    // v7.1.1: 組み合わせ分析
    'bp_combination_needed' => '遺伝子の組み合わせが必要',

    // v7.3.15: 近親交配回避
    'bp_same_parents_warning' => '全ペアリングが同じ両親を使用。最終世代は全兄弟婚（F={f}%）になります。新しい血統の導入が必須です。',
    'bp_half_sibling_warning' => '最終世代は半兄弟婚（F={f}%）になります。新しい血統の導入を検討してください。',
    'bp_cousin_warning' => '最終世代は血縁のある個体どうしの交配（F={f}%）になります。新しい血統の導入を検討してください。',

    // ============================================================
    // v7.2: 交配シナリオ翻訳キー
    // ============================================================
    'pf_breeding_scenario' => '交配シナリオ',
    'pf_required_genes' => '必要な遺伝子',
    'pf_phase_label' => 'フェーズ {n}',
    'pf_summary' => 'まとめ',

    // 個体表現
    'pf_any_male' => '任意の♂',
    'pf_any_female' => '任意の♀',
    'pf_expressing' => '発現個体',
    'pf_expressing_female' => '発現♀',
    'pf_wildtype' => '野生型',
    'pf_sf_individual' => 'SF個体',
    'pf_caution_lookalike' => '{bird}: グリーン系のこの羽色は、ダーク・バイオレットが「{value}」の個体と「{to}」の個体とでほとんど同じに見えます。この確率は「{value}」の個体（両親の記録か試し交配で確かめた個体）での値です。「{to}」の個体なら結果が変わります。',
    'pf_split_male' => 'スプリット♂',
    'pf_split_from_g1' => 'G1から得たスプリット',
    'pf_split_male_from_g1' => 'G1から得たスプリット♂',
    'pf_all_required_genes' => '全必要遺伝子を保有',

    // フェーズタイトル
    'pf_scenario_wildtype' => '野生型の繁殖',
    'pf_scenario_wildtype_desc' => '追加の遺伝子は不要です',
    'pf_scenario_green_result' => '100% グリーン',
    'pf_scenario_wildtype_summary' => 'グリーン同士の交配で100%グリーンが得られます',

    // SLR（伴性劣性）シナリオ
    'pf_scenario_slr_phase1' => '{locus}のスプリット♂を作出',
    'pf_scenario_slr_phase2' => '{locus}発現個体を作出',
    'pf_scenario_slr_result1' => '♂子: 100%スプリット{locus}',
    'pf_scenario_slr_result2' => '♀子の50%が発現、♂子の50%がスプリット',
    'pf_scenario_slr_summary' => '2世代で目標を作出可能。発現♀から始め、スプリット♂を作り、そのスプリット♂から発現個体を得ます。',

    // 優性シナリオ
    'pf_scenario_dom_phase1' => '{locus} DF個体を作出',
    'pf_scenario_dom_result1' => '25%がDF（ホモ）、50%がSF（ヘテロ）',
    'pf_scenario_dom_summary' => '1因子（SF）どうしの交配で、目標の2因子（DF）の個体が25%得られます。',

    // 単純シナリオ
    'pf_scenario_simple' => '直接交配',
    'pf_scenario_simple_result' => '{prob}%の確率で目標が出現',
    'pf_scenario_simple_summary' => '1世代で目標を作出可能です。',

    // AR（常染色体劣性）シナリオ
    'pf_scenario_ar_phase1' => '{locus}スプリットを作出',
    'pf_scenario_ar_phase2' => '{locus}をホモ化して作出',
    'pf_scenario_ar_result1' => '子は100%スプリット{locus}',
    'pf_scenario_ar_result2' => '25%の確率で目標（ホモ）が出現',
    'pf_scenario_ar_summary' => 'まず発現個体×野生型でスプリットを作り、スプリット同士の交配で25%の確率で目標が得られます。',

    // 複数遺伝子シナリオ
    'pf_phase_final_desc' => '全ての遺伝子を持つ個体同士を交配し、目標を作出します',
    // v7.3.9: 現実的な市場シナリオ（発現個体から開始）
    'pf_phase_n_combine_direct' => 'フェーズ {n}: 発現個体の交配',
    'pf_phase_n_add_gene' => 'フェーズ {n}: {gene}の追加',
    'pf_phase_n_final' => 'フェーズ {n}: 目標の作出',
    'pf_acquire_and_cross_desc' => '{gene1}発現個体と{gene2}発現個体を入手して交配',
    'pf_cross_expressing' => '発現個体同士を交配',
    'pf_expressing_trait' => '{gene}発現',
    'pf_offspring_carry_both' => '子の中に{gene1}と{gene2}の両方を受け継ぐ個体が出ます（割合は計画の検算を参照）',
    'pf_add_expressing_desc' => '前世代の個体に{gene}発現個体を交配',
    'pf_some_carry_genes' => '子の一部が{genes}を保有',
    'pf_add_gene_to_line' => '{gene}を追加',
    'pf_carrying_genes' => '{genes}保有',
    'pf_final_cross' => '最終交配',
    'pf_final_result' => '目標表現型が出現（確率は遺伝子数による）',
    'pf_final_note' => '劣性の変異は、父と母から1つずつ受け継いだ子に現れます。伴性の劣性の変異は、メスなら父からの1つで現れます。優性の変異は、どちらか一方からの1つで現れます',
    'pf_scenario_multi_summary' => '{target}の作出には約{gens}世代が必要です。必要遺伝子: {genes}',
    'pf_caution_two_alleles' => '目標には、{a} と {b} が1つずつ要ります。前の世代の子はどちらか1つしか持たず、見た目では見分けられません。同じ側どうしの組からは目標が出ないので、{color_a}から始める系統と{color_b}から始める系統を別々に作り、最後に掛け合わせてください',
    'pf_caution_alike' => '見た目が同じ子のうち、この遺伝子型なのは {shares} だけです。見た目では選べないので、試し交配で確かめてから使ってください',
    'pf_note_early' => 'この組の子に、もう目標の色が {p}% 出ます。出れば、残りの手順は要りません',
    'pf_caution_siblings' => '1つの系統だけで進めると、この組は兄妹どうしになり、近交係数が {f}%（健康評価では繁殖禁止）になります。同じ手順を血縁の無い別の系統でも進め、それぞれの子を掛けてください',
    'pf_lineage_advice' => '💡 近親交配回避のヒント: 父方系統と母方系統の2系統を別々に作り、最後の交配で合流させると、兄弟婚・従兄弟婚を避けられます。',

    // v7.2追加: 計画済み個体
    'bp_planned_bird' => '計画済み',

    // v7.3.8: 市場入手性
    'pf_avail_warning_difficult' => '⚠️ 入手困難な祖',
    'pf_avail_note_difficult' => '以下の羽色は希少で入手に時間を要する場合があります',
    'pf_avail_warning_normal' => '※ やや希少な祖',
    'pf_avail_badge_difficult' => '入手困難',
    'pf_avail_badge_normal' => 'やや希少',
    'pf_avail_warning_unknown' => '入手しやすさ不明',
    'pf_avail_note_unknown' => '次の羽色は、入手しやすさの資料がありません（入手しやすいという意味ではありません）',
    'pf_avail_badge_unknown' => '入手性不明',

    // v7.3.14: Phase Inference Display (i18n compliant)

];

// ============================================================
// 英語 (English)
// ============================================================
$pf_en = [
    'pf_prev_gen_carrier' => 'Carrier from the previous generation',
    'pf_multi_carrier' => 'Bird carrying all required mutations',
    'pf_multi_carrier_or_expressing' => 'Bird carrying all required mutations (visual is fine too)',
    'pf_warning_dd_pairing' => '⚠️ Avoid pairing two double dark factor (DD) birds: the feathers become looser and the plumage less tight (this is about feather quality, not a report of lethality or weak chicks). To produce DD, pair two single factor birds; pair a DD bird with one without a dark factor.',
    // Step titles
    'pf_wild_type' => 'Wild Type',
    'pf_wild_type_result' => 'Base color requires no additional factors',
    'pf_introduce_slr' => 'Introduce {locus_name}',
    'pf_introduce_ar' => 'Introduce {locus_name} (Gen {gen})',
    'pf_introduce_dominant' => 'Introduce {locus_name}',

    // Parent descriptions
    'pf_expressed_female' => 'Expressed Female',

    // Result descriptions
    'pf_slr_result' => 'Male offspring: 100% split, Female offspring: 0% expressing',
    'pf_ar_result' => '100% split offspring → sibling cross for 25% expression',
    'pf_dominant_result' => '{pct}% of offspring carry {locus_name}',

    // Warnings
    'pf_warning_ino' => '⚠️ Pair INO/Pallid birds with each other for no more than {GEN_INO} generations in a row, even if unrelated (precautionary limit)',
    'pf_warning_fallow' => '⚠️ Fallow: Health risks require attention',
    'pf_warning_complex' => '⚠️ Complex trait (Tier {tier}): Multiple generations required',

    // Errors
    'pf_unsupported_target' => 'Unsupported target trait: {target}',

    // Other
    'pf_estimated_gen' => 'Estimated generations',

    // ============================================================
    // BreedingPlanner translation keys
    // ============================================================
    'bp_production_plan' => 'Production Plan',
    'bp_probability' => 'Probability',
    'bp_f_value' => 'F-value',
    'bp_estimated' => 'Est.',
    'bp_optimal_pair' => 'Optimal pair',
    'bp_possible' => 'Possible',
    'bp_ethics_standard' => '⚠️ Warning',
    'bp_ethics_description' => 'This plan contains a pair that breaks the ethics limit (inbreeding coefficient of {F_LIMIT}% or more is not allowed). Close relatives may produce more weak or non-viable chicks (inbreeding depression)',
    'bp_select_target' => 'Please select a target trait',
    'bp_unsupported_target' => 'Unsupported target trait',
    'bp_no_birds' => 'No birds registered',
    'bp_register_hint' => 'Register birds in the Bird Management tab first',
    'bp_need_both_sex' => 'Both males and females are required',
    'bp_current_count' => 'Current: {m} males, {f} females',
    'bp_no_ethical_pairs' => 'No pairs meet ethical standards',
    'bp_goal_produce' => 'Produce {name}',

    // v7.1: Multi-generation planning keys
    'bp_gene_analysis' => 'Gene Analysis',
    'bp_generations_needed' => 'Generations needed',
    'bp_missing_genes' => 'Missing genes',
    'bp_gene_absent' => 'absent (need to introduce)',
    'bp_gene_unknown' => 'not known — some birds have this locus recorded as unknown (check by test mating or records)',
    'bp_unknown_assumed_wild' => '{loci}: genotype unknown — this probability assumes wild type',
    'bp_in_stock_needs_gen' => 'in stock, but no current pair can produce it (needs a generation in between)',
    'bp_raise_carriers' => 'Keep offspring that carry {gene}',
    'bp_one_gen_possible' => 'Can be produced in 1 generation!',
    'bp_final_generation' => 'Final Generation (Target)',
    'bp_generation_n' => 'Generation {n}',
    'bp_goal' => 'Goal',
    'bp_need_new_bird' => 'Need to acquire bird with this gene',
    'bp_introduce_gene' => 'Introduce {gene} gene',
    'bp_breeding_plan' => 'Breeding Plan',
    'bp_open_in_familymap' => 'Open in Family Inference',

    // v7.1.1: Combination analysis
    'bp_combination_needed' => 'Gene combination needed',

    // v7.3.15: Inbreeding avoidance
    'bp_same_parents_warning' => 'All pairings use the same parents. The final generation will be a full-sibling mating (F={f}%). Must introduce new bloodlines.',
    'bp_half_sibling_warning' => 'The final generation will be a half-sibling mating (F={f}%). Consider introducing new bloodlines.',
    'bp_cousin_warning' => 'The final generation will be a mating between related birds (F={f}%). Consider introducing new bloodlines.',

    // ============================================================
    // v7.2: Breeding Scenario Translation Keys
    // ============================================================
    'pf_breeding_scenario' => 'Breeding Scenario',
    'pf_required_genes' => 'Required Genes',
    'pf_phase_label' => 'Phase {n}',
    'pf_summary' => 'Summary',

    // Individual descriptions
    'pf_any_male' => 'Any male',
    'pf_any_female' => 'Any female',
    'pf_expressing' => 'Expressing individual',
    'pf_expressing_female' => 'Expressing female',
    'pf_wildtype' => 'Wild type',
    'pf_sf_individual' => 'SF individual',
    'pf_caution_lookalike' => '{bird}: in the green series this colour looks practically the same with dark and violet {value} as with {to}. The percentage is for a {value} bird (known from its parents or from a test pairing). With a {to} bird the result is different.',
    'pf_split_male' => 'Split male',
    'pf_split_from_g1' => 'Split from G1',
    'pf_split_male_from_g1' => 'Split male from G1',
    'pf_all_required_genes' => 'Carrying all required genes',

    // Phase titles
    'pf_scenario_wildtype' => 'Wild Type Breeding',
    'pf_scenario_wildtype_desc' => 'No additional genes required',
    'pf_scenario_green_result' => '100% Green',
    'pf_scenario_wildtype_summary' => 'Breeding green to green produces 100% green offspring',

    // SLR scenarios
    'pf_scenario_slr_phase1' => 'Create split {locus} male',
    'pf_scenario_slr_phase2' => 'Produce expressing {locus}',
    'pf_scenario_slr_result1' => 'Male offspring: 100% split {locus}',
    'pf_scenario_slr_result2' => '50% of females express, 50% of males are split',
    'pf_scenario_slr_summary' => 'Target can be produced in 2 generations. Start with expressing female, create split males, then breed split males to get expressing offspring.',

    // Dominant scenarios
    'pf_scenario_dom_phase1' => 'Create {locus} DF individual',
    'pf_scenario_dom_result1' => '25% DF (homozygous), 50% SF (heterozygous)',
    'pf_scenario_dom_summary' => 'Pairing two single-factor (SF) birds gives 25% double-factor (DF) offspring, which are the target.',

    // Simple scenarios
    'pf_scenario_simple' => 'Direct Cross',
    'pf_scenario_simple_result' => '{prob}% chance of producing target',
    'pf_scenario_simple_summary' => 'Target can be produced in 1 generation.',

    // AR scenarios
    'pf_scenario_ar_phase1' => 'Create {locus} splits',
    'pf_scenario_ar_phase2' => 'Fix {locus} to homozygous',
    'pf_scenario_ar_result1' => 'Offspring: 100% split {locus}',
    'pf_scenario_ar_result2' => '25% chance of target (homozygous)',
    'pf_scenario_ar_summary' => 'First breed expressing × wild type to create splits, then breed splits together for 25% chance of target.',

    // Multi-gene scenarios
    'pf_phase_final_desc' => 'Cross individuals carrying all required genes to produce target',
    // v7.3.9: Realistic market scenario (start from expressing birds)
    'pf_phase_n_combine_direct' => 'Phase {n}: Cross Expressing Birds',
    'pf_phase_n_add_gene' => 'Phase {n}: Add {gene}',
    'pf_phase_n_final' => 'Phase {n}: Produce Target',
    'pf_acquire_and_cross_desc' => 'Acquire {gene1} and {gene2} expressing birds and cross',
    'pf_cross_expressing' => 'Cross expressing birds',
    'pf_expressing_trait' => '{gene} expressing',
    'pf_offspring_carry_both' => 'Some offspring inherit both {gene1} and {gene2} (see the plan check for the share)',
    'pf_add_expressing_desc' => 'Cross previous generation with {gene} expressing bird',
    'pf_some_carry_genes' => 'Some offspring carry {genes}',
    'pf_add_gene_to_line' => 'Add {gene}',
    'pf_carrying_genes' => 'Carrying {genes}',
    'pf_final_cross' => 'Final cross',
    'pf_final_result' => 'Target phenotype appears (probability depends on gene count)',
    'pf_final_note' => 'A recessive mutation shows when the bird receives it from both parents. A sex-linked recessive shows in a hen with one copy from her sire. A dominant mutation shows with one copy from either parent',
    'pf_scenario_multi_summary' => 'Producing {target} requires approximately {gens} generations. Required genes: {genes}',
    'pf_caution_two_alleles' => 'The target needs one {a} and one {b}. Chicks of the previous generation carry only one of them and look alike, and two carriers of the same allele never give the target. Build one line from {color_a} and another from {color_b}, and join them in this pairing',
    'pf_caution_alike' => 'Among chicks that look the same, only {shares} have this genotype. Looks cannot pick them out, so confirm by a test breeding before using them',
    'pf_note_early' => 'This pair already gives the target colour in {p}% of its chicks. If one appears, the remaining steps are not needed',
    'pf_caution_siblings' => 'If you follow only one line, this pair will be siblings: inbreeding coefficient {f}%, which the health check prohibits. Run the same steps in a second, unrelated line and pair one chick from each',
    'pf_lineage_advice' => '💡 Inbreeding avoidance tip: Build 2 separate lineages (sire line and dam line) and join them only in the final pairing to avoid sibling/cousin mating.',

    // v7.2: Planned bird
    'bp_planned_bird' => 'Planned',

    // v7.3.8: Market availability
    'pf_avail_warning_difficult' => '⚠️ Difficult to obtain',
    'pf_avail_note_difficult' => 'The following colors are rare and may take time to acquire',
    'pf_avail_warning_normal' => '※ Moderately rare',
    'pf_avail_badge_difficult' => 'Hard to get',
    'pf_avail_badge_normal' => 'Uncommon',
    'pf_avail_warning_unknown' => 'Availability unknown',
    'pf_avail_note_unknown' => 'There is no information on how easy the following colors are to obtain (this does not mean that they are easy to get)',
    'pf_avail_badge_unknown' => 'Availability unknown',

    // v7.3.14: Phase Inference Display (i18n compliant)

];

// ============================================================
// ドイツ語 (German)
// ============================================================
$pf_de = [
    'pf_prev_gen_carrier' => 'Träger aus der vorherigen Generation',
    'pf_multi_carrier' => 'Vogel mit allen benötigten Mutationen',
    'pf_multi_carrier_or_expressing' => 'Vogel mit allen benötigten Mutationen (auch sichtbar)',
    'pf_warning_dd_pairing' => '⚠️ Zwei doppelfaktorige Dunkelfaktor-Vögel (DD) nicht miteinander verpaaren: Das Gefieder wird lockerer und liegt weniger glatt an (es geht um die Federqualität, nicht um Letalität oder schwache Junge). DD aus zwei Einfaktorigen züchten; einen DD-Vogel mit einem Vogel ohne Dunkelfaktor verpaaren.',
    // Schritttitel
    'pf_wild_type' => 'Wildtyp',
    'pf_wild_type_result' => 'Grundfarbe benötigt keine zusätzlichen Faktoren',
    'pf_introduce_slr' => '{locus_name}-Faktor einführen',
    'pf_introduce_ar' => '{locus_name}-Faktor einführen (Generation {gen})',
    'pf_introduce_dominant' => '{locus_name}-Faktor einführen',

    // Elternbeschreibungen
    'pf_expressed_female' => 'Exprimierendes Weibchen',

    // Ergebnisbeschreibungen
    'pf_slr_result' => 'Männchen: 100% Spalt, Weibchen: 0% exprimierend',
    'pf_ar_result' => '100% Spalt → Geschwisterpaarung für 25% Expression',
    'pf_dominant_result' => '{pct}% der Nachkommen tragen {locus_name}',

    // Warnungen
    'pf_warning_ino' => '⚠️ INO-/Pallid-Vögel höchstens {GEN_INO} Generationen hintereinander miteinander verpaaren, auch wenn sie nicht verwandt sind (vorsorgliche Grenze)',
    'pf_warning_fallow' => '⚠️ Fallow: Gesundheitsrisiken beachten',
    'pf_warning_complex' => '⚠️ Komplexes Merkmal (Stufe {tier}): Mehrere Generationen erforderlich',

    // Fehler
    'pf_unsupported_target' => 'Nicht unterstütztes Zielmerkmal: {target}',

    // Sonstiges
    'pf_estimated_gen' => 'Geschätzte Generationen',

    // BreedingPlanner
    'bp_production_plan' => 'Produktionsplan',
    'bp_probability' => 'Wahrscheinlichkeit',
    'bp_f_value' => 'F-Wert',
    'bp_estimated' => 'Gesch.',
    'bp_optimal_pair' => 'Optimales Paar',
    'bp_possible' => 'Möglich',
    'bp_ethics_standard' => '⚠️ Warnung',
    'bp_ethics_description' => 'Der Plan enthält ein Paar, das gegen die Ethikgrenze verstößt (Inzuchtkoeffizient ab {F_LIMIT} % ist nicht erlaubt). Nahe Verwandte können mehr schwache oder nicht lebensfähige Jungvögel haben (Inzuchtdepression)',

    // v7.1: Mehrgenerationenplanung
    'bp_gene_analysis' => 'Genanalyse',
    'bp_generations_needed' => 'Benötigte Generationen',
    'bp_missing_genes' => 'Fehlende Gene',
    'bp_gene_absent' => 'fehlt (Einführung erforderlich)',
    'bp_gene_unknown' => 'nicht bekannt — bei einigen Vögeln ist dieser Genort als unbekannt eingetragen (durch Testverpaarung oder Aufzeichnungen klären)',
    'bp_unknown_assumed_wild' => '{loci}: Genotyp unbekannt — diese Wahrscheinlichkeit nimmt den Wildtyp an',
    'bp_in_stock_needs_gen' => 'im Bestand, aber kein aktuelles Paar kann es hervorbringen (Zwischengeneration nötig)',
    'bp_raise_carriers' => 'Nachkommen behalten, die {gene} tragen',
    'bp_one_gen_possible' => 'Kann in 1 Generation produziert werden!',
    'bp_final_generation' => 'Letzte Generation (Ziel)',
    'bp_generation_n' => 'Generation {n}',
    'bp_goal' => 'Ziel',
    'bp_need_new_bird' => 'Vogel mit diesem Gen benötigt',
    'bp_introduce_gene' => '{gene}-Gen einführen',
    'bp_breeding_plan' => 'Zuchtplan',
    'bp_open_in_familymap' => 'In Familien-Analyse öffnen',

    // v7.1.1: Kombinationsanalyse
    'bp_combination_needed' => 'Genkombination erforderlich',

    // v7.3.15: Inzuchtvermeidung
    'bp_same_parents_warning' => 'Alle Paarungen verwenden dieselben Eltern. Die letzte Generation entsteht aus einer Vollgeschwisterverpaarung (F={f}%). Neue Blutlinien müssen eingeführt werden.',
    'bp_half_sibling_warning' => 'Die letzte Generation entsteht aus einer Halbgeschwisterverpaarung (F={f}%). Erwägen Sie die Einführung neuer Blutlinien.',
    'bp_cousin_warning' => 'Die letzte Generation entsteht aus einer Verpaarung verwandter Vögel (F={f}%). Erwägen Sie die Einführung neuer Blutlinien.',

    // v7.2: Zucht-Szenario
    'pf_breeding_scenario' => 'Zuchtszenario',
    'pf_required_genes' => 'Benötigte Gene',
    'pf_phase_label' => 'Phase {n}',
    'pf_summary' => 'Zusammenfassung',
    'pf_any_male' => 'Beliebiges Männchen',
    'pf_any_female' => 'Beliebiges Weibchen',
    'pf_expressing' => 'Exprimierendes Tier',
    'pf_expressing_female' => 'Exprimierendes Weibchen',
    'pf_wildtype' => 'Wildtyp',
    'pf_sf_individual' => 'SF-Tier',
    'pf_caution_lookalike' => '{bird}: In der Grünreihe sieht diese Farbe mit Dunkel und Violett {value} praktisch genauso aus wie mit {to}. Die Prozentangabe gilt für einen Vogel mit {value} (bekannt durch die Eltern oder eine Testverpaarung). Bei einem Vogel mit {to} ist das Ergebnis anders.',
    'pf_split_male' => 'Spalt-Männchen',
    'pf_split_from_g1' => 'Spalt aus G1',
    'pf_split_male_from_g1' => 'Spalt-Männchen aus G1',
    'pf_all_required_genes' => 'Trägt alle benötigten Gene',
    'pf_scenario_wildtype' => 'Wildtyp-Zucht',
    'pf_scenario_wildtype_desc' => 'Keine zusätzlichen Gene erforderlich',
    'pf_scenario_green_result' => '100% Grün',
    'pf_scenario_wildtype_summary' => 'Grün × Grün ergibt 100% grüne Nachkommen',
    'pf_scenario_slr_phase1' => 'Spalt-{locus}-Männchen erzeugen',
    'pf_scenario_slr_phase2' => '{locus}-Exprimierende erzeugen',
    'pf_scenario_slr_result1' => 'Männliche Nachkommen: 100% Spalt-{locus}',
    'pf_scenario_slr_result2' => '50% der Weibchen exprimieren, 50% der Männchen sind Spalt',
    'pf_scenario_slr_summary' => 'Ziel in 2 Generationen erreichbar. Mit exprimierendem Weibchen beginnen, Spalt-Männchen erzeugen, dann die Spalt-Männchen verpaaren, um exprimierende Nachkommen zu erhalten.',
    'pf_scenario_dom_phase1' => '{locus}-DF-Tier erzeugen',
    'pf_scenario_dom_result1' => '25% DF (homozygot), 50% SF (heterozygot)',
    'pf_scenario_dom_summary' => 'SF×SF ergibt 25 % DF-Nachkommen – das ist das Ziel.',
    'pf_scenario_simple' => 'Direkte Kreuzung',
    'pf_scenario_simple_result' => '{prob}% Chance auf Ziel',
    'pf_scenario_simple_summary' => 'Ziel in 1 Generation erreichbar.',
    'pf_scenario_ar_phase1' => '{locus}-Spalt erzeugen',
    'pf_scenario_ar_phase2' => '{locus} homozygot fixieren',
    'pf_scenario_ar_result1' => 'Nachkommen: 100% Spalt-{locus}',
    'pf_scenario_ar_result2' => '25% Chance auf Ziel (homozygot)',
    'pf_scenario_ar_summary' => 'Erst Exprimierend × Wildtyp für Spalt, dann Spalt × Spalt für 25% Ziel.',
    'pf_phase_final_desc' => 'Tiere mit allen benötigten Genen kreuzen, um das Ziel zu erzeugen',
    // v7.3.9: Realistische Marktszenarien (Start mit exprimierenden Tieren)
    'pf_phase_n_combine_direct' => 'Phase {n}: Exprimierende Tiere kreuzen',
    'pf_phase_n_add_gene' => 'Phase {n}: {gene} hinzufügen',
    'pf_phase_n_final' => 'Phase {n}: Zielerzeugung',
    'pf_acquire_and_cross_desc' => '{gene1}- und {gene2}-exprimierende Tiere beschaffen und kreuzen',
    'pf_cross_expressing' => 'Exprimierende Tiere kreuzen',
    'pf_expressing_trait' => '{gene} exprimierend',
    'pf_offspring_carry_both' => 'Ein Teil der Nachkommen erbt sowohl {gene1} als auch {gene2} (Anteil siehe Prüfung des Plans)',
    'pf_add_expressing_desc' => 'Vorgeneration mit {gene}-exprimierendem Tier kreuzen',
    'pf_some_carry_genes' => 'Einige Nachkommen tragen {genes}',
    'pf_add_gene_to_line' => '{gene} hinzufügen',
    'pf_carrying_genes' => 'Trägt {genes}',
    'pf_final_cross' => 'Finale Kreuzung',
    'pf_final_result' => 'Zielphänotyp erscheint (Wahrscheinlichkeit hängt von der Anzahl der Gene ab)',
    'pf_final_note' => 'Rezessive Mutationen zeigen sich, wenn beide Eltern sie vererben. Geschlechtsgebunden rezessive zeigen sich bei Hennen mit einer Kopie vom Vater. Dominante zeigen sich mit einer Kopie von einem Elternteil',
    'pf_scenario_multi_summary' => '{target} benötigt ca. {gens} Generationen. Benötigte Gene: {genes}',
    'pf_caution_two_alleles' => 'Das Ziel braucht je ein {a} und ein {b}. Junge der vorigen Generation tragen nur eines davon und sehen gleich aus; zwei Träger desselben Allels ergeben das Ziel nie. Bauen Sie eine Linie aus {color_a} und eine aus {color_b} auf und verbinden Sie sie hier',
    'pf_caution_alike' => 'Unter gleich aussehenden Jungen haben nur {shares} diesen Genotyp. Am Aussehen sind sie nicht zu erkennen: vor dem Einsatz durch eine Testverpaarung prüfen',
    'pf_note_early' => 'Schon dieses Paar bringt die Zielfarbe bei {p}% der Jungen. Erscheint sie, entfallen die übrigen Schritte',
    'pf_caution_siblings' => 'Mit nur einer Linie wären das Geschwister: Inzuchtkoeffizient {f}%, laut Gesundheitsprüfung verboten. Führen Sie dieselben Schritte in einer zweiten, nicht verwandten Linie durch und verpaaren Sie je ein Junges',
    'pf_lineage_advice' => '💡 Inzuchtvermeidung: Bauen Sie 2 getrennte Linien (Vater- und Mutterlinie) auf und führen Sie sie erst bei der letzten Verpaarung zusammen, um Geschwister-/Cousinenpaarung zu vermeiden.',
    'bp_planned_bird' => 'Geplant',

    // v7.3.10: Marktverfügbarkeit
    'pf_avail_warning_difficult' => '⚠️ Schwer zu beschaffen',
    'pf_avail_note_difficult' => 'Die folgenden Farben sind selten und können Zeit zum Erwerben benötigen',
    'pf_avail_warning_normal' => '※ Mäßig selten',
    'pf_avail_badge_difficult' => 'Schwer erhältlich',
    'pf_avail_badge_normal' => 'Eher selten',
    'pf_avail_warning_unknown' => 'Verfügbarkeit unbekannt',
    'pf_avail_note_unknown' => 'Für diese Farben liegen keine Angaben zur Verfügbarkeit vor (das heißt nicht, dass sie leicht erhältlich sind)',
    'pf_avail_badge_unknown' => 'Verfügbarkeit unbekannt',

    // v7.3.14: Phase Inference Display (i18n compliant)

    'bp_select_target' => 'Bitte ein Zielmerkmal auswählen',
    'bp_unsupported_target' => 'Nicht unterstütztes Zielmerkmal',
    'bp_no_birds' => 'Keine Vögel registriert',
    'bp_register_hint' => 'Registrieren Sie zuerst Vögel im Tab „Vogelverwaltung“',
    'bp_need_both_sex' => 'Es werden sowohl Männchen als auch Weibchen benötigt',
    'bp_current_count' => 'Aktuell: {m} Männchen, {f} Weibchen',
    'bp_no_ethical_pairs' => 'Kein Paar erfüllt die ethischen Standards',
    'bp_goal_produce' => '{name} erzeugen',
];

// ============================================================
// フランス語 (French)
// ============================================================
$pf_fr = [
    'pf_prev_gen_carrier' => 'Porteur de la génération précédente',
    'pf_multi_carrier' => 'Oiseau portant toutes les mutations requises',
    'pf_multi_carrier_or_expressing' => 'Oiseau portant toutes les mutations requises (exprimées ou non)',
    'pf_warning_dd_pairing' => '⚠️ Évitez d\'accoupler deux oiseaux à double facteur foncé (DD) : le plumage devient plus lâche et moins lisse (il s\'agit de la qualité des plumes, pas de létalité ni de jeunes faibles). Pour obtenir des DD, accouplez deux simples facteurs ; accouplez un DD avec un oiseau sans facteur foncé.',
    // Titres des étapes
    'pf_wild_type' => 'Type Sauvage',
    'pf_wild_type_result' => 'La couleur de base ne nécessite pas de facteurs supplémentaires',
    'pf_introduce_slr' => 'Introduire le facteur {locus_name}',
    'pf_introduce_ar' => 'Introduire le facteur {locus_name} (Gén {gen})',
    'pf_introduce_dominant' => 'Introduire le facteur {locus_name}',

    // Descriptions des parents
    'pf_expressed_female' => 'Femelle exprimant',

    // Descriptions des résultats
    'pf_slr_result' => 'Mâles: 100% porteurs, Femelles: 0% exprimant',
    'pf_ar_result' => '100% porteurs → croisement fratrie pour 25% expression',
    'pf_dominant_result' => '{pct}% des descendants portent {locus_name}',

    // Avertissements
    'pf_warning_ino' => '⚠️ N\'accouplez pas des oiseaux INO/Pallid entre eux plus de {GEN_INO} générations de suite, même sans parenté (limite de précaution)',
    'pf_warning_fallow' => '⚠️ Fallow: Risques pour la santé à surveiller',
    'pf_warning_complex' => '⚠️ Trait complexe (Tier {tier}): Plusieurs générations nécessaires',

    // Erreurs
    'pf_unsupported_target' => 'Trait cible non supporté: {target}',

    // Autre
    'pf_estimated_gen' => 'Générations estimées',

    // BreedingPlanner
    'bp_production_plan' => 'Plan de Production',
    'bp_probability' => 'Probabilité',
    'bp_f_value' => 'Valeur F',
    'bp_estimated' => 'Est.',
    'bp_optimal_pair' => 'Paire optimale',
    'bp_possible' => 'Possible',
    'bp_ethics_standard' => '⚠️ Avertissement',
    'bp_ethics_description' => 'Ce plan contient un couple qui dépasse la limite éthique (coefficient de consanguinité de {F_LIMIT} % ou plus interdit). Des parents proches peuvent donner plus de jeunes faibles ou non viables (dépression de consanguinité)',

    // v7.1: Planification multi-génération
    'bp_gene_analysis' => 'Analyse Génétique',
    'bp_generations_needed' => 'Générations nécessaires',
    'bp_missing_genes' => 'Gènes manquants',
    'bp_gene_absent' => 'absent (introduction nécessaire)',
    'bp_gene_unknown' => 'inconnu — ce locus est noté « inconnu » chez certains oiseaux (à vérifier par un accouplement test ou les registres)',
    'bp_unknown_assumed_wild' => '{loci} : génotype inconnu — cette probabilité suppose le type sauvage',
    'bp_in_stock_needs_gen' => 'présent dans l\'élevage, mais aucun couple actuel ne peut le produire (une génération intermédiaire est nécessaire)',
    'bp_raise_carriers' => 'Garder les jeunes porteurs de {gene}',
    'bp_one_gen_possible' => 'Productible en 1 génération!',
    'bp_final_generation' => 'Génération Finale (Objectif)',
    'bp_generation_n' => 'Génération {n}',
    'bp_goal' => 'Objectif',
    'bp_need_new_bird' => 'Besoin d\'acquérir un oiseau avec ce gène',
    'bp_introduce_gene' => 'Introduire le gène {gene}',
    'bp_breeding_plan' => 'Plan d\'Élevage',
    'bp_open_in_familymap' => 'Ouvrir dans Analyse familiale',

    // v7.1.1: Analyse de combinaison
    'bp_combination_needed' => 'Combinaison génétique nécessaire',

    // v7.3.15: Évitement de la consanguinité
    'bp_same_parents_warning' => 'Tous les accouplements utilisent les mêmes parents. La dernière génération sera un accouplement entre pleins frères/sœurs (F={f}%). De nouvelles lignées doivent être introduites.',
    'bp_half_sibling_warning' => 'La dernière génération sera un accouplement entre demi-frères/sœurs (F={f}%). Envisagez d\'introduire de nouvelles lignées.',
    'bp_cousin_warning' => 'La dernière génération sera un accouplement entre oiseaux apparentés (F={f}%). Envisagez d\'introduire de nouvelles lignées.',

    // v7.2: Scénario d'élevage
    'pf_breeding_scenario' => 'Scénario d\'élevage',
    'pf_required_genes' => 'Gènes requis',
    'pf_phase_label' => 'Phase {n}',
    'pf_summary' => 'Résumé',
    'pf_any_male' => 'N\'importe quel mâle',
    'pf_any_female' => 'N\'importe quelle femelle',
    'pf_expressing' => 'Individu exprimant',
    'pf_expressing_female' => 'Femelle exprimant',
    'pf_wildtype' => 'Type sauvage',
    'pf_sf_individual' => 'Individu SF',
    'pf_caution_lookalike' => '{bird} : dans la série verte, cette couleur paraît pratiquement identique avec foncé et violet {value} et avec {to}. Le pourcentage vaut pour un oiseau {value} (connu par ses parents ou par un accouplement test). Avec un oiseau {to}, le résultat est différent.',
    'pf_split_male' => 'Mâle porteur',
    'pf_split_from_g1' => 'Porteur de G1',
    'pf_split_male_from_g1' => 'Mâle porteur de G1',
    'pf_all_required_genes' => 'Portant tous les gènes requis',
    'pf_scenario_wildtype' => 'Élevage type sauvage',
    'pf_scenario_wildtype_desc' => 'Aucun gène supplémentaire requis',
    'pf_scenario_green_result' => '100% Vert',
    'pf_scenario_wildtype_summary' => 'Vert × Vert donne 100% de descendants verts',
    'pf_scenario_slr_phase1' => 'Créer mâle porteur {locus}',
    'pf_scenario_slr_phase2' => 'Produire {locus} exprimant',
    'pf_scenario_slr_result1' => 'Mâles: 100% porteurs {locus}',
    'pf_scenario_slr_result2' => '50% des femelles expriment, 50% des mâles sont porteurs',
    'pf_scenario_slr_summary' => 'Objectif atteignable en 2 générations. Commencez par une femelle exprimant, créez des mâles porteurs, puis accouplez ces mâles porteurs pour obtenir des descendants exprimant.',
    'pf_scenario_dom_phase1' => 'Créer individu DF {locus}',
    'pf_scenario_dom_result1' => '25% DF (homozygote), 50% SF (hétérozygote)',
    'pf_scenario_dom_summary' => 'SF×SF donne 25 % de descendants DF : c’est l’objectif.',
    'pf_scenario_simple' => 'Croisement direct',
    'pf_scenario_simple_result' => '{prob}% de chance d\'obtenir l\'objectif',
    'pf_scenario_simple_summary' => 'Objectif atteignable en 1 génération.',
    'pf_scenario_ar_phase1' => 'Créer porteurs {locus}',
    'pf_scenario_ar_phase2' => 'Fixer {locus} en homozygote',
    'pf_scenario_ar_result1' => 'Descendants: 100% porteurs {locus}',
    'pf_scenario_ar_result2' => '25% de chance d\'obtenir l\'objectif (homozygote)',
    'pf_scenario_ar_summary' => 'D\'abord exprimant × sauvage pour porteurs, puis porteurs × porteurs pour 25% objectif.',
    'pf_phase_final_desc' => 'Croiser les individus portant tous les gènes requis pour produire l\'objectif',
    // v7.3.9: Scénarios de marché réalistes (commencer avec des individus exprimants)
    'pf_phase_n_combine_direct' => 'Phase {n}: Croiser des individus exprimants',
    'pf_phase_n_add_gene' => 'Phase {n}: Ajouter {gene}',
    'pf_phase_n_final' => 'Phase {n}: Production de l\'objectif',
    'pf_acquire_and_cross_desc' => 'Acquérir et croiser des individus exprimant {gene1} et {gene2}',
    'pf_cross_expressing' => 'Croiser des individus exprimants',
    'pf_expressing_trait' => '{gene} exprimant',
    'pf_offspring_carry_both' => 'Une partie des descendants hérite à la fois de {gene1} et de {gene2} (proportion : voir la vérification du plan)',
    'pf_add_expressing_desc' => 'Croiser la génération précédente avec un individu exprimant {gene}',
    'pf_some_carry_genes' => 'Certains descendants portent {genes}',
    'pf_add_gene_to_line' => 'Ajouter {gene}',
    'pf_carrying_genes' => 'Porteur de {genes}',
    'pf_final_cross' => 'Croisement final',
    'pf_final_result' => 'Le phénotype cible apparaît (la probabilité dépend du nombre de gènes)',
    'pf_final_note' => 'Une mutation récessive apparaît si les deux parents la transmettent. Liée au sexe et récessive, elle apparaît chez la femelle avec une seule copie du père. Dominante, une copie d’un seul parent suffit',
    'pf_scenario_multi_summary' => '{target} nécessite environ {gens} générations. Gènes: {genes}',
    'pf_caution_two_alleles' => 'L’objectif demande un {a} et un {b}. Les jeunes de la génération précédente n’en portent qu’un et se ressemblent ; deux porteurs du même allèle ne donnent jamais l’objectif. Formez une lignée à partir de {color_a} et une autre à partir de {color_b}, puis réunissez-les ici',
    'pf_caution_alike' => 'Parmi les jeunes d’aspect identique, seuls {shares} ont ce génotype. L’aspect ne permet pas de les choisir : confirmez par un accouplement test avant de les utiliser',
    'pf_note_early' => 'Ce couple donne déjà la couleur visée chez {p}% des jeunes. Si elle apparaît, les étapes restantes sont inutiles',
    'pf_caution_siblings' => 'Avec une seule lignée, ce couple serait frère et sœur : consanguinité de {f}%, interdite par l’évaluation de santé. Suivez les mêmes étapes dans une seconde lignée non apparentée et accouplez un jeune de chacune',
    'pf_lineage_advice' => '💡 Évitement de la consanguinité : créez 2 lignées séparées (paternelle et maternelle) et ne les réunissez qu\'au dernier accouplement pour éviter l\'accouplement entre frères/sœurs/cousins.',
    'bp_planned_bird' => 'Planifié',

    // v7.3.10: Disponibilité sur le marché
    'pf_avail_warning_difficult' => '⚠️ Difficile à obtenir',
    'pf_avail_note_difficult' => 'Les couleurs suivantes sont rares et peuvent nécessiter du temps pour les acquérir',
    'pf_avail_warning_normal' => '※ Modérément rare',
    'pf_avail_badge_difficult' => 'Difficile à obtenir',
    'pf_avail_badge_normal' => 'Peu courant',
    'pf_avail_warning_unknown' => 'Disponibilité inconnue',
    'pf_avail_note_unknown' => 'Aucune information sur la disponibilité de ces couleurs (cela ne signifie pas qu’elles sont faciles à obtenir)',
    'pf_avail_badge_unknown' => 'Disponibilité inconnue',

    // v7.3.14: Phase Inference Display (i18n compliant)

    'bp_select_target' => 'Veuillez sélectionner un trait cible',
    'bp_unsupported_target' => 'Trait cible non supporté',
    'bp_no_birds' => 'Aucun oiseau enregistré',
    'bp_register_hint' => 'Enregistrez d\'abord des oiseaux dans l\'onglet « Gestion oiseaux »',
    'bp_need_both_sex' => 'Il faut à la fois des mâles et des femelles',
    'bp_current_count' => 'Actuellement : {m} mâles, {f} femelles',
    'bp_no_ethical_pairs' => 'Aucune paire ne respecte les normes éthiques',
    'bp_goal_produce' => 'Produire {name}',
];

// ============================================================
// イタリア語 (Italian)
// ============================================================
$pf_it = [
    'pf_prev_gen_carrier' => 'Portatore della generazione precedente',
    'pf_multi_carrier' => 'Uccello con tutte le mutazioni richieste',
    'pf_multi_carrier_or_expressing' => 'Uccello con tutte le mutazioni richieste (anche visibili)',
    'pf_warning_dd_pairing' => '⚠️ Evitare di accoppiare due soggetti a doppio fattore scuro (DD): il piumaggio diventa più lasso e meno aderente (riguarda la qualità delle penne, non letalità né piccoli deboli). Per ottenere DD accoppiare due singoli fattori; accoppiare un DD con un soggetto senza fattore scuro.',
    // Titoli dei passaggi
    'pf_wild_type' => 'Tipo Selvatico',
    'pf_wild_type_result' => 'Il colore base non richiede fattori aggiuntivi',
    'pf_introduce_slr' => 'Introdurre fattore {locus_name}',
    'pf_introduce_ar' => 'Introdurre fattore {locus_name} (Gen {gen})',
    'pf_introduce_dominant' => 'Introdurre fattore {locus_name}',

    // Descrizioni dei genitori
    'pf_expressed_female' => 'Femmina esprimente',

    // Descrizioni dei risultati
    'pf_slr_result' => 'Maschi: 100% portatori, Femmine: 0% esprimenti',
    'pf_ar_result' => '100% portatori → incrocio fratelli per 25% espressione',
    'pf_dominant_result' => '{pct}% dei discendenti portano {locus_name}',

    // Avvertenze
    'pf_warning_ino' => '⚠️ Non accoppiare tra loro uccelli INO/Pallid per più di {GEN_INO} generazioni di seguito, anche se non imparentati (limite prudenziale)',
    'pf_warning_fallow' => '⚠️ Fallow: Rischi per la salute da monitorare',
    'pf_warning_complex' => '⚠️ Tratto complesso (Tier {tier}): Richiede più generazioni',

    // Errori
    'pf_unsupported_target' => 'Tratto obiettivo non supportato: {target}',

    // Altro
    'pf_estimated_gen' => 'Generazioni stimate',

    // BreedingPlanner
    'bp_production_plan' => 'Piano di Produzione',
    'bp_probability' => 'Probabilità',
    'bp_f_value' => 'Valore F',
    'bp_estimated' => 'Stim.',
    'bp_optimal_pair' => 'Coppia ottimale',
    'bp_possible' => 'Possibile',
    'bp_ethics_standard' => '⚠️ Avvertimento',
    'bp_ethics_description' => 'Il piano contiene una coppia che supera il limite etico (coefficiente di consanguineità pari o superiore a {F_LIMIT}% vietato). Parenti stretti possono dare più piccoli deboli o non vitali (depressione da consanguineità)',

    // v7.1: Pianificazione multi-generazione
    'bp_gene_analysis' => 'Analisi Genetica',
    'bp_generations_needed' => 'Generazioni necessarie',
    'bp_missing_genes' => 'Geni mancanti',
    'bp_gene_absent' => 'assente (introduzione necessaria)',
    'bp_gene_unknown' => 'non noto — in alcuni soggetti questo locus è registrato come sconosciuto (verificare con un accoppiamento di prova o con i registri)',
    'bp_unknown_assumed_wild' => '{loci}: genotipo sconosciuto — questa probabilità presuppone il tipo selvatico',
    'bp_in_stock_needs_gen' => 'presente nell\'allevamento, ma nessuna coppia attuale può produrlo (serve una generazione intermedia)',
    'bp_raise_carriers' => 'Tenere i piccoli portatori di {gene}',
    'bp_one_gen_possible' => 'Producibile in 1 generazione!',
    'bp_final_generation' => 'Generazione Finale (Obiettivo)',
    'bp_generation_n' => 'Generazione {n}',
    'bp_goal' => 'Obiettivo',
    'bp_need_new_bird' => 'Necessario acquisire uccello con questo gene',
    'bp_introduce_gene' => 'Introdurre gene {gene}',
    'bp_breeding_plan' => 'Piano di Allevamento',
    'bp_open_in_familymap' => 'Apri in Analisi familiare',

    // v7.1.1: Analisi combinazione
    'bp_combination_needed' => 'Combinazione genetica necessaria',

    // v7.3.15: Evitare la consanguineità
    'bp_same_parents_warning' => 'Tutti gli accoppiamenti usano gli stessi genitori. L\'ultima generazione sarà un accoppiamento tra fratelli pieni (F={f}%). Devono essere introdotte nuove linee di sangue.',
    'bp_half_sibling_warning' => 'L\'ultima generazione sarà un accoppiamento tra mezzi fratelli (F={f}%). Considerare l\'introduzione di nuove linee di sangue.',
    'bp_cousin_warning' => 'L\'ultima generazione sarà un accoppiamento tra soggetti imparentati (F={f}%). Considerare l\'introduzione di nuove linee di sangue.',

    // v7.2: Scenario di allevamento
    'pf_breeding_scenario' => 'Scenario di allevamento',
    'pf_required_genes' => 'Geni richiesti',
    'pf_phase_label' => 'Fase {n}',
    'pf_summary' => 'Riepilogo',
    'pf_any_male' => 'Qualsiasi maschio',
    'pf_any_female' => 'Qualsiasi femmina',
    'pf_expressing' => 'Individuo esprimente',
    'pf_expressing_female' => 'Femmina esprimente',
    'pf_wildtype' => 'Tipo selvatico',
    'pf_sf_individual' => 'Individuo SF',
    'pf_caution_lookalike' => '{bird}: nella serie verde questo colore appare praticamente uguale con scuro e viola {value} e con {to}. La percentuale vale per un soggetto {value} (noto dai genitori o da un accoppiamento di prova). Con un soggetto {to} il risultato è diverso.',
    'pf_split_male' => 'Maschio portatore',
    'pf_split_from_g1' => 'Portatore da G1',
    'pf_split_male_from_g1' => 'Maschio portatore da G1',
    'pf_all_required_genes' => 'Portando tutti i geni richiesti',
    'pf_scenario_wildtype' => 'Allevamento tipo selvatico',
    'pf_scenario_wildtype_desc' => 'Nessun gene aggiuntivo richiesto',
    'pf_scenario_green_result' => '100% Verde',
    'pf_scenario_wildtype_summary' => 'Verde × Verde dà 100% discendenti verdi',
    'pf_scenario_slr_phase1' => 'Creare maschio portatore {locus}',
    'pf_scenario_slr_phase2' => 'Produrre {locus} esprimente',
    'pf_scenario_slr_result1' => 'Maschi: 100% portatori {locus}',
    'pf_scenario_slr_result2' => '50% delle femmine esprime, 50% dei maschi sono portatori',
    'pf_scenario_slr_summary' => 'Obiettivo raggiungibile in 2 generazioni. Iniziare con una femmina esprimente, creare maschi portatori, poi accoppiare i maschi portatori per ottenere discendenti esprimenti.',
    'pf_scenario_dom_phase1' => 'Creare individuo DF {locus}',
    'pf_scenario_dom_result1' => '25% DF (omozigote), 50% SF (eterozigote)',
    'pf_scenario_dom_summary' => 'L’accoppiamento SF×SF dà il 25% di discendenti DF, cioè l’obiettivo.',
    'pf_scenario_simple' => 'Incrocio diretto',
    'pf_scenario_simple_result' => '{prob}% di possibilità di ottenere l\'obiettivo',
    'pf_scenario_simple_summary' => 'Obiettivo raggiungibile in 1 generazione.',
    'pf_scenario_ar_phase1' => 'Creare portatori {locus}',
    'pf_scenario_ar_phase2' => 'Fissare {locus} in omozigote',
    'pf_scenario_ar_result1' => 'Discendenti: 100% portatori {locus}',
    'pf_scenario_ar_result2' => '25% di possibilità di ottenere l\'obiettivo (omozigote)',
    'pf_scenario_ar_summary' => 'Prima esprimente × selvatico per portatori, poi portatori × portatori per 25% obiettivo.',
    'pf_phase_final_desc' => 'Incrociare individui con tutti i geni richiesti per produrre l\'obiettivo',
    // v7.3.9: Scenari di mercato realistici (iniziare con individui esprimenti)
    'pf_phase_n_combine_direct' => 'Fase {n}: Incrociare individui esprimenti',
    'pf_phase_n_add_gene' => 'Fase {n}: Aggiungere {gene}',
    'pf_phase_n_final' => 'Fase {n}: Produzione dell\'obiettivo',
    'pf_acquire_and_cross_desc' => 'Acquisire e incrociare individui che esprimono {gene1} e {gene2}',
    'pf_cross_expressing' => 'Incrociare individui esprimenti',
    'pf_expressing_trait' => '{gene} esprimente',
    'pf_offspring_carry_both' => 'Una parte dei discendenti eredita sia {gene1} sia {gene2} (per la quota vedere la verifica del piano)',
    'pf_add_expressing_desc' => 'Incrociare la generazione precedente con un individuo che esprime {gene}',
    'pf_some_carry_genes' => 'Alcuni discendenti portano {genes}',
    'pf_add_gene_to_line' => 'Aggiungere {gene}',
    'pf_carrying_genes' => 'Portatore di {genes}',
    'pf_final_cross' => 'Incrocio finale',
    'pf_final_result' => 'Appare il fenotipo obiettivo (la probabilità dipende dal numero di geni)',
    'pf_final_note' => 'Una mutazione recessiva appare se la trasmettono entrambi i genitori. Se è legata al sesso, nella femmina basta una copia dal padre. Se è dominante, basta una copia da un genitore',
    'pf_scenario_multi_summary' => '{target} richiede circa {gens} generazioni. Geni: {genes}',
    'pf_caution_two_alleles' => 'L’obiettivo richiede un {a} e un {b}. I piccoli della generazione precedente ne portano solo uno e sono uguali alla vista; due portatori dello stesso allele non danno mai l’obiettivo. Crea una linea da {color_a} e una da {color_b} e uniscile qui',
    'pf_caution_alike' => 'Tra i piccoli dall’aspetto identico, solo {shares} hanno questo genotipo. L’aspetto non basta per sceglierli: verificateli con un accoppiamento di prova prima di usarli',
    'pf_note_early' => 'Già questa coppia dà il colore desiderato nel {p}% dei piccoli. Se compare, i passaggi restanti non servono',
    'pf_caution_siblings' => 'Con una sola linea questa coppia sarebbe di fratelli: consanguineità {f}%, vietata dalla valutazione sanitaria. Ripeti i passi in una seconda linea non imparentata e accoppia un piccolo per linea',
    'pf_lineage_advice' => '💡 Evitare la consanguineità: crea 2 linee separate (paterna e materna) e uniscile solo nell\'ultimo accoppiamento per evitare accoppiamenti tra fratelli/cugini.',
    'bp_planned_bird' => 'Pianificato',

    // v7.3.10: Disponibilità sul mercato
    'pf_avail_warning_difficult' => '⚠️ Difficile da ottenere',
    'pf_avail_note_difficult' => 'I seguenti colori sono rari e potrebbero richiedere tempo per l\'acquisizione',
    'pf_avail_warning_normal' => '※ Moderatamente raro',
    'pf_avail_badge_difficult' => 'Difficile da reperire',
    'pf_avail_badge_normal' => 'Non comune',
    'pf_avail_warning_unknown' => 'Disponibilità sconosciuta',
    'pf_avail_note_unknown' => 'Non ci sono informazioni sulla disponibilità di questi colori (non significa che siano facili da trovare)',
    'pf_avail_badge_unknown' => 'Disponibilità sconosciuta',

    // v7.3.14: Phase Inference Display (i18n compliant)

    'bp_select_target' => 'Seleziona un tratto obiettivo',
    'bp_unsupported_target' => 'Tratto obiettivo non supportato',
    'bp_no_birds' => 'Nessun uccello registrato',
    'bp_register_hint' => 'Registra prima gli uccelli nella scheda «Gestione uccelli»',
    'bp_need_both_sex' => 'Servono sia maschi sia femmine',
    'bp_current_count' => 'Attuale: {m} maschi, {f} femmine',
    'bp_no_ethical_pairs' => 'Nessuna coppia soddisfa gli standard etici',
    'bp_goal_produce' => 'Produrre {name}',
];

// ============================================================
// スペイン語 (Spanish)
// ============================================================
$pf_es = [
    'pf_prev_gen_carrier' => 'Portador de la generación anterior',
    'pf_multi_carrier' => 'Ave con todas las mutaciones requeridas',
    'pf_multi_carrier_or_expressing' => 'Ave con todas las mutaciones requeridas (también visibles)',
    'pf_warning_dd_pairing' => '⚠️ Evite emparejar dos aves de doble factor oscuro (DD): el plumaje queda más suelto y menos liso (se trata de la calidad de la pluma, no de letalidad ni de crías débiles). Para obtener DD empareje dos de un factor; empareje un DD con un ave sin factor oscuro.',
    // Títulos de pasos
    'pf_wild_type' => 'Tipo Salvaje',
    'pf_wild_type_result' => 'El color base no requiere factores adicionales',
    'pf_introduce_slr' => 'Introducir factor {locus_name}',
    'pf_introduce_ar' => 'Introducir factor {locus_name} (Gen {gen})',
    'pf_introduce_dominant' => 'Introducir factor {locus_name}',

    // Descripciones de padres
    'pf_expressed_female' => 'Hembra que expresa',

    // Descripciones de resultados
    'pf_slr_result' => 'Machos: 100% portadores, Hembras: 0% lo expresan',
    'pf_ar_result' => '100% portadores → cruce hermanos para 25% expresión',
    'pf_dominant_result' => '{pct}% de descendientes portan {locus_name}',

    // Advertencias
    'pf_warning_ino' => '⚠️ No cruce aves INO/Pallid entre sí más de {GEN_INO} generaciones seguidas, aunque no sean parientes (límite de precaución)',
    'pf_warning_fallow' => '⚠️ Fallow: Riesgos de salud a vigilar',
    'pf_warning_complex' => '⚠️ Rasgo complejo (Tier {tier}): Requiere múltiples generaciones',

    // Errores
    'pf_unsupported_target' => 'Rasgo objetivo no soportado: {target}',

    // Otro
    'pf_estimated_gen' => 'Generaciones estimadas',

    // BreedingPlanner
    'bp_production_plan' => 'Plan de Producción',
    'bp_probability' => 'Probabilidad',
    'bp_f_value' => 'Valor F',
    'bp_estimated' => 'Est.',
    'bp_optimal_pair' => 'Pareja óptima',
    'bp_possible' => 'Posible',
    'bp_ethics_standard' => '⚠️ Advertencia',
    'bp_ethics_description' => 'El plan contiene una pareja que incumple el límite ético (no se permite un coeficiente de consanguinidad de {F_LIMIT} % o más). Los parientes cercanos pueden dar más crías débiles o no viables (depresión por consanguinidad)',

    // v7.1: Planificación multi-generación
    'bp_gene_analysis' => 'Análisis Genético',
    'bp_generations_needed' => 'Generaciones necesarias',
    'bp_missing_genes' => 'Genes faltantes',
    'bp_gene_absent' => 'ausente (introducción necesaria)',
    'bp_gene_unknown' => 'no se sabe — en algunas aves este locus está registrado como desconocido (comprobar con un cruce de prueba o con los registros)',
    'bp_unknown_assumed_wild' => '{loci}: genotipo desconocido — esta probabilidad supone el tipo silvestre',
    'bp_in_stock_needs_gen' => 'presente en el plantel, pero ninguna pareja actual puede producirlo (hace falta una generación intermedia)',
    'bp_raise_carriers' => 'Conservar las crías portadoras de {gene}',
    'bp_one_gen_possible' => '¡Producible en 1 generación!',
    'bp_final_generation' => 'Generación Final (Objetivo)',
    'bp_generation_n' => 'Generación {n}',
    'bp_goal' => 'Objetivo',
    'bp_need_new_bird' => 'Necesario adquirir ave con este gen',
    'bp_introduce_gene' => 'Introducir gen {gene}',
    'bp_breeding_plan' => 'Plan de Cría',
    'bp_open_in_familymap' => 'Abrir en Análisis familiar',

    // v7.1.1: Análisis de combinación
    'bp_combination_needed' => 'Combinación genética necesaria',

    // v7.3.15: Evitar consanguinidad
    'bp_same_parents_warning' => 'Todos los apareamientos usan los mismos padres. La última generación será un apareamiento entre hermanos completos (F={f}%). Se deben introducir nuevas líneas de sangre.',
    'bp_half_sibling_warning' => 'La última generación será un apareamiento entre medios hermanos (F={f}%). Considere introducir nuevas líneas de sangre.',
    'bp_cousin_warning' => 'La última generación será un apareamiento entre aves emparentadas (F={f}%). Considere introducir nuevas líneas de sangre.',

    // v7.2: Escenario de cría
    'pf_breeding_scenario' => 'Escenario de cría',
    'pf_required_genes' => 'Genes requeridos',
    'pf_phase_label' => 'Fase {n}',
    'pf_summary' => 'Resumen',
    'pf_any_male' => 'Cualquier macho',
    'pf_any_female' => 'Cualquier hembra',
    'pf_expressing' => 'Individuo que expresa',
    'pf_expressing_female' => 'Hembra que expresa',
    'pf_wildtype' => 'Tipo salvaje',
    'pf_sf_individual' => 'Individuo SF',
    'pf_caution_lookalike' => '{bird}: en la serie verde este color se ve prácticamente igual con oscuro y violeta {value} que con {to}. El porcentaje vale para un ave {value} (conocida por sus padres o por un cruce de prueba). Con un ave {to} el resultado es distinto.',
    'pf_split_male' => 'Macho portador',
    'pf_split_from_g1' => 'Portador de G1',
    'pf_split_male_from_g1' => 'Macho portador de G1',
    'pf_all_required_genes' => 'Portando todos los genes requeridos',
    'pf_scenario_wildtype' => 'Cría tipo salvaje',
    'pf_scenario_wildtype_desc' => 'No se requieren genes adicionales',
    'pf_scenario_green_result' => '100% Verde',
    'pf_scenario_wildtype_summary' => 'Verde × Verde da 100% descendientes verdes',
    'pf_scenario_slr_phase1' => 'Crear macho portador {locus}',
    'pf_scenario_slr_phase2' => 'Producir individuos que expresan {locus}',
    'pf_scenario_slr_result1' => 'Machos: 100% portadores {locus}',
    'pf_scenario_slr_result2' => '50% de las hembras expresan, 50% de los machos son portadores',
    'pf_scenario_slr_summary' => 'Objetivo alcanzable en 2 generaciones. Empiece con una hembra que expresa, cree machos portadores y luego críe con los machos portadores para obtener descendientes que expresan.',
    'pf_scenario_dom_phase1' => 'Crear individuo DF {locus}',
    'pf_scenario_dom_result1' => '25% DF (homocigoto), 50% SF (heterocigoto)',
    'pf_scenario_dom_summary' => 'Cruzar SF×SF da un 25 % de descendientes DF, que son el objetivo.',
    'pf_scenario_simple' => 'Cruce directo',
    'pf_scenario_simple_result' => '{prob}% de probabilidad de obtener el objetivo',
    'pf_scenario_simple_summary' => 'Objetivo alcanzable en 1 generación.',
    'pf_scenario_ar_phase1' => 'Crear portadores {locus}',
    'pf_scenario_ar_phase2' => 'Fijar {locus} en homocigoto',
    'pf_scenario_ar_result1' => 'Descendientes: 100% portadores {locus}',
    'pf_scenario_ar_result2' => '25% de probabilidad de obtener el objetivo (homocigoto)',
    'pf_scenario_ar_summary' => 'Primero cruce un ave que expresa × tipo salvaje para crear portadores; luego cruce portadores entre sí para un 25% de probabilidad del objetivo.',
    'pf_phase_final_desc' => 'Cruzar individuos con todos los genes requeridos para producir el objetivo',
    // v7.3.9: Escenarios de mercado realistas (comenzar con individuos expresando)
    'pf_phase_n_combine_direct' => 'Fase {n}: Cruzar aves que expresan',
    'pf_phase_n_add_gene' => 'Fase {n}: Agregar {gene}',
    'pf_phase_n_final' => 'Fase {n}: Producción del objetivo',
    'pf_acquire_and_cross_desc' => 'Adquirir y cruzar individuos que expresan {gene1} y {gene2}',
    'pf_cross_expressing' => 'Cruzar aves que expresan',
    'pf_expressing_trait' => 'Expresa {gene}',
    'pf_offspring_carry_both' => 'Parte de los descendientes hereda {gene1} y {gene2} (proporción: ver la comprobación del plan)',
    'pf_add_expressing_desc' => 'Cruzar la generación anterior con un individuo que expresa {gene}',
    'pf_some_carry_genes' => 'Algunos descendientes portan {genes}',
    'pf_add_gene_to_line' => 'Agregar {gene}',
    'pf_carrying_genes' => 'Portador de {genes}',
    'pf_final_cross' => 'Cruce final',
    'pf_final_result' => 'Aparece el fenotipo objetivo (la probabilidad depende del número de genes)',
    'pf_final_note' => 'Una mutación recesiva aparece si la transmiten ambos padres. Si está ligada al sexo, en la hembra basta una copia del padre. Si es dominante, basta una copia de uno de los padres',
    'pf_scenario_multi_summary' => '{target} requiere aproximadamente {gens} generaciones. Genes: {genes}',
    'pf_caution_two_alleles' => 'El objetivo necesita un {a} y un {b}. Las crías de la generación anterior llevan solo uno y se ven iguales; dos portadores del mismo alelo nunca dan el objetivo. Forme una línea desde {color_a} y otra desde {color_b} y únalas aquí',
    'pf_caution_alike' => 'Entre las crías de igual aspecto, solo {shares} tienen este genotipo. No se distinguen a simple vista: confírmelo con un cruce de prueba antes de usarlas',
    'pf_note_early' => 'Esta pareja ya da el color buscado en el {p}% de las crías. Si aparece, los pasos restantes no hacen falta',
    'pf_caution_siblings' => 'Con una sola línea, esta pareja sería de hermanos: consanguinidad {f}%, prohibida por la evaluación de salud. Repita los pasos en otra línea no emparentada y cruce una cría de cada una',
    'pf_lineage_advice' => '💡 Evitar endogamia: cree 2 líneas separadas (paterna y materna) y únalas solo en el último cruce para evitar el apareamiento entre hermanos/primos.',
    'bp_planned_bird' => 'Planificado',

    // v7.3.10: Disponibilidad en el mercado
    'pf_avail_warning_difficult' => '⚠️ Difícil de obtener',
    'pf_avail_note_difficult' => 'Los siguientes colores son raros y pueden requerir tiempo para adquirirlos',
    'pf_avail_warning_normal' => '※ Moderadamente raro',
    'pf_avail_badge_difficult' => 'Difícil de conseguir',
    'pf_avail_badge_normal' => 'Poco común',
    'pf_avail_warning_unknown' => 'Disponibilidad desconocida',
    'pf_avail_note_unknown' => 'No hay información sobre la disponibilidad de estos colores (no significa que sean fáciles de conseguir)',
    'pf_avail_badge_unknown' => 'Disponibilidad desconocida',

    // v7.3.14: Phase Inference Display (i18n compliant)

    'bp_select_target' => 'Seleccione un rasgo objetivo',
    'bp_unsupported_target' => 'Rasgo objetivo no soportado',
    'bp_no_birds' => 'No hay aves registradas',
    'bp_register_hint' => 'Registre primero aves en la pestaña «Gestión de aves»',
    'bp_need_both_sex' => 'Se necesitan tanto machos como hembras',
    'bp_current_count' => 'Actual: {m} machos, {f} hembras',
    'bp_no_ethical_pairs' => 'Ninguna pareja cumple las normas éticas',
    'bp_goal_produce' => 'Producir {name}',
];

// ============================================================
// インドネシア語 (Indonesian)
// ============================================================
$pf_id = [
    'pf_prev_gen_carrier' => 'Pembawa dari generasi sebelumnya',
    'pf_multi_carrier' => 'Burung yang membawa semua mutasi yang diperlukan',
    'pf_multi_carrier_or_expressing' => 'Burung yang membawa semua mutasi yang diperlukan (boleh yang tampak)',
    'pf_warning_dd_pairing' => '⚠️ Hindari memasangkan dua burung faktor gelap ganda (DD): bulu menjadi lebih longgar dan kurang rapat (ini soal kualitas bulu, bukan laporan kematian atau anakan lemah). Untuk menghasilkan DD, pasangkan dua burung satu faktor; pasangkan burung DD dengan burung tanpa faktor gelap.',
    // Judul langkah
    'pf_wild_type' => 'Tipe Liar',
    'pf_wild_type_result' => 'Warna dasar tidak memerlukan faktor tambahan',
    'pf_introduce_slr' => 'Memperkenalkan faktor {locus_name}',
    'pf_introduce_ar' => 'Memperkenalkan faktor {locus_name} (Gen {gen})',
    'pf_introduce_dominant' => 'Memperkenalkan faktor {locus_name}',

    // Deskripsi induk
    'pf_expressed_female' => 'Betina terekspresi',

    // Deskripsi hasil
    'pf_slr_result' => 'Jantan: 100% split, Betina: 0% terekspresi',
    'pf_ar_result' => '100% split → persilangan saudara untuk 25% ekspresi',
    'pf_dominant_result' => '{pct}% keturunan membawa {locus_name}',

    // Peringatan
    'pf_warning_ino' => '⚠️ Jangan kawinkan sesama INO/Pallid lebih dari {GEN_INO} generasi berturut-turut, meski tidak berkerabat (batas kehati-hatian)',
    'pf_warning_fallow' => '⚠️ Fallow: Risiko kesehatan perlu diperhatikan',
    'pf_warning_complex' => '⚠️ Sifat kompleks (Tier {tier}): Memerlukan beberapa generasi',

    // Error
    'pf_unsupported_target' => 'Sifat target tidak didukung: {target}',

    // Lainnya
    'pf_estimated_gen' => 'Perkiraan generasi',

    // BreedingPlanner
    'bp_production_plan' => 'Rencana Produksi',
    'bp_probability' => 'Probabilitas',
    'bp_f_value' => 'Nilai F',
    'bp_estimated' => 'Perk.',
    'bp_optimal_pair' => 'Pasangan optimal',
    'bp_possible' => 'Mungkin',
    'bp_ethics_standard' => '⚠️ Peringatan',
    'bp_ethics_description' => 'Rencana ini memuat pasangan yang melanggar batas etika (koefisien perkawinan sedarah {F_LIMIT}% atau lebih dilarang). Kerabat dekat dapat menghasilkan lebih banyak anak yang lemah atau tidak bertahan (depresi silang dalam)',
    'bp_select_target' => 'Silakan pilih sifat target',
    'bp_unsupported_target' => 'Sifat target tidak didukung',
    'bp_no_birds' => 'Tidak ada burung terdaftar',
    'bp_register_hint' => 'Daftarkan burung di tab Manajemen Burung terlebih dahulu',
    'bp_need_both_sex' => 'Diperlukan jantan dan betina',
    'bp_current_count' => 'Saat ini: {m} jantan, {f} betina',
    'bp_no_ethical_pairs' => 'Tidak ada pasangan yang memenuhi standar etika',
    'bp_goal_produce' => 'Menghasilkan {name}',

    // v7.1: Perencanaan multi-generasi
    'bp_gene_analysis' => 'Analisis Gen',
    'bp_generations_needed' => 'Generasi yang diperlukan',
    'bp_missing_genes' => 'Gen yang hilang',
    'bp_gene_absent' => 'tidak ada (perlu diperkenalkan)',
    'bp_gene_unknown' => 'belum diketahui — pada beberapa burung lokus ini tercatat tidak diketahui (periksa dengan kawin uji atau catatan)',
    'bp_unknown_assumed_wild' => '{loci}: genotipe tidak diketahui — peluang ini mengandaikan tipe liar',
    'bp_in_stock_needs_gen' => 'ada di stok, tetapi tidak ada pasangan saat ini yang dapat menghasilkannya (perlu satu generasi perantara)',
    'bp_raise_carriers' => 'Simpan anakan yang membawa {gene}',
    'bp_one_gen_possible' => 'Dapat diproduksi dalam 1 generasi!',
    'bp_final_generation' => 'Generasi Akhir (Target)',
    'bp_generation_n' => 'Generasi {n}',
    'bp_goal' => 'Tujuan',
    'bp_need_new_bird' => 'Perlu mendapatkan burung dengan gen ini',
    'bp_introduce_gene' => 'Perkenalkan gen {gene}',
    'bp_breeding_plan' => 'Rencana Perkawinan',
    'bp_open_in_familymap' => 'Buka di Inferensi Keluarga',

    // v7.1.1: Analisis kombinasi
    'bp_combination_needed' => 'Kombinasi gen diperlukan',

    // v7.3.15: Menghindari inbreeding
    'bp_same_parents_warning' => 'Semua pasangan menggunakan induk yang sama. Generasi terakhir akan menjadi perkawinan saudara kandung (F={f}%). Harus memperkenalkan garis keturunan baru.',
    'bp_half_sibling_warning' => 'Generasi terakhir akan menjadi perkawinan saudara seayah/seibu (F={f}%). Pertimbangkan untuk memperkenalkan garis keturunan baru.',
    'bp_cousin_warning' => 'Generasi terakhir akan menjadi perkawinan burung yang berkerabat (F={f}%). Pertimbangkan untuk memperkenalkan garis keturunan baru.',

    // v7.2: Skenario peternakan
    'pf_breeding_scenario' => 'Skenario Perkawinan',
    'pf_required_genes' => 'Gen yang Diperlukan',
    'pf_phase_label' => 'Fase {n}',
    'pf_summary' => 'Ringkasan',
    'pf_any_male' => 'Jantan mana saja',
    'pf_any_female' => 'Betina mana saja',
    'pf_expressing' => 'Individu terekspresi',
    'pf_expressing_female' => 'Betina terekspresi',
    'pf_wildtype' => 'Tipe liar',
    'pf_sf_individual' => 'Individu SF',
    'pf_caution_lookalike' => '{bird}: pada seri hijau, warna ini tampak hampir sama dengan gelap dan violet {value} maupun dengan {to}. Persentase ini berlaku untuk burung {value} (diketahui dari induknya atau dari perkawinan uji). Dengan burung {to}, hasilnya berbeda.',
    'pf_split_male' => 'Jantan split',
    'pf_split_from_g1' => 'Split dari G1',
    'pf_split_male_from_g1' => 'Jantan split dari G1',
    'pf_all_required_genes' => 'Membawa semua gen yang diperlukan',
    'pf_scenario_wildtype' => 'Pembiakan Tipe Liar',
    'pf_scenario_wildtype_desc' => 'Tidak diperlukan gen tambahan',
    'pf_scenario_green_result' => '100% Hijau',
    'pf_scenario_wildtype_summary' => 'Hijau × Hijau menghasilkan 100% keturunan hijau',
    'pf_scenario_slr_phase1' => 'Buat jantan split {locus}',
    'pf_scenario_slr_phase2' => 'Hasilkan {locus} terekspresi',
    'pf_scenario_slr_result1' => 'Jantan: 100% split {locus}',
    'pf_scenario_slr_result2' => '50% betina terekspresi, 50% jantan split',
    'pf_scenario_slr_summary' => 'Target dapat dicapai dalam 2 generasi. Mulai dari betina terekspresi, hasilkan jantan split, lalu kawinkan jantan split itu untuk mendapatkan keturunan terekspresi.',
    'pf_scenario_dom_phase1' => 'Buat individu DF {locus}',
    'pf_scenario_dom_result1' => '25% DF (homozigot), 50% SF (heterozigot)',
    'pf_scenario_dom_summary' => 'SF×SF menghasilkan 25% keturunan DF, yaitu targetnya.',
    'pf_scenario_simple' => 'Persilangan Langsung',
    'pf_scenario_simple_result' => '{prob}% kemungkinan mendapatkan target',
    'pf_scenario_simple_summary' => 'Target dapat dicapai dalam 1 generasi.',
    'pf_scenario_ar_phase1' => 'Buat split {locus}',
    'pf_scenario_ar_phase2' => 'Fiksasi {locus} menjadi homozigot',
    'pf_scenario_ar_result1' => 'Keturunan: 100% split {locus}',
    'pf_scenario_ar_result2' => '25% kemungkinan mendapatkan target (homozigot)',
    'pf_scenario_ar_summary' => 'Pertama terekspresi × tipe liar untuk split, lalu split × split untuk 25% target.',
    'pf_phase_final_desc' => 'Silangkan individu yang membawa semua gen yang diperlukan untuk menghasilkan target',
    'pf_phase_n_combine_direct' => 'Fase {n}: Silangkan Burung Terekspresi',
    'pf_phase_n_add_gene' => 'Fase {n}: Tambah {gene}',
    'pf_phase_n_final' => 'Fase {n}: Hasilkan Target',
    'pf_acquire_and_cross_desc' => 'Dapatkan burung yang mengekspresikan {gene1} dan {gene2} dan silangkan',
    'pf_cross_expressing' => 'Silangkan burung terekspresi',
    'pf_expressing_trait' => '{gene} terekspresi',
    'pf_offspring_carry_both' => 'Sebagian keturunan mewarisi {gene1} dan {gene2} sekaligus (proporsinya lihat pemeriksaan rencana)',
    'pf_add_expressing_desc' => 'Silangkan generasi sebelumnya dengan burung yang mengekspresikan {gene}',
    'pf_some_carry_genes' => 'Beberapa keturunan membawa {genes}',
    'pf_add_gene_to_line' => 'Tambah {gene}',
    'pf_carrying_genes' => 'Membawa {genes}',
    'pf_final_cross' => 'Persilangan akhir',
    'pf_final_result' => 'Fenotipe target muncul (probabilitas tergantung pada jumlah gen)',
    'pf_final_note' => 'Mutasi resesif muncul bila diwarisi dari kedua induk. Mutasi resesif terpaut kelamin muncul pada betina dengan satu salinan dari ayah. Mutasi dominan muncul dengan satu salinan dari salah satu induk',
    'pf_scenario_multi_summary' => 'Menghasilkan {target} memerlukan sekitar {gens} generasi. Gen yang diperlukan: {genes}',
    'pf_caution_two_alleles' => 'Target membutuhkan satu {a} dan satu {b}. Anak generasi sebelumnya hanya membawa salah satunya dan tampak sama; dua pembawa alel yang sama tidak akan menghasilkan target. Buat satu garis dari {color_a} dan satu dari {color_b}, lalu gabungkan di sini',
    'pf_caution_alike' => 'Di antara anakan yang tampak sama, hanya {shares} yang memiliki genotipe ini. Penampilan tidak dapat membedakannya, jadi pastikan dengan perkawinan uji sebelum dipakai',
    'pf_note_early' => 'Pasangan ini sudah menghasilkan warna target pada {p}% anakannya. Jika muncul, langkah selanjutnya tidak diperlukan',
    'pf_caution_siblings' => 'Jika hanya satu garis, pasangan ini adalah saudara: koefisien inbreeding {f}%, dilarang oleh evaluasi kesehatan. Jalankan langkah yang sama di garis kedua yang tidak berkerabat dan kawinkan satu anak dari masing-masing',
    'pf_lineage_advice' => '💡 Tips menghindari inbreeding: Buat 2 garis keturunan terpisah (garis ayah dan garis ibu), lalu gabungkan hanya pada perkawinan terakhir untuk menghindari perkawinan saudara/sepupu.',
    'bp_planned_bird' => 'Direncanakan',

    // v7.3.8: Ketersediaan pasar
    'pf_avail_warning_difficult' => '⚠️ Sulit didapat',
    'pf_avail_note_difficult' => 'Warna berikut langka dan mungkin memerlukan waktu untuk mendapatkannya',
    'pf_avail_warning_normal' => '※ Cukup langka',
    'pf_avail_badge_difficult' => 'Langka',
    'pf_avail_badge_normal' => 'Tidak umum',
    'pf_avail_warning_unknown' => 'Ketersediaan tidak diketahui',
    'pf_avail_note_unknown' => 'Tidak ada informasi tentang ketersediaan warna berikut (bukan berarti mudah didapat)',
    'pf_avail_badge_unknown' => 'Ketersediaan tidak diketahui',

    // v7.3.14: Tampilan Inferensi Fase

];

// ============================================================
// タイ語 (Thai)
// ============================================================
$pf_th = [
    'pf_prev_gen_carrier' => 'ตัวพาหะจากรุ่นก่อน',
    'pf_multi_carrier' => 'นกที่มีการกลายพันธุ์ที่ต้องการครบทุกตัว',
    'pf_multi_carrier_or_expressing' => 'นกที่มีการกลายพันธุ์ที่ต้องการครบทุกตัว (แสดงลักษณะก็ได้)',
    'pf_warning_dd_pairing' => '⚠️ หลีกเลี่ยงการจับคู่นกดาร์กแฟกเตอร์คู่ (DD) สองตัว: ขนจะหลวมขึ้นและเรียบแนบน้อยลง (เป็นเรื่องคุณภาพขน ไม่ใช่รายงานเรื่องการตายหรือลูกอ่อนแอ) หากต้องการ DD ให้จับคู่นกหนึ่งแฟกเตอร์สองตัว และจับคู่นก DD กับนกที่ไม่มีดาร์กแฟกเตอร์',
    // ชื่อขั้นตอน
    'pf_wild_type' => 'ไวลด์ไทป์',
    'pf_wild_type_result' => 'สีพื้นฐานไม่ต้องการปัจจัยเพิ่มเติม',
    'pf_introduce_slr' => 'นำปัจจัย {locus_name} เข้ามา',
    'pf_introduce_ar' => 'นำปัจจัย {locus_name} เข้ามา (รุ่น {gen})',
    'pf_introduce_dominant' => 'นำปัจจัย {locus_name} เข้ามา',

    // คำอธิบายพ่อแม่
    'pf_expressed_female' => 'ตัวเมียที่แสดงออก',

    // คำอธิบายผลลัพธ์
    'pf_slr_result' => 'ตัวผู้: 100% สปลิท, ตัวเมีย: 0% แสดงออก',
    'pf_ar_result' => '100% สปลิท → ผสมพันธุ์พี่น้องเพื่อ 25% แสดงออก',
    'pf_dominant_result' => '{pct}% ของลูกมี {locus_name}',

    // คำเตือน
    'pf_warning_ino' => '⚠️ อย่าผสม INO/Pallid ด้วยกันเองติดต่อกันเกิน {GEN_INO} รุ่น แม้ไม่ได้เป็นญาติกัน (ขีดจำกัดเพื่อความระมัดระวัง)',
    'pf_warning_fallow' => '⚠️ Fallow: ต้องระวังความเสี่ยงสุขภาพ',
    'pf_warning_complex' => '⚠️ ลักษณะซับซ้อน (Tier {tier}): ต้องการหลายรุ่น',

    // ข้อผิดพลาด
    'pf_unsupported_target' => 'ลักษณะเป้าหมายไม่รองรับ: {target}',

    // อื่นๆ
    'pf_estimated_gen' => 'รุ่นโดยประมาณ',

    // BreedingPlanner
    'bp_production_plan' => 'แผนการผลิต',
    'bp_probability' => 'ความน่าจะเป็น',
    'bp_f_value' => 'ค่า F',
    'bp_estimated' => 'ประมาณ',
    'bp_optimal_pair' => 'คู่ที่เหมาะสม',
    'bp_possible' => 'เป็นไปได้',
    'bp_ethics_standard' => '⚠️ คำเตือน',
    'bp_ethics_description' => 'แผนนี้มีคู่ที่เกินเกณฑ์จริยธรรม (ห้ามค่าสัมประสิทธิ์เลือดชิดตั้งแต่ {F_LIMIT}% ขึ้นไป) ญาติใกล้ชิดอาจให้ลูกที่อ่อนแอหรือไม่รอดมากขึ้น (ความเสื่อมจากเลือดชิด)',
    'bp_select_target' => 'กรุณาเลือกลักษณะเป้าหมาย',
    'bp_unsupported_target' => 'ลักษณะเป้าหมายไม่รองรับ',
    'bp_no_birds' => 'ไม่มีนกลงทะเบียน',
    'bp_register_hint' => 'ลงทะเบียนนกในแท็บจัดการนกก่อน',
    'bp_need_both_sex' => 'ต้องการทั้งตัวผู้และตัวเมีย',
    'bp_current_count' => 'ปัจจุบัน: {m} ตัวผู้, {f} ตัวเมีย',
    'bp_no_ethical_pairs' => 'ไม่มีคู่ที่ผ่านมาตรฐานจริยธรรม',
    'bp_goal_produce' => 'ผลิต {name}',

    // v7.1: การวางแผนหลายรุ่น
    'bp_gene_analysis' => 'การวิเคราะห์ยีน',
    'bp_generations_needed' => 'รุ่นที่ต้องการ',
    'bp_missing_genes' => 'ยีนที่ขาด',
    'bp_gene_absent' => 'ไม่มี (ต้องนำเข้า)',
    'bp_gene_unknown' => 'ยังไม่ทราบ — นกบางตัวบันทึกตำแหน่งนี้ว่าไม่ทราบ (ตรวจสอบด้วยการผสมทดสอบหรือบันทึก)',
    'bp_unknown_assumed_wild' => '{loci}: ไม่ทราบจีโนไทป์ — ความน่าจะเป็นนี้สมมติว่าเป็นแบบป่า',
    'bp_in_stock_needs_gen' => 'มีอยู่ในฝูง แต่คู่ปัจจุบันยังให้ลูกแบบนี้ไม่ได้ (ต้องมีรุ่นคั่นกลาง)',
    'bp_raise_carriers' => 'เก็บลูกที่มี {gene} ไว้',
    'bp_one_gen_possible' => 'สามารถผลิตได้ใน 1 รุ่น!',
    'bp_final_generation' => 'รุ่นสุดท้าย (เป้าหมาย)',
    'bp_generation_n' => 'รุ่นที่ {n}',
    'bp_goal' => 'เป้าหมาย',
    'bp_need_new_bird' => 'ต้องหานกที่มียีนนี้',
    'bp_introduce_gene' => 'นำเข้ายีน {gene}',
    'bp_breeding_plan' => 'แผนการผสมพันธุ์',
    'bp_open_in_familymap' => 'เปิดใน วิเคราะห์ครอบครัว',

    // v7.1.1: การวิเคราะห์การรวมกัน
    'bp_combination_needed' => 'ต้องการการรวมกันของยีน',

    // v7.3.15: หลีกเลี่ยงการผสมเลือดชิด
    'bp_same_parents_warning' => 'คู่ทั้งหมดใช้พ่อแม่เดียวกัน รุ่นสุดท้ายจะเป็นการผสมระหว่างพี่น้องร่วมบิดามารดา (F={f}%) ต้องนำเข้าสายเลือดใหม่',
    'bp_half_sibling_warning' => 'รุ่นสุดท้ายจะเป็นการผสมระหว่างพี่น้องต่างบิดาหรือมารดา (F={f}%) พิจารณานำเข้าสายเลือดใหม่',
    'bp_cousin_warning' => 'รุ่นสุดท้ายจะเป็นการผสมระหว่างนกที่เป็นเครือญาติกัน (F={f}%) พิจารณานำเข้าสายเลือดใหม่',

    // v7.2: สถานการณ์การผสมพันธุ์
    'pf_breeding_scenario' => 'สถานการณ์การผสมพันธุ์',
    'pf_required_genes' => 'ยีนที่ต้องการ',
    'pf_phase_label' => 'เฟส {n}',
    'pf_summary' => 'สรุป',
    'pf_any_male' => 'ตัวผู้ใดก็ได้',
    'pf_any_female' => 'ตัวเมียใดก็ได้',
    'pf_expressing' => 'นกที่แสดงออก',
    'pf_expressing_female' => 'ตัวเมียที่แสดงออก',
    'pf_wildtype' => 'ไวลด์ไทป์',
    'pf_sf_individual' => 'นก SF',
    'pf_caution_lookalike' => '{bird}: ในกลุ่มสีเขียว สีนี้ดูแทบเหมือนกันระหว่างนกที่มีดาร์กและไวโอเล็ต {value} กับ {to} เปอร์เซ็นต์นี้ใช้กับนก {value} (ทราบจากพ่อแม่หรือจากการผสมทดสอบ) ถ้าเป็นนก {to} ผลจะต่างออกไป',
    'pf_split_male' => 'ตัวผู้สปลิท',
    'pf_split_from_g1' => 'สปลิทจาก G1',
    'pf_split_male_from_g1' => 'ตัวผู้สปลิทจาก G1',
    'pf_all_required_genes' => 'มียีนที่ต้องการทั้งหมด',
    'pf_scenario_wildtype' => 'การผสมพันธุ์ไวลด์ไทป์',
    'pf_scenario_wildtype_desc' => 'ไม่ต้องการยีนเพิ่มเติม',
    'pf_scenario_green_result' => '100% เขียว',
    'pf_scenario_wildtype_summary' => 'เขียว × เขียว ให้ลูกหลานเขียว 100%',
    'pf_scenario_slr_phase1' => 'สร้างตัวผู้สปลิท {locus}',
    'pf_scenario_slr_phase2' => 'ผลิต {locus} ที่แสดงออก',
    'pf_scenario_slr_result1' => 'ตัวผู้: 100% สปลิท {locus}',
    'pf_scenario_slr_result2' => '50% ตัวเมียแสดงออก, 50% ตัวผู้เป็นสปลิท',
    'pf_scenario_slr_summary' => 'เป้าหมายสามารถผลิตได้ใน 2 รุ่น เริ่มจากตัวเมียที่แสดงออก สร้างตัวผู้สปลิท แล้วผสมพันธุ์ตัวผู้สปลิทเพื่อให้ได้ลูกที่แสดงออก',
    'pf_scenario_dom_phase1' => 'สร้างนก DF {locus}',
    'pf_scenario_dom_result1' => '25% DF (โฮโมไซกัส), 50% SF (เฮเทอโรไซกัส)',
    'pf_scenario_dom_summary' => 'SF×SF ให้ลูก DF 25% ซึ่งก็คือเป้าหมาย',
    'pf_scenario_simple' => 'ผสมพันธุ์โดยตรง',
    'pf_scenario_simple_result' => '{prob}% โอกาสได้เป้าหมาย',
    'pf_scenario_simple_summary' => 'เป้าหมายสามารถบรรลุได้ใน 1 รุ่น',
    'pf_scenario_ar_phase1' => 'สร้างสปลิท {locus}',
    'pf_scenario_ar_phase2' => 'ตรึง {locus} เป็นโฮโมไซกัส',
    'pf_scenario_ar_result1' => 'ลูกหลาน: 100% สปลิท {locus}',
    'pf_scenario_ar_result2' => '25% โอกาสได้เป้าหมาย (โฮโมไซกัส)',
    'pf_scenario_ar_summary' => 'ขั้นแรกผสมนกที่แสดงออก × ไวลด์ไทป์เพื่อสร้างสปลิท จากนั้นผสมสปลิทเข้าด้วยกันเพื่อโอกาส 25% ที่จะได้เป้าหมาย',
    'pf_phase_final_desc' => 'ผสมพันธุ์นกที่มียีนที่ต้องการทั้งหมดเพื่อผลิตเป้าหมาย',
    'pf_phase_n_combine_direct' => 'เฟส {n}: ผสมพันธุ์นกที่แสดงออก',
    'pf_phase_n_add_gene' => 'เฟส {n}: เพิ่ม {gene}',
    'pf_phase_n_final' => 'เฟส {n}: ผลิตเป้าหมาย',
    'pf_acquire_and_cross_desc' => 'หานกที่แสดงออก {gene1} และ {gene2} แล้วผสมพันธุ์',
    'pf_cross_expressing' => 'ผสมพันธุ์นกที่แสดงออก',
    'pf_expressing_trait' => '{gene} แสดงออก',
    'pf_offspring_carry_both' => 'ลูกบางส่วนได้รับทั้ง {gene1} และ {gene2} (สัดส่วนดูที่การตรวจสอบแผน)',
    'pf_add_expressing_desc' => 'ผสมพันธุ์รุ่นก่อนหน้ากับนกที่แสดงออก {gene}',
    'pf_some_carry_genes' => 'ลูกบางตัวมี {genes}',
    'pf_add_gene_to_line' => 'เพิ่ม {gene}',
    'pf_carrying_genes' => 'มี {genes}',
    'pf_final_cross' => 'ผสมพันธุ์สุดท้าย',
    'pf_final_result' => 'ฟีโนไทป์เป้าหมายปรากฏ (ความน่าจะเป็นขึ้นอยู่กับจำนวนยีน)',
    'pf_final_note' => 'การกลายพันธุ์แบบด้อยจะแสดงเมื่อได้รับจากทั้งพ่อและแม่ แบบด้อยที่เชื่อมโยงกับเพศจะแสดงในตัวเมียเมื่อได้จากพ่อเพียงหนึ่งชุด แบบเด่นจะแสดงเมื่อได้หนึ่งชุดจากพ่อหรือแม่',
    'pf_scenario_multi_summary' => 'การผลิต {target} ต้องการประมาณ {gens} รุ่น ยีนที่ต้องการ: {genes}',
    'pf_caution_two_alleles' => 'เป้าหมายต้องมี {a} หนึ่งและ {b} หนึ่ง ลูกรุ่นก่อนมีเพียงอย่างเดียวและดูเหมือนกัน คู่ที่มีอัลลีลเดียวกันจะไม่ให้เป้าหมาย ให้สร้างสายหนึ่งจาก {color_a} และอีกสายจาก {color_b} แล้วรวมกันในคู่นี้',
    'pf_caution_alike' => 'ในบรรดาลูกที่ดูเหมือนกัน มีเพียง {shares} ที่มีจีโนไทป์นี้ ดูจากภายนอกแยกไม่ได้ จึงควรยืนยันด้วยการผสมทดสอบก่อนใช้',
    'pf_note_early' => 'คู่นี้ให้สีเป้าหมายในลูก {p}% อยู่แล้ว หากได้ลูกสีนั้น ไม่ต้องทำขั้นตอนที่เหลือ',
    'pf_caution_siblings' => 'ถ้าใช้สายเดียว คู่นี้จะเป็นพี่น้องกัน ค่าเลือดชิด {f}% ซึ่งการประเมินสุขภาพห้าม ให้ทำขั้นตอนเดียวกันในอีกสายที่ไม่ใช่ญาติ แล้วผสมลูกจากแต่ละสาย',
    'pf_lineage_advice' => '💡 เคล็ดลับหลีกเลี่ยงการผสมเลือดชิด: สร้าง 2 สายแยกกัน (สายพ่อและสายแม่) แล้วรวมกันเฉพาะในการผสมครั้งสุดท้าย เพื่อหลีกเลี่ยงการผสมระหว่างพี่น้อง/ลูกพี่ลูกน้อง',
    'bp_planned_bird' => 'วางแผนแล้ว',

    // v7.3.8: ความพร้อมในตลาด
    'pf_avail_warning_difficult' => '⚠️ หายาก',
    'pf_avail_note_difficult' => 'สีต่อไปนี้หายากและอาจต้องใช้เวลาในการหา',
    'pf_avail_warning_normal' => '※ ค่อนข้างหายาก',
    'pf_avail_badge_difficult' => 'หายาก',
    'pf_avail_badge_normal' => 'ค่อนข้างหายาก',
    'pf_avail_warning_unknown' => 'ไม่ทราบความยากง่ายในการหา',
    'pf_avail_note_unknown' => 'ไม่มีข้อมูลความยากง่ายในการหาสีเหล่านี้ (ไม่ได้หมายความว่าหาได้ง่าย)',
    'pf_avail_badge_unknown' => 'ไม่ทราบความยากง่าย',

    // v7.3.14: การแสดงการอนุมานเฟส

];

// ============================================================
// ポルトガル語 (Portuguese)
// ============================================================
$pf_pt = [
    'pf_prev_gen_carrier' => 'Portador da geração anterior',
    'pf_multi_carrier' => 'Ave com todas as mutações necessárias',
    'pf_multi_carrier_or_expressing' => 'Ave com todas as mutações necessárias (visíveis ou não)',
    'pf_warning_dd_pairing' => '⚠️ Evite acasalar duas aves de duplo fator escuro (DD): as penas ficam mais soltas e a plumagem menos lisa (trata-se da qualidade das penas, não de letalidade nem de filhotes fracos). Para obter DD, acasale duas aves de fator simples; acasale uma ave DD com uma sem fator escuro.',
    // ステップタイトル
    'pf_wild_type' => 'Tipo selvagem',
    'pf_wild_type_result' => 'A cor base não requer fatores adicionais',
    'pf_introduce_slr' => 'Introduzir fator {locus_name}',
    'pf_introduce_ar' => 'Introduzir fator {locus_name} (geração {gen})',

    // ステップ解説

    // 最終ステップ

    // 使用する用語

    // v7.3: 拡張メッセージ

    // PathFinder UI

    // 詳細説明

    // v6.8.2: 追加UI要素

    // v7.3: 連鎖遺伝対応

    // v7.3.5: BreedingPlanner連携
    'bp_register_hint' => 'Primeiro registre aves na aba Gestão de aves',

    // v7.3.7: 多段階交配支援

    // v7.3.8: 市場入手性

    // v7.3.10: Multi-color target (複数遺伝子)

    // v7.3.12: 統計・確率表示

    // v7.3.14: Phase estimation results
    'pf_final_note' => 'Uma mutação recessiva aparece quando vem de ambos os pais. Se for ligada ao sexo, na fêmea basta uma cópia do pai. Se for dominante, basta uma cópia de um dos pais',
    'pf_scenario_multi_summary' => 'Produzir {target} requer aproximadamente {gens} geração(ões). Genes necessários: {genes}',
    'pf_caution_two_alleles' => 'O objetivo precisa de um {a} e um {b}. As crias da geração anterior têm só um deles e parecem iguais; dois portadores do mesmo alelo nunca dão o objetivo. Forme uma linhagem a partir de {color_a} e outra de {color_b} e una-as aqui',
    'pf_caution_alike' => 'Entre as crias de aparência igual, só {shares} têm este genótipo. A aparência não permite escolhê-las: confirme com um cruzamento de teste antes de usá-las',
    'pf_note_early' => 'Este casal já dá a cor pretendida em {p}% das crias. Se aparecer, os passos restantes não são necessários',
    'pf_caution_siblings' => 'Com uma só linhagem, este casal seria de irmãos: consanguinidade {f}%, proibida pela avaliação de saúde. Repita os passos noutra linhagem sem parentesco e acasale uma cria de cada',
    'pf_lineage_advice' => '💡 Dica para evitar consanguinidade: forme 2 linhagens separadas (paterna e materna) e una-as só no último acasalamento, para evitar acasalamento entre irmãos/primos.',
    'bp_planned_bird' => 'Planejado',

    // v7.3.8: 市場入手性
    'pf_avail_warning_difficult' => '⚠️ Difícil de encontrar',
    'pf_avail_note_difficult' => 'As seguintes cores são raras e podem levar tempo para encontrar.',
    'pf_avail_warning_normal' => '※ Um pouco raro',
    'pf_avail_badge_difficult' => 'Raro',
    'pf_avail_badge_normal' => 'Incomum',
    'pf_avail_warning_unknown' => 'Disponibilidade desconhecida',
    'pf_avail_note_unknown' => 'Não há informação sobre a disponibilidade destas cores (não significa que sejam fáceis de encontrar)',
    'pf_avail_badge_unknown' => 'Disponibilidade desconhecida',

    // v7.3.14: フェーズ推論表示

    'pf_introduce_dominant' => 'Introduzir {locus_name}',
    'pf_expressed_female' => 'Fêmea que expressa',
    'pf_slr_result' => 'Filhotes machos: 100% portadores; filhotes fêmeas: 0% expressam',
    'pf_ar_result' => '100% de filhotes portadores → cruzamento entre irmãos para 25% de expressão',
    'pf_dominant_result' => '{pct}% dos filhotes carregam {locus_name}',
    'pf_warning_ino' => '⚠️ Não acasale aves INO/Pallid entre si por mais de {GEN_INO} gerações seguidas, mesmo sem parentesco (limite de precaução)',
    'pf_warning_fallow' => '⚠️ Fallow: os riscos à saúde exigem atenção',
    'pf_warning_complex' => '⚠️ Característica complexa (Tier {tier}): são necessárias várias gerações',
    'pf_unsupported_target' => 'Característica alvo não suportada: {target}',
    'pf_estimated_gen' => 'Gerações estimadas',
    'bp_production_plan' => 'Plano de produção',
    'bp_probability' => 'Probabilidade',
    'bp_f_value' => 'Valor F',
    'bp_estimated' => 'Est.',
    'bp_optimal_pair' => 'Par ideal',
    'bp_possible' => 'Possível',
    'bp_ethics_standard' => '⚠️ Aviso',
    'bp_ethics_description' => 'O plano contém um casal que ultrapassa o limite ético (coeficiente de consanguinidade de {F_LIMIT}% ou mais não é permitido). Parentes próximos podem dar mais filhotes fracos ou inviáveis (depressão por endogamia)',
    'bp_select_target' => 'Selecione uma característica alvo',
    'bp_unsupported_target' => 'Característica alvo não suportada',
    'bp_no_birds' => 'Nenhuma ave registrada',
    'bp_need_both_sex' => 'São necessários machos e fêmeas',
    'bp_current_count' => 'Atual: {m} machos, {f} fêmeas',
    'bp_no_ethical_pairs' => 'Nenhum par atende aos padrões éticos',
    'bp_goal_produce' => 'Produzir {name}',
    'bp_gene_analysis' => 'Análise de genes',
    'bp_generations_needed' => 'Gerações necessárias',
    'bp_missing_genes' => 'Genes faltantes',
    'bp_gene_absent' => 'ausente (é preciso introduzir)',
    'bp_gene_unknown' => 'não se sabe — em algumas aves este locus está registado como desconhecido (confirmar com um acasalamento de teste ou com os registos)',
    'bp_unknown_assumed_wild' => '{loci}: genótipo desconhecido — esta probabilidade pressupõe o tipo selvagem',
    'bp_in_stock_needs_gen' => 'presente no plantel, mas nenhum casal atual o consegue produzir (é precisa uma geração intermédia)',
    'bp_raise_carriers' => 'Guardar as crias portadoras de {gene}',
    'bp_one_gen_possible' => 'Pode ser produzido em 1 geração!',
    'bp_final_generation' => 'Geração final (alvo)',
    'bp_generation_n' => 'Geração {n}',
    'bp_goal' => 'Objetivo',
    'bp_need_new_bird' => 'É preciso adquirir uma ave com este gene',
    'bp_introduce_gene' => 'Introduzir o gene {gene}',
    'bp_breeding_plan' => 'Plano de acasalamento',
    'bp_open_in_familymap' => 'Abrir no Análise familiar',
    'bp_combination_needed' => 'É preciso combinar genes',
    'bp_same_parents_warning' => 'Todos os acasalamentos usam os mesmos pais. A geração final será um acasalamento entre irmãos completos (F={f}%). É obrigatório introduzir novas linhagens.',
    'bp_half_sibling_warning' => 'A geração final será um acasalamento entre meios-irmãos (F={f}%). Considere introduzir novas linhagens.',
    'bp_cousin_warning' => 'A geração final será um acasalamento entre aves aparentadas (F={f}%). Considere introduzir novas linhagens.',
    'pf_breeding_scenario' => 'Cenário de criação',
    'pf_required_genes' => 'Genes necessários',
    'pf_phase_label' => 'Fase {n}',
    'pf_summary' => 'Resumo',
    'pf_any_male' => 'Qualquer macho',
    'pf_any_female' => 'Qualquer fêmea',
    'pf_expressing' => 'Indivíduo que expressa',
    'pf_expressing_female' => 'Fêmea que expressa',
    'pf_wildtype' => 'Tipo selvagem',
    'pf_sf_individual' => 'Indivíduo SF',
    'pf_caution_lookalike' => '{bird}: na série verde esta cor parece praticamente igual com escuro e violeta {value} e com {to}. A percentagem vale para uma ave {value} (conhecida pelos pais ou por um acasalamento de teste). Com uma ave {to} o resultado é diferente.',
    'pf_split_male' => 'Macho portador',
    'pf_split_from_g1' => 'Portador obtido da G1',
    'pf_split_male_from_g1' => 'Macho portador obtido da G1',
    'pf_all_required_genes' => 'Carrega todos os genes necessários',
    'pf_scenario_wildtype' => 'Criação de tipo selvagem',
    'pf_scenario_wildtype_desc' => 'Não são necessários genes adicionais',
    'pf_scenario_green_result' => '100% Verde',
    'pf_scenario_wildtype_summary' => 'O acasalamento de verde com verde produz 100% de filhotes verdes',
    'pf_scenario_slr_phase1' => 'Criar macho portador de {locus}',
    'pf_scenario_slr_phase2' => 'Produzir indivíduos que expressam {locus}',
    'pf_scenario_slr_result1' => 'Filhotes machos: 100% portadores de {locus}',
    'pf_scenario_slr_result2' => '50% das fêmeas expressam, 50% dos machos são portadores',
    'pf_scenario_slr_summary' => 'O alvo pode ser produzido em 2 gerações. Comece com uma fêmea que expressa, crie machos portadores e depois acasale os machos portadores para obter filhotes que expressam.',
    'pf_scenario_dom_phase1' => 'Criar indivíduo DF de {locus}',
    'pf_scenario_dom_result1' => '25% DF (homozigoto), 50% SF (heterozigoto)',
    'pf_scenario_dom_summary' => 'O acasalamento SF×SF dá 25% de filhotes DF, que são o alvo.',
    'pf_scenario_simple' => 'Cruzamento direto',
    'pf_scenario_simple_result' => '{prob}% de chance de produzir o alvo',
    'pf_scenario_simple_summary' => 'O alvo pode ser produzido em 1 geração.',
    'pf_scenario_ar_phase1' => 'Criar portadores de {locus}',
    'pf_scenario_ar_phase2' => 'Fixar {locus} em homozigose',
    'pf_scenario_ar_result1' => 'Filhotes: 100% portadores de {locus}',
    'pf_scenario_ar_result2' => '25% de chance do alvo (homozigoto)',
    'pf_scenario_ar_summary' => 'Primeiro acasale um indivíduo que expressa × tipo selvagem para criar portadores; depois acasale os portadores entre si para 25% de chance do alvo.',
    'pf_phase_final_desc' => 'Cruze indivíduos que carregam todos os genes necessários para produzir o alvo',
    'pf_phase_n_combine_direct' => 'Fase {n}: cruzar aves que expressam',
    'pf_phase_n_add_gene' => 'Fase {n}: adicionar {gene}',
    'pf_phase_n_final' => 'Fase {n}: produzir o alvo',
    'pf_acquire_and_cross_desc' => 'Adquira aves que expressam {gene1} e {gene2} e cruze-as',
    'pf_cross_expressing' => 'Cruzar aves que expressam',
    'pf_expressing_trait' => 'Expressa {gene}',
    'pf_offspring_carry_both' => 'Parte dos filhotes herda {gene1} e {gene2} (proporção: veja a verificação do plano)',
    'pf_add_expressing_desc' => 'Cruze a geração anterior com uma ave que expressa {gene}',
    'pf_some_carry_genes' => 'Alguns filhotes carregam {genes}',
    'pf_add_gene_to_line' => 'Adicionar {gene}',
    'pf_carrying_genes' => 'Carrega {genes}',
    'pf_final_cross' => 'Cruzamento final',
    'pf_final_result' => 'O fenótipo alvo aparece (a probabilidade depende do número de genes)',
];

// ============================================================
// オランダ語 (Dutch)
// ============================================================
$pf_nl = [
    'pf_prev_gen_carrier' => 'Drager uit de vorige generatie',
    'pf_multi_carrier' => 'Vogel met alle benodigde mutaties',
    'pf_multi_carrier_or_expressing' => 'Vogel met alle benodigde mutaties (zichtbaar mag ook)',
    'pf_warning_dd_pairing' => '⚠️ Paar geen twee dubbelfactorige donkerfactorvogels (DD): de bevedering wordt losser en sluit minder strak aan (dit gaat over de veerkwaliteit, niet over letaliteit of zwakke jongen). Kweek DD uit twee enkelfactorige vogels; paar een DD-vogel met een vogel zonder donkerfactor.',
    // PathFinder クラスメッセージ

    // BreedingPlanner メッセージ

    // エラーメッセージ

    // 色カテゴリー

    // 遺伝子座タイプ

    // 遺伝子座名

    // 推定関連

    // 確率表示

    // ルート評価

    // 連鎖遺伝関連 (v7)

    // ナビゲーション

    // 汎用

    // v7.3.11: 繁殖プランナー拡張

    // v7.3.12: ルート詳細

    // v7.3.13: プランナー候補
    'pf_avail_badge_difficult' => 'Moeilijk verkrijgbaar',
    'pf_avail_badge_normal' => 'Vrij zeldzaam',
    'pf_avail_warning_unknown' => 'Verkrijgbaarheid onbekend',
    'pf_avail_note_unknown' => 'Er zijn geen gegevens over de verkrijgbaarheid van deze kleuren (dat betekent niet dat ze makkelijk verkrijgbaar zijn)',
    'pf_avail_badge_unknown' => 'Verkrijgbaarheid onbekend',

    // v7.3.14: フェーズ推論表示

    'pf_wild_type' => 'Wildkleur',
    'pf_wild_type_result' => 'De basiskleur vereist geen extra factoren',
    'pf_introduce_slr' => '{locus_name} inbrengen',
    'pf_introduce_ar' => '{locus_name} inbrengen (generatie {gen})',
    'pf_introduce_dominant' => '{locus_name} inbrengen',
    'pf_expressed_female' => 'Pop die de mutatie toont',
    'pf_slr_result' => 'Mannelijke jongen: 100% split, vrouwelijke jongen: 0% toont de mutatie',
    'pf_ar_result' => '100% split jongen → broer × zus voor 25% zichtbare mutatie',
    'pf_dominant_result' => '{pct}% van de jongen draagt {locus_name}',
    'pf_warning_ino' => '⚠️ Paar INO/Pallid-vogels niet langer dan {GEN_INO} generaties achter elkaar met elkaar, ook als ze niet verwant zijn (voorzorgsgrens)',
    'pf_warning_fallow' => '⚠️ Fallow: let op de gezondheidsrisico\'s',
    'pf_warning_complex' => '⚠️ Complexe eigenschap (Tier {tier}): meerdere generaties nodig',
    'pf_unsupported_target' => 'Niet-ondersteunde doeleigenschap: {target}',
    'pf_estimated_gen' => 'Geschatte generaties',
    'bp_production_plan' => 'Productieplan',
    'bp_probability' => 'Kans',
    'bp_f_value' => 'F-waarde',
    'bp_estimated' => 'Gesch.',
    'bp_optimal_pair' => 'Optimaal paar',
    'bp_possible' => 'Mogelijk',
    'bp_ethics_standard' => '⚠️ Waarschuwing',
    'bp_ethics_description' => 'Het plan bevat een paar dat de ethische grens overschrijdt (inteeltcoëfficiënt van {F_LIMIT}% of meer is niet toegestaan). Nauwe verwanten kunnen meer zwakke of niet-levensvatbare jongen geven (inteeltdepressie)',
    'bp_select_target' => 'Selecteer een doeleigenschap',
    'bp_unsupported_target' => 'Niet-ondersteunde doeleigenschap',
    'bp_no_birds' => 'Geen vogels geregistreerd',
    'bp_register_hint' => 'Registreer eerst vogels op het tabblad Vogelbeheer',
    'bp_need_both_sex' => 'Er zijn zowel mannen als poppen nodig',
    'bp_current_count' => 'Nu: {m} mannen, {f} poppen',
    'bp_no_ethical_pairs' => 'Geen paren voldoen aan de ethische normen',
    'bp_goal_produce' => '{name} kweken',
    'bp_gene_analysis' => 'Genanalyse',
    'bp_generations_needed' => 'Benodigde generaties',
    'bp_missing_genes' => 'Ontbrekende genen',
    'bp_gene_absent' => 'afwezig (moet worden ingebracht)',
    'bp_gene_unknown' => 'niet bekend — bij sommige vogels staat deze locus als onbekend genoteerd (nagaan met een testparing of de administratie)',
    'bp_unknown_assumed_wild' => '{loci}: genotype onbekend — deze kans gaat uit van het wildtype',
    'bp_in_stock_needs_gen' => 'aanwezig in het bestand, maar geen huidig paar kan het voortbrengen (tussengeneratie nodig)',
    'bp_raise_carriers' => 'Nakomelingen aanhouden die {gene} dragen',
    'bp_one_gen_possible' => 'In 1 generatie te kweken!',
    'bp_final_generation' => 'Laatste generatie (doel)',
    'bp_generation_n' => 'Generatie {n}',
    'bp_goal' => 'Doel',
    'bp_need_new_bird' => 'Een vogel met dit gen moet worden aangeschaft',
    'bp_introduce_gene' => '{gene}-gen inbrengen',
    'bp_breeding_plan' => 'Kweekplan',
    'bp_open_in_familymap' => 'Openen in Familie-analyse',
    'bp_combination_needed' => 'Genen moeten worden gecombineerd',
    'bp_same_parents_warning' => 'Alle paringen gebruiken dezelfde ouders. De laatste generatie wordt een paring tussen volle broer en zus (F={f}%). Nieuwe bloedlijnen inbrengen is noodzakelijk.',
    'bp_half_sibling_warning' => 'De laatste generatie wordt een paring tussen halfbroer en halfzus (F={f}%). Overweeg nieuwe bloedlijnen in te brengen.',
    'bp_cousin_warning' => 'De laatste generatie wordt een paring tussen verwante vogels (F={f}%). Overweeg nieuwe bloedlijnen in te brengen.',
    'pf_breeding_scenario' => 'Kweekscenario',
    'pf_required_genes' => 'Benodigde genen',
    'pf_phase_label' => 'Fase {n}',
    'pf_summary' => 'Samenvatting',
    'pf_any_male' => 'Willekeurige man',
    'pf_any_female' => 'Willekeurige pop',
    'pf_expressing' => 'Vogel die de mutatie toont',
    'pf_expressing_female' => 'Pop die de mutatie toont',
    'pf_wildtype' => 'Wildkleur',
    'pf_sf_individual' => 'SF-vogel',
    'pf_caution_lookalike' => '{bird}: in de groenreeks ziet deze kleur er met donker en violet {value} praktisch hetzelfde uit als met {to}. Het percentage geldt voor een vogel met {value} (bekend uit de ouders of een testkoppeling). Met een vogel met {to} is het resultaat anders.',
    'pf_split_male' => 'Split man',
    'pf_split_from_g1' => 'Split uit G1',
    'pf_split_male_from_g1' => 'Split man uit G1',
    'pf_all_required_genes' => 'Draagt alle benodigde genen',
    'pf_scenario_wildtype' => 'Wildkleur kweken',
    'pf_scenario_wildtype_desc' => 'Geen extra genen nodig',
    'pf_scenario_green_result' => '100% groen',
    'pf_scenario_wildtype_summary' => 'Groen × groen geeft 100% groene jongen',
    'pf_scenario_slr_phase1' => 'Split {locus} man kweken',
    'pf_scenario_slr_phase2' => 'Vogels kweken die {locus} tonen',
    'pf_scenario_slr_result1' => 'Mannelijke jongen: 100% split {locus}',
    'pf_scenario_slr_result2' => '50% van de poppen toont de mutatie, 50% van de mannen is split',
    'pf_scenario_slr_summary' => 'Het doel is in 2 generaties te kweken. Begin met een pop die de mutatie toont, kweek split mannen en kweek daarna met die split mannen om jongen te krijgen die de mutatie tonen.',
    'pf_scenario_dom_phase1' => '{locus} DF-vogel kweken',
    'pf_scenario_dom_result1' => '25% DF (homozygoot), 50% SF (heterozygoot)',
    'pf_scenario_dom_summary' => 'SF×SF geeft 25% DF-jongen, en dat is het doel.',
    'pf_scenario_simple' => 'Directe paring',
    'pf_scenario_simple_result' => '{prob}% kans op het doel',
    'pf_scenario_simple_summary' => 'Het doel is in 1 generatie te kweken.',
    'pf_scenario_ar_phase1' => '{locus}-splits kweken',
    'pf_scenario_ar_phase2' => '{locus} homozygoot vastleggen',
    'pf_scenario_ar_result1' => 'Jongen: 100% split {locus}',
    'pf_scenario_ar_result2' => '25% kans op het doel (homozygoot)',
    'pf_scenario_ar_summary' => 'Paar eerst een vogel die de mutatie toont met een wildkleur om splits te kweken en paar daarna de splits onderling voor 25% kans op het doel.',
    'pf_phase_final_desc' => 'Paar vogels die alle benodigde genen dragen om het doel te kweken',
    'pf_phase_n_combine_direct' => 'Fase {n}: vogels met zichtbare mutatie paren',
    'pf_phase_n_add_gene' => 'Fase {n}: {gene} toevoegen',
    'pf_phase_n_final' => 'Fase {n}: doel kweken',
    'pf_acquire_and_cross_desc' => 'Schaf vogels aan die {gene1} en {gene2} tonen en paar ze',
    'pf_cross_expressing' => 'Vogels met zichtbare mutatie onderling paren',
    'pf_expressing_trait' => 'toont {gene}',
    'pf_offspring_carry_both' => 'Een deel van de jongen erft zowel {gene1} als {gene2} (aandeel: zie de controle van het plan)',
    'pf_add_expressing_desc' => 'Paar de vorige generatie met een vogel die {gene} toont',
    'pf_some_carry_genes' => 'Een deel van de jongen draagt {genes}',
    'pf_add_gene_to_line' => '{gene} toevoegen',
    'pf_carrying_genes' => 'Drager van {genes}',
    'pf_final_cross' => 'Laatste paring',
    'pf_final_result' => 'Het doelfenotype verschijnt (de kans hangt af van het aantal genen)',
    'pf_final_note' => 'Een recessieve mutatie is zichtbaar als beide ouders haar doorgeven. Geslachtsgebonden recessief is bij de pop zichtbaar met één kopie van de vader. Dominant is zichtbaar met één kopie van één ouder',
    'pf_scenario_multi_summary' => 'Het kweken van {target} vergt ongeveer {gens} generaties. Benodigde genen: {genes}',
    'pf_caution_two_alleles' => 'Het doel vraagt één {a} en één {b}. Jongen van de vorige generatie dragen er maar één en zien er gelijk uit; twee dragers van hetzelfde allel geven het doel nooit. Bouw één lijn op uit {color_a} en één uit {color_b} en breng ze hier samen',
    'pf_caution_alike' => 'Van de jongen die er hetzelfde uitzien heeft maar {shares} dit genotype. Uiterlijk is dit niet te zien: bevestig het met een testparing voordat u ze gebruikt',
    'pf_note_early' => 'Dit paar geeft de doelkleur al bij {p}% van de jongen. Verschijnt die, dan zijn de overige stappen niet nodig',
    'pf_caution_siblings' => 'Met maar één lijn zijn dit broer en zus: inteeltcoëfficiënt {f}%, verboden volgens de gezondheidscontrole. Doorloop dezelfde stappen in een tweede, niet-verwante lijn en koppel van elk een jong',
    'pf_lineage_advice' => '💡 Tip om inteelt te vermijden: bouw twee aparte lijnen op (vaderlijn en moederlijn) en voeg ze pas bij de laatste paring samen, zodat je paringen tussen broers/zussen of neven/nichten vermijdt.',
    'bp_planned_bird' => 'Gepland',
    'pf_avail_warning_difficult' => '⚠️ Moeilijk verkrijgbaar',
    'pf_avail_note_difficult' => 'De volgende kleuren zijn zeldzaam en het kan tijd kosten om ze te vinden',
    'pf_avail_warning_normal' => '※ Vrij zeldzaam',
];

// ============================================================
// タガログ語 (Tagalog)
// ============================================================
$pf_tl = [
    'pf_prev_gen_carrier' => 'Carrier mula sa nakaraang henerasyon',
    'pf_multi_carrier' => 'Ibong may lahat ng kailangang mutation',
    'pf_multi_carrier_or_expressing' => 'Ibong may lahat ng kailangang mutation (puwede ring nakikita)',
    'pf_warning_dd_pairing' => '⚠️ Iwasang ipares ang dalawang ibong double dark factor (DD): lumuluwag ang balahibo at hindi gaanong makinis ang plumahe (tungkol ito sa kalidad ng balahibo, hindi ulat ng pagkamatay o mahihinang inakay). Para makakuha ng DD, ipares ang dalawang single factor; ipares ang DD sa ibong walang dark factor.',
    // PathFinder クラスメッセージ

    // BreedingPlanner メッセージ

    // エラーメッセージ

    // 色カテゴリー

    // 遺伝子座タイプ

    // 遺伝子座名

    // 推定関連

    // 確率表示

    // ルート評価

    // 連鎖遺伝関連 (v7)

    // ナビゲーション

    // 汎用

    // v7.3.11: 繁殖プランナー拡張

    // v7.3.12: ルート詳細

    // v7.3.13: プランナー候補
    'pf_avail_badge_difficult' => 'Mahirap makuha',
    'pf_avail_badge_normal' => 'Hindi karaniwan',
    'pf_avail_warning_unknown' => 'Hindi alam kung gaano kadaling makuha',
    'pf_avail_note_unknown' => 'Walang impormasyon kung gaano kadaling makuha ang mga sumusunod na kulay (hindi ibig sabihin na madali silang makuha)',
    'pf_avail_badge_unknown' => 'Hindi alam ang pagkakaroon',

    // v7.3.14: フェーズ推論表示

    'pf_wild_type' => 'Wild Type',
    'pf_wild_type_result' => 'Hindi kailangan ng dagdag na factor ang pangunahing kulay',
    'pf_introduce_slr' => 'Ipasok ang {locus_name}',
    'pf_introduce_ar' => 'Ipasok ang {locus_name} (Henerasyon {gen})',
    'pf_introduce_dominant' => 'Ipasok ang {locus_name}',
    'pf_expressed_female' => 'Babaeng Nagpapakita',
    'pf_slr_result' => 'Mga anak na lalaki: 100% split, Mga anak na babae: 0% nagpapakita',
    'pf_ar_result' => '100% split ang mga anak → pagpapares ng magkapatid para sa 25% na nagpapakita',
    'pf_dominant_result' => '{pct}% ng mga anak ang may {locus_name}',
    'pf_warning_ino' => '⚠️ Huwag pagparisin ang INO/Pallid sa isa\'t isa nang higit sa {GEN_INO} sunod na henerasyon, kahit hindi magkamag-anak (hangganan bilang pag-iingat)',
    'pf_warning_fallow' => '⚠️ Fallow: bigyang-pansin ang mga panganib sa kalusugan',
    'pf_warning_complex' => '⚠️ Komplikadong katangian (Tier {tier}): kailangan ng maraming henerasyon',
    'pf_unsupported_target' => 'Hindi suportadong target na katangian: {target}',
    'pf_estimated_gen' => 'Tinatayang bilang ng henerasyon',
    'bp_production_plan' => 'Plano ng Produksyon',
    'bp_probability' => 'Posibilidad',
    'bp_f_value' => 'F-value',
    'bp_estimated' => 'Tantya',
    'bp_optimal_pair' => 'Pinakaangkop na pares',
    'bp_possible' => 'Posible',
    'bp_ethics_standard' => '⚠️ Babala',
    'bp_ethics_description' => 'May pares sa plano na lumalabag sa hangganang etikal (bawal ang inbreeding coefficient na {F_LIMIT}% pataas). Maaaring mas maraming mahina o hindi mabubuhay na inakay ang malalapit na magkamag-anak (inbreeding depression)',
    'bp_select_target' => 'Pumili ng target na katangian',
    'bp_unsupported_target' => 'Hindi suportadong target na katangian',
    'bp_no_birds' => 'Walang nakarehistrong ibon',
    'bp_register_hint' => 'Irehistro muna ang mga ibon sa tab na Pamamahala ng Ibon',
    'bp_need_both_sex' => 'Kailangan ng parehong lalaki at babae',
    'bp_current_count' => 'Kasalukuyan: {m} lalaki, {f} babae',
    'bp_no_ethical_pairs' => 'Walang pares na pasok sa pamantayang etikal',
    'bp_goal_produce' => 'Makabuo ng {name}',
    'bp_gene_analysis' => 'Pagsusuri ng Gene',
    'bp_generations_needed' => 'Mga henerasyong kailangan',
    'bp_missing_genes' => 'Mga nawawalang gene',
    'bp_gene_absent' => 'wala (kailangang ipasok)',
    'bp_gene_unknown' => 'hindi alam — sa ilang ibon ay nakatala ang locus na ito bilang hindi alam (suriin sa test mating o sa mga tala)',
    'bp_unknown_assumed_wild' => '{loci}: hindi alam ang genotype — ipinapalagay ng probabilidad na ito ang wild type',
    'bp_in_stock_needs_gen' => 'nasa stock, ngunit walang kasalukuyang pares na makakagawa nito (kailangan ng isang henerasyon sa pagitan)',
    'bp_raise_carriers' => 'Itabi ang mga inakay na may {gene}',
    'bp_one_gen_possible' => 'Maaaring mabuo sa 1 henerasyon!',
    'bp_final_generation' => 'Huling Henerasyon (Target)',
    'bp_generation_n' => 'Henerasyon {n}',
    'bp_goal' => 'Layunin',
    'bp_need_new_bird' => 'Kailangang kumuha ng ibong may gene na ito',
    'bp_introduce_gene' => 'Ipasok ang gene na {gene}',
    'bp_breeding_plan' => 'Plano ng Pagpapalahi',
    'bp_open_in_familymap' => 'Buksan sa Pagsusuri ng Pamilya',
    'bp_combination_needed' => 'Kailangang pagsamahin ang mga gene',
    'bp_same_parents_warning' => 'Parehong mga magulang ang ginagamit sa lahat ng pagpapares. Ang huling henerasyon ay magiging pagpapares ng buong magkapatid (F={f}%). Kailangang magpasok ng bagong linya.',
    'bp_half_sibling_warning' => 'Ang huling henerasyon ay magiging pagpapares ng magkapatid sa isang magulang (F={f}%). Pag-isipang magpasok ng bagong linya.',
    'bp_cousin_warning' => 'Ang huling henerasyon ay magiging pagpapares ng magkakamag-anak na ibon (F={f}%). Pag-isipang magpasok ng bagong linya.',
    'pf_breeding_scenario' => 'Senaryo ng Pagpapalahi',
    'pf_required_genes' => 'Mga Kailangang Gene',
    'pf_phase_label' => 'Yugto {n}',
    'pf_summary' => 'Buod',
    'pf_any_male' => 'Kahit anong lalaki',
    'pf_any_female' => 'Kahit anong babae',
    'pf_expressing' => 'Ibong nagpapakita',
    'pf_expressing_female' => 'Babaeng nagpapakita',
    'pf_wildtype' => 'Wild type',
    'pf_sf_individual' => 'Ibong SF',
    'pf_caution_lookalike' => '{bird}: sa seryeng berde, halos magkapareho ang itsura ng kulay na ito kapag ang dark at violet ay {value} at kapag {to}. Ang porsiyento ay para sa ibong {value} (alam mula sa mga magulang o sa test pairing). Kung ibong {to}, iba ang resulta.',
    'pf_split_male' => 'Split na lalaki',
    'pf_split_from_g1' => 'Split mula sa G1',
    'pf_split_male_from_g1' => 'Split na lalaki mula sa G1',
    'pf_all_required_genes' => 'May lahat ng kailangang gene',
    'pf_scenario_wildtype' => 'Pagpapalahi ng Wild Type',
    'pf_scenario_wildtype_desc' => 'Hindi kailangan ng dagdag na gene',
    'pf_scenario_green_result' => '100% Green',
    'pf_scenario_wildtype_summary' => 'Ang pagpapares ng green sa green ay nagbibigay ng 100% green na mga anak',
    'pf_scenario_slr_phase1' => 'Bumuo ng lalaking split sa {locus}',
    'pf_scenario_slr_phase2' => 'Bumuo ng ibong nagpapakita ng {locus}',
    'pf_scenario_slr_result1' => 'Mga anak na lalaki: 100% split sa {locus}',
    'pf_scenario_slr_result2' => '50% ng mga babae ang nagpapakita, 50% ng mga lalaki ang split',
    'pf_scenario_slr_summary' => 'Maaaring mabuo ang target sa 2 henerasyon. Magsimula sa babaeng nagpapakita, bumuo ng mga split na lalaki, saka ipalahi ang mga split na lalaki para makakuha ng mga anak na nagpapakita.',
    'pf_scenario_dom_phase1' => 'Bumuo ng ibong DF sa {locus}',
    'pf_scenario_dom_result1' => '25% DF (homozygous), 50% SF (heterozygous)',
    'pf_scenario_dom_summary' => 'Ang pagpapares ng SF×SF ay nagbibigay ng 25% na anak na DF, na siyang target.',
    'pf_scenario_simple' => 'Direktang Pagpapares',
    'pf_scenario_simple_result' => '{prob}% na tsansang mabuo ang target',
    'pf_scenario_simple_summary' => 'Maaaring mabuo ang target sa 1 henerasyon.',
    'pf_scenario_ar_phase1' => 'Bumuo ng mga split sa {locus}',
    'pf_scenario_ar_phase2' => 'Gawing homozygous ang {locus}',
    'pf_scenario_ar_result1' => 'Mga anak: 100% split sa {locus}',
    'pf_scenario_ar_result2' => '25% na tsansa ng target (homozygous)',
    'pf_scenario_ar_summary' => 'Ipares muna ang ibong nagpapakita × wild type para makabuo ng mga split, saka ipares ang mga split sa isa\'t isa para sa 25% na tsansa ng target.',
    'pf_phase_final_desc' => 'Ipares ang mga ibong may lahat ng kailangang gene para buuin ang target',
    'pf_phase_n_combine_direct' => 'Yugto {n}: Ipares ang mga Ibong Nagpapakita',
    'pf_phase_n_add_gene' => 'Yugto {n}: Idagdag ang {gene}',
    'pf_phase_n_final' => 'Yugto {n}: Buuin ang Target',
    'pf_acquire_and_cross_desc' => 'Kumuha ng mga ibong nagpapakita ng {gene1} at ng {gene2}, at ipares ang mga ito',
    'pf_cross_expressing' => 'Ipares ang mga ibong nagpapakita',
    'pf_expressing_trait' => 'Nagpapakita ng {gene}',
    'pf_offspring_carry_both' => 'May ilang anak na magmamana ng {gene1} at {gene2} (tingnan ang pagsusuri ng plano para sa bahagi)',
    'pf_add_expressing_desc' => 'Ipares ang naunang henerasyon sa ibong nagpapakita ng {gene}',
    'pf_some_carry_genes' => 'May {genes} ang ilan sa mga anak',
    'pf_add_gene_to_line' => 'Idagdag ang {gene}',
    'pf_carrying_genes' => 'May {genes}',
    'pf_final_cross' => 'Huling pagpapares',
    'pf_final_result' => 'Lalabas ang target na phenotype (nakadepende ang posibilidad sa bilang ng gene)',
    'pf_final_note' => 'Lumalabas ang recessive na mutation kapag minana sa parehong magulang. Kung sex-linked recessive, sapat sa babae ang isang kopya mula sa ama. Kung dominant, sapat ang isang kopya mula sa isang magulang',
    'pf_scenario_multi_summary' => 'Mga {gens} henerasyon ang kailangan para mabuo ang {target}. Mga kailangang gene: {genes}',
    'pf_caution_two_alleles' => 'Kailangan ng target ng isang {a} at isang {b}. Isa lang ang dala ng mga inakay ng naunang henerasyon at magkamukha sila; hindi kailanman magbibigay ng target ang dalawang may parehong allele. Bumuo ng isang linya mula sa {color_a} at isa mula sa {color_b}, at pagsamahin dito',
    'pf_caution_alike' => 'Sa mga inakay na magkakamukha, {shares} lang ang may ganitong genotype. Hindi ito mapipili sa itsura, kaya tiyakin muna sa test breeding bago gamitin',
    'pf_note_early' => 'Nagbibigay na ang paresang ito ng target na kulay sa {p}% ng mga inakay. Kapag lumabas ito, hindi na kailangan ang natitirang hakbang',
    'pf_caution_siblings' => 'Kung isang linya lang, magkapatid ang paresang ito: inbreeding {f}%, bawal sa health check. Gawin ang parehong hakbang sa ikalawang linyang hindi kamag-anak at ipares ang tig-isang inakay',
    'pf_lineage_advice' => '💡 Payo para maiwasan ang inbreeding: Bumuo ng 2 magkahiwalay na linya (linyang ama at linyang ina) at pagsamahin lamang sa huling pagpapares para maiwasan ang pagpapares ng magkapatid/magpinsan.',
    'bp_planned_bird' => 'Nakaplano',
    'pf_avail_warning_difficult' => '⚠️ Mahirap makuha',
    'pf_avail_note_difficult' => 'Bihira ang mga sumusunod na kulay at maaaring matagalan bago makuha',
    'pf_avail_warning_normal' => '※ Medyo bihira',
];

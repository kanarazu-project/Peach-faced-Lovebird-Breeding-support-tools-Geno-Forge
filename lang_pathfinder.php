<?php
/** 育成経路の画面の言葉。lang.php が、ほかの言葉と同じ1つの表（$dictionaries）に入れる */

// ============================================================
// 日本語 (Japanese)
// ============================================================
$pf_translations = [
'ja' => [
    'pf_prev_gen_carrier' => '前の世代の保因個体',
    'pf_multi_carrier' => '必要な変異をすべて受け継いだ個体',
    'pf_multi_carrier_or_expressing' => '必要な変異をすべて受け継いだ個体（発現個体でもよい）',
        // ステップタイトル

    // 親の説明

    // 結果説明

    // 警告
            
    // エラー
    
    // その他
    'pf_estimated_gen' => 'この手順の世代数',

    // ============================================================
    // BreedingPlanner 翻訳キー
    // ============================================================
    'bp_production_plan' => '{name}の生産計画',
    'bp_probability' => '確率',
        'bp_estimated' => '推定',
    'bp_optimal_pair' => '最適ペア',
    'bp_possible' => '可能',
    'bp_ethics_standard' => '警告',
    'bp_ethics_description' => '倫理基準（近交係数{F_LIMIT}%以上は禁止）に抵触するペアが含まれています。血縁の近い組では、弱い子や育たない子が増えるおそれがあります（近交弱勢）',
    'bp_select_target' => '目標形質を選択してください',
            'plan_no_birds_hint' => '「{ui:tab_birddb}」タブで個体を登録してください',
    'plan_need_both_sex' => 'オスとメスの両方が必要です',
    'plan_need_both_sex_hint' => '現在: オス{m}羽、メス{f}羽',
    'plan_all_pairs_too_close'=>'組める組がありません', 'plan_target_pairs_too_close' => '倫理基準を満たすペアがありません',
    'bp_goal_produce' => '{name}を生産',

    // 多世代計画キー
    'bp_gene_analysis' => '遺伝子分析',
    'bp_generations_needed' => '必要世代数',
    'bp_missing_genes' => '不足遺伝子',
    'bp_gene_absent' => '未保有（導入が必要）',
    'bp_gene_unknown' => '分からない（この座位が「{ui:unknown}」の個体が居る。試し交配か記録で確かめる）',
    'bp_unknown_assumed_wild' => '{loci}: 遺伝子型が不明 — この確率は野生型と仮定した値',
    'plan_new_bird_has_too' => '手持ちにもあるが、いまのペアからは出ない（迎える個体も、この遺伝子を持っていること）', 'bp_in_stock_needs_gen' => '手持ちにあるが、いまのペアからは出ない（間に1世代以上が必要）',
    'bp_raise_carriers' => '{gene}を持つ子を残す',
    'bp_one_gen_possible' => '1世代で作出可能！',
    'bp_final_generation' => '最終世代（目標作出）',
    'bp_generation_n' => '第{n}世代',
    'bp_goal' => '目標',
    'bp_need_new_bird' => 'この遺伝子を持つ個体の導入が必要',
    'bp_introduce_gene' => '{gene}遺伝子を導入',
    'bp_breeding_plan' => '{name}の配合計画',
    'bp_open_in_familymap' => '「{ui:tab_family}」で開く',

    // 組み合わせ分析
    'bp_combination_needed' => '遺伝子の組み合わせが必要',

    // 近親交配回避
        'plan_kin_half_siblings' => '最終世代の組は、{ui:kin_half_siblings}にあたる近さです（F={f}%）。新しい血統の導入を検討してください。',
    'plan_kin_related' => '最終世代は血縁のある個体どうしの交配（F={f}%）になります。新しい血統の導入を検討してください。',

    // ============================================================
    // 交配シナリオ翻訳キー
    // ============================================================
    'pf_breeding_scenario' => '交配シナリオ',
    'pf_required_genes' => '必要な遺伝子',
    'pf_phase_label' => 'フェーズ {n}',
    
    // 個体表現
    'pf_free_male' => 'この変異を持たないオス',
    'pf_free_female' => 'この変異を持たないメス',
    'pf_expressing' => '発現個体',
    'pf_expressing_female' => '発現しているメス',
    'pf_wildtype' => '野生型',
    'pf_sf_individual' => '{SF}個体',
    'pf_caution_lookalike' => '{bird}: {colour:green}系のこの羽色は、{locus:dark}・{locus:violet}が「{value}」の個体と「{to}」の個体とでほとんど同じに見えます。この確率は「{value}」の個体（両親の記録か試し交配で確かめた個体）での値です。「{to}」の個体なら結果が変わります。',
    'pf_split_male' => 'スプリットのオス',
            'pf_all_required_genes' => '全必要遺伝子を保有',

    // フェーズタイトル
    'pf_scenario_wildtype' => '野生型の繁殖',
    'pf_scenario_wildtype_desc' => '追加の遺伝子は不要です',
    
    // SLR（伴性劣性）シナリオ
    'pf_scenario_slr_phase1' => '{gene}のスプリットのオスを作出',
    'pf_scenario_slr_phase2' => '{gene}発現個体を作出',
        
    // 優性シナリオ
    'pf_scenario_dom_phase1' => '{gene} {DF}個体を作出',
    
    // 単純シナリオ
    'pf_scenario_simple' => '直接交配',
    
    // AR（常染色体劣性）シナリオ
    'pf_scenario_ar_phase1' => '{gene}スプリットを作出',
    'pf_result_split'=>'{gene}のスプリットが出る割合: 全体 {p}%（オスのうち {m}%、メスのうち {f}%）', 'pf_scenario_ar_phase2' => '{gene}をホモ化して作出',
        
    // 複数遺伝子シナリオ
    'pf_phase_final_desc' => '全ての遺伝子を持つ個体同士を交配し、目標を作出します',
    // 現実的な市場シナリオ（発現個体から開始）
            'pf_phase_n_final' => '目標の作出',
    'pf_acquire_and_cross_desc' => '{gene1}発現個体と{gene2}発現個体を入手して交配',
    'pf_cross_expressing' => '発現個体同士を交配',
    'pf_expressing_trait' => '{gene}発現',
    'pf_offspring_carry_both' => '子の中に{gene1}と{gene2}の両方を受け継ぐ個体が出ます（割合は計画の検算を参照）',
    'pf_add_expressing_desc' => '前世代の個体に{gene}発現個体を交配',
    'pf_some_carry_genes' => '子の一部が{genes}を保有',
    'pf_add_gene_to_line' => '{gene}を追加',
    'pf_carrying_genes' => '{genes}保有',
    'pf_final_cross' => '最終交配',
        'pf_final_note' => '劣性の変異は、父と母から1つずつ受け継いだ子に現れます。伴性の劣性の変異は、メスなら父からの1つで現れます。優性の変異は、どちらか一方からの1つで現れます','pf_final_double'=>'この目標には2因子の変異（{loci}）が入ります。2因子は、父と母の両方から1つずつ受け継いだ子にだけ現れます',
        'pf_caution_two_alleles' => '目標には、{a} と {b} が1つずつ要ります。前の世代の子はどちらか1つしか持たず、見た目では見分けられません。同じ側どうしの組からは目標が出ないので、{color_a}から始める系統と{color_b}から始める系統を別々に作り、最後に掛け合わせてください',
    'pf_caution_alike' => '見た目が同じ子のうち、この遺伝子型なのは {shares} だけです。見た目では選べないので、試し交配で確かめてから使ってください',
    'pf_note_early' => 'この組の子に、もう目標の色が {p}% 出ます。出れば、残りの手順は要りません',
    'pf_caution_siblings' => '1つの系統だけで進めると、この組は{ui:kin_full_siblings}どうしになり、近交係数が {f}%（「{ui:tab_health}」では「{risk}」）になります。同じ手順を血縁の無い別の系統でも進め、それぞれの子を掛けてください',
    'pf_lineage_advice' => '近親交配を避けるヒント: 父方と母方の2系統を別々に作り、最後の交配で合流させると、近い血縁の組（{ui:kin_full_siblings} / {ui:kin_cousins}）を避けられます。',

    // 計画済み個体
    
    // 市場入手性
        'pf_avail_note_difficult' => '以下の羽色は希少で入手に時間を要する場合があります',
    'pf_avail_note_normal'=>'専門のブリーダーで手に入りますが、待つことがあります',
    'pf_avail_badge_difficult' => '入手困難',
    'pf_avail_badge_normal' => 'やや希少',
        'pf_avail_note_unknown' => '次の羽色は、入手しやすさの資料がありません（入手しやすいという意味ではありません）',
    'pf_avail_badge_unknown' => '入手しやすさ不明',

    // Phase Inference Display (i18n compliant)

],

// ============================================================
// 英語 (English)
// ============================================================
'en' => [
    'pf_prev_gen_carrier' => 'Carrier from the previous generation',
    'pf_multi_carrier' => 'Bird carrying all required mutations',
    'pf_multi_carrier_or_expressing' => 'Bird carrying all required mutations (visual is fine too)',
        // Step titles

    // Parent descriptions

    // Result descriptions

    // Warnings
            
    // Errors
    
    // Other
    'pf_estimated_gen' => 'Generations in this plan',

    // ============================================================
    // BreedingPlanner translation keys
    // ============================================================
    'bp_production_plan' => 'Production plan: {name}',
    'bp_probability' => 'Probability',
        'bp_estimated' => 'Est.',
    'bp_optimal_pair' => 'Optimal pair',
    'bp_possible' => 'Possible',
    'bp_ethics_standard' => 'Warning',
    'bp_ethics_description' => 'This plan contains a pair that breaks the ethics limit (inbreeding coefficient of {F_LIMIT}% or more is not allowed). Close relatives may produce more weak or non-viable chicks (inbreeding depression)',
    'bp_select_target' => 'Please select a target trait',
            'plan_no_birds_hint' => 'Register birds in the "{ui:tab_birddb}" tab first',
    'plan_need_both_sex' => 'Both males and females are required',
    'plan_need_both_sex_hint' => 'Current: males {m}, females {f}',
    'plan_all_pairs_too_close'=>'No pair can be bred', 'plan_target_pairs_too_close' => 'No pairs meet ethical standards',
    'bp_goal_produce' => 'Produce {name}',

    // Multi-generation planning keys
    'bp_gene_analysis' => 'Gene Analysis',
    'bp_generations_needed' => 'Generations needed',
    'bp_missing_genes' => 'Missing genes',
    'bp_gene_absent' => 'absent (need to introduce)',
    'bp_gene_unknown' => 'not known — some birds have this locus recorded as “{ui:unknown}” (check by test breeding or records)',
    'bp_unknown_assumed_wild' => '{loci}: genotype unknown — this probability assumes wild type',
    'plan_new_bird_has_too' => 'in stock, but no current pair can produce it (the bird you bring in must carry it too)', 'bp_in_stock_needs_gen' => 'in stock, but no current pair can produce it (needs a generation in between)',
    'bp_raise_carriers' => 'Keep offspring that carry {gene}',
    'bp_one_gen_possible' => 'Can be produced in 1 generation!',
    'bp_final_generation' => 'Final Generation (Target)',
    'bp_generation_n' => 'Generation {n}',
    'bp_goal' => 'Goal',
    'bp_need_new_bird' => 'Need to acquire bird with this gene',
    'bp_introduce_gene' => 'Introduce {gene} gene',
    'bp_breeding_plan' => 'Breeding plan: {name}',
    'bp_open_in_familymap' => 'Open in {ui:tab_family}',

    // Combination analysis
    'bp_combination_needed' => 'Gene combination needed',

    // Inbreeding avoidance
        'plan_kin_half_siblings' => 'The final pairing is as close as {ui:kin_half_siblings} (F={f}%). Consider introducing new bloodlines.',
    'plan_kin_related' => 'The final generation will be a mating between related birds (F={f}%). Consider introducing new bloodlines.',

    // ============================================================
    // Breeding Scenario Translation Keys
    // ============================================================
    'pf_breeding_scenario' => 'Breeding Scenario',
    'pf_required_genes' => 'Required Genes',
    'pf_phase_label' => 'Phase {n}',
    
    // Individual descriptions
    'pf_free_male' => 'A male without this mutation',
    'pf_free_female' => 'A female without this mutation',
    'pf_expressing' => 'Expressing individual',
    'pf_expressing_female' => 'Expressing female',
    'pf_wildtype' => 'Wild type',
    'pf_sf_individual' => '{SF} individual',
    'pf_caution_lookalike' => '{bird}: in the {colour:green} series this colour looks practically the same with {locus:dark} and {locus:violet} {value} as with {to}. The percentage is for a {value} bird (known from its parents or from a test breeding). With a {to} bird the result is different.',
    'pf_split_male' => 'Split male',
            'pf_all_required_genes' => 'Carrying all required genes',

    // Phase titles
    'pf_scenario_wildtype' => 'Wild Type Breeding',
    'pf_scenario_wildtype_desc' => 'No additional genes required',
    
    // SLR scenarios
    'pf_scenario_slr_phase1' => 'Create split {gene} male',
    'pf_scenario_slr_phase2' => 'Produce expressing {gene}',
        
    // Dominant scenarios
    'pf_scenario_dom_phase1' => 'Create {gene} {DF} individual',
    
    // Simple scenarios
    'pf_scenario_simple' => 'Direct Cross',
    
    // AR scenarios
    'pf_scenario_ar_phase1' => 'Create {gene} splits',
    'pf_result_split'=>'Chance of a split for {gene}: {p}% of all chicks ({m}% of cocks, {f}% of hens)', 'pf_scenario_ar_phase2' => 'Fix {gene} to homozygous',
        
    // Multi-gene scenarios
    'pf_phase_final_desc' => 'Cross individuals carrying all required genes to produce target',
    // Realistic market scenario (start from expressing birds)
            'pf_phase_n_final' => 'Produce Target',
    'pf_acquire_and_cross_desc' => 'Acquire {gene1} and {gene2} expressing birds and cross',
    'pf_cross_expressing' => 'Cross expressing birds',
    'pf_expressing_trait' => '{gene} expressing',
    'pf_offspring_carry_both' => 'Some offspring inherit both {gene1} and {gene2} (see the plan check for the share)',
    'pf_add_expressing_desc' => 'Cross previous generation with {gene} expressing bird',
    'pf_some_carry_genes' => 'Some offspring carry {genes}',
    'pf_add_gene_to_line' => 'Add {gene}',
    'pf_carrying_genes' => 'Carrying {genes}',
    'pf_final_cross' => 'Final cross',
        'pf_final_note' => 'A recessive mutation shows when the bird receives it from both parents. A sex-linked recessive shows in a hen with one copy from her sire. A dominant mutation shows with one copy from either parent','pf_final_double'=>'This target needs a double factor ({loci}). A bird is double factor only when it receives one copy from each parent',
        'pf_caution_two_alleles' => 'The target needs one {a} and one {b}. Chicks of the previous generation carry only one of them and look alike, and two carriers of the same allele never give the target. Build one line from {color_a} and another from {color_b}, and join them in this pairing',
    'pf_caution_alike' => 'Among chicks that look the same, only {shares} have this genotype. Looks cannot pick them out, so confirm by a test breeding before using them',
    'pf_note_early' => 'This pair already gives the target colour in {p}% of its chicks. If one appears, the remaining steps are not needed',
    'pf_caution_siblings' => 'If you follow only one line, this pair will be {ui:kin_full_siblings}: inbreeding coefficient {f}%, which is "{risk}" in "{ui:tab_health}". Run the same steps in a second, unrelated line and pair one chick from each',
    'pf_lineage_advice' => 'Inbreeding avoidance tip: Build 2 separate lineages (sire line and dam line) and join them only in the final pairing to avoid close pairs ({ui:kin_full_siblings} / {ui:kin_cousins}).',

    // Planned bird
    
    // Market availability
        'pf_avail_note_difficult' => 'The following colors are rare and may take time to acquire',
    'pf_avail_note_normal'=>'Available from specialist breeders, sometimes with a wait',
    'pf_avail_badge_difficult' => 'Hard to get',
    'pf_avail_badge_normal' => 'Uncommon',
        'pf_avail_note_unknown' => 'There is no information on how easy the following colors are to obtain (this does not mean that they are easy to get)',
    'pf_avail_badge_unknown' => 'Availability unknown',

    // Phase Inference Display (i18n compliant)

],

// ============================================================
// ドイツ語 (German)
// ============================================================
'de' => [
    'pf_prev_gen_carrier' => 'Träger aus der vorherigen Generation',
    'pf_multi_carrier' => 'Vogel mit allen benötigten Mutationen',
    'pf_multi_carrier_or_expressing' => 'Vogel mit allen benötigten Mutationen (auch sichtbar)',
        // Schritttitel

    // Elternbeschreibungen

    // Ergebnisbeschreibungen

    // Warnungen
            
    // Fehler
    
    // Sonstiges
    'pf_estimated_gen' => 'Generationen dieses Plans',

    // BreedingPlanner
    'bp_production_plan' => 'Produktionsplan: {name}',
    'bp_probability' => 'Wahrscheinlichkeit',
        'bp_estimated' => 'Gesch.',
    'bp_optimal_pair' => 'Optimales Paar',
    'bp_possible' => 'Möglich',
    'bp_ethics_standard' => 'Warnung',
    'bp_ethics_description' => 'Der Plan enthält ein Paar, das gegen die Ethikgrenze verstößt (Inzuchtkoeffizient ab {F_LIMIT}% ist nicht erlaubt). Nahe Verwandte können mehr schwache oder nicht lebensfähige Jungvögel haben (Inzuchtdepression)',

    // Mehrgenerationenplanung
    'bp_gene_analysis' => 'Genanalyse',
    'bp_generations_needed' => 'Benötigte Generationen',
    'bp_missing_genes' => 'Fehlende Gene',
    'bp_gene_absent' => 'fehlt (Einführung erforderlich)',
    'bp_gene_unknown' => 'nicht bekannt — bei einigen Vögeln ist dieser Locus als „{ui:unknown}“ eingetragen (durch Testverpaarung oder Aufzeichnungen klären)',
    'bp_unknown_assumed_wild' => '{loci}: Genotyp unbekannt — diese Wahrscheinlichkeit nimmt den Wildtyp an',
    'plan_new_bird_has_too' => 'im Bestand, aber kein aktuelles Paar kann es hervorbringen (auch der neue Vogel muss es tragen)', 'bp_in_stock_needs_gen' => 'im Bestand, aber kein aktuelles Paar kann es hervorbringen (Zwischengeneration nötig)',
    'bp_raise_carriers' => 'Nachkommen behalten, die {gene} tragen',
    'bp_one_gen_possible' => 'Kann in 1 Generation produziert werden!',
    'bp_final_generation' => 'Letzte Generation (Ziel)',
    'bp_generation_n' => 'Generation {n}',
    'bp_goal' => 'Ziel',
    'bp_need_new_bird' => 'Vogel mit diesem Gen benötigt',
    'bp_introduce_gene' => '{gene}-Gen einführen',
    'bp_breeding_plan' => 'Zuchtplan: {name}',
    'bp_open_in_familymap' => 'In {ui:tab_family} öffnen',

    // Kombinationsanalyse
    'bp_combination_needed' => 'Genkombination erforderlich',

    // Inzuchtvermeidung
        'plan_kin_half_siblings' => 'Die letzte Verpaarung ist so nah wie {ui:kin_half_siblings} (F={f}%). Erwägen Sie die Einführung neuer Blutlinien.',
    'plan_kin_related' => 'Die letzte Generation entsteht aus einer Verpaarung verwandter Vögel (F={f}%). Erwägen Sie die Einführung neuer Blutlinien.',

    // Zucht-Szenario
    'pf_breeding_scenario' => 'Zuchtszenario',
    'pf_required_genes' => 'Benötigte Gene',
    'pf_phase_label' => 'Phase {n}',
        'pf_free_male' => 'Ein Männchen ohne diese Mutation',
    'pf_free_female' => 'Ein Weibchen ohne diese Mutation',
    'pf_expressing' => 'Exprimierendes Tier',
    'pf_expressing_female' => 'Exprimierendes Weibchen',
    'pf_wildtype' => 'Wildtyp',
    'pf_sf_individual' => '{SF}-Tier',
    'pf_caution_lookalike' => '{bird}: In der {colour:green}-Reihe sieht diese Farbe mit {locus:dark} und {locus:violet} {value} praktisch genauso aus wie mit {to}. Die Prozentangabe gilt für einen Vogel mit {value} (bekannt durch die Eltern oder eine Testverpaarung). Bei einem Vogel mit {to} ist das Ergebnis anders.',
    'pf_split_male' => 'Spalt-Männchen',
            'pf_all_required_genes' => 'Trägt alle benötigten Gene',
    'pf_scenario_wildtype' => 'Wildtyp-Zucht',
    'pf_scenario_wildtype_desc' => 'Keine zusätzlichen Gene erforderlich',
        'pf_scenario_slr_phase1' => 'Spalt-{gene}-Männchen erzeugen',
    'pf_scenario_slr_phase2' => '{gene}-Exprimierende erzeugen',
            'pf_scenario_dom_phase1' => '{gene}-{DF}-Tier erzeugen',
        'pf_scenario_simple' => 'Direkte Kreuzung',
        'pf_scenario_ar_phase1' => '{gene}-Spalt erzeugen',
    'pf_result_split'=>'Chance auf einen Spalter für {gene}: {p}% aller Küken ({m}% der Hähne, {f}% der Hennen)', 'pf_scenario_ar_phase2' => '{gene} homozygot fixieren',
            'pf_phase_final_desc' => 'Tiere mit allen benötigten Genen kreuzen, um das Ziel zu erzeugen',
    // Realistische Marktszenarien (Start mit exprimierenden Tieren)
            'pf_phase_n_final' => 'Zielerzeugung',
    'pf_acquire_and_cross_desc' => '{gene1}- und {gene2}-exprimierende Tiere beschaffen und kreuzen',
    'pf_cross_expressing' => 'Exprimierende Tiere kreuzen',
    'pf_expressing_trait' => '{gene} exprimierend',
    'pf_offspring_carry_both' => 'Ein Teil der Nachkommen erbt sowohl {gene1} als auch {gene2} (Anteil siehe Prüfung des Plans)',
    'pf_add_expressing_desc' => 'Vorgeneration mit {gene}-exprimierendem Tier kreuzen',
    'pf_some_carry_genes' => 'Einige Nachkommen tragen {genes}',
    'pf_add_gene_to_line' => '{gene} hinzufügen',
    'pf_carrying_genes' => 'Trägt {genes}',
    'pf_final_cross' => 'Finale Kreuzung',
        'pf_final_note' => 'Rezessive Mutationen zeigen sich, wenn beide Eltern sie vererben. Geschlechtsgebunden rezessive zeigen sich bei Hennen mit einer Kopie vom Vater. Dominante zeigen sich mit einer Kopie von einem Elternteil','pf_final_double'=>'Dieses Ziel braucht einen Doppelfaktor ({loci}). Doppelfaktorig ist ein Vogel nur, wenn er von beiden Eltern je eine Kopie erhält',
        'pf_caution_two_alleles' => 'Das Ziel braucht je ein {a} und ein {b}. Junge der vorigen Generation tragen nur eines davon und sehen gleich aus; zwei Träger desselben Allels ergeben das Ziel nie. Bauen Sie eine Linie aus {color_a} und eine aus {color_b} auf und verbinden Sie sie hier',
    'pf_caution_alike' => 'Unter gleich aussehenden Jungen haben nur {shares} diesen Genotyp. Am Aussehen sind sie nicht zu erkennen: vor dem Einsatz durch eine Testverpaarung prüfen',
    'pf_note_early' => 'Schon dieses Paar bringt die Zielfarbe bei {p}% der Jungen. Erscheint sie, entfallen die übrigen Schritte',
    'pf_caution_siblings' => 'Mit nur einer Linie wären das {ui:kin_full_siblings}: Inzuchtkoeffizient {f}%, laut „{ui:tab_health}“: „{risk}“. Führen Sie dieselben Schritte in einer zweiten, nicht verwandten Linie durch und verpaaren Sie je ein Junges',
    'pf_lineage_advice' => 'Inzuchtvermeidung: Bauen Sie 2 getrennte Linien (Vater- und Mutterlinie) auf und führen Sie sie erst bei der letzten Verpaarung zusammen, um nahe Verpaarungen ({ui:kin_full_siblings} / {ui:kin_cousins}) zu vermeiden.',
    
    // Marktverfügbarkeit
        'pf_avail_note_difficult' => 'Die folgenden Farben sind selten und können Zeit zum Erwerben benötigen',
    'pf_avail_note_normal'=>'Bei spezialisierten Züchtern erhältlich, teils mit Wartezeit',
    'pf_avail_badge_difficult' => 'Schwer erhältlich',
    'pf_avail_badge_normal' => 'Eher selten',
        'pf_avail_note_unknown' => 'Für diese Farben liegen keine Angaben zur Verfügbarkeit vor (das heißt nicht, dass sie leicht erhältlich sind)',
    'pf_avail_badge_unknown' => 'Verfügbarkeit unbekannt',

    // Phase Inference Display (i18n compliant)

    'bp_select_target' => 'Bitte ein Zielmerkmal auswählen',
            'plan_no_birds_hint' => 'Registrieren Sie zuerst Vögel im Tab „{ui:tab_birddb}“',
    'plan_need_both_sex' => 'Es werden sowohl Männchen als auch Weibchen benötigt',
    'plan_need_both_sex_hint' => 'Aktuell: {m} Männchen, {f} Weibchen',
    'plan_all_pairs_too_close'=>'Kein Paar kann verpaart werden', 'plan_target_pairs_too_close' => 'Kein Paar erfüllt die ethischen Standards',
    'bp_goal_produce' => '{name} erzeugen',
],

// ============================================================
// フランス語 (French)
// ============================================================
'fr' => [
    'pf_prev_gen_carrier' => 'Porteur de la génération précédente',
    'pf_multi_carrier' => 'Oiseau portant toutes les mutations requises',
    'pf_multi_carrier_or_expressing' => 'Oiseau portant toutes les mutations requises (exprimées ou non)',
        // Titres des étapes

    // Descriptions des parents

    // Descriptions des résultats

    // Avertissements
            
    // Erreurs
    
    // Autre
    'pf_estimated_gen' => 'Générations de ce plan',

    // BreedingPlanner
    'bp_production_plan' => 'Plan de production : {name}',
    'bp_probability' => 'Probabilité',
        'bp_estimated' => 'Est.',
    'bp_optimal_pair' => 'Paire optimale',
    'bp_possible' => 'Possible',
    'bp_ethics_standard' => 'Avertissement',
    'bp_ethics_description' => 'Ce plan contient un couple qui dépasse la limite éthique (coefficient de consanguinité de {F_LIMIT}% ou plus interdit). Des parents proches peuvent donner plus de jeunes faibles ou non viables (dépression de consanguinité)',

    // Planification multi-génération
    'bp_gene_analysis' => 'Analyse Génétique',
    'bp_generations_needed' => 'Générations nécessaires',
    'bp_missing_genes' => 'Gènes manquants',
    'bp_gene_absent' => 'absent (introduction nécessaire)',
    'bp_gene_unknown' => 'inconnu — ce locus est noté « {ui:unknown} » chez certains oiseaux (à vérifier par un croisement test ou les registres)',
    'bp_unknown_assumed_wild' => '{loci} : génotype inconnu — cette probabilité suppose le type sauvage',
    'plan_new_bird_has_too' => 'présent dans l\'élevage, mais aucun couple actuel ne peut le produire (le nouvel oiseau doit le porter aussi)', 'bp_in_stock_needs_gen' => 'présent dans l\'élevage, mais aucun couple actuel ne peut le produire (une génération intermédiaire est nécessaire)',
    'bp_raise_carriers' => 'Garder les jeunes porteurs : {gene}',
    'bp_one_gen_possible' => 'Productible en 1 génération!',
    'bp_final_generation' => 'Génération Finale (Objectif)',
    'bp_generation_n' => 'Génération {n}',
    'bp_goal' => 'Objectif',
    'bp_need_new_bird' => 'Besoin d\'acquérir un oiseau avec ce gène',
    'bp_introduce_gene' => 'Introduire le gène {gene}',
    'bp_breeding_plan' => 'Plan d’élevage : {name}',
    'bp_open_in_familymap' => 'Ouvrir dans {ui:tab_family}',

    // Analyse de combinaison
    'bp_combination_needed' => 'Combinaison génétique nécessaire',

    // Évitement de la consanguinité
        'plan_kin_half_siblings' => 'Le dernier accouplement est aussi proche que {ui:kin_half_siblings} (F={f}%). Envisagez d’introduire de nouvelles lignées.',
    'plan_kin_related' => 'La dernière génération sera un accouplement entre oiseaux apparentés (F={f}%). Envisagez d\'introduire de nouvelles lignées.',

    // Scénario d'élevage
    'pf_breeding_scenario' => 'Scénario d\'élevage',
    'pf_required_genes' => 'Gènes requis',
    'pf_phase_label' => 'Phase {n}',
        'pf_free_male' => 'Un mâle sans cette mutation',
    'pf_free_female' => 'Une femelle sans cette mutation',
    'pf_expressing' => 'Individu exprimant',
    'pf_expressing_female' => 'Femelle exprimant',
    'pf_wildtype' => 'Type sauvage',
    'pf_sf_individual' => 'Individu {SF}',
    'pf_caution_lookalike' => '{bird} : dans la série {colour:green}, cette couleur paraît pratiquement identique avec {locus:dark} et {locus:violet} {value} et avec {to}. Le pourcentage vaut pour un oiseau {value} (connu par ses parents ou par un croisement test). Avec un oiseau {to}, le résultat est différent.',
    'pf_split_male' => 'Mâle porteur',
            'pf_all_required_genes' => 'Portant tous les gènes requis',
    'pf_scenario_wildtype' => 'Élevage type sauvage',
    'pf_scenario_wildtype_desc' => 'Aucun gène supplémentaire requis',
        'pf_scenario_slr_phase1' => 'Créer mâle porteur {gene}',
    'pf_scenario_slr_phase2' => 'Produire {gene} exprimant',
            'pf_scenario_dom_phase1' => 'Créer individu {DF} {gene}',
        'pf_scenario_simple' => 'Croisement direct',
        'pf_scenario_ar_phase1' => 'Créer porteurs {gene}',
    'pf_result_split'=>'Chance d\'obtenir un porteur du gène {gene} : {p}% des jeunes ({m}% des mâles, {f}% des femelles)', 'pf_scenario_ar_phase2' => 'Fixer {gene} en homozygote',
            'pf_phase_final_desc' => 'Croiser les individus portant tous les gènes requis pour produire l\'objectif',
    // Scénarios de marché réalistes (commencer avec des individus exprimants)
            'pf_phase_n_final' => 'Production de l\'objectif',
    'pf_acquire_and_cross_desc' => 'Acquérir et croiser des individus exprimant {gene1} et {gene2}',
    'pf_cross_expressing' => 'Croiser des individus exprimants',
    'pf_expressing_trait' => '{gene} exprimant',
    'pf_offspring_carry_both' => 'Une partie des descendants hérite des deux gènes, {gene1} et {gene2} (proportion : voir la vérification du plan)',
    'pf_add_expressing_desc' => 'Croiser la génération précédente avec un individu exprimant {gene}',
    'pf_some_carry_genes' => 'Certains descendants portent {genes}',
    'pf_add_gene_to_line' => 'Ajouter {gene}',
    'pf_carrying_genes' => 'Porteur : {genes}',
    'pf_final_cross' => 'Croisement final',
        'pf_final_note' => 'Une mutation récessive apparaît si les deux parents la transmettent. Liée au sexe et récessive, elle apparaît chez la femelle avec une seule copie du père. Dominante, une copie d’un seul parent suffit','pf_final_double'=>'Cette cible demande un double facteur ({loci}). Un oiseau n’est double facteur que s’il reçoit une copie de chaque parent',
        'pf_caution_two_alleles' => 'L’objectif demande un {a} et un {b}. Les jeunes de la génération précédente n’en portent qu’un et se ressemblent ; deux porteurs du même allèle ne donnent jamais l’objectif. Formez une lignée à partir de la couleur {color_a} et une autre à partir de la couleur {color_b}, puis réunissez-les ici',
    'pf_caution_alike' => 'Parmi les jeunes d’aspect identique, seuls {shares} ont ce génotype. L’aspect ne permet pas de les choisir : confirmez par un croisement test avant de les utiliser',
    'pf_note_early' => 'Ce couple donne déjà la couleur visée chez {p}% des jeunes. Si elle apparaît, les étapes restantes sont inutiles',
    'pf_caution_siblings' => 'Avec une seule lignée, ce couple serait {ui:kin_full_siblings} : consanguinité de {f}%, « {risk} » selon « {ui:tab_health} ». Suivez les mêmes étapes dans une seconde lignée non apparentée et accouplez un jeune de chacune',
    'pf_lineage_advice' => 'Évitement de la consanguinité : créez 2 lignées séparées (paternelle et maternelle) et ne les réunissez qu’au dernier accouplement pour éviter les couples proches ({ui:kin_full_siblings} / {ui:kin_cousins}).',
    
    // Disponibilité sur le marché
        'pf_avail_note_difficult' => 'Les couleurs suivantes sont rares et peuvent nécessiter du temps pour les acquérir',
    'pf_avail_note_normal'=>'Disponible chez des éleveurs spécialisés, parfois avec un délai',
    'pf_avail_badge_difficult' => 'Difficile à obtenir',
    'pf_avail_badge_normal' => 'Peu courant',
        'pf_avail_note_unknown' => 'Aucune information sur la disponibilité de ces couleurs (cela ne signifie pas qu’elles sont faciles à obtenir)',
    'pf_avail_badge_unknown' => 'Disponibilité inconnue',

    // Phase Inference Display (i18n compliant)

    'bp_select_target' => 'Veuillez sélectionner un trait cible',
            'plan_no_birds_hint' => 'Enregistrez d’abord des oiseaux dans l’onglet « {ui:tab_birddb} »',
    'plan_need_both_sex' => 'Il faut à la fois des mâles et des femelles',
    'plan_need_both_sex_hint' => 'Actuellement : mâles {m}, femelles {f}',
    'plan_all_pairs_too_close'=>'Aucun couple ne peut être formé', 'plan_target_pairs_too_close' => 'Aucune paire ne respecte les normes éthiques',
    'bp_goal_produce' => 'Produire {name}',
],

// ============================================================
// イタリア語 (Italian)
// ============================================================
'it' => [
    'pf_prev_gen_carrier' => 'Portatore della generazione precedente',
    'pf_multi_carrier' => 'Uccello con tutte le mutazioni richieste',
    'pf_multi_carrier_or_expressing' => 'Uccello con tutte le mutazioni richieste (anche visibili)',
        // Titoli dei passaggi

    // Descrizioni dei genitori

    // Descrizioni dei risultati

    // Avvertenze
            
    // Errori
    
    // Altro
    'pf_estimated_gen' => 'Generazioni di questo piano',

    // BreedingPlanner
    'bp_production_plan' => 'Piano di produzione: {name}',
    'bp_probability' => 'Probabilità',
        'bp_estimated' => 'Stim.',
    'bp_optimal_pair' => 'Coppia ottimale',
    'bp_possible' => 'Possibile',
    'bp_ethics_standard' => 'Avvertimento',
    'bp_ethics_description' => 'Il piano contiene una coppia che supera il limite etico (coefficiente di consanguineità pari o superiore a {F_LIMIT}% vietato). Parenti stretti possono dare più piccoli deboli o non vitali (depressione da consanguineità)',

    // Pianificazione multi-generazione
    'bp_gene_analysis' => 'Analisi Genetica',
    'bp_generations_needed' => 'Generazioni necessarie',
    'bp_missing_genes' => 'Geni mancanti',
    'bp_gene_absent' => 'assente (introduzione necessaria)',
    'bp_gene_unknown' => 'non noto — in alcuni soggetti questo locus è registrato come «{ui:unknown}» (verificare con un accoppiamento di prova o con i registri)',
    'bp_unknown_assumed_wild' => '{loci}: genotipo sconosciuto — questa probabilità presuppone il tipo selvatico',
    'plan_new_bird_has_too' => 'presente nell\'allevamento, ma nessuna coppia attuale può produrlo (deve portarlo anche il nuovo uccello)', 'bp_in_stock_needs_gen' => 'presente nell\'allevamento, ma nessuna coppia attuale può produrlo (serve una generazione intermedia)',
    'bp_raise_carriers' => 'Tenere i piccoli portatori di {gene}',
    'bp_one_gen_possible' => 'Producibile in 1 generazione!',
    'bp_final_generation' => 'Generazione Finale (Obiettivo)',
    'bp_generation_n' => 'Generazione {n}',
    'bp_goal' => 'Obiettivo',
    'bp_need_new_bird' => 'Necessario acquisire uccello con questo gene',
    'bp_introduce_gene' => 'Introdurre gene {gene}',
    'bp_breeding_plan' => 'Piano di allevamento: {name}',
    'bp_open_in_familymap' => 'Apri in {ui:tab_family}',

    // Analisi combinazione
    'bp_combination_needed' => 'Combinazione genetica necessaria',

    // Evitare la consanguineità
        'plan_kin_half_siblings' => 'L’ultimo accoppiamento è vicino come {ui:kin_half_siblings} (F={f}%). Considerare l’introduzione di nuove linee di sangue.',
    'plan_kin_related' => 'L\'ultima generazione sarà un accoppiamento tra soggetti imparentati (F={f}%). Considerare l\'introduzione di nuove linee di sangue.',

    // Scenario di allevamento
    'pf_breeding_scenario' => 'Scenario di allevamento',
    'pf_required_genes' => 'Geni richiesti',
    'pf_phase_label' => 'Fase {n}',
        'pf_free_male' => 'Un maschio senza questa mutazione',
    'pf_free_female' => 'Una femmina senza questa mutazione',
    'pf_expressing' => 'Individuo esprimente',
    'pf_expressing_female' => 'Femmina esprimente',
    'pf_wildtype' => 'Tipo selvatico',
    'pf_sf_individual' => 'Individuo {SF}',
    'pf_caution_lookalike' => '{bird}: nella serie {colour:green} questo colore appare praticamente uguale con {locus:dark} e {locus:violet} {value} e con {to}. La percentuale vale per un soggetto {value} (noto dai genitori o da un accoppiamento di prova). Con un soggetto {to} il risultato è diverso.',
    'pf_split_male' => 'Maschio portatore',
            'pf_all_required_genes' => 'Portando tutti i geni richiesti',
    'pf_scenario_wildtype' => 'Allevamento tipo selvatico',
    'pf_scenario_wildtype_desc' => 'Nessun gene aggiuntivo richiesto',
        'pf_scenario_slr_phase1' => 'Creare maschio portatore {gene}',
    'pf_scenario_slr_phase2' => 'Produrre {gene} esprimente',
            'pf_scenario_dom_phase1' => 'Creare individuo {DF} {gene}',
        'pf_scenario_simple' => 'Incrocio diretto',
        'pf_scenario_ar_phase1' => 'Creare portatori {gene}',
    'pf_result_split'=>'Probabilità di un portatore di {gene}: {p}% dei piccoli ({m}% dei maschi, {f}% delle femmine)', 'pf_scenario_ar_phase2' => 'Fissare {gene} in omozigote',
            'pf_phase_final_desc' => 'Incrociare individui con tutti i geni richiesti per produrre l\'obiettivo',
    // Scenari di mercato realistici (iniziare con individui esprimenti)
            'pf_phase_n_final' => 'Produzione dell\'obiettivo',
    'pf_acquire_and_cross_desc' => 'Acquisire e incrociare individui che esprimono {gene1} e {gene2}',
    'pf_cross_expressing' => 'Incrociare individui esprimenti',
    'pf_expressing_trait' => '{gene} esprimente',
    'pf_offspring_carry_both' => 'Una parte dei discendenti eredita sia {gene1} sia {gene2} (per la quota vedere la verifica del piano)',
    'pf_add_expressing_desc' => 'Incrociare la generazione precedente con un individuo che esprime {gene}',
    'pf_some_carry_genes' => 'Alcuni discendenti portano {genes}',
    'pf_add_gene_to_line' => 'Aggiungere {gene}',
    'pf_carrying_genes' => 'Portatore di {genes}',
    'pf_final_cross' => 'Incrocio finale',
        'pf_final_note' => 'Una mutazione recessiva appare se la trasmettono entrambi i genitori. Se è legata al sesso, nella femmina basta una copia dal padre. Se è dominante, basta una copia da un genitore','pf_final_double'=>'Questo obiettivo richiede un doppio fattore ({loci}). Un soggetto è doppio fattore solo se riceve una copia da ciascun genitore',
        'pf_caution_two_alleles' => 'L’obiettivo richiede un {a} e un {b}. I piccoli della generazione precedente ne portano solo uno e sono uguali alla vista; due portatori dello stesso allele non danno mai l’obiettivo. Crea una linea da {color_a} e una da {color_b} e uniscile qui',
    'pf_caution_alike' => 'Tra i piccoli dall’aspetto identico, solo {shares} hanno questo genotipo. L’aspetto non basta per sceglierli: verificali con un accoppiamento di prova prima di usarli',
    'pf_note_early' => 'Già questa coppia dà il colore desiderato nel {p}% dei piccoli. Se compare, i passaggi restanti non servono',
    'pf_caution_siblings' => 'Con una sola linea questa coppia sarebbe di {ui:kin_full_siblings}: consanguineità {f}%, «{risk}» in «{ui:tab_health}». Ripeti i passi in una seconda linea non imparentata e accoppia un piccolo per linea',
    'pf_lineage_advice' => 'Evitare la consanguineità: crea 2 linee separate (paterna e materna) e uniscile solo nell’ultimo accoppiamento per evitare coppie vicine ({ui:kin_full_siblings} / {ui:kin_cousins}).',
    
    // Disponibilità sul mercato
        'pf_avail_note_difficult' => 'I seguenti colori sono rari e potrebbero richiedere tempo per l\'acquisizione',
    'pf_avail_note_normal'=>'Disponibile presso allevatori specializzati, a volte con attesa',
    'pf_avail_badge_difficult' => 'Difficile da reperire',
    'pf_avail_badge_normal' => 'Non comune',
        'pf_avail_note_unknown' => 'Non ci sono informazioni sulla disponibilità di questi colori (non significa che siano facili da trovare)',
    'pf_avail_badge_unknown' => 'Disponibilità sconosciuta',

    // Phase Inference Display (i18n compliant)

    'bp_select_target' => 'Seleziona un tratto obiettivo',
            'plan_no_birds_hint' => 'Registra prima gli uccelli nella scheda «{ui:tab_birddb}»',
    'plan_need_both_sex' => 'Servono sia maschi sia femmine',
    'plan_need_both_sex_hint' => 'Attuale: maschi {m}, femmine {f}',
    'plan_all_pairs_too_close'=>'Nessuna coppia può essere formata', 'plan_target_pairs_too_close' => 'Nessuna coppia soddisfa gli standard etici',
    'bp_goal_produce' => 'Produrre {name}',
],

// ============================================================
// スペイン語 (Spanish)
// ============================================================
'es' => [
    'pf_prev_gen_carrier' => 'Portador de la generación anterior',
    'pf_multi_carrier' => 'Ave con todas las mutaciones requeridas',
    'pf_multi_carrier_or_expressing' => 'Ave con todas las mutaciones requeridas (también visibles)',
        // Títulos de pasos

    // Descripciones de padres

    // Descripciones de resultados

    // Advertencias
            
    // Errores
    
    // Otro
    'pf_estimated_gen' => 'Generaciones de este plan',

    // BreedingPlanner
    'bp_production_plan' => 'Plan de producción: {name}',
    'bp_probability' => 'Probabilidad',
        'bp_estimated' => 'Est.',
    'bp_optimal_pair' => 'Pareja óptima',
    'bp_possible' => 'Posible',
    'bp_ethics_standard' => 'Advertencia',
    'bp_ethics_description' => 'El plan contiene una pareja que incumple el límite ético (no se permite un coeficiente de consanguinidad de {F_LIMIT}% o más). Los parientes cercanos pueden dar más crías débiles o no viables (depresión por consanguinidad)',

    // Planificación multi-generación
    'bp_gene_analysis' => 'Análisis Genético',
    'bp_generations_needed' => 'Generaciones necesarias',
    'bp_missing_genes' => 'Genes faltantes',
    'bp_gene_absent' => 'ausente (introducción necesaria)',
    'bp_gene_unknown' => 'no se sabe — en algunas aves este locus está registrado como «{ui:unknown}» (comprobar con un cruce de prueba o con los registros)',
    'bp_unknown_assumed_wild' => '{loci}: genotipo desconocido — esta probabilidad supone el tipo salvaje',
    'plan_new_bird_has_too' => 'presente en el plantel, pero ninguna pareja actual puede producirlo (la nueva ave también debe llevarlo)', 'bp_in_stock_needs_gen' => 'presente en el plantel, pero ninguna pareja actual puede producirlo (hace falta una generación intermedia)',
    'bp_raise_carriers' => 'Conservar las crías portadoras de {gene}',
    'bp_one_gen_possible' => '¡Producible en 1 generación!',
    'bp_final_generation' => 'Generación Final (Objetivo)',
    'bp_generation_n' => 'Generación {n}',
    'bp_goal' => 'Objetivo',
    'bp_need_new_bird' => 'Necesario adquirir ave con este gen',
    'bp_introduce_gene' => 'Introducir gen {gene}',
    'bp_breeding_plan' => 'Plan de cría: {name}',
    'bp_open_in_familymap' => 'Abrir en {ui:tab_family}',

    // Análisis de combinación
    'bp_combination_needed' => 'Combinación genética necesaria',

    // Evitar consanguinidad
        'plan_kin_half_siblings' => 'El último cruce es tan cercano como {ui:kin_half_siblings} (F={f}%). Considere introducir nuevas líneas de sangre.',
    'plan_kin_related' => 'La última generación será un apareamiento entre aves emparentadas (F={f}%). Considere introducir nuevas líneas de sangre.',

    // Escenario de cría
    'pf_breeding_scenario' => 'Escenario de cría',
    'pf_required_genes' => 'Genes requeridos',
    'pf_phase_label' => 'Fase {n}',
        'pf_free_male' => 'Un macho sin esta mutación',
    'pf_free_female' => 'Una hembra sin esta mutación',
    'pf_expressing' => 'Individuo que expresa',
    'pf_expressing_female' => 'Hembra que expresa',
    'pf_wildtype' => 'Tipo salvaje',
    'pf_sf_individual' => 'Individuo {SF}',
    'pf_caution_lookalike' => '{bird}: en la serie {colour:green} este color se ve prácticamente igual con {locus:dark} y {locus:violet} {value} que con {to}. El porcentaje vale para un ave {value} (conocida por sus padres o por un cruce de prueba). Con un ave {to} el resultado es distinto.',
    'pf_split_male' => 'Macho portador',
            'pf_all_required_genes' => 'Portando todos los genes requeridos',
    'pf_scenario_wildtype' => 'Cría tipo salvaje',
    'pf_scenario_wildtype_desc' => 'No se requieren genes adicionales',
        'pf_scenario_slr_phase1' => 'Crear macho portador {gene}',
    'pf_scenario_slr_phase2' => 'Producir individuos que expresan {gene}',
            'pf_scenario_dom_phase1' => 'Crear individuo {DF} {gene}',
        'pf_scenario_simple' => 'Cruce directo',
        'pf_scenario_ar_phase1' => 'Crear portadores {gene}',
    'pf_result_split'=>'Probabilidad de un portador de {gene}: {p}% de las crías ({m}% de los machos, {f}% de las hembras)', 'pf_scenario_ar_phase2' => 'Fijar {gene} en homocigoto',
            'pf_phase_final_desc' => 'Cruzar individuos con todos los genes requeridos para producir el objetivo',
    // Escenarios de mercado realistas (comenzar con individuos expresando)
            'pf_phase_n_final' => 'Producción del objetivo',
    'pf_acquire_and_cross_desc' => 'Adquirir y cruzar individuos que expresan {gene1} + {gene2}',
    'pf_cross_expressing' => 'Cruzar aves que expresan',
    'pf_expressing_trait' => 'Expresa {gene}',
    'pf_offspring_carry_both' => 'Parte de los descendientes hereda {gene1} + {gene2} (proporción: ver la comprobación del plan)',
    'pf_add_expressing_desc' => 'Cruzar la generación anterior con un individuo que expresa {gene}',
    'pf_some_carry_genes' => 'Algunos descendientes portan {genes}',
    'pf_add_gene_to_line' => 'Agregar {gene}',
    'pf_carrying_genes' => 'Portador de {genes}',
    'pf_final_cross' => 'Cruce final',
        'pf_final_note' => 'Una mutación recesiva aparece si la transmiten ambos padres. Si está ligada al sexo, en la hembra basta una copia del padre. Si es dominante, basta una copia de uno de los padres','pf_final_double'=>'Este objetivo requiere un doble factor ({loci}). Un ave es doble factor solo si recibe una copia de cada progenitor',
        'pf_caution_two_alleles' => 'El objetivo necesita un {a} y un {b}. Las crías de la generación anterior llevan solo uno y se ven iguales; dos portadores del mismo alelo nunca dan el objetivo. Forme una línea desde {color_a} y otra desde {color_b} y únalas aquí',
    'pf_caution_alike' => 'Entre las crías de igual aspecto, solo {shares} tienen este genotipo. No se distinguen a simple vista: confírmelo con un cruce de prueba antes de usarlas',
    'pf_note_early' => 'Esta pareja ya da el color buscado en el {p}% de las crías. Si aparece, los pasos restantes no hacen falta',
    'pf_caution_siblings' => 'Con una sola línea, esta pareja sería de {ui:kin_full_siblings}: consanguinidad {f}%, «{risk}» en «{ui:tab_health}». Repita los pasos en otra línea no emparentada y cruce una cría de cada una',
    'pf_lineage_advice' => 'Evitar consanguinidad: cree 2 líneas separadas (paterna y materna) y únalas solo en el último cruce para evitar parejas cercanas ({ui:kin_full_siblings} / {ui:kin_cousins}).',
    
    // Disponibilidad en el mercado
        'pf_avail_note_difficult' => 'Los siguientes colores son raros y pueden requerir tiempo para adquirirlos',
    'pf_avail_note_normal'=>'Disponible con criadores especializados, a veces con espera',
    'pf_avail_badge_difficult' => 'Difícil de conseguir',
    'pf_avail_badge_normal' => 'Poco común',
        'pf_avail_note_unknown' => 'No hay información sobre la disponibilidad de estos colores (no significa que sean fáciles de conseguir)',
    'pf_avail_badge_unknown' => 'Disponibilidad desconocida',

    // Phase Inference Display (i18n compliant)

    'bp_select_target' => 'Seleccione un rasgo objetivo',
            'plan_no_birds_hint' => 'Registre primero aves en la pestaña «{ui:tab_birddb}»',
    'plan_need_both_sex' => 'Se necesitan tanto machos como hembras',
    'plan_need_both_sex_hint' => 'Actual: machos {m}, hembras {f}',
    'plan_all_pairs_too_close'=>'No se puede formar ninguna pareja', 'plan_target_pairs_too_close' => 'Ninguna pareja cumple las normas éticas',
    'bp_goal_produce' => 'Producir {name}',
],

// ============================================================
// インドネシア語 (Indonesian)
// ============================================================
'id' => [
    'pf_prev_gen_carrier' => 'Pembawa dari generasi sebelumnya',
    'pf_multi_carrier' => 'Burung yang membawa semua mutasi yang diperlukan',
    'pf_multi_carrier_or_expressing' => 'Burung yang membawa semua mutasi yang diperlukan (boleh yang tampak)',
        // Judul langkah

    // Deskripsi induk

    // Deskripsi hasil

    // Peringatan
            
    // Error
    
    // Lainnya
    'pf_estimated_gen' => 'Jumlah generasi rencana ini',

    // BreedingPlanner
    'bp_production_plan' => 'Rencana produksi: {name}',
    'bp_probability' => 'Probabilitas',
        'bp_estimated' => 'Perk.',
    'bp_optimal_pair' => 'Pasangan optimal',
    'bp_possible' => 'Mungkin',
    'bp_ethics_standard' => 'Peringatan',
    'bp_ethics_description' => 'Rencana ini memuat pasangan yang melanggar batas etika (koefisien inbreeding {F_LIMIT}% atau lebih dilarang). Kerabat dekat dapat menghasilkan lebih banyak anak yang lemah atau tidak bertahan (depresi silang dalam)',
    'bp_select_target' => 'Silakan pilih sifat target',
            'plan_no_birds_hint' => 'Daftarkan burung di tab "{ui:tab_birddb}" terlebih dahulu',
    'plan_need_both_sex' => 'Diperlukan jantan dan betina',
    'plan_need_both_sex_hint' => 'Saat ini: {m} jantan, {f} betina',
    'plan_all_pairs_too_close'=>'Tidak ada pasangan yang bisa dikawinkan', 'plan_target_pairs_too_close' => 'Tidak ada pasangan yang memenuhi standar etika',
    'bp_goal_produce' => 'Menghasilkan {name}',

    // Perencanaan multi-generasi
    'bp_gene_analysis' => 'Analisis Gen',
    'bp_generations_needed' => 'Generasi yang diperlukan',
    'bp_missing_genes' => 'Gen yang hilang',
    'bp_gene_absent' => 'tidak ada (perlu diperkenalkan)',
    'bp_gene_unknown' => 'belum diketahui — pada beberapa burung lokus ini tercatat “{ui:unknown}” (periksa dengan perkawinan uji atau catatan)',
    'bp_unknown_assumed_wild' => '{loci}: genotipe tidak diketahui — peluang ini mengandaikan tipe liar',
    'plan_new_bird_has_too' => 'ada di stok, tetapi tidak ada pasangan saat ini yang dapat menghasilkannya (burung baru juga harus membawanya)', 'bp_in_stock_needs_gen' => 'ada di stok, tetapi tidak ada pasangan saat ini yang dapat menghasilkannya (perlu satu generasi perantara)',
    'bp_raise_carriers' => 'Simpan anakan yang membawa {gene}',
    'bp_one_gen_possible' => 'Dapat diproduksi dalam 1 generasi!',
    'bp_final_generation' => 'Generasi Akhir (Target)',
    'bp_generation_n' => 'Generasi {n}',
    'bp_goal' => 'Tujuan',
    'bp_need_new_bird' => 'Perlu mendapatkan burung dengan gen ini',
    'bp_introduce_gene' => 'Perkenalkan gen {gene}',
    'bp_breeding_plan' => 'Rencana perkawinan: {name}',
    'bp_open_in_familymap' => 'Buka di {ui:tab_family}',

    // Analisis kombinasi
    'bp_combination_needed' => 'Kombinasi gen diperlukan',

    // Menghindari inbreeding
        'plan_kin_half_siblings' => 'Perkawinan terakhir sedekat {ui:kin_half_siblings} (F={f}%). Pertimbangkan untuk memperkenalkan garis keturunan baru.',
    'plan_kin_related' => 'Generasi terakhir akan menjadi perkawinan burung yang berkerabat (F={f}%). Pertimbangkan untuk memperkenalkan garis keturunan baru.',

    // Skenario peternakan
    'pf_breeding_scenario' => 'Skenario Perkawinan',
    'pf_required_genes' => 'Gen yang Diperlukan',
    'pf_phase_label' => 'Fase {n}',
        'pf_free_male' => 'Jantan tanpa mutasi ini',
    'pf_free_female' => 'Betina tanpa mutasi ini',
    'pf_expressing' => 'Individu terekspresi',
    'pf_expressing_female' => 'Betina terekspresi',
    'pf_wildtype' => 'Tipe liar',
    'pf_sf_individual' => 'Individu {SF}',
    'pf_caution_lookalike' => '{bird}: pada seri {colour:green}, warna ini tampak hampir sama dengan {locus:dark} dan {locus:violet} {value} maupun dengan {to}. Persentase ini berlaku untuk burung {value} (diketahui dari induknya atau dari perkawinan uji). Dengan burung {to}, hasilnya berbeda.',
    'pf_split_male' => 'Jantan split',
            'pf_all_required_genes' => 'Membawa semua gen yang diperlukan',
    'pf_scenario_wildtype' => 'Pembiakan Tipe Liar',
    'pf_scenario_wildtype_desc' => 'Tidak diperlukan gen tambahan',
        'pf_scenario_slr_phase1' => 'Buat jantan split {gene}',
    'pf_scenario_slr_phase2' => 'Hasilkan {gene} terekspresi',
            'pf_scenario_dom_phase1' => 'Buat individu {DF} {gene}',
        'pf_scenario_simple' => 'Persilangan Langsung',
        'pf_scenario_ar_phase1' => 'Buat split {gene}',
    'pf_result_split'=>'Peluang split {gene}: {p}% dari semua anakan ({m}% dari jantan, {f}% dari betina)', 'pf_scenario_ar_phase2' => 'Fiksasi {gene} menjadi homozigot',
            'pf_phase_final_desc' => 'Silangkan individu yang membawa semua gen yang diperlukan untuk menghasilkan target',
            'pf_phase_n_final' => 'Hasilkan Target',
    'pf_acquire_and_cross_desc' => 'Dapatkan burung yang mengekspresikan {gene1} dan {gene2} dan silangkan',
    'pf_cross_expressing' => 'Silangkan burung terekspresi',
    'pf_expressing_trait' => '{gene} terekspresi',
    'pf_offspring_carry_both' => 'Sebagian keturunan mewarisi {gene1} dan {gene2} sekaligus (proporsinya lihat pemeriksaan rencana)',
    'pf_add_expressing_desc' => 'Silangkan generasi sebelumnya dengan burung yang mengekspresikan {gene}',
    'pf_some_carry_genes' => 'Beberapa keturunan membawa {genes}',
    'pf_add_gene_to_line' => 'Tambah {gene}',
    'pf_carrying_genes' => 'Membawa {genes}',
    'pf_final_cross' => 'Persilangan akhir',
        'pf_final_note' => 'Mutasi resesif muncul bila diwarisi dari kedua induk. Mutasi resesif terpaut kelamin muncul pada betina dengan satu salinan dari ayah. Mutasi dominan muncul dengan satu salinan dari salah satu induk','pf_final_double'=>'Target ini memerlukan faktor ganda ({loci}). Burung berfaktor ganda hanya jika menerima satu salinan dari masing-masing induk',
        'pf_caution_two_alleles' => 'Target membutuhkan satu {a} dan satu {b}. Anak generasi sebelumnya hanya membawa salah satunya dan tampak sama; dua pembawa alel yang sama tidak akan menghasilkan target. Buat satu garis dari {color_a} dan satu dari {color_b}, lalu gabungkan di sini',
    'pf_caution_alike' => 'Di antara anakan yang tampak sama, hanya {shares} yang memiliki genotipe ini. Penampilan tidak dapat membedakannya, jadi pastikan dengan perkawinan uji sebelum dipakai',
    'pf_note_early' => 'Pasangan ini sudah menghasilkan warna target pada {p}% anakannya. Jika muncul, langkah selanjutnya tidak diperlukan',
    'pf_caution_siblings' => 'Jika hanya satu garis, pasangan ini adalah {ui:kin_full_siblings}: koefisien inbreeding {f}%, "{risk}" di "{ui:tab_health}". Jalankan langkah yang sama di garis kedua yang tidak berkerabat dan kawinkan satu anak dari masing-masing',
    'pf_lineage_advice' => 'Tips menghindari inbreeding: Buat 2 garis keturunan terpisah (garis ayah dan garis ibu), lalu gabungkan hanya pada perkawinan terakhir untuk menghindari pasangan dekat ({ui:kin_full_siblings} / {ui:kin_cousins}).',
    
    // Ketersediaan pasar
        'pf_avail_note_difficult' => 'Warna berikut langka dan mungkin memerlukan waktu untuk mendapatkannya',
    'pf_avail_note_normal'=>'Tersedia di peternak khusus, kadang harus menunggu',
    'pf_avail_badge_difficult' => 'Langka',
    'pf_avail_badge_normal' => 'Tidak umum',
        'pf_avail_note_unknown' => 'Tidak ada informasi tentang ketersediaan warna berikut (bukan berarti mudah didapat)',
    'pf_avail_badge_unknown' => 'Ketersediaan tidak diketahui',

    // Tampilan Inferensi Fase

],

// ============================================================
// タイ語 (Thai)
// ============================================================
'th' => [
    'pf_prev_gen_carrier' => 'ตัวพาหะจากรุ่นก่อน',
    'pf_multi_carrier' => 'นกที่มีการกลายพันธุ์ที่ต้องการครบทุกตัว',
    'pf_multi_carrier_or_expressing' => 'นกที่มีการกลายพันธุ์ที่ต้องการครบทุกตัว (แสดงลักษณะก็ได้)',
        // ชื่อขั้นตอน

    // คำอธิบายพ่อแม่

    // คำอธิบายผลลัพธ์

    // คำเตือน
            
    // ข้อผิดพลาด
    
    // อื่นๆ
    'pf_estimated_gen' => 'จำนวนรุ่นของแผนนี้',

    // BreedingPlanner
    'bp_production_plan' => 'แผนการผลิต: {name}',
    'bp_probability' => 'ความน่าจะเป็น',
        'bp_estimated' => 'ประมาณ',
    'bp_optimal_pair' => 'คู่ที่เหมาะสม',
    'bp_possible' => 'เป็นไปได้',
    'bp_ethics_standard' => 'คำเตือน',
    'bp_ethics_description' => 'แผนนี้มีคู่ที่เกินเกณฑ์จริยธรรม (ห้ามค่าสัมประสิทธิ์เลือดชิดตั้งแต่ {F_LIMIT}% ขึ้นไป) ญาติใกล้ชิดอาจให้ลูกที่อ่อนแอหรือไม่รอดมากขึ้น (ความเสื่อมจากเลือดชิด)',
    'bp_select_target' => 'กรุณาเลือกลักษณะเป้าหมาย',
            'plan_no_birds_hint' => 'ลงทะเบียนนกในแท็บ "{ui:tab_birddb}" ก่อน',
    'plan_need_both_sex' => 'ต้องการทั้งตัวผู้และตัวเมีย',
    'plan_need_both_sex_hint' => 'ปัจจุบัน: {m} ตัวผู้, {f} ตัวเมีย',
    'plan_all_pairs_too_close'=>'ไม่มีคู่ที่จับคู่ได้', 'plan_target_pairs_too_close' => 'ไม่มีคู่ที่ผ่านมาตรฐานจริยธรรม',
    'bp_goal_produce' => 'ผลิต {name}',

    // การวางแผนหลายรุ่น
    'bp_gene_analysis' => 'การวิเคราะห์ยีน',
    'bp_generations_needed' => 'รุ่นที่ต้องการ',
    'bp_missing_genes' => 'ยีนที่ขาด',
    'bp_gene_absent' => 'ไม่มี (ต้องนำเข้า)',
    'bp_gene_unknown' => 'ยังไม่ทราบ — นกบางตัวบันทึกโลคัสนี้ว่า “{ui:unknown}” (ตรวจสอบด้วยการผสมทดสอบหรือบันทึก)',
    'bp_unknown_assumed_wild' => '{loci}: ไม่ทราบจีโนไทป์ — ความน่าจะเป็นนี้สมมติว่าเป็นไวลด์ไทป์',
    'plan_new_bird_has_too' => 'มีอยู่ในฝูง แต่คู่ปัจจุบันยังให้ลูกแบบนี้ไม่ได้ (นกที่หามาใหม่ต้องมียีนนี้ด้วย)', 'bp_in_stock_needs_gen' => 'มีอยู่ในฝูง แต่คู่ปัจจุบันยังให้ลูกแบบนี้ไม่ได้ (ต้องมีรุ่นคั่นกลาง)',
    'bp_raise_carriers' => 'เก็บลูกที่มี {gene} ไว้',
    'bp_one_gen_possible' => 'สามารถผลิตได้ใน 1 รุ่น!',
    'bp_final_generation' => 'รุ่นสุดท้าย (เป้าหมาย)',
    'bp_generation_n' => 'รุ่นที่ {n}',
    'bp_goal' => 'เป้าหมาย',
    'bp_need_new_bird' => 'ต้องหานกที่มียีนนี้',
    'bp_introduce_gene' => 'นำเข้ายีน {gene}',
    'bp_breeding_plan' => 'แผนการผสมพันธุ์: {name}',
    'bp_open_in_familymap' => 'เปิดใน {ui:tab_family}',

    // การวิเคราะห์การรวมกัน
    'bp_combination_needed' => 'ต้องการการรวมกันของยีน',

    // หลีกเลี่ยงการผสมเลือดชิด
        'plan_kin_half_siblings' => 'การจับคู่สุดท้ายใกล้เท่า{ui:kin_half_siblings} (F={f}%) พิจารณานำเข้าสายเลือดใหม่',
    'plan_kin_related' => 'รุ่นสุดท้ายจะเป็นการผสมระหว่างนกที่เป็นเครือญาติกัน (F={f}%) พิจารณานำเข้าสายเลือดใหม่',

    // สถานการณ์การผสมพันธุ์
    'pf_breeding_scenario' => 'สถานการณ์การผสมพันธุ์',
    'pf_required_genes' => 'ยีนที่ต้องการ',
    'pf_phase_label' => 'เฟส {n}',
        'pf_free_male' => 'ตัวผู้ที่ไม่มีการกลายพันธุ์นี้',
    'pf_free_female' => 'ตัวเมียที่ไม่มีการกลายพันธุ์นี้',
    'pf_expressing' => 'นกที่แสดงออก',
    'pf_expressing_female' => 'ตัวเมียที่แสดงออก',
    'pf_wildtype' => 'ไวลด์ไทป์',
    'pf_sf_individual' => 'นก {SF}',
    'pf_caution_lookalike' => '{bird}: ในกลุ่ม {colour:green} สีนี้ดูแทบเหมือนกันระหว่างนกที่มี {locus:dark} และ {locus:violet} {value} กับ {to} เปอร์เซ็นต์นี้ใช้กับนก {value} (ทราบจากพ่อแม่หรือจากการผสมทดสอบ) ถ้าเป็นนก {to} ผลจะต่างออกไป',
    'pf_split_male' => 'ตัวผู้สปลิท',
            'pf_all_required_genes' => 'มียีนที่ต้องการทั้งหมด',
    'pf_scenario_wildtype' => 'การผสมพันธุ์ไวลด์ไทป์',
    'pf_scenario_wildtype_desc' => 'ไม่ต้องการยีนเพิ่มเติม',
        'pf_scenario_slr_phase1' => 'สร้างตัวผู้สปลิท {gene}',
    'pf_scenario_slr_phase2' => 'ผลิต {gene} ที่แสดงออก',
            'pf_scenario_dom_phase1' => 'สร้างนก {DF} {gene}',
        'pf_scenario_simple' => 'ผสมพันธุ์โดยตรง',
        'pf_scenario_ar_phase1' => 'สร้างสปลิท {gene}',
    'pf_result_split'=>'โอกาสได้สปลิท {gene}: {p}% ของลูกทั้งหมด ({m}% ของตัวผู้, {f}% ของตัวเมีย)', 'pf_scenario_ar_phase2' => 'ตรึง {gene} เป็นโฮโมไซกัส',
            'pf_phase_final_desc' => 'ผสมพันธุ์นกที่มียีนที่ต้องการทั้งหมดเพื่อผลิตเป้าหมาย',
            'pf_phase_n_final' => 'ผลิตเป้าหมาย',
    'pf_acquire_and_cross_desc' => 'หานกที่แสดงออก {gene1} และ {gene2} แล้วผสมพันธุ์',
    'pf_cross_expressing' => 'ผสมพันธุ์นกที่แสดงออก',
    'pf_expressing_trait' => '{gene} แสดงออก',
    'pf_offspring_carry_both' => 'ลูกบางส่วนได้รับทั้ง {gene1} และ {gene2} (สัดส่วนดูที่การตรวจสอบแผน)',
    'pf_add_expressing_desc' => 'ผสมพันธุ์รุ่นก่อนหน้ากับนกที่แสดงออก {gene}',
    'pf_some_carry_genes' => 'ลูกบางตัวมี {genes}',
    'pf_add_gene_to_line' => 'เพิ่ม {gene}',
    'pf_carrying_genes' => 'มี {genes}',
    'pf_final_cross' => 'ผสมพันธุ์สุดท้าย',
        'pf_final_note' => 'การกลายพันธุ์แบบด้อยจะแสดงเมื่อได้รับจากทั้งพ่อและแม่ แบบด้อยที่เชื่อมโยงกับเพศจะแสดงในตัวเมียเมื่อได้จากพ่อเพียงหนึ่งชุด แบบเด่นจะแสดงเมื่อได้หนึ่งชุดจากพ่อหรือแม่','pf_final_double'=>'เป้าหมายนี้ต้องมีสองแฟกเตอร์ ({loci}) นกจะเป็นสองแฟกเตอร์ก็ต่อเมื่อได้รับหนึ่งชุดจากทั้งพ่อและแม่',
        'pf_caution_two_alleles' => 'เป้าหมายต้องมี {a} หนึ่งและ {b} หนึ่ง ลูกรุ่นก่อนมีเพียงอย่างเดียวและดูเหมือนกัน คู่ที่มีอัลลีลเดียวกันจะไม่ให้เป้าหมาย ให้สร้างสายหนึ่งจาก {color_a} และอีกสายจาก {color_b} แล้วรวมกันในคู่นี้',
    'pf_caution_alike' => 'ในบรรดาลูกที่ดูเหมือนกัน มีเพียง {shares} ที่มีจีโนไทป์นี้ ดูจากภายนอกแยกไม่ได้ จึงควรยืนยันด้วยการผสมทดสอบก่อนใช้',
    'pf_note_early' => 'คู่นี้ให้สีเป้าหมายในลูก {p}% อยู่แล้ว หากได้ลูกสีนั้น ไม่ต้องทำขั้นตอนที่เหลือ',
    'pf_caution_siblings' => 'ถ้าใช้สายเดียว คู่นี้จะเป็น{ui:kin_full_siblings} ค่าเลือดชิด {f}% ซึ่งใน "{ui:tab_health}" คือ "{risk}" ให้ทำขั้นตอนเดียวกันในอีกสายที่ไม่ใช่ญาติ แล้วผสมลูกจากแต่ละสาย',
    'pf_lineage_advice' => 'เคล็ดลับหลีกเลี่ยงการผสมเลือดชิด: สร้าง 2 สายแยกกัน (สายพ่อและสายแม่) แล้วรวมกันเฉพาะในการผสมครั้งสุดท้าย เพื่อหลีกเลี่ยงคู่ที่เป็นญาติใกล้ชิด ({ui:kin_full_siblings} / {ui:kin_cousins})',
    
    // ความพร้อมในตลาด
        'pf_avail_note_difficult' => 'สีต่อไปนี้หายากและอาจต้องใช้เวลาในการหา',
    'pf_avail_note_normal'=>'หาได้จากผู้เพาะเลี้ยงเฉพาะทาง บางครั้งต้องรอ',
    'pf_avail_badge_difficult' => 'หายาก',
    'pf_avail_badge_normal' => 'ค่อนข้างหายาก',
        'pf_avail_note_unknown' => 'ไม่มีข้อมูลความยากง่ายในการหาสีเหล่านี้ (ไม่ได้หมายความว่าหาได้ง่าย)',
    'pf_avail_badge_unknown' => 'ไม่ทราบความยากง่ายในการหา',

    // การแสดงการอนุมานเฟส

],

// ============================================================
// ポルトガル語 (Portuguese)
// ============================================================
'pt' => [
    'pf_prev_gen_carrier' => 'Portador da geração anterior',
    'pf_multi_carrier' => 'Ave com todas as mutações necessárias',
    'pf_multi_carrier_or_expressing' => 'Ave com todas as mutações necessárias (visíveis ou não)',
        // ステップタイトル

    // ステップ解説

    // 最終ステップ

    // 使用する用語

    // 拡張メッセージ

    // PathFinder UI

    // 詳細説明

    // 追加UI要素

    // 連鎖遺伝対応

    // BreedingPlanner連携
    'plan_no_birds_hint' => 'Primeiro registre aves na aba "{ui:tab_birddb}"',

    // 多段階交配支援

    // 市場入手性

    // Multi-color target (複数遺伝子)

    // 統計・確率表示

    // Phase estimation results
    'pf_final_note' => 'Uma mutação recessiva aparece quando vem de ambos os pais. Se for ligada ao sexo, na fêmea basta uma cópia do pai. Se for dominante, basta uma cópia de um dos pais','pf_final_double'=>'Este alvo exige fator duplo ({loci}). Uma ave só é fator duplo se receber uma cópia de cada progenitor',
        'pf_caution_two_alleles' => 'O objetivo precisa de um {a} e um {b}. Os filhotes da geração anterior têm só um deles e parecem iguais; dois portadores do mesmo alelo nunca dão o objetivo. Forme uma linhagem a partir de {color_a} e outra de {color_b} e una-as aqui',
    'pf_caution_alike' => 'Entre os filhotes de aparência igual, só {shares} têm este genótipo. A aparência não permite escolhê-las: confirme com um acasalamento de teste antes de usá-las',
    'pf_note_early' => 'Este casal já dá a cor pretendida em {p}% dos filhotes. Se aparecer, os passos restantes não são necessários',
    'pf_caution_siblings' => 'Com uma só linhagem, este casal seria de {ui:kin_full_siblings}: consanguinidade {f}%, "{risk}" em "{ui:tab_health}". Repita os passos noutra linhagem sem parentesco e acasale um filhote de cada',
    'pf_lineage_advice' => 'Dica para evitar consanguinidade: forme 2 linhagens separadas (paterna e materna) e una-as só no último acasalamento, para evitar casais próximos ({ui:kin_full_siblings} / {ui:kin_cousins}).',
    
    // 市場入手性
        'pf_avail_note_difficult' => 'As seguintes cores são raras e podem levar tempo para encontrar.',
    'pf_avail_note_normal'=>'Disponível em criadores especializados, às vezes com espera',
    'pf_avail_badge_difficult' => 'Raro',
    'pf_avail_badge_normal' => 'Incomum',
        'pf_avail_note_unknown' => 'Não há informação sobre a disponibilidade destas cores (não significa que sejam fáceis de encontrar)',
    'pf_avail_badge_unknown' => 'Disponibilidade desconhecida',

    // フェーズ推論表示

                    'pf_estimated_gen' => 'Gerações deste plano',
    'bp_production_plan' => 'Plano de produção: {name}',
    'bp_probability' => 'Probabilidade',
        'bp_estimated' => 'Est.',
    'bp_optimal_pair' => 'Par ideal',
    'bp_possible' => 'Possível',
    'bp_ethics_standard' => 'Aviso',
    'bp_ethics_description' => 'O plano contém um casal que ultrapassa o limite ético (coeficiente de consanguinidade de {F_LIMIT}% ou mais não é permitido). Parentes próximos podem dar mais filhotes fracos ou inviáveis (depressão por consanguinidade)',
    'bp_select_target' => 'Selecione uma característica alvo',
            'plan_need_both_sex' => 'São necessários machos e fêmeas',
    'plan_need_both_sex_hint' => 'Atual: machos {m}, fêmeas {f}',
    'plan_all_pairs_too_close'=>'Nenhum casal pode ser formado', 'plan_target_pairs_too_close' => 'Nenhum par atende aos padrões éticos',
    'bp_goal_produce' => 'Produzir {name}',
    'bp_gene_analysis' => 'Análise de genes',
    'bp_generations_needed' => 'Gerações necessárias',
    'bp_missing_genes' => 'Genes faltantes',
    'bp_gene_absent' => 'ausente (é preciso introduzir)',
    'bp_gene_unknown' => 'não se sabe — em algumas aves este locus está registrado como “{ui:unknown}” (confirmar com um acasalamento de teste ou com os registros)',
    'bp_unknown_assumed_wild' => '{loci}: genótipo desconhecido — esta probabilidade pressupõe o tipo selvagem',
    'plan_new_bird_has_too' => 'presente no plantel, mas nenhum casal atual o consegue produzir (a nova ave também precisa portá-lo)', 'bp_in_stock_needs_gen' => 'presente no plantel, mas nenhum casal atual o consegue produzir (é precisa uma geração intermediária)',
    'bp_raise_carriers' => 'Guardar os filhotes portadores de {gene}',
    'bp_one_gen_possible' => 'Pode ser produzido em 1 geração!',
    'bp_final_generation' => 'Geração final (alvo)',
    'bp_generation_n' => 'Geração {n}',
    'bp_goal' => 'Objetivo',
    'bp_need_new_bird' => 'É preciso adquirir uma ave com este gene',
    'bp_introduce_gene' => 'Introduzir o gene {gene}',
    'bp_breeding_plan' => 'Plano de acasalamento: {name}',
    'bp_open_in_familymap' => 'Abrir na {ui:tab_family}',
    'bp_combination_needed' => 'É preciso combinar genes',
        'plan_kin_half_siblings' => 'O último acasalamento é tão próximo quanto {ui:kin_half_siblings} (F={f}%). Considere introduzir novas linhagens.',
    'plan_kin_related' => 'A geração final será um acasalamento entre aves aparentadas (F={f}%). Considere introduzir novas linhagens.',
    'pf_breeding_scenario' => 'Cenário de criação',
    'pf_required_genes' => 'Genes necessários',
    'pf_phase_label' => 'Fase {n}',
        'pf_free_male' => 'Um macho sem esta mutação',
    'pf_free_female' => 'Uma fêmea sem esta mutação',
    'pf_expressing' => 'Indivíduo que expressa',
    'pf_expressing_female' => 'Fêmea que expressa',
    'pf_wildtype' => 'Tipo selvagem',
    'pf_sf_individual' => 'Indivíduo {SF}',
    'pf_caution_lookalike' => '{bird}: na série {colour:green} esta cor parece praticamente igual com {locus:dark} e {locus:violet} {value} e com {to}. A porcentagem vale para uma ave {value} (conhecida pelos pais ou por um acasalamento de teste). Com uma ave {to} o resultado é diferente.',
    'pf_split_male' => 'Macho portador',
            'pf_all_required_genes' => 'Carrega todos os genes necessários',
    'pf_scenario_wildtype' => 'Criação de tipo selvagem',
    'pf_scenario_wildtype_desc' => 'Não são necessários genes adicionais',
        'pf_scenario_slr_phase1' => 'Criar macho portador de {gene}',
    'pf_scenario_slr_phase2' => 'Produzir indivíduos que expressam {gene}',
            'pf_scenario_dom_phase1' => 'Criar indivíduo {DF} de {gene}',
        'pf_scenario_simple' => 'Cruzamento direto',
        'pf_scenario_ar_phase1' => 'Criar portadores de {gene}',
    'pf_result_split'=>'Chance de um portador de {gene}: {p}% dos filhotes ({m}% dos machos, {f}% das fêmeas)', 'pf_scenario_ar_phase2' => 'Fixar {gene} em homozigose',
            'pf_phase_final_desc' => 'Cruze indivíduos que carregam todos os genes necessários para produzir o alvo',
            'pf_phase_n_final' => 'produzir o alvo',
    'pf_acquire_and_cross_desc' => 'Adquira aves que expressam {gene1} e {gene2} e cruze-as',
    'pf_cross_expressing' => 'Cruzar aves que expressam',
    'pf_expressing_trait' => 'Expressa {gene}',
    'pf_offspring_carry_both' => 'Parte dos filhotes herda {gene1} e {gene2} (proporção: veja a verificação do plano)',
    'pf_add_expressing_desc' => 'Cruze a geração anterior com uma ave que expressa {gene}',
    'pf_some_carry_genes' => 'Alguns filhotes carregam {genes}',
    'pf_add_gene_to_line' => 'Adicionar {gene}',
    'pf_carrying_genes' => 'Carrega {genes}',
    'pf_final_cross' => 'Cruzamento final',
    ],

// ============================================================
// オランダ語 (Dutch)
// ============================================================
'nl' => [
    'pf_prev_gen_carrier' => 'Drager uit de vorige generatie',
    'pf_multi_carrier' => 'Vogel met alle benodigde mutaties',
    'pf_multi_carrier_or_expressing' => 'Vogel met alle benodigde mutaties (zichtbaar mag ook)',
        // PathFinder クラスメッセージ

    // BreedingPlanner メッセージ

    // エラーメッセージ

    // 色カテゴリー

    // 座位タイプ

    // 座位名

    // 推定関連

    // 確率表示

    // ルート評価

    // 連鎖遺伝関連 (v7)

    // ナビゲーション

    // 汎用

    // 繁殖プランナー拡張

    // ルート詳細

    // プランナー候補
    'pf_avail_badge_difficult' => 'Moeilijk verkrijgbaar',
    'pf_avail_badge_normal' => 'Vrij zeldzaam',
        'pf_avail_note_unknown' => 'Er zijn geen gegevens over de verkrijgbaarheid van deze kleuren (dat betekent niet dat ze makkelijk verkrijgbaar zijn)',
    'pf_avail_badge_unknown' => 'Verkrijgbaarheid onbekend',

    // フェーズ推論表示

                    'pf_estimated_gen' => 'Generaties van dit plan',
    'bp_production_plan' => 'Productieplan: {name}',
    'bp_probability' => 'Kans',
        'bp_estimated' => 'Gesch.',
    'bp_optimal_pair' => 'Optimaal paar',
    'bp_possible' => 'Mogelijk',
    'bp_ethics_standard' => 'Waarschuwing',
    'bp_ethics_description' => 'Het plan bevat een paar dat de ethische grens overschrijdt (inteeltcoëfficiënt van {F_LIMIT}% of meer is niet toegestaan). Nauwe verwanten kunnen meer zwakke of niet-levensvatbare jongen geven (inteeltdepressie)',
    'bp_select_target' => 'Selecteer een doeleigenschap',
            'plan_no_birds_hint' => 'Registreer eerst vogels op het tabblad "{ui:tab_birddb}"',
    'plan_need_both_sex' => 'Er zijn zowel mannen als poppen nodig',
    'plan_need_both_sex_hint' => 'Nu: mannen {m}, poppen {f}',
    'plan_all_pairs_too_close'=>'Geen enkel paar kan worden gevormd', 'plan_target_pairs_too_close' => 'Geen paren voldoen aan de ethische normen',
    'bp_goal_produce' => '{name} kweken',
    'bp_gene_analysis' => 'Genanalyse',
    'bp_generations_needed' => 'Benodigde generaties',
    'bp_missing_genes' => 'Ontbrekende genen',
    'bp_gene_absent' => 'afwezig (moet worden ingebracht)',
    'bp_gene_unknown' => 'niet bekend — bij sommige vogels staat deze locus als “{ui:unknown}” genoteerd (nagaan met een testparing of de administratie)',
    'bp_unknown_assumed_wild' => '{loci}: genotype onbekend — deze kans gaat uit van het wildtype',
    'plan_new_bird_has_too' => 'aanwezig in het bestand, maar geen huidig paar kan het voortbrengen (de nieuwe vogel moet het ook dragen)', 'bp_in_stock_needs_gen' => 'aanwezig in het bestand, maar geen huidig paar kan het voortbrengen (tussengeneratie nodig)',
    'bp_raise_carriers' => 'Nakomelingen aanhouden die {gene} dragen',
    'bp_one_gen_possible' => 'In 1 generatie te kweken!',
    'bp_final_generation' => 'Laatste generatie (doel)',
    'bp_generation_n' => 'Generatie {n}',
    'bp_goal' => 'Doel',
    'bp_need_new_bird' => 'Een vogel met dit gen moet worden aangeschaft',
    'bp_introduce_gene' => '{gene}-gen inbrengen',
    'bp_breeding_plan' => 'Kweekplan: {name}',
    'bp_open_in_familymap' => 'Openen in {ui:tab_family}',
    'bp_combination_needed' => 'Genen moeten worden gecombineerd',
        'plan_kin_half_siblings' => 'De laatste paring is zo nauw als {ui:kin_half_siblings} (F={f}%). Overweeg nieuwe bloedlijnen in te brengen.',
    'plan_kin_related' => 'De laatste generatie wordt een paring tussen verwante vogels (F={f}%). Overweeg nieuwe bloedlijnen in te brengen.',
    'pf_breeding_scenario' => 'Kweekscenario',
    'pf_required_genes' => 'Benodigde genen',
    'pf_phase_label' => 'Fase {n}',
        'pf_free_male' => 'Een man zonder deze mutatie',
    'pf_free_female' => 'Een pop zonder deze mutatie',
    'pf_expressing' => 'Vogel die de mutatie toont',
    'pf_expressing_female' => 'Pop die de mutatie toont',
    'pf_wildtype' => 'Wildtype',
    'pf_sf_individual' => '{SF}-vogel',
    'pf_caution_lookalike' => '{bird}: in de {colour:green}-reeks ziet deze kleur er met {locus:dark} en {locus:violet} {value} praktisch hetzelfde uit als met {to}. Het percentage geldt voor een vogel met {value} (bekend uit de ouders of een testparing). Met een vogel met {to} is het resultaat anders.',
    'pf_split_male' => 'Split man',
            'pf_all_required_genes' => 'Draagt alle benodigde genen',
    'pf_scenario_wildtype' => 'Wildtype kweken',
    'pf_scenario_wildtype_desc' => 'Geen extra genen nodig',
        'pf_scenario_slr_phase1' => 'Split {gene} man kweken',
    'pf_scenario_slr_phase2' => 'Vogels kweken die {gene} tonen',
            'pf_scenario_dom_phase1' => '{gene} {DF}-vogel kweken',
        'pf_scenario_simple' => 'Directe paring',
        'pf_scenario_ar_phase1' => '{gene}-splits kweken',
    'pf_result_split'=>'Kans op een split voor {gene}: {p}% van alle jongen ({m}% van de mannen, {f}% van de poppen)', 'pf_scenario_ar_phase2' => '{gene} homozygoot vastleggen',
            'pf_phase_final_desc' => 'Paar vogels die alle benodigde genen dragen om het doel te kweken',
            'pf_phase_n_final' => 'doel kweken',
    'pf_acquire_and_cross_desc' => 'Schaf vogels aan die {gene1} en {gene2} tonen en paar ze',
    'pf_cross_expressing' => 'Vogels met zichtbare mutatie onderling paren',
    'pf_expressing_trait' => 'toont {gene}',
    'pf_offspring_carry_both' => 'Een deel van de jongen erft zowel {gene1} als {gene2} (aandeel: zie de controle van het plan)',
    'pf_add_expressing_desc' => 'Paar de vorige generatie met een vogel die {gene} toont',
    'pf_some_carry_genes' => 'Een deel van de jongen draagt {genes}',
    'pf_add_gene_to_line' => '{gene} toevoegen',
    'pf_carrying_genes' => 'Drager van {genes}',
    'pf_final_cross' => 'Laatste paring',
        'pf_final_note' => 'Een recessieve mutatie is zichtbaar als beide ouders haar doorgeven. Geslachtsgebonden recessief is bij de pop zichtbaar met één kopie van de vader. Dominant is zichtbaar met één kopie van één ouder','pf_final_double'=>'Dit doel vraagt een dubbelfactor ({loci}). Een vogel is alleen dubbelfactor als hij van elke ouder één kopie krijgt',
        'pf_caution_two_alleles' => 'Het doel vraagt één {a} en één {b}. Jongen van de vorige generatie dragen er maar één en zien er gelijk uit; twee dragers van hetzelfde allel geven het doel nooit. Bouw één lijn op uit {color_a} en één uit {color_b} en breng ze hier samen',
    'pf_caution_alike' => 'Van de jongen die er hetzelfde uitzien heeft maar {shares} dit genotype. Uiterlijk is dit niet te zien: bevestig het met een testparing voordat u ze gebruikt',
    'pf_note_early' => 'Dit paar geeft de doelkleur al bij {p}% van de jongen. Verschijnt die, dan zijn de overige stappen niet nodig',
    'pf_caution_siblings' => 'Met maar één lijn zijn dit {ui:kin_full_siblings}: inteeltcoëfficiënt {f}%, volgens "{ui:tab_health}": "{risk}". Doorloop dezelfde stappen in een tweede, niet-verwante lijn en paar van elk een jong',
    'pf_lineage_advice' => 'Tip om inteelt te vermijden: bouw twee aparte lijnen op (vaderlijn en moederlijn) en voeg ze pas bij de laatste paring samen, zodat u nauwe paren ({ui:kin_full_siblings} / {ui:kin_cousins}) vermijdt.',
            'pf_avail_note_difficult' => 'De volgende kleuren zijn zeldzaam en het kan tijd kosten om ze te vinden',
    'pf_avail_note_normal'=>'Verkrijgbaar bij gespecialiseerde kwekers, soms met wachttijd',
],

// ============================================================
// タガログ語 (Tagalog)
// ============================================================
'tl' => [
    'pf_prev_gen_carrier' => 'Carrier mula sa nakaraang henerasyon',
    'pf_multi_carrier' => 'Ibong may lahat ng kailangang mutation',
    'pf_multi_carrier_or_expressing' => 'Ibong may lahat ng kailangang mutation (puwede ring nakikita)',
        // PathFinder クラスメッセージ

    // BreedingPlanner メッセージ

    // エラーメッセージ

    // 色カテゴリー

    // 座位タイプ

    // 座位名

    // 推定関連

    // 確率表示

    // ルート評価

    // 連鎖遺伝関連 (v7)

    // ナビゲーション

    // 汎用

    // 繁殖プランナー拡張

    // ルート詳細

    // プランナー候補
    'pf_avail_badge_difficult' => 'Mahirap makuha',
    'pf_avail_badge_normal' => 'Hindi karaniwan',
        'pf_avail_note_unknown' => 'Walang impormasyon kung gaano kadaling makuha ang mga sumusunod na kulay (hindi ibig sabihin na madali silang makuha)',
    'pf_avail_badge_unknown' => 'Hindi alam kung gaano kadaling makuha',

    // フェーズ推論表示

                    'pf_estimated_gen' => 'Bilang ng henerasyon ng planong ito',
    'bp_production_plan' => 'Plano ng produksyon: {name}',
    'bp_probability' => 'Posibilidad',
        'bp_estimated' => 'Tantya',
    'bp_optimal_pair' => 'Pinakaangkop na pares',
    'bp_possible' => 'Posible',
    'bp_ethics_standard' => 'Babala',
    'bp_ethics_description' => 'May pares sa plano na lumalabag sa hangganang etikal (bawal ang inbreeding coefficient na {F_LIMIT}% pataas). Maaaring mas maraming mahina o hindi mabubuhay na inakay ang malalapit na magkamag-anak (inbreeding depression)',
    'bp_select_target' => 'Pumili ng target na katangian',
            'plan_no_birds_hint' => 'Irehistro muna ang mga ibon sa tab na "{ui:tab_birddb}"',
    'plan_need_both_sex' => 'Kailangan ng parehong lalaki at babae',
    'plan_need_both_sex_hint' => 'Kasalukuyan: {m} lalaki, {f} babae',
    'plan_all_pairs_too_close'=>'Walang pares na maaaring pagparisin', 'plan_target_pairs_too_close' => 'Walang pares na pasok sa pamantayang etikal',
    'bp_goal_produce' => 'Makabuo ng {name}',
    'bp_gene_analysis' => 'Pagsusuri ng Gene',
    'bp_generations_needed' => 'Mga henerasyong kailangan',
    'bp_missing_genes' => 'Mga nawawalang gene',
    'bp_gene_absent' => 'wala (kailangang ipasok)',
    'bp_gene_unknown' => 'hindi alam — sa ilang ibon ay nakatala ang locus na ito bilang “{ui:unknown}” (suriin sa test breeding o sa mga tala)',
    'bp_unknown_assumed_wild' => '{loci}: hindi alam ang genotype — ipinapalagay ng probabilidad na ito ang wild type',
    'plan_new_bird_has_too' => 'nasa stock, ngunit walang kasalukuyang pares na makakagawa nito (dapat taglay rin ito ng bagong ibon)', 'bp_in_stock_needs_gen' => 'nasa stock, ngunit walang kasalukuyang pares na makakagawa nito (kailangan ng isang henerasyon sa pagitan)',
    'bp_raise_carriers' => 'Itabi ang mga inakay na may {gene}',
    'bp_one_gen_possible' => 'Maaaring mabuo sa 1 henerasyon!',
    'bp_final_generation' => 'Huling Henerasyon (Target)',
    'bp_generation_n' => 'Henerasyon {n}',
    'bp_goal' => 'Layunin',
    'bp_need_new_bird' => 'Kailangang kumuha ng ibong may gene na ito',
    'bp_introduce_gene' => 'Ipasok ang gene na {gene}',
    'bp_breeding_plan' => 'Plano ng pagpapalahi: {name}',
    'bp_open_in_familymap' => 'Buksan sa {ui:tab_family}',
    'bp_combination_needed' => 'Kailangang pagsamahin ang mga gene',
        'plan_kin_half_siblings' => 'Ang huling pagpapares ay kasinlapit ng {ui:kin_half_siblings} (F={f}%). Pag-isipang magpasok ng bagong linya.',
    'plan_kin_related' => 'Ang huling henerasyon ay magiging pagpapares ng magkakamag-anak na ibon (F={f}%). Pag-isipang magpasok ng bagong linya.',
    'pf_breeding_scenario' => 'Senaryo ng Pagpapalahi',
    'pf_required_genes' => 'Mga Kailangang Gene',
    'pf_phase_label' => 'Yugto {n}',
        'pf_free_male' => 'Lalaking walang ganitong mutation',
    'pf_free_female' => 'Babaeng walang ganitong mutation',
    'pf_expressing' => 'Ibong nagpapakita',
    'pf_expressing_female' => 'Babaeng nagpapakita',
    'pf_wildtype' => 'Wild type',
    'pf_sf_individual' => 'Ibong {SF}',
    'pf_caution_lookalike' => '{bird}: sa seryeng {colour:green}, halos magkapareho ang itsura ng kulay na ito kapag ang {locus:dark} at {locus:violet} ay {value} at kapag {to}. Ang porsiyento ay para sa ibong {value} (alam mula sa mga magulang o sa test breeding). Kung ibong {to}, iba ang resulta.',
    'pf_split_male' => 'Split na lalaki',
            'pf_all_required_genes' => 'May lahat ng kailangang gene',
    'pf_scenario_wildtype' => 'Pagpapalahi ng Wild Type',
    'pf_scenario_wildtype_desc' => 'Hindi kailangan ng dagdag na gene',
        'pf_scenario_slr_phase1' => 'Bumuo ng lalaking split sa {gene}',
    'pf_scenario_slr_phase2' => 'Bumuo ng ibong nagpapakita ng {gene}',
            'pf_scenario_dom_phase1' => 'Bumuo ng ibong {DF} sa {gene}',
        'pf_scenario_simple' => 'Direktang Pagpapares',
        'pf_scenario_ar_phase1' => 'Bumuo ng mga split sa {gene}',
    'pf_result_split'=>'Tsansa ng split para sa {gene}: {p}% ng lahat ng sisiw ({m}% ng mga lalaki, {f}% ng mga babae)', 'pf_scenario_ar_phase2' => 'Gawing homozygous ang {gene}',
            'pf_phase_final_desc' => 'Ipares ang mga ibong may lahat ng kailangang gene para buuin ang target',
            'pf_phase_n_final' => 'Buuin ang Target',
    'pf_acquire_and_cross_desc' => 'Kumuha ng mga ibong nagpapakita ng {gene1} at ng {gene2}, at ipares ang mga ito',
    'pf_cross_expressing' => 'Ipares ang mga ibong nagpapakita',
    'pf_expressing_trait' => 'Nagpapakita ng {gene}',
    'pf_offspring_carry_both' => 'May ilang anak na magmamana ng {gene1} at {gene2} (tingnan ang pagsusuri ng plano para sa bahagi)',
    'pf_add_expressing_desc' => 'Ipares ang naunang henerasyon sa ibong nagpapakita ng {gene}',
    'pf_some_carry_genes' => 'May {genes} ang ilan sa mga anak',
    'pf_add_gene_to_line' => 'Idagdag ang {gene}',
    'pf_carrying_genes' => 'May {genes}',
    'pf_final_cross' => 'Huling pagpapares',
        'pf_final_note' => 'Lumalabas ang recessive na mutation kapag minana sa parehong magulang. Kung sex-linked recessive, sapat sa babae ang isang kopya mula sa ama. Kung dominant, sapat ang isang kopya mula sa isang magulang','pf_final_double'=>'Kailangan ng target na ito ang double factor ({loci}). Double factor lang ang ibon kapag tumanggap ng tig-isang kopya mula sa bawat magulang',
        'pf_caution_two_alleles' => 'Kailangan ng target ng isang {a} at isang {b}. Isa lang ang dala ng mga inakay ng naunang henerasyon at magkamukha sila; hindi kailanman magbibigay ng target ang dalawang may parehong allele. Bumuo ng isang linya mula sa {color_a} at isa mula sa {color_b}, at pagsamahin dito',
    'pf_caution_alike' => 'Sa mga inakay na magkakamukha, {shares} lang ang may ganitong genotype. Hindi ito mapipili sa itsura, kaya tiyakin muna sa test breeding bago gamitin',
    'pf_note_early' => 'Nagbibigay na ang paresang ito ng target na kulay sa {p}% ng mga inakay. Kapag lumabas ito, hindi na kailangan ang natitirang hakbang',
    'pf_caution_siblings' => 'Kung isang linya lang, {ui:kin_full_siblings} ang paresang ito: inbreeding {f}%, "{risk}" sa "{ui:tab_health}". Gawin ang parehong hakbang sa ikalawang linyang hindi kamag-anak at ipares ang tig-isang inakay',
    'pf_lineage_advice' => 'Payo para maiwasan ang inbreeding: Bumuo ng 2 magkahiwalay na linya (linyang ama at linyang ina) at pagsamahin lamang sa huling pagpapares para maiwasan ang malalapit na pares ({ui:kin_full_siblings} / {ui:kin_cousins}).',
            'pf_avail_note_difficult' => 'Bihira ang mga sumusunod na kulay at maaaring matagalan bago makuha',
    'pf_avail_note_normal'=>'Makukuha sa mga dalubhasang breeder, minsan may paghihintay',
],
];

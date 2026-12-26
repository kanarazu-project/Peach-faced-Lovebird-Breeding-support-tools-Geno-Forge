<?php
/**
 * @license CC BY-NC-SA 4.0
 * Commercial use requires consultation.
 * NPO/Educational use welcome.
 * 
 * 「制度は責任を放棄した。制度外がそれを果たす。」
 * 制度外文明・かならづプロジェクト
 *
 * Agapornis Gene-Forge v6.8
 * guardian.js専用 多言語辞書
 * 
 * @author Shohei Taniguchi
 */

$guardian_translations = [

// ============================================================
// 日本語 (Japanese)
// ============================================================
'ja' => [
    // --- BreedingValidator メッセージ ---
    'bv_danger' => '危険な配合です。生存率低下は不可避です。',
    'bv_warning' => '競走馬では禁忌とされる配合です',
    'bv_sex_male' => '父には♂を指定してください',
    'bv_sex_female' => '母には♀を指定してください',
    'bv_same_bird' => '同一個体です',
    'bv_pedigree_conflict' => 'その鳥は配置できません。個体の血統データを手動で変更してください。',
    
    // --- HealthGuardian INBREEDING_LIMITS reason ---
    'hg_ino_reason' => 'メラニン欠損による免疫脆弱化（ルチノー/クリーミノ/ピュアホワイト共通）',
    'hg_pallid_reason' => 'メラニン減少による免疫脆弱化',
    'hg_fallow_reason' => 'メラニン合成異常による虚弱化',
    'hg_general_reason' => '活力低下',
    
    // --- HealthGuardian RISK_LEVELS label ---
    'risk_critical' => '危険',
    'risk_high' => '高リスク',
    'risk_moderate' => '注意',
    'risk_safe' => '安全',
    
    // --- INO系チェックメッセージ ---
    'ino_limit_exceeded' => '{type}系どうしの交配 {gen}世代目 - 免疫崩壊リスク',
    'ino_limit_warning' => '{type}系どうしの交配 {gen}世代目 - 次世代で限界到達',
    'ino_limit_detail' => '血縁が無くても数えます',
    'ino_limit_action' => '次の世代は、{type}を持たない個体と掛けてください（別血統の{type}でも、続けがけになります）',
    'ino_limit_action_plan' => '次の世代は、{type}を持たない個体と掛けてください（別血統の{type}でも、続けがけになります）',
    
    // --- パリッド系チェックメッセージ ---
    'pallid_limit_exceeded' => 'パリッド系どうしの交配 {gen}世代目 - 虚弱化リスク',
    'pallid_limit_warning' => 'パリッド系どうしの交配 {gen}世代目 - 次世代で限界',
    'pallid_limit_detail' => '血縁が無くても数えます',
    'pallid_limit_action' => '次の世代は、パリッドを持たない個体と掛けてください（別血統のパリッドでも、続けがけになります）',
    'pallid_limit_action_plan' => '次の世代は、パリッドを持たない個体と掛けてください（別血統のパリッドでも、続けがけになります）',
    
    // --- ファロー系チェックメッセージ ---
    'fallow_limit_exceeded' => 'ファロー系どうしの交配 {gen}世代目 - 虚弱化固定リスク',
    'fallow_limit_warning' => 'ファロー系どうしの交配 {gen}世代目 - 次世代で限界',
    'fallow_limit_detail' => '血縁が無くても数えます',
    'fallow_limit_action' => '次の世代は、ファローを持たない個体と掛けてください（別血統のファローでも、続けがけになります）',
    'fallow_limit_action_plan' => '次の世代は、ファローを持たない個体と掛けてください（別血統のファローでも、続けがけになります）',
    
    // --- ダークDF蓄積チェック ---
    'dark_df_message' => 'DF×DF交配 - 体格縮小リスク',
    'dark_df_detail' => '全ての子がDF(D/D)となり、体格縮小の傾向',
    'dark_df_action' => 'SF/ライト個体の導入を推奨',
    
    // --- 近交係数チェック ---
    'f_critical_message' => '近交係数 F={f}% - 繁殖禁止レベル',
    'f_critical_detail' => '親子または全兄弟間に相当',
    'f_critical_action' => '完全に異なる血統の個体を導入してください',
    'f_high_message' => '近交係数 F={f}% - 高リスク',
    'f_high_detail' => '半兄弟間に相当',
    'f_high_action' => '別血統の導入を強く推奨',
    'f_moderate_message' => '近交係数 F={f}%',
    'f_moderate_detail' => 'いとこ間に相当',
    'f_moderate_action' => '継続的な血統管理が必要',
    
    // --- 多重スプリット交配 ---
    'multi_split_message' => '多重スプリット交配 ({m}×{f})',
    'multi_split_detail' => '予測困難な結果や虚弱個体が生じるリスク',
    'multi_split_action' => '目標形質を絞り込み、段階的に固定化',
    
    // --- 一般形質制限 ---
    'general_limit_message' => '一般形質{gen}世代目',
    'general_limit_detail' => '活力低下の可能性',
    'general_limit_action' => '血統全体のリフレッシュを検討',
    
    // --- サマリー ---
    'summary_blocked' => '⛔ 繁殖非推奨: {msg}',
    'summary_no_breed' => '繁殖非推奨',
    'summary_caution' => '注意',
    'summary_high' => '⚠️ 高リスク: {msg}',
    'summary_moderate' => '⚡ 注意事項あり',
    'summary_safe' => '健康リスク: 低',
    
    // --- needsRefresh ---
    'refresh_ino' => 'INO系（ルチノー/クリーミノ/ピュアホワイト）2世代到達',
    'refresh_pallid' => 'パリッド系2世代到達',
    'refresh_fallow' => 'Fallow系2世代到達',
    'refresh_general' => '一般形質4世代到達',
    
    // --- INO系色名フォールバック ---
    'color_pure_white' => 'ピュアホワイト',
    'color_creamino' => 'クリーミノ',
    'color_creamino_seagreen' => 'クリーミノシーグリーン',
    'color_lutino' => 'ルチノー',
    
    // --- 確定/推定ステータス ---
    'status_confirmed' => '✓確定',
    'status_estimated' => '?推定',
    'confirmed_phenotype' => '✓ 確定（表現型）',
],

// ============================================================
// 英語 (English)
// ============================================================
'en' => [
    // --- BreedingValidator メッセージ ---
    'bv_danger' => 'Dangerous pairing. Survival rate reduction is inevitable.',
    'bv_warning' => 'This pairing is prohibited in thoroughbred breeding',
    'bv_sex_male' => 'Please specify a male for the sire',
    'bv_sex_female' => 'Please specify a female for the dam',
    'bv_same_bird' => 'Same individual',
    'bv_pedigree_conflict' => 'Cannot place this bird. Please manually modify the pedigree data.',
    
    // --- HealthGuardian INBREEDING_LIMITS reason ---
    'hg_ino_reason' => 'Immune weakness due to melanin deficiency (Lutino/Creamino/Pure White)',
    'hg_pallid_reason' => 'Immune weakness due to melanin reduction',
    'hg_fallow_reason' => 'Weakness due to melanin synthesis abnormality',
    'hg_general_reason' => 'Decreased vitality',
    
    // --- HealthGuardian RISK_LEVELS label ---
    'risk_critical' => 'Critical',
    'risk_high' => 'High Risk',
    'risk_moderate' => 'Caution',
    'risk_safe' => 'Safe',
    
    // --- INO系チェックメッセージ ---
    'ino_limit_exceeded' => '{type} × same trait, generation {gen} - Immune collapse risk',
    'ino_limit_warning' => '{type} × same trait, generation {gen} - Limit reached next generation',
    'ino_limit_detail' => 'Counted even when the birds are unrelated',
    'ino_limit_action' => 'Pair the next generation with a bird without {type} (an unrelated {type} bird still continues the run)',
    'ino_limit_action_plan' => 'Pair the next generation with a bird without {type} (an unrelated {type} bird still continues the run)',
    
    // --- パリッド系チェックメッセージ ---
    'pallid_limit_exceeded' => 'Pallid × same trait, generation {gen} - Weakness risk',
    'pallid_limit_warning' => 'Pallid × same trait, generation {gen} - Limit next generation',
    'pallid_limit_detail' => 'Counted even when the birds are unrelated',
    'pallid_limit_action' => 'Pair the next generation with a bird without Pallid (an unrelated Pallid bird still continues the run)',
    'pallid_limit_action_plan' => 'Pair the next generation with a bird without Pallid (an unrelated Pallid bird still continues the run)',
    
    // --- ファロー系チェックメッセージ ---
    'fallow_limit_exceeded' => 'Fallow × same trait, generation {gen} - Weakness fixation risk',
    'fallow_limit_warning' => 'Fallow × same trait, generation {gen} - Limit next generation',
    'fallow_limit_detail' => 'Counted even when the birds are unrelated',
    'fallow_limit_action' => 'Pair the next generation with a bird without Fallow (an unrelated Fallow bird still continues the run)',
    'fallow_limit_action_plan' => 'Pair the next generation with a bird without Fallow (an unrelated Fallow bird still continues the run)',
    
    // --- ダークDF蓄積チェック ---
    'dark_df_message' => 'DF×DF breeding - Size reduction risk',
    'dark_df_detail' => 'All offspring will be DF (D/D) with size reduction tendency',
    'dark_df_action' => 'Recommend introducing SF/Light birds',
    
    // --- 近交係数チェック ---
    'f_critical_message' => 'Inbreeding coefficient F={f}% - Breeding prohibited level',
    'f_critical_detail' => 'Equivalent to parent-child or full siblings',
    'f_critical_action' => 'Please introduce birds from completely different bloodline',
    'f_high_message' => 'Inbreeding coefficient F={f}% - High risk',
    'f_high_detail' => 'Equivalent to half siblings',
    'f_high_action' => 'Strongly recommend introducing different bloodline',
    'f_moderate_message' => 'Inbreeding coefficient F={f}%',
    'f_moderate_detail' => 'Equivalent to cousins',
    'f_moderate_action' => 'Continuous bloodline management required',
    
    // --- 多重スプリット交配 ---
    'multi_split_message' => 'Multi-split breeding ({m}×{f})',
    'multi_split_detail' => 'Risk of unpredictable results or weak individuals',
    'multi_split_action' => 'Narrow down target traits and fix gradually',
    
    // --- 一般形質制限 ---
    'general_limit_message' => 'General traits gen {gen}',
    'general_limit_detail' => 'Possible decrease in vitality',
    'general_limit_action' => 'Consider refreshing the entire bloodline',
    
    // --- サマリー ---
    'summary_blocked' => '⛔ Breeding not recommended: {msg}',
    'summary_no_breed' => 'Breeding not recommended',
    'summary_caution' => 'Caution',
    'summary_high' => '⚠️ High risk: {msg}',
    'summary_moderate' => '⚡ Caution required',
    'summary_safe' => 'Health risk: Low',
    
    // --- needsRefresh ---
    'refresh_ino' => 'INO line (Lutino/Creamino/Pure White) reached 2 generations',
    'refresh_pallid' => 'Pallid line reached 2 generations',
    'refresh_fallow' => 'Fallow line reached 2 generations',
    'refresh_general' => 'General traits reached 4 generations',
    
    // --- INO系色名フォールバック ---
    'color_pure_white' => 'Pure White',
    'color_creamino' => 'Creamino',
    'color_creamino_seagreen' => 'Creamino Seagreen',
    'color_lutino' => 'Lutino',
    
    // --- 確定/推定ステータス ---
    'status_confirmed' => '✓Confirmed',
    'status_estimated' => '?Estimated',
    'confirmed_phenotype' => '✓ Confirmed (phenotype)',
],

// ============================================================
// ドイツ語 (German)
// ============================================================
'de' => [
    // --- BreedingValidator メッセージ ---
    'bv_danger' => 'Gefährliche Verpaarung. Reduzierung der Überlebensrate ist unvermeidlich.',
    'bv_warning' => 'Diese Verpaarung ist in der Vollblutzucht verboten',
    'bv_sex_male' => 'Bitte geben Sie ein Männchen als Vater an',
    'bv_sex_female' => 'Bitte geben Sie ein Weibchen als Mutter an',
    'bv_same_bird' => 'Gleiches Individuum',
    'bv_pedigree_conflict' => 'Dieser Vogel kann nicht platziert werden. Bitte ändern Sie die Stammbaumdaten manuell.',
    
    // --- HealthGuardian INBREEDING_LIMITS reason ---
    'hg_ino_reason' => 'Immunschwäche durch Melaninmangel (Lutino/Creamino/Reinweiß)',
    'hg_pallid_reason' => 'Immunschwäche durch Melaninreduktion',
    'hg_fallow_reason' => 'Schwäche durch Melaninsynthesestörung',
    'hg_general_reason' => 'Verminderte Vitalität',
    
    // --- HealthGuardian RISK_LEVELS label ---
    'risk_critical' => 'Kritisch',
    'risk_high' => 'Hohes Risiko',
    'risk_moderate' => 'Vorsicht',
    'risk_safe' => 'Sicher',
    
    // --- INO系チェックメッセージ ---
    'ino_limit_exceeded' => '{type} × gleiches Merkmal, Generation {gen} - Immunkollapsgefahr',
    'ino_limit_warning' => '{type} × gleiches Merkmal, Generation {gen} - Limit nächste Generation erreicht',
    'ino_limit_detail' => 'Zählt auch bei nicht verwandten Vögeln',
    'ino_limit_action' => 'Die nächste Generation mit einem Vogel ohne {type} verpaaren (auch ein unverwandter {type}-Vogel setzt die Reihe fort)',
    'ino_limit_action_plan' => 'Die nächste Generation mit einem Vogel ohne {type} verpaaren (auch ein unverwandter {type}-Vogel setzt die Reihe fort)',
    
    // --- パリッド系チェックメッセージ ---
    'pallid_limit_exceeded' => 'Pallid × gleiches Merkmal, Generation {gen} - Schwächerisiko',
    'pallid_limit_warning' => 'Pallid × gleiches Merkmal, Generation {gen} - Limit nächste Generation',
    'pallid_limit_detail' => 'Zählt auch bei nicht verwandten Vögeln',
    'pallid_limit_action' => 'Die nächste Generation mit einem Vogel ohne Pallid verpaaren (auch ein unverwandter Pallid-Vogel setzt die Reihe fort)',
    'pallid_limit_action_plan' => 'Die nächste Generation mit einem Vogel ohne Pallid verpaaren (auch ein unverwandter Pallid-Vogel setzt die Reihe fort)',
    
    // --- ファロー系チェックメッセージ ---
    'fallow_limit_exceeded' => 'Fallow × gleiches Merkmal, Generation {gen} - Schwächefixierungsrisiko',
    'fallow_limit_warning' => 'Fallow × gleiches Merkmal, Generation {gen} - Limit nächste Generation',
    'fallow_limit_detail' => 'Zählt auch bei nicht verwandten Vögeln',
    'fallow_limit_action' => 'Die nächste Generation mit einem Vogel ohne Fallow verpaaren (auch ein unverwandter Fallow-Vogel setzt die Reihe fort)',
    'fallow_limit_action_plan' => 'Die nächste Generation mit einem Vogel ohne Fallow verpaaren (auch ein unverwandter Fallow-Vogel setzt die Reihe fort)',
    
    // --- ダークDF蓄積チェック ---
    'dark_df_message' => 'DF×DF Zucht - Größenreduktionsrisiko',
    'dark_df_detail' => 'Alle Nachkommen werden DF (D/D) mit Größenreduktionstendenz',
    'dark_df_action' => 'Einführung von SF- oder hellen Vögeln empfohlen',
    
    // --- 近交係数チェック ---
    'f_critical_message' => 'Inzuchtkoeffizient F={f}% - Zuchtverbot',
    'f_critical_detail' => 'Entspricht Eltern-Kind oder Vollgeschwistern',
    'f_critical_action' => 'Bitte führen Sie Vögel aus völlig anderer Blutlinie ein',
    'f_high_message' => 'Inzuchtkoeffizient F={f}% - Hohes Risiko',
    'f_high_detail' => 'Entspricht Halbgeschwistern',
    'f_high_action' => 'Einführung einer anderen Blutlinie dringend empfohlen',
    'f_moderate_message' => 'Inzuchtkoeffizient F={f}%',
    'f_moderate_detail' => 'Entspricht Cousins',
    'f_moderate_action' => 'Kontinuierliches Blutlinienmanagement erforderlich',
    
    // --- 多重スプリット交配 ---
    'multi_split_message' => 'Multi-Spalt-Zucht ({m}×{f})',
    'multi_split_detail' => 'Risiko unvorhersehbarer Ergebnisse oder schwacher Individuen',
    'multi_split_action' => 'Zielmerkmal eingrenzen und schrittweise fixieren',
    
    // --- 一般形質制限 ---
    'general_limit_message' => 'Allgemeine Merkmale Generation {gen}',
    'general_limit_detail' => 'Mögliche Vitalitätsabnahme',
    'general_limit_action' => 'Erwägen Sie eine Auffrischung der gesamten Blutlinie',
    
    // --- サマリー ---
    'summary_blocked' => '⛔ Zucht nicht empfohlen: {msg}',
    'summary_no_breed' => 'Zucht nicht empfohlen',
    'summary_caution' => 'Vorsicht',
    'summary_high' => '⚠️ Hohes Risiko: {msg}',
    'summary_moderate' => '⚡ Vorsicht erforderlich',
    'summary_safe' => 'Gesundheitsrisiko: Niedrig',
    
    // --- needsRefresh ---
    'refresh_ino' => 'INO-Linie (Lutino/Creamino/Reinweiß) hat 2 Generationen erreicht',
    'refresh_pallid' => 'Pallid-Linie hat 2 Generationen erreicht',
    'refresh_fallow' => 'Fallow-Linie hat 2 Generationen erreicht',
    'refresh_general' => 'Allgemeine Merkmale haben 4 Generationen erreicht',
    
    // --- INO系色名フォールバック ---
    'color_pure_white' => 'Reinweiß',
    'color_creamino' => 'Creamino',
    'color_creamino_seagreen' => 'Creamino Seagreen',
    'color_lutino' => 'Lutino',
    
    // --- 確定/推定ステータス ---
    'status_confirmed' => '✓Bestätigt',
    'status_estimated' => '?Geschätzt',
    'confirmed_phenotype' => '✓ Bestätigt (Phänotyp)',
],

// ============================================================
// フランス語 (French)
// ============================================================
'fr' => [
    // --- BreedingValidator メッセージ ---
    'bv_danger' => 'Accouplement dangereux. La réduction du taux de survie est inévitable.',
    'bv_warning' => 'Cet accouplement est interdit dans l\'élevage de pur-sang',
    'bv_sex_male' => 'Veuillez spécifier un mâle comme père',
    'bv_sex_female' => 'Veuillez spécifier une femelle comme mère',
    'bv_same_bird' => 'Même individu',
    'bv_pedigree_conflict' => 'Impossible de placer cet oiseau. Veuillez modifier manuellement les données du pedigree.',
    
    // --- HealthGuardian INBREEDING_LIMITS reason ---
    'hg_ino_reason' => 'Faiblesse immunitaire due à une déficience en mélanine (Lutino/Creamino/Blanc pur)',
    'hg_pallid_reason' => 'Faiblesse immunitaire due à une réduction de mélanine',
    'hg_fallow_reason' => 'Faiblesse due à une anomalie de synthèse de mélanine',
    'hg_general_reason' => 'Diminution de la vitalité',
    
    // --- HealthGuardian RISK_LEVELS label ---
    'risk_critical' => 'Critique',
    'risk_high' => 'Risque élevé',
    'risk_moderate' => 'Prudence',
    'risk_safe' => 'Sûr',
    
    // --- INO系チェックメッセージ ---
    'ino_limit_exceeded' => '{type} × même caractère, génération {gen} - Risque d\'effondrement immunitaire',
    'ino_limit_warning' => '{type} × même caractère, génération {gen} - Limite atteinte prochaine génération',
    'ino_limit_detail' => 'Compté même sans parenté',
    'ino_limit_action' => 'Accouplez la génération suivante avec un oiseau sans {type} (un {type} non apparenté prolonge aussi la série)',
    'ino_limit_action_plan' => 'Accouplez la génération suivante avec un oiseau sans {type} (un {type} non apparenté prolonge aussi la série)',
    
    // --- パリッド系チェックメッセージ ---
    'pallid_limit_exceeded' => 'Pallid × même caractère, génération {gen} - Risque de faiblesse',
    'pallid_limit_warning' => 'Pallid × même caractère, génération {gen} - Limite prochaine génération',
    'pallid_limit_detail' => 'Compté même sans parenté',
    'pallid_limit_action' => 'Accouplez la génération suivante avec un oiseau sans Pallid (un Pallid non apparenté prolonge aussi la série)',
    'pallid_limit_action_plan' => 'Accouplez la génération suivante avec un oiseau sans Pallid (un Pallid non apparenté prolonge aussi la série)',
    
    // --- ファロー系チェックメッセージ ---
    'fallow_limit_exceeded' => 'Fallow × même caractère, génération {gen} - Risque de fixation de faiblesse',
    'fallow_limit_warning' => 'Fallow × même caractère, génération {gen} - Limite prochaine génération',
    'fallow_limit_detail' => 'Compté même sans parenté',
    'fallow_limit_action' => 'Accouplez la génération suivante avec un oiseau sans Fallow (un Fallow non apparenté prolonge aussi la série)',
    'fallow_limit_action_plan' => 'Accouplez la génération suivante avec un oiseau sans Fallow (un Fallow non apparenté prolonge aussi la série)',
    
    // --- ダークDF蓄積チェック ---
    'dark_df_message' => 'Élevage DF×DF - Risque de réduction de taille',
    'dark_df_detail' => 'Toute la descendance sera DF (D/D) avec tendance à la réduction de taille',
    'dark_df_action' => 'Recommandé d\'introduire des oiseaux SF/Clair',
    
    // --- 近交係数チェック ---
    'f_critical_message' => 'Coefficient de consanguinité F={f}% - Niveau d\'interdiction de reproduction',
    'f_critical_detail' => 'Équivalent à parent-enfant ou pleins frères/sœurs',
    'f_critical_action' => 'Veuillez introduire des oiseaux d\'une lignée complètement différente',
    'f_high_message' => 'Coefficient de consanguinité F={f}% - Risque élevé',
    'f_high_detail' => 'Équivalent à demi-frères/sœurs',
    'f_high_action' => 'Fortement recommandé d\'introduire une lignée différente',
    'f_moderate_message' => 'Coefficient de consanguinité F={f}%',
    'f_moderate_detail' => 'Équivalent à cousins',
    'f_moderate_action' => 'Gestion continue de la lignée requise',
    
    // --- 多重スプリット交配 ---
    'multi_split_message' => 'Accouplement multi-porteurs ({m}×{f})',
    'multi_split_detail' => 'Risque de résultats imprévisibles ou d\'individus faibles',
    'multi_split_action' => 'Affiner les traits cibles et fixer progressivement',
    
    // --- 一般形質制限 ---
    'general_limit_message' => 'Traits généraux gén {gen}',
    'general_limit_detail' => 'Possible diminution de la vitalité',
    'general_limit_action' => 'Envisagez de rafraîchir toute la lignée',
    
    // --- サマリー ---
    'summary_blocked' => '⛔ Élevage non recommandé: {msg}',
    'summary_no_breed' => 'Élevage non recommandé',
    'summary_caution' => 'Prudence',
    'summary_high' => '⚠️ Risque élevé: {msg}',
    'summary_moderate' => '⚡ Prudence requise',
    'summary_safe' => 'Risque santé: Faible',
    
    // --- needsRefresh ---
    'refresh_ino' => 'Lignée INO (Lutino/Creamino/Blanc pur) a atteint 2 générations',
    'refresh_pallid' => 'Lignée Pallid a atteint 2 générations',
    'refresh_fallow' => 'Lignée Fallow a atteint 2 générations',
    'refresh_general' => 'Traits généraux ont atteint 4 générations',
    
    // --- INO系色名フォールバック ---
    'color_pure_white' => 'Blanc pur',
    'color_creamino' => 'Creamino',
    'color_creamino_seagreen' => 'Creamino Vert de mer',
    'color_lutino' => 'Lutino',
    
    // --- 確定/推定ステータス ---
    'status_confirmed' => '✓Confirmé',
    'status_estimated' => '?Estimé',
    'confirmed_phenotype' => '✓ Confirmé (phénotype)',
],

// ============================================================
// イタリア語 (Italian)
// ============================================================
'it' => [
    // --- BreedingValidator メッセージ ---
    'bv_danger' => 'Accoppiamento pericoloso. La riduzione del tasso di sopravvivenza è inevitabile.',
    'bv_warning' => 'Questo accoppiamento è vietato nell\'allevamento di purosangue',
    'bv_sex_male' => 'Per favore specifica un maschio come padre',
    'bv_sex_female' => 'Per favore specifica una femmina come madre',
    'bv_same_bird' => 'Stesso individuo',
    'bv_pedigree_conflict' => 'Impossibile posizionare questo uccello. Per favore modifica manualmente i dati del pedigree.',
    
    // --- HealthGuardian INBREEDING_LIMITS reason ---
    'hg_ino_reason' => 'Debolezza immunitaria per carenza di melanina (Lutino/Creamino/Bianco puro)',
    'hg_pallid_reason' => 'Debolezza immunitaria per riduzione di melanina',
    'hg_fallow_reason' => 'Debolezza per anomalia nella sintesi della melanina',
    'hg_general_reason' => 'Diminuzione della vitalità',
    
    // --- HealthGuardian RISK_LEVELS label ---
    'risk_critical' => 'Critico',
    'risk_high' => 'Alto rischio',
    'risk_moderate' => 'Cautela',
    'risk_safe' => 'Sicuro',
    
    // --- INO系チェックメッセージ ---
    'ino_limit_exceeded' => '{type} × stesso carattere, generazione {gen} - Rischio di collasso immunitario',
    'ino_limit_warning' => '{type} × stesso carattere, generazione {gen} - Limite raggiunto prossima generazione',
    'ino_limit_detail' => 'Conta anche senza parentela',
    'ino_limit_action' => 'Accoppia la prossima generazione con un uccello senza {type} (anche un {type} non imparentato continua la serie)',
    'ino_limit_action_plan' => 'Accoppia la prossima generazione con un uccello senza {type} (anche un {type} non imparentato continua la serie)',
    
    // --- パリッド系チェックメッセージ ---
    'pallid_limit_exceeded' => 'Pallid × stesso carattere, generazione {gen} - Rischio di debolezza',
    'pallid_limit_warning' => 'Pallid × stesso carattere, generazione {gen} - Limite prossima generazione',
    'pallid_limit_detail' => 'Conta anche senza parentela',
    'pallid_limit_action' => 'Accoppia la prossima generazione con un uccello senza Pallid (anche un Pallid non imparentato continua la serie)',
    'pallid_limit_action_plan' => 'Accoppia la prossima generazione con un uccello senza Pallid (anche un Pallid non imparentato continua la serie)',
    
    // --- ファロー系チェックメッセージ ---
    'fallow_limit_exceeded' => 'Fallow × stesso carattere, generazione {gen} - Rischio di fissazione debolezza',
    'fallow_limit_warning' => 'Fallow × stesso carattere, generazione {gen} - Limite prossima generazione',
    'fallow_limit_detail' => 'Conta anche senza parentela',
    'fallow_limit_action' => 'Accoppia la prossima generazione con un uccello senza Fallow (anche un Fallow non imparentato continua la serie)',
    'fallow_limit_action_plan' => 'Accoppia la prossima generazione con un uccello senza Fallow (anche un Fallow non imparentato continua la serie)',
    
    // --- ダークDF蓄積チェック ---
    'dark_df_message' => 'Allevamento DF×DF - Rischio riduzione dimensioni',
    'dark_df_detail' => 'Tutta la prole sarà DF (D/D) con tendenza alla riduzione delle dimensioni',
    'dark_df_action' => 'Raccomandato introdurre uccelli SF/Chiaro',
    
    // --- 近交係数チェック ---
    'f_critical_message' => 'Coefficiente consanguineità F={f}% - Livello di divieto riproduzione',
    'f_critical_detail' => 'Equivalente a genitore-figlio o fratelli pieni',
    'f_critical_action' => 'Per favore introduci uccelli da linea completamente diversa',
    'f_high_message' => 'Coefficiente consanguineità F={f}% - Alto rischio',
    'f_high_detail' => 'Equivalente a mezzi fratelli',
    'f_high_action' => 'Fortemente raccomandato introdurre linea diversa',
    'f_moderate_message' => 'Coefficiente consanguineità F={f}%',
    'f_moderate_detail' => 'Equivalente a cugini',
    'f_moderate_action' => 'Richiesta gestione continua della linea',
    
    // --- 多重スプリット交配 ---
    'multi_split_message' => 'Allevamento multi-portatore ({m}×{f})',
    'multi_split_detail' => 'Rischio di risultati imprevedibili o individui deboli',
    'multi_split_action' => 'Restringere i tratti obiettivo e fissare gradualmente',
    
    // --- 一般形質制限 ---
    'general_limit_message' => 'Tratti generali gen {gen}',
    'general_limit_detail' => 'Possibile diminuzione della vitalità',
    'general_limit_action' => 'Considera di rinfrescare l\'intera linea',
    
    // --- サマリー ---
    'summary_blocked' => '⛔ Allevamento non raccomandato: {msg}',
    'summary_no_breed' => 'Allevamento non raccomandato',
    'summary_caution' => 'Cautela',
    'summary_high' => '⚠️ Alto rischio: {msg}',
    'summary_moderate' => '⚡ Cautela richiesta',
    'summary_safe' => 'Rischio salute: Basso',
    
    // --- needsRefresh ---
    'refresh_ino' => 'Linea INO (Lutino/Creamino/Bianco puro) ha raggiunto 2 generazioni',
    'refresh_pallid' => 'Linea Pallid ha raggiunto 2 generazioni',
    'refresh_fallow' => 'Linea Fallow ha raggiunto 2 generazioni',
    'refresh_general' => 'Tratti generali hanno raggiunto 4 generazioni',
    
    // --- INO系色名フォールバック ---
    'color_pure_white' => 'Bianco puro',
    'color_creamino' => 'Creamino',
    'color_creamino_seagreen' => 'Creamino Verde mare',
    'color_lutino' => 'Lutino',
    
    // --- 確定/推定ステータス ---
    'status_confirmed' => '✓Confermato',
    'status_estimated' => '?Stimato',
    'confirmed_phenotype' => '✓ Confermato (fenotipo)',
],

// ============================================================
// スペイン語 (Spanish)
// ============================================================
'es' => [
    // --- BreedingValidator メッセージ ---
    'bv_danger' => 'Apareamiento peligroso. La reducción de la tasa de supervivencia es inevitable.',
    'bv_warning' => 'Este apareamiento está prohibido en la cría de pura sangre',
    'bv_sex_male' => 'Por favor especifique un macho como padre',
    'bv_sex_female' => 'Por favor especifique una hembra como madre',
    'bv_same_bird' => 'Mismo individuo',
    'bv_pedigree_conflict' => 'No se puede colocar esta ave. Por favor modifique manualmente los datos del pedigrí.',
    
    // --- HealthGuardian INBREEDING_LIMITS reason ---
    'hg_ino_reason' => 'Debilidad inmune por deficiencia de melanina (Lutino/Creamino/Blanco puro)',
    'hg_pallid_reason' => 'Debilidad inmune por reducción de melanina',
    'hg_fallow_reason' => 'Debilidad por anomalía en la síntesis de melanina',
    'hg_general_reason' => 'Disminución de la vitalidad',
    
    // --- HealthGuardian RISK_LEVELS label ---
    'risk_critical' => 'Crítico',
    'risk_high' => 'Alto riesgo',
    'risk_moderate' => 'Precaución',
    'risk_safe' => 'Seguro',
    
    // --- INO系チェックメッセージ ---
    'ino_limit_exceeded' => '{type} × mismo carácter, generación {gen} - Riesgo de colapso inmune',
    'ino_limit_warning' => '{type} × mismo carácter, generación {gen} - Límite alcanzado próxima generación',
    'ino_limit_detail' => 'Cuenta aunque no haya parentesco',
    'ino_limit_action' => 'Cruce la próxima generación con un ave sin {type} (un {type} no emparentado también continúa la serie)',
    'ino_limit_action_plan' => 'Cruce la próxima generación con un ave sin {type} (un {type} no emparentado también continúa la serie)',
    
    // --- パリッド系チェックメッセージ ---
    'pallid_limit_exceeded' => 'Pallid × mismo carácter, generación {gen} - Riesgo de debilidad',
    'pallid_limit_warning' => 'Pallid × mismo carácter, generación {gen} - Límite próxima generación',
    'pallid_limit_detail' => 'Cuenta aunque no haya parentesco',
    'pallid_limit_action' => 'Cruce la próxima generación con un ave sin Pallid (un Pallid no emparentado también continúa la serie)',
    'pallid_limit_action_plan' => 'Cruce la próxima generación con un ave sin Pallid (un Pallid no emparentado también continúa la serie)',
    
    // --- ファロー系チェックメッセージ ---
    'fallow_limit_exceeded' => 'Fallow × mismo carácter, generación {gen} - Riesgo de fijación de debilidad',
    'fallow_limit_warning' => 'Fallow × mismo carácter, generación {gen} - Límite próxima generación',
    'fallow_limit_detail' => 'Cuenta aunque no haya parentesco',
    'fallow_limit_action' => 'Cruce la próxima generación con un ave sin Fallow (un Fallow no emparentado también continúa la serie)',
    'fallow_limit_action_plan' => 'Cruce la próxima generación con un ave sin Fallow (un Fallow no emparentado también continúa la serie)',
    
    // --- ダークDF蓄積チェック ---
    'dark_df_message' => 'Cría DF×DF - Riesgo de reducción de tamaño',
    'dark_df_detail' => 'Toda la descendencia será DF (D/D) con tendencia a reducción de tamaño',
    'dark_df_action' => 'Recomendado introducir aves SF/Claro',
    
    // --- 近交係数チェック ---
    'f_critical_message' => 'Coeficiente consanguinidad F={f}% - Nivel de prohibición de cría',
    'f_critical_detail' => 'Equivalente a padre-hijo o hermanos completos',
    'f_critical_action' => 'Por favor introduzca aves de línea completamente diferente',
    'f_high_message' => 'Coeficiente consanguinidad F={f}% - Alto riesgo',
    'f_high_detail' => 'Equivalente a medios hermanos',
    'f_high_action' => 'Fuertemente recomendado introducir línea diferente',
    'f_moderate_message' => 'Coeficiente consanguinidad F={f}%',
    'f_moderate_detail' => 'Equivalente a primos',
    'f_moderate_action' => 'Requiere gestión continua de línea',
    
    // --- 多重スプリット交配 ---
    'multi_split_message' => 'Cría multi-portador ({m}×{f})',
    'multi_split_detail' => 'Riesgo de resultados impredecibles o individuos débiles',
    'multi_split_action' => 'Reducir rasgos objetivo y fijar gradualmente',
    
    // --- 一般形質制限 ---
    'general_limit_message' => 'Rasgos generales gen {gen}',
    'general_limit_detail' => 'Posible disminución de la vitalidad',
    'general_limit_action' => 'Considere refrescar toda la línea',
    
    // --- サマリー ---
    'summary_blocked' => '⛔ Cría no recomendada: {msg}',
    'summary_no_breed' => 'Cría no recomendada',
    'summary_caution' => 'Precaución',
    'summary_high' => '⚠️ Alto riesgo: {msg}',
    'summary_moderate' => '⚡ Precaución requerida',
    'summary_safe' => 'Riesgo salud: Bajo',
    
    // --- needsRefresh ---
    'refresh_ino' => 'Línea INO (Lutino/Creamino/Blanco puro) alcanzó 2 generaciones',
    'refresh_pallid' => 'Línea Pallid alcanzó 2 generaciones',
    'refresh_fallow' => 'Línea Fallow alcanzó 2 generaciones',
    'refresh_general' => 'Rasgos generales alcanzaron 4 generaciones',
    
    // --- INO系色名フォールバック ---
    'color_pure_white' => 'Blanco puro',
    'color_creamino' => 'Creamino',
    'color_creamino_seagreen' => 'Creamino Verde mar',
    'color_lutino' => 'Lutino',
    
    // --- 確定/推定ステータス ---
    'status_confirmed' => '✓Confirmado',
    'status_estimated' => '?Estimado',
    'confirmed_phenotype' => '✓ Confirmado (fenotipo)',
],

// ============================================================
// インドネシア語 (Indonesian)
// ============================================================
'id' => [
    // --- BreedingValidator メッセージ ---
    'bv_danger' => 'Perkawinan berbahaya. Penurunan tingkat kelangsungan hidup tidak dapat dihindari.',
    'bv_warning' => 'Perkawinan ini dilarang dalam pembiakan kuda pacu (Thoroughbred)',
    'bv_sex_male' => 'Silakan tentukan jantan sebagai ayah',
    'bv_sex_female' => 'Silakan tentukan betina sebagai ibu',
    'bv_same_bird' => 'Individu yang sama',
    'bv_pedigree_conflict' => 'Tidak dapat menempatkan burung ini. Silakan ubah data silsilah secara manual.',

    // --- HealthGuardian INBREEDING_LIMITS reason ---
    'hg_ino_reason' => 'Kelemahan imun karena defisiensi melanin (Lutino/Creamino/Pure White)',
    'hg_pallid_reason' => 'Kelemahan imun karena pengurangan melanin',
    'hg_fallow_reason' => 'Kelemahan karena kelainan sintesis melanin',
    'hg_general_reason' => 'Penurunan vitalitas',

    // --- HealthGuardian RISK_LEVELS label ---
    'risk_critical' => 'Kritis',
    'risk_high' => 'Risiko Tinggi',
    'risk_moderate' => 'Perhatian',
    'risk_safe' => 'Aman',

    // --- INO系チェックメッセージ ---
    'ino_limit_exceeded' => '{type} × sifat sama, generasi {gen} - Risiko keruntuhan imun',
    'ino_limit_warning' => '{type} × sifat sama, generasi {gen} - Batas tercapai generasi berikutnya',
    'ino_limit_detail' => 'Dihitung walau tidak berkerabat',
    'ino_limit_action' => 'Kawinkan generasi berikutnya dengan burung tanpa {type} ({type} yang tidak berkerabat pun tetap melanjutkan rangkaian)',
    'ino_limit_action_plan' => 'Kawinkan generasi berikutnya dengan burung tanpa {type} ({type} yang tidak berkerabat pun tetap melanjutkan rangkaian)',

    // --- パリッド系チェックメッセージ ---
    'pallid_limit_exceeded' => 'Pallid × sifat sama, generasi {gen} - Risiko kelemahan',
    'pallid_limit_warning' => 'Pallid × sifat sama, generasi {gen} - Batas generasi berikutnya',
    'pallid_limit_detail' => 'Dihitung walau tidak berkerabat',
    'pallid_limit_action' => 'Kawinkan generasi berikutnya dengan burung tanpa Pallid (Pallid yang tidak berkerabat pun tetap melanjutkan rangkaian)',
    'pallid_limit_action_plan' => 'Kawinkan generasi berikutnya dengan burung tanpa Pallid (Pallid yang tidak berkerabat pun tetap melanjutkan rangkaian)',

    // --- ファロー系チェックメッセージ ---
    'fallow_limit_exceeded' => 'Fallow × sifat sama, generasi {gen} - Risiko fiksasi kelemahan',
    'fallow_limit_warning' => 'Fallow × sifat sama, generasi {gen} - Batas generasi berikutnya',
    'fallow_limit_detail' => 'Dihitung walau tidak berkerabat',
    'fallow_limit_action' => 'Kawinkan generasi berikutnya dengan burung tanpa Fallow (Fallow yang tidak berkerabat pun tetap melanjutkan rangkaian)',
    'fallow_limit_action_plan' => 'Kawinkan generasi berikutnya dengan burung tanpa Fallow (Fallow yang tidak berkerabat pun tetap melanjutkan rangkaian)',

    // --- ダークDF蓄積チェック ---
    'dark_df_message' => 'Perkawinan DF×DF - Risiko pengurangan ukuran',
    'dark_df_detail' => 'Semua keturunan akan DF (D/D) dengan kecenderungan pengurangan ukuran',
    'dark_df_action' => 'Disarankan memasukkan burung SF/Light',

    // --- 近交係数チェック ---
    'f_critical_message' => 'Koefisien inbreeding F={f}% - Level larangan perkawinan',
    'f_critical_detail' => 'Setara dengan orang tua-anak atau saudara kandung penuh',
    'f_critical_action' => 'Silakan masukkan burung dari garis keturunan yang benar-benar berbeda',
    'f_high_message' => 'Koefisien inbreeding F={f}% - Risiko tinggi',
    'f_high_detail' => 'Setara dengan saudara seayah/seibu',
    'f_high_action' => 'Sangat disarankan memasukkan garis keturunan berbeda',
    'f_moderate_message' => 'Koefisien inbreeding F={f}%',
    'f_moderate_detail' => 'Setara dengan sepupu',
    'f_moderate_action' => 'Diperlukan manajemen garis keturunan berkelanjutan',

    // --- 多重スプリット交配 ---
    'multi_split_message' => 'Perkawinan multi-split ({m}×{f})',
    'multi_split_detail' => 'Risiko hasil tak terduga atau individu lemah',
    'multi_split_action' => 'Persempit sifat target dan fiksasi secara bertahap',

    // --- 一般形質制限 ---
    'general_limit_message' => 'Sifat umum gen {gen}',
    'general_limit_detail' => 'Kemungkinan penurunan vitalitas',
    'general_limit_action' => 'Pertimbangkan untuk menyegarkan seluruh garis keturunan',

    // --- サマリー ---
    'summary_blocked' => '⛔ Perkawinan tidak disarankan: {msg}',
    'summary_no_breed' => 'Perkawinan tidak disarankan',
    'summary_caution' => 'Perhatian',
    'summary_high' => '⚠️ Risiko tinggi: {msg}',
    'summary_moderate' => '⚡ Perlu perhatian',
    'summary_safe' => 'Risiko kesehatan: Rendah',

    // --- needsRefresh ---
    'refresh_ino' => 'Garis INO (Lutino/Creamino/Pure White) mencapai 2 generasi',
    'refresh_pallid' => 'Garis Pallid mencapai 2 generasi',
    'refresh_fallow' => 'Garis Fallow mencapai 2 generasi',
    'refresh_general' => 'Sifat umum mencapai 4 generasi',

    // --- INO系色名フォールバック ---
    'color_pure_white' => 'Pure White',
    'color_creamino' => 'Creamino',
    'color_creamino_seagreen' => 'Creamino Seagreen',
    'color_lutino' => 'Lutino',

    // --- 確定/推定ステータス ---
    'status_confirmed' => '✓Terkonfirmasi',
    'status_estimated' => '?Diperkirakan',
    'confirmed_phenotype' => '✓ Terkonfirmasi (fenotipe)',
],

// ============================================================
// タイ語 (Thai)
// ============================================================
'th' => [
    // --- BreedingValidator メッセージ ---
    'bv_danger' => 'การจับคู่อันตราย อัตราการรอดชีวิตลดลงอย่างหลีกเลี่ยงไม่ได้',
    'bv_warning' => 'การจับคู่นี้ต้องห้ามในการเพาะพันธุ์ม้าแข่งพันธุ์แท้',
    'bv_sex_male' => 'กรุณาระบุตัวผู้เป็นพ่อพันธุ์',
    'bv_sex_female' => 'กรุณาระบุตัวเมียเป็นแม่พันธุ์',
    'bv_same_bird' => 'นกตัวเดียวกัน',
    'bv_pedigree_conflict' => 'ไม่สามารถวางนกนี้ได้ กรุณาแก้ไขข้อมูลพงศาวลีด้วยตนเอง',

    // --- HealthGuardian INBREEDING_LIMITS reason ---
    'hg_ino_reason' => 'ภูมิคุ้มกันอ่อนแอเนื่องจากขาดเมลานิน (Lutino/Creamino/Pure White)',
    'hg_pallid_reason' => 'ภูมิคุ้มกันอ่อนแอเนื่องจากเมลานินลดลง',
    'hg_fallow_reason' => 'อ่อนแอเนื่องจากความผิดปกติในการสังเคราะห์เมลานิน',
    'hg_general_reason' => 'ความมีชีวิตชีวาลดลง',

    // --- HealthGuardian RISK_LEVELS label ---
    'risk_critical' => 'วิกฤต',
    'risk_high' => 'ความเสี่ยงสูง',
    'risk_moderate' => 'ระวัง',
    'risk_safe' => 'ปลอดภัย',

    // --- INO系チェックメッセージ ---
    'ino_limit_exceeded' => '{type} × ลักษณะเดียวกัน รุ่นที่ {gen} - เสี่ยงภูมิคุ้มกันล่มสลาย',
    'ino_limit_warning' => '{type} × ลักษณะเดียวกัน รุ่นที่ {gen} - ถึงขีดจำกัดรุ่นถัดไป',
    'ino_limit_detail' => 'นับแม้ไม่ใช่ญาติกัน',
    'ino_limit_action' => 'รุ่นต่อไปให้ผสมกับนกที่ไม่มี {type} (แม้ {type} ที่ไม่ใช่ญาติก็ยังนับต่อเนื่อง)',
    'ino_limit_action_plan' => 'รุ่นต่อไปให้ผสมกับนกที่ไม่มี {type} (แม้ {type} ที่ไม่ใช่ญาติก็ยังนับต่อเนื่อง)',

    // --- パリッド系チェックメッセージ ---
    'pallid_limit_exceeded' => 'Pallid × ลักษณะเดียวกัน รุ่นที่ {gen} - เสี่ยงอ่อนแอ',
    'pallid_limit_warning' => 'Pallid × ลักษณะเดียวกัน รุ่นที่ {gen} - ขีดจำกัดรุ่นถัดไป',
    'pallid_limit_detail' => 'นับแม้ไม่ใช่ญาติกัน',
    'pallid_limit_action' => 'รุ่นต่อไปให้ผสมกับนกที่ไม่มี Pallid (แม้ Pallid ที่ไม่ใช่ญาติก็ยังนับต่อเนื่อง)',
    'pallid_limit_action_plan' => 'รุ่นต่อไปให้ผสมกับนกที่ไม่มี Pallid (แม้ Pallid ที่ไม่ใช่ญาติก็ยังนับต่อเนื่อง)',

    // --- ファロー系チェックメッセージ ---
    'fallow_limit_exceeded' => 'Fallow × ลักษณะเดียวกัน รุ่นที่ {gen} - เสี่ยงตรึงความอ่อนแอ',
    'fallow_limit_warning' => 'Fallow × ลักษณะเดียวกัน รุ่นที่ {gen} - ขีดจำกัดรุ่นถัดไป',
    'fallow_limit_detail' => 'นับแม้ไม่ใช่ญาติกัน',
    'fallow_limit_action' => 'รุ่นต่อไปให้ผสมกับนกที่ไม่มี Fallow (แม้ Fallow ที่ไม่ใช่ญาติก็ยังนับต่อเนื่อง)',
    'fallow_limit_action_plan' => 'รุ่นต่อไปให้ผสมกับนกที่ไม่มี Fallow (แม้ Fallow ที่ไม่ใช่ญาติก็ยังนับต่อเนื่อง)',

    // --- ダークDF蓄積チェック ---
    'dark_df_message' => 'เพาะพันธุ์ DF×DF - เสี่ยงขนาดลดลง',
    'dark_df_detail' => 'ลูกหลานทั้งหมดจะเป็น DF (D/D) มีแนวโน้มขนาดลดลง',
    'dark_df_action' => 'แนะนำให้นำเข้านก SF/Light',

    // --- 近交係数チェック ---
    'f_critical_message' => 'ค่าสัมประสิทธิ์ผสมเลือดชิด F={f}% - ระดับห้ามเพาะพันธุ์',
    'f_critical_detail' => 'เทียบเท่าพ่อแม่-ลูกหรือพี่น้องร่วมบิดามารดา',
    'f_critical_action' => 'กรุณานำเข้านกจากสายพันธุ์ที่ไม่เกี่ยวข้องโดยสิ้นเชิง',
    'f_high_message' => 'ค่าสัมประสิทธิ์ผสมเลือดชิด F={f}% - ความเสี่ยงสูง',
    'f_high_detail' => 'เทียบเท่าพี่น้องต่างบิดาหรือมารดา',
    'f_high_action' => 'แนะนำอย่างยิ่งให้นำเข้าสายพันธุ์อื่น',
    'f_moderate_message' => 'ค่าสัมประสิทธิ์ผสมเลือดชิด F={f}%',
    'f_moderate_detail' => 'เทียบเท่าลูกพี่ลูกน้อง',
    'f_moderate_action' => 'ต้องการการจัดการสายพันธุ์อย่างต่อเนื่อง',

    // --- 多重スプリット交配 ---
    'multi_split_message' => 'เพาะพันธุ์มัลติสปลิท ({m}×{f})',
    'multi_split_detail' => 'เสี่ยงผลลัพธ์ที่ไม่คาดคิดหรือนกอ่อนแอ',
    'multi_split_action' => 'จำกัดลักษณะเป้าหมายและตรึงทีละน้อย',

    // --- 一般形質制限 ---
    'general_limit_message' => 'ลักษณะทั่วไปรุ่นที่ {gen}',
    'general_limit_detail' => 'อาจมีความมีชีวิตชีวาลดลง',
    'general_limit_action' => 'พิจารณาเติมเลือดใหม่ให้ทั้งสายพันธุ์',

    // --- サマリー ---
    'summary_blocked' => '⛔ ไม่แนะนำให้เพาะพันธุ์: {msg}',
    'summary_no_breed' => 'ไม่แนะนำให้เพาะพันธุ์',
    'summary_caution' => 'ระวัง',
    'summary_high' => '⚠️ ความเสี่ยงสูง: {msg}',
    'summary_moderate' => '⚡ ต้องการความระมัดระวัง',
    'summary_safe' => 'ความเสี่ยงสุขภาพ: ต่ำ',

    // --- needsRefresh ---
    'refresh_ino' => 'สาย INO (Lutino/Creamino/Pure White) ถึง 2 รุ่น',
    'refresh_pallid' => 'สาย Pallid ถึง 2 รุ่น',
    'refresh_fallow' => 'สาย Fallow ถึง 2 รุ่น',
    'refresh_general' => 'ลักษณะทั่วไปถึง 4 รุ่น',

    // --- INO系色名フォールバック ---
    'color_pure_white' => 'ขาวบริสุทธิ์',
    'color_creamino' => 'ครีมิโน',
    'color_creamino_seagreen' => 'ครีมิโน ซีกรีน',
    'color_lutino' => 'ลูทิโน',

    // --- 確定/推定ステータス ---
    'status_confirmed' => '✓ยืนยัน',
    'status_estimated' => '?ประมาณ',
    'confirmed_phenotype' => '✓ ยืนยัน (ฟีโนไทป์)',
],

// ============================================================
// ポルトガル語 (Portuguese)
// ============================================================
'pt' => [
    // --- BreedingValidator メッセージ ---
    'bv_danger' => 'Acasalamento perigoso. Redução inevitável da taxa de sobrevivência.',
    'bv_warning' => 'Este acasalamento é proibido na criação de puro-sangue.',
    'bv_sex_male' => 'Por favor especifique um macho como pai.',
    'bv_sex_female' => 'Por favor especifique uma fêmea como mãe.',
    'bv_same_bird' => 'Mesma ave',
    'bv_pedigree_conflict' => 'Não foi possível posicionar esta ave. Por favor ajuste os dados do pedigree manualmente.',

    // --- HealthGuardian INBREEDING_LIMITS reason ---
    'hg_ino_reason' => 'Sistema imunológico enfraquecido devido à deficiência de melanina (Lutino/Creamino/Branco Puro)',
    'hg_pallid_reason' => 'Sistema imunológico enfraquecido devido à redução de melanina',
    'hg_fallow_reason' => 'Fraqueza devido à anormalidade na síntese de melanina',

    // --- リスクレベル表示 ---
    'risk_safe' => 'Seguro',

    // --- INOチェックメッセージ ---

    // --- Pallidチェックメッセージ ---

    // --- Fallowチェックメッセージ ---

    // --- 近交係数チェック ---

    // --- 親子/兄弟関係チェック ---

    // --- 総合評価 ---

    // --- 世代情報 ---

    // --- INO系色名フォールバック ---
    'color_pure_white' => 'Branco Puro',
    'color_creamino' => 'Creamino',
    'color_creamino_seagreen' => 'Creamino Seagreen',
    'color_lutino' => 'Lutino',

    // --- 確定/推定ステータス ---
    'status_confirmed' => '✓Confirmado',
    'status_estimated' => '?Estimado',
    'confirmed_phenotype' => '✓ Confirmado (fenótipo)',
    'hg_general_reason' => 'Diminuição da vitalidade',
    'risk_critical' => 'Crítico',
    'risk_high' => 'Alto risco',
    'risk_moderate' => 'Cautela',
    'ino_limit_exceeded' => '{type} × mesmo caráter, geração {gen} - Risco de colapso imunológico',
    'ino_limit_warning' => '{type} × mesmo caráter, geração {gen} - Limite atingido na próxima geração',
    'ino_limit_detail' => 'Conta mesmo sem parentesco',
    'ino_limit_action' => 'Acasale a próxima geração com uma ave sem {type} (um {type} sem parentesco também continua a série)',
    'ino_limit_action_plan' => 'Acasale a próxima geração com uma ave sem {type} (um {type} sem parentesco também continua a série)',
    'pallid_limit_exceeded' => 'Pálido × mesmo caráter, geração {gen} - Risco de fraqueza',
    'pallid_limit_warning' => 'Pálido × mesmo caráter, geração {gen} - Limite na próxima geração',
    'pallid_limit_detail' => 'Conta mesmo sem parentesco',
    'pallid_limit_action' => 'Acasale a próxima geração com uma ave sem Pallid (um Pallid sem parentesco também continua a série)',
    'pallid_limit_action_plan' => 'Acasale a próxima geração com uma ave sem Pallid (um Pallid sem parentesco também continua a série)',
    'fallow_limit_exceeded' => 'Fallow × mesmo caráter, geração {gen} - Risco de fixação da fraqueza',
    'fallow_limit_warning' => 'Fallow × mesmo caráter, geração {gen} - Limite na próxima geração',
    'fallow_limit_detail' => 'Conta mesmo sem parentesco',
    'fallow_limit_action' => 'Acasale a próxima geração com uma ave sem Fallow (um Fallow sem parentesco também continua a série)',
    'fallow_limit_action_plan' => 'Acasale a próxima geração com uma ave sem Fallow (um Fallow sem parentesco também continua a série)',
    'dark_df_message' => 'Acasalamento DF×DF - Risco de redução do porte',
    'dark_df_detail' => 'Todos os filhotes serão DF (D/D), com tendência à redução do porte',
    'dark_df_action' => 'Recomenda-se introduzir aves SF/claras',
    'f_critical_message' => 'Coeficiente de consanguinidade F={f}% - Nível de criação proibida',
    'f_critical_detail' => 'Equivale a pai-filho ou irmãos completos',
    'f_critical_action' => 'Introduza aves de uma linhagem completamente diferente',
    'f_high_message' => 'Coeficiente de consanguinidade F={f}% - Alto risco',
    'f_high_detail' => 'Equivale a meios-irmãos',
    'f_high_action' => 'Recomenda-se fortemente introduzir outra linhagem',
    'f_moderate_message' => 'Coeficiente de consanguinidade F={f}%',
    'f_moderate_detail' => 'Equivale a primos',
    'f_moderate_action' => 'É necessária uma gestão contínua da linhagem',
    'multi_split_message' => 'Acasalamento de portadores múltiplos ({m}×{f})',
    'multi_split_detail' => 'Risco de resultados imprevisíveis ou de indivíduos fracos',
    'multi_split_action' => 'Restrinja as características alvo e fixe-as gradualmente',
    'general_limit_message' => 'Características gerais, geração {gen}',
    'general_limit_detail' => 'Possível diminuição da vitalidade',
    'general_limit_action' => 'Considere renovar toda a linhagem',
    'summary_blocked' => '⛔ Criação não recomendada: {msg}',
    'summary_no_breed' => 'Criação não recomendada',
    'summary_caution' => 'Cautela',
    'summary_high' => '⚠️ Alto risco: {msg}',
    'summary_moderate' => '⚡ Requer cautela',
    'summary_safe' => 'Risco de saúde: baixo',
    'refresh_ino' => 'Linhagem INO (Lutino/Creamino/Branco puro) atingiu 2 gerações',
    'refresh_pallid' => 'Linhagem Pálido atingiu 2 gerações',
    'refresh_fallow' => 'Linhagem Fallow atingiu 2 gerações',
    'refresh_general' => 'Características gerais atingiram 4 gerações',
],

// ============================================================
// オランダ語 (Dutch)
// ============================================================
'nl' => [
    // --- BreedingValidator メッセージ ---
    'bv_danger' => 'Gevaarlijke paring. Onvermijdelijke afname van overlevingspercentage.',
    'bv_warning' => 'Deze paring is verboden in de volbloedfokkerij',
    'bv_sex_male' => 'Geef een man op als vader',
    'bv_sex_female' => 'Geef een pop op als moeder',
    'bv_same_bird' => 'Dezelfde vogel',
    'bv_pedigree_conflict' => 'Kon deze vogel niet positioneren. Pas de stamboomgegevens handmatig aan.',

    // --- HealthGuardian INBREEDING_LIMITS reason ---
    'hg_ino_reason' => 'Verzwakt immuunsysteem door melaninedeficiëntie (Lutino/Creamino/Puur Wit)',
    'hg_pallid_reason' => 'Verzwakt immuunsysteem door verminderde melanine',
    'hg_fallow_reason' => 'Zwakte door abnormale melaninesynthese',

    // --- リスクレベル表示 ---
    'risk_safe' => 'Veilig',

    // --- INOチェックメッセージ ---

    // --- Pallidチェックメッセージ ---

    // --- Fallowチェックメッセージ ---

    // --- 近交係数チェック ---

    // --- 親子/兄弟関係チェック ---

    // --- 総合評価 ---

    // --- 世代情報 ---

    // --- INO系色名フォールバック ---
    'color_pure_white' => 'Puur Wit',
    'color_creamino' => 'Creamino',
    'color_creamino_seagreen' => 'Creamino Zeegroen',
    'color_lutino' => 'Lutino',

    // --- 確定/推定ステータス ---
    'status_confirmed' => '✓Bevestigd',
    'status_estimated' => '?Geschat',
    'confirmed_phenotype' => '✓ Bevestigd (fenotype)',
    'hg_general_reason' => 'Verminderde vitaliteit',
    'risk_critical' => 'Kritiek',
    'risk_high' => 'Hoog risico',
    'risk_moderate' => 'Let op',
    'ino_limit_exceeded' => '{type} × zelfde kenmerk, generatie {gen} - risico op instorting van het immuunsysteem',
    'ino_limit_warning' => '{type} × zelfde kenmerk, generatie {gen} - limiet bereikt in de volgende generatie',
    'ino_limit_detail' => 'Telt ook zonder verwantschap',
    'ino_limit_action' => 'Koppel de volgende generatie aan een vogel zonder {type} (ook een niet-verwante {type} zet de reeks voort)',
    'ino_limit_action_plan' => 'Koppel de volgende generatie aan een vogel zonder {type} (ook een niet-verwante {type} zet de reeks voort)',
    'pallid_limit_exceeded' => 'Pallid × zelfde kenmerk, generatie {gen} - risico op verzwakking',
    'pallid_limit_warning' => 'Pallid × zelfde kenmerk, generatie {gen} - limiet in de volgende generatie',
    'pallid_limit_detail' => 'Telt ook zonder verwantschap',
    'pallid_limit_action' => 'Koppel de volgende generatie aan een vogel zonder Pallid (ook een niet-verwante Pallid zet de reeks voort)',
    'pallid_limit_action_plan' => 'Koppel de volgende generatie aan een vogel zonder Pallid (ook een niet-verwante Pallid zet de reeks voort)',
    'fallow_limit_exceeded' => 'Fallow × zelfde kenmerk, generatie {gen} - risico dat zwakte wordt vastgelegd',
    'fallow_limit_warning' => 'Fallow × zelfde kenmerk, generatie {gen} - limiet in de volgende generatie',
    'fallow_limit_detail' => 'Telt ook zonder verwantschap',
    'fallow_limit_action' => 'Koppel de volgende generatie aan een vogel zonder Fallow (ook een niet-verwante Fallow zet de reeks voort)',
    'fallow_limit_action_plan' => 'Koppel de volgende generatie aan een vogel zonder Fallow (ook een niet-verwante Fallow zet de reeks voort)',
    'dark_df_message' => 'DF×DF-paring - risico op kleiner formaat',
    'dark_df_detail' => 'Alle jongen worden DF (D/D), met een neiging tot kleiner formaat',
    'dark_df_action' => 'Inbrengen van SF/Light-vogels aanbevolen',
    'f_critical_message' => 'Inteeltcoëfficiënt F={f}% - niveau waarop kweken verboden is',
    'f_critical_detail' => 'Komt overeen met ouder × kind of volle broer × zus',
    'f_critical_action' => 'Breng vogels uit een volledig andere bloedlijn in',
    'f_high_message' => 'Inteeltcoëfficiënt F={f}% - hoog risico',
    'f_high_detail' => 'Komt overeen met halfbroer × halfzus',
    'f_high_action' => 'Inbrengen van een andere bloedlijn sterk aanbevolen',
    'f_moderate_message' => 'Inteeltcoëfficiënt F={f}%',
    'f_moderate_detail' => 'Komt overeen met neef × nicht',
    'f_moderate_action' => 'Voortdurend bloedlijnbeheer vereist',
    'multi_split_message' => 'Paring met meervoudige splits ({m}×{f})',
    'multi_split_detail' => 'Risico op onvoorspelbare resultaten of zwakke vogels',
    'multi_split_action' => 'Beperk de doeleigenschappen en leg ze stapsgewijs vast',
    'general_limit_message' => 'Algemene eigenschappen, generatie {gen}',
    'general_limit_detail' => 'Mogelijke afname van vitaliteit',
    'general_limit_action' => 'Overweeg de hele bloedlijn te verversen',
    'summary_blocked' => '⛔ Kweek afgeraden: {msg}',
    'summary_no_breed' => 'Kweek afgeraden',
    'summary_caution' => 'Let op',
    'summary_high' => '⚠️ Hoog risico: {msg}',
    'summary_moderate' => '⚡ Voorzichtigheid geboden',
    'summary_safe' => 'Gezondheidsrisico: laag',
    'refresh_ino' => 'INO-lijn (Lutino/Creamino/Puur Wit) heeft 2 generaties bereikt',
    'refresh_pallid' => 'Pallid-lijn heeft 2 generaties bereikt',
    'refresh_fallow' => 'Fallow-lijn heeft 2 generaties bereikt',
    'refresh_general' => 'Algemene eigenschappen hebben 4 generaties bereikt',
],

// ============================================================
// タガログ語 (Tagalog)
// ============================================================
'tl' => [
    // --- BreedingValidator メッセージ ---
    'bv_danger' => 'Mapanganib na pagpapares. Hindi maiiwasang pagbaba ng survival rate.',
    'bv_warning' => 'Ang pagpapares na ito ay ipinagbabawal sa pagpapalahi ng thoroughbred',
    'bv_sex_male' => 'Pakitukoy ang lalaki bilang ama.',
    'bv_sex_female' => 'Pakitukoy ang babae bilang ina.',
    'bv_same_bird' => 'Parehong ibon',
    'bv_pedigree_conflict' => 'Hindi maiposisyon ang ibong ito. Manu-manong ayusin ang pedigree data.',

    // --- HealthGuardian INBREEDING_LIMITS reason ---
    'hg_ino_reason' => 'Mahinang immune system dahil sa kakulangan ng melanin (Lutino/Creamino/Pure White)',
    'hg_pallid_reason' => 'Mahinang immune system dahil sa nabawasang melanin',
    'hg_fallow_reason' => 'Kahinaan dahil sa abnormal na melanin synthesis',

    // --- リスクレベル表示 ---
    'risk_safe' => 'Ligtas',

    // --- INOチェックメッセージ ---

    // --- Pallidチェックメッセージ ---

    // --- Fallowチェックメッセージ ---

    // --- 近交係数チェック ---

    // --- 親子/兄弟関係チェック ---

    // --- 総合評価 ---

    // --- 世代情報 ---

    // --- INO系色名フォールバック ---
    'color_pure_white' => 'Pure White',
    'color_creamino' => 'Creamino',
    'color_creamino_seagreen' => 'Creamino Seagreen',
    'color_lutino' => 'Lutino',

    // --- 確定/推定ステータス ---
    'status_confirmed' => '✓Nakumpirma',
    'status_estimated' => '?Tinatantya',
    'confirmed_phenotype' => '✓ Nakumpirma (phenotype)',
    'hg_general_reason' => 'Paghina ng sigla',
    'risk_critical' => 'Kritikal',
    'risk_high' => 'Mataas ang panganib',
    'risk_moderate' => 'Mag-ingat',
    'ino_limit_exceeded' => '{type} × parehong katangian, ika-{gen} henerasyon - Panganib ng pagbagsak ng immune system',
    'ino_limit_warning' => '{type} × parehong katangian, ika-{gen} henerasyon - Aabot sa limitasyon sa susunod na henerasyon',
    'ino_limit_detail' => 'Binibilang kahit hindi magkamag-anak',
    'ino_limit_action' => 'Ipares ang susunod na henerasyon sa ibong walang {type} (kahit hindi kamag-anak na {type} ay nagpapatuloy ng sunod-sunod)',
    'ino_limit_action_plan' => 'Ipares ang susunod na henerasyon sa ibong walang {type} (kahit hindi kamag-anak na {type} ay nagpapatuloy ng sunod-sunod)',
    'pallid_limit_exceeded' => 'Pallid × parehong katangian, ika-{gen} henerasyon - Panganib ng panghihina',
    'pallid_limit_warning' => 'Pallid × parehong katangian, ika-{gen} henerasyon - Limitasyon na sa susunod na henerasyon',
    'pallid_limit_detail' => 'Binibilang kahit hindi magkamag-anak',
    'pallid_limit_action' => 'Ipares ang susunod na henerasyon sa ibong walang Pallid (kahit hindi kamag-anak na Pallid ay nagpapatuloy ng sunod-sunod)',
    'pallid_limit_action_plan' => 'Ipares ang susunod na henerasyon sa ibong walang Pallid (kahit hindi kamag-anak na Pallid ay nagpapatuloy ng sunod-sunod)',
    'fallow_limit_exceeded' => 'Fallow × parehong katangian, ika-{gen} henerasyon - Panganib na maging permanente ang panghihina',
    'fallow_limit_warning' => 'Fallow × parehong katangian, ika-{gen} henerasyon - Limitasyon na sa susunod na henerasyon',
    'fallow_limit_detail' => 'Binibilang kahit hindi magkamag-anak',
    'fallow_limit_action' => 'Ipares ang susunod na henerasyon sa ibong walang Fallow (kahit hindi kamag-anak na Fallow ay nagpapatuloy ng sunod-sunod)',
    'fallow_limit_action_plan' => 'Ipares ang susunod na henerasyon sa ibong walang Fallow (kahit hindi kamag-anak na Fallow ay nagpapatuloy ng sunod-sunod)',
    'dark_df_message' => 'Pagpapares na DF×DF - Panganib ng pagliit ng katawan',
    'dark_df_detail' => 'Lahat ng anak ay magiging DF (D/D) at may tendensiyang lumiit ang katawan',
    'dark_df_action' => 'Inirerekomendang magpasok ng mga ibong SF/Light',
    'f_critical_message' => 'Inbreeding coefficient F={f}% - Antas na ipinagbabawal ang pagpapalahi',
    'f_critical_detail' => 'Katumbas ng magulang-anak o buong magkapatid',
    'f_critical_action' => 'Magpasok ng mga ibon mula sa lubos na ibang lahi',
    'f_high_message' => 'Inbreeding coefficient F={f}% - Mataas ang panganib',
    'f_high_detail' => 'Katumbas ng magkapatid sa isang magulang',
    'f_high_action' => 'Mariing inirerekomenda ang pagpasok ng ibang lahi',
    'f_moderate_message' => 'Inbreeding coefficient F={f}%',
    'f_moderate_detail' => 'Katumbas ng magpinsan',
    'f_moderate_action' => 'Kailangan ng tuloy-tuloy na pamamahala ng lahi',
    'multi_split_message' => 'Pagpapares ng multi-split ({m}×{f})',
    'multi_split_detail' => 'Panganib ng mga resultang mahirap hulaan o ng mahihinang ibon',
    'multi_split_action' => 'Bawasan ang mga target na katangian at i-fix nang paunti-unti',
    'general_limit_message' => 'Mga pangkalahatang katangian, ika-{gen} henerasyon',
    'general_limit_detail' => 'Posibleng paghina ng sigla',
    'general_limit_action' => 'Pag-isipang i-refresh ang buong lahi',
    'summary_blocked' => '⛔ Hindi inirerekomenda ang pagpapalahi: {msg}',
    'summary_no_breed' => 'Hindi inirerekomenda ang pagpapalahi',
    'summary_caution' => 'Mag-ingat',
    'summary_high' => '⚠️ Mataas ang panganib: {msg}',
    'summary_moderate' => '⚡ Kailangang mag-ingat',
    'summary_safe' => 'Panganib sa kalusugan: Mababa',
    'refresh_ino' => 'Umabot na sa 2 henerasyon ang linyang INO (Lutino/Creamino/Pure White)',
    'refresh_pallid' => 'Umabot na sa 2 henerasyon ang linyang Pallid',
    'refresh_fallow' => 'Umabot na sa 2 henerasyon ang linyang Fallow',
    'refresh_general' => 'Umabot na sa 4 na henerasyon ang mga pangkalahatang katangian',
],

];

/**
 * Guardian用言語辞書を取得
 * @return array 現在の言語のGuardian翻訳辞書
 */
function getGuardianLangDict(): array {
    global $guardian_translations;
    $lang = getLang();
    return $guardian_translations[$lang] ?? $guardian_translations['ja'];
}

/**
 * Guardian用翻訳を取得
 * @param string $key 翻訳キー
 * @return string 翻訳されたテキスト
 */
function tg(string $key): string {
    global $guardian_translations;
    $lang = getLang();
    return $guardian_translations[$lang][$key] ?? $guardian_translations['ja'][$key] ?? $key;
}

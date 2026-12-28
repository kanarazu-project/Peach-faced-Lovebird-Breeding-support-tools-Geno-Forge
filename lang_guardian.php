<?php
/**
 * @license CC BY-NC-SA 4.0
 * Commercial use requires consultation.
 * NPO/Educational use welcome.
 * 
 * 「制度は責任を放棄した。制度外がそれを果たす。」
 * 制度外文明・かならづプロジェクト
 *
 * Agapornis Geno-Forge v6.8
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
    'bv_danger' => '近すぎる血縁の組です（親子・全きょうだいにあたる近さ）。子が弱くなるおそれがあります',
    'bv_warning' => '近い血縁の組です（片親が同じきょうだい、祖父母と孫にあたる近さ）。繁殖計画では使いません',
    'bv_sex_male' => '父には♂を指定してください',
    'bv_sex_female' => '母には♀を指定してください',
    'bv_same_bird' => '同一個体です',
    'bv_pedigree_conflict' => 'その鳥は配置できません。個体の血統データを手動で変更してください。',

    // --- HealthGuardian INBREEDING_LIMITS reason ---
    'hg_ino_reason' => '同じ形質を続けて掛けることへの、用心のための上限です。害の大きさを数えた資料は確かめられていません',
    'hg_pallid_reason' => '同じ形質を続けて掛けることへの、用心のための上限です。害の大きさを数えた資料は確かめられていません',
    'hg_fallow_reason' => '同じ形質を続けて掛けることへの、用心のための上限です。害の大きさを数えた資料は確かめられていません',

    // --- HealthGuardian RISK_LEVELS label ---
    'risk_critical' => '繁殖禁止',
    'risk_high' => '高リスク',
    'risk_moderate' => '注意',
    'risk_safe' => '安全',

    // --- INO系チェックメッセージ ---
    'ino_limit_exceeded' => '{type}系どうしの交配 {gen}世代目 - 上限を超えています',
    'ino_limit_warning' => '{type}系どうしの交配 {gen}世代目 - 上限です。次の世代も続けると、交配禁止になります',
    'ino_limit_detail' => '血縁が無くても数えます',
    'ino_limit_action' => 'この組はやめて、{type}を持たない個体と掛けてください（別血統の{type}でも、続けがけになります）',
    'ino_limit_action_plan' => '次の世代は、{type}を持たない個体と掛けてください（別血統の{type}でも、続けがけになります）',

    // --- パリッド系チェックメッセージ ---
    'pallid_limit_exceeded' => '{type}系どうしの交配 {gen}世代目 - 上限を超えています',
    'pallid_limit_warning' => 'パリッド系どうしの交配 {gen}世代目 - 上限です。次の世代も続けると、交配禁止になります',
    'pallid_limit_detail' => '血縁が無くても数えます',
    'pallid_limit_action' => 'この組はやめて、パリッドを持たない個体と掛けてください（別血統のパリッドでも、続けがけになります）',
    'pallid_limit_action_plan' => '次の世代は、パリッドを持たない個体と掛けてください（別血統のパリッドでも、続けがけになります）',

    // --- ファロー系チェックメッセージ ---
    'fallow_limit_exceeded' => '{type}系どうしの交配 {gen}世代目 - 上限を超えています',
    'fallow_limit_warning' => 'ファロー系どうしの交配 {gen}世代目 - 上限です。次の世代も続けると、交配禁止になります',
    'fallow_limit_detail' => '血縁が無くても数えます',
    'fallow_limit_action' => 'この組はやめて、ファローを持たない個体と掛けてください（別血統のファローでも、続けがけになります）',
    'fallow_limit_action_plan' => '次の世代は、ファローを持たない個体と掛けてください（別血統のファローでも、続けがけになります）',

    // --- ダークDF蓄積チェック ---
    'dark_df_message' => 'DF×DF交配 - 体格縮小リスク',
    'dark_df_detail' => '全ての子がDF(D/D)となり、体格縮小の傾向',
    'dark_df_action' => 'SF/ライト個体の導入を推奨',

    // --- 近交係数チェック ---
    'f_critical_message' => '近交係数 F={f}% - 繁殖禁止',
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
    'multi_split_detail' => '子の羽色の種類が増え、見た目だけでは遺伝子型の分からない子が多くなります',
    'multi_split_action' => '目標形質を絞り込み、段階的に固定化',

    // --- 一般形質制限 ---
    'general_limit_message' => '一般形質{gen}世代目',
    'general_limit_detail' => '活力低下の可能性',
    'general_limit_action' => '血統全体のリフレッシュを検討',

    // --- サマリー ---
    'summary_safe' => '健康リスク: 低',

    // --- needsRefresh ---

    // --- INO系色名フォールバック ---

    // --- 確定/推定ステータス ---
    'confirmed_phenotype' => '✓ 確定（表現型）',
    'cert_look' => '見た目では変異なし（出ない個体もいます）',
],

// ============================================================
// 英語 (English)
// ============================================================
'en' => [
    // --- BreedingValidator メッセージ ---
    'bv_danger' => 'These birds are too closely related (as close as parent and chick, or full siblings). The chicks may be weaker',
    'bv_warning' => 'These birds are closely related (as close as half-siblings, or grandparent and grandchild). Breeding plans do not use such pairs',
    'bv_sex_male' => 'Please specify a male for the sire',
    'bv_sex_female' => 'Please specify a female for the dam',
    'bv_same_bird' => 'Same individual',
    'bv_pedigree_conflict' => 'Cannot place this bird. Please manually modify the pedigree data.',

    // --- HealthGuardian INBREEDING_LIMITS reason ---
    'hg_ino_reason' => 'A precautionary limit on repeating the same trait. No source that measures the harm has been confirmed',
    'hg_pallid_reason' => 'A precautionary limit on repeating the same trait. No source that measures the harm has been confirmed',
    'hg_fallow_reason' => 'A precautionary limit on repeating the same trait. No source that measures the harm has been confirmed',

    // --- HealthGuardian RISK_LEVELS label ---
    'risk_critical' => 'Breeding prohibited',
    'risk_high' => 'High Risk',
    'risk_moderate' => 'Caution',
    'risk_safe' => 'Safe',

    // --- INO系チェックメッセージ ---
    'ino_limit_exceeded' => '{type} × same trait, generation {gen} - over the limit',
    'ino_limit_warning' => '{type} × same trait, generation {gen} - This is the limit; one more generation is not allowed',
    'ino_limit_detail' => 'Counted even when the birds are unrelated',
    'ino_limit_action' => 'Do not use this pair. Mate the bird with one without {type} (an unrelated {type} bird still continues the run)',
    'ino_limit_action_plan' => 'Pair the next generation with a bird without {type} (an unrelated {type} bird still continues the run)',

    // --- パリッド系チェックメッセージ ---
    'pallid_limit_exceeded' => '{type} × same trait, generation {gen} - over the limit',
    'pallid_limit_warning' => 'Pallid × same trait, generation {gen} - This is the limit; one more generation is not allowed',
    'pallid_limit_detail' => 'Counted even when the birds are unrelated',
    'pallid_limit_action' => 'Do not use this pair. Mate the bird with one without Pallid (an unrelated Pallid bird still continues the run)',
    'pallid_limit_action_plan' => 'Pair the next generation with a bird without Pallid (an unrelated Pallid bird still continues the run)',

    // --- ファロー系チェックメッセージ ---
    'fallow_limit_exceeded' => '{type} × same trait, generation {gen} - over the limit',
    'fallow_limit_warning' => 'Fallow × same trait, generation {gen} - This is the limit; one more generation is not allowed',
    'fallow_limit_detail' => 'Counted even when the birds are unrelated',
    'fallow_limit_action' => 'Do not use this pair. Mate the bird with one without Fallow (an unrelated Fallow bird still continues the run)',
    'fallow_limit_action_plan' => 'Pair the next generation with a bird without Fallow (an unrelated Fallow bird still continues the run)',

    // --- ダークDF蓄積チェック ---
    'dark_df_message' => 'DF×DF breeding - Size reduction risk',
    'dark_df_detail' => 'All offspring will be DF (D/D) with size reduction tendency',
    'dark_df_action' => 'Recommend introducing SF/Light birds',

    // --- 近交係数チェック ---
    'f_critical_message' => 'Inbreeding coefficient F={f}% - breeding prohibited',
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
    'multi_split_detail' => 'The chicks vary more in colour, and more of them have a genotype that the look does not reveal',
    'multi_split_action' => 'Narrow down target traits and fix gradually',

    // --- 一般形質制限 ---
    'general_limit_message' => 'General traits gen {gen}',
    'general_limit_detail' => 'Possible decrease in vitality',
    'general_limit_action' => 'Consider refreshing the entire bloodline',

    // --- サマリー ---
    'summary_safe' => 'Health risk: Low',

    // --- needsRefresh ---

    // --- INO系色名フォールバック ---

    // --- 確定/推定ステータス ---
    'confirmed_phenotype' => '✓ Confirmed (phenotype)',
    'cert_look' => 'No sign of it (it may stay hidden)',
],

// ============================================================
// ドイツ語 (German)
// ============================================================
'de' => [
    // --- BreedingValidator メッセージ ---
    'bv_danger' => 'Zu nah verwandt (so nah wie Eltern und Kind oder Vollgeschwister). Die Jungen können schwächer sein',
    'bv_warning' => 'Nah verwandt (so nah wie Halbgeschwister oder Großeltern und Enkel). Zuchtpläne verwenden solche Paare nicht',
    'bv_sex_male' => 'Bitte geben Sie ein Männchen als Vater an',
    'bv_sex_female' => 'Bitte geben Sie ein Weibchen als Mutter an',
    'bv_same_bird' => 'Gleiches Individuum',
    'bv_pedigree_conflict' => 'Dieser Vogel kann nicht platziert werden. Bitte ändern Sie die Stammbaumdaten manuell.',

    // --- HealthGuardian INBREEDING_LIMITS reason ---
    'hg_ino_reason' => 'Eine vorsorgliche Grenze für wiederholte Verpaarung desselben Merkmals. Eine Quelle, die den Schaden misst, ist nicht belegt',
    'hg_pallid_reason' => 'Eine vorsorgliche Grenze für wiederholte Verpaarung desselben Merkmals. Eine Quelle, die den Schaden misst, ist nicht belegt',
    'hg_fallow_reason' => 'Eine vorsorgliche Grenze für wiederholte Verpaarung desselben Merkmals. Eine Quelle, die den Schaden misst, ist nicht belegt',

    // --- HealthGuardian RISK_LEVELS label ---
    'risk_critical' => 'Zucht verboten',
    'risk_high' => 'Hohes Risiko',
    'risk_moderate' => 'Vorsicht',
    'risk_safe' => 'Sicher',

    // --- INO系チェックメッセージ ---
    'ino_limit_exceeded' => '{type} × gleiches Merkmal, Generation {gen} - über der Grenze',
    'ino_limit_warning' => '{type} × gleiches Merkmal, Generation {gen} - Das ist die Grenze; eine weitere Generation ist nicht zulässig',
    'ino_limit_detail' => 'Zählt auch bei nicht verwandten Vögeln',
    'ino_limit_action' => 'Dieses Paar nicht verwenden. Mit einem Vogel ohne {type} verpaaren (auch ein unverwandter {type}-Vogel setzt die Reihe fort)',
    'ino_limit_action_plan' => 'Die nächste Generation mit einem Vogel ohne {type} verpaaren (auch ein unverwandter {type}-Vogel setzt die Reihe fort)',

    // --- パリッド系チェックメッセージ ---
    'pallid_limit_exceeded' => '{type} × gleiches Merkmal, Generation {gen} - über der Grenze',
    'pallid_limit_warning' => 'Pallid × gleiches Merkmal, Generation {gen} - Das ist die Grenze; eine weitere Generation ist nicht zulässig',
    'pallid_limit_detail' => 'Zählt auch bei nicht verwandten Vögeln',
    'pallid_limit_action' => 'Dieses Paar nicht verwenden. Mit einem Vogel ohne Pallid verpaaren (auch ein unverwandter Pallid-Vogel setzt die Reihe fort)',
    'pallid_limit_action_plan' => 'Die nächste Generation mit einem Vogel ohne Pallid verpaaren (auch ein unverwandter Pallid-Vogel setzt die Reihe fort)',

    // --- ファロー系チェックメッセージ ---
    'fallow_limit_exceeded' => '{type} × gleiches Merkmal, Generation {gen} - über der Grenze',
    'fallow_limit_warning' => 'Fallow × gleiches Merkmal, Generation {gen} - Das ist die Grenze; eine weitere Generation ist nicht zulässig',
    'fallow_limit_detail' => 'Zählt auch bei nicht verwandten Vögeln',
    'fallow_limit_action' => 'Dieses Paar nicht verwenden. Mit einem Vogel ohne Fallow verpaaren (auch ein unverwandter Fallow-Vogel setzt die Reihe fort)',
    'fallow_limit_action_plan' => 'Die nächste Generation mit einem Vogel ohne Fallow verpaaren (auch ein unverwandter Fallow-Vogel setzt die Reihe fort)',

    // --- ダークDF蓄積チェック ---
    'dark_df_message' => 'DF×DF Zucht - Größenreduktionsrisiko',
    'dark_df_detail' => 'Alle Nachkommen werden DF (D/D) mit Größenreduktionstendenz',
    'dark_df_action' => 'Einführung von SF- oder hellen Vögeln empfohlen',

    // --- 近交係数チェック ---
    'f_critical_message' => 'Inzuchtkoeffizient F={f}% - Zucht verboten',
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
    'multi_split_detail' => 'Die Jungvögel fallen in mehr Farben, und bei mehr von ihnen verrät das Aussehen den Genotyp nicht',
    'multi_split_action' => 'Zielmerkmal eingrenzen und schrittweise fixieren',

    // --- 一般形質制限 ---
    'general_limit_message' => 'Allgemeine Merkmale Generation {gen}',
    'general_limit_detail' => 'Mögliche Vitalitätsabnahme',
    'general_limit_action' => 'Erwägen Sie eine Auffrischung der gesamten Blutlinie',

    // --- サマリー ---
    'summary_safe' => 'Gesundheitsrisiko: Niedrig',

    // --- needsRefresh ---

    // --- INO系色名フォールバック ---

    // --- 確定/推定ステータス ---
    'confirmed_phenotype' => '✓ Bestätigt (Phänotyp)',
    'cert_look' => 'Nicht sichtbar (kann verborgen bleiben)',
],

// ============================================================
// フランス語 (French)
// ============================================================
'fr' => [
    // --- BreedingValidator メッセージ ---
    'bv_danger' => 'Parenté trop proche (aussi proche que parent-enfant ou frère et sœur). Les jeunes peuvent être plus faibles',
    'bv_warning' => 'Parenté proche (comme demi-frère et demi-sœur, ou grand-parent et petit-enfant). Les plans d’élevage n’utilisent pas ces couples',
    'bv_sex_male' => 'Veuillez spécifier un mâle comme père',
    'bv_sex_female' => 'Veuillez spécifier une femelle comme mère',
    'bv_same_bird' => 'Même individu',
    'bv_pedigree_conflict' => 'Impossible de placer cet oiseau. Veuillez modifier manuellement les données du pedigree.',

    // --- HealthGuardian INBREEDING_LIMITS reason ---
    'hg_ino_reason' => 'Limite de précaution à la répétition du même caractère. Aucune source mesurant le dommage n\'a été confirmée',
    'hg_pallid_reason' => 'Limite de précaution à la répétition du même caractère. Aucune source mesurant le dommage n\'a été confirmée',
    'hg_fallow_reason' => 'Limite de précaution à la répétition du même caractère. Aucune source mesurant le dommage n\'a été confirmée',

    // --- HealthGuardian RISK_LEVELS label ---
    'risk_critical' => 'Élevage interdit',
    'risk_high' => 'Risque élevé',
    'risk_moderate' => 'Prudence',
    'risk_safe' => 'Sûr',

    // --- INO系チェックメッセージ ---
    'ino_limit_exceeded' => '{type} × même caractère, génération {gen} - limite dépassée',
    'ino_limit_warning' => '{type} × même caractère, génération {gen} - C’est la limite ; une génération de plus n’est pas permise',
    'ino_limit_detail' => 'Compté même sans parenté',
    'ino_limit_action' => 'N’utilisez pas ce couple. Accouplez avec un oiseau sans {type} (un {type} non apparenté prolonge aussi la série)',
    'ino_limit_action_plan' => 'Accouplez la génération suivante avec un oiseau sans {type} (un {type} non apparenté prolonge aussi la série)',

    // --- パリッド系チェックメッセージ ---
    'pallid_limit_exceeded' => '{type} × même caractère, génération {gen} - limite dépassée',
    'pallid_limit_warning' => 'Pallid × même caractère, génération {gen} - C’est la limite ; une génération de plus n’est pas permise',
    'pallid_limit_detail' => 'Compté même sans parenté',
    'pallid_limit_action' => 'N’utilisez pas ce couple. Accouplez avec un oiseau sans Pallid (un Pallid non apparenté prolonge aussi la série)',
    'pallid_limit_action_plan' => 'Accouplez la génération suivante avec un oiseau sans Pallid (un Pallid non apparenté prolonge aussi la série)',

    // --- ファロー系チェックメッセージ ---
    'fallow_limit_exceeded' => '{type} × même caractère, génération {gen} - limite dépassée',
    'fallow_limit_warning' => 'Fallow × même caractère, génération {gen} - C’est la limite ; une génération de plus n’est pas permise',
    'fallow_limit_detail' => 'Compté même sans parenté',
    'fallow_limit_action' => 'N’utilisez pas ce couple. Accouplez avec un oiseau sans Fallow (un Fallow non apparenté prolonge aussi la série)',
    'fallow_limit_action_plan' => 'Accouplez la génération suivante avec un oiseau sans Fallow (un Fallow non apparenté prolonge aussi la série)',

    // --- ダークDF蓄積チェック ---
    'dark_df_message' => 'Élevage DF×DF - Risque de réduction de taille',
    'dark_df_detail' => 'Toute la descendance sera DF (D/D) avec tendance à la réduction de taille',
    'dark_df_action' => 'Recommandé d\'introduire des oiseaux SF/Clair',

    // --- 近交係数チェック ---
    'f_critical_message' => 'Coefficient de consanguinité F={f}% - élevage interdit',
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
    'multi_split_detail' => 'Les jeunes auront plus de couleurs différentes, et plus d\'entre eux un génotype que l\'apparence ne révèle pas',
    'multi_split_action' => 'Affiner les traits cibles et fixer progressivement',

    // --- 一般形質制限 ---
    'general_limit_message' => 'Traits généraux gén {gen}',
    'general_limit_detail' => 'Possible diminution de la vitalité',
    'general_limit_action' => 'Envisagez de rafraîchir toute la lignée',

    // --- サマリー ---
    'summary_safe' => 'Risque santé: Faible',

    // --- needsRefresh ---

    // --- INO系色名フォールバック ---

    // --- 確定/推定ステータス ---
    'confirmed_phenotype' => '✓ Confirmé (phénotype)',
    'cert_look' => 'Non visible (peut rester caché)',
],

// ============================================================
// イタリア語 (Italian)
// ============================================================
'it' => [
    // --- BreedingValidator メッセージ ---
    'bv_danger' => 'Parentela troppo stretta (come genitore e figlio o fratelli pieni). I piccoli possono essere più deboli',
    'bv_warning' => 'Parentela stretta (come fratellastri o nonno e nipote). I piani di allevamento non usano queste coppie',
    'bv_sex_male' => 'Per favore specifica un maschio come padre',
    'bv_sex_female' => 'Per favore specifica una femmina come madre',
    'bv_same_bird' => 'Stesso individuo',
    'bv_pedigree_conflict' => 'Impossibile posizionare questo uccello. Per favore modifica manualmente i dati del pedigree.',

    // --- HealthGuardian INBREEDING_LIMITS reason ---
    'hg_ino_reason' => 'Limite prudenziale alla ripetizione dello stesso carattere. Nessuna fonte che misuri il danno è stata confermata',
    'hg_pallid_reason' => 'Limite prudenziale alla ripetizione dello stesso carattere. Nessuna fonte che misuri il danno è stata confermata',
    'hg_fallow_reason' => 'Limite prudenziale alla ripetizione dello stesso carattere. Nessuna fonte che misuri il danno è stata confermata',

    // --- HealthGuardian RISK_LEVELS label ---
    'risk_critical' => 'Allevamento vietato',
    'risk_high' => 'Alto rischio',
    'risk_moderate' => 'Cautela',
    'risk_safe' => 'Sicuro',

    // --- INO系チェックメッセージ ---
    'ino_limit_exceeded' => '{type} × stesso carattere, generazione {gen} - oltre il limite',
    'ino_limit_warning' => '{type} × stesso carattere, generazione {gen} - È il limite; un’altra generazione non è ammessa',
    'ino_limit_detail' => 'Conta anche senza parentela',
    'ino_limit_action' => 'Non usare questa coppia. Accoppiare con un soggetto senza {type} (anche un {type} non imparentato continua la serie)',
    'ino_limit_action_plan' => 'Accoppia la prossima generazione con un uccello senza {type} (anche un {type} non imparentato continua la serie)',

    // --- パリッド系チェックメッセージ ---
    'pallid_limit_exceeded' => '{type} × stesso carattere, generazione {gen} - oltre il limite',
    'pallid_limit_warning' => 'Pallid × stesso carattere, generazione {gen} - È il limite; un’altra generazione non è ammessa',
    'pallid_limit_detail' => 'Conta anche senza parentela',
    'pallid_limit_action' => 'Non usare questa coppia. Accoppiare con un soggetto senza Pallid (anche un Pallid non imparentato continua la serie)',
    'pallid_limit_action_plan' => 'Accoppia la prossima generazione con un uccello senza Pallid (anche un Pallid non imparentato continua la serie)',

    // --- ファロー系チェックメッセージ ---
    'fallow_limit_exceeded' => '{type} × stesso carattere, generazione {gen} - oltre il limite',
    'fallow_limit_warning' => 'Fallow × stesso carattere, generazione {gen} - È il limite; un’altra generazione non è ammessa',
    'fallow_limit_detail' => 'Conta anche senza parentela',
    'fallow_limit_action' => 'Non usare questa coppia. Accoppiare con un soggetto senza Fallow (anche un Fallow non imparentato continua la serie)',
    'fallow_limit_action_plan' => 'Accoppia la prossima generazione con un uccello senza Fallow (anche un Fallow non imparentato continua la serie)',

    // --- ダークDF蓄積チェック ---
    'dark_df_message' => 'Allevamento DF×DF - Rischio riduzione dimensioni',
    'dark_df_detail' => 'Tutta la prole sarà DF (D/D) con tendenza alla riduzione delle dimensioni',
    'dark_df_action' => 'Raccomandato introdurre uccelli SF/Chiaro',

    // --- 近交係数チェック ---
    'f_critical_message' => 'Coefficiente consanguineità F={f}% - allevamento vietato',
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
    'multi_split_detail' => 'I piccoli avranno più colori diversi e più spesso un genotipo che l\'aspetto non rivela',
    'multi_split_action' => 'Restringere i tratti obiettivo e fissare gradualmente',

    // --- 一般形質制限 ---
    'general_limit_message' => 'Tratti generali gen {gen}',
    'general_limit_detail' => 'Possibile diminuzione della vitalità',
    'general_limit_action' => 'Considera di rinfrescare l\'intera linea',

    // --- サマリー ---
    'summary_safe' => 'Rischio salute: Basso',

    // --- needsRefresh ---

    // --- INO系色名フォールバック ---

    // --- 確定/推定ステータス ---
    'confirmed_phenotype' => '✓ Confermato (fenotipo)',
    'cert_look' => 'Non visibile (può restare nascosto)',
],

// ============================================================
// スペイン語 (Spanish)
// ============================================================
'es' => [
    // --- BreedingValidator メッセージ ---
    'bv_danger' => 'Parentesco demasiado cercano (como padre e hijo o hermanos completos). Las crías pueden ser más débiles',
    'bv_warning' => 'Parentesco cercano (como medios hermanos o abuelo y nieto). Los planes de cría no usan estas parejas',
    'bv_sex_male' => 'Por favor especifique un macho como padre',
    'bv_sex_female' => 'Por favor especifique una hembra como madre',
    'bv_same_bird' => 'Mismo individuo',
    'bv_pedigree_conflict' => 'No se puede colocar esta ave. Por favor modifique manualmente los datos del pedigrí.',

    // --- HealthGuardian INBREEDING_LIMITS reason ---
    'hg_ino_reason' => 'Límite de precaución para repetir el mismo carácter. No se ha confirmado ninguna fuente que mida el daño',
    'hg_pallid_reason' => 'Límite de precaución para repetir el mismo carácter. No se ha confirmado ninguna fuente que mida el daño',
    'hg_fallow_reason' => 'Límite de precaución para repetir el mismo carácter. No se ha confirmado ninguna fuente que mida el daño',

    // --- HealthGuardian RISK_LEVELS label ---
    'risk_critical' => 'Cría prohibida',
    'risk_high' => 'Alto riesgo',
    'risk_moderate' => 'Precaución',
    'risk_safe' => 'Seguro',

    // --- INO系チェックメッセージ ---
    'ino_limit_exceeded' => '{type} × mismo carácter, generación {gen} - supera el límite',
    'ino_limit_warning' => '{type} × mismo carácter, generación {gen} - Es el límite; una generación más no se permite',
    'ino_limit_detail' => 'Cuenta aunque no haya parentesco',
    'ino_limit_action' => 'No use esta pareja. Cruce con un ave sin {type} (un {type} no emparentado también continúa la serie)',
    'ino_limit_action_plan' => 'Cruce la próxima generación con un ave sin {type} (un {type} no emparentado también continúa la serie)',

    // --- パリッド系チェックメッセージ ---
    'pallid_limit_exceeded' => '{type} × mismo carácter, generación {gen} - supera el límite',
    'pallid_limit_warning' => 'Pallid × mismo carácter, generación {gen} - Es el límite; una generación más no se permite',
    'pallid_limit_detail' => 'Cuenta aunque no haya parentesco',
    'pallid_limit_action' => 'No use esta pareja. Cruce con un ave sin Pallid (un Pallid no emparentado también continúa la serie)',
    'pallid_limit_action_plan' => 'Cruce la próxima generación con un ave sin Pallid (un Pallid no emparentado también continúa la serie)',

    // --- ファロー系チェックメッセージ ---
    'fallow_limit_exceeded' => '{type} × mismo carácter, generación {gen} - supera el límite',
    'fallow_limit_warning' => 'Fallow × mismo carácter, generación {gen} - Es el límite; una generación más no se permite',
    'fallow_limit_detail' => 'Cuenta aunque no haya parentesco',
    'fallow_limit_action' => 'No use esta pareja. Cruce con un ave sin Fallow (un Fallow no emparentado también continúa la serie)',
    'fallow_limit_action_plan' => 'Cruce la próxima generación con un ave sin Fallow (un Fallow no emparentado también continúa la serie)',

    // --- ダークDF蓄積チェック ---
    'dark_df_message' => 'Cría DF×DF - Riesgo de reducción de tamaño',
    'dark_df_detail' => 'Toda la descendencia será DF (D/D) con tendencia a reducción de tamaño',
    'dark_df_action' => 'Recomendado introducir aves SF/Claro',

    // --- 近交係数チェック ---
    'f_critical_message' => 'Coeficiente consanguinidad F={f}% - cría prohibida',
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
    'multi_split_detail' => 'Las crías saldrán en más colores y más de ellas tendrán un genotipo que el aspecto no revela',
    'multi_split_action' => 'Reducir rasgos objetivo y fijar gradualmente',

    // --- 一般形質制限 ---
    'general_limit_message' => 'Rasgos generales gen {gen}',
    'general_limit_detail' => 'Posible disminución de la vitalidad',
    'general_limit_action' => 'Considere refrescar toda la línea',

    // --- サマリー ---
    'summary_safe' => 'Riesgo salud: Bajo',

    // --- needsRefresh ---

    // --- INO系色名フォールバック ---

    // --- 確定/推定ステータス ---
    'confirmed_phenotype' => '✓ Confirmado (fenotipo)',
    'cert_look' => 'No visible (puede quedar oculto)',
],

// ============================================================
// インドネシア語 (Indonesian)
// ============================================================
'id' => [
    // --- BreedingValidator メッセージ ---
    'bv_danger' => 'Kekerabatan terlalu dekat (sedekat induk dan anak, atau saudara kandung). Anaknya bisa lebih lemah',
    'bv_warning' => 'Kekerabatan dekat (sedekat saudara seayah atau seibu, atau kakek-nenek dan cucu). Rencana pembiakan tidak memakai pasangan seperti ini',
    'bv_sex_male' => 'Silakan tentukan jantan sebagai ayah',
    'bv_sex_female' => 'Silakan tentukan betina sebagai ibu',
    'bv_same_bird' => 'Individu yang sama',
    'bv_pedigree_conflict' => 'Tidak dapat menempatkan burung ini. Silakan ubah data silsilah secara manual.',

    // --- HealthGuardian INBREEDING_LIMITS reason ---
    'hg_ino_reason' => 'Batas kehati-hatian untuk pengulangan sifat yang sama. Belum ada sumber terkonfirmasi yang mengukur bahayanya',
    'hg_pallid_reason' => 'Batas kehati-hatian untuk pengulangan sifat yang sama. Belum ada sumber terkonfirmasi yang mengukur bahayanya',
    'hg_fallow_reason' => 'Batas kehati-hatian untuk pengulangan sifat yang sama. Belum ada sumber terkonfirmasi yang mengukur bahayanya',

    // --- HealthGuardian RISK_LEVELS label ---
    'risk_critical' => 'Perkawinan dilarang',
    'risk_high' => 'Risiko Tinggi',
    'risk_moderate' => 'Perhatian',
    'risk_safe' => 'Aman',

    // --- INO系チェックメッセージ ---
    'ino_limit_exceeded' => '{type} × sifat sama, generasi {gen} - melewati batas',
    'ino_limit_warning' => '{type} × sifat sama, generasi {gen} - Ini batasnya; satu generasi lagi tidak diperbolehkan',
    'ino_limit_detail' => 'Dihitung walau tidak berkerabat',
    'ino_limit_action' => 'Jangan pakai pasangan ini. Kawinkan dengan burung tanpa {type} ({type} yang tidak berkerabat pun tetap melanjutkan rangkaian)',
    'ino_limit_action_plan' => 'Kawinkan generasi berikutnya dengan burung tanpa {type} ({type} yang tidak berkerabat pun tetap melanjutkan rangkaian)',

    // --- パリッド系チェックメッセージ ---
    'pallid_limit_exceeded' => '{type} × sifat sama, generasi {gen} - melewati batas',
    'pallid_limit_warning' => 'Pallid × sifat sama, generasi {gen} - Ini batasnya; satu generasi lagi tidak diperbolehkan',
    'pallid_limit_detail' => 'Dihitung walau tidak berkerabat',
    'pallid_limit_action' => 'Jangan pakai pasangan ini. Kawinkan dengan burung tanpa Pallid (Pallid yang tidak berkerabat pun tetap melanjutkan rangkaian)',
    'pallid_limit_action_plan' => 'Kawinkan generasi berikutnya dengan burung tanpa Pallid (Pallid yang tidak berkerabat pun tetap melanjutkan rangkaian)',

    // --- ファロー系チェックメッセージ ---
    'fallow_limit_exceeded' => '{type} × sifat sama, generasi {gen} - melewati batas',
    'fallow_limit_warning' => 'Fallow × sifat sama, generasi {gen} - Ini batasnya; satu generasi lagi tidak diperbolehkan',
    'fallow_limit_detail' => 'Dihitung walau tidak berkerabat',
    'fallow_limit_action' => 'Jangan pakai pasangan ini. Kawinkan dengan burung tanpa Fallow (Fallow yang tidak berkerabat pun tetap melanjutkan rangkaian)',
    'fallow_limit_action_plan' => 'Kawinkan generasi berikutnya dengan burung tanpa Fallow (Fallow yang tidak berkerabat pun tetap melanjutkan rangkaian)',

    // --- ダークDF蓄積チェック ---
    'dark_df_message' => 'Perkawinan DF×DF - Risiko pengurangan ukuran',
    'dark_df_detail' => 'Semua keturunan akan DF (D/D) dengan kecenderungan pengurangan ukuran',
    'dark_df_action' => 'Disarankan memasukkan burung SF/Light',

    // --- 近交係数チェック ---
    'f_critical_message' => 'Koefisien inbreeding F={f}% - perkawinan dilarang',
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
    'multi_split_detail' => 'Warna anak lebih beragam, dan lebih banyak anak yang genotipenya tidak terlihat dari penampilan',
    'multi_split_action' => 'Persempit sifat target dan fiksasi secara bertahap',

    // --- 一般形質制限 ---
    'general_limit_message' => 'Sifat umum gen {gen}',
    'general_limit_detail' => 'Kemungkinan penurunan vitalitas',
    'general_limit_action' => 'Pertimbangkan untuk menyegarkan seluruh garis keturunan',

    // --- サマリー ---
    'summary_safe' => 'Risiko kesehatan: Rendah',

    // --- needsRefresh ---

    // --- INO系色名フォールバック ---

    // --- 確定/推定ステータス ---
    'confirmed_phenotype' => '✓ Terkonfirmasi (fenotipe)',
    'cert_look' => 'Tidak terlihat (bisa tersembunyi)',
],

// ============================================================
// タイ語 (Thai)
// ============================================================
'th' => [
    // --- BreedingValidator メッセージ ---
    'bv_danger' => 'เป็นญาติใกล้ชิดเกินไป (ใกล้เท่าพ่อแม่กับลูก หรือพี่น้องร่วมพ่อแม่) ลูกอาจอ่อนแอลง',
    'bv_warning' => 'เป็นญาติใกล้ชิด (ใกล้เท่าพี่น้องที่มีพ่อหรือแม่ร่วมกัน หรือปู่ย่าตายายกับหลาน) แผนผสมพันธุ์จะไม่ใช้คู่แบบนี้',
    'bv_sex_male' => 'กรุณาระบุตัวผู้เป็นพ่อพันธุ์',
    'bv_sex_female' => 'กรุณาระบุตัวเมียเป็นแม่พันธุ์',
    'bv_same_bird' => 'นกตัวเดียวกัน',
    'bv_pedigree_conflict' => 'ไม่สามารถวางนกนี้ได้ กรุณาแก้ไขข้อมูลพงศาวลีด้วยตนเอง',

    // --- HealthGuardian INBREEDING_LIMITS reason ---
    'hg_ino_reason' => 'ขีดจำกัดเพื่อความระมัดระวังในการผสมลักษณะเดิมซ้ำ ยังไม่พบแหล่งข้อมูลที่วัดผลเสียได้',
    'hg_pallid_reason' => 'ขีดจำกัดเพื่อความระมัดระวังในการผสมลักษณะเดิมซ้ำ ยังไม่พบแหล่งข้อมูลที่วัดผลเสียได้',
    'hg_fallow_reason' => 'ขีดจำกัดเพื่อความระมัดระวังในการผสมลักษณะเดิมซ้ำ ยังไม่พบแหล่งข้อมูลที่วัดผลเสียได้',

    // --- HealthGuardian RISK_LEVELS label ---
    'risk_critical' => 'ห้ามผสมพันธุ์',
    'risk_high' => 'ความเสี่ยงสูง',
    'risk_moderate' => 'ระวัง',
    'risk_safe' => 'ปลอดภัย',

    // --- INO系チェックメッセージ ---
    'ino_limit_exceeded' => '{type} × ลักษณะเดียวกัน รุ่นที่ {gen} - เกินขีดจำกัด',
    'ino_limit_warning' => '{type} × ลักษณะเดียวกัน รุ่นที่ {gen} - ถึงขีดจำกัดแล้ว ไม่อนุญาตให้ทำต่ออีกรุ่น',
    'ino_limit_detail' => 'นับแม้ไม่ใช่ญาติกัน',
    'ino_limit_action' => 'อย่าใช้คู่นี้ ให้ผสมกับนกที่ไม่มี {type} (แม้ {type} ที่ไม่ใช่ญาติก็ยังนับต่อเนื่อง)',
    'ino_limit_action_plan' => 'รุ่นต่อไปให้ผสมกับนกที่ไม่มี {type} (แม้ {type} ที่ไม่ใช่ญาติก็ยังนับต่อเนื่อง)',

    // --- パリッド系チェックメッセージ ---
    'pallid_limit_exceeded' => '{type} × ลักษณะเดียวกัน รุ่นที่ {gen} - เกินขีดจำกัด',
    'pallid_limit_warning' => 'Pallid × ลักษณะเดียวกัน รุ่นที่ {gen} - ถึงขีดจำกัดแล้ว ไม่อนุญาตให้ทำต่ออีกรุ่น',
    'pallid_limit_detail' => 'นับแม้ไม่ใช่ญาติกัน',
    'pallid_limit_action' => 'อย่าใช้คู่นี้ ให้ผสมกับนกที่ไม่มี Pallid (แม้ Pallid ที่ไม่ใช่ญาติก็ยังนับต่อเนื่อง)',
    'pallid_limit_action_plan' => 'รุ่นต่อไปให้ผสมกับนกที่ไม่มี Pallid (แม้ Pallid ที่ไม่ใช่ญาติก็ยังนับต่อเนื่อง)',

    // --- ファロー系チェックメッセージ ---
    'fallow_limit_exceeded' => '{type} × ลักษณะเดียวกัน รุ่นที่ {gen} - เกินขีดจำกัด',
    'fallow_limit_warning' => 'Fallow × ลักษณะเดียวกัน รุ่นที่ {gen} - ถึงขีดจำกัดแล้ว ไม่อนุญาตให้ทำต่ออีกรุ่น',
    'fallow_limit_detail' => 'นับแม้ไม่ใช่ญาติกัน',
    'fallow_limit_action' => 'อย่าใช้คู่นี้ ให้ผสมกับนกที่ไม่มี Fallow (แม้ Fallow ที่ไม่ใช่ญาติก็ยังนับต่อเนื่อง)',
    'fallow_limit_action_plan' => 'รุ่นต่อไปให้ผสมกับนกที่ไม่มี Fallow (แม้ Fallow ที่ไม่ใช่ญาติก็ยังนับต่อเนื่อง)',

    // --- ダークDF蓄積チェック ---
    'dark_df_message' => 'เพาะพันธุ์ DF×DF - เสี่ยงขนาดลดลง',
    'dark_df_detail' => 'ลูกหลานทั้งหมดจะเป็น DF (D/D) มีแนวโน้มขนาดลดลง',
    'dark_df_action' => 'แนะนำให้นำเข้านก SF/Light',

    // --- 近交係数チェック ---
    'f_critical_message' => 'ค่าสัมประสิทธิ์ผสมเลือดชิด F={f}% - ห้ามผสมพันธุ์',
    'f_critical_detail' => 'เทียบเท่าพ่อแม่-ลูกหรือพี่น้องร่วมบิดามารดา',
    'f_critical_action' => 'กรุณานำเข้านกจากสายเลือดที่ไม่เกี่ยวข้องโดยสิ้นเชิง',
    'f_high_message' => 'ค่าสัมประสิทธิ์ผสมเลือดชิด F={f}% - ความเสี่ยงสูง',
    'f_high_detail' => 'เทียบเท่าพี่น้องต่างบิดาหรือมารดา',
    'f_high_action' => 'แนะนำอย่างยิ่งให้นำเข้าสายเลือดอื่น',
    'f_moderate_message' => 'ค่าสัมประสิทธิ์ผสมเลือดชิด F={f}%',
    'f_moderate_detail' => 'เทียบเท่าลูกพี่ลูกน้อง',
    'f_moderate_action' => 'ต้องการการจัดการสายเลือดอย่างต่อเนื่อง',

    // --- 多重スプリット交配 ---
    'multi_split_message' => 'เพาะพันธุ์มัลติสปลิท ({m}×{f})',
    'multi_split_detail' => 'ลูกจะมีหลายสีมากขึ้น และมีลูกมากขึ้นที่ดูจากลักษณะแล้วบอกจีโนไทป์ไม่ได้',
    'multi_split_action' => 'จำกัดลักษณะเป้าหมายและตรึงทีละน้อย',

    // --- 一般形質制限 ---
    'general_limit_message' => 'ลักษณะทั่วไปรุ่นที่ {gen}',
    'general_limit_detail' => 'อาจมีความมีชีวิตชีวาลดลง',
    'general_limit_action' => 'พิจารณาเติมเลือดใหม่ให้ทั้งสายเลือด',

    // --- サマリー ---
    'summary_safe' => 'ความเสี่ยงสุขภาพ: ต่ำ',

    // --- needsRefresh ---

    // --- INO系色名フォールバック ---

    // --- 確定/推定ステータス ---
    'confirmed_phenotype' => '✓ ยืนยัน (ฟีโนไทป์)',
    'cert_look' => 'ไม่เห็นลักษณะ (อาจซ่อนอยู่)',
],

// ============================================================
// ポルトガル語 (Portuguese)
// ============================================================
'pt' => [
    // --- BreedingValidator メッセージ ---
    'bv_danger' => 'Parentesco próximo demais (tanto quanto pai e filho ou irmãos completos). As crias podem ser mais fracas',
    'bv_warning' => 'Parentesco próximo (como meios-irmãos ou avô e neto). Os planos de criação não usam estes pares',
    'bv_sex_male' => 'Por favor especifique um macho como pai.',
    'bv_sex_female' => 'Por favor especifique uma fêmea como mãe.',
    'bv_same_bird' => 'Mesma ave',
    'bv_pedigree_conflict' => 'Não foi possível posicionar esta ave. Por favor ajuste os dados do pedigree manualmente.',

    // --- HealthGuardian INBREEDING_LIMITS reason ---
    'hg_ino_reason' => 'Limite de precaução para repetir a mesma característica. Nenhuma fonte que meça o dano foi confirmada',
    'hg_pallid_reason' => 'Limite de precaução para repetir a mesma característica. Nenhuma fonte que meça o dano foi confirmada',
    'hg_fallow_reason' => 'Limite de precaução para repetir a mesma característica. Nenhuma fonte que meça o dano foi confirmada',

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

    // --- 確定/推定ステータス ---
    'confirmed_phenotype' => '✓ Confirmado (fenótipo)',
    'cert_look' => 'Não visível (pode ficar oculto)',
    'risk_critical' => 'Acasalamento proibido',
    'risk_high' => 'Alto risco',
    'risk_moderate' => 'Cautela',
    'ino_limit_exceeded' => '{type} × mesma característica, geração {gen} - acima do limite',
    'ino_limit_warning' => '{type} × mesmo caráter, geração {gen} - É o limite; mais uma geração não é permitida',
    'ino_limit_detail' => 'Conta mesmo sem parentesco',
    'ino_limit_action' => 'Não use este par. Acasale com uma ave sem {type} (um {type} sem parentesco também continua a série)',
    'ino_limit_action_plan' => 'Acasale a próxima geração com uma ave sem {type} (um {type} sem parentesco também continua a série)',
    'pallid_limit_exceeded' => '{type} × mesma característica, geração {gen} - acima do limite',
    'pallid_limit_warning' => 'Pallid × mesmo caráter, geração {gen} - É o limite; mais uma geração não é permitida',
    'pallid_limit_detail' => 'Conta mesmo sem parentesco',
    'pallid_limit_action' => 'Não use este par. Acasale com uma ave sem Pallid (um Pallid sem parentesco também continua a série)',
    'pallid_limit_action_plan' => 'Acasale a próxima geração com uma ave sem Pallid (um Pallid sem parentesco também continua a série)',
    'fallow_limit_exceeded' => '{type} × mesma característica, geração {gen} - acima do limite',
    'fallow_limit_warning' => 'Fallow × mesmo caráter, geração {gen} - É o limite; mais uma geração não é permitida',
    'fallow_limit_detail' => 'Conta mesmo sem parentesco',
    'fallow_limit_action' => 'Não use este par. Acasale com uma ave sem Fallow (um Fallow sem parentesco também continua a série)',
    'fallow_limit_action_plan' => 'Acasale a próxima geração com uma ave sem Fallow (um Fallow sem parentesco também continua a série)',
    'dark_df_message' => 'Acasalamento DF×DF - Risco de redução do porte',
    'dark_df_detail' => 'Todos os filhotes serão DF (D/D), com tendência à redução do porte',
    'dark_df_action' => 'Recomenda-se introduzir aves SF/claras',
    'f_critical_message' => 'Coeficiente de consanguinidade F={f}% - acasalamento proibido',
    'f_critical_detail' => 'Equivale a pai-filho ou irmãos completos',
    'f_critical_action' => 'Introduza aves de uma linhagem completamente diferente',
    'f_high_message' => 'Coeficiente de consanguinidade F={f}% - Alto risco',
    'f_high_detail' => 'Equivale a meios-irmãos',
    'f_high_action' => 'Recomenda-se fortemente introduzir outra linhagem',
    'f_moderate_message' => 'Coeficiente de consanguinidade F={f}%',
    'f_moderate_detail' => 'Equivale a primos',
    'f_moderate_action' => 'É necessária uma gestão contínua da linhagem',
    'multi_split_message' => 'Acasalamento de portadores múltiplos ({m}×{f})',
    'multi_split_detail' => 'Os filhotes terão mais cores diferentes e mais deles um genótipo que a aparência não revela',
    'multi_split_action' => 'Restrinja as características alvo e fixe-as gradualmente',
    'general_limit_message' => 'Características gerais, geração {gen}',
    'general_limit_detail' => 'Possível diminuição da vitalidade',
    'general_limit_action' => 'Considere renovar toda a linhagem',
    'summary_safe' => 'Risco de saúde: baixo',
],

// ============================================================
// オランダ語 (Dutch)
// ============================================================
'nl' => [
    // --- BreedingValidator メッセージ ---
    'bv_danger' => 'Te nauw verwant (zo nauw als ouder en kind, of volle broer en zus). De jongen kunnen zwakker zijn',
    'bv_warning' => 'Nauw verwant (zo nauw als halfbroer en halfzus, of grootouder en kleinkind). Kweekplannen gebruiken zulke koppels niet',
    'bv_sex_male' => 'Geef een man op als vader',
    'bv_sex_female' => 'Geef een pop op als moeder',
    'bv_same_bird' => 'Dezelfde vogel',
    'bv_pedigree_conflict' => 'Kon deze vogel niet positioneren. Pas de stamboomgegevens handmatig aan.',

    // --- HealthGuardian INBREEDING_LIMITS reason ---
    'hg_ino_reason' => 'Een voorzorgsgrens voor het herhalen van hetzelfde kenmerk. Een bron die de schade meet is niet bevestigd',
    'hg_pallid_reason' => 'Een voorzorgsgrens voor het herhalen van hetzelfde kenmerk. Een bron die de schade meet is niet bevestigd',
    'hg_fallow_reason' => 'Een voorzorgsgrens voor het herhalen van hetzelfde kenmerk. Een bron die de schade meet is niet bevestigd',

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

    // --- 確定/推定ステータス ---
    'confirmed_phenotype' => '✓ Bevestigd (fenotype)',
    'cert_look' => 'Niet zichtbaar (kan verborgen blijven)',
    'risk_critical' => 'Paring verboden',
    'risk_high' => 'Hoog risico',
    'risk_moderate' => 'Let op',
    'ino_limit_exceeded' => '{type} × zelfde kenmerk, generatie {gen} - over de grens',
    'ino_limit_warning' => '{type} × zelfde kenmerk, generatie {gen} - Dit is de grens; nog een generatie is niet toegestaan',
    'ino_limit_detail' => 'Telt ook zonder verwantschap',
    'ino_limit_action' => 'Gebruik dit koppel niet. Koppel aan een vogel zonder {type} (ook een niet-verwante {type} zet de reeks voort)',
    'ino_limit_action_plan' => 'Koppel de volgende generatie aan een vogel zonder {type} (ook een niet-verwante {type} zet de reeks voort)',
    'pallid_limit_exceeded' => '{type} × zelfde kenmerk, generatie {gen} - over de grens',
    'pallid_limit_warning' => 'Pallid × zelfde kenmerk, generatie {gen} - Dit is de grens; nog een generatie is niet toegestaan',
    'pallid_limit_detail' => 'Telt ook zonder verwantschap',
    'pallid_limit_action' => 'Gebruik dit koppel niet. Koppel aan een vogel zonder Pallid (ook een niet-verwante Pallid zet de reeks voort)',
    'pallid_limit_action_plan' => 'Koppel de volgende generatie aan een vogel zonder Pallid (ook een niet-verwante Pallid zet de reeks voort)',
    'fallow_limit_exceeded' => '{type} × zelfde kenmerk, generatie {gen} - over de grens',
    'fallow_limit_warning' => 'Fallow × zelfde kenmerk, generatie {gen} - Dit is de grens; nog een generatie is niet toegestaan',
    'fallow_limit_detail' => 'Telt ook zonder verwantschap',
    'fallow_limit_action' => 'Gebruik dit koppel niet. Koppel aan een vogel zonder Fallow (ook een niet-verwante Fallow zet de reeks voort)',
    'fallow_limit_action_plan' => 'Koppel de volgende generatie aan een vogel zonder Fallow (ook een niet-verwante Fallow zet de reeks voort)',
    'dark_df_message' => 'DF×DF-paring - risico op kleiner formaat',
    'dark_df_detail' => 'Alle jongen worden DF (D/D), met een neiging tot kleiner formaat',
    'dark_df_action' => 'Inbrengen van SF/Light-vogels aanbevolen',
    'f_critical_message' => 'Inteeltcoëfficiënt F={f}% - paring verboden',
    'f_critical_detail' => 'Komt overeen met ouder × kind of volle broer × zus',
    'f_critical_action' => 'Breng vogels uit een volledig andere bloedlijn in',
    'f_high_message' => 'Inteeltcoëfficiënt F={f}% - hoog risico',
    'f_high_detail' => 'Komt overeen met halfbroer × halfzus',
    'f_high_action' => 'Inbrengen van een andere bloedlijn sterk aanbevolen',
    'f_moderate_message' => 'Inteeltcoëfficiënt F={f}%',
    'f_moderate_detail' => 'Komt overeen met neef × nicht',
    'f_moderate_action' => 'Voortdurend bloedlijnbeheer vereist',
    'multi_split_message' => 'Paring met meervoudige splits ({m}×{f})',
    'multi_split_detail' => 'De jongen krijgen meer verschillende kleuren en bij meer van hen verraadt het uiterlijk het genotype niet',
    'multi_split_action' => 'Beperk de doeleigenschappen en leg ze stapsgewijs vast',
    'general_limit_message' => 'Algemene eigenschappen, generatie {gen}',
    'general_limit_detail' => 'Mogelijke afname van vitaliteit',
    'general_limit_action' => 'Overweeg de hele bloedlijn te verversen',
    'summary_safe' => 'Gezondheidsrisico: laag',
],

// ============================================================
// タガログ語 (Tagalog)
// ============================================================
'tl' => [
    // --- BreedingValidator メッセージ ---
    'bv_danger' => 'Masyadong malapit ang pagkakamag-anak (kasinlapit ng magulang at anak, o buong magkapatid). Maaaring mas mahina ang mga inakay',
    'bv_warning' => 'Malapit ang pagkakamag-anak (kasinlapit ng magkapatid sa isang magulang, o lolo/lola at apo). Hindi ginagamit ng breeding plan ang ganitong pares',
    'bv_sex_male' => 'Pakitukoy ang lalaki bilang ama.',
    'bv_sex_female' => 'Pakitukoy ang babae bilang ina.',
    'bv_same_bird' => 'Parehong ibon',
    'bv_pedigree_conflict' => 'Hindi maiposisyon ang ibong ito. Manu-manong ayusin ang pedigree data.',

    // --- HealthGuardian INBREEDING_LIMITS reason ---
    'hg_ino_reason' => 'Hangganan bilang pag-iingat sa pag-uulit ng parehong katangian. Wala pang nakumpirmang sangguniang sumukat sa pinsala',
    'hg_pallid_reason' => 'Hangganan bilang pag-iingat sa pag-uulit ng parehong katangian. Wala pang nakumpirmang sangguniang sumukat sa pinsala',
    'hg_fallow_reason' => 'Hangganan bilang pag-iingat sa pag-uulit ng parehong katangian. Wala pang nakumpirmang sangguniang sumukat sa pinsala',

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

    // --- 確定/推定ステータス ---
    'confirmed_phenotype' => '✓ Nakumpirma (phenotype)',
    'cert_look' => 'Hindi nakikita (maaaring nakatago)',
    'risk_critical' => 'Ipinagbabawal ang pagpapalahi',
    'risk_high' => 'Mataas ang panganib',
    'risk_moderate' => 'Mag-ingat',
    'ino_limit_exceeded' => '{type} × parehong katangian, ika-{gen} henerasyon - lampas sa hangganan',
    'ino_limit_warning' => '{type} × parehong katangian, ika-{gen} henerasyon - Ito na ang limitasyon; hindi na puwede ang isa pa',
    'ino_limit_detail' => 'Binibilang kahit hindi magkamag-anak',
    'ino_limit_action' => 'Huwag gamitin ang pares na ito. Ipares sa ibong walang {type} (kahit hindi kamag-anak na {type} ay nagpapatuloy ng sunod-sunod)',
    'ino_limit_action_plan' => 'Ipares ang susunod na henerasyon sa ibong walang {type} (kahit hindi kamag-anak na {type} ay nagpapatuloy ng sunod-sunod)',
    'pallid_limit_exceeded' => '{type} × parehong katangian, ika-{gen} henerasyon - lampas sa hangganan',
    'pallid_limit_warning' => 'Pallid × parehong katangian, ika-{gen} henerasyon - Ito na ang limitasyon; hindi na puwede ang isa pa',
    'pallid_limit_detail' => 'Binibilang kahit hindi magkamag-anak',
    'pallid_limit_action' => 'Huwag gamitin ang pares na ito. Ipares sa ibong walang Pallid (kahit hindi kamag-anak na Pallid ay nagpapatuloy ng sunod-sunod)',
    'pallid_limit_action_plan' => 'Ipares ang susunod na henerasyon sa ibong walang Pallid (kahit hindi kamag-anak na Pallid ay nagpapatuloy ng sunod-sunod)',
    'fallow_limit_exceeded' => '{type} × parehong katangian, ika-{gen} henerasyon - lampas sa hangganan',
    'fallow_limit_warning' => 'Fallow × parehong katangian, ika-{gen} henerasyon - Ito na ang limitasyon; hindi na puwede ang isa pa',
    'fallow_limit_detail' => 'Binibilang kahit hindi magkamag-anak',
    'fallow_limit_action' => 'Huwag gamitin ang pares na ito. Ipares sa ibong walang Fallow (kahit hindi kamag-anak na Fallow ay nagpapatuloy ng sunod-sunod)',
    'fallow_limit_action_plan' => 'Ipares ang susunod na henerasyon sa ibong walang Fallow (kahit hindi kamag-anak na Fallow ay nagpapatuloy ng sunod-sunod)',
    'dark_df_message' => 'Pagpapares na DF×DF - Panganib ng pagliit ng katawan',
    'dark_df_detail' => 'Lahat ng anak ay magiging DF (D/D) at may tendensiyang lumiit ang katawan',
    'dark_df_action' => 'Inirerekomendang magpasok ng mga ibong SF/Light',
    'f_critical_message' => 'Inbreeding coefficient F={f}% - ipinagbabawal ang pagpapalahi',
    'f_critical_detail' => 'Katumbas ng magulang-anak o buong magkapatid',
    'f_critical_action' => 'Magpasok ng mga ibon mula sa lubos na ibang linya',
    'f_high_message' => 'Inbreeding coefficient F={f}% - Mataas ang panganib',
    'f_high_detail' => 'Katumbas ng magkapatid sa isang magulang',
    'f_high_action' => 'Mariing inirerekomenda ang pagpasok ng ibang linya',
    'f_moderate_message' => 'Inbreeding coefficient F={f}%',
    'f_moderate_detail' => 'Katumbas ng magpinsan',
    'f_moderate_action' => 'Kailangan ng tuloy-tuloy na pamamahala ng linya',
    'multi_split_message' => 'Pagpapares ng multi-split ({m}×{f})',
    'multi_split_detail' => 'Mas maraming kulay ang lalabas sa mga inakay, at mas marami ang hindi malalaman ang genotype sa anyo lamang',
    'multi_split_action' => 'Bawasan ang mga target na katangian at i-fix nang paunti-unti',
    'general_limit_message' => 'Mga pangkalahatang katangian, ika-{gen} henerasyon',
    'general_limit_detail' => 'Posibleng paghina ng sigla',
    'general_limit_action' => 'Pag-isipang i-refresh ang buong linya',
    'summary_safe' => 'Panganib sa kalusugan: Mababa',
],

];

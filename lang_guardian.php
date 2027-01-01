<?php
/**
 * @license CC BY-NC-SA 4.0
 * Commercial use requires consultation.
 * NPO/Educational use welcome.
 * 
 * 「制度は責任を放棄した。制度外がそれを果たす。」
 * 制度外文明・かならづプロジェクト
 *
 * Agapornis Geno-Forge
 * 健康・血縁・血統書の確かさの文の、多言語辞書
 * 
 * @author Shohei Taniguchi
 */

$guardian_translations = [

// ============================================================
// 日本語 (Japanese)
// ============================================================
'ja' => [
    'bv_danger' => '近すぎる血縁の組です（{kin:critical}にあたる近さ）。子が弱くなるおそれがあります',
    'bv_warning' => '近い血縁の組です（{kin}にあたる近さ）。繁殖計画では使いません',
    'bv_sex_male' => '父にはオスを指定してください',
    'bv_sex_female' => '母にはメスを指定してください',
    'bv_same_bird' => '同一個体です',
    'bv_pedigree_conflict' => 'その鳥は配置できません。個体の血統データを手動で変更してください。',

    'lineage_exceeded_detail' => '同じ形質を続けて掛けることへの、用心のための上限です。害の大きさを数えた資料は確かめられていません',
        
    // --- 組の注意の重さの呼び名（印は PageData::MARKS） ---
    'risk_critical' => '繁殖禁止',
    'risk_high' => '高リスク',
    'risk_moderate' => '注意',
    'risk_safe' => '安全',

    // --- INO系チェックメッセージ ---
    'lineage_exceeded_message' => '{type}系どうしの交配 {gen}世代目 - 上限を超えています',
    'lineage_limit_message' => '{type}系どうしの交配 {gen}世代目 - 上限です。次の世代も続けると「{risk}」になります',
    'lineage_limit_detail' => '血縁が無くても数えます',
    'lineage_exceeded_action' => 'この組はやめて、{lineage}を持たない個体と掛けてください（別血統の{lineage}でも、続けがけになります）',
    'lineage_limit_action' => '次の世代は、{lineage}を持たない個体と掛けてください（別血統の{lineage}でも、続けがけになります）',

    // --- パリッド系チェックメッセージ ---
                    
    // --- ファロー系チェックメッセージ ---
                    
    // --- ダークDF蓄積チェック ---
        'double_factor_dark_detail' => '羽の質と体格が落ちるため（致死や虚弱の報告ではありません）',
    'double_factor_dark_action' => '{DF}を作るなら{SF}どうし、{DF}の鳥は{locus:dark}なしの相手と組む',

    // --- 近交係数チェック ---
    'lineage_rule' => '{lineage} × {lineage} の交配は、血縁が無くても続けて{limit}世代まで（用心のための上限）',
    'general_limit_rule' => 'ほかの形質',
    'double_factor_dark_message' => '{locus:dark}の{DF} × {DF} は避ける',
    // 近交係数の区切り（HEALTH_RULES の inbreeding）にあたる続柄。ほかの文は {ui:kin_…} で引く
    'kin_parent_child'=>'親 × 子', 'kin_full_siblings'=>'全きょうだい', 'kin_half_siblings'=>'半きょうだい（片親が同じ）', 'kin_grandparent'=>'祖父母 × 孫', 'kin_uncle'=>'おじ/おば × 甥/姪', 'kin_cousins'=>'いとこどうし', 
            'f_critical_message' => '近交係数 F={f}% - {ui:risk_critical}',
    'f_critical_detail' => '{kin:critical}にあたる近さ',
    'f_critical_action' => '完全に異なる血統の個体を導入してください',
    'f_high_message' => '近交係数 F={f}% - {ui:risk_high}',
    'f_high_detail' => '{kin:high}にあたる近さ',
    'f_high_action' => '別血統の導入を強く推奨',
    'f_moderate_message' => '近交係数 F={f}%',
    'f_moderate_detail' => '{kin:moderate}にあたる近さ',
    'f_moderate_action' => '継続的な血統管理が必要',

    // --- 多重スプリット交配 ---
    'many_splits_message' => '多重スプリット交配 ({male}×{female})',
    'many_splits_detail' => '子の羽色の種類が増え、見た目だけでは遺伝子型の分からない子が多くなります',
    'many_splits_action' => '目標形質を絞り込み、段階的に固定化',

    // --- 一般形質制限 ---
    'general_limit_message' => '{ui:general_limit_rule}{gen}世代目',
    'general_limit_detail' => '活力低下の可能性',
    'general_limit_action' => '血統全体のリフレッシュを検討',

    // --- サマリー ---
    'summary_safe' => '健康リスク: 低',


    // --- INO系色名フォールバック ---

    // --- 確定/推定ステータス ---
    'cert_sure' => '確定（表現型）',
    'cert_faint'=>'見た目のとおり（見分けにくい座位）', 'cert_look' => '見た目では変異なし（出ない個体もいます）',
],

// ============================================================
// 英語 (English)
// ============================================================
'en' => [
    'bv_danger' => 'These birds are too closely related (as close as {kin:critical}). The chicks may be weaker',
    'bv_warning' => 'These birds are closely related (as close as {kin}). Breeding plans do not use such pairs',
    'bv_sex_male' => 'Please specify a male for the sire',
    'bv_sex_female' => 'Please specify a female for the dam',
    'bv_same_bird' => 'Same individual',
    'bv_pedigree_conflict' => 'Cannot place this bird. Please manually modify the pedigree data.',

    'lineage_exceeded_detail' => 'A precautionary limit on repeating the same trait. No source that measures the harm has been confirmed',
        
    // --- 組の注意の重さの呼び名（印は PageData::MARKS） ---
    'risk_critical' => 'Breeding prohibited',
    'risk_high' => 'High Risk',
    'risk_moderate' => 'Caution',
    'risk_safe' => 'Safe',

    // --- INO系チェックメッセージ ---
    'lineage_exceeded_message' => '{type} × same trait, generation {gen} - over the limit',
    'lineage_limit_message' => '{type} × same trait, generation {gen} - This is the limit; one more generation is “{risk}”',
    'lineage_limit_detail' => 'Counted even when the birds are unrelated',
    'lineage_exceeded_action' => 'Do not use this pair. Mate the bird with one without {lineage} (an unrelated {lineage} bird still continues the run)',
    'lineage_limit_action' => 'Pair the next generation with a bird without {lineage} (an unrelated {lineage} bird still continues the run)',

    // --- パリッド系チェックメッセージ ---
                    
    // --- ファロー系チェックメッセージ ---
                    
    // --- ダークDF蓄積チェック ---
        'double_factor_dark_detail' => 'Feather quality and size suffer (this is not a report of lethality or weak chicks)',
    'double_factor_dark_action' => 'To produce {DF}, pair two {SF} birds; pair a {DF} bird with one without a {locus:dark}',

    // --- 近交係数チェック ---
    'lineage_rule' => '{lineage} × {lineage}: at most {limit} generations in a row, even if unrelated (precautionary limit)',
    'general_limit_rule' => 'Other traits',
    'double_factor_dark_message' => 'Avoid {locus:dark} {DF} × {DF}',
    // 近交係数の区切り（HEALTH_RULES の inbreeding）にあたる続柄。ほかの文は {ui:kin_…} で引く
    'kin_parent_child'=>'parent × child', 'kin_full_siblings'=>'full siblings', 'kin_half_siblings'=>'half-siblings (share one parent)', 'kin_grandparent'=>'grandparent × grandchild', 'kin_uncle'=>'uncle/aunt × nephew/niece', 'kin_cousins'=>'first cousins', 
            'f_critical_message' => 'Inbreeding coefficient F={f}% - {ui:risk_critical}',
    'f_critical_detail' => 'As close as {kin:critical}',
    'f_critical_action' => 'Please introduce birds from completely different bloodline',
    'f_high_message' => 'Inbreeding coefficient F={f}% - {ui:risk_high}',
    'f_high_detail' => 'As close as {kin:high}',
    'f_high_action' => 'Strongly recommend introducing different bloodline',
    'f_moderate_message' => 'Inbreeding coefficient F={f}%',
    'f_moderate_detail' => 'As close as {kin:moderate}',
    'f_moderate_action' => 'Continuous bloodline management required',

    // --- 多重スプリット交配 ---
    'many_splits_message' => 'Multi-split breeding ({male}×{female})',
    'many_splits_detail' => 'The chicks vary more in colour, and more of them have a genotype that the look does not reveal',
    'many_splits_action' => 'Narrow down target traits and fix gradually',

    // --- 一般形質制限 ---
    'general_limit_message' => '{ui:general_limit_rule} gen {gen}',
    'general_limit_detail' => 'Possible decrease in vitality',
    'general_limit_action' => 'Consider refreshing the entire bloodline',

    // --- サマリー ---
    'summary_safe' => 'Health risk: Low',


    // --- INO系色名フォールバック ---

    // --- 確定/推定ステータス ---
    'cert_sure' => 'Confirmed (phenotype)',
    'cert_faint'=>'As it looks (hard to tell)', 'cert_look' => 'No sign of it (it may stay hidden)',
],

// ============================================================
// ドイツ語 (German)
// ============================================================
'de' => [
    'bv_danger' => 'Zu nah verwandt (so nah wie {kin:critical}). Die Jungen können schwächer sein',
    'bv_warning' => 'Nah verwandt (so nah wie {kin}). Zuchtpläne verwenden solche Paare nicht',
    'bv_sex_male' => 'Bitte geben Sie ein Männchen als Vater an',
    'bv_sex_female' => 'Bitte geben Sie ein Weibchen als Mutter an',
    'bv_same_bird' => 'Gleiches Individuum',
    'bv_pedigree_conflict' => 'Dieser Vogel kann nicht platziert werden. Bitte ändern Sie die Stammbaumdaten manuell.',

    'lineage_exceeded_detail' => 'Eine vorsorgliche Grenze für wiederholte Verpaarung desselben Merkmals. Eine Quelle, die den Schaden misst, ist nicht belegt',
        
    // --- 組の注意の重さの呼び名（印は PageData::MARKS） ---
    'risk_critical' => 'Zucht verboten',
    'risk_high' => 'Hohes Risiko',
    'risk_moderate' => 'Vorsicht',
    'risk_safe' => 'Sicher',

    // --- INO系チェックメッセージ ---
    'lineage_exceeded_message' => '{type} × gleiches Merkmal, Generation {gen} - über der Grenze',
    'lineage_limit_message' => '{type} × gleiches Merkmal, Generation {gen} - Das ist die Grenze; eine weitere Generation bedeutet „{risk}“',
    'lineage_limit_detail' => 'Zählt auch bei nicht verwandten Vögeln',
    'lineage_exceeded_action' => 'Dieses Paar nicht verwenden. Mit einem Vogel ohne {lineage} verpaaren (auch ein unverwandter {lineage}-Vogel setzt die Reihe fort)',
    'lineage_limit_action' => 'Die nächste Generation mit einem Vogel ohne {lineage} verpaaren (auch ein unverwandter {lineage}-Vogel setzt die Reihe fort)',

    // --- パリッド系チェックメッセージ ---
                    
    // --- ファロー系チェックメッセージ ---
                    
    // --- ダークDF蓄積チェック ---
        'double_factor_dark_detail' => 'Gefiederqualität und Größe leiden (es geht nicht um Letalität oder schwache Junge)',
    'double_factor_dark_action' => '{DF} aus zwei {SF}-Vögeln züchten; einen {DF}-Vogel mit einem Vogel ohne {locus:dark} verpaaren',

    // --- 近交係数チェック ---
    'lineage_rule' => '{lineage} × {lineage}: höchstens {limit} Generationen hintereinander, auch ohne Verwandtschaft (vorsorgliche Grenze)',
    'general_limit_rule' => 'Andere Merkmale',
    'double_factor_dark_message' => '{locus:dark} {DF} × {DF} vermeiden',
    // 近交係数の区切り（HEALTH_RULES の inbreeding）にあたる続柄。ほかの文は {ui:kin_…} で引く
    'kin_parent_child'=>'Eltern × Kind', 'kin_full_siblings'=>'Vollgeschwister', 'kin_half_siblings'=>'Halbgeschwister (ein gemeinsamer Elternteil)', 'kin_grandparent'=>'Großeltern × Enkel', 'kin_uncle'=>'Onkel/Tante × Neffe/Nichte', 'kin_cousins'=>'Cousin × Cousine', 
            'f_critical_message' => 'Inzuchtkoeffizient F={f}% - {ui:risk_critical}',
    'f_critical_detail' => 'So nah wie {kin:critical}',
    'f_critical_action' => 'Bitte führen Sie Vögel aus völlig anderer Blutlinie ein',
    'f_high_message' => 'Inzuchtkoeffizient F={f}% - {ui:risk_high}',
    'f_high_detail' => 'So nah wie {kin:high}',
    'f_high_action' => 'Einführung einer anderen Blutlinie dringend empfohlen',
    'f_moderate_message' => 'Inzuchtkoeffizient F={f}%',
    'f_moderate_detail' => 'So nah wie {kin:moderate}',
    'f_moderate_action' => 'Kontinuierliches Blutlinienmanagement erforderlich',

    // --- 多重スプリット交配 ---
    'many_splits_message' => 'Multi-Spalt-Zucht ({male}×{female})',
    'many_splits_detail' => 'Die Jungvögel fallen in mehr Farben, und bei mehr von ihnen verrät das Aussehen den Genotyp nicht',
    'many_splits_action' => 'Zielmerkmal eingrenzen und schrittweise fixieren',

    // --- 一般形質制限 ---
    'general_limit_message' => '{ui:general_limit_rule} Generation {gen}',
    'general_limit_detail' => 'Mögliche Vitalitätsabnahme',
    'general_limit_action' => 'Erwägen Sie eine Auffrischung der gesamten Blutlinie',

    // --- サマリー ---
    'summary_safe' => 'Gesundheitsrisiko: Niedrig',


    // --- INO系色名フォールバック ---

    // --- 確定/推定ステータス ---
    'cert_sure' => 'Bestätigt (Phänotyp)',
    'cert_faint'=>'Wie es aussieht (schwer zu erkennen)', 'cert_look' => 'Nicht sichtbar (kann verborgen bleiben)',
],

// ============================================================
// フランス語 (French)
// ============================================================
'fr' => [
    'bv_danger' => 'Parenté trop proche (aussi proche que {kin:critical}). Les jeunes peuvent être plus faibles',
    'bv_warning' => 'Parenté proche (comme {kin}). Les plans d’élevage n’utilisent pas ces couples',
    'bv_sex_male' => 'Veuillez spécifier un mâle comme père',
    'bv_sex_female' => 'Veuillez spécifier une femelle comme mère',
    'bv_same_bird' => 'Même individu',
    'bv_pedigree_conflict' => 'Impossible de placer cet oiseau. Veuillez modifier manuellement les données du pedigree.',

    'lineage_exceeded_detail' => 'Limite de précaution à la répétition du même caractère. Aucune source mesurant le dommage n\'a été confirmée',
        
    // --- 組の注意の重さの呼び名（印は PageData::MARKS） ---
    'risk_critical' => 'Élevage interdit',
    'risk_high' => 'Risque élevé',
    'risk_moderate' => 'Prudence',
    'risk_safe' => 'Sûr',

    // --- INO系チェックメッセージ ---
    'lineage_exceeded_message' => '{type} × même caractère, génération {gen} - limite dépassée',
    'lineage_limit_message' => '{type} × même caractère, génération {gen} - C’est la limite ; une génération de plus : « {risk} »',
    'lineage_limit_detail' => 'Compté même sans parenté',
    'lineage_exceeded_action' => 'N’utilisez pas ce couple. Accouplez avec un oiseau sans {lineage} (un {lineage} non apparenté prolonge aussi la série)',
    'lineage_limit_action' => 'Accouplez la génération suivante avec un oiseau sans {lineage} (un {lineage} non apparenté prolonge aussi la série)',

    // --- パリッド系チェックメッセージ ---
                    
    // --- ファロー系チェックメッセージ ---
                    
    // --- ダークDF蓄積チェック ---
        'double_factor_dark_detail' => 'La qualité du plumage et la taille en souffrent (il ne s’agit pas de létalité ni de jeunes faibles)',
    'double_factor_dark_action' => 'Pour obtenir des {DF}, accoupler deux {SF} ; accoupler un {DF} avec un oiseau sans {locus:dark}',

    // --- 近交係数チェック ---
    'lineage_rule' => '{lineage} × {lineage} : au plus {limit} générations de suite, même sans parenté (limite de précaution)',
    'general_limit_rule' => 'Autres traits',
    'double_factor_dark_message' => 'Éviter {locus:dark} {DF} × {DF}',
    // 近交係数の区切り（HEALTH_RULES の inbreeding）にあたる続柄。ほかの文は {ui:kin_…} で引く
    'kin_parent_child'=>'parent × enfant', 'kin_full_siblings'=>'frère × sœur (mêmes parents)', 'kin_half_siblings'=>'demi-frère × demi-sœur (un parent en commun)', 'kin_grandparent'=>'grand-parent × petit-enfant', 'kin_uncle'=>'oncle/tante × neveu/nièce', 'kin_cousins'=>'cousins germains', 
            'f_critical_message' => 'Coefficient de consanguinité F={f}% - {ui:risk_critical}',
    'f_critical_detail' => 'Aussi proche que {kin:critical}',
    'f_critical_action' => 'Veuillez introduire des oiseaux d\'une lignée complètement différente',
    'f_high_message' => 'Coefficient de consanguinité F={f}% - {ui:risk_high}',
    'f_high_detail' => 'Aussi proche que {kin:high}',
    'f_high_action' => 'Fortement recommandé d\'introduire une lignée différente',
    'f_moderate_message' => 'Coefficient de consanguinité F={f}%',
    'f_moderate_detail' => 'Aussi proche que {kin:moderate}',
    'f_moderate_action' => 'Gestion continue de la lignée requise',

    // --- 多重スプリット交配 ---
    'many_splits_message' => 'Accouplement multi-porteurs ({male}×{female})',
    'many_splits_detail' => 'Les jeunes auront plus de couleurs différentes, et plus d\'entre eux un génotype que l\'apparence ne révèle pas',
    'many_splits_action' => 'Affiner les traits cibles et fixer progressivement',

    // --- 一般形質制限 ---
    'general_limit_message' => '{ui:general_limit_rule} gén {gen}',
    'general_limit_detail' => 'Possible diminution de la vitalité',
    'general_limit_action' => 'Envisagez de rafraîchir toute la lignée',

    // --- サマリー ---
    'summary_safe' => 'Risque santé: Faible',


    // --- INO系色名フォールバック ---

    // --- 確定/推定ステータス ---
    'cert_sure' => 'Confirmé (phénotype)',
    'cert_faint'=>'Selon l’apparence (difficile à distinguer)', 'cert_look' => 'Non visible (peut rester caché)',
],

// ============================================================
// イタリア語 (Italian)
// ============================================================
'it' => [
    'bv_danger' => 'Parentela troppo stretta (come {kin:critical}). I piccoli possono essere più deboli',
    'bv_warning' => 'Parentela stretta (come {kin}). I piani di allevamento non usano queste coppie',
    'bv_sex_male' => 'Per favore specifica un maschio come padre',
    'bv_sex_female' => 'Per favore specifica una femmina come madre',
    'bv_same_bird' => 'Stesso individuo',
    'bv_pedigree_conflict' => 'Impossibile posizionare questo uccello. Per favore modifica manualmente i dati del pedigree.',

    'lineage_exceeded_detail' => 'Limite prudenziale alla ripetizione dello stesso carattere. Nessuna fonte che misuri il danno è stata confermata',
        
    // --- 組の注意の重さの呼び名（印は PageData::MARKS） ---
    'risk_critical' => 'Allevamento vietato',
    'risk_high' => 'Alto rischio',
    'risk_moderate' => 'Cautela',
    'risk_safe' => 'Sicuro',

    // --- INO系チェックメッセージ ---
    'lineage_exceeded_message' => '{type} × stesso carattere, generazione {gen} - oltre il limite',
    'lineage_limit_message' => '{type} × stesso carattere, generazione {gen} - È il limite; un’altra generazione: «{risk}»',
    'lineage_limit_detail' => 'Conta anche senza parentela',
    'lineage_exceeded_action' => 'Non usare questa coppia. Accoppiare con un soggetto senza {lineage} (anche un {lineage} non imparentato continua la serie)',
    'lineage_limit_action' => 'Accoppia la prossima generazione con un uccello senza {lineage} (anche un {lineage} non imparentato continua la serie)',

    // --- パリッド系チェックメッセージ ---
                    
    // --- ファロー系チェックメッセージ ---
                    
    // --- ダークDF蓄積チェック ---
        'double_factor_dark_detail' => 'Ne risentono la qualità del piumaggio e la taglia (non si tratta di letalità né di piccoli deboli)',
    'double_factor_dark_action' => 'Per ottenere {DF} accoppiare due {SF}; accoppiare un {DF} con un soggetto senza {locus:dark}',

    // --- 近交係数チェック ---
    'lineage_rule' => '{lineage} × {lineage}: al massimo {limit} generazioni di seguito, anche senza parentela (limite prudenziale)',
    'general_limit_rule' => 'Altri tratti',
    'double_factor_dark_message' => 'Evitare {locus:dark} {DF} × {DF}',
    // 近交係数の区切り（HEALTH_RULES の inbreeding）にあたる続柄。ほかの文は {ui:kin_…} で引く
    'kin_parent_child'=>'genitore × figlio', 'kin_full_siblings'=>'fratelli pieni', 'kin_half_siblings'=>'fratellastri (un genitore in comune)', 'kin_grandparent'=>'nonno/nonna × nipote', 'kin_uncle'=>'zio/zia × nipote', 'kin_cousins'=>'primi cugini', 
            'f_critical_message' => 'Coefficiente di consanguineità F={f}% - {ui:risk_critical}',
    'f_critical_detail' => 'Come {kin:critical}',
    'f_critical_action' => 'Per favore introduci uccelli da linea completamente diversa',
    'f_high_message' => 'Coefficiente di consanguineità F={f}% - {ui:risk_high}',
    'f_high_detail' => 'Come {kin:high}',
    'f_high_action' => 'Fortemente raccomandato introdurre linea diversa',
    'f_moderate_message' => 'Coefficiente di consanguineità F={f}%',
    'f_moderate_detail' => 'Come {kin:moderate}',
    'f_moderate_action' => 'Richiesta gestione continua della linea',

    // --- 多重スプリット交配 ---
    'many_splits_message' => 'Allevamento multi-portatore ({male}×{female})',
    'many_splits_detail' => 'I piccoli avranno più colori diversi e più spesso un genotipo che l\'aspetto non rivela',
    'many_splits_action' => 'Restringere i tratti obiettivo e fissare gradualmente',

    // --- 一般形質制限 ---
    'general_limit_message' => '{ui:general_limit_rule} gen {gen}',
    'general_limit_detail' => 'Possibile diminuzione della vitalità',
    'general_limit_action' => 'Considera di rinfrescare l\'intera linea',

    // --- サマリー ---
    'summary_safe' => 'Rischio salute: Basso',


    // --- INO系色名フォールバック ---

    // --- 確定/推定ステータス ---
    'cert_sure' => 'Confermato (fenotipo)',
    'cert_faint'=>'Secondo l’aspetto (difficile da distinguere)', 'cert_look' => 'Non visibile (può restare nascosto)',
],

// ============================================================
// スペイン語 (Spanish)
// ============================================================
'es' => [
    'bv_danger' => 'Parentesco demasiado cercano (como {kin:critical}). Las crías pueden ser más débiles',
    'bv_warning' => 'Parentesco cercano (como {kin}). Los planes de cría no usan estas parejas',
    'bv_sex_male' => 'Por favor especifique un macho como padre',
    'bv_sex_female' => 'Por favor especifique una hembra como madre',
    'bv_same_bird' => 'Mismo individuo',
    'bv_pedigree_conflict' => 'No se puede colocar esta ave. Por favor modifique manualmente los datos del pedigrí.',

    'lineage_exceeded_detail' => 'Límite de precaución para repetir el mismo carácter. No se ha confirmado ninguna fuente que mida el daño',
        
    // --- 組の注意の重さの呼び名（印は PageData::MARKS） ---
    'risk_critical' => 'Cría prohibida',
    'risk_high' => 'Alto riesgo',
    'risk_moderate' => 'Precaución',
    'risk_safe' => 'Seguro',

    // --- INO系チェックメッセージ ---
    'lineage_exceeded_message' => '{type} × mismo carácter, generación {gen} - supera el límite',
    'lineage_limit_message' => '{type} × mismo carácter, generación {gen} - Es el límite; una generación más: «{risk}»',
    'lineage_limit_detail' => 'Cuenta aunque no haya parentesco',
    'lineage_exceeded_action' => 'No use esta pareja. Cruce con un ave sin {lineage} (un {lineage} no emparentado también continúa la serie)',
    'lineage_limit_action' => 'Cruce la próxima generación con un ave sin {lineage} (un {lineage} no emparentado también continúa la serie)',

    // --- パリッド系チェックメッセージ ---
                    
    // --- ファロー系チェックメッセージ ---
                    
    // --- ダークDF蓄積チェック ---
        'double_factor_dark_detail' => 'Se resienten la calidad del plumaje y el tamaño (no se trata de letalidad ni de crías débiles)',
    'double_factor_dark_action' => 'Para obtener {DF}, emparejar dos {SF}; emparejar un {DF} con un ave sin {locus:dark}',

    // --- 近交係数チェック ---
    'lineage_rule' => '{lineage} × {lineage}: como máximo {limit} generaciones seguidas, aunque no sean parientes (límite de precaución)',
    'general_limit_rule' => 'Otros rasgos',
    'double_factor_dark_message' => 'Evitar {locus:dark} {DF} × {DF}',
    // 近交係数の区切り（HEALTH_RULES の inbreeding）にあたる続柄。ほかの文は {ui:kin_…} で引く
    'kin_parent_child'=>'padre/madre × hijo/hija', 'kin_full_siblings'=>'hermanos completos', 'kin_half_siblings'=>'medios hermanos (comparten un progenitor)', 'kin_grandparent'=>'abuelo/abuela × nieto/nieta', 'kin_uncle'=>'tío/tía × sobrino/sobrina', 'kin_cousins'=>'primos hermanos', 
            'f_critical_message' => 'Coeficiente de consanguinidad F={f}% - {ui:risk_critical}',
    'f_critical_detail' => 'Tan cercano como {kin:critical}',
    'f_critical_action' => 'Por favor introduzca aves de línea completamente diferente',
    'f_high_message' => 'Coeficiente de consanguinidad F={f}% - {ui:risk_high}',
    'f_high_detail' => 'Tan cercano como {kin:high}',
    'f_high_action' => 'Fuertemente recomendado introducir línea diferente',
    'f_moderate_message' => 'Coeficiente de consanguinidad F={f}%',
    'f_moderate_detail' => 'Tan cercano como {kin:moderate}',
    'f_moderate_action' => 'Requiere gestión continua de línea',

    // --- 多重スプリット交配 ---
    'many_splits_message' => 'Cría multi-portador ({male}×{female})',
    'many_splits_detail' => 'Las crías saldrán en más colores y más de ellas tendrán un genotipo que el aspecto no revela',
    'many_splits_action' => 'Reducir rasgos objetivo y fijar gradualmente',

    // --- 一般形質制限 ---
    'general_limit_message' => '{ui:general_limit_rule} gen {gen}',
    'general_limit_detail' => 'Posible disminución de la vitalidad',
    'general_limit_action' => 'Considere refrescar toda la línea',

    // --- サマリー ---
    'summary_safe' => 'Riesgo salud: Bajo',


    // --- INO系色名フォールバック ---

    // --- 確定/推定ステータス ---
    'cert_sure' => 'Confirmado (fenotipo)',
    'cert_faint'=>'Según el aspecto (difícil de distinguir)', 'cert_look' => 'No visible (puede quedar oculto)',
],

// ============================================================
// インドネシア語 (Indonesian)
// ============================================================
'id' => [
    'bv_danger' => 'Kekerabatan terlalu dekat (sedekat {kin:critical}). Anaknya bisa lebih lemah',
    'bv_warning' => 'Kekerabatan dekat (sedekat {kin}). Rencana pembiakan tidak memakai pasangan seperti ini',
    'bv_sex_male' => 'Silakan tentukan jantan sebagai ayah',
    'bv_sex_female' => 'Silakan tentukan betina sebagai ibu',
    'bv_same_bird' => 'Individu yang sama',
    'bv_pedigree_conflict' => 'Tidak dapat menempatkan burung ini. Silakan ubah data silsilah secara manual.',

    'lineage_exceeded_detail' => 'Batas kehati-hatian untuk pengulangan sifat yang sama. Belum ada sumber terkonfirmasi yang mengukur bahayanya',
        
    // --- 組の注意の重さの呼び名（印は PageData::MARKS） ---
    'risk_critical' => 'Perkawinan dilarang',
    'risk_high' => 'Risiko Tinggi',
    'risk_moderate' => 'Perhatian',
    'risk_safe' => 'Aman',

    // --- INO系チェックメッセージ ---
    'lineage_exceeded_message' => '{type} × sifat sama, generasi {gen} - melewati batas',
    'lineage_limit_message' => '{type} × sifat sama, generasi {gen} - Ini batasnya; satu generasi lagi berarti “{risk}”',
    'lineage_limit_detail' => 'Dihitung walau tidak berkerabat',
    'lineage_exceeded_action' => 'Jangan pakai pasangan ini. Kawinkan dengan burung tanpa {lineage} ({lineage} yang tidak berkerabat pun tetap melanjutkan rangkaian)',
    'lineage_limit_action' => 'Kawinkan generasi berikutnya dengan burung tanpa {lineage} ({lineage} yang tidak berkerabat pun tetap melanjutkan rangkaian)',

    // --- パリッド系チェックメッセージ ---
                    
    // --- ファロー系チェックメッセージ ---
                    
    // --- ダークDF蓄積チェック ---
        'double_factor_dark_detail' => 'Kualitas bulu dan ukuran tubuh menurun (bukan laporan kematian atau anakan lemah)',
    'double_factor_dark_action' => 'Untuk menghasilkan {DF}, pasangkan dua burung {SF}; pasangkan burung {DF} dengan burung tanpa {locus:dark}',

    // --- 近交係数チェック ---
    'lineage_rule' => '{lineage} × {lineage}: paling banyak {limit} generasi berturut-turut, meski tidak berkerabat (batas kehati-hatian)',
    'general_limit_rule' => 'Sifat lain',
    'double_factor_dark_message' => 'Hindari {locus:dark} {DF} × {DF}',
    // 近交係数の区切り（HEALTH_RULES の inbreeding）にあたる続柄。ほかの文は {ui:kin_…} で引く
    'kin_parent_child'=>'induk × anak', 'kin_full_siblings'=>'saudara kandung', 'kin_half_siblings'=>'saudara seayah/seibu (berbagi satu orang tua)', 'kin_grandparent'=>'kakek/nenek × cucu', 'kin_uncle'=>'paman/bibi × keponakan', 'kin_cousins'=>'sepupu', 
            'f_critical_message' => 'Koefisien inbreeding F={f}% - {ui:risk_critical}',
    'f_critical_detail' => 'Sedekat {kin:critical}',
    'f_critical_action' => 'Silakan masukkan burung dari garis keturunan yang benar-benar berbeda',
    'f_high_message' => 'Koefisien inbreeding F={f}% - {ui:risk_high}',
    'f_high_detail' => 'Sedekat {kin:high}',
    'f_high_action' => 'Sangat disarankan memasukkan garis keturunan berbeda',
    'f_moderate_message' => 'Koefisien inbreeding F={f}%',
    'f_moderate_detail' => 'Sedekat {kin:moderate}',
    'f_moderate_action' => 'Diperlukan manajemen garis keturunan berkelanjutan',

    // --- 多重スプリット交配 ---
    'many_splits_message' => 'Perkawinan multi-split ({male}×{female})',
    'many_splits_detail' => 'Warna anak lebih beragam, dan lebih banyak anak yang genotipenya tidak terlihat dari penampilan',
    'many_splits_action' => 'Persempit sifat target dan fiksasi secara bertahap',

    // --- 一般形質制限 ---
    'general_limit_message' => '{ui:general_limit_rule} gen {gen}',
    'general_limit_detail' => 'Kemungkinan penurunan vitalitas',
    'general_limit_action' => 'Pertimbangkan untuk menyegarkan seluruh garis keturunan',

    // --- サマリー ---
    'summary_safe' => 'Risiko kesehatan: Rendah',


    // --- INO系色名フォールバック ---

    // --- 確定/推定ステータス ---
    'cert_sure' => 'Terkonfirmasi (fenotipe)',
    'cert_faint'=>'Sesuai tampilan (sulit dibedakan)', 'cert_look' => 'Tidak terlihat (bisa tersembunyi)',
],

// ============================================================
// タイ語 (Thai)
// ============================================================
'th' => [
    'bv_danger' => 'เป็นญาติใกล้ชิดเกินไป (ใกล้เท่า{kin:critical}) ลูกอาจอ่อนแอลง',
    'bv_warning' => 'เป็นญาติใกล้ชิด (ใกล้เท่า{kin}) แผนผสมพันธุ์จะไม่ใช้คู่แบบนี้',
    'bv_sex_male' => 'กรุณาระบุตัวผู้เป็นพ่อพันธุ์',
    'bv_sex_female' => 'กรุณาระบุตัวเมียเป็นแม่พันธุ์',
    'bv_same_bird' => 'นกตัวเดียวกัน',
    'bv_pedigree_conflict' => 'ไม่สามารถวางนกนี้ได้ กรุณาแก้ไขข้อมูลพงศาวลีด้วยตนเอง',

    'lineage_exceeded_detail' => 'ขีดจำกัดเพื่อความระมัดระวังในการผสมลักษณะเดิมซ้ำ ยังไม่พบแหล่งข้อมูลที่วัดผลเสียได้',
        
    // --- 組の注意の重さの呼び名（印は PageData::MARKS） ---
    'risk_critical' => 'ห้ามผสมพันธุ์',
    'risk_high' => 'ความเสี่ยงสูง',
    'risk_moderate' => 'ระวัง',
    'risk_safe' => 'ปลอดภัย',

    // --- INO系チェックメッセージ ---
    'lineage_exceeded_message' => '{type} × ลักษณะเดียวกัน รุ่นที่ {gen} - เกินขีดจำกัด',
    'lineage_limit_message' => '{type} × ลักษณะเดียวกัน รุ่นที่ {gen} - ถึงขีดจำกัดแล้ว หากทำต่ออีกรุ่นจะเป็น “{risk}”',
    'lineage_limit_detail' => 'นับแม้ไม่ใช่ญาติกัน',
    'lineage_exceeded_action' => 'อย่าใช้คู่นี้ ให้ผสมกับนกที่ไม่มี {lineage} (แม้ {lineage} ที่ไม่ใช่ญาติก็ยังนับต่อเนื่อง)',
    'lineage_limit_action' => 'รุ่นต่อไปให้ผสมกับนกที่ไม่มี {lineage} (แม้ {lineage} ที่ไม่ใช่ญาติก็ยังนับต่อเนื่อง)',

    // --- パリッド系チェックメッセージ ---
                    
    // --- ファロー系チェックメッセージ ---
                    
    // --- ダークDF蓄積チェック ---
        'double_factor_dark_detail' => 'คุณภาพขนและขนาดตัวจะลดลง (ไม่ใช่รายงานเรื่องการตายหรือลูกอ่อนแอ)',
    'double_factor_dark_action' => 'หากต้องการ {DF} ให้จับคู่นก {SF} สองตัว และจับคู่นก {DF} กับนกที่ไม่มี {locus:dark}',

    // --- 近交係数チェック ---
    'lineage_rule' => '{lineage} × {lineage}: ไม่เกิน {limit} รุ่นติดต่อกัน แม้ไม่ได้เป็นญาติกัน (ขีดจำกัดเพื่อความระมัดระวัง)',
    'general_limit_rule' => 'ลักษณะอื่น',
    'double_factor_dark_message' => 'หลีกเลี่ยง {locus:dark} {DF} × {DF}',
    // 近交係数の区切り（HEALTH_RULES の inbreeding）にあたる続柄。ほかの文は {ui:kin_…} で引く
    'kin_parent_child'=>'พ่อแม่ × ลูก', 'kin_full_siblings'=>'พี่น้องร่วมพ่อแม่', 'kin_half_siblings'=>'พี่น้องต่างพ่อหรือต่างแม่ (มีพ่อหรือแม่ร่วมกันหนึ่งตัว)', 'kin_grandparent'=>'ปู่ย่าตายาย × หลาน', 'kin_uncle'=>'ลุงป้าน้าอา × หลาน', 'kin_cousins'=>'ลูกพี่ลูกน้อง', 
            'f_critical_message' => 'ค่าสัมประสิทธิ์เลือดชิด F={f}% - {ui:risk_critical}',
    'f_critical_detail' => 'ใกล้เท่า{kin:critical}',
    'f_critical_action' => 'กรุณานำเข้านกจากสายเลือดที่ไม่เกี่ยวข้องโดยสิ้นเชิง',
    'f_high_message' => 'ค่าสัมประสิทธิ์เลือดชิด F={f}% - {ui:risk_high}',
    'f_high_detail' => 'ใกล้เท่า{kin:high}',
    'f_high_action' => 'แนะนำอย่างยิ่งให้นำเข้าสายเลือดอื่น',
    'f_moderate_message' => 'ค่าสัมประสิทธิ์เลือดชิด F={f}%',
    'f_moderate_detail' => 'ใกล้เท่า{kin:moderate}',
    'f_moderate_action' => 'ต้องการการจัดการสายเลือดอย่างต่อเนื่อง',

    // --- 多重スプリット交配 ---
    'many_splits_message' => 'เพาะพันธุ์มัลติสปลิท ({male}×{female})',
    'many_splits_detail' => 'ลูกจะมีหลายสีมากขึ้น และมีลูกมากขึ้นที่ดูจากลักษณะแล้วบอกจีโนไทป์ไม่ได้',
    'many_splits_action' => 'จำกัดลักษณะเป้าหมายและตรึงทีละน้อย',

    // --- 一般形質制限 ---
    'general_limit_message' => '{ui:general_limit_rule}รุ่นที่ {gen}',
    'general_limit_detail' => 'อาจมีความมีชีวิตชีวาลดลง',
    'general_limit_action' => 'พิจารณาเติมเลือดใหม่ให้ทั้งสายเลือด',

    // --- サマリー ---
    'summary_safe' => 'ความเสี่ยงสุขภาพ: ต่ำ',


    // --- INO系色名フォールバック ---

    // --- 確定/推定ステータス ---
    'cert_sure' => 'ยืนยัน (ฟีโนไทป์)',
    'cert_faint'=>'ตามลักษณะที่เห็น (แยกได้ยาก)', 'cert_look' => 'ไม่เห็นลักษณะ (อาจซ่อนอยู่)',
],

// ============================================================
// ポルトガル語 (Portuguese)
// ============================================================
'pt' => [
    'bv_danger' => 'Parentesco próximo demais (tanto quanto {kin:critical}). As crias podem ser mais fracas',
    'bv_warning' => 'Parentesco próximo (como {kin}). Os planos de criação não usam estes pares',
    'bv_sex_male' => 'Por favor especifique um macho como pai.',
    'bv_sex_female' => 'Por favor especifique uma fêmea como mãe.',
    'bv_same_bird' => 'Mesma ave',
    'bv_pedigree_conflict' => 'Não foi possível posicionar esta ave. Por favor ajuste os dados do pedigree manualmente.',

    'lineage_exceeded_detail' => 'Limite de precaução para repetir a mesma característica. Nenhuma fonte que meça o dano foi confirmada',
        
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
    'cert_sure' => 'Confirmado (fenótipo)',
    'cert_faint'=>'Conforme a aparência (difícil de distinguir)', 'cert_look' => 'Não visível (pode ficar oculto)',
    'risk_critical' => 'Acasalamento proibido',
    'risk_high' => 'Alto risco',
    'risk_moderate' => 'Cautela',
    'lineage_exceeded_message' => '{type} × mesma característica, geração {gen} - acima do limite',
    'lineage_limit_message' => '{type} × mesma característica, geração {gen} - É o limite; mais uma geração: “{risk}”',
    'lineage_limit_detail' => 'Conta mesmo sem parentesco',
    'lineage_exceeded_action' => 'Não use este par. Acasale com uma ave sem {lineage} (um {lineage} sem parentesco também continua a série)',
    'lineage_limit_action' => 'Acasale a próxima geração com uma ave sem {lineage} (um {lineage} sem parentesco também continua a série)',
                                                'double_factor_dark_detail' => 'A qualidade da plumagem e o porte pioram (não se trata de letalidade nem de filhotes fracos)',
    'double_factor_dark_action' => 'Para obter {DF}, acasalar duas aves {SF}; acasalar uma ave {DF} com uma sem {locus:dark}',
    'lineage_rule' => '{lineage} × {lineage}: no máximo {limit} gerações seguidas, mesmo sem parentesco (limite de precaução)',
    'general_limit_rule' => 'Outras características',
    'double_factor_dark_message' => 'Evitar {locus:dark} {DF} × {DF}',
    // 近交係数の区切り（HEALTH_RULES の inbreeding）にあたる続柄。ほかの文は {ui:kin_…} で引く
    'kin_parent_child'=>'pai/mãe × filho/filha', 'kin_full_siblings'=>'irmãos completos', 'kin_half_siblings'=>'meios-irmãos (um dos pais em comum)', 'kin_grandparent'=>'avô/avó × neto/neta', 'kin_uncle'=>'tio/tia × sobrinho/sobrinha', 'kin_cousins'=>'primos de primeiro grau', 
            'f_critical_message' => 'Coeficiente de consanguinidade F={f}% - {ui:risk_critical}',
    'f_critical_detail' => 'Tão próximo quanto {kin:critical}',
    'f_critical_action' => 'Introduza aves de uma linhagem completamente diferente',
    'f_high_message' => 'Coeficiente de consanguinidade F={f}% - {ui:risk_high}',
    'f_high_detail' => 'Tão próximo quanto {kin:high}',
    'f_high_action' => 'Recomenda-se fortemente introduzir outra linhagem',
    'f_moderate_message' => 'Coeficiente de consanguinidade F={f}%',
    'f_moderate_detail' => 'Tão próximo quanto {kin:moderate}',
    'f_moderate_action' => 'É necessária uma gestão contínua da linhagem',
    'many_splits_message' => 'Acasalamento de portadores múltiplos ({male}×{female})',
    'many_splits_detail' => 'Os filhotes terão mais cores diferentes e mais deles um genótipo que a aparência não revela',
    'many_splits_action' => 'Restrinja as características alvo e fixe-as gradualmente',
    'general_limit_message' => '{ui:general_limit_rule}, geração {gen}',
    'general_limit_detail' => 'Possível diminuição da vitalidade',
    'general_limit_action' => 'Considere renovar toda a linhagem',
    'summary_safe' => 'Risco de saúde: baixo',
],

// ============================================================
// オランダ語 (Dutch)
// ============================================================
'nl' => [
    'bv_danger' => 'Te nauw verwant (zo nauw als {kin:critical}). De jongen kunnen zwakker zijn',
    'bv_warning' => 'Nauw verwant (zo nauw als {kin}). Kweekplannen gebruiken zulke koppels niet',
    'bv_sex_male' => 'Geef een man op als vader',
    'bv_sex_female' => 'Geef een pop op als moeder',
    'bv_same_bird' => 'Dezelfde vogel',
    'bv_pedigree_conflict' => 'Kon deze vogel niet positioneren. Pas de stamboomgegevens handmatig aan.',

    'lineage_exceeded_detail' => 'Een voorzorgsgrens voor het herhalen van hetzelfde kenmerk. Een bron die de schade meet is niet bevestigd',
        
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
    'cert_sure' => 'Bevestigd (fenotype)',
    'cert_faint'=>'Zoals het eruitziet (moeilijk te onderscheiden)', 'cert_look' => 'Niet zichtbaar (kan verborgen blijven)',
    'risk_critical' => 'Paring verboden',
    'risk_high' => 'Hoog risico',
    'risk_moderate' => 'Let op',
    'lineage_exceeded_message' => '{type} × zelfde kenmerk, generatie {gen} - over de grens',
    'lineage_limit_message' => '{type} × zelfde kenmerk, generatie {gen} - Dit is de grens; nog een generatie betekent “{risk}”',
    'lineage_limit_detail' => 'Telt ook zonder verwantschap',
    'lineage_exceeded_action' => 'Gebruik dit koppel niet. Koppel aan een vogel zonder {lineage} (ook een niet-verwante {lineage} zet de reeks voort)',
    'lineage_limit_action' => 'Koppel de volgende generatie aan een vogel zonder {lineage} (ook een niet-verwante {lineage} zet de reeks voort)',
                                                'double_factor_dark_detail' => 'Bevederingskwaliteit en formaat gaan achteruit (het gaat niet om letaliteit of zwakke jongen)',
    'double_factor_dark_action' => 'Kweek {DF} uit twee {SF}-vogels; paar een {DF}-vogel met een vogel zonder {locus:dark}',
    'lineage_rule' => '{lineage} × {lineage}: hoogstens {limit} generaties achter elkaar, ook zonder verwantschap (voorzorgsgrens)',
    'general_limit_rule' => 'Overige eigenschappen',
    'double_factor_dark_message' => 'Vermijd {locus:dark} {DF} × {DF}',
    // 近交係数の区切り（HEALTH_RULES の inbreeding）にあたる続柄。ほかの文は {ui:kin_…} で引く
    'kin_parent_child'=>'ouder × kind', 'kin_full_siblings'=>'volle broer × zus', 'kin_half_siblings'=>'halfbroer × halfzus (één gemeenschappelijke ouder)', 'kin_grandparent'=>'grootouder × kleinkind', 'kin_uncle'=>'oom/tante × neef/nicht', 'kin_cousins'=>'volle neef × nicht', 
            'f_critical_message' => 'Inteeltcoëfficiënt F={f}% - {ui:risk_critical}',
    'f_critical_detail' => 'Zo nauw als {kin:critical}',
    'f_critical_action' => 'Breng vogels uit een volledig andere bloedlijn in',
    'f_high_message' => 'Inteeltcoëfficiënt F={f}% - {ui:risk_high}',
    'f_high_detail' => 'Zo nauw als {kin:high}',
    'f_high_action' => 'Inbrengen van een andere bloedlijn sterk aanbevolen',
    'f_moderate_message' => 'Inteeltcoëfficiënt F={f}%',
    'f_moderate_detail' => 'Zo nauw als {kin:moderate}',
    'f_moderate_action' => 'Voortdurend bloedlijnbeheer vereist',
    'many_splits_message' => 'Paring met meervoudige splits ({male}×{female})',
    'many_splits_detail' => 'De jongen krijgen meer verschillende kleuren en bij meer van hen verraadt het uiterlijk het genotype niet',
    'many_splits_action' => 'Beperk de doeleigenschappen en leg ze stapsgewijs vast',
    'general_limit_message' => '{ui:general_limit_rule}, generatie {gen}',
    'general_limit_detail' => 'Mogelijke afname van vitaliteit',
    'general_limit_action' => 'Overweeg de hele bloedlijn te verversen',
    'summary_safe' => 'Gezondheidsrisico: laag',
],

// ============================================================
// タガログ語 (Tagalog)
// ============================================================
'tl' => [
    'bv_danger' => 'Masyadong malapit ang pagkakamag-anak (kasinlapit ng {kin:critical}). Maaaring mas mahina ang mga inakay',
    'bv_warning' => 'Malapit ang pagkakamag-anak (kasinlapit ng {kin}). Hindi ginagamit ng breeding plan ang ganitong pares',
    'bv_sex_male' => 'Pakitukoy ang lalaki bilang ama.',
    'bv_sex_female' => 'Pakitukoy ang babae bilang ina.',
    'bv_same_bird' => 'Parehong ibon',
    'bv_pedigree_conflict' => 'Hindi maiposisyon ang ibong ito. Manu-manong ayusin ang pedigree data.',

    'lineage_exceeded_detail' => 'Hangganan bilang pag-iingat sa pag-uulit ng parehong katangian. Wala pang nakumpirmang sangguniang sumukat sa pinsala',
        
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
    'cert_sure' => 'Nakumpirma (phenotype)',
    'cert_faint'=>'Ayon sa itsura (mahirap makilala)', 'cert_look' => 'Hindi nakikita (maaaring nakatago)',
    'risk_critical' => 'Ipinagbabawal ang pagpapalahi',
    'risk_high' => 'Mataas ang panganib',
    'risk_moderate' => 'Mag-ingat',
    'lineage_exceeded_message' => '{type} × parehong katangian, ika-{gen} henerasyon - lampas sa hangganan',
    'lineage_limit_message' => '{type} × parehong katangian, ika-{gen} henerasyon - Ito na ang limitasyon; ang isa pang henerasyon ay “{risk}”',
    'lineage_limit_detail' => 'Binibilang kahit hindi magkamag-anak',
    'lineage_exceeded_action' => 'Huwag gamitin ang pares na ito. Ipares sa ibong walang {lineage} (kahit hindi kamag-anak na {lineage} ay nagpapatuloy ng sunod-sunod)',
    'lineage_limit_action' => 'Ipares ang susunod na henerasyon sa ibong walang {lineage} (kahit hindi kamag-anak na {lineage} ay nagpapatuloy ng sunod-sunod)',
                                                'double_factor_dark_detail' => 'Humihina ang kalidad ng balahibo at lumiliit ang katawan (hindi ito ulat ng pagkamatay o mahihinang inakay)',
    'double_factor_dark_action' => 'Para makakuha ng {DF}, ipares ang dalawang {SF}; ipares ang {DF} sa ibong walang {locus:dark}',
    'lineage_rule' => '{lineage} × {lineage}: hanggang {limit} sunod na henerasyon, kahit hindi magkamag-anak (hangganan bilang pag-iingat)',
    'general_limit_rule' => 'Iba pang katangian',
    'double_factor_dark_message' => 'Iwasan ang {locus:dark} {DF} × {DF}',
    // 近交係数の区切り（HEALTH_RULES の inbreeding）にあたる続柄。ほかの文は {ui:kin_…} で引く
    'kin_parent_child'=>'magulang × anak', 'kin_full_siblings'=>'buong magkapatid', 'kin_half_siblings'=>'magkapatid sa isang magulang', 'kin_grandparent'=>'lolo/lola × apo', 'kin_uncle'=>'tiyo/tiya × pamangkin', 'kin_cousins'=>'magpinsang buo', 
            'f_critical_message' => 'Inbreeding coefficient F={f}% - {ui:risk_critical}',
    'f_critical_detail' => 'Kasinlapit ng {kin:critical}',
    'f_critical_action' => 'Magpasok ng mga ibon mula sa lubos na ibang linya',
    'f_high_message' => 'Inbreeding coefficient F={f}% - {ui:risk_high}',
    'f_high_detail' => 'Kasinlapit ng {kin:high}',
    'f_high_action' => 'Mariing inirerekomenda ang pagpasok ng ibang linya',
    'f_moderate_message' => 'Inbreeding coefficient F={f}%',
    'f_moderate_detail' => 'Kasinlapit ng {kin:moderate}',
    'f_moderate_action' => 'Kailangan ng tuloy-tuloy na pamamahala ng linya',
    'many_splits_message' => 'Pagpapares ng multi-split ({male}×{female})',
    'many_splits_detail' => 'Mas maraming kulay ang lalabas sa mga inakay, at mas marami ang hindi malalaman ang genotype sa anyo lamang',
    'many_splits_action' => 'Bawasan ang mga target na katangian at i-fix nang paunti-unti',
    'general_limit_message' => '{ui:general_limit_rule}, ika-{gen} henerasyon',
    'general_limit_detail' => 'Posibleng paghina ng sigla',
    'general_limit_action' => 'Pag-isipang i-refresh ang buong linya',
    'summary_safe' => 'Panganib sa kalusugan: Mababa',
],

];

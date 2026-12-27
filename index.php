<?php
// エラーはサーバーの記録にだけ書く（内部の情報を画面に出さない）
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

/**
 * @license CC BY-NC-SA 4.0
 * Commercial use requires consultation.
 * NPO/Educational use welcome.
 * 
 * 「制度は責任を放棄した。制度外がそれを果たす。」
 * 制度外文明・かならづプロジェクト
 *
 * Agapornis Gene-Forge v7.0
 * 連鎖遺伝（Linkage Genetics）対応版
 * FamilyEstimator V3 搭載
 * 色名: ALBS の出陳区分がある色は ALBS 名、無い色は AOC（国際名）
 * 
 * v6.7.3 → v6.7.4 変更点:
 * - 全ハードコードをt()関数呼び出しに統一
 * - 多言語対応基盤整備
 */
require_once 'version.php';
require_once 'genetics.php';
require_once 'lang.php';

// URL・フォームの項目は、どれも1つの値（文字列）として受け取る。`target[]=x` のような配列が来たら空の値として扱う
// （そのまま使うと型の誤りで PHP が止まっていた。空なら、ふだんの入力の誤りとして表示される）
foreach (['_GET', '_POST', '_REQUEST', '_COOKIE'] as $__src) {
    foreach ($GLOBALS[$__src] as $__k => $__v) if (is_array($__v)) $GLOBALS[$__src][$__k] = '';
}
unset($__src, $__k, $__v);

/**
 * v7.3.2: プレースホルダー置換ヘルパー（opcacheバイパス用）
 * t_pf()の結果に対して追加の置換を行う
 */
function t_pf_fix(string $text, array $params = []): string {
    foreach ($params as $key => $value) {
        $text = str_replace('{' . $key . '}', (string)$value, $text);
    }
    return $text;
}

$lang = getLang();
// セキュリティ: langパラメータをホワイトリストで検証
if (isset($_GET['lang']) && $_GET['lang'] === $lang) {   // $lang は getLang() が辞書の言語だけに絞った値
    setcookie('lang', $lang, [
        'expires' => time() + 86400 * 365,
        'path' => '/',
        'secure' => isset($_SERVER['HTTPS']),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
}

/**
 * 遺伝子型の入力値（URL・フォーム）を読む。未入力は野生型、並び順違い・旧表記は正規形にそろえる（SSOT: genetics.php）
 */
/**
 * 交配計算・家系推定の通知（エラー・読み替え・前提）を、今の言語の文にする
 * @param array $item ['code' => ..., 'parent' => 'f'|'m', 'locus' => ..., 'value' => ..., ...]
 */
function calcMessage(array $item, string $lang): string {
    $nameKey = $lang === 'ja' ? 'ja' : 'en';
    $locusName = fn($l) => AgapornisLoci::LOCI[$l]['name'][$nameKey] ?? $l;
    $params = [
        '{parent}' => isset($item['parent']) ? t($item['parent'] === 'f' ? 'father' : 'mother') : '',
        '{locus}' => isset($item['locus']) ? $locusName($item['locus']) : '',
        '{value}' => (string)($item['value'] ?? ''),
        '{to}' => (string)($item['to'] ?? ''),
        '{loci}' => implode(' – ', array_map($locusName, $item['loci'] ?? [])),
        '{n}' => (string)($item['arrangements'] ?? ''),
    ];
    // 眼の色・濃さ欄が羽色と合わない: 欄の選択肢と同じ言葉で出す
    if (in_array($item['code'] ?? '', ['eye_conflict', 'dark_conflict'], true)) {
        $word = fn($v) => t(($item['code'] === 'eye_conflict' ? 'eye_' : 'dark_') . $v);
        $params = ['{colour}' => AgapornisLoci::COLOR_DEFINITIONS[$item['colour']][$nameKey] ?? $item['colour'], '{value}' => $word($item['value']), '{to}' => $word($item['to'])];
        return (isset($item['parent']) ? t($item['parent'] === 'f' ? 'father' : 'mother') . ': ' : '') . strtr(t('calc_' . $item['code']), $params);
    }
    return strtr(t('calc_' . ($item['code'] ?? '')), $params);
}

function genotypeInput(string $field, string $locus, string $sex): string {
    $value = $_REQUEST[$field] ?? AgapornisLoci::wildGenotype($locus, $sex);
    return AgapornisLoci::canonicalGenotype($locus, (string)$value);
}

/**
 * 遺伝子型の選択欄（選択肢と表記は AgapornisLoci::GENOTYPE_OPTIONS が正本）
 */
function renderGenotypeSelect(string $name, string $locus, string $sex, string $selected): string {
    $opt = AgapornisLoci::GENOTYPE_OPTIONS[$locus] ?? [];
    $list = $opt[$sex] ?? ($opt['options'] ?? []);
    $html = '<select name="' . htmlspecialchars($name) . '">';
    foreach ($list as [$value, $label]) {
        $html .= '<option value="' . htmlspecialchars($value) . '"' . ($selected === $value ? ' selected' : '') . '>' . htmlspecialchars($label) . '</option>';
    }
    return $html . '</select>';
}

/**
 * 共通：表現型選択肢を生成
 * 全画面で統一された選択肢を使用
 * v6.7.4: 全ラベルをt()関数経由に変更
 */
function renderPhenotypeSelect(string $prefix, string $field, bool $isJa = true, string $selected = ''): string {
    if ($field === 'baseColor') {
        $grouped = AgapornisLoci::groupedByCategory();
        $html = '<select name="' . $prefix . '_' . $field . '" class="form-select">';
        foreach ($grouped as $category => $colors) {
            $html .= '<optgroup label="' . htmlspecialchars(AgapornisLoci::categoryLabel($category, $isJa)) . '">';
            foreach ($colors as $key => $data) {
                $label = $isJa ? $data['ja'] : $data['en'];
                $sel = ($selected === $key) ? ' selected' : '';
                $html .= '<option value="' . $key . '"' . $sel . '>' . htmlspecialchars($label) . '</option>';
            }
            $html .= '</optgroup>';
        }
        $html .= '</select>';
        return $html;
    }    
    switch ($field) {
        case 'eyeColor':
            $sel = function($v) use ($selected) { return $selected === $v ? ' selected' : ''; };
            return '<select name="' . $prefix . '_eyeColor" class="form-select">
                <option value="black"' . $sel('black') . '>' . t('eye_black') . '</option>
                <option value="red"' . $sel('red') . '>' . t('eye_red') . '</option>
                <option value="plum"' . $sel('plum') . '>' . t('eye_plum') . '</option>
            </select>';
            
        case 'darkness':
            $sel = function($v) use ($selected) { return $selected === $v ? ' selected' : ''; };
            return '<select name="' . $prefix . '_darkness" class="form-select">
                <option value="unknown"' . $sel('unknown') . '>' . t('dark_auto') . '</option>
                <option value="none"' . $sel('none') . '>' . t('dark_none') . '</option>
                <option value="sf"' . $sel('sf') . '>' . t('dark_sf') . '</option>
                <option value="df"' . $sel('df') . '>' . t('dark_df') . '</option>
            </select>';
    }
    return '';
}

/**
 * v7.3.20: 近親交配制限セクションのHTML生成
 * 全ての結果セクションで共通使用
 */
function renderInbreedingLimitSection(): string {
    ['ino' => $ino, 'pallid' => $pallid, 'fallow' => $fallow] = array_map(fn($rule) => $rule['limit'], AgapornisLoci::HEALTH_RULES['lineages']);
    return '
    <div class="card inbreeding-limit-section" style="margin-top: 1.5rem;">
        <h3 class="card-title">' . t('inbreeding_limit') . '</h3>
        <div class="health-recommendations">
            <ul>
                <li class="urgency-critical"><strong>INO (' . t('lutino') . '/' . t('creamino') . '/' . t('pure_white') . '): ' . $ino . ' ' . t('generation') . '</strong><span class="rec-detail">' . t('static_ino_limit_desc') . '</span></li>
                <li class="urgency-critical"><strong>' . t('pallid') . ': ' . $pallid . ' ' . t('generation') . '</strong><span class="rec-detail">' . t('static_pallid_limit_desc') . '</span></li>
                <li class="urgency-high"><strong>' . t('fallow') . ': ' . $fallow . ' ' . t('generation') . '</strong><span class="rec-detail">' . t('static_fallow_limit_desc') . '</span></li>
                <li class="urgency-moderate"><strong>' . t('static_dark_df_title') . '</strong><span class="rec-detail">' . t('static_dark_df_desc') . '</span></li>
                <li><strong>' . t('static_general_limit') . '</strong></li>
            </ul>
        </div>
    </div>';
}

/** 結果の近くに出す「記号の見方」（tqaq・+W などの読み方）。記号と名前は AgapornisLoci::notation */
function renderNotation(string $lang): string {
    $n = AgapornisLoci::notation($lang === 'ja');
    $lines = [
        strtr(t('notation_pair'), ['{pair}' => $n['pair'][0], '{names}' => implode(' + ', $n['pair'][1])]),
        strtr(t('notation_wild'), ['{symbols}' => implode(', ', $n['wild'])]),
        implode(', ', array_map(fn($a, $name) => "$a = $name", array_keys($n['alleles']), $n['alleles'])),
        strtr(t('notation_w'), ['{loci}' => implode(', ', $n['sexLinked']), '{wild}' => $n['hen'][0], '{mutant}' => $n['hen'][1]]),
    ];
    return '<details class="notation-help" style="margin:.75rem 0;font-size:.85rem;color:var(--text-muted);"><summary>ℹ️ ' . htmlspecialchars(t('notation_title')) . '</summary><ul style="margin:.5rem 0 0 1.25rem;">'
        . implode('', array_map(fn($x) => '<li>' . htmlspecialchars($x) . '</li>', $lines)) . '</ul></details>';
}

$result = null;
$familyResult = null;
/** 見た目からの推定の入力。計算と入力の欄が同じ値を使う。羽色が無ければ空のまま（グリーンとみなさない） */
function estimateInput(): array
{
    return ['sex' => $_REQUEST['sex'] ?? 'male', 'baseColor' => $_REQUEST['est_baseColor'] ?? '', 'eyeColor' => $_REQUEST['est_eyeColor'] ?? 'black', 'darkness' => $_REQUEST['est_darkness'] ?? 'unknown'];
}

$action = $_REQUEST['action'] ?? '';
$activeTab = 'birddb';

if ($action === 'calculate') {
    try {
        $calculator = new GeneticsCalculator();
        // offspring_records: 結果の組ごとに「個体として登録」の下書きを作る
        $result = $calculator->calculateOffspring(['offspring_records' => 1] + GeneticsCalculator::fromRequest($_REQUEST));

        $activeTab = 'feasibility';
    } catch (Throwable $e) {
        error_log('calculate: ' . $e->getMessage() . "\n" . $e->getTraceAsString());
        $result = ['errors' => [['code' => 'failed']]];
        $activeTab = 'feasibility';
    }
} elseif ($action === 'calculate_csv') {
    // v7.3.15: 全件CSV出力（フィルタリングなし）
    $calculator = new GeneticsCalculator();
    $result = $calculator->calculateOffspring(['phenotype_only' => 1] + GeneticsCalculator::fromRequest($_REQUEST));

    // CSVヘッダー出力
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="breeding_results_full.csv"');

    $output = fopen('php://output', 'w');
    // BOM for Excel
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

    // ヘッダー行
    fputcsv($output, ['Sex', 'Phenotype (JA)', 'Phenotype (EN)', 'Share of all chicks, both sexes (%)', 'Share within that sex (%)', 'Eye Color', 'Color Key']);

    // データ行
    $offspring = $result['phenotype'] ?? [];
    // 0.01% 未満は有効数字で書く（小数4桁では、ありうる羽色が 0.0000 になる）
    $percent = fn(float $p) => $p > 0 && $p < 0.01 ? sprintf('%.4g', $p) : number_format($p, 4);
    foreach ($offspring as $o) {
        $prob = ($o['probability'] ?? 0) * 100;
        fputcsv($output, [
            $o['sex'] === 'male' ? 'Male' : 'Female',
            $o['phenotype_ja'] ?? $o['phenotype'] ?? '',
            $o['phenotype_en'] ?? '',
            // 分母は画面と同じ2つ: 子全体と、同じ性別の子（オスとメスは半々なので2倍）
            $percent($prob),
            $percent(2 * $prob),
            $o['eyeColor'] ?? '',
            $o['colorKey'] ?? ''
        ]);
    }
    // 羽色が多すぎて省いたときは、省いた割合を最後の行に書く（黙って省かない）
    if (!empty($result['omitted'])) {
        fputcsv($output, ['', '（省略した羽色の合計）', '(sum of the colours left out)', number_format($result['omitted']['phenotypeProbability'] * 100, 4), '', '', '']);
    }
    fclose($output);
    exit;
} elseif ($action === 'pathfind') {
    $pathfinder = new PathFinder();
    $result = $pathfinder->findPath($_REQUEST['target'] ?? '', true);
    $activeTab = 'pathfinder';
} elseif ($action === 'estimate') {
    $estimator = new GenotypeEstimator();
    $result = $estimator->estimate(
        ...[...array_values(estimateInput()), $lang === 'ja']
    );
    $activeTab = 'estimator';
} elseif ($action === 'family_infer') {
    $familyEstimator = new FamilyEstimatorV3();
    $rawJson = $_REQUEST['familyData'] ?? '{}';
    $familyData = json_decode($rawJson, true);
    $targetPosition = $_REQUEST['targetPosition'] ?? '';
    // JSON検証: デコード失敗または不正な構造をチェック
    if (json_last_error() !== JSON_ERROR_NONE) {
        $familyResult = ['error' => 'Invalid JSON data'];
    } elseif (!is_array($familyData)) {
        $familyResult = ['error' => 'Invalid data structure'];
    } elseif ($familyData && $targetPosition) {
        $familyResult = $familyEstimator->estimate($familyData, $targetPosition);
    } else {
        $familyResult = ['error' => t('select_target')];
    }
    $activeTab = 'family';
}
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <title>🦜 Gene-Forge v<?= APP_VERSION ?></title>
    <?php /* 書体は飾り: 届かなくても画面を止めない（以前は、書体のサーバーが応えないと真っ白のまま待った） */ ?><link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;700&family=Noto+Sans+JP:wght@300;400;500;700&family=JetBrains+Mono:wght@400&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
    <link rel="icon" href="data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><text y=%22.9em%22 font-size=%2290%22>🦜</text></svg>">
    <meta name="description" content="<?= htmlspecialchars(t('subtitle')) ?>">
    <script>
    /** プログラムの読み込みに失敗した: 押しても何も起きない画面にせず、読み直しを勧める */
    function scriptMissing() { document.getElementById('scriptMissing').hidden = false; }
    </script>
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
    <style>
        /* ロービジ対策：明るい文字色 */
        .guide-item p{color:#b8c0cc !important}
        .guide-item strong{color:#fff !important}
        .guide-item.active{background:#0d2a31;border-color:#00e5ff;box-shadow:inset 0 4px 0 #00e5ff}
        .section-label{color:#b8c0cc !important}
        .slot-label{color:#99aabb !important}
        .bird-details{color:#aabbcc !important}
        .empty-hint{color:#99aabb !important}
        .target-display{color:#b8c0cc !important}
        .connector-row{color:#8899aa !important}
        
        /* グローバルモード切替（アプリ全体のヘッダー直下） */
        .global-mode-switch{display:flex;align-items:center;justify-content:center;gap:1rem;padding:1rem 1.5rem;background:#1a1f26;border-radius:10px;margin:0 auto 1.5rem;max-width:400px;border:2px solid #444}
        .global-mode-switch .mode-label{white-space:nowrap;font-size:1.1rem;color:#fff;font-weight:bold}
        .global-mode-switch .mode-btn{padding:.7rem 1.5rem;border-radius:8px;font-size:1rem;font-weight:bold;cursor:pointer;border:2px solid #666;transition:all .2s;background:#2d333b;color:#fff}
        .global-mode-switch .mode-btn:hover{background:#3d444d;border-color:#888}
        .global-mode-switch .mode-btn.active{background:linear-gradient(135deg,#00ffcc,#00d4aa);color:#000;border-color:#00ffcc;box-shadow:0 0 12px rgba(0,255,204,.5);font-weight:900}
        
        /* モード切替バー（最上段） - 明るく見やすく */
        .mode-switch-bar{display:flex;align-items:center;gap:1rem;padding:1rem 1.5rem;background:#1a1f26;border-radius:10px;margin-bottom:1.5rem;border:2px solid #444}
        .mode-switch-bar .mode-label{font-size:1.1rem;color:#fff;font-weight:bold}
        .mode-switch-bar .mode-btn{padding:.7rem 1.5rem;border-radius:8px;font-size:1rem;font-weight:bold;cursor:pointer;border:2px solid #666;transition:all .2s;background:#2d333b;color:#fff}
        .mode-switch-bar .mode-btn:hover{background:#3d444d;border-color:#888}
        .mode-switch-bar .mode-btn.active{background:linear-gradient(135deg,#00ffcc,#00d4aa);color:#000;border-color:#00ffcc;box-shadow:0 0 12px rgba(0,255,204,.5);font-weight:900}
        
        .family-map-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem;flex-wrap:wrap;gap:.5rem}
        .family-map-header h2{margin:0}
        .family-section{padding:1rem;background:var(--bg-tertiary);border-radius:8px;margin-bottom:1rem}
        .family-section.paternal{border-top:3px solid #4a90d9}
        .family-section.maternal{border-bottom:3px solid #d94a8c}
        .family-section.offspring{border-left:3px solid var(--accent-turquoise)}
        .section-label{font-weight:bold;font-size:.85rem;margin-bottom:.5rem}
        .generation{display:flex;flex-wrap:wrap;justify-content:center;gap:.5rem;margin:.5rem 0}
        .connector-row{text-align:center;font-size:.9rem}
        .bird-slot{background:var(--bg-card);border:1px solid var(--border-color);border-radius:6px;padding:.5rem;min-width:100px;max-width:140px;cursor:pointer;transition:all .2s;position:relative}
        .bird-slot:hover{border-color:var(--accent-turquoise)}
        .bird-slot.is-target{border-color:gold;box-shadow:0 0 8px rgba(255,215,0,.5)}
        .bird-slot.empty{border-style:dashed;opacity:.7}
        .slot-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:.25rem}
        .slot-label{font-size:.7rem}
        .btn-clear{background:none;border:none;color:#e74c3c;cursor:pointer;font-size:.8rem;padding:0}
        .slot-empty-content{text-align:center;padding:.5rem 0}
        .slot-empty-content select{font-size:.75rem;padding:.2rem}
        .empty-hint{display:block;font-size:.65rem;margin-top:.25rem}
        .slot-filled-content{text-align:center}
        .bird-sex{font-size:1.2rem;color:#fff}
        .bird-pheno{font-size:.8rem;font-weight:bold;color:#e8e8e8}
        .bird-details{font-size:.65rem}
        .bird-name{font-size:.7rem;color:var(--accent-turquoise);margin-top:.2rem}
        .slot-actions{display:flex;justify-content:center;gap:.25rem;margin-top:.3rem}
        .btn-mini{background:var(--bg-secondary);border:1px solid var(--border-color);border-radius:4px;padding:.15rem .3rem;font-size:.7rem;cursor:pointer;color:#ccc}
        .btn-mini:hover{background:var(--bg-tertiary)}
        .offspring-grid{display:flex;flex-wrap:wrap;gap:.5rem;justify-content:center}
        .family-map-footer{margin-top:1rem;text-align:center}
        .target-display{margin-bottom:.5rem}
        .target-display strong{color:gold}
        .result-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:.75rem}
        .locus-card{background:var(--bg-tertiary);border-radius:8px;padding:.75rem}
        .locus-card.confirmed{border-left:3px solid var(--success)}
        .locus-card.uncertain{border-left:3px solid var(--warning)}
        .locus-name{font-weight:bold;color:var(--accent-blue);font-size:.85rem}
        .candidate-item{display:flex;justify-content:space-between;font-size:.8rem;padding:.2rem 0;border-bottom:1px solid var(--border-color);color:#e0e0e0}
        .candidate-item:last-child{border-bottom:none}
        .candidate-geno{font-family:'JetBrains Mono',monospace;color:#fff}
        .candidate-prob{color:#aaa}
        .candidate-prob.high{color:var(--success);font-weight:bold}
        .candidate-item.low-prob{opacity:.6;font-size:.75rem}
        .test-item{background:var(--bg-tertiary);border-radius:6px;padding:.75rem;margin-bottom:.5rem;color:#e0e0e0}
        .test-locus{font-weight:bold;color:var(--accent-turquoise)}
        .modal{display:none;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,.8);z-index:1000;justify-content:center;align-items:center}
        .modal.active{display:flex}
        .modal input[type="date"]{color-scheme:dark}
        .modal-content{background:var(--bg-card);border-radius:12px;padding:1.5rem;max-width:500px;width:90%;max-height:80vh;overflow-y:auto;color:#e0e0e0}
        .modal-content.modal-large{max-width:900px}
        .modal-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:1rem}
        .modal-close{background:none;border:none;font-size:1.5rem;cursor:pointer;color:#aaa}
        .modal-content .form-group{margin-bottom:1rem}
        .modal-content .form-group label{display:block;margin-bottom:.3rem;color:#e0e0e0;font-size:.9rem}
        .modal-content .form-group select,.modal-content .form-group input{width:100%;padding:.6rem;background-color:#1a2535;border:1px solid #3a4555;border-radius:6px;color:#fff;font-size:1rem}
        .modal-content .form-group select:focus,.modal-content .form-group input:focus{border-color:var(--accent-turquoise);outline:none}
        .modal-content .btn-group{display:flex;gap:.5rem;margin-top:1.5rem}
        .modal-content .btn{padding:.6rem 1.2rem;border-radius:6px;cursor:pointer;font-size:.9rem}
        .modal-content .btn-primary{background:var(--accent-turquoise);color:#000;border:none}
        .modal-content .btn-outline{background:transparent;color:#aaa;border:1px solid #555}
        .saved-map-item{display:flex;justify-content:space-between;align-items:center;padding:.5rem;border-bottom:1px solid var(--border-color);color:#e0e0e0}
        
        /* 親型配合結果推論用 */
        .parent-block{margin-bottom:1.5rem;padding:1rem;background:rgba(255,255,255,.03);border-radius:8px}
        .parent-block h3{margin:0 0 .75rem 0;color:#fff}
        .input-mode-toggle{display:flex;flex-wrap:wrap;gap:.5rem 1.5rem;margin-bottom:1rem}
        .input-mode-toggle label{display:flex;align-items:center;gap:.4rem;color:#ccc;cursor:pointer;font-size:.9rem}
        .input-mode-toggle input[type="radio"]{accent-color:var(--accent-turquoise)}
        .input-panel{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:.75rem}
        .input-panel .form-group{margin:0}
        .input-panel .form-group label{display:block;font-size:.8rem;color:#aaa;margin-bottom:.25rem}
        .input-panel .form-group select{width:100%;padding:.5rem;background-color:#1a2535;border:1px solid #3a4555;border-radius:4px;color:#fff;font-size:.85rem}
        
        /* フッター */
        .footer-credits{margin-top:2rem;padding:1rem;text-align:center}
        .footer-credits summary{cursor:pointer;color:#888;font-size:.9rem}
        .footer-credits summary:hover{color:#4ecdc4}
        .credits-content{margin-top:1rem;padding:1rem;background:var(--bg-card);border-radius:8px;text-align:left}
        .credits-content p{margin:.3rem 0;color:#ccc;font-size:.85rem}
        
        /* 健康評価 */
        .health-recommendations ul{list-style:none;padding:0}
        .health-recommendations li{padding:.75rem;margin:.5rem 0;background:var(--bg-tertiary);border-radius:6px;border-left:3px solid #666}
        .health-recommendations li.urgency-critical{border-left-color:#ef4444}
        .health-recommendations li.urgency-high{border-left-color:#f59e0b}
        .health-recommendations li.urgency-moderate{border-left-color:#eab308}
        .health-recommendations strong{color:#fff}
        .rec-detail{display:block;font-size:.85rem;color:#a5b0bb;margin-top:.25rem}
        
        /* 個体管理 */
        .header-actions{display:flex;gap:.5rem;flex-wrap:wrap;margin:1rem 0}
        .db-stats{margin:1rem 0;padding:.75rem;background:var(--bg-tertiary);border-radius:6px}
        .search-bar{display:flex;gap:.5rem;flex-wrap:wrap;margin:1rem 0}
        .search-bar input,.search-bar select{flex:1 1 160px;width:auto;padding:.6rem;background-color:#1a2535;border:1px solid #3a4555;border-radius:4px;color:#fff}
        .modal-content .form-group select,.input-panel .form-group select,.search-bar select{padding-right:2.2rem;background-position:right .8rem center}
        .search-bar input[type="text"]{flex:2 1 220px}
        .bird-list{display:grid;gap:.6rem;grid-template-columns:repeat(auto-fill,minmax(min(100%,260px),1fr))}
        .bird-list .empty-state{grid-column:1/-1}
        .bird-list .bird-card{border:1px solid var(--border-default);cursor:default;min-height:0;gap:.35rem;align-items:stretch}
        .bird-list .bird-card:hover{transform:none}
        .bird-list .bird-card-header{display:flex;align-items:center;gap:.5rem;min-width:0}
        .bird-list .bird-name{overflow-wrap:anywhere;font-size:1rem}
        .bird-list .sex-badge{margin-left:auto;flex:none}
        .bird-list .bird-meta{display:flex;flex-wrap:wrap;gap:.2rem .8rem}
        .bird-list .bird-actions .btn{padding:.45rem .55rem}
        .bird-list .bird-actions{display:flex;flex-wrap:wrap;gap:.4rem;margin-top:auto;padding-top:.4rem;justify-content:flex-start}
        .dropdown{position:relative;display:inline-block}
        .dropdown-menu{display:none;position:absolute;background:var(--bg-card);border:1px solid var(--border-color);border-radius:4px;z-index:100}
        .dropdown:hover .dropdown-menu{display:block}
        .dropdown-menu button{display:block;width:100%;padding:.5rem 1rem;background:none;border:none;color:#fff;text-align:left;cursor:pointer}
        .dropdown-menu button:hover{background:var(--bg-tertiary)}
        .section-title{color:#4ecdc4;margin:1rem 0 .5rem;font-size:.9rem}
        .genotype-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:.5rem}
        
        /* 言語切り替え - 左上固定 */
        .lang-switch{position:absolute;top:1rem;left:1rem;display:flex;gap:1px;background:var(--bg-surface);border-radius:8px;padding:3px;border:1px solid var(--border-subtle);z-index:10}
        .lang-switch a{color:#a5b0bb;text-decoration:none;min-width:26px;text-align:center;padding:.35rem .3rem;border-radius:4px;font-size:.7rem}
        .lang-switch a:hover{color:#4ecdc4;background:rgba(78,205,196,.1)}
        .lang-switch a.active{color:#000;background:linear-gradient(135deg,#00e5ff,#00ffc8)}
        header{position:relative;padding-top:4.5rem}
        /* 狭い画面: 右上の Github・README に重ねず、折り返した分だけロゴを下げる */
        @media(max-width:480px){header{padding-top:6.5rem}.lang-switch{max-width:calc(100% - 5.5rem);flex-wrap:wrap}.lang-switch a{padding:.3rem .25rem;min-width:28px;text-align:center}}
        .guide-item:focus-visible{outline:3px solid #00e5ff;outline-offset:2px}
        .modal-content:focus{outline:none}
        
        /* カスタム確認ダイアログ */
        .custom-confirm-overlay{position:fixed;inset:0;background:rgba(0,0,0,.7);display:flex;justify-content:center;align-items:center;z-index:10000}
        .custom-confirm-modal{background:var(--bg-surface);border:1px solid var(--border-subtle);border-radius:12px;padding:1.5rem;max-width:90%;width:320px;max-height:90vh;overflow-y:auto;box-shadow:0 8px 32px rgba(0,0,0,.5)}
        .custom-confirm-message{color:var(--text-primary);margin-bottom:1.5rem;line-height:1.5;white-space:pre-line}
        .custom-confirm-buttons{display:flex;gap:.75rem;justify-content:flex-end}
        .custom-confirm-buttons button{padding:.6rem 1.2rem;border-radius:8px;font-size:.9rem;cursor:pointer;border:none;transition:all .2s}
        .btn-confirm-ok{background:linear-gradient(135deg,#00e5ff,#00ffc8);color:#000}
        .btn-confirm-ok:hover{transform:translateY(-2px);box-shadow:0 4px 12px rgba(0,229,255,.4)}
        .btn-confirm-cancel{background:var(--bg-elevated);color:var(--text-secondary);border:1px solid var(--border-subtle)}
        .btn-confirm-cancel:hover{background:var(--bg-surface)}
        .custom-prompt-input{width:100%;padding:.75rem;border-radius:8px;border:1px solid var(--border-subtle);background:var(--bg-elevated);color:var(--text-primary);font-size:1rem;margin-bottom:1rem}
        .custom-prompt-input:focus{outline:none;border-color:#00e5ff}
        .custom-select-modal{width:360px;display:flex;flex-direction:column;max-height:calc(100dvh - 2rem)}
        .custom-select-options{flex:0 1 auto;min-height:4rem;max-height:60vh;overflow-y:auto;margin-bottom:1rem}
        .custom-select-option{display:block;width:100%;text-align:left;font:inherit;background:none;border:1px solid var(--border-subtle);margin-bottom:.25rem;overflow-wrap:anywhere;padding:.75rem 1rem;border-radius:8px;cursor:pointer;transition:all .2s;color:var(--text-primary)}
        .custom-confirm-message{overflow-wrap:anywhere}
        .custom-select-option:focus-visible,.custom-confirm-buttons button:focus-visible{outline:3px solid #00e5ff;outline-offset:2px}
        .pedigree-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:.4rem;margin-bottom:.4rem}
        .custom-select-option:hover{background:rgba(0,229,255,.15);color:#00e5ff}
        .version-tag{position:absolute;top:1rem;right:1rem;font-size:.75rem;color:#a5b0bb;font-family:'JetBrains Mono',monospace}
    </style>
    <script>
    /**
     * 確認・入力・選択の窓の共通部分（ブラウザの confirm() / prompt() の置き換え）。
     * 文は文字として入れる（個体の名前などの記号を HTML として読まない）。Esc・外側のクリックで取り消し、閉じたら元の場所へフォーカスを戻す
     * @param setup 窓の中身を組み立てて、最初にフォーカスを当てる要素を返す
     */
    function openDialog(message, cls, bodyHtml, buttonsHtml, cancelled, setup) {
        return new Promise((resolve) => {
            document.querySelectorAll('.custom-confirm-overlay').forEach(o => o.dismiss?.());
            const opener = document.activeElement, openerKey = typeof focusKey === 'function' ? focusKey(opener) : null;
            const overlay = document.createElement('div');
            overlay.className = 'custom-confirm-overlay';
            overlay.innerHTML = `<div class="custom-confirm-modal ${cls}" role="dialog" aria-modal="true">
                <div class="custom-confirm-message"></div>${bodyHtml}
                <div class="custom-confirm-buttons"><button type="button" class="btn-confirm-cancel">${T.cancel}</button>${buttonsHtml}</div>
            </div>`;
            const text = overlay.querySelector('.custom-confirm-message');
            text.textContent = message;
            overlay.firstElementChild.setAttribute('aria-label', message);
            const finish = (result) => {
                document.removeEventListener('keydown', onEscape);
                overlay.remove();
                if (opener && opener.isConnected) opener.focus({ preventScroll: true });
                resolve(result);
                // 答えのあとに一覧や家系図が描き直されて、元のボタンが無くなったとき
                setTimeout(() => { if (document.activeElement === document.body && typeof restoreFocus === 'function') restoreFocus(opener, openerKey); }, 0);
            };
            const onEscape = (e) => { if (e.key === 'Escape' && !e.isComposing) finish(cancelled); };
            overlay.dismiss = () => finish(cancelled);
            overlay.querySelector('.btn-confirm-cancel').addEventListener('click', () => finish(cancelled));
            overlay.addEventListener('click', (e) => { if (e.target === overlay) finish(cancelled); });
            // 開くボタンのダブルクリックの2回目が、窓の「OK」に当たって確認を飛ばさないように
            const openedAt = performance.now();
            overlay.addEventListener('click', (e) => { if (e.detail > 1 && performance.now() - openedAt < 600) { e.stopPropagation(); e.preventDefault(); } }, true);
            document.addEventListener('keydown', onEscape);
            document.body.appendChild(overlay);
            setup(overlay, finish).focus();
        });
    }

    const DIALOG_OK = () => `<button type="button" class="btn-confirm-ok">${T.ok}</button>`;

    /** はい・いいえを聞く。結果は true / false */
    function customConfirm(message) {
        return openDialog(message, '', '', DIALOG_OK(), false, (overlay, finish) => {
            const ok = overlay.querySelector('.btn-confirm-ok');
            ok.addEventListener('click', () => finish(true));
            return ok;
        });
    }

    /** 1行の文字を聞く。結果は入力した文字か、取り消しなら null */
    function customPrompt(message, defaultValue = '') {
        return openDialog(message, 'custom-prompt-modal', '<input type="text" class="custom-prompt-input">', DIALOG_OK(), null, (overlay, finish) => {
            const input = overlay.querySelector('.custom-prompt-input');
            input.value = defaultValue;
            input.setAttribute('aria-label', message);
            overlay.querySelector('.btn-confirm-ok').addEventListener('click', () => finish(input.value));
            // 日本語などの変換を確定する Enter では閉じない
            input.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.isComposing) { e.preventDefault(); finish(input.value); } });
            input.select();
            return input;
        });
    }

    /** 一覧から1つ選ぶ。結果は番号（0 から）か、取り消しなら null。多ければ絞り込みの欄を出す。removable なら、各行の 🗑 で { remove: 番号 } */
    function customSelect(message, options, removable = false) {
        const many = options.length > 12;
        return openDialog(message, 'custom-select-modal', (many ? '<input type="search" class="custom-prompt-input">' : '') + '<div class="custom-select-options"></div>', '', null, (overlay, finish) => {
            const list = overlay.querySelector('.custom-select-options');
            options.forEach((opt, i) => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'custom-select-option';
                button.textContent = `${i + 1}. ${opt.label || opt}`;
                button.addEventListener('click', () => finish(i));
                const row = document.createElement('div');
                row.className = 'custom-select-row';
                row.appendChild(button);
                if (removable) {
                    const del = document.createElement('button');
                    del.type = 'button'; del.className = 'btn btn-small btn-outline'; del.textContent = '🗑';
                    del.title = T.delete; del.setAttribute('aria-label', `${T.delete}: ${opt.label || opt}`);
                    del.addEventListener('click', () => finish({ remove: i }));
                    row.appendChild(del);
                }
                list.appendChild(row);
            });
            const search = overlay.querySelector('input[type="search"]');
            if (search) {
                search.placeholder = T.search_placeholder; search.setAttribute('aria-label', T.search_placeholder);
                search.addEventListener('input', () => {
                    const q = search.value.trim().toLowerCase();
                    [...list.children].forEach((row, i) => { row.hidden = !!q && !String(options[i].label || options[i]).toLowerCase().includes(q); });
                });
                return search;
            }
            return list.querySelector('button') || overlay.querySelector('.btn-confirm-cancel');
        });
    }
    </script>
    <script>
    // v6.8修正: T辞書を先に定義（customConfirm等で使用）
    const LANG = '<?= $lang ?>';
    const T = <?= json_encode(getLangDict()) ?>;
    // v7.0: guardian.js等からwindow.Tでアクセス可能にする
    window.T = T;

    // XSS対策: HTMLエスケープ関数
    function escapeHtml(str) {
        if (str == null) return '';
        return String(str).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]);
    }

    // SSOT: genetics.php から注入
    const COLOR_LABELS = <?= json_encode(AgapornisLoci::labels($lang === 'ja')) ?>;
    const APP_VERSION = <?= json_encode(APP_VERSION) ?>;
    const COLOR_MASTER = <?= json_encode(AgapornisLoci::COLOR_DEFINITIONS) ?>;
    // 記号の見方（家系推定の結果に出す）
    const NOTATION_HTML = <?= json_encode(renderNotation($lang), JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?>;
    // 個体の表（CSV）の見出しと性別の言葉。全言語のものを読めるように、辞書から作る
    const CSV_WORDS = <?php
        $csvWords = ['columns' => [], 'sexes' => []];
        foreach ($translations as $dict) {
            foreach (['name' => 'name', 'code' => 'code', 'sex' => 'sex', 'birth_date' => 'birthDate', 'lineage' => 'lineage', 'reg_color' => 'colour', 'notes' => 'notes'] as $key => $field) $csvWords['columns'][$dict[$key]] = $field;
            foreach (['male', 'female'] as $key) $csvWords['sexes'][$dict[$key]] = $key;
        }
        echo json_encode($csvWords);
    ?>;
    const LABEL_TO_KEY = <?= json_encode(AgapornisLoci::labelToKey($lang === 'ja')) ?>;
const COLOR_GROUPED = <?= json_encode(AgapornisLoci::groupedKeys()) ?>;
const CATEGORY_LABELS = <?= json_encode(AgapornisLoci::categoryLabels($lang === 'ja')) ?>;
const LOCI_MASTER = <?= json_encode(AgapornisLoci::LOCI) ?>;
    // v7.3.11: SSOT - 色キー部品翻訳（genetics.phpから注入）
    const COLOR_PART_LABELS = <?= json_encode(AgapornisLoci::COLOR_PART_LABELS) ?>;

    /**
     * 任意のカラーキーをローカライズされたラベルに変換
     * COLOR_LABELSに存在しないキーも動的に変換する
     * v7.3.12: SSOT - COLOR_MASTER優先、キャッシュ対策強化
     */
    function keyToLabel(key) {
        if (!key) return '';
        // v7.3.14: 6言語対応 - COLOR_MASTERはja/enのみなので、非日本語はenをフォールバック
        const langKey = (LANG === 'ja') ? 'ja' : 'en';

        // 1. COLOR_MASTERに存在すれば正しい言語で取得（最も信頼性が高い）
        if (typeof COLOR_MASTER !== 'undefined' && COLOR_MASTER[key]) {
            return COLOR_MASTER[key][langKey] || COLOR_MASTER[key].en || COLOR_MASTER[key].ja || key;
        }

        // 2. COLOR_LABELSに存在すればそれを返す（キャッシュ対策: 言語が一致するか確認）
        if (typeof COLOR_LABELS !== 'undefined' && COLOR_LABELS[key]) {
            return COLOR_LABELS[key];
        }

        // 3. キーを分解してパーツごとに変換（SSOT: COLOR_PART_LABELSを使用）
        if (typeof COLOR_PART_LABELS === 'undefined') {
            return key; // フォールバック
        }
        const parts = key.split('_');
        const result = parts.map(part => {
            const p = part.toLowerCase();
            if (COLOR_PART_LABELS[p]) return COLOR_PART_LABELS[p][langKey] || COLOR_PART_LABELS[p].en || p;
            return part.charAt(0).toUpperCase() + part.slice(1);
        });

        return (LANG === 'ja') ? result.join('') : result.join(' ');
    }
const GENOTYPE_OPTIONS = <?= json_encode(AgapornisLoci::GENOTYPE_OPTIONS) ?>;
const UI_GENOTYPE_LOCI = <?= json_encode(AgapornisLoci::UI_GENOTYPE_LOCI) ?>;
// v7.0: 連鎖遺伝用定数
const LINKAGE_GROUPS = <?= json_encode(AgapornisLoci::LINKAGE_GROUPS) ?>;
const RECOMBINATION_RATES = <?= json_encode(AgapornisLoci::RECOMBINATION_RATES) ?>;
// 血統書用の遺伝情報（座位順・野生型・学術表記・確信度表）。pedigree.js は判定せずこれを引く（SSOT）
const PEDIGREE_DATA = <?= json_encode(GenotypeEstimator::pedigreeData()) ?>;
// 遺伝の事実の表（座位ごとの遺伝子型・色ごとの遺伝子型・繁殖計画の目標など）。JS は genodata.js 経由でこれを引く（SSOT）
const GENOTYPE_DATA = <?= json_encode(AgapornisLoci::genotypeData()) ?>;
const INDEPENDENT_LOCI = <?= json_encode(AgapornisLoci::INDEPENDENT_LOCI) ?>;
</script>
</head>

<body>

    <div class="bg-grid"></div>
    <div class="bg-glow bg-glow-1"></div>
    <div class="bg-glow bg-glow-2"></div>
    <div id="app-container">
        <header>
<div class="lang-switch">
    <?php foreach (array_keys($translations) as $code): ?>
    <a href="?<?= htmlspecialchars(http_build_query(['lang' => $code] + $_GET)) ?>" class="<?= $lang === $code ? 'active' : '' ?>"><?= strtoupper($code) ?></a>
    <?php endforeach; ?>
</div>
                        <span class="version-tag"><a href="https://github.com/kanarazu-project/Peach-faced-Lovebird-Breeding-support-tools-Geno-Forge" target="_blank" style="display:inline-block;padding:.3rem 0;min-height:24px;color:#4fc3f7;font-size:.75rem;text-decoration:none;">Github</a><br><a href="readme.php?lang=<?= $lang ?>" target="_blank" style="display:inline-block;padding:.3rem 0;min-height:24px;color:#a5b0bb;font-size:.7rem;text-decoration:none;">README</a></span>
            <h1 class="logo">🦜 GENE-FORGE</h1>
<p class="app-subtitle"><?= t('subtitle') ?></p>
<span class="version-badge">v<?= APP_VERSION ?> | ALBS / AOC</span>
        </header>
        <!-- アプリ全体のモード切替（アカウント相当） -->
        <noscript><div class="warning-box" role="alert">⚠️ <?= htmlspecialchars(t('no_javascript')) ?></div></noscript>
        <div id="scriptMissing" class="warning-box" role="alert" hidden>⚠️ <?= htmlspecialchars(t('script_missing')) ?> <button type="button" class="btn btn-small btn-outline" onclick="location.reload()">↻</button></div>
        <div id="storageBlocked" class="warning-box" role="alert" hidden>⚠️ <?= htmlspecialchars(t('storage_blocked')) ?></div>
        <div id="globalModeSwitch" class="global-mode-switch">
            <span class="mode-label"><?= t('mode') ?>:</span>
            <button id="modeBtnDemo" class="mode-btn" onclick="BirdDB.setMode('demo')">🎮 <?= t('demo_mode') ?></button>
            <button id="modeBtnUser" class="mode-btn active" onclick="BirdDB.setMode('user')">👤 <?= t('user_mode') ?></button>
        </div>
        
        <div class="card guide-card">
            <div class="guide-grid">
                <div class="guide-item clickable" data-tab="birddb" role="button" tabindex="0" onclick="showTab('birddb')"><strong>📁 <?= t('tab0') ?></strong><p><?= t('tab0_func') ?></p></div>
                <div class="guide-item clickable" data-tab="health" role="button" tabindex="0" onclick="showTab('health')"><strong>🛡️ <?= t('tab6') ?></strong><p><?= t('tab6_func') ?></p></div>
                <div class="guide-item clickable" data-tab="planner" role="button" tabindex="0" onclick="showTab('planner')"><strong>🎯 <?= t('tab5') ?></strong><p><?= t('tab5_func') ?></p></div>
                <div class="guide-item clickable" data-tab="pathfinder" role="button" tabindex="0" onclick="showTab('pathfinder')"><strong>🧭 <?= t('tab1') ?></strong><p><?= t('tab1_func') ?></p></div>
                <div class="guide-item clickable" data-tab="feasibility" role="button" tabindex="0" onclick="showTab('feasibility')"><strong>🧬 <?= t('tab2') ?></strong><p><?= t('tab2_func') ?></p></div>
                <div class="guide-item clickable" data-tab="estimator" role="button" tabindex="0" onclick="showTab('estimator')"><strong>🔬 <?= t('tab3') ?></strong><p><?= t('tab3_func') ?></p></div>
                <div class="guide-item clickable" data-tab="family" role="button" tabindex="0" onclick="showTab('family')"><strong>👨‍👩‍👧‍👦 <?= t('tab7') ?></strong><p><?= t('tab7_func') ?></p></div>
            </div>
        </div>
        <main>
            <section id="family" class="tab-content<?= $activeTab === 'family' ? ' active' : '' ?>">
                <div class="card"><div id="familyMapContainer"></div></div>
                <div id="family-result">
                <?php if ($familyResult && !isset($familyResult['error'])): ?>
                <div class="output-panel" style="margin-top:1rem;">
                    <div class="output-header"><span class="output-title">🧬 <?= t('result_title') ?></span></div>
                    <?php $conf = $familyResult['confidence'] ?? []; ?>
                    <?php if (!empty($conf['inconsistentLoci'])): ?>
                    <div class="warning-box" style="margin:.5rem 0;padding:.75rem;background:rgba(244,67,54,0.15);border-left:4px solid #f44336;border-radius:4px;">⛔ <?= htmlspecialchars(t('fam_inconsistent')) ?>: <?= htmlspecialchars(implode(', ', array_map(fn($l) => AgapornisLoci::LOCI[$l]['name'][$lang === 'ja' ? 'ja' : 'en'] ?? $l, $conf['inconsistentLoci']))) ?></div>
                    <?php else: ?>
                    <div id="family-confidence" style="display:flex;justify-content:center;gap:2rem;flex-wrap:wrap;text-align:center;padding:1rem;">
                        <div><div><?= htmlspecialchars(t('fam_mean_locus_conf')) ?></div><div style="font-size:2rem;font-family:Orbitron;color:var(--accent-turquoise);"><?= $conf['meanLocus'] ?? '–' ?>%</div></div>
                        <div><div><?= htmlspecialchars(t('fam_all_loci_conf')) ?></div><div style="font-size:2rem;font-family:Orbitron;color:var(--accent-turquoise);"><?= !isset($conf['allLoci']) ? '–' : ($conf['allLoci'] < 0.1 ? '< 0.1' : (empty($conf['allLociExact']) ? '≈ ' : '') . $conf['allLoci']) ?>%</div>
                        <?php if (empty($conf['allLociExact'])): ?><div style="font-size:.75rem;color:var(--text-muted);"><?= htmlspecialchars(t('fam_all_loci_approx')) ?></div><?php endif; ?></div>
                    </div>
                    <div style="font-size:.8rem;color:var(--text-muted);text-align:center;margin-bottom:.5rem;"><?= htmlspecialchars(t('fam_conf_note')) ?><br><?= htmlspecialchars(t('fam_assumptions')) ?></div>
                    <?php endif; ?>
                    <?php foreach (($familyResult['inputIssues'] ?? []) as $issue): ?>
                    <div class="warning-box" style="margin:.25rem 0;padding:.5rem;font-size:.85rem;">⚠️ <?= htmlspecialchars(strtr(t('fam_input_issue'), ['{value}' => ($issue['position'] ?? '') . ' / ' . ($issue['locus'] ?? '') . ' = ' . ($issue['value'] ?? '')])) ?></div>
                    <?php endforeach; ?>
                    <div class="result-grid">
                        <?php foreach ($familyResult['loci'] as $locus): ?>
                        <div class="locus-card <?= $locus['isConfirmed']?'confirmed':'uncertain' ?>">
                            <div class="locus-name"><?= htmlspecialchars($locus['locusName']) ?></div>
                        <?php foreach ($locus['candidates'] as $c): ?>
                            <div class="candidate-item <?= $c['probability']<5?'low-prob':'' ?>">
                                <span class="candidate-geno"><?= htmlspecialchars($c['genotype']) ?></span>
                                <span class="candidate-prob <?= $c['probability']>=90?'high':'' ?>"><?= $c['probability'] ?>%<?= !empty($c['expectedRatio']) ? ' ('.$c['expectedRatio'].')' : '' ?></span>
                            </div>
                            <?php endforeach; ?>
                            <?php if (!empty($locus['inconsistent'])): ?><div style="font-size:.75rem;color:#ff8a80;">⛔ <?= htmlspecialchars(t('fam_inconsistent')) ?></div><?php endif; ?>
                            <?php if (!empty($locus['nonPenetrancePossible'])): ?><div class="fam-non-penetrance" style="font-size:.7rem;color:var(--text-muted);">ℹ️ <?= htmlspecialchars(t('fam_non_penetrance')) ?></div><?php endif; ?>
                            <?php if (!empty($locus['priorSensitive'])): ?><div style="font-size:.7rem;color:var(--text-muted);"><?= htmlspecialchars(t('fam_prior_sensitive')) ?></div><?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if (!empty($familyResult['testBreedings'])): ?>
                    <h4 style="margin-top:1.5rem;color:#fff;">🧪 <?= t('test_breeding_proposal') ?></h4>
                    <?php foreach ($familyResult['testBreedings'] as $tb): ?>
                    <?php
                        // 文言は辞書の項目名と差し込む値で返る。座位は LOCI の名前で表示する（calcMessage と同じ: 日本語の画面は日本語、ほかは英語）
                        $tbLocusName = fn($l) => AgapornisLoci::LOCI[$l]['name'][$lang === 'ja' ? 'ja' : 'en'] ?? $l;
                        $tbParams = $tb['params'] ?? [];
                        $tbVars = [];
                        foreach ($tbParams as $pk => $pv) $tbVars['{' . $pk . '}'] = $pk === 'locus' ? $tbLocusName((string)$pv) : (string)$pv;
                        $tbVars['{n}'] = (string)($tb['minOffspring'] ?? '');
                    ?>
                    <div class="test-item">
                        <div class="test-locus"><?= htmlspecialchars(implode(' / ', array_map(fn($l) => $tbLocusName((string)$l), $tb['loci'] ?? [$tb['locus']]))) ?></div>
                        <div style="margin:.5rem 0;">
                            <strong style="color:#4ecdc4;"><?= t('recommendation') ?>:</strong>
                            <span style="color:#ddd;"><?= htmlspecialchars(strtr(t($tb['recommendationKey'] ?? ''), $tbVars)) ?></span>
                        </div>
                        <div style="margin-top:.75rem;padding:.5rem;background:rgba(0,0,0,.2);border-radius:4px;">
                            <div style="font-size:.85rem;color:#aaa;margin-bottom:.3rem;"><?= t('determination_by_offspring') ?>:</div>
                            <div style="font-size:.85rem;color:#ddd;padding:.2rem 0;"><?= htmlspecialchars(strtr(t($tb['expectedResultKey'] ?? ''), $tbVars)) ?></div>
                            <?php if (!empty($tb['minOffspring'])): ?>
                            <div style="font-size:.8rem;color:#a5b0bb;margin-top:.3rem;">
                                (<?= htmlspecialchars(strtr(t('tb_min_offspring'), $tbVars)) ?>)
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <?php elseif ($familyResult && isset($familyResult['error'])): ?>
                <div class="output-panel"><div class="warning-box"><?= htmlspecialchars($familyResult['error']) ?></div></div>
                <?php endif; ?>
                </div>
            </section>

            <!-- Tab 0: 個体DB (v5.15.1完全復元) -->
            <section id="birddb" class="tab-content<?= $activeTab === 'birddb' ? ' active' : '' ?>">
                <div class="card">
                    <div class="card-header">
                        <div class="card-icon">🗂️</div>
                        <div>
                            <h2 class="card-title"><?= t('bird_management') ?></h2>
                            <p class="card-subtitle"><?= t('bird_management_desc') ?></p>
                            <p class="card-subtitle" id="dataWhere">💾 <?= htmlspecialchars(t('data_where')) ?></p>
                        </div>
                    </div>
                    <div class="header-actions">
                        <button type="button" class="btn btn-small btn-primary" onclick="openBirdForm()">➕ <?= t('add_bird') ?></button>
                        <button type="button" id="demoReset" class="btn btn-small btn-outline" onclick="resetDemo()" hidden>↺ <?= htmlspecialchars(t('demo_reset')) ?></button>
                    </div>
                    <div class="import-export-section">
                        <div class="import-export-group">
                            <span class="group-label">📤 <?= t('export') ?></span>
                            <div class="btn-row">
                                <button type="button" class="btn btn-small btn-outline" onclick="exportBirdDB()">📁 JSON</button>
                                <button type="button" class="btn btn-small btn-outline" onclick="exportBirdsCSV()">📊 CSV</button>
                            </div>
                        </div>
                        <div class="import-export-group">
                            <span class="group-label">📥 <?= t('import') ?></span>
                            <div class="btn-row">
                                <button type="button" class="btn btn-small btn-outline" onclick="document.getElementById('importFile').click()">📂 <?= t('load') ?></button>
                                <input type="file" id="importFile" accept=".json,.csv" style="display:none" onchange="importBirdDB(this)">
                            </div>
                            <div class="template-download">
                                <span class="template-label"><?= t('template') ?? 'Template' ?>:</span>
                                <button type="button" class="btn btn-tiny btn-ghost" onclick="downloadImportTemplate('json')">JSON</button>
                                <button type="button" class="btn btn-tiny btn-ghost" onclick="downloadImportTemplate('csv')">CSV</button>
                            </div>
                        </div>
                    </div>
                    <div class="db-stats" id="dbStats"></div>
                    <div class="search-bar">
                        <input type="text" id="birdSearch" aria-label="<?= t('search_placeholder') ?>" placeholder="<?= t('search_placeholder') ?>" oninput="filterBirds()">
                        <select id="birdFilterSex" aria-label="<?= t('sex') ?>" onchange="filterBirds()">
                            <option value=""><?= t('all_sex') ?></option>
                            <option value="male">♂ <?= t('male') ?></option>
                            <option value="female">♀ <?= t('female') ?></option>
                        </select>
                        <select id="birdFilterLineage" aria-label="<?= t('lineage') ?>" onchange="filterBirds()">
                            <option value=""><?= t('all_lineage') ?></option>
                        </select>
                    </div>
                    <div class="bird-list" id="birdList"></div>
                </div>

                <!-- 個体モーダル -->
                <div id="birdModal" class="modal">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h3 id="birdModalTitle"><?= t('add_bird') ?></h3>
                            <button type="button" class="modal-close" onclick="requestCloseBirdForm()" aria-label="<?= t('close') ?>">×</button>
                        </div>
                        <form id="birdForm" onsubmit="saveBird(event)">
                            <div class="form-grid">
                                <div class="form-group">
                                    <label class="form-label"><?= t('name') ?> *</label>
                                    <input type="text" id="birdName" maxlength="80" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label"><?= t('code') ?></label>
                                    <input type="text" id="birdCode" maxlength="60" placeholder="<?= t('auto_generate') ?>">
                                </div>
                                <div class="form-group">
                                    <label class="form-label"><?= t('sex') ?> *</label>
                                    <select id="birdSex" required onchange="updateGenotypeOptions()">
                                        <option value="male">♂ <?= t('male') ?></option>
                                        <option value="female">♀ <?= t('female') ?></option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label class="form-label"><?= t('birth_date') ?></label>
                                    <input type="date" id="birdBirthDate">
                                </div>
                                <div class="form-group">
                                    <label class="form-label"><?= t('lineage') ?></label>
                                    <input type="text" id="birdLineage" maxlength="80" list="lineageList">
                                    <datalist id="lineageList"></datalist>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">🛡️ <?= t('inbreeding_gen') ?></label>
                                    <input type="number" id="birdInbreedingGen" min="0" max="10" value="0" aria-describedby="inbreedingGenHint">
                                    <p id="inbreedingGenHint" style="font-size:.8rem;color:var(--text-muted);margin:.25rem 0 0;"><?= htmlspecialchars(t('inbreeding_gen_hint')) ?></p>
                                </div>
                            </div>
                            
                            <h4 class="section-title">👁️ <?= t('observed_info') ?></h4>
                            <!-- 羽色の選択肢は app.js の fillColourField が入れる。眼の色・ダーク因子は、羽色と下の遺伝子型から決まる -->
                            <div class="form-group">
                                <label class="form-label" for="birdColor"><?= t('reg_color') ?> *</label>
                                <p id="birdColorHint" style="font-size:.8rem;color:var(--text-muted);margin:0 0 .35rem;">* <?= htmlspecialchars(t('reg_color_needed')) ?></p>
                                <select id="birdColor" aria-describedby="birdColorHint" onchange="refreshPhaseFields()"><option value=""><?= t('reg_color_from_genotype') ?></option></select>
                            </div>
                            
                            <h4 class="section-title"><?= t('parent_info') ?></h4>
                            <div class="form-grid">
                                <div class="form-group">
                                    <label class="form-label"><?= t('sire') ?></label>
                                    <select id="birdSire"><option value=""><?= t('unknown_or_external') ?></option></select>
                                </div>
                                <div class="form-group">
                                    <label class="form-label"><?= t('dam') ?></label>
                                    <select id="birdDam"><option value=""><?= t('unknown_or_external') ?></option></select>
                                </div>
                            </div>

                            <!-- v7.3.13: ユーザーモード用拡張血統編集 -->
                            <details id="extendedPedigreeSection" class="pedigree-extended" style="margin-top:1rem;">
                                <summary style="cursor:pointer;color:var(--accent-turquoise);">
                                    📋 <?= t('ext_pedigree') ?>
                                </summary>
                                <div style="margin-top:0.5rem;padding:0.5rem;background:rgba(0,0,0,0.2);border-radius:6px;">
                                    <p style="font-size:0.8rem;color:#aaa;margin-bottom:0.5rem;">
                                        <?= t('ext_pedigree_hint') ?>
                                    </p>

                                    <datalist id="ancestorMales"></datalist><datalist id="ancestorFemales"></datalist>
                                    <!-- 祖父母 -->
                                    <h5 style="font-size:0.85rem;color:#ccc;margin:0.8rem 0 0.4rem;"><?= t('grandparents') ?></h5>
                                    <div class="pedigree-grid">
                                        <div class="form-group" style="margin-bottom:0.3rem;">
                                            <label class="form-label" style="font-size:0.75rem;"><?= t('paternal_gf') ?></label>
                                            <input type="text" id="pedigree_sire_sire" list="ancestorMales" placeholder="<?= t('code') ?>" style="padding:0.4rem;font-size:0.8rem;">
                                        </div>
                                        <div class="form-group" style="margin-bottom:0.3rem;">
                                            <label class="form-label" style="font-size:0.75rem;"><?= t('paternal_gm') ?></label>
                                            <input type="text" id="pedigree_sire_dam" list="ancestorFemales" placeholder="<?= t('code') ?>" style="padding:0.4rem;font-size:0.8rem;">
                                        </div>
                                        <div class="form-group" style="margin-bottom:0.3rem;">
                                            <label class="form-label" style="font-size:0.75rem;"><?= t('maternal_gf') ?></label>
                                            <input type="text" id="pedigree_dam_sire" list="ancestorMales" placeholder="<?= t('code') ?>" style="padding:0.4rem;font-size:0.8rem;">
                                        </div>
                                        <div class="form-group" style="margin-bottom:0.3rem;">
                                            <label class="form-label" style="font-size:0.75rem;"><?= t('maternal_gm') ?></label>
                                            <input type="text" id="pedigree_dam_dam" list="ancestorFemales" placeholder="<?= t('code') ?>" style="padding:0.4rem;font-size:0.8rem;">
                                        </div>
                                    </div>

                                    <!-- 曾祖父母 -->
                                    <h5 style="font-size:0.85rem;color:#ccc;margin:0.8rem 0 0.4rem;"><?= t('great_grandparents') ?></h5>
                                    <div class="pedigree-grid">
                                        <div class="form-group" style="margin-bottom:0.3rem;">
                                            <label class="form-label" style="font-size:0.7rem;"><?= t('gf_father') ?> (<?= t('sire') ?>)</label>
                                            <input type="text" id="pedigree_sire_sire_sire" list="ancestorMales" placeholder="<?= t('code') ?>" style="padding:0.4rem;font-size:0.8rem;">
                                        </div>
                                        <div class="form-group" style="margin-bottom:0.3rem;">
                                            <label class="form-label" style="font-size:0.7rem;"><?= t('gf_mother') ?> (<?= t('sire') ?>)</label>
                                            <input type="text" id="pedigree_sire_sire_dam" list="ancestorFemales" placeholder="<?= t('code') ?>" style="padding:0.4rem;font-size:0.8rem;">
                                        </div>
                                        <div class="form-group" style="margin-bottom:0.3rem;">
                                            <label class="form-label" style="font-size:0.7rem;"><?= t('gm_father') ?> (<?= t('sire') ?>)</label>
                                            <input type="text" id="pedigree_sire_dam_sire" list="ancestorMales" placeholder="<?= t('code') ?>" style="padding:0.4rem;font-size:0.8rem;">
                                        </div>
                                        <div class="form-group" style="margin-bottom:0.3rem;">
                                            <label class="form-label" style="font-size:0.7rem;"><?= t('gm_mother') ?> (<?= t('sire') ?>)</label>
                                            <input type="text" id="pedigree_sire_dam_dam" list="ancestorFemales" placeholder="<?= t('code') ?>" style="padding:0.4rem;font-size:0.8rem;">
                                        </div>
                                    </div>
                                    <div class="pedigree-grid">
                                        <div class="form-group" style="margin-bottom:0.3rem;">
                                            <label class="form-label" style="font-size:0.7rem;"><?= t('gf_father') ?> (<?= t('dam') ?>)</label>
                                            <input type="text" id="pedigree_dam_sire_sire" list="ancestorMales" placeholder="<?= t('code') ?>" style="padding:0.4rem;font-size:0.8rem;">
                                        </div>
                                        <div class="form-group" style="margin-bottom:0.3rem;">
                                            <label class="form-label" style="font-size:0.7rem;"><?= t('gf_mother') ?> (<?= t('dam') ?>)</label>
                                            <input type="text" id="pedigree_dam_sire_dam" list="ancestorFemales" placeholder="<?= t('code') ?>" style="padding:0.4rem;font-size:0.8rem;">
                                        </div>
                                        <div class="form-group" style="margin-bottom:0.3rem;">
                                            <label class="form-label" style="font-size:0.7rem;"><?= t('gm_father') ?> (<?= t('dam') ?>)</label>
                                            <input type="text" id="pedigree_dam_dam_sire" list="ancestorMales" placeholder="<?= t('code') ?>" style="padding:0.4rem;font-size:0.8rem;">
                                        </div>
                                        <div class="form-group" style="margin-bottom:0.3rem;">
                                            <label class="form-label" style="font-size:0.7rem;"><?= t('gm_mother') ?> (<?= t('dam') ?>)</label>
                                            <input type="text" id="pedigree_dam_dam_dam" list="ancestorFemales" placeholder="<?= t('code') ?>" style="padding:0.4rem;font-size:0.8rem;">
                                        </div>
                                    </div>
                                </div>
                            </details>
                            <h4 class="section-title"><?= t('genotype_info') ?></h4>
                            <div class="form-grid genotype-grid" id="genotypeFields"></div>
                            <!-- 相（連鎖する組でヘテロが2座位以上のときだけ app.js の refreshPhaseFields が欄を出す） -->
                            <div id="phaseFields" class="form-grid"></div>
                            <div class="form-group">
                                <label class="form-label"><?= t('notes') ?></label>
                                <textarea id="birdNotes" rows="2"></textarea>
                            </div>
                            <div class="btn-group">
                                <button type="submit" class="btn btn-primary"><?= t('save') ?></button>
                                <button type="button" class="btn btn-outline" onclick="requestCloseBirdForm()"><?= t('cancel') ?></button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- 血統書モーダル -->
                <div id="pedigreeModal" class="modal">
                    <div class="modal-content modal-large">
                        <div class="modal-header">
                            <h3><?= t('pedigree_preview') ?></h3>
                            <button type="button" class="modal-close" onclick="closePedigreeModal()" aria-label="<?= t('close') ?>">×</button>
                        </div>
                        <div class="pedigree-options">
                            <label><input type="radio" name="pedigreeGen" value="3" checked> 3<?= $lang === 'ja' ? '' : ' ' ?><?= t('generation') ?></label>
                            <label><input type="radio" name="pedigreeGen" value="5"> 5<?= $lang === 'ja' ? '' : ' ' ?><?= t('generation') ?></label>
                        </div>
                        <div id="pedigreePreview"></div>
                        <div class="btn-group">
                            <button type="button" class="btn btn-primary" onclick="printPedigree()">🖨️ <?= t('print') ?></button>
                            <button type="button" class="btn btn-secondary" onclick="downloadPedigreeHTML()">📄 HTML</button>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Tab: 健康評価 (v5.15.1完全復元) -->
            <section id="health" class="tab-content">
                <div class="card">
                    <div class="card-header">
                        <div class="card-icon">🛡️</div>
                        <div>
                            <h2 class="card-title"><?= t('tab6') ?></h2>
                            <p class="card-subtitle"><?= t('health_guardian_desc') ?></p>
                        </div>
                    </div>
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label"><?= t('sire') ?> (DB)</label>
                            <select id="healthSire"><option value=""><?= t('select_placeholder') ?></option></select>
                        </div>
                        <div class="form-group">
                            <label class="form-label"><?= t('dam') ?> (DB)</label>
                            <select id="healthDam"><option value=""><?= t('select_placeholder') ?></option></select>
                        </div>
                    </div>
                    <button type="button" class="btn btn-primary" onclick="checkPairingHealth()"><?= t('btn_health_check') ?></button>
                    
                    <div id="healthCheckResult" aria-live="polite" style="margin-top:1.5rem"></div>
                    <div id="healthEvalResult"></div>
                </div>

                <?= renderInbreedingLimitSection() ?>
            </section>

            <!-- Tab: Target Planner (v6.7.3: 32色対応) -->
            <section id="planner" class="tab-content<?= $activeTab === 'planner' ? ' active' : '' ?>">
                <div class="card">
                    <div class="card-header">
                        <div class="card-icon">🎯</div>
                        <div>
                            <h2 class="card-title"><?= t('tab5') ?></h2>
                            <p class="card-subtitle"><?= t('tab5_desc') ?></p>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label"><?= t('target_trait') ?></label>
                    <select id="plannerTarget">
                        <option value=""><?= t('select_placeholder') ?></option>
                        <?php foreach (AgapornisLoci::groupedByCategory() as $cat => $colors): ?>
                        <optgroup label="<?= htmlspecialchars(AgapornisLoci::categoryLabel($cat, $lang === 'ja')) ?>">
                            <?php foreach ($colors as $key => $def): ?>
                            <option value="<?= $key ?>"><?= htmlspecialchars($lang === 'ja' ? $def['ja'] : $def['en']) ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" class="btn btn-primary" onclick="runPlanner()">🔍 <?= t('btn_plan') ?></button>
                                    </div>
                </div>
                <div id="plannerResult" aria-live="polite" class="output-panel" style="display:none;"></div>
                <div id="plannerEmpty" class="output-panel">
                    <div class="empty-state"><div class="empty-icon">🗺️</div><p><?= t('empty_planner') ?></p></div>
                </div>
            </section>

            <section id="pathfinder" class="tab-content<?= $activeTab === 'pathfinder' ? ' active' : '' ?>">
                <?php $pathTarget = $_REQUEST['target'] ?? ''; ?>
                <form method="GET" action="#pathfinder-result" class="card" autocomplete="off"><input type="hidden" name="action" value="pathfind"><input type="hidden" name="lang" value="<?= $lang ?>">
                    <h3 style="margin-bottom:.75rem;">🧭 <?= t('target_trait') ?></h3>
                    <select name="target" required aria-label="<?= t('target_trait') ?>" style="width:100%;padding:.5rem;margin-bottom:1rem;">
                        <option value=""><?= t('select_placeholder') ?></option>
                        <?php foreach (AgapornisLoci::groupedByCategory() as $cat => $colors): ?>
                        <optgroup label="<?= htmlspecialchars(AgapornisLoci::categoryLabel($cat, $lang === 'ja')) ?>">
                            <?php foreach ($colors as $key => $def): ?>
                            <option value="<?= $key ?>"<?= ($pathTarget ?? '') === $key ? ' selected' : '' ?>><?= htmlspecialchars($lang === 'ja' ? $def['ja'] : $def['en']) ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                        <?php endforeach; ?>
                    </select>

                    <button type="submit" class="btn btn-primary"><?= t('btn_pathfind') ?></button>
                </form>
                <div id="pathfinder-result">
                <?php if ($action === 'pathfind' && $result && !isset($result['error'])): ?>
                <?php
                // 目標色名を取得
                $targetKey = $result['targetKey'] ?? '';
                $targetColorDef = AgapornisLoci::COLOR_DEFINITIONS[$targetKey] ?? null;
                $targetName = $targetColorDef ? ($lang === 'ja' ? $targetColorDef['ja'] : $targetColorDef['en']) : $targetKey;

                // ヘルパー関数: 色キーから翻訳済み名称を取得
                $getColorName = function($colorKey) use ($lang) {
                    $colorDef = AgapornisLoci::COLOR_DEFINITIONS[$colorKey] ?? null;
                    if ($colorDef) {
                        return $lang === 'ja' ? $colorDef['ja'] : $colorDef['en'];
                    }
                    return t($colorKey) ?: ucfirst($colorKey);
                };
                // 文に差し込む値: 目標は色の名前、座位は座位の名前で出す（計画の側は PARBLUE・creamino のような識別名で返す）
                $locusText = fn($codes) => preg_replace_callback('/[A-Z_]+/', fn($m) => AgapornisLoci::LOCI[strtolower($m[0])]['name'][$lang === 'ja' ? 'ja' : 'en'] ?? $m[0], (string)$codes);
                $pfText = function(string $key, array $params = []) use ($getColorName, $locusText) {
                    foreach (['gene', 'gene1', 'gene2', 'genes'] as $k) if (isset($params[$k])) $params[$k] = $locusText($params[$k]);
                    if (isset($params['target'])) $params['target'] = $getColorName($params['target']);
                    return t_pf_fix(t_pf($key, $params), $params);
                };
                ?>
                <div class="output-panel" style="margin-top:1rem;">
                    <h4>🎯 <?= htmlspecialchars($targetName) ?></h4>

                    <?php // 警告表示 ?>
                    <?php if(!empty($result['warnings'])): ?>
                    <?php foreach($result['warnings'] as $warn): ?>
                    <?php
                    $warnKey = is_array($warn) ? ($warn['key'] ?? '') : $warn;
                    $warnParams = is_array($warn) ? ($warn['params'] ?? []) : [];
                    ?>
                    <div class="warning-box" style="margin-bottom:.5rem;"><?= htmlspecialchars(t_pf_fix(t_pf($warnKey, $warnParams), $warnParams)) ?></div>
                    <?php endforeach; ?>
                    <?php endif; ?>

                    <?php // v7.2: 交配シナリオ表示 ?>
                    <?php if(!empty($result['scenario'])): ?>
                    <?php $scenario = $result['scenario']; ?>

                    <div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:.25rem 1rem;background:#2a3441;color:#fff;padding:.75rem 1rem;border-radius:8px 8px 0 0;margin-top:1rem;">
                        <strong>📋 <?= t_pf('pf_breeding_scenario') ?></strong>
                        <span><?= t_pf('pf_estimated_gen') ?>: <?= (int)$result['minGenerations'] ?></span>
                    </div>

                    <div style="border:2px solid #3a4451;border-top:none;border-radius:0 0 8px 8px;padding:1rem;background:#1a2332;color:#e0e0e0;">

                        <?php // 計画の検算（実際の交配計算で再現した結果） ?>
                        <?php $ev = $result['evaluation'] ?? null; ?>
                        <?php if ($ev && !empty($ev['best'])): ?>
                        <?php
                            $pct = fn($x) => rtrim(rtrim(number_format($x * 100, 2), '0'), '.');
                            $locusLabel = fn($l) => AgapornisLoci::LOCI[$l]['name'][$lang === 'ja' ? 'ja' : 'en'] ?? $l;
                            $best = $ev['best'];
                            $carrierList = implode(' → ', array_map(fn($st) => '♂ ' . $pct($st['male']) . '% / ♀ ' . $pct($st['female']) . '%', $best['carrierShare']));
                        ?>
                        <div id="pf-evaluation" style="margin-bottom:1rem;padding:.75rem;background:rgba(78,205,196,0.08);border:1px solid rgba(78,205,196,0.4);border-radius:6px;font-size:.9em;">
                            <strong style="color:#4ecdc4;">🔎 <?= htmlspecialchars(t('pf_eval_title')) ?></strong>
                            <div style="margin-top:.4rem;color:#fff;"><?= htmlspecialchars(strtr(t('pf_eval_final'), ['{p}' => $pct($best['final']['total']), '{m}' => $pct($best['final']['male']), '{f}' => $pct($best['final']['female'])])) ?></div>
                            <div style="margin-top:.25rem;color:rgba(255,255,255,0.75);"><?= htmlspecialchars(strtr(t('pf_eval_carrier'), ['{list}' => $carrierList])) ?></div>
                            <?php if (!empty($ev['improved'])): ?>
                            <div style="margin-top:.25rem;color:rgba(255,255,255,0.75);"><?= htmlspecialchars(strtr(t('pf_eval_fixed'), ['{order}' => implode(' → ', array_map($locusLabel, $ev['legacy']['order'])), '{p}' => $pct($ev['legacy']['final']['total'])])) ?></div>
                            <?php endif; ?>
                            <div style="margin-top:.25rem;color:rgba(255,255,255,0.75);"><?= htmlspecialchars(strtr(t('pf_eval_improved'), ['{n}' => (string)$ev['searched']])) ?></div>
                            <div style="margin-top:.4rem;font-size:.85em;color:rgba(255,255,255,0.6);"><?= htmlspecialchars(t('pf_eval_scope')) ?></div>
                        </div>
                        <?php endif; ?>

                        <?php // 必要遺伝子リスト ?>
                        <?php if(!empty($scenario['requiredGenes'])): ?>
                        <div style="margin-bottom:1rem;padding:.5rem;background:#151c28;border-radius:4px;color:rgba(255,255,255,0.6);">
                            <strong style="color:#fff;">🧬 <?= t_pf('pf_required_genes') ?>:</strong>
                            <?= htmlspecialchars(implode(', ', array_map($locusText, $scenario['requiredGenes']))) ?>
                        </div>
                        <?php endif; ?>

                        <?php // v7.3.8: 入手性警告 ?>
                        <?php if(!empty($scenario['availability'])): ?>
                        <?php $avail = $scenario['availability']; ?>

                        <?php // 入手困難な祖 ?>
                        <?php if(!empty($avail['difficult'])): ?>
                        <div style="margin-bottom:1rem;padding:.75rem;background:#1f252d;border-radius:4px;border-left:4px solid rgba(255,255,255,0.3);color:rgba(255,255,255,0.6);">
                            <strong style="color:#fff;"><?= t_pf('pf_avail_warning_difficult') ?></strong>
                            <p style="margin:.5rem 0 .25rem;font-size:.85em;color:rgba(255,255,255,0.6);"><?= t_pf('pf_avail_note_difficult') ?></p>
                            <ul style="margin:0;padding-left:1.5rem;color:#fff;">
                                <?php foreach($avail['difficult'] as $bird): ?>
                                <li><?= htmlspecialchars($getColorName($bird['colorKey'])) ?> (<?= htmlspecialchars($locusText($bird['gene'])) ?>)</li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                        <?php endif; ?>

                        <?php // やや希少な祖 ?>
                        <?php if(!empty($avail['normal'])): ?>
                        <div style="margin-bottom:1rem;padding:.5rem .75rem;background:#1f252d;border-radius:4px;border-left:4px solid rgba(255,255,255,0.2);color:rgba(255,255,255,0.6);">
                            <strong style="color:#fff;"><?= t_pf('pf_avail_warning_normal') ?></strong>
                            <span style="font-size:.85em;color:rgba(255,255,255,0.6);margin-left:.5rem;">
                                <?php foreach($avail['normal'] as $i => $bird): ?>
                                <?= $i > 0 ? ', ' : '' ?><?= htmlspecialchars($getColorName($bird['colorKey'])) ?>
                                <?php endforeach; ?>
                            </span>
                        </div>
                        <?php endif; ?>

                        <?php // 入手しやすさの資料が無い祖（「容易」とは言わない） ?>
                        <?php if(!empty($avail['unknown'])): ?>
                        <div id="pf-avail-unknown" style="margin-bottom:1rem;padding:.5rem .75rem;background:#1f252d;border-radius:4px;border-left:4px solid rgba(255,255,255,0.2);color:rgba(255,255,255,0.6);">
                            <strong style="color:#fff;"><?= t_pf('pf_avail_warning_unknown') ?></strong>
                            <span style="font-size:.85em;color:rgba(255,255,255,0.6);margin-left:.5rem;"><?= htmlspecialchars(implode(', ', array_map(fn($bird) => $getColorName($bird['colorKey']), $avail['unknown']))) ?></span>
                            <div style="font-size:.85em;color:rgba(255,255,255,0.6);"><?= t_pf('pf_avail_note_unknown') ?></div>
                        </div>
                        <?php endif; ?>

                        <?php endif; ?>

                        <?php // フェーズごとの表示 ?>
                        <?php foreach($scenario['phases'] ?? [] as $phase): ?>
                        <div style="margin:1rem 0;padding:1rem;background:#151c28;border-radius:8px;border-left:4px solid rgba(255,255,255,0.3);color:#e0e0e0;">

                            <?php // フェーズタイトル ?>
                            <div style="font-weight:bold;font-size:1.1em;margin-bottom:.75rem;color:#fff;">
                                <?php
                                // 「フェーズ 1」は、見出しの文に入っていなければ付ける（以前は「フェーズ 1: フェーズ 1: …」と重なっていた）
                                $phaseLabel = t_pf_fix(t_pf('pf_phase_label', ['n' => $phase['phase']]), ['n' => $phase['phase']]);
                                $phaseTitle = $pfText($phase['title_key'] ?? '', $phase['title_params'] ?? []);
                                ?>
                                <?= htmlspecialchars(str_starts_with($phaseTitle, $phaseLabel) ? $phaseTitle : "$phaseLabel: $phaseTitle") ?>
                            </div>

                            <?php // フェーズ説明 ?>
                            <?php if(!empty($phase['description_key'])): ?>
                            <p style="color:rgba(255,255,255,0.6);margin-bottom:.75rem;font-size:.9em;">
                                <?= htmlspecialchars($pfText($phase['description_key'], $phase['description_params'] ?? [])) ?>
                            </p>
                            <?php endif; ?>

                            <?php // ペアリング ?>
                            <?php foreach($phase['pairings'] ?? [] as $pairing): ?>
                            <div style="background:#0f1520;padding:.75rem;border-radius:4px;margin:.5rem 0;color:#e0e0e0;">

                                <?php // 目的 ?>
                                <?php if(!empty($pairing['purpose_key'])): ?>
                                <div style="font-size:.85em;color:rgba(255,255,255,0.6);margin-bottom:.5rem;">
                                    📌 <?= htmlspecialchars($pfText($pairing['purpose_key'], $pairing['purpose_params'] ?? [])) ?>
                                </div>
                                <?php endif; ?>

                                <?php // ♂親 ?>
                                <?php
                                $maleKey = $pairing['male_key'] ?? 'green';
                                $maleName = $getColorName($maleKey);
                                // v7.3.17: 色名でなければpf_プレフィックス付きで翻訳キーを検索
                                if (strtolower($maleName) === strtolower($maleKey)) {
                                    $translated = t_pf('pf_' . $maleKey);
                                    if ($translated !== 'pf_' . $maleKey) $maleName = $translated;
                                }
                                $maleNote = !empty($pairing['male_note_key'])
                                    ? $pfText($pairing['male_note_key'], $pairing['male_note_params'] ?? [])
                                    : '';
                                $maleAvail = $pairing['male_availability'] ?? null;
                                ?>
                                <div style="margin:.25rem 0;">
                                    <span style="color:#fff;">♂</span>
                                    <strong style="color:#fff;"><?= htmlspecialchars($maleName) ?></strong>
                                    <?php if($maleAvail === 'difficult'): ?>
                                    <span style="background:rgba(255,255,255,0.2);color:#fff;font-size:.7em;padding:1px 4px;border-radius:3px;margin-left:4px;"><?= t_pf('pf_avail_badge_difficult') ?></span>
                                    <?php elseif($maleAvail === 'normal'): ?>
                                    <span style="background:rgba(255,255,255,0.15);color:#fff;font-size:.7em;padding:1px 4px;border-radius:3px;margin-left:4px;"><?= t_pf('pf_avail_badge_normal') ?></span>
                                    <?php elseif($maleAvail === 'unknown'): ?>
                                    <span class="pf-avail-unknown" style="background:rgba(255,255,255,0.15);color:#fff;font-size:.7em;padding:1px 4px;border-radius:3px;margin-left:4px;"><?= t_pf('pf_avail_badge_unknown') ?></span>
                                    <?php endif; ?>
                                    <?php if($maleNote): ?>
                                    <span style="color:rgba(255,255,255,0.6);font-size:.9em;"> — <?= htmlspecialchars($maleNote) ?></span>
                                    <?php endif; ?>
                                </div>

                                <?php // ♀親 ?>
                                <?php
                                $femaleKey = $pairing['female_key'] ?? 'green';
                                $femaleName = $getColorName($femaleKey);
                                // v7.3.17: 色名でなければpf_プレフィックス付きで翻訳キーを検索
                                if (strtolower($femaleName) === strtolower($femaleKey)) {
                                    $translated = t_pf('pf_' . $femaleKey);
                                    if ($translated !== 'pf_' . $femaleKey) $femaleName = $translated;
                                }
                                $femaleNote = !empty($pairing['female_note_key'])
                                    ? $pfText($pairing['female_note_key'], $pairing['female_note_params'] ?? [])
                                    : '';
                                $femaleAvail = $pairing['female_availability'] ?? null;
                                ?>
                                <div style="margin:.25rem 0;">
                                    <span style="color:rgba(255,255,255,0.6);">♀</span>
                                    <strong style="color:#fff;"><?= htmlspecialchars($femaleName) ?></strong>
                                    <?php if($femaleAvail === 'difficult'): ?>
                                    <span style="background:rgba(255,255,255,0.2);color:#fff;font-size:.7em;padding:1px 4px;border-radius:3px;margin-left:4px;"><?= t_pf('pf_avail_badge_difficult') ?></span>
                                    <?php elseif($femaleAvail === 'normal'): ?>
                                    <span style="background:rgba(255,255,255,0.15);color:#fff;font-size:.7em;padding:1px 4px;border-radius:3px;margin-left:4px;"><?= t_pf('pf_avail_badge_normal') ?></span>
                                    <?php elseif($femaleAvail === 'unknown'): ?>
                                    <span class="pf-avail-unknown" style="background:rgba(255,255,255,0.15);color:#fff;font-size:.7em;padding:1px 4px;border-radius:3px;margin-left:4px;"><?= t_pf('pf_avail_badge_unknown') ?></span>
                                    <?php endif; ?>
                                    <?php if($femaleNote): ?>
                                    <span style="color:rgba(255,255,255,0.6);font-size:.9em;"> — <?= htmlspecialchars($femaleNote) ?></span>
                                    <?php endif; ?>
                                </div>

                                <?php // 結果 ?>
                                <?php if(!empty($pairing['result_key'])): ?>
                                <div style="margin-top:.5rem;padding-top:.5rem;border-top:1px dashed #444;color:rgba(255,255,255,0.6);">
                                    → <?= htmlspecialchars($pfText($pairing['result_key'], $pairing['result_params'] ?? [])) ?>
                                </div>
                                <?php endif; ?>
                                <?php // 見た目だけでは決まらない親の注意（ダーク1因子とバイオレット1因子の紛れ。genetics.php PathFinder::addLookalikeCautions） ?>
                                <?php foreach(($pairing['cautions'] ?? []) as $caution): ?>
                                <div style="margin-top:.35rem;color:#ffd27a;font-size:.85em;">
                                    ⚠️ <?= htmlspecialchars(t_pf($caution['key'], array_map($getColorName, array_intersect_key($caution['params'], ['bird' => 1, 'color_a' => 1, 'color_b' => 1])) + $caution['params'])) ?>
                                </div>
                                <?php endforeach; ?>

                            </div>
                            <?php endforeach; ?>

                            <?php // フェーズ最終ノート ?>
                            <?php if(!empty($phase['final_note_key'])): ?>
                            <div style="margin-top:.75rem;padding:.5rem;background:rgba(255,255,255,0.1);color:#fff;border-radius:4px;font-size:.9em;">
                                💡 <?= htmlspecialchars($pfText($phase['final_note_key'], $phase['final_note_params'] ?? [])) ?>
                            </div>
                            <?php endif; ?>

                        </div>
                        <?php endforeach; ?>

                        <?php // サマリー ?>
                        <?php if(!empty($scenario['summary_key'])): ?>
                        <div style="margin-top:1rem;padding:1rem;background:rgba(255,255,255,0.1);color:#fff;border-radius:8px;">
                            <strong>✅ <?= t_pf('pf_summary') ?>:</strong><br>
                            <?= htmlspecialchars($pfText($scenario['summary_key'], $scenario['summary_params'] ?? [])) ?>
                        </div>
                        <?php endif; ?>

                        <?php // v7.3.17: 近親交配回避のアドバイス ?>
                        <?php // v7.3.19: 2世代以上の計画で表示（兄弟婚防止の重要性） ?>
                        <?php if(!empty($scenario['lineage_advice_key']) && ($scenario['totalGenerations'] ?? 0) >= 2): ?>
                        <div style="margin-top:1rem;padding:1rem;background:rgba(30,136,229,0.15);border-radius:8px;border:1px solid rgba(30,136,229,0.4);color:#90caf9;">
                            <?= htmlspecialchars(t_pf($scenario['lineage_advice_key'])) ?>
                        </div>
                        <?php endif; ?>

                    </div>
                    <?php endif; ?>

                    <?php // v7.3.14 連鎖遺伝の相（Phase）推論結果を表示 (i18n compliant) ?>
                    <?php if(!empty($result['linkage'])): ?>
                    <?php
                        $zLinked = $result['linkage']['Z_linked'] ?? [];
                        $auto1 = $result['linkage']['autosomal_1'] ?? [];
                        $hasZPhase = !empty($zLinked['phase']) && $zLinked['phase'] !== 'unknown' && $zLinked['phase'] !== 'hemizygous' && $zLinked['phase'] !== 'wild';
                        $hasAutoPhase = !empty($auto1['phase']) && $auto1['phase'] !== 'unknown' && $auto1['phase'] !== 'wild';
                    ?>
                    <?php if($hasZPhase || $hasAutoPhase): ?>
                    <div style="margin-top:1rem;padding:1rem;background:#1a2332;border-radius:8px;border:1px solid rgba(255,255,255,0.2);color:#e0e0e0;">
                        <h4 style="margin:0 0 .75rem 0;color:#fff;font-size:1.1em;">🔗 <?= t('phase_inference_title') ?></h4>

                        <?php if($hasZPhase): ?>
                        <div style="background:rgba(255,255,255,0.05);padding:.75rem;border-radius:6px;margin-bottom:.75rem;">
                            <div style="display:flex;align-items:center;gap:.5rem;margin-bottom:.5rem;">
                                <span style="font-weight:bold;color:#fff;">🧬 <?= t('phase_z_linked') ?></span>
                            </div>
                            <div style="display:grid;grid-template-columns:auto 1fr;gap:.25rem .75rem;font-size:.95em;">
                                <span style="color:rgba(255,255,255,0.6);"><?= t('phase_result') ?></span>
                                <span style="font-weight:bold;color:#fff;">
                                    <?php if($zLinked['phase'] === 'cis'): ?>
                                        <?= t('phase_z_cis') ?>
                                    <?php elseif($zLinked['phase'] === 'trans'): ?>
                                        <?= t('phase_z_trans') ?>
                                    <?php elseif($zLinked['phase'] === 'homozygous'): ?>
                                        <?= t('phase_z_homozygous') ?>
                                    <?php else: ?>
                                        <?= htmlspecialchars($zLinked['phase']) ?>
                                    <?php endif; ?>
                                </span>
                                <?php if(!empty($zLinked['confidence'])): ?>
                                <span style="color:rgba(255,255,255,0.6);"><?= t('phase_confidence') ?></span>
                                <span>
                                    <span style="display:inline-block;width:100px;height:8px;background:rgba(255,255,255,0.1);border-radius:4px;overflow:hidden;">
                                        <span style="display:block;height:100%;width:<?= min(100, $zLinked['confidence']) ?>%;background:rgba(255,255,255,0.6);"></span>
                                    </span>
                                    <span style="margin-left:.5rem;color:rgba(255,255,255,0.6);"><?= number_format($zLinked['confidence'], 0) ?>%</span>
                                </span>
                                <?php endif; ?>
                                <?php if(!empty($zLinked['note'])): ?>
                                <span style="color:rgba(255,255,255,0.6);"><?= t('phase_evidence') ?></span>
                                <span style="color:rgba(255,255,255,0.6);"><?= htmlspecialchars($zLinked['note']) ?></span>
                                <?php endif; ?>
                            </div>
                            <?php if($zLinked['phase'] === 'cis'): ?>
                            <div style="margin-top:.75rem;padding:.5rem;background:rgba(255,255,255,0.1);border-radius:4px;font-size:.85em;color:#fff;">
                                💡 <?= t('phase_z_cis_tip') ?>
                            </div>
                            <?php elseif($zLinked['phase'] === 'trans'): ?>
                            <div style="margin-top:.75rem;padding:.5rem;background:rgba(255,255,255,0.1);border-radius:4px;font-size:.85em;color:#fff;">
                                ⚠️ <?= t('phase_z_trans_tip') ?>
                            </div>
                            <?php elseif($zLinked['phase'] === 'homozygous'): ?>
                            <div style="margin-top:.75rem;padding:.5rem;background:rgba(255,255,255,0.1);border-radius:4px;font-size:.85em;color:#fff;">
                                💡 <?= t('phase_z_homozygous_tip') ?>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>

                        <?php if($hasAutoPhase): ?>
                        <div style="background:rgba(255,255,255,0.05);padding:.75rem;border-radius:6px;">
                            <div style="display:flex;align-items:center;gap:.5rem;margin-bottom:.5rem;">
                                <span style="font-weight:bold;color:#fff;">🧬 <?= t('phase_auto_linked') ?></span>
                            </div>
                            <div style="display:grid;grid-template-columns:auto 1fr;gap:.25rem .75rem;font-size:.95em;">
                                <span style="color:rgba(255,255,255,0.6);"><?= t('phase_result') ?></span>
                                <span style="font-weight:bold;color:#fff;">
                                    <?php if($auto1['phase'] === 'cis'): ?>
                                        <?= t('phase_auto_cis') ?>
                                    <?php elseif($auto1['phase'] === 'trans'): ?>
                                        <?= t('phase_auto_trans') ?>
                                    <?php else: ?>
                                        <?= htmlspecialchars($auto1['phase']) ?>
                                    <?php endif; ?>
                                </span>
                                <?php if(!empty($auto1['confidence'])): ?>
                                <span style="color:rgba(255,255,255,0.6);"><?= t('phase_confidence') ?></span>
                                <span>
                                    <span style="display:inline-block;width:100px;height:8px;background:rgba(255,255,255,0.1);border-radius:4px;overflow:hidden;">
                                        <span style="display:block;height:100%;width:<?= min(100, $auto1['confidence']) ?>%;background:rgba(255,255,255,0.6);"></span>
                                    </span>
                                    <span style="margin-left:.5rem;color:rgba(255,255,255,0.6);"><?= number_format($auto1['confidence'], 0) ?>%</span>
                                </span>
                                <?php endif; ?>
                                <?php if(!empty($auto1['note'])): ?>
                                <span style="color:rgba(255,255,255,0.6);"><?= t('phase_evidence') ?></span>
                                <span style="color:rgba(255,255,255,0.6);"><?= htmlspecialchars($auto1['note']) ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    <?php endif; ?>
                </div>
                <?php elseif ($action === 'pathfind' && isset($result['error'])): ?>
                <div class="warning-box" style="margin-top:1rem;">
                    <?= htmlspecialchars(t_pf_fix(t_pf($result['error'], ['target' => $result['errorParam'] ?? '']), ['target' => $result['errorParam'] ?? ''])) ?>
                </div>
                <?php endif; ?>
                </div>

                <?= renderInbreedingLimitSection() ?>
            </section>

            <section id="feasibility" class="tab-content<?= $activeTab === 'feasibility' ? ' active' : '' ?>">
                <?php
                $locusName = fn($l) => htmlspecialchars(AgapornisLoci::LOCI[$l]['name'][$lang === 'ja' ? 'ja' : 'en'] ?? $l);
                $fPhase = in_array($_REQUEST['f_z_phase'] ?? '', ['cis', 'trans'], true) ? $_REQUEST['f_z_phase'] : 'unknown';
                // フォーム値を保持
                $fMode = in_array($_REQUEST['f_mode'] ?? '', GeneticsCalculator::PARENT_MODES, true) ? $_REQUEST['f_mode'] : 'phenotype';
                $mMode = in_array($_REQUEST['m_mode'] ?? '', GeneticsCalculator::PARENT_MODES, true) ? $_REQUEST['m_mode'] : 'phenotype';
                $fBaseColor = $_REQUEST['f_baseColor'] ?? 'green';
                $fEyeColor = $_REQUEST['f_eyeColor'] ?? 'black';
                $fDarkness = $_REQUEST['f_darkness'] ?? 'unknown';
                $mBaseColor = $_REQUEST['m_baseColor'] ?? 'green';
                $mEyeColor = $_REQUEST['m_eyeColor'] ?? 'black';
                $mDarkness = $_REQUEST['m_darkness'] ?? 'unknown';
                // 遺伝子型直接入力の値（v6.7.3: aq対応）
                $fDbId = $_REQUEST['f_db_id'] ?? '';
                $mDbId = $_REQUEST['m_db_id'] ?? '';
                $fParblue = genotypeInput('f_parblue', 'parblue', 'male');
                $fIno = genotypeInput('f_ino', 'ino', 'male');
                $fDark = genotypeInput('f_dark', 'dark', 'male');
                $fOpaline = genotypeInput('f_opaline', 'opaline', 'male');
                $fCinnamon = genotypeInput('f_cinnamon', 'cinnamon', 'male');
                $fPied = genotypeInput('f_pirec', 'pied_rec', 'male');
                $mParblue = genotypeInput('m_parblue', 'parblue', 'female');
                $mIno = genotypeInput('m_ino', 'ino', 'female');
                $mDark = genotypeInput('m_dark', 'dark', 'female');
                $mOpaline = genotypeInput('m_opaline', 'opaline', 'female');
                $mCinnamon = genotypeInput('m_cinnamon', 'cinnamon', 'female');
                $mPied = genotypeInput('m_pirec', 'pied_rec', 'female');
                // v6.8追加: 14座位対応
$fVio = genotypeInput('f_vio', 'violet', 'male');
$fPidom = genotypeInput('f_pidom', 'pied_dom', 'male');
$fFlp = genotypeInput('f_flp', 'fallow_pale', 'male');
$fFlb = genotypeInput('f_flb', 'fallow_bronze', 'male');
$fDil = genotypeInput('f_dil', 'dilute', 'male');
$fEd = genotypeInput('f_ed', 'edged', 'male');
$fOf = genotypeInput('f_of', 'orangeface', 'male');
$fPh = genotypeInput('f_ph', 'pale_headed', 'male');
$mVio = genotypeInput('m_vio', 'violet', 'female');
$mPidom = genotypeInput('m_pidom', 'pied_dom', 'female');
$mFlp = genotypeInput('m_flp', 'fallow_pale', 'female');
$mFlb = genotypeInput('m_flb', 'fallow_bronze', 'female');
$mDil = genotypeInput('m_dil', 'dilute', 'female');
$mEd = genotypeInput('m_ed', 'edged', 'female');
$mOf = genotypeInput('m_of', 'orangeface', 'female');
$mPh = genotypeInput('m_ph', 'pale_headed', 'female');
                ?>
                <form method="GET" action="#feasibility-result" class="card" id="feasibilityForm" autocomplete="off" onsubmit="return prepareFeasibility();"><input type="hidden" name="action" value="calculate"><input type="hidden" name="lang" value="<?= $lang ?>">

                    
                    <!-- ♂ Father -->
                    <div class="parent-block">
                        <h3>♂ <?= t('father') ?></h3>
                        <div class="input-mode-toggle">
                            <label><input type="radio" name="f_mode" value="phenotype"<?= $fMode === 'phenotype' ? ' checked' : '' ?> onchange="toggleInputMode('f')"> <?= t('from_phenotype') ?></label>
                            <label><input type="radio" name="f_mode" value="genotype"<?= $fMode === 'genotype' ? ' checked' : '' ?> onchange="toggleInputMode('f')"> <?= t('direct_genotype') ?></label>
                            <label><input type="radio" name="f_mode" value="fromdb"<?= $fMode === 'fromdb' ? ' checked' : '' ?> onchange="toggleInputMode('f')"> 📁 <?= t('from_db') ?></label>
                        </div>
                        
                        <!-- DB選択 -->
                        <div id="f_db_inputs" class="input-panel"<?= $fMode !== 'fromdb' ? ' style="display:none;"' : '' ?>>
                            <div class="form-group">
                                <label><?= t('registered_males') ?></label>
                                <select id="f_db_select" name="f_db_id">

                                    <option value=""><?= t('select_placeholder') ?></option>
                                </select>
                            </div>
                            <!-- fromdbモード用隠しフィールド -->
                            <input type="hidden" name="f_db_baseColor" id="f_db_baseColor" value="<?= htmlspecialchars($_REQUEST['f_db_baseColor'] ?? '') ?>">
                            <input type="hidden" name="f_db_eyeColor" id="f_db_eyeColor" value="<?= htmlspecialchars($_REQUEST['f_db_eyeColor'] ?? '') ?>">
                            <input type="hidden" name="f_db_darkness" id="f_db_darkness" value="<?= htmlspecialchars($_REQUEST['f_db_darkness'] ?? '') ?>">
                            <input type="hidden" name="f_db_genotype" id="f_db_genotype" value="<?= htmlspecialchars($_REQUEST['f_db_genotype'] ?? '') ?>">

                        </div>
                        
                        <!-- Phenotype inputs (共通) -->
                        <div id="f_phenotype_inputs" class="input-panel"<?= $fMode === 'genotype' || $fMode === 'fromdb' ? ' style="display:none;"' : '' ?>>
                            <div class="form-group"><label><?= t('base_color_observed') ?></label><?= renderPhenotypeSelect('f', 'baseColor', $lang === 'ja', $fBaseColor) ?></div>
                            <div class="form-group"><label><?= t('eye_color') ?></label><?= renderPhenotypeSelect('f', 'eyeColor', $lang === 'ja', $fEyeColor) ?></div>
                            <div class="form-group"><label><?= t('dark_factor') ?></label><?= renderPhenotypeSelect('f', 'darkness', $lang === 'ja', $fDarkness) ?></div>
                        </div>
                        
                        <!-- Genotype inputs (v6.7.3: aq対応) -->
                        <div id="f_genotype_inputs" class="input-panel"<?= $fMode !== 'genotype' ? ' style="display:none;"' : '' ?>>
                            <div class="form-group"><label><?= $locusName('parblue') ?></label><?= renderGenotypeSelect('f_parblue', 'parblue', 'male', $fParblue) ?></div>
                            <div class="form-group"><label><?= $locusName('ino') ?></label><?= renderGenotypeSelect('f_ino', 'ino', 'male', $fIno) ?></div>
                            <div class="form-group"><label><?= $locusName('dark') ?></label><?= renderGenotypeSelect('f_dark', 'dark', 'male', $fDark) ?></div>
                            <div class="form-group"><label><?= $locusName('opaline') ?></label><?= renderGenotypeSelect('f_opaline', 'opaline', 'male', $fOpaline) ?></div>
                            <div class="form-group"><label><?= $locusName('cinnamon') ?></label><?= renderGenotypeSelect('f_cinnamon', 'cinnamon', 'male', $fCinnamon) ?></div>
                            <div class="form-group"><label><?= $locusName('pied_rec') ?></label><?= renderGenotypeSelect('f_pirec', 'pied_rec', 'male', $fPied) ?></div>
                        <div class="form-group"><label><?= $locusName('violet') ?></label><?= renderGenotypeSelect('f_vio', 'violet', 'male', $fVio) ?></div>
<div class="form-group"><label><?= $locusName('pied_dom') ?></label><?= renderGenotypeSelect('f_pidom', 'pied_dom', 'male', $fPidom) ?></div>
<div class="form-group"><label><?= $locusName('fallow_pale') ?></label><?= renderGenotypeSelect('f_flp', 'fallow_pale', 'male', $fFlp) ?></div>
<div class="form-group"><label><?= $locusName('fallow_bronze') ?></label><?= renderGenotypeSelect('f_flb', 'fallow_bronze', 'male', $fFlb) ?></div>
<div class="form-group"><label><?= $locusName('dilute') ?></label><?= renderGenotypeSelect('f_dil', 'dilute', 'male', $fDil) ?></div>
<div class="form-group"><label><?= $locusName('edged') ?></label><?= renderGenotypeSelect('f_ed', 'edged', 'male', $fEd) ?></div>
<div class="form-group"><label><?= $locusName('orangeface') ?></label><?= renderGenotypeSelect('f_of', 'orangeface', 'male', $fOf) ?></div>
<div class="form-group"><label><?= $locusName('pale_headed') ?></label><?= renderGenotypeSelect('f_ph', 'pale_headed', 'male', $fPh) ?></div>
                        </div>
                    </div>

                    <!-- ♀ Mother -->
                    <div class="parent-block">
                        <h3>♀ <?= t('mother') ?></h3>
                        <div class="input-mode-toggle">
                            <label><input type="radio" name="m_mode" value="phenotype"<?= $mMode === 'phenotype' ? ' checked' : '' ?> onchange="toggleInputMode('m')"> <?= t('from_phenotype') ?></label>
                            <label><input type="radio" name="m_mode" value="genotype"<?= $mMode === 'genotype' ? ' checked' : '' ?> onchange="toggleInputMode('m')"> <?= t('direct_genotype') ?></label>
                            <label><input type="radio" name="m_mode" value="fromdb"<?= $mMode === 'fromdb' ? ' checked' : '' ?> onchange="toggleInputMode('m')"> 📁 <?= t('from_db') ?></label>
                        </div>
                        
                        <!-- DB選択 -->
                        <div id="m_db_inputs" class="input-panel"<?= $mMode !== 'fromdb' ? ' style="display:none;"' : '' ?>>
                            <div class="form-group">
                                <label><?= t('registered_females') ?></label>
                                <select id="m_db_select" name="m_db_id">
                                    <option value=""><?= t('select_placeholder') ?></option>
                                </select>
                            </div>
                            <!-- fromdbモード用隠しフィールド -->
                            <input type="hidden" name="m_db_baseColor" id="m_db_baseColor" value="<?= htmlspecialchars($_REQUEST['m_db_baseColor'] ?? '') ?>">
                            <input type="hidden" name="m_db_eyeColor" id="m_db_eyeColor" value="<?= htmlspecialchars($_REQUEST['m_db_eyeColor'] ?? '') ?>">
                            <input type="hidden" name="m_db_darkness" id="m_db_darkness" value="<?= htmlspecialchars($_REQUEST['m_db_darkness'] ?? '') ?>">
                            <input type="hidden" name="m_db_genotype" id="m_db_genotype" value="<?= htmlspecialchars($_REQUEST['m_db_genotype'] ?? '') ?>">

                        </div>

                        <!-- Phenotype inputs (共通) -->
                        <div id="m_phenotype_inputs" class="input-panel"<?= $mMode === 'genotype' || $mMode === 'fromdb' ? ' style="display:none;"' : '' ?>>
                            <div class="form-group"><label><?= t('base_color_observed') ?></label><?= renderPhenotypeSelect('m', 'baseColor', $lang === 'ja', $mBaseColor) ?></div>
                            <div class="form-group"><label><?= t('eye_color') ?></label><?= renderPhenotypeSelect('m', 'eyeColor', $lang === 'ja', $mEyeColor) ?></div>
                            <div class="form-group"><label><?= t('dark_factor') ?></label><?= renderPhenotypeSelect('m', 'darkness', $lang === 'ja', $mDarkness) ?></div>
                        </div>
                        
                        <!-- Genotype inputs (v6.7.3: aq対応) -->
                        <div id="m_genotype_inputs" class="input-panel"<?= $mMode !== 'genotype' ? ' style="display:none;"' : '' ?>>
                            <div class="form-group"><label><?= $locusName('parblue') ?></label><?= renderGenotypeSelect('m_parblue', 'parblue', 'female', $mParblue) ?></div>
                            <div class="form-group"><label><?= $locusName('ino') ?></label><?= renderGenotypeSelect('m_ino', 'ino', 'female', $mIno) ?></div>
                            <div class="form-group"><label><?= $locusName('dark') ?></label><?= renderGenotypeSelect('m_dark', 'dark', 'female', $mDark) ?></div>
                            <div class="form-group"><label><?= $locusName('opaline') ?></label><?= renderGenotypeSelect('m_opaline', 'opaline', 'female', $mOpaline) ?></div>
                            <div class="form-group"><label><?= $locusName('cinnamon') ?></label><?= renderGenotypeSelect('m_cinnamon', 'cinnamon', 'female', $mCinnamon) ?></div>
                            <div class="form-group"><label><?= $locusName('pied_rec') ?></label><?= renderGenotypeSelect('m_pirec', 'pied_rec', 'female', $mPied) ?></div>
                            <div class="form-group"><label><?= $locusName('violet') ?></label><?= renderGenotypeSelect('m_vio', 'violet', 'female', $mVio) ?></div>
<div class="form-group"><label><?= $locusName('pied_dom') ?></label><?= renderGenotypeSelect('m_pidom', 'pied_dom', 'female', $mPidom) ?></div>
<div class="form-group"><label><?= $locusName('fallow_pale') ?></label><?= renderGenotypeSelect('m_flp', 'fallow_pale', 'female', $mFlp) ?></div>
<div class="form-group"><label><?= $locusName('fallow_bronze') ?></label><?= renderGenotypeSelect('m_flb', 'fallow_bronze', 'female', $mFlb) ?></div>
<div class="form-group"><label><?= $locusName('dilute') ?></label><?= renderGenotypeSelect('m_dil', 'dilute', 'female', $mDil) ?></div>
<div class="form-group"><label><?= $locusName('edged') ?></label><?= renderGenotypeSelect('m_ed', 'edged', 'female', $mEd) ?></div>
<div class="form-group"><label><?= $locusName('orangeface') ?></label><?= renderGenotypeSelect('m_of', 'orangeface', 'female', $mOf) ?></div>
<div class="form-group"><label><?= $locusName('pale_headed') ?></label><?= renderGenotypeSelect('m_ph', 'pale_headed', 'female', $mPh) ?></div>
                        </div>
                    </div>

                    <!-- v7.0: 連鎖遺伝（常時有効） -->
                    <div class="linkage-mode-section" style="margin-top: 1rem; padding: 1rem; background: var(--bg-secondary); border-radius: 8px;">
                        <div style="display: flex; align-items: center; gap: 0.5rem;">
                            <strong>🧬 <?= t('linkage_title') ?></strong>
                        </div>
                        <p style="font-size: 0.85rem; color: var(--text-secondary); margin: 0.5rem 0 0 0;">
                            <?= t('linkage_rates') ?>: <?= htmlspecialchars(implode(', ', array_map(
                                fn($pair, $rate) => implode('–', array_map(fn($l) => AgapornisLoci::LOCI[$l]['name'][$lang === 'ja' ? 'ja' : 'en'] ?? $l, explode('-', $pair))) . ' ' . round($rate * 100, 1) . '%',
                                array_keys(AgapornisLoci::RECOMBINATION_RATES), AgapornisLoci::RECOMBINATION_RATES))) ?>
                        </p>

                        <!-- オス用 相(Phase)選択 - 複数伴性変異かつ相が不明な場合のみ表示 -->
                        <div id="fatherPhaseUI" style="display: none; margin-top: 1rem; padding: 0.5rem; background: var(--bg-tertiary); border-radius: 4px;">
                            <div style="font-weight: bold;">♂ <?= t('phase_z') ?></div>
                            <div style="display: flex; gap: 1rem; margin-top: 0.5rem; flex-wrap: wrap;">
                                <?php foreach (['unknown' => t('unknown'), 'cis' => 'Cis ' . t('phase_cis_note'), 'trans' => 'Trans ' . t('phase_trans_note')] as $phaseValue => $phaseText): ?>
                                <label><input type="radio" name="f_z_phase" value="<?= $phaseValue ?>"<?= $fPhase === $phaseValue ? ' checked' : '' ?>> <?= htmlspecialchars($phaseText) ?></label>
                                <?php endforeach; ?>
                            </div>
                            <p style="font-size: 0.8rem; color: var(--text-muted); margin-top: 0.3rem;">※ <?= t('phase_lacewing_note') ?></p>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary" style="margin-top:1rem;"><?= t('btn_calculate') ?></button>

                </form>
                
                <script>
                function toggleInputMode(parent) {
                    const mode = document.querySelector(`input[name="${parent}_mode"]:checked`).value;
                    const show = (panel, on) => { document.getElementById(`${parent}_${panel}_inputs`).style.display = on ? '' : 'none'; };
                    show('phenotype', mode === 'phenotype');
                    show('genotype', mode === 'genotype');
                    show('db', mode === 'fromdb');

                    // DB選択時はリストを更新
                    if (mode === 'fromdb') {
                        populateDbSelect(parent);
                    }
                }
                
                /** 計算の前: DB から選ぶ親は、選んであることを確かめ、いまの記録を送る（選んだあとに編集した内容も入る） */
                function prepareFeasibility() {
                    for (const parent of ['f', 'm']) {
                        if (document.querySelector(`input[name="${parent}_mode"]:checked`).value !== 'fromdb') continue;
                        const select = document.getElementById(`${parent}_db_select`);
                        if (!loadBirdToForm(parent, select.value)) {
                            // その性別の登録が1羽も無ければ、選べと言わずに、登録が要ることを伝える
                            showToast(select.options.length < 2 ? T.bp_no_birds + ' (' + (parent === 'f' ? '♂' : '♀') + ')\n' + T.bp_register_hint : T.select_placeholder + ': ' + (parent === 'f' ? T.registered_males : T.registered_females), 'error');
                            select.scrollIntoView({ block: 'center' });
                            select.focus({ preventScroll: true });
                            return false;
                        }
                    }
                    return true;
                }

                /** 登録した個体の一覧。選んであった個体は選んだままにする（最初の1回は、計算に使った個体） */
                const dbSelected = { f: <?= json_encode($fDbId, JSON_HEX_TAG) ?>, m: <?= json_encode($mDbId, JSON_HEX_TAG) ?> };
                function populateDbSelect(parent) {
                    const select = document.getElementById(`${parent}_db_select`);
                    if (!select || typeof BirdDB === 'undefined') return;
                    const birds = BirdDB.getAllBirds().filter(b => b.sex === (parent === 'f' ? 'male' : 'female'));
                    const current = select.value || dbSelected[parent];
                    // いまの登録に居ない個体（デモと実運用を替えた）は覚えておき、戻ったときに選び直す
                    dbSelected[parent] = birds.some(b => b.id === current) ? '' : current;
                    select.innerHTML = `<option value="">${escapeHtml(T.select_placeholder)}</option>`;
                    birds.forEach(b => select.add(new Option(`${birdTag(b)} - ${getPhenotypeDisplay(b)}`, b.id)));
                    select.value = birds.some(b => b.id === current) ? current : '';
                }
                /**
                 * v7.3: 色名取得（keyToLabel対応）
                 */
                function getColorLabel(color, isJa) {
                    return keyToLabel(color) || color || '?';
                }
                /** 選んだ個体の記録を計算の入力に入れる。入れられたら true */
                function loadBirdToForm(parent, birdId) {
                    const prefix = (parent === 'father' || parent === 'f') ? 'f' : 'm';


                    if (!birdId || typeof BirdDB === 'undefined') return false;

                    const bird = BirdDB.getBird(birdId);
                    if (!bird) return false;

                    let baseColor = '';   // 色の定義に無い組み合わせの記録は、羽色が空（グリーンとみなさない）
                    let eyeColor = 'black';
                    let darkness = 'none';

                    if (bird.observed && bird.observed.baseColor) {
                        baseColor = bird.observed.baseColor;
                        eyeColor = bird.observed.eyeColor || 'black';
                        darkness = bird.observed.darkness || 'none';
                    }

                    const bcEl = document.getElementById(prefix + '_db_baseColor');
                    const ecEl = document.getElementById(prefix + '_db_eyeColor');
                    const dkEl = document.getElementById(prefix + '_db_darkness');
                    const genoEl = document.getElementById(prefix + '_db_genotype');

                    if (bcEl) bcEl.value = baseColor;
                    if (ecEl) ecEl.value = eyeColor;
                    if (dkEl) dkEl.value = darkness;

                    // genotype データをJSON形式で設定
                    if (genoEl && bird.genotype) {
                        genoEl.value = JSON.stringify(bird.genotype);
                    } else if (genoEl) {
                        genoEl.value = '';
                    }

                    // オス(f)の場合、Phase UI の表示/非表示を制御
                    if (prefix === 'f') {
                        updatePhaseUI();
                    }

                    // DBから選択モードに自動切り替え（既にfromdbでなければ）
                    const fromdbRadio = document.querySelector(`input[name="${prefix}_mode"][value="fromdb"]`);
                    if (fromdbRadio && !fromdbRadio.checked) {
                        fromdbRadio.checked = true;
                        toggleInputMode(prefix);
                    }

                    return true;
                }

                /**
                 * 父の Z 染色体の相（cis / trans）の選択欄を出すかどうか。
                 * 相を決めるのは計算エンジン（genetics.php）で、ここは「相が分からない入力か」を見て欄を出すだけ:
                 * - DB から選んだ個体: 個体の読み（BirdRecord::view の phaseOpen）で、Z の並べ方が決まっていないとき
                 * - 遺伝子型を直接入力: 伴性3座位のうち2つ以上がヘテロのとき
                 * 欄で「不明」のままなら、エンジンは並べ方を平均し、結果の「前提」にそう表示する。
                 */
                const phaseChosen = {};   // 父ごとに選んだ相（前の父に選んだ相を、次の父に使わない）
                let phaseFather = null;
                function updatePhaseUI() {
                    const phaseUI = document.getElementById('fatherPhaseUI');
                    if (!phaseUI) return;
                    const mode = (document.querySelector('input[name="f_mode"]:checked') || {}).value;
                    let father = null;   // 相の分からない父の目印。相の欄が要らなければ null
                    if (mode === 'fromdb') {
                        const bird = typeof BirdDB !== 'undefined' && BirdDB.getBird(document.getElementById('f_db_select').value);
                        if (bird && BirdDB.view(bird, updatePhaseUI)?.phaseOpen.includes('Z_linked')) father = bird.id + '|' + (bird.updatedAt || '');
                    } else if (mode === 'genotype' && typeof GenoData !== 'undefined') {
                        const het = GenoData.linkageLoci('Z_linked').map(locus => {
                            const el = document.querySelector(`#f_genotype_inputs select[name="f_${locus}"]`);
                            const al = el ? GenoData.alleles(locus, el.value) : null;
                            return al && al.length === 2 && al[0] !== al[1] ? locus + ':' + el.value : '';
                        }).filter(Boolean);
                        if (het.length >= 2) father = het.join('|');
                    }
                    const radios = [...document.querySelectorAll('input[name="f_z_phase"]')];
                    if (father && father !== phaseFather) {
                        // 初めて出すときは、いま選ばれている値（計算した URL・控え）を、その父のものとする
                        const value = phaseChosen[father] || (phaseFather === null && !Object.keys(phaseChosen).length ? radios.find(r => r.checked)?.value : '') || 'unknown';
                        radios.forEach(r => { r.checked = r.value === value; });
                        phaseChosen[father] = value; phaseFather = father;
                    }
                    phaseUI.style.display = father ? 'block' : 'none';
                    radios.forEach(r => { r.disabled = !father; });   // 出ていない欄の値は送らない
                }
                document.addEventListener('change', function (e) {
                    if (!e.target || !e.target.closest) return;
                    if (e.target.name === 'f_z_phase') { phaseChosen[phaseFather] = e.target.value; return; }
                    if (e.target.closest('#f_genotype_inputs') || e.target.name === 'f_mode') updatePhaseUI();
                });

                ['f', 'm'].forEach(parent => {
                    document.getElementById(`${parent}_db_select`).addEventListener('change', function () { loadBirdToForm(parent, this.value); });
                });
                </script>
                
                <div id="feasibility-result">
                <?php if ($action === 'calculate' && $result): ?>
                <?php
                // v7: phenotype（表現型別集約）を優先、なければ results（遺伝子型別）
                $offspring = $result['phenotype'] ?? $result['results'] ?? [];
                $calcErrors = $result['errors'] ?? [];
                $calcNotes = array_merge($result['notices'] ?? [], $result['assumptions'] ?? []);
                ?>
                <?php if (!empty($calcErrors)): ?>
                <div class="warning-box" id="calc-errors" style="margin-top:1rem;padding:.75rem;background:rgba(244,67,54,0.15);border-left:4px solid #f44336;border-radius:4px;">
                    <div style="font-weight:bold;color:#ff8a80;margin-bottom:.5rem;">⛔ <?= htmlspecialchars(t('calc_err_title')) ?></div>
                    <ul style="margin:0;padding-left:1.5rem;font-size:.9rem;">
                    <?php foreach ($calcErrors as $e): ?>
                        <li><?= htmlspecialchars(calcMessage($e, $lang)) ?></li>
                    <?php endforeach; ?>
                    </ul>
                </div>
                <?php endif; ?>
                <?php if (empty($calcErrors) && ($result['omitted']['phenotypeProbability'] ?? 0) > 0): $om = $result['omitted']; ?>
                <div class="warning-box" id="calc-omitted" style="margin-top:1rem;padding:.75rem;background:rgba(244,67,54,0.15);border-left:4px solid #f44336;border-radius:4px;font-size:.9rem;">
                    ⚠️ <?= htmlspecialchars(strtr(t('calc_omitted'), ['{n}' => number_format($om['combinations']), '{shown}' => rtrim(rtrim(number_format((1 - $om['phenotypeProbability']) * 100, 2), '0'), '.'), '{omitted}' => rtrim(rtrim(number_format($om['phenotypeProbability'] * 100, 2), '0'), '.'), '{threshold}' => rtrim(rtrim(number_format($om['threshold'] * 100, 4), '0'), '.')])) ?>
                </div>
                <?php endif; ?>
                <?php if (empty($calcErrors) && !empty($calcNotes)): ?>
                <div class="warning-box" id="calc-assumptions" style="margin-top:1rem;padding:.75rem;background:rgba(255,193,7,0.15);border-left:4px solid #ffc107;border-radius:4px;">
                    <div style="font-weight:bold;color:#ffc107;margin-bottom:.5rem;">⚠️ <?= htmlspecialchars(t('calc_asm_title')) ?></div>
                    <ul style="margin:0;padding-left:1.5rem;font-size:.85rem;color:var(--text-muted);">
                    <?php foreach ($calcNotes as $w): ?>
                        <li><?= htmlspecialchars(calcMessage($w, $lang)) ?></li>
                    <?php endforeach; ?>
                    </ul>
                </div>
                <?php endif; ?>
                <?php if (empty($calcErrors)):
                    // どの親の組の結果か（スマホでは入力の欄が画面の外にある）
                    $parentText = function (string $side, string $mode) use ($lang, $locusName): string {
                        $label = fn($c) => AgapornisLoci::COLOR_DEFINITIONS[$c][$lang === 'ja' ? 'ja' : 'en'] ?? '';
                        // 色の定義に無い組み合わせの個体: 記録の遺伝子型から名前を作る
                        if ($mode === 'fromdb' && ($_REQUEST[$side . '_db_baseColor'] ?? '') === '') {
                            $record = json_decode((string)($_REQUEST[$side . '_db_genotype'] ?? ''), true) ?: [];
                            $genotype = [];
                            foreach (array_keys(AgapornisLoci::LOCI) as $l) $genotype[$l] = GeneticsCalculator::recordLocusGenotype($record, $l) ?? AgapornisLoci::wildGenotype($l, $side === 'f' ? 'male' : 'female');
                            return AgapornisLoci::resolveColor($genotype)[$lang === 'ja' ? 'ja' : 'en'] ?? '';
                        }
                        if ($mode !== 'genotype') return $label((string)($_REQUEST[$side . ($mode === 'fromdb' ? '_db' : '') . '_baseColor'] ?? 'green'));
                        $sex = $side === 'f' ? 'male' : 'female'; $parts = [];
                        foreach (GeneticsCalculator::LOCUS_FIELDS as $l => $field) {
                            $v = genotypeInput($side . '_' . $field, $l, $sex);
                            if ($v !== AgapornisLoci::wildGenotype($l, $sex)) $parts[] = $locusName($l) . ' ' . $v;
                        }
                        return $parts ? implode(', ', $parts) : $label('green');
                    };
                ?>
                <div class="output-panel" style="margin-top:1rem;"><p id="resultParents" class="result-parents">♂ <span data-bird="<?= htmlspecialchars($fMode === 'fromdb' ? $fDbId : '') ?>"><?= htmlspecialchars($parentText('f', $fMode)) ?></span> × ♀ <span data-bird="<?= htmlspecialchars($mMode === 'fromdb' ? $mDbId : '') ?>"><?= htmlspecialchars($parentText('m', $mMode)) ?></span></p><p id="calc-share-note" style="font-size:.8rem;color:var(--text-muted);margin:.25rem 0 .75rem;"><?= htmlspecialchars(t('calc_share_note')) ?></p><?= renderNotation($lang) ?><div class="offspring-grid">
                    <?php foreach($offspring as $o): ?>
                    <?php
                    // v7は'probability'、旧形式は'prob'を使用
                    $rawProb = $o['prob'] ?? $o['probability'] ?? 0;
                    // probが1以上ならパーセント値、1未満なら小数
                    $probValue = $rawProb > 1 ? $rawProb : $rawProb * 100;
                    // v7.3.14: 言語に応じた羽色名を選択（非日本語はen）
                    $langKey = ($lang === 'ja') ? 'ja' : 'en';
                    $phenoDisplay = $o['phenotype_' . $langKey] ?? $o['phenotype'] ?? $o['displayName'] ?? '';
                    ?>
                    <div style="padding:.5rem;background:var(--bg-tertiary);border-radius:4px;text-align:center;"><div style="font-size:1.2rem;"><?= htmlspecialchars(GeneticsCalculator::displayPercent((float)$probValue)) ?>%</div><div><?= $o['sex']==='male'?'♂':'♀' ?> <?= htmlspecialchars($phenoDisplay) ?></div><div class="calc-within" style="font-size:.75rem;color:var(--text-muted);"><?= htmlspecialchars(strtr(t($o['sex'] === 'male' ? 'calc_of_male' : 'calc_of_female'), ['{p}' => GeneticsCalculator::displayPercent(2 * (float)$probValue)])) ?></div><?php
                        // 見た目に出ない変異を持つ子（同じ「グリーン」でも、次の世代が変わる）
                        foreach (GeneticsCalculator::hiddenCarriers($o) as $who => $carried) if ($carried):
                            $list = implode(', ', array_map(fn($c) => (AgapornisLoci::ALLELE_NAMES[$c[0]][$c[1]] ?? AgapornisLoci::LOCI[$c[0]]['name'])[$langKey], $carried));
                        ?><div class="calc-hidden" style="font-size:.75rem;color:#ffd27a;"><?= htmlspecialchars(strtr(t('calc_hidden_' . $who), ['{list}' => $list])) ?></div><?php endif;
                        // 子を個体として登録する（下書きは genetics.php の offspringRecordTemplate。羽色の定義が無い組で不明の座位があると登録できない）
                        $rec = $o['record'] ?? null;
                        $colourKey = isset(AgapornisLoci::COLOR_DEFINITIONS[$o['colorKey'] ?? '']) ? $o['colorKey'] : '';
                        if ($rec !== null && ($colourKey !== '' || empty($rec['unknown']))):
                            $offspringData = ['sex' => $o['sex'], 'colour' => $colourKey, 'record' => $rec,
                                'sire' => ($fMode === 'fromdb') ? (string)($_REQUEST['f_db_id'] ?? '') : '',
                                'dam' => ($mMode === 'fromdb') ? (string)($_REQUEST['m_db_id'] ?? '') : ''];
                        ?><button type="button" class="btn btn-tiny register-offspring" style="margin-top:.35rem;" data-offspring="<?= htmlspecialchars(json_encode($offspringData), ENT_QUOTES) ?>" onclick="registerOffspring(this)">＋ <?= htmlspecialchars(t('register_offspring')) ?></button><?php elseif ($rec !== null): ?><div class="register-offspring-no" style="margin-top:.35rem;font-size:.75rem;color:var(--text-muted);"><?= htmlspecialchars(strtr(t('register_offspring_no'), ['{loci}' => implode(', ', array_map($locusName, $rec['unknown']))])) ?></div><?php endif; ?></div><?php endforeach; ?>
                </div>
                <div style="margin-top:1rem;padding:.75rem;background:var(--bg-secondary);border-radius:6px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem;">
                    <span style="font-size:.85rem;color:var(--text-muted);">
                        <?= htmlspecialchars(strtr(t(($result['omitted']['phenotypeProbability'] ?? 0) > 0 ? 'calc_shown_cut' : 'calc_shown_all'), ['{n}' => (string)count($offspring)])) ?>
                    </span>
                    <button type="button" class="btn btn-small btn-outline" onclick="downloadFullCSV(this)" title="<?= htmlspecialchars(t('calc_csv_hint')) ?>">📊 <?= t('calc_csv') ?></button>
                </div>
                </div>
                <?php endif; ?>
                <?php endif; ?>
                </div>

                <?= renderInbreedingLimitSection() ?>
            </section>

            <section id="estimator" class="tab-content<?= $activeTab === 'estimator' ? ' active' : '' ?>">
                <?php
                // フォーム値を保持
                ['sex' => $estSex, 'baseColor' => $estBaseColor, 'eyeColor' => $estEyeColor, 'darkness' => $estDarkness] = estimateInput();
                ?>
                <form method="GET" action="#estimator-result" class="card" autocomplete="off"><input type="hidden" name="action" value="estimate"><input type="hidden" name="lang" value="<?= $lang ?>">
                    <h3>🔬 <?= t('estimate_title') ?></h3>
                    <p class="card-subtitle" style="margin:.5rem 0 1rem;"><?= t('estimate_desc') ?></p>
                    
                    <div class="form-group">
                        <label class="form-label"><?= t('sex') ?></label>
                        <select name="sex" class="form-select">
                            <option value="male" <?= $estSex === 'male' ? 'selected' : '' ?>>♂ <?= t('male') ?></option>
                            <option value="female" <?= $estSex === 'female' ? 'selected' : '' ?>>♀ <?= t('female') ?></option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label"><?= t('base_color_observed') ?></label>
                        <?= renderPhenotypeSelect('est', 'baseColor', $lang === 'ja', $estBaseColor) ?>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label"><?= t('eye_color') ?></label>
                        <?= renderPhenotypeSelect('est', 'eyeColor', $lang === 'ja', $estEyeColor) ?>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label"><?= t('dark_factor') ?></label>
                        <?= renderPhenotypeSelect('est', 'darkness', $lang === 'ja', $estDarkness) ?>
                    </div>
                    
                    <button type="submit" class="btn btn-primary btn-large"><?= t('btn_estimate') ?></button>
                </form>
                <div id="estimator-result">
                <?php if ($action === 'estimate'): ?>
                    <?php if ($result && !empty($result['loci'])): ?>
                    <div class="output-panel" style="margin-top:1rem;">
                        <div class="output-header"><span class="output-title">🧬 <?= t('estimation_result') ?></span></div>
                        <?php foreach (AgapornisLoci::phenotypeConflicts(['baseColor' => $estBaseColor, 'eyeColor' => $estEyeColor, 'darkness' => $estDarkness]) as $c): ?>
                        <div class="warning-box est-conflict" style="margin:.5rem 0;padding:.75rem;background:rgba(255,193,7,0.15);border-left:4px solid #ffc107;border-radius:4px;font-size:.85rem;">⚠️ <?= htmlspecialchars(calcMessage($c, $lang)) ?></div>
                        <?php endforeach; ?>
                        <?php if (!empty($result['eumelaninCombination'])): ?>
                        <div class="warning-box" id="est-eumelanin" style="margin:.5rem 0;padding:.75rem;background:rgba(255,193,7,0.15);border-left:4px solid #ffc107;border-radius:4px;font-size:.85rem;">⚠️ <?= htmlspecialchars(strtr(t('est_eumelanin_combination'), ['{loci}' => implode(' + ', array_map(fn($x) => AgapornisLoci::LOCI[$x]['name'][$lang === 'ja' ? 'ja' : 'en'], $result['eumelaninCombination']))])) ?></div>
                        <?php endif; ?>
                        <?php foreach($result['loci'] as $l): ?>
<?php
    $isConfirmed = $l['isConfirmed'] ?? false;
    $alternatives = $l['alternatives'] ?? [];
    $isNarrowed = !$isConfirmed && count($alternatives) > 1;   // 確信度50: 見た目が同じ2通りまで絞れている
    $bgColor = $isConfirmed ? 'rgba(78,205,196,0.15)' : ($isNarrowed ? 'rgba(78,205,196,0.06)' : 'rgba(255,255,255,0.03)');
    $borderLeft = $isConfirmed ? '3px solid #4ecdc4' : ($isNarrowed ? '3px dashed #4ecdc4' : '3px solid #555');
    // 確定: 遺伝型、2通り: 候補を並べる、不明: "?"
    $displayGenotype = $isConfirmed ? htmlspecialchars($l['genotype'])
        : ($isNarrowed ? htmlspecialchars(implode(' / ', $alternatives)) : '?');
    $confidenceLabel = $isConfirmed ? '✓ ' . t('confirmed') : ($isNarrowed ? t('two_possible') : t('unknown'));
?>
<div style="padding:0.5rem;margin:0.25rem 0;background:<?= $bgColor ?>;border-radius:4px;border-left:<?= $borderLeft ?>;">
    <strong style="color:<?= $isConfirmed ? '#4ecdc4' : '#a5b0bb' ?>;"><?= htmlspecialchars($l['locusName'] ?? $l['locusKey'] ?? '?') ?>:</strong>
    <span style="color:<?= ($isConfirmed || $isNarrowed) ? '#e0e0e0' : '#a5b0bb' ?>;"><?= $displayGenotype ?></span>
    <span style="font-size:0.75rem;color:#a5b0bb;margin-left:0.5rem;"><?= $confidenceLabel ?></span>
</div>
<?php endforeach; ?>

                        <?= renderNotation($lang) ?>
                        <?php if (!empty($result['splitPossibilities'])):
                            // 同じ座位の変異は1行にまとめる
                            $carry = [];
                            foreach ($result['splitPossibilities'] as $s) $carry[$s['locus']][] = $s['allele']; ?>
                        <details id="est-carry" style="margin-top:.75rem;">
                            <summary><?= htmlspecialchars(t('est_carry')) ?> (<?= count($result['splitPossibilities']) ?>)</summary>
                            <ul style="margin:.5rem 0 0 1.25rem;font-size:.85rem;">
                            <?php foreach ($carry as $locus => $alleles): ?><li><?= htmlspecialchars($locus . ': ' . implode(', ', $alleles)) ?></li><?php endforeach; ?>
                            </ul>
                        </details>
                        <?php endif; ?>

                        <!-- 一族推論への誘導 -->
                        <div style="margin-top:1rem;padding:1rem;background:rgba(100,150,255,0.1);border-radius:8px;border-left:3px solid #6496ff;">
                            <strong style="color:#6496ff;">💡 <?= t('est_more_title') ?></strong>
                            <p style="font-size:.85rem;color:#b0bec5;margin-top:0.5rem;">
                                <?= htmlspecialchars(strtr(t('est_more_desc'), ['{tool}' => t('tab7')])) ?>
                            </p>
                        </div>

                        <?php if(!empty($result['notes'])): ?>
                        <div style="margin-top:1rem;padding:1rem;background:rgba(78,205,196,0.1);border-radius:8px;">
                            <strong style="color:#4ecdc4;">💡 <?= t('test_proposal') ?>:</strong>
                            <ul style="margin-top:0.5rem;">
                            <?php foreach($result['notes'] as $n): ?>
                            <li style="font-size:.85rem;color:#ccc;margin:0.3rem 0;"><?= htmlspecialchars($n) ?></li>
                            <?php endforeach; ?>
                            </ul>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php else: ?>
                    <div class="output-panel" style="margin-top:1rem;">
                        <div class="warning-box"><?= t('no_result') ?></div>
                    </div>
                    <?php endif; ?>
                <?php endif; ?>
                </div>
            </section>
        </main>
        <footer>
            <details class="footer-credits">
                <summary><?= htmlspecialchars(t('fc_title')) ?></summary>
                <div class="credits-content simple-credits">
                    <?php // 名前は、どの言語でも本人の表記のまま出す
                    foreach (['fc_concept' => '池月 事件', 'fc_novel' => '七ツ胴 かならづ', 'fc_syntax' => '鏡文字 ヌル', 'fc_structure' => '刑部 綴', 'fc_copy' => '近衛 雪子', 'fc_planning' => '呉 泥舟', 'fc_support' => 'Nathalie Devouassoux'] as $role => $name): ?>
                    <p><?= strtr(htmlspecialchars(t($role)), ['{name}' => $role === 'fc_support' ? $name : '<span lang="ja">' . $name . '</span>']) ?></p>
                    <?php endforeach; ?>
                    <p>（for translation structuring and structural derivation feedback）</p>
                    <p>⬛︎<?= htmlspecialchars(t('fc_overview_h')) ?>:</p>
                    <p><?= htmlspecialchars(t('fc_overview')) ?></p>
                    <p>⬛︎<?= htmlspecialchars(t('fc_phase_h')) ?>:</p>
                    <p><?= htmlspecialchars(t('fc_phase')) ?></p>
                </div>
            </details>
        </footer>
    </div>
    <script src="genodata.js?v=<?= filemtime(__DIR__ . '/genodata.js') ?>" onerror="scriptMissing()"></script>
    <script src="guardian.js?v=<?= filemtime(__DIR__ . '/guardian.js') ?>" onerror="scriptMissing()"></script>
    <script src="birds.js?v=<?= filemtime(__DIR__ . '/birds.js') ?>" onerror="scriptMissing()"></script>
    <script src="pedigree.js?v=<?= filemtime(__DIR__ . '/pedigree.js') ?>" onerror="scriptMissing()"></script>
    <script src="planner.js?v=<?= filemtime(__DIR__ . '/planner.js') ?>" onerror="scriptMissing()"></script>
<script>
/**
 * v7.3.15: 全件CSV出力（確率フィルタリングなし）
 * 表示中の計算と同じ条件で計算し、CSVをダウンロード
 */
async function downloadFullCSV(button) {
    button.disabled = true;   // 待つ間に押しても、同じファイルを何度も作らない
    // 画面に出ている結果と同じ条件（URL）で書き出す。計算のあとに欄を変えても、結果と CSV が食い違わない
    const params = new URLSearchParams(location.search);
    params.set('action', 'calculate_csv');

    // CSVダウンロードURL生成
    const url = 'index.php?' + params.toString();

    // 受け取ってから保存する（リンクを押すだけだと、つながらないときに何も出ない）
    try {
        const response = await fetch(url);
        if (!response.ok || !/csv/.test(response.headers.get('Content-Type') || '')) throw new Error(String(response.status));
        const href = URL.createObjectURL(await response.blob()), a = document.createElement('a');
        a.href = href;
        a.download = `breeding_${[fileWord(document.getElementById('resultParents')?.textContent.replace(/\s+/g, '')), fileStamp()].filter(Boolean).join('_')}.csv`;
        a.click();
        setTimeout(() => URL.revokeObjectURL(href), 1000);
    } catch (e) { showToast(T.download_failed, 'error'); }
    finally { button.disabled = false; }
}

</script>


    <!-- v7.3.11: showTab()はapp.jsに統合 -->
<script src="family.js?v=<?= filemtime(__DIR__ . '/family.js') ?>" onerror="scriptMissing()"></script>
<script src="app.js?v=<?= filemtime(__DIR__ . '/app.js') ?>" onerror="scriptMissing()"></script>
<script>if(typeof initLang==='function')initLang(T);</script>
</body>
</html>

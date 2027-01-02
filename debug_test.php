<?php
/**
 * Geno-Forge Debug Test Page
 * デバッグ・テスト用ページ
 *
 * 「テスト開始」ボタンをタップしてテストを実行
 * 複数の交配条件で演算結果の検証を行う
 *
 * @license CC BY-NC-SA 4.0
 */
declare(strict_types=1);

// 試験は重い計算なので、公開サーバーでは走らせない。動くのは、コマンドラインと、手元で試す PHP の簡易サーバー（php -S）に同じ機械からつないだときだけ
// 中継サーバーが同じ機械にあると、外からの依頼も 127.0.0.1 から来たように見え、中継の印（見出し）を付けない設定もある。本番のサーバー（FPM・Apache など）では、どこからの依頼でも断る
$relayed = array_filter(['HTTP_X_FORWARDED_FOR', 'HTTP_FORWARDED', 'HTTP_X_REAL_IP', 'HTTP_CF_CONNECTING_IP', 'HTTP_VIA'], fn($h) => isset($_SERVER[$h]));
if (!in_array(PHP_SAPI, ['cli', 'phpdbg'], true) && (PHP_SAPI !== 'cli-server' || $relayed || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true))) {
    http_response_code(403);
    exit('debug_test.php: local access only');
}

require_once 'page_data.php';

// テスト実行フラグ
$runTests = isset($_POST['run_tests']) || isset($_GET['run_tests']);
// 全テストは速い機械で約 15 秒、遅い機械で 70 秒以上の計算になる。PHP の標準（30 秒）では途中で 500 になるので、試験を走らせるときだけ延ばす
if ($runTests && PHP_SAPI !== 'cli') set_time_limit(300);   // コマンドでは打ち切らない（遅い機械で打ち切られると、変異検査が「誤りを検出した」と数えてしまう。2026-12-29）
$testResults = [];
$totalTests = 0;
$passedTests = 0;
$failedTests = 0;

// テストカテゴリ
$testCategories = [];

/**
 * テスト結果を記録
 */
function addTestResult(string $category, string $name, bool $passed, string $message, array &$results, int &$total, int &$pass, int &$fail, array &$categories): void {
    if (!isset($categories[$category])) {
        $categories[$category] = ['passed' => 0, 'failed' => 0, 'tests' => []];
    }
    $categories[$category]['tests'][] = [
        'name' => $name,
        'passed' => $passed,
        'message' => $message,
    ];
    if ($passed) {
        $categories[$category]['passed']++;
        $pass++;
    } else {
        $categories[$category]['failed']++;
        $fail++;
    }
    $total++;
}

/** 計算を断ったか（配合・育成計画・推定は errors、家系推定・登録は error）と、その理由 */
function refused(array $r): bool { return isset($r['error']) || !empty($r['errors']); }
function whyRefused(array $r): string { return json_encode($r['errors'] ?? $r['error'] ?? null); }

/** 全言語の辞書に、その項目の文があるか */
function inAllLanguages(string $key): bool { global $translations; return !array_filter($translations, fn($words) => ($words[$key] ?? '') === ''); }
/** 非公開の欄の値。$of は、その実物 */
function innerValue(object $of, string $name) { $p = new ReflectionProperty($of, $name); $p->setAccessible(true); return $p->getValue($of); }
/** 試し交配の助言を、先頭の座位で引く */
function testsByLocus(array $tests): array { return array_combine(array_map(fn($t) => $t['loci'][0], $tests), $tests); }
/** 育成経路の候補の鎖の比較（画面には、選んだ鎖の割合だけを出す） */
function chainsOf(string $colour): array { $pf = new PathFinder(); return inner($pf, 'evaluateChains')(inner($pf, 'chained')(AgapornisLoci::colours()[$colour]['genotype'], $colour), $colour); }
/**
 * 個体と、その父母・子（['bird' => 記録, 'mate' => 相手の記録|null, 'mateKey' => 相手の番号]。同じ番号なら同じ1羽との子）・同じ父母の兄弟姉妹の記録から、
 * 相の推定（GeneticsCalculator::phasePosterior）に渡す引数を作る。製品と同じ口（KinPhases::family）を通す
 */
function kinOf(array $bird, ?array $sire = null, ?array $dam = null, array $children = [], array $siblings = []): array
{
    $of = fn(string $id, ?array $rec, ?string $s = null, ?string $d = null) => ['id' => $id, 'sex' => $rec['sex'] ?? '', 'genotype' => $rec['genotype'] ?? [], 'observed' => $rec['phenotype'] ?? [], 'pedigree' => ['sire' => $s, 'dam' => $d]];
    $family = $siblings || $sire || $dam; $birds = ['x' => $of('x', $bird, $family ? 's' : null, $family ? 'd' : null)];
    if ($sire) $birds['s'] = $of('s', ['sex' => 'male'] + $sire);
    if ($dam) $birds['d'] = $of('d', ['sex' => 'female'] + $dam);
    foreach (array_values($siblings) as $n => $b) $birds["b$n"] = $of("b$n", $b, 's', 'd');
    $sex = GeneticsCalculator::sexToRead($bird['genotype'] ?? [], $bird['sex'] ?? null);
    foreach (array_values($children) as $n => $c) {
        $mate = isset($c['mateKey']) ? "m{$c['mateKey']}" : (isset($c['mate']) ? "n$n" : null);
        if (isset($c['mate'])) $birds[$mate] = $of($mate, ['sex' => AgapornisLoci::otherSex($sex)] + $c['mate']);
        $birds["k$n"] = $sex === 'male' ? $of("k$n", $c['bird'], 'x', $mate) : $of("k$n", $c['bird'], $mate, 'x');
    }
    return [$bird, (new KinPhases(array_values($birds)))->family('x')];
}

/**
 * 曾祖父母までを1行に書いた見本 → 問い合わせの形（1羽に、父母だけの記録）。先頭は渡した個体（同じ並び）、うしろは見本に名前の出た祖先と、名前の分からない祖先（blank）。
 * 渡した個体の父母は、その個体の行に書いたものが正しい。$more は、足した祖先に付ける欄（計画なら away）
 */
function eachBird(array $birds, array $more = []): array
{
    $out = $up = [];
    foreach (array_values($birds) as $i => $b) {
        $line = $b['pedigree'] ?? [];
        $id = fn(string $at) => $at === '' ? $b['id'] ?? "#$i" : $line[$at] ?? (array_filter(array_keys(array_filter($line)), fn($k) => $k !== $at && AgapornisLoci::isAbove($k, $at)) ? "?$i:$at" : null);
        $parents = fn(string $at) => array_filter(array_map(fn($side) => $id(AgapornisLoci::upPlace($at, $side)), array_combine(AgapornisLoci::PARENTS, AgapornisLoci::PARENTS)));
        $out[] = ['pedigree' => $parents('')] + $b;
        foreach (AgapornisLoci::ancestorPlaces() as $at) if ($id($at) !== null && $p = $parents($at)) $up['#' . $id($at)] = ($up['#' . $id($at)] ?? []) + $p;
        foreach ($up as $k => $p) foreach ($p as $side => $x) if ($x[0] === '?') foreach (AgapornisLoci::ancestorPlaces() as $at) if ('#' . $id($at) === $k && ($real = $parents($at)[$side] ?? $x)[0] !== '?') { $up[$k][$side] = $real; $up["#$real"] = ($up["#$real"] ?? []) + $up["#$x"]; }   // 別の行で、だれか分かった
    }
    foreach ($out as $i => $b) if (isset($b['id'], $up['#' . $b['id']])) { $out[$i]['pedigree'] += $up['#' . $b['id']]; $seen['#' . $b['id']] = 1; }
    foreach (array_diff_key($up, $seen ?? []) as $k => $p) $out[] = ['id' => substr($k, 1), 'pedigree' => $p, 'genotype' => []] + ($k[1] === '?' ? ['blank' => true] : []) + $more;
    return $out;
}
/** 正本の内部の計算を、検査だけが直に呼ぶ口（製品からは呼べない）。$of はクラスの名前か、その実物 */
function inner($of, string $name): callable
{
    $m = new ReflectionMethod($of, $name); $m->setAccessible(true);
    return fn(...$a) => $m->invoke(is_object($of) ? $of : null, ...$a);
}

if ($runTests) {

    // ==========================================================
    // SECTION 1: 基本クラス・定義確認
    // ==========================================================
    $cat = '基本クラス・定義';

    // Test: AgapornisLoci クラス
    $passed = class_exists('AgapornisLoci');
    addTestResult($cat, 'AgapornisLoci class exists', $passed, $passed ? 'OK' : 'Class not found', $testResults, $totalTests, $passedTests, $failedTests, $testCategories);

    // Test: LOCI定義（14座位）
    $lociCount = count(AgapornisLoci::LOCI);
    $passed = $lociCount === 14;
    addTestResult($cat, 'LOCI definition (14 loci)', $passed, "Found {$lociCount} loci", $testResults, $totalTests, $passedTests, $failedTests, $testCategories);

    // Test: colours()（310+色）
    $colorCount = count(AgapornisLoci::colours());
    $passed = $colorCount >= 310;
    addTestResult($cat, 'COLOURS (310+ colors)', $passed, "Found {$colorCount} colors", $testResults, $totalTests, $passedTests, $failedTests, $testCategories);

    // Test: 連鎖組み換え率
    $rate = AgapornisLoci::rate('cinnamon', 'ino');
    $passed = $rate === 0.03;
    addTestResult($cat, 'Recombination rate cinnamon-ino = 3%', $passed, "Rate: {$rate}", $testResults, $totalTests, $passedTests, $failedTests, $testCategories);

    // ==========================================================
    // SECTION 2: 配合結果 (GeneticsCalculator)
    // ==========================================================
    $cat = '配合結果 (GeneticsCalculator)';
    $calculator = new GeneticsCalculator();

    // Test 2-2: Lutino♂ × Green♀ → オス50%Green(split), メス50%Lutino
    // 伴性遺伝: 父(ZZ) Lutino(ino/ino) × 母(ZW) Green(+/W) → 娘は全員Lutino
    try {
        $input = ['f_mode' => 'genotype', 'm_mode' => 'genotype', 'f_ino' => 'inoino'];
        $result = $calculator->calculateOffspring($input);
        $hasError = refused($result);
        $phenotypes = $result['phenotype'] ?? [];

        $young = array_map(fn($r) => [$r['colorKey'], $r['sex'], $r['probability']], $phenotypes);
        $femaleLutino = in_array(['lutino', 'female', 0.5], $young, true); $maleGreen = in_array(['green', 'male', 0.5], $young, true);
        $passed = !$hasError && $femaleLutino && $maleGreen && count($young) === 2;
        $msg = "Female Lutino: " . ($femaleLutino ? 'Yes' : 'No') . ", Male Green(split): " . ($maleGreen ? 'Yes' : 'No');
        addTestResult($cat, 'Lutino♂ × Green♀ → Sex-linked inheritance', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'Lutino♂ × Green♀ → Sex-linked inheritance', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 2-5: 確率合計が100%になるか
    try {
        $input = ['f_mode' => 'genotype', 'm_mode' => 'genotype', 'f_parblue' => '+aq', 'f_dark' => 'Dd', 'f_violet' => 'Vv', 'f_ino' => '+ino', 'f_opaline' => '+op', 'm_parblue' => '+tq', 'm_dark' => 'Dd', 'm_opaline' => 'opW'];
        $result = $calculator->calculateOffspring($input);
        $hasError = refused($result);
        $phenotypes = $result['phenotype'] ?? [];

        $totalProb = 0;
        foreach ($phenotypes as $p) {
            $totalProb += ($p['probability'] ?? 0) * 100;
        }
        // Allow 0.2% tolerance for floating point rounding errors
        $passed = !$hasError && abs($totalProb - 100) < 0.2;
        $msg = "Total probability: " . round($totalProb, 2) . "% (expected ~100%, tolerance 0.2%)";
        addTestResult($cat, 'Complex cross: probability sum = 100%', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'Complex cross: probability sum = 100%', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 2-6: エッジケース - 空の入力
    try {
        $input = [];
        $result = $calculator->calculateOffspring($input);
        // 欄が1つも無い入力は、全座位が野生型の親どうしとして計算する: 子は雌雄半々のグリーンだけ（和は 1）
        $passed = !refused($result)
            && array_map(fn($r) => [$r['colorKey'], $r['sex'], $r['probability']], $result['phenotype'] ?? []) === [['green', 'male', 0.5], ['green', 'female', 0.5]];
        $msg = refused($result) ? 'Error handled: ' . whyRefused($result) : "OK - Handled empty input";
        addTestResult($cat, 'Edge case: empty input handling', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'Edge case: empty input handling', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // ==========================================================
    // SECTION 3: 目標プランナー (PathFinder)
    // ==========================================================
    $cat = '目標プランナー (PathFinder)';
    $pathfinder = new PathFinder();

    // Test 3-1: 野生型（Green）への経路
    try {
        $result = $pathfinder->findPath('green', false);
        $hasError = refused($result);
        $hasSteps = !empty($result['scenario']['phases']);
        $passed = !$hasError && $hasSteps;
        $msg = $hasError ? 'Error: ' . whyRefused($result) : "Steps: " . count($result['scenario']['phases'] ?? []);
        addTestResult($cat, 'PathFinder: Green (wild type)', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'PathFinder: Green (wild type)', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 3-2: Lutino への経路
    try {
        $result = $pathfinder->findPath('lutino', false);
        $hasError = refused($result);
        $hasSteps = !empty($result['scenario']['phases']);
        $minGen = $result['minGenerations'] ?? 0;
        $passed = !$hasError && $hasSteps && $minGen >= 1;
        $msg = "Min generations: {$minGen}, Steps: " . count($result['scenario']['phases'] ?? []);
        addTestResult($cat, 'PathFinder: Lutino', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'PathFinder: Lutino', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 3-3: Pure White（複合）への経路
    try {
        $result = $pathfinder->findPath('pure_white', false);
        $hasError = refused($result);
        $hasSteps = !empty($result['scenario']['phases']);
        $passed = !$hasError && $hasSteps;
        $msg = $hasError ? 'Error: ' . whyRefused($result) : "Min gen: " . ($result['minGenerations'] ?? '?');
        addTestResult($cat, 'PathFinder: Pure White (complex)', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'PathFinder: Pure White (complex)', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 3-5: 存在しない目標色
    try {
        $result = $pathfinder->findPath('nonexistent_color_xyz', false);
        $hasError = refused($result);
        $passed = $hasError; // エラーが返されるべき
        $msg = $hasError ? "Correctly returned error" : "Should have returned error";
        addTestResult($cat, 'PathFinder: Invalid target → error', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'PathFinder: Invalid target → error', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // ==========================================================
    // SECTION 4: 一族推論 (FamilyEstimatorV3)
    // ==========================================================
    $cat = '一族推論 (FamilyEstimatorV3)';
    $familyEstimator = new FamilyEstimatorV3();

    // Test 4-1: 基本的な家系推論
    try {
        $familyMap = [
            'sire' => [
                'sex' => 'male',
                'phenotype' => ['baseColor' => 'green'],
                'genotype' => [],
            ],
            'dam' => [
                'sex' => 'female',
                'phenotype' => ['baseColor' => 'lutino'],
                'genotype' => [],
            ],
            'offspring' => [
                [
                    'sex' => 'male',
                    'phenotype' => ['baseColor' => 'green'],
                    'genotype' => [],
                ],
            ],
        ];
        $result = $familyEstimator->estimate($familyMap, 'offspring_0');
        $hasError = refused($result);
        $hasLoci = isset($result['loci']) && !empty($result['loci']);
        $passed = !$hasError && $hasLoci;
        $msg = $hasError ? 'Error: ' . whyRefused($result) : "Loci analyzed: " . count($result['loci'] ?? []);
        addTestResult($cat, 'FamilyEstimator: Basic inference', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'FamilyEstimator: Basic inference', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 4-3: 不完全な家系データ（親なし）
    try {
        $familyMap = [
            'offspring' => [
                [
                    'sex' => 'male',
                    'phenotype' => ['baseColor' => 'green'],
                    'genotype' => [],
                ],
            ],
        ];
        $result = $familyEstimator->estimate($familyMap, 'offspring_0');
        // 親も兄弟もいないグリーンのオス: 創始個体の事前分布（アレルは等しい頻度）を「見た目がグリーン」で絞った手計算になる。
        // パーブルー（+・aq・tq）は ++ 1 : +aq 2 : +tq 2 ＝ 20 / 40 / 40、2アレルの劣性の座位は ++ 1 : ヘテロ 2 ＝ 33.3 / 66.7
        $by = [];
        foreach ($result['loci'] ?? [] as $row) foreach ($row['candidates'] as $c) $by[$row['locusKey']][] = $c['percent'];
        $passed = !refused($result) && ($by['parblue'] ?? null) === ['40.0', '40.0', '20.0'] && ($by['dilute'] ?? null) === ['66.7', '33.3'];
        $msg = refused($result) ? 'Error: ' . whyRefused($result) : 'parblue ' . implode('/', $by['parblue'] ?? []) . ', dilute ' . implode('/', $by['dilute'] ?? []);
        addTestResult($cat, 'FamilyEstimator: Partial family data', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'FamilyEstimator: Partial family data', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 4-4: 存在しないターゲット位置
    try {
        $familyMap = [
            'sire' => ['sex' => 'male', 'phenotype' => []],
        ];
        try { $familyEstimator->estimate($familyMap, 'nonexistent_position'); $passed = false; } catch (InvalidArgumentException $e) { $passed = true; }
        addTestResult($cat, 'FamilyEstimator: Invalid position → error', $passed, $passed ? 'Refused' : 'Should have been refused', $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'FamilyEstimator: Invalid position → error', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // ==========================================================
    // SECTION 5: 遺伝型推定 (GenotypeEstimator)
    // ==========================================================
    $cat = '遺伝型推定 (GenotypeEstimator)';
    $estimator = new GenotypeEstimator();

    // ==========================================================
    // SECTION 6: 表現型解決 (resolveColor)
    // ==========================================================
    $cat = '表現型解決 (resolveColor)';

    // Test 6-1: Green
    try {
        $genotype = ['parblue' => '++', 'dark' => 'dd', 'violet' => 'vv', 'ino' => '++', 'opaline' => '++', 'cinnamon' => '++', 'fallow_pale' => '++', 'fallow_bronze' => '++', 'pied_dom' => '++', 'pied_rec' => '++', 'dilute' => '++', 'edged' => '++', 'orangeface' => '++', 'pale_headed' => '++'];
        $result = AgapornisLoci::resolveColor($genotype);
        $key = is_array($result) ? ($result['key'] ?? '') : $result;
        $passed = $key === 'green';
        $msg = "Resolved: {$key}";
        addTestResult($cat, 'resolveColor: Green genotype', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'resolveColor: Green genotype', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 6-2: Olive (DD)
    try {
        $genotype = ['parblue' => '++', 'dark' => 'DD', 'violet' => 'vv', 'ino' => '++', 'opaline' => '++', 'cinnamon' => '++', 'fallow_pale' => '++', 'fallow_bronze' => '++', 'pied_dom' => '++', 'pied_rec' => '++', 'dilute' => '++', 'edged' => '++', 'orangeface' => '++', 'pale_headed' => '++'];
        $result = AgapornisLoci::resolveColor($genotype);
        $key = is_array($result) ? ($result['key'] ?? '') : $result;
        $passed = $key === 'olive';
        $msg = "Resolved: {$key}";
        addTestResult($cat, 'resolveColor: Olive (DD)', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'resolveColor: Olive (DD)', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 6-3: Violet Aqua
    try {
        $genotype = ['parblue' => 'aqaq', 'dark' => 'Dd', 'violet' => 'Vv', 'ino' => '++', 'opaline' => '++', 'cinnamon' => '++', 'fallow_pale' => '++', 'fallow_bronze' => '++', 'pied_dom' => '++', 'pied_rec' => '++', 'dilute' => '++', 'edged' => '++', 'orangeface' => '++', 'pale_headed' => '++'];
        $result = AgapornisLoci::resolveColor($genotype);
        $key = is_array($result) ? ($result['key'] ?? '') : $result;
        $passed = strpos($key, 'violet') !== false;
        $msg = "Resolved: {$key}";
        addTestResult($cat, 'resolveColor: Violet Aqua', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'resolveColor: Violet Aqua', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // ==========================================================
    // SECTION 8: 310+色の全定義テスト
    // ==========================================================
    $cat = '全色定義検証 (310+ colors)';

    // Test 8-1: 全colours()がresolveColorで正しく解決されるか
    try {
        $colorDefs = AgapornisLoci::colours();
        $colorCount = count($colorDefs);
        $passedColors = 0;
        $failedColors = [];

        foreach ($colorDefs as $key => $def) {
            $genotype = $def['genotype'];
            // 必要な座位にデフォルト値を追加
            $fullGenotype = array_merge([
                'parblue' => '++', 'dark' => 'dd', 'violet' => 'vv',
                'ino' => '++', 'opaline' => '++', 'cinnamon' => '++',
                'fallow_pale' => '++', 'fallow_bronze' => '++',
                'pied_dom' => '++', 'pied_rec' => '++',
                'dilute' => '++', 'edged' => '++',
                'orangeface' => '++', 'pale_headed' => '++'
            ], $genotype);

            $resolved = AgapornisLoci::resolveColor($fullGenotype);
            $resolvedKey = $resolved['key'] ?? null;

            if ($resolvedKey === $key) {
                $passedColors++;
            } else {
                $failedColors[] = "{$key} → {$resolvedKey}";
            }
        }

        $passed = $passedColors === $colorCount;
        $msg = "Passed: {$passedColors}/{$colorCount}";
        if (!$passed && count($failedColors) <= 5) {
            $msg .= " | Failed: " . implode(', ', array_slice($failedColors, 0, 5));
        }
        addTestResult($cat, "All {$colorCount} color definitions resolve correctly", $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'All color definitions resolve correctly', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 8-2: 色カテゴリの網羅性
    try {
        $categories = [];
        foreach (AgapornisLoci::colours() as $key => $def) {
            $cat_name = $def['category'] ?? 'uncategorized';
            if (!isset($categories[$cat_name])) {
                $categories[$cat_name] = 0;
            }
            $categories[$cat_name]++;
        }
        $catCount = count($categories);
        $passed = $catCount >= 10; // 最低10カテゴリ以上
        $msg = "Categories: {$catCount} | Largest: " . max($categories) . " colors";
        addTestResult($cat, 'Color category coverage', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'Color category coverage', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 8-3: 目の色定義の整合性
    try {
        $eyeStats = ['black' => 0, 'red' => 0, 'other' => 0];
        $invalidEyes = [];
        foreach (AgapornisLoci::colours() as $key => $def) {
            $eye = $def['eye'] ?? 'missing';
            if ($eye === 'black') {
                $eyeStats['black']++;
            } elseif ($eye === 'red') {
                $eyeStats['red']++;
            } else {
                $eyeStats['other']++;
                $invalidEyes[] = $key;
            }
        }
        $passed = $eyeStats['other'] === 0;
        $msg = "Black: {$eyeStats['black']}, Red: {$eyeStats['red']}";
        if (!$passed) {
            $msg .= " | Invalid: " . implode(', ', array_slice($invalidEyes, 0, 3));
        }
        addTestResult($cat, 'Eye color consistency', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'Eye color consistency', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 8-4: 日英翻訳の完全性
    try {
        $missingJa = 0;
        $missingEn = 0;
        foreach (AgapornisLoci::colours() as $key => $def) {
            if (empty($def['ja'])) $missingJa++;
            if (empty($def['en'])) $missingEn++;
        }
        $passed = $missingJa === 0 && $missingEn === 0;
        $msg = "Missing JA: {$missingJa}, Missing EN: {$missingEn}";
        addTestResult($cat, 'All colors have JA/EN names', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'All colors have JA/EN names', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // ==========================================================
    // SECTION 9: 連鎖遺伝 Cis/Trans相テスト
    // ==========================================================
    $cat = '連鎖遺伝 Cis/Trans検証';
    $calculator = new GeneticsCalculator();

    // Test 9-1: Cis相での連鎖 (cinnamon-ino 3%組み換え)
    // Cis: [cin-ino] / [+-+] オスは cin と ino が同じ染色体上
    try {
        // 父: Cis配置 (cin と ino が同じZ染色体上)
        // calculateOffspringにphase情報を渡す方法を確認
        // Cis: cin-ino on same Z（以前は f_phase という無い欄名で、指定が無視されていた）
        $input = ['f_mode' => 'genotype', 'm_mode' => 'genotype', 'f_ino' => '+ino', 'f_cinnamon' => '+cin', 'f_z_phase' => 'cis'];
        $result = $calculator->calculateOffspring($input);
        $phenotypes = $result['phenotype'] ?? [];

        // Cis配置からは Lacewing(cin+ino) が高確率で出る（97%親型）
        // 娘の Z は父から: cin–ino の組換え率 3% なので、2つとも持つ娘は 97% / 2 = 48.5%（子全体の 24.25%）。相が不明なら平均の 12.5% になる
        $lacewing = array_sum(array_column(array_filter($phenotypes, fn($p) => $p['colorKey'] === 'cinnamon_ino_green'), 'probability'));
        $passed = !refused($result) && abs($lacewing - 0.2425) < 1e-9;
        $msg = "Cis phase: Lacewing={$lacewing}";
        addTestResult($cat, 'Cis phase linkage produces results', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'Cis phase linkage produces results', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 9-2: 組み換え率の定義確認
    try {
        $rates = AgapornisLoci::RECOMBINATION_RATES;
        $cinIno = $rates['cinnamon-ino'] ?? null;
        $inoOp = $rates['ino-opaline'] ?? null;
        $darkPb = $rates['dark-parblue'] ?? null;

        $passed = $cinIno === 0.03 && $inoOp === 0.30 && $darkPb === 0.14;
        $msg = "cin-ino: " . ($cinIno * 100) . "%, ino-op: " . ($inoOp * 100) . "%, dark-pb: " . ($darkPb * 100) . "%";
        addTestResult($cat, 'Recombination rates defined correctly', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'Recombination rates defined correctly', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 9-3: 連鎖グループ定義
    try {
        $groups = AgapornisLoci::LINKAGE_GROUPS;
        $zLinked = $groups['Z_linked']['loci'] ?? [];
        $autosomal = $groups['autosomal_1']['loci'] ?? [];

        $hasZLinked = in_array('cinnamon', $zLinked) && in_array('ino', $zLinked) && in_array('opaline', $zLinked);
        $hasAutosomal = in_array('dark', $autosomal) && in_array('parblue', $autosomal);

        $passed = $hasZLinked && $hasAutosomal;
        $msg = "Z-linked: " . implode(',', $zLinked) . " | Autosomal: " . implode(',', $autosomal);
        addTestResult($cat, 'Linkage groups defined correctly', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'Linkage groups defined correctly', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 9-4: Dark-Parblue 連鎖 (14%組み換え)
    try {
        // DarkGreen(Dd) + Aqua(aqaq) split → 子の確率分布テスト
        $input = ['f_mode' => 'genotype', 'm_mode' => 'genotype', 'f_parblue' => '+aq', 'f_dark' => 'Dd', 'm_parblue' => '+aq', 'm_dark' => 'Dd'];
        $result = $calculator->calculateOffspring($input);
        $phenotypes = $result['phenotype'] ?? [];

        // 連鎖により、dark+green と light+aqua の組み合わせが親型として高頻度
        $totalProb = 0;
        foreach ($phenotypes as $p) {
            $totalProb += ($p['probability'] ?? 0) * 100;
        }

        $passed = !refused($result) && abs($totalProb - 100) < 0.5;
        $msg = "Results: " . count($phenotypes) . " phenotypes, Total: " . round($totalProb, 2) . "%";
        addTestResult($cat, 'Dark-Parblue linkage calculation', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'Dark-Parblue linkage calculation', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // ==========================================================
    // SECTION 11: 一覧に無い色の名前
    // ==========================================================
    $cat = '一覧に無い色の名前';

    // Test 11-1・11-6: 色の一覧に無い組み合わせは、キーが無く、部品から作った名前になる
    foreach ([['Opaline Violet Creamino', ['parblue' => 'aqaq', 'dark' => 'Dd', 'violet' => 'Vv', 'ino' => 'inoino', 'opaline' => 'opop', 'pied_dom' => 'Pi+']],
        ['Opaline Violet Dominant Pied Cinnamon Yellowfaced Seagreen Dark', ['parblue' => 'tqaq', 'dark' => 'Dd', 'violet' => 'Vv', 'opaline' => 'opop', 'cinnamon' => 'cincin', 'pied_dom' => 'Pi+', 'orangeface' => 'ofof']]] as [$want, $genotype]) {
        $result = AgapornisLoci::resolveColor($genotype);
        addTestResult($cat, "A combination outside the list is named from its parts: $want", $result['key'] === null && $result['en'] === $want, 'Key: ' . ($result['key'] ?? 'null') . ", Name: {$result['en']}", $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 11-2: generateColorName関数のテスト
    try {
        $genotype = [
            'parblue' => 'tqtq', 'dark' => 'DD',
            'opaline' => 'opop', 'cinnamon' => 'cincin',
            'ino' => '++', 'violet' => 'vv',
            'pied_dom' => '++', 'pied_rec' => 'pipi',
        ];
        $result = inner('AgapornisLoci', 'generateColorName')($genotype);

        $hasJa = !empty($result['ja']);
        $hasEn = !empty($result['en']);
        $hasEye = !empty($result['eye']);

        $passed = $hasJa && $hasEn && $hasEye;
        $msg = "JA: {$result['ja']}, EN: {$result['en']}, Eye: {$result['eye']}";
        addTestResult($cat, 'generateColorName produces valid output', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'generateColorName produces valid output', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 11-3: INO系の動的生成（目の色がredになるか）
    try {
        $genotype = [
            'parblue' => 'aqaq', 'dark' => 'Dd',
            'ino' => 'inoino', 'opaline' => 'opop',
            'cinnamon' => '++', 'violet' => 'Vv',
        ];
        $result = inner('AgapornisLoci', 'generateColorName')($genotype);

        $passed = $result['eye'] === 'red';
        $msg = "Eye color: {$result['eye']} (expected: red for INO)";
        addTestResult($cat, 'INO dynamic generation has red eye', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'INO dynamic generation has red eye', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 11-4: Fallow系の動的生成（目の色がredになるか）
    try {
        $genotype = [
            'parblue' => '++', 'dark' => 'dd',
            'ino' => '++', 'opaline' => 'opop',
            'cinnamon' => 'cincin', 'violet' => 'vv',
            'fallow_pale' => 'flpflp',
        ];
        $result = inner('AgapornisLoci', 'generateColorName')($genotype);

        $passed = $result['eye'] === 'red';
        $msg = "Eye color: {$result['eye']} (expected: red for Fallow)";
        addTestResult($cat, 'Fallow dynamic generation has red eye', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'Fallow dynamic generation has red eye', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 11-5: Parblue系の基底色解決
    try {
        $parblueTests = [
            ['parblue' => '++', 'dark' => 'dd', 'expected' => 'Green'],
            ['parblue' => 'aqaq', 'dark' => 'dd', 'expected' => 'Aqua'],
            ['parblue' => 'tqtq', 'dark' => 'dd', 'expected' => 'Turquoise'],
            ['parblue' => 'tqaq', 'dark' => 'dd', 'expected' => 'Seagreen'],
            ['parblue' => '++', 'dark' => 'Dd', 'expected' => 'Dark Green'],
            ['parblue' => '++', 'dark' => 'DD', 'expected' => 'Olive'],
        ];

        $passedCount = 0;
        $failedItems = [];
        foreach ($parblueTests as $test) {
            $genotype = ['parblue' => $test['parblue'], 'dark' => $test['dark'], 'ino' => '++'];
            $result = inner('AgapornisLoci', 'generateColorName')($genotype);
            if (stripos($result['en'], $test['expected']) !== false) {
                $passedCount++;
            } else {
                $failedItems[] = "{$test['expected']} got {$result['en']}";
            }
        }

        $passed = $passedCount === count($parblueTests);
        $msg = "Passed: {$passedCount}/" . count($parblueTests);
        if (!$passed) {
            $msg .= " | Failed: " . implode(', ', $failedItems);
        }
        addTestResult($cat, 'Parblue base color resolution', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'Parblue base color resolution', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // ==========================================================
    // SECTION 12: 配合結果の確率整合性テスト
    // ==========================================================
    $cat = '確率整合性 (Probability)';

    // Test 12-1: 複数の複雑な交配で確率合計が100%になるか
    try {
        $testCases = [
            ['name' => 'Het×Het', 'f_ino' => '+ino', 'm_ino' => '+W'],
            ['name' => 'Parblue mix', 'f_parblue' => '+aq', 'm_parblue' => '+tq'],
            ['name' => 'Dark×Dark', 'f_dark' => 'Dd', 'm_dark' => 'Dd'],
        ];

        $allPassed = true;
        $results = [];
        foreach ($testCases as $case) {
            $input = ['f_mode' => 'genotype', 'm_mode' => 'genotype', 'f_parblue' => $case['f_parblue'] ?? '++', 'f_dark' => $case['f_dark'] ?? 'dd', 'f_ino' => $case['f_ino'] ?? '++', 'm_parblue' => $case['m_parblue'] ?? '++', 'm_dark' => $case['m_dark'] ?? 'dd', 'm_ino' => $case['m_ino'] ?? '+W'];
            $result = $calculator->calculateOffspring($input);
            $total = 0;
            foreach (($result['phenotype'] ?? []) as $p) {
                $total += ($p['probability'] ?? 0) * 100;
            }
            $ok = abs($total - 100) < 0.5;
            $results[] = "{$case['name']}: " . round($total, 2) . "%";
            if (!$ok) $allPassed = false;
        }

        addTestResult($cat, 'Multiple crosses sum to 100%', $allPassed, implode(' | ', $results), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'Multiple crosses sum to 100%', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 12-2: 14座位を含む複雑な交配（中程度のヘテロ接合数）
    // 注: 全座位がヘテロ接合だと確率が0.01%未満でフィルタリングされる
    try {
        // 5座位をヘテロ接合（現実的な複雑度）
        $input = ['f_mode' => 'genotype', 'm_mode' => 'genotype', 'f_parblue' => '+aq', 'f_dark' => 'Dd', 'f_violet' => 'Vv', 'f_ino' => '+ino', 'f_pied_dom' => 'Pi+', 'm_parblue' => '+tq'];
        $result = $calculator->calculateOffspring($input);
        $phenotypes = $result['phenotype'] ?? [];
        $total = 0;
        foreach ($phenotypes as $p) {
            $total += ($p['probability'] ?? 0) * 100;
        }

        $passed = !refused($result) && abs($total - 100) < 1.0 && count($phenotypes) > 0;
        $msg = "Moderate complexity: " . count($phenotypes) . " phenotypes, Total: " . round($total, 2) . "%";
        addTestResult($cat, '14-loci moderate complexity cross', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, '14-loci moderate complexity cross', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // ==========================================================
    // SECTION 13: 統合テスト - 入力形式互換性
    // ==========================================================
    $cat = '統合: 入力形式互換性';
    $calculator = new GeneticsCalculator();

    // Test 13-1: 座位の欄（f_opaline, f_cinnamon）での計算
    try {
        $input = ['f_mode' => 'genotype', 'm_mode' => 'genotype', 'f_opaline' => 'opop'];
        $result = $calculator->calculateOffspring($input);
        $phenotypes = $result['phenotype'] ?? [];
        // 父だけがオパーリン: 娘は全部オパーリン、息子は全部スプリットのグリーン
        $young = array_map(fn($r) => [$r['colorKey'], $r['sex'], $r['probability']], $phenotypes);
        $hasOpaline = count($young) === 2 && in_array(['opaline_green', 'female', 0.5], $young, true) && in_array(['green', 'male', 0.5], $young, true);
        $passed = !refused($result) && $hasOpaline;
        $msg = "Locus fields: Opaline detected = " . ($hasOpaline ? 'Yes' : 'No');
        addTestResult($cat, 'Sex-linked cross from the locus fields (f_opaline, f_cinnamon)', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'Sex-linked cross from the locus fields (f_opaline, f_cinnamon)', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // ==========================================================
    // SECTION 14: 統合テスト - infer.php API
    // ==========================================================
    $cat = '統合: infer.php API';

    // Test 14-1: 家系図の推定。infer.php と同じ受け口に、画面と同じ形で聞く
    try {
        $bird = fn(string $at, string $sex, string $colour): array => ['position' => $at, 'sex' => $sex, 'observed' => ['baseColor' => $colour], 'genotype' => []];
        $result = Api::answer(['action' => 'infer', 'target' => 'sire', 'birds' => [$bird('sire', 'male', 'green'), $bird('dam', 'female', 'lutino'), $bird('offspring_0', 'male', 'green')]]);
        $passed = array_keys($result) === ['loci', 'linkage', 'testBreedings', 'inputIssues', 'clashing', 'lookless', 'confidence'] && array_column($result['loci'], 'locusKey') === array_keys(AgapornisLoci::LOCI)
            && !array_filter($result['loci'], fn($l) => empty($l['candidates']));
        addTestResult($cat, 'Api: infer', $passed, 'Loci: ' . count($result['loci']), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'Api: infer', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 14-2: レガシー色名マッピング（infer.php互換）
    try {
        // infer.php が使う本番の関数を呼ぶ（以前は、対応表をこのテストの中に写して照合していて、本番の表の誤り（pale-headed の変換先が正本に無い）に気づけなかった）
        $legacyMap = [
            'opaline-green' => 'opaline_green', 'Opaline Aqua' => 'opaline_aqua', 'Green' => 'green', 'AQUA' => 'aqua', 'Turquoise' => 'turquoise',
            'Lutino' => 'lutino', 'Creamino' => 'creamino', 'pale-headed' => 'pale-headed', 'normal' => 'green', 'wildtype' => 'green', 'WG' => 'green',
            // 正本のキーはそのまま。空（未入力）・知らない名前は、グリーンに読み替えない
            'opaline_green' => 'opaline_green', '' => '', 'no such colour' => 'no such colour',
        ];
        $allMapped = true;
        $failedMaps = [];
        foreach ($legacyMap as $legacy => $expected) {
            $mapped = AgapornisLoci::colorKeyFromName((string)$legacy);
            if ($mapped !== $expected) {
                $allMapped = false;
                $failedMaps[] = "{$legacy} → {$mapped} (expected {$expected})";
            }
        }
        $passed = $allMapped;
        $msg = $allMapped ? "All legacy names mapped correctly" : "Failed: " . implode(', ', $failedMaps);
        addTestResult($cat, 'Legacy color name mapping', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'Legacy color name mapping', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 14-3: 整合性チェックAPI（checkConsistency）。羽色しか分からない親は、隠れたスプリットを持ちうる
    try {
        $calculator = new GeneticsCalculator();
        $b = fn(string $sex, string $colour, array $geno = []) => ['sex' => $sex, 'phenotype' => ['baseColor' => $colour], 'genotype' => $geno];
        $ok = (new FamilyEstimatorV3())->checkOffspringConsistency($b('male', 'green'), $b('female', 'green'), $b('male', 'aqua'));
        $ng = (new FamilyEstimatorV3())->checkOffspringConsistency($b('male', 'aqua'), $b('female', 'aqua'), $b('male', 'green'));
        $passed = $ok['consistent'] === true && $ng['consistent'] === false && $ng['loci'] === ['parblue'];
        $msg = 'green x green -> aqua: ' . json_encode($ok['consistent']) . ', aqua x aqua -> green: ' . json_encode($ng['consistent']) . ' ' . json_encode($ng['loci']);
        addTestResult($cat, 'checkOffspringConsistency API', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'checkOffspringConsistency API', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 14-4: きょうだいの確かめは、子の数で答えが変わらない（以前は31羽目からの矛盾を、画面が黙って送らなかった）
    try {
        $b = fn(string $colour, string $sex) => ['sex' => $sex, 'phenotype' => ['baseColor' => $colour], 'genotype' => []];
        $brood = fn(int $n) => (new FamilyEstimatorV3())->checkBroodConsistency($b('green', 'male'), $b('green', 'female'),
            array_merge([$b('aqua', 'male')], array_map(fn($i) => $b('green', $i % 2 ? 'male' : 'female'), $n ? range(1, $n) : []), [$b('turquoise', 'male')]));
        $got = array_map($brood, [0, 28, 29, 300]);
        addTestResult($cat, 'checkBroodConsistency: a clash is found however many chicks stand before it', $got === array_fill(0, 4, ['parblue']), json_encode($got), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'checkBroodConsistency: a clash is found however many chicks stand before it', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // ==========================================================
    // SECTION 15: 統合テスト - SSOT定数整合性
    // ==========================================================
    $cat = '統合: SSOT定数整合性';

    // Test 15-1: LOCI定義の完全性（14座位）
    try {
        $loci = AgapornisLoci::LOCI;
        $requiredLoci = ['parblue', 'dark', 'violet', 'fallow_pale', 'fallow_bronze', 'pied_dom', 'pied_rec', 'dilute', 'edged', 'orangeface', 'pale_headed', 'ino', 'opaline', 'cinnamon'];
        $missingLoci = [];
        foreach ($requiredLoci as $l) {
            if (!isset($loci[$l])) $missingLoci[] = $l;
        }
        $passed = count($missingLoci) === 0 && count($loci) === 14;
        $msg = "LOCI count: " . count($loci) . ", Missing: " . (count($missingLoci) > 0 ? implode(', ', $missingLoci) : 'None');
        addTestResult($cat, 'LOCI definition completeness (14 loci)', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'LOCI definition completeness (14 loci)', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 15-2: 座位別翻訳ラベル完全性
    try {
        $loci = AgapornisLoci::LOCI;
        $missingLabels = [];
        foreach ($loci as $key => $def) {
            if (empty($def['name']['ja'])) $missingLabels[] = "{$key}:ja";
            if (empty($def['name']['en'])) $missingLabels[] = "{$key}:en";
        }
        $passed = count($missingLabels) === 0;
        $msg = count($missingLabels) === 0 ? "All loci have JA/EN labels" : "Missing: " . implode(', ', array_slice($missingLabels, 0, 5));
        addTestResult($cat, 'LOCI labels (JA/EN)', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'LOCI labels (JA/EN)', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 15-3: 連鎖グループ定義の整合性
    try {
        $groups = AgapornisLoci::LINKAGE_GROUPS;
        $zLinked = $groups['Z_linked']['loci'] ?? [];
        $autosomal1 = $groups['autosomal_1']['loci'] ?? [];

        $expectedZLinked = ['cinnamon', 'ino', 'opaline'];
        $expectedAutosomal = ['dark', 'parblue'];

        $zOk = count(array_diff($expectedZLinked, $zLinked)) === 0;
        $aOk = count(array_diff($expectedAutosomal, $autosomal1)) === 0;

        $passed = $zOk && $aOk;
        $msg = "Z-linked: " . implode(',', $zLinked) . " | Autosomal: " . implode(',', $autosomal1);
        addTestResult($cat, 'LINKAGE_GROUPS integrity', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'LINKAGE_GROUPS integrity', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 15-4: colours() → LOCI キー参照整合性
    try {
        $colors = AgapornisLoci::colours();
        $lociKeys = array_keys(AgapornisLoci::LOCI);
        $invalidRefs = [];

        foreach ($colors as $colorKey => $colorDef) {
            $genotype = $colorDef['genotype'] ?? [];
            foreach (array_keys($genotype) as $locusRef) {
                if (!in_array($locusRef, $lociKeys)) {
                    $invalidRefs[] = "{$colorKey}:{$locusRef}";
                }
            }
        }
        $passed = count($invalidRefs) === 0;
        $msg = count($invalidRefs) === 0 ? "All genotype refs valid" : "Invalid: " . implode(', ', array_slice($invalidRefs, 0, 5));
        addTestResult($cat, 'COLOURS → LOCI reference', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'COLOURS → LOCI reference', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 15-5: labels()関数の出力整合性
    try {
        $labelsJa = AgapornisLoci::labels('ja');
        $labelsEn = AgapornisLoci::labels('en');
        $colors = AgapornisLoci::colours();

        $missingJa = 0;
        $missingEn = 0;
        foreach (array_keys($colors) as $key) {
            if (!isset($labelsJa[$key])) $missingJa++;
            if (!isset($labelsEn[$key])) $missingEn++;
        }

        $passed = $missingJa === 0 && $missingEn === 0;
        $msg = "Labels JA: " . count($labelsJa) . ", EN: " . count($labelsEn) . ", Missing JA: {$missingJa}, EN: {$missingEn}";
        addTestResult($cat, 'labels() function coverage', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'labels() function coverage', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // ==========================================================
    // SECTION 16: 統合テスト - UI入力シミュレーション
    // ==========================================================
    $cat = '統合: UI入力シミュレーション';
    $calculator = new GeneticsCalculator();

    // Test 16-1: index.php形式のフォーム入力（実際のUI入力形式）
    try {
        // index.phpのフォームから送信される実際の形式
        $formInput = ['f_mode' => 'genotype', 'm_mode' => 'genotype', 'f_dark' => 'Dd', 'f_violet' => 'Vv', 'f_ino' => '+ino', 'm_parblue' => 'aqaq'];
        $result = $calculator->calculateOffspring($formInput);
        $phenotypes = $result['phenotype'] ?? [];
        $totalProb = 0;
        foreach ($phenotypes as $p) {
            $totalProb += ($p['probability'] ?? 0) * 100;
        }
        $passed = !refused($result) && abs($totalProb - 100) < 0.5 && count($phenotypes) > 0;
        $msg = "index.php form: " . count($phenotypes) . " phenotypes, Total: " . round($totalProb, 2) . "%";
        addTestResult($cat, 'index.php form input format', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'index.php form input format', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 16-2: fromdbモード（データベースからの読み込み）
    try {
        $dbInput = [
            'f_mode' => 'fromdb',
            'm_mode' => 'fromdb',
            'f_db_genotype' => json_encode([
                'parblue' => '++',
                'dark' => 'dd',
                'violet' => 'vv',
                'ino' => '++',
                'opaline' => 'opop',
                'cinnamon' => '++',
                'fallow_pale' => '++',
                'fallow_bronze' => '++',
                'pied_dom' => '++',
                'pied_rec' => '++',
                'dilute' => '++',
                'edged' => '++',
                'orangeface' => '++',
                'pale_headed' => '++',
                'unknown_loci' => [],
            ]),
            'm_db_genotype' => json_encode([
                'parblue' => '++',
                'dark' => 'dd',
                'violet' => 'vv',
                'ino' => '+W',
                'opaline' => '+W',
                'cinnamon' => '+W',
                'fallow_pale' => '++',
                'fallow_bronze' => '++',
                'pied_dom' => '++',
                'pied_rec' => '++',
                'dilute' => '++',
                'edged' => '++',
                'orangeface' => '++',
                'pale_headed' => '++',
                'unknown_loci' => [],
            ]),
        ];
        $result = $calculator->calculateOffspring($dbInput);
        $phenotypes = $result['phenotype'] ?? [];
        // 父だけがオパーリン: 娘は全部オパーリン、息子は全部スプリットのグリーン
        $young = array_map(fn($r) => [$r['colorKey'], $r['sex'], $r['probability']], $phenotypes);
        $hasOpaline = count($young) === 2 && in_array(['opaline_green', 'female', 0.5], $young, true) && in_array(['green', 'male', 0.5], $young, true);
        $passed = !refused($result) && $hasOpaline;
        $msg = "fromdb mode: Opaline detected = " . ($hasOpaline ? 'Yes' : 'No') . ", " . count($phenotypes) . " phenotypes";
        addTestResult($cat, 'fromdb mode (JSON genotype)', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'fromdb mode (JSON genotype)', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 16-3: phenotypeモード（表現型からの推定）
    try {
        $phenoInput = [
            'f_mode' => 'phenotype',
            'm_mode' => 'phenotype',
            'f_baseColor' => 'lutino',
            'f_darkness' => 'none',
            'm_baseColor' => 'green',
            'm_darkness' => 'none',
        ];
        $result = $calculator->calculateOffspring($phenoInput);
        $phenotypes = $result['phenotype'] ?? [];

        // ルチノーのオス × グリーンのメス → 息子は全員グリーン、娘は全員ルチノー
        $got = array_map(fn($p) => [$p['name']['en'], $p['sex'], round($p['probability'], 9)], $phenotypes); sort($got);
        $passed = !refused($result) && $got === [['Green', 'male', 0.5], ['Lutino', 'female', 0.5]];
        $msg = 'phenotype mode: ' . json_encode($got);
        addTestResult($cat, 'phenotype mode (estimation)', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'phenotype mode (estimation)', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // ==========================================================
    // SECTION 17: 統合テスト - 出力形式整合性
    // ==========================================================
    $cat = '統合: 出力形式整合性';

    // Test 17-1: 出力に必要なフィールドが含まれているか
    try {
        $input = ['f_mode' => 'genotype', 'm_mode' => 'genotype'];
        $result = $calculator->calculateOffspring($input);
        $phenotypes = $result['phenotype'] ?? [];
        // 実際の出力フィールド: name (ja, en), sex, probability, splits, colorKey, eyeColor
        $requiredFields = ['name', 'probability', 'sex', 'colorKey', 'eyeColor'];
        $missingFields = [];

        if (count($phenotypes) > 0) {
            $first = $phenotypes[0];
            foreach ($requiredFields as $field) {
                if (!isset($first[$field])) $missingFields[] = $field;
            }
        }
        // 結果全体にgenotype配列があるか確認
        $hasGenotypeArray = isset($result['genotype']) && is_array($result['genotype']);
        $passed = count($phenotypes) > 0 && count($missingFields) === 0 && $hasGenotypeArray;
        $msg = count($missingFields) === 0 ? "All required fields present, genotype array: " . ($hasGenotypeArray ? 'Yes' : 'No') : "Missing: " . implode(', ', $missingFields);
        addTestResult($cat, 'Output contains required fields', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'Output contains required fields', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // ==========================================================
    // SECTION 18: 全件出力機能 (no_filter オプション)
    // ==========================================================
    $cat = '統合: 全件出力 (no_filter)';
    $calculator = new GeneticsCalculator();

    // Test 18-1: no_filterオプションで確率100%になるか
    try {
        // 8,640 通り（以前は 51,840 通りで 100MB を使い、テストページがメモリ上限に近づいていた）
        $input = ['f_mode' => 'genotype', 'm_mode' => 'genotype', 'f_parblue' => '+aq', 'f_dark' => 'Dd', 'f_violet' => 'Vv', 'f_ino' => '+ino', 'f_opaline' => '+op', 'f_fallow_pale' => '+flp', 'f_pied_rec' => '+pi', 'f_dilute' => '+dil', 'm_parblue' => '+tq', 'm_dark' => 'Dd', 'm_violet' => 'Vv', 'm_opaline' => 'opW', 'm_fallow_pale' => '+flp', 'm_edged' => '+ed', 'no_filter' => true];
        $result = $calculator->calculateOffspring($input);
        $phenotypes = $result['phenotype'] ?? [];
        $totalProb = array_sum(array_column($phenotypes, 'probability')) * 100;

        $passed = abs($totalProb - 100) < 0.1;
        $msg = "no_filter=true: " . count($phenotypes) . " phenotypes, Total: " . round($totalProb, 2) . "%";
        unset($result, $phenotypes);   // 5万行の結果を次のテストまで持ち越さない（テストページをメモリ上限 128MB に収める）
        addTestResult($cat, 'no_filter produces 100% probability sum', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'no_filter produces 100% probability sum', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 18-2: フィルタリングありとなしで結果数が異なるか
    try {
        $inputFiltered = ['f_mode' => 'genotype', 'm_mode' => 'genotype', 'f_parblue' => '+aq', 'f_dark' => 'Dd', 'f_violet' => 'Vv', 'f_ino' => '+ino', 'f_opaline' => '+op', 'f_fallow_pale' => '+flp', 'f_pied_rec' => '+pi', 'f_dilute' => '+dil', 'm_parblue' => '+tq', 'm_dark' => 'Dd', 'm_violet' => 'Vv', 'm_opaline' => 'opW', 'm_fallow_pale' => '+flp', 'm_edged' => '+ed'];
        $inputFull = array_merge($inputFiltered, ['no_filter' => true]);

        $resultFiltered = $calculator->calculateOffspring($inputFiltered);
        $resultFull = $calculator->calculateOffspring($inputFull);

        $countFiltered = count($resultFiltered['phenotype'] ?? []);
        $countFull = count($resultFull['phenotype'] ?? []);

        // 組み合わせが上限以下の交配は、既定でも全部が一覧に載る（以前は確率 0.01% 未満を黙って省き、和が1にならなかった）
        $sumFiltered = array_sum(array_column($resultFiltered['phenotype'] ?? [], 'probability'));
        $passed = $countFull === $countFiltered && abs($sumFiltered - 1) < 1e-9 && !isset($resultFiltered['omitted']);
        $msg = "Default: {$countFiltered} (sum {$sumFiltered}), Full: {$countFull}";
        unset($resultFiltered, $resultFull);
        addTestResult($cat, 'Default list is complete when the cross is small enough', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'Default list is complete when the cross is small enough', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 18-3: 単純なケースではno_filterでも結果数が同じ
    try {
        $inputSimple = ['f_mode' => 'genotype', 'm_mode' => 'genotype'];

        $resultFiltered = $calculator->calculateOffspring($inputSimple);
        $resultFull = $calculator->calculateOffspring(array_merge($inputSimple, ['no_filter' => true]));

        $countFiltered = count($resultFiltered['phenotype'] ?? []);
        $countFull = count($resultFull['phenotype'] ?? []);

        $passed = $countFiltered === $countFull;
        $msg = "Simple case: Filtered={$countFiltered}, Full={$countFull}";
        addTestResult($cat, 'Simple case: filtered = full results', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'Simple case: filtered = full results', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // ==========================================================
    // SECTION 19: 入力バリデーション
    // ==========================================================
    $cat = '統合: 入力バリデーション';
    $calculator = new GeneticsCalculator();

    // Test 19-1: 無効なアレル値の検出と警告
    try {
        $input = ['f_mode' => 'genotype', 'm_mode' => 'genotype', 'f_parblue' => 'INVALID'];
        // 無効な値は野生型に置き換えず、エラーにして計算しない（Unknown ≠ Wild Type）
        $result = $calculator->calculateOffspring($input);
        $err = $result['errors'][0] ?? [];
        $hasError = !empty($result['errors']) && ($err['code'] ?? '') === 'invalid_genotype' && ($err['value'] ?? '') === 'INVALID';
        $noResults = count($result['phenotype'] ?? []) === 0;
        $passed = $hasError && $noResults;
        $msg = "Invalid allele: error=" . ($hasError ? 'Yes' : 'No') . ", results=" . count($result['phenotype'] ?? []);
        addTestResult($cat, 'Invalid allele is an error, not a silent wild type', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'Invalid allele is an error, not a silent wild type', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 19-2: オスに+W指定時の検出と自動修正
    try {
        $input = ['f_mode' => 'genotype', 'm_mode' => 'genotype', 'f_ino' => '+W', 'f_opaline' => 'opW'];
        // オス（ZZ）にヘミ接合の表記（+W・opW）は成り立たない。++ に直さず、エラーにする
        $result = $calculator->calculateOffspring($input);
        $codes = array_column($result['errors'] ?? [], 'code', 'locus');
        $passed = ($codes['ino'] ?? '') === 'male_hemizygous' && ($codes['opaline'] ?? '') === 'male_hemizygous'
            && count($result['phenotype'] ?? []) === 0;
        $msg = "Male W notation: errors=" . json_encode($codes) . ", results=" . count($result['phenotype'] ?? []);
        addTestResult($cat, 'Male hemizygous notation is an error', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'Male hemizygous notation is an error', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 19-3: 正常な入力では警告が出ない
    try {
        $input = ['f_mode' => 'genotype', 'm_mode' => 'genotype'];
        $result = $calculator->calculateOffspring($input);
        $warnings = array_merge($result['errors'] ?? [], $result['notices'] ?? [], $result['assumptions'] ?? []);
        $passed = count($warnings) === 0 && count($result['phenotype'] ?? []) > 0;
        $msg = "Valid input: errors/notices/assumptions=" . count($warnings);
        addTestResult($cat, 'Valid input produces no warnings', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'Valid input produces no warnings', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // ==========================================================
    // SECTION 20: エッジケース・エラーハンドリング
    // ==========================================================
    $cat = '統合: エッジケース';

    // Test 20-1: FamilyEstimatorV3 空の家系図
    try {
        // 読めない入力は、どれも InvalidArgumentException（infer.php は 400 で断る）。答えの中の印で返すと、見落とした受け手が「推論できた」と扱う
        $fe = new FamilyEstimatorV3(); $green = ['sex' => 'male', 'phenotype' => ['baseColor' => 'green'], 'genotype' => []]; $said = [];
        foreach (['空' => [[], 'sire'], '対象が居ない' => [['sire' => $green], 'dam'], '性別が無い' => [['sire' => ['sex' => ''] + $green], 'sire']] as $what => [$map, $at]) {
            try { $fe->estimate($map, $at); $said[$what] = 'no refusal'; } catch (InvalidArgumentException $e) { $said[$what] = true; }
        }
        $passed = array_unique($said, SORT_REGULAR) === ['空' => true];
        $msg = 'Unreadable family maps: ' . json_encode($said, JSON_UNESCAPED_UNICODE);
        addTestResult($cat, 'FamilyEstimatorV3 empty input handling', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'FamilyEstimatorV3 empty input handling', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 20-2: レガシー色名マッピング (dark-green → darkgreen)
    try {
        $testCases = [
            'dark-green' => 'darkgreen',
            'opaline-green' => 'opaline_green',
            'normal' => 'green',
        ];
        $allPassed = true;
        $results = [];
        foreach ($testCases as $input => $expected) {
            $mapped = AgapornisLoci::colorKeyFromName($input);
            $exists = isset(AgapornisLoci::colours()[$mapped]);
            if ($mapped !== $expected || !$exists) {
                $allPassed = false;
            }
            $results[] = "{$input}→{$mapped}:" . ($exists ? 'OK' : 'NG');
        }
        $passed = $allPassed;
        $msg = implode(', ', $results);
        addTestResult($cat, 'Legacy color name mapping (dark-green)', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'Legacy color name mapping (dark-green)', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // ==========================================================
    // SECTION 21: 全言語の翻訳漏れチェック
    // ==========================================================
    $cat = '統合: 全言語の翻訳';

    // Test 21-1: lang.php 読み込み確認
    try {
        $langLoaded = isset($translations) && is_array($translations);
        $langCount = $langLoaded ? count($translations) : 0;
        $passed = $langLoaded && $langCount >= 11;
        $msg = "lang.php: {$langCount} languages loaded";
        addTestResult($cat, 'lang.php loads 11+ languages', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'lang.php loads 11+ languages', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 21-2: 日本語・英語の翻訳キー数が同等
    try {
        $jaKeys = count($translations['ja'] ?? []);
        $enKeys = count($translations['en'] ?? []);
        // 日本語と英語のキー数差が10%以内であること
        $diff = abs($jaKeys - $enKeys);
        $threshold = max($jaKeys, $enKeys) * 0.1;
        $passed = $diff <= $threshold && $jaKeys > 200 && $enKeys > 200;
        $msg = "ja: {$jaKeys} keys, en: {$enKeys} keys, diff: {$diff}";
        addTestResult($cat, 'Base languages (ja/en) balanced', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'Base languages (ja/en) balanced', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 21-3: 各言語の翻訳カバレッジレポート（60%以上で合格）
    try {
        $targetLangs = array_values(array_diff(array_keys($translations), ['ja', 'en']));
        $baseKeyCount = count($translations['ja'] ?? []);
        $lowCoverageLangs = [];
        $coverageReport = [];

        foreach ($targetLangs as $lang) {
            if (isset($translations[$lang])) {
                $langKeyCount = count($translations[$lang]);
                $coverage = ($langKeyCount / $baseKeyCount) * 100;
                $coverageReport[] = "{$lang}:" . round($coverage) . "%";
                if ($coverage < 60) {
                    $lowCoverageLangs[] = $lang;
                }
            } else {
                $coverageReport[] = "{$lang}:missing";
                $lowCoverageLangs[] = $lang;
            }
        }

        $passed = count($lowCoverageLangs) === 0;
        $msg = implode(', ', $coverageReport);
        addTestResult($cat, 'All languages ≥60% coverage', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'All languages ≥60% coverage', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 21-4: 必須キーの存在確認（全言語）
    try {
        $essentialKeys = ['ok', 'error', 'cancel', 'save', 'male', 'female', 'sire', 'dam', 'offspring', 'genotype_info'];
        $missingEssential = [];

        foreach ($translations as $lang => $trans) {
            foreach ($essentialKeys as $key) {
                if (!isset($trans[$key]) || empty($trans[$key])) {
                    $missingEssential[] = "{$lang}:{$key}";
                }
            }
        }

        $passed = count($missingEssential) === 0;
        $msg = $passed ? "All essential keys present in all languages" : "Missing: " . implode(', ', array_slice($missingEssential, 0, 5));
        addTestResult($cat, 'Essential keys in all languages', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'Essential keys in all languages', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 21-5: lang_guardian.php 読み込み確認
    try {
        require_once 'lang_guardian.php';
        $guardianLangLoaded = isset($guardian_translations) && is_array($guardian_translations);
        $guardianLangCount = $guardianLangLoaded ? count($guardian_translations) : 0;
        $passed = $guardianLangLoaded && $guardianLangCount >= 2;
        $msg = "lang_guardian.php: {$guardianLangCount} languages";
        addTestResult($cat, 'lang_guardian.php loaded', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'lang_guardian.php loaded', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // Test 21-6: lang_pathfinder.php 読み込み確認: lang.php と同じ言語が、同じ並びで揃う
    try {
        require_once 'lang_pathfinder.php';
        $pfLangs = array_keys($pf_translations); $pfLangCount = count($pfLangs);
        $passed = $pfLangs === array_keys($translations);
        $msg = "lang_pathfinder.php: {$pfLangCount} languages (" . implode(', ', $pfLangs) . ")";
        addTestResult($cat, 'lang_pathfinder.php loaded', $passed, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    } catch (Throwable $e) {
        addTestResult($cat, 'lang_pathfinder.php loaded', false, 'Exception: ' . $e->getMessage(), $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    }

    // ==========================================================
    // SECTION 22: 回帰テスト（組換え率・家系推定・最短世代数・確信度）
    // ==========================================================
    $cat = '回帰: 推定ロジック';
    $reg = function (string $name, callable $fn) use ($cat, &$testResults, &$totalTests, &$passedTests, &$failedTests, &$testCategories) {
        try {
            [$ok, $msg] = $fn();
        } catch (Throwable $e) {
            $ok = false;
            $msg = 'Exception: ' . $e->getMessage();
        }
        gc_collect_cycles(); gc_mem_caches();   // 大きな表を作る試験が使ったメモリを、次の試験の前に返す（このページは PHP の標準の 128MB で動く）
        addTestResult($cat, $name, $ok, $msg, $testResults, $totalTests, $passedTests, $failedTests, $testCategories);
    };
    $locusOf = function (array $loci, string $key): ?array {
        foreach ($loci as $l) {
            if (($l['locusKey'] ?? '') === $key) return $l;
        }
        return null;
    };
    $probOf = function (?array $locus, string $geno): float {
        foreach ($locus['candidates'] ?? [] as $c) {
            if ($c['genotype'] === $geno) return (float)$c['exactPercent'];
        }
        return 0.0;
    };

    // Test 22-1: 組換え率は出典（Lovebirds Compendium 2016, p.231）の4つの値。配偶子の型は3つの値から一意に決まる
    $reg('Recombination: the published rates (3% / 30% / 33% / 14%) and the gamete classes they imply', function () {
        $r = AgapornisLoci::RECOMBINATION_RATES;
        $g = GametesGenerator::gametes(['cinnamon' => 'cin', 'ino' => '+', 'opaline' => 'op'], ['cinnamon' => '+', 'ino' => 'ino', 'opaline' => '+']);
        $recomb = fn(array $keys) => array_sum(array_map(fn($k) => $g[$k] ?? 0, $keys));
        $checks = [
            'rates as published' => $r === ['cinnamon-ino' => 0.03, 'ino-opaline' => 0.30, 'cinnamon-opaline' => 0.33, 'dark-parblue' => 0.14],
            'gametes sum to 1' => abs(array_sum($g) - 1) < 1e-12,
            'cin-ino recombinants 3%' => abs($recomb(['cin|ino|+', '+|+|op', 'cin|ino|op', '+|+|+']) - 0.03) < 1e-12,
            'ino-op recombinants 30%' => abs($recomb(['cin|+|+', '+|ino|op', 'cin|ino|op', '+|+|+']) - 0.30) < 1e-12,
            'cin-op recombinants 33%' => abs($recomb(['cin|ino|+', '+|+|op', 'cin|+|+', '+|ino|op']) - 0.33) < 1e-12,
            'no zero-probability rows' => min($g) > 0,
        ];
        $failed = array_keys(array_filter($checks, fn($v) => !$v));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) . ' ' . json_encode($g) : 'cin-ino 3%, ino-op 30%, cin-op 33% all reproduced by the gametes'];
    });

    // Test 22-2: 出典の計算例（p.230–231）。SL ino と opaline の二重スプリットのオス × 野生型のメス
    $reg('Recombination: worked example of the source (ino/opaline double split cock x wild hen: 17.5% / 7.5%)', function () {
        $c = new GeneticsCalculator();
        $run = function (string $phase) use ($c) {
            $out = [];
            foreach ($c->calculateOffspring(['f_ino' => '+ino', 'f_opaline' => '+op', 'f_z_phase' => $phase])['genotype'] as $row) {
                $out[$row['sex'] . ' ' . $row['genotype']['Z_linked']] = round($row['probability'] * 100, 4);
            }
            ksort($out);
            return $out;
        };
        // p.230: 変異が別々の染色体（trans）。「17.5% green/SL ino males, 17.5% green/opaline males, 7.5% green males, 7.5% green/opaline-SL ino males」と、メスも同じ比
        $trans = ['female +|+|+/W' => 7.5, 'female +|+|op/W' => 17.5, 'female +|ino|+/W' => 17.5, 'female +|ino|op/W' => 7.5,
                  'male +|+|+/+|+|+' => 7.5, 'male +|+|+/+|+|op' => 17.5, 'male +|+|+/+|ino|+' => 17.5, 'male +|+|+/+|ino|op' => 7.5];
        // p.231: 変異が同じ染色体（cis）。「7.5% green/SL ino males, 7.5% green/opaline males, 17.5% green males, 17.5% green/opaline-SL ino males」
        $cis = ['female +|+|+/W' => 17.5, 'female +|+|op/W' => 7.5, 'female +|ino|+/W' => 7.5, 'female +|ino|op/W' => 17.5,
                'male +|+|+/+|+|+' => 17.5, 'male +|+|+/+|+|op' => 7.5, 'male +|+|+/+|ino|+' => 7.5, 'male +|+|+/+|ino|op' => 17.5];
        ksort($trans); ksort($cis);
        $ok = $run('trans') == $trans && $run('cis') == $cis;
        return [$ok, $ok ? 'trans and cis tables match pp.230-231' : 'NG: ' . json_encode($run('trans'))];
    });

    // Test 22-3: 表現メスの息子は母のZアレルを必ず持つ（×0.5 ではなく 0）
    $reg('FamilyEstimator: son of lutino dam always carries ino', function () use ($locusOf, $probOf) {
        $res = (new FamilyEstimatorV3())->estimate([
            'sire' => ['sex' => 'male', 'phenotype' => ['baseColor' => 'green'], 'genotype' => []],
            'dam' => ['sex' => 'female', 'phenotype' => ['baseColor' => 'lutino'], 'genotype' => []],
            'offspring' => [['sex' => 'male', 'phenotype' => ['baseColor' => 'green'], 'genotype' => []]],
        ], 'offspring_0');
        $ino = $locusOf($res['loci'] ?? [], 'ino');
        $ok = ($ino['topGenotype'] ?? '') === '+ino' && $probOf($ino, '+ino') == 100.0;
        return [$ok, 'ino top: ' . ($ino['topGenotype'] ?? '?') . ' ' . $probOf($ino, $ino['topGenotype'] ?? '') . '%'];
    });

    // Test 22-4: 表現していない個体に、表現する遺伝子型を割り当てない
    $reg('FamilyEstimator: green bird cannot be dominant pied or dilute', function () use ($locusOf, $probOf) {
        $res = (new FamilyEstimatorV3())->estimate([
            'sire' => ['sex' => 'male', 'phenotype' => ['baseColor' => 'green'], 'genotype' => []],
            'dam' => ['sex' => 'female', 'phenotype' => ['baseColor' => 'green'], 'genotype' => []],
            'offspring' => [['sex' => 'male', 'phenotype' => ['baseColor' => 'green'], 'genotype' => []]],
        ], 'offspring_0');
        $pied = $locusOf($res['loci'] ?? [], 'pied_dom');
        $dil = $locusOf($res['loci'] ?? [], 'dilute');
        $ok = $probOf($pied, '++') == 100.0 && $probOf($dil, 'dildil') == 0.0;
        return [$ok, sprintf('pied_dom ++=%.1f%%, dilute dildil=%.1f%%', $probOf($pied, '++'), $probOf($dil, 'dildil'))];
    });

    // Test 22-5: 非表現の両親からの劣性はメンデル比（各親 1/3 で保因アレルを渡す）
    $reg('FamilyEstimator: Mendelian ratio from two non-expressing parents', function () use ($locusOf, $probOf) {
        $res = (new FamilyEstimatorV3())->estimate([
            'sire' => ['sex' => 'male', 'phenotype' => ['baseColor' => 'green'], 'genotype' => []],
            'dam' => ['sex' => 'female', 'phenotype' => ['baseColor' => 'green'], 'genotype' => []],
            'offspring' => [['sex' => 'male', 'phenotype' => ['baseColor' => 'green'], 'genotype' => []]],
        ], 'offspring_0');
        $dil = $locusOf($res['loci'] ?? [], 'dilute');
        // ++ : +dil : dildil = 4 : 4 : 1、本人が非表現なので dildil を除いて 50 : 50
        $ok = $probOf($dil, '++') == 50.0 && $probOf($dil, '+dil') == 50.0;
        return [$ok, sprintf('dilute ++=%.1f%%, +dil=%.1f%%', $probOf($dil, '++'), $probOf($dil, '+dil'))];
    });

    // Test 22-6: 最短世代数がプランの交配モデルと一致する
    $reg('Darkness that contradicts the colour is reported', function () {
        // 以前は、羽色と合わない濃さを、何も言わずに捨てて計算した
        $of = fn($c, $d) => array_map(fn($x) => $x['code'] . ':' . $x['to'], AgapornisLoci::phenotypeConflicts(['baseColor' => $c, 'darkness' => $d]));
        $bad = array_keys(array_filter(AgapornisLoci::colours(), fn($def, $key) => $of($key, AgapornisLoci::genotypeData()['darknessByDark'][$def['genotype']['dark'] ?? 'dd']), ARRAY_FILTER_USE_BOTH));   // 定義どおりの組は、どの色でも食い違いにしない
        $res = (new GeneticsCalculator())->calculateOffspring(['f_mode' => 'phenotype', 'm_mode' => 'phenotype', 'f_baseColor' => 'olive', 'f_darkness' => 'none', 'm_baseColor' => 'green', 'm_darkness' => 'none']);
        $notice = array_map(fn($n) => ($n['code'] ?? '') . '/' . ($n['parent'] ?? ''), $res['notices'] ?? []); $olive = $of('olive', 'none');
        $ok = !$bad && count($olive) === 1 && !$of('nosuch', 'df') && !$of('lutino', '') && !$of('olive', 'unknown') && in_array('dark_conflict/f', $notice, true) && !in_array('dark_conflict/m', $notice, true)
            // ダークかバイオレットか見た目で決まらない色の「なし」は、食い違いにしない（前提 dark_or_violet が知らせる）。2因子の入力と、紛れない色の「なし」は食い違い
            && !$of('darkgreen', 'none') && $of('darkgreen', 'df') === ['dark_conflict:df'] && $of('aqua_dark', 'none') === ['dark_conflict:sf'];
        return [$ok, $ok ? 'reported for olive without dark factors; none for any colour as defined' : 'NG: ' . json_encode([$bad, $olive, $notice])];
    });
    $reg('A colour name is read the same way at every entrance (all labels of every colour, spellings, old names)', function () {
        // 以前は、家系推定だけが名前を読み、交配計算は「無い羽色」、組の評価は羽色なし、取り込みは羽色を消していた
        $names = inner('AgapornisLoci', 'labelToKey')() + ['Dark Green' => 'darkgreen', 'dark_green' => 'darkgreen', 'dark-green' => 'darkgreen', 'Lutino' => 'lutino', 'LUTINO' => 'lutino', 'wildtype' => 'green'];
        $calc = new GeneticsCalculator(); $bad = []; $n = 0;
        foreach ($names as $name => $key) {
            $name = (string)$name; $n++;
            $file = new BirdRecord(['sex' => 'male', 'genotype' => [], 'observed' => ['baseColor' => $name, 'eyeColor' => AgapornisLoci::colours()[$key]['eye']]]); $said = inner($file, 'import')();
            if (($file->record()['observed']->baseColor ?? null) !== $key || $said || isset($file->record()['observed']->eyeColor)) $bad[] = "import $name";
            if (AgapornisLoci::observedInput(['baseColor' => $name])['baseColor'] !== $key) $bad[] = "input $name";
            if ($n % 40 && $n < count($names) - 6) continue;   // 交配計算は重いので、40 に1つと、書き方の違うもの全部
            $run = fn(string $c) => array_column($calc->calculateOffspring(['f_mode' => 'phenotype', 'm_mode' => 'phenotype', 'f_baseColor' => $c, 'm_baseColor' => 'green'])['phenotype'] ?? [], 'probability', 'colorKey');
            if (!$run($key) || $run($name) !== $run($key)) $bad[] = "cross $name";
        }
        $eye = (array)BirdRecord::answer(['do' => 'import', 'bird' => ['sex' => 'male', 'genotype' => [], 'observed' => ['baseColor' => 'lutino', 'eyeColor' => 'black']]])['refused'];
        if ($eye !== ['eye_mismatch' => 'black']) $bad[] = 'eye ' . json_encode($eye);
        return [!$bad && $n > 700, $bad ? 'NG: ' . implode(', ', array_slice($bad, 0, 6)) : "$n names"];
    });
    $reg('PathFinder: minGenerations follows breeding model', function () {
        $pf = new PathFinder();
        // 計画の画面に出す手順の世代数（野生型は 0）。どの色でも計画（scenario）の世代数と同じ（以前は別の式で、ピュアホワイトは 3）
        $expect = ['green' => 0, 'pied_dom_green' => 1, 'olive' => 1, 'lutino' => 2, 'dilute_green' => 2, 'pure_white' => 2];
        $got = [];
        foreach ($expect as $key => $_) {
            $got[$key] = $pf->findPath($key, false)['minGenerations'] ?? null;
        }
        $differ = [];
        foreach (array_keys(AgapornisLoci::colours()) as $key) {
            $r = $pf->findPath($key, false);
            if ($r['minGenerations'] !== ($key === 'green' ? 0 : count($r['scenario']['phases']))) $differ[] = $key;
        }
        $msg = implode(', ', array_map(fn($k) => "{$k}={$got[$k]}", array_keys($got))) . ($differ ? ' / differ from the plan: ' . count($differ) : '');
        return [$got === $expect && !$differ, $msg];
    });

    // Test 22-8: エッジドは劣性（LOCI の型・計算本体・色定義が一致する）
    $reg('Edged: recessive in LOCI and offspring calculation', function () {
        $type = AgapornisLoci::LOCI['edged']['type'] ?? '?';
        $res = (new GeneticsCalculator())->calculateOffspring(['f_edged' => 'Ed+', 'm_edged' => 'Ed+']);
        $edged = 0.0;
        foreach ($res['phenotype'] ?? [] as $r) {
            if (($r['colorKey'] ?? '') === 'edged_green') $edged += $r['probability'];
        }
        $ok = $type === 'AR' && abs($edged - 0.25) < 1e-9;
        return [$ok, sprintf('type=%s, Ed+ x Ed+ -> Edged %.1f%%', $type, $edged * 100)];
    });

    // Test 22-9: narrowed のときは、見た目が同じ2通りを候補として返す
    $reg('GenotypeEstimator: alternatives of the step narrowed', function () use ($locusOf) {
        $est = new GenotypeEstimator();
        $pied = $locusOf($est->estimate('male', 'pied_dom_green', 'none')['loci'], 'pied_dom');
        $pallid = $locusOf($est->estimate('male', 'pallid_green', 'none')['loci'], 'ino');
        $pallidF = $locusOf($est->estimate('female', 'pallid_green', 'none')['loci'], 'ino');
        $ok = ($pied['alternatives'] ?? null) === ['Pi+', 'PiPi']
            // パリッドのオスは pldpld で確定: pld と ino を1つずつ持つオスは中間の色「パリッドイノ」で、パリッドより淡い（Lovebirds Compendium pp.397–399）
            && ($pallid['alternatives'] ?? null) === [] && ($pallid['standing'] ?? null) === 'sure' && ($pallid['genotype'] ?? null) === 'pldpld'
            && ($pallidF['standing'] ?? null) === 'sure' && ($pallidF['alternatives'] ?? null) === [];
        return [$ok, 'pied♂=' . json_encode($pied['alternatives'] ?? null) . ' pallid♂=' . json_encode($pallid['alternatives'] ?? null)
            . ' pallid♀ conf=' . ($pallidF['standing'] ?? '?')];
    });

    // Test 22-10: 未知の言語コード・一覧の形の言語コードを受け付けない（アプリ内 README の項目の過不足は doc-check が見る）
    $reg('Language: only a known code is accepted', function () {
        $saved = $_GET['lang'] ?? null;
        $_GET['lang'] = '"><script>alert(1)</script>';
        $evil = getLang();
        $_GET['lang'] = 'th';
        $th = getLang();
        $_GET['lang'] = ['th'];
        $list = getLang();
        if ($saved === null) unset($_GET['lang']); else $_GET['lang'] = $saved;
        return [$evil === 'ja' && $list === 'ja' && $th === 'th', "evil lang -> {$evil}, list -> {$list}, th -> {$th}"];
    });

    // Test 22-11: 家系推定でダーク因子を表現型（色名・濃さ欄）から使う
    $reg('FamilyEstimator: dark factor from colour name and darkness field', function () {
        $dark = function (array $s, array $d, array $c, string $target = 'offspring_0') {
            $r = (new FamilyEstimatorV3())->estimate([
                'sire' => ['sex' => 'male', 'phenotype' => $s, 'genotype' => []],
                'dam' => ['sex' => 'female', 'phenotype' => $d, 'genotype' => []],
                'offspring' => [['sex' => 'male', 'phenotype' => $c, 'genotype' => []]],
            ], $target);
            $out = [];
            foreach ($r['loci'] ?? [] as $l) {
                if ($l['locusKey'] !== 'dark') continue;
                foreach ($l['candidates'] as $x) {
                    if ($x['exactPercent'] > 0) $out[$x['genotype']] = (float)$x['exactPercent'];
                }
            }
            ksort($out);
            return $out;
        };
        $cases = [
            'olive x olive -> olive' => [$dark(['baseColor' => 'olive'], ['baseColor' => 'olive'], ['baseColor' => 'olive']), ['DD' => 100.0]],
            'olive x green -> darkgreen' => [$dark(['baseColor' => 'olive'], ['baseColor' => 'green'], ['baseColor' => 'darkgreen']), ['Dd' => 100.0]],
            'green+df x green -> green+sf' => [$dark(['baseColor' => 'green', 'darkness' => 'df'], ['baseColor' => 'green', 'darkness' => 'none'], ['baseColor' => 'green', 'darkness' => 'sf']), ['Dd' => 100.0]],
            'green x green -> green' => [$dark(['baseColor' => 'green', 'darkness' => 'none'], ['baseColor' => 'green', 'darkness' => 'none'], ['baseColor' => 'green', 'darkness' => 'none']), ['dd' => 100.0]],
            // 父（ダーク不明）の事前分布 dd 1/4・Dd 1/2・DD 1/4、母 dd、子 Dd の尤度は dd 0・Dd 1/2・DD 1 → 事後は Dd 1/4 : DD 1/4 = 50 : 50
            // （以前の 66.7 / 33.3 は、DD の父が Dd の子を2倍出しやすいことを数えていなかった）
            'sire lutino?, dam green, child entered as single dark factor' => [$dark(['baseColor' => 'lutino'], ['baseColor' => 'green'], ['baseColor' => 'darkgreen', 'darkness' => 'sf'], 'sire'), ['DD' => 50.0, 'Dd' => 50.0]],
            // 子が「ダークグリーンに見える」だけ（濃さ欄なし）なら、子は（Dd・vv）か（dd・Vv）のどちらか。2座位を1組で数える:
            // 父のダークの事前 dd 1/4・Dd 1/2・DD 1/4。子が Dd・vv の尤度は（ダーク 0・1/2・1）×（両親から v: 1/4）、子が dd・Vv の尤度は（ダーク 1・1/2・0）×（Vv: 1/2）。
            // 母は「ただのグリーン」なので vv（AgapornisLoci::looksPlainGreen）。子のバイオレットは父からだけ来る（父のバイオレットは不明: v を渡す 1/2・V を渡す 1/2）。
            // 子が Dd・vv の尤度は（ダーク 0・1/2・1）× 1/2、子が dd・Vv の尤度は（ダーク 1・1/2・0）× 1/2。
            // 重みは dd 1/4·1/2 = 1/8、Dd 1/2·(1/4 + 1/4) = 1/4、DD 1/4·1/2 = 1/8 → 25 / 50 / 25
            // （母のバイオレットを読まなかったときは 33.3 / 50 / 16.7: 母が V を渡せる分だけ、子が dd・Vv の読み方が重かった）
            'sire lutino?, dam green, child looks darkgreen' => [$dark(['baseColor' => 'lutino'], ['baseColor' => 'green'], ['baseColor' => 'darkgreen'], 'sire'), ['DD' => 25.0, 'Dd' => 50.0, 'dd' => 25.0]],
        ];
        $failed = [];
        foreach ($cases as $name => [$got, $want]) {
            if ($got !== $want) $failed[] = "$name: " . json_encode($got);
        }
        return [!$failed, $failed ? implode(' / ', $failed) : count($cases) . ' pedigrees OK'];
    });

    // Test 22-11b: 「ただのグリーン」に見える個体はバイオレットを持たない（vv）と読む（AgapornisLoci::looksPlainGreen。2026-12-20 に変更）。
    // 出典: バイオレットを持つグリーンは野生型とはっきり違い（p.551）、ダーク1因子のグリーンとほぼ同じに見える（pp.554–555）。docs/evidence.md 2c 節。
    // ダークグリーンに見える父（Dd・vv か dd・Vv）× グリーンの母（dd・vv）では、どちらの読み方でも子の半分がグリーン・半分がダークグリーンの見た目
    // になるので、グリーン系の子は何羽いても父の読み方を分けない（50 : 50 のまま）。
    // 以前はグリーンの子のバイオレットを読まず、子 2 羽で 80%、4 羽で 94.1%、8 羽で 99.6%（「確定」と表示）と、父を dd・Vv に寄せていた。
    $reg('Family inference: a plain green bird carries no violet, so green-series chicks do not decide a dark-green-looking sire', function () use ($locusOf) {
        $bird = fn($sex, $color, $g = [], $darkness = null) => ['sex' => $sex, 'phenotype' => ['baseColor' => $color] + ($darkness ? ['darkness' => $darkness] : []), 'genotype' => $g];
        $noDark = AgapornisLoci::wildGenotype('dark'); $noViolet = AgapornisLoci::wildGenotype('violet');
        $share = function (array $map, string $target, string $locus, string $genotype) use ($locusOf) {
            $row = $locusOf((new FamilyEstimatorV3())->estimate($map, $target)['loci'] ?? [], $locus);
            foreach ($row['candidates'] ?? [] as $c) if ($c['genotype'] === $genotype) return (float)$c['exactPercent'];
            return 0.0;
        };
        $sire = function (array $chicks) use ($bird, $share, $noDark) {
            return $share(['sire' => $bird('male', 'darkgreen'), 'dam' => $bird('female', 'green'), 'offspring' => $chicks], 'sire', 'dark', $noDark);
        };
        $greens = fn(int $n) => array_map(fn($i) => $bird($i % 2 ? 'male' : 'female', 'green'), range(1, $n));
        $got = [
            'no chick' => $sire([]), '2 green' => $sire($greens(2)), '4 green' => $sire($greens(4)), '8 green' => $sire($greens(8)),
            '2 green + 2 dark-green-looking' => $sire(array_merge($greens(2), [$bird('male', 'darkgreen'), $bird('female', 'darkgreen')])),
            // 「ただのグリーン」の個体そのもの: vv で確定。ダークグリーンに見える個体・オリーブ・色名のダークと違う濃さを申告したグリーンは、言い切らない
            'green alone: vv' => $share(['sire' => $bird('male', 'green')], 'sire', 'violet', $noViolet),
            'opaline green hen alone: vv' => $share(['dam' => $bird('female', 'opaline_green')], 'dam', 'violet', $noViolet),
            'dark green alone: vv' => $share(['sire' => $bird('male', 'darkgreen')], 'sire', 'violet', $noViolet),
            'olive alone: vv is not certain' => $share(['sire' => $bird('male', 'olive')], 'sire', 'violet', $noViolet) < 100,
            'green with the darkness field set: vv is not certain' => $share(['sire' => $bird('male', 'green', [], 'sf')], 'sire', 'violet', $noViolet) < 100,
            'lutino alone: vv is not certain' => $share(['sire' => $bird('male', 'lutino')], 'sire', 'violet', $noViolet) < 100,
        ];
        $want = ['no chick' => 50.0, '2 green' => 50.0, '4 green' => 50.0, '8 green' => 50.0, '2 green + 2 dark-green-looking' => 50.0,
            'green alone: vv' => 100.0, 'opaline green hen alone: vv' => 100.0, 'dark green alone: vv' => 50.0,
            'olive alone: vv is not certain' => true, 'green with the darkness field set: vv is not certain' => true, 'lutino alone: vv is not certain' => true];
        return [$got === $want, $got === $want ? count($got) . ' cases OK' : json_encode($got) . ' (expected ' . json_encode($want) . ')'];
    });

    // Test 22-11c: 試し交配の助言は、その交配の子で実際に決まる方法を言う。ダークグリーンに見える個体（ダーク1因子かバイオレット1因子か）には、
    // 2座位を1つの助言にまとめ、「パーブルー系と交配。グリーン系の子では決まらない。パーブルー系の子が出なければ2世代目」と言う。
    // 以前はダークに「発現しない個体と交配」、バイオレットに「パーブルー系の非バイオレットと交配」を別々に出し、
    // 相手がグリーン系なら何羽でも決まらないこと・対象がパーブルーを持たなければ2世代かかることを言わなかった。
    $reg('Test breeding: a dark-green-looking bird gets one joint advice that its chicks can actually decide', function () use ($locusOf) {
        $bird = fn($sex, $color, $darkness = null) => ['sex' => $sex, 'phenotype' => ['baseColor' => $color] + ($darkness ? ['darkness' => $darkness] : []), 'genotype' => []];
        $advice = function (array $b) {
            $tb = (new FamilyEstimatorV3())->estimate(['sire' => $b], 'sire')['testBreedings'] ?? [];
            $out = [];
            foreach ($tb as $t) foreach ($t['loci'] as $l) if (in_array($l, ['dark', 'violet'], true)) $out[$l] = $t['recommendationKey'];
            ksort($out);
            return $out;
        };
        $top = function (array $map, string $target) use ($locusOf) {
            $r = (new FamilyEstimatorV3())->estimate($map, $target)['loci'] ?? [];
            return [(float)$locusOf($r, 'dark')['topPercent'], (float)$locusOf($r, 'violet')['topPercent']];
        };
        $pair = fn(array $chicks) => ['sire' => $bird('male', 'darkgreen'), 'dam' => $bird('female', 'aqua'), 'offspring' => $chicks];
        $gen2 = fn(string $chick) => ['sire_sire' => $bird('male', 'darkgreen'), 'sire_dam' => $bird('female', 'aqua'), 'sire' => $bird('male', 'darkgreen'), 'dam' => $bird('female', 'aqua'), 'offspring' => [$bird('male', $chick)]];
        $inAll = 'inAllLanguages';
        $checks = [
            'dark-green-looking bird: one joint advice for dark and violet' => $advice($bird('male', 'darkgreen')) === ['dark' => 'tb_dark_or_violet', 'violet' => 'tb_dark_or_violet'],
            'the same look with the darkness stated: dark is settled, no joint advice' => !in_array('tb_dark_or_violet', $advice($bird('male', 'darkgreen', 'sf')), true),
            'lutino (both hidden): one joint advice too, a dark-green-looking chick decides neither' => $advice($bird('male', 'lutino')) === ['dark' => 'tb_dark_or_violet', 'violet' => 'tb_dark_or_violet'],
            'plain green: nothing to test for dark or violet' => $advice($bird('male', 'green')) === [],
            'the advice texts exist in every language' => $inAll('tb_dark_or_violet') && $inAll('tb_dark_or_violet_result'),
            // 助言の中身が本番の計算で成り立つ
            'x aqua, green-series chicks only (2 green, 2 dark-green-looking): not decided' =>
                $top($pair([$bird('male', 'green'), $bird('female', 'green'), $bird('male', 'darkgreen'), $bird('female', 'darkgreen')]), 'sire') === [50.0, 50.0],
            'x aqua, one aqua-dark chick: one dark factor for certain' => $top($pair([$bird('male', 'aqua_dark')]), 'sire') === [100.0, 100.0],
            'x aqua, one violet-aqua chick: one violet factor for certain' => $top($pair([$bird('male', 'violet_aqua')]), 'sire') === [100.0, 100.0],
            'x aqua, a plain aqua chick: not decided' => $top($pair([$bird('male', 'aqua')]), 'sire') === [50.0, 50.0],
            'second generation (dark-green-looking son x aqua): an aqua-dark grandchick decides the grandsire' => $top($gen2('aqua_dark'), 'sire_sire') === [100.0, 100.0],
            'second generation: a violet-aqua grandchick decides the grandsire' => $top($gen2('violet_aqua'), 'sire_sire') === [100.0, 100.0],
        ];
        $bad = array_keys(array_filter($checks, fn($ok) => !$ok));
        return [!$bad, $bad ? 'NG: ' . implode(' / ', $bad) : count($checks) . ' checks OK'];
    });

    // Test 22-11d: 確率の表示は、丸めで「ありえない」「確実」に見せない。0 より大きい確率を「0.0%」と書かず、100 に届かない確率を「100.0%」と書かない。
    // 以前は交配計算の結果の札が number_format(…, 1) をそのまま使い、0.0488% の子を「0.0%」と表示していた。
    $reg('Display: a positive probability is never shown as 0.0%, and a probability below 100 is never shown as 100.0%', function () {
        $d = fn(float $p) => GeneticsCalculator::displayPercent($p);
        $got = [$d(0), $d(1e-11), $d(0.0488), $d(0.0499), $d(0.05), $d(11.94), $d(99.94), $d(99.95), $d(99.9999), $d(100 - 1e-11), $d(100)];
        $want = ['0.0', '0.0', '<0.1', '<0.1', '0.1', '11.9', '99.9', '>99.9', '>99.9', '100.0', '100.0'];
        // 実際の交配: シナモン・オパーリンを cis に持つオス × グリーンのメスの子には、0 より大きく 0.05% 未満の組が…無くてもよいが、
        // どの子の表示も「確率が 0 より大きいなら 0.0 でない・1 未満なら 100.0 でない」を満たす
        $r = (new GeneticsCalculator())->calculateOffspring(['f_mode' => 'phenotype', 'f_baseColor' => 'opaline_cinnamon_green', 'm_mode' => 'phenotype', 'm_baseColor' => 'lutino', 'no_filter' => 1]);
        $bad = [];
        foreach (array_merge($r['phenotype'] ?? [], $r['genotype'] ?? []) as $row) {
            $p = (float)$row['probability']; $text = $d($p * 100);
            if (($p > 1e-11 && $text === '0.0') || ($p < 1 - 1e-11 && $text === '100.0')) $bad[] = "$p => $text";
        }
        $page = (string)file_get_contents(__DIR__ . '/index.php');
        $wired = strpos($page, 'GeneticsCalculator::displayPercent((float)$probValue)') !== false && strpos($page, 'number_format($probValue') === false;
        $ok = $got === $want && !$bad && !empty($r['phenotype']) && $wired;
        return [$ok, $ok ? count($got) . ' values; the result cards use displayPercent' : json_encode([$got, $bad, $wired])];
    });

    // Test 22-11e: 子の数の上限。上限までは正しく計算し、超える入力は計算せずに上限を伝える（桁落ちで「矛盾」と言わない）。
    // 以前は上限が画面にしか無く、家族推定は緑 × アクアに緑とアクアの子 1,100 羽を入れると、成り立つ家系図を矛盾として返していた。
    $reg('Family inference: the offspring limit is enforced on the server, and a full-size family is computed without underflow', function () use ($locusOf) {
        $bird = fn($sex, $color) => ['sex' => $sex, 'phenotype' => ['baseColor' => $color], 'genotype' => []];
        $family = function (int $n) use ($bird) {
            $m = ['sire' => $bird('male', 'green'), 'dam' => $bird('female', 'aqua'), 'offspring' => []];
            for ($i = 0; $i < $n; $i++) $m['offspring'][] = $bird($i % 2 ? 'male' : 'female', $i % 3 ? 'green' : 'aqua');
            try { return (new FamilyEstimatorV3())->estimate($m, 'sire'); } catch (InvalidArgumentException $e) { return ['refused' => true]; }
        };
        $max = AgapornisLoci::MAX_OFFSPRING;
        $full = $family($max); $over = $family($max + 1); $huge = $family(1100);
        $pb = $locusOf($full['loci'] ?? [], 'parblue');
        // アクアのスプリット（野生型アレル + アクアのアレル）。表記は正本から組み立てる
        $data = AgapornisLoci::genotypeData();
        $aqua = $data['byColor']['aqua']['male']['parblue'];
        $carrier = AgapornisLoci::canonicalGenotype('parblue', AgapornisLoci::wildAllele('parblue') . $data['loci']['parblue']['genotypes'][$aqua]['alleles'][0]);
        $checks = [
            'the limit is exposed to the page' => (PageData::constants('ja')['GENOTYPE_DATA']['maxOffspring'] ?? null) === $max && $max >= 30,
            'a family at the limit is computed: sire is split aqua for certain, no contradiction' => empty($pb['inconsistent']) && ($pb['topGenotype'] ?? null) === $carrier && (float)($pb['topPercent'] ?? 0) === 100.0,
            'one more than the limit: an error, no result' => isset($over['refused']) && !isset($over['loci']),
            '1,100 offspring: an error, not a false contradiction' => isset($huge['refused']) && !isset($huge['loci']),
        ];
        $bad = array_keys(array_filter($checks, fn($ok) => !$ok));
        return [!$bad, $bad ? 'NG: ' . implode(' / ', $bad) : count($checks) . ' checks OK'];
    });

    // Test 22-11f: 機械的に作った誤り（演算子・定数の書き換え 60 個の標本、2026-12-20）がすり抜けた箇所。手書きの誤りは「思いついた箇所」に
    // 寄っていて、次の3つは、壊してもどの検査も落ちなかった:
    //   (1) 相の推定が返す「証拠に使った親の数・子の数」、(2) 試し交配の助言を出す条件（確定していない・90% 未満・候補が2つ以上）、
    //   (3) 繁殖計画の目標の required（パーブルー・ダークと、伴性でない座位の変異）と難易度
    $reg('Coverage gaps found by generated mutants: what counts as phase evidence, when a test breeding is proposed, planner target requirements', function () use ($locusOf) {
        $d = AgapornisLoci::genotypeData();
        $wild = fn(string $l) => AgapornisLoci::wildAllele($l);
        // 色の定義の変異アレルと野生型アレルの組（スプリット）。表記は正本から組み立てる
        $split = fn(string $l, string $colour) => AgapornisLoci::canonicalGenotype($l, $wild($l) . $d['loci'][$l]['genotypes'][$d['byColor'][$colour]['male'][$l]]['alleles'][0]);
        $rec = fn(string $sex, string $colour, array $g = []) => ['sex' => $sex, 'phenotype' => ['baseColor' => $colour], 'genotype' => $g];
        // (1) 相の推定の証拠になる記録: シナモンと INO のスプリットのオス
        $son = $rec('male', 'green', ['cinnamon' => $split('cinnamon', 'cinnamon_green'), 'ino' => $split('ino', 'lutino'), AgapornisLoci::RECORD_UNKNOWN_LOCI => []]);
        $calc = new GeneticsCalculator();
        $ev = fn(...$args) => $calc->phasePosterior(...kinOf($son, ...$args))['Z_linked']['informative'];
        $dau = fn(string $c) => ['bird' => $rec('female', $c), 'mate' => $rec('female', 'green')];
        $evidence = [
            'both parents' => $ev($rec('male', 'cinnamon_green'), $rec('female', 'lutino')),
            'sire only' => $ev($rec('male', 'cinnamon_green'), null),
            'dam only' => $ev(null, $rec('female', 'lutino')),
            'two daughters' => $ev(null, null, [$dau('cinnamon_green'), $dau('lutino')]),
            'sire and one daughter' => $ev($rec('male', 'cinnamon_green'), null, [$dau('lutino')]),
            'nobody' => !$ev(null, null),
        ];
        // (2) 試し交配の助言: グリーンのオス × アクアのメス。グリーンの子 1 羽では父のパーブルーは決まらない（助言あり）。
        //     グリーンの子 6 羽では ++ が 94.1%（確定ではないが 90% 以上）→ 助言を出さない
        $tb = function (int $n) use ($rec) {
            $m = ['sire' => $rec('male', 'green'), 'dam' => $rec('female', 'aqua'), 'offspring' => array_map(fn($i) => $rec($i % 2 ? 'male' : 'female', 'green'), range(1, $n))];
            $r = (new FamilyEstimatorV3())->estimate($m, 'sire');
            $pb = array_values(array_filter($r['loci'], fn($x) => $x['locusKey'] === 'parblue'))[0];
            return [$pb['percent'] ?? $pb['candidates'][0]['percent'], count($pb['candidates']), in_array('parblue', array_merge([], ...array_column($r['testBreedings'] ?? [], 'loci')), true)];
        };
        [$top1, $n1, $advised1] = $tb(1); [$top6, $n6, $advised6] = $tb(6);
        // (3) 繁殖計画の目標
        $t = PathFinder::targets();
        $missing = [];
        foreach (AgapornisLoci::colours() as $colour => $def) {
            foreach ($def['genotype'] ?? [] as $l => $g) {
                $info = $d['loci'][$l]['genotypes'][$g] ?? null;
                if ($info === null || $info['wild']) continue;
                // 変異は、必ず required に（その遺伝子型で。伴性はオスとメスの両方の形で）載る
                if (($t[$colour]['required'][$l] ?? null) !== array_values(array_unique([$info['canonical'], AgapornisLoci::ofSex($l, $info['canonical'], 'female') ?? $info['alleles'][0] . 'W']))) $missing[] = "$colour.$l";
            }
        }
        $checks = [
            'phase: a parent or a daughter that shows a colour is evidence, nobody is not' => !array_diff_key($evidence, array_filter($evidence)),
            'test breeding: proposed while the locus is open (1 green chick)' => (float)$top1 < 90 && $n1 >= 2 && $advised1 === true,
            'test breeding: not proposed at 90% or more, even with several candidates left (6 green chicks: 94.1%)' => $top6 === '94.1' && $n6 >= 2 && $advised6 === false,
            'planner targets: every mutant locus of a colour is required' => !$missing,
            'planner targets: green requires only parblue and dark; dilute green adds dilute; lutino adds ino in the form of each sex' =>
                array_keys($t['green']['required']) === ['parblue', 'dark'] && array_keys($t['dilute_green']['required']) === ['parblue', 'dark', 'dilute']
                && array_keys($t['lutino']['required']) === ['parblue', 'ino'] && $t['lutino']['required']['ino'] === ['inoino', 'inoW'],
        ];
        $bad = array_keys(array_filter($checks, fn($ok) => !$ok));
        return [!$bad, $bad ? 'NG: ' . implode(' / ', $bad) . ' ' . json_encode([$evidence, [$top1, $n1, $advised1], [$top6, $n6, $advised6], array_slice($missing, 0, 5)]) : count($checks) . ' checks OK'];
    });

    // Test 22-11g: 機械的に作った誤りの全数（853 個、2026-12-20）がすり抜けた箇所のうち、数値と判定に効くもの。
    //   (1) 紛れる見た目（ダークグリーン）の曾祖父母: 2座位を同時に推定するときの創始個体の事前分布（座位ごとの積）
    //   (2) 対象が父のとき、母側だけにある矛盾を見つける（以前の試験は、対象より前の側の矛盾しか通っていなかった）
    //   (3) 配偶子の組み合わせの確率は正で、合計 1  (4) 表示の丸めの境界（浮動小数の誤差の幅ちょうど）
    //   (5) 登録画面へ渡す「もう一方の読み方」の表  (6) アレルが無いときは発現していない  (7) 読めない座位の一覧と、色の引き当て
    //   (8) 繁殖計画の目標の「近親交配の世代制限」は、INO・ファローが発現している色だけ
    $reg('Coverage gaps found by the full sweep of generated mutants: joint founder prior, contradiction on the other side, gamete products, display boundaries, injected tables', function () {
        $d = AgapornisLoci::genotypeData();
        $rec = fn(string $sex, ?string $colour, array $g = []) => ['sex' => $sex, 'phenotype' => $colour ? ['baseColor' => $colour] : [], 'genotype' => $g];
        $locus = fn(array $r, string $l) => array_values(array_filter($r['loci'], fn($x) => $x['locusKey'] === $l))[0];
        // (1) 父方の曾祖父がダークグリーン（ダーク1因子かバイオレット1因子か、半々）。父の父・父は記録なし。
        //     曾祖父が変異アレルを渡す確率は 1/4、ほかの祖先は等頻度（1/2）なので、父の父方のアレルは (1/4 + 1/2) / 2 = 3/8、母方は 1/2。
        //     父: 野生型ホモ 5/8 × 1/2 = 31.25%、ヘテロ 50%、変異ホモ 3/8 × 1/2 = 18.75%（ダークもバイオレットも同じ）
        $r1 = (new FamilyEstimatorV3())->estimate(['sire' => $rec('male', null), 'sire_sire' => $rec('male', null), 'sire_sire_sire' => $rec('male', 'darkgreen')], 'sire');
        $probs = function (string $l) use ($r1, $locus) { return array_column($locus($r1, $l)['candidates'], 'percent'); };
        // (2) 母はアクア、母の両親は「パーブルーは野生型」と確かめた記録 → 母側が矛盾。対象は父
        $w = ['parblue' => AgapornisLoci::wildGenotype('parblue'), AgapornisLoci::RECORD_UNKNOWN_LOCI => []];
        $r2 = (new FamilyEstimatorV3())->estimate(['sire' => $rec('male', 'green'), 'dam' => $rec('female', 'aqua'),
            'dam_sire' => $rec('male', 'green', $w), 'dam_dam' => $rec('female', 'green', $w)], 'sire');
        // (3)
        $half = ['a' => 0.5, 'b' => 0.5];
        $kids = GametesGenerator::combineGametes($half, $half);
        ksort($kids);
        // (7) 読めない値は、LOCI にある座位だけを挙げる。LOCI に無い名前・null・空文字は「書いていない」
        $aqua = $d['byColor']['aqua']['male'];
        $limit = fn(string $c) => array_values(array_unique(array_map(fn($k) => AgapornisLoci::HEALTH_RULES['lineages'][$k]['limit'], inner('PathFinder', 'shownLineages')(AgapornisLoci::colours()[$c]['genotype']))));
        $checks = [
            'joint founder prior: a look-alike great-grandparent gives the sire 50 / 31.3 / 18.8 at dark and at violet' =>
                $probs('dark') === ['50.0', '31.3', '18.8'] && $probs('violet') === ['50.0', '31.3', '18.8'],
            'contradiction on the dam side is reported when the target is the sire' => !empty($locus($r2, 'parblue')['inconsistent']),
            'gamete products are positive and sum to 1' => array_values($kids) === [0.25, 0.5, 0.25] && count($kids) === 3,
            'display: exactly the floating-point tolerance is 0.0 / 100.0, inside it is <0.1 / >99.9' =>
                [GeneticsCalculator::displayPercent(1e-9), GeneticsCalculator::displayPercent(100 - 1e-9), GeneticsCalculator::displayPercent(0.04), GeneticsCalculator::displayPercent(99.96)]
                    === ['0.0', '100.0', '<0.1', '>99.9'],
            'dark green has another reading, green has none' => AgapornisLoci::violetLookalike(['baseColor' => 'darkgreen']) !== null && AgapornisLoci::violetLookalike(['baseColor' => 'green']) === null,
            'no alleles: not expressed' => inner('AgapornisLoci', 'isExpressedAlleles')('dark', []) === false,
            'invalidLoci: only loci of LOCI with an unreadable value' =>
                inner('AgapornisLoci', 'invalidLoci')(['bogus' => 'zz', 'dark' => null, 'violet' => '', 'parblue' => 'zz']) === ['parblue'],
            'findColorKey: unknown keys and empty values are ignored' =>
                AgapornisLoci::findColorKey(['bogus' => 'zz'] + $aqua) === 'aqua' && AgapornisLoci::findColorKey($aqua + ['dark' => '']) === 'aqua',
            'plans: inbreeding limit (2 generations) only where INO, pallid or fallow is expressed' =>
                [$limit('lutino'), $limit('fallow_pale_darkgreen'), $limit('green'), $limit('opaline_darkgreen'), $limit('aqua')] === [[2], [2], [], [], []],
        ];
        $bad = array_keys(array_filter($checks, fn($ok) => !$ok));
        return [!$bad, $bad ? 'NG: ' . implode(' / ', $bad) . ' ' . json_encode([$probs('dark'), $probs('violet'), $kids]) : count($checks) . ' checks OK'];
    });

    // Test 22-11h: 機械的に作った誤りの台帳の穴（記録の読み取りと相の推定）。壊れた記録は、壊れた箇所の数だけエラーを返す。
    //   記録の相の確率は、形が合うものだけを使う。相の推定は、読めない子・何も分からない子を飛ばして残りの子を使う
    $reg('Coverage gaps of generated mutants (records and phase): every broken part of a record is reported, recorded phase weights are used only when well-formed, unreadable chicks are skipped', function () {
        $d = AgapornisLoci::genotypeData(); $calc = new GeneticsCalculator();
        $wa = fn(string $l) => AgapornisLoci::wildAllele($l);
        $mut = fn(string $l, string $colour) => array_values(array_filter($d['loci'][$l]['genotypes'][$d['byColor'][$colour]['male'][$l]]['alleles'], fn($a) => $a !== $wa($l)))[0];
        $Z = AgapornisLoci::LINKAGE_GROUPS['Z_linked']['loci']; $A = AgapornisLoci::LINKAGE_GROUPS['autosomal_1']['loci'];
        $zw = array_combine($Z, array_map($wa, $Z)); $aw = array_combine($A, array_map($wa, $A));
        $U = AgapornisLoci::RECORD_UNKNOWN_LOCI; $PW = AgapornisLoci::RECORD_PHASE_WEIGHTS;
        $run = fn(array $g, string $colour = 'green') => $calc->calculateOffspring(['f_mode' => 'fromdb', 'f_db_genotype' => json_encode($g), 'f_db_baseColor' => $colour, 'm_mode' => 'genotype', 'no_filter' => 1]);
        $errs = fn(array $r) => array_map(fn($e) => $e['code'] . ':' . ($e['locus'] ?? $e['group'] ?? $e['value'] ?? ''), $r['errors'] ?? []);
        $phase = fn(array $r) => array_map(fn($e) => $e['code'] . ':' . ($e['value'] ?? ''), array_values(array_filter($r['assumptions'] ?? [], fn($x) => strpos($x['code'], 'phase_') === 0)));
        $homZ = []; foreach ($Z as $l) $homZ[$l] = AgapornisLoci::wildGenotype($l, 'male');
        // (1) 壊れた記録
        $broken = [
            'two non-string values' => $errs($run(['dark' => ['x'], 'violet' => 5])),
            'two unreadable values' => $errs($run(['dark' => 'zz', 'violet' => 'zz'])),
            'Z1 is not a haplotype (loci written homozygous)' => $errs($run(['Z_linked' => ['Z1' => 'junk', 'Z2' => $zw]] + $homZ)),
            'Z2 is not a haplotype (loci written homozygous)' => $errs($run(['Z_linked' => ['Z1' => $zw, 'Z2' => 'junk']] + $homZ)),
            'unknown allele on Z1 only' => $errs($run(['Z_linked' => ['Z1' => ['cinnamon' => 'zz'] + $zw, 'Z2' => $zw]])),
            'unknown allele on Z2 only' => $errs($run(['Z_linked' => ['Z1' => $zw, 'Z2' => ['cinnamon' => 'zz'] + $zw]])),
            'both groups broken' => $errs($run(['Z_linked' => ['Z1' => 'junk', 'Z2' => $zw], 'autosomal_1' => ['chr1' => 'junk', 'chr2' => $aw]])),
            'unreadable Z locus and broken autosomal haplotypes' => $errs($run(['cinnamon' => 'zz', 'autosomal_1' => ['chr1' => 'junk', 'chr2' => $aw]])),
        ];
        $wantBroken = [
            'two non-string values' => ['invalid_genotype:dark', 'invalid_genotype:violet'], 'two unreadable values' => ['invalid_genotype:dark', 'invalid_genotype:violet'],
            'Z1 is not a haplotype (loci written homozygous)' => ['invalid_haplotype:Z_linked'], 'Z2 is not a haplotype (loci written homozygous)' => ['invalid_haplotype:Z_linked'],
            'unknown allele on Z1 only' => ['invalid_haplotype:Z_linked'], 'unknown allele on Z2 only' => ['invalid_haplotype:Z_linked'],
            'both groups broken' => ['invalid_haplotype:Z_linked', 'invalid_haplotype:autosomal_1'],
            'unreadable Z locus and broken autosomal haplotypes' => ['invalid_genotype:cinnamon', 'invalid_haplotype:autosomal_1'],
        ];
        // (2) 記録の相の確率の形。シナモンと INO のスプリットのオス（相は不明）× グリーンのメス: レースウイングの娘は
        //     cis なら 0.485 / 2、trans なら 0.015 / 2。確率を使えなければ半々（0.125）
        $cin = $mut('cinnamon', 'cinnamon_green'); $ino = $mut('ino', 'lutino');
        $h = fn(string $c, string $i) => ['cinnamon' => $c, 'ino' => $i] + $zw;
        $cisA = [$h($cin, $ino), $h($wa('cinnamon'), $wa('ino'))]; $trA = [$h($cin, $wa('ino')), $h($wa('cinnamon'), $ino)];
        $base = ['Z_linked' => ['Z1' => $cisA[0], 'Z2' => $cisA[1]], 'phase_known' => false, $U => []];
        $lace = function (array $rows) use ($run, $base, $PW, $phase) {
            $r = $run($base + [$PW => ['Z_linked' => $rows]]); $p = 0.0;
            foreach ($r['phenotype'] ?? [] as $row) if ($row['colorKey'] === 'cinnamon_ino_green') $p += $row['probability'];
            return [round($p, 6), $phase($r)];
        };
        $weights = [];
        foreach ([
            'four-element rows' => [[$cisA[0], $cisA[1], 0.9, 'x'], [$trA[0], $trA[1], 0.1, 'x']],
            'first chromosome is not a haplotype' => [['x', $cisA[1], 0.9], [$trA[0], $trA[1], 0.1]],
            'second chromosome is not a haplotype' => [[$cisA[0], 'x', 0.9], [$trA[0], $trA[1], 0.1]],
            'a weight that is not a number' => [[$cisA[0], $cisA[1], 'abc'], [$trA[0], $trA[1], 1.0]],
            'a negative weight' => [[$cisA[0], $cisA[1], -0.5], [$trA[0], $trA[1], 1.5]],
            'a row that is not a list' => ['x', [$trA[0], $trA[1], 1.0]],
        ] as $name => $rows) $weights[$name] = $lace($rows);
        $ignored = array_keys(array_filter($weights, fn($x) => $x !== [0.125, ['phase_unknown:']]));
        $zero = $lace([[$cisA[0], $cisA[1], 1.0], [$trA[0], $trA[1], 0.0]]);
        // (3) 「不明」の座位を、羽色のヘテロ（シーグリーンの tq/aq）で連鎖する組へ置く: 相は半々の推定として残る。ハプロタイプが欠けていればエラー
        $D = $mut('dark', 'darkgreen');
        $st = ['autosomal_1' => ['chr1' => ['dark' => $D, 'parblue' => $wa('parblue')], 'chr2' => $aw], $U => ['parblue']];
        $sea = fn(array $x) => (function (array $r) use ($phase, $errs) { return [$phase($r), $errs($r)]; })($run($x + $st, 'seagreen_dark'));
        $placed = [
            'phase known' => $sea([]), 'phase unknown' => $sea(['phase_known_autosomal_1' => false]),
            'the unknown locus is absent from the haplotypes' => $sea(['autosomal_1' => ['chr1' => ['dark' => $D], 'chr2' => ['dark' => $wa('dark')]]]),
            'second chromosome missing' => $sea(['autosomal_1' => ['chr1' => ['dark' => $D, 'parblue' => $wa('parblue')]]]),
        ];
        $est = [['phase_estimated:50.0'], []];
        $even = [['phase_unknown:'], []]; $wantPlaced = ['phase known' => $even, 'phase unknown' => $even, 'the unknown locus is absent from the haplotypes' => $even, 'second chromosome missing' => [[], ['invalid_haplotype:autosomal_1']]];
        // (4) 相の推定
        $split = fn(string $l, string $colour) => AgapornisLoci::canonicalGenotype($l, $wa($l) . $mut($l, $colour));
        $rec = fn(string $sex, ?string $colour, array $g = []) => ['sex' => $sex, 'phenotype' => $colour ? ['baseColor' => $colour] : [], 'genotype' => $g];
        $son = $rec('male', 'green', ['cinnamon' => $split('cinnamon', 'cinnamon_green'), 'ino' => $split('ino', 'lutino'), 'opaline' => AgapornisLoci::wildGenotype('opaline'), $U => []]);
        $cis = function (array $post) use ($wa) {
            foreach ($post['Z_linked']['arrangements'] ?? [] as $a) {
                if (count(array_filter(['cinnamon', 'ino'], fn($l) => $a['haps'][0][$l] !== $wa($l))) !== 1) return $a['probability'];
            }
            return null;
        };
        $dau = fn(string $c) => ['bird' => $rec('female', $c), 'mate' => $rec('female', 'green')];
        $two = [$dau('cinnamon_green'), $dau('lutino')];
        $post = fn(array $kids, ?array $sire = null, ?array $dam = null) => $calc->phasePosterior(...kinOf($son, $sire, $dam, $kids));
        $p0 = $post($two);
        $e4 = 0.015 ** 2 / (0.015 ** 2 + 0.485 ** 2);
        $same = fn(array $p) => abs($cis($p) - $e4) < 1e-9;
        // 性別が不明のグリーンの子: 息子なら何も言えず（尤度 1）、娘なら父の Z が野生型（cis 0.485、trans 0.015）。半々で平均する
        $pu = $post([['bird' => $rec('', 'green'), 'mate' => $rec('female', 'green')]]);
        $eu = (0.5 + 0.5 * 0.485) / ((0.5 + 0.5 * 0.485) + (0.5 + 0.5 * 0.015));
        // 3座位がヘテロのオス（並べ方 4 通り）でも、娘1羽で決まることがある
        $son3 = $rec('male', 'green', ['cinnamon' => $split('cinnamon', 'cinnamon_green'), 'ino' => $split('ino', 'lutino'), 'opaline' => $split('opaline', 'opaline_green'), $U => []]);
        $p3 = $calc->phasePosterior(...kinOf($son3, null, null, [$dau('lutino')]));
        // 記録どうしが成り立たない: 父も母も Z は野生型と確かめた記録
        $wildZ = fn(string $sex) => array_combine($Z, array_map(fn($l) => AgapornisLoci::wildGenotype($l, $sex), $Z)) + [$U => []];
        $bad = $post([], $rec('male', 'green', $wildZ('male')), $rec('female', 'green', $wildZ('female')));
        // 並べ方の 0 番は cis（変異アレルが同じ染色体）: ダーク1因子でアクアのスプリットのオス
        $aq = $mut('parblue', 'aqua');
        $first = $calc->phasePosterior(...kinOf($rec('male', 'darkgreen', ['dark' => AgapornisLoci::canonicalGenotype('dark', $wa('dark') . $D),
            'parblue' => AgapornisLoci::canonicalGenotype('parblue', $wa('parblue') . $aq), $U => []]), null, null))['autosomal_1']['arrangements'][0]['haps'] ?? null;
        $checks = [
            'broken records: one error per broken part' => $broken === $wantBroken,
            'recorded phase weights: malformed rows are ignored (equal weights)' => !$ignored,
            'recorded phase weights: a zero weight is a valid weight (cis for certain)' => $zero === [0.2425, ['phase_estimated:100.0']],
            'unknown locus filled as a heterozygote into the haplotypes: the two ways are equal, so the phase is unknown, not estimated; missing chromosome is an error' => $placed === $wantPlaced,
            'phase: two daughters decide (baseline)' => $same($p0),
            'phase: an entry without a bird is skipped, the others are used' => $same($post(array_merge([['bird' => null]], $two))),
            'phase: an unreadable chick is skipped, the others are used' => $same($post(array_merge([['bird' => $rec('female', null)]], $two))),
            'phase: a chick that tells nothing (a son with neither a colour nor a value of the group) is skipped, the others are used' => $same($post(array_merge([['bird' => $rec('male', null, ['parblue' => AgapornisLoci::wildGenotype('parblue')]), 'mate' => null]], $two))),
            'phase: a green chick of unknown sex counts half as a daughter' => abs($cis($pu) - $eu) < 1e-9,
            'phase: three loci give four arrangements, and one daughter tells something' => count($p3['Z_linked']['arrangements']) === 4 && $p3['Z_linked']['informative'],
            'phase: the first arrangement listed is cis (both mutant alleles on one chromosome)' =>
                $first !== null && in_array(['dark' => $D, 'parblue' => $aq], [$first[0], $first[1]], false),
            'phase: records that cannot hold together are not informative and not consistent' =>
                $bad['Z_linked']['consistent'] === false && $bad['Z_linked']['informative'] === false && $cis($bad) === null,
        ];
        $failed = array_keys(array_filter($checks, fn($ok) => !$ok));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) . ' ' . json_encode([array_diff_key($broken, array_filter($broken, fn($v, $k) => $v === $wantBroken[$k], ARRAY_FILTER_USE_BOTH)), $ignored, $zero, $placed, $cis($pu), $p3['Z_linked']['informative']]) : count($checks) . ' checks OK'];
    });

    // Test 22-11i: 機械的に作った誤りの台帳の穴（交配計算の一覧と、記録の読み方）。
    //   (1) 遺伝子型の一覧は、組み合わせが多くても全部
    //   (2) 子の登録の下書き: 相が決まらない組だけを外す  (3) スプリットは、発現している座位の後ろの座位も数える
    //   (4) 空の記録は記録なし  (5) 「不明」の座位を羽色で埋める: メスの Z・相が確定の記録・後ろの座位  (6) 記録の座位の読み方
    $reg('Coverage gaps of generated mutants (calculator lists and records): the genotype list is complete, record drafts, splits, unknown loci filled from the colour', function () {
        $d = AgapornisLoci::genotypeData(); $c = new GeneticsCalculator();
        $wa = fn(string $l) => AgapornisLoci::wildAllele($l);
        $mut = fn(string $l, string $colour) => array_values(array_filter($d['loci'][$l]['genotypes'][$d['byColor'][$colour]['male'][$l]]['alleles'], fn($a) => $a !== $wa($l)))[0];
        $split = fn(string $l, string $colour) => AgapornisLoci::canonicalGenotype($l, $wa($l) . $mut($l, $colour));
        $U = AgapornisLoci::RECORD_UNKNOWN_LOCI;
        $Z = AgapornisLoci::LINKAGE_GROUPS['Z_linked']['loci']; $A = AgapornisLoci::LINKAGE_GROUPS['autosomal_1']['loci'];
        $zw = array_combine($Z, array_map($wa, $Z)); $aw = array_combine($A, array_map($wa, $A));
        // (1) 連鎖する組が 240 通り（どれも 1/256 か 1/128）× 連鎖しない座位 k 個が両親ともヘテロ（座位ごとに 1/4・1/2・1/4）
        $het = function (int $k) use ($split) {
            $in = ['f_ino' => $split('ino', 'lutino'), 'f_cinnamon' => $split('cinnamon', 'cinnamon_green'), 'f_opaline' => $split('opaline', 'opaline_green'),
                'f_dark' => $split('dark', 'darkgreen'), 'f_parblue' => $split('parblue', 'aqua'),
                'm_dark' => $split('dark', 'darkgreen'), 'm_parblue' => $split('parblue', 'turquoise')];
            foreach (array_slice(AgapornisLoci::independentLoci(), 0, $k) as $l) {
                $a = array_map('strval', array_keys(AgapornisLoci::LOCI[$l]['alleles']));
                foreach (['f', 'm'] as $side) $in[$side . '_' . $l] = AgapornisLoci::canonicalGenotype($l, $a[0] . $a[1]);
            }
            return $in;
        };
        $linked = array_column($c->calculateOffspring($het(0))['genotype'], 'probability'); $k = 4;   // ヘテロの座位が4つ増えると、3^4 倍の通り数
        $rows = array_column($c->calculateOffspring($het($k))['genotype'], 'probability');
        // (2)(3) ダークグリーン（ダーク1因子）のオス × シナモンのメス。息子はみなシナモンのスプリット。
        //        グリーンのオス（シナモンのスプリット）× グリーンのメス: グリーンの息子は Z の対が2通り（相は書けない）、常染色体の組は1通り
        $byKey = function (array $r, string $key, string $sex) { foreach ($r['phenotype'] ?? [] as $row) if ($row['colorKey'] === $key && $row['sex'] === $sex) return $row; return null; };
        $r2 = $c->calculateOffspring(['f_mode' => 'phenotype', 'f_baseColor' => 'darkgreen', 'f_darkness' => 'sf', 'm_mode' => 'phenotype', 'm_baseColor' => 'cinnamon_green']);
        $r3 = $c->calculateOffspring(['f_cinnamon' => $split('cinnamon', 'cinnamon_green'), 'offspring_records' => 1]);
        $draft = $byKey($r3, 'green', 'male')['record'] ?? null;
        // (4)
        $fromdb = fn(string $side, string $json, string $colour, array $more = []) => $c->calculateOffspring([$side . '_mode' => 'fromdb', $side . '_db_genotype' => $json, $side . '_db_baseColor' => $colour,
            ($side === 'f' ? 'm' : 'f') . '_mode' => 'genotype', 'no_filter' => 1] + $more);
        $codes = fn(array $r, string $k) => array_column($r[$k] ?? [], 'code');
        $share = function (array $r, callable $f) { $p = 0.0; foreach ($r['phenotype'] ?? [] as $row) if ($f($row)) $p += $row['probability']; return $p; };
        $empty = $fromdb('f', '[]', 'lutino');
        // (5) メスの記録（Z は1本）で ino が不明・羽色はルチノー: 息子はみな ino のスプリット
        $inoA = $mut('ino', 'lutino'); $cin = $mut('cinnamon', 'cinnamon_green'); $op = $mut('opaline', 'opaline_green');
        $hen = $fromdb('m', json_encode(['Z_linked' => ['Z1' => $zw, 'Z2' => null], $U => ['ino']]), 'lutino');
        //     オスの記録: シナモンとオパーリンが同じ Z（相は確定）、ino は不明・羽色はルチノー → 相の前提は出ない
        $cock = ['Z_linked' => ['Z1' => ['cinnamon' => $cin, 'opaline' => $op] + $zw, 'Z2' => $zw], $U => ['ino']];
        $known = $fromdb('f', json_encode($cock), 'lutino');
        $phaseCodes = array_values(array_filter($codes($known, 'assumptions'), fn($x) => strpos($x, 'phase_') === 0));
        //     ハプロタイプの片方が壊れている記録: 例外でなくエラー
        $brokenFill = [];
        foreach (['Z1' => 'junk', 'Z2' => 'junk'] as $f => $v) {
            try { $brokenFill[$f] = $codes($fromdb('f', json_encode(['Z_linked' => [$f => $v] + $cock['Z_linked'], $U => ['ino']]), 'lutino'), 'errors'); }
            catch (\Throwable $e) { $brokenFill[$f] = ['exception: ' . $e->getMessage()]; }
        }
        //     「不明」が2座位（パーブルーはヘテロで埋まる・シナモンはその後ろ）: シナモンも羽色どおりに埋まる（娘はみなシナモン）
        $D = $mut('dark', 'darkgreen');
        $late = $fromdb('f', json_encode(['autosomal_1' => ['chr1' => ['dark' => $D, 'parblue' => $wa('parblue')], 'chr2' => $aw], $U => ['parblue', 'cinnamon']]), 'cinnamon_seagreen_dark');
        // (6)
        $read = fn(array $raw, string $l) => GeneticsCalculator::recordLocusGenotype($raw, $l);
        $checks = [
            'the genotype list is complete: every combination is listed, however rare, and the sum is 1' =>
                count($rows) === count($linked) * 3 ** $k && abs(array_sum($rows) - 1) < 1e-9 && abs(min($rows) - min($linked) * 0.25 ** $k) < 1e-15 && min($rows) < 0.0001,
            'splits: a hidden allele at a locus after an expressed one is listed (dark green son split cinnamon)' => ($byKey($r2, 'darkgreen', 'male')['splits'] ?? null) === [$cin],
            'record draft: the group whose phase is open is left out, the other group is kept' =>
                $draft !== null && array_keys($draft['haplotypes']) === ['autosomal_1'] && $draft['unknown'] === ['cinnamon'],
            'an empty record is no record: read by colour, or record_missing' =>
                abs($share($empty, fn($x) => $x['sex'] === 'female' && $x['colorKey'] === 'lutino') - 0.5) < 1e-12
                && $codes($fromdb('f', '[]', ''), 'errors') === ['record_missing'],
            'unknown ino of a hen recorded with one Z, lutino: every son is split ino' =>
                !$codes($hen, 'errors') && abs($share($hen, fn($x) => $x['sex'] === 'male' && $x['splits'] === [$inoA]) - 0.5) < 1e-12,
            'unknown ino filled homozygous into a phase-known record: the phase stays known' => !$codes($known, 'errors') && !$phaseCodes,
            'unknown ino filled into broken haplotypes: an error, not an exception' => $brokenFill === ['Z1' => ['invalid_haplotype'], 'Z2' => ['invalid_haplotype']],
            'two unknown loci, the first filled heterozygous: the second is filled too (all daughters cinnamon)' =>
                !$codes($late, 'errors') && abs($share($late, fn($x) => $x['sex'] === 'female' && strpos($x['colorKey'], 'cinnamon') !== false) - 0.5) < 1e-12,
            'record reading: the field of the locus itself is read, the field of another locus is not' =>
                $read(['cinnamon' => $split('cinnamon', 'cinnamon_green')], 'cinnamon') === $split('cinnamon', 'cinnamon_green')
                && $read(['opaline' => AgapornisLoci::wildGenotype('opaline', 'male')], 'cinnamon') === null,
            'record reading: an autosomal locus written only in the haplotypes' =>
                $read(['autosomal_1' => ['chr1' => ['dark' => $D] + $aw, 'chr2' => $aw]], 'dark') === $split('dark', 'darkgreen'),
            'record reading: one Z of a cock lacks the locus: unreadable; a hen with one Z: hemizygous' =>
                $read(['Z_linked' => ['Z1' => ['ino' => $inoA] + $zw, 'Z2' => array_diff_key($zw, ['ino' => 1])]], 'ino') === null
                && $read(['Z_linked' => ['Z1' => ['ino' => $inoA] + $zw, 'Z2' => null]], 'ino') === $d['byColor']['lutino']['female']['ino'],
        ];
        $failed = array_keys(array_filter($checks, fn($ok) => !$ok));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) . ' ' . json_encode([count($rows), array_sum($rows), $draft, $phaseCodes, $brokenFill]) : count($checks) . ' checks OK'];
    });

    // Test 22-11j: 機械的に作った誤りの台帳の穴（家族推定）。事前分布への依存の印・性別が不明の子・記録の読み方・確定と助言の境界・
    //   試し交配の文言の選び方・注釈。期待値は手計算（各項目の注釈）
    $reg('Coverage gaps of generated mutants (family inference): prior-sensitivity mark, chicks of unknown sex, record notations, the 99% / 90% / 50% boundaries, which test breeding is proposed', function () {
        $d = AgapornisLoci::genotypeData();
        $wa = fn(string $l) => AgapornisLoci::wildAllele($l);
        $mut = fn(string $l, string $colour) => array_values(array_filter($d['loci'][$l]['genotypes'][$d['byColor'][$colour]['male'][$l]]['alleles'], fn($a) => $a !== $wa($l)))[0];
        $split = fn(string $l, string $colour) => AgapornisLoci::canonicalGenotype($l, $wa($l) . $mut($l, $colour));
        $U = AgapornisLoci::RECORD_UNKNOWN_LOCI;
        $Z = AgapornisLoci::LINKAGE_GROUPS['Z_linked']['loci']; $zw = array_combine($Z, array_map($wa, $Z));
        $rec = fn(?string $sex, ?string $colour, array $g = []) => ['sex' => $sex, 'phenotype' => $colour ? ['baseColor' => $colour] : [], 'genotype' => $g];
        $kids = fn(int $n, string $c = 'green') => array_map(fn($i) => $rec($i % 2 ? 'male' : 'female', $c), range(1, $n));
        $est = fn(array $m, string $t) => (new FamilyEstimatorV3())->estimate($m, $t);
        $row = fn(array $r, string $l) => array_values(array_filter($r['loci'], fn($x) => $x['locusKey'] === $l))[0];
        $cands = fn(array $r, string $l) => array_map('floatval', array_column($row($r, $l)['candidates'], 'exactPercent', 'genotype'));
        $tb = fn(array $r) => array_map(fn($t) => [$t['loci'][0], $t['recommendationKey'], $t['params']['genotype'] ?? null], $r['testBreedings']);
        $dw = AgapornisLoci::wildGenotype('dilute'); $dil = $split('dilute', 'dilute_green');
        $conf = fn(string $sex, string $g) => $rec($sex, 'green', ['dilute' => $g, $U => []]);   // ダイリュートの遺伝子型を確かめた記録
        // (2) 事前分布への依存の印（一番の候補が入れ替わるか、その確率が 10 ポイントより大きく動く）。
        //     グリーンのオス × ダイリュートのメス、グリーンの子 n 羽: 父が ++ の確率は、等頻度なら 1/(1 + 2/2^n)、まれなら 1/(1 + (2/9)/2^n)。
        //     n=3: 80.0 → 97.3（17.3 動く: 印あり）。n=4: 88.9 → 98.6（9.7: 印なし）
        $pc = fn($r) => GeneticsCalculator::displayPercent((float)$r['topPercent']);
        $sens = fn(int $n) => $row($est(['sire' => $rec('male', 'green'), 'dam' => $rec('female', 'dilute_green'), 'offspring' => $kids($n)], 'sire'), 'dilute');
        //     判定は丸める前の確率で行う: 父（羽色なし）の父はグリーン（創始個体）・父の母と母は +dil と確かめた記録、グリーンの子 2 羽。
        //     父の父が dil を渡す確率 q は等頻度 1/3・まれ 1/11。父は ++ (1-q)/2・+dil 1/2・dildil q/2、子の尤度は 1・9/16・1/4
        //     → ++ は 50.79% と 60.84%。表示は 50.8 と 60.8（差 10.0）だが、動きは 10.05 ポイントなので印が付く（以前は表示の差で判定し、付かなかった）
        $ten = $row($est(['sire' => $rec('male', null), 'sire_sire' => $rec('male', 'green'), 'sire_dam' => $conf('female', $dil), 'dam' => $conf('female', $dil), 'offspring' => $kids(2)], 'sire'), 'dilute');
        //     同率: 父 +dil・母 ++（どちらも確かめた記録）の息子は、どちらの事前分布でも ++ と +dil が半々（創始個体の事前分布が入らない）
        $tie = $est(['sire' => $conf('male', $dil), 'dam' => $conf('female', $dw), 'offspring' => [$rec('male', 'green')]], 'offspring_0');
        // (3) 性別が不明の子の性別は、ほかの伴性座位から決まる。グリーンの両親にオパーリンの子（メスに決まる）:
        //     父のシナモンは ++ 1/4 × 1 と +cin 1/2 × 1/2 で半々、ino は ++ 1/9・+pld 2/9 × 1/2・+ino 2/9 × 1/2 で 1/3 ずつ
        $green = ['sire' => $rec('male', 'green'), 'dam' => $rec('female', 'green')];
        $e1 = $est($green + ['offspring' => [$rec(null, 'opaline_green')]], 'sire');
        //     ino が矛盾している家系図（グリーンのメスからルチノーの息子）でも、オパーリンの証拠で性別を決める（シナモンは上と同じ半々）
        $e2 = $est($green + ['offspring' => [$rec('male', 'lutino'), $rec(null, 'opaline_green')]], 'sire');
        //     どちらの性別でも成り立たない座位（父の ino は野生型と確かめた記録、子はルチノー）があっても、ほかの座位は計算できる
        $inoWild = ['ino' => AgapornisLoci::wildGenotype('ino', 'male'), $U => []];
        $e3 = null; $e3err = '';
        try { $e3 = $est(['sire' => $rec('male', 'green', $inoWild), 'dam' => $rec('female', 'green'), 'offspring' => [$rec(null, 'lutino')]], 'dam'); } catch (\Throwable $e) { $e3err = $e->getMessage(); }
        //     ino はメス・オパーリンの記録（アレル2つ）はオス、と食い違う子: 性別の証拠が無いのと同じ半々で読む。
        //     父のシナモン: ++ 1/4 × 1、+cin 1/2 × (1/2 × 1 + 1/2 × 1/2) → 40 : 60
        $e4 = null; $e4err = '';
        try { $e4 = $est($green + ['offspring' => [$rec(null, 'lutino', ['opaline' => $split('opaline', 'opaline_green')])]], 'sire'); } catch (\Throwable $e) { $e4err = $e->getMessage(); }
        // (4) 記録の読み方
        $inoA = $mut('ino', 'lutino'); $henIno = $d['byColor']['lutino']['female']['ino'];
        $o1 = $est(['sire' => $rec('male', 'green', ['ino' => '', 'Z_linked' => ['Z1' => ['ino' => $inoA] + $zw, 'Z2' => $zw]])], 'sire');   // 欄は空文字、ハプロタイプに ino
        $clash = ['ino' => AgapornisLoci::wildGenotype('ino', 'male'), 'Z_linked' => ['Z1' => ['ino' => $inoA] + $zw, 'Z2' => $zw], $U => []];   // 欄とハプロタイプの食い違い: どの計算も、ハプロタイプの値で読む
        $o1b = $row($est(['sire' => $rec('male', 'green', $clash)], 'sire'), 'ino');
        $o2 = $est(['dam' => $rec('female', null, ['ino' => $d['byColor']['lutino']['male']['ino'], $U => []])], 'dam');   // メスのホモ表記 → ヘミ接合
        $o3 = $est(['dam' => $rec('female', null, ['ino' => $split('ino', 'lutino'), $U => []])], 'dam');                  // メスにヘテロの表記 → 無効
        $o4 = $est(['sire' => $rec('male', null, ['ino' => $henIno, $U => []])], 'sire');                                    // オスにヘミ接合の表記 → 無効
        // (5) 境界。99.0%: 父の両親は ++ と +dil（確かめた記録）→ 父は半々。母は +dil、グリーンの子 16 羽 → ++ = 1 / (1 + (3/4)^16) = 99.0%（確定）
        $g99 = $row($est(['sire' => $rec('male', 'green'), 'sire_sire' => $conf('male', $dw), 'sire_dam' => $conf('female', $dil), 'dam' => $conf('female', $dil), 'offspring' => $kids(16)], 'sire'), 'dilute');
        //     90.0%: グリーンの両親、グリーンの娘 4 羽と息子（対象）。父が ino 座位のヘテロである確率は 4/16 ÷ (1 + 4/16) = 0.2、息子は ++ が 1 - 0.2/2 = 90.0%。
        //     90% 以上なので、ino の試し交配は勧めない（候補は 3 つ残っている）
        $r90 = $est($green + ['offspring' => array_merge([$rec('male', 'green')], array_fill(0, 4, $rec('female', 'green')))], 'offspring_0');
        //     オリーブ（ダーク2因子）のオスのバイオレット: 相手がアクアなら子はみなグリーン系（Dd）だが、ダークが Dd と決まっているので、
        //     ダークグリーンの見た目の子は vv、バイオレットダークグリーンの子は Vv と読める。事前は vv 1/4・Vv 1/2・VV 1/4、
        //     ダークグリーンの子 8 羽で vv = 0.25 / (0.25 + 0.5 / 256) = 99.2%。バイオレットの子が 1 羽いれば Vv で確定
        $olive = fn(array $kids) => $est(['sire' => $rec('male', 'olive'), 'dam' => $rec('female', 'aqua'), 'offspring' => $kids], 'sire');
        $oliveNone = $olive($kids(8, 'darkgreen')); $oliveOne = $olive(array_merge($kids(7, 'darkgreen'), [$rec('female', 'violet_darkgreen')]));
        // (6) 試し交配の文言と注釈。羽色の無いオス: 全座位が開いている
        $blank = $est(['sire' => $rec('male', null)], 'sire');
        $wantTb = [['dark', 'tb_dark_or_violet', null]];   // ダークとバイオレットは1つの助言
        foreach (AgapornisLoci::LOCI as $l => $cfg) {
            if (in_array($l, ['dark', 'violet'], true)) continue;
            $m = array_values(array_filter(array_map('strval', array_keys($cfg['alleles'])), fn($a) => $a !== $wa($l)));
            if (AgapornisLoci::isSexLinked($l)) $wantTb[] = [$l, 'tb_sl_male', null];
            elseif (in_array($cfg['type'], ['AD', 'AID'], true)) $wantTb[] = [$l, 'tb_dominant', null];
            else $wantTb[] = [$l, 'tb_recessive', $d['loci'][$l]['byAlleles'][$m[0] . '|' . $m[0]]];   // 劣性: 変異アレルのホモと交配（パーブルーは一番の候補のアレル）
        }
        $hen = $est(['dam' => $rec('female', null)], 'dam');
        $dg = $est(['sire' => $rec('male', 'darkgreen')], 'sire');
        $sexLinked = AgapornisLoci::sexLinkedLoci();
        $est2 = (new GenotypeEstimator())->estimate('male', 'aqua', 'none');
        $checks = [
            'prior-sensitive: same top candidate moving 17.3 points is marked, 9.7 points is not' =>
                [$pc($sens(3)), $sens(3)['priorSensitive'], $pc($sens(4)), $sens(4)['priorSensitive']] === ['80.0', true, '88.9', false],
            'prior-sensitive: judged on the unrounded shares (shown 50.8 -> 60.8, moved 10.05 points: marked)' => $pc($ten) === '50.8' && $ten['priorSensitive'] === true,
            'prior-sensitive: tied top candidates. No founder involved (50 / 50 either way): not marked. Three tied at a third each, the rare prior lifts one to 90%: marked' =>
                $cands($tie, 'dilute') === [$dw => 50.0, $dil => 50.0] && $row($tie, 'dilute')['priorSensitive'] === false
                && array_column($row($e1, 'ino')['candidates'], 'percent') === ['33.3', '33.3', '33.3'] && $row($e1, 'ino')['priorSensitive'] === true,
            'unknown-sex chick fixed as a hen by opaline: sire cinnamon 50 / 50, ino a third each' =>
                $cands($e1, 'cinnamon') === [AgapornisLoci::wildGenotype('cinnamon', 'male') => 50.0, $split('cinnamon', 'cinnamon_green') => 50.0] && array_column($row($e1, 'ino')['candidates'], 'percent') === ['33.3', '33.3', '33.3'],
            'sex evidence skips a contradictory locus and still uses the next one' =>
                !empty($row($e2, 'ino')['inconsistent']) && array_values($cands($e2, 'cinnamon')) === [50.0, 50.0],
            'a locus impossible for both sexes does not stop the other loci' => $e3 !== null && !empty($row($e3, 'ino')['inconsistent']) && (float)$row($e3, 'cinnamon')['topPercent'] === 100.0,
            'sex evidence that cancels out (hen by ino, cock by the opaline record) falls back to half and half: sire cinnamon 60 / 40' =>
                $e4 !== null && $cands($e4, 'cinnamon') === [$split('cinnamon', 'cinnamon_green') => 60.0, AgapornisLoci::wildGenotype('cinnamon', 'male') => 40.0],
            'record: an empty locus field falls back to the haplotypes' => $cands($o1, 'ino') === [$split('ino', 'lutino') => 100.0],
            'record: homozygous notation of a hen is read as hemizygous' => $cands($o2, 'ino') === [$henIno => 100.0] && !$o2['inputIssues'],
            'record: heterozygous notation of a hen is reported and not used' =>
                array_column($o3['inputIssues'], 'locus') === ['ino'] && count($cands($o3, 'ino')) === 3 && empty($row($o3, 'ino')['inconsistent']),
            'record: hemizygous notation of a cock is reported and not used' =>
                array_column($o4['inputIssues'], 'locus') === ['ino'] && count($cands($o4, 'ino')) === 6 && empty($row($o4, 'ino')['inconsistent']),
            'violet of an olive cock is decided by green-series chicks (8 dark green chicks: no violet 99.2%; one violet chick: one factor for certain)' =>
                $pc($row($oliveNone, 'violet')) === '99.2' && $row($oliveNone, 'violet')['topGenotype'] === AgapornisLoci::wildGenotype('violet')
                && count($cands($oliveOne, 'violet')) === 1 && $row($oliveOne, 'violet')['topGenotype'] === $d['byColor']['violet_darkgreen']['male']['violet']
                && in_array('violet', array_merge([], ...array_column($olive([])['testBreedings'], 'loci')), true) && !in_array('violet', array_merge([], ...array_column($oliveNone['testBreedings'], 'loci')), true),
            'a field that disagrees with the haplotypes is read as the cross calculation reads it' => $o1b['topGenotype'] === GeneticsCalculator::recordLocusGenotype($clash, 'ino', 'male') && (float)$o1b['topPercent'] === 100.0,
            'boundary: 99.0% is shown as 99.0' => $pc($g99) === '99.0',
            'boundary: at 90.0% no test breeding is proposed' =>
                $pc($row($r90, 'ino')) === '90.0' && count($row($r90, 'ino')['candidates']) === 3 && !in_array('ino', array_merge([], ...array_column($r90['testBreedings'], 'loci')), true),
            'test breeding: sex-linked for a cock, non-expressing mate for dominant loci, the homozygous mutant for recessive loci' => $tb($blank) === $wantTb,
            'test breeding: none for the sex-linked loci of a hen' => $tb($hen) === array_values(array_filter($wantTb, fn($t) => !in_array($t[0], $sexLinked, true))),
            'test breeding: after the joint dark-or-violet advice, the other open loci still get theirs' =>
                array_column($tb($dg), 0) === array_merge(['dark'], array_values(array_diff(array_column($tb($est(['sire' => $rec('male', 'green')], 'sire')), 0), ['dark', 'violet']))) && count($tb($dg)) === 11,
            'confidence: the product is not exact while a linkage group has two open loci' => $blank['confidence']['allLociExact'] === false,
            'appearance estimate: an expressed locus does not stop the list of possible splits (aqua cock: 10 alleles, none of parblue)' =>
                count($est2['splitPossibilities']) === 10 && !array_intersect(array_column($est2['splitPossibilities'], 'allele'), array_map('strval', array_keys(AgapornisLoci::LOCI['parblue']['alleles'])))
                && in_array($mut('cinnamon', 'cinnamon_green'), array_column($est2['splitPossibilities'], 'allele'), true),
        ];
        $failed = array_keys(array_filter($checks, fn($ok) => !$ok));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) . ' ' . json_encode([$e3err, $e4err, $e4 ? $cands($e4, 'cinnamon') : null, $tb($blank), $cands($r90, 'ino'), $ten['topPercent'], $ten['priorSensitive']]) : count($checks) . ' checks OK'];
    });

    // Test 22-11k: 機械的に作った誤りの台帳の穴（繁殖計画と、座位の表）。計画の注意・入手しやすさを、全色について
    //   色の定義と LOCI から導いた期待値と照合する（以前の試験は世代数と数色の文言しか見ていなかった）。検算つきの計画は手計算の値と照合する
    $reg('Coverage gaps of generated mutants (breeding plans and tables): warnings and availability for every colour; evaluated chains against hand calculation', function () {
        $d = AgapornisLoci::genotypeData(); $pf = new PathFinder();
        $wa = fn(string $l) => AgapornisLoci::wildAllele($l);
        $mutantAlleles = fn(string $l, string $g) => array_values(array_unique($d['loci'][$l]['genotypes'][$g]['mutant']));
        $inoA = $mutantAlleles('ino', $d['byColor']['lutino']['male']['ino'])[0];   // ルチノーのアレル
        // 期待値は手で書く（変異 → 区分。載っていない変異は不明）
        $market = ['ino' => 'easy', 'opaline' => 'easy', 'tq' => 'easy', 'aq' => 'easy', 'D' => 'easy', 'cinnamon' => 'easy', 'pallid' => 'normal', 'DD' => 'normal', 'aqtq' => 'normal',
            'violet' => 'difficult', 'fallow_pale' => 'difficult', 'fallow_bronze' => 'difficult', 'dilute' => 'difficult', 'edged' => 'difficult'];
        $bad = ['availability' => []]; $nAvail = 0; $unknownLoci = [];
        foreach (AgapornisLoci::colours() as $c => $def) {
            $c = (string)$c; $g = $def['genotype'] ?? [];
            $r = $pf->findPath($c, false);
            $mutated = array_values(array_filter(array_keys($g), fn($l) => !$d['loci'][$l]['genotypes'][$g[$l]]['wild']));
            // 入手しやすさ: 変異ごとに、市場の表（MARKET_AVAILABILITY）の区分
            // オリーブは1因子（ダークグリーン）どうし、シーグリーンはターコイズ × アクアから作る: 手に入れるのは「容易」な親だけ
            $easyMade = in_array($c, ['olive', 'seagreen'], true);
            if (isset($r['scenario']['availability'])) {
                $wantAv = ['difficult' => [], 'normal' => [], 'unknown' => []];
                foreach ($mutated as $l) {
                    $m = $mutantAlleles($l, $g[$l]);
                    $both = $m; sort($both);
                    $key = $l === 'parblue' ? implode('', $both) : ($l === 'dark' ? str_repeat('D', $d['loci'][$l]['genotypes'][$g[$l]]['dose']) : ($l === 'ino' && !in_array($inoA, $m, true) ? 'pallid' : $l));
                    $level = $easyMade ? 'easy' : $market[$key] ?? 'unknown';   // 表に無い変異は「容易」ではなく「不明」（以前はこの期待値も 'easy' としていた）
                    if (isset($wantAv[$level])) $wantAv[$level][] = count($m = array_unique($m)) === 1 ? $l . ' ' . current($m) : $l;   // 変異が1種類なら、その名前（アクアとターコイズは同じ座位）
                }
                $gotAv = array_map(function ($list) { $x = array_map(fn($g) => implode(' ', $g), array_column($list, 'gene')); sort($x); return $x; }, $r['scenario']['availability']);
                sort($wantAv['difficult']); sort($wantAv['normal']); sort($wantAv['unknown']);
                foreach ($wantAv['unknown'] as $x) $unknownLoci[$x] = true;
                if ($gotAv !== $wantAv) $bad['availability'][] = $c;
                $nAvail++;
            }
        }
        $warn = fn(string $c) => array_map(fn($w) => $w['key'] . (isset($w['params']) ? ':' . implode(',', $w['params']) : ''), $pf->findPath($c, false)['warnings']);
        // 検算つきの計画（手計算）
        //   アクアダーク: アクア × ダークグリーン → 子の半分が D+ / d aq（trans）。その兄妹どうしで aqaq・Dd は 2 × 0.07 × 0.43 = 0.0602
        //   クリーミノ: ルチノーのオス × アクアのメスなら 息子 +ino・娘 inoW → 孫は雌雄とも 1/2 × 1/4 = 0.125。
        //               アクアのオス × ルチノーのメスなら 娘は ino を持たず、孫は娘だけ 0.125（全体 0.0625）
        //   パリッドアクアダーク: 2回目の交配は「前の世代の保因メス × パリッドのオス」。最終交配は D aq / d +（7%）と d aq / d +（43%）の組で
        //               0.43 × 0.5 × 1/2 = 0.1075。同じ確率の組が2つあるときは、順位が上のオス（目標のアレルを多く持つ 7% の個体）の組を残す
        $ev = fn(string $c) => ['evaluation' => chainsOf($c), 'shown' => $pf->findPath($c)['evaluation']] + $pf->findPath($c);
        $ad = $ev('aqua_dark'); $cr = $ev('creamino'); $ci = $ev('cinnamon_ino_aqua'); $pa = $ev('pallid_aqua_dark');
        $final = fn(array $r) => $r['evaluation']['best']['final'];
        $pairKeys = fn(array $r, int $phase) => (fn(array $p) => [$p['male_key'] ?? $p['male_text_key'], $p['female_key'] ?? $p['female_text_key']])($r['scenario']['phases'][$phase]['pairings'][0]);
        // 鎖の交配を、交配計算でもう一度計算する: どの交配も入力として成り立ち、最後の交配で目標が出る確率は検算の値と同じ
        $calc = new GeneticsCalculator();
        $traceOk = true; $traceTotal = null;
        foreach ($pa['evaluation']['best']['trace'] as $pair) {
            $in = ['no_filter' => 1];
            foreach (['f' => $pair['male'], 'm' => $pair['female']] as $side => $bird) foreach ($bird as $k => $v) $in[$side . '_' . $k] = $v;
            $res = $calc->calculateOffspring($in);
            if (!empty($res['errors'])) { $traceOk = false; break; }
            $traceTotal = 0.0;
            foreach ($res['phenotype'] as $row) if ($row['colorKey'] === 'pallid_aqua_dark') $traceTotal += $row['probability'];
        }
        // 座位の表: 性別ごとの読み（bySex）。メスはアレルが1種類の値だけ、オスは Z が2本の値だけを読める
        $ino = $d['loci']['ino']; $pld = array_values(array_diff(array_map('strval', array_keys(AgapornisLoci::LOCI['ino']['alleles'])), [$wa('ino'), $inoA]))[0];
        $aqua = $d['byColor']['aqua']['male'];
        $checks = [
            'warnings: INO, either fallow, two dark factors' =>
                [$warn('green'), $warn('lutino'), $warn('fallow_pale_green'), $warn('fallow_bronze_green'), $warn('olive'), $warn('cinnamon_ino_aqua'), $warn('violet_aqua_dark')]
                    === [[], ['lineage_rule:ino'], ['lineage_rule:fallow'], ['lineage_rule:fallow'], ['double_factor:dark'], ['lineage_rule:ino'], []],
            'availability: each mutation is listed under its market class, for every colour (' . implode(',', array_slice($bad['availability'], 0, 3)) . ')' => !$bad['availability'] && $nAvail === count(AgapornisLoci::colours()),
            'availability: the mutations without market information are named (both pieds, orange face, pale headed)' => (function () use ($unknownLoci) { $x = array_keys($unknownLoci); sort($x); return $x === ['orangeface of', 'pale_headed ph', 'pied_dom Pi', 'pied_rec pi']; })(),
            'availability: the parent birds of a plan carry it (dominant pied aqua: aqua easy, pied unknown)' => (function () { $p = (new PathFinder())->findPath('pied_dom_aqua', false)['scenario']['phases'][0]['pairings'][0]; $o = [$p['male_key'] => $p['male_availability'], $p['female_key'] => $p['female_availability']]; ksort($o); return $o === ['aqua' => 'easy', 'pied_dom_green' => 'unknown']; })(),
            'evaluated chain: aqua dark gives 0.0602 in each sex from half of the chicks; 2 orders x 2 sex assignments searched' =>
                $final($ad) === ['male' => 0.0602, 'female' => 0.0602, 'total' => 0.0602, 'parentShare' => ['male' => 0.5, 'female' => 0.5]]
                && $ad['evaluation']['searched'] === 4 && count($ad['evaluation']['best']['sexPlan']) === 1 && $ad['shown']['fixed'] === null && $ad['shown']['final'] === ['parentShare' => $final($ad)['parentShare']],
            'evaluated chain: creamino is best from a lutino cock (0.125); the fixed order gives 0.0625' =>
                $final($cr)['total'] === 0.125 && ($cr['shown']['fixed']['total'] ?? null) === 0.0625,
            'evaluated chain: three mutations search 6 orders x 4 sex assignments' =>
                $ci['evaluation']['searched'] === 24 && $ci['shown']['searched'] === 24 && count($ci['evaluation']['best']['sexPlan']) === 2,
            'evaluated chain: pallid aqua dark, 0.1075 from the 7% cock and the 43% hen (ties keep the higher-ranked cock)' =>
                $pa['evaluation']['best']['sexPlan'] === ['male', 'female'] && $final($pa)['total'] === 0.1075 && $final($pa)['parentShare'] === ['male' => 0.07, 'female' => 0.43],
            'plan text follows the chosen sexes: the carrier of the second pairing is the hen, the pallid bird the cock' =>
                $pairKeys($pa, 0) === ['aqua', 'darkgreen'] && $pairKeys($pa, 1) === ['pallid_green', 'pf_prev_gen_carrier'] && $pairKeys($ci, 1)[0] === 'pf_prev_gen_carrier',
            'plan for two dark factors: single-factor birds (dark green x dark green), marked as single-factor' =>
                (function (array $p) { return [$p['male_key'], $p['male_note_key'], $p['female_key'], $p['female_note_key']]; })($pf->findPath('olive', false)['scenario']['phases'][0]['pairings'][0])
                    === ['darkgreen', 'pf_sf_individual', 'darkgreen', 'pf_sf_individual'],
            'trace of the chain: every pairing is a valid input, and the last one gives the stated probability' => $traceOk && $traceTotal !== null && abs($traceTotal - 0.1075) < 1e-9,
            'locus table: a hen reads one Z, a cock two; a split hen and a one-Z cock are impossible' => (function () use ($ino, $wa, $inoA, $pld, $d) {
                $by = fn(string $g) => array_values($ino['genotypes'][$g]['bySex']); $w = $wa('ino'); $hen = $d['byColor']['lutino']['female']['ino'];
                return [$by($inoA . $inoA), $by($inoA . 'W'), $by($w . $w), $by($w . $inoA), $by($pld . $inoA)] === [[$inoA . $inoA, $hen], [null, $hen], [$w . $w, $w . 'W'], [$w . $inoA, null], [$pld . $inoA, null]]
                    && !isset($d['loci']['dark']['genotypes']['Dd']['bySex']);
            })(),
            'findColorKey: a value of an unknown key and a null value are ignored whatever their type' =>
                AgapornisLoci::findColorKey(['bogus' => 7] + $aqua) === 'aqua' && AgapornisLoci::findColorKey(['pied_dom' => null] + $aqua) === 'aqua',
        ];
        $failed = array_keys(array_filter($checks, fn($ok) => !$ok));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) . ' ' . json_encode([$final($ad), $final($cr), $final($pa), $pairKeys($pa, 1), $traceOk, $traceTotal, $nAvail]) : count($checks) . ' checks OK'];
    });

    // Test 22-11l: 台帳（.claude/auto-mutants.tsv）で「いまの表では同じ意味」とした誤りの前提。色の表・座位の表・市場の表・ALBS の区分表に
    //   行を足して前提が崩れると、その誤りは「同じ意味」でなくなり、試験の穴になる。前提が崩れたらここが落ちるので、落ちた項目の id を
    //   scripts/auto-mutation --only <id> で当て直し、台帳を直す（項目名の末尾が台帳の id）
    $reg('Premises of the generated-mutant ledger: the table facts that make its data-dependent entries equivalent still hold', function () {
        $d = AgapornisLoci::genotypeData();
        $const = fn(string $name) => (new ReflectionClassConstant('AgapornisLoci', $name))->getValue();
        $defs = AgapornisLoci::colours();
        $wa = fn(string $l) => AgapornisLoci::wildAllele($l);
        // 色の定義: 座位も値も表にある。野生型の値を書くのはパーブルーとダークだけ。パーブルーの無い定義は、INO・基本色の定義より後ろ
        $unknown = []; $wildElsewhere = []; $firstNoParblue = null; $lastBase = 0; $n = 0;
        foreach ($defs as $c => $def) {
            $n++; $g = $def['genotype'] ?? []; $keys = array_keys($g); sort($keys);
            foreach ($g as $l => $v) {
                if (!isset(AgapornisLoci::LOCI[$l]) || !isset($d['loci'][$l]['genotypes'][$v])) { $unknown[] = "$c.$l"; continue; }
                if ($d['loci'][$l]['genotypes'][$v]['wild'] && !in_array($l, ['parblue', 'dark'], true)) $wildElsewhere[] = "$c.$l";
            }
            if (!isset($g['parblue'])) $firstNoParblue = $firstNoParblue ?? $n;
            if (in_array($keys, [['ino', 'parblue'], ['cinnamon', 'ino', 'parblue'], ['dark', 'parblue']], true)) $lastBase = $n;
        }
        // 見た目が同じで因子の数が違う遺伝子型を、羽色の読み方が2通りある座位・INO に隠される座位に持つ色
        $sameLook = []; $hetOnZ = [];
        foreach ($d['byColor'] as $c => $bySex) {
            foreach ($bySex as $sex => $g) {
                $full = $g; foreach (array_keys(AgapornisLoci::LOCI) as $l) $full[$l] = $full[$l] ?? AgapornisLoci::wildGenotype($l, $sex);
                $special = array_merge(array_keys(AgapornisLoci::violetLookalike(['baseColor' => $c]) ?? []), AgapornisLoci::lociHiddenByIno($full));
                foreach ($special as $l) {
                    $form = $d['loci'][$l]['genotypes'][$full[$l]]['phenoForm'];
                    if ($form === null) continue;
                    if (count(array_filter(AgapornisLoci::canonicalGenotypes($l)[$sex], fn($x) => $d['loci'][$l]['genotypes'][$x]['phenoForm'] === $form)) > 1) $sameLook[] = "$c.$l";
                }
                foreach ($g as $l => $v) if (!empty($d['loci'][$l]['sexLinked']) && count(array_unique($d['loci'][$l]['genotypes'][$v]['alleles'])) > 1) $hetOnZ[] = "$c.$l";
            }
        }
        // 表記: 大文字で始まる綴りの数、アレルの組がみな byAlleles にあること
        $maxCaps = 0; $missingPair = [];
        foreach ($d['loci'] as $l => $info) {
            foreach (array_keys($info['genotypes']) as $g) $maxCaps = max($maxCaps, preg_match_all('/[A-Z][a-z]*/', (string)$g));
            $names = array_map('strval', array_keys(AgapornisLoci::LOCI[$l]['alleles']));
            foreach ($names as $a) {
                foreach ($names as $b) { $k = [$a, $b]; sort($k); if (!isset($info['byAlleles'][implode('|', $k)])) $missingPair[] = "$l.$a$b"; }
                if ($info['sexLinked'] && !isset($info['byAlleles']["$a|W"])) $missingPair[] = "$l.{$a}W";
            }
        }
        // mode が any の名前の部品は、優性（AD）の座位だけ
        $anyParts = [];
        foreach ($const('COLOR_NAME_PARTS') as $p) if (inner('AgapornisLoci', 'partMode')($p) === 'any' && AgapornisLoci::LOCI[$p['locus']]['type'] !== 'AD') $anyParts[] = $p['locus'];
        $A = AgapornisLoci::LINKAGE_GROUPS['autosomal_1']['loci']; $Z = AgapornisLoci::LINKAGE_GROUPS['Z_linked']['loci'];
        $albs = [];
        $albsClass = fn(string $key): ?string => ($name = AgapornisLoci::colours()[$key]['albs']) === null ? null : inner('AgapornisLoci', 'albsClass')($name);
        foreach ($defs as $c => $_) $albs[$c] = $albsClass((string)$c);
        ksort($albs);   // 色の並びは見ない
        $market = AgapornisLoci::MARKET_AVAILABILITY;
        // 市場の表の色は、計画が変異の入手に使う色とちょうど同じ。見た目に出る遺伝子型は、どれも野生型と違う羽色名になる
        $founders = $nameless = [];
        $first = inner(new PathFinder(), 'getAlleleColorKey');
        foreach (array_keys(AgapornisLoci::LOCI) as $l) foreach (AgapornisLoci::canonicalGenotypes($l) as $sex => $all) foreach ($all as $g) {
            if (AgapornisLoci::isWild($l, $g)) continue;
            if (!$d['loci'][$l]['genotypes'][$g]['expressed']) continue;   // 見た目に出ないスプリットは、入手する色にならない
            if ($g !== 'pldino') $founders[$first($l, $g)] = true;   // pldino は1羽の親からは来ない
            $named = AgapornisLoci::resolveColor([$l => $g]);
            if (($named['en'] ?? '') === AgapornisLoci::colours()[AgapornisLoci::wildColour()]['en']) $nameless[] = "$l $g";
        }
        $marketOff = array_keys(array_diff_key($market, $founders));
        $checks = [
            'colour definitions use only loci and genotypes of the locus table (55bfb7b47f 3784fe98af): ' . implode(',', array_slice($unknown, 0, 3)) => !$unknown,
            'colour definitions write a wild value only at parblue and dark: ' . implode(',', array_slice($wildElsewhere, 0, 3)) => !$wildElsewhere,
            'definitions without parblue come after the INO and base-colour definitions (d1fa60fff4)' => $firstNoParblue === null || $firstNoParblue > $lastBase,
            'no colour has a same-looking genotype of another factor count at a look-alike or INO-hidden locus (23f7be64d6): ' . implode(',', array_slice($sameLook, 0, 3)) => !$sameLook,
            'no colour is heterozygous at a sex-linked locus, and dark-parblue is a group of two loci (ff0c79cc39): ' . implode(',', array_slice($hetOnZ, 0, 3)) => !$hetOnZ && count($A) === 2,
            'no genotype notation has three capitalised allele names (1d36b63f95 d2c109c407 d8159a5794)' => $maxCaps <= 2,
            'every allele pair of every locus has a canonical genotype (73044539f1): ' . implode(',', array_slice($missingPair, 0, 3)) => !$missingPair,
            'no allele dominates another within a locus (ecff61f18a 772af0b1b8)' => $const('ALLELE_DOMINANCE') === [],
            'name parts with mode any exist only for dominant (AD) loci (2de87c2b04)' => !$anyParts,
            'every target needs loci of both linkage groups (BreedingPlan::phaseOpen looks at both)' => !array_filter(array_keys($defs), function ($c) { $w = array_keys(innerValue(new BreedingPlan([], (string)$c), 'want')); return array_filter(AgapornisLoci::LINKAGE_GROUPS, fn($cfg) => !array_intersect($cfg['loci'], $w)); }),
            'every look-alike reading names both dark and violet (584a8773e6)' => !array_filter($const('VIOLET_LOOKALIKES'), fn($x) => array_keys($x) !== ['dark', 'violet']),
            'loci per group: 9 unlinked two-allele loci, 3 on Z, 2 on the autosome (2ad97e1f36 7fb9c5e931 1126c15113)' =>
                count(AgapornisLoci::independentLoci()) === 9 && count($Z) === 3 && count($A) === 2
                && !array_filter(AgapornisLoci::independentLoci(), fn($l) => count(AgapornisLoci::LOCI[$l]['alleles']) !== 2),
            'the market table has exactly the founder colours of the mutations: ' . implode(',', array_slice($marketOff, 0, 3)) => !$marketOff,
            'every expressed genotype has a colour name of its own locus: ' . implode(',', array_slice($nameless, 0, 3)) => !$nameless,
            'a locus type says only dominance (sex linkage and allele count are other fields)' => !array_diff(array_column(AgapornisLoci::LOCI, 'type'), ['AR', 'AD', 'AID']),
            'market classes: turquoise as aqua' => $market['turquoise'] === $market['aqua'] && !array_diff_key($market, $defs),
            'the ALBS class of every colour is unchanged since the class table was checked' => md5(json_encode($albs)) === 'f89df413e5522452894143ff67e447cb',
        ];
        $failed = array_keys(array_filter($checks, fn($ok) => !$ok));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) . ' ' . json_encode([$maxCaps, $firstNoParblue, $lastBase, md5(json_encode($albs))]) : count($checks) . ' checks OK'];
    });

    // Test 22-11m: ダークとバイオレットを1組として推定したときの、最有力の組と「全座位が同時に正しい確率」
    // （以前は座位ごとに最有力を選んで掛け、ダークグリーンに「dd・vv ＝ ただのグリーン」を 25%・「正確」と付けていた。2026-12-22）
    $reg('Family inference: dark and violet inferred as a pair give a possible top pair, and the all-loci probability uses the pair, not a product', function () {
        $def = fn(string $colour, string $l) => AgapornisLoci::colours()[$colour]['genotype'][$l] ?? AgapornisLoci::wildGenotype($l);
        $wild = fn(string $sex) => array_combine(array_keys(AgapornisLoci::LOCI), array_map(fn($l) => AgapornisLoci::wildGenotype($l, $sex), array_keys(AgapornisLoci::LOCI)));
        $rest = fn(string $sex) => array_diff_key($wild($sex), ['dark' => 1, 'violet' => 1]) + [AgapornisLoci::RECORD_UNKNOWN_LOCI => []];   // ダークとバイオレットだけ記録しない
        $bird = fn(string $sex, string $colour, array $g = []) => ['sex' => $sex, 'phenotype' => ['baseColor' => $colour], 'genotype' => $g];
        $run = fn(array $map, string $t) => (new FamilyEstimatorV3())->estimate($map, $t);
        $tops = fn(array $r) => array_intersect_key(array_column($r['loci'], 'topGenotype', 'locusKey'), ['dark' => 1, 'violet' => 1]);
        $firsts = function (array $r) { $o = []; foreach ($r['loci'] as $l) $o[$l['locusKey']] = $l['candidates'][0]['genotype'] ?? null; return array_intersect_key($o, ['dark' => 1, 'violet' => 1]); };
        $readings = fn(string $colour) => [['dark' => $def($colour, 'dark'), 'violet' => $def($colour, 'violet')], AgapornisLoci::violetLookalike(['baseColor' => $colour])];
        $checks = [];
        foreach (['male', 'female'] as $sex) {
            // ダーク1因子・バイオレットなし 1/2 × 1/4 と、ダークなし・バイオレット1因子 1/4 × 1/2 → 50% ずつ
            $r = $run(['offspring' => [$bird($sex, 'darkgreen', $rest($sex))]], 'offspring_0'); $c = $r['confidence'];
            $checks["dark green ($sex): 50% for all loci, exact"] = $c['allLoci'] === 50.0 && $c['allLociExact'] === true && $c['jointTop']['exactPercent'] === 50.0;
            $checks["dark green ($sex): the top pair is one of the two readings, in the list order too"] = in_array($tops($r), $readings('darkgreen'), true) && $firsts($r) === $tops($r);
            // バイオレットダークグリーン: 1/2 × 1/2 と 1/4 × 1/4（DF バイオレットグリーン）→ 80% と 20%。座位ごとの積なら 64%
            $r = $run(['offspring' => [$bird($sex, 'violet_darkgreen', $rest($sex))]], 'offspring_0');
            $checks["violet dark green ($sex): 80%, the reading of the name"] = $r['confidence']['allLoci'] === 80.0 && $tops($r) === $readings('violet_darkgreen')[0];
        }
        // 色で分からない子（ルチノー）: 父がダークグリーン・母がグリーンなら、どちらの読み方でも 1/2 はダークもバイオレットも無い。座位ごとには 75% と 75%（積は 56.3%）
        $r = $run(['sire' => $bird('male', 'darkgreen'), 'dam' => $bird('female', 'green'), 'offspring' => [$bird('female', 'lutino')]], 'offspring_0');
        $p = array_column($r['loci'], 'topPercent', 'locusKey');
        $checks['lutino chick of a dark green cock x green hen: pair 50%, loci 75% and 75%'] = $r['confidence']['jointTop']['exactPercent'] === 50.0 && $p['dark'] === 75.0 && $p['violet'] === 75.0
            && $tops($r) === ['dark' => $def('green', 'dark'), 'violet' => $def('green', 'violet')];
        // 同率の組は、先に並ぶ組（ダークなし・バイオレット1因子）に決まっている（並べ替えの実装で変わらない）
        $checks['a tie is broken by the order of the pairs'] = $tops($run(['offspring' => [$bird('male', 'darkgreen')]], 'offspring_0')) === $readings('darkgreen')[1];
        // 兄弟が多く、重みが 1e-17 より小さい家系図でも、一番の組を選ぶ: バイオレットオリーブ × バイオレットダークグリーンにバイオレットオリーブの子が
        // いれば母は名前どおりに決まり、色で分からない子はバイオレット1因子が 1/2・ダークは半々 → 一番の組は 25%（先に並ぶ組は 12.5%）
        $r = $run(['sire' => $bird('male', 'violet_olive'), 'dam' => $bird('female', 'violet_darkgreen'),
            'offspring' => array_merge([$bird('female', 'lutino')], array_fill(0, 29, $bird('male', 'violet_olive')))], 'offspring_0');
        $checks['29 siblings: the top pair is 25%, with one violet factor'] = $r['confidence']['jointTop']['exactPercent'] === 25.0 && $tops($r)['violet'] === $def('violet_olive', 'violet');
        // 一方の記録があれば、組は1つに決まる
        $r = $run(['offspring' => [$bird('male', 'darkgreen', $rest('male') + ['violet' => $def('green', 'violet')])]], 'offspring_0');
        $checks['dark green with violet recorded as absent: 100%'] = $r['confidence']['allLoci'] === 100.0 && $tops($r) === $readings('darkgreen')[0];
        // 紛れる個体がいない家系図・矛盾した家系図では、組の確率を持たない
        $checks['no look-alike bird: no pair'] = $run(['sire' => $bird('male', 'aqua')], 'sire')['confidence']['jointTop'] === null;
        $r = $run(['sire' => $bird('male', 'green'), 'dam' => $bird('female', 'green'), 'offspring' => [$bird('male', 'darkgreen')]], 'offspring_0');
        $checks['contradictory pedigree: no pair, no probability'] = $r['confidence']['jointTop'] === null && $r['confidence']['allLoci'] === null && $r['confidence']['inconsistentLoci'] === ['dark', 'violet'];
        $failed = array_keys(array_filter($checks, fn($ok) => !$ok));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) : count($checks) . ' checks OK'];
    });

    // Test 22-11q: 性別不明の個体の、伴性の座位の最有力は同じ性別でそろう。全座位が同時に正しい確率も、その組の確率を使う
    // （以前は座位ごとに最有力を選び、ino は +W ＝ メス、オパーリンは +op ＝ オスという、ありえない1羽を最有力としていた。2026-12-23）
    $reg('Family inference: for a bird of unknown sex the top sex-linked genotypes belong to one sex, and the all-loci probability uses that set', function () {
        $loci = AgapornisLoci::sexLinkedLoci();
        $count = fn(string $l, string $g) => count(array_filter(AgapornisLoci::splitGenotype($l, $g), fn($a) => $a !== 'W'));
        $colours = ['', 'green', 'lutino', 'aqua', 'opaline_green', 'cinnamon_green', 'pallid_green', 'darkgreen'];
        mt_srand(5);
        $bad = []; $n = 0; $split = 0; $sexes = [];
        for ($i = 0; $i < 70; $i++) {
            $bird = function (string $sex) use ($colours) { $c = $colours[mt_rand(0, count($colours) - 1)]; return ['sex' => $sex, 'phenotype' => $c === '' ? [] : ['baseColor' => $c], 'genotype' => []]; };
            $map = ['sire' => $bird('male'), 'dam' => $bird('female'), 'sire_sire' => $bird('male'), 'dam_sire' => $bird('male'), 'offspring' => [$bird('unknown'), $bird('male')]];
            $run = function (string $sex) use ($map) { $map['offspring'][0]['sex'] = $sex; return (new FamilyEstimatorV3())->estimate($map, 'offspring_0'); };
            $r = $run('unknown');
            if ($r['confidence']['inconsistentLoci']) continue;
            $n++;
            $by = array_column($r['loci'], null, 'locusKey');
            // 参照: 性別の確率は、伴性の座位の候補のうちアレル1つ（メス）の確率の合計。性別ごとの各座位の確率は、性別を決めた家系図の結果から取る
            $hen = 0; foreach ($by[$loci[0]]['candidates'] as $c) if ($count($loci[0], $c['genotype']) === 1) $hen += $c['exactPercent'] / 100;
            $sets = [];
            foreach (['male' => 1 - $hen, 'female' => $hen] as $sex => $w) {
                if ($w < 0.0005) continue;
                $known = array_column($run($sex)['loci'], 'topPercent', 'locusKey');
                $sets[$sex] = $w; foreach ($loci as $l) $sets[$sex] *= $known[$l] / 100;
            }
            $want = max($sets); $top = $r['confidence']['sexTop'];
            $counts = array_unique(array_map(fn($l) => $count($l, $by[$l]['topGenotype']), $loci));
            // 座位ごとに一番の候補を選ぶと性別が食い違う家系図（この検査が見たい対象）
            if (count(array_unique(array_map(fn($l) => $count($l, $by[$l]['candidates'][0]['genotype']), $loci))) > 1) $split++;
            if (count($counts) !== 1 || $counts[0] !== ($top['sex'] === 'female' ? 1 : 2)) $bad[] = "family $i: tops " . json_encode(array_map(fn($l) => $by[$l]['topGenotype'], $loci));
            if (abs($top['exactPercent'] / 100 - $want) > 0.004 || ($sets[$top['sex']] ?? 0) < $want - 0.004) $bad[] = "family $i: {$top['sex']} {$top['exactPercent']} / expected " . json_encode($sets);
            $rest = $top['exactPercent'] / 100;
            if ($r['confidence']['jointTop'] !== null) $rest *= $r['confidence']['jointTop']['exactPercent'] / 100;
            foreach ($by as $l => $x) if (!in_array($l, $loci, true) && !in_array($l, $r['confidence']['jointTop']['loci'] ?? [], true)) $rest *= $x['topPercent'] / 100;
            if (abs($r['confidence']['allLoci'] / 100 - $rest) > 0.0006) $bad[] = "family $i: all loci {$r['confidence']['allLoci']} / expected " . $rest * 100;
            $sexes[$top['sex']] = 1;
            if ($run('male')['confidence']['sexTop'] !== null) $bad[] = "family $i: a pair of known sex has sexTop";
        }
        // 決まった例（ほかの座位は両親とも野生型と記録）: ルチノーどうしの子は息子・娘が半々で、同率なら先に並ぶオスの組。
        // ino のスプリット × グリーンのルチノーの子は娘でしかありえず、伴性の座位は 100%（99.9 に丸めない）
        $rec = function (string $sex, array $g = []) { $o = []; foreach (array_keys(AgapornisLoci::LOCI) as $l) $o[$l] = $g[$l] ?? AgapornisLoci::wildGenotype($l, $sex); return ['sex' => $sex, 'phenotype' => [], 'genotype' => $o + [AgapornisLoci::RECORD_UNKNOWN_LOCI => []]]; };
        $lutino = AgapornisLoci::genotypeData()['byColor']['lutino'];
        $split1 = AgapornisLoci::genotypeData()['loci']['ino']['byAlleles']['+|ino'];
        $fixed = function (array $sire, array $dam) { $r = (new FamilyEstimatorV3())->estimate(['sire' => $sire, 'dam' => $dam, 'offspring' => [['sex' => 'unknown', 'phenotype' => ['baseColor' => 'lutino'], 'genotype' => []]]], 'offspring_0')['confidence']; return [$r['sexTop']['sex'] ?? null, $r['sexTop']['exactPercent'] ?? null, $r['allLoci']]; };
        $tie = $fixed($rec('male', ['ino' => $lutino['male']['ino']]), $rec('female', ['ino' => $lutino['female']['ino']]));
        if ($tie !== ['male', 50.0, 50.0]) $bad[] = 'lutino x lutino: ' . json_encode($tie);
        $sure = $fixed($rec('male', ['ino' => $split1]), $rec('female'));
        if ($sure !== ['female', 100.0, 100.0]) $bad[] = 'split x green, lutino chick: ' . json_encode($sure);
        if ($n < 15 || $split < 3 || count($sexes) < 2) $bad[] = "too few cases: $n families, $split split, " . json_encode($sexes);
        return [!$bad, $bad ? 'NG: ' . count($bad) . ' ' . implode(' / ', array_slice($bad, 0, 3)) : "$n families, $split of them with different sexes per locus"];
    });

    // Test 22-11s: 旧い色名は、どれも正本の色キーになる（変換先が正本に無ければ、その個体の羽色が推定に使われない）
    $reg('Colour names of old records become defined colour keys; an empty or unknown name is never read as green', function () {
        $want = ['pale-headed' => 'pale-headed', 'Pale Headed' => 'Pale Headed', 'Paleheaded Green' => 'paleheaded_green', 'dark-green' => 'darkgreen', 'Creamino' => 'creamino', 'Opaline-Aqua' => 'opaline_aqua', 'normal' => 'green', '' => '', 'no such colour' => 'no such colour'];
        $bad = [];
        foreach ($want as $name => $key) if (($got = AgapornisLoci::colorKeyFromName((string)$name)) !== $key) $bad[] = "$name → $got ($key)";
        foreach (array_keys(AgapornisLoci::colours()) as $key) if (AgapornisLoci::colorKeyFromName(strtoupper(str_replace('_', '-', $key))) !== $key) $bad[] = $key;
        return [!$bad, $bad ? 'NG: ' . implode(' / ', array_slice($bad, 0, 5)) : count($want) . ' names and all ' . count(AgapornisLoci::colours()) . ' keys'];
    });

    // Test 22-11r: 性別不明の子が2羽以上いても、子を書く順で推定が変わらない
    // （以前は、性別の証拠を1羽ずつ書き込みながら求めていて、後の子の証拠が先の子の証拠に左右された。最大 0.5 ポイント。2026-12-24）
    $reg('Family inference: with several chicks of unknown sex the result does not depend on the order in which they are entered', function () {
        $colours = ['green', 'lutino', 'opaline_green', 'cinnamon_green', 'pallid_green', 'aqua'];
        mt_srand(11);
        $bad = []; $n = 0; $moved = 0;
        for ($i = 0; $i < 25; $i++) {
            $bird = fn(string $sex) => ['sex' => $sex, 'phenotype' => ['baseColor' => $colours[mt_rand(0, count($colours) - 1)]], 'genotype' => []];
            $kids = [$bird('unknown'), $bird('unknown'), $bird('unknown'), $bird('male')];
            $map = ['sire' => ['sex' => 'male', 'phenotype' => ['baseColor' => 'green'], 'genotype' => []], 'dam' => $bird('female')];
            $run = function (array $order, string $target) use ($map, $kids) {
                $r = (new FamilyEstimatorV3())->estimate($map + ['offspring' => array_map(fn($k) => $kids[$k], $order)], $target);
                $out = [];
                foreach ($r['loci'] as $l) { $c = array_column($l['candidates'], 'exactPercent', 'genotype'); ksort($c); $out[$l['locusKey']] = $c; }
                return [$out, $r['confidence']['inconsistentLoci']];
            };
            $base = $run([0, 1, 2, 3], 'sire');
            if ($base[1]) continue;
            $n++;
            if (count(array_unique(array_map(fn($k) => $k['phenotype']['baseColor'], array_slice($kids, 0, 3)))) > 1) $moved++;
            foreach ([[2, 1, 0, 3], [1, 2, 0, 3]] as $order) if ($run($order, 'sire') !== $base) $bad[] = "family $i, order " . implode('', $order) . ', sire';
            if ($run([0, 1, 2, 3], 'offspring_0') !== $run([2, 1, 0, 3], 'offspring_2')) $bad[] = "family $i: chick 1";
        }
        if ($n < 8 || $moved < 6) $bad[] = "too few cases: $n families, $moved with different chicks";
        return [!$bad, $bad ? 'NG: ' . count($bad) . ' ' . implode(' / ', array_slice($bad, 0, 3)) : "$n families in 3 orders, the same probabilities"];
    });

    // Test 22-11n: 入力元と欄名（以前は、入力元のつづりを誤るとルチノーどうしの指定がグリーン 100% になり、誤った欄名は黙って無視された。2026-12-22）
    $reg('Input method and field names: a missing or unknown method and a misspelt field are errors, never a wild-type calculation', function () {
        $c = new GeneticsCalculator();
        $codes = fn(array $in) => array_map(fn($e) => $e['code'] . ':' . $e['parent'] . ':' . ($e['value'] ?? ''), $c->calculateOffspring($in)['errors'] ?? []);
        $keys = fn(array $in) => array_values(array_unique(array_column($c->calculateOffspring($in)['phenotype'], 'colorKey')));
        $lutino = ['f_mode' => 'phenotype', 'f_baseColor' => 'lutino', 'm_mode' => 'phenotype', 'm_baseColor' => 'lutino'];
        $noMode = array_diff_key($lutino, ['f_mode' => 1, 'm_mode' => 1]);
        $checks = [
            'both methods given: lutino' => $keys($lutino) === ['lutino'],
            'misspelt method: error, nothing calculated' => $codes(['f_mode' => 'phenotyp'] + $lutino) === ['unknown_mode:f:phenotyp'] && $keys(['f_mode' => 'phenotyp'] + $lutino) === [],
            'method is not a string: error' => $codes(['m_mode' => ['phenotype']] + $lutino) === ['unknown_mode:m:["phenotype"]'],
            'colour without a method: error for both parents' => $codes($noMode) === ['mode_missing:f:', 'mode_missing:m:'],
            'page request without a method: error' => $codes(inner('GeneticsCalculator', 'fromRequest')([])) === ['mode_missing:f:', 'mode_missing:m:'],
            'page request keeps the given methods' => inner('GeneticsCalculator', 'fromRequest')($lutino) === $lutino,
            'misspelt locus field: error' => $codes(['f_mode' => 'genotype', 'm_mode' => 'genotype', 'f_opalin' => 'x']) === ['unknown_field:f:f_opalin'],
            'a phase that is not a phase: error, not an average' => $codes(['f_mode' => 'genotype', 'm_mode' => 'genotype', 'f_ino' => '+ino', 'f_opaline' => '+op', 'f_z_phase' => 'zz']) === ['phase_unread:f:zz'] && $codes(['f_mode' => 'genotype', 'm_mode' => 'genotype', 'f_z_phase' => 'unknown']) === [],
            'two birds at one place of the family: refused' => (function () { $at = fn($p) => ['position' => $p, 'sex' => 'male', 'observed' => ['baseColor' => 'green'], 'genotype' => []]; try { inner('Api', 'infer')(['target' => 'sire', 'birds' => [$at('sire'), $at('sire_sire'), $at('sire_sire')]]); } catch (InvalidArgumentException $e) { return strpos($e->getMessage(), 'two birds') === 0; } return false; })(),
            'misspelt field of the estimator: the same refusal' => GeneticsCalculator::strayFields(['est_darknes' => 'df', 'est_darkness' => 'df', 'est_baseColor' => 'lutino', 'sex' => 'male'], GeneticsCalculator::ESTIMATE, GeneticsCalculator::INPUT_LOOK) === [['code' => 'unknown_field', 'value' => 'est_darknes']],
            'misspelt field next to a colour: error' => $codes(['m_darknes' => 'sf'] + $lutino) === ['unknown_field:m:m_darknes'],
            'genotype input needs no method inside PHP; other request fields are ignored' => $codes(['lang' => 'ja', 'action' => 'calculate', 'fbclid' => 'x']) === [],
        ];
        // それぞれの欄だけがあって入力元が無い場合（羽色・登録個体のどの欄でも）
        foreach (['baseColor', 'darkness', 'db_id', 'db_genotype', 'db_baseColor'] as $k) {
            $checks["$k without a method: error"] = $codes(['f_' . $k => 'x']) === ['mode_missing:f:'];
        }
        // 画面のフォームが送る欄（index.php の name="f_…"・"m_…" と座位の選択欄）は、すべて受け付ける
        // 父母で同じ欄は、頭（f・m）を $p で差し込んで1回だけ書かれているので、両親の分に開いてから拾う
        $form = str_replace("<?= \$fatherPhase['field'] ?>", PageData::fatherPhase()['field'], (string)file_get_contents(__DIR__ . '/index.php'));
        $form = str_replace('<?= $p ?>', 'f', $form) . str_replace('<?= $p ?>', 'm', $form);
        preg_match_all('/name="([fm]_\w+)"/', $form, $m);
        // 座位の欄は、どちらの親も全座位（index.php が LOCI から作る）
        foreach (['f_', 'm_'] as $side) foreach (array_keys(AgapornisLoci::LOCI) as $l) $m[1][] = $side . $l;
        foreach (GeneticsCalculator::PARENT_RECORD as $field) array_push($m[1], 'f_' . $field, 'm_' . $field);   // 登録の個体の欄と、羽色・濃さの欄の名前は、この2つの表から描く
        foreach (GeneticsCalculator::INPUT_LOOK as $field) array_push($m[1], 'f_' . $field, 'm_' . $field);
        $fields = array_values(array_unique($m[1]));
        $bad = array_filter($fields, fn($k) => in_array('unknown_field:' . $k[0] . ':' . $k, $codes([$k => 'x']), true));
        $checks['every field of the page form is known (' . count($fields) . '): ' . implode(',', $bad)] = count($fields) >= 37 && !$bad;
        $failed = array_keys(array_filter($checks, fn($ok) => !$ok));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) : count($checks) . ' checks OK'];
    });

    // Test 22-11o: 遺伝子型の一覧を省く交配の羽色の表（以前は残った遺伝子型だけを羽色ごとに足していて、9 座位のヘテロで確率の 7 割が消え、
    // 12 座位では 1 色も出なかった。CSV は 11 座位以上でメモリ不足で止まった。2026-12-22）
    $reg('Colour table of very large crosses: exact although the genotype list is cut (same rows as the full enumeration, hand calculation, two readings of a parent, CSV)', function () {
        $c = new GeneticsCalculator();
        $het = function (string $l, string $sex) {
            // INO 座位は、ほかの座位を隠す ino（ルチノーのアレル）を使う（pld は隠さない）
            $m = $l === 'ino' ? AgapornisLoci::splitGenotype('ino', AgapornisLoci::colours()['lutino']['genotype']['ino'])[0]
                : (string)array_values(array_filter(array_keys(AgapornisLoci::LOCI[$l]['alleles']), fn($a) => (string)$a !== AgapornisLoci::wildAllele($l)))[0];
            return AgapornisLoci::genotypeData()['loci'][$l]['byAlleles'][(function ($p) { sort($p); return implode('|', $p); })([AgapornisLoci::wildAllele($l), $m])];
        };
        $Z = AgapornisLoci::LINKAGE_GROUPS['Z_linked']['loci']; $U = AgapornisLoci::independentLoci(); $A = AgapornisLoci::LINKAGE_GROUPS['autosomal_1']['loci'];
        // 両親とも $loci がヘテロ（伴性の座位は父だけ）
        $cross = function (array $loci) use ($het, $Z) {
            $in = ['f_mode' => 'genotype', 'm_mode' => 'genotype'];
            foreach ($loci as $l) {
                $f = $l;
                $in['f_' . $f] = $het($l, 'male');
                if (!in_array($l, $Z, true)) $in['m_' . $f] = $het($l, 'female');
            }
            return $in;
        };
        $sum = fn(array $r) => array_sum(array_column($r['phenotype'], 'probability'));
        $rows = function (array $r, bool $details) {
            $o = [];
            foreach ($r['phenotype'] as $p) {
                $splits = $p['splits']; sort($splits);
                $o[$p['sex'] . '|' . $p['name']['ja'] . '|' . $p['colorKey']] = [$p['probability'], $details ? [$splits, $p['record'] ?? null, $p['eyeColor'], $p['name']['en']] : null];
            }
            ksort($o); return $o;
        };
        $same = fn(array $a, array $b) => array_keys($a) === array_keys($b) && !array_filter(array_keys($a), fn($k) => abs($a[$k][0] - $b[$k][0]) > 1e-12 || $a[$k][1] !== $b[$k][1]);

        // (1) 独立な 9 座位: 色は 3 × 3（因子の数が見える座位）× 2^7 × 雌雄 = 2,304 通りで、全部が載る。
        //     グリーンのオス = 1/2 × (1/4)^3（優性・不完全優性の3座位が無い）× (3/4)^6（劣性の6座位が出ない）
        $nine = $c->calculateOffspring($cross($U) + ['offspring_records' => 1]);
        $dominant = count(array_filter($U, fn($l) => in_array(AgapornisLoci::LOCI[$l]['type'], ['AD', 'AID'], true)));
        $green = array_values(array_filter($nine['phenotype'], fn($p) => $p['colorKey'] === 'green' && $p['sex'] === 'male'))[0]['probability'] ?? null;
        // (2) 全列挙と同じ行（確率・スプリット・記録の下書き・目の色）: 伴性の3座位と独立な7座位（26,244 通り）。INO の子（隠れる座位をまとめる）を含む
        $big = $cross(array_merge($Z, array_slice($U, 0, 7)));
        // メモリ: このページは PHP の標準の上限 128MB で開くので、結果は羽色の表だけにして、遺伝子型の一覧を持ち続けない
        $light = function (array $in) use ($c) { $r = $c->calculateOffspring($in); unset($r['genotype']); return $r; };
        $cutRows = $light($big + ['offspring_records' => 1]); $fullRows = $light($big + ['offspring_records' => 1, 'no_filter' => 1]);
        // (3) 14 座位すべて: 画面は 0.01% 以上の羽色だけ（確率は正確）、CSV は全部
        $all = $cross(array_merge($Z, $A, $U));
        $page = $light($all + ['offspring_records' => 1]);
        // CSV の表は数万行あるので、件数・合計・0.01% 以上の行だけを取り出す
        $digest = function (array $in) use ($c, $rows, $sum) {
            $r = $c->calculateOffspring($in + ['phenotype_only' => 1]);
            $o = ['n' => count($r['phenotype']), 'sum' => $sum($r), 'omitted' => $r['omitted'] ?? null, 'genotype' => $r['genotype'], 'assumptions' => array_column($r['assumptions'] ?? [], 'code')];
            $r['phenotype'] = array_filter($r['phenotype'], fn($p) => $p['probability'] >= 0.0001);
            return $o + ['want' => $rows($r, false)];
        };
        $csv = $digest($all); $want = $csv['want'];
        // (4) 母の羽色が2通りに読める（ダークグリーン。ダークとバイオレットは不明、ほかはヘテロの記録）: 2つの読み方を合わせてから 0.01% で省く
        $rec = [AgapornisLoci::RECORD_UNKNOWN_LOCI => ['dark', 'violet'], 'parblue' => AgapornisLoci::wildGenotype('parblue')];
        foreach ($Z as $l) $rec[$l] = AgapornisLoci::wildGenotype($l, 'female');
        foreach (array_diff($U, ['violet']) as $l) $rec[$l] = $het($l, 'female');
        $two = ['m_mode' => 'fromdb', 'm_db_genotype' => json_encode($rec), 'm_db_baseColor' => 'darkgreen'] + array_filter($all, fn($k) => $k[0] === 'f', ARRAY_FILTER_USE_KEY);
        $twoPage = $light($two + ['offspring_records' => 1]); $twoCsv = $digest($two); $twoWant = $twoCsv['want'];
        // (5) 同じ母（2通りの読み方）で全列挙と比べる: スプリットと記録の下書きは、その読み方で生まれうる子の分だけ
        $fatherPart = $cross(array_merge($Z, ['dark', 'violet'], array_slice($U, 1, 5)));
        $twoSmall = array_filter($fatherPart, fn($k) => $k[0] === 'f', ARRAY_FILTER_USE_KEY) + ['m_mode' => 'fromdb', 'm_db_baseColor' => 'darkgreen',
            'm_db_genotype' => json_encode(array_merge($rec, array_combine(array_slice($U, 6), array_map(fn($l) => AgapornisLoci::wildGenotype($l), array_slice($U, 6)))))];
        //     父にはダークを入れない: INO でバイオレット2因子の娘は「dd・Vv」の母からしか生まれず、ダークは無いと決まる（もう一方の読み方の Dd を混ぜない）
        $noDark = array_diff_key($twoSmall, ['f_dark' => 1]);
        $ndCut = $light($noDark + ['offspring_records' => 1]); $ndFull = $light($noDark + ['offspring_records' => 1, 'no_filter' => 1]);
        $wantDd = [AgapornisLoci::wildGenotype('dark'), (function () { foreach (AgapornisLoci::genotypeData()['loci']['violet']['genotypes'] as $g => $d) if (($d['dose'] ?? 0) === 2) return $d['canonical']; return null; })()];
        // 記録の下書きを頼まないときも、スプリットの一覧は同じ
        $splitsOf = function (array $r) { $o = []; foreach ($r['phenotype'] as $p) { $s = $p['splits']; sort($s); $o[$p['sex'] . '|' . $p['name']['ja']] = $s; } ksort($o); return $o; };
        $few = $cross(array_merge($Z, array_slice($U, 0, 4))); $plain = $light($few); $fewRows = $light($few + ['offspring_records' => 1]);
        // (7) CSV でも出しきれない交配（パーブルー・INO に変異が2種類。約 12 万 4 千通り）: 省いた割合を申告する
        $byA = fn(string $l, array $al) => AgapornisLoci::genotypeData()['loci'][$l]['byAlleles'][(function ($p) { sort($p); return implode('|', $p); })($al)];
        $pb = array_values(array_diff(array_map('strval', array_keys(AgapornisLoci::LOCI['parblue']['alleles'])), [AgapornisLoci::wildAllele('parblue')]));
        $pallid = AgapornisLoci::colours()['pallid_green']['genotype']['ino'];
        $huge = ['f_parblue' => $byA('parblue', $pb), 'm_ino' => AgapornisLoci::genotypeData()['loci']['ino']['byAlleles'][AgapornisLoci::splitGenotype('ino', $pallid)[0] . '|W']];
        foreach (['opaline' => 'opaline_green', 'cinnamon' => 'cinnamon_green'] as $l => $colour) {
            $huge['m_' . $l] = AgapornisLoci::genotypeData()['loci'][$l]['byAlleles'][AgapornisLoci::splitGenotype($l, AgapornisLoci::colours()[$colour]['genotype'][$l])[0] . '|W'];
        }
        $hugeCsv = $c->calculateOffspring($huge + $all + ['phenotype_only' => 1]);
        $hugeCut = [$c->calculateOffspring($huge + $all + ['offspring_records' => 1])['omitted']['csvCut'], $page['omitted']['csvCut']];   // 画面の「残りの羽色は CSV に入る」の案内は、CSV でも省く組には出さない
        // (8) 上限ちょうど: 羽色 × 性別が上限と同じ数なら全部、1つでも超えれば 0.01% 以上だけ（バイオレットの子が 0.005% の分布を直接渡す）
        $wz = array_combine($Z, array_map(fn($l) => AgapornisLoci::wildAllele($l), $Z)); $wa1 = array_combine($A, array_map(fn($l) => AgapornisLoci::wildAllele($l), $A));
        $zd = ['male' => [], 'female' => []];
        foreach (GametesGenerator::combineGametes(GametesGenerator::gametes($wz, $wz), GametesGenerator::generateZLinkedFemale($wz)) as $k => $p) $zd[strpos($k, '/W') !== false ? 'female' : 'male'][$k] = $p;
        $ad = GametesGenerator::combineGametes(GametesGenerator::gametes($wa1, $wa1), GametesGenerator::gametes($wa1, $wa1));
        $vw = AgapornisLoci::wildAllele('violet'); $vm = array_values(array_diff(array_map('strval', array_keys(AgapornisLoci::LOCI['violet']['alleles'])), [$vw]))[0];
        $limitRows = fn(int $limit) => count(inner($c, 'phenotypeTable')([[1.0, ['Z_linked' => $zd, 'autosomal_1' => ['male' => $ad, 'female' => $ad], 'violet' => array_fill_keys(['male', 'female'], ["$vw/$vw" => 0.9999, "$vm/$vw" => 0.0001])]]], $limit, false)[0]);
        $checks = [
            '9 unlinked loci: every colour is listed, sum 1, no colour omitted' => count($nine['phenotype']) === 2 * 3 * 3 * 2 ** 7 && abs($sum($nine) - 1) < 1e-9 && !isset($nine['omitted']),
            'the page knows when the CSV is cut too: ' . json_encode($hugeCut) => $hugeCut === [true, false],
            'green cock by hand' => $dominant === 3 && $green !== null && abs($green - 0.5 * 0.25 ** 3 * 0.75 ** 6) < 1e-15,
            'the page asks for no genotype list' => $nine['genotype'] === [],
            'same rows as the full enumeration, with splits, record drafts and eye colour' => !isset($cutRows['omitted']) && !isset($fullRows['omitted']) && $same($rows($cutRows, true), $rows($fullRows, true)),
            // 息子は Z の見た目が1通り（母が野生型）: 6 × 1,152 = 6,912（パーブルー 2 × ダーク 3、独立な座位 3 × 3 × 2^7）。
            // INO でない娘は Z の見た目が 4 通り: 27,648。INO の娘は 4 × パーブルー 2 × 見える座位（バイオレット 3・オレンジフェイス 2・ペールヘッド 3）= 144
            '14 loci: the CSV table is complete (34,704 colours x sex by hand, sum 1)' => $csv['n'] === 6912 + 27648 + 144 && abs($csv['sum'] - 1) < 1e-9 && $csv['omitted'] === null && $csv['genotype'] === [],
            '14 loci: the page lists exactly the colours at or above 0.01%, with exact probabilities' => count($want) > 1000 && $same($rows($page, false), $want) && abs($sum($page) + $page['omitted']['phenotypeProbability'] - 1) < 1e-9 && $page['omitted']['phenotypeProbability'] > 0.1,
            'the table is sorted by probability' => (function ($p) { $s = $p; rsort($s); return $p === $s; })(array_column($page['phenotype'], 'probability')),
            'two readings of the mother: the cut is applied after adding them up' => count($twoWant) > 100 && count($twoWant) < $twoCsv['n'] && $same($rows($twoPage, false), $twoWant) && abs($twoCsv['sum'] - 1) < 1e-9,
            'two readings, no dark factor in the father: the record drafts hold only what that reading can give' => !isset($ndCut['omitted']) && !isset($ndFull['omitted']) && $same($rows($ndCut, true), $rows($ndFull, true)),
            'two readings: an INO daughter shows no dark factor, so the draft leaves it unknown' => (function ($rowsIn) use ($wantDd) {
                $x = array_filter($rowsIn, fn($p) => $p['sex'] === 'female' && ($p['record']['genotype']['violet'] ?? '') === $wantDd[1] && !in_array($p['record']['genotype']['ino'] ?? null, [null, AgapornisLoci::wildGenotype('ino', 'female')], true));
                return $x && !array_filter($x, fn($p) => isset($p['record']['genotype']['dark']) || !in_array('dark', $p['record']['unknown'], true));
            })($ndCut['phenotype']),
            'splits are the same without record drafts' => $splitsOf($plain) === $splitsOf($fewRows),
            'CSV beyond its limit reports the share left out' => isset($hugeCsv['omitted']) && $hugeCsv['omitted']['phenotypeProbability'] > 0 && $hugeCsv['omitted']['phenotypeProbability'] < 1
                && abs($sum($hugeCsv) + $hugeCsv['omitted']['phenotypeProbability'] - 1) < 1e-9,
            'limit: 4 colours x sex with a limit of 4 are all listed, with a limit of 3 only those at or above 0.01%' => [$limitRows(4), $limitRows(3)] === [4, 2],
            'assumptions are kept in the CSV result' => $twoCsv['assumptions'] === array_column($twoPage['assumptions'] ?? [], 'code') && !empty($twoCsv['assumptions']),
        ];
        $failed = array_keys(array_filter($checks, fn($ok) => !$ok));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) . ' ' . json_encode([count($nine['phenotype']), $green, $csv['n'], count($want), count($page['phenotype']), count($twoWant), count($twoPage['phenotype']), $twoCsv['n']]) : count($checks) . ' checks OK'];
    });

    // Test 22-11p: 連鎖する組の表（LINKAGE_GROUPS）と、配偶子の計算が扱う座位が同じ。README「Porting to Other Species」に書いた制限を縛る
    // （表に伴性の座位を足しても計算は3座位のままで、足した変異がエラーなしに消える。移植する人がこの試験で気づけるようにする）
    // 表に1行足しただけでは効かない所: 足した人が、ここで何をすべきか分かるように落とす
    $reg('A new linkage, generation or health rule names the code that has to change with it', function () {
        $out = [];
        if (count(array_unique(array_map([AgapornisLoci::class, 'groupOf'], AgapornisLoci::LOOKALIKE_LOCI))) !== count(AgapornisLoci::LOOKALIKE_LOCI)) $out[] = 'LOOKALIKE_LOCI の座位どうしが同じ連鎖の組: FamilyEstimatorV3 の2座位の推定は、別々に伝わる前提で掛けている。配偶子から作る形に直す';
        $deep = AgapornisLoci::ANCESTOR_DEPTH; $names = PageData::GENERATION_NAMES;
        if ($deep >= count($names)) $out[] = "家系図は {$deep} 代上まであるのに、呼び名（PageData::GENERATION_NAMES）は " . count($names) . ' 個: 呼び名と辞書の文を足す';
        $read = ['inbreeding', 'unsure', 'lineages', 'planLimit', 'general', 'doubleFactor', 'manySplits'];
        if ($odd = array_merge(array_diff(array_keys(AgapornisLoci::HEALTH_RULES), $read), array_diff($read, array_keys(AgapornisLoci::HEALTH_RULES)))) $out[] = 'HEALTH_RULES の種類が変わった（' . implode(', ', $odd) . '）: PairEvaluator::judge と renderInbreedingLimitSection に、その種類の判定と文を足してから、この一覧を直す';
        return [!$out, $out ? 'NG: ' . implode('／', $out) : 'the tables and the code that reads them agree'];
    });
    $reg('Linkage groups are the ones the gamete code is written for', function () {
        $calc = new GeneticsCalculator(); $bad = [];
        $mut = fn(string $l) => array_values(array_diff(array_map('strval', array_keys(AgapornisLoci::LOCI[$l]['alleles'])), [AgapornisLoci::wildAllele($l)]))[0];
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) {
            $z = AgapornisLoci::isSexLinkedGroup($group);
            $m = array_combine($cfg['loci'], array_map($mut, $cfg['loci'])); $w = array_combine($cfg['loci'], array_map(fn($l) => AgapornisLoci::wildAllele($l), $cfg['loci']));
            // 全座位が変異の染色体を1本持つオス: どの座位の変異も、組換えを含めて配偶子のちょうど半分に出る
            $gametes = GametesGenerator::gametes($m, $w);
            foreach ($cfg['loci'] as $l) {
                $share = 0.0;
                foreach ($gametes as $key => $p) if ((GametesGenerator::keyToHaplotype($group, (string)$key)[$l] ?? null) === $m[$l]) $share += $p;
                if (abs($share - 0.5) > 1e-12) $bad[] = "$group/$l: $share";
            }
        }
        // 伴性の座位は Z の組に、ほかの座位は独立な座位の一覧か常染色体の組に、ちょうど1回ずつ入っている
        $placed = array_merge(AgapornisLoci::independentLoci(), ...array_values(array_map(fn($g) => $g['loci'], AgapornisLoci::LINKAGE_GROUPS)));
        foreach (AgapornisLoci::LOCI as $l => $cfg) {
            if (count(array_keys($placed, $l, true)) !== 1) $bad[] = "$l: 遺伝の仕方の表に " . count(array_keys($placed, $l, true)) . ' 回';
            if (!isset(AgapornisLoci::genotypeOptions()[$l])) $bad[] = "$l: genotypeOptions に無い（家族推定が全部「矛盾」になる）";
        }
        // 二重の乗換えの前提を言うのは、3座位以上の組が全部ヘテロの親だけ。2座位の組では起こらない
        $said = fn(array $in) => array_values(array_filter(array_column($calc->calculateOffspring($in)['assumptions'] ?? [], 'parent', 'code'), fn($code) => $code === 'double_crossover', ARRAY_FILTER_USE_KEY));
        if ($said(['f_dark' => 'Dd', 'f_parblue' => '+aq', 'm_dark' => 'Dd', 'm_parblue' => '+aq'])) $bad[] = '2座位の組で、二重の乗換えの前提を言う';
        if ($said(['f_cinnamon' => '+cin', 'f_ino' => '+ino', 'f_opaline' => '+op']) !== ['f']) $bad[] = 'Z の3座位がヘテロの父で、二重の乗換えの前提を言わない';
        // 因子の数を添えるのは、不完全優性の座位の変異だけ
        foreach (AgapornisLoci::genotypeOptions() as $l => $of) foreach (array_merge(...array_values($of)) as [$g, $text]) {
            $n = AgapornisLoci::LOCI[$l]['type'] === 'AID' ? count(array_diff(AgapornisLoci::splitGenotype($l, $g), [AgapornisLoci::wildAllele($l)])) : 0;
            if (preg_match('/ \((\w+)\)$/', $text, $x) ? ['SF' => 1, 'DF' => 2][$x[1]] !== $n : $n !== 0) $bad[] = "$l $g: 選択肢の因子の数「{$text}」";
        }
        // 率の組から配偶子の型が決まらない数の座位は、黙って計算せずに止まる
        try { inner('GametesGenerator', 'crossovers')(['cinnamon', 'ino', 'opaline', 'dark'], 0.0); $bad[] = '4座位の組を黙って計算する'; } catch (LogicException $e) { /* 止まるのが正しい */ }
        return [!$bad, $bad ? 'NG: ' . implode(' / ', $bad) : count($placed) . ' loci placed once, every linked locus is transmitted'];
    });

    // Test 22-12: 遺伝子型推定は画面の小文字 sf/df を受け付け、INO で濃さ未入力なら判断しない
    $reg('GenotypeEstimator: darkness sf/df (any case), INO dark unknown', function () use ($locusOf) {
        $est = new GenotypeEstimator();
        $d = fn($color, $dk) => $locusOf($est->estimate('male', $color, $dk)['loci'], 'dark');
        $checks = [
            'green+sf -> Dd' => ($d('green', 'sf')['genotype'] ?? null) === 'Dd',
            'green+SF -> Dd' => ($d('green', 'SF')['genotype'] ?? null) === 'Dd',
            'green+df -> DD' => ($d('green', 'df')['genotype'] ?? null) === 'DD',
            'olive+none -> DD (colour name)' => ($d('olive', 'none')['genotype'] ?? null) === 'DD',
            'lutino+none -> conf 0' => ($d('lutino', 'none')['standing'] ?? null) === 'unknown',
            'lutino+sf -> Dd conf 100' => ($d('lutino', 'sf')['standing'] ?? null) === 'sure',
            'resolveDarkGenotype lutino -> null' => AgapornisLoci::resolveDarkGenotype(['baseColor' => 'lutino']) === null,
        ];
        $failed = array_keys(array_filter($checks, fn($v) => !$v));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) : count($checks) . ' checks OK'];
    });

    // Test 22-13: 血統書用の注入データ（PEDIGREE_DATA）が正本から欠けなく作られている
    $reg('Pedigree data: built from SSOT (academic notation)', function () {
        $d = GenotypeEstimator::pedigreeData();
        $missing = [];
        $walk = function ($v) use (&$walk, &$missing, $d) {
            if (!is_array($v)) return;
            if (array_keys($v) === [0, 1] && is_string($v[0]) && is_string($v[1])) {
                if (!isset($d['academic'][$v[0]])) $missing[] = $v[0];
                return;
            }
            foreach ($v as $c) $walk($c);
        };
        $walk(AgapornisLoci::genotypeOptions());
        $checks = [
            'academic +W' => ($d['academic']['+W'] ?? null) === '+/W',
            'academic inoW' => ($d['academic']['inoW'] ?? null) === 'Z^ino/W',
            'academic covers genotypeOptions' => !$missing,
            'every symbol of the academic notation has a name on the sheet' => array_values(array_diff(array_unique(explode('/', implode('/', $d['academic']))), array_keys($d['symbols']), $d['wild'], ['W'])) === []
                && count($d['symbols']) === 16 && $d['symbols']['b^tq'] === ['ja' => 'ターコイズ', 'en' => 'Turquoise'] && $d['symbols']['Z^ino']['en'] === 'INO',
        ];
        $failed = array_keys(array_filter($checks, fn($v) => !$v));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) . ($missing ? ' missing=' . implode(',', $missing) : '') : count($checks) . ' checks OK'];
    });

    // Test 22-14: JS 向けの正本の表（GENOTYPE_DATA）が色の定義・選択肢から正しく作られている
    $reg('Genotype data: canonical forms, colour signatures, planner targets, INO types', function () {
        $d = AgapornisLoci::genotypeData();
        $checks = [
            'ino+ -> +ino' => AgapornisLoci::canonicalGenotype('ino', 'ino+') === '+ino',
            'eded -> EdEd' => AgapornisLoci::canonicalGenotype('edged', 'eded') === 'EdEd',
            'aq+ -> +aq' => AgapornisLoci::canonicalGenotype('parblue', 'aq+') === '+aq',
            'wild female ino +W' => AgapornisLoci::wildGenotype('ino', 'female') === '+W',
            'inoW expressed, dose 1' => ($d['loci']['ino']['genotypes']['inoW']['expressed'] ?? null) === true && ($d['loci']['ino']['genotypes']['inoW']['dose'] ?? null) === 1,
            'every colour has a unique signature' => count($d['colorKey']['bySignature']) === count(AgapornisLoci::colours()),
            'lutino target: ino in both sexes' => PathFinder::targets()['lutino']['required']['ino'] === ['inoino', 'inoW'],
            'INO types from colour definitions' => $d['inoTypes'] === [['tqtq', 'pure_white'], ['aqaq', 'creamino'], ['tqaq', 'creamino_seagreen'], ['++', 'lutino']],
            'darkness by dark' => $d['darknessByDark'] === ['dd' => 'none', 'Dd' => 'sf', 'DD' => 'df'],
            'darkness choices' => AgapornisLoci::darknessChoices() === array_values($d['darknessByDark']),
            'pure_white female genotype tqtq/inoW' => $d['byColor']['pure_white']['female'] === ['parblue' => 'tqtq', 'ino' => 'inoW'],
        ];
        $failed = array_keys(array_filter($checks, fn($v) => !$v));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) : count($checks) . ' checks OK'];
    });

    // Test 22-15: 繁殖計画が引く交配表（crossTable）が交配計算から欠けなく作られている
    $reg('Cross table: every locus pair from GeneticsCalculator, per-sex totals 1, canonical keys', function () {
        $t = GeneticsCalculator::crossTable();
        $bad = [];
        foreach (array_keys(AgapornisLoci::LOCI) as $locus) {
            $g = AgapornisLoci::canonicalGenotypes($locus);
            foreach ($g['male'] as $m) foreach ($g['female'] as $f) {
                foreach (['male', 'female'] as $sex) {
                    $dist = $t[$locus][$m][$f][$sex] ?? null;
                    if ($dist === null || abs(array_sum($dist) - 1) > 1e-6 || array_diff(array_keys($dist), $g[$sex])) $bad[] = "$locus $m x $f $sex";
                }
            }
        }
        $known = [
            'tqtq x aqaq -> tqaq 100%' => abs(($t['parblue']['tqtq']['aqaq']['male']['tqaq'] ?? 0) - 1) < 1e-9,
            '+ino x +W -> inoW female 50%' => abs(($t['ino']['+ino']['+W']['female']['inoW'] ?? 0) - 0.5) < 1e-9,
            '+ino x +W -> no inoino male' => !isset($t['ino']['+ino']['+W']['male']['inoino']),
            'Dd x Dd -> DD 25%' => abs(($t['dark']['Dd']['Dd']['female']['DD'] ?? 0) - 0.25) < 1e-9,
        ];
        $failed = array_merge($bad, array_keys(array_filter($known, fn($v) => !$v)));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', array_slice($failed, 0, 5)) : count($known) . ' known values + all pairs OK'];
    });

    // Test 22-16: 連鎖する組の交配表（linkedCrossTable）が組換え率込みで作られている
    $reg('Linked cross table: all haplotype pairs, per-sex totals 1, cis/trans recombination', function () {
        $t = GeneticsCalculator::linkedCrossTable();
        $bad = [];
        foreach ($t as $group => $g) {
            foreach ($g['cross'] as $mk => $row) foreach ($row as $fk => $d) foreach (['male', 'female'] as $sex) {
                if (abs(array_sum($d[$sex]) - 1) > 1e-6) $bad[] = "$group $mk x $fk $sex";
            }
        }
        $z = $t['Z_linked']['cross']; $a = $t['autosomal_1']['cross'];
        $known = [
            'Z: 78 male pairs x 12 female haplotypes' => count($z) === 78 && count(reset($z)) === 12,
            'A1: 21 x 21 pairs' => count($a) === 21 && count(reset($a)) === 21,
            'cin-ino cis: cinW|inoW daughters 48.5%' => abs(($z['+|+|+/cin|ino|+']['+|+|+']['female']['cinW|inoW|+W'] ?? 0) - 0.485) < 1e-9,
            'cin-ino trans: cinW|inoW daughters 1.5%' => abs(($z['+|ino|+/cin|+|+']['+|+|+']['female']['cinW|inoW|+W'] ?? 0) - 0.015) < 1e-9,
            'dark-parblue cis: Dd|+aq 43%' => abs(($a['D|aq/d|+']['d|+/d|+']['male']['Dd|+aq'] ?? 0) - 0.43) < 1e-9,
            'dark-parblue trans: Dd|+aq 7%' => abs(($a['D|+/d|aq']['d|+/d|+']['male']['Dd|+aq'] ?? 0) - 0.07) < 1e-9,
        ];
        $failed = array_merge(array_slice($bad, 0, 5), array_keys(array_filter($known, fn($v) => !$v)));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) : count($known) . ' known values + all pairs OK'];
    });

    // Test 22-17: 色の判定は見た目で行う（表記違い・スプリット・見た目が同じ遺伝子型・INO に隠されたダーク）
    $reg('Colour key by phenotype: splits, notation, Pi+/PiPi, pldino, INO hides dark', function () {
        $k = fn(array $g) => AgapornisLoci::findColorKey($g);
        $offspringKeys = function (array $in) {
            $keys = [];
            foreach ((new GeneticsCalculator())->calculateOffspring($in)['phenotype'] as $r) $keys[] = $r['colorKey'];
            return array_values(array_unique($keys));
        };
        $checks = [
            'parblue split +aq -> green' => $k(['parblue' => '+aq', 'dark' => 'dd']) === 'green',
            'edged split +Ed -> green' => $k(['parblue' => '++', 'dark' => 'dd', 'edged' => '+Ed']) === 'green',
            'ino split ino+ -> green' => $k(['parblue' => '++', 'dark' => 'dd', 'ino' => 'ino+']) === 'green',
            'PiPi -> pied_dom_green' => $k(['parblue' => '++', 'dark' => 'dd', 'pied_dom' => 'PiPi']) === 'pied_dom_green',
            // パリッドイノ（pldino のオス）は中間の色で、パリッドとは別（定義色には無い。名前は Pallidino）
            'pldino is not pallid_green (Pallidino, an intermediate colour)' => $k(['parblue' => '++', 'dark' => 'dd', 'ino' => 'pldino']) === null
                && inner('AgapornisLoci', 'generateColorName')(['ino' => 'pldino'])['en'] === 'Pallidino Green'
                && inner('AgapornisLoci', 'generateColorName')(['ino' => '+pld'])['en'] === 'Green'
                && $k(['ino' => 'pldpld']) === 'pallid_green',
            'lutino with Dd -> lutino' => $k(['parblue' => '++', 'dark' => 'Dd', 'ino' => 'inoW']) === 'lutino',
            'offspring +aq x ++ all green' => $offspringKeys(['f_parblue' => '+aq', 'm_parblue' => '++']) === ['green'],
            'offspring Ed+ x Ed+: green and edged_green' => (function () use ($offspringKeys) { $x = $offspringKeys(['f_edged' => 'Ed+', 'm_edged' => 'Ed+']); sort($x); return $x === ['edged_green', 'green']; })(),
        ];
        $failed = array_keys(array_filter($checks, fn($v) => !$v));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) : count($checks) . ' checks OK'];
    });

    // Test 22-18: 繁殖計画の目標は見た目の完全一致（色を隠す・変える座位も条件に入る）
    $reg('Planner targets: allowed genotypes per locus by phenotype (INO excluded from green, splits included)', function () {
        $t = PathFinder::targets();
        $checks = [
            'green: ino allows wild and splits only' => $t['green']['allowed']['ino'] === ['++', '+pld', '+ino', '+W'],
            'green: parblue allows splits' => in_array('+aq', $t['green']['allowed']['parblue'], true) && !in_array('aqaq', $t['green']['allowed']['parblue'], true),
            'lutino: dark not constrained (hidden by INO)' => !isset($t['lutino']['allowed']['dark']),
            'pied_dom_green: Pi+ and PiPi' => $t['pied_dom_green']['allowed']['pied_dom'] === ['Pi+', 'PiPi'],
            // INO の色は、INO に隠される7座位（ダーク・ドミナントパイド・レセッシブパイド・ダイリュート・ファロー2種・エッジド）を問わない
            'every target constrains every locus (INO colours: all but the 7 hidden by INO)' => count(array_filter($t, fn($x, $k) => count($x['allowed'])
                < count(AgapornisLoci::LOCI) - (($x['allowed']['ino'] ?? null) === ['inoino', 'inoW'] ? 7 : 0), ARRAY_FILTER_USE_BOTH)) === 0,
            'calculator: dominant pied SL ino cock x green hen -> the INO daughters are lutino (pied hidden, p.620); dominant pied green sons' => (function () {
                $r = (new GeneticsCalculator())->calculateOffspring(['f_ino' => 'inoino', 'f_pied_dom' => 'PiPi', 'm_mode' => 'phenotype', 'm_baseColor' => 'green', 'no_filter' => 1]);
                $names = array_map(fn($p) => $p['sex'] . ':' . $p['colorKey'] . ':' . round($p['probability'], 6), $r['phenotype']);
                sort($names);
                return $names === ['female:lutino:0.5', 'male:pied_dom_green:0.5'];
            })(),
            'lutino: dominant pied and dilute not constrained (hidden by INO, Compendium pp.388, 620)' => !isset($t['lutino']['allowed']['pied_dom']) && !isset($t['lutino']['allowed']['dilute'])
                && isset($t['lutino']['allowed']['opaline']) && isset($t['lutino']['allowed']['pale_headed']),
        ];
        $failed = array_keys(array_filter($checks, fn($v) => !$v));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) : count($checks) . ' checks OK'];
    });

    // Test 22-19: ALBS の出陳区分（2016 Show Classifications）と AOC、シナモンイノ
    $reg('ALBS classes: INO names, AOC colours have no ALBS name, cinnamon ino', function () {
        $defs = AgapornisLoci::colours();
        $named = array_filter(array_keys($defs), fn($k) => $defs[$k]['albs'] !== null);
        $albsClass = fn(string $key): ?string => ($name = AgapornisLoci::colours()[$key]['albs']) === null ? null : inner('AgapornisLoci', 'albsClass')($name);
        $classed = array_filter(array_keys($defs), fn($k) => $albsClass($k) !== null);
        $checks = [
            // 定義に無い色（generateColorName で名付けた色）は ALBS に区分が無い（AOC）。組み立てた英語名を ALBS 名に入れない
            'resolveColor: a colour without a definition has no ALBS name (AOC)' => AgapornisLoci::resolveColor(['ino' => 'pldino'])['albs'] === null,
            'every ALBS name maps to an ALBS class' => array_values($named) === array_values($classed),
            'pure_white: Whitefaced Par-Blue Creamino' => $albsClass('pure_white') === 'Whitefaced Par-Blue Creamino',
            'creamino_seagreen: Seagreen Par-Blue Creamino' => $albsClass('creamino_seagreen') === 'Seagreen Par-Blue Creamino',
            'olive: Medium and Dark Green' => $albsClass('olive') === 'Medium and Dark Green',
            'pale fallow green is AOC' => $defs['fallow_pale_green']['albs'] === null && $albsClass('fallow_pale_green') === null,
            'cinnamon ino defined and AOC' => isset($defs['cinnamon_ino_green']) && $defs['cinnamon_ino_green']['albs'] === null,
            'cinW + inoW resolves to cinnamon_ino_green' => AgapornisLoci::findColorKey(['parblue' => '++', 'cinnamon' => 'cinW', 'ino' => 'inoW']) === 'cinnamon_ino_green',
            'one factor of a dominant locus is seen: Dominant Pied Green' => AgapornisLoci::resolveColor(['parblue' => '++', 'pied_dom' => 'Pi+'])['albs'] === AgapornisLoci::colours()['pied_dom_green']['albs'] && AgapornisLoci::findColorKey(['parblue' => '++', 'pied_dom' => 'Pi+']) === 'pied_dom_green',
            'opaline cinnamon ino named' => inner('AgapornisLoci', 'generateColorName')(['parblue' => '++', 'opaline' => 'opop', 'cinnamon' => 'cincin', 'ino' => 'inoino'])['en'] === 'Opaline Cinnamon Ino Green',
        ];
        $failed = array_keys(array_filter($checks, fn($v) => !$v));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) : count($checks) . ' checks OK (' . count($classed) . ' ALBS classes, ' . (count($defs) - count($classed)) . ' AOC)'];
    });

    // Test 22-20 (ISSUE-01): 未知・未指定の羽色を野生型として計算しない。羽色からの入力の仮定を結果に載せる
    $reg('Unknown is not wild type: unknown/missing colour is an error; assumptions are reported', function () {
        $c = new GeneticsCalculator();
        $unknown = $c->calculateOffspring(['f_mode' => 'phenotype', 'f_baseColor' => 'no_such_colour', 'm_mode' => 'phenotype', 'm_baseColor' => 'lutino']);
        $missing = $c->calculateOffspring(['f_mode' => 'phenotype', 'm_mode' => 'phenotype', 'm_baseColor' => 'lutino']);
        $noRecord = $c->calculateOffspring(['f_mode' => 'fromdb', 'm_mode' => 'phenotype', 'm_baseColor' => 'green']);
        $ok = $c->calculateOffspring(['f_mode' => 'phenotype', 'f_baseColor' => 'green', 'm_mode' => 'phenotype', 'm_baseColor' => 'lutino']);
        $asm = array_map(fn($a) => $a['parent'] . ':' . $a['code'], $ok['assumptions'] ?? []);
        sort($asm);
        $fam = (new FamilyEstimatorV3())->estimate(['sire' => ['sex' => 'male', 'phenotype' => ['baseColor' => '']], 'dam' => ['sex' => 'female', 'phenotype' => ['baseColor' => 'aqua']]], 'sire');
        $famParblue = array_column(array_values(array_filter($fam['loci'], fn($l) => $l['locusKey'] === 'parblue'))[0]['candidates'], 'exactPercent', 'genotype');
        $checks = [
            'unknown colour -> error colour_unknown, no results' => ($unknown['errors'][0]['code'] ?? '') === 'colour_unknown' && !$unknown['phenotype'],
            'missing colour -> error colour_missing' => ($missing['errors'][0]['code'] ?? '') === 'colour_missing' && !$missing['phenotype'],
            'fromdb without record -> error record_missing' => ($noRecord['errors'][0]['code'] ?? '') === 'record_missing',
            'valid colours -> results + assumptions' => count($ok['phenotype']) > 0 && $asm === ['f:no_hidden_splits', 'm:ino_dark_unknown', 'm:ino_hidden', 'm:no_hidden_splits', 'm:violet_unknown'],
            'family: bird without colour keeps every parblue genotype possible' => count($famParblue) === 6 && abs(array_sum($famParblue) - 100) < 0.5,
        ];
        $failed = array_keys(array_filter($checks, fn($v) => !$v));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) : count($checks) . ' checks OK'];
    });

    // Test 22-21 (ISSUE-03): 性別と両立しない伴性遺伝子型は計算に入れない。メスのホモ表記は読み替えを通知する
    $reg('Sex-linked input: hen heterozygote and cock hemizygote are errors; hen homozygous notation is read as hemizygous with a notice', function () {
        $c = new GeneticsCalculator();
        $sons = function (array $in) use ($c) {
            $out = [];
            foreach ($c->calculateOffspring($in + ['no_filter' => 1])['genotype'] ?? [] as $g) {
                if ($g['sex'] === 'male') $out[$g['genotype']['Z_linked']] = round($g['probability'], 6);
            }
            ksort($out);
            return $out;
        };
        $het = $c->calculateOffspring(['m_ino' => '+ino']);
        $comp = $c->calculateOffspring(['m_ino' => 'pldino']);
        $hom = $c->calculateOffspring(['m_ino' => 'inoino']);
        $checks = [
            'hen +ino -> error female_heterozygous' => ($het['errors'][0]['code'] ?? '') === 'female_heterozygous' && !$het['phenotype'],
            'hen pldino -> error female_heterozygous' => ($comp['errors'][0]['code'] ?? '') === 'female_heterozygous',
            'hen inoino -> notice, same sons as inoW' => ($hom['notices'][0]['to'] ?? '') === 'inoW' && $sons(['m_ino' => 'inoino']) === $sons(['m_ino' => 'inoW']),
            'cock ino+ is the same as +ino (not wild type)' => $sons(['f_ino' => 'ino+']) === $sons(['f_ino' => '+ino']) && $sons(['f_ino' => 'ino+']) !== $sons(['f_ino' => '++']),
            'offspring sex and hemizygosity agree' => (function () use ($c) {
                foreach ($c->calculateOffspring(['f_ino' => '+ino', 'f_opaline' => '+op', 'm_cinnamon' => 'cinW', 'no_filter' => 1])['genotype'] as $g) {
                    if (($g['sex'] === 'female') !== str_ends_with($g['genotype']['Z_linked'], '/W')) return false;
                }
                return true;
            })(),
        ];
        $failed = array_keys(array_filter($checks, fn($v) => !$v));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) : count($checks) . ' checks OK'];
    });

    // Test 22-22: 相（cis / trans）の指定が計算に届く。不明なら並べ方の平均で、前提に載る
    $reg('Phase input: cis 48.5% / trans 1.5%; unknown phase is the average and is reported', function () {
        $c = new GeneticsCalculator();
        $p = function (string $phase) use ($c) {
            $r = $c->calculateOffspring(['f_ino' => '+ino', 'f_cinnamon' => '+cin', 'f_z_phase' => $phase, 'no_filter' => 1]);
            $sum = 0;
            foreach ($r['genotype'] as $g) if ($g['sex'] === 'female' && $g['genotype']['Z_linked'] === 'cin|ino|+/W') $sum += $g['probability'];
            return [round($sum / 0.5, 6), array_column($r['assumptions'] ?? [], 'code')];
        };
        [$cis, $cisAsm] = $p('cis'); [$trans] = $p('trans'); [$unk, $unkAsm] = $p('');
        $a1 = $c->calculateOffspring(['f_dark' => 'Dd', 'f_parblue' => '+aq', 'm_parblue' => 'aqaq', 'no_filter' => 1]);
        $checks = [
            'cis 48.5%' => abs($cis - 0.485) < 1e-9 && $cisAsm === [],
            'trans 1.5%' => abs($trans - 0.015) < 1e-9,
            'unknown = mean of cis and trans, flagged' => abs($unk - ($cis + $trans) / 2) < 1e-9 && $unkAsm === ['phase_unknown'],
            'dark-parblue double heterozygote flagged' => array_column($a1['assumptions'] ?? [], 'group') === ['autosomal_1'],
        ];
        $failed = array_keys(array_filter($checks, fn($v) => !$v));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) . " (cis=$cis trans=$trans unknown=$unk)" : count($checks) . ' checks OK'];
    });

    // Test 22-23 (ISSUE-02): 家系推定は家系図全体からの厳密な事後確率。確信度は「座位の平均」と「全座位が同時に正しい確率」を分ける
    $reg('Family inference: exact posterior; mean per locus and all-loci probability are separate numbers', function () {
        $b = fn(string $sex, string $colour) => ['sex' => $sex, 'phenotype' => ['baseColor' => $colour]];
        $run = fn(array $map, string $pos) => (new FamilyEstimatorV3())->estimate($map, $pos);
        $locus = function (array $r, string $key): array {
            foreach ($r['loci'] as $l) if ($l['locusKey'] === $key) return array_column($l['candidates'], 'percent', 'genotype');
            return [];
        };
        $aqua = $run(['sire' => $b('male', 'aqua')], 'sire');
        $sib = $run(['sire' => $b('male', 'green'), 'dam' => $b('female', 'green'), 'offspring' => [$b('male', 'green'), $b('female', 'aqua')]], 'offspring_0');
        $son = $run(['sire' => $b('male', 'green'), 'dam' => $b('female', 'green'), 'offspring' => [$b('male', 'green'), $b('female', 'lutino')]], 'offspring_0');
        $mate = $run(['sire' => $b('male', 'green'), 'dam' => $b('female', 'aqua'), 'offspring' => array_fill(0, 6, $b('male', 'green'))], 'sire');
        $bad = $run(['sire' => $b('male', 'aqua'), 'dam' => $b('female', 'aqua'), 'offspring' => [$b('male', 'green')]], 'offspring_0');
        $badParblue = array_values(array_filter($bad['loci'], fn($l) => $l['locusKey'] === 'parblue'))[0];
        $conf = $son['confidence'];
        // 2座位が 2/3 ずつの息子: 全座位が同時に正しいのは 4/9 = 44.4%（以前は、丸めた 66.7% どうしを掛けて 44.5% と書いた）
        $split = ['dilute' => '+dil', 'pied_rec' => '+pi'];
        $parent = fn(string $sex) => ['sex' => $sex, 'phenotype' => ['baseColor' => 'green'], 'genotype' => [AgapornisLoci::RECORD_UNKNOWN_LOCI => []] + $split + array_combine($all = array_keys(AgapornisLoci::LOCI), array_map(fn($l) => AgapornisLoci::wildGenotype($l, $sex), $all))];
        $ninths = $run(['sire' => $parent('male'), 'dam' => $parent('female'), 'offspring' => [$b('male', 'green')]], 'offspring_0')['confidence'];
        $product = 1.0;
        foreach ($son['loci'] as $l) $product *= $l['topPercent'] / 100;
        $checks = [
            'aqua cock alone is aqaq 100%' => $locus($aqua, 'parblue') === ['aqaq' => '100.0'],
            'green chick with an aqua sibling: +aq 66.7% / ++ 33.3%' => $locus($sib, 'parblue') === ['+aq' => '66.7', '++' => '33.3'],
            'green son with a lutino sister: ++ 50% / +ino 50%' => $locus($son, 'ino') == ['++' => '50.0', '+ino' => '50.0'],
            'green cock x aqua hen, 6 green chicks: ++ 94.1%' => ($locus($mate, 'parblue')['++'] ?? 0) === '94.1',
            'contradictory pedigree is reported, not filled in' => !empty($badParblue['inconsistent']) && $badParblue['candidates'] === [] && $bad['confidence']['meanLocus'] === null && $bad['confidence']['inconsistentLoci'] === ['parblue'],
            'two loci at 2/3 each: 4/9 = 44.4%, exact, not the product of the rounded numbers' => $ninths['allLociText'] === '44.4' && $ninths['allLociExact'] === true && abs($ninths['allLoci'] - 400 / 9) < 1e-9,
            'mean per locus is the arithmetic mean' => abs($conf['meanLocus'] - array_sum(array_column($son['loci'], 'topPercent')) / 14) < 1e-9,
            'all-loci probability is the product, far below the mean' => abs($conf['allLoci'] - $product * 100) < 1e-9 && $conf['allLoci'] < $conf['meanLocus'],
            'product is marked approximate when linked loci are undetermined' => $conf['allLociExact'] === false,
            'overallConfidence is gone' => !array_key_exists('overallConfidence', $son),
            'candidate probabilities sum to 100' => count(array_filter($son['loci'], fn($l) => abs(array_sum(array_column($l['candidates'], 'exactPercent')) - 100) > 1e-9)) === 0,
        ];
        $failed = array_keys(array_filter($checks, fn($v) => !$v));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) : count($checks) . ' checks OK'];
    });

    // Test 22-24 (ISSUE-04): 計画を実際の交配計算で再現し、順番と雌雄の割り当てを比べる
    $reg('PathFinder: plans are reproduced with the calculator; order and sex assignment are compared', function () {
        $pf = new PathFinder();
        $oa = chainsOf('opaline_aqua');
        $cs = chainsOf('opaline_seagreen_dark');
        $plain = $pf->findPath('opaline_aqua', false);
        $scenario = $pf->findPath('opaline_aqua')['scenario']['phases'][0]['pairings'][0];
        $unreproducible = [];
        foreach (PathFinder::targets() as $key => $t) {
            if (strpos(AgapornisLoci::colours()[$key]['category'], '+')) continue;   // 全色は scripts/ref-check が見る。ここは基本の色だけ
            if (inner($pf, 'chained')(AgapornisLoci::colours()[$key]['genotype'], (string)$key) && $pf->findPath((string)$key)['evaluation'] === null) $unreproducible[] = $key;
        }
        $checks = [
            'opaline aqua: fixed plan 6.25%, hens only' => abs($oa['legacy']['final']['total'] - 0.0625) < 1e-9 && $oa['legacy']['final']['male'] == 0,
            'opaline aqua: best plan 12.5%, both sexes' => abs($oa['best']['final']['total'] - 0.125) < 1e-9 && $oa['best']['final']['male'] > 0 && ($pf->findPath('opaline_aqua')['evaluation']['fixed']['total'] ?? null) === $oa['legacy']['final']['total'],
            'scenario shows the best assignment (opaline cock x aqua hen)' => $scenario['male_key'] === 'opaline_green' && $scenario['female_key'] === 'aqua',
            'opaline seagreen dark: fixed plan cannot produce it, best plan can' => $cs['legacy']['final']['total'] == 0 && $cs['best'] !== null && $cs['best']['final']['total'] > 0,
            'no evaluation when only the steps are asked for' => $plain['evaluation'] === null,
            'every tier-1 multi-gene plan is reproducible' => $unreproducible === [],
        ];
        $failed = array_keys(array_filter($checks, fn($v) => !$v));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) . ' ' . implode(',', array_slice($unreproducible, 0, 5)) : count($checks) . ' checks OK'];
    });

    // Test 22-25: 表現型の集計で、色キーの違うものを同じ名前で混ぜない（SF / DF バイオレット）
    $reg('Phenotype aggregation: SF and DF violet are separate rows; probability is conserved', function () {
        $r = (new GeneticsCalculator())->calculateOffspring(['f_parblue' => 'aqaq', 'f_violet' => 'Vv', 'm_parblue' => 'aqaq', 'm_violet' => 'Vv', 'no_filter' => 1]);
        $rows = [];
        foreach ($r['phenotype'] as $x) if ($x['sex'] === 'male') $rows[$x['name']['en']] = [$x['colorKey'], round($x['probability'], 6)];
        $checks = [
            'Violet Aqua (Vv) 25% with its colour key' => ($rows[AgapornisLoci::shownNames(AgapornisLoci::colours()['violet_aqua'])['en']] ?? null) === ['violet_aqua', 0.25],
            'DF Violet Aqua (VV) 12.5% as a separate row' => ($rows['DF Violet Aqua'][1] ?? 0) === 0.125,
            'phenotype total = genotype total = 1' => abs(array_sum(array_column($r['phenotype'], 'probability')) - 1) < 1e-9 && abs(array_sum(array_column($r['genotype'], 'probability')) - 1) < 1e-9,
        ];
        $failed = array_keys(array_filter($checks, fn($v) => !$v));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) . ' ' . json_encode($rows) : count($checks) . ' checks OK'];
    });

    // Test 22-26 (ISSUE-11): 遺伝子型の文法。W（ヘミ接合）は伴性座位だけ。成り立たない表記は計算に入らない
    $reg('Genotype grammar: W only on sex-linked loci; invalid notations never reach the calculator', function () {
        $c = new GeneticsCalculator();
        $bad = [];
        foreach (AgapornisLoci::LOCI as $locus => $cfg) {
            $alleles = array_map('strval', array_keys($cfg['alleles']));
            foreach ($alleles as $a) {
                $hemi = AgapornisLoci::splitGenotype($locus, $a . 'W');
                if (($hemi !== null) !== AgapornisLoci::isSexLinked($locus)) $bad[] = "$locus {$a}W";
            }
            // 1アレルだけ・3アレル・空・前後の空白・大文字小文字違い・別の座位のアレルは読めない
            $foreign = $locus === 'dark' ? 'aq' : 'D';
            foreach ([$alleles[1], $alleles[1] . $alleles[1] . $alleles[1], '', 'W', ' ' . $alleles[1] . $alleles[1], $alleles[1] . $alleles[1] . ' ', $foreign . $foreign,
                      $alleles[1] === strtoupper($alleles[1]) ? null : strtoupper($alleles[1] . $alleles[1])] as $g) {
                if ($g !== null && AgapornisLoci::splitGenotype($locus, $g) !== null) $bad[] = "$locus '$g'";
            }
            // 有効な組は、どの順でも同じアレルの組に読める（曖昧な分割が無い）
            foreach ($alleles as $a) foreach ($alleles as $b2) {
                $got = AgapornisLoci::splitGenotype($locus, $a . $b2);
                $exp = [$a, $b2];
                sort($got); sort($exp);
                if ($got !== $exp) $bad[] = "$locus $a$b2";
            }
            // 計算の入口: 父・母のどちらでも、常染色体の W 表記はエラー
            if (!AgapornisLoci::isSexLinked($locus)) {
                foreach (['f', 'm'] as $side) {
                    $r = $c->calculateOffspring([$side . '_' . $locus => $alleles[1] . 'W']);
                    if (($r['errors'][0]['code'] ?? '') !== 'invalid_genotype' || $r['phenotype']) $bad[] = "calc $side $locus";
                }
            }
        }
        $legacy = AgapornisLoci::canonicalGenotype('edged', 'eded') === 'EdEd' && AgapornisLoci::splitGenotype('edged', 'edW') === null;
        if (!$legacy) $bad[] = 'edged legacy notation';
        // 大文字・小文字の混ざった旧い表記（Eded・edEd）も eded と同じに読み、交配計算に通る
        $mixed = AgapornisLoci::canonicalGenotype('edged', 'Eded') === 'EdEd' && AgapornisLoci::canonicalGenotype('edged', 'edEd') === 'EdEd'
            && empty((new GeneticsCalculator())->calculateOffspring(['f_edged' => 'Eded', 'm_edged' => '+Ed', 'no_filter' => 1])['errors']);
        if (!$mixed) $bad[] = 'edged mixed-case notation (Eded, edEd)';
        return [!$bad, $bad ? 'NG: ' . implode(' / ', array_slice($bad, 0, 8)) : '14 loci: hemizygous / malformed / ambiguous notations OK'];
    });

    // Test 22-27 (ISSUE-06・10): 色の署名・色名が1対1。見た目の全組み合わせ（オスの 221,184 通り。ino 座位は 野生型・パリッド・INO・パリッドイノ の4通り、ペールヘッドは なし・SF・DF の3通り）で確かめる
    $reg('Signature and colour name agree on every phenotype form (221,184 forms)', function () {
        $data = AgapornisLoci::genotypeData();
        $loci = array_keys(AgapornisLoci::LOCI);
        $forms = [];
        foreach ($loci as $l) {
            $seen = [];
            foreach (AgapornisLoci::canonicalGenotypes($l)['male'] as $g) {
                $f = $data['loci'][$l]['genotypes'][$g]['phenoForm'] ?? '-';
                $seen[$f] ??= $f === '-' ? AgapornisLoci::wildGenotype($l) : $g;
            }
            $forms[$l] = array_values($seen);
        }
        $ref = inner('AgapornisLoci', 'colorSignature');
        // 署名 → 番号、名前 → 署名の番号（1つの名前に2つ目の署名が来たら衝突として数える。入れ子の配列を持たず、メモリを抑える）
        $bySig = []; $byName = []; $n = 0; $keyMismatch = 0; $nameClash = 0;
        $defName = array_map(fn($d) => $d['en'], AgapornisLoci::colours()); $isDefName = array_flip($defName);
        $walk = function (int $i, array $g) use (&$walk, $loci, $forms, $ref, $data, &$bySig, &$byName, &$n, &$keyMismatch, &$nameClash, $defName, $isDefName) {
            if ($i === count($loci)) {
                $n++;
                $sig = $ref($g, $data['loci']);
                $key = AgapornisLoci::findColorKey($g);
                $name = $key !== null ? $defName[$key] : inner('AgapornisLoci', 'generateColorName')($g)['en'];
                if ($key === null && isset($isDefName[$name])) $keyMismatch++;   // 定義色と同じ名前なのに、定義色ではない
                // 鍵は文字列そのものではなく 8 バイトのハッシュ（22万通りを 128MB の上限内で数えるため）
                $h = fn(string $x) => substr(md5($x, true), 0, 8);
                $id = $bySig[$h($sig)] ??= count($bySig);
                if (($byName[$h($name)] ??= $id) !== $id) $nameClash++;
                return;
            }
            foreach ($forms[$loci[$i]] as $v) { $g[$loci[$i]] = $v; $walk($i + 1, $g); }
        };
        $walk(0, []);
        $checks = [
            'forms enumerated = 221,184' => $n === 221184,
            // INO が出ている形 55,296 のうち、隠される7座位の見た目の組み合わせ 3 × 2^6 = 192 通りが1つにまとまる: 221,184 − 55,296 + 55,296 / 192 = 166,176
            'signatures = 166,176 (INO hides dark, dominant / recessive pied, dilute, both fallows, edged)' => count($bySig) === 166176,
            'one colour name per signature' => count($byName) === count($bySig) && $nameClash === 0,
            'no undefined combination carries the name of a defined colour' => $keyMismatch === 0,
        ];
        $failed = array_keys(array_filter($checks, fn($v) => !$v));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) . " (forms $n, signatures " . count($bySig) . ', names ' . count($byName) . ", name clashes $keyMismatch)"
            : "$n forms, " . count($bySig) . ' signatures = names'];
    });

    // Test 22-28 (ISSUE-08・12): 記録に無い情報を野生型の「確定」にしない（整合性チェック・登録データ・交配計算）
    $reg('Missing information is not confirmed wild type: consistency check, registered records, calculator', function () {
        $c = new GeneticsCalculator();
        $b = fn(string $sex, string $colour, array $geno = []) => ['sex' => $sex, 'phenotype' => ['baseColor' => $colour], 'genotype' => $geno]; $sure = ['parblue' => '++', AgapornisLoci::RECORD_UNKNOWN_LOCI => []];
        $chk = fn($s, $d, $ch) => (new FamilyEstimatorV3())->checkOffspringConsistency($s, $d, $ch);
        $wildAll = fn(string $sex) => array_map(fn($l) => AgapornisLoci::wildGenotype($l, $sex), array_combine(array_keys(AgapornisLoci::LOCI), array_keys(AgapornisLoci::LOCI)));
        $fam = fn(array $map, string $pos, string $locus) => array_column(array_values(array_filter((new FamilyEstimatorV3())->estimate($map, $pos)['loci'], fn($l) => $l['locusKey'] === $locus))[0]['candidates'], 'exactPercent', 'genotype');
        $dbSire = $fam(['sire' => $b('male', 'green', $wildAll('male')), 'dam' => $b('female', 'aqua'), 'offspring' => [$b('male', 'aqua')]], 'sire', 'parblue');
        $manualSire = (new FamilyEstimatorV3())->estimate(['sire' => $b('male', 'green', $sure), 'dam' => $b('female', 'aqua'), 'offspring' => [$b('male', 'aqua')]], 'sire');
        $ask = fn(array $genotype, array $more) => $c->calculateOffspring(['f_mode' => 'fromdb', 'f_db_genotype' => json_encode($genotype), 'm_mode' => 'genotype'] + $more);
        $every = $wildAll('male') + ['unknown_loci' => array_keys(AgapornisLoci::LOCI)]; $fromdb = $ask($wildAll('male'), ['f_db_baseColor' => 'green']);
        $checks = [
            'green x green -> aqua chick is possible (parents may be split)' => $chk($b('male', 'green'), $b('female', 'green'), $b('male', 'aqua'))['consistent'] === true,
            'green x green -> lutino hen is possible' => $chk($b('male', 'green'), $b('female', 'green'), $b('female', 'lutino'))['consistent'] === true,
            'green x green -> lutino cock is impossible (dam is not ino)' => $chk($b('male', 'green'), $b('female', 'green'), $b('male', 'lutino'))['loci'] === ['ino'],
            'aqua x aqua -> green chick is impossible' => $chk($b('male', 'aqua'), $b('female', 'aqua'), $b('male', 'green'))['loci'] === ['parblue'],
            'entered ++ sire x aqua -> aqua chick is impossible' => $chk($b('male', 'green', $sure), $b('female', 'aqua'), $b('male', 'aqua'))['consistent'] === false,
            'registered record: stored wild type is not a confirmed genotype (sire of an aqua chick is +aq)' => $dbSire === ['+aq' => 100.0],
            'manual entry of ++ is a confirmed genotype (the same family is a contradiction)' => $manualSire['confidence']['inconsistentLoci'] === ['parblue'],
            'calculator: a wild type in a record without the list of unknown loci is not a confirmed wild type (the same answer as a record that lists every locus)' =>
                in_array('record_unknown_loci', array_column($fromdb['assumptions'] ?? [], 'code'), true) && $fromdb === $ask($every, ['f_db_baseColor' => 'green'])
                && isset($ask($wildAll('male'), [])['errors']) && $ask($wildAll('male'), []) === $ask($every, []),
        ];
        $failed = array_keys(array_filter($checks, fn($v) => !$v));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) . ' ' . json_encode($dbSire) : count($checks) . ' checks OK'];
    });

    // Test 22-29 (AUDIT-A): 遺伝子型 → 色 → 逆推定の往復。逆推定は元の遺伝子型を否定しない（確定と言うなら一致、候補を出すなら含む）
    $reg('Round trip: genotype -> colour -> estimate never contradicts the genotype (' . count(AgapornisLoci::colours()) . ' colours x 2 sexes x 12 genotypes)', function () {
        mt_srand(20261204);
        $data = AgapornisLoci::genotypeData();
        $est = new GenotypeEstimator();
        $bad = []; $n = 0; $certain = 0; $open = 0;
        foreach (AgapornisLoci::colours() as $colour => $def) {
            foreach (['male', 'female'] as $sex) {
                $base = $data['byColor'][$colour][$sex];
                $inoColour = inner('AgapornisLoci', 'inoShown')($base);
                for ($k = 0; $k < 12; $k++) {
                    // 色の定義と同じ見た目の遺伝子型を無作為に作る（隠れたスプリット、優性の1因子／2因子、INO の下のダーク）
                    $g = [];
                    foreach (array_keys(AgapornisLoci::LOCI) as $l) {
                        $want = isset($base[$l]) ? ($data['loci'][$l]['genotypes'][$base[$l]]['phenoForm'] ?? null) : null;
                        $pool = array_values(array_filter(AgapornisLoci::canonicalGenotypes($l)[$sex],
                            fn($x) => ($inoColour && $l === 'dark') || ($data['loci'][$l]['genotypes'][$x]['phenoForm'] ?? null) === $want));
                        $g[$l] = $pool[mt_rand(0, count($pool) - 1)];
                    }
                    $n++;
                    if (AgapornisLoci::findColorKey($g) !== $colour) { $bad[] = "$colour $sex: key " . json_encode(AgapornisLoci::findColorKey($g)); continue; }
                    $r = $est->estimate($sex, $colour, $inoColour ? 'none' : ($data['darknessByDark'][$g['dark']] ?? 'none'), false);
                    foreach ($r['loci'] ?? [] as $row) {
                        $l = $row['locusKey'];
                        if ($row['isConfirmed']) {
                            $certain++;
                            if (AgapornisLoci::canonicalGenotype($l, $row['genotype']) !== $g[$l]) $bad[] = "$colour $sex $l: says {$row['genotype']} for sure, true {$g[$l]}";
                        } elseif ($row['standing'] !== 'unknown') {
                            if (!in_array($g[$l], array_map(fn($a) => AgapornisLoci::canonicalGenotype($l, $a), $row['alternatives']), true)) $bad[] = "$colour $sex $l: {$g[$l]} not among " . json_encode($row['alternatives']);
                        } else {
                            $open++;
                        }
                    }
                }
            }
        }
        // バイオレット: パーブルー系で名前に出ていないとき・「ただのグリーン」の見た目のときは vv と言える。
        // グリーン系のほかの色（オリーブなど）では言い切らない（2つの推定が同じ扱い）
        $vio = fn(string $colour) => array_values(array_filter($est->estimate('male', $colour, 'none', false)['loci'], fn($x) => $x['locusKey'] === 'violet'))[0]['standing'];
        $famVio = function (string $colour) {
            $r = (new FamilyEstimatorV3())->estimate(['sire' => ['sex' => 'male', 'phenotype' => ['baseColor' => $colour]]], 'sire');
            return array_column(array_values(array_filter($r['loci'], fn($x) => $x['locusKey'] === 'violet'))[0]['candidates'], 'exactPercent', 'genotype');
        };
        if ($vio('aqua') !== 'sure' || $vio('green') !== 'sure' || $vio('olive') !== 'unknown') $bad[] = 'violet confidence: aqua ' . $vio('aqua') . ', green ' . $vio('green') . ', olive ' . $vio('olive');
        if ($famVio('aqua') !== ['vv' => 100.0] || $famVio('green') !== ['vv' => 100.0] || count($famVio('olive')) !== 3) $bad[] = 'family violet: ' . json_encode([$famVio('aqua'), $famVio('green'), $famVio('olive')]);
        return [!$bad, $bad ? 'NG (' . count($bad) . '): ' . implode(' / ', array_slice($bad, 0, 5)) : "$n genotypes; $certain locus claims all true, $open loci left open"];
    });

    // Test 22-30 (ISSUE-13): 既定の計算（画面と同じ経路）が確率を黙って捨てない
    $reg('Default calculation never drops probability silently (listed + omitted = 1)', function () {
        $c = new GeneticsCalculator();
        $het = function (int $k) {
            $in = ['f_ino' => '+ino', 'f_cinnamon' => '+cin', 'f_opaline' => '+op', 'f_dark' => 'Dd', 'f_parblue' => '+aq', 'm_dark' => 'Dd', 'm_parblue' => '+tq'];
            foreach (array_slice(AgapornisLoci::independentLoci(), 0, $k) as $l) {
                $a = array_map('strval', array_keys(AgapornisLoci::LOCI[$l]['alleles']));
                foreach (['f', 'm'] as $side) $in[$side . '_' . $l] = $a[0] . $a[1];
            }
            return $in;
        };
        $sum = fn(array $r) => array_sum(array_column($r['phenotype'], 'probability'));
        $mid = $c->calculateOffspring($het(3));
        $midFull = $c->calculateOffspring($het(3) + ['no_filter' => 1]);
        $big = $c->calculateOffspring($het(9) + ['offspring_records' => 1]);
        $checks = [
            '3 unlinked loci heterozygous in both parents (6,480 combinations): everything is listed, sum = 1' => abs($sum($mid) - 1) < 1e-9 && !isset($mid['omitted']) && count($mid['genotype']) === count($midFull['genotype']),
            'rows below 0.01% are kept' => min(array_column($mid['genotype'], 'probability')) < 0.0001,
            'the colours of 9 unlinked loci: listed + omitted = 1' => abs($sum($big) + ($big['omitted']['phenotypeProbability'] ?? 0.0) - 1) < 1e-9,
        ];
        $failed = array_keys(array_filter($checks, fn($v) => !$v));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) . ' mid=' . $sum($mid) . ' big=' . $sum($big) : count($checks) . ' checks OK (mid ' . count($mid['genotype']) . ' rows; big lists ' . round($sum($big) * 100, 2) . '%)'];
    });

    // Test 22-31: dark–blue の組換え率は 14%。出典（Lovebirds Compendium pp.294–295 "Blue"）の計算例の表を再現する。
    // 出典の blue は、このシミュレータではパーブルー座位（ここではアクアで代表）。type 1 = ダーク因子がグリーン側の染色体、type 2 = ブルー側の染色体
    $reg('Recombination: dark-blue 14% reproduces the tables of the source (pp.294-295)', function () {
        $c = new GeneticsCalculator();
        $hap = fn(string $d, string $pb) => ['dark' => $d, 'parblue' => $pb];
        $type1 = ['chr1' => $hap('D', '+'), 'chr2' => $hap('d', 'aq')];   // D green/blue type 1
        $type2 = ['chr1' => $hap('D', 'aq'), 'chr2' => $hap('d', '+')];   // D green/blue type 2
        $blue = ['chr1' => $hap('d', 'aq'), 'chr2' => $hap('d', 'aq')];
        $greenBlue = ['chr1' => $hap('d', '+'), 'chr2' => $hap('d', 'aq')];
        $run = function (array $f, array $m) use ($c) {
            $out = [];
            foreach ($c->calculateOffspring(['f_autosomal_1' => $f, 'm_autosomal_1' => $m, 'no_filter' => 1])['genotype'] as $row) {
                $k = $row['genotype']['autosomal_1'];
                $out[$k] = round(($out[$k] ?? 0) + $row['probability'] * 100, 4);
            }
            ksort($out);
            return $out;
        };
        $expect = function (array $t) { ksort($t); return $t; };
        $checks = [
            // 7% green/blue、43% D green/blue type 1、43% blue、7% D blue
            'type 1 x blue: 7 / 43 / 43 / 7' => $run($type1, $blue) == $expect(['d|+/d|aq' => 7.0, 'D|+/d|aq' => 43.0, 'd|aq/d|aq' => 43.0, 'D|aq/d|aq' => 7.0]),
            // 7% blue、43% D blue、43% green/blue、7% D green/blue type 1
            'type 2 x blue: 7 / 43 / 43 / 7' => $run($type2, $blue) == $expect(['d|aq/d|aq' => 7.0, 'D|aq/d|aq' => 43.0, 'd|+/d|aq' => 43.0, 'D|+/d|aq' => 7.0]),
            // 3.5% green、3.5% D blue、21.5% D green/blue type 1、21.5% D green、25% green/blue、3.5% D green/blue type 2、21.5% blue
            'type 1 x green/blue' => $run($type1, $greenBlue) == $expect(['d|+/d|+' => 3.5, 'D|aq/d|aq' => 3.5, 'D|+/d|aq' => 21.5, 'D|+/d|+' => 21.5, 'd|+/d|aq' => 25.0, 'D|aq/d|+' => 3.5, 'd|aq/d|aq' => 21.5]),
            // 0.5% green、6% green/blue、18.5% blue、6% D green、37% type 1、1% type 2、6% D blue、18.5% DD green、6% DD green/blue、0.5% DD blue（出典は丸めた値）
            'type 1 x type 1' => $run($type1, $type1) == $expect(['d|+/d|+' => 0.49, 'd|+/d|aq' => 6.02, 'd|aq/d|aq' => 18.49, 'D|+/d|+' => 6.02, 'D|+/d|aq' => 36.98,
                'D|aq/d|+' => 0.98, 'D|aq/d|aq' => 6.02, 'D|+/D|+' => 18.49, 'D|+/D|aq' => 6.02, 'D|aq/D|aq' => 0.49]),
            // 18.49% green、6.02% green/blue、6.02% D green、0.98% type 1、36.98% type 2、0.49% DD green、6.02% DD green/blue、0.49% blue、6.02% D blue、18.49% DD blue
            'type 2 x type 2' => $run($type2, $type2) == $expect(['d|+/d|+' => 18.49, 'd|+/d|aq' => 6.02, 'D|+/d|+' => 6.02, 'D|+/d|aq' => 0.98, 'D|aq/d|+' => 36.98,
                'D|+/D|+' => 0.49, 'D|+/D|aq' => 6.02, 'd|aq/d|aq' => 0.49, 'D|aq/d|aq' => 6.02, 'D|aq/D|aq' => 18.49]),
        ];
        $failed = array_keys(array_filter($checks, fn($v) => !$v));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) . ' ' . json_encode($run($type1, $blue)) : '5 tables of the source reproduced'];
    });

    // Test 22-32: グリーン系で「ダーク1因子」に見える個体は、バイオレット1因子のグリーンと紛れる（Lovebirds Compendium pp.554–555）。
    // 逆推定はダークを Dd と決めつけない。濃さ欄で明示したとき、パーブルー系、ダーク2因子は、これまでどおり
    $reg('Dark vs violet in the green series: a D-green look is Dd or dd (with violet); not concluded unless entered', function () {
        $est = new GenotypeEstimator();
        $dark = fn(string $colour, string $darkness = 'none') => array_values(array_filter($est->estimate('male', $colour, $darkness, false)['loci'], fn($l) => $l['locusKey'] === 'dark'))[0];
        $b = fn(string $sex, string $colour, string $darkness = '') => ['sex' => $sex, 'phenotype' => ['baseColor' => $colour, 'darkness' => $darkness]];
        $fam = function (array $map, string $pos, string $locus) {
            $r = (new FamilyEstimatorV3())->estimate($map, $pos);
            $l = array_values(array_filter($r['loci'], fn($x) => $x['locusKey'] === $locus))[0];
            return [array_column($l['candidates'], 'exactPercent', 'genotype'), !empty($l['inconsistent'])];
        };
        $cross = fn(string $colour, string $darkness = '') => (new GeneticsCalculator())->calculateOffspring(
            ['f_mode' => 'phenotype', 'f_baseColor' => $colour, 'f_darkness' => $darkness, 'm_mode' => 'phenotype', 'm_baseColor' => 'aqua', 'no_filter' => 1]);
        $calc = fn(string $colour, string $darkness = '') => array_column($cross($colour, $darkness)['assumptions'] ?? [], 'code');
        // 子のうち、ダーク・バイオレットが野生型でない割合（父の読み方ごとの子の割合を、重みつきで合わせた結果）
        $shares = function (array $r) {
            $calc = new GeneticsCalculator(); $loci = AgapornisLoci::genotypeData()['loci']; $p = ['dark' => 0.0, 'violet' => 0.0];
            foreach ($r['genotype'] as $row) {
                $g = $calc->convertToGenotypeArrayV7($row['genotype']);
                foreach ($p as $l => $_) if (empty($loci[$l]['genotypes'][$g[$l]]['wild'])) $p[$l] += $row['probability'];
            }
            return $p;
        };
        $near = fn(array $a, array $b) => max(array_map(fn($l) => abs($a[$l] - $b[$l]), array_keys($b))) < 1e-12;
        $n = 0; $wrong = [];
        foreach (AgapornisLoci::colours() as $key => $def) {
            $g = $def['genotype'];
            // ダーク1因子のグリーン（バイオレットなし・1因子）。バイオレット1因子のダークグリーンは DF バイオレットグリーンと紛れる（p.555）
            $expected = ($g['parblue'] ?? '++') === '++' && ($g['dark'] ?? '') === 'Dd' && in_array($g['violet'] ?? 'vv', ['vv', 'Vv'], true) && ($g['ino'] ?? '') !== 'inoino';
            if ((inner('AgapornisLoci', 'lookalikeKey')(['baseColor' => $key]) !== null) !== $expected) $wrong[] = $key;
            $n += $expected ? 1 : 0;
        }
        // 全羽色 × 濃さ欄: バイオレットを言い切るか（C7 の文のとおりか）を、色の定義の遺伝子型から数え直す
        $said = [];
        foreach (AgapornisLoci::colours() as $key => $def) foreach ([AgapornisLoci::UNSAID => null, 'none' => 'dd', 'sf' => 'Dd', 'df' => 'DD'] as $word => $told) {
            $g = $def['genotype'] + ['parblue' => '++', 'dark' => 'dd', 'violet' => 'vv', 'ino' => '++'];
            if ($told === 'dd') $told = null;   // 「なし」は、書いていないのと同じに読む
            $green = in_array($g['parblue'], ['++', '+aq', '+tq'], true); $like = $green && $g['ino'] !== 'inoino' && $g['dark'] === 'Dd' && $g['violet'] !== 'VV';
            if ($like) $want = $told === 'Dd' || ($told !== null && $g['violet'] !== 'vv') ? 'sure' : ($told === null ? 'narrowed' : 'unknown');
            else $want = $g['violet'] !== 'vv' || (!$green && $g['ino'] !== 'inoino') || ($green && $g['ino'] !== 'inoino' && $g['dark'] === 'dd' && $told === null) ? 'sure' : 'unknown';
            $v = array_column($est->estimate('male', (string)$key, (string)$word, false)['loci'], null, 'locusKey')['violet'];
            if ($v['standing'] !== $want) $said[] = "$key/$word: {$v['standing']}（{$want}）";
        }
        $checks = [
            'every colour x darkness entry: violet is settled exactly where C7 says (' . implode(', ', array_slice($said, 0, 6)) . ')' => !$said,
            'the rule covers exactly the green-series Dd colours without violet or with single violet' => !$wrong && $n > 0,
            'dark green: Dd or dd, narrowed' => $dark('darkgreen')['standing'] === 'narrowed' && $dark('darkgreen')['alternatives'] === ['Dd', 'dd'],
            'dark green with the darkness field set: Dd for certain' => $dark('darkgreen', 'sf')['standing'] === 'sure',
            'olive and aqua dark stay certain' => $dark('olive')['standing'] === 'sure' && $dark('aqua_dark')['standing'] === 'sure',
            // 「ただのグリーン」の両親はダークもバイオレットも持たない（dd・vv）ので、ダークグリーンに見える子は出ない（矛盾）。
            // （以前は親のグリーンのバイオレットを読まず、子を「dd でバイオレットを持つ」として通していた）
            'family: green x green -> a dark-green-looking chick is a contradiction (plain green parents carry neither dark nor violet)' => $fam(['sire' => $b('male', 'green'), 'dam' => $b('female', 'green'), 'offspring' => [$b('male', 'darkgreen')]], 'offspring_0', 'dark')[1] === true,
            'family: lutino x green -> a dark-green-looking chick is possible (the lutino may carry dark or violet)' => $fam(['sire' => $b('male', 'lutino'), 'dam' => $b('female', 'green'), 'offspring' => [$b('male', 'darkgreen')]], 'offspring_0', 'dark')[1] === false,
            'family: the same chick entered as single dark factor is a contradiction' => $fam(['sire' => $b('male', 'green'), 'dam' => $b('female', 'green'), 'offspring' => [$b('male', 'darkgreen', 'sf')]], 'offspring_0', 'dark')[1] === true,
            'family: olive x green -> dark green chick is Dd' => $fam(['sire' => $b('male', 'olive'), 'dam' => $b('female', 'green'), 'offspring' => [$b('male', 'darkgreen')]], 'offspring_0', 'dark')[0] === ['Dd' => 100.0],
            'calculator: colour input "dark green" reports the assumption' => in_array('dark_or_violet', $calc('darkgreen'), true),
            'calculator: not reported when the darkness is entered, or for olive' => !in_array('dark_or_violet', $calc('darkgreen', 'sf'), true) && !in_array('dark_or_violet', $calc('olive'), true),
            // ダークグリーン × アクア: 「Dd・vv」なら子の 1/2 がダーク、「dd・Vv」なら 1/2 がバイオレット。始祖ではどちらも 1/8 なので、同じ重みで平均して 1/4 ずつ
            'calculator: dark green x aqua averages both readings (1/4 dark, 1/4 violet)' => $near($shares($cross('darkgreen')), ['dark' => 0.25, 'violet' => 0.25]),
            'calculator: with the darkness entered, single dark only (1/2 dark, no violet)' => $near($shares($cross('darkgreen', 'sf')), ['dark' => 0.5, 'violet' => 0.0]),
            'calculator: violet green (green series, single violet) is a colour: 1/2 violet, no dark' => $near($shares($cross('violet_green')), ['dark' => 0.0, 'violet' => 0.5]),
            'calculator: DF violet green: every chick carries violet' => $near($shares($cross('df_violet_green')), ['dark' => 0.0, 'violet' => 1.0]),
            // バイオレット1因子のダークグリーン × アクア: 「Dd・Vv」なら 1/2 ダーク・1/2 バイオレット、「dd・VV」なら全部バイオレット。始祖では 1/4 と 1/16 なので 4 : 1 で平均して 2/5・3/5
            'calculator: violet dark green x aqua averages Dd Vv and dd VV 4 : 1 (2/5 dark, 3/5 violet)' => $near($shares($cross('violet_darkgreen')), ['dark' => 0.4, 'violet' => 0.6])
                && in_array('dark_or_violet', $calc('violet_darkgreen'), true),
            'estimator: violet dark green: dark Dd/dd and violet Vv/VV, narrowed' => ($v = array_values(array_filter($est->estimate('male', 'violet_darkgreen', 'none', false)['loci'],
                fn($l) => $l['locusKey'] === 'violet'))[0]) && $v['standing'] === 'narrowed' && $v['alternatives'] === ['Vv', 'VV'] && $dark('violet_darkgreen')['alternatives'] === ['Dd', 'dd'],
        ];
        $failed = array_keys(array_filter($checks, fn($v) => !$v));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) . ' ' . implode(',', array_slice($wrong, 0, 5)) : count($checks) . " checks OK ($n colours)"];
    });

    // Test 22-43: 事前分布への依存の印（priorSensitive）は、一番の候補が入れ替わるか、その確率が 10 ポイントより大きく動くときだけ（README の取り決め）
    $reg('Prior sensitivity: flagged only when the top genotype changes or moves by more than 10 points', function () {
        $b = fn(string $s, string $c) => ['sex' => $s, 'phenotype' => ['baseColor' => $c]];
        $flag = function (array $map, string $target, string $locus) {
            foreach ((new FamilyEstimatorV3())->estimate($map, $target)['loci'] as $l) if ($l['locusKey'] === $locus) return $l['priorSensitive'];
            return null;
        };
        $checks = [
            // 6 羽ともグリーンの息子: 父は ++ が 94.1%（等頻度）で、まれな事前分布でも ++ が一番。動きは約 5.5 ポイント → 印なし
            'green cock x aqua hen, 6 green sons: sire parblue not flagged' => $flag(['sire' => $b('male', 'green'), 'dam' => $b('female', 'aqua'),
                'offspring' => array_fill(0, 6, $b('male', 'green'))], 'sire', 'parblue') === false,
            // 家系図の無いグリーンのオス: 等頻度では +aq・+tq が多く、まれな事前分布では ++ が一番 → 印あり
            'lone green cock: parblue flagged (the top genotype changes with the prior)' => $flag(['sire' => $b('male', 'green')], 'sire', 'parblue') === true,
            'aqua cock: parblue is aqaq either way, not flagged' => $flag(['sire' => $b('male', 'aqua')], 'sire', 'parblue') === false,
        ];
        $failed = array_keys(array_filter($checks, fn($v) => !$v));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) : count($checks) . ' checks OK'];
    });

    // Test 22-42: INO の個体で見えるもの・見えないもの（Lovebirds Compendium pp.388–391・428・441・620。docs/evidence.md 2d 節）。
    // 推定と家系推定は、INO に隠される座位だけを「見た目から決められない」とし、オパーリン・シナモン・ペールヘッドなどは読む
    $reg('INO birds: opaline, cinnamon, pale headed still show; pied, dilute, fallow, edged and dark do not', function () {
        $est = new GenotypeEstimator();
        $conf = function (string $sex, string $colour) use ($est) {
            $out = [];
            foreach ($est->estimate($sex, $colour, 'none', false)['loci'] as $l) $out[$l['locusKey']] = [$l['genotype'], $l['standing']];
            return $out;
        };
        $hen = $conf('female', 'lutino'); $cock = $conf('male', 'lutino'); $opHen = $conf('female', 'opaline_lutino');
        $fam = function (string $colour, string $locus) {
            $r = (new FamilyEstimatorV3())->estimate(['dam' => ['sex' => 'female', 'phenotype' => ['baseColor' => $colour]]], 'dam');
            $l = array_values(array_filter($r['loci'], fn($x) => $x['locusKey'] === $locus))[0];
            return array_column($l['candidates'], 'exactPercent', 'genotype');
        };
        $checks = [
            'estimator: lutino hen is not opaline (sure) and, as far as the look goes, not cinnamon (faint)' => $hen['opaline'] === ['+W', 'sure'] && $hen['cinnamon'] === ['+W', 'faint'],
            'estimator: opaline lutino hen is opaline (sure)' => $opHen['opaline'] === ['opW', 'sure'],
            'estimator: lutino is not pale headed (100; pale headed shows on INO, p.391)' => $hen['pale_headed'] === ['++', 'sure'] && $cock['pale_headed'] === ['++', 'sure'],
            'estimator: lutino cock may still be split for opaline (0)' => $cock['opaline'][1] === 'unknown',
            'estimator: hidden by INO -> cannot tell (0): dominant pied, recessive pied, dilute, both fallows, edged, dark' =>
                array_unique(array_map(fn($l) => $hen[$l][1], ['pied_dom', 'pied_rec', 'dilute', 'fallow_pale', 'fallow_bronze', 'edged', 'dark'])) === ['unknown'],
            'family: a lutino hen is observed as not opaline' => $fam('lutino', 'opaline') === ['+W' => 100.0],
            'family: a lutino hen gives no observation on dominant pied (prior kept)' => count($fam('lutino', 'pied_dom')) > 1,
            // INO の個体でバイオレットが見えるかは未確認: クリーミノ（ブルー系の INO）でも「バイオレットなし」と言い切らない。アクアでは言い切る
            'estimator: creamino is not concluded vv (violet on INO unverified); aqua is vv (sure)' => $conf('female', 'creamino')['violet'] === ['vv', 'unknown'] && $conf('female', 'aqua')['violet'] === ['vv', 'sure'],
            'family: a creamino hen gives no observation on violet; an aqua hen is vv' => count($fam('creamino', 'violet')) > 1 && $fam('aqua', 'violet') === ['vv' => 100.0],
            // p.391: SF / DF pale headed SL ino green は別の見た目。INO の4つの基本色それぞれに SF と DF の色名がある
            'colours: SF and DF pale headed for lutino, creamino, creamino seagreen, pure white' => (function () {
                $w = []; foreach (array_keys(AgapornisLoci::LOCI) as $l) $w[$l] = AgapornisLoci::wildGenotype($l, 'male');
                $keys = [];
                foreach (['++', 'aqaq', 'tqaq', 'tqtq'] as $pb) foreach (['+ph', 'phph'] as $ph) {
                    $keys[] = AgapornisLoci::findColorKey(array_merge($w, ['parblue' => $pb, 'pale_headed' => $ph, 'ino' => 'inoino']));
                }
                return !in_array(null, $keys, true) && count(array_unique($keys)) === 8 && $keys[1] === 'paleheaded_lutino' && $keys[0] === 'sf_paleheaded_lutino';
            })(),
            'estimator: SF pale headed lutino is +ph for certain' => $conf('female', 'sf_paleheaded_lutino')['pale_headed'] === ['+ph', 'sure'],
        ];
        $failed = array_keys(array_filter($checks, fn($v) => !$v));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) . ' ' . json_encode([$hen['opaline'], $hen['pale_headed'], $fam('lutino', 'opaline')]) : count($checks) . ' checks OK'];
    });

    // Test 22-33: ユーメラニン変異どうしの組み合わせの色は、見た目から遺伝子型を決めない（Lovebirds Compendium p.266。乗換えの cinnamon-ino は例外、p.267）
    $reg('Eumelanin combinations: not read back from the look; cinnamon-ino is the recognisable exception', function () {
        $est = new GenotypeEstimator();
        $conf = function (string $colour) use ($est) {
            $r = $est->estimate('male', $colour, 'none', false);
            return [array_column($r['loci'], 'standing', 'locusKey'), $r['mixed']];
        };
        [$pc, $pcLoci] = $conf('pied_dom_cinnamon_green');
        [$ci, $ciLoci] = $conf('cinnamon_ino_green');
        [$cg, $cgLoci] = $conf('cinnamon_green');
        $b = fn(string $sex, string $colour) => ['sex' => $sex, 'phenotype' => ['baseColor' => $colour]];
        $fam = (new FamilyEstimatorV3())->estimate(['sire' => $b('male', 'pied_dom_cinnamon_green')], 'sire');
        $famCin = array_column(array_values(array_filter($fam['loci'], fn($l) => $l['locusKey'] === 'cinnamon'))[0]['candidates'], 'exactPercent', 'genotype');
        $asm = fn(string $colour) => array_column((new GeneticsCalculator())->calculateOffspring(['f_mode' => 'phenotype', 'f_baseColor' => $colour, 'm_mode' => 'phenotype', 'm_baseColor' => 'green'])['assumptions'] ?? [], 'code');
        $defined = 0; $flagged = 0;
        foreach (AgapornisLoci::colours() as $def) {
            $n = count(array_intersect(array_keys($def['genotype']), (new ReflectionClass('AgapornisLoci'))->getConstant('EUMELANIN_LOCI')));
            if ($n >= 2) { $defined++; if (AgapornisLoci::eumelaninCombination($def['genotype'])) $flagged++; }
        }
        $checks = [
            'dominant pied cinnamon: both loci left open' => $pc['pied_dom'] === 'unknown' && $pc['cinnamon'] === 'unknown' && $pcLoci === ['cinnamon', 'pied_dom'],
            'cinnamon-ino (crossing-over) stays determined' => $ci['cinnamon'] === 'faint' && $ci['ino'] === 'sure' && $ciLoci === [],
            'a single eumelanin mutation stays determined' => $cg['cinnamon'] === 'sure' && $cgLoci === [],
            'family inference does not use the colour for those loci' => count($famCin) === 3,
            'calculator reports the assumption for the combination only' => in_array('eumelanin_combination', $asm('pied_dom_cinnamon_green'), true)
                && !in_array('eumelanin_combination', $asm('cinnamon_ino_green'), true) && !in_array('eumelanin_combination', $asm('cinnamon_green'), true),
            '40 defined colours have two eumelanin loci; 36 are flagged (4 cinnamon-ino are not)' => $defined === 40 && $flagged === 36,
            'the genotype is kept: a hidden mutation is still inherited' => (function () {
                $r = (new GeneticsCalculator())->calculateOffspring(['f_dilute' => 'dildil', 'f_ino' => 'inoino', 'm_dilute' => 'dildil', 'm_ino' => 'inoW', 'no_filter' => 1]);
                return count($r['genotype']) > 0 && count(array_filter($r['genotype'], fn($g) => $g['genotype']['dilute'] !== 'dil/dil')) === 0;
            })(),
        ];
        $failed = array_keys(array_filter($checks, fn($v) => !$v));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) . " defined=$defined flagged=$flagged " . json_encode($pcLoci) : count($checks) . ' checks OK'];
    });

    // Test 22-34: opaline と SL ino の二重スプリットのオスの表（Lovebirds Compendium pp.429–430）。期待値は組換え率 30% から独立に計算した値。
    // 出典 p.429 右段の表は、見出しが cis（green/opaline-SL ino）なのに数値が trans のもので、誤記（p.430 右段の同じ見出しの表が正しい）。
    $reg('Linkage phase: opaline / SL ino tables (cis and trans), computed independently of the source misprint on p.429', function () {
        $c = new GeneticsCalculator();
        $wild = ['cinnamon' => '+', 'ino' => '+', 'opaline' => '+'];
        $ino = ['cinnamon' => '+', 'ino' => 'ino', 'opaline' => '+'];
        $op = ['cinnamon' => '+', 'ino' => '+', 'opaline' => 'op'];
        $both = ['cinnamon' => '+', 'ino' => 'ino', 'opaline' => 'op'];
        $run = function (array $z1, array $z2, array $hen) use ($c) {
            $out = [];
            foreach ($c->calculateOffspring(['f_Z_linked' => ['Z1' => $z1, 'Z2' => $z2], 'm_Z_linked' => ['Z1' => $hen, 'Z2' => null], 'no_filter' => 1])['genotype'] as $row) {
                $out[$row['sex'] . ' ' . $row['genotype']['Z_linked']] = round($row['probability'] * 100, 4);
            }
            ksort($out);
            return $out;
        };
        $table = function (float $parental, float $recomb, string $henKey, array $classes) {
            // $classes: 父の配偶子（親型2つ・組換え型2つ）→ 子の鍵。雌雄それぞれ 1/2
            $out = [];
            foreach ($classes as [$key, $isParental]) $out[$key] = $isParental ? $parental : $recomb;
            ksort($out);
            return $out;
        };
        // 父の配偶子: 親型 (1 − 0.30) / 2 = 35% ずつ、組換え型 0.30 / 2 = 15% ずつ。子は雌雄半々なので 17.5% と 7.5%
        $trans = ['male +|+|+/+|ino|+' => 17.5, 'male +|+|+/+|+|op' => 17.5, 'male +|+|+/+|+|+' => 7.5, 'male +|+|+/+|ino|op' => 7.5,
                  'female +|ino|+/W' => 17.5, 'female +|+|op/W' => 17.5, 'female +|+|+/W' => 7.5, 'female +|ino|op/W' => 7.5];
        $cis = ['male +|+|+/+|ino|+' => 7.5, 'male +|+|+/+|+|op' => 7.5, 'male +|+|+/+|+|+' => 17.5, 'male +|+|+/+|ino|op' => 17.5,
                'female +|ino|+/W' => 7.5, 'female +|+|op/W' => 7.5, 'female +|+|+/W' => 17.5, 'female +|ino|op/W' => 17.5];
        ksort($trans); ksort($cis);
        // p.430 左段: trans のオス × opaline のメス（息子は母の opaline を受け取る）
        $transXop = ['male +|+|+/+|+|op' => 7.5, 'male +|+|op/+|ino|+' => 17.5, 'male +|+|op/+|+|op' => 17.5, 'male +|+|op/+|ino|op' => 7.5,
                     'female +|+|+/W' => 7.5, 'female +|ino|+/W' => 17.5, 'female +|+|op/W' => 17.5, 'female +|ino|op/W' => 7.5];
        ksort($transXop);
        $triple = (new GeneticsCalculator())->calculateOffspring(['f_ino' => '+ino', 'f_cinnamon' => '+cin', 'f_opaline' => '+op']);
        $double = (new GeneticsCalculator())->calculateOffspring(['f_ino' => '+ino', 'f_opaline' => '+op']);
        $olive = (new PathFinder())->findPath('olive', false);
        $pair = $olive['scenario']['phases'][0]['pairings'][0] ?? [];
        $checks = [
            'trans (green/opaline/SL ino x green): 17.5 parental, 7.5 recombinant' => $run($ino, $op, $wild) == $trans,
            'cis (green/opaline-SL ino x green): the reverse' => $run($both, $wild, $wild) == $cis,
            'cis and trans differ (the phase is not lost)' => $run($both, $wild, $wild) != $run($ino, $op, $wild),
            'trans x opaline hen (p.430)' => $run($ino, $op, $op) == $transXop,
            'three heterozygous Z loci: the double-crossover assumption is reported' => in_array('double_crossover', array_column($triple['assumptions'] ?? [], 'code'), true),
            'two heterozygous Z loci: not reported' => !in_array('double_crossover', array_column($double['assumptions'] ?? [], 'code'), true),
            'PathFinder olive: the pairing shown is single factor x single factor, not olive x olive' => ($pair['male_key'] ?? '') === 'darkgreen' && ($pair['female_key'] ?? '') === 'darkgreen' && count($olive['scenario']['phases']) === 1,
            'PathFinder olive: warns against DD x DD' => in_array('double_factor', array_column($olive['warnings'] ?? [], 'key'), true)
                && !in_array('double_factor', array_column((new PathFinder())->findPath('darkgreen', false)['warnings'] ?? [], 'key'), true),
        ];
        $failed = array_keys(array_filter($checks, fn($v) => !$v));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) . ' ' . json_encode($pair) : count($checks) . ' checks OK'];
    });

    // Test 22-35: ペールヘッドは不完全優性（Lovebirds Compendium pp.325–329）。1因子（SF）は見た目に出て、2因子（DF）とは別の色。
    // オレンジフェイスは出典どおり常染色体劣性のまま（p.319）
    $reg('Pale headed is incomplete dominant (SF / DF); orange face stays recessive', function () {
        $est = new GenotypeEstimator();
        $conf = function (string $colour) use ($est) { return array_column($est->estimate('male', $colour, 'none', false)['loci'], null, 'locusKey'); };
        $green = $conf('green'); $ph = $conf('paleheaded_green');
        $c = new GeneticsCalculator();
        $rows = [];
        foreach ($c->calculateOffspring(['f_pale_headed' => '+ph', 'no_filter' => 1])['phenotype'] as $r) $rows[$r['name']['en']] = ($rows[$r['name']['en']] ?? 0) + $r['probability'];
        $sfsf = [];
        foreach ($c->calculateOffspring(['f_pale_headed' => '+ph', 'm_pale_headed' => '+ph', 'no_filter' => 1])['phenotype'] as $r) $sfsf[$r['name']['en']] = ($sfsf[$r['name']['en']] ?? 0) + $r['probability'];
        $b = fn(string $sex, string $colour) => ['sex' => $sex, 'phenotype' => ['baseColor' => $colour]];
        $fam = (new FamilyEstimatorV3())->estimate(['sire' => $b('male', 'green'), 'dam' => $b('female', 'green'), 'offspring' => [$b('male', 'paleheaded_green')]], 'offspring_0');
        $plan = (new PathFinder())->findPath('paleheaded_green', false); $sfPlan = (new PathFinder())->findPath('sf_paleheaded_green', false)['scenario']['phases'][0]['pairings'][0];
        $checks = [
            'locus type' => AgapornisLoci::LOCI['pale_headed']['type'] === 'AID' && AgapornisLoci::LOCI['orangeface']['type'] === 'AR',
            'single factor is expressed and is its own form' => AgapornisLoci::genotypeData()['loci']['pale_headed']['genotypes']['+ph']['expressed'] === true
                && AgapornisLoci::findColorKey(['pale_headed' => '+ph']) === 'sf_paleheaded_green' && AgapornisLoci::findColorKey(['pale_headed' => 'phph']) === 'paleheaded_green',
            'names: SF Pale Headed Green / DF Pale Headed Green' => inner('AgapornisLoci', 'generateColorName')(['pale_headed' => '+ph'])['en'] === 'SF Pale Headed Green'
                && inner('AgapornisLoci', 'generateColorName')(['pale_headed' => 'phph'])['en'] === 'DF Pale Headed Green',
            // 出典 p.327: SF pale headed green × green → 50% green、50% SF pale headed green
            'SF x green: 50% green, 50% SF pale headed green' => abs(($rows['Green'] ?? 0) - 0.5) < 1e-9 && abs(($rows['SF Pale Headed Green'] ?? 0) - 0.5) < 1e-9,
            'SF x SF: 25% green, 50% SF, 25% DF' => abs(($sfsf['Green'] ?? 0) - 0.25) < 1e-9 && abs(($sfsf['SF Pale Headed Green'] ?? 0) - 0.5) < 1e-9 && abs(($sfsf['DF Pale Headed Green'] ?? 0) - 0.25) < 1e-9,
            'a green bird is not a hidden carrier of pale headed (sure), but may carry orange face (unknown)' => $green['pale_headed']['standing'] === 'sure' && $green['orangeface']['standing'] === 'unknown',
            'a pale headed (DF) bird is determined' => $ph['pale_headed']['standing'] === 'sure' && $ph['pale_headed']['genotype'] === 'phph',
            'family: two green parents cannot have a DF pale headed chick' => in_array('pale_headed', $fam['confidence']['inconsistentLoci'], true),
            'plan for a DF target: single factor x single factor' => ($plan['scenario']['phases'][0]['pairings'][0]['male_key'] ?? '') === 'sf_paleheaded_green',
            'plan for a SF target: DF x green, every chick is SF' => ($sfPlan['male_key'] ?? '') === 'paleheaded_green' && ($sfPlan['result_params']['p'] ?? '') === '100.0',
        ];
        $failed = array_keys(array_filter($checks, fn($v) => !$v));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) . ' ' . json_encode($rows) : count($checks) . ' checks OK'];
    });

    // Test 22-36: スプリットは色名を変えない。色の定義に無い組み合わせでも、パーブルーのスプリット（+tq・+aq）の個体の名前は、
    // スプリットでない個体（++）と同じで、ダーク（ダークグリーン・オリーブ）が名前に残る。
    // 以前は遺伝子型のまま基本色の表を引いていて、スプリットの個体が既定の「グリーン」になっていた（独立検算の見た目の照合で発見）
    $reg('A split for parblue does not change the colour name (dark stays in the name)', function () {
        $extras = [
            ['fallow_bronze' => 'flbflb', 'pied_dom' => 'Pi+'], ['dilute' => 'dildil', 'pied_rec' => 'pipi'], ['violet' => 'Vv', 'pied_dom' => 'Pi+', 'orangeface' => 'ofof'],
            ['opaline' => 'opop', 'fallow_pale' => 'flpflp', 'pale_headed' => '+ph'], ['cinnamon' => 'cincin', 'edged' => 'EdEd', 'pied_dom' => 'PiPi'],
        ];
        $word = ['dd' => 'Green', 'Dd' => 'Dark Green', 'DD' => 'Olive'];
        $bad = []; $n = 0;
        foreach ($extras as $extra) {
            foreach ($word as $dark => $base) {
                $plain = AgapornisLoci::resolveColor($extra + ['dark' => $dark, 'parblue' => '++']);
                foreach (['+tq', '+aq'] as $split) {
                    $c = AgapornisLoci::resolveColor($extra + ['dark' => $dark, 'parblue' => $split]); $n++;
                    $endsWith = substr($c['en'], -strlen($base)) === $base && ($dark !== 'dd' || substr($c['en'], -10) !== 'Dark Green');
                    if ($c['en'] !== $plain['en'] || $c['ja'] !== $plain['ja'] || !$endsWith) $bad[] = json_encode($extra) . " $dark $split: {$c['en']} (++ は {$plain['en']})";
                }
            }
        }
        // 交配: DD × dd で子は全てダーク1因子。母がターコイズなので子は全てスプリット。色名はどれも「…Dark Green」
        $rows = (new GeneticsCalculator())->calculateOffspring(['f_dark' => 'DD', 'f_fallow_bronze' => 'flbflb', 'f_pied_dom' => 'PiPi', 'm_parblue' => 'tqtq', 'm_fallow_bronze' => 'flbflb', 'no_filter' => 1])['phenotype'];
        $names = array_values(array_unique(array_column(array_column($rows, 'name'), 'en')));
        if ($names !== ['Dominant Pied Bronze Fallow Dark Green']) $bad[] = 'cross: ' . json_encode($names);
        return [!$bad, $bad ? 'NG: ' . implode(' / ', array_slice($bad, 0, 4)) : "$n names and 1 cross OK"];
    });

    // Test 22-37: 不完全浸透が報告されている座位（ドミナントパイド）で家系図が矛盾したら、「見た目に出ない親」という説明がありうることを知らせる。
    // 確率は作らない（矛盾は矛盾のまま）。記録された遺伝子型や、報告の無い座位では知らせない
    // 出典: Van den Abeele 2026, Principles of Avian Genetics for Aviculture "Non-penetrance"（docs/evidence.md 7 節）
    $reg('Non-penetrance: a contradiction at dominant pied is reported with a possible explanation', function () {
        $b = fn(string $sex, string $colour, array $geno = []) => ['sex' => $sex, 'phenotype' => ['baseColor' => $colour], 'genotype' => $geno];
        $run = function (array $sire, array $dam, array $kid) {
            $r = (new FamilyEstimatorV3())->estimate(['sire' => $sire, 'dam' => $dam, 'offspring' => [$kid]], 'offspring_0');
            return [$r['confidence']['inconsistentLoci'], array_filter(array_column($r['loci'], 'excuse', 'locusKey')), array_column($r['loci'], null, 'locusKey')];
        };
        [$bad1, $np1, $loci1] = $run($b('male', 'green'), $b('female', 'green'), $b('male', 'pied_dom_green'));
        [$bad2, $np2] = $run($b('male', 'aqua'), $b('female', 'aqua'), $b('male', 'green'));
        [$bad3, $np3] = $run($b('male', 'green', ['pied_dom' => '++', AgapornisLoci::RECORD_UNKNOWN_LOCI => []]), $b('female', 'green', ['pied_dom' => '++', AgapornisLoci::RECORD_UNKNOWN_LOCI => []]), $b('male', 'pied_dom_green'));
        [$bad4, $np4] = $run($b('male', 'green'), $b('female', 'pied_dom_green'), $b('male', 'pied_dom_green'));
        $api = (new FamilyEstimatorV3())->checkOffspringConsistency($b('male', 'green'), $b('female', 'green'), $b('male', 'pied_dom_green'));
        $green = array_column((new GenotypeEstimator())->estimate('male', 'green', 'none', false)['loci'], null, 'locusKey');
        $checks = [
            'the constant names dominant pied only' => defined('AgapornisLoci::NON_PENETRANCE_REPORTED') && AgapornisLoci::NON_PENETRANCE_REPORTED === ['pied_dom'],
            'green x green with a dominant pied chick: still a contradiction, with the note' => $bad1 === ['pied_dom'] && $np1 === ['pied_dom' => 'fam_non_penetrance']
                && empty($loci1['pied_dom']['candidates']),
            'aqua x aqua with a green chick: contradiction without the note (no report for parblue)' => $bad2 === ['parblue'] && $np2 === [],
            'parents recorded as ++: contradiction without the note (a recorded genotype is not relaxed)' => $bad3 === ['pied_dom'] && $np3 === [],
            'no contradiction: no note' => $bad4 === [] && $np4 === [],
            'a green bird is still read as not dominant pied, but not for certain' => $green['pied_dom']['standing'] === 'look',
            'checkOffspringConsistency passes the note on' => $api['consistent'] === false && $api['explained'] === ['pied_dom' => 'fam_non_penetrance']
                && ($two = (new FamilyEstimatorV3())->checkOffspringConsistency($b('male', 'aqua'), $b('female', 'aqua'), $b('male', 'pied_dom_green')))['loci'] === ['parblue', 'pied_dom'] && $two['explained'] === [],
            // シナモンイノ（Compendium p.445: ターコイズ系では見分けるのがとても難しい）: 母を読み違えたかもしれない、と知らせる
            'pure white hen with a cinnamon son: the ino look is doubtful' => $run($b('male', 'turquoise'), $b('female', 'pure_white'), $b('male', 'cinnamon_turquoise'))[0] === ['cinnamon']
                && $run($b('male', 'turquoise'), $b('female', 'pure_white'), $b('male', 'cinnamon_turquoise'))[1] === ['cinnamon' => 'est_ino_cinnamon'],
            'the same with a chick of unknown sex' => $run($b('male', 'cinnamon_turquoise'), $b('female', 'cinnamon_ino_turquoise'), $b('unknown', 'turquoise'))[1] === ['cinnamon' => 'est_ino_cinnamon'],
            'turquoise hen (no ino) with a cinnamon son: no such note' => $run($b('male', 'turquoise'), $b('female', 'turquoise'), $b('male', 'cinnamon_turquoise'))[1] === [],
            'a recorded genotype is not set aside' => $run($b('male', 'turquoise'), $b('female', 'pure_white', ['cinnamon' => '+W', AgapornisLoci::RECORD_UNKNOWN_LOCI => []]), $b('male', 'cinnamon_turquoise'))[1] === [],
        ];
        $failed = array_keys(array_filter($checks, fn($v) => !$v));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) : count($checks) . ' checks OK'];
    });

    // Test 22-38: ino と cinnamon のスプリットのオスから出るレースウィングの娘の割合。以前の文言は「Cis で Lacewing が約24%・Trans で約1.5%」（分母が違っていた）と書いていた
    $reg('Lacewing share among the daughters of a cock split for ino and cinnamon: 48.5% in cis, 1.5% in trans', function () {
        $calc = new GeneticsCalculator();
        $share = function (array $input, callable $pick) use ($calc) {   // 娘のうち $pick に当てはまる割合（%）
            $hit = 0.0; $all = 0.0;
            foreach ($calc->calculateOffspring($input + ['no_filter' => 1])['genotype'] as $row) {
                if ($row['sex'] !== 'female') continue;
                $all += $row['probability']; if ($pick($row)) $hit += $row['probability'];
            }
            return round(100 * $hit / $all, 2);
        };
        $lacewing = AgapornisLoci::colours()['cinnamon_ino_green']['en'];
        $isLacewing = fn($row) => $row['name']['en'] === $lacewing;
        $cis = $share(['f_ino' => '+ino', 'f_cinnamon' => '+cin', 'f_z_phase' => 'cis'], $isLacewing);
        $trans = $share(['f_ino' => '+ino', 'f_cinnamon' => '+cin', 'f_z_phase' => 'trans'], $isLacewing);
        $ok = $cis === 48.5 && $trans === 1.5;
        return [$ok, "daughters that are lacewing: cis {$cis}% / trans {$trans}%"];
    });

    // Test 22-39: 個体の記録の「不明」。一覧（unknown_loci）がある記録では、一覧に無い座位の値（野生型を含む）は確かめた遺伝子型、
    // 一覧の座位は分からないものとして扱う。一覧の無い旧い記録は、これまでどおり野生型を「確かめていない」とみなす
    $reg('Bird records: loci marked unknown are unknown, the others (wild type included) are recorded facts', function () {
        $key = AgapornisLoci::RECORD_UNKNOWN_LOCI;
        $allLoci = array_keys(AgapornisLoci::LOCI);
        $wild = fn(string $sex) => array_combine($allLoci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, $sex), $allLoci));
        $rec = function (string $sex, string $colour, array $unknown) use ($wild, $key) {
            return ['sex' => $sex, 'phenotype' => ['baseColor' => $colour], 'genotype' => $wild($sex) + [$key => $unknown]];
        };
        $legacy = fn(string $sex, string $colour) => ['sex' => $sex, 'phenotype' => ['baseColor' => $colour], 'genotype' => $wild($sex)];
        $child = ['sex' => 'male', 'phenotype' => ['baseColor' => 'aqua'], 'genotype' => []];
        $others = array_values(array_diff($allLoci, ['parblue']));
        $calc = new GeneticsCalculator();
        // 1. 両親ともパーブルーを「確かめた ++」と記録: アクアの子は矛盾
        $c1 = (new FamilyEstimatorV3())->checkOffspringConsistency($rec('male', 'green', $others), $rec('female', 'green', $others), $child);
        // 2. パーブルーを「不明」と記録: 矛盾しない（両親とも +aq でありうる）
        $c2 = (new FamilyEstimatorV3())->checkOffspringConsistency($rec('male', 'green', $allLoci), $rec('female', 'green', $allLoci), $child);
        // 3. 一覧の無い旧い記録: これまでどおり矛盾しない
        $c3 = (new FamilyEstimatorV3())->checkOffspringConsistency($legacy('male', 'green'), $legacy('female', 'green'), $child);
        // 4. 交配計算: ルチノーのメスで INO を「不明」と記録 → 羽色どおり（inoW）で計算し、息子はすべて INO のスプリット
        $dam = $wild('female') + [$key => ['ino']];
        $r4 = $calc->calculateOffspring(['f_mode' => 'genotype', 'm_mode' => 'fromdb', 'm_db_genotype' => json_encode($dam), 'm_db_baseColor' => 'lutino', 'no_filter' => 1]);
        $sonsSplit = 0.0;
        foreach ($r4['genotype'] as $row) {
            if ($row['sex'] !== 'male') continue;
            $g = $calc->convertToGenotypeArrayV7($row['genotype']);
            if (AgapornisLoci::genotypeData()['loci']['ino']['genotypes'][$g['ino']]['wild'] === false) $sonsSplit += $row['probability'];
        }
        $codes4 = array_column($r4['assumptions'] ?? [], 'code');
        $r5 = $calc->calculateOffspring(['f_mode' => 'genotype', 'm_mode' => 'fromdb', 'm_db_genotype' => json_encode($wild('female')), 'm_db_baseColor' => 'lutino', 'no_filter' => 1]);
        $r5b = $calc->calculateOffspring(['f_mode' => 'genotype', 'm_mode' => 'fromdb', 'm_db_genotype' => json_encode($wild('female') + [$key => array_keys(AgapornisLoci::LOCI)]), 'm_db_baseColor' => 'lutino', 'no_filter' => 1]);
        // 羽色から読めない・紛れる座位: INO の羽色のダークは見た目に出ない（野生型で計算し申告）。バイオレットのアクアはバイオレット1因子と読む。
        // ダーク1因子のグリーンでダークを不明にすると、バイオレット1因子のグリーンと紛れる（Compendium pp.554–555）ので申告する
        $byColour = AgapornisLoci::genotypeData()['byColor'];
        $share = function (array $r, string $locus) use ($calc) {   // 子のうち、その座位が野生型でない割合
            $p = 0.0;
            foreach ($r['genotype'] as $row) {
                $g = $calc->convertToGenotypeArrayV7($row['genotype']);
                if (empty(AgapornisLoci::genotypeData()['loci'][$locus]['genotypes'][$g[$locus]]['wild'])) $p += $row['probability'];
            }
            return $p;
        };
        $damCross = fn(array $rec, string $colour, string $sireColour) => $calc->calculateOffspring(['m_mode' => 'fromdb', 'm_db_genotype' => json_encode($rec),
            'm_db_baseColor' => $colour, 'f_mode' => 'genotype', 'no_filter' => 1] + array_combine(
                array_map(fn($l) => 'f_' . $l, array_keys($byColour[$sireColour]['male'])), array_values($byColour[$sireColour]['male'])));
        $r6 = $damCross($wild('female') + [$key => ['dark']], 'lutino', 'green');
        $r7 = $damCross($wild('female') + [$key => ['violet']], 'violet_aqua', 'aqua');
        $r8 = $damCross($wild('female') + [$key => ['dark', 'violet']], 'darkgreen', 'green');
        $r9 = $damCross(['dark' => $byColour['darkgreen']['female']['dark']] + $wild('female') + [$key => ['violet']], 'darkgreen', 'green');
        $r10 = $damCross(['dark' => 'dd'] + $wild('female') + [$key => ['violet']], 'darkgreen', 'green');
        $r11 = $damCross(['violet' => 'Vv'] + $wild('female') + [$key => ['dark']], 'darkgreen', 'green');
        $r12 = $damCross(['dark' => 'dd'] + $wild('female') + [$key => ['violet']], 'violet_darkgreen', 'green');
        $r13 = $damCross($wild('female') + [$key => ['dark', 'violet']], 'violet_darkgreen', 'green');
        $codes = fn(array $r) => array_column($r['assumptions'] ?? [], 'code');
        $checks = [
            'recorded ++ at parblue: an aqua chick is a contradiction' => $c1['consistent'] === false,
            'parblue recorded unknown: no contradiction' => $c2['consistent'] === true,
            'old record without the list: unchanged (no contradiction)' => $c3['consistent'] === true,
            'calculator: unknown ino on a lutino hen is read from the colour (all sons split)' => abs($sonsSplit - 0.5) < 1e-9,
            'calculator: the assumption names the unknown loci' => in_array('record_unknown_loci', $codes4, true),
            'calculator: a record without the list is read by its colour, like a record that lists every locus as unknown' => $r5['phenotype'] === $r5b['phenotype'] && $r5['assumptions'] === $r5b['assumptions'],
            'lutino hen, dark unknown: no dark chicks from a green cock, and it says the dark is not visible' => abs($share($r6, 'dark')) < 1e-12 && in_array('ino_dark_unknown', $codes($r6), true),
            'violet aqua hen, violet unknown: half the chicks of an aqua cock carry violet' => abs($share($r7, 'violet') - 0.5) < 1e-12,
            'dark green hen, dark and violet unknown: both readings averaged (1/4 dark, 1/4 violet) and said so' => in_array('dark_or_violet', $codes($r8), true)
                && abs($share($r8, 'dark') - 0.25) < 1e-12 && abs($share($r8, 'violet') - 0.25) < 1e-12,
            'dark green hen, dark entered, violet unknown: no such note' => !in_array('dark_or_violet', $codes($r9), true) && abs($share($r9, 'violet')) < 1e-12,
            'dark green hen, recorded dd, violet unknown: she must be single violet (1/2 violet, no note)' => !in_array('dark_or_violet', $codes($r10), true)
                && abs($share($r10, 'violet') - 0.5) < 1e-12 && abs($share($r10, 'dark')) < 1e-12,
            'violet dark green hen, recorded dd, violet unknown: she must be DF violet (all chicks violet, no note)' => !in_array('dark_or_violet', $codes($r12), true)
                && abs($share($r12, 'violet') - 1.0) < 1e-12 && abs($share($r12, 'dark')) < 1e-12,
            'violet dark green hen, dark and violet unknown: Dd Vv and dd VV averaged 4 : 1 (2/5 dark, 3/5 violet)' => in_array('dark_or_violet', $codes($r13), true)
                && abs($share($r13, 'dark') - 0.4) < 1e-12 && abs($share($r13, 'violet') - 0.6) < 1e-12,
            'dark green hen, recorded Vv, dark unknown: she must be without dark (no dark chicks, no note)' => !in_array('dark_or_violet', $codes($r11), true)
                && abs($share($r11, 'dark')) < 1e-12 && abs($share($r11, 'violet') - 0.5) < 1e-12,
        ];
        $failed = array_keys(array_filter($checks, fn($v) => !$v));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) : count($checks) . ' checks OK'];
    });

    // Test 22-40: 交配結果の子を個体として登録する下書き。見た目 × 性別の組の子すべてで同じ座位は記録し、
    // 子によって違う座位は「不明」。連鎖する組のハプロタイプが組で1つに決まれば相は確定。頼んだときだけ作る
    $reg('Offspring calculator: registration draft per colour and sex (shared loci recorded, varying loci unknown)', function () {
        $calc = new GeneticsCalculator();
        $byColour = AgapornisLoci::genotypeData()['byColor'];
        $carrier = fn(string $locus, string $colour) => (function () use ($locus, $colour, $byColour) {
            $loci = AgapornisLoci::genotypeData()['loci'][$locus];
            $mut = array_values(array_filter($loci['genotypes'][$byColour[$colour]['male'][$locus]]['alleles'], fn($a) => $a !== AgapornisLoci::wildAllele($locus)))[0];
            return $loci['byAlleles'][AgapornisLoci::wildAllele($locus) . '|' . $mut] ?? $loci['byAlleles'][$mut . '|' . AgapornisLoci::wildAllele($locus)];
        })();
        $in = ['f_mode' => 'genotype', 'm_mode' => 'genotype', 'f_ino' => $carrier('ino', 'lutino'), 'f_cinnamon' => $carrier('cinnamon', 'cinnamon_green'),
            'f_z_phase' => 'cis', 'no_filter' => 1];
        $rows = fn(array $r) => array_column(array_map(fn($p) => [$p['sex'] . ':' . $p['colorKey'], $p['record'] ?? null], $r['phenotype']), 1, 0);
        $r = $rows($calc->calculateOffspring($in + ['offspring_records' => 1]));
        $plain = $calc->calculateOffspring($in);
        $son = $r['male:green'] ?? null; $dau = $r['female:cinnamon_ino_green'] ?? null;
        $byLook = $rows($calc->calculateOffspring(['f_mode' => 'phenotype', 'f_baseColor' => 'green', 'm_mode' => 'phenotype', 'm_baseColor' => 'aqua', 'offspring_records' => 1]));
        $guess = $byLook['male:green'] ?? null; $hen = $byLook['female:green'] ?? null;
        // 父は遺伝子型で「全座位とも野生型」、母は羽色だけ: 母が隠し持つかもしれない座位は、息子では不明のまま
        $oneSide = $rows($calc->calculateOffspring(['f_mode' => 'genotype', 'm_mode' => 'phenotype', 'm_baseColor' => 'green', 'offspring_records' => 1]))['male:green'] ?? null;
        // シーグリーンダークどうし: 同じ見た目の子は全座位の遺伝子型が同じでも、パーブルーとダークの並び方は2通りある
        $pd = fn(string $side, string $colour) => [$side . '_mode' => 'genotype', $side . '_parblue' => $byColour[$colour][$side === 'f' ? 'male' : 'female']['parblue'], $side . '_dark' => $byColour[$colour][$side === 'f' ? 'male' : 'female']['dark']];
        $mixed = $rows($calc->calculateOffspring($pd('f', 'seagreen_dark') + $pd('m', 'seagreen_dark') + ['offspring_records' => 1]))['male:seagreen_dark'] ?? null;
        $fixed = $rows($calc->calculateOffspring($pd('f', 'aqua_olive') + $pd('m', 'turquoise') + ['offspring_records' => 1]))['male:seagreen_dark'] ?? null;
        $sorted = function (array $x) { sort($x); return $x; };
        $checks = [
            'green son: ino and cinnamon unknown (split or not is not visible)' => $son && $sorted($son['unknown']) === ['cinnamon', 'ino'],
            'green son: the other loci recorded as wild type' => $son && count($son['genotype']) === count(AgapornisLoci::LOCI) - 2,
            'green son: no fixed Z haplotypes' => $son && !isset($son['haplotypes']['Z_linked']),
            'cinnamon ino daughter: every locus recorded, Z haplotype fixed' => $dau && $dau['unknown'] === [] && isset($dau['haplotypes']['Z_linked'])
                && $dau['haplotypes']['Z_linked'][1] === null,
            // 親を羽色だけで入れた交配: 仮定した「隠れたスプリットなし」を、子の事実として記録しない。必ず受け継ぐ遺伝子と、見た目で決まる座位は記録する
            'colour-only parents: assumed loci stay unknown in the son' => $guess && !array_diff(['ino', 'opaline', 'cinnamon', 'dilute', 'pied_rec', 'fallow_pale'], $guess['unknown']),
            'colour-only parents: the obligate split is recorded' => $guess && ($guess['genotype']['parblue'] ?? null) === $carrier('parblue', 'aqua'),
            'colour-only parents: a hen shows her single Z' => $hen && !array_intersect(['ino', 'opaline', 'cinnamon'], $hen['unknown']) && isset($hen['haplotypes']['Z_linked']),
            'colour-only parents: no Z phase for the son' => $guess && !isset($guess['haplotypes']['Z_linked']),
            'known father, colour-only mother: what she may carry stays unknown, her visible Z loci are recorded' => $oneSide && !array_diff(['parblue', 'dilute', 'pied_rec', 'fallow_pale'], $oneSide['unknown'])
                && !array_intersect(['ino', 'opaline', 'cinnamon', 'dark'], $oneSide['unknown']),
            'seagreen dark x seagreen dark: every locus is recorded, the phase is not (two arrangements are possible)' => $mixed && $mixed['unknown'] === [] && !isset($mixed['haplotypes']['autosomal_1']),
            'aqua olive x turquoise: the only possible arrangement is recorded' => $fixed && $fixed['unknown'] === [] && isset($fixed['haplotypes']['autosomal_1']),
            'without the request there is no draft' => !array_key_exists('record', $plain['phenotype'][0] ?? []),
        ];
        $failed = array_keys(array_filter($checks, fn($v) => !$v));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) : count($checks) . ' checks OK'];
    });

    // Test 22-41: 連鎖の相の推定。親（父の配偶子と組換え率・母の Z）と子（娘の Z・息子や常染色体の子の対）の記録から、
    // 並べ方ごとの事後確率を出す。記録に残した確率は交配計算が重みとして使う。家系推定の相も同じ計算（色名の文字列は見ない）
    $reg('Linkage phase: posterior from parents and offspring, used as weights by the calculator', function () {
        $calc = new GeneticsCalculator();
        $byColour = AgapornisLoci::genotypeData()['byColor'];
        $wildAllele = fn(string $l) => AgapornisLoci::wildAllele($l);
        $mutAllele = fn(string $l, string $colour) => array_values(array_filter(
            AgapornisLoci::genotypeData()['loci'][$l]['genotypes'][$byColour[$colour]['male'][$l]]['alleles'], fn($a) => $a !== $wildAllele($l)))[0];
        $split = fn(string $l, string $colour) => AgapornisLoci::genotypeData()['loci'][$l]['byAlleles'][$wildAllele($l) . '|' . $mutAllele($l, $colour)]
            ?? AgapornisLoci::genotypeData()['loci'][$l]['byAlleles'][$mutAllele($l, $colour) . '|' . $wildAllele($l)];
        $key = AgapornisLoci::RECORD_UNKNOWN_LOCI;
        $rec = fn(string $sex, string $colour, array $g = []) => ['sex' => $sex, 'phenotype' => ['baseColor' => $colour], 'genotype' => $g];
        $son = $rec('male', 'green', ['cinnamon' => $split('cinnamon', 'cinnamon_green'), 'ino' => $split('ino', 'lutino'), 'opaline' => AgapornisLoci::wildGenotype('opaline'), $key => []]);
        $cis = function (array $post) use ($wildAllele) {   // cis（変異が同じ染色体）の並べ方の確率
            foreach ($post['Z_linked']['arrangements'] ?? [] as $a) {
                $mutOn = fn($h) => count(array_filter(['cinnamon', 'ino'], fn($l) => $h[$l] !== $wildAllele($l)));
                if ($mutOn($a['haps'][0]) !== 1) return $a['probability'];
            }
            return null;
        };
        $p1 = $cis($calc->phasePosterior(...kinOf($son, $rec('male', 'cinnamon_ino_green'), $rec('female', 'green'))));   // 父の Z は両方 cin·ino → cis
        $p2 = $cis($calc->phasePosterior(...kinOf($son, $rec('male', 'cinnamon_green'), $rec('female', 'lutino'))));     // cin は父から、ino は母から → trans
        // ino は父から、cin は母から（並べ方の1本目に置かれる cin を母が渡す側。父母の入れ替えを数えないと成り立たなくなる）
        $p6 = $cis($calc->phasePosterior(...kinOf($son, $rec('male', 'lutino'), $rec('female', 'cinnamon_green'))));
        $none = $calc->phasePosterior(...kinOf($son, null, null));
        $dau = fn(string $c) => ['bird' => $rec('female', $c), 'mate' => $rec('female', 'green')];
        $p3 = $cis($calc->phasePosterior(...kinOf($son, null, null, [$dau('cinnamon_ino_green'), $dau('cinnamon_ino_green'), $dau('green')])));
        $p4 = $cis($calc->phasePosterior(...kinOf($son, null, null, [$dau('cinnamon_green'), $dau('lutino')])));
        // 3: cis 0.485^3 : trans 0.015^3。4: cis 0.015^2 : trans 0.485^2
        $e3 = 0.485 ** 3 / (0.485 ** 3 + 0.015 ** 3); $e4 = 0.015 ** 2 / (0.015 ** 2 + 0.485 ** 2);
        // 交配計算: 記録の確率（cis 0.9）で並べ方を平均する。並べ方と合わない記録は使わない
        $post = $calc->phasePosterior(...kinOf($son, null, null, [$dau('cinnamon_ino_green')]));
        $weights = array_map(fn($a) => [$a['haps'][0], $a['haps'][1], $cis(['Z_linked' => ['arrangements' => [$a]]]) !== null ? 0.9 : 0.1], $post['Z_linked']['arrangements']);
        $lace = function (array $g) use ($calc) {
            $r = $calc->calculateOffspring(['f_mode' => 'fromdb', 'f_db_genotype' => json_encode($g), 'f_db_baseColor' => 'green', 'm_mode' => 'genotype', 'no_filter' => 1]);
            $p = 0.0;
            foreach ($r['phenotype'] as $row) if ($row['colorKey'] === 'cinnamon_ino_green') $p += $row['probability'];
            return [$p, array_column($r['assumptions'] ?? [], 'code')];
        };
        [$pw, $cw] = $lace($son['genotype'] + [AgapornisLoci::RECORD_PHASE_WEIGHTS => ['Z_linked' => $weights]]);
        [$pu, $cu] = $lace($son['genotype'] + [AgapornisLoci::RECORD_PHASE_WEIGHTS => ['Z_linked' => array_slice($weights, 0, 1)]]);
        // 家系推定: 対象の息子の相を、家系図の父・母から
        $fam = (new FamilyEstimatorV3())->estimate(['sire' => $rec('male', 'cinnamon_ino_green'), 'dam' => $rec('female', 'green'),
            'offspring' => [$son]], 'offspring_0');
        $famCis = $cis($fam['linkage'] ?? []);
        // 息子（相手の母の記録つき）と、連鎖する組をハプロタイプだけで持つ記録（座位ごとの値が無い）。
        // 独立検算が見つけた穴: 前者は内部関数の呼び出しで落ち、後者は子のアレルを野生型と読んでいた
        $wildHap = array_combine(AgapornisLoci::LINKAGE_GROUPS['Z_linked']['loci'], array_map(fn($l) => $wildAllele($l), AgapornisLoci::LINKAGE_GROUPS['Z_linked']['loci']));
        $cinOnly = ['cinnamon' => $mutAllele('cinnamon', 'cinnamon_green')] + $wildHap;   // 組換え型（cis の父からは 1.5%、trans の父からは 48.5%）
        $grandson = ['sex' => 'male', 'phenotype' => ['baseColor' => 'green'],
            'genotype' => ['Z_linked' => ['Z1' => $cinOnly, 'Z2' => $wildHap], 'phase_known' => true, $key => []]];
        $p5 = $cis($calc->phasePosterior(...kinOf($son, null, null, [['bird' => $grandson, 'mate' => $rec('female', 'green', [$key => []])]])));
        $checks = [
            'father with cin·ino on both Z: cis is certain' => $p1 !== null && abs($p1 - 1) < 1e-12,
            'cin from the father, ino from the mother: trans is certain' => $p2 !== null && abs($p2) < 1e-12,
            'ino from the father, cin from the mother: trans is certain' => $p6 !== null && abs($p6) < 1e-12,
            'no relatives: equal weights, not informative' => abs(($cis($none) ?? 0) - 0.5) < 1e-12 && empty($none['Z_linked']['informative']),
            'two lacewing daughters and one green: cis by the recombination rates' => $p3 !== null && abs($p3 - $e3) < 1e-9,
            'a cinnamon and a lutino daughter: trans by the recombination rates' => $p4 !== null && abs($p4 - $e4) < 1e-9,
            'calculator: recorded weights (cis 0.9) are used' => abs($pw - 0.5 * (0.9 * 0.485 + 0.1 * 0.015)) < 1e-9 && in_array('phase_estimated', $cw, true),
            'calculator: weights that do not match the arrangements are ignored' => abs($pu - 0.5 * 0.25) < 1e-9 && in_array('phase_unknown', $cu, true),
            'family inference: the son\'s phase from the pedigree is cis' => $famCis !== null && abs($famCis - 1) < 1e-12,
            'a son recorded as haplotypes (cin only), with his dam recorded: cis 0.015 : trans 0.485' => $p5 !== null && abs($p5 - 0.03) < 1e-12,
        ];
        $failed = array_keys(array_filter($checks, fn($v) => !$v));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) : count($checks) . ' checks OK'];
    });

    // Test 22-44: genetics.php の全行精査（2026-12-09）で見つかった誤り。直したものごとに1つずつ確かめる
    $reg('Full review of genetics.php: fixed defects stay fixed', function () {
        $calc = new GeneticsCalculator();
        $key = AgapornisLoci::RECORD_UNKNOWN_LOCI;
        $byColour = AgapornisLoci::genotypeData()['byColor'];
        $share = function (array $r, callable $pred) { $p = 0; foreach ($r['phenotype'] ?? [] as $row) if ($pred($row)) $p += $row['probability']; return $p; };
        // 1. 「不明」の座位を羽色のヘテロで埋めるとき、連鎖する組の他の座位（ハプロタイプの記録）を野生型にしない
        $aq = AgapornisLoci::genotypeData()['loci']['parblue']['genotypes'][$byColour['aqua']['male']['parblue']]['alleles'][0];
        $d = AgapornisLoci::wildAllele('dark');
        $aquaDarkRec = ['autosomal_1' => ['chr1' => ['dark' => $d, 'parblue' => $aq], 'chr2' => ['dark' => $d, 'parblue' => $aq]],
            'phase_known_autosomal_1' => true, $key => ['dark']];
        $r1 = $calc->calculateOffspring(['no_filter' => 1, 'f_mode' => 'fromdb', 'f_db_genotype' => json_encode($aquaDarkRec), 'f_db_baseColor' => 'aqua_dark',
            'm_mode' => 'phenotype', 'm_baseColor' => 'aqua']);
        $aquaKids = $share($r1, fn($row) => stripos($row['name']['en'], 'aqua') !== false);
        $darkKids = $share($r1, fn($row) => stripos($row['name']['en'], 'dark') !== false);
        // 2. 連鎖する組のハプロタイプと座位ごとの値: 欠けた座位はホモの値で補い、食い違い・文字列でない値はエラー（野生型で黙って埋めない）
        $zWild = array_combine(AgapornisLoci::LINKAGE_GROUPS['Z_linked']['loci'], array_map(fn($l) => AgapornisLoci::wildAllele($l), AgapornisLoci::LINKAGE_GROUPS['Z_linked']['loci']));
        $op = $byColour['opaline_green']['male']['opaline'];
        $opAllele = AgapornisLoci::genotypeData()['loci']['opaline']['genotypes'][$op]['alleles'][0];
        $zNoOp = array_diff_key($zWild, ['opaline' => 1]);
        $cross = fn(array $rec, string $colour) => $calc->calculateOffspring(['no_filter' => 1, 'f_mode' => 'fromdb', 'f_db_genotype' => json_encode($rec + [$key => []]),
            'f_db_baseColor' => $colour, 'm_mode' => 'phenotype', 'm_baseColor' => 'green']);
        $r2 = $cross(['opaline' => $op, 'Z_linked' => ['Z1' => $zNoOp, 'Z2' => $zNoOp], 'phase_known' => true], 'opaline_green');
        $opKids = $share($r2, fn($row) => $row['sex'] === 'female' && stripos($row['name']['en'], 'opaline') !== false);
        $r3 = $cross(['opaline' => AgapornisLoci::wildGenotype('opaline'), 'Z_linked' => ['Z1' => ['opaline' => $opAllele] + $zWild, 'Z2' => ['opaline' => $opAllele] + $zWild], 'phase_known' => true], 'opaline_green');
        $r4 = $cross(['parblue' => [$byColour['aqua']['male']['parblue']]], 'aqua');
        $codes = fn(array $r) => array_column($r['errors'] ?? [], 'code');
        // 3. 相の推定: 羽色が2通りに読める記録（ダーク1因子 / バイオレット1因子のグリーン）は、ダークもバイオレットも既知として扱わない。
        //    下の組では、子の記録は相について何も言わない（cis でも trans でも 0.25）ので 0.5 / 0.5
        $gt = fn(string $l, string $colour) => $byColour[$colour]['male'][$l];
        $pbSplit = AgapornisLoci::genotypeData()['loci']['parblue']['byAlleles'][AgapornisLoci::wildAllele('parblue') . '|' . $aq];
        $dvBird = ['sex' => 'male', 'phenotype' => ['baseColor' => 'darkgreen'],
            'genotype' => ['dark' => $gt('dark', 'darkgreen'), 'parblue' => $pbSplit, 'violet' => AgapornisLoci::wildGenotype('violet'), $key => []]];
        $dvMate = ['sex' => 'female', 'phenotype' => ['baseColor' => 'violet_aqua'],
            'genotype' => ['dark' => $gt('dark', 'violet_aqua'), 'parblue' => $gt('parblue', 'violet_aqua'), 'violet' => $gt('violet', 'violet_aqua'), $key => []]];
        $dvKid = ['sex' => 'male', 'phenotype' => ['baseColor' => 'darkgreen'], 'genotype' => ['parblue' => $pbSplit, $key => ['dark', 'violet']]];
        $post = $calc->phasePosterior(...kinOf($dvBird, null, null, [['bird' => $dvKid, 'mate' => $dvMate]]));
        $probs = array_column($post['autosomal_1']['arrangements'] ?? [], 'probability');
        // 4. 計画: 1座位の目標で勧める組は、計算して実際に目標が出る（DF バイオレットグリーン・シーグリーン）
        $pf = new PathFinder();
        $planHits = [];
        foreach (['df_violet_green', 'seagreen', 'olive'] as $target) {
            $sc = $pf->findPath($target)['scenario'];
            $pair = $sc['phases'][0]['pairings'][0];
            $in = ['no_filter' => 1];
            foreach (['f' => [$pair['male_key'], 'male'], 'm' => [$pair['female_key'], 'female']] as $side => [$colour, $sx]) {
                foreach ($byColour[$colour][$sx] ?? [] as $l => $v) $in[$side . '_' . $l] = $v;
            }
            $hit = 0;
            foreach ($calc->calculateOffspring($in)['genotype'] ?? [] as $row) {
                if (AgapornisLoci::findColorKey($calc->convertToGenotypeArrayV7($row['genotype'])) === $target) $hit += $row['probability'];
            }
            $planHits[$target] = [$hit, (float)($pair['result_params']['p']) / 100, count($sc['phases'])];
        }
        // 4b. 計画の確率は「色名どおりの遺伝子型の親」での値。親の色が見た目で紛れる（ダーク1因子とバイオレット1因子）組には注意を付ける:
        // 変異が1つ以下の目標の計画すべてで、親を羽色だけで交配計算に入れた確率が計画の確率と違う組には、注意がある。紛れない組には無い
        $lookAgree = true; $nLook = 0;
        foreach (array_keys(AgapornisLoci::colours()) as $ck) {
            $a = AgapornisLoci::violetLookalike(['baseColor' => $ck]); $b = AgapornisLoci::colourLookalike((string)$ck);
            if (($a === null) !== ($b === null) || ($a !== null && $a != $b[1])) $lookAgree = false;
            if ($b !== null) $nLook++;
        }
        $cautionOk = true; $nCaution = 0; $nPlain = 0;
        foreach (array_keys(AgapornisLoci::colours()) as $ck) {
            $res = $pf->findPath((string)$ck, false);
            if ($res['minGenerations'] > 1 && count(array_filter(AgapornisLoci::colours()[$ck]['genotype'], fn($g, $l) => !AgapornisLoci::isWild($l, $g), ARRAY_FILTER_USE_BOTH)) > 1) continue;   // 固定の順番の手順は確かめていない
            $phases = $res['scenario']['phases'] ?? []; $lastPair = end($phases)['pairings'][0] ?? null;
            if ($lastPair === null || !isset(AgapornisLoci::colours()[$lastPair['male_key'] ?? ''], AgapornisLoci::colours()[$lastPair['female_key'] ?? ''])
                || !isset($lastPair['result_params']['p'])) continue;
            $byLook = $calc->calculateOffspring(['f_mode' => 'phenotype', 'f_baseColor' => $lastPair['male_key'], 'm_mode' => 'phenotype', 'm_baseColor' => $lastPair['female_key'], 'no_filter' => 1]);
            $hit = 0.0;
            foreach ($byLook['genotype'] ?? [] as $row) {
                if (AgapornisLoci::findColorKey($calc->convertToGenotypeArrayV7($row['genotype'])) === $ck) $hit += $row['probability'];
            }
            $differs = abs($hit * 100 - (float)$lastPair['result_params']['p']) > 0.5;
            $has = !empty($lastPair['cautions']);
            if ($differs && !$has) $cautionOk = false;
            if ($has) {
                $nCaution++;
                foreach ($lastPair['cautions'] as $c) {
                    if (($c['key'] ?? '') !== 'pf_caution_lookalike' || AgapornisLoci::colourLookalike((string)($c['params']['bird']['colour'] ?? '')) === null) $cautionOk = false;
                }
            } else $nPlain++;
        }
        // 全目標（変異が2つ以上の計画を含む）・全世代の組: 親が2羽とも色のキーの組について、親を「色名どおりの遺伝子型」で入れた子の分布と
        // 「羽色だけ」で入れた子の分布を比べる。分布が違う組には注意があり、同じ組には無い（注意は、違いを生む親の色を指している）
        $dist = function (array $in) use ($calc) {
            $d = [];
            foreach ($calc->calculateOffspring($in + ['no_filter' => 1])['genotype'] ?? [] as $row) {
                $k = $row['sex'] . '|' . json_encode($row['genotype']);
                $d[$k] = ($d[$k] ?? 0) + $row['probability'];
            }
            ksort($d);
            return $d;
        };
        $pairDiffers = [];   // 「オスの色|メスの色」→ 分布が違うか
        $allOk = true; $nAllCaution = 0; $nAllPlain = 0; $nMulti = 0; $allBad = [];
        foreach (array_keys(AgapornisLoci::colours()) as $ck) {
            $res = $pf->findPath((string)$ck, false);
            $multi = count($res['scenario']['phases'] ?? []) > 1;
            foreach ($res['scenario']['phases'] ?? [] as $phase) {
                foreach ($phase['pairings'] ?? [] as $q) {
                    $mk = $q['male_key'] ?? null; $fk = $q['female_key'] ?? null;
                    if (!is_string($mk) || !is_string($fk) || !isset($byColour[$mk], $byColour[$fk])) {
                        // 色のキーでない親（スプリットなど）は羽色で入れられないので、注意の対象にもならない
                        if (!empty($q['cautions'])) { foreach ($q['cautions'] as $c) if ($c['key'] === 'pf_caution_lookalike' && !in_array($c['params']['bird']['colour'] ?? '', [$mk, $fk], true)) { $allOk = false; $allBad[] = "$ck: caution names a bird outside the pairing"; } }
                        continue;
                    }
                    $pk = $mk . '|' . $fk;
                    if (!isset($pairDiffers[$pk])) {
                        $geno = [];
                        foreach (['f' => [$mk, 'male'], 'm' => [$fk, 'female']] as $side => [$colour, $sx]) {
                            foreach ($byColour[$colour][$sx] as $l => $v) $geno[$side . '_' . $l] = $v;
                        }
                        $a = $dist(['f_mode' => 'genotype', 'm_mode' => 'genotype'] + $geno);
                        $b = $dist(['f_mode' => 'phenotype', 'f_baseColor' => $mk, 'm_mode' => 'phenotype', 'm_baseColor' => $fk]);
                        $diff = array_keys($a) !== array_keys($b);
                        if (!$diff) foreach ($a as $k => $v) if (abs($v - $b[$k]) > 1e-9) { $diff = true; break; }
                        $pairDiffers[$pk] = $diff;
                    }
                    $has = !empty($q['cautions']);
                    if ($pairDiffers[$pk] !== $has) { $allOk = false; $allBad[] = "$ck: $pk differs=" . json_encode($pairDiffers[$pk]) . ' caution=' . json_encode($has); }
                    if ($has) { $nAllCaution++; if ($multi) $nMulti++; } else $nAllPlain++;
                }
            }
        }
        $cautionLangs = count($GLOBALS['translations'] ?? []) >= 11;
        foreach (array_keys($GLOBALS['translations'] ?? []) as $lg) if (empty($GLOBALS['translations'][$lg]['pf_caution_lookalike'])) $cautionLangs = false;
        // 5. 家族推定: 性別不明の対象・親が空欄の兄弟・家系の途中の空欄でも、記録を使う。優性の座位の試し交配は野生型と組む
        $fam = function (array $fm, string $target, string $locus) {
            $r = (new FamilyEstimatorV3())->estimate($fm, $target);
            foreach ($r['loci'] ?? [] as $l) if ($l['locusKey'] === $locus) return array_column($l['candidates'], 'exactPercent', 'genotype');
            return [];
        };
        $aqRec = fn(string $sx) => ['sex' => $sx, 'phenotype' => ['baseColor' => 'aqua'], 'genotype' => ['parblue' => $byColour['aqua']['male']['parblue']]];
        $greenRec = fn(string $sx) => ['sex' => $sx, 'phenotype' => ['baseColor' => 'green'], 'genotype' => []];
        $aqaq = $byColour['aqua']['male']['parblue'];
        $f1 = $fam(['sire' => $aqRec('male'), 'dam' => $aqRec('female'), 'offspring' => [['sex' => 'unknown', 'phenotype' => [], 'genotype' => []]]], 'offspring_0', 'parblue');
        $luti = fn(string $sx) => ['sex' => $sx, 'phenotype' => ['baseColor' => 'lutino'], 'genotype' => []];
        $f1z = $fam(['sire' => $luti('male'), 'dam' => $luti('female'), 'offspring' => [['sex' => 'unknown', 'phenotype' => [], 'genotype' => []]]], 'offspring_0', 'ino');
        // 性別不明の子にメスだけの記録（ルチノーのメスの ino）があれば、オスとしての読み方は重み 0（記録を捨てず、入力の誤りとも言わない）
        $luHen = $byColour['lutino']['female']['ino'];
        $unkHenMap = ['sire' => ['sex' => 'male', 'phenotype' => [], 'genotype' => []], 'dam' => ['sex' => 'female', 'phenotype' => [], 'genotype' => ['ino' => AgapornisLoci::wildGenotype('ino', 'female')]],
            'offspring' => [['sex' => 'unknown', 'phenotype' => [], 'genotype' => ['ino' => $luHen]]]];
        $fUnkChick = $fam($unkHenMap, 'offspring_0', 'ino');
        $fUnkSire = $fam($unkHenMap, 'sire', 'ino');
        $unkIssues = (new FamilyEstimatorV3())->estimate($unkHenMap, 'sire')['inputIssues'] ?? null;
        // 性別不明の子のホモ表記（オパーリンのオスの表記）はオスだけ。メスのホモ表記の読み替えは、メスと分かっている個体にだけ使う
        $opCock = $byColour['opaline_green']['male']['opaline']; $opHen = $byColour['opaline_green']['female']['opaline'];
        $fUnkCock = $fam(['sire' => ['sex' => 'male', 'phenotype' => [], 'genotype' => ['opaline' => $opCock]],
            'dam' => ['sex' => 'female', 'phenotype' => [], 'genotype' => ['opaline' => $opHen]],
            'offspring' => [['sex' => 'unknown', 'phenotype' => [], 'genotype' => ['opaline' => $opCock]]]], 'offspring_0', 'opaline');
        // 子がいない家系図で、対象のいない側の記録が矛盾している（野生型の父 × パイドの母 → パイドの子）: その座位は「矛盾」
        $gd = AgapornisLoci::genotypeData()['loci'];
        $mutOf = fn(string $l, string $g) => array_values(array_filter($gd[$l]['genotypes'][$g]['alleles'], fn($x) => $x !== AgapornisLoci::wildAllele($l)))[0];
        $pied = $byColour['pied_rec_green']['male']['pied_rec'];
        $piedSplit = $gd['pied_rec']['byAlleles'][AgapornisLoci::wildAllele('pied_rec') . '|' . $mutOf('pied_rec', $pied)];
        $gRec = fn(string $sx, string $g) => ['sex' => $sx, 'phenotype' => [], 'genotype' => ['pied_rec' => $g, AgapornisLoci::RECORD_UNKNOWN_LOCI => []]];
        $farMap = ['sire_sire_sire' => $gRec('male', AgapornisLoci::wildGenotype('pied_rec')), 'sire_sire_dam' => $gRec('female', $pied),
            'sire_sire' => $gRec('male', $pied), 'dam_sire' => $gRec('male', $piedSplit)];
        $famRow = function (array $fm, string $target, string $locus) {
            foreach ((new FamilyEstimatorV3())->estimate($fm, $target)['loci'] ?? [] as $l) if ($l['locusKey'] === $locus) return $l;
            return [];
        };
        $farBad = $famRow($farMap, 'dam_sire', 'pied_rec');
        $farOk = $famRow(array_diff_key($farMap, ['sire_sire_sire' => 1]), 'dam_sire', 'pied_rec');
        // 「不明」の一覧を持つ記録で、値の書かれていない座位（violet）は不明として羽色から読む: ダーク1因子かバイオレット1因子かの
        // 2通りのうち、バイオレットの読み方が野生型（グリーン）にならない
        $wa = fn(string $l) => AgapornisLoci::wildAllele($l);
        $dgRec = ['autosomal_1' => ['chr1' => ['dark' => $wa('dark'), 'parblue' => $wa('parblue')], 'chr2' => ['dark' => $wa('dark'), 'parblue' => $wa('parblue')]],
            'parblue' => AgapornisLoci::wildGenotype('parblue'), AgapornisLoci::RECORD_UNKNOWN_LOCI => ['dark']];
        $rAbsent = $calc->calculateOffspring(['f_mode' => 'fromdb', 'f_db_genotype' => json_encode($dgRec), 'f_db_baseColor' => 'darkgreen', 'm_mode' => 'genotype', 'no_filter' => 1]);
        $absentViolet = 0.0;
        foreach ($rAbsent['genotype'] ?? [] as $row) {
            $g = $calc->convertToGenotypeArrayV7($row['genotype']);
            if (empty($gd['violet']['genotypes'][$g['violet']]['wild'])) $absentViolet += $row['probability'];
        }
        // 伴性の「不明」の座位をホモで埋めても（ルチノー）、記録にあった残りの座位の相の確率（シナモンとオパーリンが同じ Z: 0.5 + 0.4）を保つ
        $cin = $mutOf('cinnamon', $byColour['cinnamon_green']['male']['cinnamon']); $inoA = $mutOf('ino', $byColour['lutino']['male']['ino']); $op = $mutOf('opaline', $opCock);
        $zh = fn(string $c, string $i, string $o) => ['cinnamon' => $c, 'ino' => $i, 'opaline' => $o];
        $w0 = $wa('cinnamon'); $w1 = $wa('ino'); $w2 = $wa('opaline');
        $pwRec = ['Z_linked' => ['Z1' => $zh($cin, $w1, $op), 'Z2' => $zh($w0, $inoA, $w2)], 'phase_known' => false, AgapornisLoci::RECORD_UNKNOWN_LOCI => ['ino'],
            AgapornisLoci::RECORD_PHASE_WEIGHTS => ['Z_linked' => [[$zh($cin, $w1, $op), $zh($w0, $inoA, $w2), 0.5], [$zh($cin, $inoA, $op), $zh($w0, $w1, $w2), 0.4],
                [$zh($cin, $w1, $w2), $zh($w0, $inoA, $op), 0.04], [$zh($cin, $inoA, $w2), $zh($w0, $w1, $op), 0.06]]]];
        $rPw = $calc->calculateOffspring(['f_mode' => 'fromdb', 'f_db_genotype' => json_encode($pwRec), 'f_db_baseColor' => 'lutino', 'm_mode' => 'genotype']);
        $pwAsm = array_values(array_filter($rPw['assumptions'] ?? [], fn($x) => in_array($x['code'], ['phase_estimated', 'phase_unknown'], true)));
        // 家族推定は、連鎖する組のハプロタイプにだけ書かれたアレルも読む（デモの個体・旧形式から移した記録の形）: ino のスプリットのオス（Z の片方に ino）と
        // グリーンのメスの息子は ++ か +ino（半々）で、パリッドのスプリットはありえない。Z が1本のメスの記録はヘミ接合として読む
        $storeSire = ['sex' => 'male', 'phenotype' => ['baseColor' => 'green'],
            'genotype' => ['Z_linked' => ['Z1' => $zh($w0, $inoA, $w2), 'Z2' => $zh($w0, $w1, $w2)]]];
        $storeHen = ['sex' => 'female', 'phenotype' => [], 'genotype' => ['Z_linked' => ['Z1' => $zh($w0, $inoA, $w2), 'Z2' => null]]];
        $fStoreSon = $fam(['sire' => $storeSire, 'dam' => $greenRec('female'), 'offspring' => [$greenRec('male')]], 'offspring_0', 'ino');
        $fStoreHen = $fam(['dam' => $storeHen], 'dam', 'ino');
        $inoSplit = $gd['ino']['byAlleles'][$w1 . '|' . $inoA];
        // 家族推定はバイオレットの因子の数を見た目で読む: 1因子の色は Vv、2因子（DF）の色は VV。DF バイオレットアクア × アクアからアクアの子は矛盾。
        // グリーン系のバイオレット1因子のダークグリーンだけは、2因子のグリーンと紛れるので Vv か VV
        $colRec = fn(string $sx, string $c) => ['sex' => $sx, 'phenotype' => ['baseColor' => $c], 'genotype' => []];
        $vSF = $byColour['violet_aqua']['male']['violet']; $vDF = $byColour['df_violet_aqua']['male']['violet'];
        $fVioSF = $fam(['sire' => $colRec('male', 'violet_aqua')], 'sire', 'violet');
        $fVioDF = $fam(['sire' => $colRec('male', 'df_violet_aqua')], 'sire', 'violet');
        $vioBad = $famRow(['sire' => $colRec('male', 'df_violet_aqua'), 'dam' => $colRec('female', 'aqua'), 'offspring' => [$colRec('male', 'aqua')]], 'sire', 'violet');
        $fVioLook = $fam(['sire' => $colRec('male', 'violet_darkgreen')], 'sire', 'violet');
        // ダークグリーンに見える個体は「ダーク1因子・バイオレット無し」か「ダーク無し・バイオレット1因子」のどちらか（2座位にまたがる観察）。
        // 家族推定は2座位を1組で推定する: 単独なら半々、両親が dd・vv なら矛盾、両親がバイオレット無しならダーク1因子、両親がダーク無しならバイオレット1因子
        $wD = AgapornisLoci::wildGenotype('dark'); $wV = AgapornisLoci::wildGenotype('violet');
        $dSF = $byColour['darkgreen']['male']['dark'];
        $dvRec = fn(string $sx, array $g) => ['sex' => $sx, 'phenotype' => [], 'genotype' => $g + [AgapornisLoci::RECORD_UNKNOWN_LOCI => []]];
        $dgSon = $colRec('male', 'darkgreen');
        $jAloneD = $fam(['sire' => $dgSon], 'sire', 'dark'); $jAloneV = $fam(['sire' => $dgSon], 'sire', 'violet');
        $jBad = $famRow(['sire' => $dvRec('male', ['dark' => $wD, 'violet' => $wV]), 'dam' => $dvRec('female', ['dark' => $wD, 'violet' => $wV]), 'offspring' => [$dgSon]], 'offspring_0', 'dark');
        $jNoViolet = $fam(['sire' => $dvRec('male', ['violet' => $wV]), 'dam' => $dvRec('female', ['violet' => $wV]), 'offspring' => [$dgSon]], 'offspring_0', 'dark');
        $jNoDark = $fam(['sire' => $dvRec('male', ['dark' => $wD]), 'dam' => $dvRec('female', ['dark' => $wD]), 'offspring' => [$dgSon]], 'offspring_0', 'violet');
        // 性別不明の子の性別は座位をまたいで1つ: 父が ino とオパーリンのスプリット、母がグリーンで、性別不明のルチノーの子は娘。
        // だからオパーリン座位もメスの遺伝子型（オパーリンが出ていないので野生型のヘミ接合）で、オスの遺伝子型は残らない
        $opSplit = $gd['opaline']['byAlleles'][$w2 . '|' . $op];
        $sexMap = ['sire' => ['sex' => 'male', 'phenotype' => [], 'genotype' => ['ino' => $inoSplit, 'opaline' => $opSplit]], 'dam' => $greenRec('female'),
            'offspring' => [['sex' => 'unknown', 'phenotype' => ['baseColor' => 'lutino'], 'genotype' => []]]];
        $fSexOp = $fam($sexMap, 'offspring_0', 'opaline');
        // 丸めで「確実」に見せない: グリーンのオス × アクアのメスにグリーンの子 13 羽。父が ++ の確率は 99.951% で、+aq・+tq も残る。
        // 候補は3つとも載り、一番の候補は 100 にならず、未確定の座位の一覧に残る
        $r13 = (new FamilyEstimatorV3())->estimate(['sire' => $greenRec('male'), 'dam' => $aqRec('female'), 'offspring' => array_fill(0, 13, $greenRec('male'))], 'sire');
        $r13pb = array_values(array_filter($r13['loci'] ?? [], fn($l) => $l['locusKey'] === 'parblue'))[0] ?? [];
        // ユーメラニン変異の組み合わせの色（ドミナントパイド＋シナモン）: 色名に出ていないユーメラニン変異の座位（ino）は、見た目からの推定も家族推定も
        // 「出ていない」と読む（2つの推定が同じ個体で食い違わない。読まないのは、色名に出ている変異の座位だけ）
        $euEst = (new GenotypeEstimator())->estimate('female', 'pied_dom_cinnamon_green', 'none');
        $euIno = array_values(array_filter($euEst['loci'] ?? [], fn($l) => $l['locusKey'] === 'ino'))[0] ?? [];
        $euFam = $fam(['dam' => $colRec('female', 'pied_dom_cinnamon_green')], 'dam', 'ino');
        // 相の推定（phasePosterior）の3件:
        // (a) この個体の「不明」の座位は照合に使わない: シナモンとオパーリンのスプリットで ino が不明のオスに、グリーンのメスとのルチノーの娘。
        //     娘の Z はシナモン・オパーリンとも野生型なので、同じ Z に乗る並べ方（組換えなしで 0.335）が、別の Z に乗る並べ方（0.165）の約2倍 → 0.67 / 0.33
        // (b) 性別不明の子は息子・娘の両方で読む: ino とシナモンのスプリットのオスに、グリーンのメスとの性別不明のルチノーの子（娘でしかありえない）→ 0.03 / 0.97
        // (c) 親の記録にある「推定した並べ方の確率」は使わない（この個体から推定された確率かもしれず、同じ証拠を二重に数える）
        $cinSplit = $gd['cinnamon']['byAlleles'][$w0 . '|' . $cin];
        $phProbs = function (array $post, string $group) { $p = array_column($post[$group]['arrangements'] ?? [], 'probability'); rsort($p); return $p; };
        $phBirdA = ['sex' => 'male', 'phenotype' => ['baseColor' => 'green'], 'genotype' => ['cinnamon' => $cinSplit, 'opaline' => $opSplit, $key => ['ino']]];
        $lutDau = ['sex' => 'female', 'phenotype' => ['baseColor' => 'lutino'], 'genotype' => [$key => array_keys(AgapornisLoci::LOCI)]];
        $phA = $phProbs($calc->phasePosterior(...kinOf($phBirdA, null, null, [['bird' => $lutDau, 'mate' => $greenRec('female')]])), 'Z_linked');
        // (a') 親の側も同じ: 父が ino のホモで、シナモンとオパーリンが別々の Z にあり（相は確定）、母がグリーン。この個体の母由来の Z は野生型だけなので、
        //      シナモンとオパーリンは父由来の同じ Z に乗っている（もう一方の並べ方はありえない）→ 1 / 0。この個体の ino（不明）は照合しない
        $phSireA = ['sex' => 'male', 'phenotype' => ['baseColor' => 'lutino'], 'genotype' => ['Z_linked' => ['Z1' => $zh($cin, $inoA, $w2), 'Z2' => $zh($w0, $inoA, $op)], 'phase_known' => true, $key => []]];
        $phA2 = $phProbs($calc->phasePosterior(...kinOf($phBirdA, $phSireA, $greenRec('female'))), 'Z_linked');
        $phBirdB = ['sex' => 'male', 'phenotype' => ['baseColor' => 'green'], 'genotype' => ['cinnamon' => $cinSplit, 'ino' => $inoSplit, 'opaline' => AgapornisLoci::wildGenotype('opaline'), $key => []]];
        $lutUnk = ['sex' => 'unknown', 'phenotype' => ['baseColor' => 'lutino'], 'genotype' => [$key => array_keys(AgapornisLoci::LOCI)]];
        $phB = $phProbs($calc->phasePosterior(...kinOf($phBirdB, null, null, [['bird' => $lutUnk, 'mate' => $greenRec('female')]])), 'Z_linked');
        $phBf = $phProbs($calc->phasePosterior(...kinOf($phBirdB, null, null, [['bird' => ['sex' => 'female'] + $lutUnk, 'mate' => $greenRec('female')]])), 'Z_linked');
        $dAl = $mutOf('dark', $dSF); $dW = $wa('dark'); $pW = $wa('parblue');
        $a1 = fn(string $d, string $p) => ['dark' => $d, 'parblue' => $p];
        $phX = ['sex' => 'male', 'phenotype' => ['baseColor' => 'darkgreen'], 'genotype' => ['dark' => $dSF, 'parblue' => $pbSplit, 'violet' => $wV, $key => []]];
        $phS = ['sex' => 'male', 'phenotype' => ['baseColor' => 'darkgreen'], 'genotype' => ['dark' => $dSF, 'parblue' => $pbSplit, 'violet' => $wV, $key => []]];
        $phSw = $phS; $phSw['genotype'][AgapornisLoci::RECORD_PHASE_WEIGHTS] = ['autosomal_1' => [[$a1($dAl, $aq), $a1($dW, $pW), 0.95], [$a1($dAl, $pW), $a1($dW, $aq), 0.05]]];
        $phM = ['sex' => 'female', 'phenotype' => ['baseColor' => 'darkgreen'], 'genotype' => ['autosomal_1' => ['chr1' => $a1($dAl, $aq), 'chr2' => $a1($dW, $pW)],
            'phase_known_autosomal_1' => true, 'violet' => $wV, $key => []]];
        $phC0 = $phProbs($calc->phasePosterior(...kinOf($phX, $phS, $phM)), 'autosomal_1');
        $phC1 = $phProbs($calc->phasePosterior(...kinOf($phX, $phSw, $phM)), 'autosomal_1');
        // ダークが「不明」でも、羽色と合う濃さの申告があれば、それがダークの値。交配計算の登録の親は、濃さの欄を持たない（登録した記録は、申告をダークの値にしてある）ので、紛れの2通りを平均して申告する
        $allUnknown = [$key => array_keys(AgapornisLoci::LOCI)];
        $rSf = $calc->calculateOffspring(['f_mode' => 'fromdb', 'f_db_genotype' => json_encode($allUnknown), 'f_db_baseColor' => 'darkgreen', 'm_mode' => 'genotype', 'no_filter' => 1]);
        $sfCodes = array_column($rSf['assumptions'] ?? [], 'code');
        $fSf = $fam(['sire' => ['sex' => 'male', 'phenotype' => ['baseColor' => 'darkgreen', 'darkness' => 'sf'], 'genotype' => $allUnknown]], 'sire', 'dark');
        $fSfStated = $fam(['sire' => ['sex' => 'male', 'phenotype' => ['baseColor' => 'darkgreen', 'darkness' => 'sf'], 'genotype' => [$key => []]]], 'sire', 'dark');
        // 羽色入力の前提の申告: ドミナントパイド（1因子と2因子が同じ見た目）は1因子として計算し、そう申告する。INO の色のバイオレットは「無し」として計算し、そう申告する。
        // どちらでもない色（アクア）には、どちらの申告も付かない
        $asmOf = fn(string $colour) => array_column($calc->calculateOffspring(['f_mode' => 'phenotype', 'f_baseColor' => $colour, 'm_mode' => 'genotype'])['assumptions'] ?? [], null, 'code');
        $asmPied = $asmOf('pied_dom_green'); $asmCream = $asmOf('creamino'); $asmAqua = $asmOf('aqua');
        $asmTexts = true;
        foreach (array_keys($GLOBALS['translations'] ?? []) as $lg) {
            foreach (['calc_dominant_single_factor', 'calc_violet_unknown'] as $tk) if (empty($GLOBALS['translations'][$lg][$tk])) $asmTexts = false;
        }
        $f2 = $fam(['offspring' => [$greenRec('male'), $aqRec('male')]], 'offspring_0', 'parblue');
        $f2b = $fam(['offspring' => [$greenRec('male')]], 'offspring_0', 'parblue');
        $f3 = $fam(['sire' => $greenRec('male'), 'sire_sire_sire' => $aqRec('male'), 'sire_sire_dam' => $aqRec('female')], 'sire', 'parblue');
        // 創始個体（曾祖父母）そのものの推定には事前分布（ハーディー・ワインベルグ比、ヘテロは 2 倍）が直接出る:
        // 緑のオスだけなら ++ 1/9 : +tq 2/9 : +aq 2/9 → 20 / 40 / 40。空欄を遡る下の世代では、等しい頻度の事前分布の誤りは配偶子で消えて見えない
        $f4 = $fam(['sire_sire_sire' => $greenRec('male')], 'sire_sire_sire', 'parblue');
        // バイオレットが決まらない個体（オリーブ: ただのグリーンと違い、バイオレットが無いとは言い切らない）
        $tb = (new FamilyEstimatorV3())->estimate(['sire' => ['sex' => 'male', 'phenotype' => ['baseColor' => 'olive'], 'genotype' => []]], 'sire')['testBreedings'] ?? [];
        $tbViolet = array_values(array_filter($tb, fn($t) => $t['loci'][0] === 'violet'))[0]['recommendationKey'] ?? '';
        // 文言は辞書の項目名で返り、全言語の辞書にある（以前は日本語の文をそのまま返し、どの言語でも日本語で表示されていた）
        $tbKeysOk = $tb !== [] && !array_filter($tb, function ($t) {
            foreach (['recommendationKey', 'expectedResultKey'] as $f) {
                if (!isset($t[$f])) return true;
                if (!inAllLanguages($t[$f])) return true;
            }
            return isset($t['recommendation']) || isset($t['expectedResult']);
        });
        // 6. 読めない表記（無効な文字列・文字列でない値）は、色を決めない（野生型のグリーンにしない）
        $badColour = AgapornisLoci::findColorKey(['parblue' => 'garbage']) === null && AgapornisLoci::findColorKey(['parblue' => ['x']]) === null
            && AgapornisLoci::findColorKey(['parblue' => $byColour['aqua']['male']['parblue']]) === 'aqua';
        // 7. スプリットの欄: 優性（Pi+）はスプリットでない、パーブルーの +aq はスプリット。スプリット候補はホモで発現している座位には出さない
        $splitsOf = function (array $in) use ($calc) { $o = []; foreach ($calc->calculateOffspring($in)['phenotype'] ?? [] as $p) $o = array_merge($o, $p['splits'] ?? []); return array_values(array_unique($o)); };
        $pidomSplits = $splitsOf(['f_pied_dom' => $byColour['pied_dom_green']['male']['pied_dom']]);
        $aqSplits = $splitsOf(['f_parblue' => $byColour['aqua']['male']['parblue']]);
        $poss = fn(string $c) => array_column((new GenotypeEstimator())->estimate('male', $c, 'none', false)['splitPossibilities'], 'allele');
        // 8. ALBS: 区分表に区分のあるグリーン系のバイオレット1因子は ALBS 名を持ち、その区分に入る。エッジド・2因子は AOC のまま
        $albsClass = fn(string $key): ?string => ($name = AgapornisLoci::colours()[$key]['albs']) === null ? null : inner('AgapornisLoci', 'albsClass')($name);
        $albsOk = $albsClass('violet_green') === 'Violet Green - All' && $albsClass('violet_pied_dom_darkgreen') === 'Pied Violet Green - All'
            && $albsClass('opaline_violet_olive') === 'Opaline Violet Green - All'
            && $albsClass('violet_edged_green') === null && $albsClass('df_violet_green') === null;
        // 10. 色名: 定義の名前と generateColorName の名前が、全色で同じ語順（ALBS の出陳名の語順。Violet Edged・Dominant Pied Cinnamon など）
        $nameDiff = [];
        foreach (AgapornisLoci::colours() as $ck => $def) {
            $g = $byColour[$ck]['male'];
            if (inner('AgapornisLoci', 'generateColorName')($g)['en'] !== $def['en'] || inner('AgapornisLoci', 'generateColorName')($g)['ja'] !== $def['ja']) $nameDiff[] = $ck;
        }
        $checks = [
            'colour names: every definition has the same word order as the generated name' => $nameDiff === [],
            'ALBS: single-factor violet green colours have the ALBS classes the list has' => $albsOk,
            'offspring splits: dominant pied is not a split, a parblue split is listed' => $pidomSplits === [] && $aqSplits === [$aq],
            'split possibilities: none at a locus the bird shows as homozygous (lutino, aqua, edged)' =>
                !array_intersect($poss('lutino'), AgapornisLoci::splitGenotype('ino', $byColour['pallid_green']['male']['ino']))
                && !in_array($aq, $poss('aqua'), true) && !in_array('Ed', $poss('edged_green'), true) && in_array('Ed', $poss('green'), true),
            'colour lookup: an unreadable genotype gives no colour (not green)' => $badColour,
            'family: unknown-sex chick of two aqua parents is aqua for certain' => ($f1[$aqaq] ?? 0) == 100,
            'family: unknown-sex chick of two lutinos: lutino cock or hen, half each' => count($f1z) === 2 && abs(array_sum($f1z) - 100) < 0.2 && min($f1z) == 50,
            'family: an unknown-sex chick recorded with a hen-only genotype is a hen (no warning; the sire carries ino)' =>
                $fUnkChick == [$luHen => 100] && $unkIssues === []
                && count($fUnkSire) === 3 && abs(array_sum($fUnkSire) - 100) < 0.2
                && !array_filter(array_keys($fUnkSire), fn($g) => !in_array('ino', AgapornisLoci::genotypeData()['loci']['ino']['genotypes'][$g]['alleles'], true)),
            'family: an unknown-sex chick recorded in two-allele notation is a cock (not also read as a hen)' => $fUnkCock == [$opCock => 100],
            'family: a contradiction on the side of the pedigree away from the target is reported (no offspring)' =>
                !empty($farBad['inconsistent']) && empty($farOk['inconsistent']) && ($farOk['topGenotype'] ?? null) === $piedSplit,
            'record: a locus missing from a record with an unknown list is unknown, not wild (violet reading keeps violet chicks: 25%)' =>
                abs($absentViolet - 0.25) < 1e-9 && in_array('dark_or_violet', array_column($rAbsent['assumptions'] ?? [], 'code'), true),
            'record: filling an unknown Z locus as homozygous keeps the recorded phase probability of the other loci (90%)' =>
                count($pwAsm) === 1 && $pwAsm[0]['code'] === 'phase_estimated' && abs($pwAsm[0]['value'] - 90) < 1e-9,
            'family: alleles written only in the haplotype store are read (split-ino sire: son is wild or split ino, never split pallid; a one-Z hen is hemizygous)' =>
                $fStoreSon == [AgapornisLoci::wildGenotype('ino') => 50, $inoSplit => 50] && $fStoreHen == [$luHen => 100],
            'family: the number of violet factors is read from the colour (SF = one, DF = two; a DF sire with a non-violet chick is a contradiction; the look-alike keeps both)' =>
                $fVioSF == [$vSF => 100] && $fVioDF == [$vDF => 100] && !empty($vioBad['inconsistent'])
                && count($fVioLook) === 2 && isset($fVioLook[$vSF], $fVioLook[$vDF]),
            'family: a dark-green look is one dark factor OR one violet factor, inferred jointly (alone 50/50; dd vv parents contradict; vv parents give Dd; dd parents give Vv)' =>
                $jAloneD == [$wD => 50, $dSF => 50] && $jAloneV == [$wV => 50, $vSF => 50] && !empty($jBad['inconsistent'])
                && $jNoViolet == [$dSF => 100] && $jNoDark == [$vSF => 100],
            'family: the sex of an unknown-sex chick is one across loci (a lutino chick of a split sire and a green dam is a hen at the opaline locus too)' =>
                $fSexOp == [AgapornisLoci::wildGenotype('opaline', 'female') => 100],
            'family: rounding never shows a possible genotype as impossible or a likely one as certain (13 green chicks: three candidates, top below 100, still undetermined)' =>
                count($r13pb['candidates'] ?? []) === 3 && ($r13pb['topPercent'] ?? 100) < 100 && min(array_column($r13pb['candidates'] ?? [], 'exactPercent')) > 0
                && $r13['confidence']['allLociText'] !== '100.0',
            'family: in a eumelanin-combination colour a eumelanin locus the colour name does not show is read as not expressed (agrees with the estimator: a pied cinnamon hen is not INO)' =>
                ($euIno['standing'] ?? null) === 'sure' && $euFam == [AgapornisLoci::wildGenotype('ino', 'female') => 100],
            'phase: the bird\'s own unknown loci are not matched against relatives (split cin/op cock, ino unknown, lutino daughter: 0.67 / 0.33)' =>
                count($phA) === 2 && abs($phA[0] - 0.67) < 1e-9 && abs($phA[1] - 0.33) < 1e-9,
            'phase: nor against the parents (sire homozygous ino with cin and op on different Z, green dam: cin and op are on the same Z for certain)' =>
                count($phA2) === 2 && abs($phA2[0] - 1) < 1e-9 && abs($phA2[1]) < 1e-9,
            'phase: a chick of unknown sex is read as a son and as a daughter (lutino chick of a split cock and a green hen: 0.97 / 0.03, same as a daughter)' =>
                count($phB) === 2 && abs($phB[0] - 0.97) < 1e-9 && count($phBf) === 2 && abs($phB[0] - $phBf[0]) < 1e-12 && abs($phB[1] - $phBf[1]) < 1e-12,
            'phase: a relative\'s estimated phase probabilities are not used as evidence (no double counting)' =>
                count($phC0) === 2 && $phC0[0] > 0.5 && $phC0[0] < 1 && $phC0 == $phC1,
            'record: when the dark genotype is recorded, a darkness statement that says otherwise is not read; only an unknown value lets it count' =>
                array_map(fn($g) => GeneticsCalculator::lookOf($g, ['baseColor' => 'lutino', 'darkness' => 'df']), [['dark' => 'Dd'], [AgapornisLoci::RECORD_UNKNOWN_LOCI => ['dark']]]) === [['baseColor' => 'lutino'], ['baseColor' => 'lutino', 'darkness' => 'df']],
            'record: a darkness field on a bird whose dark locus is recorded as unknown counts as the breeder\'s statement wherever the record is read' =>
                in_array('dark_or_violet', $sfCodes, true) && $fSf == [$dSF => 100] && $fSfStated == [$dSF => 100],
            'calculator: colour input declares what the look cannot tell (dominant pied computed as one factor; violet of an INO bird computed as absent), in every language' =>
                ($asmPied['dominant_single_factor']['loci'] ?? null) === ['pied_dom'] && isset($asmCream['violet_unknown'])
                && !isset($asmAqua['dominant_single_factor']) && !isset($asmAqua['violet_unknown']) && !isset($asmPied['violet_unknown']) && $asmTexts,
            'family: a full sibling counts even when both parents are blank' => $f2 != $f2b,
            'family: great-grandparents count across a blank grandparent (sire split aqua for certain)' => count($f3) === 1 && abs((array_values($f3)[0] ?? 0) - 100) < 1e-9,
            'family: a founder (great-grandparent) alone gets the Hardy-Weinberg prior (green: 20 / 40 / 40)' => count($f4) === 3 && min($f4) == 20 && max($f4) == 40,
            'family: test breeding for a dominant locus is with a non-expressing bird' => $tbViolet === 'tb_dominant_violet',
            'family: test breeding text is a dictionary key in every language (not Japanese text)' => $tbKeysOk,
            'planner: the look-alike test used by plans agrees with the calculator\'s for every colour' => $lookAgree && $nLook > 0,
            'planner: a pairing whose parent cannot be told by look (dark green: one dark factor or one violet factor) carries a caution, in every language' =>
                $cautionOk && $nCaution >= 1 && $nPlain >= 1 && $cautionLangs,
            'planner: in every plan and every generation, a pairing has a caution exactly when entering its parents by look changes the offspring (' . implode('; ', array_slice($allBad, 0, 3)) . ')' =>
                $allOk && $nAllCaution >= 50 && $nAllPlain >= 50 && $nMulti >= 50 && count($pairDiffers) >= 30,
            'planner: the DF violet green pairing produces DF violet green (25%)' => abs($planHits['df_violet_green'][0] - 0.25) < 1e-9,
            'planner: seagreen from turquoise x aqua in one generation (100%, as stated)' => abs($planHits['seagreen'][0] - 1) < 1e-9
                && abs($planHits['seagreen'][1] - 1) < 1e-9 && $planHits['seagreen'][2] === 1,
            'planner: olive from dark green x dark green (25%)' => abs($planHits['olive'][0] - 0.25) < 1e-9,
            'phase posterior: a dark-or-violet chick says nothing about the phase (0.5 / 0.5)' => count($probs) === 2 && abs($probs[0] - 0.5) < 1e-9,
            'aqua-dark record with haplotypes, dark unknown, x aqua: all chicks aqua, half dark' => abs($aquaKids - 1) < 1e-12 && abs($darkKids - 0.5) < 1e-12,
            'opaline cock whose haplotypes omit opaline: filled from the recorded genotype (all daughters opaline)' => !$codes($r2) && abs($opKids - 0.5) < 1e-12,
            'haplotypes and per-locus genotype disagree: an error, not a silent choice' => in_array('invalid_haplotype', $codes($r3), true),
            'a non-string genotype value: an error, not wild type' => in_array('invalid_genotype', $codes($r4), true),
        ];
        $failed = array_keys(array_filter($checks, fn($v) => !$v));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) : count($checks) . ' checks OK'];
    });

    // Test 22-7: 確信度は表現型から判別できる度合いを反映する
    // 組の評価（PairEvaluator）と繁殖計画（BreedingPlan）: 期待値は手で出した値
    $byColour = AgapornisLoci::genotypeData()['byColor'];
    $bad = fn(array $cases) => (fn($ng) => [!$ng, $ng ? implode(' / ', $ng) : count($cases) . ' cases'])(array_keys(array_filter($cases, fn($ok) => $ok !== true)));
    $bird = fn(string $id, string $sex, string $colour = 'green', array $more = []) => $more + ['id' => $id, 'sex' => $sex, 'pedigree' => [], 'inbreedingGen' => 0,
        'observed' => ['baseColor' => $colour], 'genotype' => $byColour[$colour][$sex]];
    $of = fn(?string $sire, ?string $dam, array $more = []) => ['pedigree' => ['sire' => $sire, 'dam' => $dam] + $more];
    $reg('PairEvaluator: inbreeding coefficients worked out by hand', function () use ($bad, $bird, $of) {
        $f = function (array $a, array $b, array $birds = []) { $all = eachBird([$a, $b, ...$birds]); return inner(new PairEvaluator(array_slice($all, 2)), 'inbreeding')($all[0], $all[1]); };
        $m = fn(string $id, array $p = []) => $bird($id, 'male', 'green', $p); $w = fn(string $id, array $p = []) => $bird($id, 'female', 'green', $p);
        $reg = [$m('g1'), $w('g2'), $m('p1', $of('g1', 'g2')), $w('p2', $of('g1', 'g2')), $m('k1', $of('p1', 'p2')), $w('k2', $of('p1', 'p2')), $m('q', $of('g1', 'z')), $m('10', $of('g1', 'g2')), $w('11', $of('10', 'g2'))];
        $e = new PairEvaluator($reg); $at = array_column($reg, null, 'id');
        return $bad([
            '他人 0' => $f($m('a', $of('1', '2')), $w('b', $of('3', '4'))) === 0.0,
            '半兄妹 1/8' => $f($m('a', $of('x', 'y')), $w('b', $of('x', 'z'))) === 0.125,
            '全兄妹 1/4' => $f($m('a', $of('x', 'y')), $w('b', $of('x', 'y'))) === 0.25,
            '父と娘 1/4' => $f($m('a'), $w('b', $of('a', 'y'))) === 0.25,
            '祖父と孫娘 1/8' => $f($m('a'), $w('b', $of(null, null, ['sire_sire' => 'a']))) === 0.125,
            'おじと姪 1/8' => $f($m('a', $of('x', 'y')), $w('b', $of('c', 'd', ['sire_sire' => 'x', 'sire_dam' => 'y']))) === 0.125,
            'いとこ 1/16' => $f($m('a', $of('c', 'd', ['sire_sire' => 'x', 'sire_dam' => 'y'])), $w('b', $of('e', 'h', ['dam_sire' => 'x', 'dam_dam' => 'y']))) === 0.0625,
            '全兄妹の子どうし 3/8' => inner($e, 'inbreeding')($at['k1'], $at['k2']) === 0.375 && $e->inbreedingOf('k1', 'k2') === 0.375,
            '近交した父と娘 (1+1/4)/4' => $f($at['k1'], $w('b', $of('k1', 'n')), $reg) === 0.3125,
            '登録の記録が、子の血統欄の古い写しより優先' => $f($m('a', $of('p1', 'n1', ['sire_sire' => 'old'])), $w('b', $of('old', 'n2')), $reg) === 0.0,
            '数字だけの番号' => $e->inbreedingOf('10', '11') === 0.375,
            '番号の無い2羽は別の個体' => $f(['sex' => 'male'], ['sex' => 'female']) === 0.0,
            '番号だけを渡しても登録の血統を使う' => inner($e, 'inbreeding')(['id' => 'p1'], ['id' => 'p2']) === 0.25,
            '不明な父どうしは別の個体' => $f($m('a', $of(null, null, ['sire_sire' => 'x'])), $w('b', $of(null, null, ['sire_sire' => 'x']))) === 0.03125,
            '同じ組の子どうし 1/4' => $e->offspringInbreeding(['g1', 'g2'], ['g1', 'g2']) === 0.25,
            '父だけ同じ2組の子どうし 1/8' => $e->offspringInbreeding(['g1', 'g2'], ['g1', 'nn']) === 0.125,
            '不明な父を持つ個体が入る2組の子どうし 1/128' => (new PairEvaluator(eachBird([$m('a', $of(null, null, ['sire_sire' => 'x'])), $w('b', $of(null, null, ['sire_sire' => 'x'])), $m('v', $of(null, null, ['sire_sire' => 'y']))])))->offspringInbreeding(['a', 'u'], ['v', 'b']) === 0.0078125,
            '壊れた記録・番号の無い記録が混じっても、後ろの記録を読む' => (new PairEvaluator(['x', ['sex' => 'male'], ['id' => ['x']], ...$reg]))->inbreedingOf('p1', 'p2') === 0.25,
            '空の番号・番号でない値は、共通の親と数えない' => $f($m('a', $of('', '')), $w('b', $of('', ''))) === 0.0 && $f($m('a', ['pedigree' => ['sire' => ['q']]]), $w('b', ['pedigree' => ['sire' => ['q']]])) === 0.0,
            '不明だった父が、もう一方の血統欄で分かる 3/16' => $f($m('a', $of('p', null, ['sire_sire_sire' => 'x'])), $w('b', $of('p', 'q', ['sire_sire' => 'q']))) === 0.1875,
            '名前の分からない父が、同じ1羽だと分かっている 1/8' => inner(new PairEvaluator([['id' => 'u', 'pedigree' => ['sire' => 'g'], 'blank' => true]]), 'inbreeding')($m('a', $of('u', 'y')), $w('b', $of('u', 'z'))) === 0.125,
            '2組の子: 全兄妹を親に持つ 3/8' => $e->offspringInbreeding(['p1', 'p2'], ['p1', 'p2']) === 0.375,
        ]);
    });
    $reg('PairEvaluator: which pairs are allowed', function () use ($bad, $bird, $of) {
        $e = new PairEvaluator();
        $v = function (array $a, array $b, bool $plan = true) { $all = eachBird([$a, $b]); $r = (new PairEvaluator(array_slice($all, 2)))->evaluate($all[0], $all[1], $plan)['validation']; return ($r['stop'] ? $r['type'] : 'ok') . ':' . $r['rule']; };
        $stop = fn(array $a, array $b, bool $plan) => $e->evaluate($a, $b, $plan)['validation']['stop']; $each = [$bird('a', 'male', 'green', $of(null, 'b')), $bird('b', 'female', 'green', $of('a', null))];
        $m = $bird('a', 'male'); $w = $bird('b', 'female'); $half = [$bird('a', 'male', 'green', $of('x', 'y')), $bird('b', 'female', 'green', $of('x', 'z'))];
        return $bad([
            '他人' => $v($m, $w) === 'ok:', '父が雌' => $v($bird('c', 'female'), $w) === 'fact:sex_male', '両側に同じ1羽' => $v($w, $w) === 'fact:same_bird', '母が雄' => $v($m, $bird('b', 'male')) === 'fact:sex_female',
            '同じ個体' => $v($m, $bird('a', 'female')) === 'fact:same_bird', '番号の無い2羽' => $v(['sex' => 'male'], ['sex' => 'female']) === 'ok:',
            '互いが祖先' => $v($bird('a', 'male', 'green', $of(null, 'b')), $bird('b', 'female', 'green', $of('a', null))) === 'fact:pedigree_conflict',
            '互いが祖先の組も、計画では止め、記録では確かめる' => $stop(...[...$each, true]) === 'refuse' && $stop(...[...$each, false]) === 'confirm',
            '世代数の範囲外・小数は、丸めずに断る' => array_map(function ($gen) use ($v, $bird, $w) { try { return $v($bird('a', 'male', 'green', ['inbreedingGen' => $gen]), $w); } catch (InvalidArgumentException $x) { return 'refused'; } }, [10, 11, -1, 1.5]) === ['ok:', 'refused', 'refused', 'refused'],
            '事実の記録では断らず、確かめる。計画では断る' => $stop($m, $bird('b', 'female', 'green', $of('a', null)), false) === 'confirm' && $stop($m, $bird('b', 'female', 'green', $of('a', null)), true) === 'refuse',
            '父と娘' => $v($m, $bird('b', 'female', 'green', $of('a', null)), false) === 'absolute:danger',
            '母と息子' => $v($bird('a', 'male', 'green', $of(null, 'b')), $w, false) === 'absolute:danger',
            '全兄妹' => $v($bird('a', 'male', 'green', $of('x', 'y')), $bird('b', 'female', 'green', $of('x', 'y')), false) === 'absolute:danger',
            '半兄妹は計画では止める' => $v(...$half) === 'ethics:warning', '半兄妹は記録では知らせるだけ' => $v(...[...$half, false]) === 'ok:warning',
            'いとこ（1/16）' => $v($bird('a', 'male', 'green', $of('c', 'd', ['sire_sire' => 'x', 'sire_dam' => 'y'])), $bird('b', 'female', 'green', $of('e', 'h', ['sire_sire' => 'x', 'sire_dam' => 'y']))) === 'ok:',
        ]);
    });
    $reg('PairEvaluator: health rules (lineage limits, dark DF, inbreeding, splits)', function () use ($bad, $bird) {
        $health = function (array $a, array $b, float $f) { $e = new PairEvaluator([$a, $b]); return PairEvaluator::judge($e->traits($a), $e->traits($b), $f); };   // evaluate と同じ道で、近交係数だけを与える
        $h = function (string $c1, string $c2, int $gen, float $f = 0.0) use ($bird, $health) {
            $r = $health($bird('a', 'male', $c1, ['inbreedingGen' => $gen]), $bird('b', 'female', $c2), $f);
            $list = fn(bool $barred) => implode(',', array_map(fn($x) => $x['rule'] . '/' . $x['severity'] . (isset($x['lineage']) ? '/' . $x['lineage'] . ($x['colour'] ?? '') : ''), array_filter($r['items'], fn($x) => ($x['severity'] === 'critical') === $barred)));
            return ($r['canBreed'] ? '' : 'NO ') . $r['riskLevel'] . '|' . $list(true) . '|' . $list(false);
        };
        $none = fn(string $c, string $sex) => $bird('u', $sex, $c, ['genotype' => [AgapornisLoci::RECORD_UNKNOWN_LOCI => array_keys(AgapornisLoci::LOCI)]]);
        $split = $bird('s', 'male', 'green', ['genotype' => ['parblue' => '+aq', 'dilute' => '+dil', 'edged' => '+ed']]);
        $splitHen = ['sex' => 'female'] + $split;
        $many = $health($split, $splitHen, 0.0);
        return $bad([
            '野生型' => $h('green', 'green', 0) === 'safe||',
            'INO 1世代目' => $h('lutino', 'lutino', 0) === 'safe||',
            'INO 上限' => $h('lutino', 'lutino', 1) === 'high||lineage_limit/high/inolutino',
            'INO 上限超え' => $h('lutino', 'creamino', 2) === 'NO critical|lineage_exceeded/critical/inocreamino|',
            'INO × 野生型' => $h('lutino', 'green', 2) === 'safe||',
            'パリッド上限超え' => explode('|', $h('pallid_green', 'pallid_green', 2))[1] === 'lineage_exceeded/critical/pallid',
            'ファロー（別の座位どうしも同じ系統）' => explode('|', $h('fallow_pale_green', 'fallow_bronze_green', 2))[1] === 'lineage_exceeded/critical/fallow',
            'INO と パリッドは別の系統' => $h('lutino', 'pallid_green', 2) === 'safe||',
            'オリーブどうし' => $h('olive', 'olive', 0) === 'moderate||double_factor/moderate',
            '項目は重い順（規則の順ではない）' => $h('olive', 'olive', 0, 0.125) === 'high||f_high/high,double_factor/moderate',
            'オリーブ × ダークグリーン' => $h('olive', 'darkgreen', 0) === 'safe||',
            'F の区切り' => array_map(fn($f) => $h('green', 'green', 0, $f), [0.0624, 0.0625, 0.125, 0.25]) === ['safe||', 'moderate||f_moderate/moderate', 'high||f_high/high', 'NO critical|f_critical/critical|'],
            '規則の重さは、どれも一覧（SEVERITIES）にある' => !array_diff(array_merge(array_keys(AgapornisLoci::HEALTH_RULES['inbreeding']), array_column(AgapornisLoci::HEALTH_RULES['lineages'], 'at'),
                array_column(AgapornisLoci::HEALTH_RULES['lineages'], 'over'), [AgapornisLoci::HEALTH_RULES['general']['at']]), AgapornisLoci::SEVERITIES),
            '4世代目（両親とも世代数を持つ組だけ。片親だけなら続いていない: 子の記録の数え方 nextGen と同じ）' => $h('green', 'green', 3) === 'safe||' && $h('green', 'green', 2) === 'safe||'
                && array_map(fn($g) => array_column($health($bird('a', 'male', 'green', ['inbreedingGen' => $g[0]]), $bird('b', 'female', 'green', ['inbreedingGen' => $g[1]]), 0.0)['items'], 'gen', 'rule'), [[3, 3], [3, 1], [1, 3], [2, 2], [3, 0], [0, 3]])
                    === [['general_limit' => 4], ['general_limit' => 4], ['general_limit' => 4], [], [], []],
            // C3: 「不明」の座位に隠れた変異があれば当てはまる注意は、分けて知らせる（以前は、系統とダーク2因子だけで、隠れた変異の数は言わずに「安全」と言い切った）
            '隠れた変異の数が「不明」の座位しだいで上限に届く組は、安全と言い切らない' => (function () use ($bird) {
                $full = function (string $sex, array $g) { foreach (array_keys(AgapornisLoci::LOCI) as $l) $g += [$l => AgapornisLoci::wildGenotype($l, $sex)]; return $g + [AgapornisLoci::RECORD_UNKNOWN_LOCI => []]; };   // 書いていない座位は「不明」と読まれるので、全部の座位を書く
                $cock = $bird('s', 'male', 'green', ['genotype' => $full('male', ['parblue' => '+aq', 'dilute' => '+dil', 'edged' => '+ed'])]);
                $hen = fn(array $g) => $bird('h', 'female', 'green', ['genotype' => $full('female', $g)]);
                $ask = function (array $h) use ($cock) { $e = (new PairEvaluator([$cock, $h]))->evaluate($cock, $h, false); return [$e['health']['riskLevel'], array_column($e['ifUnknown'], 'rule'), $e['unsure'] !== null]; };   // 父母の記録が無い2羽なので、見出しは no_record（血縁が先）
                return $ask($hen(['parblue' => '+aq', 'dilute' => '+dil', AgapornisLoci::RECORD_UNKNOWN_LOCI => ['edged', 'orangeface']])) === ['safe', ['many_splits'], true]
                    && $ask($hen(['parblue' => '+aq', 'dilute' => '+dil'])) === ['safe', [], true]                                           // 「不明」が無ければ、言わない
                    && $ask($hen(['parblue' => '+aq', AgapornisLoci::RECORD_UNKNOWN_LOCI => ['edged']])) === ['safe', [], true];              // 「不明」が全部隠れた変異でも、上限（3）に届かない
            })(),
            // まだ居ない子（2世代の計画の最後の組）も同じ: 子は +aq +dil（2つ）で、父の「不明」の2座位（エッジド・オレンジフェイス）に隠れた変異があれば 4 つ
            '計画の最後の組の子の、隠れた変異の数も、親の「不明」の座位しだいで上限に届くなら、知らせる' => (function () use ($bird) {
                $full = function (string $sex, array $g) { foreach (array_keys(AgapornisLoci::LOCI) as $l) $g += [$l => AgapornisLoci::wildGenotype($l, $sex)]; return $g + [AgapornisLoci::RECORD_UNKNOWN_LOCI => []]; };
                $ask = function (array $open) use ($bird, $full) {
                    $b = fn(string $id, string $sex, array $g) => $bird($id, $sex, 'green', ['genotype' => $full($sex, $g), 'pedigree' => ['sire' => "p$id", 'dam' => "q$id"]]);
                    $p = (new BreedingPlan([$b('M1', 'male', ['parblue' => 'aqaq'] + $open), $b('M2', 'male', ['parblue' => 'aqaq'] + $open), $b('F1', 'female', ['dilute' => 'dildil']), $b('F2', 'female', ['dilute' => 'dildil'])], 'dilute_aqua'))->make();
                    return [$p['generations'], $p['finalHealth']['riskLevel'], array_map(fn($x) => [$x['rule'], $x['male'], $x['female']], $p['finalHealth']['ifUnknown'])];
                };
                return $ask([AgapornisLoci::RECORD_UNKNOWN_LOCI => ['edged', 'orangeface']]) === [2, 'safe', [['many_splits', 4, 4]]] && $ask([]) === [2, 'safe', []];
            })(),
            // R19-4-1: 父 M1（aqaq、ダイリュートだけ不明）× 母 F1（dildil）の娘は、父のダイリュートが何でも、隠れた変異は多くて 2（+aq と +dil。父が dil を持てば dildil の娘も出て、減る）。
            // 相手 M2 は 3 つ持つが、娘が上限（3）に届かないので、注意は出ない（以前は、読んだとおりの娘の +dil と、「不明」を広げた娘の +dil を別々に数えて 3 と言った）
            '計画の最後の組の子の、隠れた変異の数は、親の「不明」の座位を2度数えない' => (function () use ($bird) {
                $full = function (string $sex, array $g) { foreach (array_keys(AgapornisLoci::LOCI) as $l) $g += [$l => AgapornisLoci::wildGenotype($l, $sex)]; return $g + [AgapornisLoci::RECORD_UNKNOWN_LOCI => []]; };
                $b = fn(string $id, string $sex, array $g) => $bird($id, $sex, 'green', ['genotype' => $full($sex, $g), 'observed' => ['baseColor' => '']]);
                $ask = function (array $open, array $more) use ($b) {
                    $p = (new BreedingPlan([$b('M1', 'male', ['parblue' => 'aqaq'] + $open), $b('F1', 'female', ['dilute' => 'dildil']), $b('M2', 'male', ['parblue' => 'aqaq', 'fallow_pale' => '+flp', 'pied_rec' => '+pi'] + $more)], 'aqua'))->make();
                    return [$p['generations'], $p['finalParents']['female']['pair'] ?? null, array_map(fn($x) => [$x['rule'], $x['male'], $x['female']], $p['finalHealth']['ifUnknown'])];
                };
                $dil = [AgapornisLoci::RECORD_UNKNOWN_LOCI => ['dilute']];
                return $ask($dil, ['orangeface' => '+of']) === [2, 1, []] && $ask([], ['orangeface' => '+of']) === [2, 1, []]
                    && $ask([AgapornisLoci::RECORD_UNKNOWN_LOCI => ['dilute', 'edged']], ['orangeface' => '+of']) === [2, 1, [['many_splits', 3, 3]]];   // 「不明」がもう1つあれば、3 に届きうる
            })(),
            'スプリット3つどうし' => [$many['riskLevel'], $many['items'][0]['rule'] ?? '', $many['items'][0]['male'] ?? 0, $many['items'][0]['female'] ?? 0] === ['moderate', 'many_splits', 3, 3],
            '羽色だけのパリッドどうし' => ($health(['inbreedingGen' => 2] + $none('pallid_green', 'male'), $none('pallid_green', 'female'), 0.0)['items'][0]['lineage'] ?? '') === 'pallid',
            '羽色だけ: 見えない座位は野生型と読む' => PairEvaluator::genotypeOf($none('green', 'female')) === array_map(fn($l) => AgapornisLoci::wildGenotype($l, 'female'), array_combine(array_keys(AgapornisLoci::LOCI), array_keys(AgapornisLoci::LOCI))),
        ]);
    });
    $reg('PairEvaluator: same-trait runs counted from the pedigree, and birds with no recorded parents', function () use ($bad, $bird, $of) {
        // 血縁の無い始祖の組 g0 から、色ごとに1世代ずつ続けた個体。b(n) は続けがけ n 世代の子
        $line = function (string $c, int $n, string $tag, ?string $mate = null) use ($bird, $of): array {
            $out = [$bird("{$tag}m0", 'male', $c), $bird("{$tag}f0", 'female', $mate ?? $c), $bird("{$tag}z", 'female', $c)];
            for ($i = 1; $i <= $n; $i++) {
                $p = $i - 1;
                $out[] = $bird("$tag{$i}w", 'female', $c, ['genotype' => AgapornisLoci::genotypeData()['byColor'][$c]['female']]);
                $out[] = $bird("{$tag}m$i", 'male', $c, $of("{$tag}m$p", $i === 1 ? "{$tag}f0" : "$tag{$p}w"));
            }
            return $out;
        };
        $rule = function (array $birds, string $s, string $d): string {
            $at = array_column($birds, null, 'id');
            $h = (new PairEvaluator($birds))->evaluate($at[$s], $at[$d], true)['health'];
            return implode(',', array_map(fn($x) => $x['rule'] . ($x['gen'] ?? ''), $h['items']));
        };
        $a = $line('lutino', 2, 'a'); $x = $line('lutino', 1, 'x', 'green'); $p = $line('pallid_green', 2, 'p');
        $e = new PairEvaluator($a); $at = array_column($a, null, 'id');
        $loop = [$bird('m', 'male', 'lutino', $of('m', 'f')), $bird('f', 'female', 'lutino', $of('m', 'f'))];
        $plan = (new BreedingPlan(array_map(fn($b) => (in_array($b['id'], ['am0', 'am1'], true) ? ['sex' => 'unknown'] : []) + $b, $a), 'lutino'))->make();   // 計画に使える雄は am2 だけ
        return $bad([
            '1組目（始祖どうし）は数えない' => $rule($a, 'am0', 'af0') === '',
            '2世代目は上限' => $rule($a, 'am1', 'az') === 'lineage_limit2',
            '3世代目は禁止' => $rule($a, 'am2', 'az') === 'lineage_exceeded3',
            'パリッドも数える' => $rule($p, 'pm2', 'pz') === 'lineage_exceeded3',
            '片方の親が持たなければ切れる' => $rule(array_merge($a, $x), 'xm1', 'az') === '',
            '手で入れた世代数のほうが大きければ、それを使う' => $rule(array_map(fn($b) => ($b['id'] === 'am1' ? ['inbreedingGen' => 2] : []) + $b, $a), 'am1', 'az') === 'lineage_exceeded3',
            '血統の循環でも止まる' => $rule($loop, 'm', 'f') !== 'x',
            '番号だけ（家系図の個体）でも、登録済みの記録から数える' => $e->traits(array_diff_key($at['am2'], ['pedigree' => 1]))['runs']['ino'] === 2,
            '父母の記録が無い側' => $e->evaluate($at['am1'], $at['af0'], true)['unrecorded'] === ['dam'] && $e->evaluate($at['am0'], $at['af0'], true)['unrecorded'] === ['sire', 'dam']
                && $e->evaluate($at['am1'], $at['am2'], true)['unrecorded'] === [],
            '計画も続けがけを数え、父母の記録が無い個体が居ることを言う' => $plan['unrecorded'] !== [] && $plan['pairs'] !== [] && array_filter($plan['pairs'], fn($q) => $q['health']['canBreed']) === [],
            '父母の記録がある個体だけの計画では言わない' => (new BreedingPlan([$bird('m', 'male', 'aqua', $of('s', 't')), $bird('f', 'female', 'aqua', $of('u', 'v'))], 'aqua'))->make()['unrecorded'] === [],
            // 雄は1羽だけで、祖父母と親はもう居ない（いとこの組の子を使うしかない群れ。血縁の無い2組で終われる群れでは、計画はいとこの組を使わない）
            '2組の子どうしの近交係数は、組ごとに言う（いとこの組だけが高い）。2世代で終わる計画は「少なくとも」と言わない' => (function () use ($bird, $of) {
                $kin = [$bird('g1', 'male'), $bird('g2', 'female'), $bird('p1', 'male', 'green', $of('g1', 'g2')), $bird('p2', 'female', 'green', $of('g1', 'g2')), $bird('q1', 'female'), $bird('q2', 'male')];
                $flock = array_merge(array_map(fn($b) => ['away' => true] + $b, $kin), [$bird('m1', 'male', 'aqua', $of('p1', 'q1')), $bird('f1', 'female', 'lutino', $of('q2', 'p2')), $bird('f2', 'female', 'lutino')]);
                $p = (new BreedingPlan($flock, 'creamino'))->make(); $f = array_map(fn($x) => round($x['f'], 4), array_slice($p['pairs'], 0, 2));
                return count($p['siblingF'] ?? []) === 2 && max($f) > 0 && $p['generations'] === 2 && $p['atLeast'] === false && array_map(fn($x) => round($x, 4), $p['siblingF']) === array_map(fn($x) => round(0.25 + $x / 2, 4), $f);
            })(),
            '同じ組の子どうしの近交係数' => (new BreedingPlan([$bird('m1', 'male'), $bird('m2', 'male'), $bird('f1', 'female', 'aqua')], 'aqua'))->make()['siblingF'] === [0.25, 0.25],
        ]);
    });
    $reg('羽色と遺伝子型の食い違う記録は、どの入口も黙って使わない', function () use ($bird) {
        $aq = ['parblue' => 'aqaq']; $odd = $bird('m', 'male', 'green', ['genotype' => $aq]); $hen = $bird('f', 'female', 'aqua'); $fine = $bird('m', 'male', 'green');
        $map = fn(array $sire) => (new FamilyEstimatorV3())->estimate(['sire' => $sire + ['phenotype' => $sire['observed']], 'dam' => $hen + ['phenotype' => $hen['observed']], 'offspring' => [['sex' => 'male', 'phenotype' => ['baseColor' => 'aqua']]]], 'offspring_0')['clashing'];
        $pair = fn(array $sire) => (new PairEvaluator([$sire, $hen]))->evaluate($sire, $hen, true)['clashing'];
        $plan = fn(array $sire) => (new BreedingPlan([$sire, $hen], 'aqua'))->make()['clashing'];
        $cross = fn(array $g) => array_column((new GeneticsCalculator())->calculateOffspring(['f_mode' => 'fromdb', 'f_db_genotype' => json_encode($g), 'f_db_baseColor' => 'green', 'm_mode' => 'phenotype', 'm_baseColor' => 'aqua'])['notices'] ?? [], 'code');
        $c = ['組の評価' => [$pair($odd), $pair($fine)] === [['sire'], []], '計画' => [$plan($odd), $plan($fine)] === [['m'], []], '家系図' => [$map($odd), $map($fine)] === [['sire'], []],
            '配合' => [$cross($aq), $cross(['parblue' => '+aq'])] === [['clashing'], []],
            '個体の読み' => array_map(fn($b) => (new BirdRecord($b))->view()['clash'], [$odd, $fine]) === [true, false]];
        $ng = array_keys(array_filter($c, fn($v) => !$v));
        return [!$ng, $ng ? implode(' / ', $ng) . json_encode([$pair($odd), $plan($odd), $map($odd), $cross($aq)]) : count($c) . ' checks OK'];
    });
    $reg('ファイルの記録で、座位の欄とハプロタイプ・メスの2本の Z が食い違えば、その座位を不明にして、書かれていた値を知らせる（連鎖する座位 × 性別）', function () use ($bad) {
        $off = []; $n = 0; $all = AgapornisLoci::LINKAGE_GROUPS;
        foreach (AgapornisLoci::SEXES as $sex) foreach ($all as $group => ['loci' => $loci, 'fields' => [$f1, $f2]]) {
            $one = $sex === 'female' && AgapornisLoci::isSexLinkedGroup($group); $names = fn($l) => array_map('strval', array_keys(AgapornisLoci::LOCI[$l]['alleles']));
            $wild = array_map(fn($l) => $names($l)[0], array_combine($loci, $loci));
            foreach ($loci as $l) foreach ($names($l) as $a) foreach ($names($l) as $b) foreach ([null, ...AgapornisLoci::canonicalGenotypes($l)[$sex]] as $field) {
                $g = [AgapornisLoci::RECORD_UNKNOWN_LOCI => [], $group => [$f1 => [$l => $a] + $wild, $f2 => [$l => $b] + $wild]] + ($field === null ? [] : [$l => $field]); $n++;
                $v = BirdRecord::answer(['bird' => ['sex' => $sex, 'genotype' => $g, 'observed' => ['baseColor' => '']], 'do' => 'import']);
                $al = $field === null ? null : AgapornisLoci::genotypeData()['loci'][$l]['genotypes'][$field]['alleles']; $pair = $one ? [$a] : [$a, $b]; sort($pair); if ($al) sort($al);
                $fits = (!$one || $a === $b) && ($al === null || $al === $pair); $unknown = in_array($l, ((array)$v['record']['genotype'])[AgapornisLoci::RECORD_UNKNOWN_LOCI], true);
                if ($fits === $unknown || $fits !== !$v['unreadable']) $off[] = "$sex $l " . json_encode([$field, $a, $b, $v['unreadable']]);
            }
        }
        return $bad(["$n 通り: " . implode(' / ', array_slice($off, 0, 3)) => !$off && $n > 100]);
    });
    $reg('計画は、登録の順によらない（間の世代の組の順位・最後の近交係数）。健康の規則で1世代の組が使えなければ間に1世代をはさみ、導入が要る計画は最後の組の値を出さない', function () use ($bad) {
        $wild = fn(string $sex) => array_combine($l = array_keys(AgapornisLoci::LOCI), array_map(fn($x) => AgapornisLoci::wildGenotype($x, $sex), $l)) + [AgapornisLoci::RECORD_UNKNOWN_LOCI => []];
        $b = fn(string $id, string $sex, array $g = [], array $up = [], int $gen = 0) => ['id' => $id, 'sex' => $sex, 'pedigree' => $up, 'inbreedingGen' => $gen, 'genotype' => $g + $wild($sex), 'observed' => ['baseColor' => AgapornisLoci::resolveColor($g + $wild($sex))['key'] ?? '']];
        $plan = fn(array $birds, string $target) => (new BreedingPlan($birds, $target))->make();
        $aq = ['parblue' => '+aq'];
        // 要る遺伝子を持つ子の割合が同じ組なら、健康の注意の軽いほうが先
        $mixed = [$b('m1', 'male', ['ino' => '+ino', 'dilute' => '+dil'], [], 1), $b('m2', 'male', ['dilute' => '+dil']), $b('m3', 'male', ['dilute' => '+dil']), $b('f1', 'female', $aq + ['ino' => 'inoW']), $b('f2', 'female', $aq), $b('f3', 'female', $aq)];
        $top = fn(array $birds) => array_map(fn($p) => $p['health']['riskLevel'], array_slice($plan($birds, 'dilute_aqua')['pairs'], 0, 2));
        // 父と、母の違う息子2羽 × 血縁の無い雌: 7組以上が同じ順位でも、最後の近交係数は登録の順によらない
        $cocks = [$b('m1', 'male', ['dilute' => '+dil']), $b('m2', 'male', ['dilute' => '+dil'], ['sire' => 'm1', 'dam' => 'x']), $b('m3', 'male', ['dilute' => '+dil'], ['sire' => 'm1', 'dam' => 'y'])];
        $hens = array_map(fn($i) => $b("f$i", 'female', $aq), range(1, 6)); $lastF = fn(array $birds) => $plan($birds, 'dilute_aqua')['finalF'];
        // ファローどうし（続けがけの上限を超える）しか1世代で出ないが、ファローでない血縁の無い2羽が居る
        $flp = fn(string $id, string $sex) => $b($id, $sex, ['fallow_pale' => 'flpflp'], [], 3); $around = $plan([$flp('m1', 'male'), $b('m2', 'male'), $flp('f1', 'female'), $b('f2', 'female')], 'fallow_pale_green');
        $stuck = $plan([$flp('m1', 'male'), $flp('f1', 'female')], 'fallow_pale_green');
        // ドミナントパイドは手持ちに無い: 相手が決まらないので、最後の組の値は1つも出さない
        $buy = $plan([$b('a', 'male', [], ['sire' => 'x']), $b('b', 'male', [], ['sire' => 'x']), $b('c', 'female', ['cinnamon' => 'cinW'], ['sire' => 'y']), $b('d', 'female', ['cinnamon' => 'cinW'], ['sire' => 'y'])], 'pied_dom_cinnamon_green');
        // 続けがけ: 名前だけの父母の上に、関係の無い羽色を書いても変わらない。父も母も続いている（手で入れた世代数がある）なら、子は次の世代
        $blank = ['genotype' => GeneticsCalculator::listUnknown([], array_keys(AgapornisLoci::LOCI)), 'observed' => ['baseColor' => '']];
        $k = $b('k', 'male', ['ino' => 'inoino'], ['sire' => 's', 'dam' => 'd']); $s = $blank + $b('s', 'male', [], ['sire' => 'g']); $s['pedigree'] = ['sire' => 'g']; $d = $blank + $b('d', 'female'); $hen = $b('h', 'female', ['ino' => 'inoW']);
        $items = fn(array $birds, array $x, array $y) => array_column((new PairEvaluator($birds))->evaluate($x, $y, false)['health']['items'], 'rule');
        $gens = [$b('p', 'male', [], [], 3), $b('q', 'female', [], [], 3), $kid = $b('r', 'male', [], ['sire' => 'p', 'dam' => 'q']), $out = $b('o', 'female')];
        $gen = fn(array $birds, string $id) => (new PairEvaluator($birds))->traits(array_column($birds, null, 'id')[$id])['gen'];
        return $bad([
            '組の順位: ' . json_encode([$top($mixed), $top(array_reverse($mixed))]) => $top($mixed) === $top(array_reverse($mixed)) && $top($mixed)[0] === AgapornisLoci::SEVERITIES[0],
            '最後の近交係数: ' . json_encode([$lastF([...$cocks, ...$hens]), $lastF([...array_reverse($cocks), ...$hens])]) => $lastF([...$cocks, ...$hens]) === $lastF([...array_reverse($cocks), ...$hens]),
            '健康の規則で使えない: ' . json_encode([$around['oneGeneration'] ?? null, $around['onlyBarred'] ?? null, $around['finalF'] ?? null]) => ($around['onlyBarred'] ?? null) === true && $around['onlyRelated'] === false && $around['finalHealth']['canBreed'] && $around['finalStop'] === null,
            'ほかに道が無ければ、いまの組を見せる' => ($stuck['onlyBarred'] ?? null) === false && $stuck['oneGeneration'] === true && count($stuck['pairs']) === 1,
            // 相が未記録の m・f（Dd +aq）に、2羽の子 5 羽（Dd aqaq）が登録されている: 2羽の並べ方が相関し、m×f のアクアダークは独立の平均 12.5% でなく 18.9%。
            // 相の分かった A × B1〜B5（14.2%）が5組あっても、m×f が1番目（以前は、割合の「上限」が独立の平均まで下がり、m×f を数えずに省いた）
            '相の未記録の2羽に共通の子が居る組も、割合が最も高ければ上位に出す' => (function () use ($b) {
                $dh = ['dark' => 'Dd', 'parblue' => '+aq']; $line = fn(array $x, array $y) => ['autosomal_1' => ['chr1' => ['dark' => $x[0], 'parblue' => $x[1]], 'chr2' => ['dark' => $y[0], 'parblue' => $y[1]]], 'phase_known_autosomal_1' => true];
                $birds = [$b('m', 'male', $dh), $b('f', 'female', $dh), $b('A', 'male', $dh + ['dilute' => '+dil'] + $line(['D', 'aq'], ['d', '+']))];
                foreach (range(1, 5) as $j) $birds[] = $b("B$j", 'female', $dh + ['dilute' => '+dil'] + $line(['D', '+'], ['d', 'aq']));
                foreach (range(1, 5) as $k) $birds[] = ['away' => true] + $b("k$k", $k % 2 ? 'male' : 'female', ['dark' => 'Dd', 'parblue' => 'aqaq'], ['sire' => 'm', 'dam' => 'f']);
                $rows = (new BreedingPlan($birds, 'aqua_dark'))->make()['pairs'];
                return [$rows[0]['male'], $rows[0]['female'], $rows[0]['percent'], $rows[1]['percent']] === ['m', 'f', '18.9', '14.2'];
            })(),
            '導入が要る計画' => $buy['mate'] !== null && $buy['pairs'] === [] && [$buy['finalParents'], $buy['finalF'], $buy['finalHealth'], $buy['siblingF'], $buy['relatedness']] === [null, null, null, null, null],
            '続けがけと、関係の無い祖先の羽色' => $items([$k, $s, $d, $hen], $k, $hen) === $items([$k, $s, $d, $hen, $b('g', 'male')], $k, $hen),
            '手で入れた世代数の引き継ぎ' => [$gen($gens, 'r'), $gen([$gens[0], $out, $b('z', 'male', [], ['sire' => 'p', 'dam' => 'o'])], 'z')] === [4, 0] && !in_array('general_limit', $items($gens, $kid, $out), true)   // 相手に数が無ければ、続いていない（組の評価も nextGen で数える）
                && in_array('general_limit', $items([...$gens, $more = $b('h', 'female', [], [], 1)], $kid, $more), true),
        ]);
    });
    $reg('性別は座位をまたいで1つ: 性別の書いていない子が居る家族でも、計画・相の推定の読みは、家族の推定と同じ', function () use ($bad) {
        $blank = GeneticsCalculator::listUnknown([], array_keys(AgapornisLoci::LOCI));
        $bird = fn(string $id, string $sex, string $colour, array $up = []) => ['id' => $id, 'sex' => $sex, 'pedigree' => $up, 'genotype' => $blank, 'observed' => $colour === '' ? [] : ['baseColor' => $colour]];
        $up = ['sire' => 'F', 'dam' => 'M']; $of = fn(string $sex) => [$bird('F', 'male', 'cinnamon_green'), $bird('M', 'female', ''), $bird('C', $sex, 'opaline_green', $up), $bird('H', 'male', 'opaline_green')];
        // 父がシナモンで子がシナモンでないので、子はオス。オスのオパーリンなので、母はオパーリン
        $best = fn(string $sex) => (new BreedingPlan($of($sex), 'opaline_green'))->make()['pairs'][0]['probability'] ?? null;
        $read = fn(string $id) => (new FamilyLines($of('unknown')))->can(array_column($of('unknown'), null, 'id')[$id], 'opaline');
        $free = fn() => (new FamilyLines([$of('male')[0], $of('male')[1]]))->can($of('unknown')[2], 'opaline');   // 一覧に居ない個体（登録の画面で書いている途中）
        mt_srand(8611); $off = []; $n = 0;
        for ($t = 0; $t < 120; $t++) {
            $pick = fn() => ['green', 'cinnamon_green', 'opaline_green', 'lutino', 'opaline_cinnamon_green', ''][mt_rand(0, 5)]; $birds = [$bird('s', 'male', $pick()), $bird('d', 'female', $pick())];
            for ($i = 0; $i < 4; $i++) $birds[] = $bird("k$i", ['unknown', 'unknown', 'male', 'female'][mt_rand(0, 3)], $pick(), ['sire' => 's', 'dam' => 'd']);
            $seat = array_map(fn($b) => ['sex' => $b['sex'], 'phenotype' => $b['observed'], 'genotype' => $b['genotype']], $birds); $line = new FamilyLines($birds);
            $told = fn(string $at) => (new FamilyEstimatorV3())->estimate(['sire' => $seat[0], 'dam' => $seat[1], 'offspring' => array_slice($seat, 2)], $at)['loci'];
            $first = $told('sire'); if (array_filter(array_column($first, 'inconsistent'))) continue;   // 記録どうしが合わない家族
            foreach (['sire' => 0, 'dam' => 1, 'offspring_0' => 2] as $at => $i) foreach ($at === 'sire' ? $first : $told($at) as $r) {
                if (!AgapornisLoci::isSexLinked($r['locusKey'])) continue;
                $want = array_column($r['candidates'], 'genotype'); $got = $line->can($birds[$i], $r['locusKey']); sort($want); sort($got); $n++;
                if ($want !== $got) $off[] = "$t $at {$r['locusKey']} " . json_encode([$want, $got]);
            }
        }
        mt_srand();
        return $bad(['性別を書いた家族と同じ計画: ' . json_encode([$best('unknown'), $best('male')]) => $best('unknown') === $best('male') && abs((float)$best('male') - 1.0) < 1e-9,
            '母のオパーリン' => $read('M') === ['opW'], '子自身' => $read('C') === ['opop'], '一覧に居ない子' => $free() === ['opop'],
            "家族の推定と同じ（$n 座位）: " . implode(' / ', array_slice($off, 0, 3)) => !$off && $n > 300]);
    });
    $reg('重い計算の控え: 1つの計画の中で家族の絞り込みは1回だけ・同じ祖先が4羽居る家系図でも、祖父母の読みは父母2羽の組の数だけ', function () use ($bad) {
        $birds = eachBird([['id' => 'a', 'sex' => 'male', 'observed' => ['baseColor' => 'lutino']], ['id' => 'b', 'sex' => 'female', 'observed' => ['baseColor' => 'green']]]);
        $line = innerValue(new PairEvaluator($birds), 'line'); $same = FamilyLines::among($birds) === $line;
        $map = ['offspring' => [['sex' => 'male', 'individual' => 'k', 'phenotype' => ['baseColor' => 'green'], 'genotype' => []]]];
        foreach (AgapornisLoci::ancestorPlaces() as $at) $map[$at] = ['sex' => AgapornisLoci::sexOfPlace($at), 'individual' => AgapornisLoci::placeDepth($at) === 3 ? preg_replace('/^dam/', 'sire', $at) : $at, 'phenotype' => [], 'genotype' => []];
        $est = new FamilyEstimatorV3(); $est->estimate($map, 'offspring_0'); $post = inner($est, 'locusPosterior')('fallow_pale');
        $kept = array_count_values(array_map(fn($k) => explode('|', $k)[2], array_filter(array_keys(innerValue($est, 'steady')), fn($k) => $k[0] === 'U'))); $all = count(AgapornisLoci::canonicalGenotypes('fallow_pale')['male']) ** 2;
        return $bad(['組の評価と相の推定が、同じ絞り込みを使う' => $same, '別の一覧には、別のもの' => FamilyLines::among(array_reverse($birds)) !== $line,
            "祖父母の読みの控え（$all 通り）: " . json_encode($kept) => ($kept['sire_sire'] ?? 0) === $all && ($kept['dam_dam'] ?? 0) === $all && abs(array_sum($post)) > 0]);
    });
    $reg('家族の輪が大きい群れ・何も書いていない祖先が続く血統でも、組の評価が終わる。書いていない親は、孫から決まる値からも読む', function () {
        $bird = fn(string $id, string $sex, string $colour, array $up = []) => ['id' => $id, 'sex' => $sex, 'pedigree' => $up, 'genotype' => GeneticsCalculator::listUnknown([], array_keys(AgapornisLoci::LOCI)), 'observed' => ['baseColor' => $colour]];
        $odd = [];
        // 羽色だけを記録した、代ごとに組んだ群れ（決め方が悪いと、食い違いのたびに無関係な個体を全部試し直して終わらない）
        foreach ([[2, 6, 6, 5, 4], [11, 3, 3, 6, 4], [4, 6, 6, 8, 3], [7, 3, 6, 19, 6]] as [$seed, $founders, $couples, $generations, $clutch]) {
            mt_srand($seed); $of = $flock = []; $now = ['male' => [], 'female' => []];
            $add = function (string $sex, array $g, array $up) use (&$of, &$flock, &$now, $bird) { $id = 'b' . count($flock); $of[$id] = $g; $flock[] = $bird($id, $sex, (string)(AgapornisLoci::resolveColor($g)['key'] ?? ''), $up); $now[$sex][] = $id; };
            for ($i = 0; $i < $founders; $i++) foreach (AgapornisLoci::SEXES as $sex) {
                $g = []; foreach (AgapornisLoci::LOCI as $l => $_) $g[$l] = in_array($l, ['ino', 'parblue', 'opaline', 'dark', 'violet', 'cinnamon'], true) && mt_rand(0, 1) ? (string)AgapornisLoci::canonicalGenotypes($l)[$sex][mt_rand(0, count(AgapornisLoci::canonicalGenotypes($l)[$sex]) - 1)] : AgapornisLoci::wildGenotype($l, $sex);
                $add($sex, $g, []);
            }
            for ($n = 0; $n < $generations; $n++) {
                ['male' => $cocks, 'female' => $hens] = $now; $now = ['male' => [], 'female' => []]; shuffle($cocks); shuffle($hens);
                for ($i = 0; $i < min($couples, count($cocks), count($hens)); $i++) for ($c = 0; $c < $clutch; $c++) {
                    $sex = AgapornisLoci::SEXES[mt_rand(0, 1)]; $g = [];
                    foreach (AgapornisLoci::LOCI as $l => $_) { $can = array_keys(array_filter(GeneticsCalculator::crossTable()[$l][$of[$cocks[$i]][$l]][$of[$hens[$i]][$l]][$sex])); $g[$l] = (string)$can[mt_rand(0, count($can) - 1)]; }
                    $add($sex, $g, ['sire' => $cocks[$i], 'dam' => $hens[$i]]);
                }
            }
            $began = microtime(true); $lines = new FamilyLines($flock);
            foreach ([['parblue'], AgapornisLoci::LOOKALIKE_LOCI, ['ino']] as $unit) foreach (inner($lines, 'sets')($unit) as $k => $can)
                if (!in_array(implode('|', array_map(fn($l) => $of[substr($k, 1)][$l], $unit)), inner($lines, 'listed')($unit, $can), true)) $odd[] = "$seed: $k の本当の値が落ちた";
            if (($took = microtime(true) - $began) > 12) $odd[] = sprintf('%d: %d羽の群れに %.1f 秒', $seed, count($flock), $took);
        }
        mt_srand();
        $deep = []; foreach (range(0, 24) as $i) foreach (AgapornisLoci::PARENTS as $side) $deep[] = $bird("$side$i", AgapornisLoci::sexOfPlace($side), '', $i ? ['sire' => 'sire' . ($i - 1), 'dam' => 'dam' . ($i - 1)] : []);
        $began = microtime(true); (new PairEvaluator($deep))->evaluate($deep[48], $deep[49], true);
        if (($took = microtime(true) - $began) > 12) $odd[] = sprintf('25代の空の血統に %.1f 秒', $took);
        // メスXの ino は息子から決まる。Xの父の名前を書くかどうかで、続けがけの世代数は変わらない
        $said = [];
        foreach ([[], ['sire' => 'T']] as $up) foreach ($up ? [[], [$bird('T', 'male', '')]] : [[]] as $more) {
            $flock = [$bird('M', 'female', 'lutino'), $x = $bird('X', 'female', '', ['dam' => 'M'] + $up), $bird('H', 'male', 'green'), $bird('S', 'male', 'lutino', ['sire' => 'H', 'dam' => 'X']), $p = $bird('P', 'male', 'lutino'), ...$more];
            $said[] = json_encode((new PairEvaluator($flock))->evaluate($p, $x, true)['health']['items']);
        }
        if (count(array_unique($said)) !== 1 || strpos($said[0], '"gen":2') === false) $odd[] = '書いていない父: ' . implode(' / ', $said);
        return [!$odd, implode(', ', $odd)];
    });
    $reg('URL の読めない値: 空にして計算せず、断る。画面のプログラムも止めない', function () {
        $side = array_key_first(AgapornisLoci::PARENT_SIDES); $typed = ['f_mode' => 'genotype', 'm_mode' => 'genotype']; $odd = [];
        foreach (array_keys(AgapornisLoci::LOCI) as $l) {   // 1つの値のはずの欄が、並びで来た
            $k = GeneticsCalculator::fieldOf($side, $l); $r = (new GeneticsCalculator())->ofRequest(PageData::asked([$k => ['x']] + $typed), 'phenotype_only');
            if (array_column($r['errors'] ?? [], 'code') !== ['invalid_genotype']) $odd[] = $k;
        }
        foreach (PageData::asked(['target' => ['x'], 'f_baseColor' => ["\xFF"], 'x' => ['a' => ['b' => '1']]]) as $k => $v) if (!is_string($v) || $v === '') $odd[] = $k;
        $php = 'chdir($argv[1]); $_GET = ["x" => "\xFF", "f_baseColor" => "\xE3\x82"]; require "page_data.php"; echo pageConstantsScript();';   // asked は1ページに1回だけ読むので、別に動かす
        $script = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($php) . ' ' . escapeshellarg(__DIR__));
        if (strpos($script, 'const ASKED = {') === false || preg_match('/const \w+ = ;/', $script)) $odd[] = 'ASKED が書けない';
        return [!$odd, implode(', ', $odd)];
    });
    $reg('家族の輪・名前の無い親・URL の書き方が違っても、同じ事実には同じ答え', function () {
        $l = 'dilute'; $colour = 'dilute_green'; $row = AgapornisLoci::colours()[$colour]['genotype']; [$wild, $young] = [AgapornisLoci::wildGenotype($l), current(array_filter(AgapornisLoci::canonicalGenotypes($l)['male'], fn($g) => in_array(AgapornisLoci::wildAllele($l), $a = AgapornisLoci::splitGenotype($l, $g), true) && array_intersect($a, AgapornisLoci::splitGenotype($l, $row[$l]))))];
        $make = function (string $id, string $sex, ?string $value, array $up = [], string $look = 'green') use ($l) {
            $g = []; foreach (array_keys(AgapornisLoci::LOCI) as $x) if ($x !== $l) $g[$x] = AgapornisLoci::wildGenotype($x, $sex);
            return ['id' => $id, 'sex' => $sex, 'pedigree' => $up, 'inbreedingGen' => 0, 'genotype' => $value === null ? GeneticsCalculator::listUnknown($g, [$l]) : GeneticsCalculator::listUnknown([$l => $value] + $g, []), 'observed' => ['baseColor' => $look]];
        };
        // 祖父 gs を分け合う半きょうだいの子が、劣性を1本持つ。どちらの祖母も持たないので、gs が必ず持つ
        $birds = [$make('gs', 'male', null), $make('g1', 'female', $wild), $make('g2', 'female', $wild), $make('s', 'male', null, ['sire' => 'gs', 'dam' => 'g1']), $make('d', 'female', null, ['sire' => 'gs', 'dam' => 'g2']), $make('c', 'male', $young, ['sire' => 's', 'dam' => 'd']), $make('h', 'female', $row[$l], [], $colour)];
        $plan = (new BreedingPlan(array_map(fn($b) => in_array($b['id'], ['gs', 'h'], true) ? $b : $b + ['away' => true], $birds), $colour))->make();
        // 子がルチノーのオスなら、父も INO を持つ。父の名前を書いたかどうかは、答えを変えない
        $ino = AgapornisLoci::colours()['lutino']; $lutino = fn(string $id, string $sex, array $up = [], int $gen = 0) => ['id' => $id, 'sex' => $sex, 'pedigree' => $up, 'inbreedingGen' => $gen, 'genotype' => AgapornisLoci::genotypeData()['byColor']['lutino'][$sex], 'observed' => ['baseColor' => 'lutino']];
        $runs = array_map(function (array $up) use ($lutino) { $x = $lutino('x', 'male', ['dam' => 'm'] + $up); $m = $lutino('m', 'female', [], 2); $h = $lutino('h', 'female'); return json_encode((new PairEvaluator([$m, $x, $h]))->evaluate($x, $h, true)['health']); },
            ['書かない' => [], '名前なし、その先だけ' => ['sire_sire' => 'Jiro'], '名前だけ' => ['sire' => 'Taro'], '両方' => ['sire' => 'Taro', 'sire_sire' => 'Jiro']]);
        $phase = PageData::fatherPhase()['field']; $loud = ['f_baseColor' => 'LUTINO', 'm_baseColor' => 'Aqua', 'target' => 'OLIVE', $phase => 'CIS', 'f_darkness' => 'SF', 'lang' => 'JA'];
        $read = PageData::asked($loud);
        $parts = AgapornisLoci::genotypeData()['colorName']['parts'];
        $c = [
            '推定で決まる祖父の座位を、家族の記録も決める' => (new FamilyLines($birds))->can($birds[0], $l) === [$young],
            '計画も、その祖父から半分に出ると言う' => array_column($plan['pairs'], 'percent') === ['50.0'],
            '親の名前を書いたかどうかで、続けがけの答えは変わらない' => count(array_unique($runs)) === 1 && strpos(current($runs), 'lineage') !== false,
            'URL の羽色・濃さ・相は、大文字でも同じ条件' => [$read['f_baseColor'], $read['m_baseColor'], $read['target'], $read[$phase], $read['f_darkness'], $read['lang']] === ['lutino', 'aqua', 'olive', 'cis', 'sf', 'JA'],
            '名前の部品の遺伝子型は、その部品を付ける遺伝子型の1つ' => count($parts) > 5 && !array_filter(array_keys($parts), fn($k) => !in_array(inner('AgapornisLoci', 'partGenotype')((new ReflectionClassConstant('AgapornisLoci', 'COLOR_NAME_PARTS'))->getValue()[$k]), $parts[$k]['genotypes'], true)),
        ];
        $ng = array_keys(array_filter($c, fn($v) => !$v));
        return [!$ng, $ng ? implode(' / ', $ng) . json_encode([$runs, $read, array_column($plan['pairs'], 'percent')]) : count($c) . ' checks OK'];
    });
    $reg('育成経路の割合は、組の親を交配計算に入れた値', function () {
        $pf = new PathFinder(); $add = inner($pf, 'addResults'); $lutino = AgapornisLoci::colours()['lutino']['genotype'];
        $say = fn(string $c): array => array_map(fn($x) => array_diff_key($x['pairings'][0]['result_params'], ['gene' => 1]), $pf->findPath($c)['scenario']['phases']);
        // 2段目のメスを発現個体に替えれば、オスの子の半分も発現する
        $plan = fn(array $hen) => ['phases' => [['pairings' => [['male_key' => 'green', 'female_key' => 'lutino', 'keeps' => ['locus' => 'ino', 'allele' => 'ino']]]], ['pairings' => [['male_text_key' => 'x'] + $hen]]]];
        $last = fn(array $hen) => $add($plan($hen), $lutino, 'lutino', null)['phases'][1]['pairings'][0]['result_params'];
        $bad = [];   // 変異が2つ以上の例: 最後の段の割合は、検算と同じ
        foreach (['creamino', 'opaline_aqua', 'violet_darkgreen', 'sf_paleheaded_darkgreen'] as $c) { $r = $pf->findPath($c); if ($r['evaluation'] === null || array_slice($r['scenario']['phases'], -1)[0]['pairings'][0]['result_params']['p'] !== GeneticsCalculator::displayPercent(100 * chainsOf($c)['best']['final']['total'])) $bad[] = $c; }
        $c = [
            '伴性: 1段目はオスの子だけがスプリット、2段目はメスの子の半分だけ' => $say('lutino') === [['p' => '50.0', 'm' => '100.0', 'f' => '0.0'], ['p' => '25.0', 'm' => '0.0', 'f' => '50.0']],
            '常染色体劣性: 全部がスプリット、次に4分の1' => $say('aqua') === [['p' => '100.0', 'm' => '100.0', 'f' => '100.0'], ['p' => '25.0', 'm' => '25.0', 'f' => '25.0']],
            '組の親を替えれば、割合も替わる' => $last(['female_known' => []]) === ['p' => '25.0', 'm' => '0.0', 'f' => '50.0'] && $last(['female_key' => 'lutino']) === ['p' => '50.0', 'm' => '50.0', 'f' => '50.0'],
            '変異が2つ以上の計画も、検算と同じ値を言う' => !$bad,
            'どの計画も、計算に使った欄を画面へ残さない' => !array_filter($pf->findPath('lutino')['scenario']['phases'], fn($x) => array_intersect_key($x['pairings'][0], ['keeps' => 1, 'female_known' => 1])),
        ];
        $ng = array_keys(array_filter($c, fn($v) => !$v));
        return [!$ng, $ng ? implode(' / ', $ng) . json_encode([$say('lutino'), $bad]) : count($c) . ' checks OK'];
    });
    $reg('PairEvaluator: runs that cross a generation boundary, and loci nobody recorded', function () use ($bad, $bird, $of) {
        $loci = array_keys(AgapornisLoci::LOCI);
        $unknown = fn(array $list) => ['genotype' => [AgapornisLoci::RECORD_UNKNOWN_LOCI => $list]];
        $rule = function (array $birds, string $s, string $d): string {
            $at = array_column($birds, null, 'id'); $e = (new PairEvaluator($birds))->evaluate($at[$s], $at[$d], true);
            $f = fn($list) => implode(',', array_map(fn($x) => $x['rule'] . ($x['gen'] ?? ''), $list));
            return $f($e['health']['items']) . '|' . $f(array_filter($e['ifUnknown'], fn($x) => $x['severity'] === 'critical' && ($x['lineage'] ?? '') === 'ino'));
        };
        $x = $bird('x', 'female', 'lutino');
        // 父に世代数 2 と書いてあるルチノーの組の子は、3世代目。子どもの代で数え直しにならない
        $typed = [$bird('p', 'male', 'lutino', ['inbreedingGen' => 2]), $bird('q', 'female', 'lutino'), $bird('k', 'male', 'lutino', $of('p', 'q')), $x];
        // 母がルチノーの、緑の息子は、INO を必ず1本持つ。欄が「不明」でも、羽色だけの記録でも同じ
        $son = fn(array $more) => [$bird('p', 'male', 'lutino', ['inbreedingGen' => 1]), $bird('q', 'female', 'lutino'), $bird('r', 'male', 'green', $more + $of('n', 'q')), $bird('n', 'male', 'green'), $x, $bird('m2', 'male', 'green', $more + $of('n', 'x'))];
        $gens = function (array $birds, string $id) { $e = new PairEvaluator($birds); $t = $e->traits(array_column($birds, null, 'id')[$id]); return [$t['lineages']['ino'], $t['runs']['ino']]; };
        $bare = ['id' => 'c', 'sex' => 'male', 'pedigree' => [], 'observed' => ['baseColor' => 'pallid_green'], 'genotype' => []];
        $carrier = ['genotype' => ['ino' => '+ino'] + AgapornisLoci::genotypeData()['byColor']['green']['male']];
        $kids = [$bird('f', 'male', 'green', $carrier), $bird('q', 'female', 'lutino')];   // +ino の父 × ルチノーの母: 緑の息子は必ず +ino
        return $bad([
            '手で入れた世代数は、子の代に続く' => $rule($typed, 'k', 'x') === 'lineage_exceeded4|',
            '「不明」でも、母がルチノーの息子は INO を持つ' => $gens($son($unknown(['ino'])), 'r') === [true, 0],
            '羽色だけ（遺伝子型の欄が空）でも同じ' => $gens($son(['genotype' => []]), 'r') === [true, 0],
            '両親とも持てば、「不明」の息子の代も数える' => $gens(array_merge($kids, [$bird('r', 'male', 'green', $unknown($loci) + $of('f', 'q'))]), 'r') === [true, 1],
            '父が持つだけの娘（緑）は、持たない' => $gens(array_merge($kids, [$bird('g', 'female', 'green', $unknown($loci) + $of('f', 'n2'))]), 'g') === [false, 0],
            '父の記録が無い、緑の息子は、決まらない' => $gens([$bird('g', 'male', 'green', $unknown($loci) + $of('zz', 'yy'))], 'g') === [false, 0],
            // 父は +ino、母はグリーンの雌（INO を持たない）: 息子は半分だけが持つ。持っていたとしたら…と、世代も数え直して言う
            '決まらない息子は、持つとみなした世代数で知らせる' => $rule([$bird('f', 'male', 'green', ['inbreedingGen' => 2] + $carrier), $bird('h', 'female', 'green'), $bird('r', 'male', 'green', ['inbreedingGen' => 2] + $unknown(['ino']) + $of('f', 'h')), $x], 'r', 'x') === '|lineage_exceeded3',
            '羽色だけのパリッドは、パリッドの系統' => PairEvaluator::genotypeOf($bare)['ino'] === AgapornisLoci::genotypeData()['byColor']['pallid_green']['male']['ino'] && inner('PairEvaluator', 'healthTraits')($bare)['lineages']['pallid'] === true,
            '値の書かれていない座位は「不明」。一覧の無い記録でも、野生型と読まない' => GeneticsCalculator::unknownLoci($bare['genotype'] ?? []) === $loci && GeneticsCalculator::unknownLoci(['parblue' => '+aq']) === array_values(array_diff($loci, ['parblue'])),
            '一覧に無くても、値の書かれていない座位は「不明」' => GeneticsCalculator::unknownLoci(['parblue' => '+aq', AgapornisLoci::RECORD_UNKNOWN_LOCI => ['ino']]) === array_values(array_diff($loci, ['parblue'])),
        ]);
    });
    $reg('BreedingPlan: the steps lead to the target, and the last pairing is judged too', function () use ($bad, $bird, $of) {
        $wild = fn(string $sex) => array_combine(array_keys(AgapornisLoci::LOCI), array_map(fn($l) => AgapornisLoci::wildGenotype($l, $sex), array_keys(AgapornisLoci::LOCI)));
        $full = fn(string $id, string $sex, array $g, array $more = []) => $more + ['id' => $id, 'sex' => $sex, 'pedigree' => [], 'observed' => ['baseColor' => AgapornisLoci::findColorKey($g + $wild($sex))], 'genotype' => $g + $wild($sex) + [AgapornisLoci::RECORD_UNKNOWN_LOCI => []]];
        $plan = fn(array $birds, string $t) => (new BreedingPlan($birds, $t))->make();
        $pick = fn(array $p) => array_map(fn($r) => [$r['male'], $r['female']], $p['pairs']);
        // バイオレットグリーン2因子（VV・グリーン系）: バイオレットアクアどうしの子はみなアクア系で、グリーンは何世代かけても出ない。緑の雌と組む側が要る
        $va = ['violet' => 'Vv', 'parblue' => 'aqaq'];
        $stock = [$full('a1', 'male', $va), $full('a2', 'male', $va), $full('b1', 'female', $va), $full('b2', 'female', $va), $full('w', 'female', [])];
        $p1 = $plan($stock, 'df_violet_green'); $kept = array_column($p1['pairs'][1]['carries'] ?? [], 'alleles', 'locus');
        $sg = $plan([$full('s1', 'male', ['parblue' => 'tqaq']), $full('s2', 'male', ['parblue' => 'tqaq']), $full('v1', 'female', $va), $full('v2', 'female', $va)], 'df_violet_seagreen');
        $vv = ['violet' => 'VV', 'parblue' => 'aqaq'];
        $mix = $plan([$full('s1', 'male', ['parblue' => 'tqaq']), $full('s2', 'female', ['parblue' => 'tqaq']), $full('v1', 'male', $vv, $of('p', 'q')), $full('v2', 'female', $vv, $of('p', 'q'))], 'df_violet_seagreen');   // v1 と v2 は兄妹: 子を手持ちへ掛けると近すぎ、子どうしで出す
        $side = fn(array $x) => array_column($x['carries'], 'alleles', 'locus')['parblue'] ?? null;
        // 2世代続けたルチノーの系統が2つと、INO を持たない雌: 最終の組が続けがけ3世代目になる組み合わせは、ほかに道があれば勧めない
        $ino = AgapornisLoci::genotypeData()['byColor']['lutino'];
        $limit = [$full('l1', 'male', $ino['male'], ['inbreedingGen' => 1]), $full('l2', 'female', $ino['female'], ['inbreedingGen' => 1]), $full('l3', 'male', $ino['male'], ['inbreedingGen' => 1]), $full('l4', 'female', ['orangeface' => '+of'] + $ino['female'], ['inbreedingGen' => 1])];
        $dil = $plan($limit, 'orangefaced_lutino');
        $free = $plan(array_merge($limit, [$full('g', 'female', ['orangeface' => '+of'])]), 'orangefaced_lutino');
        // 進められる組が、健康の規則（3世代目）で全部外れた
        $over = $plan([$full('l1', 'male', $ino['male'], ['inbreedingGen' => 2]), $full('l2', 'female', ['orangeface' => '+of'] + $ino['female'], ['inbreedingGen' => 2])], 'orangefaced_lutino');
        // 同じ並びの組が2つ: どちらを1番目にしても、2組目との血縁が最も薄いものを選ぶ（登録の順で変えない）
        $tie = fn(array $order) => $plan(array_merge(array_map(fn($k) => ['m1' => $full('m1', 'male', ['parblue' => '+aq'], $of('s', 'u')), 'm2' => $full('m2', 'male', ['parblue' => '+aq'], $of('s', 'v')), 'm3' => $full('m3', 'male', ['parblue' => '+aq'])][$k], $order), [$full('f1', 'female', []), $full('f2', 'female', [])]), 'aqua');
        $lead = $plan([$full('m1', 'male', []), $full('m2', 'male', []), $full('fo', 'female', ['opaline' => 'opW']), $full('fd', 'female', ['dark' => 'Dd'])], 'opaline_darkgreen');
        $family = [$full('b', 'male', ['parblue' => '+aq'], $of('p', 'q')), $full('s', 'female', ['parblue' => '+aq'], $of('p', 'q')), $full('x', 'male', []), $full('y', 'female', [])];
        $kin = $plan($family, 'aqua');
        // f1 は、m2・f2（兄妹）の父 p の、父だけ同じ妹。m1×f1 が並びの先頭だが、2組目がどれでも父か母が重なる
        $wide = $plan([$full('m1', 'male', []), $full('f1', 'female', ['parblue' => 'aqaq'], $of('g', 'h')), $full('m2', 'male', [], $of('p', 'q')), $full('f2', 'female', ['parblue' => '+aq'], $of('p', 'q')), $full('p', 'male', [], ['away' => true] + $of('g', 'k'))], 'aqua');
        $far = $plan([$full('m1', 'male', []), $full('m2', 'male', []), $full('fo', 'female', ['opaline' => 'opW']), $full('fa', 'female', ['parblue' => 'aqaq'])], 'opaline_aqua');
        $half = $plan([$full('m', 'male', ['dark' => 'Dd']), $full('f', 'female', ['parblue' => '+aq'])], 'aqua_dark');
        // ダーク2因子（DD）: ダークグリーンに見える雌（ダークかバイオレット）しか居ない
        $maybe = fn(?string $g) => $plan([$full('m', 'male', []), $g ? $full('f', 'female', ['dark' => $g]) : ['id' => 'f', 'sex' => 'female', 'observed' => ['baseColor' => 'darkgreen'], 'genotype' => []]], 'olive')['missing'][0]['maybe'];
        $veil = fn(string $id, string $sex) => (function ($b) { $b['genotype'][AgapornisLoci::RECORD_UNKNOWN_LOCI] = ['fallow_pale']; return $b; })($full($id, $sex, ['parblue' => 'aqaq'], ['inbreedingGen' => 2]));
        $risky = $plan([$veil('m', 'male'), $veil('f', 'female')], 'aqua');
        // 2種類のファローのスプリットどうし（続けがけの注意）と、ファローを持たない雌。目標の確率はどちらも 100%
        $calm = $plan([$full('m', 'male', ['fallow_pale' => '+flp']), $full('early', 'female', ['fallow_bronze' => '+flb'], ['inbreedingGen' => 1]), $full('late', 'female', [], ['inbreedingGen' => 1])], 'green');
        $phase = fn(array $h) => $plan([$full('m', 'male', ['cinnamon' => '+cin', 'opaline' => '+op'] + $h), $full('f', 'female', [])], 'opaline_cinnamon_green')['pairs'][0]['phaseOpen'];
        $blank = $plan([['id' => 'c1', 'sex' => 'male', 'genotype' => [], 'observed' => ['baseColor' => 'aqua']], ['id' => 'c2', 'sex' => 'female', 'genotype' => [], 'observed' => ['baseColor' => 'aqua']]], 'aqua');
        return $bad([
            'グリーンが決して出ない組どうしを勧めない' => !$p1['oneGeneration'] && in_array('w', array_merge(...array_slice($pick($p1), 0, 2)), true),
            '残す子に、野生型のアレルも挙げる' => (function ($p) { return array_column($p['pairs'][0]['carries'], 'alleles', 'locus'); })($plan([$full('a', 'male', $vv), $full('h', 'female', ['parblue' => '+aq'])], 'df_violet_green')) === ['violet' => ['V'], 'parblue' => ['+']],
            '組み合わせだけが足りないとき、tq と aq は、別々の子に残す' => $mix['combinationOnly'] && (function ($a) { sort($a); return $a; })([$side($mix['finalParents']['male']), $side($mix['finalParents']['female'])]) === [['aq'], ['tq']],
            '子の半分が欠く tq を、残すものに挙げ、V だけの割合は出さない' => $side($sg['finalParents']['male']) === ['tq'] && $sg['pairs'][0]['percent'] === null && $sg['pairs'][0]['probability'] === null,
            '最終の組の健康も評価する' => ($dil['finalHealth']['canBreed'] ?? null) === false && ($dil['finalHealth']['items'][0]['gen'] ?? 0) === 3,
            'INO を持たない雌が居れば、最終の組が禁止にならない2組にする' => ($free['finalHealth']['canBreed'] ?? null) === true,
            '進められる組が全部外れたことを言う' => $over['pairs'] === [] && $over['blocked'] === 1 && $dil['blocked'] === 0,
            '1番目の組は、登録の順で変わらない' => $tie(['m1', 'm2', 'm3'])['finalF'] === 0.0 && $tie(['m2', 'm1', 'm3'])['finalF'] === 0.0 && $tie(['m3', 'm2', 'm1'])['finalF'] === 0.0,
            // 優性のダークを別の雌が持つ: オパーリンだけを見て、ダークの出ない2組を勧めていた
            '足りない座位のほかの、要る変異を持つ雌も使う' => $pick($lead) === [['m1', 'fo'], ['m2', 'fd'], ['m1', 'fd']] && $lead['finalStop'] === null && $lead['finalF'] === 0.0,
            // オパーリンの雌の娘は、みな野生型。息子が op を持つ組を雄の側に、娘には生まれるものだけを書く
            '最終の組は、その性別で生まれる子だけを残すと書く' => array_map(fn($x) => array_column($x['carries'], 'alleles', 'locus'), $lead['finalParents']) === ['male' => ['opaline' => ['op']], 'female' => ['dark' => ['D']]],
            '近すぎる組しか無ければ、間に1世代をはさむ' => $kin['onlyRelated'] && !$kin['oneGeneration'] && $pick($kin) === [['b', 'y'], ['x', 's']] && $kin['finalF'] === 0.0625 && $kin['finalStop'] === null,
            '間に1世代をはさんでも近すぎるなら、勧めない' => $plan(array_slice($family, 0, 2), 'aqua')['error'] === 'target_pairs_too_close',
            '最後の組が近すぎることを言う' => $plan([$full('m', 'male', []), $full('f1', 'female', ['parblue' => 'aqaq'], $of('p', 'q')), $full('f2', 'female', ['parblue' => 'aqaq'], $of('p', 'q'))], 'aqua')['finalStop'] === 'related',
            // 子どうしでは半兄弟。子を、手持ちのもう1羽に掛ければ血縁なし（以前は、持っているのに「血縁の無い個体を導入」と言った）
            '子を手持ちの個体に掛ける道も見る' => (function ($p) { return [$p['finalStop'], $p['finalF'], $p['finalParents']['male']['pair'], array_column($p['finalParents']['male']['carries'], 'alleles', 'locus'), $p['finalParents']['female']['bird'], $p['relatedness']]; })($plan([$full('m', 'male', []), $full('f1', 'female', ['parblue' => 'aqaq']), $full('f2', 'female', ['parblue' => 'aqaq'])], 'aqua')) === [null, 0.0, 1, ['parblue' => ['aq']], 'f2', null]
                && $plan([$full('m', 'male', []), $full('f1', 'female', ['opaline' => 'opW']), $full('f2', 'female', [])], 'opaline_green')['finalParents']['female']['bird'] === 'f2',
            '子に残すのは、手持ちの個体が持たないほうのアレル' => array_column($plan([$full('m', 'male', ['parblue' => '+tq']), $full('f', 'female', ['parblue' => 'aqaq'], $of('p', 'q')), $full('x', 'female', ['parblue' => '+tq'], ['inbreedingGen' => 0])], 'aqua')['finalParents']['male']['carries'] ?? [], 'alleles', 'locus') !== ['parblue' => ['tq']],
            // INO に隠れるファロー: 目標の羽色に出なくても、続けがけに数える
            '隠れたファローの続けがけも数える' => (function ($p) { return [$p['finalHealth']['canBreed'], array_column(array_filter($p['finalHealth']['items'], fn($x) => $x['severity'] === 'critical'), 'gen')]; })($plan([$full('m', 'male', ['ino' => '+ino', 'fallow_pale' => 'flpflp'], ['inbreedingGen' => 1]), $full('f', 'female', ['orangeface' => '+of', 'fallow_pale' => 'flpflp'], ['inbreedingGen' => 1])], 'orangefaced_lutino')) === [false, [3, 3]],
            '隠れて持つと禁止になる系統を言う' => $plan([$full('m1', 'male', ['ino' => '+ino', 'fallow_pale' => '+flp'], ['inbreedingGen' => 1]), $full('f1', 'female', ['orangeface' => '+of', 'fallow_pale' => '+flp'], ['inbreedingGen' => 1]), $full('m2', 'male', ['ino' => '+ino', 'fallow_pale' => '+flp'], ['inbreedingGen' => 1]), $full('f2', 'female', ['orangeface' => '+of', 'fallow_pale' => '+flp'], ['inbreedingGen' => 1])], 'orangefaced_lutino')['finalHealth']['carriers'] === ['fallow'] && $lead['finalHealth']['carriers'] === [],
            '見た目で選べない子と、選べる子を分ける' => array_map(fn($x) => array_column($x['carries'], 'lookalike', 'locus'), $plan([$full('m', 'male', ['parblue' => '+aq']), $full('f', 'female', ['dark' => 'Dd'])], 'aqua_dark')['finalParents']) === ['male' => ['parblue' => true], 'female' => ['parblue' => true]],
            '1因子の目標では、2因子の子を残さない' => (function ($p) { return array_column($p['pairs'][0]['carries'], 'single', 'locus'); })($plan([$full('m', 'male', ['dark' => 'Dd']), $full('f', 'female', ['dark' => 'Dd', 'opaline' => 'opW'])], 'opaline_darkgreen')) === ['dark' => true],
            '息子と娘で違う割合は、性別ごとに出す' => $lead['pairs'][0]['sexPercent'] === ['male' => '100.0', 'female' => '0.0'] && $lead['pairs'][1]['sexPercent'] === null,
            '見分けられない目標を言う' => $plan([$full('m', 'male', ['pied_dom' => 'Pi+']), $full('f', 'female', ['cinnamon' => 'cinW'])], 'pied_dom_cinnamon_green')['mixed'] === ['cinnamon', 'pied_dom'] && $lead['mixed'] === [],
            '緑の目標に足りないのは + だけ' => array_column($plan([$full('m', 'male', ['parblue' => 'aqaq']), $full('f', 'female', ['parblue' => 'aqaq'])], 'green')['missing'], 'alleles', 'locus') === ['parblue' => ['+']],
            '続けがけの上限だけで外れたことを分ける' => $over['limited'] === true && $plan([$full('m', 'male', [], $of('p', 'q')), $full('f', 'female', ['parblue' => 'aqaq', 'dark' => 'Dd'], $of('p', 'q'))], 'aqua')['limited'] === false,
            // 並びの先頭どうしでは半兄弟になる。確率の低い組を1番目にすれば、血縁の無い2組がある
            '最後が近すぎるなら、並びの後ろの組も1番目として試し、手持ちへ掛けるほうが血縁が薄ければそちらにする' => $wide['finalF'] === 0.03125 && $pick($wide)[0] === ['m1', 'f2'] && $wide['finalParents']['female']['bird'] === 'f1' && $wide['finalStop'] === null,
            'この組からはまだ出ないことを言う' => $far['finalStop'] === 'later',
            '生まれる子の割合は、残すと書いたものを全部持つ子の割合' => array_map(fn($r) => $r['percent'], $half['pairs']) === [null] && array_map(fn($r) => $r['percent'], $lead['pairs']) === ['50.0', '50.0', '50.0'],
            '2通りに読める個体しか持たない変異は、手持ちと言い切らない' => $maybe('Dd') === false && $maybe(null) === true,
            '「不明」の座位しだいで当てはまる注意を、組に添える' => array_column($risky['pairs'][0]['ifUnknown'], 'rule') === ['lineage_exceeded'] && $lead['pairs'][0]['ifUnknown'] === [],
            '確率が同じなら、健康の注意の軽い組が先' => $calm['pairs'][0]['female'] === 'late',
            '並べ方が決まっていないことを言う' => $phase([]) === true && $phase(['Z_linked' => ['Z1' => ['cinnamon' => 'cin', 'ino' => '+', 'opaline' => 'op'], 'Z2' => ['cinnamon' => '+', 'ino' => '+', 'opaline' => '+']]]) === false,
            '羽色だけの個体は、羽色どおりに読む' => $blank['oneGeneration'] === true,
            // R19-12-1: ルチノーでダイリュートの雄（inoino・dildil）× 野生型の雌。子は全部 +dil、息子は全部 +ino、娘は全部 inoW（+ を持つ娘は生まれない）。
            // 目標ダイリュートグリーンの最後の組は「息子（dil）× 別の組の娘（dil）」。行は、その性別の子に残すもの（dil、子の 100%）を言う
            // （以前は、性別を分けずに「dil と INO の +、50%（雄 100・雌 0）」と書き、雌 0% の組から娘を最後の親に取った）
            '2世代の計画の行は、最後の組で使う性別の子に残すものを言う（ルチノーの父の娘に「INO の +」を求めない）' => (function () use ($full, $plan) {
                $cock = fn(string $id) => $full($id, 'male', ['ino' => 'inoino', 'dilute' => 'dildil']);
                $cut = fn(array $c) => array_map(fn($k) => [$k['locus'], $k['alleles']], $c);
                $said = function (array $p) use ($cut): array {
                    $out = [$p['generations']];
                    foreach ($p['finalParents'] as $from) { $row = $p['pairs'][$from['pair'] - 1]; $out[] = [$cut($row['carries']) === $cut($from['carries']), $cut($row['carries']), $row['percent'], $row['sexPercent']]; }
                    return $out;
                };
                $dil = [true, [['dilute', ['dil']]], '100.0', null];
                return $said($plan([$cock('L1'), $cock('L2'), $full('F1', 'female', []), $full('F2', 'female', [])], 'dilute_green')) === [2, $dil, $dil]   // 2組の子どうし
                    && $said($plan([$cock('L1'), $full('F1', 'female', [])], 'dilute_green')) === [2, $dil, $dil];                                     // 1組の子どうし（息子にも娘にも、残すものは同じ）
            })(),
        ]);
    });
    $reg('Phase posterior: what a look rules out, and a mate nobody recorded, worked out by hand', function () use ($bad) {
        $U = AgapornisLoci::RECORD_UNKNOWN_LOCI; $calc = new GeneticsCalculator();
        $rec = fn(string $sex, ?string $colour, array $g = []) => ['sex' => $sex, 'phenotype' => $colour === null ? [] : ['baseColor' => $colour, 'darkness' => 'none'], 'genotype' => $g];
        $cis = fn(array $r, string $group) => round(array_sum(array_column(array_filter($r[$group]['arrangements'], fn($a) => substr($a['label'], -4) === ' / +'), 'probability')), 5);   // 変異アレルが同じ染色体に載る並べ方
        // +cin +op の父 × cin·op の母の、息子8羽: 片方だけ6羽・両方1羽・どちらも無し1羽。羽色だけの記録も、遺伝子型の記録と同じ答え
        $r = AgapornisLoci::rate('cinnamon', 'opaline');
        $dam = $rec('female', 'opaline_cinnamon_green', ['opaline' => 'opW', 'cinnamon' => 'cinW', 'ino' => '+W', $U => []]);
        $sire = $rec('male', 'green', ['opaline' => '+op', 'cinnamon' => '+cin', 'ino' => '++', $U => []]);
        $sons = [['opaline_green', 3, 'opop', '+cin'], ['cinnamon_green', 3, '+op', 'cincin'], ['green', 1, '+op', '+cin'], ['opaline_cinnamon_green', 1, 'opop', 'cincin']];
        $brood = function (bool $full) use ($sons, $rec, $dam, $U): array {
            $out = [];
            foreach ($sons as [$colour, $n, $op, $cin]) for ($i = 0; $i < $n; $i++) $out[] = ['bird' => $rec('male', $colour, $full ? ['opaline' => $op, 'cinnamon' => $cin, 'ino' => '++', $U => []] : []), 'mate' => $dam, 'mateKey' => '1'];
            return $out;
        };
        $want = round($r ** 6 * (1 - $r) ** 2 / ($r ** 6 * (1 - $r) ** 2 + (1 - $r) ** 6 * $r ** 2), 5);
        // ダーク1因子・アクア1本のオス（組換え率 r）。相手の記録は無い
        [$q, $s] = [(1 - AgapornisLoci::rate('dark', 'parblue')) / 2, AgapornisLoci::rate('dark', 'parblue') / 2];
        $dark = $rec('male', 'darkgreen', ['dark' => 'Dd', 'parblue' => '+aq', $U => []]);
        $kid = fn(string $d, string $p, ?string $key) => ['bird' => $rec('female', null, ['dark' => $d, 'parblue' => $p, $U => []] + array_map(fn($l) => AgapornisLoci::wildGenotype($l, 'female'), array_combine(array_keys(AgapornisLoci::LOCI), array_keys(AgapornisLoci::LOCI)))), 'mate' => null] + ($key === null ? [] : ['mateKey' => $key]);
        $two = fn(?string $a, ?string $b) => $cis($calc->phasePosterior(...kinOf($dark, null, null, [$kid('DD', '+aq', $a), $kid('dd', '++', $b)])), 'autosomal_1');
        // 父は、羽色（グリーン）だけの記録: どの変異も2本はそろっていない。+cin +ino の息子
        $split = $rec('male', 'green', ['cinnamon' => '+cin', 'ino' => '+ino', 'opaline' => '++', $U => []]);
        $seen = $calc->phasePosterior(...kinOf($dark, null, null, [['bird' => $rec('female', 'green')]]))['autosomal_1'];
        return $bad([
            '羽色だけで記録した息子でも、遺伝子型の記録と同じ' => $cis($calc->phasePosterior(...kinOf($sire, null, null, $brood(false))), 'Z_linked') === $want && $cis($calc->phasePosterior(...kinOf($sire, null, null, $brood(true))), 'Z_linked') === $want,
            // d+ を渡し相手が d（1/2）か、d·aq を渡し相手が d·+（1/6）: q = (1 − r)/2、s = r/2 として、cis q/2 + s/6、trans s/2 + q/6
            'グリーンの子1羽は、アクアを2本持たないことの証拠' => $cis(['autosomal_1' => $seen], 'autosomal_1') === round(($q / 2 + $s / 6) / (1 / 3), 5) && $seen['informative'],
            '羽色も値も無い子は、証拠にならない' => !$calc->phasePosterior(...kinOf($dark, null, null, [['bird' => $rec('female', null, ['cinnamon' => 'cinW'])]]))['autosomal_1']['informative'],
            // 相手の染色体の組 36 通りを1つずつ仮定し、2羽の確率の積を取ってから足す（組換え率 14% で、別に書いた計算の答え）
            '記録の無い、同じ1羽との子は、相手の遺伝子型を通してつながる' => $two('1', '1') === 0.90789,
            '同じ相手か分からない子は、別々に見る' => $two('1', '2') === round(2 * $q, 5) && $two(null, null) === round(2 * $q, 5),
            // 父の組 15 通り（cin 3 × ino 5）から渡る確率の比: cis = 1 + 6、trans = 3 + 2
            '羽色だけの父も、証拠になる' => $cis($calc->phasePosterior(...kinOf($split, $rec('male', 'green'), null)), 'Z_linked') === round(7 / 12, 5),
            '記録の無い父母は、証拠にならない' => $cis($calc->phasePosterior(...kinOf($split, null, null)), 'Z_linked') === 0.5,
        ]);
    });
    $reg('Chicks that look alike: the record drafted from a result says "unknown" for dark and violet', function () use ($bad) {
        $rows = function (array $in): array {
            $r = (new GeneticsCalculator())->calculateOffspring($in + ['f_mode' => 'phenotype', 'm_mode' => 'phenotype', 'f_darkness' => 'none', 'm_darkness' => 'none', 'offspring_records' => 1]);
            $out = [];
            foreach ($r['phenotype'] as $o) if ($o['sex'] === 'female') $out[$o['colorKey']] = $o;
            return $out;
        };
        $say = fn(?array $o) => $o === null ? null : [$o['record']['genotype']['dark'] ?? null, $o['record']['genotype']['violet'] ?? null, $o['record']['colour'] ?? null, $o['twin']['en'] ?? null, isset($o['record']['haplotypes']['autosomal_1'])];
        $name = fn(string $k) => AgapornisLoci::displayName(AgapornisLoci::colours()[$k], 'en');
        $both = $rows(['f_baseColor' => 'darkgreen', 'm_baseColor' => 'green']);        // ダークグリーンに見える父: ダーク1因子かバイオレット1因子
        $one = $rows(['f_baseColor' => 'darkgreen', 'f_darkness' => 'sf', 'm_baseColor' => 'green']);   // ダーク1因子と申告した父: バイオレットの子は出ない
        $aqua = $rows(['f_baseColor' => 'violet_aqua_dark', 'm_baseColor' => 'aqua']);   // アクア系では、ダークとバイオレットは別の色に見える
        $deep = $rows(['f_mode' => 'genotype', 'm_mode' => 'genotype', 'f_dark' => 'Dd', 'f_violet' => 'Vv', 'm_violet' => 'Vv']);   // Dd·Vv と dd·VV も紛れる
        $big = $rows(['f_mode' => 'genotype', 'm_mode' => 'phenotype', 'm_baseColor' => 'green', 'f_dark' => 'Dd', 'f_violet' => 'Vv', 'f_dilute' => '+dil', 'f_pied_rec' => '+pi', 'f_fallow_pale' => '+flp', 'f_fallow_bronze' => '+flb', 'f_edged' => '+Ed', 'f_orangeface' => '+of', 'f_ino' => '+ino', 'f_opaline' => '+op']);
        return $bad([
            'ダークグリーンとバイオレットグリーンが両方出うる組では、どちらの行も「不明」で、ダークグリーンとして登録する' => $say($both['darkgreen'] ?? null) === [null, null, null, $name('violet_green'), false] && $say($both['violet_green'] ?? null) === [null, null, 'darkgreen', $name('darkgreen'), false],
            'ただのグリーンの行は、そのまま記録する' => $say($both['green'] ?? null) === ['dd', 'vv', null, null, false],
            'もう一方が出ない組では、ダーク1因子と記録する' => !isset($one['violet_green']) && ($say($one['darkgreen'] ?? null)[0] ?? null) === 'Dd' && ($one['darkgreen']['twin'] ?? null) === null,
            'アクア系では、どちらも記録する' => ($say($aqua['aqua_dark'] ?? null)[0] ?? null) === 'Dd' && ($say($aqua['violet_aqua'] ?? null)[1] ?? null) === 'Vv',
            'バイオレットダークグリーンとDFバイオレットグリーンも同じ' => $say($deep['violet_darkgreen'] ?? null) === [null, null, null, $name('df_violet_green'), false] && $say($deep['df_violet_green'] ?? null) === [null, null, 'violet_darkgreen', $name('violet_darkgreen'), false],
            '組み合わせの多い交配（別の道で作る表）でも同じ' => ($big['darkgreen']['twin']['en'] ?? null) === $name('violet_green') && in_array('dark', $big['darkgreen']['record']['unknown'], true) && ($big['violet_green']['record']['colour'] ?? null) === 'darkgreen',
            '紛れるのは、ダーク・バイオレットの値がどちらかの側にちょうど合う、グリーン系だけ' => AgapornisLoci::violetTwin(['dark' => 'Dd', 'violet' => 'vv']) === [['dark' => 'dd', 'violet' => 'Vv'], true] && AgapornisLoci::violetTwin(['dark' => 'dd', 'violet' => 'Vv'])[1] === false
                && AgapornisLoci::violetTwin([]) === null && AgapornisLoci::violetTwin(['dark' => 'Dd', 'violet' => 'vv', 'parblue' => 'aqaq']) === null && AgapornisLoci::violetTwin(['dark' => 'Dd', 'violet' => 'vv', 'ino' => 'inoW']) === null,
        ]);
    });
    $reg('Test breeding: dark is judged alone only when violet is ruled out, whatever the colour of the bird', function () use ($bad) {
        $U = AgapornisLoci::RECORD_UNKNOWN_LOCI;
        $advice = function (string $colour, array $g) use ($U) {
            $r = (new FamilyEstimatorV3())->estimate(['sire' => ['sex' => 'male', 'phenotype' => ['baseColor' => $colour, 'darkness' => 'none'], 'genotype' => $g], 'dam' => null, 'offspring' => []], 'sire');
            $out = [];
            foreach ($r['testBreedings'] as $p) foreach ($p['loci'] as $l) if (in_array($l, ['dark', 'violet'], true)) $out[$l] = $p['recommendationKey'];
            return $out;
        };
        return $bad([
            'バイオレットが無いと分かっているルチノー: ダークだけの助言' => $advice('lutino', ['violet' => 'vv', $U => ['dark']]) === ['dark' => 'tb_dominant_dark'],
            'バイオレット1因子と分かっているルチノー: ダークグリーンに見える子では決まらない' => $advice('lutino', ['violet' => 'Vv', $U => ['dark']]) === ['dark' => 'tb_dark_or_violet'],
            'ダークが分かっているルチノー: バイオレットの助言（パーブルー系と組む）' => $advice('lutino', ['dark' => 'Dd', $U => ['violet']]) === ['violet' => 'tb_dominant_violet'],
            'どちらも分からないルチノー: まとめた1つの助言' => $advice('lutino', []) === ['dark' => 'tb_dark_or_violet', 'violet' => 'tb_dark_or_violet'],
        ]);
    });
    $reg('Colour names: every look of the basic palette has its own colour, and an English name shows the ALBS name', function () use ($bad) {
        $defs = AgapornisLoci::colours(); $labels = AgapornisLoci::labels('en'); $back = inner('AgapornisLoci', 'labelToKey')();
        $missing = [];
        foreach (['++', 'aqaq', 'tqtq', 'tqaq'] as $pb) foreach (['dd', 'Dd', 'DD'] as $d) {
            foreach (['+ph', 'phph'] as $ph) if (AgapornisLoci::findColorKey(['parblue' => $pb, 'dark' => $d, 'pale_headed' => $ph]) === null) $missing[] = "$pb $d $ph";
            foreach (['Vv', 'VV'] as $v) foreach ([['pied_dom' => 'Pi+'], ['edged' => 'EdEd']] as $x) if (AgapornisLoci::findColorKey(['parblue' => $pb, 'dark' => $d, 'violet' => $v] + $x) === null) $missing[] = "$pb $d $v " . key($x);
        }
        $lost = array_filter(array_keys($defs), fn($k) => ($back[$labels[$k]] ?? '') !== (string)$k || ($back[$defs[$k]['ja']] ?? '') !== (string)$k);
        global $translations;
        $dark = fn(string $lang, string $k, string ...$keys) => !array_filter($keys, fn($c) => !str_contains($translations[$lang][$k], AgapornisLoci::nameIn($defs[$c], $lang)));
        return $bad([
            'ペールヘッドの1因子・2因子と、バイオレット × パイド・エッジドは、パーブルー4 × ダーク3 のどれにも色がある: ' . implode(',', $missing) => !$missing,
            '因子の数を名前に書く' => $defs['sf_paleheaded_aqua']['en'] === 'SF Pale Headed Aqua' && $defs['paleheaded_aqua']['en'] === 'DF Pale Headed Aqua' && $defs['paleheaded_lutino']['ja'] === 'DFペールヘッドルチノー',
            'ALBS では別の鳥の名前になる色' => $labels['darkgreen'] === 'Dark Green (ALBS: Medium Green)' && $labels['olive'] === 'Olive (ALBS: Dark Green)' && $labels['cinnamon_ino_green'] === $defs['cinnamon_ino_green']['en'],
            '出典ではダーク1因子の鳥を指す名前には「ダークなし」を添える（パーブルー系・バイオレット1因子・ダークなしの12色だけ。グリーン系・ダークのある色・2因子には添えない）' =>
                ($plain = array_keys(array_filter(AgapornisLoci::labels('ja'), fn($n) => str_contains($n, 'ダークなし')))) === array_keys(array_filter($defs, fn($d) => ($d['genotype']['violet'] ?? '') === 'Vv' && $d['genotype']['dark'] === 'dd' && $d['genotype']['parblue'] !== '++'))
                && count($plain) === 12 && !array_diff(['violet_seagreen', 'opaline_violet_aqua', 'violet_pied_dom_turquoise', 'violet_edged_seagreen'], $plain)
                && AgapornisLoci::labels('ja')['violet_turquoise'] === 'バイオレットターコイズ (ダークなし)' && $defs['violet_turquoise']['ja'] === 'バイオレットターコイズ'
                && $labels['violet_aqua'] === 'Violet Aqua (no Dark; ALBS: Violet Par-Blue)' && AgapornisLoci::labels('de')['violet_aqua'] === $labels['violet_aqua'],
            '日本語の名前には ALBS 名を添えない' => AgapornisLoci::labels('ja')['darkgreen'] === 'ダークグリーン',
            '画面の名前から、同じ色に戻れる: ' . implode(',', array_slice($lost, 0, 3)) => !$lost,
            '濃さ欄の例は、羽色の名前と同じ' => !array_filter(array_keys($translations), fn($l) => !$dark($l, 'dark_sf', 'darkgreen', 'aqua_dark') || !$dark($l, 'dark_df', 'olive', 'aqua_olive')),
            '欧文の言語では Pallid と書く（翻訳した語にしない）' => AgapornisLoci::lineageNames()['pallid']['en'] === 'Pallid',
        ]);
    });
    $reg('Tables that follow the locus list: founders of a plan, hens of an estimate, and the three rates on Z', function () use ($bad) {
        $of = inner(new PathFinder(), 'getAlleleColorKey');
        $threw = function (callable $f, string $class): bool { try { $f(); } catch (Throwable $e) { return $e instanceof $class; } return false; };
        $wrong = [];
        foreach (AgapornisLoci::LOCI as $l => $cfg) {
            $wild = AgapornisLoci::wildAllele($l);
            foreach (array_keys($cfg['alleles']) as $a) if ($a !== $wild) {
                $got = AgapornisLoci::splitGenotype($l, AgapornisLoci::colours()[$of($l, $a . $a)]['genotype'][$l] ?? '') ?? [];
                if (!in_array((string)$a, $got, true)) $wrong[] = "$l $a";
            }
        }
        $hemi = [];
        foreach (AgapornisLoci::colours() as $c => $_) foreach ((new GenotypeEstimator())->estimate('female', (string)$c, 'unknown')['loci'] as $x) {
            $n = count(array_diff(AgapornisLoci::splitGenotype($x['locusKey'], $x['genotype']) ?? [], ['W']));
            if (AgapornisLoci::isSexLinked($x['locusKey']) && $n !== 1) $hemi[] = "$c {$x['locusKey']}";
        }
        return $bad([
            '始祖の色は、要る変異を持つ: ' . implode(',', $wrong) => !$wrong,
            '始祖の色の例' => [$of('ino', 'pldW'), $of('dark', 'Dd'), $of('dark', 'DD'), $of('parblue', 'tqaq'), $of('pied_dom', 'PiPi'), $of('violet', 'VV')] === ['pallid_green', 'darkgreen', 'olive', 'seagreen', 'pied_dom_green', 'violet_aqua'],
            '色が無い変異は、グリーンにせず止める' => $threw(fn() => $of('opaline', '+op' . 'x'), 'LogicException'),
            'メスの伴性座位は、どの羽色でもアレル1つ: ' . implode(',', array_slice($hemi, 0, 3)) => !$hemi,
            '近交の説明文（全兄弟・半兄弟・いとこに相当）は、区切りの値と合う' => (function () {
                $rule = AgapornisLoci::HEALTH_RULES['inbreeding'];
                $f = fn(array $flat) => (new PairEvaluator([]))->offspringInbreeding($flat, $flat);
                // 半兄弟: 父が同じ。いとこ: 祖父母1組が同じ → 全兄弟の 1/4
                return $rule['critical'] === $f(['a', 'b']) && $rule['high'] === $f(['a', 'b']) / 2 && $rule['moderate'] === $f(['a', 'b']) / 4;
            })(),
            '訳の無い項目は英語で出る（日本語へ戻らない）' => (function () {
                global $translations; $keep = $translations; $get = $_GET;
                $_GET['lang'] = 'de'; unset($translations['de']['male'], $translations['de']['pf_expressing']);
                $got = [t('male'), t_pf('pf_expressing'), getLangDict()['male']]; $want = [$keep['en']['male'], $keep['en']['pf_expressing'], $keep['en']['male']];
                $translations = $keep; $_GET = $get;
                return $got === $want;
            })(),
            '両立する3つの組換え率' => inner('AgapornisLoci', 'doubleRecombination')(0.1, 0.2, 0.26) > 0.0199 && abs(inner('AgapornisLoci', 'doubleRecombination')(0.1, 0.2, 0.26) - 0.02) < 1e-12 && inner('AgapornisLoci', 'doubleRecombination')(0.03, 0.30, 0.33) < 1e-12,
            '両立しない3つの組換え率は、丸めずに止める' => $threw(fn() => inner('AgapornisLoci', 'doubleRecombination')(0.03, 0.40, 0.33), 'DomainException') && $threw(fn() => inner('AgapornisLoci', 'doubleRecombination')(0.03, 0.30, 0.40), 'DomainException'),
        ]);
    });
    $reg('PathFinder: the last pairing says what the steps leave out', function () use ($bad) {
        $path = fn(string $k) => (new PathFinder())->findPath($k);
        $notes = fn(string $k) => (function ($r) { $p = $r['scenario']['phases']; return array_column(end($p)['pairings'][0]['cautions'] ?? [], 'params', 'key'); })($path($k));
        $sg = $notes('creamino_seagreen'); $own = $path('violet_aqua');
        $calc = (new GeneticsCalculator())->calculateOffspring(['f_parblue' => 'aqaq', 'm_parblue' => 'aqaq', 'f_violet' => 'Vv', 'm_violet' => 'vv', 'no_filter' => 1]);
        $share = array_sum(array_column(array_filter($calc['genotype'], fn($r) => $r['name'] === AgapornisLoci::shownNames(AgapornisLoci::colours()['violet_aqua'])), 'probability'));
        return $bad([
            'シーグリーン複合: 要る2つのアレルと、系統ごとの始祖の色' => ($sg['pf_caution_two_alleles'] ?? null) == ['a' => 'tq', 'b' => 'aq', 'color_a' => ['colour' => 'turquoise'], 'color_b' => ['colour' => 'aqua']],
            'バイオレット2因子のシーグリーン複合: 先にある VV の座位で打ち切らない' => ($notes('opaline_df_violet_seagreen_olive')['pf_caution_two_alleles']['a'] ?? '') === 'tq',
            '最後の両親が2つのアレルをどちらも持つ計画では、「どちらか1つしか持たない」と言わない' => !isset($notes('df_violet_seagreen')['pf_caution_two_alleles']),
            // パリッドアクアダーク: 組換え 14%。オスは +aq・Dd の cis、メスはダーク無し。見た目が同じ子のうちの割合は、オス 14%・メス 86%
            '最後の組は、確率を計算した親のとおりに書く' => (function ($r) use ($notes) {
                $genes = fn(array $params) => implode(' + ', array_map(fn($g) => AgapornisLoci::geneText($g, 'en'), $params['genes']));
                $p = $r['scenario']['phases']; $pair = end($p)['pairings'][0]; $final = $r['evaluation']['final'];
                return $genes($pair['male_note_params']) === 'Parblue +aq + Dark Factor Dd + INO +pld' && $genes($pair['female_note_params']) === 'Parblue +aq + INO pldW' && !isset(end($p)['description_key'])
                    && $final['parentShare'] === ['male' => 0.07, 'female' => 0.43] && $notes('pallid_aqua_dark')['pf_caution_alike']['shares'] === '♂ 14.0% / ♀ 86.0%';
            })($path('pallid_aqua_dark')),
            // ダークグリーンとバイオレットグリーンは同じに見える: 娘の半分ずつなので 50%
            '紛れる2色を、同じ見た目に数える' => $notes('violet_darkgreen')['pf_caution_alike']['shares'] === '♀ 50.0%',
            '見た目で選べる子には、紛れる注意を出さない' => !isset($notes('cinnamon_darkgreen')['pf_caution_alike']),
            // ダークグリーンのオス × シナモンのメス → 1世代目のオスは半分がダークグリーンのスプリット。その娘ではなく、シナモンのオス × ダークグリーンのメスなら、娘の半分（全体の 25%）がもう目標
            '途中の世代で、もう目標の色が出ることを言う' => (function ($r) {
                $c = array_column($r['scenario']['phases'][0]['pairings'][0]['cautions'], null, 'key');
                return ($c['pf_note_early']['params']['p'] ?? null) === '25.0' && ($c['pf_note_early']['info'] ?? false) === true;
            })($path('cinnamon_darkgreen')) && !isset(array_column($path('pallid_aqua_dark')['scenario']['phases'][0]['pairings'][0]['cautions'] ?? [], null, 'key')['pf_note_early']),
            '色名が紛れる始祖の注意と、途中で目標が出る知らせの両方が残る' => count($path('cinnamon_darkgreen')['scenario']['phases'][0]['pairings'][0]['cautions']) === 2,
            '1つの系統だけなら兄妹になる' => ($sg['pf_caution_siblings']['f'] ?? '') === '25.00' && isset($notes('aqua')['pf_caution_siblings']) && !isset($notes('opaline_aqua')['pf_caution_two_alleles']),
            '1世代で終わる計画・伴性の1座位には付けない' => $notes('seagreen') === [] && $notes('lutino') === [],
            'バイオレットアクアは1世代（目標の個体 × アクア）' => $own['minGenerations'] === 1 && $own['scenario']['phases'][0]['pairings'][0]['female_key'] === 'aqua' && $own['scenario']['phases'][0]['pairings'][0]['male_key'] === 'violet_aqua',
            'その組の半分が目標になる（交配計算）' => abs($share / array_sum(array_column($calc['genotype'], 'probability')) - 0.5) < 1e-9,
            '野生型は0世代' => $path('green')['minGenerations'] === 0,
        ]);
    });
    $reg('Calculator: a phase that cannot be used is reported, and what a chick hides is listed by locus', function () use ($bad) {
        $calc = new GeneticsCalculator();
        // 相の指定が使えるのは、ヘテロが2座位でどちらも野生型を持つときだけ。シーグリーン（tq/aq）は、どちらを「変異が同じ染色体」と読むか決まらない
        $said = fn(string $parblue, string $phase) => array_column($calc->calculateOffspring(['f_dark' => 'Dd', 'f_parblue' => $parblue, 'f_a1_phase' => $phase, 'm_parblue' => 'aqaq'])['notices'] ?? [], 'value', 'code');
        // 父 +aq・ino/ino × 母 野生型: 息子は全員 ino を隠し持ち、aq は半分だけが持つ。娘は見た目が ino なので、隠しているのは aq だけ
        $rows = $calc->calculateOffspring(['f_parblue' => '+aq', 'f_ino' => 'inoino', 'offspring_records' => 1])['phenotype'];
        $hidden = array_map([GeneticsCalculator::class, 'hiddenCarriers'], array_column($rows, null, 'sex'));
        // INO どうしの組（子はみな INO）。DD × Dd の子は Dd か DD、flb/flb × +flb の子は +flb か flb/flb で、どちらも全員が持つ
        $list = function (array $in) use ($calc): array {
            $r = GeneticsCalculator::hiddenCarriers($calc->calculateOffspring($in + ['f_ino' => 'inoino', 'm_ino' => 'inoW', 'offspring_records' => 1])['phenotype'][0]);
            foreach ($r as &$rows) foreach ($rows as &$x) sort($x[2]);
            return $r;
        };
        $form = fn(array $r) => array_map(function ($x) { usort($x[2], fn($a, $b) => strcasecmp($a, $b) ?: strcmp($b, $a)); return $x; }, $r);
        $ino = ['DD' => $form($list(['f_dark' => 'DD', 'm_dark' => 'Dd'])['all']), 'dd' => $list([])['all'], 'some' => $list(['f_pied_dom' => 'Pi+'])['some'],
            'flb' => $list(['f_fallow_bronze' => 'flbflb', 'm_fallow_bronze' => '+flb'])['all'],
            'open' => $list(['f_dark' => 'Dd'])['some']];
        $many = ['f_opaline' => '+op', 'f_cinnamon' => '+cin', 'f_parblue' => 'tqaq', 'm_parblue' => 'tqaq', 'f_dark' => 'Dd', 'm_dark' => 'Dd', 'f_violet' => 'Vv', 'm_violet' => 'Vv', 'f_orangeface' => '+of', 'm_orangeface' => '+of', 'f_pale_headed' => '+ph', 'm_pale_headed' => '+ph',
            'f_pied_dom' => 'Pi+', 'm_pied_dom' => 'Pi+', 'f_edged' => '+Ed', 'm_edged' => '+Ed', 'f_dilute' => '+dil', 'm_dilute' => '+dil', 'f_pied_rec' => '+pi', 'm_pied_rec' => '+pi'];
        $cut = $calc->calculateOffspring($many + ['f_ino' => 'inoino', 'm_ino' => 'inoW', 'offspring_records' => 1]);
        $big = array_filter(GeneticsCalculator::hiddenCarriers($cut["phenotype"][0])["some"], fn($x) => in_array($x[0], ['dark', 'pied_dom'], true));
        return $bad([
            '使えない相を選んだら、選んだ相とともに知らせる' => $said('tqaq', 'cis') === ['phase_not_used' => 'cis'] && $said('tqaq', 'trans') === ['phase_not_used' => 'trans'],
            '相を選んでいなければ知らせない' => $said('tqaq', '') === [],
            '使えた相は知らせない' => $said('+aq', 'cis') === [] && $said('+aq', 'trans') === [],
            '息子: 全員が持つ ino と、一部だけが持つ aq' => $hidden['male'] === ['all' => [['ino', 'ino', []]], 'some' => [['parblue', 'aq', []]]],
            '娘: 一部だけが持つ aq' => $hidden['female'] === ['all' => [], 'some' => [['parblue', 'aq', []]]],
            '野生型アレルは隠した変異に数えず、記録の無い座位は一部として挙げる' => GeneticsCalculator::hiddenCarriers(['splits' => ['+', 'op']]) === ['all' => [], 'some' => [['opaline', 'op', []]]],
            'INO の子: 見えないダーク・パイド・ファローも挙げ、持つ遺伝子型を付ける' => $ino['DD'] === [['dark', 'D', ['Dd', 'DD']]] && $ino['dd'] === [] && $ino['some'] === [['pied_dom', 'Pi', ['Pi+']]] && $ino['flb'] === [['fallow_bronze', 'flb', ['+flb', 'flbflb']]],
            '持たない子もいるなら一部と言う' => $ino['open'] === [['dark', 'D', ['Dd']]],
            '遺伝子型の一覧を省く計算でも挙げる' => count($big) === 2 && count(array_values($big)[0][2]) === 2,
        ]);
    });
    $reg('Notation: the key to the symbols names every allele of every locus', function () use ($bad) {
        $n = AgapornisLoci::notation('ja'); $en = AgapornisLoci::notation('en');
        $mutant = [];
        foreach (AgapornisLoci::LOCI as $l => $c) foreach (array_keys($c['alleles']) as $a) if ($a !== AgapornisLoci::wildAllele($l)) $mutant[] = (string)$a;
        return $bad([
            '変異アレルが1つも欠けず、記号が重ならない' => array_map('strval', array_keys($n['alleles'])) === $mutant && count($mutant) === 16,
            '1つの座位に変異が2つあれば、座位でなくアレルの名前' => [$n['alleles']['tq'], $n['alleles']['aq'], $n['alleles']['pld'], $en['alleles']['cin']] === ['ターコイズ', 'アクア', 'パリッド', 'Cinnamon'],
            '野生型の記号と、伴性の座位' => $n['wild'] === ['+', 'd', 'v'] && $en['sexLinked'] === ['INO', 'Opaline', 'Cinnamon'],
            '例' => $en['pair'] === ['tqaq', ['Turquoise', 'Aqua']] && $n['hen'] === ['+W', 'inoW'],
        ]);
    });
    $reg('BreedingPlan: chances, order and what is missing, worked out by hand', function () use ($bad, $bird, $of) {
        $plan = fn(string $target, array $birds) => (new BreedingPlan($birds, $target))->make();
        $list = fn(array $p) => array_map(fn($x) => $x['male'] . '×' . $x['female'] . ' ' . ($x['percent'] ?? '-') . ($x['range'] ? '(' . implode('–', $x['range']) . ')' : ''), $p['pairs']);
        $g = fn(array $x, string $sex) => ['genotype' => $x + AgapornisLoci::genotypeData()['byColor']['green'][$sex]];
        $cinOp = fn(string $id, array $more) => $bird($id, 'male', 'green', $g(['cinnamon' => '+cin', 'opaline' => '+op'] + $more, 'male'));
        $z = fn(array $h) => $h + ['cinnamon' => '+', 'ino' => '+', 'opaline' => '+'];
        $aq = [$bird('m1', 'male', 'aqua'), $bird('m2', 'male', 'green', $g(['parblue' => '+aq'], 'male')), $bird('f1', 'female', 'aqua'), $bird('f2', 'female', 'green', $g(['parblue' => '+aq'], 'female'))];
        $sib = [$bird('m', 'male', 'aqua', $of('s', 't')), $bird('f', 'female', 'aqua', $of('s', 't'))];
        $gap = $plan('aqua', [$bird('m1', 'male'), $bird('m2', 'male'), $bird('f1', 'female', 'aqua'), $bird('f2', 'female', 'aqua')]);
        $lone = $plan('aqua', [$bird('m', 'male'), $bird('f', 'female', 'aqua')]);
        $none = $plan('opaline_aqua', [$bird('m', 'male'), $bird('f', 'female', 'aqua')]);
        $all = fn(string $sex) => array_map(fn($x) => AgapornisLoci::wildGenotype($x, $sex), array_combine($k = array_keys(AgapornisLoci::LOCI), $k));
        $noneSure = $plan('opaline_aqua', [$bird('m', 'male', 'green', ['genotype' => $all('male') + [AgapornisLoci::RECORD_UNKNOWN_LOCI => []]]), $bird('f', 'female', 'aqua', ['genotype' => ['parblue' => 'aqaq', AgapornisLoci::RECORD_UNKNOWN_LOCI => []] + $all('female')])]);
        $hidden = ['genotype' => [AgapornisLoci::RECORD_UNKNOWN_LOCI => array_keys(AgapornisLoci::LOCI)]];
        $seen = $plan('darkgreen', [$bird('m', 'male', 'darkgreen', $hidden), $bird('f', 'female', 'green', $hidden)]);
        $status = fn(array $p) => array_column($p['missing'], 'status', 'locus');
        $refused = array_column((new BreedingPlan([], 'no_such_colour'))->make()['errors'] ?? [], 'code') === ['colour_unknown'];
        return $bad([
            '確率の順' => $list($plan('aqua', $aq)) === ['m1×f1 100.0', 'm1×f2 50.0', 'm2×f1 50.0', 'm2×f2 25.0'],
            '雄が居ない' => $plan('aqua', [$aq[2]])['error'] === 'need_both_sex' && $plan('aqua', [])['error'] === 'need_both_sex',
            '全兄妹だけ' => $plan('aqua', $sib)['error'] === 'target_pairs_too_close' && $plan('aqua', $sib)['pairs'] === [],
            'INO の上限を超える組は後ろ' => array_column($plan('lutino', [$bird('m1', 'male', 'lutino', ['inbreedingGen' => 2]), $bird('m2', 'male', 'green', $g(['ino' => '+ino'], 'male')), $bird('f', 'female', 'lutino')])['pairs'], 'male') === ['m2', 'm1'],
            'cis' => $list($plan('opaline_cinnamon_green', [$cinOp('m', ['Z_linked' => ['Z1' => $z(['cinnamon' => 'cin', 'opaline' => 'op']), 'Z2' => $z([])]]), $bird('f', 'female')])) === ['m×f 16.8'],
            'trans' => $list($plan('opaline_cinnamon_green', [$cinOp('m', ['Z_linked' => ['Z1' => $z(['cinnamon' => 'cin']), 'Z2' => $z(['opaline' => 'op'])]]), $bird('f', 'female')])) === ['m×f 8.3'],
            '相が不明' => $list($plan('opaline_cinnamon_green', [$cinOp('m', []), $bird('f', 'female')])) === ['m×f 12.5(8.3–16.8)'],
            // 相は、登録の父母の記録から決まる: 父がシナモンとオパーリンなら cis、父がシナモン・母がオパーリンなら trans。記録に書かれた並べ方の確率は使わない
            '父母の記録から決まる相' => array_map(fn($p) => $list($plan('opaline_cinnamon_green', [['pedigree' => ['sire' => 'gs', 'dam' => 'gd']] + $cinOp('m', [AgapornisLoci::RECORD_PHASE_WEIGHTS => ['Z_linked' => [
                [$z(['cinnamon' => 'cin', 'opaline' => 'op']), $z([]), 0.5], [$z(['cinnamon' => 'cin']), $z(['opaline' => 'op']), 0.5]]]]), $bird('f', 'female'), ['away' => true] + $bird('gs', 'male', $p[0]), ['away' => true] + $bird('gd', 'female', $p[1])])),
                [['opaline_cinnamon_green', 'green'], ['cinnamon_green', 'opaline_green']]) === [['m×f 16.8'], ['m×f 8.3']],
            '間の世代: 組と、最後の世代の近交係数。子どうし（25%）より、血縁の無い手持ちのアクアに掛ける（50%）ほうを選ぶ' => !$gap['oneGeneration'] && $list($gap) === ['m1×f1 100.0', 'm1×f2 100.0', 'm2×f1 100.0'] && $gap['finalParents']['female']['bird'] === 'f2' && $gap['finalF'] === 0.0 && $gap['relatedness'] === null,
            '組が1つなら、その子どうし（全兄妹）' => $lone['finalF'] === 0.25 && $list($lone) === ['m×f 100.0'],
            '足りない座位' => $status($lone) === ['parblue' => 'needs_generation'] && $status($none) === ['parblue' => 'needs_generation', 'opaline' => 'unknown'] && $status($noneSure) === ['parblue' => 'needs_generation', 'opaline' => 'absent'] && $noneSure['finalF'] === null,
            '半兄妹になる2組' => (fn($p) => [$p['relatedness'], $p['finalF']])($plan('aqua', [$bird('m', 'male'), $bird('f1', 'female', 'aqua', $of('p', 'q')), $bird('f2', 'female', 'aqua', $of('p', 'q'))])) === ['related', 0.1875],   // 母どうしが姉妹なので、半兄妹の例の値（12.5%）より近い
            '半兄妹になる2組（父どうしは他人）' => (function () { $b = fn($id, $sex, $g) => ['id' => $id, 'sex' => $sex, 'genotype' => AgapornisLoci::overlay($sex, $g) + [AgapornisLoci::RECORD_UNKNOWN_LOCI => []], 'observed' => [], 'pedigree' => []];
                $p = (new BreedingPlan([$b('w', 'female', []), $b('v', 'male', ['violet' => 'Vv']), $b('q', 'male', ['parblue' => 'aqaq'])], 'violet_aqua'))->make(); return [$p['relatedness'], $p['finalF']]; })() === ['half_siblings', 0.125],
            '羽色だけの記録: 羽色どおりに読んだ座位と、仮定した座位' => $list($seen) === ['m×f 25.0(0.0–50.0)'] && $seen['pairs'][0]['averaged'] === ['dark', 'violet'] && $seen['pairs'][0]['named'] === [] && in_array('parblue', $seen['pairs'][0]['assumed'], true),
            '壊れた記録・番号の無い個体は数えない（番号は、整数でも読む。組の評価と同じ）' => array_slice($plan('aqua', ['x', ['sex' => 'male'], ['id' => 5, 'sex' => 'male'], ['id' => '', 'sex' => 'male'], ...$aq]), 1, 2) === ['males' => 3, 'females' => 2],
            '羽色の無い壊れた記録: 読めた座位は仮定と言わず、読めない座位は言う' => (fn($a) => in_array('parblue', $a, true) && !in_array('dark', $a, true))($plan('darkgreen', [$bird('m', 'male', 'green', ['observed' => [], 'genotype' => ['parblue' => 'zz', 'dark' => 'Dd']]), $bird('f', 'female')])['pairs'][0]['assumed'] ?? []),
            '座位ごとには足りるが1組でそろわない' => (fn($p) => [$p['combinationOnly'], $p['oneGeneration'], $p['missing']])($plan('opaline_aqua', [$bird('m1', 'male', 'opaline_green'), $bird('m2', 'male', 'aqua'), $bird('f1', 'female', 'opaline_green'), $bird('f2', 'female', 'aqua')])) === [true, false, []]
                && $lone['combinationOnly'] === false && $plan('aqua', $aq)['combinationOnly'] === false,
            '出ない目標で、組める組も無い（全兄妹だけ）' => $plan('opaline_aqua', $sib)['error'] === 'all_pairs_too_close',
            '間の世代も、読み方ごとの確率の平均（ダークグリーンに見える雌: Dd か、バイオレット）' => $list($plan('olive', [$bird('m', 'male'), $bird('f', 'female', 'darkgreen', $hidden)])) === ['m×f 25.0(0.0–50.0)'],
            '間の世代は、INO の上限を超える組だけを外す' => $list($plan('creamino', [$bird('m', 'male', 'lutino'), $bird('f1', 'female', 'creamino', ['inbreedingGen' => 2]), $bird('f2', 'female', 'creamino')])) === ['m×f2 100.0'],
            '確率も近交係数も同じなら、目標の遺伝子を多く持つ組が先' => array_map(fn($p) => implode(' ', array_map(fn($x) => $x['male'] . $x['female'], $p['pairs'])), [
                $plan('darkgreen', [$bird('m1', 'male', 'green', $g(['dark' => 'Dd'], 'male')), $bird('m2', 'male'), $bird('f1', 'female'), $bird('f2', 'female', 'green', $g(['parblue' => 'tqtq', 'dark' => 'Dd'], 'female'))]),
                $plan('lutino', [$bird('m1', 'male', 'green', $g(['ino' => 'pldino'], 'male')), $bird('m2', 'male', 'green', $g(['parblue' => '+tq', 'ino' => 'inoino'], 'male')), $bird('f1', 'female', 'green', $g(['parblue' => 'aqaq', 'ino' => 'inoW'], 'female')), $bird('f2', 'female', 'aqua')]),
                $plan('lutino', [$bird('m2', 'male', 'lutino'), $bird('f1', 'female', 'lutino'), $bird('f2', 'female', 'lutino', $g(['parblue' => '+tq', 'ino' => 'inoW'], 'female'))]),
            ]) === ['m1f2 m1f1 m2f2', 'm2f1 m1f1 m2f2 m1f2', 'm2f1 m2f2'],
            '目標に無い羽色' => $refused,
        ]);
    });
    // 不明な親どうしを別の個体と仮定していることを言う。同じ個体なら、近交係数は実際にもっと高い
    $reg('PairEvaluator: unknown parents that may be the same bird', function () use ($bad, $bird, $of) {
        $m = fn(string $id, array $p) => $bird($id, 'male', 'aqua', ['pedigree' => $p]); $w = fn(string $id, array $p) => $bird($id, 'female', 'aqua', ['pedigree' => $p]);
        $all = fn(array $a, array $b, array $birds) => eachBird([$m('a', $a), $w('b', $b), ...$birds]);
        $say = fn(array $a, array $b, array $birds = []) => (new PairEvaluator(array_slice($x = $all($a, $b, $birds), 2)))->evaluate($x[0], $x[1], true)['sharedParents'];
        $e = fn(array $a, array $b, array $birds = []) => inner(new PairEvaluator(array_slice($x = $all($a, $b, $birds), 2)), 'inbreeding')($x[0], $x[1]);
        $plan = fn(array $birds, string $target = 'aqua') => (new BreedingPlan(eachBird($birds, ['away' => true]), $target))->make();
        $two = fn(array $a, array $b) => (new PairEvaluator($x = eachBird([$a, $b])))->possiblySharedParents($x[0], $x[1]);
        $green = fn(string $id, array $p) => $bird($id, 'male', 'green', ['pedigree' => $p]);
        $half = ['dam' => 'p', 'sire_sire' => 'x']; $other = ['dam' => 'q', 'sire_sire' => 'x'];
        return $bad([
            '父が2羽とも不明で、父方の祖父が同じ' => $say($half, $other) === ['sire'],
            '同じ父なら 3.125% でなく 12.5%' => $e($half, $other) === 0.03125 && $e(['sire' => 's'] + $half, ['sire' => 's'] + $other) === 0.125,
            '母が2羽とも不明' => $say(['sire' => 'p'], ['sire' => 'q', 'dam_dam' => 'x']) === ['dam'],
            '父母とも、祖父母だけ分かる' => $say(['sire_sire' => 'x', 'dam_sire' => 'y'], ['sire_sire' => 'x', 'dam_sire' => 'y']) === ['sire', 'dam'],
            '祖父が食い違えば、同じ父ではない' => $say(['sire_sire' => 'y'] + $half, $other) === [] && $say(['sire_dam' => 'g'] + $half, ['sire_dam' => 'h'] + $other) === [],
            '祖父と祖母を1羽ずつしか知らなければ、同じ父かもしれない' => $say(['dam' => 'p', 'sire_dam' => 'g'], $other) === ['sire'],
            '曾祖父だけ分かる祖父どうしは、食い違いと数えない' => $say(['dam' => 'p', 'sire_sire_sire' => 'u'], ['dam' => 'q', 'sire_sire_sire' => 'v']) === ['sire'],
            '自分の子孫は、自分の父ではあり得ない' => $say(['dam' => 'p'], ['dam' => 'q', 'sire_sire' => 'a']) === [] && $say(['dam' => 'p'], ['dam' => 'q', 'sire_sire' => 'c'], [$m('c', ['sire' => 'a', 'dam' => 'z'])]) === [],
            '片方の父が分かれば言わない' => $say(['sire' => 's'] + $half, $other) === [] && $say($half, ['sire' => 's'] + $other) === [],
            '父母の記録が無い個体が入る組は、もう一方の注意が受け持つ' => $say([], $other) === [] && $say($half, []) === [],
            '番号だけの個体は、登録済みの記録で見る' => (new PairEvaluator(eachBird([$m('a', $half), $w('b', $other)])))->possiblySharedParents(['id' => 'a'], ['id' => 'b']) === ['sire'],
            '番号の無い2羽・同じ個体' => $two(['pedigree' => $half], ['pedigree' => $other]) === ['sire'] && $two($m('a', $half), $m('a', $half)) === [],
            '名前の分からない父が、もう同じ1羽だと記録にある' => (new PairEvaluator([['id' => 'u', 'pedigree' => ['sire' => 'x'], 'blank' => true]]))->possiblySharedParents($m('a', ['sire' => 'u', 'dam' => 'p']), $w('b', ['sire' => 'u', 'dam' => 'q'])) === [],
            '1世代の計画' => $plan([$m('a', $half), $w('b', $other)])['sharedParents'] !== [] && $plan([$m('a', $half), $w('b', ['sire' => 's', 'dam' => 'q'])])['sharedParents'] === [],
            '間の世代の計画は、組をまたぐ2羽も見る' => (fn($p) => [$p['oneGeneration'], count($p['pairs']), $p['sharedParents'] !== []])($plan([$green('m1', $half), $green('m2', $other), $w('f1', ['sire' => 's', 'dam' => 't'])])) === [false, 2, true]
                && $plan([$green('m1', ['sire' => 'c', 'dam' => 'p']), $green('m2', $other), $w('f1', ['sire' => 's', 'dam' => 't']), $w('f2', ['sire' => 'u', 'dam' => 'v'])])['sharedParents'] === [],
            '1世代の計画は、出した組の2羽だけを見る' => $plan([$m('m1', $half), $m('m2', $other), $w('f1', ['sire' => 's', 'dam' => 't'])])['sharedParents'] === [],
        ]);
    });
    // 先祖の不明な親: 同じ1羽だったときの近交係数が、健康の区切りを越える組だけ、その値を言う。期待値は手で出した値
    $reg('PairEvaluator: unknown parents of ancestors, and the coefficient if they were one bird', function () use ($bad, $bird) {
        $m = fn(string $id, array $p) => $bird($id, 'male', 'aqua', ['pedigree' => $p]); $w = fn(string $id, array $p) => $bird($id, 'female', 'aqua', ['pedigree' => $p]);
        $all = fn(array $a, array $b, array $birds) => eachBird([$m('a', $a), $w('b', $b), ...$birds]);
        $say = fn(array $a, array $b, array $birds = []) => (new PairEvaluator(array_slice($x = $all($a, $b, $birds), 2)))->evaluate($x[0], $x[1], true)['ancestorF'];
        $a = ['sire' => 's', 'dam' => 'd']; $b = ['sire' => 't', 'dam' => 'e'];
        $near = [['dam' => 'p'], $a, [$w('d', ['dam' => 'g'])]];   // 自分の父が不明な雄と、母の父が不明な雌
        $plan = fn(array $birds) => (new BreedingPlan($birds, 'aqua'))->make()['ancestorF'];
        $kin = [$m('a', ['dam' => 'p']), $w('b', $b), $w('e', ['dam' => 'g'])];
        // 祖父どうしが半兄弟（F 1/32）で、祖母の父も不明
        $some = ['sire' => 's', 'dam' => 'd', 'sire_sire' => 'x', 'sire_dam' => 'y']; $more = ['sire' => 't', 'dam' => 'e', 'sire_sire' => 'x', 'sire_dam' => 'z'];
        $deep = [$w('d', ['dam' => 'g']), $w('e', ['dam' => 'h'])];
        return $bad([
            '本人の父と、母の父が同じなら 1/16' => $say(['dam' => 'p'], $b, [$w('e', ['dam' => 'g'])]) === 0.0625 && $say($a, ['dam' => 'p'], [$w('d', ['dam' => 'g'])]) === 0.0625,
            '母の父どうしが同じでも 1/32 なら、区切りを越えないので言わない' => $say($a, $b, $deep) === null,
            '父が半兄妹どうし（1/32）に、母の父が同じ（1/32）を足すと 1/16' => $say($some, $more, $deep) === 0.0625 && inner(new PairEvaluator(array_slice($x = $all($some, $more, $deep), 2)), 'inbreeding')($x[0], $x[1]) === 0.03125,
            '母が不明な側でも同じ' => $say(['sire' => 'p'], $b, [$m('t', ['sire' => 'g'])]) === 0.0625,
            '祖父が食い違えば、同じ父ではない' => $say(['dam' => 'p', 'sire_sire' => 'x'], $b, [$w('e', ['dam' => 'g', 'sire_sire' => 'y'])]) === null,
            '分かっている祖父母は、同じ1羽の父母として数える' => $say(['dam' => 'p', 'sire_sire' => 'x'], $b, [$w('e', ['dam' => 'x2', 'sire_dam' => 'y'])]) === 0.0625,
            '親の片方も分からない先祖は、血縁の無い始祖と数える' => $say(['dam' => 'p'], $b) === null,
            '同じ先祖の不明な父は、もともと1羽' => $say(['sire' => 's', 'dam' => 'c'], ['sire' => 't', 'dam' => 'c'], [$w('c', ['dam' => 'g'])]) === null,
            '2羽の父どうしの注意・父母の記録が無い注意が出る組では言わない' => $say(['dam' => 'p'], ['dam' => 'q', 'dam_dam' => 'g']) === null && $say([], $b, [$w('e', ['dam' => 'g'])]) === null,
            // 母 p と父 t は、父 x が同じで、t の母 z は p の母 y の子（F 3/64）。母方の祖父 k の父が、a の父と同じなら 1/32 を足して 5/64。もう1代上の k2 の父は見ない
            '祖父母の親まで見て、その先は見ない' => (fn($old) => $say(['dam' => 'p'], $b, [...$old, $m('k', ['dam' => 'h'])]) === 0.078125
                && $say(['dam' => 'p'], $b, [...$old, $m('k', ['sire' => 'k2', 'dam' => 'h']), $m('k2', ['dam' => 'h2'])]) === null
                && inner((new PairEvaluator($old)), 'inbreeding')($m('a', ['dam' => 'p']), $w('b', $b)) === 0.046875)(
                [$w('p', ['sire' => 'x', 'dam' => 'y']), $m('t', ['sire' => 'x', 'dam' => 'z']), $w('z', ['sire' => 'zz', 'dam' => 'y']), $w('e', ['sire' => 'k', 'dam' => 'g'])]),
            '同じ個体・番号の無い2羽' => (new PairEvaluator())->sharedAncestorF($m('a', ['dam' => 'p']), $m('a', ['dam' => 'p'])) === null
                && (new PairEvaluator([$w('e', ['dam' => 'g'])]))->sharedAncestorF(['pedigree' => ['dam' => 'p']], ['pedigree' => $b]) === 0.0625,
            '計画は、出した組のうちいちばん高い値' => $plan($kin) === 0.0625 && $plan([$m('a', $a), $w('b', $b)]) === null,
            // R19-10-8: a の父 s・母 d と、b の母 e は、父が不明で母だけ分かる。b の父 t の父は登録の雄。不明な父3羽が同じ1羽なら、s–e・d–e が半きょうだい（1/8）、t とは血縁なし: (0 + 1/8 + 0 + 1/8) / 4 = 1/16。
            // t の父の番号が、不明な父の枠の仮の番号と同じ文字でも、同じ値（以前は、その雄を s の不明な父の枠として数えて 1/8）
            '不明な親の枠の仮の番号は、同じ文字の番号の祖先と重ならない' => (fn($of) => $of('x') === 0.0625 && $of('(0 s)') === 0.0625 && $of('(1 d)') === 0.0625)(
                fn(string $name) => $say($a, $b, [$m('s', ['dam' => 'g1']), $w('d', ['dam' => 'g2']), $m('t', ['sire' => $name, 'dam' => 'g3']), $w('e', ['dam' => 'g4']), $m($name, [])])),
        ]);
    });
    // 速くするための使い回し（血縁の表・同じ読み方の組の確率・上位だけを残す並べ方）が、答えを変えない。期待値は、使い回さずに全部を溜めて並べ替えた結果
    $reg('BreedingPlan: the shortcuts give the same answer as the long way', function () use ($bad, $bird) {
        $call = fn(object $o, string $name, ...$args) => inner($o, $name)(...$args);
        $get = 'innerValue';
        mt_srand(20261228);
        // 群れ: 親は先の個体（ときどき登録に無い個体・不明）。血統欄には祖父母の写しを付け、一部を欠けさせ、一部を食い違わせる
        $flock = function (int $n, array $colours) use ($bird): array {
            $all = [];
            for ($i = 0; $i < $n; $i++) {
                $p = [];
                foreach (['sire' => 0, 'dam' => 1] as $side => $at) {
                    $older = array_values(array_filter($all, fn($b) => ($b['sex'] === 'male' ? 0 : 1) === $at));
                    $r = mt_rand(0, 9);
                    if ($r < 7 && $older) $p[$side] = $older[array_rand($older)]['id']; elseif ($r < 9) $p[$side] = "x$at" . mt_rand(0, 2);
                    $own = array_column($all, 'pedigree', 'id')[$p[$side] ?? ''] ?? [];
                    foreach ($own as $k => $v) if (substr_count($k, '_') < 2 && mt_rand(0, 9)) $p[$side . '_' . $k] = $v;
                    if (mt_rand(0, 7) === 0) $p[$side . '_sire'] = 'y' . mt_rand(0, 1);
                }
                $all[] = $bird("b$i", $i % 2 ? 'female' : 'male', $colours[array_rand($colours)], ['pedigree' => $p]);
            }
            return $all;
        };
        $pick = fn(array $plan) => array_map(fn($p) => [$p['male'], $p['female'], $p['f']], $plan['pairs']);
        $round = fn(float $a, float $b) => round($a, 12) <=> round($b, 12);
        $kin = $top = $middle = $seen = $hand = 0; $ng = ['kin' => 0, 'top' => 0, 'middle' => 0]; $why = [];
        for ($t = 0; $t < 60; $t++) {
            $birds = $flock(12, ['green', 'aqua', 'lutino', 'turquoise', 'darkgreen']); $e = new PairEvaluator($birds);
            foreach ($birds as $a) foreach ($birds as $b) if ($a['id'] !== $b['id']) { $kin++; if ($e->inbreedingOf($a['id'], $b['id']) !== inner((new PairEvaluator($birds)), 'inbreeding')($a, $b)) $ng['kin']++; }
            // 1世代で出る計画: 交配できる組が先・確率・近交係数・得点の順
            $plan = new BreedingPlan($birds, ['aqua', 'lutino', 'darkgreen'][$t % 3]); $made = $plan->make();
            if ($made['oneGeneration']) {
                $rows = [];
                foreach ($get($plan, 'males') as $m) foreach ($get($plan, 'females') as $f) {
                    $c = $call($plan, 'chanceOf', $m, $f, []); $ic = $call($plan, 'allowedF', $m, $f);
                    if ($c[0] > 0 && $ic !== null) $rows[] = [$m['id'], $f['id'], $ic, $c[0], PairEvaluator::judge($m['traits'], $f['traits'], $ic)['canBreed'], $m['score'] + $f['score'], array_search(PairEvaluator::judge($m['traits'], $f['traits'], $ic)['riskLevel'], ['safe', 'moderate', 'high', 'critical'], true)];
                }
                usort($rows, fn($a, $b) => ($b[4] <=> $a[4]) ?: $round($b[3], $a[3]) ?: ($a[6] <=> $b[6]) ?: $round($a[2], $b[2]) ?: ($b[5] <=> $a[5]));
                $top++; if ($pick($made) !== array_map(fn($r) => array_slice($r, 0, 3), array_slice($rows, 0, 5))) $ng['top']++;
            }
            // 間の世代: アクアを1羽も持たない雄に、アクアかスプリットの雌。子がアクアを受け継ぐ確率は 1 か 1/2
            $birds = array_map(function ($b) {
                if ($b['sex'] === 'male') return ['observed' => ['baseColor' => 'green'], 'genotype' => [AgapornisLoci::RECORD_UNKNOWN_LOCI => []] + AgapornisLoci::genotypeData()['byColor']['green']['male']] + $b;
                return $b['observed']['baseColor'] === 'aqua' ? $b : ['observed' => ['baseColor' => 'green'], 'genotype' => [AgapornisLoci::RECORD_UNKNOWN_LOCI => [], 'parblue' => $b['observed']['baseColor'] === 'lutino' ? '++' : '+aq'] + AgapornisLoci::genotypeData()['byColor']['green']['female']] + $b;
            }, $flock(12, ['aqua', 'lutino', 'turquoise']));
            $plan = (new BreedingPlan($birds, 'aqua'))->make();
            $rows = [];
            foreach ($birds as $m) foreach ($birds as $f) if ($m['sex'] === 'male' && $f['sex'] === 'female' && $f['genotype']['parblue'] !== '++') {
                $ic = inner((new PairEvaluator($birds)), 'inbreeding')($m, $f);
                if ($ic < AgapornisLoci::HEALTH_RULES['inbreeding'][AgapornisLoci::HEALTH_RULES['planLimit']]) $rows[] = [$m['id'], $f['id'], $ic, $f['genotype']['parblue'] === 'aqaq' ? 1.0 : 0.5];
            }
            usort($rows, fn($a, $b) => ($b[3] <=> $a[3]) ?: ($a[2] <=> $b[2]));
            if ($plan['oneGeneration'] || count($rows) < 2) continue;
            // 遠回り: 2組の子どうし・1組の子と手持ちの1羽の、全部の道を作り、計画の並び（計画の中の組で最も重い注意 → 最後の組の近交係数）の先頭を取る。
            // 計画（枝刈り・上限つきの探し方）が言う道は、その先頭と同じ良さでなければならない。どの道も最後の組が計画で認める近交係数を越える群れは、ここでは比べない
            $e = new PairEvaluator($birds); $by = array_column($birds, null, 'id'); $high = AgapornisLoci::HEALTH_RULES['inbreeding'][AgapornisLoci::HEALTH_RULES['planLimit']];
            $level = fn(float $f) => AgapornisLoci::weightOf(PairEvaluator::kinLevel($f) ?? AgapornisLoci::SEVERITIES[0]);
            $risk = fn(array $r) => AgapornisLoci::weightOf($e->evaluate($by[$r[0]], $by[$r[1]], true)['health']['riskLevel']);
            $routes = [];
            foreach ($rows as $i => $r) {
                foreach ($rows as $j => $q) if ($i < $j) { $k = $e->offspringInbreeding([$r[0], $r[1]], [$q[0], $q[1]]); if ($k < $high) $routes[] = [max($level($k), $risk($r), $risk($q)), round($k, 12)]; }
                foreach ($birds as $x) if ($x['genotype']['parblue'] !== '++' && !in_array($x['id'], [$r[0], $r[1]], true)) {
                    $k = (inner($e, 'inbreeding')($by[$r[0]], $x) + inner($e, 'inbreeding')($by[$r[1]], $x)) / 2; if ($k < $high) $routes[] = [max($level($k), $risk($r)), round($k, 12)];
                }
            }
            if (!$routes) continue;
            $used = array_filter(array_column($plan['finalParents'], 'pair'));
            $mine = [max(AgapornisLoci::weightOf($plan['finalHealth']['riskLevel']), ...array_map(fn($n) => AgapornisLoci::weightOf($plan['pairs'][$n - 1]['health']['riskLevel']), $used)), round($plan['finalF'], 12)];
            $middle++; $hand += count($used) === 1 ? 1 : 0; $seen += $used && max($used) > 2 ? 1 : 0;
            if ($plan['finalStop'] !== null || $mine !== min($routes)) { $ng['middle']++; $why[] = json_encode([$t, $plan['finalStop'], $mine, min($routes)]); }
        }
        // 使い回しが働いているか: 読み方の同じ組の確率は1度だけ計算する
        $line = [];
        for ($i = 0; $i < 40; $i++) $line[] = $bird("c$i", $i % 2 ? 'female' : 'male', 'green', ['pedigree' => $i < 2 ? [] : ['sire' => 'c' . ($i % 2 ? $i - 1 : $i - 2), 'dam' => 'c' . ($i % 2 ? $i - 2 : $i - 1)]]);
        $plan = new BreedingPlan($line, 'aqua'); $plan->make();
        // 調べるのを省いた組のあとに、もっとよい組が来ても見落とさない
        $split = fn(string $id, string $sex, array $p = []) => $bird($id, $sex, 'green', ['pedigree' => $p, 'genotype' => ['parblue' => '+aq'] + AgapornisLoci::genotypeData()['byColor']['green'][$sex]]);
        $far = ['sire_sire' => 'z'];
        $late = (new BreedingPlan(eachBird(array_merge([$split('m', 'male', $far)], array_map(fn($i) => $bird("f$i", 'female', 'aqua', ['pedigree' => $far]), range(1, 5)), [$split('low', 'female'), $bird('best', 'female', 'aqua')]), ['away' => true]), 'aqua'))->make();
        $after = (new BreedingPlan([$bird('m1', 'male'), $bird('m2', 'male'), $bird('f1', 'female', 'aqua'), $split('f2', 'female'), $split('f3', 'female'), $bird('f4', 'female', 'aqua')], 'aqua'))->make();
        // 並びの先の 100 組（ダーク2因子どうし。アクアを持つ子は多いが、ダークなしの子は出ない）がどれも目標に着かなくても、着く組から計画を作る
        $dd = fn(string $id, string $sex) => $bird($id, $sex, 'green', ['genotype' => ['parblue' => '+aq', 'dark' => 'DD'] + AgapornisLoci::genotypeData()['byColor']['green'][$sex]]);
        $crowd = (new BreedingPlan(array_merge(array_map(fn($i) => $dd("m$i", 'male'), range(0, 9)), array_map(fn($i) => $dd("f$i", 'female'), range(0, 9)), [$bird('X', 'male'), $bird('Y', 'female')]), 'aqua'))->make();
        // 目標はダイリュートアクア（aqaq・dildil・ダークなし）。M1（aqaq dildil DD）の子は D を持ち、組換え（7%）でしかダークなしの孫が出ない: M1 の組を使うと 1.3%。
        // +aq の雄 M2・M3 と +dil の雌 F2・F3 の2組なら 1/4 × 1/4 = 6.25%。注意と近交係数はどちらも無いので、割合の高い2組を言う
        $g = fn(string $id, string $sex, array $own) => $bird($id, $sex, 'green', ['genotype' => $own + AgapornisLoci::genotypeData()['byColor']['green'][$sex]]);
        $rich = (new BreedingPlan([$g('M1', 'male', ['parblue' => 'aqaq', 'dilute' => 'dildil', 'dark' => 'DD']), $g('M2', 'male', ['parblue' => '+aq']), $g('M3', 'male', ['parblue' => '+aq']),
            $g('F1', 'female', []), $g('F2', 'female', ['dilute' => '+dil']), $g('F3', 'female', ['dilute' => '+dil'])], 'dilute_aqua'))->make();
        $loop = new PairEvaluator([$bird('a', 'male', 'green', ['pedigree' => ['sire' => 'b']]), $bird('b', 'male', 'green', ['pedigree' => ['sire' => 'a']]), $bird('c', 'female', 'green', ['pedigree' => ['sire' => 'a']])]);
        return $bad([
            '確率の低い組のあとの、血縁の無い組が先頭' => $late['pairs'][0]['female'] === 'best' && count($late['pairs']) === 5,
            '並びの先の 100 組がどれも目標に着かない群れでも、着く組で2世代の計画を言う' => $crowd['generations'] === 2 && $crowd['finalStop'] === null && $crowd['finalF'] === 0.0
                && in_array('Y', array_column($crowd['pairs'], 'female'), true) && in_array('X', array_column($crowd['pairs'], 'male'), true),
            '注意と近交係数が同じ2組のうち、目標の出る割合の高い2組を、1組目の候補の全部から選ぶ' => $rich['finalStop'] === null && $rich['finalF'] === 0.0
                && array_map(fn($x) => $rich['pairs'][$x['pair'] - 1]['male'], $rich['finalParents']) == array_diff(array_map(fn($x) => $rich['pairs'][$x['pair'] - 1]['male'], $rich['finalParents']), ['M1']),
            '間の世代の計画は、並びの低い手持ちのあとに居る、割合の高い手持ちを相手に選ぶ' => $after['finalParents']['female']['bird'] === 'f4',
            '血統が循環する矛盾した記録でも止まる' => $loop->inbreedingOf('b', 'c') > 0,
            // f1 の母は f2、f2 の母は f1（輪）。m1 は f1 の父。m1 × f2 の近交係数を、最初に聞いても、m1 × f1 のあとで聞いても同じ。その組は、組の評価も計画も断る
            '祖先に輪のある組の近交係数は、聞く順によらない。その組は、矛盾した記録として断る' => (function () use ($bird) {
                $b = fn(string $id, string $sex, ?string $s, ?string $d) => $bird($id, $sex, 'green', ['pedigree' => ['sire' => $s, 'dam' => $d]]);
                $birds = [$b('m1', 'male', null, null), $b('m2', 'male', null, 'f2'), $b('f1', 'female', 'm1', 'f2'), $b('f2', 'female', null, 'f1')];
                $first = (new PairEvaluator($birds))->inbreedingOf('m1', 'f2'); $later = new PairEvaluator($birds); $later->inbreedingOf('m1', 'f1');
                $said = (new PairEvaluator($birds))->validate($birds[0], $birds[3], true);
                $plan = (new BreedingPlan($birds, 'green'))->make();
                return $first === $later->inbreedingOf('m1', 'f2') && [$said['stop'], $said['rule']] === ['refuse', 'pedigree_conflict']
                    && !array_filter($plan['pairs'], fn($r) => in_array($r['female'], ['f1', 'f2'], true) || $r['male'] === 'm2');
            })(),
            "血縁係数 {$kin} 組が、1組ずつの計算と同じ（違い {$ng['kin']}）" => $ng['kin'] === 0 && $kin === 60 * 132,
            "1世代で出る計画 {$top} 件の順（違い {$ng['top']}）" => $ng['top'] === 0 && $top >= 30,
            "間の世代の計画 {$middle} 件が、全部の道のうち並びの先頭（違い {$ng['middle']} " . implode(' ', array_slice($why, 0, 3)) . "、並びの3組目より先を使う {$seen}、手持ちへ掛ける {$hand}）" => $ng['middle'] === 0 && $middle >= 30 && $hand >= 3,
            '同じ読み方の組の確率は1度だけ計算する' => count($get($plan, 'kinds')) === 2 && count($get($plan, 'byKind')) === 1,
        ]);
    });
    $reg('Family inference: an unreadable value is reported once, however many times it is read', function () use ($bad) {
        $b = fn(string $sex, string $colour, array $g = []) => ['sex' => $sex, 'phenotype' => ['baseColor' => $colour], 'genotype' => $g];
        $told = (new FamilyEstimatorV3())->estimate(['sire' => $b('male', 'green'), 'offspring' => [$b('male', 'darkgreen', ['violet' => 'zz']), $b('female', 'aqua', ['violet' => 'zz', 'ino' => 'zz'])]], 'sire')['inputIssues'];
        $at = array_map(fn($i) => $i['position'] . ' ' . $i['locus'], $told); sort($at);
        return $bad(['読めない値の知らせ: ' . implode(', ', $at) => $at === ['offspring_0 violet', 'offspring_1 ino', 'offspring_1 violet']]);
    });
    $reg('Large families: the phase probabilities do not collapse to "impossible" with hundreds of chicks or siblings; every name goes through the declared languages', function () use ($bad) {
        // D-aq の並びの父母から、組換えの子が 1/15 の家族（矛盾は無い）
        $family = function (int $n): array {
            $birds = [['id' => 's', 'sex' => 'male', 'genotype' => ['dark' => 'Dd', 'parblue' => '+aq']], ['id' => 'd', 'sex' => 'female', 'genotype' => ['dark' => 'dd', 'parblue' => '++', AgapornisLoci::RECORD_UNKNOWN_LOCI => []]]];
            for ($i = 0; $i < $n; $i++) { $a = $i % 2; $b = $i % 15 === 0 ? 1 - $a : $a; $birds[] = ['id' => "k$i", 'sex' => intdiv($i, 2) % 2 ? 'male' : 'female', 'pedigree' => ['sire' => 's', 'dam' => 'd'], 'genotype' => ['dark' => ['dd', 'Dd'][$a], 'parblue' => ['++', '+aq'][$b], AgapornisLoci::RECORD_UNKNOWN_LOCI => []]]; }
            return $birds;
        };
        // 羽数に比例するメモリで足りる（以前は、値を1羽決めるたびに全員の一覧を写し、1500羽で 170MB。サーバーの標準の上限 128MB で止まった）
        $peak = function_exists('memory_reset_peak_usage'); $flock = $family(1500); $used = memory_get_usage(); if ($peak) memory_reset_peak_usage();
        $sire = (new KinPhases($flock))->posterior('s')['autosomal_1']; $used = $peak ? memory_get_peak_usage() - $used : 0;
        // 兄弟姉妹が多い: 父母の並べ方が決まれば、この個体の並べ方も決まる（両親とも二重ヘテロ）
        $both = $family(0); $both[1] = ['id' => 'd', 'sex' => 'female', 'genotype' => ['dark' => 'Dd', 'parblue' => '+aq']];
        for ($i = 0; $i < 700; $i++) { $k = $i % 20 === 0 ? ['Dd', '++'] : [['dd', '++'], ['Dd', '+aq'], ['Dd', '+aq'], ['DD', 'aqaq']][$i % 4]; $both[] = ['id' => "k$i", 'sex' => $i % 2 ? 'male' : 'female', 'pedigree' => ['sire' => 's', 'dam' => 'd'], 'genotype' => ['dark' => $k[0], 'parblue' => $k[1], AgapornisLoci::RECORD_UNKNOWN_LOCI => []]]; }
        $kid = (new KinPhases($both))->posterior('k1')['autosomal_1'];
        $languages = [];
        $walk = function (array $x) use (&$walk, &$languages) { if (isset($x['ja'], $x['en'])) $languages += array_filter($x, 'is_string'); foreach ($x as $v) if (is_array($v)) $walk($v); };
        foreach (['LOCI', 'COLOUR_SERIES', 'COLOUR_DARKNESS', 'COLOR_NAME_PARTS', 'HEALTH_RULES'] as $table) $walk((new ReflectionClassConstant('AgapornisLoci', $table))->getValue());
        $codes = array_filter(array_keys($languages), fn($k) => preg_match('/^[a-z]{2}$/', (string)$k));
        return $bad([
            '子1500羽でも、相は成り立つ ' . json_encode(array_column($sire['arrangements'], 'percent', 'label')) => $sire['consistent'] && $sire['arrangements'][0]['percent'] === '>99.9' && !isset($sire['fixed']),
            '子1500羽の推定が 60MB で足りる: ' . round($used / 1e6) . 'MB' => $used < 60e6,
            '兄弟姉妹700羽でも、相は成り立つ ' . json_encode(array_column($kid['arrangements'], 'percent', 'label')) => $kid['consistent'] && abs($kid['arrangements'][0]['probability'] - 0.43 ** 2 / (0.43 ** 2 + 0.07 ** 2)) < 1e-6,   // 組換え率 14%: 並べ方の変わらない配偶子どうしか、組換えどうしか
            '名前の表にある言語は、宣言した言語（NAME_LANGUAGES）だけ ' . json_encode(array_values($codes)) => !array_diff($codes, AgapornisLoci::NAME_LANGUAGES) && count($codes) >= 2,
        ]);
    });
    $reg('Answers that must agree: family inference, trio check, breeding plan, pair assessment and certificate', function () use ($bad) {
        $loci = array_keys(AgapornisLoci::LOCI); $unknown = AgapornisLoci::RECORD_UNKNOWN_LOCI;
        $wild = fn(string $sex, array $but = []) => $but + [$unknown => []] + array_combine($loci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, $sex), $loci));
        $bird = fn(string $id, string $sex, array $genotype, string $colour, array $line = []) => ['id' => $id, 'sex' => $sex, 'genotype' => $genotype, 'observed' => ['baseColor' => $colour, 'source' => 'input'], 'pedigree' => $line];
        $told = fn(string $id, string $sex, string $colour, array $line = []) => $bird($id, $sex, [$unknown => $loci], $colour, $line);
        $infer = function (array $family, string $target) { $in = []; foreach ($family as $place => $b) $in[] = ['position' => $place] + array_diff_key($b, ['id' => 1, 'pedigree' => 1]); return Api::answer(['action' => 'infer', 'target' => $target, 'birds' => $in]); };
        // 1羽ずつの照合で合わない座位は、きょうだいが何羽居ても、家族の推定でも合わない
        [$cock, $hen] = [$bird('s', 'male', $wild('male'), 'green'), $bird('d', 'female', $wild('female'), 'green')];
        $young = [$told('a', 'male', 'pied_dom_cinnamon_green'), $told('b', 'male', 'cinnamon_green')];
        $trios = Api::answer(['action' => 'checkConsistency', 'trios' => array_map(fn($c) => array_map(fn($b) => array_diff_key($b, ['id' => 1, 'pedigree' => 1]), ['sire' => $cock, 'dam' => $hen, 'child' => $c]), $young), 'broods' => []])['results'];
        $odd = $infer(['sire' => $cock, 'dam' => $hen, 'offspring_0' => $young[0], 'offspring_1' => $young[1]], 'offspring_0')['confidence']['inconsistentLoci'];
        // 家族の推定が1つに決めた座位は、計画・相の推定が読む記録（FamilyLines::complete）でも同じ値
        $line = ['sire' => 's', 'dam' => 'd']; $split = []; $nSplit = 0;
        foreach ([[$cock, $bird('d', 'female', $wild('female', ['dark' => 'Dd']), 'darkgreen'), $told('n', 'male', 'darkgreen', $line)],
            [$told('s', 'male', 'darkgreen'), $told('d', 'female', 'darkgreen'), $told('n', 'male', 'darkgreen', $line), $bird('o', 'female', $wild('female', ['dark' => 'DD']), 'olive', $line)]] as $family) {
            $lines = new FamilyLines($family); $places = array_slice(['sire', 'dam', 'offspring_0', 'offspring_1'], 0, count($family));
            foreach ($places as $i => $place) foreach ($infer(array_combine($places, $family), $place)['loci'] as $l) {
                if (count($l['candidates']) !== 1 || !in_array($l['locusKey'], array_intersect(AgapornisLoci::LOOKALIKE_LOCI, $family[$i]['genotype'][$unknown]), true)) continue;
                $nSplit++;
                if (($lines->complete($family[$i])['genotype'][$l['locusKey']] ?? null) !== $l['candidates'][0]['genotype']) $split[] = $place . ' ' . $l['locusKey'];
            }
        }
        // 計画の最終世代の近さは、その子を登録して組にしたときの近さ
        $flock = [$bird('b0', 'male', $wild('male', ['parblue' => 'aqaq']), 'aqua', ['dam' => 'F1a', 'sire_dam' => 'F2b', 'dam_dam_sire' => 'M3b']),
            $bird('b1', 'female', $wild('female', ['pied_rec' => 'pipi']), 'pied_rec_green', ['sire_sire' => 'M2a', 'sire_sire_sire' => 'M3a', 'sire_sire_dam' => 'F3a', 'sire_dam_sire' => 'M3b']),
            $bird('b2', 'male', $wild('male', ['parblue' => '+aq', 'pied_rec' => '+pi']), 'green', ['dam' => 'F1a', 'dam_sire' => 'M2a', 'dam_dam_dam' => 'F3b'])];
        $flock = eachBird($flock); $away = fn(array $birds, int $n) => array_map(fn($b, $i) => $i < $n ? $b : $b + ['away' => true], $birds, array_keys($birds));
        $back = Api::answer(['action' => 'plan', 'birds' => $away($flock, 3), 'targetKey' => 'pied_rec_aqua']);
        $kept = array_values(array_filter(array_column($back['finalParents'], 'bird'))); $backF = null;
        if ($kept) {
            $mate = array_column($flock, null, 'id')[$kept[0]]; $side = $mate['sex'] === 'male' ? 'female' : 'male';
            $kid = $bird('kid', $side, $wild($side, ['parblue' => '+aq', 'pied_rec' => '+pi']), 'green', ['sire' => $back['pairs'][0]['male'], 'dam' => $back['pairs'][0]['female']]);
            $backF = Api::answer(['action' => 'pair', 'sire' => $side === 'male' ? $kid : $mate, 'dam' => $side === 'male' ? $mate : $kid, 'birds' => array_merge($flock, [$kid]), 'plan' => true])['f'];
        }
        // 計画に出る組は、組の評価が断らない組だけ（互いに相手の祖先と書いてある2羽 M・F は、自分が自分の祖先になる: その2羽の組は、相手が誰でも、何世代の計画でも出ない）
        $ring = [$bird('M', 'male', $wild('male', ['parblue' => '+aq']), 'green', ['sire_sire_dam' => 'F']), $bird('F', 'female', $wild('female', ['pied_rec' => '+pi']), 'green', ['sire_sire_sire' => 'M']), $bird('C', 'female', $wild('female', ['parblue' => '+aq']), 'green'), $bird('N', 'male', $wild('male', ['pied_rec' => '+pi']), 'green')];
        $ring = eachBird($ring);
        $shown = Api::answer(['action' => 'plan', 'birds' => $away($ring, 4), 'targetKey' => 'pied_rec_aqua'])['pairs'] ?? []; $byId = array_column($ring, null, 'id');
        $refused = array_filter($shown, fn($p) => Api::answer(['action' => 'pair', 'sire' => $byId[$p['male']], 'dam' => $byId[$p['female']], 'birds' => $ring, 'plan' => true])['validation']['stop'] !== null);
        $ringStop = Api::answer(['action' => 'pair', 'sire' => $ring[0], 'dam' => $ring[1], 'birds' => $ring, 'plan' => true])['validation']['stop'];
        // 組の評価が言う続けがけの世代数は、その子の記録の世代数
        $runs = [];
        foreach ([[1, 0], [0, 2], [2, 2]] as [$a, $b]) {
            $p = ['inbreedingGen' => $a] + $bird('p', 'male', $wild('male', ['ino' => 'inoino']), 'lutino'); $q = ['inbreedingGen' => $b] + $bird('q', 'female', $wild('female', ['ino' => 'inoW']), 'lutino'); $pairs = new PairEvaluator([$p, $q]);
            $said = array_column(array_filter($pairs->evaluate($p, $q, true)['health']['items'], fn($x) => ($x['lineage'] ?? '') === 'ino'), 'gen')[0] ?? null;
            $runs[] = [$said, PairEvaluator::childRuns($pairs->traits($p), $pairs->traits($q), ['ino' => true])['ino'], 1 + max($a, $b)];
        }
        // 血統書に「確か」と書く座位は、計画でも確か（野生型と仮定したとも、羽色の名前どおりに読んだとも言わない）
        $unsure = []; $nSure = 0;
        foreach (AgapornisLoci::colours() as $colour => $def) if (AgapornisLoci::colourLookalike((string)$colour) !== null) foreach (AgapornisLoci::LOOKALIKE_LOCI as $l) {
            $value = AgapornisLoci::canonicalGenotype($l, $def['genotype'][$l] ?? AgapornisLoci::wildGenotype($l));
            $x = $bird('x', 'male', [$l => $value, $unknown => array_values(array_diff($loci, [$l]))], (string)$colour);
            $sure = PairEvaluator::sureLoci($x, 'male') + [$l => $value];
            foreach ((new BirdRecord($x))->view()['certificate'] as $k => $cell) if ($cell[0] !== '' && in_array($k, AgapornisLoci::LOOKALIKE_LOCI, true)) { $nSure++; if (!isset($sure[$k])) $unsure[] = "$colour $k"; }
        }
        // 染色体の組に欠けていても、ホモと書いてある座位は埋めて読む（組にだけ・記録にだけ・両方のどれでも、同じに計算できる）
        $pairStore = [['chr1' => ['dark' => 'D'], 'chr2' => ['dark' => 'D']], ['chr1' => ['parblue' => '+'], 'chr2' => ['parblue' => '+']], ['chr1' => ['dark' => 'D', 'parblue' => '+'], 'chr2' => ['dark' => 'D', 'parblue' => '+']]]; $broken = [];
        foreach ($pairStore as $i => $store) foreach (['olive' => ['dark'], 'seagreen_olive' => ['dark', 'parblue']] as $colour => $told2) {
            $record = ['dark' => 'DD', AgapornisLoci::groupOf('dark') => $store, $unknown => array_values(array_diff($loci, $colour === 'olive' ? ['dark', 'parblue'] : ['dark']))];
            $out = (new GeneticsCalculator())->calculateOffspring(['f_mode' => 'fromdb', 'f_db_genotype' => json_encode($record), 'f_db_baseColor' => $colour, 'm_mode' => 'phenotype', 'm_baseColor' => 'green', 'phenotype_only' => 1]);
            if (!empty($out['errors'])) $broken[] = "$i $colour";
        }
        return $bad([
            '1羽ずつの照合で合わない座位は、家族の推定でも合わない（' . implode(',', $odd) . '）' => !array_diff(array_merge(...array_column($trios, 'loci')), $odd) && count($trios[0]['loci']) === 2,
            "推定が1つに決めた座位は、記録の補いでも同じ（紛れる座位 {$nSplit} 件、違い " . implode(',', $split) . '）' => !$split && $nSplit >= 8,
            "計画の最終世代の近さ {$back['finalF']} = 子を登録した組の近さ " . json_encode($backF) => $backF !== null && abs($backF - $back['finalF']) < 1e-9,
            '断る組は計画に出ない（' . count($shown) . ' 組）' => $ringStop === 'refuse' && $shown && !$refused && !array_filter($shown, fn($p) => $p['male'] === 'M' || $p['female'] === 'F'),
            '続けがけの世代数は、組の評価と子の記録で同じ ' . json_encode($runs) => !array_filter($runs, fn($r) => $r[0] !== $r[1] || $r[1] !== $r[2]),
            "血統書で確かな座位は、計画でも確か（{$nSure} 件、違い " . count($unsure) . '）' => !$unsure && $nSure >= 100,
            '欠けた組の6通りが、どれも計算できる（断ったもの ' . implode(', ', $broken) . '）' => !$broken,
        ]);
    });
    $reg('BreedingPlan: the plan for the generation in between, checked against a count over every pair', function () use ($bad) {
        // 計画の答えを、別の書き方で数え直す: 組の子のアレルの組を全部作り、どの2組の子どうしから目標が出るか・何を残せばよいか・最後の組の健康を確かめる
        $loci = AgapornisLoci::genotypeData()['loci']; $all = array_keys(AgapornisLoci::LOCI); $rules = AgapornisLoci::HEALTH_RULES; $byColor = AgapornisLoci::genotypeData()['byColor'];
        $z = fn(string $l) => AgapornisLoci::isSexLinked($l); $wild = fn(string $l, string $sex) => (string)AgapornisLoci::wildGenotype($l, $sex);
        $key = function (array $k) { sort($k); return $k; }; $bare = fn(string $l, string $g) => array_values(array_diff($loci[$l]['genotypes'][$g]['alleles'], ['W']));
        $young = function (string $l, array $m, array $f) use ($bare, $z, $key): array { $s = $d = [];
            foreach ($bare($l, $m['genotype'][$l]) as $x) { foreach ($bare($l, $f['genotype'][$l]) as $y) { $k = $key([$x, $y]); $s[implode('|', $k)] = $k; } $d[$x] = [$x]; }
            return [array_values($s), array_values($z($l) ? $d : $s)]; };
        // 息子 $sons × 娘 $daus から、目標の [息子, 娘] が出るか
        $cross = function (string $l, array $sons, array $daus, array $want) use ($z, $key): array { $hit = [false, false];
            foreach ($sons as $a) foreach ($a as $u) { if ($z($l) && $daus && in_array([$u], $want, true)) $hit[1] = true;
                foreach ($daus as $b) foreach ($b as $v) if (in_array($key([$u, $v]), $want, true)) { $hit[0] = true; if (!$z($l)) $hit[1] = true; } }
            return $hit; };
        $get = 'innerValue';
        $targets = ['green', 'pied_dom_green', 'df_violet_seagreen', 'seagreen', 'df_violet_green', 'violet_aqua', 'dilute_aqua', 'lutino', 'opaline_lutino', 'creamino', 'df_violet_aqua', 'pallid_green', 'cinnamon_ino_green', 'fallow_bronze_green'];
        mt_srand(20261229); $ng = []; $n = $n2 = 0; $ends = ['later' => 0, 'related' => 0, 'ok' => 0]; $healthy = [0, 0]; $bares = 0;
        for ($t = 0; $t < 600; $t++) {
            $target = $targets[$t % count($targets)]; $birds = [];
            $use = array_values(array_filter($all, fn($l) => (string)($byColor[$target]['male'][$l] ?? $wild($l, 'male')) !== $wild($l, 'male'))); if (mt_rand(0, 1)) $use[] = $all[mt_rand(0, count($all) - 1)];
            for ($i = 0, $top = mt_rand(1, 6); $i <= $top; $i++) { $sex = $i % 2 ? 'female' : 'male'; $g = [];
                foreach ($use as $l) { $c = AgapornisLoci::canonicalGenotypes($l)[$sex]; $g[$l] = mt_rand(0, 1) ? $wild($l, $sex) : (string)$c[mt_rand(0, count($c) - 1)]; }
                $birds["b$i"] = ['id' => "b$i", 'sex' => $sex, 'inbreedingGen' => mt_rand(0, 2) ? 0 : mt_rand(1, 2), 'pedigree' => [], 'observed' => ['baseColor' => ''], 'genotype' => $g + array_combine($all, array_map(fn($l) => $wild($l, $sex), $all)) + [AgapornisLoci::RECORD_UNKNOWN_LOCI => []]]; }
            $o = new BreedingPlan(array_values($birds), $target); $p = $o->make();
            if ($p['oneGeneration'] || $p['error'] || !$p['pairs'] || !empty($p['onlyRelated'])) continue;
            $n++; $fail = function (string $why) use (&$ng, $t) { $ng[$why][] = $t; };
            $wants = []; foreach ($get($o, 'want') as $l => $vals) $wants[$l] = array_map(fn($v) => $key($bare($l, $v)), $vals);
            $held = array_column($p['missing'], null, 'locus'); $goals = [];
            foreach ($p['wanted'] as $w) if ((($held[$w['locus']] ?? $w)['status'] ?? 'needs_generation') === 'needs_generation') $goals[$w['locus']] = $held[$w['locus']] ?? $w;
            foreach ($held as $l => $g) if ($g['status'] === 'needs_generation') $goals[$l] = $g;
            $live = array_diff(array_keys($wants), array_keys(array_filter($held, fn($g) => $g['status'] !== 'needs_generation')));   // 導入が要る座位は、いまの個体からは出ない
            $reach = function (array $a, array $b) use ($live, $wants, $cross): bool { $ok = [true, true]; foreach ($live as $l) { $h = $cross($l, $a[$l][0], $b[$l][1], $wants[$l]); $ok = [$ok[0] && $h[0], $ok[1] && $h[1]]; } return $ok[0] || $ok[1]; };
            $either = fn(array $a, array $b) => $reach($a, $b) || $reach($b, $a);
            // 進められる組を全部並べ、相手のある組を数える
            // 要る変異を受け持たない組（ダークを落とすだけなど）は、それが無いと終われないときだけ、計画に出る
            $lone = fn(string $m, string $f) => !array_filter($goals, fn($g) => array_filter(array_merge(...$young($g['locus'], $birds[$m], $birds[$f])), fn($x) => array_intersect($x, $g['alleles'])));
            $bareToo = (bool)array_filter($p['pairs'], fn($r) => $lone($r['male'], $r['female'])); $bares += (int)$bareToo;
            $solo = fn(array $b): array => array_combine(array_keys($wants), array_map(fn($l) => $b['sex'] === 'male' ? [[$key($bare($l, $b['genotype'][$l]))], []] : [[], [$key($bare($l, $b['genotype'][$l]))]], array_keys($wants)));   // 手持ちの個体は、その遺伝子型だけが生まれる「組」として数える
            $e = new PairEvaluator(array_values($birds)); $rows = $odd = $holding = [];
            foreach ($birds as $m) foreach ($birds as $f) if ($m['sex'] === 'male' && $f['sex'] === 'female') {
                $k = array_combine(array_keys($wants), array_map(fn($l) => $young($l, $m, $f), array_keys($wants)));
                if (!$bareToo && $lone($m['id'], $f['id'])) continue;
                if ($lone($m['id'], $f['id'])) $odd[] = $k; else $holding[] = $k;
                $h = $e->evaluate($m, $f, true); if ($h['health']['canBreed'] && !$h['validation']['stop']) { $rows[$m['id'] . $f['id']] = $k; $pairOf[$m['id'] . $f['id']] = [$m['id'], $f['id']]; }
            }
            // 目標に合う組の数（外した組も数える）: 次の世代で目標の出る相手が居る組。要る変異を受け持つ組にそれが1つも無ければ（3世代以上かかる）、受け持つ組は全部数える
            $fits = fn(array $list) => count(array_filter($list, fn($k) => (bool)array_filter(array_merge($rows, array_map($solo, array_values($birds))), fn($x) => $either($k, $x)))); $fit = ($fits($holding) ?: count($holding)) + $fits($odd);
            $good = array_filter($rows, fn($a) => (bool)array_filter($rows, fn($b) => $either($a, $b))); $name = fn(array $r) => $r['male'] . $r['female'];
            $id = $name($p['pairs'][0]); $first = $rows[$id]; $second = isset($p['pairs'][1]) ? $rows[$name($p['pairs'][1])] : $first;
            if ($p['candidates'] !== $fit) $fail('候補の数');
            if ($good && !isset($good[$id])) $fail('相手の無い組を1組目にする');
            if (empty($p['finalParents']['male']['bird']) && empty($p['finalParents']['female']['bird']) && count($rows) > 1 && !$either($first, $second) && array_filter($rows, fn($b, $i) => $i !== $id && $either($first, $b), ARRAY_FILTER_USE_BOTH)) $fail('目標の出ない2組目');
            if (empty($p['finalParents']['male']['bird']) && empty($p['finalParents']['female']['bird']) && count($p['pairs']) < min(3 - ($p['finalF'] > 0 ? 1 : 0), count($good ?: $rows))) $fail('組を省く');
            // 最後の組の親を出す組の行は、残す性別の子だけを言う（手持ちの個体に掛ける計画の1組目も）。1組の子どうしの計画は、息子と娘に残すものが同じときだけ（違えば、性別を分けない）
            $sexAt = []; $cut = fn(array $c) => array_column($c, 'alleles', 'locus');
            foreach (['male' => 0, 'female' => 1] as $kept => $half) if (isset($p['finalParents'][$kept]['pair'])) $sexAt[$p['finalParents'][$kept]['pair'] - 1][] = $half;
            if (count($sexAt[0] ?? []) === 2 && array_filter($p['finalParents'], fn($x) => $cut($x['carries']) != $cut($p['pairs'][0]['carries']))) $sexAt = [];
            foreach ($p['pairs'] as $at => $r) { $c = $cut($r['carries']);
                foreach ($wants as $l => $ws) foreach ($sexAt[$at] ?? [null] as $half) { $kids = $half !== null ? $rows[$name($r)][$l][$half] : array_merge(...$rows[$name($r)][$l]); $has = fn($a) => count(array_filter($kids, fn($g) => in_array($a, $g, true)));
                    foreach ($c[$l] ?? [] as $a) if (!$has($a)) $fail('出ないアレルを残す');
                    if (empty($c[$l])) foreach (array_unique(array_intersect(...array_merge([$ws[0]], $ws))) as $a) if ($has($a) > 0 && $has($a) < count($kids)) $fail('要るアレルを挙げない'); } }
            if (empty($p['finalParents'])) continue;
            ['male' => $so, 'female' => $da] = $p['finalParents']; $at = [1 => $first, 2 => $second]; $held = $so['bird'] ?? $da['bird'] ?? null;
            if ($held !== null) { $n2++; $at['hand'] = $solo($birds[$held]); foreach ([&$so, &$da] as &$x) if (isset($x['bird'])) $x['pair'] = 'hand'; unset($x); if (in_array($held, [$p['pairs'][0]['male'], $p['pairs'][0]['female']], true)) $fail('親へ掛け戻す'); }
            elseif ($p['finalStop'] !== null && array_filter($rows, fn($k, $i) => array_filter($birds, fn($b) => !in_array($b['id'], $pairOf[$i], true) && $either($k, $solo($b)) && !array_filter($birds, fn($c) => $c['inbreedingGen'] > 0)), ARRAY_FILTER_USE_BOTH)) $fail('手持ちへ掛ける道を見落とす');
            $can = $reach($at[$so['pair']], $at[$da['pair']]);
            if (!$can && $reach($at[$da['pair']], $at[$so['pair']])) $fail('雄と雌が逆');
            if (($p['finalStop'] === 'later') === $can) $fail('later の言い方が違う');
            if ($can && ($p['finalStop'] === 'related') !== ($p['finalF'] >= $rules['inbreeding'][$rules['planLimit']])) $fail('related の言い方が違う');
            $ends[$p['finalStop'] ?? 'ok']++;
            // 書いたとおりの子（息子・娘）だけを残す
            $pick = function (array $x, int $i) use ($at): array { $c = array_column($x['carries'], 'alleles', 'locus'); $any = array_column($x['carries'], 'anyOf', 'locus'); $one = array_column($x['carries'], 'single', 'locus'); $o = [];
                foreach ($at[$x['pair']] as $l => $kids) $o[$l] = [$i => array_values(array_filter($kids[$i], fn($g) => !empty($any[$l]) ? (bool)array_intersect($c[$l], $g) : !array_diff($c[$l] ?? [], $g) && (empty($one[$l]) || count(array_intersect($g, $c[$l])) === 1)))] + [[], []]; return $o; };
            $A = $pick($so, 0); $B = $pick($da, 1);
            if (array_filter($A, fn($x) => !$x[0]) || array_filter($B, fn($x) => !$x[1])) $fail('生まれない子を残せと書く'); elseif ($can && !$reach($A, $B)) $fail('書いたとおりに残すと目標が出ない');
            // 最後の組の健康: 残すと書いたアレルか、残す性別のどの子も持つアレルの系統だけを数える
            $born = function ($pair, string $l) use ($p, $birds, $young) { $r = $p['pairs'][$pair - 1]; return $young($l, $birds[$r['male']], $birds[$r['female']]); };   // 目標の羽色に出ない座位（INO に隠れるファロー）も
            $side = function (array $x, int $i) use ($born, $rules, $get, $o, $p) { if (isset($x['bird'])) return array_column(array_merge($get($o, 'males'), $get($o, 'females')), 'traits', 'id')[$x['bird']]; $own = []; $c = array_column($x['carries'], 'alleles', 'locus');
                foreach ($rules['lineages'] as $line => $rule) { $own[$line] = false; foreach ($rule['genes'] as $l => $al) { $kids = $born($x['pair'], $l)[$i]; if (array_intersect($c[$l] ?? [], $al) || ($kids && !array_filter($kids, fn($g) => !array_intersect($g, $al)))) $own[$line] = true; } }
                $r = $p['pairs'][$x['pair'] - 1]; [$m] = array_values(array_filter($get($o, 'males'), fn($b) => $b['id'] === $r['male'])); [$d] = array_values(array_filter($get($o, 'females'), fn($b) => $b['id'] === $r['female']));
                return ['gen' => min($m['traits']['gen'], $d['traits']['gen']) > 0 ? 1 + max($m['traits']['gen'], $d['traits']['gen']) : 0, 'lineages' => $own, 'runs' => PairEvaluator::childRuns($m['traits'], $d['traits'], $own), 'series' => $m['traits']['series'], 'doubleFactor' => false, 'splits' => 0]; };
            $health = PairEvaluator::judge($side($so, 0), $side($da, 1), $p['finalF']); $healthy[(int)$health['canBreed']]++;
            if ([$health['canBreed'], $health['riskLevel']] !== [$p['finalHealth']['canBreed'], $p['finalHealth']['riskLevel']]) $fail('最後の組の健康の評価が違う');
        }
        return $bad(["計画 {$n} 件が、全部の組を数えた答えと合う: " . json_encode(array_map(fn($x) => [count($x), $x[0]], $ng), JSON_UNESCAPED_UNICODE) => !$ng,
            "場面がそろっている: {$n} " . json_encode([$ends, $healthy, $n2, $bares]) => $n >= 180 && $n2 >= 10 && min($ends) >= 10 && min($healthy) >= 5]);
    });
    // 目標の変異を受け持たない組（ダークを落とす・パーブルーを隠すだけの組）が要る計画。以前は、最後に目標が出るかを見る前に捨てて、組を1つも出さないか「3世代以上」「血縁の無い個体を導入して」と言った
    $reg('BreedingPlan: a pair that only drops dark or hides parblue is used when the target needs it; small flocks against every two-generation way', function () use ($bad) {
        $U = AgapornisLoci::RECORD_UNKNOWN_LOCI; $loci = AgapornisLoci::genotypeData()['loci'];
        $b = fn(string $id, string $sex, array $g = [], array $up = []) => ['id' => $id, 'sex' => $sex, 'genotype' => AgapornisLoci::overlay($sex, $g) + [$U => []], 'observed' => [], 'pedigree' => $up];
        $plan = fn(array $birds, string $t) => Api::answer(['action' => 'plan', 'birds' => $birds, 'targetKey' => $t]);
        $done = fn(array $p) => empty($p['error']) && ($p['oneGeneration'] ? $p['pairs'] && $p['pairs'][0]['health']['canBreed'] : $p['pairs'] && $p['finalStop'] === null && $p['finalHealth']['canBreed']);
        $one = $plan([$b('o', 'male', ['dark' => 'DD']), $b('a1', 'male', ['parblue' => 'aqaq']), $b('a2', 'female', ['parblue' => 'aqaq'])], 'green');
        $two = $plan([$b('m', 'male', [], ['sire' => 'p', 'dam' => 'q']), $b('f1', 'female', [], ['sire' => 'p', 'dam' => 'r']), $b('f2', 'female', ['dark' => 'DD'])], 'green');
        $three = $plan([$b('m', 'male', ['parblue' => 'aqaq']), $b('f1', 'female', ['parblue' => 'aqaq', 'pied_dom' => 'Pi+']), $b('f2', 'female', ['dark' => 'DD'])], 'pied_dom_green');
        // 小さな群れ: 認められる組だけで2世代で出せるなら、計画もそう言う（子の遺伝子型は、座位ごとに全部作る。連鎖する dark・parblue も、組換えがあるので全部出る）
        $kids = function (array $m, array $f, array $use) use ($loci): array { $out = [[]];
            foreach ($use as $l) { $next = []; foreach ($out as $g) foreach ($loci[$l]['genotypes'][$m['genotype'][$l]]['alleles'] as $x) foreach ($loci[$l]['genotypes'][$f['genotype'][$l]]['alleles'] as $y) { $c = AgapornisLoci::canonicalGenotype($l, $x . $y); $next[json_encode([$l => $c] + $g)] = [$l => $c] + $g; } $out = array_values($next); }
            return $out; };
        mt_srand(20270101); $miss = []; $n = $can = 0; $byColor = AgapornisLoci::genotypeData()['byColor'];
        for ($t = 0; $t < 150; $t++) {
            $target = ['green', 'aqua', 'pied_dom_green', 'violet_green'][$t % 4]; $use = ['dark', 'parblue', ['violet', 'violet', 'pied_dom', 'violet'][$t % 4]]; $birds = [];
            foreach (range(0, mt_rand(2, 4)) as $i) { $sex = $i % 2 ? 'female' : 'male'; $g = []; foreach ($use as $l) { $c = AgapornisLoci::canonicalGenotypes($l)[$sex]; $g[$l] = (string)$c[mt_rand(0, count($c) - 1)]; } $birds["b$i"] = $b("b$i", $sex, $g, mt_rand(0, 2) ? [] : ['sire' => 'p', 'dam' => 'q']); }
            $p = $plan(array_values($birds), $target); $n++; $e = new PairEvaluator(array_values($birds));
            $gives = function (array $x, array $y) use ($loci, $byColor, $target, $use): bool { foreach ($use as $l) { $hit = false; foreach ($loci[$l]['genotypes'][$x[$l]]['alleles'] as $u) foreach ($loci[$l]['genotypes'][$y[$l]]['alleles'] as $v) $hit = $hit || $loci[$l]['genotypes'][AgapornisLoci::canonicalGenotype($l, $u . $v)]['phenoForm'] === $loci[$l]['genotypes'][$byColor[$target]['male'][$l] ?? AgapornisLoci::wildGenotype($l, 'male')]['phenoForm']; if (!$hit) return false; } return true; };
            $ok = $way = []; foreach ($birds as $m) foreach ($birds as $f) if ($m['sex'] === 'male' && $f['sex'] === 'female' && !($at = $e->evaluate($m, $f, true))['validation']['stop'] && $at['health']['canBreed']) $ok[] = [$m, $f, $kids($m, $f, $use)];
            $near = fn(array $x, array $y) => PairEvaluator::tooClose($e->offspringInbreeding($x, $y));
            foreach ($ok as $i => [$m, $f, $k]) { if ($gives($m['genotype'], $f['genotype'])) $way = [1]; foreach ($way ? [] : $ok as $j => [$m2, $f2, $k2]) if ($i < $j && !$near([$m['id'], $f['id']], [$m2['id'], $f2['id']])) foreach ($k as $x) foreach ($k2 as $y) if ($gives($x, $y)) { $way = [$i, $j]; break 3; }
                foreach ($way ? [] : $birds as $h) if (!in_array($h['id'], [$m['id'], $f['id']], true) && !$near([$m['id'], $f['id']], [$h['id']])) foreach ($k as $x) if ($gives($x, $h['genotype'])) { $way = [$i, $h['id']]; break 2; }
                if ($way) break; }
            if ($way) { $can++; if (!$done($p)) $miss[] = $t . json_encode($way); }
        }
        // 「分からない」座位が残るのに、最後の世代と言い切らない（甲 × 丁の子は必ず ++ なので、丙が何を隠していても、次の世代にアクアは出ない）
        $unsure = $plan([$b('m', 'male'), ['genotype' => array_diff_key(AgapornisLoci::overlay('female', []), ['parblue' => 1, 'opaline' => 1]) + [$U => ['parblue', 'opaline']]] + $b('f1', 'female'), $b('f2', 'female', ['opaline' => 'opW'])], 'opaline_aqua');
        // 子を手持ちに掛ける計画も、健康の注意の軽い相手を選ぶ: INO の2世代目になる組と、ならない組がある。登録の順で変わらない
        $hen = [$b('f1', 'female', ['ino' => 'inoW', 'parblue' => 'aqaq']), $b('f2', 'female', ['ino' => 'inoW', 'parblue' => 'aqaq']), $b('f3', 'female', ['parblue' => 'aqaq'])]; $risk = [];
        foreach ([[0, 1, 2], [2, 0, 1], [1, 2, 0]] as $o) { $r = $plan([$b('m', 'male', ['ino' => 'inoino']), ...array_map(fn($i) => $hen[$i], $o)], 'creamino'); $risk[] = $r['finalHealth']['riskLevel'] . (int)isset($r['finalParents']['female']['bird']); }
        // R19-10-3: 血縁の無い3羽。b0 雄 tqtq・DD / b1 雌 tqaq・dd / b2 雄 +aq・dd。目標ダークグリーン（パーブルーが + を持つ・Dd）。
        // ダークを受け持つ組 b0×b1 の娘（tqtq か tqaq・Dd）× b2 は、+ を受け取る 1/2 × Dd 1/2 = 25%。受け持たない組 b2×b1 の娘（+tq か +aq・dd）× b0 は、+ を持つ娘 1/2 × 子は全部 Dd = 50%。
        // どちらも注意なし・血縁なしなので、並びの3番目（目標の出る割合）で 50% のほう（以前は、受け持つ組だけで終われると、比べずに 25% を言った）
        $rich = $plan([$b('b0', 'male', ['parblue' => 'tqtq', 'dark' => 'DD']), $b('b1', 'female', ['parblue' => 'tqaq']), $b('b2', 'male', ['parblue' => '+aq'])], 'darkgreen');
        return $bad(['オリーブとアクアからグリーン（組を出す）: ' . json_encode([$one['finalStop'], count($one['pairs'])]) => $done($one) && $one['finalF'] == 0, '半きょうだいしか居なくても、間に1世代はさむ' => $done($two) && $two['finalF'] === 0.0625,
            '受け持つ組だけで注意なし・血縁なしで終われても、目標がもっと出やすい計画があれば、そちら: ' . json_encode([$rich['pairs'][0]['male'] ?? null, $rich['finalParents']['male'] ?? null]) => $done($rich) && [$rich['pairs'][0]['male'], $rich['pairs'][0]['female']] === ['b2', 'b1']
                && ($rich['finalParents']['male']['bird'] ?? null) === 'b0' && ($rich['finalParents']['female']['pair'] ?? null) === 1 && $rich['finalF'] == 0 && $rich['finalHealth']['riskLevel'] === 'safe',
            'パイドを持たない組も使う' => $done($three) && $three['finalF'] == 0, '2世代で出せるのに、計画が言わない: ' . implode(' / ', array_slice($miss, 0, 4)) => !$miss, "出せる群れも出せない群れも試した: $can/$n" => $can >= 30 && $n - $can >= 10,
            '「分からない」座位が残る計画は、最後の組を決めない' => $unsure['finalParents'] === null && $unsure['atLeast'] && in_array('unknown', array_column($unsure['missing'], 'status'), true),
            '登録の順で、最後の組の健康の重さが変わらない: ' . json_encode($risk) => array_unique($risk) === ['safe1']]);
    });
    $reg('Linkage phase: mates that are unknown or read two ways, counted by hand', function () use ($bad) {
        $calc = new GeneticsCalculator(); $loci = array_keys(AgapornisLoci::LOCI); $U = AgapornisLoci::RECORD_UNKNOWN_LOCI;
        $wild = fn(string $sex) => array_combine($loci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, $sex), $loci));
        $rec = fn(string $sex, string $colour, array $g = []) => ['sex' => $sex, 'phenotype' => ['baseColor' => $colour], 'genotype' => $g];
        $cis = function (array $post, string $group, string $a, string $b) { foreach ($post[$group]['arrangements'] as $x) if (($x['haps'][0][$a] !== AgapornisLoci::wildAllele($a)) === ($x['haps'][0][$b] !== AgapornisLoci::wildAllele($b))) return $x['probability']; return null; };
        $son = $rec('male', 'green', ['cinnamon' => '+cin', 'ino' => '+ino', $U => []] + $wild('male'));
        // 相手の記録が無い: 相手の Z は1本。ino は +・pld・ino、cinnamon は +・cin のどれか（同じ重み）で、同じ相手の子みなに共通
        $r = AgapornisLoci::rate('cinnamon', 'ino');
        $like = function (bool $isCis, array $young) use ($r) {   // $young: [見た目の [シナモン, INO], 性別]。緑は [false, false]
            $sum = 0.0;
            foreach ([0, 1] as $mc) foreach (['+', 'pld', 'ino'] as $mi) { $p = 1 / 6;
                foreach ($young as [$look, $sex]) { $q = 0.0;
                    foreach ([0, 1] as $c) foreach ([0, 1] as $i) { $w = ($c === $i) === $isCis ? (1 - $r) / 2 : $r / 2;
                        $asSon = [$c && $mc, $i && $mi !== '+' ? ($mi === 'ino' ? true : null) : false] === $look; $asHen = [(bool)$c, (bool)$i] === $look;
                        $q += $w * ($sex === 'male' ? $asSon : ($sex === 'female' ? $asHen : ($asSon + $asHen) / 2)); }
                    $p *= $q; }
                $sum += $p; }
            return $sum; };
        $want = fn(array $young) => $like(true, $young) / ($like(true, $young) + $like(false, $young));
        $two = [['bird' => $rec('male', 'cinnamon_green'), 'mate' => null, 'mateKey' => 1], ['bird' => $rec('male', 'lutino'), 'mate' => null, 'mateKey' => 1]];
        $one = [['bird' => $rec('', 'green'), 'mate' => null]];
        // 相手のダークグリーンは、ダーク1因子か、バイオレット1因子（dd）のどちらか: 2本の染色体のダークは (d,d)・(d,D)・(D,d) が同じ重み。アクアを渡す染色体に D が載るのは 1/3。子はアクアのダーク1因子
        $dad = $rec('male', 'darkgreen', ['dark' => 'Dd', 'parblue' => '+aq', $U => []] + $wild('male')); $r2 = AgapornisLoci::rate('dark', 'parblue');
        $hen = $rec('female', 'darkgreen', ['parblue' => '+aq', $U => ['dark', 'violet']] + $wild('female')); $chick = $rec('male', 'aqua_dark');
        $olive = $rec('female', 'olive', ['parblue' => '+aq', $U => ['dark', 'violet']] + $wild('female'));
        $mixed = $cis($calc->phasePosterior(...kinOf($dad, null, null, [['bird' => $chick, 'mate' => $hen]])), 'autosomal_1', 'dark', 'parblue');
        $known = $calc->readRecord($rec('male', 'aqua', [$U => $loci]), 'male')['known'];
        return $bad([
            '同じ相手の息子2羽（相手の記録なし）' => abs($cis($calc->phasePosterior(...kinOf($son, null, null, $two)), 'Z_linked', 'cinnamon', 'ino') - $want([[[true, false], 'male'], [[false, true], 'male']])) < 1e-9,
            '性別の分からない子（相手の記録なし）' => abs($cis($calc->phasePosterior(...kinOf($son, null, null, $one)), 'Z_linked', 'cinnamon', 'ino') - $want([[[false, false], '']])) < 1e-9,
            '並べ方の数が読み方で違う相手' => abs($mixed - (2 * (1 - $r2) + $r2) / 3) < 1e-9,
            'ダークが DD か Dd の相手（どちらも野生型ではない）でも、成り立つ' => ($o = $calc->phasePosterior(...kinOf($dad, null, null, [['bird' => $chick, 'mate' => $olive]]))['autosomal_1'])['consistent'] && $o['informative'],
            '「不明」の一覧にあっても、見た目で1つに決まる座位は既知' => $known['parblue'] && !$known['dilute'] && !$known['ino'],
            '組換え率の3つ組: 両端ちょうどは成り立つ' => abs(inner('AgapornisLoci', 'doubleRecombination')(0.1, 0.3, 0.2) - 0.1) < 1e-12 && inner('AgapornisLoci', 'doubleRecombination')(0.1, 0.2, 0.3) < 1e-12,
        ]);
    });
    $reg('BreedingPlan and PathFinder: the parts that random flocks do not reach', function () use ($bad, $bird, $of) {
        $call = fn(object $o, string $name, ...$args) => inner($o, $name)(...$args);
        $green = AgapornisLoci::genotypeData()['byColor']['green']; $U = AgapornisLoci::RECORD_UNKNOWN_LOCI; $loci = array_keys(AgapornisLoci::LOCI);
        // シーグリーン（tq と aq）: ほかの座位が先に並んでいても、2組に1つずつ受け持たせる。両方が同じアレルしか出さないなら、そのまま
        $sea = new BreedingPlan([$bird('m', 'male'), $bird('f', 'female')], 'seagreen');
        $k = fn(string $l, string ...$a) => ['locus' => $l, 'alleles' => $a, 'anyOf' => count($a) > 1]; $names = fn(array $x) => array_map(fn($rows) => array_column($rows, 'alleles', 'locus'), $x);
        $given = $names($call($sea, 'shareAlleles', [$k('violet', 'V'), $k('parblue', 'tq', 'aq')], [$k('violet', 'V'), $k('dark', 'd'), $k('parblue', 'tq', 'aq')]));
        $same = $names($call($sea, 'shareAlleles', [$k('parblue', 'tq')], [$k('parblue', 'tq')]));
        $swap = $names($call($sea, 'shareAlleles', [$k('parblue', 'aq')], [$k('parblue', 'tq', 'aq')]));
        // 並びが同じ種類の組が7つ以上: 種類の出てくる順と、いちばんよい組の順が違っても、先に出る組を落とさない。
        // m1〜m6 は雌と血縁があり、あとの n1〜n6 が同じ遺伝子型で血縁が無い。その間の m7 だけの種類が、並びの先頭
        $kinds = ['dilute' => '+dil', 'edged' => '+Ed', 'pied_rec' => '+pi', 'fallow_pale' => '+flp', 'fallow_bronze' => '+flb', 'orangeface' => '+of', 'cinnamon' => '+cin'];
        $male = function (string $id, int $i, array $p = []) use ($bird, $green, $kinds) { $l = array_keys($kinds)[$i]; return $bird($id, 'male', 'green', ['pedigree' => $p, 'genotype' => [$l => AgapornisLoci::canonicalGenotype($l, $kinds[$l])] + $green['male']]); };
        $near = ['sire' => 'p', 'dam' => 'q', 'sire_sire' => 'z']; $flock = [$bird('f', 'female', 'aqua', ['pedigree' => ['sire' => 'r', 'dam' => 's', 'sire_sire' => 'z']])];
        for ($i = 0; $i < 6; $i++) $flock[] = $male("m$i", $i, ['sire' => "p$i", 'dam' => "q$i"] + $near);
        $flock[] = $male('m7', 6); for ($i = 0; $i < 6; $i++) $flock[] = $male("n$i", $i);
        $tied = (new BreedingPlan(eachBird($flock, ['away' => true]), 'aqua'))->make();
        // 羽色だけの個体（遺伝子型の記録なし）は、羽色から読む
        $look = fn(string $id, string $sex, string $colour) => ['id' => $id, 'sex' => $sex, 'pedigree' => [], 'inbreedingGen' => 0, 'observed' => ['baseColor' => $colour], 'genotype' => []];
        $only = (new BreedingPlan([$look('m', 'male', 'aqua'), $look('f', 'female', 'aqua')], 'aqua'))->make();
        $half = (new BreedingPlan([$look('m', 'male', 'darkgreen'), $bird('f', 'female', 'olive', ['genotype' => ['dark' => 'DD', $U => []] + array_combine($loci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, 'female'), $loci))])], 'olive'))->make()['pairs'][0] ?? [];
        // 系統の2つ目の座位だけが「不明」の子: 父がブロンズファローなら、緑の子も必ず1本持つ
        $pair = [$bird('s', 'male', 'fallow_bronze_green'), $bird('d', 'female')]; $wildAll = array_combine($loci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, 'male'), $loci));
        $kid = $bird('k', 'male', 'green', $of('s', 'd') + ['observed' => ['baseColor' => ''], 'genotype' => [$U => ['fallow_bronze']] + $wildAll]);
        $sure = $call(new PairEvaluator(array_merge($pair, [$kid])), 'ownTraits', $kid)['lineages'];
        // 経路の説明: オスだけを新しく入れる段でも、メスの説明を書く
        $pf = new PathFinder(); $pair = [$call($pf, 'foundationBird', 'aqua', 'male'), $call($pf, 'foundationBird', 'green', 'female')];
        $hen = array_values(array_filter($call($pf, 'simulateCross', ...$pair)['genotype'], fn($r) => $r['sex'] === 'female'))[0];
        $told = $call($pf, 'describeChain', [['male' => $pair[0], 'female' => $pair[1]], ['male' => $pair[0], 'female' => $call($pf, 'offspringAsParent', $hen['genotype'], 'female')]], 'aqua');
        $row = fn(string $gene) => ['parents' => ['male' => ['genes' => [$gene], 'alleles' => [], 'alike' => 0.5]], 'early' => 0.0]; $phase = ['pairings' => [['male_key' => 'x', 'cautions' => []]]];
        $named = array_map(fn($p) => $p['pairings'][0]['male_text_key'] ?? $p['pairings'][0]['male_key'], $call($pf, 'nameCarriers', ['phases' => [$phase, $phase, $phase]], [1 => $row('A'), 2 => $row('B')])['phases']);
        return $bad([
            '受け持ち: ほかの座位のあとにあっても分ける' => $given === [['violet' => ['V'], 'parblue' => ['tq']], ['violet' => ['V'], 'dark' => ['d'], 'parblue' => ['aq']]] || $given === [['violet' => ['V'], 'parblue' => ['aq']], ['violet' => ['V'], 'dark' => ['d'], 'parblue' => ['tq']]],
            '受け持ち: 同じアレルしか無ければ変えない' => $same === [['parblue' => ['tq']], ['parblue' => ['tq']]],
            '受け持ち: 相手から出ないほうを先に' => $swap === [['parblue' => ['aq']], ['parblue' => ['tq']]],
            '並びが同じ組の、いちばん先のもの: ' . json_encode(array_map(fn($p) => $p['male'], $tied['pairs'])) => $tied['pairs'][0]['male'] === 'm7',
            '羽色だけのダークグリーン × DD: オリーブは、ダーク1因子なら 50%、バイオレットの読み方なら 0%' => [$half['probability'] ?? null, $half['range'] ?? null] == [0.25, ['0.0', '50.0']],
            '羽色だけの2羽でも、1世代で出ると言う' => $only['oneGeneration'] && $only['pairs'][0]['probability'] == 1.0,
            '経路の説明: オスだけが新しい段でも、メスを書く' => array_keys($told[1]['parents']) === ['female'] && $told[1]['parents']['female']['genes'] === [['locus' => 'parblue', 'genotype' => '+aq']],
            '経路の説明: 「前の世代の子」と書くのは最後の組だけ' => $named === ['x', 'x', 'pf_prev_gen_carrier'],
            '系統の2つ目の座位' => !empty($sure['fallow']),
        ]);
    });
    $reg('BreedingPlan: order of the pairs, refusals and shares, on flocks small enough to check by hand', function () use ($bad) {
        $call = fn(object $o, string $name, ...$args) => inner($o, $name)(...$args);
        $get = 'innerValue';
        $loci = array_keys(AgapornisLoci::LOCI); $U = AgapornisLoci::RECORD_UNKNOWN_LOCI;
        $b = fn(string $id, string $sex, array $g = [], array $kin = []) => ['id' => $id, 'sex' => $sex, 'inbreedingGen' => 0, 'pedigree' => $kin, 'observed' => ['baseColor' => ''],
            'genotype' => $g + array_combine($loci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, $sex), $loci)) + [$U => []]];
        $plan = fn(array $birds, string $t) => (new BreedingPlan($birds, $t))->make(); $pairs = fn(array $p) => array_map(fn($x) => $x['male'] . $x['female'], $p['pairs']);
        // 目標ダイリュートアクア。m3 × f は両方の変異が出る。残りの組はアクアだけで、m2 × f（両方スプリット）は 75%、m1 × f は 50%
        $by75 = $plan([$b('m1', 'male'), $b('m2', 'male', ['parblue' => '+aq']), $b('m3', 'male', ['dilute' => 'dildil']), $b('f', 'female', ['parblue' => '+aq'])], 'dilute_aqua');
        // どちらの組も2つの変異が出る。mB は2つとも子で分かれるので割合を出さず、必ずダイリュートを渡す mA（分かれるのはアクアだけ）を先にする
        $sure = $plan([$b('mB', 'male', ['dilute' => '+dil']), $b('mA', 'male', ['dilute' => 'dildil']), $b('f', 'female', ['parblue' => '+aq'])], 'dilute_aqua');
        // 目標は父と娘・兄と妹からしか出ない。間に1世代をはさんでも、残る組は f2・f3 と m だけで、子は半きょうだい（12.5%）・全きょうだい（25%）
        $kin = ['sire' => 's', 'dam' => 'd']; $close = [$b('m', 'male', ['parblue' => 'aqaq'], $kin), $b('x', 'female', ['parblue' => 'aqaq'], $kin)];
        $full = $plan(array_merge($close, [$b('f2', 'female')]), 'aqua'); $half = $plan(array_merge($close, [$b('f2', 'female'), $b('f3', 'female')]), 'aqua');
        // 1組目どうしが同じ並びのとき、1組目の候補ごとに2組目を探し切る: m5 × f7 を先に見ても、血縁の無い m4 × f7 と m5 × f6 を見落とさない
        $free = $plan([$b('m4', 'male'), $b('m5', 'male', ['opaline' => '+op', 'cinnamon' => 'cincin']), $b('f6', 'female', ['cinnamon' => 'cinW']), $b('f7', 'female', ['opaline' => 'opW', 'cinnamon' => 'cinW'])], 'opaline_green');
        // 残すと書いた子の割合。アレルのどれか1つでよい（anyOf）ときも、1つも持たない子は数えない。必ず渡る座位のあとの座位も数える
        $o = new BreedingPlan([$b('m', 'male', ['parblue' => '+tq', 'dilute' => 'dildil']), $b('f', 'female')], 'dilute_seagreen'); $o->make(); [$m] = $get($o, 'males'); [$f] = $get($o, 'females');
        $kept = fn(array ...$k) => $call($o, 'keptChance', $m, $f, array_map(fn($x) => ['locus' => $x[0], 'alleles' => $x[1], 'anyOf' => $x[2]], $k))[0];
        // 並べ方が決まっていない親（伴性の組だけ）。確率が 1 と 0 の記録は、決まっている
        $cross = ['cinnamon' => '+cin', 'ino' => '+ino'];
        // 娘の記録（羽色だけ）を証拠にする。3座位がヘテロの父に緑・シナモン・ルチノーの娘がいれば、4通りの並べ方のうち3つは確率 0（二重組換えは 0%）
        $open = fn(array $more, array $daughters = [], string $target = 'cinnamon_ino_green') => $plan([$b('m', 'male', $cross + $more), $b('f', 'female'), ...array_map(fn($c, $i) => ['id' => "k$i", 'sex' => 'female', 'away' => true, 'genotype' => [], 'observed' => ['baseColor' => $c], 'pedigree' => ['sire' => 'm']], $daughters, array_keys($daughters))], $target)['pairs'][0]['phaseOpen'] ?? null;
        $calc = new GeneticsCalculator(); $noColour = $calc->calculateOffspring(['f_mode' => 'fromdb', 'f_db_genotype' => json_encode([$U => ['ino']] + $b('m', 'male')['genotype']), 'f_db_baseColor' => '', 'm_mode' => 'genotype', 'no_filter' => 1]);
        $form = new BirdForm(['sex' => 'male', 'known' => array_diff_key($cross + $b('m', 'male')['genotype'], [$U => 1]), 'colour' => '', 'unknown' => []]);
        // 相を「確定」と書くのは、利用者が選んだか、選んであった相が答えと同じときだけ
        $ways = inner($form, 'open')(inner($form, 'bird')());
        $written = fn(?string $pick, array $choices = [], array $stored = []) => inner($form, 'withPhase')([], $ways, ['Z_linked' => ['labels' => ['cin·ino / +', 'cin / ino'], 'selected' => $pick]], $choices, $stored)['phase_known'] ?? null;
        $was = inner($form, 'withPhase')([], $ways, ['Z_linked' => ['labels' => ['cin·ino / +', 'cin / ino'], 'selected' => 'cin / ino']], ['Z_linked' => 'cin / ino'], []);
        $seen = function (array $parent, array $kid) use ($b) { $as = fn(string $sex, string $c) => ['sex' => $sex, 'phenotype' => ['baseColor' => $c], 'genotype' => []];
            foreach ((new FamilyEstimatorV3())->estimate(['sire' => $as('male', $parent[0]), 'dam' => $as('female', $parent[1]), 'offspring' => [$as(...$kid)]], 'offspring_0')['loci'] as $l) if ($l['locusKey'] === 'pied_dom') return !empty($l['hiddenPossible']); return null; };
        return $bad([
            '無くなった並べ方を選んであっても、いまの答えを確定と書かない' => $written('cin / ino', ['Z_linked' => 'op / ino']) === null && $written('cin / ino', ['Z_linked' => 'cin / ino']) === true,
            '割合の高い組を先に: ' . implode(',', $pairs($by75)) => $pairs($by75) === ['m3f', 'm2f'],
            '必ず渡る座位は、分かれる座位に数えない: ' . implode(',', $pairs($sure)) => $pairs($sure)[0] === 'mAf',
            '近すぎる組しか無く、間に1世代をはさんでも近いままなら、勧めない' => ($full['error'] ?? null) === 'target_pairs_too_close' && ($half['error'] ?? null) === 'target_pairs_too_close',
            '2組目を探し切る: ' . implode(',', $pairs($free)) => array_slice($pairs($free), 0, 2) === ['m4f7', 'm5f6'] && $free['finalF'] == 0 && $free['finalStop'] === null,
            'どれか1つ持つ子の割合' => $kept(['parblue', ['tq', 'aq'], true]) === 0.5,
            '必ず渡る座位のあとの座位も数える' => $kept(['dilute', ['dil'], false], ['parblue', ['tq'], false]) === 0.5,
            '相が決まっていない親' => $open([]) === true && $open(['opaline' => '+op'], ['green', 'cinnamon_green', 'lutino'], 'opaline_lutino') === false && $open([], ['lutino']) === true,
            '羽色も無く、羽色の一覧にある組み合わせの「不明」は、野生型で埋めずに断る' => !empty($noColour['errors'] ?? $noColour['error'] ?? null) || empty($noColour['phenotype']),
            '記録の羽色が無ければ、食い違いと言わない' => !GeneticsCalculator::recordClashes(['sex' => 'male', 'genotype' => ['dark' => 'Dd']]) && !GeneticsCalculator::recordClashes(['sex' => 'male', 'genotype' => ['dark' => 'Dd'], 'observed' => ['baseColor' => 'darkgreen']]) && GeneticsCalculator::recordClashes(['sex' => 'male', 'genotype' => ['parblue' => 'aqaq'], 'observed' => ['baseColor' => 'green']]),
            '親子の記録から決まっただけの相は、確定と書かない' => $written('cin / ino') === null && $written('cin / ino', ['Z_linked' => 'cin / ino']) === true && $written('cin / ino', [], $was) === true && $written('cin·ino / +', [], $was) === null && $written(null) === null,
            '見た目に出ないパイドの印は、「なし 100%」にだけ' => $seen(['green', 'green'], ['male', 'green']) === true && $seen(['pied_dom_green', 'green'], ['male', 'pied_dom_green']) === false && $seen(['pied_dom_green', 'green'], ['male', 'green']) !== null,
        ]);
    });
    $reg('BirdForm: the record made from the registration form, and the phase', function () use ($bad) {
        $loci = array_keys(AgapornisLoci::LOCI);
        $wild = fn(string $sex) => array_combine($loci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, $sex), $loci));
        $form = fn(string $sex, array $known, string $colour = '', ?array $unknown = null) => new BirdForm(['sex' => $sex, 'known' => $known, 'colour' => $colour, 'unknown' => $unknown ?? array_values(array_diff($loci, array_keys($known)))]);
        $seen = function (BirdForm $f) { $r = $f->record(); return $r['error'] ?? implode(' ', array_map('strval', $r['observed'])); };
        $split = ['cinnamon' => '+cin', 'ino' => '+ino'] + $wild('male');
        $ask = fn(array $choices = [], array $stored = [], array $more = []) => $form('male', $split)->answer($choices, $stored, $more ? ['family' => kinOf(['sex' => 'male', 'genotype' => $split], $more['sire'] ?? null, $more['dam'] ?? null)[1]] : []);
        $rec = fn(string $colour, string $sex) => ['sex' => $sex, 'phenotype' => ['baseColor' => $colour], 'genotype' => AgapornisLoci::genotypeData()['byColor'][$colour][$sex]];
        $cis = 'cin·ino / +'; $trans = 'cin / ino'; $key = AgapornisLoci::RECORD_PHASE_WEIGHTS;
        $z = fn(array $r) => $r['genotype']['Z_linked']; $haps = fn(array $h1, array $h2) => ['Z1' => $h1, 'Z2' => $h2];
        $a = $haps(['ino' => 'ino', 'cinnamon' => 'cin'], ['cinnamon' => '+']); $sel = fn(array $r) => $r['phases']['Z_linked']['selected'];
        $fixed = ['sire' => $rec('cinnamon_ino_green', 'male'), 'dam' => $rec('green', 'female')];
        $near = $ask([], [], ['sire' => ['sex' => 'male', 'phenotype' => ['baseColor' => 'green'], 'genotype' => $ask(['Z_linked' => $cis])['genotype']]]);
        $hen = $form('female', ['cinnamon' => 'cinW', 'ino' => 'inoW'] + $wild('female'))->answer([], [], []);
        $refused = function (array $known, string $sex = 'male') { try { new BirdForm(['sex' => $sex, 'known' => $known]); return false; } catch (InvalidArgumentException $e) { return true; } };
        $mixed = $form('male', ['parblue' => 'aq+'], 'green')->record()['genotype'];
        return $bad([
            // メスにしか無い値（W を持つ）が書かれた性別不明の個体は、その値をメスの記録として読む。オスの値ならオスとして読む
            '性別不明: 伴性の値から、メスかオスかを読む' => array_map(fn($v) => $form('unknown', ['ino' => $v], 'lutino')->record()['genotype'], ['inoW', 'inoino'])
                === array_map(fn($sex, $v) => ['ino' => $v] + $form($sex, ['ino' => $v], 'lutino')->record()['genotype'], ['female', 'male'], ['inoW', 'inoino']),
            '羽色だけ' => $seen($form('female', [], 'lutino')) === 'lutino input' && $form('female', [], 'lutino')->record()['genotype'] === [AgapornisLoci::RECORD_UNKNOWN_LOCI => $loci],
            '不明の座位は一覧に残し、入力した座位は正規の表記' => $mixed['parblue'] === '+aq' && $mixed[AgapornisLoci::RECORD_UNKNOWN_LOCI] === array_values(array_diff($loci, ['parblue'])),
            '不明があるのに羽色が無い' => $seen($form('male', ['dark' => 'Dd'])) === 'reg_color_required',
            '羽色を遺伝子型から導く' => $seen($form('male', ['dark' => 'DD', 'parblue' => 'aqaq'] + $wild('male'))) === 'aqua_olive genotype' && $seen($form('male', ['ino' => 'inoino'] + $wild('male'))) === 'lutino genotype',
            '書かれなかった座位は野生型として導く' => $seen($form('male', [], '', [])) === 'green genotype',
            '羽色と合わない・スプリットは合う・知らない羽色' => $seen($form('male', ['parblue' => 'aqaq'], 'green')) === 'reg_color_conflict' && $seen($form('male', ['parblue' => '+aq'], 'green')) === 'green input' && $seen($form('male', [], 'x')) === 'reg_color_conflict',
            '入力したダークは、羽色の記録に写さない' => $seen($form('male', [], 'darkgreen')) === 'darkgreen input' && $seen($form('male', ['dark' => 'Dd'], 'darkgreen')) === 'darkgreen input',
            'ダークグリーンのもう一方の読み方（バイオレット1因子）' => $seen($form('male', ['dark' => 'dd'], 'darkgreen')) === 'darkgreen input' && $seen($form('male', ['violet' => 'Vv'], 'darkgreen')) === 'darkgreen input'
                && $seen($form('male', ['dark' => 'Dd', 'violet' => 'Vv'], 'darkgreen')) === 'reg_color_conflict' && $seen($form('male', ['dark' => 'dd', 'violet' => 'vv'], 'darkgreen')) === 'reg_color_conflict'
                && $seen($form('male', ['dark' => 'dd', 'parblue' => 'aqaq'], 'darkgreen')) === 'reg_color_conflict',
            '無効な遺伝子型・性別と両立しない遺伝子型・無い座位は断る' => $refused(['dark' => 'xx']) && $refused(['ino' => '+ino'], 'female') && $refused(['ino' => 'inoW']) && $refused(['zz' => '++']) && $refused(['dark' => ['Dd']]) && !$refused(['ino' => 'inoW'], 'female'),
            '相の並べ方と、不明のときの記録' => $ask()['phases'] == ['Z_linked' => ['loci' => ['cinnamon', 'ino', 'opaline'], 'labels' => [$cis, $trans], 'selected' => null,
                'estimate' => ['consistent' => true, 'informative' => false, 'fixed' => false, 'options' => [[$cis, '50.0'], [$trans, '50.0']]]]]
                && !array_intersect_key($ask()['genotype'], array_flip([$key, 'phase_known', 'phase_known_autosomal_1', 'Z_linked', 'autosomal_1'])),
            '選んだ相' => GeneticsCalculator::phaseLabel(array_values($z($ask(['Z_linked' => $cis])))) === $cis && GeneticsCalculator::phaseLabel(array_values($z($ask(['Z_linked' => $trans])))) === $trans && $ask(['Z_linked' => $trans])['genotype']['phase_known'] === true,
            'いまの並べ方に無い名前は選ばない' => $sel($ask(['Z_linked' => 'op / +'])) === null && $sel($ask(['Z_linked' => 0])) === null,
            '保存済みの相' => $sel($ask([], ['Z_linked' => $a])) === $cis && $sel($ask([], ['Z_linked' => $a, 'phase_known' => false])) === null && $sel($ask(['Z_linked' => null], ['Z_linked' => $a])) === null
                && $sel($ask([], ['Z_linked' => $haps(['opaline' => 'op'], [])])) === null && $sel($ask([], ['Z_linked' => ['Z1' => $a['Z1'], 'Z2' => null]])) === null && $sel($ask([], ['Z_linked' => ['Z1' => null, 'Z2' => $a['Z1']]])) === null,
            '親から1つに決まる相は、保存済みの相より先で、利用者の選択より後' => $sel($ask([], ['Z_linked' => $haps(['cinnamon' => 'cin'], ['ino' => 'ino'])], $fixed)) === $cis && $sel($ask(['Z_linked' => $trans], [], $fixed)) === $trans
                && $ask([], [], $fixed)['phases']['Z_linked']['estimate']['fixed'] === true,
            '1つに決まらない推定は、確率の高い順に見せる' => $sel($near) === null && $near['phases']['Z_linked']['estimate']['options'][0] === [$cis, '97.0'] && !$near['phases']['Z_linked']['estimate']['fixed'],
            // 記録が変われば答えも変わるので、書き込むと、親を替えたあとも古い相が確定のまま残る
            '親子の記録から分かる相は、記録に書かない' => array_filter([$near, $ask([], [], $fixed), $ask(['Z_linked' => null], [], $fixed)], fn($r) => isset($r['genotype']['phase_known']) || isset($r['genotype'][$key])) === []
                && $ask(['Z_linked' => $cis], [], $fixed)['genotype']['phase_known'] === true,
            'ダークとパーブルーだけがヘテロ' => array_map(fn($x) => $x['labels'], $form('male', ['dark' => 'Dd', 'parblue' => '+aq'] + $wild('male'))->answer([], [], [])['phases']) === ['autosomal_1' => ['D·aq / +', 'D / aq']],
            'メスの Z は1本' => $hen['phases'] === [] && $hen['genotype']['ino'] === 'inoW' && !isset($hen['genotype']['Z_linked']),
            '家系図の入力: 羽色と遺伝子型が合うか' => array_map(fn($x) => AgapornisLoci::colourFits(...$x), [['male', ['parblue' => 'tqtq'], 'lutino'], ['male', ['ino' => 'inoino'], 'lutino'], ['male', ['ino' => 'inoino'], 'green'], ['unknown', ['ino' => 'inoW'], 'lutino'],
                ['unknown', ['ino' => 'inoino'], 'lutino'], ['unknown', ['ino' => '++'], 'lutino'], ['male', ['parblue' => 'zz', 'x' => '++'], 'green'], ['male', ['parblue' => 'tqtq'], 'nope'], ['female', ['ino' => 'inoino'], 'green'], ['male', ['parblue' => '+aq'], 'green'], ['unknown', ['parblue' => 'zz'], 'green']]) === [false, true, false, true, true, false, true, true, false, true, true],
            '定義に無い羽色の名前は、聞き返すときだけ添える' => (fn($sure, $ask) => $sure['observed']['baseColor'] === '' && !isset($sure['name']) && !empty($ask['combination']) && $ask['name'] === (new BirdRecord(['sex' => 'male'] + $sure))->view()['name'])(
                $form('male', ($odd = ['parblue' => 'aqaq', 'edged' => 'eded', 'dilute' => 'dildil', 'opaline' => 'opop', 'cinnamon' => 'cincin']) + $wild('male'))->answer([], [], []),
                (new BirdForm(['sex' => 'male', 'known' => $odd, 'colour' => '', 'unknown' => array_values(array_diff(array_keys(AgapornisLoci::LOCI), array_keys($odd)))]))->answer([], [], [])),
            '断る入力でも、相の欄は返す' => (fn($r) => isset($r['error']) && !isset($r['genotype']) && $r['phases']['Z_linked']['labels'] === [$cis, $trans])($form('male', $split, 'lutino')->answer([], [], [])),
        ]);
    });
    $reg('BirdForm: phase settled only by the 0% double crossover, kept estimates, and combinations without a colour', function () use ($bad) {
        $loci = array_keys(AgapornisLoci::LOCI); $U = AgapornisLoci::RECORD_UNKNOWN_LOCI; $W = AgapornisLoci::RECORD_PHASE_WEIGHTS; $calc = new GeneticsCalculator();
        $wild = fn(string $sex) => array_combine($loci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, $sex), $loci));
        $hen = fn(string $colour) => ['bird' => ['sex' => 'female', 'phenotype' => ['baseColor' => $colour], 'genotype' => []], 'mate' => ['sex' => 'female', 'phenotype' => ['baseColor' => 'green'], 'genotype' => []]];
        $form = fn(array $known, array $in = []) => new BirdForm($in + ['sex' => 'male', 'known' => $known, 'colour' => '', 'unknown' => array_values(array_diff($loci, array_keys($known)))]);
        $three = ['cinnamon' => '+cin', 'ino' => '+ino', 'opaline' => '+op'] + $wild('male'); $two = ['opaline' => '++'] + $three;
        $est = fn(array $known, array $kids) => $form($known)->answer([], [], ['family' => kinOf(['sex' => 'male', 'genotype' => $known], null, null, array_map($hen, $kids))[1]])['phases']['Z_linked']['estimate'];
        // 緑・シナモン・ルチノーの娘: 並べ方 4 つのうち 3 つは、娘のどれかに二重組換えが要る
        $only = $est($three, ['green', 'cinnamon_green', 'lutino']); $post = $calc->phasePosterior(...kinOf(['sex' => 'male', 'phenotype' => ['baseColor' => 'green'], 'genotype' => $three + [$U => []]], null, null, array_map($hen, ['green', 'cinnamon_green', 'lutino'])))['Z_linked'];
        $cisDad = ['family' => kinOf(['sex' => 'male', 'genotype' => $two], ['sex' => 'male', 'phenotype' => ['baseColor' => 'cinnamon_ino_green'], 'genotype' => AgapornisLoci::genotypeData()['byColor']['cinnamon_ino_green']['male']])[1]];
        // 羽色の一覧に無い組み合わせ
        $odd = ['parblue' => 'aqaq', 'edged' => 'EdEd', 'dilute' => 'dildil', 'opaline' => 'opop', 'cinnamon' => 'cincin'] + $wild('male'); unset($odd['ino']);
        $asked = $form($odd)->answer([], [], []); $told = $form($odd, ['unseen' => true])->answer([], [], []);
        $cross = fn(array $g, string $colour) => $calc->calculateOffspring(['f_mode' => 'fromdb', 'f_db_genotype' => json_encode($g), 'f_db_baseColor' => $colour, 'm_mode' => 'genotype', 'no_filter' => 1]);
        $codes = function (string $colour, array $unknown) use ($cross, $U, $wild) { $o = []; foreach ($cross([$U => $unknown] + AgapornisLoci::genotypeData()['byColor'][$colour]['male'] + $wild('male'), $colour)['assumptions'] as $a) if ($a['code'] !== 'record_unknown_loci') $o[$a['code']] = $a['loci'] ?? []; return $o; };
        $lutino = $codes('lutino', ['violet', 'edged']); $lutinoKnown = $codes('lutino', ['orangeface']); $pied = $codes('pied_dom_green', ['pied_dom']);
        $child = function (string $colour, string $locus) use ($wild) { $any = fn(string $s, string $c) => ['sex' => $s, 'phenotype' => ['baseColor' => $c], 'genotype' => []];
            foreach ((new FamilyEstimatorV3())->estimate(['sire' => $any('male', 'green'), 'dam' => $any('female', 'green'), 'offspring' => [$any('male', $colour)]], 'offspring_0')['loci'] as $l) if ($l['locusKey'] === $locus) return !empty($l['hiddenPossible']); return null; };
        $look = function (string $colour, string $sex = 'male') { return array_column((new GenotypeEstimator())->estimate($sex, $colour, 'none')['loci'], 'standing', 'locusKey')['cinnamon']; };
        // 段階 look の文は「見た目では変異なし」。変異を持つと答えた行に、この段階を付けない
        $lookMutant = [];
        foreach (array_keys(AgapornisLoci::colours()) as $c) foreach (['male', 'female'] as $s) foreach ((new GenotypeEstimator())->estimate($s, $c, 'none')['loci'] ?? [] as $l) if ($l['standing'] === 'look' && $l['genotype'] !== AgapornisLoci::wildGenotype($l['locusKey'], $s)) $lookMutant[] = "$c/$s/{$l['locusKey']}";
        return $bad([
            '二重組換えが 0% だから決まった相は、確定と言わない' => $only['noDouble'] === true && $only['fixed'] === false && $only['options'][0] === ['ino·op / cin', '100.0'] && ($post['noDouble'] ?? null) === true,
            '二重組換えが少しあっても答えが変わらない相には、付けない' => !isset($est($three, ['green', 'cinnamon_green'])['noDouble']) && (fn($e) => $e['fixed'] && !isset($e['noDouble']))($form($two)->answer([], [], $cisDad)['phases']['Z_linked']['estimate']),
            '印を調べても、計算の結果は変わらない' => (fn($a) => abs(array_sum($a) - 1) < 1e-9 && max($a) === 1.0)(array_column($post['arrangements'], 'probability')),
            '一覧に無い組み合わせは、見た目に出ていないかを聞く' => ($asked['error'] ?? null) === 'reg_color_required' && ($asked['combination'] ?? null) === true && $asked['name']['en'] === 'Opaline Cinnamon Dilute Edged Aqua',
            '確かめたあとは、不明のまま記録する' => !isset($told['error']) && $told['genotype'][$U] === ['ino'] && $told['observed']['baseColor'] === '',
            '羽色を選べる組み合わせでは、聞かずに断る' => (fn($r) => $r['error'] === 'reg_color_required' && !isset($r['combination']))($form(array_diff_key($wild('male'), ['ino' => 1]), ['unseen' => true])->answer([], [], [])),
            '一覧に無い組み合わせの親は、不明の座位を野生型で計算する' => ($r = $cross($told['genotype'], '')) && empty($r['errors']) && !empty($r['phenotype']) && in_array('ino', array_merge(...array_column($r['assumptions'], 'loci')), true)
                && $r['phenotype'] == $cross([$U => []] + $told['genotype'], '')['phenotype'] && in_array('record_unseen_loci', array_column($r['assumptions'], 'code'), true),
            '見た目に出ていないと確かめていない記録は、羽色が空なら計算しない' => isset($cross(array_diff_key($told['genotype'], [AgapornisLoci::RECORD_UNSEEN_LOCI => 1]), '')['errors']),
            'ルチノーの不明の座位: 隠れる座位と、バイオレットの断りを残す' => $lutino === ['ino_hidden' => ['edged'], 'violet_unknown' => ['violet']] && $lutinoKnown === [],
            '同じ羽色なら、羽色の入力でも、全部が不明の登録でも、羽色から読んだ前提は同じ' => (function () use ($calc, $U, $wild) {
                $only = fn(array $r) => (function (array $c) { sort($c); return $c; })(array_values(array_diff(array_column($r['assumptions'] ?? [], 'code'), ['no_hidden_splits', 'record_unknown_loci'])));
                foreach (array_keys(AgapornisLoci::colours()) as $c) {
                    $typed = $only($calc->calculateOffspring(['f_mode' => 'phenotype', 'f_baseColor' => $c, 'f_darkness' => 'none', 'm_mode' => 'genotype', 'no_filter' => 1]));
                    if ($typed !== $only($calc->calculateOffspring(['f_mode' => 'fromdb', 'f_db_genotype' => json_encode([$U => array_keys(AgapornisLoci::LOCI)] + $wild('male')), 'f_db_baseColor' => $c, 'm_mode' => 'genotype', 'no_filter' => 1]))) return false;
                }
                return true;
            })(),
            'ドミナントパイドが不明: 1因子とした、の断りを残す' => $pied === ['dominant_single_factor' => ['pied_dom']],
            '家族推定: 不完全浸透の報告がある座位の「なし 100%」に印を付ける' => $child('green', 'pied_dom') === true && $child('green', 'cinnamon') === false && $child('pied_dom_green', 'pied_dom') === false,
            '「見た目では変異なし」と書く座位は、野生型だけ: ' . implode(' ', $lookMutant) => $lookMutant === [],
            'INO のシナモンは、見た目のとおりとした値' => $look('pure_white', 'female') === 'faint' && $look('lutino', 'female') === 'faint' && $look('cinnamon_ino_green', 'female') === 'faint' && $look('green') !== 'faint',
        ]);
    });
    $reg('Colour definitions: eye colour and category follow from the genotype', function () use ($bad) {
        $defs = AgapornisLoci::colours();
        // 期待値は手で書く: 赤い目はファロー（Lovebirds Compendium の「赤目」の変異）と INO だけ
        $red = array_filter($defs, fn($d) => array_intersect_key($d['genotype'], ['ino' => 1, 'fallow_pale' => 1, 'fallow_bronze' => 1]) && ($d['genotype']['ino'] ?? '') !== 'pldpld');
        $cat = fn(string $c) => AgapornisLoci::categoryLabel($defs[$c]['category']);
        return $bad([
            '目の色: ' . implode(',', array_keys(array_filter($defs, fn($d, $k) => ($d['eye'] === 'red') !== isset($red[$k]), ARRAY_FILTER_USE_BOTH))) => array_keys(array_filter($defs, fn($d) => $d['eye'] === 'red')) === array_keys($red),
            '分類' => [$cat('olive'), $cat('lutino'), $cat('opaline_green'), $cat('df_violet_edged_olive')] === ['グリーン系', 'INO系', 'オパーリン系', 'バイオレット+エッジド系'],
            '目の色の言葉は、黒と赤だけ' => array_diff(array_column($defs, 'eye'), ['black', 'red']) === [],
        ]);
    });
    // ---- 家系図・取り込み・健康評価の検収で見つかった誤り ----
    $reg('Family inference: one bird in two places is counted once', function () use ($bad) {
        // 祖父 G（緑）が父方と母方の両方に居る。G が +dil の確率は、緑と分かっているので 2/3。父母がともに +dil になるのは G が +dil のときだけで、
        // 孫が dildil になるのは 2/3 × 1/2 × 1/2 × 1/4 = 1/24 = 4.17%。別々の2羽として数えると (2/3 × 1/2)² × 1/4 = 2.78%
        $loci = array_keys(AgapornisLoci::LOCI);
        $green = fn(string $sex, string $id = '') => ['sex' => $sex, 'phenotype' => ['baseColor' => 'green'], 'genotype' => [AgapornisLoci::RECORD_UNKNOWN_LOCI => $loci], 'individual' => $id];
        $clean = ['sex' => 'female', 'phenotype' => ['baseColor' => 'green'], 'genotype' => array_combine($loci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, 'female'), $loci)) + [AgapornisLoci::RECORD_UNKNOWN_LOCI => []]];
        $any = ['sex' => 'male', 'phenotype' => [], 'genotype' => []];
        $share = function (array $map, string $target, string $locus, string $genotype) {
            foreach ((new FamilyEstimatorV3())->estimate($map, $target)['loci'] as $l) if ($l['locusKey'] === $locus) return array_column($l['candidates'], 'exactPercent', 'genotype')[$genotype] ?? 0;
        };
        $map = fn(string $a, string $b) => ['sire_sire' => $green('male', $a), 'dam_sire' => $green('male', $b), 'sire_dam' => $clean, 'dam_dam' => $clean, 'sire' => ['sex' => 'male'] + $any, 'dam' => ['sex' => 'female'] + $any, 'offspring' => [$any]];
        // 父と娘の組: 父 S（緑・+dil が 2/3）は母方の祖父でもある。母方の祖母は ++。子が dildil になるのは 2/3 × 1/2 × 1/4 = 1/12 = 8.33%
        $back = ['sire' => $green('male', 'b1'), 'dam_sire' => $green('male', 'b1'), 'dam_dam' => $clean, 'dam' => ['sex' => 'female'] + $any, 'offspring' => [$any]];
        // 親の記録は、多く書いてある位置から読む: 祖父 G の父が dildil なら G は +dil（G は緑）。親は母方の位置にだけ書いてある
        $deep = $map('b1', 'b1') + ['dam_sire_sire' => ['sex' => 'male', 'phenotype' => ['baseColor' => 'dilute_green'], 'genotype' => []]];
        // 独立の総当たり（1羽を1つの変数として、全員の遺伝子型の割り当てを数え上げたもの）の答え: [座位, 対象, 位置 => [個体, 観察], 子, 答え]。
        // 観察は、遺伝子型か、変異が出ている（true）・出ていない（false）・不明（null）
        $cases = [
            ['dilute', 'sire_dam', ['sire_sire' => ['sire_sire', false], 'sire_dam' => ['sire_dam', null], 'dam_sire' => ['sire_sire', false], 'dam_dam' => ['sire_dam', null], 'sire_sire_sire' => ['sire_sire_sire', false], 'sire_sire_dam' => ['sire_sire_dam', false], 'sire_dam_sire' => ['sire_dam_sire', '+dil'], 'sire_dam_dam' => ['sire_dam_dam', false], 'dam_sire_sire' => ['sire_sire_sire', false], 'dam_sire_dam' => ['sire_sire_dam', false], 'dam_dam_sire' => ['sire_dam_sire', '+dil'], 'dam_dam_dam' => ['sire_dam_dam', false]], [['f', true]], ['++' => 6.6667, '+dil' => 50.0, 'dildil' => 43.3333]],
            ['dilute', 'offspring_0', ['sire' => ['sire', '+dil'], 'dam' => ['dam', 'dildil'], 'sire_sire' => ['sire_sire', null], 'sire_dam' => ['sire_dam', false], 'dam_sire' => ['sire_sire', null], 'dam_dam' => ['dam_dam', '+dil'], 'sire_sire_sire' => ['sire_sire_sire', true], 'sire_sire_dam' => ['sire_sire_dam', false], 'sire_dam_sire' => ['sire_dam_sire', false], 'dam_sire_sire' => ['sire_sire_sire', true], 'dam_sire_dam' => ['sire_sire_dam', false], 'dam_dam_dam' => ['dam_dam_dam', '++']], [['f', null]], ['+dil' => 50.0, 'dildil' => 50.0]],
        ];
        $exact = [];
        foreach ($cases as $n => [$locus, $target, $birds, $kids, $want]) {
            $make = function (string $sex, $seen, string $id = '') use ($loci, $locus) {
                $wild = array_combine($loci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, $sex), $loci));
                return ['sex' => $sex, 'individual' => $id, 'phenotype' => is_bool($seen) ? ['baseColor' => $seen ? $locus . '_green' : 'green'] : [],
                    'genotype' => (is_string($seen) ? [$locus => $seen] : []) + $wild + [AgapornisLoci::RECORD_UNKNOWN_LOCI => is_string($seen) ? [] : [$locus]]];
            };
            $all = ['offspring' => array_map(fn($k) => $make($k[0] === 'm' ? 'male' : 'female', $k[1]), $kids)];
            foreach ($birds as $pos => [$id, $seen]) $all[$pos] = $make(substr($pos, -4) === 'sire' ? 'male' : 'female', $seen, $id);
            foreach ($want as $genotype => $percent) $exact["総当たり $n: $genotype"] = abs($share($all, $target, $locus, (string)$genotype) - $percent) < 0.11;
        }
        // 祖父 G の父の記録が、G の片方の位置の先にだけある: 父が dildil なら G（緑）は +dil。両方の先で食い違うときは、どちらも選ばない
        $of = fn(string $colour) => ['sex' => 'male', 'phenotype' => $colour ? ['baseColor' => $colour] : [], 'genotype' => $colour ? [] : ['dilute' => '++', AgapornisLoci::RECORD_UNKNOWN_LOCI => []]];
        $two = $map('b1', 'b1') + ['dam_sire_sire' => $of('dilute_green'), 'sire_sire_sire' => $of('')];
        // ダークグリーンに見える祖父（ダーク1因子かバイオレット1因子が半々）が共通: 孫が DD になるのは 1/2 × 1/2 × 1/2 × 1/4 = 3.1%（別の2羽なら 1.6%）
        $look = ['sire_sire' => ['phenotype' => ['baseColor' => 'darkgreen']] + $green('male', 'b1'), 'dam_sire' => ['phenotype' => ['baseColor' => 'darkgreen']] + $green('male', 'b1')] + $map('', '');
        // パイド2因子の父から、パイドの出ていない子: 見た目に出ない個体が居れば成り立つ（「出ていない」を外して数え直すとき、前の控えを使わない）
        $hidden = array_column((new FamilyEstimatorV3())->estimate(['sire' => ['sex' => 'male', 'phenotype' => [], 'genotype' => ['pied_dom' => 'PiPi', AgapornisLoci::RECORD_UNKNOWN_LOCI => []]], 'offspring' => [$green('male')]], 'sire')['loci'], null, 'locusKey')['pied_dom'];
        return $bad($exact + [
            '共通の祖父は1羽として数える' => abs($share($map('b1', 'b1'), 'offspring_0', 'dilute', 'dildil') - 100 / 24) < 0.06,
            '番号が違えば別の2羽' => abs($share($map('b1', 'b2'), 'offspring_0', 'dilute', 'dildil') - 100 / 36) < 0.06,
            '番号が無ければ別の2羽' => abs($share($map('', ''), 'offspring_0', 'dilute', 'dildil') - 100 / 36) < 0.06,
            '父が母方の祖父でもある' => abs($share($back, 'offspring_0', 'dilute', 'dildil') - 100 / 12) < 0.06,
            '反対の位置にだけ書いた親も使う' => abs($share($map('b1', 'b1') + ['sire_sire_sire' => $of('dilute_green')], 'offspring_0', 'dilute', 'dildil') - 100 / 16) < 0.06,
            '食い違う記録は、片方を選ばず、合わない個体として言う' => (new FamilyEstimatorV3())->estimate($two, 'sire_sire')['clashing'] === ['dam_sire_sire'],
            '2座位を1組で数えるとき' => abs($share($look, 'offspring_0', 'dark', 'DD') - 100 / 32) < 0.06,
            '「出ていない」を外した数え直し' => !empty($hidden['inconsistent']) && ($hidden['excuse'] ?? null) === 'fam_non_penetrance',
            '片方の位置にだけ書いた親も使う' => abs($share($deep, 'sire_sire', 'dilute', '+dil') - 100) < 1e-9 && abs($share($deep, 'offspring_0', 'dilute', 'dildil') - 100 / 16) < 0.06,
        ]);
    });
    $reg('Test pairings: the recommended number of chicks comes with the chance of seeing the mutation', function () use ($bad) {
        $of = fn(string $sex, array $genotype) => testsByLocus((new FamilyEstimatorV3())->estimate(['sire' => ['sex' => 'male', 'phenotype' => ['baseColor' => 'green'], 'genotype' => $genotype],
            'offspring' => [['sex' => 'female', 'phenotype' => ['baseColor' => 'green'], 'genotype' => []]]], 'sire')['testBreedings']);
        $tb = $of('male', [AgapornisLoci::RECORD_UNKNOWN_LOCI => array_keys(AgapornisLoci::LOCI)]);
        return $bad([
            '伴性: 半分の割合で5羽 = 96.9%' => $tb['ino']['trials'] === [['locus' => 'ino', 'minOffspring' => 5, 'chance' => '96.9']],
            '伴性の相手は発現メスなので、息子にも出る' => $tb['ino']['expectedResultKey'] === 'tb_recessive_result',
            '劣性: 半分の割合で5羽 = 96.9%' => $tb['dilute']['trials'] === [['locus' => 'dilute', 'minOffspring' => 5, 'chance' => '96.9']],
        ]);
    });
    // 計画の確率と、相の推定の確率: 計算した値を、交配計算の札と同じ書き方で返す。試し交配の優性の座位と、ダークグリーンの助言の羽数も、その割合から出た値
    $reg('Display: plan and phase percentages, and the chick counts of dominant advice, follow the calculated probability', function () use ($bad) {
        $green = AgapornisLoci::genotypeData()['byColor']['green'];
        $many = ['parblue' => '+aq', 'dark' => 'Dd', 'dilute' => '+dil', 'orangeface' => '+of', 'fallow_pale' => '+flp', 'fallow_bronze' => '+flb', 'pied_rec' => '+pi'];
        $bird = fn(string $id, string $sex) => ['id' => $id, 'sex' => $sex, 'observed' => ['baseColor' => 'green'], 'genotype' => $many + $green[$sex] + [AgapornisLoci::RECORD_UNKNOWN_LOCI => []]];
        $pair = (new BreedingPlan([$bird('m', 'male'), $bird('f', 'female')], 'dilute_aqua'))->make()['pairs'][0] ?? null;
        $one = fn(string $id, string $sex, array $g) => ['id' => $id, 'sex' => $sex, 'observed' => ['baseColor' => 'green'], 'genotype' => $g + $green[$sex] + [AgapornisLoci::RECORD_UNKNOWN_LOCI => []]];
        $step = array_values(array_filter((new BreedingPlan([$one('m', 'male', ['parblue' => '+aq']), $one('f', 'female', [])], 'aqua'))->make()['pairs'], fn($r) => count($r['carries']) === 1))[0] ?? [];
        $post = (new GeneticsCalculator())->phasePosterior(...kinOf(['sex' => 'male', 'phenotype' => ['baseColor' => 'green'], 'genotype' => ['cinnamon' => '+cin', 'ino' => '+ino'] + $green['male'] + [AgapornisLoci::RECORD_UNKNOWN_LOCI => []]], null, null,
            array_fill(0, 3, ['bird' => ['sex' => 'female', 'phenotype' => ['baseColor' => 'cinnamon_ino_green'], 'genotype' => ['cinnamon' => 'cinW', 'ino' => 'inoW'] + $green['female'] + [AgapornisLoci::RECORD_UNKNOWN_LOCI => []]], 'mate' => null])));
        $rows = $post['Z_linked']['arrangements'] ?? [];
        $advice = fn(string $colour, array $genotype) => array_column((new FamilyEstimatorV3())->estimate(['sire' => ['sex' => 'male', 'phenotype' => ['baseColor' => $colour], 'genotype' => $genotype]], 'sire')['testBreedings'], null, 'recommendationKey');
        $dom = $advice('lutino', [])['tb_dominant'] ?? null; $joint = $advice('darkgreen', [])['tb_dark_or_violet'] ?? null;
        return $bad([
            '計画: 確率と、その表示' => $pair !== null && $pair['probability'] > 0 && $pair['probability'] < 1 && $pair['percent'] === GeneticsCalculator::displayPercent(100 * $pair['probability']),
            '計画の途中の組: 確率と、その表示' => ($step['probability'] ?? null) !== null && $step['percent'] === GeneticsCalculator::displayPercent(100 * $step['probability']),
            '相: 確率と、その表示' => count($rows) === 2 && !array_filter($rows, fn($a) => $a['percent'] !== GeneticsCalculator::displayPercent(100 * $a['probability']))
                && max(array_column($rows, 'probability')) < 1 && in_array('>99.9', array_column($rows, 'percent'), true) && in_array('<0.1', array_column($rows, 'percent'), true),
            '優性の座位: 半分の割合で5羽 = 96.9%' => ($dom['trials'] ?? null) === [['locus' => 'pied_dom', 'minOffspring' => 5, 'chance' => '96.9']],
            // ダークはパーブルーと連鎖する（組換え率 14%）ので、並べ方が悪ければ 1/2 × 14% = 7%。バイオレットは 1/2 × 1/2
            'ダークグリーン: ダークは7%で42羽、バイオレットは4分の1で11羽' => ($joint['trials'] ?? null) === [['locus' => 'dark', 'minOffspring' => 42, 'chance' => '95.3'], ['locus' => 'violet', 'minOffspring' => 11, 'chance' => '95.8']],
        ]);
    });
    // 入力欄の選択肢は、血統書と同じ記号で書く（以前は B⁺/b^aq・Pi⁺/pi と書き、レセッシブの野生型 Pi⁺ がドミナントパイドの記号と紛れた）
    $reg('Notation: the form choices use the symbols of the pedigree certificate', function () use ($bad) {
        $academic = GenotypeEstimator::pedigreeData()['academic']; $off = []; $n = 0;
        foreach (AgapornisLoci::genotypeOptions() as $locus => $sets) foreach ($sets as $rows) foreach ($rows as [$value, $label]) {
            $n++; if (preg_replace('/ \((?:SF|DF)\)$/', '', $label) !== ($academic[$value] ?? null)) $off[] = "$locus $value: $label";
        }
        return $bad(['全部の選択肢: ' . implode(' / ', $off) => !$off && $n > 50]);
    });
    // 性別不明の登録: 染色体の本数が違うので、伴性の座位の相は記録しない。常染色体の相は、性別によらないので記録する
    $reg('Phase: the registration form, the family map, the bird list and the cross read the same open groups from the same record', function () use ($bad) {
        // 4羽とも羽色だけで登録。父（シーグリーンダーク）はダークとパーブルーのヘテロで、父方の祖父母と母から、D と aq が同じ染色体に決まる
        $b = fn(string $id, string $sex, string $colour, array $genotype = [], array $up = []) => ['id' => $id, 'sex' => $sex, 'observed' => ['baseColor' => $colour], 'genotype' => $genotype, 'pedigree' => $up];
        $family = fn(array $genotype) => [$b('gs', 'male', 'aqua_olive'), $b('gd', 'female', 'turquoise'), $b('s', 'male', 'seagreen_dark', $genotype, ['sire' => 'gs', 'dam' => 'gd']), $b('d', 'female', 'turquoise')];
        $all = array_keys(AgapornisLoci::LOCI); $uk = AgapornisLoci::RECORD_UNKNOWN_LOCI; $calc = new GeneticsCalculator();
        $records = ['羽色だけ' => [$uk => $all], 'ダークだけ書いた' => ['dark' => 'Dd', $uk => array_values(array_diff($all, ['dark']))], '両方書いた' => ['dark' => 'Dd', 'parblue' => 'tqaq', $uk => array_values(array_diff($all, ['dark', 'parblue']))]];
        $out = [];
        foreach ($records as $name => $g) {
            $kin = new KinPhases($family($g)); $told = $kin->genotype('s');
            $form = (new BirdForm(['sex' => 'male', 'known' => array_diff_key($g, [$uk => 1]), 'unknown' => $g[$uk], 'colour' => 'seagreen_dark']))->answer([], [], ['family' => $kin->family('s')]);
            $cross = $calc->calculateOffspring(['f_mode' => 'fromdb', 'f_db_genotype' => json_encode($told), 'f_db_baseColor' => 'seagreen_dark', 'm_mode' => 'phenotype', 'm_baseColor' => 'turquoise']);
            $shares = []; foreach ($cross['phenotype'] ?? [] as $p) $shares[$p['colorKey']] = ($shares[$p['colorKey']] ?? 0) + $p['probability'];
            $shares = array_map(fn($p) => round(100 * $p), $shares); sort($shares);
            $out[$name] = [$calc->readOwn($family($g)[2] + ['phenotype' => ['baseColor' => 'seagreen_dark']])['open'], $form['phases']['autosomal_1']['estimate']['options'][0] ?? null, $form['phases']['autosomal_1']['estimate']['fixed'] ?? null, $shares,
                $told[AgapornisLoci::LINKAGE_GROUPS['autosomal_1']['flag']] ?? null];
        }
        $picked = (new BirdForm(['sex' => 'male', 'known' => [], 'unknown' => $all, 'colour' => 'seagreen_dark']))->answer(['autosomal_1' => 'D·aq / tq'], [], [])['genotype'];
        return $bad(array_map(fn($x) => $x === [['autosomal_1'], ['D·aq / tq', '100.0'], true, [7.0, 7.0, 43.0, 43.0], true], $out) + [
            '羽色だけの記録でも、並べ方の決まっていない組を数える（D·aq と D·tq は cis / trans では決まらないので、計算の画面では選べない）' => array_map(fn($g) => (new KinPhases([$b('s', 'male', 'seagreen_dark', $g)]))->open('s'), $records) === array_map(fn($g) => ['autosomal_1' => true], $records),
            '羽色から決まる2座位の並べ方を選んだら、その2座位は決まった値になる' => array_values(array_diff($all, $picked[$uk])) === ['parblue', 'dark'] || array_values(array_diff($all, $picked[$uk])) === ['dark', 'parblue'],
            // cis / trans は、ヘテロがちょうど2座位で、どちらも野生型アレルを持つときだけ選べる。ほかの組では、選んでも計算が使わない
            '計算の画面の相の欄は、選んだ相を計算が使う父にだけ出る' => (function () use ($calc) {
                $loci = array_keys(AgapornisLoci::LOCI); $wild = array_combine($loci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, 'male'), $loci)); $phase = PageData::fatherPhase(); $out = [];
                foreach ([['cinnamon' => '+cin', 'opaline' => '+op'], ['cinnamon' => '+cin', 'ino' => '+ino', 'opaline' => '+op'], ['ino' => 'pldino', 'opaline' => '+op'], ['opaline' => '+op'], []] as $g) {
                    $shown = in_array($phase['group'], (new BirdRecord(['sex' => 'male', 'genotype' => $g + $wild]))->view()['phaseOpen'], true); $in = []; foreach ($g as $l => $v) $in["f_$l"] = $v;
                    [$cis, $trans] = array_map(fn($p) => json_encode(array_map(fn($r) => [$r['colorKey'], $r['sex'], $r['probability']], $calc->calculateOffspring($in + [$phase['field'] => $p])['phenotype'])), AgapornisLoci::PHASES); $out[] = [$shown, $cis !== $trans];
                }
                // 登録した父も同じ: 3座位がヘテロなら、cis / trans では並べ方が決まらない
                $kin = fn(array $g) => (new KinPhases([['id' => 's', 'sex' => 'male', 'observed' => ['baseColor' => 'green'], 'genotype' => $g + $wild]]))->open('s')[$phase['group']] ?? null;
                return $out === [[true, true], [false, false], [false, false], [false, false], [false, false]] && $kin(['cinnamon' => '+cin', 'opaline' => '+op']) === false && $kin(['cinnamon' => '+cin', 'ino' => '+ino', 'opaline' => '+op']) === true;
            })(),
            '選んだ並べ方は、読み直しても同じ' => GeneticsCalculator::storedPhase('autosomal_1', $picked) === 'D·aq / tq' && (new BirdRecord(['sex' => 'male', 'genotype' => $picked, 'observed' => ['baseColor' => 'seagreen_dark']]))->view()['phaseOpen'] === [],
        ]);
    });
    $reg('A look without a colour name: a bird whose unknown loci were confirmed as not showing is read the same way everywhere', function () use ($bad) {
        // 羽色の一覧に無い組み合わせ。INO とペールファローを「不明」にし、「見た目に出ていない」と確かめて登録
        $loci = array_keys(AgapornisLoci::LOCI); $uk = AgapornisLoci::RECORD_UNKNOWN_LOCI; $open = ['fallow_pale', 'ino'];
        $wild = fn(string $sex) => array_combine($loci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, $sex), $loci));
        $known = array_diff_key(['parblue' => 'aqaq', 'edged' => 'EdEd', 'dilute' => 'dildil', 'opaline' => 'opop', 'cinnamon' => 'cincin'] + $wild('male'), array_flip($open));
        $said = (new BirdForm(['sex' => 'male', 'known' => $known, 'unknown' => $open, 'unseen' => true]))->answer([], [], []);
        $unseen = AgapornisLoci::RECORD_UNSEEN_LOCI; $asked = $said['genotype']; $unasked = array_diff_key($asked, [$unseen => 1]);   // 確かめた記録と、確かめていない記録
        $bird = fn(array $g, string $colour = '') => ['id' => 'x', 'sex' => 'male', 'genotype' => $g, 'observed' => ['baseColor' => $colour], 'phenotype' => ['baseColor' => $colour]];
        $rec = fn(string $sex, array $g, string $colour) => ['sex' => $sex, 'phenotype' => ['baseColor' => $colour], 'observed' => ['baseColor' => $colour], 'genotype' => $g + $wild($sex) + [$uk => []]];
        $sire = $rec('male', ['ino' => '+ino'], 'green') + ['id' => 's']; $dam = $rec('female', ['ino' => 'inoW'], 'lutino') + ['id' => 'd'];
        // 家系推定: 父 +ino・母 inoW の息子は、ルチノー（inoino）か +ino。見た目に出ていなければ +ino だけ
        $guess = function (array $g) use ($bird, $sire, $dam) {
            $row = array_values(array_filter((new FamilyEstimatorV3())->estimate(['sire' => $sire, 'dam' => $dam, 'offspring' => [$bird($g)]], 'offspring_0')['loci'], fn($l) => $l['locusKey'] === 'ino'))[0];
            $out = array_column($row['candidates'], 'exactPercent', 'genotype'); ksort($out); return array_map(fn($p) => round($p, 1), $out);
        };
        // 健康: 両親ともルチノーなら、息子は必ず INO。羽色の記録が無い息子でも同じ
        $traits = function (string $colour, bool $lutinoSire) use ($bird, $sire, $dam, $rec, $unasked) {
            $s = $lutinoSire ? $rec('male', ['ino' => 'inoino'], 'lutino') + ['id' => 's'] : $sire; $son = ['genotype' => [], 'pedigree' => ['sire' => 's', 'dam' => 'd']] + $bird($unasked, $colour);
            return (new PairEvaluator([$s, $dam, $son]))->traits($son)['lineages']['ino'];
        };
        $can = fn(array $g) => array_map(fn($l) => (new GeneticsCalculator())->readRecord($bird($g), 'male')['can'][$l], array_combine($open, $open));
        return $bad([
            '名前の無い見た目は、羽色も出どころも書かない（確かめたことは、座位の一覧に書く）' => $said['observed'] === ['baseColor' => ''] && ($asked[$unseen] ?? null) !== null,
            '聞いたときの名前が、登録したあとの名前になる' => ($shown = (new BirdRecord(['sex' => 'male', 'genotype' => $asked]))->view()['name']) !== null && $shown === ((new BirdForm(['sex' => 'male', 'known' => $known, 'unknown' => $open]))->answer([], [], [])['name'] ?? null)
                && (new BirdRecord(['sex' => 'male', 'genotype' => $unasked]))->view()['name'] === null,
            '確かめた座位を、遺伝子型の記録に残す' => ($asked[$unseen] ?? null) === $open,
            '家系推定' => $guess($asked) === ['+ino' => 100.0] && $guess($unasked) === ['+ino' => 50.0, 'inoino' => 50.0],
            '相の推定の読み' => array_keys($can($asked)['ino']) !== [] && !isset($can($asked)['ino']['ino|ino']) && $can($unasked)['ino'] === null,
            '健康' => $traits('', true) === true && $traits('lutino', true) === true && $traits('', false) === true,   // 母がルチノーなら、息子は必ず1本持つ
        ]);
    });

    $reg('REC-01: The source of a colour, the loci confirmed as not showing, and whether a record says anything are each read by one rule', function () use ($bad) {
        $U = AgapornisLoci::RECORD_UNKNOWN_LOCI; $loci = array_keys(AgapornisLoci::LOCI); $seen = AgapornisLoci::LOOK_BY['seen']; $derived = AgapornisLoci::LOOK_BY['genotype'];
        $wild = fn(string $sex) => array_combine($loci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, $sex), $loci));
        $read = fn(array $b) => json_decode(json_encode($b), true);
        $edit = fn(array $bird, array $change, array $more = []) => $read(BirdForm::edited(['bird' => $bird, 'sex' => $bird['sex'], 'changed' => array_keys($change), 'values' => $change] + $more));
        $import = fn(array $bird) => $read(BirdRecord::answer(['do' => 'import', 'bird' => $bird]))['record'];
        // 羽色の一覧に無い組み合わせを、全座位を入れて登録した個体: 1座位を「不明」に直した・読めなかったら、その座位が見た目に出ていないとは言わない
        $odd = ['parblue' => 'aqaq', 'edged' => 'EdEd', 'dilute' => 'dildil', 'opaline' => 'opop', 'cinnamon' => 'cincin'] + $wild('male');
        $whole = ['sex' => 'male', 'genotype' => $odd + [$U => []], 'observed' => ['baseColor' => '', 'source' => $derived]]; $claimed = [];
        foreach ($loci as $l) foreach ([$edit($whole, [$l => '']), $import(['genotype' => [$l => 'zzz'] + $whole['genotype']] + $whole)] as $r)
            if (GeneticsCalculator::unknownLoci($r['genotype']) !== [$l] || isset(GeneticsCalculator::lookOf($r['genotype'], $r['observed'])['loci'])) $claimed[] = $l;
        // 読めない羽色を取り込んだ個体の配合は、羽色が無いと断る
        $lost = $import(['sex' => 'male', 'genotype' => $wild('male') + [$U => $loci], 'observed' => ['baseColor' => 'zzz', 'source' => $derived]]);
        $cross = (new GeneticsCalculator())->calculateOffspring(['f_mode' => 'fromdb', 'f_db_genotype' => json_encode($lost['genotype']), 'f_db_baseColor' => $lost['observed']['baseColor'], 'm_mode' => 'genotype']);
        // 家系図の入力: 導いた羽色は、遺伝子型を直したら導き直す。選んだ羽色と合わなければ断る。空にした羽色は、何も言わない
        $green = ['sex' => 'female', 'genotype' => $wild('female') + [$U => []], 'observed' => ['baseColor' => 'green', 'source' => $derived]]; $chosen = ['observed' => ['baseColor' => 'green', 'source' => $seen]] + $green;
        $again = $edit($green, ['parblue' => 'aqaq']); $clash = $edit($chosen, ['parblue' => 'aqaq']); $blank = $edit($green, array_fill_keys($loci, ''), ['colour' => '']); $other = $edit($green, ['ino' => 'inoW'], ['colour' => 'lutino']);
        // 何も言っていない記録の3つの形は、どこに置いても同じ答え（同じ祖父が父方と母方に居て、父方の側だけ空）
        $rec = fn(string $sex, string $colour, array $g = []) => ['sex' => $sex, 'phenotype' => ['baseColor' => $colour], 'genotype' => $g];
        $answers = array_map(function ($empty) use ($rec) {
            $r = (new FamilyEstimatorV3())->estimate(['sire' => $rec('male', 'green'), 'dam' => $rec('female', 'green'), 'sire_sire' => ['individual' => 'g'] + $rec('male', '', $empty), 'dam_sire' => ['individual' => 'g'] + $rec('male', 'aqua'), 'offspring' => [$rec('male', 'green')]], 'sire');
            return [$r['loci'], $r['linkage'] ?? null];
        }, [[], [$U => $loci], [$U => $loci] + $wild('male')]);
        // 並べ方が決めた座位は、座位の欄にも書く（保存し直しても同じ記録）
        $put = GeneticsCalculator::putPhase([$U => ['dark']] + $wild('male'), 'autosomal_1', [['parblue' => 'tq', 'dark' => 'D'], ['parblue' => 'aq', 'dark' => 'd']]);
        return $bad([
            '「不明」に直した・読めなかった座位を、見た目に出ていないと言わない' => $claimed === [],
            '読めない羽色は、出どころも残さない' => $lost['observed'] === ['baseColor' => ''] && !empty($cross['errors']),
            '羽色を直していなければ、羽色の記録の形も変えない（空の濃さが付いて来ても）' => $edit(['observed' => ['darkness' => ''] + $chosen['observed']] + $chosen, [])['observed'] === $chosen['observed'],
            '導いた羽色は導き直す' => $again['error'] === null && $again['observed'] === ['baseColor' => 'aqua', 'source' => $derived],
            '選んだ羽色と合わなければ断る' => $clash['error'] === 'reg_color_conflict',
            '空にした羽色は何も言わない' => $blank['observed'] === ['baseColor' => ''] && !isset(GeneticsCalculator::lookOf($blank['genotype'], $blank['observed'])['loci']),
            '選び直した羽色は、利用者が言った羽色' => $other['error'] === null && $other['observed'] === ['baseColor' => 'lutino', 'source' => $seen],
            '何も言っていない記録の形で、答えが変わらない' => $answers[0] === $answers[1] && $answers[0] === $answers[2],
            '並べ方が決めた座位の欄' => ($put['dark'] ?? null) === 'Dd' && $put[$U] === [],
        ]);
    });
    $reg('Registration: a bird of unknown sex gets no Z haplotypes, and keeps the autosomal phase', function () use ($bad) {
        $none = ['sire' => null, 'dam' => null, 'children' => []];
        $form = fn(string $sex, array $known) => (new BirdForm(['sex' => $sex, 'known' => $known, 'unknown' => array_values(array_diff(array_keys(AgapornisLoci::LOCI), array_keys($known))), 'colour' => 'green']))->answer([], [], $none);
        $z = ['cinnamon' => '+cin', 'ino' => '+ino', 'opaline' => '++']; $open = $form('unknown', ['dark' => 'dd', 'parblue' => '++']); $auto = ['dark' => 'dd', 'parblue' => '++'];
        $u = $form('unknown', $z + $auto); $m = $form('male', $z + $auto); $pick = fn(string $sex) => (new BirdForm(['sex' => $sex, 'known' => ['dark' => 'Dd', 'parblue' => '+aq'], 'unknown' => [], 'colour' => '']))->answer(['autosomal_1' => 'D·aq / +'], [], $none);
        return $bad([
            '性別不明: Z の染色体を書かず、相も聞かない' => empty($open['genotype']['Z_linked']) && !isset($open['phases']['Z_linked']) && !isset($open['error']),
            '性別の欄が「不明」でも、Z が2本ある値ならオス: 相を聞く' => $u['phases'] === $m['phases'] && $u['genotype'] === $m['genotype'],
            'オス: Z の相を聞く' => isset($m['phases']['Z_linked']) && !empty($m['genotype']),
            '性別不明でも、常染色体の相は選べる' => isset($pick('unknown')['genotype']['autosomal_1']) && $pick('unknown')['genotype']['phase_known_autosomal_1'] === true,
        ]);
    });
    $reg('Health: rules that would apply if an unknown locus carried the mutation', function () use ($bad) {
        $loci = array_keys(AgapornisLoci::LOCI);
        $if = function (string $a, string $b, int $gen, ?array $unknown = null) use ($loci) {
            $bird = fn(string $id, string $sex, string $colour) => ['id' => $id, 'sex' => $sex, 'inbreedingGen' => $gen, 'observed' => ['baseColor' => $colour], 'genotype' => [AgapornisLoci::RECORD_UNKNOWN_LOCI => $unknown ?? $loci]
                + ($unknown === [] ? AgapornisLoci::genotypeData()['byColor'][$colour][$sex] + array_combine($loci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, $sex), $loci)) : []), 'pedigree' => []];
            $s = $bird('b1', 'male', $a); $d = $bird('b2', 'female', $b);
            return array_map(fn($x) => $x['rule'] . ($x['lineage'] ?? ''), (new PairEvaluator([$s, $d]))->evaluate($s, $d, true)['ifUnknown']);
        };
        // 「不明」しだいで当てはまる注意があるのに血縁は確かめてある組: 重さを問わず、「リスクは低い」と言わない印（unsure）が付く
        $kin = function (?array $unknown) use ($loci) {
            $wild = fn(string $sex) => array_combine($loci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, $sex), $loci));
            $b = fn(string $id, string $sex, array $p) => ['id' => $id, 'sex' => $sex, 'inbreedingGen' => 0, 'observed' => ['baseColor' => 'lutino'], 'genotype' => [AgapornisLoci::RECORD_UNKNOWN_LOCI => $unknown] + ['ino' => $sex === 'male' ? 'inoino' : 'inoW'] + $wild($sex), 'pedigree' => $p];
            $s = $b('b1', 'male', ['sire' => 'p1', 'dam' => 'p2']); $d = $b('b2', 'female', ['sire' => 'p3', 'dam' => 'p4']);
            return (new PairEvaluator([$s, $d]))->evaluate($s, $d, true);
        };
        $open = $kin(['dark']); $sure = $kin([]);
        return $bad([
            '「不明」しだいの注意がある組は、確かめきれていないと言う ' . json_encode([$open['unsure'], $open['health']['riskLevel'], $sure['unsure']]) => $open['ifUnknown'] && $open['health']['riskLevel'] === 'safe' && $open['unsure'] === ['rule' => 'unknown_loci', 'severity' => 'moderate'] && $sure['unsure'] === null,
            // 全座位が「不明」の2羽は、隠れた変異（劣性のスプリット）を3つ以上持ちうる: many_splits は、どの組にも付く（以前は、数えずに言わなかった）
            '見た目で決まる座位（ダーク・INO の系統）には出さない。隠れた変異の数は言う' => $if('green', 'green', 0) === ['many_splits'],
            'ルチノーどうしは、隠れたダーク2因子があれば当てはまる' => $if('lutino', 'lutino', 0) === ['double_factor', 'many_splits'],
            'メスの ino は見た目で決まる' => $if('lutino', 'green', 2) === ['lineage_exceededfallow', 'many_splits'],
            '系統の続けがけ' => $if('green', 'green', 2) === ['lineage_exceededfallow', 'many_splits'],
            '見分けにくい組み合わせ（ドミナントパイドとパリッド）は、羽色の名前だけでパリッドと決めない: INO の続けがけも注意する' => in_array('lineage_exceededino', $if('green', 'pied_dom_pallid_green', 2), true),
            '不明の座位が無ければ出さない' => $if('lutino', 'lutino', 2, []) === [],
        ]);
    });
    $reg('Breeding plan: how many pairs qualify, and which pairs have no recorded parents', function () use ($bad) {
        $loci = array_keys(AgapornisLoci::LOCI);
        $bird = fn(string $id, string $sex, array $pedigree = [], string $colour = 'aqua') => ['id' => $id, 'sex' => $sex, 'observed' => ['baseColor' => $colour], 'genotype' => [AgapornisLoci::RECORD_UNKNOWN_LOCI => $loci], 'pedigree' => $pedigree];
        $plan = fn(array $birds) => (new BreedingPlan($birds, 'aqua'))->make();
        $many = $plan([$bird('m1', 'male'), $bird('m2', 'male'), $bird('m3', 'male'), $bird('f1', 'female'), $bird('f2', 'female'), $bird('f3', 'female')]);
        $known = $plan([$bird('m1', 'male', ['sire' => 'a', 'dam' => 'b']), $bird('f1', 'female', ['sire' => 'c', 'dam' => 'd']), $bird('f2', 'female')]);
        $split = array_map(fn($b) => ['genotype' => ['parblue' => '+aq', AgapornisLoci::RECORD_UNKNOWN_LOCI => array_values(array_diff($loci, ['parblue']))], 'observed' => ['baseColor' => 'green']] + $b, [$bird('m1', 'male'), $bird('f1', 'female'), $bird('f2', 'female')]);
        return $bad([
            '候補の総数と、出す組の数' => $many['candidates'] === 9 && count($many['pairs']) === 5,
            '同じ計画に2度聞いて、答えが同じ' => (function () use ($bird) { $p = new BreedingPlan([$bird('m1', 'male'), $bird('f1', 'female')], 'aqua'); return $p->make() == $p->make(); })(),
            '少なければ全部出す' => $known['candidates'] === count($known['pairs']) && $plan($split)['candidates'] === 2,
            '血縁を確かめていない組の印' => array_column($known['pairs'], 'kinUnsure', 'female') == ['f1' => null, 'f2' => 'no_record'],
        ]);
    });
    $reg('Breeding plan: the best pair is one without a health note, a missing parent record, a guess or a low share', function () use ($bad) {
        $kin = fn(string $x) => ['sire' => $x . '1', 'dam' => $x . '2'];
        $bird = fn(string $sex, array $g = [], array $more = []) => $more + ['id' => $sex, 'sex' => $sex, 'observed' => ['baseColor' => 'aqua'], 'pedigree' => $kin($sex),
            'genotype' => $g + ['parblue' => 'aqaq', AgapornisLoci::RECORD_UNKNOWN_LOCI => []] + array_combine($l = array_keys(AgapornisLoci::LOCI), array_map(fn($x) => AgapornisLoci::wildGenotype($x, $sex), $l))];
        $best = fn(array $m, array $f) => (new BreedingPlan([$m, $f], 'aqua'))->make()['pairs'][0]['optimal'] ?? null;
        $m = $bird('male'); $f = $bird('female'); $half = ['observed' => ['baseColor' => 'green']]; $unknown = fn(string $l) => [$l => '', AgapornisLoci::RECORD_UNKNOWN_LOCI => [$l]];
        return $bad([
            'どちらも確かめたアクア' => $best($m, $f) === true,
            'ちょうど半分出る組も' => $best($m, $bird('female', ['parblue' => '+aq'], $half)) === true,
            '4分の1しか出ない' => $best($bird('male', ['parblue' => '+aq'], $half), $bird('female', ['parblue' => '+aq'], $half)) === false,
            '親の記録が無い' => $best($m, $bird('female', [], ['pedigree' => []])) === false && $best($bird('male', [], ['pedigree' => ['sire' => 'x', 'dam' => null]]), $f) === false,
            '近い血縁' => $best($m, $bird('female', [], ['pedigree' => ['sire' => 'male1', 'dam' => 'z']])) !== true,
            '続けがけの注意' => $best($bird('male', ['fallow_pale' => '+flp'], ['inbreedingGen' => 2]), $bird('female', ['fallow_pale' => '+flp'], ['inbreedingGen' => 2])) !== true,
            '「不明」の座位しだいの注意' => $best($bird('male', $unknown('fallow_pale'), ['inbreedingGen' => 2]), $bird('female', $unknown('fallow_pale'), ['inbreedingGen' => 2])) === false,
            '羽色から決まる座位は、仮定ではない' => $best($bird('male', $unknown('parblue')), $f) === true,
            '「不明」の一覧の無い記録の野生型（確かめたか分からない）' => $best(['genotype' => array_diff_key($m['genotype'], [AgapornisLoci::RECORD_UNKNOWN_LOCI => 1])] + $m, $f) === false,
        ]);
    });
    $reg('Imported files: values impossible for the sex, empty values, and internal options from outside', function () use ($bad) {
        $loci = array_keys(AgapornisLoci::LOCI);
        $in = function (string $sex, array $genotype) use ($loci) {
            $r = new BirdRecord(['sex' => $sex, 'genotype' => $genotype + [AgapornisLoci::RECORD_UNKNOWN_LOCI => []], 'observed' => ['baseColor' => 'green']]);
            $written = inner($r, 'import')();
            return [$written, innerValue($r, 'genotype')[AgapornisLoci::RECORD_UNKNOWN_LOCI]];   // 書かれていない座位も、一覧に載る
        };
        $but = fn(string $l) => array_values(array_diff($loci, [$l])); $wild = array_combine($loci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, 'male'), $loci));
        return $bad([
            'メスに +ino は無い' => $in('female', ['ino' => '+ino'])[0] === ['ino: +ino'],
            'メスに pldino は無い' => $in('female', ['ino' => 'pldino'])[0] === ['ino: pldino'],
            'オスに inoW は無い' => $in('male', ['ino' => 'inoW'])[0] === ['ino: inoW'],
            'メスの inoino は inoW と読む' => $in('female', ['ino' => 'inoino'])[0] === [] && $in('female', ['ino' => 'inoW'])[0] === [],
            'オスの +ino・性別不明の inoW は読む' => $in('male', ['ino' => '+ino'])[0] === [] && $in('unknown', ['ino' => 'inoW'])[0] === [],
            // メスの Z は1本: 組のほかの座位が書かれていなくても、欄と合っている ino は決まっている（「不明」にしない）。オスは、もう1本が書かれていないので決まらない
            'メスの書きかけの組でも、合っている座位は残す' => $in('female', ['ino' => 'inoW', 'Z_linked' => ['Z1' => ['ino' => 'ino'], 'Z2' => null]]) === [[], $but('ino')],
            'オスの書きかけの組で、食い違う座位は不明' => $in('male', ['ino' => '++', 'Z_linked' => ['Z1' => ['ino' => 'ino'], 'Z2' => null]])[1] === $loci,
            '一覧に文字列でないものが混じる' => $in('male', [AgapornisLoci::RECORD_UNKNOWN_LOCI => ['dark', ['x'], null, 3]] + $wild)[1] === ['dark'],
            '空の欄は不明' => $in('male', ['dilute' => ''] + $wild)[1] === ['dilute'] && $in('male', ['dilute' => ''])[0] === [],
            '計算の中だけの切り替え（親の欄 f_・m_ でない、$input を直に読む鍵の全部）は、外から受け取らない' => preg_match_all('/\$input\[\'((?![fm]_)\w+)\'\]/', (string)file_get_contents(__DIR__ . '/genetics.php'), $keys) >= 3
                && array_keys(inner('GeneticsCalculator', 'fromRequest')(array_fill_keys($keys[1], '1') + ['f_mode' => 'genotype', 'm_mode' => 'genotype'])) === ['f_mode', 'm_mode'],
        ]);
    });
    // 10種の観点の点検（2026年12月）で見つけた誤り。期待値は手で出した値
    $reg('One crossing table, one line of parents, one list of kin at the limit, and one size limit are used everywhere', function () use ($bad) {
        // 家系推定の1座位の遺伝は、交配の表と同じ（0% の子は並べない）
        $pass = inner(new FamilyEstimatorV3(), 'transmission'); $differ = []; $n = 0;
        foreach (GeneticsCalculator::crossTable() as $locus => $sires) foreach ($sires as $m => $dams) foreach ($dams as $f => $young) foreach ($young as $sex => $row) { $n++; if ($pass($locus, $m, $f, $sex) !== array_filter($row)) $differ[] = "$locus $m $f $sex"; }
        // 父母が登録に無い個体でも、近交係数と相の推定は、同じ親をたどる
        $b = fn(string $id, string $sex, array $kin = []) => ['id' => $id, 'sex' => $sex, 'observed' => ['baseColor' => 'green'], 'genotype' => [], 'pedigree' => $kin];
        $flock = [$b('S', 'male', ['sire' => 'F', 'dam' => 'M']), $b('K', 'male', ['sire' => 'S'])];
        $kin = new KinPhases($flock); $up = array_map(fn($side) => inner($kin, 'parent')('#S', $side), AgapornisLoci::PARENTS); $line = new FamilyLines($flock);
        $most = AgapornisLoci::MAX_OFFSPRING; $seen = ['observed' => ['baseColor' => 'green'], 'genotype' => []]; $trio = ['sire' => ['sex' => 'male'] + $seen, 'dam' => ['sex' => 'female'] + $seen, 'child' => ['sex' => 'male'] + $seen]; $places = $most + count(AgapornisLoci::ancestorPlaces());
        $said = function (array $in): string { try { Api::answer($in); return 'answered'; } catch (InvalidArgumentException $e) { return $e->getMessage(); } };
        $limit = AgapornisLoci::HEALTH_RULES['inbreeding'][AgapornisLoci::HEALTH_RULES['planLimit']] ?? null;
        return $bad([
            "交配の表と違う遺伝（{$n} 通りのうち）: " . implode('、', array_slice($differ, 0, 5)) => $n > 200 && $differ === [],
            '血縁と相の推定が、同じ父母をたどる: ' . json_encode($up) => $line->of(['id' => 'S']) == ['sire' => 'F', 'dam' => 'M'] && $up === ['#F', '#M'],
            '計画で認めない血縁の例: ' . json_encode(PairEvaluator::kinBarred()) => PairEvaluator::kinBarred() === ['parent_child' => 0.25, 'full_siblings' => 0.25, 'half_siblings' => 0.125, 'grandparent' => 0.125, 'uncle' => 0.125] && $limit === 0.125,
            'どの段にも例がある: ' . json_encode(PairEvaluator::kinLevels()) => PairEvaluator::kinLevels() == ['critical' => ['parent_child', 'full_siblings'], 'high' => ['half_siblings', 'grandparent', 'uncle'], 'moderate' => ['cousins']],
            '並びの件数の上限' => $said(['action' => 'checkConsistency', 'trios' => array_fill(0, $places, $trio)]) === 'answered' && $said(['action' => 'checkConsistency', 'trios' => array_fill(0, $places + 1, $trio)]) !== 'answered',
        ]);
    });
    $reg('The names, the darkness words and the confidence steps have one reading each', function () use ($bad) {
        // 羽色のキー・日本語名・英語名は、区切りと大文字の違いを読み替えて同じ色になる
        $lost = [];
        foreach (AgapornisLoci::colours() as $key => $def) foreach ([$key, $def['ja'], $def['en'], strtoupper($def['en']), str_replace(' ', '-', $def['en']), str_replace(' ', '_', $def['en'])] as $name) if (AgapornisLoci::colorKeyFromName((string)$name) !== (string)$key) $lost[] = $name;
        // 旧綴り・書く順の違いは、1つの正規の表記になる
        $odd = [];
        foreach (AgapornisLoci::genotypeData()['loci'] as $locus => $def) foreach ($def['genotypes'] as $g => $row) { $c = AgapornisLoci::canonicalGenotype($locus, (string)$g); if (AgapornisLoci::canonicalGenotype($locus, $c) !== $c || AgapornisLoci::genotypeFrom($locus, $row['alleles']) !== $c) $odd[] = "$locus $g"; }
        $said = [];
        foreach (['green' => 'none', 'darkgreen' => 'sf', 'olive' => 'df'] as $colour => $own) foreach (AgapornisLoci::genotypeData()['darknessByDark'] as $word) if (inner('AgapornisLoci', 'darknessFits')(['baseColor' => $colour, 'darkness' => $word]) !== ($word === $own || ($colour === 'darkgreen' && $word === 'none'))) $said[] = "$colour $word";
        $text = array_filter([...array_map(fn($k) => 'cert_' . $k, array_keys(AgapornisLoci::CONFIDENCE)), ...array_map(fn($k) => 'status_' . $k, ['active', ...AgapornisLoci::AWAY_STATUSES]), ...array_map(fn($k) => 'risk_' . $k, AgapornisLoci::SEVERITIES),
            ...array_map(fn($k) => 'kin_' . $k, array_merge(...array_values(PairEvaluator::kinLevels()))), ...PageData::GENERATION_NAMES, ...array_map(fn($k) => 'pf_avail_badge_' . $k, array_keys(AgapornisLoci::AVAILABILITY_TOLD))], fn($key) => !inAllLanguages($key));
        // 1つの座位に変異アレルが2つ以上あるなら、名前もそれぞれ違う
        $same = array_filter(array_keys(AgapornisLoci::LOCI), function ($l) { $names = array_map(fn($a) => json_encode(AgapornisLoci::alleleName($l, $a)), array_values(array_diff(array_keys(AgapornisLoci::LOCI[$l]['alleles']), [AgapornisLoci::wildAllele($l)]))); return count(array_unique($names)) !== count($names); });
        return $bad([
            '読めない名前: ' . implode('、', array_slice($lost, 0, 6)) => $lost === [],
            '正規の表記が2つある: ' . implode('、', array_slice($odd, 0, 6)) => $odd === [],
            '濃さと羽色: ' . implode('、', $said) => $said === [],
            '呼び名の無い段階・状態・血縁・世代: ' . implode('、', $text) => $text === [],
            '同じ名前のアレルがある座位: ' . implode('、', $same) => $same === [],
        ]);
    });
    $reg('Linkage phase: chicks of one mate share that mate\'s arrangement (worked out by hand)', function () use ($bad) {
        $h = ['dark' => 'Dd', 'parblue' => '+aq']; $b = fn(string $s, array $g) => ['sex' => $s, 'phenotype' => [], 'genotype' => $g + ['unknown_loci' => []] + array_combine(array_keys(AgapornisLoci::LOCI), array_map(fn($l) => AgapornisLoci::wildGenotype($l, $s), array_keys(AgapornisLoci::LOCI)))];
        $cis = fn(array $kids): float => array_column((new GeneticsCalculator())->phasePosterior(...kinOf($b('male', $h), null, null, $kids))['autosomal_1']['arrangements'], 'probability', 'label')['D·aq / +'];
        // 本人も相手も Dd +aq で相が不明。子は DD aqaq が1羽と Dd +aq が n 羽。連鎖したままの配偶子は c = 0.86、組換え型は t = 0.14。
        // DD aqaq ができる確率は（本人の D·aq）×（相手の D·aq）、Dd +aq ができる確率は、2羽の並べ方が同じなら same、違えば diff。
        // 本人 cis : trans = c(c·same^n + t·diff^n) : t(c·diff^n + t·same^n)
        [$c, $t] = [0.86, 0.14]; $same = ($c * $c + $t * $t) / 2; $diff = $c * $t;
        $want = fn(int $n) => ($x = $c * ($c * $same ** $n + $t * $diff ** $n)) / ($x + $t * ($c * $diff ** $n + $t * $same ** $n));
        $kids = fn(int $n, bool $key) => array_map(fn($g) => ['bird' => $b('male', $g), 'mate' => $b('female', $h)] + ($key ? ['mateKey' => '1'] : []), [['dark' => 'DD', 'parblue' => 'aqaq'], ...array_fill(0, $n, $h)]);
        $pair = fn(string $second) => [$kids(1, true)[0], ['mateKey' => $second] + $kids(1, true)[1]];
        // 相手の記録にある「推定した並べ方の確率」は使わない（この個体の記録から推定した値かもしれず、同じ証拠を二重に数える）
        $hap = fn(string $dark, string $par) => ['dark' => $dark, 'parblue' => $par];
        $mate = $b('female', $h + [AgapornisLoci::RECORD_PHASE_WEIGHTS => ['autosomal_1' => [[$hap('D', 'aq'), $hap('d', '+'), 0.99], [$hap('D', '+'), $hap('d', 'aq'), 0.01]]]]);
        // 家系図の推定: 子はみな、同じ父母の子
        $tree = (new FamilyEstimatorV3())->estimate(['sire' => $b('male', $h), 'dam' => $b('female', $h), 'offspring' => array_column($kids(3, true), 'bird')], 'sire');
        // 登録画面の問い（form）: 近い親子の記録を送ると、同じ割合になる
        $kin = fn(string $id, string $s, array $g, array $parents = []) => ['id' => $id, 'pedigree' => $parents] + array_diff_key($b($s, $g), ['phenotype' => 1]);
        $young = ['sire' => 'me', 'dam' => 'mate']; $me = $kin('me', 'male', $h);
        $form = Api::answer(['action' => 'form', 'items' => [['sex' => 'male', 'known' => array_diff_key($me['genotype'], ['unknown_loci' => 1]), 'id' => 'me',
            'birds' => [$me, $kin('mate', 'female', $h), $kin('k1', 'male', ['dark' => 'DD', 'parblue' => 'aqaq'], $young), $kin('k2', 'male', $h, $young)]]]]);
        return $bad([
            '子2羽は 93.1%' => abs($cis($kids(1, true)) - $want(1)) < 1e-9 && round(100 * $want(1), 1) === 93.1,
            '子4羽は 96.9%' => abs($cis($kids(3, true)) - $want(3)) < 1e-9 && round(100 * $want(3), 1) === 96.9,
            '相手の記録の、推定した並べ方の確率は使わない' => abs($cis(array_map(fn($k) => ['mate' => $mate] + $k, $kids(1, true))) - $want(1)) < 1e-9,
            '家系図の推定も同じ' => ($tree['linkage']['autosomal_1']['arrangements'][0]['percent'] ?? null) === '96.9',
            // 相手が別なら、Dd +aq の子は相手の並べ方を平均して、本人の並べ方を何も教えない: DD aqaq の1羽だけの c : t
            '別の相手との子は、別に数える' => abs($cis($pair('2')) - $c) < 1e-9 && abs($cis($kids(1, false)) - $c) < 1e-9,
            '画面の入力（infer.php の form）も、近い親子の記録を受け取る' => ($form['items'][0]['phases']['autosomal_1']['estimate']['options'][0][1] ?? null) === '93.1',
        ]);
    });
    $reg('Family inference: chicks of unknown sex are counted exactly (worked out by hand)', function () use ($bad) {
        $b = fn(string $s, string $c) => ['sex' => $s, 'phenotype' => ['baseColor' => $c], 'genotype' => []];
        $run = fn(array $family, string $t) => array_column((new FamilyEstimatorV3())->estimate($family, $t)['loci'], null, 'locusKey');
        $u = $b('unknown', 'lutino');
        $p = array_column($run(['offspring' => [$u, $u]], 'offspring_0')['ino']['candidates'], 'exactPercent', 'genotype');
        // 2羽の性別の組ごとに、座位ごとの「親の遺伝子型の組 × 子2羽の見た目の確率」の和を掛け合わせて足す（親はアレルが同じ重み）。
        // 見た目: ino はどちらもルチノー、オパーリンとシナモンは出ていない
        $both = function (array $alleles, callable $looks, string $one, string $two): float {
            $sum = 0.0;
            foreach ($alleles as $a) foreach ($alleles as $b) foreach ($alleles as $z) {
                $p = fn(string $sex) => ($looks($sex === 'm' ? [$a, $z] : [$a]) + $looks($sex === 'm' ? [$b, $z] : [$b])) / 2;
                $sum += $p($one) * $p($two) / count($alleles) ** 3;
            }
            return $sum;
        };
        $ino = fn(array $g) => $g === array_fill(0, count($g), 'i') ? 1 : 0; $plain = fn(array $g) => in_array('+', $g, true) ? 1 : 0;
        $w = fn(string $one, string $two) => $both(['+', 'p', 'i'], $ino, $one, $two) * $both(['+', 'x'], $plain, $one, $two) ** 2;
        $male = $w('m', 'm') + $w('m', 'f'); $all = $male + $w('f', 'm') + $w('f', 'f');
        $only = $run(['dam' => $b('female', 'lutino'), 'offspring' => [$b('unknown', 'green')]], 'offspring_0')['ino'];
        return $bad([
            'ルチノー2羽のうち1羽がオスの割合' => isset($p['inoino'], $p['inoW']) && abs($p['inoino'] + $p['inoW'] - 100) < 0.11 && abs($p['inoino'] - 100 * $male / $all) < 0.11,
            // 母がルチノーなら息子は必ず ino を1本持つ: ダークやシナモンと違い、事前分布によって変わる値なので印が要る
            '事前分布で変わる値に印を付ける' => $only['priorSensitive'] === true,
        ]);
    });
    // 助言の羽数を、助言どおりの相手との交配計算（calculateOffspring）と、紛れる見た目の表（violetTwin）から数え直す。対象の、決まっていないダーク・バイオレット・パーブルー・INO の
    // 持ち方と相をすべて当てる。以前の試験は「1/2 × 1/2 = 1/4」と、製品と同じ決まりを書いていたので、連鎖の見落としを通した
    $reg('Test breeding: the chick counts hold for every arrangement, counted by the cross calculation itself', function () use ($bad) {
        $calc = new GeneticsCalculator(); $low = [];
        // 見た目の名前が、その座位の変異を持つ個体にしか無いか（紛れる見た目は、もう一方の読みも見る）
        $sure = function (string $locus, string $colour): bool {
            $g = AgapornisLoci::colours()[$colour]['genotype']; $twin = AgapornisLoci::violetTwin($g); $has = fn(array $x) => !AgapornisLoci::isWild($locus, $x[$locus] ?? AgapornisLoci::wildGenotype($locus));
            return $has($g) && ($twin === null || $has($twin[0]));
        };
        $rate = function (string $locus, array $sire, array $dam) use ($calc, $sure): float {
            $in = ['f_mode' => 'genotype', 'm_mode' => 'genotype'];
            foreach ($sire as $l => $g) $in["f_$l"] = $g;
            foreach ($dam as $l => $g) $in["m_$l"] = $g;
            $sons = array_filter($calc->calculateOffspring($in)['phenotype'], fn($r) => $r['sex'] === 'male');
            return array_sum(array_column(array_filter($sons, fn($r) => $sure($locus, $r['colorKey'])), 'probability')) / array_sum(array_column($sons, 'probability'));
        };
        foreach (AgapornisLoci::PHASES as $way) foreach (['++', 'inoino'] as $ino) $low[$way][] = $rate('dark', ['dark' => 'Dd', 'parblue' => '+aq', 'a1_phase' => $way, 'ino' => $ino], ['parblue' => 'aqaq']);
        $violet = $rate('violet', ['violet' => 'Vv', 'parblue' => '+aq', 'ino' => 'inoino'], ['parblue' => 'aqaq']);
        $need = fn(float $p) => [$n = (int)ceil(log(0.05) / log(1 - $p)), GeneticsCalculator::displayPercent(100 * (1 - (1 - $p) ** $n))];
        $told = fn(string $colour, array $g) => array_map(fn($t) => [$t['minOffspring'], $t['chance']], array_column(array_merge(...array_column((new FamilyEstimatorV3())->estimate(['sire' => ['sex' => 'male', 'phenotype' => ['baseColor' => $colour], 'genotype' => $g]], 'sire')['testBreedings'], 'trials')), null, 'locus'));
        $U = AgapornisLoci::RECORD_UNKNOWN_LOCI; $dark = $told('darkgreen', []); $lone = $told('lutino', ['dark' => 'Dd', $U => ['violet']]); $homo = $told('creamino', []);
        return $bad([
            '計算の割合: trans 7%・cis 43%・バイオレット 25%' => max(array_map(fn($p) => abs($p - 0.07), $low['trans'])) < 1e-9 && max(array_map(fn($p) => abs($p - 0.43), $low['cis'])) < 1e-9 && abs($violet - 0.25) < 1e-9,
            'ダークグリーン: いちばん出にくい並べ方で数える' => $dark['dark'] === $need(min(array_merge(...array_values($low)))) && $dark['violet'] === $need($violet),
            'ダーク1因子のルチノーのバイオレット: グリーン系では、ダークと重なった子だけが決め手' => $lone['violet'] === $need(0.25),
            'パーブルー系と分かっている個体: 子はみなパーブルー系なので半分' => $homo['dark'] === $need(0.5) && $homo['violet'] === $need(0.5),
        ]);
    });
    $reg('Test breeding: a cock that may carry INO is told to count sons only', function () use ($bad) {
        $of = fn(string $s, string $c) => testsByLocus((new FamilyEstimatorV3())->estimate(['sire' => ['sex' => 'male', 'phenotype' => ['baseColor' => $c], 'genotype' => []],
            'dam' => ['sex' => 'female', 'phenotype' => ['baseColor' => $c], 'genotype' => []]], $s)['testBreedings']);
        $cock = $of('sire', 'lutino'); $hen = $of('dam', 'lutino');
        // 正本の交配表で、オス（inoino か +ino・座位は +a）× INO でないメス（aa）の、発現して見える子の割合: 息子は 1/2、娘は INO でないものだけ
        $calc = new GeneticsCalculator(); $seen = ['male' => 0.0, 'female' => 0.0];
        foreach ($calc->calculateOffspring(['f_mode' => 'genotype', 'm_mode' => 'genotype', 'f_ino' => 'inoino', 'f_dilute' => '+dil', 'm_dilute' => 'dildil'])['phenotype'] as $row) {
            if ($row['colorKey'] === 'dilute_green') $seen[$row['sex']] += $row['probability'];
        }
        $kid = testsByLocus((new FamilyEstimatorV3())->estimate(['sire' => ['sex' => 'male', 'phenotype' => ['baseColor' => 'green'], 'genotype' => []], 'dam' => ['sex' => 'female', 'phenotype' => ['baseColor' => 'lutino'], 'genotype' => []],
            'offspring' => [['sex' => 'unknown', 'phenotype' => ['baseColor' => 'green'], 'genotype' => []]]], AgapornisLoci::childPlace(0))['testBreedings']);
        $unread = AgapornisLoci::unreadInIno(); $sl = AgapornisLoci::sexLinkedLoci();
        $wrong = fn(array $tests, string $note, array $loci) => array_filter($tests, fn($x) => in_array($note, $x['noteKeys'], true) !== in_array($x['loci'][0], $loci, true));
        global $translations;
        return $bad([
            'ルチノーのオス: INO で読めない座位はみな息子だけ' => $cock && !$wrong($cock, 'tb_sons_only', $unread) && !$wrong($cock, 'tb_mate_no_ino', []),
            'ルチノーのメス: 相手は INO を持たない個体' => $hen && !$wrong($hen, 'tb_mate_no_ino', $unread) && !$wrong($hen, 'tb_sons_only', []) && !array_intersect(array_keys($hen), $sl),
            '性別が分からない子: 伴性の座位も「オスなら」と断って出し、息子だけを数える' => array_intersect($sl, array_keys($kid)) && !$wrong($kid, 'tb_if_male', $sl) && !$wrong($kid, 'tb_sons_only', $unread),
            '息子の 1/2 に見え、INO の娘には見えない' => abs($seen['male'] - 0.25) < 1e-9 && $seen['female'] === 0.0,
            '文が全言語にある' => inAllLanguages('tb_sons_only') && inAllLanguages('tb_mate_no_ino') && inAllLanguages('tb_if_male'),
            '確度の段階（CONFIDENCE）は、どれも血統書に書く名前がある' => !array_filter($translations, fn($words) => array_filter(array_keys(AgapornisLoci::CONFIDENCE), fn($s) => ($words["cert_$s"] ?? '') === '')),
        ]);
    });
    $reg('One bird in two positions: a blank position takes the record of the other one', function () use ($bad) {
        $g = fn(string $s, ?string $c, string $id = '') => ['sex' => $s, 'individual' => $id, 'phenotype' => $c === null ? [] : ['baseColor' => $c], 'genotype' => []];
        // 祖父が両側で同じ1羽。その母のパイドは片方の位置にだけ書いてある。もう片方の位置を対象に選ぶと、画面は性別だけの個体を送る
        $map = ['sire_sire' => $g('male', 'green', 'G'), 'dam_sire' => $g('male', 'green', 'G'), 'sire_sire_dam' => $g('female', 'pied_rec_green')];
        $top = fn(array $m, string $t) => array_column((new FamilyEstimatorV3())->estimate($m, $t)['loci'], 'topGenotype', 'locusKey')['pied_rec'];
        return $bad([
            '書いた側' => $top($map + ['dam_sire_dam' => $g('female', null)], 'sire_sire_dam') === 'pipi',
            '空欄の側' => $top($map + ['dam_sire_dam' => $g('female', null)], 'dam_sire_dam') === 'pipi',
        ]);
    });
    $reg('Records: names that are not in the source of truth are refused, never read as wild type', function () use ($bad) {
        $import = function (array $genotype, string $colour = 'lutino') { $r = new BirdRecord(['sex' => 'male', 'genotype' => $genotype, 'observed' => ['baseColor' => $colour]]); return [inner($r, 'import')(), $r->record(), (function () { return $this->refused; })->call($r)]; };
        [$lost, $record] = $import(['Ino' => 'inoino', 'dark' => 'Dd']); [$none] = $import(['ino' => 'inoino']); [$colour, $blank, $refused] = $import(['ino' => 'inoino'], 'lutinoo');
        $errors = fn(array $g) => array_column((new GeneticsCalculator())->calculateOffspring(['f_mode' => 'fromdb', 'f_db_genotype' => json_encode($g), 'f_db_baseColor' => 'lutino',
            'm_mode' => 'fromdb', 'm_db_genotype' => json_encode(['ino' => '+W']), 'm_db_baseColor' => 'green'])['errors'] ?? [], 'code');
        return $bad([
            '読めない座位名を知らせる' => $lost === ['Ino: inoino'] && $none === [],
            '書かれていない座位は「不明」' => in_array('ino', ((array)$record['genotype'])[AgapornisLoci::RECORD_UNKNOWN_LOCI], true) && ((array)$record['genotype'])['dark'] === 'Dd',
            // 羽色からは分からない座位の書き誤り（ダイリュートのつもり）: 羽色との食い違いでは気づけない
            '羽色に出ていなくても、書かれていない座位は「不明」' => in_array('dilute', ((array)$import(['Diluet' => '+dil', 'dark' => 'dd'], 'green')[1]['genotype'])[AgapornisLoci::RECORD_UNKNOWN_LOCI] ?? [], true),
            '無い羽色も知らせて、空にする' => $colour === [] && $refused === ['colour_unknown' => 'lutinoo'] && $blank['observed']->baseColor === '',
            '交配計算はエラーにする' => $errors(['Ino' => 'inoino']) === ['unknown_field'] && $errors(['ino' => 'inoino']) === [],
            // 画面が保存する記録の欄は、どれも通る
            '正しい欄は通る' => $errors([AgapornisLoci::RECORD_UNKNOWN_LOCI => ['opaline'], AgapornisLoci::RECORD_PHASE_WEIGHTS => [], 'cinnamon' => '++', 'dark' => 'dd', 'ino' => 'inoino', 'parblue' => '++', 'phase_known' => false]) === [],
        ]);
    });
    $reg('The hidden alleles, the typed genotype and the merged record of one bird each have one reading', function () use ($bad) {
        // 隠し持ちうる変異: 座位の行（genotypesOfLook）と同じ読み方。全色 × 雌雄 × 劣性の座位
        $split = $rows = $seen = 0; $wrong = [];
        foreach (AgapornisLoci::colours() as $c => $_) foreach (AgapornisLoci::SEXES as $sex) {
            $r = (new GenotypeEstimator())->estimate($sex, (string)$c, 'none'); $listed = array_map(fn($p) => $p['locus'] . ':' . $p['allele'], $r['splitPossibilities']);
            foreach ($r['loci'] as $row) {
                $l = $row['locusKey']; if (AgapornisLoci::isDominant(AgapornisLoci::LOCI[$l]['type'])) continue;
                $rows++; $open = $row['standing'] === 'unknown';
                foreach (array_keys(AgapornisLoci::LOCI[$l]['alleles']) as $a) {
                    if ((string)$a === AgapornisLoci::wildAllele($l)) continue;
                    $can = (bool)array_filter(AgapornisLoci::canonicalGenotypes($l)[$sex], fn($g) => in_array((string)$a, array_map('strval', AgapornisLoci::allelesOf($l, $g)), true));
                    if ($open && $can !== in_array("$l:$a", $listed, true)) $wrong[] = "$c $sex $l:$a";
                    $seen += $open ? 1 : 0;
                }
            }
        }
        // 直接入力の座位の値: 見出し・欄・計算が、同じ読み方をする（書いていない=野生型、別の綴り=正規の表記、その性別にありえない=無し）
        $typed = fn($v, string $sex, string $l = 'ino') => GeneticsCalculator::typedLocus([$l => $v], $l, $sex);
        $cross = (new GeneticsCalculator())->calculateOffspring(['f_mode' => 'genotype', 'm_mode' => 'genotype', 'f_ino' => 'inoino', 'm_ino' => '+ino', 'no_filter' => 1]);
        // 同じ1羽が2か所に居て、別々の座位が書いてある: 入れ替えても同じ相の推定
        $U = AgapornisLoci::RECORD_UNKNOWN_LOCI; $all = array_keys(AgapornisLoci::LOCI); $green = ['baseColor' => 'green'];
        $rec = fn(array $k) => ['sex' => 'male', 'individual' => 'x', 'phenotype' => $green, 'genotype' => $k + [$U => array_values(array_diff($all, array_keys($k)))]];
        $tree = function (array $a, array $b) use ($green): array {
            $r = (new FamilyEstimatorV3())->estimate(['sire' => ['sex' => 'male', 'phenotype' => $green, 'genotype' => []], 'dam' => ['sex' => 'female', 'phenotype' => $green, 'genotype' => []], 'sire_sire' => $a, 'dam_sire' => $b], 'sire_sire');
            return [$r['loci'], $r['linkage']];
        };
        $one = $tree($rec(['ino' => '+ino']), $rec(['cinnamon' => '+cin'])); $two = $tree($rec(['cinnamon' => '+cin']), $rec(['ino' => '+ino']));
        $refused = false; try { BirdRecord::answer(['do' => 'viewed', 'bird' => []]); } catch (InvalidArgumentException $e) { $refused = true; }
        $level = array_filter(array_map(fn(float $f) => PairEvaluator::kinLevel($f), [0.25, 0.125]));
        return $bad([
            "決められない座位の変異は、どれも候補に挙がる（{$rows} 行）: " . implode(', ', array_slice($wrong, 0, 4)) => $seen > 1000 && $wrong === [],
            '書いていない座位は野生型' => $typed(null, 'male') === '++' && $typed(null, 'female') === '+W',
            '読めない値・その性別にありえない値は無し' => $typed('xx', 'male') === null && $typed('+ino', 'female') === null && $typed(['ino'], 'male') === null,
            '計算も同じ値を断る' => array_column($cross['errors'] ?? [], 'code') === ['female_heterozygous'],
            '2か所の記録を合わせる: 入れ替えても同じ' => $one === $two,
            '2か所の記録を合わせる: 相を推定できる' => count($one[1]['Z_linked']['arrangements'] ?? []) === 2,
            '記録の読みは、知らない頼みを断る' => $refused,
            '近さの段階は、規則から出る' => count($level) === 2,
        ]);
    });
    $reg('A record holds a phase only when the user chose it, an unknown locus holds no value, and what the user confirmed ends when the record is edited', function () use ($bad) {
        $U = AgapornisLoci::RECORD_UNKNOWN_LOCI; $S = AgapornisLoci::RECORD_UNSEEN_LOCI; $all = array_keys(AgapornisLoci::LOCI); $calc = new GeneticsCalculator(); $phase = $recorded = []; $seen = 0;
        $asInput = fn(array $r, string $side) => [$side . '_mode' => 'fromdb', $side . '_db_genotype' => json_encode($r['genotype']), $side . '_db_baseColor' => $r['observed']['baseColor']];
        $form = fn(string $sex, array $known, string $colour, bool $unseen = false) => (new BirdForm(['sex' => $sex, 'known' => $known, 'colour' => $colour, 'unknown' => array_values(array_diff($all, array_keys($known))), 'unseen' => $unseen]))->answer([], [], []);
        $hen = ['f' => 'm', 'm' => 'f']; $mate = $form('female', [], 'aqua');
        foreach (array_keys(AgapornisLoci::colours()) as $c) {
            $r = $form('male', [], (string)$c); if (isset($r['error'])) continue; $seen++;
            if (array_intersect_key($r['genotype'], AgapornisLoci::LINKAGE_GROUPS)) $recorded[] = $c;
            $out = $calc->calculateOffspring($asInput($r, 'f') + $asInput($mate, 'm') + ['no_filter' => 1]);
            if (in_array('phase_estimated', array_column($out['assumptions'], 'code'), true)) $phase[] = $c;
            $kid = ['sex' => 'female', 'phenotype' => ['baseColor' => 'green'], 'genotype' => []];
            foreach ((new FamilyEstimatorV3())->estimate(['sire' => ['sex' => 'male', 'phenotype' => $r['observed'], 'genotype' => $r['genotype']], 'offspring' => [$kid]], 'sire')['linkage'] ?? [] as $row) if ($row['recorded'] !== null) $recorded[] = "$c linkage";
        }
        // 「不明」と書いた座位に、ハプロタイプの中だけ値がある外の記録
        $z = ['cinnamon' => '+', 'opaline' => '+', 'ino' => '+']; $file = BirdRecord::answer(['do' => 'import', 'bird' => ['sex' => 'male', 'observed' => ['baseColor' => 'green'], 'pedigree' => [],
            'genotype' => [$U => ['ino'], 'Z_linked' => ['Z1' => ['ino' => 'ino', 'cinnamon' => 'cin'] + $z, 'Z2' => ['opaline' => 'op'] + $z], 'phase_known' => true]]])['record']['genotype'];
        $file = json_decode(json_encode($file), true);
        $odd = $form('male', ['parblue' => 'aqaq', 'pied_rec' => 'pipi', 'dilute' => 'dildil'], '', true);
        $edit = fn(array $g, array $in) => json_decode(json_encode(BirdForm::edited(['bird' => ['sex' => 'male', 'genotype' => $g, 'observed' => ['baseColor' => '']], 'sex' => 'male'] + $in + ['values' => [], 'changed' => []])), true)['genotype'];
        $sure = fn(array $g) => inner('GeneticsCalculator', 'confirmedUnseen')($g);
        $back = []; foreach ($odd['genotype'][$S] as $l) { $w = AgapornisLoci::wildGenotype($l); if ($sure($edit($edit($odd['genotype'], ['values' => [$l => $w], 'changed' => [$l]]), ['values' => [$l => ''], 'changed' => [$l]]))) $back[] = $l; }
        return $bad([
            '選んでいない相は、記録にも推定の「記録した相」にも無い: ' . implode(' ', array_slice($recorded, 0, 4)) => $seen > 100 && $recorded === [],
            '親子の記録が無い個体に「推定した確率」と言わない: ' . implode(' ', array_slice($phase, 0, 4)) => $phase === [],
            '不明の座位は、ハプロタイプの中にも値が無い' => $file[$U] !== [] && !in_array('ino', [$file['Z_linked']['Z1']['ino'], $file['Z_linked']['Z2']['ino']], true) && GeneticsCalculator::storedPhase('Z_linked', $file) === 'cin / op',
            '確かめた一覧は、座位か羽色を書き換えたら効かない: ' . implode(' ', $back) => $sure($odd['genotype']) && $back === [] && !$sure($edit($edit($odd['genotype'], ['colour' => 'aqua_dark']), ['colour' => ''])),
        ]);
    });

    $reg('The order in which birds, fields and loci are written, and the ids, change no answer', function () use ($bad) {
        $loci = array_keys(AgapornisLoci::LOCI); $unknown = AgapornisLoci::RECORD_UNKNOWN_LOCI; $by = AgapornisLoci::genotypeData()['byColor']; $differ = []; $asked = 0; mt_srand(8);
        $looks = ['cinnamon_green', 'lutino', 'opaline_green', 'green', 'darkgreen', 'aqua', 'olive', 'opaline_cinnamon_green', 'aqua_dark'];
        $kin = ['A' => ['male', []], 'B' => ['female', []], 'C' => ['male', ['sire' => 'A', 'dam' => 'B']], 'D' => ['female', ['sire' => 'A', 'dam' => 'B']], 'E' => ['female', []],
            'F' => ['male', ['sire' => 'C', 'dam' => 'E']], 'G' => ['female', ['sire' => 'C', 'dam' => 'D']]];
        $sorted = function ($v) use (&$sorted) {   // 欄の順と計算の端数を除いた中身
            if (is_object($v)) $v = (array)$v;
            if (is_float($v)) return round($v, 9);
            if (!is_array($v)) return $v;
            $v = array_map($sorted, $v); if ($v && array_keys($v) !== range(0, count($v) - 1)) ksort($v);
            return $v;
        };
        $flip = fn(array $birds): array => array_map(fn($b) => array_reverse(['genotype' => array_reverse($b['genotype'], true), 'pedigree' => array_reverse($b['pedigree'], true)] + $b, true), array_reverse($birds, true));
        $rename = fn(array $birds): array => array_map(fn($b) => ['id' => 'z' . (100 - ord($b['id'])), 'pedigree' => array_map(fn($k) => 'z' . (100 - ord($k)), $b['pedigree'])] + $b, $birds);
        for ($i = 0; $i < 6; $i++) {
            $birds = [];
            foreach ($kin as $id => [$sex, $pedigree]) {
                $colour = $looks[mt_rand(0, count($looks) - 1)]; $open = mt_rand(0, 1) ? $loci : array_values(array_filter($loci, fn() => mt_rand(0, 3) === 0));
                $birds[$id] = ['id' => $id, 'sex' => $sex, 'pedigree' => $pedigree, 'observed' => ['baseColor' => $colour], 'genotype' => array_diff_key($by[$colour][$sex], array_flip($open)) + [$unknown => $open]];
            }
            $map = fn(array $b) => array_values(array_map(fn($id, $at) => array_diff_key($b[$id], ['id' => 1, 'pedigree' => 1]) + ['position' => $at], ['A', 'B', 'C', 'D'], ['sire', 'dam', 'offspring_0', 'offspring_1']));
            $asks = [
                'phases' => fn(array $b) => ['action' => 'phases', 'id' => $b['F']['id'], 'birds' => array_values($b)],
                'pair' => fn(array $b) => ['action' => 'pair', 'sire' => $b['F'], 'dam' => $b['G'], 'birds' => array_values($b), 'plan' => true],
                'infer' => fn(array $b) => ['action' => 'infer', 'target' => 'offspring_0', 'birds' => $map($b)],
            ];
            foreach ($asks as $what => $ask) {
                $answers = array_map(fn($b) => json_encode($sorted(Api::answer($ask($b)))), $what === 'pair' ? [$birds, $flip($birds)] : [$birds, $flip($birds), $rename($birds)]); $asked++;
                if (count(array_unique($answers)) > 1) $differ[] = "$what $i";
            }
        }
        return $bad(['書く順・番号で答えが変わる: ' . implode('、', $differ) => $asked === 18 && $differ === []]);
    });

    $reg('A record that no sex allows, a bird without anything written, and the depth of a place are read by one rule each', function () use ($bad) {
        // メスには成り立たない記録（伴性座位が2本）: 血統書・組の評価・記録の読みが、同じく「読めない」とする（以前は血統書だけが「登録した記録」と出した）
        $hen = ['sex' => 'female', 'observed' => ['baseColor' => 'green'], 'genotype' => ['cinnamon' => '+cin', 'ino' => '+W', AgapornisLoci::RECORD_UNKNOWN_LOCI => []]];
        $row = (new BirdRecord($hen))->view()['certificate']['cinnamon']; $read = GeneticsCalculator::recordLocusGenotype($hen['genotype'], 'cinnamon', 'female');
        // 何も書いていない個体は「見た目を使わず、記録した遺伝子型だけで計算した」に挙げない。遺伝子型だけが有る個体は挙げる
        $family = fn(array $sire) => (new FamilyEstimatorV3())->estimate(['sire' => ['sex' => 'male'] + $sire, 'dam' => ['sex' => 'female', 'phenotype' => ['baseColor' => 'aqua']], 'offspring' => [['sex' => 'male', 'phenotype' => ['baseColor' => 'green']]]], AgapornisLoci::childPlace(0));
        // 母は ++、父は不明。子の記録 ++・+aq・+tq は1羽ずつなら成り立つが、父が3種類のアレルを持つことになるので、そろっては生まれない
        $known = fn(string $g) => ['parblue' => $g, AgapornisLoci::RECORD_UNKNOWN_LOCI => array_values(array_diff(array_keys(AgapornisLoci::LOCI), ['parblue']))];
        $brood = function (int $n, array $alleles) use ($known): array {
            $kids = array_map(fn($i) => ['sex' => $i % 2 ? 'female' : 'male', 'observed' => ['baseColor' => 'green'], 'genotype' => $known($alleles[$i % count($alleles)])], range(1, $n));
            $one = fn(array $g) => ['observed' => ['baseColor' => ''], 'genotype' => $g];
            return Api::answer(['action' => 'checkConsistency', 'trios' => [], 'broods' => [['sire' => $one([]), 'dam' => $one($known('++')), 'children' => $kids]]])['broods'][0];
        };
        $all = AgapornisLoci::ancestorPlaces(); $depths = array_count_values(array_map('AgapornisLoci::placeDepth', $all));
        return $bad([
            '成り立たない記録を、血統書だけが「記録」と書く: ' . json_encode([$row, $read]) => $read === null && $row[0] !== '+cin' && $row[1] !== 'recorded',
            '何も書いていない個体を、記録だけで計算した個体に挙げる' => $family(['phenotype' => [], 'genotype' => []])['lookless'] === [],
            '遺伝子型だけの個体を、挙げない' => $family(['phenotype' => [], 'genotype' => $known('+aq')])['lookless'] === ['sire'],
            // 1組の登録のきょうだいの数に上限は無い（家系図に置ける数で断り、30羽を越えるきょうだいを取り込むと、親子の照合ができなかった）
            'きょうだいが多い組を断る' => $brood(AgapornisLoci::MAX_OFFSPRING + 1, ['++', '+aq']) === [] && $brood(260, ['++', '+aq']) === [],
            'きょうだいが多いと、そろって生まれない子を見逃す' => $brood(260, ['++', '+aq', '+tq']) === ['parblue'],
            '祖先の位置の世代: ' . json_encode($depths) => array_keys($depths) === range(1, count($depths)) && $depths === array_combine(range(1, count($depths)), array_map(fn($n) => 2 ** $n, range(1, count($depths)))),
        ]);
    });

    $reg('Api: an unknown request, an unknown field, a wrong type or a missing field is refused, never read as "not written"', function () use ($bad) {
        $said = function ($in): string { try { Api::answer($in); return 'answered'; } catch (InvalidArgumentException $e) { return $e->getMessage(); } };
        $kin = ['id' => 'a', 'sex' => 'male', 'observed' => ['baseColor' => 'green'], 'genotype' => []]; $pair = ['action' => 'pair', 'sire' => $kin, 'dam' => ['id' => 'b', 'sex' => 'female'] + $kin, 'birds' => [], 'plan' => true];
        $good = ['sire' => ['sex' => 'male', 'observed' => ['baseColor' => 'aqua'], 'genotype' => []], 'dam' => ['sex' => 'female', 'observed' => ['baseColor' => 'aqua'], 'genotype' => []], 'child' => ['sex' => 'male', 'observed' => ['baseColor' => 'green'], 'genotype' => []]];
        $check = fn(array $trio): array => ['action' => 'checkConsistency', 'trios' => [$trio]];
        return $bad([
            '種類が無い・知らない' => [$said([]), $said(null), $said(['action' => 'x']), $said(['action' => ['pair']])] === array_fill(0, 4, 'unknown action'),
            '正しい問い合わせには答える' => $said($pair) === 'answered' && Api::answer($check($good))['results'][0]['loci'] === ['parblue'],
            // 以前は observed と書くべき所を phenotype と書いた検査が、「羽色は不明」と読まれて、いつも合格していた
            '個体の知らない欄' => $said($check(['child' => ['phenotype' => ['baseColor' => 'green']] + $good['child']] + $good)) === 'checkConsistency.trios.child has an unknown field: phenotype',
            '問い合わせの知らない欄' => $said(['mode' => 'x'] + $pair) === 'pair has an unknown field: mode',
            '型が違う' => [$said(['plan' => 'x'] + $pair), $said(['birds' => 'x'] + $pair), $said(['birds' => ['x']] + $pair), $said(['sire' => ['genotype' => 'x'] + $kin] + $pair)]
                === ['pair.plan must be a flag', 'pair.birds must be a list', 'pair.birds must be an object', 'pair.sire.genotype must be a table'],
            '省けない欄' => [$said(['sire' => null] + $pair), $said(['action' => 'plan', 'birds' => []]), $said(['action' => 'infer', 'birds' => []])] === ['pair.sire is required', 'plan.targetKey is required', 'infer.target is required'],
            // R19-14-6: JSON の数字だけの鍵は、PHP が整数の鍵にする。座位ではないので、読めない遺伝子型として断る（以前は型のエラーで止まり、HTTP 500 になった）。性別を書いても書かなくても同じ
            '表の鍵が数字でも、断る（止まらない）' => array_map(fn(string $json) => $said(['action' => 'form', 'items' => [json_decode($json, true)]]), ['{"sex":"male","known":{"5":"Dd"}}', '{"sex":"","known":{"5":"Dd"}}', '{"sex":"female","known":{"dark":"Dd","7":"inoW"}}', '{"sex":"male","known":{"dark":"Dd"}}'])
                === ['invalid genotype', 'invalid genotype', 'invalid genotype', 'answered'],
        ]);
    });
    $reg('Breeding plan: impossible arrangements stay out of the range; a record without an unknown list is called an assumption', function () use ($bad, $bird) {
        $loci = array_keys(AgapornisLoci::LOCI); $uk = AgapornisLoci::RECORD_UNKNOWN_LOCI;
        $wild = fn(string $s) => array_combine($loci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, $s), $loci));
        $cock = ['id' => 'm', 'sex' => 'male', 'observed' => ['baseColor' => 'darkgreen'], 'genotype' => ['dark' => 'Dd', 'parblue' => '+aq', 'phase_known_autosomal_1' => false, $uk => []] + $wild('male')];
        $hen = ['id' => 'f', 'sex' => 'female', 'observed' => ['baseColor' => 'aqua'], 'genotype' => ['parblue' => 'aqaq', $uk => []] + $wild('female')];
        $first = fn(array $birds, string $t) => (new BreedingPlan($birds, $t))->make()['pairs'][0];
        $bare = $first([['genotype' => ['parblue' => 'aqaq', 'dilute' => '++'], 'observed' => ['baseColor' => 'aqua']] + $cock, ['genotype' => ['parblue' => 'aqaq', 'dilute' => '++']] + $hen], 'aqua');
        $sure = $first([['genotype' => ['parblue' => 'aqaq', $uk => []] + $wild('male'), 'observed' => ['baseColor' => 'aqua']] + $cock, $hen], 'aqua');
        $even = $first([$cock, $hen], 'aqua_dark');
        // 緑・シナモン・ルチノーの娘がいる、3座位がヘテロの父: 並べ方は1つを残して確率 0（二重組換えは 0%）。その並べ方だと選んで記録した父と同じ答えになる
        $three = ['sex' => 'male', 'observed' => ['baseColor' => 'green'], 'genotype' => ['cinnamon' => '+cin', 'ino' => '+ino', 'opaline' => '+op', $uk => []] + $wild('male')] + $cock;
        $told = (new BirdForm(['sex' => 'male', 'known' => array_diff_key($three['genotype'], [$uk => 1]), 'unknown' => []]))->answer(['Z_linked' => 'ino·op / cin'], [], [])['genotype'];
        $girls = array_map(fn($c) => ['id' => $c, 'sex' => 'female', 'away' => true, 'genotype' => [], 'observed' => ['baseColor' => $c], 'pedigree' => ['sire' => 'm']], ['green', 'cinnamon_green', 'lutino']);
        $wife = ['observed' => ['baseColor' => 'green'], 'genotype' => [$uk => []] + $wild('female')] + $hen;
        [$settled, $chosen] = [$first([$three, $wife, ...$girls], 'opaline_lutino'), $first([['genotype' => $told] + $three, $wife], 'opaline_lutino')];
        return $bad([
            // アクアダークは D·aq を受け取った子。cis なら 86% / 2 = 43%、trans なら 14% / 2 = 7%
            '相が半々なら、平均と幅' => $even['percent'] === '25.0' && $even['range'] === ['7.0', '43.0'],
            '確率 0 の並べ方は、幅に入れない' => $settled['range'] === null && $settled['percent'] === $chosen['percent'] && $settled['percent'] !== $first([$three, $wife], 'opaline_lutino')['percent'],
            '一覧の無い記録' => in_array('dilute', $bare['assumed'], true) && !in_array('parblue', $bare['assumed'], true),
            '一覧のある記録' => $sure['assumed'] === [],
        ]);
    });
    $reg('Certificate: no value at an unknown locus, and one of dark / violet settles the other', function () use ($bad) {
        $uk = AgapornisLoci::RECORD_UNKNOWN_LOCI; $loci = array_keys(AgapornisLoci::LOCI);
        $rows = fn(array $g, string $c = 'darkgreen', array $open = []) => (new BirdRecord(['sex' => 'male', 'observed' => ['baseColor' => $c], 'genotype' => $g + [$uk => array_values(array_diff($open ?: $loci, array_keys($g)))]]))->view()['certificate'];
        return $bad([
            // 羽色と食い違う記録でも、書かれた値を、もう片方から導いた値で消さない
            'ダークとバイオレットの両方が書かれていれば、どちらも記録のまま' => (fn($c) => [$c['dark'][0], $c['violet'][0]])($rows(['dark' => 'Dd', 'violet' => 'Vv'])) === ['Dd', 'Vv'],
            '決められない座位は空' => !array_filter((new BirdRecord(['sex' => 'male', 'observed' => ['baseColor' => 'green'], 'genotype' => ['parblue' => '++']]))->view()['certificate'], fn($r) => $r[1] === 'unknown' && $r[0] !== ''),
            'バイオレット1因子ならダークは無い' => $rows(['violet' => 'Vv'])['dark'] === ['dd', 'recorded'],
            'ダーク1因子ならバイオレットは無い' => $rows(['dark' => 'Dd'])['violet'] === ['vv', 'recorded'],
            '記録が無ければ絞らない' => $rows([])['dark'][1] !== 'recorded' && $rows([])['violet'][0] === '',
        ]);
    });
    $reg('Kinship: ancestors that are not registered still connect their descendants; birds that left still count', function () use ($bad, $bird) {
        $kid = fn(string $id, string $s, array $p) => $bird($id, $s, 'lutino', ['pedigree' => $p]);
        // 登録に無い2羽 x・y は全兄弟（父 g・母 h）。そのことは、x の子 a の記録と、y の別の子 c の記録だけに書いてある。b は y の子（祖父母の記入なし）
        $birds = [$kid('a', 'male', ['sire' => 'x', 'sire_sire' => 'g', 'sire_dam' => 'h']), $kid('b', 'female', ['sire' => 'y']), $kid('c', 'female', ['sire' => 'y', 'sire_sire' => 'g', 'sire_dam' => 'h'])];
        $f = fn(array $all) => (new PairEvaluator(eachBird($all)))->inbreedingOf('a', 'b');
        $loop = [$kid('a', 'male', ['sire' => 'x', 'sire_sire' => 'z']), $kid('b', 'female', ['sire' => 'z', 'sire_sire' => 'x'])];
        // 居なくなった個体（away）: 組の候補にしないが、血縁と系統の世代数は数える
        $two = [$kid('s', 'male', []), $kid('d', 'female', []), $kid('m', 'male', ['sire' => 's', 'dam' => 'd']), $kid('f', 'female', ['sire' => 's', 'dam' => 'd']), $bird('n', 'female', 'lutino')];
        $gone = array_map(fn($b) => in_array($b['id'], ['s', 'd'], true) ? $b + ['away' => true] : $b, $two);
        $plan = (new BreedingPlan($gone, 'lutino'))->make();
        return $bad([
            // a と b の親どうし（x・y）が全兄弟 → いとこ → 1/16
            'いとこ' => $f($birds) === 1 / 16, '順を変えても同じ' => $f(array_reverse($birds)) === 1 / 16,
            '互いが祖先になる書き方でも止まる' => is_float($f($loop)),
            '候補に居ない' => $plan['males'] === 1 && $plan['females'] === 2 && !array_intersect(['s', 'd'], array_merge(array_column($plan['pairs'], 'male'), array_column($plan['pairs'], 'female'))),
            '全兄弟の組を勧めない' => $plan['pairs'] && !in_array('f', array_column($plan['pairs'], 'female'), true),
            '系統の世代数' => (new PairEvaluator($gone))->traits($gone[2])['runs']['ino'] === 1,
        ]);
    });
    $reg('Family inference: an undecided locus keeps the overall confidence below 100', function () use ($bad) {
        // 13座位が 100%、1座位だけ 99.9%: 平均は 99.99… で、小数1桁に丸めると 100 になる
        $row = fn(string $l, float $p) => ['locusKey' => $l, 'topPercent' => $p, 'isConfirmed' => $p >= 99, 'candidates' => $p < 100 ? [['genotype' => 'a', 'exactPercent' => $p], ['genotype' => 'b', 'exactPercent' => 0.1]] : [['genotype' => 'a', 'exactPercent' => $p]]];
        $loci = array_keys(AgapornisLoci::LOCI); $at = fn(float $last) => inner(new FamilyEstimatorV3(), 'confidenceSummary')(array_map(fn($l) => $row($l, $l === end($loci) ? $last : 100.0), $loci), null, null);
        [$open, $all] = [$at(99.9), $at(100.0)];
        return $bad(['決まらない座位がある' => $open['meanLocus'] < 100 && $open['allLoci'] < 100, '画面に出す文字も 100 にしない' => [$open['meanLocusText'], $all['meanLocusText']] === ['>99.9', '100.0'], '全部決まれば 100' => (float)$all['meanLocus'] === 100.0 && (float)$all['allLoci'] === 100.0]);
    });
    $reg('Certificate: a wild type that may stay hidden is not called confirmed', function () use ($bad) {
        $row = function (string $colour, string $locus) {
            $loci = array_keys(AgapornisLoci::LOCI);
            return (new BirdRecord(['sex' => 'male', 'observed' => ['baseColor' => $colour], 'genotype' => [AgapornisLoci::RECORD_UNKNOWN_LOCI => $loci]]))->view()['certificate'][$locus];
        };
        return $bad([
            'ドミナントパイドが出ていない' => $row('green', 'pied_dom') === ['++', 'look'],
            '「変異なし」と記録してあっても、確定とは書かない' => (new BirdRecord(['sex' => 'male', 'observed' => ['baseColor' => 'green'], 'genotype' => ['pied_dom' => '++', AgapornisLoci::RECORD_UNKNOWN_LOCI => []]]))->view()['certificate']['pied_dom'] === ['++', 'look'],
            '浸透の報告が無い座位は確定' => $row('green', 'dark') === ['dd', 'sure'],
            'パイドが出ていれば弱めない' => $row('pied_dom_green', 'pied_dom') === ['', 'narrowed'],
        ]);
    });
    $reg('KinPhases: the phase of a bird from every kin record equals counting all arrangements of the whole family', function () use ($bad) {
        $loci = array_keys(AgapornisLoci::LOCI); $data = AgapornisLoci::genotypeData()['loci']; $U = AgapornisLoci::RECORD_UNKNOWN_LOCI;
        $alleles = ['dark' => ['d', 'D'], 'parblue' => ['+', 'aq'], 'cinnamon' => ['+', 'cin'], 'ino' => ['+', 'ino'], 'opaline' => ['+', 'op']];
        $worst = []; $counted = 0; mt_srand(7);
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) for ($t = 0; $t < 60; $t++) {
            $gl = $cfg['loci']; $isZ = $group === 'Z_linked';
            $gam = fn($p) => GametesGenerator::gametes($p[0], $p[1]);
            $pass = function (array $p, array $h) use ($gam, $group) { if ($p[1] === null) return $p[0] == $h ? 1.0 : 0.0; static $memo = []; $g = $memo[json_encode($p)] ??= $gam($p); $s = 0.0; foreach ($g as $k => $w) if (!array_diff_assoc($h, GametesGenerator::keyToHaplotype($group, $k))) $s += $w; return $s; };
            $draw = function (array $p) use ($gam, $group) { if ($p[1] === null) return $p[0]; $g = $gam($p); $r = mt_rand() / mt_getrandmax(); foreach ($g as $k => $w) { $last = GametesGenerator::keyToHaplotype($group, $k); if (($r -= $w) <= 0) break; } return $last; };
            $hap = fn() => array_combine($gl, array_map(fn($l) => $alleles[$l][mt_rand(0, 1)], $gl));
            // 祖父母 gs・gd → 父 s、母 d、対象 x、兄弟 b1・b2、父のほかの相手 d2 との半きょうだい h、相手 m との子 k1・k2
            $hens = ['gd', 'd', 'm', 'd2', 'b2', 'h', 'k2']; $from = ['s' => ['gs', 'gd'], 'x' => ['s', 'd'], 'b1' => ['s', 'd'], 'b2' => ['s', 'd'], 'h' => ['s', 'd2'], 'k1' => ['x', 'm'], 'k2' => ['x', 'm']]; $of = [];
            foreach (['gs', 'gd', 'd', 'm', 'd2'] as $n) $of[$n] = [$hap(), $isZ && in_array($n, $hens, true) ? null : $hap()];
            foreach ($from as $n => [$f, $m]) if (in_array($n, ['s', 'x'], true) || mt_rand(0, 2)) $of[$n] = [$draw($of[$f]), $isZ && in_array($n, $hens, true) ? null : $draw($of[$m])];
            $birds = [];
            foreach ($of as $n => [$a, $b]) {
                $sex = in_array($n, $hens, true) ? 'female' : 'male'; $g = array_combine($loci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, $sex), $loci));
                foreach ($gl as $l) $g[$l] = $data[$l]['byAlleles'][$b === null ? $a[$l] . '|W' : $a[$l] . '|' . $b[$l]] ?? $data[$l]['byAlleles'][$b[$l] . '|' . $a[$l]];
                // Z の組では、母 d の記録が無い家系も混ぜる（母の Z は、どのアレルの並びも同じ重み）
                if (!($gone = $isZ && $t % 2 && $n === 'd')) $birds[] = ['id' => $n, 'sex' => $sex, 'genotype' => $g + [$U => []], 'observed' => [], 'pedigree' => ['sire' => $from[$n][0] ?? null, 'dam' => $from[$n][1] ?? null]];
            }
            shuffle($birds); $me = array_values(array_filter($birds, fn($b) => $b['id'] === 'x'))[0];
            $post = (new GeneticsCalculator())->phasePosterior(['sex' => 'male', 'genotype' => $me['genotype']], (new KinPhases($birds))->family('x'))[$group] ?? null;
            if ($post === null) continue;
            $ways = function (string $n) use ($of, $gl, $isZ, $t): array {
                $out = [[[], []]];
                if ($isZ && $t % 2 && $n === 'd') { foreach ($gl as $l) $out = array_merge(...array_map(fn($p) => array_map(fn($a) => [$p[0] + [$l => (string)$a], null], array_keys(AgapornisLoci::LOCI[$l]['alleles'])), $out)); return $out; }
                [$a, $b] = $of[$n]; if ($b === null) return [[$a, null]];
                foreach ($gl as $l) $out = array_merge(...array_map(fn($p) => [[$p[0] + [$l => $a[$l]], $p[1] + [$l => $b[$l]]], ...($a[$l] === $b[$l] ? [] : [[$p[0] + [$l => $b[$l]], $p[1] + [$l => $a[$l]]]])], $out));
                return $out;
            };
            $born = fn(array $f, array $m, string $n) => array_sum(array_map(fn($w) => $pass($f, $w[0]) * ($w[1] === null ? 1 : $pass($m, $w[1])), $ways($n)));
            $brood = fn(array $f, array $m, array $names) => array_product(array_map(fn($n) => isset($of[$n]) ? $born($f, $m, $n) : 1.0, $names));
            $score = [];
            foreach ($ways('x') as $x) {
                $up = 0.0; $down = array_sum(array_map(fn($m) => $brood($x, $m, ['k1', 'k2']), $ways('m')));
                foreach ($ways('s') as $s) {
                    $prior = 0.0; foreach ($ways('gs') as $f) foreach ($ways('gd') as $m) $prior += $pass($f, $s[0]) * $pass($m, $s[1]);
                    $half = array_sum(array_map(fn($m) => $brood($s, $m, ['h']), $ways('d2')));
                    if ($prior > 0) foreach ($ways('d') as $d) if (($w = $pass($s, $x[0]) * $pass($d, $x[1])) > 0) $up += $w * $prior * $half * $brood($s, $d, ['b1', 'b2']);
                }
                $k = GeneticsCalculator::phaseLabel($x); $score[$k] = ($score[$k] ?? 0) + $up * $down;
            }
            $counted++; foreach ($post['arrangements'] as $a) $worst[$group] = max($worst[$group] ?? 0, abs($a['probability'] - $score[$a['label']] / array_sum($score)));
        }
        return $bad(['家系の数: ' . $counted => $counted > 30, '差: ' . json_encode($worst) => count($worst) === 2 && max($worst) < 1e-9]);
    });
    $reg('KinPhases: the answer follows the records (parents replaced, chicks added, the parents\' own evidence)', function () use ($bad) {
        $loci = array_keys(AgapornisLoci::LOCI); $U = AgapornisLoci::RECORD_UNKNOWN_LOCI;
        $b = fn(string $id, string $sex, string $colour, array $g = [], array $kin = []) => ['id' => $id, 'sex' => $sex, 'observed' => ['baseColor' => $colour], 'pedigree' => $kin,
            'genotype' => $g + (AgapornisLoci::genotypeData()['byColor'][$colour][$sex]) + array_combine($loci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, $sex), $loci)) + [$U => []]];
        $two = ['cinnamon' => '+cin', 'ino' => '+ino']; $ofS = ['sire' => 's', 'dam' => 'd'];
        $of = fn(array $birds, string $id) => (new KinPhases($birds))->genotype($id);
        $cis = function (array $g) { if (($g['phase_known'] ?? null) === true) return GeneticsCalculator::storedPhase('Z_linked', $g) === 'cin·ino / +' ? 1.0 : 0.0; foreach ($g[AgapornisLoci::RECORD_PHASE_WEIGHTS]['Z_linked'] ?? [] as [$x, $y, $p]) if (GeneticsCalculator::phaseLabel([$x, $y]) === 'cin·ino / +') return round($p, 6); return null; };
        $son = $b('x', 'male', 'green', $two, $ofS); $hen = $b('d', 'female', 'green');
        $girl = fn(string $id, string $c, array $kin) => $b($id, 'female', $c, [], $kin);
        $kids = fn(int $n) => array_map(fn($i) => $girl("k$i", $i % 2 ? 'cinnamon_green' : 'lutino', ['sire' => 's', 'dam' => 'd']), range(1, $n));
        $sire = $b('s', 'male', 'green', $two); $chosen = (new BirdForm(['sex' => 'male', 'known' => array_diff_key($sire['genotype'], [$U => 1]), 'unknown' => []]))->answer(['Z_linked' => 'cin·ino / +'], [], [])['genotype'];
        return $bad([
            '父を替えると、答えも替わる' => $cis($of([$b('s', 'male', 'cinnamon_ino_green'), $hen, $son], 'x')) === 1.0 && $cis($of([$b('s', 'male', 'cinnamon_green'), $b('d', 'female', 'lutino'), $son], 'x')) === 0.0 && $cis($of([$son], 'x')) === null,
            '子が増えると、父の答えが動く' => ($one = $cis($of([$sire, $hen, ...$kids(1)], 's'))) < 0.5 && $cis($of([$sire, $hen, ...$kids(4)], 's')) < $one,
            '選んで記録した相は、そのまま' => $cis($of([['genotype' => $chosen] + $sire, $hen, ...$kids(4)], 's')) === 1.0,
            '記録に書かれた確率は使わない' => !isset($of([['genotype' => [AgapornisLoci::RECORD_PHASE_WEIGHTS => ['Z_linked' => [[[], [], 1]]]] + $sire['genotype']] + $sire], 's')[AgapornisLoci::RECORD_PHASE_WEIGHTS]),
            '親子の輪・自分が親の記録・居ない番号でも終わる' => is_array($of([$b('a', 'male', 'green', $two, ['sire' => 'a', 'dam' => 'c']), $b('c', 'female', 'green', [], ['sire' => 'a'])], 'a')) && is_array($of([$b('a', 'male', 'green', $two, ['sire' => 'c']), $b('c', 'male', 'green', $two, ['sire' => 'a'])], 'a')) && $of([], 'x') === [],
            '数字だけの番号' => $cis($of([['id' => 1] + $b('s', 'male', 'cinnamon_ino_green'), $b('9', 'male', 'green', $two, ['sire' => 1])], '9')) === 1.0,
        ]);
    });
    $reg('Kinship: a half-recorded pair is never called checked, and a nameless parent is not a known parent', function () use ($bad) {
        $b = fn(string $id, string $sex, array $kin = []) => ['id' => $id, 'sex' => $sex, 'observed' => ['baseColor' => 'green'], 'genotype' => [], 'pedigree' => $kin];
        $D = $b('D', 'female', ['sire' => 'gs', 'dam' => 'gd']); $H = $b('H', 'male', ['sire' => 'x']); $N = $b('N', 'male', ['sire' => 'u', 'dam' => 'v']); $blank = ['id' => 'u', 'pedigree' => ['sire' => 'g'], 'blank' => true];
        $ask = fn(array $birds, array $x, array $y) => (new PairEvaluator($birds))->evaluate($x, $y, true);
        $half = $ask([$H, $D], $H, $D); $some = $ask([$N, $D, $blank], $N, $D);
        return $bad([
            '名前の分からない父（その父だけ分かる）は、分かっている親と数えない' => $some['halfRecorded'] === ['sire'] && $some['unrecorded'] === [] && $ask([$N, $D], $N, $D)['halfRecorded'] === [],
            '片方の親だけの記録は、そう言う' => $half['halfRecorded'] === ['sire'] && $half['unrecorded'] === [],
        ]);
    });
    $reg('Consistency: chicks that are each possible but not together, and combination colours with no visible source', function () use ($bad) {
        $e = new FamilyEstimatorV3(); $b = fn(string $c, string $sex, array $g = []) => ['sex' => $sex, 'phenotype' => $c === '' ? [] : ['baseColor' => $c], 'genotype' => $g];
        $green = [$b('green', 'male'), $b('green', 'female')]; $one = fn(string $c, array $p) => $e->checkOffspringConsistency($p[0], $p[1], $b($c, 'female'))['consistent'];
        $pure = fn(string $sex) => $b('', $sex, array_combine(array_keys(AgapornisLoci::LOCI), array_map(fn($l) => AgapornisLoci::wildGenotype($l, $sex), array_keys(AgapornisLoci::LOCI))) + [AgapornisLoci::RECORD_UNKNOWN_LOCI => []]);
        $wild = [$pure('male'), $pure('female')]; $mixed = array_keys(array_filter(AgapornisLoci::colours(), fn($d) => AgapornisLoci::eumelaninCombination($d['genotype'])));
        $kids = fn(string ...$c) => array_map(fn($x) => $b($x, 'male'), $c);
        return $bad([
            // アクアの子は両親とも +aq、ターコイズの子は両親とも +tq でないと生まれない
            '1羽ずつなら生まれる' => $one('aqua', $green) && $one('turquoise', $green),
            'そろっては生まれない' => $e->checkBroodConsistency($green[0], $green[1], $kids('aqua', 'turquoise')) === ['parblue'],
            '合う子たちには言わない' => $e->checkBroodConsistency($green[0], $green[1], $kids('aqua', 'green', 'aqua')) === [] && $e->checkBroodConsistency($green[0], $green[1], $kids('aqua')) === [],
            '1羽だけで成り立たない座位は、くり返さない' => $e->checkBroodConsistency($b('aqua', 'male'), $b('aqua', 'female'), $kids('green', 'green')) === [],
            '組み合わせの色が36色ある' => count($mixed) === 36,
            'どれも持たない両親からは生まれない' => !array_filter($mixed, fn($c) => $one($c, $wild)),
            '合わない座位は、組み合わせの色でも座位の名前で言う' => in_array('parblue', $e->checkOffspringConsistency($wild[0], $wild[1], $b('pied_dom_edged_aqua', 'female'))['loci'], true),
            '性別不明の子の合わない座位は、オスとしての答えかメスとしての答えが空なら空' => !array_filter($mixed, function ($c) use ($e, $green, $b) {
                [$m, $f, $u] = array_map(fn($sex) => $e->checkOffspringConsistency($green[0], $green[1], $b($c, $sex))['loci'], ['male', 'female', 'unknown']);
                return (!$m || !$f) !== !$u;
            }),
            '隠し持ちうる両親からは生まれうる' => $one('pied_dom_cinnamon_green', $green) && $one('pied_dom_edged_aqua', $green),
        ]);
    });
    $reg('Family inference: one bird on both sides of the family counts on both sides even without a chick', function () use ($bad) {
        $i = fn(string $id, string $sex, string $c) => ['sex' => $sex, 'phenotype' => ['baseColor' => $c], 'genotype' => [], 'individual' => $id];
        $map = fn(array $young) => ['sire' => ['sex' => 'male', 'phenotype' => ['baseColor' => 'green'], 'genotype' => []], 'dam' => ['sex' => 'female', 'phenotype' => ['baseColor' => 'green'], 'genotype' => []],
            'sire_sire' => $i('G', 'male', 'green'), 'dam_sire' => $i('G', 'male', 'green'), 'dam_sire_sire' => ['sex' => 'male', 'phenotype' => ['baseColor' => 'aqua'], 'genotype' => []], 'offspring' => $young];
        $top = fn(array $young) => array_column((new FamilyEstimatorV3())->estimate($map($young), 'sire')['loci'], 'candidates', 'locusKey');
        return $bad(['子が居ても居なくても同じ答え' => $top([]) == $top([['sex' => 'male', 'phenotype' => [], 'genotype' => []]])]);
    });
    $reg('Linkage phase: a dark green chick is read as dark or violet, together with its parents\' violet (worked out by hand)', function () use ($bad) {
        $loci = array_keys(AgapornisLoci::LOCI); $U = AgapornisLoci::RECORD_UNKNOWN_LOCI;
        $b = fn(string $sex, string $c, array $g = [], bool $open = false) => ['sex' => $sex, 'phenotype' => ['baseColor' => $c, 'darkness' => 'none'],
            'genotype' => $g + array_combine($loci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, $sex), $loci)) + [$U => $open ? $loci : []]];
        $sire = ['dark' => 'Dd', 'parblue' => '+tq'];
        $trans = function (array $colours, string $hisV = 'vv', string $herV = 'vv') use ($b, $sire) {
            $kids = array_map(fn($c) => ['bird' => $b('male', $c, [], true), 'mate' => $b('female', $herV === 'vv' ? 'turquoise' : '', ['parblue' => 'tqtq', 'violet' => $herV]), 'mateKey' => 'm'], $colours);
            foreach ((new GeneticsCalculator())->phasePosterior(...kinOf($b('male', $hisV === 'vv' ? 'darkgreen' : '', $sire + ['violet' => $hisV]), null, null, $kids))['autosomal_1']['arrangements'] as $a) if ($a['label'] === 'D / tq') return round($a['probability'], 9);
            return null;
        };
        // 父母は D·tq が cis なら 86% で一緒に動く。兄弟の証拠: 父も母もダークグリーン（羽色だけ）でも、兄弟から並べ方を数えられる
        $g = fn(string $c) => $b('male', $c, [], true);
        $nest = (new GeneticsCalculator())->phasePosterior(...kinOf($b('male', 'darkgreen', $sire), $b('male', 'darkgreen', $sire), $b('female', 'turquoise', ['parblue' => 'tqtq']), [], [$g('darkgreen'), $g('darkgreen'), $g('green')]))['autosomal_1']['arrangements'];
        return $bad([
            // 両親ともバイオレットが無いと分かっているので、ダークグリーンの子は Dd: ダークで + を受け取った（trans の証拠）
            'ダークグリーン3羽とグリーン1羽は、trans 97.4%' => abs($trans(['darkgreen', 'darkgreen', 'darkgreen', 'green']) - 0.974183351) < 1e-8,
            'ダークグリーン4羽だけでも分かる' => abs($trans(['darkgreen', 'darkgreen', 'darkgreen', 'darkgreen']) - 0.86 ** 4 / (0.86 ** 4 + 0.14 ** 4)) < 1e-8,
            // 母が Vv なら、ダークグリーンの子は「Dd で V 無し」と「dd で V 1本」が同じ重み。どちらの並べ方でも同じ確率になり、証拠にならない
            'バイオレットかもしれないなら、ダークの証拠にしない' => abs($trans(['darkgreen', 'darkgreen'], 'vv', 'Vv') - 0.5) < 1e-8,
            // 父も母も Vv: グリーンは dd で V 無し（1/4）、ダークグリーンは Dd で V 無し（1/4）か dd で V 1本（1/2）
            '両親とも Vv' => abs($trans(['darkgreen'], 'Vv', 'Vv') - (0.86 * 0.25 + 0.14 * 0.5) / (0.86 * 0.25 + 0.14 * 0.5 + 0.14 * 0.25 + 0.86 * 0.5)) < 1e-8,
            '兄弟のダークグリーンも数える' => count($nest) === 2 && abs($nest[0]['probability'] - $nest[1]['probability']) < 1e-9 === false,
        ]);
    });
    $reg('Linkage phase: unknown loci, violet and rare alleles equal counting every genotype of the parents and mates', function () use ($bad) {
        // 数え方: 親と相手の、ありうる染色体の組（ダーク・パーブルーかZの3座位）とバイオレットの組を1つずつ置き、アレルの頻度の積 × 子の記録ができる確率を足す
        $loci = array_keys(AgapornisLoci::LOCI); $data = AgapornisLoci::genotypeData()['loci']; $U = AgapornisLoci::RECORD_UNKNOWN_LOCI; mt_srand(11);
        $rareOf = Closure::bind(function (GeneticsCalculator $c) { $c->rareAlleles = true; return $c; }, null, GeneticsCalculator::class);
        $wild = fn(string $l) => AgapornisLoci::wildAllele($l); $flip = fn(array $a) => $a[array_rand($a)];
        $geno = fn(string $l, array $two) => $data[$l]['byAlleles'][$two[0] . '|' . $two[1]] ?? $data[$l]['byAlleles'][$two[1] . '|' . $two[0]];
        // 見た目: グリーン系で、ダークとバイオレットのアレルを合わせて 0 本ならグリーン、1本ならダークグリーン（出典 pp.554-555）。Z の座位は、どの染色体でも変異なら出る
        $shade = fn(array $h, array $v) => count(array_diff(array_column($h, 'dark'), [$wild('dark')])) + count(array_diff($v, [$wild('violet')]));
        $worst = []; $n = $marked = 0; $dud = [];
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) for ($t = 0; $t < 70; $t++) {
            $gl = $cfg['loci']; $isZ = $group === 'Z_linked'; $names = []; foreach ($gl as $l) $names[$l] = array_map('strval', array_keys(AgapornisLoci::LOCI[$l]['alleles']));
            $vNames = array_map('strval', array_keys(AgapornisLoci::LOCI['violet']['alleles'])); $memo = [];
            $gam = function (array $p) use ($group, &$memo) { if ($p[1] === null) return [[$p[0], 1.0]]; return $memo[json_encode($p)] ??= array_map(fn($k, $w) => [GametesGenerator::keyToHaplotype($group, $k), $w], array_keys($g = GametesGenerator::gametes($p[0], $p[1])), $g); };
            $draw = function (array $p) use ($gam) { $r = mt_rand() / mt_getrandmax(); foreach ($gam($p) as [$h, $w]) if (($r -= $w) <= 0) break; return $h; };
            $hap = fn() => array_map(fn($a) => mt_rand(0, 2) ? $a[0] : $flip($a), array_map(fn($l) => array_merge([$wild($l)], array_values(array_diff($names[$l], [$wild($l)]))), array_combine($gl, $gl)));
            // 対象 x（父 s・母 d・兄弟 b）と、相手 m との子 k・j。x は連鎖する2座位以上がヘテロ
            for ($ok = false; !$ok;) {
                $of = []; foreach (['s', 'd', 'm'] as $who) $of[$who] = [[$hap(), $isZ && $who !== 's' ? null : $hap()], $isZ ? [$vNames[0], $vNames[0]] : [$flip($vNames), mt_rand(0, 2) ? $wild('violet') : $flip($vNames)]];
                foreach (['x' => ['s', 'd'], 'b' => ['s', 'd'], 'k' => ['x', 'm'], 'j' => ['x', 'm']] as $who => [$f, $m]) $of[$who] = [[$draw($of[$f][0]), $isZ && in_array($who, ['b', 'k'], true) ? null : $draw($of[$m][0])], [$flip($of[$f][1]), $flip($of[$m][1])]];
                $ok = count(array_filter($gl, fn($l) => $of['x'][0][0][$l] !== $of['x'][0][1][$l])) > 1;
            }
            // 記録: 羽色で読める見た目の個体は「不明の座位＋羽色」、ほかは値だけ。x の連鎖する座位は書いてある
            $rec = $fits = [];
            foreach ($of as $who => [$h, $v]) {
                $sex = $isZ && $h[1] === null || in_array($who, ['d', 'm'], true) ? 'female' : 'male'; $h2 = array_filter($h); $tone = $isZ ? 0 : $shade($h2, $v);
                $plain = $isZ ? !array_filter($gl, fn($l) => !in_array($wild($l), array_column($h2, $l), true)) : in_array($wild('parblue'), array_column($h2, 'parblue'), true) && $tone < 2;
                $g = array_combine($loci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, $sex), $loci)); $open = [];
                foreach ($gl as $l) $g[$l] = $h[1] === null ? $data[$l]['byAlleles'][$h[0][$l] . '|W'] : $geno($l, [$h[0][$l], $h[1][$l]]);
                if (!$isZ) $g['violet'] = $geno('violet', $v);
                $colour = $plain ? ($tone ? 'darkgreen' : 'green') : null;
                if ($who !== 'x') foreach ($gl as $l) if ($plain && mt_rand(0, 1)) $open[] = $l;
                if (!$isZ && mt_rand(0, 1)) $open[] = 'violet';
                // ルチノー: ダークもバイオレットも見えない（不明なら、どれでもよい）
                if ($pale = !$isZ && $who !== 'x' && in_array($wild('parblue'), array_column($h2, 'parblue'), true) && !mt_rand(0, 3)) { $colour = 'lutino'; $g['ino'] = AgapornisLoci::genotypeData()['byColor']['lutino'][$sex]['ino']; if (mt_rand(0, 1)) $open[] = 'dark'; $open = array_values(array_unique($open)); }
                if ($colour === null) $open = [];   // 羽色の無い記録は、不明の座位があると読めない（証拠にしない）
                $true = $g; foreach ($open as $l) $g[$l] = AgapornisLoci::wildGenotype($l, $sex);
                $rec[$who] = ['sex' => $sex, 'phenotype' => $colour === null ? [] : ['baseColor' => $colour], 'genotype' => $g + [$U => $open]];
                $fits[$who] = function (array $q, array $w) use ($gl, $isZ, $open, $h2, $v, $colour, $tone, $shade, $wild, $pale): bool {
                    $q = array_filter($q); $pair = function (array $a) { sort($a); return $a; };
                    foreach ($gl as $l) if (!in_array($l, $open, true) ? $pair(array_column($q, $l)) !== $pair(array_column($h2, $l)) : $l !== 'dark' && !in_array($wild($l), array_column($q, $l), true)) return false;
                    if ($isZ) return true;
                    if (!in_array('violet', $open, true) && $pair($w) !== $pair($v)) return false;
                    return $colour === null || $pale || $shade($q, $w) === $tone;
                };
            }
            $mask = $t % 7; $sire = in_array($mask, [0, 1, 2, 3], true) ? $rec['s'] : null; $dam = in_array($mask, [0, 1, 4, 5], true) ? $rec['d'] : null; $mate = $t % 3 ? $rec['m'] : null;
            $young = $mask === 1 ? [] : array_map(fn($k) => ['bird' => $rec[$k], 'mate' => $mate, 'mateKey' => 'm'], ['k', 'j']); $nest = $sire || $dam ? [$rec['b']] : [];
            $score = [];
            foreach (['equal', 'rare'] as $how) {
                $freq = []; foreach ([...$gl, 'violet'] as $l) $freq[$l] = $how === 'rare' ? AgapornisLoci::rareAlleleFrequencies($l) : array_fill_keys(array_map('strval', array_keys(AgapornisLoci::LOCI[$l]['alleles'])), 1.0);
                $haps = [[[], 1.0]]; foreach ($gl as $l) $haps = array_merge(...array_map(fn($x) => array_map(fn($a) => [$x[0] + [$l => $a], $x[1] * $freq[$l][$a]], $names[$l]), $haps));
                $vs = $isZ ? [[[$wild('violet'), $wild('violet')], 1.0]] : array_merge(...array_map(fn($a) => array_map(fn($b) => [[$a, $b], $freq['violet'][$a] * $freq['violet'][$b]], $vNames), $vNames));
                // 1羽の、ありうる [染色体の組, バイオレットの組, 重み]
                $all = function (string $who, bool $known) use ($haps, $vs, $fits, $isZ) {
                    $out = [];
                    foreach ($haps as [$a, $wa]) foreach ($isZ && $who !== 's' && $who !== 'x' ? [[null, 1.0]] : $haps as [$b, $wb]) foreach ($vs as [$v, $wv]) if (!$known || $fits[$who]([$a, $b], $v)) $out[] = [[$a, $b], $v, $wa * $wb * $wv];
                    return $out;
                };
                $born = function (array $f, array $m, string $kid) use ($gam, $fits, $rec, $isZ): float {
                    $p = 0.0; $girl = $isZ && $rec[$kid]['sex'] === 'female';
                    foreach ($gam($f[0]) as [$x, $w]) foreach ($girl ? [[null, 1.0]] : $gam($m[0]) as [$y, $u]) foreach ($f[1] as $a) foreach ($m[1] as $b) if ($fits[$kid]([$x, $y], [$a, $b])) $p += $w * $u / 4;
                    return $p;
                };
                $mates = $young ? $all('m', $mate !== null) : []; $score[$how] = [];
                if ($sire || $dam) { $pairs = []; foreach ($all('s', (bool)$sire) as $f) foreach ($all('d', (bool)$dam) as $m) if (($w = $f[2] * $m[2] * $born($f, $m, 'b')) > 0) $pairs[] = [$f, $m, $w]; }
                foreach ($all('x', true) as $x) {
                    $up = $x[2];
                    if ($sire || $dam) { $up = 0.0; foreach ($pairs as [$f, $m, $w]) foreach ($gam($f[0]) as [$h, $p]) if ($h == $x[0][0]) foreach ($gam($m[0]) as [$o, $q]) if ($o == $x[0][1]) $up += $w * $p * $q * count(array_keys($f[1], $x[1][0], true)) * count(array_keys($m[1], $x[1][1], true)); }
                    if ($up <= 0) continue;
                    if ($young) $up *= array_sum(array_map(fn($m) => $m[2] * $born($x, $m, 'k') * $born($x, $m, 'j'), $mates));
                    $k = GeneticsCalculator::phaseLabel($x[0]); $score[$how][$k] = ($score[$how][$k] ?? 0) + $up;
                }
            }
            $share = fn(string $how, string $k) => ($score[$how][$k] ?? 0) / array_sum($score[$how]);
            $ask = fn(GeneticsCalculator $c) => $c->phasePosterior(...kinOf($rec['x'], $sire, $dam, $young, $nest))[$group] ?? null; $equal = $ask(new GeneticsCalculator()); $rare = $ask($rareOf(new GeneticsCalculator()));
            if ($equal === null) { $dud[] = "$group $t"; continue; }
            $n++; $moved = 0.0;
            foreach (['equal' => $equal, 'rare' => $rare] as $how => $got) foreach ($got['arrangements'] as $a) if (($gap = abs($a['probability'] - $share($how, $a['label']))) > ($worst["$group $how"][0] ?? -1)) $worst["$group $how"] = [$gap, $t];
            foreach ($equal['arrangements'] as $a) $moved = max($moved, 100 * abs($share('equal', $a['label']) - $share('rare', $a['label'])));
            $marked += $moved > AgapornisLoci::PRIOR_SENSITIVE_POINTS;
            if (abs($moved - AgapornisLoci::PRIOR_SENSITIVE_POINTS) > 1e-6 && ($moved > AgapornisLoci::PRIOR_SENSITIVE_POINTS) !== !empty($equal['priorSensitive'])) $dud[] = "印 $group $t";
        }
        return $bad(["数えた家系: $n" => $n > 100, "頻度の仮定で変わる家系: $marked" => $marked > 5, '答えないか、印の違う家系: ' . implode(',', array_slice($dud, 0, 5)) => !$dud,
            '差: ' . json_encode($worst) => count($worst) === 4 && max(array_column($worst, 0)) < 1e-9]);
    });
    // 画面の羽色の表の上限は COLOUR_LIMIT の1つ。遺伝子型の組が少なくても、羽色が多ければ省いて、そう言う（以前は遺伝子型の組が2万通り以下なら羽色を全部出し、
    // 9,216 行で 128MB を使い切って画面も CSV も出なかった）。見た目の同じもう一方の色が生まれるかは、表から省いた色も数える（以前は省いたあとの表で探し、知らせが抜けた）
    $reg('Colour table: one limit for the page, and a lookalike colour is named even when it is too rare to be listed', function () use ($bad) {
        $c = new GeneticsCalculator(); $limit = (new ReflectionClassConstant('GeneticsCalculator', 'COLOUR_LIMIT'))->getValue();
        $page = $c->calculateOffspring(['f_dark' => 'Dd', 'f_parblue' => '+aq', 'f_violet' => 'Vv', 'f_pale_headed' => '+ph', 'f_fallow_pale' => '+flp', 'f_fallow_bronze' => '+flb', 'f_pied_rec' => '+pi', 'f_dilute' => '+dil',
            'f_orangeface' => '+of', 'f_pied_dom' => 'Pi+', 'f_edged' => '+Ed', 'm_parblue' => 'aqaq', 'm_violet' => 'Vv', 'm_pale_headed' => '+ph', 'm_fallow_pale' => 'flpflp', 'm_fallow_bronze' => 'flbflb', 'm_pied_rec' => 'pipi',
            'm_dilute' => 'dildil', 'm_orangeface' => 'ofof', 'm_edged' => 'EdEd', 'offspring_records' => 1]);
        // ♂ Dd・Vv × ♀ Dd・vv（父の交配を写した側に、ほかの9座位のヘテロ）: 全部を出した表と、同じ行を比べる
        $more = []; foreach (['pale_headed', 'fallow_pale', 'fallow_bronze', 'pied_rec', 'dilute', 'orangeface', 'pied_dom', 'edged'] as $l) foreach (['f', 'm'] as $side) $more["{$side}_$l"] = current(array_filter(array_map('strval', array_keys(AgapornisLoci::genotypeData()['loci'][$l]['genotypes'])), fn($g) => count(array_unique(AgapornisLoci::allelesOf($l, $g))) === 2));
        $in = ['f_dark' => 'Dd', 'f_violet' => 'Vv', 'm_dark' => 'Dd'] + $more; $by = function (array $r): array { $o = []; foreach ($r['phenotype'] as $x) $o[$x['name']['en'] . $x['sex']] = [$x['twin'] ?? null, $x['record']]; return $o; };
        $cut = $c->calculateOffspring($in + ['offspring_records' => 1]); $shown = $by($cut); $n = [count($page['phenotype']), count($cut['phenotype'])]; unset($page['phenotype'], $cut['phenotype']);
        $full = $by($c->calculateOffspring($in + ['offspring_records' => 1, 'no_filter' => 1])); $off = array_filter(array_keys($shown), fn($k) => $shown[$k] != $full[$k]);
        return $bad(["羽色が {$limit} を超えたら省いて、割合を言う: " . json_encode([$n[0], $page['omitted'] ?? null]) => $n[0] < 9216 && ($page['omitted']['phenotypeProbability'] ?? 0) > 0,
            '省いた表の行の、もう一方の色と記録の下書きは、全部を出した表と同じ。違う行: ' . count($off) . '/' . $n[1] => !$off && $n[1] < count($full) && count(array_filter(array_column($shown, 0))) > 0]);
    });
    // 先祖の不明な親: 「最大」と書く値を、不明な父どうし・不明な母どうしの、ありうるまとめ方（食い違わないもの）の全部で、別に書いた計算の最大と照らす。
    // 以前は両側から1羽ずつの1組だけを同じ1羽と置いていて、祖父母4羽の母がみな不明な組で、12.5% になりうるのに何も言わなかった
    $reg('PairEvaluator: "at most" for unknown ancestors is the maximum over every way they could be the same birds', function () use ($bad) {
        $phi = function (array $up, string $a, string $b) use (&$phi): float {   // 血縁係数を定義どおりに（世代の深いほうの親へ下りる）
            $deep = function (string $x) use (&$deep, $up): int { $d = 0; foreach ($up[$x] ?? [] as $p) if ($p !== null) $d = max($d, 1 + $deep($p)); return $d; };
            if ($a === $b) { [$s, $d] = $up[$a] ?? [null, null]; return 0.5 * (1 + ($s !== null && $d !== null ? $phi($up, $s, $d) : 0)); }
            if ($deep($a) < $deep($b)) [$a, $b] = [$b, $a];
            $sum = 0.0; foreach ($up[$a] ?? [] as $p) if ($p !== null) $sum += $phi($up, $p, $b) / 2;
            return $sum;
        };
        $ways = function (array $list) use (&$ways): array {   // 集合の分け方の全部
            if (!$list) return [[]];
            $x = array_pop($list); $out = [];
            foreach ($ways($list) as $w) { $out[] = [...$w, [$x]]; foreach ($w as $i => $g) { $v = $w; $v[$i][] = $x; $out[] = $v; } }
            return $out;
        };
        mt_srand(20261231); $off = []; $n = $said = 0;
        while ($n < 60) {
            // 2羽の父母と、その父母（祖父母）まで。片方の親を、ときどき不明にする。祖父母は、ときどき同じ1羽
            $up = ['a' => ['s', 'd'], 'b' => ['t', 'e']]; foreach (['s', 'd', 't', 'e'] as $x) $up[$x] = ["$x-m" . mt_rand(0, 1) * mt_rand(0, 1), "$x-f"];
            foreach (['s', 't'] as $x) if (mt_rand(0, 3) === 0) $up[$x][0] = 'same-m';
            foreach (['s', 'd', 't', 'e'] as $x) if (mt_rand(0, 3)) $up[$x][mt_rand(0, 1)] = null;
            if (mt_rand(0, 2) === 0) $up['a'][mt_rand(0, 1)] = null;
            $birds = []; foreach ($up as $x => [$s, $d]) $birds[$x] = ['id' => $x, 'sex' => in_array($x, ['a', 's', 't'], true) ? 'male' : 'female', 'pedigree' => ['sire' => $s, 'dam' => $d]];
            $above = fn(string $x) => array_filter([$x, ...$up[$x]], fn($p) => isset($up[$p]));
            $free = [[], []]; foreach (array_unique([...$above('a'), ...$above('b')]) as $x) foreach ([0, 1] as $i) if ($up[$x][$i] === null) $free[$i][] = $x;
            $most = 0.0;
            foreach ($ways($free[0]) as $men) foreach ($ways($free[1]) as $hens) { $v = $up; foreach ([$men, $hens] as $i => $w) foreach ($w as $k => $g) foreach ($g as $x) $v[$x][$i] = "($i$k)"; $most = max($most, $phi($v, 'a', 'b')); }
            $at = (new PairEvaluator(array_values($birds)))->evaluate($birds['a'], $birds['b'], true); $n++;
            $now = $phi($up, 'a', 'b'); $want = $at['sharedParents'] || PairEvaluator::kinLevel($most) === PairEvaluator::kinLevel($now) ? null : $most;
            if ($at['ancestorF'] !== null) $said++;
            if (abs($at['f'] - $now) > 1e-12 || ($at['ancestorF'] === null) !== ($want === null) || abs($at['ancestorF'] - $want) > 1e-12) $off[] = json_encode([$up, $at['ancestorF'], $want]);
        }
        $bird = fn(string $id, string $sex, array $p) => ['id' => $id, 'sex' => $sex, 'pedigree' => $p];
        $four = [$bird('a', 'male', ['sire' => 'p1', 'dam' => 'p2']), $bird('b', 'female', ['sire' => 'p3', 'dam' => 'p4'])]; foreach ([1, 2, 3, 4] as $i) $four[] = $bird("p$i", $i % 2 ? 'male' : 'female', ['sire' => "s$i"]);
        // 名前の分からない母の、そのまた母が食い違って書いてある2組（g と h）: 同じ組の中だけでまとまる
        $split = $four; foreach ([1 => 'g', 2 => 'h', 3 => 'g', 4 => 'h'] as $i => $g) $split[$i + 1]['pedigree']['dam_dam'] = $g;
        $f = fn(array $all) => (new PairEvaluator(eachBird($all)))->evaluate($all[0], $all[1], true)['ancestorF'];
        return $bad(['総当たりと違う組: ' . implode(' / ', array_slice($off, 0, 3)) => !$off, "知らせの出る組も出ない組も試した: $said/$n" => $said > 10 && $said < $n - 10,
            '祖父母4羽の母がみな不明: 同じ1羽なら 1/8' => $f($four) === 0.125, '母の母が2通りに食い違えば、2羽に分かれる（1/16）。その2羽の父も不明なので、同じ1羽なら半きょうだい（+1/64）: ' . json_encode($f($split)) => $f($split) === 0.078125]);
    });
    // 計画の断りは、最後の世代の2羽（残した子か、手持ちの1羽）についても言う: その子を登録して同じ組を評価したときの断りが、計画の答えに入っている。
    // 以前は画面に並べた組だけを見ていて、子を手持ちの個体に掛ける計画で、父母の記録の無い相手を「血縁を確かめた 0%」と見せた
    $reg('BreedingPlan: what the last pair rests on is said in the plan, as it is once the chicks are registered', function () use ($bad) {
        $loci = array_keys(AgapornisLoci::LOCI); $U = AgapornisLoci::RECORD_UNKNOWN_LOCI; mt_srand(20261231); $off = []; $seen = ['bird' => 0, 'pair' => 0, 'unsure' => 0, 'sure' => 0];
        $make = function (string $id, string $sex, array $g, array $p) use ($U): array { $g = AgapornisLoci::overlay($sex, $g); return ['id' => $id, 'sex' => $sex, 'genotype' => $g + [$U => []], 'observed' => ['baseColor' => AgapornisLoci::findColorKey($g) ?? ''], 'pedigree' => $p]; };
        for ($n = 0; $n < 240; $n++) {
            $birds = []; $ped = fn(int $i): array => [[], ['sire' => "s$i"], ['sire' => 's0', 'dam' => "d$i"], ['sire' => 'gs', 'dam' => 'gd']][mt_rand(0, 11)] ?? ['sire' => "s$i", 'dam' => "d$i"];
            foreach (range(1, mt_rand(3, 5)) as $i) { $sex = $i === 1 || mt_rand(0, 2) === 0 ? 'male' : 'female'; $birds[] = $make((string)$i, $sex, mt_rand(0, 1) ? ['cinnamon' => $sex === 'male' ? 'cincin' : 'cinW'] : [], $ped($i)); }
            foreach (['gs' => ['sire' => 'x'], 'gd' => ['dam' => 'y']] as $id => $p) $birds[] = $make($id, $id === 'gs' ? 'male' : 'female', [], $p);
            $plan = Api::answer(['action' => 'plan', 'birds' => $birds, 'targetKey' => 'cinnamon_green']);
            if (empty($plan['finalParents']) || $plan['oneGeneration']) continue;
            $by = array_column($birds, null, 'id'); $all = $birds; $pair = []; $of = [];
            foreach ($plan['finalParents'] as $sex => $x) {
                $seen[isset($x['bird']) ? 'bird' : 'pair']++;
                if (isset($x['bird'])) { $pair[$sex] = $by[$x['bird']]; $of[$sex] = $x['bird']; continue; }
                $q = $plan['pairs'][$x['pair'] - 1]; $all[] = $pair[$sex] = ['id' => "kid-$sex", 'sex' => $sex, 'genotype' => [$U => $loci], 'observed' => [], 'pedigree' => ['sire' => $q['male'], 'dam' => $q['female']]];
            }
            $e = Api::answer(['action' => 'pair', 'plan' => true, 'sire' => $pair['male'], 'dam' => $pair['female'], 'birds' => $all]);
            $seen[$plan['kinUnsure'] === null ? 'sure' : 'unsure']++; $miss = [];
            foreach (['unrecorded', 'halfRecorded'] as $k) foreach ($e[$k] as $side) if (!in_array($of[['sire' => 'male', 'dam' => 'female'][$side]] ?? '', $plan[$k], true)) $miss[] = "$k $side";
            if (abs($e['f'] - $plan['finalF']) > 1e-12) $miss[] = 'f';
            if ($e['ancestorF'] !== null && ($plan['ancestorF'] ?? 0) < $e['ancestorF'] - 1e-12) $miss[] = 'ancestorF';
            if ($plan['kinUnsure'] === null && PairEvaluator::kinUnsure($e) !== null) $miss[] = 'kinUnsure';
            if ($miss) $off[] = implode(',', $miss);
        }
        $m = $make('1', 'male', [], ['sire' => 's1', 'dam' => 'd1']); $w = $make('2', 'female', ['cinnamon' => 'cinW'], ['sire' => 's2', 'dam' => 'd2']); $idle = $make('9', 'male', [], []);
        $say = fn(array $all) => Api::answer(['action' => 'plan', 'birds' => $all, 'targetKey' => 'cinnamon_green']); $known = $make('3', 'female', [], ['sire' => 's3', 'dam' => 'd3']);
        return $bad(['登録してからの断りが計画に無い: ' . implode(' / ', array_slice($off, 0, 4)) . ' (' . count($off) . ')' => !$off, '両方の形・両方の答えを試した: ' . json_encode($seen) => min($seen) >= 5,
            '手持ちの相手の父母が無ければ、確かめたと言わない' => ($a = $say([$m, $w, $make('3', 'female', [], [])]))['unrecorded'] === ['3'] && $a['kinUnsure'] === 'no_record' && isset($a['finalParents']['female']['bird']),
            '最後の2羽と関係の無い、組に出しただけの個体では決めない' => ($b = $say([$m, $w, $known, $idle]))['kinUnsure'] === null && in_array('9', array_column($b['pairs'], 'male'), true)]);
    });
    // 同じ1羽の2つの記録を合わせた答えは、記録の順によらない。見た目の記録には「見た目に出ていないと確かめた座位」も入る（以前は後の記録のものを捨てた）
    $reg('One bird recorded twice: what was seen is kept, whichever record comes first', function () use ($bad) {
        $loci = array_keys(AgapornisLoci::LOCI); $U = AgapornisLoci::RECORD_UNKNOWN_LOCI; $calc = new GeneticsCalculator();
        $blank = ['sex' => 'male', 'genotype' => [$U => $loci], 'observed' => []]; $seen = ['sex' => 'male', 'genotype' => [$U => $loci, AgapornisLoci::RECORD_UNSEEN_LOCI => $loci], 'observed' => []];
        $green = ['observed' => ['baseColor' => 'green']] + $blank; $off = [];
        $read = fn(array $a, array $b) => $calc->readRecord(['phenotype' => ($m = GeneticsCalculator::mergeRecords($a, $b))['observed']] + $m, 'male')['can'] ?? null;
        foreach (['確かめた座位' => $seen, '羽色' => $green] as $name => $r) if ($read($blank, $r) != $read($r, $blank) || $read($blank, $r) != $read($r, $r)) $off[] = $name;
        return $bad(['順で変わる記録: ' . implode('・', $off) => !$off, '確かめた座位は、読みを絞る' => $read($seen, $seen) != $read($blank, $blank)]);
    });
    $reg('外からの問い: 知っている欄のどれに読めない値を入れても断り、知らない欄・組の欄・計算の中だけの切り替えは受け取らない', function () use ($bad) {
        $ask = fn(array $more) => (new GeneticsCalculator())->ofRequest($more + ['f_mode' => 'genotype', 'm_mode' => 'genotype'], 'phenotype_only');
        $codes = fn(array $more) => array_column($ask($more)['errors'] ?? [], 'code');
        $groups = []; foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) array_push($groups, $group, $cfg['flag']);
        $quiet = array_filter([...array_keys(AgapornisLoci::LOCI), ...array_column(AgapornisLoci::LINKAGE_GROUPS, 'phase'), GeneticsCalculator::PARENT_MODE], fn($k) => !$codes(["f_$k" => 'zz']));
        $taken = array_filter([...$groups, ...array_values(GeneticsCalculator::PARENT_RECORD), 'nosuch'], fn($k) => !in_array('unknown_field', $codes(["m_$k" => '1']), true) && !str_starts_with($k, 'db_'));
        $inner = (new GeneticsCalculator())->calculateOffspring(['f_mode' => 'genotype', 'm_mode' => 'genotype', 'f_Z_linked' => array_fill_keys(['Z1', 'Z2'], array_combine($z = AgapornisLoci::LINKAGE_GROUPS['Z_linked']['loci'], array_map(fn($l) => AgapornisLoci::wildAllele($l), $z)))]);
        return $bad(['読めない値を黙って読む欄: ' . implode('・', $quiet) => !$quiet, '受け取る組の欄: ' . implode('・', $taken) => !$taken, 'ふつうの問いは答える' => !$codes([]), 'PHP の中からの組の欄は受け取る' => empty($inner['errors']),
            '外からの切り替えは捨てる' => !isset($ask(['no_filter' => 1, 'offspring_records' => 1])['phenotype'][0]['record'])]);
    });
    $reg('紛れる2通りの読み方の重みは、先祖の分からない個体がその遺伝子型である割合の比（交配・相・家族の推定で同じ）', function () use ($bad) {
        $loci = array_keys(AgapornisLoci::LOCI); $off = []; $n = 0;
        foreach (AgapornisLoci::colours() as $key => $_) {
            $twin = AgapornisLoci::violetLookalike(['baseColor' => $key]); if ($twin === null) continue;
            $n++; $own = AgapornisLoci::lookGenotype(['baseColor' => $key]); $alone = [];
            // 家族の居ない1羽の推定
            foreach ((new FamilyEstimatorV3())->estimate(['sire' => ['sex' => 'male', 'phenotype' => ['baseColor' => $key], 'genotype' => [AgapornisLoci::RECORD_UNKNOWN_LOCI => $loci]]], 'sire')['loci'] as $r) if ($r['locusKey'] === 'dark') foreach ($r['candidates'] as $c) $alone[$c['genotype']] = $c['percent'] ?? $c['probability'] * 100;
            // 交配: ダークの無い母との子の、ダーク1因子の割合の2倍が、「父はダーク1因子」の読みの重み
            $cross = (new GeneticsCalculator())->calculateOffspring(['f_mode' => 'phenotype', 'f_baseColor' => $key, 'm_mode' => 'genotype', 'no_filter' => 1]); $one = 0.0;
            foreach ($cross['genotype'] as $g) if (str_contains($g['genotype']['autosomal_1'], 'D')) $one += $g['probability'];
            if (abs((float)($alone['Dd'] ?? -1) - 200 * $one) > 0.06) $off[] = "$key " . json_encode([$alone, 200 * $one]);
        }
        return $bad(["違う羽色（$n 色）: " . implode(' / ', array_slice($off, 0, 4)) => !$off && $n > 3]);
    });
    $reg('連鎖する組の、分からない座位が1つでも、同じ組の決まった座位が手がかりになりうるなら「正確」と言わない', function () use ($bad) {
        $loci = array_keys(AgapornisLoci::LOCI); $b = fn(string $sex, array $g, array $open = []) => ['sex' => $sex, 'phenotype' => [], 'genotype' => $g + array_combine($loci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, $sex), $loci)) + [AgapornisLoci::RECORD_UNKNOWN_LOCI => $open]];
        // 父は必ず cis（祖父 DD aqaq・祖母 dd ++）。子のダークが分かれば、パーブルーは 86 : 14。座位ごとの推定は 50 : 50 と答えるので、「正確」ではない
        $exact = fn(string $dark, string $of) => (new FamilyEstimatorV3())->estimate(['sire_sire' => $b('male', ['dark' => 'DD', 'parblue' => 'aqaq']), 'sire_dam' => $b('female', []),
            'sire' => $b('male', ['dark' => $dark, 'parblue' => '+aq']), 'dam' => $b('female', []), 'offspring' => [$b('male', [], [$of])]], 'offspring_0')['confidence']['allLociExact'];
        return $bad(['父がダーク1因子' => $exact('Dd', 'parblue') === false, '父がどちらの組でもヘテロでない座位' => $exact('Dd', 'dilute') === true]);
    });
    // 血縁の輪がある家族（近親の組）: 相手の並べ方は対象の並べ方と独立ではない。全員の染色体の組を、この試験の中で別に書いた総当たりで数えて照らす。
    // 以前は独立として掛けていて、1つ目の家族で 95.1% が 86.0%、2つ目では向きが逆になっていた（38.4% が 58.3%）
    // 相の分からない2羽に共通の子が居ると、2羽の並べ方は独立でない。1羽ずつの確率を掛けていて、次の子の確率が違っていた（15巡目 5-1）
    $reg('Linkage phase: two parents of unknown phase with chicks together are weighted as a pair, in the cross and in the plan', function () use ($bad) {
        $U = AgapornisLoci::RECORD_UNKNOWN_LOCI; $calc = new GeneticsCalculator(); $h = ['dark' => 'Dd', 'parblue' => '+aq']; $swap = AgapornisLoci::rate('dark', 'parblue');
        $b = fn(string $id, string $sex, array $g, array $up = []) => ['id' => $id, 'sex' => $sex, 'genotype' => $g + AgapornisLoci::overlay($sex, []) + [$U => []], 'observed' => ['baseColor' => ''], 'pedigree' => $up];
        $flock = fn(array ...$kids) => [$b('s', 'male', $h), $b('d', 'female', $h), ...array_map(fn($g, $i) => $b("k$i", 'female', $g, ['sire' => 's', 'dam' => 'd']), $kids, array_keys($kids))];
        $ask = function (array $birds, string $id, ?string $mate) { return Api::answer(['action' => 'phases', 'id' => $id, 'mate' => $mate, 'birds' => $birds]); };
        $next = function (array $birds, bool $told = true) use ($ask, $calc) {
            [$s, $d] = [$ask($birds, 's', 'd'), $ask($birds, 'd', null)]; $out = $calc->calculateOffspring(['f_mode' => 'fromdb', 'm_mode' => 'fromdb', 'f_db_genotype' => json_encode($s['genotype']), 'm_db_genotype' => json_encode($d['genotype'])] + ($told && (array)$s['pair'] ? [GeneticsCalculator::PAIR_PHASE => json_encode($s['pair'])] : []));
            $sum = ['codes' => array_values(array_unique(array_column($out['assumptions'] ?? $out['errors'], 'code')))];
            foreach ($out['genotype'] as $r) { $g = explode('/', $r['genotype']['autosomal_1']); $n = substr_count(implode($g), 'D') . substr_count(implode($g), 'aq'); $sum[$n] = ($sum[$n] ?? 0) + $r['probability']; }
            return $sum;
        };
        // 手計算: 1羽の配偶子は、親の並びのまま (1-r)/2、入れ替わり r/2。子が Dd +aq になる割合を、2羽の並べ方の組（同じ向き・違う向き）ごとに出す
        [$keep, $cross] = [(1 - $swap) / 2, $swap / 2]; [$alike, $apart] = [2 * $keep ** 2 + 2 * $cross ** 2, 4 * $keep * $cross];
        $want = fn(int $n) => ($alike ** $n * $alike + $apart ** $n * $apart) / ($alike ** $n + $apart ** $n); $off = [];
        foreach ([0, 1, 3] as $n) if (abs(($got = $next($flock(...array_fill(0, $n, $h)))['11']) - $want($n)) > 1e-9) $off[] = "$n: $got";
        $one = $flock($h); $plan = fn(array $birds) => (new BreedingPlan($birds, 'aqua'))->make()['pairs'][0]['percent'] ?? null; $said = $next($one);
        $blue = GeneticsCalculator::displayPercent(100 * ($alike * ($keep ** 2 + $cross ** 2) / 2 + $apart * $keep * $cross) / ($alike + $apart));   // 並べ方の組ごとの、d·aq を2本受け取る割合
        $broken = fn($text) => array_column($calc->calculateOffspring(['f_mode' => 'genotype', 'm_mode' => 'genotype', 'f_dark' => 'Dd', 'f_parblue' => '+aq', 'm_dark' => 'Dd', 'm_parblue' => '+aq', GeneticsCalculator::PAIR_PHASE => $text])['errors'] ?? [], 'code');
        $row = json_decode(json_encode($ask($one, 's', 'd')['pair']), true); $lost = $row; $lost['autosomal_1'][0][0]['dark'] = 'x';
        return $bad(['共通の子 0・1・3 羽のとき、次の子: ' . implode(' / ', $off) => !$off,
            '繁殖計画の確率も同じ: ' . json_encode([$plan($one), $blue]) => $plan($one) === $blue && $plan($flock()) !== $blue,
            '前提は、組のことを1度だけ言う' => $said['codes'] === ['phase_pair'] && $next($one, false)['codes'] === ['phase_unknown'],
            '子の居ない2羽は独立' => !(array)$ask($flock(), 's', 'd')['pair'] && !(array)$ask([...$flock(), $b('z', 'male', $h)], 'z', 'd')['pair'],
            '読めない組の重みは断る' => $broken('x') === ['pair_phase_unread'] && $broken('{"Z_linked":[]}') === ['pair_phase_unread'] && $broken(json_encode($lost)) === ['pair_phase_unread'] && $broken(json_encode($row)) === []]);
    });
    // 推定する個体自身の「不明」の連鎖座位を数えず、67.0% と答えていた（15巡目 6-1）。書かれた割合を、自分の推定に使っていた（6-3）
    $reg('Linkage phase: unknown linked loci of the bird itself are counted, and written weights are nobody\'s evidence', function () use ($bad) {
        $U = AgapornisLoci::RECORD_UNKNOWN_LOCI; $W = AgapornisLoci::RECORD_PHASE_WEIGHTS; $up = ['sire' => 'f', 'dam' => 'm'];
        $b = fn(string $id, string $sex, array $g, array $open, string $look, array $line = []) => ['id' => $id, 'sex' => $sex, 'genotype' => $g + AgapornisLoci::overlay($sex, []) + [$U => $open], 'observed' => ['baseColor' => $look], 'pedigree' => $line];
        $birds = [$b('f', 'male', ['opaline' => '+op'], ['cinnamon', 'ino'], 'green'), $b('m', 'female', ['opaline' => 'opW'], [], 'opaline_green'),
            $b('k0', 'female', ['cinnamon' => 'cinW'], ['opaline'], '', $up), $b('k1', 'male', ['opaline' => '+op'], ['cinnamon'], 'green', $up), $b('k2', 'female', ['cinnamon' => 'cinW'], ['opaline'], 'cinnamon_green', $up)];
        $got = array_column((new KinPhases($birds))->posterior('f')['Z_linked']['arrangements'], 'percent', 'label');
        $trio = [$b('f', 'male', ['cinnamon' => '+cin', 'ino' => '+pld', 'opaline' => '+op'], [], ''), $b('m', 'female', ['cinnamon' => 'cinW', 'ino' => 'pldW'], [], ''),
            $b('k0', 'male', ['cinnamon' => 'cincin', 'ino' => 'pldpld'], [], '', $up), $b('k1', 'female', ['cinnamon' => 'cinW', 'opaline' => 'opW'], [], '', $up)];
        $told = (new KinPhases($trio))->genotype('f'); $again = $trio; $again[0]['genotype'] = $told;
        // 父の記録に書かれた割合（家族の記録から求めたもの）を、息子の証拠に数えると、同じ手がかりを2度数える
        $line = [$b('f', 'male', ['cinnamon' => '+cin', 'opaline' => '+op'], [], ''), $b('k', 'female', ['cinnamon' => 'cinW', 'opaline' => 'opW'], [], '', ['sire' => 'f']), $b('k2', 'male', ['cinnamon' => '+cin', 'opaline' => '+op'], [], '', ['sire' => 'f'])]; $twice = $line; $twice[0]['genotype'] = (new KinPhases($line))->genotype('f');
        $son = fn(array $of) => array_column((new KinPhases($of))->posterior('k2')['Z_linked']['arrangements'], 'percent', 'label');
        return $bad(['総当たりの 75.7%: ' . json_encode($got) => ($got['cin / op'] ?? null) === '75.7',
            '父に書かれた割合は、息子の証拠に数えない: ' . json_encode([$son($line), $son($twice)]) => count($twice[0]['genotype'][$W]['Z_linked'] ?? []) === 2 && $son($line) === $son($twice),
            '答えを記録に戻して聞いても、同じ' => count($told[$W]['Z_linked'] ?? []) === 4 && (new KinPhases($again))->genotype('f') == $told]);
    });
    // 15巡目で見つけた相の割れ: 自分に記録した相・関係の無い座位・孫・片親だけの半きょうだい・中身の無い番号・印の書いてある欄
    $reg('Linkage phase: the answer does not change with what tells nothing (the recorded phase of the bird itself, another chromosome, empty numbers, the place of the record)', function () use ($bad) {
        $U = AgapornisLoci::RECORD_UNKNOWN_LOCI; $h = ['dark' => 'Dd', 'parblue' => '+aq']; $W = AgapornisLoci::RECORD_PHASE_WEIGHTS;
        $b = fn(string $id, string $sex, array $g, array $up = [], array $open = []) => ['id' => $id, 'sex' => $sex, 'genotype' => $g + array_diff_key(AgapornisLoci::overlay($sex, []), array_flip($open)) + [$U => $open], 'observed' => ['baseColor' => ''], 'pedigree' => $up];
        $cis = fn(array $birds, string $id) => array_map(fn($a) => $a['percent'], (new KinPhases($birds))->posterior($id)['autosomal_1']['arrangements'] ?? []);
        // 1-1: 対象に記録した相
        $loop = fn(array $f, array $open = []) => [$b('f', 'male', $f, [], $open), $b('m', 'female', ['dark' => 'DD', 'parblue' => '+aq']), $b('d', 'female', $h, ['sire' => 'f', 'dam' => 'm']), $b('k', 'male', [], ['sire' => 'f', 'dam' => 'd'])];
        $phased = ['autosomal_1' => ['chr1' => ['dark' => 'D', 'parblue' => '+'], 'chr2' => ['dark' => 'd', 'parblue' => 'aq']], 'phase_known_autosomal_1' => true];
        $own = [$cis($loop($h), 'f'), $cis($loop($h + $phased), 'f'), $cis($loop($h + $phased, ['cinnamon']), 'f')];
        // 1-2: 別の染色体の組の値
        $side = fn(array $z) => $cis([$b('s', 'male', $z, [], ['dark', 'parblue']), $b('m', 'female', ['dark' => 'Dd', 'parblue' => '+tq']), $b('c', 'male', ['dark' => 'DD', 'parblue' => 'tqaq'], ['sire' => 's', 'dam' => 'm']), $b('t', 'male', $h, ['sire' => 's'])], 't');
        $far = [$side([]), $side(['ino' => '+ino', 'opaline' => '+op'])];
        // 1-3・5-4: 孫
        $line = fn(array $open) => $cis([$b('f', 'male', $h), $b('m', 'female', ['parblue' => '+aq'], [], $open), $b('c', 'male', $h, ['sire' => 'f', 'dam' => 'm'], $open),
            $b('g1', 'female', [], ['sire' => 'c', 'dam' => 'm']), $b('g2', 'female', ['dark' => 'Dd', 'parblue' => 'aqaq'], ['sire' => 'c', 'dam' => 'm']), $b('g3', 'female', [], ['sire' => 'c', 'dam' => 'm'])], 'f');
        $grand = [$line([]), $line(['cinnamon'])];
        // 5-2: 片親だけの半きょうだいに、中身の無い番号を書く
        $half = fn(array $dams) => $cis([['observed' => ['baseColor' => 'darkgreen']] + $b('f', 'male', [], [], ['dark', 'parblue']), $b('t', 'male', $h, ['sire' => 'f']), ...array_map(fn($i) => $b("k$i", 'male', ['dark' => 'DD'], ['sire' => 'f'] + ($dams ? ['dam' => $dams[$i]] : [])), [0, 1])], 't');
        $mates = [$half([]), $half(['x1', 'x2'])];
        // 5-3: 子の確定した相
        $told = $cis([$b('f', 'male', $h), $b('m', 'female', $h), $b('k', 'male', $h + ['autosomal_1' => ['chr1' => ['dark' => 'D', 'parblue' => 'aq'], 'chr2' => ['dark' => 'd', 'parblue' => '+']], 'phase_known_autosomal_1' => true], ['sire' => 'f', 'dam' => 'm'])], 'f');
        // 8-1: 家系図と登録
        $girls = array_map(fn($i) => $b("k$i", 'female', ['opaline' => 'opW'], ['sire' => 'f', 'dam' => 'm']), [0, 1]); $sire = $b('f', 'male', ['cinnamon' => '+cin', 'opaline' => '+op'], [], ['ino']); $dam = $b('m', 'female', [], [], array_keys(AgapornisLoci::LOCI));
        $bare = fn(array $x) => ['individual' => $x['id'], 'sex' => $x['sex'], 'genotype' => $x['genotype'], 'phenotype' => $x['observed']];
        $map = (new FamilyEstimatorV3())->estimate(['sire' => $bare($sire), 'dam' => $bare($dam), 'offspring' => array_map($bare, $girls)], 'sire')['linkage']; $flock = (new KinPhases([$sire, $dam, ...$girls]))->posterior('f')['Z_linked']['arrangements'];
        $both = [array_column(array_values(array_filter((array)$map, fn($g) => count($g['loci'] ?? []) !== 2 || !in_array('dark', $g['loci'], true)))[0]['arrangements'] ?? [], 'percent', 'label'), array_column($flock, 'percent', 'label')];
        // 15-2: 同じ1羽の2つの記録
        $one = ['sex' => 'male', 'genotype' => $h + $phased + AgapornisLoci::overlay('male', []) + [$U => []]]; $two = ['sex' => 'male', 'genotype' => $h + AgapornisLoci::overlay('male', []) + [$U => []]];
        $flag = fn(array $r) => [$r['genotype']['phase_known_autosomal_1'] ?? null, $r['genotype']['autosomal_1'] ?? null];
        // 15-5・15-6: 確率でしかないものを、確定・100% と書かない
        $many = fn(int $n) => (new KinPhases([$b('f', 'male', ['cinnamon' => '+cin', 'ino' => '+ino']), ...array_map(fn($i) => $b("k$i", 'female', ['ino' => 'inoW'], ['sire' => 'f']), range(1, $n))]))->posterior('f')['Z_linked'];
        $dil = (new FamilyEstimatorV3())->estimate(['sire' => $bare($b('f', 'male', [], [], ['dilute'])), 'dam' => $bare($b('m', 'female', ['dilute' => 'dildil'])), 'sire_sire' => $bare($b('ss', 'male', [])), 'sire_dam' => $bare($b('sd', 'female', ['dilute' => '+dil'])),
            'offspring' => array_map(fn($i) => $bare($b("k$i", 'male', ['dilute' => '+dil'])), range(1, AgapornisLoci::MAX_OFFSPRING))], 'sire');
        $left = array_values(array_filter($dil['loci'], fn($l) => $l['locusKey'] === 'dilute'))[0];
        return $bad(['自分に記録した相は、推定に数えない（95.1%）: ' . json_encode($own) => $own[0] === $own[1] && $own[0] === $own[2] && in_array('95.1', $own[0], true),
            '別の染色体の組の値で変わらない（72.8%）: ' . json_encode($far) => $far[0] === $far[1] && in_array('72.8', $far[0], true),
            '孫の記録を使い、関係の無い座位で変わらない（85.7%）: ' . json_encode($grand) => $grand[0] === $grand[1] && in_array('85.7', $grand[0], true),
            '中身の無い番号で変わらない（68.2%）: ' . json_encode($mates) => $mates[0] === $mates[1] && in_array('68.2', $mates[0], true),
            '子の確定した相を使う（86.0%）: ' . json_encode($told) => in_array('86.0', $told, true),
            '家系図と登録が同じ答え（82.2%）: ' . json_encode($both) => $both[0] == $both[1] && in_array('82.2', $both[0], true),
            '同じ1羽の記録の相は、どちらに書いてあっても同じ' => $flag(GeneticsCalculator::mergeRecords($one, $two)) === $flag(GeneticsCalculator::mergeRecords($two, $one)) && $flag(GeneticsCalculator::mergeRecords($two, $one))[0] === true,
            '娘が何羽でも、反対の並べ方がありうる間は確定と言わない' => !array_filter([1, 6, 30], fn($n) => !empty($many($n)['fixed'])),
            '子が上限の数でも、残る候補を消さない: ' . json_encode($left['candidates']) => count($left['candidates']) === 2]);
    });
    $reg('Records and answers of round 15: shapes, empty fields, words that are always true', function () use ($bad) {
        $U = AgapornisLoci::RECORD_UNKNOWN_LOCI; $all = array_keys(AgapornisLoci::LOCI);
        // 14-3・15-4: 記録のどの欄に読めない形を入れても、外して知らせる。書いてある座位の値は残る
        $silent = []; $good = ['ino' => '+ino', 'dark' => 'Dd'];
        foreach (GeneticsCalculator::recordFields() as $field) foreach (['x', 7, ['x'], [['violet']], ['x' => ['y' => 1]]] as $junk) {
            $r = Api::answer(['action' => 'records', 'items' => [['do' => 'import', 'bird' => ['sex' => 'male', 'genotype' => [$field => $junk] + $good + [$U => []], 'observed' => []]]]])['items'][0] ?? null;
            if (!$r || !$r['unreadable']) $silent[] = $field . '=' . json_encode($junk);
            foreach (array_diff_key($good, [$field => 1]) as $l => $v) if ((((array)$r['record']['genotype'])[$l] ?? null) !== $v) $silent[] = "$field: $l";
        }
        $kept = Api::answer(['action' => 'records', 'items' => [['do' => 'import', 'bird' => ['sex' => 'female', 'genotype' => ['Z_linked' => ['Z1' => ['cinnamon' => '+', 'ino' => 'ino', 'opaline' => '+'], 'Z2' => null], 'phase_known' => false] + AgapornisLoci::overlay('female', ['ino' => 'inoW']) + [$U => []], 'observed' => []]]]])['items'][0];
        // 14-6: 送った空の欄は、野生型と読まない
        $calc = new GeneticsCalculator(); $empty = [];
        foreach (['f', 'm'] as $p) foreach ($all as $l) if (array_column($calc->calculateOffspring(['f_mode' => 'genotype', 'm_mode' => 'genotype', "{$p}_$l" => ''])['errors'] ?? [], 'code') !== ['genotype_missing']) $empty[] = "$p $l";
        // 12-1・12-6: 性別不明で、もう見た目に出ている伴性の変異には、試し交配を言わない
        $odd = []; $n = 0;
        foreach (array_keys(AgapornisLoci::colours()) as $c) {
            $r = (new FamilyEstimatorV3())->estimate(['offspring' => [['sex' => 'unknown', 'phenotype' => ['baseColor' => $c], 'genotype' => []]]], AgapornisLoci::childPlace(0)); $by = array_column($r['loci'], 'candidates', 'locusKey');
            foreach ($r['testBreedings'] as $t) if (AgapornisLoci::isSexLinked($t['loci'][0])) { $n++; if (count(array_filter($by[$t['loci'][0]], fn($x) => count(AgapornisLoci::allelesOf($t['loci'][0], $x['genotype'])) === 2)) < 2) $odd[] = "$c {$t['loci'][0]}"; }
        }
        // 5-5・6-2: 近似値の印
        $wild = fn(string $sex, array $g = [], array $open = [], string $look = '') => ['sex' => $sex, 'phenotype' => ['baseColor' => $look], 'genotype' => $g + array_diff_key(AgapornisLoci::overlay($sex, []), array_flip($open)) + [$U => $open]];
        $exact = fn(array $map, string $at) => (new FamilyEstimatorV3())->estimate($map, $at)['confidence']['allLociExact'];
        $home = ['sire' => $wild('male', [], ['parblue'], 'green'), 'dam' => $wild('female'), 'offspring' => [$wild('male')]]; $blank = ['sex' => 'male', 'phenotype' => ['baseColor' => ''], 'genotype' => []];
        $marks = [$exact($home, 'sire'), $exact(['offspring' => [...$home['offspring'], $blank]] + $home, 'sire'), $exact($home + ['sire_sire' => $blank], 'sire'), $exact($home + ['dam_sire' => $blank], 'sire')];
        $sibs = $exact(['sire' => null, 'dam' => null, 'offspring' => [$wild('male', [], ['dark']), $wild('male', ['dark' => 'DD', 'parblue' => 'aqaq']), $wild('male', ['dark' => 'DD', 'parblue' => 'aqaq'])]], AgapornisLoci::childPlace(0));
        // 10-2: ダークが生まれない組の、バイオレット1因子の子
        $kids = $calc->calculateOffspring(['f_mode' => 'genotype', 'm_mode' => 'genotype', 'f_violet' => 'Vv', 'offspring_records' => true]); $open = array_filter($kids['phenotype'], fn($r) => $r['record']['unknown']);
        // 10-3: 幅の無い割合
        $two = fn(string $target) => (new BreedingPlan([['id' => 'a', 'sex' => 'male', 'genotype' => array_diff_key(AgapornisLoci::overlay('male', []), ['dark' => 1, 'violet' => 1]) + [$U => ['dark', 'violet']], 'observed' => ['baseColor' => 'darkgreen'], 'pedigree' => []],
            ['id' => 'b', 'sex' => 'female', 'genotype' => array_diff_key(AgapornisLoci::overlay('female', []), ['dark' => 1, 'violet' => 1]) + [$U => ['dark', 'violet']], 'observed' => ['baseColor' => 'olive'], 'pedigree' => []]], $target))->make()['pairs'][0] ?? null;
        $flat = $two('darkgreen');
        // 7-6: 2因子の目標の注意
        $notes = fn(string $target) => array_merge([], ...array_map(fn($p) => array_column($p['final_notes'] ?? [], 'key'), (new PathFinder())->findPath($target)['scenario']['phases'] ?? []));
        // 15-11・15-13
        $edges = array_filter(AgapornisLoci::HEALTH_RULES['inbreeding'], fn($e) => (float)AgapornisLoci::percentF($e) !== 100 * $e || (float)AgapornisLoci::percentF($e - 1 / 32768) >= 100 * $e);
        try { Api::answer(['action' => 'genotype', 'bird' => ['sex' => 'male', 'genotype' => [], 'observed' => ['baseColor' => ['aqua']]], 'values' => [], 'changed' => [], 'sex' => 'male']); $look = true; } catch (Throwable $e) { $look = $e->getMessage(); }
        return $bad(['読めない形を黙って捨てない・残さない: ' . implode(' ', array_slice($silent, 0, 5)) => !$silent, 'アプリが書いた記録（メスの Z2 は null）では知らせない' => $kept['unreadable'] === [],
            '空の欄: ' . implode(' ', array_slice($empty, 0, 4)) => !$empty, "伴性の試し交配 $n 件: " . implode(' ', array_slice($odd, 0, 4)) => $n > 0 && !$odd,
            '名前だけの個体を足しても、近似値の印は変わらない: ' . json_encode($marks) => $marks === [true, true, true, true], '空欄の父母がヘテロでありうるなら、近似値' => $sibs === false,
            'ダークの子が生まれない組では、バイオレットは決まる' => $kids['phenotype'] && !$open, '両端が同じ割合に、幅を書かない: ' . json_encode([$flat['percent'] ?? null, $flat['range'] ?? 0]) => $flat !== null && $flat['range'] === null,
            '2因子の目標だけに、2因子の注意: ' . json_encode([$notes('opaline_olive'), $notes('opaline_darkgreen')]) => in_array('pf_final_double', $notes('opaline_olive'), true) && $notes('opaline_darkgreen') === ['pf_final_note'],
            '境目に届かない近交係数を、境目と同じ数に書かない' => !$edges, "見た目の表の型: $look" => $look === true]);
    });
    // 1羽が、ある子の父でも母でもある記録（取り込んだ表の誤り）で、相の同時計算の表の列がずれ、計画と組の評価が例外で止まっていた。乱数の群れ 700 個で見つけた（2026-12-31）
    $reg('Linkage phase: a bird written as both father and mother of a chick stops nothing, and tables without a column multiply', function () use ($bad) {
        $U = AgapornisLoci::RECORD_UNKNOWN_LOCI; $calc = new GeneticsCalculator(); $said = null;
        $bird = fn(string $id, string $sex, array $g, array $up = []) => ['id' => $id, 'sex' => $sex, 'genotype' => array_diff_key($g, [$U => 1]) + array_diff_key(AgapornisLoci::overlay($sex, []), array_flip($g[$U] ?? [])) + [$U => $g[$U] ?? []], 'observed' => ['baseColor' => ''], 'pedigree' => $up, 'inbreedingGen' => 0];
        foreach (['unknown', 'male', 'female'] as $sex) foreach ([['ino' => '+pld', 'opaline' => '+op'], ['dark' => 'Dd', 'parblue' => '+aq']] as $het) {
            $flock = [$bird('p', $sex, [$U => ['parblue']], ['sire' => 'x']), $bird('a', 'male', $het, ['sire' => 'p', 'dam' => 'p']), $bird('b', 'female', [], ['sire' => 'p'])];
            try { foreach (['p', 'a', 'b'] as $id) (new KinPhases($flock))->posterior($id); (new PairEvaluator($flock))->evaluate($flock[1], $flock[2], true); (new BreedingPlan($flock, 'opaline_df_violet_turquoise'))->make(); }
            catch (Throwable $e) { $said ??= "$sex: " . $e->getMessage(); }
        }
        $times = inner(GeneticsCalculator::class, 'times'); $none = ['vars' => [], 'rows' => ['' => 1.0]]; $two = ['vars' => ['x'], 'rows' => ['aa' => 1.0, 'ab' => 0.5]];
        return $bad(["止まらない: $said" => $said === null,
            '列の無い表を掛けても、残りの表の列は変わらない' => $times($times($none, $two), $two) == ['vars' => ['x'], 'rows' => ['aa' => 1.0, 'ab' => 0.25]]]);
    });
    $reg('Linkage phase: in a family with a loop (inbreeding), or with a parent or mate of unknown loci, the estimate equals counting everyone together', function () use ($bad) {
        $loci = array_keys(AgapornisLoci::LOCI); $U = AgapornisLoci::RECORD_UNKNOWN_LOCI; $swap = AgapornisLoci::rate('dark', 'parblue');
        // [番号, 性別, ダーク, パーブルー, 父, 母]
        $families = [
            'father x daughter' => [['s', 'male', 'Dd', '+aq', null, null], ['d', 'female', 'DD', '+aq', null, null], ['m', 'female', 'Dd', '+aq', 's', 'd'], ['k', 'male', 'dd', '++', 's', 'm']],
            'father x daughter, a brother and four chicks' => [['s', 'male', 'Dd', '+aq', null, null], ['d', 'female', 'DD', '+aq', null, null], ['m', 'female', 'Dd', '+aq', 's', 'd'], ['x', 'male', 'Dd', '++', 's', 'd'],
                ['k1', 'male', 'DD', '+aq', 's', 'm'], ['k2', 'male', 'DD', '++', 's', 'm'], ['k3', 'male', 'Dd', '++', 's', 'm'], ['k4', 'male', 'Dd', '+aq', 's', 'm']],
            'brother x sister' => [['p', 'male', 'Dd', '+aq', null, null], ['q', 'female', 'Dd', '+aq', null, null], ['s', 'male', 'Dd', '+aq', 'p', 'q'], ['m', 'female', 'Dd', '+aq', 'p', 'q'], ['k', 'female', 'dd', '++', 's', 'm'], ['j', 'male', 'Dd', 'aqaq', 's', 'm']],
            'half-siblings' => [['p', 'male', 'Dd', '+aq', null, null], ['q', 'female', 'dd', '+aq', null, null], ['r', 'female', 'Dd', '++', null, null], ['s', 'male', 'Dd', '+aq', 'p', 'q'], ['m', 'female', 'Dd', '+aq', 'p', 'r'], ['k', 'female', 'DD', 'aqaq', 's', 'm']],
            // 分からない座位（null）のある相手・親の、ほかの家族の記録も、並べ方の証拠になる
            'a mate of unknown loci, with chicks of its own' => [['s', 'male', 'Dd', '+aq', null, null], ['m', 'female', 'dd', null, null, null], ['r', 'male', 'dd', 'aqaq', null, null], ['k', 'female', 'Dd', '+aq', 's', 'm'], ['h', 'female', 'dd', 'aqaq', 'r', 'm'], ['i', 'female', 'dd', 'aqaq', 'r', 'm']],
            'a father of unknown loci, with parents and another mate' => [['g', 'male', 'DD', 'aqaq', null, null], ['p', 'male', 'Dd', null, 'g', null], ['q', 'female', 'Dd', '+aq', null, null], ['r', 'female', 'dd', '++', null, null], ['s', 'male', 'Dd', '+aq', 'p', 'q'], ['h', 'female', 'Dd', '+aq', 'p', 'r']],
            'mother x son' => [['p', 'male', 'Dd', '++', null, null], ['m', 'female', 'Dd', '+aq', null, null], ['s', 'male', 'Dd', '+aq', 'p', 'm'], ['k', 'female', 'dd', '+aq', 's', 'm'], ['j', 'male', 'DD', '+aq', 's', 'm']],
        ];
        $gam = function (array $b) use ($swap): array {   // 染色体2本 → 配偶子（2文字）の割合
            $out = [];
            foreach ([[$b[0], (1 - $swap) / 2], [$b[1], (1 - $swap) / 2], [$b[0][0] . $b[1][1], $swap / 2], [$b[1][0] . $b[0][1], $swap / 2]] as [$h, $w]) $out[$h] = ($out[$h] ?? 0) + $w;
            return $out;
        };
        $any = fn(string $hap) => 1.0;   // 番号の無い親からは、どの染色体も同じ割合で来る
        $off = []; $told = [];
        foreach ($families as $name => $rows) {
            $ways = $score = [];
            foreach ($rows as [$id, , $dark, $blue]) {
                $all = [AgapornisLoci::wildAllele('parblue'), ...inner(AgapornisLoci::class, 'mutantAlleles')('parblue')];
                if ($blue === null) { foreach ([[0, 1], [1, 0]] as [$i, $j]) foreach ($all as $x) foreach ($all as $y) $ways[$id][$dark[$i] . $x[0] . $dark[$j] . $y[0]] = [$dark[$i] . $x[0], $dark[$j] . $y[0]]; continue; }
                $b = AgapornisLoci::splitGenotype('parblue', $blue);
                foreach ([[0, 1], [1, 0]] as [$i, $j]) foreach ([[0, 1], [1, 0]] as [$x, $y]) $ways[$id][$dark[$i] . $b[$x][0] . $dark[$j] . $b[$y][0]] = [$dark[$i] . $b[$x][0], $dark[$j] . $b[$y][0]];
            }
            $walk = function (int $n, array $as, float $w) use (&$walk, &$score, $rows, $ways, $gam, $any) {
                if ($n === count($rows)) { $k = in_array('Da', $as['s'], true) ? 'cis' : 'trans'; $score[$k] = ($score[$k] ?? 0) + $w; return; }
                [$id, , , , $sire, $dam] = $rows[$n];
                foreach ($ways[$id] as $way) if (($p = ($sire === null ? $any($way[0]) : $gam($as[$sire])[$way[0]] ?? 0) * ($dam === null ? $any($way[1]) : $gam($as[$dam])[$way[1]] ?? 0)) > 0) $walk($n + 1, [$id => $way] + $as, $w * $p);
            };
            $walk(0, [], 1.0);
            $birds = array_map(fn($r) => ['id' => $r[0], 'sex' => $r[1], 'observed' => [], 'pedigree' => ['sire' => $r[4], 'dam' => $r[5]],
                'genotype' => ['dark' => $r[2], 'parblue' => $r[3] ?? '++'] + array_combine($loci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, $r[1]), $loci)) + [$U => $r[3] === null ? ['parblue'] : []]], $rows);
            foreach ((new KinPhases($birds))->posterior('s')['autosomal_1']['arrangements'] as $a) {
                $k = array_filter($a['haps'], fn($h) => $h === ['dark' => 'D', 'parblue' => 'aq']) ? 'cis' : 'trans'; $told[$name][$k] = $a['percent'];
                if (abs($a['probability'] - ($score[$k] ?? 0) / array_sum($score)) > 1e-9) $off[] = "$name $k: {$a['percent']}";
            }
        }
        return $bad(['総当たりと違う家族: ' . implode(' / ', $off) => !$off,
            '手計算した2つの家族: ' . json_encode($told) => $told['father x daughter']['cis'] === '95.1' && $told['father x daughter, a brother and four chicks']['cis'] === '38.4',
        ]);
    });
    $reg('Linkage phase: every group, parent and record is handled on its own (nothing stops at the first one)', function () use ($bad) {
        $loci = array_keys(AgapornisLoci::LOCI); $U = AgapornisLoci::RECORD_UNKNOWN_LOCI; $W = AgapornisLoci::RECORD_PHASE_WEIGHTS;
        $b = fn(string $id, string $sex, array $g = [], array $kin = []) => ['id' => $id, 'sex' => $sex, 'observed' => [], 'pedigree' => $kin, 'genotype' => $g + array_combine($loci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, $sex), $loci)) + [$U => []]];
        $dark = ['dark' => 'Dd', 'parblue' => '+aq']; $z = ['cinnamon' => '+cin', 'ino' => '+ino']; $deep = ['dark' => 'DD', 'parblue' => 'aqaq']; $calc = new GeneticsCalculator();
        $of = fn(array $birds, string $id = 'x') => (new KinPhases($birds))->genotype($id); $open = fn(array $g, string $sex = 'male') => (new BirdRecord($b('x', $sex, $g)))->view()['phaseOpen'];
        $girls = fn(array ...$z) => array_merge([$b('x', 'male', $dark + ['cinnamon' => '+cin', 'ino' => '+ino']), $b('m', 'female', $deep)], array_map(fn($g, $i) => $b("k$i", 'female', $g + $deep, ['sire' => 'x', 'dam' => 'm']), $z, array_keys($z)));
        $both = ['cinnamon' => 'cinW', 'ino' => 'inoW']; $split = $of($girls($both, ['cinnamon' => 'cinW'])); $lean = $of($girls($both, $both));
        // Z の並べ方は選んで記録してあり、ダークとパーブルーは父母から決まる
        $chosen = AgapornisLoci::LINKAGE_GROUPS['Z_linked']['flag']; $x = $b('x', 'male', $dark + $z, ['sire' => 's', 'dam' => 'd']);
        $picked = (new BirdForm(['sex' => 'male', 'known' => array_diff_key($x['genotype'], [$U => 1]), 'unknown' => []]))->answer(['Z_linked' => 'cin·ino / +'], [], [])['genotype'];
        $home = [$b('s', 'male', $deep + ['cinnamon' => 'cincin', 'ino' => 'inoino']), $b('d', 'female')]; $told = $of([...$home, ['genotype' => $picked] + $x]); $sure = $of([...$home, $x]); $flagA = AgapornisLoci::LINKAGE_GROUPS['autosomal_1']['flag'];
        // たどるのは PHASE_KIN_REACH 段まで: x の父（s0）から、その父（s1）… と、決まっていない個体が続く。最後の個体の父の記録は読むが、その先は読まない
        $ways = function (int $n, array $far) use ($b, $dark, $of, $W) { $line = [$b('x', 'male', $dark, ['sire' => 's0'])]; for ($i = 0; $i < $n; $i++) $line[] = $b("s$i", 'male', $dark, ['sire' => 's' . ($i + 1)]); return $of([...$line, $b("s$n", 'male', $far)])[$W] ?? null; };
        $reach = AgapornisLoci::PHASE_KIN_REACH;
        // 子（$from が x）か兄弟（s）の先へ n 羽の決まっていない個体が続き、その先の1羽の記録を読むか
        $branch = function (int $n, string $from) use ($b, $dark, $of, $W): bool {
            $ask = function (array $far) use ($n, $from, $b, $dark, $of, $W) { $line = [$b('x', 'male', $dark, ['sire' => 's']), $b('s', 'male', $dark)]; for ($i = 0; $i <= $n; $i++) $line[] = $b("k$i", 'male', $i < $n ? $dark : $far, ['sire' => $i ? 'k' . ($i - 1) : $from]); return $of($line)[$W] ?? null; };
            return $ask(['dark' => 'DD', 'parblue' => 'aqaq']) !== $ask(['dark' => 'DD']);
        };
        // Z は記録どうしが合わない（父に無いオパーリンの娘）。ダークとパーブルーは、相手の記録が無いので、アレルの頻度の仮定で変わる
        $odd = $calc->phasePosterior(...kinOf($b('x', 'male', $dark + $z), null, null, [['bird' => $b('k', 'female', ['dark' => 'Dd', 'parblue' => 'aqaq', 'opaline' => 'opW'])]]));
        return $bad([
            '並べ方の分からない組: 2座位以上がヘテロのときだけ' => $open($dark) === ['autosomal_1'] && $open($dark + $z) === ['Z_linked', 'autosomal_1'] && $open(['dark' => 'Dd', 'cinnamon' => '+cin']) === [] && $open($deep) === [] && $open([]) === [],
            '並べ方の分からない組: メスの Z には無い' => $open($dark + ['cinnamon' => 'cinW', 'ino' => 'inoW'], 'female') === ['autosomal_1'],
            'Z の証拠が打ち消し合っても、もう一方の組は答える' => array_keys($split[$W] ?? []) === ['autosomal_1'],
            '両方の組に、並べ方の確率を入れる' => count($lean[$W] ?? []) === 2,
            '選んで記録した組のあとも、父母から決まる組を確定にする' => ($told[$flagA] ?? null) === true && ($sure[$flagA] ?? null) === true && ($sure[$chosen] ?? null) === true && !isset($sure[$W]),
            '親の欄が空の2羽を、兄弟にしない' => !isset($of([$b('x', 'male', $dark, ['sire' => '', 'dam' => '']), $b('y', 'male', $deep, ['sire' => '', 'dam' => ''])])[$W]),
            'たどるのは決めた段数まで' => $ways($reach + 1, $deep) === $ways($reach + 1, ['dark' => 'DD']) && $ways($reach, $deep) !== $ways($reach, ['dark' => 'DD']),
            '文書の言う範囲: 子の先へも同じ段数、兄弟姉妹の先へは、その1つ手前まで' => $branch($reach, 'x') && !$branch($reach + 1, 'x') && $branch($reach - 1, 's') && !$branch($reach, 's'),
            '合わない組のあとの組にも、頻度の仮定で変わる印を付ける' => $odd['Z_linked']['consistent'] === false && !empty($odd['autosomal_1']['priorSensitive']),
        ]);
    });
    $reg('Breeding plan and kinship: a bird read two ways, a two-factor pair, and a looping ancestor do not hide the others', function () use ($bad) {
        $loci = array_keys(AgapornisLoci::LOCI); $U = AgapornisLoci::RECORD_UNKNOWN_LOCI;
        $b = fn(string $id, string $sex, string $c, array $g = [], array $open = [], array $kin = []) => ['id' => $id, 'sex' => $sex, 'observed' => ['baseColor' => $c], 'pedigree' => $kin,
            'genotype' => $g + AgapornisLoci::genotypeData()['byColor'][$c][$sex] + array_combine($loci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, $sex), $loci)) + [$U => $open]];
        $plan = fn(string $target, array $birds) => (new BreedingPlan($birds, $target))->make()['pairs']; $names = fn(array $p) => array_map(fn($x) => $x['male'] . $x['female'], $p);
        $single = fn(array $p) => array_column(array_filter($p['carries'], fn($k) => $k['locus'] === 'dark'), 'single'); $dil = ['dilute' => '+dil'];
        // ダークかバイオレットか決まらない雌は、ダークを半分の重みでしか渡さない
        $order = $plan('dilute_olive', [$b('m', 'male', 'green', $dil), $b('sure', 'female', 'darkgreen', ['dark' => 'Dd']), $b('maybe', 'female', 'darkgreen', [], ['dark', 'violet'])]);
        $two = $plan('dilute_darkgreen', [$b('m', 'male', 'olive', $dil), $b('f1', 'female', 'olive'), $b('f2', 'female', 'green')]); $one = $plan('dilute_darkgreen', [$b('m', 'male', 'darkgreen', $dil), $b('f', 'female', 'green', ['parblue' => '+aq'])]);
        $mean = $plan('dilute_darkgreen', [$b('m', 'male', 'dilute_olive'), $b('f', 'female', 'darkgreen', [], ['dark', 'violet'])])[0]; $flp = ['fallow_pale' => '+flp'];
        $clean = (new BreedingPlan([$b('m', 'male', 'green', $dil + $flp), $b('f1', 'female', 'green', $flp), $b('f2', 'female', 'green', $flp)], 'dilute_green'))->make();
        // 輪になる書き方が混じっても、ほかの組の近さは変わらない
        $kin = [$b('K1', 'male', 'green', [], [], ['sire' => 'S1']), $b('S1', 'male', 'green', [], [], ['sire' => 'K1']), $s2 = $b('S2', 'male', 'green', [], [], ['sire' => 'gs', 'dam' => 'gd']), $d = $b('D', 'female', 'green', [], [], ['sire' => 'gs', 'dam' => 'gd'])];
        $sets = AgapornisLoci::genotypeData()['loci']; $loose = [];
        foreach (array_keys(AgapornisLoci::colours()) as $c) foreach (innerValue(new BreedingPlan([], (string)$c), 'want') as $l => $vals) {
            $have = array_map(fn($v) => array_values(array_diff($sets[$l]['genotypes'][$v]['alleles'], ['W'])), array_values($vals));
            if (!(isset($have[1]) ? array_intersect(...$have) : $have[0])) $loose[] = "$c $l";
        }
        return $bad([
            '遺伝子型の決まった雌を先に: ' . implode(',', $names($order)) => $names($order) === ['msure', 'mmaybe'],
            '2因子の子しか出ない組に、1因子を残せと言わない。同じ確率なら、健康の注意（2因子どうし）の無い組が先' => $names($two) === ['mf2', 'mf1'] && $single($two[1]) === [],
            '2因子の子が出ない組にも、言わない' => count($one) === 1 && $single($one[0]) === [],
            // オリーブ × (Dd か dd): 1因子の子は、Dd なら半分、dd なら全部。読み方の平均で 75%
            '1因子の子だけを残すと数える: ' . json_encode([$mean['percent'], $mean['range']]) => $single($mean) === [true] && $mean['percent'] === '75.0' && $mean['range'] === ['50.0', '100.0'],
            '野生型のアレルを残す子を、ファローの続けがけに数えない' => in_array(['+'], array_column($clean['finalParents']['male']['carries'], 'alleles'), true) && !in_array('lineage_limit', array_column($clean['finalHealth']['items'], 'rule'), true),
            '輪になる記録が混じっても、近さを数える' => (new PairEvaluator($kin))->evaluate($s2, $d, true)['f'] === 0.25,
            'どの目標のどの座位にも、必ず要るアレルがある（BreedingPlan::missing の前提）: ' . implode(',', array_slice($loose, 0, 3)) => !$loose,
        ]);
    });
    $reg('Dependencies between the classes go one way (no class reaches itself through the classes it uses)', function () use ($bad) {
        // 注釈を除いた genetics.php で、クラスごとに、使っているほかのクラスを集める（php_strip_whitespace は標準の関数）
        $uses = function (string $code): array {
            preg_match_all('/\bclass (\w+)\s*\{/', $code, $m, PREG_OFFSET_CAPTURE); $names = array_column($m[1], 0); $out = [];
            foreach ($m[1] as $i => [$name, $at]) {
                $body = substr($code, $at, ($m[0][$i + 1][1] ?? strlen($code)) - $at);
                $out[$name] = array_values(array_filter($names, fn($n) => $n !== $name && preg_match('/\b' . $n . '\b/', $body)));
            }
            return $out;
        };
        // 使うクラスが無くなったものから順に外す。外せずに残ったクラスは、輪の中にいるか、輪に頼っている
        $loop = function (array $uses): array {
            do { $n = count($uses); foreach ($uses as $c => $to) if (!array_intersect($to, array_keys($uses))) unset($uses[$c]); } while (count($uses) < $n);
            return array_keys($uses);
        };
        $now = $uses(php_strip_whitespace(__DIR__ . '/genetics.php')); $left = $loop($now);
        return $bad([
            '輪になっているクラス: ' . implode(', ', $left) => $left === [],
            '土台の AgapornisLoci は、ほかのクラスを使わない: ' . implode(', ', $now['AgapornisLoci'] ?? ['（クラスが無い）']) => ($now['AgapornisLoci'] ?? null) === [],
            'クラスを数え落としていない' => count($now) >= 10 && in_array('AgapornisLoci', $now['PathFinder'] ?? [], true),
            '輪を見つける' => $loop($uses("class A {\n B::x(); }\nclass B {\n new C(); }\nclass C {\n A::Y; }\nclass D {\n}\n")) === ['A', 'B', 'C'],
        ]);
    });
    $reg('Text facts: the numbers in the dictionaries come from the rules (every language)', function () use ($bad) {
        require_once 'lang.php'; require_once 'readme_lang.php';
        global $translations; $sep = array_column($translations, 'thousands'); $sep = array_combine(array_keys($translations), $sep);
        $facts = GeneticsCalculator::textFacts('en', $sep['en']); $de = GeneticsCalculator::textFacts('de', $sep['de']); $r = AgapornisLoci::RECOMBINATION_RATES; $left = []; $source = implode('', array_map('file_get_contents', array_merge(glob(__DIR__ . '/lang*.php'), [__DIR__ . '/readme_lang.php'])));
        $unfilled = fn($v) => preg_match('/\{(?:[A-Z][A-Z_]+|[A-Za-z_]+:[\w-]*)\}/', $v) === 1;   // 残った印: 大文字の名前か、「種類:鍵」の形（綴りを誤った種類も）
        foreach ($GLOBALS['translations'] as $lang => $dict) foreach ($dict as $k => $v) if ($unfilled($v)) $left[] = "$lang $k";
        foreach (README_LANG as $lang => $dict) foreach (PageData::fill($dict, $lang, count(README_LANG), $sep[$lang], $GLOBALS['translations'][$lang]) as $k => $v) if ($unfilled($v)) $left[] = "readme $lang $k";
        return $bad([
            '差し込まれていない印: ' . implode(', ', array_slice($left, 0, 5)) => $left === [],
            '正本の数字' => $facts['{RATES}'] === 'Cinnamon–INO 3%, INO–Opaline 30%, Cinnamon–Opaline 33%, Dark Factor–Parblue 14%' && $facts['{RATES}'] === $facts['{RATES_Z}'] . ', ' . $facts['{RATES_AUTO}'] && $facts['{share:ino-opaline}'] === '0.3'
                && (float)$facts['{F_LIMIT}'] === 100 * AgapornisLoci::HEALTH_RULES['inbreeding'][AgapornisLoci::HEALTH_RULES['planLimit']] && $facts['{LINEAGES}'] === 'INO, Pallid, Fallow' && GeneticsCalculator::textFacts('ja', $sep['ja'])['{LINEAGES}'] === 'INO, パリッド, ファロー' && $facts['{GEN_GENERAL}'] === '4'
                && $facts['{SHOWN_MIN}'] === '0.01' && $facts['{ROWS_MAX}'] === '90,000' && $facts['{COLOURS}'] === (string)count(AgapornisLoci::colours()) && $facts['{LOCI}'] === (string)count(AgapornisLoci::LOCI) && $facts['{RF_DOUBLE}'] === '0',
            '使われていない印（{share:組} は、組ごとに作るので、種類で見る）: ' . implode(' ', $idle = array_filter(array_keys($facts), fn($m) => strpos($source, preg_replace('/(?<=:).*/', '', $m)) === false)) => $idle === [],
            '小数点はどの言語でも「.」（計算した値と同じ）' => $de['{F_LIMIT}'] === '12.50' && $de['{ROWS_MAX}'] === "90\u{a0}000" && $de['{share:ino-opaline}'] === '0.3' && GeneticsCalculator::textFacts('fr', $sep['fr'])['{ROWS_MAX}'] === "90\u{a0}000",
        ]);
    });
    $reg('One rule for an undeclared dark factor, and one for the eye colour of an undefined colour', function () use ($bad) {
        $loci = array_keys(AgapornisLoci::LOCI); $list = AgapornisLoci::RECORD_UNKNOWN_LOCI;
        $wild = array_combine($loci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, 'male'), $loci));
        // ダークが「不明」の記録の濃さ欄は、羽色と合えばダークの申告（読む所すべてで同じ）
        $bird = fn(string $d) => ['sex' => 'male', 'genotype' => $wild + [$list => $loci], 'observed' => ['baseColor' => 'darkgreen', 'darkness' => $d]];
        $row = fn(string $d) => (new BirdRecord($bird($d)))->view()['certificate']['dark'];
        // CSV の濃さ欄: 利用者の申告なので、ダークの遺伝子型として記録する。羽色と合わなければ、不明のまま断りを返す
        $csv = fn(string $colour, string $d) => (new BirdForm(['sex' => 'male', 'known' => [], 'unknown' => $loci, 'colour' => $colour, 'darkness' => $d]))->answer([], [], []);
        $said = fn(array $r) => isset($r['error']) ? $r['error'] : [in_array('dark', $r['genotype'][$list], true) ? '不明' : $r['genotype']['dark'], isset($r['observed']['darkness']), isset($r['refused']['dark_conflict'])];
        // 目の色: 定義に無い組み合わせも、色の規則（resolveColor）が決める
        $odd = ['opaline' => 'opop', 'fallow_pale' => 'flpflp'] + $wild;
        return $bad([
            '血統書' => $row('sf')[0] === 'Dd' && $row('none')[0] === '',
            '健康評価も同じ' => (PairEvaluator::sureLoci($bird('sf'), 'male')['dark'] ?? null) === 'Dd' && !isset(PairEvaluator::sureLoci($bird('none'), 'male')['dark']),
            'CSV の申告はダークの記録になる' => $said($csv('darkgreen', 'sf')) === ['Dd', false, false] && $said($csv('olive', 'df')) === ['DD', false, false],
            '羽色と合わない申告は使わず、断りを返す' => $said($csv('darkgreen', 'df')) === ['不明', false, true] && $said($csv('green', 'sf')) === ['不明', false, true],
            '申告なし' => $said($csv('darkgreen', 'none')) === ['不明', false, false] && $said($csv('darkgreen', 'zz')) === ['不明', false, false],
            '定義に無い組み合わせの赤目' => AgapornisLoci::resolveColor($odd)['eye'] === 'red',
            '眼の色は、どの記録にも書かない' => !isset(inner(new BirdRecord(['sex' => 'male', 'genotype' => $odd]), 'observedFromGenotype')()['eyeColor'])
                && !isset((new BirdForm(['sex' => 'male', 'known' => $odd]))->record()['observed']['eyeColor']),
        ]);
    });
    $reg('What an unknown locus can hold is asked in one place: the estimate, the plan, the pair and the phase give one answer', function () use ($bad) {
        $all = array_keys(AgapornisLoci::LOCI); $uk = AgapornisLoci::RECORD_UNKNOWN_LOCI; $wild = fn(string $sex) => array_combine($all, array_map(fn($l) => AgapornisLoci::wildGenotype($l, $sex), $all)) + [$uk => []];
        $b = fn(string $id, string $sex, string $colour, array $line = [], ?array $g = null, int $gen = 0) => ['id' => $id, 'sex' => $sex, 'observed' => ['baseColor' => $colour], 'pedigree' => $line, 'genotype' => $g ?? [$uk => $all], 'inbreedingGen' => $gen];
        $made = fn(array $birds, string $target) => (function ($p) { return [$p['oneGeneration'], $p['pairs'][0]['probability'] ?? null, in_array('ino', $p['pairs'][0]['assumed'] ?? [], true)]; })((new BreedingPlan($birds, $target))->make());
        // 娘がルチノーの父は、+ino に決まる。母がルチノーの息子も
        $far = [$b('F', 'male', 'green', [], null, 2), $b('K', 'female', 'lutino', ['sire' => 'F']), $b('L', 'female', 'lutino')];
        $son = [$b('M', 'female', 'lutino'), $b('N', 'male', 'green', ['dam' => 'M']), $b('L', 'female', 'lutino')];
        // 父母とも野生型と記録した息子は、INO を持ちえない
        $none = [$b('S', 'male', 'green', [], $wild('male')), $b('D', 'female', 'green', [], $wild('female')), $b('N', 'male', 'green', ['sire' => 'S', 'dam' => 'D']), $b('Q', 'female', 'lutino', [], null, 2)];
        // 遠くの記録が合わない家族でも、自分の母から決まることは残る。どの順でも同じ
        $broken = array_merge($son, [$b('X', 'female', 'lutino', ['sire' => 'S', 'dam' => 'M']), $none[0]]);
        $can = fn(array $birds, string $id) => (new FamilyLines($birds))->can(array_column($birds, null, 'id')[$id], 'ino');
        // 乱数の家系で、家系推定の候補と、ここの答えが同じ（父母と子2羽。座位ごとの読み）
        mt_srand(8132); $off = [];
        for ($t = 0; $t < 60; $t++) {
            $colour = fn() => ['green', 'lutino', 'aqua', 'cinnamon_green', 'turquoise', 'dilute_green'][mt_rand(0, 5)];
            $birds = [$b('s', 'male', $colour()), $b('d', 'female', $colour()), $b('a', 'male', $colour(), ['sire' => 's', 'dam' => 'd']), $b('c', 'female', $colour(), ['sire' => 's', 'dam' => 'd'])];
            $bird = fn(int $i) => ['sex' => $birds[$i]['sex'], 'phenotype' => $birds[$i]['observed'], 'genotype' => $birds[$i]['genotype']]; $line = new FamilyLines($birds);
            foreach (['sire', 'dam', 'offspring_0', 'offspring_1'] as $i => $at) foreach ((new FamilyEstimatorV3())->estimate(['sire' => $bird(0), 'dam' => $bird(1), 'offspring' => [$bird(2), $bird(3)]], $at)['loci'] as $r) {
                if (!empty($r['inconsistent'])) continue;
                $want = array_column($r['candidates'], 'genotype'); $got = $line->can($birds[$i], $r['locusKey']); sort($want); sort($got);
                if ($want !== $got) $off[] = "$t $at {$r['locusKey']} " . json_encode([$want, $got]);
            }
        }
        $pair = fn(array $birds, int $x, int $y) => (new PairEvaluator($birds))->evaluate($birds[$x], $birds[$y], true);
        return $bad([
            '娘から決まる父は、1世代でルチノーが出る' => $made($far, 'lutino') === [true, 0.5, false],
            '決まる父とルチノーの組は、続けがけの禁止' => $pair($far, 0, 2)['health']['canBreed'] === false,
            '母から決まる息子も同じ' => $made($son, 'lutino') === [true, 0.5, false],
            '相の推定に渡す記録にも、決まった値が入る' => (new KinPhases($son))->genotype('N')['ino'] === '+ino',
            '持ちえない変異の警告を出さない' => $pair($none, 2, 3)['ifUnknown'] === [],
            '合わない記録があっても、自分の母から決まる' => $can($broken, 'N') === ['+ino'] && $can(array_reverse($broken), 'N') === ['+ino'],
            '家系推定の候補と同じ: ' . implode(' / ', array_slice($off, 0, 3)) => !$off,
        ]);
    });
    $reg('A colour whose mutations cannot be told apart: the estimate refuses the family that the parent check refuses', function () use ($bad) {
        $all = array_keys(AgapornisLoci::LOCI); $uk = AgapornisLoci::RECORD_UNKNOWN_LOCI; $calc = new FamilyEstimatorV3(); $split = []; $seen = 0;
        $b = fn(string $sex, string $colour, array $g) => ['sex' => $sex, 'phenotype' => ['baseColor' => $colour], 'genotype' => $g];
        $wild = fn(string $sex) => $b($sex, 'green', array_combine($all, array_map(fn($l) => AgapornisLoci::wildGenotype($l, $sex), $all)) + [$uk => []]);
        foreach (AgapornisLoci::colours() as $key => $def) {
            if (!($mixed = AgapornisLoci::eumelaninCombination($def['genotype']))) continue;
            $kid = $b('male', $key, [$uk => $all]); $check = $calc->checkOffspringConsistency($wild('male'), $wild('female'), $kid); $seen++;
            foreach (['sire', 'offspring_0'] as $at) $said[$at] = $calc->estimate(['sire' => $wild('male'), 'dam' => $wild('female'), 'offspring' => [$kid]], $at)['confidence'];
            if (array_diff($mixed, $check['loci']) || $said['sire']['inconsistentLoci'] !== $check['loci'] || $said['offspring_0']['inconsistentLoci'] !== $check['loci'] || $said['sire']['allLoci'] !== null) $split[] = $key;
        }
        $open = $calc->estimate(['sire' => $b('male', 'green', [$uk => $all]), 'dam' => $b('female', 'green', [$uk => $all]), 'offspring' => [$b('male', 'cinnamon_dilute_green', [$uk => $all])]], 'sire')['confidence']['inconsistentLoci'];
        return $bad(["見分けられない色 $seen 色で、照合と推定が同じ: " . implode(',', array_slice($split, 0, 5)) => $seen > 20 && !$split, '隠れて持ちうる親なら、矛盾にしない' => $open === []]);
    });
    $reg('The colour and the darkness say the same on the estimate screen as in the record made from them', function () use ($bad) {
        $all = array_keys(AgapornisLoci::LOCI); $off = [];
        foreach (AgapornisLoci::colours() as $key => $_) foreach (AgapornisLoci::SEXES as $sex) foreach (['sf', 'df', 'none'] as $d) {
            $form = (new BirdForm(['sex' => $sex, 'known' => [], 'unknown' => $all, 'colour' => $key, 'darkness' => $d]))->answer([], [], []);
            if (isset($form['error']) || !empty($form['refused'])) continue;
            $paper = (new BirdRecord(['sex' => $sex, 'genotype' => $form['genotype'], 'observed' => $form['observed']]))->view()['certificate'];
            foreach (AgapornisLoci::LOOKALIKE_LOCI as $l) {
                $r = GenotypeEstimator::reading(['baseColor' => $key, 'darkness' => $d], $sex)[$l];
                if ($r['standing'] === 'sure' ? $paper[$l][0] !== $r['genotype'] : ($paper[$l][0] !== '' && $paper[$l][1] === 'recorded')) $off[] = "$key $sex $d $l " . json_encode([$r['genotype'], $r['standing'], $paper[$l]]);
            }
        }
        return $bad([count($off) . ' 件: ' . implode(' / ', array_slice($off, 0, 4)) => !$off]);
    });
    $reg('Phase estimate: the mark for a made-up prior also looks at the parents and mates, and every screen shows the same mark', function () use ($bad) {
        $all = array_keys(AgapornisLoci::LOCI); $uk = AgapornisLoci::RECORD_UNKNOWN_LOCI;
        $b = fn(string $id, string $sex, array $g, array $line = []) => ['id' => $id, 'sex' => $sex, 'observed' => ['baseColor' => ''], 'pedigree' => $line, 'genotype' => $g + [$uk => array_values(array_diff($all, array_keys($g)))]];
        $up = ['sire' => 's', 'dam' => 'd'];
        $birds = [$b('gf', 'male', ['dark' => 'Dd']), $b('gm', 'female', []), $b('s', 'male', ['dark' => 'Dd', 'parblue' => 'tqaq'], ['sire' => 'gf', 'dam' => 'gm']), $b('d', 'female', ['dark' => 'Dd', 'parblue' => '+aq']),
            $b('e', 'female', ['dark' => 'DD']), $b('x', 'male', ['dark' => 'Dd', 'parblue' => '+tq'], $up),
            $b('h0', 'female', ['dark' => 'dd'], ['sire' => 's', 'dam' => 'q']), $b('h1', 'female', ['dark' => 'Dd'], ['sire' => 's', 'dam' => 'e']), $b('h2', 'female', ['dark' => 'Dd', 'parblue' => '+aq'], ['sire' => 's', 'dam' => 'q'])];
        $kin = new KinPhases($birds); $row = $kin->posterior('x')['autosomal_1']; $x = ['phenotype' => []] + $birds[5];
        return $bad([
            '印が付く' => !empty($row['priorSensitive']),
            '登録の画面の道と同じ' => (new GeneticsCalculator())->phasePosterior($x, $kin->family('x'))['autosomal_1'] == $row,
        ]);
    });
    $reg('Broods of any size: the order of the chicks does not change whether they can hatch together', function () use ($bad) {
        // グリーンどうしの子に、アクアとターコイズ（そろっては生まれない）と、違う記録のグリーン 199 羽。2羽の位置で答えが変わらない
        $uk = AgapornisLoci::RECORD_UNKNOWN_LOCI; $all = array_keys(AgapornisLoci::LOCI); $calc = new FamilyEstimatorV3();
        $b = fn(string $sex, string $colour, array $g = []) => ['sex' => $sex, 'phenotype' => ['baseColor' => $colour], 'genotype' => $g + [$uk => array_values(array_diff($all, array_keys($g)))]];
        $rows = [[]];
        foreach ($all as $l) if (!in_array($l, [...AgapornisLoci::sexLinkedLoci(), AgapornisLoci::SERIES_LOCUS], true) && count($rows) < 199) $rows = array_merge(...array_map(fn($r) => array_map(fn($g) => $r + [$l => $g], array_slice(AgapornisLoci::canonicalGenotypes($l)['male'], 0, 2)), $rows));
        $green = array_map(fn($r) => $b('male', '', $r), array_slice($rows, 0, 199)); $odd = [$b('male', 'aqua'), $b('male', 'turquoise')];
        $ask = fn(array $kids) => in_array(AgapornisLoci::SERIES_LOCUS, $calc->checkBroodConsistency($b('male', 'green'), $b('female', 'green'), $kids), true);
        $orders = [$ask([...$odd, ...$green]), $ask([$odd[0], ...$green, $odd[1]])];
        // 同じ記録の子が何百羽いても、重みが倍精度の下限を割って「矛盾」にならない
        $many = array_map(fn($i) => ['sex' => $i % 2 ? 'male' : 'female', 'phenotype' => ['baseColor' => $i % 4 ? 'green' : 'aqua'], 'genotype' => []], range(1, 2000));
        $big = $calc->estimate(['sire' => ['sex' => 'male', 'phenotype' => ['baseColor' => 'green'], 'genotype' => []], 'dam' => ['sex' => 'female', 'phenotype' => ['baseColor' => 'green'], 'genotype' => []], 'offspring' => $many], 'sire', 2000)['confidence']['inconsistentLoci'];
        return $bad(['2羽の位置を替えても、合わないと分かる: ' . count($green) => $orders === [true, true], '子が2000羽でも、成り立つ家族は成り立つ: ' . json_encode($big) => $big === []]);
    });
    $reg('The draft of an offspring says only what the family and its look decide', function () use ($bad) {
        $all = array_keys(AgapornisLoci::LOCI); $uk = AgapornisLoci::RECORD_UNKNOWN_LOCI; $canon = array_combine($all, array_map(fn($l) => AgapornisLoci::canonicalGenotypes($l), $all)); $n = 0; $off = [];
        mt_srand(8);
        $pools = [['violet', 'dark', 'ino'], ['pied_dom', 'edged', 'cinnamon'], ['fallow_pale', 'ino', 'opaline'], ['cinnamon', 'dilute', 'edged']];
        for ($i = 0; $i < 40; $i++) {
            $of = function (string $id, string $sex) use ($canon, $pools, $i, $uk) { $g = []; foreach ($canon as $l => $by) $g[$l] = in_array($l, $pools[$i % 4], true) ? $by[$sex][mt_rand(0, count($by[$sex]) - 1)] : AgapornisLoci::wildGenotype($l, $sex);
                return ['id' => $id, 'sex' => $sex, 'observed' => ['baseColor' => (string)AgapornisLoci::findColorKey($g)], 'genotype' => $g + [$uk => []]]; };
            $s = $of('S', 'male'); $d = $of('D', 'female'); $in = ['offspring_records' => '1'];
            foreach (['f' => $s, 'm' => $d] as $p => $b) $in += ["{$p}_mode" => 'fromdb', "{$p}_db_genotype" => json_encode($b['genotype']), "{$p}_db_baseColor" => $b['observed']['baseColor']];
            foreach ((new GeneticsCalculator())->calculateOffspring($in)['phenotype'] as $row) {
                $r = $row['record']; $look = (string)($r['colour'] ?? $row['colorKey']);
                if ($look !== '') foreach ($r['genotype'] as $l => $v) { $n++;
                    $c = ['id' => 'C', 'sex' => $row['sex'], 'observed' => ['baseColor' => $look], 'genotype' => array_diff_key($r['genotype'], [$l => 1]) + [$uk => array_merge($r['unknown'], [$l])], 'pedigree' => ['sire' => 'S', 'dam' => 'D']];
                    if (($can = (new FamilyLines([$s, $d, $c]))->can($c, $l)) !== [$v]) $off[] = "$look $l $v: " . implode('/', $can);
                }
                // 登録のボタンが出る行（見た目に出た変異が、どれも決まっている）は、登録できて、親の記録とも合う
                if ($look === '' && $r['shown']) continue;
                $form = Api::answer(['action' => 'form', 'items' => [['sex' => $row['sex'], 'known' => $r['genotype'], 'unknown' => $r['unknown'], 'colour' => $look, 'unseen' => true]]])['items'][0]; $n++;
                if (isset($form['error'])) { $off[] = "$look: " . $form['error']; continue; }
                $b = fn(array $x) => array_intersect_key($x, ['sex' => 1, 'observed' => 1, 'genotype' => 1]);
                $fit = Api::answer(['action' => 'checkConsistency', 'trios' => [['sire' => $b($s), 'dam' => $b($d), 'child' => ['sex' => $row['sex']] + $b(json_decode(json_encode($form), true))]]])['results'][0];
                if (!$fit['consistent']) $off[] = "$look: " . implode(',', $fit['loci']);
            }
        }
        return $bad(["見た目と家族から1つに決まらない座位を、確かめた値と書く: " . implode(' | ', array_slice(array_unique($off), 0, 6)) => !$off, "照合の数 $n" => $n > 1500]);
    });
    $reg('The records decide the same thing for the phase estimate, the pair check and the plan, however long the line', function () use ($bad) {
        $all = array_keys(AgapornisLoci::LOCI); $uk = AgapornisLoci::RECORD_UNKNOWN_LOCI;
        $b = fn(string $id, string $sex, string $colour, array $g = [], ?string $sire = null, ?string $dam = null) => ['id' => $id, 'sex' => $sex, 'observed' => ['baseColor' => $colour], 'pedigree' => array_filter(['sire' => $sire, 'dam' => $dam]), 'genotype' => $g + [$uk => array_values(array_diff($all, array_keys($g)))]];
        $split = array_values(array_filter(AgapornisLoci::canonicalGenotypes('dilute')['male'], fn($g) => ($x = AgapornisLoci::genotypeData()['loci']['dilute']['genotypes'][$g])['mutant'] && !$x['expressed']))[0]; $wild = AgapornisLoci::wildGenotype('dilute');
        // 息子を6代。代々の母は野生型と確かめてあり、最後の息子だけがダイリュートのスプリット: 先祖のオスは、みなスプリット
        $flock = [$b('x', 'male', 'green'), $b('y', 'female', 'green', ['dilute' => $split])];
        for ($i = 1, $up = 'x'; $i <= 6; $i++, $up = $kid) { $flock[] = $b("d$i", 'female', 'green', ['dilute' => $wild]); $flock[] = $b($kid = "s$i", 'male', 'green', $i === 6 ? ['dilute' => $split] : [], $up, "d$i"); }
        $plan = Api::answer(['action' => 'plan', 'targetKey' => 'dilute_green', 'birds' => $flock]); $row = array_values(array_filter($plan['pairs'], fn($p) => $p['male'] === 'x'))[0] ?? [];
        // 近親の世代数2の2羽から生まれたペールファロー: 2羽ともスプリットなので、続けがけの上限を越える
        $gen = ['inbreedingGen' => 2]; $f = [$b('m', 'male', 'green') + $gen, $b('h', 'female', 'green'), $b('c', 'female', 'fallow_pale_green', [], 'm', 'h')];
        $pair = Api::answer(['action' => 'pair', 'plan' => true, 'sire' => $f[0], 'dam' => $f[1], 'birds' => $f]); $alone = Api::answer(['action' => 'pair', 'plan' => true, 'sire' => $f[0], 'dam' => $f[1], 'birds' => array_slice($f, 0, 2)]);
        $p2 = Api::answer(['action' => 'plan', 'targetKey' => 'fallow_pale_green', 'birds' => $f])['pairs'][0];
        // 娘2羽（ルチノー・オパーリン）から決まる父の並べ方は、登録画面でも同じ
        $g = [$b('p', 'male', 'green'), $b('q', 'female', 'green'), $b('l', 'female', 'lutino', [], 'p', 'q'), $b('o', 'female', 'opaline_green', [], 'p', 'q')];
        $form = Api::answer(['action' => 'form', 'items' => [['sex' => 'male', 'colour' => 'green', 'known' => [], 'unknown' => $all, 'id' => 'p', 'birds' => array_merge([['id' => 'p', 'sex' => 'male']], array_slice($g, 1))]]])['items'][0]['phases']['Z_linked']['estimate'] ?? null;
        $kin = (new KinPhases($g))->posterior('p')['Z_linked']; $asked = Api::answer(['action' => 'phases', 'id' => 'p', 'birds' => $g]);
        return $bad(['6代先の息子から決まる: ' . json_encode($row['percent'] ?? null) => ($row['percent'] ?? '') === '25.0' && (new KinPhases($flock))->genotype('x')['dilute'] === $split,
            '子の記録があれば、組の評価は計画と同じ' => $pair['health']['riskLevel'] === $p2['health']['riskLevel'] && $pair['health']['riskLevel'] !== $alone['health']['riskLevel'] && !$pair['health']['canBreed'],
            '登録画面の相の欄: ' . json_encode($form) => $form !== null && $form['options'] === array_map(fn($a) => [$a['label'], $a['percent']], $kin['arrangements']) && $form['options'][0][1] === '85.5',
            '並べ方を記録していない組と、決まったか' => $asked['phases'] == (object)['Z_linked' => false]]);
    });
    $reg('A locus that is not written is unknown everywhere, exactly like a locus on the unknown list', function () use ($bad) {
        $loci = array_keys(AgapornisLoci::LOCI); $uk = AgapornisLoci::RECORD_UNKNOWN_LOCI; $calc = new GeneticsCalculator(); $out = [];
        foreach (['male', 'female'] as $sex) foreach (['green', 'aqua', 'darkgreen', 'lutino', ''] as $colour) foreach ($loci as $l) {
            $wild = array_combine($loci, array_map(fn($x) => AgapornisLoci::wildGenotype($x, $sex), $loci));
            $read = function (array $genotype) use ($calc, $sex, $colour) {
                $bird = ['id' => 'x', 'sex' => $sex, 'observed' => ['baseColor' => $colour], 'genotype' => $genotype]; $view = (new BirdRecord($bird))->view();
                $as = $calc->readRecord(['genotype' => $genotype, 'phenotype' => $bird['observed']], $sex); $p = $sex === 'male' ? 'f' : 'm'; $o = $sex === 'male' ? 'm' : 'f';
                return [$as['known'] ?? null, $as['can'] ?? null, $view['short'], $view['name'], $view['certificate'], PairEvaluator::genotypeOf($bird), $view['phaseOpen'], GeneticsCalculator::recordClashes($bird),
                    $calc->calculateOffspring([$p . '_mode' => 'fromdb', $p . '_db_genotype' => json_encode($genotype), $p . '_db_baseColor' => $colour, $o . '_mode' => 'genotype'])];
            };
            if ($read(array_diff_key($wild, [$l => 1]) + [$uk => []]) != $read([$uk => [$l]] + $wild)) $out["$sex $colour $l"] = false;
        }
        return $bad($out + ['照合した' => true]);
    });
    $reg('No PHP function reads a variable that nothing in the function writes', function () use ($bad) {
        // 消した変数を呼び続けても、PHP は警告だけで進む（2026-12-30: 登録できない理由に、座位の名前でなく pied_dom と出た）
        $out = [];
        foreach (array_diff(glob(__DIR__ . '/*.php'), [__FILE__]) as $file) {
            $tokens = array_values(array_filter(token_get_all(file_get_contents($file)), fn($t) => !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
            $always = ['$this' => 1, '$GLOBALS' => 1, '$argv' => 1, '$argc' => 1, '$_GET' => 1, '$_POST' => 1, '$_SERVER' => 1, '$_COOKIE' => 1, '$_ENV' => 1, '$_FILES' => 1, '$_SESSION' => 1]; $written = $read = $of = [];
            $text = fn(int $i) => is_array($tokens[$i] ?? null) ? $tokens[$i][1] : ($tokens[$i] ?? '');
            // どの関数の中か（function の印の位置。fn は、囲む関数の変数がそのまま見えるので、囲みの一部）。use (…) に書いた変数は、中で書いたもので、外で読むもの
            $close = function (int $i) use ($text, $tokens): int { for ($d = 0; ; $i++) { $d += is_array($tokens[$i]) && $tokens[$i][0] === T_ENCAPSED_AND_WHITESPACE ? 0 : ['(' => 1, '{' => 1, '${' => 1, ')' => -1, '}' => -1][$text($i)] ?? 0; if (!$d) return $i; } };
            foreach ($tokens as $i => $t) {
                if (!is_array($t) || $t[0] !== T_FUNCTION) continue;
                for ($j = $i; $text($j) !== '('; $j++);
                $j = $close($j) + 1;
                if (strtolower($text($j)) === 'use') { $end = $close($j + 1); for ($k = $j; $k < $end; $k++) if ($text($k)[0] === '$') { if ($text($k - 1) === '&') $written[$of[$i] ?? 0][$text($k)] = 1; else $read[$of[$i] ?? 0][$text($k)] ??= $tokens[$k][2]; } $j = $end + 1; }
                while (!in_array($text($j), ['{', ';'], true)) $j++;
                for ($end = $text($j) === '{' ? $close($j) : $j, $k = $i; $k <= $end; $k++) $of[$k] = $i;
            }
            foreach ($tokens as $i => $t) {
                if (!is_array($t) || $t[0] !== T_VARIABLE || $text($i - 1) === '::') continue;
                for ($j = $i + 1, $deep = 0; $text($j) === '[' || $deep; $j++) $deep += ['[' => 1, ']' => -1][$text($j)] ?? 0;   // $a['x'][] = の [ ] を飛ばす
                $before = $text($i - 1); $after = $text($j);
                // 代入・foreach の受け・引数・参照・catch・static・分けて受ける [$a, $b] = の中
                $declares = in_array($after, ['=', '??=', '.='], true) || in_array(strtolower($before), ['as', '=>', '&', 'static', 'global', '::'], true) || (is_array($tokens[$i - 1]) && in_array($tokens[$i - 1][0], [T_STRING, T_ARRAY, T_CALLABLE], true));
                for ($k = $i, $m = $i; !$declares;) {   // 囲みを外へたどる: 引数の ( か、分けて受ける [ $a, [$b] ] = ・foreach (… as [$a])
                    for ($k--, $open = 0; $k >= 0 && !($open === 0 && in_array($text($k), ['[', '('], true)) && !in_array($text($k), ['{', '}', ';'], true); $k--) $open += [')' => 1, ']' => 1, '(' => -1, '[' => -1][$text($k)] ?? 0;
                    if ($text($k) === '(') { $head = [strtolower($text($k - 1)), strtolower($text($k - 2))]; $declares = array_intersect($head, ['function', 'fn', 'list']) !== [] || in_array($head[0], ['use', 'preg_match', 'preg_match_all'], true); break; }
                    if ($text($k) !== '[') break;
                    for ($m++, $open = 0; $m < count($tokens) && !($open === 0 && $text($m) === ']'); $m++) $open += ['[' => 1, ']' => -1][$text($m)] ?? 0;
                    $declares = $text($m + 1) === '=' || strtolower($text($k - 1)) === 'as' || ($text($k - 1) === '=>' && $text($m + 1) === ')');
                }
                if ($declares) $written[$of[$i] ?? 0][$t[1]] = 1; else $read[$of[$i] ?? 0][$t[1]] ??= $t[2];
            }
            if (basename($file) === 'lang.php') $always += ['$guardian_translations' => 1, '$pf_translations' => 1];   // 辞書のファイルが作り、読み込む側が引く
            foreach ($read as $scope => $names) foreach (array_diff_key($names, $always, $written[$scope] ?? []) as $name => $line) $out[] = basename($file) . ":$line $name";
        }
        return $bad(['書く所の無い変数: ' . implode(', ', $out) => !$out]);
    });
    $reg('One rule for a colour name, a settled locus, a darkness word and a value of a sex, at every entrance', function () use ($bad) {
        $loci = array_keys(AgapornisLoci::LOCI); $uk = AgapornisLoci::RECORD_UNKNOWN_LOCI; $names = $sure = $fits = [];
        foreach (['Lutino' => 'lutino', 'dark-green' => 'darkgreen', 'ルチノー' => 'lutino', 'normal' => 'green'] as $name => $key) {
            $bird = fn(string $sex) => ['id' => $sex, 'sex' => $sex, 'genotype' => [$uk => $loci], 'observed' => ['baseColor' => 'lutino']];
            $ask = fn(string $c) => [(new GenotypeEstimator())->estimate('male', $c, ''), (new PathFinder())->findPath($c, false), (new BreedingPlan([$bird('male'), $bird('female')], $c))->make()];
            if ($ask($name) != $ask($key)) $names[] = $name;
        }
        foreach (array_keys(AgapornisLoci::colours()) as $c) foreach (['male', 'female'] as $sex) {
            $bird = ['sex' => $sex, 'genotype' => [$uk => $loci], 'observed' => ['baseColor' => (string)$c]];
            $paper = array_filter((new BirdRecord($bird))->view()['certificate'], fn($row) => $row[1] === 'sure');
            if (array_map(fn($row) => $row[0], $paper) != PairEvaluator::sureLoci($bird, $sex)) $sure[] = "$c $sex";
        }
        foreach (AgapornisLoci::genotypeData()['loci'] as $l => $info) foreach (array_keys($info['genotypes']) as $g) foreach (['male', 'female'] as $sex) {
            $g = (string)$g; $clash = GeneticsCalculator::recordClashes(['sex' => $sex, 'genotype' => [$l => $g], 'observed' => ['baseColor' => 'green']]);
            if (AgapornisLoci::ofSex($l, $g, $sex) !== null && $clash === AgapornisLoci::colourFits($sex, [$l => $g], 'green')) $fits[] = "$sex $l $g";
        }
        $told = fn(string $w) => [AgapornisLoci::toldDark(['darkness' => $w]), count(AgapornisLoci::phenotypeConflicts(['baseColor' => 'olive', 'darkness' => $w]))];
        return $bad([
            '羽色の名前の読みが、入口で違う: ' . implode(',', $names) => !$names,
            '確定とする座位が、血統書と計画で違う: ' . implode(',', array_slice($sure, 0, 4)) => !$sure,
            '羽色と合うかの答えが、2つの判定で違う: ' . implode(',', array_slice($fits, 0, 4)) => !$fits,
            '濃さの言葉' => [$told('SF'), $told('df'), $told('None'), $told('Unknown'), $told(''), $told('zz')] === [['Dd', 1], ['DD', 0], [null, 1], [null, 0], [null, 0], [null, 0]],
        ]);
    });
    $reg('The basic answers hold the expected values: offspring, colour keys, a plan, an inferred chick, and what a look says', function () use ($bad) {
        $of = function (string $cock, string $hen, array $more = []) {
            $in = ['no_filter' => 1] + $more;
            foreach (['f' => [$cock, 'male'], 'm' => [$hen, 'female']] as $side => [$c, $sex]) foreach (AgapornisLoci::genotypeData()['byColor'][$c][$sex] as $l => $g) $in += [$side . '_' . $l => $g];
            return (new GeneticsCalculator())->calculateOffspring($in);
        };
        $share = function (array $r) { $p = []; foreach ($r['phenotype'] as $o) $p[$o['colorKey']] = round(($p[$o['colorKey']] ?? 0) + $o['probability'], 6); ksort($p); return $p; };
        $look = function (string $sex, string $colour, string $dark, string $locus) { foreach ((new GenotypeEstimator())->estimate($sex, $colour, $dark, false)['loci'] as $l) if ($l['locusKey'] === $locus) return [$l['genotype'], $l['standing']]; return null; };
        $map = ['sire' => ['sex' => 'male', 'phenotype' => ['baseColor' => 'turquoise'], 'genotype' => []], 'dam' => ['sex' => 'female', 'phenotype' => ['baseColor' => 'aqua'], 'genotype' => []], 'offspring' => [['sex' => 'male', 'phenotype' => ['baseColor' => 'seagreen'], 'genotype' => []]]];
        $chick = array_column(array_column((new FamilyEstimatorV3())->estimate($map, 'offspring_0')['loci'], null, 'locusKey')['parblue']['candidates'], 'percent', 'genotype');
        $plan = (new PathFinder())->findPath('violet_aqua', false);
        // 相を選ぶと、シナモンと INO の両方が出る子の割合が変わる（cis 0.97 / 2・trans 0.03 / 2。娘だけに出るので、子全体ではその半分）
        $both = fn(string $phase) => $share($of('green', 'green', ['f_cinnamon' => '+cin', 'f_ino' => '+ino', 'f_' . AgapornisLoci::LINKAGE_GROUPS['Z_linked']['phase'] => $phase]))['cinnamon_ino_green'] ?? null;
        $mixed = $of('seagreen_dark', 'lutino'); $keys = array_column($mixed['phenotype'], 'colorKey');
        return $bad([
            'グリーン同士' => $share($of('green', 'green')) === ['green' => 1.0],
            'ターコイズ × アクア' => $share($of('turquoise', 'aqua')) === ['seagreen' => 1.0],
            '相: ' . json_encode([$both('cis'), $both('trans')]) => $both('cis') === 0.2425 && $both('trans') === 0.0075,
            '羽色の鍵は、どれも一覧にある' => count($keys) > 1 && !array_diff($keys, array_map('strval', array_keys(AgapornisLoci::colours()))),
            '遺伝子型の行は、座位と連鎖する組だけを持つ' => count($mixed['genotype']) > 1 && !array_filter($mixed['genotype'], fn($g) => !$g['genotype'] || array_diff(array_keys($g['genotype']), array_keys(AgapornisLoci::LOCI), array_keys(AgapornisLoci::LINKAGE_GROUPS))),
            '子の推定: ' . json_encode($chick) => $chick === ['tqaq' => '100.0'],
            '計画' => $plan['minGenerations'] > 0 && count($plan['scenario']['phases']) > 0 && $plan['mixed'] === [],
            '見た目' => $look('male', 'green', 'none', 'dark') === ['dd', 'sure'] && $look('female', 'lutino', 'none', 'ino') === ['inoW', 'sure'] && $look('male', 'darkgreen', 'sf', 'dark') === ['Dd', 'sure'],
        ]);
    });
    $reg('BirdRecord: reading a stored bird, and the certificate rows', function () use ($bad) {
        $loci = array_keys(AgapornisLoci::LOCI); $uk = AgapornisLoci::RECORD_UNKNOWN_LOCI;
        $wild = fn(string $sex) => array_combine($loci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, $sex), $loci));
        $view = fn(array $g, string $sex = 'male', ?array $observed = null) => (new BirdRecord(['sex' => $sex, 'genotype' => $g, 'observed' => $observed]))->view() + ['loci' => inner(new BirdRecord(['sex' => $sex, 'genotype' => $g]), 'loci')()];
        $z = fn(array $h1, ?array $h2) => ['Z_linked' => ['Z1' => $h1, 'Z2' => $h2]];
        $diff = fn(array $v, string $sex = 'male') => array_diff_assoc($v['loci'], $wild($sex));
        $row = fn(string $l, array $g, string $colour, string $sex = 'male', string $dk = 'none') => $view($g, $sex, ['baseColor' => $colour, 'darkness' => $dk])['certificate'][$l];
        $cin = $z(['cinnamon' => 'cin', 'ino' => 'ino'], ['cinnamon' => '+', 'ino' => '+']);
        $aqua = $view([$uk => [], 'parblue' => 'aqaq', 'opaline' => 'opop', 'cinnamon' => 'cincin'] + $wild('male'));
        $odd = $view([$uk => [], 'parblue' => 'aqaq', 'edged' => 'eded', 'dilute' => 'dildil', 'opaline' => 'opop', 'cinnamon' => 'cincin'] + $wild('male'));
        return $bad([
            '記録なし' => $diff($view([])) === [] && $view([])['short'] === '?' && $view([])['colour'] === null && $view([])['name'] === null && array_filter($view([])['recorded']) === [],
            'ハプロタイプは欄の値より先' => $diff($view($cin + ['cinnamon' => '++', 'ino' => 'inoino'])) == ['ino' => '+ino', 'cinnamon' => '+cin'],
            '片方のアレルしか無い座位は、野生型で埋めずに欄を読む' => array_filter($view($z(['ino' => 'ino'], null))['recorded']) === [] && $diff($view($z(['ino' => 'ino'], []) + ['ino' => '+ino'])) === ['ino' => '+ino'] && $view($z(['ino' => ''], ['ino' => 5]))['recorded']['ino'] === '',
            'メスの Z は1本目だけ' => $diff($view($z(['ino' => 'ino'], ['cinnamon' => 'cin']), 'female'), 'female') === ['ino' => 'inoW'],
            '1本目が無ければ欄を読む' => $diff($view(['Z_linked' => ['Z1' => null, 'Z2' => ['ino' => 'ino']], 'ino' => 'inoino'])) === ['ino' => 'inoino'],
            '常染色体の組' => $diff($view(['autosomal_1' => ['chr1' => ['dark' => 'D', 'parblue' => 'aq'], 'chr2' => ['dark' => 'd', 'parblue' => 'tq']]])) == ['parblue' => 'tqaq', 'dark' => 'Dd'],
            '空の欄は、書かれていないのと同じ' => $view(['violet' => ''])['recorded']['violet'] === '' && $view(['violet' => null])['recorded']['violet'] === '',
            '正規の表記にし、読めない値はそのまま' => $diff($view(['parblue' => 'aq+'])) === ['parblue' => '+aq'] && $diff($view(['parblue' => 'zz'])) === ['parblue' => 'zz'] && $view(['parblue' => 'zz'] + $wild('male'))['colour'] === null,
            '書かれた値だけを返す' => array_filter($view($cin + ['violet' => 'vv'])['recorded']) == ['ino' => '+ino', 'cinnamon' => '+cin'] && array_filter($view($cin + ['violet' => 'vv', $uk => []])['recorded']) == ['ino' => '+ino', 'cinnamon' => '+cin', 'violet' => 'vv'],
            '不明の座位は書かれていないのと同じ' => array_filter($view(['violet' => 'Vv', 'dark' => 'Dd', $uk => ['dark', 5]])['recorded']) === ['violet' => 'Vv'],
            '短い表示' => $view($wild('male') + [$uk => []])['short'] === 'WT' && $view($wild('male'))['short'] === '?14' && $view(['violet' => 'Vv', 'parblue' => 'aqaq'])['short'] === 'aqaq/Vv ?12' && $view(['violet' => 'Vv', $uk => ['dark', 'ino']] + $wild('male'))['short'] === 'Vv ?2' && $view([$uk => $loci])['short'] === '?14',
            '色と名前' => $aqua['colour'] === AgapornisLoci::findColorKey($aqua['loci']) && $view($wild('female') + [$uk => []], 'female')['colour'] === 'green' && $view($wild('female'), 'female')['colour'] === null && $odd['colour'] === null && $odd['name'] !== null && $odd['name'] == array_intersect_key(AgapornisLoci::resolveColor($odd['loci']), ['ja' => 1, 'en' => 1]),
            '不明があれば色を決めない' => $view(['parblue' => 'aqaq', $uk => ['dark']])['colour'] === null && $view(['parblue' => 'aqaq', $uk => []] + $wild('male'))['colour'] === 'aqua',
            '血統書: 見た目から確定' => $row('parblue', [], 'aqua') === ['aqaq', 'sure'] && $row('parblue', ['parblue' => 'aqaq'], 'aqua') === ['aqaq', 'sure'] && $row('ino', ['ino' => '+W'], 'lutino', 'female') === ['inoW', 'sure'],
            '血統書: 記録' => $row('parblue', ['parblue' => '+aq'], 'green') === ['+aq', 'recorded'] && $row('parblue', ['parblue' => '+aq'], 'aqua') === ['+aq', 'recorded'] && $row('parblue', ['parblue' => '++', $uk => []], 'green') === ['++', 'recorded'],
            '血統書: 記録が無い' => $row('pied_dom', [], 'pied_dom_green') === ['', 'narrowed'] && $row('parblue', [], 'green') === ['', 'unknown'] && $row('parblue', ['parblue' => '++'], 'green') === ['', 'unknown'] && $row('parblue', [], 'zz') === ['', 'unknown'],
            '血統書: 濃さ欄' => $row('dark', [], 'green', 'male', 'SF')[0] === 'Dd' && $row('dark', [], 'green', 'male', 'df')[0] === 'DD' && $row('dark', [], 'green', 'male', 'x') === $row('dark', [], 'green'),
        ]);
    });
    $reg('One way to read a look: the estimate, the phase estimate and the family estimate read the same genotypes from the same colour', function () use ($bad) {
        $loci = array_keys(AgapornisLoci::LOCI); $calc = new GeneticsCalculator(); $diff = [];
        $table = AgapornisLoci::genotypeData()['loci'];
        foreach (array_keys(AgapornisLoci::colours()) as $c) foreach (['male', 'female'] as $sex) {
            $can = $calc->readRecord(['genotype' => ['unknown_loci' => $loci], 'phenotype' => ['baseColor' => (string)$c]], $sex)['can'];
            foreach ((new GenotypeEstimator())->estimate($sex, (string)$c, 'none')['loci'] as $row) {
                $l = $row['locusKey']; $of = array_map(function ($g) use ($table, $l) { $a = $table[$l]['genotypes'][$g]['alleles']; usort($a, 'strcmp'); return implode('|', $a); }, $row['isConfirmed'] ? [$row['genotype']] : $row['alternatives']);
                $n = $can[$l] === null ? null : array_map('strval', array_keys($can[$l])); if ($n !== null) sort($n); sort($of);
                if ($row['standing'] !== 'unknown' ? $n !== $of : $n !== null && count($n) === 1) $diff[] = "$c $sex $l";
            }
        }
        // 父は +cin・+op で並べ方が不明。娘の羽色「ドミナントパイド シナモン」は、どの変異が入っているかを見た目から決められないので、父の並べ方の証拠にならない
        $sire = ['id' => 'S', 'sex' => 'male', 'genotype' => ['cinnamon' => '+cin', 'opaline' => '+op', 'unknown_loci' => []], 'observed' => ['baseColor' => 'green']];
        $phases = function (string $colour) use ($sire, $loci) {
            $young = array_map(fn($i) => ['id' => "k$i", 'sex' => 'female', 'genotype' => ['unknown_loci' => $loci], 'observed' => ['baseColor' => $colour], 'pedigree' => ['sire' => 'S']], [1, 2, 3]);
            return (new KinPhases([$sire, ...$young]))->genotype('S')['phase_weights'] ?? null;
        };
        return $bad([
            '推定と相の推定の読みが、どの羽色でも同じ: ' . implode(',', array_slice($diff, 0, 4)) => !$diff,
            '見分けにくい組み合わせの娘は、並べ方の証拠にしない' => $phases('pied_dom_cinnamon_green') === null,
            'シナモンだけの娘は、証拠にする' => $phases('cinnamon_green') !== null,
        ]);
    });
    $reg('One way to read a stored locus: the screens, the cross calculator, the family estimator and the health rules agree', function () use ($bad) {
        $loci = array_keys(AgapornisLoci::LOCI); $zw = ['cinnamon' => '+', 'ino' => '+', 'opaline' => '+']; $uk = AgapornisLoci::RECORD_UNKNOWN_LOCI;
        $asked = function (string $l, array $g, string $sex = 'male') use ($loci): array {
            $bird = ['sex' => $sex, 'genotype' => $g + ['unknown_loci' => []], 'observed' => ['baseColor' => 'green', 'source' => 'input']];
            $kept = json_decode(json_encode(BirdRecord::answer(['do' => 'import', 'bird' => $bird])), true)['record']['genotype'];
            return ['画面' => (new BirdRecord($bird))->view()['recorded'][$l], '計算' => (string)GeneticsCalculator::recordLocusGenotype($g, $l, $sex), '健康' => PairEvaluator::genotypeOf($bird)[$l],
                '直したあとの記録' => (string)GeneticsCalculator::recordLocusGenotype($kept, $l, $sex)];
        };
        $all = fn(string $want, string $l, array $g, string $sex = 'male') => array_diff($asked($l, $g, $sex), [$want]) === [];
        $calc = fn(array $g) => (new GeneticsCalculator())->calculateOffspring(['f_mode' => 'fromdb', 'f_db_genotype' => json_encode($g), 'f_db_baseColor' => 'green', 'm_mode' => 'genotype']);
        $fixed = fn(array $g, string $sex = 'male') => json_decode(json_encode(BirdRecord::answer(['do' => 'import', 'bird' => ['sex' => $sex, 'genotype' => $g + [$uk => []], 'observed' => ['baseColor' => 'green', 'source' => 'input']]])), true)['record']['genotype'];
        $kept = $fixed(['Z_linked' => ['Z1' => ['ino' => 'ino'], 'Z2' => []]]);
        return $bad([
            'ハプロタイプと欄が違う（ファイルの記録では不明にして知らせる）' => array_values($asked('ino', ['ino' => '++', 'Z_linked' => ['Z1' => ['ino' => 'ino'] + $zw, 'Z2' => $zw]])) === ['+ino', '+ino', '+ino', ''],
            'メスのホモの表記（inoino）は、どこでも inoW' => (function () use ($all) {
                foreach (AgapornisLoci::LOCI as $l => $cfg) if (AgapornisLoci::isSexLinked($l)) foreach (array_keys($cfg['alleles']) as $a) if (!$all($a . 'W', $l, [$l => $a . $a], 'female')) return false;
                return true;
            })(),
            '伴性座位の読みは、その性別の正規の表記か null' => (function () {
                foreach (AgapornisLoci::LOCI as $l => $cfg) if (AgapornisLoci::isSexLinked($l)) foreach (array_keys(AgapornisLoci::genotypeData()['loci'][$l]['genotypes']) as $g) foreach (['male', 'female'] as $sex) {
                    $v = GeneticsCalculator::recordLocusGenotype([$l => $g], $l, $sex);
                    if ($v !== null && !in_array($v, AgapornisLoci::canonicalGenotypes($l)[$sex], true)) return false;
                }
                return true;
            })(),
            '母の INO が inoino と書かれていても、その息子の組を評価できる' => (function () {
                $ask = function (string $g) {
                    $bird = fn(string $id, string $sex, string $c, array $gt, array $p = []) => ['id' => $id, 'sex' => $sex, 'genotype' => $gt, 'observed' => ['baseColor' => $c], 'pedigree' => $p];
                    [$son, $hen] = [$bird('s', 'male', 'green', ['unknown_loci' => ['ino']], ['dam' => 'm']), $bird('q', 'female', 'green', ['ino' => '+W'])];
                    return (new PairEvaluator([$bird('m', 'female', 'lutino', ['ino' => $g]), $son, $hen]))->evaluate($son, $hen, true);
                };
                return $ask('inoino') === $ask('inoW');
            })(),
            'メスの Z' => $all('inoW', 'ino', ['Z_linked' => ['Z1' => ['ino' => 'ino'] + $zw, 'Z2' => null]], 'female'),
            '相の決まっていない組: 配合計算が並べ方を平均する組と同じ' => (function () use ($calc, $zw) {
                foreach ([['ino' => '+ino', 'cinnamon' => '+cin'], ['ino' => '+ino'], ['dark' => 'Dd', 'parblue' => '+aq'], ['Z_linked' => ['Z1' => ['ino' => 'ino', 'cinnamon' => 'cin'] + $zw, 'Z2' => $zw]],
                    ['Z_linked' => ['Z1' => ['ino' => 'ino', 'cinnamon' => 'cin'] + $zw, 'Z2' => $zw], 'phase_known' => false]] as $i => $g) {
                    $open = (new BirdRecord(['sex' => 'male', 'genotype' => $g]))->view()['phaseOpen'];
                    $averaged = array_column(array_filter($calc($g)['assumptions'], fn($a) => $a['code'] === 'phase_unknown'), 'group');
                    if ($open !== $averaged || (bool)$open !== in_array($i, [0, 2, 4], true)) return false;
                }
                return (new BirdRecord(['sex' => 'female', 'genotype' => ['ino' => 'inoW', 'cinnamon' => 'cinW']]))->view()['phaseOpen'] === [];
            })(),
            '食い違う・オスなのに1本しか無い座位も不明' => (function () use ($uk, $zw, $fixed, $loci) {
                $r = fn(array $g) => $fixed($g)[$uk];
                return $r(['ino' => '++', 'cinnamon' => '+cin', 'Z_linked' => ['Z1' => ['ino' => 'ino', 'cinnamon' => 'cin'], 'Z2' => []]]) === array_values(array_diff($loci, ['cinnamon'])) && $r(['ino' => 'inoW', 'Z_linked' => ['Z1' => ['ino' => 'ino'] + $zw, 'Z2' => null]]) === $loci;
            })(),
            'メスの Z は1本: 2本目が同じなら1本として読み、違う座位は不明' => (function () use ($fixed, $zw, $uk) {
                $z = ['ino' => 'ino'] + $zw; $g = $fixed(['Z_linked' => ['Z1' => $z, 'Z2' => $z]], 'female'); $odd = $fixed(['Z_linked' => ['Z1' => $z, 'Z2' => $zw]], 'female');
                return $g['Z_linked']['Z2'] === null && $g['Z_linked']['Z1']['ino'] === 'ino' && in_array('ino', $odd[$uk], true) && !in_array('cinnamon', $odd[$uk], true) && !isset($odd['ino']);
            })(),
            '組を外しても、両方のアレルが読めた座位は欄に残す' => ($fixed(['Z_linked' => ['Z1' => ['ino' => 'ino'], 'Z2' => ['ino' => 'ino']]])['ino'] ?? null) === 'inoino',
            'ほかの組に書かれた座位は、書かれていない座位と同じ（不明として扱う）' => (function () use ($calc, $uk) {
                $about = function (array $extra) use ($calc, $uk) {
                    $g = ['autosomal_1' => ['chr1' => ['dark' => 'd', 'parblue' => '+'] + $extra, 'chr2' => ['dark' => 'd', 'parblue' => '+'] + $extra], $uk => []];
                    $r = $calc($g); return [$r['phenotype'] ?? null, $r['assumptions'] ?? null];
                };
                return $about([])[0] !== null && $about(['ino' => 'ino']) === $about([]);
            })(),
            '2つ目の組だけがそろっていなくても外す（1つ目の組が無い・そろっている）' => (function () use ($fixed, $zw) {
                $a1 = ['autosomal_1' => ['chr1' => ['dark' => 'D', 'parblue' => '+'], 'chr2' => ['dark' => 'd']]];
                $without = $fixed($a1); $with = $fixed($a1 + ['Z_linked' => ['Z1' => $zw, 'Z2' => $zw]]);
                return !isset($without['autosomal_1']) && !isset($with['autosomal_1']) && isset($with['Z_linked']) && $without['dark'] === 'Dd' && $with['dark'] === 'Dd';
            })(),
            'ほかの組に書かれた座位は読まない' => GeneticsCalculator::recordLocusGenotype(['autosomal_1' => ['chr1' => ['ino' => 'ino'], 'chr2' => ['ino' => 'ino']], 'ino' => '+ino'], 'ino', 'male') === '+ino',
            '片方のアレルしか無い組は、不明にして外す（配合計算が止まらない）' => !isset($kept['Z_linked']) && in_array('ino', $kept[$uk], true) && isset($calc($kept)['phenotype']) && $fixed($kept) == $kept,
        ]);
    });
    // 同じ1羽の答えが、画面（血統書・健康評価・家系推定・計画・配合の下書き）によって違わないこと
    $reg('One bird, one answer: sex, phase, look and recorded values are read by the same rule on every screen', function () use ($bad) {
        $loci = array_keys(AgapornisLoci::LOCI); $uk = AgapornisLoci::RECORD_UNKNOWN_LOCI; $colours = array_keys(AgapornisLoci::colours());
        $wild = fn(string $s) => array_map(fn($l) => AgapornisLoci::wildGenotype($l, $s), array_combine($loci, $loci));
        $bird = fn(string $id, string $s, array $g, string $c = '', array $p = []) => ['id' => $id, 'sex' => $s, 'genotype' => $g, 'observed' => ['baseColor' => $c], 'pedigree' => $p];
        $child = fn(array $b) => (new FamilyEstimatorV3())->estimate(['offspring' => [['phenotype' => $b['observed']] + $b]], 'offspring_0');
        // 性別の分からない個体: 血統書が言い切る値は、家系推定でも 100%
        $unsure = [];
        foreach ($colours as $c) {
            $b = $bird('k', 'unknown', [$uk => $loci], $c); $est = array_column($child($b)['loci'], 'candidates', 'locusKey');
            foreach ((new BirdRecord($b))->view()['certificate'] as $l => [$g]) if ($g !== '' && (array_column($est[$l], 'exactPercent', 'genotype')[$g] ?? 0) < 99.9) $unsure[$c] = $l;
        }
        // 母の性別を書き忘れても、祖先の INO を数え落とさない
        $lutino = fn(string $id, string $s, array $p = []) => $bird($id, $s, [$uk => $loci], 'lutino', $p);
        $risk = function (string $s) use ($lutino, $bird, $loci, $uk) {
            $birds = [$lutino('p', 'male'), $bird('q', $s, ['ino' => 'inoW', $uk => array_values(array_diff($loci, ['ino']))], 'lutino'), $lutino('k', 'male', ['sire' => 'p', 'dam' => 'q']), $lutino('x', 'female')];
            return (new PairEvaluator($birds))->evaluate($birds[2], $birds[3], true)['health']['riskLevel'];
        };
        // 性別不明で取り込んだ記録は、どの伴性の表記の組でも、登録画面と家系推定で読める
        $broken = []; $table = AgapornisLoci::genotypeData()['loci'];
        foreach ([['ino', 'opaline'], ['ino', 'cinnamon'], ['opaline', 'cinnamon']] as [$a, $z]) foreach (array_keys($table[$a]['genotypes']) as $x) foreach (array_keys($table[$z]['genotypes']) as $y) {
            $g = (array)BirdRecord::answer(['do' => 'import', 'bird' => $bird('k', 'unknown', [$a => $x, $z => $y, $uk => []])])['record']['genotype'];
            try { new BirdForm(['sex' => 'unknown', 'known' => array_diff_key(array_intersect_key($g, [$a => 1, $z => 1]), array_flip($g[$uk])), 'colour' => '', 'unknown' => $g[$uk]]); } catch (Throwable $e) { $broken[] = "{$x}/{$y}"; }
            if ($child($bird('k', 'unknown', $g))['confidence']['inconsistentLoci']) $broken[] = "{$x}/{$y}";
        }
        // 父方と母方の祖父が同じ1羽: 相の確率は、家系図でも登録でも同じ
        $full = fn(string $s, array $g) => $g + [$uk => []] + $wild($s); $het = ['dark' => 'Dd', 'parblue' => '+tq'];
        $gen = ['1' => ['male', $het], '2' => ['female', $het], '3' => ['female', []], '4' => ['male', $het], '5' => ['female', ['parblue' => '+tq']], '6' => ['male', $het]];
        $kin = ['4' => ['sire' => '1', 'dam' => '2'], '5' => ['sire' => '1', 'dam' => '3'], '6' => ['sire' => '4', 'dam' => '5']];
        $birds = []; foreach ($gen as $id => [$s, $g]) $birds[$id] = $bird((string)$id, $s, $full($s, $g), '', $kin[$id] ?? []);
        $on = fn(string $id) => ['sex' => $gen[$id][0], 'phenotype' => [], 'genotype' => $birds[$id]['genotype'], 'individual' => $id];
        $map = ['sire_sire' => $on('1'), 'dam_sire' => $on('1'), 'sire_dam' => $on('2'), 'dam_dam' => $on('3'), 'sire' => $on('4'), 'dam' => $on('5'), 'offspring' => [$on('6')]];
        $percents = fn(?array $rows) => array_column($rows['arrangements'] ?? [], 'percent', 'label');
        $drawn = $percents((new FamilyEstimatorV3())->estimate($map, 'offspring_0')['linkage']['autosomal_1'] ?? null);
        $listed = $percents((new GeneticsCalculator())->phasePosterior($birds['6'], (new KinPhases(array_values($birds)))->family('6'))['autosomal_1'] ?? null);
        // 計画の最後の組の注意: 残す子が必ず2因子になる計画
        $dd = fn(string $id, string $s, array $g = []) => $bird($id, $s, $full($s, ['dark' => 'DD'] + $g));
        $last = (new BreedingPlan([$dd('a', 'male', ['dilute' => '+dil']), $dd('b', 'male', ['dilute' => '+dil']), $dd('c', 'female'), $dd('d', 'female')], 'dilute_olive'))->make()['finalHealth'];
        // 相を手で書いた欄は、確かめた並べ方として読まない（取り込みで知らせる）
        $phase = BirdRecord::answer(['do' => 'import', 'bird' => $bird('k', 'male', $full('male', ['dark' => 'Dd', 'parblue' => '+aq', 'a1_phase' => 'cis']), 'darkgreen')]);
        // 観察に書いた濃さは、計画でもダークの遺伝子型
        $df = (new BreedingPlan([['observed' => ['baseColor' => 'lutino', 'darkness' => 'df']] + $bird('a', 'male', []), $bird('b', 'female', [], 'green')], 'olive'))->make()['missing'];
        // 遺伝子型の見た目と、その羽色の名前の見た目は、どの座位でも同じ読み。配合の下書きは、親の仮定を「確かめた値」にしない
        $apart = [];
        foreach ($colours as $c) foreach (AgapornisLoci::SEXES as $s) {
            $g = (new BirdRecord(['sex' => $s, 'genotype' => AgapornisLoci::colours()[$c]['genotype']])); $g = inner($g, 'loci')();
            foreach ($g as $l => $v) {
                $same = [AgapornisLoci::genotypesAlike($l, $g, $s, null, fn() => true), AgapornisLoci::genotypesOfLook($l, ['baseColor' => $c], $s) ?? AgapornisLoci::canonicalGenotypes($l)[$s]];
                sort($same[0]); sort($same[1]); if ($same[0] !== $same[1]) $apart[$c] = $l;
            }
        }
        $draft = fn(string $c) => (new GeneticsCalculator())->calculateOffspring(['f_mode' => 'phenotype', 'f_baseColor' => $c, 'm_mode' => 'phenotype', 'm_baseColor' => $c, 'offspring_records' => '1'])['phenotype'][0]['record']['unknown'];
        return $bad([
            '性別不明の証明書と家系推定 ' . json_encode($unsure) => !$unsure,
            '母の性別' => [$risk('female'), $risk('unknown'), $risk('')] === ['high', 'high', 'high'],
            '性別不明の取り込み ' . implode(' ', array_slice($broken, 0, 5)) => !$broken,
            '同じ祖父の家系の相 ' . json_encode([$drawn, $listed]) => count($drawn) === 2 && $drawn === $listed,
            '計画の最後の組の2因子' => $last['riskLevel'] === 'moderate' && in_array('double_factor', array_column($last['items'], 'rule'), true),
            '相の欄の取り込み' => $phase['unreadable'] === ['a1_phase: cis'] && !isset(((array)$phase['record']['genotype'])['a1_phase']),
            '観察の濃さと計画' => array_column($df, 'status', 'locus') === ['dark' => 'needs_generation'],
            '遺伝子型の見た目 ' . json_encode($apart) => !$apart,
            '配合の下書き' => in_array('violet', $draft('olive'), true) && in_array('violet', $draft('lutino'), true) && !in_array('dark', $draft('olive'), true),
        ]);
    });
    $reg('BirdRecord: old records, imported files, and edits on the family map', function () use ($bad) {
        $loci = array_keys(AgapornisLoci::LOCI); $uk = AgapornisLoci::RECORD_UNKNOWN_LOCI; $pw = AgapornisLoci::RECORD_PHASE_WEIGHTS;
        $answer = fn(string $do, array $bird) => json_decode(json_encode(BirdRecord::answer(['do' => $do, 'bird' => $bird])), true);
        $mig = fn(array $g, string $sex = 'male', array $more = ['observed' => ['baseColor' => 'green', 'source' => 'input']]) => $answer('import', ['sex' => $sex, 'genotype' => $g] + $more)['record'];
        $named = fn(string $name) => $mig(['x' => 1], 'male', ['phenotype' => $name])['observed']['baseColor'];
        $imp = fn(array $g, string $sex = 'male') => $answer('import', ['sex' => $sex, 'genotype' => $g, 'observed' => ['baseColor' => 'green']]);
        $edit = fn(array $g, array $values, array $changed, string $to = 'male', string $sex = 'male') => (new BirdRecord(['sex' => $sex, 'genotype' => $g]))->edit($values, $changed, $to);
        $plain = fn(...$a) => array_diff_key($edit(...$a), [$uk => 1]);
        $two = ['ino' => '+ino', 'cinnamon' => '+cin']; $new = ['Z_linked' => ['Z1' => [], 'Z2' => []]];
        $z = ['Z_linked' => ['Z1' => ['ino' => 'ino', 'cinnamon' => '+', 'opaline' => '+'], 'Z2' => ['ino' => '+', 'cinnamon' => 'cin', 'opaline' => '+']], 'phase_known' => true, $pw => ['autosomal_1' => [[['dark' => 'D', 'parblue' => 'aq'], ['dark' => 'd', 'parblue' => '+'], 0.86], [['dark' => 'D', 'parblue' => '+'], ['dark' => 'd', 'parblue' => 'aq'], 0.14]]], 'dark' => 'Dd'];
        // 取り込んだ記録は、必ず「不明」の一覧を持つ（書かれていない座位・野生型か確かめていない座位も載る）
        $but = fn(string ...$known) => array_values(array_diff($loci, $known));
        $junk = $imp(['parblue' => 'zz', 'violet' => ['a'], 'dark' => 'unknown', 'edged' => true, 'ino' => '+ino', 'Z_linked' => ['Z1' => ['ino' => 'QQ', 'opaline' => 'op'], 'Z2' => []]]);
        return $bad([
            '座位の欄だけの記録は、正規の表記にそろえ、書かれていない座位を「不明」の一覧に載せるだけ（ハプロタイプ・相・座位の値を作らない）' => $mig(['dark' => 'Dd', 'parblue' => 'aq+', 'ino' => '+ino', 'cinnamon' => '+cin'])['genotype'] === ['dark' => 'Dd', 'parblue' => '+aq', 'ino' => '+ino', 'cinnamon' => '+cin', $uk => $but('dark', 'parblue', 'ino', 'cinnamon')],
            '一覧の無い記録の野生型は、確かめた値か分からないので「不明」' => $mig(['dark' => 'Dd', 'violet' => 'vv'])['genotype'][$uk] === $but('dark'),
            '旧い形の印（_legacy・相の指定）は読まない' => ($r = $answer('import', ['sex' => 'male', 'phase' => 'cis_cin_ino', 'observed' => ['baseColor' => 'green', 'source' => 'input'], 'genotype' => $two + ['_legacy' => ['violet' => 'Vv']]]))['view']['phaseOpen'] === ['Z_linked'] && $r['view']['recorded']['violet'] === '' && !isset($r['record']['genotype']['phase_known']),
            '羽色は、書かれたまま読む（グリーンを遺伝子型から作り直さない）' => $mig(['parblue' => 'aqaq'], 'male', ['observed' => ['baseColor' => 'green']])['observed'] === ['baseColor' => 'green', 'source' => AgapornisLoci::LOOK_BY['seen']],
            '性別不明の Z は、書かれた値のまま残す（2因子を1因子にしない）' => $mig(['opaline' => 'opop'], 'unknown')['genotype']['opaline'] === 'opop' && $mig(['opaline' => 'opW'], 'unknown')['genotype']['opaline'] === 'opW',
            '登録と同じ形の記録は変えない' => $mig(['dark' => 'Dd', $uk => $but('dark')])['genotype'] === ['dark' => 'Dd', $uk => $but('dark')] && $mig($z)['genotype'] == $z + ['ino' => '+ino', 'cinnamon' => '+cin', $uk => $but('dark', 'ino', 'cinnamon')],
            'ハプロタイプにだけ書いてある座位を欄にも書き、欄の値と違えば不明にする' => !isset($mig($z + ['ino' => 'inoino'])['genotype']['ino']) && $mig($z)['genotype']['ino'] === '+ino' && !isset($mig($z + ['ino' => '++', $uk => ['ino']])['genotype']['ino'])
                && $mig(['autosomal_1' => ['chr1' => ['dark' => 'D', 'parblue' => '+'], 'chr2' => ['dark' => 'd', 'parblue' => '+']], 'dark' => 'Dd', $uk => []])['genotype']['dark'] === 'Dd',
            '羽色の名前から' => $named('') === '' && $named('だれも知らない色') === '' && $named('ダークグリーン') === 'darkgreen' && $named('LUTINO') === 'lutino' && $named('DF Violet Aqua') === 'df_violet_aqua' && $named('Dark Green (ALBS: Medium Green)') === 'darkgreen'
                && $named('Green split aqua') === '' && $named('aqua df') === '' && $named('pale-headed') === '',
            '羽色に出ているのに書かれていない座位は、野生型と読まない' => (function () use ($mig, $uk, $but) {
                $pallid = ['observed' => ['baseColor' => 'pallid_green']]; $u = fn(array $g, array $more) => $mig($g, 'male', $more)['genotype'][$uk] ?? null;
                return in_array('ino', $u(['parblue' => '++'], $pallid), true) && $u([], $pallid) === $but() && in_array('ino', $u(['parblue' => '++', $uk => []], $pallid), true);
            })(),
            '性別不明で、Z が1本の値と2本の値が混ざる記録は読まない' => (function () use ($imp) {
                $r = $imp(['opaline' => '+op', 'cinnamon' => 'cinW'], 'unknown'); $ok = $imp(['opaline' => 'opop', 'cinnamon' => 'cinW', 'ino' => '++'], 'unknown');
                return array_diff($r['unreadable'], ['opaline: +op', 'cinnamon: cinW']) === [] && count($r['unreadable']) === 2 && $ok['unreadable'] === [] && $ok['record']['genotype']['cinnamon'] === 'cinW'
                    && count($imp(['opaline' => '+op', 'cinnamon' => 'cinW', 'ino' => 'inoino'], 'unknown')['unreadable']) === 3 && count($imp(['opaline' => '+W', 'ino' => '+pld'], 'unknown')['unreadable']) === 2 && $imp(['opaline' => '+op', 'cinnamon' => '+cin'], 'unknown')['unreadable'] === [];
            })(),
            '育成計画・推定・繁殖計画の断りは、配合と同じ形（errors の符号）' => (new PathFinder())->findPath('nosuch') === ['errors' => [['code' => 'colour_unknown', 'value' => 'nosuch']]]
                && (new BreedingPlan([], 'nosuch'))->make() === (new PathFinder())->findPath('nosuch')
                && array_map(fn($a) => (new GenotypeEstimator())->estimate(...$a)['errors'][0]['code'] ?? null, [['x', 'green', 'none'], ['male', '', 'none'], ['male', 'nosuch', 'none'], ['male', 'green', 'none']]) === ['sex_unknown', 'colour_missing', 'colour_unknown', null],
            'ALBS が別の色に使う名前' => ($twice = inner('AgapornisLoci', 'namesAlbsUsesElsewhere')())['Dark Green'] === ['darkgreen', 'olive'] && count($twice) === 6 && !isset($twice['Green']),
            '外から届いた濃さは、ダークの遺伝子型になる（羽色の記録には残さない）' => (function () use ($mig, $uk) {
                $of = function (array $g, string $c, string $d) use ($mig, $uk) { $r = $mig($g, 'male', ['observed' => ['baseColor' => $c, 'darkness' => $d]]); return isset($r['observed']['darkness']) ? '写し' : (in_array('dark', $r['genotype'][$uk] ?? [], true) ? '?' : $r['genotype']['dark'] ?? '無し') . count($r['genotype'][$uk] ?? []); };
                return [$of([$uk => ['dark']], 'darkgreen', 'sf'), $of([$uk => ['ino']], 'darkgreen', 'sf'), $of([], 'olive', 'DF'), $of([], 'darkgreen', 'none'), $of(['dark' => 'dd', $uk => []], 'green', 'sf'), $of(['dark' => 'dd'], 'lutino', 'sf'), $of([], 'green', 'sf')]
                    === array_map(fn($v) => $v . (count(AgapornisLoci::LOCI) - ($v === '?' ? 0 : 1)), ['Dd', 'Dd', 'DD', '?', 'dd', 'Dd', '?']);
            })(),
            '外から届いた濃さ: 記録と同じなら黙り、「不明」なら使わず、記録と違えば断って記録を残す' => (function () use ($answer, $uk) {
                $of = function (array $g, string $d) use ($answer) { $r = $answer('import', ['sex' => 'male', 'genotype' => $g, 'observed' => ['baseColor' => 'lutino', 'darkness' => $d]]); return [(array)$r['refused'], $r['record']['genotype']['dark'] ?? null]; };
                return $of(['dark' => 'Dd', $uk => []], 'sf') === [[], 'Dd'] && $of([$uk => ['dark']], 'sf')[0] === [] && $of(['dark' => 'DD', $uk => []], 'sf') === [['dark_conflict' => 'sf'], 'DD']
                    && $of(['dark' => 'DD'], 'sf') === [['dark_conflict' => 'sf'], 'DD'] && $of(['dark' => 'dd', $uk => []], 'sf') === [['dark_conflict' => 'sf'], 'dd'];
            })(),
            '取り込み: 読めない値は不明に' => $junk['unreadable'] === ['parblue: zz', 'violet: …', 'edged: true', 'ino: QQ'],
            '取り込み: 羽色と遺伝子型の食い違いを言う' => (function () use ($uk) {
                $clash = fn(string $colour, array $g, string $sex = 'male') => GeneticsCalculator::recordClashes(['sex' => $sex, 'genotype' => $g, 'observed' => ['baseColor' => $colour]]);
                return [$clash('green', ['parblue' => 'aqaq']), $clash('aqua', ['parblue' => 'aqaq']), $clash('green', ['parblue' => 'aq+']), $clash('green', ['parblue' => 'aqaq', $uk => ['parblue']]), $clash('green', []), $clash('', ['parblue' => 'aqaq']),
                    $clash('green', ['parblue' => 'aqaq'], 'unknown'), GeneticsCalculator::recordClashes([]), $clash('green', ['ino' => 'inoW'], 'female'), $clash('green', ['parblue' => 'zz']), $clash('green', ['dark' => 'DD', 'parblue' => 'zz']), $clash('green', ['parblue' => 'aq+'], 'unknown')]
                    === [true, false, false, false, false, false, true, false, true, false, true, false];
            })(),
            '取り込み: 2本目だけのハプロタイプ' => $imp(['Z_linked' => ['Z1' => null, 'Z2' => ['ino' => 'QQ']]])['unreadable'] === ['ino: QQ'],
            '取り込み: 不明の一覧（片方のアレルしか無い座位も）' => array_values(array_intersect($loci, $junk['record']['genotype'][$uk])) === $loci && !isset($junk['record']['genotype']['parblue']) && $junk['view']['recorded']['opaline'] === '',
            '「不明」の座位は値を持たない（取り込み・登録・編集）' => (function () use ($imp, $edit, $uk) {
                foreach ([$imp(['parblue' => '++', 'dark' => 'Dd', $uk => ['parblue', 'violet']])['record']['genotype'], $edit(['parblue' => 'aqaq', 'violet' => 'vv', $uk => ['violet']], ['parblue' => '', 'violet' => ''], ['parblue']),
                    (new BirdForm(['sex' => 'male', 'known' => ['dark' => 'Dd'], 'unknown' => ['parblue'], 'colour' => 'darkgreen']))->record()['genotype']] as $g) if (array_intersect(array_keys($g), $g[$uk])) return false;
                return true;
            })(),
            '取り込み: 長い値は切る・読めない値は一覧に載る' => $imp(['parblue' => 'aq+'])['unreadable'] === [] && $imp(['parblue' => str_repeat('あ', 30)])['unreadable'] === ['parblue: ' . str_repeat('あ', 20)] && $imp(['ino' => '?', $uk => ['dark']], 'female')['record']['genotype'][$uk] === $loci && !isset($imp(['ino' => '?'], 'female')['record']['genotype']['ino']),
            '編集: 触らなければ元のまま' => $edit($z, ['ino' => 'x'], []) === $z && $edit($z, [], ['zz']) === $z,
            '編集: 触った組の相を捨て、ほかの座位を写す' => $plain($z, ['ino' => 'inoino'], ['ino']) == [$pw => $z[$pw], 'dark' => 'Dd', 'cinnamon' => '+cin', 'ino' => 'inoino'] && $plain($z, ['violet' => 'Vv'], ['violet']) == $z + ['violet' => 'Vv']
                && $plain($z + ['autosomal_1' => ['chr1' => ['dark' => 'D', 'parblue' => '+'], 'chr2' => ['dark' => 'd', 'parblue' => '+']]], ['dark' => 'DD'], ['dark']) == ['dark' => 'DD'] + array_diff_key($z, [$pw => 1]),
            '編集: 空にした座位の値は残さない' => $plain(['violet' => 'VV'], ['violet' => ''], ['violet']) === [] && $plain(['parblue' => '++'], ['parblue' => 'aq+'], ['parblue']) === ['parblue' => '+aq'],
            '編集: 性別を替えると伴性の座位も画面の値' => $plain(['ino' => '+ino', 'dark' => 'Dd'], ['ino' => 'inoW'], [], 'female') === ['dark' => 'Dd', 'ino' => 'inoW'],
            '編集: 不明の一覧' => $edit(['dark' => 'Dd', $uk => ['ino', 'violet']], ['violet' => 'Vv', 'dark' => ''], ['violet', 'dark'])[$uk] === $but('violet'),
            '編集: 一覧の無い記録は、確かめていない座位を不明とする' => $edit(['dark' => 'Dd', 'ino' => '++'], ['violet' => 'Vv'], ['violet'])[$uk] === array_values(array_diff($loci, ['dark', 'violet'])),
            '取り込んだ記録は、遺伝子型が書いてなくても「不明」の一覧を持つ' => array_map(fn($g) => $answer('import', ['sex' => 'male', 'observed' => ['baseColor' => 'green']] + $g)['record']['genotype'], [[], ['genotype' => []], ['genotype' => null]]) === array_fill(0, 3, [$uk => $loci]),
            '答えの形' => array_keys($answer('view', ['genotype' => []])) === ['view'] && json_encode(BirdRecord::answer(['do' => 'colour', 'bird' => ['sex' => 'male', 'genotype' => []]])['record']) === json_encode(['genotype' => [$uk => $loci], 'observed' => ['baseColor' => 'green', 'source' => 'genotype'], 'renamed' => true])
                && json_encode(BirdRecord::asObject([$uk => [], 'phase_weights' => [], 'Z_linked' => ['Z1' => [], 'Z2' => null]])) === '{"' . $uk . '":[],"phase_weights":{},"Z_linked":{"Z1":{},"Z2":null}}',
            '壊れた入力' => $answer('import', ['sex' => 5, 'genotype' => 'x', 'observed' => 'y', 'phenotype' => []])['unreadable'] === [] && isset(BirdRecord::answer(['bird' => 'x'])['view']),
        ]);
    });
    // 生き残りを塞ぐ試験: 自動で作った誤り（auto-mutation）のうち、どの試験も通っていなかった道
    $reg('Paths no other check walked: gametes, record merging, import, certificate and the answer cut to its fields', function () use ($bad) {
        $loci = array_keys(AgapornisLoci::LOCI); $U = AgapornisLoci::RECORD_UNKNOWN_LOCI;
        $wild = array_combine($loci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, 'male'), $loci));
        // 二重組換えを仮に置いても、確率の和は 1 のまま、隣どうしの組換え率も変わらない
        $z = array_values(AgapornisLoci::sexLinkedLoci()); $by = [];
        foreach (inner('GametesGenerator', 'crossovers')($z, 0.01) as [$breaks, $p]) $by[implode($breaks)] = $p;
        $near = fn(float $a, float $b) => abs($a - $b) < 1e-9;
        // 片方の記録で Z の座位が不明でも、常染色体の組の相は合わせる
        $linked = ['autosomal_1' => ['chr1' => ['dark' => 'D', 'parblue' => 'aq'], 'chr2' => ['dark' => 'd', 'parblue' => '+']], 'phase_known_autosomal_1' => true, 'dark' => 'Dd', 'parblue' => '+aq', 'cinnamon' => '++', $U => []];
        $merged = GeneticsCalculator::mergeRecords(['sex' => 'male', 'genotype' => [$U => ['dark', 'parblue', 'cinnamon']]], ['sex' => 'male', 'genotype' => $linked])['genotype'];
        $import = fn(array $bird) => json_decode(json_encode(BirdRecord::answer(['do' => 'import', 'bird' => ['sex' => 'male'] + $bird])), true);
        $source = fn(string $colour, string $by) => $import(['genotype' => $wild + [$U => []], 'observed' => ['baseColor' => $colour, 'source' => $by]])['record']['observed']['source'] ?? null;
        $chr = fn(string $ino) => ['ino' => $ino, 'cinnamon' => '+', 'opaline' => '+'];
        $blank = $import(['genotype' => ['ino' => '', 'dilute' => '', 'Z_linked' => ['Z1' => $chr('ino'), 'Z2' => $chr('+')], $U => []] + $wild, 'observed' => ['baseColor' => 'green']])['record']['genotype'];
        $twoNames = fn(array $bird) => $import(['genotype' => [$U => $loci]] + $bird)['refused']['twoNames'] ?? null;
        $said = fn(string $colour) => array_map(fn($x) => $x[1], inner(new BirdRecord(['sex' => 'unknown', 'genotype' => [$U => $loci], 'observed' => ['baseColor' => $colour]]), 'certificate')());
        $infer = function (array $places) {
            $birds = array_map(fn($at) => ['position' => $at, 'sex' => $at === 'dam' ? 'female' : 'male', 'observed' => ['baseColor' => 'green'], 'genotype' => []], $places);
            try { Api::answer(['action' => 'infer', 'target' => 'sire', 'birds' => $birds]); return 'answered'; } catch (InvalidArgumentException $e) { return $e->getMessage(); }
        };
        // 見た目に出ている座位（シナモン）の後ろの座位（INO）のスプリットも、子の一覧に出る
        $cross = ['f_mode' => 'genotype', 'm_mode' => 'genotype'];
        foreach (['f' => 'male', 'm' => 'female'] as $p => $sex) foreach ($loci as $l) $cross["{$p}_$l"] = AgapornisLoci::wildGenotype($l, $sex);
        $sons = array_values(array_filter((new GeneticsCalculator())->calculateOffspring(['f_cinnamon' => 'cincin', 'f_ino' => '+ino', 'm_cinnamon' => 'cinW'] + $cross)['phenotype'], fn($r) => $r['sex'] === 'male'));
        $notation = AgapornisLoci::genotypeData()['loci']; $odd = [];
        foreach (AgapornisLoci::genotypeData()['colorName']['parts'] as $part => $rule) foreach ($rule['genotypes'] ?? [] as $g)
            if (!array_filter($notation, fn($d) => ($d['genotypes'][$g]['canonical'] ?? null) === $g)) $odd[] = "$part: $g";
        // 「不明」の一覧: ハプロタイプの2本目だけに変異があっても、前の組が書かれていなくても、不明の座位は野生型の印にする
        $emptied = fn(array $genotype, string $l) => GeneticsCalculator::listUnknown($genotype, [$l]);
        $second = $emptied(['Z_linked' => ['Z1' => $chr('+'), 'Z2' => $chr('ino')]], 'ino'); $other = $emptied(['autosomal_1' => ['chr1' => ['dark' => 'D', 'parblue' => '+'], 'chr2' => ['dark' => 'D', 'parblue' => '+']]], 'dark');
        // これから置く座位（組の最初の座位）の後ろの座位も、座位ごとの欄から読む
        $placed = inner(new GeneticsCalculator(), 'storedPair')(['Z_linked' => ['Z1' => ['opaline' => 'op'], 'Z2' => ['opaline' => '+']], 'ino' => 'inoino', 'cinnamon' => '++', 'opaline' => '+op', $U => []], 'Z_linked', 'cinnamon');
        $form = (new BirdForm(['sex' => 'male', 'known' => [], 'unknown' => $loci, 'colour' => 'aqua']))->among([['id' => 'a', 'sex' => 'female'], ['id' => 'b', 'sex' => 'female']], 'a');
        return $bad([
            'a floor on double crossovers keeps the total at 1' => $near(array_sum($by), 1.0) && $by['12'] > 0,
            'and keeps the rate of both neighbouring pairs' => $near($by['1'] + $by['12'], AgapornisLoci::rate($z[0], $z[1])) && $near($by['2'] + $by['12'], AgapornisLoci::rate($z[1], $z[2])),
            'the field of a look: a colour typed in, or the colour of a record' => [GeneticsCalculator::lookField('f', 'phenotype'), GeneticsCalculator::lookField('f', GeneticsCalculator::PARENT_MODES['record'])] === ['f_baseColor', 'f_db_baseColor'],
            'merging two records: a group that cannot be merged does not stop the next group' => isset($merged['autosomal_1']) && ($merged['phase_known_autosomal_1'] ?? null) === true,
            'import: a look said to come from the genotype is one only if it is the colour of that genotype' => [$source('green', 'genotype'), $source('green', 'input'), $source('aqua', 'genotype')] === ['genotype', 'input', 'input'],
            'import: an empty field is unknown, unless the haplotypes say the value' => $blank[$U] === ['dilute'] && $blank['ino'] === '+ino',
            'import: a colour name with two readings is reported, whichever field holds it' => [$twoNames(['observed' => ['baseColor' => 'Dark Green']]), $twoNames(['phenotype' => 'Dark Green'])] === ['Dark Green', 'Dark Green'],
            'certificate of a bird of unknown sex: INO that shows is narrowed, a locus nothing speaks of is unknown' => [$said('lutino')['ino'], $said('green')['ino'], $said('green')['dark']] === ['narrowed', 'unknown', 'sure'],
            'the bird on the form takes its own place among the records, and only that place' => [$form[0]['sex'], $form[1]['sex'], $form[0]['observed']['baseColor']] === ['male', 'female', 'aqua'],
            'family map: two birds at one position are refused, chicks too' => [$infer(['sire', 'sire']), $infer(['sire', 'offspring_0', 'offspring_0'])] === ['two birds at one position', 'two birds at one position'],
            // 番号が同じで中身の違う記録: 計画・組の評価・相の推定は、後ろの1羽だけで答えずに断る（以前は、計画が落ちるか同じ組を2度出した）。中身も同じ記録は、1羽として読む
            'a list with two different records under one id is refused, the same record twice is one bird' => (function () {
                $full = function (string $sex, array $g) { foreach (array_keys(AgapornisLoci::LOCI) as $l) $g += [$l => AgapornisLoci::wildGenotype($l, $sex)]; return $g + [AgapornisLoci::RECORD_UNKNOWN_LOCI => []]; };
                $b = fn(string $id, string $sex, array $g) => ['id' => $id, 'sex' => $sex, 'inbreedingGen' => 0, 'pedigree' => ['sire' => "p$id", 'dam' => "q$id"], 'observed' => ['baseColor' => ''], 'genotype' => $full($sex, $g)];
                [$m, $other, $f] = [$b('m', 'male', ['parblue' => 'aqaq']), $b('m', 'male', []), $b('f', 'female', ['parblue' => 'aqaq'])];
                $said = function (array $in) { try { return Api::answer($in); } catch (InvalidArgumentException $e) { return $e->getMessage(); } };
                $twice = $said(['action' => 'plan', 'birds' => [$m, $m, $f], 'targetKey' => 'aqua']);
                // R19-4-2: 父の番号 "7" と "07"・世代数 0 と false は、別の記録。鍵の並びだけが違う記録は、同じ記録。R19-4-3: 登録画面の問い（form）も断る
                $seven = ['pedigree' => ['sire' => '7', 'dam' => 'qm']] + $m; $oh = ['pedigree' => ['sire' => '07', 'dam' => 'qm']] + $m; $no = ['inbreedingGen' => false] + $m;
                $loose = [$said(['action' => 'plan', 'birds' => [$seven, $oh, $f], 'targetKey' => 'aqua']), $said(['action' => 'plan', 'birds' => [$oh, $seven, $f], 'targetKey' => 'aqua']), $said(['action' => 'plan', 'birds' => [$m, $no, $f], 'targetKey' => 'aqua']),
                    $said(['action' => 'form', 'items' => [['sex' => 'male', 'colour' => 'green', 'known' => [], 'unknown' => [], 'id' => 'x', 'birds' => [$m, $other, $f]]]])];
                $turned = $said(['action' => 'plan', 'birds' => [$m, array_reverse($m, true), $f], 'targetKey' => 'aqua']);
                if ($loose !== array_fill(0, 4, 'two birds with one id') || !is_array($turned) || count($turned['pairs']) !== 1) return false;
                return [$said(['action' => 'plan', 'birds' => [$m, $other, $f], 'targetKey' => 'aqua']), $said(['action' => 'plan', 'birds' => [$other, $m, $f], 'targetKey' => 'aqua']),
                    $said(['action' => 'pair', 'sire' => $m, 'dam' => $f, 'birds' => [$m, $other, $f], 'plan' => true]), $said(['action' => 'phases', 'birds' => [$m, $other, $f], 'id' => 'm'])] === array_fill(0, 4, 'two birds with one id')
                    && is_array($twice) && count($twice['pairs']) === 1;
            })(),
            // 番号の無い個体は、ほかのどの個体とも別の個体: 登録に番号「(sire)」の雄とその娘 d が居ても、番号の無い別の雄 × d は、父と娘ではない（以前は、仮の番号と同じ文字で、同じ1羽と読んだ）
            'a bird without an id is nobody else, whatever ids the list holds' => (function () {
                $full = function (string $sex) { $g = []; foreach (array_keys(AgapornisLoci::LOCI) as $l) $g[$l] = AgapornisLoci::wildGenotype($l, $sex); return $g + [AgapornisLoci::RECORD_UNKNOWN_LOCI => []]; };
                $b = fn(?string $id, string $sex, array $up) => ($id === null ? [] : ['id' => $id]) + ['sex' => $sex, 'inbreedingGen' => 0, 'pedigree' => $up, 'observed' => ['baseColor' => 'green'], 'genotype' => $full($sex)];
                $named = $b('(sire)', 'male', ['sire' => 'p1', 'dam' => 'q1']); $d = $b('d', 'female', ['sire' => '(sire)', 'dam' => 'q2']);
                $e = Api::answer(['action' => 'pair', 'sire' => $b(null, 'male', ['sire' => 'p3', 'dam' => 'q3']), 'dam' => $d, 'birds' => [$named, $d], 'plan' => true]);
                $own = Api::answer(['action' => 'pair', 'sire' => $named, 'dam' => $d, 'birds' => [$named, $d], 'plan' => true]);
                // R19-4-4: 相手が一覧に居なくても同じ。父母の記録の無い2羽は、片方の番号が仮の番号と同じ文字でも、血縁なし（以前は F 0.5 で断った）
                $lone = fn(?string $sire, ?string $dam) => (fn($r) => [$r['f'], $r['validation']['stop']])(Api::answer(['action' => 'pair', 'sire' => $b($sire, 'male', []), 'dam' => $b($dam, 'female', []), 'birds' => [], 'plan' => true]));
                return [$e['f'], $e['validation']['stop']] === [0.0, null] && [$own['f'], $own['validation']['rule']] === [0.25, 'danger']
                    && $lone(null, '(sire)') === [0.0, null] && $lone('(dam)', null) === [0.0, null] && $lone(null, null) === [0.0, null];
            })(),
            // どの組にも健康の注意が付く大きな群れ（手で入れた続けがけの世代数のある 120 羽・1世代では出ない目標）の2世代の計画は、12 秒かからない
            // （以前は、もう見つけた組と同じ良さで並びが後ろの組も、全部の健康を調べた: 80 羽で 20 秒、160 羽で時間の上限を超えた）
            'a two-generation plan for a large flock where every pair carries a note stays fast' => (function () {
                $flock = [];
                for ($i = 0; $i < 120; $i++) {
                    $sex = AgapornisLoci::SEXES[$i % 2 ? 1 : 0]; $g = ($i >> 1) % 2 ? ['parblue' => '+aq'] : ['dilute' => '+dil'];
                    $g['dark'] = ['dd', 'Dd', 'DD'][$i % 3]; $g['violet'] = ['vv', 'Vv'][($i >> 2) % 2];
                    foreach (array_keys(AgapornisLoci::LOCI) as $l) $g += [$l => AgapornisLoci::wildGenotype($l, $sex)];
                    $flock[] = ['id' => "b$i", 'sex' => $sex, 'inbreedingGen' => 3, 'pedigree' => ['sire' => "p$i", 'dam' => "q$i"], 'observed' => ['baseColor' => ''], 'genotype' => $g + [AgapornisLoci::RECORD_UNKNOWN_LOCI => []]];
                }
                $began = microtime(true); $plan = Api::answer(['action' => 'plan', 'birds' => $flock, 'targetKey' => 'dilute_aqua']);
                return $plan['generations'] === 2 && count($plan['pairs']) > 0 && microtime(true) - $began < 12;
            })(),
            'family map: a mate alone says nothing about the bird, a chick or an ancestor does' => [$infer(['sire', 'dam']), $infer(['sire', 'offspring_0']), $infer(['sire', 'sire_sire'])] === ['need_two', 'answered', 'answered'],
            'offspring list: a locus that shows does not end the list of splits' => count($sons) === 1 && $sons[0]['splits'] === ['ino'],
            'the rules for colour names list each genotype in its canonical notation only' => !$odd,
            'weights that are all 0 are left as they are' => inner('FamilyEstimatorV3', 'rescaled')([['a', 0.0]], 1) === [['a', 0.0]],
            'the list of unknown loci: a mutant on the second chromosome only is cleared too' => $second['Z_linked']['Z2']['ino'] === '+',
            'the list of unknown loci: every linkage group is cleared, also when another group is not written' => $other['autosomal_1']['chr1']['dark'] === 'd' && $other['autosomal_1']['chr2']['dark'] === 'd',
            'a locus about to be placed does not stop the reading of the loci after it' => $placed !== null && $placed[0]['ino'] === 'ino' && $placed[1]['ino'] === 'ino',
            'a colour name shown beside the English one is in the language of the page, and English on the Japanese page' => [GeneticsCalculator::fillText('{shown:lutino}', 'ja', ','), GeneticsCalculator::fillText('{shown:lutino}', 'tl', ',')] === [AgapornisLoci::displayName(AgapornisLoci::colours()['lutino'], 'en'), AgapornisLoci::displayName(AgapornisLoci::colours()['lutino'], 'tl')],
            'a darkness beside a colour that does not say its dark factor is no conflict' => AgapornisLoci::phenotypeConflicts(['baseColor' => 'lutino', 'darkness' => 'df']) === [],
            'an answer cut to its fields: a missing field does not drop the ones after it' => inner('Api', 'pick')(['b' => 1, 'c' => ['x' => 2]], ['a', 'b', 'c' => ['x']]) === ['b' => 1, 'c' => ['x' => 2]],
        ]);
    });
    $reg('Paths no other check walked: breeding plan and pair rules', function () use ($bad) {
        $loci = array_keys(AgapornisLoci::LOCI);
        $wild = array_combine($loci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, 'male'), $loci));
        $score = inner(new BreedingPlan([], 'lutino'), 'geneScore');
        $read = fn(array $genotype, string $sex, string $as) => inner(new BreedingPlan([], 'green'), 'bird')(['id' => 'x', 'sex' => $sex, 'genotype' => $genotype], $as)['assumed'];
        $plan = new BreedingPlan([], 'opaline_cinnamon_green'); $of = inner($plan, 'bird'); $chance = (function ($of) { return fn($m, $f) => $of($m, $f, []); })(inner($plan, 'chanceOf'));
        $sire = $of(['id' => 'm', 'sex' => 'male', 'genotype' => ['cinnamon' => '+cin', 'opaline' => '+op']], 'male'); $dam = $of(['id' => 'f', 'sex' => 'female', 'genotype' => ['dark' => 'dd']], 'female');
        $with = function (array $orders) use ($sire, $dam, $chance) { $sire['readings'][0][2]['Z_linked'] = $orders; return $chance($sire, $dam); };
        $chr = fn(string $cin, string $op) => ['cinnamon' => $cin, 'ino' => '+', 'opaline' => $op];
        $cis = [$chr('cin', 'op'), $chr('+', '+'), 1.0]; $never = [$chr('cin', '+'), $chr('+', 'op'), 0.0];
        // 省いた色が無いのに、省いたと言わない（以前は、数が上限を超えただけで「省いた」と返した）
        mt_srand(3); $whole = 0; $phantom = 0;
        for ($i = 0; $i < 12; $i++) {
            $in = ['f_mode' => 'genotype', 'm_mode' => 'genotype'];
            foreach (['f' => 'male', 'm' => 'female'] as $p => $sex) foreach (AgapornisLoci::LOCI as $l => $cfg) {
                $w = AgapornisLoci::wildAllele($l); $a = (string)array_values(array_diff(array_map('strval', array_keys($cfg['alleles'])), [$w]))[0];
                $in["{$p}_$l"] = !($sex === 'female' && AgapornisLoci::isSexLinked($l)) && mt_rand(0, 9) < 7 ? AgapornisLoci::canonicalGenotype($l, $w . $a) : AgapornisLoci::wildGenotype($l, $sex);
            }
            $r = (new GeneticsCalculator())->calculateOffspring($in + ['offspring_records' => 1]);
            if (abs(array_sum(array_column($r['phenotype'], 'probability')) - 1) >= 1e-9) continue;
            $whole++; if (isset($r['omitted'])) $phantom++;
        }
        // 目標の色そのものから始められる色の全部: その座位の変異だけを除いた色は、どれも一覧にあり、目の色も同じ（auto-mutants.tsv の c9b3a75895 の前提）
        $finder = new PathFinder(); $colours = AgapornisLoci::colours(); $missing = []; $own = 0;
        foreach ($colours as $key => $def) foreach (array_merge(...array_values(inner($finder, 'categorizeRequiredGenes')($def['genotype']))) as $gene) {
            if ($gene['colorKey'] !== (string)$key || !AgapornisLoci::isDominant($gene['type']) || !in_array(AgapornisLoci::wildAllele($gene['locus']), AgapornisLoci::allelesOf($gene['locus'], $gene['allele']), true)) continue;
            $partner = AgapornisLoci::findColorKey([$gene['locus'] => AgapornisLoci::wildGenotype($gene['locus'])] + $def['genotype']); $own++;
            if ($partner === null || $colours[$partner]['eye'] !== $def['eye'] || (inner($finder, 'ownStarter')($def['genotype'], (string)$key)['partner'] ?? null) !== $partner) $missing[] = $key;
        }
        // 羽色だけで入れた親（バイオレットは不明）の子: ダークグリーンに見えても、バイオレット1因子かもしれないので「ダーク1因子と確かめた」と書かない
        $young = (new GeneticsCalculator())->calculateOffspring(['f_mode' => 'phenotype', 'f_baseColor' => 'aqua_dark', 'm_mode' => 'phenotype', 'm_baseColor' => 'lutino', 'offspring_records' => 1])['phenotype'];
        $darkOnes = array_filter($young, fn($r) => $r['colorKey'] === 'darkgreen');
        // 羽色だけで入れた親は2通りに読める。ありえない遺伝子型（確率 0）の行は出さない
        $rows = (new GeneticsCalculator())->calculateOffspring(['f_mode' => 'phenotype', 'f_baseColor' => 'darkgreen', 'm_mode' => 'genotype', 'm_pale_headed' => '+ph', 'no_filter' => 1])['genotype'];
        return $bad([
            'offspring records: a look shared with violet is not written as a confirmed dark factor when a parent may carry violet' => count($darkOnes) === 2 && !array_filter($darkOnes, fn($r) => array_diff(['dark', 'violet'], $r['record']['unknown'])),
            'the genotype list has no row of probability 0' => $rows && min(array_column($rows, 'probability')) > 0,
            'gene score: both copies 100, one copy 50, none 0' => [$score(['ino' => 'inoino'] + $wild), $score(['ino' => '+ino'] + $wild), $score($wild)] === [100, 50, 0],
            'a record without a look: only the loci it does not name are assumed wild' => $read(['dark' => 'Dd'], 'male', 'male') === array_values(array_diff($loci, ['dark'])) && $read(['ino' => '+ino'], 'female', 'female') === array_values(array_diff($loci, ['ino'])),
            'a record of unknown sex whose value fits only the other sex: every locus is assumed, and the plan still answers' => $read(['ino' => 'inoW'], 'unknown', 'male') === $loci,
            'an order of the chromosomes that cannot be is skipped, and the orders after it still count' => $with([$never, $cis]) === $with([$cis]) && $with([$cis])[0] > 0,
            'no pair at all is not "stopped only by the limit on repeated inbreeding"' => inner(new BreedingPlan([], 'aqua'), 'middlePairs')([['locus' => 'parblue', 'alleles' => ['aq'], 'status' => 'needs_generation']]) === ['blocked' => 0, 'limited' => false],
            'a pair with one bird without a number is judged, and is not the same bird' => (new PairEvaluator([]))->validate(['sex' => 'male'], ['id' => 'b', 'sex' => 'female'], true)['rule'] === null,
            'no colour left out: nothing is said about omitted colours' => $whole > 0 && $phantom === 0,
            'every colour that can start from itself has a partner in the list, with the same eyes' => $own > 0 && !$missing,
        ]);
    });
    $reg('Colour input: every locus that the look leaves open is named in the assumptions (all colours, darkness fields and sexes)', function () use ($bad) {
        $read = new ReflectionMethod('GeneticsCalculator', 'phenotypeToGenotype'); $read->setAccessible(true); $calc = new GeneticsCalculator(); $silent = []; $n = 0;
        foreach (array_keys(AgapornisLoci::colours()) as $colour) foreach (['', 'none', 'sf', 'df'] as $dark) foreach (AgapornisLoci::SEXES as $sex) {
            $errors = []; $assumed = [];
            if ($read->invokeArgs($calc, [$colour, $dark, 'f', $sex, &$errors, &$assumed]) === null) continue;
            $n++; $named = array_merge([], ...array_map(fn($a) => $a['loci'] ?? [], $assumed));
            foreach (array_keys(AgapornisLoci::LOCI) as $l) if (AgapornisLoci::observedLocus($l, ['baseColor' => $colour, 'darkness' => $dark]) === null && !in_array($l, $named, true)) $silent[] = "$colour/$dark/$l";
        }
        return $bad(['enough readings are checked: ' . $n => $n > 2500, 'no open locus is passed over in silence: ' . implode(' ', array_slice(array_unique($silent), 0, 4)) => !$silent]);
    });
    $reg('Paths no other check walked: records of one bird, values that do not fit, and family loops solved two steps deep', function () use ($bad) {
        $loci = array_keys(AgapornisLoci::LOCI); $U = AgapornisLoci::RECORD_UNKNOWN_LOCI; $rest = fn(array $g) => $g + [$U => array_values(array_diff($loci, array_keys($g)))];
        $z = fn(string $c, string $i) => ['cinnamon' => $c, 'ino' => $i, 'opaline' => '+'];
        // 先の記録がシナモンを知っている: あとの記録の並べ方ごと写すと、シナモンの値が替わる
        $merged = GeneticsCalculator::mergeRecords(['sex' => 'male', 'genotype' => $rest(['cinnamon' => '+cin'])], ['sex' => 'male', 'genotype' => ['Z_linked' => ['Z1' => $z('+', 'ino'), 'Z2' => $z('+', '+')], 'z_phase' => true] + $rest(['cinnamon' => '++', 'ino' => 'ino+', 'opaline' => '++'])])['genotype'];
        $arranged = inner(new GeneticsCalculator(), 'arrangedKnown')([$U => ['ino', 'cinnamon']], 'Z_linked', [$z('cin', '+'), $z('+', '+')]);
        $cautions = inner(new PathFinder(), 'addFinalCautions')(['lineage_advice_key' => 'k', 'phases' => [['pairings' => [[]]]]], ['dark' => 'DD', 'parblue' => 'tqaq'])['phases'][0]['pairings'][0]['cautions'];
        $own = fn(string $sex, string $value) => inner(innerValue(new PairEvaluator([]), 'line'), 'own')(['sex' => $sex, 'genotype' => $rest(['ino' => $value]), 'observed' => []], 'ino');
        $read = fn(array $genotype) => inner(new BreedingPlan([], 'lutino'), 'bird')(['id' => 'a', 'sex' => 'male', 'genotype' => $genotype, 'observed' => []], 'male')['assumed'];
        $haps = fn($store) => inner(new BirdRecord(['sex' => 'male', 'genotype' => ['Z_linked' => $store]]), 'haplotypes')('Z_linked');
        // 父 tqtq × 母 +aq → 息子 +tq・娘 tqaq → その子 +aq → 母へ戻した子 +aq: そろうので、父の tqtq は残る
        $one = fn(string $id, string $sex, array $kin = [], array $g = []) => ['id' => $id, 'sex' => $sex, 'observed' => ['baseColor' => ''], 'genotype' => $rest($g), 'pedigree' => $kin];
        $ring = [$sire = $one('f', 'male'), $one('m', 'female'), $one('s', 'male', ['sire' => 'f', 'dam' => 'm']), $one('d', 'female', ['sire' => 'f', 'dam' => 'm']), $one('y', 'male', ['sire' => 's', 'dam' => 'd']), $one('back', 'female', ['sire' => 'y', 'dam' => 'm'], ['parblue' => '+aq']), $one('x', 'male', ['sire' => 'f', 'dam' => 'd'])];
        $can = innerValue(new PairEvaluator($ring), 'line')->can($sire, 'parblue');
        // 輪が150組並んでも、確かめ終えた値を解き直さないので、試す回数の上限に届かず、どの輪も x の tqaq を除ける
        $many = []; for ($i = 0; $i < 150; $i++) foreach ([['f', 'male'], ['m', 'female', [], '++'], ['d', 'female', ['f', 'm'], '++'], ['s1', 'male', ['f', 'd']], ['s2', 'female', ['f', 'd']], ['x', 'male', ['s1', 's2']]] as $row) {
            [$id, $sex] = $row; $up = $row[2] ?? []; $many[] = $one($id . $i, $sex, $up ? ['sire' => $up[0] . $i, 'dam' => $up[1] . $i] : [], isset($row[3]) ? ['parblue' => $row[3]] : []);
        }
        $lastOfMany = innerValue(new PairEvaluator($many), 'line')->can(end($many), 'parblue');
        // 登録から選んだ父に、画面で選んだ相
        $crossed = fn(array $phase) => (new GeneticsCalculator())->calculateOffspring(['f_mode' => 'fromdb', 'f_db_id' => 'a', 'f_db_baseColor' => 'green', 'm_mode' => 'genotype', 'f_db_genotype' => json_encode(['cinnamon' => '+cin', 'ino' => '+ino', $U => []] + array_map(fn($l) => AgapornisLoci::wildGenotype($l, 'male'), array_combine($loci, $loci)))] + $phase);
        $phased = array_map(fn($p) => $crossed($p === '' ? [] : ['f_z_phase' => $p]), ['cis', 'trans', '']);
        $summary = fn(array $open) => inner(new FamilyEstimatorV3(), 'confidenceSummary')(array_map(fn($l) => ['locusKey' => $l, 'topPercent' => in_array($l, $open, true) ? 50.0 : 100.0, 'candidates' => in_array($l, $open, true) ? [1, 2] : [1]], $loci), null, null);
        $looks = array_values(inner(new GeneticsCalculator(), 'looksOf')('dilute', ['++' => [0.5, 0.5], 'dildil' => [0.0, 0.5]]));
        $pair = fn(string $g, float $chick) => ['base' => 1.0, 'chicks' => [0 => ['male' => $chick, 'female' => $chick]], 'target' => [$g => 1.0], 'own' => []];
        $table = inner(new FamilyEstimatorV3(), 'jointSum')(['dark' => [$pair('dd', 0.25), $pair('DD', 0.0)]], [0], false);
        return $bad([
            'two records of one bird: a locus the first record knows is not replaced' => array_map(fn($l) => GeneticsCalculator::recordLocusGenotype($merged, $l, 'male'), ['cinnamon', 'ino']) === ['+cin', '+ino'],
            'an arrangement tells only its heterozygous loci' => in_array('ino', $arranged[$U], true) && !in_array('cinnamon', $arranged[$U], true) && $arranged['cinnamon'] === '+cin',
            'the look of a bird without a colour name is still read (darkness alone)' => count(GenotypeEstimator::reading(['darkness' => 'sf'], 'male')) === count($loci),
            'the ancestors named in the texts end where the program follows them' => PageData::fill(['x' => '{ANCESTORS}|{ANCESTOR_TOP}'], 'en', 11, ',', ['grandparents' => 'GP', 'great_grandparents' => 'GGP', 'cert_great_great_grandparents' => 'GGGP'])['x'] === 'GP / GGP|GGP',
            'a locus without two mutations does not stop the caution for the next locus' => array_column($cautions, 'key') === ['pf_caution_two_alleles', 'pf_caution_siblings'],
            'a value the sex cannot have is not read as it is written' => $own('female', 'inoino') === ['inoW'] && !in_array('+W', $own('male', '+W'), true) && !in_array('+ino', $own('female', '+ino'), true),
            'a pair of parents with weight 0 is dropped' => count(inner(new FamilyEstimatorV3(), 'broodWeights')('dark', [['DD', 'dd', 0.0], ['Dd', 'dd', 1.0]], [])) === 1,
            'the plan calls a value it cannot read an assumption' => in_array('parblue', $read(['parblue' => 'zz', $U => []]), true),
            'an arrangement without its first chromosome is not read' => [$haps(['junk' => 1]), $haps(['Z2' => ['ino' => 'ino']])] === [null, null],
            '150 loops in one family are all solved: ' . implode(',', $lastOfMany) => $lastOfMany === ['++', '+aq', '+tq', 'aqaq', 'tqtq'],
            'the phase chosen for a father picked from the birds is used' => in_array('phase_unknown', array_column($phased[2]['assumptions'] ?? [], 'code'), true) && !($phased[0]['assumptions'] ?? []) && !($phased[1]['assumptions'] ?? []) && $phased[0]['genotype'] != $phased[1]['genotype'],
            'two open loci in one linkage group make the product an approximation, one does not' => array_map(fn($open) => $summary($open)['allLociExact'], [['ino', 'opaline'], ['ino', 'dark']]) === [false, true],
            'two records of one bird: the colour written first is kept' => GeneticsCalculator::mergeRecords(['observed' => ['baseColor' => 'green']], ['observed' => ['baseColor' => 'aqua']])['observed'] === ['baseColor' => 'green'],
            'an unknown word for the darkness is refused, not a crash' => (new GeneticsCalculator())->calculateOffspring(['f_mode' => 'phenotype', 'f_baseColor' => 'lutino', 'f_darkness' => 'zz', 'm_mode' => 'genotype'])['errors'] === [['code' => 'darkness_unknown', 'value' => 'zz', 'parent' => 'f']],
            'a text names the world word and its symbol in their own places' => GeneticsCalculator::fillText('{world:edged}|{symbol:edged}', 'en', ',') === 'marbled|mb',
            'a genotype that does not occur in one sex adds nothing to that sex' => array_keys($looks[1]['splits'] ?? []) === [1] && array_keys($looks[1]['values'] ?? []) === [1],
            'the frequencies of rare mutants add up to 1' => !array_filter($loci, fn($l) => abs(array_sum(AgapornisLoci::rareAlleleFrequencies($l)) - 1) > 1e-12),
            'parents the chicks rule out leave no row in the table' => $table[1] === ['dark' => ['dd' => 0.25]],
            'a value that fits the whole loop stays: ' . implode(',', $can) => in_array('tqtq', $can, true),
        ]);
    });
    $reg('Family map: a colour of two eumelanin mutations is refused when neither can show', function () use ($bad) {
        $loci = array_keys(AgapornisLoci::LOCI); $U = AgapornisLoci::RECORD_UNKNOWN_LOCI;
        $rest = fn(array $mix) => [$U => array_values(array_diff($loci, $mix))];
        $wild = fn(array $mix, string $sex) => ['genotype' => array_combine($mix, array_map(fn($l) => AgapornisLoci::wildGenotype($l, $sex), $mix)) + $rest($mix)];
        $unshown = function (string $colour, string $sex, callable $family) use ($loci, $U) {
            $e = new FamilyEstimatorV3(); $mix = AgapornisLoci::eumelaninCombination(AgapornisLoci::colours()[$colour]['genotype']);
            $e->estimate($family($mix) + ['offspring' => [['sex' => $sex, 'phenotype' => ['baseColor' => $colour], 'genotype' => [$U => $loci]]]], 'offspring_0');
            $found = innerValue($e, 'unshown'); sort($found); sort($mix); return $found === $mix;
        };
        $parents = fn(array $mix) => ['sire' => $wild($mix, 'male'), 'dam' => $wild($mix, 'female')];
        $far = fn(array $mix) => $parents($mix) + ['sire_sire' => ['genotype' => ['pied_dom' => 'PiPi', 'ino' => 'inoino'] + $rest($mix)], 'sire_dam' => ['genotype' => ['pied_dom' => 'PiPi', 'ino' => 'inoW'] + $rest($mix)]];
        // 父は ++ の子がいるので、変異を1つしか持てない。その父から出たきょうだいどうしの子に、2種類の変異はそろわない（仮に決める個体が2羽以上要る、血統の輪）
        $one = fn(string $id, string $sex, array $g = [], array $kin = []) => ['id' => $id, 'sex' => $sex, 'observed' => ['baseColor' => ''], 'genotype' => $g + [$U => array_values(array_diff($loci, array_keys($g)))], 'pedigree' => $kin];
        $ring = [$one('f', 'male'), $one('m', 'female', ['parblue' => '++']), $one('d', 'female', ['parblue' => '++'], ['sire' => 'f', 'dam' => 'm']), $one('s1', 'male', [], ['sire' => 'f', 'dam' => 'd']), $one('s2', 'female', [], ['sire' => 'f', 'dam' => 'd']), $last = $one('x', 'male', [], ['sire' => 's1', 'dam' => 's2'])];
        $young = innerValue(new PairEvaluator($ring), 'line')->can($last, 'parblue');
        // 母は登録に無く、父の父だけに記録がある
        $deep = array_map(fn($g) => (new PairEvaluator([$c = $one('c', 'male', ['ino' => 'inoino'], ['sire' => 'p', 'dam' => 'nobody']), $one('p', 'male', [], ['sire' => 'g', 'dam' => 'h']), $one('g', 'male', ['ino' => $g]), $one('h', 'female', ['ino' => '+W'])]))->traits($c)['runs']['ino'], ['inoino', '+ino', '++']);
        $series = fn(array $can) => PairEvaluator::traitsOf([AgapornisLoci::SERIES_LOCUS => $can] + array_map(fn($g) => [$g], array_combine($loci, array_map(fn($l) => AgapornisLoci::wildGenotype($l, 'male'), $loci))), [], 0, 'as_before')['series'];
        $free = fn(string $sex, array $g = []) => ['sex' => $sex, 'genotype' => $g + [$U => array_values(array_diff($loci, array_keys($g)))]];
        $even = (new FamilyEstimatorV3())->estimate(['sire' => $free('male'), 'dam' => $free('female'), 'sire_sire' => $free('male', ['parblue' => '+tq']), 'sire_dam' => $free('female'), 'offspring' => [$free('female', ['parblue' => '+aq'])]], 'sire')['loci'];
        $even = array_column(array_values(array_filter($even, fn($l) => $l['locusKey'] === 'parblue'))[0]['candidates'], 'percent', 'genotype');
        $up = inner(new FamilyEstimatorV3(), 'parentsOf');
        return $bad([
            'two mutations of one bird never meet in the young of its young: ' . implode(',', $young) => $young === ['++', '+aq', '+tq', 'aqaq', 'tqtq'],
            'neither parent has a record: a generation is counted only when the birds above settle the trait, not because one of them is written down: ' . json_encode($deep) => $deep === [1, 0, 0],
            'the series is the one the bird must have, and the one told before when it may have two' => [$series(['tqtq', 'tqtq']), $series(['tqtq', 'aqaq'])] === ['tqtq', 'as_before'],
            'a value that is no text is not compared with the colour' => AgapornisLoci::colourFits('male', ['ino' => ['inoino']], 'green') === true && AgapornisLoci::colourFits('male', ['ino' => 'inoino'], 'green') === false,
            'candidates with the same share stand in the order of the locus table, not in the order of rounding errors' => array_keys($even) === ['++', '+aq', '+tq', 'tqaq'] && $even['++'] === $even['+tq'],
            'the family map ends at the great-grandparents: they have no place for parents' => $up('sire_sire_sire') === null && $up('sire_sire') === ['sire' => 'sire_sire_sire', 'dam' => 'sire_sire_dam'],
            'a chick of unknown sex, with parents that carry neither' => $unshown('pied_dom_cinnamon_green', 'unknown', $parents),
            'grandparents that contradict the parents do not hide it: the bird is judged again with its parents alone, not with readings kept from before' => $unshown('pied_dom_pallid_green', 'male', $far),
        ]);
    });

    // 15-1: 見た目だけでは確定しない座位も、羽色の名前どおりに読む（組の評価・血縁の外の判定が使う遺伝子型）
    $reg('Records: a colour whose loci cannot be settled by eye is still read by its colour name', function () use ($bad) {
        $bird = ['sex' => 'male', 'observed' => ['baseColor' => 'pied_dom_pallid_green'], 'genotype' => []]; $sure = PairEvaluator::sureLoci($bird, 'male'); $read = PairEvaluator::genotypeOf($bird);
        $named = AgapornisLoci::genotypeData()['byColor']['pied_dom_pallid_green']['male']; $open = array_diff_key($named, $sure);
        return $bad(['some locus is open by eye' => (bool)$open, 'every named locus is read' => !array_diff_assoc($named, $read)]);
    });

    // 7-4: 計画の答えの欄は、Api::PLAN の表に名前と意味があるものだけ。表の欄は、どれかの計画が返す
    $reg('Plan: the answer and its table name the same fields', function () use ($bad) {
        $table = (new ReflectionClassConstant(Api::class, 'PLAN'))->getValue(); $top = array_map(fn($k, $v) => is_array($v) ? substr($k, 0, -2) : $v, array_keys($table), $table);
        $b = fn($id, $sex, $g, $up = []) => ['id' => $id, 'name' => 'N' . $id, 'sex' => $sex, 'genotype' => $g, 'observed' => ['baseColor' => 'green'], 'pedigree' => $up]; $het = ['cinnamon' => '+cin'];
        $gave = $pair = [];
        foreach ([[$b('1', 'male', []), $b('2', 'female', [])], [$b('1', 'male', $het), $b('2', 'female', [], ['sire' => '1'])], [$b('1', 'male', $het), $b('2', 'female', []), $b('3', 'female', []), $b('4', 'male', ['dilute' => '+dil'])]] as $flock)
            foreach (['cinnamon_green', 'dilute_green', 'fallow_pale_aqua', 'no_such_colour'] as $target) { $r = (new BreedingPlan($flock, $target))->make(); $gave += $r; foreach ($r['pairs'] ?? [] as $x) $pair += $x; }
        return $bad(['every field is named' => !array_diff(array_keys($gave), $top), 'every name is answered' => !array_diff($top, array_keys($gave)),
            'pair fields are named' => array_values(array_diff(array_keys($pair), $table['pairs[]'])) === ['probability', 'risk'], 'pair names are answered' => !array_diff($table['pairs[]'], array_keys($pair))]);
    });

    // 16巡目の点検（担当6）: 親の仮定を1つに固定して、書かれたことより多くを言わない
    $reg('What a cross and a typed record say does not go beyond the parents and the record as written', function () use ($bad) {
        $rows = fn(array $f, array $m) => (new GeneticsCalculator)->ofRequest(['f_mode' => 'phenotype', 'f_baseColor' => $f[0], 'f_darkness' => $f[1] ?? '', 'm_mode' => 'phenotype', 'm_baseColor' => $m[0], 'm_darkness' => $m[1] ?? ''], 'offspring_records')['phenotype'];
        $phase = function (array $rows, string $key): array { $out = []; foreach ($rows as $r) if ($r['colorKey'] === $key) $out[] = isset($r['record']['haplotypes']['autosomal_1']) ? 1 : 0; return array_values(array_unique($out)); };
        $open = function (array $rows, string $key): array { $out = []; foreach ($rows as $r) if ($r['colorKey'] === $key) $out[] = count(array_intersect(AgapornisLoci::LOOKALIKE_LOCI, $r['record']['unknown'])); return array_values(array_unique($out)); };
        $typed = ['dark' => 'Dd'] + AgapornisLoci::overlay('male', []); $ask = fn(array $bird, array $values, array $changed) => json_decode(json_encode(Api::answer(['action' => 'genotype', 'bird' => $bird, 'values' => $values, 'changed' => $changed, 'sex' => 'male'])), true);
        $edited = $ask(['sex' => 'male', 'genotype' => [], 'observed' => []], $typed, array_keys($typed));
        $form = json_decode(json_encode(Api::answer(['action' => 'form', 'items' => [['sex' => 'male', 'known' => $typed, 'unknown' => [], 'colour' => '']]])['items'][0]), true);
        $read = json_decode(json_encode(Api::answer(['action' => 'records', 'items' => [['do' => 'import', 'bird' => ['sex' => 'male', 'genotype' => $typed + [AgapornisLoci::RECORD_UNKNOWN_LOCI => []], 'observed' => ['baseColor' => '']]]]])['items'][0]), true)['record'];
        $typo = $ask(['sex' => 'male', 'genotype' => $form['genotype'], 'observed' => $form['observed']], ['pied_rec' => 'pipi', 'fallow_pale' => 'flpflp'] + $typed, ['pied_rec', 'fallow_pale']);
        $back = $ask(['sex' => 'male', 'genotype' => $typo['genotype'], 'observed' => $typo['observed']], $typed, ['pied_rec', 'fallow_pale']);
        return $bad([
            '隠れたダークの並びしだいで決まる相は書かない' => $phase($rows(['creamino'], ['turquoise_dark']), 'seagreen_dark') === [0] && $phase($rows(['seagreen_dark'], ['creamino']), 'seagreen_dark') === [0],
            'どの仮定でも同じ相は書く' => $phase($rows(['creamino'], ['turquoise_olive']), 'seagreen_dark') === [1],
            'ダークかバイオレットか分からない親の子を、どちらかに決めない: ' . json_encode($open($rows(['green', 'sf'], ['aqua']), 'darkgreen')) => $open($rows(['green', 'sf'], ['aqua']), 'darkgreen') === [2],
            '2因子と書かれた親の子は決まる' => $open($rows(['green', 'df'], ['aqua']), 'darkgreen') === [0],
            '全部の座位を書いて羽色を書かない記録は、窓・読み込み・編集で同じ羽色になる: ' . json_encode([$edited['observed'], $form['observed'], $read['observed']]) => $edited['observed'] == $form['observed'] && $read['observed'] == $form['observed'] && ($form['observed']['baseColor'] ?? '') !== '',
            '一覧に無い組を入れて元に戻すと、羽色も戻る: ' . json_encode($back['observed']) => $back['observed'] == $form['observed'],
        ]);
    });
    // 16巡目の点検（担当7）: いちばん大きい CSV と、「ほかもありうる」答えの割合
    $reg('The largest CSV fits in the memory a page has, and an open answer never says 0.0 or 100.0', function () use ($bad) {
        $f = ['parblue' => '+aq', 'dark' => 'Dd', 'violet' => 'Vv', 'fallow_pale' => '+flp', 'fallow_bronze' => '+flb', 'pied_dom' => 'Pi+', 'pied_rec' => '+pi', 'dilute' => '+dil', 'edged' => '+Ed', 'orangeface' => '+of', 'pale_headed' => '+ph'];
        $sire = $f + ['ino' => '+pld', 'opaline' => '+op', 'cinnamon' => '+cin']; $dam = ['parblue' => '+tq'] + $f + ['ino' => '+W', 'opaline' => 'opW', 'cinnamon' => 'cinW'];
        $ask = function (array $a, array $b, string ...$how): array { $q = ['f_mode' => 'genotype', 'm_mode' => 'genotype']; foreach ($a as $l => $g) $q["f_$l"] = $g; foreach ($b as $l => $g) $q["m_$l"] = $g; return (new GeneticsCalculator())->ofRequest($q, ...$how); };
        $all = $ask($sire, $dam, 'phenotype_only', 'one_by_one'); $before = memory_get_usage(); $n = 0; foreach ($all['phenotype'] as $row) if (++$n === 500) break;
        $held = memory_get_usage(); unset($all); $held = ($held - memory_get_usage()) / 1048576;
        $small = [array_slice($sire, 0, 4) + ['ino' => '+ino', 'cinnamon' => '+cin'], array_slice($dam, 0, 4) + ['ino' => '+W', 'cinnamon' => '+W']];
        $screen = fn(array $rows) => array_map(fn($r) => [$r['sex'], $r['colorKey'], $r['name'], $r['eyeColor'], round($r['probability'], 12)], $rows); $sorted = function (array $rows) { sort($rows); return $rows; };
        $csv = $ask(...[...$small, 'phenotype_only'])['phenotype']; $one = iterator_to_array($ask(...[...$small, 'phenotype_only', 'one_by_one'])['phenotype'], false); $table = $ask(...[...$small, 'offspring_records'])['phenotype'];
        // シナモンとイノを1つずつ持つ父と、シナモンイノの娘 $k 羽: 反対の並べ方は (0.015/0.485)^$k で、0 にはならない
        $wild = fn(string $sex, array $g) => $g + AgapornisLoci::overlay($sex, []); $said = [];
        foreach ([1, 7, 8, 12, 20] as $k) {
            $birds = [['id' => 'x', 'sex' => 'male', 'genotype' => $wild('male', ['cinnamon' => '+cin', 'ino' => '+ino']), 'observed' => ['baseColor' => 'green'], 'pedigree' => []]];
            for ($i = 0; $i < $k; $i++) $birds[] = ['id' => "d$i", 'sex' => 'female', 'genotype' => $wild('female', ['cinnamon' => 'cinW', 'ino' => 'inoW']), 'observed' => ['baseColor' => ''], 'pedigree' => ['sire' => 'x']];
            $a = (new GeneticsCalculator())->phasePosterior($birds[0], (new KinPhases($birds))->family('x'))['Z_linked'];
            foreach ($a['arrangements'] as $x) if (!isset($a['fixed']) && in_array($x['percent'], ['0.0', '100.0'], true)) $said[] = "$k: {$x['percent']}";
        }
        return $bad([
            '行をためない: ' . round($held) . 'MB' => $n === 500 && $held < 40,
            '1つずつ作っても、まとめて作っても、画面の表とも同じ' => $csv === $one && count($csv) > 20 && $sorted($screen($csv)) === $sorted($screen($table)),
            '決まっていない並べ方を 0.0・100.0 と言わない: ' . implode(' / ', $said) => !$said,
        ]);
    });
    // 16巡目の点検（担当1・15）: 相の推定の手間・何も言わない子・型の違う欄
    $reg('A silent chick tells the phases nothing, many siblings do not stop the plan, and a field of a wrong type is refused', function () use ($bad) {
        $bird = fn(string $id, string $sex, array $g, string $colour = '', ?string $sire = null, ?string $dam = null) => ['id' => $id, 'sex' => $sex, 'genotype' => $g, 'observed' => ['baseColor' => $colour], 'pedigree' => array_filter(['sire' => $sire, 'dam' => $dam])];
        $shares = fn(array $flock, string $id, string $group) => array_column((new KinPhases($flock))->posterior($id)[$group]['arrangements'], 'probability', 'label');
        $near = function (array $a, array $b): bool { ksort($a); ksort($b); return array_keys($a) === array_keys($b) && max(array_map(fn($x, $y) => abs($x - $y), $a, $b)) < 1e-12; };
        $clock = function () { $u = getrusage(); return $u['ru_utime.tv_sec'] + $u['ru_utime.tv_usec'] / 1e6; };
        // 羽色も遺伝子型も書いていない子は、何羽足しても答えを変えない
        $core = [$bird('V', 'male', [], 'darkgreen', 'S', 'D'), $bird('T0', 'female', ['dark' => 'Dd', 'parblue' => '+aq'], '', 'S', 'D')];
        $silent = function (int $n, string $colour) use ($bird, $core) { for ($i = 0; $i < $n; $i++) $core[] = $bird("e$i", $i % 2 ? 'female' : 'male', [], $colour, 'S', 'D'); return $core; };
        $base = $shares($core, 'T0', 'autosomal_1'); $moved = []; $from = $clock();
        foreach ([1, 10, 90] as $n) if (!$near($base, $shares($silent($n, ''), 'T0', 'autosomal_1'))) $moved[] = (string)$n;
        $quiet = $clock() - $from;
        // きょうだい29羽の計画（以前は、並べ方の組を全部数えて、時間の上限で止まった）
        $flock = $silent(20, 'lutino'); for ($i = 1; $i < 8; $i++) $flock[] = $bird("T$i", $i % 2 ? 'male' : 'female', ['dark' => 'Dd', 'parblue' => '+aq'], '', 'S', 'D');
        foreach (['X' => 'female', 'Y' => 'male'] as $id => $sex) $flock[] = $bird($id, $sex, ['dark' => 'dd', 'parblue' => 'aqaq']);
        $from = $clock(); $plan = Api::answer(['action' => 'plan', 'birds' => $flock, 'targetKey' => 'aqua_dark']); $planned = $clock() - $from;
        // 娘が何羽いても、反対の並べ方は 0 にならない（以前は、かけ算が 0 に落ちて「確定」になった）
        $sure = [];
        foreach ([8, 250, 2000] as $n) {
            $of = [$bird('F', 'male', ['cinnamon' => '+cin', 'ino' => '+ino'])];
            for ($i = 0; $i < $n; $i++) $of[] = $bird("d$i", 'female', $i % 2 ? ['cinnamon' => '+W', 'ino' => '+W'] : ['cinnamon' => 'cinW', 'ino' => 'inoW'], '', 'F', 'M');
            $a = (new KinPhases($of))->posterior('F')['Z_linked']; $said = array_column($a['arrangements'], 'percent'); sort($said);
            if (isset($a['fixed']) || !$a['consistent'] || $said !== ['<0.1', '>99.9']) $sure[] = "$n: " . json_encode([$a['fixed'] ?? null, $said]);
        }
        // 受け口の表にある欄の1つずつに、どの型の値を送っても、断るか答えるか（直していないエラーにしない）
        $plain = ['text' => '', 'flag' => false, 'table' => [], 'list' => [], 'look' => [], 'any' => null]; $wrong = ['x', 7, 1.5, true, [], ['x'], [[1]], ['k' => 'x'], ['k' => ['x']]];
        $fill = function (array $spec) use (&$fill, $plain) { $out = []; foreach ($spec as $name => $type) { $value = is_array($type) ? $fill($type) : $plain[$type]; $out[rtrim($name, '[]!')] = strpos($name, '[]') ? [$value] : $value; } return $out; };
        $tried = 0; $broke = [];
        $each = function (array $spec, array $whole, callable $put) use (&$each, &$tried, &$broke, $wrong) {
            foreach ($spec as $name => $type) {
                $key = rtrim($name, '[]!'); $many = (bool)strpos($name, '[]');
                foreach ($wrong as $v) foreach ($many ? [$v, [$v]] : [$v] as $w) {
                    $tried++; $ask = $put(array_merge($whole, [$key => $w]));
                    try { Api::answer($ask); } catch (InvalidArgumentException $e) { continue; } catch (Throwable $e) { $broke["{$ask['action']}.$key"] = json_encode($w) . ' ' . $e->getMessage(); }
                }
                if (is_array($type)) $each($type, $many ? $whole[$key][0] : $whole[$key], fn(array $in) => $put(array_merge($whole, [$key => $many ? [$in] : $in])));
            }
        };
        // 「見た目に出ていない」の読めない値（一覧でない）は、確かめたと読まない（以前は、読むだけの view が名前を出し、取り込むと消えた）
        $hazy = ['parblue' => 'aqaq', 'dark' => 'Dd', 'violet' => '', AgapornisLoci::RECORD_UNKNOWN_LOCI => ['violet']] + AgapornisLoci::overlay('male', []);
        $called = fn($unseen) => Api::answer(['action' => 'records', 'items' => [['do' => 'view', 'bird' => ['sex' => 'male', 'genotype' => [AgapornisLoci::RECORD_UNSEEN_LOCI => $unseen] + $hazy, 'observed' => ['baseColor' => '']]]]])['items'][0]['view']['name'];
        foreach (Api::ASKS as $action => $spec) $each($spec, $fill($spec), fn(array $in) => ['action' => $action] + $in);
        return $bad([
            '何も言わない子は、答えを変えない: ' . implode(' ', $moved) => !$moved,
            '何も言わない子90羽でも、すぐ答える: ' . round($quiet, 1) . '秒' => $quiet < 5,
            'きょうだい29羽の計画: ' . round($planned, 1) . '秒' => $planned < 8 && array_key_exists('pairs', $plan),
            '娘が何羽でも「確定」「0.0」「100.0」と言わない: ' . implode(' / ', $sure) => !$sure,
            '見た目に出ていないと確かめた記録だけ、羽色の名前を言う' => $called('violet') === null && $called(['violet']) !== null,
            "型の違う欄（$tried 通り）: " . json_encode($broke, JSON_UNESCAPED_UNICODE) => !$broke && $tried > 800,
        ]);
    });
    // 17巡目の点検（担当2・3・6）
    $reg('A breeding plan is not made worse by more birds, names a mate that may be used, and a form names every locus to correct', function () use ($bad) {
        $b = function (string $id, string $sex, array $g = [], array $unknown = [], int $gen = 0, array $up = []): array {
            $all = $g + AgapornisLoci::overlay($sex, []); $key = AgapornisLoci::resolveColor($all)['key'];
            return ['id' => $id, 'sex' => $sex, 'genotype' => array_diff_key($all, array_flip($unknown)) + [AgapornisLoci::RECORD_UNKNOWN_LOCI => $unknown], 'observed' => ['baseColor' => $key], 'pedigree' => $up] + ($gen ? ['inbreedingGen' => $gen] : []);
        };
        $plan = fn(array $birds, string $to) => (new BreedingPlan($birds, $to))->make(); $ids = fn(array $p) => array_map(fn($r) => $r['male'] . '×' . $r['female'], $p['pairs']);
        // 関係の無い23組を足しても、記録のある子5羽が並べ方を言う、いちばん割合の高い組が先頭（500組を越える）
        $het = ['dark' => 'Dd', 'parblue' => '+aq']; $many = []; for ($i = 0; $i < 23; $i++) array_push($many, $b("m$i", 'male', $het), $b("f$i", 'female', $het));
        $kids = array_map(fn($i) => ['away' => true] + $b("k$i", 'male', $het, [], 0, ['sire' => 'm22', 'dam' => 'f22']), range(1, 5)); $big = (new BreedingPlan(array_merge($many, $kids), 'aqua_olive'))->make();
        $pale = ['fallow_pale' => 'flpflp']; $dil = ['dilute' => 'dildil'];
        $near = $plan([$b('a', 'male', $pale, [], 2), $b('z', 'female', $pale)], 'fallow_pale_darkgreen'); $none = $plan([$b('a', 'male', $pale, [], 2), $b('z', 'female')], 'fallow_pale_darkgreen');
        $sure = $plan([$b('a', 'male', [], ['dilute']), $b('z', 'female', $dil)], 'dilute_darkgreen');
        // 雄 a（inoino cincin）と目標（ペールヘッド1因子のルチノー）が出るのは、INO を持つ雌との息子だけ（娘はシナモンを持つ）: a が INO の続けがけの上限に居れば、その組は禁止。
        // 野生型の雌 z なら、INO とペールヘッドを持つ雄を迎えて、娘に目標が出る
        $sons = fn(int $gen) => $plan([$b('a', 'male', ['ino' => 'inoino', 'cinnamon' => 'cincin'], [], $gen), $b('z', 'female')], 'sf_paleheaded_lutino')['mate'];
        $veil = $plan([$b('a', 'male', ['ino' => 'inoino', 'dark' => 'Dd']), $b('z', 'female', ['parblue' => 'aqaq']), $b('c', 'male', ['parblue' => 'aqaq'])], 'aqua_dark');
        $olive = ['dark' => 'DD', 'parblue' => '+aq']; $four = $plan([$b('m1', 'male', $olive), $b('m2', 'male', $olive), $b('f1', 'female', $olive), $b('f2', 'female')], 'aqua');
        $sisters = ['sire' => 'R', 'dam' => 'Q']; $aged = [$b('R', 'male') + ['away' => true], $b('Q', 'female') + ['away' => true]]; $tq = [$b('m0', 'male', ['parblue' => 'tqtq']), $b('m1', 'male', ['dark' => 'DD', 'parblue' => '+tq']), $b('f2', 'female', [], [], 0, $sisters), $b('f3', 'female', [], [], 0, $sisters)];
        $kin = (new BreedingPlan(array_merge($aged, $tq), 'turquoise_dark'))->make();
        // 家系図の入力: 値を入れて「不明」へ戻すと、元の記録と同じ（導いた羽色を、見た羽色にしない）
        $round = []; foreach (array_keys(AgapornisLoci::LOCI) as $l) {
            $was = $b('x', 'male', [], [$l]); $was['observed'] = AgapornisLoci::lookRecord(''); $edit = fn(array $bird, string $v) => array_map(fn($x) => is_object($x) ? (array)$x : $x, BirdForm::edited(['bird' => $bird, 'values' => [$l => $v], 'changed' => [$l], 'sex' => 'male']));
            $with = $edit($was, AgapornisLoci::wildGenotype($l, 'male')); $back = $edit(['genotype' => $with['genotype'], 'observed' => $with['observed']] + $was, '');
            if (($with['observed']['source'] ?? '') === 'input' || ($back['observed']['baseColor'] ?? '') !== '' || GeneticsCalculator::unknownLoci($back['genotype']) !== [$l]) $round[] = $l;
        }
        // 登録の入力: 1座位だけを、羽色と合わない値にすると、その座位を言う（野生型の値でも）
        $missed = []; foreach (array_keys(AgapornisLoci::colours()) as $key) { $rep = AgapornisLoci::overlay('male', AgapornisLoci::genotypeData()['byColor'][$key]['male']); foreach (array_keys(AgapornisLoci::LOCI) as $l) {
            $wild = AgapornisLoci::wildGenotype($l, 'male'); if (($rep[$l] ?? $wild) === $wild) continue;
            $said = (new BirdForm(['sex' => 'male', 'colour' => $key, 'known' => [$l => $wild] + $rep, 'unknown' => []]))->record();
            if (($said['error'] ?? '') === 'reg_color_conflict' && !in_array($l, $said['clashing'], true)) $missed[] = "$key $l";
        } }
        // ダークグリーンの親は Dd・vv か dd・Vv。相手が vv なら、バイオレットダークグリーンの子のダークは相手から来る: 並びは1通り
        $draft = []; foreach ((new GeneticsCalculator())->ofRequest(['f_mode' => 'genotype', 'f_parblue' => 'tqtq', 'f_dark' => 'Dd', 'm_mode' => 'phenotype', 'm_baseColor' => 'darkgreen'], 'offspring_records')['phenotype'] as $r) $draft[$r['colorKey']][] = count($r['record']['haplotypes']['autosomal_1'] ?? []);
        return $bad([
            '1通りに決まる並びを、子の下書きに書く: ' . json_encode($draft['violet_darkgreen'] ?? null) => ($draft['violet_darkgreen'] ?? null) === [2, 2],
            '関係の無い組を足しても、割合の高い組が先頭: ' . json_encode($ids($big)) => ($ids($big)[0] ?? '') === 'm22×f22',
            '掛けると禁止になる個体を、迎える1羽の相手にしない: ' . json_encode([$near['mate'], $none['mate'], $none['generations']]) => [$near['mate'], $none['mate'], $none['generations']] === ['z', null, 2],
            '遺伝子の分かっている個体を、先に名指す' => $sure['mate'] === 'z',
            // 雄 m（DD +op）× 雌 f1 の子を、f1 の半きょうだいの雌 f2 に掛ける計画（近交係数 6.25%）
            '残した子を手持ちの個体に掛ける最後の組も、血縁があれば知らせる' => (function () use ($b) {
                $p = (new BreedingPlan([$b('m', 'male', ['dark' => 'DD', 'opaline' => '+op'], [], 0, ['sire' => 'pm', 'dam' => 'qm']), $b('f1', 'female', [], [], 0, ['sire' => 'pa', 'dam' => 'qa']), $b('f2', 'female', [], [], 0, ['sire' => 'pa', 'dam' => 'qb'])], 'opaline_green'))->make();
                return isset($p['finalParents']['female']['bird']) && $p['finalF'] > 0 && $p['relatedness'] === 'related';
            })(),
            '目標の出る性別の子の相手が必ず持つ系統で、上限を超える個体は、導入の相手に名指さない ' . json_encode([$sons(2), $sons(0)]) => [$sons(2), $sons(0)] === ['z', 'a'],
            'INO の色の子では、ダークが見えないと言う: ' . json_encode($veil['finalParents']) => array_column(array_merge(...array_values(array_map(fn($x) => $x['carries'], $veil['finalParents'] ?? []))), 'lookalike', 'locus') === ['dark' => true],
            '次の世代で目標の出ない組を数えない: ' . $four['candidates'] => $four['candidates'] === 2,
            '手持ちに掛けて血縁が無くなる計画を選ぶ: ' . json_encode([$kin['finalF'], $ids($kin)]) => $kin['finalF'] === 0.0 && $kin['generations'] === 2,
            '「不明」へ戻した座位が、羽色を残す: ' . implode(' ', $round) => !$round,
            '羽色と合わない野生型の座位を言わない: ' . count($missed) . ' 件 ' . implode(' / ', array_slice($missed, 0, 5)) => !$missed,
        ]);
    });
    // 17巡目の点検（担当1・12）: 空欄の祖先・2か所に居る同じ1羽・近親の家族の相と、最後の組の選び方
    $reg('The records beyond a blank ancestor, on both sides of one bird and in a close family all count, and the last pair of a plan gives the most targets', function () use ($bad) {
        $unknown = fn(array $g) => $g + [AgapornisLoci::RECORD_UNKNOWN_LOCI => array_values(array_diff(array_keys(AgapornisLoci::LOCI), array_keys($g)))];
        $infer = function (string $target, array $birds) use ($unknown): array {
            return Api::answer(['action' => 'infer', 'target' => $target, 'birds' => array_map(fn($at, $x) => ['position' => $at, 'sex' => AgapornisLoci::sexOfPlace($at), 'genotype' => $unknown($x[0])] + (isset($x[1]) ? ['individual' => $x[1]] : []), array_keys($birds), $birds)]);
        };
        $phase = fn(array $r) => $r['linkage']['autosomal_1']['options'] ?? null; $of = fn(array $r, string $l) => array_column(array_column($r['loci'], 'candidates', 'locusKey')[$l], 'percent', 'genotype');
        // 父の父が空欄でも、性別だけの個体を置いても、相の答えは同じ
        $own = [['dark' => 'Dd', 'parblue' => '+tq']]; $top = [['dark' => 'DD', 'parblue' => 'tqtq']];
        $gap = $phase($infer('sire', ['sire' => $own, 'sire_sire_sire' => $top])); $full = $phase($infer('sire', ['sire' => $own, 'sire_sire' => [[]], 'sire_sire_sire' => $top]));
        // 父の父 = 母の父。その母の記録を2か所に分けて書く: どちらに何を書いても、答えは同じで、本人の記録どおり
        $halves = []; foreach ([['sire_sire_dam', 'dam_sire_dam'], ['dam_sire_dam', 'sire_sire_dam']] as [$p, $q]) {
            $map = ['sire_sire' => [[], 'X'], 'dam_sire' => [[], 'X'], $p => [['dilute' => 'dildil'], 'Y'], $q => [['pied_rec' => 'pipi'], 'Y']];
            $r = $infer('dam_sire', $map); $y = $infer('dam_sire_dam', $map);
            $halves[] = json_encode([$of($r, 'dilute'), $of($r, 'pied_rec')]); $whole[] = [$of($y, 'dilute')['dildil'] ?? null, $of($y, 'pied_rec')['pipi'] ?? null];
        }
        // 近親の13羽（独立の計算: 75.91 / 24.09）。足し込む順が悪いと、途中の表が上限を越えて「何も言えない」になる
        $kin = array_map(fn($x) => ['id' => $x[0], 'sex' => $x[1], 'observed' => ['baseColor' => ''], 'genotype' => $unknown($x[4]), 'pedigree' => array_filter(['sire' => $x[2], 'dam' => $x[3]])], [
            ['b22', 'female', '', '', ['dark' => 'DD', 'parblue' => '++', 'violet' => 'vv']],
            ['b23', 'male', '', 'b22', ['dark' => 'Dd', 'violet' => 'vv']],
            ['b25', 'male', 'b23', 'b22', []],
            ['b28', 'female', 'b25', 'b22', []],
            ['b30', 'female', 'b23', '', []],
            ['b31', 'male', 'b25', '', ['parblue' => '++', 'violet' => 'vv']],
            ['b32', 'male', 'b25', '', []],
            ['b35', 'female', 'b32', 'b28', []],
            ['b36', 'male', 'b31', '', ['parblue' => '++']],
            ['b37', 'male', 'b32', 'b30', ['dark' => 'Dd', 'parblue' => '+tq', 'violet' => 'vv']],
            ['b38', 'male', 'b36', 'b35', []],
            ['b40', 'female', 'b36', 'b30', []],
            ['b44', '', 'b38', 'b40', ['parblue' => '+tq']]]);
        $close = array_column((new KinPhases($kin))->posterior('b37')['autosomal_1']['arrangements'], 'probability', 'label');
        // 最後の組: 同じ世代数・同じ血縁なら、目標の出る割合の高いほう
        $look = function (string $id, string $sex, string $colour): array { $r = (new BirdForm(['sex' => $sex, 'colour' => $colour, 'known' => [], 'unknown' => array_keys(AgapornisLoci::LOCI)]))->record(); return json_decode(json_encode(['id' => $id, 'sex' => $sex] + $r), true); };
        $plan = fn(array $birds, string $to) => (new BreedingPlan($birds, $to))->make();
        $hand = $plan([$look('m1', 'male', 'turquoise'), $look('f1', 'female', 'opaline_green'), $look('m2', 'male', 'green'), $look('f2', 'female', 'turquoise')], 'opaline_turquoise')['finalParents'];
        $turn = $plan([$look('m1', 'male', 'cinnamon_green'), $look('f1', 'female', 'aqua'), $look('m2', 'male', 'aqua'), $look('f2', 'female', 'cinnamon_green')], 'cinnamon_aqua')['finalParents'];
        $buy = []; foreach (['lutino', 'opaline_green', 'cinnamon_green'] as $to) {
            $two = [$look('m', 'male', 'green'), $look('f', 'female', 'green')]; $mate = $plan($two, $to)['mate'];
            if ($mate === null || !$plan([...$two, $look('n', $mate === 'm' ? 'female' : 'male', $to)], $to)['oneGeneration']) $buy[] = "$to $mate";
        }
        return $bad([
            '空欄の祖先で、相の家族が切れる: ' . json_encode([$gap, $full]) => $gap === $full && array_column($gap ?? [], 1) === ['75.8', '24.2'],
            '同じ1羽の記録を、書いた側で使い分ける: ' . implode(' ', $halves) => $halves[0] === $halves[1] && $whole === [['100.0', '100.0'], ['100.0', '100.0']],
            '近親の家族の記録を捨てる: ' . json_encode($close) => abs(($close['D / tq'] ?? 0) - 0.7591) < 0.0001,
            '子を手持ちに掛けるほうが2倍出るのに、子どうしを掛ける: ' . json_encode($hand) => ($hand['female']['bird'] ?? '') === 'f2',
            '残す子の性別を、割合の低い向きにする: ' . json_encode($turn) => array_column($turn['female']['carries'] ?? [], 'locus') === ['parblue', 'cinnamon'],
            '迎えても1世代にならない個体を、相手に名指す: ' . implode(' ', $buy) => !$buy,
        ]);
    });
    // 17巡目の点検（担当13）: 配合の前提は、残っている並べ方を 100.0% と言わない・羽色と合わない座位の名前
    $reg('An offspring table never calls an open arrangement 100%, and a form names the loci that fit the colour only together', function () use ($bad) {
        $unknown = fn(array $g) => $g + [AgapornisLoci::RECORD_UNKNOWN_LOCI => array_values(array_diff(array_keys(AgapornisLoci::LOCI), array_keys($g)))];
        $flock = [['id' => 's', 'sex' => 'male', 'observed' => ['baseColor' => 'green'], 'genotype' => $unknown(['ino' => '+ino', 'cinnamon' => '+cin'])], ['id' => 'd', 'sex' => 'female', 'observed' => ['baseColor' => 'green'], 'genotype' => $unknown(['ino' => '+W', 'cinnamon' => '+W'])]];
        foreach (range(1, 20) as $n) $flock[] = ['id' => "k$n", 'sex' => 'female', 'observed' => ['baseColor' => 'creamino'], 'genotype' => $unknown(['ino' => 'inoW', 'cinnamon' => 'cinW']), 'pedigree' => ['sire' => 's', 'dam' => 'd']];
        $sire = Api::answer(['action' => 'phases', 'id' => 's', 'birds' => $flock])['genotype'];
        $told = (new GeneticsCalculator())->calculateOffspring(['f_mode' => 'fromdb', 'm_mode' => 'phenotype', 'f_db_baseColor' => 'green', 'f_db_genotype' => json_encode($sire), 'm_baseColor' => 'green', 'm_darkness' => 'none'])['assumptions'] ?? [];
        $share = array_column(array_filter($told, fn($a) => $a['code'] === 'phase_estimated'), 'value');
        $form = fn(array $known, string $colour) => Api::answer(['action' => 'form', 'items' => [['sex' => 'male', 'known' => $known, 'unknown' => array_values(array_diff(array_keys(AgapornisLoci::LOCI), array_keys($known))), 'colour' => $colour, 'darkness' => '', 'eyeColor' => '']]])['items'][0]['clashing'] ?? null;
        // 名指しした座位を全部「不明」に戻せば、必ず羽色と合う（1つで合わない座位と、組でだけ合わない座位が混ざっても、1度で全部を言う。以前は、1つで合わない座位だけを言い、直すと次の組を言った）
        mt_srand(20270101); $colours = array_keys(AgapornisLoci::colours()); $left = []; $clashed = $mixed = 0;
        for ($t = 0; $t < 400; $t++) {
            $sex = AgapornisLoci::SEXES[$t % 2]; $colour = (string)$colours[mt_rand(0, count($colours) - 1)]; $g = (array)(AgapornisLoci::genotypeData()['byColor'][$colour][$sex] ?? []);
            foreach (array_keys(AgapornisLoci::LOCI) as $l) { $c = AgapornisLoci::canonicalGenotypes($l)[$sex]; if (mt_rand(0, 5) === 0) $g[$l] = (string)$c[mt_rand(0, count($c) - 1)]; elseif (!isset($g[$l])) $g[$l] = (string)AgapornisLoci::wildGenotype($l, $sex); if (mt_rand(0, 7) === 0) unset($g[$l]); }
            $named = GeneticsCalculator::clashingLoci($sex, $g + [AgapornisLoci::RECORD_UNKNOWN_LOCI => array_values(array_diff(array_keys(AgapornisLoci::LOCI), array_keys($g)))], $colour);
            $fits = AgapornisLoci::colourFits($sex, array_diff_key($g, array_flip($named)), $colour); $clashed += (int)(bool)$named; $mixed += (int)(count($named) > 2);
            if (!$fits || ($named === []) !== AgapornisLoci::colourFits($sex, $g, $colour)) $left[] = "$colour " . json_encode($g) . ' → ' . implode(',', $named);
        }
        $both = $form(['pied_rec' => 'pipi', 'dark' => 'dd', 'violet' => 'vv'], 'darkgreen'); sort($both);
        return $bad([
            "名指しの座位を不明に戻しても、まだ合わない（400 件のうち合わない {$clashed}・3座位以上 {$mixed}）: " . implode(' / ', array_slice($left, 0, 2)) => !$left && $clashed >= 100 && $mixed >= 10,
            '1つで合わない座位と、組でだけ合わない座位を、1度で言う: ' . json_encode($both) => $both === ['dark', 'pied_rec', 'violet'],
            '決まっていない並べ方を 100.0% と言う: ' . json_encode($share) => $share === ['>99.9'],
            '2つの座位の組でだけ合わない羽色で、直す座位の名前が無い: ' . json_encode($form(['dark' => 'Dd', 'violet' => 'Vv'], 'darkgreen')) => $form(['dark' => 'Dd', 'violet' => 'Vv'], 'darkgreen') === ['dark', 'violet'],
            '1つの座位で合わない: ' . json_encode($form(['parblue' => '++'], 'aqua')) => $form(['parblue' => '++'], 'aqua') === ['parblue'],
            '合う値を、合わないと言う: ' . json_encode($form(['dark' => 'Dd'], 'darkgreen')) => !$form(['dark' => 'Dd'], 'darkgreen'),
        ]);
    });
    // 17巡目の点検（担当14）: つながりの無い家族どうしは、手間も答えも混ざらない
    $reg('Unrelated families cost each other nothing: loops are solved family by family and unrelated pairs keep no tables', function () use ($bad) {
        $open = [AgapornisLoci::RECORD_UNKNOWN_LOCI => array_keys(AgapornisLoci::LOCI)];
        $litters = function (int $n) use ($open): array { $out = [];
            for ($i = 0; $i < $n; $i++) {
                foreach (['p', 'q'] as $side => $x) $out[] = ['id' => "$x$i", 'sex' => AgapornisLoci::SEXES[$side], 'genotype' => $open, 'observed' => ['baseColor' => ''], 'pedigree' => []];
                foreach (['a', 'b', 'c'] as $x) $out[] = ['id' => "$x$i", 'sex' => 'male', 'genotype' => $open, 'observed' => ['baseColor' => 'green'], 'pedigree' => ['sire' => "p$i", 'dam' => "q$i"]];
            }
            return $out; };
        $work = function (array $birds): int { $lines = FamilyLines::among($birds); foreach ($birds as $b) $lines->can($b, 'parblue'); return (fn(): int => $this->work)->call($lines); };
        $one = $work($litters(1)); $many = $work($litters(40));
        // 2羽ごとに、祖先の位置の全部に別々の祖先: 全部の組の血縁を聞いても、控えは増えない
        $far = []; foreach (range(0, 59) as $i) foreach (['m', 'f'] as $s) { $far[] = ['id' => "$s$i", 'pedigree' => ['sire' => "$s$i-2", 'dam' => "$s$i-3"]]; foreach (range(2, 7) as $k) $far[] = ['id' => "$s$i-$k", 'pedigree' => ['sire' => "$s$i-" . 2 * $k, 'dam' => "$s$i-" . (2 * $k + 1)]]; }
        $pairs = new PairEvaluator($far); $was = memory_get_usage(); $sum = 0.0; foreach (range(0, 59) as $i) foreach (range(0, 59) as $j) $sum += $pairs->inbreedingOf("m$i", "f$j"); $used = memory_get_usage() - $was;
        // R19-14-1: 組を確かめる（validate）たびに、親子の表の写しを残さない。手書きの祖先の多い登録の計画が、メモリを使い切った
        $sexed = array_map(fn($b) => $b + ['sex' => $b['id'][0] === 'm' ? 'male' : 'female', 'observed' => ['baseColor' => 'green']], $far); $at = array_column($sexed, null, 'id');
        $judge = new PairEvaluator($sexed); gc_collect_cycles(); $was = memory_get_usage(); $stops = 0;
        foreach (range(0, 59) as $i) foreach (range(0, 19) as $j) $stops += $judge->validate($at["m$i"], $at["f$j"], true)['stop'] === null ? 0 : 1;
        $kept = memory_get_usage() - $was;
        // 子の多い1組: 輪をたどるとき、子の数の2乗の一覧を作らない
        $brood = [['id' => 's', 'sex' => 'male', 'observed' => ['baseColor' => 'green']], ['id' => 'd', 'sex' => 'female', 'observed' => ['baseColor' => 'green']]];
        foreach (range(1, 2000) as $i) $brood[] = ['id' => "k$i", 'sex' => 'male', 'observed' => ['baseColor' => 'green'], 'pedigree' => ['sire' => 's', 'dam' => 'd']];
        if (function_exists('memory_reset_peak_usage')) memory_reset_peak_usage();
        $was = memory_get_usage(); $work($brood); $peak = memory_get_peak_usage() - $was;
        return $bad([
            '子の多い1組で、メモリが増える: ' . round($peak / 1048576, 1) . 'MB' => $peak < 16 * 1048576 || !function_exists('memory_reset_peak_usage'),
            "関係の無い家族が40倍になると、1つの家族を解く手間が増える: $one 回 → $many 回" => $one > 0 && $many <= 40 * $one,
            '血縁の無い組の控えで、メモリが増える: ' . round($used / 1048576, 1) . 'MB' => $sum === 0.0 && $used < 4 * 1048576,
            "組を確かめるたびに、メモリが増える: " . round($kept / 1048576, 1) . "MB（断った組 {$stops}）" => $stops === 0 && $kept < 1048576,
        ]);
    });
    // 16巡目の点検（担当2）: 迎える1羽・見分けられない子・不明の座位・組の数
    $reg('A breeding plan says how soon a bought bird helps, which chicks look alike, and what the unknown loci may bring', function () use ($bad) {
        $b = function (string $id, string $sex, array $g = [], array $unknown = [], int $gen = 0): array {
            $all = $g + AgapornisLoci::overlay($sex, []); $key = AgapornisLoci::resolveColor($all)['key'];
            return ['id' => $id, 'sex' => $sex, 'genotype' => array_diff_key($all, array_flip($unknown)) + [AgapornisLoci::RECORD_UNKNOWN_LOCI => $unknown], 'observed' => ['baseColor' => $key], 'pedigree' => []] + ($gen ? ['inbreedingGen' => $gen] : []);
        };
        $plan = fn(array $birds, string $to) => (new BreedingPlan($birds, $to))->make();
        $alike = fn(array $p) => array_merge(...array_values(array_map(fn($x) => array_map(fn($c) => $c['locus'] . (int)!empty($c['lookalike']), $x['carries']), $p['finalParents'] ?? [])));
        $green = [$b('m', 'male'), $b('f', 'female')]; $buy = $plan($green, 'lutino'); $then = $plan([...$green, $b('n', 'male', ['ino' => 'inoino'])], 'lutino');
        $far = $plan([$b('m', 'male', ['dark' => 'DD']), $b('f', 'female', ['dark' => 'DD'])], 'dilute_green');
        $sea = $plan([$b('m', 'male'), $b('f1', 'female', ['parblue' => 'tqaq']), $b('f2', 'female', ['parblue' => '+tq'])], 'seagreen');
        $violet = $plan([$b('m1', 'male'), $b('f1', 'female', ['dark' => 'Dd', 'violet' => 'Vv']), $b('m2', 'male'), $b('f2', 'female', ['violet' => 'Vv'])], 'df_violet_green');
        $ff = ['fallow_pale', 'fallow_bronze']; $hidden = $plan([$b('m1', 'male', ['dilute' => 'dildil'], [], 1), $b('f1', 'female', ['parblue' => 'aqaq'], $ff, 1), $b('m2', 'male', ['parblue' => 'aqaq'], [], 1), $b('f2', 'female', ['dilute' => 'dildil'], $ff, 1)], 'dilute_aqua');
        $olive = ['dark' => 'DD']; $aqua = ['parblue' => 'aqaq']; $six = $plan([$b('m1', 'male', $olive), $b('f1', 'female', $olive), $b('m2', 'male', $aqua), $b('f2', 'female', $aqua), $b('m3', 'male', $olive), $b('f3', 'female', $olive)], 'green');
        // R19-10-1: 祖先に輪のある個体（M2 → X → M2）は、どの組も断られる。計画も、最後の組の手持ちの1羽・迎える1羽の相手に名指さない
        $up = fn(array $x, string $sire, array $more = []) => ['pedigree' => ['sire' => $sire]] + $x + $more;
        $ring = $plan([$b('M1', 'male', $aqua), $b('F1', 'female'), $up($b('M2', 'male', ['parblue' => '+aq']), 'X'), $up($b('X', 'male'), 'M2', ['away' => true])], 'aqua');
        $ringMate = $plan([$up($b('M2', 'male', $aqua), 'X'), $up($b('X', 'male'), 'M2', ['away' => true]), $b('F1', 'female'), $b('M3', 'male')], 'seagreen');
        $named = json_encode([array_column($ring['finalParents'] ?? [], 'bird'), $ringMate['mate'] ?? null]);
        // R19-2-1: X の Z は（+, ino, op）と（cin, +, +）。X × 野生型の娘からオパーリングリーン（+, +, op）が出るには、2か所の組換えが同時に要る（0%）。X と H は半きょうだい（組めない）
        $zx = ['pedigree' => ['sire' => 'pa', 'dam' => 'qa']] + $b('X', 'male', ['cinnamon' => '+cin', 'ino' => '+ino', 'opaline' => '+op']);
        $zx['genotype']['Z_linked'] = ['Z1' => ['cinnamon' => '+', 'ino' => 'ino', 'opaline' => 'op'], 'Z2' => ['cinnamon' => 'cin', 'ino' => '+', 'opaline' => '+']]; $zx['genotype']['phase_known'] = true;
        $twice = $plan([$zx, ['pedigree' => ['sire' => 'pa', 'dam' => 'qb']] + $b('H', 'female'), $b('Y', 'male')], 'opaline_green');
        return $bad([
            '2か所の組換えが同時に要る子を当てにして、最後の組を止めずに言う: ' . json_encode([$twice['generations'], $twice['atLeast'], $twice['finalStop'], $twice['finalParents']]) => $twice['finalParents'] === null || $twice['finalStop'] === 'later',
            "輪のある個体を、計画が名指す: $named" => !in_array('M2', array_column($ring['finalParents'] ?? [], 'bird'), true) && ($ringMate['mate'] ?? null) !== 'M2',
            '迎えた1羽ですぐ出る目標は、1世代から: ' . json_encode([$buy['generations'], $buy['mate'], count($buy['pairs'])]) => [$buy['generations'], $buy['atLeast'], $buy['mate'], $buy['pairs'], $then['oneGeneration']] === [1, true, 'f', [], true],
            '手持ちの相手が居なければ、2世代から: ' . json_encode([$far['generations'], $far['mate']]) => [$far['generations'], $far['atLeast'], $far['mate']] === [2, true, null],
            '残すアレルを絞ったあとで、見た目が同じかを見る: ' . json_encode($alike($sea)) => in_array('parblue1', $alike($sea), true),
            'グリーン系のバイオレットは、ダークと見分けられない: ' . json_encode($alike($violet)) => in_array('violet1', $alike($violet), true),
            '不明のファローしだいの禁止を、最後の組でも言う ' . json_encode(array_column($hidden['finalHealth']['ifUnknown'], 'rule')) => array_column($hidden['finalHealth']['ifUnknown'], 'rule') === ['lineage_exceeded', 'many_splits'],   // 隠れた変異の数も、「不明」しだい
            '目標につながらない組は数えない: ' . $six['candidates'] => $six['candidates'] === 5,
        ]);
    });
    $reg('GenotypeEstimator: confidence reflects what phenotype can determine', function () use ($locusOf) {
        $est = new GenotypeEstimator();
        $greenMale = $est->estimate('male', 'green', 'none')['loci'];
        $greenFemale = $est->estimate('female', 'green', 'none')['loci'];
        $piedMale = $est->estimate('male', 'pied_dom_green', 'none')['loci'];
        $lutinoMale = $est->estimate('male', 'lutino', 'none')['loci'];
        $checks = [
            'green♂ parblue ++ (split unknown)=0' => ($locusOf($greenMale, 'parblue')['standing'] ?? null) === 'unknown',
            'green♂ pied_dom ++ =90' => ($locusOf($greenMale, 'pied_dom')['standing'] ?? null) === 'look',
            'green♂ violet vv' => ($locusOf($greenMale, 'violet')['genotype'] ?? null) === 'vv',
            'green♀ ino +W =100' => ($locusOf($greenFemale, 'ino')['standing'] ?? null) === 'sure',
            'pied♂ Pi+/PiPi =50' => ($locusOf($piedMale, 'pied_dom')['standing'] ?? null) === 'narrowed',
            'lutino♂ pied_dom masked =0' => ($locusOf($lutinoMale, 'pied_dom')['standing'] ?? null) === 'unknown',
            'lutino♂ ino =100' => ($locusOf($lutinoMale, 'ino')['standing'] ?? null) === 'sure',
        ];
        $failed = array_keys(array_filter($checks, fn($v) => !$v));
        return [!$failed, $failed ? 'NG: ' . implode(' / ', $failed) : count($checks) . ' checks OK'];
    });
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= APP_NAME ?> Debug Test</title>
    <link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;700&family=Noto+Sans+JP:wght@400;500;700&family=JetBrains+Mono:wght@400&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css?v=debug2">
    <style>
        .debug-container {
            max-width: 1000px;
            margin: 2rem auto;
            padding: 1rem;
        }
        .debug-header {
            text-align: center;
            margin-bottom: 2rem;
        }
        .debug-header h1 {
            font-family: 'Orbitron', sans-serif;
            font-size: 2rem;
            color: #00ffcc;
            margin-bottom: 0.5rem;
        }
        .debug-header p {
            color: #99aabb;
        }
        .start-button {
            display: block;
            width: 100%;
            max-width: 400px;
            margin: 2rem auto;
            padding: 1.5rem 2rem;
            font-size: 1.5rem;
            font-weight: bold;
            font-family: 'Noto Sans JP', sans-serif;
            background: linear-gradient(135deg, #00ffcc, #00d4aa);
            color: #000;
            border: none;
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.3s;
            box-shadow: 0 4px 20px rgba(0, 255, 204, 0.3);
        }
        .start-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 30px rgba(0, 255, 204, 0.5);
        }
        .start-button:active {
            transform: translateY(0);
        }
        .results-section {
            margin-top: 2rem;
        }
        .results-summary {
            display: flex;
            justify-content: center;
            gap: 2rem;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
        }
        .summary-item {
            text-align: center;
            padding: 1rem 2rem;
            background: var(--bg-card, #1e2329);
            border-radius: 8px;
            min-width: 120px;
        }
        .summary-item.total { border-left: 4px solid #00ffcc; }
        .summary-item.passed { border-left: 4px solid #2ecc71; }
        .summary-item.failed { border-left: 4px solid #e74c3c; }
        .summary-number {
            font-size: 2rem;
            font-weight: bold;
            font-family: 'Orbitron', sans-serif;
        }
        .summary-item.total .summary-number { color: #00ffcc; }
        .summary-item.passed .summary-number { color: #2ecc71; }
        .summary-item.failed .summary-number { color: #e74c3c; }
        .summary-label {
            font-size: 0.9rem;
            color: #99aabb;
            margin-top: 0.25rem;
        }
        .category-section {
            margin-bottom: 2rem;
        }
        .category-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.75rem 1rem;
            background: linear-gradient(90deg, #1a1f26, #252b33);
            border-radius: 8px 8px 0 0;
            border-left: 4px solid #00ffcc;
            margin-bottom: 0;
        }
        .category-title {
            font-weight: bold;
            color: #fff;
            font-size: 1.1rem;
        }
        .category-stats {
            font-size: 0.9rem;
            color: #99aabb;
        }
        .category-stats .pass { color: #2ecc71; }
        .category-stats .fail { color: #e74c3c; }
        .test-list {
            list-style: none;
            padding: 0;
            margin: 0;
            background: var(--bg-card, #1e2329);
            border-radius: 0 0 8px 8px;
        }
        .test-item {
            display: flex;
            align-items: center;
            padding: 0.6rem 1rem;
            border-bottom: 1px solid #333;
        }
        .test-item:last-child {
            border-bottom: none;
        }
        .test-item.passed {
            border-left: 3px solid #2ecc71;
        }
        .test-item.failed {
            border-left: 3px solid #e74c3c;
        }
        .test-status {
            width: 24px;
            height: 24px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 0.85rem;
            margin-right: 0.75rem;
            flex-shrink: 0;
        }
        .test-item.passed .test-status {
            background: #2ecc71;
            color: #fff;
        }
        .test-item.failed .test-status {
            background: #e74c3c;
            color: #fff;
        }
        .test-info {
            flex: 1;
        }
        .test-name {
            font-weight: bold;
            color: #fff;
            font-size: 0.95rem;
        }
        .test-message {
            font-size: 0.8rem;
            color: #99aabb;
            font-family: 'JetBrains Mono', monospace;
            margin-top: 0.15rem;
        }
        .back-link {
            display: inline-block;
            margin-top: 2rem;
            padding: 0.75rem 1.5rem;
            background: var(--bg-tertiary, #252b33);
            color: #00ffcc;
            text-decoration: none;
            border-radius: 8px;
            transition: all 0.2s;
        }
        .back-link:hover {
            background: var(--bg-card, #1e2329);
        }
        .test-description {
            text-align: center;
            color: #99aabb;
            margin-bottom: 2rem;
            line-height: 1.6;
        }
        .test-description ul {
            display: inline-block;
            text-align: left;
            margin-top: 0.5rem;
        }
    </style>
</head>
<body>
    <div class="debug-container">
        <div class="debug-header">
            <h1><?= APP_NAME ?> Debug Test</h1>
            <p>遺伝計算エンジン 包括的テスト</p>
        </div>

        <?php if (!$runTests): ?>
            <div class="test-description">
                <p>以下の機能を複数の交配条件でテストします：</p>
                <ul>
                    <li><strong>配合結果</strong> - GeneticsCalculator</li>
                    <li><strong>目標プランナー</strong> - PathFinder</li>
                    <li><strong>一族推論</strong> - FamilyEstimatorV3</li>
                    <li><strong>遺伝型推定</strong> - GenotypeEstimator</li>
                    <li><strong>表現型解決</strong> - resolveColor</li>
                </ul>
            </div>
            <form method="POST" action="">
                <button type="submit" name="run_tests" value="1" class="start-button">
                    テスト開始
                </button>
            </form>
        <?php else: ?>
            <div class="results-section">
                <div class="results-summary">
                    <div class="summary-item total">
                        <div class="summary-number"><?= $totalTests ?></div>
                        <div class="summary-label">Total Tests</div>
                    </div>
                    <div class="summary-item passed">
                        <div class="summary-number"><?= $passedTests ?></div>
                        <div class="summary-label">Passed</div>
                    </div>
                    <div class="summary-item failed">
                        <div class="summary-number"><?= $failedTests ?></div>
                        <div class="summary-label">Failed</div>
                    </div>
                </div>

                <?php foreach ($testCategories as $catName => $catData): ?>
                    <div class="category-section">
                        <div class="category-header">
                            <span class="category-title"><?= htmlspecialchars($catName) ?></span>
                            <span class="category-stats">
                                <span class="pass"><?= $catData['passed'] ?> passed</span> /
                                <span class="fail"><?= $catData['failed'] ?> failed</span>
                            </span>
                        </div>
                        <ul class="test-list">
                            <?php foreach ($catData['tests'] as $test): ?>
                                <li class="test-item <?= $test['passed'] ? 'passed' : 'failed' ?>">
                                    <div class="test-status">
                                        <?= $test['passed'] ? '✓' : '✗' ?>
                                    </div>
                                    <div class="test-info">
                                        <div class="test-name"><?= htmlspecialchars($test['name']) ?></div>
                                        <div class="test-message"><?= htmlspecialchars($test['message']) ?></div>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endforeach; ?>

                <!-- JavaScript Tests Section -->
                <div id="js-test-section">
                    <div class="category-section" id="js-test-breeding-validator">
                        <div class="category-header">
                            <span class="category-title">JS: 組の評価（近交係数・交配の可否。infer.php）</span>
                            <span class="category-stats" id="bv-stats">
                                <span class="pass">0 passed</span> /
                                <span class="fail">0 failed</span>
                            </span>
                        </div>
                        <ul class="test-list" id="bv-tests"></ul>
                    </div>

                    <div class="category-section" id="js-test-health-guardian">
                        <div class="category-header">
                            <span class="category-title">JS: 組の評価（健康の規則。infer.php）</span>
                            <span class="category-stats" id="hg-stats">
                                <span class="pass">0 passed</span> /
                                <span class="fail">0 failed</span>
                            </span>
                        </div>
                        <ul class="test-list" id="hg-tests"></ul>
                    </div>
                </div>

                <form method="POST" action="" style="text-align: center;">
                    <button type="submit" name="run_tests" value="1" class="start-button" style="max-width: 300px; font-size: 1.2rem; padding: 1rem 1.5rem;">
                        再テスト
                    </button>
                </form>
            </div>
        <?php endif; ?>

        <div style="text-align: center;">
            <a href="index.php" class="back-link">← メインアプリに戻る</a>
        </div>
    </div>

    <!-- 正本（genetics.php）から注入する定数（index.php と同じ page_data.php の一覧。JS は表を引くだけ） -->
    <script>
    <?= pageConstantsScript() ?>
    </script>
    <!-- Load JS modules for testing（読む順は page_data.php の pageScripts） -->
    <?php foreach (preg_grep('/^(?:genodata|guardian|planner)\b/', pageScripts()) as $file): ?><script src="<?= $file ?>"></script>
    <?php endforeach; ?>

    <script>
    // ============================================================
    // JavaScript Test Runner
    // ============================================================
    (async function() {
        if (!document.getElementById('js-test-section')) return;

        const jsResults = { total: 0, passed: 0, failed: 0 };

        function addJsTestResult(listId, statsId, name, passed, message) {
            jsResults.total++;
            if (passed) jsResults.passed++;
            else jsResults.failed++;

            const list = document.getElementById(listId);
            const li = document.createElement('li');
            li.className = 'test-item ' + (passed ? 'passed' : 'failed');
            li.innerHTML = `
                <div class="test-status">${passed ? '✓' : '✗'}</div>
                <div class="test-info">
                    <div class="test-name">${name}</div>
                    <div class="test-message">${message}</div>
                </div>
            `;
            list.appendChild(li);

            // Update stats
            const passCount = list.querySelectorAll('.passed').length;
            const failCount = list.querySelectorAll('.failed').length;
            document.getElementById(statsId).innerHTML = `
                <span class="pass">${passCount} passed</span> /
                <span class="fail">${failCount} failed</span>
            `;
        }

        // ============================================================
        // 組の評価（infer.php の pair → genetics.php の PairEvaluator）。画面と同じ受け口に聞いて確かめる
        // ============================================================
        async function runPairTests() {
            const ask = async (sire, dam, plan) => (await fetch('infer.php', { method: 'POST', headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'pair', plan, sire, dam, birds: [] }) })).json();
            const bird = (id, sex, more = {}) => ({ id, sex, pedigree: {}, genotype: {}, inbreedingGen: 0, ...more });
            const kin = (id, sex, sire, dam) => bird(id, sex, { pedigree: { sire, dam } });
            const byColour = <?= json_encode(AgapornisLoci::genotypeData()['byColor']) ?>;   // 検査の個体を作る材料。画面へ渡す定数ではない
            const colour = (key, sex, gen) => bird(sex, sex, { genotype: byColour[key][sex], inbreedingGen: gen });
            const half = [kin('a', 'male', 'g', 'x'), kin('b', 'female', 'g', 'y')];
            const cases = [
                ['bv', 'Wright F: Half siblings = 12.5%', half, true, r => r.f === 0.125],
                ['bv', 'Wright F: Full siblings = 25%', [kin('a', 'male', 'g', 'x'), kin('b', 'female', 'g', 'x')], true, r => r.f === 0.25],
                ['bv', 'Wright F: Unrelated = 0%', [kin('a', 'male', 'g', 'x'), kin('b', 'female', 'h', 'y')], true, r => r.f === 0 && !r.validation.stop && !r.validation.rule],
                ['bv', 'Validate: Sire must be male', [bird('a', 'female'), bird('b', 'female')], true, r => r.validation.rule === 'sex_male'],
                ['bv', 'Validate: Dam must be female', [bird('a', 'male'), bird('b', 'male')], true, r => r.validation.rule === 'sex_female'],
                ['bv', 'Validate: Same bird detection', [bird('a', 'male'), bird('a', 'female')], true, r => r.validation.rule === 'same_bird'],
                ['bv', 'Validate: Half siblings blocked in plan mode', half, true, r => r.validation.stop === 'refuse' && r.validation.type === 'ethics'],
                ['bv', 'Validate: Half siblings warning in fact mode', half, false, r => !r.validation.stop && r.validation.rule === 'warning'],
                ['hg', 'Health: Safe pairing', [colour('green', 'male', 0), colour('green', 'female', 0)], true, r => r.health.canBreed && r.health.riskLevel === 'safe'],
                ['hg', 'Health: INO limit exceeded (gen 3)', [colour('lutino', 'male', 2), colour('lutino', 'female', 2)], true, r => !r.health.canBreed && r.health.items[0].lineage === 'ino'],
                ['hg', 'Health: Pallid limit exceeded (gen 3)', [colour('pallid_green', 'male', 2), colour('pallid_green', 'female', 2)], true, r => r.health.items[0]?.lineage === 'pallid'],
                ['hg', 'Health: Fallow limit exceeded (gen 3)', [colour('fallow_pale_green', 'male', 2), colour('fallow_bronze_green', 'female', 2)], true, r => r.health.items[0]?.lineage === 'fallow'],
                ['hg', 'Health: Dark DF x DF caution', [colour('olive', 'male', 0), colour('olive', 'female', 0)], true, r => r.health.canBreed && r.health.items[0]?.rule === 'double_factor'],
                ['hg', 'Health: Full siblings blocked', [kin('a', 'male', 'g', 'x'), kin('b', 'female', 'g', 'x')], true, r => r.health.items[0]?.rule === 'f_critical']
            ];
            for (const [list, name, [sire, dam], plan, ok] of cases) {
                let passed = false, note = '';
                try { const r = await ask(sire, dam, plan); passed = r.success === true && ok(r); note = JSON.stringify([r.f, r.validation, r.health?.riskLevel]); } catch (e) { note = e.message; }
                addJsTestResult(list + '-tests', list + '-stats', name, passed, passed ? 'OK' : note);
            }
        }

        // Run all JS tests
        await runPairTests();

        // Update PHP summary with JS results
        const totalEl = document.querySelector('.summary-item.total .summary-number');
        const passedEl = document.querySelector('.summary-item.passed .summary-number');
        const failedEl = document.querySelector('.summary-item.failed .summary-number');

        if (totalEl && passedEl && failedEl) {
            const phpTotal = parseInt(totalEl.textContent);
            const phpPassed = parseInt(passedEl.textContent);
            const phpFailed = parseInt(failedEl.textContent);

            totalEl.textContent = phpTotal + jsResults.total;
            passedEl.textContent = phpPassed + jsResults.passed;
            failedEl.textContent = phpFailed + jsResults.failed;
        }
    })();
    </script>
</body>
</html>

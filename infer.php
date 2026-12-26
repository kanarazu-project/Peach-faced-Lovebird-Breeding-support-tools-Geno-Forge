<?php
/**
 * infer.php - 家系図推論APIエンドポイント
 * Agapornis Gene-Forge v7.0
 * 
 * FamilyEstimatorV3 を呼び出して遺伝子型を推論する
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// OPTIONSリクエスト（プリフライト）への対応
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once 'genetics.php';

try {
    // POSTデータを取得
    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true);

    if (!$input) {
        throw new Exception('Invalid JSON input');
    }

    // アクション分岐
    $action = $input['action'] ?? 'infer';

    // =========================================
    // 整合性チェック API (action: checkConsistency)
    // =========================================
    if ($action === 'checkConsistency') {
        // 各個体は記録のまま受ける（sex・phenotype・genotype・fromDB）。羽色から遺伝子型を補わない
        $bird = function ($b): array {
            $b = is_array($b) ? $b : [];
            $ph = is_array($b['phenotype'] ?? null) ? $b['phenotype'] : ['baseColor' => (string)($b['phenotype'] ?? '')];
            return [
                'sex' => (string)($b['sex'] ?? ''),
                'phenotype' => ['baseColor' => AgapornisLoci::colorKeyFromName((string)($ph['baseColor'] ?? '')), 'darkness' => (string)($ph['darkness'] ?? '')],
                'genotype' => is_array($b['genotype'] ?? null) ? $b['genotype'] : [],
                'fromDB' => !empty($b['fromDB']),
            ];
        };
        $calculator = new GeneticsCalculator();
        $check = function ($trio) use ($calculator, $bird): array {
            if (!is_array($trio) || !isset($trio['sire'], $trio['dam'], $trio['child'])) throw new Exception('sire, dam and child are required');
            return $calculator->checkOffspringConsistency($bird($trio['sire']), $bird($trio['dam']), $bird($trio['child']));
        };
        // trios: 家系図の中の親子の組をまとめて確かめる（答えは同じ順の results）
        if (isset($input['trios'])) {
            if (!is_array($input['trios']) || count($input['trios']) > AgapornisLoci::MAX_OFFSPRING + 6) throw new Exception('too many trios');
            $result = ['results' => array_map($check, array_values($input['trios']))];
        } else {
            $result = $check($input);
        }

        $result['success'] = true;
        echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }

    // =========================================
    // 登録画面の入力 API (action: form): 羽色と遺伝子型の照合・相の並べ方・相の推定。計算は BirdForm
    // 入力: items（[{sex, known, unknown, colour, choices, stored, sire, dam, children: [{bird, mate}]}]。CSV は多数、登録画面は1件）
    // =========================================
    if ($action === 'form') {
        $rec = function ($b): ?array {
            if (!is_array($b)) return null;
            $ph = is_array($b['observed'] ?? null) ? $b['observed'] : [];
            $text = fn($v): string => is_string($v) ? $v : '';
            return [
                'sex' => $text($b['sex'] ?? null),
                'phenotype' => ['baseColor' => AgapornisLoci::colorKeyFromName($text($ph['baseColor'] ?? null)), 'darkness' => $text($ph['darkness'] ?? null)],
                'genotype' => is_array($b['genotype'] ?? null) ? $b['genotype'] : [],
            ];
        };
        $list = fn($v): array => is_array($v) ? $v : [];
        $items = [];
        foreach ($list($input['items'] ?? null) as $in) {
            $in = $list($in);
            $children = [];
            foreach ($list($in['children'] ?? null) as $c) {
                if (is_array($c) && ($cb = $rec($c['bird'] ?? null)) !== null) $children[] = ['bird' => $cb, 'mate' => $rec($c['mate'] ?? null)];
            }
            $items[] = (new BirdForm($in))->answer($list($in['choices'] ?? null), $list($in['stored'] ?? null),
                ['sire' => $rec($in['sire'] ?? null), 'dam' => $rec($in['dam'] ?? null), 'children' => $children]);
        }
        echo json_encode(['success' => true, 'items' => $items], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // =========================================
    // 個体の記録 API (action: records): 記録を読む・旧い記録を直す・外部のファイルの記録を受け入れる。計算は BirdRecord
    // 入力: items（[{do, bird: {sex, genotype, observed, phenotype, phase}}]。名前・コード・メモは受け取らない）
    // =========================================
    if ($action === 'records') {
        $items = array_map(fn($in) => BirdRecord::answer(is_array($in) ? $in : []), is_array($input['items'] ?? null) ? array_values($input['items']) : []);
        echo json_encode(['success' => true, 'items' => $items], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // =========================================
    // 家系図の入力画面 API (action: genotype): 直した座位だけを記録の遺伝子型に反映する。計算は BirdRecord::edit
    // 入力: bird（直す前の記録）・values（座位 → 画面の値）・changed（直した座位）・sex（直したあとの性別）・registered（登録から入れた個体か）・phenotype（羽色・眼の色・ダーク因子）
    // 答えの fits は羽色と遺伝子型が合うか、conflicts は眼の色・ダーク因子が羽色と合わないところ
    // =========================================
    if ($action === 'genotype') {
        $list = fn($v): array => is_array($v) ? $v : [];
        $genotype = (new BirdRecord($list($input['bird'] ?? null)))->edit($list($input['values'] ?? null), $list($input['changed'] ?? null),
            is_string($input['sex'] ?? null) ? $input['sex'] : '', !empty($input['registered']));
        $fits = BirdForm::colourFits(is_string($input['sex'] ?? null) ? $input['sex'] : '', $list($input['values'] ?? null), is_string($input['colour'] ?? null) ? $input['colour'] : '');
        echo json_encode(['success' => true, 'genotype' => BirdRecord::asObject($genotype), 'fits' => $fits,
            'conflicts' => AgapornisLoci::phenotypeConflicts(array_filter($list($input['phenotype'] ?? null), 'is_string'))], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // =========================================
    // 組の評価 API (action: pair): 近交係数・交配の可否・健康の規則。計算は PairEvaluator
    // 入力: sire・dam（記録。登録済みなら番号だけでもよい）、birds（2羽の祖先の記録）、mode（plan か fact）
    // =========================================
    // 個体の記録の羽色・濃さは文字だけを受ける（配列などは、書かれていないものとして扱う）
    $record = function ($b) {
        if (is_array($b)) $b['observed'] = array_filter(is_array($b['observed'] ?? null) ? $b['observed'] : [], 'is_string');
        return $b;
    };
    $records = fn($list): array => is_array($list) ? array_map($record, $list) : [];
    if ($action === 'pair') {
        if (!is_array($input['sire'] ?? null) || !is_array($input['dam'] ?? null)) throw new Exception('sire and dam are required');
        $pairs = new PairEvaluator($records($input['birds'] ?? null));
        echo json_encode(['success' => true] + $pairs->evaluate($record($input['sire']), $record($input['dam']), ($input['mode'] ?? 'plan') !== 'fact'), JSON_UNESCAPED_UNICODE);
        exit;
    }

    // =========================================
    // 繁殖計画 API (action: plan): 登録した個体（番号・性別・羽色・遺伝子型・血統欄・近親の世代数）と目標の色から計画を立てる。計算は BreedingPlan
    // =========================================
    if ($action === 'plan') {
        $plan = new BreedingPlan($records($input['birds'] ?? null), is_string($input['targetKey'] ?? null) ? $input['targetKey'] : '');
        echo json_encode(['success' => true] + $plan->make(), JSON_UNESCAPED_UNICODE);
        exit;
    }

    // =========================================
    // 家系図推論 API (action: infer / default)
    // =========================================
    $targetPosition = $input['target'] ?? null;
    $birds = $input['birds'] ?? [];
    
    if (!$targetPosition) {
        throw new Exception('target position is required');
    }
    
    if (empty($birds)) {
        throw new Exception('birds data is required');
    }
    
    // birds配列をfamilyMap形式に変換
    $familyMap = [
        'name' => 'Family Inference',
        'offspring' => [],
    ];
    
    foreach ($birds as $bird) {
        $position = $bird['position'] ?? null;
        if (!is_string($position) || $position === '') continue;
        
        // phenotypeを正規化
        $phenotype = $bird['phenotype'] ?? [];
        if (is_array($phenotype)) {
            $normalizedPhenotype = [
                'baseColor' => (string)($phenotype['baseColor'] ?? ''),
                'eyeColor' => (string)($phenotype['eyeColor'] ?? ''),
                'darkness' => (string)($phenotype['darkness'] ?? ''),
            ];
        } else {
            // 文字列の場合（後方互換）
            $normalizedPhenotype = [
                'baseColor' => (string)$phenotype,
                'eyeColor' => '',
                'darkness' => '',
            ];
        }
        
        // 後方互換マッピング適用
        $normalizedPhenotype['baseColor'] = AgapornisLoci::colorKeyFromName($normalizedPhenotype['baseColor']);
        
        $birdData = [
            'fromDB' => !empty($bird['fromDB']),
            'sex' => $bird['sex'] ?? 'unknown',
            'name' => $bird['name'] ?? '',
            'phenotype' => $normalizedPhenotype,
            'genotype' => $bird['genotype'] ?? [],
            'tentativeGeno' => $bird['tentativeGeno'] ?? [],
        ];
        
        // offspring_N 形式の場合
        if (preg_match('/^offspring_(\d+)$/', $position, $m)) {
            $idx = (int)$m[1];
            $familyMap['offspring'][$idx] = $birdData;
        } else {
            // sire, dam, sire_sire, etc.
            $familyMap[$position] = $birdData;
        }
    }
    
    // FamilyEstimatorV3 で推論実行
    $estimator = new FamilyEstimatorV3();
    $result = $estimator->estimate($familyMap, $targetPosition);
    
    // 推定できなかった理由（error）があるときは失敗として返す（以前は成功と返し、画面に数字の無い「推論結果」が出た）
    if (!isset($result['success'])) {
        $result['success'] = empty($result['error']);
    }
    
    // 結果を整形して返す
    if (isset($result['loci']) && is_array($result['loci'])) {
        $possibleGenotypes = [];
        
        foreach ($result['loci'] as $locus) {
            if (!empty($locus['candidates'])) {
                foreach ($locus['candidates'] as $candidate) {
                    $possibleGenotypes[] = [
                        'locus' => $locus['locusKey'],
                        'genotype' => [$locus['locusKey'] => $candidate['genotype']],
                        'probability' => $candidate['probability'] / 100,
                    ];
                }
            }
        }
        
        $result['possibleGenotypes'] = $possibleGenotypes;
        
        // 確定アレルを抽出
        $confirmedAlleles = [];
        foreach ($result['loci'] as $locus) {
            if ($locus['isConfirmed'] ?? false) {
                $confirmedAlleles[$locus['locusKey']] = $locus['topGenotype'];
            }
        }
        $result['confirmedAlleles'] = $confirmedAlleles;
    }
    
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}

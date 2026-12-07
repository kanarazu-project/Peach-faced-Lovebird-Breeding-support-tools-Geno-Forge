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

/**
 * 後方互換: レガシー色名を現在のキーにマッピング
 * @param string $colorName 入力色名
 * @return string 正規化された色キー
 */
function mapLegacyColorName(string $colorName): string {
    // 空文字（未入力）は未知のまま返す。未知の羽色をグリーン（野生型）として扱わない（Unknown ≠ Wild Type）
    if ($colorName === '') {
        return '';
    }

    // 既にCOLOR_DEFINITIONSに存在すればそのまま返す
    if (isset(AgapornisLoci::COLOR_DEFINITIONS[$colorName])) {
        return $colorName;
    }

    // レガシー名マッピング（旧名 → 新名）
    // v7.3.15: dark-green → darkgreen に修正（アンダースコアなし）
    $legacyMap = [
        // ハイフン区切り → 正しいキー名
        'opaline-green' => 'opaline_green',
        'opaline-aqua' => 'opaline_aqua',
        'dark-green' => 'darkgreen',  // 修正: dark_green → darkgreen
        'pale-headed' => 'pale_headed',
        // 旧略称
        'wg' => 'green',
        'normal' => 'green',
        'wildtype' => 'green',
        'wild_type' => 'green',
        // 大文字小文字正規化
        'Green' => 'green',
        'Aqua' => 'aqua',
        'Turquoise' => 'turquoise',
        'Lutino' => 'lutino',
        'Creamino' => 'creamino',
    ];

    // 小文字変換してマッピング確認
    $lower = strtolower($colorName);
    if (isset($legacyMap[$lower])) {
        return $legacyMap[$lower];
    }

    // マッピングにも無ければ元の値を返す
    return $colorName;
}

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
                'phenotype' => ['baseColor' => mapLegacyColorName((string)($ph['baseColor'] ?? '')), 'darkness' => (string)($ph['darkness'] ?? '')],
                'genotype' => is_array($b['genotype'] ?? null) ? $b['genotype'] : [],
                'fromDB' => !empty($b['fromDB']),
            ];
        };
        if (!isset($input['sire'], $input['dam'], $input['child'])) {
            throw new Exception('sire, dam and child are required');
        }
        $calculator = new GeneticsCalculator();
        $result = $calculator->checkOffspringConsistency($bird($input['sire']), $bird($input['dam']), $bird($input['child']));

        $result['success'] = true;
        echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }

    // =========================================
    // 連鎖の相の推定 API (action: phase)
    // 入力: bird・sire・dam（記録: sex・phenotype・genotype）と children（[{bird, mate}]）。計算は GeneticsCalculator::phasePosterior
    // =========================================
    if ($action === 'phase') {
        $rec = function ($b): ?array {
            if (!is_array($b)) return null;
            $ph = is_array($b['phenotype'] ?? null) ? $b['phenotype'] : ['baseColor' => (string)($b['phenotype'] ?? '')];
            return [
                'sex' => (string)($b['sex'] ?? ''),
                'phenotype' => ['baseColor' => mapLegacyColorName((string)($ph['baseColor'] ?? '')), 'darkness' => (string)($ph['darkness'] ?? '')],
                'genotype' => is_array($b['genotype'] ?? null) ? $b['genotype'] : [],
            ];
        };
        $bird = $rec($input['bird'] ?? null);
        if ($bird === null) throw new Exception('bird is required');
        $children = [];
        foreach (is_array($input['children'] ?? null) ? $input['children'] : [] as $c) {
            if (is_array($c) && ($cb = $rec($c['bird'] ?? null)) !== null) $children[] = ['bird' => $cb, 'mate' => $rec($c['mate'] ?? null)];
        }
        $groups = (new GeneticsCalculator())->phasePosterior($bird, $rec($input['sire'] ?? null), $rec($input['dam'] ?? null), $children);
        echo json_encode(['success' => true, 'groups' => $groups], JSON_UNESCAPED_UNICODE);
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
        if (!$position) continue;
        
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
        $normalizedPhenotype['baseColor'] = mapLegacyColorName($normalizedPhenotype['baseColor']);
        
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
    
    // 成功フラグを追加（既にある場合は上書きしない）
    if (!isset($result['success'])) {
        $result['success'] = true;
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
    
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}

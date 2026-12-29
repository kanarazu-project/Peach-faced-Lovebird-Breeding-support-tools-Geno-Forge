<?php
/**
 * infer.php - 家系図推論APIエンドポイント
 * Agapornis Geno-Forge v7.0
 * 
 * FamilyEstimatorV3 を呼び出して遺伝子型を推論する
 */

require_once 'version.php';
serverSetup();   // エラーはサーバーの記録にだけ書く（内部の情報を答えに混ぜない。index.php と同じ）

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');   // 答えの中の入力を、HTML として読ませない
// 1回の計算は 30 秒まで（PHP の標準と同じ）。サーバーの設定が無制限でも、大きな入力1つで計算し続けさせない。短い設定は延ばさない
if (function_exists('ini_get') && function_exists('ini_set') && (($limit = (int)ini_get('max_execution_time')) === 0 || $limit > 30)) ini_set('max_execution_time', '30');
// 時間かメモリの上限で打ち切られたら、その理由を答える（黙って終わると、画面は「つながらない」と区別できない）
register_shutdown_function(function () {
    if (!preg_match('/^(Maximum execution time|Allowed memory size)/', error_get_last()['message'] ?? '') || headers_sent()) return;
    echo json_encode(['success' => false, 'error' => 'calc_too_long']);   // 番号は PHP が 500 にする
});

// このアプリの画面からだけ使う。ほかのサイトを許す見出し（CORS）は出さない。
// JSON の送信は、ほかのサイトのページからだとブラウザが先に許可を尋ね、許す見出しが無いので送られない。
// 尋ねずに送れる形（フォーム・text/plain など）は、計算の前にここで断る
if (!preg_match('~^application/json\s*(;|$)~i', $_SERVER['CONTENT_TYPE'] ?? '')) {
    http_response_code(415);
    echo json_encode(['success' => false, 'error' => 'Content-Type must be application/json']);
    exit;
}

// 更新の前に開いた画面からの依頼は、計算せずに読み込み直しを頼む（古い部品が、新しい答えを読み違えない）
$pageBuild = $_SERVER['HTTP_X_APP_BUILD'] ?? '';
if ($pageBuild !== '' && $pageBuild !== appBuild()) {
    http_response_code(409);
    echo json_encode(['success' => false, 'error' => 'page_outdated']);
    exit;
}

require_once 'genetics.php';

try {
    // POSTデータを取得
    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true);

    if (!$input) {
        throw new InvalidArgumentException('Invalid JSON input');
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
            return [
                'sex' => (string)($b['sex'] ?? ''),
                'phenotype' => AgapornisLoci::observedInput($b['phenotype'] ?? null),
                'genotype' => is_array($b['genotype'] ?? null) ? $b['genotype'] : [],
                'fromDB' => !empty($b['fromDB']),
            ];
        };
        $estimator = new FamilyEstimatorV3();
        $check = function ($trio) use ($estimator, $bird): array {
            if (!is_array($trio) || !isset($trio['sire'], $trio['dam'], $trio['child'])) throw new InvalidArgumentException('sire, dam and child are required');
            return $estimator->checkOffspringConsistency($bird($trio['sire']), $bird($trio['dam']), $bird($trio['child']));
        };
        // trios: 家系図の中の親子の組をまとめて確かめる（答えは同じ順の results）
        if (isset($input['trios'])) {
            if (!is_array($input['trios']) || count($input['trios']) > AgapornisLoci::MAX_OFFSPRING + count(AgapornisLoci::PEDIGREE_PARENTS)) throw new InvalidArgumentException('too many trios');
            $result = ['results' => array_map($check, array_values($input['trios']))];
        } else {
            $result = $check($input);
        }

        // broods: 同じ父母の子たち [{sire, dam, children}]。答えは同じ順で、1羽ずつの確かめでは言えない、合わない座位
        if (isset($input['broods'])) {
            if (!is_array($input['broods']) || count($input['broods']) > AgapornisLoci::MAX_OFFSPRING) throw new InvalidArgumentException('too many broods');
            $result['broods'] = array_map(function ($b) use ($estimator, $bird): array {
                if (!is_array($b) || !isset($b['sire'], $b['dam']) || !is_array($b['children'] ?? null) || count($b['children']) > AgapornisLoci::MAX_OFFSPRING) throw new InvalidArgumentException('sire, dam and children are required');
                return $estimator->checkBroodConsistency($bird($b['sire']), $bird($b['dam']), array_map($bird, $b['children']));
            }, array_values($input['broods']));
        }

        $result['success'] = true;
        echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }

    // =========================================
    // 登録画面の入力 API (action: form): 羽色と遺伝子型の照合・相の並べ方・相の推定。計算は BirdForm
    // 入力: items（[{sex, known, unknown, colour, choices, stored, id, birds}]。birds は、この個体（id）と近い親子の記録（番号はこの問い合わせの中だけのもの）。CSV は多数、登録画面は1件）
    // =========================================
    if ($action === 'form') {
        $list = fn($v): array => is_array($v) ? $v : [];
        $items = [];
        foreach ($list($input['items'] ?? null) as $in) {
            $in = $list($in);
            $items[] = (new BirdForm($in))->answer($list($in['choices'] ?? null), $list($in['stored'] ?? null), (new KinPhases($list($in['birds'] ?? null)))->around($in['id'] ?? null));
        }
        echo json_encode(['success' => true, 'items' => $items], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // =========================================
    // 相の推定 API (action: phases): 登録した個体の、連鎖する座位の並べ方を親子の記録から求めて入れた遺伝子型。計算は KinPhases
    // 入力: id（その個体の番号）、birds（その個体と、近い親子の記録）
    // =========================================
    if ($action === 'phases') {
        echo json_encode(['success' => true, 'genotype' => BirdRecord::asObject((new KinPhases(is_array($input['birds'] ?? null) ? $input['birds'] : []))->genotype($input['id'] ?? null))], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // =========================================
    // 個体の記録 API (action: records): 記録を読む・外部のファイルの記録を受け入れる。計算は BirdRecord
    // 入力: items（[{do, bird: {sex, genotype, observed, phenotype}}]。名前・コード・メモは受け取らない）
    // =========================================
    if ($action === 'records') {
        $items = array_map(function ($in) {
            $in = is_array($in) ? $in : [];
            return BirdRecord::answer($in) + (($in['do'] ?? '') === 'import' && is_array($in['bird'] ?? null) && BirdForm::recordClashes($in['bird']) ? ['clash' => true] : []);
        }, is_array($input['items'] ?? null) ? array_values($input['items']) : []);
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
        if (!is_array($input['sire'] ?? null) || !is_array($input['dam'] ?? null)) throw new InvalidArgumentException('sire and dam are required');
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
    
    if (!$targetPosition || !is_string($targetPosition)) {
        throw new InvalidArgumentException('target position is required');
    }
    
    if (empty($birds) || !is_array($birds)) {
        throw new InvalidArgumentException('birds data is required');
    }
    
    // birds配列をfamilyMap形式に変換
    $familyMap = [
        'name' => 'Family Inference',
        'offspring' => [],
    ];
    
    foreach ($birds as $bird) {
        if (!is_array($bird)) continue;
        $position = $bird['position'] ?? null;
        if (!is_string($position) || $position === '') continue;
        
        $birdData = [
            'fromDB' => !empty($bird['fromDB']),
            'sex' => in_array($bird['sex'] ?? null, ['male', 'female'], true) ? $bird['sex'] : 'unknown',
            'individual' => $bird['individual'] ?? '',   // 同じ個体が2か所に居るときの、その場かぎりの番号
            'name' => $bird['name'] ?? '',
            'phenotype' => $bird['phenotype'] ?? [],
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
    
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    
} catch (InvalidArgumentException $e) {
    // 読めない入力: 断る理由を返す
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    // 計算の途中の失敗: 詳しいことはサーバーの記録にだけ書く（index.php と同じ。送られた記録の中身は書かない）
    error_log('infer: ' . get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'internal error'], JSON_UNESCAPED_UNICODE);
}

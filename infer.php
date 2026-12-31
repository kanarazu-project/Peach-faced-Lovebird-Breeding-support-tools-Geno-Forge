<?php
/**
 * infer.php - 画面からの問い合わせの受け口（HTTP だけ）。中身を読んで答えるのは genetics.php の Api
 * Agapornis Geno-Forge
 */

require_once 'version.php';
serverSetup();   // エラーはサーバーの記録にだけ書く（内部の情報を答えに混ぜない。index.php と同じ）

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');   // 答えの中の入力を、HTML として読ませない
// 時間かメモリの上限で打ち切られたら、その理由を答える（黙って終わると、画面は「つながらない」と区別できない）
register_shutdown_function(function () {
    if (!cutByLimit()) return;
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

if (pageOutdated()) exit(json_encode(['success' => false, 'error' => 'page_outdated']));

require_once 'genetics.php';

try {
    echo json_encode(['success' => true] + Api::answer(json_decode((string)file_get_contents('php://input'), true)), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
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

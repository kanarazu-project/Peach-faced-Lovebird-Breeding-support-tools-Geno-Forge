<?php
/**
 * アプリの名前と版（正本）。画面の題名・血統書・アプリ内 README は、ここから引く。README.md の題名との一致は scripts/doc-check が確かめる。
 * 保存先の名前（genodata.js の SAVED）は、公開後に変えると、保存済みの記録が読めなくなる。公開先の URL（/gene-forge/）はサーバーの場所
 */
const APP_NAME = 'Geno-Forge';
const APP_VERSION = '8.0';
/** 動く PHP のいちばん古い版（README.md との一致は scripts/doc-check） */
const PHP_MIN = '7.4';
/** 置いてあるリポジトリ。画面のリンクと、アプリ内 README の導入の手順が引く（README.md との一致は scripts/doc-check） */
const REPO_URL = 'https://github.com/kanarazu-project/Peach-faced-Lovebird-Breeding-support-tools-Geno-Forge';
/** 使ってよい条件。アプリ内 README が引く（README.md・各ファイルの頭との一致は scripts/doc-check） */
const LICENSE = 'CC BY-NC-SA 4.0';
const LICENSE_NAME = 'Creative Commons Attribution-NonCommercial-ShareAlike 4.0';
/** 手元で動かすときの番地（README の命令と、開く案内） */
const LOCAL_HOST = 'localhost:8000';
/** 題名とタブの印（絵文字1つ） */
const APP_ICON = '🦜';
function iconTag(): string { return '<link rel="icon" href="data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><text y=%22.9em%22 font-size=%2290%22>' . APP_ICON . '</text></svg>">'; }
/** 1回の計算の上限（秒。PHP の標準と同じ）。サーバーは serverSetup がここで打ち切り、画面は、その答えが届くまで待つ */
const CALC_SECONDS = 30;

/**
 * どのページも最初に呼ぶ、サーバーの設定。エラーはサーバーの記録にだけ書き、文字は UTF-8 で送り、PHP の版を外に見せない。
 * 設定の関数を止めてあるサーバーでは、そのサーバーの設定のまま動かす（PHP 8 では、止めた関数を呼ぶとページごと止まる）
 */
function serverSetup(): void {
    foreach (['display_errors' => '0', 'log_errors' => '1', 'default_charset' => 'UTF-8'] as $key => $value) if (function_exists('ini_set')) ini_set($key, $value);
    // サーバーの設定が無制限でも、大きな入力1つで計算し続けさせない。短い設定は延ばさない
    if (function_exists('ini_get') && function_exists('ini_set') && (($limit = (int)ini_get('max_execution_time')) === 0 || $limit > CALC_SECONDS) && PHP_SAPI !== 'cli') ini_set('max_execution_time', (string)CALC_SECONDS);
    if (function_exists('header_remove')) header_remove('X-Powered-By');
}

/** 計算の途中の失敗を、サーバーの記録に書く（画面にも infer.php の答えにも出さない）。送られた記録の中身は書かない: 呼び出しの段（引数が付くことがある）は書かず、起きた場所だけを書く */
function logFailure(string $what, Throwable $e): void {
    error_log($what . ': ' . get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
}

/** 計算と記録の読み書きをする部品の中身の印。更新の前に開いた画面が、新しい部品と食い違ったまま動き続けないように見比べる */
function appBuild(): string {
    // 自分だけで完結したページは数えない（更新しても、開いてある画面とは食い違わない）
    $files = array_merge(glob(__DIR__ . '/*.js') ?: [], array_filter(glob(__DIR__ . '/*.php') ?: [], fn($f) => !in_array(basename($f), ['readme.php', 'readme_lang.php', 'debug_test.php'], true)));
    return substr(md5(implode('', array_map('md5_file', $files))), 0, 12);
}
/** 更新の前に開いた画面からの依頼か。そうなら、答えずに読み込み直しを頼む（古い画面が新しい答えを読み違えない・画面と CSV で違う版の計算を出さない）。番号は 409、理由の符号は page_outdated */
function pageOutdated(): bool {
    $page = $_SERVER['HTTP_X_APP_BUILD'] ?? '';
    if ($page === '' || $page === appBuild()) return false;
    http_response_code(409);
    return true;
}
/** 時間かメモリの上限で打ち切られ、まだ何も答えていないなら、その理由の符号（辞書の文の鍵）。そうでなければ ''（register_shutdown_function の中で聞く） */
function cutByLimit(): string {
    $said = error_get_last()['message'] ?? '';
    foreach (['maximum execution time' => 'calc_too_long', 'allowed memory size' => 'calc_too_big'] as $head => $why) if (stripos($said, $head) === 0 && !headers_sent()) return $why;
    return '';
}

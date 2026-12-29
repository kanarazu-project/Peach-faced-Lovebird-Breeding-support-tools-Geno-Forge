<?php
/**
 * アプリの名前と版（正本）。画面の題名・血統書・アプリ内 README は、ここから引く。README.md の題名との一致は scripts/doc-check が確かめる。
 * 保存先の名前（birds.js・app.js・family.js の genoforge_…）は、公開後に変えると、保存済みの記録が読めなくなる。公開先の URL（/gene-forge/）はサーバーの場所
 * 登録データの版（birds.js の BirdDB.VERSION）は別: 記録の形を変えたときだけ上げる（上げると、保存済みの記録の移行が走る）
 */
const APP_NAME = 'Geno-Forge';
const APP_VERSION = '8.0';
/** 1回の計算の上限（秒。PHP の標準と同じ）。サーバーは serverSetup がここで打ち切り、画面（genodata.js の askServer）は、その答えが届くまで待つ */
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

/** 計算と記録の読み書きをする部品の中身の印。更新の前に開いた画面が、新しい部品と食い違ったまま動き続けないように見比べる（genodata.js の askServer と infer.php、birds.js の lockReason） */
function appBuild(): string {
    $files = array_merge(glob(__DIR__ . '/*.js') ?: [], [__DIR__ . '/genetics.php', __DIR__ . '/infer.php', __DIR__ . '/index.php']);
    return substr(md5(implode('', array_map('md5_file', $files))), 0, 12);
}

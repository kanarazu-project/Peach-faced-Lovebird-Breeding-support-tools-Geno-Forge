<?php
require_once 'version.php';
serverSetup();
header('Content-Type: text/html; charset=utf-8');   // サーバーの標準の文字コードが UTF-8 以外でも、文字が化けず、JS も読める
// ブラウザに守らせる決まり: 部品は自分のサイトと書体だけから読む・画面の通信とフォームの送り先は自分のサイトだけ・ほかのサイトの枠に入れさせない。
// 文字の無害化（escapeHtml・htmlspecialchars）に漏れがあったときの被害を狭める。防ぎきるものではない: このページは script を直に書くので
// 'unsafe-inline' が要り、紛れ込んだ script は動く。ほかのサイトのページへ移る形で記録を持ち出すことも、この決まりでは止まらない
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; img-src 'self' data:; connect-src 'self'; form-action 'self'; base-uri 'none'; object-src 'none'; frame-ancestors 'self'");
header('X-Content-Type-Options: nosniff');
error_reporting(E_ALL);

/**
 * @license CC BY-NC-SA 4.0
 * Commercial use requires consultation.
 * NPO/Educational use welcome.
 * 
 * 「制度は責任を放棄した。制度外がそれを果たす。」
 * 制度外文明・かならづプロジェクト
 *
 * Agapornis Geno-Forge v7.0
 * 連鎖遺伝（Linkage Genetics）対応版
 * FamilyEstimator V3 搭載
 * 色名: 英語の名前に、ALBS の出陳区分がある色だけ ALBS 名を添える（AgapornisLoci::displayName）。区分の無い色は AOC
 * 
 * v6.7.3 → v6.7.4 変更点:
 * - 全ハードコードをt()関数呼び出しに統一
 * - 多言語対応基盤整備
 */
require_once 'genetics.php';
require_once 'lang.php';

// 計算の条件の持ち主は、ページの URL（asked。フォームも CSV も GET で送る）。Cookie は言語だけに使う。
// URL・フォームの項目は、どれも1つの値（文字列）として受け取る。`target[]=x` のような配列が来たら空の値として扱う
// （そのまま使うと型の誤りで PHP が止まっていた。空なら、ふだんの入力の誤りとして表示される）
foreach (['_GET', '_COOKIE'] as $__src) {
    foreach ($GLOBALS[$__src] as $__k => $__v) if (is_array($__v)) $GLOBALS[$__src][$__k] = '';
}
unset($__src, $__k, $__v);

/** 座位の、画面の言語での名前 */
function locusName(string $locus): string {
    return AgapornisLoci::nameIn(AgapornisLoci::LOCI[$locus]['name'], getLang());
}

/** 画面の条件（URL）。羽色は、旧称や画面の名前で書いてあってもキーにそろえて、計算・欄・見出しのどれもが同じ値を読む */
function asked(): array {
    static $in = null;
    if ($in === null) foreach ($in = $_GET as $k => $v) if (is_string($v) && preg_match('/(^|_)baseColor$|^target$/', (string)$k)) $in[$k] = AgapornisLoci::colorKeyFromName($v);
    return $in;
}

$lang = getLang();
// 時間かメモリの上限で計算が打ち切られたら、白い画面で終わらせず、理由と戻り道を出す（計算は、画面を書き始める前に行う）
register_shutdown_function(function () use ($lang) {
    if (!preg_match('/^(Maximum execution time|Allowed memory size)/', error_get_last()['message'] ?? '') || headers_sent()) return;
    header('Content-Type: text/html; charset=utf-8');
    if (function_exists('header_remove')) header_remove('Content-Disposition');
    echo '<!DOCTYPE html><html lang="' . $lang . '"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><p id="calcCut">⚠️ ' . htmlspecialchars(t('calc_too_long')) . '</p><p><a href="index.php?lang=' . $lang . '">←</a></p>';
});
// セキュリティ: langパラメータをホワイトリストで検証
if (isset($_GET['lang']) && $_GET['lang'] === $lang) {   // $lang は getLang() が辞書の言語だけに絞った値
    setcookie('lang', $lang, [
        'expires' => time() + 86400 * 365,
        'path' => rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/\\') . '/',   // 同じサーバーの別の写しや、ほかのアプリへ送らない
        'secure' => isset($_SERVER['HTTPS']),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
}

/**
 * 交配計算・家系推定の通知（エラー・読み替え・前提）を、今の言語の文にする
 * @param array $item ['code' => ..., 'parent' => 'f'|'m', 'locus' => ..., 'value' => ..., ...]
 * @param string $who 親の話でないとき（育成計画・推定）の、入力の欄の呼び名
 */
function calcMessage(array $item, string $lang, string $who = ''): string {
    $params = [
        '{parent}' => isset($item['parent']) ? t($item['parent'] === 'f' ? 'father' : 'mother') : $who,
        '{locus}' => isset($item['locus']) ? locusName($item['locus']) : '',
        '{value}' => (string)($item['value'] ?? ''),
        '{to}' => (string)($item['to'] ?? ''),
        '{loci}' => implode(isset($item['group']) ? '–' : ', ', array_map('locusName', $item['loci'] ?? [])),
        '{n}' => (string)($item['arrangements'] ?? ''),
    ];
    // 濃さ欄が羽色と合わない: 欄の選択肢と同じ言葉で出す
    if (($item['code'] ?? '') === 'dark_conflict') {
        $word = fn($v) => t('dark_' . $v);
        $params = ['{colour}' => AgapornisLoci::nameIn(AgapornisLoci::colours()[$item['colour']], $lang), '{value}' => $word($item['value']), '{to}' => $word($item['to'])];
        return (isset($item['parent']) ? t($item['parent'] === 'f' ? 'father' : 'mother') . ': ' : '') . strtr(t('calc_' . $item['code']), $params);
    }
    return strtr(t('calc_' . ($item['code'] ?? '')), $params);
}

/**
 * 配合結果の1行の注記: 見た目に出ない変異（全員が持つ・一部が持つ）と、見た目で区別できないもう一方の色
 * @return array [[CSS のクラス, 文], ...]
 */
function offspringNotes(array $row, string $lang): array {
    $out = [];
    foreach (GeneticsCalculator::hiddenCarriers($row) as $who => $carried) if ($carried) {
        $list = implode(', ', array_map(fn($c) => AgapornisLoci::nameIn(AgapornisLoci::alleleName($c[0], $c[1]), $lang) . ($c[2] ? ' ' . implode('/', $c[2]) : ''), $carried));
        $out[] = ['calc-hidden', strtr(t('calc_hidden_' . $who), ['{list}' => $list])];
    }
    if (isset($row['mixed'])) $out[] = ['calc-mixed', strtr(t('calc_mixed'), ['{loci}' => implode(' + ', array_map('locusName', $row['mixed']))])];
    if (isset($row['twin'])) $out[] = ['calc-twin', strtr(t('calc_twin'), ['{colour}' => AgapornisLoci::nameIn($row['twin'], $lang)])];
    return $out;
}

/**
 * 欄の値。計算・見出し・入力の欄の、どれもこれを使う。$first は、まだ計算を頼まれていない欄の初めの値:
 * 計算を頼まれたのに書いていない欄は、空のまま正本へ渡し（正本が断る）、画面の欄も選んでいない姿にする
 */
function entered(string $action, string $field, string $first): string {
    $value = asked()[$field] ?? ((asked()['action'] ?? '') === $action ? '' : $first);
    return is_string($value) ? $value : '';
}

/** 選んである値が一覧に無いとき（書いていない・無い値）の、先頭の選択肢。これが無いと、ブラウザが一覧の1つめを選んだ姿で出す */
function unlisted(bool $listed): string { return $listed ? '' : '<option value="" selected>' . t('select_placeholder') . '</option>'; }

/** 直接入力の遺伝子型の欄の値。書いていない座位は、計算も欄も野生型と読む */
function genotypeInput(string $field, string $locus, string $sex): string {
    $value = asked()[$field] ?? AgapornisLoci::wildGenotype($locus, $sex);
    return is_string($value) ? AgapornisLoci::canonicalGenotype($locus, $value) : '';
}

/**
 * 遺伝子型の欄。座位ごとの名前と、その性別で選べる値（選択肢と表記は AgapornisLoci::genotypeOptions() が正本）。
 * $prefix = 計算の入力の欄の名前の頭（URL の値を選んでおく）。空なら登録・家系図の欄のひな形: 「不明」から始まり、名前は写して使う画面が付ける。
 * 性別不明では、伴性の座位は選べない（オスとメスで書き方が違う）
 */
function genotypeFields(string $sex, string $prefix = ''): string {
    $html = '';
    foreach (AgapornisLoci::genotypeOptions() as $locus => $sets) {
        $selected = $prefix === '' ? '' : genotypeInput($prefix . $locus, $locus, $sex);
        $html .= '<div class="form-group"><label class="form-label">' . htmlspecialchars(locusName($locus)) . '</label><select ' . ($prefix === '' ? 'data-locus="' . $locus . '" class="form-select"' : 'name="' . $prefix . $locus . '"') . '>';
        $items = array_merge($prefix === '' ? [['', t('unknown')]] : [], $sets['options'] ?? $sets[$sex] ?? []);
        $html .= unlisted(in_array($selected, array_column($items, 0), true));
        foreach ($items as [$value, $label])
            $html .= '<option value="' . htmlspecialchars($value) . '"' . ($selected === $value ? ' selected' : '') . '>' . htmlspecialchars($label) . '</option>';
        $html .= '</select></div>';
    }
    return $html;
}

/** 性別の選択肢。性別を選ぶ欄は、どれもこれを使う */
function sexOptions(?string $selected = null, bool $unknown = false): string {
    return unlisted($selected === null || in_array($selected, AgapornisLoci::SEXES, true)) . implode('', array_map(fn($s) => '<option value="' . $s . '"' . ($s === $selected ? ' selected' : '') . '>' . AgapornisLoci::SEX_MARKS[$s] . ' ' . t($s) . '</option>', AgapornisLoci::SEXES))
        . ($unknown ? '<option value="unknown">? ' . t('unknown') . '</option>' : '');
}

/** 羽色の選択肢（系列ごと）。羽色を選ぶ欄は、どれもこれを使う */
function colourOptions(bool $ja, string $selected = ''): string {
    $html = '';
    foreach (AgapornisLoci::groupedByCategory() as $category => $colours) {
        $html .= '<optgroup label="' . htmlspecialchars(AgapornisLoci::categoryLabel($category, $ja)) . '">';
        foreach ($colours as $key => $def) $html .= '<option value="' . $key . '"' . ($selected === $key ? ' selected' : '') . '>' . htmlspecialchars(AgapornisLoci::displayName($def, $ja)) . '</option>';
        $html .= '</optgroup>';
    }
    return $html;
}

/** 計算結果の上に出す知らせの箱（id・見出し・色・文の一覧）。文が無ければ出さない */
function calcNotice(string $id, string $title, string $kind, array $lines): string {
    if (!$lines) return '';
    return '<div class="warning-box ' . $kind . '" id="' . $id . '" style="margin-top:1rem;padding:.75rem;border-radius:4px;">'
        . '<div class="notice-title">' . htmlspecialchars($title) . '</div>'
        . '<ul style="margin:0;padding-left:1.5rem;font-size:.9rem;"><li>' . implode('</li><li>', array_map('htmlspecialchars', $lines)) . '</li></ul></div>';
}

/** 計算を断った理由。配合・育成計画・推定のどの画面も、これで出す（理由が無ければ空） */
function calcErrors(?array $result, string $lang, string $who = ''): string {
    return calcNotice('calc-errors', '⛔ ' . t('calc_err_title'), 'notice-error', array_map(fn($e) => calcMessage($e, $lang, $who), $result['errors'] ?? []));
}

/** 羽色の欄と、選んだ羽色の眼の色の欄。$darkness があれば、濃さの欄も添える（配合・推定・家系図の入力が使う）。
 *  濃さで選べる値は、正本の濃さの言葉（ダークの遺伝子型ごと）と、羽色から決める「自動」 */
function colourFields(string $prefix, bool $ja, string $colour, ?string $darkness): string {
    $group = fn(string $label, string $field): string => '<div class="form-group"><label class="form-label">' . htmlspecialchars($label) . '</label>' . $field . '</div>';
    $name = $prefix . '_baseColor';
    $html = $group(t('base_color_observed'), '<select name="' . $name . '" class="form-select">' . ($darkness === null ? '<option value="">' . t('unknown') . '</option>' : unlisted(isset(AgapornisLoci::colours()[$colour]))) . colourOptions($ja, $colour) . '</select>')
        . $group(t('eye_color'), '<output class="form-input" data-eye-of="' . $name . '"></output>');
    if ($darkness === null) return $html;
    $options = '';
    foreach (['unknown' => 'dark_auto'] + array_map(fn($word) => 'dark_' . $word, array_combine($words = array_values(AgapornisLoci::genotypeData()['darknessByDark']), $words)) as $value => $label)
        $options .= '<option value="' . $value . '"' . ($darkness === $value ? ' selected' : '') . '>' . t($label) . '</option>';
    return $html . $group(locusName(AgapornisLoci::DARKNESS_LOCUS), '<select name="' . $prefix . '_darkness" class="form-select" data-darkness-of="' . $name . '">' . $options . '</select>');
}

/**
 * v7.3.20: 近親交配制限セクションのHTML生成
 * 全ての結果セクションで共通使用
 */
function renderInbreedingLimitSection(): string {
    $rules = AgapornisLoci::HEALTH_RULES; $row = fn(string $level, string $title, string $text): string => '<li class="urgency-' . $level . '"><strong>' . htmlspecialchars($title) . '</strong><span class="rec-detail">' . htmlspecialchars($text) . '</span></li>';
    $rows = '';
    foreach ($rules['lineages'] as $key => $rule) $rows .= $row($rule['over'], lineageName($key) . ': ' . $rule['limit'] . ' ' . t('generation'), lineageRuleText($key));
    $double = 'double_factor_' . $rules['doubleFactor']['locus'];
    $rows .= $row($rules['doubleFactor']['at'], t($double . '_message'), t($double . '_detail') . ' — ' . t($double . '_action'));
    return '
    <div class="card inbreeding-limit-section" style="margin-top: 1.5rem;">
        <h3 class="card-title">' . t('inbreeding_limit') . '</h3>
        <div class="health-recommendations">
            <ul>
                ' . $rows . '
                <li><strong>' . t('general_limit_rule') . '</strong></li>
            </ul>
        </div>
    </div>';
}

/** 続けがけを数える系統の名前と、その上限の文（近親の制限の欄と、育成経路の注意が使う） */
function lineageName(string $key): string { global $lang; return AgapornisLoci::nameIn(AgapornisLoci::lineageNames()[$key], $lang); }
function lineageRuleText(string $key): string { return strtr(t('lineage_rule'), ['{lineage}' => lineageName($key), '{limit}' => (string)AgapornisLoci::HEALTH_RULES['lineages'][$key]['limit']]); }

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
/** 見た目からの推定の入力。計算と入力の欄が同じ値を使う。濃さは、書いていなければ「自動」（羽色から決める） */
function estimateInput(): array
{
    return ['sex' => entered('estimate', 'sex', AgapornisLoci::SEXES[0]), 'baseColor' => entered('estimate', 'est_baseColor', AgapornisLoci::wildColour()), 'darkness' => entered('', 'est_darkness', 'unknown')];
}

$action = asked()['action'] ?? '';
$activeTab = ['calculate' => 'feasibility', 'calculate_csv' => 'feasibility', 'pathfind' => 'pathfinder', 'estimate' => 'estimator'][$action] ?? 'birddb';

// どの計算の失敗も、同じ形（errors の符号）で画面に渡す
try {
    if ($action === 'calculate') {
        // offspring_records: 結果の組ごとに「個体として登録」の下書きを作る
        $result = (new GeneticsCalculator())->calculateOffspring(['offspring_records' => 1] + GeneticsCalculator::fromRequest(asked()));
    } elseif ($action === 'calculate_csv') {
        // v7.3.15: 全件CSV出力（フィルタリングなし）。注記（見た目に出ない変異・見分けのつかない色）は、画面と同じ計算の行から採る
        $noted = [];
        foreach ((new GeneticsCalculator())->calculateOffspring(['offspring_records' => 1] + GeneticsCalculator::fromRequest(asked()))['phenotype'] ?? [] as $o) $noted[$o['sex'] . '|' . $o['colorKey'] . '|' . $o['name']['ja']] = $o;
        $result = (new GeneticsCalculator())->calculateOffspring(['phenotype_only' => 1] + GeneticsCalculator::fromRequest(asked()));
    } elseif ($action === 'pathfind') {
        $result = (new PathFinder())->findPath(entered('pathfind', 'target', ''));
    } elseif ($action === 'estimate') {
        $result = (new GenotypeEstimator())->estimate(...array_values(estimateInput()));
    }
} catch (Throwable $e) {
    error_log($action . ': ' . $e->getMessage() . "\n" . $e->getTraceAsString());
    http_response_code(500);
    $result = ['errors' => [['code' => 'failed']]];
}
if ($action === 'calculate_csv' && !empty($result['errors'])) {   // 計算できなかった理由を、CSV のファイルとして保存させない
    if (http_response_code() !== 500) http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    exit(implode("\n", array_map(fn($e) => calcMessage($e, $lang), $result['errors'])));
}
if ($action === 'calculate_csv') {
    // CSVヘッダー出力
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="breeding_results_full.csv"');

    $output = fopen('php://output', 'w');
    $csvRow = fn(array $cells) => fputcsv($output, $cells, ',', '"', '');   // 逃がし文字は使わない（引用符は二重にするだけ。省くと PHP 8.4 が注意を出す）
    // BOM for Excel
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

    // ヘッダー行
    $csvRow(['Sex', 'Phenotype (JA)', 'Phenotype (EN)', 'Share of all chicks, both sexes (%)', 'Share within that sex (%)', 'Eye Color', 'Color Key', 'Notes']);

    // データ行
    $offspring = $result['phenotype'] ?? [];
    // 0.01% 未満は有効数字で書く（小数4桁では、ありうる羽色が 0.0000 になる）
    $percent = fn(float $p) => $p > 0 && $p < 0.01 ? sprintf('%.4g', $p) : number_format($p, 4);
    foreach ($offspring as $o) {
        $prob = ($o['probability'] ?? 0) * 100; $at = $o['sex'] . '|' . $o['colorKey'] . '|' . $o['name']['ja'];
        $csvRow([
            $o['sex'] === 'male' ? 'Male' : 'Female',
            $o['name']['ja'],
            $o['name']['en'],
            // 分母は画面と同じ2つ: 子全体と、同じ性別の子（オスとメスは半々なので2倍）
            $percent($prob),
            $percent(2 * $prob),
            $o['eyeColor'] ?? '',
            $o['colorKey'] ?? '',
            implode(' / ', array_column(offspringNotes($noted[$at] ?? $o, $lang), 1)) . (isset($noted[$at]) ? '' : ' ' . t('csv_note_left_out'))   // 画面と同じ、見た目に出ない変異と、見分けのつかない色
        ]);
    }
    // 羽色が多すぎて省いたときは、省いた割合を最後の行に書く（黙って省かない）
    if (!empty($result['omitted'])) {
        $csvRow(['', '（省略した羽色の合計）', '(sum of the colours left out)', number_format($result['omitted']['phenotypeProbability'] * 100, 4), '', '', '', '']);
    }
    // 画面と同じ前提と読み替えも書く（相が不明のとき、割合は並べ方の平均になる、など）
    foreach (array_merge($result['notices'] ?? [], $result['assumptions'] ?? []) as $note) $csvRow(['', calcMessage($note, $lang), '', '', '', '', '', '']);
    fclose($output);
    exit;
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
    <title>🦜 <?= APP_NAME ?> v<?= APP_VERSION ?></title>
    <?php /* 書体は飾り: 届かなくても画面を止めない（以前は、書体のサーバーが応えないと真っ白のまま待った） */ ?><link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;700&family=Noto+Sans+JP:wght@300;400;500;700&family=JetBrains+Mono:wght@400&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
    <link rel="icon" href="data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><text y=%22.9em%22 font-size=%2290%22>🦜</text></svg>">
    <meta name="description" content="<?= htmlspecialchars(t('subtitle')) ?>">
    <script>
    /** プログラムの読み込みに失敗した: 押しても何も起きない画面にせず、読み直しを勧める */
    function scriptMissing() { document.getElementById('scriptMissing').hidden = false; }
    </script>
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
    <script>
    // v6.8修正: T辞書を先に定義（customConfirm等で使用）
    const LANG = '<?= $lang ?>';
    const T = <?= json_encode(getLangDict()) ?>;
    // v7.0: guardian.js等からwindow.Tでアクセス可能にする
    window.T = T;

    // SSOT: genetics.php から注入（どの表を渡すかは PageData::constants だけが決める）
    <?php foreach (PageData::constants($lang === 'ja') as $name => $value) echo 'const ', $name, ' = ', json_encode($value), ";\n"; ?>
    const APP_NAME = <?= json_encode(APP_NAME) ?>;
    const APP_VERSION = <?= json_encode(APP_VERSION) ?>;
    const APP_BUILD = <?= json_encode(appBuild()) ?>;
    const CALC_SECONDS = <?= CALC_SECONDS ?>;
    // 記号の見方（家系推定の結果に出す）
    const NOTATION_HTML = <?= json_encode(renderNotation($lang), JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?>;
    // 個体の表（CSV）の見出しと性別の言葉。全言語のものを読めるように、辞書から作る
    const CSV_WORDS = <?php
        // fields: 書き出す欄の順 → 見出しの言葉（辞書のキー）。columns・sexes: 読める言葉 → 欄・性別。同じ言葉は、先に書いたもの（いまの言語）を優先
        $csvWords = ['fields' => ['name' => 'name', 'code' => 'code', 'sex' => 'sex', 'birthDate' => 'birth_date', 'lineage' => 'lineage', 'colour' => 'reg_color', 'notes' => 'notes'],
            'columns' => ['id' => 'id', 'name' => 'name', 'code' => 'code', 'sex' => 'sex', 'birthDate' => 'birthDate', 'lineage' => 'lineage', 'baseColor' => 'colour', 'phenotype' => 'colour', 'eyeColor' => 'eyeColor', 'darkness' => 'darkness', 'notes' => 'notes'],
            'sexes' => array_combine(AgapornisLoci::SEXES, AgapornisLoci::SEXES) + array_flip(AgapornisLoci::SEX_MARKS) + ['m' => 'male', 'f' => 'female', 'unknown' => 'unknown']];
        foreach ([$lang => $translations[$lang]] + $translations as $dict) {
            foreach ($csvWords['fields'] as $field => $key) $csvWords['columns'] += [$dict[$key] => $field];
            foreach ([...AgapornisLoci::SEXES, 'unknown'] as $key) $csvWords['sexes'] += [$dict[$key] => $key];
        }
        $csvWords['sexes'] += ['雄' => 'male', '雌' => 'female'];   // 手で書いた表
        echo json_encode($csvWords);
    ?>;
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
    <a href="?<?= htmlspecialchars(http_build_query(['lang' => $code] + asked(), '', '&')) ?>" class="<?= $lang === $code ? 'active' : '' ?>"><?= strtoupper($code) ?></a>
    <?php endforeach; ?>
</div>
                        <span class="version-tag"><a href="https://github.com/kanarazu-project/Peach-faced-Lovebird-Breeding-support-tools-Geno-Forge" target="_blank" style="display:inline-block;padding:.3rem 0;min-height:24px;color:var(--blue13);font-size:.75rem;text-decoration:none;">Github</a><br><a href="readme.php?lang=<?= $lang ?>" target="_blank" style="display:inline-block;padding:.3rem 0;min-height:24px;color:var(--blue3);font-size:.7rem;text-decoration:none;">README</a></span>
            <h1 class="logo">🦜 <?= strtoupper(APP_NAME) ?></h1>
<p class="app-subtitle"><?= t('subtitle') ?></p>
<span class="version-badge">v<?= APP_VERSION ?> | ALBS / AOC</span>
        </header>
        <!-- アプリ全体のモード切替（アカウント相当） -->
        <noscript><div class="warning-box" role="alert">⚠️ <?= htmlspecialchars(t('no_javascript')) ?></div></noscript>
        <div id="scriptMissing" class="warning-box" role="alert" hidden>⚠️ <?= htmlspecialchars(t('script_missing')) ?> <button type="button" class="btn btn-small btn-outline" onclick="location.reload()">↻</button></div>
        <div id="storageBlocked" class="warning-box" role="alert" hidden></div>
        <div id="globalModeSwitch" class="global-mode-switch">
            <span class="mode-label"><?= t('mode') ?>:</span>
            <button id="modeBtnDemo" class="mode-btn" data-mode="demo" onclick="BirdDB.setMode(this.dataset.mode)">🎮 <?= t('demo_mode') ?></button>
            <button id="modeBtnUser" class="mode-btn active" data-mode="user" onclick="BirdDB.setMode(this.dataset.mode)">👤 <?= t('user_mode') ?></button>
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
                </div>
            </section>

            <!-- Tab 0: 個体DB (v5.15.1完全復元) -->
            <section id="birddb" class="tab-content<?= $activeTab === 'birddb' ? ' active' : '' ?>">
                <div class="card">
                    <div class="card-header">
                        <div class="card-icon">🗂️</div>
                        <div>
                            <h2 class="card-title"><?= t('tab0') ?></h2>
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
                            <?= sexOptions() ?>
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
                                        <?= sexOptions(null, true) ?>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label class="form-label"><?= t('bird_status') ?></label>
                                    <select id="birdStatus">
                                        <option value=""><?= t('status_active') ?></option>
                                        <?php foreach (AgapornisLoci::AWAY_STATUSES as $status): ?>
                                        <option value="<?= $status ?>"><?= t('status_' . $status) ?></option>
                                        <?php endforeach; ?>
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
                                    <input type="number" id="birdInbreedingGen" min="0" max="<?= AgapornisLoci::MAX_INBREEDING_GEN ?>" value="0" aria-describedby="inbreedingGenHint">
                                    <p id="inbreedingGenHint" style="font-size:.8rem;color:var(--text-muted);margin:.25rem 0 0;"><?= htmlspecialchars(t('inbreeding_gen_hint')) ?></p>
                                </div>
                            </div>
                            
                            <h4 class="section-title">👁️ <?= t('observed_info') ?></h4>
                            <!-- 眼の色・ダーク因子は、羽色と下の遺伝子型から決まる -->
                            <div class="form-group">
                                <label class="form-label" for="birdColor"><?= t('reg_color') ?> *</label>
                                <p id="birdColorHint" style="font-size:.8rem;color:var(--text-muted);margin:0 0 .35rem;">* <?= htmlspecialchars(t('reg_color_needed')) ?></p>
                                <select id="birdColor" aria-describedby="birdColorHint" onchange="refreshPhaseFields()"><option value=""><?= t('reg_color_from_genotype') ?></option><?= colourOptions($lang === 'ja') ?></select>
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
                                <div style="margin-top:0.5rem;padding:0.5rem;background:var(--black-20);border-radius:6px;">
                                    <p style="font-size:0.8rem;color:var(--gray6);margin-bottom:0.5rem;">
                                        <?= t('ext_pedigree_hint') ?>
                                    </p>

                                    <datalist id="ancestorMales"></datalist><datalist id="ancestorFemales"></datalist>
                                    <?php $ancestorField = function (string $position): string {   // 欄の名前は、祖先の知らせと同じもの（PageData::ancestorNames）
                                        $sire = AgapornisLoci::sexOfPlace($position) === 'male';
                                        return '<div class="form-group" style="margin-bottom:0.3rem;"><label class="form-label" style="font-size:0.75rem;">' . htmlspecialchars(implode(' ', array_map('t', PageData::ancestorNames()[$position]))) . '</label>'
                                            . '<input type="text" id="pedigree_' . $position . '" list="' . ($sire ? 'ancestorMales' : 'ancestorFemales') . '" placeholder="' . htmlspecialchars(t('code')) . '" style="padding:0.4rem;font-size:0.8rem;"></div>';
                                    };
                                    $generations = [];   // 父母より上の世代ごとの位置
                                    foreach (array_keys(PageData::ancestorNames()) as $position) if (substr_count($position, '_')) $generations[substr_count($position, '_')][] = $position;
                                    foreach ($generations as $n => $positions): ?>
                                    <h5 style="font-size:0.85rem;color:var(--gray8);margin:0.8rem 0 0.4rem;"><?= t(PageData::GENERATION_NAMES[$n + 1]) ?></h5>
                                    <div class="pedigree-grid"><?= implode('', array_map($ancestorField, $positions)) ?></div>
                                    <?php endforeach; ?>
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
                            <?php foreach (PageData::CERTIFICATE_GENERATIONS as $i => $n): ?><label><input type="radio" name="pedigreeGen" value="<?= $n ?>"<?= $i ? '' : ' checked' ?>> <?= $n . ($lang === 'ja' ? '' : ' ') . t('generation') ?></label>
                            <?php endforeach; ?>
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
                        <?= colourOptions($lang === 'ja') ?>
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
                <?php $pathTarget = entered('pathfind', 'target', ''); ?>
                <form method="GET" action="#pathfinder-result" class="card" autocomplete="off"><input type="hidden" name="action" value="pathfind"><input type="hidden" name="lang" value="<?= $lang ?>">
                    <h3 style="margin-bottom:.75rem;">🧭 <?= t('target_trait') ?></h3>
                    <select name="target" required aria-label="<?= t('target_trait') ?>" style="width:100%;padding:.5rem;margin-bottom:1rem;">
                        <option value=""><?= t('select_placeholder') ?></option>
                        <?= colourOptions($lang === 'ja', $pathTarget) ?>
                    </select>

                    <button type="submit" class="btn btn-primary"><?= t('btn_pathfind') ?></button>
                </form>
                <div id="pathfinder-result">
                <?php if ($action === 'pathfind' && empty($result['errors'])): ?>
                <?php
                // 目標色名を取得
                $targetKey = $result['targetKey'] ?? '';
                $targetColorDef = AgapornisLoci::colours()[$targetKey] ?? null;
                $targetName = $targetColorDef ? AgapornisLoci::displayName($targetColorDef, $lang === 'ja') : $targetKey;

                // ヘルパー関数: 色キーから翻訳済み名称を取得
                $getColorName = function($colorKey) use ($lang) {
                    return AgapornisLoci::displayName(AgapornisLoci::colours()[$colorKey], $lang === 'ja');
                };
                // 文に差し込む値: 色のキーは色の名前、遺伝子（座位とアレル・遺伝子型）は遺伝子の名前にする
                $geneText = fn(array $gene) => AgapornisLoci::geneText($gene, $lang);
                $pfText = function(string $key, array $params = []) use ($getColorName, $geneText) {
                    foreach (['gene', 'gene1', 'gene2'] as $k) if (isset($params[$k])) $params[$k] = $geneText($params[$k]);
                    if (isset($params['genes'])) $params['genes'] = implode(' + ', array_map($geneText, $params['genes']));
                    if (isset($params['target'])) $params['target'] = $getColorName($params['target']);
                    return t_pf($key, $params);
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
                    <div class="warning-box" style="margin-bottom:.5rem;">⚠️ <?= htmlspecialchars(isset($warnParams['lineage']) ? lineageRuleText($warnParams['lineage']) : (strpos($warnKey, 'double_factor_') === 0 ? t($warnKey . '_message') . ' — ' . t($warnKey . '_detail') . ' — ' . t($warnKey . '_action') : t_pf($warnKey, $warnParams))) ?></div>
                    <?php endforeach; ?>
                    <?php endif; ?>

                    <?php if ($mixed = AgapornisLoci::eumelaninCombination(AgapornisLoci::colours()[$targetKey]['genotype'])): ?>
                    <div class="warning-box" id="pf-mixed" style="margin-bottom:.5rem;">⚠️ <?= htmlspecialchars(strtr(t('calc_mixed'), ['{loci}' => implode(' + ', array_map('locusName', $mixed))])) ?></div>
                    <?php endif; ?>
                    <?php // v7.2: 交配シナリオ表示 ?>
                    <?php if(!empty($result['scenario'])): ?>
                    <?php $scenario = $result['scenario']; ?>

                    <div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:.25rem 1rem;background:var(--blue14);color:var(--text-bright);padding:.75rem 1rem;border-radius:8px 8px 0 0;margin-top:1rem;">
                        <strong>📋 <?= t_pf('pf_breeding_scenario') ?></strong>
                        <span><?= t_pf('pf_estimated_gen') ?>: <?= (int)$result['minGenerations'] ?></span>
                    </div>

                    <div style="border:2px solid var(--blue15);border-top:none;border-radius:0 0 8px 8px;padding:1rem;background:var(--bg-elevated);color:var(--gray5);">

                        <?php // 計画の検算（実際の交配計算で再現した結果） ?>
                        <?php $ev = $result['evaluation'] ?? null; ?>
                        <?php if ($ev && !empty($ev['best'])): ?>
                        <?php
                            $pct = fn($x) => GeneticsCalculator::displayPercent($x * 100);
                            $best = $ev['best'];
                            $carrierShares = array_merge(array_slice($best['carrierShare'], 0, -1), [$best['final']['parentShare']]);   // 最後は、最後の組に使う親の割合
                            $carrierList = implode(' → ', array_map(fn($st) => implode(' / ', array_map(fn($s) => AgapornisLoci::SEX_MARKS[$s] . ' ' . $pct($st[$s]) . '%', AgapornisLoci::SEXES)), $carrierShares));
                        ?>
                        <div id="pf-evaluation" style="margin-bottom:1rem;padding:.75rem;background:var(--cyan2-8);border:1px solid var(--cyan2-40);border-radius:6px;font-size:.9em;">
                            <strong style="color:var(--accent-turquoise);">🔎 <?= htmlspecialchars(t('pf_eval_title')) ?></strong>
                            <div style="margin-top:.4rem;color:var(--text-bright);"><?= htmlspecialchars(strtr(t('pf_eval_final'), ['{p}' => $pct($best['final']['total']), '{m}' => $pct($best['final']['male']), '{f}' => $pct($best['final']['female'])])) ?></div>
                            <div style="margin-top:.25rem;color:var(--white-75);"><?= htmlspecialchars(strtr(t('pf_eval_carrier'), ['{list}' => $carrierList])) ?></div>
                            <?php if (!empty($ev['improved'])): ?>
                            <div style="margin-top:.25rem;color:var(--white-75);"><?= htmlspecialchars(strtr(t('pf_eval_fixed'), ['{order}' => implode(' → ', array_map('locusName', $ev['legacy']['order'])), '{p}' => $pct($ev['legacy']['final']['total'])])) ?></div>
                            <?php endif; ?>
                            <div style="margin-top:.25rem;color:var(--white-75);"><?= htmlspecialchars(strtr(t('pf_eval_improved'), ['{n}' => (string)$ev['searched']])) ?></div>
                            <div style="margin-top:.4rem;font-size:.85em;color:var(--white-60);"><?= htmlspecialchars(t('pf_eval_scope')) ?></div>
                        </div>
                        <?php endif; ?>

                        <?php // 必要遺伝子リスト ?>
                        <?php if(!empty($scenario['requiredGenes'])): ?>
                        <div style="margin-bottom:1rem;padding:.5rem;background:var(--bg-surface);border-radius:4px;color:var(--white-60);">
                            <strong style="color:var(--text-bright);">🧬 <?= t_pf('pf_required_genes') ?>:</strong>
                            <?= htmlspecialchars(implode(', ', array_map($geneText, $scenario['requiredGenes']))) ?>
                        </div>
                        <?php endif; ?>

                        <?php // 入手しやすさの断り（「容易」は断らない。資料の無い色を「容易」とは言わない） ?>
                        <?php foreach (array_filter($scenario['availability'] ?? []) as $level => $founders): ?>
                        <div id="pf-avail-<?= $level ?>" style="margin-bottom:1rem;padding:.5rem .75rem;background:var(--blue16);border-radius:4px;border-left:4px solid var(--white-20);color:var(--white-60);">
                            <strong style="color:var(--text-bright);"><?= t_pf('pf_avail_warning_' . $level) ?></strong>
                            <span style="font-size:.85em;color:var(--white-60);margin-left:.5rem;"><?= htmlspecialchars(implode(', ', array_map(fn($bird) => $getColorName($bird['colorKey']) . ' (' . $geneText($bird['gene']) . ')', $founders))) ?></span>
                            <div style="font-size:.85em;color:var(--white-60);"><?= t_pf('pf_avail_note_' . $level) ?></div>
                        </div>
                        <?php endforeach; ?>

                        <?php // フェーズごとの表示 ?>
                        <?php foreach($scenario['phases'] ?? [] as $phase): ?>
                        <div style="margin:1rem 0;padding:1rem;background:var(--bg-surface);border-radius:8px;border-left:4px solid var(--white-30);color:var(--gray5);">

                            <?php // フェーズタイトル ?>
                            <div style="font-weight:bold;font-size:1.1em;margin-bottom:.75rem;color:var(--text-bright);">
                                <?php
                                // 「フェーズ 1」は、見出しの文に入っていなければ付ける（以前は「フェーズ 1: フェーズ 1: …」と重なっていた）
                                $phaseLabel = t_pf('pf_phase_label', ['n' => $phase['phase']]);
                                $phaseTitle = $pfText($phase['title_key'] ?? '', $phase['title_params'] ?? []);
                                ?>
                                <?= htmlspecialchars(str_starts_with($phaseTitle, $phaseLabel) ? $phaseTitle : "$phaseLabel: $phaseTitle") ?>
                            </div>

                            <?php // フェーズ説明 ?>
                            <?php if(!empty($phase['description_key'])): ?>
                            <p style="color:var(--white-60);margin-bottom:.75rem;font-size:.9em;">
                                <?= htmlspecialchars($pfText($phase['description_key'], $phase['description_params'] ?? [])) ?>
                            </p>
                            <?php endif; ?>

                            <?php // ペアリング ?>
                            <?php foreach($phase['pairings'] ?? [] as $pairing): ?>
                            <div style="background:var(--bg-base);padding:.75rem;border-radius:4px;margin:.5rem 0;color:var(--gray5);">

                                <?php // 目的 ?>
                                <?php if(!empty($pairing['purpose_key'])): ?>
                                <div style="font-size:.85em;color:var(--white-60);margin-bottom:.5rem;">
                                    📌 <?= htmlspecialchars($pfText($pairing['purpose_key'], $pairing['purpose_params'] ?? [])) ?>
                                </div>
                                <?php endif; ?>

                                <?php foreach (['male' => 'var(--text-bright)', 'female' => 'var(--white-60)'] as $sex => $markColour):
                                $birdName = isset($pairing[$sex . '_text_key']) ? t($pairing[$sex . '_text_key']) : $getColorName($pairing[$sex . '_key'] ?? AgapornisLoci::wildColour());
                                $birdNote = !empty($pairing[$sex . '_note_key']) ? $pfText($pairing[$sex . '_note_key'], $pairing[$sex . '_note_params'] ?? []) : '';
                                $birdAvail = $pairing[$sex . '_availability'] ?? null;
                                ?>
                                <div style="margin:.25rem 0;">
                                    <span style="color:<?= $markColour ?>;"><?= AgapornisLoci::SEX_MARKS[$sex] ?></span>
                                    <strong style="color:var(--text-bright);"><?= htmlspecialchars($birdName) ?></strong>
                                    <?php if (in_array($birdAvail, AgapornisLoci::AVAILABILITY_TOLD, true)): ?>
                                    <span class="pf-avail-<?= $birdAvail ?>" style="background:var(--white-20);color:var(--text-bright);font-size:.7em;padding:1px 4px;border-radius:3px;margin-left:4px;"><?= t_pf('pf_avail_badge_' . $birdAvail) ?></span>
                                    <?php endif; ?>
                                    <?php if($birdNote): ?>
                                    <span style="color:var(--white-60);font-size:.9em;"> — <?= htmlspecialchars($birdNote) ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php endforeach; ?>

                                <?php // 結果 ?>
                                <?php if(!empty($pairing['result_key'])): ?>
                                <div style="margin-top:.5rem;padding-top:.5rem;border-top:1px dashed var(--gray);color:var(--white-60);">
                                    → <?= htmlspecialchars($pfText($pairing['result_key'], $pairing['result_params'] ?? [])) ?>
                                </div>
                                <?php endif; ?>
                                <?php // 見た目だけでは決まらない親の注意（ダーク1因子とバイオレット1因子の紛れ。genetics.php PathFinder::addLookalikeCautions） ?>
                                <?php foreach(($pairing['cautions'] ?? []) as $caution): ?>
                                <div style="margin-top:.35rem;color:var(--orange3);font-size:.85em;">
                                    <?= empty($caution['info']) ? '⚠️' : 'ℹ️' ?> <?= htmlspecialchars(t_pf($caution['key'], array_map($getColorName, array_intersect_key($caution['params'], ['bird' => 1, 'color_a' => 1, 'color_b' => 1])) + $caution['params'])) ?>
                                </div>
                                <?php endforeach; ?>

                            </div>
                            <?php endforeach; ?>

                            <?php // フェーズ最終ノート ?>
                            <?php if(!empty($phase['final_note_key'])): ?>
                            <div style="margin-top:.75rem;padding:.5rem;background:var(--white-10);color:var(--text-bright);border-radius:4px;font-size:.9em;">
                                💡 <?= htmlspecialchars($pfText($phase['final_note_key'], $phase['final_note_params'] ?? [])) ?>
                            </div>
                            <?php endif; ?>

                        </div>
                        <?php endforeach; ?>

                        <?php // サマリー ?>
                        <?php if(!empty($scenario['summary_key'])): ?>
                        <div style="margin-top:1rem;padding:1rem;background:var(--white-10);color:var(--text-bright);border-radius:8px;">
                            <strong>✅ <?= t_pf('pf_summary') ?>:</strong><br>
                            <?= htmlspecialchars($pfText($scenario['summary_key'], $scenario['summary_params'] ?? [])) ?>
                        </div>
                        <?php endif; ?>

                        <?php // v7.3.17: 近親交配回避のアドバイス ?>
                        <?php // v7.3.19: 2世代以上の計画で表示（兄弟婚防止の重要性） ?>
                        <?php if(!empty($scenario['lineage_advice_key'])): ?>
                        <div style="margin-top:1rem;padding:1rem;background:var(--blue-15);border-radius:8px;border:1px solid var(--blue-40);color:var(--blue17);">
                            <?= htmlspecialchars(t_pf($scenario['lineage_advice_key'])) ?>
                        </div>
                        <?php endif; ?>

                    </div>
                    <?php endif; ?>

                </div>
                <?php elseif ($action === 'pathfind'): ?>
                <?= calcErrors($result, $lang, t('target_trait')) ?>
                <?php endif; ?>
                </div>

                <?= renderInbreedingLimitSection() ?>
            </section>

            <section id="feasibility" class="tab-content<?= $activeTab === 'feasibility' ? ' active' : '' ?>">
                <?php
                // フォーム値を保持
                $formParents = []; $modes = GeneticsCalculator::PARENT_MODES; $fatherPhase = PageData::fatherPhase();
                foreach (['f', 'm'] as $p) $formParents[$p] = ['mode' => entered('calculate', $p . '_mode', $modes['look']),
                    'baseColor' => entered('calculate', $p . '_baseColor', AgapornisLoci::wildColour()), 'darkness' => entered('', $p . '_darkness', 'unknown'), 'id' => entered('', $p . '_db_id', '')];
                ?>
                <form method="GET" action="#feasibility-result" class="card" id="feasibilityForm" autocomplete="off" onsubmit="return prepareFeasibility(this);"><input type="hidden" name="action" value="calculate"><input type="hidden" name="lang" value="<?= $lang ?>">

                    
                    <?php foreach (['f' => 'father', 'm' => 'mother'] as $p => $parent): $sex = AgapornisLoci::sexOfPlace($p); ['mode' => $mode, 'baseColor' => $colour, 'darkness' => $darkness] = $formParents[$p]; ?>
                    <!-- 親の欄 -->
                    <div class="parent-block" role="group" aria-labelledby="<?= $parent ?>Heading">
                        <h3 id="<?= $parent ?>Heading"><?= AgapornisLoci::SEX_MARKS[$sex] ?> <?= t($parent) ?></h3>
                        <div class="input-mode-toggle">
                            <?php foreach ([[$modes['look'], t('from_phenotype')], [$modes['typed'], t('direct_genotype')], [$modes['record'], '📁 ' . t('from_db')]] as [$value, $label]): ?>
                            <label><input type="radio" name="<?= $p ?>_mode" value="<?= $value ?>"<?= $mode === $value ? ' checked' : '' ?> onchange="toggleInputMode('<?= $p ?>')"> <?= $label ?></label>
                            <?php endforeach; ?>
                        </div>
                        <!-- DB選択 -->
                        <div id="<?= $p . '_' . $modes['record'] ?>_inputs" class="input-panel"<?= $mode !== $modes['record'] ? ' style="display:none;"' : '' ?>>
                            <div class="form-group">
                                <label><?= t("registered_{$sex}s") ?></label>
                                <select id="<?= $p ?>_db_select" name="<?= $p ?>_db_id">
                                    <option value=""><?= t('select_placeholder') ?></option>
                                </select>
                            </div>
                            <!-- 選んだ個体の記録。送る直前に app.js の prepareFeasibility が入れる -->
                            <input type="hidden" name="<?= $p ?>_db_baseColor">
                            <input type="hidden" name="<?= $p ?>_db_genotype">
                        </div>
                        <!-- Phenotype inputs (共通) -->
                        <div id="<?= $p . '_' . $modes['look'] ?>_inputs" class="input-panel"<?= $mode !== $modes['look'] ? ' style="display:none;"' : '' ?>>
                            <?= colourFields($p, $lang === 'ja', $colour, $darkness) ?>
                        </div>
                        <!-- Genotype inputs (v6.7.3: aq対応) -->
                        <div id="<?= $p . '_' . $modes['typed'] ?>_inputs" class="input-panel"<?= $mode !== $modes['typed'] ? ' style="display:none;"' : '' ?>>
                            <?= genotypeFields($sex, $p . '_') ?>
                        </div>
                    </div>
                    <?php endforeach; ?>

                    <!-- v7.0: 連鎖遺伝（常時有効） -->
                    <div class="linkage-mode-section" style="margin-top: 1rem; padding: 1rem; background: var(--bg-secondary); border-radius: 8px;">
                        <div style="display: flex; align-items: center; gap: 0.5rem;">
                            <strong>🧬 <?= t('linkage_title') ?></strong>
                        </div>
                        <p style="font-size: 0.85rem; color: var(--text-secondary); margin: 0.5rem 0 0 0;">
                            <?= t('linkage_rates') ?>: <?= htmlspecialchars(implode(', ', array_map(
                                fn($pair, $rate) => implode('–', array_map('locusName', explode('-', $pair))) . ' ' . GeneticsCalculator::ratePercent($rate) . '%',
                                array_keys(AgapornisLoci::RECOMBINATION_RATES), AgapornisLoci::RECOMBINATION_RATES))) ?>
                        </p>

                        <!-- オス用 相(Phase)選択 - 複数伴性変異かつ相が不明な場合のみ表示 -->
                        <div id="fatherPhaseUI" style="display: none; margin-top: 1rem; padding: 0.5rem; background: var(--bg-tertiary); border-radius: 4px;">
                            <div style="font-weight: bold;"><?= AgapornisLoci::SEX_MARKS['male'] ?> <?= t('phase_z') ?></div>
                            <div style="display: flex; gap: 1rem; margin-top: 0.5rem; flex-wrap: wrap;">
                                <?php foreach (['unknown' => t('unknown')] + array_combine($fatherPhase['choices'], array_map(fn($c) => ucfirst($c) . ' ' . t("phase_{$c}_note"), $fatherPhase['choices'])) as $phaseValue => $phaseText): ?>
                                <label><input type="radio" name="<?= $fatherPhase['field'] ?>" value="<?= $phaseValue ?>"> <?= htmlspecialchars($phaseText) ?></label>
                                <?php endforeach; ?>
                            </div>
                            <p style="font-size: 0.8rem; color: var(--text-muted); margin-top: 0.3rem;">※ <?= t('phase_lacewing_note') ?></p>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary" style="margin-top:1rem;"><?= t('btn_calculate') ?></button>

                </form>
                
                
                <div id="feasibility-result">
                <?php if ($action === 'calculate' && $result): ?>
                <?php
                // v7: phenotype（表現型別集約）を優先、なければ results（遺伝子型別）
                $offspring = $result['phenotype'] ?? [];
                $calcErrors = $result['errors'] ?? [];
                $calcNotes = array_merge($result['notices'] ?? [], $result['assumptions'] ?? []);
                ?>
                <?= calcErrors($result, $lang) ?>
                <?php if (empty($calcErrors) && ($result['omitted']['phenotypeProbability'] ?? 0) > 0): $om = $result['omitted']; ?>
                <div class="warning-box" id="calc-omitted" style="margin-top:1rem;padding:.75rem;background:var(--red3-15);border-left:4px solid var(--red5);border-radius:4px;font-size:.9rem;">
                    ⚠️ <?= htmlspecialchars(strtr(t('calc_omitted'), ['{n}' => number_format($om['combinations'], 0, '.', AgapornisLoci::thousands($lang)), '{shown}' => GeneticsCalculator::displayPercent((1 - $om['phenotypeProbability']) * 100), '{omitted}' => GeneticsCalculator::displayPercent($om['phenotypeProbability'] * 100)])) ?>
                </div>
                <?php endif; ?>
                <?= $calcErrors ? '' : calcNotice('calc-assumptions', '⚠️ ' . t('calc_asm_title'), 'notice-assumed', array_map(fn($w) => calcMessage($w, $lang), $calcNotes)) ?>
                <?php if (empty($calcErrors)):
                    // どの親の組の結果か（スマホでは入力の欄が画面の外にある）
                    $parentText = function (string $side, string $mode) use ($lang, $modes): string {
                        $label = fn($c) => AgapornisLoci::displayName(AgapornisLoci::colours()[$c] ?? [], $lang === 'ja');
                        // 色の定義に無い組み合わせの個体: 記録の遺伝子型から名前を作る
                        if ($mode === $modes['record'] && entered('calculate', $side . '_db_baseColor', '') === '') {
                            $record = json_decode(entered('calculate', $side . '_db_genotype', ''), true) ?: [];
                            $name = (new BirdRecord(['sex' => AgapornisLoci::sexOfPlace($side), 'genotype' => $record]))->view()['name'];   // 一覧・血統書と同じ名前（決められなければ無し）
                            return $name ? AgapornisLoci::nameIn($name, $lang) : t('unknown');
                        }
                        if ($mode !== $modes['typed']) return $label(entered('calculate', $side . ($mode === $modes['record'] ? '_db' : '') . '_baseColor', ''));
                        $sex = AgapornisLoci::sexOfPlace($side); $parts = [];
                        foreach (array_keys(AgapornisLoci::LOCI) as $l) {
                            $v = genotypeInput($side . '_' . $l, $l, $sex);
                            if ($v !== AgapornisLoci::wildGenotype($l, $sex)) $parts[] = htmlspecialchars(locusName($l)) . ' ' . $v;
                        }
                        return $parts ? implode(', ', $parts) : $label(AgapornisLoci::wildColour());
                    };
                ?>
                <div class="output-panel" style="margin-top:1rem;"><p id="resultParents" class="result-parents"><?= AgapornisLoci::SEX_MARKS['male'] ?> <b></b><span><?= htmlspecialchars($parentText('f', $formParents['f']['mode'])) ?></span> × <?= AgapornisLoci::SEX_MARKS['female'] ?> <b></b><span><?= htmlspecialchars($parentText('m', $formParents['m']['mode'])) ?></span></p><p id="calc-share-note" style="font-size:.8rem;color:var(--text-muted);margin:.25rem 0 .75rem;"><?= htmlspecialchars(t('calc_share_note')) ?></p><?= renderNotation($lang) ?><div class="offspring-grid">
                    <?php foreach($offspring as $o): ?>
                    <?php
                    $probValue = $o['probability'] * 100;
                    $phenoDisplay = AgapornisLoci::nameIn($o['name'], $lang);
                    ?>
                    <div style="padding:.5rem;background:var(--bg-tertiary);border-radius:4px;text-align:center;"><div style="font-size:1.2rem;"><?= htmlspecialchars(GeneticsCalculator::displayPercent((float)$probValue)) ?>%</div><div><?= AgapornisLoci::SEX_MARKS[$o['sex']] ?> <?= htmlspecialchars($phenoDisplay) ?></div><div class="calc-within" style="font-size:.75rem;color:var(--text-muted);"><?= htmlspecialchars(strtr(t($o['sex'] === 'male' ? 'calc_of_male' : 'calc_of_female'), ['{p}' => GeneticsCalculator::displayPercent(2 * (float)$probValue)])) ?></div><?php
                        // 見た目に出ない変異を持つ子（同じ「グリーン」でも、次の世代が変わる）
                        foreach (offspringNotes($o, $lang) as [$noteClass, $note]): ?><div class="<?= $noteClass ?>" style="font-size:.75rem;color:var(--orange3);"><?= htmlspecialchars($note) ?></div><?php endforeach;
                        // 子を個体として登録する（下書きは genetics.php の offspringRecordTemplate。羽色の定義が無い組で不明の座位があると登録できない）
                        $rec = $o['record'] ?? null;
                        $colourKey = $rec['colour'] ?? $o['colorKey'] ?? '';
                        if (!isset(AgapornisLoci::colours()[$colourKey])) $colourKey = '';
                        // 羽色の一覧に無い組み合わせは、「不明」の座位が見た目に出ていないかを、登録画面が聞く
                        if ($rec !== null && ($colourKey !== '' || empty($rec['unknown']) || !empty((new BirdForm(['sex' => $o['sex'], 'known' => $rec['genotype'], 'unknown' => $rec['unknown']]))->record()['combination']))):
                            $offspringData = ['sex' => $o['sex'], 'colour' => $colourKey, 'record' => $rec];   // 親は、画面が結果の条件（URL）から引く
                        ?><button type="button" class="btn btn-tiny register-offspring" style="margin-top:.35rem;" data-offspring="<?= htmlspecialchars(json_encode($offspringData), ENT_QUOTES) ?>" onclick="registerOffspring(this)">＋ <?= htmlspecialchars(t('register_offspring')) ?></button><?php elseif ($rec !== null): ?><div class="register-offspring-no" style="margin-top:.35rem;font-size:.75rem;color:var(--text-muted);"><?= htmlspecialchars(strtr(t('register_offspring_no'), ['{loci}' => implode(', ', array_map('locusName', $rec['unknown']))])) ?></div><?php endif; ?></div><?php endforeach; ?>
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
                ['sex' => $estSex, 'baseColor' => $estBaseColor, 'darkness' => $estDarkness] = estimateInput();
                ?>
                <form method="GET" action="#estimator-result" class="card" autocomplete="off"><input type="hidden" name="action" value="estimate"><input type="hidden" name="lang" value="<?= $lang ?>">
                    <h3>🔬 <?= t('estimate_title') ?></h3>
                    <p class="card-subtitle" style="margin:.5rem 0 1rem;"><?= t('estimate_desc') ?></p>
                    
                    <div class="form-group">
                        <label class="form-label"><?= t('sex') ?></label>
                        <select name="sex" class="form-select">
                            <?= sexOptions($estSex) ?>
                        </select>
                    </div>
                    
                    <?= colourFields('est', $lang === 'ja', $estBaseColor, $estDarkness) ?>

                    <button type="submit" class="btn btn-primary btn-large"><?= t('btn_estimate') ?></button>
                </form>
                <div id="estimator-result">
                <?php if ($action === 'estimate'): ?>
                    <?php if ($result && !empty($result['loci'])): ?>
                    <div class="output-panel" style="margin-top:1rem;">
                        <div class="output-header"><span class="output-title">🧬 <?= t('estimation_result') ?></span></div>
                        <?php foreach (AgapornisLoci::phenotypeConflicts(['baseColor' => $estBaseColor, 'darkness' => $estDarkness]) as $c): ?>
                        <div class="warning-box est-conflict" style="margin:.5rem 0;padding:.75rem;background:var(--yellow-15);border-left:4px solid var(--yellow2);border-radius:4px;font-size:.85rem;">⚠️ <?= htmlspecialchars(calcMessage($c, $lang)) ?></div>
                        <?php endforeach; ?>
                        <?php if (!empty($result['eumelaninCombination'])): ?>
                        <div class="warning-box" id="est-eumelanin" style="margin:.5rem 0;padding:.75rem;background:var(--yellow-15);border-left:4px solid var(--yellow2);border-radius:4px;font-size:.85rem;">⚠️ <?= htmlspecialchars(strtr(t('est_eumelanin_combination'), ['{loci}' => implode(' + ', array_map('locusName', $result['eumelaninCombination']))])) ?></div>
                        <?php endif; ?>
                        <?php foreach($result['loci'] as $l): ?>
<?php
    // 見た目からの結論ごとの見せ方。結論（standing）は GenotypeEstimator が決める
    [$bgColor, $borderLeft, $nameColour, $confidenceLabel] = [
        'sure' => ['var(--cyan2-15)', '3px solid var(--accent-turquoise)', 'var(--accent-turquoise)', '✓ ' . t('confirmed')],
        'look' => ['var(--cyan2-15)', '3px solid var(--accent-turquoise)', 'var(--accent-turquoise)', t('cert_look')],
        'narrowed' => ['var(--cyan-6)', '3px dashed var(--accent-turquoise)', 'var(--blue3)', t('cert_narrowed')],
        'unknown' => ['var(--bg-glass-light)', '3px solid var(--gray7)', 'var(--blue3)', t('unknown')],
    ][$l['standing']];
    $unknown = $l['standing'] === 'unknown';
    $displayGenotype = $unknown ? '?' : htmlspecialchars($l['alternatives'] ? implode(' / ', $l['alternatives']) : $l['genotype']);
?>
<div style="padding:0.5rem;margin:0.25rem 0;background:<?= $bgColor ?>;border-radius:4px;border-left:<?= $borderLeft ?>;">
    <strong style="color:<?= $nameColour ?>;"><?= htmlspecialchars(locusName($l['locusKey'])) ?>:</strong>
    <span style="color:<?= $unknown ? 'var(--blue3)' : 'var(--gray5)' ?>;"><?= $displayGenotype ?></span>
    <span style="font-size:0.75rem;color:var(--blue3);margin-left:0.5rem;"><?= $confidenceLabel ?></span>
    <?php if ($l['caveat'] === 'ino_cinnamon'): ?><div class="est-caveat" style="font-size:0.75rem;color:var(--orange3);"><?= htmlspecialchars(t('est_ino_cinnamon')) ?></div><?php endif; ?>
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
                            <?php foreach ($carry as $locus => $alleles): ?><li><?= htmlspecialchars(locusName($locus) . ': ' . implode(', ', $alleles)) ?></li><?php endforeach; ?>
                            </ul>
                        </details>
                        <?php endif; ?>

                        <!-- 一族推論への誘導 -->
                        <div style="margin-top:1rem;padding:1rem;background:var(--blue-10);border-radius:8px;border-left:3px solid var(--blue18);">
                            <strong style="color:var(--blue18);">💡 <?= t('est_more_title') ?></strong>
                            <p style="font-size:.85rem;color:var(--blue19);margin-top:0.5rem;">
                                <?= htmlspecialchars(t('est_more_desc')) ?>
                            </p>
                        </div>

                    </div>
                    <?php else: ?>
                    <div class="output-panel" style="margin-top:1rem;">
                        <?= calcErrors($result, $lang, t('base_color_observed')) ?: '<div class="warning-box">' . htmlspecialchars(t('no_result')) . '</div>' ?>
                    </div>
                    <?php endif; ?>
                <?php endif; ?>
                </div>
            </section>
            <!-- 家系図の入力（開くのは family.js の openInputModal） -->
            <div id="birdInputModal" class="modal">
                <div class="modal-content">
                    <div class="modal-header"><h3>🐦 <?= t('bird_input') ?></h3><button type="button" class="modal-close" aria-label="<?= t('close') ?>" onclick="FamilyMap.requestCloseInput()">×</button></div>
                    <form onsubmit="FamilyMap.saveBirdInput(event)">
                        <div class="form-grid">
                            <div class="form-group" id="sexFieldContainer"><label><?= t('sex') ?></label><select name="bird_sex" class="form-select" onchange="FamilyMap.updateModalGenotypeOptions()"><?= sexOptions(null, true) ?></select><div id="sexDisplayOnly" style="display:none;padding:.5rem;background:var(--bg-secondary);border-radius:4px;font-size:1.1rem;"></div></div>
                            <div class="form-group"><label><?= t('name') ?></label><input type="text" name="bird_name" class="form-input"></div>
                        </div>
                        <h4 class="section-title">👁️ <?= t('observed_info') ?></h4>
                        <div class="form-grid"><?= colourFields('bird', $lang === 'ja', '', null) ?></div>
                        <h4 class="section-title">🧬 <?= t('genotype_info') ?></h4>
                        <div class="form-grid genotype-grid" id="familyGenotypeFields"></div>
                        <div class="btn-group"><button type="submit" class="btn btn-primary">✓ <?= t('save') ?></button><button type="button" class="btn btn-outline" onclick="FamilyMap.requestCloseInput()"><?= t('cancel') ?></button></div>
                    </form>
                </div>
            </div>
            <!-- 登録と家系図の遺伝子型の欄のひな形（性別ごと。genodata.js の genotypeFields が写す） -->
            <?php foreach ([...AgapornisLoci::SEXES, 'unknown'] as $sex): ?><template id="genotypeFields-<?= $sex ?>"><?= genotypeFields($sex) ?></template><?php endforeach; ?>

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


    <!-- v7.3.11: showTab()はapp.jsに統合 -->
<script src="family.js?v=<?= filemtime(__DIR__ . '/family.js') ?>" onerror="scriptMissing()"></script>
<script src="app.js?v=<?= filemtime(__DIR__ . '/app.js') ?>" onerror="scriptMissing()"></script>
</body>
</html>

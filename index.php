<?php
require_once 'page_data.php';
serverSetup();
header('Content-Type: text/html; charset=utf-8');   // サーバーの標準の文字コードが UTF-8 以外でも、文字が化けず、JS も読める
// ブラウザに守らせる決まり: 部品は自分のサイトと書体だけから読む・画面の通信とフォームの送り先は自分のサイトだけ・ほかのサイトの枠に入れさせない。
// 文字の無害化（escapeHtml・htmlspecialchars）に漏れがあったときの被害を狭める。防ぎきるものではない: このページは script を直に書くので
// 'unsafe-inline' が要り、紛れ込んだ script は動く。ほかのサイトのページへ移る形で記録を持ち出すことも、この決まりでは止まらない
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; img-src 'self' data:; connect-src 'self'; form-action 'self'; base-uri 'none'; object-src 'none'; frame-ancestors 'self'");
header('X-Content-Type-Options: nosniff');

/**
 * @license CC BY-NC-SA 4.0
 * Commercial use requires consultation.
 * NPO/Educational use welcome.
 * 
 * 「制度は責任を放棄した。制度外がそれを果たす。」
 * 制度外文明・かならづプロジェクト
 *
 * Agapornis Geno-Forge
 * 連鎖遺伝（Linkage Genetics）対応版
 * FamilyEstimator V3 搭載
 * 色名: 英語の名前に、ALBS の出陳区分がある色だけ ALBS 名を添える（AgapornisLoci::displayName）。区分の無い色は AOC
 */

// 計算の条件の持ち主は、ページの URL（asked。フォームも CSV も GET で送る）。Cookie は言語だけに使う。

/** 座位の、画面の言語での名前 */
function locusName(string $locus): string {
    return AgapornisLoci::nameIn(AgapornisLoci::LOCI[$locus]['name'], getLang());
}

/** 連鎖する座位の組の名前 */
function lociName(array $loci, string $join = 'linked'): string { return AgapornisLoci::lociText($loci, getLang(), $join); }

$lang = getLang();
// 時間かメモリの上限で計算が打ち切られたら、白い画面で終わらせず、理由と戻り道を出す（計算は、画面を書き始める前に行う）
register_shutdown_function(function () use ($lang) {
    if (($why = cutByLimit()) === '') return;
    while (ob_get_level() > 0) ob_end_clean();   // 書きかけの CSV
    header('Content-Type: text/html; charset=utf-8'); header("X-Refused: $why");   // 画面の fetch は、理由の符号だけを読む
    if (function_exists('header_remove')) header_remove('Content-Disposition');
    echo '<!DOCTYPE html><html lang="' . $lang . '"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><p>' . PageData::MARKS['caution'] . ' ' . htmlspecialchars(t($why)) . '</p><p><a href="index.php?lang=' . $lang . '">← ' . APP_ICON . ' ' . APP_NAME . '</a></p>';
});
// セキュリティ: langパラメータをホワイトリストで検証
if (isset($_GET['lang']) && $_GET['lang'] === $lang) {   // $lang は getLang() が辞書の言語だけに絞った値
    setcookie('lang', $lang, [
        'expires' => time() + 86400 * 365,
        'path' => rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/\\') . '/',   // 同じサーバーの別の写しや、ほかのアプリへ送らない
        'secure' => !in_array(strtolower((string)($_SERVER['HTTPS'] ?? '')), ['', 'off'], true),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
}

/**
 * 交配計算・家系推定の通知（エラー・読み替え・前提）を、今の言語の文にする
 * @param array $item ['code' => ..., 'parent' => 親の側, 'locus' => ..., 'value' => ..., ...]
 * @param string $who 親の話でないとき（育成計画・推定）の、入力の欄の呼び名。知らない欄を断る文では、その欄の誤りに読めるので、画面の名前にする
 */
function calcMessage(array $item, string $lang, string $who = ''): string {
    if (($item['code'] ?? '') === 'unknown_field') $who = t('tab_' . PageData::PAGE_OF['estimate']);
    $params = [
        '{parent}' => isset($item['parent']) ? t(AgapornisLoci::PARENT_SIDES[$item['parent']]) : $who,
        '{locus}' => isset($item['locus']) ? locusName($item['locus']) : '',
        '{value}' => (string)($item['value'] ?? ''),
        '{to}' => (string)($item['to'] ?? ''),
        '{loci}' => isset($item['group']) ? lociName($item['loci'] ?? []) : lociName($item['loci'] ?? [], 'list'),
        '{n}' => (string)($item['arrangements'] ?? ''),
        '{rates}' => implode(AgapornisLoci::JOINS['list'], array_map([AgapornisLoci::class, 'withSign'], $item['rates'] ?? [])),
    ];
    if (($item['code'] ?? '') === 'clashing') return strtr(t('note_clashing'), ['{birds}' => $params['{parent}']]);   // 登録・組の評価・計画・家系図と同じ文
    // 濃さ欄が羽色と合わない: 欄の選択肢と同じ言葉で出す
    if (($item['code'] ?? '') === 'dark_conflict') {
        $word = fn($v) => t('dark_' . $v);
        $params = ['{colour}' => AgapornisLoci::displayName(AgapornisLoci::colours()[$item['colour']], $lang), '{value}' => $word($item['value']), '{to}' => $word($item['to'])] + $params;
    }
    $text = t('calc_' . ($item['code'] ?? ''));
    // 父か母についての文は、必ずどちらかを言う（文の中に印が無ければ、頭に付ける）
    return (isset($item['parent']) && strpos($text, '{parent}') === false ? labelled(t(AgapornisLoci::PARENT_SIDES[$item['parent']]), strtr($text, $params)) : strtr($text, $params));
}

/**
 * 配合結果の1行の注記: 見た目に出ない変異（全員が持つ・一部が持つ）と、見た目で区別できないもう一方の色
 * @return array [[CSS のクラス, 文], ...]
 */
function offspringNotes(array $row, string $lang): array {
    $out = [];
    foreach (GeneticsCalculator::hiddenCarriers($row) as $who => $carried) if ($carried) {
        $list = implode(AgapornisLoci::JOINS['list'], array_map(fn($c) => AgapornisLoci::nameIn(AgapornisLoci::alleleName($c[0], $c[1]), $lang) . ($c[2] ? ' ' . implode('/', $c[2]) : ''), $carried));
        $out[] = ['calc-hidden', strtr(t('calc_hidden_' . $who), ['{list}' => $list])];
    }
    if (isset($row['mixed'])) $out[] = ['calc-mixed', strtr(t('calc_mixed'), ['{loci}' => lociName($row['mixed'], 'mixed')])];
    if (isset($row['twin'])) $out[] = ['calc-twin', strtr(t('calc_twin'), ['{colour}' => AgapornisLoci::nameIn($row['twin'], $lang)])];
    return $out;
}

/**
 * 欄の値。計算・見出し・入力の欄の、どれもこれを使う。$first は、まだその計算（$action）を頼まれていない欄の初めの値:
 * 計算を頼まれたのに書いていない欄は、空のまま正本へ渡し（正本が断る）、画面の欄も選んでいない姿にする。$action が空なら、頼まれていても $first（書かなくてもよい欄）
 */
function entered(string $action, string $field, string $first): string {
    return asked()[$field] ?? ((asked()['action'] ?? '') === $action ? '' : $first);
}

/** 選んである値が一覧に無いとき（書いていない・無い値）の、先頭の選択肢。これが無いと、ブラウザが一覧の1つめを選んだ姿で出す */
function unlisted(bool $listed): string { return $listed ? '' : '<option value="" selected>' . t('select_placeholder') . '</option>'; }

/** 直接入力の遺伝子型の欄の値（読み方は計算と同じ typedLocus）。読めない値なら空 */
function genotypeInput(string $field, string $locus, string $sex): string { return GeneticsCalculator::typedLocus([$locus => asked()[$field] ?? null], $locus, $sex) ?? ''; }

/**
 * 遺伝子型の欄。座位ごとの名前と、その性別で選べる値（選択肢と表記は AgapornisLoci::genotypeOptions() が正本）。
 * $prefix = 計算の入力の欄の名前の頭（URL の値を選んでおく）。空なら登録・家系図の欄のひな形: 「不明」から始まり、名前は写して使う画面が付ける。
 * 性別不明では、伴性の座位は選べない（オスとメスで書き方が違う）
 */
function genotypeFields(string $sex, string $prefix = ''): string {
    $html = '';
    foreach (AgapornisLoci::genotypeOptions() as $locus => $sets) {
        $selected = $prefix === '' ? '' : genotypeInput($prefix . $locus, $locus, $sex);
        $html .= '<div class="form-group"><label class="form-label">' . htmlspecialchars(locusName($locus)) . '</label><select ' . ($prefix === '' ? 'data-locus="' . $locus . '"' : 'name="' . $prefix . $locus . '"') . '>';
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
        . ($unknown ? '<option value="' . AgapornisLoci::UNSAID . '">' . PageData::NONE['unknown'] . ' ' . t('unknown') . '</option>' : '');
}

/** 羽色の選択肢（系列ごと）。羽色を選ぶ欄は、どれもこれを使う */
function colourOptions(string $selected = ''): string {
    $html = '';
    foreach (AgapornisLoci::groupedByCategory() as $category => $colours) {
        $html .= '<optgroup label="' . htmlspecialchars(AgapornisLoci::categoryLabel($category, getLang())) . '">';
        foreach ($colours as $key => $def) $html .= '<option value="' . $key . '"' . ($selected === $key ? ' selected' : '') . '>' . htmlspecialchars(AgapornisLoci::displayName($def, getLang())) . '</option>';
        $html .= '</optgroup>';
    }
    return $html;
}

/** 窓の見出しと × 。Esc と「戻る」は、この × を押す */
function modalHead(string $title, string $close, string $id = ''): string {
    return '<div class="modal-header"><h3' . ($id !== '' ? ' id="' . $id . '"' : '') . '>' . htmlspecialchars($title) . '</h3>'
        . '<button type="button" class="modal-close" onclick="' . $close . '" aria-label="' . htmlspecialchars(t('close')) . '">' . PageData::MARKS['remove'] . '</button></div>';
}

/** 目標の羽色の欄（繁殖計画・育成経路）。$attrs は、選ぶ欄の属性 */
function targetField(string $id, string $attrs = '', string $selected = ''): string {
    return '<div class="form-group"><label class="form-label" for="' . $id . '">' . PageData::MARKS['target'] . ' ' . htmlspecialchars(t('target_trait')) . '</label>'
        . '<select id="' . $id . '" ' . $attrs . '><option value="">' . htmlspecialchars(t('select_placeholder')) . '</option>' . colourOptions($selected) . '</select></div>';
}

/** 画面の中の知らせの箱（id・文か見出し・色・文の一覧）。一覧を渡すときは、文が無ければ出さない */
function calcNotice(string $id, string $mark, string $title, ?array $lines = null): string {
    if ($lines === []) return '';
    return noticeBox($mark, htmlspecialchars($title), $lines === null ? '' : '<ul><li>' . implode('</li><li>', array_map('htmlspecialchars', $lines)) . '</li></ul>', $id === '' ? '' : 'id="' . $id . '"');
}

/** 計算を断った理由。配合・育成計画・推定のどの画面も、これで出す（理由が無ければ空） */
function calcErrors(?array $result, string $lang, string $who = ''): string {
    // 途中で失敗した（入力のせいではない）ときは、画面が聞けなかったときと同じ箱（BOXES の failure）
    if (in_array('failed', array_column($result['errors'] ?? [], 'code'), true)) return failureBox('calc_failed', 'id="calc-errors"');
    return calcNotice('calc-errors', 'refused', t('calc_err_title'), array_map(fn($e) => calcMessage($e, $lang, $who), $result['errors'] ?? []));
}

/** 1つだけ選ぶ欄の組。読み上げに、何を選ぶ組かの名前（$label）を必ず添える。$items は 値 => 札の HTML */
function radios(string $label, string $name, array $items, ?string $on, string $attr = ''): string {
    return '<div class="choices" role="radiogroup" aria-label="' . htmlspecialchars($label) . '">' . implode('', array_map(fn($value, $text) => '<label><input type="radio" name="' . $name . '" value="' . $value . '"' . ((string)$value === $on ? ' checked' : '') . " $attr> $text</label>", array_keys($items), $items)) . '</div>';
}

/** 羽色の欄と、選んだ羽色の眼の色の欄。$darkness があれば、濃さの欄も添える（配合・推定・家系図の入力が使う）。
 *  濃さで選べる値は、正本の濃さの言葉（ダークの遺伝子型ごと）と、羽色から決める「自動」 */
function colourFields(string $prefix, string $colour, ?string $darkness): string {
    $group = fn(string $label, string $field): string => '<div class="form-group"><label class="form-label">' . htmlspecialchars($label) . '</label>' . $field . '</div>';
    $name = GeneticsCalculator::fieldOf($prefix, GeneticsCalculator::INPUT_LOOK['colour']);
    $html = $group(t('base_color_observed'), '<select name="' . $name . '">' . ($darkness === null ? '<option value="">' . t('unknown') . '</option>' : unlisted(isset(AgapornisLoci::colours()[$colour]))) . colourOptions($colour) . '</select>')
        . $group(t('eye_color'), '<output data-eye-of="' . $name . '"></output>');
    if ($darkness === null) return $html;
    $words = array_combine(AgapornisLoci::darknessChoices(), AgapornisLoci::darknessChoices());
    $told = AgapornisLoci::darknessOf(['darkness' => $darkness]); $chosen = $told === '' ? AgapornisLoci::UNSAID : $told;   // 書いていない濃さは「自動」、読めない言葉は「選択してください」
    $options = unlisted($chosen !== null);
    foreach ([AgapornisLoci::UNSAID => 'dark_auto'] + array_map(fn($word) => 'dark_' . $word, $words) as $value => $label)
        $options .= '<option value="' . $value . '"' . ($chosen === $value ? ' selected' : '') . '>' . t($label) . '</option>';
    return $html . $group(locusName(AgapornisLoci::DARKNESS_LOCUS), '<select name="' . GeneticsCalculator::fieldOf($prefix, GeneticsCalculator::INPUT_LOOK['darkness']) . '" data-darkness-of="' . $name . '">' . $options . '</select>');
}

$result = null;
/** 見た目からの推定の入力。計算と入力の欄が同じ値を使う。濃さは、書いていなければ「自動」（羽色から決める） */
function estimateInput(): array
{
    return ['sex' => entered('estimate', 'sex', AgapornisLoci::SEXES[0]), 'baseColor' => entered('estimate', GeneticsCalculator::fieldOf(GeneticsCalculator::ESTIMATE, GeneticsCalculator::INPUT_LOOK['colour']), AgapornisLoci::wildColour()), 'darkness' => entered('', GeneticsCalculator::fieldOf(GeneticsCalculator::ESTIMATE, GeneticsCalculator::INPUT_LOOK['darkness']), AgapornisLoci::UNSAID)];
}

$action = asked()['action'] ?? '';
if ($action === 'calculate_csv' && pageOutdated()) { header('Content-Type: text/plain; charset=utf-8'); exit('page_outdated'); }
$activeTab = PageData::PAGE_OF[$action] ?? 'birddb';

// どの計算の失敗も、同じ形（errors の符号）で画面に渡す
try {
    if ($action === 'calculate') {
        // offspring_records: 結果の組ごとに「個体として登録」の下書きを作る
        $result = (new GeneticsCalculator())->ofRequest(asked(), 'offspring_records');
    } elseif ($action === 'calculate_csv') {
        // 全件CSV出力（フィルタリングなし）。注記（見た目に出ない変異・見分けのつかない色）は、画面と同じ計算の行から採る
        $noted = [];
        foreach ((new GeneticsCalculator())->ofRequest(asked(), 'offspring_records')['phenotype'] ?? [] as $o) $noted[GeneticsCalculator::keyOfRow($o)] = $o;
        $result = (new GeneticsCalculator())->ofRequest(asked(), 'phenotype_only', 'one_by_one');
    } elseif ($action === 'pathfind') {
        $result = (new PathFinder())->findPath(entered('pathfind', 'target', ''));
    } elseif ($action === 'estimate') {
        $stray = GeneticsCalculator::strayFields(asked(), GeneticsCalculator::ESTIMATE, GeneticsCalculator::INPUT_LOOK);
        $result = $stray ? ['errors' => $stray] : (new GenotypeEstimator())->estimate(...array_values(estimateInput()));
    }
} catch (Throwable $e) {
    logFailure($action, $e);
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

    $output = fopen('php://temp', 'w+');   // 全部書けてから送る（途中で打ち切られたとき、欠けたファイルを渡さない）。大きくなれば、メモリでなくディスクに溜まる
    $csvRow = fn(array $cells) => fputcsv($output, $cells, ',', '"', '');   // 逃がし文字は使わない（引用符は二重にするだけ。省くと PHP 8.4 が注意を出す）
    // BOM for Excel
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

    // ヘッダー行
    $csvRow([t('sex'), ...array_map(fn($l) => t('reg_color') . " ($l)", AgapornisLoci::NAME_LANGUAGES), t('csv_share_all'), t('csv_share_sex'), t('eye_color'), t('csv_colour_key'), t('notes')]);

    // データ行
    $offspring = $result['phenotype'] ?? [];
    // 0.01% 未満は有効数字で書く（小数4桁では、ありうる羽色が 0.0000 になる）
    $percent = fn(float $p) => $p > 0 && $p < 0.01 ? sprintf('%.4g', $p) : number_format($p, 4);
    foreach ($offspring as $o) {
        $prob = $o['probability'] * 100; $at = GeneticsCalculator::keyOfRow($o);
        $csvRow([
            t($o['sex']),
            ...array_values($o['name']),
            // 分母は画面と同じ2つ: 子全体と、同じ性別の子
            $percent($prob),
            $percent(GeneticsCalculator::withinSex($prob)),
            $o['eyeColor'],
            $o['colorKey'],
            implode(AgapornisLoci::JOINS['any'], array_column(offspringNotes($noted[$at] ?? $o, $lang), 1)) . (isset($noted[$at]) ? '' : ' ' . t('csv_note_left_out'))   // 画面と同じ、見た目に出ない変異と、見分けのつかない色
        ]);
    }
    // 画面と同じ前提と読み替えも書く（相が不明のとき、割合は並べ方の平均になる、など）
    foreach (array_merge($result['notices'] ?? [], $result['assumptions'] ?? []) as $note) $csvRow(['', calcMessage($note, $lang), '', '', '', '', '', '']);
    // 羽色が多すぎて省いたときは、省いた割合を最後の行に書く（黙って省かない）
    if (!empty($result['omitted'])) {
        $csvRow(['', t('csv_left_out'), '', $percent($result['omitted']['phenotypeProbability'] * 100), '', '', '', '']);
    }
    rewind($output);
    fpassthru($output);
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
    <title><?= APP_ICON ?> <?= APP_NAME ?> v<?= APP_VERSION ?></title>
    <?php /* 書体は飾り: 届かなくても画面を止めない（以前は、書体のサーバーが応えないと真っ白のまま待った） */ ?><link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@400;700&family=Noto+Sans+JP:wght@400;500;700&family=JetBrains+Mono:wght@400&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
    <?= iconTag() ?>
    <meta name="description" content="<?= htmlspecialchars(t('subtitle')) ?>">
    <script>
    /** プログラムの読み込みに失敗した: 押しても何も起きない画面にせず、読み直しを勧める */
    function scriptMissing() { document.getElementById('scriptMissing').hidden = false; }
    /** 画面は、プログラムがそろう前から見える（遅い回線では何秒も）。その間に押したボタンは、最後の1つを覚えておき、そろってから押す */
    {
        let asked = null;
        const hold = e => {
            const at = e.target.closest?.('button, [onclick]');
            if (!at || at.closest('#scriptMissing')) return;
            e.preventDefault(); e.stopImmediatePropagation();
            asked = at; document.documentElement.classList.add('starting');
        };
        document.addEventListener('click', hold, true);
        document.addEventListener('DOMContentLoaded', () => setTimeout(() => {   // ほかの準備（DOMContentLoaded）が全部済んでから
            document.removeEventListener('click', hold, true); document.documentElement.classList.remove('starting');
            if (asked?.isConnected) asked.click();
        }));
    }
    </script>
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
    <script>
    <?= pageConstantsScript() ?>
</script>
</head>

<body>

    <div class="bg-grid"></div>
    <div class="bg-glow bg-glow-1"></div>
    <div class="bg-glow bg-glow-2"></div>
    <div id="app-container">
        <header>
<div class="lang-switch">
    <?= languageLinks($lang, asked()) ?>
</div>
                        <span class="version-tag"><a href="<?= REPO_URL ?>" target="_blank">Github</a><br><a href="readme.php?lang=<?= $lang ?>" target="_blank">README</a></span>
            <h1 class="logo"><?= APP_ICON ?> <?= strtoupper(APP_NAME) ?></h1>
<p><?= t('subtitle') ?></p>
<span class="version-badge">v<?= APP_VERSION ?> | ALBS / AOC</span>
        </header>
        <!-- アプリ全体のモード切替（アカウント相当） -->
        <noscript><?= noticeBox('caution', htmlspecialchars(t('no_javascript')), '', 'role="alert"') ?></noscript>
        <?= noticeBox('caution', htmlspecialchars(t('script_missing')), '<button type="button" class="btn btn-small btn-outline" onclick="location.reload()">🔄 ' . htmlspecialchars(t('btn_retry')) . '</button>', 'id="scriptMissing" role="alert" hidden') ?>
        <div id="storageBlocked" role="alert" hidden></div>
        <?php // 知らない計算の名前（書き誤り・途中で切れた URL）は、読み飛ばさずに言う ?>
        <?= $action === '' || isset(PageData::PAGE_OF[$action]) ? '' : calcErrors(['errors' => [['code' => 'unknown_action', 'value' => $action]]], $lang) ?>
        <div id="globalModeSwitch" class="global-mode-switch">
            <span class="mode-label"><?= labelled(t('mode')) ?></span>
            <button id="modeBtnDemo" class="mode-btn" data-mode="demo" onclick="BirdDB.setMode(this.dataset.mode)">🎮 <?= t('demo_mode') ?></button>
            <button id="modeBtnUser" class="mode-btn" data-mode="user" onclick="BirdDB.setMode(this.dataset.mode)">👤 <?= t('user_mode') ?></button>
        </div>
        
        <div class="card">
            <div class="guide-grid">
                <?php foreach (PageData::TABS as $tab => $icon): ?>
                <div class="guide-item" data-tab="<?= $tab ?>" role="button" tabindex="0" onclick="showTab(this.dataset.tab)"><strong><?= $icon ?> <?= tabName($tab) ?></strong><p><?= t('tab_' . $tab . '_func') ?></p></div>
                <?php endforeach; ?>
            </div>
        </div>
        <main>
            <section id="family" class="tab-content">
                <div class="card"><?= tabHead('family') ?><div id="familyMapContainer"></div></div>
            </section>

            <section id="birddb" class="tab-content<?= $activeTab === 'birddb' ? ' active' : '' ?>">
                <div class="card">
                    <?= tabHead('birddb', htmlspecialchars(t('bird_management_desc')), '<span id="dataWhere">💾 ' . htmlspecialchars(t('data_where')) . '</span>') ?>
                    <div class="header-actions">
                        <button type="button" class="btn btn-small btn-primary" onclick="openBirdForm()">➕ <?= t('add_bird') ?></button>
                        <button type="button" id="demoReset" class="btn btn-small btn-outline" onclick="resetDemo()" hidden>↺ <?= htmlspecialchars(t('demo_reset')) ?></button>
                    </div>
                    <div class="import-export-section">
                        <div class="import-export-group">
                            <span class="form-label">📤 <?= t('export') ?></span>
                            <div class="btn-row">
                                <button type="button" class="btn btn-small btn-outline" onclick="exportBirdDB()">📁 JSON</button>
                                <button type="button" class="btn btn-small btn-outline" onclick="exportBirdsCSV()">📊 CSV</button>
                            </div>
                        </div>
                        <div class="import-export-group">
                            <span class="form-label">📥 <?= t('import') ?></span>
                            <div class="btn-row">
                                <button type="button" class="btn btn-small btn-outline" onclick="document.getElementById('importFile').click()">📂 <?= t('load') ?></button>
                                <input type="file" id="importFile" accept=".json,.csv" hidden onchange="importBirdDB(this)">
                            </div>
                            <div class="template-download">
                                <span class="template-label"><?= labelled(t('template')) ?></span>
                                <button type="button" class="btn btn-tiny btn-ghost" onclick="downloadImportTemplate('json')">JSON</button>
                                <button type="button" class="btn btn-tiny btn-ghost" onclick="downloadImportTemplate('csv')">CSV</button>
                            </div>
                        </div>
                    </div>
                    <div class="db-stats" id="dbStats"></div>
                    <div class="search-bar">
                        <input type="text" id="birdSearch" oninput="filterBirds()">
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
                        <?= modalHead(t('add_bird'), 'requestCloseBirdForm()', 'birdModalTitle') ?>
                        <form id="birdForm" onsubmit="saveBird(event)">
                            <div class="form-grid">
                                <div class="form-group">
                                    <label class="form-label"><?= t('name') ?> *</label>
                                    <input type="text" id="birdName" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label"><?= t('code') ?></label>
                                    <input type="text" id="birdCode" placeholder="<?= t('auto_generate') ?>">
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
                                    <input type="text" id="birdLineage" list="lineageList">
                                    <datalist id="lineageList"></datalist>
                                </div>
                                <div class="form-group">
                                    <label class="form-label"><?= PageData::icon('health') ?> <?= t('inbreeding_gen') ?></label>
                                    <input type="number" id="birdInbreedingGen" min="0" max="<?= AgapornisLoci::MAX_INBREEDING_GEN ?>" value="0" aria-describedby="inbreedingGenHint">
                                    <p id="inbreedingGenHint" class="hint-small"><?= htmlspecialchars(t('inbreeding_gen_hint')) ?></p>
                                </div>
                            </div>
                            
                            <h4 class="section-title">👁️ <?= t('observed_info') ?></h4>
                            <!-- 眼の色・ダーク因子は、羽色と下の遺伝子型から決まる -->
                            <div class="form-group">
                                <label class="form-label" for="birdColor"><?= t('reg_color') ?> *</label>
                                <p id="birdColorHint" class="hint-small">* <?= htmlspecialchars(t('reg_color_needed')) ?></p>
                                <select id="birdColor" aria-describedby="birdColorHint" onchange="refreshPhaseFields()"><option value=""><?= t('reg_color_from_genotype') ?></option><?= colourOptions() ?></select>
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

                            <!-- ユーザーモード用拡張血統編集 -->
                            <details id="extendedPedigreeSection" class="fold">
                                <summary>
                                    📋 <?= t('ext_pedigree') ?>
                                </summary>
                                <div class="tile spaced">
                                    <p class="hint-small">
                                        <?= t('ext_pedigree_hint') ?>
                                    </p>

                                    <datalist id="ancestorMales"></datalist><datalist id="ancestorFemales"></datalist>
                                    <?php $ancestorField = function (string $position): string {   // 欄の名前は、祖先の知らせと同じもの（ancestorLabels）
                                        $sire = AgapornisLoci::sexOfPlace($position) === 'male';
                                        return '<div class="form-group ancestor-field"><label class="form-label">' . htmlspecialchars(ancestorLabels()[$position]['full']) . '</label>'
                                            . '<input type="text" id="pedigree_' . $position . '" list="' . ($sire ? 'ancestorMales' : 'ancestorFemales') . '" placeholder="' . htmlspecialchars(t('code')) . '" onchange="refreshPhaseFields()"></div>';
                                    };
                                    $generations = [];   // 父母より上の世代ごとの位置
                                    foreach (AgapornisLoci::ancestorPlaces() as $position) if (($depth = AgapornisLoci::placeDepth($position)) > 1) $generations[$depth][] = $position;
                                    foreach ($generations as $n => $positions): ?>
                                    <h5 class="ancestor-gen"><?= t(PageData::GENERATION_NAMES[$n]) ?></h5>
                                    <div class="pedigree-grid"><?= implode('', array_map($ancestorField, $positions)) ?></div>
                                    <?php endforeach; ?>
                                </div>
                            </details>
                            <h4 class="section-title"><?= t('genotype_info') ?></h4>
                            <div class="form-grid genotype-grid" id="genotypeFields"></div>
                            <!-- 相（連鎖する組でヘテロが2座位以上のときだけ、画面が欄を出す） -->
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
                        <?= modalHead(t('pedigree_preview'), 'closePedigreeModal()') ?>
                        <?php $spans = PageData::certificateGenerations(); ?>
                        <?= radios(t('pedigree_preview'), 'pedigreeGen', array_combine($spans, array_map(fn($n) => strtr(t('n_generations'), ['{n}' => $n]), $spans)), (string)$spans[0]) ?>
                        <div id="pedigreePreview"></div>
                        <div class="btn-group">
                            <button type="button" class="btn btn-primary" onclick="printPedigree()">🖨️ <?= t('print') ?></button>
                            <button type="button" class="btn btn-secondary" onclick="downloadPedigreeHTML()">📄 HTML</button>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Tab: 健康評価 -->
            <section id="health" class="tab-content">
                <div class="card">
                    <?= tabHead('health', htmlspecialchars(t('health_guardian_desc'))) ?>
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label"><?= t('sire') ?> (DB)</label>
                            <select data-birds id="healthSire"><option value=""><?= t('select_placeholder') ?></option></select>
                        </div>
                        <div class="form-group">
                            <label class="form-label"><?= t('dam') ?> (DB)</label>
                            <select data-birds id="healthDam"><option value=""><?= t('select_placeholder') ?></option></select>
                        </div>
                    </div>
                    <button type="button" class="btn btn-primary" onclick="checkPairingHealth()"><?= PageData::icon('health') ?> <?= t('health_check') ?></button>
                    
                    <div id="healthCheckResult" aria-live="polite" class="spaced"></div>
                </div>

                <?= renderInbreedingLimitSection() ?>
            </section>

            <!-- Tab: Target Planner -->
            <section id="planner" class="tab-content">
                <div class="card">
                    <?= tabHead('planner', htmlspecialchars(t('tab_planner_desc'))) ?>
                    <?= targetField('plannerTarget') ?>
                    <button type="button" class="btn btn-primary" onclick="runPlanner()"><?= PageData::icon('planner') ?> <?= t('btn_plan') ?></button>
                </div>
                <div id="plannerResult" aria-live="polite" class="output-panel" hidden></div>
                <div id="plannerEmpty" class="output-panel">
                    <div class="empty-state"><div class="empty-icon" aria-hidden="true">🗺️</div><p><?= t('bp_select_target') ?></p></div>
                </div>
            </section>

            <section id="pathfinder" class="tab-content<?= $activeTab === 'pathfinder' ? ' active' : '' ?>">
                <?php $pathTarget = entered('pathfind', 'target', ''); ?>
                <form method="GET" action="#pathfinder-result" class="card" autocomplete="off"><input type="hidden" name="action" value="pathfind"><input type="hidden" name="lang" value="<?= $lang ?>">
                    <?= tabHead('pathfinder') ?>
                    <?= targetField('pathTarget', 'name="target" required', $pathTarget) ?>

                    <button type="submit" class="btn btn-primary"><?= PageData::icon('pathfinder') ?> <?= t('btn_pathfind') ?></button>
                </form>
                <div id="pathfinder-result">
                <?php if ($action === 'pathfind' && empty($result['errors'])): ?>
                <?php
                // 目標色名を取得
                $targetKey = $result['targetKey'];
                $targetName = AgapornisLoci::displayName(AgapornisLoci::colours()[$targetKey], $lang);

                // 文に差し込む値。種類は送る側が付ける: 羽色（colour）・重さ（level）・遺伝子（座位とアレルか遺伝子型）・その並び。ほかは、そのまま文にする
                $said = function ($v) use (&$said, $lang) {
                    if (!is_array($v)) return $v;
                    if (isset($v['colour'])) return AgapornisLoci::displayName(AgapornisLoci::colours()[$v['colour']], $lang);
                    if (isset($v['level'])) return t('risk_' . $v['level']);
                    return isset($v['locus']) ? AgapornisLoci::geneText($v, $lang) : implode(AgapornisLoci::JOINS['mixed'], array_map($said, $v));
                };
                $pfText = fn(string $key, array $params = []) => t_pf($key, array_map($said, $params));
                $getColorName = fn($colorKey) => $said(['colour' => $colorKey]);
                ?>
                <div class="output-panel">
                    <?= resultHead('pathfinder', $targetName) ?>

                    <?php // 警告表示 ?>
                    <?php if(!empty($result['warnings'])): ?>
                    <?php foreach($result['warnings'] as $warn): ?>
                    <?php
                    $rule = healthRule($warn['params']);
                    ?>
                    <?= $rule ? riskBox(...$rule) : calcNotice('', 'caution', $pfText($warn['key'], $warn['params'])) ?>
                    <?php endforeach; ?>
                    <?php endif; ?>

                    <?php if ($mixed = $result['mixed']): ?>
                    <?= calcNotice('pf-mixed', 'caution', strtr(t('calc_mixed'), ['{loci}' => lociName($mixed, 'mixed')])) ?>
                    <?php endif; ?>
                    <?php // 交配シナリオ表示 ?>
                    <?php if(!empty($result['scenario'])): ?>
                    <?php $scenario = $result['scenario']; ?>

                    <div class="pf-head">
                        <strong>📋 <?= t_pf('pf_breeding_scenario') ?></strong>
                        <span><?= labelled(t_pf('pf_estimated_gen'), (string)(int)$result['minGenerations']) ?></span>
                    </div>

                    <div class="pf-body">

                        <?php // 計画の検算（実際の交配計算で再現した結果） ?>
                        <?php $ev = $result['evaluation'] ?? null; ?>
                        <?php if ($ev): ?>
                        <?php
                            $pct = fn($x) => GeneticsCalculator::displayPercent($x * 100);
                            $carrierShares = array_merge(array_slice($ev['carrierShare'], 0, -1), [$ev['final']['parentShare']]);   // 最後は、最後の組に使う親の割合
                            $carrierList = implode(' → ', array_map(fn($st) => implode(AgapornisLoci::JOINS['any'], array_map(fn($s) => AgapornisLoci::SEX_MARKS[$s] . ' ' . AgapornisLoci::withSign($pct($st[$s])), AgapornisLoci::SEXES)), $carrierShares));
                        ?>
                        <div id="pf-evaluation" class="pf-box pf-check">
                            <strong>🔎 <?= htmlspecialchars(t('pf_eval_title')) ?></strong>
                            <div class="pf-line"><?= htmlspecialchars(strtr(t('pf_eval_carrier'), ['{list}' => $carrierList])) ?></div>
                            <?php if ($ev['fixed']): ?>
                            <div class="pf-line"><?= htmlspecialchars(strtr(t('pf_eval_fixed'), ['{order}' => implode(' → ', array_map('locusName', $ev['fixed']['order'])), '{p}' => $pct($ev['fixed']['total'])])) ?></div>
                            <?php endif; ?>
                            <div class="pf-line"><?= htmlspecialchars(strtr(t('pf_eval_improved'), ['{n}' => (string)$ev['searched']])) ?></div>
                            <div class="fine pf-line"><?= htmlspecialchars(t('pf_eval_scope')) ?></div>
                        </div>
                        <?php endif; ?>

                        <?php // 必要遺伝子リスト ?>
                        <?php if(!empty($scenario['requiredGenes'])): ?>
                        <div class="pf-box">
                            <strong class="bright">🧬 <?= labelled(t_pf('pf_required_genes')) ?></strong>
                            <?= htmlspecialchars(implode(AgapornisLoci::JOINS['list'], array_map($said, $scenario['requiredGenes']))) ?>
                        </div>
                        <?php endif; ?>

                        <?php // 入手しやすさの断り（「容易」は断らない。資料の無い色を「容易」とは言わない） ?>
                        <?php foreach (array_filter($scenario['availability'] ?? []) as $level => $founders): ?>
                        <div id="pf-avail-<?= $level ?>" class="pf-box pf-avail">
                            <strong class="bright"><?= AgapornisLoci::AVAILABILITY_TOLD[$level] ? PageData::MARKS['caution'] : PageData::MARKS['info'] ?> <?= t_pf('pf_avail_badge_' . $level) ?></strong>
                            <span class="fine"><?= htmlspecialchars(implode(AgapornisLoci::JOINS['list'], array_map(fn($bird) => withNote($getColorName($bird['colorKey']), $said($bird['gene'])), $founders))) ?></span>
                            <div class="fine"><?= t_pf('pf_avail_note_' . $level) ?></div>
                        </div>
                        <?php endforeach; ?>

                        <?php // フェーズごとの表示 ?>
                        <?php foreach($scenario['phases'] ?? [] as $i => $phase): ?>
                        <div class="pf-phase">

                            <?php // フェーズタイトル ?>
                            <div class="pf-phase-title">
                                <?= htmlspecialchars(labelled(t_pf('pf_phase_label', ['n' => $i + 1]), $pfText($phase['title_key'] ?? '', $phase['title_params'] ?? []))) ?>
                            </div>

                            <?php // フェーズ説明 ?>
                            <?php if(!empty($phase['description_key'])): ?>
                            <p class="fine">
                                <?= htmlspecialchars($pfText($phase['description_key'], $phase['description_params'] ?? [])) ?>
                            </p>
                            <?php endif; ?>

                            <?php // ペアリング ?>
                            <?php foreach($phase['pairings'] ?? [] as $pairing): ?>
                            <div class="pf-pair">

                                <?php // 目的 ?>
                                <?php if(!empty($pairing['purpose_key'])): ?>
                                <div class="fine pf-line">
                                    📌 <?= htmlspecialchars($pfText($pairing['purpose_key'], $pairing['purpose_params'] ?? [])) ?>
                                </div>
                                <?php endif; ?>

                                <?php foreach (AgapornisLoci::SEXES as $sex):
                                $birdName = isset($pairing[$sex . '_text_key']) ? t($pairing[$sex . '_text_key']) : $getColorName($pairing[$sex . '_key']);
                                $birdNote = !empty($pairing[$sex . '_note_key']) ? $pfText($pairing[$sex . '_note_key'], $pairing[$sex . '_note_params'] ?? []) : '';
                                $birdAvail = $pairing[$sex . '_availability'] ?? null;
                                ?>
                                <div class="pf-line">
                                    <span class="sex-badge sex-<?= $sex ?>"><?= AgapornisLoci::SEX_MARKS[$sex] ?></span>
                                    <strong class="bright"><?= htmlspecialchars($birdName) ?></strong>
                                    <?php if (isset(AgapornisLoci::AVAILABILITY_TOLD[$birdAvail])): ?>
                                    <span class="pf-badge"><?= t_pf('pf_avail_badge_' . $birdAvail) ?></span>
                                    <?php endif; ?>
                                    <?php if($birdNote): ?>
                                    <span class="fine"> — <?= htmlspecialchars($birdNote) ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php endforeach; ?>

                                <?php // 結果 ?>
                                <?php if(!empty($pairing['result_key'])): ?>
                                <div class="pf-result">
                                    → <?= htmlspecialchars($pfText($pairing['result_key'], $pairing['result_params'] ?? [])) ?>
                                </div>
                                <?php endif; ?>
                                <?php // 見た目だけでは決まらない親の注意（ダーク1因子とバイオレット1因子の紛れ。genetics.php PathFinder::addLookalikeCautions） ?>
                                <?php foreach(($pairing['cautions'] ?? []) as $caution): ?>
                                <div class="caution">
                                    <?= empty($caution['info']) ? PageData::MARKS['caution'] : PageData::MARKS['info'] ?> <?= htmlspecialchars($pfText($caution['key'], $caution['params'])) ?>
                                </div>
                                <?php endforeach; ?>

                            </div>
                            <?php endforeach; ?>

                            <?php // フェーズ最終ノート ?>
                            <?php foreach ($phase['final_notes'] ?? [] as $note): ?>
                            <div class="advice">
                                💡 <?= htmlspecialchars($pfText($note['key'], $note['params'] ?? [])) ?>
                            </div>
                            <?php endforeach; ?>

                        </div>
                        <?php endforeach; ?>

                        <?php // 近親交配回避のアドバイス ?>
                        <?php // 2世代以上の計画で表示（兄弟婚防止の重要性） ?>
                        <?php if(!empty($scenario['lineage_advice_key'])): ?>
                        <div class="advice">
                            💡 <?= htmlspecialchars(t_pf($scenario['lineage_advice_key'])) ?>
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
                $formParents = []; $modes = GeneticsCalculator::PARENT_MODES; $recordFields = GeneticsCalculator::PARENT_RECORD; $fatherPhase = PageData::fatherPhase();
                foreach (AgapornisLoci::PARENT_SIDES as $p => $_) $formParents[$p] = ['mode' => entered('calculate', GeneticsCalculator::fieldOf($p, GeneticsCalculator::PARENT_MODE), $modes['look']),
                    'baseColor' => entered('calculate', GeneticsCalculator::lookField($p, $modes['look']), AgapornisLoci::wildColour()), 'darkness' => entered('', GeneticsCalculator::fieldOf($p, GeneticsCalculator::INPUT_LOOK['darkness']), AgapornisLoci::UNSAID), 'id' => entered('', GeneticsCalculator::fieldOf($p, $recordFields['id']), '')];
                ?>
                <form method="GET" action="#feasibility-result" class="card" id="feasibilityForm" autocomplete="off" onsubmit="return prepareFeasibility(this);"><input type="hidden" name="action" value="calculate"><input type="hidden" name="lang" value="<?= $lang ?>">
                    <?= tabHead('feasibility') ?>
                    <!-- 親を選んだ登録（自分の登録か、デモか）。送る直前に、画面が入れる -->
                    <input type="hidden" name="<?= GeneticsCalculator::PARENT_REGISTER ?>">
                    <!-- 登録から選んだ父母の、並べ方の組の重み。これも送る直前に入れる -->
                    <input type="hidden" name="<?= GeneticsCalculator::PAIR_PHASE ?>">
                    <?php foreach (AgapornisLoci::PARENT_SIDES as $p => $parent): $sex = AgapornisLoci::sexOfPlace($p); ['mode' => $mode, 'baseColor' => $colour, 'darkness' => $darkness] = $formParents[$p]; ?>
                    <!-- 親の欄 -->
                    <div class="parent-block" role="group" aria-labelledby="<?= $parent ?>Heading">
                        <h3 id="<?= $parent ?>Heading"><?= AgapornisLoci::SEX_MARKS[$sex] ?> <?= t($parent) ?></h3>
                        <?= radios(t($parent), GeneticsCalculator::fieldOf($p, GeneticsCalculator::PARENT_MODE), [$modes['look'] => t('tab_estimator_func'), $modes['typed'] => t('direct_genotype'), $modes['record'] => PageData::icon('birddb') . ' ' . t('from_db')], $mode, "onchange=\"toggleInputMode('$p')\"") ?>
                        <!-- DB選択 -->
                        <div id="<?= GeneticsCalculator::fieldOf($p, $modes['record']) ?>_inputs" class="input-panel" hidden>
                            <div class="form-group">
                                <label><?= t("registered_{$sex}s") ?></label>
                                <select data-birds id="<?= $p ?>_db_select" name="<?= GeneticsCalculator::fieldOf($p, $recordFields['id']) ?>">
                                    <option value=""><?= t('select_placeholder') ?></option>
                                </select>
                            </div>
                            <!-- 選んだ個体の記録。送る直前に、画面が入れる -->
                            <?php foreach (['look', 'genotype'] as $what): ?><input type="hidden" name="<?= GeneticsCalculator::fieldOf($p, $recordFields[$what]) ?>"><?php endforeach; ?>
                        </div>
                        <!-- Phenotype inputs (共通) -->
                        <div id="<?= GeneticsCalculator::fieldOf($p, $modes['look']) ?>_inputs" class="input-panel" hidden>
                            <?= colourFields($p, $colour, $darkness) ?>
                        </div>
                        <!-- Genotype inputs (aq対応) -->
                        <div id="<?= GeneticsCalculator::fieldOf($p, $modes['typed']) ?>_inputs" class="input-panel" hidden>
                            <?= genotypeFields($sex, GeneticsCalculator::fieldOf($p, '')) ?>
                        </div>
                    </div>
                    <?php endforeach; ?>

                    <!-- 連鎖遺伝（常時有効） -->
                    <div class="strip spaced">
                        <div class="row">
                            <strong>🧬 <?= t('linkage_title') ?></strong>
                        </div>
                        <p class="card-subtitle">
                            <?= htmlspecialchars(labelled(t('linkage_rates'), GeneticsCalculator::fillText('{RATES}', $lang, t('thousands')))) ?>
                        </p>

                        <!-- オス用 相(Phase)選択 - 複数伴性変異かつ相が不明な場合のみ表示 -->
                        <div id="fatherPhaseUI" hidden class="tile spaced">
                            <?php $title = AgapornisLoci::SEX_MARKS['male'] . ' ' . t('phase_z'); ?>
                            <div class="pair-title" aria-hidden="true"><?= $title ?></div>
                            <?= radios($title, $fatherPhase['field'], array_map('htmlspecialchars', [$fatherPhase['none'] => t('unknown')] + array_combine($fatherPhase['choices'], array_map(fn($c) => withNote(ucfirst($c), t("phase_{$c}_note")), $fatherPhase['choices']))), null) ?>
                            <p class="hint-small"><?= PageData::MARKS['info'] ?> <?= t('phase_cinnamon_ino_note') ?></p>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary"><?= PageData::icon('feasibility') ?> <?= t('btn_calculate') ?></button>

                </form>
                
                
                <div id="feasibility-result">
                <?php if ($action === 'calculate'): ?>
                <?php
                // v7: phenotype（表現型別の集約）を出す
                $offspring = $result['phenotype'] ?? [];
                $calcErrors = $result['errors'] ?? [];
                $calcNotes = array_merge($result['notices'] ?? [], $result['assumptions'] ?? []);
                ?>
                <?= calcErrors($result, $lang) ?>
                <?php if (empty($calcErrors) && ($result['omitted']['phenotypeProbability'] ?? 0) > 0): $om = $result['omitted']; ?>
                <?= calcNotice('calc-omitted', 'caution', strtr(t('calc_omitted'), ['{shown}' => GeneticsCalculator::displayPercent((1 - $om['phenotypeProbability']) * 100), '{omitted}' => GeneticsCalculator::displayPercent($om['phenotypeProbability'] * 100)]) . ($om['csvCut'] ? '' : ' ' . t('calc_omitted_csv'))) ?>
                <?php endif; ?>
                <?= $calcErrors ? '' : calcNotice('calc-assumptions', 'caution', t('calc_asm_title'), array_map(fn($w) => calcMessage($w, $lang), $calcNotes)) ?>
                <?php if (empty($calcErrors)):
                    // どの親の組の結果か（スマホでは入力の欄が画面の外にある）
                    $parentText = function (string $side, string $mode) use ($lang, $modes, $recordFields): string {
                        $label = fn($c) => AgapornisLoci::displayName(AgapornisLoci::colours()[$c] ?? [], $lang);
                        // 色の定義に無い組み合わせの個体: 記録の遺伝子型から名前を作る
                        if ($mode === $modes['record'] && entered('calculate', GeneticsCalculator::fieldOf($side, $recordFields['look']), '') === '') {
                            $record = json_decode(entered('calculate', GeneticsCalculator::fieldOf($side, $recordFields['genotype']), ''), true) ?: [];
                            $name = (new BirdRecord(['sex' => AgapornisLoci::sexOfPlace($side), 'genotype' => $record]))->view()['name'];   // 一覧・血統書と同じ名前（決められなければ無し）
                            return $name ? AgapornisLoci::nameIn($name, $lang) : t('unknown');
                        }
                        if ($mode !== $modes['typed']) return $label(entered('calculate', GeneticsCalculator::lookField($side, $mode), ''));
                        $sex = AgapornisLoci::sexOfPlace($side); $parts = [];
                        foreach (array_keys(AgapornisLoci::LOCI) as $l) {
                            $v = genotypeInput(GeneticsCalculator::fieldOf($side, $l), $l, $sex);
                            if ($v !== AgapornisLoci::wildGenotype($l, $sex)) $parts[] = htmlspecialchars(locusName($l)) . ' ' . $v;
                        }
                        return $parts ? implode(AgapornisLoci::JOINS['list'], $parts) : $label(AgapornisLoci::wildColour());
                    };
                ?>
                <div class="output-panel"><p id="resultParents" class="result-parents"><?= implode(AgapornisLoci::JOINS['pair'], array_map(fn($p) => AgapornisLoci::SEX_MARKS[AgapornisLoci::sexOfPlace($p)] . ' <b data-side="' . $p . '"></b><span>' . htmlspecialchars($parentText($p, $formParents[$p]['mode'])) . '</span>', array_keys(AgapornisLoci::PARENT_SIDES))) ?></p><p id="calc-share-note" class="hint-small"><?= htmlspecialchars(t('calc_share_note')) ?></p><?= renderNotation($lang) ?><div class="offspring-grid">
                    <?php foreach($offspring as $o): ?>
                    <?php
                    $probValue = $o['probability'] * 100;
                    $phenoDisplay = AgapornisLoci::nameIn($o['name'], $lang);
                    ?>
                    <div class="tile outcome"><div class="outcome-share"><?= htmlspecialchars(AgapornisLoci::withSign(GeneticsCalculator::displayPercent((float)$probValue))) ?></div><div><?= AgapornisLoci::SEX_MARKS[$o['sex']] ?> <?= htmlspecialchars($phenoDisplay) ?></div><div class="hint-small"><?= htmlspecialchars(strtr(t($o['sex'] === 'male' ? 'calc_of_male' : 'calc_of_female'), ['{p}' => GeneticsCalculator::displayPercent(GeneticsCalculator::withinSex((float)$probValue))])) ?></div><?php
                        // 見た目に出ない変異を持つ子（同じ「グリーン」でも、次の世代が変わる）
                        foreach (offspringNotes($o, $lang) as [$noteClass, $note]): ?><div class="<?= $noteClass ?> caution"><?= htmlspecialchars($note) ?></div><?php endforeach;
                        // 子を個体として登録する（下書きは genetics.php の offspringRecordTemplate。羽色の定義が無い組で不明の座位があると登録できない）
                        $rec = $o['record'];
                        $colourKey = $rec['colour'] ?? $o['colorKey'];
                        if (!isset(AgapornisLoci::colours()[$colourKey])) $colourKey = '';
                        // 羽色の一覧に無い組み合わせは、「不明」の座位が見た目に出ていないかを、登録画面が聞く
                        if ($rec !== null && ($colourKey !== '' || empty($rec['unknown']) || empty($rec['shown']) && !empty((new BirdForm(['sex' => $o['sex'], 'known' => $rec['genotype'], 'unknown' => $rec['unknown']]))->record()['combination']))):
                            $offspringData = ['sex' => $o['sex'], 'colour' => $colourKey, 'genotype' => $rec['genotype'], 'haplotypes' => $rec['haplotypes']];   // 親は、画面が結果の条件（URL）から引く
                        ?><button type="button" class="btn btn-tiny register-offspring" data-offspring="<?= htmlspecialchars(json_encode($offspringData), ENT_QUOTES) ?>" onclick="registerOffspring(this)">＋ <?= htmlspecialchars(t('register_offspring')) ?></button><?php elseif ($rec !== null): ?><div class="register-offspring-no"><?= htmlspecialchars(strtr(t('register_offspring_no'), ['{loci}' => implode(AgapornisLoci::JOINS['list'], array_map('locusName', $rec['unknown']))])) ?></div><?php endif; ?></div><?php endforeach; ?>
                </div>
                <div class="strip spaced row row-apart">
                    <span class="hint">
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
                    <?= tabHead('estimator', htmlspecialchars(t('estimate_desc'))) ?>
                    
                    <div class="form-group">
                        <label class="form-label"><?= t('sex') ?></label>
                        <select name="sex">
                            <?= sexOptions($estSex) ?>
                        </select>
                    </div>
                    
                    <?= colourFields(GeneticsCalculator::ESTIMATE, $estBaseColor, $estDarkness) ?>

                    <button type="submit" class="btn btn-primary"><?= PageData::icon('estimator') ?> <?= t('btn_estimate') ?></button>
                </form>
                <div id="estimator-result">
                <?php if ($action === 'estimate'): ?>
                    <?php if ($result && !empty($result['loci'])): ?>
                    <div class="output-panel">
                        <?= resultHead('estimator', t('estimation_result')) ?>
                        <?php // だれの答えか（紙に印刷すると、入力の欄は出ない） ?>
                        <p class="result-parents"><?= (AgapornisLoci::SEX_MARKS[$estSex] ?? PageData::MARKS['unsure']) . ' ' . htmlspecialchars(AgapornisLoci::displayName(AgapornisLoci::colours()[$estBaseColor], $lang)) ?></p>
                        <?php foreach (AgapornisLoci::phenotypeConflicts(['baseColor' => $estBaseColor, 'darkness' => $estDarkness]) as $c) echo calcNotice('', 'caution', calcMessage($c, $lang)); ?>
                        <?php if (!empty($result['mixed'])): ?>
                        <?= calcNotice('est-eumelanin', 'caution', strtr(t('est_eumelanin_combination'), ['{loci}' => lociName($result['mixed'], 'mixed')])) ?>
                        <?php endif; ?>
                        <?php foreach($result['loci'] as $l): ?>
<?php
    // 見た目からの結論（standing）は GenotypeEstimator が決め、その見せ方は CONFIDENCE が決める
    $unknown = $l['standing'] === 'unknown';
    $displayGenotype = $unknown ? PageData::NONE['unknown'] : htmlspecialchars($l['alternatives'] ? implode(AgapornisLoci::JOINS['any'], $l['alternatives']) : $l['genotype']);
?>
<div class="est-locus certainty-<?= AgapornisLoci::CONFIDENCE[$l['standing']] ?>">
    <strong><?= htmlspecialchars(labelled(locusName($l['locusKey']))) ?></strong>
    <span class="est-genotype"><?= $displayGenotype ?></span>
    <span class="fine"><?= t('cert_' . $l['standing']) ?></span>
    <?php if ($l['standing'] === 'faint'): ?><div class="est-caveat caution"><?= htmlspecialchars(t('est_ino_cinnamon')) ?></div><?php endif; ?>
</div>
<?php endforeach; ?>

                        <?= renderNotation($lang) ?>
                        <?php if (!empty($result['splitPossibilities'])):
                            // 同じ座位の変異は1行にまとめる
                            $carry = [];
                            foreach ($result['splitPossibilities'] as $s) $carry[$s['locus']][] = $s['allele']; ?>
                        <details id="est-carry" class="fold">
                            <summary><?= htmlspecialchars(t('est_carry')) ?> (<?= count($result['splitPossibilities']) ?>)</summary>
                            <ul>
                            <?php foreach ($carry as $locus => $alleles): ?><li><?= htmlspecialchars(labelled(locusName($locus), implode(AgapornisLoci::JOINS['list'], $alleles))) ?></li><?php endforeach; ?>
                            </ul>
                        </details>
                        <?php endif; ?>

                        <!-- 一族推論への誘導 -->
                        <div class="advice">
                            <strong>💡 <?= t('est_more_title') ?></strong>
                            <p>
                                <?= htmlspecialchars(t('est_more_desc')) ?>
                            </p>
                        </div>

                    </div>
                    <?php else: ?>
                    <div class="output-panel">
                        <?= calcErrors($result, $lang, t('base_color_observed')) ?: noticeBox('info', htmlspecialchars(t('no_result'))) ?>
                    </div>
                    <?php endif; ?>
                <?php endif; ?>
                </div>
            </section>
            <!-- 家系図の入力 -->
            <div id="familyImportModal" class="modal"><div class="modal-content">
                <?= modalHead('📥 ' . t('import_title'), 'FamilyMap.closeImportModal()') ?>
                <p><?= t('import_desc') ?></p>
                <div class="form-group"><label for="familyImportFile"><?= t('import_file') ?></label><input type="file" id="familyImportFile" accept=".json"></div>
                <p>💡 <?= t('import_sample') ?></p>
                <div class="btn-group"><button type="button" class="btn btn-primary" onclick="FamilyMap.executeImport()">📥 <?= t('import') ?></button><button type="button" class="btn btn-outline" onclick="FamilyMap.closeImportModal()"><?= t('cancel') ?></button></div>
            </div></div>
            <div id="birdInputModal" class="modal">
                <div class="modal-content">
                    <?= modalHead('🐦 ' . t('bird_input'), 'FamilyMap.requestCloseInput()') ?>
                    <form onsubmit="FamilyMap.saveBirdInput(event)">
                        <div class="form-grid">
                            <div class="form-group" id="sexFieldContainer"><label><?= t('sex') ?></label><select name="bird_sex" onchange="FamilyMap.updateModalGenotypeOptions()"><?= sexOptions(null, true) ?></select><div id="sexDisplayOnly" hidden class="tile"></div></div>
                            <div class="form-group"><label><?= t('name') ?></label><input type="text" name="bird_name"></div>
                        </div>
                        <h4 class="section-title">👁️ <?= t('observed_info') ?></h4>
                        <div class="form-grid"><?= colourFields('bird', '', null) ?></div>
                        <h4 class="section-title">🧬 <?= t('genotype_info') ?></h4>
                        <div class="form-grid genotype-grid" id="familyGenotypeFields"></div>
                        <div class="btn-group"><button type="submit" class="btn btn-primary">✓ <?= t('save') ?></button><button type="button" class="btn btn-outline" onclick="FamilyMap.requestCloseInput()"><?= t('cancel') ?></button></div>
                    </form>
                </div>
            </div>
            <!-- 登録と家系図の遺伝子型の欄のひな形（性別ごと。画面が写す） -->
            <?php foreach ([...AgapornisLoci::SEXES, AgapornisLoci::UNSAID] as $sex): ?><template id="genotypeFields-<?= $sex ?>"><?= genotypeFields($sex) ?></template><?php endforeach; ?>

        </main>
        <footer>
            <details class="footer-credits">
                <summary><?= htmlspecialchars(t('fc_title')) ?></summary>
                <div class="credits-content">
                    <?php // 名前は、どの言語でも本人の表記のまま出す
                    foreach (['fc_concept' => '池月 事件', 'fc_novel' => '七ツ胴 かならづ', 'fc_syntax' => '鏡文字 ヌル', 'fc_structure' => '刑部 綴', 'fc_copy' => '近衛 雪子', 'fc_planning' => '呉 泥舟', 'fc_support' => 'Nathalie Devouassoux'] as $role => $name): ?>
                    <p><?= strtr(htmlspecialchars(t($role)), ['{name}' => $role === 'fc_support' ? $name : '<span lang="ja">' . $name . '</span>']) ?></p>
                    <?php endforeach; ?>
                    <p>（for translation structuring and structural derivation feedback）</p>
                    <p>⬛︎<?= htmlspecialchars(labelled(t('fc_overview_h'))) ?></p>
                    <p><?= htmlspecialchars(t('fc_overview')) ?></p>
                    <p>⬛︎<?= htmlspecialchars(labelled(t('phase'))) ?></p>
                    <p><?= htmlspecialchars(t('fc_phase')) ?></p>
                </div>
            </details>
        </footer>
    </div>
    <?php foreach (pageScripts() as $file): ?>
    <script src="<?= $file ?>?v=<?= filemtime(__DIR__ . '/' . $file) ?>" onerror="scriptMissing()"></script>
    <?php endforeach; ?>
</body>
</html>

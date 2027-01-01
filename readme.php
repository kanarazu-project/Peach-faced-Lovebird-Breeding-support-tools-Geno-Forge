<?php
require_once 'page_data.php';
require_once 'readme_lang.php';
serverSetup();
header('Content-Type: text/html; charset=utf-8');
$lang = getLang();
// 文章だけの画面: 書式と印の絵のほかは何も読まない（index.php と同じ守り）
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src data:; base-uri 'none'; form-action 'none'; frame-ancestors 'self'");
header('X-Content-Type-Options: nosniff');

/** README の文（正本の事実を差し込んだもの）。画面の言語に無い項目は英語 */
function rtDict(): array {
    static $dict = null;
    return $dict ??= PageData::fill(README_LANG[getLang()] + README_LANG['en'], getLang(), count(README_LANG), t('thousands'), getLangDict());
}
function rt(string $key): string { return rtDict()[$key] ?? $key; }
/** 番号の付いた項目（〈鍵〉_1・〈鍵〉_2 …）の全部を、番号の順に */
function rtList(string $key): array {
    $out = [];
    for ($n = 1; isset(rtDict()["{$key}_$n"]); $n++) $out[] = rt("{$key}_$n");
    return $out;
}
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($lang) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?= iconTag() ?>
<title>README - <?= rt('title') ?></title>
<style>
<?php // 色と、画面にも同じ部品のある書式（いまの言語の札・印刷の白い紙に黒い字）の正本は style.css
$css = (string)file_get_contents(__DIR__ . '/style.css');
$rule = fn(string $of): string => preg_match('/^ *' . $of . ' ?\{[^}]*\}/m', $css, $m) ? trim($m[0]) . "\n" : '';
echo $rule(':root'), $rule('\.lang-switch a\[aria-current\]'), '@media print { ', $rule('body, body \*'), "}\n"; ?>
body{background:var(--bg-void);color:var(--text-secondary);font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;padding:2rem;max-width:900px;margin:0 auto;line-height:1.7;font-size:93.75%}
h1{color:var(--accent-turquoise);border-bottom:1px solid var(--border-color);padding-bottom:.5rem}
h2{color:var(--cyan-glow);margin-top:2.5rem;border-left:3px solid var(--cyan-glow);padding-left:.75rem}
h3{color:var(--blue4);margin-top:1.5rem}
a{color:var(--cyan-glow);text-decoration:none}
a:hover{text-decoration:underline}
code{background:var(--blue11);padding:.15rem .4rem;border-radius:var(--radius-xs);font-family:var(--font-mono);font-size:.9em;color:var(--gray5)}
pre{background:var(--blue11);padding:1rem;border-radius:var(--radius-sm);overflow-x:auto;border-left:3px solid var(--accent-turquoise)}
pre code,table code{padding:0;background:none}
table{width:100%;border-collapse:collapse;margin:1rem 0}
th,td{border:1px solid var(--border-color);padding:.5rem .75rem;text-align:left}
th{background:var(--blue11);color:var(--accent-turquoise)}
@media(max-width:600px){body{padding:1rem}th,td{padding:.4rem;font-size:.85rem;overflow-wrap:anywhere}}
tr:nth-child(even){background:var(--bg-glass-light)}
ul,ol{padding-left:1.5rem}
li{margin:.4rem 0}
hr{border:none;border-top:1px solid var(--border-color);margin:2rem 0}
.footer{margin-top:3rem;padding-top:1rem;border-top:1px solid var(--border-color);color:var(--gray2);font-size:.85rem;text-align:center}
.lang-switch{display:flex;gap:.5rem;margin-bottom:1.5rem;flex-wrap:wrap}
.lang-switch a{padding:.4rem .8rem;border-radius:var(--radius-sm);background:var(--blue11);color:var(--gray4);font-size:.8rem}
.lang-switch a:hover{background:var(--border-color);color:var(--accent-turquoise);text-decoration:none}
</style>
</head>
<body>

<div class="lang-switch">
<?= languageLinks($lang) ?>
</div>

<p><a href="index.php?lang=<?= htmlspecialchars($lang) ?>">← <?= APP_ICON ?> <?= APP_NAME ?></a></p>

<h1><?= APP_ICON ?> <?= rt('title') ?></h1>
<p><strong><?= rt('subtitle') ?></strong></p>
<p><?= rt('description') ?></p>

<hr>

<h2>✨ <?= rt('features') ?></h2>

<?php foreach (array_keys(PageData::TABS) as $tab): ?>
<h3><?= PageData::icon($tab) ?> <?= htmlspecialchars(tabName($tab)) ?></h3>
<ul>
<?php foreach (rtList("feat_$tab") ?: [htmlspecialchars(t("tab_{$tab}_desc"))] as $text): ?>
<li><strong><?= $text ?></strong></li>
<?php endforeach; ?>
</ul>

<?php endforeach; ?>
<h3>🔗 <?= rt('feat_linkage') ?></h3>
<ul>
<?php foreach (rtList('feat_linkage') as $text): ?>
<li><strong><?= $text ?></strong></li>
<?php endforeach; ?>
</ul>

<h3>🌍 <?= rt('feat_lang') ?></h3>
<p><?= htmlspecialchars(implode(AgapornisLoci::JOINS['any'], languageNames())) ?></p>

<hr>

<h2>🆕 <?= rt('new_features') ?></h2>

<h3>🔄 <?= htmlspecialchars(t('auto_populate')) ?></h3>
<ul>
<li><strong><?= rt('feat_auto_populate_1') ?></strong></li>
<li><strong><?= rt('feat_auto_populate_2') ?></strong></li>
<li><strong><?= rt('feat_auto_populate_3') ?></strong></li>
</ul>

<h3>📁 <?= rt('feat_demo_selector') ?></h3>
<ul>
<li><strong><?= rt('feat_demo_selector_1') ?></strong></li>
<li><strong><?= rt('feat_demo_selector_2') ?></strong></li>
</ul>

<h3>🎛️ <?= rt('feat_ui_reorg') ?></h3>
<ul>
<li><strong><?= rt('feat_ui_reorg_1') ?></strong></li>
<li><strong><?= rt('feat_ui_reorg_2') ?></strong></li>
</ul>

<hr>

<h2>📁 <?= rt('files') ?></h2>
<?php
// ファイル一覧。行数は表示のたびに実際のファイルから数える（手で書いた行数は古くなるので書かない。doc-check 10）
$readmeFiles = fileList();
$readmeTree = [];
$readmeLast = array_key_last($readmeFiles);
foreach ($readmeFiles as $f => $what) {
    $lines = is_file(__DIR__ . '/' . $f) ? number_format(count(file(__DIR__ . '/' . $f)), 0, '.', t('thousands')) : '?';
    $readmeTree[] = ($f === $readmeLast ? '└── ' : '├── ') . str_pad($f, 21) . '# ' . $what . ' (' . $lines . ' lines)';
}
?>
<pre><code><?= basename(REPO_URL) ?>/
<?= htmlspecialchars(implode("\n", $readmeTree)) ?></code></pre>

<hr>

<h2>🚀 <?= rt('quickstart') ?></h2>

<h3><?= rt('requirements') ?></h3>
<ul>
<li><?= rt('req_1') ?></li>
<li><?= rt('req_2') ?></li>
</ul>

<h3><?= rt('installation') ?></h3>
<pre><code>git clone <?= REPO_URL ?>.git
cd <?= basename(REPO_URL) . "\n" ?>
php -S <?= LOCAL_HOST ?></code></pre>
<p><?= str_replace('{local}', LOCAL_HOST, rt('open_browser')) ?></p>

<hr>

<h2>🎨 <?= rt('colors') ?></h2>
<table>
<tr><th><?= rt('col_category') ?></th><th><?= rt('col_count') ?></th><th><?= rt('col_example') ?></th></tr>
<?php // 分類・色数・例は、色の定義（genetics.php）から数える
$few = 3; foreach (AgapornisLoci::groupedByCategory() as $cat => $defs): $example = array_slice(array_map(fn($d) => AgapornisLoci::displayName($d, $lang), array_values($defs)), 0, $few); ?>
<tr><td><?= htmlspecialchars(AgapornisLoci::categoryLabel($cat, $lang)) ?></td><td><?= count($defs) ?></td><td><?= htmlspecialchars(implode(AgapornisLoci::JOINS['list'], $example)) . (count($defs) > $few ? ', …' : '') ?></td></tr>
<?php endforeach; ?>
</table>

<hr>

<h2>🧬 <?= rt('genotypes') ?></h2>

<h3><?= rt('autosomal') ?></h3>
<table>
<tr><th><?= htmlspecialchars(t('cert_locus')) ?></th><th><?= htmlspecialchars(t('pf_wildtype')) ?></th><th><?= rt('col_mutant') ?></th></tr>
<?php // 座位の名前・遺伝子型は、登録画面の選択肢（genetics.php）から並べる
$codes = fn(array $list) => implode(AgapornisLoci::JOINS['list'], array_map(fn($g) => '<code>' . htmlspecialchars($g) . '</code>', $list));
$row = function (string $l, string $sex) use ($codes) { $wild = AgapornisLoci::wildGenotype($l, $sex); return [$codes([$wild]), $codes(array_diff(AgapornisLoci::canonicalGenotypes($l)[$sex], [$wild]))]; };
$locusName = fn(string $l) => AgapornisLoci::nameIn(AgapornisLoci::LOCI[$l]['name'], $lang);
$hiddenNames = implode(AgapornisLoci::JOINS['list'], array_map($locusName, AgapornisLoci::hiddenByIno()));   // INO が隠す座位の名前
$sexLinked = AgapornisLoci::sexLinkedLoci();
foreach (array_diff(array_keys(AgapornisLoci::LOCI), $sexLinked) as $l): ?>
<tr><td><?= htmlspecialchars($locusName($l)) ?></td><td><?= implode('</td><td>', $row($l, 'male')) ?></td></tr>
<?php endforeach; ?>
</table>

<h3><?= rt('sex_linked') ?></h3>
<table>
<tr><th><?= htmlspecialchars(t('cert_locus')) ?></th><th><?= rt('col_male_wt') ?></th><th><?= rt('col_male_mut') ?></th><th><?= rt('col_female_wt') ?></th><th><?= rt('col_female_mut') ?></th></tr>
<?php foreach ($sexLinked as $l): ?>
<tr><td><?= htmlspecialchars($locusName($l)) ?></td><td><?= implode('</td><td>', array_merge($row($l, 'male'), $row($l, 'female'))) ?></td></tr>
<?php endforeach; ?>
</table>

<hr>

<h2>🧮 <?= rt('logic') ?></h2>
<p><?= rt('logic_intro') ?></p>

<h3><?= rt('logic_recomb_h') ?></h3>
<p><?= rt('logic_recomb') ?></p>

<h3><?= rt('logic_family_h') ?></h3>
<ul>
<li><?= rt('logic_family_1') ?></li>
<li><?= rt('logic_family_2') ?></li>
<li><?= rt('logic_family_3') ?></li>
<li><?= str_replace('{hidden}', $hiddenNames, rt('logic_family_4')) ?></li>
<li><?= rt('logic_family_5') ?></li>
<li><?= str_replace('{n}', (string)AgapornisLoci::MAX_OFFSPRING, rt('logic_family_6')) ?></li>
<li><?= rt('logic_family_7') ?></li>
</ul>

<h3><?= rt('logic_display_h') ?></h3>
<p><?= rt('logic_display') ?></p>

<h3><?= htmlspecialchars(t('pf_estimated_gen')) ?></h3>
<p><?= rt('logic_mingen') ?></p>
<table>
<tr><th><?= rt('col_example') ?></th><th><?= htmlspecialchars(t('pf_estimated_gen')) ?></th></tr>
<?php foreach (PageData::generationExamples() as $n => $keys): ?>
<tr><td><?= htmlspecialchars(implode(AgapornisLoci::JOINS['any'], array_map(fn($k) => AgapornisLoci::displayName(AgapornisLoci::colours()[$k], $lang), $keys))) ?></td><td><?= $n ?></td></tr>
<?php endforeach; ?>
</table>

<h3><?= rt('logic_conf_h') ?></h3>
<table>
<?php $mayNotShow = implode(AgapornisLoci::JOINS['list'], array_map($locusName, AgapornisLoci::NON_PENETRANCE_REPORTED)); foreach (array_keys(AgapornisLoci::CONFIDENCE) as $step): ?>
<tr><td><strong><?= htmlspecialchars(t('cert_' . $step)) ?></strong></td><td><?= str_replace('{may_not_show}', $mayNotShow, rt('logic_conf_' . $step)) ?></td></tr>
<?php endforeach; ?>
</table>

<h3><?= rt('logic_edged_h') ?></h3>
<ul>
<li><?= rt('logic_edged_1') ?></li>
<li><?= rt('logic_edged_2') ?></li>
<li><?= rt('logic_edged_3') ?></li>
</ul>

<h3><?= rt('logic_color_h') ?></h3>
<p><?= str_replace('{hidden}', $hiddenNames, rt('logic_color')) ?></p>

<h3><?= rt('logic_plan_h') ?></h3>
<p><?= rt('logic_plan') ?></p>

<hr>

<h2>🧪 <?= rt('demo') ?></h2>
<p><?= rt('demo_desc') ?></p>

<h3><?= rt('demo_health') ?></h3>
<ul>
<li><?= rt('demo_health_1') ?></li>
<li><?= rt('demo_health_2') ?></li>
<li><?= rt('demo_health_3') ?></li>
</ul>

<h3><?= rt('demo_genetics') ?></h3>
<ul>
<li><?= rt('demo_genetics_1') ?></li>
<li><?= rt('demo_genetics_2') ?></li>
<li><?= rt('demo_genetics_3') ?></li>
</ul>

<h3><?= rt('demo_family') ?></h3>
<ul>
<li><?= rt('demo_family_1') ?></li>
<li><?= rt('demo_family_2') ?></li>
</ul>

<hr>

<h2><?= PageData::MARKS['caution'] ?> <?= rt('inbreeding_threshold') ?></h2>

<h3><?= rt('inbreeding_threshold_patterns') ?></h3>
<ul>
<?php foreach (PairEvaluator::kinBarred() as $kin => $f): ?><li><?= t('kin_' . $kin) ?> (F=<?= AgapornisLoci::withSign(AgapornisLoci::percentF($f)) ?>)</li>
<?php endforeach; ?></ul>

<h3><?= rt('inbreeding_threshold_risk') ?></h3>
<p><?= rt('inbreeding_threshold_risk_desc') ?></p>
<ul>
<li><?= rt('inbreeding_threshold_risk_1') ?></li>
<li><?= rt('inbreeding_threshold_risk_2') ?></li>
<li><?= rt('inbreeding_threshold_risk_3') ?></li>
<li><?= rt('inbreeding_threshold_risk_4') ?></li>
<li><?= rt('inbreeding_threshold_risk_5') ?></li>
</ul>

<p><?= rt('inbreeding_threshold_conclusion') ?></p>

<hr>

<h2>📜 <?= rt('license') ?></h2>
<p><strong><?= LICENSE ?> (<?= LICENSE_NAME ?>)</strong></p>
<ul>
<li><?= rt('license_1') ?></li>
<li><?= rt('license_2') ?></li>
<li><?= rt('license_3') ?></li>
<li><?= rt('license_4') ?></li>
</ul>

<hr>

<h2>🤝 <?= rt('contrib') ?></h2>
<p><?= rt('contrib_desc') ?></p>
<p><?= rt('contrib_note') ?></p>
<ul>
<li><?= rt('contrib_1') ?></li>
<li><?= rt('contrib_2') ?></li>
<li><?= rt('contrib_3') ?></li>
<li><?= rt('contrib_4') ?></li>
</ul>

<hr>

<h2>👤 <?= rt('author') ?></h2>
<p><?= rt('author_1') ?><br><?= rt('author_2') ?></p>

<hr>

<h2>🙏 <?= rt('thanks') ?></h2>
<ul>
<li><?= rt('thanks_1') ?></li>
<li><?= rt('thanks_2') ?></li>
<li><?= rt('thanks_3') ?></li>
</ul>

<div class="footer">
<p><?= rt('footer_quote') ?></p>
<p><em><?= htmlspecialchars(t('fc_title')) ?></em></p>
</div>

</body>
</html>

<?php
/**
 * 画面の JS へ渡す定数の全部。index.php・debug_test.php・JS を動かす検査（js-check・pedigree-check）が、同じ一覧を使う
 * （以前は index.php が一部を直に書いていて、検査の文脈には無かった。無い定数を避ける分岐が、本番の誤りも隠した）。
 * 遺伝の表は PageData::constants（genetics.php）が、文は辞書（lang.php）が正本
 */
require_once __DIR__ . '/version.php';
require_once __DIR__ . '/genetics.php';
require_once __DIR__ . '/lang.php';

/** 画面が読む JS と、その順（下の段から。使ってよい相手は .claude/ssot-doors.tsv の module） */
function pageScripts(): array { return ['genodata.js', 'birds.js', 'guardian.js', 'pedigree.js', 'family.js', 'planner.js', 'app.js']; }

/** 結果の近くに出す「記号の見方」（tqaq・+W などの読み方）。記号と名前は AgapornisLoci::notation */
function renderNotation(string $lang): string {
    $n = AgapornisLoci::notation($lang);
    $lines = [
        strtr(t('notation_pair'), ['{pair}' => $n['pair'][0], '{names}' => implode(AgapornisLoci::JOINS['mixed'], $n['pair'][1])]),
        strtr(t('notation_wild'), ['{symbols}' => implode(AgapornisLoci::JOINS['list'], $n['wild'])]),
        implode(AgapornisLoci::JOINS['list'], array_map(fn($a, $name) => "$a = $name", array_keys($n['alleles']), $n['alleles'])),
        strtr(t('notation_w'), ['{loci}' => implode(AgapornisLoci::JOINS['list'], $n['sexLinked']), '{wild}' => $n['hen'][0], '{mutant}' => $n['hen'][1]]),
    ];
    return '<details class="fold notation-help"><summary>' . PageData::MARKS['info'] . ' ' . htmlspecialchars(t('notation_title')) . '</summary><ul>'
        . implode('', array_map(fn($x) => '<li>' . htmlspecialchars($x) . '</li>', $lines)) . '</ul></details>';
}

/** 名札と中身（コロンの書き方は言語で違う。辞書の labelled が持つ）。中身を後ろに続けて書くときは、名札だけを渡す */
function labelled(string $label, string $value = ''): string { return rtrim(strtr(t('labelled'), ['{label}' => $label, '{value}' => $value])); }
/** 文と、かっこの中の補足 */
function withNote(string $text, string $note): string { return strtr(t('with_note'), ['{text}' => $text, '{note}' => $note]); }
/** 祖先の位置 → 名前。short は父方・母方の見出しの下で使う名前、full は1つだけで通じる名前。登録画面の欄・家系図・祖先の知らせが、同じ名前で呼ぶ */
function ancestorLabels(): array {
    return array_map(function (array $n): array { $short = implode(' ', array_map('t', $n['names'])); return ['short' => $short, 'full' => $n['line'] === null ? $short : withNote($short, t($n['line']))]; }, PageData::ancestorNames());
}
/** 画面の呼び名（この言語）と、画面の頭の見出し（印・呼び名・説明の行）。JS は genodata.js の tabName */
function tabName(string $tab): string { return t('tab_' . $tab); }
function tabHead(string $tab, string ...$lines): string {
    return '<div class="card-header"><div class="card-icon" aria-hidden="true">' . PageData::icon($tab) . '</div><div><h2 class="card-title">' . htmlspecialchars(tabName($tab)) . '</h2>'
        . implode('', array_map(fn($x) => '<p class="card-subtitle">' . $x . '</p>', $lines)) . '</div></div>';
}

/** 組の規則の注意の箱（重さ・見出し・説明）。印と色は重さで決まる。画面の側の HealthGuardian.box も、同じひな形（BOXES）から作る */
function riskBox(string $level, string $title, string $text = ''): string {
    return filledBox('risk', ['level' => $level, 'icon' => PageData::MARKS[$level], 'title' => htmlspecialchars($title), 'body' => $text !== '' ? '<p class="risk-text">' . htmlspecialchars($text) . '</p>' : '']);
}

/** サーバーと画面の両方が描く箱のひな形（画面には定数 BOXES で渡す）: 組の規則の注意・知らせ・計算の結果の見出し */
function boxes(): array {
    $notice = '<div class="notice notice-{mark}"{attrs}><div class="notice-title">{icon} {title}</div>{body}</div>';
    return ['risk' => '<div class="risk-box risk-{level}"><strong class="risk-title">{icon} {title}</strong>{body}</div>',
        'notice' => $notice,
        'failure' => strtr($notice, ['{mark}' => 'caution', '{attrs}' => '{attrs} data-failure role="status"', '{body}' => '']),   // 途中で失敗したこと
        'head' => '<div class="output-header"><h3 class="output-title">{icon} {title}</h3></div>'];
}
/** ひな形の差し込み口に入れる。値は HTML */
function filledBox(string $box, array $values): string {
    return preg_replace_callback('/\{(\w+)\}/', fn($m) => $values[$m[1]], boxes()[$box]);
}

/** 画面の中の知らせの箱: 印の名前（PageData::NOTICES）・見出し・続き・id などの属性。見出しと続きは HTML。画面の側の noticeBox と同じひな形 */
function noticeBox(string $mark, string $title, string $body = '', string $attrs = ''): string {
    if (!in_array($mark, PageData::NOTICES, true)) throw new LogicException("no notice mark: $mark");
    return filledBox('notice', ['mark' => $mark, 'icon' => PageData::MARKS[$mark], 'title' => $title, 'body' => $body, 'attrs' => $attrs === '' ? '' : ' ' . $attrs]);
}
/** 途中で失敗したことを出す箱（画面の failureBox と同じひな形） */
function failureBox(string $key, string $attrs): string { return filledBox('failure', ['icon' => PageData::MARKS['caution'], 'title' => htmlspecialchars(t($key)), 'attrs' => ' ' . $attrs]); }
/** 計算の結果の見出し。印は、その画面の印（TABS） */
function resultHead(string $tab, string $title): string { return filledBox('head', ['icon' => PageData::icon($tab), 'title' => htmlspecialchars($title)]); }

/**
 * 近親交配制限セクションのHTML生成
 * 全ての結果セクションで共通使用
 */
function renderInbreedingLimitSection(): string {
    $rules = AgapornisLoci::HEALTH_RULES; $row = fn(string $level, string $title, string $text): string => '<li class="risk-' . $level . '"><strong>' . PageData::MARKS[$level] . ' ' . htmlspecialchars($title) . '</strong>' . ($text === '' ? '' : '<span class="rec-detail">' . htmlspecialchars($text) . '</span>') . '</li>';
    $upTo = fn(string $name, int $limit): string => labelled($name, strtr(t('n_generations'), ['{n}' => $limit]));
    $rows = '';
    foreach ($rules['lineages'] as $key => $rule) { [$level, $title, $text] = healthRule(['lineage' => $key]); $rows .= $row($level, $upTo($title, $rule['limit']), $text); }
    $rows .= $row(...healthRule(['locus' => $rules['doubleFactor']['locus']]));
    $rows .= $row($rules['general']['at'], $upTo(t('general_limit_rule'), $rules['general']['limit']), '');
    return '
    <div class="card spaced">
        <h3 class="card-title">' . t('inbreeding_limit') . '</h3>
        <div class="health-recommendations">
            <ul>
                ' . $rows . '
            </ul>
        </div>
    </div>';
}

/** 続けがけを数える系統の名前と、その上限の文（近親の制限の欄と、育成経路の注意が使う） */
function lineageName(string $key): string { return AgapornisLoci::nameIn(AgapornisLoci::lineageNames()[$key], getLang()); }
/** 組の規則1つの [重さ, 見出し, 説明]。$about は規則の相手（lineage: 続けがけの系統・locus: 2因子どうしを避ける座位）。どちらでもなければ null */
function healthRule(array $about): ?array {
    $rules = AgapornisLoci::HEALTH_RULES;
    if (isset($about['lineage'])) return [$rules['lineages'][$about['lineage']]['over'], lineageName($about['lineage']), lineageRuleText($about['lineage'])];
    if (!isset($about['locus'])) return null;
    $said = fn(string $part): string => t('double_factor_' . $about['locus'] . $part);   // 画面の側の PairJudge と同じ辞書の項目
    return [$rules['doubleFactor']['at'], $said('_message'), $said('_detail') . ' — ' . $said('_action')];
}
function lineageRuleText(string $key): string { return strtr(t('lineage_rule'), ['{lineage}' => lineageName($key), '{limit}' => (string)AgapornisLoci::HEALTH_RULES['lineages'][$key]['limit']]); }

/** 画面の言語（符号 → その言語での名前）。並びも、ここだけ */
function languageNames(): array {
    global $translations;
    return array_combine(array_keys($translations), array_column($translations, 'lang_name'));
}

/** 言語の切り替えの並び。もとの問い合わせ（asked）は残す。画面とアプリ内 README が使う */
function languageLinks(string $lang, array $asked = []): string {
    return implode("\n", array_map(fn($code) => '<a href="?' . htmlspecialchars(http_build_query(['lang' => $code] + $asked, '', '&')) . '"' . ($code === $lang ? ' aria-current="true"' : '') . '>' . strtoupper($code) . '</a>', array_keys(languageNames())));
}

/**
 * 個体の表（CSV）の言葉。全言語の表を読めるように、辞書から作る。
 * fields: 書き出す欄の順 → 見出しの言葉（辞書のキー）。columns・sexes: 読める言葉 → 欄・性別。同じ言葉は、先に書いたもの（いまの言語）を優先。
 * marks: 辞書に無い欄（番号と、どちらの登録か）→ 見出し
 * unknown: 「不明」にあたる言葉
 */
function csvWords(string $lang): array {
    global $translations;
    $fields = ['name' => 'name', 'code' => 'code', 'sex' => 'sex', 'birthDate' => 'birth_date', 'lineage' => 'lineage', 'colour' => 'reg_color', 'notes' => 'notes'];
    $marks = ['id' => 'ID', 'mode' => 'mode'];
    $words = ['fields' => $fields, 'marks' => $marks,
        'columns' => array_combine($marks, array_keys($marks)) + array_combine(array_keys($fields), array_keys($fields)) + ['baseColor' => 'colour', 'phenotype' => 'colour', 'eyeColor' => 'eyeColor', 'darkness' => 'darkness'],
        'sexes' => array_combine(AgapornisLoci::SEXES, AgapornisLoci::SEXES) + array_flip(AgapornisLoci::SEX_MARKS) + ['m' => 'male', 'f' => 'female', AgapornisLoci::UNSAID => AgapornisLoci::UNSAID],
        'template' => array_merge([$marks['id']], ...array_map(fn($k) => $k === 'colour' ? ['baseColor', 'darkness'] : [$k], array_keys($fields))),   // 見本の CSV の見出し（どれも columns にある）
        'unknown' => array_values(array_unique(array_column($translations, 'unknown')))];
    foreach ([$lang => $translations[$lang]] + $translations as $dict) {
        foreach ($words['fields'] as $field => $key) $words['columns'] += [$dict[$key] => $field];
        foreach (AgapornisLoci::SEXES as $sex) $words['sexes'] += [$dict[$sex] => $sex];
        $words['sexes'] += [$dict['unknown'] => AgapornisLoci::UNSAID];   // 辞書の項目 unknown（「不明」の言葉）と、記録の値 UNSAID は別のもの
    }
    $words['sexes'] += ['雄' => 'male', '雌' => 'female'];   // 手で書いた表
    return $words;
}

/** 画面の条件（URL）を、正本の書き方にそろえたもの（PageData::asked）。計算・欄・見出し・画面の JS（ASKED）のどれもが、これを読む */
function asked(): array {
    static $in = null;
    return $in ??= PageData::asked($_GET);
}

/** 定数の名前 → 値。言語は、開いている画面の言語（getLang） */
function pageConstants(): array {
    $lang = getLang();
    return ['LANG' => $lang, 'T' => getLangDict(), 'APP_NAME' => APP_NAME, 'APP_ICON' => APP_ICON, 'BOXES' => boxes(), 'APP_VERSION' => APP_VERSION, 'APP_BUILD' => appBuild(), 'CALC_SECONDS' => CALC_SECONDS,
        'NOTATION_HTML' => renderNotation($lang), 'LIMITS_HTML' => renderInbreedingLimitSection(), 'CSV_WORDS' => csvWords($lang), 'ANCESTOR_NAMES' => ancestorLabels(), 'ASKED' => (object)asked()] + PageData::constants($lang);
}

/** <script> の中に書く形。URL の読めない文字は「�」にする（空にすると、画面のプログラムが全部止まる） */
function pageConstantsScript(): string {
    $out = '';
    foreach (pageConstants() as $name => $value) $out .= "const $name = " . json_encode($value, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . ";\n";
    return $out;
}

/** 直下のファイルの説明 [ファイル => 説明]。アプリ内 README の木と、README.md の File List の Purpose（scripts/doc-check --fix が書く）が、これを使う */
function fileList(): array
{
    return [
    'index.php' => 'Main UI + JS constant injection',
    'genetics.php' => 'Genetics calculation engine (SSOT)',
    'page_data.php' => 'Constants handed to the page scripts (facts, dictionary, version)',
    'infer.php' => 'Answers the page over HTTP (hands each question to Api in genetics.php)',
    'version.php' => 'App name and version (single source), server setup',
    'lang.php' => 'Base i18n (' . count(languageNames()) . ' languages)',
    'lang_guardian.php' => 'Health check i18n (' . count(languageNames()) . ' languages)',
    'lang_pathfinder.php' => 'Breeding path i18n (' . count(languageNames()) . ' languages)',
    'readme.php' => 'README page',
    'readme_lang.php' => 'README i18n (' . count(languageNames()) . ' languages)',
    'debug_test.php' => 'Test suite',
    'style.css' => 'All styles',
    'genodata.js' => 'Look-ups in the tables injected from genetics.php, dictionary, dialogs, storage',
    'birds.js' => 'Bird register, import / export, demo birds',
    'family.js' => 'Family tree',
    'guardian.js' => 'Asks the server about a pair and words the answer',
    'pedigree.js' => 'Pedigree chart rendering',
    'planner.js' => 'Breeding plan: asks the server and words the answer',
    'app.js' => 'Main application logic',
];
}

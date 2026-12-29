<?php
/**
 * Agapornis Geno-Forge v7.3
 * Genetics Calculation Engine (ALBS show-class names where ALBS has a class, AOC otherwise)
 *
 * Chief Product Officer: Shohei T(Homo repugnans)
 * Tactical Decision Intelligence: Sirius (Electronic Spirit)
 *
 * @license CC BY-NC-SA 4.0
 */
declare(strict_types=1);

// PHP 7.x 互換ポリフィル
if (!function_exists('str_contains')) {
    function str_contains(string $haystack, string $needle): bool {
        return $needle === '' || strpos($haystack, $needle) !== false;
    }
}
if (!function_exists('str_starts_with')) {
    function str_starts_with(string $haystack, string $needle): bool {
        return strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}
if (!function_exists('str_ends_with')) {
    function str_ends_with(string $haystack, string $needle): bool {
        return $needle === '' || substr($haystack, -strlen($needle)) === $needle;
    }
}

final class AgapornisLoci
{
    public const LOCI = [
        'parblue' => ['name'=>['ja'=>'パーブルー','en'=>'Parblue'],'type'=>'AR_MULTI','sex_linked'=>false,'alleles'=>['+'=>0,'tq'=>1,'aq'=>2]],
        'dark' => ['name'=>['ja'=>'ダークファクター','en'=>'Dark Factor'],'type'=>'AID','sex_linked'=>false,'alleles'=>['d'=>0,'D'=>1]],
        'violet' => ['name'=>['ja'=>'バイオレット','en'=>'Violet'],'type'=>'AID','sex_linked'=>false,'alleles'=>['v'=>0,'V'=>1]],
        'fallow_pale' => ['name'=>['ja'=>'ペールファロー','en'=>'Pale Fallow'],'type'=>'AR','sex_linked'=>false,'alleles'=>['+'=>0,'flp'=>1]],
        'fallow_bronze' => ['name'=>['ja'=>'ブロンズファロー','en'=>'Bronze Fallow'],'type'=>'AR','sex_linked'=>false,'alleles'=>['+'=>0,'flb'=>1]],
        'pied_dom' => ['name'=>['ja'=>'ドミナントパイド','en'=>'Dominant Pied'],'type'=>'AD','sex_linked'=>false,'alleles'=>['+'=>0,'Pi'=>1]],
        'pied_rec' => ['name'=>['ja'=>'レセッシブパイド','en'=>'Recessive Pied'],'type'=>'AR','sex_linked'=>false,'alleles'=>['+'=>0,'pi'=>1]],
        'dilute' => ['name'=>['ja'=>'ダイリュート','en'=>'Dilute'],'type'=>'AR','sex_linked'=>false,'alleles'=>['+'=>0,'dil'=>1]],
        'edged' => ['name'=>['ja'=>'エッジド','en'=>'Edged'],'type'=>'AR','sex_linked'=>false,'alleles'=>['+'=>0,'Ed'=>1]],
        'orangeface' => ['name'=>['ja'=>'オレンジフェイス','en'=>'Orangeface'],'type'=>'AR','sex_linked'=>false,'alleles'=>['+'=>0,'of'=>1]],
        // ペールヘッドは常染色体の不完全優性（1因子 SF と2因子 DF で見た目が違う）。Van den Abeele 2016, Lovebirds Compendium pp.325–329。
        // 以前は AR（劣性）としていて、1因子の個体を「見た目に出ないスプリット」として扱っていた。アレルの表記（+・ph）は保存済みの記録との互換のため変えない。
        'pale_headed' => ['name'=>['ja'=>'ペールヘッド','en'=>'Pale Headed'],'type'=>'AID','sex_linked'=>false,'alleles'=>['+'=>0,'ph'=>1]],
        'ino' => ['name'=>['ja'=>'INO','en'=>'INO'],'type'=>'SL_MULTI','sex_linked'=>true,'alleles'=>['+'=>0,'pld'=>1,'ino'=>2]],
        'opaline' => ['name'=>['ja'=>'オパーリン','en'=>'Opaline'],'type'=>'SLR','sex_linked'=>true,'alleles'=>['+'=>0,'op'=>1]],
        'cinnamon' => ['name'=>['ja'=>'シナモン','en'=>'Cinnamon'],'type'=>'SLR','sex_linked'=>true,'alleles'=>['+'=>0,'cin'=>1]],
    ];

    /** 変異アレルが2つ以上ある座位の、アレルごとの名前（座位の名前だけでは、どの変異か分からない） */
    public const ALLELE_NAMES = [
        'parblue' => ['aq' => ['ja' => 'アクア', 'en' => 'Aqua'], 'tq' => ['ja' => 'ターコイズ', 'en' => 'Turquoise']],
        'ino' => ['ino' => ['ja' => 'INO', 'en' => 'INO'], 'pld' => ['ja' => 'パリッド', 'en' => 'Pallid']],
    ];

    /**
     * 結果の近くに出す「記号の見方」の材料（index.php の renderNotation）。記号と例は LOCI から作るので、変異を足せば説明にも入る
     * @return array ['alleles' => [変異アレルの記号 → 名前], 'wild' => [野生型アレルの記号, ...], 'sexLinked' => [伴性座位の名前, ...],
     *                'pair' => [例の遺伝子型, [アレルの名前, ...]], 'hen' => [野生型の例, 変異の例]]
     */
    public static function notation(bool $isJa = true): array
    {
        $lang = $isJa ? 'ja' : 'en';
        $alleles = []; $wild = []; $sexLinked = [];
        foreach (self::LOCI as $locus => $cfg) {
            $base = self::wildAllele($locus);
            if (!in_array($base, $wild, true)) $wild[] = $base;
            if ($cfg['sex_linked']) $sexLinked[] = $cfg['name'][$lang];
            foreach (array_keys($cfg['alleles']) as $a) if ($a !== $base) $alleles[$a] = (self::ALLELE_NAMES[$locus][$a] ?? $cfg['name'])[$lang];
        }
        $pair = self::canonicalGenotype('parblue', 'aqtq');
        return ['alleles' => $alleles, 'wild' => $wild, 'sexLinked' => $sexLinked,
            'pair' => [$pair, array_map(fn($a) => $alleles[$a], self::splitGenotype('parblue', $pair))],
            'hen' => [self::wildGenotype('ino', 'female'), self::canonicalGenotype('ino', 'inoW')]];
    }

    /**
     * GENOTYPE_OPTIONS - UI用遺伝型選択オプション（SSOT）
     *
     * 構造:
     * - 常染色体座位: 'options' => [[値, ラベル], ...]
     * - 伴性座位: 'male' => [...], 'female' => [...]
     *
     * family.js, app.js で使用
     */
    public const GENOTYPE_OPTIONS = [
        // === 常染色体座位 ===
        'parblue' => [
            'options' => [
                ['++', '+/+'],
                ['+aq', '+/b^aq'],
                ['+tq', '+/b^tq'],
                ['aqaq', 'b^aq/b^aq'],
                ['tqtq', 'b^tq/b^tq'],
                ['tqaq', 'b^tq/b^aq'],
            ],
        ],
        'dark' => [
            'options' => [
                ['dd', 'd/d'],
                ['Dd', 'D/d (SF)'],
                ['DD', 'D/D (DF)'],
            ],
        ],
        'violet' => [
            'options' => [
                ['vv', 'v/v'],
                ['Vv', 'V/v (SF)'],
                ['VV', 'V/V (DF)'],
            ],
        ],
        'fallow_pale' => [
            'options' => [
                ['++', '+/+'],
                ['+flp', '+/flp'],
                ['flpflp', 'flp/flp'],
            ],
        ],
        'fallow_bronze' => [
            'options' => [
                ['++', '+/+'],
                ['+flb', '+/flb'],
                ['flbflb', 'flb/flb'],
            ],
        ],
        'pied_dom' => [
            'options' => [
                ['++', '+/+'],
                ['Pi+', 'Pi/+'],
                ['PiPi', 'Pi/Pi'],
            ],
        ],
        'pied_rec' => [
            'options' => [
                ['++', '+/+'],
                ['+pi', '+/pi'],
                ['pipi', 'pi/pi'],
            ],
        ],
        'dilute' => [
            'options' => [
                ['++', '+/+'],
                ['+dil', '+/dil'],
                ['dildil', 'dil/dil'],
            ],
        ],
        'edged' => [
            'options' => [
                ['++', '+/+'],
                ['Ed+', 'Ed/+'],
                ['EdEd', 'Ed/Ed'],
            ],
        ],
        'orangeface' => [
            'options' => [
                ['++', '+/+'],
                ['+of', '+/of'],
                ['ofof', 'of/of'],
            ],
        ],
        'pale_headed' => [
            'options' => [
                ['++', '+/+'],
                ['+ph', '+/ph (SF)'],
                ['phph', 'ph/ph (DF)'],
            ],
        ],
        // === 伴性座位（性別で異なる） ===
        'ino' => [
            'male' => [
                ['++', '+/+'],
                ['+pld', '+/Z^pld'],
                ['+ino', '+/Z^ino'],
                ['pldpld', 'Z^pld/Z^pld'],
                ['inoino', 'Z^ino/Z^ino'],
                ['pldino', 'Z^pld/Z^ino'],
            ],
            'female' => [
                ['+W', '+/W'],
                ['pldW', 'Z^pld/W'],
                ['inoW', 'Z^ino/W'],
            ],
        ],
        'opaline' => [
            'male' => [
                ['++', '+/+'],
                ['+op', '+/Z^op'],
                ['opop', 'Z^op/Z^op'],
            ],
            'female' => [
                ['+W', '+/W'],
                ['opW', 'Z^op/W'],
            ],
        ],
        'cinnamon' => [
            'male' => [
                ['++', '+/+'],
                ['+cin', '+/Z^cin'],
                ['cincin', 'Z^cin/Z^cin'],
            ],
            'female' => [
                ['+W', '+/W'],
                ['cinW', 'Z^cin/W'],
            ],
        ],
    ];

    /**
     * UI_GENOTYPE_LOCI - UI用遺伝型フォームの座位設定（SSOT）
     *
     * family.js と app.js で共通使用
     * key: フォームフィールド名/データ保存キー
     * source: GENOTYPE_OPTIONS のキー
     * label: 表示ラベル
     */
    public const UI_GENOTYPE_LOCI = [
        ['key' => 'parblue', 'source' => 'parblue', 'label' => 'Parblue'],
        ['key' => 'ino', 'source' => 'ino', 'label' => 'INO'],
        ['key' => 'op', 'source' => 'opaline', 'label' => 'Opaline'],
        ['key' => 'cin', 'source' => 'cinnamon', 'label' => 'Cinnamon'],
        ['key' => 'dark', 'source' => 'dark', 'label' => 'Dark'],
        ['key' => 'vio', 'source' => 'violet', 'label' => 'Violet'],
        ['key' => 'fl', 'source' => 'fallow_pale', 'label' => 'Fallow'],
        ['key' => 'dil', 'source' => 'dilute', 'label' => 'Dilute'],
        ['key' => 'pi', 'source' => 'pied_rec', 'label' => 'Pied'],
        // 以下の5座位は、登録画面に欄が無いあいだ「入力できない＝野生型」として扱われていた。欄を足して、入力した値を記録する
        ['key' => 'fallow_bronze', 'source' => 'fallow_bronze', 'label' => 'Bronze Fallow'],
        ['key' => 'pied_dom', 'source' => 'pied_dom', 'label' => 'Dominant Pied'],
        ['key' => 'edged', 'source' => 'edged', 'label' => 'Edged'],
        ['key' => 'orangeface', 'source' => 'orangeface', 'label' => 'Orangeface'],
        ['key' => 'pale_headed', 'source' => 'pale_headed', 'label' => 'Pale Headed'],
    ];

    /**
     * LINKAGE_GROUPS - 連鎖遺伝子群の定義（v7.0 SSOT）
     *
     * 同一染色体上で連鎖している座位のグループを定義。
     * これらの座位は独立分離せず、組み換え率に基づいて遺伝する。
     *
     * 構造:
     * - 'loci': 連鎖している座位のキー名（LOCIと同じキー）
     * - 'chromosome': 染色体タイプ（'Z' = 伴性, 'autosome' = 常染色体）
     */
    public const LINKAGE_GROUPS = [
        'Z_linked' => [
            'loci' => ['cinnamon', 'ino', 'opaline'],
            'chromosome' => 'Z',
        ],
        'autosomal_1' => [
            'loci' => ['dark', 'parblue'],
            'chromosome' => 'autosome',
        ],
    ];

    /**
     * RECOMBINATION_RATES - 組み換え率の定義（v7.0 SSOT）
     *
     * 連鎖した座位間の組み換え率を定義。
     * 出典: Lovebirds Compendium (Dirk Van den Abeele, 2016) p.228-231
     *
     * キー形式: 'locus1-locus2'（アルファベット順）
     * 値: 組み換え率（0.0〜0.5、0.5で独立分離と等価）
     *
     * 注: Pallid(pld)はino座位の複対立遺伝子のため、
     *     ino関連の組み換え率がそのまま適用される
     */
    public const RECOMBINATION_RATES = [
        // 出典: Van den Abeele, D. (2016). Lovebirds Compendium – genus Agapornis, p.231 "Crossing-over rates"
        // （「ラブバードで分かっている乗換えの割合」として、次の4つを挙げている。2026-12-04 に原典の頁で確認）
        //   Cinnamon and SL ino: 3% / Cinnamon and opaline: 33% / SL ino and opaline: 30% / Dark factor and blue: 7%
        //   "In lovebirds cinnamon and opaline are the furthest apart on the Z chromosome." → 並びは cin – ino – op
        // Z染色体（伴性）
        'cinnamon-ino' => 0.03,       // 3%
        'ino-opaline' => 0.30,        // 30%
        'cinnamon-opaline' => 0.33,   // 33%（出典の値。以前は干渉なしの仮定から 31.2% を導いて使っていたが、出典の値と合わなかった）
        // 常染色体
        // dark–blue は、出典 p.294 が「乗換えを起こした配偶子が 14%、連鎖したままの配偶子が 86%」と明記し、p.294–295 の計算例
        // （D green/blue type 1 × blue → 7% / 43% / 43% / 7% など）もすべて 14% で書かれている。p.231 の「7%」は組換え型の子の片方の種類の割合。
        // 以前は p.231 の 7% を組換え率（配偶子全体に対する割合）として使っていて、出典の計算例を再現しなかった。
        'dark-parblue' => 0.14,       // 14%
    ];

    /**
     * 遺伝子型文字列をアレル配列に分解する（LOCI のアレル名が唯一の基準）
     * 例: 'Pi+' → ['Pi','+'], 'inoW' → ['ino'], 'tqaq' → ['tq','aq']
     * 解析できない文字列は null を返す。
     */
    public static function splitGenotype(string $locusKey, string $genotype): ?array
    {
        $alleles = array_map('strval', array_keys(self::LOCI[$locusKey]['alleles'] ?? []));
        if (!$alleles) return null;
        if ($locusKey === 'edged') {
            // 旧表記（小文字 ed）を正規の Ed に読み替える
            $genotype = str_replace('ed', 'Ed', $genotype);
        }
        if (str_ends_with($genotype, 'W')) {
            // W（ヘミ接合）の表記は伴性座位だけ。常染色体の DW・aqW は成り立たない
            if (empty(self::LOCI[$locusKey]['sex_linked'])) return null;
            $a = substr($genotype, 0, -1);
            return in_array($a, $alleles, true) ? [$a] : null;
        }
        foreach ($alleles as $a) {
            foreach ($alleles as $b) {
                if ($a . $b === $genotype) return [$a, $b];
            }
        }
        return null;
    }

    /**
     * 表現型からダーク因子の遺伝子型を決める（全機能で共通の規則）
     *
     * 1. 濃さ欄（darkness）が sf / df なら、それを優先する（大文字小文字は問わない）。
     * 2. なし・不明・未入力なら、色名の定義（COLOR_DEFINITIONS の dark）に従う。
     * 3. 色名に dark の定義がない（INO の色。ダークは INO に隠される）なら判断できないので $default を返す。
     *    INO ではダーク因子は黄色の体色に影響せず、腰の青みが濃くなるだけのため
     *    （Van den Abeele, Ornitho-Genetics VZW FAQ, 2023）。
     *
     * ダーク因子は不完全優性で、dd / Dd / DD は見た目で区別できる。
     */
    public static function resolveDarkGenotype(array $phenotype, ?string $default = null): ?string
    {
        $darkness = strtolower((string)($phenotype['darkness'] ?? ''));
        if (isset(self::DARKNESS_TO_DARK[$darkness])) return self::DARKNESS_TO_DARK[$darkness];
        $colorDef = self::COLOR_DEFINITIONS[strtolower((string)($phenotype['baseColor'] ?? ''))] ?? null;
        return $colorDef['genotype']['dark'] ?? $default;
    }

    /**
     * 眼の色・濃さ欄が、選んだ羽色の定義と合わないところ（計算の「前提」と推定の結果に出す。判定は変えない）。
     * - eye_conflict: 赤目かどうかが定義と違う（計算と推定は羽色を使う）。黒とプラムの違いは数えない（パリッドは雛のあいだプラム色）
     * - dark_conflict: 濃さ欄が定義のダーク因子と違う。to は resolveDarkGenotype が採る方。INO の色はダークを定義に持たないので数えない
     * @return array [['code' => ..., 'colour' => 色キー, 'value' => 入力, 'to' => 採った値], ...]
     */
    public static function phenotypeConflicts(array $phenotype): array
    {
        $colour = strtolower((string)($phenotype['baseColor'] ?? ''));
        $def = self::COLOR_DEFINITIONS[$colour] ?? null;
        if ($def === null) return [];
        $out = [];
        $eye = strtolower((string)($phenotype['eyeColor'] ?? '')); $defined = $def['eye'] ?? 'black';
        if ($eye !== '' && ($eye === 'red') !== ($defined === 'red')) $out[] = ['code' => 'eye_conflict', 'colour' => $colour, 'value' => $eye, 'to' => $defined];
        $darkness = strtolower((string)($phenotype['darkness'] ?? '')); $dark = $def['genotype']['dark'] ?? null;
        if ($dark !== null && in_array($darkness, ['none', 'sf', 'df'], true)) {
            $of = fn($g) => array_search($g, self::DARKNESS_TO_DARK, true) ?: 'none';
            // 「なし」は「羽色のとおりに読む」と同じ扱い。2通りに読む色では1つに決めていないので、「…として計算」とは言わない（前提 dark_or_violet が知らせる）
            if ($darkness === 'none' && self::violetLookalike($phenotype) !== null) return $out;
            if ($of($dark) !== $darkness) $out[] = ['code' => 'dark_conflict', 'colour' => $colour, 'value' => $darkness, 'to' => $of(self::resolveDarkGenotype($phenotype))];
        }
        return $out;
    }

    /**
     * 表現型から、ありうるダーク因子の遺伝子型の一覧を返す（逆推定用。分からなければ null）。
     * グリーン系で、色名がダーク1因子（Dd）の色のうち VIOLET_LOOKALIKES にあたる色は、見た目だけでは Dd と決まらない
     * （バイオレット1因子のグリーンがダーク1因子のグリーンと、バイオレット2因子のグリーンがバイオレット1因子のダークグリーンと紛れる。
     * Van den Abeele 2016, Lovebirds Compendium pp.554–555。docs/evidence.md 2c 節）。このとき [Dd, dd] を返す。
     * 濃さ欄で sf / df を明示したときは、利用者の入力としてその1つだけを返す。
     */
    public static function darkGenotypesOfPhenotype(array $phenotype): ?array
    {
        $dark = self::resolveDarkGenotype($phenotype);
        if ($dark === null) return null;
        $darkness = strtolower((string)($phenotype['darkness'] ?? ''));
        if (isset(self::DARKNESS_TO_DARK[$darkness])) return [$dark];
        return self::darkLooksLikeViolet($phenotype) ? [$dark, self::wildGenotype('dark')] : [$dark];
    }

    /** グリーン系（INO が出ていない）で、色名のダーク・バイオレットが VIOLET_LOOKALIKES の見た目にあたる色名か */
    public static function darkLooksLikeViolet(array $phenotype): bool
    {
        return self::lookalikeKey($phenotype) !== null;
    }

    /** darkLooksLikeViolet にあたる色名なら、VIOLET_LOOKALIKES の鍵（色名のダーク|バイオレット）。でなければ null */
    private static function lookalikeKey(array $phenotype): ?string
    {
        $key = self::greenSeriesDarkVioletKey($phenotype);
        return $key !== null && isset(self::VIOLET_LOOKALIKES[$key]) ? $key : null;
    }

    /** グリーン系（パーブルーも INO も出ていない）の色名なら、色名のダーク|バイオレット。グリーン系でない・色名が未定義なら null */
    private static function greenSeriesDarkVioletKey(array $phenotype): ?string
    {
        $def = self::COLOR_DEFINITIONS[strtolower((string)($phenotype['baseColor'] ?? ''))]['genotype'] ?? null;
        if ($def === null) return null;
        $loci = self::genotypeData()['loci'];
        $form = fn(string $l) => isset($def[$l]) ? ($loci[$l]['genotypes'][$def[$l]]['phenoForm'] ?? null) : null;
        if ($form('parblue') !== null || in_array($form('ino'), self::genotypeData()['colorName']['inoGenotypes'], true)) return null;
        return ($def['dark'] ?? self::wildGenotype('dark')) . '|' . ($def['violet'] ?? self::wildGenotype('violet'));
    }

    /**
     * 「ただのグリーン」の見た目か: グリーン系（パーブルーも INO も出ていない）で、色名がダークなし・バイオレットなし、濃さ欄の申告も無い。
     * この見た目の個体はバイオレットを持たない（vv）と読む。出典 Lovebirds Compendium（docs/evidence.md 2c 節）:
     *   p.551 バイオレットを持つグリーンは "a clearly different green colour than the wild type"
     *   pp.554–555 "SF violet green looks practically the same as a D green bird"（バイオレット1因子はダークグリーンの見た目になる）
     * つまりバイオレットを持つ個体は「ただのグリーン」には見えない。ダークグリーンに見える色（VIOLET_LOOKALIKES）・オリーブ・濃さ欄で
     * ダークを申告した個体は、ここに入らない（バイオレットが無いとは言い切らない）。
     */
    public static function looksPlainGreen(array $phenotype): bool
    {
        if (isset(self::DARKNESS_TO_DARK[strtolower((string)($phenotype['darkness'] ?? ''))])) return false;
        return self::greenSeriesDarkVioletKey($phenotype) === self::wildGenotype('dark') . '|' . self::wildGenotype('violet');
    }

    /**
     * ユーメラニン（黒い色素）を減らす変異の座位。出典: Van den Abeele (2016) Lovebirds Compendium p.266「Classification of lovebird mutations」
     * の一覧のうち、このシミュレータが扱うもの（SL ino・pallid は ino 座位、marbled は edged 座位）。
     * 出典は、これらどうしの組み合わせを「ほとんど見分けられない」とし、乗換えで成り立つ cinnamon-ino・cinnamon-pallid は
     * 「はっきり見分けられる」として例外にしている（p.267）。docs/evidence.md 2節。
     */
    public const EUMELANIN_LOCI = ['ino', 'cinnamon', 'fallow_pale', 'fallow_bronze', 'dilute', 'edged', 'pied_dom', 'pied_rec'];
    private const EUMELANIN_RECOGNISABLE_COMBINATION = ['cinnamon', 'ino'];

    /**
     * 遺伝子型が表現しているユーメラニン変異の座位を返す。2つ以上（見分けられる例外の組だけの場合を除く）なら「見分けにくい組み合わせ」。
     * そうでなければ空の配列。逆推定（見た目から遺伝子型を読む処理）が、これらの座位について結論を出さないために使う。
     */
    public static function eumelaninCombination(array $genotype): array
    {
        $loci = self::genotypeData()['loci'];
        $expressed = [];
        $hidden = self::lociHiddenByIno($genotype);   // INO に隠される座位は見た目に出ないので数えない
        foreach (array_diff(self::EUMELANIN_LOCI, $hidden) as $l) {
            $g = isset($genotype[$l]) ? self::canonicalGenotype($l, (string)$genotype[$l]) : null;
            if ($g !== null && ($loci[$l]['genotypes'][$g]['phenoForm'] ?? null) !== null) $expressed[] = $l;
        }
        if (count($expressed) < 2) return [];
        $sorted = $expressed; sort($sorted);
        return $sorted === self::EUMELANIN_RECOGNISABLE_COMBINATION ? [] : $expressed;
    }

    /**
     * グリーン系で紛れる見た目: 色名のダーク|バイオレット → 同じに見えるもう一方のダーク・バイオレット。
     * 出典 Lovebirds Compendium pp.554–555（頁の画像で確認。docs/evidence.md 2c 節）:
     * - "SF violet green looks practically the same as a D green bird" → ダーク1因子のグリーン（Dd・vv）と、バイオレット1因子のグリーン（dd・Vv）
     * - "DF violet green looks like a D green with one violet factor" → バイオレット1因子のダークグリーン（Dd・Vv）と、バイオレット2因子のグリーン（dd・VV）
     * 鍵の側は「似ている先」の色名（ダークグリーン、バイオレットダークグリーン）。値の側の色名（バイオレットグリーン、DFバイオレットグリーン）を
     * 選ぶのは、その個体だという利用者の申告として扱う。
     */
    private const VIOLET_LOOKALIKES = [
        'Dd|vv' => ['dark' => 'dd', 'violet' => 'Vv'],
        'Dd|Vv' => ['dark' => 'dd', 'violet' => 'VV'],
    ];

    /**
     * 羽色名が VIOLET_LOOKALIKES の見た目のとき、もう一方の読み方のダーク・バイオレットの遺伝子型を返す。
     * 濃さ欄で sf / df を明示したとき、紛れない羽色のときは null。交配計算はこの2通りを同じ重みで平均する。
     */
    public static function violetLookalike(array $phenotype): ?array
    {
        $darkness = strtolower((string)($phenotype['darkness'] ?? ''));
        $key = self::lookalikeKey($phenotype);
        if (isset(self::DARKNESS_TO_DARK[$darkness]) || $key === null) return null;
        return self::VIOLET_LOOKALIKES[$key];
    }

    /** 遺伝子型の見た目が紛れるとき（VIOLET_LOOKALIKES のどちらの側でも）、[同じに見えるもう一方のダーク・バイオレット, 似ている先（ダーク1因子）の側か]。紛れなければ null */
    public static function violetTwin(array $genotype): ?array
    {
        $loci = self::genotypeData()['loci'];
        if (($loci['parblue']['genotypes'][$genotype['parblue'] ?? self::wildGenotype('parblue')]['phenoForm'] ?? null) !== null || in_array('dark', self::lociHiddenByIno($genotype), true)) return null;
        $mine = ['dark' => $genotype['dark'] ?? self::wildGenotype('dark'), 'violet' => $genotype['violet'] ?? self::wildGenotype('violet')];
        foreach (self::VIOLET_LOOKALIKES as $key => $other) {
            $first = array_combine(['dark', 'violet'], explode('|', $key));
            if ($mine === $first) return [$other, true];
            if ($mine === $other) return [$first, false];
        }
        return null;
    }

    /** 色のキーの色が紛れる見た目のとき（濃さ欄なしの violetLookalike）、[色名どおりのダーク・バイオレット, もう一方の読み方] を返す。でなければ null */
    public static function colourLookalike(string $colourKey): ?array
    {
        $other = self::violetLookalike(['baseColor' => $colourKey]);
        if ($other === null) return null;
        $def = self::COLOR_DEFINITIONS[strtolower($colourKey)]['genotype'];
        return [['dark' => $def['dark'] ?? self::wildGenotype('dark'), 'violet' => $def['violet'] ?? self::wildGenotype('violet')], $other];
    }

    /** 家系の構造: 子の位置 → [父の位置, 母の位置]（子の offspring_N は sire・dam の子） */
    public const PEDIGREE_PARENTS = [
        'sire' => ['sire_sire', 'sire_dam'], 'dam' => ['dam_sire', 'dam_dam'],
        'sire_sire' => ['sire_sire_sire', 'sire_sire_dam'], 'sire_dam' => ['sire_dam_sire', 'sire_dam_dam'],
        'dam_sire' => ['dam_sire_sire', 'dam_sire_dam'], 'dam_dam' => ['dam_dam_sire', 'dam_dam_dam'],
    ];

    /** 家系図の子の数の上限（家族推定が受け付ける数。画面の家系図は GENOTYPE_DATA.maxOffspring として同じ値を使う） */
    public const MAX_OFFSPRING = 30;

    /** 濃さ欄の値 → ダーク因子の遺伝子型（resolveDarkGenotype と JS の GENOTYPE_DATA.darknessByDark の正本） */
    public const DARKNESS_TO_DARK = ['sf' => 'Dd', 'df' => 'DD'];

    /** 繁殖計画（planner.js）が伴性座位に使う短いキー → 座位 */
    public const PLANNER_SLR_KEYS = ['ino' => 'ino', 'cin' => 'cinnamon', 'op' => 'opaline'];

    /**
     * 定義に無い組み合わせの色名の部品（この順に並べ、最後に基本色の名前を置く）。
     * allele の変異アレルを、mode=all なら全アレルが、mode=any なら1つでも、mode=het なら一部だけ（ヘテロ）持つと付く。
     * 名前は色の署名（colorSignature）と1対1にする: 署名に入る座位は必ず名前に出し、署名から外れる座位（INO に隠される座位: COLOR_LOCI_HIDDEN_BY_INO）は出さない。
     * INO × バイオレットは AGASSCOM に「見えない」との記述があるが、原データ・原典が未確認（docs/evidence.md、水準 C）。ファロー・ダイリュート・エッジドは記述なし（水準 D）。どれも同じ色とは扱わず、名前にも出す。
     * noIno: INO の発現時は付けない（シナモンは「シナモンイノ」の基本色名になり、パリッドは INO と同時には表現しない）。parblueOnly: パーブルー系列だけ。parblueName: パーブルー系列での名前。eye: 目の色。
     * generateColorName と birds.js（GENOTYPE_DATA.colorName 経由）が同じこの表で名前を作る。
     */
    private const COLOR_NAME_PARTS = [
        // 並びは ALBS の出陳名の語順に合わせる（Pied American Cinnamon・Violet Edged Dilute・Orangefaced Edged Dilute など）
        ['locus' => 'opaline', 'allele' => 'op', 'mode' => 'all', 'ja' => 'オパーリン', 'en' => 'Opaline'],
        // バイオレットは不完全優性。色の定義は SF（Vv）だけなので、DF（VV）は別の名前にする（SF violet / DF violet の呼び方は AGASSCOM の命名表）
        ['locus' => 'violet', 'allele' => 'V', 'mode' => 'all', 'ja' => 'DFバイオレット', 'en' => 'DF Violet'],
        ['locus' => 'violet', 'allele' => 'V', 'mode' => 'het', 'ja' => 'バイオレット', 'en' => 'Violet'],
        ['locus' => 'pied_dom', 'allele' => 'Pi', 'mode' => 'any', 'ja' => 'ドミナントパイド', 'en' => 'Dominant Pied'],
        ['locus' => 'cinnamon', 'allele' => 'cin', 'mode' => 'all', 'noIno' => true, 'ja' => 'シナモン', 'en' => 'Cinnamon'],
        ['locus' => 'ino', 'allele' => 'pld', 'mode' => 'all', 'noIno' => true, 'ja' => 'パリッド', 'en' => 'Pallid'],
        // パリッドイノ: pld と ino を1つずつ持つオス（中間の色。出典の名前は Pallidino）
        ['locus' => 'ino', 'allele' => 'pld', 'mode' => 'het', 'ja' => 'パリッドイノ', 'en' => 'Pallidino'],
        ['locus' => 'fallow_pale', 'allele' => 'flp', 'mode' => 'all', 'eye' => 'red', 'ja' => 'ペールファロー', 'en' => 'Pale Fallow'],
        ['locus' => 'fallow_bronze', 'allele' => 'flb', 'mode' => 'all', 'eye' => 'red', 'ja' => 'ブロンズファロー', 'en' => 'Bronze Fallow'],
        ['locus' => 'dilute', 'allele' => 'dil', 'mode' => 'all', 'ja' => 'ダイリュート', 'en' => 'Dilute'],
        ['locus' => 'pied_rec', 'allele' => 'pi', 'mode' => 'all', 'ja' => 'レセッシブパイド', 'en' => 'Recessive Pied'],
        ['locus' => 'orangeface', 'allele' => 'of', 'mode' => 'all', 'ja' => 'オレンジフェイス', 'en' => 'Orangefaced',
         'parblueName' => ['ja' => 'イエローフェイス', 'en' => 'Yellowfaced']],
        ['locus' => 'edged', 'allele' => 'Ed', 'mode' => 'all', 'ja' => 'エッジド', 'en' => 'Edged'],
        // ペールヘッドも1因子（+ph）と2因子（phph）で見た目が違うので、どちらの名前にも因子の数を書く（以前は2因子がただの「ペールヘッド」で、1因子の個体に選ばれ、2因子として計算されていた）
        ['locus' => 'pale_headed', 'allele' => 'ph', 'mode' => 'all', 'ja' => 'DFペールヘッド', 'en' => 'DF Pale Headed'],
        ['locus' => 'pale_headed', 'allele' => 'ph', 'mode' => 'het', 'ja' => 'SFペールヘッド', 'en' => 'SF Pale Headed'],
    ];

    /**
     * 並んだ3座位の、二重組換えの確率。r12・r23 は隣どうし、r13 は両端の組換え率。
     * 3つの率は |r12 − r23| ≤ r13 ≤ r12 + r23 でなければ同時に成り立たない。外れた値を黙って丸めると、入れた率と違う率で計算する
     */
    public static function doubleRecombination(float $r12, float $r23, float $r13): float
    {
        if ($r13 > $r12 + $r23 + 1e-9 || $r13 < abs($r12 - $r23) - 1e-9) throw new DomainException("recombination rates cannot hold together: $r12, $r23, $r13");
        return max(0.0, ($r12 + $r23 - $r13) / 2);
    }

    /** 色名の基本色を決める INO の発現（ino アレルだけの遺伝子型） */
    private const COLOR_NAME_INO_ALLELE = 'ino';

    /**
     * 見た目のそろえ方（色の判定・色名・確信度が共通に使う）。座位 → [優位なアレル => 劣位のアレル]。
     * 現在は空。ino 座位の pld と ino の組（pldino、オスだけ）は、どちらかに見えるのではなく中間の色「パリッドイノ（Pallidino）」になる:
     * 通常のパリッドよりはっきり淡く、風切はずっと淡い（Van den Abeele 2016, Lovebirds Compendium pp.397–399）。
     * 以前は pld を優位として pldino をパリッドと同じ見た目にしていたが、出典と合わなかった。優性（type AD）はヘテロとホモが同じ見た目（別に扱う）。
     */
    private const ALLELE_DOMINANCE = [];

    /**
     * 不完全浸透（non-penetrance）が報告されている座位: 変異アレルを持つのに、見た目に出ない個体がいる。
     * 出典: Van den Abeele (2026) Principles of Avian Genetics for Aviculture, "Non-penetrance"・"Incomplete penetrance"
     *   （著者の例: グリーン × グリーンからドミナントパイドの子。検定交配で父が見た目に出ない SF ドミナントパイドと分かった。
     *     "Genetically pied birds may appear completely normal"）。証拠水準 C（頻度の数字は無い）。docs/evidence.md 7 節。
     * 頻度が分からないので、計算（確信度・事後確率）には入れない。家系図が矛盾したときの「ありうる説明」として知らせるだけに使う。
     */
    public const NON_PENETRANCE_REPORTED = ['pied_dom'];

    /**
     * 個体の記録（genotype）で、遺伝子型が分からない座位の一覧を入れる欄の名前。
     * この欄がある記録では、一覧に無い座位の値は確かめた遺伝子型（野生型を含む）。欄が無い記録（手で書いたファイル）は区別できない。
     */
    public const RECORD_UNKNOWN_LOCI = 'unknown_loci';

    /**
     * 個体の記録（genotype）で、相が不明な連鎖する組について、親・子の記録から推定した並べ方の確率を入れる欄の名前。
     * 形は [組 => [[染色体1, 染色体2, 確率], ...]]。交配計算と繁殖計画は、並べ方を等しい重みではなくこの確率で平均する。
     */
    public const RECORD_PHASE_WEIGHTS = 'phase_weights';

    /**
     * INO（SL ino）の発現に隠される座位。色の判定（署名）・見た目からの推定・家系推定の観察で、INO の個体ではこの座位を見た目から読まない。
     * 出典 Lovebirds Compendium（docs/evidence.md 2d 節。頁の画像で確認）:
     * - dark: p.389 "Combinations with dark factors are genetically possible but produce little or no visual differences"
     * - pied_dom: p.620 "a pied ino green cannot occur in principle because what is completely yellow cannot have yellow spots"
     * - pied_rec・dilute・fallow_pale・fallow_bronze・edged: p.388 "we can only see the yellow and red psittacine in the plumage" と、
     *   これらがユーメラニン変異であること（p.266）からの推論（直接の記述は無い。利用者の判断で隠す側に入れた、2026-12-07）
     * 見える座位（p.388–391・428・441）: parblue・orangeface・pale_headed・opaline・cinnamon。violet は記述が無く、ここに入れていない。
     */
    private const COLOR_LOCI_HIDDEN_BY_INO = ['dark', 'pied_dom', 'pied_rec', 'dilute', 'fallow_pale', 'fallow_bronze', 'edged'];

    /** 遺伝子型で INO（SL ino の見た目が ino だけ）が出ていれば、COLOR_LOCI_HIDDEN_BY_INO。出ていなければ空 */
    public static function lociHiddenByIno(array $genotype): array
    {
        $g = isset($genotype['ino']) ? self::canonicalGenotype('ino', (string)$genotype['ino']) : null;
        $form = $g === null ? null : (self::genotypeData()['loci']['ino']['genotypes'][$g]['phenoForm'] ?? null);
        return $form !== null && array_unique(self::splitGenotype('ino', $form) ?? []) === [self::COLOR_NAME_INO_ALLELE] ? self::COLOR_LOCI_HIDDEN_BY_INO : [];
    }

    /** INO 型の表示の優先順（健康評価の文言で、両親のうちより白い系統を示す） */
    private const INO_TYPE_PRIORITY = ['pure_white', 'creamino', 'creamino_seagreen', 'lutino'];

    /**
     * 色の署名（表現している座位の「座位=表現型の形」を LOCI の順に ; でつなぐ）。JS（birds.js）も同じ並べ方で作る。
     */
    private static function colorSignature(array $genotype, array $loci): string
    {
        $formOf = fn(string $locus) => $loci[$locus]['genotypes'][(string)($genotype[$locus] ?? '')]['phenoForm'] ?? null;
        // INO が発現していると（見た目が ino だけのとき）、COLOR_LOCI_HIDDEN_BY_INO の座位は色を変えない
        $inoForm = $formOf('ino');
        $inoExpressed = $inoForm !== null && array_unique(self::splitGenotype('ino', $inoForm) ?? []) === [self::COLOR_NAME_INO_ALLELE];
        $parts = [];
        foreach (array_keys(self::LOCI) as $locus) {
            if ($inoExpressed && in_array($locus, self::COLOR_LOCI_HIDDEN_BY_INO, true)) continue;
            $form = $formOf($locus);
            if ($form !== null) $parts[] = $locus . '=' . $form;
        }
        return implode(';', $parts);
    }

    /**
     * 国際名（ALBS の対照表の右列の書き方）の部品。この順に並べ、最後に濃さ（D / DD）と基本色を置く。
     * allele・mode の意味は COLOR_NAME_PARTS と同じ（見た目のアレルで判定）。ALBS の対照表に無い変異の名前の典拠:
     *   dilute: Van den Abeele, "Agapornis roseicollis: dilute versus pallid", BVA-International Journal 2014（ogvzw.org。
     *           BVA が国際名を導入したときに dilute を採用）
     *   bronze fallow / pale fallow: Van den Abeele, "Fallow mysteries", BVA-International magazine 2017（ogvzw.org。国際的な取り決めの区分名）
     *   recessive pied / pale headed: AGASSCOM Nomenclature GROUP 1 – Agapornis roseicollis（agasscom.org。他の3つも同じ名で載る）
     */
    private const INTL_NAME_PARTS = [
        ['locus' => 'opaline', 'allele' => 'op', 'mode' => 'all', 'name' => 'opaline'],
        ['locus' => 'pied_dom', 'allele' => 'Pi', 'mode' => 'any', 'name' => 'dominant pied'],
        ['locus' => 'pied_rec', 'allele' => 'pi', 'mode' => 'all', 'name' => 'recessive pied'],
        ['locus' => 'cinnamon', 'allele' => 'cin', 'mode' => 'all', 'name' => 'cinnamon'],
        ['locus' => 'ino', 'allele' => 'pld', 'mode' => 'all', 'name' => 'pallid'],
        ['locus' => 'ino', 'allele' => 'pld', 'mode' => 'het', 'name' => 'pallidino'],
        ['locus' => 'ino', 'allele' => 'ino', 'mode' => 'all', 'name' => 'ino'],
        ['locus' => 'fallow_pale', 'allele' => 'flp', 'mode' => 'all', 'name' => 'pale fallow'],
        ['locus' => 'fallow_bronze', 'allele' => 'flb', 'mode' => 'all', 'name' => 'bronze fallow'],
        ['locus' => 'dilute', 'allele' => 'dil', 'mode' => 'all', 'name' => 'dilute'],
        ['locus' => 'pale_headed', 'allele' => 'ph', 'mode' => 'het', 'name' => 'SF pale headed'],
        ['locus' => 'pale_headed', 'allele' => 'ph', 'mode' => 'all', 'name' => 'DF pale headed'],
        // 出典は1因子を SF violet、2因子を DF violet と書く（Van den Abeele 2016, Lovebirds Compendium pp.555–559: "SF violet green"・"DF violet green"・"SF violet D turquoise"）
        ['locus' => 'violet', 'allele' => 'V', 'mode' => 'het', 'name' => 'SF violet'],
        ['locus' => 'violet', 'allele' => 'V', 'mode' => 'all', 'name' => 'DF violet'],
        ['locus' => 'orangeface', 'allele' => 'of', 'mode' => 'all', 'name' => 'orange face'],
        ['locus' => 'edged', 'allele' => 'Ed', 'mode' => 'all', 'name' => 'marbled'],
    ];
    /** 国際名の基本色（パーブルーの見た目 → 名前）と濃さ（ダークの見た目 → 前置き） */
    private const INTL_BASE_NAMES = ['++' => 'green', 'aqaq' => 'aqua', 'tqtq' => 'turquoise', 'tqaq' => 'AquaTurquoise'];
    private const INTL_DARK_NAMES = ['Dd' => 'D', 'DD' => 'DD'];

    /**
     * 遺伝子型の国際名（例: "opaline cinnamon D aqua"、"cinnamon ino green"）。画面には出さず、名前が見た目と1対1であることの検査に使う。
     * 見た目（phenoForm）で判定するので、スプリットは名前に出ない。INO の発現時は濃さを付けない。
     */
    public static function internationalName(array $genotype): string
    {
        $loci = self::genotypeData()['loci'];
        $look = function (string $l) use ($genotype, $loci): array {
            $i = $loci[$l]['genotypes'][self::canonicalGenotype($l, (string)($genotype[$l] ?? self::wildGenotype($l)))] ?? null;
            if ($i === null || $i['phenoForm'] === null) return [];
            return $loci[$l]['genotypes'][$i['phenoForm']]['alleles'] ?? [];
        };
        $parts = [];
        $hidden = self::lociHiddenByIno($genotype);   // INO に隠される座位は名前に出さない
        foreach (self::INTL_NAME_PARTS as $p) {
            if (in_array($p['locus'], $hidden, true)) continue;
            $al = $look($p['locus']);
            $hits = count(array_filter($al, fn($a) => $a === $p['allele']));
            // match 式は PHP 8.0 からなので使わない（README の要件は PHP 7.4 以上）
            $mode = $p['mode'];
            $hit = $mode === 'any' ? $hits > 0 : ($mode === 'het' ? ($hits > 0 && $hits < count($al)) : $hits === count($al));
            if ($al && $hit) $parts[] = $p['name'];
        }
        $inoExpressed = in_array('ino', $parts, true);
        $dark = $look('dark');
        $darkForm = $dark ? (self::genotypeData()['loci']['dark']['byAlleles'][implode('|', (function ($a) { sort($a); return $a; })($dark))] ?? null) : null;
        if (!$inoExpressed && $darkForm !== null && isset(self::INTL_DARK_NAMES[$darkForm])) $parts[] = self::INTL_DARK_NAMES[$darkForm];
        $pb = $look('parblue');
        $pbForm = $pb ? (self::genotypeData()['loci']['parblue']['byAlleles'][implode('|', (function ($a) { sort($a); return $a; })($pb))] ?? null) : null;
        $parts[] = self::INTL_BASE_NAMES[$pbForm ?? self::wildGenotype('parblue')] ?? self::INTL_BASE_NAMES[self::wildGenotype('parblue')];
        return implode(' ', $parts);
    }

    /**
     * 色の ALBS 区分（ALBS_PEACHFACED_CLASSES の区分名）。'albs' が null の色、区分に当たらない色は null（AOC）。
     * 'albs' の名前と区分名を、語の集合で照合する（Medium / Dark は「Medium and Dark 〜」か「〜 - All」の区分に入る）。
     */
    public static function albsClass(string $colorKey): ?string
    {
        $name = self::COLOR_DEFINITIONS[$colorKey]['albs'] ?? null;
        if ($name === null) return null;
        $norm = function (string $n): array {
            $n = strtolower(str_replace(['Orangfaced', '( True )'], ['Orangefaced', '(True)'], $n));
            $all = (bool)preg_match('/\s-\s*all$/', $n);
            $n = preg_replace('/\s-\s*all$/', '', $n);
            $w = preg_split('/\s+/', trim($n));
            $md = in_array('medium', $w, true) || in_array('dark', $w, true);
            $core = array_values(array_diff($w, ['medium', 'and', 'dark']));
            sort($core);
            return [implode(' ', $core), $md, $all];
        };
        [$core, $md] = $norm($name);
        foreach (self::ALBS_PEACHFACED_CLASSES as $list) {
            foreach ($list as $c) {
                if (str_starts_with($c, 'AOC') || str_starts_with($c, 'Heavy') || str_contains($c, 'Dark-Eyed')) continue;
                [$cc, $cmd, $all] = $norm($c);
                // 「Pied Opaline Blue - All」の Blue は青系の系列（Par-Blue など）を指す
                if ($c === 'Pied Opaline Blue - All') {
                    $w = array_diff(explode(' ', $core), ['whitefaced', 'seagreen']);
                    sort($w);
                    if (implode(' ', $w) === 'opaline par-blue pied') return $c;
                    continue;
                }
                if ($cc !== $core) continue;
                if ($md ? ($cmd || $all) : !$cmd) return $c;
            }
        }
        return null;
    }

    /** 遺伝子型の色の署名（座位ごとの見た目）。genotypeData の colorKey.bySignature を引く鍵 */
    public static function genotypeSignature(array $genotype): string
    {
        return self::colorSignature($genotype, self::genotypeData()['loci']);
    }

    /**
     * 座位ごとの正規の遺伝子型（GENOTYPE_OPTIONS が正本）
     * @return array{male: string[], female: string[]}
     */
    public static function canonicalGenotypes(string $locusKey): array
    {
        $opt = self::GENOTYPE_OPTIONS[$locusKey] ?? [];
        $pick = fn($list) => array_map(fn($o) => (string)$o[0], $list ?? []);
        if (isset($opt['male'])) return ['male' => $pick($opt['male']), 'female' => $pick($opt['female'] ?? [])];
        $all = $pick($opt['options'] ?? []);
        return ['male' => $all, 'female' => $all];
    }

    /** 座位の野生型の遺伝子型（オス/メス） */
    public static function wildGenotype(string $locusKey, string $sex = 'male'): string
    {
        $w = self::wildAllele($locusKey) ?? '+';
        $sl = (bool)(self::LOCI[$locusKey]['sex_linked'] ?? false);
        return ($sl && $sex === 'female') ? $w . 'W' : $w . $w;
    }

    /** 遺伝子型を正規の表記にそろえる（例: ino+ → +ino、eded → EdEd）。解析できなければそのまま返す。 */
    public static function canonicalGenotype(string $locusKey, string $genotype): string
    {
        return self::genotypeData()['loci'][$locusKey]['genotypes'][$genotype]['canonical'] ?? $genotype;
    }

    /**
     * JS が遺伝の事実を引くための表（index.php が GENOTYPE_DATA として注入。JS 側の引き出しは genodata.js）
     *
     * - loci[座位]: sexLinked / wild{male,female} / genotypes[表記] / byAlleles[アレルの組]
     *     genotypes[表記] = {canonical, alleles, mutant, dose, wild, expressed, hemi, phenoForm}
     *     表記は正規形に加えて、並び順違い（ino+）と旧表記（eded）も引けるようにする
     * - byColor[色][性別]: 色の定義の遺伝子型（伴性メスはヘミ接合に変換）
     * - plannerSlrKeys: 繁殖計画の伴性キー → 座位
     * - inoTypes: [[パーブルーの遺伝子型, INO 色キー], ...]（表示の優先順）
     * - colorKey: 見た目の署名 → 色キーの表（bySignature）と、INO に隠される座位（hiddenByIno）
     * - darknessByDark: ダーク因子の遺伝子型 → 濃さ欄の値
     */
    public static function genotypeData(): array
    {
        static $cache = null;
        if ($cache !== null) return $cache;

        $loci = [];
        foreach (self::LOCI as $key => $cfg) {
            $names = array_map('strval', array_keys($cfg['alleles'] ?? []));
            $wild = self::wildAllele($key) ?? '+';
            $sl = (bool)($cfg['sex_linked'] ?? false);
            $canon = self::canonicalGenotypes($key);
            $sortKey = function (array $al): string { sort($al); return implode('|', $al) . (count($al) === 1 ? '|W' : ''); };
            $byAlleles = [];
            foreach (array_merge($canon['male'], $canon['female']) as $g) {
                $al = self::splitGenotype($key, $g);
                if ($al !== null) $byAlleles[$sortKey($al)] = $g;
            }
            $info = function (array $al) use ($key, $wild, $byAlleles, $sortKey): array {
                $canonical = $byAlleles[$sortKey($al)] ?? implode('', $al) . (count($al) === 1 ? 'W' : '');
                $calleles = self::splitGenotype($key, $canonical) ?? $al;
                $mutant = array_values(array_filter($calleles, fn($a) => $a !== $wild));
                $hemi = (count($calleles) === 2 && $calleles[0] === $calleles[1] && $calleles[0] !== $wild)
                    ? ($byAlleles[$sortKey([$calleles[0]])] ?? null) : null;
                $expressed = self::isExpressedAlleles($key, $calleles);
                // 表現型の形（見た目）: 表現している遺伝子型を、同じ見た目の代表（色の定義の書き方）にそろえたもの。
                // 伴性メスの aW は aa、優位なアレルがあれば劣位のアレルを置き換え（ALLELE_DOMINANCE。現在は該当なし）、優性はヘテロの形（PiPi → Pi+）
                $phenoForm = null;
                if ($expressed) {
                    $look = count($calleles) === 1 ? [$calleles[0], $calleles[0]] : $calleles;
                    foreach (self::ALLELE_DOMINANCE[$key] ?? [] as $dom => $rec) {
                        if (in_array($dom, $look, true)) $look = array_map(fn($a) => $a === $rec ? $dom : $a, $look);
                    }
                    if ((self::LOCI[$key]['type'] ?? '') === 'AD') {
                        $mut = current(array_filter($look, fn($a) => $a !== $wild));
                        $look = [$wild, $mut];
                    }
                    $phenoForm = $byAlleles[$sortKey($look)] ?? $canonical;
                }
                return [
                    'canonical' => $canonical,
                    'alleles' => $calleles,
                    'mutant' => $mutant,
                    'dose' => count($mutant),
                    'wild' => count($mutant) === 0,
                    'expressed' => $expressed,
                    'hemi' => $hemi,
                    'phenoForm' => $phenoForm,
                ];
            };
            $genotypes = [];
            foreach ($names as $a) {
                foreach ($names as $b) $genotypes[$a . $b] = $info([$a, $b]);
                if ($sl) $genotypes[$a . 'W'] = $info([$a]);
            }
            // 旧表記（小文字の ed など）も正規形に引けるようにする。大文字と小文字が混ざった形（Eded・edEd）も splitGenotype は
            // 読めるので、大文字の綴り（Ed）を1つずつ小文字にした形をすべて別名にする（以前は全部小文字の形だけで、Eded を交配計算が受け付けなかった）
            foreach (array_keys($genotypes) as $g) {
                $aliases = [strtolower($g)];
                if (preg_match_all('/[A-Z][a-z]*/', $g, $caps, PREG_OFFSET_CAPTURE) && count($caps[0]) <= 3) {
                    for ($mask = 1; $mask < (1 << count($caps[0])); $mask++) {
                        $v = $g;
                        foreach ($caps[0] as $i => [$tok, $pos]) if ($mask & (1 << $i)) $v = substr_replace($v, strtolower($tok), $pos, strlen($tok));
                        $aliases[] = $v;
                    }
                }
                foreach (array_unique($aliases) as $alias) {
                    if ($alias !== $g && !isset($genotypes[$alias]) && self::splitGenotype($key, $alias) !== null) {
                        $genotypes[$alias] = $genotypes[$g];
                    }
                }
            }
            $loci[$key] = [
                'sexLinked' => $sl,
                'wild' => ['male' => self::wildGenotype($key, 'male'), 'female' => self::wildGenotype($key, 'female')],
                'genotypes' => $genotypes,
                'byAlleles' => $byAlleles,
            ];
        }

        // 色ごとの遺伝子型（伴性メスはヘミ接合）
        $byColor = [];
        foreach (self::COLOR_DEFINITIONS as $color => $def) {
            $male = $def['genotype'] ?? [];
            $female = $male;
            foreach ($male as $l => $g) {
                if (!empty($loci[$l]['sexLinked'])) {
                    $female[$l] = $loci[$l]['genotypes'][$g]['hemi'] ?? $loci[$l]['wild']['female'];
                    if (!empty($loci[$l]['genotypes'][$g]['wild'])) $female[$l] = $loci[$l]['wild']['female'];
                }
            }
            $byColor[$color] = ['male' => $male, 'female' => $female];
        }

        // INO 型（パーブルー → INO 色）と、色キーの組み立て規則（COLOR_DEFINITIONS から導く）
        $inoByParblue = []; $baseByParblue = []; $darkByParblue = []; $cinnamonInoByParblue = [];
        foreach (self::COLOR_DEFINITIONS as $color => $def) {
            $g = $def['genotype'] ?? [];
            $keys = array_keys($g); sort($keys);
            $pb = $g['parblue'] ?? null;
            if ($pb === null) continue;
            if ($keys === ['ino', 'parblue'] && ($loci['ino']['genotypes'][$g['ino']]['mutant'] ?? []) === ['ino', 'ino']) {
                $inoByParblue[$pb] = (string)$color;
            }
            // シナモンイノ（cinnamon + ino）: INO の発現時にシナモンも出ていれば、基本色はこの色の名前
            if ($keys === ['cinnamon', 'ino', 'parblue'] && ($loci['ino']['genotypes'][$g['ino']]['mutant'] ?? []) === ['ino', 'ino']
                && ($loci['cinnamon']['genotypes'][$g['cinnamon']]['expressed'] ?? false)) {
                $cinnamonInoByParblue[$pb] = (string)$color;
            }
            if ($keys === ['dark', 'parblue']) {
                $dose = $loci['dark']['genotypes'][$g['dark']]['dose'] ?? null;
                if ($dose === 0) $baseByParblue[$pb] = (string)$color;
                elseif ($dose !== null) $darkByParblue[$pb][$g['dark']] = (string)$color;
            }
        }
        $inoTypes = [];
        foreach (self::INO_TYPE_PRIORITY as $color) {
            $pb = array_search($color, $inoByParblue, true);
            if ($pb !== false) $inoTypes[] = [$pb, $color];
        }
        // 定義に無い組み合わせの色名の規則（部品は COLOR_NAME_PARTS、基本色の名前は COLOR_DEFINITIONS から）
        // 見た目（phenoForm）のアレルで判定する（PiPi は Pi+ と同じ）。表現していない遺伝子型（スプリット）は名前に出さない
        $withAllele = function (string $l, string $allele, string $mode) use ($loci): array {
            return array_values(array_keys(array_filter($loci[$l]['genotypes'], function ($i, $g) use ($allele, $mode, $l, $loci) {
                if ($i['canonical'] !== $g || !$i['expressed']) return false;
                $look = $i['phenoForm'] !== null ? ($loci[$l]['genotypes'][$i['phenoForm']]['alleles'] ?? $i['alleles']) : $i['alleles'];
                $hits = count(array_filter($look, fn($a) => $a === $allele));
                if ($mode === 'het') return $hits > 0 && $hits < count($look);
                return $mode === 'any' ? $hits > 0 : $hits === count($look);
            }, ARRAY_FILTER_USE_BOTH)));
        };
        $nameOf = fn(string $color) => ['ja' => self::COLOR_DEFINITIONS[$color]['ja'], 'en' => self::COLOR_DEFINITIONS[$color]['en']];
        $parts = [];
        foreach (self::COLOR_NAME_PARTS as $part) {
            $parts[] = [
                'locus' => $part['locus'],
                'genotypes' => $withAllele($part['locus'], $part['allele'], $part['mode']),
                // INO に隠される座位（COLOR_LOCI_HIDDEN_BY_INO）の名前も、INO の発現時は付けない（見た目に出ないので）
                'noIno' => ($part['noIno'] ?? false) || in_array($part['locus'], self::COLOR_LOCI_HIDDEN_BY_INO, true),
                'eye' => $part['eye'] ?? null,
                'name' => ['ja' => $part['ja'], 'en' => $part['en']],
                'parblueName' => $part['parblueName'] ?? null,
            ];
        }
        $baseNames = [];
        foreach ($baseByParblue as $pb => $color) {
            $baseNames[$pb][self::wildGenotype('dark')] = $nameOf($color);
            foreach ($darkByParblue[$pb] ?? [] as $dg => $dc) $baseNames[$pb][$dg] = $nameOf($dc);
        }
        $wildParblue = self::wildGenotype('parblue');
        $colorName = [
            'parts' => $parts,
            'inoGenotypes' => $withAllele('ino', self::COLOR_NAME_INO_ALLELE, 'all'),
            'inoNames' => array_map($nameOf, $inoByParblue),
            'inoDefault' => $nameOf($inoByParblue[$wildParblue]),
            'cinnamonInoGenotypes' => $withAllele('cinnamon', 'cin', 'all'),
            'cinnamonInoNames' => array_map($nameOf, $cinnamonInoByParblue),
            'baseNames' => $baseNames,
            'baseDefault' => $nameOf($baseByParblue[$wildParblue]),
            'wildParblue' => $wildParblue,
            'wildDark' => self::wildGenotype('dark'),
            'eyeDefault' => 'black',
            'eyeIno' => 'red',
        ];

        $darknessByDark = [self::wildGenotype('dark') => 'none'] + array_flip(self::DARKNESS_TO_DARK);

        // 色の署名 → 色キー（定義済みの色を遺伝子型から引く。署名は表現している座位の「座位=表現型の形」を LOCI の順に並べたもの）
        $colorBySignature = [];
        foreach (self::COLOR_DEFINITIONS as $color => $def) {
            $sig = self::colorSignature($def['genotype'] ?? [], $loci);
            if (!isset($colorBySignature[$sig])) $colorBySignature[$sig] = (string)$color;
        }

        $cache = [
            'loci' => $loci,
            'byColor' => $byColor,
            // 祖先の位置（親 → 祖父母 → 曾祖父母の順。家系図・血統欄・登録画面・繁殖計画が使う）
            'ancestors' => array_merge(['sire', 'dam'], ...array_values(self::PEDIGREE_PARENTS)),
            'eyes' => self::EYE_COLOURS,
            'plannerSlrKeys' => self::PLANNER_SLR_KEYS,
            'inoTypes' => $inoTypes,
            'colorKey' => [
                'bySignature' => $colorBySignature,
                // 署名の作り方: INO が発現していると（ino の見た目が inoGenotypes）、hiddenByIno の座位を署名に入れない
                'hiddenByIno' => self::COLOR_LOCI_HIDDEN_BY_INO,
            ],
            'colorName' => $colorName,
            // 連鎖する組 → 座位（LINKAGE_GROUPS の順）と、登録画面の欄のキー → 座位（UI_GENOTYPE_LOCI）
            'linkageGroups' => array_map(fn($g) => $g['loci'], self::LINKAGE_GROUPS),
            'uiKeys' => array_column(self::UI_GENOTYPE_LOCI, 'source', 'key'),
            'darknessByDark' => $darknessByDark,
            'health' => self::HEALTH_RULES,
            'recordUnknownLoci' => self::RECORD_UNKNOWN_LOCI,
            'maxOffspring' => self::MAX_OFFSPRING,
            'recordPhaseWeights' => self::RECORD_PHASE_WEIGHTS,
        ];
        // 羽色名 → もう一方の読み方のダーク・バイオレット（violetLookalike。登録画面の羽色の照合が、両方の読み方を受け付けるため）。
        // violetLookalike は genotypeData を引くので、表を作り終えてから足す
        $cache['colourLookalikes'] = [];
        foreach (array_keys(self::COLOR_DEFINITIONS) as $color) {
            $alt = self::violetLookalike(['baseColor' => (string)$color]);
            if ($alt !== null) $cache['colourLookalikes'][(string)$color] = $alt;
        }
        return $cache;
    }

    /**
     * 座位の野生型アレル（LOCI でコード 0 のアレル）
     */
    public static function wildAllele(string $locusKey): ?string
    {
        $key = array_search(0, self::LOCI[$locusKey]['alleles'] ?? [], true);
        return $key === false ? null : (string)$key;
    }

    /** 事前分布を変えたとき、一番の候補の確率がこのポイントより大きく動けば「家系図だけでは決まらない」と印を付ける */
    public const PRIOR_SENSITIVE_POINTS = 10.0;

    /** 「変異はまれ」としたときのアレルの頻度（野生型 90%、残りを変異のアレルで等分）。答えが頻度の仮定で変わるかを調べるためだけに使う @return array<string, float> */
    public static function rareAlleleFrequencies(string $locusKey): array
    {
        $names = array_map('strval', array_keys(self::LOCI[$locusKey]['alleles'])); $wild = self::wildAllele($locusKey);
        return array_combine($names, array_map(fn($a) => $a === $wild ? 0.9 : 0.1 / max(1, count($names) - 1), $names));
    }

    /**
     * アレルの組が表現型に現れるか
     * 優性（AD/AID）は変異アレルが1つでもあれば、劣性は全アレルが変異のとき表現する。
     * 伴性のメス（ヘミ接合）は1アレルで判定する。
     */
    public static function isExpressedAlleles(string $locusKey, array $alleles): bool
    {
        if (!$alleles) return false;
        $wild = self::wildAllele($locusKey);
        $type = self::LOCI[$locusKey]['type'] ?? 'AR';
        $mutant = array_filter($alleles, fn($a) => $a !== $wild);
        if (AgapornisLoci::isDominant($type)) {
            return count($mutant) > 0;
        }
        return count($mutant) === count($alleles);
    }

    /**
     * INDEPENDENT_LOCI - 独立遺伝座位（v7.0 SSOT）
     *
     * 連鎖グループに属さず、独立分離する座位。
     * v6.8以前と同じ計算方法を維持。
     */
    public const INDEPENDENT_LOCI = [
        'violet',
        'fallow_pale',
        'fallow_bronze',
        'pied_dom',
        'pied_rec',
        'dilute',
        'edged',
        'orangeface',
        'pale_headed',
    ];

    /**
     * HEALTH_RULES - 健康と近交の規則（PairEvaluator・BreedingPlan と、画面の説明が引く genotypeData()['health']）
     *
     * - inbreeding: 近交係数の区切り。critical 以上は禁止（親子・全兄弟）、high 以上は計画では禁止（半兄弟・祖父母と孫）、moderate 以上は注意（いとこ）
     * - lineages[系統]: 両親とも genes（座位 → アレル）のどれかを持つ系統の、近親交配の世代の上限。
     *     limit を超えたら over（交配を認めないので、どの系統も critical）、limit ちょうどなら at の重さ
     * - general: 系統によらない世代の上限
     * - doubleFactor: 両親ともこの因子の数なら注意する座位
     * - manySplits: 両親とも、隠れた変異のある座位がこの数以上なら注意
     * 上限の数字に、出典の記録は無い（ダーク2因子どうしを避けることだけは Lovebirds Compendium による）
     */
    public const HEALTH_RULES = [
        'inbreeding' => ['critical' => 0.25, 'high' => 0.125, 'moderate' => 0.0625],
        'lineages' => [
            'ino' => ['name' => ['ja' => 'INO', 'en' => 'INO'], 'limit' => 2, 'genes' => ['ino' => ['ino']], 'over' => 'critical', 'at' => 'high'],
            'pallid' => ['name' => ['ja' => 'パリッド', 'en' => 'Pallid'], 'limit' => 2, 'genes' => ['ino' => ['pld']], 'over' => 'critical', 'at' => 'high'],
            'fallow' => ['name' => ['ja' => 'ファロー', 'en' => 'Fallow'], 'limit' => 2, 'genes' => ['fallow_pale' => ['flp'], 'fallow_bronze' => ['flb']], 'over' => 'critical', 'at' => 'moderate'],
        ],
        'general' => ['limit' => 4, 'at' => 'low'],
        'doubleFactor' => ['locus' => 'dark', 'dose' => 2, 'at' => 'moderate'],
        'manySplits' => ['count' => 3, 'at' => 'moderate'],
    ];

    /**
     * MARKET_AVAILABILITY - 市場での入手性分類（v7.0 SSOT）
     *
     * PathFinderで使用。祖となる発現個体の入手難易度を定義。
     *
     * 分類:
     * - 'easy': 容易に入手可能（一般的なブリーダーで常時入手可）
     * - 'normal': 普通（専門ブリーダーで入手可、やや待ち時間あり）
     * - 'difficult': 困難（希少、高価、入手に時間を要する）
     * 表に無い変異（ドミナントパイド・レセッシブパイド・オレンジフェイス・ペールヘッド）は「不明」として画面に出す。資料なしに区分を足さない。
     * この表の区分そのものにも、出典・地域・調査時点の記録が無い（目安。遺伝の計算には使わない）
     *
     * キー: 座位または変異を特定するキー
     *   - 基本: 座位名（例: 'ino', 'opaline'）
     *   - ダーク: 'dark_sf'（SF）, 'dark_df'（DF）で区別
     *   - パーブルー: 'parblue_aq'（アクア）, 'parblue_tq'（ターコイズ）で区別
     */
    public const MARKET_AVAILABILITY = [
        // 容易 (easy) - 市場で常時入手可能
        'green' => 'easy',           // グリーン（野生型）
        'ino' => 'easy',             // ルチノー
        'opaline' => 'easy',         // オパーリン
        'parblue_tq' => 'easy',      // ターコイズ
        'parblue_aq' => 'easy',      // アクア
        'dark_sf' => 'easy',         // ダークグリーン（SF）
        'cinnamon' => 'easy',        // シナモン

        // 普通 (normal) - 専門店で入手可能
        'pallid' => 'normal',        // パリッド
        'dark_df' => 'normal',       // オリーブ（DF）
        'parblue_sg' => 'normal',    // シーグリーン（aq/tq）

        // 困難 (difficult) - 希少、入手に時間を要する
        'violet' => 'difficult',     // バイオレット
        'fallow_pale' => 'difficult',    // ペールファロー
        'fallow_bronze' => 'difficult',  // ブロンズファロー
        'dilute' => 'difficult',     // ダイリュート
        'edged' => 'difficult',      // エッジド
    ];

    /**
     * ALBS（African Love Bird Society）の Peachfaced の出陳区分（2016 Show Classifications, Section 5〜13。区分名は原文どおり）。
     * 出典: https://africanlovebirdsociety.org/new-page →「2016-Classifications-One-Division」。
     * 同サイトの国際名との対照表（2019-08-05 作成の PDF）も同じ区分名。区分に無い色は各区分の AOC（Any Other Color）に入る。
     * 色の定義の 'albs' は、ここに区分がある色だけが持つ（無い色は null。albsClass() と internationalName() を参照）。
     */
    public const ALBS_PEACHFACED_CLASSES = [
        'Green Peachfaced' => [
            'Green',
            'Medium and Dark Green',
            'Orangefaced Green',
            'Orangefaced Medium and Dark Green',
            'Violet Green - All',
            'Edged Dilute Green - All',
            'Orangefaced Edged Dilute Green - All',
            'Lutino',
            'Orangefaced Lutino',
            'AOC Green Peachfaced',
        ],
        'Blue Peachfaced' => [
            'Par-Blue',
            'Medium and Dark Par-Blue',
            'Blue (True)',
            'Medium and Dark Blue (True)',
            'Whitefaced Par-Blue',
            'Medium and Dark Whitefaced Par-Blue',
            'Seagreen Par-Blue - All',
            'Yellowfaced Par-Blue - All',
            'Edged Dilute Par-Blue - All',
            'Whitefaced Edged Dilute Par-Blue - All',
            'Edged Dilute Blue (True) - All',
            'Creamino Par-Blue',
            'Whitefaced Par-Blue Creamino',
            'Seagreen Par-Blue Creamino',
            'Albino (True)',
            'AOC Blue Peachfaced',
        ],
        'Green Pied Peachfaced' => [
            'Pied Green',
            'Pied Medium and Dark Green',
            'Pied Orangefaced Green - All',
            'Heavy Pied Green',
            'Heavy Pied Medium and Dark Green',
            'Heavy Pied Orangefaced Green - All',
            'Pied Violet Green - All',
            'Pied American Cinnamon Green - All',
            'Pied Australian Cinnamon Green - All',
            'Dark-Eyed Clear Yellow (> 90 % Yellow)',
            'Orangefaced Dark-Eyed Clear Yellow (> 90 % Yellow)',
            'Pied Edged Dilute Green - All',
            'Pied Opaline Green - All',
            'AOC Green Pied Peachfaced',
        ],
        'Blue Pied Peachfaced' => [
            'Pied Par-Blue',
            'Pied Medium and Dark Par-Blue',
            'Pied Blue (True) - All',
            'Pied Whitefaced Par-Blue - All',
            'Pied Seagreen Par-Blue - All',
            'Heavy Pied Par-Blue',
            'Heavy Pied Medium and Dark Par-Blue',
            'Heavy Pied Whitefaced Par-Blue - All',
            'Heavy Pied Seagreen Par-Blue - All',
            'Pied Yellowfaced Par-Blue - All',
            'Pied Violet Par-Blue - All',
            'Pied Violet Blue (True) - All',
            'Pied American Cinnamon Par-Blue - All',
            'Pied American Cinnamon Blue (True) - All',
            'Pied Australian Cinnamon Par-Blue - All',
            'Pied Australian Cinnamon Blue (True) - All',
            'Dark-Eyed Clear Par-Blue ( >90% Cream ) - All',
            'Dark-Eyed Clear Blue (True) ( >90% Clear ) - All',
            'Pied Edged Dilute Par-Blue - All',
            'Pied Edged Dilute Blue (True) - All',
            'Pied Opaline Blue - All',
            'AOC Blue Pied Peachfaced',
        ],
        'American Cinnamon Peachfaced' => [
            'American Cinnamon Green',
            'American Cinnamon Medium and Dark Green',
            'American Cinnamon Orangefaced Green - All',
            'American Cinnamon Violet Green - All',
            'American Cinnamon Par-Blue',
            'American Cinnamon Medium and Dark Par-Blue',
            'American Cinnamon Blue (True) - All',
            'American Cinnamon Whitefaced Par-Blue - All',
            'American Cinnamon Seagreen Par-Blue - All',
            'American Cinnamon Yellowfaced Par-Blue - All',
            'American Cinnamon Violet Par-Blue - All',
            'American Cinnamon Violet Blue ( True ) - All',
            'AOC American Cinnamon Peachfaced',
        ],
        'Australian Cinnamon Peachfaced' => [
            'Australian Cinnamon Green',
            'Australian Cinnamon Medium and Dark Green',
            'Australian Cinnamon Orangefaced Green - All',
            'Australian Cinnamon Violet Green - All',
            'Australian Cinnamon Par-Blue',
            'Australian Cinnamon Medium and Dark Par-Blue',
            'Australian Cinnamon Blue (True) - All',
            'Australian Cinnamon Whitefaced Par-Blue - All',
            'Australian Cinnamon Seagreen Par-Blue - All',
            'Australian Cinnamon Yellowfaced Par-Blue - All',
            'Australian Cinnamon Violet Par-Blue - All',
            'Australian Cinnamon Violet Blue (True) - All',
            'AOC Australian Cinnamon Peachfaced',
        ],
        'Violet Blue Peachfaced' => [
            'Violet Par-Blue - All',
            'Violet Blue ( True ) - All',
            'Violet Whitefaced Par-Blue',
            'Violet Whitefaced Medium and Dark Par-Blue',
            'Violet Seagreen Par-Blue - All',
            'Violet Yellowfaced Par-Blue - All',
            'Violet Yellowfaced Seagreen Par-Blue - All',
            'Violet Edged Dilute Par-Blue - All',
            'Violet Edged Dilute Blue (True) - All',
            'Violet Seagreen Par-Blue Edged Dilute - All',
            'Violet Whitefaced Par-Blue Edged Dilute - All',
            'AOC Violet Blue Peachfaced',
        ],
        'Green Opaline Peachfaced' => [
            'Opaline Green',
            'Opaline Medium and Dark Green',
            'Opaline Orangfaced Green',
            'Opaline Orangefaced Medium and Dark Green',
            'Opaline Violet Green - All',
            'Opaline Edged Dilute Green - All',
            'Opaline Lutino',
            'Opaline Orangefaced Lutino',
            'Opaline American Cinnamon Green - All',
            'Opaline American Cinnamon Orangefaced Green - All',
            'Opaline Australian Cinnamon Green - All',
            'Opaline Australian Cinnamon Orangefaced Green - All',
            'AOC Green Opaline Peachfaced',
        ],
        'Blue Opaline Peachfaced' => [
            'Opaline Par-Blue',
            'Opaline Medium and Dark Par-Blue',
            'Opaline Blue (True)',
            'Opaline Medium and Dark Blue (True)',
            'Opaline Whitefaced Par-Blue',
            'Opaline Medium and Dark Whitefaced Par-Blue',
            'Opaline Seagreen Par-Blue - All',
            'Opaline Yellowfaced Par-Blue - All',
            'Opaline Yellowfaced Seagreen Par-Blue - All',
            'Opaline Edged Dilute Par-Blue - All',
            'Opaline Whitefaced Edged Dilute Par-Blue - All',
            'Opaline Edged Dilute Blue (True) - All',
            'Opaline Creamino',
            'Opaline Whitefaced Par-Blue Creamino',
            'Opaline Seagreen Par-Blue Creamino',
            'Opaline Violet Par-Blue - All',
            'Opaline Violet Blue (True) - All',
            'Opaline American Cinnamon Par-Blue - All',
            'Opaline American Cinnamon Blue (True) - All',
            'Opaline Australian Cinnamon Par-Blue - All',
            'Opaline Australian Cinnamon Blue (True) - All',
            'AOC Blue Opaline Peachfaced',
        ],
    ];

    public const COLOR_DEFINITIONS = [
        // 基底色（12色）
        'green'=>['ja'=>'グリーン','en'=>'Green','albs'=>'Green','genotype'=>['parblue'=>'++','dark'=>'dd'],'eye'=>'black','category'=>'green'],
        'darkgreen'=>['ja'=>'ダークグリーン','en'=>'Dark Green','albs'=>'Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd'],'eye'=>'black','category'=>'green'],
        'olive'=>['ja'=>'オリーブ','en'=>'Olive','albs'=>'Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD'],'eye'=>'black','category'=>'green'],
        'aqua'=>['ja'=>'アクア','en'=>'Aqua','albs'=>'Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd'],'eye'=>'black','category'=>'aqua'],
        'aqua_dark'=>['ja'=>'アクアダーク','en'=>'Aqua Dark','albs'=>'Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd'],'eye'=>'black','category'=>'aqua'],
        'aqua_olive'=>['ja'=>'アクアオリーブ','en'=>'Aqua Olive','albs'=>'Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD'],'eye'=>'black','category'=>'aqua'],
        'turquoise'=>['ja'=>'ターコイズ','en'=>'Turquoise','albs'=>'Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'dd'],'eye'=>'black','category'=>'turquoise'],
        'turquoise_dark'=>['ja'=>'ターコイズダーク','en'=>'Turquoise Dark','albs'=>'Medium Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'Dd'],'eye'=>'black','category'=>'turquoise'],
        'turquoise_olive'=>['ja'=>'ターコイズオリーブ','en'=>'Turquoise Olive','albs'=>'Dark Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'DD'],'eye'=>'black','category'=>'turquoise'],
        'seagreen'=>['ja'=>'シーグリーン','en'=>'Seagreen','albs'=>'Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'dd'],'eye'=>'black','category'=>'seagreen'],
        'seagreen_dark'=>['ja'=>'シーグリーンダーク','en'=>'Seagreen Dark','albs'=>'Medium Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'Dd'],'eye'=>'black','category'=>'seagreen'],
        'seagreen_olive'=>['ja'=>'シーグリーンオリーブ','en'=>'Seagreen Olive','albs'=>'Dark Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'DD'],'eye'=>'black','category'=>'seagreen'],
        // INO（4色）
        'lutino'=>['ja'=>'ルチノー','en'=>'Lutino','albs'=>'Lutino','genotype'=>['parblue'=>'++','ino'=>'inoino'],'eye'=>'red','category'=>'ino'],
        'creamino'=>['ja'=>'クリーミノ','en'=>'Creamino','albs'=>'Creamino Par-Blue','genotype'=>['parblue'=>'aqaq','ino'=>'inoino'],'eye'=>'red','category'=>'ino'],
        'creamino_seagreen'=>['ja'=>'クリーミノシーグリーン','en'=>'Creamino Seagreen','albs'=>'Seagreen Par-Blue Creamino','genotype'=>['parblue'=>'tqaq','ino'=>'inoino'],'eye'=>'red','category'=>'ino'],
        'pure_white'=>['ja'=>'ピュアホワイト','en'=>'Pure White','albs'=>'Whitefaced Par-Blue Creamino','genotype'=>['parblue'=>'tqtq','ino'=>'inoino'],'eye'=>'red','category'=>'ino'],
        // シナモンイノ（4色。cinnamon + ino。ALBS に区分が無く AOC。名前は国際名 cinnamon ino に合わせる）
        'cinnamon_ino_green'=>['ja'=>'シナモンイノグリーン','en'=>'Cinnamon Ino Green','albs'=>null,'genotype'=>['parblue'=>'++','cinnamon'=>'cincin','ino'=>'inoino'],'eye'=>'red','category'=>'ino','tier'=>2],
        'cinnamon_ino_aqua'=>['ja'=>'シナモンイノアクア','en'=>'Cinnamon Ino Aqua','albs'=>null,'genotype'=>['parblue'=>'aqaq','cinnamon'=>'cincin','ino'=>'inoino'],'eye'=>'red','category'=>'ino','tier'=>2],
        'cinnamon_ino_turquoise'=>['ja'=>'シナモンイノターコイズ','en'=>'Cinnamon Ino Turquoise','albs'=>null,'genotype'=>['parblue'=>'tqtq','cinnamon'=>'cincin','ino'=>'inoino'],'eye'=>'red','category'=>'ino','tier'=>2],
        'cinnamon_ino_seagreen'=>['ja'=>'シナモンイノシーグリーン','en'=>'Cinnamon Ino Seagreen','albs'=>null,'genotype'=>['parblue'=>'tqaq','cinnamon'=>'cincin','ino'=>'inoino'],'eye'=>'red','category'=>'ino','tier'=>2],
        // Pallid（12色）
        'pallid_green'=>['ja'=>'パリッドグリーン','en'=>'Pallid Green','albs'=>'Australian Cinnamon Green','genotype'=>['parblue'=>'++','dark'=>'dd','ino'=>'pldpld'],'eye'=>'black','category'=>'pallid'],
        'pallid_darkgreen'=>['ja'=>'パリッドダークグリーン','en'=>'Pallid Dark Green','albs'=>'Australian Cinnamon Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','ino'=>'pldpld'],'eye'=>'black','category'=>'pallid'],
        'pallid_olive'=>['ja'=>'パリッドオリーブ','en'=>'Pallid Olive','albs'=>'Australian Cinnamon Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','ino'=>'pldpld'],'eye'=>'black','category'=>'pallid'],
        'pallid_aqua'=>['ja'=>'パリッドアクア','en'=>'Pallid Aqua','albs'=>'Australian Cinnamon Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','ino'=>'pldpld'],'eye'=>'black','category'=>'pallid'],
        'pallid_aqua_dark'=>['ja'=>'パリッドアクアダーク','en'=>'Pallid Aqua Dark','albs'=>'Australian Cinnamon Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','ino'=>'pldpld'],'eye'=>'black','category'=>'pallid'],
        'pallid_aqua_olive'=>['ja'=>'パリッドアクアオリーブ','en'=>'Pallid Aqua Olive','albs'=>'Australian Cinnamon Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','ino'=>'pldpld'],'eye'=>'black','category'=>'pallid'],
        'pallid_turquoise'=>['ja'=>'パリッドターコイズ','en'=>'Pallid Turquoise','albs'=>'Australian Cinnamon Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'dd','ino'=>'pldpld'],'eye'=>'black','category'=>'pallid'],
        'pallid_turquoise_dark'=>['ja'=>'パリッドターコイズダーク','en'=>'Pallid Turquoise Dark','albs'=>'Australian Cinnamon Medium Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'Dd','ino'=>'pldpld'],'eye'=>'black','category'=>'pallid'],
        'pallid_turquoise_olive'=>['ja'=>'パリッドターコイズオリーブ','en'=>'Pallid Turquoise Olive','albs'=>'Australian Cinnamon Dark Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'DD','ino'=>'pldpld'],'eye'=>'black','category'=>'pallid'],
        'pallid_seagreen'=>['ja'=>'パリッドシーグリーン','en'=>'Pallid Seagreen','albs'=>'Australian Cinnamon Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'dd','ino'=>'pldpld'],'eye'=>'black','category'=>'pallid'],
        'pallid_seagreen_dark'=>['ja'=>'パリッドシーグリーンダーク','en'=>'Pallid Seagreen Dark','albs'=>'Australian Cinnamon Medium Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'Dd','ino'=>'pldpld'],'eye'=>'black','category'=>'pallid'],
        'pallid_seagreen_olive'=>['ja'=>'パリッドシーグリーンオリーブ','en'=>'Pallid Seagreen Olive','albs'=>'Australian Cinnamon Dark Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'DD','ino'=>'pldpld'],'eye'=>'black','category'=>'pallid'],
        // Cinnamon（12色）
        'cinnamon_green'=>['ja'=>'シナモングリーン','en'=>'Cinnamon Green','albs'=>'American Cinnamon Green','genotype'=>['parblue'=>'++','dark'=>'dd','cinnamon'=>'cincin'],'eye'=>'black','category'=>'cinnamon'],
        'cinnamon_darkgreen'=>['ja'=>'シナモンダークグリーン','en'=>'Cinnamon Dark Green','albs'=>'American Cinnamon Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','cinnamon'=>'cincin'],'eye'=>'black','category'=>'cinnamon'],
        'cinnamon_olive'=>['ja'=>'シナモンオリーブ','en'=>'Cinnamon Olive','albs'=>'American Cinnamon Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','cinnamon'=>'cincin'],'eye'=>'black','category'=>'cinnamon'],
        'cinnamon_aqua'=>['ja'=>'シナモンアクア','en'=>'Cinnamon Aqua','albs'=>'American Cinnamon Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','cinnamon'=>'cincin'],'eye'=>'black','category'=>'cinnamon'],
        'cinnamon_aqua_dark'=>['ja'=>'シナモンアクアダーク','en'=>'Cinnamon Aqua Dark','albs'=>'American Cinnamon Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','cinnamon'=>'cincin'],'eye'=>'black','category'=>'cinnamon'],
        'cinnamon_aqua_olive'=>['ja'=>'シナモンアクアオリーブ','en'=>'Cinnamon Aqua Olive','albs'=>'American Cinnamon Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','cinnamon'=>'cincin'],'eye'=>'black','category'=>'cinnamon'],
        'cinnamon_turquoise'=>['ja'=>'シナモンターコイズ','en'=>'Cinnamon Turquoise','albs'=>'American Cinnamon Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'dd','cinnamon'=>'cincin'],'eye'=>'black','category'=>'cinnamon'],
        'cinnamon_turquoise_dark'=>['ja'=>'シナモンターコイズダーク','en'=>'Cinnamon Turquoise Dark','albs'=>'American Cinnamon Medium Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'Dd','cinnamon'=>'cincin'],'eye'=>'black','category'=>'cinnamon'],
        'cinnamon_turquoise_olive'=>['ja'=>'シナモンターコイズオリーブ','en'=>'Cinnamon Turquoise Olive','albs'=>'American Cinnamon Dark Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'DD','cinnamon'=>'cincin'],'eye'=>'black','category'=>'cinnamon'],
        'cinnamon_seagreen'=>['ja'=>'シナモンシーグリーン','en'=>'Cinnamon Seagreen','albs'=>'American Cinnamon Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'dd','cinnamon'=>'cincin'],'eye'=>'black','category'=>'cinnamon'],
        'cinnamon_seagreen_dark'=>['ja'=>'シナモンシーグリーンダーク','en'=>'Cinnamon Seagreen Dark','albs'=>'American Cinnamon Medium Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'Dd','cinnamon'=>'cincin'],'eye'=>'black','category'=>'cinnamon'],
        'cinnamon_seagreen_olive'=>['ja'=>'シナモンシーグリーンオリーブ','en'=>'Cinnamon Seagreen Olive','albs'=>'American Cinnamon Dark Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'DD','cinnamon'=>'cincin'],'eye'=>'black','category'=>'cinnamon'],
        // Opaline（12色）
        'opaline_green'=>['ja'=>'オパーリングリーン','en'=>'Opaline Green','albs'=>'Opaline Green','genotype'=>['parblue'=>'++','dark'=>'dd','opaline'=>'opop'],'eye'=>'black','category'=>'opaline'],
        'opaline_darkgreen'=>['ja'=>'オパーリンダークグリーン','en'=>'Opaline Dark Green','albs'=>'Opaline Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','opaline'=>'opop'],'eye'=>'black','category'=>'opaline'],
        'opaline_olive'=>['ja'=>'オパーリンオリーブ','en'=>'Opaline Olive','albs'=>'Opaline Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','opaline'=>'opop'],'eye'=>'black','category'=>'opaline'],
        'opaline_aqua'=>['ja'=>'オパーリンアクア','en'=>'Opaline Aqua','albs'=>'Opaline Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','opaline'=>'opop'],'eye'=>'black','category'=>'opaline'],
        'opaline_aqua_dark'=>['ja'=>'オパーリンアクアダーク','en'=>'Opaline Aqua Dark','albs'=>'Opaline Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','opaline'=>'opop'],'eye'=>'black','category'=>'opaline'],
        'opaline_aqua_olive'=>['ja'=>'オパーリンアクアオリーブ','en'=>'Opaline Aqua Olive','albs'=>'Opaline Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','opaline'=>'opop'],'eye'=>'black','category'=>'opaline'],
        'opaline_turquoise'=>['ja'=>'オパーリンターコイズ','en'=>'Opaline Turquoise','albs'=>'Opaline Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'dd','opaline'=>'opop'],'eye'=>'black','category'=>'opaline'],
        'opaline_turquoise_dark'=>['ja'=>'オパーリンターコイズダーク','en'=>'Opaline Turquoise Dark','albs'=>'Opaline Medium Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'Dd','opaline'=>'opop'],'eye'=>'black','category'=>'opaline'],
        'opaline_turquoise_olive'=>['ja'=>'オパーリンターコイズオリーブ','en'=>'Opaline Turquoise Olive','albs'=>'Opaline Dark Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'DD','opaline'=>'opop'],'eye'=>'black','category'=>'opaline'],
        'opaline_seagreen'=>['ja'=>'オパーリンシーグリーン','en'=>'Opaline Seagreen','albs'=>'Opaline Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'dd','opaline'=>'opop'],'eye'=>'black','category'=>'opaline'],
        'opaline_seagreen_dark'=>['ja'=>'オパーリンシーグリーンダーク','en'=>'Opaline Seagreen Dark','albs'=>'Opaline Medium Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'Dd','opaline'=>'opop'],'eye'=>'black','category'=>'opaline'],
        'opaline_seagreen_olive'=>['ja'=>'オパーリンシーグリーンオリーブ','en'=>'Opaline Seagreen Olive','albs'=>'Opaline Dark Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'DD','opaline'=>'opop'],'eye'=>'black','category'=>'opaline'],
        // Violet（グリーン系のバイオレットも見た目に出る。docs/evidence.md 2c 節）
        'violet_aqua'=>['ja'=>'バイオレットアクア','en'=>'Violet Aqua','albs'=>'Violet Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','violet'=>'Vv'],'eye'=>'black','category'=>'violet'],
        'violet_aqua_dark'=>['ja'=>'バイオレットアクアダーク','en'=>'Violet Aqua Dark','albs'=>'Violet Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','violet'=>'Vv'],'eye'=>'black','category'=>'violet'],
        'violet_aqua_olive'=>['ja'=>'バイオレットアクアオリーブ','en'=>'Violet Aqua Olive','albs'=>'Violet Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','violet'=>'Vv'],'eye'=>'black','category'=>'violet'],
        'violet_turquoise'=>['ja'=>'バイオレットターコイズ','en'=>'Violet Turquoise','albs'=>'Violet Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'dd','violet'=>'Vv'],'eye'=>'black','category'=>'violet'],
        'violet_turquoise_dark'=>['ja'=>'バイオレットターコイズダーク','en'=>'Violet Turquoise Dark','albs'=>'Violet Medium Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'Dd','violet'=>'Vv'],'eye'=>'black','category'=>'violet'],
        'violet_turquoise_olive'=>['ja'=>'バイオレットターコイズオリーブ','en'=>'Violet Turquoise Olive','albs'=>'Violet Dark Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'DD','violet'=>'Vv'],'eye'=>'black','category'=>'violet'],
        'violet_seagreen'=>['ja'=>'バイオレットシーグリーン','en'=>'Violet Seagreen','albs'=>'Violet Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'dd','violet'=>'Vv'],'eye'=>'black','category'=>'violet'],
        'violet_seagreen_dark'=>['ja'=>'バイオレットシーグリーンダーク','en'=>'Violet Seagreen Dark','albs'=>'Violet Medium Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'Dd','violet'=>'Vv'],'eye'=>'black','category'=>'violet'],
        'violet_seagreen_olive'=>['ja'=>'バイオレットシーグリーンオリーブ','en'=>'Violet Seagreen Olive','albs'=>'Violet Dark Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'DD','violet'=>'Vv'],'eye'=>'black','category'=>'violet'],
        // Pale Fallow（12色）
        'fallow_pale_green'=>['ja'=>'ペールファローグリーン','en'=>'Pale Fallow Green','albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'dd','fallow_pale'=>'flpflp'],'eye'=>'red','category'=>'fallow_pale'],
        'fallow_pale_darkgreen'=>['ja'=>'ペールファローダークグリーン','en'=>'Pale Fallow Dark Green','albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'Dd','fallow_pale'=>'flpflp'],'eye'=>'red','category'=>'fallow_pale'],
        'fallow_pale_olive'=>['ja'=>'ペールファローオリーブ','en'=>'Pale Fallow Olive','albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'DD','fallow_pale'=>'flpflp'],'eye'=>'red','category'=>'fallow_pale'],
        'fallow_pale_aqua'=>['ja'=>'ペールファローアクア','en'=>'Pale Fallow Aqua','albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'dd','fallow_pale'=>'flpflp'],'eye'=>'red','category'=>'fallow_pale'],
        'fallow_pale_aqua_dark'=>['ja'=>'ペールファローアクアダーク','en'=>'Pale Fallow Aqua Dark','albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'Dd','fallow_pale'=>'flpflp'],'eye'=>'red','category'=>'fallow_pale'],
        'fallow_pale_aqua_olive'=>['ja'=>'ペールファローアクアオリーブ','en'=>'Pale Fallow Aqua Olive','albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'DD','fallow_pale'=>'flpflp'],'eye'=>'red','category'=>'fallow_pale'],
        
                'fallow_pale_turquoise'=>['ja'=>'ペールファローターコイズ','en'=>'Pale Fallow Turquoise','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','fallow_pale'=>'flpflp'],'eye'=>'red','category'=>'fallow_pale'],
        'fallow_pale_turquoise_dark'=>['ja'=>'ペールファローターコイズダーク','en'=>'Pale Fallow Turquoise Dark','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','fallow_pale'=>'flpflp'],'eye'=>'red','category'=>'fallow_pale'],
        'fallow_pale_turquoise_olive'=>['ja'=>'ペールファローターコイズオリーブ','en'=>'Pale Fallow Turquoise Olive','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','fallow_pale'=>'flpflp'],'eye'=>'red','category'=>'fallow_pale'],
        'fallow_pale_seagreen'=>['ja'=>'ペールファローシーグリーン','en'=>'Pale Fallow Seagreen','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','fallow_pale'=>'flpflp'],'eye'=>'red','category'=>'fallow_pale'],
        'fallow_pale_seagreen_dark'=>['ja'=>'ペールファローシーグリーンダーク','en'=>'Pale Fallow Seagreen Dark','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','fallow_pale'=>'flpflp'],'eye'=>'red','category'=>'fallow_pale'],
        'fallow_pale_seagreen_olive'=>['ja'=>'ペールファローシーグリーンオリーブ','en'=>'Pale Fallow Seagreen Olive','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','fallow_pale'=>'flpflp'],'eye'=>'red','category'=>'fallow_pale'],

        // Bronze Fallow（12色）
        'fallow_bronze_green'=>['ja'=>'ブロンズファローグリーン','en'=>'Bronze Fallow Green','albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'dd','fallow_bronze'=>'flbflb'],'eye'=>'red','category'=>'fallow_bronze'],
        'fallow_bronze_darkgreen'=>['ja'=>'ブロンズファローダークグリーン','en'=>'Bronze Fallow Dark Green','albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'Dd','fallow_bronze'=>'flbflb'],'eye'=>'red','category'=>'fallow_bronze'],
        'fallow_bronze_olive'=>['ja'=>'ブロンズファローオリーブ','en'=>'Bronze Fallow Olive','albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'DD','fallow_bronze'=>'flbflb'],'eye'=>'red','category'=>'fallow_bronze'],
        'fallow_bronze_aqua'=>['ja'=>'ブロンズファローアクア','en'=>'Bronze Fallow Aqua','albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'dd','fallow_bronze'=>'flbflb'],'eye'=>'red','category'=>'fallow_bronze'],
        'fallow_bronze_aqua_dark'=>['ja'=>'ブロンズファローアクアダーク','en'=>'Bronze Fallow Aqua Dark','albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'Dd','fallow_bronze'=>'flbflb'],'eye'=>'red','category'=>'fallow_bronze'],
        'fallow_bronze_aqua_olive'=>['ja'=>'ブロンズファローアクアオリーブ','en'=>'Bronze Fallow Aqua Olive','albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'DD','fallow_bronze'=>'flbflb'],'eye'=>'red','category'=>'fallow_bronze'],
        'fallow_bronze_turquoise'=>['ja'=>'ブロンズファローターコイズ','en'=>'Bronze Fallow Turquoise','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','fallow_bronze'=>'flbflb'],'eye'=>'red','category'=>'fallow_bronze'],
        'fallow_bronze_turquoise_dark'=>['ja'=>'ブロンズファローターコイズダーク','en'=>'Bronze Fallow Turquoise Dark','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','fallow_bronze'=>'flbflb'],'eye'=>'red','category'=>'fallow_bronze'],
        'fallow_bronze_turquoise_olive'=>['ja'=>'ブロンズファローターコイズオリーブ','en'=>'Bronze Fallow Turquoise Olive','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','fallow_bronze'=>'flbflb'],'eye'=>'red','category'=>'fallow_bronze'],
        'fallow_bronze_seagreen'=>['ja'=>'ブロンズファローシーグリーン','en'=>'Bronze Fallow Seagreen','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','fallow_bronze'=>'flbflb'],'eye'=>'red','category'=>'fallow_bronze'],
        'fallow_bronze_seagreen_dark'=>['ja'=>'ブロンズファローシーグリーンダーク','en'=>'Bronze Fallow Seagreen Dark','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','fallow_bronze'=>'flbflb'],'eye'=>'red','category'=>'fallow_bronze'],
        'fallow_bronze_seagreen_olive'=>['ja'=>'ブロンズファローシーグリーンオリーブ','en'=>'Bronze Fallow Seagreen Olive','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','fallow_bronze'=>'flbflb'],'eye'=>'red','category'=>'fallow_bronze'],
        // Dominant Pied（12色）
        'pied_dom_green'=>['ja'=>'ドミナントパイドグリーン','en'=>'Dominant Pied Green','albs'=>'Pied Green','genotype'=>['parblue'=>'++','dark'=>'dd','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'pied_dom'],
        'pied_dom_darkgreen'=>['ja'=>'ドミナントパイドダークグリーン','en'=>'Dominant Pied Dark Green','albs'=>'Pied Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'pied_dom'],
        'pied_dom_olive'=>['ja'=>'ドミナントパイドオリーブ','en'=>'Dominant Pied Olive','albs'=>'Pied Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'pied_dom'],
        'pied_dom_aqua'=>['ja'=>'ドミナントパイドアクア','en'=>'Dominant Pied Aqua','albs'=>'Pied Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'pied_dom'],
        'pied_dom_aqua_dark'=>['ja'=>'ドミナントパイドアクアダーク','en'=>'Dominant Pied Aqua Dark','albs'=>'Pied Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'pied_dom'],
        'pied_dom_aqua_olive'=>['ja'=>'ドミナントパイドアクアオリーブ','en'=>'Dominant Pied Aqua Olive','albs'=>'Pied Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'pied_dom'],
        'pied_dom_turquoise'=>['ja'=>'ドミナントパイドターコイズ','en'=>'Dominant Pied Turquoise','albs'=>'Pied Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'dd','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'pied_dom'],
        'pied_dom_turquoise_dark'=>['ja'=>'ドミナントパイドターコイズダーク','en'=>'Dominant Pied Turquoise Dark','albs'=>'Pied Medium Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'Dd','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'pied_dom'],
        'pied_dom_turquoise_olive'=>['ja'=>'ドミナントパイドターコイズオリーブ','en'=>'Dominant Pied Turquoise Olive','albs'=>'Pied Dark Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'DD','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'pied_dom'],
        'pied_dom_seagreen'=>['ja'=>'ドミナントパイドシーグリーン','en'=>'Dominant Pied Seagreen','albs'=>'Pied Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'dd','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'pied_dom'],
        'pied_dom_seagreen_dark'=>['ja'=>'ドミナントパイドシーグリーンダーク','en'=>'Dominant Pied Seagreen Dark','albs'=>'Pied Medium Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'Dd','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'pied_dom'],
        'pied_dom_seagreen_olive'=>['ja'=>'ドミナントパイドシーグリーンオリーブ','en'=>'Dominant Pied Seagreen Olive','albs'=>'Pied Dark Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'DD','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'pied_dom'],
        // Recessive Pied（12色）
        'pied_rec_green'=>['ja'=>'レセッシブパイドグリーン','en'=>'Recessive Pied Green','albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'dd','pied_rec'=>'pipi'],'eye'=>'black','category'=>'pied_rec'],
        'pied_rec_darkgreen'=>['ja'=>'レセッシブパイドダークグリーン','en'=>'Recessive Pied Dark Green','albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'Dd','pied_rec'=>'pipi'],'eye'=>'black','category'=>'pied_rec'],
        'pied_rec_olive'=>['ja'=>'レセッシブパイドオリーブ','en'=>'Recessive Pied Olive','albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'DD','pied_rec'=>'pipi'],'eye'=>'black','category'=>'pied_rec'],
        'pied_rec_aqua'=>['ja'=>'レセッシブパイドアクア','en'=>'Recessive Pied Aqua','albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'dd','pied_rec'=>'pipi'],'eye'=>'black','category'=>'pied_rec'],
        'pied_rec_aqua_dark'=>['ja'=>'レセッシブパイドアクアダーク','en'=>'Recessive Pied Aqua Dark','albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'Dd','pied_rec'=>'pipi'],'eye'=>'black','category'=>'pied_rec'],
        'pied_rec_aqua_olive'=>['ja'=>'レセッシブパイドアクアオリーブ','en'=>'Recessive Pied Aqua Olive','albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'DD','pied_rec'=>'pipi'],'eye'=>'black','category'=>'pied_rec'],
        'pied_rec_turquoise'=>['ja'=>'レセッシブパイドターコイズ','en'=>'Recessive Pied Turquoise','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','pied_rec'=>'pipi'],'eye'=>'black','category'=>'pied_rec'],
        'pied_rec_turquoise_dark'=>['ja'=>'レセッシブパイドターコイズダーク','en'=>'Recessive Pied Turquoise Dark','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','pied_rec'=>'pipi'],'eye'=>'black','category'=>'pied_rec'],
        'pied_rec_turquoise_olive'=>['ja'=>'レセッシブパイドターコイズオリーブ','en'=>'Recessive Pied Turquoise Olive','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','pied_rec'=>'pipi'],'eye'=>'black','category'=>'pied_rec'],
        'pied_rec_seagreen'=>['ja'=>'レセッシブパイドシーグリーン','en'=>'Recessive Pied Seagreen','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','pied_rec'=>'pipi'],'eye'=>'black','category'=>'pied_rec'],
        'pied_rec_seagreen_dark'=>['ja'=>'レセッシブパイドシーグリーンダーク','en'=>'Recessive Pied Seagreen Dark','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','pied_rec'=>'pipi'],'eye'=>'black','category'=>'pied_rec'],
        'pied_rec_seagreen_olive'=>['ja'=>'レセッシブパイドシーグリーンオリーブ','en'=>'Recessive Pied Seagreen Olive','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','pied_rec'=>'pipi'],'eye'=>'black','category'=>'pied_rec'],
        // Dilute（12色）
        'dilute_green'=>['ja'=>'ダイリュートグリーン','en'=>'Dilute Green','albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'dd','dilute'=>'dildil'],'eye'=>'black','category'=>'dilute'],
        'dilute_darkgreen'=>['ja'=>'ダイリュートダークグリーン','en'=>'Dilute Dark Green','albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'Dd','dilute'=>'dildil'],'eye'=>'black','category'=>'dilute'],
        'dilute_olive'=>['ja'=>'ダイリュートオリーブ','en'=>'Dilute Olive','albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'DD','dilute'=>'dildil'],'eye'=>'black','category'=>'dilute'],
        'dilute_aqua'=>['ja'=>'ダイリュートアクア','en'=>'Dilute Aqua','albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'dd','dilute'=>'dildil'],'eye'=>'black','category'=>'dilute'],
        'dilute_aqua_dark'=>['ja'=>'ダイリュートアクアダーク','en'=>'Dilute Aqua Dark','albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'Dd','dilute'=>'dildil'],'eye'=>'black','category'=>'dilute'],
        'dilute_aqua_olive'=>['ja'=>'ダイリュートアクアオリーブ','en'=>'Dilute Aqua Olive','albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'DD','dilute'=>'dildil'],'eye'=>'black','category'=>'dilute'],
        'dilute_turquoise'=>['ja'=>'ダイリュートターコイズ','en'=>'Dilute Turquoise','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','dilute'=>'dildil'],'eye'=>'black','category'=>'dilute'],
        'dilute_turquoise_dark'=>['ja'=>'ダイリュートターコイズダーク','en'=>'Dilute Turquoise Dark','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','dilute'=>'dildil'],'eye'=>'black','category'=>'dilute'],
        'dilute_turquoise_olive'=>['ja'=>'ダイリュートターコイズオリーブ','en'=>'Dilute Turquoise Olive','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','dilute'=>'dildil'],'eye'=>'black','category'=>'dilute'],
        'dilute_seagreen'=>['ja'=>'ダイリュートシーグリーン','en'=>'Dilute Seagreen','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','dilute'=>'dildil'],'eye'=>'black','category'=>'dilute'],
        'dilute_seagreen_dark'=>['ja'=>'ダイリュートシーグリーンダーク','en'=>'Dilute Seagreen Dark','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','dilute'=>'dildil'],'eye'=>'black','category'=>'dilute'],
        'dilute_seagreen_olive'=>['ja'=>'ダイリュートシーグリーンオリーブ','en'=>'Dilute Seagreen Olive','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','dilute'=>'dildil'],'eye'=>'black','category'=>'dilute'],
        // Orangefaced（12色）- parblue系はYellowfaced
        'orangefaced_green'=>['ja'=>'オレンジフェイスグリーン','en'=>'Orangefaced Green','albs'=>'Orangefaced Green','genotype'=>['parblue'=>'++','dark'=>'dd','orangeface'=>'ofof'],'eye'=>'black','category'=>'orangeface'],
        'orangefaced_darkgreen'=>['ja'=>'オレンジフェイスダークグリーン','en'=>'Orangefaced Dark Green','albs'=>'Orangefaced Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','orangeface'=>'ofof'],'eye'=>'black','category'=>'orangeface'],
        'orangefaced_olive'=>['ja'=>'オレンジフェイスオリーブ','en'=>'Orangefaced Olive','albs'=>'Orangefaced Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','orangeface'=>'ofof'],'eye'=>'black','category'=>'orangeface'],
        'yellowfaced_aqua'=>['ja'=>'イエローフェイスアクア','en'=>'Yellowfaced Aqua','albs'=>'Yellowfaced Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','orangeface'=>'ofof'],'eye'=>'black','category'=>'orangeface'],
        'yellowfaced_aqua_dark'=>['ja'=>'イエローフェイスアクアダーク','en'=>'Yellowfaced Aqua Dark','albs'=>'Yellowfaced Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','orangeface'=>'ofof'],'eye'=>'black','category'=>'orangeface'],
        'yellowfaced_aqua_olive'=>['ja'=>'イエローフェイスアクアオリーブ','en'=>'Yellowfaced Aqua Olive','albs'=>'Yellowfaced Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','orangeface'=>'ofof'],'eye'=>'black','category'=>'orangeface'],
        'yellowfaced_turquoise'=>['ja'=>'イエローフェイスターコイズ','en'=>'Yellowfaced Turquoise','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','orangeface'=>'ofof'],'eye'=>'black','category'=>'orangeface'],
        'yellowfaced_turquoise_dark'=>['ja'=>'イエローフェイスターコイズダーク','en'=>'Yellowfaced Turquoise Dark','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','orangeface'=>'ofof'],'eye'=>'black','category'=>'orangeface'],
        'yellowfaced_turquoise_olive'=>['ja'=>'イエローフェイスターコイズオリーブ','en'=>'Yellowfaced Turquoise Olive','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','orangeface'=>'ofof'],'eye'=>'black','category'=>'orangeface'],
        'yellowfaced_seagreen'=>['ja'=>'イエローフェイスシーグリーン','en'=>'Yellowfaced Seagreen','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','orangeface'=>'ofof'],'eye'=>'black','category'=>'orangeface'],
        'yellowfaced_seagreen_dark'=>['ja'=>'イエローフェイスシーグリーンダーク','en'=>'Yellowfaced Seagreen Dark','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','orangeface'=>'ofof'],'eye'=>'black','category'=>'orangeface'],
        'yellowfaced_seagreen_olive'=>['ja'=>'イエローフェイスシーグリーンオリーブ','en'=>'Yellowfaced Seagreen Olive','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','orangeface'=>'ofof'],'eye'=>'black','category'=>'orangeface'],
        // Edged（12色）
        'edged_green'=>['ja'=>'エッジドグリーン','en'=>'Edged Green','albs'=>'Edged Dilute Green','genotype'=>['parblue'=>'++','dark'=>'dd','edged'=>'EdEd'],'eye'=>'black','category'=>'edged'],
        'edged_darkgreen'=>['ja'=>'エッジドダークグリーン','en'=>'Edged Dark Green','albs'=>'Edged Dilute Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','edged'=>'EdEd'],'eye'=>'black','category'=>'edged'],
        'edged_olive'=>['ja'=>'エッジドオリーブ','en'=>'Edged Olive','albs'=>'Edged Dilute Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','edged'=>'EdEd'],'eye'=>'black','category'=>'edged'],
        'edged_aqua'=>['ja'=>'エッジドアクア','en'=>'Edged Aqua','albs'=>'Edged Dilute Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','edged'=>'EdEd'],'eye'=>'black','category'=>'edged'],
        'edged_aqua_dark'=>['ja'=>'エッジドアクアダーク','en'=>'Edged Aqua Dark','albs'=>'Edged Dilute Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','edged'=>'EdEd'],'eye'=>'black','category'=>'edged'],
        'edged_aqua_olive'=>['ja'=>'エッジドアクアオリーブ','en'=>'Edged Aqua Olive','albs'=>'Edged Dilute Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','edged'=>'EdEd'],'eye'=>'black','category'=>'edged'],
        'edged_turquoise'=>['ja'=>'エッジドターコイズ','en'=>'Edged Turquoise','albs'=>'Edged Dilute Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'dd','edged'=>'EdEd'],'eye'=>'black','category'=>'edged'],
        'edged_turquoise_dark'=>['ja'=>'エッジドターコイズダーク','en'=>'Edged Turquoise Dark','albs'=>'Edged Dilute Medium Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'Dd','edged'=>'EdEd'],'eye'=>'black','category'=>'edged'],
        'edged_turquoise_olive'=>['ja'=>'エッジドターコイズオリーブ','en'=>'Edged Turquoise Olive','albs'=>'Edged Dilute Dark Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'DD','edged'=>'EdEd'],'eye'=>'black','category'=>'edged'],
        'edged_seagreen'=>['ja'=>'エッジドシーグリーン','en'=>'Edged Seagreen','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','edged'=>'EdEd'],'eye'=>'black','category'=>'edged'],
        'edged_seagreen_dark'=>['ja'=>'エッジドシーグリーンダーク','en'=>'Edged Seagreen Dark','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','edged'=>'EdEd'],'eye'=>'black','category'=>'edged'],
        'edged_seagreen_olive'=>['ja'=>'エッジドシーグリーンオリーブ','en'=>'Edged Seagreen Olive','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','edged'=>'EdEd'],'eye'=>'black','category'=>'edged'],
        // Pale Headed（12色）
        'sf_paleheaded_green'=>['ja'=>'SFペールヘッドグリーン','en'=>'SF Pale Headed Green','albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'dd','pale_headed'=>'+ph'],'eye'=>'black','category'=>'pale_headed'],
        'paleheaded_green'=>['ja'=>'DFペールヘッドグリーン','en'=>'DF Pale Headed Green','albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'dd','pale_headed'=>'phph'],'eye'=>'black','category'=>'pale_headed'],
        'sf_paleheaded_darkgreen'=>['ja'=>'SFペールヘッドダークグリーン','en'=>'SF Pale Headed Dark Green','albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'Dd','pale_headed'=>'+ph'],'eye'=>'black','category'=>'pale_headed'],
        'paleheaded_darkgreen'=>['ja'=>'DFペールヘッドダークグリーン','en'=>'DF Pale Headed Dark Green','albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'Dd','pale_headed'=>'phph'],'eye'=>'black','category'=>'pale_headed'],
        'sf_paleheaded_olive'=>['ja'=>'SFペールヘッドオリーブ','en'=>'SF Pale Headed Olive','albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'DD','pale_headed'=>'+ph'],'eye'=>'black','category'=>'pale_headed'],
        'paleheaded_olive'=>['ja'=>'DFペールヘッドオリーブ','en'=>'DF Pale Headed Olive','albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'DD','pale_headed'=>'phph'],'eye'=>'black','category'=>'pale_headed'],
        'sf_paleheaded_aqua'=>['ja'=>'SFペールヘッドアクア','en'=>'SF Pale Headed Aqua','albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'dd','pale_headed'=>'+ph'],'eye'=>'black','category'=>'pale_headed'],
        'paleheaded_aqua'=>['ja'=>'DFペールヘッドアクア','en'=>'DF Pale Headed Aqua','albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'dd','pale_headed'=>'phph'],'eye'=>'black','category'=>'pale_headed'],
        'sf_paleheaded_aqua_dark'=>['ja'=>'SFペールヘッドアクアダーク','en'=>'SF Pale Headed Aqua Dark','albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'Dd','pale_headed'=>'+ph'],'eye'=>'black','category'=>'pale_headed'],
        'paleheaded_aqua_dark'=>['ja'=>'DFペールヘッドアクアダーク','en'=>'DF Pale Headed Aqua Dark','albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'Dd','pale_headed'=>'phph'],'eye'=>'black','category'=>'pale_headed'],
        'sf_paleheaded_aqua_olive'=>['ja'=>'SFペールヘッドアクアオリーブ','en'=>'SF Pale Headed Aqua Olive','albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'DD','pale_headed'=>'+ph'],'eye'=>'black','category'=>'pale_headed'],
        'paleheaded_aqua_olive'=>['ja'=>'DFペールヘッドアクアオリーブ','en'=>'DF Pale Headed Aqua Olive','albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'DD','pale_headed'=>'phph'],'eye'=>'black','category'=>'pale_headed'],
        'sf_paleheaded_turquoise'=>['ja'=>'SFペールヘッドターコイズ','en'=>'SF Pale Headed Turquoise','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','pale_headed'=>'+ph'],'eye'=>'black','category'=>'pale_headed'],
        'paleheaded_turquoise'=>['ja'=>'DFペールヘッドターコイズ','en'=>'DF Pale Headed Turquoise','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','pale_headed'=>'phph'],'eye'=>'black','category'=>'pale_headed'],
        'sf_paleheaded_turquoise_dark'=>['ja'=>'SFペールヘッドターコイズダーク','en'=>'SF Pale Headed Turquoise Dark','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','pale_headed'=>'+ph'],'eye'=>'black','category'=>'pale_headed'],
        'paleheaded_turquoise_dark'=>['ja'=>'DFペールヘッドターコイズダーク','en'=>'DF Pale Headed Turquoise Dark','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','pale_headed'=>'phph'],'eye'=>'black','category'=>'pale_headed'],
        'sf_paleheaded_turquoise_olive'=>['ja'=>'SFペールヘッドターコイズオリーブ','en'=>'SF Pale Headed Turquoise Olive','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','pale_headed'=>'+ph'],'eye'=>'black','category'=>'pale_headed'],
        'paleheaded_turquoise_olive'=>['ja'=>'DFペールヘッドターコイズオリーブ','en'=>'DF Pale Headed Turquoise Olive','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','pale_headed'=>'phph'],'eye'=>'black','category'=>'pale_headed'],
        'sf_paleheaded_seagreen'=>['ja'=>'SFペールヘッドシーグリーン','en'=>'SF Pale Headed Seagreen','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','pale_headed'=>'+ph'],'eye'=>'black','category'=>'pale_headed'],
        'paleheaded_seagreen'=>['ja'=>'DFペールヘッドシーグリーン','en'=>'DF Pale Headed Seagreen','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','pale_headed'=>'phph'],'eye'=>'black','category'=>'pale_headed'],
        'sf_paleheaded_seagreen_dark'=>['ja'=>'SFペールヘッドシーグリーンダーク','en'=>'SF Pale Headed Seagreen Dark','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','pale_headed'=>'+ph'],'eye'=>'black','category'=>'pale_headed'],
        'paleheaded_seagreen_dark'=>['ja'=>'DFペールヘッドシーグリーンダーク','en'=>'DF Pale Headed Seagreen Dark','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','pale_headed'=>'phph'],'eye'=>'black','category'=>'pale_headed'],
        'sf_paleheaded_seagreen_olive'=>['ja'=>'SFペールヘッドシーグリーンオリーブ','en'=>'SF Pale Headed Seagreen Olive','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','pale_headed'=>'+ph'],'eye'=>'black','category'=>'pale_headed'],
        'paleheaded_seagreen_olive'=>['ja'=>'DFペールヘッドシーグリーンオリーブ','en'=>'DF Pale Headed Seagreen Olive','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','pale_headed'=>'phph'],'eye'=>'black','category'=>'pale_headed'],
            // ============================================================
        // TIER 2: Opaline + INO（4色）#157-160
        // ============================================================
        'opaline_lutino'=>['ja'=>'オパーリンルチノー','en'=>'Opaline Lutino','albs'=>'Opaline Lutino','genotype'=>['parblue'=>'++','opaline'=>'opop','ino'=>'inoino'],'eye'=>'red','category'=>'tier2_opaline_ino','tier'=>2],
        'opaline_creamino'=>['ja'=>'オパーリンクリーミノ','en'=>'Opaline Creamino','albs'=>'Opaline Creamino','genotype'=>['parblue'=>'aqaq','opaline'=>'opop','ino'=>'inoino'],'eye'=>'red','category'=>'tier2_opaline_ino','tier'=>2],
        'opaline_creamino_seagreen'=>['ja'=>'オパーリンクリーミノシーグリーン','en'=>'Opaline Creamino Seagreen','albs'=>'Opaline Seagreen Par-Blue Creamino','genotype'=>['parblue'=>'tqaq','opaline'=>'opop','ino'=>'inoino'],'eye'=>'red','category'=>'tier2_opaline_ino','tier'=>2],
        'opaline_pure_white'=>['ja'=>'オパーリンピュアホワイト','en'=>'Opaline Pure White','albs'=>'Opaline Whitefaced Par-Blue Creamino','genotype'=>['parblue'=>'tqtq','opaline'=>'opop','ino'=>'inoino'],'eye'=>'red','category'=>'tier2_opaline_ino','tier'=>2],
        // ============================================================
        // TIER 2: Opaline + Cinnamon（12色）#161-172
        // ============================================================
        'opaline_cinnamon_green'=>['ja'=>'オパーリンシナモングリーン','en'=>'Opaline Cinnamon Green','albs'=>'Opaline American Cinnamon Green','genotype'=>['parblue'=>'++','dark'=>'dd','opaline'=>'opop','cinnamon'=>'cincin'],'eye'=>'black','category'=>'tier2_opaline_cinnamon','tier'=>2],
        'opaline_cinnamon_darkgreen'=>['ja'=>'オパーリンシナモンダークグリーン','en'=>'Opaline Cinnamon Dark Green','albs'=>'Opaline American Cinnamon Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','opaline'=>'opop','cinnamon'=>'cincin'],'eye'=>'black','category'=>'tier2_opaline_cinnamon','tier'=>2],
        'opaline_cinnamon_olive'=>['ja'=>'オパーリンシナモンオリーブ','en'=>'Opaline Cinnamon Olive','albs'=>'Opaline American Cinnamon Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','opaline'=>'opop','cinnamon'=>'cincin'],'eye'=>'black','category'=>'tier2_opaline_cinnamon','tier'=>2],
        'opaline_cinnamon_aqua'=>['ja'=>'オパーリンシナモンアクア','en'=>'Opaline Cinnamon Aqua','albs'=>'Opaline American Cinnamon Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','opaline'=>'opop','cinnamon'=>'cincin'],'eye'=>'black','category'=>'tier2_opaline_cinnamon','tier'=>2],
        'opaline_cinnamon_aqua_dark'=>['ja'=>'オパーリンシナモンアクアダーク','en'=>'Opaline Cinnamon Aqua Dark','albs'=>'Opaline American Cinnamon Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','opaline'=>'opop','cinnamon'=>'cincin'],'eye'=>'black','category'=>'tier2_opaline_cinnamon','tier'=>2],
        'opaline_cinnamon_aqua_olive'=>['ja'=>'オパーリンシナモンアクアオリーブ','en'=>'Opaline Cinnamon Aqua Olive','albs'=>'Opaline American Cinnamon Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','opaline'=>'opop','cinnamon'=>'cincin'],'eye'=>'black','category'=>'tier2_opaline_cinnamon','tier'=>2],
        'opaline_cinnamon_turquoise'=>['ja'=>'オパーリンシナモンターコイズ','en'=>'Opaline Cinnamon Turquoise','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','opaline'=>'opop','cinnamon'=>'cincin'],'eye'=>'black','category'=>'tier2_opaline_cinnamon','tier'=>2],
        'opaline_cinnamon_turquoise_dark'=>['ja'=>'オパーリンシナモンターコイズダーク','en'=>'Opaline Cinnamon Turquoise Dark','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','opaline'=>'opop','cinnamon'=>'cincin'],'eye'=>'black','category'=>'tier2_opaline_cinnamon','tier'=>2],
        'opaline_cinnamon_turquoise_olive'=>['ja'=>'オパーリンシナモンターコイズオリーブ','en'=>'Opaline Cinnamon Turquoise Olive','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','opaline'=>'opop','cinnamon'=>'cincin'],'eye'=>'black','category'=>'tier2_opaline_cinnamon','tier'=>2],
        'opaline_cinnamon_seagreen'=>['ja'=>'オパーリンシナモンシーグリーン','en'=>'Opaline Cinnamon Seagreen','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','opaline'=>'opop','cinnamon'=>'cincin'],'eye'=>'black','category'=>'tier2_opaline_cinnamon','tier'=>2],
        'opaline_cinnamon_seagreen_dark'=>['ja'=>'オパーリンシナモンシーグリーンダーク','en'=>'Opaline Cinnamon Seagreen Dark','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','opaline'=>'opop','cinnamon'=>'cincin'],'eye'=>'black','category'=>'tier2_opaline_cinnamon','tier'=>2],
        'opaline_cinnamon_seagreen_olive'=>['ja'=>'オパーリンシナモンシーグリーンオリーブ','en'=>'Opaline Cinnamon Seagreen Olive','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','opaline'=>'opop','cinnamon'=>'cincin'],'eye'=>'black','category'=>'tier2_opaline_cinnamon','tier'=>2],
        // ============================================================
        // TIER 2: Opaline + Pallid（12色）#173-184
        // ============================================================
        'opaline_pallid_green'=>['ja'=>'オパーリンパリッドグリーン','en'=>'Opaline Pallid Green','albs'=>'Opaline Australian Cinnamon Green','genotype'=>['parblue'=>'++','dark'=>'dd','opaline'=>'opop','ino'=>'pldpld'],'eye'=>'black','category'=>'tier2_opaline_pallid','tier'=>2],
        'opaline_pallid_darkgreen'=>['ja'=>'オパーリンパリッドダークグリーン','en'=>'Opaline Pallid Dark Green','albs'=>'Opaline Australian Cinnamon Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','opaline'=>'opop','ino'=>'pldpld'],'eye'=>'black','category'=>'tier2_opaline_pallid','tier'=>2],
        'opaline_pallid_olive'=>['ja'=>'オパーリンパリッドオリーブ','en'=>'Opaline Pallid Olive','albs'=>'Opaline Australian Cinnamon Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','opaline'=>'opop','ino'=>'pldpld'],'eye'=>'black','category'=>'tier2_opaline_pallid','tier'=>2],
        'opaline_pallid_aqua'=>['ja'=>'オパーリンパリッドアクア','en'=>'Opaline Pallid Aqua','albs'=>'Opaline Australian Cinnamon Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','opaline'=>'opop','ino'=>'pldpld'],'eye'=>'black','category'=>'tier2_opaline_pallid','tier'=>2],
        'opaline_pallid_aqua_dark'=>['ja'=>'オパーリンパリッドアクアダーク','en'=>'Opaline Pallid Aqua Dark','albs'=>'Opaline Australian Cinnamon Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','opaline'=>'opop','ino'=>'pldpld'],'eye'=>'black','category'=>'tier2_opaline_pallid','tier'=>2],
        'opaline_pallid_aqua_olive'=>['ja'=>'オパーリンパリッドアクアオリーブ','en'=>'Opaline Pallid Aqua Olive','albs'=>'Opaline Australian Cinnamon Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','opaline'=>'opop','ino'=>'pldpld'],'eye'=>'black','category'=>'tier2_opaline_pallid','tier'=>2],
        'opaline_pallid_turquoise'=>['ja'=>'オパーリンパリッドターコイズ','en'=>'Opaline Pallid Turquoise','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','opaline'=>'opop','ino'=>'pldpld'],'eye'=>'black','category'=>'tier2_opaline_pallid','tier'=>2],
        'opaline_pallid_turquoise_dark'=>['ja'=>'オパーリンパリッドターコイズダーク','en'=>'Opaline Pallid Turquoise Dark','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','opaline'=>'opop','ino'=>'pldpld'],'eye'=>'black','category'=>'tier2_opaline_pallid','tier'=>2],
        'opaline_pallid_turquoise_olive'=>['ja'=>'オパーリンパリッドターコイズオリーブ','en'=>'Opaline Pallid Turquoise Olive','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','opaline'=>'opop','ino'=>'pldpld'],'eye'=>'black','category'=>'tier2_opaline_pallid','tier'=>2],
        'opaline_pallid_seagreen'=>['ja'=>'オパーリンパリッドシーグリーン','en'=>'Opaline Pallid Seagreen','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','opaline'=>'opop','ino'=>'pldpld'],'eye'=>'black','category'=>'tier2_opaline_pallid','tier'=>2],
        'opaline_pallid_seagreen_dark'=>['ja'=>'オパーリンパリッドシーグリーンダーク','en'=>'Opaline Pallid Seagreen Dark','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','opaline'=>'opop','ino'=>'pldpld'],'eye'=>'black','category'=>'tier2_opaline_pallid','tier'=>2],
        'opaline_pallid_seagreen_olive'=>['ja'=>'オパーリンパリッドシーグリーンオリーブ','en'=>'Opaline Pallid Seagreen Olive','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','opaline'=>'opop','ino'=>'pldpld'],'eye'=>'black','category'=>'tier2_opaline_pallid','tier'=>2],
        // ============================================================
        // TIER 2: Opaline + Violet
        // ============================================================
        'opaline_violet_aqua'=>['ja'=>'オパーリンバイオレットアクア','en'=>'Opaline Violet Aqua','albs'=>'Opaline Violet Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','opaline'=>'opop','violet'=>'Vv'],'eye'=>'black','category'=>'tier2_opaline_violet','tier'=>2],
        'opaline_violet_aqua_dark'=>['ja'=>'オパーリンバイオレットアクアダーク','en'=>'Opaline Violet Aqua Dark','albs'=>'Opaline Violet Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','opaline'=>'opop','violet'=>'Vv'],'eye'=>'black','category'=>'tier2_opaline_violet','tier'=>2],
        'opaline_violet_aqua_olive'=>['ja'=>'オパーリンバイオレットアクアオリーブ','en'=>'Opaline Violet Aqua Olive','albs'=>'Opaline Violet Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','opaline'=>'opop','violet'=>'Vv'],'eye'=>'black','category'=>'tier2_opaline_violet','tier'=>2],
        'opaline_violet_turquoise'=>['ja'=>'オパーリンバイオレットターコイズ','en'=>'Opaline Violet Turquoise','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','opaline'=>'opop','violet'=>'Vv'],'eye'=>'black','category'=>'tier2_opaline_violet','tier'=>2],
        'opaline_violet_turquoise_dark'=>['ja'=>'オパーリンバイオレットターコイズダーク','en'=>'Opaline Violet Turquoise Dark','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','opaline'=>'opop','violet'=>'Vv'],'eye'=>'black','category'=>'tier2_opaline_violet','tier'=>2],
        'opaline_violet_turquoise_olive'=>['ja'=>'オパーリンバイオレットターコイズオリーブ','en'=>'Opaline Violet Turquoise Olive','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','opaline'=>'opop','violet'=>'Vv'],'eye'=>'black','category'=>'tier2_opaline_violet','tier'=>2],
        'opaline_violet_seagreen'=>['ja'=>'オパーリンバイオレットシーグリーン','en'=>'Opaline Violet Seagreen','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','opaline'=>'opop','violet'=>'Vv'],'eye'=>'black','category'=>'tier2_opaline_violet','tier'=>2],
        'opaline_violet_seagreen_dark'=>['ja'=>'オパーリンバイオレットシーグリーンダーク','en'=>'Opaline Violet Seagreen Dark','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','opaline'=>'opop','violet'=>'Vv'],'eye'=>'black','category'=>'tier2_opaline_violet','tier'=>2],
        'opaline_violet_seagreen_olive'=>['ja'=>'オパーリンバイオレットシーグリーンオリーブ','en'=>'Opaline Violet Seagreen Olive','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','opaline'=>'opop','violet'=>'Vv'],'eye'=>'black','category'=>'tier2_opaline_violet','tier'=>2],

        // ============================================================
        // TIER 2: Opaline + Pied Dom（12色）#193-204
        // ============================================================
        'opaline_pied_dom_green'=>['ja'=>'オパーリンドミナントパイドグリーン','en'=>'Opaline Dominant Pied Green','albs'=>'Opaline Pied Green','genotype'=>['parblue'=>'++','dark'=>'dd','opaline'=>'opop','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_opaline_pied_dom','tier'=>2],
        'opaline_pied_dom_darkgreen'=>['ja'=>'オパーリンドミナントパイドダークグリーン','en'=>'Opaline Dominant Pied Dark Green','albs'=>'Opaline Pied Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','opaline'=>'opop','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_opaline_pied_dom','tier'=>2],
        'opaline_pied_dom_olive'=>['ja'=>'オパーリンドミナントパイドオリーブ','en'=>'Opaline Dominant Pied Olive','albs'=>'Opaline Pied Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','opaline'=>'opop','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_opaline_pied_dom','tier'=>2],
        'opaline_pied_dom_aqua'=>['ja'=>'オパーリンドミナントパイドアクア','en'=>'Opaline Dominant Pied Aqua','albs'=>'Opaline Pied Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','opaline'=>'opop','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_opaline_pied_dom','tier'=>2],
        'opaline_pied_dom_aqua_dark'=>['ja'=>'オパーリンドミナントパイドアクアダーク','en'=>'Opaline Dominant Pied Aqua Dark','albs'=>'Opaline Pied Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','opaline'=>'opop','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_opaline_pied_dom','tier'=>2],
        'opaline_pied_dom_aqua_olive'=>['ja'=>'オパーリンドミナントパイドアクアオリーブ','en'=>'Opaline Dominant Pied Aqua Olive','albs'=>'Opaline Pied Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','opaline'=>'opop','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_opaline_pied_dom','tier'=>2],
        'opaline_pied_dom_turquoise'=>['ja'=>'オパーリンドミナントパイドターコイズ','en'=>'Opaline Dominant Pied Turquoise','albs'=>'Opaline Pied Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'dd','opaline'=>'opop','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_opaline_pied_dom','tier'=>2],
        'opaline_pied_dom_turquoise_dark'=>['ja'=>'オパーリンドミナントパイドターコイズダーク','en'=>'Opaline Dominant Pied Turquoise Dark','albs'=>'Opaline Pied Medium Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'Dd','opaline'=>'opop','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_opaline_pied_dom','tier'=>2],
        'opaline_pied_dom_turquoise_olive'=>['ja'=>'オパーリンドミナントパイドターコイズオリーブ','en'=>'Opaline Dominant Pied Turquoise Olive','albs'=>'Opaline Pied Dark Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'DD','opaline'=>'opop','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_opaline_pied_dom','tier'=>2],
        'opaline_pied_dom_seagreen'=>['ja'=>'オパーリンドミナントパイドシーグリーン','en'=>'Opaline Dominant Pied Seagreen','albs'=>'Opaline Pied Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'dd','opaline'=>'opop','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_opaline_pied_dom','tier'=>2],
        'opaline_pied_dom_seagreen_dark'=>['ja'=>'オパーリンドミナントパイドシーグリーンダーク','en'=>'Opaline Dominant Pied Seagreen Dark','albs'=>'Opaline Pied Medium Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'Dd','opaline'=>'opop','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_opaline_pied_dom','tier'=>2],
        'opaline_pied_dom_seagreen_olive'=>['ja'=>'オパーリンドミナントパイドシーグリーンオリーブ','en'=>'Opaline Dominant Pied Seagreen Olive','albs'=>'Opaline Pied Dark Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'DD','opaline'=>'opop','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_opaline_pied_dom','tier'=>2],
        // ============================================================
        // TIER 2: Opaline + Orangefaced（12色）#205-216
        // ============================================================
        'opaline_orangefaced_green'=>['ja'=>'オパーリンオレンジフェイスグリーン','en'=>'Opaline Orangefaced Green','albs'=>'Opaline Orangefaced Green','genotype'=>['parblue'=>'++','dark'=>'dd','opaline'=>'opop','orangeface'=>'ofof'],'eye'=>'black','category'=>'tier2_opaline_orangeface','tier'=>2],
        'opaline_orangefaced_darkgreen'=>['ja'=>'オパーリンオレンジフェイスダークグリーン','en'=>'Opaline Orangefaced Dark Green','albs'=>'Opaline Orangefaced Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','opaline'=>'opop','orangeface'=>'ofof'],'eye'=>'black','category'=>'tier2_opaline_orangeface','tier'=>2],
        'opaline_orangefaced_olive'=>['ja'=>'オパーリンオレンジフェイスオリーブ','en'=>'Opaline Orangefaced Olive','albs'=>'Opaline Orangefaced Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','opaline'=>'opop','orangeface'=>'ofof'],'eye'=>'black','category'=>'tier2_opaline_orangeface','tier'=>2],
        'opaline_yellowfaced_aqua'=>['ja'=>'オパーリンイエローフェイスアクア','en'=>'Opaline Yellowfaced Aqua','albs'=>'Opaline Yellowfaced Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','opaline'=>'opop','orangeface'=>'ofof'],'eye'=>'black','category'=>'tier2_opaline_orangeface','tier'=>2],
        'opaline_yellowfaced_aqua_dark'=>['ja'=>'オパーリンイエローフェイスアクアダーク','en'=>'Opaline Yellowfaced Aqua Dark','albs'=>'Opaline Yellowfaced Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','opaline'=>'opop','orangeface'=>'ofof'],'eye'=>'black','category'=>'tier2_opaline_orangeface','tier'=>2],
        'opaline_yellowfaced_aqua_olive'=>['ja'=>'オパーリンイエローフェイスアクアオリーブ','en'=>'Opaline Yellowfaced Aqua Olive','albs'=>'Opaline Yellowfaced Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','opaline'=>'opop','orangeface'=>'ofof'],'eye'=>'black','category'=>'tier2_opaline_orangeface','tier'=>2],
        'opaline_yellowfaced_turquoise'=>['ja'=>'オパーリンイエローフェイスターコイズ','en'=>'Opaline Yellowfaced Turquoise','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','opaline'=>'opop','orangeface'=>'ofof'],'eye'=>'black','category'=>'tier2_opaline_orangeface','tier'=>2],
        'opaline_yellowfaced_turquoise_dark'=>['ja'=>'オパーリンイエローフェイスターコイズダーク','en'=>'Opaline Yellowfaced Turquoise Dark','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','opaline'=>'opop','orangeface'=>'ofof'],'eye'=>'black','category'=>'tier2_opaline_orangeface','tier'=>2],
        'opaline_yellowfaced_turquoise_olive'=>['ja'=>'オパーリンイエローフェイスターコイズオリーブ','en'=>'Opaline Yellowfaced Turquoise Olive','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','opaline'=>'opop','orangeface'=>'ofof'],'eye'=>'black','category'=>'tier2_opaline_orangeface','tier'=>2],
        'opaline_yellowfaced_seagreen'=>['ja'=>'オパーリンイエローフェイスシーグリーン','en'=>'Opaline Yellowfaced Seagreen','albs'=>'Opaline Yellowfaced Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'dd','opaline'=>'opop','orangeface'=>'ofof'],'eye'=>'black','category'=>'tier2_opaline_orangeface','tier'=>2],
        'opaline_yellowfaced_seagreen_dark'=>['ja'=>'オパーリンイエローフェイスシーグリーンダーク','en'=>'Opaline Yellowfaced Seagreen Dark','albs'=>'Opaline Yellowfaced Medium Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'Dd','opaline'=>'opop','orangeface'=>'ofof'],'eye'=>'black','category'=>'tier2_opaline_orangeface','tier'=>2],
        'opaline_yellowfaced_seagreen_olive'=>['ja'=>'オパーリンイエローフェイスシーグリーンオリーブ','en'=>'Opaline Yellowfaced Seagreen Olive','albs'=>'Opaline Yellowfaced Dark Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'DD','opaline'=>'opop','orangeface'=>'ofof'],'eye'=>'black','category'=>'tier2_opaline_orangeface','tier'=>2],
        // ============================================================
        // TIER 2: Opaline + Edged（12色）#217-228
        // ============================================================
        'opaline_edged_green'=>['ja'=>'オパーリンエッジドグリーン','en'=>'Opaline Edged Green','albs'=>'Opaline Edged Dilute Green','genotype'=>['parblue'=>'++','dark'=>'dd','opaline'=>'opop','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_opaline_edged','tier'=>2],
        'opaline_edged_darkgreen'=>['ja'=>'オパーリンエッジドダークグリーン','en'=>'Opaline Edged Dark Green','albs'=>'Opaline Edged Dilute Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','opaline'=>'opop','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_opaline_edged','tier'=>2],
        'opaline_edged_olive'=>['ja'=>'オパーリンエッジドオリーブ','en'=>'Opaline Edged Olive','albs'=>'Opaline Edged Dilute Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','opaline'=>'opop','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_opaline_edged','tier'=>2],
        'opaline_edged_aqua'=>['ja'=>'オパーリンエッジドアクア','en'=>'Opaline Edged Aqua','albs'=>'Opaline Edged Dilute Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','opaline'=>'opop','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_opaline_edged','tier'=>2],
        'opaline_edged_aqua_dark'=>['ja'=>'オパーリンエッジドアクアダーク','en'=>'Opaline Edged Aqua Dark','albs'=>'Opaline Edged Dilute Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','opaline'=>'opop','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_opaline_edged','tier'=>2],
        'opaline_edged_aqua_olive'=>['ja'=>'オパーリンエッジドアクアオリーブ','en'=>'Opaline Edged Aqua Olive','albs'=>'Opaline Edged Dilute Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','opaline'=>'opop','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_opaline_edged','tier'=>2],
        'opaline_edged_turquoise'=>['ja'=>'オパーリンエッジドターコイズ','en'=>'Opaline Edged Turquoise','albs'=>'Opaline Edged Dilute Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'dd','opaline'=>'opop','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_opaline_edged','tier'=>2],
        'opaline_edged_turquoise_dark'=>['ja'=>'オパーリンエッジドターコイズダーク','en'=>'Opaline Edged Turquoise Dark','albs'=>'Opaline Edged Dilute Medium Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'Dd','opaline'=>'opop','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_opaline_edged','tier'=>2],
        'opaline_edged_turquoise_olive'=>['ja'=>'オパーリンエッジドターコイズオリーブ','en'=>'Opaline Edged Turquoise Olive','albs'=>'Opaline Edged Dilute Dark Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'DD','opaline'=>'opop','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_opaline_edged','tier'=>2],
        'opaline_edged_seagreen'=>['ja'=>'オパーリンエッジドシーグリーン','en'=>'Opaline Edged Seagreen','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','opaline'=>'opop','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_opaline_edged','tier'=>2],
        'opaline_edged_seagreen_dark'=>['ja'=>'オパーリンエッジドシーグリーンダーク','en'=>'Opaline Edged Seagreen Dark','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','opaline'=>'opop','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_opaline_edged','tier'=>2],
        'opaline_edged_seagreen_olive'=>['ja'=>'オパーリンエッジドシーグリーンオリーブ','en'=>'Opaline Edged Seagreen Olive','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','opaline'=>'opop','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_opaline_edged','tier'=>2],
        // ============================================================
        // TIER 2: Violet + Pied Dom
        // ============================================================
        'violet_pied_dom_aqua'=>['ja'=>'バイオレットドミナントパイドアクア','en'=>'Violet Dominant Pied Aqua','albs'=>'Violet Pied Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','violet'=>'Vv','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_violet_pied_dom','tier'=>2],
        'violet_pied_dom_aqua_dark'=>['ja'=>'バイオレットドミナントパイドアクアダーク','en'=>'Violet Dominant Pied Aqua Dark','albs'=>'Violet Pied Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','violet'=>'Vv','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_violet_pied_dom','tier'=>2],
        'violet_pied_dom_aqua_olive'=>['ja'=>'バイオレットドミナントパイドアクアオリーブ','en'=>'Violet Dominant Pied Aqua Olive','albs'=>'Violet Pied Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','violet'=>'Vv','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_violet_pied_dom','tier'=>2],
        'violet_pied_dom_turquoise'=>['ja'=>'バイオレットドミナントパイドターコイズ','en'=>'Violet Dominant Pied Turquoise','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','violet'=>'Vv','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_violet_pied_dom','tier'=>2],
        'violet_pied_dom_turquoise_dark'=>['ja'=>'バイオレットドミナントパイドターコイズダーク','en'=>'Violet Dominant Pied Turquoise Dark','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','violet'=>'Vv','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_violet_pied_dom','tier'=>2],
        'violet_pied_dom_turquoise_olive'=>['ja'=>'バイオレットドミナントパイドターコイズオリーブ','en'=>'Violet Dominant Pied Turquoise Olive','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','violet'=>'Vv','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_violet_pied_dom','tier'=>2],
        'violet_pied_dom_seagreen'=>['ja'=>'バイオレットドミナントパイドシーグリーン','en'=>'Violet Dominant Pied Seagreen','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','violet'=>'Vv','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_violet_pied_dom','tier'=>2],
        'violet_pied_dom_seagreen_dark'=>['ja'=>'バイオレットドミナントパイドシーグリーンダーク','en'=>'Violet Dominant Pied Seagreen Dark','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','violet'=>'Vv','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_violet_pied_dom','tier'=>2],
        'violet_pied_dom_seagreen_olive'=>['ja'=>'バイオレットドミナントパイドシーグリーンオリーブ','en'=>'Violet Dominant Pied Seagreen Olive','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','violet'=>'Vv','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_violet_pied_dom','tier'=>2],
        // ============================================================
        // TIER 2: Violet + Edged
        // ============================================================
        'violet_edged_aqua'=>['ja'=>'バイオレットエッジドアクア','en'=>'Violet Edged Aqua','albs'=>'Violet Edged Dilute Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','violet'=>'Vv','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_violet_edged','tier'=>2],
        'violet_edged_aqua_dark'=>['ja'=>'バイオレットエッジドアクアダーク','en'=>'Violet Edged Aqua Dark','albs'=>'Violet Edged Dilute Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','violet'=>'Vv','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_violet_edged','tier'=>2],
        'violet_edged_aqua_olive'=>['ja'=>'バイオレットエッジドアクアオリーブ','en'=>'Violet Edged Aqua Olive','albs'=>'Violet Edged Dilute Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','violet'=>'Vv','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_violet_edged','tier'=>2],
        'violet_edged_turquoise'=>['ja'=>'バイオレットエッジドターコイズ','en'=>'Violet Edged Turquoise','albs'=>'Violet Edged Dilute Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'dd','violet'=>'Vv','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_violet_edged','tier'=>2],
        'violet_edged_turquoise_dark'=>['ja'=>'バイオレットエッジドターコイズダーク','en'=>'Violet Edged Turquoise Dark','albs'=>'Violet Edged Dilute Medium Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'Dd','violet'=>'Vv','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_violet_edged','tier'=>2],
        'violet_edged_turquoise_olive'=>['ja'=>'バイオレットエッジドターコイズオリーブ','en'=>'Violet Edged Turquoise Olive','albs'=>'Violet Edged Dilute Dark Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'DD','violet'=>'Vv','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_violet_edged','tier'=>2],
        'violet_edged_seagreen'=>['ja'=>'バイオレットエッジドシーグリーン','en'=>'Violet Edged Seagreen','albs'=>'Violet Edged Dilute Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'dd','violet'=>'Vv','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_violet_edged','tier'=>2],
        'violet_edged_seagreen_dark'=>['ja'=>'バイオレットエッジドシーグリーンダーク','en'=>'Violet Edged Seagreen Dark','albs'=>'Violet Edged Dilute Medium Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'Dd','violet'=>'Vv','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_violet_edged','tier'=>2],
        'violet_edged_seagreen_olive'=>['ja'=>'バイオレットエッジドシーグリーンオリーブ','en'=>'Violet Edged Seagreen Olive','albs'=>'Violet Edged Dilute Dark Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'DD','violet'=>'Vv','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_violet_edged','tier'=>2],
        // ============================================================
        // TIER 2: Pied Dom + Cinnamon（12色）#245-256
        // ============================================================
        'pied_dom_cinnamon_green'=>['ja'=>'ドミナントパイドシナモングリーン','en'=>'Dominant Pied Cinnamon Green','albs'=>'Pied American Cinnamon Green','genotype'=>['parblue'=>'++','dark'=>'dd','pied_dom'=>'Pi+','cinnamon'=>'cincin'],'eye'=>'black','category'=>'tier2_pied_dom_cinnamon','tier'=>2],
        'pied_dom_cinnamon_darkgreen'=>['ja'=>'ドミナントパイドシナモンダークグリーン','en'=>'Dominant Pied Cinnamon Dark Green','albs'=>'Pied American Cinnamon Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','pied_dom'=>'Pi+','cinnamon'=>'cincin'],'eye'=>'black','category'=>'tier2_pied_dom_cinnamon','tier'=>2],
        'pied_dom_cinnamon_olive'=>['ja'=>'ドミナントパイドシナモンオリーブ','en'=>'Dominant Pied Cinnamon Olive','albs'=>'Pied American Cinnamon Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','pied_dom'=>'Pi+','cinnamon'=>'cincin'],'eye'=>'black','category'=>'tier2_pied_dom_cinnamon','tier'=>2],
        'pied_dom_cinnamon_aqua'=>['ja'=>'ドミナントパイドシナモンアクア','en'=>'Dominant Pied Cinnamon Aqua','albs'=>'Pied American Cinnamon Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','pied_dom'=>'Pi+','cinnamon'=>'cincin'],'eye'=>'black','category'=>'tier2_pied_dom_cinnamon','tier'=>2],
        'pied_dom_cinnamon_aqua_dark'=>['ja'=>'ドミナントパイドシナモンアクアダーク','en'=>'Dominant Pied Cinnamon Aqua Dark','albs'=>'Pied American Cinnamon Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','pied_dom'=>'Pi+','cinnamon'=>'cincin'],'eye'=>'black','category'=>'tier2_pied_dom_cinnamon','tier'=>2],
        'pied_dom_cinnamon_aqua_olive'=>['ja'=>'ドミナントパイドシナモンアクアオリーブ','en'=>'Dominant Pied Cinnamon Aqua Olive','albs'=>'Pied American Cinnamon Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','pied_dom'=>'Pi+','cinnamon'=>'cincin'],'eye'=>'black','category'=>'tier2_pied_dom_cinnamon','tier'=>2],
        'pied_dom_cinnamon_turquoise'=>['ja'=>'ドミナントパイドシナモンターコイズ','en'=>'Dominant Pied Cinnamon Turquoise','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','pied_dom'=>'Pi+','cinnamon'=>'cincin'],'eye'=>'black','category'=>'tier2_pied_dom_cinnamon','tier'=>2],
        'pied_dom_cinnamon_turquoise_dark'=>['ja'=>'ドミナントパイドシナモンターコイズダーク','en'=>'Dominant Pied Cinnamon Turquoise Dark','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','pied_dom'=>'Pi+','cinnamon'=>'cincin'],'eye'=>'black','category'=>'tier2_pied_dom_cinnamon','tier'=>2],
        'pied_dom_cinnamon_turquoise_olive'=>['ja'=>'ドミナントパイドシナモンターコイズオリーブ','en'=>'Dominant Pied Cinnamon Turquoise Olive','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','pied_dom'=>'Pi+','cinnamon'=>'cincin'],'eye'=>'black','category'=>'tier2_pied_dom_cinnamon','tier'=>2],
        'pied_dom_cinnamon_seagreen'=>['ja'=>'ドミナントパイドシナモンシーグリーン','en'=>'Dominant Pied Cinnamon Seagreen','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','pied_dom'=>'Pi+','cinnamon'=>'cincin'],'eye'=>'black','category'=>'tier2_pied_dom_cinnamon','tier'=>2],
        'pied_dom_cinnamon_seagreen_dark'=>['ja'=>'ドミナントパイドシナモンシーグリーンダーク','en'=>'Dominant Pied Cinnamon Seagreen Dark','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','pied_dom'=>'Pi+','cinnamon'=>'cincin'],'eye'=>'black','category'=>'tier2_pied_dom_cinnamon','tier'=>2],
        'pied_dom_cinnamon_seagreen_olive'=>['ja'=>'ドミナントパイドシナモンシーグリーンオリーブ','en'=>'Dominant Pied Cinnamon Seagreen Olive','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','pied_dom'=>'Pi+','cinnamon'=>'cincin'],'eye'=>'black','category'=>'tier2_pied_dom_cinnamon','tier'=>2],
        // ============================================================
        // TIER 2: Pied Dom + Pallid（12色）#257-268
        // ============================================================
        'pied_dom_pallid_green'=>['ja'=>'ドミナントパイドパリッドグリーン','en'=>'Dominant Pied Pallid Green','albs'=>'Pied Australian Cinnamon Green','genotype'=>['parblue'=>'++','dark'=>'dd','pied_dom'=>'Pi+','ino'=>'pldpld'],'eye'=>'black','category'=>'tier2_pied_dom_pallid','tier'=>2],
        'pied_dom_pallid_darkgreen'=>['ja'=>'ドミナントパイドパリッドダークグリーン','en'=>'Dominant Pied Pallid Dark Green','albs'=>'Pied Australian Cinnamon Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','pied_dom'=>'Pi+','ino'=>'pldpld'],'eye'=>'black','category'=>'tier2_pied_dom_pallid','tier'=>2],
        'pied_dom_pallid_olive'=>['ja'=>'ドミナントパイドパリッドオリーブ','en'=>'Dominant Pied Pallid Olive','albs'=>'Pied Australian Cinnamon Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','pied_dom'=>'Pi+','ino'=>'pldpld'],'eye'=>'black','category'=>'tier2_pied_dom_pallid','tier'=>2],
        'pied_dom_pallid_aqua'=>['ja'=>'ドミナントパイドパリッドアクア','en'=>'Dominant Pied Pallid Aqua','albs'=>'Pied Australian Cinnamon Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','pied_dom'=>'Pi+','ino'=>'pldpld'],'eye'=>'black','category'=>'tier2_pied_dom_pallid','tier'=>2],
        'pied_dom_pallid_aqua_dark'=>['ja'=>'ドミナントパイドパリッドアクアダーク','en'=>'Dominant Pied Pallid Aqua Dark','albs'=>'Pied Australian Cinnamon Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','pied_dom'=>'Pi+','ino'=>'pldpld'],'eye'=>'black','category'=>'tier2_pied_dom_pallid','tier'=>2],
        'pied_dom_pallid_aqua_olive'=>['ja'=>'ドミナントパイドパリッドアクアオリーブ','en'=>'Dominant Pied Pallid Aqua Olive','albs'=>'Pied Australian Cinnamon Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','pied_dom'=>'Pi+','ino'=>'pldpld'],'eye'=>'black','category'=>'tier2_pied_dom_pallid','tier'=>2],
        'pied_dom_pallid_turquoise'=>['ja'=>'ドミナントパイドパリッドターコイズ','en'=>'Dominant Pied Pallid Turquoise','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','pied_dom'=>'Pi+','ino'=>'pldpld'],'eye'=>'black','category'=>'tier2_pied_dom_pallid','tier'=>2],
        'pied_dom_pallid_turquoise_dark'=>['ja'=>'ドミナントパイドパリッドターコイズダーク','en'=>'Dominant Pied Pallid Turquoise Dark','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','pied_dom'=>'Pi+','ino'=>'pldpld'],'eye'=>'black','category'=>'tier2_pied_dom_pallid','tier'=>2],
        'pied_dom_pallid_turquoise_olive'=>['ja'=>'ドミナントパイドパリッドターコイズオリーブ','en'=>'Dominant Pied Pallid Turquoise Olive','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','pied_dom'=>'Pi+','ino'=>'pldpld'],'eye'=>'black','category'=>'tier2_pied_dom_pallid','tier'=>2],
        'pied_dom_pallid_seagreen'=>['ja'=>'ドミナントパイドパリッドシーグリーン','en'=>'Dominant Pied Pallid Seagreen','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','pied_dom'=>'Pi+','ino'=>'pldpld'],'eye'=>'black','category'=>'tier2_pied_dom_pallid','tier'=>2],
        'pied_dom_pallid_seagreen_dark'=>['ja'=>'ドミナントパイドパリッドシーグリーンダーク','en'=>'Dominant Pied Pallid Seagreen Dark','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','pied_dom'=>'Pi+','ino'=>'pldpld'],'eye'=>'black','category'=>'tier2_pied_dom_pallid','tier'=>2],
        'pied_dom_pallid_seagreen_olive'=>['ja'=>'ドミナントパイドパリッドシーグリーンオリーブ','en'=>'Dominant Pied Pallid Seagreen Olive','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','pied_dom'=>'Pi+','ino'=>'pldpld'],'eye'=>'black','category'=>'tier2_pied_dom_pallid','tier'=>2],
        // ============================================================
        // TIER 2: Pied Dom + Orangefaced（12色）#269-280
        // ============================================================
        'pied_dom_orangefaced_green'=>['ja'=>'ドミナントパイドオレンジフェイスグリーン','en'=>'Dominant Pied Orangefaced Green','albs'=>'Pied Orangefaced Green','genotype'=>['parblue'=>'++','dark'=>'dd','pied_dom'=>'Pi+','orangeface'=>'ofof'],'eye'=>'black','category'=>'tier2_pied_dom_orangeface','tier'=>2],
        'pied_dom_orangefaced_darkgreen'=>['ja'=>'ドミナントパイドオレンジフェイスダークグリーン','en'=>'Dominant Pied Orangefaced Dark Green','albs'=>'Pied Orangefaced Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','pied_dom'=>'Pi+','orangeface'=>'ofof'],'eye'=>'black','category'=>'tier2_pied_dom_orangeface','tier'=>2],
        'pied_dom_orangefaced_olive'=>['ja'=>'ドミナントパイドオレンジフェイスオリーブ','en'=>'Dominant Pied Orangefaced Olive','albs'=>'Pied Orangefaced Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','pied_dom'=>'Pi+','orangeface'=>'ofof'],'eye'=>'black','category'=>'tier2_pied_dom_orangeface','tier'=>2],
        'pied_dom_yellowfaced_aqua'=>['ja'=>'ドミナントパイドイエローフェイスアクア','en'=>'Dominant Pied Yellowfaced Aqua','albs'=>'Pied Yellowfaced Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','pied_dom'=>'Pi+','orangeface'=>'ofof'],'eye'=>'black','category'=>'tier2_pied_dom_orangeface','tier'=>2],
        'pied_dom_yellowfaced_aqua_dark'=>['ja'=>'ドミナントパイドイエローフェイスアクアダーク','en'=>'Dominant Pied Yellowfaced Aqua Dark','albs'=>'Pied Yellowfaced Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','pied_dom'=>'Pi+','orangeface'=>'ofof'],'eye'=>'black','category'=>'tier2_pied_dom_orangeface','tier'=>2],
        'pied_dom_yellowfaced_aqua_olive'=>['ja'=>'ドミナントパイドイエローフェイスアクアオリーブ','en'=>'Dominant Pied Yellowfaced Aqua Olive','albs'=>'Pied Yellowfaced Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','pied_dom'=>'Pi+','orangeface'=>'ofof'],'eye'=>'black','category'=>'tier2_pied_dom_orangeface','tier'=>2],
        'pied_dom_yellowfaced_turquoise'=>['ja'=>'ドミナントパイドイエローフェイスターコイズ','en'=>'Dominant Pied Yellowfaced Turquoise','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','pied_dom'=>'Pi+','orangeface'=>'ofof'],'eye'=>'black','category'=>'tier2_pied_dom_orangeface','tier'=>2],
        'pied_dom_yellowfaced_turquoise_dark'=>['ja'=>'ドミナントパイドイエローフェイスターコイズダーク','en'=>'Dominant Pied Yellowfaced Turquoise Dark','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','pied_dom'=>'Pi+','orangeface'=>'ofof'],'eye'=>'black','category'=>'tier2_pied_dom_orangeface','tier'=>2],
        'pied_dom_yellowfaced_turquoise_olive'=>['ja'=>'ドミナントパイドイエローフェイスターコイズオリーブ','en'=>'Dominant Pied Yellowfaced Turquoise Olive','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','pied_dom'=>'Pi+','orangeface'=>'ofof'],'eye'=>'black','category'=>'tier2_pied_dom_orangeface','tier'=>2],
        'pied_dom_yellowfaced_seagreen'=>['ja'=>'ドミナントパイドイエローフェイスシーグリーン','en'=>'Dominant Pied Yellowfaced Seagreen','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','pied_dom'=>'Pi+','orangeface'=>'ofof'],'eye'=>'black','category'=>'tier2_pied_dom_orangeface','tier'=>2],
        'pied_dom_yellowfaced_seagreen_dark'=>['ja'=>'ドミナントパイドイエローフェイスシーグリーンダーク','en'=>'Dominant Pied Yellowfaced Seagreen Dark','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','pied_dom'=>'Pi+','orangeface'=>'ofof'],'eye'=>'black','category'=>'tier2_pied_dom_orangeface','tier'=>2],
        'pied_dom_yellowfaced_seagreen_olive'=>['ja'=>'ドミナントパイドイエローフェイスシーグリーンオリーブ','en'=>'Dominant Pied Yellowfaced Seagreen Olive','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','pied_dom'=>'Pi+','orangeface'=>'ofof'],'eye'=>'black','category'=>'tier2_pied_dom_orangeface','tier'=>2],
        // ============================================================
        // TIER 2: Pied Dom + Edged（12色）#281-292
        // ============================================================
        'pied_dom_edged_green'=>['ja'=>'ドミナントパイドエッジドグリーン','en'=>'Dominant Pied Edged Green','albs'=>'Pied Edged Dilute Green','genotype'=>['parblue'=>'++','dark'=>'dd','pied_dom'=>'Pi+','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_pied_dom_edged','tier'=>2],
        'pied_dom_edged_darkgreen'=>['ja'=>'ドミナントパイドエッジドダークグリーン','en'=>'Dominant Pied Edged Dark Green','albs'=>'Pied Edged Dilute Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','pied_dom'=>'Pi+','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_pied_dom_edged','tier'=>2],
        'pied_dom_edged_olive'=>['ja'=>'ドミナントパイドエッジドオリーブ','en'=>'Dominant Pied Edged Olive','albs'=>'Pied Edged Dilute Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','pied_dom'=>'Pi+','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_pied_dom_edged','tier'=>2],
        'pied_dom_edged_aqua'=>['ja'=>'ドミナントパイドエッジドアクア','en'=>'Dominant Pied Edged Aqua','albs'=>'Pied Edged Dilute Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','pied_dom'=>'Pi+','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_pied_dom_edged','tier'=>2],
        'pied_dom_edged_aqua_dark'=>['ja'=>'ドミナントパイドエッジドアクアダーク','en'=>'Dominant Pied Edged Aqua Dark','albs'=>'Pied Edged Dilute Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','pied_dom'=>'Pi+','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_pied_dom_edged','tier'=>2],
        'pied_dom_edged_aqua_olive'=>['ja'=>'ドミナントパイドエッジドアクアオリーブ','en'=>'Dominant Pied Edged Aqua Olive','albs'=>'Pied Edged Dilute Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','pied_dom'=>'Pi+','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_pied_dom_edged','tier'=>2],
        'pied_dom_edged_turquoise'=>['ja'=>'ドミナントパイドエッジドターコイズ','en'=>'Dominant Pied Edged Turquoise','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','pied_dom'=>'Pi+','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_pied_dom_edged','tier'=>2],
        'pied_dom_edged_turquoise_dark'=>['ja'=>'ドミナントパイドエッジドターコイズダーク','en'=>'Dominant Pied Edged Turquoise Dark','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','pied_dom'=>'Pi+','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_pied_dom_edged','tier'=>2],
        'pied_dom_edged_turquoise_olive'=>['ja'=>'ドミナントパイドエッジドターコイズオリーブ','en'=>'Dominant Pied Edged Turquoise Olive','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','pied_dom'=>'Pi+','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_pied_dom_edged','tier'=>2],
        'pied_dom_edged_seagreen'=>['ja'=>'ドミナントパイドエッジドシーグリーン','en'=>'Dominant Pied Edged Seagreen','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','pied_dom'=>'Pi+','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_pied_dom_edged','tier'=>2],
        'pied_dom_edged_seagreen_dark'=>['ja'=>'ドミナントパイドエッジドシーグリーンダーク','en'=>'Dominant Pied Edged Seagreen Dark','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','pied_dom'=>'Pi+','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_pied_dom_edged','tier'=>2],
        'pied_dom_edged_seagreen_olive'=>['ja'=>'ドミナントパイドエッジドシーグリーンオリーブ','en'=>'Dominant Pied Edged Seagreen Olive','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','pied_dom'=>'Pi+','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_pied_dom_edged','tier'=>2],
        // ============================================================
        // TIER 2: Orangefaced + INO（4色）#293-296
        // ============================================================
        'orangefaced_lutino'=>['ja'=>'オレンジフェイスルチノー','en'=>'Orangefaced Lutino','albs'=>'Orangefaced Lutino','genotype'=>['parblue'=>'++','orangeface'=>'ofof','ino'=>'inoino'],'eye'=>'red','category'=>'tier2_orangeface_ino','tier'=>2],
        'yellowfaced_creamino'=>['ja'=>'イエローフェイスクリーミノ','en'=>'Yellowfaced Creamino','albs'=>null,'genotype'=>['parblue'=>'aqaq','orangeface'=>'ofof','ino'=>'inoino'],'eye'=>'red','category'=>'tier2_orangeface_ino','tier'=>2],
        'yellowfaced_creamino_seagreen'=>['ja'=>'イエローフェイスクリーミノシーグリーン','en'=>'Yellowfaced Creamino Seagreen','albs'=>null,'genotype'=>['parblue'=>'tqaq','orangeface'=>'ofof','ino'=>'inoino'],'eye'=>'red','category'=>'tier2_orangeface_ino','tier'=>2],
        'yellowfaced_pure_white'=>['ja'=>'イエローフェイスピュアホワイト','en'=>'Yellowfaced Pure White','albs'=>null,'genotype'=>['parblue'=>'tqtq','orangeface'=>'ofof','ino'=>'inoino'],'eye'=>'red','category'=>'tier2_orangeface_ino','tier'=>2],
        // ペールヘッドの INO（SF・DF）。Lovebirds Compendium p.391 が "SF / DF pale headed SL ino green" を別の見た目として書き分ける
        // （ペールヘッドは赤いサイッタシンを減らす変異で、SL ino でもサイッタシンは見える: p.325・p.388。docs/evidence.md 2d 節）。
        // 基本色はオレンジフェイスの INO と同じ4つ。名前は generateColorName と同じ。ALBS 区分は未確認なので null
        'sf_paleheaded_lutino'=>['ja'=>'SFペールヘッドルチノー','en'=>'SF Pale Headed Lutino','albs'=>null,'genotype'=>['parblue'=>'++','pale_headed'=>'+ph','ino'=>'inoino'],'eye'=>'red','category'=>'tier2_paleheaded_ino','tier'=>2],
        'paleheaded_lutino'=>['ja'=>'DFペールヘッドルチノー','en'=>'DF Pale Headed Lutino','albs'=>null,'genotype'=>['parblue'=>'++','pale_headed'=>'phph','ino'=>'inoino'],'eye'=>'red','category'=>'tier2_paleheaded_ino','tier'=>2],
        'sf_paleheaded_creamino'=>['ja'=>'SFペールヘッドクリーミノ','en'=>'SF Pale Headed Creamino','albs'=>null,'genotype'=>['parblue'=>'aqaq','pale_headed'=>'+ph','ino'=>'inoino'],'eye'=>'red','category'=>'tier2_paleheaded_ino','tier'=>2],
        'paleheaded_creamino'=>['ja'=>'DFペールヘッドクリーミノ','en'=>'DF Pale Headed Creamino','albs'=>null,'genotype'=>['parblue'=>'aqaq','pale_headed'=>'phph','ino'=>'inoino'],'eye'=>'red','category'=>'tier2_paleheaded_ino','tier'=>2],
        'sf_paleheaded_creamino_seagreen'=>['ja'=>'SFペールヘッドクリーミノシーグリーン','en'=>'SF Pale Headed Creamino Seagreen','albs'=>null,'genotype'=>['parblue'=>'tqaq','pale_headed'=>'+ph','ino'=>'inoino'],'eye'=>'red','category'=>'tier2_paleheaded_ino','tier'=>2],
        'paleheaded_creamino_seagreen'=>['ja'=>'DFペールヘッドクリーミノシーグリーン','en'=>'DF Pale Headed Creamino Seagreen','albs'=>null,'genotype'=>['parblue'=>'tqaq','pale_headed'=>'phph','ino'=>'inoino'],'eye'=>'red','category'=>'tier2_paleheaded_ino','tier'=>2],
        'sf_paleheaded_pure_white'=>['ja'=>'SFペールヘッドピュアホワイト','en'=>'SF Pale Headed Pure White','albs'=>null,'genotype'=>['parblue'=>'tqtq','pale_headed'=>'+ph','ino'=>'inoino'],'eye'=>'red','category'=>'tier2_paleheaded_ino','tier'=>2],
        'paleheaded_pure_white'=>['ja'=>'DFペールヘッドピュアホワイト','en'=>'DF Pale Headed Pure White','albs'=>null,'genotype'=>['parblue'=>'tqtq','pale_headed'=>'phph','ino'=>'inoino'],'eye'=>'red','category'=>'tier2_paleheaded_ino','tier'=>2],
        // ============================================================
        // TIER 2: Orangefaced + Edged（12色）#297-308
        // ============================================================
        'orangefaced_edged_green'=>['ja'=>'オレンジフェイスエッジドグリーン','en'=>'Orangefaced Edged Green','albs'=>'Orangefaced Edged Dilute Green','genotype'=>['parblue'=>'++','dark'=>'dd','orangeface'=>'ofof','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_orangeface_edged','tier'=>2],
        'orangefaced_edged_darkgreen'=>['ja'=>'オレンジフェイスエッジドダークグリーン','en'=>'Orangefaced Edged Dark Green','albs'=>'Orangefaced Edged Dilute Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','orangeface'=>'ofof','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_orangeface_edged','tier'=>2],
        'orangefaced_edged_olive'=>['ja'=>'オレンジフェイスエッジドオリーブ','en'=>'Orangefaced Edged Olive','albs'=>'Orangefaced Edged Dilute Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','orangeface'=>'ofof','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_orangeface_edged','tier'=>2],
        'yellowfaced_edged_aqua'=>['ja'=>'イエローフェイスエッジドアクア','en'=>'Yellowfaced Edged Aqua','albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'dd','orangeface'=>'ofof','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_orangeface_edged','tier'=>2],
        'yellowfaced_edged_aqua_dark'=>['ja'=>'イエローフェイスエッジドアクアダーク','en'=>'Yellowfaced Edged Aqua Dark','albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'Dd','orangeface'=>'ofof','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_orangeface_edged','tier'=>2],
        'yellowfaced_edged_aqua_olive'=>['ja'=>'イエローフェイスエッジドアクアオリーブ','en'=>'Yellowfaced Edged Aqua Olive','albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'DD','orangeface'=>'ofof','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_orangeface_edged','tier'=>2],
        'yellowfaced_edged_turquoise'=>['ja'=>'イエローフェイスエッジドターコイズ','en'=>'Yellowfaced Edged Turquoise','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','orangeface'=>'ofof','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_orangeface_edged','tier'=>2],
        'yellowfaced_edged_turquoise_dark'=>['ja'=>'イエローフェイスエッジドターコイズダーク','en'=>'Yellowfaced Edged Turquoise Dark','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','orangeface'=>'ofof','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_orangeface_edged','tier'=>2],
        'yellowfaced_edged_turquoise_olive'=>['ja'=>'イエローフェイスエッジドターコイズオリーブ','en'=>'Yellowfaced Edged Turquoise Olive','albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','orangeface'=>'ofof','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_orangeface_edged','tier'=>2],
        'yellowfaced_edged_seagreen'=>['ja'=>'イエローフェイスエッジドシーグリーン','en'=>'Yellowfaced Edged Seagreen','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','orangeface'=>'ofof','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_orangeface_edged','tier'=>2],
        'yellowfaced_edged_seagreen_dark'=>['ja'=>'イエローフェイスエッジドシーグリーンダーク','en'=>'Yellowfaced Edged Seagreen Dark','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','orangeface'=>'ofof','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_orangeface_edged','tier'=>2],
        'yellowfaced_edged_seagreen_olive'=>['ja'=>'イエローフェイスエッジドシーグリーンオリーブ','en'=>'Yellowfaced Edged Seagreen Olive','albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','orangeface'=>'ofof','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_orangeface_edged','tier'=>2],
        // グリーン系のバイオレット（1因子・2因子）と、ブルー系のバイオレット2因子。上のブルー系1因子の各色と同じ組み合わせ。
        // 名前は generateColorName と同じ。出典 Lovebirds Compendium pp.551–560（docs/evidence.md 2c 節）。
        // ALBS 名: ALBS の区分表（ALBS_PEACHFACED_CLASSES）に Violet Green・Opaline Violet Green・Pied Violet Green の区分がある
        // 1因子の色に付ける（「品評会に出せない」p.552 は出典の側の規則で、ALBS の区分とは別）。エッジドのグリーン系バイオレットは
        // 区分表に無いので null。2因子（DF）はブルー系と同じく ALBS 区分が未確認なので null
        'df_violet_aqua'=>['ja'=>'DFバイオレットアクア','en'=>'DF Violet Aqua','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'aqaq','dark'=>'dd'],'eye'=>'black','category'=>'violet'],
        'violet_green'=>['ja'=>'バイオレットグリーン','en'=>'Violet Green','albs'=>'Violet Green','genotype'=>['dark'=>'dd','violet'=>'Vv'],'eye'=>'black','category'=>'violet'],
        'df_violet_green'=>['ja'=>'DFバイオレットグリーン','en'=>'DF Violet Green','albs'=>null,'genotype'=>['violet'=>'VV','dark'=>'dd'],'eye'=>'black','category'=>'violet'],
        'df_violet_aqua_dark'=>['ja'=>'DFバイオレットアクアダーク','en'=>'DF Violet Aqua Dark','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'aqaq','dark'=>'Dd'],'eye'=>'black','category'=>'violet'],
        'violet_darkgreen'=>['ja'=>'バイオレットダークグリーン','en'=>'Violet Dark Green','albs'=>'Violet Medium Green','genotype'=>['dark'=>'Dd','violet'=>'Vv'],'eye'=>'black','category'=>'violet'],
        'df_violet_darkgreen'=>['ja'=>'DFバイオレットダークグリーン','en'=>'DF Violet Dark Green','albs'=>null,'genotype'=>['violet'=>'VV','dark'=>'Dd'],'eye'=>'black','category'=>'violet'],
        'df_violet_aqua_olive'=>['ja'=>'DFバイオレットアクアオリーブ','en'=>'DF Violet Aqua Olive','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'aqaq','dark'=>'DD'],'eye'=>'black','category'=>'violet'],
        'violet_olive'=>['ja'=>'バイオレットオリーブ','en'=>'Violet Olive','albs'=>'Violet Dark Green','genotype'=>['dark'=>'DD','violet'=>'Vv'],'eye'=>'black','category'=>'violet'],
        'df_violet_olive'=>['ja'=>'DFバイオレットオリーブ','en'=>'DF Violet Olive','albs'=>null,'genotype'=>['violet'=>'VV','dark'=>'DD'],'eye'=>'black','category'=>'violet'],
        'df_violet_turquoise'=>['ja'=>'DFバイオレットターコイズ','en'=>'DF Violet Turquoise','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqtq','dark'=>'dd'],'eye'=>'black','category'=>'violet'],
        'df_violet_turquoise_dark'=>['ja'=>'DFバイオレットターコイズダーク','en'=>'DF Violet Turquoise Dark','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqtq','dark'=>'Dd'],'eye'=>'black','category'=>'violet'],
        'df_violet_turquoise_olive'=>['ja'=>'DFバイオレットターコイズオリーブ','en'=>'DF Violet Turquoise Olive','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqtq','dark'=>'DD'],'eye'=>'black','category'=>'violet'],
        'df_violet_seagreen'=>['ja'=>'DFバイオレットシーグリーン','en'=>'DF Violet Seagreen','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqaq','dark'=>'dd'],'eye'=>'black','category'=>'violet'],
        'df_violet_seagreen_dark'=>['ja'=>'DFバイオレットシーグリーンダーク','en'=>'DF Violet Seagreen Dark','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqaq','dark'=>'Dd'],'eye'=>'black','category'=>'violet'],
        'df_violet_seagreen_olive'=>['ja'=>'DFバイオレットシーグリーンオリーブ','en'=>'DF Violet Seagreen Olive','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqaq','dark'=>'DD'],'eye'=>'black','category'=>'violet'],
        'opaline_df_violet_aqua'=>['ja'=>'オパーリンDFバイオレットアクア','en'=>'Opaline DF Violet Aqua','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'aqaq','dark'=>'dd','opaline'=>'opop'],'eye'=>'black','category'=>'tier2_opaline_violet','tier'=>2],
        'opaline_violet_green'=>['ja'=>'オパーリンバイオレットグリーン','en'=>'Opaline Violet Green','albs'=>'Opaline Violet Green','genotype'=>['dark'=>'dd','opaline'=>'opop','violet'=>'Vv'],'eye'=>'black','category'=>'tier2_opaline_violet','tier'=>2],
        'opaline_df_violet_green'=>['ja'=>'オパーリンDFバイオレットグリーン','en'=>'Opaline DF Violet Green','albs'=>null,'genotype'=>['violet'=>'VV','dark'=>'dd','opaline'=>'opop'],'eye'=>'black','category'=>'tier2_opaline_violet','tier'=>2],
        'opaline_df_violet_aqua_dark'=>['ja'=>'オパーリンDFバイオレットアクアダーク','en'=>'Opaline DF Violet Aqua Dark','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'aqaq','dark'=>'Dd','opaline'=>'opop'],'eye'=>'black','category'=>'tier2_opaline_violet','tier'=>2],
        'opaline_violet_darkgreen'=>['ja'=>'オパーリンバイオレットダークグリーン','en'=>'Opaline Violet Dark Green','albs'=>'Opaline Violet Medium Green','genotype'=>['dark'=>'Dd','opaline'=>'opop','violet'=>'Vv'],'eye'=>'black','category'=>'tier2_opaline_violet','tier'=>2],
        'opaline_df_violet_darkgreen'=>['ja'=>'オパーリンDFバイオレットダークグリーン','en'=>'Opaline DF Violet Dark Green','albs'=>null,'genotype'=>['violet'=>'VV','dark'=>'Dd','opaline'=>'opop'],'eye'=>'black','category'=>'tier2_opaline_violet','tier'=>2],
        'opaline_df_violet_aqua_olive'=>['ja'=>'オパーリンDFバイオレットアクアオリーブ','en'=>'Opaline DF Violet Aqua Olive','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'aqaq','dark'=>'DD','opaline'=>'opop'],'eye'=>'black','category'=>'tier2_opaline_violet','tier'=>2],
        'opaline_violet_olive'=>['ja'=>'オパーリンバイオレットオリーブ','en'=>'Opaline Violet Olive','albs'=>'Opaline Violet Dark Green','genotype'=>['dark'=>'DD','opaline'=>'opop','violet'=>'Vv'],'eye'=>'black','category'=>'tier2_opaline_violet','tier'=>2],
        'opaline_df_violet_olive'=>['ja'=>'オパーリンDFバイオレットオリーブ','en'=>'Opaline DF Violet Olive','albs'=>null,'genotype'=>['violet'=>'VV','dark'=>'DD','opaline'=>'opop'],'eye'=>'black','category'=>'tier2_opaline_violet','tier'=>2],
        'opaline_df_violet_turquoise'=>['ja'=>'オパーリンDFバイオレットターコイズ','en'=>'Opaline DF Violet Turquoise','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqtq','dark'=>'dd','opaline'=>'opop'],'eye'=>'black','category'=>'tier2_opaline_violet','tier'=>2],
        'opaline_df_violet_turquoise_dark'=>['ja'=>'オパーリンDFバイオレットターコイズダーク','en'=>'Opaline DF Violet Turquoise Dark','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqtq','dark'=>'Dd','opaline'=>'opop'],'eye'=>'black','category'=>'tier2_opaline_violet','tier'=>2],
        'opaline_df_violet_turquoise_olive'=>['ja'=>'オパーリンDFバイオレットターコイズオリーブ','en'=>'Opaline DF Violet Turquoise Olive','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqtq','dark'=>'DD','opaline'=>'opop'],'eye'=>'black','category'=>'tier2_opaline_violet','tier'=>2],
        'opaline_df_violet_seagreen'=>['ja'=>'オパーリンDFバイオレットシーグリーン','en'=>'Opaline DF Violet Seagreen','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqaq','dark'=>'dd','opaline'=>'opop'],'eye'=>'black','category'=>'tier2_opaline_violet','tier'=>2],
        'opaline_df_violet_seagreen_dark'=>['ja'=>'オパーリンDFバイオレットシーグリーンダーク','en'=>'Opaline DF Violet Seagreen Dark','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqaq','dark'=>'Dd','opaline'=>'opop'],'eye'=>'black','category'=>'tier2_opaline_violet','tier'=>2],
        'opaline_df_violet_seagreen_olive'=>['ja'=>'オパーリンDFバイオレットシーグリーンオリーブ','en'=>'Opaline DF Violet Seagreen Olive','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqaq','dark'=>'DD','opaline'=>'opop'],'eye'=>'black','category'=>'tier2_opaline_violet','tier'=>2],
        'df_violet_pied_dom_aqua'=>['ja'=>'DFバイオレットドミナントパイドアクア','en'=>'DF Violet Dominant Pied Aqua','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'aqaq','dark'=>'dd','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_violet_pied_dom','tier'=>2],
        'violet_pied_dom_green'=>['ja'=>'バイオレットドミナントパイドグリーン','en'=>'Violet Dominant Pied Green','albs'=>'Violet Pied Green','genotype'=>['dark'=>'dd','violet'=>'Vv','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_violet_pied_dom','tier'=>2],
        'df_violet_pied_dom_green'=>['ja'=>'DFバイオレットドミナントパイドグリーン','en'=>'DF Violet Dominant Pied Green','albs'=>null,'genotype'=>['violet'=>'VV','dark'=>'dd','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_violet_pied_dom','tier'=>2],
        'df_violet_pied_dom_aqua_dark'=>['ja'=>'DFバイオレットドミナントパイドアクアダーク','en'=>'DF Violet Dominant Pied Aqua Dark','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'aqaq','dark'=>'Dd','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_violet_pied_dom','tier'=>2],
        'violet_pied_dom_darkgreen'=>['ja'=>'バイオレットドミナントパイドダークグリーン','en'=>'Violet Dominant Pied Dark Green','albs'=>'Violet Pied Medium Green','genotype'=>['dark'=>'Dd','violet'=>'Vv','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_violet_pied_dom','tier'=>2],
        'df_violet_pied_dom_darkgreen'=>['ja'=>'DFバイオレットドミナントパイドダークグリーン','en'=>'DF Violet Dominant Pied Dark Green','albs'=>null,'genotype'=>['violet'=>'VV','dark'=>'Dd','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_violet_pied_dom','tier'=>2],
        'df_violet_pied_dom_aqua_olive'=>['ja'=>'DFバイオレットドミナントパイドアクアオリーブ','en'=>'DF Violet Dominant Pied Aqua Olive','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'aqaq','dark'=>'DD','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_violet_pied_dom','tier'=>2],
        'violet_pied_dom_olive'=>['ja'=>'バイオレットドミナントパイドオリーブ','en'=>'Violet Dominant Pied Olive','albs'=>'Violet Pied Dark Green','genotype'=>['dark'=>'DD','violet'=>'Vv','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_violet_pied_dom','tier'=>2],
        'df_violet_pied_dom_olive'=>['ja'=>'DFバイオレットドミナントパイドオリーブ','en'=>'DF Violet Dominant Pied Olive','albs'=>null,'genotype'=>['violet'=>'VV','dark'=>'DD','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_violet_pied_dom','tier'=>2],
        'df_violet_pied_dom_turquoise'=>['ja'=>'DFバイオレットドミナントパイドターコイズ','en'=>'DF Violet Dominant Pied Turquoise','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqtq','dark'=>'dd','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_violet_pied_dom','tier'=>2],
        'df_violet_pied_dom_turquoise_dark'=>['ja'=>'DFバイオレットドミナントパイドターコイズダーク','en'=>'DF Violet Dominant Pied Turquoise Dark','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqtq','dark'=>'Dd','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_violet_pied_dom','tier'=>2],
        'df_violet_pied_dom_turquoise_olive'=>['ja'=>'DFバイオレットドミナントパイドターコイズオリーブ','en'=>'DF Violet Dominant Pied Turquoise Olive','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqtq','dark'=>'DD','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_violet_pied_dom','tier'=>2],
        'df_violet_pied_dom_seagreen'=>['ja'=>'DFバイオレットドミナントパイドシーグリーン','en'=>'DF Violet Dominant Pied Seagreen','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqaq','dark'=>'dd','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_violet_pied_dom','tier'=>2],
        'df_violet_pied_dom_seagreen_dark'=>['ja'=>'DFバイオレットドミナントパイドシーグリーンダーク','en'=>'DF Violet Dominant Pied Seagreen Dark','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqaq','dark'=>'Dd','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_violet_pied_dom','tier'=>2],
        'df_violet_pied_dom_seagreen_olive'=>['ja'=>'DFバイオレットドミナントパイドシーグリーンオリーブ','en'=>'DF Violet Dominant Pied Seagreen Olive','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqaq','dark'=>'DD','pied_dom'=>'Pi+'],'eye'=>'black','category'=>'tier2_violet_pied_dom','tier'=>2],
        'df_violet_edged_aqua'=>['ja'=>'DFバイオレットエッジドアクア','en'=>'DF Violet Edged Aqua','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'aqaq','dark'=>'dd','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_violet_edged','tier'=>2],
        'violet_edged_green'=>['ja'=>'バイオレットエッジドグリーン','en'=>'Violet Edged Green','albs'=>null,'genotype'=>['dark'=>'dd','violet'=>'Vv','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_violet_edged','tier'=>2],
        'df_violet_edged_green'=>['ja'=>'DFバイオレットエッジドグリーン','en'=>'DF Violet Edged Green','albs'=>null,'genotype'=>['violet'=>'VV','dark'=>'dd','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_violet_edged','tier'=>2],
        'df_violet_edged_aqua_dark'=>['ja'=>'DFバイオレットエッジドアクアダーク','en'=>'DF Violet Edged Aqua Dark','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'aqaq','dark'=>'Dd','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_violet_edged','tier'=>2],
        'violet_edged_darkgreen'=>['ja'=>'バイオレットエッジドダークグリーン','en'=>'Violet Edged Dark Green','albs'=>null,'genotype'=>['dark'=>'Dd','violet'=>'Vv','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_violet_edged','tier'=>2],
        'df_violet_edged_darkgreen'=>['ja'=>'DFバイオレットエッジドダークグリーン','en'=>'DF Violet Edged Dark Green','albs'=>null,'genotype'=>['violet'=>'VV','dark'=>'Dd','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_violet_edged','tier'=>2],
        'df_violet_edged_aqua_olive'=>['ja'=>'DFバイオレットエッジドアクアオリーブ','en'=>'DF Violet Edged Aqua Olive','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'aqaq','dark'=>'DD','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_violet_edged','tier'=>2],
        'violet_edged_olive'=>['ja'=>'バイオレットエッジドオリーブ','en'=>'Violet Edged Olive','albs'=>null,'genotype'=>['dark'=>'DD','violet'=>'Vv','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_violet_edged','tier'=>2],
        'df_violet_edged_olive'=>['ja'=>'DFバイオレットエッジドオリーブ','en'=>'DF Violet Edged Olive','albs'=>null,'genotype'=>['violet'=>'VV','dark'=>'DD','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_violet_edged','tier'=>2],
        'df_violet_edged_turquoise'=>['ja'=>'DFバイオレットエッジドターコイズ','en'=>'DF Violet Edged Turquoise','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqtq','dark'=>'dd','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_violet_edged','tier'=>2],
        'df_violet_edged_turquoise_dark'=>['ja'=>'DFバイオレットエッジドターコイズダーク','en'=>'DF Violet Edged Turquoise Dark','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqtq','dark'=>'Dd','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_violet_edged','tier'=>2],
        'df_violet_edged_turquoise_olive'=>['ja'=>'DFバイオレットエッジドターコイズオリーブ','en'=>'DF Violet Edged Turquoise Olive','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqtq','dark'=>'DD','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_violet_edged','tier'=>2],
        'df_violet_edged_seagreen'=>['ja'=>'DFバイオレットエッジドシーグリーン','en'=>'DF Violet Edged Seagreen','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqaq','dark'=>'dd','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_violet_edged','tier'=>2],
        'df_violet_edged_seagreen_dark'=>['ja'=>'DFバイオレットエッジドシーグリーンダーク','en'=>'DF Violet Edged Seagreen Dark','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqaq','dark'=>'Dd','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_violet_edged','tier'=>2],
        'df_violet_edged_seagreen_olive'=>['ja'=>'DFバイオレットエッジドシーグリーンオリーブ','en'=>'DF Violet Edged Seagreen Olive','albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqaq','dark'=>'DD','edged'=>'EdEd'],'eye'=>'black','category'=>'tier2_violet_edged','tier'=>2],
]; // COLOR_DEFINITIONS終了

    /**
     * v7.3.11: 色キー部品の翻訳マップ（SSOT）
     * keyToLabel関数で使用 - PHPとJavaScript両方から参照
     */
    public const COLOR_PART_LABELS = [
        // 基本色
        'green' => ['ja' => 'グリーン', 'en' => 'Green'],
        'darkgreen' => ['ja' => 'ダークグリーン', 'en' => 'Dark Green'],
        'dark' => ['ja' => 'ダーク', 'en' => 'Dark'],
        'olive' => ['ja' => 'オリーブ', 'en' => 'Olive'],
        'aqua' => ['ja' => 'アクア', 'en' => 'Aqua'],
        'turquoise' => ['ja' => 'ターコイズ', 'en' => 'Turquoise'],
        'seagreen' => ['ja' => 'シーグリーン', 'en' => 'Seagreen'],
        // INO系
        'lutino' => ['ja' => 'ルチノー', 'en' => 'Lutino'],
        'creamino' => ['ja' => 'クリーミノ', 'en' => 'Creamino'],
        'pure' => ['ja' => 'ピュア', 'en' => 'Pure'],
        'white' => ['ja' => 'ホワイト', 'en' => 'White'],
        'ino' => ['ja' => 'イノ', 'en' => 'Ino'],
        // 変異
        'opaline' => ['ja' => 'オパーリン', 'en' => 'Opaline'],
        'cinnamon' => ['ja' => 'シナモン', 'en' => 'Cinnamon'],
        'pallid' => ['ja' => 'パリッド', 'en' => 'Pallid'],
        'fallow' => ['ja' => 'ファロー', 'en' => 'Fallow'],
        'pale' => ['ja' => 'ペール', 'en' => 'Pale'],
        'bronze' => ['ja' => 'ブロンズ', 'en' => 'Bronze'],
        'dilute' => ['ja' => 'ダイリュート', 'en' => 'Dilute'],
        'edged' => ['ja' => 'エッジド', 'en' => 'Edged'],
        'violet' => ['ja' => 'バイオレット', 'en' => 'Violet'],
        'pied' => ['ja' => 'パイド', 'en' => 'Pied'],
        'rec' => ['ja' => 'レセッシブ', 'en' => 'Recessive'],
        'dom' => ['ja' => 'ドミナント', 'en' => 'Dominant'],
        'orangeface' => ['ja' => 'オレンジフェイス', 'en' => 'Orangefaced'],
        'yellowface' => ['ja' => 'イエローフェイス', 'en' => 'Yellowfaced'],
        'headed' => ['ja' => 'ヘッド', 'en' => 'Headed'],
        // 色キーで1語になっている部分（paleheaded_… / orangefaced_… / yellowfaced_…）
        'paleheaded' => ['ja' => 'ペールヘッド', 'en' => 'Pale Headed'],
        'orangefaced' => ['ja' => 'オレンジフェイス', 'en' => 'Orangefaced'],
        'yellowfaced' => ['ja' => 'イエローフェイス', 'en' => 'Yellowfaced'],
        'sf' => ['ja' => 'SF', 'en' => 'SF'],
        'df' => ['ja' => 'DF', 'en' => 'DF'],
        'dd' => ['ja' => 'DD', 'en' => 'DD'],
    ];

    
    /**
     * カテゴリ別にグループ化
     */
    public static function groupedByCategory(): array
    {
        $grouped = [];
        foreach (self::COLOR_DEFINITIONS as $key => $def) {
            $cat = $def['category'] ?? 'other';
            $grouped[$cat][$key] = $def;
        }
        return $grouped;
    }

    /**
     * カテゴリラベル取得
     */
        public static function categoryLabel(string $category, bool $isJa = true): string
    {
        $labels = [
            'green' => ['ja' => 'グリーン系', 'en' => 'Green'],
            'aqua' => ['ja' => 'アクア系', 'en' => 'Aqua'],
            'turquoise' => ['ja' => 'ターコイズ系', 'en' => 'Turquoise'],
            'seagreen' => ['ja' => 'シーグリーン系', 'en' => 'Seagreen'],
            'ino' => ['ja' => 'INO系', 'en' => 'INO'],
            'pallid' => ['ja' => 'パリッド系', 'en' => 'Pallid'],
            'cinnamon' => ['ja' => 'シナモン系', 'en' => 'Cinnamon'],
            'opaline' => ['ja' => 'オパーリン系', 'en' => 'Opaline'],
            'violet' => ['ja' => 'バイオレット系', 'en' => 'Violet'],
            'fallow_pale' => ['ja' => 'ペールファロー系', 'en' => 'Pale Fallow'],
            'fallow_bronze' => ['ja' => 'ブロンズファロー系', 'en' => 'Bronze Fallow'],
            'pied_dom' => ['ja' => 'ドミナントパイド系', 'en' => 'Dominant Pied'],
            'pied_rec' => ['ja' => 'レセッシブパイド系', 'en' => 'Recessive Pied'],
            'dilute' => ['ja' => 'ダイリュート系', 'en' => 'Dilute'],
            'orangeface' => ['ja' => 'オレンジ/イエローフェイス系', 'en' => 'Orange/Yellowfaced'],
            'edged' => ['ja' => 'エッジド系', 'en' => 'Edged'],
            'pale_headed' => ['ja' => 'ペールヘッド系', 'en' => 'Pale Headed'],
            'tier2_opaline_ino' => ['ja' => 'オパーリン+INO系', 'en' => 'Opaline + INO'],
            'tier2_opaline_cinnamon' => ['ja' => 'オパーリン+シナモン系', 'en' => 'Opaline + Cinnamon'],
            'tier2_opaline_pallid' => ['ja' => 'オパーリン+パリッド系', 'en' => 'Opaline + Pallid'],
            'tier2_opaline_violet' => ['ja' => 'オパーリン+バイオレット系', 'en' => 'Opaline + Violet'],
            'tier2_opaline_pied_dom' => ['ja' => 'オパーリン+ドミナントパイド系', 'en' => 'Opaline + Dominant Pied'],
            'tier2_opaline_orangeface' => ['ja' => 'オパーリン+オレンジフェイス系', 'en' => 'Opaline + Orangefaced'],
            'tier2_opaline_edged' => ['ja' => 'オパーリン+エッジド系', 'en' => 'Opaline + Edged'],
            'tier2_violet_pied_dom' => ['ja' => 'バイオレット+ドミナントパイド系', 'en' => 'Violet + Dominant Pied'],
            'tier2_violet_edged' => ['ja' => 'バイオレット+エッジド系', 'en' => 'Violet + Edged'],
            'tier2_pied_dom_cinnamon' => ['ja' => 'ドミナントパイド+シナモン系', 'en' => 'Dominant Pied + Cinnamon'],
            'tier2_pied_dom_pallid' => ['ja' => 'ドミナントパイド+パリッド系', 'en' => 'Dominant Pied + Pallid'],
            'tier2_pied_dom_orangeface' => ['ja' => 'ドミナントパイド+オレンジフェイス系', 'en' => 'Dominant Pied + Orangefaced'],
            'tier2_pied_dom_edged' => ['ja' => 'ドミナントパイド+エッジド系', 'en' => 'Dominant Pied + Edged'],
            'tier2_orangeface_ino' => ['ja' => 'オレンジフェイス+INO系', 'en' => 'Orangefaced + INO'],
            'tier2_paleheaded_ino' => ['ja' => 'ペールヘッド+INO系', 'en' => 'Pale Headed + INO'],
            'tier2_orangeface_edged' => ['ja' => 'オレンジフェイス+エッジド系', 'en' => 'Orangefaced + Edged'],
            'tier3_dynamic' => ['ja' => '複合色（動的生成）', 'en' => 'Complex (Dynamic)'],
        ];
        return $labels[$category][$isJa ? 'ja' : 'en'] ?? $category;
    }
    /**
     * 全カテゴリラベル取得
     */
    public static function categoryLabels(bool $isJa = true): array
    {
        $cats = array_unique(array_column(self::COLOR_DEFINITIONS, 'category'));
        $result = [];
        foreach ($cats as $cat) {
            $result[$cat] = self::categoryLabel($cat, $isJa);
        }
        return $result;
    }

    /**
     * 色ラベル一覧（key => label）
     */
    public static function labels(bool $isJa = true): array
    {
        $result = [];
        foreach (self::COLOR_DEFINITIONS as $key => $def) {
            $result[$key] = self::displayName($def, $isJa);
        }
        return $result;
    }

    /**
     * 画面に出す羽色の名前。英語の名前には、ALBS の出陳区分名が違えば添える: 「Dark Green」はここではダーク1因子だが、
     * ALBS の Dark Green は2因子（ここの Olive）で、名前だけでは別の鳥になる
     * @param array $def 色の定義（COLOR_DEFINITIONS の値）か resolveColor の値
     */
    public static function displayName(array $def, bool $isJa = true): string
    {
        if ($isJa) return (string)($def['ja'] ?? '');
        $en = (string)($def['en'] ?? '');
        return isset($def['albs']) && $def['albs'] !== $en ? "$en (ALBS: {$def['albs']})" : $en;
    }

    /**
     * 任意のカラーキーをローカライズされたラベルに変換
     * COLOR_DEFINITIONSに存在しないキーも動的に変換する
     *
     * @param string $key カラーキー（例: 'cinnamon_violet_aqua'）
     * @param bool $isJa 日本語フラグ
     * @return string ローカライズされたラベル
     */
    public static function keyToLabel(string $key, bool $isJa = true): string
    {
        // 1. COLOR_DEFINITIONSに存在すればそれを返す
        if (isset(self::COLOR_DEFINITIONS[$key])) {
            return self::displayName(self::COLOR_DEFINITIONS[$key], $isJa);
        }

        // 2. キーを分解してパーツごとに変換（SSOT: COLOR_PART_LABELSを使用）
        $parts = explode('_', $key);
        $result = [];

        foreach ($parts as $part) {
            $partLower = strtolower($part);
            if (isset(self::COLOR_PART_LABELS[$partLower])) {
                $result[] = $isJa ? self::COLOR_PART_LABELS[$partLower]['ja'] : self::COLOR_PART_LABELS[$partLower]['en'];
            } else {
                // 未知のパーツはそのまま（先頭大文字化）
                $result[] = ucfirst($part);
            }
        }

        return implode($isJa ? '' : ' ', $result);
    }

    /**
     * 羽色の名前 → キー（日本語・英語・ALBS 名を添えた英語。どの言語の画面で書き出した表も読む）
     */
    public static function labelToKey(): array
    {
        $result = [];
        foreach (self::COLOR_DEFINITIONS as $key => $def) {
            foreach ([$def['ja'], $def['en'], self::displayName($def, false)] as $label) $result[$label] = $key;
        }
        return $result;
    }

    /** 英語の名前のうち、ALBS が別の色の区分名に使うもの → [ここの色キー, ALBS の色キー]（「Dark Green」はここではダーク1因子、ALBS では2因子） */
    public static function namesAlbsUsesElsewhere(): array
    {
        $out = []; $albs = array_flip(array_filter(array_column(array_map(fn($k, $d) => [$k, $d['albs'] ?? null], array_keys(self::COLOR_DEFINITIONS), self::COLOR_DEFINITIONS), 1, 0)));
        foreach (self::COLOR_DEFINITIONS as $key => $def) if (($albs[$def['en']] ?? $key) !== $key) $out[$def['en']] = [$key, $albs[$def['en']]];
        return $out;
    }

    /**
     * カテゴリ別キー一覧
     */
    public static function groupedKeys(): array
    {
        $result = [];
        foreach (self::COLOR_DEFINITIONS as $key => $def) {
            $cat = $def['category'] ?? 'other';
            $result[$cat][] = $key;
        }
        return $result;
    }
        /**
     * Tier 3: 遺伝子型から動的に色名を生成
     * @param array $genotype 遺伝子型配列
     * @param bool $isJa 日本語フラグ
     * @return array ['ja'=>string, 'en'=>string, 'eye'=>string]
     */
    public static function generateColorName(array $genotype, bool $isJa = true): array
    {
        // 規則は genotypeData()['colorName']（COLOR_NAME_PARTS と COLOR_DEFINITIONS から導く）。birds.js も同じ表で名前を作る
        $r = self::genotypeData()['colorName'];
        $g = fn(string $l) => self::canonicalGenotype($l, (string)($genotype[$l] ?? self::wildGenotype($l)));
        // 基本色はパーブルーの「見た目」で決める。スプリット（+tq・+aq）は見た目がグリーン系なので野生型として扱う。
        // 以前は遺伝子型のまま表を引いていて、色の定義に無い組み合わせでスプリットの個体が既定の「グリーン」になり、ダーク（ダークグリーン・オリーブ）が名前から落ちていた
        $parblue = self::genotypeData()['loci']['parblue']['genotypes'][$g('parblue')]['phenoForm'] ?? $r['wildParblue'];
        $isParblue = $parblue !== $r['wildParblue'];
        $hasIno = in_array($g('ino'), $r['inoGenotypes'], true);
        $parts_ja = []; $parts_en = []; $eye = $r['eyeDefault'];
        foreach ($r['parts'] as $part) {
            if (!isset($genotype[$part['locus']]) || !in_array($g($part['locus']), $part['genotypes'], true)) continue;
            if ($part['noIno'] && $hasIno) continue;
            $name = ($isParblue && $part['parblueName']) ? $part['parblueName'] : $part['name'];
            $parts_ja[] = $name['ja'];
            $parts_en[] = $name['en'];
            if ($part['eye']) $eye = $part['eye'];
        }
        if ($hasIno) {
            $eye = $r['eyeIno'];
            $cinnamonIno = isset($genotype['cinnamon']) && in_array($g('cinnamon'), $r['cinnamonInoGenotypes'], true);
            $base = $cinnamonIno
                ? ($r['cinnamonInoNames'][$parblue] ?? $r['cinnamonInoNames'][$r['wildParblue']])
                : ($r['inoNames'][$parblue] ?? $r['inoDefault']);
        } else {
            $base = $r['baseNames'][$parblue][$g('dark')] ?? $r['baseDefault'];
        }
        $parts_ja[] = $base['ja'];
        $parts_en[] = $base['en'];

        return [
            'ja' => implode('', $parts_ja),
            'en' => implode(' ', $parts_en),
            'eye' => $eye,
        ];
    }

    /**
     * 遺伝子型から色キーを逆引き
     */
    /** 遺伝子型として読めない座位（座位の名前は LOCI にあるが、値が無効な表記か文字列でない）。空文字と null は「書いていない」 */
    public static function invalidLoci(array $genotype): array
    {
        $bad = [];
        foreach ($genotype as $locus => $value) {
            if (!isset(self::LOCI[$locus]) || $value === null || $value === '') continue;
            if (!is_string($value) || self::splitGenotype($locus, $value) === null) $bad[] = $locus;
        }
        return $bad;
    }

    /** 外から届いた羽色の観察（表か、羽色の名前だけの文字列）を、正本の羽色キー・目の色・濃さにそろえる。文字でない値は「書かれていない」 */
    public static function observedInput($observed): array
    {
        $o = is_array($observed) ? $observed : ['baseColor' => $observed];
        $text = fn(string $k): string => is_string($o[$k] ?? null) ? $o[$k] : '';
        return ['baseColor' => self::colorKeyFromName($text('baseColor')), 'eyeColor' => $text('eyeColor'), 'darkness' => $text('darkness')];
    }

    /**
     * 記録に書かれた羽色の名前を、正本の色キーにする（外部のファイルの書き方: 大文字小文字、ハイフン・空白の区切り、旧称）。
     * 正本に無い名前は、読み替えずにそのまま返す。空（未入力）は空のまま: 未知の羽色をグリーンとして扱わない（Unknown ≠ Wild Type）。
     * 以前は infer.php が旧称の pale-headed を正本に無いキーへ変えていて、その個体の羽色を推定に使っていなかった
     */
    public static function colorKeyFromName(string $name): string
    {
        if (isset(self::COLOR_DEFINITIONS[$name])) return $name;
        $key = str_replace(['-', ' '], '_', strtolower(trim($name)));
        $key = self::LEGACY_COLOR_NAMES[$key] ?? $key;
        if (isset(self::COLOR_DEFINITIONS[$key])) return $key;
        // 画面の名前（日本語・英語・ALBS 名を添えた英語）。大文字小文字と前後の空白の違いは同じ名前
        static $labels = null;
        $labels ??= array_change_key_case(self::labelToKey());
        return $labels[strtolower(trim($name))] ?? $name;
    }

    /** 羽色の旧称（小文字・下線区切り）→ 色キー。書き方をそろえただけでは正本に当たらないもの。「Pale Headed」だけの名前は、1因子か2因子かを言っていないので、色を決めない */
    private const LEGACY_COLOR_NAMES = [
        'dark_green' => 'darkgreen',
        'wg' => 'green', 'normal' => 'green', 'wildtype' => 'green', 'wild_type' => 'green',
    ];

    public static function findColorKey(array $genotype): ?string
    {
        // 座位ごとの見た目（phenoForm）の署名で、色の定義を引く。表記の違い（ino+ / +ino、+Ed / Ed+、aq+ / +aq）と
        // 表現しないスプリットは見た目に影響しないので、どの書き方でも同じ色になる
        // 座位の値が遺伝子型として読めない（無効な表記・文字列でない）ときは、色を決めない（null）。
        // 以前は署名からその座位が落ち、野生型（グリーン）として引かれていた
        if (self::invalidLoci($genotype)) return null;
        $canon = [];
        foreach ($genotype as $locus => $value) {
            if (isset(self::LOCI[$locus]) && is_string($value) && $value !== '') $canon[$locus] = self::canonicalGenotype($locus, $value);
        }
        $key = self::genotypeData()['colorKey']['bySignature'][self::genotypeSignature($canon)] ?? null;
        return $key === null ? null : (string)$key;
    }

    /**
     * 遺伝子型から色情報を解決（Tier1/2 → Tier3フォールバック）
     * @param array $genotype 遺伝子型配列
     * @return array 色定義配列
     */
    /** 目の色として記録できるもの（画面の選択肢・CSV の受け入れ）。プラムは、どの色の定義にも無い観察用の値 */
    public const EYE_COLOURS = ['black', 'red', 'plum'];

    /** 1因子で見た目に出る型か（優性 AD・不完全優性 AID。LOCI の type） */
    public static function isDominant(?string $type): bool
    {
        return $type === 'AD' || $type === 'AID';
    }

    /** 遺伝子型の目の色。色の規則（resolveColor）が決める。読めない遺伝子型は、既定の色 */
    public static function eyeOf(array $genotype): string
    {
        return self::resolveColor($genotype)['eye'] ?? self::genotypeData()['colorName']['eyeDefault'];
    }

    /**
     * 記録がダークを「不明」としているか。そのときの濃さ欄（sf / df）は、利用者の申告として使わない:
     * 登録画面は以前、ダークが不明の個体にも色名から濃さを書き込んでいた（ダークグリーン → sf）。それを申告として読むと、
     * 「ダーク1因子かバイオレット1因子か」の紛れの扱いが外れ、Dd で確定になる。記録の濃さ欄を読む所は、すべてここに聞く
     */
    public static function darkUndeclared(array $genotype): bool
    {
        return is_array($genotype[self::RECORD_UNKNOWN_LOCI] ?? null) && in_array('dark', $genotype[self::RECORD_UNKNOWN_LOCI], true);
    }

    public static function resolveColor(array $genotype): array
    {
        // 1. 定義済み色を検索（Tier1/2）
        $key = self::findColorKey($genotype);
        if ($key !== null) {
            $color = self::COLOR_DEFINITIONS[$key];
            $color['key'] = $key;
            $color['tier'] = $color['tier'] ?? 1;
            return $color;
        }
        
        // 無効な表記の座位があれば、名前を作らない（野生型として名付けない）
        if ($bad = self::invalidLoci($genotype)) {
            return ['key' => null, 'ja' => null, 'en' => null, 'albs' => null, 'genotype' => $genotype, 'eye' => null,
                'category' => null, 'tier' => null, 'invalidLoci' => $bad];
        }

        // 2. Tier 3: 動的生成
        $generated = self::generateColorName($genotype);
        return [
            'key' => null,
            'ja' => $generated['ja'],
            'en' => $generated['en'],
            // 定義に無い色には ALBS の区分名を持たせていない（区分のある色もある。区分の有無は確かめていない）。以前は組み立てた英語名を ALBS 名の欄に入れていた
            'albs' => null,
            'genotype' => $genotype,
            'eye' => $generated['eye'],
            'category' => 'tier3_dynamic',
            'tier' => 3,
        ];
    }
}

/**
 * GametesGenerator - 配偶子確率分布生成エンジン（v7.0）
 *
 * ハプロタイプ構成と組み換え率から配偶子の確率分布を計算。
 * 連鎖遺伝計算の共通エンジンとして、GeneticsCalculator, FamilyEstimatorV3,
 * PathFinder, Planner の4エンジンで使用される。
 *
 * @version 7.0
 */
final class GametesGenerator
{
    /**
     * Z染色体連鎖群から配偶子確率分布を生成（オス用）
     *
     * @param array $Z1 Z1染色体のハプロタイプ {cinnamon, ino, opaline}
     * @param array $Z2 Z2染色体のハプロタイプ {cinnamon, ino, opaline}
     * @return array 配偶子 => 確率 の連想配列
     */
    public static function generateZLinkedMale(array $Z1, array $Z2, float $minDouble = 0.0): array
    {
        $rates = AgapornisLoci::RECOMBINATION_RATES;
        $r1 = $rates['cinnamon-ino'];      // 0.03
        $r2 = $rates['ino-opaline'];       // 0.30

        $r13 = $rates['cinnamon-opaline']; // 0.33

        // 配偶子の4つの型の確率は、出典の3つの組換え率から一意に決まる（仮定を足さない）:
        //   cin–ino の組換え = 単独1 + 二重、ino–op の組換え = 単独2 + 二重、cin–op の組換え = 単独1 + 単独2
        //   → 二重 = (r1 + r2 − r13) / 2
        // 出典の値（3%・30%・33%）では二重組換えは 0 になる（r13 = r1 + r2）。
        // これは出典の3つの値を同時に満たすための帰結で、二重組換えを直接数えた実測ではない。
        // $minDouble は「二重組換えが少しでもあれば答えが変わるか」を調べるときだけ使う（phasePosterior）
        $doubleRecomb = max($minDouble, AgapornisLoci::doubleRecombination($r1, $r2, $r13));  // 0

        // cin-ino間のみ組み換え
        $recomb1Only = $r1 - $doubleRecomb;                // 0.03

        // ino-op間のみ組み換え
        $recomb2Only = $r2 - $doubleRecomb;                // 0.30

        // 組み換えなし（親型）
        $noRecomb = 1 - $recomb1Only - $recomb2Only - $doubleRecomb;  // 0.67

        $gametes = [];

        // 親型配偶子（組み換えなし）
        // Z1そのまま、Z2そのまま
        $gametes[self::haplotypeKey($Z1)] = ($gametes[self::haplotypeKey($Z1)] ?? 0) + $noRecomb / 2;
        $gametes[self::haplotypeKey($Z2)] = ($gametes[self::haplotypeKey($Z2)] ?? 0) + $noRecomb / 2;

        // cin-ino間組み換え型
        // Z1のcin + Z2のino,op → 新ハプロタイプ
        // Z2のcin + Z1のino,op → 新ハプロタイプ
        $recomb1_from_Z1 = ['cinnamon' => $Z1['cinnamon'], 'ino' => $Z2['ino'], 'opaline' => $Z2['opaline']];
        $recomb1_from_Z2 = ['cinnamon' => $Z2['cinnamon'], 'ino' => $Z1['ino'], 'opaline' => $Z1['opaline']];
        $gametes[self::haplotypeKey($recomb1_from_Z1)] = ($gametes[self::haplotypeKey($recomb1_from_Z1)] ?? 0) + $recomb1Only / 2;
        $gametes[self::haplotypeKey($recomb1_from_Z2)] = ($gametes[self::haplotypeKey($recomb1_from_Z2)] ?? 0) + $recomb1Only / 2;

        // ino-op間組み換え型
        // Z1のcin,ino + Z2のop → 新ハプロタイプ
        // Z2のcin,ino + Z1のop → 新ハプロタイプ
        $recomb2_from_Z1 = ['cinnamon' => $Z1['cinnamon'], 'ino' => $Z1['ino'], 'opaline' => $Z2['opaline']];
        $recomb2_from_Z2 = ['cinnamon' => $Z2['cinnamon'], 'ino' => $Z2['ino'], 'opaline' => $Z1['opaline']];
        $gametes[self::haplotypeKey($recomb2_from_Z1)] = ($gametes[self::haplotypeKey($recomb2_from_Z1)] ?? 0) + $recomb2Only / 2;
        $gametes[self::haplotypeKey($recomb2_from_Z2)] = ($gametes[self::haplotypeKey($recomb2_from_Z2)] ?? 0) + $recomb2Only / 2;

        // 二重組み換え型
        // Z1のcin + Z2のino + Z1のop
        // Z2のcin + Z1のino + Z2のop
        $doubleRecomb_from_Z1 = ['cinnamon' => $Z1['cinnamon'], 'ino' => $Z2['ino'], 'opaline' => $Z1['opaline']];
        $doubleRecomb_from_Z2 = ['cinnamon' => $Z2['cinnamon'], 'ino' => $Z1['ino'], 'opaline' => $Z2['opaline']];
        $gametes[self::haplotypeKey($doubleRecomb_from_Z1)] = ($gametes[self::haplotypeKey($doubleRecomb_from_Z1)] ?? 0) + $doubleRecomb / 2;
        $gametes[self::haplotypeKey($doubleRecomb_from_Z2)] = ($gametes[self::haplotypeKey($doubleRecomb_from_Z2)] ?? 0) + $doubleRecomb / 2;

        // 確率 0 の型（出典の率では二重組換え）は結果に載せない
        return array_filter($gametes, fn($p) => $p > 0);
    }

    /**
     * Z染色体連鎖群から配偶子確率分布を生成（メス用）
     *
     * メスはZ染色体が1本のため組み換えなし。
     * Z配偶子（50%）とW配偶子（50%）を生成。
     *
     * @param array $Z1 Z染色体のハプロタイプ {cinnamon, ino, opaline}
     * @return array 配偶子 => 確率 の連想配列
     */
    public static function generateZLinkedFemale(array $Z1): array
    {
        return [
            self::haplotypeKey($Z1) => 0.5,
            'W' => 0.5,  // W染色体（伴性座位なし）
        ];
    }

    /**
     * 常染色体連鎖群から配偶子確率分布を生成
     *
     * @param array $chr1 染色体1のハプロタイプ {dark, parblue}
     * @param array $chr2 染色体2のハプロタイプ {dark, parblue}
     * @return array 配偶子 => 確率 の連想配列
     */
    public static function generateAutosomal1(array $chr1, array $chr2): array
    {
        $rates = AgapornisLoci::RECOMBINATION_RATES;
        $r = $rates['dark-parblue'];  // 0.14

        $gametes = [];

        // 親型（組み換えなし）: 各50% × (1-r)
        $noRecomb = 1 - $r;  // 0.86（組換え率 14%）
        $gametes[self::autosomalKey($chr1)] = ($gametes[self::autosomalKey($chr1)] ?? 0) + $noRecomb / 2;
        $gametes[self::autosomalKey($chr2)] = ($gametes[self::autosomalKey($chr2)] ?? 0) + $noRecomb / 2;

        // 組み換え型: 各50% × r
        $recomb1 = ['dark' => $chr1['dark'], 'parblue' => $chr2['parblue']];
        $recomb2 = ['dark' => $chr2['dark'], 'parblue' => $chr1['parblue']];
        $gametes[self::autosomalKey($recomb1)] = ($gametes[self::autosomalKey($recomb1)] ?? 0) + $r / 2;
        $gametes[self::autosomalKey($recomb2)] = ($gametes[self::autosomalKey($recomb2)] ?? 0) + $r / 2;

        return $gametes;
    }


    /**
     * ハプロタイプを一意のキー文字列に変換
     */
    public static function haplotypeKey(array $haplotype): string
    {
        return implode('|', [
            $haplotype['cinnamon'] ?? '+',
            $haplotype['ino'] ?? '+',
            $haplotype['opaline'] ?? '+',
        ]);
    }

    /**
     * 常染色体ハプロタイプを一意のキー文字列に変換
     */
    private static function autosomalKey(array $haplotype): string
    {
        return implode('|', [
            $haplotype['dark'] ?? 'd',
            $haplotype['parblue'] ?? '+',
        ]);
    }

    /**
     * キー文字列からハプロタイプ配列に復元
     */
    public static function keyToHaplotype(string $key): array
    {
        $parts = explode('|', $key);
        if (count($parts) === 3) {
            return [
                'cinnamon' => $parts[0],
                'ino' => $parts[1],
                'opaline' => $parts[2],
            ];
        } elseif (count($parts) === 2) {
            return [
                'dark' => $parts[0],
                'parblue' => $parts[1],
            ];
        }
        return [];
    }


    /**
     * 2つの配偶子分布を掛け合わせて子の遺伝型分布を生成
     *
     * @param array $sireGametes 父の配偶子分布
     * @param array $damGametes 母の配偶子分布
     * @return array 子の遺伝型 => 確率 の連想配列
     */
    public static function combineGametes(array $sireGametes, array $damGametes): array
    {
        $offspring = [];
        foreach ($sireGametes as $sireG => $sireP) {
            foreach ($damGametes as $damG => $damP) {
                // 遺伝型キーを生成（順序を正規化）
                $genotypeKey = self::makeGenotypeKey($sireG, $damG);
                $offspring[$genotypeKey] = ($offspring[$genotypeKey] ?? 0) + $sireP * $damP;
            }
        }
        return $offspring;
    }

    /**
     * 2つの配偶子から遺伝型キーを生成
     */
    private static function makeGenotypeKey(string $g1, string $g2): string
    {
        // Wを含む場合は特別処理（メスのZ/W）
        if ($g1 === 'W') {
            return $g2 . '/W';
        }
        if ($g2 === 'W') {
            return $g1 . '/W';
        }
        // アルファベット順にソートして一貫性を保つ
        return $g1 <= $g2 ? "$g1/$g2" : "$g2/$g1";
    }
}

/**
 * FamilyEstimatorV3 - 一族マップからの遺伝子型推論エンジン
 * @version 6.8
 */
class FamilyEstimatorV3
{
    private array $familyMap = [];
    private ?array $targetBird = null;
    private string $targetPosition = '';

    /**
     * 家族情報から遺伝子型を推論
     *
     * @param array $familyMap 家族マップ
     * @param string $targetPosition 推論対象の位置
     * @return array 推論結果
     */
    public function estimate(array $familyMap, string $targetPosition): array
    {
        // v7.3.15: 空の家系図チェック
        if (empty($familyMap)) {
            return ['error' => '家系図データが空です'];
        }

        // 個体の欄は連想配列だけを受け付ける。文字列・数・null の欄は「その位置にはいない」とする（以前は型の誤りで止まった）。
        // 子の並びは位置（offspring_N）を保つため、番号を詰めない
        foreach ($familyMap as $pos => $bird) {
            if ($pos === 'offspring') continue;
            if (!is_array($bird)) unset($familyMap[$pos]);
        }
        if (array_key_exists('offspring', $familyMap)) {
            $familyMap['offspring'] = is_array($familyMap['offspring']) ? array_filter($familyMap['offspring'], 'is_array') : [];
        }
        $named = fn(array $bird): array => ['phenotype' => AgapornisLoci::observedInput($bird['phenotype'] ?? null)] + $bird;
        foreach ($familyMap as $pos => $bird) if (is_array($bird)) $familyMap[$pos] = $pos === 'offspring' ? array_map($named, $bird) : $named($bird);
        if (empty($familyMap)) return ['error' => '家系図データが空です'];
        // 子の数の上限（画面の家系図と同じ。AgapornisLoci::MAX_OFFSPRING）。座位ごとの重みは子1羽ごとに 1/2〜1/32 倍になるので、
        // 子が数百羽あると倍精度の下限を割って 0 になり、成り立つ家系図を「矛盾」と返していた（緑 × アクアに子 1,100 羽）。
        // 上限を超える入力は計算せず、上限を伝える（誤った結論を返さない）
        if (count($familyMap['offspring'] ?? []) > AgapornisLoci::MAX_OFFSPRING) {
            return ['error' => '子は ' . AgapornisLoci::MAX_OFFSPRING . ' 羽までです（Too many offspring: the limit is ' . AgapornisLoci::MAX_OFFSPRING . '）'];
        }
        $this->familyMap = $familyMap;
        $this->targetPosition = $targetPosition;
        $this->targetBird = $this->getBirdAt($targetPosition);
        $this->prepareSameBirds();
        if (!empty($this->targetBird)) $this->targetBird = $this->getBirdAt($this->targetPosition) ?? $this->targetBird;   // 同じ1羽の、代表の位置の記録

        if (empty($this->targetBird)) {
            return ['error' => '推論対象の個体が見つかりません: ' . $targetPosition];
        }

        if (empty($this->targetBird['sex'])) {
            return ['error' => '推論対象の性別が必要です'];
        }

        $results = [];
        $notes = [];
        $this->inputIssues = [];
        $this->sexJoint = [];

        // v6.8対応: AgapornisLoci::LOCI の全座位を処理
        foreach (AgapornisLoci::LOCI as $locusKey => $config) {
            $this->priorMode = 'equal';
            $inference = $this->inferLocus($locusKey, $config);
            $equal = $this->lastShares;
            // 事前分布への依存: 創始個体の変異アレルをまれ（野生型 90%）とした事前分布でも計算し、結果が変わる座位に印を付ける
            $this->priorMode = 'rare';
            $this->inferLocus($locusKey, $config);
            $rare = $this->lastShares;
            $this->priorMode = 'equal';
            // 結論が変わる: 一番の候補が入れ替わるか、その確率が PRIOR_SENSITIVE_POINTS ポイントより大きく動く（README の取り決め）。
            // 判定は丸める前の確率で行う（以前は表示用に小数1桁へ丸めた値の差で判定していて、10.05 ポイント動く座位に印が付かなかった）。
            // 一番の候補が同率で複数あるときは、そのどれかがまれな事前分布でも一番なら「入れ替わっていない」とし、動きは同率の候補のうち最大のものを見る
            // （以前は同率のうち先に並んだ1つだけを見ていて、並び順で印が変わりえた）。
            // さらに以前は、どれかの候補が 0.5 ポイント動けば印を付けていて、ほとんどの座位に付いていた
            $tops = fn(array $shares): array => $shares ? array_keys(array_filter($shares, fn($p) => $p >= max($shares) - self::SHARE_TIE)) : [];
            $topEqual = $tops($equal); $topRare = $tops($rare);
            $moved = 0.0;
            foreach ($topEqual as $g) $moved = max($moved, abs($equal[$g] - ($rare[$g] ?? 0.0)));
            $inference['priorSensitive'] = $topEqual && $topRare && (!array_intersect($topEqual, $topRare) || $moved > AgapornisLoci::PRIOR_SENSITIVE_POINTS);
            // 不完全浸透の報告がある座位の「野生型 100%」は、見た目のとおりとした値
            $inference['hiddenPossible'] = in_array($locusKey, AgapornisLoci::NON_PENETRANCE_REPORTED, true) && empty($inference['inconsistent'])
                && $inference['topProbability'] >= 100 && !empty(AgapornisLoci::genotypeData()['loci'][$locusKey]['genotypes'][$inference['topGenotype']]['wild']);
            $results[] = $inference;

            if (!empty($inference['note'])) {
                $notes[] = $inference['note'];
            }
        }
        $this->inputIssues = array_values(array_unique($this->inputIssues, SORT_REGULAR));
        $jointTop = $this->alignJointTop($results);
        $sexTop = $this->alignSexTop($results);

        // テスト交配提案を生成
        $testBreedings = $this->generateTestBreedingProposals($results);

        // v7.0: 連鎖座位の相（Phase）を推論
        $linkagePhase = $this->inferLinkagePhase();

        return [
            'success' => true,
            'target' => [
                'position' => $targetPosition,
                'sex' => $this->targetBird['sex'],
                'phenotype' => $this->targetBird['phenotype'] ?? [],
            ],
            'loci' => $results,
            'notes' => $notes,
            'testBreedings' => $testBreedings,
            'confidence' => $this->confidenceSummary($results, $jointTop, $sexTop),
            'assumptions' => ['loci_independent', 'founder_prior_equal_allele_frequency'],
            'inputIssues' => $this->inputIssues,
            // v7.0: 連鎖遺伝情報
            'linkage' => $linkagePhase,
        ];
    }

    /**
     * ダークとバイオレットを1組として推定したとき、2座位の最有力を「最も確率の高い組」にそろえ、その組の確率を返す（組で推定していなければ null）。
     * 座位ごとに最有力を選ぶと、同時にはありえない組になりうる: ダークグリーンに見える個体は「Dd・vv」か「dd・Vv」で 50% ずつなのに、
     * 以前は dd と vv（ただのグリーン）を選び、50% × 50% = 25% を「正確」と書いていた。
     * @return array|null ['loci' => [座位, 座位], 'genotypes' => [遺伝子型, 遺伝子型], 'probability' => その組の確率（%）]
     */
    private function alignJointTop(array &$results): ?array
    {
        if (!$this->hasLookalikeBird()) return null;
        $at = array_flip(array_column($results, 'locusKey'));
        foreach (self::JOINT_LOCI as $l) if (!empty($results[$at[$l]]['inconsistent'])) return null;
        $post = $this->locusPosterior(self::JOINT_KEY);
        $total = array_sum($post);
        $live = array_filter($post, fn($p) => $p / $total > self::NEGLIGIBLE_SHARE);
        // 同率の組は、先に並んだほう（並べ替えの実装に頼らない）
        $best = null;
        foreach ($live as $pair => $p) if ($best === null || $p > $live[$best] + self::SHARE_TIE * $total) $best = $pair;
        $genotypes = explode(self::JOINT_SEP, $best);
        foreach (self::JOINT_LOCI as $i => $l) {
            $this->setTop($results[$at[$l]], $genotypes[$i]);
        }
        $pct = round($live[$best] / $total * 100, 1);
        return ['loci' => self::JOINT_LOCI, 'genotypes' => $genotypes, 'probability' => count($live) > 1 ? self::undecided($pct) : $pct];
    }

    /** 座位の最有力を、指定した候補にする（確率はその候補のもの） */
    private function setTop(array &$r, string $genotype): void
    {
        foreach ($r['candidates'] as $k => $c) {
            if ($c['genotype'] !== $genotype) continue;
            $r['topGenotype'] = $c['genotype']; $r['topProbability'] = $c['probability'];
            // 一番の候補と同率なら、一覧でも先に置く
            if ($c['probability'] === $r['candidates'][0]['probability']) {
                unset($r['candidates'][$k]);
                $r['candidates'] = array_merge([$c], array_values($r['candidates']));
            }
            break;
        }
    }

    /**
     * 性別が不明の対象では、伴性の座位の最有力を、同じ性別の組のうち最も確率の高い組（性別の確率 × その性別での各座位の一番の確率）にそろえる。
     * 性別が分かっている対象・伴性の座位に矛盾があるときは null。
     * 座位ごとに最有力を選ぶと、1羽がオスでありメスでもある組になりうる: 以前は ino の最有力が +W（メス）、オパーリンの最有力が +op（オス）の
     * 個体があり、全座位が同時に正しい確率も、ありえない組の積で出していた。
     * @return array|null ['sex' => 性別, 'loci' => [座位…], 'genotypes' => [遺伝子型…], 'probability' => その組の確率（%）]
     */
    private function alignSexTop(array &$results): ?array
    {
        $t = $this->targetPosition;
        if ($this->positionSex($t) !== null) return null;
        $at = array_flip(array_column($results, 'locusKey'));
        $best = $this->sexJoint()['top'];
        if ($best === null) return null;
        foreach ($best['loci'] as $i => $l) $this->setTop($results[$at[$l]], $best['genotypes'][$i]);
        $pct = round($best['p'] * 100, 1);
        return ['sex' => $best['sex'], 'loci' => $best['loci'], 'genotypes' => $best['genotypes'], 'probability' => $best['p'] < 1 - self::NEGLIGIBLE_SHARE ? self::undecided($pct) : 100.0];
    }

    /**
     * 位置から個体を取得
     */
    private function getBirdAt(string $position): ?array
    {
        // offspring_N 形式
        if (preg_match('/^offspring_(\d+)$/', $position, $m)) {
            $idx = (int)$m[1];
            return $this->familyMap['offspring'][$idx] ?? null;
        }
        // それ以外は直接キー
        return $this->familyMap[$position] ?? null;
    }

    /**
     * 単一座位の推論
     *
     * 家系図（本人・両親・祖父母・曾祖父母・子）の全員の観察から、対象個体の遺伝子型の事後確率を厳密に計算する
     * （家系は木構造なので、親側の情報 up と子側の情報 down を再帰で集めるだけで全員を周辺化できる）。
     *
     *   P(対象 = g | 観察) ∝ obs(対象, g) · up(対象, g) · down(対象, g)
     *
     * モデルの前提（結果の assumptions にも載せる）:
     * - 座位ごとに独立に推定する。連鎖（Z 上の cin–ino–op、dark–parblue）は使わない。
     * - 家系図に親がいない個体（創始個体）の事前分布は、アレル頻度が等しいハーディー・ワインベルグ比
     *   （2アレルなら ++ 1/4・+a 1/2・aa 1/4、伴性メスは各アレル等確率）。実際の集団の頻度は分からないので、情報の無い仮の値である。
     * - 観察（obs）は 0 か 1。遺伝子型の記録があればその遺伝子型、無ければ羽色の見た目と両立する遺伝子型だけを残す。
     *   羽色が未入力・未定義の個体は、何も絞り込まない（不明は不明のまま）。
     */
    /** この割合より小さい候補は、数値の誤差として候補に数えない（60 羽の子で 1e-18 になる候補など） */
    private const NEGLIGIBLE_SHARE = 1e-9;

    private function inferLocus(string $locusKey, array $config): array
    {
        // ダークとバイオレット: 家系図のどれかの個体の羽色が、ダーク1因子とバイオレット1因子で紛れる見た目（VIOLET_LOOKALIKES）のときは、
        // 2座位を1組として同時に推定してから、それぞれの座位へまとめる。紛れる見た目は「ダークかバイオレットのどちらか一方」という2座位にまたがる
        // 観察で、座位ごとに独立に読むと失われる（以前は、ダークグリーンの父をグリーンの子 8 羽で「ダーク無しで確定」とし、両親が dd・vv の
        // ダークグリーンの子も矛盾にしなかった）
        $evidenceKey = $locusKey;
        $bySex = false;   // 性別不明の子と一緒に数えた座位（父側・母側の両方が、もう入っている）
        if (in_array($locusKey, self::JOINT_LOCI, true) && $this->hasLookalikeBird()) {
            $evidenceKey = self::JOINT_KEY;
            $post = [];
            $index = array_search($locusKey, self::JOINT_LOCI, true);
            foreach ($this->locusPosterior(self::JOINT_KEY) as $pair => $p) {
                $g = explode(self::JOINT_SEP, $pair)[$index];
                $post[$g] = ($post[$g] ?? 0) + $p;
            }
        } elseif ($bySex = $this->isSexLinked($locusKey) && $this->unknownSexChicks()) {
            $post = $this->sexJoint()['posts'][$locusKey];
        } else {
            $post = $this->locusPosterior($locusKey);
        }
        $total = array_sum($post);
        // 子がいない家系図では、父側と母側はつながっていない。対象のいない側の記録どうしが矛盾していても（例: ++ の父から pipi の子）、
        // 対象の重みには現れないので、家系図全体で確かめる。どの記録が誤りかは分からないので、矛盾があればこの座位の推定は出さない
        if ($total > 0 && !$bySex && $this->evidenceElsewhere($evidenceKey) <= 0) $total = 0.0;
        $candidates = [];
        $this->lastShares = [];
        if ($total > 0) {
            // 丸めで「ありえない」「確実」に見せない: ありうる候補（重みが数値の誤差より大きい）は、0.0 に丸まっても 0.1 として残し、
            // ほかの候補が残っているあいだは一番の候補を 100 にしない（99.9 まで）。以前は 99.951% が「候補1つ・100%」になり、
            // 未確定の座位の一覧からも外れていた
            $live = array_filter($post, fn($p) => $p / $total > self::NEGLIGIBLE_SHARE);
            foreach ($live as $g => $p) {
                $this->lastShares[$g] = $p / $total * 100;
                $pct = round($p / $total * 100, 1);
                if (count($live) > 1) $pct = self::undecided($pct);
                $candidates[$g] = ['genotype' => $g, 'probability' => $pct];
            }
            uasort($candidates, fn($a, $b) => $b['probability'] <=> $a['probability']);
        }
        $result = $this->formatLocusResult($locusKey, $config, $candidates);
        if ($total <= 0) {
            // 家系図の観察どうしが矛盾している（どの遺伝子型でも説明できない）。別の値で埋めずに、矛盾として返す
            $result['inconsistent'] = true;
            $result['note'] = "{$locusKey}: 家系図の入力が矛盾しています（この座位はどの遺伝子型でも説明できません）";
            // 不完全浸透が報告されている座位: 「羽色に出ていない」という観察を外すと矛盾が消えるなら、ありうる説明として知らせる。
            // 確率は作らない（頻度が分からない）。記録された遺伝子型は外さない
            if (in_array($locusKey, AgapornisLoci::NON_PENETRANCE_REPORTED, true)) {
                $this->ignoreNonExpression = true;
                $relaxed = min(array_sum($this->locusPosterior($locusKey)), $this->evidenceElsewhere($locusKey));
                $this->ignoreNonExpression = false;
                $this->locusCache = [];
                if ($relaxed > 0) $result['nonPenetrancePossible'] = true;
            }
        }
        return $result;
    }

    /**
     * 対象のいない側も含めて、家系図の記録が説明できるか: 父・母の位置から見た重みの合計のうち、小さいほう（0 なら、その側の記録が矛盾している）。
     * 父・母から見れば、その側の祖父母・曾祖父母と、子と相手側のすべてが入る。
     */
    private function evidenceElsewhere(string $locusKey): float
    {
        $target = $this->targetPosition;
        $min = INF;
        foreach (['sire', 'dam'] as $root) {
            if ($root === $target) continue;
            $this->targetPosition = $root;
            $min = min($min, array_sum($this->locusPosterior($locusKey)));
        }
        $this->targetPosition = $target;
        $this->locusCache = [];
        return $min;
    }

    /**
     * 確信度のまとめ。2つの数は意味が違うので、別々に返す。
     * - meanLocus: 座位ごとの「最有力の遺伝子型の確率」の算術平均。座位1つあたりの当たりやすさの目安で、
     *   全座位の遺伝子型が同時に正しい確率ではない（14座位が全部 90% なら平均は 90% だが、同時に正しいのは約 22.9%）。
     * - allLoci: 全座位で最有力の遺伝子型が同時に正しい確率。座位ごとの確率の積。ダークとバイオレットを1組として推定したときは、
     *   2座位の確率を掛けずに、最有力の組の確率（jointTop）を1つ掛ける（2座位は独立ではない）。性別が不明の対象の伴性の座位も同じで、
     *   性別と各座位の組の確率（sexTop）を1つ掛ける（どの座位も同じ1羽の性別に従う）。
     *   このモデルは座位を独立に推定するので、未確定の座位が連鎖する組（LINKAGE_GROUPS）に2つ以上あるときは近似
     *   （連鎖する座位は一緒に遺伝するので、積は厳密ではない）。そのとき allLociExact は false。
     * 矛盾した座位（inconsistent）があれば、どちらも計算せず null を返す。
     */
    private function confidenceSummary(array $results, ?array $jointTop, ?array $sexTop): array
    {
        $inconsistent = array_values(array_map(fn($r) => $r['locusKey'], array_filter($results, fn($r) => !empty($r['inconsistent']))));
        $undetermined = array_values(array_map(fn($r) => $r['locusKey'], array_filter($results, fn($r) => $r['topProbability'] < 100)));
        $linkedUndetermined = [];
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) {
            $n = count(array_intersect($cfg['loci'], $undetermined));
            if ($n >= 2) $linkedUndetermined[] = $group;
        }
        $mean = null; $joint = null;
        if (!$inconsistent && $results) {
            $mean = round(array_sum(array_column($results, 'topProbability')) / count($results), 1);
            if ($undetermined) $mean = self::undecided($mean);   // 決まっていない座位があるのに 100 と書かない
            $joint = 1.0; $grouped = [];
            foreach (array_filter([$jointTop, $sexTop]) as $top) {
                $joint *= $top['probability'] / 100;
                $grouped = array_merge($grouped, $top['loci']);
            }
            foreach ($results as $r) {
                if (!in_array($r['locusKey'], $grouped, true)) $joint *= $r['topProbability'] / 100;
            }
            $joint = round($joint * 100, 1);
            if ($undetermined) $joint = min(99.9, $joint);
        }
        return [
            'meanLocus' => $mean,
            'allLoci' => $joint,
            'allLociExact' => $joint !== null && !$linkedUndetermined,
            // 1組として推定した座位（ダークとバイオレット）と、その最有力の組・確率。組で推定していなければ null
            'jointTop' => $jointTop,
            // 性別が不明の対象で、伴性の座位の最有力をそろえた性別・組・確率。性別が分かっていれば null
            'sexTop' => $sexTop,
            'linkedGroupsIgnored' => $linkedUndetermined,
            'lociCount' => count($results),
            'undeterminedLoci' => $undetermined,
            'priorSensitiveLoci' => array_values(array_map(fn($r) => $r['locusKey'], array_filter($results, fn($r) => !empty($r['priorSensitive'])))),
            'inconsistentLoci' => $inconsistent,
            // 矛盾した座位のうち、不完全浸透（見た目に出ない個体）で説明がつくもの
            'nonPenetranceLoci' => array_values(array_map(fn($r) => $r['locusKey'], array_filter($results, fn($r) => !empty($r['nonPenetrancePossible'])))),
        ];
    }

    /** 創始個体の事前分布の種類: equal = 全アレル等頻度（既定）、rare = 野生型 90%・変異アレルで残り 10% を等分（依存の検出用） */
    private string $priorMode = 'equal';
    /** 候補が残っているあいだの確率（%）は、0 にも 100 にもしない（0.1〜99.9） */
    private static function undecided(float $pct): float
    {
        return min(99.9, max(0.1, $pct));
    }

    /** 丸める前の確率（ポイント）がこの幅の中にある候補は同率とみなす（浮動小数の誤差の幅） */
    private const SHARE_TIE = 1e-9;
    /** 直前の inferLocus が求めた、候補ごとの丸める前の確率（ポイント。遺伝子型 → 0〜100）。矛盾した座位では空 */
    private array $lastShares = [];

    /** @var array<int, string[]> 同じ1羽が入っている祖先の位置の組。1つ目の位置だけが、その個体の親をたどる */
    private array $sameBirds = [];
    /** @var array<string, bool> 同じ個体の2か所目からあと（親側の情報は1つ目の位置で数えるので、ここでは数えない） */
    private array $repeated = [];
    /** 祖先の遺伝子型を仮に決め直しても変わらない値の控え（子1羽ぶんの尤度）。locusPosterior の1回のあいだだけ使う */
    private array $steady = [];
    /** @var array<string, string> いま仮に決めている、その位置の遺伝子型 */
    private array $pinned = [];

    /**
     * 家系図の2か所以上に居る同じ個体（individual が同じ祖先）を探す。父方と母方の祖父が同じ1羽のときなど。
     * 家系図を木として数えると、同じ1羽を別々の個体として数えてしまう（以前はそうしていて、祖父が共通のいとこ婚などで、
     * 子が劣性ホモになる確率を低く出した）。
     * 近い祖先から1羽ずつ、いちばん手前の位置を代表にする。その個体の親は代表の位置でだけ数えるので、ほかの位置の先にだけ書かれた祖先は
     * 代表の位置の先へ写し、推定の対象がほかの位置かその先に居れば、代表の側の同じ位置へ移す
     */
    private function prepareSameBirds(): void
    {
        $this->sameBirds = $this->repeated = [];
        $positions = array_unique(array_merge(array_keys(AgapornisLoci::PEDIGREE_PARENTS), ...array_values(AgapornisLoci::PEDIGREE_PARENTS)));
        usort($positions, fn($a, $b) => substr_count($a, '_') <=> substr_count($b, '_') ?: strcmp($a, $b));   // 近い祖先から
        $under = fn(string $pos, string $top): bool => strpos($pos . '_', $top . '_') === 0;
        // 羽色も遺伝子型も無い個体（空欄の祖先を推定の対象に選ぶと、画面は性別だけの個体を送る）は、反対の位置の記録に譲る
        // （以前は「記録がある」と数えて、もう片方の位置に書いた同じ祖先の記録を捨てていた）
        $tells = fn(string $pos): bool => (string)($this->familyMap[$pos]['phenotype']['baseColor'] ?? '') !== '' || !empty($this->familyMap[$pos]['genotype']);
        foreach ($positions as $main) {
            $id = $this->familyMap[$main]['individual'] ?? null;
            if (!is_string($id) || $id === '' || array_filter(array_keys($this->repeated), fn($cut) => $under($main, $cut))) continue;
            $same = [$main];
            foreach ($positions as $pos) {
                if ($pos === $main || ($this->familyMap[$pos]['individual'] ?? null) !== $id || array_filter(array_keys($this->repeated), fn($cut) => $under($pos, $cut))) continue;
                $same[] = $pos;
                $this->repeated[$pos] = true;
                foreach ($positions as $above) {
                    $to = $main . substr($above, strlen($pos));
                    if ($under($above, $pos) && $tells($above) && !$tells($to)) $this->familyMap[$to] = $this->familyMap[$above];
                }
                if ($under($this->targetPosition, $pos)) $this->targetPosition = $main . substr($this->targetPosition, strlen($pos));
            }
            if (isset($same[1])) $this->sameBirds[] = $same;
        }
        // 父方と母方は、子を通してつながる。子が1羽も無いと、同じ1羽の反対側に書いた記録が対象へ届かないので、観察の無い子を1羽置く
        if ($this->sameBirds && empty($this->familyMap['offspring'])) $this->familyMap['offspring'] = [['sex' => 'male']];
    }

    /** 対象個体の遺伝子型ごとの重み（正規化前の事後確率）。同じ1羽が2か所に居るときは、その遺伝子型を1つずつ仮に決めて足し合わせる */
    private function locusPosterior(string $locusKey, int $group = 0): array
    {
        if ($group === 0) $this->steady = [];
        if (!isset($this->sameBirds[$group])) return $this->treePosterior($locusKey);
        $places = $this->sameBirds[$group];
        $out = [];
        $this->locusCache = [];
        foreach ($this->locusGenotypes($locusKey, $this->positionSex($places[0])) as $g) {
            foreach ($places as $pos) if ($this->obsWeight($locusKey, $pos, $g) <= 0) continue 2;
            foreach ($places as $pos) $this->pinned[$pos] = $g;
            foreach ($this->locusPosterior($locusKey, $group + 1) as $k => $w) $out[$k] = ($out[$k] ?? 0) + $w;
            foreach ($places as $pos) unset($this->pinned[$pos]);
            $this->locusCache = [];
        }
        return $out;
    }

    /** 対象個体の遺伝子型ごとの重み。家系図を木として数える。全部 0 なら家系図の観察が矛盾している */
    private function treePosterior(string $locusKey): array
    {
        $this->locusCache = [];
        $t = $this->targetPosition;
        if ($this->positionSex($t) === null) {
            // 性別が不明の対象（子）の常染色体の座位: 遺伝子型の候補と伝わり方は、オスとメスで同じ。伴性の座位は sexJoint が数える
            $this->sexOverride[$t] = 'male';
            $out = $this->treePosterior($locusKey);
            unset($this->sexOverride[$t]);
            $this->locusCache = [];
            return $out;
        }
        $out = [];
        foreach ($this->locusGenotypes($locusKey, $this->positionSex($t)) as $g) {
            $out[$g] = $this->obsWeight($locusKey, $t, $g) * $this->upWeight($locusKey, $t)[$g] * $this->downWeight($locusKey, $t)[$g];
        }
        return $out;
    }

    /**
     * 性別が不明の子の性別は、座位をまたいで1つ。ある伴性座位でメスと決まった子（ルチノーで、父がスプリット・母が野生型）は、
     * ほかの伴性座位でもメスとして読む。性別不明の子が何羽居ても、全員の性別の組み合わせを同時に数える（以前は1羽ずつ、ほかの子を半々として
     * 求めていて、同じ1羽がオスである確率が座位ごとに違った）。
     * 父母の遺伝子型を決めれば、子どうしは独立に決まる。そこで、父母の伴性3座位の遺伝子型の組ごとに
     *   Π_座位（性別不明の子を除いた家系図の重み）× Π_子（性別ごとの、3座位の尤度の積の平均）
     * を足す。子の数だけ性別の組み合わせ（2^n）を並べなくても、同じ値になる。
     * @var array<string, array{posts: array<string, array<string, float>>, sexes: array<string, float>, top: ?array}> 事前分布の種類ごとの答え
     */
    private array $sexJoint = [];

    /** 性別が不明の子の位置の一覧 @return string[] */
    private function unknownSexChicks(): array
    {
        return array_values(array_filter(array_map(fn($i) => "offspring_$i", array_keys($this->familyMap['offspring'] ?? [])),
            fn($pos) => $this->positionExists($pos) && $this->positionSex($pos) === null));
    }

    /**
     * 性別不明の子が居るときの、伴性座位の答え: posts は座位ごとの対象の遺伝子型の重み、top は性別不明の対象の、最も確率の高い
     * 性別と3座位の組（[性別, 遺伝子型…, その確率]）。ある座位だけで記録が成り立たなければ、その座位は性別の証拠に使わず、重みを空で返す
     */
    private function sexJoint(): array
    {
        if (isset($this->sexJoint[$this->priorMode])) return $this->sexJoint[$this->priorMode];
        $target = $this->targetPosition;
        $chicks = $this->unknownSexChicks();
        $own = in_array($target, $chicks, true);
        $others = array_values(array_diff($chicks, [$target]));
        $loci = array_values(array_filter(array_keys(AgapornisLoci::LOCI), fn($l) => $this->isSexLinked($l)));
        $posts = array_fill_keys($loci, []);
        $tables = [];
        foreach ($loci as $l) {
            $tables[$l] = $this->parentPairs($l, $chicks, $own);
            if ($this->jointSum([$l => $tables[$l]], $others, $own)[0] <= 0) unset($tables[$l]);
        }
        $use = $tables;
        if ($use && $this->jointSum($use, $others, $own)[0] <= 0) {
            // 座位ごとには成り立つが、子の性別を1つにすると成り立たない: 外すと成り立つ座位が、矛盾している座位（無ければ、使った座位のみな）
            $bad = array_filter(array_keys($use), fn($l) => $this->jointSum(array_diff_key($use, [$l => 0]), $others, $own)[0] > 0);
            $use = $bad ? array_diff_key($use, array_flip($bad)) : [];
            foreach ($use as $l => $table) $posts[$l] = $this->jointSum([$l => $table], $others, $own)[1][$l];
            return $this->sexJoint[$this->priorMode] = ['posts' => $posts, 'top' => null];
        }
        [$total, $found, $combos] = $use ? $this->jointSum($use, $others, $own) : [0.0, [], []];
        $top = null;
        foreach ($combos as $key => $w) if ($top === null || $w / $total > $top['p'] + self::SHARE_TIE) $top = ['p' => $w / $total, 'key' => explode('|', (string)$key)];
        if ($top !== null) $top = ['p' => $top['p'], 'sex' => $top['key'][0], 'loci' => array_keys($use), 'genotypes' => array_slice($top['key'], 1)];
        return $this->sexJoint[$this->priorMode] = ['posts' => $found + $posts, 'top' => count($use) === count($loci) ? $top : null];
    }

    /**
     * 父母の遺伝子型の組ごとの重み（性別不明の子 $chicks を除く）と、子の尤度の表。
     * @return array [['base' => 重み, 'target' => [遺伝子型 => 重み], 'chicks' => [子 => [性別 => 尤度]], 'own' => [性別 => [遺伝子型 => 確率]]], ...]
     */
    private function parentPairs(string $locusKey, array $chicks, bool $own): array
    {
        $target = $this->targetPosition;
        $family = $this->familyMap;
        // 性別不明の子は、記録の無い子1羽に置き換える（父側と母側をつなぐため。何も絞り込まない）
        foreach ($chicks as $c) $this->familyMap['offspring'][(int)substr($c, 10)] = [];
        $blank = $own ? $target : $chicks[0];
        $this->familyMap['offspring'][(int)substr($blank, 10)] = ['sex' => 'male'];
        $rows = [];
        foreach ($this->locusGenotypes($locusKey, 'male') as $gf) foreach ($this->locusGenotypes($locusKey, 'female') as $gm) {
            $this->fixedParents = ['sire' => $gf, 'dam' => $gm];
            $post = $this->locusPosterior($locusKey);
            if (array_sum($post) > 0) $rows[] = ['sire' => $gf, 'dam' => $gm, 'base' => array_sum($post), 'target' => $own ? [] : $post];
        }
        $this->fixedParents = [];
        $this->familyMap = $family;
        $this->locusCache = $this->steady = [];
        foreach ($rows as $i => $row) {
            foreach ($chicks as $c) foreach (['male', 'female'] as $sex) {
                $this->sexOverride[$c] = $sex;
                if ($own && $c === $target) {
                    foreach ($this->transmission($locusKey, $row['sire'], $row['dam'], $sex) as $g => $p) $rows[$i]['own'][$sex][$g] = $p * $this->obsWeight($locusKey, $c, (string)$g);
                } else {
                    $rows[$i]['chicks'][$c][$sex] = $this->childLikelihood($locusKey, $c, $row['sire'], $row['dam']);
                }
            }
            foreach ($chicks as $c) unset($this->sexOverride[$c]);
        }
        $this->locusCache = $this->steady = [];
        return $rows;
    }

    /**
     * 座位の表（parentPairs）を組み合わせて足す。
     * @return array [全体の重み, [座位 => [対象の遺伝子型 => 重み]], ['性別|遺伝子型|…' => 重み]（性別不明の対象だけ）]
     */
    private function jointSum(array $tables, array $others, bool $own): array
    {
        $combos = [[]];
        foreach ($tables as $l => $rows) {
            $next = [];
            foreach ($combos as $c) foreach ($rows as $row) $next[] = $c + [$l => $row];
            $combos = $next;
        }
        $total = 0.0; $posts = array_fill_keys(array_keys($tables), []); $joint = [];
        foreach ($combos as $combo) {
            $w = 1.0;
            foreach ($combo as $row) $w *= $row['base'];
            foreach ($others as $c) {
                $male = $female = 0.5;
                foreach ($combo as $row) { $male *= $row['chicks'][$c]['male']; $female *= $row['chicks'][$c]['female']; }
                $w *= $male + $female;
                if ($w <= 0) continue 2;
            }
            if (!$own) {
                $total += $w;
                foreach ($combo as $l => $row) foreach ($row['target'] as $g => $p) $posts[$l][$g] = ($posts[$l][$g] ?? 0) + $w * $p / $row['base'];
                continue;
            }
            foreach (['male', 'female'] as $sex) {
                $sums = array_map(fn($row) => array_sum($row['own'][$sex]), $combo);
                $whole = $w * 0.5 * array_product($sums);
                if ($whole <= 0) continue;
                $total += $whole;
                $keys = [$sex => $w * 0.5];
                foreach ($combo as $l => $row) {
                    $next = [];
                    foreach ($row['own'][$sex] as $g => $p) {
                        if ($p <= 0) continue;
                        $posts[$l][$g] = ($posts[$l][$g] ?? 0) + $whole * $p / $sums[$l];
                        foreach ($keys as $k => $v) $next["$k|$g"] = $v * $p;
                    }
                    $keys = $next;
                }
                foreach ($keys as $k => $v) $joint[$k] = ($joint[$k] ?? 0) + $v;
            }
        }
        return [$total, $posts, $joint];
    }

    /** @var array<string, string> 父母の遺伝子型の組を1つずつ決めて数えるあいだの、父・母の遺伝子型（sexJoint だけが使う） */
    private array $fixedParents = [];

    /** 性別が不明の子を、計算のあいだだけオス・メスのどちらかとして扱う（位置 → 性別） */
    private array $sexOverride = [];

    private array $locusCache = [];

    /** true のあいだ、「羽色に出ていない」という観察（羽色からの読み取り）を制約にしない。矛盾の説明を探すときだけ使う */
    private bool $ignoreNonExpression = false;

    private function positionExists(string $pos): bool
    {
        return !empty($this->getBirdAt($pos));
    }

    private function positionSex(string $pos): ?string
    {
        if (isset($this->sexOverride[$pos])) return $this->sexOverride[$pos];
        if (strncmp($pos, 'offspring_', 10) === 0) {
            $sex = $this->getBirdAt($pos)['sex'] ?? null;
            return in_array($sex, ['male', 'female'], true) ? $sex : null;
        }
        return str_ends_with($pos, 'sire') ? 'male' : 'female';
    }

    /** [父の位置, 母の位置]。家系図の構造上、親を持たない位置（曾祖父母）は null */
    private function parentsOf(string $pos): ?array
    {
        if (strncmp($pos, 'offspring_', 10) === 0) return ['sire', 'dam'];
        return AgapornisLoci::PEDIGREE_PARENTS[$pos] ?? null;
    }

    /**
     * その位置が親である組の [配偶者の位置, 子の位置の一覧]。祖父母・曾祖父母の組の子の位置は、空欄でも含める
     * （空欄の個体は観察なしとして周辺化し、その先の記録を伝える。以前は空欄で家系が切れ、その先の祖先・子孫を使っていなかった）
     */
    private function familyOf(string $pos): array
    {
        if ($pos === 'sire' || $pos === 'dam') {
            $children = [];
            foreach (array_keys($this->familyMap['offspring'] ?? []) as $i) {
                if ($this->positionExists('offspring_' . $i)) $children[] = 'offspring_' . $i;
            }
            return [$pos === 'sire' ? 'dam' : 'sire', $children];
        }
        foreach (AgapornisLoci::PEDIGREE_PARENTS as $child => [$f, $m]) {
            if ($pos === $f || $pos === $m) return [$pos === $f ? $m : $f, [$child]];
        }
        return ['', []];
    }

    /** その座位の遺伝子型の候補（正規の表記。伴性のメスはヘミ接合） */
    /** ダークとバイオレットを1組として同時に推定するときの鍵（遺伝子型は「ダーク&バイオレット」）。どちらも常染色体で、互いに独立に伝わる */
    private const JOINT_KEY = 'dark&violet';
    private const JOINT_LOCI = ['dark', 'violet'];
    private const JOINT_SEP = '&';

    private function isSexLinked(string $locusKey): bool
    {
        return $locusKey !== self::JOINT_KEY && !empty(AgapornisLoci::genotypeData()['loci'][$locusKey]['sexLinked']);
    }

    /** 家系図に、ダークとバイオレットが紛れる見た目の個体がいるか（いれば2座位を同時に推定する） */
    private function hasLookalikeBird(): bool
    {
        $birds = array_filter($this->familyMap, fn($b, $k) => $k !== 'offspring' && is_array($b), ARRAY_FILTER_USE_BOTH);
        foreach (array_merge(array_values($birds), array_values($this->familyMap['offspring'] ?? [])) as $b) {
            if (is_array($b) && AgapornisLoci::violetLookalike($this->phenotypeOf($b)) !== null) return true;
        }
        return false;
    }

    /** 個体の見た目（羽色・濃さ欄）。申告の無い濃さ欄は使わない（AgapornisLoci::darkUndeclared） */
    private function phenotypeOf(array $bird): array
    {
        $pheno = is_array($bird['phenotype'] ?? null) ? $bird['phenotype'] : [];
        if (AgapornisLoci::darkUndeclared(is_array($bird['genotype'] ?? null) ? $bird['genotype'] : [])) unset($pheno['darkness']);
        return $pheno;
    }

    /** その位置の個体の羽色が紛れる見た目なら、ありうる（ダーク, バイオレット）の組の一覧（色名どおりと、もう一方）。でなければ null */
    private function jointReadings(string $pos): ?array
    {
        $pheno = $this->phenotypeOf($this->getBirdAt($pos) ?? []);
        if (!$pheno) return null;
        $other = AgapornisLoci::violetLookalike($pheno);
        if ($other === null) return null;
        $def = AgapornisLoci::COLOR_DEFINITIONS[strtolower((string)($pheno['baseColor'] ?? ''))]['genotype'] ?? [];
        $mine = [];
        foreach (self::JOINT_LOCI as $l) $mine[] = AgapornisLoci::canonicalGenotype($l, (string)($def[$l] ?? AgapornisLoci::wildGenotype($l)));
        return [implode(self::JOINT_SEP, $mine), implode(self::JOINT_SEP, array_map(fn($l) => AgapornisLoci::canonicalGenotype($l, (string)$other[$l]), self::JOINT_LOCI))];
    }

    private function locusGenotypes(string $locusKey, ?string $sex): array
    {
        if ($locusKey === self::JOINT_KEY) {
            $out = [];
            foreach ($this->locusGenotypes(self::JOINT_LOCI[0], $sex) as $a) foreach ($this->locusGenotypes(self::JOINT_LOCI[1], $sex) as $b) $out[] = $a . self::JOINT_SEP . $b;
            return $out;
        }
        return AgapornisLoci::canonicalGenotypes($locusKey)[$sex === 'female' ? 'female' : 'male'];
    }

    /** 創始個体の事前分布（アレル頻度が等しいハーディー・ワインベルグ比） */
    private function founderPrior(string $locusKey, ?string $sex): array
    {
        if ($locusKey === self::JOINT_KEY) {
            $out = [];
            foreach ($this->founderPrior(self::JOINT_LOCI[0], $sex) as $a => $pa) foreach ($this->founderPrior(self::JOINT_LOCI[1], $sex) as $b => $pb) $out[$a . self::JOINT_SEP . $b] = $pa * $pb;
            return $out;
        }
        $loci = AgapornisLoci::genotypeData()['loci'][$locusKey];
        $names = array_map('strval', array_keys(AgapornisLoci::LOCI[$locusKey]['alleles']));
        $n = count($names);
        $freq = [];
        foreach ($names as $a) {
            $freq[$a] = 1 / $n;
        }
        if ($this->priorMode === 'rare') $freq = AgapornisLoci::rareAlleleFrequencies($locusKey);
        $out = [];
        foreach ($this->locusGenotypes($locusKey, $sex) as $g) {
            $al = $loci['genotypes'][$g]['alleles'];
            $out[$g] = count($al) === 1 ? $freq[$al[0]] : ($al[0] === $al[1] ? 1 : 2) * $freq[$al[0]] * $freq[$al[1]];
        }
        return $out;
    }

    /** @var array<string, array> transmission の控え（座位と遺伝子型だけで決まる） */
    private array $crosses = [];

    /** 親の遺伝子型の組から、子（性別つき）の遺伝子型の分布（メンデルの分離。伴性は父の Z の片方と、母の Z か W） */
    private function transmission(string $locusKey, string $gf, string $gm, string $childSex): array
    {
        $key = "$locusKey|$gf|$gm|$childSex";
        if (isset($this->crosses[$key])) return $this->crosses[$key];
        if ($locusKey === self::JOINT_KEY) {
            [$fa0, $fb0] = explode(self::JOINT_SEP, $gf); [$ma0, $mb0] = explode(self::JOINT_SEP, $gm);
            $out = [];
            foreach ($this->transmission(self::JOINT_LOCI[0], $fa0, $ma0, $childSex) as $a => $pa) {
                foreach ($this->transmission(self::JOINT_LOCI[1], $fb0, $mb0, $childSex) as $b => $pb) $out[$a . self::JOINT_SEP . $b] = $pa * $pb;
            }
            return $this->crosses[$key] = $out;
        }
        $loci = AgapornisLoci::genotypeData()['loci'][$locusKey];
        $fa = $loci['genotypes'][$gf]['alleles'];
        $ma = $loci['genotypes'][$gm]['alleles'];
        $out = [];
        foreach ($fa as $a) {
            if ($loci['sexLinked'] && $childSex === 'female') {
                $g = $loci['byAlleles'][$a . '|W'];
                $out[$g] = ($out[$g] ?? 0) + 1 / count($fa);
                continue;
            }
            foreach ($ma as $b) {
                $pair = [$a, $b];
                sort($pair);
                $g = $loci['byAlleles'][implode('|', $pair)];
                $out[$g] = ($out[$g] ?? 0) + 1 / (count($fa) * count($ma));
            }
        }
        return $this->crosses[$key] = $out;
    }

    /**
     * 観察: その個体がこの遺伝子型でありうるか（1 か 0）
     * 1. 遺伝子型の記録があれば、その遺伝子型だけ（メスの伴性座位のホモ表記はヘミ接合と読む。無効な値は inputIssues に積み、絞り込まない）
     * 2. ダークは、濃さ欄か色名から決まればその遺伝子型だけ
     * 3. 羽色が定義にあれば、その色の見た目（phenoForm）と同じ遺伝子型だけ。色がその座位を表現していなければ、表現しない遺伝子型だけ。
     *    ただし INO の色は ino・parblue 以外の座位を隠すので絞り込まない。バイオレットは「表現している」ときだけ使う（グリーン系では見分けにくい）
     * 4. それ以外（羽色が未入力・未定義）は絞り込まない
     */
    private function obsWeight(string $locusKey, string $pos, string $g): float
    {
        if (($this->fixedParents[$pos] ?? $g) !== $g) return 0.0;
        $pin = $this->pinned[$pos] ?? null;
        // 2座位を1組で仮に決めているときは、組のほうだけで比べる（この関数は、座位ごとの観察を読むために自分を呼ぶ）
        if ($pin !== null && $pin !== $g && ($locusKey === self::JOINT_KEY || strpos($pin, self::JOINT_SEP) === false)) return 0.0;
        if ($locusKey === self::JOINT_KEY) {
            // 座位ごとの観察（記録・濃さ欄・色名）の積に、紛れる見た目の「どちらかの組」という2座位にまたがる条件を掛ける
            [$a, $b] = explode(self::JOINT_SEP, $g);
            $w = $this->obsWeight(self::JOINT_LOCI[0], $pos, $a) * $this->obsWeight(self::JOINT_LOCI[1], $pos, $b);
            if ($w <= 0) return 0.0;
            $jk = "J|$pos";
            if (!array_key_exists($jk, $this->locusCache)) $this->locusCache[$jk] = $this->jointReadings($pos);
            $readings = $this->locusCache[$jk];
            return ($readings === null || in_array($g, $readings, true)) ? $w : 0.0;
        }
        $key = "O|$locusKey|$pos|" . $this->positionSex($pos);
        if (!isset($this->locusCache[$key])) {
            $this->locusCache[$key] = $this->observation($locusKey, $pos);
        }
        $o = $this->locusCache[$key];
        if ($o === null) return 1.0;
        if ($o['type'] === 'impossible') return 0.0;
        $info = AgapornisLoci::genotypeData()['loci'][$locusKey]['genotypes'][$g];
        if ($o['type'] === 'genotype') return $g === $o['value'] ? 1.0 : 0.0;
        if ($o['type'] === 'set') return in_array($g, $o['values'], true) ? 1.0 : 0.0;
        if ($o['type'] === 'expressed') return $info['phenoForm'] !== null ? 1.0 : 0.0;
        if ($o['value'] === null && $this->ignoreNonExpression) return 1.0;
        return $info['phenoForm'] === $o['value'] ? 1.0 : 0.0;
    }

    private function observation(string $locusKey, string $pos): ?array
    {
        $bird = $this->getBirdAt($pos) ?? [];
        $data = AgapornisLoci::genotypeData();
        $loci = $data['loci'][$locusKey];
        $sex = $this->positionSex($pos);

        $known = $bird['genotype'][$locusKey] ?? null;
        // 座位名の欄に無ければ、記録のほかの書き方（欄名・登録画面のキー・連鎖する組のハプロタイプ）から読む（交配計算と同じ読み方）
        if ((!is_string($known) || $known === '') && is_array($bird['genotype'] ?? null)) {
            $known = GeneticsCalculator::recordLocusGenotype($bird['genotype'], $locusKey) ?? $known;
        }
        $unknown = $bird['genotype'][AgapornisLoci::RECORD_UNKNOWN_LOCI] ?? null;
        if (is_array($unknown)) {
            // 座位ごとの「不明」を持つ記録: 不明と記録された座位だけを羽色の観察へ回す。野生型の値は「確かめた野生型」
            if (in_array($locusKey, $unknown, true)) $known = null;
        } elseif (!empty($bird['fromDB']) && is_string($known) && !empty($loci['genotypes'][$known]['wild'])) {
            // 「不明」の一覧を持たない記録（手で書いたファイル）は、野生型の値が、確かめたものか分からない。
            // 野生型の値は「確かめた野生型」と区別できないので、記録された遺伝子型としては使わず、羽色の観察へ回す
            $known = null;
        }
        if (is_string($known) && $known !== '') {
            $info = $loci['genotypes'][$known] ?? null;
            // その性別として読んだ記録の遺伝子型（その性別にありえない値は null）
            $read = function (?string $sx) use ($info, $loci): ?string {
                $canonical = $info['canonical'] ?? null;
                if ($info !== null && $loci['sexLinked'] && $sx === 'female' && count($info['alleles']) === 2) {
                    $canonical = $info['alleles'][0] === $info['alleles'][1] ? $loci['byAlleles'][$info['alleles'][0] . '|W'] : null;
                }
                if ($info !== null && $loci['sexLinked'] && $sx === 'male' && count($info['alleles']) === 1) $canonical = null;
                return $canonical;
            };
            // 性別が不明の個体を、計算のあいだだけ片方の性別として扱っているとき: 伴性座位の記録は、アレルの数が性別を示す
            // （1つ = Z が1本のメス: inoW・+W、2つ = Z が2本のオス: +ino・inoino・++）。合わない側の性別では、入力の誤りではなく
            // 「この性別ではありえない」という観察（重み 0）。メスと分かっている個体のホモ表記（inoino → inoW）の読み替えは、ここでは使わない
            // （以前は、合わない側で記録を捨てて絞り込まず、誤りとして警告していた。ホモ表記はオス・メスの両方に読んでいた）
            if (isset($this->sexOverride[$pos]) && $info !== null && $loci['sexLinked']
                && $sex !== (count($info['alleles']) === 1 ? 'female' : 'male')) return ['type' => 'impossible'];
            $canonical = $read($sex);
            if ($canonical !== null) return ['type' => 'genotype', 'value' => $canonical];
            $this->inputIssues[] = ['position' => $pos, 'locus' => $locusKey, 'value' => $known];
        }

        $pheno = $this->phenotypeOf($bird);
        if ($locusKey === 'dark') {
            $darks = AgapornisLoci::darkGenotypesOfPhenotype($pheno);
            if ($darks === null) return null;
            return count($darks) === 1 ? ['type' => 'genotype', 'value' => $darks[0]] : ['type' => 'set', 'values' => $darks];
        }
        $def = AgapornisLoci::COLOR_DEFINITIONS[strtolower((string)($pheno['baseColor'] ?? ''))]['genotype'] ?? null;
        if ($def === null) return null;
        $form = fn(string $l) => isset($def[$l]) ? ($data['loci'][$l]['genotypes'][$def[$l]]['phenoForm'] ?? null) : null;
        $defForm = $form($locusKey);
        // ユーメラニン変異どうしの組み合わせの色は、どの変異が入っているかを見た目から決められない（Compendium p.266）。
        // その色名の個体については、ユーメラニン変異の座位を観察として使わない
        // 観察に使わないのは、その色名に出ている変異の座位だけ。出ていないユーメラニン変異の座位は色名どおり（出ていない）と読む
        // （以前は8座位すべてを読まず、パイド＋シナモンのメスの ino を +W・pldW・inoW の均等としていた。INO のメスは全身が黄色で、この色には見えない。
        // 見た目からの推定と独立検算の参照は、この座位を野生型と読む）
        if (in_array($locusKey, AgapornisLoci::eumelaninCombination($def), true)) return null;
        if ($locusKey === 'violet') {
            if ($defForm !== null) {
                // 因子の数（1因子 Vv・2因子 VV）は見た目で分かる（Compendium p.551・p.558。docs/evidence.md 2c）ので、色名どおりの見た目を観察にする。
                // 以前は「出ている」とだけ読み、DF バイオレットアクアを Vv 66.7% / VV 33.3% とし、DF バイオレット × アクアからアクアの子、
                // アクア × 1因子から2因子の子、というありえない家系を矛盾にしなかった。
                // 例外: グリーン系のバイオレット1因子のダークグリーンは、バイオレット2因子のグリーンと紛れる（VIOLET_LOOKALIKES）ので、どちらの因子数もありうる
                $look = AgapornisLoci::violetLookalike($pheno);
                if ($look !== null && isset($look['violet'])) return ['type' => 'set', 'values' => array_values(array_unique([$def['violet'], $look['violet']]))];
                return ['type' => 'form', 'value' => $defForm];
            }
            // 出ていないと言えるのは、パーブルー系（バイオレットアクアなどが別の色として定義されている）と、
            // 「ただのグリーン」の見た目（AgapornisLoci::looksPlainGreen。バイオレットを持つグリーンはダークグリーンの見た目になる。p.551・pp.554–555）。
            // グリーン系のほかの色（ダークグリーンに見える色・オリーブ・濃さ欄でダークを申告した個体）では、無いとは言い切らない
            // （以前は「ただのグリーン」も読まず、ダークグリーンに見える親にグリーンの子が続くと、親を「ダークなし・バイオレット1因子」に寄せていた:
            // 親には「バイオレット1因子はダークグリーンに見える」を使い、子には「グリーンの子がバイオレット1因子でもよい」を使う食い違い）
            if ($form('parblue') === null && !AgapornisLoci::looksPlainGreen($pheno)) return null;
            // INO の個体では、出ていないとは言い切らない（見えるかが確かめられていない。GenotypeEstimator と同じ扱い）
            if (AgapornisLoci::lociHiddenByIno($def)) return null;
        }
        if ($defForm !== null) return ['type' => 'form', 'value' => $defForm];
        // INO の色: INO に隠される座位だけは観察に使わない（見える座位は色名どおり。docs/evidence.md 2d 節）
        if (in_array($locusKey, AgapornisLoci::lociHiddenByIno($def), true)) return null;
        return ['type' => 'form', 'value' => null];
    }

    /** 無効な遺伝子型の記録（推定には使わなかったもの）。結果の inputIssues に載せる */
    private array $inputIssues = [];

    /**
     * 個体の重み: 観察 × 親側の情報。空欄の位置は観察なし（その祖先の記録は親側の情報として使う）。
     * 家系図の構造に無い位置（''）は創始個体の事前分布
     */
    private function parentWeight(string $locusKey, string $pos, ?string $sex): array
    {
        if ($pos === '') return $this->founderPrior($locusKey, $sex);
        $up = $this->upWeight($locusKey, $pos);
        $out = [];
        foreach ($up as $g => $w) $out[$g] = $w * $this->obsWeight($locusKey, $pos, $g);
        return $out;
    }

    /**
     * 子1羽ぶんの尤度: Σ_gc T(gc | 父, 母) · obs(子, gc) · down(子, gc)。
     * 性別不明の子は、常染色体の座位ではオスとして読む（オスとメスで同じ）。伴性の座位では、性別を決めて呼ぶ（parentPairs）
     */
    private function childLikelihood(string $locusKey, string $child, string $gf, string $gm): float
    {
        $sex = $this->positionSex($child);
        if ($sex === null) {
            $this->sexOverride[$child] = 'male';
            $v = $this->childLikelihood($locusKey, $child, $gf, $gm);
            unset($this->sexOverride[$child]);
            return $v;
        }
        // 子（孫を持たない）の尤度は、父母の遺伝子型だけで決まる
        $key = strncmp($child, 'offspring_', 10) === 0 ? "$locusKey|$child|$sex|$gf|$gm" : null;
        if ($key !== null && isset($this->steady[$key])) return $this->steady[$key];
        $down = $this->downWeight($locusKey, $child);
        $sum = 0.0;
        foreach ($this->transmission($locusKey, $gf, $gm, $sex) as $gc => $p) {
            $sum += $p * $this->obsWeight($locusKey, $child, $gc) * ($down[$gc] ?? 1.0);
        }
        if ($key !== null) $this->steady[$key] = $sum;
        return $sum;
    }

    /** 親側の情報: 両親（とその祖先）と兄弟姉妹の観察を周辺化した、その個体の遺伝子型の重み */
    private function upWeight(string $locusKey, string $pos): array
    {
        $sex = $this->positionSex($pos);
        $key = "U|$locusKey|$pos|$sex";
        if (isset($this->locusCache[$key])) return $this->locusCache[$key];
        // 同じ個体の2か所目: 親と事前分布は、1つ目の位置で1度だけ数える
        if (isset($this->repeated[$pos])) return $this->locusCache[$key] = array_fill_keys($this->locusGenotypes($locusKey, $sex), 1.0);
        $parents = $this->parentsOf($pos);
        // 親の位置が空欄でも、その先の祖先と兄弟姉妹の記録を使う（空欄の親は観察なしとして周辺化する）。
        // 親が家系図の構造に無い位置（曾祖父母）だけが創始個体
        if ($parents === null) {
            return $this->locusCache[$key] = $this->founderPrior($locusKey, $sex);
        }
        [$f, $m] = $parents;
        $wf = $this->parentWeight($locusKey, $f, 'male');
        $wm = $this->parentWeight($locusKey, $m, 'female');
        $siblings = array_values(array_filter($this->familyOf($f)[1], fn($c) => $c !== $pos));
        $out = array_fill_keys($this->locusGenotypes($locusKey, $sex), 0.0);
        foreach ($wf as $gf => $pf) {
            if ($pf <= 0) continue;
            foreach ($wm as $gm => $pm) {
                if ($pm <= 0) continue;
                $w = $pf * $pm;
                foreach ($siblings as $c) $w *= $this->childLikelihood($locusKey, $c, (string)$gf, (string)$gm);
                if ($w <= 0) continue;
                foreach ($this->transmission($locusKey, (string)$gf, (string)$gm, $sex) as $g => $p) $out[$g] += $w * $p;
            }
        }
        return $this->locusCache[$key] = $out;
    }

    /** 子側の情報: 配偶者と子（とその子孫）の観察を周辺化した、その個体の遺伝子型ごとの尤度 */
    private function downWeight(string $locusKey, string $pos): array
    {
        $sex = $this->positionSex($pos);
        $key = "D|$locusKey|$pos|$sex";
        if (isset($this->locusCache[$key])) return $this->locusCache[$key];
        $genos = $this->locusGenotypes($locusKey, $sex);
        [$mate, $children] = $this->familyOf($pos);
        if (!$children) return $this->locusCache[$key] = array_fill_keys($genos, 1.0);
        $isSire = $sex === 'male';
        $wy = $this->parentWeight($locusKey, $mate, $isSire ? 'female' : 'male');
        $out = [];
        foreach ($genos as $g) {
            $sum = 0.0;
            foreach ($wy as $gy => $py) {
                if ($py <= 0) continue;
                $w = $py;
                foreach ($children as $c) {
                    $w *= $isSire ? $this->childLikelihood($locusKey, $c, $g, (string)$gy) : $this->childLikelihood($locusKey, $c, (string)$gy, $g);
                    if ($w <= 0) break;
                }
                $sum += $w;
            }
            $out[$g] = $sum;
        }
        return $this->locusCache[$key] = $out;
    }




    /**
     * 結果のフォーマット
     */
    private function formatLocusResult(string $locusKey, array $config, array $candidates): array
    {
        $candidateList = [];
        foreach ($candidates as $geno => $data) {
            if ($data['probability'] > 0) {
                $candidateList[] = [
                    'genotype' => $geno,
                    'probability' => $data['probability'],
                ];
            }
        }

        $topCandidate = reset($candidateList);
        $isConfirmed = $topCandidate && $topCandidate['probability'] >= 99;

        // 座位名を取得（v6.8対応: nameは配列）
        $locusName = $config['name'] ?? $locusKey;
        if (is_array($locusName)) {
            $locusName = $locusName['ja'] ?? $locusName['en'] ?? $locusKey;
        }

        return [
            'locusKey' => $locusKey,
            'locusName' => $locusName,
            'topGenotype' => $topCandidate['genotype'] ?? '?',
            'topProbability' => $topCandidate['probability'] ?? 0,
            'isConfirmed' => $isConfirmed,
            'candidates' => $candidateList,
            'note' => $this->generateNote($locusKey, $candidateList, $isConfirmed),
        ];
    }

    /**
     * 注釈を生成
     */
    private function generateNote(string $locusKey, array $candidates, bool $isConfirmed): string
    {
        if ($isConfirmed) {
            return '';
        }

        if (count($candidates) <= 1) {
            return '';
        }

        $top = $candidates[0] ?? null;
        if ($top && $top['probability'] < 50) {
            return "{$locusKey}: 複数の可能性あり（テスト交配推奨）";
        }

        return '';
    }

    /**
     * テスト交配提案を生成
     */
    private function generateTestBreedingProposals(array $results): array
    {
        $proposals = [];
        $sex = $this->targetBird['sex'];
        $open = fn(array $r) => !$r['isConfirmed'] && $r['topProbability'] < 90 && count($r['candidates']) >= 2;

        // ダークが決まっておらず、バイオレットを持つかもしれないとき（ダークグリーンに見える個体・ルチノー・グリーンなど、羽色によらない）:
        // グリーン系の子では、ダーク1因子もバイオレット1因子も同じダークグリーンの見た目なので（VIOLET_LOOKALIKES）、2座位を別々に試す助言は役に立たない。
        // 決まるのはパーブルー系の子だけ（ダークとバイオレットが別の色として見える）なので、1つの助言にまとめる。
        // 対象がパーブルーを持たなければ子は全部グリーン系になり、ダークグリーンに見える子（パーブルーのスプリット）をもう一度
        // パーブルー系と交配する2世代目が要る。そのことも文言に入れる（以前は言わなかった）。
        // 以前はダークグリーンに見える個体だけをまとめていて、ルチノーには「子に1羽でもダークグリーンが出ればダークを持つ」と言い切っていた
        $joint = [];
        $byLocus = array_column($results, null, 'locusKey');
        $violet = $byLocus['violet'] ?? null;
        $maybeViolet = $violet !== null && ($open($violet) || !(AgapornisLoci::genotypeData()['loci']['violet']['genotypes'][$violet['topGenotype']]['wild'] ?? false));
        if (isset($byLocus['dark']) && $open($byLocus['dark']) && $maybeViolet) {
            $joint = array_values(array_filter(self::JOINT_LOCI, fn($l) => $open($byLocus[$l])));
            $proposals[] = [
                'locus' => $joint[0],
                'loci' => $joint,
                'recommendationKey' => 'tb_dark_or_violet',
                'expectedResultKey' => 'tb_dark_or_violet_result',
                'params' => [],
                // パーブルーのスプリット × パーブルーのホモ: 子の 1/2 がパーブルー系、その 1/2 がダークかバイオレットを見せる → 1羽ごとに 1/4。8 羽で 90%
                'minOffspring' => 8, 'chance' => self::appearsWithin(8, 1 / 4),
            ];
        }

        // オスが INO を持つ（かもしれない）なら、娘には INO になる子が居て、ほかの変異が隠れる。息子は母（INO でないメス）の Z を必ず1本受け取るので隠れない:
        // 数えるのを息子だけにすれば、どの座位も書いた割合のとおりに出る（以前は隠れる娘も数えて、ルチノーのオスに「8羽で 99.6%」と出した。正しくは 90.0%）
        $ino = $byLocus['ino'];
        $data = AgapornisLoci::genotypeData();
        $mayHide = $sex === 'male' && (!empty($ino['inconsistent']) || array_filter($ino['candidates'], fn($c) => in_array('ino', $data['loci']['ino']['genotypes'][$c['genotype']]['alleles'], true)));
        $sonsOnly = fn(string $locus): array => $mayHide && in_array($locus, $data['colorKey']['hiddenByIno'], true) ? ['noteKey' => 'tb_sons_only'] : [];
        foreach ($proposals as $i => $p) $proposals[$i] = $p + $sonsOnly($p['locus']);

        foreach ($results as $result) {
            if (!$open($result)) continue;

            $locusKey = $result['locusKey'];
            $candidates = $result['candidates'];
            if (in_array($locusKey, $joint, true)) continue;

            // スプリット確認用のテスト交配
            $proposal = $this->proposeTestBreeding($locusKey, $candidates, $sex);
            if ($proposal) {
                $proposals[] = $proposal + $sonsOnly($locusKey);
            }
        }

        return $proposals;
    }

    /**
     * 特定座位のテスト交配を提案。文言は画面の辞書（lang.php の tb_…）の項目名と差し込む値（params）で返す
     * （以前は日本語の文をそのまま返していて、どの言語の画面でも日本語で表示されていた）
     */
    private function proposeTestBreeding(string $locusKey, array $candidates, string $sex): ?array
    {
        $isSexLinked = (AgapornisLoci::LOCI[$locusKey]['sex_linked'] ?? false);

        // 伴性遺伝座位の場合
        if ($isSexLinked) {
            if ($sex === 'male') {
                // オスのスプリット確認 → 発現メスと交配
                return [
                    'locus' => $locusKey,
                    'recommendationKey' => 'tb_sl_male',
                    'expectedResultKey' => 'tb_recessive_result',   // 息子にも娘にも、同じ半分の割合で出る（息子は母からも変異を受け取る）
                    'params' => ['locus' => $locusKey],
                    'minOffspring' => 5, 'chance' => self::appearsWithin(5, 1 / 2),
                ];
            } else {
                // メスは表現型で確定するのでテスト不要
                return null;
            }
        }

        // 優性・不完全優性（ダーク・バイオレット・ドミナントパイド・ペールヘッド）: 変異アレルを持つかは、野生型（発現しない）個体との
        // 交配で分かる。子に1羽でも出れば保有、すべての子に出れば2因子の見込みが高い。発現個体のホモ（VV など）と組むと子はみな発現し、何も分からない
        $type = AgapornisLoci::LOCI[$locusKey]['type'] ?? '';
        if (AgapornisLoci::isDominant($type)) {
            // バイオレットはグリーン系の子では見分けにくい（observation と同じ扱い）ので、相手はパーブルー系（アクアなど）の非バイオレット
            return [
                'locus' => $locusKey,
                'recommendationKey' => $locusKey === 'violet' ? 'tb_dominant_violet' : 'tb_dominant',
                'expectedResultKey' => 'tb_dominant_result',
                'params' => ['locus' => $locusKey],
                'minOffspring' => 8, 'chance' => self::appearsWithin(8, 1 / 2),
            ];
        }

        // 常染色体劣性: 候補に出ている変異アレルのホモの個体と交配する。複数の変異アレルを持つ座位（パーブルー）では、どのホモと組むかを示す
        $data = AgapornisLoci::genotypeData()['loci'][$locusKey];
        $wild = AgapornisLoci::wildAllele($locusKey);
        $mutant = null;
        foreach ($candidates as $c) {
            foreach ($data['genotypes'][$c['genotype']]['alleles'] ?? [] as $a) {
                if ($a !== $wild) { $mutant = $a; break 2; }
            }
        }
        $homo = $mutant !== null ? ($data['byAlleles'][$mutant . '|' . $mutant] ?? null) : null;
        return [
            'locus' => $locusKey,
            'recommendationKey' => 'tb_recessive',
            'expectedResultKey' => 'tb_recessive_result',
            'params' => ['locus' => $locusKey, 'genotype' => $homo ?? $locusKey],
            'minOffspring' => 8, 'chance' => self::appearsWithin(8, 1 / 2),
        ];
    }

    /** 子1羽に $share の割合で出る変異が、$n 羽のうち1羽以上に出る確率（%、表示用） */
    private static function appearsWithin(int $n, float $share): string
    {
        return GeneticsCalculator::displayPercent(100 * (1 - (1 - $share) ** $n));
    }


    // ========================================
    // 連鎖遺伝の相（Phase）推論
    // ========================================

    /**
     * 対象個体の連鎖する組の相（並べ方）の事後確率。家系図の父・母と、対象が親である子（とその相手）を使い、
     * 計算は GeneticsCalculator::phasePosterior（組換え率と配偶子の確率）。ヘテロが2座位以上の組だけを返す。
     * （以前は色名の文字列（"lacewing" など）と子の数の割合のしきい値で cis / trans を当てていた）
     */
    public function inferLinkagePhase(): array
    {
        $t = $this->targetPosition;
        $rec = fn(?string $pos) => ($pos !== null && $pos !== '' && $this->positionExists($pos))
            ? ['sex' => $this->positionSex($pos)] + $this->getBirdAt($pos) : null;
        $own = $rec($t) ?? [];
        // 家系図の全員を、位置を番号とする個体の一覧にして渡す（祖父母・兄弟姉妹の記録も、登録画面・交配計算と同じ規則で使う）
        $birds = [];
        foreach ([...array_keys(AgapornisLoci::PEDIGREE_PARENTS), ...array_merge(...array_values(AgapornisLoci::PEDIGREE_PARENTS)), ...array_map(fn($i) => 'offspring_' . $i, array_keys($this->familyMap['offspring'] ?? []))] as $pos) {
            if (($r = $rec($pos)) === null) continue;
            [$f, $m] = $this->parentsOf($pos) ?? [null, null];
            $birds[$pos] = ['id' => $pos, 'sex' => (string)$r['sex'], 'genotype' => $r['genotype'] ?? [], 'observed' => $r['phenotype'] ?? [], 'pedigree' => ['sire' => $f, 'dam' => $m]];
        }
        $out = (new GeneticsCalculator())->phasePosterior($own, ...array_values((new KinPhases($birds))->around($t)));
        // 推定は対象自身の相を使わないので、記録にある相も添える（推定だけを出すと、記録した相が失われたように見える）
        foreach ($out as $group => $_) $out[$group]['recorded'] = GeneticsCalculator::storedPhase($group, is_array($own['genotype'] ?? null) ? $own['genotype'] : []);
        return $out;
    }

    /**
     * 子の記録が、両親の記録から生まれうるかを調べる（家系図の入力時の整合性チェック）。
     * 各個体は ['sex', 'phenotype' => ['baseColor', 'darkness'], 'genotype' => [座位 => 遺伝子型]]。
     * 家系推定と同じ観察の読み方で、座位ごとに「観察に合う遺伝子型の割り当てがあるか」を見る。
     * 羽色しか分からない親は、隠れたスプリットを持ちうる（グリーン × グリーン → アクアの子は成り立つ）。
     * @return array ['consistent' => bool, 'loci' => 成り立たない座位, 'message' => 'ja' の説明（成り立つときは null）]
     */
    public function checkOffspringConsistency(array $sire, array $dam, array $child): array
    {
        $sire['sex'] = 'male'; $dam['sex'] = 'female';
        $r = $this->estimate(['sire' => $sire, 'dam' => $dam, 'offspring' => [$child]], 'offspring_0');
        $bad = $r['confidence']['inconsistentLoci'] ?? [];
        // どの変異かを見分けられない組み合わせの羽色（ユーメラニンを減らす変異が2つ以上）は、座位ごとには何も言えない。
        // それでも、どれか1つは出ている: 両親からそのどれも出ない子なら、成り立たない
        $mixed = AgapornisLoci::eumelaninCombination(AgapornisLoci::COLOR_DEFINITIONS[strtolower((string)($this->phenotypeOf($child)['baseColor'] ?? ''))]['genotype'] ?? []);
        if ($mixed && !$bad) {
            $any = $this->estimate(['sire' => $sire, 'dam' => $dam, 'offspring' => [['sex' => $child['sex'] ?? 'unknown', 'phenotype' => [], 'genotype' => []]]], 'offspring_0');
            $shows = fn(array $l) => in_array($l['locusKey'], AgapornisLoci::EUMELANIN_LOCI, true) && array_filter($l['candidates'], fn($c) => $c['probability'] > 0
                && (AgapornisLoci::genotypeData()['loci'][$l['locusKey']]['genotypes'][$c['genotype']]['phenoForm'] ?? null) !== null);
            if (!array_filter($any['loci'], $shows)) $bad = $mixed;
        }
        $names = array_map(fn($l) => AgapornisLoci::LOCI[$l]['name']['ja'], $bad);
        return [
            'consistent' => !$bad,
            'loci' => $bad,
            'nonPenetranceLoci' => $r['confidence']['nonPenetranceLoci'] ?? [],
            'message' => $bad ? '両親の記録からは、この子は生まれません（' . implode('・', $names) . '）' : null,
        ];
    }

    /**
     * 同じ父母の子たちが、そろって生まれうるか。1羽ずつなら成り立つ子どうしが、合わせると成り立たないことがある（隠れたスプリットの仮定が子ごとに食い違う）。
     * @return array 1羽ずつの確かめでは言えない、合わない座位のキー
     */
    public function checkBroodConsistency(array $sire, array $dam, array $children): array
    {
        $sire['sex'] = 'male'; $dam['sex'] = 'female'; $children = array_values($children);
        if (count($children) < 2) return [];
        $bad = $this->estimate(['sire' => $sire, 'dam' => $dam, 'offspring' => $children], 'offspring_0')['confidence']['inconsistentLoci'] ?? [];
        foreach ($bad ? $children : [] as $c) $bad = array_diff($bad, $this->checkOffspringConsistency($sire, $dam, $c)['loci']);
        return array_values($bad);
    }
}





class GeneticsCalculator
{
    /** 子の遺伝子型の組み合わせがこの数以下なら全部を列挙する。超えるときは LIST_THRESHOLD 未満を一覧から省き、省いた確率を結果に載せる */
    private const LIST_LIMIT = 20000;   // 1行あたり約 2KB。20,000 行で約 45MB（PHP の標準のメモリ上限 128MB に収まる大きさ）
    public const LIST_THRESHOLD = 0.0001;
    /** 羽色 × 性別の数がこれ以下なら、画面の表に全部を載せる。超えるときは LIST_THRESHOLD 未満を省き、省いた確率を載せる（1行が画面の1枚の札になる） */
    private const COLOUR_LIMIT = 3000;
    /** CSV（phenotype_only）で全部を返す羽色 × 性別の数の上限。9 万行で約 100MB（PHP の標準のメモリ上限は 128MB） */
    public const COLOUR_LIMIT_ALL = 90000;

    /** 座位キー → calculateOffspring の入力欄名（f_〈欄〉 / m_〈欄〉） */
    /** 二重組換えの割合の下限。ふだんは 0（出典の率のとおり）。相が「二重組換えは無い」という前提だけで決まったかを調べるときに上げる */
    private float $minDouble = 0.0;
    /** 分からない座位の、野生型でないアレルをまれとして数えるか（phasePosterior の priorSensitive を調べるとき） */
    private bool $rareAlleles = false;
    /** phasePosterior の priorSensitive を調べるか（印を使わない計算では省く） */
    public bool $priorCheck = true;

    public const LOCUS_FIELDS = [
        'parblue' => 'parblue', 'dark' => 'dark', 'violet' => 'vio',
        'fallow_pale' => 'flp', 'fallow_bronze' => 'flb', 'pied_dom' => 'pidom', 'pied_rec' => 'pirec',
        'dilute' => 'dil', 'edged' => 'ed', 'orangeface' => 'of', 'pale_headed' => 'ph',
        'ino' => 'ino', 'opaline' => 'opaline', 'cinnamon' => 'cinnamon',
    ];

    /**
     * 1座位だけを変えた交配の子の分布（性別ごとに合計1）。calculateOffspring の結果を座位ごとに集計する。
     * @return array ['male' => [正規の遺伝子型 => 確率], 'female' => [...]]
     */
    public function locusCross(string $locus, string $male, string $female): array
    {
        $field = self::LOCUS_FIELDS[$locus];
        $res = $this->calculateOffspring(['f_' . $field => $male, 'm_' . $field => $female, 'no_filter' => 1]);
        $out = ['male' => [], 'female' => []];
        foreach ($res['genotype'] as $r) {
            $g = $this->convertToGenotypeArrayV7($r['genotype'], $r['sex']);
            $v = AgapornisLoci::canonicalGenotype($locus, $g[$locus] ?? AgapornisLoci::wildGenotype($locus, $r['sex']));
            $out[$r['sex']][$v] = ($out[$r['sex']][$v] ?? 0) + $r['probability'];
        }
        foreach ($out as $sex => $dist) {
            $total = array_sum($dist);
            if ($total > 0) {
                foreach ($dist as $v => $p) $out[$sex][$v] = round($p / $total, 10);
            }
        }
        return $out;
    }

    /**
     * 連鎖する組（LINKAGE_GROUPS）ごとの交配表。親のハプロタイプの組から、組換え率を使って子の分布を出す
     * （calculateOffspring と同じ GametesGenerator の配偶子。calculateOffspring は linkedGameteMix 経由で使う）。繁殖計画（BreedingPlan）が引く。
     * 子は座位ごとの正規の遺伝子型の組（loci の順に sep でつなぐ）で表す。
     * @return array [組] => ['loci', 'sep', 'pairSep', 'sexLinked', 'cross' => [父の鍵][母の鍵] => ['male' => [子の組 => 確率], 'female' => [...]]]
     */
    public static function linkedCrossTable(): array
    {
        static $cache = null;
        if ($cache !== null) return $cache;
        $calc = new self();
        $sep = '|'; $pairSep = '/';
        $table = [];
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) {
            $loci = $cfg['loci'];
            $sexLinked = (bool)(AgapornisLoci::LOCI[$loci[0]]['sex_linked'] ?? false);
            // すべてのハプロタイプ（座位ごとのアレルの組み合わせ）
            $haps = [[]];
            foreach ($loci as $l) {
                $next = [];
                foreach ($haps as $h) foreach (array_keys(AgapornisLoci::LOCI[$l]['alleles']) as $a) $next[] = $h + [$l => (string)$a];
                $haps = $next;
            }
            $key = fn(array $h) => implode($sep, array_map(fn($l) => $h[$l], $loci));
            $pairs = [];
            foreach ($haps as $i => $h1) {
                foreach ($haps as $j => $h2) {
                    if ($j < $i) continue;
                    $k = [$key($h1), $key($h2)]; usort($k, 'strcmp');
                    $pairs[implode($pairSep, $k)] = [$h1, $h2];
                }
            }
            $females = $sexLinked ? array_combine(array_map($key, $haps), array_map(fn($h) => [$h], $haps)) : $pairs;
            $tuple = function (string $genoKey, string $sex) use ($calc, $group, $loci, $sep) {
                $g = $calc->convertToGenotypeArrayV7([$group => $genoKey], $sex);
                return implode($sep, array_map(fn($l) => AgapornisLoci::canonicalGenotype($l, $g[$l]), $loci));
            };
            $cross = [];
            foreach ($pairs as $mk => [$m1, $m2]) {
                foreach ($females as $fk => $f) {
                    $out = ['male' => [], 'female' => []];
                    if ($sexLinked) {
                        $res = $calc->calcZLinkedV7($m1, $m2, $f[0]);
                        foreach (['male', 'female'] as $sex) {
                            foreach ($res[$sex] as $gk => $p) { $t = $tuple($gk, $sex); $out[$sex][$t] = ($out[$sex][$t] ?? 0) + $p; }
                        }
                    } else {
                        foreach ($calc->calcAutosomal1V7($m1, $m2, $f[0], $f[1]) as $gk => $p) {
                            foreach (['male', 'female'] as $sex) { $t = $tuple($gk, $sex); $out[$sex][$t] = ($out[$sex][$t] ?? 0) + $p; }
                        }
                    }
                    foreach ($out as $sex => $dist) {
                        $total = array_sum($dist);
                        foreach ($dist as $t => $p) $out[$sex][$t] = round($p / $total, 10);
                    }
                    $cross[$mk][$fk] = $out;
                }
            }
            $table[$group] = ['loci' => $loci, 'sep' => $sep, 'pairSep' => $pairSep, 'sexLinked' => $sexLinked, 'cross' => $cross];
        }
        return $cache = $table;
    }

    /**
     * 確率（%）の表示用の文字列（小数1桁）。丸めで「ありえない」「確実」に見せない:
     * 0 より大きいのに 0.0 に丸まる値は「<0.1」、100 に届かないのに 100.0 に丸まる値は「>99.9」と書く
     * （以前は 0.0488% の子を「0.0%」と表示していた。家族推定の候補は inferLocus が同じ考え方で 0.1 / 99.9 に寄せる）。
     * 浮動小数の誤差（1e-9 % 未満）は 0・100 として扱う。
     */
    public static function displayPercent(float $percent): string
    {
        if ($percent > 1e-9 && $percent < 0.05) return '<0.1';
        if ($percent < 100 - 1e-9 && $percent >= 99.95) return '>99.9';
        return number_format($percent, 1);
    }

    /**
     * 全座位・全組み合わせの交配表（繁殖計画 BreedingPlan が引く。JS へは渡さない）
     * @return array [座位][父の遺伝子型][母の遺伝子型] => ['male' => [...], 'female' => [...]]
     */
    public static function crossTable(): array
    {
        static $cache = null;
        if ($cache !== null) return $cache;
        $calc = new self();
        $table = [];
        foreach (array_keys(self::LOCUS_FIELDS) as $locus) {
            $g = AgapornisLoci::canonicalGenotypes($locus);
            foreach ($g['male'] as $m) {
                foreach ($g['female'] as $f) {
                    $table[$locus][$m][$f] = $calc->locusCross($locus, $m, $f);
                }
            }
        }
        return $cache = $table;
    }

    /**
     * 常染色体遺伝計算
     */
    private function calcAutosomal(string $locus, string $fVal, string $mVal): array
    {
        $fAlleles = AgapornisLoci::splitGenotype($locus, $fVal);
        $mAlleles = AgapornisLoci::splitGenotype($locus, $mVal);
        if ($fAlleles === null || $mAlleles === null || count($fAlleles) !== 2 || count($mAlleles) !== 2) {
            // resolveParent が検証しているので、ここに来るのは内部の誤り。別の値で続けずに止める
            throw new InvalidArgumentException("calcAutosomal: invalid genotype for $locus: \"$fVal\" x \"$mVal\"");
        }
        $results = [];
        foreach ($fAlleles as $fa) {
            foreach ($mAlleles as $ma) {
                $pair = [$fa, $ma];
                sort($pair);
                $geno = implode('/', $pair);
                $results[$geno] = ($results[$geno] ?? 0) + 0.25;
            }
        }
        return $results;
    }

    // ========================================
    // v7.0: 連鎖遺伝計算メソッド
    // ========================================

    /**
     * Z染色体連鎖座位の計算（v7.0）
     *
     * GametesGenerator を使用して組み換え率を考慮した計算を行う。
     *
     * @param array $sireZ1 父のZ1ハプロタイプ
     * @param array $sireZ2 父のZ2ハプロタイプ
     * @param array $damZ1 母のZ1ハプロタイプ
     * @return array ['male' => [...], 'female' => [...]]
     */
    private function calcZLinkedV7(array $sireZ1, array $sireZ2, array $damZ1): array
    {
        // 父の配偶子生成（組み換えあり）
        $sireGametes = GametesGenerator::generateZLinkedMale($sireZ1, $sireZ2);

        // 母の配偶子生成（組み換えなし、Z:50% W:50%）
        $damGametes = GametesGenerator::generateZLinkedFemale($damZ1);

        // 子の遺伝型分布を計算
        $offspring = GametesGenerator::combineGametes($sireGametes, $damGametes);

        // オス（ZZ）とメス（ZW）に分離
        $maleResults = [];
        $femaleResults = [];

        foreach ($offspring as $genoKey => $prob) {
            if (strpos($genoKey, '/W') !== false) {
                // メス（Z/W）
                $femaleResults[$genoKey] = $prob;
            } else {
                // オス（Z/Z）
                $maleResults[$genoKey] = $prob;
            }
        }

        return [
            'male' => $maleResults,
            'female' => $femaleResults,
        ];
    }

    /**
     * 常染色体連鎖座位の計算（v7.0）
     *
     * dark-parblue の連鎖を考慮した計算。
     *
     * @param array $sireChr1 父の染色体1
     * @param array $sireChr2 父の染色体2
     * @param array $damChr1 母の染色体1
     * @param array $damChr2 母の染色体2
     * @return array 遺伝型 => 確率
     */
    private function calcAutosomal1V7(
        array $sireChr1, array $sireChr2,
        array $damChr1, array $damChr2
    ): array {
        $sireGametes = GametesGenerator::generateAutosomal1($sireChr1, $sireChr2);
        $damGametes = GametesGenerator::generateAutosomal1($damChr1, $damChr2);

        return GametesGenerator::combineGametes($sireGametes, $damGametes);
    }

    /**
     * 羽色（表現型）から、計算に使う遺伝子型を作る。
     *
     * - 羽色が未指定、または COLOR_DEFINITIONS に無いときは、エラーを積んで null を返す。未知の羽色を野生型として扱わない。
     * - 羽色から分かるのは「表現している座位」だけで、隠れたスプリットは分からない。スプリットなしとして計算するので、
     *   その仮定を $assumptions に積む（no_hidden_splits）。
     * - INO の色は濃さ欄が sf / df でない限りダーク因子が分からない。dd として計算し、仮定に積む（ino_dark_unknown）。
     * - グリーン系の「ダーク1因子」の色（バイオレットなし・1因子）は、ダークを1つ減らしバイオレットを1つ増やした個体とも取れる
     *   （violetLookalike）。$alternatives に2通りを同じ重みで返し、仮定に積む（dark_or_violet。value・to は2通りのダーク・バイオレット）。交配計算は2通りの結果を平均する。返り値は1つ目（色名どおりの読み方）。
     *
     * @param array|null $alternatives 出力: [[重み, 遺伝子型], ...]（重みの和は1。紛れない色では1通り）
     * @return array|null 座位キー => 遺伝子型（その性別の表記）
     */
    private function phenotypeToGenotype(string $baseColor, string $darkness, string $side, string $sex, array &$errors, array &$assumptions, ?array &$alternatives = null): ?array
    {
        $alternatives = null;
        if ($baseColor === '') {
            $errors[] = ['code' => 'colour_missing', 'parent' => $side];
            return null;
        }
        $byColor = AgapornisLoci::genotypeData()['byColor'][$baseColor][$sex] ?? null;
        if ($byColor === null) {
            $errors[] = ['code' => 'colour_unknown', 'parent' => $side, 'value' => $baseColor];
            return null;
        }
        $geno = [];
        foreach (array_keys(self::LOCUS_FIELDS) as $locus) {
            $geno[$locus] = $byColor[$locus] ?? AgapornisLoci::wildGenotype($locus, $sex);
        }
        $dark = AgapornisLoci::resolveDarkGenotype(['baseColor' => $baseColor, 'darkness' => $darkness]);
        if ($dark === null) {
            $dark = AgapornisLoci::wildGenotype('dark');
            $assumptions[] = ['code' => 'ino_dark_unknown', 'parent' => $side];
        }
        $geno['dark'] = $dark;
        $alternatives = [[1.0, $geno]];
        $lookalike = AgapornisLoci::violetLookalike(['baseColor' => $baseColor, 'darkness' => $darkness]);
        if ($lookalike !== null) {
            $alternatives = [[0.5, $geno], [0.5, array_merge($geno, $lookalike)]];
            $assumptions[] = ['code' => 'dark_or_violet', 'parent' => $side,
                'value' => implode(' ', array_map(fn($l) => $geno[$l], array_keys($lookalike))), 'to' => implode(' ', $lookalike)];
        }
        // INO の色: ダーク以外の隠される座位（パイドなど）も見た目に出ないので、羽色からは野生型として読む。そう申告する
        $hidden = array_values(array_diff(AgapornisLoci::lociHiddenByIno($geno), ['dark']));
        if ($hidden) $assumptions[] = ['code' => 'ino_hidden', 'parent' => $side, 'loci' => $hidden];
        if (AgapornisLoci::eumelaninCombination($geno)) $assumptions[] = ['code' => 'eumelanin_combination', 'parent' => $side];
        // 見た目が同じで因子の数が違う遺伝子型がある座位（ドミナントパイドの Pi+ と PiPi）: 羽色からは色名どおりの1因子として計算する。そう申告する
        // （PiPi の親なら子はみなパイドで、結果が変わる。以前は申告せず、申告は「隠れたスプリットなし」（劣性の話）だけだった）
        $loci = AgapornisLoci::genotypeData()['loci'];
        $sameLook = [];
        foreach ($geno as $l => $v) {
            $form = $loci[$l]['genotypes'][$v]['phenoForm'] ?? null;
            if ($form === null || isset($lookalike[$l]) || in_array($l, $hidden, true)) continue;
            $n = count(array_filter(AgapornisLoci::canonicalGenotypes($l)[$sex], fn($g) => ($loci[$l]['genotypes'][$g]['phenoForm'] ?? null) === $form));
            if ($n > 1) $sameLook[] = $l;
        }
        if ($sameLook) $assumptions[] = ['code' => 'dominant_single_factor', 'parent' => $side, 'loci' => $sameLook];
        // INO の色のバイオレット: INO の個体でバイオレットが見えるかは確かめられていない（docs/evidence.md 2d）。羽色からは「無し」として計算する。そう申告する
        if (AgapornisLoci::lociHiddenByIno($geno) && !isset($byColor['violet'])) $assumptions[] = ['code' => 'ino_violet_unknown', 'parent' => $side];
        $assumptions[] = ['code' => 'no_hidden_splits', 'parent' => $side];
        return $geno;
    }

    /**
     * 子孫計算（v7.0: 連鎖遺伝対応版）
     *
     * v7.0以降、連鎖座位の組み換え率を考慮した計算が常時有効。
     */
    public function calculateOffspring(array $input): array
    {
        // v7.0以降: 連鎖遺伝計算を常時使用
        return $this->calculateOffspringV7($input);
    }

    /**
     * v7.0 子孫計算 - 連鎖遺伝対応版
     *
     * GametesGenerator を使用して連鎖座位の組み換え率を考慮した計算を行う。
     */
    private function calculateOffspringV7(array $input): array
    {
        // 入力の検証と正規化。不正・未知の値は別の値に置き換えず、エラーとして返す（Unknown ≠ Wild Type）
        $errors = []; $notices = []; $assumptions = [];
        $sire = $this->resolveParent($input, 'f', 'male', $errors, $notices, $assumptions);
        $dam = $this->resolveParent($input, 'm', 'female', $errors, $notices, $assumptions);
        // Z の3座位がすべてヘテロのオスでは、結果が二重組換えの割合に左右される。その割合は出典の3つの組換え率（3%・30%・33%）から
        // 0% と決まるが、直接数えた実測ではない（docs/evidence.md）。前提として結果に載せる
        if ($sire !== null) {
            foreach ($sire['Z_linked'] ?? [] as [$h1, $h2]) {
                if ($h2 !== null && count(array_filter(array_keys($h1), fn($l) => $h1[$l] !== $h2[$l])) === count($h1)) {
                    $assumptions[] = ['code' => 'z_double_crossover', 'parent' => 'f'];
                    break;
                }
            }
        }
        if ($errors) {
            return [
                'error' => 'invalid_input',
                'errors' => $errors,
                'notices' => $notices,
                'assumptions' => $assumptions,
                'phenotype' => [], 'genotype' => [], 'results' => [],
                'linkage_mode' => true,
            ];
        }
        foreach ([['f', $sire], ['m', $dam]] as [$side, $parent]) {
            foreach ($parent['loci'] as $field => $value) $input[$side . '_' . $field] = $value;
        }

        // 親の読み方が2通りあるとき（羽色が紛れる: dark_or_violet）は、父と母の読み方の組ごとに計算し、重みを掛けて合わせる
        $pairs = [];
        foreach ($sire['alternatives'] ?? [[1.0, $sire]] as [$ws, $s]) {
            foreach ($dam['alternatives'] ?? [[1.0, $dam]] as [$wd, $d]) $pairs[] = [$ws * $wd, $s, $d];
        }
        $parts = [];
        foreach ($pairs as [$w, $s, $d]) {
            // Z染色体連鎖座位の計算（組み換え率適用）。相が未確定の親は、相の並べ方を重み付きで平均した配偶子分布を使う
            $zOffspring = GametesGenerator::combineGametes(
                $this->linkedGameteMix('Z_linked', $s['Z_linked']),
                GametesGenerator::generateZLinkedFemale($d['Z_linked'][0][0])
            );
            $zLinkedResults = ['male' => [], 'female' => []];
            foreach ($zOffspring as $genoKey => $prob) {
                $zLinkedResults[strpos($genoKey, '/W') !== false ? 'female' : 'male'][$genoKey] = $prob;
            }

            // 常染色体連鎖座位の計算（組み換え率適用）
            $autosomal1Results = GametesGenerator::combineGametes(
                $this->linkedGameteMix('autosomal_1', $s['autosomal_1']),
                $this->linkedGameteMix('autosomal_1', $d['autosomal_1'])
            );

            // 独立座位の計算（連鎖する組に入らない座位。値は resolveParent が検証済みの正規の遺伝子型）
            $independentLoci = [];
            foreach (AgapornisLoci::INDEPENDENT_LOCI as $locus) {
                $independentLoci[self::LOCUS_FIELDS[$locus]] = $this->calcAutosomal($locus, $s['loci'][self::LOCUS_FIELDS[$locus]], $d['loci'][self::LOCUS_FIELDS[$locus]]);
            }
            $parts[] = [$w, $zLinkedResults, $autosomal1Results, $independentLoci];
        }

        // 羽色ごとの表だけが要るとき（CSV）: 遺伝子型を並べずに正確に求める（以前は全部を並べていて、11 座位以上のヘテロでメモリ不足で止まった）
        if (!empty($input['phenotype_only'])) {
            [$colours, $colourCut] = $this->phenotypeTable($parts, self::COLOUR_LIMIT_ALL, false, false);
            $result = ['phenotype' => $colours, 'genotype' => [], 'results' => [], 'linkage_mode' => true];
            if ($colourCut > 0) $result['omitted'] = ['phenotypeProbability' => 1 - array_sum(array_column($colours, 'probability')), 'threshold' => $colourCut];
            if ($notices) $result['notices'] = $notices;
            if ($assumptions) $result['assumptions'] = $assumptions;
            return $result;
        }

        // 結果を組み合わせる
        // v7.3.15: no_filterオプションで確率フィルタリングを無効化可能
        // 組み合わせの数が LIST_LIMIT 以下なら全部を列挙する（確率の和は1）。それを超えるときだけ、確率が LIST_THRESHOLD 未満の
        // 遺伝子型を一覧から省き、省いた分の確率を omitted に載せる（黙って捨てない）。no_filter なら常に全部
        $combos = 0;
        foreach ($parts as [, $zLinkedResults, $autosomal1Results, $independentLoci]) {
            $combos += count($autosomal1Results) * (count($zLinkedResults['male']) + count($zLinkedResults['female']))
                * array_product(array_map('count', $independentLoci));
        }
        $noFilter = !empty($input['no_filter']) || $combos <= self::LIST_LIMIT;
        $PROB_THRESHOLD = $noFilter ? 0 : self::LIST_THRESHOLD;
        // 省く基準は、読み方の組を合わせたあとの確率に当てる: 組ごとの確率を並べて持ったまま掛け合わせ、その合計で判定する
        // （以前は組ごとに threshold / 組の数 で先に省いていて、一方の組の分がそれより小さいと合計が小さく出た。0.0128% の遺伝子型が一覧から落ちていた）
        $allResults = [];
        $weights = array_column($parts, 0);
        foreach (['male', 'female'] as $childSex) {
            $this->enumerateGenotypes($this->jointUnits($parts, $childSex), 0, [], $weights, $PROB_THRESHOLD, $childSex, $allResults);
        }

        // 結果を集約
        $withRecords = !empty($input['offspring_records']);
        $crosses = $withRecords ? $this->openCrosses($sire, $dam, $assumptions) : [];
        $phenotypeAggregated = [];
        $genotypeAggregated = [];

        for ($n = 0, $total = count($allResults); $n < $total; $n++) {
            $r = $allResults[$n];
            $allResults[$n] = null;   // 集計した行は手放す（同じ行を二重に持つと、組み合わせの多い交配でメモリが倍になる）
            $prob = $r['prob'];
            $sex = $r['sex'];
            $geno = $r['geno'];

            $genotype = $this->convertToGenotypeArrayV7($geno, $sex);
            $colorInfo = AgapornisLoci::resolveColor($genotype);
            // v7.3.14: 両言語を保存し、表示層で選択できるようにする
            $colorNameJa = $colorInfo['ja'] ?? 'Unknown';
            $colorNameEn = $colorInfo['en'] ?? 'Unknown';

            $splits = $this->extractSplitsV7($geno, $sex);

            $phenoKey = $this->phenotypeRow($phenotypeAggregated, $colorInfo, $sex, $genotype);
            $phenotypeAggregated[$phenoKey]['probability'] += $prob;
            if ($withRecords) $this->collectRecordValues($phenotypeAggregated[$phenoKey], $genotype, $geno, $sex);
            if (!empty($splits)) {
                foreach ($splits as $s) {
                    if (!in_array($s, $phenotypeAggregated[$phenoKey]['splits'])) {
                        $phenotypeAggregated[$phenoKey]['splits'][] = $s;
                    }
                }
            }

            $genoKey = json_encode($geno) . '|' . $sex;
            if (!isset($genotypeAggregated[$genoKey])) {
                $genotypeAggregated[$genoKey] = [
                    'genotype' => $geno,
                    'sex' => $sex,
                    'probability' => 0,
                    'phenotype' => $colorNameJa,
                    'phenotype_ja' => $colorNameJa,
                    'phenotype_en' => $colorNameEn,
                ];
            }
            $genotypeAggregated[$genoKey]['probability'] += $prob;
        }

        // 見た目 × 性別ごとの「登録の下書き」: その組の子すべてで同じ座位は記録し、ばらつく座位は「不明」にする。
        // 画面から頼まれたときだけ作る（繁殖計画の検算は計算結果を何百も溜めるので、そこでは作らない）
        if ($withRecords) $this->addRecordTemplates($phenotypeAggregated, $crosses);

        // 確率でソート
        uasort($phenotypeAggregated, fn($a, $b) => $b['probability'] <=> $a['probability']);
        uasort($genotypeAggregated, fn($a, $b) => $b['probability'] <=> $a['probability']);

        $phenotypeResults = array_values($phenotypeAggregated);
        $genotypeResults = array_values($genotypeAggregated);

        $result = [
            'phenotype' => $phenotypeResults,
            'genotype' => $genotypeResults,
            'results' => $genotypeResults,
            'linkage_mode' => true,
        ];
        // 一覧から省いた分（組み合わせが多すぎるときだけ）。遺伝子型の一覧の和 + omitted.probability = 1、
        // 羽色の表の和 + omitted.phenotypeProbability = 1（羽色の表は遺伝子型の一覧から作らず、別に正確に求める。
        // 以前は省いた残りの遺伝子型だけを羽色ごとに足していて、9 座位のヘテロで羽色の確率の 7 割が消え、12 座位では 1 色も出なかった）
        $listed = array_sum(array_column($genotypeResults, 'probability'));
        if (!$noFilter && $listed < 1 - 1e-9) {
            [$colours, $colourCut] = $this->phenotypeTable($parts, self::COLOUR_LIMIT, $withRecords, true, $crosses);
            $result['phenotype'] = $colours;
            $result['omitted'] = ['probability' => 1 - $listed, 'threshold' => self::LIST_THRESHOLD, 'combinations' => $combos,
                'phenotypeProbability' => $colourCut > 0 ? 1 - array_sum(array_column($colours, 'probability')) : 0.0];
        }
        // 入力の読み替え（表記のそろえ）と、結果が依存する仮定（不明な情報の扱い）
        if ($notices) $result['notices'] = $notices;
        if ($assumptions) $result['assumptions'] = $assumptions;
        return $result;
    }

    /**
     * 交配結果の「見た目 × 性別」の組に、子1つ（遺伝子型の行）の座位ごとの値と、連鎖する組のハプロタイプの対を積む。
     * 行そのものは持たない（組み合わせが多い交配でもメモリを食わない）。
     */
    private function collectRecordValues(array &$agg, array $genotype, array $raw, string $sex): void
    {
        $data = AgapornisLoci::genotypeData();
        foreach (array_keys(AgapornisLoci::LOCI) as $locus) {
            $v = $genotype[$locus] ?? AgapornisLoci::wildGenotype($locus, $sex);
            $agg['_values'][$locus][$data['loci'][$locus]['genotypes'][$v]['canonical'] ?? $v] = true;
        }
        foreach (array_keys(AgapornisLoci::LINKAGE_GROUPS) as $group) {
            [$pair, $h] = $this->haplotypePair((string)($raw[$group] ?? ''));
            $agg['_haps'][$group][$pair] = $h;
        }
    }

    /** 連鎖する組の子の表記（染色体1/染色体2。メスの Z は 〈Z〉/W）→ [並びによらない鍵, ハプロタイプの対] */
    private function haplotypePair(string $raw): array
    {
        $h = array_map(fn($k) => $k === 'W' ? null : GametesGenerator::keyToHaplotype($k), explode('/', $raw));
        $keys = array_map(fn($x) => $x === null ? 'W' : json_encode($x), $h);
        sort($keys);
        return [implode('/', $keys), $h];
    }

    /**
     * 親の値が仮定（assumptions の no_hidden_splits・record_unknown_loci）の座位ごとに、子に出うる遺伝子型を並べる。
     * 仮定した座位の親は、その羽色のまま取りうる遺伝子型のどれでもよいものとして、1座位の交配表を引く。計算に使った値どうしの組は含めない。
     * @return array [座位 => ['male' => [遺伝子型, ...], 'female' => [...]]]
     */
    private function openCrosses(array $sire, array $dam, array $assumptions): array
    {
        $assumed = ['f' => [], 'm' => []];
        foreach ($assumptions as $a) {
            if ($a['code'] === 'no_hidden_splits') $assumed[$a['parent']] = array_keys(AgapornisLoci::LOCI);
            if ($a['code'] === 'record_unknown_loci') $assumed[$a['parent']] = $a['loci'];
        }
        $values = ['f' => [], 'm' => []];
        foreach ([['f', 'male', $sire], ['m', 'female', $dam]] as [$side, $sex, $parent]) {
            foreach ($parent['alternatives'] ?? [[1.0, $parent]] as [, $reading]) {
                $g = array_map(fn($field) => $reading['loci'][$field], self::LOCUS_FIELDS);
                $look = AgapornisLoci::resolveColor($g)['ja'] ?? '';
                foreach ($g as $locus => $value) {
                    $values[$side][$locus][$value] ??= true;   // true = 計算に使った読み方の値、false = ほかに取りうる値
                    if (!in_array($locus, $assumed[$side], true)) continue;
                    foreach (AgapornisLoci::canonicalGenotypes($locus)[$sex] as $other) {
                        if ((AgapornisLoci::resolveColor([$locus => $other] + $g)['ja'] ?? '') === $look && $other !== $value) $values[$side][$locus][$other] = false;
                    }
                }
            }
        }
        $out = [];
        foreach (array_unique(array_merge($assumed['f'], $assumed['m'])) as $locus) {
            $seen = ['male' => [], 'female' => []];
            foreach ($values['f'][$locus] as $f => $usedF) foreach ($values['m'][$locus] as $m => $usedM) {
                if ($usedF && $usedM) continue;   // 計算に使った値どうしの子は、組の子の値に入っている（読み方が2通りあるときは、その読み方で生まれる子の分だけ）
                foreach ($this->locusCross($locus, (string)$f, (string)$m) as $sex => $dist) $seen[$sex] += $dist;
            }
            $out[$locus] = array_map(fn($d) => array_map('strval', array_keys($d)), $seen);
        }
        return $out;
    }

    /**
     * 羽色 × 性別の行に、登録の下書き（offspringRecordTemplate）を付ける。
     * 見た目では区別できない2色（AgapornisLoci::violetTwin。ダークグリーンとバイオレットグリーンなど）が、どちらもこの組から生まれるときは、
     * 'twin' にもう一方の色名を入れ、ダークとバイオレットを「不明」にして、似ている先の羽色で登録する。
     * 以前は、選んだ行のとおり「ダーク1因子・バイオレット無し」と確かめたことにして記録していて、半分は外れた
     */
    private function addRecordTemplates(array &$rows, array $crosses): void
    {
        foreach ($rows as &$row) {
            $child = array_map(fn($values) => (string)array_key_first($values), $row['_values']);
            $twin = AgapornisLoci::violetTwin($child);
            $other = $twin === null ? null : $rows[$this->rowKey(AgapornisLoci::resolveColor($twin[0] + $child), $row['sex'])] ?? null;
            if ($other !== null) $row['twin'] = ['ja' => $other['phenotype_ja'], 'en' => AgapornisLoci::displayName((AgapornisLoci::COLOR_DEFINITIONS[$other['colorKey']] ?? []) + ['en' => $other['phenotype_en']], false)];
            $row['record'] = $this->offspringRecordTemplate($row, $crosses);
            ['hidden' => $row['hidden']] = $row['record'];
            unset($row['record']['hidden']);
            if ($other !== null && !$twin[1]) $row['record']['colour'] = $other['colorKey'];
        }
        unset($row);
        foreach ($rows as &$row) unset($row['_values'], $row['_haps']);
    }

    /** 羽色 × 性別の行の鍵 */
    private function rowKey(array $colorInfo, string $sex): string
    {
        return (($colorInfo['key'] ?? null) !== null ? 'key:' . $colorInfo['key'] : 'name:' . ($colorInfo['ja'] ?? 'Unknown')) . '|' . $sex;
    }

    /**
     * 交配結果の「見た目 × 性別」の組から、子を個体として登録するときの下書きを作る。
     * 組の子すべてで同じ遺伝子型の座位は記録し、子によって違う座位（スプリットかどうかが見た目で分からない）は「不明」にする。
     * 親の値が仮定（羽色から補った・記録で「不明」）の座位は、親がその羽色のほかの遺伝子型でも子の値が変わらないときだけ記録する。
     * （以前は仮定のまま「野生型と確かめた」と記録し、その子で親を推定すると、仮定が証拠になって確信度が上がった）
     * 連鎖する組は、組の子すべてで同じハプロタイプの対なら相が確定（haplotypes に入れる）、違えば入れない（相は不明）。
     * @param array $crosses openCrosses の値（親の値が仮定の座位 → 性別ごとの、子に出うる遺伝子型）
     * @return array ['genotype' => [座位 → 正規の遺伝子型（記録する座位だけ）], 'unknown' => [座位, ...],
     *                'haplotypes' => [組 → [染色体1, 染色体2|null]], 'colour' => 行の色と違う羽色で登録するときの色キー,
     *                'hidden' => [隠した変異のある座位 → ['seen' => 組の子の遺伝子型, 'open' => 親の仮定が違えば出うる遺伝子型]]（addRecordTemplates が行へ移す）]
     */
    private function offspringRecordTemplate(array $agg, array $crosses = []): array
    {
        $genotype = []; $unknown = []; $haplotypes = []; $hidden = [];
        $child = array_map(fn($values) => (string)array_key_first($values), $agg['_values']);
        $look = fn(array $g) => AgapornisLoci::resolveColor($g)['ja'] ?? '';
        $comparable = $look($child) === $agg['phenotype_ja'];
        foreach (array_keys(AgapornisLoci::LOCI) as $locus) {
            $values = $agg['_values'][$locus];
            // 仮定した座位: 子に出うる遺伝子型のうち、この見た目になるもの
            $open = array_filter($crosses[$locus][$agg['sex']] ?? [], fn($g) => !$comparable || $look([$locus => $g] + $child) === $agg['phenotype_ja']);
            $alike = isset($agg['twin']) && in_array($locus, ['dark', 'violet'], true);   // もう一方の色と、見た目では区別できない
            if (!$alike && count($values) === 1 && !array_diff($open, [(string)array_key_first($values)])) $genotype[$locus] = (string)array_key_first($values);
            else $unknown[] = $locus;
            if (array_intersect(array_keys(AgapornisLoci::LOCI[$locus]['alleles']), $agg['splits'])) $hidden[$locus] = ['seen' => array_map('strval', array_keys($values)), 'open' => array_values($open)];
        }
        foreach ($agg['_haps'] ?? [] as $group => $pairs) {
            if (count($pairs) !== 1 || array_intersect(AgapornisLoci::LINKAGE_GROUPS[$group]['loci'], $unknown)) continue;
            $h = array_values($pairs)[0];
            $haplotypes[$group] = [$h[0], $h[1] ?? null];
        }
        return ['genotype' => $genotype, 'unknown' => $unknown, 'haplotypes' => $haplotypes, 'hidden' => $hidden];
    }

    /**
     * 羽色 × 性別ごとの確率を、遺伝子型を並べずに正確に求める（遺伝子型の組み合わせが LIST_LIMIT を超える交配と CSV が使う）。
     * 独立に決まる単位（Z の連鎖群・常染色体の連鎖群・独立な座位）ごとに、同じ見た目になる遺伝子型を先に1つの類にまとめてから掛け合わせる。
     * INO が出ている子では、INO に隠される座位（AgapornisLoci::lociHiddenByIno）は見た目を分けないので、その座位の違いもまとめる。
     * 類の組と羽色の名前は1対1（色の署名と名前が1対1）なので、確率が $threshold 未満の枝は、ほかの羽色の確率を変えずに刈れる。
     * @param array $parts 親の読み方の組ごとの [重み, Z, 常染色体の連鎖群, 独立な座位]
     * @param bool $withSplits スプリットの一覧も作るか（CSV は使わないので作らない。メモリを半分にする）
     * @param int $limit 羽色 × 性別の数がこれ以下なら全部を返し、超えるときだけ LIST_THRESHOLD 未満を省く
     * @return array [羽色 × 性別の行（calculateOffspring の phenotype と同じ形。確率の高い順）, 省く基準（省いていなければ 0）]
     */
    private function phenotypeTable(array $parts, int $limit, bool $withRecords, bool $withSplits = true, array $crosses = []): array
    {
        // 性別・Z の類ごとに、掛け合わせる単位の並びを作る
        $jobs = []; $count = 0;
        foreach (['male', 'female'] as $sex) {
            $units = $this->jointUnits($parts, $sex);
            $z = $this->looksOf('Z_linked', $units['Z_linked'], $sex, []);
            unset($units['Z_linked']);
            $rest = [];
            foreach ($z as $zClass) {
                $hidden = AgapornisLoci::lociHiddenByIno($zClass['genotype']);
                $h = $hidden ? 1 : 0;
                if (!isset($rest[$h])) {
                    $rest[$h] = [];
                    foreach ($units as $field => $dist) $rest[$h][] = $this->looksOf($field, $dist, $sex, $hidden);
                }
                $jobs[] = [$sex, $zClass, $rest[$h]];
                $count += array_product(array_map('count', $rest[$h]));
            }
        }
        $threshold = $count <= $limit ? 0.0 : self::LIST_THRESHOLD;
        $weights = array_column($parts, 0);
        $rows = [];
        foreach ($jobs as [$sex, $zClass, $units]) {
            $this->addLooks($rows, $units, 0, array_map(fn($a, $b) => $a * $b, $weights, $zClass['prob']), [$zClass], $sex, $threshold, $withRecords, $withSplits);
        }
        if ($withRecords) $this->addRecordTemplates($rows, $crosses);
        uasort($rows, fn($a, $b) => $b['probability'] <=> $a['probability']);
        return [array_values($rows), $threshold];
    }

    /**
     * 1つの単位の遺伝子型の分布（jointUnits の値）を、見た目（$hidden の座位を除く表現型の形）が同じものどうしでまとめる。
     * スプリット・座位の値・ハプロタイプは、読み方の組ごとに、その組で生まれうる遺伝子型の分だけを持つ
     */
    private function looksOf(string $field, array $dist, string $sex, array $hidden): array
    {
        $data = AgapornisLoci::genotypeData()['loci'];
        $classes = [];
        foreach ($dist as $key => $probs) {
            $raw = [$field => $key];
            $genotype = $this->convertToGenotypeArrayV7($raw, $sex);
            $look = [];
            foreach ($genotype as $locus => $g) $look[] = in_array($locus, $hidden, true) ? '' : (string)$data[$locus]['genotypes'][$g]['phenoForm'];
            $look = implode('|', $look);
            if (!isset($classes[$look])) $classes[$look] = ['prob' => array_fill(0, count($probs), 0.0), 'genotype' => $genotype, 'splits' => [], 'values' => [], 'haps' => []];
            $c = &$classes[$look];
            $splits = array_fill_keys($this->extractSplitsV7($raw, $sex, $hidden), true);
            $pair = isset(AgapornisLoci::LINKAGE_GROUPS[$field]) ? $this->haplotypePair((string)$key) : null;
            foreach ($probs as $i => $p) {
                if ($p <= 0) continue;
                $c['prob'][$i] += $p;
                $c['splits'][$i] = ($c['splits'][$i] ?? []) + $splits;
                foreach ($genotype as $locus => $g) $c['values'][$i][$locus][$data[$locus]['genotypes'][$g]['canonical']] = true;
                if ($pair !== null) $c['haps'][$i][$field][$pair[0]] = $pair[1];
            }
            unset($c);
        }
        return array_values($classes);
    }

    /** phenotypeTable の掛け合わせ: 単位を1つずつ決め、全部決まったら羽色の行に確率・スプリット・記録の値を足す。$probs と刈り方は enumerateGenotypes と同じ */
    private function addLooks(array &$rows, array $units, int $i, array $probs, array $chosen, string $sex, float $threshold, bool $withRecords, bool $withSplits): void
    {
        $prob = array_sum($probs);
        if ($prob < $threshold || $prob <= 0) return;
        if ($i < count($units)) {
            foreach ($units[$i] as $class) {
                $this->addLooks($rows, $units, $i + 1, array_map(fn($a, $b) => $a * $b, $probs, $class['prob']), array_merge($chosen, [$class]), $sex, $threshold, $withRecords, $withSplits);
            }
            return;
        }
        $genotype = array_merge(...array_column($chosen, 'genotype'));
        $key = $this->phenotypeRow($rows, AgapornisLoci::resolveColor($genotype), $sex, $genotype);
        $row = &$rows[$key];
        $row['probability'] += $prob;
        if (!$withSplits) return;
        foreach ($probs as $part => $p) {
            if ($p <= 0) continue;
            foreach ($chosen as $class) {
                foreach (array_keys($class['splits'][$part]) as $al) if (!in_array($al, $row['splits'], true)) $row['splits'][] = $al;
                if (!$withRecords) continue;
                foreach ($class['values'][$part] as $locus => $values) $row['_values'][$locus] = ($row['_values'][$locus] ?? []) + $values;
                foreach ($class['haps'][$part] ?? [] as $group => $haps) $row['_haps'][$group] = ($row['_haps'][$group] ?? []) + $haps;
            }
        }
    }

    /**
     * 結果の1行（羽色 × 性別）の子が隠し持つ変異。all はその行の子すべてが持つもの、some は持つ子と持たない子がいるもの（offspring_records つきの計算の行を渡す）。
     * INO に隠されている変異（ふつうは見える遺伝子型）には、その行の子が持つ遺伝子型を付ける（ダークは1因子か2因子か）
     * @return array ['all' => [[座位, アレル, [遺伝子型, ...]], ...], 'some' => [...]]
     */
    public static function hiddenCarriers(array $row): array
    {
        $out = ['all' => [], 'some' => []];
        foreach ($row['splits'] ?? [] as $allele) {
            foreach (AgapornisLoci::LOCI as $locus => $cfg) {
                if (!isset($cfg['alleles'][$allele]) || $allele === AgapornisLoci::wildAllele($locus)) continue;
                $values = $row['hidden'][$locus] ?? null;   // addRecordTemplates が入れた、この行の子の遺伝子型
                $with = fn(array $list) => array_filter($list, fn($g) => in_array($allele, AgapornisLoci::splitGenotype($locus, $g) ?? [], true));
                $have = $with($values['seen'] ?? []);
                $data = AgapornisLoci::genotypeData()['loci'][$locus]['genotypes'];
                $out[$have && count($have) === count($values['seen']) && count($with($values['open'])) === count($values['open']) ? 'all' : 'some'][] =
                    [$locus, $allele, array_filter($have, fn($g) => $data[$g]['phenoForm'] !== null) ? array_values($have) : []];
            }
        }
        return $out;
    }

    /** 羽色 × 性別の行の鍵を返す。行が無ければ作る。色キーがあれば色キーで、無ければ名前でまとめる（同じ名前でも色キーが違うものを混ぜない） */
    private function phenotypeRow(array &$rows, array $colorInfo, string $sex, array $genotype): string
    {
        $ja = $colorInfo['ja'] ?? 'Unknown';
        $key = $this->rowKey($colorInfo, $sex);
        if (!isset($rows[$key])) {
            $rows[$key] = [
                'phenotype' => $ja,
                'phenotype_ja' => $ja,
                'phenotype_en' => $colorInfo['en'] ?? 'Unknown',
                'sex' => $sex,
                'probability' => 0,
                'splits' => [],
                'colorKey' => $colorInfo['key'] ?? 'unknown',
                'eyeColor' => $colorInfo['eye'] ?? 'black',
            ];
            // 見た目ではほとんど見分けられない組み合わせ（名前が同じなら、出ている変異も同じ）
            if ($mixed = AgapornisLoci::eumelaninCombination($genotype)) $rows[$key]['mixed'] = $mixed;
        }
        return $key;
    }

    /**
     * 独立に決まる単位（常染色体の連鎖群・Z の連鎖群・独立な座位）ごとの、子の遺伝子型の分布。親の読み方の組が複数あるときは、組ごとの確率を並べて持つ。
     * @return array 欄名 → [遺伝子型の表記 → [読み方の組の番号 → 確率]]
     */
    private function jointUnits(array $parts, string $sex): array
    {
        $units = [];
        foreach ($parts as $i => [, $z, $autosomal1, $independent]) {
            foreach (['autosomal_1' => $autosomal1, 'Z_linked' => $z[$sex]] + $independent as $field => $dist) {
                foreach ($dist as $key => $p) {
                    if (!isset($units[$field][$key])) $units[$field][$key] = array_fill(0, count($parts), 0.0);
                    $units[$field][$key][$i] = $p;
                }
            }
        }
        return $units;
    }

    /** 単位を1つずつ決めて遺伝子型を並べる。$probs は読み方の組ごとの確率（重みつき）で、その合計が $threshold 未満の枝は刈る（掛けると小さくなるだけ） */
    private function enumerateGenotypes(array $units, int $i, array $geno, array $probs, float $threshold, string $sex, array &$results): void
    {
        $prob = array_sum($probs);
        if ($prob < $threshold || $prob <= 0) return;
        if ($i === count($units)) {
            $results[] = ['geno' => $geno, 'sex' => $sex, 'prob' => $prob];
            return;
        }
        $field = array_keys($units)[$i];
        foreach ($units[$field] as $key => $p) {
            $this->enumerateGenotypes($units, $i + 1, $geno + [$field => $key], array_map(fn($a, $b) => $a * $b, $probs, $p), $threshold, $sex, $results);
        }
    }

    /**
     * v7.0: 遺伝型をresolveColor用の配列に変換
     */
    public function convertToGenotypeArrayV7(array $geno, string $sex): array
    {
        $result = [];

        // autosomal_1 をパース (dark|parblue/dark|parblue 形式)
        if (isset($geno['autosomal_1'])) {
            $parts = explode('/', $geno['autosomal_1']);
            $chr1 = GametesGenerator::keyToHaplotype($parts[0] ?? '');
            $chr2 = GametesGenerator::keyToHaplotype($parts[1] ?? $parts[0] ?? '');

            // dark
            $d1 = $chr1['dark'] ?? 'd';
            $d2 = $chr2['dark'] ?? 'd';
            $darkPair = [$d1, $d2];
            sort($darkPair);
            $result['dark'] = implode('', $darkPair);

            // parblue
            $p1 = $chr1['parblue'] ?? '+';
            $p2 = $chr2['parblue'] ?? '+';
            $parbluePair = [$p1, $p2];
            sort($parbluePair);
            $result['parblue'] = implode('', $parbluePair);
        }

        // Z_linked をパース
        if (isset($geno['Z_linked'])) {
            if (strpos($geno['Z_linked'], '/W') !== false) {
                // メス (Z/W)
                $zKey = str_replace('/W', '', $geno['Z_linked']);
                $z = GametesGenerator::keyToHaplotype($zKey);
                $result['cinnamon'] = ($z['cinnamon'] ?? '+') . 'W';
                $result['ino'] = ($z['ino'] ?? '+') . 'W';
                $result['opaline'] = ($z['opaline'] ?? '+') . 'W';
            } else {
                // オス (Z/Z)
                $parts = explode('/', $geno['Z_linked']);
                $z1 = GametesGenerator::keyToHaplotype($parts[0] ?? '');
                $z2 = GametesGenerator::keyToHaplotype($parts[1] ?? $parts[0] ?? '');

                $result['cinnamon'] = ($z1['cinnamon'] ?? '+') . ($z2['cinnamon'] ?? '+');
                $result['ino'] = ($z1['ino'] ?? '+') . ($z2['ino'] ?? '+');
                $result['opaline'] = ($z1['opaline'] ?? '+') . ($z2['opaline'] ?? '+');
            }
        }

        // 独立座位（欄名と座位の対応は LOCUS_FIELDS だけに書く）
        foreach (AgapornisLoci::INDEPENDENT_LOCI as $locus) {
            $field = self::LOCUS_FIELDS[$locus];
            if (isset($geno[$field])) $result[$locus] = str_replace('/', '', $geno[$field]);
        }

        return $result;
    }

    /**
     * v7.0: スプリット情報の抽出
     */
    private function extractSplitsV7(array $geno, string $sex, ?array $hidden = null): array
    {
        // スプリット = 見た目に出ていない変異アレル（その座位の見た目が野生型のまま、変異アレルを持つ）。
        // 連鎖する組（パーブルー・Z の座位）も座位ごとの遺伝子型にしてから見る。優性（Pi+・Vv）は見た目に出ているのでスプリットではない。
        // メスの伴性座位はヘミ接合なので、スプリットにならない。以前は parblue を見ず、優性の Pi・V をスプリットに数えていた
        $data = AgapornisLoci::genotypeData()['loci'];
        $splits = [];
        $genotype = $this->convertToGenotypeArrayV7($geno, $sex);
        // INO に隠される座位（ダーク・パイドなど）は、発現する遺伝子型でも見えない。以前は挙げず、INO の子が何を持つか分からなかった
        $hidden ??= AgapornisLoci::lociHiddenByIno($genotype);
        foreach ($genotype as $locus => $g) {
            $info = $data[$locus]['genotypes'][$g] ?? null;
            if ($info === null || ($info['phenoForm'] !== null && !in_array($locus, $hidden, true))) continue;
            foreach ($info['alleles'] as $al) {
                if ($al !== AgapornisLoci::wildAllele($locus)) $splits[] = $al;
            }
        }
        return array_values(array_unique($splits));
    }


    /** 連鎖する組のハプロタイプの欄名と、記録上の相の印・入力の相の指定の鍵 */
    public const LINKED_INPUT = [
        'Z_linked' => ['fields' => ['Z1', 'Z2'], 'flag' => 'phase_known', 'phase' => 'z_phase'],
        'autosomal_1' => ['fields' => ['chr1', 'chr2'], 'flag' => 'phase_known_autosomal_1', 'phase' => 'a1_phase'],
    ];

    /** 親の入力元: 羽色から・遺伝子型を直接・登録した個体から。知らない入力元は計算しない */
    public const PARENT_MODES = ['phenotype', 'genotype', 'fromdb'];
    /** 親の欄のうち、座位の欄（parentFromRaw が読む鍵）と連鎖の欄のほかに受け付けるもの */
    private const PARENT_FIELDS = ['mode', 'baseColor', 'eyeColor', 'darkness', 'db_id', 'db_genotype', 'db_baseColor', 'db_eyeColor', 'db_darkness',
        AgapornisLoci::RECORD_UNKNOWN_LOCI, AgapornisLoci::RECORD_PHASE_WEIGHTS];

    /**
     * 画面・URL から届いた入力を calculateOffspring へ渡す形にする。入力元（f_mode・m_mode）が届いていなければ、空と明示する（mode_missing のエラーになる）。
     * PHP の中から呼ぶときの「入力元を省けば遺伝子型の直接入力、座位を省けば野生型」という取り決めを、外から届いた入力には使わない
     */
    public static function fromRequest(array $request): array
    {
        unset($request['no_filter']);   // 一覧を省かない指定は、PHP の中だけで使う（外から渡すと、全座位ヘテロの組でメモリが足りなくなる）
        return $request + ['f_mode' => '', 'm_mode' => ''];
    }

    /** 親の欄（f_… / m_…）に知らない名前があれば $errors に積む。つづりを誤った欄を黙って無視すると、その座位が野生型として計算される */
    private function checkParentFields(array $input, string $side, array &$errors): void
    {
        $known = array_merge(self::PARENT_FIELDS, array_keys(self::LOCUS_FIELDS), array_values(self::LOCUS_FIELDS),
            array_map('strval', array_keys(AgapornisLoci::genotypeData()['uiKeys'])));
        foreach (self::LINKED_INPUT as $group => $cfg) array_push($known, $group, $cfg['flag'], $cfg['phase']);
        foreach (array_keys($input) as $k) {
            $k = (string)$k;
            if (strncmp($k, $side . '_', 2) === 0 && !in_array(substr($k, 2), $known, true)) $errors[] = ['code' => 'unknown_field', 'parent' => $side, 'value' => $k];
        }
    }

    /**
     * 親1羽の入力を検証し、計算に使う形にする。
     *
     * 方針（Unknown ≠ Wild Type）:
     * - 未知の羽色、無効な遺伝子型、性別と両立しない伴性遺伝子型は、別の値に置き換えず $errors に積む（呼び出し側は計算しない）。
     *   知らない入力元（mode）・空の入力元・知らない欄名も同じ。入力元を省けるのは遺伝子型の直接入力だけで、羽色や登録個体の欄があるのに
     *   省かれていればエラー（以前はどれも遺伝子型の直接入力と読み、羽色の指定を捨てて野生型で計算していた）。
     *     メス（ZW）の伴性座位のヘテロ（+ino など）は存在しない。オス（ZZ）のヘミ接合（inoW など）も存在しない。
     * - メスの伴性座位のホモ表記（++・inoino）は、色の定義と同じ「見た目の表記」なので、ヘミ接合（+W・inoW）と読み、$notices に残す。
     * - 遺伝子型モードで座位を省いたときは野生型（入力の取り決め）。値を書いたのに無効なら、エラー。
     * - 結果が依存する仮定（羽色からの入力は隠れたスプリットなし、INO のダーク不明、相の不明）は $assumptions に積む。
     *
     * @return array|null ['loci' => [入力欄名 => 正規の遺伝子型], 'Z_linked' => [[h1, h2|null, 重み], ...], 'autosomal_1' => [...]]
     */
    private function resolveParent(array $input, string $side, string $sex, array &$errors, array &$notices, array &$assumptions): ?array
    {
        $data = AgapornisLoci::genotypeData();
        $err = function (string $code, array $extra = []) use (&$errors, $side) { $errors[] = ['code' => $code, 'parent' => $side] + $extra; };
        $this->checkParentFields($input, $side, $errors);
        $other = array_filter(['baseColor', 'darkness', 'db_id', 'db_genotype', 'db_baseColor', 'db_darkness'], fn($k) => ($input[$side . '_' . $k] ?? '') !== '');
        $mode = $input[$side . '_mode'] ?? ($other ? '' : 'genotype');
        if ($mode === '') { $err('mode_missing'); return null; }
        if (!in_array($mode, self::PARENT_MODES, true)) { $err('unknown_mode', ['value' => is_string($mode) ? $mode : json_encode($mode)]); return null; }

        // 1. 入力元ごとに、鍵（接頭辞なし）→ 値 の表にする。羽色が2通りに読めるときは、読み方ごとの表を重みつきで持つ
        $raw = [];
        $alternatives = null;
        if ($mode === 'phenotype') {
            $raw = $this->phenotypeToGenotype(
                (string)($input[$side . '_baseColor'] ?? ''), (string)($input[$side . '_darkness'] ?? ''), $side, $sex, $errors, $assumptions, $alternatives);
            if ($raw === null) return null;
            foreach (AgapornisLoci::phenotypeConflicts(['baseColor' => $input[$side . '_baseColor'] ?? '', 'eyeColor' => $input[$side . '_eyeColor'] ?? '', 'darkness' => $input[$side . '_darkness'] ?? '']) as $c) {
                $notices[] = $c + ['parent' => $side];
            }
        } elseif ($mode === 'fromdb') {
            $record = json_decode((string)($input[$side . '_db_genotype'] ?? ''), true);
            if (is_array($record) && $record) {
                // 正本に無い欄（座位名の書き誤りなど）を黙って捨てると、その座位を野生型として計算してしまう
                if ($strange = array_diff(array_map('strval', array_keys($record)), self::recordFields())) {
                    foreach ($strange as $k) $errors[] = ['code' => 'unknown_field', 'parent' => $side, 'value' => $k];
                    return null;
                }
                $raw = $record;
                $unknown = $record[AgapornisLoci::RECORD_UNKNOWN_LOCI] ?? null;
                if (!is_array($unknown)) {
                    // 「不明」の一覧を持たない記録（手で書いたファイル）。野生型の値が、確かめたものか分からない
                    $assumptions[] = ['code' => 'record_as_entered', 'parent' => $side];
                } else {
                    // 「不明」の一覧を持つ記録で、値がどこにも書かれていない座位は、一覧に無くても不明として扱う（野生型で埋めない）。
                    // 以前は野生型で埋めていたため、羽色が2通りに読める記録（ダーク1因子かバイオレット1因子か）で violet の欄が無いと、
                    // バイオレットの読み方が「グリーン」になり、バイオレットの子が結果から消えていた
                    $unknown = array_values(array_filter(array_keys(self::LOCUS_FIELDS),
                        fn($l) => in_array($l, $unknown, true) || !$this->recordHasLocus($raw, $l)));
                    if ($unknown) {
                        $alternatives = $this->fillUnknownFromColour($raw, $unknown, $input, $side, $sex, $errors, $assumptions);
                        if ($alternatives === null) return null;
                    }
                }
            } elseif ((string)($input[$side . '_db_baseColor'] ?? '') !== '') {
                $raw = $this->phenotypeToGenotype(
                    (string)$input[$side . '_db_baseColor'], (string)($input[$side . '_db_darkness'] ?? ''), $side, $sex, $errors, $assumptions, $alternatives);
                if ($raw === null) return null;
            } else {
                $err('record_missing');
                return null;
            }
        } else {
            foreach ($input as $k => $v) {
                if (strncmp((string)$k, $side . '_', 2) === 0) $raw[substr((string)$k, 2)] = $v;
            }
        }
        $alternatives = $alternatives ?? [[1.0, $raw]];
        if (count($alternatives) === 1) return $this->parentFromRaw($alternatives[0][1], $input, $side, $sex, $errors, $notices, $assumptions);
        // 読み方ごとに親を組み立てる。前提（相が不明など）は、読み方ごとに出たものを重ねずに合わせる
        $out = null; $all = [];
        foreach ($alternatives as [$w, $r]) {
            $e = []; $n = []; $asm = [];
            $p = $this->parentFromRaw($r, $input, $side, $sex, $e, $n, $asm);
            foreach ([[&$errors, $e], [&$notices, $n], [&$assumptions, $asm]] as [&$list, $items]) {
                foreach ($items as $a) if (!in_array($a, $list, true)) $list[] = $a;
            }
            unset($list);
            if ($p === null) return null;
            $out = $out ?? $p;
            $all[] = [$w, $p];
        }
        $out['alternatives'] = $all;
        return $out;
    }

    /**
     * 入力元ごとの表（鍵 → 値）から、計算に使う親を組み立てる（resolveParent の 2・3）。
     * @return array|null ['loci' => 欄名 → 遺伝子型, 連鎖する組 → [[染色体1, 染色体2, 重み], ...]]
     */
    private function parentFromRaw(array $raw, array $input, string $side, string $sex, array &$errors, array &$notices, array &$assumptions): ?array
    {
        $data = AgapornisLoci::genotypeData();
        $err = function (string $code, array $extra = []) use (&$errors, $side) { $errors[] = ['code' => $code, 'parent' => $side] + $extra; };
        foreach (self::LINKED_INPUT as $cfg) {
            $k = $side . '_' . $cfg['phase'];
            if (isset($input[$k]) && !isset($raw[$cfg['phase']])) $raw[$cfg['phase']] = $input[$k];
        }

        // 2. 座位ごとに値を取り出して検証する（読み方は writtenValue）。文字列でない値（配列・数値など）は、書いたのに無効な値としてエラー
        $genotypes = [];
        $given = [];   // 記録に値が書いてあった座位（連鎖する組のハプロタイプとの照合に使う）
        foreach (self::LOCUS_FIELDS as $locus => $field) {
            $value = self::writtenValue($raw, $locus);
            if ($value !== null && !is_string($value)) { $err('invalid_genotype', ['locus' => $locus, 'value' => json_encode($value)]); continue; }
            $sexLinked = (bool)$data['loci'][$locus]['sexLinked'];
            if ($value === null) {
                $genotypes[$locus] = AgapornisLoci::wildGenotype($locus, $sex);
                continue;
            }
            $info = $data['loci'][$locus]['genotypes'][$value] ?? null;
            if ($info === null) { $err('invalid_genotype', ['locus' => $locus, 'value' => $value]); continue; }
            $canonical = $info['canonical'];
            if ($sexLinked && $sex === 'male' && count($info['alleles']) === 1) {
                $err('male_hemizygous', ['locus' => $locus, 'value' => $value]);
                continue;
            }
            if ($sexLinked && $sex === 'female' && count($info['alleles']) === 2) {
                if ($info['alleles'][0] !== $info['alleles'][1]) {
                    $err('female_heterozygous', ['locus' => $locus, 'value' => $value]);
                    continue;
                }
                $canonical = $data['loci'][$locus]['byAlleles'][$info['alleles'][0] . '|W'];
                $notices[] = ['code' => 'female_notation', 'parent' => $side, 'locus' => $locus, 'value' => $value, 'to' => $canonical];
            }
            $genotypes[$locus] = $canonical;
            $given[$locus] = true;
        }

        // 3. 連鎖する組: 記録のハプロタイプがあればそれを使い、無ければ座位ごとの遺伝子型から相の並べ方を作る
        $out = ['loci' => []];
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) {
            $loci = $cfg['loci'];
            [$f1, $f2] = self::LINKED_INPUT[$group]['fields'];
            $hemi = $group === 'Z_linked' && $sex === 'female';
            $store = (isset($raw[$group]) && is_array($raw[$group])) ? $raw[$group] : null;
            $phaseKnown = false;
            if ($store !== null) {
                $h1 = []; $h2 = [];
                $bad = !isset($store[$f1]) || !is_array($store[$f1])
                    || ($hemi ? !empty($store[$f2]) : (!isset($store[$f2]) || !is_array($store[$f2])));
                foreach ($loci as $l) {
                    $names = array_map('strval', array_keys(AgapornisLoci::LOCI[$l]['alleles']));
                    // ハプロタイプに無い座位は、座位ごとに書いた遺伝子型がホモ（メスの Z は1つ）のときだけそのアレルで補う。
                    // 書いていない・ヘテロ（どちらの染色体か分からない）なら、野生型で埋めずにエラー
                    $al = isset($given[$l]) ? $data['loci'][$l]['genotypes'][$genotypes[$l]]['alleles'] : null;
                    $fill = ($al !== null && count(array_unique($al)) === 1) ? $al[0] : null;
                    $v1 = $bad ? null : ($store[$f1][$l] ?? $fill);
                    $v2 = $hemi ? null : ($bad ? null : ($store[$f2][$l] ?? $fill));
                    if (!is_string($v1) || (!$hemi && !is_string($v2))) { $bad = true; continue; }
                    $h1[$l] = $v1; $h2[$l] = $v2;
                    if (!in_array($h1[$l], $names, true) || (!$hemi && !in_array($h2[$l], $names, true))) { $bad = true; continue; }
                    // 座位ごとに書いた遺伝子型とハプロタイプの組が食い違えば、どちらが正しいか分からないのでエラー
                    if ($al !== null) {
                        $pair = $hemi ? [$h1[$l]] : [$h1[$l], $h2[$l]];
                        $mine = $al; sort($pair); sort($mine);
                        if ($pair !== $mine) $bad = true;
                    }
                }
                if ($bad) { $err('invalid_haplotype', ['value' => $group]); continue; }
                $pairs = array_map(fn($l) => $hemi ? [$h1[$l]] : [$h1[$l], $h2[$l]], $loci);
                $phaseKnown = ($raw[self::LINKED_INPUT[$group]['flag']] ?? true) !== false;
            } else {
                $bad = false;
                foreach ($loci as $l) if (!isset($genotypes[$l])) $bad = true;
                if ($bad) continue;   // 座位のエラーは積んである
                $pairs = [];
                foreach ($loci as $l) {
                    $al = $data['loci'][$l]['genotypes'][$genotypes[$l]]['alleles'];
                    $wild = AgapornisLoci::wildAllele($l);
                    // 変異アレルを先に置く（並べ方 0 番が「変異アレルが同じ染色体」= cis）
                    if (count($al) === 2 && $al[0] === $wild && $al[1] !== $wild) $al = [$al[1], $al[0]];
                    $pairs[] = $al;
                }
            }
            $arrangements = self::phaseArrangements($loci, $pairs);
            if (count($arrangements) === 1 || $phaseKnown) {
                $options = [[$arrangements[0][0], $arrangements[0][1], 1.0]];
            } else {
                // 相の指定（cis / trans）は、ヘテロがちょうど2座位で、どちらも野生型アレルを持つときだけ意味が決まる
                $phase = strtolower((string)($raw[self::LINKED_INPUT[$group]['phase']] ?? ''));
                $hetLoci = [];
                foreach ($loci as $i => $l) {
                    if (count($pairs[$i]) === 2 && $pairs[$i][0] !== $pairs[$i][1]) $hetLoci[] = $l;
                }
                $simple = count($hetLoci) === 2
                    && count(array_filter($hetLoci, fn($l) => in_array(AgapornisLoci::wildAllele($l), $pairs[array_search($l, $loci, true)], true))) === 2;
                $pick = null;
                if ($simple && ($phase === 'cis' || $phase === 'trans')) {
                    foreach ($arrangements as $a) {
                        // cis: 2つの変異アレルが同じ染色体に乗っている並べ方
                        $onFirst = count(array_filter($hetLoci, fn($l) => $a[0][$l] !== AgapornisLoci::wildAllele($l)));
                        if (($onFirst !== 1) === ($phase === 'cis')) $pick = $a;
                    }
                }
                // 選んだ相で並べ方が決まらない組: 黙って平均せず、使っていないことを知らせる
                if ($pick === null && ($phase === 'cis' || $phase === 'trans')) $notices[] = ['code' => 'phase_not_used', 'parent' => $side, 'group' => $group, 'loci' => $hetLoci, 'value' => $phase];
                $weights = self::recordedPhaseWeights($raw[AgapornisLoci::RECORD_PHASE_WEIGHTS][$group] ?? null, $arrangements);
                if ($pick !== null) {
                    $options = [[$pick[0], $pick[1], 1.0]];
                } elseif ($weights !== null) {
                    // 記録にある、親・子の記録から推定した並べ方の確率で平均する
                    $options = array_map(fn($a, $w) => [$a[0], $a[1], $w], $arrangements, $weights);
                    $assumptions[] = ['code' => 'phase_estimated', 'parent' => $side, 'group' => $group, 'loci' => $hetLoci,
                        'arrangements' => count($arrangements), 'value' => self::displayPercent(100 * max($weights))];
                } else {
                    $options = array_map(fn($a) => [$a[0], $a[1], 1.0 / count($arrangements)], $arrangements);
                    $assumptions[] = ['code' => 'phase_unknown', 'parent' => $side, 'group' => $group,
                        'loci' => $hetLoci, 'arrangements' => count($arrangements)];
                }
            }
            $out[$group] = $options;
        }
        foreach (self::LOCUS_FIELDS as $locus => $field) {
            if (isset($genotypes[$locus])) $out['loci'][$field] = $genotypes[$locus];
        }
        return $out;
    }

    /**
     * 記録で「不明」の座位に、記録の羽色が示す遺伝子型（隠れたスプリットなし）を入れる。交配計算は遺伝子型を1つに決めて計算するため。
     * 連鎖する組のハプロタイプがあれば、その座位のアレルも同じ値にする（羽色の遺伝子型がヘテロなら、どちらの染色体に乗るかは決まらないので、
     * 組の他の座位とその相は残したまま、2通りの向きを半分ずつの重みにする: placeHetInStore）。
     * 羽色が2通りに読めるとき（ダーク1因子のグリーンとバイオレット1因子のグリーン）は、記録で分かっている座位と合う読み方だけを残す。
     * 2通りとも残れば、読み方ごとの表を同じ重みで返し、前提 dark_or_violet を載せる。
     * 結果の「前提」に、どの座位をそう扱ったかを載せる。羽色が無い・未知ならエラー（null）。
     * @return array|null [[重み, 表], ...]
     */
    private function fillUnknownFromColour(array $raw, array $unknown, array $input, string $side, string $sex, array &$errors, array &$assumptions): ?array
    {
        $data = AgapornisLoci::genotypeData();
        $colourAssumptions = [];
        $readings = null;
        // 羽色の一覧に無い組み合わせの個体（選べる羽色が無い）: 登録のときに「不明の座位の変異は見た目に出ていない」と確かめてあるので、野生型で埋める
        $shown = [];
        foreach (array_keys(self::LOCUS_FIELDS) as $l) $shown[$l] = (in_array($l, $unknown, true) ? null : self::recordLocusGenotype($raw, $l, $sex)) ?? AgapornisLoci::wildGenotype($l, $sex);
        $unlisted = ($input[$side . '_db_baseColor'] ?? '') === '' && AgapornisLoci::findColorKey($shown) === null;
        if ($unlisted) $readings = [[1.0, $colour = $shown]];
        else $colour = $this->phenotypeToGenotype(
            (string)($input[$side . '_db_baseColor'] ?? ''),
            AgapornisLoci::darkUndeclared([AgapornisLoci::RECORD_UNKNOWN_LOCI => $unknown]) ? '' : (string)($input[$side . '_db_darkness'] ?? ''), $side, $sex, $errors, $colourAssumptions, $readings);
        if ($colour === null) return null;
        // 記録で分かっている座位と食い違う読み方を除く（どれも合わなければ色名どおりの読み方で埋める）
        $differ = array_keys(array_filter($colour, fn($v, $l) => count(array_unique(array_map(fn($x) => $x[1][$l], $readings))) > 1, ARRAY_FILTER_USE_BOTH));
        $kept = array_values(array_filter($readings, function ($reading) use ($raw, $unknown, $data, $differ) {
            foreach (array_diff($differ, $unknown) as $locus) {
                $v = $reading[1][$locus];
                $recorded = self::recordLocusGenotype($raw, $locus);
                if ($recorded !== null && $recorded !== ($data['loci'][$locus]['genotypes'][$v]['canonical'] ?? $v)) return false;
            }
            return true;
        }));
        if (!$kept) $kept = [$readings[0]];
        $out = [];
        foreach ($kept as [$w, $reading]) {
            $r = $raw;
            foreach ($unknown as $locus) {
                $r[$locus] = $reading[$locus];
                foreach (self::recordKeys($locus) as $k) if ($k !== $locus) unset($r[$k]);
                $group = null;
                foreach (AgapornisLoci::LINKAGE_GROUPS as $g => $cfg) if (in_array($locus, $cfg['loci'], true)) $group = $g;
                if ($group === null || !isset($r[$group]) || !is_array($r[$group])) continue;
                [$f1, $f2] = self::LINKED_INPUT[$group]['fields'];
                $al = $data['loci'][$locus]['genotypes'][$reading[$locus]]['alleles'];
                if (count($al) === 2 && $al[0] !== $al[1]) { $r = $this->placeHetInStore($r, $group, $locus, $al); continue; }
                $r = $this->collapsePhaseWeights($r, $group, $locus, $al[0]);
                if (isset($r[$group][$f1]) && is_array($r[$group][$f1])) $r[$group][$f1][$locus] = $al[0];
                if (isset($r[$group][$f2]) && is_array($r[$group][$f2])) $r[$group][$f2][$locus] = $al[0];
            }
            $out[] = [$w / array_sum(array_column($kept, 0)), $r];
        }
        foreach ($colourAssumptions as $a) {
            if ($a['code'] === 'ino_dark_unknown' && in_array('dark', $unknown, true)) $assumptions[] = $a;
            if (in_array($a['code'], ['ino_hidden', 'dominant_single_factor'], true) && ($l = array_values(array_intersect($a['loci'], $unknown)))) $assumptions[] = ['loci' => $l] + $a;
            if ($a['code'] === 'ino_violet_unknown' && in_array('violet', $unknown, true)) $assumptions[] = $a;
            if ($a['code'] === 'dark_or_violet' && count($out) > 1) $assumptions[] = $a;
        }
        $assumptions[] = ['code' => 'record_unknown_loci', 'parent' => $side, 'loci' => $unknown];
        return $out;
    }

    /**
     * 記録のハプロタイプに、ヘテロで埋める座位のアレルを置く（fillUnknownFromColour）。どちらの染色体に乗るかは分からないので、
     * 記録が持っていた並べ方（相が既知ならその1つ、不明なら記録の推定の確率か同じ重み）のそれぞれを、その座位の2通りの向きに
     * 半分ずつ分け、相は不明・推定の確率つきとして記録に書き戻す。組の他の座位のアレルと、それらの間の相はそのまま残す。
     * ハプロタイプの形が壊れていれば何もしない（parentFromRaw がエラーにする）。
     */
    private function placeHetInStore(array $r, string $group, string $locus, array $al): array
    {
        $cfg = self::LINKED_INPUT[$group];
        [$f1, $f2] = $cfg['fields'];
        $loci = AgapornisLoci::LINKAGE_GROUPS[$group]['loci'];
        $store = $r[$group];
        if (!isset($store[$f1], $store[$f2]) || !is_array($store[$f1]) || !is_array($store[$f2])) return $r;
        foreach ($loci as $l) if ($l !== $locus && (!isset($store[$f1][$l], $store[$f2][$l]))) return $r;
        $hap = fn(array $h) => array_combine($loci, array_map(fn($l) => (string)($h[$l] ?? ''), $loci));
        $h1 = $hap($store[$f1]); $h2 = $hap($store[$f2]);
        $old = $this->phaseArrangements($loci, array_map(fn($l) => [$h1[$l], $h2[$l]], $loci));
        if (($r[$cfg['flag']] ?? true) !== false) {
            $oldOptions = [[$h1, $h2, 1.0]];
        } else {
            $w = $this->recordedPhaseWeights($r[AgapornisLoci::RECORD_PHASE_WEIGHTS][$group] ?? null, $old);
            $oldOptions = array_map(fn($a, $i) => [$a[0], $a[1], $w ? $w[$i] : 1.0 / count($old)], $old, array_keys($old));
        }
        $key = function ($a, $b) { $k = [json_encode($this->sortedHap($a)), json_encode($this->sortedHap($b))]; sort($k); return implode('/', $k); };
        $byKey = [];
        foreach ($oldOptions as [$a, $b, $w]) {
            foreach ([[0, 1], [1, 0]] as [$i, $j]) {
                $a[$locus] = $al[$i]; $b[$locus] = $al[$j];
                $byKey[$key($a, $b)] = ($byKey[$key($a, $b)] ?? 0) + $w / 2;
            }
        }
        $h1[$locus] = $al[0]; $h2[$locus] = $al[1];
        $rows = [];
        foreach ($this->phaseArrangements($loci, array_map(fn($l) => [$h1[$l], $h2[$l]], $loci)) as [$a, $b]) {
            $rows[] = [$a, $b, $byKey[$key($a, $b)] ?? 0.0];
        }
        $r[$group] = [$f1 => $h1, $f2 => $h2];
        $r[$cfg['flag']] = false;
        unset($r[$cfg['phase']]);
        if (!is_array($r[AgapornisLoci::RECORD_PHASE_WEIGHTS] ?? null)) $r[AgapornisLoci::RECORD_PHASE_WEIGHTS] = [];
        $r[AgapornisLoci::RECORD_PHASE_WEIGHTS][$group] = $rows;
        return $r;
    }

    /**
     * 記録のハプロタイプの1座位をホモ（両方の染色体に同じアレル）で埋めるとき（fillUnknownFromColour）、記録にある並べ方の確率を、
     * 残りの座位の並べ方の確率へまとめ直す（その座位の向きだけが違う並べ方の確率を足す）。以前は並べ方の数が合わなくなって確率を捨て、
     * 残りの座位の相を「不明・同じ重み」に戻していた（例: シナモンとオパーリンが同じ Z にある確率 90% の記録が 50% になった）。
     * 記録の確率が、埋める前の並べ方と1対1に対応しなければ何もしない（parentFromRaw が確率を使わない）。
     */
    private function collapsePhaseWeights(array $r, string $group, string $locus, string $allele): array
    {
        $cfg = self::LINKED_INPUT[$group];
        [$f1, $f2] = $cfg['fields'];
        $loci = AgapornisLoci::LINKAGE_GROUPS[$group]['loci'];
        $stored = $r[AgapornisLoci::RECORD_PHASE_WEIGHTS][$group] ?? null;
        $store = $r[$group] ?? null;
        if (!is_array($stored) || !is_array($store) || !isset($store[$f1], $store[$f2]) || !is_array($store[$f1]) || !is_array($store[$f2])) return $r;
        foreach ($loci as $l) if (!isset($store[$f1][$l], $store[$f2][$l])) return $r;
        $hap = fn(array $h) => array_combine($loci, array_map(fn($l) => (string)($h[$l] ?? ''), $loci));
        $h1 = $hap($store[$f1]); $h2 = $hap($store[$f2]);
        $old = $this->phaseArrangements($loci, array_map(fn($l) => [$h1[$l], $h2[$l]], $loci));
        $w = $this->recordedPhaseWeights($stored, $old);
        if ($w === null) return $r;
        $key = function ($a, $b) { $k = [json_encode($this->sortedHap($a)), json_encode($this->sortedHap($b))]; sort($k); return implode('/', $k); };
        $byKey = [];
        foreach ($old as $i => [$a, $b]) {
            $a[$locus] = $allele; $b[$locus] = $allele;
            $byKey[$key($a, $b)] = ($byKey[$key($a, $b)] ?? 0) + $w[$i];
        }
        $h1[$locus] = $allele; $h2[$locus] = $allele;
        $rows = [];
        foreach ($this->phaseArrangements($loci, array_map(fn($l) => [$h1[$l], $h2[$l]], $loci)) as [$a, $b]) {
            $rows[] = [$a, $b, $byKey[$key($a, $b)] ?? 0.0];
        }
        $r[AgapornisLoci::RECORD_PHASE_WEIGHTS][$group] = $rows;
        return $r;
    }

    /** 記録に、その座位の値が何か書かれているか（ハプロタイプか欄）。無効な値も「書かれている」 */
    private function recordHasLocus(array $raw, string $locus): bool
    {
        if (self::writtenValue($raw, $locus) !== null) return true;
        foreach (AgapornisLoci::LINKAGE_GROUPS as $g => $cfg) {
            if (!in_array($locus, $cfg['loci'], true) || !is_array($raw[$g] ?? null)) continue;
            foreach (self::LINKED_INPUT[$g]['fields'] as $f) if (isset($raw[$g][$f][$locus])) return true;
        }
        return false;
    }

    /** 座位の値が書かれていることのある欄: 登録画面の欄のキー・座位名・配合計算の欄名 */
    public static function recordKeys(string $locus): array
    {
        return array_values(array_unique([...array_map('strval', array_keys(AgapornisLoci::genotypeData()['uiKeys'], $locus, true)), $locus, self::LOCUS_FIELDS[$locus]]));
    }

    /** 記録の遺伝子型の表にありうる欄の名前: 座位の欄、連鎖する組、相の印、相の確率、「不明」の一覧 @return string[] */
    public static function recordFields(): array
    {
        return array_merge([AgapornisLoci::RECORD_UNKNOWN_LOCI, AgapornisLoci::RECORD_PHASE_WEIGHTS], array_keys(self::LINKED_INPUT), array_column(self::LINKED_INPUT, 'flag'), array_column(self::LINKED_INPUT, 'phase'),
            ...array_map([self::class, 'recordKeys'], array_keys(AgapornisLoci::LOCI)));
    }

    /**
     * 欄に書かれたその座位の値（表記は直さない。無効な値もそのまま返す）。無ければ null。欄を読む順番は、ここだけに書く:
     * 欄のうち野生型でない最初の値、無ければ野生型の値。どの欄にも無ければ null
     */
    public static function writtenValue(array $raw, string $locus)
    {
        $genotypes = AgapornisLoci::genotypeData()['loci'][$locus]['genotypes'];
        $wild = $unreadable = null;
        foreach (self::recordKeys($locus) as $k) {
            $v = $raw[$k] ?? null;
            if ($v === null || $v === '') continue;
            if (!is_string($v)) $unreadable = $unreadable ?? $v;
            elseif (!empty($genotypes[$v]['wild'])) $wild = $wild ?? $v;
            else return $v;
        }
        return $wild ?? $unreadable;
    }

    /**
     * 記録（個体の genotype の表）に書かれた、その座位の遺伝子型（正規の表記）。記録の読み方はここ1か所:
     * 交配計算・家族推定・矛盾の検査・健康評価・登録画面の表示・血統書が同じ読み方をする。
     * 連鎖する組のハプロタイプ（Z_linked / autosomal_1）を先に読み、無ければ欄（writtenValue）を読む。
     * メスの Z は1本目だけをヘミ接合として読む（性別を渡さなければ、2本目が無いことで見分ける）。
     * ハプロタイプに片方のアレルしか無い座位は、野生型で埋めずに、欄を読む。無ければ・読めなければ null
     */
    public static function recordLocusGenotype(array $raw, string $locus, string $sex = ''): ?string
    {
        $data = AgapornisLoci::genotypeData()['loci'][$locus];
        foreach (AgapornisLoci::LINKAGE_GROUPS as $g => $cfg) {
            if (!in_array($locus, $cfg['loci'], true) || !is_array($raw[$g] ?? null)) continue;
            [$h1, $h2] = array_map(fn($f) => is_array($raw[$g][$f] ?? null) ? $raw[$g][$f] : [], self::LINKED_INPUT[$g]['fields']);
            $hemizygous = !empty($data['sexLinked']) && ($sex === 'female' || ($sex === '' && !$h2));
            $a = array_values(array_filter([$h1[$locus] ?? null, $hemizygous ? 'W' : ($h2[$locus] ?? null)], 'is_string'));
            if (count($a) !== 2) continue;
            $found = $data['byAlleles'][$a[0] . '|' . $a[1]] ?? $data['byAlleles'][$a[1] . '|' . $a[0]] ?? null;
            if ($found !== null) return $found;
        }
        $value = self::writtenValue($raw, $locus);
        return is_string($value) ? ($data['genotypes'][$value]['canonical'] ?? null) : null;
    }

    /**
     * 説明文（辞書）の数字。文には {REC_CIN_INO} のような印を書き、数字はここから差し込む（文に書き写した数字は、正本を直しても変わらない）。
     * 小数と桁の区切りは、その言語の書き方にする
     */
    public static function textFacts(string $lang): array
    {
        $comma = in_array($lang, ['de', 'fr', 'it', 'es', 'id', 'pt', 'nl'], true);
        $thousands = $lang === 'fr' ? "\u{a0}" : ($comma ? '.' : ',');
        $n = fn(float $v, int $places): string => number_format($v, $places, $comma ? ',' : '.', $thousands);
        $percent = fn(float $p): string => (fn(string $s): string => strpos($s, $comma ? ',' : '.') === false ? $s : rtrim(rtrim($s, '0'), ',.'))($n(100 * $p, 2));
        $r = AgapornisLoci::RECOMBINATION_RATES;
        [$ci, $io, $co] = [$r['cinnamon-ino'], $r['ino-opaline'], $r['cinnamon-opaline']];
        $double = round(($ci + $io - $co) / 2, 6);
        $health = AgapornisLoci::HEALTH_RULES;
        $facts = [
            'LOCI' => (string)count(AgapornisLoci::LOCI), 'COLOURS' => (string)count(AgapornisLoci::COLOR_DEFINITIONS),
            'REC_CIN_INO' => $percent($ci), 'REC_INO_OP' => $percent($io), 'REC_CIN_OP' => $percent($co), 'REC_DARK_PB' => $percent($r['dark-parblue']), 'REC_DOUBLE' => $percent($double),
            'RF_CIN_INO' => $n($ci, 2), 'RF_INO_OP' => $n($io, 2), 'RF_CIN_OP' => $n($co, 2), 'RF_DOUBLE' => $double == 0 ? '0' : $n($double, 3),
            'F_LIMIT' => $percent($health['inbreeding']['high']),
            'GEN_INO' => (string)$health['lineages']['ino']['limit'], 'GEN_PALLID' => (string)$health['lineages']['pallid']['limit'], 'GEN_GENERAL' => (string)$health['general']['limit'],
            'SHOWN_MIN' => $percent(self::LIST_THRESHOLD), 'COLOURS_MAX' => $n(self::COLOUR_LIMIT_ALL, 0),
        ];
        return array_combine(array_map(fn($k) => '{' . $k . '}', array_keys($facts)), $facts);
    }

    // ========================================
    // 連鎖の相の推定（親・子の記録から）
    // ========================================

    /** 並べ方の表示で、選ぶときの名前でもある（各染色体が持つ変異アレル。無ければ +）。多い染色体を先に書く: cis は「a·b / +」、trans は「a / b」 */
    public static function phaseLabel(array $haps): string
    {
        $loci = array_merge(...array_column(AgapornisLoci::LINKAGE_GROUPS, 'loci'));   // 記録に書かれた順ではなく、正本の座位の順
        $mutants = array_map(fn($h) => array_values(array_filter(array_map(fn($l) => is_string($h[$l] ?? null) && $h[$l] !== AgapornisLoci::wildAllele($l) ? $h[$l] : null, $loci))), $haps);
        usort($mutants, fn($a, $b) => count($b) - count($a) ?: strcmp(implode($a), implode($b)));
        return implode(' / ', array_map(fn($m) => $m ? implode('·', $m) : '+', $mutants));
    }

    /** 保存済みの記録のハプロタイプが示す並べ方。無い・相が未確定なら null */
    public static function storedPhase(string $group, array $stored): ?string
    {
        ['fields' => [$f1, $f2], 'flag' => $flag] = self::LINKED_INPUT[$group];
        $haps = [$stored[$group][$f1] ?? $stored[$group][0] ?? null, $stored[$group][$f2] ?? $stored[$group][1] ?? null];   // 記録の形か、配合結果の下書きの [染色体1, 染色体2]
        if (!is_array($haps[0]) || !is_array($haps[1]) || ($stored[$flag] ?? null) === false) return null;
        return self::phaseLabel($haps);
    }

    /** 遺伝子型の記録に、組の並べ方の確率を入れる（交配計算・繁殖計画・phasePosterior が読む形）。相が確定と記録されている組は、そのまま */
    public static function putPhaseWeights(array $genotype, string $group, array $rows): array
    {
        if (self::storedPhase($group, $genotype) !== null) return $genotype;
        ['fields' => [$f1, $f2], 'flag' => $flag] = self::LINKED_INPUT[$group];
        $genotype[$group] = [$f1 => $rows[0][0], $f2 => $rows[0][1]];
        $genotype[$flag] = false;
        $genotype[AgapornisLoci::RECORD_PHASE_WEIGHTS] = [$group => $rows] + (is_array($genotype[AgapornisLoci::RECORD_PHASE_WEIGHTS] ?? null) ? $genotype[AgapornisLoci::RECORD_PHASE_WEIGHTS] : []);
        return $genotype;
    }

    /** 記録の値で2座位以上がヘテロなのに、並べ方が確定と記録されていない連鎖群（「不明」の座位は数えない） @return string[] */
    public static function openPhases(array $genotype, string $sex): array
    {
        $unknown = is_array($genotype[AgapornisLoci::RECORD_UNKNOWN_LOCI] ?? null) ? $genotype[AgapornisLoci::RECORD_UNKNOWN_LOCI] : [];
        $het = function (string $l) use ($genotype, $sex, $unknown): bool {
            $v = in_array($l, $unknown, true) ? null : self::recordLocusGenotype($genotype, $l, $sex);
            return count(array_unique($v === null ? [] : AgapornisLoci::splitGenotype($l, $v) ?? [])) > 1;
        };
        return array_values(array_filter(array_keys(AgapornisLoci::LINKAGE_GROUPS), fn($group) => self::storedPhase($group, $genotype) === null
            && !($group === 'Z_linked' && $sex === 'female') && count(array_filter(AgapornisLoci::LINKAGE_GROUPS[$group]['loci'], $het)) > 1));
    }

    /**
     * 個体の連鎖する組の相（並べ方）の事後確率を、親と子の記録から求める。
     *
     * 記録は ['sex', 'genotype'（個体の記録の形）, 'phenotype' => ['baseColor', 'darkness']]。
     * 子は ['bird' => 記録, 'mate' => 記録|null, 'mateKey' => 相手の番号（任意）]（mate はこの個体と組んだ相手）。番号が同じ子は、同じ1羽との子として読む。
     * 番号が無ければ、同じ1羽かが分からないので、子ごとに別の相手として読む。
     * - 事前: 父の配偶子の分布（父の相が不明なら並べ方の平均、組換え率を使う）と母の配偶子（Z ではメスの Z そのもの）から、
     *   この個体が受け取る染色体の対の確率。親がいなければ並べ方は同じ重み。
     * - 尤度: 子ごとに、この個体の配偶子（並べ方と組換え率から）と相手の配偶子で、子の記録（座位ごとの、ありうる遺伝子型の集まり）ができる確率。
     *   相手のありうる遺伝子型と並べ方を1つずつ仮定して子の確率の積を取り、重みで足す。Z の娘は父の Z をそのまま受け取る。
     * - 分からない座位（記録の「不明」の一覧・一覧の無い記録の野生型の値）は、記録した羽色と同じ見た目になる遺伝子型のどれか、として照合する
     *   （readRecord の can。「出ていない」ことも観察になる）。羽色の記録が無い座位・INO に隠れる座位は、どの遺伝子型でもよい。
     * - 相手・親の分からない座位と、記録の無い相手は、アレルの頻度を等しいとする（家系図の推定の、創始個体の事前分布と同じ）。
     * - 同じ父母の兄弟姉妹（$siblings）: 父の並べ方と母の並べ方を1つずつ仮定して、兄弟姉妹の記録ができる確率を重みに掛ける
     *   （どちらの親の並べ方の証拠にもなるので、親ごとに分けて数えない）。
     * - 親・相手の 'weights'（KinPhases が、この個体と証拠の重ならない記録だけから求めた並べ方の確率）があれば、それで平均する。
     * ヘテロの座位が2つ以上ある組だけを返す。記録どうしが成り立たなければ consistent = false（確率は出さない）。
     *
     * @return array [組 => ['loci' => [...], 'arrangements' => [['haps' => [染色体1, 染色体2], 'label' => 表示, 'probability' => p], ...],
     *                       'informative' => bool, 'consistent' => bool, 'evidence' => ['parents' => n, 'children' => n],
     *                       'priorSensitive' => true（分からない座位のアレルの頻度の仮定で、答えが変わるときだけ）]]
     */
    public function phasePosterior(array $bird, ?array $sire, ?array $dam, array $children = [], array $siblings = []): array
    {
        $sex = ($bird['sex'] ?? '') === 'female' ? 'female' : 'male';
        $g = is_array($bird['genotype'] ?? null) ? $bird['genotype'] : [];
        foreach (self::LINKED_INPUT as $cfg) $g[$cfg['flag']] = false;   // 記録の相は使わず、並べ方をすべて出す
        $self = $this->readRecord(['genotype' => $g] + $bird, $sex);
        if ($self === null) return [];
        // 親・子の相手の記録に書かれた「推定した並べ方の確率」は使わない: その確率は、この個体の記録から推定されたものかもしれない
        // （同じ証拠を二重に数えて 0.86 が 0.93 になっていた）。使うのは、KinPhases が添えた weights だけ。確定した相（phase_known）は観察として使う
        $noWeights = function (array $rec): array {
            if (!is_array($rec['genotype'] ?? null)) return $rec;
            unset($rec['genotype'][AgapornisLoci::RECORD_PHASE_WEIGHTS]);
            foreach ($rec['weights'][$this->rareAlleles ? 'rare' : 'equal'] ?? [] as $group => $rows) $rec['genotype'] = self::putPhaseWeights($rec['genotype'], $group, $rows);
            return $rec;
        };
        $sireR = $sire ? $this->readRecord($noWeights($sire), 'male') : null;
        $damR = $dam ? $this->readRecord($noWeights($dam), 'female') : null;
        // 性別が不明の子は、息子として・娘としての両方で読み、尤度を半々で平均する（以前は息子として読み、娘でしかありえない子
        // （スプリットの父と野生型の母のルチノー）で「記録と合わない」と出していた）
        $readChick = function (array $cb): array {
            $readings = [];
            foreach (in_array($cb['sex'] ?? '', ['male', 'female'], true) ? [$cb['sex']] : ['male', 'female'] as $cs) {
                $cr = $this->readRecord($cb, $cs);
                if ($cr !== null) $readings[] = [$cr, $cs];
            }
            return $readings;
        };
        // 兄弟姉妹は、父母のどちらかの記録があるときだけ使う（どちらも無ければ、父母の遺伝子型から推し量ることになり、並べ方の証拠としては弱い）
        $nest = $sireR !== null || $damR !== null ? array_values(array_filter(array_map($readChick, array_filter($siblings, 'is_array')))) : [];
        $broods = [];   // 相手ごとの [相手, その相手との子の読み方の一覧]
        foreach (array_values($children) as $n => $c) {
            $cb = $c['bird'] ?? null;
            if (!is_array($cb) || !($readings = $readChick($cb))) continue;
            $mate = is_array($c['mate'] ?? null) ? $this->readRecord($noWeights($c['mate']), $sex === 'male' ? 'female' : 'male') : null;
            $brood = isset($c['mateKey']) && is_scalar($c['mateKey']) ? 'k' . $c['mateKey'] : 'n' . $n;
            if (!isset($broods[$brood])) $broods[$brood] = [$mate, []];
            $broods[$brood][1][] = $readings;
        }

        $out = [];
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) {
            $loci = $cfg['loci'];
            $isZ = $group === 'Z_linked';
            if ($isZ && $sex === 'female') continue;
            $options = $self['options'][$group] ?? [];
            if (count($options) < 2) continue;
            // この個体の遺伝子型が羽色の読み方で変わる組は、並べ方そのものが決まらないので出さない
            if (array_filter($loci, fn($l) => !$self['known'][$l] && count(array_unique(array_map(
                fn($x) => json_encode(array_map(fn($o) => [$o[0][$l], $o[1][$l] ?? null], $x[1][$group])), $self['readings']))) > 1)) continue;
            $gam = fn(array $h1, array $h2) => $isZ ? GametesGenerator::generateZLinkedMale($h1, $h2, $this->minDouble) : GametesGenerator::generateAutosomal1($h1, $h2);
            $usedParents = ($sireR !== null ? 1 : 0) + ($damR !== null ? 1 : 0);
            // 照合できる座位が1つも無い子は、証拠に数えない
            $usedKids = count(array_filter(array_merge(...array_map(fn($b) => $b[1], array_values($broods))),
                fn($readings) => (bool)array_filter($readings, fn($r) => (bool)$this->seenIn($r[0], $self['known'], $group))));
            // ダークかバイオレットか、羽色では決まらない親・相手・子・兄弟姉妹が居れば、バイオレットの組も一緒に数える
            $violet = !$isZ && array_filter(array_merge([$sireR, $damR], array_map(fn($b) => $b[0], array_values($broods)), array_column(array_merge(...$nest, ...array_merge(...array_map(fn($b) => $b[1], array_values($broods)))), 0)),
                fn($r) => $r !== null && count($r['readings']) > 1);
            $states = array_map(fn($b) => $this->birdStates($b[0], $group, $sex === 'male' ? 'female' : 'male', (bool)$violet), $broods);
            $family = $sireR !== null || $damR !== null;
            $pairs = $family ? $this->nestStates($sireR, $damR, $nest, $group, (bool)$violet) : [];
            // 照合するのは、この個体で既知の座位だけ。この個体の「不明」の座位に入っている値（羽色どおりの埋め合わせ）は照合に使わない
            // （以前は使っていて、ino が不明のオスにルチノーの娘がいると「合わない」になり、相の証拠を捨てていた）
            $mine = array_values(array_filter($loci, fn($l) => $self['known'][$l]));
            $chance = function (array $passes, array $h) use ($mine): float { $p = 0.0; foreach ($passes as $key => $w) if ($this->hapAgree(GametesGenerator::keyToHaplotype($key), $h, $mine)) $p += $w; return $p; };
            $scores = [];
            foreach ($options as $i => [$a, $b]) {
                $gametes = $gam($a, $b);
                $scores[$i] = 0.0;
                foreach ($violet ? $this->violetStates($self['can']) : [[1.0, null]] as [$score, $mineV]) {
                // 父母から受け取る確率。記録の無い側の親は、どの座位も分からない個体として数える
                if ($family) {
                    $score = 0.0; $own = $mineV === null ? null : [self::pairKey(...$mineV) => true];
                    foreach ($pairs as [$w, $fromSire, $fromDam, $v1, $v2]) $score += $w * self::violetChance($v1, $v2, $own) * ($chance($fromSire, $a) * $chance($fromDam, $b) + $chance($fromSire, $b) * $chance($fromDam, $a));
                }
                // 相手は1羽なので、相手の並べ方（と羽色の読み方）は、その相手との子みなに共通: 並べ方を1つに決めて子の尤度の積を取り、最後に重みで足す
                // （以前は子1羽ごとに相手の並べ方を平均し直していて、両親とも相が不明だと、子が増えても確率が正しく動かなかった: 正 96.9% が 86.0%）
                foreach ($broods as $n => [, $young]) {
                    $sum = 0.0;
                    foreach ($states[$n] as [$share, $mateGametes, $v2]) {
                        foreach ($young as $readings) $share *= $this->chickLikelihood($gametes, $readings, $mateGametes, $group, $self['known'], $mineV, $v2);
                        $sum += $share;
                    }
                    $score *= $sum;
                }
                $scores[$i] += $score;
                }
            }
            $total = array_sum($scores);
            $arr = [];
            foreach ($options as $i => [$a, $b]) {
                $arr[] = ['haps' => [$a, $b], 'label' => self::phaseLabel([$a, $b]), 'probability' => $total > 0 ? $scores[$i] / $total : null,
                    'percent' => $total > 0 ? self::displayPercent(100 * $scores[$i] / $total) : null];
            }
            $uniform = 1 / count($options);
            $informative = $total > 0 && count(array_filter($arr, fn($x) => abs($x['probability'] - $uniform) > 1e-9)) > 0;
            $out[$group] = ['loci' => $loci, 'arrangements' => $arr, 'informative' => $informative, 'consistent' => $total > 0,
                'evidence' => ['parents' => $usedParents, 'children' => $usedKids]];
        }
        // 分からない座位のアレルの頻度を「変異はまれ」（野生型 90%）とした答えとも比べ、変わる組に印を付ける（家系図の推定の priorSensitive と同じ基準）
        if (!$this->rareAlleles && $this->minDouble === 0.0 && $this->priorCheck && $out) {
            $this->rareAlleles = true;
            try { $rare = $this->phasePosterior($bird, $sire, $dam, $children, $siblings); } finally { $this->rareAlleles = false; }
            foreach ($out as $group => $row) {
                if (!$row['consistent'] || !$rare[$group]['consistent']) continue;
                $moved = 0.0;
                foreach ($row['arrangements'] as $i => $x) $moved = max($moved, abs($x['probability'] - $rare[$group]['arrangements'][$i]['probability']));
                if (100 * $moved > AgapornisLoci::PRIOR_SENSITIVE_POINTS) $out[$group]['priorSensitive'] = true;
            }
        }
        // 二重組換えが 0% だから1つに決まった（か、どれも成り立たない）組に印を付ける: 0% は出典の3つの率からの帰結で、数えた実測ではない
        $sure = fn(array $g): bool => !$g['consistent'] || max(array_column($g['arrangements'], 'probability')) > 1 - 1e-9;
        if ($this->minDouble === 0.0 && isset($out['Z_linked']) && $sure($out['Z_linked'])) {
            $this->minDouble = 0.001;
            try { $loose = $this->phasePosterior($bird, $sire, $dam, $children, $siblings); } finally { $this->minDouble = 0.0; }
            if (!$sure($loose['Z_linked'])) $out['Z_linked']['noDouble'] = true;
        }
        return $out;
    }

    /**
     * 父と母の並べ方の組ごとの [重み, 父の配偶子の分布, 母の配偶子の分布, 父のバイオレットの組, 母の組]。重みには、同じ父母の子（$nest は子ごとの読み方）の記録ができる確率を掛ける
     */
    private function nestStates(?array $sire, ?array $dam, array $nest, string $group, bool $violet): array
    {
        $all = array_fill_keys(AgapornisLoci::LINKAGE_GROUPS[$group]['loci'], true); $out = [];
        $dams = $this->birdStates($dam, $group, 'female', $violet);
        foreach ($this->birdStates($sire, $group, 'male', $violet) as [$p, $fromSire, $v1]) foreach ($dams as [$q, $fromDam, $v2]) {
            $w = $p * $q;
            foreach ($nest as $readings) if (($w *= $this->chickLikelihood($fromSire, $readings, $fromDam, $group, $all, $v1, $v2)) <= 0) continue 2;
            if ($w > 0) $out[] = [$w, $fromSire, $fromDam, $v1, $v2];
        }
        return $out;
    }

    /** 相の照合に使う座位: この個体（$own）で既知で、子（$chick）のありうる遺伝子型が絞れている、その組の座位 */
    private function seenIn(array $chick, array $own, string $group): array
    {
        return array_values(array_filter(AgapornisLoci::LINKAGE_GROUPS[$group]['loci'], fn($l) => $chick['can'][$l] !== null && $own[$l]));
    }

    /**
     * 個体（相手・親）の、ありうる遺伝子型と並べ方ごとの [重み, 配偶子の分布]。分からない座位は、ありうるアレルの並び（染色体ごと）を、アレルの頻度の重みで並べる
     * （ふだんは、どのアレルも同じ頻度。rareAlleles のときは、野生型でないアレルをまれとする）。
     * $rec が null（記録が無い）なら、どの座位も分からない個体。$violet なら、3つ目にバイオレットのアレルの組を付けて、組ごとに分ける（ダークと同じ見た目になる座位なので）
     */
    private function birdStates(?array $rec, string $group, string $sex, bool $violet = false): array
    {
        $loci = AgapornisLoci::LINKAGE_GROUPS[$group]['loci'];
        $one = $group === 'Z_linked' && $sex === 'female';   // メスの Z は1本だけ
        $blank = array_map(fn($l) => AgapornisLoci::wildAllele($l), array_combine($loci, $loci));
        $out = [];
        foreach ($rec === null ? [[1.0, [$group => [[$blank, $one ? null : $blank, 1.0]]], []]] : $rec['readings'] as [$w, $p, $can]) {
            foreach ($p[$group] as [$h1, $h2, $share]) {
                $rows = [[$h1, $h2, 1.0]];
                foreach ($loci as $l) {
                    if ($rec !== null && $rec['known'][$l]) continue;
                    $next = [];
                    $often = $this->rareAlleles ? AgapornisLoci::rareAlleleFrequencies($l) : [];
                    foreach ($this->allelePairs($l, $sex, $can[$l] ?? null) as [$a, $b]) {
                        $f = ($often[$a] ?? 1.0) * ($b === null ? 1.0 : $often[$b] ?? 1.0);
                        foreach ($rows as [$x, $y, $v]) $next[] = [[$l => $a] + $x, $y === null ? null : [$l => $b] + $y, $v * $f];
                    }
                    $rows = $next;
                }
                $total = $this->rareAlleles ? array_sum(array_column($rows, 2)) : count($rows);
                $violets = $violet ? $this->violetStates($can) : [[1.0, null]];
                foreach ($rows as [$x, $y, $v]) {
                    $gametes = $y === null ? [GametesGenerator::haplotypeKey(array_merge($blank, $x)) => 1.0] : $this->linkedGameteMix($group, [[array_merge($blank, $x), array_merge($blank, $y), 1.0]]);
                    foreach ($violets as [$u, $pair]) $out[] = [$w * $share * $v / $total * $u, $gametes, $pair];
                }
            }
        }
        return $out;
    }

    /** バイオレットの、ありうるアレルの組ごとの [重み, 組]。重みの和は 1 */
    private function violetStates(array $can): array
    {
        $often = $this->rareAlleles ? AgapornisLoci::rareAlleleFrequencies('violet') : []; $rows = [];
        foreach ($this->allelePairs('violet', 'male', $can['violet'] ?? null) as [$a, $b]) {
            $k = self::pairKey($a, $b);
            $rows[$k] = [($rows[$k][0] ?? 0) + ($often[$a] ?? 1.0) * ($often[$b] ?? 1.0), [$a, $b]];
        }
        $total = array_sum(array_column($rows, 0));
        return array_map(fn($r) => [$r[0] / $total, $r[1]], array_values($rows));
    }

    /** この父母のバイオレットの組から、$can のどれかの組の子が生まれる確率（$can が null ならどれでもよい）。組を数えないとき（null）は 1 */
    private static function violetChance(?array $one, ?array $other, ?array $can): float
    {
        if ($one === null || $other === null || $can === null) return 1.0;
        $n = 0;
        foreach ($one as $a) foreach ($other as $b) if (isset($can[self::pairKey($a, $b)])) $n++;
        return $n / 4;
    }

    /** 座位の、2本の染色体に載るアレルの並び（メスの伴性は1本）。$can は、ありうる遺伝子型（アレルを並べ替えた組。null はどれでも） */
    private function allelePairs(string $locus, string $sex, ?array $can): array
    {
        $out = [];
        foreach (AgapornisLoci::genotypeData()['loci'][$locus]['genotypes'] as $value => $info) {
            if (!in_array((string)$value, AgapornisLoci::canonicalGenotypes($locus)[$sex], true)) continue;
            [$a, $b] = [$info['alleles'][0], $info['alleles'][1] ?? null];
            if ($can !== null && !isset($can[self::pairKey($a, $b)])) continue;
            $out[] = [$a, $b];
            if ($b !== null && $a !== $b) $out[] = [$b, $a];
        }
        return $out;
    }

    /** アレルの組の、並びによらない鍵 */
    private static function pairKey(string $a, ?string $b): string
    {
        return $b === null ? $a : (strcmp($a, $b) <= 0 ? "$a|$b" : "$b|$a");
    }

    /** 子1羽の記録ができる確率（この個体の配偶子 $gametes と、遺伝子型と並べ方を1つに決めた相手の配偶子から） */
    private function chickLikelihood(array $gametes, array $readings, array $mateGametes, string $group, array $own, ?array $violet = null, ?array $mateViolet = null): float
    {
        $like = 0.0;
        $weight = 1.0 / count($readings);
        foreach ($readings as [$chick, $chickSex]) {
            $seen = $this->seenIn($chick, $own, $group);
            $daughter = $group === 'Z_linked' && $chickSex === 'female';   // 娘は父の Z をそのまま受け取る
            // 羽色が2通りに読める子は、読み方ごとに数えて足す（以前は読み方をまとめて「ダークはどれでも」と読み、ダークグリーンの子を証拠にしなかった。
            // グリーンの子だけが残り、推定が逆へ傾いた）。両親のバイオレットと合わない読み方は 0 になる
            $ways = [];
            foreach ($violet === null ? [[1.0, null, $chick['can']]] : $chick['readings'] as [, , $can]) {
                $ways[json_encode([array_intersect_key($can, array_flip($seen)), $can['violet'] ?? null])] = [$can, self::violetChance($violet, $mateViolet, $can['violet'] ?? null)];
            }
            foreach ($gametes as $key => $w) {
                $h = GametesGenerator::keyToHaplotype($key);
                foreach ($daughter ? ['' => 1.0] : $mateGametes as $mateKey => $mateWeight) {
                    $m = $daughter ? [] : GametesGenerator::keyToHaplotype($mateKey);
                    foreach ($ways as [$can, $share]) {
                        if ($share > 0 && !array_filter($seen, fn($l) => !isset($can[$l][self::pairKey($h[$l], $m[$l] ?? null)]))) $like += $weight * $w * $mateWeight * $share;
                    }
                }
            }
        }
        return $like;
    }

    /** 2つのハプロタイプが、指定した座位でみな同じか */
    private function hapAgree(array $h, array $target, array $loci): bool
    {
        foreach ($loci as $l) if (($h[$l] ?? null) !== ($target[$l] ?? null)) return false;
        return true;
    }

    /**
     * 相の推定に使う形で記録を読む。値は交配計算と同じ resolveParent で読み（「不明」の座位は羽色どおり）、
     * どの座位が既知かと、ありうる遺伝子型（can）を別に持つ。既知なのは: 見た目で遺伝子型が1つに決まる座位（メスの Z・ダークなど）と、一覧があれば一覧に無い座位、
     * 一覧の無い記録なら野生型でない値。
     * 読めない記録（羽色も遺伝子型も無いなど）は null。
     */
    public function readRecord(array $rec, string $sex): ?array
    {
        $side = $sex === 'female' ? 'm' : 'f';
        $ph = is_array($rec['phenotype'] ?? null) ? $rec['phenotype'] : ['baseColor' => (string)($rec['phenotype'] ?? '')];
        $geno = is_array($rec['genotype'] ?? null) ? $rec['genotype'] : [];
        $input = [$side . '_mode' => 'fromdb', $side . '_db_genotype' => $geno ? json_encode($geno) : '',
            $side . '_db_baseColor' => (string)($ph['baseColor'] ?? ''), $side . '_db_darkness' => (string)($ph['darkness'] ?? '')];
        $errors = []; $notices = []; $assumptions = [];
        $r = $this->resolveParent($input, $side, $sex, $errors, $notices, $assumptions);
        if ($r === null || $errors) return null;
        $data = AgapornisLoci::genotypeData();
        $list = $geno[AgapornisLoci::RECORD_UNKNOWN_LOCI] ?? null;
        $inoShown = in_array($r['loci'][self::LOCUS_FIELDS['ino']], $data['colorName']['inoGenotypes'], true);
        $known = []; $can = []; $each = [];
        $looked = (string)($ph['baseColor'] ?? '') !== '';
        $groupOf = [];
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) foreach ($cfg['loci'] as $l) $groupOf[$l] = $group;
        // 羽色が2通りに読める記録（ダーク1因子とバイオレット1因子のグリーンなど）は、読み方ごとの親を重みつきで持つ
        $readings = $r['alternatives'] ?? [[1.0, $r]];
        $valueIn = function (array $p, string $locus) use ($data, $groupOf) {
            $value = $p['loci'][self::LOCUS_FIELDS[$locus]];
            if (isset($groupOf[$locus])) {
                // 連鎖する座位は、記録のハプロタイプ（無ければ座位ごとの値から作った並べ方）から読む。並べ方が違ってもアレルの組は同じ
                [$h1, $h2] = $p[$groupOf[$locus]][0];
                $pair = $h2 === null ? [$h1[$locus]] : [$h1[$locus], $h2[$locus]];
                sort($pair);
                $value = $data['loci'][$locus]['byAlleles'][count($pair) === 1 ? $pair[0] . '|W' : implode('|', $pair)] ?? $value;
            }
            return $value;
        };
        foreach (self::LOCUS_FIELDS as $locus => $field) {
            $value = $valueIn($r, $locus);
            // 読み方によって遺伝子型が違う座位は、見た目からも記録からも決まらない
            $agree = count(array_unique(array_map(fn($x) => $valueIn($x[1], $locus), $readings))) === 1;
            $info = $data['loci'][$locus]['genotypes'][$value];
            $hidden = $inoShown && in_array($locus, $data['colorKey']['hiddenByIno'], true);
            // 見た目で遺伝子型が1つに決まる座位（羽色の記録があり、同じ見た目の遺伝子型が他に無く、INO に隠されない）は、記録が何であれ既知
            $sameLooks = [];
            foreach ($data['loci'][$locus]['genotypes'] as $other) {
                if (count($other['alleles']) === count($info['alleles']) && $other['phenoForm'] === $info['phenoForm']) $sameLooks[$other['canonical']] = true;
            }
            $byLooks = $looked && count($sameLooks) === 1 && !$hidden;
            $known[$locus] = $agree && ($byLooks || (is_array($list) ? !in_array($locus, $list, true) : empty($info['wild'])));
            // ありうる遺伝子型: 既知ならその値だけ。分からなければ、読み方のどれかと同じ見た目になるもの。羽色の記録が無い・INO に隠れる座位は、どれでもよい（null）
            $can[$locus] = null;
            if (!$known[$locus] && (!$looked || $hidden)) continue;
            $forms = array_map(fn($x) => $data['loci'][$locus]['genotypes'][$valueIn($x[1], $locus)]['phenoForm'], $readings);
            foreach ($data['loci'][$locus]['genotypes'] as $other) {
                if (count($other['alleles']) !== count($info['alleles'])) continue;
                $pair = self::pairKey($other['alleles'][0], $other['alleles'][1] ?? null);
                if ($known[$locus] ? $other['canonical'] === $info['canonical'] : in_array($other['phenoForm'], $forms, true)) $can[$locus][$pair] = true;
                foreach ($forms as $i => $form) if ($known[$locus] ? $other['canonical'] === $info['canonical'] : $other['phenoForm'] === $form) $each[$i][$locus][$pair] = true;
            }
        }
        // 読み方 $i での、ありうる遺伝子型。ダークグリーンは「ダーク1本でバイオレットなし」か「ダークなしでバイオレット1本」で、座位ごとに別々には選べない
        foreach ($readings as $i => $_) $readings[$i][2] = ($each[$i] ?? []) + $can;
        return ['options' => $r, 'readings' => $readings, 'known' => $known, 'can' => $can];
    }

    /**
     * 記録の推定の確率（[[染色体1, 染色体2, 確率], ...]）を、いまの並べ方の順に並べ直す。
     * 並べ方と1対1に対応しない（記録の後で遺伝子型を変えたなど）・確率の和が 1 でないときは null（使わない）。
     */
    public static function recordedPhaseWeights($stored, array $arrangements): ?array
    {
        if (!is_array($stored) || count($stored) !== count($arrangements)) return null;
        $key = function ($h1, $h2) { $k = [json_encode(self::sortedHap($h1)), json_encode(self::sortedHap($h2))]; sort($k); return implode('/', $k); };
        $byKey = [];
        foreach ($stored as $row) {
            if (!is_array($row) || count($row) !== 3 || !is_array($row[0]) || !is_array($row[1]) || !is_numeric($row[2]) || $row[2] < 0) return null;
            $byKey[$key($row[0], $row[1])] = (float)$row[2];
        }
        $out = [];
        foreach ($arrangements as [$h1, $h2]) {
            $k = $key($h1, $h2);
            if (!isset($byKey[$k])) return null;
            $out[] = $byKey[$k];
        }
        return abs(array_sum($out) - 1) < 1e-6 ? $out : null;
    }

    private static function sortedHap(?array $h): array
    {
        $h = array_map('strval', $h ?? []);
        ksort($h);
        return $h;
    }

    /**
     * 相の並べ方。$pairs は座位の順に [アレル, アレル]（伴性のメスは [アレル]）。ヘテロの座位のアレルを2本の染色体に
     * 振り分ける並べ方を、最初のヘテロの座位の向きを固定してすべて返す（各要素は [染色体1, 染色体2|null]）。
     */
    public static function phaseArrangements(array $loci, array $pairs): array
    {
        if (count($pairs[0]) === 1) {
            return [[array_combine($loci, array_map(fn($p) => $p[0], $pairs)), null]];
        }
        $het = [];
        foreach ($pairs as $i => $p) if ($p[0] !== $p[1]) $het[] = $i;
        $n = max(0, count($het) - 1);
        $out = [];
        for ($mask = 0; $mask < (1 << $n); $mask++) {
            $h1 = []; $h2 = [];
            foreach ($loci as $i => $l) {
                $k = array_search($i, $het, true);
                $flip = $k !== false && $k > 0 && (($mask >> ($k - 1)) & 1);
                $h1[$l] = $flip ? $pairs[$i][1] : $pairs[$i][0];
                $h2[$l] = $flip ? $pairs[$i][0] : $pairs[$i][1];
            }
            $out[] = [$h1, $h2];
        }
        return $out;
    }

    /** 連鎖する組の親の配偶子分布（相の並べ方 [染色体1, 染色体2, 重み] の重み付き平均） */
    private function linkedGameteMix(string $group, array $options): array
    {
        $out = [];
        foreach ($options as [$h1, $h2, $w]) {
            $g = $group === 'Z_linked' ? GametesGenerator::generateZLinkedMale($h1, $h2, $this->minDouble) : GametesGenerator::generateAutosomal1($h1, $h2);
            foreach ($g as $k => $p) $out[$k] = ($out[$k] ?? 0) + $w * $p;
        }
        return $out;
    }
}

/**
 * PathFinder - 目標の羽色までの繁殖計画（手順・注意・連鎖の要件・世代数・入手しやすさ）
 *
 * 計画は探索ではなく定型の手順。確率は GeneticsCalculator の交配計算で再現して出す（findPath の $evaluate）。
 */
class PathFinder
{
    /**
     * 繁殖計画の目標（色 → 必要な遺伝子型・確率の判定に使う遺伝子型・世代数・難易度・近交の世代の上限）。
     * BreedingPlan と画面の選択欄が使う（index.php が PLAN_TARGETS として注入）。遺伝の事実は AgapornisLoci::genotypeData() から引く
     */
    public static function targets(): array
    {
        static $targets = null;
        if ($targets !== null) return $targets;
        $data = AgapornisLoci::genotypeData(); $loci = $data['loci'];
        $slrByLocus = array_flip(AgapornisLoci::PLANNER_SLR_KEYS);
        $pathFinder = new self();
        $targets = [];
        foreach (AgapornisLoci::COLOR_DEFINITIONS as $color => $def) {
            $required = []; $slr = []; $count = 0; $limits = [];
            foreach (($def['genotype'] ?? []) as $l => $g) {
                $i = $loci[$l]['genotypes'][$g] ?? null;
                if ($i === null) continue;
                if (isset($slrByLocus[$l])) {
                    if (!$i['wild']) { $slr[$slrByLocus[$l]] = array_values(array_filter([$i['canonical'], $i['hemi']])); $count++; }
                } elseif ($l === 'parblue' || $l === 'dark' || !$i['wild']) {
                    $required[$l] = [$i['canonical']];
                    if (!$i['wild']) $count++;
                }
                // INO・パリッド・ファローの発現は、近親交配の世代の上限（HEALTH_RULES）の対象
                if ($i['expressed']) foreach (AgapornisLoci::HEALTH_RULES['lineages'] as $rule) if (array_intersect($i['mutant'], $rule['genes'][$l] ?? [])) $limits[] = $rule['limit'];
            }
            $difficulty = ['none', 'low', 'mid', 'high'][$count] ?? 'extreme';
            // 子がこの色になる条件（見た目の完全一致）: 座位ごとに、色の定義と見た目（phenoForm）が同じ遺伝子型。
            // 定義に無い座位は表現していないこと。INO の色では COLOR_LOCI_HIDDEN_BY_INO の座位は問わない
            $form = fn(string $l, ?string $g) => $g === null ? null : ($loci[$l]['genotypes'][$g]['phenoForm'] ?? null);
            $inoForm = $form('ino', $def['genotype']['ino'] ?? null);
            $inoColor = in_array($inoForm, $data['colorName']['inoGenotypes'], true);
            $allowed = [];
            foreach ($loci as $l => $info) {
                if ($inoColor && in_array($l, $data['colorKey']['hiddenByIno'], true)) continue;
                $want = $form($l, $def['genotype'][$l] ?? null);
                $allowed[$l] = array_values(array_keys(array_filter($info['genotypes'],
                    fn($i, $g) => $i['canonical'] === $g && $i['phenoForm'] === $want, ARRAY_FILTER_USE_BOTH)));
            }
            $targets[$color] = [
                'required' => (object)$required,
                'slr' => (object)$slr,
                'allowed' => $allowed,
                'tier' => $def['tier'] ?? 1,
                'minGen' => $pathFinder->minGenerations($def['genotype'] ?? [], $pathFinder->generateBreedingScenario($def['genotype'] ?? [], $pathFinder->generateSteps($def['genotype'] ?? []), (string)$color, null)),
                'difficulty' => $difficulty,
                'inbreedingLimit' => $limits ? min($limits) : null,
            ];
        }
        return $targets;
    }

    /**
     * 目標の色までの計画を返す。
     *
     * この計画は探索の結果ではなく、定型の手順（ルールベース）である:
     *   必要な変異ごとに「その変異だけを表現する個体」を入手し、順に掛け合わせて全部の変異を1系統に集め（逐次の鎖）、
     *   最後に、同じ世代の保因個体どうしを交配して目標を得る。
     * 「最短世代数」（minGenerations）も、この定型の手順の中での世代数で、あらゆる交配の中での最短ではない。
     *
     * $evaluate が true のとき、変異が2つ以上の目標について、変異を足す順番と雌雄の割り当てをすべて
     * （変異は最大4つなので 24 通り × 8 通り）実際の交配計算で再現し、最終世代で目標が出る確率を比べる（evaluation）。
     * 最も確率の高い割り当てで scenario を作る。探索の範囲はこの「逐次の鎖」の中だけで、範囲外の経路
     * （発現個体どうしの直接交配、2系統の並行、戻し交配など）は比べていない。
     * $evaluate が false のとき（画面の読み込みを速く保つ既定）、変異が2つ以上の目標の scenario は固定の順番の手順で、
     * 確かめていない。シーグリーンを含む 61 色では、その手順から目標は出ない。結果の scenarioChecked が false になる。
     * 計画を人に示すときは true で呼ぶ（index.php はそうしている）。
     */
    public function findPath(string $targetKey, bool $evaluate = false): array
    {
        $colorDef = AgapornisLoci::COLOR_DEFINITIONS[$targetKey] ?? null;

        if (!$colorDef) {
            return ['error' => 'pf_unsupported_target', 'errorParam' => $targetKey];
        }

        $genotype = $colorDef['genotype'] ?? [];
        $steps = $this->generateSteps($genotype);
        $warnings = $this->generateWarnings($genotype, $colorDef);

        // v7.0: 連鎖遺伝分析
        $linkageAnalysis = $this->analyzeLinkageRequirements($genotype);

        // v7.2: 人間が読める交配シナリオを生成
        $evaluation = null;
        $plan = null;
        if ($evaluate) {
            $genes = $this->categorizeRequiredGenes($genotype);
            $allGenes = array_merge($genes['autosomal'], $genes['slr']);
            if (count($allGenes) >= 2 && $this->ownStarter($genotype, $targetKey) === null) {
                $evaluation = $this->evaluateChains($allGenes, $targetKey);
                if ($evaluation['best'] !== null) $plan = $evaluation['best'];
            }
        }
        $scenario = $this->generateBreedingScenario($genotype, $steps, $targetKey, $plan);
        $told = $plan === null ? null : $this->describeChain($plan['trace'], $targetKey);
        if ($told !== null) $scenario = $this->nameCarriers($scenario, $told);
        $scenario = $this->addFinalCautions($this->addLookalikeCautions($scenario), $genotype, $told);

        return [
            // 実際の交配計算による計画の検算と、順番・雌雄の割り当ての比較（$evaluate のときだけ）
            'evaluation' => $evaluation,
            // scenario を交配計算で確かめたか（変異が1つ以下の目標は定型の手順で確か。2つ以上は $evaluate のときだけ）
            'scenarioChecked' => $plan !== null || $this->ownStarter($genotype, $targetKey) !== null || count(array_merge(...array_values($this->categorizeRequiredGenes($genotype)))) < 2,
            'targetKey' => $targetKey,
            'genotype' => $genotype,
            'steps' => $steps,
            'warnings' => $warnings,
            'minGenerations' => $this->minGenerations($genotype, $scenario),
            // v7.0: 連鎖遺伝情報
            'linkage' => $linkageAnalysis,
            // v7.2: 交配シナリオ
            'scenario' => $scenario,
        ];
    }
    
    /** 画面に出す計画（scenario）そのものの世代数。野生型は 0。別の式で数えると、計画の世代数と食い違う（以前は 269 色で違っていた） */
    private function minGenerations(array $genotype, array $scenario): int
    {
        return $this->requiresMutation($genotype) ? (int)$scenario['totalGenerations'] : 0;
    }

    private function generateSteps(array $genotype): array
    {
        $steps = [];
        $priority = ['parblue', 'dark', 'violet', 'pied_dom', 'pied_rec', 'dilute', 'edged', 'orangeface', 'pale_headed', 'fallow_pale', 'fallow_bronze', 'opaline', 'cinnamon', 'ino'];
        $priority = array_unique(array_merge($priority, array_keys(AgapornisLoci::LOCI)));   // 並びの表に無い座位も落とさない
        
        foreach ($priority as $locus) {
            if (!isset($genotype[$locus])) continue;
            $targetAllele = $genotype[$locus];
            if ($targetAllele === '++' || $targetAllele === 'dd' || $targetAllele === '+W' || $targetAllele === 'vv') continue;
            
            $step = $this->generateStepForLocus($locus, $targetAllele);
            if ($step) {
                $steps[] = $step;
            }
        }
        
        if (empty($steps)) {
            $steps[] = [
                'title_key' => 'pf_wild_type',
                'male_key' => 'green',
                'female_key' => 'green',
                'result_key' => 'pf_wild_type_result',
            ];
        }
        
        return $steps;
    }
    
    /** 目標に変異アレルが1つでもあるか（野生型の目標は 0 世代） */
    private function requiresMutation(array $genotype): bool
    {
        foreach ($genotype as $locus => $value) {
            if (!isset(AgapornisLoci::LOCI[$locus])) continue;
            $alleles = AgapornisLoci::splitGenotype($locus, (string)$value) ?? [];
            foreach ($alleles as $al) if ($al !== AgapornisLoci::wildAllele($locus) && $al !== 'W') return true;
        }
        return false;
    }

    private function generateStepForLocus(string $locus, string $targetAllele): ?array
    {
        $locusInfo = AgapornisLoci::LOCI[$locus] ?? null;
        if (!$locusInfo) return null;
        
        $isSexLinked = $locusInfo['sex_linked'] ?? false;
        
        if ($isSexLinked) {
            return $this->generateSexLinkedStep($locus, $targetAllele);
        } else {
            return $this->generateAutosomalStep($locus, $targetAllele);
        }
    }
    
    private function generateSexLinkedStep(string $locus, string $targetAllele): array
    {
        $expressedColorKey = $this->getAlleleColorKey($locus, $targetAllele);
        
        return [
            'title_key' => 'pf_introduce_slr',
            'title_params' => ['locus' => $locus],
            'male_key' => 'green',
            'male_suffix_key' => 'pf_wild_type',
            'female_key' => $expressedColorKey,
            'female_suffix_key' => 'pf_expressed_female',
            'result_key' => 'pf_slr_result',
        ];
    }
    
    private function generateAutosomalStep(string $locus, string $targetAllele): array
    {
        $expressedColorKey = $this->getAlleleColorKey($locus, $targetAllele);
        $type = AgapornisLoci::LOCI[$locus]['type'] ?? 'AR';
        
        if (AgapornisLoci::isDominant($type)) {
            // 発現個体が2因子なら、野生型との子は全部が因子を1つ持つ（以前は、オリーブ・ペールヘッドから始める手順でも 50% としていた）
            $starter = AgapornisLoci::splitGenotype($locus, AgapornisLoci::COLOR_DEFINITIONS[$expressedColorKey]['genotype'][$locus] ?? AgapornisLoci::wildGenotype($locus)) ?? [];
            $factors = count(array_diff($starter, [AgapornisLoci::wildAllele($locus)]));
            return [
                'title_key' => 'pf_introduce_dominant',
                'title_params' => ['locus' => $locus],
                'male_key' => $expressedColorKey,
                'female_key' => 'green',
                'female_suffix_key' => 'pf_wild_type',
                'result_key' => 'pf_dominant_result',
                'result_params' => ['locus' => $locus, 'pct' => 50 * $factors],
            ];
        } else {
            return [
                'title_key' => 'pf_introduce_ar',
                'title_params' => ['locus' => $locus, 'gen' => 1],
                'male_key' => $expressedColorKey,
                'female_key' => 'green',
                'female_suffix_key' => 'pf_wild_type',
                'result_key' => 'pf_ar_result',
            ];
        }
    }
    
    /**
     * 変異を手に入れるときの始祖の色で、その遺伝子型どおりの色にしないもの。
     *   violet: バイオレットグリーンはダークグリーンと見分けにくいので、アクアの個体で書く
     *   pale_headed: 1因子の目標も2因子の親から始める（2因子 × 野生型の子はみな1因子）
     */
    private const FOUNDER_COLOURS = ['violet' => 'violet_aqua', 'pale_headed' => 'paleheaded_green'];

    /** 座位の変異だけを表現する色のキー。COLOR_DEFINITIONS から引く（座位や色を足しても、グリーンの親から始める計画にならない） */
    private function getAlleleColorKey(string $locus, string $genotype): string
    {
        if (isset(self::FOUNDER_COLOURS[$locus])) return self::FOUNDER_COLOURS[$locus];
        $wild = fn(string $l) => AgapornisLoci::wildAllele($l);
        // 変異アレルの数と種類。伴性のヘミ接合（inoW）はホモと同じ見た目
        $mutants = function (string $l, string $g) use ($wild): array {
            $a = AgapornisLoci::splitGenotype($l, $g) ?? [];
            if (count($a) === 1) $a = [$a[0], $a[0]];
            $a = array_values(array_diff($a, [$wild($l)]));
            sort($a);
            return $a;
        };
        // 変異のある座位が1つだけの色（座位 → 色のキー → 変異アレル）。色の表を読むのは1回だけ（目標ごとに読み直すと、画面を開くたびに0.4秒かかる）
        static $solo = null;
        if ($solo === null) foreach (AgapornisLoci::COLOR_DEFINITIONS as $key => $def) {
            $has = [];
            foreach ($def['genotype'] ?? [] as $l => $g) if ($m = $mutants($l, $g)) $has[$l] = $m;
            if (count($has) === 1) $solo[key($has)][$key] = current($has);
        }
        $want = $mutants($locus, $genotype); $near = null;
        foreach ($solo[$locus] ?? [] as $key => $has) {
            if ($has === $want) return (string)$key;
            if ($near === null && array_unique($has) === array_unique($want)) $near = (string)$key;   // 完全優性は、1因子と2因子が同じ色
        }
        if ($near === null) throw new LogicException("no colour expresses only $locus $genotype");
        return $near;
    }
    
    private function generateWarnings(array $genotype, array $colorDef): array
    {
        $warnings = [];
        
        // 目標が、世代の上限のある系統（HEALTH_RULES）を発現する色なら知らせる
        // genotypeData() は作る途中でこの計画を呼ぶので、ここでは引かない
        $rules = AgapornisLoci::HEALTH_RULES;
        $alleles = fn(string $l): array => isset($genotype[$l]) ? (AgapornisLoci::splitGenotype($l, $genotype[$l]) ?? []) : [];
        foreach (['ino' => 'pf_warning_ino', 'pallid' => 'pf_warning_ino', 'fallow' => 'pf_warning_fallow'] as $lineage => $key) {
            foreach ($rules['lineages'][$lineage]['genes'] as $l => $mutants) {
                $has = $alleles($l);
                if (array_intersect($has, $mutants) && !in_array(AgapornisLoci::wildAllele($l), $has, true)) $warnings[$key] = ['key' => $key];
            }
        }
        $warnings = array_values($warnings);

        // ダーク2因子が目標のとき: 2因子どうしの交配は避ける（羽の質の話。致死や虚弱の報告ではない。Lovebirds Compendium p.277）
        ['locus' => $doubleLocus, 'dose' => $dose] = $rules['doubleFactor'];
        if (count(array_diff($alleles($doubleLocus), [AgapornisLoci::wildAllele($doubleLocus)])) === $dose) {
            $warnings[] = ['key' => 'pf_warning_dd_pairing'];
        }
        
        $tier = $colorDef['tier'] ?? 1;
        if ($tier >= 2) {
            $warnings[] = ['key' => 'pf_warning_complex', 'params' => ['tier' => $tier]];
        }

        return $warnings;
    }

    // ========================================
    // v7.2: 人間が読める交配シナリオ生成
    // ========================================

    /**
     * 目標を作出するための具体的な交配シナリオを生成
     * 「結局どうすればいいのか」を明示する
     */
    private function generateBreedingScenario(array $genotype, array $steps, string $targetKey, ?array $plan = null): array
    {
        $requiredGenes = $this->categorizeRequiredGenes($genotype);
        $totalGenes = count($requiredGenes['autosomal']) + count($requiredGenes['slr']);

        // 単純なケース: 遺伝子が1つだけ
        if ($totalGenes === 0) {
            return $this->generateWildTypeScenario();
        }

        if ($totalGenes === 1) {
            return $this->generateSingleGeneScenario($requiredGenes, $targetKey);
        }

        $starter = $this->ownStarter($genotype, $targetKey);
        if ($starter !== null) return $this->generateDominantScenario($starter, $targetKey, $starter['partner']);

        // 複数遺伝子: 世代ごとの交配計画を生成
        return $this->generateMultiGeneScenario($requiredGenes, $targetKey, $plan);
    }

    /**
     * 始祖に使う個体が目標の色そのもので、その変異が1因子で現れるとき（バイオレットアクア）の、その遺伝子と、相手の色（目標からその変異を除いた色）。無ければ null。
     * この組なら1世代で半分が目標になる。以前は、目標の個体から始めて「約2世代が必要」と出ていた
     * @return array{locus: string, allele: string, type: string, colorKey: string, partner: string}|null
     */
    private function ownStarter(array $genotype, string $targetKey): ?array
    {
        foreach (array_merge(...array_values($this->categorizeRequiredGenes($genotype))) as $gene) {
            $alleles = AgapornisLoci::splitGenotype($gene['locus'], $gene['allele']) ?? [];
            if ($gene['colorKey'] !== $targetKey || !AgapornisLoci::isDominant($gene['type']) || !in_array(AgapornisLoci::wildAllele($gene['locus']), $alleles, true)) continue;
            foreach (AgapornisLoci::COLOR_DEFINITIONS as $key => $def) {
                $rest = $genotype; $other = $def['genotype'];
                $wild = AgapornisLoci::wildAllele($gene['locus']);
                $isWild = !isset($other[$gene['locus']]) || AgapornisLoci::splitGenotype($gene['locus'], (string)$other[$gene['locus']]) === [$wild, $wild];
                unset($rest[$gene['locus']], $other[$gene['locus']]);
                if ($isWild && $rest == $other && ($def['eye'] ?? 'black') === (AgapornisLoci::COLOR_DEFINITIONS[$targetKey]['eye'] ?? 'black')) return $gene + ['partner' => (string)$key];
            }
        }
        return null;
    }

    /**
     * 必要な遺伝子を常染色体/伴性に分類
     */
    private function categorizeRequiredGenes(array $genotype): array
    {
        $autosomal = [];
        $slr = [];

        foreach ($genotype as $locus => $allele) {
            // 野生型は除外
            if (in_array($allele, ['++', 'dd', 'vv', '+W'])) continue;

            $locusInfo = AgapornisLoci::LOCI[$locus] ?? null;
            if (!$locusInfo) continue;

            $isSexLinked = $locusInfo['sex_linked'] ?? false;
            $type = $locusInfo['type'] ?? 'AR';

            $geneInfo = [
                'locus' => $locus,
                'allele' => $allele,
                'type' => $type,
                'colorKey' => $this->getAlleleColorKey($locus, $allele),
            ];

            if ($isSexLinked) {
                $slr[] = $geneInfo;
            } else {
                $autosomal[] = $geneInfo;
            }
        }

        return ['autosomal' => $autosomal, 'slr' => $slr];
    }

    /**
     * 野生型（グリーン）のシナリオ
     */
    private function generateWildTypeScenario(): array
    {
        return [
            'totalGenerations' => 1,
            'phases' => [
                [
                    'phase' => 1,
                    'title_key' => 'pf_scenario_wildtype',
                    'description_key' => 'pf_scenario_wildtype_desc',
                    'pairings' => [
                        ['male_key' => 'green', 'female_key' => 'green', 'result_key' => 'pf_scenario_green_result']
                    ],
                ]
            ],
            'summary_key' => 'pf_scenario_wildtype_summary',
        ];
    }

    /**
     * 単一遺伝子のシナリオ
     */
    private function generateSingleGeneScenario(array $requiredGenes, string $targetKey): array
    {
        $gene = !empty($requiredGenes['autosomal'])
            ? $requiredGenes['autosomal'][0]
            : $requiredGenes['slr'][0];

        $isSLR = !empty($requiredGenes['slr']);
        $type = $gene['type'];

        if ($isSLR) {
            return $this->generateSLRScenario($gene, $targetKey);
        } elseif (AgapornisLoci::isDominant($type)) {
            return $this->generateDominantScenario($gene, $targetKey);
        } else {
            return $this->generateRecessiveScenario($gene, $targetKey);
        }
    }

    /**
     * 伴性劣性遺伝シナリオ
     */
    private function generateSLRScenario(array $gene, string $targetKey): array
    {
        return [
            'totalGenerations' => 2,
            'phases' => [
                [
                    'phase' => 1,
                    'title_key' => 'pf_scenario_slr_phase1',
                    'title_params' => ['locus' => $this->geneName($gene)],
                    'pairings' => [
                        [
                            'male_key' => 'green',
                            'male_note_key' => 'pf_any_male',
                            'female_key' => $gene['colorKey'],
                            'female_note_key' => 'pf_expressing_female',
                            'result_key' => 'pf_scenario_slr_result1',
                            'result_params' => ['locus' => $this->geneName($gene)],
                        ]
                    ],
                ],
                [
                    'phase' => 2,
                    'title_key' => 'pf_scenario_slr_phase2',
                    'title_params' => ['locus' => $this->geneName($gene)],
                    'pairings' => [
                        [
                            'male_key' => 'split_male',
                            'male_note_key' => 'pf_split_male_from_g1',
                            'female_key' => 'any_female',
                            'female_note_key' => 'pf_any_female',
                            'result_key' => 'pf_scenario_slr_result2',
                            'result_params' => ['target' => $targetKey],
                        ]
                    ],
                ],
            ],
            'summary_key' => 'pf_scenario_slr_summary',
            'summary_params' => ['target' => $targetKey],
        ];
    }

    /**
     * 優性遺伝シナリオ（Dark, Violet, Pied Dom）
     */
    private function generateDominantScenario(array $gene, string $targetKey, string $partner = 'green'): array
    {
        $isIncomplete = ($gene['type'] === 'AID');
        $needsHomozygous = in_array($gene['allele'], ['DD', 'VV', 'PiPi', 'phph']); // lint-allow:ssot-literal 2因子が目標になる遺伝子型の照合

        if ($needsHomozygous) {
            // 2因子（DD など）が目標: 1因子どうしを交配して 25% の2因子を得る（1世代）。
            // 交配に使うのは1因子の個体なので、色は1因子の色（ダークならダークグリーン）で示す。以前は目標の色（オリーブ）で示していて、
            // 「オリーブ × オリーブ」（2因子どうし）を勧めているように読めた。出典は2因子どうしの交配を避け、1因子どうしで2因子を作るよう勧める
            // （Van den Abeele 2016, Lovebirds Compendium p.277）。
            // 1因子の色: 目標の色の定義と、この座位だけが「野生型アレル1つ＋変異アレル1つ」に変わった色の定義を探す
            // 他の座位は「目標の色」と同じものを探す（以前は親の色 $gene['colorKey'] と比べていて、DF バイオレットグリーンの目標に
            // バイオレットアクアどうし（子はみなアクア系で目標は 0%）を勧めていた）
            $targetDef = AgapornisLoci::COLOR_DEFINITIONS[$targetKey]['genotype'] ?? [];
            $wild = AgapornisLoci::wildAllele($gene['locus']);
            $sfKey = 'sf_individual';   // 1因子の色が定義に無いときは「SF 個体」とだけ示す
            foreach (AgapornisLoci::COLOR_DEFINITIONS as $key => $def) {
                $g = $def['genotype'];
                $alleles = AgapornisLoci::splitGenotype($gene['locus'], (string)($g[$gene['locus']] ?? '')) ?? [];
                $rest = $g; $restTarget = $targetDef;
                unset($rest[$gene['locus']], $restTarget[$gene['locus']]);
                if (count($alleles) === 2 && count(array_keys($alleles, $wild, true)) === 1 && $rest == $restTarget) { $sfKey = (string)$key; break; }
            }
            return [
                'totalGenerations' => 1,
                'phases' => [
                    [
                        'phase' => 1,
                        'title_key' => 'pf_scenario_dom_phase1',
                        'title_params' => ['locus' => $this->geneName($gene)],
                        'pairings' => [
                            [
                                'male_key' => $sfKey,
                                'male_note_key' => $isIncomplete ? 'pf_sf_individual' : 'pf_expressing',
                                'female_key' => $sfKey,
                                'female_note_key' => $isIncomplete ? 'pf_sf_individual' : 'pf_expressing',
                                'result_key' => 'pf_scenario_dom_result1',
                                'result_params' => ['locus' => $this->geneName($gene)],
                            ]
                        ],
                    ],
                ],
                'summary_key' => 'pf_scenario_dom_summary',
                'summary_params' => ['target' => $targetKey],
            ];
        } else {
            // Dd/Vvでよい場合: 1世代。始祖が2因子（ペールヘッド）なら、野生型との子はみな1因子
            $starter = AgapornisLoci::splitGenotype($gene['locus'], AgapornisLoci::COLOR_DEFINITIONS[$gene['colorKey']]['genotype'][$gene['locus']]);
            $factors = count(array_diff($starter, [AgapornisLoci::wildAllele($gene['locus'])]));
            return [
                'totalGenerations' => 1,
                'phases' => [
                    [
                        'phase' => 1,
                        'title_key' => 'pf_scenario_simple',
                        'pairings' => [
                            [
                                'male_key' => $gene['colorKey'],
                                'female_key' => $partner,
                                'result_key' => 'pf_scenario_simple_result',
                                'result_params' => ['target' => $targetKey, 'prob' => (string)(50 * $factors)],
                            ]
                        ],
                    ],
                ],
                'summary_key' => 'pf_scenario_simple_summary',
                'summary_params' => ['target' => $targetKey],
            ];
        }
    }

    /**
     * 計画の組に、見た目だけでは決まらない親の注意を付ける。グリーン系のダーク1因子の色（ダークグリーンなど）は、バイオレット1因子の色と
     * ほとんど同じに見える（Compendium pp.554–555。AgapornisLoci::VIOLET_LOOKALIKES）。計画の確率は「色名どおりの遺伝子型の親」での値で、
     * 見た目で選んだ親がもう一方の遺伝子型なら目標は出ない（ダークグリーン × グリーンは、親が Dd なら目標 50%、dd・Vv なら 0%。
     * 交配計算に羽色だけで入れると2通りの平均の 25% になり、計画の 50% と食い違って見えていた）。
     * 組ごとに cautions = [[key, params(bird: 色のキー, value: 色名どおり, to: もう一方)], ...] を足す。親の色が紛れなければ何も足さない。
     */
    private function addLookalikeCautions(array $scenario): array
    {
        foreach ($scenario['phases'] ?? [] as $pi => $phase) {
            foreach ($phase['pairings'] ?? [] as $qi => $pairing) {
                $cautions = [];
                foreach (array_unique(array_filter([$pairing['male_key'] ?? null, $pairing['female_key'] ?? null], 'is_string')) as $colour) {
                    $look = AgapornisLoci::colourLookalike($colour);
                    if ($look === null) continue;
                    $cautions[] = ['key' => 'pf_caution_lookalike', 'params' => ['bird' => $colour,
                        'value' => implode(' ', $look[0]), 'to' => implode(' ', $look[1])]];
                }
                if ($cautions) $scenario['phases'][$pi]['pairings'][$qi]['cautions'] = array_merge($pairing['cautions'] ?? [], $cautions);
            }
        }
        return $scenario;
    }

    /**
     * 検算した鎖（交配ごとの親）を、人に見せる形で読む。前の世代の子を親に使う交配ごとに:
     *   parents: 使う子（性別 → genes: 目標のうち持つ変異と遺伝子型、alleles: 座位 → アレル、share: その性別の子のうちの割合、alike: 見た目が同じ子のうちの割合）
     *   early: 前の世代の交配から、もう目標の色が出る確率
     * @return array [交配の番号（0 から）=> ['parents' => ..., 'early' => ...]]
     */
    private function describeChain(array $trace, string $targetKey): array
    {
        $calc = new GeneticsCalculator();
        $target = AgapornisLoci::COLOR_DEFINITIONS[$targetKey]['genotype'];
        $out = [];
        for ($i = 1; $i < count($trace); $i++) {
            $brood = $this->simulateCross($trace[$i - 1]['male'], $trace[$i - 1]['female']);
            $parents = [];
            foreach (['male', 'female'] as $sex) {
                $looks = []; $mine = null;
                foreach ($brood['genotype'] as $row) {
                    if ($row['sex'] !== $sex) continue;
                    $g = $calc->convertToGenotypeArrayV7($row['genotype'], $sex);
                    // ダーク1因子とバイオレット1因子のグリーンなど、紛れる見た目は同じ見た目に数える
                    foreach ($g as $l => $v) $g[$l] = AgapornisLoci::canonicalGenotype($l, (string)$v) ?? (string)$v;
                    $twin = AgapornisLoci::violetTwin($g);
                    $look = AgapornisLoci::resolveColor($twin !== null && !$twin[1] ? $twin[0] + $g : $g)['ja'] ?? '';
                    $looks[$look] = ($looks[$look] ?? 0) + $row['probability'];
                    if ($this->offspringAsParent($row['genotype'], $sex) === $trace[$i][$sex]) $mine = [$g, $look, $row['probability']];
                }
                if ($mine === null) continue;   // 新しく入れる個体（前の世代の子ではない）
                [$g, $look, $p] = $mine;
                $genes = []; $alleles = [];
                foreach ($target as $locus => $want) {
                    $value = AgapornisLoci::canonicalGenotype($locus, (string)$g[$locus]) ?? (string)$g[$locus];
                    $alleles[$locus] = AgapornisLoci::splitGenotype($locus, $value) ?? [];
                    $need = array_diff(AgapornisLoci::splitGenotype($locus, (string)$want) ?? [], [AgapornisLoci::wildAllele($locus)]);
                    if (array_intersect($need, $alleles[$locus])) $genes[] = strtoupper($locus) . ' ' . $value;
                }
                $parents[$sex] = ['genes' => $genes, 'alleles' => $alleles, 'alike' => $p / $looks[$look]];
            }
            $out[$i] = ['parents' => $parents, 'early' => array_sum(array_map(fn($row) => $row['colorKey'] === $targetKey ? $row['probability'] : 0.0, $brood['phenotype']))];
        }
        return $out;
    }

    /**
     * 計画の組に、検算で使った親を書く: 持つ変異（最後の組は「全部」と書かず、オス・メスのそれぞれ）、見た目が同じ子のうち何%がその遺伝子型か、
     * 途中の組からもう目標が出ること。以前は、最後の組を「全必要遺伝子を保有」と書きながら、確率は別の遺伝子型の親で計算していた
     */
    private function nameCarriers(array $scenario, array $told): array
    {
        $percent = fn(float $p) => GeneticsCalculator::displayPercent(100 * $p);
        foreach ($told as $i => $row) {
            if ($i === count($told)) unset($scenario['phases'][$i]['description_key'], $scenario['phases'][$i]['description_params']);   // 「全ての遺伝子を持つ個体同士」とは限らない
            $pairing = &$scenario['phases'][$i]['pairings'][0];
            $shares = [];
            foreach ($row['parents'] as $sex => $p) {
                $pairing[$sex . '_note_key'] = 'pf_carrying_genes';
                $pairing[$sex . '_note_params'] = ['genes' => implode(' + ', $p['genes'])];
                if ($i === count($told)) $pairing[$sex . '_key'] = 'prev_gen_carrier';
                if ($p['alike'] < 1 - 1e-9) $shares[] = ($sex === 'male' ? '♂' : '♀') . ' ' . $percent($p['alike']) . '%';
            }
            if ($shares) $pairing['cautions'][] = ['key' => 'pf_caution_alike', 'params' => ['shares' => implode(' / ', $shares)]];
            unset($pairing);
            if ($row['early'] > 0) $scenario['phases'][$i - 1]['pairings'][0]['cautions'][] = ['key' => 'pf_note_early', 'params' => ['p' => $percent($row['early'])], 'info' => true];
        }
        return $scenario;
    }

    /**
     * 最後の世代の組に付ける注意。
     *   兄妹: 手順どおりに1つの系統だけで進めると、最後は全兄弟の交配になる（F は血縁の計算から。健康評価では繁殖禁止）
     *   2つの違う変異アレルを要る座位（シーグリーン）: 前の世代の子は、どちらか1つだけを持つ。同じ側どうしの組からは目標が出ず、見た目では見分けられない
     */
    private function addFinalCautions(array $scenario, array $genotype, ?array $told = null): array
    {
        if (!isset($scenario['lineage_advice_key'])) return $scenario;
        $notes = [];
        // 検算で選んだ最後の組の親が、その座位で持つアレル。どちらかが2種類とも持つ（目標と同じ見た目の）組では、別々の系統の注意は当たらない
        $last = $told === null ? null : end($told)['parents'];
        $both = fn(string $locus): bool => $last !== null && (bool)array_filter($last, fn($p) => count(array_diff($p['alleles'][$locus], [AgapornisLoci::wildAllele($locus)])) > 1);
        foreach ($genotype as $locus => $value) {
            if (!isset(AgapornisLoci::LOCI[$locus]) || !empty(AgapornisLoci::LOCI[$locus]['sex_linked'])) continue;
            $alleles = AgapornisLoci::splitGenotype($locus, (string)$value) ?? [];
            if (count($alleles) !== 2 || $alleles[0] === $alleles[1] || in_array(AgapornisLoci::wildAllele($locus), $alleles, true) || $both($locus)) continue;
            $colour = fn(string $x) => $this->getAlleleColorKey($locus, $x . $x);
            $notes[] = ['key' => 'pf_caution_two_alleles', 'params' => ['a' => $alleles[0], 'b' => $alleles[1], 'color_a' => $colour($alleles[0]), 'color_b' => $colour($alleles[1])]];
        }
        static $f = null;   // どの道でも同じ値（ページを作るたびに数百回呼ばれるので、1度だけ計算する）
        $f ??= (new PairEvaluator([]))->offspringInbreeding(['(sire)', '(dam)'], ['(sire)', '(dam)']);   // 血縁の無い両親の、兄妹どうしの子
        $notes[] = ['key' => 'pf_caution_siblings', 'params' => ['f' => (string)round(100 * $f, 2)]];
        $last = count($scenario['phases']) - 1;
        foreach ($scenario['phases'][$last]['pairings'] as $qi => $pairing) $scenario['phases'][$last]['pairings'][$qi]['cautions'] = array_merge($pairing['cautions'] ?? [], $notes);
        return $scenario;
    }

    /**
     * 常染色体劣性遺伝シナリオ
     */
    private function generateRecessiveScenario(array $gene, string $targetKey): array
    {
        // 目標が2つの違う変異アレルの組（シーグリーン tq/aq）なら、それぞれのホモの個体どうしで子はみな目標になる（1世代）。
        // 以前は「目標 × 野生型 → スプリットどうし 25%」としていたが、その子は +tq と +aq が半々で見分けられず、同じ側どうしの組では 0%
        $alleles = AgapornisLoci::splitGenotype($gene['locus'], $gene['allele']) ?? [];
        $wild = AgapornisLoci::wildAllele($gene['locus']);
        if (count($alleles) === 2 && $alleles[0] !== $alleles[1] && !in_array($wild, $alleles, true)) {
            [$a, $b] = $alleles;
            // ホモの表記はアレル名を2つ並べた形（LOCI の正規の表記）
            $homo = fn(string $x) => $this->getAlleleColorKey($gene['locus'], $x . $x);
            return [
                'totalGenerations' => 1,
                'phases' => [[
                    'phase' => 1,
                    'title_key' => 'pf_scenario_simple',
                    'pairings' => [[
                        'male_key' => $homo($a),
                        'female_key' => $homo($b),
                        'result_key' => 'pf_scenario_simple_result',
                        'result_params' => ['target' => $targetKey, 'prob' => '100'],
                    ]],
                ]],
                'summary_key' => 'pf_scenario_simple_summary',
                'summary_params' => ['target' => $targetKey],
            ];
        }
        return [
            'totalGenerations' => 2,
            'phases' => [
                [
                    'phase' => 1,
                    'title_key' => 'pf_scenario_ar_phase1',
                    'title_params' => ['locus' => $this->geneName($gene)],
                    'pairings' => [
                        [
                            'male_key' => $gene['colorKey'],
                            'male_note_key' => 'pf_expressing',
                            'female_key' => 'green',
                            'female_note_key' => 'pf_wildtype',
                            'result_key' => 'pf_scenario_ar_result1',
                            'result_params' => ['locus' => $this->geneName($gene)],
                        ]
                    ],
                ],
                [
                    'phase' => 2,
                    'title_key' => 'pf_scenario_ar_phase2',
                    'title_params' => ['locus' => $this->geneName($gene)],
                    'pairings' => [
                        [
                            'male_key' => 'split_from_g1',
                            'female_key' => 'split_from_g1',
                            'result_key' => 'pf_scenario_ar_result2',
                            'result_params' => ['target' => $targetKey],
                        ]
                    ],
                ],
            ],
            'summary_key' => 'pf_scenario_ar_summary',
            'summary_params' => ['target' => $targetKey],
            'lineage_advice_key' => 'pf_lineage_advice',   // 2世代目のスプリットどうしが兄弟にならないように
        ];
    }

    /** 計画に書く遺伝子の名前（座位名）。INO 座位のパリッドは、ルチノーと取り違えないよう PALLID と書く */
    private function geneName(array $gene): string
    {
        $value = (string)(AgapornisLoci::COLOR_DEFINITIONS[$gene['colorKey']]['genotype'][$gene['locus']] ?? '');
        return strpos($value, 'pld') !== false ? 'PALLID' : strtoupper($gene['locus']);
    }

    /**
     * 遺伝子/カラーキーの市場入手性を取得
     *
     * @param string $locus 座位名
     * @param string $colorKey カラーキー
     * @return string 'easy', 'normal', 'difficult'。市場の表に無い変異は 'unknown'（以前は 'easy' とし、資料が無いことが画面に出なかった）
     */
    private function getGeneAvailability(string $locus, string $colorKey): string
    {
        $avail = AgapornisLoci::MARKET_AVAILABILITY;

        // 座位別の特殊処理
        switch ($locus) {
            case 'parblue':
                // アクア、ターコイズ、シーグリーンを区別
                if (strpos($colorKey, 'seagreen') !== false) {
                    return $avail['parblue_sg'] ?? 'unknown';
                } elseif (strpos($colorKey, 'turquoise') !== false) {
                    return $avail['parblue_tq'] ?? 'unknown';
                } else {
                    return $avail['parblue_aq'] ?? 'unknown';
                }

            case 'dark':
                // SF(Dd)とDF(DD)を区別
                $genotype = AgapornisLoci::COLOR_DEFINITIONS[$colorKey]['genotype'] ?? [];
                $darkVal = $genotype['dark'] ?? 'dd';
                if ($darkVal === 'DD') {
                    return $avail['dark_df'] ?? 'unknown';
                } elseif ($darkVal === 'Dd') {
                    return $avail['dark_sf'] ?? 'unknown';
                }
                return 'unknown';

            case 'ino':
                // INO座位: pallid(pld)と lutino(ino)を区別
                $genotype = AgapornisLoci::COLOR_DEFINITIONS[$colorKey]['genotype'] ?? [];
                $inoVal = $genotype['ino'] ?? '++';
                if (strpos($inoVal, 'pld') !== false) {
                    return $avail['pallid'] ?? 'unknown';
                }
                return $avail['ino'] ?? 'unknown';

            default:
                // 直接マッピング
                return $avail[$locus] ?? 'unknown';
        }
    }

    /**
     * 複数遺伝子シナリオ（メイン）
     */
    private function generateMultiGeneScenario(array $requiredGenes, string $targetKey, ?array $plan = null): array
    {
        $autosomal = $requiredGenes['autosomal'];
        $slr = $requiredGenes['slr'];
        $allGenes = array_merge($autosomal, $slr);
        $totalGenes = count($allGenes);
        // 検算で選んだ割り当てがあれば、変異を足す順番と雌雄をそれに合わせる（無ければ従来の固定順: 常染色体 → 伴性、1つ目がオス）
        $sexPlan = array_fill(0, max(1, $totalGenes - 1), 'male');
        if ($plan !== null) {
            $byLocus = array_column($allGenes, null, 'locus');
            $allGenes = array_map(fn($l) => $byLocus[$l], $plan['order']);
            $sexPlan = $plan['sexPlan'];
        }

        $geneList = [];
        $colorKeys = [];
        $availabilities = [];
        foreach ($allGenes as $g) {
            $geneList[] = $this->geneName($g);
            $colorKeys[] = $g['colorKey'];
            $availabilities[] = $this->getGeneAvailability($g['locus'], $g['colorKey']);
        }

        $phases = [];
        $currentPhase = 1;

        // ============================================
        // 現実的なシナリオ: 市場から発現個体を入手して交配
        // グリーンから始めるのではなく、発現個体同士を直接交配
        // ============================================

        // フェーズ1: 最初の2つの遺伝子を持つ発現個体同士を交配
        $pairing1 = [
            'purpose_key' => 'pf_cross_expressing',
            'male_key' => $colorKeys[0],
            'male_note_key' => 'pf_expressing_trait',
            'male_note_params' => ['gene' => $geneList[0]],
            'male_availability' => $availabilities[0],
            'female_key' => $colorKeys[1],
            'female_note_key' => 'pf_expressing_trait',
            'female_note_params' => ['gene' => $geneList[1]],
            'female_availability' => $availabilities[1],
            'result_key' => 'pf_offspring_carry_both',
            'result_params' => ['gene1' => $geneList[0], 'gene2' => $geneList[1]],
        ];
        if ($sexPlan[0] === 'female') $pairing1 = $this->swapPairingSexes($pairing1);
        $phases[] = [
            'phase' => $currentPhase,
            'title_key' => 'pf_phase_n_combine_direct',
            'title_params' => ['n' => $currentPhase],
            'description_key' => 'pf_acquire_and_cross_desc',
            'description_params' => ['gene1' => $geneList[0], 'gene2' => $geneList[1]],
            'pairings' => [$pairing1],
        ];
        $currentPhase++;

        // フェーズ2〜: 追加の遺伝子を順次組み合わせ
        for ($i = 2; $i < $totalGenes; $i++) {
            $previousGenes = array_slice($geneList, 0, $i);
            $nextGene = $geneList[$i];
            $nextColorKey = $colorKeys[$i];
            $nextAvailability = $availabilities[$i];

            $pairingN = [
                'purpose_key' => 'pf_add_gene_to_line',
                'purpose_params' => ['gene' => $nextGene],
                'male_key' => 'prev_gen_carrier',
                'male_note_key' => 'pf_carrying_genes',
                'male_note_params' => ['genes' => implode('+', $previousGenes)],
                'female_key' => $nextColorKey,
                'female_note_key' => 'pf_expressing_trait',
                'female_note_params' => ['gene' => $nextGene],
                'female_availability' => $nextAvailability,
                'result_key' => 'pf_some_carry_genes',
                'result_params' => ['genes' => implode('+', array_slice($geneList, 0, $i + 1))],
            ];
            if (($sexPlan[$i - 1] ?? 'male') === 'female') $pairingN = $this->swapPairingSexes($pairingN);
            $phases[] = [
                'phase' => $currentPhase,
                'title_key' => 'pf_phase_n_add_gene',
                'title_params' => ['n' => $currentPhase, 'gene' => $nextGene],
                'description_key' => 'pf_add_expressing_desc',
                'description_params' => ['gene' => $nextGene],
                'pairings' => [$pairingN],
            ];
            $currentPhase++;
        }

        // 最終フェーズ: ホモ化・作出
        $phases[] = [
            'phase' => $currentPhase,
            'title_key' => 'pf_phase_n_final',
            'title_params' => ['n' => $currentPhase],
            'description_key' => 'pf_phase_final_desc',
            'description_params' => ['target' => $targetKey],
            'pairings' => [
                [
                    'purpose_key' => 'pf_final_cross',
                    'male_key' => 'multi_carrier',
                    'male_note_key' => 'pf_all_required_genes',
                    'female_key' => 'multi_carrier_or_expressing',
                    'result_key' => 'pf_final_result',
                    'result_params' => ['target' => $targetKey],
                ]
            ],
            'final_note_key' => 'pf_final_note',
            'final_note_params' => ['target' => $targetKey],
        ];

        // Generations = number of phases
        $totalGenerations = count($phases);

        // Collect warnings for difficult-to-obtain foundation birds
        $difficultBirds = [];
        $normalBirds = [];
        $unknownBirds = [];
        for ($i = 0; $i < count($colorKeys); $i++) {
            if ($availabilities[$i] === 'difficult') {
                $difficultBirds[] = ['colorKey' => $colorKeys[$i], 'gene' => $geneList[$i]];
            } elseif ($availabilities[$i] === 'normal') {
                $normalBirds[] = ['colorKey' => $colorKeys[$i], 'gene' => $geneList[$i]];
            } elseif ($availabilities[$i] === 'unknown') {
                $unknownBirds[] = ['colorKey' => $colorKeys[$i], 'gene' => $geneList[$i]];
            }
        }

        return [
            'totalGenerations' => $totalGenerations,
            'requiredGenes' => $geneList,
            'phases' => $phases,
            'availability' => [
                'difficult' => $difficultBirds,
                'normal' => $normalBirds,
                'unknown' => $unknownBirds,
            ],
            'summary_key' => 'pf_scenario_multi_summary',
            'summary_params' => [
                'target' => $targetKey,
                'gens' => $totalGenerations,
                'genes' => implode(', ', $geneList),
            ],
            'lineage_advice_key' => 'pf_lineage_advice',
        ];
    }

    /** 交配の表示で、オス側とメス側の個体を入れ替える */
    private function swapPairingSexes(array $pairing): array
    {
        $out = $pairing;
        foreach (['key', 'note_key', 'note_params', 'availability', 'suffix_key'] as $f) {
            unset($out['male_' . $f], $out['female_' . $f]);
            if (array_key_exists('male_' . $f, $pairing)) $out['female_' . $f] = $pairing['male_' . $f];
            if (array_key_exists('female_' . $f, $pairing)) $out['male_' . $f] = $pairing['female_' . $f];
        }
        return $out;
    }

    // ========================================
    // 計画の検算（実際の交配計算で再現する）
    // ========================================

    private array $crossCache = [];

    /** 交配を実際に計算する（GeneticsCalculator。同じ組は使い回す） */
    private function simulateCross(array $male, array $female): array
    {
        $input = ['no_filter' => 1];
        foreach (['f' => $male, 'm' => $female] as $side => $bird) {
            foreach ($bird as $k => $v) $input[$side . '_' . $k] = $v;
        }
        $key = md5(json_encode($input));
        if (!isset($this->crossCache[$key])) {
            $this->crossCache[$key] = (new GeneticsCalculator())->calculateOffspring($input);
        }
        return $this->crossCache[$key];
    }

    /** 色の定義どおりの個体（その変異だけを表現する入手個体）を、交配計算の入力にする */
    private function foundationBird(string $colorKey, string $sex): array
    {
        $bird = [];
        foreach (AgapornisLoci::genotypeData()['byColor'][$colorKey][$sex] as $locus => $g) {
            $bird[GeneticsCalculator::LOCUS_FIELDS[$locus]] = $g;
        }
        return $bird;
    }

    /** 交配結果の子（内部表記の遺伝子型）を、次の交配の親の入力にする。連鎖する組は相ごと（ハプロタイプで）引き継ぐ */
    private function offspringAsParent(array $geno, string $sex): array
    {
        $bird = [];
        $z = explode('/', $geno['Z_linked']);
        $bird['Z_linked'] = ['Z1' => GametesGenerator::keyToHaplotype($z[0]), 'Z2' => $sex === 'female' ? null : GametesGenerator::keyToHaplotype($z[1])];
        $a = explode('/', $geno['autosomal_1']);
        $bird['autosomal_1'] = ['chr1' => GametesGenerator::keyToHaplotype($a[0]), 'chr2' => GametesGenerator::keyToHaplotype($a[1])];
        foreach (AgapornisLoci::INDEPENDENT_LOCI as $locus) {
            $f = GeneticsCalculator::LOCUS_FIELDS[$locus];
            $bird[$f] = str_replace('/', '', $geno[$f]);
        }
        return $bird;
    }

    /**
     * 子を、目標の変異アレルを多く持つ順（同点なら出やすい順）に性別ごとに並べる。[性別 => [[geno, share（性別内の割合）, score], ...]]
     */
    private function rankCarriers(array $result, array $targetGenotype): array
    {
        $loci = AgapornisLoci::genotypeData()['loci'];
        $calc = new GeneticsCalculator();
        $best = ['male' => [], 'female' => []];
        foreach ($result['genotype'] as $row) {
            $sex = $row['sex'];
            $g = $calc->convertToGenotypeArrayV7($row['genotype'], $sex);
            $score = 0;
            foreach ($targetGenotype as $locus => $want) {
                $wild = AgapornisLoci::wildAllele($locus);
                $need = array_values(array_filter($loci[$locus]['genotypes'][$want]['alleles'], fn($a) => $a !== $wild));
                $have = AgapornisLoci::splitGenotype($locus, AgapornisLoci::canonicalGenotype($locus, $g[$locus])) ?? [];
                foreach ($need as $a) {
                    $i = array_search($a, $have, true);
                    if ($i !== false) { $score++; unset($have[$i]); }
                }
            }
            $best[$sex][] = ['geno' => $row['genotype'], 'share' => $row['probability'] / 0.5, 'score' => $score];
        }
        foreach ($best as &$list) {
            usort($list, fn($a, $b) => [$b['score'], $b['share']] <=> [$a['score'], $a['share']]);
        }
        unset($list);
        return $best;
    }

    /** 性別ごとの最良の保因個体（rankCarriers の先頭） */
    private function bestCarriers(array $result, array $targetGenotype): array
    {
        $ranked = $this->rankCarriers($result, $targetGenotype);
        return ['male' => $ranked['male'][0], 'female' => $ranked['female'][0]];
    }

    /**
     * 逐次の鎖を1本、実際の交配計算で再現する。
     * $genes は変異を足す順（[locus, colorKey] の並び）。$sexPlan[0] は1回目の交配で $genes[0] の発現個体の性別、
     * $sexPlan[i-1]（i ≥ 2）は i 回目の交配に使う「前の世代の保因個体」の性別。
     * 最後に、最終世代のオスとメスの最良の保因個体どうしを交配し、目標の色が出る確率を数える。
     */
    private function simulateChain(array $genes, array $sexPlan, string $targetKey): array
    {
        $target = AgapornisLoci::COLOR_DEFINITIONS[$targetKey]['genotype'];
        $other = fn(string $sex) => $sex === 'male' ? 'female' : 'male';
        $steps = [];
        $pair = $sexPlan[0] === 'male'
            ? [$this->foundationBird($genes[0]['colorKey'], 'male'), $this->foundationBird($genes[1]['colorKey'], 'female')]
            : [$this->foundationBird($genes[1]['colorKey'], 'male'), $this->foundationBird($genes[0]['colorKey'], 'female')];
        $trace = [['male' => $pair[0], 'female' => $pair[1]]];   // 交配ごとの親（交配計算の入力のまま）。独立検算（scripts/ref-check）が同じ交配を計算し直す
        $last = $this->simulateCross($pair[0], $pair[1]);
        $carriers = $this->bestCarriers($last, $target);
        $steps[] = ['male' => round($carriers['male']['share'], 6), 'female' => round($carriers['female']['share'], 6)];
        for ($i = 2; $i < count($genes); $i++) {
            $sex = $sexPlan[$i - 1];
            $carrier = $this->offspringAsParent($carriers[$sex]['geno'], $sex);
            $founder = $this->foundationBird($genes[$i]['colorKey'], $other($sex));
            $trace[] = $sex === 'male' ? ['male' => $carrier, 'female' => $founder] : ['male' => $founder, 'female' => $carrier];
            $last = $sex === 'male' ? $this->simulateCross($carrier, $founder) : $this->simulateCross($founder, $carrier);
            $carriers = $this->bestCarriers($last, $target);
            $steps[] = ['male' => round($carriers['male']['share'], 6), 'female' => round($carriers['female']['share'], 6)];
        }
        // 最終交配: 最終世代のオス・メスそれぞれ上位3通りの保因個体の組（最大9組）を計算し、目標が最も出やすい組を選ぶ
        // （tqaq のように2種類のアレルが要る目標では、同じ遺伝子型どうしより、別のアレルを持つ兄妹の組が要る）
        $ranked = $this->rankCarriers($last, $target);
        $bestFinal = null;
        foreach (array_slice($ranked['male'], 0, 3) as $m) {
            foreach (array_slice($ranked['female'], 0, 3) as $f) {
                $finalPair = ['male' => $this->offspringAsParent($m['geno'], 'male'), 'female' => $this->offspringAsParent($f['geno'], 'female')];
                $final = $this->simulateCross($finalPair['male'], $finalPair['female']);
                $p = ['male' => 0.0, 'female' => 0.0];
                foreach ($final['phenotype'] as $row) {
                    if ($row['colorKey'] === $targetKey) $p[$row['sex']] += $row['probability'];
                }
                $cand = ['total' => $p['male'] + $p['female'], 'male' => $p['male'] / 0.5, 'female' => $p['female'] / 0.5,
                         'parentShare' => ['male' => round($m['share'], 6), 'female' => round($f['share'], 6)], 'pair' => $finalPair];
                if ($bestFinal === null || $cand['total'] > $bestFinal['total'] + 1e-12) $bestFinal = $cand;
            }
        }
        return [
            'order' => array_column($genes, 'locus'),
            'sexPlan' => $sexPlan,
            'generations' => count($genes),
            'carrierShare' => $steps,
            'final' => ['male' => round($bestFinal['male'], 6), 'female' => round($bestFinal['female'], 6), 'total' => round($bestFinal['total'], 6),
                        'parentShare' => $bestFinal['parentShare']],
            'trace' => array_merge($trace, [$bestFinal['pair']]),
        ];
    }

    /**
     * 変異を足す順番（全順列）と雌雄の割り当て（各交配で2通り）をすべて再現し、最終世代で目標が出る確率で比べる。
     * 変異は最大4つなので、最大 24 × 8 = 192 本。枝刈りは要らない大きさである。
     * @return array ['legacy' => 従来の固定順の鎖, 'best' => 最良の鎖, 'alternatives' => 上位3本, 'searched' => 本数, 'scope' => 探索の範囲]
     */
    private function evaluateChains(array $genes, string $targetKey): array
    {
        $n = count($genes);
        $orders = [[]];
        for ($k = 0; $k < $n; $k++) {
            $next = [];
            foreach ($orders as $o) foreach (array_keys($genes) as $i) if (!in_array($i, $o, true)) $next[] = array_merge($o, [$i]);
            $orders = $next;
        }
        $chains = [];
        foreach ($orders as $o) {
            for ($mask = 0; $mask < (1 << ($n - 1)); $mask++) {
                $sexPlan = [];
                for ($b = 0; $b < $n - 1; $b++) $sexPlan[] = (($mask >> $b) & 1) ? 'female' : 'male';
                $chains[] = $this->simulateChain(array_map(fn($i) => $genes[$i], $o), $sexPlan, $targetKey);
            }
        }
        $legacy = $chains[0];   // 入力の順（常染色体 → 伴性）で、どの交配も1つ目・保因個体がオス
        $rank = fn($c) => [$c['final']['total'], min($c['final']['male'], $c['final']['female']), array_product(array_map(fn($s) => max($s), $c['carrierShare']))];
        $sorted = $chains;
        usort($sorted, fn($a, $b) => $rank($b) <=> $rank($a));
        $best = $rank($sorted[0]) > $rank($legacy) ? $sorted[0] : $legacy;
        $seen = []; $alternatives = [];
        foreach ($sorted as $c) {
            $sig = json_encode([$c['final'], $c['carrierShare']]);
            if (isset($seen[$sig])) continue;
            $seen[$sig] = true;
            $alternatives[] = $c;
            if (count($alternatives) >= 3) break;
        }
        return [
            'model' => 'sequential_chain',
            'searched' => count($chains),
            'legacy' => $legacy,
            'best' => $best['final']['total'] > 0 ? $best : null,
            'improved' => $best['final']['total'] > $legacy['final']['total'] + 1e-9,
            'alternatives' => $alternatives,
            'scope' => ['orders' => count($orders), 'sexAssignments' => 1 << ($n - 1), 'finalCross' => 'siblings_of_last_generation'],
        ];
    }

    // ========================================
    // v7.0: 連鎖遺伝分析
    // ========================================

    /**
     * 目標表現型の連鎖座位要件を分析
     */
    private function analyzeLinkageRequirements(array $genotype): array
    {
        $zLinked = $this->analyzeZLinkedRequirements($genotype);
        $autosomal1 = $this->analyzeAutosomal1Requirements($genotype);

        return [
            'Z_linked' => $zLinked,
            'autosomal_1' => $autosomal1,
        ];
    }

    /**
     * Z染色体連鎖座位の要件分析
     */
    private function analyzeZLinkedRequirements(array $genotype): array
    {
        $required = [];

        // cin (cinnamon)
        $cinVal = $genotype['cinnamon'] ?? '++';
        if (in_array($cinVal, ['cincin', 'cinW', '+cin'])) {
            $required['cinnamon'] = 'cin';
        }

        // ino (ino/pld)
        $inoVal = $genotype['ino'] ?? '++';
        if (in_array($inoVal, ['inoino', 'inoW', '+ino'])) {
            $required['ino'] = 'ino';
        } elseif (in_array($inoVal, ['pldpld', 'pldW', '+pld'])) {
            $required['ino'] = 'pld';
        }

        // opaline
        $opVal = $genotype['opaline'] ?? '++';
        if (in_array($opVal, ['opop', 'opW', '+op'])) {
            $required['opaline'] = 'op';
        }

        // 連鎖の必要性を判定
        $linkedCount = count($required);

        if ($linkedCount < 2) {
            return [
                'requiredLoci' => $required,
                'needsLinkage' => false,
                'note' => '連鎖考慮不要（単一座位のみ）',
            ];
        }

        // 組み換え率を取得
        $recombInfo = $this->getZLinkedRecombinationInfo($required);

        return [
            'requiredLoci' => $required,
            'needsLinkage' => true,
            'recombination' => $recombInfo,
            'note' => 'Cis配置個体を優先使用すると効率的',
        ];
    }

    /**
     * Z連鎖の組み換え情報を取得
     */
    private function getZLinkedRecombinationInfo(array $required): array
    {
        $info = [];
        $rates = AgapornisLoci::RECOMBINATION_RATES;

        $loci = array_keys($required);

        if (in_array('cinnamon', $loci) && in_array('ino', $loci)) {
            $info['cinnamon-ino'] = [
                'rate' => $rates['cinnamon-ino'],
                'parentalProb' => 1 - $rates['cinnamon-ino'],
                'note' => round($rates['cinnamon-ino'] * 100, 1) . '%組み換え（強い連鎖）',
            ];
        }

        if (in_array('ino', $loci) && in_array('opaline', $loci)) {
            $info['ino-opaline'] = [
                'rate' => $rates['ino-opaline'],
                'parentalProb' => 1 - $rates['ino-opaline'],
                'note' => round($rates['ino-opaline'] * 100, 1) . '%組み換え（弱い連鎖）',
            ];
        }

        if (in_array('cinnamon', $loci) && in_array('opaline', $loci)) {
            $rate = $rates['cinnamon-opaline'];
            $info['cinnamon-opaline'] = [
                'rate' => $rate,
                'parentalProb' => 1 - $rate,
                'note' => sprintf('%.1f%%組み換え（弱い連鎖。独立なら 50%%）', $rate * 100),
            ];
        }

        return $info;
    }

    /**
     * 常染色体連鎖座位の要件分析
     */
    private function analyzeAutosomal1Requirements(array $genotype): array
    {
        $required = [];

        // dark
        $darkVal = $genotype['dark'] ?? 'dd';
        if (in_array($darkVal, ['Dd', 'DD'])) {
            $required['dark'] = 'D';
        }

        // parblue
        $pbVal = $genotype['parblue'] ?? '++';
        if (in_array($pbVal, ['aqaq', '+aq'])) {
            $required['parblue'] = 'aq';
        } elseif (in_array($pbVal, ['tqtq', '+tq'])) {
            $required['parblue'] = 'tq';
        } elseif ($pbVal === 'tqaq') {
            $required['parblue'] = 'tq/aq';
        }

        $linkedCount = count($required);

        if ($linkedCount < 2) {
            return [
                'requiredLoci' => $required,
                'needsLinkage' => false,
                'note' => '連鎖考慮不要',
            ];
        }

        $rate = AgapornisLoci::RECOMBINATION_RATES['dark-parblue'];

        return [
            'requiredLoci' => $required,
            'needsLinkage' => true,
            'recombinationRate' => $rate,
            'parentalProb' => 1 - $rate,
            'note' => sprintf('dark-parblue: %.0f%%組み換え', $rate * 100),
        ];
    }
}


/**
 * GenotypeEstimator - 表現型から遺伝子型を推定
 * v6.8: SSOT準拠
 */
class GenotypeEstimator
{
    /**
     * 学術表記（血統書の遺伝子型欄）。正本はここ。JS（pedigree.js）は PEDIGREE_DATA 経由で引く。
     * 伴性メスのヘミ接合（+W, inoW など）は pedigreeData() で LOCI のアレルから生成する。
     */
    public const ACADEMIC_NOTATION = [
        // Parblue
        '++' => '+/+', '+aq' => '+/b^aq', 'aqaq' => 'b^aq/b^aq',
        '+tq' => '+/b^tq', 'tqtq' => 'b^tq/b^tq', 'tqaq' => 'b^tq/b^aq',
        // Dark
        'dd' => 'd/d', 'Dd' => 'D/d', 'DD' => 'D/D',
        // Violet
        'vv' => 'v/v', 'Vv' => 'V/v', 'VV' => 'V/V',
        // INO（オス）
        '+ino' => '+/Z^ino', 'inoino' => 'Z^ino/Z^ino',
        '+pld' => '+/Z^pld', 'pldpld' => 'Z^pld/Z^pld', 'pldino' => 'Z^pld/Z^ino',
        // Opaline（オス）
        '+op' => '+/Z^op', 'opop' => 'Z^op/Z^op',
        // Cinnamon（オス）
        '+cin' => '+/Z^cin', 'cincin' => 'Z^cin/Z^cin',
        // 常染色体
        '+flp' => '+/flp', 'flpflp' => 'flp/flp',
        '+flb' => '+/flb', 'flbflb' => 'flb/flb',
        'Pi+' => 'Pi/+', 'PiPi' => 'Pi/Pi',
        '+pi' => '+/pi', 'pipi' => 'pi/pi',
        '+dil' => '+/dil', 'dildil' => 'dil/dil',
        // Edged（正規表記 Ed。旧表記 ed も同じ表示にそろえる）
        'Ed+' => 'Ed/+', '+Ed' => 'Ed/+', 'EdEd' => 'Ed/Ed', '+ed' => 'Ed/+', 'ed+' => 'Ed/+', 'eded' => 'Ed/Ed',
        '+of' => '+/of', 'ofof' => 'of/of',
        '+ph' => '+/ph', 'phph' => 'ph/ph',
    ];

    /**
     * 血統書（pedigree.js）が使う表（index.php が PEDIGREE_DATA として注入）。座位ごとの遺伝子型と確度は BirdRecord が個体ごとに答える
     *
     * - loci:       座位の順序
     * - sexLinked:  伴性座位
     * - academic:   遺伝子型 → 学術表記（伴性メスのヘミ接合を含む）
     * - symbols:    学術表記の変異アレルの記号 → 名前（紙面の「記号の読み方」）。wild は野生型の記号
     */
    public static function pedigreeData(): array
    {
        $sexLinked = [];
        $academic = self::ACADEMIC_NOTATION;
        $symbols = []; $names = [AgapornisLoci::notation(true), AgapornisLoci::notation(false)];
        foreach ($names[0]['alleles'] as $a => $name) $symbols[explode('/', $academic[$a . $a])[0]] = ['ja' => $name, 'en' => $names[1]['alleles'][$a]];
        foreach (AgapornisLoci::LOCI as $key => $config) {
            if (empty($config['sex_linked'])) continue;
            $sexLinked[] = $key;
            foreach (array_keys($config['alleles']) as $a) $academic[$a . 'W'] = $a === AgapornisLoci::wildAllele($key) ? $a . '/W' : 'Z^' . $a . '/W';
        }
        return ['loci' => array_keys(AgapornisLoci::LOCI), 'sexLinked' => $sexLinked, 'academic' => $academic, 'symbols' => $symbols, 'wild' => $names[0]['wild']];
    }

    /**
     * 表現型から遺伝子型を推定
     */
public function estimate(string $sex, string $baseColor, string $eyeColor, string $darkFactor, bool $isJa = true): array
    {
        // COLOR_DEFINITIONSから色定義を取得
        $colorDef = AgapornisLoci::COLOR_DEFINITIONS[$baseColor] ?? null;
        
        if (!$colorDef) {
            return ['error' => 'Unsupported color: ' . $baseColor];
        }
        
        $genotype = $colorDef['genotype'] ?? [];
        $isFemale = ($sex === 'female');
        
        // ダークファクター適用（画面からは小文字 sf/df、旧呼び出しは大文字 SF/DF）
        // 判断できない（INO 系で濃さ未入力）ときは dark を未設定のままにし、確信度 0 にする
        $dark = AgapornisLoci::resolveDarkGenotype(['baseColor' => $baseColor, 'darkness' => $darkFactor]);
        if ($dark !== null) {
            $genotype['dark'] = $dark;
        } else {
            unset($genotype['dark']);
        }
        
        // 伴性遺伝子のヘミ接合変換（メスの場合）
        if ($isFemale) {
            foreach ($genotype as $locus => $val) {
                if (empty(AgapornisLoci::LOCI[$locus]['sex_linked'])) continue;
                $alleles = AgapornisLoci::splitGenotype($locus, $val);   // ホモの表記 → ヘミ接合（アレルは座位の表から読む）
                if (count($alleles) === 2 && $alleles[0] === $alleles[1]) $genotype[$locus] = $alleles[0] . 'W';
            }
        }
        
        // 結果をフォーマット
        $results = [];
        $eumelanin = AgapornisLoci::eumelaninCombination($genotype);
        foreach (AgapornisLoci::LOCI as $locusKey => $config) {
            $locusName = $isJa ? ($config['name']['ja'] ?? $locusKey) : ($config['name']['en'] ?? $locusKey);
            $isSexLinked = $config['sex_linked'] ?? false;
            
            $genoValue = $genotype[$locusKey] ?? null;
            
            if ($genoValue === null) {
                // 野生型（ダーク dd・バイオレット vv も LOCI の野生型アレルから作る）
                $wild = AgapornisLoci::wildAllele($locusKey) ?? '+';
                $genoValue = ($isSexLinked && $isFemale) ? $wild . 'W' : $wild . $wild;
            }
            [$confidence, $isConfirmed, $alternatives] = $this->phenotypeConfidence($locusKey, $config, $genoValue, $isSexLinked, $isFemale, $genotype);
            // 「ただのグリーン」の見た目の個体は、バイオレットを持たない（AgapornisLoci::looksPlainGreen。家族推定の observation と同じ規則）
            if ($locusKey === 'violet' && AgapornisLoci::looksPlainGreen(['baseColor' => $baseColor, 'darkness' => $darkFactor])) {
                [$confidence, $isConfirmed, $alternatives] = [100, true, []];
            }
            // グリーン系のダーク1因子の色は、ダークを1つ減らしバイオレットを1つ増やした個体と紛れる（濃さ欄で明示したときを除く）
            // → ダークもバイオレットも2通りのどちらか（violetLookalike）
            $lookalike = AgapornisLoci::violetLookalike(['baseColor' => $baseColor, 'darkness' => $darkFactor]);
            if ($lookalike !== null && isset($lookalike[$locusKey])) {
                [$confidence, $isConfirmed, $alternatives] = [50, false, [$genoValue, $lookalike[$locusKey]]];
            }
            // ユーメラニン変異どうしの組み合わせの色: 色名に出ている変異の座位は、見た目から決められない（色名どおりとは言い切らない）。
            // 色名に出ていないユーメラニン変異の座位は、ほかの座位と同じに読む（独立検算の参照と同じ取り決め。家族推定も同じ: observation）
            $caveat = in_array($locusKey, $eumelanin, true) ? 'eumelanin_combination' : null;
            if ($caveat !== null) [$confidence, $isConfirmed, $alternatives] = [0, false, []];

            $results[] = [
                'locusKey' => $locusKey,
                'locusName' => $locusName,
                'genotype' => $genoValue,
                'isConfirmed' => $isConfirmed,
                'confidence' => $confidence,
                'alternatives' => $alternatives,
                'isSexLinked' => $isSexLinked,
                'caveat' => $caveat ?? ($locusKey === 'cinnamon' && $isConfirmed && in_array($genotype['ino'] ?? '', AgapornisLoci::genotypeData()['colorName']['inoGenotypes'], true) ? 'ino_cinnamon' : null),
            ];
        }        
        return [
            'success' => true,
            'sex' => $sex,
            'baseColor' => $baseColor,
            'colorName' => $isJa ? ($colorDef['ja'] ?? $baseColor) : ($colorDef['en'] ?? $colorDef['albs'] ?? $baseColor),
            'eyeColor' => $colorDef['eye'] ?? $eyeColor,
            'loci' => $results,
            'eumelaninCombination' => $eumelanin,
            'splitPossibilities' => $this->calculateSplitPossibilities($genotype, $isFemale, $isJa),
        ];
    }
    
    /**
     * 表現型だけから遺伝子型をどこまで確定できるか
     *
     * 100: 確定
     *  50: 見た目が同じ2通りがある（ドミナントパイドの Pi+ と PiPi）
     *   0: 表現型からは判別できない（劣性の隠れスプリット、INO に隠された座位）
     *
     * @return array{0:int,1:bool,2:array} [確信度, 確定か, 見た目が同じ遺伝子型の候補（50 のときだけ）]
     */
    private function phenotypeConfidence(string $locusKey, array $config, string $genoValue, bool $isSexLinked, bool $isFemale, array $genotype): array
    {
        // ダーク因子が判断できない（INO 系で濃さ未入力）
        if ($locusKey === 'dark' && !isset($genotype['dark'])) return [0, false, []];

        $alleles = AgapornisLoci::splitGenotype($locusKey, $genoValue);
        if ($alleles === null) return [0, false, []];
        $type = $config['type'] ?? 'AR';

        if (AgapornisLoci::isExpressedAlleles($locusKey, $alleles)) {
            // 見た目（phenoForm）が同じ遺伝子型が複数あれば 50（優性の Pi+ / PiPi）
            $table = AgapornisLoci::genotypeData()['loci'][$locusKey]['genotypes'];
            $look = $table[AgapornisLoci::canonicalGenotype($locusKey, $genoValue)]['phenoForm'] ?? null;
            $same = array_values(array_filter(AgapornisLoci::canonicalGenotypes($locusKey)[$isFemale ? 'female' : 'male'],
                fn($g) => ($table[$g]['phenoForm'] ?? null) === $look));
            return count($same) > 1 ? [50, false, $same] : [100, true, []];
        }

        // INO に隠される座位（AgapornisLoci::lociHiddenByIno。dark は上で、濃さ欄の入力で決まる）は見た目から決められない。
        // パーブルー・オレンジフェイス・ペールヘッド・オパーリン・シナモンは INO でも見える（Compendium pp.388–391・428・441。docs/evidence.md 2d 節）
        if ($locusKey !== 'dark' && in_array($locusKey, AgapornisLoci::lociHiddenByIno($genotype), true)) return [0, false, []];

        // グリーン系のバイオレット: 「ただのグリーン」の見た目なら無い（呼び出し側が AgapornisLoci::looksPlainGreen で 100 にする）。
        // それ以外（ダークグリーンに見える色・オリーブ・濃さ欄の申告あり）は、家系推定（observation）と同じく「出ていない」とは言い切らない
        if ($locusKey === 'violet') {
            $pb = AgapornisLoci::genotypeData()['loci']['parblue']['genotypes'][AgapornisLoci::canonicalGenotype('parblue', (string)($genotype['parblue'] ?? ''))] ?? null;
            if ($pb === null || $pb['phenoForm'] === null) return [0, false, []];
            // INO の個体でバイオレットが見えるかは Compendium に記述が無い（AGASSCOM は「見えない」とする、水準 C。docs/evidence.md 2d 節）。
            // 色名に出ていなくても「無い」とは言い切らない（INO が隠す座位には入れていないので、ここで個別に扱う）
            if (AgapornisLoci::lociHiddenByIno($genotype)) return [0, false, []];
        }
        if (AgapornisLoci::isDominant($type)) return [100, true, []];   // 優性が出ていない → 野生型で確定
        if ($isSexLinked && $isFemale) return [100, true, []];             // メスはヘミ接合なので隠れキャリアがいない
        return [0, false, []];                                             // 劣性のスプリットは表現型から判別できない
    }

    /**
     * スプリットの可能性を計算
     */
    private function calculateSplitPossibilities(array $genotype, bool $isFemale, bool $isJa = true): array
    {
        // 見た目に出ない劣性のアレルを隠し持てるのは、その座位で野生型アレルを2本持つ（変異が見えていない）ときだけ。
        // ホモで発現している座位（ルチノーの inoino・アクアの aqaq など）には空きの染色体が無いので、その座位のスプリットは無い。
        // 伴性の座位はオスだけ（メスはヘミ接合）。アレルは LOCI から引く（以前はエッジドを小文字の ed と書いていて、EdEd の個体にも出ていた）
        $possibilities = [];
        $noteText = $isJa ? '親の情報があれば確定可能' : 'Can be confirmed with parental info';
        foreach (AgapornisLoci::LOCI as $locus => $cfg) {
            $type = (string)($cfg['type'] ?? '');
            $sexLinked = !empty($cfg['sex_linked']);
            if ($sexLinked ? $isFemale : !in_array($type, ['AR', 'AR_MULTI'], true)) continue;
            $wild = AgapornisLoci::wildAllele($locus);
            $current = (string)($genotype[$locus] ?? AgapornisLoci::wildGenotype($locus));
            $alleles = AgapornisLoci::splitGenotype($locus, $current) ?? [];
            if (!$alleles || count(array_filter($alleles, fn($a) => $a !== $wild)) > 0) continue;
            $locusName = $isJa ? ($cfg['name']['ja'] ?? $locus) : ($cfg['name']['en'] ?? $locus);
            foreach (array_keys($cfg['alleles']) as $allele) {
                if ((string)$allele === $wild) continue;
                $possibilities[] = ['locus' => $locusName, 'allele' => (string)$allele, 'note' => $noteText];
            }
        }
        return $possibilities;
    }
}

/**
 * PairEvaluator - 2羽を組ませてよいか（血縁・近交係数・健康の規則）
 *
 * 個体の記録はブラウザの保存領域にあるので、infer.php が受け取った記録（番号・性別・羽色・遺伝子型・血統欄の番号）から計算する。
 * 返すのは判定の符号と数値だけ。11言語の文にするのは画面（guardian.js）の役目。
 */
final class PairEvaluator
{
    private const SIDES = ['sire', 'dam'];

    /** @var array<string, array> 登録済みの個体（番号 → 記録） */
    private array $birds = [];

    /** @param array $birds 登録済みの個体の記録の一覧（id・sex・pedigree・genotype・observed・inbreedingGen） */
    public function __construct(array $birds = [])
    {
        foreach ($birds as $b) {
            if (!is_array($b) || ($id = self::id($b['id'] ?? null)) === null) continue;
            $this->birds[self::key($id)] = $b;
        }
        $this->nameAncestors();
    }

    /**
     * 登録に無い祖先（手で書いた名前）の父母を、それを書いている全部の個体の記録から集めて、血統欄だけの記録として持つ。
     * 以前は組にした2羽の血統欄だけを見ていて、同じ祖先の親を別の個体の記録だけが知っているとき、血縁が抜けた。
     * 登録済みの個体でも、自分の記録の親の欄が空なら、同じように子や孫の記録から補う（自分の記録に書いてある側は、それが正しい）
     * 記録どうしで親が食い違う側は、どちらが正しいか分からないので使わない
     */
    private function nameAncestors(): void
    {
        $found = $ids = [];
        foreach ($this->birds as $b) {
            $fields = self::pedigree($b);
            foreach ($fields as $field => $parent) {
                if (($cut = strrpos($field, '_')) === false || ($child = $fields[substr($field, 0, $cut)] ?? null) === null || isset(self::pedigree($this->lookup($child) ?? [])[substr($field, $cut + 1)])) continue;
                // 途中の祖先が、登録済みの子の記録と食い違う（古い写し）なら、その先は別の個体のものなので使わない
                for ($at = substr($field, 0, $cut); ($up = strrpos($at, '_')) !== false; $at = substr($at, 0, $up)) {
                    $said = ($own = $this->lookup($fields[substr($at, 0, $up)] ?? '')) === null ? null : (self::pedigree($own)[substr($at, $up + 1)] ?? null);
                    if ($said !== null && $said !== $fields[$at]) continue 2;
                }
                $found[self::key($child)][substr($field, $cut + 1)][self::key($parent)] = $parent;
                $ids[self::key($child)] = $child;
            }
        }
        foreach ($found as $k => $sides) {
            $known = array_map(fn($p) => reset($p), array_filter($sides, fn($p) => count($p) === 1));
            // 自分の祖先が自分になる書き方は、どこかの記録が誤っている: 足さない
            if (!$known || $this->leadsTo(array_values($known), $ids[$k])) continue;
            $this->filled[$k] = $known;
            $this->birds[$k] = ['pedigree' => $known + self::pedigree($this->birds[$k] ?? [])] + ($this->birds[$k] ?? ['id' => $ids[$k]]);
        }
    }

    /** @var array<string, array> 子や孫の記録から補った親 [個体の鍵 => [sire|dam => 番号]] */
    private array $filled = [];

    /** 個体の血統欄。渡された記録に無い親は、子や孫の記録から補ったもの。血統欄を持たない個体は、登録の記録 */
    private function lineOf(array $bird): array
    {
        $id = self::id($bird['id'] ?? null);
        if ($id === null) return self::pedigree($bird);
        return isset($bird['pedigree']) ? self::pedigree($bird) + ($this->filled[self::key($id)] ?? []) : self::pedigree($this->lookup($id) ?? $bird);
    }

    /** $from のどれか（かその祖先）が $id か */
    private function leadsTo(array $from, string $id): bool
    {
        for ($seen = []; $from;) {
            $at = array_pop($from);
            if ($at === $id) return true;
            if (isset($seen[self::key($at)])) continue;
            $seen[self::key($at)] = true;
            $line = self::pedigree($this->lookup($at) ?? []);
            foreach (self::SIDES as $side) if (isset($line[$side])) $from[] = $line[$side];
        }
        return false;
    }

    /** 番号を文字列にそろえる。空・文字でも数でもない値は null */
    private static function id($value): ?string
    {
        return (is_string($value) || is_int($value)) && (string)$value !== '' ? (string)$value : null;
    }

    /** 配列の鍵。数字だけの番号を PHP が整数の鍵に変えないように、頭に印を付ける */
    private static function key(string $id): string
    {
        return '#' . $id;
    }

    private function lookup(string $id): ?array
    {
        return $this->birds[self::key($id)] ?? null;
    }

    /** 血統欄（位置 → 番号）。位置は父・母から曾祖父母まで */
    private static function pedigree(array $bird): array
    {
        $out = [];
        foreach (is_array($bird['pedigree'] ?? null) ? $bird['pedigree'] : [] as $field => $value) {
            if (preg_match('/^(sire|dam)(_(sire|dam)){0,2}$/', (string)$field) && ($id = self::id($value)) !== null) $out[(string)$field] = $id;
        }
        return $out;
    }

    /**
     * この父母から生まれる子の近交係数（Wright の F）＝ 父と母の血縁係数。
     *   φ(a, a) = (1 + F_a) / 2、φ(a, b) = (φ(aの父, b) + φ(aの母, b)) / 2（a は b の祖先でない側）
     * 共通祖先の祖先を二重に数えず、一方が他方の祖先である組も数える。親が記録に無い個体は、血縁の無い始祖として扱う。
     */
    public function inbreeding(array $sire, array $dam): float
    {
        // 番号の無い個体（手で入力した個体）は、ほかのどの個体とも別の個体として扱う
        $sire['id'] = self::id($sire['id'] ?? null) ?? '(sire)';
        $dam['id'] = self::id($dam['id'] ?? null) ?? '(dam)';
        $depth = []; $kin = [];
        return $this->kinship($this->parentTable([$sire, $dam]), $depth, $kin, $sire['id'], $dam['id']);
    }

    /** 使い回す血縁の表: 全部の個体の親子の表・世代の深さ・血縁係数の控えと、使い回してよい個体 */
    private array $rows = [];
    private array $depths = [];
    private array $kins = [];
    private array $clean = [];

    /**
     * 登録済みの2羽の血縁係数（同じ個体なら自分自身との値）。inbreeding と同じ値を、表と途中の値を使い回して求める。
     * 使い回せない個体（表がほかの個体の表と食い違う・仮の祖先を置いた）が入るときは null
     */
    private function sharedKinship(string $a, string $b): ?float
    {
        return $this->isClean($a) && $this->isClean($b) ? $this->kinship($this->rows, $this->depths, $this->kins, $a, $b) : null;
    }

    private function isClean(string $id): bool
    {
        $k = self::key($id);
        if (isset($this->clean[$k])) return $this->clean[$k];
        if (($row = $this->rowOnParents($id)) !== null) {
            if (($this->rows[$k] ?? $row) !== $row) return $this->clean[$k] = false;
            $this->rows[$k] = $row;
            return $this->clean[$k] = true;
        }
        $own = $this->parentTable([$this->lookup($id) ?? ['id' => $id]]);
        $rows = $own + [$k => [null, null]];
        foreach ($own as $row) foreach ($row as $p) if ($p !== null) $rows += [self::key($p) => [null, null]];
        foreach ($rows as $x => $row) if ($x[1] === '(' || ($this->rows[$x] ?? $row) !== $row) return $this->clean[$k] = false;
        $this->rows += $rows;
        return $this->clean[$k] = true;
    }

    /** @var array<string, bool> rowOnParents で調べている途中の個体（血統の循環を見つける） */
    private array $visiting = [];

    /**
     * 父母の表がもう使い回しの表に入っているとき、足りないのはこの個体の1行だけ [父の番号, 母の番号]。祖先の端から作り直さない。
     * 血統欄の写しが、父母自身の記録に無いことを書いているとき・父母を使い回せないとき・血統が循環しているときは null（parentTable で作る）
     */
    private function rowOnParents(string $id): ?array
    {
        $k = self::key($id);
        $fields = self::pedigree($this->lookup($id) ?? []);
        if (!$fields || isset($this->visiting[$k])) return null;
        foreach ($fields as $field => $_) {
            // 写しの欄 sire_dam_sire は、父の母の記録に父が書いてあれば、新しいことを足さない（食い違えば、記録のほうが優先）
            $at = $id;
            foreach (explode('_', $field) as $side) if (($at = self::pedigree($this->lookup($at) ?? [])[$side] ?? null) === null) return null;
        }
        $this->visiting[$k] = true;
        $row = array_map(fn($side) => $fields[$side] ?? null, self::SIDES);
        $known = !array_filter($row, fn($p) => $p !== null && !$this->isClean($p));
        unset($this->visiting[$k]);
        return $known ? $row : null;
    }

    /** 登録済みの2羽の子の近交係数（番号で指定） */
    public function inbreedingOf(string $sire, string $dam): float
    {
        return $this->sharedKinship($sire, $dam) ?? $this->inbreeding($this->lookup($sire) ?? ['id' => $sire], $this->lookup($dam) ?? ['id' => $dam]);
    }

    /**
     * 組1（父・母の番号）の子と組2の子を交配したときの、次の子の近交係数。まだ居ない2羽は親だけで決まるので、4つの血縁係数の平均。
     * 同じ組を2度渡せば、全兄弟どうしの交配
     */
    public function offspringInbreeding(array $pair1, array $pair2): float
    {
        $sum = 0.0;
        foreach ($pair1 as $a) {
            foreach ($pair2 as $b) {
                $k = $this->sharedKinship($a, $b);
                if ($k === null) {
                    $child = fn(string $id, array $p) => ['id' => $id, 'pedigree' => ['sire' => $p[0], 'dam' => $p[1]]];
                    return $this->inbreeding($child('(planned sire)', $pair1), $child('(planned dam)', $pair2));
                }
                $sum += $k;
            }
        }
        return $sum / 4;
    }

    /**
     * 親子の表 [個体の鍵 => [父の番号, 母の番号]]。起点の個体の血統欄と、そこに出てくる登録済みの個体の記録を、たどれるだけつなぐ。
     *   登録済みの個体の父母は、その個体自身の記録を優先する。子孫の血統欄はその写しなので、食い違えば古い写しとして、その先を使わない
     *   途中の個体が空欄で、その先の祖先だけ書いてあるとき（父が不明で、父方の祖父母だけ分かる）は、空欄に仮の個体を置いてつなぐ
     *   （2羽の不明な父どうしは、別の個体として数える）
     */
    private function parentTable(array $start): array
    {
        $table = []; $assumed = []; $done = []; $given = [];
        foreach ($start as $i => $b) {
            // 血統欄を持たない個体（家系図の画面で選んだ個体は番号だけ）は、登録済みの自分の記録からたどる
            $start[$i] = $b = ['pedigree' => $this->lineOf($b)] + $b;
            $given[self::key((string)$b['id'])] ??= $b;
        }
        $own = fn(string $id) => self::pedigree($given[self::key($id)] ?? $this->lookup($id) ?? []);
        $queue = array_values($start);
        while ($queue) {
            $b = array_shift($queue);
            $bid = (string)$b['id'];
            if (isset($done[self::key($bid)])) continue;
            $done[self::key($bid)] = true;
            $fields = self::pedigree($b);
            // $id の父母を表に入れ、祖先へ進む。$path は $b の血統欄での $id の位置（$b 自身は ''）
            $walk = function (string $id, string $path) use (&$walk, &$table, &$assumed, &$queue, $done, $fields, $own): void {
                foreach (self::SIDES as $i => $side) {
                    $field = $path === '' ? $side : $path . '_' . $side;
                    $copy = $fields[$field] ?? null;
                    $table[self::key($id)] ??= [null, null];
                    $current = $table[self::key($id)][$i];
                    $parent = $own($id)[$side] ?? $copy;
                    if ($parent === null) {
                        if (!preg_grep('/^' . $field . '_/', array_keys($fields))) continue;
                        $parent = $current ?? "($id:$side)";
                        if ($current === null) $assumed[self::key($parent)] = true;
                    }
                    if ($current === null || (isset($assumed[self::key($current)]) && !isset($assumed[self::key($parent)]))) {
                        // 仮の個体が誰か分かったら、その父母を引き継ぐ
                        if ($current !== null && isset($table[self::key($current)])) $table[self::key($parent)] ??= $table[self::key($current)];
                        $table[self::key($id)][$i] = $parent;
                    }
                    $record = $this->lookup($parent);
                    if ($record !== null && !isset($done[self::key($parent)])) $queue[] = $record;
                    // 血統欄は曾祖父母（3段）まで。その先は、登録済みの祖先の記録を起点にしてたどる
                    if (($copy === null || $copy === $parent) && substr_count($field, '_') < 2) $walk($parent, $field);
                }
            };
            if ($fields) $walk($bid, '');
            $walk = null;   // 自分を参照する関数は、放すまで表ごとメモリに残る
        }
        return $table;
    }

    /** 親子の表の上での、2羽の血縁係数。$depthMemo・$kinMemo は途中の値の控え */
    private function kinship(array $table, array &$depthMemo, array &$kinMemo, string $one, string $other): float
    {
        // 世代の深さ（始祖 0）。血統の循環は 0 で打ち切る
        $seen = [];
        $depth = function (string $id) use (&$depth, &$seen, &$depthMemo, $table): int {
            $k = self::key($id);
            if (isset($depthMemo[$k])) return $depthMemo[$k];
            if (isset($seen[$k])) return 0;
            $seen[$k] = true;
            $d = isset($table[$k]) ? 1 + max(array_map(fn($p) => $p === null ? -1 : $depth($p), $table[$k])) : 0;
            unset($seen[$k]);
            return $depthMemo[$k] = $d;
        };
        $kin = function (?string $a, ?string $b) use (&$kin, $depth, &$kinMemo, $table): float {
            if ($a === null || $b === null) return 0.0;
            [$k, $l] = strcmp($a, $b) < 0 ? [self::key($a), self::key($b)] : [self::key($b), self::key($a)];
            if (isset($kinMemo[$k][$l])) return $kinMemo[$k][$l];
            $kinMemo[$k][$l] = 0.0;
            // 深い側（もう一方の祖先ではあり得ない側）を親へ展開する
            [$x, $y] = $depth($a) >= $depth($b) ? [$a, $b] : [$b, $a];
            [$s, $d] = $table[self::key($x)] ?? [null, null];
            return $kinMemo[$k][$l] = $a === $b ? 0.5 * (1 + $kin($s, $d)) : 0.5 * ($kin($s, $y) + $kin($d, $y));
        };
        $value = $kin($one, $other);
        $kin = $depth = null;   // 自分を参照する関数は、放すまで表ごとメモリに残る
        return $value;
    }

    /**
     * 交配してよいか。
     * @param bool $plan 計画（true）では、近交係数が high 以上の組も認めない。事実の記録（false）では警告だけ
     * @return array ['allowed' => bool, 'type' => fact|absolute|ethics|null, 'rule' => 理由の符号|null]。allowed で rule があれば警告
     */
    public function validate(array $sire, array $dam, bool $plan, ?float $f = null): array
    {
        $no = fn(string $type, string $rule) => ['allowed' => false, 'type' => $type, 'rule' => $rule];
        if (($sire['sex'] ?? null) !== 'male') return $no('fact', 'sex_male');
        if (($dam['sex'] ?? null) !== 'female') return $no('fact', 'sex_female');
        $s = self::id($sire['id'] ?? null); $d = self::id($dam['id'] ?? null);
        // 番号の無い個体どうしを「同じ個体」とは読まない
        if ($s !== null && $s === $d) return $no('fact', 'same_bird');
        // 矛盾は、互いが互いの祖先になっているときだけ。一方だけが他方の祖先（父 × 娘・祖父 × 孫）は、近交係数で判定する
        $ps = self::pedigree($sire); $pd = self::pedigree($dam);
        if ($s !== null && $d !== null && in_array($s, $pd, true) && in_array($d, $ps, true)) return $no('fact', 'pedigree_conflict');
        // 親子・全兄弟は、近交係数が必ず critical 以上になる
        $f ??= $this->inbreeding($sire, $dam);
        $limits = AgapornisLoci::HEALTH_RULES['inbreeding'];
        if ($f >= $limits['critical']) return $no('absolute', 'danger');
        if ($f >= $limits['high']) return $plan ? $no('ethics', 'warning') : ['allowed' => true, 'type' => null, 'rule' => 'warning'];
        return ['allowed' => true, 'type' => null, 'rule' => null];
    }

    /**
     * 記録を座位ごとの遺伝子型（正規の表記）にそろえる。「不明」の座位は、交配計算と同じく羽色のとおりに読む
     * （見た目から1つに確定する遺伝子型、無ければ羽色の名前の遺伝子型）。羽色に出ていない座位は野生型（確かめていない変異に、健康の注意を出さない）。
     * 以前は、羽色だけで登録したパリッドどうしを、繁殖計画は「上限を超える」、健康評価の画面は「問題なし」と判定していた。
     * 遺伝子型が何も書かれていない記録（羽色だけの家系図の個体や JSON）も、全座位が「不明」の記録として同じに読む
     */
    public static function genotypeOf(array $bird): array
    {
        $sex = self::sexOf($bird);
        $unknown = self::unknownLoci($bird);
        $seen = $unknown ? self::seenLoci($bird, $sex) : [];
        $out = [];
        foreach (array_keys(AgapornisLoci::LOCI) as $locus) {
            $value = in_array($locus, $unknown, true) ? ($seen[$locus] ?? null) : GeneticsCalculator::recordLocusGenotype($bird['genotype'], $locus, $sex);
            $out[$locus] = $value ?? AgapornisLoci::wildGenotype($locus, $sex);
        }
        return $out;
    }

    private static function sexOf(array $bird): string
    {
        return ($bird['sex'] ?? '') === 'female' ? 'female' : 'male';
    }

    /**
     * 遺伝子型が分からない座位。「不明」の一覧がある記録では、一覧の座位と、値の書かれていない座位。値が1つも無い記録では、全座位。
     * 一覧の無い記録（値はある）では、書かれていない座位を交配計算と同じく野生型と読むので、入れない
     */
    public static function unknownLoci(array $bird): array
    {
        $raw = is_array($bird['genotype'] ?? null) ? $bird['genotype'] : [];
        $list = $raw[AgapornisLoci::RECORD_UNKNOWN_LOCI] ?? null;
        $empty = array_values(array_filter(array_keys(AgapornisLoci::LOCI), fn($l) => GeneticsCalculator::recordLocusGenotype($raw, $l, self::sexOf($bird)) === null));
        if (!is_array($list)) return count($empty) === count(AgapornisLoci::LOCI) ? $empty : [];
        return array_values(array_unique(array_merge(array_intersect(array_keys(AgapornisLoci::LOCI), $list), $empty)));
    }

    /** 羽色から読める座位 [座位 => 遺伝子型]（見た目から1つに確定するもの、無ければ羽色の名前の遺伝子型） */
    private static function seenLoci(array $bird, string $sex): array
    {
        $colour = is_string($bird['observed']['baseColor'] ?? null) ? $bird['observed']['baseColor'] : '';
        return self::sureLoci($bird, $sex) + (AgapornisLoci::genotypeData()['byColor'][$colour][$sex] ?? []);
    }

    /** 羽色の見た目から遺伝子型が1つに確定する座位（確信度 100） [座位 => 遺伝子型] */
    public static function sureLoci(array $bird, string $sex): array
    {
        $observed = is_array($bird['observed'] ?? null) ? $bird['observed'] : [];
        $colour = (string)($observed['baseColor'] ?? '');
        $darkness = AgapornisLoci::darkUndeclared(is_array($bird['genotype'] ?? null) ? $bird['genotype'] : []) ? 'none' : (string)($observed['darkness'] ?? 'none');
        static $cache = [];
        $key = "$sex|$colour|$darkness";
        if (isset($cache[$key])) return $cache[$key];
        $sure = [];
        foreach ((new GenotypeEstimator())->estimate($sex, $colour, AgapornisLoci::COLOR_DEFINITIONS[$colour]['eye'] ?? 'black', $darkness)['loci'] ?? [] as $l) {
            if ($l['confidence'] === 100) $sure[$l['locusKey']] = $l['genotype'];
        }
        return $cache[$key] = $sure;
    }

    /**
     * 健康の規則に関わる、個体ごとの性質 ['gen' => 近親の世代数, 'lineages' => [系統 => 持つか], 'doubleFactor' => bool, 'splits' => スプリットの座位の数, 'parblue' => 遺伝子型]。
     * 多くの組を評価するとき（繁殖計画）は、個体ごとに1度だけ求める
     */
    public static function healthTraits(array $bird): array
    {
        $rules = AgapornisLoci::HEALTH_RULES;
        $loci = AgapornisLoci::genotypeData()['loci'];
        $g = self::genotypeOf($bird);
        $info = [];
        foreach ($g as $locus => $value) $info[$locus] = $loci[$locus]['genotypes'][$value];
        $lineages = [];
        foreach ($rules['lineages'] as $key => $rule) {
            $lineages[$key] = false;
            foreach ($rule['genes'] as $locus => $alleles) if (array_intersect($info[$locus]['mutant'], $alleles)) $lineages[$key] = true;
        }
        return ['gen' => (int)($bird['inbreedingGen'] ?? 0), 'lineages' => $lineages, 'parblue' => $g['parblue'],
            'doubleFactor' => $info[$rules['doubleFactor']['locus']]['dose'] === $rules['doubleFactor']['dose'],
            'splits' => count(array_filter($info, fn($i) => $i['mutant'] && !$i['expressed']))];
    }

    /** 遺伝子型が「不明」で、羽色からも決まらない座位 */
    private static function openLoci(array $bird): array
    {
        return array_values(array_diff(self::unknownLoci($bird), array_keys(self::seenLoci($bird, self::sexOf($bird)))));
    }

    /**
     * 「不明」の座位のうち、登録済みの両親の記録と自分の見た目から、系統の変異を必ず持つと決まる系統 [系統 => true]。
     * 例: 母がルチノーの、緑のオスは、INO を必ず1本持つ。記録に無い親・親の側も「不明」の座位は、どの遺伝子型もありうるものとする
     */
    private function certainLineages(array $bird): array
    {
        $open = self::openLoci($bird);
        $out = [];
        if (!$open) return $out;
        $sex = self::sexOf($bird);
        $id = self::id($bird['id'] ?? null);
        $line = $this->lineOf($bird);
        $own = self::genotypeOf($bird);
        foreach (AgapornisLoci::HEALTH_RULES['lineages'] as $key => $rule) {
            foreach ($rule['genes'] as $locus => $alleles) {
                if (!in_array($locus, $open, true)) continue;
                $info = AgapornisLoci::genotypeData()['loci'][$locus]['genotypes'];
                $can = [];
                foreach (self::SIDES as $side) {
                    $parentSex = $side === 'sire' ? 'male' : 'female';
                    $parent = isset($line[$side]) ? $this->lookup($line[$side]) : null;
                    $known = $parent !== null && ($parent['sex'] ?? '') === $parentSex && !in_array($locus, self::openLoci($parent), true);
                    $can[] = $known ? [self::genotypeOf($parent)[$locus]] : AgapornisLoci::canonicalGenotypes($locus)[$parentSex];
                }
                $young = [];
                foreach ($can[0] as $m) foreach ($can[1] as $f) $young += array_filter(GeneticsCalculator::crossTable()[$locus][$m][$f][$sex]);
                // 自分の見た目と合うものだけを残す
                $young = array_filter(array_keys($young), fn($g) => $info[$g]['phenoForm'] === $info[$own[$locus]]['phenoForm']);
                if ($young && !array_filter($young, fn($g) => !array_intersect($info[$g]['mutant'], $alleles))) $out[$key] = true;
            }
        }
        return $out;
    }

    /** 「不明」の座位に変異があったときにだけ当てはまる、健康の注意（judge の項目） */
    public function healthIfUnknown(array $sire, array $dam, float $f): array
    {
        $rules = AgapornisLoci::HEALTH_RULES;
        $most = function (array $bird) use ($rules): array {
            $t = $this->traits($bird);
            foreach (self::openLoci($bird) as $l) {
                foreach ($rules['lineages'] as $key => $rule) if (isset($rule['genes'][$l])) $t['lineages'][$key] = true;
                if ($l === $rules['doubleFactor']['locus']) $t['doubleFactor'] = true;
            }
            $t['runs'] = $this->runsFor($bird, $t['lineages']);   // 持つとみなした系統の、続けがけの世代数も数え直す
            return $t;
        };
        $items = fn(array $h): array => array_merge($h['blocks'], $h['warnings']);
        $name = fn(array $x): string => $x['rule'] . '|' . ($x['lineage'] ?? '');
        $now = array_map($name, $items(self::judge($this->traits($sire), $this->traits($dam), $f)));
        return array_values(array_filter($items(self::judge($most($sire), $most($dam), $f)), fn($x) => !in_array($name($x), $now, true)));
    }

    /** @var array<string, array> 個体ごとの、系統の続けがけの世代数の控え */
    private array $runs = [];

    /**
     * 同じ系統（INO・パリッド・ファロー）を両親とも持つ組が、この個体まで何世代続いたか [系統 => 世代数]。登録済みの両親の記録から数える
     * （両親のどちらかが登録に無い・その系統を持たないなら 0）。血縁が無くても数える。以前は手で入れた「近親世代数」だけを見ていて、
     * 血縁の無いルチノーどうしを何世代続けても「安全」と出た。
     * 両親に手で入れた世代数（登録に無い先祖の分）も引き継ぐ。以前は引き継がず、上限を超えた系統が、子の代で許可に戻った
     */
    private function runsOf(array $bird): array
    {
        $id = self::id($bird['id'] ?? null);
        $none = array_fill_keys(array_keys(AgapornisLoci::HEALTH_RULES['lineages']), 0);
        if ($id !== null) {
            if (isset($this->runs[self::key($id)])) return $this->runs[self::key($id)];
            $this->runs[self::key($id)] = $none;   // 血統の循環は、ここで打ち切る
        }
        $out = $this->runsFor($bird, $this->certainLineages($bird) + self::healthTraits($bird)['lineages']);
        if ($id !== null) $this->runs[self::key($id)] = $out;
        return $out;
    }

    /** 個体が $own の系統（[系統 => 持つか]）を持つとしたときの、続けがけの世代数 [系統 => 世代数] */
    private function runsFor(array $bird, array $own): array
    {
        $id = self::id($bird['id'] ?? null);
        $line = $this->lineOf($bird);
        $parents = array_filter(array_map(fn($side) => isset($line[$side]) ? $this->lookup($line[$side]) : null, self::SIDES));
        if (count($parents) < count(self::SIDES)) return array_fill_keys(array_keys(AgapornisLoci::HEALTH_RULES['lineages']), 0);
        return self::childRuns($this->traits($parents[0]), $this->traits($parents[1]), $own);
    }

    /** 父と母（traits の結果）の子が $own の系統を持つとしたときの、続けがけの世代数 [系統 => 世代数] */
    public static function childRuns(array $s, array $d, array $own): array
    {
        $out = [];
        foreach (array_keys(AgapornisLoci::HEALTH_RULES['lineages']) as $key) {
            $out[$key] = !empty($own[$key]) && $s['lineages'][$key] && $d['lineages'][$key] ? 1 + max($s['runs'][$key], $d['runs'][$key], $s['gen'], $d['gen']) : 0;
        }
        return $out;
    }

    /** healthTraits に、両親の記録から必ず持つと決まる系統と、血統から数えた続けがけの世代数（runs）を足したもの */
    public function traits(array $bird): array
    {
        $t = self::healthTraits($bird);
        $t['lineages'] = $this->certainLineages($bird) + $t['lineages'];
        return $t + ['runs' => $this->runsOf($bird)];
    }

    /**
     * 健康の規則（AgapornisLoci::HEALTH_RULES）で組を評価する。
     * @return array ['canBreed', 'riskLevel' => critical|high|moderate|safe, 'blocks', 'warnings', 'risks']。
     *               項目は ['rule' => 符号, 'severity' => 重さ] と、文に入れる値（gen・colour・f・male・female）
     */
    public static function health(array $sire, array $dam, float $f): array
    {
        return self::judge(self::healthTraits($sire), self::healthTraits($dam), $f);
    }

    /** health の本体。引数は healthTraits の結果 */
    public static function judge(array $s, array $d, float $f): array
    {
        $rules = AgapornisLoci::HEALTH_RULES;
        $gen = 1 + max($s['gen'], $d['gen']);
        $blocks = []; $warnings = []; $risks = [];
        foreach ($rules['lineages'] as $key => $rule) {
            $run = 1 + max($gen - 1, $s['runs'][$key] ?? 0, $d['runs'][$key] ?? 0);   // 手で入れた世代数と、血統から数えた世代数の大きいほう
            if ($run < $rule['limit'] || !$s['lineages'][$key] || !$d['lineages'][$key]) continue;
            $item = ['lineage' => $key, 'gen' => $run] + ($key === 'ino' ? ['colour' => self::inoColour($s['parblue'], $d['parblue'])] : []);
            if ($run > $rule['limit']) $blocks[] = ['rule' => 'lineage_exceeded', 'severity' => $rule['over']] + $item;
            else $warnings[] = ['rule' => 'lineage_limit', 'severity' => $rule['at']] + $item;
        }
        if ($s['doubleFactor'] && $d['doubleFactor']) $warnings[] = ['rule' => 'double_factor', 'severity' => $rules['doubleFactor']['at']];
        if ($f >= $rules['inbreeding']['critical']) $blocks[] = ['rule' => 'f_critical', 'severity' => 'critical', 'f' => $f];
        elseif ($f >= $rules['inbreeding']['high']) $warnings[] = ['rule' => 'f_high', 'severity' => 'high', 'f' => $f];
        elseif ($f >= $rules['inbreeding']['moderate']) $risks[] = ['rule' => 'f_moderate', 'severity' => 'moderate', 'f' => $f];
        if (min($s['splits'], $d['splits']) >= $rules['manySplits']['count']) {
            $warnings[] = ['rule' => 'many_splits', 'severity' => $rules['manySplits']['at'], 'male' => $s['splits'], 'female' => $d['splits']];
        }
        if ($gen >= $rules['general']['limit']) $risks[] = ['rule' => 'general_limit', 'severity' => $rules['general']['at'], 'gen' => $gen];
        $level = $blocks ? 'critical' : (in_array('high', array_column($warnings, 'severity'), true) ? 'high' : ($warnings || $risks ? 'moderate' : 'safe'));
        return ['canBreed' => !$blocks, 'riskLevel' => $level, 'blocks' => $blocks, 'warnings' => $warnings, 'risks' => $risks];
    }

    /** INO の系統を呼ぶ色（クリーミノ・ルチノーなど）。両親のパーブルーから、表示の優先順で選ぶ */
    private static function inoColour(string $sire, string $dam): string
    {
        $types = array_column(AgapornisLoci::genotypeData()['inoTypes'], 1, 0);
        foreach ($types as $parblue => $colour) if (in_array((string)$parblue, [$sire, $dam], true)) return $colour;
        return $types[AgapornisLoci::wildGenotype('parblue')] ?? '';
    }

    /** 父も母も記録に無いか（近交係数は、血縁の無い始祖と仮定した値になる） */
    public function unrecorded(array $bird): bool
    {
        return !$this->lineOf($bird);
    }

    /** 父か母の、どちらか（か両方）が記録に無いか。無い親には血縁が無いと仮定するので、「確かめた」とは言えない */
    public function parentUnknown(array $bird): bool
    {
        return count(array_intersect_key($this->lineOf($bird), array_flip(self::SIDES))) < count(self::SIDES);
    }

    /**
     * 2羽とも不明な親のうち、同じ個体かもしれない側（sire / dam）。近交係数は、不明な親どうしを別の個体と仮定するので、同じ個体なら実際はもっと高い。
     * 分かっている祖父母が食い違う側は、同じ個体ではあり得ないので除く。父も母も記録に無い個体が入る組は、unrecorded が血縁の仮定を言うので空
     */
    public function possiblySharedParents(array $a, array $b): array
    {
        if ($this->unrecorded($a) || $this->unrecorded($b)) return [];
        $a['id'] = self::id($a['id'] ?? null) ?? '(sire)';
        $b['id'] = self::id($b['id'] ?? null) ?? '(dam)';
        if ((string)$a['id'] === (string)$b['id']) return [];
        $table = $this->parentTable([$a, $b]);
        return array_values(array_filter(self::SIDES, fn($side) => self::sameParentGrand($table, (string)$a['id'], (string)$b['id'], $side) !== null));
    }

    /** 表の上での $id の親（$i: 0 = 父・1 = 母）。不明（空欄か、仮の個体）なら null */
    private static function knownParent(array $table, string $id, int $i): ?string
    {
        $p = $table[self::key($id)][$i] ?? null;
        return $p === "($id:" . self::SIDES[$i] . ')' ? null : $p;
    }

    /**
     * 2羽とも不明な $side の親が同じ個体かもしれないとき、その個体の父母のうち分かっているもの [父|null, 母|null]。
     * どちらかの親が分かっている・分かっている祖父母が食い違う・自分の子孫が自分の親になる（同じ個体ではあり得ない）ときは null
     */
    private static function sameParentGrand(array $table, string $x, string $y, string $side): ?array
    {
        $i = array_search($side, self::SIDES, true);
        if (self::knownParent($table, $x, $i) !== null || self::knownParent($table, $y, $i) !== null) return null;
        $grand = [];
        foreach (self::SIDES as $j => $_) {
            [$p, $q] = [self::knownParent($table, "($x:$side)", $j), self::knownParent($table, "($y:$side)", $j)];
            if ($p !== null && $q !== null && $p !== $q) return null;
            $grand[] = $p ?? $q;
        }
        $seen = []; $up = $grand;
        while ($up) {
            if (($p = array_pop($up)) === null || isset($seen[self::key($p)])) continue;
            if ($p === $x || $p === $y) return null;
            $seen[self::key($p)] = true;
            array_push($up, ...($table[self::key($p)] ?? []));
        }
        return $grand;
    }

    /** 不明な親を調べる先祖の範囲: 本人から祖父母まで（その親は曾祖父母。血統欄と同じ3世代） */
    private const UNKNOWN_PARENT_GENERATIONS = 2;

    /**
     * 先祖の不明な親が、2羽の側で同じ1羽だったときの近交係数（いちばん高いもの）。いまの値と健康の区切り（HEALTH_RULES）が変わらなければ null。
     * 親の片方だけが分かる先祖を見る。父も母も記録に無い先祖は、どの血統にも必ず居る記録の始まりで、血縁の無い始祖と数える約束なので見ない。
     * 2羽自身の不明な親どうし（possiblySharedParents）と、父母の記録が無い個体（unrecorded）は、別の注意が受け持つので null
     */
    public function sharedAncestorF(array $a, array $b): ?float
    {
        if ($this->possiblySharedParents($a, $b)) return null;
        $a['id'] = self::id($a['id'] ?? null) ?? '(sire)';
        $b['id'] = self::id($b['id'] ?? null) ?? '(dam)';
        [$one, $other] = [(string)$a['id'], (string)$b['id']];
        if ($one === $other) return null;
        $table = $this->parentTable([$a, $b]);
        $half = function (string $id) use ($table): array {
            $level = [$id]; $out = [];
            for ($g = 0; $g <= self::UNKNOWN_PARENT_GENERATIONS; $g++) {
                $next = [];
                foreach ($level as $x) {
                    $row = $table[self::key($x)] ?? [null, null];
                    if ($row !== [null, null]) $out[] = $x;
                    foreach ($row as $p) if ($p !== null) $next[] = $p;
                }
                $level = $next;
            }
            return array_unique($out);
        };
        $f = function (array $table) use ($one, $other): float { $depth = []; $kin = []; return $this->kinship($table, $depth, $kin, $one, $other); };
        $rank = fn(float $f) => count(array_filter(AgapornisLoci::HEALTH_RULES['inbreeding'], fn($limit) => $f >= $limit));
        $now = $most = $f($table);
        foreach ($half($one) as $x) foreach ($half($other) as $y) foreach (self::SIDES as $i => $side) {
            if ($x === $y || ($grand = self::sameParentGrand($table, $x, $y, $side)) === null) continue;
            $same = $table;
            $same[self::key($x)][$i] = $same[self::key($y)][$i] = "($x:$side)";
            $same[self::key("($x:$side)")] = $grand;
            $most = max($most, $f($same));
        }
        return $rank($most) > $rank($now) ? $most : null;
    }

    /** 1組の評価をまとめて返す（infer.php の action: pair）。unrecorded は、父母の記録が無い側、halfRecorded は、片方の親だけが不明な側。sharedParents は possiblySharedParents、ancestorF は sharedAncestorF、ifUnknown は healthIfUnknown */
    public function evaluate(array $sire, array $dam, bool $plan): array
    {
        $f = $this->inbreeding($sire, $dam);
        $sides = fn(callable $test) => array_values(array_filter(self::SIDES, fn($side) => $test($side === 'sire' ? $sire : $dam)));
        return ['f' => $f, 'validation' => $this->validate($sire, $dam, $plan, $f), 'health' => self::judge($this->traits($sire), $this->traits($dam), $f),
            'unrecorded' => $sides(fn($b) => $this->unrecorded($b)), 'halfRecorded' => $sides(fn($b) => $this->parentUnknown($b) && !$this->unrecorded($b)),
            'sharedParents' => $this->possiblySharedParents($sire, $dam), 'ancestorF' => $this->sharedAncestorF($sire, $dam),
            'ifUnknown' => $this->healthIfUnknown($sire, $dam, $f)];
    }
}

/**
 * BreedingPlan - 登録した個体から、目標の羽色を出す繁殖計画を立てる
 *
 * 1世代で出るなら実際の組を確率の順に、出ないなら「間の世代で何を残すか」とそのための組を返す。
 * 記録の読み方は交配計算と同じ GeneticsCalculator::readRecord、子の分布は同じ交配表（crossTable・linkedCrossTable）。
 * 返すのは個体の番号・符号・数値だけ。文にするのは画面（planner.js）の役目。
 */
final class BreedingPlan
{
    private const TOP_PAIRS = 5;
    private const MIDDLE_PAIRS = 3;

    private PairEvaluator $pairs;
    /** @var array<string, array> 雌雄ごとの個体 */
    private array $males = [];
    private array $females = [];
    /** 目標: 座位 → 見た目が目標と同じ遺伝子型 */
    private array $want;
    private array $target;
    private string $targetKey;
    private array $memo = [];
    /** @var array<string, int> 記録の読み方 → 番号。読み方が同じ個体は、子の確率も同じ */
    private array $kinds = [];
    /** @var array<string, array> 読み方の番号の組 → 子の確率 */
    private array $byKind = [];
    /** @var array<int, array> 組の子の、1つの座位での遺伝子型の出方 [息子の遺伝子型, 娘の遺伝子型] */
    private array $kids = [];
    /** @var array<string, int> 座位と、親の読み方の組 → kids の番号 */
    private array $kidsId = [];
    /** @var array<string, array> 座位 → 出方の番号の組 → 目標が出るか（reachAt） */
    private array $reach = [];
    /** 条件に合う組の数（出すのは先頭の数組だけ） */
    private int $candidates = 0;

    public function __construct(array $birds, string $targetKey)
    {
        $target = PathFinder::targets()[$targetKey] ?? null;
        if ($target === null) throw new InvalidArgumentException('unknown target');
        $this->target = $target; $this->targetKey = $targetKey;
        $this->want = $target['allowed'];
        $this->pairs = new PairEvaluator($birds);
        $phases = new KinPhases($birds);
        foreach ($birds as $b) {
            if (!is_array($b) || !is_string($b['id'] ?? null) || $b['id'] === '' || !empty($b['away'])) continue;   // away: もう居ない個体。血縁と世代数を数えるためだけに受け取る
            if (!in_array($b['sex'] ?? '', ['male', 'female'], true)) continue;
            $b['genotype'] = $phases->genotype($b['id']);   // 相は、登録の親子の記録から求めたもの
            if ($b['sex'] === 'male') $this->males[] = $this->bird($b, 'male'); else $this->females[] = $this->bird($b, 'female');
        }
    }

    /**
     * 個体を計画に使う形にする。
     * readings: 読み方ごとの [重み, 座位 → 遺伝子型, 連鎖する組 → 染色体の並べ方]
     * entered: 「不明」の一覧が無い記録で、野生型として読んだ座位（確かめた野生型か、書かれていないだけかが分からない）
     * named: 「不明」の座位のうち、羽色の名前どおりに変異を持つと読んだもの。assumed: 「不明」で、野生型と仮定したもの
     */
    private function bird(array $b, string $sex): array
    {
        static $calc = null;
        $calc = $calc ?? new GeneticsCalculator();
        $genotype = is_array($b['genotype'] ?? null) ? $b['genotype'] : [];
        $loci = AgapornisLoci::genotypeData()['loci'];
        $list = $genotype[AgapornisLoci::RECORD_UNKNOWN_LOCI] ?? null;
        $unknown = PairEvaluator::unknownLoci($b);
        $record = $genotype || ($b['observed']['baseColor'] ?? '') !== '' ? $calc->readRecord(['genotype' => $genotype, 'phenotype' => $b['observed'] ?? []], $sex) : null;
        if ($record === null) {
            // 羽色の無い記録・壊れた記録: 読める座位だけを使い、残りは野生型と仮定したことを結果に添える
            $unknown = array_values(array_filter(array_keys($loci), fn($l) => in_array($l, $unknown, true) || GeneticsCalculator::recordLocusGenotype($genotype, $l) === null));
            $record = $calc->readRecord(['genotype' => PairEvaluator::genotypeOf($b)], $sex);
            // 性別と両立しない値（メスの +ino など）が書かれた記録: どの座位も読まない
            if ($record === null) { $unknown = array_keys($loci); $record = $calc->readRecord(['genotype' => ['parblue' => AgapornisLoci::wildGenotype('parblue')]], $sex); }
        }
        $readings = [];
        foreach ($record['readings'] as [$w, $p]) {
            $g = [];
            foreach (GeneticsCalculator::LOCUS_FIELDS as $locus => $field) $g[$locus] = $p['loci'][$field];
            $options = [];
            foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) {
                [$h1, $h2] = $p[$group][0];
                foreach ($cfg['loci'] as $l) {
                    $pair = $h2 === null ? [$h1[$l], 'W'] : [$h1[$l], $h2[$l]];
                    $g[$l] = $loci[$l]['byAlleles'][implode('|', $pair)] ?? $loci[$l]['byAlleles'][implode('|', array_reverse($pair))];
                }
                $options[$group] = $p[$group];
            }
            $readings[] = [$w, $g, $options];
        }
        $sure = $unknown ? PairEvaluator::sureLoci($b, $sex) : [];
        $unsure = array_values(array_filter($unknown, fn($l) => !isset($sure[$l])));
        $isNamed = fn($l) => (bool)array_filter($readings, fn($r) => !$loci[$l]['genotypes'][$r[1][$l]]['wild']);
        return ['id' => $b['id'], 'record' => $b, 'readings' => $readings, 'traits' => $this->pairs->traits($b), 'unrecorded' => $this->pairs->unrecorded($b), 'parentUnknown' => $this->pairs->parentUnknown($b),
            'entered' => is_array($list) || count($unknown) === count($loci) ? [] : array_values(array_filter(array_diff(array_keys($loci), $unsure, array_keys(PairEvaluator::sureLoci($b, $sex))), fn($l) => !$isNamed($l))),
            'named' => array_values(array_filter($unsure, $isNamed)), 'assumed' => array_values(array_filter($unsure, fn($l) => !$isNamed($l))),
            'score' => $this->geneScore($readings[0][1]), 'kind' => $this->kinds[serialize($readings)] ??= count($this->kinds),
            'at' => array_map(fn($l) => implode(',', array_unique(array_column(array_column($readings, 1), $l))), array_combine(array_keys($loci), array_keys($loci)))];
    }

    /** 組の確率が拠っている読み方 [assumed, entered, named, averaged => 座位]。averaged: 羽色が2通りに読めて、両方の平均にした座位（named には入れない） */
    private static function basis(array $m, array $f, array $loci): array
    {
        $averaged = fn(array $b, string $l) => count(array_unique(array_map(fn($r) => $r[1][$l], $b['readings']))) > 1;
        $of = fn(callable $test) => array_values(array_filter($loci, fn($l) => $test($m, $l) || $test($f, $l)));
        return ['assumed' => $of(fn($b, $l) => in_array($l, $b['assumed'], true)), 'entered' => $of(fn($b, $l) => in_array($l, $b['entered'], true)),
            'named' => $of(fn($b, $l) => in_array($l, $b['named'], true) && !$averaged($b, $l)), 'averaged' => $of($averaged)];
    }

    /** 目標に要る遺伝子をどれだけ持つか（確率も近交係数も同じ組の並びを決めるだけの得点） */
    private function geneScore(array $genotype): int
    {
        $data = AgapornisLoci::genotypeData();
        $score = 0;
        foreach ((array)$this->target['required'] as $locus => $vals) {
            if (in_array($genotype[$locus], $vals, true)) $score += 100;
            elseif (!$data['loci'][$locus]['genotypes'][$genotype[$locus]]['wild']) $score += 50;
        }
        foreach ((array)$this->target['slr'] as $key => $vals) {
            $locus = $data['plannerSlrKeys'][$key];
            $mutant = fn($g) => $data['loci'][$locus]['genotypes'][$g]['mutant'];
            // 同じ座位の別のアレル（INO の目標に対するパリッドなど）は数えない
            if (in_array($genotype[$locus], $vals, true)) $score += 100;
            elseif (array_intersect($mutant($genotype[$locus]), array_merge(...array_map($mutant, $vals)))) $score += 50;
        }
        return $score;
    }

    /** 1座位の交配で、子の遺伝子型が条件を満たす確率 [息子のうち, 娘のうち]。$ok は座位の遺伝子型 → bool */
    private function locusChance(string $locus, string $m, string $f, string $tag, callable $ok): array
    {
        return $this->memo["$tag|$locus|$m|$f"] ??= array_map(
            fn($sex) => array_sum(array_filter(GeneticsCalculator::crossTable()[$locus][$m][$f][$sex], $ok, ARRAY_FILTER_USE_KEY)), ['male', 'female']);
    }

    /** 連鎖する組で、子が目標の見た目になる確率 [息子のうち, 娘のうち] */
    private function groupChance(string $group, array $m, array $f): array
    {
        $table = GeneticsCalculator::linkedCrossTable()[$group];
        $key = function (array $option) use ($table): string {
            $haps = [];
            foreach ([$option[0], $option[1]] as $h) if ($h !== null) $haps[] = implode($table['sep'], array_map(fn($l) => $h[$l], $table['loci']));
            usort($haps, 'strcmp');
            return implode($table['pairSep'], $haps);
        };
        $mk = $key($m); $fk = $key($f);
        return $this->memo["$group|$mk|$fk"] ??= array_map(function ($sex) use ($table, $mk, $fk) {
            $p = 0.0;
            foreach ($table['cross'][$mk][$fk][$sex] as $tuple => $q) {
                foreach (explode($table['sep'], $tuple) as $i => $g) {
                    $vals = $this->want[$table['loci'][$i]] ?? null;
                    if ($vals !== null && !in_array($g, $vals, true)) continue 2;
                }
                $p += $q;
            }
            return $p;
        }, ['male', 'female']);
    }

    /** この組の子が目標の羽色になる確率 [平均, 最小, 最大, 相か読み方が決まっていないか]（息子と娘の平均） */
    private function chance(array $m, array $f): array
    {
        return $this->byKind["chance|{$m['kind']}|{$f['kind']}"] ??= $this->chanceOf($m, $f);
    }

    private function chanceOf(array $m, array $f): array
    {
        $groups = array_filter(AgapornisLoci::LINKAGE_GROUPS, fn($cfg) => (bool)array_intersect($cfg['loci'], array_keys($this->want)));
        $linked = array_merge(...array_values(array_column(AgapornisLoci::LINKAGE_GROUPS, 'loci')));
        $mean = 0.0; $all = []; $open = false;
        foreach ($m['readings'] as [$mw, $mg, $mo]) {
            foreach ($f['readings'] as [$fw, $fg, $fo]) {
                $cases = [[$mw * $fw, 1.0, 1.0]];
                foreach ($this->want as $locus => $vals) {
                    if (in_array($locus, $linked, true)) continue;
                    [$a, $b] = $this->locusChance($locus, $mg[$locus], $fg[$locus], 'want', fn($g) => in_array($g, $vals, true));
                    $cases[0][1] *= $a; $cases[0][2] *= $b;
                }
                foreach (array_keys($groups) as $group) {
                    $next = [];
                    foreach ($cases as [$w, $x, $y]) foreach ($mo[$group] as $h) foreach ($fo[$group] as $k) {
                        [$a, $b] = $this->groupChance($group, $h, $k);
                        $next[] = [$w * $h[2] * $k[2], $x * $a, $y * $b];
                    }
                    $cases = $next;
                }
                foreach ($cases as [$w, $x, $y]) {
                    if ($w <= 0) continue;   // ありえないと分かっている並べ方は、幅にも入れない
                    $all[] = ($x + $y) / 2; $mean += $w * ($x + $y) / 2;
                }
            }
        }
        return [$mean, min($all), max($all), count($all) > 1];
    }

    /**
     * 繁殖計画。
     * @return array ['error' => no_birds|need_both_sex|no_ethical_pairs|null, 'males', 'females',
     *   'oneGeneration' => いまの組のどれかから目標の子が出るか, 'combinationOnly' => 座位ごとには出るが1組でそろわない,
     *   'missing' => [['locus', 'status' => absent|needs_generation|unknown, 'alleles']], 'wanted' => 目標に野生型でない遺伝子型が要る座位,
     *   'mixed' => 目標の羽色が、見た目ではほとんど見分けられない組み合わせなら、その座位,
     *   'pairs' => 組（1世代で出るなら最終世代、出ないなら間の世代）, 'relatedness' => 間の世代の2組の子どうしの血縁 ['kind', 'f']|null,
     *   'candidates' => 目標の子（間の世代では、要る遺伝子を持つ子）が出る組の数。出した組より多ければ、画面で省いたことを言う,
     *   'finalF' => 最終世代の近交係数|null（1番目の組の子と2番目の組の子の値。組が1つならその子どうし）, 'siblingF' => 同じ組の子どうしを掛けたときの値（大きいほう）|null,
     *   'finalHealth' => その最終の組の健康の評価（PairEvaluator::judge の形）|null,
     *   'finalParents' => その最終の組の [雄, 雌]。それぞれ ['pair' => 何番目の組の子か（手持ちの個体なら代わりに 'bird' => 番号）, 'carries' => その子が持つもの（pairs の carries と同じ形）]。導入が要るときは null, 'blocked' => 間の世代の組が1つも出せないとき、健康の規則と血縁で外した組の数, 'limited' => そのうち、続けがけの上限で外した組の数,
     *   'finalStop' => その最終の組では終われない理由（later: まだ目標が出ない・related: 計画で認める近交係数を越える）|null, 'onlyRelated' => 1世代で出る組はあるが、どれも血縁が近すぎるので間に1世代をはさむ計画か,
     *   'unrecorded' => 出した組に、父母の記録が無い個体が居るか（居れば、近交係数は血縁が無いと仮定した値）,
     *   'halfRecorded' => 出した組に居る、片方の親だけが不明な個体の番号,
     *   'sharedParents' => 出した組（間の世代では、その子どうしを掛ける2組の4羽も）に、不明な親が同じ個体かもしれない2羽が居るか,
     *   'ancestorF' => 出した組の、先祖の不明な親が同じ1羽だったときの近交係数（いちばん高いもの。健康の区切りを越える組だけ）|null]
     */
    public function make(): array
    {
        $out = ['error' => null, 'males' => count($this->males), 'females' => count($this->females)];
        if (!$this->males && !$this->females) return ['error' => 'no_birds'] + $out;
        if (!$this->males || !$this->females) return ['error' => 'need_both_sex'] + $out;
        $chances = $this->anyChance();
        $missing = $this->missing();
        $out += ['oneGeneration' => $chances, 'combinationOnly' => !$chances && !$missing, 'missing' => $missing, 'wanted' => $this->wanted(),
            'mixed' => AgapornisLoci::eumelaninCombination(AgapornisLoci::COLOR_DEFINITIONS[$this->targetKey]['genotype'] ?? []),
            'pairs' => [], 'candidates' => 0, 'blocked' => 0, 'limited' => 0, 'relatedness' => null, 'finalF' => null, 'siblingF' => null, 'finalHealth' => null, 'finalParents' => null, 'finalStop' => null, 'onlyRelated' => false, 'unrecorded' => false, 'halfRecorded' => [], 'sharedParents' => false, 'ancestorF' => null];
        $noted = function (array $plan): array {
            $used = array_merge(array_column($plan['pairs'], 'male'), array_column($plan['pairs'], 'female'));
            $records = array_column(array_merge($this->males, $this->females), 'record', 'id');
            $higher = array_filter(array_map(fn($p) => $this->pairs->sharedAncestorF($records[$p['male']], $records[$p['female']]), $plan['pairs']), fn($f) => $f !== null);
            // 近交係数を出した2羽: 出した組と、間の世代なら、1番目と2番目の組をまたぐ2羽（最後の世代の近交係数に入る）
            $couples = array_map(fn($p) => [$p['male'], $p['female']], $plan['pairs']);
            if (!$plan['oneGeneration'] && count($couples) > 1) foreach ($couples[0] as $a) foreach ($couples[1] as $b) $couples[] = [$a, $b];
            $flock = array_column(array_merge($this->males, $this->females), null, 'id');
            foreach ($plan['pairs'] as $i => $p) foreach (['unrecorded', 'parentUnknown'] as $k) $plan['pairs'][$i][$k] = $flock[$p['male']][$k] || $flock[$p['female']][$k];
            $plan['candidates'] = $this->candidates;
            return array_merge($plan, ['ancestorF' => $higher ? max($higher) : null, 'unrecorded' => (bool)array_filter($flock, fn($b) => $b['unrecorded'] && in_array($b['id'], $used, true)),
                'halfRecorded' => array_values(array_column(array_filter($flock, fn($b) => $b['parentUnknown'] && !$b['unrecorded'] && in_array($b['id'], $used, true)), 'id')),
                'sharedParents' => (bool)array_filter($couples, fn($c) => $this->pairs->possiblySharedParents($records[$c[0]], $records[$c[1]]))]);
        };
        if ($chances) {
            $out['pairs'] = $this->topPairs();
            if ($out['pairs']) return $noted($out);
            // 目標の出る組は、どれも血縁が近すぎる。間に1世代をはさめば、認められる組で出るか
            $this->candidates = 0;
            $middle = $this->middlePairs([]);
            if (!empty($middle['pairs']) && $middle['finalStop'] === null && $middle['finalHealth']['canBreed']) return $noted($middle + ['oneGeneration' => false, 'onlyRelated' => true] + $out);
            return ['error' => 'no_ethical_pairs'] + $out;
        }
        // いまの組からは出ない。健康の基準を満たす組が1つも無ければ、間の世代も作れない
        if (!$this->anyAllowed()) return ['error' => 'no_ethical_pairs'] + $out;
        return $noted($this->middlePairs($missing) + $out);
    }

    /** 計画で認める組か（血縁の判定）。認めるなら近交係数、認めないなら null */
    private function allowedF(array $m, array $f): ?float
    {
        $ic = $this->pairs->inbreedingOf($m['id'], $f['id']);
        return $this->pairs->validate($m['record'], $f['record'], true, $ic)['allowed'] ? $ic : null;
    }

    /** いまの組のどれかから、目標の子が出るか */
    private function anyChance(): bool
    {
        foreach ($this->males as $m) foreach ($this->females as $f) if ($this->chance($m, $f)[0] > 0) return true;
        return false;
    }

    /**
     * $top（$cmp の順に並んだ先頭 $limit 件）に $row を入れる。全部を溜めて並べ替えるのと同じ結果になる（同じ順位は、先に来たものが先）。
     * 組は雄 × 雌の数だけあるので、溜めると羽数の2乗のメモリが要る
     */
    private static function keepTop(array &$top, array $row, callable $cmp, int $limit): void
    {
        $at = count($top);
        while ($at > 0 && $cmp($row, $top[$at - 1]) < 0) $at--;
        array_splice($top, $at, 0, [$row]);
        if (count($top) > $limit) array_pop($top);
    }

    private function anyAllowed(): bool
    {
        foreach ($this->males as $m) foreach ($this->females as $f) if ($this->allowedF($m, $f) !== null) return true;
        return false;
    }

    /** 目標の子が出る組を、交配できる組が先・確率の高い順・健康の注意の軽い順・近交係数の低い順・得点の高い順に並べた先頭 */
    private function topPairs(): array
    {
        $cmp = fn(float $a, float $b) => round($a, 12) <=> round($b, 12);   // 丸め誤差の違いは同じ値とみなす
        $order = fn($a, $b) => ($b['ok'] <=> $a['ok']) ?: $cmp($b['chance'][0], $a['chance'][0])
            ?: ($a['risk'] <=> $b['risk']) ?: $cmp($a['ic'], $b['ic']) ?: ($b['score'] <=> $a['score']);
        $rows = [];
        foreach ($this->males as $i => $m) {
            foreach ($this->females as $j => $f) {
                $c = $this->chance($m, $f);
                if ($c[0] <= 0) continue;
                $this->candidates++;
                // 交配できる組で枠が埋まっていて、確率がその最後より低い組は、血縁を調べても入らない
                if (count($rows) === self::TOP_PAIRS && ($last = end($rows))['ok'] && $cmp($c[0], $last['chance'][0]) < 0) continue;
                if (($ic = $this->allowedF($m, $f)) === null) continue;
                $health = PairEvaluator::judge($m['traits'], $f['traits'], $ic);
                self::keepTop($rows, ['m' => $i, 'f' => $j, 'chance' => $c, 'ic' => $ic, 'ok' => $health['canBreed'], 'risk' => array_search($health['riskLevel'], ['safe', 'moderate', 'high', 'critical'], true),
                    'score' => $m['score'] + $f['score']], $order, self::TOP_PAIRS);
            }
        }
        return array_map(function ($r) {
            [$mean, $min, $max, $open] = $r['chance'];
            $m = $this->males[$r['m']]; $f = $this->females[$r['f']];
            return ['male' => $m['id'], 'female' => $f['id'], 'probability' => $mean, 'percent' => GeneticsCalculator::displayPercent(100 * $mean),
                'range' => $open ? array_map(fn($p) => GeneticsCalculator::displayPercent(100 * $p), [$min, $max]) : null,
                'f' => $r['ic'], 'health' => PairEvaluator::judge($m['traits'], $f['traits'], $r['ic']), 'ifUnknown' => $this->pairs->healthIfUnknown($m['record'], $f['record'], $r['ic']),
                'phaseOpen' => $this->phaseOpen($m, $f)] + self::basis($m, $f, array_keys($this->want));
        }, $rows);
    }

    /** 連鎖した座位の変異が、同じ染色体に載っているかが決まっていない親が居るか（居れば、確率は並べ方の平均）。どの目標も、どちらの連鎖する組にもかかわる */
    private function phaseOpen(array $m, array $f): bool
    {
        foreach (array_keys(AgapornisLoci::LINKAGE_GROUPS) as $group) {
            foreach ([$m, $f] as $b) foreach ($b['readings'] as [, , $options]) if (count(array_filter($options[$group], fn($h) => $h[2] > 0)) > 1) return true;
        }
        return false;
    }

    /** 座位の遺伝子型の、W を除いたアレル */
    private static function allelesOf(string $locus, string $genotype): array
    {
        return array_values(array_diff(AgapornisLoci::genotypeData()['loci'][$locus]['genotypes'][$genotype]['alleles'], ['W']));
    }

    /** どの組でも、その座位だけを見ても目標の遺伝子型の子が出ない座位と、要るアレル */
    private function missing(): array
    {
        $out = [];
        foreach ($this->want as $locus => $vals) {
            $reads = fn(array $birds) => array_values(array_unique(array_merge(...array_map(fn($b) => array_map(fn($r) => $r[1][$locus], $b['readings']), $birds))));
            foreach ($reads($this->males) as $m) foreach ($reads($this->females) as $f) {
                if (array_sum($this->locusChance($locus, $m, $f, 'want', fn($g) => in_array($g, $vals, true))) > 0) continue 3;
            }
            // 手持ちのアレルは、その座位の遺伝子型が分かっている個体だけで数える（仮定した野生型は数えない）
            $birds = array_merge($this->males, $this->females);
            $knownBirds = array_filter($birds, fn($b) => !in_array($locus, $b['assumed'], true));
            $pool = $knownBirds ? array_merge(...array_map(fn($g) => self::allelesOf($locus, $g), $reads($knownBirds))) : [];
            $within = fn(array $pool) => array_filter($vals, fn($v) => !array_diff(self::allelesOf($locus, $v), $pool));
            $reachable = $within($pool);
            // 羽色が2通りに読める個体は、どちらの読み方でも持つアレルだけを「持っている」と数える。それでは足りなければ maybe
            $sure = $knownBirds ? array_merge(...array_map(fn($b) => array_values(array_intersect(...array_merge([self::allelesOf($locus, $b['readings'][0][1][$locus])], array_map(fn($r) => self::allelesOf($locus, $r[1][$locus]), $b['readings'])))), array_values($knownBirds))) : [];
            // どの遺伝子型でも要るアレルがあれば、足りないのはそれ（グリーンの目標は + が要る。+ と組めば足りる tq・aq は挙げない）
            $sets = array_map(fn($v) => self::allelesOf($locus, $v), array_values($reachable ?: $vals));
            $must = array_values(array_unique(isset($sets[1]) ? array_intersect(...$sets) : $sets[0]));
            $needed = $must && ($reachable || array_diff($must, $pool)) ? $must : array_values(array_unique(array_merge(...$sets)));
            $out[] = ['locus' => $locus, 'status' => $reachable ? 'needs_generation' : (count($knownBirds) < count($birds) ? 'unknown' : 'absent'),
                'alleles' => $reachable ? $needed : array_values(array_diff($needed, $pool)), 'maybe' => $reachable && !$within($sure)];
        }
        return $out;
    }

    /** 目標の羽色に、野生型でない遺伝子型が要る座位と、そのアレル */
    private function wanted(): array
    {
        $loci = AgapornisLoci::genotypeData()['loci'];
        $out = [];
        foreach ($this->want as $locus => $vals) {
            if (in_array(AgapornisLoci::wildGenotype($locus, 'male'), $vals, true)) continue;
            $out[] = ['locus' => $locus, 'alleles' => array_values(array_unique(array_merge(...array_map(fn($v) => $loci[$locus]['genotypes'][$v]['mutant'], $vals))))];
        }
        return $out;
    }

    /** 間の世代の組を比べるとき、子どうしから目標が出るかを確かめる回数の上限（大きな群れで計算を止めないため。越えたら、残りは出ないものとして並べる） */
    private const REACH_CHECKS = 1000000;
    /** 1番目の組の候補（並びが同じ組）を試す数 */
    private const FIRST_TRIES = 6;
    /** 最後の組が近親か禁止になるときに、1番目の組の候補を試し直す数 */
    private const WIDE_TRIES = 100;

    /** 組の子がとりうる遺伝子型の、目標の座位 $locus での出方の番号（kids の添字）。出方が同じ組は同じ番号 */
    private function kidsAt(string $locus, array $m, array $f): int
    {
        $key = $locus . '|' . $m['at'][$locus] . '|' . $f['at'][$locus];
        if (isset($this->kidsId[$key])) return $this->kidsId[$key];
        $out = [[], []];
        foreach ($m['readings'] as $x) foreach ($f['readings'] as $y) {
            $cross = GeneticsCalculator::crossTable()[$locus][$x[1][$locus]][$y[1][$locus]];
            foreach (['male', 'female'] as $i => $sex) $out[$i] += $cross[$sex];
        }
        return $this->kidsId[$key] = $this->kidId(array_map(function (array $g): array { $k = array_map('strval', array_keys($g)); sort($k); return $k; }, $out));
    }

    /** 1つの座位での出方 [息子の遺伝子型, 娘の遺伝子型] の番号 */
    private function kidId(array $out): int
    {
        $id = array_search($out, $this->kids, true);
        if ($id === false) { $id = count($this->kids); $this->kids[] = $out; }
        return $id;
    }

    /** 組の子がとりうる遺伝子型 [座位 => [息子の遺伝子型, 娘の遺伝子型]] */
    private function youngOf(array $m, array $f): array
    {
        $out = [];
        foreach ($this->want as $locus => $_) $out[$locus] = $this->kids[$this->kidsAt($locus, $m, $f)];
        return $out;
    }

    /** 座位 $locus の出方 $a の子と $b の子を掛けて、目標の遺伝子型が出るか。4ビット: 1 = $a の息子 × $b の娘から息子、2 = 同じく娘、4・8 = 雄と雌を逆にしたとき */
    private function reachAt(string $locus, int $a, int $b): int
    {
        if (isset($this->reach[$locus][$a][$b])) return $this->reach[$locus][$a][$b];
        $vals = $this->want[$locus]; $bits = 0;
        foreach ([[$a, $b], [$b, $a]] as $way => [$x, $y]) {
            foreach ($this->kids[$x][0] as $m) foreach ($this->kids[$y][1] as $f) {
                foreach ($this->locusChance($locus, $m, $f, 'want', fn($g) => in_array($g, $vals, true)) as $sex => $p) if ($p > 0) $bits |= 1 << (2 * $way + $sex);
            }
        }
        return $this->reach[$locus][$a][$b] = $bits;
    }

    /** 組 $a の子と組 $b の子（座位ごとの出方の番号）を選んで掛ければ、目標が出るか。どの座位でも立っているビット（0 = 出ない。3 と重なれば $a の息子 × $b の娘で出る） */
    private function reaches(array $a, array $b): int
    {
        $bits = 15;
        foreach ($a as $locus => $id) { $bits &= $this->reach[$locus][$id][$b[$locus]] ?? $this->reachAt($locus, (int)$id, (int)$b[$locus]); if (!$bits) return 0; }
        return $bits;
    }

    /**
     * 組の子に残すアレル（座位ごと）。$goals のアレルのうち、この組から出るもの。
     * ほかの座位でも、目標に必ず要るアレル（グリーン系の目標の野生型・シーグリーンの tq と aq など）を持たない子が生まれるなら、そのアレルも挙げる。
     * $sex（0 = 息子・1 = 娘）を渡すと、その性別の子だけで見る（伴性の座位では、息子にだけ生まれる遺伝子型がある）
     */
    private function keepOf(array $r, array $birds, array $goals, ?int $sex = null): array
    {
        $loci = AgapornisLoci::genotypeData()['loci'];
        $young = $this->youngOf($birds[$r['male']], $birds[$r['female']]);
        // 子の遺伝子型ごとのアレル（雄と雌）
        $kids = fn(string $locus): array => array_map(fn($g) => $loci[$locus]['genotypes'][$g]['alleles'], $sex === null ? array_merge(...$young[$locus]) : $young[$locus][$sex]);
        $out = [];
        foreach ($r['carries'] as $i) {
            $has = array_values(array_intersect($goals[$i]['alleles'], array_merge([], ...$kids($goals[$i]['locus']))));
            // どの子も1羽では全部を持たないなら、「どれか1つを持つ子」（anyOf）
            if ($has) $out[$goals[$i]['locus']] = ['alleles' => $has, 'anyOf' => !array_filter($kids($goals[$i]['locus']), fn($k) => !array_diff($has, $k))] + $goals[$i];
        }
        foreach ($this->want as $locus => $vals) {
            if (isset($out[$locus])) continue;
            $must = array_unique(array_intersect(...array_merge([$loci[$locus]['genotypes'][$vals[0]]['alleles']], array_map(fn($v) => $loci[$locus]['genotypes'][$v]['alleles'], $vals))));
            $have = array_map(fn($a) => count(array_filter($kids($locus), fn($k) => in_array($a, $k, true))), $must);
            $keep = array_values(array_filter($must, fn($a, $n) => $have[$n] > 0 && $have[$n] < count($kids($locus)), ARRAY_FILTER_USE_BOTH));
            if ($keep) $out[$locus] = ['locus' => $locus, 'alleles' => $keep, 'anyOf' => !array_filter($kids($locus), fn($k) => !array_diff($keep, $k))];
        }
        foreach ($out as $locus => $k) {
            $born = array_unique($sex === null ? array_merge(...$young[$locus]) : $young[$locus][$sex]);
            // 目標が1因子のとき（ダークグリーンなど）は、2因子の子を残すと着かない（2因子どうしからは2因子しか出ない）
            $copies = fn(string $g) => count(array_intersect($loci[$locus]['genotypes'][$g]['alleles'], $k['alleles']));
            if (count($k['alleles']) === 1 && !array_filter($this->want[$locus], fn($v) => $copies($v) !== 1) && array_filter($born, fn($g) => $copies($g) === 2)
                && array_filter($born, fn($g) => $copies($g) === 1)) $k['single'] = true;
            // 残す子と、残さない子が、同じ見た目（隠れた保因）: 見た目では選べない
            $looks = [[], []];
            foreach ($born as $g) $looks[(int)self::keeps($k, $g)][] = $loci[$locus]['genotypes'][$g]['phenoForm'] ?? '';
            if (array_intersect(...$looks)) $k['hidden'] = true;
            $out[$locus] = $k;
        }
        return array_values($out);
    }

    /** 遺伝子型 $g の子が、残すと書いたもの（keepOf の1つ）にあたるか */
    private static function keeps(array $k, string $g): bool
    {
        $own = self::allelesOf($k['locus'], $g); $has = array_intersect($k['alleles'], $own);
        return $has && ($k['anyOf'] || count($has) === count($k['alleles'])) && (empty($k['single']) || count(array_intersect($own, $k['alleles'])) === 1);
    }

    /**
     * 残すと書いたもの（keepOf の形）を持つ子の割合 [読み方の平均, 最小, 最大, [息子のうち, 娘のうち]]。持つかどうかが子で分かれる座位が2つ以上なら、
     * 連鎖があるので座位ごとの確率を掛けず、出さない（null）
     */
    private function keptChance(array $m, array $f, array $carries): array
    {
        $out = [1.0, 1.0, 1.0, [1.0, 1.0]]; $split = 0;
        foreach ($carries as $k) {
            $ok = fn($g) => self::keeps($k, (string)$g);
            $p = 0.0; $all = []; $by = [0.0, 0.0];
            foreach ($m['readings'] as [$mw, $mg]) foreach ($f['readings'] as [$fw, $fg]) {
                $sexes = $this->locusChance($k['locus'], $mg[$k['locus']], $fg[$k['locus']], 'kept' . (int)$k['anyOf'] . (int)!empty($k['single']) . implode(',', $k['alleles']), $ok);
                $all[] = $one = array_sum($sexes) / 2;
                $p += $mw * $fw * $one;
                foreach ($by as $i => $_) $by[$i] += $mw * $fw * $sexes[$i];
            }
            if (min($all) > 1 - 1e-9) continue;
            if ($split++) return [null, 0.0, 0.0, null];
            $out = [$p, min($all), max($all), $by];
        }
        return $out;
    }

    /**
     * 1羽の目標に2種類の変異アレルが要る座位（シーグリーンの tq と aq）は、2組の子に1つずつ受け持たせる: 相手の組から出ないアレルを先に、
     * どちらからも出るなら1組目に先のアレルを当てる。どちらも同じアレルの子ばかり残すと、目標は出ない
     * @return array [1組目の keepOf, 2組目の keepOf]
     */
    private function shareAlleles(array $one, array $two): array
    {
        $loci = AgapornisLoci::genotypeData()['loci'];
        foreach ($one as $i => $a) foreach ($two as $j => $b) {
            if ($a['locus'] !== $b['locus']) continue;
            foreach ($this->want[$a['locus']] as $v) {
                $need = array_values(array_unique($loci[$a['locus']]['genotypes'][$v]['mutant']));
                if (count($need) !== 2) continue 2;   // 同じアレル2本か1本で足りる遺伝子型でも目標になる座位は、分けない
            }
            foreach ([$need, array_reverse($need)] as [$x, $y]) {
                if (in_array($x, $a['alleles'], true) && in_array($y, $b['alleles'], true)) { $one[$i] = ['alleles' => [$x], 'anyOf' => false] + $a; $two[$j] = ['alleles' => [$y], 'anyOf' => false] + $b; break; }
            }
        }
        return [$one, $two];
    }

    /**
     * 最終世代の組（2組の、書いたとおりに残した子どうし）の健康の評価。$a・$b は組（手持ちの個体なら ['bird' => 番号]）、$keep は組ごとの keepOf、
     * $sexes は組ごとの、残す子の性別（0 = 息子・1 = 娘）。carriers は、残すと書いていないのに持つ子が居て、その子だと禁止になる系統（隠れたファローなど）
     */
    private function finalHealth(array $a, array $b, array $birds, array $keep, array $sexes, float $f): array
    {
        $rules = AgapornisLoci::HEALTH_RULES;
        $loci = AgapornisLoci::genotypeData()['loci'];
        $traits = $worse = [];
        foreach ([$a, $b] as $i => $r) {
            if (isset($r['bird'])) { $traits[] = $birds[$r['bird']]['traits']; $worse[] = []; continue; }
            [$m, $d] = [$birds[$r['male']], $birds[$r['female']]];
            $own = $may = [];
            foreach ($rules['lineages'] as $key => $rule) {
                $own[$key] = false;
                foreach ($rule['genes'] as $locus => $alleles) {
                    // 残すと書いたアレルか、どの子も必ず持つアレル
                    foreach ($keep[$i] as $k) if ($k['locus'] === $locus && array_intersect($k['alleles'], $alleles)) $own[$key] = true;
                    // （目標の羽色に出ない座位も見る。INO に隠れるファローも、続けがけに数える）
                    $all = $this->kids[$this->kidsAt($locus, $m, $d)][$sexes[$i]];
                    $with = array_filter($all, fn($g) => (bool)array_intersect($loci[$locus]['genotypes'][$g]['mutant'], $alleles));
                    if ($with && count($with) === count($all)) $own[$key] = true;
                    elseif ($with) $may[$key] = true;
                }
            }
            $of = fn(array $own) => ['gen' => 0, 'lineages' => $own, 'runs' => PairEvaluator::childRuns($m['traits'], $d['traits'], $own), 'parblue' => $m['traits']['parblue'], 'doubleFactor' => false, 'splits' => 0];
            $traits[] = $of($own);
            $worse[] = array_map(fn($key) => $of([$key => true] + $own), array_combine($k = array_keys(array_diff_key($may, array_filter($own))), $k));
        }
        $health = PairEvaluator::judge($traits[0], $traits[1], $f); $carriers = [];
        if ($health['canBreed']) foreach ($worse[0] + $worse[1] as $key => $_) {
            if (!PairEvaluator::judge($worse[0][$key] ?? $traits[0], $worse[1][$key] ?? $traits[1], $f)['canBreed']) $carriers[] = $key;
        }
        return $health + ['carriers' => $carriers];
    }

    /**
     * 間の世代の組: 子どうしを掛ければ目標が出る組を先に、要る遺伝子を持つ子が出やすい順に選ぶ。2組目は、1組目の子と掛けて目標が出て、
     * 最終の組が健康の規則で禁止にならず、血縁が最も薄いもの。どの2組でも次の世代では出ないとき（3世代以上かかる）は、要る遺伝子を多くそろえる組。
     * 以前は、最後に目標が出るかを見ずに並べていて、バイオレットアクアどうしの組（グリーンは決して出ない）を何世代でも勧めた
     */
    private function middlePairs(array $missing): array
    {
        $raise = array_values(array_filter($missing, fn($m) => $m['status'] === 'needs_generation'));
        // 導入が要る座位しか無いときは、いまの個体どうしで進められる世代が無い
        if (!$raise && $missing) return [];
        // 要る変異は、いまの組から出るものも数える（足りない座位だけを見ると、別の雌が持つ優性の変異を忘れ、目標の決して出ない組を勧める）
        $held = array_column($missing, null, 'locus');
        $goals = array_values(array_filter(array_map(fn($w) => $held[$w['locus']] ?? $w, $this->wanted()), fn($g) => ($g['status'] ?? 'needs_generation') === 'needs_generation'));
        foreach ($raise as $g) if (!in_array($g['locus'], array_column($goals, 'locus'), true)) $goals[] = $g;   // 野生型のアレルが足りない座位
        $birds = array_column(array_merge($this->males, $this->females), null, 'id');
        // 導入や記録が要る座位は、いまの個体からは出ないので、目標に着くかの判定から外す
        $loci = array_values(array_diff(array_keys($this->want), array_column(array_filter($missing, fn($m) => $m['status'] !== 'needs_generation'), 'locus')));
        // 子がその座位の要るアレルを1つ以上持つ確率（読み方の平均）
        $carry = function (array $m, array $f, array $goal): float {
            $p = 0.0;
            foreach ($m['readings'] as [$mw, $mg]) foreach ($f['readings'] as [$fw, $fg]) {
                $p += $mw * $fw * array_sum($this->locusChance($goal['locus'], $mg[$goal['locus']], $fg[$goal['locus']], 'carry',
                    fn($g) => (bool)array_intersect(self::allelesOf($goal['locus'], $g), $goal['alleles']))) / 2;
            }
            return $p;
        };
        // [座位ごとの確率, 出る座位]。同じ答えの組は、同じ配列を使う（大きな群れで、メモリの上限を越えないため）
        $same = [];
        $pool = function (array $m, array $f) use ($carry, $goals, &$same): array {
            $p = array_map(fn($g) => $carry($m, $f, $g), $goals);
            return $same[implode('|', $p)] ??= [$p, array_keys(array_filter($p, fn($x) => $x > 0))];
        };
        $blocked = 0; $limited = 0;   // 健康の規則と血縁で外した組。$limited は、血縁は足りていて、続けがけの上限で外した組
        // 進められる組を、雄 × 雌の順に1つずつ出す
        $each = function () use ($pool, $goals, &$blocked, &$limited): \Generator {
            foreach ($this->males as $m) {
                foreach ($this->females as $f) {
                    [$chances, $covered] = $this->byKind["carry|{$m['kind']}|{$f['kind']}"] ??= $pool($m, $f);
                    if (!$covered) continue;
                    $ic = $this->pairs->inbreedingOf($m['id'], $f['id']);
                    $near = $ic >= AgapornisLoci::HEALTH_RULES['inbreeding']['high'];
                    if ($near || !PairEvaluator::judge($m['traits'], $f['traits'], $ic)['canBreed']) { $blocked++; $near || $limited++; continue; }
                    // 持つかどうかが子で分かれる座位が2つ以上なら、連鎖があるので座位ごとの確率を掛けず、確率を出さない
                    $split = array_values(array_filter($covered, fn($i) => $chances[$i] < 1 - 1e-9));
                    yield ['male' => $m['id'], 'female' => $f['id'], 'probability' => count($split) > 1 ? null : $chances[$split[0] ?? $covered[0]], 'f' => $ic, 'carries' => $covered];
                }
            }
        };
        $order = fn($a, $b) => (count($b['carries']) <=> count($a['carries'])) ?: (($b['probability'] ?? 0) <=> ($a['probability'] ?? 0)) ?: ($a['f'] <=> $b['f']);
        // 子の遺伝子型の出方が同じ組（kinds の1つ）ごとに、並びの先頭を持つ。番号は、座位ごとの出方の番号をつないだもの
        $typeOf = function (array $r) use ($birds, $loci): array { $out = []; foreach ($loci as $l) $out[$l] = $this->kidsAt($l, $birds[$r['male']], $birds[$r['female']]); return $out; };
        $types = [];
        foreach ($each() as $r) {
            $this->candidates++;
            $k = implode(',', $typeOf($r)) . ';';
            if (!isset($types[$k]) || $order($r, $types[$k]) < 0) $types[$k] = $r;
        }
        if (!$types) return ['blocked' => $blocked, 'limited' => $limited];
        // 目標が出る相手を持つ組を先に並べる。並びの先のものから確かめ、出す数がそろったら、それより後ろは見ない
        uasort($types, $order);
        $limit = max(self::MIDDLE_PAIRS, self::FIRST_TRIES);
        $good = []; $checks = 0; $last = null;
        foreach ($types as $k => $top) {
            if ($last !== null && $order($top, $last) > 0) break;
            $type = $typeOf($top);
            foreach ($types as $code => $_) {
                if (++$checks > self::REACH_CHECKS) break 2;
                if ($this->reaches($type, array_combine($loci, explode(',', rtrim($code, ';'))))) { $good[$k] = true; break; }
            }
            if ($last === null && count($good) >= $limit) $last = $top;   // 出方の違う組がこれだけあれば、出す分はこの並びまでに入る
        }
        $rows = [];
        foreach ($each() as $r) if (!$good || isset($good[implode(',', $typeOf($r)) . ';'])) self::keepTop($rows, $r, $order, $limit);
        $ties = array_values(array_filter($rows, fn($r) => $order($r, $rows[0]) === 0));
        $keep = fn(array $r): array => $this->keepOf($r, $birds, $goals);
        // $rows に、残すもの（$carries）・そのとおりの子が生まれる割合・健康の評価を添える
        $show = fn(array $rows, array $carries) => array_map(function ($r, $carries) use ($birds) {
            [$m, $d] = [$birds[$r['male']], $birds[$r['female']]];
            [$p, $min, $max, $by] = $this->keptChance($m, $d, $carries);
            return ['carries' => $carries, 'probability' => $p, 'percent' => $p === null ? null : GeneticsCalculator::displayPercent(100 * $p),
                // 息子と娘で割合が違うとき（伴性の座位）は、性別ごとの割合も出す
                'sexPercent' => $by !== null && abs($by[0] - $by[1]) > 1e-9 ? array_map(fn($x) => GeneticsCalculator::displayPercent(100 * $x), $by) : null,
                'range' => $max - $min > 1e-9 ? array_map(fn($x) => GeneticsCalculator::displayPercent(100 * $x), [$min, $max]) : null,
                'health' => PairEvaluator::judge($m['traits'], $d['traits'], $r['f']), 'ifUnknown' => $this->pairs->healthIfUnknown($m['record'], $d['record'], $r['f'])]
                + self::basis($m, $d, array_column($carries, 'locus')) + $r;
        }, $rows, $carries);
        $ids = fn(array $r) => [$r['male'], $r['female']];
        $needsNew = in_array('absent', array_column($missing, 'status'), true);
        // 組が1つだけなら、その組の子どうし（全兄弟）。片方を外から導入するときは、相手が決まらないので近交係数を出さない
        $sibling = fn(array $r) => $needsNew ? null : $this->pairs->offspringInbreeding($ids($r), $ids($r));
        // 最終の組の、組ごとの残す子の性別（1番目の組の息子 × 2番目の組の娘で出るなら [0, 1]、逆でしか出ないなら [1, 0]）と、その子に残すもの
        $kept = function (array $a, array $b) use ($typeOf, $birds, $goals): array {
            $bits = $this->reaches($typeOf($a), $typeOf($b));
            $sexes = $bits && !($bits & 3) ? [1, 0] : [0, 1];
            return [$this->shareAlleles($this->keepOf($a, $birds, $goals, $sexes[0]), $this->keepOf($b, $birds, $goals, $sexes[1])), $sexes];
        };
        $final = fn(array $a, array $b, ?float $f) => $f === null ? null : $this->finalHealth($a, $b, $birds, ...[...$kept($a, $b), $f]);
        // 最終の組: 雄・雌のそれぞれを、何番目の組の、何を持つ子から選ぶか
        $parents = function (array $a, array $b, int $n) use ($kept, $needsNew): ?array {
            if ($needsNew) return null;   // 導入する個体が決まらないうちは、言えない
            [[$one, $two], $sexes] = $kept($a, $b);
            $out = [['pair' => 1, 'carries' => $one], ['pair' => $n, 'carries' => $two]];
            return $sexes[0] ? array_reverse($out) : $out;
        };
        // この最終の組では終われない理由。later: この組からは、まだ目標が出ない（3世代以上かかる）。related: 計画で認める近交係数を越える（その子を登録して計画し直しても、勧めない組）
        $stop = fn(array $a, array $b, ?float $f): ?string => $needsNew ? null : (!$this->reaches($typeOf($a), $typeOf($b)) ? 'later' : ($f >= AgapornisLoci::HEALTH_RULES['inbreeding']['high'] ? 'related' : null));
        // 子どうしでは終われないとき: 子を、手持ちの別の個体（親ではない）に掛ければ、認められる組で目標が出るか
        // （以前は子どうししか見ず、手持ちで出せるのに「血縁の無い個体を導入」と言った）
        $back = function () use ($types, $typeOf, $loci, $birds, $goals, $each, $order, $ids, $show, $keep): ?array {
            $hand = []; $ends = [];   // 手持ちの個体を、その遺伝子型だけを「出方」とする組として扱う
            foreach ($birds as $id => $b) {
                $sex = $b['record']['sex'] === 'male' ? 0 : 1; $type = [];
                foreach ($loci as $l) { $g = [[], []]; $g[$sex] = array_values(array_unique(array_map(fn($r) => (string)$r[1][$l], $b['readings']))); $type[$l] = $this->kidId($g); }
                $hand[$id] = [$type, 1 - $sex, implode(',', $type)];   // 1 - $sex: 残す子の性別
            }
            $kinds = array_column($hand, 0, 2); $checks = 0;
            foreach ($types as $k => $top) foreach ($kinds as $type) {
                if (++$checks > self::REACH_CHECKS) break 2;
                if ($this->reaches($typeOf($top), $type)) { $ends[$k] = true; break; }
            }
            $tries = []; $best = null;
            foreach ($each() as $r) if (isset($ends[implode(',', $typeOf($r)) . ';'])) self::keepTop($tries, $r, $order, self::WIDE_TRIES);
            foreach ($tries as $r) foreach ($hand as $id => [$type, $sex]) {
                if (in_array((string)$id, $ids($r), true) || !$this->reaches($typeOf($r), $type)) continue;
                $f = ($this->pairs->inbreedingOf($r['male'], (string)$id) + $this->pairs->inbreedingOf($r['female'], (string)$id)) / 2;
                if ($f >= AgapornisLoci::HEALTH_RULES['inbreeding']['high'] || ($best && $f >= $best['f'] - 1e-12)) continue;
                $carries = $this->shareAlleles($this->keepOf($r, $birds, $goals, $sex), $this->heldBy($birds[$id]))[0];
                $health = $this->finalHealth($r, ['bird' => (string)$id], $birds, [$carries, []], [$sex, 1 - $sex], $f);
                if ($health['canBreed']) $best = ['r' => $r, 'id' => (string)$id, 'f' => $f, 'health' => $health, 'sex' => $sex, 'carries' => $carries];
            }
            if (!$best) return null;
            $rest = array_slice(array_values(array_filter($tries, fn($r) => $ids($r) !== $ids($best['r']))), 0, self::MIDDLE_PAIRS - 1);
            $parents = [['pair' => 1, 'carries' => $best['carries']], ['bird' => $best['id'], 'carries' => []]];
            return ['finalParents' => $best['sex'] ? array_reverse($parents) : $parents, 'finalStop' => null, 'finalF' => $best['f'], 'siblingF' => null, 'finalHealth' => $best['health'],
                'pairs' => $show(array_merge([$best['r']], $rest), array_merge([$best['carries']], array_map($keep, $rest)))];
        };
        $done = fn(array $plan): array => !$needsNew && ($plan['finalStop'] !== null || !$plan['finalHealth']['canBreed']) ? ($back() ?? $plan) : $plan;
        if ($this->candidates === 1) {
            $only = $rows[0]; $f = $sibling($only);
            return $done(['finalParents' => $parents($only, $only, 1), 'pairs' => $show($rows, [$keep($only)]), 'finalF' => $f, 'siblingF' => $f, 'finalHealth' => $final($only, $only, $f), 'finalStop' => $stop($only, $only, $f)]);
        }
        // 2組目: 1組目の子と掛けて目標が出る・健康の規則で禁止にならない・血縁が最も薄い子が生まれる組。同じなら、並びの先のもの。
        // 並びが同じ1組目の候補ごとに探し、最もよい2組にする（登録の順で1組目を決めると、最終の近交係数が変わる）
        $bestOf = function (array $ties) use ($each, $typeOf, $good, $order, $ids, $final): array {
            $tieTypes = array_map($typeOf, $ties); $best = []; $done = count($ties);   // $done: ここから後ろの候補は、もう調べない
            foreach ($each() as $r) {
                $type = $typeOf($r);
                for ($i = 0; $i < $done; $i++) {
                    $first = $ties[$i];
                    $far = $good && !$this->reaches($tieTypes[$i], $type) ? 1 : 0;
                    // 1組目そのものは飛ばす。もう見つけた組より後になると分かっている組は、血縁を調べない
                    if ($ids($r) === $ids($first) || (isset($best[$i]) && ([$far, 0, 0.0] > $best[$i]['rank'] || ([$far, 0, 0.0] == $best[$i]['rank'] && $order($r, $best[$i]['second']) >= 0)))) continue;
                    $f = $this->pairs->offspringInbreeding($ids($first), $ids($r));
                    if (isset($best[$i]) && [$far, 0, $f] > $best[$i]['rank']) continue;
                    $rank = [$far, $final($first, $r, $f)['canBreed'] ? 0 : 1, $f];
                    if (!isset($best[$i]) || $rank < $best[$i]['rank'] || ($rank == $best[$i]['rank'] && $order($r, $best[$i]['second']) < 0)) $best[$i] = ['rank' => $rank, 'first' => $first, 'second' => $r];
                    if ($best[$i]['rank'] == [0, 0, 0.0]) $done = $i + 1;
                }
            }
            ksort($best);   // 同じ良さなら、並びの先の1組目
            return array_reduce($best, fn($a, $b) => $a === null || $b['rank'] < $a['rank'] ? $b : $a);
        };
        $best = $bestOf($ties);
        // 最後の組が、計画で認める近交係数を越えるか、健康の規則で禁止なら、並びがそれより後の1組目からも探す
        $ends = fn(array $b) => $b['rank'][0] === 0 && $b['rank'][1] === 0 && $b['rank'][2] < AgapornisLoci::HEALTH_RULES['inbreeding']['high'];
        if (!$ends($best)) {
            $more = [];
            foreach ($each() as $r) self::keepTop($more, $r, $order, self::WIDE_TRIES);
            if ($ends($wider = $bestOf($more))) $best = $wider;
        }
        ['first' => $first, 'second' => $second, 'rank' => [, , $f]] = $best;
        $rows = array_values(array_filter($rows, fn($r) => $ids($r) !== $ids($first) && $ids($r) !== $ids($second)));
        $shared = count(array_intersect($ids($first), $ids($second)));
        // 血縁の知らせが出るときは、それも1枠と数える
        $rest = array_slice($rows, 0, max(0, self::MIDDLE_PAIRS - 2 - ($f > 0 ? 1 : 0)));
        $pairs = $show(array_merge([$first, $second], $rest), array_merge($this->shareAlleles($keep($first), $keep($second)), array_map($keep, $rest)));
        return $done(['finalParents' => $parents($first, $second, 2), 'finalStop' => $stop($first, $second, $f), 'pairs' => $pairs, 'finalF' => $f, 'siblingF' => $needsNew ? null : max($sibling($first), $sibling($second)),
            'finalHealth' => $final($first, $second, $f),
            'relatedness' => $f > 0 ? ['kind' => ['related', 'half_siblings', 'full_siblings'][$shared], 'f' => $f] : null]);
    }

    /** 手持ちの個体が持つアレル（shareAlleles の相手の形。シーグリーンの tq をこの個体が持つなら、子には aq を残す） */
    private function heldBy(array $b): array
    {
        return array_map(fn($l) => ['locus' => $l, 'alleles' => self::allelesOf($l, $b['readings'][0][1][$l]), 'anyOf' => false], array_keys($this->want));
    }
}

/**
 * BirdForm - 登録画面の入力から、保存する記録を作る（羽色と遺伝子型の照合・相の並べ方・相の推定）
 *
 * 画面（app.js）と CSV の取り込み（birds.js）は、入力を infer.php の form に送り、返った記録を保存するだけ。
 */
final class BirdForm
{
    private string $sex;
    /** 性別が分かっているか。分からなければ、$sex は、入力した値を読むためだけに使う（伴性の座位の相は決めない） */
    private bool $sexed;
    /** @var array<string, string> 入力した座位 → 遺伝子型（正規の表記） */
    private array $known = [];
    /** @var string[] 「不明」の座位 */
    private array $unknown;
    private string $colour;
    /** 濃さの申告（darkness）が羽色と合わず、使わなかった */
    private bool $darknessRefused = false;
    /** 「不明」の座位の変異は見た目に出ていないと、利用者が確かめた（羽色の一覧に無い組み合わせの個体） */
    private bool $unseen;

    /** @param array $in sex・known（座位 → 遺伝子型。入力した座位だけ）・unknown（「不明」の座位）・colour（色キー。空なら遺伝子型から導く）・
     *   darkness（表の濃さ欄 sf / df。利用者の申告なので、ダークの遺伝子型として記録する。羽色と合わなければ使わない） */
    public function __construct(array $in)
    {
        $this->sexed = in_array($in['sex'] ?? '', ['male', 'female'], true);
        $this->sex = $this->sexed ? $in['sex'] : self::sexOfValues(is_array($in['known'] ?? null) ? $in['known'] : []);
        foreach (is_array($in['known'] ?? null) ? $in['known'] : [] as $locus => $value) {
            $canonical = is_string($value) ? (AgapornisLoci::genotypeData()['loci'][$locus]['genotypes'][$value]['canonical'] ?? null) : null;
            if ($canonical === null || !in_array($canonical, AgapornisLoci::canonicalGenotypes($locus)[$this->sex], true)) throw new InvalidArgumentException('invalid genotype');
            $this->known[$locus] = $canonical;
        }
        $this->unknown = array_values(array_intersect(array_keys(AgapornisLoci::LOCI), is_array($in['unknown'] ?? null) ? array_filter($in['unknown'], 'is_string') : []));
        $this->colour = is_string($in['colour'] ?? null) ? $in['colour'] : '';
        $this->unseen = ($in['unseen'] ?? null) === true;
        $dark = AgapornisLoci::DARKNESS_TO_DARK[is_string($in['darkness'] ?? null) ? $in['darkness'] : ''] ?? null;
        if ($dark === null || isset($this->known['dark'])) return;
        $unknown = $this->unknown;
        $this->known['dark'] = $dark;
        $this->unknown = array_values(array_diff($unknown, ['dark']));
        if ($this->colour === '' || $this->reading() !== null) return;
        unset($this->known['dark']);
        $this->unknown = $unknown;
        $this->darknessRefused = true;
    }

    /** 性別不明の個体に書かれた値の読み方: メスにしか無い値（W を持つ）があればメス、無ければオス */
    private static function sexOfValues(array $known): string
    {
        foreach ($known as $locus => $value) {
            $canonical = is_string($value) ? (AgapornisLoci::genotypeData()['loci'][$locus]['genotypes'][$value]['canonical'] ?? null) : null;
            if ($canonical !== null && !in_array($canonical, AgapornisLoci::canonicalGenotypes($locus)['male'], true)) return 'female';
        }
        return 'male';
    }

    /** 相を記録する組。性別不明なら、Z の組の相は決められない（オスかメスかで染色体の本数が違う） */
    private function phasedGroups(): array
    {
        return array_filter(AgapornisLoci::LINKAGE_GROUPS, fn($cfg) => $this->sexed || !array_filter($cfg['loci'], fn($l) => AgapornisLoci::LOCI[$l]['sex_linked']));
    }

    /**
     * 保存する記録。不明の座位は野生型を仮に入れ、一覧に残す（記録を読む側は一覧で見分ける）。
     * 羽色: 選んだならそれ（記録した遺伝子型と合わなければ reg_color_conflict）。選ばなければ遺伝子型から導く
     * （不明の座位があると導けないので reg_color_required）。
     * @return array ['genotype' => ..., 'observed' => ...] か ['error' => 符号]
     */
    public function record(): array
    {
        $genotype = $this->known;
        foreach ($this->unknown as $l) $genotype[$l] = AgapornisLoci::wildGenotype($l, $this->sex);
        $genotype[AgapornisLoci::RECORD_UNKNOWN_LOCI] = $this->unknown;
        if ($this->colour === '') {
            $flat = $this->overlay([], []);
            $key = AgapornisLoci::findColorKey($flat) ?? '';
            // 一覧に無い組み合わせは、選べる羽色が無い: 不明の座位の変異が見た目に出ていないことを利用者に確かめてから（unseen）記録する
            if ($this->unknown && ($key !== '' || !$this->unseen)) return ['error' => 'reg_color_required'] + ($key === '' ? ['combination' => true] : []);
            return ['genotype' => $genotype, 'observed' => ['baseColor' => $key, 'eyeColor' => AgapornisLoci::eyeOf($flat),
                'darkness' => $this->darkness($flat), 'source' => 'genotype']];
        }
        $flat = $this->reading();
        if ($flat === null) return ['error' => 'reg_color_conflict'];
        // 濃さ欄（sf / df）は「利用者がダークの因子数を申告した」印。ダークを遺伝子型で入力したときだけ書く
        return ['genotype' => $genotype, 'observed' => ['baseColor' => $this->colour, 'eyeColor' => AgapornisLoci::COLOR_DEFINITIONS[$this->colour]['eye'] ?? 'black',
            'darkness' => isset($this->known['dark']) ? $this->darkness($flat) : 'none', 'source' => 'input']];
    }

    /**
     * 選んだ羽色の遺伝子型（隠れたスプリットなし）に、入力した座位を重ねたもの。羽色が変わる入力なら null（スプリットは見た目を変えない）。
     * 羽色がもう一方の読み方とも取れるとき（colourLookalikes: ダーク1因子のグリーン ↔ バイオレット1因子のグリーン）は、
     * 入力したダーク・バイオレットがその読み方と合い、ほかの座位が羽色と合っていれば合っている
     */
    private function reading(): ?array
    {
        $data = AgapornisLoci::genotypeData();
        $byColour = $data['byColor'][$this->colour][$this->sex] ?? null;
        if ($byColour === null) return null;
        $flat = $this->overlay($byColour, []);
        if (AgapornisLoci::findColorKey($flat) === $this->colour) return $flat;
        $reading = $data['colourLookalikes'][$this->colour] ?? null;
        if ($reading === null) return null;
        $others = $flat;
        foreach ($reading as $l => $g) {
            $others[$l] = $byColour[$l] ?? AgapornisLoci::wildGenotype($l, $this->sex);
            if (isset($this->known[$l]) && $this->known[$l] !== AgapornisLoci::canonicalGenotype($l, $g)) return null;
        }
        return AgapornisLoci::findColorKey($others) === $this->colour ? $this->overlay($byColour, $reading) : null;
    }

    /** 全座位の遺伝子型: 入力した座位、読み方の座位、羽色の座位、野生型の順に採る */
    private function overlay(array $byColour, array $reading): array
    {
        $flat = [];
        foreach (array_keys(AgapornisLoci::LOCI) as $l) $flat[$l] = $this->known[$l] ?? $reading[$l] ?? $byColour[$l] ?? AgapornisLoci::wildGenotype($l, $this->sex);
        return $flat;
    }

    /**
     * 家系図に入れる個体の羽色と、書かれた遺伝子型が合うか（登録画面と同じ判定）。性別不明なら、どちらかの性別で合えばよい。
     * 定義に無い羽色は比べられないので、合うとみなす。いまの性別に無い表記の値は比べない
     */
    public static function colourFits(string $sex, array $values, string $colour): bool
    {
        if (!isset(AgapornisLoci::COLOR_DEFINITIONS[$colour])) return true;
        $values = array_filter($values, fn($v, $l) => is_string($v) && isset(AgapornisLoci::genotypeData()['loci'][$l]['genotypes'][$v]), ARRAY_FILTER_USE_BOTH);
        $sexes = in_array($sex, ['male', 'female'], true) ? [$sex] : ['male', 'female'];
        foreach ($sexes as $s) {
            $known = array_filter($values, fn($v, $l) => in_array(AgapornisLoci::canonicalGenotype($l, $v), AgapornisLoci::canonicalGenotypes($l)[$s], true), ARRAY_FILTER_USE_BOTH);
            if (count($sexes) > 1 && count($known) < count($values)) continue;   // この性別ではありえない値がある
            if ((new self(['sex' => $s, 'known' => $known, 'colour' => $colour]))->reading() !== null) return true;
        }
        return false;
    }

    /**
     * 外部のファイルの記録（sex・genotype・observed）の羽色と、書かれている遺伝子型が両立しないか（登録画面が断る食い違いと同じ判定）。
     * 「不明」の座位・書かれていない座位は数えない
     */
    public static function recordClashes(array $bird): bool
    {
        $genotype = is_array($bird['genotype'] ?? null) ? $bird['genotype'] : []; $sex = is_string($bird['sex'] ?? null) ? $bird['sex'] : '';
        $colour = $bird['observed']['baseColor'] ?? null; $unknown = $genotype[AgapornisLoci::RECORD_UNKNOWN_LOCI] ?? null;
        $values = [];
        foreach (array_diff(array_keys(AgapornisLoci::LOCI), is_array($unknown) ? array_filter($unknown, 'is_string') : []) as $l) $values[$l] = GeneticsCalculator::recordLocusGenotype($genotype, $l, $sex);
        return is_string($colour) && !self::colourFits($sex, array_filter($values), $colour);
    }

    private function darkness(array $flat): string
    {
        return AgapornisLoci::genotypeData()['darknessByDark'][$flat['dark']] ?? 'none';
    }

    /** 連鎖する組 → 相の並べ方（各要素は [染色体1, 染色体2|null]）。ヘテロが1座位以下なら1通り */
    private function arrangements(): array
    {
        $data = AgapornisLoci::genotypeData(); $out = [];
        foreach ($this->phasedGroups() as $group => $cfg) {
            $out[$group] = GeneticsCalculator::phaseArrangements($cfg['loci'], array_map(
                fn($l) => $data['loci'][$l]['genotypes'][$this->known[$l] ?? AgapornisLoci::wildGenotype($l, $this->sex)]['alleles'], $cfg['loci']));
        }
        return $out;
    }

    /**
     * 相を選ぶ欄の中身。並べ方が2通り以上ある組だけ。
     * selected は選ばれている並べ方（null は不明）: 利用者が選んだもの（choices。「不明」を選んだなら null）、
     * 親子の記録から1つに決まるもの（estimate は phasePosterior の答え）、保存済みの記録（stored）のハプロタイプが示すもの、の順。
     * どれも、いまの入力の並べ方に無ければ採らない
     */
    public function phases(array $choices = [], array $stored = [], array $estimate = []): array
    {
        $out = [];
        foreach ($this->arrangements() as $group => $arr) {
            if (count($arr) < 2) continue;
            $labels = array_map([GeneticsCalculator::class, 'phaseLabel'], $arr);
            $row = ['loci' => AgapornisLoci::LINKAGE_GROUPS[$group]['loci'], 'labels' => $labels, 'selected' => GeneticsCalculator::storedPhase($group, $stored)];
            if (isset($estimate[$group])) {
                ['consistent' => $consistent, 'informative' => $informative, 'arrangements' => $options] = $estimate[$group];
                usort($options, fn($a, $b) => $b['probability'] <=> $a['probability']);
                $row['estimate'] = ['consistent' => $consistent, 'informative' => $informative, 'fixed' => $informative && $options[0]['probability'] > 1 - 1e-9 && empty($estimate[$group]['noDouble']),
                    'options' => array_map(fn($a) => [$a['label'], $a['percent']], $options)] + array_filter(['noDouble' => !empty($estimate[$group]['noDouble']), 'priorSensitive' => !empty($estimate[$group]['priorSensitive'])]);
                if ($row['estimate']['fixed']) $row['selected'] = $options[0]['label'];
            }
            if (array_key_exists($group, $choices) && ($choices[$group] === null || in_array($choices[$group], $labels, true))) $row['selected'] = $choices[$group];
            if (!in_array($row['selected'], $labels, true)) $row['selected'] = null;
            $out[$group] = $row;
        }
        return $out;
    }

    /**
     * 記録に、連鎖する組のハプロタイプと相の印を書き込む。$phases は phases() の答え。
     * 相を「確定」と書くのは、利用者が選んだとき（$choices）と、選んであった相（$stored）がいまの答えと同じときだけ。
     * 親子の記録から分かる相は、1つに決まっていても書かない: 記録が変われば答えも変わるので、使うたびに KinPhases が求める
     * （以前は書き込んでいて、親を替えても・証拠の子が増えても、古い答えが残った）
     */
    public function withPhase(array $genotype, array $phases, array $choices = [], array $stored = []): array
    {
        foreach ($this->arrangements() as $group => $arr) {
            $row = $phases[$group] ?? null;
            $told = $row === null || array_key_exists($group, $choices) || $row['selected'] === GeneticsCalculator::storedPhase($group, $stored);
            $pick = $row === null ? 0 : ($told ? array_search($row['selected'], $row['labels'], true) : false);
            ['fields' => [$f1, $f2], 'flag' => $flag] = GeneticsCalculator::LINKED_INPUT[$group];
            $genotype[$group] = [$f1 => $arr[(int)$pick][0], $f2 => $arr[(int)$pick][1]];
            $genotype[$flag] = $pick !== false;
        }
        return $genotype;
    }

    /**
     * 1回の問い合わせの答え: 記録（相を書き込み済み）か、保存できない理由（error）と、相を選ぶ欄の中身
     * @param array $kin KinPhases::around の答え: sire・dam（記録か null）・children（[['bird' => 記録, 'mate' => 記録|null, 'mateKey' => 相手の番号|null], ...]）・siblings
     */
    public function answer(array $choices, array $stored, array $kin): array
    {
        $record = $this->record();
        $estimate = isset($record['error']) ? []
            : (new GeneticsCalculator())->phasePosterior(['sex' => $this->sexed ? $this->sex : 'unknown', 'phenotype' => $record['observed'], 'genotype' => $record['genotype']], $kin['sire'], $kin['dam'], $kin['children'], $kin['siblings'] ?? []);
        $phases = $this->phases($choices, $stored, $estimate);
        if (!isset($record['error'])) {
            $record['genotype'] = $this->withPhase($record['genotype'], $phases, $choices, $stored);
            // 定義に無い組み合わせの色の名前（定義にある色は、画面が色キーから各言語で出す）
            if ($record['observed']['baseColor'] === '') $record['name'] = (new BirdRecord(['sex' => $this->sex] + $record))->view()['name'];
        }
        if (!empty($record['combination'])) $record['name'] = (new BirdRecord(['sex' => $this->sex, 'genotype' => $this->known]))->view()['name'];
        return $record + ['phases' => $phases] + ($this->darknessRefused ? ['darknessRefused' => true] : []);
    }
}

/**
 * KinPhases - 登録した個体（か家系図の個体）の、連鎖する座位の並べ方（相）を、親子の記録から求める
 *
 * 相の推定は、記録に書き込まない。使うところ（登録画面・交配計算・繁殖計画・家系図）が、そのたびにここで求める。
 * 記録にあるのは、利用者が選んだ相（確定の印）だけで、それはそのまま使う。
 * 親・相手の並べ方も分からなければ、その親・相手の親子の記録から先に求める。同じ証拠を二重に数えないように、
 * いま求めている個体と共通の子は、そのとき外す（共通の子は phasePosterior が、2羽の並べ方の組ごとに数える）。
 */
final class KinPhases
{
    private const SIDES = ['sire', 'dam'];
    /** 親・相手の並べ方を、その親・相手の親子の記録から求めるのを、何代先まで続けるか。親子のつながりが輪になる血統（戻し交配）でも止まる */
    private const REACH = 2;

    /** @var array<string, array> 番号の鍵 → 記録 */
    private array $birds = [];
    /** @var array<string, string[]> 親の鍵 → 子の鍵 */
    private array $young = [];
    /** @var array<string, array> weights の控え */
    private array $memo = [];
    private GeneticsCalculator $calc;

    /** @param array $birds 個体の一覧（id・sex・genotype・observed・pedigree の sire と dam）。親は、一覧に無い番号でもよい（同じ番号なら同じ1羽） */
    public function __construct(array $birds)
    {
        $this->calc = new GeneticsCalculator();
        $this->calc->priorCheck = false;
        foreach ($birds as $b) if (is_array($b) && ($k = self::key($b['id'] ?? null)) !== null) $this->birds[$k] = $b;
        foreach ($this->birds as $k => $b) foreach (array_unique(array_filter(array_map(fn($s) => $this->parent($k, $s), self::SIDES))) as $p) $this->young[$p][] = $k;
    }

    /** 番号の鍵（数字だけの番号を、PHP が整数の鍵に替えないように）。番号が無ければ null */
    private static function key($id): ?string
    {
        return (is_string($id) || is_int($id)) && (string)$id !== '' ? '#' . $id : null;
    }

    private function parent(string $k, string $side): ?string
    {
        $p = $this->birds[$k]['pedigree'] ?? null;
        return is_array($p) && ($up = self::key($p[$side] ?? null)) !== $k ? $up : null;
    }

    /** 記録（phasePosterior が読む形）。一覧に無い個体は null */
    private function record(?string $k): ?array
    {
        $b = $this->birds[$k ?? ''] ?? null;
        return $b === null ? null : ['sex' => is_string($b['sex'] ?? null) ? $b['sex'] : '', 'phenotype' => AgapornisLoci::observedInput($b['observed'] ?? null), 'genotype' => is_array($b['genotype'] ?? null) ? $b['genotype'] : []];
    }

    /** その個体の相を求めるのに使う親子の記録 ['sire', 'dam', 'children', 'siblings']（phasePosterior の2番目からの引数） */
    public function around($id): array
    {
        $k = self::key($id);
        return $this->kin($k ?? '', [], self::REACH, [$k ?? ''], true);
    }

    /**
     * @param string[] $except 数えない子（鍵）
     * @param string[] $path ここまでに求めている途中の個体（鍵）。その並べ方は、いま求めているものなので使わない
     */
    private function kin(string $k, array $except, int $reach, array $path, bool $rare): array
    {
        [$sire, $dam] = array_map(fn($s) => $this->parent($k, $s), self::SIDES);
        $with = fn(?string $p) => array_values(array_diff($p === null ? [] : $this->young[$p] ?? [], [$k]));
        // 父と母の両方が同じ子だけが、同じ父母の兄弟姉妹。どちらかが分からない子は、分かるほうの親の、ほかの相手との子として数える
        $both = $sire !== null && $dam !== null ? array_values(array_intersect($with($sire), $with($dam))) : [];
        $parent = fn(?string $p) => $this->weighted($p, [$k, ...$both], $reach, $path, $rare);
        $children = [];
        foreach (array_diff($this->young[$k] ?? [], $except) as $c) {
            $mate = $this->parent($c, $this->parent($c, 'sire') === $k ? 'dam' : 'sire');
            $children[] = ['bird' => $this->record($c), 'mateKey' => $mate,
                'mate' => $this->weighted($mate, $mate === null ? [] : array_values(array_intersect($this->young[$mate] ?? [], $this->young[$k])), $reach, $path, $rare)];
        }
        return ['sire' => $parent($sire), 'dam' => $parent($dam), 'children' => $children,
            'siblings' => array_map(fn($c) => $this->record($c), array_values(array_diff($both, $path)))];
    }

    /** 記録に、並べ方の分からない組の確率（weights）を添える。$except の子は数えない */
    private function weighted(?string $k, array $except, int $reach, array $path, bool $rare): ?array
    {
        $rec = $this->record($k);
        if ($rec === null || $reach < 1 || in_array($k, $path, true) || !GeneticsCalculator::openPhases($rec['genotype'], $rec['sex'])) return $rec;
        $path[] = $k; sort($except);
        $memo = implode('|', $path) . '||' . implode('|', $except) . ($rare ? 'r' : '');
        return $rec + ['weights' => $this->memo[$memo] ??= array_map(function (bool $asRare) use ($k, $rec, $except, $reach, $path) {
            $out = [];
            foreach ($this->calc->phasePosterior($rec, ...array_values($this->kin($k, $except, $reach - 1, $path, false))) as $group => $e) if ($e['informative']) $out[$group] = self::rows($e);
            return $out;
        }, $rare ? ['equal' => false, 'rare' => true] : ['equal' => false])];
    }

    /** 並べ方ごとの [染色体1, 染色体2, 確率] */
    private static function rows(array $estimate): array
    {
        return array_map(fn($a) => [$a['haps'][0], $a['haps'][1], $a['probability']], $estimate['arrangements']);
    }

    /**
     * 交配計算と繁殖計画に使う遺伝子型。並べ方の分からない組は、親子の記録から1つに決まればその並べ方（確定）、
     * 決まらなければ並べ方ごとの確率を入れる。何も分からない組・記録どうしが合わない組は、そのまま（並べ方の平均）
     */
    public function genotype($id): array
    {
        $k = self::key($id) ?? '';
        $rec = $this->record($k);
        if ($rec === null) return [];
        $genotype = $rec['genotype'];
        unset($genotype[AgapornisLoci::RECORD_PHASE_WEIGHTS]);
        if (!GeneticsCalculator::openPhases($genotype, $rec['sex'])) return $genotype;
        foreach ($this->calc->phasePosterior($rec, ...array_values($this->kin($k, [], self::REACH, [$k], false))) as $group => $e) {
            if (!$e['informative']) continue;
            $rows = self::rows($e);
            $sure = array_values(array_filter($rows, fn($r) => $r[2] > 1 - 1e-9));
            if (!$sure || !empty($e['noDouble'])) { $genotype = GeneticsCalculator::putPhaseWeights($genotype, $group, $rows); continue; }
            if (GeneticsCalculator::storedPhase($group, $genotype) !== null) continue;
            ['fields' => [$f1, $f2], 'flag' => $flag] = GeneticsCalculator::LINKED_INPUT[$group];
            $genotype = [$group => [$f1 => $sure[0][0], $f2 => $sure[0][1]], $flag => true] + $genotype;
        }
        return $genotype;
    }
}

/**
 * BirdRecord - 保存された個体の記録を読む（座位の遺伝子型・羽色の名前・血統書の確度）、外部のファイルの記録を受け入れる、記録の遺伝子型を編集する
 *
 * 画面は、個体の記録（性別・遺伝子型・羽色・相）を infer.php の records に送り、返った値を表示・保存するだけ。
 */
final class BirdRecord
{
    private array $genotype;
    private string $sex;
    private ?array $observed;
    private string $phenotype;
    /** 羽色の記録を遺伝子型から作り直した（保存してある羽色の名前も、いまの名前に替える） */
    private bool $renamed = false;

    /** @param array $bird sex・genotype・observed（羽色の記録。無ければ null）・phenotype（羽色の名前） */
    public function __construct(array $bird)
    {
        $text = fn($v): string => is_string($v) ? $v : '';
        $this->genotype = is_array($bird['genotype'] ?? null) ? $bird['genotype'] : [];
        $this->sex = $text($bird['sex'] ?? null);
        $this->observed = is_array($bird['observed'] ?? null) ? $bird['observed'] : null;
        $this->phenotype = $text($bird['phenotype'] ?? null);
    }

    // ---- 読む ----

    /** 組のハプロタイプ [1本目, 2本目]。1本目が無ければ null */
    private function haplotypes(string $group): ?array
    {
        [$f1, $f2] = GeneticsCalculator::LINKED_INPUT[$group]['fields'];
        $store = $this->genotype[$group] ?? null;
        if (!is_array($store) || !is_array($store[$f1] ?? null)) return null;
        return [$store[$f1], is_array($store[$f2] ?? null) ? $store[$f2] : []];
    }

    private static function alleleIn(array $haplotype, string $locus): string
    {
        $a = $haplotype[$locus] ?? null;
        return is_string($a) && $a !== '' ? $a : (string)AgapornisLoci::wildAllele($locus);
    }

    private static function wild(string $locus, string $sex): string
    {
        return AgapornisLoci::wildGenotype($locus, $sex === 'female' ? 'female' : 'male');
    }

    private static function info(string $locus, $value): ?array
    {
        return is_string($value) ? (AgapornisLoci::genotypeData()['loci'][$locus]['genotypes'][$value] ?? null) : null;
    }

    private static function isWild(string $locus, string $value): bool
    {
        return $value === '' || !empty(self::info($locus, $value)['wild']);
    }

    /** 座位の遺伝子型（正規の表記）。読み方は GeneticsCalculator::recordLocusGenotype。読めない値はそのまま、どこにも無ければ野生型 */
    public function locus(string $locus): string
    {
        return $this->read($locus) ?? self::wild($locus, $this->sex);
    }

    private function read(string $locus): ?string
    {
        $value = GeneticsCalculator::recordLocusGenotype($this->genotype, $locus, $this->sex) ?? GeneticsCalculator::writtenValue($this->genotype, $locus);
        return is_string($value) ? $value : null;
    }

    /** 全座位の遺伝子型 */
    private function loci(): array
    {
        $flat = [];
        foreach (array_keys(AgapornisLoci::LOCI) as $l) $flat[$l] = $this->locus($l);
        return $flat;
    }

    /**
     * 「不明」と記録した座位の一覧。一覧の無い記録（手で書いたファイル）は null（野生型の値が、確かめたものか分からない）
     */
    private function unknown(): ?array
    {
        $list = $this->genotype[AgapornisLoci::RECORD_UNKNOWN_LOCI] ?? null;
        return is_array($list) ? array_values(array_filter($list, 'is_string')) : null;
    }

    /** 記録に書かれている座位の遺伝子型。書かれていない・「不明」の座位は ''（野生型と読み替えない） */
    public function recorded(string $locus): string
    {
        if (in_array($locus, $this->unknown() ?? [], true)) return '';
        return $this->read($locus) ?? '';
    }

    /**
     * 短い表示: 野生型でない座位の遺伝子型を、正本の座位の順に / でつなぐ。全座位が野生型と記録されていれば WT。
     * 「不明」の座位は数えて ?N を付け、遺伝子型の記録が無い個体は ?（野生型と言い切らない）
     */
    private function short(array $flat): string
    {
        if (!$this->genotype) return '?';
        $unknown = $this->unknown() ?? [];
        $parts = [];
        foreach ($flat as $l => $v) if (!in_array($l, $unknown, true) && !self::isWild($l, $v)) $parts[] = $v;
        if ($unknown) return ($parts ? implode('/', $parts) . ' ' : '') . '?' . count($unknown);
        return $parts ? implode('/', $parts) : 'WT';
    }

    /**
     * 血統書に書く、座位ごとの [遺伝子型, 確度, 出どころ]。記録と見た目を突き合わせる:
     *   見た目から確定し、記録と同じか、記録が無い → その遺伝子型・見た目から確定
     *   記録がある（野生型は、「不明」の一覧を持つ記録のときだけ「確かめた野生型」）→ 記録の遺伝子型・80%。見た目と違うときも「確定」と書かない
     *   見た目に出ない個体が報告されている座位（NON_PENETRANCE_REPORTED）の野生型 → 見た目からは確定と書かない（出どころは look）
     *   どちらも無い → 遺伝子型は空（? と書く。野生型で埋めない）。見た目で2通りまで絞れれば 50
     */
    private function certificate(): array
    {
        static $seen = [];
        $colour = is_string($this->observed['baseColor'] ?? null) ? $this->observed['baseColor'] : '';
        $darkness = is_string($this->observed['darkness'] ?? null) ? strtolower($this->observed['darkness']) : '';
        $sex = $this->sex === 'female' ? 'female' : 'male';
        if (AgapornisLoci::darkUndeclared($this->genotype)) $darkness = '';
        $byLook = $seen["$sex|$colour|$darkness"] ??= array_column(
            (new GenotypeEstimator())->estimate($sex, $colour, 'black', in_array($darkness, ['sf', 'df', 'unknown'], true) ? $darkness : 'none')['loci'] ?? [], null, 'locusKey');
        $rows = [];
        foreach (array_keys(AgapornisLoci::LOCI) as $l) {
            $recorded = $this->recorded($l);
            $confidence = $byLook[$l]['confidence'] ?? 0;
            $known = $confidence === 100 ? $byLook[$l]['genotype'] : '';
            $definite = $recorded !== '' && (!self::isWild($l, $recorded) || $this->unknown() !== null);
            if ($known !== '' && in_array($l, AgapornisLoci::NON_PENETRANCE_REPORTED, true) && self::isWild($l, $known) && ($known === $recorded || !$definite)) $rows[$l] = [$known, 90, 'look'];
            elseif ($known !== '' && ($known === $recorded || !$definite)) $rows[$l] = [$known, 100, 'phenotype'];
            elseif ($definite) $rows[$l] = [$recorded, 80, 'manual'];
            elseif ($confidence > 0) $rows[$l] = ['', $confidence, 'phenotype'];
            else $rows[$l] = ['', 0, 'unknown'];   // 一覧の無い記録の野生型は、確かめたものか分からない: 書かない
        }
        // ダークグリーンに見える個体は「ダーク1因子」か「バイオレット1因子」のどちらか。片方の記録があれば、もう片方も決まる
        $looks = in_array($darkness, ['', 'none'], true) ? AgapornisLoci::colourLookalike($colour) : null;
        foreach ($looks ? [['dark', 'violet'], ['violet', 'dark']] : [] as [$a, $b]) {
            if ($rows[$a][2] !== 'manual' || $rows[$b][0] !== '') continue;
            $fits = array_values(array_filter($looks, fn($look) => $look[$a] === $rows[$a][0]));
            if (count($fits) === 1) $rows[$b] = [$fits[0][$b], 80, 'manual'];
        }
        return $rows;
    }

    /**
     * 画面が表示に使う読み:
     *   loci: 座位 → 遺伝子型、recorded: 座位 → 記録に書かれた遺伝子型（無ければ ''）、short: 短い表示、certificate: 血統書の行、
     *   colour: 遺伝子型から決まる色キー（定義に無ければ null）、name: その色の名前 [ja, en]。
     *   「不明」の座位か読めない値があるとき・遺伝子型の記録が無いときは、色を決めない（どちらも null）
     */
    public function view(): array
    {
        $flat = $this->loci();
        $colour = !$this->genotype || $this->unknown() ? null : AgapornisLoci::resolveColor($flat);
        return [
            'loci' => $flat,
            'recorded' => array_combine(array_keys($flat), array_map([$this, 'recorded'], array_keys($flat))),
            'short' => $this->short($flat),
            'certificate' => $this->certificate(),
            'phaseOpen' => $this->phaseOpen(),
            'colour' => $colour['key'] ?? null,
            'name' => isset($colour['ja'], $colour['en']) ? ['ja' => $colour['ja'], 'en' => $colour['en']] : null,
        ];
    }

    // ---- 直す ----

    /** 遺伝子型から導いた羽色の記録。色の定義に無い組み合わせなら baseColor は空 */
    public function observedFromGenotype(): array
    {
        $flat = $this->loci();
        $key = AgapornisLoci::findColorKey($flat) ?? '';
        return ['baseColor' => $key, 'eyeColor' => AgapornisLoci::eyeOf($flat),
            'darkness' => AgapornisLoci::genotypeData()['darknessByDark'][$flat['dark']] ?? 'none', 'source' => 'genotype'];
    }

    /** 羽色の名前（自由な文字列）から羽色の記録を作る。名前から決められなければ baseColor は空（不明）のまま。グリーンとみなさない */
    private static function observedFromName(string $name): array
    {
        $observed = ['baseColor' => '', 'eyeColor' => 'black', 'darkness' => 'none'];
        if ($name === '') return $observed;
        // 名前の全体が正本の羽色と同じときだけ読む。以前は一部が当たれば読み、「Green split aqua」がアクアに、「DF Violet …」の DF がダーク2因子になった
        $def = AgapornisLoci::COLOR_DEFINITIONS[$key = AgapornisLoci::colorKeyFromName($name)] ?? null;
        if ($def === null) return $observed;
        // 濃さ欄は、利用者が別に申告するもの。名前からは書かない（以前は書いていて、「Dark Green」だけの個体が、バイオレット1因子かもしれないのにダーク1因子と確定した）
        return ['baseColor' => $key, 'eyeColor' => $def['eye'] ?? 'black'] + $observed;
    }

    /** 外部のファイルの記録を、登録と同じ形にそろえる（何度走らせても同じ結果）。書かれていない座位は足さない */
    private function normalize(): void
    {
        $this->observed ??= self::observedFromName($this->phenotype);
        // 申告の無い濃さ欄は、申告なしに戻す
        if (AgapornisLoci::darkUndeclared($this->genotype) && in_array($this->observed['darkness'] ?? null, ['sf', 'df'], true)) $this->observed['darkness'] = 'none';
        $this->dropPartialHaplotypes();
        $this->moveFormKeys();
        $this->alignLinkedLoci();
    }

    /** 並べ方（相）の決まっていない連鎖群。配合計算が並べ方を平均する組と同じ: 2通り以上あり、ハプロタイプで相が確定と記録されていない */
    private function phaseOpen(): array
    {
        return array_values(array_filter(array_keys(AgapornisLoci::LINKAGE_GROUPS), fn($group) =>
            count(GeneticsCalculator::phaseArrangements(AgapornisLoci::LINKAGE_GROUPS[$group]['loci'], $this->pairs($group))) > 1
            && (!is_array($this->genotype[$group] ?? null) || ($this->genotype[GeneticsCalculator::LINKED_INPUT[$group]['flag']] ?? true) === false)));
    }

    /**
     * アレルのそろっていない組のハプロタイプ（手で書いたファイル）は、配合計算が使えない。
     * 欄から読める座位は欄に残し、片方のアレルしか分からない座位は「不明」にして、組を外す（足りないアレルを野生型で埋めない）
     */
    private function dropPartialHaplotypes(): void
    {
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) {
            if (!is_array($this->genotype[$group] ?? null)) continue;
            ['fields' => [$f1, $f2], 'flag' => $flag] = GeneticsCalculator::LINKED_INPUT[$group];
            $has = fn(string $f, string $l): bool => is_string($this->genotype[$group][$f][$l] ?? null) && $this->genotype[$group][$f][$l] !== '';
            $sexLinked = !empty(AgapornisLoci::LOCI[$cfg['loci'][0]]['sex_linked']);
            $single = $sexLinked && ($this->sex === 'female' || ($this->sex !== 'male' && empty($this->genotype[$group][$f2])));
            if ($single && !empty($this->genotype[$group][$f2])) $this->genotype[$group][$f2] = null;   // メスの Z は1本
            $complete = array_filter($cfg['loci'], fn($l) => $has($f1, $l) && ($single || $has($f2, $l)));
            if (count($complete) === count($cfg['loci'])) continue;
            $half = [];
            foreach ($cfg['loci'] as $l) {
                $v = $this->recorded($l); $alleles = self::info($l, $v)['alleles'] ?? [];
                $seen = array_map(fn($f) => $this->genotype[$group][$f][$l], array_filter([$f1, $f2], fn($f) => $has($f, $l)));
                if ($v !== '') $this->genotype[$l] = $v;
                // 欄に値が無い・欄の値とハプロタイプのアレルが食い違う・オスの Z が1本しか書かれていない: 遺伝子型は決まらない
                if ($seen && (array_diff($seen, $alleles) || ($sexLinked && $this->sex === 'male' && count($alleles) === 1))) $half[] = $l;
            }
            unset($this->genotype[$group], $this->genotype[$flag]);
            if (is_array($this->genotype[AgapornisLoci::RECORD_PHASE_WEIGHTS] ?? null)) unset($this->genotype[AgapornisLoci::RECORD_PHASE_WEIGHTS][$group]);
            if ($half) $this->markUnknown($half);
        }
    }

    /** 座位名でない欄（op・cin・vio など）に書かれた値を、座位の欄へ移す */
    private function moveFormKeys(): void
    {
        foreach (array_keys(AgapornisLoci::LOCI) as $l) {
            $others = array_filter(GeneticsCalculator::recordKeys($l), fn($k) => $k !== $l && array_key_exists($k, $this->genotype));
            if (!$others) continue;
            $value = GeneticsCalculator::writtenValue($this->genotype, $l);
            foreach ($others as $k) unset($this->genotype[$k]);
            if (is_string($value)) $this->genotype[$l] = self::info($l, $value)['canonical'] ?? $value;
        }
    }

    /** 組のアレルの組（座位の順）。ハプロタイプがあれば、その向きのまま */
    private function pairs(string $group): array
    {
        $haps = $this->haplotypes($group);
        return array_map(function ($l) use ($haps) {
            if ($haps !== null) return [self::alleleIn($haps[0], $l), self::alleleIn($haps[1], $l)];
            $a = self::info($l, $this->locus($l))['alleles'] ?? [];
            return [$a[0] ?? '', $a[1] ?? $a[0] ?? ''];
        }, AgapornisLoci::LINKAGE_GROUPS[$group]['loci']);
    }

    /** 連鎖する座位の欄を、ハプロタイプに合わせる（欄が無い座位は足さない）。食い違ったままだと、読む順のちがう計算で結果が変わる */
    private function alignLinkedLoci(): void
    {
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) {
            if ($this->haplotypes($group) === null) continue;
            foreach ($cfg['loci'] as $l) {
                if (!empty($this->genotype[$l]) && !in_array($l, $this->unknown() ?? [], true)) $this->genotype[$l] = $this->locus($l);
            }
        }
    }

    /**
     * 外部のファイルの記録: 正本に無い表記の遺伝子型を外し、その座位を「不明」にして、いまの形に直す（野生型へ読み替えない）
     * @return string[] 知らせに出す「座位: 書かれていた値」
     */
    public function import(): array
    {
        $loci = []; $written = [];
        $drop = function (array &$holder, string $key, string $locus, callable $known) use (&$loci, &$written): void {
            $value = $holder[$key] ?? null;
            if ($value === null || $value === '' || $known($value)) return;
            $loci[$locus] = $locus;
            if (!in_array($value, ['unknown', '?'], true)) $written[] = $locus . ': ' . (is_array($value) ? '…' : preg_replace('/^(.{20}).*/us', '$1', is_bool($value) ? var_export($value, true) : (string)$value));
            unset($holder[$key]);
        };
        $data = AgapornisLoci::genotypeData();
        // 性別にありえない値も読まない: メスの伴性のスプリット（+ino）、オスの Z が1本の値（inoW）。メスのホモの表記（inoino）は inoW と読める
        $possible = function (string $l, $v): bool {
            $info = self::info($l, $v);
            if ($info === null || empty(AgapornisLoci::LOCI[$l]['sex_linked'])) return $info !== null;
            return $this->sex === 'female' ? count(array_unique($info['alleles'])) === 1 : ($this->sex !== 'male' || count($info['alleles']) === 2);
        };
        foreach (array_keys(AgapornisLoci::LOCI) as $l) foreach (GeneticsCalculator::recordKeys($l) as $key) $drop($this->genotype, $key, $l, fn($v) => $possible($l, $v));
        // 性別不明の記録で、Z が1本の値（cinW）と2本の値（+op）が混ざる: どちらの性別でも成り立たないので、伴性の座位は読まない
        if (!in_array($this->sex, ['male', 'female'], true)) {
            $z = array_keys(array_filter(AgapornisLoci::LOCI, fn($cfg) => !empty($cfg['sex_linked'])));
            $copies = array_map(fn($l) => ($i = self::info($l, GeneticsCalculator::writtenValue($this->genotype, $l))) && !$i['wild'] ? count($i['alleles']) - (int)(count($i['alleles']) === 2 && $i['alleles'][0] === $i['alleles'][1]) * 2 : 0, $z);
            if (in_array(1, $copies, true) && in_array(2, $copies, true)) foreach ($z as $i => $l) if ($copies[$i]) foreach (GeneticsCalculator::recordKeys($l) as $key) $drop($this->genotype, $key, $l, fn($v) => false);
        }
        // 空の欄は、書き忘れか「分からない」。野生型と読まず、ほかの書き方にも無ければ「不明」にする
        foreach (array_keys(AgapornisLoci::LOCI) as $l) {
            if (in_array('', array_map(fn($key) => $this->genotype[$key] ?? null, GeneticsCalculator::recordKeys($l)), true) && GeneticsCalculator::recordLocusGenotype($this->genotype, $l, $this->sex) === null) $loci[$l] = $l;
        }
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) {
            foreach (GeneticsCalculator::LINKED_INPUT[$group]['fields'] as $f) {
                if (!is_array($this->genotype[$group][$f] ?? null)) continue;
                foreach ($cfg['loci'] as $l) $drop($this->genotype[$group][$f], $l, $l, fn($v) => is_string($v) && isset(AgapornisLoci::LOCI[$l]['alleles'][$v]));
            }
        }
        // 正本に無い欄（座位名の書き誤りなど）: どの座位のつもりだったかは分からない。外して知らせ、書かれていない座位を野生型と読まない
        $strange = array_diff(array_map('strval', array_keys($this->genotype)), GeneticsCalculator::recordFields());
        foreach ($strange as $key) {
            $written[] = preg_replace('/^(.{20}).*/us', '$1', $key) . ': ' . (is_scalar($this->genotype[$key]) ? preg_replace('/^(.{20}).*/us', '$1', (string)$this->genotype[$key]) : '…');
            unset($this->genotype[$key]);
        }
        $colour = $this->observed['baseColor'] ?? '';
        if ($colour !== '' && !(is_string($colour) && isset(AgapornisLoci::COLOR_DEFINITIONS[$colour]))) {
            $written[] = 'baseColor: ' . (is_scalar($colour) ? preg_replace('/^(.{20}).*/us', '$1', (string)$colour) : '…');
            $this->observed['baseColor'] = '';
        }
        $this->normalize();
        // 「不明」の一覧が無く、書かれていない座位の変異が羽色に出ている: 野生型と読むと、羽色と食い違う（パリッドの続けがけが数えられない）
        if ($this->genotype && $this->unknown() === null) {
            $look = AgapornisLoci::COLOR_DEFINITIONS[$this->observed['baseColor'] ?? '']['genotype'] ?? [];
            foreach ($look as $l => $v) if ($this->recorded($l) === '' && !self::isWild($l, (string)$v)) $loci[$l] = $l;
        }
        if ($loci || $strange) $this->markUnknown(array_values($loci));
        return $written;
    }

    /** 座位を「不明」にする。「不明」の一覧が無い記録では、野生型の座位も確かめた値か分からないので、一緒に不明にする */
    private function markUnknown(array $loci): void
    {
        $open = $this->unknown() ?? $this->unverified();
        foreach ($loci as $l) $this->genotype[$l] = self::wild($l, $this->sex);
        $this->genotype[AgapornisLoci::RECORD_UNKNOWN_LOCI] = array_values(array_unique([...$open, ...$loci]));
    }

    /** 記録が無いか、野生型と書かれている座位 */
    private function unverified(): array
    {
        return array_values(array_filter(array_keys(AgapornisLoci::LOCI), fn($l) => self::isWild($l, $this->recorded($l))));
    }

    /**
     * 家系図の入力画面で直した遺伝子型。直した欄だけを反映し、ほかは元の記録のまま残す。
     * 直した座位を含む連鎖群のハプロタイプ・相・相の確率は、直した値と食い違うので捨てる。
     * @param array $values 座位 → 画面の値（'' は不明）
     * @param string[] $changed 直した座位
     * @param string $sex 直したあとの性別（替わったら、伴性の座位も画面の値にする）
     * @param bool $registered 登録から入れた個体か
     */
    public function edit(array $values, array $changed, string $sex, bool $registered): array
    {
        $value = fn(string $l): string => self::info($l, $values[$l] ?? null)['canonical'] ?? '';
        $touched = array_values(array_filter(array_keys(AgapornisLoci::LOCI),
            fn($l) => in_array($l, $changed, true) || ($sex !== $this->sex && !empty(AgapornisLoci::LOCI[$l]['sex_linked']))));
        if (!$touched) return $this->genotype;
        $out = $this->genotype;
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) {
            if (!array_intersect($cfg['loci'], $touched)) continue;
            // 値をハプロタイプにだけ持つ記録は、捨てる前に、触っていない座位の値を座位の欄へ写す
            foreach (array_diff($cfg['loci'], $touched) as $l) if (($v = $this->recorded($l)) !== '') $out[$l] = $v;
            unset($out[$group], $out[GeneticsCalculator::LINKED_INPUT[$group]['flag']]);
            if (is_array($out[AgapornisLoci::RECORD_PHASE_WEIGHTS] ?? null)) unset($out[AgapornisLoci::RECORD_PHASE_WEIGHTS][$group]);
        }
        foreach ($touched as $l) {
            foreach (GeneticsCalculator::recordKeys($l) as $k) unset($out[$k]);
            if ($value($l) !== '') $out[$l] = $value($l);
        }
        // 「不明」の一覧: 値を入れた座位は外し、空にした座位は足す。一覧の無い登録の記録は、触っていない野生型の座位を不明として一覧を作る
        if ($this->unknown() !== null || $registered) {
            $was = $this->unknown() ?? $this->unverified();
            $out[AgapornisLoci::RECORD_UNKNOWN_LOCI] = array_values(array_filter(array_keys(AgapornisLoci::LOCI),
                fn($l) => in_array($l, $touched, true) ? $value($l) === '' : in_array($l, $was, true)));
        }
        return $out;
    }

    /**
     * infer.php の records の1件の答え。
     * @param array $in bird（記録）・do: view（読むだけ）/ import（外部のファイルの記録）/ colour（羽色の記録を遺伝子型から作る）
     */
    public static function answer(array $in): array
    {
        $bird = new self(is_array($in['bird'] ?? null) ? $in['bird'] : []);
        $do = $in['do'] ?? 'view';
        if ($do === 'view') return ['view' => $bird->view()];
        $unreadable = $do === 'import' ? $bird->import() : [];
        if ($do === 'colour') [$bird->observed, $bird->renamed] = [$bird->observedFromGenotype(), true];
        return ['record' => $bird->record(), 'unreadable' => $unreadable, 'view' => $bird->view()];
    }

    /** 保存する記録（JSON にしたとき、空の表が配列にならないようにする） */
    public function record(): array
    {
        return ['genotype' => self::asObject($this->genotype), 'observed' => (object)($this->observed ?? []), 'renamed' => $this->renamed];
    }

    /** 空の表を {} にする。「不明」の一覧だけは配列のまま */
    public static function asObject(array $genotype): object
    {
        foreach ($genotype as $key => $value) {
            if (!is_array($value) || $key === AgapornisLoci::RECORD_UNKNOWN_LOCI) continue;
            foreach ($value as $k => $v) if ($v === []) $value[$k] = (object)[];
            $genotype[$key] = $value ?: (object)[];
        }
        return (object)$genotype;
    }
}

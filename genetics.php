<?php
/**
 * Agapornis Geno-Forge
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
    /**
     * 座位の表。遺伝子型の一覧（genotypeOptions）・学術表記（notationOf）・独立な座位（independentLoci）は、この表から作る。
     * alleles: アレル → 番号。0 は野生型。並びは選択肢の順、番号は2つの変異を並べて書く順（tqaq・pldino）。
     * type: 見た目への出方だけ。AR 劣性・AD 優性・AID 不完全優性（伴性かは LINKAGE_GROUPS、変異が2つ以上あるかは alleles が言う）。
     * symbol: 学術表記で変異アレルの前に付ける記号（伴性の座位は Z^。書かなければ無し）
     */
    public const LOCI = [
        'parblue' => ['name'=>['ja'=>'パーブルー','en'=>'Parblue'],'type'=>'AR','symbol'=>'b^','alleles'=>['+'=>0,'aq'=>2,'tq'=>1]],
        'dark' => ['name'=>['ja'=>'ダークファクター','en'=>'Dark Factor'],'type'=>'AID','alleles'=>['d'=>0,'D'=>1]],
        'violet' => ['name'=>['ja'=>'バイオレット','en'=>'Violet'],'type'=>'AID','alleles'=>['v'=>0,'V'=>1]],
        'fallow_pale' => ['name'=>['ja'=>'ペールファロー','en'=>'Pale Fallow'],'type'=>'AR','alleles'=>['+'=>0,'flp'=>1]],
        'fallow_bronze' => ['name'=>['ja'=>'ブロンズファロー','en'=>'Bronze Fallow'],'type'=>'AR','alleles'=>['+'=>0,'flb'=>1]],
        'pied_dom' => ['name'=>['ja'=>'ドミナントパイド','en'=>'Dominant Pied'],'type'=>'AD','alleles'=>['+'=>0,'Pi'=>1]],
        'pied_rec' => ['name'=>['ja'=>'レセッシブパイド','en'=>'Recessive Pied'],'type'=>'AR','alleles'=>['+'=>0,'pi'=>1]],
        'dilute' => ['name'=>['ja'=>'ダイリュート','en'=>'Dilute'],'type'=>'AR','alleles'=>['+'=>0,'dil'=>1]],
        'edged' => ['name'=>['ja'=>'エッジド','en'=>'Edged'],'type'=>'AR','alleles'=>['+'=>0,'Ed'=>1]],
        'orangeface' => ['name'=>['ja'=>'オレンジフェイス','en'=>'Orangeface'],'type'=>'AR','alleles'=>['+'=>0,'of'=>1]],
        // ペールヘッドは常染色体の不完全優性（1因子 SF と2因子 DF で見た目が違う）。Van den Abeele 2016, Lovebirds Compendium pp.325–329。
        // 以前は AR（劣性）としていて、1因子の個体を「見た目に出ないスプリット」として扱っていた。アレルの表記（+・ph）は保存済みの記録との互換のため変えない。
        'pale_headed' => ['name'=>['ja'=>'ペールヘッド','en'=>'Pale Headed'],'type'=>'AID','alleles'=>['+'=>0,'ph'=>1]],
        'ino' => ['name'=>['ja'=>'INO','en'=>'INO'],'type'=>'AR','alleles'=>['+'=>0,'pld'=>1,'ino'=>2]],
        'opaline' => ['name'=>['ja'=>'オパーリン','en'=>'Opaline'],'type'=>'AR','alleles'=>['+'=>0,'op'=>1]],
        'cinnamon' => ['name'=>['ja'=>'シナモン','en'=>'Cinnamon'],'type'=>'AR','alleles'=>['+'=>0,'cin'=>1]],
    ];

    /** 色の規則の中で決まった役を持つ座位。役はここで1度だけ決め、規則は役の名前で引く */
    public const SERIES_LOCUS = 'parblue';      // 基本色の系列（グリーン・アクア・ターコイズ…）を決める
    public const DARKNESS_LOCUS = 'dark';       // 濃さ欄が言う座位
    public const VIOLET_LOCUS = 'violet';       // グリーン系で、濃さと見た目が紛れる
    public const INO_LOCUS = 'ino';             // 出ると、ほかの座位を隠す
    public const SHOWN_OVER_INO = 'cinnamon';   // INO と重なっても見えるユーメラニン変異（出典 p.267 の例外）

    /** 不完全優性の座位の、因子の数の呼び名（色名と選択肢） */
    public const FACTOR_NAMES = [1 => 'SF', 2 => 'DF'];

    /** 旧表記のアレルの綴り → 正規の綴り */
    private const OLD_SPELLINGS = ['edged' => ['ed' => 'Ed']];

    /** 変異アレルが2つ以上ある座位の、アレルごとの名前（座位の名前だけでは、どの変異か分からない） */
    private const ALLELE_NAMES = [
        'parblue' => ['aq' => ['ja' => 'アクア', 'en' => 'Aqua'], 'tq' => ['ja' => 'ターコイズ', 'en' => 'Turquoise']],
        'ino' => ['ino' => ['ja' => 'INO', 'en' => 'INO'], 'pld' => ['ja' => 'パリッド', 'en' => 'Pallid']],
    ];

    /** 変異の名前（変異アレルが1つの座位は座位の名前） */
    public static function alleleName(string $locus, string $allele): array
    {
        return self::ALLELE_NAMES[$locus][$allele] ?? self::LOCI[$locus]['name'];
    }

    /** 名前を並べるときの区切り: 連鎖する座位の組・変異が重なった座位・どれか1つに当たる例。画面の部品にも渡す（GENOTYPE_DATA.joins） */
    public const JOINS = ['list' => ', ', 'linked' => '–', 'mixed' => ' + ', 'any' => ' / ', 'pair' => ' × '];

    /** 名前の組（['ja' => ..., 'en' => ...]）から、画面の言語の名前を選ぶ。その言語の名前が無ければ英語 */
    public static function nameIn(array $names, string $lang): string
    {
        return $names[$lang] ?? $names['en'];
    }

    /** 2因子（変異アレルを2本持つ）か */
    public static function isDoubleFactor(string $locus, string $genotype): bool
    {
        return (self::genotypeData()['loci'][$locus]['genotypes'][$genotype]['dose'] ?? 0) === 2;
    }

    /** 計画の説明に出す遺伝子（['locus' => 座位, 'allele' => アレル|無し, 'genotype' => 遺伝子型|無し]）の名前 */
    public static function geneText(array $gene, string $lang): string
    {
        $names = isset($gene['allele']) ? self::alleleName($gene['locus'], $gene['allele']) : self::LOCI[$gene['locus']]['name'];
        return self::nameIn($names, $lang) . (isset($gene['genotype']) ? ' ' . $gene['genotype'] : '');
    }

    /** 座位の名前を並べる。$join は JOINS の鍵 */
    public static function lociText(array $loci, string $lang, string $join): string
    {
        return implode(self::JOINS[$join], array_map(fn($l) => self::nameIn(self::LOCI[$l]['name'], $lang), $loci));
    }

    /**
     * 結果の近くに出す「記号の見方」の材料。記号と例は LOCI から作るので、変異を足せば説明にも入る
     * @return array ['alleles' => [変異アレルの記号 → 名前], 'wild' => [野生型アレルの記号, ...], 'sexLinked' => [伴性座位の名前, ...],
     *                'pair' => [例の遺伝子型, [アレルの名前, ...]], 'hen' => [野生型の例, 変異の例]]
     */
    public static function notation(string $lang = 'ja'): array
    {
        $alleles = []; $wild = []; $sexLinked = [];
        foreach (self::LOCI as $locus => $cfg) {
            $base = self::wildAllele($locus);
            if (!in_array($base, $wild, true)) $wild[] = $base;
            if (self::isSexLinked($locus)) $sexLinked[] = self::nameIn($cfg['name'], $lang);
            foreach (array_keys($cfg['alleles']) as $a) if ($a !== $base) $alleles[$a] = self::nameIn(self::alleleName($locus, (string)$a), $lang);
        }
        $pair = self::canonicalGenotype(self::SERIES_LOCUS, implode('', array_slice(self::mutantAlleles(self::SERIES_LOCUS), 0, 2)));
        return ['alleles' => $alleles, 'wild' => $wild, 'sexLinked' => $sexLinked,
            'pair' => [$pair, array_map(fn($a) => $alleles[$a], self::splitGenotype(self::SERIES_LOCUS, $pair))],
            'hen' => [self::wildGenotype(self::INO_LOCUS, 'female'), self::canonicalGenotype(self::INO_LOCUS, self::COLOR_NAME_INO_ALLELE . 'W')]];
    }

    /**
     * 座位ごとの遺伝子型の一覧と、その学術表記（LOCI から作る。欄は画面の側が描く）
     * - 常染色体座位: 'options' => [[値, 表記], ...]／伴性座位: 'male' => [...], 'female' => [...]
     * 並び: 野生型 → 変異1つ → 同じ変異2つ → 違う変異2つ。大文字で書く変異（D・V・Pi・Ed）は、野生型の前に書く
     */
    public static function genotypeOptions(): array
    {
        static $all = null;
        if ($all !== null) return $all;
        $all = [];
        foreach (self::LOCI as $locus => $cfg) {
            $wild = (string)self::wildAllele($locus); $mutants = self::mutantAlleles($locus);
            $pairs = [[$wild, $wild]];
            foreach ($mutants as $a) $pairs[] = ctype_upper($a[0]) ? [$a, $wild] : [$wild, $a];
            foreach ($mutants as $a) $pairs[] = [$a, $a];
            $rank = fn($a, $b) => $cfg['alleles'][$a] <=> $cfg['alleles'][$b];
            foreach ($mutants as $i => $a) foreach (array_slice($mutants, $i + 1) as $b) { $two = [$a, $b]; usort($two, $rank); $pairs[] = $two; }
            $row = function (array $pair) use ($locus, $cfg, $wild): array {
                // 不完全優性の座位は、因子の数で見た目が違うので添える
                $factors = self::isIncomplete($locus) ? self::FACTOR_NAMES[count(array_diff($pair, [$wild]))] ?? null : null;
                return [implode('', $pair), self::notationOf($locus, $pair) . ($factors === null ? '' : " ($factors)")];
            };
            if (!self::isSexLinked($locus)) { $all[$locus] = ['options' => array_map($row, $pairs)]; continue; }
            $all[$locus] = ['male' => array_map($row, $pairs), 'female' => array_map(fn($a) => $row([$a, 'W']), [$wild, ...$mutants])];
        }
        return $all;
    }

    /** アレルの組の学術表記（血統書と選択肢が使う）。例: [+, aq] → +/b^aq、[ino, W] → Z^ino/W */
    private static function notationOf(string $locus, array $alleles): string
    {
        $mark = self::LOCI[$locus]['symbol'] ?? (self::isSexLinked($locus) ? 'Z^' : '');
        return implode('/', array_map(fn($a) => $a === 'W' || $a === self::wildAllele($locus) ? $a : $mark . $a, $alleles));
    }

    /**
     * LINKAGE_GROUPS - 連鎖遺伝子群の定義
     *
     * 同一染色体上で連鎖している座位のグループを定義。
     * これらの座位は独立分離せず、組み換え率に基づいて遺伝する。
     *
     * 構造:
     * - sex_linked: 性染色体の組か（書かなければ常染色体）。座位が伴性かも、この組に居るかだけで決まる（isSexLinked）
     * - loci: 連鎖している座位（LOCI の鍵。染色体の上の並び）
     * - fields: 記録の、2本の染色体の欄名 / flag: 記録の、相が分かっている印 / phase: 入力で相を指定する欄名
     */
    public const LINKAGE_GROUPS = [
        'Z_linked' => ['sex_linked' => true, 'loci' => ['cinnamon', 'ino', 'opaline'], 'fields' => ['Z1', 'Z2'], 'flag' => 'phase_known', 'phase' => 'z_phase'],
        'autosomal_1' => ['loci' => ['dark', 'parblue'], 'fields' => ['chr1', 'chr2'], 'flag' => 'phase_known_autosomal_1', 'phase' => 'a1_phase'],
    ];

    /**
     * RECOMBINATION_RATES - 組み換え率の定義
     *
     * 連鎖した座位間の組み換え率を定義。
     * 出典: Lovebirds Compendium (Dirk Van den Abeele, 2016) p.228-231
     *
     * 鍵は、2つの座位をアルファベット順に '-' でつないだもの。読むのは ratePairs() だけ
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

    /** 正しいと分かっている遺伝子型（色の定義・計算の途中の値）のアレル。読めなければ、空と見なさずに例外にする（変異なしと区別できなくなるため） */
    public static function allelesOf(string $locusKey, string $genotype): array
    {
        $alleles = self::splitGenotype($locusKey, $genotype);
        if ($alleles === null) throw new LogicException("Unreadable genotype: {$locusKey} {$genotype}");
        return $alleles;
    }

    /** 座位のアレルの書き方 → アレル（いまの名前と、旧い綴り） */
    private static function spellings(string $locus): array
    {
        $alleles = array_map('strval', array_keys(self::LOCI[$locus]['alleles']));
        return array_combine($alleles, $alleles) + (self::OLD_SPELLINGS[$locus] ?? []);
    }

    /**
     * 遺伝子型文字列をアレル配列に分解する（LOCI のアレル名が唯一の基準）
     * 例: 'Pi+' → ['Pi','+'], 'inoW' → ['ino'], 'tqaq' → ['tq','aq']
     * 解析できない文字列は null を返す。
     */
    public static function splitGenotype(string $locusKey, string $genotype): ?array
    {
        if (!isset(self::LOCI[$locusKey])) return null;
        $spelt = self::spellings($locusKey);
        if (str_ends_with($genotype, 'W')) {
            // W（ヘミ接合）の表記は伴性座位だけ。常染色体の DW・aqW は成り立たない
            if (!self::isSexLinked($locusKey)) return null;
            $a = substr($genotype, 0, -1);
            return isset($spelt[$a]) ? [$spelt[$a]] : null;
        }
        foreach ($spelt as $first => $a) foreach ($spelt as $second => $b) if ($first . $second === $genotype) return [$a, $b];
        return null;
    }

    /**
     * 表現型からダーク因子の遺伝子型を決める（全機能で共通の規則）
     *
     * 1. 濃さ欄（darkness）が sf / df なら、それを優先する（大文字小文字は問わない）。
     * 2. なし・不明・未入力なら、色名の定義（colours() の dark）に従う。
     * 3. 色名に dark の定義がない（INO の色。ダークは INO に隠される）なら判断できないので null を返す。
     *    INO ではダーク因子は黄色の体色に影響せず、腰の青みが濃くなるだけのため
     *    （Van den Abeele, Ornitho-Genetics VZW FAQ, 2023）。
     *
     * ダーク因子は不完全優性で、dd / Dd / DD は見た目で区別できる。
     */
    public static function resolveDarkGenotype(array $phenotype): ?string
    {
        return self::toldDark($phenotype) ?? self::colourForms($phenotype)[0][self::DARKNESS_LOCUS] ?? null;
    }

    /** 濃さ欄が、羽色の定義のダーク因子と合うか。羽色が定義を持たない（INO）か、欄が空なら合う */
    private static function darknessFits(array $phenotype): bool
    {
        $darkness = (string)self::darknessOf($phenotype); $dark = self::colours()[(string)($phenotype['baseColor'] ?? '')]['genotype'][self::DARKNESS_LOCUS] ?? null;
        // 「なし」は「羽色のとおりに読む」と同じ扱い。2通りに読む色では1つに決めていないので、「…として計算」とは言わない（前提 dark_or_violet が知らせる）
        return $dark === null || $darkness === '' || ($darkness === self::DARKNESS_NONE && self::violetLookalike($phenotype) !== null) || self::genotypeData()['darknessByDark'][$dark] === $darkness;
    }

    /**
     * 濃さ欄が、選んだ羽色の定義と合わないところ（計算の「前提」と推定の結果に出す。判定は変えない）。
     * 眼の色は、羽色の定義（eye）と遺伝子型から決まる。入力でも記録でも、別に持たない
     * - dark_conflict: 濃さ欄が定義のダーク因子と違う。to は resolveDarkGenotype が採る方。INO の色はダークを定義に持たないので数えない
     * @return array [['code' => ..., 'colour' => 色キー, 'value' => 入力, 'to' => 採った値], ...]
     */
    public static function phenotypeConflicts(array $phenotype): array
    {
        $colour = (string)($phenotype['baseColor'] ?? '');
        $def = self::colours()[$colour] ?? null;
        if ($def === null || self::darknessFits($phenotype)) return [];
        return [['code' => 'dark_conflict', 'colour' => $colour, 'value' => self::darknessOf($phenotype), 'to' => self::genotypeData()['darknessByDark'][self::resolveDarkGenotype($phenotype)]]];
    }

    /**
     * 表現型から、ありうるダーク因子の遺伝子型の一覧を返す（逆推定用。分からなければ null）。
     * グリーン系で、色名がダーク1因子（Dd）の色のうち VIOLET_LOOKALIKES にあたる色は、見た目だけでは Dd と決まらない
     * （バイオレット1因子のグリーンがダーク1因子のグリーンと、バイオレット2因子のグリーンがバイオレット1因子のダークグリーンと紛れる。
     * Van den Abeele 2016, Lovebirds Compendium pp.554–555。docs/evidence.md 2c 節）。このとき、紛れる相手のダークも返す（相手は violetLookalike が答える）。
     * 濃さ欄で sf / df を明示したときは、利用者の入力としてその1つだけを返す。
     */
    private static function darkGenotypesOfPhenotype(array $phenotype): ?array
    {
        $dark = self::resolveDarkGenotype($phenotype);
        if ($dark === null) return null;
        $other = self::violetLookalike($phenotype);
        return $other === null ? [$dark] : [$dark, $other[self::DARKNESS_LOCUS]];
    }

    /** グリーン系（INO が出ていない）で、色名のダーク・バイオレットが VIOLET_LOOKALIKES の見た目にあたるなら、その鍵（色名のダーク|バイオレット）。でなければ null */
    private static function lookalikeKey(array $phenotype): ?string
    {
        $key = self::greenSeriesDarkVioletKey($phenotype);
        return $key !== null && isset(self::VIOLET_LOOKALIKES[$key]) ? $key : null;
    }

    /** 見た目（羽色か、loci = 遺伝子型の見た目）の座位ごとの遺伝子型。何も見ていない・知らない色なら null。見た目の配列の中の形を知るのは、ここと lookOfGenotype だけ */
    public static function lookGenotype(array $look): ?array
    {
        return ($look['loci'] ?? null) instanceof ArrayObject ? $look['loci']->getArrayCopy()
            : self::definedColours()[(string)($look['baseColor'] ?? '')]['genotype'] ?? null;   // genotypeData の組み立てから呼ばれるので、それを使う colours() は読まない
    }
    /** 遺伝子型の見た目。INO が隠す座位は、羽色の定義と同じく、書いていない扱い */
    public static function lookOfGenotype(array $genotype): array { return ['loci' => new ArrayObject(array_diff_key($genotype, array_flip(self::lociHiddenByIno($genotype))))]; }
    /** 見た目が書いてあるか（知らない色の名前も、書いてある） */
    public static function isLook(array $look): bool { return ($look['baseColor'] ?? '') !== '' || isset($look['loci']); }

    /** 色名の遺伝子型と、座位 → その色に出ている見た目の形（出ていなければ null）を引く関数。知らない色は [null, …] */
    private static function colourForms(array $phenotype): array
    {
        $def = self::lookGenotype($phenotype);
        $loci = self::genotypeData()['loci'];
        return [$def, fn(string $l) => isset($def[$l]) ? ($loci[$l]['genotypes'][$def[$l]]['phenoForm'] ?? null) : null];
    }

    /** 濃さの言葉（大文字・小文字は問わない）が言うダークの遺伝子型。言葉が無い・なし・不明なら null */
    public static function toldDark(array $phenotype): ?string
    {
        return self::DARKNESS_TO_DARK[self::darknessOf($phenotype) ?? self::DARKNESS_NONE] ?? null;
    }

    /** 遺伝子型の、見た目が紛れる2座位（LOOKALIKE_LOCI）の値。書いていない座位は野生型 */
    private static function lookalikeValues(array $genotype): array
    {
        $values = [];
        foreach (self::LOOKALIKE_LOCI as $l) $values[$l] = $genotype[$l] ?? self::wildGenotype($l);
        return $values;
    }

    /** lookalikeValues を、VIOLET_LOOKALIKES の鍵の形にしたもの */
    private static function lookalikeValuesKey(array $genotype): string
    {
        return implode('|', self::lookalikeValues($genotype));
    }

    /** パーブルーの見た目の遺伝子型（スプリット・野生型なら null = グリーン系） */
    private static function parblueLook(array $genotype): ?string
    {
        return self::lociTable()[self::SERIES_LOCUS]['genotypes'][$genotype[self::SERIES_LOCUS] ?? '']['phenoForm'] ?? null;
    }

    private static function sorted(array $names): array { sort($names); return $names; }

    /** 座位の変異アレル（LOCI の順） */
    private static function mutantAlleles(string $locus): array
    {
        return array_values(array_diff(array_map('strval', array_keys(self::LOCI[$locus]['alleles'])), [(string)self::wildAllele($locus)]));
    }

    /** INO（SL ino の見た目が ino だけ）が出ているか */
    public static function inoShown(array $genotype): bool
    {
        $table = self::lociTable()[self::INO_LOCUS]['genotypes'];
        $form = $table[$genotype[self::INO_LOCUS] ?? '']['phenoForm'] ?? null;
        return $form !== null && array_unique($table[$form]['alleles']) === [self::COLOR_NAME_INO_ALLELE];
    }

    /** グリーン系（パーブルーも INO も出ていない）の色名なら、色名のダーク|バイオレット。グリーン系でない・色名が未定義なら null */
    private static function greenSeriesDarkVioletKey(array $phenotype): ?string
    {
        [$def] = self::colourForms($phenotype);
        if ($def === null) return null;
        return self::parblueLook($def) !== null || self::inoShown($def) ? null : self::lookalikeValuesKey($def);
    }

    /**
     * 「ただのグリーン」の見た目か: グリーン系（パーブルーも INO も出ていない）で、色名がダークなし・バイオレットなし、濃さ欄の申告も無い。
     * この見た目の個体はバイオレットを持たない（vv）と読む。出典 Lovebirds Compendium（docs/evidence.md 2c 節）:
     *   p.551 バイオレットを持つグリーンは "a clearly different green colour than the wild type"
     *   pp.554–555 "SF violet green looks practically the same as a D green bird"（バイオレット1因子はダークグリーンの見た目になる）
     * つまりバイオレットを持つ個体は「ただのグリーン」には見えない。ダークグリーンに見える色（VIOLET_LOOKALIKES）・オリーブ・濃さ欄で
     * ダークを申告した個体は、ここに入らない（バイオレットが無いとは言い切らない）。
     */
    private static function looksPlainGreen(array $phenotype): bool
    {
        if (self::toldDark($phenotype) !== null) return false;
        return self::greenSeriesDarkVioletKey($phenotype) === self::lookalikeValuesKey([]);
    }

    /**
     * ユーメラニン（黒い色素）を減らす変異の座位。出典: Van den Abeele (2016) Lovebirds Compendium p.266「Classification of lovebird mutations」
     * の一覧のうち、このシミュレータが扱うもの（SL ino・pallid は ino 座位、marbled は edged 座位）。
     * 出典は、これらどうしの組み合わせを「ほとんど見分けられない」とし、乗換えで成り立つ cinnamon-ino・cinnamon-pallid は
     * 「はっきり見分けられる」として例外にしている（p.267）。docs/evidence.md 2節。
     */
    private const EUMELANIN_LOCI = ['ino', 'cinnamon', 'fallow_pale', 'fallow_bronze', 'dilute', 'edged', 'pied_dom', 'pied_rec'];
    private const EUMELANIN_RECOGNISABLE_COMBINATION = [self::SHOWN_OVER_INO, self::INO_LOCUS];

    /** 羽色の名前かキー → [キー, 定義]。一覧に無ければ定義は null */
    public static function colourNamed(string $name): array
    {
        $key = self::colorKeyFromName($name);
        return [$key, self::colours()[$key] ?? null];
    }

    /** 羽色の一覧に無い色キーで断る理由（空なら、書いていない）。配合・育成計画・推定のどれも、これを返す */
    public static function colourError(string $colour): array
    {
        return ['code' => $colour === '' ? 'colour_missing' : 'colour_unknown', 'value' => $colour];
    }

    /** 濃さの言葉が読めないときの断り（読めれば null）。「自動」と読み替えて計算しない */
    public static function darknessError(string $told): ?array
    {
        return self::darknessOf(['darkness' => $told]) === null ? ['code' => 'darkness_unknown', 'value' => $told] : null;
    }

    /** 使わなかった眼の色の申告 [断りの符号 => 書かれていた値]（書いていない・羽色から決まる眼の色と同じなら空）。羽色が無ければ、合うかを比べられないので「使わなかった欄」 */
    public static function eyeRefused(string $colour, $told): array
    {
        if ($told === null || $told === '' || $told === (self::colours()[$colour]['eye'] ?? null)) return [];
        return $colour === '' ? ['ignored' => 'eyeColor: ' . self::brief($told)] : ['eye_mismatch' => self::brief($told)];
    }

    /** 読めなかった値を、知らせに出す短い文字にする（真偽値は true・false、配列は …） */
    public static function brief($value): string
    {
        return is_scalar($value) ? preg_replace('/^(.{' . self::BRIEF_CHARS . '}).*/us', '$1', is_bool($value) ? var_export($value, true) : (string)$value) ?? '…' : '…';
    }

    /**
     * 羽色の遺伝子型（隠れたスプリットなし）に、確かめた座位を重ねたもの。羽色が変わるなら null（スプリットは見た目を変えない）。
     * 羽色がもう一方の読み方とも取れるとき（violetLookalike: ダーク1因子のグリーン ↔ バイオレット1因子のグリーン）は、
     * 確かめたダーク・バイオレットがその読み方と合い、ほかの座位が羽色と合っていれば合っている
     * @param array $known 座位 → その性別の正規の表記
     */
    public static function colourReading(string $colour, string $sex, array $known): ?array
    {
        $byColour = self::genotypeData()['byColor'][$colour][$sex] ?? null;
        if ($byColour === null) return null;
        $flat = self::overlay($sex, $known, $byColour);
        if (self::findColorKey($flat) === $colour) return $flat;
        $reading = self::violetLookalike(['baseColor' => $colour]);
        if ($reading === null) return null;
        $others = $flat;
        foreach ($reading as $l => $g) {
            $others[$l] = $byColour[$l] ?? self::wildGenotype($l, $sex);
            if (isset($known[$l]) && $known[$l] !== self::canonicalGenotype($l, $g)) return null;
        }
        return self::findColorKey($others) === $colour ? self::overlay($sex, $known, $reading, $byColour) : null;
    }

    /** 全座位の遺伝子型: 書いてある座位を、渡した表の順に採る。どれにも無い座位は野生型 */
    public static function overlay(string $sex, array ...$tables): array
    {
        $flat = [];
        foreach (array_keys(self::LOCI) as $l) {
            foreach ($tables as $t) if (isset($t[$l])) { $flat[$l] = $t[$l]; break; }
            $flat[$l] ??= self::wildGenotype($l, $sex);
        }
        return $flat;
    }

    /**
     * 個体の羽色と、書かれた遺伝子型が合うか。性別不明なら、どちらかの性別で合えばよい。
     * 定義に無い羽色は比べられないので、合うとみなす。その性別に無い表記の値は比べない
     */
    public static function colourFits(string $sex, array $values, string $colour): bool
    {
        if (!isset(self::colours()[$colour])) return true;
        $values = array_filter($values, 'is_string');   // 読めない表記は、下の ofSex が外す
        foreach (self::sexesOf($sex, $values) as $s) {
            $known = array_filter(array_map(fn($l) => self::ofSex($l, $values[$l], $s), array_combine(array_keys($values), array_keys($values))), fn($v) => $v !== null);
            if (self::colourReading($colour, $s, $known) !== null) return true;
        }
        return false;
    }

    /**
     * 外から届いた濃さ（sf / df）を、ダークの遺伝子型として記録に入れてよいか。登録の表も、ファイルの記録も、ここに聞く。
     * 答えは [入れる遺伝子型（入れないなら null）, 使わなかった申告（断りの符号 => 書かれていた値）]
     * @param array $known 記録の、確かめた座位の値
     */
    public static function darkFromTold(array $in, string $colour, string $sex, array $known): array
    {
        $dark = self::toldDark($in); $l = self::DARKNESS_LOCUS;
        if ($dark === null || $dark === ($known[$l] ?? null)) return [null, []];
        if (!isset($known[$l]) && self::colourFits($sex, [$l => $dark] + $known, $colour)) return [$dark, []];
        return [null, ['dark_conflict' => self::brief($in['darkness'])]];
    }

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
        $clear = self::EUMELANIN_RECOGNISABLE_COMBINATION;
        return !array_diff($expressed, $clear) ? [] : $expressed;
    }

    /**
     * グリーン系で紛れる見た目: 色名のダーク|バイオレット → 同じに見えるもう一方のダーク・バイオレット。
     * 出典 Lovebirds Compendium pp.554–555（頁の画像で確認。docs/evidence.md 2c 節）:
     * - "SF violet green looks practically the same as a D green bird" → ダーク1因子のグリーン（Dd・vv）と、バイオレット1因子のグリーン（dd・Vv）
     * - "DF violet green looks like a D green with one violet factor" → バイオレット1因子のダークグリーン（Dd・Vv）と、バイオレット2因子のグリーン（dd・VV）
     * 鍵の側は「似ている先」の色名（ダークグリーン、バイオレットダークグリーン）。値の側の色名（バイオレットグリーン、DFバイオレットグリーン）を
     * 選ぶのは、その個体だという利用者の申告として扱う。
     */
    public const LOOKALIKE_LOCI = [self::DARKNESS_LOCUS, self::VIOLET_LOCUS];
    private const VIOLET_LOOKALIKES = [
        'Dd|vv' => ['dark' => 'dd', 'violet' => 'Vv'],
        'Dd|Vv' => ['dark' => 'dd', 'violet' => 'VV'],
    ];

    /**
     * 羽色名が VIOLET_LOOKALIKES の見た目のとき、もう一方の読み方のダーク・バイオレットの遺伝子型を返す。
     * 濃さ欄で sf / df を明示したとき、紛れない羽色のときは null。交配計算はこの2通りを founderShare の比で平均する。
     */
    public static function violetLookalike(array $phenotype): ?array
    {
        $key = self::lookalikeKey($phenotype);
        return self::toldDark($phenotype) !== null || $key === null ? null : self::VIOLET_LOOKALIKES[$key];
    }

    /** 先祖の分からない個体が、その座位でその遺伝子型である割合。$freq は [アレル => 頻度]（省けば、どのアレルも等しい頻度） */
    public static function founderShare(string $locus, string $genotype, ?array $freq = null): float
    {
        $names = array_map('strval', array_keys(self::LOCI[$locus]['alleles'])); $freq ??= array_fill_keys($names, 1 / count($names));
        $al = self::genotypeData()['loci'][$locus]['genotypes'][$genotype]['alleles'];
        return count($al) === 1 ? $freq[$al[0]] : ($al[0] === $al[1] ? 1 : 2) * $freq[$al[0]] * $freq[$al[1]];
    }

    /** 遺伝子型の見た目が紛れるとき（VIOLET_LOOKALIKES のどちらの側でも）、[同じに見えるもう一方のダーク・バイオレット, 似ている先（ダーク1因子）の側か]。紛れなければ null */
    public static function violetTwin(array $genotype): ?array
    {
        if (self::parblueLook($genotype) !== null || self::inoShown($genotype)) return null;
        $mine = self::lookalikeValues($genotype);
        foreach (self::VIOLET_LOOKALIKES as $key => $other) {
            $first = array_combine(self::LOOKALIKE_LOCI, explode('|', $key));
            if ($mine === $first) return [$other, true];
            if ($mine === $other) return [$first, false];
        }
        return null;
    }

    /**
     * 見た目（羽色・濃さ欄）から、その座位について言えること。見た目を読む規則は、ここだけに書く:
     * 家系推定・見た目からの推定・相の推定・組の評価（sureLoci）・血統書が、どれもこれを引く。
     * @return array|null set = どれかの遺伝子型 / form = 見た目の形がこれ（null は「出ていない」）。何も言えなければ null
     */
    public static function observedLocus(string $locusKey, array $phenotype): ?array
    {
        if ($locusKey === self::DARKNESS_LOCUS) {
            $darks = self::darkGenotypesOfPhenotype($phenotype);
            return $darks === null ? null : ['type' => 'set', 'values' => $darks];
        }
        [$def, $form] = self::colourForms($phenotype);
        if ($def === null) return null;
        // ユーメラニン変異どうしの組み合わせの色は、どの変異が入っているかを見た目から決められない（Compendium p.266）。
        // 読まないのは、その色名に出ている変異の座位だけ。出ていないユーメラニン変異の座位は色名どおり（出ていない）と読む
        // （INO のメスは全身が黄色で、パイド＋シナモンの色には見えない）
        if (in_array($locusKey, self::eumelaninCombination($def), true)) return null;
        if ($locusKey === self::VIOLET_LOCUS) {
            // 因子の数（1因子 Vv・2因子 VV）は見た目で分かる（Compendium p.551・p.558。docs/evidence.md 2c）ので、色名どおりに読む。
            // 例外: グリーン系で紛れる見た目（VIOLET_LOOKALIKES）は、2通りのどちらもありうる
            // 濃さの申告があれば、それと合う読み方だけが残る（ダーク1因子と申告したダークグリーンは、バイオレットを持たない）
            $other = self::violetLookalike(array_diff_key($phenotype, ['darkness' => 1])); $told = self::toldDark($phenotype);
            $reads = array_filter($other === null ? [] : [self::lookalikeValues($def), $other], fn($r) => $told === null || $r[self::DARKNESS_LOCUS] === $told);
            if ($reads) return ['type' => 'set', 'values' => array_column($reads, $locusKey)];
            if ($form($locusKey) === null) {
                // 出ていないと言えるのは、パーブルー系（バイオレットアクアなどが別の色として定義されている）と、
                // 「ただのグリーン」の見た目（looksPlainGreen。バイオレットを持つグリーンはダークグリーンの見た目になる。p.551・pp.554–555）。
                // グリーン系のほかの色（オリーブ・色名のダークと違う濃さを申告した個体）では、無いとは言い切らない
                if (self::parblueLook($def) === null && !self::looksPlainGreen($phenotype)) return null;
            }
        }
        // INO の色: INO で読めない座位だけは、出ていないと読まない（見える座位は色名どおり。docs/evidence.md 2d 節）
        if ($form($locusKey) === null && self::inoShown($def) && in_array($locusKey, self::unreadInIno(), true)) return null;
        return ['type' => 'form', 'value' => $form($locusKey)];
    }

    /** 見た目から、その性別の個体がとりうるその座位の遺伝子型の一覧（observedLocus と合うもの）。見た目からは何も言えなければ null */
    public static function genotypesOfLook(string $locusKey, array $phenotype, string $sex): ?array
    {
        $seen = self::observedLocus($locusKey, $phenotype);
        if ($seen === null || $seen['type'] === 'set') return $seen['values'] ?? null;
        $table = self::genotypeData()['loci'][$locusKey]['genotypes'];
        return array_values(array_filter(self::canonicalGenotypes($locusKey)[$sex], fn($g) => $table[$g]['phenoForm'] === $seen['value']));
    }

    /**
     * この遺伝子型の個体と同じ見た目の個体が、その座位で持ちうる遺伝子型（見た目の読み方は genotypesOfLook。何も言えない座位は、どれでもありうる）
     * @param array|null $told 書かれた羽色と濃さ（baseColor・darkness）。無ければ、遺伝子型の見た目で読む
     * @param callable $may fn(座位, 遺伝子型): bool ダークとバイオレットの紛れ（violetTwin）で、もう片方の座位がその値でありうるか
     */
    public static function genotypesAlike(string $locusKey, array $genotype, string $sex, ?array $told, callable $may): array
    {
        $can = self::genotypesOfLook($locusKey, $told ?? self::lookOfGenotype($genotype), $sex) ?? self::canonicalGenotypes($locusKey)[$sex];
        $twin = in_array($locusKey, self::LOOKALIKE_LOCI, true) ? self::violetTwin($genotype) : null;
        if ($twin === null) return $can;
        $partner = array_values(array_diff(self::LOOKALIKE_LOCI, [$locusKey]))[0];
        return $may($partner, $twin[0][$partner]) ? $can : array_values(array_diff($can, [$twin[0][$locusKey]]));
    }

    /**
     * 紛れる見た目の色で、ダークかバイオレットの片方が確かめてあり、読み方が1つに絞れるとき、その読み方 [座位 => 遺伝子型]。絞れなければ null
     * @param array $values 座位 → 確かめた値
     */
    private static function settledLookalike(string $colourKey, array $values): ?array
    {
        $told = array_intersect_key($values, array_flip(self::LOOKALIKE_LOCI));
        $fits = $told ? array_values(array_filter(self::colourLookalike($colourKey) ?? [], fn($r) => array_intersect_assoc($told, $r) === $told)) : [];
        return count($fits) === 1 ? $fits[0] : null;
    }

    /**
     * 記録の片方の座位と見た目から決まる、紛れる2座位の値（settledLookalike）。濃さの申告があれば、見た目がもう読み分けているので空
     * @param array $look 見た目（GeneticsCalculator::lookOf の形） @param array $values 座位 → 確かめた値
     */
    public static function settledLoci(array $look, array $values): array
    {
        return self::toldDark($look) === null ? self::settledLookalike((string)($look['baseColor'] ?? ''), $values) ?? [] : [];
    }

    /** 色のキーの色が紛れる見た目のとき（濃さ欄なしの violetLookalike）、[色名どおりのダーク・バイオレット, もう一方の読み方] を返す。でなければ null */
    public static function colourLookalike(string $colourKey): ?array
    {
        $other = self::violetLookalike(['baseColor' => $colourKey]);
        if ($other === null) return null;
        $def = self::colours()[$colourKey]['genotype'];
        return [self::lookalikeValues($def), $other];
    }

    /** 羽色の記録（observed）が持つ欄: 羽色のキー・濃さの申告（まだ座位へ移していない記録だけ）・だれが言った羽色か。画面へも渡す（GENOTYPE_DATA.lookFields） */
    public const LOOK_FIELDS = ['baseColor', 'darkness', 'source'];

    /**
     * 羽色の記録の source（だれが言った羽色か）。seen: 利用者が見て選んだ。genotype: 見た目は記録の遺伝子型どおり（遺伝子型から導いたか、
     * 羽色の一覧に無い組み合わせで「不明の座位の変異は見た目に出ていない」と利用者が確かめた）。読むのは GeneticsCalculator::lookOf と、配合計算の親の欄
     */
    public const LOOK_BY = ['seen' => 'input', 'genotype' => 'genotype'];

    /** 羽色の記録（observed）を作る、ただ1つの口。羽色が空なら、出どころは書かない。$by は LOOK_BY の値（ほかの値と、書かれていないときは seen） */
    public static function lookRecord(string $colour, $by = self::LOOK_BY['seen']): array
    {
        return ['baseColor' => $colour] + ($colour === '' ? [] : ['source' => in_array($by, self::LOOK_BY, true) ? $by : self::LOOK_BY['seen']]);
    }

    /** 親の2つの側（父・母の順）: 血統欄の鍵・性別・記号・配合の画面の欄の名前の頭・呼び名の項目。下の一覧は、どれもこの表から引く */
    private const PARENT_ROLES = [
        ['place' => 'sire', 'sex' => 'male', 'mark' => '♂', 'field' => 'f', 'name' => 'father'],
        ['place' => 'dam', 'sex' => 'female', 'mark' => '♀', 'field' => 'm', 'name' => 'mother'],
    ];

    /** 性別（父・母の順）。これ以外の値と空は「性別が分からない」 */
    public const SEXES = [self::PARENT_ROLES[0]['sex'], self::PARENT_ROLES[1]['sex']];

    /** 性別 → 画面と文に出す記号 */
    public const SEX_MARKS = [self::PARENT_ROLES[0]['sex'] => self::PARENT_ROLES[0]['mark'], self::PARENT_ROLES[1]['sex'] => self::PARENT_ROLES[1]['mark']];

    /** 祖先の位置か */
    public static function isAncestor(string $place): bool
    {
        static $places = null;
        $places ??= array_flip(self::ancestorPlaces());
        return isset($places[$place]);
    }

    /** 祖先の位置の一覧（父・母 → 祖父母 → 曾祖父母） */
    public static function ancestorPlaces(): array
    {
        static $places = null;
        if ($places === null) for ($places = $last = self::PARENTS, $n = 1; $n < self::ANCESTOR_DEPTH; $n++) $places = array_merge($places, $last = array_merge(...array_map([self::class, 'parentPlaces'], $last)));
        return $places;
    }

    /** 血統欄に持つ祖先の世代数（曾祖父母まで） */
    public const ANCESTOR_DEPTH = 3;
    /** その位置の [父の位置, 母の位置] */
    public static function parentPlaces(string $place): array { return array_map(fn($side) => self::upPlace($place, $side), self::PARENTS); }

    /** 位置 $place が、位置 $below の先祖の側（か、その位置）か */
    public static function isAbove(string $place, string $below): bool { return strpos($place . '_', $below . '_') === 0; }
    /** その位置が何世代前か（父・母は 1） */
    public static function placeDepth(string $place): int { return count(self::placeSteps($place)); }
    /** 位置を、子の側から1つずつの親の側（sire・dam）に分けたもの @return string[] */
    public static function placeSteps(string $place): array { return explode('_', $place); }
    /** 位置 → [1つ下の位置（父・母の位置なら空）, その個体から見てどちらの親か] */
    public static function placeStep(string $place): array
    {
        $steps = self::placeSteps($place); $side = array_pop($steps);
        return [self::placeOf($steps), $side];
    }
    /** 位置の、親の位置。$place が空なら、父・母の位置そのもの */
    public static function upPlace(string $place, string $side): string { return $place === '' ? $side : $place . '_' . $side; }
    /** placeSteps の逆（子の側からの親の側の並び → 位置） */
    public static function placeOf(array $steps): string { return array_reduce($steps, [self::class, 'upPlace'], ''); }
    /** もう一方の親の側 */
    public static function otherParent(string $side): string { return current(array_diff(self::PARENTS, [$side])); }

    /** 使わなかった値を知らせに出すときの、文字の数 */
    public const BRIEF_CHARS = 20;

    /** もう一方の性別 */
    public static function otherSex(string $sex): string
    {
        return $sex === 'male' ? 'female' : 'male';
    }

    /** 血統欄の名前（sire・dam_sire など）が指す個体の性別 */
    public static function sexOfPlace(string $place): string
    {
        static $of = null;
        return ($of ??= self::placeSex())[self::placeStep($place)[1]];
    }

    /** 配合の画面の、親の欄の名前の頭（f_…・m_…）→ 呼び名の項目 */
    public const PARENT_SIDES = [self::PARENT_ROLES[0]['field'] => self::PARENT_ROLES[0]['name'], self::PARENT_ROLES[1]['field'] => self::PARENT_ROLES[1]['name']];

    /** その性別の親の、欄の頭（f・m） */
    public static function parentSide(string $sex): string { return array_column(self::PARENT_ROLES, 'field', 'sex')[$sex]; }

    /** 親の位置 → 性別。血統欄の鍵（sire・dam）と、配合計算の欄の頭（f・m）。画面も、この表を引く */
    public static function placeSex(): array
    {
        return array_column(self::PARENT_ROLES, 'sex', 'place') + array_column(self::PARENT_ROLES, 'sex', 'field');
    }

    /**
     * この個体でありうる性別の一覧。性別が書いてあればそれだけ。無ければ、書かれた伴性の座位の値から決める:
     * Z が1本の値（inoW・+W）があればメス、2本の値だけならオス、どちらも無ければ両方。Z が1本の値と、2本でなければ書けない値（+ino）が両方あれば、どの性別でも成り立たない（空）。
     * 性別が分からない個体の伴性の座位をどう読むかは、どこもこれを引く（以前は、血統書・健康評価はオスと決め、家系推定は両方で数えていた）
     * @param array $values 座位 → 確かめた値
     */
    public static function sexesOf(string $sex, array $values): array
    {
        if (in_array($sex, self::SEXES, true)) return [$sex];
        $seen = [];
        foreach ($values as $l => $v) if (is_string($v) && ($kind = self::zKind($l, $v)) !== null) $seen[$kind] = $kind;
        sort($seen);
        return self::sexesByZ()[implode(',', $seen)];
    }

    /** 伴性の座位の値の種類: one（Z が1本の値）・two（2本の値）・het（2本でなければ書けない値）。伴性の座位でない・読めない値は null */
    private static function zKind(string $locus, string $value): ?string
    {
        if (!self::isSexLinked($locus) || ($info = self::genotypeData()['loci'][$locus]['genotypes'][$value] ?? null) === null) return null;
        return count($info['alleles']) === 1 ? 'one' : (self::ofSex($locus, $value, 'female') === null ? 'het' : 'two');
    }

    /** 書かれた値の種類の組（名前の順）→ ありうる性別。sexesOf と画面（GenoData.sexesOf）が引く */
    public static function sexesByZ(): array
    {
        $out = ['' => self::SEXES];
        foreach (['het', 'one', 'two'] as $kind) foreach (array_keys($out) as $k) $out[$k === '' ? $kind : "$k,$kind"] = [];
        foreach (array_keys($out) as $k) {
            $has = array_flip(explode(',', $k));
            if ($k !== '') $out[$k] = isset($has['one']) ? (isset($has['het']) ? [] : ['female']) : ['male'];
        }
        return $out;
    }

    /** 伴性の座位の値の種類の表 [座位][遺伝子型 => 種類]（画面へ渡す） */
    public static function zKinds(): array
    {
        $out = [];
        foreach (self::sexLinkedLoci() as $l) foreach (array_keys(self::genotypeData()['loci'][$l]['genotypes']) as $v) $out[$l][$v] = self::zKind($l, (string)$v);
        return $out;
    }

    /** その個体の Z が1本か（メスか、性別が書かれていなくて2本目の記録が無い） */
    public static function hasOneZ(string $sex, bool $second): bool
    {
        return $sex === 'female' || ($sex !== 'male' && !$second);
    }

    /** 親の側（父・母の順）。記録と血統欄の鍵 */
    public const PARENTS = [self::PARENT_ROLES[0]['place'], self::PARENT_ROLES[1]['place']];

    /** 子の位置の名前の頭（うしろは、子の並びの番号）。組み立ては childPlace、読みは childIndex だけ */
    public const CHILD_PLACE = 'offspring_';
    public static function childPlace(int $i): string
    {
        return self::CHILD_PLACE . $i;
    }
    /** 子の位置なら、その番号。子の位置でなければ null */
    public static function childIndex(string $place): ?int
    {
        return preg_match('/^' . self::CHILD_PLACE . '(\d+)$/D', $place, $m) ? (int)$m[1] : null;
    }

    /** 記録に手で書ける、近親の世代数の上限 */
    public const MAX_INBREEDING_GEN = 10;

    /** 個体の状態のうち、繁殖計画の候補から外すもの（血統・一覧には残る）。呼び名は辞書の status_* */
    public const AWAY_STATUSES = ['resting', 'moved', 'dead'];

    /** 目標の子がこの割合以上で生まれる組を「最適」と勧めてよい（ほかの条件は BreedingPlan::optimal） */
    public const OPTIMAL_SHARE = 0.5;
    /** 子の性別の割合（メスの Z と W が半々に伝わる） */
    public const SEX_SHARE = 0.5;

    /** 家系図の子の数の上限（家族推定が受け付ける数。画面の家系図は GENOTYPE_DATA.maxOffspring として同じ値を使う） */
    public const MAX_OFFSPRING = 30;
    /** 家系図1枚に入る個体の数（祖先と子） */
    public static function mapBirds(): int { return self::MAX_OFFSPRING + count(self::ancestorPlaces()); }


    /** 説明で、計画の世代数の例に出す羽色（世代数は PathFinder が答える） */
    public const GENERATION_EXAMPLES = ['green', 'pied_dom_green', 'olive', 'lutino', 'dilute_green', 'pure_white'];

    /** 浮動小数の計算の誤差とみなす、割合・近交係数の差 */
    public const ROUNDING = 1e-9;
    /** 比だけが意味を持つ重みが、ここまで小さくなったら割り直す（倍精度の下限は約 1e-308） */
    public const WEIGHT_FLOOR = 1e-150;
    /** 確率（%）を書くときの小数の桁数と、その桁で書けるいちばん小さい値。0 でも 100 でもない値は、これより 0・100 に近く書かない */
    public const PERCENT_DIGITS = 1;
    /** 近交係数の % の小数の桁。どの画面でも同じ桁で出す（JS は GenoData.percentF） */
    public const F_DIGITS = 2;
    /** 切り捨てる前に求めておく桁（計算の誤差で、境目ちょうどの値が1つ下の数にならないように）。JS へは GENOTYPE_DATA.fSpare で渡す */
    public const F_SPARE = 6;
    /** 割合の数に付ける印（画面へは GENOTYPE_DATA.percentSign で渡す） */
    public const PERCENT_SIGN = '%';
    /** 割合の数に % を付ける。サーバーが作る文は、どれもここで付ける（画面にも、同じ名前の関数がある。辞書の文の中の % は、その文の一部） */
    public static function withSign(string $number): string { return $number . self::PERCENT_SIGN; }

    /** 近交係数（0〜1）の書き方（%）。境目（組の評価の段）に届かない値を、丸めて境目と同じ数に書かないように、切り捨てる。画面は、同じ桁・同じ切り捨ての GenoData.percentF */
    public static function percentF(float $f): string
    {
        return substr(number_format(100 * $f, self::F_DIGITS + self::F_SPARE, '.', ''), 0, -self::F_SPARE);
    }
    public const SMALLEST_PERCENT = 10 ** -self::PERCENT_DIGITS;

    /** 眼の色の既定（赤い眼の変異が出ていない個体） */
    private const EYE_DEFAULT = 'black';

    /** 濃さ欄の値 → ダーク因子の遺伝子型（resolveDarkGenotype と JS の GENOTYPE_DATA.darknessByDark の正本） */
    private const DARKNESS_TO_DARK = ['sf' => 'Dd', 'df' => 'DD'];

    /** 性別・濃さ・相の欄で「言っていない」を表す値（JS には GENOTYPE_DATA.unsaid として渡す） */
    public const UNSAID = 'unknown';

    /** 濃さ欄の「なし」と、何も言っていないと読む言葉（小文字） */
    private const DARKNESS_NONE = 'none';
    private const DARKNESS_UNSAID = ['', self::UNSAID];

    /** 濃さ欄で選べる濃さ */
    public static function darknessChoices(): array { return array_merge([self::DARKNESS_NONE], array_keys(self::DARKNESS_TO_DARK)); }

    /** 濃さ欄に書ける言葉（小文字）→ 濃さ（何も言っていなければ空）。大文字は小文字にして引く（JS には GENOTYPE_DATA.darknessWords として渡す） */
    public static function darknessWords(): array
    {
        $words = self::darknessChoices();
        return array_fill_keys(self::DARKNESS_UNSAID, '') + array_combine($words, $words);
    }

    /** 表の濃さ欄の言葉が言う濃さ。読めない言葉・欄が無いときは null。濃さの言葉を読む所は、ここだけ */
    public static function darknessOf(array $phenotype): ?string
    {
        $told = $phenotype['darkness'] ?? null;
        return is_string($told) ? self::darknessWords()[strtolower(trim($told))] ?? null : null;
    }

    /**
     * 定義に無い組み合わせの色名の部品（この順に並べ、最後に基本色の名前を置く）。
     * allele の変異アレルを、all なら全アレルが、any なら1つでも、het なら一部だけ（ヘテロ）持つと付く（どれかは partMode が決める）。
     * 名前は色の署名（colorSignature）と1対1にする: 署名に入る座位は必ず名前に出し、署名から外れる座位（INO に隠される座位: hiddenByIno）は出さない。
     * INO × バイオレットは AGASSCOM に「見えない」との記述があるが、原データ・原典が未確認（docs/evidence.md、水準 C）。同じ色とは扱わず、名前に出す。ファロー・ダイリュート・エッジドは、隠れる座位（hiddenByIno）として名前に出さない。
     * 鍵: 色のキーの中の、変異の語。albs: ALBS の呼び名（書かなければ、呼び名が無い）。world: 国際名と記号（docs/evidence.md）。onBlue: パーブルー系列での語（key）・名前・ALBS の呼び名。遺伝子型は、座位・アレル・因子から partGenotype が作る
     * with: ヘテロの相手のアレル。シナモンも INO の発現時は付けない（「シナモンイノ」の基本色名になる）。eye: 目の色。
     * 名前は alleleName（座位・アレルの表）から引き、違う言い方をするものだけ name に書く。factor は名前の前に付ける因子の数。
     */
    private const COLOR_NAME_PARTS = [
        // 並びは ALBS の出陳名の語順に合わせる（Pied American Cinnamon・Violet Edged Dilute・Orangefaced Edged Dilute など）
        'opaline' => ['locus' => 'opaline', 'allele' => 'op', 'albs' => 'Opaline'],
        // バイオレットは不完全優性。1因子はただの「バイオレット」、2因子（VV）は別の名前にする（DF violet の呼び方は AGASSCOM の命名表）
        'df_violet' => ['locus' => 'violet', 'allele' => 'V', 'factor' => 2],
        'violet' => ['locus' => 'violet', 'allele' => 'V', 'albs' => 'Violet'],
        'pied_dom' => ['locus' => 'pied_dom', 'allele' => 'Pi', 'albs' => 'Pied'],
        'cinnamon' => ['locus' => 'cinnamon', 'allele' => 'cin', 'albs' => 'American Cinnamon'],
        'pallid' => ['locus' => 'ino', 'allele' => 'pld', 'albs' => 'Australian Cinnamon'],
        // パリッドイノ: pld と ino を1つずつ持つオス（中間の色）。名前はアレルの名前と INO をつないで作る（Pallidino。出典の呼び方と同じ）
        'pallidino' => ['locus' => 'ino', 'allele' => 'pld', 'with' => 'ino'],
        'fallow_pale' => ['locus' => 'fallow_pale', 'allele' => 'flp', 'eye' => 'red'],
        'fallow_bronze' => ['locus' => 'fallow_bronze', 'allele' => 'flb', 'eye' => 'red'],
        'dilute' => ['locus' => 'dilute', 'allele' => 'dil'],
        'pied_rec' => ['locus' => 'pied_rec', 'allele' => 'pi'],
        // 変異の名前は Orangeface、色の名前は形容の形（ALBS の Orangefaced・Yellowfaced）
        'orangefaced' => ['locus' => 'orangeface', 'allele' => 'of', 'albs' => 'Orangefaced', 'name' => ['en' => 'Orangefaced'],
            'onBlue' => ['key' => 'yellowfaced', 'ja' => 'イエローフェイス', 'en' => 'Yellowfaced', 'albs' => 'Yellowfaced']],
        'edged' => ['locus' => 'edged', 'allele' => 'Ed', 'albs' => 'Edged Dilute', 'world' => ['marbled', 'mb']],
        // ペールヘッドも1因子（+ph）と2因子（phph）で見た目が違うので、どちらの名前にも因子の数を書く（以前は2因子がただの「ペールヘッド」で、1因子の個体に選ばれ、2因子として計算されていた）
        'paleheaded' => ['locus' => 'pale_headed', 'allele' => 'ph', 'factor' => 2],
        'sf_paleheaded' => ['locus' => 'pale_headed', 'allele' => 'ph', 'factor' => 1],
    ];

    /**
     * 並んだ3座位の、二重組換えの確率。r12・r23 は隣どうし、r13 は両端の組換え率。
     * 3つの率は |r12 − r23| ≤ r13 ≤ r12 + r23 でなければ同時に成り立たない。外れた値を黙って丸めると、入れた率と違う率で計算する
     */
    private static function doubleRecombination(float $r12, float $r23, float $r13): float
    {
        if ($r13 > $r12 + $r23 + self::ROUNDING || $r13 < abs($r12 - $r23) - self::ROUNDING) throw new DomainException("recombination rates cannot hold together: $r12, $r23, $r13");
        return max(0.0, ($r12 + $r23 - $r13) / 2);
    }

    /** 並んだ3座位の組換え率（隣どうし・隣どうし・両端） */
    public static function ratesOfThree(array $loci): array { return [self::rate($loci[0], $loci[1]), self::rate($loci[1], $loci[2]), self::rate($loci[0], $loci[2])]; }
    /** 並んだ3座位の二重組換えの割合（率の足し引きの、浮動小数の端数は落とす） */
    public static function doubleCrossover(array $loci): float { return round(self::doubleRecombination(...self::ratesOfThree($loci)), 6); }

    /** 色名の基本色を決める INO の発現（ino アレルだけの遺伝子型） */
    public const COLOR_NAME_INO_ALLELE = 'ino';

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

    /** 確度の段階（弱いものほど後）。画面・血統書・README の名前は、辞書の cert_<段階>: 見た目から1つに決まる・見た目のとおりとした値（変異なし。見た目に出ない個体がありうるので、確定とは書かない）・見た目のとおりとした値（変異があってもなくても、差がごく小さい）・記録に書いてある・見た目で2通りまで絞れる・分からない */
    public const CONFIDENCE = ['sure' => 'strong', 'look' => 'partial', 'faint' => 'partial', 'recorded' => 'partial', 'narrowed' => 'partial', 'unknown' => 'none'];

    /**
     * 見た目の観察を外すと家族の食い違いが消えるとき、ありうる説明の文（辞書の鍵）。説明の無い座位は null。
     * 不完全浸透の報告がある座位: 「出ていない」個体が持っているかもしれない。INO と重なっても見える座位（SHOWN_OVER_INO）: INO の個体では見分けにくい（Compendium p.441・p.445。docs/evidence.md 2d 節）
     */
    public static function contradictionNote(string $locus): ?string
    {
        return in_array($locus, self::NON_PENETRANCE_REPORTED, true) ? 'fam_non_penetrance' : ($locus === self::SHOWN_OVER_INO ? 'est_ino_cinnamon' : null);
    }

    /** contradictionNote の座位で、この見た目から読んだ形（$form。null は「出ていない」）が外してよい観察か */
    public static function doubtfulLook(string $locus, ?string $form, array $phenotype): bool
    {
        if ($locus === self::SHOWN_OVER_INO) { [$def] = self::colourForms($phenotype); return $def !== null && self::inoShown($def); }
        return $form === null && in_array($locus, self::NON_PENETRANCE_REPORTED, true);
    }

    /** 見た目が「変異なし」でも、変異を持つかもしれない（不完全浸透の報告がある座位の野生型）。見た目だけからは確定と書かない */
    public static function mayNotShow(string $locus, string $genotype): bool
    {
        return in_array($locus, self::NON_PENETRANCE_REPORTED, true) && self::isWild($locus, $genotype);
    }

    /**
     * 個体の記録（genotype）で、遺伝子型が分からない座位の一覧を入れる欄の名前。
     * この欄がある記録では、一覧に無い座位の値は確かめた遺伝子型（野生型を含む）。欄が無い記録（手で書いたファイル）は区別できない。
     */
    public const RECORD_UNKNOWN_LOCI = 'unknown_loci';
    /** 記録の鍵: 「不明」の座位のうち、変異が見た目に出ていないと利用者が確かめたもの（羽色の一覧に無い組み合わせの個体。羽色は書けない） */
    public const RECORD_UNSEEN_LOCI = 'unseen_loci';
    /** 相の推定（KinPhases）: 対象の父母・子・その相手の先へ、親子のつながりを何段たどるか。数えきれない家族では、これより手前で止める */
    public const PHASE_KIN_REACH = 3;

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
     *   （p.503 は、実物の1羽を "clearly noticeable to the trained eye" と書き、食い違う。有るとも無いとも結論しない）
     * - pied_rec・dilute・fallow_pale・fallow_bronze・edged: p.388 "we can only see the yellow and red psittacine in the plumage" と、
     *   これらがユーメラニン変異であること（p.266）からの推論（直接の記述は無い。利用者の判断で隠す側に入れた、2026-12-07）
     * 見える座位（p.388–391・428・441）: parblue・orangeface・pale_headed・opaline・cinnamon。violet は記述が無く、ここに入れていない。
     */
    public static function hiddenByIno(): array
    {
        // ユーメラニン変異（シナモンは、INO と重なっても見える例外）と、濃さ
        return array_values(array_intersect(array_keys(self::LOCI), [self::DARKNESS_LOCUS, ...array_diff(self::EUMELANIN_LOCI, self::EUMELANIN_RECOGNISABLE_COMBINATION)]));
    }

    /** INO の個体では、出ていないと読めない座位: INO に隠される座位と、見えるかの記述が無いバイオレット（docs/evidence.md 2d 節）。見た目の読み方（observedLocus）と試し交配の助言が引く */
    public static function unreadInIno(): array { return [...self::hiddenByIno(), self::VIOLET_LOCUS]; }

    /** 遺伝子型で INO が出ていれば、INO に隠される座位。出ていなければ空 */
    public static function lociHiddenByIno(array $genotype): array
    {
        return self::inoShown($genotype) ? self::hiddenByIno() : [];
    }

    /** INO 型の表示の優先順（健康評価の文言で、両親のうちより白い系統を示す） */
    private const INO_TYPE_PRIORITY = ['pure_white', 'creamino', 'creamino_seagreen', 'lutino'];

    /**
     * 色の署名（表現している座位の「座位=表現型の形」を LOCI の順に ; でつなぐ）。
     */
    private static function colorSignature(array $genotype): string
    {
        $loci = self::lociTable();
        $formOf = fn(string $locus) => $loci[$locus]['genotypes'][(string)($genotype[$locus] ?? '')]['phenoForm'] ?? null;
        // INO が発現していると、hiddenByIno の座位は色を変えない
        $hidden = self::lociHiddenByIno($genotype);
        $parts = [];
        foreach (array_keys(self::LOCI) as $locus) {
            if (in_array($locus, $hidden, true)) continue;
            $form = $formOf($locus);
            if ($form !== null) $parts[] = $locus . '=' . $form;
        }
        return implode(';', $parts);
    }

    /** 変異の国際名（0）と記号（1）。無ければ null */
    public static function worldWord(string $word, int $at): ?string { return self::COLOR_NAME_PARTS[$word]['world'][$at] ?? null; }

    /** 変異の ALBS の呼び名（COLOR_NAME_PARTS の語から）。無ければ null */
    public static function albsWord(string $word): ?string { return self::COLOR_NAME_PARTS[$word]['albs'] ?? null; }

    /**
     * 組み立てた出陳名の ALBS 区分（ALBS_PEACHFACED_CLASSES の区分名）。当たる区分が無ければ null（AOC）。
     * 名前と区分名を、語の集合で照合する（Medium / Dark は「Medium and Dark 〜」か「〜 - All」の区分に入る）
     */
    private static function albsClass(string $name): ?string
    {
        static $classes = null;   // 語の集合 → [濃さの無い色の区分, Medium / Dark の区分]
        $depths = array_map('strtolower', array_column(self::COLOUR_DARKNESS, 'albs'));
        $norm = function (string $n) use ($depths): array {
            $n = strtolower($n);
            $all = (bool)preg_match('/\s-\s*all$/', $n);
            $w = preg_split('/\s+/', trim(preg_replace('/\s-\s*all$/', '', $n)));
            $core = array_values(array_diff($w, [...$depths, 'and']));
            sort($core);
            return [implode(' ', $core), (bool)array_intersect($depths, $w), $all];
        };
        if ($classes === null) {
            $classes = [];
            foreach (self::ALBS_PEACHFACED_CLASSES as $list) foreach ($list as $class => $spelt) {
                [$class, $spelt] = is_array($spelt) ? [$class, $spelt] : [$spelt, [$spelt]];
                foreach ($spelt as $c) {
                    [$core, $deep, $all] = $norm($c);
                    foreach ([0, 1] as $at) if ($at ? $deep || $all : !$deep) $classes[$core][$at] ??= $class;
                }
            }
        }
        [$core, $deep] = $norm($name);
        return $classes[$core][(int)$deep] ?? null;
    }

    /**
     * 座位ごとの正規の遺伝子型（genotypeOptions から）
     * @return array{male: string[], female: string[]}
     */
    public static function canonicalGenotypes(string $locusKey): array
    {
        $opt = self::genotypeOptions()[$locusKey] ?? [];
        $pick = fn($list) => array_map(fn($o) => (string)$o[0], $list ?? []);
        if (isset($opt['male'])) return ['male' => $pick($opt['male']), 'female' => $pick($opt['female'] ?? [])];
        $all = $pick($opt['options'] ?? []);
        return ['male' => $all, 'female' => $all];
    }

    /** 座位の野生型の遺伝子型（オス/メス） */
    public static function wildGenotype(string $locusKey, string $sex = 'male'): string
    {
        $w = self::wildAllele($locusKey);
        return (self::isSexLinked($locusKey) && $sex === 'female') ? $w . 'W' : $w . $w;
    }

    /** 遺伝子型を正規の表記にそろえる（例: ino+ → +ino、eded → EdEd）。解析できなければそのまま返す。 */
    public static function canonicalGenotype(string $locusKey, string $genotype): string
    {
        return self::genotypeData()['loci'][$locusKey]['genotypes'][$genotype]['canonical'] ?? $genotype;
    }

    /** 野生型か。空の値は野生型、読めない値は野生型ではない */
    public static function isWild(string $locusKey, string $genotype): bool
    {
        return $genotype === '' || !empty(self::genotypeData()['loci'][$locusKey]['genotypes'][$genotype]['wild']);
    }

    /**
     * 記録された表記を、その性別の個体の遺伝子型として読む（正規の表記）。メスの伴性座位のホモの表記（inoino）は inoW。
     * その性別にありえない値（メスの +ino、オスの inoW）・読めない値は null。性別が決まっていなければ、書かれたとおり。
     * 性別による読み替えは、ここ（座位の表の bySex）だけに書く
     */
    public static function ofSex(string $locusKey, string $genotype, string $sex): ?string
    {
        $info = self::genotypeData()['loci'][$locusKey]['genotypes'][$genotype] ?? null;
        return isset($info['bySex']) && in_array($sex, AgapornisLoci::SEXES, true) ? $info['bySex'][$sex] : ($info['canonical'] ?? null);
    }

    /** 伴性の座位の遺伝子型を、その性別の書き方にする表 [性別][座位][遺伝子型 => 書き方。成り立たなければ null] */
    public static function sexForms(): array
    {
        $out = [];
        foreach (self::SEXES as $sex) foreach (self::sexLinkedLoci() as $l) foreach (array_keys(self::genotypeData()['loci'][$l]['genotypes']) as $g) $out[$sex][$l][$g] = self::ofSex($l, (string)$g, $sex);
        return $out;
    }

    /** 連鎖の組の表が、計算の前提に合っているか。合わない表では、誤った確率を黙って出さないように、どの計算も始めない */
    private static function checkGroups(): void
    {
        foreach (self::LOCI as $locus => $def) if (!isset(self::INHERITANCE[$def['type'] ?? ''])) throw new LogicException("no inheritance type for $locus");
        // 子の分布（crossGroup）は、性比 1/2 を伴性の組で1度だけ掛ける
        if (count(array_filter(array_keys(self::LINKAGE_GROUPS), [self::class, 'isSexLinkedGroup'])) !== 1) throw new LogicException('the cross is defined for exactly one sex-linked group');
        // 紛れる2座位を組にした推定（家系・相・ありうる値）は、2つが独立に伝わるものとして掛ける
        $groups = array_map([self::class, 'groupOf'], self::LOOKALIKE_LOCI);   // 組に入らない座位は、座位の名前が返る
        if (count($groups) !== count(array_unique($groups))) throw new LogicException('the joint estimate of ' . implode(' and ', self::LOOKALIKE_LOCI) . ' is defined for unlinked loci');
    }

    /**
     * 計算と検査が引く表。画面へ渡す欄は、PageData::genotypes が決める
     *
     * - loci[座位]: sexLinked / wild{male,female} / genotypes[表記] / byAlleles[アレルの組]
     *     genotypes[表記] = {canonical, bySex{male,female}, alleles, mutant, dose, wild, expressed, phenoForm}（bySex は伴性の座位だけ）
     *     表記は正規形に加えて、並び順違い（ino+）と旧表記（eded）も引けるようにする
     */
    public static function genotypeData(): array
    {
        static $cache = null;
        if ($cache !== null) return $cache;
        $loci = self::lociTable();

        // 色ごとの遺伝子型（伴性メスはヘミ接合）
        $byColor = [];
        foreach (self::definedColours() as $color => $def) {
            $male = $def['genotype'];
            $female = $male;
            foreach ($male as $l => $g) {
                // メスの Z は1本: オスの形の変異アレル（無ければ野生型）を、1本に持つ
                if (!empty($loci[$l]['sexLinked'])) $female[$l] = self::byAlleles($loci[$l], [$loci[$l]['genotypes'][$g]['mutant'][0] ?? self::wildAllele($l)]);
            }
            $byColor[$color] = ['male' => $male, 'female' => $female];
        }

        // INO 型（パーブルー → INO 色）と、色キーの組み立て規則
        $inoByParblue = []; $baseByParblue = []; $darkByParblue = []; $cinnamonInoByParblue = [];
        foreach (self::definedColours() as $color => $def) {
            $g = $def['genotype'];
            $keys = array_keys($g); sort($keys);
            $pb = $g[self::SERIES_LOCUS] ?? null;
            if ($pb === null) continue;
            if ($keys === self::sorted([self::INO_LOCUS, self::SERIES_LOCUS]) && self::inoShown($g)) {
                $inoByParblue[$pb] = (string)$color;
            }
            // シナモンイノ（cinnamon + ino）: INO の発現時にシナモンも出ていれば、基本色はこの色の名前
            if ($keys === self::sorted([self::SHOWN_OVER_INO, self::INO_LOCUS, self::SERIES_LOCUS]) && self::inoShown($g)
                && ($loci[self::SHOWN_OVER_INO]['genotypes'][$g[self::SHOWN_OVER_INO]]['expressed'] ?? false)) {
                $cinnamonInoByParblue[$pb] = (string)$color;
            }
            if ($keys === self::sorted([self::DARKNESS_LOCUS, self::SERIES_LOCUS])) {
                $dose = $loci[self::DARKNESS_LOCUS]['genotypes'][$g[self::DARKNESS_LOCUS]]['dose'] ?? null;
                if ($dose === 0) $baseByParblue[$pb] = (string)$color;
                elseif ($dose !== null) $darkByParblue[$pb][$g[self::DARKNESS_LOCUS]] = (string)$color;
            }
        }
        $inoTypes = [];
        foreach (array_unique([...array_intersect(self::INO_TYPE_PRIORITY, $inoByParblue), ...array_values($inoByParblue)]) as $color) $inoTypes[] = [array_search($color, $inoByParblue, true), $color];   // 優先順に無い色も、最後に入れる
        // 定義に無い組み合わせの色名の規則（部品は COLOR_NAME_PARTS、基本色の名前は colours() から）
        // 見た目（phenoForm）のアレルで判定する（PiPi は Pi+ と同じ）。表現していない遺伝子型（スプリット）は名前に出さない
        $withAllele = function (string $l, $alleles, string $mode, ?string $with = null) use ($loci): array {   // alleles: 1つか、どれでもよい一覧
            return array_values(array_keys(array_filter($loci[$l]['genotypes'], function ($i, $g) use ($alleles, $mode, $with, $l, $loci) {
                if ($i['canonical'] !== $g || !$i['expressed']) return false;
                $look = $i['phenoForm'] !== null ? ($loci[$l]['genotypes'][$i['phenoForm']]['alleles'] ?? $i['alleles']) : $i['alleles'];
                $hits = count(array_filter($look, fn($a) => in_array($a, (array)$alleles, true)));
                if ($mode === 'het') return $hits > 0 && $hits < count($look) && ($with === null || in_array($with, $look, true));
                return $mode === 'any' ? $hits > 0 : $hits === count($look);
            }, ARRAY_FILTER_USE_BOTH)));
        };
        $nameOf = fn(string $color) => self::joinNames([self::definedColours()[$color]]);
        $partName = function (array $part): array {
            $name = self::partName($part);
            $factor = self::FACTOR_NAMES[$part['factor'] ?? 0] ?? null;
            return $factor === null ? $name : self::joinNames([array_fill_keys(self::NAME_LANGUAGES, $factor), $name]);
        };
        $parts = [];
        foreach (self::COLOR_NAME_PARTS as $word => $part) {
            $parts[$word] = [
                'locus' => $part['locus'],
                'genotypes' => $withAllele($part['locus'], $part['allele'], self::partMode($part), $part['with'] ?? null),
                // INO に隠される座位（hiddenByIno）の名前も、INO の発現時は付けない（見た目に出ないので）
                'noIno' => $part['locus'] === self::SHOWN_OVER_INO || in_array($part['locus'], self::hiddenByIno(), true),
                'eye' => $part['eye'] ?? null,
                'name' => $partName($part),
                'onBlue' => $part['onBlue'] ?? null,
            ];
        }
        $baseNames = [];
        foreach ($baseByParblue as $pb => $color) {
            $baseNames[$pb][self::wildGenotype(self::DARKNESS_LOCUS)] = $nameOf($color);
            foreach ($darkByParblue[$pb] ?? [] as $dg => $dc) $baseNames[$pb][$dg] = $nameOf($dc);
        }
        $wildParblue = self::wildGenotype(self::SERIES_LOCUS);
        $colorName = [
            'parts' => $parts,
            'inoNames' => array_map($nameOf, $inoByParblue),
            'cinnamonInoGenotypes' => $withAllele(self::SHOWN_OVER_INO, self::mutantAlleles(self::SHOWN_OVER_INO), 'all'),
            'cinnamonInoNames' => array_map($nameOf, $cinnamonInoByParblue),
            'baseNames' => $baseNames,
            'wildParblue' => $wildParblue,
            'wildDark' => self::wildGenotype(self::DARKNESS_LOCUS),
            'eyeIno' => 'red',
        ];

        $darknessByDark = [self::wildGenotype(self::DARKNESS_LOCUS) => self::DARKNESS_NONE] + array_flip(self::DARKNESS_TO_DARK);

        // 色の署名 → 色キー（定義済みの色を遺伝子型から引く。署名は表現している座位の「座位=表現型の形」を LOCI の順に並べたもの）
        $colorBySignature = [];
        foreach (self::definedColours() as $color => $def) {
            $sig = self::colorSignature($def['genotype']);
            if (!isset($colorBySignature[$sig])) $colorBySignature[$sig] = (string)$color;
        }

        $cache = [
            'loci' => $loci,
            'byColor' => $byColor,
            'inoTypes' => $inoTypes,
            'colorKey' => ['bySignature' => $colorBySignature],
            'colorName' => $colorName,
            'darknessByDark' => $darknessByDark,
        ];
        return $cache;
    }

    /** genotypeData の座位の表（色の定義によらない）。色の署名・INO が出ているかは、この表だけを読む */
    private static function lociTable(): array
    {
        static $loci = null;
        if ($loci !== null) return $loci;
        self::checkGroups();

        $table = [];
        foreach (self::LOCI as $key => $cfg) {
            $names = array_map('strval', array_keys($cfg['alleles'] ?? []));
            $wild = self::wildAllele($key);
            $sl = self::isSexLinked($key);
            $canon = self::canonicalGenotypes($key);
            $sortKey = [self::class, 'allelesKey'];
            $byAlleles = [];
            foreach (array_merge($canon['male'], $canon['female']) as $g) {
                $byAlleles[$sortKey(self::allelesOf($key, $g))] = $g;
            }
            $info = function (array $al) use ($key, $wild, $sl, $byAlleles, $sortKey): array {
                $canonical = $byAlleles[$sortKey($al)] ?? implode('', $al) . (count($al) === 1 ? 'W' : '');
                $calleles = self::allelesOf($key, $canonical);
                $mutant = array_values(array_filter($calleles, fn($a) => $a !== $wild));
                // その性別の個体の値として読んだ表記。オスは Z が2本、メスは1本（メスのホモの表記 inoino は inoW と読む）。ありえなければ null（ofSex が引く）
                $bySex = ['male' => count($calleles) === 2 ? $canonical : null, 'female' => count(array_unique($calleles)) === 1 ? ($byAlleles[$sortKey([$calleles[0]])] ?? null) : null];
                $expressed = self::isExpressedAlleles($key, $calleles);
                // 表現型の形（見た目）: 表現している遺伝子型を、同じ見た目の代表（色の定義の書き方）にそろえたもの。
                // 伴性メスの aW は aa、優位なアレルがあれば劣位のアレルを置き換え（ALLELE_DOMINANCE。現在は該当なし）、優性はヘテロの形（PiPi → Pi+）
                $phenoForm = null;
                if ($expressed) {
                    $look = count($calleles) === 1 ? [$calleles[0], $calleles[0]] : $calleles;
                    foreach (self::ALLELE_DOMINANCE[$key] ?? [] as $dom => $rec) {
                        if (in_array($dom, $look, true)) $look = array_map(fn($a) => $a === $rec ? $dom : $a, $look);
                    }
                    if (self::isDominant(self::LOCI[$key]['type']) && !self::isIncomplete($key)) {
                        $mut = current(array_filter($look, fn($a) => $a !== $wild));
                        $look = [$wild, $mut];
                    }
                    $phenoForm = $byAlleles[$sortKey($look)] ?? $canonical;
                }
                return [
                    'canonical' => $canonical,
                    ...($sl ? ['bySex' => $bySex] : []),
                    'alleles' => $calleles,
                    'mutant' => $mutant,
                    'dose' => count($mutant),
                    'wild' => count($mutant) === 0,
                    'expressed' => $expressed,
                    'phenoForm' => $phenoForm,
                ];
            };
            $genotypes = [];
            foreach ($names as $a) {
                foreach ($names as $b) $genotypes[$a . $b] = $info([$a, $b]);
                if ($sl) $genotypes[$a . 'W'] = $info([$a]);
            }
            // 旧い綴り（OLD_SPELLINGS）で書いた形も、同じ遺伝子型として引ける。綴りは splitGenotype と同じ表から
            $spelt = self::spellings($key);
            foreach ($spelt as $x => $a) {
                foreach ($spelt as $y => $b) $genotypes[$x . $y] ??= $genotypes[$a . $b];
                if ($sl) $genotypes[$x . 'W'] ??= $genotypes[$a . 'W'];
            }
            $table[$key] = [
                'sexLinked' => $sl,
                'wild' => ['male' => self::wildGenotype($key, 'male'), 'female' => self::wildGenotype($key, 'female')],
                'genotypes' => $genotypes,
                'byAlleles' => $byAlleles,
            ];
        }
        return $loci = $table;
    }

    /** アレルの組の鍵（順によらない）。メスの Z 1本は、アレル1つか、W を添えた2つで書く。鍵の形を知るのは、ここと genotypeFrom だけ */
    private static function allelesKey(array $alleles): string
    {
        $alleles = array_values(array_diff($alleles, ['W'])); sort($alleles);
        return implode('|', $alleles) . (count($alleles) === 1 ? '|W' : '');
    }

    /** アレルの組（順によらない。メスの Z 1本は、1つか W を添えて）→ 正規の遺伝子型。表に無ければ null */
    public static function genotypeFrom(string $locus, array $alleles): ?string
    {
        return self::byAlleles(self::genotypeData()['loci'][$locus], $alleles);
    }

    /** 座位の表（genotypeData の行）から、アレルの組の遺伝子型を引く */
    private static function byAlleles(array $row, array $alleles): ?string { return $row['byAlleles'][self::allelesKey($alleles)] ?? null; }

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

    /** 「変異はまれ」としたときの、変異アレルを合わせた頻度 */
    private const RARE_MUTANTS = 0.1;

    /** 「変異はまれ」としたときのアレルの頻度（野生型 90%、残りを変異のアレルで等分）。答えが頻度の仮定で変わるかを調べるためだけに使う @return array<string, float> */
    public static function rareAlleleFrequencies(string $locusKey): array
    {
        $names = array_map('strval', array_keys(self::LOCI[$locusKey]['alleles'])); $wild = self::wildAllele($locusKey);
        return array_combine($names, array_map(fn($a) => $a === $wild ? 1 - self::RARE_MUTANTS : self::RARE_MUTANTS / max(1, count($names) - 1), $names));
    }

    /**
     * アレルの組が表現型に現れるか
     * 優性（AD/AID）は変異アレルが1つでもあれば、劣性は全アレルが変異のとき表現する。
     * 伴性のメス（ヘミ接合）は1アレルで判定する。
     */
    private static function isExpressedAlleles(string $locusKey, array $alleles): bool
    {
        if (!$alleles) return false;
        $wild = self::wildAllele($locusKey);
        $type = self::LOCI[$locusKey]['type'];
        $mutant = array_filter($alleles, fn($a) => $a !== $wild);
        if (AgapornisLoci::isDominant($type)) {
            return count($mutant) > 0;
        }
        return count($mutant) === count($alleles);
    }

    /** 独立に分離する座位（どの連鎖の組にも入っていない座位） */
    public static function independentLoci(): array
    {
        return array_values(array_diff(array_keys(self::LOCI), ...array_values(array_column(self::LINKAGE_GROUPS, 'loci'))));
    }

    /** 座位が入っている連鎖の組の名前。どの組にも入っていない座位は、1つだけで伝わる組として、座位の名前 */
    public static function groupOf(string $locus): string
    {
        foreach (self::LINKAGE_GROUPS as $group => $cfg) if (in_array($locus, $cfg['loci'], true)) return $group;
        return $locus;
    }

    /** 組の座位（連鎖の組の名前か、組に入らない座位の名前）。染色体の上の並び */
    public static function lociOfGroup(string $group): array
    {
        return self::LINKAGE_GROUPS[$group]['loci'] ?? [$group];
    }

    /** 二重の乗換えが起こりうる組か（座位が3つ以上） */
    public static function hasDoubleCrossover(string $group): bool
    {
        return count(self::lociOfGroup($group)) > 2;
    }

    /** 2つの座位の組換え率。どちらを先に言っても同じ */
    public static function rate(string $a, string $b): float
    {
        static $rates = []; if (!$rates) foreach (self::ratePairs() as [$x, $y, $rate]) $rates[$x][$y] = $rates[$y][$x] = $rate;
        return $rates[$a][$b];
    }

    /** 組換え率の表（説明に出す） [[座位, 座位, 率], ...] */
    public static function ratePairs(): array
    {
        return array_map(fn($pair, $rate) => [...explode('-', $pair), $rate], array_keys(self::RECOMBINATION_RATES), self::RECOMBINATION_RATES);
    }

    /** 性染色体にある座位か */
    public static function isSexLinked(string $locus): bool { return self::isSexLinkedGroup(self::groupOf($locus)); }

    /** 性染色体にある座位（座位の表の順） */
    public static function sexLinkedLoci(): array
    {
        static $loci = null;
        return $loci ??= array_values(array_filter(array_keys(self::LOCI), [self::class, 'isSexLinked']));
    }

    /** 性染色体の組か（連鎖群の名前か、独立な座位の名前） */
    public static function isSexLinkedGroup(string $group): bool
    {
        return !empty(self::LINKAGE_GROUPS[$group]['sex_linked']);
    }

    /** 相の選び方（この順）。変異アレルが同じ染色体に載るか、別々の染色体に載るか（GametesGenerator が並べ方に直す） */
    public const PHASES = ['cis', 'trans'];

    /** 健康の注意の重さ（軽い順）。いちばん重いものは、組ませない（PairEvaluator::judge） */
    public const SEVERITIES = ['safe', 'moderate', 'high', 'critical'];
    /** 組ませない重さ（いちばん重いもの） */
    public static function barred(): string
    {
        return self::SEVERITIES[array_key_last(self::SEVERITIES)];
    }
    /** 重さの順位（軽いほど小さい） */
    public static function weightOf(string $severity): int
    {
        if (($at = array_search($severity, self::SEVERITIES, true)) === false) throw new LogicException("no such severity: $severity");
        return $at;
    }

    /**
     * HEALTH_RULES - 健康と近交の規則（PairEvaluator・BreedingPlan と、画面の説明が引く）
     *
     * - inbreeding: 近交係数の区切り。critical 以上は禁止（親子・全兄弟）、high 以上は計画では禁止（半兄弟・祖父母と孫）、moderate 以上は注意（いとこ）
     * - lineages[系統]: 両親とも genes（座位 → アレル）のどれかを持つ系統の、近親交配の世代の上限。
     *     limit を超えたら over（交配を認めないので、どの系統も critical）、limit ちょうどなら at の重さ
     * - planLimit: 計画では、この重さ以上の近さを認めない（記録では、いちばん重いものだけを認めない）
     * - general: 系統によらない世代の上限
     * - doubleFactor: 両親ともこの因子の数なら注意する座位
     * - manySplits: 両親とも、隠れた変異のある座位がこの数以上なら注意
     * - unsure: 評価が確かめていないことに拠っているときの重さ。barred は、不明の座位しだいで交配を認めないとき。other は、ほかのとき
     * 系統の名前は、変異が1つなら、その変異の名前（lineageNames）。文は辞書の〈規則の符号〉_message・_detail・_action
     * 上限の数字に、出典の記録は無い（ダーク2因子どうしを避けることだけは Lovebirds Compendium による）
     */
    public const HEALTH_RULES = [
        'inbreeding' => ['critical' => 0.25, 'high' => 0.125, 'moderate' => 0.0625],
        'unsure' => ['barred' => 'high', 'other' => 'moderate'],
        'lineages' => [
            'ino' => ['limit' => 2, 'calledByColour' => true, 'genes' => ['ino' => ['ino']], 'over' => 'critical', 'at' => 'high'],
            'pallid' => ['limit' => 2, 'genes' => ['ino' => ['pld']], 'over' => 'critical', 'at' => 'high'],
            'fallow' => ['name' => ['ja' => 'ファロー', 'en' => 'Fallow'], 'limit' => 2, 'genes' => ['fallow_pale' => ['flp'], 'fallow_bronze' => ['flb']], 'over' => 'critical', 'at' => 'moderate'],
        ],
        'planLimit' => 'high',
        'general' => ['limit' => 4, 'at' => 'moderate'],
        'doubleFactor' => ['locus' => 'dark', 'at' => 'moderate'],
        'manySplits' => ['count' => 3, 'at' => 'moderate'],
    ];

    /** 続けがけを数える系統の名前 [系統 => ['ja','en']]。変異が1つなら、その変異の名前 */
    public static function lineageNames(): array
    {
        return array_map(fn(array $rule): array => $rule['name'] ?? self::alleleName((string)key($rule['genes']), current($rule['genes'])[0]), self::HEALTH_RULES['lineages']);
    }

    /** 健康と近交の規則に、系統の名前を足したもの（画面が引く） */
    public static function healthRules(): array
    {
        $rules = self::HEALTH_RULES;
        foreach (self::lineageNames() as $key => $name) $rules['lineages'][$key]['name'] = $name;
        return $rules + ['severities' => self::SEVERITIES];
    }

    /**
     * 変異を手に入れるときの始祖の色で、その遺伝子型どおりの色にしないもの。
     *   violet: バイオレットグリーンはダークグリーンと見分けにくいので、アクアの個体で書く
     *   pale_headed: 1因子の目標も2因子の親から始める（2因子 × 野生型の子はみな1因子）
     */
    public const FOUNDER_COLOURS = ['violet' => ['V' => 'violet_aqua'], 'pale_headed' => ['ph' => 'paleheaded_green']];   // 座位 => 変異アレル => 色のキー

    /**
     * MARKET_AVAILABILITY - 市場での入手性分類。画面で断る区分は AVAILABILITY_TOLD
     *
     * PathFinderで使用。祖となる発現個体の入手難易度を定義。
     *
     * 分類:
     * - 'easy': 容易に入手可能（一般的なブリーダーで常時入手可）
     * - 'normal': 普通（専門ブリーダーで入手可、やや待ち時間あり）
     * - 'difficult': 困難（希少、高価、入手に時間を要する）
     * 表に無い色は MARKET_NO_DATA: 資料が無い（画面にも「不明」と出す。資料なしに区分を決めない）
     * この表の区分そのものにも、出典・地域・調査時点の記録が無い（目安。遺伝の計算には使わない）
     *
     * キー: 祖となる発現個体の羽色のキー（PathFinder が、変異ごとに選ぶ色）
     */
    public const MARKET_AVAILABILITY = [
        'lutino' => 'easy', 'opaline_green' => 'easy', 'turquoise' => 'easy', 'aqua' => 'easy', 'darkgreen' => 'easy', 'cinnamon_green' => 'easy',
        'pallid_green' => 'normal', 'olive' => 'normal', 'seagreen' => 'normal',
        'violet_aqua' => 'difficult', 'fallow_pale_green' => 'difficult', 'fallow_bronze_green' => 'difficult', 'dilute_green' => 'difficult', 'edged_green' => 'difficult',
    ];
    public const MARKET_NO_DATA = 'unknown';
    /** 画面で断る区分（出す順）。文は辞書の pf_avail_{badge・note}_〈区分〉 */
    public const AVAILABILITY_TOLD = ['difficult' => true, 'normal' => false, self::MARKET_NO_DATA => false];

    /**
     * ALBS（African Love Bird Society）の Peachfaced の出陳区分（2016 Show Classifications, Section 5〜13。区分名は原文どおり）。
     * 出典: https://africanlovebirdsociety.org/new-page →「2016-Classifications-One-Division」。
     * 行は区分名だけか、区分名 => 色の 'albs' の名前と照合する書き方の一覧（原文の綴りの違い・Blue が青系の系列をまとめて指す区分）。
     * 空の一覧は、名前からは当てはめない区分（AOC・斑の量で決まる Heavy・Dark-Eyed Clear）。
     * 同サイトの国際名との対照表（2019-08-05 作成の PDF）も同じ区分名。区分に無い色は各区分の AOC（Any Other Color）に入る。
     * 色の定義の 'albs' は、ここに区分がある色だけが持つ（無い色は null。albsClass が決める）。
     */
    private const ALBS_PEACHFACED_CLASSES = [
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
            'AOC Green Peachfaced' => [],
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
            'AOC Blue Peachfaced' => [],
        ],
        'Green Pied Peachfaced' => [
            'Pied Green',
            'Pied Medium and Dark Green',
            'Pied Orangefaced Green - All',
            'Heavy Pied Green' => [],
            'Heavy Pied Medium and Dark Green' => [],
            'Heavy Pied Orangefaced Green - All' => [],
            'Pied Violet Green - All',
            'Pied American Cinnamon Green - All',
            'Pied Australian Cinnamon Green - All',
            'Dark-Eyed Clear Yellow (> 90 % Yellow)' => [],
            'Orangefaced Dark-Eyed Clear Yellow (> 90 % Yellow)' => [],
            'Pied Edged Dilute Green - All',
            'Pied Opaline Green - All',
            'AOC Green Pied Peachfaced' => [],
        ],
        'Blue Pied Peachfaced' => [
            'Pied Par-Blue',
            'Pied Medium and Dark Par-Blue',
            'Pied Blue (True) - All',
            'Pied Whitefaced Par-Blue - All',
            'Pied Seagreen Par-Blue - All',
            'Heavy Pied Par-Blue' => [],
            'Heavy Pied Medium and Dark Par-Blue' => [],
            'Heavy Pied Whitefaced Par-Blue - All' => [],
            'Heavy Pied Seagreen Par-Blue - All' => [],
            'Pied Yellowfaced Par-Blue - All',
            'Pied Violet Par-Blue - All',
            'Pied Violet Blue (True) - All',
            'Pied American Cinnamon Par-Blue - All',
            'Pied American Cinnamon Blue (True) - All',
            'Pied Australian Cinnamon Par-Blue - All',
            'Pied Australian Cinnamon Blue (True) - All',
            'Dark-Eyed Clear Par-Blue ( >90% Cream ) - All' => [],
            'Dark-Eyed Clear Blue (True) ( >90% Clear ) - All' => [],
            'Pied Edged Dilute Par-Blue - All',
            'Pied Edged Dilute Blue (True) - All',
            'Pied Opaline Blue - All' => ['Pied Opaline Par-Blue - All', 'Pied Opaline Whitefaced Par-Blue - All', 'Pied Opaline Seagreen Par-Blue - All'],
            'AOC Blue Pied Peachfaced' => [],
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
            'American Cinnamon Violet Blue ( True ) - All' => ['American Cinnamon Violet Blue (True) - All'],
            'AOC American Cinnamon Peachfaced' => [],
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
            'AOC Australian Cinnamon Peachfaced' => [],
        ],
        'Violet Blue Peachfaced' => [
            'Violet Par-Blue - All',
            'Violet Blue ( True ) - All' => ['Violet Blue (True) - All'],
            'Violet Whitefaced Par-Blue',
            'Violet Whitefaced Medium and Dark Par-Blue',
            'Violet Seagreen Par-Blue - All',
            'Violet Yellowfaced Par-Blue - All',
            'Violet Yellowfaced Seagreen Par-Blue - All',
            'Violet Edged Dilute Par-Blue - All',
            'Violet Edged Dilute Blue (True) - All',
            'Violet Seagreen Par-Blue Edged Dilute - All',
            'Violet Whitefaced Par-Blue Edged Dilute - All',
            'AOC Violet Blue Peachfaced' => [],
        ],
        'Green Opaline Peachfaced' => [
            'Opaline Green',
            'Opaline Medium and Dark Green',
            'Opaline Orangfaced Green' => ['Opaline Orangefaced Green'],
            'Opaline Orangefaced Medium and Dark Green',
            'Opaline Violet Green - All',
            'Opaline Edged Dilute Green - All',
            'Opaline Lutino',
            'Opaline Orangefaced Lutino',
            'Opaline American Cinnamon Green - All',
            'Opaline American Cinnamon Orangefaced Green - All',
            'Opaline Australian Cinnamon Green - All',
            'Opaline Australian Cinnamon Orangefaced Green - All',
            'AOC Green Opaline Peachfaced' => [],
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
            'AOC Blue Opaline Peachfaced' => [],
        ],
    ];

    /**
     * 羽色の一覧の材料。色のキー・遺伝子型・名前・ALBS の出陳名は、ここの3つの表から求める（definedColours・colours）。
     * COLOUR_SERIES: 系列（パーブルーの見た目の遺伝子型）ごとの色。steps は、系列のキーに濃さの語尾を付けた形でない色のキー、onIno は INO の出た色。
     *   名前を書くのは、アレルの名前（alleleName）と違う呼び名の系列だけ
     * COLOUR_DARKNESS: 濃さごとの、キーの語尾・名前・ALBS の呼び名（ALBS は 1因子を Medium、2因子を Dark と呼ぶ）。alone: グリーン系では、系列の名前を付けずにこの語だけで呼ぶ
     */
    private const COLOUR_SERIES = [
        '++' => ['key' => 'green', 'name' => ['ja' => 'グリーン', 'en' => 'Green'], 'albs' => 'Green', 'steps' => ['Dd' => 'darkgreen', 'DD' => 'olive'],
            'onIno' => ['key' => 'lutino', 'ja' => 'ルチノー', 'en' => 'Lutino', 'albs' => 'Lutino']],
        'aqaq' => ['key' => 'aqua', 'albs' => 'Par-Blue', 'onIno' => ['key' => 'creamino', 'ja' => 'クリーミノ', 'en' => 'Creamino', 'albs' => 'Creamino {series}']],
        'tqtq' => ['key' => 'turquoise', 'albs' => 'Whitefaced Par-Blue', 'onIno' => ['key' => 'pure_white', 'ja' => 'ピュアホワイト', 'en' => 'Pure White', 'albs' => '{series} Creamino']],
        'tqaq' => ['key' => 'seagreen', 'name' => ['ja' => 'シーグリーン', 'en' => 'Seagreen'], 'albs' => 'Seagreen Par-Blue',
            'onIno' => ['key' => 'creamino_seagreen', 'after' => 'aqaq', 'albs' => '{series} Creamino']],   // 名前は、aqaq の INO の色に、この系列の名前を付ける
    ];
    private const COLOUR_DARKNESS = [
        'Dd' => ['key' => 'dark', 'name' => ['ja' => 'ダーク', 'en' => 'Dark'], 'albs' => 'Medium'],
        'DD' => ['key' => 'olive', 'name' => ['ja' => 'オリーブ', 'en' => 'Olive'], 'albs' => 'Dark', 'alone' => true],
    ];

    /** 色の名前の中の INO（シナモンイノ・パリッドイノ） */
    private const INO_IN_NAME = ['ja' => 'イノ', 'en' => 'Ino'];

    /**
     * 一覧に載せる変異の組（COLOR_NAME_PARTS の語をキーの順につないだもの。+ino は INO の出た色に重ねる）。
     * どの組も、全部の系列（と、INO でなければ全部の濃さ）の色を作る。ALBS の区分があるかは、出陳名から albsClass が決める（区分の無い色は AOC）。
     * グリーン系のバイオレットも見た目に出る（出典 Lovebirds Compendium pp.551–560。docs/evidence.md 2c 節）。区分表（ALBS_PEACHFACED_CLASSES）に
     * Violet Green・Opaline Violet Green・Pied Violet Green の区分がある（「品評会に出せない」p.552 は出典の側の規則で、ALBS の区分とは別）。
     * ペールヘッドの INO は、出典 p.391 が "SF / DF pale headed SL ino green" を別の見た目として書き分ける（p.325・p.388。docs/evidence.md）
     */
    private const COLOUR_COMBINATIONS = [
        'pallid', 'cinnamon', 'opaline', 'violet', 'fallow_pale', 'fallow_bronze', 'pied_dom', 'pied_rec', 'dilute', 'orangefaced',
        'edged', 'sf_paleheaded', 'paleheaded', 'opaline+ino', 'opaline+cinnamon', 'opaline+pallid', 'opaline+violet',
        'opaline+pied_dom', 'opaline+orangefaced', 'opaline+edged', 'violet+pied_dom', 'violet+edged', 'pied_dom+cinnamon',
        'pied_dom+pallid', 'pied_dom+orangefaced', 'pied_dom+edged', 'orangefaced+ino', 'sf_paleheaded+ino', 'paleheaded+ino',
        'orangefaced+edged', 'df_violet', 'opaline+df_violet', 'df_violet+pied_dom', 'df_violet+edged',
    ];

    /** ALBS の区分名が、組み立てた形（変異の呼び名 + 系列の呼び名）と違う色 */
    private const ALBS_IRREGULAR = ['opaline_creamino' => 'Opaline Creamino'];
    /** 画面の名前に添える「ダークなし」（saysNoDark）の、濃さの名前（COLOUR_DARKNESS）の前と後に付ける語 */
    private const NO_DARK_WORDS = ['before' => ['ja' => '', 'en' => 'no '], 'after' => ['ja' => 'なし', 'en' => '']];

    /**
     * 一覧にある羽色: 色のキー → albs（ALBS の出陳名。区分が無ければ null）・genotype。名前を持つ基本の色（変異の重ならない色）だけ ja・en。
     * 遺伝子型には、変異の無いパーブルーも書く。ダークは、INO の色だけが書かない（INO では濃さが見えない）
     */
    private static function definedColours(): array
    {
        static $all = null;
        if ($all !== null) return $all;
        $wildDark = self::wildGenotype(self::DARKNESS_LOCUS); $wildSeries = self::wildGenotype(self::SERIES_LOCUS);
        $inoinoGene = self::COLOR_NAME_INO_ALLELE . self::COLOR_NAME_INO_ALLELE;
        $join = fn(array ...$names) => self::joinNames($names);
        $base = []; $ino = []; $cinnamonIno = [];
        $cinnamon = self::alleleName(self::SHOWN_OVER_INO, self::mutantAlleles(self::SHOWN_OVER_INO)[0]);
        foreach (self::COLOUR_SERIES as $pb => $series) {
            $name = $series['name'] ?? self::alleleName(self::SERIES_LOCUS, self::splitGenotype(self::SERIES_LOCUS, $pb)[0]);
            foreach ([$wildDark => null] + self::COLOUR_DARKNESS as $dark => $step) {
                $key = $step === null ? $series['key'] : $series['steps'][$dark] ?? $series['key'] . '_' . $step['key'];
                // グリーン系だけ、濃さの語が前に付き、2因子はその語だけで呼ぶ（ダークグリーン・オリーブ）
                $said = $step === null ? $name : ($pb !== $wildSeries ? $join($name, $step['name']) : (!empty($step['alone']) ? $step['name'] : $join($step['name'], $name)));
                $base[$key] = $said + ['albs' => ($step === null ? '' : $step['albs'] . ' ') . $series['albs'], 'genotype' => [self::SERIES_LOCUS => $pb, self::DARKNESS_LOCUS => $dark]];
            }
            $genes = [self::SERIES_LOCUS => $pb, self::INO_LOCUS => $inoinoGene];
            $on = $series['onIno']; $ino[$on['key']] = (isset($on['after']) ? $join(self::COLOUR_SERIES[$on['after']]['onIno'], $name) : $join($on)) + ['albs' => str_replace('{series}', $series['albs'], $on['albs']), 'genotype' => $genes];
            // シナモンイノ（ALBS に区分が無い。名前は国際名 cinnamon ino に合わせる）
            $locus = self::SHOWN_OVER_INO; $both = self::partGenotype(self::COLOR_NAME_PARTS[$locus]);
            $cinnamonIno[implode('_', [$locus, self::INO_LOCUS, $series['key']])] = $join($cinnamon, self::INO_IN_NAME, $name) + ['albs' => null, 'genotype' => $genes + [$locus => $both]];
        }
        $all = $base + $ino + $cinnamonIno;
        foreach (self::COLOUR_COMBINATIONS as $words) {
            $words = explode('+', $words); $onIno = end($words) === self::INO_LOCUS;
            if ($onIno) array_pop($words);
            foreach ($onIno ? $ino : $base as $key => $def) {
                $pb = $def['genotype'][self::SERIES_LOCUS]; $head = ''; $albs = ''; $genes = $def['genotype'];
                foreach ($words as $word) {
                    $part = self::COLOR_NAME_PARTS[$word]; $said = $part['albs'] ?? null;
                    if ($pb !== $wildSeries && isset($part['onBlue'])) ['key' => $word, 'albs' => $said] = $part['onBlue'];
                    $head .= $word . '_'; $albs = $albs === null || $said === null ? null : $albs . $said . ' '; $genes[$part['locus']] = self::partGenotype($part);
                }
                $shown = $albs === null ? null : self::ALBS_IRREGULAR[$head . $key] ?? $albs . $def['albs'];
                $all[$head . $key] = ['albs' => $shown !== null && self::albsClass($shown) !== null ? $shown : null, 'genotype' => $genes];
            }
        }
        return $all;
    }

    
    /** 羽色の表に、遺伝子型から求まる名前・目の色・分類を足したもの。色のキー → ja・en・eye・albs・genotype・category・noDark（名前に「ダークなし」を添えるか） */
    public static function colours(): array
    {
        static $all = null;
        if ($all !== null) return $all;
        $all = [];
        foreach (self::definedColours() as $key => $def) {
            $all[$key] = self::generateColorName($def['genotype']) + ['albs' => $def['albs'], 'genotype' => $def['genotype'], 'category' => self::categoryOf($def['genotype']), 'noDark' => self::saysNoDark($def['genotype'])];
        }
        return $all;
    }

    /**
     * 画面の名前に「ダークなし」を添える色か: パーブルー系のバイオレット1因子で、ダークを持たない色。出典（Lovebirds Compendium pp.551–560）の
     * "violet turquoise" は、ダーク1因子を持つ鳥を指す（docs/evidence.md 2c 節の 3）。グリーン系と2因子は、出典の呼び名と食い違わない
     */
    private static function saysNoDark(array $genotype): bool
    {
        return isset(self::shownParts($genotype)[self::VIOLET_LOCUS]) && $genotype[self::SERIES_LOCUS] !== self::wildGenotype(self::SERIES_LOCUS)
            && $genotype[self::DARKNESS_LOCUS] === self::wildGenotype(self::DARKNESS_LOCUS);
    }

    /** 部品の名前。変異の名前と違う言い方をする言語だけ、COLOR_NAME_PARTS に書いてある */
    private static function partName(array $part): array
    {
        $name = self::alleleName($part['locus'], $part['allele']);
        if (isset($part['with'])) foreach (self::NAME_LANGUAGES as $lang) $name[$lang] = self::nameIn($name, $lang) . strtolower(self::nameIn(self::INO_IN_NAME, $lang));   // パリッドイノ・Pallidino
        return ($part['name'] ?? []) + $name;
    }

    /** 部品が付く遺伝子型の形（COLOR_NAME_PARTS の説明）。座位の型と因子の数で決まる: 劣性は全部、優性は1つでも、不完全優性は2因子と1因子を別の部品にする */
    private static function partMode(array $part): string
    {
        if (isset($part['with'])) return 'het';
        if (!self::isDominant(self::LOCI[$part['locus']]['type'])) return 'all';
        return !self::isIncomplete($part['locus']) ? 'any' : (($part['factor'] ?? 1) === 2 ? 'all' : 'het');
    }

    /** 部品の付く色の定義の遺伝子型（正規の表記）: 全アレルが要る部品はホモ、ほかは with のアレル（無ければ野生型）とのヘテロ */
    private static function partGenotype(array $part): string
    {
        $want = [$part['allele'], self::partMode($part) === 'all' ? $part['allele'] : $part['with'] ?? self::wildAllele($part['locus'])]; sort($want);
        foreach (self::canonicalGenotypes($part['locus'])['male'] as $g) { $has = self::splitGenotype($part['locus'], $g); sort($has); if ($has === $want) return $g; }
        throw new LogicException('no genotype for the colour part ' . $part['locus']);
    }

    /** この遺伝子型の色の名前に付く部品（COLOR_NAME_PARTS の語 → 部品） */
    private static function shownParts(array $genotype): array
    {
        $hasIno = self::inoShown($genotype);
        return array_filter(self::genotypeData()['colorName']['parts'], fn(array $p): bool => isset($genotype[$p['locus']])
            && in_array(self::canonicalGenotype($p['locus'], (string)$genotype[$p['locus']]), $p['genotypes'], true) && !($hasIno && $p['noIno']));
    }

    /** 羽色の分類のキー: 出ている変異（COLOR_NAME_PARTS の順。INO は最後）を + でつないだもの。変異が無ければ、パーブルーの見た目の遺伝子型 */
    private static function categoryOf(array $genotype): string
    {
        $keys = array_column(array_intersect_key(self::COLOR_NAME_PARTS, self::shownParts($genotype)), 'allele');
        if (self::inoShown($genotype)) $keys[] = self::COLOR_NAME_INO_ALLELE;
        return implode('+', $keys) ?: $genotype[self::SERIES_LOCUS];
    }

    /**
     * カテゴリ別にグループ化
     */
    public static function groupedByCategory(): array
    {
        $grouped = [];
        foreach (self::colours() as $key => $def) $grouped[$def['category']][$key] = $def;
        return $grouped;
    }

    /** 分類の名前（categoryOf のキーから組み立てる） */
    public static function categoryLabel(string $category, string $lang = 'ja'): string
    {
        $r = self::genotypeData()['colorName'];
        $names = [self::COLOR_NAME_INO_ALLELE => self::nameIn(self::alleleName(self::INO_LOCUS, self::COLOR_NAME_INO_ALLELE), $lang)];
        foreach (self::COLOR_NAME_PARTS as $p) {
            $names[$p['allele']] ??= self::nameIn(self::partName($p), $lang) . (isset($p['onBlue']) ? '/' . self::nameIn($p['onBlue'], $lang) : '');
        }
        $base = $r['baseNames'][$category][$r['wildDark']] ?? null;
        return ($base ? self::nameIn($base, $lang) : implode('+', array_map(fn($k) => $names[$k], explode('+', $category)))) . ($lang === 'ja' ? '系' : '');
    }

    /**
     * 色ラベル一覧（key => label）
     */
    public static function labels(string $lang = 'ja'): array
    {
        $result = [];
        foreach (self::colours() as $key => $def) {
            $result[$key] = self::displayName($def, $lang);
        }
        return $result;
    }

    /**
     * 画面に出す羽色の名前。英語の名前には、ALBS の出陳区分名が違えば添える: 「Dark Green」はここではダーク1因子だが、
     * ALBS の Dark Green は2因子（ここの Olive）で、名前だけでは別の鳥になる。出典の呼び方ではダークを持つ鳥になる名前（saysNoDark）には、「ダークなし」を添える
     * @param array $def 色の定義（colours() の値）か resolveColor の値
     */
    public static function displayName(array $def, string $lang = 'ja'): string
    {
        $name = self::nameIn($def + ['en' => ''], $lang);
        $notes = empty($def['noDark']) ? [] : [implode('', array_map(fn($n) => self::nameIn($n, $lang), [self::NO_DARK_WORDS['before'], current(self::COLOUR_DARKNESS)['name'], self::NO_DARK_WORDS['after']]))];
        if (isset($def['albs']) && $name === $def['en'] && $def['albs'] !== $name) $notes[] = "ALBS: {$def['albs']}";
        return $notes ? "$name (" . implode('; ', $notes) . ')' : $name;
    }

    /** 遺伝の名前を持っている言語（ほかの言語の画面は、英語の名前を出す。nameIn） */
    public const NAME_LANGUAGES = ['ja', 'en'];
    /** 名前の部品をつなぐときに、部品の間に何も入れない言語（ほかは空白） */
    private const NAME_CLOSED = ['ja'];

    /** 名前の部品 [言語 => 名前] の一覧を、言語ごとにつなぐ。遺伝の名前を組み立てる所は、どれもこれを通す */
    private static function joinNames(array $names): array
    {
        $out = [];
        foreach (self::NAME_LANGUAGES as $lang) $out[$lang] = implode(in_array($lang, self::NAME_CLOSED, true) ? '' : ' ', array_map(fn($n) => self::nameIn($n, $lang), $names));
        return $out;
    }

    /** 結果の行に載せる羽色の名前 [言語 => 名前]（どれも displayName を通した、画面に出す形）。$info は resolveColor の値 */
    public static function shownNames(array $info): array
    {
        $def = (self::colours()[$info['key'] ?? ''] ?? []) + $info;
        return array_combine(self::NAME_LANGUAGES, array_map(fn($lang) => self::displayName($def, $lang), self::NAME_LANGUAGES));
    }

    /**
     * 羽色の名前 → キー（日本語・英語・ALBS 名を添えた英語。どの言語の画面で書き出した表も読む）
     */
    private static function labelToKey(): array
    {
        $result = [];
        foreach (self::colours() as $key => $def) {
            foreach (self::NAME_LANGUAGES as $lang) foreach ([self::nameIn($def, $lang), self::displayName($def, $lang)] as $label) $result[$label] = $key;
        }
        return $result;
    }

    /** 英語の名前のうち、ALBS が別の色の区分名に使うもの → [ここの色キー, ALBS の色キー]（「Dark Green」はここではダーク1因子、ALBS では2因子） */
    private static function namesAlbsUsesElsewhere(): array
    {
        $out = []; $albs = array_flip(array_filter(array_column(array_map(fn($k, $d) => [$k, $d['albs'] ?? null], array_keys(self::colours()), self::colours()), 1, 0)));
        foreach (self::colours() as $key => $def) if (($albs[$def['en']] ?? $key) !== $key) $out[$def['en']] = [$key, $albs[$def['en']]];
        return $out;
    }

        /**
     * Tier 3: 遺伝子型から動的に色名を生成
     * @param array $genotype 遺伝子型配列
     * @return array 言語（NAME_LANGUAGES）ごとの名前と 'eye'
     */
    private static function generateColorName(array $genotype): array
    {
        // 規則は genotypeData()['colorName']（COLOR_NAME_PARTS と COLOUR_SERIES から導く）
        $r = self::genotypeData()['colorName'];
        $g = fn(string $l) => self::canonicalGenotype($l, (string)($genotype[$l] ?? self::wildGenotype($l)));
        // 基本色はパーブルーの「見た目」で決める。スプリット（+tq・+aq）は見た目がグリーン系なので野生型として扱う。
        // 以前は遺伝子型のまま表を引いていて、色の定義に無い組み合わせでスプリットの個体が既定の「グリーン」になり、ダーク（ダークグリーン・オリーブ）が名前から落ちていた
        $parblue = self::parblueLook($genotype) ?? $r['wildParblue'];
        $isParblue = $parblue !== $r['wildParblue'];
        $hasIno = self::inoShown($genotype);
        $names = []; $eye = self::EYE_DEFAULT;
        foreach (self::shownParts($genotype) as $part) {
            $names[] = ($isParblue && $part['onBlue']) ? $part['onBlue'] : $part['name'];
            if ($part['eye']) $eye = $part['eye'];
        }
        if ($hasIno) {
            $eye = $r['eyeIno'];
            $cinnamonIno = isset($genotype[self::SHOWN_OVER_INO]) && in_array($g(self::SHOWN_OVER_INO), $r['cinnamonInoGenotypes'], true);
            $base = $r[$cinnamonIno ? 'cinnamonInoNames' : 'inoNames'][$parblue] ?? null;
        } else {
            $base = $r['baseNames'][$parblue][$g(self::DARKNESS_LOCUS)] ?? null;
        }
        // 基本の色が COLOUR_SERIES に無い見た目を、「グリーン」「ルチノー」と名乗らない。足りない系列は COLOUR_SERIES に足す
        if ($base === null) throw new LogicException("COLOUR_SERIES に基本の色が無い: $parblue " . $g(self::DARKNESS_LOCUS));
        return self::joinNames([...$names, $base]) + ['eye' => $eye];
    }

    /** 遺伝子型として読めない座位（座位の名前は LOCI にあるが、値が無効な表記か文字列でない）。空文字と null は「書いていない」 */
    private static function invalidLoci(array $genotype): array
    {
        $bad = [];
        foreach ($genotype as $locus => $value) {
            if (!isset(self::LOCI[$locus]) || $value === null || $value === '') continue;
            if (!is_string($value) || self::splitGenotype($locus, $value) === null) $bad[] = $locus;
        }
        return $bad;
    }

    /** 外から届いた羽色の観察（表か、羽色の名前だけの文字列）を、正本の羽色キー・濃さにそろえる。文字でない値は「書かれていない」 */
    public static function observedInput($observed): array
    {
        $o = is_array($observed) ? $observed : ['baseColor' => $observed];
        foreach (self::LOOK_FIELDS as $k) $out[$k] = is_string($o[$k] ?? null) ? $o[$k] : '';
        return ['baseColor' => self::colorKeyFromName($out['baseColor'])] + $out;
    }

    /**
     * 記録に書かれた羽色の名前を、正本の色キーにする（外部のファイルの書き方: 大文字小文字、ハイフン・空白の区切り、旧称）。
     * 正本に無い名前は、読み替えずにそのまま返す。空（未入力）は空のまま: 未知の羽色をグリーンとして扱わない（Unknown ≠ Wild Type）。
     * 以前はサーバーの口が旧称の pale-headed を正本に無いキーへ変えていて、その個体の羽色を推定に使っていなかった
     */
    public static function colorKeyFromName(string $name): string
    {
        static $known = null;
        if ($known === null) {
            $known = self::LEGACY_COLOR_NAMES;
            foreach (self::labelToKey() as $label => $key) $known[self::plainColour((string)$label)] = $key;
            foreach (array_keys(self::colours()) as $key) $known[self::plainColour($key)] = $key;
        }
        return $known[self::plainColour($name)] ?? $name;
    }

    /** 羽色の名前の、比べる形。大文字小文字・前後の空白・区切り（ハイフン・空白・下線）の違いは、キーでも画面の名前でも同じ名前 */
    private static function plainColour(string $name): string
    {
        return preg_replace('/[-_ ]+/', ' ', strtolower(trim($name)));
    }

    /** 書かれた羽色の名前（色のキーではないもの）が、ALBS では別の色を指すか */
    public static function namedElsewhere(string $name): bool
    {
        static $names = null;
        $names ??= array_flip(array_map([self::class, 'plainColour'], array_keys(self::namesAlbsUsesElsewhere())));
        return !isset(self::colours()[$name]) && isset($names[self::plainColour($name)]);
    }

    /** 羽色の旧称（小文字・空白区切り）→ 色キー。書き方をそろえただけでは正本に当たらないもの。「Pale Headed」だけの名前は、1因子か2因子かを言っていないので、色を決めない */
    private const LEGACY_COLOR_NAMES = ['wg' => 'green', 'normal' => 'green', 'wildtype' => 'green', 'wild type' => 'green'];

    /** 野生型の色のキー */
    public static function wildColour(): string { return self::findColorKey([]); }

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
        $key = self::genotypeData()['colorKey']['bySignature'][self::colorSignature($canon)] ?? null;
        return $key === null ? null : (string)$key;
    }

    /** 遺伝の型（LOCI の type）: 劣性・優性・不完全優性 */
    private const INHERITANCE = ['AR' => ['dominant' => false, 'incomplete' => false], 'AD' => ['dominant' => true, 'incomplete' => false], 'AID' => ['dominant' => true, 'incomplete' => true]];

    /** 1因子で見た目に出る型か（優性 AD・不完全優性 AID。LOCI の type） */
    public static function isDominant(?string $type): bool
    {
        return self::INHERITANCE[$type]['dominant'] ?? false;
    }

    /** 1因子と2因子で見た目が違う座位（不完全優性）か */
    public static function isIncomplete(string $locus): bool { return self::INHERITANCE[self::LOCI[$locus]['type']]['incomplete']; }

    public static function resolveColor(array $genotype): array
    {
        // 1. 定義済み色を検索（Tier1/2）
        $key = self::findColorKey($genotype);
        if ($key !== null) {
            $color = self::colours()[$key];
            $color['key'] = $key;
            return $color;
        }
        
        // 無効な表記の座位があれば、名前を作らない（野生型として名付けない）
        if (self::invalidLoci($genotype)) {
            return ['key' => null, 'ja' => null, 'en' => null, 'albs' => null, 'genotype' => $genotype, 'eye' => null,
                'category' => null];
        }

        // 2. Tier 3: 動的生成
        $generated = self::generateColorName($genotype);
        return array_intersect_key($generated, array_flip(self::NAME_LANGUAGES)) + [
            'key' => null,
            // 定義に無い色には ALBS の区分名を持たせていない（区分のある色もある。区分の有無は確かめていない）。以前は組み立てた英語名を ALBS 名の欄に入れていた
            'albs' => null,
            'genotype' => $genotype,
            'eye' => $generated['eye'],
            'category' => null,
        ];
    }
}

/**
 * GametesGenerator - 配偶子確率分布生成エンジン
 *
 * ハプロタイプ構成と組み換え率から配偶子の確率分布を計算。
 * 使うクラスは .claude/ssot-doors.tsv の class の行。
 */
final class GametesGenerator
{
    /** ハプロタイプ（座位 => アレル）が、どの連鎖の組のものか。座位の並びの正本は LINKAGE_GROUPS */
    private static function lociOf(array $haplotype): array
    {
        return AgapornisLoci::lociOfGroup(AgapornisLoci::groupOf((string)array_key_first($haplotype)));
    }

    /** 並んだ座位の間で乗換えを起こす型 [乗換えの起きる境目の一覧, 確率]。率は AgapornisLoci::rate() */
    private static function crossovers(array $loci, float $minDouble): array
    {
        $rate = fn(int $a, int $b): float => AgapornisLoci::rate($loci[$a], $loci[$b]);
        if (count($loci) === 1) return [[[], 1.0]];
        if (count($loci) === 2) return [[[], 1 - $rate(0, 1)], [[1], $rate(0, 1)]];
        if (count($loci) !== 3) throw new LogicException('linkage group of ' . count($loci) . ' loci: the gamete classes are defined for 2 or 3');   // 率の組から型の確率が決まるのは3座位まで
        // 3座位: 配偶子の4つの型の確率は、出典の3つの組換え率から一意に決まる（仮定を足さない）:
        //   1–2 の組換え = 単独1 + 二重、2–3 の組換え = 単独2 + 二重、1–3 の組換え = 単独1 + 単独2  →  二重 = (r12 + r23 − r13) / 2
        // 出典の値では二重組換えは 0 になる。出典の3つの値を同時に満たすための帰結で、二重組換えを直接数えた実測ではない。
        // $minDouble は「二重組換えが少しでもあれば答えが変わるか」を調べるときだけ使う（phasePosterior）
        $double = max($minDouble, AgapornisLoci::doubleCrossover($loci));
        $first = $rate(0, 1) - $double;
        $second = $rate(1, 2) - $double;
        return [[[], 1 - $first - $second - $double], [[1], $first], [[2], $second], [[1, 2], $double]];
    }

    /**
     * 相同染色体2本（連鎖の組1つ分のハプロタイプ）から、配偶子の確率分布を作る。オスの Z と、常染色体の組に使う
     * @return array 配偶子 => 確率
     */
    public static function gametes(array $h1, array $h2, float $minDouble = 0.0): array
    {
        $loci = self::lociOf($h1); $gametes = [];
        foreach (self::crossovers($loci, $minDouble) as [$breaks, $p]) {
            // 境目ごとに、読む染色体を替える。1本目から始める配偶子と2本目から始める配偶子が、半分ずつ
            foreach ([[$h1, $h2], [$h2, $h1]] as $pair) {
                $new = []; $side = 0;
                foreach ($loci as $i => $l) {
                    if (in_array($i, $breaks, true)) $side = 1 - $side;
                    $new[$l] = $pair[$side][$l];
                }
                $key = self::haplotypeKey($new);
                $gametes[$key] = ($gametes[$key] ?? 0) + $p / 2;
            }
        }
        return array_filter($gametes, fn($p) => $p > 0);   // 確率 0 の型（出典の率では二重組換え）は載せない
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
            self::haplotypeKey($Z1) => AgapornisLoci::SEX_SHARE,
            'W' => 1 - AgapornisLoci::SEX_SHARE,  // W染色体（伴性座位なし）
        ];
    }

    /** ハプロタイプを一意の鍵（アレルを座位の順に | で並べたもの）にする。書いていない座位は野生型 */
    public static function haplotypeKey(array $haplotype): string
    {
        return implode('|', array_map(fn($l) => $haplotype[$l] ?? AgapornisLoci::wildAllele($l), self::lociOf($haplotype)));
    }

    /** 2本の染色体の対の鍵（順は問わない）。1本だけなら、その鍵 */
    public static function pairKey(array $h1, ?array $h2): string
    {
        return $h2 === null ? self::haplotypeKey($h1) : self::makeGenotypeKey(self::haplotypeKey($h1), self::haplotypeKey($h2));
    }

    /** 鍵を、その組のハプロタイプに戻す。W（伴性の座位を持たない染色体）は null */
    public static function keyToHaplotype(string $group, string $key): ?array
    {
        return $key === 'W' ? null : array_combine(AgapornisLoci::lociOfGroup($group), explode('|', $key));
    }

    /** 伴性の組の子の鍵が、娘（W を持つ）か */
    public static function isDaughter(string $key): bool { return in_array('W', explode('/', $key), true); }

    /** 1座位だけの子の鍵 → 遺伝子型の表記 */
    public static function genotypeOf(string $key): string { return implode('', explode('/', $key)); }

    /** 連鎖する組の子の表記（染色体1/染色体2。メスの Z は 〈Z〉/W）→ ハプロタイプの対 */
    public static function haplotypes(string $group, string $raw): array
    {
        return array_map(fn($k) => self::keyToHaplotype($group, $k), explode('/', $raw));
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
    public function estimate(array $familyMap, string $targetPosition, int $maxOffspring = AgapornisLoci::MAX_OFFSPRING): array
    {
        // 個体の欄は連想配列だけを受け付ける。文字列・数・null の欄は「その位置にはいない」とする（以前は型の誤りで止まった）。
        // 子の並びは位置（offspring_N）を保つため、番号を詰めない
        // 子の数の上限（画面の家系図と同じ）。上限を超える入力は計算せず、上限を伝える
        if (count($familyMap['offspring'] ?? []) > $maxOffspring) throw new InvalidArgumentException('too many offspring');
        $this->familyMap = $familyMap;
        $this->targetPosition = $targetPosition;
        $this->targetBird = $this->getBirdAt($targetPosition);
        $this->prepareSameBirds();
        if (!empty($this->targetBird)) $this->targetBird = $this->getBirdAt($this->targetPosition) ?? $this->targetBird;   // 同じ1羽の、代表の位置の記録

        if (empty($this->targetBird)) throw new InvalidArgumentException('no bird at the target');
        if (empty($this->targetBird['sex'])) throw new InvalidArgumentException('no sex for the target');

        $results = [];
        $this->inputIssues = $this->readings = [];
        $this->sexJoint = [];

        // AgapornisLoci::LOCI の全座位を処理
        $this->unshown = $this->unshownCombinations();
        foreach (array_keys(AgapornisLoci::LOCI) as $locusKey) {
            $this->priorMode = 'equal';
            $inference = $this->inferLocus($locusKey);
            $equal = $this->lastShares;
            // 事前分布への依存: 創始個体の変異アレルをまれ（野生型 90%）とした事前分布でも計算し、結果が変わる座位に印を付ける
            $this->priorMode = 'rare';
            $this->inferLocus($locusKey);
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
            $inference['hiddenPossible'] = empty($inference['inconsistent']) && !self::isOpen($inference) && AgapornisLoci::mayNotShow($locusKey, (string)$inference['topGenotype']);
            $results[] = $inference;
        }
        $jointTop = $this->alignJointTop($results);
        $sexTop = $this->alignSexTop($results);

        // テスト交配提案を生成
        $testBreedings = $this->generateTestBreedingProposals($results);

        // 連鎖座位の相（Phase）を推論
        $linkagePhase = $this->inferLinkagePhase();

        return [
            'success' => true,
            'target' => [
                'position' => $targetPosition,
                'sex' => $this->targetBird['sex'],
                'phenotype' => $this->targetBird['phenotype'] ?? [],
            ],
            'loci' => $results,
            'testBreedings' => $testBreedings,
            'confidence' => $this->confidenceSummary($results, $jointTop, $sexTop),
            'inputIssues' => array_values($this->inputIssues),
            'clashing' => array_keys(array_filter($this->birds(), [GeneticsCalculator::class, 'recordClashes'])),
            'lookless' => $this->lookless(),
            // 連鎖遺伝情報
            'linkage' => $linkagePhase,
        ];
    }

    /**
     * ダークとバイオレットを1組として推定したとき、2座位の最有力を「最も確率の高い組」にそろえ、その組の確率を返す（組で推定していなければ null）。
     * 座位ごとに最有力を選ぶと、同時にはありえない組になりうる: ダークグリーンに見える個体は「Dd・vv」か「dd・Vv」で 50% ずつなのに、
     * 以前は dd と vv（ただのグリーン）を選び、50% × 50% = 25% を「正確」と書いていた。
     * @return array|null ['loci' => [座位, 座位], 'genotypes' => [遺伝子型, 遺伝子型], 'exactPercent' => その組の確率（%）]
     */
    private function alignJointTop(array &$results): ?array
    {
        if (!$this->hasLookalikeBird()) return null;
        $at = array_flip(array_column($results, 'locusKey'));
        foreach (self::JOINT_LOCI as $l) if (!empty($results[$at[$l]]['inconsistent'])) return null;
        $post = $this->locusPosterior(self::JOINT_KEY);
        $total = array_sum($post);
        $live = array_filter($post, fn($p) => $p > 0);
        // 同率の組は、先に並んだほう（並べ替えの実装に頼らない）
        $best = null;
        foreach ($live as $pair => $p) if ($best === null || $p > $live[$best] + self::SHARE_TIE * $total) $best = $pair;
        $genotypes = explode(self::JOINT_SEP, $best);
        foreach (self::JOINT_LOCI as $i => $l) {
            $this->setTop($results[$at[$l]], $genotypes[$i]);
        }
        return ['loci' => self::JOINT_LOCI, 'genotypes' => $genotypes] + self::chance($live[$best] / $total * 100, count($live) > 1);
    }

    /** 座位の最有力を、指定した候補にする（確率はその候補のもの） */
    private function setTop(array &$r, string $genotype): void
    {
        foreach ($r['candidates'] as $k => $c) {
            if ($c['genotype'] !== $genotype) continue;
            $r['topGenotype'] = $c['genotype']; $r['topPercent'] = $c['exactPercent'];
            // 一番の候補と同率なら、一覧でも先に置く
            if (self::reaches($c['exactPercent'], $r['candidates'][0]['exactPercent'])) {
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
     * @return array|null ['sex' => 性別, 'loci' => [座位…], 'genotypes' => [遺伝子型…], 'exactPercent' => その組の確率（%）]
     */
    private function alignSexTop(array &$results): ?array
    {
        $t = $this->targetPosition;
        if ($this->positionSex($t) !== null) return null;
        $at = array_flip(array_column($results, 'locusKey'));
        $best = $this->sexJoint()['top'];
        if ($best === null) return null;
        foreach ($best['loci'] as $i => $l) $this->setTop($results[$at[$l]], $best['genotypes'][$i]);
        return ['sex' => $best['sex'], 'loci' => $best['loci'], 'genotypes' => $best['genotypes']] + self::chance($best['p'] * 100, $best['rivals']);
    }

    /**
     * 位置から個体を取得
     */
    private function getBirdAt(string $position): ?array
    {
        $idx = AgapornisLoci::childIndex($position);
        if ($idx !== null) return $this->familyMap['offspring'][$idx] ?? null;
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
     * モデルの前提:
     * - 座位ごとに独立に推定する。連鎖（LINKAGE_GROUPS）は使わない。
     * - 家系図に親がいない個体（創始個体）の事前分布は、アレル頻度が等しいハーディー・ワインベルグ比
     *   （2アレルなら ++ 1/4・+a 1/2・aa 1/4、伴性メスは各アレル等確率）。実際の集団の頻度は分からないので、情報の無い仮の値である。
     * - 観察（obs）は 0 か 1。遺伝子型の記録があればその遺伝子型、無ければ羽色の見た目と両立する遺伝子型だけを残す。
     *   羽色が未入力・未定義の個体は、何も絞り込まない（不明は不明のまま）。
     */
    private function inferLocus(string $locusKey): array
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
        if (in_array($locusKey, $this->unshown, true) || ($total > 0 && !$bySex && $this->evidenceElsewhere($evidenceKey) <= 0)) $total = 0.0;
        $candidates = [];
        $this->lastShares = [];
        if ($total > 0) {
            // ありうる候補は、重みが 0 でないもの（重みは確率の積と和だけなので、ありえない候補はちょうど 0。小さい割合を切り捨てると、子30羽の家族で、残る候補を消して「100.0%」と書いた）。割合は丸めずに持つ（積・平均・しきい値・並びは丸める前の値で決め、丸めるのは文字にする displayPercent だけ）
            $live = array_filter($post, fn($p) => $p > 0);
            $total = array_sum($live);
            foreach ($live as $g => $p) $this->lastShares[$g] = $p / $total * 100;
            $order = array_flip(array_keys($live));   // 同率の候補は、もとの順
            uksort($live, fn($a, $b) => abs($this->lastShares[$a] - $this->lastShares[$b]) > self::SHARE_TIE ? $this->lastShares[$b] <=> $this->lastShares[$a] : $order[$a] <=> $order[$b]);
            foreach (array_keys($live) as $g) $candidates[] = ['genotype' => (string)$g] + self::chance($this->lastShares[$g], count($live) > 1);
        }
        $result = $this->formatLocusResult($locusKey, $candidates);
        if ($total <= 0) {
            // 家系図の観察どうしが矛盾している（どの遺伝子型でも説明できない）。別の値で埋めずに、矛盾として返す
            $result['inconsistent'] = true;
            // 見た目の観察が確かでない座位: それを外すと矛盾が消えるなら、ありうる説明として知らせる。確率は作らない（頻度が分からない）。記録された遺伝子型は外さない
            if (!in_array($locusKey, $this->unshown, true) && ($note = AgapornisLoci::contradictionNote($locusKey)) !== null && $this->fitsWithoutLook($locusKey)) $result['excuse'] = $note;
        }
        return $result;
    }

    /** 確かでない見た目の観察（AgapornisLoci::doubtfulLook）を外せば、その座位の記録がそろうか */
    private function fitsWithoutLook(string $locusKey): bool
    {
        $this->lookSetAside = true; $this->locusCache = $this->steady = [];
        try {
            if ($this->isSexLinked($locusKey) && $chicks = $this->unknownSexChicks()) {
                $own = in_array($this->targetPosition, $chicks, true);
                return $this->jointSum([$locusKey => $this->parentPairs($locusKey, $chicks, $own)], array_values(array_diff($chicks, [$this->targetPosition])), $own)[0] > 0;
            }
            return min(array_sum($this->locusPosterior($locusKey)), $this->evidenceElsewhere($locusKey)) > 0;
        } finally { $this->lookSetAside = false; $this->locusCache = $this->steady = []; }
    }

    /** @var string[] 変異を見分けられない組み合わせの羽色の個体に、出ているはずの変異がどれも出られない座位 */
    private array $unshown = [];

    /**
     * どの変異かを見分けられない組み合わせの羽色（ユーメラニンを減らす変異が2つ以上）は、座位ごとには何も言えない（observedLocus）。
     * それでも、どれか1つは出ている: 家族の記録からそのどれも出られない個体が居れば、その組み合わせの座位を矛盾とする
     */
    private function unshownCombinations(): array
    {
        [$target, $bird] = [$this->targetPosition, $this->targetBird];
        $places = array_merge(array_keys(array_diff_key($this->familyMap, ['offspring' => 1])), array_map([AgapornisLoci::class, 'childPlace'], array_keys($this->familyMap['offspring'] ?? [])));
        $bad = [];
        foreach ($places as $pos) {
            $this->targetPosition = (string)$pos; $this->targetBird = $this->getBirdAt((string)$pos);
            $mixed = AgapornisLoci::eumelaninCombination(AgapornisLoci::lookGenotype($this->phenotypeOf($this->targetBird ?? [])) ?? []);
            $canShow = function (string $l) use ($pos): bool {
                // 重みがどれも 0 の座位（きょうだいや祖先の記録が、その座位で合わない）では、この個体と父母だけで見る。それでも 0 なら、その座位だけで矛盾と分かる
                $post = array_filter($this->shownPosterior($l), fn($w) => $w > 0) ?: array_filter($this->withParentsOnly((string)$pos, fn() => $this->shownPosterior($l)), fn($w) => $w > 0);
                return !$post || array_filter(array_keys($post), fn($g) => AgapornisLoci::genotypeData()['loci'][$l]['genotypes'][$g]['phenoForm'] !== null);
            };
            if ($mixed && !array_filter($mixed, $canShow)) $bad = array_merge($bad, $mixed);
        }
        [$this->targetPosition, $this->targetBird] = [$target, $bird];
        $this->locusCache = [];
        return array_values(array_unique($bad));
    }

    /** 対象の、その座位の重み。性別が不明の対象の伴性の座位は、オスとしての重みとメスとしての重みを足す（どちらかの性別でありうる遺伝子型は、ありうる） */
    private function shownPosterior(string $locusKey): array
    {
        $t = $this->targetPosition; $out = [];
        if (!$this->isSexLinked($locusKey) || $this->positionSex($t) !== null) return $this->locusPosterior($locusKey);
        foreach (AgapornisLoci::SEXES as $sex) {
            $this->sexOverride[$t] = $sex; $this->locusCache = [];
            foreach ($this->locusPosterior($locusKey) as $g => $w) $out[$g] = ($out[$g] ?? 0) + $w;
        }
        unset($this->sexOverride[$t]); $this->locusCache = [];
        return $out;
    }

    /** 家系図に、位置 $pos の個体とその父母だけが居るものとして $ask を行う */
    private function withParentsOnly(string $pos, callable $ask)
    {
        $kept = [$this->familyMap, $this->sameBirds, $this->repeated];
        $child = AgapornisLoci::childIndex($pos);
        $this->familyMap = array_intersect_key($this->familyMap, array_flip([$pos, ...array_values($this->parentsOf($pos) ?? [])]))
            + ($child === null ? [] : ['offspring' => [$child => $this->familyMap['offspring'][$child]]]);
        $this->sameBirds = $this->repeated = $this->locusCache = [];
        try { return $ask(); } finally { [$this->familyMap, $this->sameBirds, $this->repeated] = $kept; $this->locusCache = []; }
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
     * 家族の記録から、この座位が同じ組の座位の手がかりになりうるか: 家族が居て、だれかがこの座位でヘテロでありうる（どちらの染色体を受け取ったかが分かる）。
     * 何も書いていない個体（図の空欄も）は、記録のある個体（か対象）どうしを2方向以上でつなぐときだけ数える: 端に居るだけの個体は、何も伝えない
     */
    private function mayTell(string $locus): bool
    {
        $told = array_unique([...array_filter(array_map('strval', array_keys($this->birds())), [$this, 'tells']), $this->targetPosition]);
        if (count($told) < 2) return false;
        $above = fn(string $pos) => count(array_filter($told, fn($x) => strpos($x, $pos . '_') === 0));   // その祖先に居る、記録のある個体
        $mute = array_diff([...AgapornisLoci::ancestorPlaces(), $this->targetPosition], $told);
        foreach ($mute as $pos) {
            $up = $above($pos); $down = in_array($pos, AgapornisLoci::PARENTS, true) ? count(array_filter($told, fn($x) => AgapornisLoci::childIndex($x) !== null)) : (int)(count($told) > $up);
            if ($down + (int)($up > 0) > 1) return true;
        }
        foreach ($told as $pos) foreach ($this->locusGenotypes($locus, $this->positionSex((string)$pos)) as $g) {
            if (count(array_unique(AgapornisLoci::allelesOf($locus, $g))) > 1 && $this->obsWeight($locus, (string)$pos, $g) > 0) return true;
        }
        return false;
    }

    /**
     * 確信度のまとめ。2つの数は意味が違うので、別々に返す。
     * - meanLocus: 座位ごとの「最有力の遺伝子型の確率」の算術平均。座位1つあたりの当たりやすさの目安で、
     *   全座位の遺伝子型が同時に正しい確率ではない（14座位が全部 90% なら平均は 90% だが、同時に正しいのは約 22.9%）。
     * - allLoci: 全座位で最有力の遺伝子型が同時に正しい確率。座位ごとの確率の積。ダークとバイオレットを1組として推定したときは、
     *   2座位の確率を掛けずに、最有力の組の確率（jointTop）を1つ掛ける（2座位は独立ではない）。性別が不明の対象の伴性の座位も同じで、
     *   性別と各座位の組の確率（sexTop）を1つ掛ける（どの座位も同じ1羽の性別に従う）。
     *   このモデルは座位を独立に推定するので、未確定の座位が連鎖する組（LINKAGE_GROUPS）に2つ以上あるとき・1つでも、同じ組のほかの座位が手がかりになりうるとき（mayTell）は近似
     *   （連鎖する座位は一緒に遺伝するので、積は厳密ではない）。そのとき allLociExact は false。
     * 矛盾した座位（inconsistent）があれば、どちらも計算せず null を返す。
     */
    private function confidenceSummary(array $results, ?array $jointTop, ?array $sexTop): array
    {
        $inconsistent = array_values(array_map(fn($r) => $r['locusKey'], array_filter($results, fn($r) => !empty($r['inconsistent']))));
        $undetermined = array_values(array_map(fn($r) => $r['locusKey'], array_filter($results, [self::class, 'isOpen'])));
        $linkedUndetermined = [];
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) {
            $open = array_intersect($cfg['loci'], $undetermined);
            if (count($open) >= 2 || ($open && array_filter(array_diff($cfg['loci'], $open), [$this, 'mayTell']))) $linkedUndetermined[] = $group;
        }
        $mean = $joint = null;
        if (!$inconsistent && $results) {
            $mean = array_sum(array_column($results, 'topPercent')) / count($results);
            $joint = 1.0; $grouped = [];
            foreach (array_filter([$jointTop, $sexTop]) as $top) {
                $joint *= $top['exactPercent'] / 100;
                $grouped = array_merge($grouped, $top['loci']);
            }
            foreach ($results as $r) {
                if (!in_array($r['locusKey'], $grouped, true)) $joint *= $r['topPercent'] / 100;
            }
            $joint *= 100;
        }
        return [
            'meanLocus' => $mean,
            'meanLocusText' => $mean === null ? null : GeneticsCalculator::displayPercent($mean),
            'allLoci' => $joint,
            'allLociText' => $joint === null ? null : GeneticsCalculator::displayPercent($joint),
            'allLociExact' => $joint !== null && !$linkedUndetermined,
            'allLociAbout' => $joint !== null && $linkedUndetermined && GeneticsCalculator::percentBound($joint) === null,   // 約の印を付けるか（「<0.1」のような端の書き方には付けない）
            // 1組として推定した座位（ダークとバイオレット）と、その最有力の組・確率。組で推定していなければ null
            'jointTop' => $jointTop,
            // 性別が不明の対象で、伴性の座位の最有力をそろえた性別・組・確率。性別が分かっていれば null
            'sexTop' => $sexTop,
            'inconsistentLoci' => $inconsistent,
        ];
    }

    /** 創始個体の事前分布の種類: equal = 全アレル等頻度（既定）、rare = 野生型 90%・変異アレルで残り 10% を等分（依存の検出用） */
    private string $priorMode = 'equal';
    /** 候補が1つに決まっていない座位か */
    private static function isOpen(array $result): bool
    {
        return count($result['candidates']) !== 1;
    }

    /** 確率（%）の答えの形: 丸めない % の値と、画面に出す文字。probability と書くのは、どの答えでも 0〜1 の値だけ */
    private static function chance(float $percent, bool $open): array
    {
        return ['exactPercent' => $percent, 'percent' => GeneticsCalculator::displayPercent($percent, $open)];
    }

    /** 確率（%）が、その値に届いているか（浮動小数の誤差の幅は、届いたとみなす） */
    private static function reaches(float $percent, float $level): bool
    {
        return $percent >= $level - self::SHARE_TIE;
    }

    /** 試し交配を勧めるのは、一番の候補がこの確率（%）に届かない座位 */
    private const TEST_BELOW_PERCENT = 90;
    /** 試し交配の助言で、変異を持っていれば1羽以上に出る確率（%）の下限。羽数はこれから決まる（chicksFor） */
    private const TRIAL_SURE_PERCENT = 95;

    /** 丸める前の確率（ポイント）がこの幅の中にある候補は同率とみなす（浮動小数の誤差の幅） */
    private const SHARE_TIE = AgapornisLoci::ROUNDING;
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

    /** その位置の記録が、羽色か遺伝子型を言うか */
    private function tells(string $pos): bool
    {
        $bird = $this->getBirdAt($pos);
        return GeneticsCalculator::says($bird['genotype'] ?? [], (string)($bird['phenotype']['baseColor'] ?? ''));
    }

    /**
     * 家系図の2か所以上に居る同じ個体（individual が同じ祖先）を探す。父方と母方の祖父が同じ1羽のときなど。
     * 家系図を木として数えると、同じ1羽を別々の個体として数えてしまう（以前はそうしていて、祖父が共通のいとこ婚などで、
     * 子が劣性ホモになる確率を低く出した）。
     * 近い祖先から1羽ずつ、いちばん手前の位置を代表にする。その個体の親は代表の位置でだけ数えるので、ほかの位置の先に書かれた祖先は
     * 代表の位置の先へ写し（両方にあれば合わせ）、推定の対象がほかの位置かその先に居れば、代表の側の同じ位置へ移す
     */
    private function prepareSameBirds(): void
    {
        $this->sameBirds = $this->repeated = [];
        $positions = AgapornisLoci::ancestorPlaces();
        usort($positions, fn($a, $b) => AgapornisLoci::placeDepth($a) <=> AgapornisLoci::placeDepth($b) ?: strcmp($a, $b));   // 近い祖先から
        foreach ($positions as $main) {
            $id = GeneticsCalculator::birdId($this->familyMap[$main]['individual'] ?? null);
            if ($id === null || array_filter(array_keys($this->repeated), fn($cut) => AgapornisLoci::isAbove($main, $cut))) continue;
            $same = [$main];
            foreach ($positions as $pos) {
                if ($pos === $main || GeneticsCalculator::birdId($this->familyMap[$pos]['individual'] ?? null) !== $id || array_filter(array_keys($this->repeated), fn($cut) => AgapornisLoci::isAbove($pos, $cut))) continue;
                $same[] = $pos;
                $this->repeated[$pos] = true;
                foreach ($positions as $above) {
                    $to = $main . substr($above, strlen($pos));
                    if (!AgapornisLoci::isAbove($above, $pos) || empty($this->familyMap[$above])) continue;
                    if (empty($this->familyMap[$to])) { $this->familyMap[$to] = $this->familyMap[$above]; continue; }   // 名前だけの個体も写す（ほかの位置に居る同じ1羽だと分かる）
                    $who = array_map(fn($p) => GeneticsCalculator::birdId($this->familyMap[$p]['individual'] ?? null), [$to, $above]);
                    if ($who[0] !== null && $who[1] !== null && $who[0] !== $who[1]) continue;   // 別の鳥だと書いてある: 混ぜない
                    // 同じ1羽の、2か所の記録: 座位ごとに、書いてあるほうを採る（以前は片方の記録を丸ごと捨てていて、書いた側で答えが変わった）
                    [$one, $two] = array_map(fn($p) => ['sex' => (string)$this->positionSex($to), 'observed' => $this->familyMap[$p]['phenotype'] ?? []] + $this->familyMap[$p], [$to, $above]);
                    ['genotype' => $genotype, 'observed' => $look] = GeneticsCalculator::mergeRecords($one, $two);
                    $this->familyMap[$to] = ['genotype' => $genotype, 'phenotype' => $look, 'individual' => $who[0] ?? $who[1]] + $this->familyMap[$to];
                }
                if (AgapornisLoci::isAbove($this->targetPosition, $pos)) $this->targetPosition = $main . substr($this->targetPosition, strlen($pos));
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

    /** 子の位置の一覧（空欄も含む） @return string[] */
    private function childPlaces(): array
    {
        return array_map([AgapornisLoci::class, 'childPlace'], array_keys($this->familyMap['offspring'] ?? []));
    }

    /** 性別が不明の子の位置の一覧 @return string[] */
    private function unknownSexChicks(): array
    {
        return array_values(array_filter($this->childPlaces(),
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
        if ($top !== null) $top = ['p' => $top['p'], 'rivals' => count(array_filter($combos)) > 1, 'sex' => $top['key'][0], 'loci' => array_keys($use), 'genotypes' => array_slice($top['key'], 1)];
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
        foreach ($chicks as $c) $this->familyMap['offspring'][AgapornisLoci::childIndex($c)] = [];
        $blank = $own ? $target : $chicks[0];
        $this->familyMap['offspring'][AgapornisLoci::childIndex($blank)] = ['sex' => 'male'];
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
            foreach ($chicks as $c) foreach (AgapornisLoci::SEXES as $sex) {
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
        $rows = array_map(fn($combo) => [$combo, array_product(array_column($combo, 'base'))], $combos);
        foreach ($others as $c) {
            foreach ($rows as $i => [$combo]) {
                $male = $female = AgapornisLoci::SEX_SHARE;
                foreach ($combo as $row) { $male *= $row['chicks'][$c]['male']; $female *= $row['chicks'][$c]['female']; }
                $rows[$i][1] *= $male + $female;
                if ($rows[$i][1] <= 0) unset($rows[$i]);
            }
            $rows = self::rescaled($rows, 1);
        }
        foreach ($rows as [$combo, $w]) {
            if (!$own) {
                $total += $w;
                foreach ($combo as $l => $row) foreach ($row['target'] as $g => $p) $posts[$l][$g] = ($posts[$l][$g] ?? 0) + $w * $p / $row['base'];
                continue;
            }
            foreach (AgapornisLoci::SEXES as $sex) {
                $sums = array_map(fn($row) => array_sum($row['own'][$sex]), $combo);
                $whole = $w * AgapornisLoci::SEX_SHARE * array_product($sums);
                if ($whole <= 0) continue;
                $total += $whole;
                $keys = [$sex => $w * AgapornisLoci::SEX_SHARE];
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

    /** 座位 → 位置 → [読んだ記録, 仮に決めた性別, 観察（observation の答え）] */
    private array $readings = [];

    /** true のあいだ、確かでない見た目の観察（AgapornisLoci::doubtfulLook）を制約にしない。矛盾の説明を探すときだけ使う（fitsWithoutLook） */
    private bool $lookSetAside = false;

    private function positionExists(string $pos): bool
    {
        return !empty($this->getBirdAt($pos));
    }

    private function positionSex(string $pos): ?string
    {
        if (isset($this->sexOverride[$pos])) return $this->sexOverride[$pos];
        if (AgapornisLoci::childIndex($pos) !== null) {
            $sex = $this->getBirdAt($pos)['sex'] ?? null;
            return in_array($sex, AgapornisLoci::SEXES, true) ? $sex : null;
        }
        return AgapornisLoci::sexOfPlace($pos);
    }

    /** 親の側（sire・dam）→ その親の位置。家系図の構造上、親を持たない位置（曾祖父母）は null */
    private function parentsOf(string $pos): ?array
    {
        $up = AgapornisLoci::childIndex($pos) !== null ? AgapornisLoci::PARENTS
            : (AgapornisLoci::isAncestor($pos) && AgapornisLoci::placeDepth($pos) < AgapornisLoci::ANCESTOR_DEPTH ? AgapornisLoci::parentPlaces($pos) : null);
        return $up === null ? null : array_combine(AgapornisLoci::PARENTS, $up);
    }

    /**
     * その位置が親である組の [配偶者の位置, 子の位置の一覧]。祖父母・曾祖父母の組の子の位置は、空欄でも含める
     * （空欄の個体は観察なしとして周辺化し、その先の記録を伝える。以前は空欄で家系が切れ、その先の祖先・子孫を使っていなかった）
     */
    private function familyOf(string $pos): array
    {
        if (in_array($pos, AgapornisLoci::PARENTS, true)) {
            return [AgapornisLoci::otherParent($pos), array_values(array_filter($this->childPlaces(), fn($p) => $this->positionExists($p)))];
        }
        if (!AgapornisLoci::isAncestor($pos)) return ['', []];
        [$child, $side] = AgapornisLoci::placeStep($pos);
        return [AgapornisLoci::upPlace($child, AgapornisLoci::otherParent($side)), [$child]];
    }

    /** ダークとバイオレットを1組として同時に推定するときの鍵（遺伝子型は「ダーク&バイオレット」）。どちらも常染色体で、互いに独立に伝わる */
    private const JOINT_KEY = self::JOINT_LOCI[0] . self::JOINT_SEP . self::JOINT_LOCI[1];
    private const JOINT_LOCI = AgapornisLoci::LOOKALIKE_LOCI;
    private const JOINT_SEP = '&';

    private function isSexLinked(string $locusKey): bool
    {
        return !empty(AgapornisLoci::genotypeData()['loci'][$locusKey]['sexLinked']);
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

    /** 個体の見た目（羽色・濃さ） */
    private function phenotypeOf(array $bird): array
    {
        return GeneticsCalculator::lookOf(is_array($bird['genotype'] ?? null) ? $bird['genotype'] : [], is_array($bird['phenotype'] ?? null) ? $bird['phenotype'] : []);
    }

    /** 図に居る個体の全部 [位置 => 記録] */
    private function birds(): array
    {
        $birds = array_diff_key($this->familyMap, ['offspring' => 1]);
        foreach ($this->familyMap['offspring'] ?? [] as $i => $child) $birds[AgapornisLoci::childPlace($i)] = $child;
        return array_filter($birds);
    }

    /** 見た目を使わず、記録した遺伝子型だけで計算した個体の位置（遺伝子型も書かれていなければ、使ったものが無いので挙げない） @return string[] */
    private function lookless(): array
    {
        return array_keys(array_filter($this->birds(), fn($bird) => !AgapornisLoci::isLook($this->phenotypeOf($bird))
            && is_array($bird['genotype'] ?? null) && GeneticsCalculator::recordedLoci($bird['genotype'], (string)($bird['sex'] ?? ''))));
    }

    /** その位置の個体の羽色が紛れる見た目なら、ありうる（ダーク, バイオレット）の組の一覧（色名どおりと、もう一方）。でなければ null */
    private function jointReadings(string $pos): ?array
    {
        $pheno = $this->phenotypeOf($this->getBirdAt($pos) ?? []);
        if (!$pheno) return null;
        $other = AgapornisLoci::violetLookalike($pheno);
        if ($other === null) return null;
        $def = AgapornisLoci::lookGenotype($pheno) ?? [];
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
        return AgapornisLoci::canonicalGenotypes($locusKey)[$sex ?? 'male'];
    }

    /** 創始個体の事前分布（アレル頻度が等しいハーディー・ワインベルグ比） */
    private function founderPrior(string $locusKey, ?string $sex): array
    {
        if ($locusKey === self::JOINT_KEY) {
            $out = [];
            foreach ($this->founderPrior(self::JOINT_LOCI[0], $sex) as $a => $pa) foreach ($this->founderPrior(self::JOINT_LOCI[1], $sex) as $b => $pb) $out[$a . self::JOINT_SEP . $b] = $pa * $pb;
            return $out;
        }
        $freq = $this->priorMode === 'rare' ? AgapornisLoci::rareAlleleFrequencies($locusKey) : null; $all = $this->locusGenotypes($locusKey, $sex);
        return array_combine($all, array_map(fn($g) => AgapornisLoci::founderShare($locusKey, $g, $freq), $all));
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
        return $this->crosses[$key] = array_filter(GeneticsCalculator::crossTable()[$locusKey][$gf][$gm][$childSex]);
    }

    /**
     * 観察: その個体がこの遺伝子型でありうるか（1 か 0）
     * 1. 遺伝子型の記録があれば、その遺伝子型だけ（メスの伴性座位のホモ表記はヘミ接合と読む。無効な値は inputIssues に積み、絞り込まない）
     * 2. ダークは、濃さ欄か色名から決まればその遺伝子型だけ
     * 3. 羽色が定義にあれば、その色の見た目（phenoForm）と同じ遺伝子型だけ。色がその座位を表現していなければ、表現しない遺伝子型だけ。
     *    見た目の読み方の決まり（INO に隠される座位・紛れる見た目など）は AgapornisLoci::observedLocus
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
        // 観察は、その個体の記録と、仮に決めた性別だけで決まる。どちらかが替わったときだけ読み直す
        $bird = $this->getBirdAt($pos); $assumed = $this->sexOverride[$pos] ?? null; $read = $this->readings[$locusKey][$pos] ?? null;
        if ($read === null || $read[0] !== $bird || $read[1] !== $assumed) $read = $this->readings[$locusKey][$pos] = [$bird, $assumed, $this->observation($locusKey, $pos)];
        $o = $read[2];
        if ($o === null) return 1.0;
        if ($o['type'] === 'impossible') return 0.0;
        $info = AgapornisLoci::genotypeData()['loci'][$locusKey]['genotypes'][$g];
        if ($o['type'] === 'set') return in_array($g, $o['values'], true) ? 1.0 : 0.0;
        if ($this->lookSetAside && AgapornisLoci::doubtfulLook($locusKey, $o['value'], $this->phenotypeOf($bird ?? []))) return 1.0;
        return $info['phenoForm'] === $o['value'] ? 1.0 : 0.0;
    }

    private function observation(string $locusKey, string $pos): ?array
    {
        $bird = $this->getBirdAt($pos) ?? [];
        $data = AgapornisLoci::genotypeData();
        $loci = $data['loci'][$locusKey];
        $sex = $this->positionSex($pos);

        $raw = is_array($bird['genotype'] ?? null) ? $bird['genotype'] : [];
        // 性別を仮に決めて計算しているあいだは、性別で読み替えずに読む（下で、アレルの数がその性別と合うかを見る）。読めない値は、そのまま入力の誤りとして知らせる
        $known = GeneticsCalculator::recordLocusGenotype($raw, $locusKey, isset($this->sexOverride[$pos]) ? '' : (string)$sex) ?? GeneticsCalculator::writtenValue($raw, $locusKey);
        // 不明の座位と、確かめたか分からない野生型は、羽色の観察へ回す
        if (GeneticsCalculator::isUnknown($raw, $locusKey)) $known = null;
        if (is_string($known) && $known !== '') {
            // 性別が不明の個体を、計算のあいだだけ片方の性別として扱っているとき: 記録の伴性の値が言う性別（sexesOf）でない側は、入力の誤りではなく
            // 「この性別ではありえない」という観察（重み 0）
            // （以前は、合わない側で記録を捨てて絞り込まず、誤りとして警告していた。ホモ表記はオス・メスの両方に読んでいた）
            if (isset($this->sexOverride[$pos]) && $loci['sexLinked'] && isset($loci['genotypes'][$known])
                && !in_array($sex, GeneticsCalculator::sexesOfRecord($raw, ''), true)) return ['type' => 'impossible'];
            $canonical = AgapornisLoci::ofSex($locusKey, $known, (string)$sex);
            if ($canonical !== null) return ['type' => 'set', 'values' => [$canonical]];
            $this->inputIssues["$pos|$locusKey"] = ['position' => $pos, 'locus' => $locusKey, 'value' => $known];
        }

        $pheno = $this->phenotypeOf($bird);
        return AgapornisLoci::observedLocus($locusKey, $pheno);
    }

    /** 無効な遺伝子型の記録（推定には使わなかったもの）。位置と座位で1つ（同じ記録を何度読んでも、知らせは1つ）。結果の inputIssues に載せる */
    private array $inputIssues = [];

    /**
     * 個体の重み: 観察 × 親側の情報。空欄の位置は観察なし（その祖先の記録は親側の情報として使う）。
     * 家系図の構造に無い位置（''）は創始個体の事前分布
     */
    private function parentWeight(string $locusKey, string $pos, ?string $sex): array
    {
        if ($pos === '') return $this->founderPrior($locusKey, $sex);
        // 観察の重みは、その位置で仮に決めた遺伝子型が同じなら同じ
        $seen = $this->steady["O|$locusKey|$pos|" . ($this->pinned[$pos] ?? '')] ??= array_filter(array_combine($all = $this->locusGenotypes($locusKey, $sex), array_map(fn($g) => $this->obsWeight($locusKey, $pos, $g), $all)));
        $out = [];
        foreach ($this->upWeight($locusKey, $pos) as $g => $w) if ($w > 0 && isset($seen[$g])) $out[$g] = $w * $seen[$g];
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
        $key = AgapornisLoci::childIndex($child) !== null ? "$locusKey|$child|$sex|$gf|$gm" : null;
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
        // 祖先の親側の情報は、その上の位置だけで決まる: 上で仮に決めた遺伝子型が同じなら、仮に決め直しても同じ値（同じ1羽が何羽も居る家系図で、組の数だけ全部を数え直さない）
        if ($this->pinned && AgapornisLoci::childIndex($pos) === null) {
            $above = array_filter($this->pinned, fn($at) => AgapornisLoci::isAbove($at, $pos), ARRAY_FILTER_USE_KEY);
            return $this->steady["U|$locusKey|$pos|" . json_encode($above)] ??= $this->upWeightNow($locusKey, $pos, $sex);
        }
        return $this->locusCache["U|$locusKey|$pos|$sex"] ??= $this->upWeightNow($locusKey, $pos, $sex);
    }
    private function upWeightNow(string $locusKey, string $pos, ?string $sex): array
    {
        // 同じ個体の2か所目: 親と事前分布は、1つ目の位置で1度だけ数える
        if (isset($this->repeated[$pos])) return array_fill_keys($this->locusGenotypes($locusKey, $sex), 1.0);
        $parents = $this->parentsOf($pos);
        // 親の位置が空欄でも、その先の祖先と兄弟姉妹の記録を使う（空欄の親は観察なしとして周辺化する）。
        // 親が家系図の構造に無い位置（曾祖父母）だけが創始個体
        if ($parents === null) return $this->founderPrior($locusKey, $sex);
        ['sire' => $f, 'dam' => $m] = $parents;
        $wf = $this->parentWeight($locusKey, $f, 'male');
        $wm = $this->parentWeight($locusKey, $m, 'female');
        $siblings = array_values(array_filter($this->familyOf($f)[1], fn($c) => $c !== $pos));
        $out = array_fill_keys($this->locusGenotypes($locusKey, $sex), 0.0);
        if (!$siblings) {   // 祖先どうしの間には、ほかの子の欄が無い
            foreach ($wf as $gf => $pf) foreach ($wm as $gm => $pm) foreach ($this->transmission($locusKey, (string)$gf, (string)$gm, $sex) as $g => $p) $out[$g] += $pf * $pm * $p;
            return $out;
        }
        $pairs = [];
        foreach ($wf as $gf => $pf) foreach ($wm as $gm => $pm) $pairs[] = [(string)$gf, (string)$gm, $pf * $pm];
        foreach ($this->broodWeights($locusKey, $pairs, $siblings) as [$gf, $gm, $w]) foreach ($this->transmission($locusKey, $gf, $gm, $sex) as $g => $p) $out[$g] += $w * $p;
        return $out;
    }

    /** 父母の遺伝子型の組 [父, 母, 重み] に、子みなの尤度を掛けたもの（重みが 0 の組は落とす）。どの組も小さくなったら、いちばん重い組を 1 に直す（子が数百羽あると、倍精度の下限を割って 0 になる） */
    private function broodWeights(string $locusKey, array $pairs, array $children): array
    {
        $weigh = fn(array $rows): array => array_filter($rows, fn($row) => $row[2] > 0);
        $pairs = $weigh($pairs);
        foreach ($children as $c) {
            $pairs = $weigh(array_map(fn($row) => [$row[0], $row[1], $row[2] * $this->childLikelihood($locusKey, $c, $row[0], $row[1])], $pairs));
            $pairs = self::rescaled($pairs, 2);
        }
        return $pairs;
    }

    /** 行の欄 $at の重みが、みな倍精度の下限に近づいたら、いちばん重い行を 1 に直す。比だけが意味を持つ */
    private static function rescaled(array $rows, $at): array
    {
        $top = $rows ? max(array_column($rows, $at)) : 0.0;
        if ($top <= 0 || $top > AgapornisLoci::WEIGHT_FLOOR) return $rows;
        foreach ($rows as $i => $_) $rows[$i][$at] /= $top;
        return $rows;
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
        $pairs = [];
        foreach ($genos as $g) foreach ($wy as $gy => $py) $pairs[] = $isSire ? [(string)$g, (string)$gy, $py] : [(string)$gy, (string)$g, $py];
        $out = array_fill_keys($genos, 0.0);
        foreach ($this->broodWeights($locusKey, $pairs, $children) as [$gf, $gm, $w]) $out[$isSire ? $gf : $gm] += $w;
        return $this->locusCache[$key] = $out;
    }




    /**
     * 結果のフォーマット
     */
    private function formatLocusResult(string $locusKey, array $candidates): array
    {
        $top = $candidates[0] ?? null;

        return [
            'locusKey' => $locusKey,
            'topGenotype' => $top['genotype'] ?? '?',
            'topPercent' => $top['exactPercent'] ?? 0,
            'candidates' => $candidates,
        ];
    }

    /**
     * テスト交配提案を生成
     */
    private function generateTestBreedingProposals(array $results): array
    {
        $proposals = [];
        $sex = $this->targetBird['sex'];
        $open = fn(array $r) => !self::reaches($r['topPercent'], self::TEST_BELOW_PERCENT) && count($r['candidates']) >= 2;

        // ダークが決まっておらず、バイオレットを持つかもしれないとき（ダークグリーンに見える個体・ルチノー・グリーンなど、羽色によらない）:
        // グリーン系の子では、ダーク1因子もバイオレット1因子も同じダークグリーンの見た目なので（VIOLET_LOOKALIKES）、2座位を別々に試す助言は役に立たない。
        // 決まるのはパーブルー系の子だけ（ダークとバイオレットが別の色として見える）なので、1つの助言にまとめる。
        // 対象がパーブルーを持たなければ子は全部グリーン系になり、ダークグリーンに見える子（パーブルーのスプリット）をもう一度
        // パーブルー系と交配する2世代目が要る。そのことも文言に入れる（以前は言わなかった）。
        // 以前はダークグリーンに見える個体だけをまとめていて、ルチノーには「子に1羽でもダークグリーンが出ればダークを持つ」と言い切っていた
        $joint = [];
        $byLocus = array_column($results, null, 'locusKey');
        $violet = $byLocus[AgapornisLoci::VIOLET_LOCUS] ?? null;
        $maybeViolet = $violet !== null && ($open($violet) || !AgapornisLoci::isWild(AgapornisLoci::VIOLET_LOCUS, $violet['topGenotype']));
        // ダーク・バイオレット・パーブルーの記録がどれか成り立たなければ、決め手の子を数えられないので、この2座位の助言は出さない（合わない座位の知らせが先）
        $countable = !array_filter([...self::JOINT_LOCI, AgapornisLoci::SERIES_LOCUS], fn($l) => !$byLocus[$l]['candidates']);
        if ($countable && $open($byLocus[AgapornisLoci::DARKNESS_LOCUS]) && $maybeViolet) {
            $joint = array_values(array_filter(self::JOINT_LOCI, fn($l) => $open($byLocus[$l])));
            $proposals[] = $this->lookalikeAdvice($joint, $byLocus);
        }

        // INO で読めない座位では、INO の相手は変異を隠し持ちうるし、INO になった子は変異を見せない。相手は INO を持たない個体に限る（tb_mate_no_ino）。
        // 対象が INO を持つ（かもしれない）オスなら、それでも娘には INO になる子が居る。息子は母（INO でないメス）の Z を必ず1本受け取るので隠れない: 数えるのを息子だけにする
        // （tb_sons_only。相手の条件も言う）。対象の性別が分からなければ、オスとしての条件を付ける（メスでも成り立つ）
        $ino = $byLocus[AgapornisLoci::INO_LOCUS];
        $data = AgapornisLoci::genotypeData();
        $mayHide = $sex !== 'female' && (!empty($ino['inconsistent']) || array_filter($ino['candidates'], fn($c) => in_array(AgapornisLoci::COLOR_NAME_INO_ALLELE, $data['loci'][AgapornisLoci::INO_LOCUS]['genotypes'][$c['genotype']]['alleles'], true)));
        $notes = fn(string $locus): array => ['noteKeys' => array_merge(
            in_array($locus, AgapornisLoci::unreadInIno(), true) ? [$mayHide ? 'tb_sons_only' : 'tb_mate_no_ino'] : [],
            AgapornisLoci::isSexLinked($locus) && $sex !== 'male' ? ['tb_if_male'] : [])];
        foreach ($proposals as $i => $p) $proposals[$i] = $p + $notes($p['loci'][0]);

        foreach ($results as $result) {
            if (!$open($result)) continue;

            $locusKey = $result['locusKey'];
            if (in_array($locusKey, $joint, true) || !$countable && in_array($locusKey, self::JOINT_LOCI, true)) continue;

            // スプリット確認用のテスト交配
            $proposal = $this->proposeTestBreeding($locusKey, $byLocus, $sex);
            if ($proposal) {
                $proposals[] = $proposal + $notes($locusKey);
            }
        }

        return $proposals;
    }

    /**
     * 特定座位のテスト交配を提案。文言は画面の辞書（tb_…）の項目名と差し込む値（params）で返す
     * （以前は日本語の文をそのまま返していて、どの言語の画面でも日本語で表示されていた）
     */
    private function proposeTestBreeding(string $locusKey, array $byLocus, string $sex): ?array
    {
        $isSexLinked = AgapornisLoci::isSexLinked($locusKey);

        // 伴性の座位: メスは表現型で確定するので、試し交配は要らない。性別が分からなければ「オスなら」と断って出す（tb_if_male）。オスとしての候補が1つなら、それも見た目で決まっている
        if ($isSexLinked && ($sex === 'female' || count(array_filter($byLocus[$locusKey]['candidates'], fn($c) => count(AgapornisLoci::allelesOf($locusKey, $c['genotype'])) === 2)) < 2)) return null;

        // 優性・不完全優性（ダーク・バイオレット・ドミナントパイド・ペールヘッド）: 変異アレルを持つかは、野生型（発現しない）個体との
        // 交配で分かる。子に1羽でも出れば保有、すべての子に出れば2因子の見込みが高い。発現個体のホモ（VV など）と組むと子はみな発現し、何も分からない
        $type = AgapornisLoci::LOCI[$locusKey]['type'];
        if (AgapornisLoci::isDominant($type)) {
            $trial = in_array($locusKey, AgapornisLoci::LOOKALIKE_LOCI, true) ? $this->lookalikeTrial($locusKey, $byLocus, false) : self::trial($locusKey, self::carried($locusKey), AgapornisLoci::wildGenotype($locusKey));
            if ($trial === null) return $this->lookalikeAdvice([$locusKey], $byLocus);   // もう片方の座位と紛れて、1回の交配では決まらない
            // バイオレットはグリーン系の子では見分けにくい（observation と同じ扱い）ので、相手はパーブルー系（アクアなど）の非バイオレット
            return [
                'loci' => [$locusKey],
                'recommendationKey' => [AgapornisLoci::VIOLET_LOCUS => 'tb_dominant_violet', AgapornisLoci::DARKNESS_LOCUS => 'tb_dominant_dark'][$locusKey] ?? 'tb_dominant',
                'expectedResultKey' => 'tb_dominant_result',
                'params' => [],
                'trials' => [$trial],
            ];
        }

        // 伴性劣性: オスのスプリット確認 → 発現メスと交配。息子にも娘にも、同じ割合で出る（息子は母からも変異を受け取る）
        if ($isSexLinked) return ['loci' => [$locusKey], 'recommendationKey' => 'tb_sl_male', 'expectedResultKey' => 'tb_recessive_result', 'params' => [],
            'trials' => [self::trial($locusKey, self::carried($locusKey), AgapornisLoci::genotypeFrom($locusKey, [self::mutantAllele($locusKey)]))]];

        // 常染色体劣性: 候補に出ている変異アレルのホモの個体と交配する。複数の変異アレルを持つ座位（パーブルー）では、どのホモと組むかを示す
        $data = AgapornisLoci::genotypeData()['loci'][$locusKey];
        $wild = AgapornisLoci::wildAllele($locusKey);
        $mutant = current(array_filter(array_merge(...array_map(fn($c) => $data['genotypes'][$c['genotype']]['alleles'], $byLocus[$locusKey]['candidates'])), fn($a) => $a !== $wild));
        $homo = AgapornisLoci::genotypeFrom($locusKey, [$mutant, $mutant]);
        return [
            'loci' => [$locusKey],
            'recommendationKey' => 'tb_recessive',
            'expectedResultKey' => 'tb_recessive_result',
            'params' => ['genotype' => $homo],
            'trials' => [self::trial($locusKey, AgapornisLoci::genotypeFrom($locusKey, [$wild, $mutant]), $homo)],
        ];
    }

    /** その座位の変異を1本だけ持つオスの遺伝子型（試し交配で、いちばん出にくい持ち方） */
    private static function carried(string $locus): string
    {
        return AgapornisLoci::genotypeFrom($locus, [AgapornisLoci::wildAllele($locus), self::mutantAllele($locus)]);
    }

    /** 座位の表で最初の、野生型でないアレル（パーブルーならアクア。助言の文が例に挙げる） */
    private static function mutantAllele(string $locus): string
    {
        return current(array_diff(array_map('strval', array_keys(AgapornisLoci::LOCI[$locus]['alleles'])), [AgapornisLoci::wildAllele($locus)]));
    }

    /** ほかの座位と紛れない座位の羽数: 持つ個体（$carrier）の息子のうち、持たない個体の子には出ない見た目の割合から求める */
    private static function trial(string $locus, string $carrier, string $mate): array
    {
        $table = GeneticsCalculator::crossTable()[$locus]; $forms = AgapornisLoci::genotypeData()['loci'][$locus]['genotypes'];
        $looks = fn(string $bird) => array_map(fn($g) => (string)$forms[$g]['phenoForm'], array_map('strval', array_keys($table[$bird][$mate]['male'])));
        $never = $looks(AgapornisLoci::wildGenotype($locus));
        return self::chicksFor($locus, array_sum(array_filter($table[$carrier][$mate]['male'], fn($g) => !in_array((string)$forms[$g]['phenoForm'], $never, true), ARRAY_FILTER_USE_KEY)));
    }

    /** ダークとバイオレットが紛れるときの助言: パーブルー系の子で決める（$loci: 決まっていない座位） */
    private function lookalikeAdvice(array $loci, array $byLocus): array
    {
        return ['loci' => $loci, 'recommendationKey' => 'tb_dark_or_violet', 'expectedResultKey' => 'tb_dark_or_violet_result', 'params' => [],
            'trials' => array_map(fn($l) => $this->lookalikeTrial($l, $byLocus, true), $loci)];
    }

    /**
     * ダーク・バイオレットの羽数。グリーン系の子では紛れる（violetTwin）うえ、ダークはパーブルーと連鎖するので、対象のダーク・バイオレット・パーブルーの候補と
     * 並べ方を全部並べ、決め手の子がいちばん出にくい場合で数える（以前は連鎖を見ず、1/4 と手で書いていた。並べ方しだいで、8羽で 90% のはずが 44%）。
     * もう片方の座位のせいで決め手の子が出ないことがあるなら null。$joint なら、パーブルー系の子で決める助言（tb_dark_or_violet）: 対象がパーブルーを持たなければ、決まるのは2世代目（パーブルーのスプリットの子）なので、その子で数える
     */
    private function lookalikeTrial(string $locus, array $byLocus, bool $joint): ?array
    {
        [$other] = array_values(array_diff(self::JOINT_LOCI, [$locus]));
        $may = fn(string $l) => array_map('strval', array_column($byLocus[$l]['candidates'], 'genotype'));
        $wild = AgapornisLoci::wildAllele(AgapornisLoci::SERIES_LOCUS); $aqua = self::mutantAllele(AgapornisLoci::SERIES_LOCUS);
        $blues = array_unique(array_map(fn($g) => $joint && AgapornisLoci::isWild(AgapornisLoci::SERIES_LOCUS, $g) ? AgapornisLoci::genotypeFrom(AgapornisLoci::SERIES_LOCUS, [$wild, $aqua]) : $g, $may(AgapornisLoci::SERIES_LOCUS)));
        // 相手: ダークもバイオレットも出ていない個体。バイオレットを調べるときと、まとめて調べるときは、パーブルー系（アクア）
        $mate = AgapornisLoci::genotypeFrom(AgapornisLoci::SERIES_LOCUS, array_fill(0, 2, $joint || $locus === AgapornisLoci::VIOLET_LOCUS ? $aqua : $wild));
        // もう片方の座位は、候補を全部（90% 以上でも、候補が2つ残っていれば決まっていない）
        $birds = [];
        foreach ($may($other) as $o) foreach ($blues as $blue) $birds[] = [$other => $o, AgapornisLoci::SERIES_LOCUS => $blue];
        // 決め手: 対象がこの変異を持たないなら、どの候補でも出ない見た目
        $never = [];
        foreach ($birds as $bird) foreach ($this->sonLooks([$locus => AgapornisLoci::wildGenotype($locus)] + $bird, $mate) as $looks) $never += $looks;
        $share = 1.0;
        foreach ($birds as $bird) foreach ($this->sonLooks([$locus => self::carried($locus)] + $bird, $mate) as $looks) $share = min($share, array_sum(array_diff_key($looks, $never)));
        return $share > AgapornisLoci::ROUNDING ? self::chicksFor($locus, $share) : null;   // どの子を見ても決め手にならない
    }

    /** ダーク・バイオレット・パーブルーだけの個体 × パーブルーが $mate の個体の、子の見た目（紛れるものは1つにまとめる）ごとの割合。ダークとパーブルーの並べ方ごとに1つ */
    private function sonLooks(array $bird, string $mate): array
    {
        [$d, $v, $p] = [AgapornisLoci::DARKNESS_LOCUS, AgapornisLoci::VIOLET_LOCUS, AgapornisLoci::SERIES_LOCUS];
        $linked = GeneticsCalculator::linkedCrossTable()[AgapornisLoci::groupOf($d)]; $forms = AgapornisLoci::genotypeData()['loci'];
        $pair = fn(array $dark, array $blue) => GeneticsCalculator::crossKey([$d => $dark[0], $p => $blue[0]], [$d => $dark[1], $p => $blue[1]]);
        $dark = AgapornisLoci::splitGenotype($d, $bird[$d]); $blue = AgapornisLoci::splitGenotype($p, $bird[$p]);
        $with = $pair(AgapornisLoci::splitGenotype($d, AgapornisLoci::wildGenotype($d)), AgapornisLoci::splitGenotype($p, $mate));
        $out = [];
        foreach (array_unique([$pair($dark, $blue), $pair($dark, array_reverse($blue))]) as $way) {
            $looks = [];
            foreach ($linked['cross'][$way][$with]['male'] as $both => $share) foreach (GeneticsCalculator::crossTable()[$v][$bird[$v]][AgapornisLoci::wildGenotype($v)]['male'] as $vg => $vs) {
                $chick = array_combine($linked['loci'], explode($linked['sep'], (string)$both)) + [$v => $vg];
                $twin = AgapornisLoci::violetTwin($chick);
                if ($twin !== null && !$twin[1]) $chick = $twin[0] + $chick;
                $look = implode($linked['sep'], array_map(fn($l) => (string)$forms[$l]['genotypes'][$chick[$l]]['phenoForm'], [$d, $v, $p]));
                $looks[$look] = ($looks[$look] ?? 0) + $share * $vs;
            }
            $out[] = $looks;
        }
        return $out;
    }

    /** 助言に書く羽数: 子1羽に $share の割合で出る変異が、TRIAL_SURE_PERCENT 以上の確率で1羽以上に出る、いちばん少ない数と、その確率（%、表示用） */
    private static function chicksFor(string $locus, float $share): array
    {
        $none = 1.0 - $share;   // 子1羽に出ない割合
        $n = (int)ceil(log(1 - self::TRIAL_SURE_PERCENT / 100) / log($none));
        return ['locus' => $locus, 'minOffspring' => $n, 'chance' => GeneticsCalculator::displayPercent(100 * (1 - $none ** $n))];
    }

    // ========================================
    // 連鎖遺伝の相（Phase）推論
    // ========================================

    /**
     * 対象個体の連鎖する組の相（並べ方）の事後確率。家系図の父・母と、対象が親である子（とその相手）を使い、
     * 計算は GeneticsCalculator::phasePosterior（組換え率と配偶子の確率）。ヘテロが2座位以上の組だけを返す。
     * （以前は色名の文字列（"lacewing" など）と子の数の割合のしきい値で cis / trans を当てていた）
     */
    private function inferLinkagePhase(): array
    {
        $t = $this->targetPosition;
        $rec = fn(?string $pos) => ($pos !== null && $pos !== '' && $this->positionExists($pos))
            ? ['sex' => $this->positionSex($pos)] + $this->getBirdAt($pos) : null;
        // 家系図の全員を、個体の一覧にして渡す（祖父母・兄弟姉妹の記録も、登録画面・交配計算と同じ規則で使う）。番号は、同じ1羽が2か所に居れば同じ番号
        // （以前は位置を番号にしていて、父方と母方の祖父が同じ1羽でも別の鳥と数え、登録画面と違う確率を出した）
        $who = function (?string $pos): ?string { $id = $pos === null ? null : GeneticsCalculator::birdId($this->getBirdAt($pos)['individual'] ?? null); return $id !== null ? "=$id" : $pos; };
        $birds = $lines = [];
        $written = array_filter(AgapornisLoci::ancestorPlaces(), [$this, 'positionExists']);
        foreach ([...AgapornisLoci::ancestorPlaces(), ...$this->childPlaces()] as $pos) {
            if (($r = $rec($pos)) === null) {   // 空欄の祖先も、その先に書いた祖先が居れば、性別だけの個体として置く（以前はここで家族が切れ、その先の記録を使わなかった）
                if (!array_filter($written, fn($up) => AgapornisLoci::isAbove($up, $pos))) continue;
                $r = ['sex' => $this->positionSex($pos)];
            }
            $up = isset($this->repeated[$pos]) ? [] : $this->parentsOf($pos) ?? [];   // 同じ1羽の、2か所目の先は、代表の位置へ写してある
            $id = $who($pos); $line = array_filter($up, fn($p) => $this->positionExists($p));
            $bird = ['id' => $id, 'sex' => (string)$r['sex'], 'genotype' => $r['genotype'] ?? [], 'observed' => $r['phenotype'] ?? [], 'pedigree' => array_map($who, $line) + array_map($who, $up) + ['sire' => null, 'dam' => null]];
            if (isset($birds[$id])) {   // 2か所目: 記録は座位ごとに、親は欄ごとに、書いてあるほうを採る
                $bird = GeneticsCalculator::mergeRecords($birds[$id], $bird) + ['pedigree' => $lines[$id] + array_map($who, $line) + array_filter($birds[$id]['pedigree']) + $bird['pedigree']] + $birds[$id];
            }
            $lines[$id] = ($lines[$id] ?? []) + array_map($who, $line);
            $birds[$id] = $bird;
        }
        $out = (new KinPhases($birds))->posterior($who($t)); $own = $birds[$who($t)] ?? [];
        // 推定は対象自身の相を使わないので、記録にある相も添える（推定だけを出すと、記録した相が失われたように見える）
        foreach ($out as $group => $row) $out[$group]['recorded'] = in_array($said = GeneticsCalculator::storedPhase($group, is_array($own['genotype'] ?? null) ? $own['genotype'] : []), array_column($row['arrangements'], 'label'), true) ? $said : null;
        return $out;
    }

    /**
     * 子の記録が、両親の記録から生まれうるかを調べる（家系図の入力時の整合性チェック）。
     * 各個体は ['sex', 'phenotype' => ['baseColor'], 'genotype' => [座位 => 遺伝子型]]。
     * 家系推定と同じ観察の読み方で、座位ごとに「観察に合う遺伝子型の割り当てがあるか」を見る。
     * 羽色しか分からない親は、隠れたスプリットを持ちうる（グリーン × グリーン → アクアの子は成り立つ）。
     * @return array ['consistent' => bool, 'loci' => 成り立たない座位, 'explained' => どの座位にもありうる説明があるなら、座位 => 説明の文の鍵（無ければ空）]
     */
    public function checkOffspringConsistency(array $sire, array $dam, array $child): array
    {
        $sire['sex'] = 'male'; $dam['sex'] = 'female';
        $r = $this->estimate(['sire' => $sire, 'dam' => $dam, 'offspring' => [$child]], AgapornisLoci::childPlace(0));
        $bad = $r['confidence']['inconsistentLoci']; $notes = array_filter(array_column($r['loci'], 'excuse', 'locusKey'));
        return [
            'consistent' => !$bad,
            'loci' => $bad,
            'explained' => array_diff($bad, array_keys($notes)) ? [] : $notes,
        ];
    }

    /**
     * 同じ父母の子たちが、そろって生まれうるか。1羽ずつなら成り立つ子どうしが、合わせると成り立たないことがある（隠れたスプリットの仮定が子ごとに食い違う）。
     * 生まれうるかは、同じ記録の子が何羽いても変わらないので、違う記録だけを見る。
     * @return array 1羽ずつの確かめでは言えない、合わない座位のキー
     */
    public function checkBroodConsistency(array $sire, array $dam, array $children): array
    {
        $sire['sex'] = 'male'; $dam['sex'] = 'female'; $children = array_values(array_unique($children, SORT_REGULAR));
        if (count($children) < 2) return [];
        $bad = $this->estimate(['sire' => $sire, 'dam' => $dam, 'offspring' => $children], AgapornisLoci::childPlace(0), count($children))['confidence']['inconsistentLoci'];
        foreach ($bad ? $children : [] as $c) $bad = array_diff($bad, $this->checkOffspringConsistency($sire, $dam, $c)['loci']);
        return array_values($bad);
    }
}





class GeneticsCalculator
{
    /** 羽色が多すぎる表では、確率がこれ未満の羽色を省く */
    private const LIST_THRESHOLD = 0.0001;
    /** 羽色 × 性別の数がこれ以下なら、画面の表に全部を載せる。超えるときは LIST_THRESHOLD 未満を省き、省いた確率を載せる（1行が画面の1枚の札になる）。遺伝子型の組の数は見ない */
    private const COLOUR_LIMIT = 3000;
    /** CSV（phenotype_only）で全部を返す羽色 × 性別の数の上限。行は1つずつ作って書き出す（looksInOrder）ので、9 万行でも PHP の標準のメモリ（128MB）に収まる（以前は行を全部ためて、82,944 行の組が途中で止まった） */
    private const COLOUR_LIMIT_ALL = 90000;

    /** 二重組換えの割合の下限。ふだんは 0（出典の率のとおり）。相が「二重組換えは無い」という前提だけで決まったかを調べるときに上げる */
    private float $minDouble = 0.0;
    /** 「二重組換えが少しでもあれば」を調べるときの、二重組換えの割合 */
    private const SOME_DOUBLE = 0.001;
    /** 記録に書いた相の確率の和が 1 とみなせる幅（書き出しで丸めてあるので、計算の誤差より広い） */
    private const WRITTEN_SUM_ERROR = 1e-6;
    /** 分からない座位の、野生型でないアレルをまれとして数えるか（phasePosterior の priorSensitive を調べるとき） */
    private bool $rareAlleles = false;
    /** phasePosterior の priorSensitive を調べるか（印を使わない計算では省く） */
    private bool $priorCheck;

    public function __construct(bool $priorCheck = true, bool $rareAlleles = false)
    {
        [$this->priorCheck, $this->rareAlleles] = [$priorCheck, $rareAlleles];
    }

    /**
     * 1座位だけを変えた交配の子の分布（性別ごとに合計1）。同じ組のほかの座位は、どの親も野生型として伝える（羽色は要らないので作らない）
     * @return array ['male' => [正規の遺伝子型 => 確率], 'female' => [...]]
     */
    private function locusCross(string $locus, string $male, string $female): array
    {
        $group = AgapornisLoci::groupOf($locus);
        $rest = []; foreach (AgapornisLoci::lociOfGroup($group) as $l) $rest[$l] = (string)AgapornisLoci::wildAllele($l);
        $ways = fn(string $g) => array_map(fn($way) => [$way[0] + $rest, $way[1] === null ? null : $way[1] + $rest, $way[2]], self::lone($locus, $g));
        $out = ['male' => [], 'female' => []];
        foreach ($this->crossGroup($group, $ways($male), $ways($female)) as $sex => $dist) {
            foreach ($dist as $key => $p) {
                $v = AgapornisLoci::canonicalGenotype($locus, $this->convertToGenotypeArrayV7([$group => (string)$key])[$locus]);
                $out[$sex][$v] = ($out[$sex][$v] ?? 0) + $p;
            }
        }
        return array_map([self::class, 'shares'], $out);
    }

    /**
     * 連鎖する組（LINKAGE_GROUPS）ごとの交配表。親のハプロタイプの組から、組換え率を使って子の分布を出す
     * （calculateOffspring と同じ crossGroup）。繁殖計画（BreedingPlan）が引く。
     * 子は座位ごとの正規の遺伝子型の組（loci の順に sep でつなぐ）で表す。
     * @return array [組] => ['loci', 'sep', 'cross' => [父の鍵][母の鍵] => ['male' => [子の組 => 確率], 'female' => [...]]]
     */
    public static function linkedCrossTable(): array
    {
        static $cache = null;
        if ($cache !== null) return $cache;
        $calc = new self();
        $sep = '|';
        $table = [];
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) {
            $loci = $cfg['loci'];
            $sexLinked = AgapornisLoci::isSexLinkedGroup($group);
            // すべてのハプロタイプ（座位ごとのアレルの組み合わせ）
            $haps = [[]];
            foreach ($loci as $l) {
                $next = [];
                foreach ($haps as $h) foreach (array_keys(AgapornisLoci::LOCI[$l]['alleles']) as $a) $next[] = $h + [$l => (string)$a];
                $haps = $next;
            }
            $pairs = [];
            foreach ($haps as $i => $h1) {
                foreach ($haps as $j => $h2) {
                    if ($j < $i) continue;
                    $pairs[GametesGenerator::pairKey($h1, $h2)] = [$h1, $h2];
                }
            }
            $females = $sexLinked ? array_combine(array_map([GametesGenerator::class, 'haplotypeKey'], $haps), array_map(fn($h) => [$h], $haps)) : $pairs;
            $tuple = function (string $genoKey) use ($calc, $group, $loci, $sep) {
                $g = $calc->convertToGenotypeArrayV7([$group => $genoKey]);
                return implode($sep, array_map(fn($l) => AgapornisLoci::canonicalGenotype($l, $g[$l]), $loci));
            };
            $cross = [];
            foreach ($pairs as $mk => [$m1, $m2]) {
                foreach ($females as $fk => $f) {
                    $out = ['male' => [], 'female' => []];
                    foreach ($calc->crossGroup($group, [[$m1, $m2, 1.0]], [[$f[0], $f[1] ?? null, 1.0]]) as $sex => $dist) {
                        foreach ($dist as $gk => $p) { $t = $tuple($gk); $out[$sex][$t] = ($out[$sex][$t] ?? 0) + $p; }
                    }
                    $cross[$mk][$fk] = array_map([self::class, 'shares'], $out);
                }
            }
            $table[$group] = ['loci' => $loci, 'sep' => $sep, 'cross' => $cross];
        }
        return $cache = $table;
    }

    /** 記録（sex・genotype・observed）の羽色と、確かめた遺伝子型が両立しないか（登録画面が断る食い違いと同じ判定）。登録画面・取り込み・一覧・配合・組の評価・計画・家系図の、どれもここに聞く。「不明」の座位は数えない */
    public static function recordClashes(array $bird): bool
    {
        $sex = is_string($bird['sex'] ?? null) ? $bird['sex'] : ''; $colour = ((array)($bird['observed'] ?? $bird['phenotype'] ?? []))['baseColor'] ?? null;
        return is_string($colour) && !AgapornisLoci::colourFits($sex, self::recordedLoci((array)($bird['genotype'] ?? []), $sex), $colour);
    }

    /** 羽色 $colour と合わない座位（どれを直せばよいか。全部を「不明」に戻せば、羽色と合う）: 1つだけでも合わないものと、残りのうち2つの組で合わないもの（ダークとバイオレットなど）。それでも合わなければ、外すと合うものも。記録が羽色と合っていれば [] */
    public static function clashingLoci(string $sex, array $genotype, string $colour): array
    {
        $told = self::recordedLoci($genotype, $sex); $fits = fn(array $values): bool => AgapornisLoci::colourFits($sex, $values, $colour);
        if ($fits($told)) return [];
        $alone = array_filter(array_keys($told), fn($l) => !$fits([$l => $told[$l]])); $rest = array_diff_key($told, array_flip($alone));
        if ($fits($rest)) return array_values($alone);   // 組の総当たりは、1つで合わない座位を除いても合わないときだけ
        $named = array_merge($alone, array_filter(array_keys($rest), fn($l) => (bool)array_filter(array_keys($rest), fn($m) => $m !== $l && !$fits([$l => $rest[$l], $m => $rest[$m]]))));
        $rest = array_diff_key($told, array_flip($named));
        return array_values(array_merge($named, $fits($rest) ? [] : array_filter(array_keys($rest), fn($l) => $fits(array_diff_key($rest, [$l => 0])))));
    }

    /**
     * 確率（%）の表示用の文字列（小数1桁）。丸めで「ありえない」「確実」に見せない:
     * 0 より大きいのに 0.0 に丸まる値は「<0.1」、100 に届かないのに 100.0 に丸まる値は「>99.9」と書く
     * （以前は 0.0488% の子を「0.0%」と表示していた）。確率を文字にするのは、ここだけ。
     * 浮動小数の誤差（1e-9 % 未満）は 0・100 として扱う。ただし、ほかの候補が残ると分かっている答え（$open）では、どれほど小さい差でも 0・100 と書かない
     */
    public static function displayPercent(float $percent, bool $open = false): string
    {
        return self::percentBound($percent, $open) ?? number_format($percent, AgapornisLoci::PERCENT_DIGITS);
    }
    /** 丸めると 0 か 100 に見える割合の、端の書き方（「<0.1」「>99.9」）。端でなければ null */
    public static function percentBound(float $percent, bool $open = false): ?string
    {
        $small = AgapornisLoci::SMALLEST_PERCENT;
        if ($percent > ($open ? 0.0 : AgapornisLoci::ROUNDING) && $percent < $small / 2) return "<$small";
        if (($open || $percent < 100 - AgapornisLoci::ROUNDING) && $percent >= 100 - $small / 2) return '>' . (100 - $small);
        return null;
    }

    /** linkedCrossTable の親の鍵（染色体2本。順は問わない） */
    public static function crossKey(array $h1, ?array $h2): string { return GametesGenerator::pairKey($h1, $h2); }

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
        foreach (array_keys(AgapornisLoci::LOCI) as $locus) {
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
     * 1つの組（連鎖群の名前か、組に入らない座位の名前）の子の分布。交配の計算はどれもここを通る。
     * @param array $sire 父の並べ方の一覧 [[染色体1, 染色体2, 重み], ...]
     * @param array $dam 母の並べ方の一覧（Z の組では染色体1本。W と半分ずつ伝わる）
     * @param array|null $both 父と母の並べ方の組の重み（KinPhases::pair）。2羽の並べ方が独立なら null
     * @return array ['male' => [子の鍵 => 確率], 'female' => [...]]。伴性の組は合わせて1、常染色体の組はそれぞれ1
     */
    private function crossGroup(string $group, array $sire, array $dam, ?array $both = null): array
    {
        if ($both !== null) {   // 父と母の並べ方が独立でない組: 並べ方の組ごとに計算して合わせる
            $out = array_fill_keys(AgapornisLoci::SEXES, []);
            foreach (self::wayPairs($sire, $dam, $both) as [$h, $k, $w]) foreach ($this->crossGroup($group, [[$h[0], $h[1], 1.0]], [[$k[0], $k[1], 1.0]]) as $sex => $young) foreach ($young as $key => $p) $out[$sex][$key] = ($out[$sex][$key] ?? 0) + $w * $p;
            return $out;
        }
        $z = AgapornisLoci::isSexLinkedGroup($group);
        $young = GametesGenerator::combineGametes($this->linkedGameteMix($sire), $z ? GametesGenerator::generateZLinkedFemale($dam[0][0]) : $this->linkedGameteMix($dam));
        if (!$z) return ['male' => $young, 'female' => $young];
        $daughter = fn($key) => GametesGenerator::isDaughter((string)$key);
        return ['male' => array_filter($young, fn($k) => !$daughter($k), ARRAY_FILTER_USE_KEY), 'female' => array_filter($young, $daughter, ARRAY_FILTER_USE_KEY)];
    }

    /**
     * 連鎖の組 $group の、性別 $sex の子の並べ方の一覧 [[染色体1, 染色体2（メスの Z は null）, 確率, [座位 => 遺伝子型]], ...]（確率は、その性別の中で合わせて1）。繁殖計画が、次の世代の親として使う
     */
    public function kidWays(string $group, array $sire, array $dam, string $sex): array
    {
        $young = $this->crossGroup($group, $sire, $dam)[$sex]; $sum = array_sum($young); $out = [];
        foreach ($young as $key => $p) {
            $g = $this->convertToGenotypeArrayV7([$group => $key]);
            $out[] = [...GametesGenerator::haplotypes($group, $key), $p / $sum, array_combine(array_keys($g), array_map([AgapornisLoci::class, 'canonicalGenotype'], array_keys($g), $g))];
        }
        return $out;
    }

    /**
     * 父の並べ方と母の並べ方の組の一覧 [[父の並べ方, 母の並べ方, 重み], ...]。配合の計算も繁殖計画も、組の重みはここから取る。
     * @param array $sire 父の並べ方の一覧 [[染色体1, 染色体2, 重み], ...]
     * @param array|null $both 組の重み [[父の染色体1, 2, 母の染色体1, 2, 重み], ...]（KinPhases::pair）。無い・この2羽の並べ方に当たらないなら、2羽の並べ方は独立
     */
    public static function wayPairs(array $sire, array $dam, ?array $both): array
    {
        $same = fn(array $way, $x, $y) => $way[0] == $x && $way[1] == $y || $way[0] == $y && $way[1] == $x;
        $out = $told = [];
        foreach ($sire as $h) foreach ($dam as $k) {
            $out[] = [$h, $k, $h[2] * $k[2]];
            $told[] = array_sum(array_column(array_filter($both ?? [], fn($r) => $same($h, $r[0], $r[1]) && $same($k, $r[2], $r[3])), 4));
        }
        if (($total = array_sum($told)) > 0) foreach ($out as $i => $_) $out[$i][2] = $told[$i] / $total;
        return $out;
    }

    /** 1座位だけの、親の遺伝子型を並べ方の一覧の形にする（メスの Z は1本なので、2本目は null） */
    private static function lone(string $locus, string $genotype): array
    {
        $a = AgapornisLoci::splitGenotype($locus, $genotype);
        // resolveParent が検証しているので、ここに来るのは内部の誤り。別の値で続けずに止める
        if ($a === null) throw new InvalidArgumentException("cross: invalid genotype for $locus: \"$genotype\"");
        return [[[$locus => $a[0]], isset($a[1]) ? [$locus => $a[1]] : null, 1.0]];
    }

    /** 重みの表を、合計1の割合にする（注入する表なので、桁をそろえる） */
    private static function shares(array $dist): array
    {
        $total = array_sum($dist);
        return $total > 0 ? array_map(fn($p) => round($p / $total, 10), $dist) : $dist;
    }

    /**
     * 羽色（表現型）から、計算に使う遺伝子型を作る。
     *
     * - 羽色が未指定、または羽色の表に無いときは、エラーを積んで null を返す。未知の羽色を野生型として扱わない。
     * - 羽色から分かるのは「表現している座位」だけで、隠れたスプリットは分からない。スプリットなしとして計算するので、
     *   その仮定を $assumptions に積む（no_hidden_splits）。
     * - INO の色は濃さ欄が sf / df でない限りダーク因子が分からない。dd として計算し、仮定に積む（ino_dark_unknown）。
     * - グリーン系の「ダーク1因子」の色（バイオレットなし・1因子）は、ダークを1つ減らしバイオレットを1つ増やした個体とも取れる
     *   （violetLookalike）。$alternatives に2通りを重み（AgapornisLoci::founderShare。家系図の推定の始祖と同じ）つきで返し、仮定に積む（dark_or_violet。value・to は2通りのダーク・バイオレット、rates はその重み）。交配計算は2通りの結果を平均する。返り値は1つ目（色名どおりの読み方）。
     *
     * @param array|null $alternatives 出力: [[重み, 遺伝子型], ...]（重みの和は1。紛れない色では1通り）
     * @return array|null 座位キー => 遺伝子型（その性別の表記）
     */
    private function phenotypeToGenotype(string $baseColor, string $darkness, string $side, string $sex, array &$errors, array &$assumptions, ?array &$alternatives = null): ?array
    {
        $alternatives = null;
        $byColor = AgapornisLoci::genotypeData()['byColor'][$baseColor][$sex] ?? null;
        if ($byColor === null) {
            $errors[] = AgapornisLoci::colourError($baseColor) + ['parent' => $side];
            return null;
        }
        if (($wrong = AgapornisLoci::darknessError($darkness)) !== null) { $errors[] = $wrong + ['parent' => $side]; return null; }
        $geno = AgapornisLoci::overlay($sex, $byColor);
        $dark = AgapornisLoci::resolveDarkGenotype(['baseColor' => $baseColor, 'darkness' => $darkness]);
        if ($dark === null) {
            $dark = AgapornisLoci::wildGenotype(AgapornisLoci::DARKNESS_LOCUS);
            $assumptions[] = ['code' => 'ino_dark_unknown', 'parent' => $side, 'loci' => [AgapornisLoci::DARKNESS_LOCUS]];
        }
        $geno[AgapornisLoci::DARKNESS_LOCUS] = $dark;
        $alternatives = [[1.0, $geno]];
        $lookalike = AgapornisLoci::violetLookalike(['baseColor' => $baseColor, 'darkness' => $darkness]);
        if ($lookalike !== null) {
            // 重みは、家系図の推定の始祖と同じ（アレルの頻度を等しいとした、2座位の遺伝子型の割合）
            $share = array_map(fn($g) => array_product(array_map(fn($l) => AgapornisLoci::founderShare($l, $g[$l]), array_keys($lookalike))), [$geno, $other = array_merge($geno, $lookalike)]);
            $alternatives = [[$share[0] / array_sum($share), $geno], [$share[1] / array_sum($share), $other]];
            $assumptions[] = ['code' => 'dark_or_violet', 'parent' => $side, 'loci' => array_keys($lookalike), 'readings' => count($alternatives), 'rates' => array_map(fn($x) => self::displayPercent(100 * $x[0]), $alternatives),
                'value' => implode(' ', array_map(fn($l) => $geno[$l], array_keys($lookalike))), 'to' => implode(' ', $lookalike)];
        }
        // INO の色: ダーク以外の隠される座位（パイドなど）も見た目に出ないので、羽色からは野生型として読む。そう申告する
        $hidden = array_values(array_diff(AgapornisLoci::lociHiddenByIno($geno), [AgapornisLoci::DARKNESS_LOCUS]));
        if ($hidden) $assumptions[] = ['code' => 'ino_hidden', 'parent' => $side, 'loci' => $hidden];
        if ($reducers = AgapornisLoci::eumelaninCombination($geno)) $assumptions[] = ['code' => 'eumelanin_combination', 'parent' => $side, 'loci' => $reducers];
        // 見た目が同じで因子の数が違う遺伝子型がある座位（ドミナントパイドの Pi+ と PiPi）: 羽色からは色名どおりの1因子として計算する。そう申告する
        // （2因子の親なら、INO に隠されない子はみなその変異を表し、結果が変わる。以前は申告せず、申告は「隠れたスプリットなし」（劣性の話）だけだった）
        $loci = AgapornisLoci::genotypeData()['loci'];
        $sameLook = [];
        foreach ($geno as $l => $v) {
            $form = $loci[$l]['genotypes'][$v]['phenoForm'] ?? null;
            if ($form === null || isset($lookalike[$l]) || in_array($l, $hidden, true)) continue;
            $n = count(array_filter(AgapornisLoci::canonicalGenotypes($l)[$sex], fn($g) => ($loci[$l]['genotypes'][$g]['phenoForm'] ?? null) === $form));
            if ($n > 1) $sameLook[] = $l;
        }
        if ($sameLook) $assumptions[] = ['code' => 'dominant_single_factor', 'parent' => $side, 'loci' => $sameLook];
        // バイオレットの有無が見た目から決まらない羽色（INO の色・オリーブ・色名のダークと違う濃さを申告したグリーン系。docs/evidence.md 2c・2d）:
        // 羽色からは「無し」として計算する。そう申告する
        if (AgapornisLoci::observedLocus(AgapornisLoci::VIOLET_LOCUS, ['baseColor' => $baseColor, 'darkness' => $darkness]) === null) $assumptions[] = ['code' => 'violet_unknown', 'parent' => $side, 'loci' => [AgapornisLoci::VIOLET_LOCUS]];
        $assumptions[] = ['code' => 'no_hidden_splits', 'parent' => $side, 'assumed' => array_keys(AgapornisLoci::LOCI)];
        return $geno;
    }

    /**
     * 子孫計算 - 連鎖遺伝対応版
     *
     * GametesGenerator を使用して連鎖座位の組み換え率を考慮した計算を行う。
     */
    public function calculateOffspring(array $input): array
    {
        // 羽色の名前は、どの入口でも同じ規則で羽色のキーにする（colorKeyFromName）
        foreach (self::lookFields() as $field) if (is_string($input[$field] ?? null)) $input[$field] = AgapornisLoci::colorKeyFromName($input[$field]);
        // 入力の検証と正規化。不正・未知の値は別の値に置き換えず、エラーとして返す（Unknown ≠ Wild Type）
        $errors = []; $notices = []; $assumptions = [];
        [$f, $m] = [AgapornisLoci::parentSide('male'), AgapornisLoci::parentSide('female')];
        [$sire, $dam] = [$this->resolveParent($input, $f, 'male', $errors, $notices, $assumptions), $this->resolveParent($input, $m, 'female', $errors, $notices, $assumptions)];
        $both = $this->pairPhase($input[self::PAIR_PHASE] ?? '', $errors);
        // 並べ方の組の重みを使う組は、1羽ずつの相の前提（等しい重み・推定した重み）を言わず、組のことを1度だけ言う
        foreach ($both as $group => $rows) {
            if (count($sire[$group] ?? []) < 2 || count($dam[$group] ?? []) < 2) { unset($both[$group]); continue; }   // 相の決まっている（選んだ）親
            $assumptions = array_values(array_filter($assumptions, fn($a) => !in_array($a['code'], ['phase_unknown', 'phase_estimated'], true) || $a['group'] !== $group));
            $w = array_column($rows, 4); $assumptions[] = ['code' => 'phase_pair', 'group' => $group, 'loci' => AgapornisLoci::LINKAGE_GROUPS[$group]['loci'], 'arrangements' => count($w), 'value' => self::displayPercent(100 * max($w) / array_sum($w), count(array_filter($w)) > 1)];
        }
        // 3座位が連鎖する組で、すべてがヘテロの個体では、結果が二重組換えの割合に左右される。その割合は出典の3つの組換え率から
        // 決まるが、直接数えた実測ではない（docs/evidence.md）。前提として結果に載せる
        foreach (array_filter([$f => $sire, $m => $dam]) as $side => $parent) {
            foreach (array_filter(array_keys(AgapornisLoci::LINKAGE_GROUPS), [AgapornisLoci::class, 'hasDoubleCrossover']) as $group) {
                $all = array_filter($parent[$group] ?? [], fn($way) => $way[1] !== null && count(array_filter(array_keys($way[0]), fn($l) => $way[0][$l] !== $way[1][$l])) === count($way[0]));
                $loci = AgapornisLoci::lociOfGroup($group);
                if ($all) $assumptions[] = ['code' => 'double_crossover', 'parent' => $side, 'group' => $group, 'loci' => $loci, 'rates' => array_map([self::class, 'ratePercent'], AgapornisLoci::ratesOfThree($loci)),
                    'value' => self::ratePercent(AgapornisLoci::doubleCrossover($loci))];
            }
        }
        if ($errors) {
            return [
                'errors' => $errors,
                'notices' => $notices,
                'assumptions' => $assumptions,
                'phenotype' => [], 'genotype' => [],
            ];
        }
        foreach ([$f => $sire, $m => $dam] as $side => $parent) {
            foreach ($parent['loci'] as $field => $value) $input[self::fieldOf($side, $field)] = $value;
        }

        // 親の読み方が2通りあるとき（羽色が紛れる: dark_or_violet）は、父と母の読み方の組ごとに計算し、重みを掛けて合わせる
        $pairs = [];
        foreach ($sire['alternatives'] ?? [[1.0, $sire]] as [$ws, $s]) {
            foreach ($dam['alternatives'] ?? [[1.0, $dam]] as [$wd, $d]) $pairs[] = [$ws * $wd, $s, $d];
        }
        $parts = [];
        foreach ($pairs as [$w, $s, $d]) {
            // 独立に決まる単位ごとの、子の分布: 連鎖する組（相が未確定の親は、相の並べ方を重み付きで平均した配偶子分布を使う）と、
            // 組に入らない座位（値は resolveParent が検証済みの正規の遺伝子型）
            $cross = [];
            foreach (array_keys(AgapornisLoci::LINKAGE_GROUPS) as $group) $cross[$group] = $this->crossGroup($group, $s[$group], $d[$group], $both[$group] ?? null);
            foreach (AgapornisLoci::independentLoci() as $locus) $cross[$locus] = $this->crossGroup($locus, self::lone($locus, $s['loci'][$locus]), self::lone($locus, $d['loci'][$locus]));
            $parts[] = [$w, $cross];
        }

        // 羽色ごとの表だけが要るとき（CSV）: 遺伝子型を並べずに正確に求める（以前は全部を並べていて、11 座位以上のヘテロでメモリ不足で止まった）
        if (!empty($input['phenotype_only'])) {
            [$shares, $cut, , $loci] = $this->phenotypeTable($parts, self::COLOUR_LIMIT_ALL, false, false);
            $rows = $this->looksInOrder($shares, $loci);
            $result = ['phenotype' => empty($input['one_by_one']) ? iterator_to_array($rows, false) : $rows, 'genotype' => []];
            if ($cut) $result['omitted'] = ['phenotypeProbability' => 1 - array_sum($shares)];
            if ($notices) $result['notices'] = $notices;
            if ($assumptions) $result['assumptions'] = $assumptions;
            return $result;
        }

        // 結果を組み合わせる
        // 遺伝子型の一覧は、いつも全部（確率の和は1）。読み方の組ごとの確率を並べて持ったまま掛け合わせ、合わせた確率を書く
        $allResults = [];
        $weights = array_column($parts, 0);
        // 画面（offspring_records）は羽色の表だけを読むので、遺伝子型の一覧は作らない
        $withRecords = !empty($input['offspring_records']);
        if (!$withRecords) foreach (AgapornisLoci::SEXES as $childSex) {
            $this->enumerateGenotypes($this->jointUnits($parts, $childSex), 0, [], $weights, $childSex, $allResults);
        }

        // 結果を集約
        $crosses = $withRecords ? $this->openCrosses($sire, $dam, $assumptions) : [];
        $genotypeAggregated = [];

        for ($n = 0, $total = count($allResults); $n < $total; $n++) {
            $r = $allResults[$n];
            $allResults[$n] = null;   // 集計した行は手放す（同じ行を二重に持つと、組み合わせの多い交配でメモリが倍になる）
            $prob = $r['prob'];
            $sex = $r['sex'];
            $geno = $r['geno'];

            $genotype = $this->convertToGenotypeArrayV7($geno);
            $colorInfo = AgapornisLoci::resolveColor($genotype);
            $genotypeAggregated[] = ['genotype' => $geno, 'sex' => $sex, 'probability' => $prob, 'name' => AgapornisLoci::shownNames($colorInfo)];   // 同じ遺伝子型と性別の行は、2度来ない（enumerateGenotypes）
        }

        // 確率でソート
        uasort($genotypeAggregated, fn($a, $b) => $b['probability'] <=> $a['probability']);

        $genotypeResults = array_values($genotypeAggregated);

        // 羽色の表は、遺伝子型の一覧から作らず、いつも別に正確に求める（羽色の表を作る道は phenotypeTable の1つ）。
        // 羽色が多すぎて表から省いた分は、omitted に載せる（黙って捨てない）: 表の和 + omitted.phenotypeProbability = 1
        [$colours, $cut, $csvCut] = $this->phenotypeTable($parts, empty($input['no_filter']) ? self::COLOUR_LIMIT : PHP_INT_MAX, $withRecords, true, $crosses);
        $result = ['phenotype' => $colours, 'genotype' => $genotypeResults];
        if ($cut) $result['omitted'] = ['phenotypeProbability' => 1 - array_sum(array_column($colours, 'probability')), 'csvCut' => $csvCut];
        // 入力の読み替え（表記のそろえ）と、結果が依存する仮定（不明な情報の扱い）
        if ($notices) $result['notices'] = $notices;
        if ($assumptions) $result['assumptions'] = $assumptions;
        return $result;
    }

    /** 連鎖する組の子の表記（染色体1/染色体2。メスの Z は 〈Z〉/W）→ [並びによらない鍵, ハプロタイプの対] */
    private function haplotypePair(string $group, string $raw): array
    {
        $h = GametesGenerator::haplotypes($group, $raw);
        $keys = array_map(fn($x) => $x === null ? 'W' : json_encode($x), $h);
        sort($keys);
        return [implode('/', $keys), $h];
    }

    /**
     * 親の値が仮定（assumptions の assumed）の座位ごとに、子に出うる遺伝子型を並べる。
     * 仮定した座位の親は、その羽色のまま取りうる遺伝子型のどれでもよいものとして、1座位の交配表を引く。計算に使った値どうしの組は含めない。
     * @return array [座位 => ['male' => [遺伝子型, ...], 'female' => [...]], 連鎖する組 => openPairs の答え]
     */
    private function openCrosses(array $sire, array $dam, array $assumptions): array
    {
        $assumed = $values = array_fill_keys($sides = array_keys(AgapornisLoci::PARENT_SIDES), []);
        foreach ($assumptions as $a) {
            if (isset($a['assumed'])) $assumed[$a['parent']] = $a['assumed'];
        }
        foreach ($sides as $side) {
            $sex = AgapornisLoci::placeSex()[$side]; $parent = ['male' => $sire, 'female' => $dam][$sex];
            foreach ($parent['alternatives'] ?? [[1.0, $parent]] as [, $reading]) {
                $g = $reading['loci'];
                foreach ($g as $locus => $value) {
                    $values[$side][$locus][$value] ??= true;   // true = 計算に使った読み方の値、false = ほかに取りうる値
                    if (!in_array($locus, $assumed[$side], true)) continue;
                    foreach (AgapornisLoci::genotypesAlike($locus, $g, $sex, $parent['told'] ?? null, fn($l) => in_array($l, $assumed[$side], true)) as $other) $values[$side][$locus][$other] ??= false;
                }
            }
        }
        $out = [];
        foreach (array_unique(array_merge(...array_values($assumed))) as $locus) {
            $seen = ['male' => [], 'female' => []];
            foreach ($values[AgapornisLoci::parentSide('male')][$locus] as $f => $usedF) foreach ($values[AgapornisLoci::parentSide('female')][$locus] as $m => $usedM) {
                if ($usedF && $usedM) continue;   // 計算に使った値どうしの子は、組の子の値に入っている（読み方が2通りあるときは、その読み方で生まれる子の分だけ）
                foreach ($this->locusCross($locus, (string)$f, (string)$m) as $sex => $dist) $seen[$sex] += $dist;
            }
            $out[$locus] = array_map(fn($d) => array_map('strval', array_keys($d)), $seen);
        }
        foreach (array_keys(AgapornisLoci::LINKAGE_GROUPS) as $group) $out[$group] = $this->openPairs($group, $values, array_combine(array_map([AgapornisLoci::class, 'parentSide'], AgapornisLoci::SEXES), [$sire, $dam]));
        return $out;
    }

    /**
     * 連鎖する組で、親の仮定が違えば子に出うるハプロタイプの対 [並びによらない鍵 => [対, バイオレットの遺伝子型の一覧]]。仮定の座位を持つ親の配偶子は、取りうるアレルの組み合わせの全部
     * （ヘテロの並びが分からないので、どれもありうる）、ほかの親の配偶子は計算のとおり。娘の Z は1本で、並びは無いので、息子の分だけを作る。
     * ダークとバイオレットが紛れる色の親は、2つの読み方のどちらかで、混ざらない（ダークグリーンの親は Dd・vv か dd・Vv）。だからバイオレットの値をいっしょに持ち、子のバイオレットと合う対だけを数えられるようにする
     * @param array $values openCrosses の、親ごと・座位ごとの取りうる値
     */
    private function openPairs(string $group, array $values, array $parents): array
    {
        $loci = AgapornisLoci::lociOfGroup($group); $gametes = []; $open = false; $violet = AgapornisLoci::VIOLET_LOCUS;
        $alleles = fn(string $l, $g) => array_map('strval', array_unique(array_diff(AgapornisLoci::allelesOf($l, (string)$g), ['W'])));
        foreach ($parents as $side => $parent) {
            $gametes[$side] = [];   // ハプロタイプの鍵 → バイオレットのアレル
            $guessed = (bool)array_filter(array_intersect_key($values[$side], array_flip($loci)), fn($v) => in_array(false, $v, true)); $open = $open || $guessed;
            foreach ($parent['alternatives'] ?? [[1.0, $parent]] as [, $reading]) {
                $twin = AgapornisLoci::violetTwin($reading['loci']);
                foreach (array_keys($values[$side][$violet]) as $v) {
                    if ($twin && !in_array((string)$v, [$reading['loci'][$violet], $twin[0][$violet]], true)) continue;
                    if (!$guessed) {
                        if ($twin && (string)$v !== $reading['loci'][$violet]) continue;
                        $ways = $reading[$group];   // メスの Z は1本: [Z, null, 重み]
                        $keys = $ways[0][1] === null ? [GametesGenerator::haplotypeKey($ways[0][0])] : array_keys($this->linkedGameteMix($ways));
                    } else {
                        $haps = [[]];
                        foreach ($loci as $l) {
                            $held = $twin && isset($twin[0][$l]) ? [(string)$v === $reading['loci'][$violet] ? $reading['loci'][$l] : $twin[0][$l]] : array_keys($values[$side][$l]);
                            $can = array_unique(array_merge(...array_map(fn($g) => $alleles($l, $g), $held)));
                            $haps = array_merge(...array_map(fn($h) => array_map(fn($a) => $h + [$l => $a], $can), $haps));
                        }
                        $keys = array_map([GametesGenerator::class, 'haplotypeKey'], $haps);
                    }
                    foreach ($keys as $key) $gametes[$side][$key] = array_unique(array_merge($gametes[$side][$key] ?? [], $alleles($violet, $v)));
                }
            }
        }
        $out = []; [$ours, $theirs] = array_values($gametes);
        if ($open) foreach ($ours as $s => $sv) foreach ($theirs as $d => $dv) {
            [$key, $pair] = $this->haplotypePair($group, (string)array_key_first(GametesGenerator::combineGametes([$s => 1], [$d => 1])));
            $out[$key] ??= [$pair, []];
            foreach ($sv as $x) foreach ($dv as $y) $out[$key][1][] = AgapornisLoci::genotypeFrom($violet, [$x, $y]);
        }
        return $out;
    }

    /**
     * 羽色 × 性別の行に、登録の下書き（offspringRecordTemplate）を付ける。
     * 見た目では区別できない2色（AgapornisLoci::violetTwin。ダークグリーンとバイオレットグリーンなど）が、どちらもこの組から生まれるときは、
     * 'twin' にもう一方の色名を入れ、ダークとバイオレットを「不明」にして、似ている先の羽色で登録する。
     * 以前は、選んだ行のとおり「ダーク1因子・バイオレット無し」と確かめたことにして記録していて、半分は外れた
     */
    private function addRecordTemplates(array &$rows, array $crosses, array $jobs): void
    {
        // この組から生まれる子の値（性別・座位ごと）。親の値が仮定の座位は、仮定が違えば出うる値も。表から省いた子も入れるので、行からではなく、掛け合わせる前の類（$jobs）から取る
        $born = [];
        foreach ($jobs as [$sex, $class, $units]) foreach (array_merge([$class], ...array_map('array_values', $units)) as $c) foreach ($c['values'] as $byLocus) foreach ($byLocus as $l => $values) $born[$sex][$l] = ($born[$sex][$l] ?? []) + $values;
        foreach ($born as $sex => $byLocus) foreach ($byLocus as $l => $values) $born[$sex][$l] = array_values(array_unique(array_map('strval', array_merge(array_keys($values), $crosses[$l][$sex] ?? []))));
        foreach ($rows as &$row) {
            $child = array_map(fn($values) => (string)array_key_first($values), $row['_values']);
            $twin = AgapornisLoci::violetTwin($child);
            // 見た目の同じもう一方の色が、この組から生まれるか（表から省いた、確率の低い色でも）
            $other = $twin !== null && $this->isBorn($jobs, $row['sex'], $twin[0] + $child) ? AgapornisLoci::resolveColor($twin[0] + $child) : null;
            if ($other !== null) $row['twin'] = AgapornisLoci::shownNames($other);
            $row['record'] = $this->offspringRecordTemplate($row, $born[$row['sex']], $crosses);
            ['hidden' => $row['hidden']] = $row['record'];
            unset($row['record']['hidden']);
            if ($other !== null && !$twin[1]) $row['record']['colour'] = $other['key'];
        }
        unset($row);
        foreach ($rows as &$row) unset($row['_values'], $row['_haps']);
    }

    /** 羽色 × 性別の行の鍵。名前は resolveColor の値か、行の name */
    private static function rowKey(?string $colorKey, array $names, string $sex): string
    {
        return ($colorKey !== null ? 'key:' . $colorKey : 'name:' . $names[AgapornisLoci::NAME_LANGUAGES[0]]) . '|' . $sex;
    }
    /** 答えの行（phenotype）の鍵。同じ交配を2通りに計算した答えの、行どうしを結ぶ */
    public static function keyOfRow(array $row): string { return self::rowKey($row['colorKey'], $row['name'], $row['sex']); }

    /**
     * 交配結果の「見た目 × 性別」の組から、子を個体として登録するときの下書きを作る。
     * 組の子すべてで同じ遺伝子型の座位は記録し、子によって違う座位（スプリットかどうかが見た目で分からない）は「不明」にする。
     * 親の値が仮定（羽色から補った・記録で「不明」）の座位は、親がその羽色のほかの遺伝子型でも子の値が変わらないときだけ記録する。
     * （以前は仮定のまま「野生型と確かめた」と記録し、その子で親を推定すると、仮定が証拠になって確信が強まった）
     * 連鎖する組は、組の子すべてで（親の仮定が違っても）同じハプロタイプの対なら相が確定（haplotypes に入れる）、違えば入れない（相は不明）。
     * @param array $crosses openCrosses の値（親の値が仮定の座位 → 性別ごとの、子に出うる遺伝子型。連鎖する組 → 子に出うるハプロタイプの対）
     * @param array $born この組から生まれる、この性別の子の値（座位 → 値の一覧。親の仮定が違えば出うる値も）
     * @return array ['genotype' => [座位 → 正規の遺伝子型（記録する座位だけ）], 'unknown' => [座位, ...], 'shown' => unknown のうち、変異が見た目に出ている座位,
     *                'haplotypes' => [組 → [染色体1, 染色体2|null]], 'colour' => 行の色と違う羽色で登録するときの色キー,
     *                'hidden' => [隠した変異のある座位 → ['seen' => 組の子の遺伝子型, 'open' => 親の仮定が違えば出うる遺伝子型]]（addRecordTemplates が行へ移す）]
     */
    private function offspringRecordTemplate(array $agg, array $born, array $crosses): array
    {
        $genotype = $unknown = $shown = $haplotypes = $hidden = [];
        $child = array_map(fn($values) => (string)array_key_first($values), $agg['_values']);
        $twin = AgapornisLoci::violetTwin($child);
        $never = $twin !== null && array_filter($twin[0], fn($g, $l) => !in_array($g, $born[$l], true), ARRAY_FILTER_USE_BOTH) ? $twin[0] : [];   // 見た目の同じもう一方が、親の仮定が違ってもこの組から生まれないなら、その値は子の候補から外す
        $seen = ($twin !== null && !$twin[1] ? $twin[0] : []) + $child;   // 紛れる見た目は、似ている先の側で読む
        foreach (array_keys(AgapornisLoci::LOCI) as $locus) {
            $values = $agg['_values'][$locus];
            // この組から生まれる値のうち、この見た目の個体が持ちうるもの: 1つのときだけ、確かめた値として書く
            $can = array_values(array_diff(array_intersect($born[$locus], AgapornisLoci::genotypesAlike($locus, $seen, $agg['sex'], null, fn() => true)), isset($never[$locus]) ? [$never[$locus]] : []));
            $alike = isset($agg['twin']) && in_array($locus, AgapornisLoci::LOOKALIKE_LOCI, true);   // もう一方の色と、見た目では区別できない
            if (!$alike && !array_diff($can, [(string)array_key_first($values)]) && count($values) === 1) $genotype[$locus] = (string)array_key_first($values);
            else {
                $unknown[] = $locus;
                if (!in_array(false, array_map(fn($g) => AgapornisLoci::genotypeData()['loci'][$locus]['genotypes'][$g]['expressed'], array_keys($values)), true)) $shown[] = $locus;
            }
            if (array_intersect(array_keys(AgapornisLoci::LOCI[$locus]['alleles']), $agg['splits'])) $hidden[$locus] = ['seen' => array_map('strval', array_keys($values)), 'open' => array_values(array_intersect($can, $crosses[$locus][$agg['sex']] ?? []))];
        }
        foreach ($agg['_haps'] as $group => $pairs) {
            if (array_intersect($loci = AgapornisLoci::lociOfGroup($group), $unknown)) continue;
            if ($agg['sex'] === 'male' || !AgapornisLoci::isSexLinkedGroup($group)) foreach ($crosses[$group] ?? [] as $key => [$h, $violets]) {
                if (!isset($pairs[$key]) && !array_filter($loci, fn($l) => AgapornisLoci::genotypeFrom($l, [$h[0][$l], $h[1][$l]]) !== $genotype[$l]) && in_array($genotype[AgapornisLoci::VIOLET_LOCUS] ?? $violets[0], $violets, true)) $pairs[$key] = $h;
            }
            if (count($pairs) !== 1) continue;   // 並びの違う子も、この見た目と値で生まれうる（親の仮定が違えば、も含む）
            $h = array_values($pairs)[0];
            $haplotypes[$group] = [$h[0], $h[1] ?? null];
        }
        return ['genotype' => $genotype, 'unknown' => $unknown, 'shown' => $shown, 'haplotypes' => $haplotypes, 'hidden' => $hidden];
    }

    /**
     * 羽色 × 性別ごとの確率を、遺伝子型を並べずに正確に求める（画面の表も CSV も、羽色の表はここから取る）。
     * 独立に決まる単位（Z の連鎖群・常染色体の連鎖群・独立な座位）ごとに、同じ見た目になる遺伝子型を先に1つの類にまとめてから掛け合わせる。
     * INO が出ている子では、INO に隠される座位（AgapornisLoci::lociHiddenByIno）は見た目を分けないので、その座位の違いもまとめる。
     * 類の組と羽色の名前は1対1（色の署名と名前が1対1）なので、確率が $threshold 未満の枝は、ほかの羽色の確率を変えずに刈れる。
     * @param array $parts 親の読み方の組ごとの [重み, [単位（連鎖する組・独立な座位） → 性別 → 子の鍵 → 確率]]
     * @param bool $withSplits スプリットの一覧も作るか。作らないとき（CSV）は、行も作らず、looksInOrder へ渡す形（[性別と遺伝子型 → 確率]、4つめに座位の並び）で返す
     * @param int $limit 羽色 × 性別の数がこれ以下なら全部を返し、超えるときだけ LIST_THRESHOLD 未満を省く
     * @return array [羽色 × 性別の行（calculateOffspring の phenotype と同じ形。確率の高い順）, 省いた羽色があるか, CSV でも省く数か]
     */
    private function phenotypeTable(array $parts, int $limit, bool $withRecords, bool $withSplits = true, array $crosses = []): array
    {
        // 性別と、INO の乗る組の類ごとに、掛け合わせる単位の並びを作る（INO が出ているかで、ほかの単位の見え方が変わる）
        $jobs = []; $count = 0; $inoGroup = AgapornisLoci::groupOf(AgapornisLoci::INO_LOCUS);
        foreach (AgapornisLoci::SEXES as $sex) {
            $units = $this->jointUnits($parts, $sex);
            $first = $this->looksOf($inoGroup, $units[$inoGroup]);
            unset($units[$inoGroup]);
            $rest = [];
            foreach ($first as $class) {
                $hidden = AgapornisLoci::lociHiddenByIno($class['genotype']);
                $h = $hidden ? 1 : 0;
                if (!isset($rest[$h])) {
                    $rest[$h] = [];
                    foreach ($units as $field => $dist) $rest[$h][] = $this->looksOf($field, $dist, $hidden);
                }
                $jobs[] = [$sex, $class, $rest[$h]];
                $count += array_product(array_map('count', $rest[$h]));
            }
        }
        $threshold = $count <= $limit ? 0.0 : self::LIST_THRESHOLD;
        $weights = array_column($parts, 0);
        $rows = []; $cut = false;
        foreach ($jobs as [$sex, $class, $units]) {
            $this->addLooks($rows, $units, 0, array_map(fn($a, $b) => $a * $b, $weights, $class['prob']), [$class], $sex, $threshold, $withRecords, $withSplits, $cut);
        }
        if (!$withSplits) {
            arsort($rows);
            return [$rows, $cut, $count > self::COLOUR_LIMIT_ALL, array_keys(array_merge($jobs[0][1]['genotype'], ...array_map(fn($unit) => reset($unit)['genotype'], $jobs[0][2])))];
        }
        if ($withRecords) $this->addRecordTemplates($rows, $crosses, $jobs);
        uasort($rows, fn($a, $b) => $b['probability'] <=> $a['probability']);
        return [array_values($rows), $cut, $count > self::COLOUR_LIMIT_ALL];
    }

    /** phenotypeTable の確率だけの表（$shares）から、羽色 × 性別の行を1つずつ作る。$loci は遺伝子型の並び */
    private function looksInOrder(array $shares, array $loci): Generator
    {
        foreach ($shares as $look => $p) {
            $genotype = explode(',', $look); $sex = array_shift($genotype); $genotype = array_combine($loci, $genotype); $rows = [];
            $key = $this->phenotypeRow($rows, AgapornisLoci::resolveColor($genotype), $sex, $genotype);
            $rows[$key]['probability'] = $p;
            yield $rows[$key];
        }
    }

    /**
     * 1つの単位の遺伝子型の分布（jointUnits の値）を、見た目（INO に隠される座位を除く表現型の形）が同じものどうしでまとめる。
     * $inoHides: 組み合わせる INO の側の類が隠す座位。INO の乗る組そのものなら渡さず、遺伝子型ごとに求める。
     * スプリット・座位の値・ハプロタイプは、読み方の組ごとに、その組で生まれうる遺伝子型の分だけを持つ
     */
    private function looksOf(string $field, array $dist, ?array $inoHides = null): array
    {
        $data = AgapornisLoci::genotypeData()['loci'];
        $classes = [];
        foreach ($dist as $key => $probs) {
            $raw = [$field => $key];
            $genotype = $this->convertToGenotypeArrayV7($raw);
            $hidden = $inoHides ?? AgapornisLoci::lociHiddenByIno($genotype); $look = self::unitLook($genotype, array_keys($genotype), $hidden);
            if (!isset($classes[$look])) $classes[$look] = ['prob' => array_fill(0, count($probs), 0.0), 'genotype' => $genotype, 'splits' => [], 'values' => [], 'haps' => []];
            $c = &$classes[$look];
            $splits = array_fill_keys($this->extractSplitsV7($raw, $hidden), true);
            $pair = isset(AgapornisLoci::LINKAGE_GROUPS[$field]) ? $this->haplotypePair($field, (string)$key) : null;
            foreach ($probs as $i => $p) {
                if ($p <= 0) continue;
                $c['prob'][$i] += $p;
                $c['splits'][$i] = ($c['splits'][$i] ?? []) + $splits;
                foreach ($genotype as $locus => $g) $c['values'][$i][$locus][$data[$locus]['genotypes'][$g]['canonical']] = true;
                if ($pair !== null) $c['haps'][$i][$field][$pair[0]] = $pair[1];
            }
            unset($c);
        }
        return $classes;
    }

    /** 1つの単位の座位 $loci の見た目の署名（looksOf の類の鍵）。$hidden の座位は、違いを見ない */
    private static function unitLook(array $genotype, array $loci, array $hidden): string
    {
        $data = AgapornisLoci::genotypeData()['loci'];
        return implode('|', array_map(fn($l) => in_array($l, $hidden, true) ? '' : (string)$data[$l]['genotypes'][$genotype[$l]]['phenoForm'], $loci));
    }

    /** その見た目の子が、この組から生まれるか（$jobs は phenotypeTable の、性別・INO の側の類ごとの、掛け合わせる単位の並び） */
    private function isBorn(array $jobs, string $sex, array $genotype): bool
    {
        foreach ($jobs as [$s, $class, $units]) {
            if ($s !== $sex) continue;
            $hidden = AgapornisLoci::lociHiddenByIno($class['genotype']); $can = array_keys(array_filter($class['prob']));   // $can: ここまでの類がそろって生まれうる、親の読み方
            foreach ([[self::unitLook($class['genotype'], array_keys($class['genotype']), $hidden) => $class], ...$units] as $unit) {
                $found = $unit[self::unitLook($genotype, array_keys(reset($unit)['genotype']), $hidden)] ?? null;
                $can = $found === null ? [] : array_filter($can, fn($i) => $found['prob'][$i] > 0);
            }
            if ($can) return true;
        }
        return false;
    }

    /** phenotypeTable の掛け合わせ: 単位を1つずつ決め、全部決まったら羽色の行に確率・スプリット・記録の値を足す。$probs と刈り方は enumerateGenotypes と同じ */
    private function addLooks(array &$rows, array $units, int $i, array $probs, array $chosen, string $sex, float $threshold, bool $withRecords, bool $withSplits, bool &$cut): void
    {
        $prob = array_sum($probs);
        if ($prob <= 0) return;
        if ($prob < $threshold) { $cut = true; return; }
        if ($i < count($units)) {
            foreach ($units[$i] as $class) {
                $this->addLooks($rows, $units, $i + 1, array_map(fn($a, $b) => $a * $b, $probs, $class['prob']), array_merge($chosen, [$class]), $sex, $threshold, $withRecords, $withSplits, $cut);
            }
            return;
        }
        $genotype = array_merge(...array_column($chosen, 'genotype'));
        if (!$withSplits) { $look = implode(',', [$sex, ...array_values($genotype)]); $rows[$look] = ($rows[$look] ?? 0) + $prob; return; }   // 類の組と羽色は1対1なので、行にするのは書き出すとき
        $key = $this->phenotypeRow($rows, AgapornisLoci::resolveColor($genotype), $sex, $genotype);
        $row = &$rows[$key];
        $row['probability'] += $prob;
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
        foreach (AgapornisLoci::LOCI as $locus => $cfg) {   // 並びは、いつも座位の表の順
            foreach (array_keys($cfg['alleles']) as $allele) {
                if (!in_array($allele, $row['splits'] ?? [], true) || $allele === AgapornisLoci::wildAllele($locus)) continue;
                $values = $row['hidden'][$locus] ?? null;   // addRecordTemplates が入れた、この行の子の遺伝子型
                $with = fn(array $list) => array_filter($list, fn($g) => in_array($allele, AgapornisLoci::allelesOf($locus, $g), true));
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
        $key = self::rowKey($colorInfo['key'] ?? null, $colorInfo, $sex);
        if (!isset($rows[$key])) {
            $rows[$key] = [
                'name' => AgapornisLoci::shownNames($colorInfo),
                'sex' => $sex,
                'probability' => 0,
                'splits' => [],
                'colorKey' => $colorInfo['key'],
                'eyeColor' => $colorInfo['eye'],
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
        foreach ($parts as $i => [, $cross]) {
            foreach ($cross as $field => $bySex) {
                foreach ($bySex[$sex] as $key => $p) {
                    if (!isset($units[$field][$key])) $units[$field][$key] = array_fill(0, count($parts), 0.0);
                    $units[$field][$key][$i] = $p;
                }
            }
        }
        return $units;
    }

    /** 単位を1つずつ決めて遺伝子型を並べる。$probs は読み方の組ごとの確率（重みつき） */
    private function enumerateGenotypes(array $units, int $i, array $geno, array $probs, string $sex, array &$results): void
    {
        $prob = array_sum($probs);
        if ($prob <= 0) return;
        if ($i === count($units)) {
            $results[] = ['geno' => $geno, 'sex' => $sex, 'prob' => $prob];
            return;
        }
        $field = array_keys($units)[$i];
        foreach ($units[$field] as $key => $p) {
            $this->enumerateGenotypes($units, $i + 1, $geno + [$field => $key], array_map(fn($a, $b) => $a * $b, $probs, $p), $sex, $results);
        }
    }

    /**
     * 遺伝型をresolveColor用の配列に変換
     */
    public function convertToGenotypeArrayV7(array $geno): array
    {
        $result = [];

        // 連鎖の組: 「染色体/染色体」（メスの Z は「染色体/W」）を、座位ごとの遺伝子型にする
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => ['loci' => $loci]) {
            if (!isset($geno[$group])) continue;
            [$h1, $h2] = GametesGenerator::haplotypes($group, $geno[$group]);
            foreach ($loci as $l) {
                $pair = [$h1[$l] ?? AgapornisLoci::wildAllele($l), $h2 === null ? 'W' : ($h2[$l] ?? AgapornisLoci::wildAllele($l))];
                if (!AgapornisLoci::isSexLinked($l)) sort($pair);
                $result[$l] = implode('', $pair);
            }
        }

        // 独立座位
        foreach (AgapornisLoci::independentLoci() as $locus) {
            if (isset($geno[$locus])) $result[$locus] = GametesGenerator::genotypeOf($geno[$locus]);
        }

        return $result;
    }

    /**
     * スプリット情報の抽出
     */
    private function extractSplitsV7(array $geno, ?array $hidden = null): array
    {
        // スプリット = 見た目に出ていない変異アレル（その座位の見た目が野生型のまま、変異アレルを持つ）。
        // 連鎖する組（パーブルー・Z の座位）も座位ごとの遺伝子型にしてから見る。優性（Pi+・Vv）は見た目に出ているのでスプリットではない。
        // メスの伴性座位はヘミ接合なので、スプリットにならない。以前は parblue を見ず、優性の Pi・V をスプリットに数えていた
        $data = AgapornisLoci::genotypeData()['loci'];
        $splits = [];
        $genotype = $this->convertToGenotypeArrayV7($geno);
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


    /** 見た目を入れる欄の名前（f_・m_・est_・bird_ の後ろ）。羽色の記録（observed）の欄と同じ名前 */
    public const INPUT_LOOK = ['colour' => AgapornisLoci::LOOK_FIELDS[0], 'darkness' => AgapornisLoci::LOOK_FIELDS[1]];
    /** 入力欄の名前: 頭（親の側か、推定の画面の ESTIMATE）と、欄。画面の側の組み立ても、検査がこれと照らす */
    public static function fieldOf(string $prefix, string $field): string { return $prefix . '_' . $field; }
    /** fieldOf の逆: その頭の欄なら、欄の名前。違えば null */
    private static function fieldIn(string $prefix, string $name): ?string { $head = self::fieldOf($prefix, ''); return strpos($name, $head) === 0 ? substr($name, strlen($head)) : null; }
    /** 見た目からの推定の画面の、欄の名前の頭 */
    public const ESTIMATE = 'est';
    /** 配合の画面で、親の羽色が入る欄の名前。どの欄かは、親の入れ方（PARENT_MODES）で決まる */
    public static function lookField(string $side, string $mode): string { return self::fieldOf($side, $mode === self::PARENT_MODES['record'] ? self::PARENT_RECORD['look'] : self::INPUT_LOOK['colour']); }
    /** @return string[] 親の羽色が入る欄の全部 */
    public static function lookFields(): array
    {
        foreach (array_keys(AgapornisLoci::PARENT_SIDES) as $side) foreach (['look', 'record'] as $how) $out[] = self::lookField($side, self::PARENT_MODES[$how]);
        return $out;
    }

    /** 親の入力元: 羽色から・遺伝子型を直接・登録した個体から。知らない入力元は計算しない */
    public const PARENT_MODES = ['look' => 'phenotype', 'typed' => 'genotype', 'record' => 'fromdb'];
    /** 入力元を書く欄の名前（f_・m_ の後ろ） */
    public const PARENT_MODE = 'mode';
    /** 登録から選んだ親の、欄の名前（f_・m_ の後ろ）: 番号・記録の遺伝子型・記録の羽色。画面には PageData::constants で渡す */
    public const PARENT_RECORD = ['id' => 'db_id', 'genotype' => 'db_genotype', 'look' => 'db_baseColor'];
    /** どの登録から選んだ親か（登録のモード）を書く欄の名前。計算には使わず、画面が結果の親を引くときに読む */
    public const PARENT_REGISTER = 'db_mode';
    /** 登録から選んだ父母の、並べ方の組の重み（KinPhases::pair の答え）を書く欄の名前。共通の子や共通の親が居ると、2羽の並べ方は独立でない */
    public const PAIR_PHASE = 'pair_phase';
    /** 親の欄のうち、入力元ごとの中身を書くもの（どれかがあるのに入力元が無ければ、計算しない） */
    private const PARENT_CONTENT = [self::INPUT_LOOK['colour'], self::INPUT_LOOK['darkness'], self::PARENT_RECORD['id'], self::PARENT_RECORD['genotype'], self::PARENT_RECORD['look']];
    /** 親の欄のうち、座位の欄（parentFromRaw が読む鍵）と連鎖の欄のほかに受け付けるもの */
    private const PARENT_FIELDS = [self::PARENT_MODE, ...self::PARENT_CONTENT];

    /** 計算の中だけで使う切り替え（一覧を省かない・羽色の表だけ・その行を1つずつ作る・登録の下書きを付ける・外からの問いである）。外からの問いでは受け取らない（渡されると、メモリが足りなくなるか、注記や登録のボタンが黙って消える） */
    private const INNER_SWITCHES = ['no_filter', 'phenotype_only', 'one_by_one', 'offspring_records', 'outside'];

    /**
     * 画面・URL から届いた入力を calculateOffspring へ渡す形にする。入力元（PARENT_MODE）が届いていなければ、空と明示する（mode_missing のエラーになる）。
     * PHP の中から呼ぶときの「入力元を省けば遺伝子型の直接入力、座位を省けば野生型」という取り決めを、外から届いた入力には使わない
     */
    private static function fromRequest(array $request): array
    {
        return array_diff_key($request, array_flip(self::INNER_SWITCHES)) + array_fill_keys(array_map(fn($side) => self::fieldOf($side, self::PARENT_MODE), array_keys(AgapornisLoci::PARENT_SIDES)), '');
    }

    /** 画面・URL の問いの計算。$inner は、画面の側が要る切り替え（INNER_SWITCHES の名前） */
    public function ofRequest(array $request, string ...$inner): array { return $this->calculateOffspring(array_fill_keys([...$inner, 'outside'], 1) + self::fromRequest($request)); }

    /** その頭（f・m・est）の欄のうち、知らない名前の断り。どの画面の問いも、これで断る */
    public static function strayFields(array $input, string $prefix, array $known): array
    {
        $stray = array_filter(array_map('strval', array_keys($input)), fn($k) => ($field = self::fieldIn($prefix, $k)) !== null && !in_array($field, $known, true));
        return array_map(fn($k) => ['code' => 'unknown_field', 'value' => $k], array_values($stray));
    }

    /** 親の欄（f_… / m_…）に知らない名前があれば $errors に積む。つづりを誤った欄を黙って無視すると、その座位が野生型として計算される */
    private function checkParentFields(array $input, string $side, array &$errors): void
    {
        $known = [...self::PARENT_FIELDS, ...array_keys(AgapornisLoci::LOCI)];
        // ハプロタイプと相の印は、PHP の中（PathFinder）から渡す形。外からの問いでは表のまま届かないので、知らない欄として断る
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) array_push($known, $cfg['phase'], ...(empty($input['outside']) ? [$group, $cfg['flag']] : []));
        foreach (self::strayFields($input, $side, $known) as $error) $errors[] = $error + ['parent' => $side];
        // 読めない相を「相は不明」と読んで、黙って平均しない
        foreach (AgapornisLoci::LINKAGE_GROUPS as $cfg) {
            $told = (string)($input[self::fieldOf($side, $cfg['phase'])] ?? '');
            if (!in_array($told, ['', AgapornisLoci::UNSAID, ...AgapornisLoci::PHASES], true)) $errors[] = ['code' => 'phase_unread', 'parent' => $side, 'value' => $told];
        }
    }

    /** 並べ方の組の重みの欄（PAIR_PHASE）を読む: 組 → [[父の染色体1, 2, 母の染色体1, 2, 重み], ...]。読めなければ、独立とみなさずに断る */
    private function pairPhase(string $written, array &$errors): array
    {
        if ($written === '') return [];
        $read = json_decode($written, true); $good = is_array($read) && $read;
        foreach ($good ? $read : [] as $group => $rows) {
            $loci = AgapornisLoci::LINKAGE_GROUPS[$group]['loci'] ?? null; $good = $good && $loci && !AgapornisLoci::isSexLinkedGroup($group) && is_array($rows) && $rows;
            $hap = fn($h) => is_array($h) && count($h) === count($loci) && !array_filter($loci, fn($l) => !is_string($h[$l] ?? null) || !isset(AgapornisLoci::LOCI[$l]['alleles'][$h[$l]]));
            foreach ($good ? $rows : [] as $r) $good = $good && is_array($r) && array_keys($r) === range(0, 4) && !array_filter(array_slice($r, 0, 4), fn($h) => !$hap($h)) && (is_int($r[4]) || is_float($r[4])) && $r[4] > 0;
        }
        if ($good) return $read;
        $errors[] = ['code' => 'pair_phase_unread', 'value' => $written];
        return [];
    }

    /** 片方の親の誤りを $errors に積む関数 */
    private static function errorTo(array &$errors, string $side): Closure
    {
        return function (string $code, array $extra = []) use (&$errors, $side) { $errors[] = ['code' => $code, 'parent' => $side] + $extra; };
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
        $err = self::errorTo($errors, $side);
        $this->checkParentFields($input, $side, $errors);
        $other = array_filter(self::PARENT_CONTENT, fn($k) => ($input[self::fieldOf($side, $k)] ?? '') !== '');
        $mode = $input[self::fieldOf($side, self::PARENT_MODE)] ?? ($other ? '' : self::PARENT_MODES['typed']);
        if ($mode === '') { $err('mode_missing'); return null; }
        if (!in_array($mode, self::PARENT_MODES, true)) { $err('unknown_mode', ['value' => is_string($mode) ? $mode : json_encode($mode)]); return null; }

        // 1. 入力元ごとに、鍵（接頭辞なし）→ 値 の表にする。羽色が2通りに読めるときは、読み方ごとの表を重みつきで持つ
        $raw = [];
        $alternatives = null;
        if ($mode === self::PARENT_MODES['look']) {
            ['colour' => $colour, 'darkness' => $told] = array_map(fn($field) => (string)($input[self::fieldOf($side, $field)] ?? ''), self::INPUT_LOOK);
            $look = ['baseColor' => $colour, 'darkness' => $told];
            $raw = $this->phenotypeToGenotype($colour, $told, $side, $sex, $errors, $assumptions, $alternatives);
            if ($raw === null) return null;
            foreach (AgapornisLoci::phenotypeConflicts($look) as $c) {
                $notices[] = $c + ['parent' => $side];
            }
        } elseif ($mode === self::PARENT_MODES['record']) {
            $written = (string)($input[self::fieldOf($side, self::PARENT_RECORD['genotype'])] ?? ''); $record = json_decode($written, true);
            if ($written !== '' && !is_array($record)) {   // 途中で切れた URL など: 「書かれていない」と読んで、羽色だけで計算しない
                $err('record_unread');
                return null;
            }
            $alternatives = $this->recordReadings($record ?: [], (string)($input[self::fieldOf($side, self::PARENT_RECORD['look'])] ?? ''), $side, $sex, $errors, $notices, $assumptions);
            if ($alternatives === null) return null;
        } else {
            foreach ($input as $k => $v) {
                if (($field = self::fieldIn($side, (string)$k)) !== null) $raw[$field] = $v;
            }
        }
        $phases = array_map(fn($cfg) => $input[self::fieldOf($side, $cfg['phase'])] ?? null, array_column(AgapornisLoci::LINKAGE_GROUPS, null, 'phase'));
        $parent = $this->parentOf($alternatives ?? [[1.0, $raw]], array_filter($phases, fn($v) => $v !== null), $side, $sex, $errors, $notices, $assumptions);
        return $parent === null ? null : $parent + ($mode === self::PARENT_MODES['look'] ? ['told' => $look] : []);
    }

    /**
     * 個体の記録（遺伝子型と、羽色の名前）の読み方の一覧。「不明」の座位は、羽色どおりに埋める。
     * $reading は、記録を読むだけのとき（readRecord）
     * @return array|null [[重み, 表], ...]
     */
    private function recordReadings(array $record, string $look, string $side, string $sex, array &$errors, array &$notices, array &$assumptions, bool $reading = false): ?array
    {
        $alternatives = null;
        if ($record) {
            // 正本に無い欄（座位名の書き誤りなど）を黙って捨てると、その座位を野生型として計算してしまう
            if ($strange = array_diff(array_map('strval', array_keys($record)), self::recordFields())) {
                foreach ($strange as $k) $errors[] = ['code' => 'unknown_field', 'parent' => $side, 'value' => $k];
                return null;
            }
            if (self::recordClashes(['sex' => $sex, 'genotype' => $record, 'observed' => ['baseColor' => $look]])) $notices[] = ['code' => 'clashing', 'parent' => $side];
            $unknown = self::unknownLoci($record);
            return $unknown ? $this->fillUnknownFromColour($record, $unknown, $look, $side, $sex, $errors, $assumptions, $reading) : [[1.0, $record]];
        }
        if ($look === '') { self::errorTo($errors, $side)('record_missing'); return null; }
        $raw = $this->phenotypeToGenotype($look, '', $side, $sex, $errors, $assumptions, $alternatives);
        return $raw === null ? null : $alternatives ?? [[1.0, $raw]];
    }

    /** 読み方の一覧から、計算に使う親（resolveParent の答え）を組み立てる。$phases は、記録の外で選んだ相（欄 → 値） */
    private function parentOf(array $alternatives, array $phases, string $side, string $sex, array &$errors, array &$notices, array &$assumptions): ?array
    {
        if (count($alternatives) === 1) return $this->parentFromRaw($alternatives[0][1], $phases, $side, $sex, $errors, $notices, $assumptions);
        // 読み方ごとに親を組み立てる。前提（相が不明など）は、読み方ごとに出たものを重ねずに合わせる
        $out = null; $all = [];
        foreach ($alternatives as [$w, $r]) {
            $e = []; $n = []; $asm = [];
            $p = $this->parentFromRaw($r, $phases, $side, $sex, $e, $n, $asm);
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
    private function parentFromRaw(array $raw, array $phases, string $side, string $sex, array &$errors, array &$notices, array &$assumptions): ?array
    {
        $data = AgapornisLoci::genotypeData();
        $err = self::errorTo($errors, $side);
        foreach ($phases as $k => $value) $raw[$k] ??= $value;

        // 2. 座位ごとに値を取り出して検証する（読み方は typedLocus）。文字列でない値（配列・数値など）は、書いたのに無効な値としてエラー
        $genotypes = [];
        $given = [];   // 記録に値が書いてあった座位（連鎖する組のハプロタイプとの照合に使う）
        foreach (array_keys(AgapornisLoci::LOCI) as $locus) {
            $value = self::writtenValue($raw, $locus); $info = is_string($value) ? $data['loci'][$locus]['genotypes'][$value] ?? null : null;
            $genotypes[$locus] = $canonical = self::typedLocus($raw, $locus, $sex);
            if ($canonical === null) {
                unset($genotypes[$locus]);
                $err($value === null ? 'genotype_missing' : ($info === null ? 'invalid_genotype' : ($sex === 'male' ? 'male_hemizygous' : 'female_heterozygous')), ['locus' => $locus, 'value' => is_string($value) ? $value : json_encode($value)]);
                continue;
            }
            if ($value === null) continue;
            if ($canonical !== $info['canonical']) $notices[] = ['code' => 'female_notation', 'parent' => $side, 'locus' => $locus, 'value' => $value, 'to' => $canonical];
            $given[$locus] = true;
        }

        // 3. 連鎖する組: 記録のハプロタイプがあればそれを使い、無ければ座位ごとの遺伝子型から相の並べ方を作る
        $out = ['loci' => []];
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) {
            $loci = $cfg['loci'];
            [$f1, $f2] = AgapornisLoci::LINKAGE_GROUPS[$group]['fields'];
            $hemi = AgapornisLoci::isSexLinkedGroup($group) && $sex === 'female';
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
                    $v1 = $bad ? null : self::alleleOn($store[$f1], $l, $al);
                    $v2 = $hemi || $bad ? null : self::alleleOn($store[$f2], $l, $al);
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
                if ($bad) { $err('invalid_haplotype', ['group' => $group, 'loci' => AgapornisLoci::LINKAGE_GROUPS[$group]['loci']]); continue; }
                $pairs = array_map(fn($l) => $hemi ? [$h1[$l]] : [$h1[$l], $h2[$l]], $loci);
                $phaseKnown = self::phaseKnown($raw, $group);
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
                $phase = strtolower((string)($raw[AgapornisLoci::LINKAGE_GROUPS[$group]['phase']] ?? ''));
                $byLocus = array_combine($loci, $pairs); $hetLoci = self::hetLoci($byLocus); $simple = self::cisTransFits($byLocus);
                $pick = null;
                if ($simple && in_array($phase, AgapornisLoci::PHASES, true)) {
                    foreach ($arrangements as $a) {
                        // cis: 2つの変異アレルが同じ染色体に乗っている並べ方
                        $onFirst = count(array_filter($hetLoci, fn($l) => $a[0][$l] !== AgapornisLoci::wildAllele($l)));
                        if (($onFirst !== 1) === ($phase === AgapornisLoci::PHASES[0])) $pick = $a;
                    }
                }
                // 選んだ相で並べ方が決まらない組: 黙って平均せず、使っていないことを知らせる
                if ($pick === null && in_array($phase, AgapornisLoci::PHASES, true)) $notices[] = ['code' => 'phase_not_used', 'parent' => $side, 'group' => $group, 'loci' => $hetLoci, 'value' => $phase];
                $weights = self::recordedPhaseWeights($raw[AgapornisLoci::RECORD_PHASE_WEIGHTS][$group] ?? null, $arrangements);
                if ($pick !== null) {
                    $options = [[$pick[0], $pick[1], 1.0]];
                } elseif ($weights !== null && (count($left = array_filter($weights)) === 1 || count(array_unique($left)) > 1)) {
                    // 記録にある、親・子の記録から推定した並べ方の確率で平均する
                    $options = array_map(fn($a, $w) => [$a[0], $a[1], $w], $arrangements, $weights);
                    $assumptions[] = ['code' => 'phase_estimated', 'parent' => $side, 'group' => $group, 'loci' => $hetLoci,
                        'arrangements' => count($arrangements), 'value' => self::displayPercent(100 * max($weights), count(array_filter($weights)) > 1)];
                } else {
                    // 残った並べ方がどれも同じ確率なら、記録は相を言っていない（書いていない・羽色から足した座位の向きだけが分からない）
                    $left = $weights === null ? $arrangements : array_intersect_key($arrangements, array_filter($weights));
                    $options = array_map(fn($a) => [$a[0], $a[1], 1.0 / count($left)], array_values($left));
                    $assumptions[] = ['code' => 'phase_unknown', 'parent' => $side, 'group' => $group,
                        'loci' => $hetLoci, 'arrangements' => count($left)];
                }
            }
            $out[$group] = $options;
        }
        $out['loci'] = $genotypes;
        return $out;
    }

    /**
     * 記録で「不明」の座位に、記録の羽色が示す遺伝子型（隠れたスプリットなし）を入れる。交配計算は遺伝子型を1つに決めて計算するため。
     * 連鎖する組のハプロタイプがあれば、その座位のアレルも同じ値にする（羽色の遺伝子型がヘテロなら、どちらの染色体に乗るかは決まらないので、
     * 組の他の座位とその相は残したまま、2通りの向きを半分ずつの重みにする: placeHetInStore）。
     * 羽色が2通りに読めるとき（ダーク1因子のグリーンとバイオレット1因子のグリーン）は、記録で分かっている座位と合う読み方だけを残す。
     * 2通りとも残れば、読み方ごとの表を founderShare の比の重みで返し、前提 dark_or_violet を載せる。
     * 結果の「前提」に、どの座位をそう扱ったかを載せる。羽色が無い・未知ならエラー（null）。
     * @return array|null [[重み, 表], ...]
     */
    private function fillUnknownFromColour(array $raw, array $unknown, string $look, string $side, string $sex, array &$errors, array &$assumptions, bool $reading): ?array
    {
        $data = AgapornisLoci::genotypeData();
        $colourAssumptions = [];
        $readings = null;
        // 羽色が空でも、「不明」の座位は見た目に出ていないと確かめた個体（confirmedUnseen。羽色の一覧に無い組み合わせ）は、野生型で埋める。
        // 記録を読むだけのとき（$reading。readRecord）は、羽色の無い記録でも断らずに仮の野生型を入れる: どの座位が分からないかは、読んだ答えの known・can が言う
        $told = array_diff(array_combine($all = array_keys(AgapornisLoci::LOCI), $all), $unknown);
        $shown = AgapornisLoci::overlay($sex, array_map(fn($l) => self::recordLocusGenotype($raw, $l, $sex), $told));
        $unlisted = $look === '' && ($reading || self::confirmedUnseen($raw));
        if ($unlisted) $readings = [[1.0, $colour = $shown]];
        else $colour = $this->phenotypeToGenotype($look, '', $side, $sex, $errors, $colourAssumptions, $readings);
        if ($colour === null) return null;
        // 記録で分かっている座位と食い違う読み方を除く（どれも合わなければ色名どおりの読み方で埋める）
        $differ = array_keys(array_filter($colour, fn($v, $l) => count(array_unique(array_map(fn($x) => $x[1][$l], $readings))) > 1, ARRAY_FILTER_USE_BOTH));
        $kept = array_values(array_filter($readings, function ($reading) use ($raw, $unknown, $data, $differ) {
            foreach (array_diff($differ, $unknown) as $locus) {
                $v = $reading[1][$locus];
                $recorded = self::recordLocusGenotype($raw, $locus);
                if ($recorded !== null && $recorded !== AgapornisLoci::canonicalGenotype($locus, $v)) return false;
            }
            return true;
        }));
        if (!$kept) $kept = [$readings[0]];
        $out = [];
        foreach ($kept as [$w, $reading]) {
            $r = $raw;
            foreach ($unknown as $locus) {
                $r[$locus] = $reading[$locus];
                $group = AgapornisLoci::groupOf($locus);
                if ($group === $locus || !isset($r[$group]) || !is_array($r[$group])) continue;
                [$f1, $f2] = AgapornisLoci::LINKAGE_GROUPS[$group]['fields'];
                $al = $data['loci'][$locus]['genotypes'][$reading[$locus]]['alleles'];
                if (count($al) === 2 && $al[0] !== $al[1]) { $r = $this->placeHetInStore($r, $group, $locus, $al); continue; }
                $r = $this->collapsePhaseWeights($r, $group, $locus, $al[0]);
                if (isset($r[$group][$f1]) && is_array($r[$group][$f1])) $r[$group][$f1][$locus] = $al[0];
                if (isset($r[$group][$f2]) && is_array($r[$group][$f2])) $r[$group][$f2][$locus] = $al[0];
            }
            $out[] = [$w / array_sum(array_column($kept, 0)), $r];
        }
        foreach ($colourAssumptions as $a) {
            // 羽色から読んだ前提は、かかわる座位のどれかが不明なら、登録の個体にも当てはまる（符号を名指しすると、足した前提が黙って消える）。2通りの読み方の前提は、2通りとも残ったときだけ
            $l = array_values(array_intersect($a['loci'] ?? [], $unknown));
            if ($l && count($out) >= ($a['readings'] ?? 1)) $assumptions[] = ['loci' => $l] + $a;
        }
        $assumptions[] = ['code' => $unlisted ? 'record_unseen_loci' : 'record_unknown_loci', 'parent' => $side, 'loci' => $unknown, 'assumed' => $unknown];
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
        if (!($pair = $this->storedPair($r, $group, $locus))) return $r;
        [$h1, $h2, $old] = $pair;
        $cfg = AgapornisLoci::LINKAGE_GROUPS[$group];
        if (self::phaseKnown($r, $group)) {
            $oldOptions = [[$h1, $h2, 1.0]];
        } else {
            $w = $this->recordedPhaseWeights($r[AgapornisLoci::RECORD_PHASE_WEIGHTS][$group] ?? null, $old);
            $oldOptions = array_map(fn($a, $i) => [$a[0], $a[1], $w ? $w[$i] : 1.0 / count($old)], $old, array_keys($old));
        }
        $options = [];
        foreach ($oldOptions as [$a, $b, $w]) foreach ([$al, array_reverse($al)] as $way) $options[] = [[$locus => $way[0]] + $a, [$locus => $way[1]] + $b, $w / 2];
        $h1[$locus] = $al[0]; $h2[$locus] = $al[1];
        $r[$group] = array_combine($cfg['fields'], [$h1, $h2]);
        $r[$cfg['flag']] = false;
        if (!is_array($r[AgapornisLoci::RECORD_PHASE_WEIGHTS] ?? null)) $r[AgapornisLoci::RECORD_PHASE_WEIGHTS] = [];
        $r[AgapornisLoci::RECORD_PHASE_WEIGHTS][$group] = $this->phaseRows($group, $h1, $h2, $options);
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
        if (!($pair = $this->storedPair($r, $group))) return $r;
        [$h1, $h2, $old] = $pair;
        $w = $this->recordedPhaseWeights($r[AgapornisLoci::RECORD_PHASE_WEIGHTS][$group] ?? null, $old);
        if ($w === null) return $r;
        $both = [$locus => $allele];
        $r[AgapornisLoci::RECORD_PHASE_WEIGHTS][$group] = $this->phaseRows($group, $both + $h1, $both + $h2, array_map(fn($a, $p) => [$both + $a[0], $both + $a[1], $p], $old, $w));
        return $r;
    }

    /** 染色体1本に書かれた、座位のアレル。書かれていなければ、座位ごとの遺伝子型（$alleles）がホモ（メスの Z は1つ）のときだけ、そのアレル。決まらなければ null */
    private static function alleleOn(array $strand, string $locus, ?array $alleles)
    {
        return $strand[$locus] ?? ($alleles !== null && count(array_unique($alleles)) === 1 ? $alleles[0] : null);
    }

    /**
     * 記録 $r に書かれた、連鎖する組の2本の染色体と、その並べ方の一覧。
     * 形が壊れているか、組の座位（$placing はこれから置く座位なので除く）のアレルが両方の染色体で決まらなければ null
     */
    private function storedPair(array $r, string $group, string $placing = ''): ?array
    {
        $store = $r[$group] ?? null;
        $loci = AgapornisLoci::LINKAGE_GROUPS[$group]['loci'];
        $pair = array_map(fn($f) => is_array($store) && is_array($store[$f] ?? null) ? $store[$f] : [], AgapornisLoci::LINKAGE_GROUPS[$group]['fields']);
        foreach ($loci as $l) {
            if ($l === $placing) continue;
            $told = !self::isUnknown($r, $l) && is_string($r[$l] ?? null) ? AgapornisLoci::genotypeData()['loci'][$l]['genotypes'][$r[$l]]['alleles'] ?? null : null;
            foreach ([0, 1] as $i) if (($pair[$i][$l] = self::alleleOn($pair[$i], $l, $told)) === null) return null;
        }
        [$h1, $h2] = array_map(fn($h) => array_combine($loci, array_map(fn($l) => (string)($h[$l] ?? ''), $loci)), $pair);
        return [$h1, $h2, $this->arrangementsOf($loci, $h1, $h2)];
    }

    /** 2本の染色体に書かれたアレルの、並べ方の一覧（phaseArrangements） */
    private function arrangementsOf(array $loci, array $h1, array $h2): array
    {
        return self::phaseArrangements($loci, array_map(fn($l) => [$h1[$l], $h2[$l]], $loci));
    }

    /** 重みつきの並べ方 $options（[染色体1, 染色体2, 重み]）を同じ並べ方ごとに足して、記録に書く相の確率の行にする */
    private function phaseRows(string $group, array $h1, array $h2, array $options): array
    {
        $byKey = [];
        foreach ($options as [$a, $b, $w]) $byKey[$k = self::arrangementKey($a, $b)] = ($byKey[$k] ?? 0) + $w;
        return array_map(fn($a) => [$a[0], $a[1], $byKey[self::arrangementKey($a[0], $a[1])] ?? 0.0], $this->arrangementsOf(AgapornisLoci::LINKAGE_GROUPS[$group]['loci'], $h1, $h2));
    }

    /** 記録に、その座位の値が何か書かれているか（ハプロタイプか欄）。無効な値も「書かれている」 */
    private static function recordHasLocus(array $raw, string $locus): bool
    {
        if (self::writtenValue($raw, $locus) !== null) return true;
        foreach (AgapornisLoci::LINKAGE_GROUPS as $g => $cfg) {
            if (!in_array($locus, $cfg['loci'], true) || !is_array($raw[$g] ?? null)) continue;
            foreach (AgapornisLoci::LINKAGE_GROUPS[$g]['fields'] as $f) if (is_array($raw[$g][$f] ?? null) && self::writtenValue($raw[$g][$f], $locus) !== null) return true;
        }
        return false;
    }

    /**
     * 記録の遺伝子型が分からない座位。「この記録で、どの座位が分からないか」「この値を確かと読んでよいか」は、すべてここに聞く。
     *   ・「不明」の一覧の座位と、値がどこにも書かれていない座位
     *   ・「不明」の一覧の無い記録（手で書いたファイル）では、野生型と書いた座位も: 確かめた値か、書いた人が埋めただけかが分からない
     * 一覧が有るか無いかは、ここの外では聞かない（画面ごとに場合分けしていたあいだは、同じ記録が「確か」とも「不明」とも読まれた）
     * @return string[]
     */
    public static function unknownLoci(array $genotype): array
    {
        return array_values(array_filter(array_keys(AgapornisLoci::LOCI), fn($l) => self::isUnknown($genotype, $l)));
    }

    /** その1座位が分からないか（unknownLoci の規則。1座位だけ知りたいときは、こちらに聞く） */
    public static function isUnknown(array $genotype, string $l): bool
    {
        $list = self::saidUnknown($genotype);
        if (in_array($l, $list ?? [], true) || !self::recordHasLocus($genotype, $l)) return true;
        return $list === null && ($value = self::recordLocusGenotype($genotype, $l)) !== null && AgapornisLoci::isWild($l, $value);
    }

    /** 「不明」の一覧を記録に書く、ただ1つの口（座位の順にそろえる）。「不明」の座位は値を持たない（値があって一覧にも有る、という2通りの言い方を作らない）。
     * ハプロタイプは組の全部の座位を書く形なので、その中の「不明」の座位は、いつも野生型と書いておく（値ではなく、空けてある印。読む側は一覧を先に見る） */
    public static function listUnknown(array $genotype, array $loci): array
    {
        $genotype = array_diff_key($genotype, array_flip($loci));
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) {
            if (!is_array($genotype[$group] ?? null)) continue;
            foreach (array_intersect($cfg['loci'], $loci) as $l) foreach ($cfg['fields'] as $f) {
                $wild = AgapornisLoci::wildAllele($l);
                if ( ($genotype[$group][$f][$l] ?? $wild) === $wild) continue;
                $genotype[$group][$f][$l] = $wild;
                $genotype = self::dropWeights($genotype, $group);   // 前の値での確率
            }
        }
        $genotype[AgapornisLoci::RECORD_UNKNOWN_LOCI] = array_values(array_intersect(array_keys(AgapornisLoci::LOCI), $loci));
        return $genotype;
    }

    /** 「不明」の座位がどれも見た目に出ていないと、利用者が確かめた記録か。1つでも確かめていない座位があれば（あとから「不明」に直した・読めなかった）、見た目は何も言わない */
    public static function confirmedUnseen(array $genotype): bool
    {
        $told = $genotype[AgapornisLoci::RECORD_UNSEEN_LOCI] ?? null;
        return is_array($told) && $told && !array_diff(self::unknownLoci($genotype), array_filter($told, 'is_string'));
    }

    /** この記録は、羽色か、確かめた遺伝子型を言っているか。空の表・全部の座位が「不明」の表は、何も言っていない */
    public static function says(array $genotype, string $colour): bool
    {
        return $colour !== '' || self::recordedLoci($genotype, '') !== [];
    }

    /** 記録に書いてある「不明」の一覧（無ければ null）。分からない座位は unknownLoci に聞く。使うのは、記録の読み方を決めるこのクラスと、ファイルの記録の形を確かめる BirdRecord::dropShapeless だけ */
    public static function saidUnknown(array $genotype): ?array
    {
        return is_array($list = $genotype[AgapornisLoci::RECORD_UNKNOWN_LOCI] ?? null) ? $list : null;
    }

    /** 記録の、確かめた値 [座位 => 遺伝子型] */
    public static function recordedLoci(array $genotype, string $sex): array
    {
        $out = [];
        foreach (array_keys(AgapornisLoci::LOCI) as $l) if (!in_array($l, $unknown ??= self::unknownLoci($genotype), true) && ($v = self::recordLocusGenotype($genotype, $l, $sex)) !== null) $out[$l] = $v;
        return $out;
    }

    /** 記録の遺伝子型を、どちらの性別のものとして読むか: ありうる性別の、先の1つ。どちらでも成り立たない記録（取り込みと登録は断る）は、書いてある座位を変えずに読めるオスとして読む */
    public static function sexToRead(array $genotype, $sex): string
    {
        return self::sexesToRead($genotype, is_string($sex) ? $sex : '')[0];
    }

    /** 記録の遺伝子型を読むときの性別の全部（血統書は、そのどれでも同じ行だけを言う）。どちらでも成り立たない記録では、両方 */
    public static function sexesToRead(array $genotype, string $sex): array { return self::sexesOfRecord($genotype, $sex) ?: AgapornisLoci::SEXES; }

    /** 個体の番号を文字列にそろえる。空・文字でも数でもない値は null。番号の読みは、どのクラスもこれ */
    public static function birdId($value): ?string
    {
        return (is_string($value) || is_int($value)) && (string)$value !== '' ? (string)$value : null;
    }

    /** 記録の個体でありうる性別（AgapornisLoci::sexesOf） */
    public static function sexesOfRecord(array $genotype, string $sex): array
    {
        // 「不明」の一覧の座位の値は仮に入れたものなので、数えない。一覧の無い記録の野生型は、確かめた値でなくても、Z が何本かは書いてある（+W）
        $values = [];
        foreach (array_diff(AgapornisLoci::sexLinkedLoci(), array_filter(self::saidUnknown($genotype) ?? [], 'is_string')) as $l) $values[$l] = self::recordLocusGenotype($genotype, $l);
        return AgapornisLoci::sexesOf($sex, $values);
    }

    /** 組の相の記録（ハプロタイプ・相の印・並べ方の確率）を外す。座位の欄には触らない */
    public static function dropPhase(array $genotype, string $group): array
    {
        unset($genotype[$group], $genotype[AgapornisLoci::LINKAGE_GROUPS[$group]['flag']]);
        return self::dropWeights($genotype, $group);
    }

    /** 組の並べ方の割合を外す。ほかの組の割合が無ければ、空の欄も残さない */
    private static function dropWeights(array $genotype, string $group): array
    {
        $rest = is_array($w = $genotype[AgapornisLoci::RECORD_PHASE_WEIGHTS] ?? null) ? array_diff_key($w, [$group => 1]) : [];
        return $rest ? [AgapornisLoci::RECORD_PHASE_WEIGHTS => $rest] + $genotype : array_diff_key($genotype, [AgapornisLoci::RECORD_PHASE_WEIGHTS => 1]);
    }

    /** 記録の遺伝子型の表にありうる欄の名前: 座位の欄、連鎖する組、相の印、相の確率、「不明」の一覧 @return string[] */
    public static function recordFields(): array
    {
        return array_merge([AgapornisLoci::RECORD_UNKNOWN_LOCI, AgapornisLoci::RECORD_UNSEEN_LOCI, AgapornisLoci::RECORD_PHASE_WEIGHTS], array_keys(AgapornisLoci::LINKAGE_GROUPS), array_column(AgapornisLoci::LINKAGE_GROUPS, 'flag'),
            array_keys(AgapornisLoci::LOCI));
    }

    /** 同じ1羽の2つの記録を、1つに合わせる: 先の記録で分からない座位は、あとの記録の値で補う。確かめた相は、どちらに書いてあっても採る（両方にあれば、先の記録）。羽色は、先に書いてあるほう */
    public static function mergeRecords(array $a, array $b): array
    {
        $genotype = is_array($a['genotype'] ?? null) ? $a['genotype'] : []; $other = is_array($b['genotype'] ?? null) ? $b['genotype'] : []; $sex = (string)($a['sex'] ?? '');
        $gain = array_diff(self::unknownLoci($genotype), self::unknownLoci($other));
        foreach ($gain as $l) if (($v = self::recordLocusGenotype($other, $l, $sex)) !== null) $genotype = self::withLocus($genotype, $l, $v, $sex);
        // 確かめた相も、片方にだけ書いてあれば採る（組の座位の値が、どれも同じとき）。以前は先の記録に値があるだけで、後の記録の相を捨てていて、相の推定が記録の順で逆を向いた
        $both = [self::unknownLoci($genotype), self::unknownLoci($other)];
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) {
            if (!empty($genotype[$cfg['flag']]) || empty($other[$cfg['flag']]) || !is_array($other[$group] ?? null)) continue;
            if (array_filter($cfg['loci'], fn($l) => in_array($l, $both[0], true) !== in_array($l, $both[1], true) || self::recordLocusGenotype($genotype, $l, $sex) !== self::recordLocusGenotype($other, $l, $sex))) continue;
            $genotype = array_intersect_key($other, array_flip([$group, $cfg['flag'], ...$cfg['loci']])) + array_diff_key($genotype, array_flip($cfg['loci']));
        }
        // 見た目の記録は、羽色か「見た目に出ていないと確かめた座位」（lookOf）。先の記録に見た目が無いときだけ、後の記録のものを両方とも採る
        // （以前は羽色だけを採り、確かめた座位を捨てていて、記録の順で相の推定が 50% と 33% に割れた）
        $look = fn(array $r): array => is_array($r['observed'] ?? null) ? $r['observed'] : [];
        if (AgapornisLoci::isLook(self::lookOf($genotype, $look($a)))) return ['genotype' => $genotype, 'observed' => $look($a)];
        return ['genotype' => array_intersect_key($other, [AgapornisLoci::RECORD_UNSEEN_LOCI => 1]) + $genotype, 'observed' => $look($b)];
    }

    /** 座位の欄に書かれた値（表記は直さない。無効な値もそのまま返す）。書かれていないか空なら null */
    public static function writtenValue(array $raw, string $locus)
    {
        $value = $raw[$locus] ?? null;
        return $value === '' ? null : $value;
    }

    /** 直接入力の座位の値を、計算が読む形で（その性別の正規の表記）。書いていない座位は野生型。その性別にありえない・無効な値は null。計算・見出し・入力の欄のどれもこれを使う */
    public static function typedLocus(array $raw, string $locus, string $sex): ?string
    {
        if (($raw[$locus] ?? null) === '') return null;   // 欄はあるが、選んでいない: 分からないものを、野生型と読まない
        $value = self::writtenValue($raw, $locus);
        return $value === null ? AgapornisLoci::wildGenotype($locus, $sex) : (is_string($value) ? AgapornisLoci::ofSex($locus, $value, $sex) : null);
    }

    /**
     * 記録（個体の genotype の表）に書かれた、その座位の遺伝子型（正規の表記）。記録の読み方はここ1か所:
     * 交配計算・家族推定・矛盾の検査・健康評価・登録画面の表示・血統書が同じ読み方をする。
     * 連鎖する組のハプロタイプ（Z_linked / autosomal_1）を先に読み、無ければ欄（writtenValue）を読む。
     * メスの Z は1本目だけをヘミ接合として読む（性別を渡さなければ、2本目が無いことで見分ける）。
     * ハプロタイプに片方のアレルしか無い座位は、野生型で埋めずに、欄を読む。無ければ・読めなければ・その性別にありえなければ null
     */
    public static function recordLocusGenotype(array $raw, string $locus, string $sex = ''): ?string
    {
        $data = AgapornisLoci::genotypeData()['loci'][$locus];
        foreach (AgapornisLoci::LINKAGE_GROUPS as $g => $cfg) {
            if (!in_array($locus, $cfg['loci'], true) || !is_array($raw[$g] ?? null)) continue;
            [$h1, $h2] = array_map(fn($f) => is_array($raw[$g][$f] ?? null) ? $raw[$g][$f] : [], AgapornisLoci::LINKAGE_GROUPS[$g]['fields']);
            $hemizygous = !empty($data['sexLinked']) && AgapornisLoci::hasOneZ($sex, (bool)$h2);
            $a = array_values(array_filter([$h1[$locus] ?? null, $hemizygous ? 'W' : ($h2[$locus] ?? null)], 'is_string'));
            if (count($a) !== 2) continue;
            $found = AgapornisLoci::genotypeFrom($locus, $a);
            if ($found !== null) return $found;
        }
        $value = self::writtenValue($raw, $locus);
        return is_string($value) ? AgapornisLoci::ofSex($locus, $value, $sex) : null;
    }

    /**
     * 記録の見た目。ダーク因子の持ち主は、記録のダークの遺伝子型。その値が分からないとき（「不明」と書いてあるときも）だけ、
     * 一緒に渡された濃さ（外から届いた観察の sf / df）を見た目として使う。
     * 羽色が空の記録は、何も見ていない個体。ただし「不明」の座位は見た目に出ていないと確かめた個体（confirmedUnseen）は、「不明」の座位を野生型とした遺伝子型の見た目（loci）を返す。
     * 記録から見た目を読む所は、すべてここに聞く
     */
    public static function lookOf(array $genotype, array $observed): array
    {
        $locus = AgapornisLoci::DARKNESS_LOCUS;
        $silent = self::isUnknown($genotype, $locus);
        $look = array_diff_key(array_filter($observed, 'is_string'), $silent ? [] : ['darkness' => 1]);
        if (($look['baseColor'] ?? '') !== '' || !self::confirmedUnseen($genotype)) return $look;
        $shown = AgapornisLoci::overlay('', self::recordedLoci($genotype, ''));
        return AgapornisLoci::lookOfGenotype($shown) + $look;
    }

    /**
     * 記録の1座位を書き換える（'' は「不明」）。座位の値を記録に書き込む口は、ここだけ。連鎖する座位なら、組のハプロタイプと相の記録は新しい値と食い違うので外し、
     * ハプロタイプにだけ書かれていた、ほかの座位の値は、座位の欄へ写す。「不明」の一覧も、いつも一緒に書く
     */
    public static function withLocus(array $genotype, string $locus, string $value, string $sex): array
    {
        $unknown = array_diff(self::unknownLoci($genotype), [$locus]);
        if (isset(AgapornisLoci::LINKAGE_GROUPS[$group = AgapornisLoci::groupOf($locus)])) {
            foreach (array_diff(AgapornisLoci::LINKAGE_GROUPS[$group]['loci'], [$locus]) as $l) if (($v = self::recordLocusGenotype($genotype, $l, $sex)) !== null) $genotype[$l] = $v;
            $genotype = self::dropPhase($genotype, $group);
        }
        unset($genotype[$locus]);
        if (is_array($told = $genotype[AgapornisLoci::RECORD_UNSEEN_LOCI] ?? null)) $genotype[AgapornisLoci::RECORD_UNSEEN_LOCI] = array_values(array_diff(array_filter($told, 'is_string'), [$locus]));   // 書き換えた座位は、見た目に出ていないと確かめ直していない
        if ($value !== '') $genotype[$locus] = $value; else $unknown[] = $locus;
        return self::listUnknown($genotype, $unknown);
    }

    /** 子全体のうちの割合を、同じ性別の子のうちの割合にする（画面・CSV・育成経路） */
    public static function withinSex(float $share): float { return $share / AgapornisLoci::SEX_SHARE; }

    /** 組換え率・上限の割合（0〜1）の書き方。画面のどこに出しても、同じ桁になる */
    private static function ratePercent(float $p): string
    {
        return self::trimmed(100 * $p);
    }
    private static function trimmed(float $v): string
    {
        return rtrim(rtrim(number_format($v, 6, '.', ''), '0'), '.');
    }

    /**
     * 辞書の文に、正本の事実を差し込む: 数字と因子の名前（{LOCI}・{RATES}・{SF} など。textFacts）と、座位・羽色の名前（{locus:座位}・{colour:羽色のキー}・{lineage:系統}・{shown:羽色のキー}（ALBS の名前を添えた英語名）・{albs:}・{world:}・{symbol:}（変異の ALBS の名前・国際名・国際の記号）。その言語の画面に出る名前）。
     * 文の中の事実は、どの辞書でもここだけを通る
     */
    public static function fillText(string $text, string $lang, string $thousands, array $screen = []): string
    {
        static $facts = [];
        if (strpos($text, '{') === false) return $text;
        $facts[$lang] ??= self::textFacts($lang, $thousands);
        return preg_replace_callback('/\{(locus|colour|lineage|shown|albs|world|symbol|ui):(\w+)\}/', function ($m) use ($lang, $screen) {
            if ($m[1] === 'ui') return $screen[$m[2]] ?? $m[0];   // 画面の名前（タブ・ボタン・欄）。渡された辞書から
            if ($m[1] === 'albs') return AgapornisLoci::albsWord($m[2]) ?? $m[0];
            if ($m[1] === 'world' || $m[1] === 'symbol') return AgapornisLoci::worldWord($m[2], $m[1] === 'world' ? 0 : 1) ?? $m[0];
            if ($m[1] === 'shown') return AgapornisLoci::displayName(AgapornisLoci::colours()[$m[2]] ?? ['en' => $m[0]], $lang === 'ja' ? 'en' : $lang);
            if ($m[1] === 'lineage') return AgapornisLoci::nameIn(AgapornisLoci::lineageNames()[$m[2]] ?? ['en' => $m[0]], $lang);
            if ($m[1] === 'locus') return isset(AgapornisLoci::LOCI[$m[2]]) ? AgapornisLoci::nameIn(AgapornisLoci::LOCI[$m[2]]['name'], $lang) : $m[0];
            return isset(AgapornisLoci::colours()[$m[2]]) ? AgapornisLoci::nameIn(AgapornisLoci::colours()[$m[2]], $lang) : $m[0];
        }, strtr($text, $facts[$lang]));
    }

    /**
     * 説明文（辞書）の数字。文には {LOCI} や {RATES} のような印を書き、数字はここから差し込む（文に書き写した数字は、正本を直しても変わらない）。
     * 小数点は、どの言語でも「.」にする（計算した値も「.」で出る。混ざると「0.01」と「90.000」の「.」が別の意味になる）。桁の区切りは、辞書の thousands
     */
    public static function textFacts(string $lang, string $thousands): array
    {
        $n = fn(float $v, int $places): string => number_format($v, $places, '.', $thousands);
        $percent = fn(float $p): string => self::ratePercent($p);
        $double = AgapornisLoci::doubleCrossover(AgapornisLoci::lociOfGroup((string)current(array_filter(array_keys(AgapornisLoci::LINKAGE_GROUPS), [AgapornisLoci::class, 'hasDoubleCrossover']))));
        $health = AgapornisLoci::HEALTH_RULES;
        $facts = [
            'LOCI' => (string)count(AgapornisLoci::LOCI), 'COLOURS' => (string)count(AgapornisLoci::colours()),
            'RF_DOUBLE' => self::trimmed($double),
            'SF' => AgapornisLoci::FACTOR_NAMES[1], 'DF' => AgapornisLoci::FACTOR_NAMES[2],
            'F_LIMIT' => AgapornisLoci::percentF($health['inbreeding'][$health['planLimit']]),
            'GEN_GENERAL' => (string)$health['general']['limit'], 'LINEAGES' => implode(AgapornisLoci::JOINS['list'], array_map(fn($n) => AgapornisLoci::nameIn($n, $lang), AgapornisLoci::lineageNames())),
            'SHOWN_MIN' => $percent(self::LIST_THRESHOLD), 'PERCENT_MIN' => (string)AgapornisLoci::SMALLEST_PERCENT, 'PERCENT_MAX' => (string)(100 - AgapornisLoci::SMALLEST_PERCENT),
            'PERCENT_ZERO' => $n(0, AgapornisLoci::PERCENT_DIGITS), 'PERCENT_ALL' => $n(100, AgapornisLoci::PERCENT_DIGITS), 'ROWS_MAX' => $n(self::COLOUR_LIMIT_ALL, 0),
        ];
        // 組換え率の一覧（座位の名前と %）: {RATES} は全部、{RATES_Z} は伴性の組、{RATES_AUTO} は常染色体の組
        $rates = fn(array $rows): string => implode(AgapornisLoci::JOINS['list'], array_map(fn($r) => AgapornisLoci::lociText([$r[0], $r[1]], $lang, 'linked') . ' ' . AgapornisLoci::withSign($percent($r[2])), $rows));
        $facts += ['RATES' => $rates(AgapornisLoci::ratePairs()), 'RATES_Z' => $rates(array_filter(AgapornisLoci::ratePairs(), fn($r) => AgapornisLoci::isSexLinked($r[0]))),
            'RATES_AUTO' => $rates(array_filter(AgapornisLoci::ratePairs(), fn($r) => !AgapornisLoci::isSexLinked($r[0])))];
        $facts['LINKED'] = implode(AgapornisLoci::JOINS['list'], array_map(fn($g) => AgapornisLoci::lociText($g['loci'], $lang, 'linked'), AgapornisLoci::LINKAGE_GROUPS));   // 連鎖する座位の組の全部
        // 1組の組換え率（0〜1）: {share:座位-座位}
        foreach (AgapornisLoci::ratePairs() as [$a, $b, $rate]) $facts += array_fill_keys(["share:$a-$b", "share:$b-$a"], self::trimmed($rate));   // どちらを先に書いても同じ値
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

    /** 記録に書かれたハプロタイプの並べ方が、確かか。「未確定」の印（flag が false）が無ければ、確か（この約束はここだけ） */
    private static function phaseKnown(array $record, string $group): bool
    {
        return ($record[AgapornisLoci::LINKAGE_GROUPS[$group]['flag']] ?? true) !== false;
    }

    /** 保存済みの記録のハプロタイプが示す並べ方。無い・相が未確定なら null */
    public static function storedPhase(string $group, array $stored): ?string
    {
        [$f1, $f2] = AgapornisLoci::LINKAGE_GROUPS[$group]['fields'];
        $haps = [$stored[$group][$f1] ?? $stored[$group][0] ?? null, $stored[$group][$f2] ?? $stored[$group][1] ?? null];   // 記録の形か、配合結果の下書きの [染色体1, 染色体2]
        if (!is_array($haps[0]) || !is_array($haps[1]) || !self::phaseKnown($stored, $group)) return null;
        return self::phaseLabel($haps);
    }

    /** 遺伝子型の記録に、組の並べ方の確率を入れる（交配計算・繁殖計画・phasePosterior が読む形）。入れるのは、相の決まっていない組（readOwn の open）だけ */
    public static function putPhaseWeights(array $genotype, string $group, array $rows): array
    {
        ['fields' => [$f1, $f2], 'flag' => $flag] = AgapornisLoci::LINKAGE_GROUPS[$group];
        $genotype[$group] = [$f1 => $rows[0][0], $f2 => $rows[0][1]];
        $genotype[$flag] = false;
        $genotype[AgapornisLoci::RECORD_PHASE_WEIGHTS] = [$group => $rows] + (is_array($genotype[AgapornisLoci::RECORD_PHASE_WEIGHTS] ?? null) ? $genotype[AgapornisLoci::RECORD_PHASE_WEIGHTS] : []);
        return self::arrangedKnown($genotype, $group, $rows[0]);
    }

    /** 記録に、確定した並べ方（[染色体1, 染色体2]）を入れる */
    public static function putPhase(array $genotype, string $group, array $haps): array
    {
        ['fields' => [$f1, $f2], 'flag' => $flag] = AgapornisLoci::LINKAGE_GROUPS[$group];
        return self::arrangedKnown([$group => [$f1 => $haps[0], $f2 => $haps[1]], $flag => true] + $genotype, $group, $haps);
    }

    /** 並べ方が言うヘテロの座位は、記録で「不明」でも決まっている（羽色から決まるので並べ方に入った）: 「不明」の一覧から外し、座位の欄にもその値を書く（登録画面で保存し直した記録と同じ形） */
    private static function arrangedKnown(array $genotype, string $group, array $haps): array
    {
        $unknown = self::unknownLoci($genotype);
        $told = array_filter(array_intersect(AgapornisLoci::LINKAGE_GROUPS[$group]['loci'], $unknown), fn($l) => isset($haps[1][$l]) && $haps[0][$l] !== $haps[1][$l]);
        if (!$told) return $genotype;
        foreach ($told as $l) $genotype[$l] = AgapornisLoci::genotypeFrom($l, [$haps[0][$l], $haps[1][$l]]);
        return self::listUnknown($genotype, array_diff($unknown, $told));
    }

    /** 2つの違うアレルを持つ座位（$pairs は 座位 → アレルの組） */
    private static function hetLoci(array $pairs): array { return array_keys(array_filter($pairs, fn($al) => count(array_unique($al)) === 2)); }

    /** 相の指定（cis / trans）で並べ方が決まるか: ヘテロがちょうど2座位で、どちらも野生型アレルを持つ */
    private static function cisTransFits(array $pairs): bool
    {
        $het = self::hetLoci($pairs);
        return count($het) === 2 && !array_filter($het, fn($l) => !in_array(AgapornisLoci::wildAllele((string)$l), $pairs[$l], true));
    }

    /**
     * 1羽の記録（sex・genotype・phenotype）の読み（readRecord）と、相を選べる組（open: 並べ方が2通り以上ある組）。登録の相の欄・相の推定・家系図は、すべてここに聞く。
     * 交配計算と計画の「並べ方の平均で出した」（phase_unknown・phaseOpen）は別の問い: 読み方の1つにでも並べ方が2通りあれば、平均したので、そう言う。
     * 書いた座位も、羽色から決まる座位も数える。この個体の遺伝子型が羽色の読み方で変わる組は、並べ方そのものが決まらないので入れない。
     * メスの Z は1本。Z の値が2本ある個体はオスと読む（sexesOfRecord）ので、性別が決まらない個体の Z に、2通りの並べ方は出ない
     * @return array|null ['sex' => 読んだ性別, 'open' => 組の一覧] + readRecord の答え
     */
    public function readOwn(array $bird): ?array
    {
        $g = is_array($bird['genotype'] ?? null) ? $bird['genotype'] : [];
        $sex = self::sexToRead($g, $bird['sex'] ?? null);
        if (($self = $this->readRecord(['genotype' => $g] + $bird, $sex)) === null) return null;
        $open = array_filter(array_keys(AgapornisLoci::LINKAGE_GROUPS), fn($group) => count($self['options'][$group] ?? []) > 1
            && !array_filter(AgapornisLoci::LINKAGE_GROUPS[$group]['loci'], fn($l) => !$self['known'][$l] && count(array_unique(array_map(
                fn($x) => json_encode(array_map(fn($o) => [$o[0][$l], $o[1][$l] ?? null], $x[1][$group])), $self['readings']))) > 1));
        return ['sex' => $sex, 'open' => array_values($open)] + $self;
    }

    /** 計算の画面の相の欄（cis / trans）を出す組: 並べ方が決まっていない組（readOwn の open）のうち、cisTransFits の組 */
    public static function cisTransOpen(?array $own): array
    {
        return array_values(array_filter($own['open'] ?? [], function (string $group) use ($own): bool {
            [$one, $other] = $own['options'][$group][0];
            return self::cisTransFits(array_combine(array_keys($one), array_map(null, $one, $other)));
        }));
    }

    /** 画面に渡す、相の推定の答え（phasePosterior の1つの組から）。登録の画面も家系図も、この形（文にするのは画面） */
    public static function phaseAnswer(array $row): array
    {
        return ['consistent' => $row['consistent'], 'informative' => $row['informative'], 'fixed' => isset($row['fixed']), 'options' => array_map(fn($a) => [$a['label'], $a['percent']], $row['arrangements'])]
            + array_filter(['noDouble' => !empty($row['noDouble']), 'priorSensitive' => !empty($row['priorSensitive'])]);
    }


    /**
     * 個体の連鎖する組の相（並べ方）の事後確率を、親子の記録から求める。
     *
     * $bird は ['sex', 'genotype'（個体の記録の形）, 'phenotype' => ['baseColor']]。$family は、家族の記録で並べ方ごとの重みを数える口（KinPhases::family）:
     * fn(この計算, 組, 並べ方, 照合する座位, 相の記録を外したこの個体) → 並べ方ごとの重み。無ければ、並べ方は同じ重み。
     * 計算は1つだけ（jointTable: 家族の全員の並べ方を同時に数える）。以前は、親・子ごとに分けて掛ける近似の計算も持っていて、輪が無い家族では
     * そちらを使っていた。同じ家族が、関係の無い座位の書き方・何も言わない祖先の番号しだいで、別の答えになった。
     * - 親の分からない個体: アレルの頻度を等しいとする（家系図の推定の、創始個体の事前分布と同じ）
     * - 分からない座位（記録の「不明」の一覧・一覧の無い記録の野生型の値）は、記録した羽色と同じ見た目になる遺伝子型のどれか、として照合する
     *   （readRecord の can。「出ていない」ことも観察になる）。羽色の記録が無い座位・INO に隠れる座位は、どの遺伝子型でもよい
     * ヘテロの座位が2つ以上ある組だけを返す。記録どうしが成り立たなければ consistent = false（確率は出さない）。
     *
     * @return array [組 => ['loci' => [...], 'arrangements' => [['haps' => [染色体1, 染色体2], 'label' => 表示, 'probability' => p], ...],
     *                       'informative' => bool, 'consistent' => bool,
     *                       'fixed' => 親子の記録から1つに決まった並べ方の番号（決まったときだけ）,
     *                       'priorSensitive' => true（分からない座位のアレルの頻度の仮定で、答えが変わるときだけ）]]
     */
    public function phasePosterior(array $bird, ?callable $family = null): array
    {
        $g = is_array($bird['genotype'] ?? null) ? $bird['genotype'] : [];
        foreach (AgapornisLoci::LINKAGE_GROUPS as $cfg) $g[$cfg['flag']] = false;   // 記録の相を使わず、並べ方をすべて出す（書かれた割合は、記録を渡す KinPhases::record が外している）
        $self = $this->readOwn($own = ['genotype' => $g] + $bird);
        if ($self === null || !$self['open']) return [];
        $out = [];
        foreach ($self['open'] as $group) {
            $loci = AgapornisLoci::LINKAGE_GROUPS[$group]['loci'];
            $options = $self['options'][$group];
            // 並べ方に分けるのは、この個体で既知の座位だけ。「不明」の座位に入っている値（羽色どおりの埋め合わせ）では分けない
            // （以前は使っていて、ino が不明のオスにルチノーの娘がいると「合わない」になり、相の証拠を捨てていた）
            $mine = array_values(array_filter($loci, fn($l) => $self['known'][$l]));
            $scores = ($family === null ? null : $family($this, $group, $options, $mine, ['sex' => $self['sex']] + $own)) ?? array_map(fn() => 1.0, $options);
            $total = array_sum($scores); $many = count(array_filter($scores)) > 1;
            $arr = [];
            foreach ($options as $i => [$a, $b]) {
                $arr[] = ['haps' => [$a, $b], 'label' => self::phaseLabel([$a, $b]), 'probability' => $total > 0 ? $scores[$i] / $total : null,
                    'percent' => $total > 0 ? self::displayPercent(100 * $scores[$i] / $total, $many) : null];
            }
            $uniform = 1 / count($options);
            $informative = $total > 0 && count(array_filter($arr, fn($x) => abs($x['probability'] - $uniform) > AgapornisLoci::ROUNDING)) > 0;
            $out[$group] = ['loci' => $loci, 'arrangements' => $arr, 'informative' => $informative, 'consistent' => $total > 0];
        }
        // 分からない座位のアレルの頻度を「変異はまれ」（野生型 90%）とした答えとも比べ、変わる組に印を付ける（家系図の推定の priorSensitive と同じ基準）
        if (!$this->rareAlleles && $this->minDouble === 0.0 && $this->priorCheck && $out) {
            $this->rareAlleles = true;
            try { $rare = $this->phasePosterior($bird, $family); } finally { $this->rareAlleles = false; }
            foreach ($out as $group => $row) {
                if (!$row['consistent']) continue;   // 成り立つかは、アレルの頻度では変わらない（どのアレルの頻度も 0 でない）
                $moved = 0.0; $others = array_column($rare[$group]['arrangements'], 'probability', 'label');
                foreach ($row['arrangements'] as $x) $moved = max($moved, abs($x['probability'] - $others[$x['label']]));
                if (100 * $moved > AgapornisLoci::PRIOR_SENSITIVE_POINTS) $out[$group]['priorSensitive'] = true;
            }
        }
        // 確率の高い順（どの画面も、この順で出す）
        foreach ($out as $group => $_) usort($out[$group]['arrangements'], fn($a, $b) => $b['probability'] <=> $a['probability']);
        // 二重組換えが 0% だから1つに決まった（か、どれも成り立たない）組に印を付ける: 0% は出典の3つの率からの帰結で、数えた実測ではない
        // 「決まった」は、ほかの並べ方の重みがちょうど 0 のときだけ（組換え率 3% の組では、娘6羽で残りが 1e-9 を下回る。0 ではないので、決まっていない）
        $one = fn(array $g): array => count($left = array_filter($g['arrangements'], fn($a) => $a['probability'] > 0)) === 1 ? array_keys($left) : [];
        $sure = fn(array $g): bool => !$g['consistent'] || $one($g);
        if ($this->minDouble === 0.0 && $settled = array_filter(array_keys($out), fn($g) => AgapornisLoci::hasDoubleCrossover($g) && $sure($out[$g]))) {
            $this->minDouble = self::SOME_DOUBLE;
            try { $loose = $this->phasePosterior($bird, $family); } finally { $this->minDouble = 0.0; }
            foreach ($settled as $g) if (!$sure($loose[$g])) $out[$g]['noDouble'] = true;
        }
        // 親子の記録から並べ方が1つに決まった組は、その並べ方の番号（fixed）を添える。「決まった」の判定はここだけ
        foreach ($out as $g => $row) if ($row['informative'] && empty($row['noDouble']) && ($at = $one($row))) $out[$g]['fixed'] = $at[0];
        return $out;
    }

    /** 同時に数える並べ方の組の、1つの表の行の上限。超えれば、KinPhases が、使う記録を近い家族だけに減らして数え直す */
    private const JOINT_ROWS = 60000;
    /** 数える前に見積もる、1羽を足し込むときの並べ方の組の上限（ありえない組も数える）。これを超える家族は、数え始めても、ほとんどが JOINT_ROWS を超える */
    private const JOINT_WAYS = 1000000;

    /**
     * 家族の全員の、ありうる並べ方の組をすべて数え（1羽ずつ足し込んで消していく）、$keep の個体だけの表にする。
     * @param array $birds 個体の鍵 → [読む性別の一覧, 記録|null]
     * @param array $nests 子の鍵 → [父の鍵|null, 母の鍵|null]
     * @param string[] $keep 残す個体の鍵
     * @return array|null ['rows' => [$keep の順の、並べ方の番号の組, 重み] の並び, 'states' => 個体の鍵 → 並べ方 [重み, 鍵の組, バイオレット, 染色体1, 染色体2]]。記録どうしが成り立たなければ rows は空。表は ['vars' => 個体の鍵, 'rows' => [各個体の並べ方の番号（cell の2文字）をつないだ鍵 => 重み]]。行が JOINT_ROWS を超えたら null
     */
    public function jointTable(string $group, array $birds, array $nests, array $keep): ?array
    {
        $z = AgapornisLoci::isSexLinkedGroup($group);
        $violet = false;
        foreach ($birds as [$sexes, $rec]) foreach ($sexes as $sex) $violet = $violet || !$z && $rec !== null && ($r = $this->readOnce($rec, $sex)) !== null && count($r['readings']) > 1;
        $with = json_encode([$group, $violet, $this->rareAlleles, $this->minDouble]);   // この4つが同じなら、同じ並べ方の親子の表は同じ
        // 個体ごとの並べ方と、その番号（同じ並べ方の一覧は、同じ番号）
        $states = $shape = [];
        foreach ($birds as $b => [$sexes, $rec]) {
            [$states[$b], $shape[$b]] = $this->statesOf($sexes, $rec, $group, $violet, $with);
            if (!$states[$b]) return ['rows' => [], 'states' => []];
        }
        $parents = []; foreach ($nests as [$sire, $dam]) foreach ([$sire, $dam] as $p) if ($p !== null) $parents[$p] = true;
        $leaf = fn(string $c): bool => isset($nests[$c]) && !in_array($c, $keep, true) && !isset($parents[$c]);   // 誰の親でもない子
        $order = self::sumOrder(array_filter(array_map('count', $states), fn($b) => !$leaf((string)$b), ARRAY_FILTER_USE_KEY),
            array_map(fn($c, $up) => array_values(array_filter([...$up, $leaf((string)$c) ? null : (string)$c], fn($b) => $b !== null)), array_keys($nests), $nests), $keep);
        if ($order === null) return null;
        $factors = $brood = [];
        foreach ($states as $b => $list) if (!isset($nests[$b])) $factors[] = ['vars' => [(string)$b], 'rows' => array_combine(array_map([self::class, 'cell'], array_keys($list)), array_column($list, 0))];
        foreach ($nests as $c => [$sire, $dam]) {
            // 誰の親でもない子は、この表にしか出ないので、ここで足し込む。同じ父母の子の表は、その場で掛け合わせる（子が何百羽いても、表は父母の数だけ）
            $alone = $leaf((string)$c);
            $rows = $this->childRows($group, $violet, $with, $sire === null ? null : [$states[$sire], $shape[$sire]], $dam === null ? null : [$states[$dam], $shape[$dam]], [$states[$c], $shape[$c]], $alone);
            if ($rows === null) return null;
            $table = ['vars' => array_map('strval', [...($sire === null ? [] : [$sire]), ...($dam === null ? [] : [$dam]), ...($alone ? [] : [$c])]), 'rows' => $rows];
            if (!$alone) { $factors[] = $table; continue; }
            unset($states[$c]); $at = implode(' ', $table['vars']);
            if (($brood[$at] = isset($brood[$at]) ? self::times($brood[$at], $table) : $table) === null) return null;
        }
        $factors = [...$factors, ...array_values($brood)];
        // 残す個体のほかを、1羽ずつ足し込む
        $in = []; foreach ($factors as $n => $f) foreach ($f['vars'] as $v) $in[$v][$n] = true;   // 個体 → その個体の出る表
        foreach ($order as $b) {
            $all = null;
            foreach ($in[$b] as $n => $_) { if (($all = $all === null ? $factors[$n] : self::times($all, $factors[$n])) === null) return null; foreach ($factors[$n]['vars'] as $v) unset($in[$v][$n]); unset($factors[$n]); }
            $factors[] = self::without($all, $b); $n = array_key_last($factors);
            foreach ($factors[$n]['vars'] as $v) $in[$v][$n] = true;
        }
        $all = array_shift($factors);
        foreach ($factors as $f) if (($all = self::times($all, $f)) === null) return null;
        $rows = []; $at = array_map(fn($k) => array_search($k, $all['vars'], true), $keep);
        foreach ($all['rows'] as $row => $w) $rows[] = [array_map(fn($n) => self::uncell(substr($row, 2 * $n, 2)), $at), $w];
        return ['rows' => $rows, 'states' => $states];
    }

    /**
     * 残す個体（$keep）のほかを、どの順に足し込むか: 足し込んだあとの表がいちばん小さくなるものから（消す個体そのものも数えると、順が悪くなり、近親の家族で途中の表が上限を越えた）。途中の表の組が JOINT_WAYS を超えるなら null（作ってから捨てない）
     * @param array $count 個体の鍵 → 並べ方の数
     * @param array $tables 表ごとの、関わる個体の鍵
     */
    private static function sumOrder(array $count, array $tables, array $keep): ?array
    {
        $near = $cost = $order = [];
        foreach ($tables as $of) foreach ($of as $a) foreach ($of as $b) if ($a !== $b) $near[$a][$b] = true;
        $ways = function (string $b) use ($count, &$near): float { $n = 1.0; foreach ($near[$b] ?? [] as $x => $_) $n *= $count[$x]; return $n; };
        foreach ($count as $b => $_) if (!in_array((string)$b, $keep, true)) $cost[$b] = $ways((string)$b);
        while ($cost) {
            $least = min($cost); $order[] = $b = (string)array_search($least, $cost, true); $around = array_keys($near[$b] ?? []); unset($cost[$b]);
            if ($least > self::JOINT_WAYS) return null;
            foreach ($around as $x) { unset($near[$x][$b]); foreach ($around as $y) if ($x !== $y) $near[$x][$y] = true; }
            foreach ($around as $x) if (isset($cost[$x])) $cost[$x] = $ways((string)$x);
        }
        return $order;
    }

    /** 表の鍵の、1羽ぶんの文字（並べ方の番号を2文字で。個体の数だけ並べたものが、行の鍵） */
    private static function cell(int $n): string { return chr(128 + intdiv($n, 128)) . chr(128 + $n % 128); }
    private static function uncell(string $cell): int { return (ord($cell[0]) - 128) * 128 + ord($cell[1]) - 128; }

    /** 1度読んだ記録・作った表の控え。家族の1羽ずつの問いは、同じ記録と、同じ並べ方の親子の表を、何百回も使う。表の行が JOINT_ROWS の何倍も溜まったら、捨てて作り直す */
    private array $told = [], $shapes = [], $listed = [], $passed = [], $tables = [];
    private int $held = 0;

    /** 記録の読み（readRecord）。同じ記録は1度だけ読む */
    private function readOnce(array $rec, string $sex): ?array
    {
        $at = $sex . serialize($rec);
        if (!array_key_exists($at, $this->told)) $this->told[$at] = $this->readRecord(['sex' => $sex] + $rec, $sex);
        return $this->told[$at];
    }

    /** 何も言わない記録か（どちらの性別で読んでも、読めるものが無い） */
    public function saysNothing(?array $rec): bool
    {
        return $rec === null || !array_filter(AgapornisLoci::SEXES, fn($sex) => $this->readOnce($rec, $sex) !== null);
    }

    /**
     * 1羽の並べ方 [[重み, 鍵の組, バイオレット, 染色体1, 染色体2], ...] と、その一覧の番号。同じ並べ方（染色体の順は問わない）は1つにまとめる。重みは、親の分からない個体の事前の確率
     * @param string $with jointTable の表の前提（組・バイオレットを分けるか・頻度・二重組換え）
     */
    private function statesOf(array $sexes, ?array $rec, string $group, bool $violet, string $with): array
    {
        $at = $with . serialize([$sexes, $rec]);
        if (isset($this->listed[$at])) return $this->listed[$at];
        $bySex = [];
        foreach ($sexes as $sex) if ($rec !== null && ($r = $this->readOnce($rec, $sex)) !== null) $bySex[$sex] = $r;
        $bySex = $bySex ?: array_fill_keys($sexes, null);   // 読めない記録は、記録の無い個体として数える
        $states = [];
        foreach ($bySex as $sex => $r) foreach ($this->hapStates($r, $group, $sex, $violet) as [$w, $x, $y, $v]) {
            if ($w <= 0) continue;
            $pair = [GametesGenerator::haplotypeKey($x), $y === null ? null : GametesGenerator::haplotypeKey($y)]; $both = $v ?? [];
            if ($pair[1] !== null) sort($pair);
            sort($both);
            $k = json_encode([$pair, $both]);
            $states[$k] ??= [0.0, $pair, $v, $x, $y]; $states[$k][0] += $w / count($bySex);
        }
        $same = json_encode(array_keys($states));
        return $this->listed[$at] = [array_values($states), $this->shapes[$same] ??= count($this->shapes)];
    }

    /** 親の並べ方の番号ごとの、伝わる染色体（とバイオレットのアレル）の割合: 染色体 → [並べ方の番号の文字 => 割合]。番号の無い親（$of が null）は、並べ方の平均で、番号の文字は空 */
    private function passes(?array $of, string $group, string $sex, bool $violet, string $with): array
    {
        $at = "$with " . ($of === null ? $sex : $of[1]);
        if (isset($this->passed[$at])) return $this->passed[$at];
        $out = [];
        foreach ($of[0] ?? $this->statesOf([$sex], null, $group, $violet, $with)[0] as $i => [$w, $pair, $v]) {
            $gametes = $pair[1] === null ? [$pair[0] => 1.0] : GametesGenerator::gametes(GametesGenerator::keyToHaplotype($group, $pair[0]), GametesGenerator::keyToHaplotype($group, $pair[1]), $this->minDouble);
            $n = $of === null ? '' : self::cell($i); $share = $of === null ? $w : 1.0;
            foreach ($gametes as $h => $p) foreach ($v ?? [''] as $a) $out["$h $a"][$n] = ($out["$h $a"][$n] ?? 0) + $share * $p / ($v === null ? 1 : 2);
        }
        return $this->passed[$at] = $out;
    }

    /** 父・母・子の並べ方の組の表の行（$leaf なら、子を足し込んだもの）。行が JOINT_ROWS を超えたら null。$sire・$dam・$child は statesOf の答え（番号の無い親は null） */
    private function childRows(string $group, bool $violet, string $with, ?array $sire, ?array $dam, array $child, bool $leaf): ?array
    {
        $at = json_encode([$with, $sire[1] ?? null, $dam[1] ?? null, $child[1], $leaf]);
        if (array_key_exists($at, $this->tables)) return $this->tables[$at];
        $f = $this->passes($sire, $group, 'male', $violet, $with); $m = $this->passes($dam, $group, 'female', $violet, $with); $rows = []; $many = 0;
        foreach ($child[0] as $n => [, $pair, $v]) {
            $girl = $pair[1] === null; $mine = [];   // 娘は父の Z をそのまま受け取る
            // 2本が同じなら、入れ替えは同じ場合を2度数えている
            $half = ($v !== null && $v[0] === $v[1] ? 2 : 1) * (!$girl && $pair[0] === $pair[1] ? 2 : 1);
            foreach ($v === null ? [['', '']] : [$v, [$v[1], $v[0]]] as [$a, $e]) foreach ($girl ? [[$pair[0], null]] : [$pair, array_reverse($pair)] as [$h, $o]) {
                $mothers = $girl ? ($dam === null ? ['' => 1.0] : array_fill_keys(array_map([self::class, 'cell'], array_keys($dam[0])), 1.0)) : $m["$o $e"] ?? [];
                foreach ($f["$h $a"] ?? [] as $i => $p) foreach ($mothers as $j => $q) $mine["$i$j"] = ($mine["$i$j"] ?? 0) + $p * $q / $half;
            }
            if (($many += count($mine)) > self::JOINT_ROWS) { $rows = null; break; }
            $k = $leaf ? '' : self::cell($n);
            foreach ($mine as $ij => $p) $rows["$ij$k"] = ($rows["$ij$k"] ?? 0) + $p;
        }
        if (($this->held += count($rows ?? [])) > 4 * self::JOINT_ROWS) { $this->tables = []; $this->held = count($rows ?? []); }
        return $this->tables[$at] = $rows;
    }

    /** 並べ方の一覧 $options のうち、染色体の対 [$x, $y] と、$loci の座位でみな同じ（対の順は問わない）ものの番号。$loci の外だけが違う並べ方は、どれとも決められないので、全部 @return int[] */
    public function optionsOf(array $options, array $x, ?array $y, array $loci): array
    {
        return array_keys(array_filter($options, function (array $pair) use ($x, $y, $loci): bool {
            [$a, $b] = $pair;
            return $this->hapAgree($x, $a, $loci) && ($y === null || $this->hapAgree($y, $b, $loci)) || $y !== null && $this->hapAgree($x, $b, $loci) && $this->hapAgree($y, $a, $loci);
        }));
    }

    /** 2つの表を掛け合わせる。行が JOINT_ROWS を超えたら null */
    private static function times(array $one, array $two): ?array
    {
        $at = array_flip($one['vars']); $shared = $new = $mine = [];   // 行の鍵の中の場所: 両方に居る個体（two の側・one の側）・two だけの個体
        foreach ($two['vars'] as $n => $v) { if (isset($at[$v])) { $shared[] = $n; $mine[] = $at[$v]; } else $new[] = $n; }
        $rows = $by = [];
        if (!$new && $mine === range(0, count($one['vars']) - 1)) {
            foreach ($one['rows'] as $row => $w) if (isset($two['rows'][$row])) $rows[$row] = $w * $two['rows'][$row];
        } else {
            [$a, $b, $c] = [self::spans($shared), self::spans($new), self::spans($mine)];
            foreach ($two['rows'] as $row => $w) $by[self::pick($row, $a)][self::pick($row, $b)] = $w;
            foreach ($one['rows'] as $row => $w) {
                foreach ($by[self::pick($row, $c)] ?? [] as $more => $u) $rows["$row$more"] = $w * $u;
                if (count($rows) > self::JOINT_ROWS) return null;
            }
        }
        // 比だけが答えになるので、いちばん大きい行を1にそろえる。0 でない重みの積は、0 にしない（0 は「ありえない」の意味。子が何百羽でも、ほとんどありえない並べ方と、ありえない並べ方を分ける）
        $most = $rows ? max(max($rows), PHP_FLOAT_MIN) : 1.0;
        foreach ($rows as $row => $w) $rows[$row] = ($w ?: PHP_FLOAT_MIN) / $most;
        return ['vars' => [...$one['vars'], ...array_map(fn($n) => $two['vars'][$n], $new)], 'rows' => $rows];
    }

    /** 個体の場所の並び → 行の鍵から切り出す [始まり, 長さ] の並び（続く場所は1つにまとめる）と、その文字をつないだもの */
    private static function spans(array $places): array
    {
        $out = [];
        foreach ($places as $n) { $last = count($out) - 1; if ($out && array_sum($out[$last]) === 2 * $n) $out[$last][1] += 2; else $out[] = [2 * $n, 2]; }
        return $out;
    }
    private static function pick(string $row, array $spans): string { if (count($spans) === 1) return substr($row, ...$spans[0]); $out = ''; foreach ($spans as [$from, $long]) $out .= substr($row, $from, $long); return $out; }

    /** 表から1羽を足し込んで消す */
    private static function without(array $table, string $b): array
    {
        $at = 2 * array_search($b, $table['vars'], true); $rows = [];
        foreach ($table['rows'] as $row => $w) { $k = substr($row, 0, $at) . substr($row, $at + 2); $rows[$k] = ($rows[$k] ?? 0) + $w; }
        return ['vars' => array_values(array_diff($table['vars'], [$b])), 'rows' => $rows];
    }

    /**
     * 個体の、ありうる遺伝子型と並べ方ごとの [重み, 染色体1, 染色体2（メスの Z は null）, バイオレットのアレルの組（$violet のときだけ。ダークと同じ見た目になる座位なので、組ごとに分ける）]。
     * 分からない座位は、ありうるアレルの並び（染色体ごと）を、アレルの頻度の重みで並べる（ふだんは、どのアレルも同じ頻度。rareAlleles のときは、野生型でないアレルをまれとする）。
     * $rec が null（記録が無い）なら、どの座位も分からない個体
     */
    private function hapStates(?array $rec, string $group, string $sex, bool $violet = false): array
    {
        $loci = AgapornisLoci::LINKAGE_GROUPS[$group]['loci'];
        $one = AgapornisLoci::isSexLinkedGroup($group) && $sex === 'female';   // メスの Z は1本だけ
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
                    foreach ($violets as [$u, $pair]) $out[] = [$w * $share * $v / $total * $u, array_merge($blank, $x), $y === null ? null : array_merge($blank, $y), $pair];
                }
            }
        }
        return $out;
    }

    /** バイオレットの、ありうるアレルの組ごとの [重み, 組]。重みの和は 1 */
    private function violetStates(array $can): array
    {
        $often = $this->rareAlleles ? AgapornisLoci::rareAlleleFrequencies(AgapornisLoci::VIOLET_LOCUS) : []; $rows = [];
        foreach ($this->allelePairs(AgapornisLoci::VIOLET_LOCUS, 'male', $can[AgapornisLoci::VIOLET_LOCUS] ?? null) as [$a, $b]) {
            $k = self::pairKey($a, $b);
            $rows[$k] = [($rows[$k][0] ?? 0) + ($often[$a] ?? 1.0) * ($often[$b] ?? 1.0), [$a, $b]];
        }
        $total = array_sum(array_column($rows, 0));
        return array_map(fn($r) => [$r[0] / $total, $r[1]], array_values($rows));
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

    /** 2つのハプロタイプが、指定した座位でみな同じか */
    private function hapAgree(array $h, array $target, array $loci): bool
    {
        foreach ($loci as $l) if (($h[$l] ?? null) !== ($target[$l] ?? null)) return false;
        return true;
    }

    /**
     * 相の推定に使う形で記録を読む。値は交配計算と同じ recordReadings・parentOf で読み（「不明」の座位は羽色どおり）、
     * どの座位が既知かと、ありうる遺伝子型（can）を別に持つ。既知なのは: 見た目で遺伝子型が1つに決まる座位（メスの Z・ダークなど）と、不明（unknownLoci）でない座位の値。
     * 読めない記録（羽色も遺伝子型も無いなど）は null。
     */
    public function readRecord(array $rec, string $sex): ?array
    {
        $side = AgapornisLoci::parentSide($sex);
        $ph = is_array($rec['phenotype'] ?? null) ? $rec['phenotype'] : ['baseColor' => (string)($rec['phenotype'] ?? '')];
        $geno = is_array($rec['genotype'] ?? null) ? $rec['genotype'] : [];
        // 観察の濃さは、記録がダークを言わないときだけ、ダークの遺伝子型として読む（以前はここだけが濃さを捨てていて、計画が2因子のオスを「ダークを持たない」と答えた）
        $ph = self::lookOf($geno, $ph);
        if (($dark = AgapornisLoci::toldDark($ph)) !== null) $geno = self::withLocus($geno, AgapornisLoci::DARKNESS_LOCUS, $dark, $sex);
        $unknown = self::unknownLoci($geno);
        $errors = []; $notices = []; $assumptions = [];
        $readings = $this->recordReadings($geno, (string)($ph['baseColor'] ?? ''), $side, $sex, $errors, $notices, $assumptions, true);
        $r = $readings === null ? null : $this->parentOf($readings, [], $side, $sex, $errors, $notices, $assumptions);
        if ($r === null || $errors) return null;
        $data = AgapornisLoci::genotypeData();
        $known = []; $can = []; $each = [];
        $looked = AgapornisLoci::isLook($ph);
        // 羽色が2通りに読める記録（ダーク1因子とバイオレット1因子のグリーンなど）は、読み方ごとの親を重みつきで持つ
        $readings = $r['alternatives'] ?? [[1.0, $r]];
        $valueIn = function (array $p, string $locus) {
            $value = $p['loci'][$locus];
            if (($group = AgapornisLoci::groupOf($locus)) !== $locus) {
                // 連鎖する座位は、記録のハプロタイプ（無ければ座位ごとの値から作った並べ方）から読む。並べ方が違ってもアレルの組は同じ
                [$h1, $h2] = $p[$group][0];
                $value = AgapornisLoci::genotypeFrom($locus, $h2 === null ? [$h1[$locus]] : [$h1[$locus], $h2[$locus]]) ?? $value;
            }
            return $value;
        };
        // ダークかバイオレットか羽色では決まらない色でも、片方が記録にあって読み方が1つに絞れたら、もう片方も決まる（以前は「どちらもありうる」と数え、
        // ダークグリーンでバイオレットなしの子を、ダーク1因子と読まなかった）
        $settled = array_keys(AgapornisLoci::settledLoci($ph, self::recordedLoci($geno, $sex)));
        foreach (array_keys(AgapornisLoci::LOCI) as $locus) {
            $value = $valueIn($r, $locus);
            // 読み方によって遺伝子型が違う座位は、見た目からも記録からも決まらない
            $agree = count(array_unique(array_map(fn($x) => $valueIn($x[1], $locus), $readings))) === 1;
            $info = $data['loci'][$locus]['genotypes'][$value];
            // 見た目からとりうる遺伝子型（AgapornisLoci::genotypesOfLook。家系推定・見た目からの推定と同じ読み）。1つに決まる座位は、記録が何であれ既知
            $look = $looked ? AgapornisLoci::genotypesOfLook($locus, $ph, $sex) : null;
            $known[$locus] = $agree && (in_array($locus, $settled, true) || $look !== null && count($look) === 1 || !in_array($locus, $unknown, true));
            // ありうる遺伝子型: 既知ならその値だけ。分からなければ見た目から。見た目から何も言えない座位は、どれでもよい（null）
            $pairs = fn(array $gs) => array_fill_keys(array_map(fn($g) => self::pairKey($data['loci'][$locus]['genotypes'][$g]['alleles'][0], $data['loci'][$locus]['genotypes'][$g]['alleles'][1] ?? null), $gs), true);
            $can[$locus] = $known[$locus] ? $pairs([$info['canonical']]) : ($look === null ? null : $pairs($look));
            if (!$agree && $look !== null) foreach ($readings as $i => $x) $each[$i][$locus] = $pairs([$valueIn($x[1], $locus)]);
        }
        // 読み方 $i での、ありうる遺伝子型。ダークグリーンは「ダーク1本でバイオレットなし」か「ダークなしでバイオレット1本」で、座位ごとに別々には選べない
        // 添えるのは [重み, 親の読み, ありうる遺伝子型, 座位 → 読んだ遺伝子型]
        $all = array_combine(array_keys(AgapornisLoci::LOCI), array_keys(AgapornisLoci::LOCI));
        foreach ($readings as $i => [, $p]) $readings[$i] = [...array_slice($readings[$i], 0, 2), ($each[$i] ?? []) + $can, array_map(fn($l) => $valueIn($p, $l), $all)];
        return ['options' => $r, 'readings' => $readings, 'known' => $known, 'can' => $can];
    }

    /**
     * 記録の推定の確率（[[染色体1, 染色体2, 確率], ...]）を、いまの並べ方の順に並べ直す。
     * 並べ方と1対1に対応しない（記録の後で遺伝子型を変えたなど）・確率の和が 1 でないときは null（使わない）。
     */
    private static function recordedPhaseWeights($stored, array $arrangements): ?array
    {
        if (!self::isPhaseRows($stored) || count($stored) !== count($arrangements)) return null;
        $byKey = [];
        foreach ($stored as $row) {
            $byKey[self::arrangementKey($row[0], $row[1])] = (float)$row[2];
        }
        $out = [];
        foreach ($arrangements as [$h1, $h2]) {
            $k = self::arrangementKey($h1, $h2);
            if (!isset($byKey[$k])) return null;
            $out[] = $byKey[$k];
        }
        return abs(array_sum($out) - 1) < self::WRITTEN_SUM_ERROR ? $out : null;
    }

    /** 記録の、並べ方ごとの割合の形か: [[染色体1, 染色体2, 割合], …] */
    public static function isPhaseRows($rows): bool
    {
        return is_array($rows) && !array_filter($rows, fn($r) => !is_array($r) || count($r) !== 3 || !is_array($r[0] ?? null) || !is_array($r[1] ?? null) || !is_numeric($r[2] ?? null) || $r[2] < 0);
    }

    /** 並べ方の見分け。2本の染色体の順と、座位の書かれた順は問わない */
    private static function arrangementKey(array $h1, ?array $h2): string
    {
        $k = array_map(function (?array $h): string { $h = array_map('strval', $h ?? []); ksort($h); return json_encode($h); }, [$h1, $h2]);
        sort($k);
        return implode('/', $k);
    }

    /**
     * 相の並べ方。$pairs は座位の順に [アレル, アレル]（伴性のメスは [アレル]）。ヘテロの座位のアレルを2本の染色体に
     * 振り分ける並べ方を、最初のヘテロの座位の向きを固定してすべて返す（各要素は [染色体1, 染色体2|null]）。
     */
    private static function phaseArrangements(array $loci, array $pairs): array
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
    private function linkedGameteMix(array $options): array
    {
        $out = [];
        foreach ($options as [$h1, $h2, $w]) {
            $g = GametesGenerator::gametes($h1, $h2, $this->minDouble);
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
    /** 2つの系統を分けておく助言（辞書の鍵）。2世代以上かかる計画と育成経路に付ける */
    public const LINEAGE_ADVICE = 'pf_lineage_advice';

    /**
     * 繁殖計画の目標（色 → 必要な遺伝子型・確率の判定に使う遺伝子型）。使うのは BreedingPlan だけ。遺伝の事実は AgapornisLoci::genotypeData() から引く
     */
    public static function targets(): array
    {
        static $targets = null;
        if ($targets !== null) return $targets;
        $data = AgapornisLoci::genotypeData(); $loci = $data['loci'];
        $targets = [];
        foreach (AgapornisLoci::colours() as $color => $def) {
            $required = [];
            foreach ($def['genotype'] as $l => $g) {
                $i = $loci[$l]['genotypes'][$g];
                $required[$l] = array_values(array_filter($i['bySex'] ?? [$i['canonical']]));
            }
            // 子がこの色になる条件（見た目の完全一致）: 座位ごとに、色の定義と見た目（phenoForm）が同じ遺伝子型。
            // 定義に無い座位は表現していないこと。INO の色では hiddenByIno の座位は問わない
            $form = fn(string $l, ?string $g) => $g === null ? null : ($loci[$l]['genotypes'][$g]['phenoForm'] ?? null);
            $hidden = AgapornisLoci::lociHiddenByIno($def['genotype']);
            $allowed = [];
            foreach ($loci as $l => $info) {
                if (in_array($l, $hidden, true)) continue;
                $want = $form($l, $def['genotype'][$l] ?? null);
                $allowed[$l] = array_values(array_keys(array_filter($info['genotypes'],
                    fn($i, $g) => $i['canonical'] === $g && $i['phenoForm'] === $want, ARRAY_FILTER_USE_BOTH)));
            }
            $targets[$color] = [
                'required' => $required,
                'allowed' => $allowed,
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
     * 世代数（minGenerations）は、この定型の手順の世代数で、あらゆる交配の中での最短ではない。
     *
     * $evaluate が true のとき、変異が2つ以上の目標について、変異を足す順番と雌雄の割り当てをすべて
     * （変異は最大4つなので 24 通り × 8 通り）実際の交配計算で再現し、最終世代で目標が出る確率を比べる（evaluation）。
     * 最も確率の高い割り当てで scenario を作る。探索の範囲はこの「逐次の鎖」の中だけで、範囲外の経路
     * （発現個体どうしの直接交配、2系統の並行、戻し交配など）は比べていない。
     * $evaluate が false なのは、手順の文だけを全色で見る検査のとき（変異が2つ以上の目標は固定の順番の手順で、確かめていない。
     * 一部の色（シーグリーンの組など）では、その手順から目標は出ない）。人に示す計画は、いつも確かめたもの。
     */
    public function findPath(string $targetKey, bool $evaluate = true): array
    {
        [$targetKey, $colorDef] = AgapornisLoci::colourNamed($targetKey);
        if ($colorDef === null) {
            return ['errors' => [AgapornisLoci::colourError($targetKey)]];
        }

        $genotype = $colorDef['genotype'];
        $warnings = $this->generateWarnings($genotype);


        // 人間が読める交配シナリオを生成
        $evaluation = null;
        $plan = null;
        $chained = $this->chained($genotype, $targetKey);
        if ($evaluate) {
            if ($chained) { $evaluation = $this->evaluateChains($chained, $targetKey); $plan = $evaluation['best']; }
        }
        $scenario = $this->generateBreedingScenario($genotype, $targetKey, $plan);
        $told = $plan === null ? null : $this->describeChain($plan['trace'], $targetKey);
        if ($told !== null) $scenario = $this->nameCarriers($scenario, $told);
        $scenario = $this->addResults($scenario, $genotype, $targetKey, $chained ? ($plan['final'] ?? false) : null);   // 検算をしない問い（$evaluate が false）では、計画がまだ無い
        $scenario = $this->addFinalCautions($this->addLookalikeCautions($this->addAvailability($scenario)), $genotype, $told);

        return [
            // 実際の交配計算による計画の検算と、順番・雌雄の割り当ての比較（$evaluate のときだけ）。fixed は、固定の順番より良くなったときの、固定の順番の答え
            'evaluation' => $evaluation === null ? null : ['searched' => $evaluation['searched'], 'carrierShare' => $plan['carrierShare'], 'final' => ['parentShare' => $plan['final']['parentShare']],
                'fixed' => $plan['final']['total'] > $evaluation['legacy']['final']['total'] + AgapornisLoci::ROUNDING ? ['order' => $evaluation['legacy']['order'], 'total' => $evaluation['legacy']['final']['total']] : null],
            'targetKey' => $targetKey,
            'warnings' => $warnings,
            'minGenerations' => $this->minGenerations($genotype, $scenario),
            'mixed' => AgapornisLoci::eumelaninCombination($genotype),
            // 交配シナリオ
            'scenario' => $scenario,
        ];
    }
    
    /** 画面に出す計画（scenario）そのものの世代数（1段が1世代）。野生型は 0。別の式で数えると、計画の世代数と食い違う（以前は 269 色で違っていた） */
    private function minGenerations(array $genotype, array $scenario): int
    {
        return $this->requiresMutation($genotype) ? count($scenario['phases']) : 0;
    }

    /** 目標に変異アレルが1つでもあるか（野生型の目標は 0 世代） */
    private function requiresMutation(array $genotype): bool
    {
        foreach ($genotype as $locus => $value) if (!AgapornisLoci::isWild($locus, $value)) return true;
        return false;
    }

    /** 座位の変異だけを表現する色のキー。羽色の表から引く（座位や色を足しても、グリーンの親から始める計画にならない） */
    private function getAlleleColorKey(string $locus, string $genotype): string
    {
        foreach (AgapornisLoci::genotypeData()['loci'][$locus]['genotypes'][$genotype]['alleles'] ?? [] as $a) if (isset(AgapornisLoci::FOUNDER_COLOURS[$locus][$a])) return AgapornisLoci::FOUNDER_COLOURS[$locus][$a];
        $key = AgapornisLoci::findColorKey([$locus => $genotype]);
        if ($key === null || $key === AgapornisLoci::wildColour()) throw new LogicException("no colour expresses only $locus $genotype");
        return $key;
    }
    
    /** 遺伝子型に発現している、世代の上限のある系統（HEALTH_RULES の lineages のキー） @return string[] */
    private static function shownLineages(array $genotype): array
    {
        $loci = AgapornisLoci::genotypeData()['loci']; $shown = [];
        foreach (AgapornisLoci::HEALTH_RULES['lineages'] as $key => $rule) {
            foreach ($rule['genes'] as $l => $alleles) {
                $i = $loci[$l]['genotypes'][$genotype[$l] ?? ''] ?? null;
                if ($i !== null && $i['expressed'] && array_intersect($i['mutant'], $alleles)) $shown[$key] = $key;
            }
        }
        return array_values($shown);
    }

    private function generateWarnings(array $genotype): array
    {
        // 目標が、世代の上限のある系統を発現する色なら知らせる
        $warnings = [];
        foreach (self::shownLineages($genotype) as $lineage) $warnings[] = ['key' => 'lineage_rule', 'params' => ['lineage' => $lineage]];

        // ダーク2因子が目標のとき: 2因子どうしの交配は避ける（羽の質の話。致死や虚弱の報告ではない。Lovebirds Compendium p.277）
                $doubleLocus = AgapornisLoci::HEALTH_RULES['doubleFactor']['locus'];
        if (AgapornisLoci::isDoubleFactor($doubleLocus, $genotype[$doubleLocus] ?? '')) $warnings[] = ['key' => 'double_factor', 'params' => ['locus' => $doubleLocus]];

        return $warnings;
    }

    // ========================================
    // 人間が読める交配シナリオ生成
    // ========================================

    /**
     * 目標を作出するための具体的な交配シナリオを生成
     * 「結局どうすればいいのか」を明示する
     */
    private function generateBreedingScenario(array $genotype, string $targetKey, ?array $plan = null): array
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
        $double = array_values(array_filter(array_keys(AgapornisLoci::LOCI), fn($l) => AgapornisLoci::isDominant(AgapornisLoci::LOCI[$l]['type']) && AgapornisLoci::isDoubleFactor($l, $genotype[$l] ?? '')));
        return $this->generateMultiGeneScenario($requiredGenes, $plan, array_map(fn($l) => ['locus' => $l, 'genotype' => $genotype[$l]], $double));
    }

    /**
     * 始祖に使う個体が目標の色そのもので、その変異が1因子で現れるとき（バイオレットアクア）の、その遺伝子と、相手の色（目標からその変異を除いた色）。無ければ null。
     * この組なら1世代で半分が目標になる。以前は、目標の個体から始めて「約2世代が必要」と出ていた
     * @return array{locus: string, allele: string, type: string, colorKey: string, partner: string}|null
     */
    private function ownStarter(array $genotype, string $targetKey): ?array
    {
        foreach (array_merge(...array_values($this->categorizeRequiredGenes($genotype))) as $gene) {
            $alleles = AgapornisLoci::allelesOf($gene['locus'], $gene['allele']);
            if ($gene['colorKey'] !== $targetKey || !AgapornisLoci::isDominant($gene['type']) || !in_array(AgapornisLoci::wildAllele($gene['locus']), $alleles, true)) continue;
            // 目標から、この座位の変異だけを除いた色
            $partner = AgapornisLoci::findColorKey([$gene['locus'] => AgapornisLoci::wildGenotype($gene['locus'])] + $genotype);
            if ($partner !== null && AgapornisLoci::colours()[$partner]['eye'] === AgapornisLoci::colours()[$targetKey]['eye']) return $gene + ['partner' => $partner];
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

        foreach (AgapornisLoci::LOCI as $locus => $locusInfo) {   // 順は座位の表のとおり（遺伝子型に書かれた順で、組の雌雄を変えない）
            $allele = $genotype[$locus] ?? null;
            if ($allele === null || AgapornisLoci::isWild($locus, $allele)) continue;

            $isSexLinked = AgapornisLoci::isSexLinked($locus);
            $type = $locusInfo['type'];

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
            'phases' => [
                [
                    'title_key' => 'pf_scenario_wildtype',
                    'description_key' => 'pf_scenario_wildtype_desc',
                    'pairings' => [
                        ['male_key' => AgapornisLoci::wildColour(), 'female_key' => AgapornisLoci::wildColour()]
                    ],
                ]
            ],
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

        if (AgapornisLoci::isDominant($gene['type'])) {   // 優性かを先に見る（伴性というだけで、劣性とは決まらない）
            return $this->generateDominantScenario($gene, $targetKey);
        } elseif (!empty($requiredGenes['slr'])) {
            return $this->generateSLRScenario($gene);
        } else {
            return $this->generateRecessiveScenario($gene);
        }
    }

    /**
     * 伴性劣性遺伝シナリオ
     */
    private function generateSLRScenario(array $gene): array
    {
        return [
            'phases' => [
                [
                    'title_key' => 'pf_scenario_slr_phase1',
                    'title_params' => ['gene' => $this->geneOf($gene)],
                    'pairings' => [
                        [
                            'male_key' => AgapornisLoci::wildColour(),
                            'male_note_key' => 'pf_free_male',
                            'female_key' => $gene['colorKey'],
                            'female_note_key' => 'pf_expressing_female',
                            'keeps' => $this->geneOf($gene),
                        ]
                    ],
                ],
                [
                    'title_key' => 'pf_scenario_slr_phase2',
                    'title_params' => ['gene' => $this->geneOf($gene)],
                    'pairings' => [
                        [
                            'male_text_key' => 'pf_split_male',
                            'male_note_key' => 'pf_prev_gen_carrier',
                            'female_text_key' => 'pf_free_female',
                            'female_known' => [],
                        ]
                    ],
                ],
            ],
        ];
    }

    /**
     * 優性・不完全優性の変異1つの手順
     */
    private function generateDominantScenario(array $gene, string $targetKey, ?string $partner = null): array
    {
        $isIncomplete = AgapornisLoci::isIncomplete($gene['locus']);
        $needsHomozygous = AgapornisLoci::isDoubleFactor($gene['locus'], $gene['allele']);

        if ($needsHomozygous) {
            // 2因子（DD など）が目標: 1因子どうしを交配して 25% の2因子を得る（1世代）。
            // 交配に使うのは1因子の個体なので、色は1因子の色（ダークならダークグリーン）で示す。以前は目標の色（オリーブ）で示していて、
            // 「オリーブ × オリーブ」（2因子どうし）を勧めているように読めた。出典は2因子どうしの交配を避け、1因子どうしで2因子を作るよう勧める
            // （Van den Abeele 2016, Lovebirds Compendium p.277）。
            // 1因子の色: 目標の色の、この座位だけを「野生型アレル1つ＋変異アレル1つ」に変えた色。定義に無いときは「SF 個体」とだけ示す
            // （以前は親の色 $gene['colorKey'] を元にしていて、DF バイオレットグリーンの目標に、バイオレットアクアどうし（子はみなアクア系で目標は 0%）を勧めていた）
            $one = AgapornisLoci::wildAllele($gene['locus']) . AgapornisLoci::allelesOf($gene['locus'], $gene['allele'])[0];
            $key = AgapornisLoci::findColorKey([$gene['locus'] => AgapornisLoci::canonicalGenotype($gene['locus'], $one)] + AgapornisLoci::colours()[$targetKey]['genotype']);
            $sf = $key === null ? ['text_key' => 'pf_sf_individual', 'known' => [$gene['locus'] => AgapornisLoci::canonicalGenotype($gene['locus'], $one)] + AgapornisLoci::colours()[$targetKey]['genotype']] : ['key' => $key];
            return [
                'phases' => [
                    [
                        'title_key' => 'pf_scenario_dom_phase1',
                        'title_params' => ['gene' => $this->geneOf($gene)],
                        'pairings' => [
                            array_merge(...array_map(fn($sex) => array_combine(array_map(fn($k) => "{$sex}_$k", array_keys($sf)), $sf)
                                + [$sex . '_note_key' => $isIncomplete ? 'pf_sf_individual' : 'pf_expressing'], AgapornisLoci::SEXES)),
                        ],
                    ],
                ],
            ];
        } else {
            // Dd/Vvでよい場合: 1世代。始祖が2因子（ペールヘッド）なら、野生型との子はみな1因子
            return [
                'phases' => [
                    [
                        'title_key' => 'pf_scenario_simple',
                        'pairings' => [
                            [
                                'male_key' => $gene['colorKey'],
                                'female_key' => $partner ?? AgapornisLoci::wildColour(),
                            ]
                        ],
                    ],
                ],
            ];
        }
    }

    /**
     * 計画の組の、手に入れる親（色で書いてある親）に、市場での入手しやすさを付ける。区分は、その色が持つ変異ごとの始祖の色から引く（その色自身が始祖の色なら、その変異だけ）。
     * どの形の計画も、ここを通る。断る区分ごとの一覧（availability）も、付けた結果から作る
     */
    private function addAvailability(array $scenario): array
    {
        $levels = array_keys(AgapornisLoci::AVAILABILITY_TOLD);
        $told = array_fill_keys($levels, []);
        foreach ($scenario['phases'] as $pi => $phase) foreach ($phase['pairings'] as $qi => $pairing) foreach (AgapornisLoci::SEXES as $sex) {
            $colour = $pairing[$sex . '_key'] ?? null;
            if ($colour === null) continue;
            $genes = array_merge(...array_values($this->categorizeRequiredGenes(AgapornisLoci::colours()[$colour]['genotype'])));
            $genes = array_filter($genes, fn($gene) => $gene['colorKey'] === $colour) ?: $genes;
            $found = [];
            foreach ($genes as $gene) {
                $found[] = $level = AgapornisLoci::MARKET_AVAILABILITY[$gene['colorKey']] ?? AgapornisLoci::MARKET_NO_DATA;
                if (isset($told[$level])) $told[$level]["$colour {$gene['locus']}"] = ['colorKey' => $colour, 'gene' => $this->geneOf($gene)];
            }
            // 札は1つ: 断る区分のうち、先に書いてあるもの
            if ($found) $scenario['phases'][$pi]['pairings'][$qi][$sex . '_availability'] = array_values(array_intersect($levels, $found))[0] ?? $found[0];
        }
        return $scenario + ['availability' => array_map('array_values', $told)];
    }

    /**
     * 計画の組に、結果の割合を付ける。どの割合も、組の親を交配計算に入れて数える（親の組を替えれば、割合も替わる）。
     * 最後の組は目標が出る確率、途中の組は次の世代に使う子（keeps の変異を1つ持ち、見た目には出ない子）の割合。
     * 変異を順に足す計画（$chain）は、検算した最後の確率を使う。確かめていない（false）なら、何も書かない
     */
    private function addResults(array $scenario, array $genotype, string $targetKey, $chain): array
    {
        $last = count($scenario['phases']) - 1; $carriers = [];
        $say = fn(array $p): array => ['result_key' => 'pf_eval_final', 'result_params' => $this->percents($p)];
        if ($chain === false) return $scenario;
        if ($chain !== null) { $scenario['phases'][$last]['pairings'][0] += $say($chain); return $scenario; }
        foreach ($scenario['phases'] as $i => $phase) {
            $pairing = $phase['pairings'][0]; $birds = [];
            foreach (AgapornisLoci::SEXES as $sex) $birds[$sex] = isset($pairing[$sex . '_key']) ? $this->foundationBird($pairing[$sex . '_key'], $sex)
                : (isset($pairing[$sex . '_known']) ? AgapornisLoci::overlay($sex, $pairing[$sex . '_known']) : $this->offspringAsParent($carriers[$sex]['geno']));
            $brood = $this->simulateCross($birds['male'], $birds['female']);
            $said = $i === $last ? $say($this->shareBySex($brood['phenotype'], fn(array $row): bool => $row['colorKey'] === $targetKey))
                : ['result_key' => 'pf_result_split', 'result_params' => ['gene' => $pairing['keeps']] + $this->percents($this->shareBySex($brood['genotype'], fn(array $row): bool => $this->isSplit($row['genotype'], $pairing['keeps']['locus'])))];
            unset($pairing['male_known'], $pairing['female_known'], $pairing['keeps']);
            $scenario['phases'][$i]['pairings'][0] = $pairing + $said;
            $carriers = $this->bestCarriers($brood, $genotype);
        }
        return $scenario;
    }

    /** 子（内部表記の遺伝子型）が、その座位の変異を持ち、見た目には出ていないか */
    private function isSplit(array $geno, string $locus): bool
    {
        $value = AgapornisLoci::canonicalGenotype($locus, (string)(new GeneticsCalculator())->convertToGenotypeArrayV7($geno)[$locus]);
        $info = AgapornisLoci::genotypeData()['loci'][$locus]['genotypes'][$value];
        return $info['mutant'] && !$info['expressed'];
    }

    /** 条件に合う子の割合: 全体と、性別ごと（その性別の子のうち） */
    private function shareBySex(array $rows, callable $is): array
    {
        $p = array_fill_keys(AgapornisLoci::SEXES, 0.0);
        foreach ($rows as $row) if ($is($row)) $p[$row['sex']] += $row['probability'];
        return ['total' => array_sum($p)] + array_map([GeneticsCalculator::class, 'withinSex'], $p);
    }

    /** 割合（全体・オスのうち・メスのうち）を、文に差し込む {p}・{m}・{f} にする */
    private function percents(array $p): array
    {
        return array_map(fn(string $k): string => GeneticsCalculator::displayPercent(100 * $p[$k]), ['p' => 'total', 'm' => 'male', 'f' => 'female']);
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
                    $cautions[] = ['key' => 'pf_caution_lookalike', 'params' => ['bird' => ['colour' => $colour],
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
        $target = AgapornisLoci::colours()[$targetKey]['genotype'];
        $out = [];
        for ($i = 1; $i < count($trace); $i++) {
            $brood = $this->simulateCross($trace[$i - 1]['male'], $trace[$i - 1]['female']);
            $parents = [];
            foreach (AgapornisLoci::SEXES as $sex) {
                $looks = []; $mine = null;
                foreach ($brood['genotype'] as $row) {
                    if ($row['sex'] !== $sex) continue;
                    $g = $calc->convertToGenotypeArrayV7($row['genotype']);
                    // ダーク1因子とバイオレット1因子のグリーンなど、紛れる見た目は同じ見た目に数える
                    foreach ($g as $l => $v) $g[$l] = AgapornisLoci::canonicalGenotype($l, (string)$v);
                    $twin = AgapornisLoci::violetTwin($g);
                    $look = AgapornisLoci::resolveColor($twin !== null && !$twin[1] ? $twin[0] + $g : $g)['ja'];
                    $looks[$look] = ($looks[$look] ?? 0) + $row['probability'];
                    if ($this->offspringAsParent($row['genotype']) === $trace[$i][$sex]) $mine = [$g, $look, $row['probability']];
                }
                if ($mine === null) continue;   // 新しく入れる個体（前の世代の子ではない）
                [$g, $look, $p] = $mine;
                $genes = []; $alleles = [];
                foreach (array_intersect_key(array_replace(AgapornisLoci::LOCI, $target), $target) as $locus => $want) {   // 座位の表の順
                    $value = AgapornisLoci::canonicalGenotype($locus, (string)$g[$locus]);
                    $alleles[$locus] = AgapornisLoci::allelesOf($locus, $value);
                    $need = array_diff(AgapornisLoci::allelesOf($locus, (string)$want), [AgapornisLoci::wildAllele($locus)]);
                    if (array_intersect($need, $alleles[$locus])) $genes[] = ['locus' => $locus, 'genotype' => $value];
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
            if ($i === count($told)) unset($scenario['phases'][$i]['description_key']);   // 「全ての遺伝子を持つ個体同士」とは限らない
            $pairing = &$scenario['phases'][$i]['pairings'][0];
            $shares = [];
            foreach ($row['parents'] as $sex => $p) {
                $pairing[$sex . '_note_key'] = 'pf_carrying_genes';
                $pairing[$sex . '_note_params'] = ['genes' => $p['genes']];
                if ($i === count($told)) { unset($pairing[$sex . '_key']); $pairing[$sex . '_text_key'] = 'pf_prev_gen_carrier'; }
                if ($p['alike'] < 1 - AgapornisLoci::ROUNDING) $shares[] = AgapornisLoci::SEX_MARKS[$sex] . ' ' . AgapornisLoci::withSign($percent($p['alike']));
            }
            if ($shares) $pairing['cautions'][] = ['key' => 'pf_caution_alike', 'params' => ['shares' => implode(AgapornisLoci::JOINS['any'], $shares)]];
            unset($pairing);
            if ($row['early'] > 0) $scenario['phases'][$i - 1]['pairings'][0]['cautions'][] = ['key' => 'pf_note_early', 'params' => ['p' => $percent($row['early'])], 'info' => true];
        }
        return $scenario;
    }

    /**
     * 最後の世代の組に付ける注意。
     *   兄妹: 手順どおりに1つの系統だけで進めると、最後は全兄弟の交配になる（F は血縁の計算から。認めるかは健康評価が決める）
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
            if (!isset(AgapornisLoci::LOCI[$locus]) || AgapornisLoci::isSexLinked($locus)) continue;
            $alleles = AgapornisLoci::allelesOf($locus, (string)$value);
            if (count($alleles) !== 2 || $alleles[0] === $alleles[1] || in_array(AgapornisLoci::wildAllele($locus), $alleles, true) || $both($locus)) continue;
            $colour = fn(string $x) => $this->getAlleleColorKey($locus, $x . $x);
            $notes[] = ['key' => 'pf_caution_two_alleles', 'params' => ['a' => $alleles[0], 'b' => $alleles[1], 'color_a' => ['colour' => $colour($alleles[0])], 'color_b' => ['colour' => $colour($alleles[1])]]];
        }
        static $f = null;   // どの道でも同じ値（ページを作るたびに数百回呼ばれるので、1度だけ計算する）
        $f ??= (new PairEvaluator([]))->offspringInbreeding(['(sire)', '(dam)'], ['(sire)', '(dam)']);   // 血縁の無い両親の、兄妹どうしの子
        $notes[] = ['key' => 'pf_caution_siblings', 'params' => ['f' => AgapornisLoci::percentF($f), 'risk' => ['level' => PairEvaluator::kinLevel($f)]]];
        $last = count($scenario['phases']) - 1;
        foreach ($scenario['phases'][$last]['pairings'] as $qi => $pairing) $scenario['phases'][$last]['pairings'][$qi]['cautions'] = array_merge($pairing['cautions'] ?? [], $notes);
        return $scenario;
    }

    /**
     * 常染色体劣性遺伝シナリオ
     */
    private function generateRecessiveScenario(array $gene): array
    {
        // 目標が2つの違う変異アレルの組（シーグリーン tq/aq）なら、それぞれのホモの個体どうしで子はみな目標になる（1世代）。
        // 以前は「目標 × 野生型 → スプリットどうし 25%」としていたが、その子は +tq と +aq が半々で見分けられず、同じ側どうしの組では 0%
        $alleles = AgapornisLoci::allelesOf($gene['locus'], $gene['allele']);
        $wild = AgapornisLoci::wildAllele($gene['locus']);
        if (count($alleles) === 2 && $alleles[0] !== $alleles[1] && !in_array($wild, $alleles, true)) {
            [$a, $b] = $alleles;
            // ホモの表記はアレル名を2つ並べた形（LOCI の正規の表記）
            $homo = fn(string $x) => $this->getAlleleColorKey($gene['locus'], $x . $x);
            return [
                'phases' => [[
                    'title_key' => 'pf_scenario_simple',
                    'pairings' => [[
                        'male_key' => $homo($a),
                        'female_key' => $homo($b),
                    ]],
                ]],
            ];
        }
        return [
            'phases' => [
                [
                    'title_key' => 'pf_scenario_ar_phase1',
                    'title_params' => ['gene' => $this->geneOf($gene)],
                    'pairings' => [
                        [
                            'male_key' => $gene['colorKey'],
                            'male_note_key' => 'pf_expressing',
                            'female_key' => AgapornisLoci::wildColour(),
                            'female_note_key' => 'pf_wildtype',
                            'keeps' => $this->geneOf($gene),
                        ]
                    ],
                ],
                [
                    'title_key' => 'pf_scenario_ar_phase2',
                    'title_params' => ['gene' => $this->geneOf($gene)],
                    'pairings' => [
                        [
                            'male_text_key' => 'pf_prev_gen_carrier',
                            'female_text_key' => 'pf_prev_gen_carrier',
                        ]
                    ],
                ],
            ],
            'lineage_advice_key' => self::LINEAGE_ADVICE,   // 2世代目のスプリットどうしが兄弟にならないように
        ];
    }

    /** 計画に書く遺伝子（AgapornisLoci::geneText が名前にする）。集めるアレルが1つなら、アレルの名前で呼ぶ（座位の名前だけでは、アクアかターコイズか分からない） */
    private function geneOf(array $gene): array
    {
        $locus = $gene['locus'];
        $mutant = array_unique(AgapornisLoci::genotypeData()['loci'][$locus]['genotypes'][AgapornisLoci::colours()[$gene['colorKey']]['genotype'][$locus] ?? '']['mutant'] ?? []);
        return ['locus' => $locus] + (count($mutant) === 1 ? ['allele' => current($mutant)] : []);
    }

    /**
     * 複数遺伝子シナリオ（メイン）
     * @param array $double 目標が2因子で持つ優性の変異（geneText の形）
     */
    private function generateMultiGeneScenario(array $requiredGenes, ?array $plan, array $double): array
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
        foreach ($allGenes as $g) {
            $geneList[] = $this->geneOf($g);
            $colorKeys[] = $g['colorKey'];
        }

        $phases = [];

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
            'female_key' => $colorKeys[1],
            'female_note_key' => 'pf_expressing_trait',
            'female_note_params' => ['gene' => $geneList[1]],
            'result_key' => 'pf_offspring_carry_both',
            'result_params' => ['gene1' => $geneList[0], 'gene2' => $geneList[1]],
        ];
        if ($sexPlan[0] === 'female') $pairing1 = $this->swapPairingSexes($pairing1);
        $phases[] = [
            'title_key' => 'pf_cross_expressing',
            'description_key' => 'pf_acquire_and_cross_desc',
            'description_params' => ['gene1' => $geneList[0], 'gene2' => $geneList[1]],
            'pairings' => [$pairing1],
        ];

        // フェーズ2〜: 追加の遺伝子を順次組み合わせ
        for ($i = 2; $i < $totalGenes; $i++) {
            $previousGenes = array_slice($geneList, 0, $i);
            $nextGene = $geneList[$i];
            $nextColorKey = $colorKeys[$i];

            $pairingN = [
                'purpose_key' => 'pf_add_gene_to_line',
                'purpose_params' => ['gene' => $nextGene],
                'male_text_key' => 'pf_prev_gen_carrier',
                'male_note_key' => 'pf_carrying_genes',
                'male_note_params' => ['genes' => $previousGenes],
                'female_key' => $nextColorKey,
                'female_note_key' => 'pf_expressing_trait',
                'female_note_params' => ['gene' => $nextGene],
                'result_key' => 'pf_some_carry_genes',
                'result_params' => ['genes' => array_slice($geneList, 0, $i + 1)],
            ];
            if (($sexPlan[$i - 1] ?? 'male') === 'female') $pairingN = $this->swapPairingSexes($pairingN);
            $phases[] = [
                'title_key' => 'pf_add_gene_to_line',
                'title_params' => ['gene' => $nextGene],
                'description_key' => 'pf_add_expressing_desc',
                'description_params' => ['gene' => $nextGene],
                'pairings' => [$pairingN],
            ];
        }

        // 最終フェーズ: ホモ化・作出
        $phases[] = [
            'title_key' => 'pf_phase_n_final',
            'description_key' => 'pf_phase_final_desc',
            'pairings' => [
                [
                    'purpose_key' => 'pf_final_cross',
                    'male_text_key' => 'pf_multi_carrier',
                    'male_note_key' => 'pf_all_required_genes',
                    'female_text_key' => 'pf_multi_carrier_or_expressing',
                ]
            ],
            'final_notes' => array_merge([['key' => 'pf_final_note']], $double ? [['key' => 'pf_final_double', 'params' => ['loci' => $double]]] : []),
        ];

        return [
            'requiredGenes' => $geneList,
            'phases' => $phases,
            'lineage_advice_key' => self::LINEAGE_ADVICE,
        ];
    }

    /** 交配の表示で、オス側とメス側の個体を入れ替える */
    private function swapPairingSexes(array $pairing): array
    {
        $out = $pairing;
        foreach (['key', 'text_key', 'note_key', 'note_params'] as $f) {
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
        foreach (['male' => $male, 'female' => $female] as $sex => $bird) {
            foreach ($bird as $k => $v) $input[GeneticsCalculator::fieldOf(AgapornisLoci::parentSide($sex), $k)] = $v;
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
        return AgapornisLoci::genotypeData()['byColor'][$colorKey][$sex];
    }

    /** 交配結果の子（内部表記の遺伝子型）を、次の交配の親の入力にする。連鎖する組は相ごと（ハプロタイプで）引き継ぐ */
    private function offspringAsParent(array $geno): array
    {
        $bird = [];
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) $bird[$group] = array_combine($cfg['fields'], GametesGenerator::haplotypes($group, $geno[$group]));
        foreach (AgapornisLoci::independentLoci() as $locus) {
            $bird[$locus] = GametesGenerator::genotypeOf($geno[$locus]);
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
            $g = $calc->convertToGenotypeArrayV7($row['genotype']);
            $score = 0;
            foreach ($targetGenotype as $locus => $want) {
                $wild = AgapornisLoci::wildAllele($locus);
                $need = array_values(array_filter($loci[$locus]['genotypes'][$want]['alleles'], fn($a) => $a !== $wild));
                $have = AgapornisLoci::allelesOf($locus, $g[$locus]);
                foreach ($need as $a) {
                    $i = array_search($a, $have, true);
                    if ($i !== false) { $score++; unset($have[$i]); }
                }
            }
            $best[$sex][] = ['geno' => $row['genotype'], 'share' => GeneticsCalculator::withinSex($row['probability']), 'score' => $score];
        }
        foreach ($best as &$list) {
            usort($list, fn($a, $b) => [$b['score'], $b['share']] <=> [$a['score'], $a['share']]);
        }
        unset($list);
        return $best;
    }

    /** 最後の交配で試す、性別ごとの保因個体の数 */
    private const FINAL_TRIES = 3;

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
        $target = AgapornisLoci::colours()[$targetKey]['genotype'];
        $other = fn(string $sex) => AgapornisLoci::otherSex($sex);
        $steps = [];
        $trace = [];   // 交配ごとの親（交配計算の入力のまま）。独立検算が同じ交配を計算し直す
        $cross = function (array $pair) use (&$trace, &$last, &$carriers, &$steps, $target): void {
            $trace[] = $pair;
            $last = $this->simulateCross($pair['male'], $pair['female']);
            $carriers = $this->bestCarriers($last, $target);
            $steps[] = ['male' => round($carriers['male']['share'], 6), 'female' => round($carriers['female']['share'], 6)];
        };
        [$m, $f] = $sexPlan[0] === 'male' ? [0, 1] : [1, 0];
        $cross(['male' => $this->foundationBird($genes[$m]['colorKey'], 'male'), 'female' => $this->foundationBird($genes[$f]['colorKey'], 'female')]);
        for ($i = 2; $i < count($genes); $i++) {
            $sex = $sexPlan[$i - 1];
            $carrier = $this->offspringAsParent($carriers[$sex]['geno']);
            $founder = $this->foundationBird($genes[$i]['colorKey'], $other($sex));
            $cross($sex === 'male' ? ['male' => $carrier, 'female' => $founder] : ['male' => $founder, 'female' => $carrier]);
        }
        // 最終交配: 最終世代のオス・メスそれぞれ上位 FINAL_TRIES 通りの保因個体の組を計算し、目標が最も出やすい組を選ぶ
        // （tqaq のように2種類のアレルが要る目標では、同じ遺伝子型どうしより、別のアレルを持つ兄妹の組が要る）
        $ranked = $this->rankCarriers($last, $target);
        $bestFinal = null;
        foreach (array_slice($ranked['male'], 0, self::FINAL_TRIES) as $m) {
            foreach (array_slice($ranked['female'], 0, self::FINAL_TRIES) as $f) {
                $finalPair = ['male' => $this->offspringAsParent($m['geno']), 'female' => $this->offspringAsParent($f['geno'])];
                $final = $this->simulateCross($finalPair['male'], $finalPair['female']);
                $cand = $this->shareBySex($final['phenotype'], fn(array $row): bool => $row['colorKey'] === $targetKey) + [
                         'parentShare' => ['male' => round($m['share'], 6), 'female' => round($f['share'], 6)], 'pair' => $finalPair];
                if ($bestFinal === null || $cand['total'] > $bestFinal['total'] + AgapornisLoci::ROUNDING) $bestFinal = $cand;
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

    /** 順番に足していく変異（鎖で作る目標のとき。1つだけ・1世代で作れる目標は空） */
    private function chained(array $genotype, string $targetKey): array
    {
        ['autosomal' => $autosomal, 'slr' => $slr] = $this->categorizeRequiredGenes($genotype); $genes = array_merge($autosomal, $slr);
        return count($genes) >= 2 && $this->ownStarter($genotype, $targetKey) === null ? $genes : [];
    }

    /**
     * 変異を足す順番（全順列）と雌雄の割り当て（各交配で2通り）をすべて再現し、最終世代で目標が出る確率で比べる。
     * 変異は最大4つなので、最大 24 × 8 = 192 本。枝刈りは要らない大きさである。
     * @return array ['legacy' => 従来の固定順の鎖, 'best' => 最良の鎖, 'searched' => 本数]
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
        return [
            'searched' => count($chains),
            'legacy' => $legacy,
            'best' => $best['final']['total'] > 0 ? $best : null,
        ];
    }
}


/**
 * GenotypeEstimator - 表現型から遺伝子型を推定
 * SSOT準拠
 */
class GenotypeEstimator
{
    /**
     * 血統書が使う表。座位ごとの遺伝子型と確度は BirdRecord が個体ごとに答える
     *
     * - academic:   遺伝子型 → 学術表記（伴性メスのヘミ接合を含む）
     * - symbols:    学術表記の変異アレルの記号 → 名前（紙面の「記号の読み方」）。wild は野生型の記号
     */
    public static function pedigreeData(): array
    {
        $academic = [];
        foreach (AgapornisLoci::genotypeOptions() as $sets) foreach ($sets as $rows) foreach ($rows as [$value, $label]) $academic[$value] = explode(' ', $label)[0];   // 因子の数の添え書きは除く
        $symbols = []; $notation = AgapornisLoci::notation();
        foreach (AgapornisLoci::LOCI as $locus => $_) foreach (array_keys($notation['alleles']) as $a) if (isset($_['alleles'][$a])) $symbols[explode('/', $academic[$a . $a])[0]] = AgapornisLoci::alleleName($locus, $a);
        return ['academic' => $academic, 'certainty' => AgapornisLoci::CONFIDENCE, 'symbols' => $symbols, 'wild' => $notation['wild']];
    }

    /**
     * 表現型から遺伝子型を推定
     */
    public function estimate(string $sex, string $baseColor, string $darkFactor): array
    {
        // 羽色の名前は、どの入口でも同じ規則で読む
        [$baseColor, $colorDef] = AgapornisLoci::colourNamed($baseColor);
        if ($colorDef === null) return ['errors' => [AgapornisLoci::colourError($baseColor)]];
        if (!in_array($sex, AgapornisLoci::SEXES, true)) return ['errors' => [['code' => 'sex_unknown', 'value' => $sex]]];
        
        if (($wrong = AgapornisLoci::darknessError($darkFactor)) !== null) return ['errors' => [$wrong]];
        $look = ['baseColor' => $baseColor, 'darkness' => $darkFactor];
        return ['loci' => array_values(self::reading($look, $sex)), 'mixed' => AgapornisLoci::eumelaninCombination(self::shown($look)), 'splitPossibilities' => $this->calculateSplitPossibilities($look, $sex)];
    }

    /** 見た目の、座位ごとの遺伝子型（書いていない座位は無い）。濃さを判断できない（INO 系で濃さが未入力の）ときは、ダークも無い */
    private static function shown(array $look): array
    {
        $genotype = AgapornisLoci::lookGenotype($look) ?? [];
        $dark = AgapornisLoci::resolveDarkGenotype($look);
        if ($dark !== null) {
            $genotype[AgapornisLoci::DARKNESS_LOCUS] = $dark;
        } else {
            unset($genotype[AgapornisLoci::DARKNESS_LOCUS]);
        }
        return $genotype;
    }

    /**
     * 見た目（GeneticsCalculator::lookOf の答え）から言える、座位ごとの結論 [座位 => 行]。推定の画面・血統書・組の評価が、どれもこれを読む。
     * 見た目が何も書かれていなければ空
     */
    public static function reading(array $look, string $sex): array
    {
        $genotype = self::shown($look);
        if (!$genotype && !isset(AgapornisLoci::colours()[(string)($look['baseColor'] ?? '')])) return [];
        static $cache = [];
        $key = json_encode([$sex, $look]);
        if (isset($cache[$key])) return $cache[$key];
        $results = [];
        foreach (array_keys(AgapornisLoci::LOCI) as $locusKey) {
            // 書いていない座位は野生型。メスの伴性の座位は Z が1本
            $genoValue = isset($genotype[$locusKey]) ? AgapornisLoci::ofSex($locusKey, $genotype[$locusKey], $sex) ?? $genotype[$locusKey] : AgapornisLoci::wildGenotype($locusKey, $sex);
            // 見た目からの結論（standing）は、同じ見た目になる遺伝子型の数で決まる: 1つなら sure、変異か濃さが見えていて2通り以上なら narrowed、
            // 見た目から何も言えない・隠れたスプリットがありうるなら unknown。1つでも、見た目に出ない個体がありうる座位の野生型は look、INO の個体のシナモンは faint。
            // 推定の画面も血統書も、この結論をそのまま使う
            $can = AgapornisLoci::genotypesOfLook($locusKey, $look, $sex);
            $isConfirmed = $can !== null && count($can) === 1;
            $split = $can !== null && AgapornisLoci::observedLocus($locusKey, $look) === ['type' => 'form', 'value' => null];
            $standing = $isConfirmed ? 'sure' : ($can === null || $split ? 'unknown' : 'narrowed');
            if ($isConfirmed && AgapornisLoci::mayNotShow($locusKey, $genoValue)) $standing = 'look';
            if ($isConfirmed && $locusKey === AgapornisLoci::SHOWN_OVER_INO && AgapornisLoci::inoShown($genotype)) $standing = 'faint';

            $results[$locusKey] = [
                'locusKey' => $locusKey,
                'genotype' => $genoValue,
                'standing' => $standing,
                'isConfirmed' => $isConfirmed,
                'alternatives' => $standing === 'narrowed' ? $can : [],
            ];
        }
        return $cache[$key] = $results;
    }
    
    /**
     * 見た目に出ずに隠し持ちうる変異アレル（座位ごとの行と同じ読み方の genotypesOfLook から作る）。優性の座位は、持てば見えるので挙げない。
     * どの遺伝子型でも必ず持つアレル（ホモで見えている変異）も挙げない
     */
    private function calculateSplitPossibilities(array $look, string $sex): array
    {
        $possibilities = [];
        foreach (AgapornisLoci::LOCI as $locus => $cfg) {
            if (AgapornisLoci::isDominant($cfg['type'])) continue;
            $sets = array_map(fn($g) => array_map('strval', AgapornisLoci::allelesOf($locus, $g)), AgapornisLoci::genotypesOfLook($locus, $look, $sex) ?? AgapornisLoci::canonicalGenotypes($locus)[$sex]);
            foreach (array_map('strval', array_keys($cfg['alleles'])) as $allele) {
                if ($allele === AgapornisLoci::wildAllele($locus) || !in_array($allele, array_merge(...$sets), true)) continue;
                if (array_filter($sets, fn($set) => !in_array($allele, $set, true))) $possibilities[] = ['locus' => $locus, 'allele' => $allele];
            }
        }
        return $possibilities;
    }
}

/**
 * FamilyLines - 個体の記録から、誰の親が誰かを1つに決める。近交係数・健康の規則（PairEvaluator）と相の推定（KinPhases）が、同じ親をたどる
 * （以前は相の推定だけが、子や孫の記録に書いてある親を見ていなかった）
 */
final class FamilyLines
{
    /** @var array<string, array> 登録済みの個体（番号 → 記録） */
    private array $birds = [];

    /** @param array $birds 登録済みの個体と、その祖先の記録の一覧（受け口の KIN の形） */
    public function __construct(array $birds = [])
    {
        foreach ($birds as $b) {
            if (!is_array($b) || ($id = GeneticsCalculator::birdId($b['id'] ?? null)) === null) continue;
            $this->birds[self::key($id)] = $b;
        }
    }

    /** その一覧の FamilyLines。直前と同じ一覧なら、同じものを返す（1つの計画が組の評価と相の推定の両方で使う。家族の記録からの絞り込みは重いので、2度しない） */
    public static function among(array $birds): self
    {
        static $last = null;
        if ($last === null || $last[0] !== $birds) $last = [$birds, new self($birds)];
        return $last[1];
    }

    /** 個体の父母 [sire|dam => 番号]。父母の欄を持たない個体（番号だけの個体）は、一覧の記録 */
    public function of(array $bird): array
    {
        $id = GeneticsCalculator::birdId($bird['id'] ?? null);
        return self::parents(isset($bird['pedigree']) || $id === null ? $bird : $this->bird($id) ?? $bird);
    }

    /** 名前の分からない祖先（だれかは分からないが、その父か母、または2羽以上の子が分かっている）か */
    public function isBlank(?string $id): bool { return $id !== null && !empty($this->bird($id)['blank']); }

    /** 鍵の集まり $keys の個体の記録 */
    public function named(array $keys): array { return array_intersect_key($this->birds, $keys); }

    /** この個体の記録に、名前のほかに何か（遺伝子型・羽色・手で入れた世代数）が書いてあるか */
    public function tells(array $bird): bool
    {
        return GeneticsCalculator::says((array)($bird['genotype'] ?? []), (string)($bird['observed']['baseColor'] ?? '')) || !empty($bird['inbreedingGen']);
    }

    /** 書いていない親（$side の側）の、その座位にありうる遺伝子型: 子の値（家族の記録から決まる分も）と、もう片方の親から */
    public function parentCan(array $young, string $side, string $locus): array
    {
        $unit = self::unitOf($locus); $fit = $this->fitLine($unit, self::keysOf($this->of($young)), $this->sets($unit), self::mask($unit, $this->statesOf($young, $unit)));
        return self::part($unit, $locus, self::listed($unit, $fit[$side] ?: self::allMask($unit, $side)));
    }

    /** 一覧の全員の親子の表 [個体の鍵 => [父の番号|null, 母の番号|null]] */
    public function table(): array
    {
        return array_map([self::class, 'row'], $this->birds);
    }

    /** 親子の表の1行 [父の番号|null, 母の番号|null] */
    public static function row(array $bird): array
    {
        $line = self::parents($bird);
        return array_map(fn($side) => $line[$side] ?? null, AgapornisLoci::PARENTS);
    }

    /** @var array<string, array<string, int>> 単位の名前 → 個体の鍵 → ありうる値の印（sets の控え） */
    private array $sets = [];

    /**
     * この個体の、その座位にありうる遺伝子型: 自分の記録と見た目に合い、父母・子の記録とも両立するもの。確率は付けない（1つなら、記録から決まる）。
     * 「不明」の座位に何がありうるかは、計画・健康評価・相の推定が、どれもここに聞く。家族の記録どうしが合わない座位では、自分の父母だけを見る。
     * 紛れる2座位（ダーク・バイオレット）は、2つを組にして絞る（片方が決まると、もう片方も見た目から決まる）
     */
    public function can(array $bird, string $locus): array
    {
        $unit = self::unitOf($locus);
        return self::part($unit, $locus, $this->statesOf($bird, $unit));
    }

    /** can の、単位の値の一覧のまま（書いていない親を子から読むときも、これを使う） */
    private function statesOf(array $bird, array $unit): array
    {
        $own = self::ownStates($this->ofKnownSex($bird), $unit);
        if (count($own) < 2) return $own;
        $id = GeneticsCalculator::birdId($bird['id'] ?? null); $sets = $this->sets($unit);
        $can = $id !== null && isset($this->birds[self::key($id)]) ? $sets[self::key($id)] : $this->fitLine($unit, self::keysOf($this->of($bird)), $sets, self::mask($unit, $own))['young'];
        return array_values(array_intersect($own, self::listed($unit, $can))) ?: $own;
    }

    // ── 絞り込みの単位 ── 座位1つ。見た目が紛れる2座位（ダーク・バイオレット）だけは、片方が決まるともう片方も決まるので、2座位の値の組（値を UNIT_SEP でつないだ文字）で1つの単位にする
    private const UNIT_SEP = '|';
    /** 座位の入る単位（座位の一覧） @return string[] */
    private static function unitOf(string $locus): array
    {
        return in_array($locus, AgapornisLoci::LOOKALIKE_LOCI, true) ? AgapornisLoci::LOOKALIKE_LOCI : [$locus];
    }

    /** 単位の値の一覧から、その座位の値だけを取り出す（重なりは除く） */
    private static function part(array $unit, string $locus, array $states): array
    {
        $at = array_search($locus, $unit, true);
        return array_values(array_unique(array_map(fn($state) => explode(self::UNIT_SEP, $state)[$at], $states)));
    }

    /** 座位ごとの値の一覧の、全部の組 */
    private static function states(array $lists): array
    {
        $out = array_shift($lists);
        foreach ($lists as $list) $out = array_merge(...array_map(fn($a) => array_map(fn($b) => $a . self::UNIT_SEP . $b, $list), $out));
        return $out;
    }

    /** その性別にありうる、単位の値の全部 */
    private static function allStates(array $unit, string $sex): array
    {
        static $all = [];
        return $all[implode(self::UNIT_SEP, $unit)][$sex] ??= self::states(array_map(fn($l) => AgapornisLoci::canonicalGenotypes($l)[$sex], $unit));
    }

    // ── 値の印 ── 何百羽の群れでは絞り込みを何十万回もするので、値の一覧は1つの整数（値ごとに1ビット）で持つ。一覧との行き来は、mask と listed だけ
    /** 単位の値 → その印（1ビット）。並びは、オスの値、メスの値の順 @return array<string, int> */
    private static function bits(array $unit): array
    {
        static $all = [];
        $name = implode(self::UNIT_SEP, $unit);
        if (!isset($all[$name])) foreach (array_values(array_unique(array_merge(...array_map(fn($sex) => self::allStates($unit, $sex), AgapornisLoci::SEXES)))) as $i => $state) $all[$name][$state] = 1 << $i;
        return $all[$name];
    }
    private static function mask(array $unit, array $states): int { return array_sum(array_intersect_key(self::bits($unit), array_flip($states))); }
    /** @return string[] */
    private static function listed(array $unit, int $mask): array { return array_map('strval', array_keys(array_filter(self::bits($unit), fn($bit) => ($mask & $bit) !== 0))); }
    /** 印の中の、値ごとの印の一覧 @return int[] */
    private static function split(int $mask): array
    {
        static $of = [];
        if (!isset($of[$mask])) for ($of[$mask] = [], $bit = 1; $bit <= $mask; $bit <<= 1) if ($mask & $bit) $of[$mask][] = $bit;
        return $of[$mask];
    }
    /** その性別（$place は位置でも性別の側でもよい）の、値の全部の印 */
    private static function allMask(array $unit, string $place): int
    {
        static $all = [];
        return $all[implode(self::UNIT_SEP, $unit)][$place] ??= self::mask($unit, self::allStates($unit, AgapornisLoci::sexOfPlace($place)));
    }

    /** 自分の記録と見た目だけから、単位にありうる値。2座位の組は、見た目がどちらの読み方とも合わない組を除く */
    private static function ownStates(array $bird, array $unit): array
    {
        $states = self::states(array_map(fn($l) => self::own($bird, $l), $unit));
        if (count($unit) === 1) return $states;
        $look = GeneticsCalculator::lookOf(is_array($bird['genotype'] ?? null) ? $bird['genotype'] : [], is_array($bird['observed'] ?? null) ? $bird['observed'] : []);
        return array_values(array_filter($states, function ($state) use ($look, $unit) {
            $values = array_combine($unit, explode(self::UNIT_SEP, $state));
            foreach ($values as $l => $value) if (array_diff_assoc(AgapornisLoci::settledLoci($look, [$l => $value]), $values)) return false;
            return true;
        })) ?: $states;
    }

    /** 個体の記録に、家族の記録から1つに決まる座位の値を入れたもの。相の推定・計画・健康評価は、この記録を読む */
    public function complete(array $bird): array
    {
        $genotype = is_array($bird['genotype'] ?? null) ? $bird['genotype'] : [];
        $found = [];
        foreach (GeneticsCalculator::unknownLoci($genotype) as $l) if (count(self::own($bird, $l)) > 1 && count($can = $this->can($bird, $l)) === 1) $found[$l] = $can[0];
        if (!$found) return $bird;
        $rest = array_diff(GeneticsCalculator::unknownLoci($genotype), array_keys($found));
        $groups = array_filter(array_keys(AgapornisLoci::LINKAGE_GROUPS), fn($group) => array_intersect(AgapornisLoci::lociOfGroup($group), array_keys($found)));
        // 値の入る組の染色体の並べ方は、その座位を知らないころのもの: 座位ごとの値に直してから入れる
        $sex = GeneticsCalculator::sexToRead($genotype, $bird['sex'] ?? null);
        $told = GeneticsCalculator::recordedLoci($genotype, $sex);
        foreach ($groups as $group) $genotype = array_diff_key($genotype, [$group => 1]) + array_intersect_key($told, array_flip(AgapornisLoci::lociOfGroup($group)));
        return ['genotype' => $found + [AgapornisLoci::RECORD_UNKNOWN_LOCI => array_values($rest)] + $genotype] + $bird;
    }

    /** 自分の記録と見た目だけから、その座位にありうる遺伝子型（性別が分からなければ、両方の性別の分） */
    private static function own(array $bird, string $locus): array
    {
        $genotype = is_array($bird['genotype'] ?? null) ? $bird['genotype'] : []; $sexes = self::sexesOf($bird); $sex = count($sexes) === 1 ? $sexes[0] : '';
        if (!GeneticsCalculator::isUnknown($genotype, $locus) && ($value = GeneticsCalculator::recordLocusGenotype($genotype, $locus, $sex)) !== null) return [$value];
        $look = GeneticsCalculator::lookOf($genotype, is_array($bird['observed'] ?? null) ? $bird['observed'] : []);
        if (isset(($settled = AgapornisLoci::settledLoci($look, GeneticsCalculator::recordedLoci($genotype, $sex)))[$locus])) return [$settled[$locus]];
        $of = fn(string $s) => AgapornisLoci::genotypesOfLook($locus, $look, $s) ?? AgapornisLoci::canonicalGenotypes($locus)[$s];
        return array_values(array_unique(array_merge(...array_map($of, $sexes))));
    }

    /** 親の側にありうる値の印。記録の無い親・性別の合わない記録の親は、その性別のどれでもありうる */
    private static function parentMask(int $all, ?int $can): int
    {
        return $can === null || ($can && !($all & $can)) ? $all : $all & $can;
    }

    /** 子の父母（$line = [sire|dam => 個体の鍵]）と子の、そろって成り立つ値の印 [sire|dam|young => 印]。$sets は、いま全員にありうる値の印、$young は子の値の印 */
    private function fitLine(array $unit, array $line, array $sets, int $young): array
    {
        $can = fn(string $side): int => self::parentMask(self::allMask($unit, $side), $sets[$line[$side] ?? ''] ?? null);
        return self::fit($unit, $can('sire'), $can('dam'), $young);
    }

    /** 父・母・子の、ありうる値の印から、3羽がそろって成り立つものだけを残す [sire|dam|young => 印] */
    private static function fit(array $unit, int $sire, int $dam, int $young): array
    {
        static $cache = [], $births = [];
        $name = implode(self::UNIT_SEP, $unit);
        if (isset($cache[$name][$sire][$dam][$young])) return $cache[$name][$sire][$dam][$young];
        if (!isset($births[$name])) foreach (self::allStates($unit, 'male') as $m) foreach (self::allStates($unit, 'female') as $f) {   // 父の値 → 母の値 → 生まれうる子の値の印
            $bornAt = fn($l, $a, $b) => array_map('strval', array_keys(array_merge(...array_values(array_map('array_filter', GeneticsCalculator::crossTable()[$l][$a][$b])))));
            $births[$name][self::bits($unit)[$m]][self::bits($unit)[$f]] = self::mask($unit, self::states(array_map($bornAt, $unit, explode(self::UNIT_SEP, $m), explode(self::UNIT_SEP, $f))));
        }
        $left = ['sire' => 0, 'dam' => 0, 'young' => 0];
        foreach (self::split($sire) as $m) foreach (self::split($dam) as $f) if ($born = $births[$name][$m][$f] & $young) { $left['sire'] |= $m; $left['dam'] |= $f; $left['young'] |= $born; }
        return $cache[$name][$sire][$dam][$young] = $left;
    }

    /**
     * 登録の全員の、その単位にありうる値。親子の3羽ずつで成り立たないものを、減らなくなるまで除く。
     * 血統が輪になる所（きょうだい・半きょうだいどうしの子など）は、3羽ずつでは決まらないので、全員をそろえて成り立つ値だけを残す（家族の推定と同じ答えになる）
     */
    private function sets(array $unit): array
    {
        $name = implode(self::UNIT_SEP, $unit);
        if (self::isSexed($unit)) $this->settleSexes();
        if (isset($this->sets[$name])) return $this->sets[$name];
        $own = array_map(fn($b) => self::mask($unit, self::ownStates($this->ofKnownSex($b), $unit)), $this->birds);
        $line = array_filter(array_map(fn($b) => self::keysOf(self::parents($b)), $this->birds));
        foreach ($line as $up) foreach ($up as $k) $own += [$k => array_sum(self::bits($unit))];
        $sets = $this->narrow($unit, self::around($line), $own, $line);
        if (!in_array(0, $sets, true)) $sets = $this->solveLoops($unit, $line, $sets);
        // 記録どうしが合わない家族では、誰の何が誤りか分からない: 遠くの記録までは使わず、自分の父母だけを見る
        if ($this->clash[$name] = in_array(0, $sets, true)) foreach ($sets as $k => $set) if (!$set) $sets[$k] = (isset($line[$k]) ? $this->fitLine($unit, $line[$k], $own, $own[$k])['young'] : 0) ?: $own[$k];
        return $this->sets[$name] = $sets;
    }

    /** @var ?array<string, string> 性別の書いていない個体の鍵 → 家族の記録から決まった性別（まだ数えていなければ null） */
    private ?array $sexes = null;
    /** @var array<string, bool> 単位の名前 → 記録どうしが合わないか（sets が書く。合わない座位は、性別の手がかりにしない） */
    private array $clash = [];

    /** 伴性の座位の単位か */
    private static function isSexed(array $unit): bool { return AgapornisLoci::isSexLinked($unit[0]); }

    /** 性別の書いていない個体は、家族の記録から性別が決まれば、その性別の個体として */
    private function ofKnownSex(array $bird): array
    {
        if (count(self::sexesOf($bird)) < 2) return $bird;
        $this->settleSexes(); $id = GeneticsCalculator::birdId($bird['id'] ?? null);
        $sex = $id !== null && isset($this->birds[self::key($id)]) ? $this->sexes[self::key($id)] ?? null
            : $this->onlySex(fn($unit) => $this->fitLine($unit, self::keysOf($this->of($bird)), $this->sets($unit), self::mask($unit, self::ownStates($bird, $unit)))['young']);
        return $sex === null ? $bird : ['sex' => $sex] + $bird;
    }

    /** 記録から読める性別（書いていなければ、2つとも） @return string[] */
    private static function sexesOf(array $bird): array
    {
        return GeneticsCalculator::sexesToRead(is_array($bird['genotype'] ?? null) ? $bird['genotype'] : [], is_string($bird['sex'] ?? null) ? $bird['sex'] : '');
    }

    /** 伴性の座位のどれでも値が残る性別が1つだけなら、その性別。$states は単位 → その個体にありうる値の印 */
    private function onlySex(callable $states): ?string
    {
        $sexes = AgapornisLoci::SEXES;
        foreach (array_keys(AgapornisLoci::LOCI) as $locus) {
            if (!self::isSexed($unit = self::unitOf($locus))) continue;
            $can = $states($unit);
            if (empty($this->clash[implode(self::UNIT_SEP, $unit)])) $sexes = array_filter($sexes, fn($sex) => ($can & self::mask($unit, self::allStates($unit, $sex))) !== 0);
        }
        return count($sexes) === 1 ? array_values($sexes)[0] : null;
    }

    /**
     * 性別は個体に1つ: ある伴性の座位でオスでしかない子は、ほかの伴性の座位でもオス。決まった性別で伴性の座位を絞り直し、新しく決まる個体が無くなるまで繰り返す
     * （以前は座位ごとに別々に絞り、家族の推定が 100% と言う座位を、計画は「不明」のまま数えた）
     */
    private function settleSexes(): void
    {
        if ($this->sexes !== null) return;
        $this->sexes = [];
        $open = array_filter($this->birds, fn($b) => count(self::sexesOf($b)) > 1);
        do {
            $new = array_filter(array_map(fn($k) => $this->onlySex(fn($unit) => $this->sets($unit)[$k]), array_combine(array_keys($open), array_keys($open))));
            if (!$new) return;
            $this->sexes += $new; $open = array_diff_key($open, $new);
            foreach (array_keys(AgapornisLoci::LOCI) as $locus) if (self::isSexed($unit = self::unitOf($locus))) unset($this->sets[implode(self::UNIT_SEP, $unit)]);
        } while ($open);
    }

    /** 父母の番号 → 父母の鍵 */
    private static function keysOf(array $line): array { return array_map([self::class, 'key'], $line); }
    /** 親子の3羽（子の鍵 $child）に居る個体の鍵 [子, 父, 母] */
    private static function trio(string $child, array $up): array { return array_merge([$child], array_values($up)); }

    /** 個体の鍵 → その個体が居る3羽（子 → 父母） */
    private static function around(array $line): array
    {
        $with = [];
        foreach ($line as $child => $up) foreach (self::trio($child, $up) as $k) $with[$k][$child] = $up;
        return $with;
    }
    /** 親子の3羽ずつで成り立たない値を、減らなくなるまで除く（値は印）。$with は around の答え、$queue は、見直す3羽（子の鍵 → 父母の鍵）。$clash を渡せば、だれかの値が無くなった所でやめ、その3羽の子の鍵を入れる。$was には、変わった個体の、前の値を入れる */
    private function narrow(array $unit, array $with, array $sets, array $queue, ?string &$clash = '', array &$was = []): array
    {
        $all = array_map(fn($side) => self::allMask($unit, $side), array_combine(AgapornisLoci::PARENTS, AgapornisLoci::PARENTS));
        while ($queue) {
            $this->work++; $child = array_key_first($queue); $up = $queue[$child]; unset($queue[$child]);
            $fit = $this->fitLine($unit, $up, $sets, $sets[$child]);
            $left = [$child => $fit['young']];
            foreach ($up as $side => $k) if ($sets[$k] & $all[$side]) $left[$k] = $fit[$side];   // 性別の合わない記録の親は、絞らない
            foreach ($left as $k => $can) {
                if (!$can && $clash === null) { $clash = $child; return $sets; }
                if ($can !== $sets[$k]) { $was += [$k => $sets[$k]]; $sets[$k] = $can; $queue += $with[$k]; }
            }
        }
        return $sets;
    }

    /**
     * 輪を解くときの仕事の量（見直した3羽の数）の上限: 単位の、つながった輪の1まとまりごとと、一覧の全体。回数で限るのは、同じ群れの答えが、サーバーの速さや混み具合で変わらないため。
     * 羽色だけを書いた近親の群れ（始めの6羽から）で、400羽は 33 万、700羽は上限まで使う単位がある
     */
    private const LOOP_WORK = 350000, LOOP_WORK_ALL = 3000000;
    /** narrow が見直した3羽の数 */
    private int $work = 0;

    /**
     * 血統の輪に居る個体の値を、1つずつ仮に決めて、輪の全員をそろえた答えが1つも無ければ除く。
     * 食い違いの出た3羽に重みを付け、重い所・残りの少ない個体から決める（遠くの無関係な個体から決めると、食い違いのたびに、間の全員を試し直す）。
     * 個体を分け合わない輪（別々の家族）は、1まとまりずつ解く: まとめて解くと、1つの値を確かめるたびに、関係の無い家族まで全部そろえ直す（2羽ずつの腹が250あるだけで、時間が足りなかった）
     */
    private function solveLoops(array $unit, array $line, array $sets): array
    {
        // 輪に居る3羽だけを残す: ほかの3羽と2羽以上を分け合わない3羽は、3羽ずつの絞り込みで足りる
        for ($loops = $line, $n = -1; $n !== count($loops);) {
            $n = count($loops);
            $times = array_count_values(array_merge([], ...array_values(array_map([self::class, 'trio'], array_keys($loops), $loops))));
            $loops = array_filter($loops, fn($up, $child) => count(array_filter(self::trio($child, $up), fn($k) => $times[$k] > 1)) > 1, ARRAY_FILTER_USE_BOTH);
        }
        $with = self::around($line); $at = self::around($loops);
        while ($loops) {
            $part = []; $next = [array_key_first($loops)];
            while ($next) {
                $child = array_pop($next);
                if (!isset($loops[$child])) continue;
                $part[$child] = $loops[$child]; unset($loops[$child]);
                foreach (self::trio($child, $part[$child]) as $k) { array_push($next, ...array_map('strval', array_keys($at[$k] ?? []))); unset($at[$k]); }   // 1羽を2度たどらない（子の多い親を子の数だけたどると、メモリを使い切る）
            }
            $sets = $this->solvePart($unit, $part, $with, $sets);
        }
        return $sets;
    }

    /** つながった輪の1まとまり $loops を解く。上限まで試しても決まらなければ、3羽ずつの絞り込みの答えのまま返す（広いが、ありうる値を落とすことは無い） */
    private function solvePart(array $unit, array $loops, array $with, array $sets): array
    {
        $near = self::around($loops); $narrowed = $sets; $mine = array_intersect_key($sets, $near);   // mine: まとまりの中の個体の値（試すたびに、一覧の全員の表を写さない）
        // 値を決めるのは、2つ以上の3羽に居る個体だけ。1つの3羽にしか居ない個体は、ほかの2羽が決まれば、残った値のどれでもそろう
        $joints = array_filter($near, fn($mine) => count($mine) > 1);
        $seen = $whole = [];   // 個体の鍵 → 全員がそろう答えに出た値・いちばん新しい、全員がそろう答え（どちらも印）
        $rank = array_map('count', $joints); $limit = min($this->work + self::LOOP_WORK, self::LOOP_WORK_ALL); $over = fn(): bool => $this->work > $limit;   // rank: 個体の重さ（居る3羽の数に、そこで出た食い違いの数を足す）。over: 上限を越えたか
        // 値を1つに決めて、そこから決まることを全部決める（$was に、変わった個体の前の値を入れる）。だれかの値が無くなれば null（その3羽を重くする）
        $fix = function (array $sets, string $k, int $value, array &$was) use ($unit, $near, $loops, &$rank): ?array {
            $was = [$k => $sets[$k]]; $sets[$k] = $value; $clash = null; $sets = $this->narrow($unit, $near, $sets, $near[$k], $clash, $was);
            if ($clash === null) return $sets;
            foreach (self::trio($clash, $loops[$clash]) as $b) if (isset($rank[$b])) $rank[$b]++;
            return null;
        };
        // $now（いま仮に決めてある、全員の値）を進めて、全員がそろった値を返す。そろわなければ null。
        // 段の数は羽数まで伸びるので、自分を呼び重ねず $steps に積む（呼び重ねると、段の数に上限のあるサーバーで止まる）。
        // 積むのも、見直すのも、変わった個体だけ（全員の一覧を段ごとに写す・見渡すと、何百羽の群れでメモリと時間が足りなくなる）
        $solve = function (array $now) use (&$seen, &$whole, &$rank, $over, $joints, $fix): ?array {
            $open = array_filter(array_intersect_key($now, $joints), fn($can) => count(self::split($can)) > 1);   // まだ決まっていない個体
            $mark = function (array $changed) use (&$open, &$now, $joints): void { foreach ($changed as $b => $_) if (isset($joints[$b]) && count(self::split($now[$b])) > 1) $open[$b] = $now[$b]; else unset($open[$b]); };
            for ($steps = []; $open;) {
                $next = null; $best = 0.0;
                foreach ($open as $k => $can) if (($heavy = $rank[$k] / count(self::split($can))) > $best) { $best = $heavy; $next = $k; }
                // まだ確かめていない値、前の答えの値、残りの順に試す
                $new = $now[$next] & ~($seen[$next] ?? 0); $last = $now[$next] & ($whole[$next] ?? 0) & ~$new;
                $steps[] = [$next, array_merge(self::split($new), self::split($last), self::split($now[$next] & ~$new & ~$last)), []];
                for ($fixed = null; $fixed === null;) {
                    if (!$steps || $over()) return null;
                    [$k, $left, $before] = array_pop($steps);
                    foreach ($before as $b => $can) $now[$b] = $can;   // 先へ進めなかった値を戻す
                    $mark($before);
                    if (!$left) continue;
                    $value = array_shift($left); $was = [];
                    $fixed = $fix($now, $k, $value, $was);
                    $steps[] = [$k, $left, $fixed === null ? [] : $was];
                }
                $now = $fixed; $mark($was);
            }
            return $now;
        };
        foreach (array_keys($near) as $k) foreach (self::split($sets[$k]) as $value) {
            if ($sets[$k] === $value || (($seen[$k] ?? 0) & $value) || !($sets[$k] & $value)) continue;
            $was = []; $found = ($fixed = $fix($mine, $k, $value, $was)) === null ? null : $solve($fixed);
            if ($over()) return $narrowed;
            if ($found === null) { $sets = $this->narrow($unit, $with, [$k => $sets[$k] & ~$value] + $sets, $with[$k]); $mine = array_intersect_key($sets, $near); }
            else foreach ($whole = $found as $b => $of) $seen[$b] = ($seen[$b] ?? 0) | $of;
        }
        return $sets;
    }

    /** 配列の鍵。数字だけの番号を PHP が整数の鍵に変えないように、頭に印を付ける */
    public static function key(string $id): string
    {
        return '#' . $id;
    }

    /** 番号の個体の記録 */
    public function bird(string $id): ?array
    {
        return $this->birds[self::key($id)] ?? null;
    }

    /** 記録に書いてある父母 [sire|dam => 番号]。それより上の祖先は、祖先それぞれの記録が持つ（同じことを2か所に書かないので、食い違わない） */
    private static function parents(array $bird): array
    {
        $line = is_array($bird['pedigree'] ?? null) ? $bird['pedigree'] : [];
        return array_filter(array_map(fn($side) => GeneticsCalculator::birdId($line[$side] ?? null), array_combine(AgapornisLoci::PARENTS, AgapornisLoci::PARENTS)), fn($id) => $id !== null);
    }
}

/**
 * PairEvaluator - 2羽を組ませてよいか（血縁・近交係数・健康の規則）
 *
 * 個体の記録はブラウザの保存領域にあるので、サーバーの口が受け取った記録（受け口の KIN の形）から計算する。
 * 返すのは判定の符号と数値だけ。全言語の文にするのは画面の役目。
 */
final class PairEvaluator
{

    /** 登録済みの個体と、その親 */
    private FamilyLines $line;

    /** @param array $birds 登録済みの個体と、その祖先の記録の一覧（受け口の KIN の形） */
    public function __construct(array $birds = [])
    {
        $this->line = FamilyLines::among($birds);
        $this->rows = $this->line->table();
    }

    /** 性別が書かれていなければ、$sex の個体として読む */
    private static function sexed(array $bird, string $sex): array
    {
        return in_array($bird['sex'] ?? null, AgapornisLoci::SEXES, true) ? $bird : ['sex' => $sex] + $bird;
    }

    /**
     * この父母から生まれる子の近交係数（Wright の F）＝ 父と母の血縁係数。
     *   φ(a, a) = (1 + F_a) / 2、φ(a, b) = (φ(aの父, b) + φ(aの母, b)) / 2（a は b の祖先でない側）
     * 共通祖先の祖先を二重に数えず、一方が他方の祖先である組も数える。親が記録に無い個体は、血縁の無い始祖として扱う。
     */
    private function inbreeding(array $sire, array $dam): float
    {
        [$table, $one, $other] = $this->twoBirds($sire, $dam);
        if ($table === $this->rows) return $this->inbreedingOf($one, $other);
        $depth = []; $kin = [];
        return $this->kinship($table, $depth, $kin, $one, $other);
    }

    /** 一覧の全員の親子の表と、その上での世代の深さ・血縁係数の控え */
    private array $rows;
    private array $depths = [];
    private array $kins = [];
    /** 個体 → 本人と祖先の全員（鍵の集まり） */
    private array $ups = [];
    private function upward(string $id): array
    {
        if (isset($this->ups[$id])) return $this->ups[$id];
        $seen = [];
        for ($next = [$id]; $next;) {
            $k = FamilyLines::key(array_pop($next));
            if (isset($seen[$k])) continue;   // 血統の循環も、ここで止まる
            $seen[$k] = true; array_push($next, ...array_filter($this->rows[$k] ?? [], fn($up) => $up !== null));
        }
        return $this->ups[$id] = $seen;
    }

    /** 一覧の2羽の血縁係数＝その2羽の子の近交係数（番号で指定。同じ個体なら自分自身との値）。途中の値は使い回す */
    public function inbreedingOf(string $sire, string $dam): float
    {
        // 共通の祖先の無い2羽は、途中の値（祖先どうしの全部の組。どれも 0）を控えずに答える: 控えると、祖先を全部書いた個体が200羽でメモリが足りなくなる
        if (!array_intersect_key($this->upward($sire), $this->upward($dam))) return 0.0;
        // 祖先に輪のある2羽は、途中の値を使い回さない: 輪を打ち切った仮の値が控えに残り、先にどの組を聞いたかで答えが変わった（その組は validate が断る）
        if ($this->looped($this->rows, $sire, true) || $this->looped($this->rows, $dam, true)) { $depth = []; $kin = []; return $this->kinship($this->rows, $depth, $kin, $sire, $dam); }
        return $this->kinship($this->rows, $this->depths, $this->kins, $sire, $dam);
    }

    /** 一覧の個体の祖先のどこかに、輪があるか（その個体の入る組は、validate がどれも断る。計画は、その個体を1羽でも名指さない） */
    public function inLoop(string $id): bool { return $this->looped($this->rows, $id, true); }

    /** @var array<string, int> 一覧の表の上で、輪をたどった印（loopAt の $state。1: 上に輪がある、2: 輪は無い） */
    private array $loops = [];

    /** 表の上で、$id かその祖先に、自分が自分の祖先になっている個体（血統の輪）が居るか。あり得ない記録なので、近交係数は決まらない */
    private function looped(array $table, string $id, bool $own): bool
    {
        // $own: 表が一覧と同じ（twoBirds が言う）。印を使い回す。ここで表の全行は比べない（500 羽の計画で、組ごとに全行を比べて時間切れになった）
        $state = [];
        if ($own) return $this->loopAt($table, FamilyLines::key($id), $this->loops);
        return $this->loopAt($table, FamilyLines::key($id), $state);
    }

    /**
     * looped の中身: $k から親をたどる。$state は 1: たどっている途中か、上に輪がある、2: 輪は無い。
     * 自分を参照で持つ関数にしない: 表の写しを抱えたまま片づかず、組を1つ確かめるたびに写しが1枚残って、手書きの祖先の多い 350 羽の計画が 128MB を使い切った
     */
    private function loopAt(array $table, string $k, array &$state): bool
    {
        if (isset($state[$k])) return $state[$k] === 1;
        $state[$k] = 1;
        foreach ($table[$k] ?? [] as $p) if ($p !== null && $this->loopAt($table, FamilyLines::key($p), $state)) return true;
        $state[$k] = 2;
        return false;
    }

    /** 説明に出す血縁の例: 名前 → [個体 → [父, 母]]。組は a と b。近交係数と重さは、登録の個体と同じ計算で出す */
    private const KIN_EXAMPLES = [
        'parent_child' => ['b' => ['a', 'q']],
        'full_siblings' => ['a' => ['p', 'q'], 'b' => ['p', 'q']],
        'half_siblings' => ['a' => ['p', 'q'], 'b' => ['p', 'r']],
        'grandparent' => ['c' => ['a', 'q'], 'b' => ['c', 'r']],
        'uncle' => ['a' => ['p', 'q'], 'c' => ['p', 'q'], 'b' => ['c', 'r']],
        'cousins' => ['c' => ['p', 'q'], 'e' => ['p', 'q'], 'a' => ['c', 'r'], 'b' => ['e', 's']],
        'unrelated' => [],
    ];

    /** 血縁の例の、子の近交係数 */
    private static function kinExampleF(string $name): float
    {
        $birds = [];
        foreach (self::KIN_EXAMPLES[$name] as $id => [$sire, $dam]) $birds[] = ['id' => $id, 'pedigree' => ['sire' => $sire, 'dam' => $dam]];
        return (new self($birds))->inbreedingOf('a', 'b');
    }

    /** 血縁の例の事実 [例 => ['f' => 子の近交係数, 'level' => 重さの符号]] */
    public static function kinFacts(): array
    {
        return array_map(fn($kin) => ['f' => $f = self::kinExampleF($kin), 'level' => self::kinLevel($f) ?? AgapornisLoci::SEVERITIES[0]], array_combine(array_keys(self::KIN_EXAMPLES), array_keys(self::KIN_EXAMPLES)));
    }

    /** 重さの段 → その段に当たる血縁の例の名前（画面では辞書の kin_〈例〉） */
    public static function kinLevels(): array
    {
        $out = array_fill_keys(array_keys(AgapornisLoci::HEALTH_RULES['inbreeding']), []);
        foreach (self::kinFacts() as $kin => $row) if (isset($out[$row['level']])) $out[$row['level']][] = $kin;
        return $out;
    }

    /** 計画で認めない近さの血縁の例 [例 => 子の近交係数]（説明の一覧） */
    public static function kinBarred(): array
    {
        return array_filter(array_map(fn($row) => $row['f'], self::kinFacts()), [self::class, 'tooClose']);
    }

    /**
     * 2羽を交配したときの、次の子の近交係数。1羽は、居る個体 [番号] か、まだ居ない子 [父の番号, 母の番号]（親だけで決まるので、親の血縁係数の平均）。
     * 同じ組を2度渡せば、全兄弟どうしの交配
     */
    public function offspringInbreeding(array $pair1, array $pair2): float
    {
        $sum = 0.0;
        foreach ($pair1 as $a) foreach ($pair2 as $b) $sum += $this->inbreedingOf($a, $b);
        return $sum / (count($pair1) * count($pair2));
    }

    /** 親子の表の上での、2羽の血縁係数。$depthMemo・$kinMemo は途中の値の控え */
    private function kinship(array $table, array &$depthMemo, array &$kinMemo, string $one, string $other): float
    {
        // 世代の深さ（始祖 0）。血統の循環は 0 で打ち切る
        $seen = [];
        $depth = function (string $id) use (&$depth, &$seen, &$depthMemo, $table): int {
            $k = FamilyLines::key($id);
            if (isset($depthMemo[$k])) return $depthMemo[$k];
            if (isset($seen[$k])) return 0;
            $seen[$k] = true;
            $d = isset($table[$k]) ? 1 + max(array_map(fn($p) => $p === null ? -1 : $depth($p), $table[$k])) : 0;
            unset($seen[$k]);
            return $depthMemo[$k] = $d;
        };
        $kin = function (?string $a, ?string $b) use (&$kin, $depth, &$kinMemo, $table): float {
            if ($a === null || $b === null) return 0.0;
            [$k, $l] = strcmp($a, $b) < 0 ? [FamilyLines::key($a), FamilyLines::key($b)] : [FamilyLines::key($b), FamilyLines::key($a)];
            if (isset($kinMemo[$k][$l])) return $kinMemo[$k][$l];
            $kinMemo[$k][$l] = 0.0;
            // 深い側（もう一方の祖先ではあり得ない側）を親へ展開する
            [$x, $y] = $depth($a) >= $depth($b) ? [$a, $b] : [$b, $a];
            [$s, $d] = $table[FamilyLines::key($x)] ?? [null, null];
            return $kinMemo[$k][$l] = $a === $b ? 0.5 * (1 + $kin($s, $d)) : 0.5 * ($kin($s, $y) + $kin($d, $y));
        };
        $value = $kin($one, $other);
        $kin = $depth = null;   // 自分を参照する関数は、放すまで表ごとメモリに残る
        return $value;
    }

    /** 近交係数の段階（HEALTH_RULES の区切りに届いた中で、いちばん重いもの）。どの段階にも届かなければ null */
    public static function kinLevel(float $f): ?string
    {
        $reached = array_keys(array_filter(AgapornisLoci::HEALTH_RULES['inbreeding'], fn($limit) => $f >= $limit));
        return array_values(array_intersect(array_reverse(AgapornisLoci::SEVERITIES), $reached))[0] ?? null;
    }
    /** 計画での、近さの重さ。計画で認めない近さは、組ませない重さ。どの段階にも届かなければ null */
    private static function planKin(float $f): ?string
    {
        return self::tooClose($f) ? AgapornisLoci::barred() : self::kinLevel($f);
    }

    /** 計画では認めない近さか */
    public static function tooClose(float $f): bool
    {
        return ($level = self::kinLevel($f)) !== null && AgapornisLoci::weightOf($level) >= AgapornisLoci::weightOf(AgapornisLoci::HEALTH_RULES['planLimit']);
    }

    /**
     * 交配してよいか。
     * @param bool $plan 計画（true）では、近い組も矛盾する組も認めない（refuse）。事実の記録（false）は、起きた交配を書く所なので、確かめてから記録できる（confirm）
     * @return array ['stop' => refuse（組ませない）|confirm（確かめてから記録できる）|null, 'type' => 断りの見出し（辞書の block_*）|null, 'rule' => 理由の符号|null, 'severity' => その重さ（近さなら健康の評価と同じ段）|null]。stop が無くて rule があれば警告
     */
    public function validate(array $sire, array $dam, bool $plan, ?float $f = null): array
    {
        $no = fn(string $type, string $rule, ?string $level = null) => ['stop' => $plan ? 'refuse' : 'confirm', 'type' => $type, 'rule' => $rule, 'severity' => $level ?? AgapornisLoci::barred()];
        $s = GeneticsCalculator::birdId($sire['id'] ?? null); $d = GeneticsCalculator::birdId($dam['id'] ?? null);
        // 番号の無い個体どうしを「同じ個体」とは読まない。性別より先に見る（1羽を両側に置くと、どちらかの性別は必ず違う）
        if ($s !== null && $s === $d) return $no('fact', 'same_bird');
        if (($sire['sex'] ?? null) !== 'male') return $no('fact', 'sex_male');
        if (($dam['sex'] ?? null) !== 'female') return $no('fact', 'sex_female');
        // 矛盾は、血統の記録が輪になっているとき: 互いが互いの祖先の2羽と、祖先のどこかに輪のある個体（以前は、互いの祖先のときだけ断り、ほかの輪は、聞く順で変わる近交係数で判定した）。
        // 一方だけが他方の祖先（父 × 娘・祖父 × 孫）は、近交係数で判定する
        [$table, $one, $other, $own] = $this->twoBirds($sire, $dam);
        if ($this->looped($table, $one, $own) || $this->looped($table, $other, $own)) return $no('fact', 'pedigree_conflict');
        // 親子・全兄弟は、近交係数が必ず critical 以上になる
        $f ??= $this->inbreeding($sire, $dam);
        if (self::kinLevel($f) === AgapornisLoci::barred()) return $no('absolute', 'danger');
        if (self::tooClose($f)) return ($plan ? [] : ['stop' => null, 'type' => null]) + $no('ethics', 'warning', self::kinLevel($f));
        return ['stop' => null, 'type' => null, 'rule' => null, 'severity' => null];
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
        $genotype = self::recorded($bird); $unknown = GeneticsCalculator::unknownLoci($genotype);
        $seen = $unknown ? self::seenLoci($bird, $sex) : [];
        $all = array_keys(AgapornisLoci::LOCI);
        return AgapornisLoci::overlay($sex, array_map(fn($l) => in_array($l, $unknown, true) ? ($seen[$l] ?? null) : GeneticsCalculator::recordLocusGenotype($genotype, $l, $sex), array_combine($all, $all)));
    }

    /** 記録の遺伝子型の表。無ければ空 */
    private static function recorded(array $bird): array
    {
        return is_array($bird['genotype'] ?? null) ? $bird['genotype'] : [];
    }

    private static function sexOf(array $bird): string
    {
        return GeneticsCalculator::sexToRead(self::recorded($bird), $bird['sex'] ?? null);
    }

    /** 羽色から読める座位 [座位 => 遺伝子型]（見た目から1つに確定するもの、無ければ羽色の名前の遺伝子型） */
    private static function seenLoci(array $bird, string $sex): array
    {
        $colour = is_string($bird['observed']['baseColor'] ?? null) ? $bird['observed']['baseColor'] : '';
        return self::sureLoci($bird, $sex) + (AgapornisLoci::genotypeData()['byColor'][$colour][$sex] ?? []);
    }

    /** 見た目から遺伝子型が1つに確定する座位（standing が sure。見た目に出ない個体がありうる座位は入れない）と、紛れる2座位の片方の記録で決まるもう片方 [座位 => 遺伝子型] */
    public static function sureLoci(array $bird, string $sex): array
    {
        $look = GeneticsCalculator::lookOf(self::recorded($bird), is_array($bird['observed'] ?? null) ? $bird['observed'] : []);
        return AgapornisLoci::settledLoci($look, GeneticsCalculator::recordedLoci(self::recorded($bird), $sex))
            + array_map(fn($l) => $l['genotype'], array_filter(GenotypeEstimator::reading($look, $sex), fn($l) => $l['standing'] === 'sure'));
    }

    /**
     * 健康の規則に関わる、個体ごとの性質 ['gen' => 近親の世代数, 'lineages' => [系統 => 持つか], 'doubleFactor' => bool, 'splits' => スプリットの座位の数, 'series' => 系列の座位の遺伝子型]。
     * 多くの組を評価するとき（繁殖計画）は、個体ごとに1度だけ求める
     */
    private static function healthTraits(array $bird): array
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
        $gen = $bird['inbreedingGen'] ?? 0;
        if (!is_int($gen) || $gen < 0 || $gen > AgapornisLoci::MAX_INBREEDING_GEN) throw new InvalidArgumentException('inbreedingGen');   // 丸めない: 書いた値と違う世代数で評価しない
        return self::traitsOf(array_map(fn($value) => [$value], $g), $lineages, $gen, $g[AgapornisLoci::SERIES_LOCUS]);
    }

    /** 評価が読む性質。$open は座位ごとの、ありうる遺伝子型の一覧で、そのどれでも当てはまる性質だけを持つ。パーブルーが1つに決まらなければ $series */
    public static function traitsOf(array $open, array $lineages, int $gen, string $series): array
    {
        $loci = AgapornisLoci::genotypeData()['loci']; $double = AgapornisLoci::HEALTH_RULES['doubleFactor']['locus'];
        $always = fn(string $locus, callable $test): bool => !array_filter($open[$locus], fn($g) => !$test((string)$g));
        $seen = array_unique($open[AgapornisLoci::SERIES_LOCUS]);
        return ['gen' => $gen, 'lineages' => $lineages, 'series' => count($seen) === 1 ? (string)reset($seen) : $series,
            'doubleFactor' => $always($double, fn(string $g): bool => AgapornisLoci::isDoubleFactor($double, $g)),
            'splits' => count(array_filter(array_keys($open), fn($l) => $always($l, fn(string $g): bool => $loci[$l]['genotypes'][$g]['mutant'] && !$loci[$l]['genotypes'][$g]['expressed'])))];
    }

    /** 「不明」の座位に、家族の記録からありうる遺伝子型（$canOf を渡せば、その答え）を見て、当てはまる系統とダブルファクター。$sure なら、どの遺伝子型でも当てはまるものだけ ['lineages' => [系統 => true], 'doubleFactor' => bool] */
    private function openTraits(array $bird, bool $sure, ?callable $canOf = null): array
    {
        $rules = AgapornisLoci::HEALTH_RULES;
        $out = ['lineages' => [], 'doubleFactor' => false];
        $asked = array_flip([$rules['doubleFactor']['locus'], ...array_merge(...array_map(fn($rule) => array_keys($rule['genes']), array_values($rules['lineages'])))]);   // 規則の使う座位だけを読む
        foreach (array_filter(GeneticsCalculator::unknownLoci(self::recorded($bird)), fn($l) => isset($asked[$l])) as $l) {   // 見た目で決まる座位は、ありうる遺伝子型（can）が1つになる
            $can = $canOf === null ? $this->line->can($bird, $l) : $canOf($l);
            $info = AgapornisLoci::genotypeData()['loci'][$l]['genotypes'];
            $holds = fn(callable $test): bool => count(array_filter($can, $test)) >= ($sure ? count($can) : 1);
            foreach ($rules['lineages'] as $key => $rule) if (isset($rule['genes'][$l]) && $holds(fn($g) => (bool)array_intersect($info[$g]['mutant'], $rule['genes'][$l]))) $out['lineages'][$key] = true;
            if ($l === $rules['doubleFactor']['locus'] && $holds(fn($g) => AgapornisLoci::isDoubleFactor($l, $g))) $out['doubleFactor'] = true;
        }
        return $out;
    }

    /** 「不明」の座位に変異があったときにだけ当てはまる、健康の注意（judge の項目） */
    public function healthIfUnknown(array $sire, array $dam, float $f): array
    {
        return self::addedItems([$this->traits($sire), $this->traits($dam)], [$this->mostTraits($sire), $this->mostTraits($dam)], $f);
    }

    /** 2羽の traits が $now から $most になると増える、健康の注意（judge の項目） */
    public static function addedItems(array $now, array $most, float $f): array
    {
        $name = fn(array $x): string => $x['rule'] . '|' . ($x['lineage'] ?? '');
        $known = array_map($name, self::judge($now[0], $now[1], $f)['items']);
        return array_values(array_filter(self::judge($most[0], $most[1], $f)['items'], fn($x) => !in_array($name($x), $known, true)));
    }

    /** traits に、「不明」の座位にありうる変異も持つとみなしたものを足す */
    public function mostTraits(array $bird): array
    {
        $bird = $this->line->complete($bird);
        $t = $this->traits($bird);
        $open = $this->openTraits($bird, false);
        $own = $open['lineages'] + $t['lineages'];
        // 隠れた変異の数（manySplits）も、「不明」の座位に、家族の記録と両立する隠れた変異があれば、持つとみなして数える
        // （家族から1つに決まる座位は、complete が「不明」から外している。見た目から1つに決まる値は、隠れた変異ではない）
        $hidden = self::mayHide(GeneticsCalculator::unknownLoci(self::recorded($bird)), fn(string $l): array => $this->line->can($bird, $l));
        return ['lineages' => $own, 'doubleFactor' => $t['doubleFactor'] || $open['doubleFactor'], 'splits' => $t['splits'] + $hidden, 'runs' => $this->runsFor($bird, $own)] + $t;   // 持つとみなした系統の、続けがけの世代数も数え直す
    }

    /**
     * $loci のうち、ありうる遺伝子型（$canOf の答え）に、隠れた変異（スプリット）のあるものがある座位の数: 「不明」しだいで増える、隠れた変異の数。
     * $sureOf: traits が数えるときに読んだ遺伝子型（まだ居ない子）。そのどれもが隠れた変異の座位は、traits がもう数えているので、数えない
     * （以前は $canOf の答えで「もう数えたか」を見ていて、親の「不明」を広げると発現する子も出る座位を、2度数えた）
     */
    private static function mayHide(array $loci, callable $canOf, ?callable $sureOf = null): int
    {
        $info = AgapornisLoci::genotypeData()['loci'];
        $hidden = fn(string $l, array $can): array => array_filter($can, fn($g) => $info[$l]['genotypes'][$g]['mutant'] && !$info[$l]['genotypes'][$g]['expressed']);
        return count(array_filter($loci, function (string $l) use ($canOf, $sureOf, $hidden): bool {
            if (!$hidden($l, $canOf($l))) return false;
            return $sureOf === null || count($hidden($l, $sure = $sureOf($l))) < count($sure);
        }));
    }

    /**
     * まだ居ない子の traits（$t）に、父 $sire・母 $dam の「不明」の座位しだいで持ちうるものを足す。続けがけの世代数は、父母も「不明」の座位しだいで持つとみなして数える（居る個体の mostTraits は、父母の記録だけから数える）。
     * @param callable $left fn(座位, 子の遺伝子型の一覧): 残す子がとりうるもの。一覧を省くと、$t を数えたときの子（親の「不明」を読んだとおりの子）
     */
    public function mostOfChick(array $t, array $sire, array $dam, string $sex, callable $left): array
    {
        [$s, $d] = [$this->line->complete($sire), $this->line->complete($dam)];
        $unknown = array_values(array_unique(array_merge(GeneticsCalculator::unknownLoci(self::recorded($s)), GeneticsCalculator::unknownLoci(self::recorded($d)))));
        $canOf = function (string $l) use ($s, $d, $sex, $left): array {
            $all = [];
            foreach ($this->line->can($s, $l) as $m) foreach ($this->line->can($d, $l) as $f) $all += GeneticsCalculator::crossTable()[$l][$m][$f][$sex];
            return $left($l, array_map('strval', array_keys(array_filter($all))));
        };
        $open = $this->openTraits(['genotype' => [AgapornisLoci::RECORD_UNKNOWN_LOCI => $unknown]], false, $canOf);
        $own = $open['lineages'] + $t['lineages'];
        return ['lineages' => $own, 'doubleFactor' => $t['doubleFactor'] || $open['doubleFactor'], 'splits' => $t['splits'] + self::mayHide($unknown, $canOf, fn(string $l): array => $left($l)), 'runs' => self::childRuns($this->mostTraits($sire), $this->mostTraits($dam), $own)] + $t;
    }

    /** @var array<string, array> 個体ごとの、系統の続けがけの世代数の控え */
    private array $runs = [];
    /** @var array<string, int> 個体ごとの handGen の控え */
    private array $gens = [];

    /**
     * 同じ系統（INO・パリッド・ファロー）を両親とも持つ組が、この個体まで何世代続いたか [系統 => 世代数]。両親の記録から数える
     * （両親のどちらかがその系統を持たない・どちらの親にも、名前のほかに何の記録も無いなら 0。片方の親だけが分からないときは、この子の記録から必ず持つと決まる系統を数える）。血縁が無くても数える。以前は手で入れた「近親世代数」だけを見ていて、
     * 血縁の無いルチノーどうしを何世代続けても「安全」と出た。
     * 両親に手で入れた世代数（登録に無い先祖の分）も引き継ぐ。以前は引き継がず、上限を超えた系統が、子の代で許可に戻った
     */
    private function runsOf(array $bird): array
    {
        $id = GeneticsCalculator::birdId($bird['id'] ?? null);
        $none = array_fill_keys(array_keys(AgapornisLoci::HEALTH_RULES['lineages']), 0);
        if ($id !== null) {
            if (isset($this->runs[FamilyLines::key($id)])) return $this->runs[FamilyLines::key($id)];
            $this->runs[FamilyLines::key($id)] = $none;   // 血統の循環は、ここで打ち切る
        }
        if ($id !== null && !array_filter($this->line->named(array_diff_key($this->upward($id), [FamilyLines::key($id) => true])), [$this->line, 'tells'])) return $none;   // どの祖先も名前だけ: 数えるものが無い
        $out = $this->runsFor($bird, $this->ownTraits($bird)['lineages']);
        if ($id !== null) $this->runs[FamilyLines::key($id)] = $out;
        return $out;
    }

    /** 個体が $own の系統（[系統 => 持つか]）を持つとしたときの、続けがけの世代数 [系統 => 世代数] */
    private function runsFor(array $bird, array $own): array
    {
        $line = $this->line->of($bird); $up = array_map(fn($at) => $this->line->bird($at), $line);
        $traits = fn(string $side): array => isset($up[$side]) ? $this->traits($up[$side]) : $this->unwritten($bird, $side);
        [$s, $d] = [$traits('sire'), $traits('dam')];
        if (!array_filter($up, fn($x) => $x !== null && $this->line->tells($x))) {
            // 父にも母にも自分の記録が無い: その上の記録だけから、どちらかがその系統を必ず持つと決まるときだけ数える（関係の無い祖先の羽色を書いただけでは変わらない）
            $above = array_map(fn($x) => $x === null || !($of = $this->line->of($x)) ? [] : $this->ownTraits(['sex' => $x['sex'] ?? null, 'pedigree' => $of, 'genotype' => []])['lineages'], $up);
            $own = array_filter($own, fn($key) => $s['runs'][$key] > 0 || $d['runs'][$key] > 0 || array_filter(array_column($above, $key)), ARRAY_FILTER_USE_KEY);
        }
        return self::childRuns($s, $d, $own);
    }

    /** 手で入れた近親世代数が父 $s・母 $d のとき、その子は少なくとも何世代目か。どちらかに数が無ければ（続いていなければ）0 */
    public static function nextGen(int $s, int $d): int { return min($s, $d) > 0 ? 1 + max($s, $d) : 0; }

    /** 手で入れた近親世代数。父も母も数が入っている（続いている）なら、その子は、少なくとも次の世代 */
    private function handGen(array $bird): int
    {
        $id = GeneticsCalculator::birdId($bird['id'] ?? null); $own = self::healthTraits($bird)['gen'];
        if ($id !== null) { if (isset($this->gens[FamilyLines::key($id)])) return $this->gens[FamilyLines::key($id)]; $this->gens[FamilyLines::key($id)] = $own; }   // 血統の循環は、ここで打ち切る
        $up = array_filter(array_map(fn($at) => ($x = $this->line->bird($at)) === null ? 0 : $this->handGen($x), $this->line->of($bird)));
        $out = max($own, self::nextGen($up['sire'] ?? 0, $up['dam'] ?? 0));
        if ($id !== null) $this->gens[FamilyLines::key($id)] = $out;
        return $out;
    }

    /** 記録の無い親（書いていないか、名前だけ）の traits: この子の記録から、必ず持つと決まる系統だけを数える */
    private function unwritten(array $bird, string $side): array
    {
        $blank = ['sex' => AgapornisLoci::sexOfPlace($side), 'genotype' => []]; $none = array_fill_keys(array_keys(AgapornisLoci::HEALTH_RULES['lineages']), 0);
        $open = $this->openTraits($blank, true, fn(string $locus): array => $this->line->parentCan($bird, $side, $locus));
        return ['lineages' => $open['lineages'] + array_fill_keys(array_keys($none), false), 'gen' => 0, 'runs' => $none];
    }

    /** 父と母（traits の結果）の子が $own の系統を持つとしたときの、続けがけの世代数 [系統 => 世代数] */
    public static function childRuns(array $s, array $d, array $own): array
    {
        $out = [];
        foreach (array_keys(AgapornisLoci::HEALTH_RULES['lineages']) as $key) {
            $out[$key] = !empty($own[$key]) && $s['lineages'][$key] && $d['lineages'][$key] ? 1 + max($s['runs'][$key] ?? 0, $d['runs'][$key] ?? 0, $s['gen'], $d['gen']) : 0;   // 手で入れた世代数と、血統から数えた世代数の大きいほう
        }
        return $out;
    }

    /** healthTraits に、家族の記録から必ず持つと決まる系統と、血統から数えた続けがけの世代数（runs）を足したもの */
    public function traits(array $bird): array
    {
        return $this->ownTraits($bird) + ['runs' => $this->runsOf($bird)];
    }

    /** 家族の記録から決まることも入れた healthTraits */
    private function ownTraits(array $bird): array
    {
        $bird = $this->line->complete($bird);
        $t = self::healthTraits($bird); $open = $this->openTraits($bird, true);
        return ['lineages' => $open['lineages'] + $t['lineages'], 'doubleFactor' => $t['doubleFactor'] || $open['doubleFactor'], 'gen' => $this->handGen($bird)] + $t;
    }

    /**
     * 健康の規則（AgapornisLoci::HEALTH_RULES）で組を評価する。引数は、父と母の traits の結果と、近交係数
     * @return array ['canBreed', 'riskLevel' => SEVERITIES のうち、当てはまった項目のいちばん重いもの, 'kin' => 近さの重さ, 'items' => 当てはまった項目（重い順。同じ重さなら規則の順）]。
     *               項目は ['rule' => 符号, 'severity' => 重さ] と、文に入れる値（gen・colour・f・male・female）
     */
    public static function judge(array $s, array $d, float $f): array
    {
        $rules = AgapornisLoci::HEALTH_RULES;
        $gen = self::nextGen($s['gen'], $d['gen']);   // 子の記録（handGen）と同じ数え方: 両親とも数を持つ（続いている）ときだけ、次の世代
        $items = [];
        $runs = self::childRuns($s, $d, array_fill_keys(array_keys($rules['lineages']), true));   // 系統を持つ子が生まれたときの世代数
        foreach ($rules['lineages'] as $key => $rule) {
            $run = $runs[$key];
            if ($run < $rule['limit']) continue;
            $item = ['lineage' => $key, 'gen' => $run] + (!empty($rule['calledByColour']) ? ['colour' => self::inoColour($s['series'], $d['series'])] : []);
            $items[] = ($run > $rule['limit'] ? ['rule' => 'lineage_exceeded', 'severity' => $rule['over']] : ['rule' => 'lineage_limit', 'severity' => $rule['at']]) + $item;
        }
        if ($s['doubleFactor'] && $d['doubleFactor']) $items[] = ['rule' => 'double_factor', 'severity' => $rules['doubleFactor']['at'], 'locus' => $rules['doubleFactor']['locus']];
        $kin = self::kinLevel($f);
        if ($kin !== null) $items[] = ['rule' => "f_$kin", 'severity' => $kin, 'f' => $f];
        if (min($s['splits'], $d['splits']) >= $rules['manySplits']['count']) {
            $items[] = ['rule' => 'many_splits', 'severity' => $rules['manySplits']['at'], 'male' => $s['splits'], 'female' => $d['splits']];
        }
        if ($gen >= $rules['general']['limit']) $items[] = ['rule' => 'general_limit', 'severity' => $rules['general']['at'], 'gen' => $gen];
        $byWeight = array_map(fn($level) => array_filter($items, fn($x) => $x['severity'] === $level), array_reverse(AgapornisLoci::SEVERITIES));
        $items = array_merge(...$byWeight);
        $level = $items[0]['severity'] ?? AgapornisLoci::SEVERITIES[0];
        return ['canBreed' => $level !== AgapornisLoci::barred(), 'riskLevel' => $level, 'kin' => self::planKin($f), 'items' => $items];
    }

    /** INO の系統を呼ぶ色（クリーミノ・ルチノーなど）。両親のパーブルーから、表示の優先順で選ぶ */
    private static function inoColour(string $sire, string $dam): string
    {
        $types = array_column(AgapornisLoci::genotypeData()['inoTypes'], 1, 0);
        foreach ($types as $parblue => $colour) if (in_array((string)$parblue, [$sire, $dam], true)) return $colour;
        return $types[AgapornisLoci::wildGenotype(AgapornisLoci::SERIES_LOCUS)] ?? '';
    }

    /** 父も母も記録に無いか（近交係数は、血縁の無い始祖と仮定した値になる） */
    public function unrecorded(array $bird): bool
    {
        return !$this->line->of($bird);
    }

    /** 父か母の、どちらか（か両方）が記録に無いか。無い親には血縁が無いと仮定するので、「確かめた」とは言えない */
    private function parentUnknown(array $bird): bool
    {
        return count(array_filter($this->line->of($bird), fn($id) => !$this->line->isBlank($id))) < count(AgapornisLoci::PARENTS);
    }

    /** 片方の親だけが記録に無いか（両方とも無い個体は unrecorded が言う） */
    public function halfRecorded(array $bird): bool { return $this->parentUnknown($bird) && !$this->unrecorded($bird); }

    /**
     * 2羽とも不明な親のうち、同じ個体かもしれない側（sire / dam）。近交係数は、不明な親どうしを別の個体と仮定するので、同じ個体なら実際はもっと高い。
     * 分かっている祖父母が食い違う側は、同じ個体ではあり得ないので除く。父も母も記録に無い個体が入る組は、unrecorded が血縁の仮定を言うので空
     */
    public function possiblySharedParents(array $a, array $b): array
    {
        if ($this->unrecorded($a) || $this->unrecorded($b)) return [];
        [$table, $one, $other] = $this->twoBirds($a, $b);
        if ($one === $other) return [];
        return array_values(array_filter(AgapornisLoci::PARENTS, fn($side) => $this->sameParentGrand($table, $one, $other, $side) !== null));
    }

    /** 組の2羽の親子の表と、その中での番号。番号の無い個体（手で入力した個体）には仮の番号を付け、ほかのどの個体とも別の個体として扱う */
    private function twoBirds(array $a, array $b): array
    {
        $rows = [FamilyLines::row(['pedigree' => $this->line->of($a)]), FamilyLines::row(['pedigree' => $this->line->of($b)])];
        // 仮の番号は、一覧のどの番号とも、誰かの親の番号とも、組の相手の番号とも、重ならないもの（以前は決まった文字で、同じ文字の番号の個体が居ると、別の鳥を同じ1羽と読んだ。相手の番号は見ておらず、番号「(sire)」の雌と番号の無い雄を、同じ1羽と読んだ）
        $given = [GeneticsCalculator::birdId($a['id'] ?? null), GeneticsCalculator::birdId($b['id'] ?? null)];
        $used = function (string $id) use ($rows, $given): bool {
            if (in_array($id, $given, true) || isset($this->rows[FamilyLines::key($id)])) return true;
            foreach (array_merge($rows, $this->rows) as $up) if (in_array($id, $up, true)) return true;
            return false;
        };
        $a['id'] = $given[0] ?? self::spareId('(sire)', $used);
        $b['id'] = $given[1] ?? self::spareId('(dam)', $used);
        $table = $this->rows;
        foreach ([1 => $b, 0 => $a] as $i => $x) $table[FamilyLines::key($x['id'])] = $rows[$i];
        // 4つめ: 2羽の行が一覧の行のまま（どちらも一覧の個体で、記録も同じ）＝ 表は一覧と同じ
        $own = ($this->rows[FamilyLines::key($a['id'])] ?? null) === $rows[0] && ($this->rows[FamilyLines::key($b['id'])] ?? null) === $rows[1];
        return [$table, $a['id'], $b['id'], $own];
    }

    /** 仮の番号（番号の無い個体・不明な親の枠に付ける）: $used が「もう使っている」と言わなくなるまで、印を足す。仮の番号を作る所は、ここだけ */
    private static function spareId(string $id, callable $used): string
    {
        while ($used($id)) $id .= "'";
        return $id;
    }

    /** 表の上で、$from の祖先に $id が居るか */
    private static function leadsTo(array $table, string $from, string $id): bool
    {
        for ($seen = [], $up = $table[FamilyLines::key($from)] ?? []; $up;) {
            if (($p = array_pop($up)) === null || isset($seen[FamilyLines::key($p)])) continue;
            if ($p === $id) return true;
            $seen[FamilyLines::key($p)] = true;
            array_push($up, ...($table[FamilyLines::key($p)] ?? []));
        }
        return false;
    }

    /** 表の上での $id の親（$i: 0 = 父・1 = 母）。不明（空欄か、名前の分からない祖先）なら null */
    private function knownParent(array $table, ?string $id, int $i): ?string
    {
        $p = $id === null ? null : $table[FamilyLines::key($id)][$i] ?? null;
        return $this->line->isBlank($p) ? null : $p;
    }

    /**
     * 2羽とも不明な $side の親が同じ個体かもしれないとき、その個体の父母のうち分かっているもの [父|null, 母|null]。
     * どちらかの親が分かっている・分かっている祖父母が食い違う・自分の子孫が自分の親になる（同じ個体ではあり得ない）ときは null
     */
    private function sameParentGrand(array $table, string $x, string $y, string $side): ?array
    {
        $i = array_search($side, AgapornisLoci::PARENTS, true);
        if ($this->knownParent($table, $x, $i) !== null || $this->knownParent($table, $y, $i) !== null) return null;
        [$one, $other] = [$table[FamilyLines::key($x)][$i] ?? null, $table[FamilyLines::key($y)][$i] ?? null];
        if ($one !== null && $one === $other) return null;   // 名前は分からないが、同じ1羽だと記録にある: 近交係数が、もう数えている
        $grand = [];
        foreach (AgapornisLoci::PARENTS as $j => $_) {
            [$p, $q] = [$this->knownParent($table, $one, $j), $this->knownParent($table, $other, $j)];
            if ($p !== null && $q !== null && $p !== $q) return null;
            $grand[] = $p ?? $q;
        }
        foreach ($grand as $p) if ($p !== null) foreach ([$x, $y] as $young) if ($p === $young || self::leadsTo($table, $p, $young)) return null;
        return $grand;
    }

    /** sharedAncestorF が試す「この2羽が同じ1羽なら」の上限 */
    private const JOIN_TRIES = 2000;

    /**
     * 先祖の不明な父どうし・不明な母どうしが、（記録と食い違わないかぎり）みな同じ1羽だったときの近交係数。いまの値と健康の区切り（HEALTH_RULES）が変わらなければ null。
     * 以前は両側から1羽ずつの1組だけを同じ1羽と置いていて、「最大」と書いた値より高くなりえた
     * 親の片方だけが分かる先祖を見る。父も母も記録に無い先祖は、どの血統にも必ず居る記録の始まりで、血縁の無い始祖と数える約束なので見ない。
     * 2羽自身の不明な親どうし（possiblySharedParents）と、父母の記録が無い個体（unrecorded）は、別の注意が受け持つので null
     */
    public function sharedAncestorF(array $a, array $b): ?float
    {
        if ($this->possiblySharedParents($a, $b)) return null;
        [$table, $one, $other] = $this->twoBirds($a, $b);
        if ($one === $other) return null;
        $half = function (string $id) use ($table): array {
            $level = [$id]; $out = [];
            for ($g = 0; $g < AgapornisLoci::ANCESTOR_DEPTH; $g++) {   // 本人から、血統欄の最後の世代の子まで
                $next = [];
                foreach ($level as $x) {
                    $row = $table[FamilyLines::key($x)] ?? [null, null];
                    if ($row !== [null, null]) $out[] = $x;
                    foreach ($row as $p) if ($p !== null) $next[] = $p;
                }
                $level = $next;
            }
            return array_unique($out);
        };
        // 2羽の祖先だけの表。不明な親の枠（空欄か、名前の分からない祖先）の全部に、1羽ずつ行を与える: $open は [番号 => 父の側か母の側か]
        $open = []; $near = [];
        foreach ([$one, $other] as $id) for ($up = [$id]; $up;) {
            if (($p = array_pop($up)) === null || isset($near[$k = FamilyLines::key($p)])) continue;
            array_push($up, ...($near[$k] = $table[$k] ?? [null, null]));
        }
        foreach (array_unique([...$half($one), ...$half($other)]) as $x) foreach (array_keys(AgapornisLoci::PARENTS) as $i) {
            if ($this->knownParent($near, $x, $i) !== null) continue;
            // 枠の仮の番号は、2羽の祖先のどの番号とも重ならないもの（$near には、出てくる番号の全部の行がある。以前は決まった文字で、同じ文字の番号の祖先が居ると、その鳥を不明な親の枠として数えた）
            $id = $near[FamilyLines::key($x)][$i] ??= self::spareId("($i $x)", fn(string $id): bool => isset($near[FamilyLines::key($id)]));
            $near[FamilyLines::key($id)] ??= [null, null]; $open[$id] = $i;
        }
        // 父母の分かるものを先に: 分からないものは、どの1羽とも同じでありうる
        uksort($open, fn($a, $b) => count(array_filter($near[FamilyLines::key((string)$b)])) <=> count(array_filter($near[FamilyLines::key((string)$a)])));
        $f = function (array $table) use ($one, $other): float { $depth = []; $kin = []; return $this->kinship($table, $depth, $kin, $one, $other); };
        $now = $most = $f($near); $tries = 0;
        // $a と $b が同じ1羽なら、表の全部がどうなるか。同じ1羽の父は1羽なので、その父どうし・母どうしも同じ1羽になる。記録と食い違うか、自分が自分の祖先になるなら null
        $same = function (array $table, string $a, string $b) use ($open): ?array {
            $pairs = [[$a, $b]]; $now = [];   // $now: まとめた番号 → 残した番号
            while ($pairs) {
                [$a, $b] = array_map(function ($x) use (&$now) { while (isset($now[FamilyLines::key($x)])) $x = $now[FamilyLines::key($x)]; return $x; }, array_pop($pairs));
                if ($a === $b) continue;
                if (!isset($open[$b])) [$a, $b] = [$b, $a];   // 名前の分かるほうを残す
                if (!isset($open[$b])) return null;          // どちらも名前が分かる、別の2羽
                [$keep, $gone] = [$table[FamilyLines::key($a)] ?? [null, null], $table[FamilyLines::key($b)] ?? [null, null]];
                if (!isset($open[$a]) && $keep === [null, null] && $gone !== $keep) return null;   // 父母の記録の無い個体は、血縁の無い始祖と数える
                foreach ($gone as $j => $p) if ($p !== null && $keep[$j] !== null) $pairs[] = [$keep[$j], $p];
                $table[FamilyLines::key($a)] = array_map(fn($p, $q) => $p ?? $q, $keep, $gone);
                unset($table[FamilyLines::key($b)]); $now[FamilyLines::key($b)] = $a;
                foreach ($table as $k => $row) foreach ($row as $j => $p) if ($p === $b) $table[$k][$j] = $a;
            }
            foreach (array_unique($now) as $id) if (isset($table[FamilyLines::key($id)]) && self::leadsTo($table, $id, $id)) return null;
            return $table;
        };
        // 同じ1羽でありうる不明な親を、まとめられるだけまとめる（同じ1羽にして、血縁係数が下がることは無い）。まとめ方が何通りもあれば、全部を試す
        $join = function (array $table, array $left, array $seen) use (&$join, &$most, &$tries, $f, $same, $open) {
            while ($left && !isset($table[FamilyLines::key($left[0])])) array_shift($left);   // もう、ほかとまとめた
            if (!$left) { $most = max($most, $f($table)); return; }
            $id = array_shift($left);
            foreach ($seen as $with) {
                if ($open[$with] !== $open[$id] || !isset($table[FamilyLines::key($with)])) continue;
                if (++$tries > self::JOIN_TRIES) break;
                if (($next = $same($table, $with, $id)) === null) continue;
                $join($next, $left, $seen);
            }
            $join($table, $left, [...$seen, $id]);   // まとめないほうが、あとでほかの枠をまとめられることがある（まとめると、輪になる）
        };
        $join($near, array_map('strval', array_keys($open)), []);
        return self::kinLevel($most) !== self::kinLevel($now) ? $most : null;
    }

    /** 1組の評価をまとめて返す（問いの種類 pair）。clashing は、羽色と遺伝子型の記録が食い違う側、unrecorded は、父母の記録が無い側、halfRecorded は、片方の親だけが不明な側。sharedParents は possiblySharedParents、ancestorF は sharedAncestorF、ifUnknown は healthIfUnknown */
    public function evaluate(array $sire, array $dam, bool $plan): array
    {
        $f = $this->inbreeding($sire, $dam);
        $sides = fn(callable $test) => array_keys(array_filter(['sire' => $sire, 'dam' => $dam], $test));
        $validation = $this->validate($sire, $dam, $plan, $f);
        [$sire, $dam] = [self::sexed($sire, 'male'), self::sexed($dam, 'female')];   // 性別が書かれていない個体の遺伝子型は、組の側の性別で読む
        $out = ['f' => $f, 'validation' => $validation + ['kin' => self::kinLevel($f)], 'health' => self::judge($this->traits($sire), $this->traits($dam), $f),
            'clashing' => $sides([GeneticsCalculator::class, 'recordClashes']), 'unrecorded' => $sides(fn($b) => $this->unrecorded($b)), 'halfRecorded' => $sides(fn($b) => $this->halfRecorded($b)),
            'sharedParents' => $this->possiblySharedParents($sire, $dam), 'ancestorF' => $this->sharedAncestorF($sire, $dam),
            'ifUnknown' => $this->healthIfUnknown($sire, $dam, $f)];
        return $out + ['unsure' => self::unsure($out)];
    }

    /**
     * 評価が、確かめていないことに拠っているか。拠っていれば、代わりに出す見出しの符号と重さ（調べ済みのように「安全」とは言わない）
     * @return array{rule: string, severity: string}|null
     */
    private static function unsure(array $e): ?array
    {
        if ($e['health']['canBreed'] && in_array(AgapornisLoci::barred(), array_column($e['ifUnknown'], 'severity'), true)) return ['rule' => 'unknown_critical', 'severity' => AgapornisLoci::HEALTH_RULES['unsure']['barred']];
        if ($e['health']['riskLevel'] !== AgapornisLoci::SEVERITIES[0]) return null;
        $rule = self::kinUnsure($e) ?? ($e['ifUnknown'] ? 'unknown_loci' : null);
        return $rule === null ? null : ['rule' => $rule, 'severity' => AgapornisLoci::HEALTH_RULES['unsure']['other']];
    }

    /** 血縁を確かめきれていない理由の符号。確かめてあれば null（sharedParents は、2羽とも halfRecorded のときにだけ出る）。近交係数を「確かめた」と見せてよいかは、どの画面・計画もこれに聞く */
    public static function kinUnsure(array $e): ?string
    {
        if ($e['unrecorded']) return 'no_record';
        return $e['halfRecorded'] || $e['ancestorF'] !== null ? 'parent_unknown' : null;
    }
}

/**
 * BreedingPlan - 登録した個体から、目標の羽色を出す繁殖計画を立てる
 *
 * 1世代で出るなら実際の組を確率の順に、出ないなら「間の世代で何を残すか」とそのための組を返す。
 * 記録の読み方は交配計算と同じ GeneticsCalculator::readRecord、子の分布は同じ交配表（crossTable・linkedCrossTable）。
 * 返すのは個体の番号・符号・数値だけ。文にするのは画面の役目。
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
    private ?array $target = null;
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
    /** 登録の親子の記録から求める相 */
    private KinPhases $phases;

    public function __construct(array $birds, string $targetKey)
    {
        $targetKey = AgapornisLoci::colorKeyFromName($targetKey);
        $target = PathFinder::targets()[$targetKey] ?? null;
        $this->targetKey = $targetKey;
        if ($target === null) return;   // 一覧に無い色: make が断る
        $this->target = $target;
        $this->want = $target['allowed'];
        $this->pairs = new PairEvaluator($birds);
        $phases = $this->phases = new KinPhases($birds);
        foreach ($birds as $b) {
            if (!is_array($b) || ($id = GeneticsCalculator::birdId($b['id'] ?? null)) === null || !empty($b['away'])) continue;   // away: もう居ない個体。血縁と世代数を数えるためだけに受け取る
            if (!in_array($b['sex'] ?? '', AgapornisLoci::SEXES, true)) continue;
            $b['id'] = $id;
            $b['genotype'] = $phases->genotype($id);   // 相は、登録の親子の記録から求めたもの
            if ($b['sex'] === 'male') $this->males[] = ['row' => count($this->males)] + $this->bird($b, 'male'); else $this->females[] = ['row' => count($this->females)] + $this->bird($b, 'female');
        }
    }

    /**
     * 個体を計画に使う形にする。
     * readings: 読み方ごとの [重み, 座位 → 遺伝子型, 連鎖する組 → 染色体の並べ方]
     * named: 「不明」の座位のうち、羽色の名前どおりに変異を持つと読んだもの。assumed: 「不明」で、野生型と仮定したもの
     */
    private function bird(array $b, string $sex): array
    {
        static $calc = null;
        $calc = $calc ?? new GeneticsCalculator();
        $genotype = is_array($b['genotype'] ?? null) ? $b['genotype'] : [];
        $loci = AgapornisLoci::genotypeData()['loci'];
        $unknown = GeneticsCalculator::unknownLoci($genotype);
        $record = GeneticsCalculator::says($genotype, (string)($b['observed']['baseColor'] ?? '')) ? $calc->readRecord(['genotype' => $genotype, 'phenotype' => $b['observed'] ?? []], $sex) : null;
        if ($record === null) {
            // 羽色の無い記録・壊れた記録: 読める座位だけを使い、残りは野生型と仮定したことを結果に添える
            $sureAll = [AgapornisLoci::RECORD_UNKNOWN_LOCI => []];
            $unknown = array_values(array_filter(array_keys($loci), fn($l) => in_array($l, $unknown, true) || GeneticsCalculator::recordLocusGenotype($genotype, $l) === null));
            $record = $calc->readRecord(['genotype' => PairEvaluator::genotypeOf($b) + $sureAll], $sex);
            // 性別と両立しない値（メスの +ino など）が書かれた記録: どの座位も読まない
            if ($record === null) { $unknown = array_keys($loci); $record = $calc->readRecord(['genotype' => array_combine($unknown, array_map(fn($l) => AgapornisLoci::wildGenotype($l, $sex), $unknown)) + $sureAll], $sex); }
        }
        $readings = [];
        foreach ($record['readings'] as [$w, $p, , $g]) $readings[] = [$w, $g, array_intersect_key($p, AgapornisLoci::LINKAGE_GROUPS)];
        $sure = $unknown ? PairEvaluator::sureLoci($b, $sex) : [];
        $unsure = array_values(array_filter($unknown, fn($l) => !isset($sure[$l])));
        $isNamed = fn($l) => (bool)array_filter($readings, fn($r) => !AgapornisLoci::isWild($l, $r[1][$l]));
        return ['id' => $b['id'], 'record' => $b, 'readings' => $readings, 'traits' => $this->pairs->traits($b), 'unrecorded' => $this->pairs->unrecorded($b), 'halfRecorded' => $this->pairs->halfRecorded($b),
            'named' => array_values(array_filter($unsure, $isNamed)), 'assumed' => array_values(array_filter($unsure, fn($l) => !$isNamed($l))),
            'score' => $this->geneScore($readings[0][1]), 'kind' => $this->kinds[serialize($readings)] ??= count($this->kinds),
            'at' => array_map(fn($l) => implode(',', array_unique(array_column(array_column($readings, 1), $l))), array_combine(array_keys($loci), array_keys($loci)))];
    }

    /** 組の確率が拠っている読み方 [assumed, named, averaged => 座位]。averaged: 羽色が2通りに読めて、両方の平均にした座位（named には入れない） */
    private static function basis(array $m, array $f, array $loci): array
    {
        $averaged = fn(array $b, string $l) => count(array_unique(array_map(fn($r) => $r[1][$l], $b['readings']))) > 1;
        $of = fn(callable $test) => array_values(array_filter($loci, fn($l) => $test($m, $l) || $test($f, $l)));
        return ['assumed' => $of(fn($b, $l) => in_array($l, $b['assumed'], true)),
            'named' => $of(fn($b, $l) => in_array($l, $b['named'], true) && !$averaged($b, $l)), 'averaged' => $of($averaged)];
    }

    /** 目標に要る遺伝子をどれだけ持つか（確率も近交係数も同じ組の並びを決めるだけの得点） */
    private function geneScore(array $genotype): int
    {
        $data = AgapornisLoci::genotypeData();
        $score = 0;
        foreach ($this->target['required'] as $locus => $vals) {
            $mutant = fn($g) => $data['loci'][$locus]['genotypes'][$g]['mutant'];
            if (!$mutant($vals[0])) continue;   // 野生型でよい座位は、目標の遺伝子ではない
            // 同じ座位の別のアレル（INO の目標に対するパリッドなど）は数えない
            if (in_array($genotype[$locus], $vals, true)) $score += 100;
            elseif (array_intersect($mutant($genotype[$locus]), array_merge(...array_map($mutant, $vals)))) $score += 50;
        }
        return $score;
    }

    /** 子の性別ごとの値 [性別 => $of(性別)]。息子・娘は、いつもこの鍵で引く（並びの何番目かで決めない） */
    private static function bySex(callable $of): array { return array_combine(AgapornisLoci::SEXES, array_map($of, AgapornisLoci::SEXES)); }

    /** 1座位の交配で、子の遺伝子型が条件を満たす確率 [子の性別 => 確率]。$ok は座位の遺伝子型 → bool */
    private function locusChance(string $locus, string $m, string $f, string $tag, callable $ok): array
    {
        return $this->memo["$tag|$locus|$m|$f"] ??= self::bySex(
            fn($sex) => array_sum(array_filter(GeneticsCalculator::crossTable()[$locus][$m][$f][$sex], $ok, ARRAY_FILTER_USE_KEY)));
    }

    /** 連鎖する組で、子が目標の見た目になる確率 [子の性別 => 確率] */
    private function groupChance(string $group, array $m, array $f): array
    {
        $table = GeneticsCalculator::linkedCrossTable()[$group];
        $mk = GametesGenerator::pairKey($m[0], $m[1]); $fk = GametesGenerator::pairKey($f[0], $f[1]);
        return $this->memo["$group|$mk|$fk"] ??= self::bySex(function ($sex) use ($table, $mk, $fk) {
            $p = 0.0;
            foreach ($table['cross'][$mk][$fk][$sex] as $tuple => $q) {
                foreach (explode($table['sep'], $tuple) as $i => $g) {
                    $vals = $this->want[$table['loci'][$i]] ?? null;
                    if ($vals !== null && !in_array($g, $vals, true)) continue 2;
                }
                $p += $q;
            }
            return $p;
        });
    }

    /** この組の子が目標の羽色になる確率 [平均, 最小, 最大, 相か読み方が決まっていないか]（息子と娘の平均） */
    private function chance(array $m, array $f, bool $together = true): array
    {
        $alone = $this->byKind["chance|{$m['kind']}|{$f['kind']}"] ??= $this->chanceOf($m, $f, []);
        // 目標が出ない組・どの並べ方でも同じ割合の組では、2羽の並べ方の組の重みで答えは変わらない（重い計算を省く）。記録でつながらない組も同じ（上限の数にも入れない）。数えた組が PAIR_TABLES に届いたら、残りの組は1羽ずつの確率で答える
        if (!$together || $alone[0] <= 0 || !$alone[3] || !$this->phases->together($m['id'], $f['id']) || $this->tables++ >= self::PAIR_TABLES || !($both = $this->phases->pair($m['id'], $f['id'], $this->linkedWant()))) return $alone;
        return $this->byKind["chance|{$m['kind']}|{$f['kind']}|" . json_encode($both)] ??= $this->chanceOf($m, $f, $both);
    }

    /** 1つの計画で、2羽の並べ方の組の重みを数える組の上限（全員が血のつながる大きな群れでは、組が数万になる）。確率の高い組から使う */
    private const PAIR_TABLES = 500;
    private int $tables = 0;

    /**
     * 2羽の並べ方の組の重みが何であっても超えない、chance の平均の上限と、どの重みでも目標の子が出るか [上限, 出るか]。
     * 上限は、目標の座位を持つ連鎖の組の全部で、2羽の並べ方を同時に1通りに決めたときの割合の最大（平均は、どの重みでも最大を超えない）: 1羽ずつの並べ方の全部の組の最大（chanceOf の3番目）。
     * （以前は、連鎖の組ごとに出した値の最小を取った。並べ方が1通りしか無い組の値は独立の平均と同じなので、上限がいつも独立の平均まで下がり、
     * 共通の子の記録で2羽の並べ方が相関する組（割合が独立の平均を超える）を、上位の組から落とした）
     */
    private function bounds(array $m, array $f): array
    {
        return $this->byKind["bounds|{$m['kind']}|{$f['kind']}"] ??= [$this->chance($m, $f, false)[2], $this->chance($m, $f, false)[1] > 0];
    }

    /** @return string[] 目標の座位を持つ、連鎖する組 */
    private function linkedWant(): array { return array_keys(array_filter(AgapornisLoci::LINKAGE_GROUPS, fn($cfg) => (bool)array_intersect($cfg['loci'], array_keys($this->want)))); }

    private function chanceOf(array $m, array $f, array $both): array
    {
        $linked = array_merge(...array_values(array_column(AgapornisLoci::LINKAGE_GROUPS, 'loci')));
        $mean = 0.0; $all = [];
        foreach ($m['readings'] as [$mw, $mg, $mo]) {
            foreach ($f['readings'] as [$fw, $fg, $fo]) {
                $cases = [[$mw * $fw, 1.0, 1.0]];
                foreach ($this->want as $locus => $vals) {
                    if (in_array($locus, $linked, true)) continue;
                    ['male' => $a, 'female' => $b] = $this->locusChance($locus, $mg[$locus], $fg[$locus], 'want', fn($g) => in_array($g, $vals, true));
                    $cases[0][1] *= $a; $cases[0][2] *= $b;
                }
                foreach ($this->linkedWant() as $group) {
                    $next = [];
                    foreach ($cases as [$w, $x, $y]) foreach (GeneticsCalculator::wayPairs($mo[$group], $fo[$group], $both[$group] ?? null) as [$h, $k, $joint]) {
                        ['male' => $a, 'female' => $b] = $this->groupChance($group, $h, $k);
                        $next[] = [$w * $joint, $x * $a, $y * $b];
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

    /** 繁殖計画。答えの欄と意味は Api::PLAN の表1つに書く（画面に届くのは、その表にある欄だけ） */
    public function make(): array
    {
        if ($this->target === null) return ['errors' => [AgapornisLoci::colourError($this->targetKey)]];
        $out = ['error' => null, 'males' => count($this->males), 'females' => count($this->females)];
        if (!$this->males || !$this->females) return ['error' => 'need_both_sex'] + $out;
        $chances = $this->anyChance();
        $missing = $this->missing();
        $out += ['oneGeneration' => $chances, 'combinationOnly' => !$chances && !$missing, 'missing' => $missing, 'wanted' => $this->wanted(),
            'mixed' => AgapornisLoci::eumelaninCombination(AgapornisLoci::colours()[$this->targetKey]['genotype']),
            'pairs' => [], 'candidates' => 0, 'blocked' => 0, 'limited' => false, 'relatedness' => null, 'finalF' => null, 'siblingF' => null, 'finalHealth' => null, 'finalParents' => null, 'finalStop' => null, 'mate' => null, 'onlyRelated' => false, 'onlyBarred' => false, 'clashing' => [], 'unrecorded' => [], 'halfRecorded' => [], 'sharedParents' => [], 'ancestorF' => null, 'kinUnsure' => null];
        $noted = function (array $plan): array {
            $records = array_column(array_merge($this->males, $this->females), 'record', 'id'); $pairOf = fn(array $p): array => [$p['male'], $p['female']];
            // 最後の世代の2羽の、それぞれの [手持ちの1羽か、その父と母]。導入が要って相手が決まらないときは、1番目と2番目の組の子
            $ends = $plan['oneGeneration'] ? [] : ($plan['finalParents'] === null ? array_map($pairOf, array_slice($plan['pairs'], 0, 2))
                : array_map(fn($x) => isset($x['bird']) ? [$x['bird']] : $pairOf($plan['pairs'][$x['pair'] - 1]), array_values($plan['finalParents'])));
            $chick = fn(array $of): array => count($of) === 1 ? $records[$of[0]] : ['pedigree' => ['sire' => $of[0], 'dam' => $of[1]]];
            $lastF = count($ends) > 1 ? $this->pairs->sharedAncestorF($chick($ends[0]), $chick($ends[1])) : null;
            $higher = array_filter([...array_map(fn($p) => $this->pairs->sharedAncestorF($records[$p['male']], $records[$p['female']]), $plan['pairs']), $lastF], fn($f) => $f !== null);
            // 近交係数を出した2羽: 出した組と、最後の世代の2羽の側をまたぐ2羽
            $couples = array_map($pairOf, $plan['pairs']);
            if (count($ends) > 1) foreach ($ends[0] as $a) foreach ($ends[1] as $b) if ($a !== $b && !in_array([$b, $a], $couples, true) && !in_array([$a, $b], $couples, true)) $couples[] = [$a, $b];
            $used = array_values(array_unique(array_merge(...$couples)));
            $flock = array_column(array_merge($this->males, $this->females), null, 'id');
            foreach ($plan['pairs'] as $i => $p) {
                $checked = $this->pairs->evaluate($records[$p['male']], $records[$p['female']], true);
                $plan['pairs'][$i] += ['kinUnsure' => PairEvaluator::kinUnsure($checked)] + ($plan['oneGeneration'] ? ['optimal' => self::optimal($p, $checked)] : []);
            }
            $plan = array_merge($plan, ['ancestorF' => $higher ? max($higher) : null, 'clashing' => array_values(array_filter($used, fn($id) => GeneticsCalculator::recordClashes($flock[$id]['record']))), 'unrecorded' => array_values(array_column(array_filter($flock, fn($b) => $b['unrecorded'] && in_array($b['id'], $used, true)), 'id')),
                'halfRecorded' => array_values(array_column(array_filter($flock, fn($b) => $b['halfRecorded'] && in_array($b['id'], $used, true)), 'id')),
                'sharedParents' => array_values(array_filter($couples, fn($c) => $this->pairs->possiblySharedParents($records[$c[0]], $records[$c[1]])))]);   // 断りの欄は、組の評価（evaluate）と同じ名前。中身は、側ではなく個体の番号
            // 最後の世代の近交係数を、確かめたものと見せてよいか: その2羽に関わる個体だけで決める（出した組に居るだけの個体では決めない）
            $last = count($ends) > 1 ? ['ancestorF' => $lastF] + array_map(fn($ids) => array_intersect($ids, array_merge(...$ends)), array_intersect_key($plan, ['unrecorded' => 1, 'halfRecorded' => 1])) : $plan;
            return array_merge($plan, ['kinUnsure' => PairEvaluator::kinUnsure($last), 'advice' => $plan['oneGeneration'] || $plan['mate'] !== null ? null : PathFinder::LINEAGE_ADVICE, 'generations' => $plan['oneGeneration'] || $plan['mate'] !== null ? 1 : ($plan['finalStop'] === 'later' ? 3 : 2),
                'atLeast' => !$plan['oneGeneration'] && ($plan['finalStop'] === 'later' || $plan['finalParents'] === null)]);   // 最後の世代の近交係数（まだ居ない個体の組）を、確かめたものと見せてよいか
        };
        if ($chances) {
            $best = $this->topPairs();
            $wed = (bool)array_filter($best['pairs'], fn($p) => $p['health']['canBreed']);   // 交配できる組があるか（交配できる組が先に並ぶ）
            if ($wed) return $noted(array_merge($out, $best));
            // 目標の出る組は、どれも血縁が近すぎるか、健康の規則で交配できない。間に1世代をはさめば、認められる組で出るか
            $middle = $this->middlePairs([]);
            if (!empty($middle['pairs']) && $middle['finalStop'] === null && $middle['finalHealth']['canBreed']) return $noted($middle + ['oneGeneration' => false, 'onlyRelated' => !$best['pairs'], 'onlyBarred' => (bool)$best['pairs']] + $out);
            return $best['pairs'] ? $noted(array_merge($out, $best)) : ['error' => 'target_pairs_too_close'] + $out;
        }
        // いまの組からは出ない。どの組も血縁が近すぎれば、間の世代も作れない（健康の規則で外した組は、blocked に数える）
        if (!$this->anyAllowed()) return ['error' => 'all_pairs_too_close'] + $out;
        // 迎える1羽を手持ちに掛ければ次の世代で出るなら、いまの組どうしを先に掛ける計画は立てない
        $mate = $this->mate($missing);
        return $noted(($mate === null ? $this->middlePairs($missing) : ['mate' => $mate]) + $out);
    }

    /** 計画で認める組か（血縁の判定）。認めるなら近交係数、認めないなら null */
    private function allowedF(array $m, array $f): ?float
    {
        if ($this->pairs->inLoop($m['id']) || $this->pairs->inLoop($f['id'])) return null;   // validate が断る組: 近交係数は数えない（輪のある2羽は控えを使えず、500 羽で時間切れになった）
        $ic = $this->pairs->inbreedingOf($m['id'], $f['id']);
        return $this->pairs->validate($m['record'], $f['record'], true, $ic)['stop'] === null ? $ic : null;
    }

    /** @var array<int, ?float> 組ごとの近交係数（計画で認めない組は null）と、健康の重さ（交配できない組は null）。大きな群れでは組が数万になるので、数だけを並べて持つ */
    private $kin = [];
    /** @var array<int, ?int> */
    private $risk = [];

    /** 組の [近交係数, 健康の重さ]（kin・risk の1組） */
    private function judged(array $m, array $f): array
    {
        $n = $m['row'] * count($this->females) + $f['row'];
        if (!array_key_exists($n, $this->kin)) {
            $this->kin[$n] = $this->allowedF($m, $f);
            $health = $this->kin[$n] === null ? null : PairEvaluator::judge($m['traits'], $f['traits'], $this->kin[$n]);
            $this->risk[$n] = $health && $health['canBreed'] ? AgapornisLoci::weightOf($health['riskLevel']) : null;
        }
        return [$this->kin[$n], $this->risk[$n]];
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

    /** 「最適」と勧めてよい組か: 健康の評価が「安全」と言い切れる組（$checked は PairEvaluator::evaluate の答え）で、確率が仮定に頼らず、目標の子が多い */
    private static function optimal(array $pair, array $checked): bool
    {
        $safe = !$checked['health']['items'] && $checked['unsure'] === null;
        return $safe && !$pair['assumed'] && !$pair['averaged'] && $pair['probability'] >= AgapornisLoci::OPTIMAL_SHARE;
    }

    /** 並べ方・読み方で変わる割合の幅（表示用の [最小, 最大]）。同じ文字になるなら、幅は無い */
    private static function span(float $min, float $max): ?array
    {
        $said = array_map(fn($p) => GeneticsCalculator::displayPercent(100 * $p), [$min, $max]);
        return $said[0] === $said[1] ? null : $said;
    }

    /** 目標の子が出る組の数（candidates）と、その組（pairs）: 交配できる組が先・確率の高い順・健康の注意の軽い順・近交係数の低い順・得点の高い順に並べた先頭 */
    private function topPairs(): array
    {
        $cmp = fn(float $a, float $b) => round($a, 12) <=> round($b, 12);   // 丸め誤差の違いは同じ値とみなす
        $order = fn($a, $b) => ($b['ok'] <=> $a['ok']) ?: $cmp($b['chance'][0], $a['chance'][0])
            ?: ($a['risk'] <=> $b['risk']) ?: $cmp($a['ic'], $b['ic']) ?: ($b['score'] <=> $a['score']) ?: ($a['n'] <=> $b['n']);
        $rows = $likely = []; $candidates = 0; $wide = count($this->females);
        foreach ($this->males as $i => $m) foreach ($this->females as $j => $f) if (($p = $this->chance($m, $f, false)[0]) > 0) $likely[$i * $wide + $j] = $p;
        arsort($likely);   // 1羽ずつの確率の高い組から見る: 先に枠が埋まるほど、上限の低い組の重い計算を省ける
        foreach ($likely as $n => $_) {
            [$i, $j] = [intdiv($n, $wide), $n % $wide]; [$m, $f] = [$this->males[$i], $this->females[$j]];
            [$most, $sure] = $this->bounds($m, $f);
            if ($sure && count($rows) === self::TOP_PAIRS && ($last = end($rows))['ok'] && $cmp($most, $last['chance'][0]) < 0) { $candidates++; continue; }
            $c = $this->chance($m, $f);
            if ($c[0] <= 0) continue;
            $candidates++;
            // 交配できる組で枠が埋まっていて、確率がその最後より低い組は、血縁を調べても入らない
            if (count($rows) === self::TOP_PAIRS && ($last = end($rows))['ok'] && $cmp($c[0], $last['chance'][0]) < 0) continue;
            if (($ic = $this->allowedF($m, $f)) === null) continue;
            $health = PairEvaluator::judge($m['traits'], $f['traits'], $ic);
            self::keepTop($rows, ['n' => $n, 'm' => $i, 'f' => $j, 'chance' => $c, 'ic' => $ic, 'ok' => $health['canBreed'], 'risk' => AgapornisLoci::weightOf($health['riskLevel']),
                'score' => $m['score'] + $f['score']], $order, self::TOP_PAIRS);
        }
        return ['candidates' => $candidates, 'pairs' => array_map(function ($r) {
            [$mean, $min, $max] = $r['chance'];
            $m = $this->males[$r['m']]; $f = $this->females[$r['f']];
            return ['male' => $m['id'], 'female' => $f['id'], 'probability' => $mean, 'percent' => GeneticsCalculator::displayPercent(100 * $mean),
                'range' => self::span($min, $max),
                'f' => $r['ic'], 'health' => PairEvaluator::judge($m['traits'], $f['traits'], $r['ic']), 'ifUnknown' => $this->pairs->healthIfUnknown($m['record'], $f['record'], $r['ic']),
                'phaseOpen' => $this->phaseOpen($m, $f)] + self::basis($m, $f, array_keys($this->want));
        }, $rows)];
    }

    /** 連鎖した座位の変異が、同じ染色体に載っているかが決まっていない親が居るか（居れば、確率は並べ方の平均）。目標ごとに分けず、連鎖する組の全部を見る */
    private function phaseOpen(array $m, array $f): bool
    {
        foreach (array_keys(AgapornisLoci::LINKAGE_GROUPS) as $group) {
            foreach ([$m, $f] as $b) foreach ($b['readings'] as [, , $options]) if (count(array_filter($options[$group], fn($h) => $h[2] > 0)) > 1) return true;
        }
        return false;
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
            $pool = $knownBirds ? array_merge(...array_map(fn($g) => AgapornisLoci::allelesOf($locus, $g), $reads($knownBirds))) : [];
            $within = fn(array $pool) => array_filter($vals, fn($v) => !array_diff(AgapornisLoci::allelesOf($locus, $v), $pool));
            $reachable = $within($pool);
            // 羽色が2通りに読める個体は、どちらの読み方でも持つアレルだけを「持っている」と数える。それでは足りなければ maybe
            $sure = $knownBirds ? array_merge(...array_map(fn($b) => array_values(array_intersect(...array_merge([AgapornisLoci::allelesOf($locus, $b['readings'][0][1][$locus])], array_map(fn($r) => AgapornisLoci::allelesOf($locus, $r[1][$locus]), $b['readings'])))), array_values($knownBirds))) : [];
            // 足りないのは、どの遺伝子型でも要るアレル（グリーンの目標は + が要る。+ と組めば足りる tq・aq は挙げない）。どの目標のどの座位にも、必ずある（php-test が確かめる）
            $sets = array_map(fn($v) => AgapornisLoci::allelesOf($locus, $v), array_values($reachable ?: $vals));
            $must = array_values(array_unique(isset($sets[1]) ? array_intersect(...$sets) : $sets[0]));
            $out[] = ['locus' => $locus, 'status' => $reachable ? 'needs_generation' : (count($knownBirds) < count($birds) ? 'unknown' : 'absent'),
                'alleles' => $reachable ? $must : array_values(array_diff($must, $pool)), 'maybe' => $reachable && !$within($sure)];
        }
        return $out;
    }

    /**
     * 足りない遺伝子（導入か確認が要る座位）が残るとき、目標の遺伝子をそろえた1羽を迎えて掛ければ、1世代で目標の出る手持ちの個体の番号。居なければ null。
     * 迎える1羽はどの遺伝子型でもよいので、座位ごとに見ればよい。「不明」の座位は、どの遺伝子型でもありうる。
     * 迎える1羽が必ず持つ系統の続けがけの上限で、掛けてはいけない個体は選ばない。「不明」を仮定の野生型と読んでも目標の出る個体（迎えて計画し直せば1世代になる。以前は、隠れて持っていれば出る雄を先に挙げた）、
     * 要る座位がどれも分かっている個体、健康の注意の軽い個体の順に選ぶ
     */
    private function mate(array $missing): ?string
    {
        if (!array_diff(array_column($missing, 'status'), ['needs_generation'])) return null;
        $best = null; $rules = AgapornisLoci::HEALTH_RULES['lineages'];
        foreach (array_merge($this->males, $this->females) as $b) {
            if ($this->pairs->inLoop($b['id'])) continue;   // 祖先に輪のある個体は、迎えた相手との組も断られる
            $sex = $b['record']['sex']; $bits = 3; $sure = true; $read = 3; $hitsAt = [];   // $hitsAt: 座位ごと・子の性別ごとの、目標の出る相手の遺伝子型
            foreach ($this->want as $locus => $vals) {
                $at = $seen = 0; $all = AgapornisLoci::canonicalGenotypes($locus);
                foreach (in_array($locus, $b['assumed'], true) ? $all[$sex] : array_column(array_column($b['readings'], 1), $locus) as $g) foreach ($all[AgapornisLoci::otherSex($sex)] as $h) {
                    [$m, $f] = $sex === 'male' ? [$g, $h] : [$h, $g];
                    foreach (array_values($this->locusChance($locus, $m, $f, 'want', fn($x) => in_array($x, $vals, true))) as $i => $p) if ($p > 0) { $at |= 1 << $i; $hitsAt[$locus][$i][] = (string)$h; if (in_array($g, array_column(array_column($b['readings'], 1), $locus), true)) $seen |= 1 << $i; }
                }
                if (!($bits &= $at)) continue 2;
                $read &= $seen;
                if (in_array($locus, $b['assumed'], true)) $sure = false;
            }
            // 目標の出る相手が、必ず持つ系統: 目標の出る性別の子（$bits に残ったもの）の分だけを見る
            // （以前は、目標の出ない性別の子の分も混ぜた: INO を持つ雌とでしか目標が出ない雄を、INO の続けがけの上限に居るのに、導入の相手に名指した）
            $must = array_fill_keys(array_keys($rules), false);
            foreach ($rules as $key => $rule) foreach ($rule['genes'] as $locus => $alleles) {
                $hits = array_merge(...array_values(array_filter($hitsAt[$locus] ?? [], fn($i) => $bits & (1 << $i), ARRAY_FILTER_USE_KEY)) ?: [[]]);
                if ($hits && !array_filter($hits, fn($h) => !array_intersect(AgapornisLoci::allelesOf($locus, $h), $alleles))) $must[$key] = true;
            }
            $new = ['lineages' => $must, 'doubleFactor' => false, 'gen' => 0, 'runs' => array_fill_keys(array_keys($rules), 0), 'splits' => 0] + $b['traits'];
            $health = PairEvaluator::judge($sex === 'male' ? $b['traits'] : $new, $sex === 'male' ? $new : $b['traits'], 0.0);
            $rank = [$read ? 0 : 1, $sure ? 0 : 1, AgapornisLoci::weightOf($health['riskLevel'])];
            if ($health['canBreed'] && ($best === null || $rank < $best[0])) $best = [$rank, $b['id']];
        }
        return $best[1] ?? null;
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
    /** 間の世代の組のうち、目標に着く並びの先頭として取っておく数（出す組 MIDDLE_PAIRS と、1番目の組の候補に必ず入れる組） */
    private const FIRST_TRIES = 6;
    /** 1番目の組の候補として試す、並びの先の組の数（いつも試す。大きな群れで計算を止めないための上限） */
    private const WIDE_TRIES = 100;
    /** 同じ良さの最後の組から、目標の出る割合の高いものを選ぶときに、割合を数える組の上限（大きな群れで計算を止めないため） */
    private const LAST_TRIES = 400;

    /** 組の子がとりうる遺伝子型の、目標の座位 $locus での出方の番号（kids の添字）。出方が同じ組は同じ番号 */
    private function kidsAt(string $locus, array $m, array $f): int
    {
        $key = $locus . '|' . $m['at'][$locus] . '|' . $f['at'][$locus];
        if (isset($this->kidsId[$key])) return $this->kidsId[$key];
        $out = self::bySex(fn($sex) => []);
        foreach ($m['readings'] as $x) foreach ($f['readings'] as $y) {
            $cross = GeneticsCalculator::crossTable()[$locus][$x[1][$locus]][$y[1][$locus]];
            foreach ($out as $sex => $_) $out[$sex] += $cross[$sex];
        }
        return $this->kidsId[$key] = $this->kidId(array_map(function (array $g): array { $k = array_map('strval', array_keys($g)); sort($k); return $k; }, $out));
    }

    /** 1つの座位での出方 [子の性別 => 遺伝子型の一覧] の番号 */
    private function kidId(array $out): int
    {
        $id = array_search($out, $this->kids, true);
        if ($id === false) { $id = count($this->kids); $this->kids[] = $out; }
        return $id;
    }

    /** 組の子がとりうる遺伝子型 [座位 => [子の性別 => 遺伝子型の一覧]] */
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
            foreach ($this->kids[$x]['male'] as $m) foreach ($this->kids[$y]['female'] as $f) {
                foreach ($this->locusChance($locus, $m, $f, 'want', fn($g) => in_array($g, $vals, true)) as $sex => $p) if ($p > 0) $bits |= 1 << (2 * $way + (int)($sex === 'female'));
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
     * $sex（子の性別）を渡すと、その性別の子だけで見る（伴性の座位では、息子にだけ生まれる遺伝子型がある）
     */
    private function keepOf(array $r, array $birds, array $goals, ?string $sex = null): array
    {
        $loci = AgapornisLoci::genotypeData()['loci'];
        $young = $this->youngOf($birds[$r['male']], $birds[$r['female']]);
        // 子の遺伝子型ごとのアレル（雄と雌）
        $kids = fn(string $locus): array => array_map(fn($g) => $loci[$locus]['genotypes'][$g]['alleles'], $sex === null ? array_merge(...array_values($young[$locus])) : $young[$locus][$sex]);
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
            $born = array_unique($sex === null ? array_merge(...array_values($young[$locus])) : $young[$locus][$sex]);
            // 目標が1因子のとき（ダークグリーンなど）は、2因子の子を残すと着かない（2因子どうしからは2因子しか出ない）
            $copies = fn(string $g) => count(array_intersect($loci[$locus]['genotypes'][$g]['alleles'], $k['alleles']));
            if (count($k['alleles']) === 1 && !array_filter($this->want[$locus], fn($v) => $copies($v) !== 1) && array_filter($born, fn($g) => $copies($g) === 2)
                && array_filter($born, fn($g) => $copies($g) === 1)) $k['single'] = true;
            $out[$locus] = $k;
        }
        return array_values($out);
    }

    /**
     * 残すもの（2組で分け終えた、画面に出す carries）に、見た目では選べないもの（lookalike）の印を付ける: 組 $r の子（$sex を渡せばその性別）に、
     * 残す子と同じ見た目の、残さない子が生まれる（隠れた保因。グリーン系ではダークとバイオレットの子も紛れる: violetTwin）
     */
    private function unseen(array $carries, array $r, array $birds, ?string $sex): array
    {
        $info = AgapornisLoci::genotypeData()['loci']; $young = [];
        $of = function (string $locus) use (&$young, $r, $birds, $sex): array {
            if (isset($young[$locus])) return $young[$locus];
            $by = $this->kids[$this->kidsAt($locus, $birds[$r['male']], $birds[$r['female']])];
            return $young[$locus] = array_map('strval', array_unique($sex === null ? array_merge(...array_values($by)) : $by[$sex]));
        };
        $carried = array_column($carries, null, 'locus')[AgapornisLoci::INO_LOCUS] ?? null;   // 残す子が INO の色になりうるか（INO について言った残し方があれば、それにあたる子だけ）
        $ino = (bool)array_filter($of(AgapornisLoci::INO_LOCUS), fn($g) => AgapornisLoci::lociHiddenByIno([AgapornisLoci::INO_LOCUS => $g]) && (!$carried || self::keeps($carried, $g)));
        return array_map(function (array $k) use ($info, $of, $ino): array {
            $looks = [[], []];
            foreach ($of($k['locus']) as $g) $looks[(int)self::keeps($k, $g)][] = $info[$k['locus']]['genotypes'][$g]['phenoForm'] ?? '';
            $same = (bool)array_intersect(...$looks) || ($ino && $looks[0] && $looks[1] && in_array($k['locus'], AgapornisLoci::unreadInIno(), true));   // INO の色には、この座位が見えない
            if (!$same && in_array($k['locus'], AgapornisLoci::LOOKALIKE_LOCI, true)) {
                [$one, $two] = AgapornisLoci::LOOKALIKE_LOCI;
                foreach ($of(AgapornisLoci::SERIES_LOCUS) as $p) foreach ($of(AgapornisLoci::INO_LOCUS) as $i) foreach ($of($one) as $x) foreach ($of($two) as $y) {
                    $chick = [$one => $x, $two => $y]; $twin = AgapornisLoci::violetTwin($chick + [AgapornisLoci::SERIES_LOCUS => $p, AgapornisLoci::INO_LOCUS => $i])[0] ?? null;
                    if ($twin !== null && in_array($twin[$one], $of($one), true) && in_array($twin[$two], $of($two), true) && self::keeps($k, $chick[$k['locus']]) !== self::keeps($k, $twin[$k['locus']])) $same = true;
                }
            }
            return $same ? $k + ['lookalike' => true] : $k;
        }, $carries);
    }

    /** 遺伝子型 $g の子が、残すと書いたもの（keepOf の1つ）にあたるか */
    private static function keeps(array $k, string $g): bool
    {
        $own = AgapornisLoci::allelesOf($k['locus'], $g); $has = array_intersect($k['alleles'], $own);
        return ($k['anyOf'] ? $has !== [] : count($has) === count($k['alleles'])) && (empty($k['single']) || count(array_intersect($own, $k['alleles'])) === 1);
    }

    /**
     * 残すと書いたもの（keepOf の形）を持つ子の割合 [読み方の平均, 最小, 最大, [子の性別 => 割合]]。持つかどうかが子で分かれる座位が2つ以上なら、
     * 連鎖があるので座位ごとの確率を掛けず、出さない（null）
     */
    private function keptChance(array $m, array $f, array $carries): array
    {
        $out = [1.0, 1.0, 1.0, self::bySex(fn($sex) => 1.0)]; $split = 0;
        foreach ($carries as $k) {
            $ok = fn($g) => self::keeps($k, (string)$g);
            $all = []; $by = self::bySex(fn($sex) => 0.0);
            foreach ($m['readings'] as [$mw, $mg]) foreach ($f['readings'] as [$fw, $fg]) {
                $sexes = $this->locusChance($k['locus'], $mg[$k['locus']], $fg[$k['locus']], 'kept' . (int)$k['anyOf'] . (int)!empty($k['single']) . implode(',', $k['alleles']), $ok);
                $all[] = array_sum($sexes) / 2;
                foreach ($by as $i => $_) $by[$i] += $mw * $fw * $sexes[$i];
            }
            if (min($all) > 1 - AgapornisLoci::ROUNDING) continue;
            if ($split++) return [null, 0.0, 0.0, null];
            $out = [array_sum($by) / 2, min($all), max($all), $by];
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
     * 最後の世代の1羽 [[重み, 座位 => [遺伝子型 => 確率], 連鎖する組 => 並べ方の一覧], …]（読み方ごと）: 組 [$m, $f] の、$keep（keepOf の形）のとおりに残した $sex の子か、手持ちの1羽（$f が null）。
     * 残すと書いたものを持たない子は除く。読み方の重みは、そのとおりの子の生まれやすさも掛けたもの
     */
    private function lastBird(array $m, ?array $f, array $keep, string $sex): array
    {
        $key = implode('|', ['last', $m['kind'], $f['kind'] ?? '', $sex, json_encode($keep)]);
        if (isset($this->byKind[$key])) return $this->byKind[$key];
        static $calc = null; $calc = $calc ?? new GeneticsCalculator();
        $groups = $this->linkedWant(); $single = array_diff(array_keys($this->want), ...array_values(array_column(AgapornisLoci::LINKAGE_GROUPS, 'loci')));
        $ok = function (string $locus, string $g) use ($keep): bool { foreach ($keep as $k) if ($k['locus'] === $locus && !self::keeps($k, $g)) return false; return true; };
        $out = [];
        foreach ($m['readings'] as [$mw, $mg, $mo]) foreach ($f['readings'] ?? [[1.0, [], []]] as [$fw, $fg, $fo]) {
            $w = $mw * $fw; $own = $ways = [];
            foreach ($single as $l) {
                $own[$l] = $f === null ? [$mg[$l] => 1.0] : array_filter(GeneticsCalculator::crossTable()[$l][$mg[$l]][$fg[$l]][$sex], fn($g) => $ok($l, (string)$g), ARRAY_FILTER_USE_KEY);
                $w *= $sum = array_sum($own[$l]); if ($w <= 0) continue 2;
                $own[$l] = array_map(fn($p) => $p / $sum, $own[$l]);
            }
            foreach ($groups as $group) {
                $ways[$group] = $f === null ? $mo[$group] : array_values(array_filter($calc->kidWays($group, $mo[$group], $fo[$group], $sex), fn($way) => !array_filter(array_keys($way[3]), fn($l) => !$ok($l, $way[3][$l]))));
                $w *= $sum = array_sum(array_column($ways[$group], 2)); if ($w <= 0) continue 2;
                foreach ($ways[$group] as $i => $way) $ways[$group][$i][2] = $way[2] / $sum;
            }
            $out[] = [$w, $own, $ways];
        }
        return $this->byKind[$key] = $out;
    }

    /** 最後の世代の2羽（lastBird の形。父・母の順）から、目標の子が出る割合（息子と娘の平均） */
    private function lastChance(array $sire, array $dam): float
    {
        $sum = $total = 0.0;
        foreach ($sire as [$mw, $mg, $mo]) foreach ($dam as [$fw, $fg, $fo]) {
            $by = self::bySex(fn($sex) => $mw * $fw); $total += $mw * $fw;
            foreach ($mg as $locus => $m) {
                $at = self::bySex(fn($sex) => 0.0);
                foreach ($m as $g => $p) foreach ($fg[$locus] as $h => $q) foreach ($this->locusChance($locus, (string)$g, (string)$h, 'want', fn($x) => in_array($x, $this->want[$locus], true)) as $sex => $c) $at[$sex] += $p * $q * $c;
                foreach ($by as $sex => $_) $by[$sex] *= $at[$sex];
            }
            foreach ($mo as $group => $m) {
                $at = self::bySex(fn($sex) => 0.0);
                foreach ($m as $h) foreach ($fo[$group] as $k) foreach ($this->groupChance($group, $h, $k) as $sex => $c) $at[$sex] += $h[2] * $k[2] * $c;
                foreach ($by as $sex => $_) $by[$sex] *= $at[$sex];
            }
            $sum += array_sum($by) / 2;
        }
        return $total > 0 ? $sum / $total : 0.0;
    }

    /**
     * 最終世代の組（2組の、書いたとおりに残した子どうし）の健康の評価。$a・$b は組（手持ちの個体なら ['bird' => 番号]）、$keep は組ごとの keepOf、
     * $sexes は組ごとの、残す子の性別。carriers は、残すと書いていないのに持つ子が居て、その子だと禁止になる系統（隠れたファローなど）。
     * ifUnknown は、親の「不明」の座位しだいで当てはまる注意（出すと決めた組にだけ求める: $told）
     */
    private function finalHealth(array $a, array $b, array $birds, array $keep, array $sexes, float $f, bool $told = false): array
    {
        $rules = AgapornisLoci::HEALTH_RULES;
        $loci = AgapornisLoci::genotypeData()['loci'];
        $traits = $worse = $may = $most = [];
        foreach ([$a, $b] as $i => $r) {
            if (isset($r['bird'])) { $traits[] = $may[] = $birds[$r['bird']]['traits']; $worse[] = []; if ($told) $most[] = $this->pairs->mostTraits($birds[$r['bird']]['record']); continue; }
            [$m, $d] = [$birds[$r['male']], $birds[$r['female']]];
            $own = $some = [];
            foreach ($rules['lineages'] as $key => $rule) {
                $own[$key] = false;
                foreach ($rule['genes'] as $locus => $alleles) {
                    // 残すと書いたアレルか、どの子も必ず持つアレル
                    foreach ($keep[$i] as $k) if ($k['locus'] === $locus && array_intersect($k['alleles'], $alleles)) $own[$key] = true;
                    // （目標の羽色に出ない座位も見る。INO に隠れるファローも、続けがけに数える）
                    $all = $this->kids[$this->kidsAt($locus, $m, $d)][$sexes[$i]];
                    $with = array_filter($all, fn($g) => (bool)array_intersect($loci[$locus]['genotypes'][$g]['mutant'], $alleles));
                    if ($with && count($with) === count($all)) $own[$key] = true;
                    elseif ($with) $some[$key] = true;
                }
            }
            // 残す子が、必ずその性質か（2因子・見えていない変異・系列）。残すと書いたアレルを持たない子は除いて見る
            $left = function (string $locus, ?array $all = null) use ($m, $d, $sexes, $keep, $i): array {
                $all ??= $this->kids[$this->kidsAt($locus, $m, $d)][$sexes[$i]];
                foreach ($keep[$i] as $k) if ($k['locus'] === $locus) $all = array_filter($all, fn($g) => self::keeps($k, (string)$g)) ?: $all;
                return array_values($all);
            };
            $sure = PairEvaluator::traitsOf(array_combine(array_keys($loci), array_map($left, array_keys($loci))), $own, PairEvaluator::nextGen($m['traits']['gen'], $d['traits']['gen']), $m['traits']['series']);
            $of = fn(array $own) => ['lineages' => $own, 'runs' => PairEvaluator::childRuns($m['traits'], $d['traits'], $own)] + $sure;
            $traits[] = $of($own);
            $worse[] = array_map(fn($key) => $of([$key => true] + $own), array_combine($k = array_keys(array_diff_key($some, array_filter($own))), $k));
            $may[] = $of($some + $own);
            if ($told) $most[] = $this->pairs->mostOfChick($of($some + $own), $m['record'], $d['record'], $sexes[$i], $left);
        }
        $health = PairEvaluator::judge($traits[0], $traits[1], $f); $carriers = [];
        if ($health['canBreed']) foreach ($worse[0] + $worse[1] as $key => $_) {
            if (!PairEvaluator::judge($worse[0][$key] ?? $traits[0], $worse[1][$key] ?? $traits[1], $f)['canBreed']) $carriers[] = $key;
        }
        return $health + ['carriers' => $carriers, 'ifUnknown' => $told ? PairEvaluator::addedItems($may, $most, $f) : []];
    }

    /**
     * 間の世代の組: 子どうしを掛ければ目標が出る組を先に、要る遺伝子を持つ子が出やすい順に並べる。その先の WIDE_TRIES 組を1組目として試し、
     * 1組目と2組目は、最後の組が lastGrade() の並び（計画の中の組で最も重い注意 → 最後の組の近交係数 → 目標の出る割合）で最もよいもの。どの2組でも次の世代では出ないとき（3世代以上かかる）は、要る遺伝子を多くそろえる組。
     * 以前は、最後に目標が出るかを見ずに並べていて、バイオレットアクアどうしの組（グリーンは決して出ない）を何世代でも勧めた
     */
    private function middlePairs(array $missing): array
    {
        $plan = $this->middle($missing, false); $ends = fn(array $p) => !empty($p['pairs']) && $p['finalStop'] === null && $p['finalHealth'] !== null && $p['finalHealth']['canBreed'];
        $told = fn(array $p): array => array_diff_key($p, ['chance' => 1, 'weight' => 1]);   // 並べるための値は、答えに出さない
        // 導入が要るときは、受け持つ組だけ（最後の2羽が決まらないので、比べる並びが無い）
        // （以前は、受け持つ組だけで注意なし・血縁なしで終われるときも比べずに返し、並びの3番目（目標の出る割合）がもっと高い計画を見なかった: 25% の計画を言い、同じ注意・同じ近交係数の 50% があった）
        if (array_diff(array_column($missing, 'status'), ['needs_generation'])) return $told($plan);
        // 受け持たない組（ダークを落とす・パーブルーを隠すだけの組）も入れた計画と比べ、並びの先のほうにする（同じなら、受け持つ組だけの計画）
        if (!$ends($wide = $this->middle($missing, true))) return $told($plan);
        return $told($ends($plan) && self::lastGrade($plan) <= self::lastGrade($wide) ? $plan : $wide);
    }

    /**
     * 2世代の計画の並び（小さいほうが先）: 計画の注意の重さ（最後の組と、その親を作る組のうち、いちばん重いもの）→ 最後の組の近交係数 → 目標の出る割合の高い順。
     * 計画どうしを比べる所は、どこもこれを使う。1つの計画の中で2組を探す所（middle の $bestOf・$richer・$back）も、同じ順に並べる
     */
    private static function lastGrade(array $plan): array
    {
        return [$plan['weight'], (float)$plan['finalF'], -($plan['chance'] ?? 0.0)];
    }

    /** middlePairs の1回分。$bare: 要る変異を受け持たない組も候補にするか */
    private function middle(array $missing, bool $bare): array
    {
        $raise = array_values(array_filter($missing, fn($m) => $m['status'] === 'needs_generation'));
        // 導入が要る座位しか無いときは、いまの個体どうしで進められる世代が無い
        if (!$raise && $missing) return [];
        // 要る変異は、いまの組から出るものも数える（足りない座位だけを見ると、別の雌が持つ優性の変異を忘れ、目標の決して出ない組を勧める）
        $held = array_column($missing, null, 'locus');
        $goals = array_values(array_filter(array_map(fn($w) => $held[$w['locus']] ?? $w, $this->wanted()), fn($g) => ($g['status'] ?? 'needs_generation') === 'needs_generation'));
        foreach ($raise as $g) if (!in_array($g['locus'], array_column($goals, 'locus'), true)) $goals[] = $g;   // 野生型のアレルが足りない座位
        $goals = array_map(fn($g) => array_diff_key($g, ['status' => 1, 'maybe' => 1]), $goals);   // 足りない理由は、しぼり込みだけに使う（子が持つもの carries には付けない）
        $birds = array_column(array_merge($this->males, $this->females), null, 'id');
        // 導入や記録が要る座位は、いまの個体からは出ないので、目標に着くかの判定から外す
        $loci = array_values(array_diff(array_keys($this->want), array_column(array_filter($missing, fn($m) => $m['status'] !== 'needs_generation'), 'locus')));
        // 子がその座位の要るアレルを1つ以上持つ確率（読み方の平均）
        $carry = function (array $m, array $f, array $goal): float {
            $p = 0.0;
            foreach ($m['readings'] as [$mw, $mg]) foreach ($f['readings'] as [$fw, $fg]) {
                $p += $mw * $fw * array_sum($this->locusChance($goal['locus'], $mg[$goal['locus']], $fg[$goal['locus']], 'carry',
                    fn($g) => (bool)array_intersect(AgapornisLoci::allelesOf($goal['locus'], $g), $goal['alleles']))) / 2;
            }
            return $p;
        };
        // [座位ごとの確率, 出る座位]。同じ答えの組は、同じ配列を使う（大きな群れで、メモリの上限を越えないため）
        $same = [];
        $pool = function (array $m, array $f) use ($carry, $goals, &$same): array {
            $p = array_map(fn($g) => $carry($m, $f, $g), $goals);
            return $same[implode('|', $p)] ??= [$p, array_keys(array_filter($p, fn($x) => $x > 0))];
        };
        $lost = [];   // 外した組: 個体の種類の組 → [組, 数, 要る変異を受け持つか]
        $blocked = 0; $limited = 0;   // 健康の規則と血縁で外した組。$limited は、血縁は足りていて、続けがけの上限で外した組
        // 進められる組を、雄 × 雌の順に1つずつ出す
        $each = function () use ($pool, $goals, $bare, &$blocked, &$limited, &$lost): \Generator {
            foreach ($this->males as $m) {
                foreach ($this->females as $f) {
                    [$chances, $covered] = $this->byKind["carry|{$m['kind']}|{$f['kind']}"] ??= $pool($m, $f);
                    if (!$covered && !$bare) continue;
                    [$ic, $risk] = $this->judged($m, $f);
                    if ($risk === null) { $blocked++; if ($ic !== null) $limited++; $lost["{$m['kind']}|{$f['kind']}"] = [['male' => $m['id'], 'female' => $f['id']], ($lost["{$m['kind']}|{$f['kind']}"][1] ?? 0) + 1, (bool)$covered]; continue; }
                    // 持つかどうかが子で分かれる座位が2つ以上なら、連鎖があるので座位ごとの確率を掛けず、確率を出さない
                    $split = array_values(array_filter($covered, fn($i) => $chances[$i] < 1 - AgapornisLoci::ROUNDING));
                    yield ['risk' => $risk, 'male' => $m['id'], 'female' => $f['id'], 'probability' => !$covered || count($split) > 1 ? null : $chances[$split[0] ?? $covered[0]], 'f' => $ic, 'carries' => $covered];
                }
            }
        };
        $order = fn($a, $b) => (count($b['carries']) <=> count($a['carries'])) ?: (($b['probability'] ?? 0) <=> ($a['probability'] ?? 0)) ?: ($a['risk'] <=> $b['risk']) ?: ($a['f'] <=> $b['f']);   // 1世代の計画（topPairs）と同じく、確率の次に健康の注意の軽い順
        // 子の遺伝子型の出方が同じ組（kinds の1つ）ごとに、並びの先頭を持つ。番号は、座位ごとの出方の番号をつないだもの
        // 出方は個体の種類（kind）の組で決まるので、1度だけ求める。同じ出方は、同じ配列を使う
        $typed = []; $kinds = [];
        $typeOf = function (array $r) use ($birds, $loci, &$typed, &$kinds): array {
            [$m, $f] = [$birds[$r['male']], $birds[$r['female']]];
            if (isset($typed[$m['kind']][$f['kind']])) return $typed[$m['kind']][$f['kind']];
            $out = []; foreach ($loci as $l) $out[$l] = $this->kidsAt($l, $m, $f);
            return $typed[$m['kind']][$f['kind']] = $kinds[implode(',', $out)] ??= $out;
        };
        $types = []; $allowed = 0; $count = []; $holds = [];   // $count: 組の、出方ごとの数（外した組も）。$holds: 要る変異を受け持つ出方か
        foreach ($each() as $r) {
            $allowed++;
            $k = implode(',', $typeOf($r)) . ';';
            $count[$k] = ($count[$k] ?? 0) + 1; $holds[$k] = (bool)$r['carries'];
            if (!isset($types[$k]) || $order($r, $types[$k]) < 0) $types[$k] = $r;
        }
        if (!$types) return ['blocked' => $blocked, 'limited' => $limited > 0 && $limited === $blocked];
        // 手持ちの個体を、その遺伝子型だけを「出方」とする組として扱ったもの [番号 => [出方, 残す子の性別, 出方の番号の並び]]
        $hand = [];
        foreach ($birds as $id => $b) {
            if ($this->pairs->inLoop((string)$id)) continue;   // 祖先に輪のある個体は、どの組も断られる: 最後の組の1羽にしない
            $sex = $b['record']['sex']; $type = [];
            foreach ($loci as $l) { $g = self::bySex(fn($sex) => []); $g[$sex] = array_values(array_unique(array_map(fn($r) => (string)$r[1][$l], $b['readings']))); $type[$l] = $this->kidId($g); }
            $hand[$id] = [$type, AgapornisLoci::otherSex($sex), implode(',', $type)];
        }
        // 目標に合う組の数（1世代の計画 topPairs と同じく、外した組も数える）。その子と掛けて目標の出る相手（ほかの組の子か、手持ちの個体）が居るものだけ。
        // 要る変異を受け持つ組は、次の世代で出る組がほかにあるときだけ外す（導入が要る・3世代以上かかる計画では、どれも次の世代では出ない）
        foreach ($lost as [$r, $n, $holding]) { $k = implode(',', $typeOf($r)) . ';'; $count[$k] = ($count[$k] ?? 0) + $n; $holds[$k] = $holding; }
        $candidates = $allowed + $blocked; $checks = 0; $idle = 0; $ready = false;
        $mates = $count ? array_merge(array_map($typeOf, array_values($types)), array_values(array_column($hand, 0, 2))) : [];
        foreach ($count as $k => $n) {
            $type = array_combine($loci, explode(',', rtrim($k, ';')));
            foreach ($mates as $mate) if (++$checks > self::REACH_CHECKS || $this->reaches($type, $mate)) { $ready = $ready || $holds[$k]; continue 2; }
            if ($holds[$k]) $idle += $n; else $candidates -= $n;
        }
        if ($ready) $candidates -= $idle;
        uasort($types, $order);
        // 目標が出る相手を持つ組を先に並べる。並びの先のものから確かめ、出す数がそろったら、それより後ろは見ない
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
        $keep = fn(array $r): array => $this->keepOf($r, $birds, $goals);
        // $rows に、残すもの（$carries）・そのとおりの子が生まれる割合・健康の評価を添える。$sexes: 最後の組の親を出す組の、残す子の性別（その性別の子で、見た目で選べるかを見る）
        $show = fn(array $rows, array $carries, array $sexes = []) => array_map(function ($r, $carries, $sex) use ($birds) {
            [$m, $d] = [$birds[$r['male']], $birds[$r['female']]];
            [$p, $min, $max, $by] = $this->keptChance($m, $d, $carries);
            return ['carries' => $this->unseen($carries, $r, $birds, $sex), 'probability' => $p, 'percent' => $p === null ? null : GeneticsCalculator::displayPercent(100 * $p),
                // 息子と娘で割合が違うとき（伴性の座位）は、性別ごとの割合も出す
                'sexPercent' => $by !== null && max($by) - min($by) > AgapornisLoci::ROUNDING ? array_map(fn($x) => GeneticsCalculator::displayPercent(100 * $x), $by) : null,
                'range' => self::span($min, $max),
                'health' => PairEvaluator::judge($m['traits'], $d['traits'], $r['f']), 'ifUnknown' => $this->pairs->healthIfUnknown($m['record'], $d['record'], $r['f'])]
                + self::basis($m, $d, array_column($carries, 'locus')) + $r;
        }, $rows, $carries, array_pad($sexes, count($rows), null));
        $ids = fn(array $r) => [$r['male'], $r['female']];
        $needsNew = (bool)array_diff(array_column($missing, 'status'), ['needs_generation']);   // 導入するか、記録を確かめる座位が残る
        // 組が1つだけなら、その組の子どうし（全兄弟）。最後の2羽が決まらないうちは、近交係数を出さない
        $sibling = fn(array $r) => $needsNew ? null : $this->pairs->offspringInbreeding($ids($r), $ids($r));
        // 最終の組の、組ごとの残す子の性別（1番目の組の息子 × 2番目の組の娘で出るなら [male, female]、逆でしか出ないなら [female, male]）と、その子に残すもの
        // どちらの向きでも出るなら、$turns に決めた向き（$turn）。決めていなければ息子 × 娘
        $turns = []; $couple = fn(array $a, array $b) => implode('|', [...$ids($a), ...$ids($b)]);
        $kept = function (array $a, array $b, ?string $first = null) use ($typeOf, $birds, $goals, $couple, &$turns): array {
            $bits = $this->reaches($typeOf($a), $typeOf($b));
            $first = $first ?? $turns[$couple($a, $b)] ?? ($bits && !($bits & 3) ? 'female' : 'male'); $sexes = [$first, AgapornisLoci::otherSex($first)];
            return [$this->shareAlleles($this->keepOf($a, $birds, $goals, $sexes[0]), $this->keepOf($b, $birds, $goals, $sexes[1])), $sexes];
        };
        $final = fn(array $a, array $b, ?float $f, bool $told = false) => $f === null ? null : $this->finalHealth($a, $b, $birds, ...[...$kept($a, $b), $f, $told]);
        // 計画の注意の重さ: 最後の組と、その親を作る組のうち、いちばん重いもの。最後の組は、これの軽い順・血縁の薄い順・目標の出る割合の高い順に選ぶ（どの探し方も、この並び）
        $heavy = fn(array $health, array ...$rows): int => max(AgapornisLoci::weightOf($health['riskLevel']), ...array_column($rows, 'risk'));
        // 最後の世代の2組の子どうしから目標の出る割合。$first は、1番目の組から残す子の性別
        $chanceOf = function (array $a, array $b, string $first) use ($kept, $birds): float {
            [$keeps, $sexes] = $kept($a, $b, $first); $last = [];
            foreach ([$a, $b] as $i => $r) $last[$sexes[$i]] = $this->lastBird($birds[$r['male']], $birds[$r['female']], $keeps[$i], $sexes[$i]);
            return $this->lastChance($last['male'], $last['female']);
        };
        // 2組の子どうしで目標が出る、残す子の性別の向き（1番目の組から残す子の性別）
        $turnsOf = function (array $a, array $b) use ($typeOf): array { $bits = $this->reaches($typeOf($a), $typeOf($b)); return array_keys(array_filter(['male' => $bits & 3, 'female' => $bits & 12])); };
        // 選んだ最後の組と、認められるか・健康の注意・血縁が同じ2組目や向きのうち、目標の出る割合がいちばん高いものにする（以前は割合を見ず、半分しか出ない組を勧めた）。$choices: 2組目の候補を1つずつ出す
        $richer = function (array $best, array $firsts, callable $choices) use ($chanceOf, $turnsOf, $kept, $birds, $ids, $order, $couple, $heavy, &$turns): array {
            [, , $weight, $f] = $best['rank']; $chances = []; $top = [];
            $now = $chanceOf($best['first'], $best['second'], $kept($best['first'], $best['second'])[1][0]); $changed = false;
            $kindOf = fn(array $r) => $birds[$r['male']]['kind'] . '|' . $birds[$r['female']]['kind'];
            foreach ($choices() as $r) if (!isset($top[$k = $kindOf($r)]) || $order($r, $top[$k]) < 0) $top[$k] = $r;
            uasort($top, $order);
            foreach (array_slice($top, 0, max(1, intdiv(self::LAST_TRIES, 2 * count($firsts))), true) as $k => $r) foreach ($firsts as $i => $a) foreach ($turnsOf($a, $r) as $first) $chances[$k][] = [$i, $first, $chanceOf($a, $r, $first)];
            foreach ($choices() as $r) foreach ($chances[$kindOf($r)] ?? [] as [$i, $first, $p]) {
                $a = $firsts[$i];
                if ($ids($a) === $ids($r) && $ids($r) !== $ids($best['second'])) continue;   // 組が1つだけのときのほかは、別の2組
                if ($p < $now - AgapornisLoci::ROUNDING || ($p < $now + AgapornisLoci::ROUNDING && !($changed && $order($r, $best['second']) < 0))) continue;
                if (($near = $this->pairs->offspringInbreeding($ids($a), $ids($r))) > $f) continue;
                $health = $this->finalHealth($a, $r, $birds, ...[...$kept($a, $r, $first), $near]);
                if (!$health['canBreed'] || $heavy($health, $a, $r) > $weight) continue;
                $weight = $heavy($health, $a, $r); $f = $near; $now = $p; $changed = true;
                $best = ['rank' => [0, 0, $weight, $f], 'first' => $a, 'second' => $r]; $turns[$couple($a, $r)] = $first;
            }
            return $best + ['chance' => $now];
        };
        // 最終の組: 雄・雌のそれぞれを、何番目の組の、何を持つ子から選ぶか
        $parents = function (array $a, array $b, int $n) use ($kept, $needsNew, $birds): ?array {
            if ($needsNew) return null;   // 導入する個体や、「分からない」座位が決まらないうちは、言えない
            [[$one, $two], $sexes] = $kept($a, $b);
            $out = [['pair' => 1, 'carries' => $this->unseen($one, $a, $birds, $sexes[0])], ['pair' => $n, 'carries' => $this->unseen($two, $b, $birds, $sexes[1])]];
            $out = array_combine($sexes, $out); return self::bySex(fn($sex) => $out[$sex]);
        };
        // この最終の組では終われない理由。later: この組からは、まだ目標が出ない（3世代以上かかる）。related: 計画で認める近交係数を越える（その子を登録して計画し直しても、勧めない組）
        // $chance: この最終の組から目標の出る割合（数えたとき）。reaches は座位ごとに見るので、同じ染色体の座位の組換えが2か所で同時に要る子（0%）を「出る」と言う: 割合が 0 なら、まだ出ない
        // 割合 0 を「出ない」と読めるのは、関わる個体の連鎖する座位が、全部記録済みのときだけ（$exact）。「不明」の座位は、割合では野生型と仮定し、reaches では「持つかもしれない」と読むので、割合 0 でも「出ない」ではない
        $linked = array_merge([], ...array_map(fn($g) => AgapornisLoci::LINKAGE_GROUPS[$g]['loci'], $this->linkedWant()));
        $exact = fn(string ...$ids): bool => !array_filter($ids, fn($id) => array_intersect(array_merge($birds[$id]['assumed'], $birds[$id]['named']), $linked));
        $stop = fn(array $a, array $b, ?float $f, ?float $chance = null): ?string => $needsNew ? null : (!$this->reaches($typeOf($a), $typeOf($b)) || $chance === 0.0 ? 'later' : ($f !== null && PairEvaluator::tooClose($f) ? 'related' : null));
        // 子どうしでは終われないとき: 子を、手持ちの別の個体（親ではない）に掛ければ、認められる組で目標が出るか
        // （以前は子どうししか見ず、手持ちで出せるのに「血縁の無い個体を導入」と言った）
        $nearest = fn(float $f) => AgapornisLoci::weightOf(PairEvaluator::kinLevel($f) ?? AgapornisLoci::SEVERITIES[0]);   // 近さだけで決まる重さ。組の健康の評価は、これより軽くならない
        $back = function () use ($nearest, $heavy, $types, $typeOf, $hand, $birds, $goals, $each, $order, $ids, $show, $keep, $exact): ?array {
            $ends = []; $kinds = array_column($hand, 0, 2); $checks = 0;
            foreach ($types as $k => $top) foreach ($kinds as $type) {
                if (++$checks > self::REACH_CHECKS) break 2;
                if ($this->reaches($typeOf($top), $type)) { $ends[$k] = true; break; }
            }
            $tries = []; $best = null; $counted = 0;
            foreach ($each() as $r) if (isset($ends[implode(',', $typeOf($r)) . ';'])) self::keepTop($tries, $r, $order, self::WIDE_TRIES);
            foreach ($tries as $r) foreach ($hand as $id => [$type, $sex]) {
                if (in_array((string)$id, $ids($r), true) || !$this->reaches($typeOf($r), $type)) continue;
                $f = $this->pairs->offspringInbreeding($ids($r), [(string)$id]);
                if (PairEvaluator::tooClose($f) || ($best && [max($nearest($f), $r['risk']), $f] > array_slice($best['rank'], 0, 2))) continue;
                $carries = $this->shareAlleles($this->keepOf($r, $birds, $goals, $sex), $this->heldBy($birds[$id]))[0];
                // 目標の出る割合。数える上限を越えたら、健康の注意と血縁だけで比べる
                $last = [$sex => $this->byKind[$key = "ends|{$birds[$r['male']]['kind']}|{$birds[$r['female']]['kind']}|{$birds[$id]['kind']}"] ?? null];
                if ($last[$sex] === null && $counted++ < self::LAST_TRIES) {
                    $last = [$sex => $this->lastBird($birds[$r['male']], $birds[$r['female']], $carries, $sex), AgapornisLoci::otherSex($sex) => $this->lastBird($birds[$id], null, [], AgapornisLoci::otherSex($sex))];
                    $last[$sex] = $this->byKind[$key] = $this->lastChance($last['male'], $last['female']);
                }
                if ($last[$sex] === 0.0 && $exact($r['male'], $r['female'], (string)$id)) continue;   // 数えた割合が 0: 座位ごとには出ても、同じ染色体の2か所の組換えが同時に要る（出ない）
                $chance = $last[$sex] ?? 0.0;
                if ($best && [max($nearest($f), $r['risk']), $f, -$chance] >= $best['rank']) continue;
                $health = $this->finalHealth($r, ['bird' => (string)$id], $birds, [$carries, []], [$sex], $f);
                $rank = [$heavy($health, $r), $f, -$chance];   // 計画の注意の軽い順、次に血縁の薄い順、目標の出る割合の高い順（2組目の選び方と同じ）
                if ($health['canBreed'] && (!$best || $rank < $best['rank'])) $best = ['rank' => $rank, 'r' => $r, 'id' => (string)$id, 'f' => $f, 'health' => $health, 'sex' => $sex, 'carries' => $carries];
            }
            if (!$best) return null;
            $rest = array_slice(array_values(array_filter($tries, fn($r) => $ids($r) !== $ids($best['r']))), 0, self::MIDDLE_PAIRS - 1);
            $parents = array_combine([$best['sex'], AgapornisLoci::otherSex($best['sex'])], [['pair' => 1, 'carries' => $this->unseen($best['carries'], $best['r'], $birds, $best['sex'])], ['bird' => $best['id'], 'carries' => []]]);
            return ['chance' => -$best['rank'][2], 'weight' => $best['rank'][0], 'finalParents' => self::bySex(fn($sex) => $parents[$sex]), 'finalStop' => null, 'finalF' => $best['f'], 'siblingF' => null, 'finalHealth' => $this->finalHealth($best['r'], ['bird' => $best['id']], $birds, [$best['carries'], []], [$best['sex']], $best['f'], true),
                'pairs' => $show(array_merge([$best['r']], $rest), array_merge([$best['carries']], array_map($keep, $rest)), [$best['sex']]),
                'relatedness' => $best['f'] > 0 ? 'related' : null];   // 残した子と手持ちの個体に血縁があれば、2組の子どうしの計画と同じに知らせる（以前は言わず、画面に血縁の知らせが出なかった）
        };
        $rows = [];
        foreach ($each() as $r) if (!$good || isset($good[implode(',', $typeOf($r)) . ';'])) self::keepTop($rows, $r, $order, $limit);
        $ties = array_values(array_filter($rows, fn($r) => $order($r, $rows[0]) === 0));
        $grade = fn(array $plan) => self::lastGrade($plan);   // 子を手持ちに掛けるほうが、軽い・血縁が薄い・目標が出やすいなら、そちらにする
        $done = fn(array $plan): array => ['candidates' => $candidates] + (!$needsNew && ($plan['finalStop'] !== null || !$plan['finalHealth']['canBreed']) ? ($back() ?? $plan) : (!$needsNew && ($near = $back()) && $grade($near) < $grade(['chance' => ($plan['chance'] ?? 0.0) + AgapornisLoci::ROUNDING] + $plan) ? $near : $plan));
        if ($allowed === 1) {
            $only = $rows[0]; $f = $sibling($only); $chance = null;
            if ($f !== null && $stop($only, $only, $f) === null && ($health = $final($only, $only, $f))['canBreed'])
                $chance = $richer(['rank' => [0, 0, $heavy($health, $only), $f], 'first' => $only, 'second' => $only], [$only], fn() => [$only])['chance'];
            // 行の「残すもの」は、最後の組で使う性別の子に残すもの（息子と娘で同じとき）。以前は、性別を分けずに求め、その性別には生まれない子（ルチノーの父の娘の「INO の +」）を残すと言い、割合も逆の性別で出した
            $both = $needsNew ? [] : $kept($only, $only)[0];
            return $done(['chance' => $chance, 'weight' => isset($health) ? $heavy($health, $only) : null, 'finalParents' => $parents($only, $only, 1), 'pairs' => $show($rows, [$both && $both[0] == $both[1] ? $both[0] : $keep($only)]), 'finalF' => $f, 'siblingF' => [$f], 'finalHealth' => $final($only, $only, $f, true), 'finalStop' => $stop($only, $only, $f, $exact($only['male'], $only['female']) ? $chance : null)]);
        }
        // 2組目: 1組目の子と掛けて目標が出る・健康の規則で禁止にならない・血縁が最も薄い子が生まれる組。同じなら、並びの先のもの。
        // 渡された1組目の候補ごとに2組目を探し、候補ごとの最もよい2組を返す（登録の順で1組目を決めると、最終の近交係数が変わる）
        $bestOf = function (array $ties) use ($each, $typeOf, $good, $order, $ids, $final, $nearest, $heavy): array {
            $tieTypes = array_map($typeOf, $ties); $best = []; $done = count($ties);   // $done: ここから後ろの候補は、もう調べない
            foreach ($each() as $r) {
                $type = $typeOf($r);
                for ($i = 0; $i < $done; $i++) {
                    $first = $ties[$i];
                    $far = $good && !$this->reaches($tieTypes[$i], $type) ? 1 : 0;
                    // 1組目そのものは飛ばす。もう見つけた組より後になると分かっている組は、血縁を調べない
                    if ($ids($r) === $ids($first) || (isset($best[$i]) && ([$far, 0, 0, 0.0] > $best[$i]['rank'] || ([$far, 0, 0, 0.0] == $best[$i]['rank'] && $order($r, $best[$i]['second']) >= 0)))) continue;
                    $f = $this->pairs->offspringInbreeding($ids($first), $ids($r));
                    // 注意と血縁の下限が、もう見つけた組と同じで、並びが後ろの組も、調べない（どの組にも注意の付く群れで、全部の組の健康を調べて、80 羽で 20 秒かかった）
                    $low = [$far, 0, max($nearest($f), $first['risk'], $r['risk']), $f];
                    if (isset($best[$i]) && ($low > $best[$i]['rank'] || ($low == $best[$i]['rank'] && $order($r, $best[$i]['second']) >= 0))) continue;
                    $health = $final($first, $r, $f); $rank = [$far, $health['canBreed'] ? 0 : 1, $heavy($health, $first, $r), $f];
                    if (!isset($best[$i]) || $rank < $best[$i]['rank'] || ($rank == $best[$i]['rank'] && $order($r, $best[$i]['second']) < 0)) $best[$i] = ['rank' => $rank, 'first' => $first, 'second' => $r];
                    if ($best[$i]['rank'] == [0, 0, 0, 0.0]) $done = $i + 1;
                }
            }
            ksort($best);
            return $best;
        };
        $top = fn(array $of) => array_reduce($of, fn($a, $b) => $a === null || $b['rank'] < $a['rank'] ? $b : $a);   // 同じ良さなら、並びの先の1組目
        $ends = fn(array $b) => $b['rank'][0] === 0 && $b['rank'][1] === 0 && !PairEvaluator::tooClose($b['rank'][3]);
        // 1組目は、並びの先の WIDE_TRIES 組のどれでもよい: 最後の組が、認められる・健康の注意が軽い・血縁が薄い順に、いちばん良い2組にする。
        // （以前は、並びが先頭と同じ1組目だけで探し、それで終われるなら、ほかの1組目を見なかった: 血縁のもっと薄い2組があっても、濃いほうを勧めた）
        // 目標に着く並びの先頭の組（$ties）は、必ず候補に入れる: 並びの先の組がどれも着かない群れ（ダーク2因子どうしの組が 100 あるときのダークなしの目標）でも、1組目が決まる
        $more = [];
        foreach ($each() as $r) self::keepTop($more, $r, $order, self::WIDE_TRIES);
        $tried = array_map($ids, $more);
        $wider = $bestOf(array_merge($more, array_values(array_filter($ties, fn($r) => !in_array($ids($r), $tried, true)))));   // 並びの順のまま（$more に無い $ties は、その後ろ）
        // どれでも終われないなら、並びが先頭と同じ1組目の中で、いちばん良いもの
        $best = $ends($found = $top($wider)) ? $found : $top(array_filter($wider, fn($b) => $order($b['first'], $rows[0]) === 0 && (!$good || isset($good[implode(',', $typeOf($b['first'])) . ';']))));
        if (!$needsNew && $ends($best)) {
            $best = $richer($best, in_array($ids($best['first']), array_map($ids, $ties), true) ? $ties : [$best['first']], $each);
            // 並びの3番目（目標の出る割合）は、1組目の候補の全部で比べる: 注意と近交係数が同じかよい2組のうち、割合がもっと高いものがあれば、そちら
            // （以前は、選んだ1組目と、並びが同じ組の中だけで比べた: 1.3% の2組を言い、6.25% の2組があった）
            $best = $richer($best, array_column($wider, 'first'), $each);
        }
        ['first' => $first, 'second' => $second, 'rank' => [, , , $f]] = $best;
        $rows = array_values(array_filter($rows, fn($r) => $ids($r) !== $ids($first) && $ids($r) !== $ids($second)));
        $halves = count(array_intersect($ids($first), $ids($second))) === 1 && abs($f - PairEvaluator::kinFacts()['half_siblings']['f']) < AgapornisLoci::ROUNDING;   // 片親が同じでも、もう片親どうしが血縁なら、もっと近い
        $rest = array_slice($rows, 0, self::MIDDLE_PAIRS - 2);
        // 最後の組の親を出す2組の行は、最後の組で使う性別の子に残すもの（finalParents と同じ $kept）。最後の2羽が決まらないうちは、性別を分けない
        [$keeps, $sexes] = $needsNew ? [$this->shareAlleles($keep($first), $keep($second)), []] : $kept($first, $second);
        $pairs = $show(array_merge([$first, $second], $rest), array_merge($keeps, array_map($keep, $rest)), $sexes);
        return $done(['chance' => $best['chance'] ?? null, 'weight' => $best['rank'][2], 'finalParents' => $parents($first, $second, 2), 'finalStop' => $stop($first, $second, $f, $exact($first['male'], $first['female'], $second['male'], $second['female']) ? ($best['chance'] ?? null) : null), 'pairs' => $pairs, 'finalF' => $needsNew ? null : $f, 'siblingF' => $needsNew ? null : [$sibling($first), $sibling($second)],
            'finalHealth' => $needsNew ? null : $final($first, $second, $f, true),
            'relatedness' => !$needsNew && $f > 0 ? ($halves ? 'half_siblings' : 'related') : null]);
    }

    /** 手持ちの個体が持つアレル（shareAlleles の相手の形。シーグリーンの tq をこの個体が持つなら、子には aq を残す） */
    private function heldBy(array $b): array
    {
        return array_map(fn($l) => ['locus' => $l, 'alleles' => AgapornisLoci::allelesOf($l, $b['readings'][0][1][$l]), 'anyOf' => false], array_keys($this->want));
    }
}

/**
 * BirdForm - 登録画面の入力から、保存する記録を作る（羽色と遺伝子型の照合・相の並べ方・相の推定）
 *
 * 画面と CSV の取り込みは、入力を問いの種類 form に送り、返った記録を保存するだけ。
 */
final class BirdForm
{
    private string $sex;
    /** 性別が決まっているか（性別の欄か、書いた値の染色体の本数から）。決まらなければ、$sex は、入力した値を読むためだけに使う（伴性の座位の相は決めない） */
    private bool $sexed;
    /** @var array<string, string> 入力した座位 → 遺伝子型（正規の表記） */
    private array $known = [];
    /** @var string[] 「不明」の座位 */
    private array $unknown;
    private string $colour;
    /** 羽色と合わず、使わなかった申告（濃さ・眼の色）と、ALBS では別の色を指す羽色の名前（twoNames）: 符号 → 書かれていた値（BirdRecord の refused と同じ形） */
    private array $refused = [];
    /** 「不明」の座位の変異は見た目に出ていないと、利用者が確かめた（羽色の一覧に無い組み合わせの個体） */
    private bool $unseen;

    /** @param array $in 欄の一覧は Api::ASKS の form。known は入力した座位だけ、colour は色キーか表に書かれた羽色の名前（空なら遺伝子型から導く）、
     *   darkness は利用者の申告なので、ダークの遺伝子型として記録する（羽色と合わなければ使わない） */
    public function __construct(array $in)
    {
        // 座位でない鍵は、値を読む前に断る（JSON の数字だけの鍵は PHP が整数にするので、座位の名前（文字列）を受け取る関数へ渡すと、断りでなく型のエラーで止まった）
        foreach (array_keys($in['known'] ?? []) as $locus) if (!isset(AgapornisLoci::LOCI[$locus])) throw new InvalidArgumentException('invalid genotype');
        $sexes = AgapornisLoci::sexesOf($in['sex'] ?? '', $in['known'] ?? []);
        if (!$sexes) throw new InvalidArgumentException('invalid genotype');
        $this->sexed = count($sexes) === 1;
        $this->sex = $sexes[0];
        foreach ($in['known'] ?? [] as $locus => $value) {
            $canonical = is_string($value) ? AgapornisLoci::ofSex($locus, $value, $this->sex) : null;
            if ($canonical === null) throw new InvalidArgumentException('invalid genotype');
            $this->known[$locus] = $canonical;
        }
        $this->unknown = array_values(array_intersect(array_keys(AgapornisLoci::LOCI), array_filter($in['unknown'] ?? [], 'is_string')));
        $named = $in['colour'] ?? '';
        $this->colour = AgapornisLoci::colorKeyFromName($named);
        if (AgapornisLoci::namedElsewhere($named)) $this->refused['twoNames'] = AgapornisLoci::brief($named);
        $this->unseen = ($in['unseen'] ?? null) === true;
        [$dark, $refused] = AgapornisLoci::darkFromTold($in, $this->colour, $this->sex, $this->known);
        $this->refused += AgapornisLoci::eyeRefused($this->colour, $in['eyeColor'] ?? '') + $refused;
        if ($dark === null) return;
        $this->known[AgapornisLoci::DARKNESS_LOCUS] = $dark;
        $this->unknown = array_values(array_diff($this->unknown, [AgapornisLoci::DARKNESS_LOCUS]));
    }

    /**
     * 保存する記録。不明の座位は、値を書かずに一覧に入れる。
     * 羽色: 選んだならそれ（記録した遺伝子型と合わなければ reg_color_conflict）。選ばなければ遺伝子型から導く
     * （不明の座位があると導けないので reg_color_required）。
     * @return array ['genotype' => ..., 'observed' => ...] か ['error' => 符号]
     */
    public function record(): array
    {
        $genotype = $this->known;
        $genotype = GeneticsCalculator::listUnknown($genotype, $this->unknown);
        if ($this->colour === '') {
            $flat = AgapornisLoci::overlay($this->sex, $this->known);
            $key = AgapornisLoci::findColorKey($flat) ?? '';
            // 一覧に無い組み合わせは、選べる羽色が無い: 不明の座位の変異が見た目に出ていないことを利用者に確かめてから（unseen）記録する
            if ($this->unknown && ($key !== '' || !$this->unseen)) return ['error' => 'reg_color_required'] + ($key === '' ? ['combination' => true] : []);
            if ($this->unknown) $genotype[AgapornisLoci::RECORD_UNSEEN_LOCI] = $this->unknown;
            return ['genotype' => $genotype, 'observed' => AgapornisLoci::lookRecord($key, AgapornisLoci::LOOK_BY['genotype'])];
        }
        if ($this->reading() === null) return ['error' => 'reg_color_conflict', 'clashing' => GeneticsCalculator::clashingLoci($this->sex, $genotype, $this->colour)];   // 「不明」の一覧の付いたほうを渡す（一覧の無い記録の野生型は、不明と読まれる）
        return ['genotype' => $genotype, 'observed' => AgapornisLoci::lookRecord($this->colour)];
    }

    /** 選んだ羽色に、入力した座位を重ねたもの。羽色が変わる入力なら null */
    private function reading(): ?array { return AgapornisLoci::colourReading($this->colour, $this->sex, $this->known); }

    /**
     * 家系図の入力画面の答え: 直したあとの遺伝子型と羽色の記録、両方が合うか（登録画面が断る食い違いと同じ判定）。
     * 羽色と、だれが言った羽色かは、いつもここで一緒に決める: 利用者が選んだ（空にした）羽色はそのまま、遺伝子型から導いた羽色と、羽色の無い記録は、遺伝子型を直したら導き直す（登録・取り込みと同じ）。「不明」の座位があれば導けないので、羽色は言わない（導いた羽色を残すと、見た羽色に化けて、推定の根拠になる）
     * @param array $in bird（直す前の記録）・values・changed・sex（BirdRecord::edit と同じ）・colour（利用者が替えたときだけ。替えていなければ無い）
     */
    public static function edited(array $in): array
    {
        $bird = new BirdRecord($in['bird'] ?? []); $sex = $in['sex'] ?? '';
        $genotype = $bird->edit($in['values'] ?? [], $in['changed'] ?? [], $sex);
        $was = $bird->look(); $observed = AgapornisLoci::lookRecord((string)($was['baseColor'] ?? ''), $was['source'] ?? null);   // 送られた形（空の欄が付く）のまま返すと、直していない羽色が「直した」に見える
        if (isset($in['colour'])) unset($genotype[AgapornisLoci::RECORD_UNSEEN_LOCI]);   // 羽色を言い直した: 「見た目に出ていない」は、前の見た目についての確かめ
        [$key, $def] = ($named = $in['colour'] ?? '') === '' ? ['', []] : AgapornisLoci::colourNamed($named);
        if ($def === null) return ['error' => 'reg_color_conflict'];
        if (isset($in['colour'])) $observed = AgapornisLoci::lookRecord($key);
        elseif ($genotype !== $bird->table() && ($bird->derived() || ($observed['baseColor'] ?? '') === ''))
            $observed = GeneticsCalculator::unknownLoci($genotype) ? AgapornisLoci::lookRecord('') : (new BirdRecord(['sex' => $sex, 'genotype' => $genotype]))->observedFromGenotype();
        $clashes = GeneticsCalculator::recordClashes(['sex' => $sex, 'genotype' => $genotype, 'observed' => $observed]);
        return ['genotype' => BirdRecord::asObject($genotype), 'observed' => (object)$observed, 'error' => $clashes ? 'reg_color_conflict' : null, 'clashing' => $clashes ? GeneticsCalculator::clashingLoci($sex, $genotype, $observed['baseColor']) : []];
    }

    /** いまの入力（phasePosterior が読む形） */
    private function bird(): array
    {
        $record = $this->record();
        return ['sex' => $this->sexed ? $this->sex : AgapornisLoci::UNSAID, 'genotype' => $record['genotype'] ?? GeneticsCalculator::listUnknown($this->known, $this->unknown),
            'phenotype' => $record['observed'] ?? AgapornisLoci::observedInput(AgapornisLoci::lookRecord($this->colour))];
    }

    /** 親子の記録の一覧の、この個体（番号 $id）を、いまの入力に替えたもの */
    public function among(array $birds, $id): array
    {
        $now = $this->bird(); $key = GeneticsCalculator::birdId($id);
        return array_map(fn($b) => $key !== null && GeneticsCalculator::birdId($b['id'] ?? null) === $key ? ['sex' => $now['sex'], 'genotype' => $now['genotype'], 'observed' => $now['phenotype']] + $b : $b, $birds);
    }

    /** 並べ方が決まっていない組 → 並べ方の一覧（[染色体1, 染色体2]）。書いた座位も、羽色と家族の記録から決まる座位も数える（読み方は GeneticsCalculator::readOwn） */
    private static function open(array $bird): array
    {
        $own = (new GeneticsCalculator())->readOwn($bird);
        return array_map(fn($options) => array_map(fn($o) => [$o[0], $o[1]], $options), array_intersect_key($own['options'] ?? [], array_flip($own['open'] ?? [])));
    }

    /** 利用者が選んだ相が、いまの入力の並べ方にあるか（null は「不明」を選んだ）。欄の選択と、記録に「確定」と書くかの両方が、これで見る */
    private static function chose(string $group, array $choices, array $labels): bool
    {
        return array_key_exists($group, $choices) && ($choices[$group] === null || in_array($choices[$group], $labels, true));
    }

    /**
     * 相を選ぶ欄の中身。並べ方が2通り以上ある組だけ。
     * selected は選ばれている並べ方（null は不明）: 利用者が選んだもの（choices。「不明」を選んだなら null）、
     * 親子の記録から1つに決まるもの（estimate は phasePosterior の答え）、保存済みの記録（stored）のハプロタイプが示すもの、の順。
     * どれも、いまの入力の並べ方に無ければ採らない
     */
    private static function phases(array $open, array $choices, array $stored, array $estimate): array
    {
        $out = [];
        foreach ($open as $group => $arr) {
            $labels = array_map([GeneticsCalculator::class, 'phaseLabel'], $arr);
            $row = ['loci' => AgapornisLoci::LINKAGE_GROUPS[$group]['loci'], 'labels' => $labels, 'selected' => GeneticsCalculator::storedPhase($group, $stored)];
            if (isset($estimate[$group])) {
                $row['estimate'] = GeneticsCalculator::phaseAnswer($estimate[$group]);
                if ($row['estimate']['fixed']) $row['selected'] = $row['estimate']['options'][0][0];
            }
            if (self::chose($group, $choices, $labels)) $row['selected'] = $choices[$group];
            if (!in_array($row['selected'], $labels, true)) $row['selected'] = null;
            $out[$group] = $row;
        }
        return $out;
    }

    /**
     * 記録に、連鎖する組のハプロタイプと相の印を書き込む。$phases は phases() の答え。
     * 書くのは、利用者が選んだとき（$choices）と、選んであった相（$stored）がいまの答えと同じときだけ。選んでいない組は何も書かない（座位の値と同じことを、ハプロタイプにも書かない）。
     * 親子の記録から分かる相も、1つに決まっていても書かない: 記録が変われば答えも変わるので、使うたびに KinPhases が求める
     */
    private static function withPhase(array $genotype, array $open, array $phases, array $choices, array $stored): array
    {
        foreach ($phases as $group => $row) {
            if ($row['selected'] !== null && (self::chose($group, $choices, $row['labels']) || $row['selected'] === GeneticsCalculator::storedPhase($group, $stored)))
                $genotype = GeneticsCalculator::putPhase($genotype, $group, $open[$group][array_search($row['selected'], $row['labels'], true)]);
        }
        return $genotype;
    }

    /**
     * 1回の問い合わせの答え: 記録（相を書き込み済み）か、保存できない理由（error）と、相を選ぶ欄の中身
     * @param array $kin own（家族の記録から決まる座位の値を入れたこの個体。KinPhases::own。家族の記録が無ければ、入力のまま）と family（KinPhases::family）
     */
    public function answer(array $choices, array $stored, array $kin): array
    {
        $record = $this->record();
        $own = $kin['own'] ?? $this->bird(); $open = self::open($own);
        $estimate = isset($record['error']) ? [] : (new GeneticsCalculator())->phasePosterior($own, $kin['family'] ?? null);
        $phases = self::phases($open, $choices, $stored, $estimate);
        if (!isset($record['error'])) $record['genotype'] = self::withPhase($record['genotype'], $open, $phases, $choices, $stored);
        if (!empty($record['combination'])) $record['name'] = (new BirdRecord(['sex' => $this->sex, 'genotype' => GeneticsCalculator::listUnknown($this->known, $this->unknown) + [AgapornisLoci::RECORD_UNSEEN_LOCI => $this->unknown]]))->view()['name'];
        return $record + ['phases' => $phases] + ($this->refused ? ['refused' => $this->refused] : []);
    }
}

/**
 * KinPhases - 登録した個体（か家系図の個体）の、連鎖する座位の並べ方（相）を、親子の記録から求める
 *
 * 相の推定は、記録に書き込まない。使うところ（登録画面・交配計算・繁殖計画・家系図）が、そのたびにここで求める。
 * 記録にあるのは、利用者が選んだ相（確定の印）だけで、それはそのまま使う。
 * 計算は1つ: 親子でつながる家族の全員の並べ方を、同時に数える（GeneticsCalculator::jointTable）。
 */
final class KinPhases
{

    /** @var array<string, array> 番号の鍵 → 記録 */
    private array $birds = [];
    /** @var array<string, array> 番号の鍵 → 父母の番号（FamilyLines が決めた親） */
    private array $line = [];
    /** @var array<string, string[]> 親の鍵 → 子の鍵 */
    private array $young = [];
    /** @var array<string, ?array> 番号の鍵 → 記録の読み（reading の控え） */
    private array $read = [];
    /** @var array<string, bool> 番号の鍵 → 何も言わない個体か（silent の控え） */
    private array $quiet = [];
    /** @var array<string, string> 番号の鍵 → つながる群れの目印（home の控え） */
    private array $homes = [];
    /** 相を求める計算。印（アレルの頻度の仮定で変わるか）も調べる */
    private GeneticsCalculator $full;
    /** 途中で使う、印を調べない計算 */
    private GeneticsCalculator $calc;

    /** @param array $birds 個体の一覧（id・sex・genotype・observed・pedigree の sire と dam）。親は、一覧に無い番号でもよい（同じ番号なら同じ1羽） */
    public function __construct(array $birds)
    {
        [$this->full, $this->calc] = [new GeneticsCalculator(), new GeneticsCalculator(false)];
        $line = FamilyLines::among($birds);
        foreach ($birds as $b) if (is_array($b) && ($k = self::key($b['id'] ?? null)) !== null) [$this->birds[$k], $this->line[$k]] = [$line->complete($b), $line->of($b)];
        foreach ($this->birds as $k => $b) foreach (array_unique(array_filter(array_map(fn($s) => $this->parent($k, $s), AgapornisLoci::PARENTS))) as $p) $this->young[$p][] = $k;
    }

    /** 番号の鍵（数字だけの番号を、PHP が整数の鍵に替えないように）。番号が無ければ null */
    private static function key($id): ?string
    {
        return ($id = GeneticsCalculator::birdId($id)) === null ? null : FamilyLines::key($id);
    }

    private function parent(string $k, string $side): ?string
    {
        return ($up = self::key($this->line[$k][$side] ?? null)) !== $k ? $up : null;
    }

    /** 記録（phasePosterior が読む形。書かれた並べ方の割合は、だれの分も証拠にしない）。一覧に無い個体は null */
    private function record(?string $k): ?array
    {
        $b = $this->birds[$k ?? ''] ?? null;
        return $b === null ? null : ['sex' => $b['sex'] ?? '', 'phenotype' => $b['observed'] ?? [], 'genotype' => array_diff_key($b['genotype'] ?? [], [AgapornisLoci::RECORD_PHASE_WEIGHTS => 1])];
    }

    /** 一覧の個体の記録の読み（GeneticsCalculator::readOwn）。1羽に1回だけ読む。一覧に居ない・読めない個体は null */
    private function reading(string $k): ?array
    {
        if (!array_key_exists($k, $this->read)) $this->read[$k] = ($rec = $this->record($k)) === null ? null : $this->calc->readOwn($rec);
        return $this->read[$k];
    }

    /** 並べ方の決まっていない組（その個体の記録だけから） */
    private function openOf(string $k): array { return $this->reading($k)['open'] ?? []; }

    /** その個体の記録に、家族の記録から1つに決まる座位の値を入れたもの（phasePosterior が読む形）。一覧に居なければ null */
    public function own($id): ?array { return $this->record(self::key($id)); }

    /** 並べ方を記録していない組 → 計算の画面で相を選ぶ余地が無いか（親子の記録から1つに決まるか、cis / trans では決まらない組） */
    public function open($id): array
    {
        $rec = $this->own($id);
        if ($rec === null) return [];
        $left = GeneticsCalculator::cisTransOpen($this->calc->readOwn(['genotype' => $this->genotype($id)] + $rec));
        return array_map(fn($group) => !in_array($group, $left, true), array_combine($open = $this->openOf(self::key($id)), $open));
    }

    /** 一覧に居る個体の、相の推定（GeneticsCalculator::phasePosterior の答え） */
    public function posterior($id): array
    {
        $own = $this->own($id);
        return $own === null ? [] : $this->full->phasePosterior($own, $this->family($id));
    }

    /**
     * 家族の記録で、個体の並べ方ごとの重みを数える口（phasePosterior の $family）。
     * 遠い家族まで使うと数えきれないとき・記録どうしが成り立たないときは、近い家族だけに減らす（使った記録だけの確率としては、どれも正しい）。
     * 父母・子・相手だけでも成り立たなければ、重みは全部 0
     */
    public function family($id): callable
    {
        $k = self::key($id) ?? '';
        return function (GeneticsCalculator $calc, string $group, array $options, array $loci, array $own) use ($k): ?array {
            $scores = null;
            for ($reach = AgapornisLoci::PHASE_KIN_REACH; $reach >= 0; $reach--) {
                [$birds, $nests] = $this->gather([$k => $own], $group, $reach);
                if (!$nests) return null;   // 家族の記録が無い
                if (($table = $calc->jointTable($group, $birds, $nests, [$k])) === null) continue;
                $scores = array_map(fn() => 0.0, $options);
                foreach ($table['rows'] as [[$n], $w]) foreach ($same = $calc->optionsOf($options, $table['states'][$k][$n][3], $table['states'][$k][$n][4], $loci) as $i) $scores[$i] += $w / count($same);
                if (array_sum($scores) > 0) return $scores;
            }
            return $scores;
        };
    }

    /**
     * 対象から親子のつながりをたどって届く家族: [個体の鍵 → [読む性別の一覧, 記録|null], 子の鍵 → [父の鍵|null, 母の鍵|null]]。
     * 遺伝子型も並べ方も1つに決まっている個体は、その先の家族と対象とを切り離すので、そこから先はたどらない（たどっても答えは同じ）
     * @param array $own 対象の鍵 → 読む記録（相の記録を外したもの）
     */
    private function gather(array $own, string $group, int $reach): array
    {
        $z = AgapornisLoci::isSexLinkedGroup($group); $seen = $own; $next = array_map('strval', array_keys($own)); $nests = [];
        for (; $next && $reach >= 0; $reach--) {
            $far = [];
            foreach ($next as $b) foreach ([$b, ...($this->young[$b] ?? [])] as $c) {
                $up = array_map(fn($s) => $this->parent((string)$c, $s), AgapornisLoci::PARENTS);
                if (!array_filter($up, fn($p) => $p !== null)) continue;
                $nests[$c] = $up;
                foreach ([$c, ...$up] as $x) if ($x !== null && !isset($seen[$x])) { $seen[$x] = true; if (!$this->settledBird((string)$x, $group)) $far[] = (string)$x; }
            }
            $next = $far;
        }
        // 1羽が父でも母でもある、ありえない記録: Z は、どちらの染色体を渡したかを数えられないので、証拠にしない（記録の無い親として数える）。常染色体は、性別によらずに読む
        $roles = [];
        foreach ($nests as $up) foreach (array_combine(AgapornisLoci::SEXES, $up) as $sex => $p) if ($p !== null) $roles[$p][$sex] = true;
        foreach ($nests as $c => $up) $nests[$c] = array_map(fn($p) => $p !== null && ($up[0] === $up[1] || $z && count($roles[$p]) > 1) ? null : $p, $up);
        // 何も言わない個体（記録も、ほかのつながりも無い）は、番号の無い親と同じ
        do {
            $links = array_count_values(array_merge([], ...array_map(fn($up) => array_filter($up, fn($p) => $p !== null), array_values($nests)))); $was = [count($nests), array_sum($links)];
            $idle = fn($b) => !isset($own[$b]) && $this->silent((string)$b);
            foreach ($nests as $c => $up) {
                $nests[$c] = $up = array_map(fn($p) => $p === null || $idle($p) && !isset($nests[$p]) && $links[$p] === 1 ? null : $p, $up);
                if ($up === [null, null] || $idle($c) && !isset($links[$c])) unset($nests[$c]);
            }
        } while ($was !== [count($nests), array_sum(array_map(fn($up) => count(array_filter($up, fn($p) => $p !== null)), $nests))]);
        $birds = [];
        foreach (array_unique(array_merge(array_map('strval', array_keys($own)), ...array_map(fn($c, $up) => array_values(array_filter([(string)$c, ...$up], fn($b) => $b !== null)), array_keys($nests), $nests))) as $b) {
            $rec = $own[$b] ?? $this->record($b); $as = array_keys($roles[$b] ?? []);
            $birds[$b] = [isset($own[$b]) ? [$rec['sex']] : (count($as) === 1 ? $as : GeneticsCalculator::sexesToRead($rec['genotype'] ?? [], $rec['sex'] ?? '')), $rec];
        }
        return [$birds, $nests];
    }

    /** 何も言わない個体か（一覧に居ないか、読めるものの無い記録） */
    private function silent(string $k): bool { return $this->quiet[$k] ??= $this->calc->saysNothing($this->record($k)); }

    /** その組の座位（常染色体ならバイオレットも）が記録で決まっていて、並べ方の余地が無い個体か */
    private function settledBird(string $k, string $group): bool
    {
        $own = $this->reading($k);
        return $own !== null && !in_array($group, $own['open'], true) && in_array($this->record($k)['sex'], AgapornisLoci::SEXES, true) && count($own['readings']) === 1
            && !array_filter([...AgapornisLoci::LINKAGE_GROUPS[$group]['loci'], ...(AgapornisLoci::isSexLinkedGroup($group) ? [] : [AgapornisLoci::VIOLET_LOCUS])], fn($l) => !$own['known'][$l]);
    }

    /**
     * 父と母の並べ方の組の重み: 組 → [[父の染色体1, 2, 母の染色体1, 2, 重み], ...]。2羽の並べ方が独立な組は、載せない。
     * 共通の子や共通の親が居ると、1羽ずつの確率を掛けたものは正しくない（子の記録は、2羽の並べ方の組を言う）
     * @param string[] $groups 要る組
     */
    public function pair($sire, $dam, array $groups): array
    {
        [$s, $d] = [self::key($sire) ?? '', self::key($dam) ?? '']; $out = [];
        if ($s === $d || !$this->together($sire, $dam)) return [];
        foreach ($groups as $group) {
            // メスの Z は1本で、並べ方が無い
            if (AgapornisLoci::isSexLinkedGroup($group) || !$this->isOpen($s, $group) || !$this->isOpen($d, $group)) continue;
            for ($reach = AgapornisLoci::PHASE_KIN_REACH; $reach >= 0; $reach--) {
                [$birds, $nests] = $this->gather([$s => ['sex' => 'male'] + $this->record($s), $d => ['sex' => 'female'] + $this->record($d)], $group, $reach);
                if (!self::related($nests, $s, $d)) break;   // 数える範囲でつながっていないので、独立
                if (($table = $this->calc->jointTable($group, $birds, $nests, [$s, $d])) !== null && $table['rows']) { $out[$group] = $this->joined($table, $s, $d); break; }
            }
        }
        return array_filter($out);
    }

    /** 2羽が、親子の記録をたどってつながるか（つながらなければ、2羽の並べ方は独立） */
    public function together($a, $b): bool { return $this->home(self::key($a) ?? '') === $this->home(self::key($b) ?? ''); }

    /** 親子のつながり（子の鍵 → [父|null, 母|null]）をたどって、$s から $d に着くか */
    private static function related(array $nests, string $s, string $d): bool
    {
        $near = [];
        foreach ($nests as $c => $up) foreach ($up as $p) if ($p !== null) { $near[$p][] = (string)$c; $near[$c][] = $p; }
        for ($seen = [$s => true], $next = [$s]; $next;) {
            if (($b = array_pop($next)) === $d) return true;
            foreach ($near[$b] ?? [] as $x) if (!isset($seen[$x])) { $seen[$x] = true; $next[] = $x; }
        }
        return false;
    }

    /** 並べ方の組の表 → pair の行。1羽ずつの確率の掛け算と同じなら、独立なので空 */
    private function joined(array $table, string $s, string $d): array
    {
        $total = array_sum(array_column($table['rows'], 1)); $one = $two = []; $free = true;
        if ($total <= 0) return [];
        foreach ($table['rows'] as [[$i, $j], $w]) { $one[$i] = ($one[$i] ?? 0) + $w / $total; $two[$j] = ($two[$j] ?? 0) + $w / $total; }
        $sum = 0.0;
        foreach ($table['rows'] as [[$i, $j], $w]) { $sum += $one[$i] * $two[$j]; if (abs($w / $total - $one[$i] * $two[$j]) > AgapornisLoci::ROUNDING) $free = false; }
        if ($free && abs($sum - 1) <= AgapornisLoci::ROUNDING) return [];
        $way = fn(string $b, int $n) => array_slice($table['states'][$b][$n], 3, 2);
        return array_map(fn($r) => [...$way($s, $r[0][0]), ...$way($d, $r[0][1]), round($r[1] / $total, 12)], array_values(array_filter($table['rows'], fn($r) => $r[1] > 0)));
    }

    /** その組の並べ方が決まっていない個体か（読み方が1つで、相の記録が無いもの） */
    private function isOpen(string $k, string $group): bool
    {
        $own = $this->reading($k);
        return $own !== null && in_array($group, $own['open'], true) && count($own['readings']) === 1;
    }

    /** 親子の記録でつながる群れの目印。違えば、2羽の並べ方は独立 */
    private function home(string $k): string
    {
        if (isset($this->homes[$k])) return $this->homes[$k];
        $this->homes[$k] = $k;
        for ($next = [$k]; $next; ) {
            $b = array_pop($next);
            foreach ([...array_map(fn($s) => $this->parent((string)$b, $s), AgapornisLoci::PARENTS), ...($this->young[$b] ?? [])] as $x) if ($x !== null && !isset($this->homes[$x])) { $this->homes[$x] = $k; $next[] = (string)$x; }
        }
        return $k;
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
        if (!($open = $this->calc->readOwn(['genotype' => $genotype] + $rec)['open'] ?? [])) return $genotype;
        foreach ($this->calc->phasePosterior($rec, $this->family($id)) as $group => $e) {
            if (!$e['informative'] || !in_array($group, $open, true)) continue;   // 相が確定と記録されている組は、そのまま
            $rows = self::rows($e);
            $genotype = isset($e['fixed']) ? GeneticsCalculator::putPhase($genotype, $group, $rows[$e['fixed']]) : GeneticsCalculator::putPhaseWeights($genotype, $group, $rows);
        }
        return $genotype;
    }
}

/**
 * BirdRecord - 保存された個体の記録を読む（座位の遺伝子型・羽色の名前・血統書の確度）、外部のファイルの記録を受け入れる、記録の遺伝子型を編集する
 *
 * 画面は、個体の記録（性別・遺伝子型・羽色・相）を問いの種類 records に送り、返った値を表示・保存するだけ。
 */
final class BirdRecord
{
    private array $genotype;
    private string $sex;
    private ?array $observed;
    /** @var string[] 読み込みで使わなかった、羽色の記録の欄 */
    private array $ignored = [];
    private string $phenotype;
    /** 羽色の記録を遺伝子型から作り直した（保存してある羽色の名前も、いまの名前に替える） */
    private bool $renamed = false;
    /** 羽色の側の申告のうち、使わなかったもの（と、ALBS では別の色を指す羽色の名前 twoNames）: 符号（colour_unknown・eye_mismatch・dark_conflict・twoNames）→ 書かれていた値 */
    private array $refused = [];

    /** @param array $bird sex・genotype・observed（羽色の記録。無ければ null）・phenotype（羽色の名前） */
    public function __construct(array $bird)
    {
        $text = fn($v): string => is_string($v) ? $v : '';
        $this->genotype = is_array($bird['genotype'] ?? null) ? $bird['genotype'] : [];
        $this->sex = $text($bird['sex'] ?? null);
        $this->observed = is_array($bird['observed'] ?? null) ? $bird['observed'] : null;
        $this->phenotype = $text($bird['phenotype'] ?? null);
        $named = $text($this->observed['baseColor'] ?? null);
        if ($named !== '') $this->observed['baseColor'] = AgapornisLoci::colorKeyFromName($named);
        if (AgapornisLoci::namedElsewhere($named = $named !== '' ? $named : $this->phenotype)) $this->refused['twoNames'] = AgapornisLoci::brief($named);
    }

    // ---- 読む ----

    /** 組のハプロタイプ [1本目, 2本目]。1本目が無ければ null */
    private function haplotypes(string $group): ?array
    {
        [$f1, $f2] = AgapornisLoci::LINKAGE_GROUPS[$group]['fields'];
        $store = $this->genotype[$group] ?? null;
        if (!is_array($store) || !is_array($store[$f1] ?? null)) return null;
        return [$store[$f1], is_array($store[$f2] ?? null) ? $store[$f2] : []];
    }

    private static function wild(string $locus, string $sex): string
    {
        return AgapornisLoci::wildGenotype($locus, in_array($sex, AgapornisLoci::SEXES, true) ? $sex : AgapornisLoci::SEXES[0]);
    }

    /** この記録の個体でありうる性別 */
    private function sexes(): array
    {
        return GeneticsCalculator::sexesOfRecord($this->genotype, $this->sex);
    }

    private static function info(string $locus, $value): ?array
    {
        return is_string($value) ? (AgapornisLoci::genotypeData()['loci'][$locus]['genotypes'][$value] ?? null) : null;
    }

    /** 座位の遺伝子型（正規の表記）。読み方は GeneticsCalculator::recordLocusGenotype。読めない値はそのまま、どこにも無ければ野生型 */
    private function locus(string $locus): string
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

    /** 分からない座位 */
    private function unknown(): array
    {
        return GeneticsCalculator::unknownLoci($this->genotype);
    }

    /** 記録に書かれている座位の遺伝子型。書かれていない・「不明」の座位は ''（野生型と読み替えない） */
    private function recorded(string $locus): string
    {
        if (in_array($locus, $this->unknown(), true)) return '';
        return $this->read($locus) ?? '';
    }

    /**
     * 短い表示: 野生型でない座位の遺伝子型を、正本の座位の順に / でつなぐ。全座位が野生型と記録されていれば WT。
     * 「不明」の座位は数えて ?N を付け、遺伝子型の記録が無い個体は ?（野生型と言い切らない）
     */
    private function short(array $flat): string
    {
        if (!$this->genotype) return '?';
        $unknown = $this->unknown();
        $parts = [];
        foreach ($flat as $l => $v) if (!in_array($l, $unknown, true) && !AgapornisLoci::isWild($l, $v)) $parts[] = $v;
        if ($unknown) return ($parts ? implode('/', $parts) . ' ' : '') . '?' . count($unknown);
        return $parts ? implode('/', $parts) : 'WT';
    }

    /**
     * 血統書に書く、座位ごとの [遺伝子型, 確度の段階（CONFIDENCE）]。性別が分からない個体は、ありうる性別のどちらでも同じ値になる座位だけを書く
     * （以前はオスと決めて読み、性別不明のルチノーに ino/ino 100% と書いていた。メスなら ino は1本）
     */
    private function certificate(): array
    {
        $rows = array_map(fn($s) => $this->certificateOf($s), GeneticsCalculator::sexesToRead($this->genotype, $this->sex));
        $open = fn(array $a, array $b): array => $a === $b ? $a : ['', $a[0] !== '' && $b[0] !== '' ? 'narrowed' : 'unknown'];
        return count($rows) === 1 ? $rows[0] : array_combine(array_keys($rows[0]), array_map($open, $rows[0], $rows[1]));
    }

    /**
     * その性別の個体としての、血統書の行。記録と見た目を突き合わせる:
     *   見た目から確定し、記録と同じか、記録が無い → その遺伝子型・見た目からの結論（GenotypeEstimator の standing。sure か look）
     *   記録がある → 記録の遺伝子型・recorded。見た目と違うときも「確定」と書かない
     *   見た目に出ない個体が報告されている座位の野生型・INO の個体のシナモン（GenotypeEstimator の standing が look）→ 見た目からは確定と書かない
     *   どちらも無い → 遺伝子型は空（? と書く。野生型で埋めない）。見た目で2通りまで絞れれば narrowed
     */
    private function certificateOf(string $sex): array
    {
        $look = GeneticsCalculator::lookOf($this->genotype, $this->observed ?? []);
        $byLook = GenotypeEstimator::reading($look, $sex);
        $rows = [];
        foreach (array_keys(AgapornisLoci::LOCI) as $l) {
            $recorded = $this->recorded($l) === '' ? '' : (string)GeneticsCalculator::recordLocusGenotype($this->genotype, $l, $sex);   // その性別で成り立たない値は、読めない（組の評価と同じ読み）
            $standing = $byLook[$l]['standing'] ?? 'unknown';
            $known = !empty($byLook[$l]['isConfirmed']) ? $byLook[$l]['genotype'] : '';
            $definite = $recorded !== '';
            if ($known !== '' && ($known === $recorded || !$definite)) $rows[$l] = [$known, $standing];
            elseif ($definite) $rows[$l] = [$recorded, 'recorded'];
            else $rows[$l] = ['', $standing];
        }
        // ダークグリーンに見える個体は「ダーク1因子」か「バイオレット1因子」のどちらか。片方の記録があれば、もう片方も決まる
        foreach (AgapornisLoci::settledLoci($look, array_map(fn($r) => $r[0], array_filter($rows, fn($r) => $r[1] === 'recorded'))) as $l => $v) if ($rows[$l][0] === '') $rows[$l] = [$v, 'recorded'];
        return $rows;
    }

    /**
     * 画面が表示に使う読み:
     *   recorded: 座位 → 記録に書かれた遺伝子型（無ければ ''）、short: 短い表示、certificate: 血統書の行、
     *   colour: 遺伝子型から決まる色キー（定義に無ければ null）、name: その色の名前 [ja, en]。
     *   derived: 記録の羽色は、いまも遺伝子型から導けるか（「不明」の座位があれば導けない）。
     *   「不明」の座位か読めない値があるとき・遺伝子型の記録が無いときは、色を決めない（どちらも null）
     */
    public function view(): array
    {
        $flat = $this->loci(); $unknown = $this->unknown();
        $colour = $this->genotype && !$unknown ? AgapornisLoci::resolveColor($flat) : null;
        // 一覧に無い組み合わせで、残りの座位は見た目に出ていないと確かめてある（登録のときに名前を見せて聞いた）: 名前だけを出す
        $named = $colour ?? (GeneticsCalculator::confirmedUnseen($this->genotype) ? AgapornisLoci::resolveColor(AgapornisLoci::overlay($this->sex, array_diff_key($flat, array_flip($unknown)))) : null);
        return [
            'recorded' => array_combine(array_keys($flat), array_map([$this, 'recorded'], array_keys($flat))),
            'short' => $this->short($flat), 'told' => $this->genotype && array_diff(array_keys($flat), $this->unknown()) !== [],
            'certificate' => $this->certificate(),
            'derived' => $this->derived() && !$this->unknown(),
            'phaseOpen' => GeneticsCalculator::cisTransOpen((new GeneticsCalculator())->readOwn(['sex' => $this->sex, 'genotype' => $this->genotype, 'phenotype' => AgapornisLoci::observedInput($this->observed)])),
            'colour' => $colour['key'] ?? null,
            'clash' => GeneticsCalculator::recordClashes(['sex' => $this->sex, 'genotype' => $this->genotype, 'observed' => $this->observed]),
            'name' => isset($named[AgapornisLoci::NAME_LANGUAGES[0]]) ? array_intersect_key($named, array_flip(AgapornisLoci::NAME_LANGUAGES)) : null,
        ];
    }

    // ---- 直す ----

    /** 遺伝子型から導いた羽色の記録。色の定義に無い組み合わせなら baseColor は空 */
    public function observedFromGenotype(): array
    {
        $flat = $this->loci();
        $key = AgapornisLoci::findColorKey($flat) ?? '';
        return AgapornisLoci::lookRecord($key, AgapornisLoci::LOOK_BY['genotype']);
    }

    /** 羽色の名前（自由な文字列）から羽色の記録を作る。名前から決められなければ baseColor は空（不明）のまま。グリーンとみなさない */
    private static function observedFromName(string $name): array
    {
        if ($name === '') return ['baseColor' => ''];
        // 名前の全体が正本の羽色と同じときだけ読む。以前は一部が当たれば読み、「Green split aqua」がアクアに、「DF Violet …」の DF がダーク2因子になった
        $def = AgapornisLoci::colours()[$key = AgapornisLoci::colorKeyFromName($name)] ?? null;
        if ($def === null) return ['baseColor' => ''];
        // 濃さ欄は、利用者が別に申告するもの。名前からは書かない（以前は書いていて、「Dark Green」だけの個体が、バイオレット1因子かもしれないのにダーク1因子と確定した）
        return ['baseColor' => $key];
    }

    /**
     * 外部のファイルの記録を、登録と同じ形にそろえる（何度走らせても同じ結果）。書かれていない座位は足さない
     */
    private function normalize(): void
    {
        if (($this->observed['baseColor'] ?? '') === '' && ($named = self::observedFromName($this->phenotype))['baseColor'] !== '') $this->observed = $named + ($this->observed ?? []);
        $this->dropPartialHaplotypes();
        $this->settleValues();
        $this->takeDarkness();
        $this->alignLinkedLoci();
    }

    /**
     * アレルのそろっていない組のハプロタイプ（手で書いたファイル）は、配合計算が使えない。
     * 欄から読める座位は欄に残し、片方のアレルしか分からない座位は「不明」にして、組を外す（足りないアレルを野生型で埋めない）
     */
    private function dropPartialHaplotypes(): void
    {
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) {
            if (!is_array($this->genotype[$group] ?? null)) continue;
            [$f1, $f2] = $cfg['fields'];
            $has = fn(string $f, string $l): bool => is_string($this->genotype[$group][$f][$l] ?? null) && $this->genotype[$group][$f][$l] !== '';
            $sexLinked = AgapornisLoci::isSexLinkedGroup($group);
            $single = $sexLinked && AgapornisLoci::hasOneZ($this->sex, !empty($this->genotype[$group][$f2]));
            if ($single && !empty($this->genotype[$group][$f2])) $this->genotype[$group][$f2] = null;   // メスの Z は1本（2本目と食い違う座位は、import が先に「不明」にする）
            $complete = array_filter($cfg['loci'], fn($l) => $has($f1, $l) && ($single || $has($f2, $l)));
            if (count($complete) === count($cfg['loci'])) continue;
            $half = [];
            foreach ($cfg['loci'] as $l) {
                $v = $this->recorded($l); $alleles = self::info($l, $v)['alleles'] ?? [];
                $seen = array_map(fn($f) => $this->genotype[$group][$f][$l], array_filter([$f1, $f2], fn($f) => $has($f, $l)));
                if ($v !== '') $this->genotype[$l] = $v;
                // 欄に値が無い・欄の値とハプロタイプのアレルが食い違う: 遺伝子型は決まらない
                if (array_diff($seen, $alleles)) $half[] = $l;
            }
            $this->genotype = GeneticsCalculator::dropPhase($this->genotype, $group);
            if ($half) $this->markUnknown($half);
        }
    }

    /** どの座位の値も、その性別の正規の表記にそろえる */
    private function settleValues(): void
    {
        foreach (array_keys(AgapornisLoci::LOCI) as $l) {
            $value = GeneticsCalculator::writtenValue($this->genotype, $l);
            if (is_string($value)) $this->genotype[$l] = AgapornisLoci::ofSex($l, $value, $this->sex) ?? $value;
        }
    }

    /**
     * 外から届いた濃さ（sf / df）は、ダークの遺伝子型として記録する。羽色の記録からは、記録を作り直す lookRecord が外す（同じ事実を2か所に置かない）。
     * 記録のダーク・ほかの座位・羽色と合わないときは使わず、断り（refused）に残す
     */
    private function takeDarkness(): void
    {
        [$dark, $refused] = AgapornisLoci::darkFromTold(['darkness' => $this->observed['darkness'] ?? null], (string)($this->observed['baseColor'] ?? ''), $this->sex, GeneticsCalculator::recordedLoci($this->genotype, $this->sex));
        $this->refused += $refused;
        if ($dark !== null) $this->genotype = GeneticsCalculator::withLocus($this->genotype, AgapornisLoci::DARKNESS_LOCUS, $dark, $this->sex);
    }

    /** 連鎖する座位の欄を、ハプロタイプに合わせる（ハプロタイプにだけ書いてある座位も、欄に書く）。食い違ったままだと、読む順のちがう計算で結果が変わる */
    private function alignLinkedLoci(): void
    {
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) {
            if ($this->haplotypes($group) === null) continue;
            foreach ($cfg['loci'] as $l) {
                $this->genotype[$l] = $this->locus($l);
            }
        }
    }

    /**
     * 外部のファイルの記録: 正本に無い表記の遺伝子型を外し、その座位を「不明」にして、いまの形に直す（野生型へ読み替えない）
     * @return string[] 知らせに出す「座位: 書かれていた値」
     */
    private function import(): array
    {
        $loci = []; $written = [];
        $this->dropShapeless($written);
        $drop = function (array &$holder, string $key, string $locus, callable $known) use (&$loci, &$written): void {
            $value = $holder[$key] ?? null;
            if ($value === null || $value === '' || $known($value)) return;
            $loci[$locus] = $locus;
            if (!in_array($value, [AgapornisLoci::UNSAID, '?'], true)) $written[] = $locus . ': ' . AgapornisLoci::brief($value);
            unset($holder[$key]);
        };
        // 性別にありえない値も読まない: メスの伴性のスプリット（+ino）、オスの Z が1本の値（inoW）
        $possible = fn(string $l, $v): bool => is_string($v) && AgapornisLoci::ofSex($l, $v, $this->sex) !== null;
        foreach (array_keys(AgapornisLoci::LOCI) as $l) $drop($this->genotype, $l, $l, fn($v) => $possible($l, $v));
        // 性別不明の記録で、Z が1本の値（cinW）と2本の値（+op）が混ざる: どちらの性別でも成り立たないので、伴性の座位は読まない
        if (!$this->sexes()) foreach (AgapornisLoci::sexLinkedLoci() as $l) $drop($this->genotype, $l, $l, fn($v) => false);
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) {
            foreach (AgapornisLoci::LINKAGE_GROUPS[$group]['fields'] as $f) {
                if (!is_array($this->genotype[$group][$f] ?? null)) continue;
                foreach ($cfg['loci'] as $l) $drop($this->genotype[$group][$f], $l, $l, fn($v) => is_string($v) && isset(AgapornisLoci::LOCI[$l]['alleles'][$v]));
            }
        }
        $this->dropDisagreeing($loci, $written);
        // 正本に無い欄（座位名の書き誤りなど）: どの座位のつもりだったかは分からない。外して知らせ、書かれていない座位を野生型と読まない
        $strange = array_diff(array_map('strval', array_keys($this->genotype)), GeneticsCalculator::recordFields());
        foreach ($strange as $key) {
            $written[] = AgapornisLoci::brief($key) . ': ' . AgapornisLoci::brief($this->genotype[$key]);
            unset($this->genotype[$key]);
        }
        $colour = $this->observed['baseColor'] ?? '';
        if ($colour !== '' && !(is_string($colour) && isset(AgapornisLoci::colours()[$colour]))) {
            $this->refused['colour_unknown'] = AgapornisLoci::brief($colour);
            $this->observed['baseColor'] = '';
            unset($this->genotype[AgapornisLoci::RECORD_UNSEEN_LOCI]);   // 羽色は書いてあった: 「見た目に出ていない」とは読まない
        }
        foreach (array_diff(array_map('strval', array_keys($this->observed ?? [])), [...AgapornisLoci::LOOK_FIELDS, 'eyeColor']) as $key) {
            if (!in_array($this->observed[$key], [null, ''], true)) $this->ignored[] = 'observed.' . AgapornisLoci::brief($key);
            unset($this->observed[$key]);
        }
        // 眼の色は羽色から決まるので、記録に持たない。羽色と違う値が書いてあれば、使わずに知らせる
        $eye = $this->observed['eyeColor'] ?? '';
        unset($this->observed['eyeColor']);
        $this->normalize();   // 羽色を名前で書いた記録は、ここで羽色が決まる
        // 出どころ: 遺伝子型から導いたと書いてあっても、導いた羽色と違えば、見て書いた羽色
        $by = $this->observed['source'] ?? null; $key = (string)($this->observed['baseColor'] ?? '');
        $this->observed = AgapornisLoci::lookRecord($key, $by === AgapornisLoci::LOOK_BY['genotype'] && $this->observedFromGenotype()['baseColor'] !== $key ? null : $by);
        $this->refused += AgapornisLoci::eyeRefused((string)($this->observed['baseColor'] ?? ''), $eye);
        // 羽色を書いていなくても、全部の座位が分かっていれば、登録画面と同じく羽色が決まる
        if ($key === '' && $this->phenotype === '' && !isset($this->refused['colour_unknown']) && $this->genotype && !$this->unknown()) $this->observed = $this->observedFromGenotype();
        // 「不明」の一覧は、いつも書く（一覧の無い記録を、登録の中に入れない）
        $this->markUnknown(array_values($loci));
        return $written;
    }

    /**
     * 記録の、座位の欄でない所（「不明」の一覧・見た目に出ていない座位の一覧・連鎖する組・相の印・並べ方の割合）のうち、決まった形でないものを外し、$written（知らせ）に積む。
     * 形の表は下の $shapes だけに書く（以前は形を見ず、読めない組は黙って捨てるか、そのまま登録に残した）
     */
    private function dropShapeless(array &$written): void
    {
        $say = function (string $at, $v) use (&$written): void { $written[] = $at . ': ' . AgapornisLoci::brief($v); };
        $list = function (string $at, $v) use ($say): ?array {
            if (!is_array($v)) { $say($at, $v); return null; }
            foreach (array_filter($v, fn($l) => !is_string($l) || !isset(AgapornisLoci::LOCI[$l])) as $l) $say($at, $l);
            return array_values(array_filter($v, fn($l) => is_string($l) && isset(AgapornisLoci::LOCI[$l])));
        };
        // 決まった名前の欄だけを持つ表。$ok(欄, 値) が偽の欄は外す
        $table = function (string $at, $v, array $names, callable $ok) use ($say): ?array {
            if (!is_array($v)) { $say($at, $v); return null; }
            foreach ($v as $k => $x) if (!in_array((string)$k, $names, true) || !$ok($x)) { if ($x !== null) $say($at . '.' . AgapornisLoci::brief($k), $x); if ($x !== null || !in_array((string)$k, $names, true)) unset($v[$k]); }
            return $v ?: null;
        };
        $shapes = [AgapornisLoci::RECORD_UNKNOWN_LOCI => $list, AgapornisLoci::RECORD_UNSEEN_LOCI => $list,
            AgapornisLoci::RECORD_PHASE_WEIGHTS => fn($at, $v) => $table($at, $v, array_keys(AgapornisLoci::LINKAGE_GROUPS), [GeneticsCalculator::class, 'isPhaseRows'])];
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) {
            $shapes[$group] = fn($at, $v) => $table($at, $v, $cfg['fields'], 'is_array');
            $shapes[$cfg['flag']] = function (string $at, $v) use ($say): ?bool { if (!is_bool($v)) $say($at, $v); return is_bool($v) ? $v : null; };
        }
        foreach ($shapes as $key => $read) {
            if (!isset($this->genotype[$key])) continue;
            $this->genotype[$key] = $read($key, $this->genotype[$key]);
            if ($this->genotype[$key] === null) $this->genotype = isset(AgapornisLoci::LINKAGE_GROUPS[$key]) ? GeneticsCalculator::dropPhase($this->genotype, $key) : array_diff_key($this->genotype, [$key => 1]);
        }
        // 「不明」と書いた座位に、値も書いてある: 値は使わない
        foreach (GeneticsCalculator::saidUnknown($this->genotype) ?? [] as $l) if (!in_array($v = $this->genotype[$l] ?? '', ['', '?', AgapornisLoci::UNSAID], true)) $say($l, $v);
    }

    /**
     * 座位の欄とハプロタイプの値が食い違う座位・メスに2本書かれた Z が食い違う座位: どちらが正しいか分からないので、両方を外し、$loci（不明にする座位）と $written（知らせ）に積む
     */
    private function dropDisagreeing(array &$loci, array &$written): void
    {
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) {
            if (!is_array($this->genotype[$group] ?? null)) continue;
            foreach ($cfg['loci'] as $l) {
                $on = array_values(array_filter(array_map(fn($f) => $this->genotype[$group][$f][$l] ?? null, $cfg['fields']), fn($v) => is_string($v) && $v !== ''));
                if (!$on) continue;
                $one = AgapornisLoci::isSexLinkedGroup($group) && AgapornisLoci::hasOneZ($this->sex, !empty($this->genotype[$group][$cfg['fields'][1]]));
                $field = (string)(GeneticsCalculator::writtenValue($this->genotype, $l) ?? ''); $al = self::info($l, AgapornisLoci::ofSex($l, $field, $this->sex) ?? $field)['alleles'] ?? null; $told = $one ? array_unique($on) : $on;
                if (count($told) > ($one ? 1 : 2) || ($al !== null && ($one ? array_values($told) !== $al : array_diff($told, $al) || (count($told) === 2 && array_count_values($told) != array_count_values($al))))) {
                    $written[] = $l . ': ' . implode(AgapornisLoci::JOINS['any'], array_filter([$field, implode(AgapornisLoci::JOINS['list'], $on)], fn($x) => $x !== '')); $loci[$l] = $l;
                    unset($this->genotype[$l]); foreach ($cfg['fields'] as $f) if (is_array($this->genotype[$group][$f] ?? null)) unset($this->genotype[$group][$f][$l]);
                }
            }
        }
    }

    /** 座位を「不明」にする（値を消し、一覧に入れる） */
    private function markUnknown(array $loci): void
    {
        $unknown = [...$this->unknown(), ...$loci];
        $this->genotype = GeneticsCalculator::listUnknown($this->genotype, $unknown);
    }

    /**
     * 家系図の入力画面で直した遺伝子型。直した欄だけを反映し、ほかは元の記録のまま残す。
     * 直した座位を含む連鎖群のハプロタイプ・相・相の確率は、直した値と食い違うので捨てる。
     * @param array $values 座位 → 画面の値（'' は不明）
     * @param string[] $changed 直した座位
     * @param string $sex 直したあとの性別（替わったら、伴性の座位も画面の値にする）
     */
    public function edit(array $values, array $changed, string $sex): array
    {
        $value = function (string $l) use ($values, $changed, $sex): string {
            $written = $values[$l] ?? '';
            if ($written === '') return '';
            $read = is_string($written) ? AgapornisLoci::ofSex($l, $written, $sex) : null;
            if ($read === null && in_array($l, $changed, true)) throw new InvalidArgumentException('invalid genotype');   // 登録の表（BirdForm）と同じ断り。直していない欄は、性別を替えたので成り立たなくなった値
            return $read ?? '';
        };
        $touched = array_values(array_filter(array_keys(AgapornisLoci::LOCI),
            fn($l) => in_array($l, $changed, true) || ($sex !== $this->sex && AgapornisLoci::isSexLinked($l))));
        $out = $this->genotype;
        foreach ($touched as $l) $out = GeneticsCalculator::withLocus($out, $l, $value($l), $this->sex);
        return !$this->genotype && !array_filter($values) ? [] : $out;   // 何も書いていない個体に、「全部不明」の表を作らない
    }

    /** 羽色の記録。無ければ、羽色は分からない */
    public function look(): array { return $this->observed ?? ['baseColor' => '']; }
    /** 遺伝子型の記録 */
    public function table(): array { return $this->genotype; }

    /** 羽色は、遺伝子型から導いたものか */
    public function derived(): bool
    {
        return ($this->observed['source'] ?? '') === AgapornisLoci::LOOK_BY['genotype'];
    }

    /**
     * 問いの種類 records の1件の答え。
     * @param array $in bird（記録）・do: view（読むだけ）/ import（外部のファイルの記録）/ colour（外部のファイルの記録と同じに読んだうえで、羽色の記録を遺伝子型から作る）
     */
    public static function answer(array $in): array
    {
        $bird = new self(is_array($in['bird'] ?? null) ? $in['bird'] : []);
        $do = $in['do'] ?? 'view';
        if (!in_array($do, ['view', 'import', 'colour'], true)) throw new InvalidArgumentException('unknown do: ' . AgapornisLoci::brief($do));
        if ($do === 'view') {   // 読むだけの記録の見た目は、ほかの問い（ASKS の look）と同じ読み方
            return ['view' => $bird->view()];
        }
        $unreadable = $bird->import();
        if ($do === 'colour') [$bird->observed, $bird->renamed] = [$bird->observedFromGenotype(), true];
        return ['record' => $bird->record(), 'unreadable' => $unreadable, 'ignored' => $bird->ignored, 'refused' => (object)$bird->refused, 'view' => $bird->view()];
    }

    /** 保存する記録（JSON にしたとき、空の表が配列にならないようにする） */
    public function record(): array
    {
        return ['genotype' => self::asObject($this->genotype), 'observed' => (object)($this->observed ?? []), 'renamed' => $this->renamed];
    }

    /** 空の表を {} にする。座位の一覧だけは配列のまま */
    public static function asObject(array $genotype): object
    {
        foreach ($genotype as $key => $value) {
            if (!is_array($value) || in_array($key, [AgapornisLoci::RECORD_UNKNOWN_LOCI, AgapornisLoci::RECORD_UNSEEN_LOCI], true)) continue;
            foreach ($value as $k => $v) if ($v === []) $value[$k] = (object)[];
            $genotype[$key] = $value ?: (object)[];
        }
        return (object)$genotype;
    }
}

/**
 * Api - 画面からの問い合わせの受け口。問い合わせの種類・受け取る欄・返す欄は、ここだけが決める。
 *
 * サーバーの口は HTTP（形式・版・失敗の番号）だけを受け持ち、中身はすべて answer() に渡す。検査も同じ口に聞く。
 * 知らない種類・知らない欄・型の違う値は、読み飛ばさずに断る（以前は、知らない種類を家系図の推定として計算し、綴りの違う欄を「書かれていない」と読んでいた）。
 */
final class Api
{
    /** 個体の記録。observed は羽色の観察、genotype は座位 → 遺伝子型と連鎖する組のハプロタイプ */
    private const BIRD = ['sex' => 'text', 'observed' => 'look', 'genotype' => 'table'];
    /** 血縁を数える個体の記録。番号はこの問い合わせの中だけのもの。pedigree は父母だけ（その上の祖先は、祖先の記録が持つ）、blank は、名前の分からない祖先 */
    private const KIN = self::BIRD + ['id' => 'any', 'pedigree' => ['sire' => 'any', 'dam' => 'any'], 'inbreedingGen' => 'any', 'blank' => 'flag'];

    /** 種類 → 受け取る欄と、その型。名前のうしろの [] は並び、! は省けない欄。欄の名前は、送る側（JS）と同じ */
    public const ASKS = [
        // 登録画面の入力と CSV の行: 羽色と遺伝子型の照合・相の並べ方・相の推定（BirdForm）。birds は、この個体（id）と近い親子の記録
        'form' => ['items[]!' => ['sex' => 'text', 'known' => 'table', 'unknown' => 'list', 'unseen' => 'flag', 'colour' => 'text', 'darkness' => 'any', 'eyeColor' => 'any',
            'choices' => 'table', 'stored' => 'table', 'id' => 'any', 'birds[]' => self::KIN]],
        // 登録した個体の、連鎖する座位の並べ方を親子の記録から求めて入れた遺伝子型（KinPhases）
        // 父母の2羽（id と mate）なら、並べ方の組の重み（pair）も
        'phases' => ['id' => 'any', 'mate' => 'any', 'birds[]!' => self::KIN],
        // 個体の記録を読む・外部のファイルの記録を受け入れる（BirdRecord）。記録は、ファイルに書かれていたまま受ける
        'records' => ['items[]!' => ['do' => 'text', 'bird!' => ['sex' => 'any', 'genotype' => 'any', 'observed' => 'any', 'phenotype' => 'any']]],
        // 家系図の入力画面: 直した座位だけを記録の遺伝子型に反映する（BirdForm::edited）
        'genotype' => ['bird!' => ['sex' => 'text', 'genotype' => 'table', 'observed' => 'look'], 'values' => 'table', 'changed' => 'list', 'sex' => 'text', 'colour' => 'text'],
        // 親子の組が、遺伝として成り立つか（FamilyEstimatorV3）。broods は同じ父母の子たち
        'checkConsistency' => ['trios[]' => ['sire!' => self::BIRD, 'dam!' => self::BIRD, 'child!' => self::BIRD], 'broods[]' => ['sire!' => self::BIRD, 'dam!' => self::BIRD, 'children[]!' => self::BIRD]],
        // 組の評価: 近交係数・交配の可否・健康の規則（PairEvaluator）。plan は、これから組ませるか（false は、もう起きた交配の記録）
        'pair' => ['sire!' => self::KIN, 'dam!' => self::KIN, 'birds[]' => self::KIN, 'plan!' => 'flag'],
        // 登録した個体と目標の色から、繁殖計画を立てる（BreedingPlan）。away は、もう組に使えない個体（血縁だけを数える）
        'plan' => ['birds[]!' => self::KIN + ['away' => 'flag'], 'targetKey!' => 'text'],
        // 家系図の推定（FamilyEstimatorV3）。individual は、同じ1羽が2か所に居るときの番号
        'infer' => ['target!' => 'text', 'birds[]!' => self::BIRD + ['position!' => 'text', 'individual' => 'any']],
    ];

    /** 家系図の推定の答えのうち、画面が読む欄。名前 => 欄の一覧 は、その中の欄だけ。名前のうしろの [] は、1件ごとの欄（並びと、組の名前を鍵にした表） */
    private const INFERENCE = [
        'loci[]' => ['locusKey', 'candidates[]' => ['genotype', 'percent'], 'inconsistent', 'excuse', 'hiddenPossible', 'priorSensitive'],
        'linkage',   // 欄は GeneticsCalculator::phaseAnswer が決める（登録の画面と同じ形）
        'testBreedings[]' => ['loci', 'recommendationKey', 'expectedResultKey', 'noteKeys', 'params', 'trials[]' => ['locus', 'minOffspring', 'chance']],
        'inputIssues[]' => ['position', 'locus', 'value'],
        'clashing',
        'lookless',
        'confidence' => ['inconsistentLoci', 'meanLocusText', 'allLociText', 'allLociExact', 'allLociAbout', 'jointTop' => self::TOP, 'sexTop' => self::TOP],
    ];
    private const TOP = ['sex', 'loci', 'genotypes', 'percent'];

    /** 繁殖計画の答え（BreedingPlan::make）の欄と、その意味。画面が読むのは、この表の欄だけ */
    private const PLAN = [
        'errors',           // 目標の羽色の名前が無い
        'error',            // need_both_sex | target_pairs_too_close（目標の出る組はあるが、近すぎる）| all_pairs_too_close（目標は出ず、組める組も無い）| null
        'males', 'females', // 使える雄・雌の数
        'oneGeneration',    // いまの組のどれかから目標の子が出る計画か
        'combinationOnly',  // 座位ごとには出るが、1組でそろわない
        'missing[]' => ['locus', 'status', 'alleles', 'maybe'],   // 足りない座位。status は absent | needs_generation | unknown
        'wanted',           // 目標に、野生型でない遺伝子型が要る座位
        'mixed',            // 目標の羽色が、見た目ではほとんど見分けられない組み合わせなら、その座位
        'candidates',       // 目標の子（間の世代では、要る遺伝子を持つ子。要る変異を受け持たない組も使う計画では、認められる組の全部）が出る組の数。出した組より多ければ、省いたことを言う
        // 組（1世代で出るなら最終世代、出ないなら間の世代）。male・female は個体の番号、percent・range は確率の文字と幅、f は近交係数、health は PairEvaluator::judge、
        // ifUnknown は「不明」の座位しだいで当てはまる注意、kinUnsure は確かめていない組の印、optimal は勧める組か（最終世代だけ）、phaseOpen は確率が相の並べ方の平均か、
        // assumed・named・averaged は確率の前提（BreedingPlan::basis）、carries・sexPercent は間の世代で残す子が持つものと、性別ごとの割合
        'pairs[]' => ['male', 'female', 'percent', 'range', 'sexPercent', 'f', 'health', 'ifUnknown', 'kinUnsure', 'optimal', 'phaseOpen', 'assumed', 'named', 'averaged', 'carries'],
        'blocked',          // 間の世代の組が1つも出せないとき、健康の規則と血縁で外した組の数
        'limited',          // 外した組のどれも、理由が続けがけの上限か
        'relatedness',      // 間の世代の2組の子どうしの血縁（related | half_siblings | null）。近さは finalF、重さは finalHealth の kin
        'finalF',           // 最終世代の近交係数（1番目の組の子と2番目の組の子の値。組が1つなら、その子どうし。子を手持ちの1羽に掛ける計画なら、その子と手持ちの値）| null
        'siblingF',         // 同じ組の子どうしを掛けたときの値（組ごと）| null
        'finalHealth',      // 最終の組の健康の評価（judge の答えと、carriers・ifUnknown: BreedingPlan::finalHealth）| null
        'mate',             // 足りない遺伝子が残るとき、目標の遺伝子をそろえた1羽を迎えて掛ければ、1世代で目標の出る手持ちの個体の番号 | null
        'finalParents',     // 最終の組 [性別 => ['pair' => 何番目の組の子か（手持ちの個体なら 'bird' => 番号）, 'carries']]。導入が要るときは null
        'finalStop',        // その最終の組では終われない理由。later（まだ目標が出ない）| related（計画で認める近交係数を越える）| null
        'onlyRelated',      // 1世代で出る組は、どれも血縁が近すぎるので、間に1世代をはさむ計画か
        'onlyBarred',       // 同じく、どれも健康の規則で交配できないので、はさむ計画か
        'generations', 'atLeast',   // 目標までに要る世代の数と、それが「少なくとも」の数か
        'advice',           // 新しい血を入れる助言の鍵（2世代以上の計画だけ）
        'kinUnsure',        // 最後の世代の近交係数を、確かめたものと見せてよいか
        // 組の評価（PairEvaluator::evaluate）と同じ名前の断り。中身は個体の番号
        'clashing',         // 出した組に居る、羽色と遺伝子型の記録が食い違う個体
        'unrecorded', 'halfRecorded',   // 父母の記録が無い個体・片方の親だけが不明な個体（近交係数は、血縁が無いと仮定した値）
        'sharedParents',    // 不明な親が同じ個体かもしれない2羽の一覧（間の世代では、その子どうしを掛ける2組の4羽も）
        'ancestorF',        // 先祖の不明な親が同じ1羽だったときの近交係数（いちばん高いもの。健康の区切りを越える組だけ）| null
    ];

    /** 答えから、挙げた欄だけを取り出す（無い欄は、無いまま。null は null のまま） */
    private static function pick(array $from, array $fields): array
    {
        $out = [];
        foreach ($fields as $name => $sub) {
            $key = is_array($sub) ? rtrim($name, '[]') : $sub;
            if (!array_key_exists($key, $from)) continue;
            $value = $from[$key];
            if (is_array($sub) && $value !== null) $value = $key === $name ? self::pick($value, $sub) : array_map(fn($row) => self::pick($row, $sub), $value);
            $out[$key] = $value;
        }
        return $out;
    }

    /**
     * 問い合わせ1件の答え。断る入力は InvalidArgumentException（サーバーの口が 400 にする）
     * @param mixed $in 送られた JSON（連想配列）
     */
    public static function answer($in): array
    {
        $action = is_array($in) ? ($in['action'] ?? null) : null;
        if (!is_string($action) || !isset(self::ASKS[$action])) throw new InvalidArgumentException('unknown action');
        unset($in['action']);
        return self::$action(self::read($in, self::ASKS[$action], $action));
    }

    /** 並びの件数の上限。1つの家系図で決まるものだけ（登録・表の行・計画の個体・登録の中のきょうだいに上限は無い。重さは、計算の時間の上限が止める） */
    private static function most(string $list): int
    {
        return array_fill_keys(['checkConsistency.trios', 'checkConsistency.broods', 'infer.birds'], AgapornisLoci::mapBirds())[$list] ?? PHP_INT_MAX;
    }

    /** 表どおりの欄だけを、型を確かめて取り出す。null は、書かれていないのと同じ */
    private static function read($in, array $fields, string $at): array
    {
        if (!is_array($in)) throw new InvalidArgumentException("$at must be an object");
        $out = $names = [];
        foreach ($fields as $field => $type) {
            $name = rtrim($field, '[]!'); $names[] = $name; $many = strpos($field, '[]') !== false; $value = $in[$name] ?? null; $here = "$at.$name";
            if ($value === null) {
                if (substr($field, -1) === '!') throw new InvalidArgumentException("$here is required");
                continue;
            }
            if ($many && !is_array($value)) throw new InvalidArgumentException("$here must be a list");
            if ($many && count($value) > self::most($here)) throw new InvalidArgumentException("too many $here");
            $out[$name] = $many ? array_map(fn($v) => self::read($v, $type, $here), array_values($value)) : (is_array($type) ? self::read($value, $type, $here) : self::value($value, $type, $here));
        }
        if ($extra = array_diff(array_map('strval', array_keys($in)), $names)) throw new InvalidArgumentException($at . ' has an unknown field: ' . AgapornisLoci::brief(reset($extra)));
        return $out;
    }

    private static function value($v, string $type, string $at)
    {
        if ($type === 'any') return $v;
        if ($type === 'look') return AgapornisLoci::observedInput($v);   // 羽色・濃さは文字だけを受け、羽色の名前は羽色のキーにそろえる
        $row = is_array($v) && array_keys($v) === array_keys(array_keys($v));   // 番号順の並び。空の表は、JSON では空の並びになる
        if (!['text' => is_string($v), 'flag' => is_bool($v), 'table' => is_array($v) && (!$row || !$v), 'list' => $row][$type]) throw new InvalidArgumentException("$at must be a $type");
        return $v;
    }

    private static function form(array $in): array
    {
        return ['items' => array_map(function ($i) {
            $form = new BirdForm($i); $id = $i['id'] ?? null; $kin = new KinPhases(self::flock($form->among($i['birds'] ?? [], $id)));
            return $form->answer($i['choices'] ?? [], $i['stored'] ?? [], ['own' => $kin->own($id), 'family' => $kin->family($id)]);
        }, $in['items'])];
    }

    private static function phases(array $in): array
    {
        $kin = new KinPhases(self::flock($in['birds'])); $id = $in['id'] ?? null;
        return ['genotype' => BirdRecord::asObject($kin->genotype($id)), 'phases' => (object)$kin->open($id), 'pair' => (object)$kin->pair($id, $in['mate'] ?? null, array_keys(AgapornisLoci::LINKAGE_GROUPS))];
    }

    private static function records(array $in): array
    {
        return ['items' => array_map(function (array $i): array {
            $answer = BirdRecord::answer($i);
            // 羽色と遺伝子型の食い違いは、直し終わった記録で見る（直す前の記録で見ると、直した所まで食い違いと知らせる）
            return $answer + (($i['do'] ?? '') === 'import' && GeneticsCalculator::recordClashes(['sex' => $i['bird']['sex'] ?? ''] + $answer['record']) ? ['clash' => true] : []);
        }, $in['items'])];
    }

    private static function genotype(array $in): array
    {
        return BirdForm::edited($in);
    }

    private static function checkConsistency(array $in): array
    {
        $trios = $in['trios'] ?? []; $broods = $in['broods'] ?? []; $estimator = new FamilyEstimatorV3();
        return [
            'results' => array_map(fn($t) => $estimator->checkOffspringConsistency(self::member($t['sire']), self::member($t['dam']), self::member($t['child'])), $trios),
            // 1羽ずつの確かめでは言えない、合わない座位
            'broods' => array_map(fn($b) => $estimator->checkBroodConsistency(self::member($b['sire']), self::member($b['dam']), array_map([self::class, 'member'], $b['children'])), $broods),
        ];
    }

    private static function pair(array $in): array
    {
        return (new PairEvaluator(self::flock($in['birds'] ?? [])))->evaluate($in['sire'], $in['dam'], $in['plan']);
    }

    /**
     * 個体の一覧を、番号ごとに1羽にしたもの。番号が同じで中身の違う記録は断る: 後ろの1羽だけで黙って答えない（家系図の「1つの位置に2羽」と同じ）。
     * 以前は、計画が落ちるか同じ組を2度出し、組の評価と相の推定は後ろの1羽だけで答えた
     */
    private static function flock(array $birds): array
    {
        $seen = []; $out = [];
        foreach ($birds as $b) {
            $id = is_array($b) ? GeneticsCalculator::birdId($b['id'] ?? null) : null;
            if ($id === null) { $out[] = $b; continue; }
            $k = "id $id";   // 番号そのものを配列の鍵にすると、数字だけの番号が整数になる。1件ごとに全部の番号を並べ直さない
            if (!isset($seen[$k])) { $seen[$k] = self::ordered($b); $out[] = $b; continue; }
            // 型も値も同じときだけ、同じ記録（!= は、"7" と "07"・0 と false を同じと読み、並びの先の1羽だけで黙って答えた）。鍵の並びだけが違う記録は、同じ記録
            if ($seen[$k] !== self::ordered($b)) throw new InvalidArgumentException('two birds with one id');
        }
        return $out;
    }

    /** 鍵の順にそろえた表（中の表も）。並びの順は変えない */
    private static function ordered($v)
    {
        if (!is_array($v)) return $v;
        $v = array_map([self::class, 'ordered'], $v);
        if (array_keys($v) !== array_keys(array_keys($v))) ksort($v, SORT_STRING);
        return $v;
    }

    private static function plan(array $in): array
    {
        return self::pick((new BreedingPlan(self::flock($in['birds']), $in['targetKey']))->make(), self::PLAN);
    }

    private static function infer(array $in): array
    {
        $map = ['offspring' => []];
        foreach ($in['birds'] as $bird) {
            $at = $bird['position']; $child = AgapornisLoci::childIndex($at);
            if ($child === null && !AgapornisLoci::isAncestor($at)) throw new InvalidArgumentException('unknown position');
            if (isset($map[$at]) || $child !== null && isset($map['offspring'][$child])) throw new InvalidArgumentException('two birds at one position');   // 後ろの1羽だけで黙って答えない
            if ($child !== null) $map['offspring'][$child] = self::member($bird); else $map[$at] = self::member($bird);
        }
        // 証拠になるのは、対象の祖先・子孫と、（子が居れば）父母・きょうだい。つがう相手だけでは、何も分からない
        $relative = fn(string $at): bool => $at !== $in['target'] && (AgapornisLoci::childIndex($at) !== null || AgapornisLoci::childIndex($in['target']) !== null
            || AgapornisLoci::isAbove($at, $in['target']) || AgapornisLoci::isAbove($in['target'], $at));
        if (!array_filter(array_column($in['birds'], 'position'), $relative)) throw new InvalidArgumentException('need_two');
        $answer = (new FamilyEstimatorV3())->estimate($map, $in['target']);
        foreach ($answer['linkage'] ?? [] as $group => $row) $answer['linkage'][$group] = ['loci' => $row['loci'], 'recorded' => $row['recorded']] + GeneticsCalculator::phaseAnswer($row);
        return self::pick($answer, self::INFERENCE);
    }

    /** 家系図の1羽。羽色から遺伝子型を補わない */
    private static function member(array $bird): array
    {
        return ['sex' => in_array($bird['sex'] ?? null, AgapornisLoci::SEXES, true) ? $bird['sex'] : AgapornisLoci::UNSAID, 'individual' => $bird['individual'] ?? null,
            'phenotype' => $bird['observed'] ?? [], 'genotype' => $bird['genotype'] ?? []];
    }
}

/**
 * 画面と検査に渡す、遺伝の定数の一覧（JS の定数の名前 => 値）。どの表を渡すかは、ここだけが決める。
 * 画面と検査は、ページの定数の一覧を通して、これをそのまま使う（同じ注入を何か所にも書くと、画面の表だけが欠けても検査が気づかない）
 */
final class PageData
{
    /** 画面の一覧（並びどおり）: 画面の名前 => 印。印は、入口・見出し・ボタン・アプリ内 README のどこでも同じ。呼び名は、辞書の tab_〈画面の名前〉（一言は tab_〈画面の名前〉_func） */
    public const TABS = ['birddb' => '🗂️', 'health' => '🛡️', 'planner' => '🎯', 'pathfinder' => '🧭', 'feasibility' => '🧬', 'estimator' => '🔬', 'family' => '👨‍👩‍👧‍👦'];
    /** 画面の印: 組の注意の重さ（AgapornisLoci::SEVERITIES と、注意の無い safe）・「目標・対象」・注意・説明・断り・分からない（caution・info・refused・unsure）・欄から外す（remove）。辞書の文には {mark:〈鍵〉} で入れる。色は style.css の risk-（重さ）、呼び名は辞書の risk_（重さ） */
    public const MARKS = ['critical' => '🚫', 'high' => '⚠️', 'moderate' => '⚡', 'safe' => '✓', 'target' => '🎯', 'caution' => '⚠️', 'info' => 'ℹ️', 'refused' => '⛔', 'unsure' => '❓', 'remove' => '×'];
    /** 消える知らせの種類 → 読み上げの役。色は画面の書式が決める。画面は、ここに無い種類の知らせを出せない */
    public const TOASTS = ['info' => 'status', 'success' => 'status', 'error' => 'alert'];
    /** 計算の名前（URL の action）→ 答えを出す画面（TABS の鍵） */
    public const PAGE_OF = ['calculate' => 'feasibility', 'calculate_csv' => 'feasibility', 'pathfind' => 'pathfinder', 'estimate' => 'estimator'];
    /** 知らせの箱に付けてよい印。色は画面の書式が決める（呼ぶ側は、印のほかに色を選べない） */
    public const NOTICES = ['caution', 'info', 'refused', 'unsure'];
    public static function icon(string $tab): string { return self::TABS[$tab]; }

    /** 値の無い欄の書き方: unknown は「分かっていない」、empty は「書かれていない・値が出ない」 */
    public const NONE = ['unknown' => '?', 'empty' => '—'];
    /** 世代ごとの呼び名（辞書の鍵）: 本鳥、父母、祖父母…。登録の欄と血統書が使う */
    public const GENERATION_NAMES = ['cert_subject', 'parents', 'grandparents', 'great_grandparents', 'cert_great_great_grandparents'];

    /**
     * 1つの言語の辞書の全部の文に、正本の事実と、同じ言語の画面の言葉を差し込む。辞書は、ここだけを呼ぶ。
     * GeneticsCalculator::fillText の印のほかに読む印は、下の $facts
     * @param array $screen 画面の辞書（空なら $dict 自身）
     */
    public static function fill(array $dict, string $lang, int $languages, string $thousands, array $screen = []): array
    {
        $ui = fn(string $prefix, array $keys): string => implode(AgapornisLoci::JOINS['any'], array_map(fn($k) => '{ui:' . $prefix . $k . '}', $keys));
        $up = array_slice(self::GENERATION_NAMES, 2, AgapornisLoci::ANCESTOR_DEPTH - 1);
        $kins = array_filter(PairEvaluator::kinFacts(), fn($row) => $row['f'] > 0);
        $facts = ['{LANGS}' => (string)$languages, '{CERT_GENERATIONS}' => implode('/', self::certificateGenerations()), '{ANCESTORS}' => $ui('', $up), '{ANCESTOR_TOP}' => $ui('', [end($up)]), '{AWAY}' => $ui('status_', AgapornisLoci::AWAY_STATUSES),
            '{KINS}' => implode(AgapornisLoci::JOINS['any'], array_map(fn($kin, $row) => '{ui:kin_' . $kin . '} ' . AgapornisLoci::withSign(AgapornisLoci::percentF($row['f'])), array_keys($kins), $kins))];
        foreach (self::MARKS as $key => $mark) $facts += ["{mark:$key}" => $mark];
        foreach (self::NONE as $key => $mark) $facts += ["{none:$key}" => $mark];
        foreach (PairEvaluator::kinFacts() as $kin => $row) $facts += ["{f:$kin}" => AgapornisLoci::percentF($row['f']), "{risk:$kin}" => '{ui:risk_' . $row['level'] . '}'];
        foreach (PairEvaluator::kinLevels() as $level => $names) $facts += ["{kin:$level}" => $ui('kin_', $names)];
        foreach ($dict as $key => $text) $dict[$key] = GeneticsCalculator::fillText(preg_replace_callback('/\{estimate:(\w+)\}/', fn($m) => self::estimateExample($m[1]), strtr($text, $facts)), $lang, $thousands);
        $screen = $screen ?: $dict;
        return array_map(fn($text) => GeneticsCalculator::fillText($text, $lang, $thousands, $screen), $dict);
    }

    /**
     * 説明に出す、家系推定の例の答え（推定そのものを呼ぶ）: その座位の候補と確率。
     * 見た目の紛れる座位（LOOKALIKE_LOCI）は、ダークグリーン × グリーンの、グリーンの子がいる父。ほかは、グリーンどうしの、グリーンの子
     */
    private static function estimateExample(string $locus): string
    {
        $wild = AgapornisLoci::wildColour(); $twin = in_array($locus, AgapornisLoci::LOOKALIKE_LOCI, true);
        $bird = fn(string $sex, string $colour) => ['sex' => $sex, 'phenotype' => ['baseColor' => $colour], 'genotype' => []];
        $family = ['sire' => $bird('male', $twin ? AgapornisLoci::findColorKey([AgapornisLoci::DARKNESS_LOCUS => AgapornisLoci::canonicalGenotypes(AgapornisLoci::DARKNESS_LOCUS)['male'][1]]) : $wild), 'dam' => $bird('female', $wild), 'offspring' => [$bird('male', $wild)]];
        $row = array_column((new FamilyEstimatorV3())->estimate($family, $twin ? 'sire' : AgapornisLoci::childPlace(0))['loci'], null, 'locusKey')[$locus];
        return implode(AgapornisLoci::JOINS['any'], array_map(fn($c) => '<code>' . $c['genotype'] . '</code> ' . AgapornisLoci::withSign($c['percent']), $row['candidates']));
    }

    /** 血統書に描く世代の数（本鳥を含む）の選び。先頭が、開いたときの値。大きいほうは、呼び名のある世代の全部 */
    public static function certificateGenerations(): array { return [3, count(self::GENERATION_NAMES)]; }

    /** 説明に出す、計画の世代数の例 [世代数 => 色のキーの一覧]（世代数は計画そのものから） */
    public static function generationExamples(): array
    {
        $out = [];
        foreach (AgapornisLoci::GENERATION_EXAMPLES as $key) $out[(new PathFinder())->findPath($key)['minGenerations']][] = $key;
        ksort($out);
        return $out;
    }

    /** 祖先の位置 → その名前を作る辞書の鍵 ['line' => 父方・母方（祖父母までは null）, 'names' => [順につなぐ鍵]]。文にするのは画面の1か所だけ */
    public static function ancestorNames(): array
    {
        $own = ['sire' => 'sire', 'dam' => 'dam', 'sire_sire' => 'paternal_gf', 'sire_dam' => 'paternal_gm', 'dam_sire' => 'maternal_gf', 'dam_dam' => 'maternal_gm'];
        $line = ['sire' => 'paternal_line', 'dam' => 'maternal_line']; $third = ['sire_sire' => 'gf_father', 'sire_dam' => 'gf_mother', 'dam_sire' => 'gm_father', 'dam_dam' => 'gm_mother'];
        $out = [];
        foreach (AgapornisLoci::ancestorPlaces() as $place) {   // もっと上の世代は、その子の名前に「父」「母」をつなぐ
            [$below, $side] = AgapornisLoci::placeStep($place); $steps = AgapornisLoci::placeSteps($place); $first = array_shift($steps); $rest = AgapornisLoci::placeOf($steps);
            $out[$place] = isset($own[$place]) ? ['line' => null, 'names' => [$own[$place]]] : ['line' => $line[$first], 'names' => isset($third[$rest]) ? [$third[$rest]] : [...$out[$below]['names'], $side]];
        }
        return $out;
    }

    /** 画面が GenoDataで引く事実。計算の答え（羽色・相・血縁・健康・計画）はサーバーが返すので、その元の表は渡さない */
    private static function genotypes(): array
    {
        $health = AgapornisLoci::healthRules();
        return [
            'ancestors' => AgapornisLoci::ancestorPlaces(), 'parents' => AgapornisLoci::PARENTS, 'placeSex' => AgapornisLoci::placeSex(), 'childPlace' => AgapornisLoci::CHILD_PLACE, 'sexMarks' => AgapornisLoci::SEX_MARKS,
            'darknessByDark' => AgapornisLoci::genotypeData()['darknessByDark'], 'darknessLocus' => AgapornisLoci::DARKNESS_LOCUS, 'darknessWords' => AgapornisLoci::darknessWords(), 'unsaid' => AgapornisLoci::UNSAID,
            'lookFields' => AgapornisLoci::LOOK_FIELDS, 'ofSex' => AgapornisLoci::sexForms(), 'zKinds' => AgapornisLoci::zKinds(), 'sexesByZ' => AgapornisLoci::sexesByZ(), 'joins' => AgapornisLoci::JOINS, 'nameLanguages' => AgapornisLoci::NAME_LANGUAGES, 'percentSign' => AgapornisLoci::PERCENT_SIGN,
            'recordUnknownLoci' => AgapornisLoci::RECORD_UNKNOWN_LOCI, 
            'health' => ['severities' => $health['severities'], 'kin' => PairEvaluator::kinLevels(), 'lineages' => self::only($health['lineages'], ['name', 'over'])],   // 規則の数は、judge の答えの中だけ
            'fSpare' => AgapornisLoci::F_SPARE, 'maxOffspring' => AgapornisLoci::MAX_OFFSPRING, 'maxMapBirds' => AgapornisLoci::mapBirds(), 'briefChars' => AgapornisLoci::BRIEF_CHARS, 'maxInbreedingGen' => AgapornisLoci::MAX_INBREEDING_GEN, 'awayStatuses' => AgapornisLoci::AWAY_STATUSES, 'fDigits' => AgapornisLoci::F_DIGITS,
        ];
    }

    /** 表の各行の、挙げた欄だけ */
    private static function only(array $table, array $fields): array
    {
        return array_map(fn($row) => array_intersect_key($row, array_flip($fields)), $table);
    }

    /** URL の条件を、正本の書き方にそろえる。羽色・濃さ・相は、旧称や画面の名前・大文字で書いてあっても、欄と計算が同じ値を読む。読めない言葉はそのまま渡し、計算が断る */
    public static function asked(array $url): array
    {
        $fields = fn(string $what): array => array_map(fn($prefix) => GeneticsCalculator::fieldOf($prefix, GeneticsCalculator::INPUT_LOOK[$what]), [...array_keys(AgapornisLoci::PARENT_SIDES), GeneticsCalculator::ESTIMATE]);
        $colours = [...GeneticsCalculator::lookFields(), ...$fields('colour'), 'target']; $darkness = $fields('darkness');
        foreach (array_keys(AgapornisLoci::PARENT_SIDES) as $side) foreach (AgapornisLoci::LINKAGE_GROUPS as $cfg) $phases[] = GeneticsCalculator::fieldOf($side, $cfg['phase']);
        // 1つの値のはずの欄が並び（f_opaline[]=…）で来たら、読めない値として文字にする。空にすると、書いていない欄と同じに読んで計算してしまう
        $url = array_map(fn($v) => is_string($v) ? $v : json_encode($v, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), $url);
        foreach ($in = $url as $k => $v) {
            if (in_array($k, $colours, true)) $in[$k] = AgapornisLoci::colorKeyFromName($v);
            if (in_array($k, $phases, true)) $in[$k] = strtolower($v);
            if (in_array($k, $darkness, true)) $in[$k] = AgapornisLoci::darknessOf(['darkness' => $v]) ?? $v;   // 読めない言葉はそのまま渡し、計算が断る
        }
        return $in;
    }

    /** 配合の画面で父の相を選ぶ欄: 性染色体の組・送る欄の名前・組の座位・選び方 */
    public static function fatherPhase(): array
    {
        $group = current(array_filter(array_keys(AgapornisLoci::LINKAGE_GROUPS), [AgapornisLoci::class, 'isSexLinkedGroup'])); $cfg = AgapornisLoci::LINKAGE_GROUPS[$group];
        $sex = AgapornisLoci::sexOfPlace('sire'); $side = AgapornisLoci::parentSide($sex);
        return ['group' => $group, 'side' => $side, 'sex' => $sex, 'field' => GeneticsCalculator::fieldOf($side, $cfg['phase']), 'loci' => $cfg['loci'], 'choices' => AgapornisLoci::PHASES, 'none' => AgapornisLoci::UNSAID];
    }

    public static function constants(string $lang): array
    {
        return [
            'COLOR_LABELS' => AgapornisLoci::labels($lang),
            'COLOR_MASTER' => self::only(AgapornisLoci::colours(), [...AgapornisLoci::NAME_LANGUAGES, 'eye']),
            'GENERATION_NAMES' => self::GENERATION_NAMES,
            'MARKS' => self::MARKS, 'TOASTS' => self::TOASTS,
            'NONE' => self::NONE,
            'TABS' => array_map(fn($id) => ['id' => $id, 'icon' => self::TABS[$id]], array_combine(array_keys(self::TABS), array_keys(self::TABS))),
            'LOCI_MASTER' => self::only(AgapornisLoci::LOCI, ['name']),
            'PEDIGREE_DATA' => GenotypeEstimator::pedigreeData(),   // 血統書用（学術表記・記号の名前）
            'GENOTYPE_DATA' => self::genotypes(),
            'PARENT_MODES' => GeneticsCalculator::PARENT_MODES,
            'PARENT_MODE' => GeneticsCalculator::PARENT_MODE,
            'INPUT_LOOK' => GeneticsCalculator::INPUT_LOOK,
            'PARENT_RECORD' => GeneticsCalculator::PARENT_RECORD,
            'PARENT_REGISTER' => GeneticsCalculator::PARENT_REGISTER,
            'PAIR_PHASE' => GeneticsCalculator::PAIR_PHASE,
            'FATHER_PHASE' => self::fatherPhase(),
            'PARENT_SIDES' => array_keys(AgapornisLoci::PARENT_SIDES),
        ];
    }
}

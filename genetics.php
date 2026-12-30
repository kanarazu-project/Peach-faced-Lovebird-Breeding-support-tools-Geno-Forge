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
    /**
     * 座位の表。遺伝子型の一覧（genotypeOptions）・学術表記（notationOf）・独立な座位（independentLoci）は、この表から作る。
     * alleles: アレル → 番号。0 は野生型。並びは選択肢の順、番号は2つの変異を並べて書く順（tqaq・pldino）。
     * type: 見た目への出方だけ。AR 劣性・AD 優性・AID 不完全優性（伴性かは sex_linked、変異が2つ以上あるかは alleles が言う）。
     * symbol: 学術表記で変異アレルの前に付ける記号（伴性の座位は Z^。書かなければ無し）
     */
    public const LOCI = [
        'parblue' => ['name'=>['ja'=>'パーブルー','en'=>'Parblue'],'type'=>'AR','sex_linked'=>false,'symbol'=>'b^','alleles'=>['+'=>0,'aq'=>2,'tq'=>1]],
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
        'ino' => ['name'=>['ja'=>'INO','en'=>'INO'],'type'=>'AR','sex_linked'=>true,'alleles'=>['+'=>0,'pld'=>1,'ino'=>2]],
        'opaline' => ['name'=>['ja'=>'オパーリン','en'=>'Opaline'],'type'=>'AR','sex_linked'=>true,'alleles'=>['+'=>0,'op'=>1]],
        'cinnamon' => ['name'=>['ja'=>'シナモン','en'=>'Cinnamon'],'type'=>'AR','sex_linked'=>true,'alleles'=>['+'=>0,'cin'=>1]],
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
            if ($cfg['sex_linked']) $sexLinked[] = self::nameIn($cfg['name'], $lang);
            foreach (array_keys($cfg['alleles']) as $a) if ($a !== $base) $alleles[$a] = self::nameIn(self::alleleName($locus, (string)$a), $lang);
        }
        $pair = self::canonicalGenotype(self::SERIES_LOCUS, implode('', array_slice(self::mutantAlleles(self::SERIES_LOCUS), 0, 2)));
        return ['alleles' => $alleles, 'wild' => $wild, 'sexLinked' => $sexLinked,
            'pair' => [$pair, array_map(fn($a) => $alleles[$a], self::splitGenotype(self::SERIES_LOCUS, $pair))],
            'hen' => [self::wildGenotype(self::INO_LOCUS, 'female'), self::canonicalGenotype(self::INO_LOCUS, self::COLOR_NAME_INO_ALLELE . 'W')]];
    }

    /**
     * 座位ごとの遺伝子型の一覧と、その学術表記（LOCI から作る。欄を描くのは index.php の genotypeFields）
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
                $factors = $cfg['type'] === 'AID' ? self::FACTOR_NAMES[count(array_diff($pair, [$wild]))] ?? null : null;
                return [implode('', $pair), self::notationOf($locus, $pair) . ($factors === null ? '' : " ($factors)")];
            };
            if (!$cfg['sex_linked']) { $all[$locus] = ['options' => array_map($row, $pairs)]; continue; }
            $all[$locus] = ['male' => array_map($row, $pairs), 'female' => array_map(fn($a) => $row([$a, 'W']), [$wild, ...$mutants])];
        }
        return $all;
    }

    /** アレルの組の学術表記（血統書と選択肢が使う）。例: [+, aq] → +/b^aq、[ino, W] → Z^ino/W */
    private static function notationOf(string $locus, array $alleles): string
    {
        $mark = self::LOCI[$locus]['symbol'] ?? (self::LOCI[$locus]['sex_linked'] ? 'Z^' : '');
        return implode('/', array_map(fn($a) => $a === 'W' || $a === self::wildAllele($locus) ? $a : $mark . $a, $alleles));
    }

    /**
     * LINKAGE_GROUPS - 連鎖遺伝子群の定義（v7.0 SSOT）
     *
     * 同一染色体上で連鎖している座位のグループを定義。
     * これらの座位は独立分離せず、組み換え率に基づいて遺伝する。
     *
     * 構造:
     * - loci: 連鎖している座位（LOCI の鍵。染色体の上の並び）
     * - fields: 記録の、2本の染色体の欄名 / flag: 記録の、相が分かっている印 / phase: 入力で相を指定する欄名
     */
    public const LINKAGE_GROUPS = [
        'Z_linked' => ['loci' => ['cinnamon', 'ino', 'opaline'], 'fields' => ['Z1', 'Z2'], 'flag' => 'phase_known', 'phase' => 'z_phase'],
        'autosomal_1' => ['loci' => ['dark', 'parblue'], 'fields' => ['chr1', 'chr2'], 'flag' => 'phase_known_autosomal_1', 'phase' => 'a1_phase'],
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

    /** 正しいと分かっている遺伝子型（色の定義・計算の途中の値）のアレル。読めなければ、空と見なさずに例外にする（変異なしと区別できなくなるため） */
    public static function allelesOf(string $locusKey, string $genotype): array
    {
        $alleles = self::splitGenotype($locusKey, $genotype);
        if ($alleles === null) throw new LogicException("Unreadable genotype: {$locusKey} {$genotype}");
        return $alleles;
    }

    /**
     * 遺伝子型文字列をアレル配列に分解する（LOCI のアレル名が唯一の基準）
     * 例: 'Pi+' → ['Pi','+'], 'inoW' → ['ino'], 'tqaq' → ['tq','aq']
     * 解析できない文字列は null を返す。
     */
    public static function splitGenotype(string $locusKey, string $genotype): ?array
    {
        $alleles = array_map('strval', array_keys(self::LOCI[$locusKey]['alleles'] ?? []));
        if (!$alleles) return null;
        $spelt = array_combine($alleles, $alleles) + (self::OLD_SPELLINGS[$locusKey] ?? []);   // 綴り → アレル
        if (str_ends_with($genotype, 'W')) {
            // W（ヘミ接合）の表記は伴性座位だけ。常染色体の DW・aqW は成り立たない
            if (empty(self::LOCI[$locusKey]['sex_linked'])) return null;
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
     * 2. なし・不明・未入力なら、色名の定義（COLOURS の dark）に従う。
     * 3. 色名に dark の定義がない（INO の色。ダークは INO に隠される）なら判断できないので $default を返す。
     *    INO ではダーク因子は黄色の体色に影響せず、腰の青みが濃くなるだけのため
     *    （Van den Abeele, Ornitho-Genetics VZW FAQ, 2023）。
     *
     * ダーク因子は不完全優性で、dd / Dd / DD は見た目で区別できる。
     */
    public static function resolveDarkGenotype(array $phenotype, ?string $default = null): ?string
    {
        return self::toldDark($phenotype) ?? self::colourForms($phenotype)[0][self::DARKNESS_LOCUS] ?? $default;
    }

    /**
     * 濃さ欄が、選んだ羽色の定義と合わないところ（計算の「前提」と推定の結果に出す。判定は変えない）。
     * 眼の色は、羽色の定義（eye）と遺伝子型（eyeOf）から決まる。入力でも記録でも、別に持たない
     * - dark_conflict: 濃さ欄が定義のダーク因子と違う。to は resolveDarkGenotype が採る方。INO の色はダークを定義に持たないので数えない
     * @return array [['code' => ..., 'colour' => 色キー, 'value' => 入力, 'to' => 採った値], ...]
     */
    public static function phenotypeConflicts(array $phenotype): array
    {
        $colour = (string)($phenotype['baseColor'] ?? '');
        $def = self::colours()[$colour] ?? null;
        if ($def === null) return [];
        $out = [];
        $darkness = self::darknessOf($phenotype); $dark = $def['genotype'][self::DARKNESS_LOCUS] ?? null;
        if ($dark !== null && (string)$darkness !== '') {
            $of = fn($g) => self::genotypeData()['darknessByDark'][$g];
            // 「なし」は「羽色のとおりに読む」と同じ扱い。2通りに読む色では1つに決めていないので、「…として計算」とは言わない（前提 dark_or_violet が知らせる）
            if ($darkness === self::DARKNESS_NONE && self::violetLookalike($phenotype) !== null) return $out;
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
    private static function darkGenotypesOfPhenotype(array $phenotype): ?array
    {
        $dark = self::resolveDarkGenotype($phenotype);
        if ($dark === null) return null;
        if (self::toldDark($phenotype) !== null) return [$dark];
        return self::darkLooksLikeViolet($phenotype) ? [$dark, self::wildGenotype(self::DARKNESS_LOCUS)] : [$dark];
    }

    /** グリーン系（INO が出ていない）で、色名のダーク・バイオレットが VIOLET_LOOKALIKES の見た目にあたる色名か */
    private static function darkLooksLikeViolet(array $phenotype): bool
    {
        return self::lookalikeKey($phenotype) !== null;
    }

    /** darkLooksLikeViolet にあたる色名なら、VIOLET_LOOKALIKES の鍵（色名のダーク|バイオレット）。でなければ null */
    private static function lookalikeKey(array $phenotype): ?string
    {
        $key = self::greenSeriesDarkVioletKey($phenotype);
        return $key !== null && isset(self::VIOLET_LOOKALIKES[$key]) ? $key : null;
    }

    /** 色名の遺伝子型と、座位 → その色に出ている見た目の形（出ていなければ null）を引く関数。知らない色は [null, …] */
    private static function colourForms(array $phenotype): array
    {
        $def = ($phenotype['loci'] ?? null) instanceof ArrayObject ? $phenotype['loci']->getArrayCopy()   // 遺伝子型の見た目（genotypesAlike）
            : self::COLOURS[(string)($phenotype['baseColor'] ?? '')]['genotype'] ?? null;   // genotypeData の組み立てから呼ばれるので、それを使う colours() は読まない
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

    /** パーブルーの見た目の遺伝子型（スプリット・野生型なら null = グリーン系）。$loci は genotypeData を組み立てる途中だけ渡す */
    private static function parblueLook(array $genotype, ?array $loci = null): ?string
    {
        return ($loci ?? self::genotypeData()['loci'])[self::SERIES_LOCUS]['genotypes'][$genotype[self::SERIES_LOCUS] ?? '']['phenoForm'] ?? null;
    }

    private static function sorted(array $names): array { sort($names); return $names; }

    /** 座位の変異アレル（LOCI の順） */
    private static function mutantAlleles(string $locus): array
    {
        return array_values(array_diff(array_map('strval', array_keys(self::LOCI[$locus]['alleles'])), [(string)self::wildAllele($locus)]));
    }

    /** INO（SL ino の見た目が ino だけ）が出ているか。$loci は genotypeData を組み立てる途中だけ渡す */
    public static function inoShown(array $genotype, ?array $loci = null): bool
    {
        $table = ($loci ?? self::genotypeData()['loci'])[self::INO_LOCUS]['genotypes'];
        $form = $table[$genotype[self::INO_LOCUS] ?? '']['phenoForm'] ?? null;
        return $form !== null && array_unique($table[$form]['alleles']) === [self::COLOR_NAME_INO_ALLELE];
    }

    /** グリーン系（パーブルーも INO も出ていない）の色名なら、色名のダーク|バイオレット。グリーン系でない・色名が未定義なら null */
    private static function greenSeriesDarkVioletKey(array $phenotype): ?string
    {
        [$def, $form] = self::colourForms($phenotype);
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
    public const EUMELANIN_LOCI = ['ino', 'cinnamon', 'fallow_pale', 'fallow_bronze', 'dilute', 'edged', 'pied_dom', 'pied_rec'];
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

    /** 眼の色の申告が、羽色から決まる眼の色と同じか（書いていなければ true） */
    public static function eyeFits(string $colour, $told): bool
    {
        return $told === null || $told === '' || $told === (self::colours()[$colour]['eye'] ?? null);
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
    public const LOOKALIKE_LOCI = [self::DARKNESS_LOCUS, self::VIOLET_LOCUS];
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
        $key = self::lookalikeKey($phenotype);
        return self::toldDark($phenotype) !== null || $key === null ? null : self::VIOLET_LOOKALIKES[$key];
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
            $look = self::violetLookalike($phenotype);
            if ($look !== null) return ['type' => 'set', 'values' => [self::lookalikeValues($def)[$locusKey], $look[$locusKey]]];
            if ($form($locusKey) === null) {
                // 出ていないと言えるのは、パーブルー系（バイオレットアクアなどが別の色として定義されている）と、
                // 「ただのグリーン」の見た目（looksPlainGreen。バイオレットを持つグリーンはダークグリーンの見た目になる。p.551・pp.554–555）。
                // グリーン系のほかの色（オリーブ・濃さ欄でダークを申告した個体）では、無いとは言い切らない
                if (self::parblueLook($def) === null && !self::looksPlainGreen($phenotype)) return null;
                // INO の個体では、出ていないとは言い切らない（見えるかは Compendium に記述が無い。AGASSCOM は「見えない」とする、水準 C。docs/evidence.md 2d 節）
                if (self::lociHiddenByIno($def)) return null;
            }
        }
        // INO の色: INO に隠される座位だけは、出ていないと読まない（見える座位は色名どおり。docs/evidence.md 2d 節）
        if ($form($locusKey) === null && in_array($locusKey, self::lociHiddenByIno($def), true)) return null;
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
     * @param string $darkness 申告された濃さ（無ければ空）
     * @param callable $may fn(座位, 遺伝子型): bool ダークとバイオレットの紛れ（violetTwin）で、もう片方の座位がその値でありうるか
     */
    public static function genotypesAlike(string $locusKey, array $genotype, string $sex, string $darkness, callable $may): array
    {
        $shown = array_diff_key($genotype, array_flip(self::lociHiddenByIno($genotype)));   // INO が隠す座位は、羽色の定義と同じく、書いていない扱い
        $can = self::genotypesOfLook($locusKey, ['loci' => new ArrayObject($shown), 'darkness' => $darkness], $sex) ?? self::canonicalGenotypes($locusKey)[$sex];
        $twin = in_array($locusKey, self::LOOKALIKE_LOCI, true) ? self::violetTwin($genotype) : null;
        if ($twin === null) return $can;
        $partner = array_values(array_diff(self::LOOKALIKE_LOCI, [$locusKey]))[0];
        return $may($partner, $twin[0][$partner]) ? $can : array_values(array_diff($can, [$twin[0][$locusKey]]));
    }

    /**
     * 紛れる見た目の色で、ダークかバイオレットの片方が確かめてあり、読み方が1つに絞れるとき、その読み方 [座位 => 遺伝子型]。絞れなければ null
     * @param array $values 座位 → 確かめた値
     */
    public static function settledLookalike(string $colourKey, array $values): ?array
    {
        $told = array_intersect_key($values, array_flip(self::LOOKALIKE_LOCI));
        $fits = $told ? array_values(array_filter(self::colourLookalike($colourKey) ?? [], fn($r) => array_intersect_assoc($told, $r) === $told)) : [];
        return count($fits) === 1 ? $fits[0] : null;
    }

    /** 色のキーの色が紛れる見た目のとき（濃さ欄なしの violetLookalike）、[色名どおりのダーク・バイオレット, もう一方の読み方] を返す。でなければ null */
    public static function colourLookalike(string $colourKey): ?array
    {
        $other = self::violetLookalike(['baseColor' => $colourKey]);
        if ($other === null) return null;
        $def = self::colours()[strtolower($colourKey)]['genotype'];
        return [self::lookalikeValues($def), $other];
    }

    /**
     * 羽色の記録の source（だれが言った羽色か）。seen: 利用者が見て選んだ。genotype: 見た目は記録の遺伝子型どおり（遺伝子型から導いたか、
     * 羽色の一覧に無い組み合わせで「不明の座位の変異は見た目に出ていない」と利用者が確かめた）。読むのは GeneticsCalculator::lookOf と、配合計算の親の欄
     */
    public const LOOK_BY = ['seen' => 'input', 'genotype' => 'genotype'];

    /** 性別（父・母の順）。これ以外の値と空は「性別が分からない」 */
    public const SEXES = ['male', 'female'];

    /** 性別 → 画面と文に出す記号（書き方はここだけ） */
    public const SEX_MARKS = ['male' => '♂', 'female' => '♀'];

    /** 祖先の位置の一覧（父・母 → 祖父母 → 曾祖父母） */
    public static function ancestorPlaces(): array
    {
        return array_merge(self::PARENTS, ...array_values(self::PEDIGREE_PARENTS));
    }

    /** 桁の区切り。小数に「,」を使う言語では空白 */
    public static function thousands(string $lang): string
    {
        return in_array($lang, ['de', 'fr', 'it', 'es', 'id', 'pt', 'nl'], true) ? "\u{a0}" : ',';
    }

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
        return ($of ??= self::placeSex())[substr($place, (int)strrpos('_' . $place, '_'))];
    }

    /** 親の位置 → 性別。血統欄の鍵（sire・dam）と、配合計算の欄の頭（f・m）。画面も、この表を引く */
    public static function placeSex(): array
    {
        return array_combine(self::PARENTS, self::SEXES) + array_combine(['f', 'm'], self::SEXES);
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
        $one = $two = $het = false;
        foreach ($values as $l => $v) {
            if (empty(self::LOCI[$l]['sex_linked']) || !is_string($v) || ($info = self::genotypeData()['loci'][$l]['genotypes'][$v] ?? null) === null) continue;
            if (count($info['alleles']) === 1) $one = true;
            else { $two = true; $het = $het || self::ofSex($l, $v, 'female') === null; }
        }
        return $one ? ($het ? [] : ['female']) : ($two ? ['male'] : self::SEXES);
    }

    /** その個体の Z が1本か（メスか、性別が書かれていなくて2本目の記録が無い） */
    public static function hasOneZ(string $sex, bool $second): bool
    {
        return $sex === 'female' || ($sex !== 'male' && !$second);
    }

    /** 親の側（父・母の順）。記録と血統欄の鍵 */
    public const PARENTS = ['sire', 'dam'];

    /** 家系の構造: 子の位置 → [父の位置, 母の位置]（子の offspring_N は sire・dam の子） */
    public const PEDIGREE_PARENTS = [
        'sire' => ['sire_sire', 'sire_dam'], 'dam' => ['dam_sire', 'dam_dam'],
        'sire_sire' => ['sire_sire_sire', 'sire_sire_dam'], 'sire_dam' => ['sire_dam_sire', 'sire_dam_dam'],
        'dam_sire' => ['dam_sire_sire', 'dam_sire_dam'], 'dam_dam' => ['dam_dam_sire', 'dam_dam_dam'],
    ];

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

    /** 家系図の子の数の上限（家族推定が受け付ける数。画面の家系図は GENOTYPE_DATA.maxOffspring として同じ値を使う） */
    public const MAX_OFFSPRING = 30;

    /** 浮動小数の計算の誤差とみなす、割合・近交係数の差 */
    public const ROUNDING = 1e-9;
    /** 確率（%）を書くときの小数の桁数と、その桁で書けるいちばん小さい値。0 でも 100 でもない値は、これより 0・100 に近く書かない */
    public const PERCENT_DIGITS = 1;
    public const SMALLEST_PERCENT = 10 ** -self::PERCENT_DIGITS;

    /** 眼の色の既定（赤い眼の変異が出ていない個体） */
    private const EYE_DEFAULT = 'black';

    /** 濃さ欄の値 → ダーク因子の遺伝子型（resolveDarkGenotype と JS の GENOTYPE_DATA.darknessByDark の正本） */
    private const DARKNESS_TO_DARK = ['sf' => 'Dd', 'df' => 'DD'];

    /** 濃さ欄の「なし」と、何も言っていないと読む言葉（小文字） */
    private const DARKNESS_NONE = 'none';
    private const DARKNESS_UNSAID = ['', 'unknown'];

    /** 濃さ欄に書ける言葉（小文字）→ 濃さ（何も言っていなければ空）。大文字は小文字にして引く（JS には GENOTYPE_DATA.darknessWords として渡す） */
    public static function darknessWords(): array
    {
        $words = array_merge([self::DARKNESS_NONE], array_keys(self::DARKNESS_TO_DARK));
        return array_fill_keys(self::DARKNESS_UNSAID, '') + array_combine($words, $words);
    }

    /** 表の濃さ欄の言葉が言う濃さ。読めない言葉・欄が無いときは null。濃さの言葉を読む所は、ここだけ */
    private static function darknessOf(array $phenotype): ?string
    {
        $told = $phenotype['darkness'] ?? null;
        return is_string($told) ? self::darknessWords()[strtolower($told)] ?? null : null;
    }

    /**
     * 定義に無い組み合わせの色名の部品（この順に並べ、最後に基本色の名前を置く）。
     * allele の変異アレルを、mode=all なら全アレルが、mode=any なら1つでも、mode=het なら一部だけ（ヘテロ）持つと付く。
     * 名前は色の署名（colorSignature）と1対1にする: 署名に入る座位は必ず名前に出し、署名から外れる座位（INO に隠される座位: hiddenByIno）は出さない。
     * INO × バイオレットは AGASSCOM に「見えない」との記述があるが、原データ・原典が未確認（docs/evidence.md、水準 C）。ファロー・ダイリュート・エッジドは記述なし（水準 D）。どれも同じ色とは扱わず、名前にも出す。
     * with: ヘテロの相手のアレル。
     * noIno: INO の発現時は付けない（シナモンは「シナモンイノ」の基本色名になり、パリッドは INO と同時には表現しない）。parblueOnly: パーブルー系列だけ。parblueName: パーブルー系列での名前。eye: 目の色。
     * 名前は alleleName（座位・アレルの表）から引き、違う言い方をするものだけ name に書く。factor は名前の前に付ける因子の数。
     */
    private const COLOR_NAME_PARTS = [
        // 並びは ALBS の出陳名の語順に合わせる（Pied American Cinnamon・Violet Edged Dilute・Orangefaced Edged Dilute など）
        ['locus' => 'opaline', 'allele' => 'op', 'mode' => 'all'],
        // バイオレットは不完全優性。1因子はただの「バイオレット」、2因子（VV）は別の名前にする（DF violet の呼び方は AGASSCOM の命名表）
        ['locus' => 'violet', 'allele' => 'V', 'mode' => 'all', 'factor' => 2],
        ['locus' => 'violet', 'allele' => 'V', 'mode' => 'het'],
        ['locus' => 'pied_dom', 'allele' => 'Pi', 'mode' => 'any'],
        ['locus' => 'cinnamon', 'allele' => 'cin', 'mode' => 'all', 'noIno' => true],
        ['locus' => 'ino', 'allele' => 'pld', 'mode' => 'all', 'noIno' => true],
        // パリッドイノ: pld と ino を1つずつ持つオス（中間の色。出典の名前は Pallidino）
        ['locus' => 'ino', 'allele' => 'pld', 'mode' => 'het', 'with' => 'ino', 'name' => ['ja' => 'パリッドイノ', 'en' => 'Pallidino']],
        ['locus' => 'fallow_pale', 'allele' => 'flp', 'mode' => 'all', 'eye' => 'red'],
        ['locus' => 'fallow_bronze', 'allele' => 'flb', 'mode' => 'all', 'eye' => 'red'],
        ['locus' => 'dilute', 'allele' => 'dil', 'mode' => 'all'],
        ['locus' => 'pied_rec', 'allele' => 'pi', 'mode' => 'all'],
        // 変異の名前は Orangeface、色の名前は形容の形（ALBS の Orangefaced・Yellowfaced）
        ['locus' => 'orangeface', 'allele' => 'of', 'mode' => 'all', 'name' => ['ja' => 'オレンジフェイス', 'en' => 'Orangefaced'],
         'parblueName' => ['ja' => 'イエローフェイス', 'en' => 'Yellowfaced']],
        ['locus' => 'edged', 'allele' => 'Ed', 'mode' => 'all'],
        // ペールヘッドも1因子（+ph）と2因子（phph）で見た目が違うので、どちらの名前にも因子の数を書く（以前は2因子がただの「ペールヘッド」で、1因子の個体に選ばれ、2因子として計算されていた）
        ['locus' => 'pale_headed', 'allele' => 'ph', 'mode' => 'all', 'factor' => 2],
        ['locus' => 'pale_headed', 'allele' => 'ph', 'mode' => 'het', 'factor' => 1],
    ];

    /**
     * 並んだ3座位の、二重組換えの確率。r12・r23 は隣どうし、r13 は両端の組換え率。
     * 3つの率は |r12 − r23| ≤ r13 ≤ r12 + r23 でなければ同時に成り立たない。外れた値を黙って丸めると、入れた率と違う率で計算する
     */
    public static function doubleRecombination(float $r12, float $r23, float $r13): float
    {
        if ($r13 > $r12 + $r23 + self::ROUNDING || $r13 < abs($r12 - $r23) - self::ROUNDING) throw new DomainException("recombination rates cannot hold together: $r12, $r23, $r13");
        return max(0.0, ($r12 + $r23 - $r13) / 2);
    }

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

    /** 確度の段階: 見た目から1つに決まる・見た目のとおりとした値（見た目に出ない個体がありうるので、確定とは書かない）・記録に書いてある・見た目で2通りまで絞れる・分からない */
    public const CONFIDENCE = ['sure' => 100, 'look' => 90, 'recorded' => 80, 'narrowed' => 50, 'unknown' => 0];

    /** 見た目が「変異なし」でも、変異を持つかもしれない（不完全浸透の報告がある座位の野生型）。見た目だけからは確定と書かない */
    public static function mayNotShow(string $locus, string $genotype): bool
    {
        return in_array($locus, self::NON_PENETRANCE_REPORTED, true) && !empty(self::genotypeData()['loci'][$locus]['genotypes'][$genotype]['wild']);
    }

    /**
     * 個体の記録（genotype）で、遺伝子型が分からない座位の一覧を入れる欄の名前。
     * この欄がある記録では、一覧に無い座位の値は確かめた遺伝子型（野生型を含む）。欄が無い記録（手で書いたファイル）は区別できない。
     */
    public const RECORD_UNKNOWN_LOCI = 'unknown_loci';
    /** 記録の鍵: 「不明」の座位のうち、変異が見た目に出ていないと利用者が確かめたもの（羽色の一覧に無い組み合わせの個体。羽色は書けない） */
    public const RECORD_UNSEEN_LOCI = 'unseen_loci';
    /** 相の推定（KinPhases）: 親・相手の並べ方を、その親・相手の親子の記録から求めるのを、何代先まで続けるか。親子のつながりが輪になる血統（戻し交配）でも止まる */
    public const PHASE_KIN_REACH = 2;
    /** その推定が読みうる記録の範囲: 親子のつながりを何段たどるか。1羽の親子の記録は2段（兄弟姉妹・相手）で、それを自分と PHASE_KIN_REACH 代ぶん */
    private const PHASE_KIN_STEPS = 2 * (self::PHASE_KIN_REACH + 1);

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
    private static function hiddenByIno(): array
    {
        // ユーメラニン変異（シナモンは、INO と重なっても見える例外）と、濃さ
        return array_values(array_intersect(array_keys(self::LOCI), [self::DARKNESS_LOCUS, ...array_diff(self::EUMELANIN_LOCI, self::EUMELANIN_RECOGNISABLE_COMBINATION)]));
    }

    /** 遺伝子型で INO が出ていれば、INO に隠される座位。出ていなければ空 */
    public static function lociHiddenByIno(array $genotype): array
    {
        return self::inoShown($genotype) ? self::hiddenByIno() : [];
    }

    /** INO 型の表示の優先順（健康評価の文言で、両親のうちより白い系統を示す） */
    private const INO_TYPE_PRIORITY = ['pure_white', 'creamino', 'creamino_seagreen', 'lutino'];

    /**
     * 色の署名（表現している座位の「座位=表現型の形」を LOCI の順に ; でつなぐ）。JS（birds.js）も同じ並べ方で作る。
     */
    private static function colorSignature(array $genotype, array $loci): string
    {
        $formOf = fn(string $locus) => $loci[$locus]['genotypes'][(string)($genotype[$locus] ?? '')]['phenoForm'] ?? null;
        // INO が発現していると、hiddenByIno の座位は色を変えない
        $hidden = self::inoShown($genotype, $loci) ? self::hiddenByIno() : [];
        $parts = [];
        foreach (array_keys(self::LOCI) as $locus) {
            if (in_array($locus, $hidden, true)) continue;
            $form = $formOf($locus);
            if ($form !== null) $parts[] = $locus . '=' . $form;
        }
        return implode(';', $parts);
    }

    /** ALBS の区分名の中の、濃さの語 */
    private const ALBS_DEPTHS = ['medium', 'dark'];

    /**
     * 色の ALBS 区分（ALBS_PEACHFACED_CLASSES の区分名）。'albs' が null の色、区分に当たらない色は null（AOC）。
     * 'albs' の名前と区分名を、語の集合で照合する（Medium / Dark は「Medium and Dark 〜」か「〜 - All」の区分に入る）。
     */
    public static function albsClass(string $colorKey): ?string
    {
        $name = self::colours()[$colorKey]['albs'] ?? null;
        if ($name === null) return null;
        $norm = function (string $n): array {
            $n = strtolower($n);
            $all = (bool)preg_match('/\s-\s*all$/', $n);
            $n = preg_replace('/\s-\s*all$/', '', $n);
            $w = preg_split('/\s+/', trim($n));
            $md = (bool)array_intersect(self::ALBS_DEPTHS, $w);
            $core = array_values(array_diff($w, [...self::ALBS_DEPTHS, 'and']));
            sort($core);
            return [implode(' ', $core), $md, $all];
        };
        [$core, $md] = $norm($name);
        foreach (self::ALBS_PEACHFACED_CLASSES as $list) {
            foreach ($list as $class => $spelt) {
                [$class, $spelt] = is_array($spelt) ? [$class, $spelt] : [$spelt, [$spelt]];
                foreach ($spelt as $c) {
                    [$cc, $cmd, $all] = $norm($c);
                    if ($cc === $core && ($md ? ($cmd || $all) : !$cmd)) return $class;
                }
            }
        }
        return null;
    }

    /** 遺伝子型の色の署名（座位ごとの見た目）。genotypeData の colorKey.bySignature を引く鍵 */
    private static function genotypeSignature(array $genotype): string
    {
        return self::colorSignature($genotype, self::genotypeData()['loci']);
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
        $sl = self::LOCI[$locusKey]['sex_linked'];
        return ($sl && $sex === 'female') ? $w . 'W' : $w . $w;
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

    /**
     * JS が遺伝の事実を引くための表（index.php が GENOTYPE_DATA として注入。JS 側の引き出しは genodata.js）
     *
     * - loci[座位]: sexLinked / wild{male,female} / genotypes[表記] / byAlleles[アレルの組]
     *     genotypes[表記] = {canonical, bySex{male,female}, alleles, mutant, dose, wild, expressed, phenoForm}（bySex は伴性の座位だけ）
     *     表記は正規形に加えて、並び順違い（ino+）と旧表記（eded）も引けるようにする
     * - byColor[色][性別]: 色の定義の遺伝子型（伴性メスはヘミ接合に変換）
     * - inoTypes: [[パーブルーの遺伝子型, INO 色キー], ...]（表示の優先順）
     * - colorKey: 見た目の署名 → 色キーの表（bySignature）と、INO に隠される座位（hiddenByIno）
     * - darknessByDark: ダーク因子の遺伝子型 → 濃さ欄の値。darknessWords: 濃さ欄に書ける言葉 → 濃さ欄の値
     */
    public static function genotypeData(): array
    {
        static $cache = null;
        if ($cache !== null) return $cache;

        $loci = [];
        foreach (self::LOCI as $key => $cfg) {
            $names = array_map('strval', array_keys($cfg['alleles'] ?? []));
            $wild = self::wildAllele($key);
            $sl = $cfg['sex_linked'];
            $canon = self::canonicalGenotypes($key);
            $sortKey = function (array $al): string { sort($al); return implode('|', $al) . (count($al) === 1 ? '|W' : ''); };
            $byAlleles = [];
            foreach (array_merge($canon['male'], $canon['female']) as $g) {
                $byAlleles[$sortKey(self::allelesOf($key, $g))] = $g;
            }
            $info = function (array $al) use ($key, $wild, $byAlleles, $sortKey): array {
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
                    if ((self::LOCI[$key]['type'] ?? '') === 'AD') {
                        $mut = current(array_filter($look, fn($a) => $a !== $wild));
                        $look = [$wild, $mut];
                    }
                    $phenoForm = $byAlleles[$sortKey($look)] ?? $canonical;
                }
                return [
                    'canonical' => $canonical,
                    ...(self::LOCI[$key]['sex_linked'] ? ['bySex' => $bySex] : []),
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
        foreach (self::COLOURS as $color => $def) {
            $male = $def['genotype'];
            $female = $male;
            foreach ($male as $l => $g) {
                if (!empty($loci[$l]['sexLinked'])) {
                    $female[$l] = $loci[$l]['genotypes'][$g]['bySex']['female'] ?? $loci[$l]['wild']['female'];
                }
            }
            $byColor[$color] = ['male' => $male, 'female' => $female];
        }

        // INO 型（パーブルー → INO 色）と、色キーの組み立て規則（COLOURS から導く）
        $inoByParblue = []; $baseByParblue = []; $darkByParblue = []; $cinnamonInoByParblue = [];
        foreach (self::COLOURS as $color => $def) {
            $g = $def['genotype'];
            $keys = array_keys($g); sort($keys);
            $pb = $g[self::SERIES_LOCUS] ?? null;
            if ($pb === null) continue;
            if ($keys === self::sorted([self::INO_LOCUS, self::SERIES_LOCUS]) && self::inoShown($g, $loci)) {
                $inoByParblue[$pb] = (string)$color;
            }
            // シナモンイノ（cinnamon + ino）: INO の発現時にシナモンも出ていれば、基本色はこの色の名前
            if ($keys === self::sorted([self::SHOWN_OVER_INO, self::INO_LOCUS, self::SERIES_LOCUS]) && self::inoShown($g, $loci)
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
        // 定義に無い組み合わせの色名の規則（部品は COLOR_NAME_PARTS、基本色の名前は COLOURS から）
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
        $nameOf = fn(string $color) => ['ja' => self::COLOURS[$color]['ja'], 'en' => self::COLOURS[$color]['en']];
        $partName = function (array $part): array {
            $name = $part['name'] ?? self::alleleName($part['locus'], $part['allele']);
            $factor = self::FACTOR_NAMES[$part['factor'] ?? 0] ?? null;
            return $factor === null ? $name : ['ja' => $factor . $name['ja'], 'en' => $factor . ' ' . $name['en']];
        };
        $parts = [];
        foreach (self::COLOR_NAME_PARTS as $part) {
            $parts[] = [
                'locus' => $part['locus'],
                'genotypes' => $withAllele($part['locus'], $part['allele'], $part['mode'], $part['with'] ?? null),
                // INO に隠される座位（hiddenByIno）の名前も、INO の発現時は付けない（見た目に出ないので）
                'noIno' => ($part['noIno'] ?? false) || in_array($part['locus'], self::hiddenByIno(), true),
                'eye' => $part['eye'] ?? null,
                'name' => $partName($part),
                'parblueName' => $part['parblueName'] ?? null,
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
            'inoGenotypes' => array_values(array_filter(array_keys($loci[self::INO_LOCUS]['genotypes']), fn($g) => $loci[self::INO_LOCUS]['genotypes'][$g]['canonical'] === $g && self::inoShown([self::INO_LOCUS => $g], $loci))),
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
        foreach (self::COLOURS as $color => $def) {
            $sig = self::colorSignature($def['genotype'], $loci);
            if (!isset($colorBySignature[$sig])) $colorBySignature[$sig] = (string)$color;
        }

        $cache = [
            'loci' => $loci,
            'byColor' => $byColor,
            // 祖先の位置（親 → 祖父母 → 曾祖父母の順。家系図・血統欄・登録画面・繁殖計画が使う）
            'ancestors' => self::ancestorPlaces(),
            'inoTypes' => $inoTypes,
            'colorKey' => [
                'bySignature' => $colorBySignature,
                // 署名の作り方: INO が発現していると（ino の見た目が inoGenotypes）、hiddenByIno の座位を署名に入れない
                'hiddenByIno' => self::hiddenByIno(),
            ],
            'colorName' => $colorName,
            // 連鎖する組 → 座位（LINKAGE_GROUPS の順）
            'linkageGroups' => array_map(fn($g) => $g['loci'], self::LINKAGE_GROUPS),
            'darknessByDark' => $darknessByDark, 'darknessLocus' => self::DARKNESS_LOCUS,
            'darknessWords' => self::darknessWords(),
            'health' => self::healthRules(),
            'recordUnknownLoci' => self::RECORD_UNKNOWN_LOCI,
            'phaseKinSteps' => self::PHASE_KIN_STEPS, 'placeSex' => self::placeSex(), 'childPlace' => self::CHILD_PLACE, 'sexMarks' => self::SEX_MARKS,
            'maxOffspring' => self::MAX_OFFSPRING, 'briefChars' => self::BRIEF_CHARS, 'maxInbreedingGen' => self::MAX_INBREEDING_GEN, 'awayStatuses' => self::AWAY_STATUSES,
            'recordPhaseWeights' => self::RECORD_PHASE_WEIGHTS,
        ];
        // 羽色名 → もう一方の読み方のダーク・バイオレット（violetLookalike。登録画面の羽色の照合が、両方の読み方を受け付けるため）。
        // violetLookalike は genotypeData を引くので、表を作り終えてから足す
        $cache['colourLookalikes'] = [];
        foreach (array_keys(self::COLOURS) as $color) {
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

    /** 性染色体にある座位 */
    public static function sexLinkedLoci(): array
    {
        return array_keys(array_filter(self::LOCI, fn($def) => !empty($def['sex_linked'])));
    }

    /** 性染色体の組か（連鎖群の名前か、座位の名前） */
    public static function isSexLinkedGroup(string $group): bool
    {
        return !empty(self::LOCI[self::lociOfGroup($group)[0]]['sex_linked']);
    }

    /** 相の選び方。変異アレルが同じ染色体に載るか、別々の染色体に載るか（GametesGenerator が並べ方に直す） */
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
        return (int)array_search($severity, self::SEVERITIES, true);
    }

    /**
     * HEALTH_RULES - 健康と近交の規則（PairEvaluator・BreedingPlan と、画面の説明が引く genotypeData()['health']）
     *
     * - inbreeding: 近交係数の区切り。critical 以上は禁止（親子・全兄弟）、high 以上は計画では禁止（半兄弟・祖父母と孫）、moderate 以上は注意（いとこ）
     * - lineages[系統]: 両親とも genes（座位 → アレル）のどれかを持つ系統の、近親交配の世代の上限。
     *     limit を超えたら over（交配を認めないので、どの系統も critical）、limit ちょうどなら at の重さ
     * - planLimit: 計画では、この重さ以上の近さを認めない（記録では、いちばん重いものだけを認めない）
     * - general: 系統によらない世代の上限
     * - doubleFactor: 両親ともこの因子の数なら注意する座位
     * - manySplits: 両親とも、隠れた変異のある座位がこの数以上なら注意
     * 系統の名前は、変異が1つなら、その変異の名前（lineageNames）。文は辞書の〈規則の符号〉_message・_detail・_action
     * 上限の数字に、出典の記録は無い（ダーク2因子どうしを避けることだけは Lovebirds Compendium による）
     */
    public const HEALTH_RULES = [
        'inbreeding' => ['critical' => 0.25, 'high' => 0.125, 'moderate' => 0.0625],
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
    private static function healthRules(): array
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
    public const FOUNDER_COLOURS = ['violet' => 'violet_aqua', 'pale_headed' => 'paleheaded_green'];

    /**
     * MARKET_AVAILABILITY - 市場での入手性分類（v7.0 SSOT）。画面で断る区分は AVAILABILITY_TOLD
     *
     * PathFinderで使用。祖となる発現個体の入手難易度を定義。
     *
     * 分類:
     * - 'easy': 容易に入手可能（一般的なブリーダーで常時入手可）
     * - 'normal': 普通（専門ブリーダーで入手可、やや待ち時間あり）
     * - 'difficult': 困難（希少、高価、入手に時間を要する）
     * - 'unknown': 資料が無い（画面にも「不明」と出す。資料なしに区分を決めない）。
     * この表の区分そのものにも、出典・地域・調査時点の記録が無い（目安。遺伝の計算には使わない）
     *
     * キー: 祖となる発現個体の羽色のキー（PathFinder が、変異ごとに選ぶ色）
     */
    public const MARKET_AVAILABILITY = [
        'lutino' => 'easy', 'opaline_green' => 'easy', 'turquoise' => 'easy', 'aqua' => 'easy', 'darkgreen' => 'easy', 'cinnamon_green' => 'easy',
        'pallid_green' => 'normal', 'olive' => 'normal', 'seagreen' => 'normal',
        'pied_dom_green' => 'unknown', 'pied_rec_green' => 'unknown', 'orangefaced_green' => 'unknown', 'paleheaded_green' => 'unknown',
        'violet_aqua' => 'difficult', 'fallow_pale_green' => 'difficult', 'fallow_bronze_green' => 'difficult', 'dilute_green' => 'difficult', 'edged_green' => 'difficult',
    ];
    /** 画面で断る区分（出す順）。文は辞書の pf_avail_{warning・note・badge}_〈区分〉 */
    public const AVAILABILITY_TOLD = ['difficult', 'normal', 'unknown'];

    /**
     * ALBS（African Love Bird Society）の Peachfaced の出陳区分（2016 Show Classifications, Section 5〜13。区分名は原文どおり）。
     * 出典: https://africanlovebirdsociety.org/new-page →「2016-Classifications-One-Division」。
     * 行は区分名だけか、区分名 => 色の 'albs' の名前と照合する書き方の一覧（原文の綴りの違い・Blue が青系の系列をまとめて指す区分）。
     * 空の一覧は、名前からは当てはめない区分（AOC・斑の量で決まる Heavy・Dark-Eyed Clear）。
     * 同サイトの国際名との対照表（2019-08-05 作成の PDF）も同じ区分名。区分に無い色は各区分の AOC（Any Other Color）に入る。
     * 色の定義の 'albs' は、ここに区分がある色だけが持つ（無い色は null。albsClass() を参照）。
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
     * 羽色の表（色のキー → ALBS の出陳名と遺伝子型）。名前を持つのは、ほかの変異が重ならない基本の20色だけ。
     * ほかの色の名前・目の色・分類は、遺伝子型から求まるので、ここには書かない（colours() が作る）。
     * 遺伝子型には、変異の無いパーブルーも書く。ダークは、INO の色だけが書かない（INO では濃さが見えない）
     */
    private const COLOURS = [
        // 基底色（12色）
        'green'=>['ja'=>'グリーン','en'=>'Green','albs'=>'Green','genotype'=>['parblue'=>'++','dark'=>'dd']],
        'darkgreen'=>['ja'=>'ダークグリーン','en'=>'Dark Green','albs'=>'Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd']],
        'olive'=>['ja'=>'オリーブ','en'=>'Olive','albs'=>'Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD']],
        'aqua'=>['ja'=>'アクア','en'=>'Aqua','albs'=>'Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd']],
        'aqua_dark'=>['ja'=>'アクアダーク','en'=>'Aqua Dark','albs'=>'Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd']],
        'aqua_olive'=>['ja'=>'アクアオリーブ','en'=>'Aqua Olive','albs'=>'Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD']],
        'turquoise'=>['ja'=>'ターコイズ','en'=>'Turquoise','albs'=>'Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'dd']],
        'turquoise_dark'=>['ja'=>'ターコイズダーク','en'=>'Turquoise Dark','albs'=>'Medium Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'Dd']],
        'turquoise_olive'=>['ja'=>'ターコイズオリーブ','en'=>'Turquoise Olive','albs'=>'Dark Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'DD']],
        'seagreen'=>['ja'=>'シーグリーン','en'=>'Seagreen','albs'=>'Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'dd']],
        'seagreen_dark'=>['ja'=>'シーグリーンダーク','en'=>'Seagreen Dark','albs'=>'Medium Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'Dd']],
        'seagreen_olive'=>['ja'=>'シーグリーンオリーブ','en'=>'Seagreen Olive','albs'=>'Dark Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'DD']],
        // INO（4色）
        'lutino'=>['ja'=>'ルチノー','en'=>'Lutino','albs'=>'Lutino','genotype'=>['parblue'=>'++','ino'=>'inoino']],
        'creamino'=>['ja'=>'クリーミノ','en'=>'Creamino','albs'=>'Creamino Par-Blue','genotype'=>['parblue'=>'aqaq','ino'=>'inoino']],
        'creamino_seagreen'=>['ja'=>'クリーミノシーグリーン','en'=>'Creamino Seagreen','albs'=>'Seagreen Par-Blue Creamino','genotype'=>['parblue'=>'tqaq','ino'=>'inoino']],
        'pure_white'=>['ja'=>'ピュアホワイト','en'=>'Pure White','albs'=>'Whitefaced Par-Blue Creamino','genotype'=>['parblue'=>'tqtq','ino'=>'inoino']],
        // シナモンイノ（4色。cinnamon + ino。ALBS に区分が無く AOC。名前は国際名 cinnamon ino に合わせる）
        'cinnamon_ino_green'=>['ja'=>'シナモンイノグリーン','en'=>'Cinnamon Ino Green','albs'=>null,'genotype'=>['parblue'=>'++','cinnamon'=>'cincin','ino'=>'inoino']],
        'cinnamon_ino_aqua'=>['ja'=>'シナモンイノアクア','en'=>'Cinnamon Ino Aqua','albs'=>null,'genotype'=>['parblue'=>'aqaq','cinnamon'=>'cincin','ino'=>'inoino']],
        'cinnamon_ino_turquoise'=>['ja'=>'シナモンイノターコイズ','en'=>'Cinnamon Ino Turquoise','albs'=>null,'genotype'=>['parblue'=>'tqtq','cinnamon'=>'cincin','ino'=>'inoino']],
        'cinnamon_ino_seagreen'=>['ja'=>'シナモンイノシーグリーン','en'=>'Cinnamon Ino Seagreen','albs'=>null,'genotype'=>['parblue'=>'tqaq','cinnamon'=>'cincin','ino'=>'inoino']],
        // Pallid（12色）
        'pallid_green'=>['albs'=>'Australian Cinnamon Green','genotype'=>['parblue'=>'++','dark'=>'dd','ino'=>'pldpld']],
        'pallid_darkgreen'=>['albs'=>'Australian Cinnamon Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','ino'=>'pldpld']],
        'pallid_olive'=>['albs'=>'Australian Cinnamon Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','ino'=>'pldpld']],
        'pallid_aqua'=>['albs'=>'Australian Cinnamon Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','ino'=>'pldpld']],
        'pallid_aqua_dark'=>['albs'=>'Australian Cinnamon Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','ino'=>'pldpld']],
        'pallid_aqua_olive'=>['albs'=>'Australian Cinnamon Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','ino'=>'pldpld']],
        'pallid_turquoise'=>['albs'=>'Australian Cinnamon Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'dd','ino'=>'pldpld']],
        'pallid_turquoise_dark'=>['albs'=>'Australian Cinnamon Medium Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'Dd','ino'=>'pldpld']],
        'pallid_turquoise_olive'=>['albs'=>'Australian Cinnamon Dark Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'DD','ino'=>'pldpld']],
        'pallid_seagreen'=>['albs'=>'Australian Cinnamon Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'dd','ino'=>'pldpld']],
        'pallid_seagreen_dark'=>['albs'=>'Australian Cinnamon Medium Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'Dd','ino'=>'pldpld']],
        'pallid_seagreen_olive'=>['albs'=>'Australian Cinnamon Dark Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'DD','ino'=>'pldpld']],
        // Cinnamon（12色）
        'cinnamon_green'=>['albs'=>'American Cinnamon Green','genotype'=>['parblue'=>'++','dark'=>'dd','cinnamon'=>'cincin']],
        'cinnamon_darkgreen'=>['albs'=>'American Cinnamon Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','cinnamon'=>'cincin']],
        'cinnamon_olive'=>['albs'=>'American Cinnamon Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','cinnamon'=>'cincin']],
        'cinnamon_aqua'=>['albs'=>'American Cinnamon Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','cinnamon'=>'cincin']],
        'cinnamon_aqua_dark'=>['albs'=>'American Cinnamon Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','cinnamon'=>'cincin']],
        'cinnamon_aqua_olive'=>['albs'=>'American Cinnamon Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','cinnamon'=>'cincin']],
        'cinnamon_turquoise'=>['albs'=>'American Cinnamon Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'dd','cinnamon'=>'cincin']],
        'cinnamon_turquoise_dark'=>['albs'=>'American Cinnamon Medium Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'Dd','cinnamon'=>'cincin']],
        'cinnamon_turquoise_olive'=>['albs'=>'American Cinnamon Dark Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'DD','cinnamon'=>'cincin']],
        'cinnamon_seagreen'=>['albs'=>'American Cinnamon Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'dd','cinnamon'=>'cincin']],
        'cinnamon_seagreen_dark'=>['albs'=>'American Cinnamon Medium Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'Dd','cinnamon'=>'cincin']],
        'cinnamon_seagreen_olive'=>['albs'=>'American Cinnamon Dark Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'DD','cinnamon'=>'cincin']],
        // Opaline（12色）
        'opaline_green'=>['albs'=>'Opaline Green','genotype'=>['parblue'=>'++','dark'=>'dd','opaline'=>'opop']],
        'opaline_darkgreen'=>['albs'=>'Opaline Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','opaline'=>'opop']],
        'opaline_olive'=>['albs'=>'Opaline Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','opaline'=>'opop']],
        'opaline_aqua'=>['albs'=>'Opaline Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','opaline'=>'opop']],
        'opaline_aqua_dark'=>['albs'=>'Opaline Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','opaline'=>'opop']],
        'opaline_aqua_olive'=>['albs'=>'Opaline Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','opaline'=>'opop']],
        'opaline_turquoise'=>['albs'=>'Opaline Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'dd','opaline'=>'opop']],
        'opaline_turquoise_dark'=>['albs'=>'Opaline Medium Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'Dd','opaline'=>'opop']],
        'opaline_turquoise_olive'=>['albs'=>'Opaline Dark Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'DD','opaline'=>'opop']],
        'opaline_seagreen'=>['albs'=>'Opaline Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'dd','opaline'=>'opop']],
        'opaline_seagreen_dark'=>['albs'=>'Opaline Medium Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'Dd','opaline'=>'opop']],
        'opaline_seagreen_olive'=>['albs'=>'Opaline Dark Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'DD','opaline'=>'opop']],
        // Violet（グリーン系のバイオレットも見た目に出る。docs/evidence.md 2c 節）
        'violet_aqua'=>['albs'=>'Violet Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','violet'=>'Vv']],
        'violet_aqua_dark'=>['albs'=>'Violet Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','violet'=>'Vv']],
        'violet_aqua_olive'=>['albs'=>'Violet Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','violet'=>'Vv']],
        'violet_turquoise'=>['albs'=>'Violet Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'dd','violet'=>'Vv']],
        'violet_turquoise_dark'=>['albs'=>'Violet Medium Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'Dd','violet'=>'Vv']],
        'violet_turquoise_olive'=>['albs'=>'Violet Dark Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'DD','violet'=>'Vv']],
        'violet_seagreen'=>['albs'=>'Violet Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'dd','violet'=>'Vv']],
        'violet_seagreen_dark'=>['albs'=>'Violet Medium Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'Dd','violet'=>'Vv']],
        'violet_seagreen_olive'=>['albs'=>'Violet Dark Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'DD','violet'=>'Vv']],
        // Pale Fallow（12色）
        'fallow_pale_green'=>['albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'dd','fallow_pale'=>'flpflp']],
        'fallow_pale_darkgreen'=>['albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'Dd','fallow_pale'=>'flpflp']],
        'fallow_pale_olive'=>['albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'DD','fallow_pale'=>'flpflp']],
        'fallow_pale_aqua'=>['albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'dd','fallow_pale'=>'flpflp']],
        'fallow_pale_aqua_dark'=>['albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'Dd','fallow_pale'=>'flpflp']],
        'fallow_pale_aqua_olive'=>['albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'DD','fallow_pale'=>'flpflp']],
        
                'fallow_pale_turquoise'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','fallow_pale'=>'flpflp']],
        'fallow_pale_turquoise_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','fallow_pale'=>'flpflp']],
        'fallow_pale_turquoise_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','fallow_pale'=>'flpflp']],
        'fallow_pale_seagreen'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','fallow_pale'=>'flpflp']],
        'fallow_pale_seagreen_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','fallow_pale'=>'flpflp']],
        'fallow_pale_seagreen_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','fallow_pale'=>'flpflp']],

        // Bronze Fallow（12色）
        'fallow_bronze_green'=>['albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'dd','fallow_bronze'=>'flbflb']],
        'fallow_bronze_darkgreen'=>['albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'Dd','fallow_bronze'=>'flbflb']],
        'fallow_bronze_olive'=>['albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'DD','fallow_bronze'=>'flbflb']],
        'fallow_bronze_aqua'=>['albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'dd','fallow_bronze'=>'flbflb']],
        'fallow_bronze_aqua_dark'=>['albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'Dd','fallow_bronze'=>'flbflb']],
        'fallow_bronze_aqua_olive'=>['albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'DD','fallow_bronze'=>'flbflb']],
        'fallow_bronze_turquoise'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','fallow_bronze'=>'flbflb']],
        'fallow_bronze_turquoise_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','fallow_bronze'=>'flbflb']],
        'fallow_bronze_turquoise_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','fallow_bronze'=>'flbflb']],
        'fallow_bronze_seagreen'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','fallow_bronze'=>'flbflb']],
        'fallow_bronze_seagreen_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','fallow_bronze'=>'flbflb']],
        'fallow_bronze_seagreen_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','fallow_bronze'=>'flbflb']],
        // Dominant Pied（12色）
        'pied_dom_green'=>['albs'=>'Pied Green','genotype'=>['parblue'=>'++','dark'=>'dd','pied_dom'=>'Pi+']],
        'pied_dom_darkgreen'=>['albs'=>'Pied Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','pied_dom'=>'Pi+']],
        'pied_dom_olive'=>['albs'=>'Pied Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','pied_dom'=>'Pi+']],
        'pied_dom_aqua'=>['albs'=>'Pied Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','pied_dom'=>'Pi+']],
        'pied_dom_aqua_dark'=>['albs'=>'Pied Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','pied_dom'=>'Pi+']],
        'pied_dom_aqua_olive'=>['albs'=>'Pied Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','pied_dom'=>'Pi+']],
        'pied_dom_turquoise'=>['albs'=>'Pied Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'dd','pied_dom'=>'Pi+']],
        'pied_dom_turquoise_dark'=>['albs'=>'Pied Medium Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'Dd','pied_dom'=>'Pi+']],
        'pied_dom_turquoise_olive'=>['albs'=>'Pied Dark Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'DD','pied_dom'=>'Pi+']],
        'pied_dom_seagreen'=>['albs'=>'Pied Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'dd','pied_dom'=>'Pi+']],
        'pied_dom_seagreen_dark'=>['albs'=>'Pied Medium Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'Dd','pied_dom'=>'Pi+']],
        'pied_dom_seagreen_olive'=>['albs'=>'Pied Dark Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'DD','pied_dom'=>'Pi+']],
        // Recessive Pied（12色）
        'pied_rec_green'=>['albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'dd','pied_rec'=>'pipi']],
        'pied_rec_darkgreen'=>['albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'Dd','pied_rec'=>'pipi']],
        'pied_rec_olive'=>['albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'DD','pied_rec'=>'pipi']],
        'pied_rec_aqua'=>['albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'dd','pied_rec'=>'pipi']],
        'pied_rec_aqua_dark'=>['albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'Dd','pied_rec'=>'pipi']],
        'pied_rec_aqua_olive'=>['albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'DD','pied_rec'=>'pipi']],
        'pied_rec_turquoise'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','pied_rec'=>'pipi']],
        'pied_rec_turquoise_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','pied_rec'=>'pipi']],
        'pied_rec_turquoise_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','pied_rec'=>'pipi']],
        'pied_rec_seagreen'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','pied_rec'=>'pipi']],
        'pied_rec_seagreen_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','pied_rec'=>'pipi']],
        'pied_rec_seagreen_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','pied_rec'=>'pipi']],
        // Dilute（12色）
        'dilute_green'=>['albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'dd','dilute'=>'dildil']],
        'dilute_darkgreen'=>['albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'Dd','dilute'=>'dildil']],
        'dilute_olive'=>['albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'DD','dilute'=>'dildil']],
        'dilute_aqua'=>['albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'dd','dilute'=>'dildil']],
        'dilute_aqua_dark'=>['albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'Dd','dilute'=>'dildil']],
        'dilute_aqua_olive'=>['albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'DD','dilute'=>'dildil']],
        'dilute_turquoise'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','dilute'=>'dildil']],
        'dilute_turquoise_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','dilute'=>'dildil']],
        'dilute_turquoise_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','dilute'=>'dildil']],
        'dilute_seagreen'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','dilute'=>'dildil']],
        'dilute_seagreen_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','dilute'=>'dildil']],
        'dilute_seagreen_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','dilute'=>'dildil']],
        // Orangefaced（12色）- parblue系はYellowfaced
        'orangefaced_green'=>['albs'=>'Orangefaced Green','genotype'=>['parblue'=>'++','dark'=>'dd','orangeface'=>'ofof']],
        'orangefaced_darkgreen'=>['albs'=>'Orangefaced Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','orangeface'=>'ofof']],
        'orangefaced_olive'=>['albs'=>'Orangefaced Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','orangeface'=>'ofof']],
        'yellowfaced_aqua'=>['albs'=>'Yellowfaced Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','orangeface'=>'ofof']],
        'yellowfaced_aqua_dark'=>['albs'=>'Yellowfaced Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','orangeface'=>'ofof']],
        'yellowfaced_aqua_olive'=>['albs'=>'Yellowfaced Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','orangeface'=>'ofof']],
        'yellowfaced_turquoise'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','orangeface'=>'ofof']],
        'yellowfaced_turquoise_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','orangeface'=>'ofof']],
        'yellowfaced_turquoise_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','orangeface'=>'ofof']],
        'yellowfaced_seagreen'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','orangeface'=>'ofof']],
        'yellowfaced_seagreen_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','orangeface'=>'ofof']],
        'yellowfaced_seagreen_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','orangeface'=>'ofof']],
        // Edged（12色）
        'edged_green'=>['albs'=>'Edged Dilute Green','genotype'=>['parblue'=>'++','dark'=>'dd','edged'=>'EdEd']],
        'edged_darkgreen'=>['albs'=>'Edged Dilute Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','edged'=>'EdEd']],
        'edged_olive'=>['albs'=>'Edged Dilute Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','edged'=>'EdEd']],
        'edged_aqua'=>['albs'=>'Edged Dilute Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','edged'=>'EdEd']],
        'edged_aqua_dark'=>['albs'=>'Edged Dilute Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','edged'=>'EdEd']],
        'edged_aqua_olive'=>['albs'=>'Edged Dilute Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','edged'=>'EdEd']],
        'edged_turquoise'=>['albs'=>'Edged Dilute Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'dd','edged'=>'EdEd']],
        'edged_turquoise_dark'=>['albs'=>'Edged Dilute Medium Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'Dd','edged'=>'EdEd']],
        'edged_turquoise_olive'=>['albs'=>'Edged Dilute Dark Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'DD','edged'=>'EdEd']],
        'edged_seagreen'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','edged'=>'EdEd']],
        'edged_seagreen_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','edged'=>'EdEd']],
        'edged_seagreen_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','edged'=>'EdEd']],
        // Pale Headed（12色）
        'sf_paleheaded_green'=>['albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'dd','pale_headed'=>'+ph']],
        'paleheaded_green'=>['albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'dd','pale_headed'=>'phph']],
        'sf_paleheaded_darkgreen'=>['albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'Dd','pale_headed'=>'+ph']],
        'paleheaded_darkgreen'=>['albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'Dd','pale_headed'=>'phph']],
        'sf_paleheaded_olive'=>['albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'DD','pale_headed'=>'+ph']],
        'paleheaded_olive'=>['albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'DD','pale_headed'=>'phph']],
        'sf_paleheaded_aqua'=>['albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'dd','pale_headed'=>'+ph']],
        'paleheaded_aqua'=>['albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'dd','pale_headed'=>'phph']],
        'sf_paleheaded_aqua_dark'=>['albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'Dd','pale_headed'=>'+ph']],
        'paleheaded_aqua_dark'=>['albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'Dd','pale_headed'=>'phph']],
        'sf_paleheaded_aqua_olive'=>['albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'DD','pale_headed'=>'+ph']],
        'paleheaded_aqua_olive'=>['albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'DD','pale_headed'=>'phph']],
        'sf_paleheaded_turquoise'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','pale_headed'=>'+ph']],
        'paleheaded_turquoise'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','pale_headed'=>'phph']],
        'sf_paleheaded_turquoise_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','pale_headed'=>'+ph']],
        'paleheaded_turquoise_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','pale_headed'=>'phph']],
        'sf_paleheaded_turquoise_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','pale_headed'=>'+ph']],
        'paleheaded_turquoise_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','pale_headed'=>'phph']],
        'sf_paleheaded_seagreen'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','pale_headed'=>'+ph']],
        'paleheaded_seagreen'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','pale_headed'=>'phph']],
        'sf_paleheaded_seagreen_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','pale_headed'=>'+ph']],
        'paleheaded_seagreen_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','pale_headed'=>'phph']],
        'sf_paleheaded_seagreen_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','pale_headed'=>'+ph']],
        'paleheaded_seagreen_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','pale_headed'=>'phph']],
            // ============================================================
        // TIER 2: Opaline + INO（4色）#157-160
        // ============================================================
        'opaline_lutino'=>['albs'=>'Opaline Lutino','genotype'=>['parblue'=>'++','opaline'=>'opop','ino'=>'inoino']],
        'opaline_creamino'=>['albs'=>'Opaline Creamino','genotype'=>['parblue'=>'aqaq','opaline'=>'opop','ino'=>'inoino']],
        'opaline_creamino_seagreen'=>['albs'=>'Opaline Seagreen Par-Blue Creamino','genotype'=>['parblue'=>'tqaq','opaline'=>'opop','ino'=>'inoino']],
        'opaline_pure_white'=>['albs'=>'Opaline Whitefaced Par-Blue Creamino','genotype'=>['parblue'=>'tqtq','opaline'=>'opop','ino'=>'inoino']],
        // ============================================================
        // TIER 2: Opaline + Cinnamon（12色）#161-172
        // ============================================================
        'opaline_cinnamon_green'=>['albs'=>'Opaline American Cinnamon Green','genotype'=>['parblue'=>'++','dark'=>'dd','opaline'=>'opop','cinnamon'=>'cincin']],
        'opaline_cinnamon_darkgreen'=>['albs'=>'Opaline American Cinnamon Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','opaline'=>'opop','cinnamon'=>'cincin']],
        'opaline_cinnamon_olive'=>['albs'=>'Opaline American Cinnamon Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','opaline'=>'opop','cinnamon'=>'cincin']],
        'opaline_cinnamon_aqua'=>['albs'=>'Opaline American Cinnamon Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','opaline'=>'opop','cinnamon'=>'cincin']],
        'opaline_cinnamon_aqua_dark'=>['albs'=>'Opaline American Cinnamon Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','opaline'=>'opop','cinnamon'=>'cincin']],
        'opaline_cinnamon_aqua_olive'=>['albs'=>'Opaline American Cinnamon Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','opaline'=>'opop','cinnamon'=>'cincin']],
        'opaline_cinnamon_turquoise'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','opaline'=>'opop','cinnamon'=>'cincin']],
        'opaline_cinnamon_turquoise_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','opaline'=>'opop','cinnamon'=>'cincin']],
        'opaline_cinnamon_turquoise_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','opaline'=>'opop','cinnamon'=>'cincin']],
        'opaline_cinnamon_seagreen'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','opaline'=>'opop','cinnamon'=>'cincin']],
        'opaline_cinnamon_seagreen_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','opaline'=>'opop','cinnamon'=>'cincin']],
        'opaline_cinnamon_seagreen_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','opaline'=>'opop','cinnamon'=>'cincin']],
        // ============================================================
        // TIER 2: Opaline + Pallid（12色）#173-184
        // ============================================================
        'opaline_pallid_green'=>['albs'=>'Opaline Australian Cinnamon Green','genotype'=>['parblue'=>'++','dark'=>'dd','opaline'=>'opop','ino'=>'pldpld']],
        'opaline_pallid_darkgreen'=>['albs'=>'Opaline Australian Cinnamon Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','opaline'=>'opop','ino'=>'pldpld']],
        'opaline_pallid_olive'=>['albs'=>'Opaline Australian Cinnamon Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','opaline'=>'opop','ino'=>'pldpld']],
        'opaline_pallid_aqua'=>['albs'=>'Opaline Australian Cinnamon Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','opaline'=>'opop','ino'=>'pldpld']],
        'opaline_pallid_aqua_dark'=>['albs'=>'Opaline Australian Cinnamon Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','opaline'=>'opop','ino'=>'pldpld']],
        'opaline_pallid_aqua_olive'=>['albs'=>'Opaline Australian Cinnamon Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','opaline'=>'opop','ino'=>'pldpld']],
        'opaline_pallid_turquoise'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','opaline'=>'opop','ino'=>'pldpld']],
        'opaline_pallid_turquoise_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','opaline'=>'opop','ino'=>'pldpld']],
        'opaline_pallid_turquoise_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','opaline'=>'opop','ino'=>'pldpld']],
        'opaline_pallid_seagreen'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','opaline'=>'opop','ino'=>'pldpld']],
        'opaline_pallid_seagreen_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','opaline'=>'opop','ino'=>'pldpld']],
        'opaline_pallid_seagreen_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','opaline'=>'opop','ino'=>'pldpld']],
        // ============================================================
        // TIER 2: Opaline + Violet
        // ============================================================
        'opaline_violet_aqua'=>['albs'=>'Opaline Violet Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','opaline'=>'opop','violet'=>'Vv']],
        'opaline_violet_aqua_dark'=>['albs'=>'Opaline Violet Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','opaline'=>'opop','violet'=>'Vv']],
        'opaline_violet_aqua_olive'=>['albs'=>'Opaline Violet Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','opaline'=>'opop','violet'=>'Vv']],
        'opaline_violet_turquoise'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','opaline'=>'opop','violet'=>'Vv']],
        'opaline_violet_turquoise_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','opaline'=>'opop','violet'=>'Vv']],
        'opaline_violet_turquoise_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','opaline'=>'opop','violet'=>'Vv']],
        'opaline_violet_seagreen'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','opaline'=>'opop','violet'=>'Vv']],
        'opaline_violet_seagreen_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','opaline'=>'opop','violet'=>'Vv']],
        'opaline_violet_seagreen_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','opaline'=>'opop','violet'=>'Vv']],

        // ============================================================
        // TIER 2: Opaline + Pied Dom（12色）#193-204
        // ============================================================
        'opaline_pied_dom_green'=>['albs'=>'Opaline Pied Green','genotype'=>['parblue'=>'++','dark'=>'dd','opaline'=>'opop','pied_dom'=>'Pi+']],
        'opaline_pied_dom_darkgreen'=>['albs'=>'Opaline Pied Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','opaline'=>'opop','pied_dom'=>'Pi+']],
        'opaline_pied_dom_olive'=>['albs'=>'Opaline Pied Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','opaline'=>'opop','pied_dom'=>'Pi+']],
        'opaline_pied_dom_aqua'=>['albs'=>'Opaline Pied Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','opaline'=>'opop','pied_dom'=>'Pi+']],
        'opaline_pied_dom_aqua_dark'=>['albs'=>'Opaline Pied Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','opaline'=>'opop','pied_dom'=>'Pi+']],
        'opaline_pied_dom_aqua_olive'=>['albs'=>'Opaline Pied Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','opaline'=>'opop','pied_dom'=>'Pi+']],
        'opaline_pied_dom_turquoise'=>['albs'=>'Opaline Pied Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'dd','opaline'=>'opop','pied_dom'=>'Pi+']],
        'opaline_pied_dom_turquoise_dark'=>['albs'=>'Opaline Pied Medium Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'Dd','opaline'=>'opop','pied_dom'=>'Pi+']],
        'opaline_pied_dom_turquoise_olive'=>['albs'=>'Opaline Pied Dark Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'DD','opaline'=>'opop','pied_dom'=>'Pi+']],
        'opaline_pied_dom_seagreen'=>['albs'=>'Opaline Pied Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'dd','opaline'=>'opop','pied_dom'=>'Pi+']],
        'opaline_pied_dom_seagreen_dark'=>['albs'=>'Opaline Pied Medium Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'Dd','opaline'=>'opop','pied_dom'=>'Pi+']],
        'opaline_pied_dom_seagreen_olive'=>['albs'=>'Opaline Pied Dark Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'DD','opaline'=>'opop','pied_dom'=>'Pi+']],
        // ============================================================
        // TIER 2: Opaline + Orangefaced（12色）#205-216
        // ============================================================
        'opaline_orangefaced_green'=>['albs'=>'Opaline Orangefaced Green','genotype'=>['parblue'=>'++','dark'=>'dd','opaline'=>'opop','orangeface'=>'ofof']],
        'opaline_orangefaced_darkgreen'=>['albs'=>'Opaline Orangefaced Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','opaline'=>'opop','orangeface'=>'ofof']],
        'opaline_orangefaced_olive'=>['albs'=>'Opaline Orangefaced Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','opaline'=>'opop','orangeface'=>'ofof']],
        'opaline_yellowfaced_aqua'=>['albs'=>'Opaline Yellowfaced Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','opaline'=>'opop','orangeface'=>'ofof']],
        'opaline_yellowfaced_aqua_dark'=>['albs'=>'Opaline Yellowfaced Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','opaline'=>'opop','orangeface'=>'ofof']],
        'opaline_yellowfaced_aqua_olive'=>['albs'=>'Opaline Yellowfaced Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','opaline'=>'opop','orangeface'=>'ofof']],
        'opaline_yellowfaced_turquoise'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','opaline'=>'opop','orangeface'=>'ofof']],
        'opaline_yellowfaced_turquoise_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','opaline'=>'opop','orangeface'=>'ofof']],
        'opaline_yellowfaced_turquoise_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','opaline'=>'opop','orangeface'=>'ofof']],
        'opaline_yellowfaced_seagreen'=>['albs'=>'Opaline Yellowfaced Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'dd','opaline'=>'opop','orangeface'=>'ofof']],
        'opaline_yellowfaced_seagreen_dark'=>['albs'=>'Opaline Yellowfaced Medium Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'Dd','opaline'=>'opop','orangeface'=>'ofof']],
        'opaline_yellowfaced_seagreen_olive'=>['albs'=>'Opaline Yellowfaced Dark Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'DD','opaline'=>'opop','orangeface'=>'ofof']],
        // ============================================================
        // TIER 2: Opaline + Edged（12色）#217-228
        // ============================================================
        'opaline_edged_green'=>['albs'=>'Opaline Edged Dilute Green','genotype'=>['parblue'=>'++','dark'=>'dd','opaline'=>'opop','edged'=>'EdEd']],
        'opaline_edged_darkgreen'=>['albs'=>'Opaline Edged Dilute Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','opaline'=>'opop','edged'=>'EdEd']],
        'opaline_edged_olive'=>['albs'=>'Opaline Edged Dilute Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','opaline'=>'opop','edged'=>'EdEd']],
        'opaline_edged_aqua'=>['albs'=>'Opaline Edged Dilute Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','opaline'=>'opop','edged'=>'EdEd']],
        'opaline_edged_aqua_dark'=>['albs'=>'Opaline Edged Dilute Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','opaline'=>'opop','edged'=>'EdEd']],
        'opaline_edged_aqua_olive'=>['albs'=>'Opaline Edged Dilute Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','opaline'=>'opop','edged'=>'EdEd']],
        'opaline_edged_turquoise'=>['albs'=>'Opaline Edged Dilute Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'dd','opaline'=>'opop','edged'=>'EdEd']],
        'opaline_edged_turquoise_dark'=>['albs'=>'Opaline Edged Dilute Medium Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'Dd','opaline'=>'opop','edged'=>'EdEd']],
        'opaline_edged_turquoise_olive'=>['albs'=>'Opaline Edged Dilute Dark Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'DD','opaline'=>'opop','edged'=>'EdEd']],
        'opaline_edged_seagreen'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','opaline'=>'opop','edged'=>'EdEd']],
        'opaline_edged_seagreen_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','opaline'=>'opop','edged'=>'EdEd']],
        'opaline_edged_seagreen_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','opaline'=>'opop','edged'=>'EdEd']],
        // ============================================================
        // TIER 2: Violet + Pied Dom
        // ============================================================
        'violet_pied_dom_aqua'=>['albs'=>'Violet Pied Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','violet'=>'Vv','pied_dom'=>'Pi+']],
        'violet_pied_dom_aqua_dark'=>['albs'=>'Violet Pied Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','violet'=>'Vv','pied_dom'=>'Pi+']],
        'violet_pied_dom_aqua_olive'=>['albs'=>'Violet Pied Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','violet'=>'Vv','pied_dom'=>'Pi+']],
        'violet_pied_dom_turquoise'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','violet'=>'Vv','pied_dom'=>'Pi+']],
        'violet_pied_dom_turquoise_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','violet'=>'Vv','pied_dom'=>'Pi+']],
        'violet_pied_dom_turquoise_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','violet'=>'Vv','pied_dom'=>'Pi+']],
        'violet_pied_dom_seagreen'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','violet'=>'Vv','pied_dom'=>'Pi+']],
        'violet_pied_dom_seagreen_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','violet'=>'Vv','pied_dom'=>'Pi+']],
        'violet_pied_dom_seagreen_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','violet'=>'Vv','pied_dom'=>'Pi+']],
        // ============================================================
        // TIER 2: Violet + Edged
        // ============================================================
        'violet_edged_aqua'=>['albs'=>'Violet Edged Dilute Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','violet'=>'Vv','edged'=>'EdEd']],
        'violet_edged_aqua_dark'=>['albs'=>'Violet Edged Dilute Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','violet'=>'Vv','edged'=>'EdEd']],
        'violet_edged_aqua_olive'=>['albs'=>'Violet Edged Dilute Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','violet'=>'Vv','edged'=>'EdEd']],
        'violet_edged_turquoise'=>['albs'=>'Violet Edged Dilute Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'dd','violet'=>'Vv','edged'=>'EdEd']],
        'violet_edged_turquoise_dark'=>['albs'=>'Violet Edged Dilute Medium Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'Dd','violet'=>'Vv','edged'=>'EdEd']],
        'violet_edged_turquoise_olive'=>['albs'=>'Violet Edged Dilute Dark Whitefaced Par-Blue','genotype'=>['parblue'=>'tqtq','dark'=>'DD','violet'=>'Vv','edged'=>'EdEd']],
        'violet_edged_seagreen'=>['albs'=>'Violet Edged Dilute Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'dd','violet'=>'Vv','edged'=>'EdEd']],
        'violet_edged_seagreen_dark'=>['albs'=>'Violet Edged Dilute Medium Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'Dd','violet'=>'Vv','edged'=>'EdEd']],
        'violet_edged_seagreen_olive'=>['albs'=>'Violet Edged Dilute Dark Seagreen Par-Blue','genotype'=>['parblue'=>'tqaq','dark'=>'DD','violet'=>'Vv','edged'=>'EdEd']],
        // ============================================================
        // TIER 2: Pied Dom + Cinnamon（12色）#245-256
        // ============================================================
        'pied_dom_cinnamon_green'=>['albs'=>'Pied American Cinnamon Green','genotype'=>['parblue'=>'++','dark'=>'dd','pied_dom'=>'Pi+','cinnamon'=>'cincin']],
        'pied_dom_cinnamon_darkgreen'=>['albs'=>'Pied American Cinnamon Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','pied_dom'=>'Pi+','cinnamon'=>'cincin']],
        'pied_dom_cinnamon_olive'=>['albs'=>'Pied American Cinnamon Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','pied_dom'=>'Pi+','cinnamon'=>'cincin']],
        'pied_dom_cinnamon_aqua'=>['albs'=>'Pied American Cinnamon Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','pied_dom'=>'Pi+','cinnamon'=>'cincin']],
        'pied_dom_cinnamon_aqua_dark'=>['albs'=>'Pied American Cinnamon Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','pied_dom'=>'Pi+','cinnamon'=>'cincin']],
        'pied_dom_cinnamon_aqua_olive'=>['albs'=>'Pied American Cinnamon Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','pied_dom'=>'Pi+','cinnamon'=>'cincin']],
        'pied_dom_cinnamon_turquoise'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','pied_dom'=>'Pi+','cinnamon'=>'cincin']],
        'pied_dom_cinnamon_turquoise_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','pied_dom'=>'Pi+','cinnamon'=>'cincin']],
        'pied_dom_cinnamon_turquoise_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','pied_dom'=>'Pi+','cinnamon'=>'cincin']],
        'pied_dom_cinnamon_seagreen'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','pied_dom'=>'Pi+','cinnamon'=>'cincin']],
        'pied_dom_cinnamon_seagreen_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','pied_dom'=>'Pi+','cinnamon'=>'cincin']],
        'pied_dom_cinnamon_seagreen_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','pied_dom'=>'Pi+','cinnamon'=>'cincin']],
        // ============================================================
        // TIER 2: Pied Dom + Pallid（12色）#257-268
        // ============================================================
        'pied_dom_pallid_green'=>['albs'=>'Pied Australian Cinnamon Green','genotype'=>['parblue'=>'++','dark'=>'dd','pied_dom'=>'Pi+','ino'=>'pldpld']],
        'pied_dom_pallid_darkgreen'=>['albs'=>'Pied Australian Cinnamon Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','pied_dom'=>'Pi+','ino'=>'pldpld']],
        'pied_dom_pallid_olive'=>['albs'=>'Pied Australian Cinnamon Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','pied_dom'=>'Pi+','ino'=>'pldpld']],
        'pied_dom_pallid_aqua'=>['albs'=>'Pied Australian Cinnamon Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','pied_dom'=>'Pi+','ino'=>'pldpld']],
        'pied_dom_pallid_aqua_dark'=>['albs'=>'Pied Australian Cinnamon Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','pied_dom'=>'Pi+','ino'=>'pldpld']],
        'pied_dom_pallid_aqua_olive'=>['albs'=>'Pied Australian Cinnamon Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','pied_dom'=>'Pi+','ino'=>'pldpld']],
        'pied_dom_pallid_turquoise'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','pied_dom'=>'Pi+','ino'=>'pldpld']],
        'pied_dom_pallid_turquoise_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','pied_dom'=>'Pi+','ino'=>'pldpld']],
        'pied_dom_pallid_turquoise_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','pied_dom'=>'Pi+','ino'=>'pldpld']],
        'pied_dom_pallid_seagreen'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','pied_dom'=>'Pi+','ino'=>'pldpld']],
        'pied_dom_pallid_seagreen_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','pied_dom'=>'Pi+','ino'=>'pldpld']],
        'pied_dom_pallid_seagreen_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','pied_dom'=>'Pi+','ino'=>'pldpld']],
        // ============================================================
        // TIER 2: Pied Dom + Orangefaced（12色）#269-280
        // ============================================================
        'pied_dom_orangefaced_green'=>['albs'=>'Pied Orangefaced Green','genotype'=>['parblue'=>'++','dark'=>'dd','pied_dom'=>'Pi+','orangeface'=>'ofof']],
        'pied_dom_orangefaced_darkgreen'=>['albs'=>'Pied Orangefaced Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','pied_dom'=>'Pi+','orangeface'=>'ofof']],
        'pied_dom_orangefaced_olive'=>['albs'=>'Pied Orangefaced Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','pied_dom'=>'Pi+','orangeface'=>'ofof']],
        'pied_dom_yellowfaced_aqua'=>['albs'=>'Pied Yellowfaced Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','pied_dom'=>'Pi+','orangeface'=>'ofof']],
        'pied_dom_yellowfaced_aqua_dark'=>['albs'=>'Pied Yellowfaced Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','pied_dom'=>'Pi+','orangeface'=>'ofof']],
        'pied_dom_yellowfaced_aqua_olive'=>['albs'=>'Pied Yellowfaced Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','pied_dom'=>'Pi+','orangeface'=>'ofof']],
        'pied_dom_yellowfaced_turquoise'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','pied_dom'=>'Pi+','orangeface'=>'ofof']],
        'pied_dom_yellowfaced_turquoise_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','pied_dom'=>'Pi+','orangeface'=>'ofof']],
        'pied_dom_yellowfaced_turquoise_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','pied_dom'=>'Pi+','orangeface'=>'ofof']],
        'pied_dom_yellowfaced_seagreen'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','pied_dom'=>'Pi+','orangeface'=>'ofof']],
        'pied_dom_yellowfaced_seagreen_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','pied_dom'=>'Pi+','orangeface'=>'ofof']],
        'pied_dom_yellowfaced_seagreen_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','pied_dom'=>'Pi+','orangeface'=>'ofof']],
        // ============================================================
        // TIER 2: Pied Dom + Edged（12色）#281-292
        // ============================================================
        'pied_dom_edged_green'=>['albs'=>'Pied Edged Dilute Green','genotype'=>['parblue'=>'++','dark'=>'dd','pied_dom'=>'Pi+','edged'=>'EdEd']],
        'pied_dom_edged_darkgreen'=>['albs'=>'Pied Edged Dilute Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','pied_dom'=>'Pi+','edged'=>'EdEd']],
        'pied_dom_edged_olive'=>['albs'=>'Pied Edged Dilute Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','pied_dom'=>'Pi+','edged'=>'EdEd']],
        'pied_dom_edged_aqua'=>['albs'=>'Pied Edged Dilute Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'dd','pied_dom'=>'Pi+','edged'=>'EdEd']],
        'pied_dom_edged_aqua_dark'=>['albs'=>'Pied Edged Dilute Medium Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'Dd','pied_dom'=>'Pi+','edged'=>'EdEd']],
        'pied_dom_edged_aqua_olive'=>['albs'=>'Pied Edged Dilute Dark Par-Blue','genotype'=>['parblue'=>'aqaq','dark'=>'DD','pied_dom'=>'Pi+','edged'=>'EdEd']],
        'pied_dom_edged_turquoise'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','pied_dom'=>'Pi+','edged'=>'EdEd']],
        'pied_dom_edged_turquoise_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','pied_dom'=>'Pi+','edged'=>'EdEd']],
        'pied_dom_edged_turquoise_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','pied_dom'=>'Pi+','edged'=>'EdEd']],
        'pied_dom_edged_seagreen'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','pied_dom'=>'Pi+','edged'=>'EdEd']],
        'pied_dom_edged_seagreen_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','pied_dom'=>'Pi+','edged'=>'EdEd']],
        'pied_dom_edged_seagreen_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','pied_dom'=>'Pi+','edged'=>'EdEd']],
        // ============================================================
        // TIER 2: Orangefaced + INO（4色）#293-296
        // ============================================================
        'orangefaced_lutino'=>['albs'=>'Orangefaced Lutino','genotype'=>['parblue'=>'++','orangeface'=>'ofof','ino'=>'inoino']],
        'yellowfaced_creamino'=>['albs'=>null,'genotype'=>['parblue'=>'aqaq','orangeface'=>'ofof','ino'=>'inoino']],
        'yellowfaced_creamino_seagreen'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','orangeface'=>'ofof','ino'=>'inoino']],
        'yellowfaced_pure_white'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','orangeface'=>'ofof','ino'=>'inoino']],
        // ペールヘッドの INO（SF・DF）。Lovebirds Compendium p.391 が "SF / DF pale headed SL ino green" を別の見た目として書き分ける
        // （ペールヘッドは赤いサイッタシンを減らす変異で、SL ino でもサイッタシンは見える: p.325・p.388。docs/evidence.md 2d 節）。
        // 基本色はオレンジフェイスの INO と同じ4つ。名前は generateColorName と同じ。ALBS 区分は未確認なので null
        'sf_paleheaded_lutino'=>['albs'=>null,'genotype'=>['parblue'=>'++','pale_headed'=>'+ph','ino'=>'inoino']],
        'paleheaded_lutino'=>['albs'=>null,'genotype'=>['parblue'=>'++','pale_headed'=>'phph','ino'=>'inoino']],
        'sf_paleheaded_creamino'=>['albs'=>null,'genotype'=>['parblue'=>'aqaq','pale_headed'=>'+ph','ino'=>'inoino']],
        'paleheaded_creamino'=>['albs'=>null,'genotype'=>['parblue'=>'aqaq','pale_headed'=>'phph','ino'=>'inoino']],
        'sf_paleheaded_creamino_seagreen'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','pale_headed'=>'+ph','ino'=>'inoino']],
        'paleheaded_creamino_seagreen'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','pale_headed'=>'phph','ino'=>'inoino']],
        'sf_paleheaded_pure_white'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','pale_headed'=>'+ph','ino'=>'inoino']],
        'paleheaded_pure_white'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','pale_headed'=>'phph','ino'=>'inoino']],
        // ============================================================
        // TIER 2: Orangefaced + Edged（12色）#297-308
        // ============================================================
        'orangefaced_edged_green'=>['albs'=>'Orangefaced Edged Dilute Green','genotype'=>['parblue'=>'++','dark'=>'dd','orangeface'=>'ofof','edged'=>'EdEd']],
        'orangefaced_edged_darkgreen'=>['albs'=>'Orangefaced Edged Dilute Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','orangeface'=>'ofof','edged'=>'EdEd']],
        'orangefaced_edged_olive'=>['albs'=>'Orangefaced Edged Dilute Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','orangeface'=>'ofof','edged'=>'EdEd']],
        'yellowfaced_edged_aqua'=>['albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'dd','orangeface'=>'ofof','edged'=>'EdEd']],
        'yellowfaced_edged_aqua_dark'=>['albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'Dd','orangeface'=>'ofof','edged'=>'EdEd']],
        'yellowfaced_edged_aqua_olive'=>['albs'=>null,'genotype'=>['parblue'=>'aqaq','dark'=>'DD','orangeface'=>'ofof','edged'=>'EdEd']],
        'yellowfaced_edged_turquoise'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'dd','orangeface'=>'ofof','edged'=>'EdEd']],
        'yellowfaced_edged_turquoise_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'Dd','orangeface'=>'ofof','edged'=>'EdEd']],
        'yellowfaced_edged_turquoise_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqtq','dark'=>'DD','orangeface'=>'ofof','edged'=>'EdEd']],
        'yellowfaced_edged_seagreen'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'dd','orangeface'=>'ofof','edged'=>'EdEd']],
        'yellowfaced_edged_seagreen_dark'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'Dd','orangeface'=>'ofof','edged'=>'EdEd']],
        'yellowfaced_edged_seagreen_olive'=>['albs'=>null,'genotype'=>['parblue'=>'tqaq','dark'=>'DD','orangeface'=>'ofof','edged'=>'EdEd']],
        // グリーン系のバイオレット（1因子・2因子）と、ブルー系のバイオレット2因子。上のブルー系1因子の各色と同じ組み合わせ。
        // 名前は generateColorName と同じ。出典 Lovebirds Compendium pp.551–560（docs/evidence.md 2c 節）。
        // ALBS 名: ALBS の区分表（ALBS_PEACHFACED_CLASSES）に Violet Green・Opaline Violet Green・Pied Violet Green の区分がある
        // 1因子の色に付ける（「品評会に出せない」p.552 は出典の側の規則で、ALBS の区分とは別）。エッジドのグリーン系バイオレットは
        // 区分表に無いので null。2因子（DF）はブルー系と同じく ALBS 区分が未確認なので null
        'df_violet_aqua'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'aqaq','dark'=>'dd']],
        'violet_green'=>['albs'=>'Violet Green','genotype'=>['parblue'=>'++','dark'=>'dd','violet'=>'Vv']],
        'df_violet_green'=>['albs'=>null,'genotype'=>['parblue'=>'++','violet'=>'VV','dark'=>'dd']],
        'df_violet_aqua_dark'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'aqaq','dark'=>'Dd']],
        'violet_darkgreen'=>['albs'=>'Violet Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','violet'=>'Vv']],
        'df_violet_darkgreen'=>['albs'=>null,'genotype'=>['parblue'=>'++','violet'=>'VV','dark'=>'Dd']],
        'df_violet_aqua_olive'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'aqaq','dark'=>'DD']],
        'violet_olive'=>['albs'=>'Violet Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','violet'=>'Vv']],
        'df_violet_olive'=>['albs'=>null,'genotype'=>['parblue'=>'++','violet'=>'VV','dark'=>'DD']],
        'df_violet_turquoise'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqtq','dark'=>'dd']],
        'df_violet_turquoise_dark'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqtq','dark'=>'Dd']],
        'df_violet_turquoise_olive'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqtq','dark'=>'DD']],
        'df_violet_seagreen'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqaq','dark'=>'dd']],
        'df_violet_seagreen_dark'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqaq','dark'=>'Dd']],
        'df_violet_seagreen_olive'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqaq','dark'=>'DD']],
        'opaline_df_violet_aqua'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'aqaq','dark'=>'dd','opaline'=>'opop']],
        'opaline_violet_green'=>['albs'=>'Opaline Violet Green','genotype'=>['parblue'=>'++','dark'=>'dd','opaline'=>'opop','violet'=>'Vv']],
        'opaline_df_violet_green'=>['albs'=>null,'genotype'=>['parblue'=>'++','violet'=>'VV','dark'=>'dd','opaline'=>'opop']],
        'opaline_df_violet_aqua_dark'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'aqaq','dark'=>'Dd','opaline'=>'opop']],
        'opaline_violet_darkgreen'=>['albs'=>'Opaline Violet Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','opaline'=>'opop','violet'=>'Vv']],
        'opaline_df_violet_darkgreen'=>['albs'=>null,'genotype'=>['parblue'=>'++','violet'=>'VV','dark'=>'Dd','opaline'=>'opop']],
        'opaline_df_violet_aqua_olive'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'aqaq','dark'=>'DD','opaline'=>'opop']],
        'opaline_violet_olive'=>['albs'=>'Opaline Violet Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','opaline'=>'opop','violet'=>'Vv']],
        'opaline_df_violet_olive'=>['albs'=>null,'genotype'=>['parblue'=>'++','violet'=>'VV','dark'=>'DD','opaline'=>'opop']],
        'opaline_df_violet_turquoise'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqtq','dark'=>'dd','opaline'=>'opop']],
        'opaline_df_violet_turquoise_dark'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqtq','dark'=>'Dd','opaline'=>'opop']],
        'opaline_df_violet_turquoise_olive'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqtq','dark'=>'DD','opaline'=>'opop']],
        'opaline_df_violet_seagreen'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqaq','dark'=>'dd','opaline'=>'opop']],
        'opaline_df_violet_seagreen_dark'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqaq','dark'=>'Dd','opaline'=>'opop']],
        'opaline_df_violet_seagreen_olive'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqaq','dark'=>'DD','opaline'=>'opop']],
        'df_violet_pied_dom_aqua'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'aqaq','dark'=>'dd','pied_dom'=>'Pi+']],
        'violet_pied_dom_green'=>['albs'=>'Violet Pied Green','genotype'=>['parblue'=>'++','dark'=>'dd','violet'=>'Vv','pied_dom'=>'Pi+']],
        'df_violet_pied_dom_green'=>['albs'=>null,'genotype'=>['parblue'=>'++','violet'=>'VV','dark'=>'dd','pied_dom'=>'Pi+']],
        'df_violet_pied_dom_aqua_dark'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'aqaq','dark'=>'Dd','pied_dom'=>'Pi+']],
        'violet_pied_dom_darkgreen'=>['albs'=>'Violet Pied Medium Green','genotype'=>['parblue'=>'++','dark'=>'Dd','violet'=>'Vv','pied_dom'=>'Pi+']],
        'df_violet_pied_dom_darkgreen'=>['albs'=>null,'genotype'=>['parblue'=>'++','violet'=>'VV','dark'=>'Dd','pied_dom'=>'Pi+']],
        'df_violet_pied_dom_aqua_olive'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'aqaq','dark'=>'DD','pied_dom'=>'Pi+']],
        'violet_pied_dom_olive'=>['albs'=>'Violet Pied Dark Green','genotype'=>['parblue'=>'++','dark'=>'DD','violet'=>'Vv','pied_dom'=>'Pi+']],
        'df_violet_pied_dom_olive'=>['albs'=>null,'genotype'=>['parblue'=>'++','violet'=>'VV','dark'=>'DD','pied_dom'=>'Pi+']],
        'df_violet_pied_dom_turquoise'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqtq','dark'=>'dd','pied_dom'=>'Pi+']],
        'df_violet_pied_dom_turquoise_dark'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqtq','dark'=>'Dd','pied_dom'=>'Pi+']],
        'df_violet_pied_dom_turquoise_olive'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqtq','dark'=>'DD','pied_dom'=>'Pi+']],
        'df_violet_pied_dom_seagreen'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqaq','dark'=>'dd','pied_dom'=>'Pi+']],
        'df_violet_pied_dom_seagreen_dark'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqaq','dark'=>'Dd','pied_dom'=>'Pi+']],
        'df_violet_pied_dom_seagreen_olive'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqaq','dark'=>'DD','pied_dom'=>'Pi+']],
        'df_violet_edged_aqua'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'aqaq','dark'=>'dd','edged'=>'EdEd']],
        'violet_edged_green'=>['albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'dd','violet'=>'Vv','edged'=>'EdEd']],
        'df_violet_edged_green'=>['albs'=>null,'genotype'=>['parblue'=>'++','violet'=>'VV','dark'=>'dd','edged'=>'EdEd']],
        'df_violet_edged_aqua_dark'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'aqaq','dark'=>'Dd','edged'=>'EdEd']],
        'violet_edged_darkgreen'=>['albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'Dd','violet'=>'Vv','edged'=>'EdEd']],
        'df_violet_edged_darkgreen'=>['albs'=>null,'genotype'=>['parblue'=>'++','violet'=>'VV','dark'=>'Dd','edged'=>'EdEd']],
        'df_violet_edged_aqua_olive'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'aqaq','dark'=>'DD','edged'=>'EdEd']],
        'violet_edged_olive'=>['albs'=>null,'genotype'=>['parblue'=>'++','dark'=>'DD','violet'=>'Vv','edged'=>'EdEd']],
        'df_violet_edged_olive'=>['albs'=>null,'genotype'=>['parblue'=>'++','violet'=>'VV','dark'=>'DD','edged'=>'EdEd']],
        'df_violet_edged_turquoise'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqtq','dark'=>'dd','edged'=>'EdEd']],
        'df_violet_edged_turquoise_dark'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqtq','dark'=>'Dd','edged'=>'EdEd']],
        'df_violet_edged_turquoise_olive'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqtq','dark'=>'DD','edged'=>'EdEd']],
        'df_violet_edged_seagreen'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqaq','dark'=>'dd','edged'=>'EdEd']],
        'df_violet_edged_seagreen_dark'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqaq','dark'=>'Dd','edged'=>'EdEd']],
        'df_violet_edged_seagreen_olive'=>['albs'=>null,'genotype'=>['violet'=>'VV','parblue'=>'tqaq','dark'=>'DD','edged'=>'EdEd']],
]; // COLOURS 終了

    
    /** 羽色の表に、遺伝子型から求まる名前・目の色・分類を足したもの。色のキー → ja・en・eye・albs・genotype・category */
    public static function colours(): array
    {
        static $all = null;
        if ($all !== null) return $all;
        $all = [];
        foreach (self::COLOURS as $key => $def) {
            $all[$key] = self::generateColorName($def['genotype']) + ['albs' => $def['albs'], 'genotype' => $def['genotype'], 'category' => self::categoryOf($def['genotype'])];
        }
        return $all;
    }

    /** 羽色の分類のキー: 出ている変異（COLOR_NAME_PARTS の順。INO は最後）を + でつないだもの。変異が無ければ、パーブルーの見た目の遺伝子型 */
    private static function categoryOf(array $genotype): string
    {
        $r = self::genotypeData()['colorName']; $keys = [];
        $hasIno = self::inoShown($genotype);
        foreach ($r['parts'] as $n => $part) {
            if (in_array($genotype[$part['locus']] ?? '', $part['genotypes'], true) && !($hasIno && $part['noIno'])) $keys[] = self::COLOR_NAME_PARTS[$n]['allele'];
        }
        if ($hasIno) $keys[] = self::COLOR_NAME_INO_ALLELE;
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
    public static function categoryLabel(string $category, bool $isJa = true): string
    {
        $lang = $isJa ? 'ja' : 'en'; $r = self::genotypeData()['colorName'];
        $names = [self::COLOR_NAME_INO_ALLELE => self::alleleName(self::INO_LOCUS, self::COLOR_NAME_INO_ALLELE)[$lang]];
        foreach (self::COLOR_NAME_PARTS as $p) {
            $names[$p['allele']] ??= ($p['name'] ?? self::alleleName($p['locus'], $p['allele']))[$lang] . (isset($p['parblueName']) ? '/' . $p['parblueName'][$lang] : '');
        }
        $base = $r['baseNames'][$category][$r['wildDark']][$lang] ?? null;
        return ($base ?? implode('+', array_map(fn($k) => $names[$k], explode('+', $category)))) . ($isJa ? '系' : '');
    }

    /**
     * 色ラベル一覧（key => label）
     */
    public static function labels(bool $isJa = true): array
    {
        $result = [];
        foreach (self::colours() as $key => $def) {
            $result[$key] = self::displayName($def, $isJa);
        }
        return $result;
    }

    /**
     * 画面に出す羽色の名前。英語の名前には、ALBS の出陳区分名が違えば添える: 「Dark Green」はここではダーク1因子だが、
     * ALBS の Dark Green は2因子（ここの Olive）で、名前だけでは別の鳥になる
     * @param array $def 色の定義（colours() の値）か resolveColor の値
     */
    public static function displayName(array $def, bool $isJa = true): string
    {
        if ($isJa) return (string)($def['ja'] ?? '');
        $en = (string)($def['en'] ?? '');
        return isset($def['albs']) && $def['albs'] !== $en ? "$en (ALBS: {$def['albs']})" : $en;
    }

    /** 結果の行に載せる羽色の名前 ['ja', 'en']（どちらも displayName を通した、画面に出す形）。$info は resolveColor の値 */
    public static function shownNames(array $info): array
    {
        $def = (self::colours()[$info['key'] ?? ''] ?? []) + $info;
        return ['ja' => self::displayName($def), 'en' => self::displayName($def, false)];
    }

    /**
     * 羽色の名前 → キー（日本語・英語・ALBS 名を添えた英語。どの言語の画面で書き出した表も読む）
     */
    public static function labelToKey(): array
    {
        $result = [];
        foreach (self::colours() as $key => $def) {
            foreach ([$def['ja'], $def['en'], self::displayName($def, false)] as $label) $result[$label] = $key;
        }
        return $result;
    }

    /** 英語の名前のうち、ALBS が別の色の区分名に使うもの → [ここの色キー, ALBS の色キー]（「Dark Green」はここではダーク1因子、ALBS では2因子） */
    public static function namesAlbsUsesElsewhere(): array
    {
        $out = []; $albs = array_flip(array_filter(array_column(array_map(fn($k, $d) => [$k, $d['albs'] ?? null], array_keys(self::colours()), self::colours()), 1, 0)));
        foreach (self::colours() as $key => $def) if (($albs[$def['en']] ?? $key) !== $key) $out[$def['en']] = [$key, $albs[$def['en']]];
        return $out;
    }

        /**
     * Tier 3: 遺伝子型から動的に色名を生成
     * @param array $genotype 遺伝子型配列
     * @return array ['ja'=>string, 'en'=>string, 'eye'=>string]
     */
    private static function generateColorName(array $genotype): array
    {
        // 規則は genotypeData()['colorName']（COLOR_NAME_PARTS と COLOURS から導く）
        $r = self::genotypeData()['colorName'];
        $g = fn(string $l) => self::canonicalGenotype($l, (string)($genotype[$l] ?? self::wildGenotype($l)));
        // 基本色はパーブルーの「見た目」で決める。スプリット（+tq・+aq）は見た目がグリーン系なので野生型として扱う。
        // 以前は遺伝子型のまま表を引いていて、色の定義に無い組み合わせでスプリットの個体が既定の「グリーン」になり、ダーク（ダークグリーン・オリーブ）が名前から落ちていた
        $parblue = self::parblueLook($genotype) ?? $r['wildParblue'];
        $isParblue = $parblue !== $r['wildParblue'];
        $hasIno = self::inoShown($genotype);
        $parts_ja = []; $parts_en = []; $eye = self::EYE_DEFAULT;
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
            $cinnamonIno = isset($genotype[self::SHOWN_OVER_INO]) && in_array($g(self::SHOWN_OVER_INO), $r['cinnamonInoGenotypes'], true);
            $base = $r[$cinnamonIno ? 'cinnamonInoNames' : 'inoNames'][$parblue] ?? null;
        } else {
            $base = $r['baseNames'][$parblue][$g(self::DARKNESS_LOCUS)] ?? null;
        }
        // 基本の色が COLOURS に無い見た目を、「グリーン」「ルチノー」と名乗らない。足りない色は COLOURS に足す
        if ($base === null) throw new LogicException("COLOURS に基本の色が無い: $parblue " . $g(self::DARKNESS_LOCUS));
        $parts_ja[] = $base['ja'];
        $parts_en[] = $base['en'];

        return [
            'ja' => implode('', $parts_ja),
            'en' => implode(' ', $parts_en),
            'eye' => $eye,
        ];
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
        $text = fn(string $k): string => is_string($o[$k] ?? null) ? $o[$k] : '';
        return ['baseColor' => self::colorKeyFromName($text('baseColor')), 'darkness' => $text('darkness'), 'source' => $text('source')];
    }

    /**
     * 記録に書かれた羽色の名前を、正本の色キーにする（外部のファイルの書き方: 大文字小文字、ハイフン・空白の区切り、旧称）。
     * 正本に無い名前は、読み替えずにそのまま返す。空（未入力）は空のまま: 未知の羽色をグリーンとして扱わない（Unknown ≠ Wild Type）。
     * 以前は infer.php が旧称の pale-headed を正本に無いキーへ変えていて、その個体の羽色を推定に使っていなかった
     */
    public static function colorKeyFromName(string $name): string
    {
        if (isset(self::colours()[$name])) return $name;
        $key = str_replace(['-', ' '], '_', strtolower(trim($name)));
        $key = self::LEGACY_COLOR_NAMES[$key] ?? $key;
        if (isset(self::colours()[$key])) return $key;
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
        $key = self::genotypeData()['colorKey']['bySignature'][self::genotypeSignature($canon)] ?? null;
        return $key === null ? null : (string)$key;
    }

    /** 1因子で見た目に出る型か（優性 AD・不完全優性 AID。LOCI の type） */
    public static function isDominant(?string $type): bool
    {
        return $type === 'AD' || $type === 'AID';
    }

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
        return [
            'key' => null,
            'ja' => $generated['ja'],
            'en' => $generated['en'],
            // 定義に無い色には ALBS の区分名を持たせていない（区分のある色もある。区分の有無は確かめていない）。以前は組み立てた英語名を ALBS 名の欄に入れていた
            'albs' => null,
            'genotype' => $genotype,
            'eye' => $generated['eye'],
            'category' => null,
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
    /** ハプロタイプ（座位 => アレル）が、どの連鎖の組のものか。座位の並びの正本は LINKAGE_GROUPS */
    private static function lociOf(array $haplotype): array
    {
        return AgapornisLoci::lociOfGroup(AgapornisLoci::groupOf((string)array_key_first($haplotype)));
    }

    /** 並んだ座位の間で乗換えを起こす型 [乗換えの起きる境目の一覧, 確率]。率は RECOMBINATION_RATES（鍵は並びのとおり） */
    private static function crossovers(array $loci, float $minDouble): array
    {
        $rate = fn(int $a, int $b): float => AgapornisLoci::RECOMBINATION_RATES["$loci[$a]-$loci[$b]"];
        if (count($loci) === 1) return [[[], 1.0]];
        if (count($loci) === 2) return [[[], 1 - $rate(0, 1)], [[1], $rate(0, 1)]];
        if (count($loci) !== 3) throw new LogicException('linkage group of ' . count($loci) . ' loci: the gamete classes are defined for 2 or 3');   // 率の組から型の確率が決まるのは3座位まで
        // 3座位: 配偶子の4つの型の確率は、出典の3つの組換え率から一意に決まる（仮定を足さない）:
        //   1–2 の組換え = 単独1 + 二重、2–3 の組換え = 単独2 + 二重、1–3 の組換え = 単独1 + 単独2  →  二重 = (r12 + r23 − r13) / 2
        // 出典の値では二重組換えは 0 になる。出典の3つの値を同時に満たすための帰結で、二重組換えを直接数えた実測ではない。
        // $minDouble は「二重組換えが少しでもあれば答えが変わるか」を調べるときだけ使う（phasePosterior）
        $double = max($minDouble, AgapornisLoci::doubleRecombination($rate(0, 1), $rate(1, 2), $rate(0, 2)));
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
            self::haplotypeKey($Z1) => 0.5,
            'W' => 0.5,  // W染色体（伴性座位なし）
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
    public function estimate(array $familyMap, string $targetPosition, int $maxOffspring = AgapornisLoci::MAX_OFFSPRING): array
    {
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
        // 子の数の上限（画面の家系図と同じ。AgapornisLoci::MAX_OFFSPRING）。座位ごとの重みは子1羽ごとに 1/2〜1/32 倍になるので、
        // 子が数百羽あると倍精度の下限を割って 0 になり、成り立つ家系図を「矛盾」と返していた（緑 × アクアに子 1,100 羽）。
        // 上限を超える入力は計算せず、上限を伝える（誤った結論を返さない）
        if (count($familyMap['offspring'] ?? []) > $maxOffspring) throw new InvalidArgumentException('too many offspring');
        $this->familyMap = $familyMap;
        $this->targetPosition = $targetPosition;
        $this->targetBird = $this->getBirdAt($targetPosition);
        $this->prepareSameBirds();
        if (!empty($this->targetBird)) $this->targetBird = $this->getBirdAt($this->targetPosition) ?? $this->targetBird;   // 同じ1羽の、代表の位置の記録

        if (empty($this->targetBird)) throw new InvalidArgumentException('no bird at the target');
        if (empty($this->targetBird['sex'])) throw new InvalidArgumentException('no sex for the target');

        $results = [];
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
            $inference['hiddenPossible'] = empty($inference['inconsistent']) && !self::isOpen($inference) && AgapornisLoci::mayNotShow($locusKey, (string)$inference['topGenotype']);
            $results[] = $inference;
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
     * @return array|null ['loci' => [座位, 座位], 'genotypes' => [遺伝子型, 遺伝子型], 'exactPercent' => その組の確率（%）]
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
        return ['loci' => self::JOINT_LOCI, 'genotypes' => $genotypes] + self::chance($live[$best] / $total * 100);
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
        return ['sex' => $best['sex'], 'loci' => $best['loci'], 'genotypes' => $best['genotypes']] + self::chance($best['p'] * 100);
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

    /** この割合より小さい候補は、数値の誤差として候補に数えない（60 羽の子で 1e-18 になる候補など） */
    private const NEGLIGIBLE_SHARE = AgapornisLoci::ROUNDING;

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
            // ありうる候補は、重みが数値の誤差より大きいもの。割合は丸めずに持つ（積・平均・しきい値・並びは丸める前の値で決め、丸めるのは文字にする displayPercent だけ）
            $live = array_filter($post, fn($p) => $p / $total > self::NEGLIGIBLE_SHARE);
            $total = array_sum($live);
            foreach ($live as $g => $p) $this->lastShares[$g] = $p / $total * 100;
            $order = array_flip(array_keys($live));   // 同率の候補は、もとの順
            uksort($live, fn($a, $b) => abs($this->lastShares[$a] - $this->lastShares[$b]) > self::SHARE_TIE ? $this->lastShares[$b] <=> $this->lastShares[$a] : $order[$a] <=> $order[$b]);
            foreach (array_keys($live) as $g) $candidates[] = ['genotype' => (string)$g] + self::chance($this->lastShares[$g]);
        }
        $result = $this->formatLocusResult($locusKey, $config, $candidates);
        if ($total <= 0) {
            // 家系図の観察どうしが矛盾している（どの遺伝子型でも説明できない）。別の値で埋めずに、矛盾として返す
            $result['inconsistent'] = true;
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
        $undetermined = array_values(array_map(fn($r) => $r['locusKey'], array_filter($results, [self::class, 'isOpen'])));
        $linkedUndetermined = [];
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) {
            $n = count(array_intersect($cfg['loci'], $undetermined));
            if ($n >= 2) $linkedUndetermined[] = $group;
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
            // 1組として推定した座位（ダークとバイオレット）と、その最有力の組・確率。組で推定していなければ null
            'jointTop' => $jointTop,
            // 性別が不明の対象で、伴性の座位の最有力をそろえた性別・組・確率。性別が分かっていれば null
            'sexTop' => $sexTop,
            'linkedGroupsIgnored' => $linkedUndetermined,
            'undeterminedLoci' => $undetermined,
            'inconsistentLoci' => $inconsistent,
            // 矛盾した座位のうち、不完全浸透（見た目に出ない個体）で説明がつくもの
            'nonPenetranceLoci' => array_values(array_map(fn($r) => $r['locusKey'], array_filter($results, fn($r) => !empty($r['nonPenetrancePossible'])))),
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
    private static function chance(float $percent): array
    {
        return ['exactPercent' => $percent, 'percent' => GeneticsCalculator::displayPercent($percent)];
    }

    /** 確率（%）が、その値に届いているか（浮動小数の誤差の幅は、届いたとみなす） */
    private static function reaches(float $percent, float $level): bool
    {
        return $percent >= $level - self::SHARE_TIE;
    }

    /** 家族推定で、確かめたとみなす確率（%） */
    private const CONFIRMED_PERCENT = 99;
    /** 試し交配を勧めるのは、一番の候補がこの確率（%）に届かない座位 */
    private const TEST_BELOW_PERCENT = 90;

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

    /**
     * その位置の記録が、羽色か遺伝子型を言うか。何も言わない個体（空欄の祖先を推定の対象に選ぶと、画面は性別だけの個体を送る）は、同じ1羽のもう片方の位置の記録に譲る
     * （以前は「記録がある」と数えて、もう片方の位置に書いた同じ祖先の記録を捨てていた）
     */
    private function tells(string $pos): bool
    {
        $bird = $this->getBirdAt($pos);
        return GeneticsCalculator::says($bird['genotype'] ?? [], (string)($bird['phenotype']['baseColor'] ?? ''));
    }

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
        $positions = AgapornisLoci::ancestorPlaces();
        usort($positions, fn($a, $b) => substr_count($a, '_') <=> substr_count($b, '_') ?: strcmp($a, $b));   // 近い祖先から
        $under = fn(string $pos, string $top): bool => strpos($pos . '_', $top . '_') === 0;
        foreach ($positions as $main) {
            $id = GeneticsCalculator::birdId($this->familyMap[$main]['individual'] ?? null);
            if ($id === null || array_filter(array_keys($this->repeated), fn($cut) => $under($main, $cut))) continue;
            $same = [$main];
            foreach ($positions as $pos) {
                if ($pos === $main || GeneticsCalculator::birdId($this->familyMap[$pos]['individual'] ?? null) !== $id || array_filter(array_keys($this->repeated), fn($cut) => $under($pos, $cut))) continue;
                $same[] = $pos;
                $this->repeated[$pos] = true;
                foreach ($positions as $above) {
                    $to = $main . substr($above, strlen($pos));
                    if ($under($above, $pos) && $this->tells($above) && !$this->tells($to)) $this->familyMap[$to] = $this->familyMap[$above];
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
            foreach (AgapornisLoci::SEXES as $sex) {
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
        if (AgapornisLoci::childIndex($pos) !== null) {
            $sex = $this->getBirdAt($pos)['sex'] ?? null;
            return in_array($sex, AgapornisLoci::SEXES, true) ? $sex : null;
        }
        return AgapornisLoci::sexOfPlace($pos);
    }

    /** [父の位置, 母の位置]。家系図の構造上、親を持たない位置（曾祖父母）は null */
    private function parentsOf(string $pos): ?array
    {
        if (AgapornisLoci::childIndex($pos) !== null) return AgapornisLoci::PARENTS;
        return AgapornisLoci::PEDIGREE_PARENTS[$pos] ?? null;
    }

    /**
     * その位置が親である組の [配偶者の位置, 子の位置の一覧]。祖父母・曾祖父母の組の子の位置は、空欄でも含める
     * （空欄の個体は観察なしとして周辺化し、その先の記録を伝える。以前は空欄で家系が切れ、その先の祖先・子孫を使っていなかった）
     */
    private function familyOf(string $pos): array
    {
        if ($pos === 'sire' || $pos === 'dam') {
            return [$pos === 'sire' ? 'dam' : 'sire', array_values(array_filter($this->childPlaces(), fn($p) => $this->positionExists($p)))];
        }
        foreach (AgapornisLoci::PEDIGREE_PARENTS as $child => [$f, $m]) {
            if ($pos === $f || $pos === $m) return [$pos === $f ? $m : $f, [$child]];
        }
        return ['', []];
    }

    /** ダークとバイオレットを1組として同時に推定するときの鍵（遺伝子型は「ダーク&バイオレット」）。どちらも常染色体で、互いに独立に伝わる */
    private const JOINT_KEY = self::JOINT_LOCI[0] . self::JOINT_SEP . self::JOINT_LOCI[1];
    private const JOINT_LOCI = AgapornisLoci::LOOKALIKE_LOCI;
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

    /** 個体の見た目（羽色・濃さ） */
    private function phenotypeOf(array $bird): array
    {
        return GeneticsCalculator::lookOf(is_array($bird['genotype'] ?? null) ? $bird['genotype'] : [], is_array($bird['phenotype'] ?? null) ? $bird['phenotype'] : []);
    }

    /** その位置の個体の羽色が紛れる見た目なら、ありうる（ダーク, バイオレット）の組の一覧（色名どおりと、もう一方）。でなければ null */
    private function jointReadings(string $pos): ?array
    {
        $pheno = $this->phenotypeOf($this->getBirdAt($pos) ?? []);
        if (!$pheno) return null;
        $other = AgapornisLoci::violetLookalike($pheno);
        if ($other === null) return null;
        $def = AgapornisLoci::colours()[(string)($pheno['baseColor'] ?? '')]['genotype'] ?? (array)($pheno['loci'] ?? []);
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
        if ($o['value'] === null && $this->ignoreNonExpression) return 1.0;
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
            if ($canonical !== null) return ['type' => 'genotype', 'value' => $canonical];
            $this->inputIssues[] = ['position' => $pos, 'locus' => $locusKey, 'value' => $known];
        }

        $pheno = $this->phenotypeOf($bird);
        return AgapornisLoci::observedLocus($locusKey, $pheno);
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
        $top = $candidates[0] ?? null;

        return [
            'locusKey' => $locusKey,
            'topGenotype' => $top['genotype'] ?? '?',
            'topPercent' => $top['exactPercent'] ?? 0,
            'isConfirmed' => $top !== null && self::reaches($top['exactPercent'], self::CONFIRMED_PERCENT),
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
        $maybeViolet = $violet !== null && ($open($violet) || !(AgapornisLoci::genotypeData()['loci'][AgapornisLoci::VIOLET_LOCUS]['genotypes'][$violet['topGenotype']]['wild'] ?? false));
        if (isset($byLocus[AgapornisLoci::DARKNESS_LOCUS]) && $open($byLocus[AgapornisLoci::DARKNESS_LOCUS]) && $maybeViolet) {
            $joint = array_values(array_filter(self::JOINT_LOCI, fn($l) => $open($byLocus[$l])));
            $proposals[] = [
                'locus' => $joint[0],
                'loci' => $joint,
                'recommendationKey' => 'tb_dark_or_violet',
                'expectedResultKey' => 'tb_dark_or_violet_result',
                'params' => [],
                // パーブルーのスプリット × パーブルーのホモ: 子の 1/2 がパーブルー系、その 1/2 がダークかバイオレットを見せる → 1羽ごとに 1/4。8 羽で 90%
            ] + self::trial(8, 0.5 * 0.5);
        }

        // オスが INO を持つ（かもしれない）なら、娘には INO になる子が居て、ほかの変異が隠れる。息子は母（INO でないメス）の Z を必ず1本受け取るので隠れない:
        // 数えるのを息子だけにすれば、どの座位も書いた割合のとおりに出る（以前は隠れる娘も数えて、ルチノーのオスに「8羽で 99.6%」と出した。正しくは 90.0%）
        $ino = $byLocus[AgapornisLoci::INO_LOCUS];
        $data = AgapornisLoci::genotypeData();
        $mayHide = $sex === 'male' && (!empty($ino['inconsistent']) || array_filter($ino['candidates'], fn($c) => in_array(AgapornisLoci::COLOR_NAME_INO_ALLELE, $data['loci'][AgapornisLoci::INO_LOCUS]['genotypes'][$c['genotype']]['alleles'], true)));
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
        $isSexLinked = AgapornisLoci::LOCI[$locusKey]['sex_linked'];

        if ($isSexLinked && $sex !== 'male') return null;   // 伴性の座位: メスは表現型で確定するので、試し交配は要らない

        // 優性・不完全優性（ダーク・バイオレット・ドミナントパイド・ペールヘッド）: 変異アレルを持つかは、野生型（発現しない）個体との
        // 交配で分かる。子に1羽でも出れば保有、すべての子に出れば2因子の見込みが高い。発現個体のホモ（VV など）と組むと子はみな発現し、何も分からない
        $type = AgapornisLoci::LOCI[$locusKey]['type'] ?? '';
        if (AgapornisLoci::isDominant($type)) {
            // バイオレットはグリーン系の子では見分けにくい（observation と同じ扱い）ので、相手はパーブルー系（アクアなど）の非バイオレット
            return [
                'locus' => $locusKey,
                'recommendationKey' => $locusKey === AgapornisLoci::VIOLET_LOCUS ? 'tb_dominant_violet' : 'tb_dominant',
                'expectedResultKey' => 'tb_dominant_result',
                'params' => ['locus' => $locusKey],
            ] + self::trial(8, 1 / 2);
        }

        // 伴性劣性: オスのスプリット確認 → 発現メスと交配。息子にも娘にも、同じ半分の割合で出る（息子は母からも変異を受け取る）
        if ($isSexLinked) return ['locus' => $locusKey, 'recommendationKey' => 'tb_sl_male', 'expectedResultKey' => 'tb_recessive_result', 'params' => ['locus' => $locusKey]] + self::trial(5, 1 / 2);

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
        ] + self::trial(8, 1 / 2);
    }

    /** 助言に書く羽数と、子1羽に $share の割合で出る変異が、その羽数のうち1羽以上に出る確率（%、表示用） */
    private static function trial(int $n, float $share): array
    {
        return ['minOffspring' => $n, 'chance' => GeneticsCalculator::displayPercent(100 * (1 - (1 - $share) ** $n))];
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
        $own = $rec($t) ?? [];
        // 家系図の全員を、個体の一覧にして渡す（祖父母・兄弟姉妹の記録も、登録画面・交配計算と同じ規則で使う）。番号は、同じ1羽が2か所に居れば同じ番号
        // （以前は位置を番号にしていて、父方と母方の祖父が同じ1羽でも別の鳥と数え、登録画面と違う確率を出した）
        $who = function (?string $pos): ?string { $id = $pos === null ? null : GeneticsCalculator::birdId($this->getBirdAt($pos)['individual'] ?? null); return $id !== null ? "=$id" : $pos; };
        $birds = $places = $lines = [];
        foreach ([...AgapornisLoci::ancestorPlaces(), ...$this->childPlaces()] as $pos) {
            if (($r = $rec($pos)) === null) continue;
            [$f, $m] = $this->parentsOf($pos) ?? [null, null];
            $id = $who($pos); $line = array_filter([AgapornisLoci::PARENTS[0] => $f, AgapornisLoci::PARENTS[1] => $m], fn($p) => $p !== null && $this->positionExists($p));
            $bird = ['id' => $id, 'sex' => (string)$r['sex'], 'genotype' => $r['genotype'] ?? [], 'observed' => $r['phenotype'] ?? [], 'pedigree' => array_map($who, $line) + ['sire' => $who($f), 'dam' => $who($m)]];
            if (isset($birds[$id])) {   // 2か所目: 記録も親も、書いてあるほうを採る
                $first = $birds[$id]; $bird['pedigree'] = $lines[$id] + array_map($who, $line) + $bird['pedigree'];
                $bird = $this->tells($places[$id]) ? ['pedigree' => $bird['pedigree']] + $first : $bird;
            } else $places[$id] = $pos;
            $lines[$id] = ($lines[$id] ?? []) + array_map($who, $line);
            $birds[$id] = $bird;
        }
        $out = (new GeneticsCalculator())->phasePosterior($own, ...array_values((new KinPhases($birds))->around($who($t))));
        // 推定は対象自身の相を使わないので、記録にある相も添える（推定だけを出すと、記録した相が失われたように見える）
        foreach ($out as $group => $_) $out[$group]['recorded'] = GeneticsCalculator::storedPhase($group, is_array($own['genotype'] ?? null) ? $own['genotype'] : []);
        return $out;
    }

    /**
     * 子の記録が、両親の記録から生まれうるかを調べる（家系図の入力時の整合性チェック）。
     * 各個体は ['sex', 'phenotype' => ['baseColor'], 'genotype' => [座位 => 遺伝子型]]。
     * 家系推定と同じ観察の読み方で、座位ごとに「観察に合う遺伝子型の割り当てがあるか」を見る。
     * 羽色しか分からない親は、隠れたスプリットを持ちうる（グリーン × グリーン → アクアの子は成り立つ）。
     * @return array ['consistent' => bool, 'loci' => 成り立たない座位, 'nonPenetranceLoci' => 見た目に出ていない変異で説明できる座位]
     */
    public function checkOffspringConsistency(array $sire, array $dam, array $child): array
    {
        $sire['sex'] = 'male'; $dam['sex'] = 'female';
        $r = $this->estimate(['sire' => $sire, 'dam' => $dam, 'offspring' => [$child]], AgapornisLoci::childPlace(0));
        $bad = $r['confidence']['inconsistentLoci'] ?? [];
        // どの変異かを見分けられない組み合わせの羽色（ユーメラニンを減らす変異が2つ以上）は、座位ごとには何も言えない。
        // それでも、どれか1つは出ている: 両親からそのどれも出ない子なら、成り立たない
        $mixed = AgapornisLoci::eumelaninCombination(AgapornisLoci::colours()[(string)($this->phenotypeOf($child)['baseColor'] ?? '')]['genotype'] ?? []);
        if ($mixed && !$bad) {
            $any = $this->estimate(['sire' => $sire, 'dam' => $dam, 'offspring' => [['sex' => $child['sex'] ?? 'unknown', 'phenotype' => [], 'genotype' => []]]], AgapornisLoci::childPlace(0));
            $shows = fn(array $l) => in_array($l['locusKey'], AgapornisLoci::EUMELANIN_LOCI, true) && array_filter($l['candidates'], fn($c) =>   // candidates には、確率が 0 でないものだけが載る
                (AgapornisLoci::genotypeData()['loci'][$l['locusKey']]['genotypes'][$c['genotype']]['phenoForm'] ?? null) !== null);
            if (!array_filter($any['loci'], $shows)) $bad = $mixed;
        }
        return [
            'consistent' => !$bad,
            'loci' => $bad,
            'nonPenetranceLoci' => $r['confidence']['nonPenetranceLoci'] ?? [],
        ];
    }

    /** そろって生まれうるかを1度に確かめる、違う記録の子の数の上限。重みは1羽ごとに 1/32 倍まで下がるので、この数なら倍精度の下限（およそ 2 の -1022 乗）を割らない */
    private const BROOD_KINDS = 200;

    /**
     * 同じ父母の子たちが、そろって生まれうるか。1羽ずつなら成り立つ子どうしが、合わせると成り立たないことがある（隠れたスプリットの仮定が子ごとに食い違う）。
     * 生まれうるかは、同じ記録の子が何羽いても変わらないので、違う記録だけを見る。
     * @return array 1羽ずつの確かめでは言えない、合わない座位のキー
     */
    public function checkBroodConsistency(array $sire, array $dam, array $children): array
    {
        $sire['sex'] = 'male'; $dam['sex'] = 'female'; $children = array_values(array_unique($children, SORT_REGULAR));
        if (count($children) < 2) return [];
        $answer = $this->estimate(['sire' => $sire, 'dam' => $dam, 'offspring' => $children], AgapornisLoci::childPlace(0), self::BROOD_KINDS);
        if (isset($answer['error'])) throw new InvalidArgumentException($answer['error']);   // 確かめていないことを、成り立つと答えない
        $bad = $answer['confidence']['inconsistentLoci'] ?? [];
        foreach ($bad ? $children : [] as $c) $bad = array_diff($bad, $this->checkOffspringConsistency($sire, $dam, $c)['loci']);
        return array_values($bad);
    }
}





class GeneticsCalculator
{
    /** 子の遺伝子型の組み合わせがこの数以下なら全部を列挙する。超えるときは LIST_THRESHOLD 未満を一覧から省き、省いた確率を結果に載せる */
    private const LIST_LIMIT = 20000;   // 1行あたり約 2KB。20,000 行で約 45MB（PHP の標準のメモリ上限 128MB に収まる大きさ）
    private const LIST_THRESHOLD = 0.0001;
    /** 羽色 × 性別の数がこれ以下なら、画面の表に全部を載せる。超えるときは LIST_THRESHOLD 未満を省き、省いた確率を載せる（1行が画面の1枚の札になる） */
    private const COLOUR_LIMIT = 3000;
    /** CSV（phenotype_only）で全部を返す羽色 × 性別の数の上限。9 万行で約 100MB（PHP の標準のメモリ上限は 128MB） */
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
    public bool $priorCheck = true;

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
                $v = AgapornisLoci::canonicalGenotype($locus, $this->convertToGenotypeArrayV7([$group => (string)$key], $sex)[$locus]);
                $out[$sex][$v] = ($out[$sex][$v] ?? 0) + $p;
            }
        }
        return array_map([self::class, 'shares'], $out);
    }

    /**
     * 連鎖する組（LINKAGE_GROUPS）ごとの交配表。親のハプロタイプの組から、組換え率を使って子の分布を出す
     * （calculateOffspring と同じ crossGroup）。繁殖計画（BreedingPlan）が引く。
     * 子は座位ごとの正規の遺伝子型の組（loci の順に sep でつなぐ）で表す。
     * @return array [組] => ['loci', 'sep', 'sexLinked', 'cross' => [父の鍵][母の鍵] => ['male' => [子の組 => 確率], 'female' => [...]]]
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
            $tuple = function (string $genoKey, string $sex) use ($calc, $group, $loci, $sep) {
                $g = $calc->convertToGenotypeArrayV7([$group => $genoKey], $sex);
                return implode($sep, array_map(fn($l) => AgapornisLoci::canonicalGenotype($l, $g[$l]), $loci));
            };
            $cross = [];
            foreach ($pairs as $mk => [$m1, $m2]) {
                foreach ($females as $fk => $f) {
                    $out = ['male' => [], 'female' => []];
                    foreach ($calc->crossGroup($group, [[$m1, $m2, 1.0]], [[$f[0], $f[1] ?? null, 1.0]]) as $sex => $dist) {
                        foreach ($dist as $gk => $p) { $t = $tuple($gk, $sex); $out[$sex][$t] = ($out[$sex][$t] ?? 0) + $p; }
                    }
                    $cross[$mk][$fk] = array_map([self::class, 'shares'], $out);
                }
            }
            $table[$group] = ['loci' => $loci, 'sep' => $sep, 'sexLinked' => $sexLinked, 'cross' => $cross];
        }
        return $cache = $table;
    }

    /**
     * 確率（%）の表示用の文字列（小数1桁）。丸めで「ありえない」「確実」に見せない:
     * 0 より大きいのに 0.0 に丸まる値は「<0.1」、100 に届かないのに 100.0 に丸まる値は「>99.9」と書く
     * （以前は 0.0488% の子を「0.0%」と表示していた）。確率を文字にするのは、ここだけ。
     * 浮動小数の誤差（1e-9 % 未満）は 0・100 として扱う。
     */
    public static function displayPercent(float $percent): string
    {
        $small = AgapornisLoci::SMALLEST_PERCENT;
        if ($percent > AgapornisLoci::ROUNDING && $percent < $small / 2) return "<$small";
        if ($percent < 100 - AgapornisLoci::ROUNDING && $percent >= 100 - $small / 2) return '>' . (100 - $small);
        return number_format($percent, AgapornisLoci::PERCENT_DIGITS);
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
     * @return array ['male' => [子の鍵 => 確率], 'female' => [...]]。伴性の組は合わせて1、常染色体の組はそれぞれ1
     */
    private function crossGroup(string $group, array $sire, array $dam): array
    {
        $z = AgapornisLoci::isSexLinkedGroup($group);
        $young = GametesGenerator::combineGametes($this->linkedGameteMix($group, $sire), $z ? GametesGenerator::generateZLinkedFemale($dam[0][0]) : $this->linkedGameteMix($group, $dam));
        if (!$z) return ['male' => $young, 'female' => $young];
        $daughter = fn($key) => substr((string)$key, -2) === '/W';
        return ['male' => array_filter($young, fn($k) => !$daughter($k), ARRAY_FILTER_USE_KEY), 'female' => array_filter($young, $daughter, ARRAY_FILTER_USE_KEY)];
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
     *   （violetLookalike）。$alternatives に2通りを同じ重みで返し、仮定に積む（dark_or_violet。value・to は2通りのダーク・バイオレット）。交配計算は2通りの結果を平均する。返り値は1つ目（色名どおりの読み方）。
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
        $geno = [];
        foreach (array_keys(AgapornisLoci::LOCI) as $locus) {
            $geno[$locus] = $byColor[$locus] ?? AgapornisLoci::wildGenotype($locus, $sex);
        }
        $dark = AgapornisLoci::resolveDarkGenotype(['baseColor' => $baseColor, 'darkness' => $darkness]);
        if ($dark === null) {
            $dark = AgapornisLoci::wildGenotype(AgapornisLoci::DARKNESS_LOCUS);
            $assumptions[] = ['code' => 'ino_dark_unknown', 'parent' => $side, 'loci' => [AgapornisLoci::DARKNESS_LOCUS]];
        }
        $geno[AgapornisLoci::DARKNESS_LOCUS] = $dark;
        $alternatives = [[1.0, $geno]];
        $lookalike = AgapornisLoci::violetLookalike(['baseColor' => $baseColor, 'darkness' => $darkness]);
        if ($lookalike !== null) {
            $alternatives = [[0.5, $geno], [0.5, array_merge($geno, $lookalike)]];
            $assumptions[] = ['code' => 'dark_or_violet', 'parent' => $side, 'loci' => array_keys($lookalike), 'readings' => count($alternatives),
                'value' => implode(' ', array_map(fn($l) => $geno[$l], array_keys($lookalike))), 'to' => implode(' ', $lookalike)];
        }
        // INO の色: ダーク以外の隠される座位（パイドなど）も見た目に出ないので、羽色からは野生型として読む。そう申告する
        $hidden = array_values(array_diff(AgapornisLoci::lociHiddenByIno($geno), [AgapornisLoci::DARKNESS_LOCUS]));
        if ($hidden) $assumptions[] = ['code' => 'ino_hidden', 'parent' => $side, 'loci' => $hidden];
        if ($reducers = AgapornisLoci::eumelaninCombination($geno)) $assumptions[] = ['code' => 'eumelanin_combination', 'parent' => $side, 'loci' => $reducers];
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
        if (AgapornisLoci::lociHiddenByIno($geno) && AgapornisLoci::observedLocus(AgapornisLoci::VIOLET_LOCUS, ['baseColor' => $baseColor]) === null) $assumptions[] = ['code' => 'ino_violet_unknown', 'parent' => $side, 'loci' => [AgapornisLoci::VIOLET_LOCUS]];
        $assumptions[] = ['code' => 'no_hidden_splits', 'parent' => $side, 'assumed' => array_keys(AgapornisLoci::LOCI)];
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
        // 羽色の名前は、どの入口でも同じ規則で羽色のキーにする（colorKeyFromName）
        foreach (['f_baseColor', 'm_baseColor', 'f_db_baseColor', 'm_db_baseColor'] as $field) if (is_string($input[$field] ?? null)) $input[$field] = AgapornisLoci::colorKeyFromName($input[$field]);
        // 入力の検証と正規化。不正・未知の値は別の値に置き換えず、エラーとして返す（Unknown ≠ Wild Type）
        $errors = []; $notices = []; $assumptions = [];
        $sire = $this->resolveParent($input, 'f', 'male', $errors, $notices, $assumptions);
        $dam = $this->resolveParent($input, 'm', 'female', $errors, $notices, $assumptions);
        // Z の3座位がすべてヘテロのオスでは、結果が二重組換えの割合に左右される。その割合は出典の3つの組換え率（3%・30%・33%）から
        // 0% と決まるが、直接数えた実測ではない（docs/evidence.md）。前提として結果に載せる
        foreach (array_filter(['f' => $sire, 'm' => $dam]) as $side => $parent) {
            foreach (array_filter(array_keys(AgapornisLoci::LINKAGE_GROUPS), [AgapornisLoci::class, 'hasDoubleCrossover']) as $group) {
                $all = array_filter($parent[$group] ?? [], fn($way) => $way[1] !== null && count(array_filter(array_keys($way[0]), fn($l) => $way[0][$l] !== $way[1][$l])) === count($way[0]));
                if ($all) $assumptions[] = ['code' => 'z_double_crossover', 'parent' => $side];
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
            // 独立に決まる単位ごとの、子の分布: 連鎖する組（相が未確定の親は、相の並べ方を重み付きで平均した配偶子分布を使う）と、
            // 組に入らない座位（値は resolveParent が検証済みの正規の遺伝子型）
            $cross = [];
            foreach (array_keys(AgapornisLoci::LINKAGE_GROUPS) as $group) $cross[$group] = $this->crossGroup($group, $s[$group], $d[$group]);
            foreach (AgapornisLoci::independentLoci() as $locus) $cross[$locus] = $this->crossGroup($locus, self::lone($locus, $s['loci'][$locus]), self::lone($locus, $d['loci'][$locus]));
            $parts[] = [$w, $cross];
        }

        // 羽色ごとの表だけが要るとき（CSV）: 遺伝子型を並べずに正確に求める（以前は全部を並べていて、11 座位以上のヘテロでメモリ不足で止まった）
        if (!empty($input['phenotype_only'])) {
            [$colours, $colourCut] = $this->phenotypeTable($parts, self::COLOUR_LIMIT_ALL, false, false);
            $result = ['phenotype' => $colours, 'genotype' => []];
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
        foreach ($parts as [, $cross]) foreach (AgapornisLoci::SEXES as $childSex) $combos += array_product(array_map('count', array_column($cross, $childSex)));
        $noFilter = !empty($input['no_filter']) || $combos <= self::LIST_LIMIT;
        $PROB_THRESHOLD = $noFilter ? 0 : self::LIST_THRESHOLD;
        // 省く基準は、読み方の組を合わせたあとの確率に当てる: 組ごとの確率を並べて持ったまま掛け合わせ、その合計で判定する
        // （以前は組ごとに threshold / 組の数 で先に省いていて、一方の組の分がそれより小さいと合計が小さく出た。0.0128% の遺伝子型が一覧から落ちていた）
        $allResults = [];
        $weights = array_column($parts, 0);
        foreach (AgapornisLoci::SEXES as $childSex) {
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
                    'name' => AgapornisLoci::shownNames($colorInfo),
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
        ];
        // 一覧から省いた分（組み合わせが多すぎるときだけ）。遺伝子型の一覧の和 + omitted.probability = 1、
        // 羽色の表の和 + omitted.phenotypeProbability = 1（羽色の表は遺伝子型の一覧から作らず、別に正確に求める。
        // 以前は省いた残りの遺伝子型だけを羽色ごとに足していて、9 座位のヘテロで羽色の確率の 7 割が消え、12 座位では 1 色も出なかった）
        $listed = array_sum(array_column($genotypeResults, 'probability'));
        if (!$noFilter && $listed < 1 - AgapornisLoci::ROUNDING) {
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
            $agg['_values'][$locus][AgapornisLoci::canonicalGenotype($locus, $v)] = true;
        }
        foreach (array_keys(AgapornisLoci::LINKAGE_GROUPS) as $group) {
            [$pair, $h] = $this->haplotypePair($group, (string)($raw[$group] ?? ''));
            $agg['_haps'][$group][$pair] = $h;
        }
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
     * @return array [座位 => ['male' => [遺伝子型, ...], 'female' => [...]]]
     */
    private function openCrosses(array $sire, array $dam, array $assumptions): array
    {
        $assumed = ['f' => [], 'm' => []];
        foreach ($assumptions as $a) {
            if (isset($a['assumed'])) $assumed[$a['parent']] = $a['assumed'];
        }
        $values = ['f' => [], 'm' => []];
        foreach ([['f', 'male', $sire], ['m', 'female', $dam]] as [$side, $sex, $parent]) {
            foreach ($parent['alternatives'] ?? [[1.0, $parent]] as [, $reading]) {
                $g = $reading['loci'];
                foreach ($g as $locus => $value) {
                    $values[$side][$locus][$value] ??= true;   // true = 計算に使った読み方の値、false = ほかに取りうる値
                    if (!in_array($locus, $assumed[$side], true)) continue;
                    foreach (AgapornisLoci::genotypesAlike($locus, $g, $sex, $parent['darkness'] ?? '', fn($l) => in_array($l, $assumed[$side], true)) as $other) $values[$side][$locus][$other] ??= false;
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
            if ($other !== null) $row['twin'] = $other['name'];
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
        return (($colorInfo['key'] ?? null) !== null ? 'key:' . $colorInfo['key'] : 'name:' . $colorInfo['ja']) . '|' . $sex;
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
        $of = fn(string $l) => array_map('strval', array_merge(array_keys($agg['_values'][$l]), $crosses[$l][$agg['sex']] ?? []));
        $twin = AgapornisLoci::violetTwin($child);
        $seen = ($twin !== null && !$twin[1] ? $twin[0] : []) + $child;   // 紛れる見た目は、似ている先の側で読む
        foreach (array_keys(AgapornisLoci::LOCI) as $locus) {
            $values = $agg['_values'][$locus];
            // 仮定した座位: 子に出うる遺伝子型のうち、この見た目になるもの
            $open = $crosses[$locus][$agg['sex']] ?? [];
            if ($open) $open = array_intersect($open, AgapornisLoci::genotypesAlike($locus, $seen, $agg['sex'], '', fn($l, $g) => $seen !== $child || in_array($g, $of($l), true)));
            $alike = isset($agg['twin']) && in_array($locus, AgapornisLoci::LOOKALIKE_LOCI, true);   // もう一方の色と、見た目では区別できない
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
     * @param array $parts 親の読み方の組ごとの [重み, [単位（連鎖する組・独立な座位） → 性別 → 子の鍵 → 確率]]
     * @param bool $withSplits スプリットの一覧も作るか（CSV は使わないので作らない。メモリを半分にする）
     * @param int $limit 羽色 × 性別の数がこれ以下なら全部を返し、超えるときだけ LIST_THRESHOLD 未満を省く
     * @return array [羽色 × 性別の行（calculateOffspring の phenotype と同じ形。確率の高い順）, 省く基準（省いていなければ 0）]
     */
    private function phenotypeTable(array $parts, int $limit, bool $withRecords, bool $withSplits = true, array $crosses = []): array
    {
        // 性別と、INO の乗る組の類ごとに、掛け合わせる単位の並びを作る（INO が出ているかで、ほかの単位の見え方が変わる）
        $jobs = []; $count = 0; $inoGroup = AgapornisLoci::groupOf(AgapornisLoci::INO_LOCUS);
        foreach (AgapornisLoci::SEXES as $sex) {
            $units = $this->jointUnits($parts, $sex);
            $first = $this->looksOf($inoGroup, $units[$inoGroup], $sex, []);
            unset($units[$inoGroup]);
            $rest = [];
            foreach ($first as $class) {
                $hidden = AgapornisLoci::lociHiddenByIno($class['genotype']);
                $h = $hidden ? 1 : 0;
                if (!isset($rest[$h])) {
                    $rest[$h] = [];
                    foreach ($units as $field => $dist) $rest[$h][] = $this->looksOf($field, $dist, $sex, $hidden);
                }
                $jobs[] = [$sex, $class, $rest[$h]];
                $count += array_product(array_map('count', $rest[$h]));
            }
        }
        $threshold = $count <= $limit ? 0.0 : self::LIST_THRESHOLD;
        $weights = array_column($parts, 0);
        $rows = [];
        foreach ($jobs as [$sex, $class, $units]) {
            $this->addLooks($rows, $units, 0, array_map(fn($a, $b) => $a * $b, $weights, $class['prob']), [$class], $sex, $threshold, $withRecords, $withSplits);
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
        $key = $this->rowKey($colorInfo, $sex);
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

        // 連鎖の組: 「染色体/染色体」（メスの Z は「染色体/W」）を、座位ごとの遺伝子型にする
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => ['loci' => $loci]) {
            if (!isset($geno[$group])) continue;
            [$h1, $h2] = GametesGenerator::haplotypes($group, $geno[$group]);
            foreach ($loci as $l) {
                $pair = [$h1[$l] ?? AgapornisLoci::wildAllele($l), $h2 === null ? 'W' : ($h2[$l] ?? AgapornisLoci::wildAllele($l))];
                if (empty(AgapornisLoci::LOCI[$l]['sex_linked'])) sort($pair);
                $result[$l] = implode('', $pair);
            }
        }

        // 独立座位
        foreach (AgapornisLoci::independentLoci() as $locus) {
            if (isset($geno[$locus])) $result[$locus] = str_replace('/', '', $geno[$locus]);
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


    /** 親の入力元: 羽色から・遺伝子型を直接・登録した個体から。知らない入力元は計算しない */
    public const PARENT_MODES = ['look' => 'phenotype', 'typed' => 'genotype', 'record' => 'fromdb'];
    /** 親の欄のうち、入力元ごとの中身を書くもの（どれかがあるのに入力元が無ければ、計算しない） */
    private const PARENT_CONTENT = ['baseColor', 'darkness', 'db_id', 'db_genotype', 'db_baseColor'];
    /** 親の欄のうち、座位の欄（parentFromRaw が読む鍵）と連鎖の欄のほかに受け付けるもの */
    private const PARENT_FIELDS = ['mode', ...self::PARENT_CONTENT,
        AgapornisLoci::RECORD_UNKNOWN_LOCI, AgapornisLoci::RECORD_UNSEEN_LOCI, AgapornisLoci::RECORD_PHASE_WEIGHTS];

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
        $known = array_merge(self::PARENT_FIELDS, array_keys(AgapornisLoci::LOCI));
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) array_push($known, $group, $cfg['flag'], $cfg['phase']);
        foreach (array_keys($input) as $k) {
            $k = (string)$k;
            if (strncmp($k, $side . '_', 2) === 0 && !in_array(substr($k, 2), $known, true)) $errors[] = ['code' => 'unknown_field', 'parent' => $side, 'value' => $k];
        }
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
    private function resolveParent(array $input, string $side, string $sex, array &$errors, array &$notices, array &$assumptions, bool $reading = false): ?array
    {
        $err = self::errorTo($errors, $side);
        $this->checkParentFields($input, $side, $errors);
        $other = array_filter(self::PARENT_CONTENT, fn($k) => ($input[$side . '_' . $k] ?? '') !== '');
        $mode = $input[$side . '_mode'] ?? ($other ? '' : self::PARENT_MODES['typed']);
        if ($mode === '') { $err('mode_missing'); return null; }
        if (!in_array($mode, self::PARENT_MODES, true)) { $err('unknown_mode', ['value' => is_string($mode) ? $mode : json_encode($mode)]); return null; }

        // 1. 入力元ごとに、鍵（接頭辞なし）→ 値 の表にする。羽色が2通りに読めるときは、読み方ごとの表を重みつきで持つ
        $raw = [];
        $alternatives = null;
        if ($mode === self::PARENT_MODES['look']) {
            $raw = $this->phenotypeToGenotype(
                (string)($input[$side . '_baseColor'] ?? ''), (string)($input[$side . '_darkness'] ?? ''), $side, $sex, $errors, $assumptions, $alternatives);
            if ($raw === null) return null;
            foreach (AgapornisLoci::phenotypeConflicts(['baseColor' => $input[$side . '_baseColor'] ?? '', 'darkness' => $input[$side . '_darkness'] ?? '']) as $c) {
                $notices[] = $c + ['parent' => $side];
            }
        } elseif ($mode === self::PARENT_MODES['record']) {
            $record = json_decode((string)($input[$side . '_db_genotype'] ?? ''), true);
            if (is_array($record) && $record) {
                // 正本に無い欄（座位名の書き誤りなど）を黙って捨てると、その座位を野生型として計算してしまう
                if ($strange = array_diff(array_map('strval', array_keys($record)), self::recordFields())) {
                    foreach ($strange as $k) $errors[] = ['code' => 'unknown_field', 'parent' => $side, 'value' => $k];
                    return null;
                }
                $raw = $record;
                if ($unknown = self::unknownLoci($record)) {
                    $alternatives = $this->fillUnknownFromColour($raw, $unknown, $input, $side, $sex, $errors, $assumptions, $reading);
                    if ($alternatives === null) return null;
                }
            } elseif ((string)($input[$side . '_db_baseColor'] ?? '') !== '') {
                $raw = $this->phenotypeToGenotype(
                    (string)$input[$side . '_db_baseColor'], '', $side, $sex, $errors, $assumptions, $alternatives);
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
        $told = $mode === self::PARENT_MODES['look'] ? ['darkness' => (string)($input[$side . '_darkness'] ?? '')] : [];
        $alternatives = $alternatives ?? [[1.0, $raw]];
        if (count($alternatives) === 1) return ($p = $this->parentFromRaw($alternatives[0][1], $input, $side, $sex, $errors, $notices, $assumptions)) === null ? null : $p + $told;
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
        return $out + $told;
    }

    /**
     * 入力元ごとの表（鍵 → 値）から、計算に使う親を組み立てる（resolveParent の 2・3）。
     * @return array|null ['loci' => 欄名 → 遺伝子型, 連鎖する組 → [[染色体1, 染色体2, 重み], ...]]
     */
    private function parentFromRaw(array $raw, array $input, string $side, string $sex, array &$errors, array &$notices, array &$assumptions): ?array
    {
        $data = AgapornisLoci::genotypeData();
        $err = self::errorTo($errors, $side);
        foreach (AgapornisLoci::LINKAGE_GROUPS as $cfg) {
            $k = $side . '_' . $cfg['phase'];
            if (isset($input[$k]) && !isset($raw[$cfg['phase']])) $raw[$cfg['phase']] = $input[$k];
        }

        // 2. 座位ごとに値を取り出して検証する（読み方は writtenValue）。文字列でない値（配列・数値など）は、書いたのに無効な値としてエラー
        $genotypes = [];
        $given = [];   // 記録に値が書いてあった座位（連鎖する組のハプロタイプとの照合に使う）
        foreach (array_keys(AgapornisLoci::LOCI) as $locus) {
            $value = self::writtenValue($raw, $locus);
            if ($value !== null && !is_string($value)) { $err('invalid_genotype', ['locus' => $locus, 'value' => json_encode($value)]); continue; }
            if ($value === null) {
                $genotypes[$locus] = AgapornisLoci::wildGenotype($locus, $sex);
                continue;
            }
            $info = $data['loci'][$locus]['genotypes'][$value] ?? null;
            if ($info === null) { $err('invalid_genotype', ['locus' => $locus, 'value' => $value]); continue; }
            $canonical = AgapornisLoci::ofSex($locus, $value, $sex);
            if ($canonical === null) { $err($sex === 'male' ? 'male_hemizygous' : 'female_heterozygous', ['locus' => $locus, 'value' => $value]); continue; }
            if ($canonical !== $info['canonical']) $notices[] = ['code' => 'female_notation', 'parent' => $side, 'locus' => $locus, 'value' => $value, 'to' => $canonical];
            $genotypes[$locus] = $canonical;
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
                // 相の指定（cis / trans）は、ヘテロがちょうど2座位で、どちらも野生型アレルを持つときだけ意味が決まる
                $phase = strtolower((string)($raw[AgapornisLoci::LINKAGE_GROUPS[$group]['phase']] ?? ''));
                $hetLoci = [];
                foreach ($loci as $i => $l) {
                    if (count($pairs[$i]) === 2 && $pairs[$i][0] !== $pairs[$i][1]) $hetLoci[] = $l;
                }
                $simple = count($hetLoci) === 2
                    && count(array_filter($hetLoci, fn($l) => in_array(AgapornisLoci::wildAllele($l), $pairs[array_search($l, $loci, true)], true))) === 2;
                $pick = null;
                if ($simple && in_array($phase, AgapornisLoci::PHASES, true)) {
                    foreach ($arrangements as $a) {
                        // cis: 2つの変異アレルが同じ染色体に乗っている並べ方
                        $onFirst = count(array_filter($hetLoci, fn($l) => $a[0][$l] !== AgapornisLoci::wildAllele($l)));
                        if (($onFirst !== 1) === ($phase === 'cis')) $pick = $a;
                    }
                }
                // 選んだ相で並べ方が決まらない組: 黙って平均せず、使っていないことを知らせる
                if ($pick === null && in_array($phase, AgapornisLoci::PHASES, true)) $notices[] = ['code' => 'phase_not_used', 'parent' => $side, 'group' => $group, 'loci' => $hetLoci, 'value' => $phase];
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
        $out['loci'] = $genotypes;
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
    private function fillUnknownFromColour(array $raw, array $unknown, array $input, string $side, string $sex, array &$errors, array &$assumptions, bool $reading): ?array
    {
        $data = AgapornisLoci::genotypeData();
        $colourAssumptions = [];
        $readings = null;
        // 羽色が空でも、「不明」の座位は見た目に出ていないと確かめた個体（confirmedUnseen。羽色の一覧に無い組み合わせ）は、野生型で埋める。
        // 記録を読むだけのとき（$reading。readRecord）は、羽色の無い記録でも断らずに仮の野生型を入れる: どの座位が分からないかは、読んだ答えの known・can が言う
        $shown = [];
        foreach (array_keys(AgapornisLoci::LOCI) as $l) $shown[$l] = (in_array($l, $unknown, true) ? null : self::recordLocusGenotype($raw, $l, $sex)) ?? AgapornisLoci::wildGenotype($l, $sex);
        $unlisted = ($input[$side . '_db_baseColor'] ?? '') === '' && ($reading || self::confirmedUnseen($raw));
        if ($unlisted) $readings = [[1.0, $colour = $shown]];
        else $colour = $this->phenotypeToGenotype(
            (string)($input[$side . '_db_baseColor'] ?? ''),
            '', $side, $sex, $errors, $colourAssumptions, $readings);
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
        if (!($pair = $this->storedPair($r[$group] ?? null, $group, $locus))) return $r;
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
        if (!($pair = $this->storedPair($r[$group] ?? null, $group))) return $r;
        [$h1, $h2, $old] = $pair;
        $w = $this->recordedPhaseWeights($r[AgapornisLoci::RECORD_PHASE_WEIGHTS][$group] ?? null, $old);
        if ($w === null) return $r;
        $both = [$locus => $allele];
        $r[AgapornisLoci::RECORD_PHASE_WEIGHTS][$group] = $this->phaseRows($group, $both + $h1, $both + $h2, array_map(fn($a, $p) => [$both + $a[0], $both + $a[1], $p], $old, $w));
        return $r;
    }

    /**
     * 記録に書かれた、連鎖する組の2本の染色体と、その並べ方の一覧。
     * 形が壊れているか、組の座位（$placing はこれから置く座位なので除く）が両方の染色体に書かれていなければ null
     */
    private function storedPair($store, string $group, string $placing = ''): ?array
    {
        $loci = AgapornisLoci::LINKAGE_GROUPS[$group]['loci'];
        $pair = array_map(fn($f) => is_array($store) && is_array($store[$f] ?? null) ? $store[$f] : [], AgapornisLoci::LINKAGE_GROUPS[$group]['fields']);
        foreach ($loci as $l) if ($l !== $placing && !isset($pair[0][$l], $pair[1][$l])) return null;
        [$h1, $h2] = array_map(fn($h) => array_combine($loci, array_map(fn($l) => (string)($h[$l] ?? ''), $loci)), $pair);
        return [$h1, $h2, $this->arrangementsOf($loci, $h1, $h2)];
    }

    /** 2本の染色体に書かれたアレルの、並べ方の一覧（phaseArrangements） */
    private function arrangementsOf(array $loci, array $h1, array $h2): array
    {
        return $this->phaseArrangements($loci, array_map(fn($l) => [$h1[$l], $h2[$l]], $loci));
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
            foreach (AgapornisLoci::LINKAGE_GROUPS[$g]['fields'] as $f) if (isset($raw[$g][$f][$locus])) return true;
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

    /** 「不明」の一覧を記録に書く、ただ1つの口（座位の順にそろえる）。「不明」の座位は値を持たない（値があって一覧にも有る、という2通りの言い方を作らない） */
    public static function listUnknown(array $genotype, array $loci): array
    {
        $genotype = array_diff_key($genotype, array_flip($loci));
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

    /** 記録に書いてある「不明」の一覧（無ければ null）。使うのは、記録の読み方を決めるこのクラスの中だけ */
    private static function saidUnknown(array $genotype): ?array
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
        return self::sexesOfRecord($genotype, is_string($sex) ? $sex : '')[0] ?? AgapornisLoci::SEXES[0];
    }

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
        return AgapornisLoci::sexesOf($sex, array_filter($values));
    }

    /** 組の相の記録（ハプロタイプ・相の印・並べ方の確率）を外す。座位の欄には触らない */
    public static function dropPhase(array $genotype, string $group): array
    {
        unset($genotype[$group], $genotype[AgapornisLoci::LINKAGE_GROUPS[$group]['flag']]);
        if (is_array($genotype[AgapornisLoci::RECORD_PHASE_WEIGHTS] ?? null)) unset($genotype[AgapornisLoci::RECORD_PHASE_WEIGHTS][$group]);
        return $genotype;
    }

    /** 記録の遺伝子型の表にありうる欄の名前: 座位の欄、連鎖する組、相の印、相の確率、「不明」の一覧 @return string[] */
    public static function recordFields(): array
    {
        return array_merge([AgapornisLoci::RECORD_UNKNOWN_LOCI, AgapornisLoci::RECORD_UNSEEN_LOCI, AgapornisLoci::RECORD_PHASE_WEIGHTS], array_keys(AgapornisLoci::LINKAGE_GROUPS), array_column(AgapornisLoci::LINKAGE_GROUPS, 'flag'),
            array_keys(AgapornisLoci::LOCI));
    }

    /** 座位の欄に書かれた値（表記は直さない。無効な値もそのまま返す）。書かれていないか空なら null */
    public static function writtenValue(array $raw, string $locus)
    {
        $value = $raw[$locus] ?? null;
        return $value === '' ? null : $value;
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
            $found = $data['byAlleles'][$a[0] . '|' . $a[1]] ?? $data['byAlleles'][$a[1] . '|' . $a[0]] ?? null;
            if ($found !== null) return $found;
        }
        $value = self::writtenValue($raw, $locus);
        return is_string($value) ? AgapornisLoci::ofSex($locus, $value, $sex) : null;
    }

    /**
     * 記録の見た目。ダーク因子の持ち主は、記録のダークの遺伝子型（書いた値か、「不明」という申告）。記録がダークについて何も言っていないときだけ、
     * 一緒に渡された濃さ（外から届いた観察の sf / df）を見た目として使う。
     * 羽色が空の記録は、何も見ていない個体。ただし「不明」の座位は見た目に出ていないと確かめた個体（confirmedUnseen）は、「不明」の座位を野生型とした遺伝子型の見た目（loci）を返す。
     * 記録から見た目を読む所は、すべてここに聞く
     */
    public static function lookOf(array $genotype, array $observed): array
    {
        $locus = AgapornisLoci::DARKNESS_LOCUS;
        $silent = self::isUnknown($genotype, $locus) && !in_array($locus, self::saidUnknown($genotype) ?? [], true);
        $look = array_diff_key(array_filter($observed, 'is_string'), $silent ? [] : ['darkness' => 1]);
        if (($look['baseColor'] ?? '') !== '' || !self::confirmedUnseen($genotype)) return $look;
        $shown = self::recordedLoci($genotype, '');
        foreach (array_keys(AgapornisLoci::LOCI) as $l) $shown += [$l => AgapornisLoci::wildGenotype($l)];
        return ['loci' => new ArrayObject(array_diff_key($shown, array_flip(AgapornisLoci::lociHiddenByIno($shown))))] + $look;   // INO が隠す座位は、羽色の定義と同じく、書いていない扱い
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
        if ($value !== '') $genotype[$locus] = $value; else $unknown[] = $locus;
        return self::listUnknown($genotype, $unknown);
    }

    /** 組換え率・上限の割合（0〜1）の書き方。画面のどこに出しても、同じ桁になる */
    public static function ratePercent(float $p): string
    {
        return rtrim(rtrim(number_format(100 * $p, 4, '.', ''), '0'), '.');
    }

    /**
     * 辞書の文に、正本の事実を差し込む: 数字・記号（{REC_CIN_INO} など。textFacts）と、座位・羽色の名前（{locus:座位}・{colour:羽色のキー}・{lineage:系統}・{shown:羽色のキー}（ALBS の名前を添えた英語名）。その言語の画面に出る名前）。
     * 文の中の事実は、どの辞書でもここだけを通る
     */
    public static function fillText(string $text, string $lang): string
    {
        static $facts = [];
        if (strpos($text, '{') === false) return $text;
        $facts[$lang] ??= self::textFacts($lang);
        return preg_replace_callback('/\{(locus|colour|lineage|shown):(\w+)\}/', function ($m) use ($lang) {
            if ($m[1] === 'shown') return AgapornisLoci::displayName(AgapornisLoci::colours()[$m[2]] ?? ['en' => $m[0]], false);
            if ($m[1] === 'lineage') return AgapornisLoci::nameIn(AgapornisLoci::lineageNames()[$m[2]] ?? ['en' => $m[0]], $lang);
            if ($m[1] === 'locus') return isset(AgapornisLoci::LOCI[$m[2]]) ? AgapornisLoci::nameIn(AgapornisLoci::LOCI[$m[2]]['name'], $lang) : $m[0];
            return isset(AgapornisLoci::colours()[$m[2]]) ? AgapornisLoci::nameIn(AgapornisLoci::colours()[$m[2]], $lang) : $m[0];
        }, strtr($text, $facts[$lang]));
    }

    /**
     * 説明文（辞書）の数字。文には {REC_CIN_INO} のような印を書き、数字はここから差し込む（文に書き写した数字は、正本を直しても変わらない）。
     * 小数点は、どの言語でも「.」にする（計算した値も「.」で出る。混ざると「0.01」と「90.000」の「.」が別の意味になる）。桁の区切りは、小数に「,」を使う言語では空白にする
     */
    public static function textFacts(string $lang): array
    {
        $n = fn(float $v, int $places): string => number_format($v, $places, '.', AgapornisLoci::thousands($lang));
        $percent = fn(float $p): string => self::ratePercent($p);
        $r = AgapornisLoci::RECOMBINATION_RATES;
        [$ci, $io, $co] = [$r['cinnamon-ino'], $r['ino-opaline'], $r['cinnamon-opaline']];
        $double = round(AgapornisLoci::doubleRecombination($ci, $io, $co), 6);
        $health = AgapornisLoci::HEALTH_RULES;
        $facts = [
            'LOCI' => (string)count(AgapornisLoci::LOCI), 'COLOURS' => (string)count(AgapornisLoci::colours()),
            'REC_CIN_INO' => $percent($ci), 'REC_INO_OP' => $percent($io), 'REC_CIN_OP' => $percent($co), 'REC_DARK_PB' => $percent($r['dark-parblue']), 'REC_DOUBLE' => $percent($double),
            'RF_CIN_INO' => $n($ci, 2), 'RF_INO_OP' => $n($io, 2), 'RF_CIN_OP' => $n($co, 2), 'RF_DOUBLE' => $double == 0 ? '0' : $n($double, 3),
            'MALE' => AgapornisLoci::SEX_MARKS['male'], 'FEMALE' => AgapornisLoci::SEX_MARKS['female'], 'SF' => AgapornisLoci::FACTOR_NAMES[1], 'DF' => AgapornisLoci::FACTOR_NAMES[2],
            'F_LIMIT' => $percent($health['inbreeding'][$health['planLimit']]),
            'GEN_GENERAL' => (string)$health['general']['limit'], 'LINEAGES' => implode(', ', array_map(fn($n) => AgapornisLoci::nameIn($n, $lang), AgapornisLoci::lineageNames())),
            'SHOWN_MIN' => $percent(self::LIST_THRESHOLD), 'PERCENT_MIN' => (string)AgapornisLoci::SMALLEST_PERCENT, 'PERCENT_MAX' => (string)(100 - AgapornisLoci::SMALLEST_PERCENT),
            'PERCENT_ZERO' => $n(0, AgapornisLoci::PERCENT_DIGITS), 'PERCENT_ALL' => $n(100, AgapornisLoci::PERCENT_DIGITS), 'COLOURS_MAX' => $n(self::COLOUR_LIMIT_ALL, 0),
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
        foreach ($told as $l) $genotype[$l] = AgapornisLoci::canonicalGenotype($l, AgapornisLoci::genotypeData()['loci'][$l]['byAlleles'][$haps[0][$l] . '|' . $haps[1][$l]] ?? AgapornisLoci::genotypeData()['loci'][$l]['byAlleles'][$haps[1][$l] . '|' . $haps[0][$l]]);
        return self::listUnknown($genotype, array_diff($unknown, $told));
    }

    /**
     * 1羽の記録（sex・genotype・phenotype）の読み（readRecord）と、並べ方が2通り以上ある組（open）。「相が決まっていない組はどれか」は、すべてここに聞く。
     * 書いた座位も、羽色から決まる座位も数える。この個体の遺伝子型が羽色の読み方で変わる組は、並べ方そのものが決まらないので入れない。
     * メスの Z は1本。性別が決まらない個体の Z の並べ方は、決められない
     * @return array|null ['sex' => 読んだ性別, 'open' => 組の一覧] + readRecord の答え
     */
    public function readOwn(array $bird): ?array
    {
        $g = is_array($bird['genotype'] ?? null) ? $bird['genotype'] : [];
        $sexes = self::sexesOfRecord($g, is_string($bird['sex'] ?? null) ? $bird['sex'] : '');
        $sex = self::sexToRead($g, $bird['sex'] ?? null);
        if (($self = $this->readRecord(['genotype' => $g] + $bird, $sex)) === null) return null;
        $open = array_filter(array_keys(AgapornisLoci::LINKAGE_GROUPS), fn($group) => !(AgapornisLoci::isSexLinkedGroup($group) && $sexes !== ['male'])
            && count($self['options'][$group] ?? []) > 1
            && !array_filter(AgapornisLoci::LINKAGE_GROUPS[$group]['loci'], fn($l) => !$self['known'][$l] && count(array_unique(array_map(
                fn($x) => json_encode(array_map(fn($o) => [$o[0][$l], $o[1][$l] ?? null], $x[1][$group])), $self['readings']))) > 1));
        return ['sex' => $sex, 'open' => array_values($open)] + $self;
    }

    /**
     * 個体の連鎖する組の相（並べ方）の事後確率を、親と子の記録から求める。
     *
     * 記録は ['sex', 'genotype'（個体の記録の形）, 'phenotype' => ['baseColor']]。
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
     *                       'fixed' => 親子の記録から1つに決まった並べ方の番号（決まったときだけ）,
     *                       'priorSensitive' => true（分からない座位のアレルの頻度の仮定で、答えが変わるときだけ）]]
     */
    public function phasePosterior(array $bird, ?array $sire, ?array $dam, array $children = [], array $siblings = []): array
    {
        $g = is_array($bird['genotype'] ?? null) ? $bird['genotype'] : [];
        foreach (AgapornisLoci::LINKAGE_GROUPS as $cfg) $g[$cfg['flag']] = false;   // 記録の相は使わず、並べ方をすべて出す
        $self = $this->readOwn(['genotype' => $g] + $bird);
        if ($self === null || !$self['open']) return [];
        $sex = $self['sex'];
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
            foreach (self::sexesOfRecord(is_array($cb['genotype'] ?? null) ? $cb['genotype'] : [], is_string($cb['sex'] ?? null) ? $cb['sex'] : '') as $cs) {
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
            $mate = is_array($c['mate'] ?? null) ? $this->readRecord($noWeights($c['mate']), AgapornisLoci::otherSex($sex)) : null;
            $brood = isset($c['mateKey']) && is_scalar($c['mateKey']) ? 'k' . $c['mateKey'] : 'n' . $n;
            if (!isset($broods[$brood])) $broods[$brood] = [$mate, []];
            $broods[$brood][1][] = $readings;
        }

        $out = [];
        foreach ($self['open'] as $group) {
            $loci = AgapornisLoci::LINKAGE_GROUPS[$group]['loci'];
            $isZ = AgapornisLoci::isSexLinkedGroup($group);
            $options = $self['options'][$group];
            $gam = fn(array $h1, array $h2) => GametesGenerator::gametes($h1, $h2, $this->minDouble);
            $usedParents = ($sireR !== null ? 1 : 0) + ($damR !== null ? 1 : 0);
            // 照合できる座位が1つも無い子は、証拠に数えない
            $usedKids = count(array_filter(array_merge(...array_map(fn($b) => $b[1], array_values($broods))),
                fn($readings) => (bool)array_filter($readings, fn($r) => (bool)$this->seenIn($r[0], $self['known'], $group))));
            // ダークかバイオレットか、羽色では決まらない親・相手・子・兄弟姉妹が居れば、バイオレットの組も一緒に数える
            $violet = !$isZ && array_filter(array_merge([$sireR, $damR], array_map(fn($b) => $b[0], array_values($broods)), array_column(array_merge(...$nest, ...array_merge(...array_map(fn($b) => $b[1], array_values($broods)))), 0)),
                fn($r) => $r !== null && count($r['readings']) > 1);
            $states = array_map(fn($b) => $this->birdStates($b[0], $group, AgapornisLoci::otherSex($sex), (bool)$violet), $broods);
            $family = $sireR !== null || $damR !== null;
            $pairs = $family ? $this->nestStates($sireR, $damR, $nest, $group, (bool)$violet) : [];
            // 照合するのは、この個体で既知の座位だけ。この個体の「不明」の座位に入っている値（羽色どおりの埋め合わせ）は照合に使わない
            // （以前は使っていて、ino が不明のオスにルチノーの娘がいると「合わない」になり、相の証拠を捨てていた）
            $mine = array_values(array_filter($loci, fn($l) => $self['known'][$l]));
            $chance = function (array $passes, array $h) use ($mine, $group): float { $p = 0.0; foreach ($passes as $key => $w) if ($this->hapAgree(GametesGenerator::keyToHaplotype($group, $key), $h, $mine)) $p += $w; return $p; };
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
            $informative = $total > 0 && count(array_filter($arr, fn($x) => abs($x['probability'] - $uniform) > AgapornisLoci::ROUNDING)) > 0;
            $out[$group] = ['loci' => $loci, 'arrangements' => $arr, 'informative' => $informative, 'consistent' => $total > 0,
                'evidence' => ['parents' => $usedParents, 'children' => $usedKids]];
        }
        // 分からない座位のアレルの頻度を「変異はまれ」（野生型 90%）とした答えとも比べ、変わる組に印を付ける（家系図の推定の priorSensitive と同じ基準）
        if (!$this->rareAlleles && $this->minDouble === 0.0 && $this->priorCheck && $out) {
            $this->rareAlleles = true;
            try { $rare = $this->phasePosterior($bird, $sire, $dam, $children, $siblings); } finally { $this->rareAlleles = false; }
            foreach ($out as $group => $row) {
                if (!$row['consistent']) continue;   // 成り立つかは、アレルの頻度では変わらない（どのアレルの頻度も 0 でない）
                $moved = 0.0;
                foreach ($row['arrangements'] as $i => $x) $moved = max($moved, abs($x['probability'] - $rare[$group]['arrangements'][$i]['probability']));
                if (100 * $moved > AgapornisLoci::PRIOR_SENSITIVE_POINTS) $out[$group]['priorSensitive'] = true;
            }
        }
        // 二重組換えが 0% だから1つに決まった（か、どれも成り立たない）組に印を付ける: 0% は出典の3つの率からの帰結で、数えた実測ではない
        $one = fn(array $g): array => array_keys(array_filter($g['arrangements'], fn($a) => $a['probability'] > 1 - AgapornisLoci::ROUNDING));
        $sure = fn(array $g): bool => !$g['consistent'] || $one($g);
        if ($this->minDouble === 0.0 && $settled = array_filter(array_keys($out), fn($g) => AgapornisLoci::hasDoubleCrossover($g) && $sure($out[$g]))) {
            $this->minDouble = self::SOME_DOUBLE;
            try { $loose = $this->phasePosterior($bird, $sire, $dam, $children, $siblings); } finally { $this->minDouble = 0.0; }
            foreach ($settled as $g) if (!$sure($loose[$g])) $out[$g]['noDouble'] = true;
        }
        // 親子の記録から並べ方が1つに決まった組は、その並べ方の番号（fixed）を添える。「決まった」の判定はここだけ
        foreach ($out as $g => $row) if ($row['informative'] && empty($row['noDouble']) && ($at = $one($row))) $out[$g]['fixed'] = $at[0];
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
        $often = $this->rareAlleles ? AgapornisLoci::rareAlleleFrequencies(AgapornisLoci::VIOLET_LOCUS) : []; $rows = [];
        foreach ($this->allelePairs(AgapornisLoci::VIOLET_LOCUS, 'male', $can[AgapornisLoci::VIOLET_LOCUS] ?? null) as [$a, $b]) {
            $k = self::pairKey($a, $b);
            $rows[$k] = [($rows[$k][0] ?? 0) + ($often[$a] ?? 1.0) * ($often[$b] ?? 1.0), [$a, $b]];
        }
        $total = array_sum(array_column($rows, 0));
        return array_map(fn($r) => [$r[0] / $total, $r[1]], array_values($rows));
    }

    /** この父母のバイオレットの組から、$can のどれかの組の子が生まれる確率（$can が null ならどれでもよい）。組を数えないとき（null）は 1 */
    private static function violetChance(?array $one, ?array $other, ?array $can): float
    {
        if ($one === null || $can === null) return 1.0;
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
            $daughter = AgapornisLoci::isSexLinkedGroup($group) && $chickSex === 'female';   // 娘は父の Z をそのまま受け取る
            // 羽色が2通りに読める子は、読み方ごとに数えて足す（以前は読み方をまとめて「ダークはどれでも」と読み、ダークグリーンの子を証拠にしなかった。
            // グリーンの子だけが残り、推定が逆へ傾いた）。両親のバイオレットと合わない読み方は 0 になる
            $ways = [];
            foreach ($violet === null ? [[1.0, null, $chick['can']]] : $chick['readings'] as [, , $can]) {
                $ways[json_encode([array_intersect_key($can, array_flip($seen)), $can[AgapornisLoci::VIOLET_LOCUS] ?? null])] = [$can, self::violetChance($violet, $mateViolet, $can[AgapornisLoci::VIOLET_LOCUS] ?? null)];
            }
            foreach ($gametes as $key => $w) {
                $h = GametesGenerator::keyToHaplotype($group, $key);
                foreach ($daughter ? ['' => 1.0] : $mateGametes as $mateKey => $mateWeight) {
                    $m = $daughter ? [] : GametesGenerator::keyToHaplotype($group, $mateKey);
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
     * どの座位が既知かと、ありうる遺伝子型（can）を別に持つ。既知なのは: 見た目で遺伝子型が1つに決まる座位（メスの Z・ダークなど）と、不明（unknownLoci）でない座位の値。
     * 読めない記録（羽色も遺伝子型も無いなど）は null。
     */
    public function readRecord(array $rec, string $sex): ?array
    {
        $side = $sex === 'female' ? 'm' : 'f';
        $ph = is_array($rec['phenotype'] ?? null) ? $rec['phenotype'] : ['baseColor' => (string)($rec['phenotype'] ?? '')];
        $geno = is_array($rec['genotype'] ?? null) ? $rec['genotype'] : [];
        // 観察の濃さは、記録がダークを言わないときだけ、ダークの遺伝子型として読む（以前はここだけが濃さを捨てていて、計画が2因子のオスを「ダークを持たない」と答えた）
        $ph = self::lookOf($geno, $ph);
        if (($dark = AgapornisLoci::toldDark($ph)) !== null) $geno = self::withLocus($geno, AgapornisLoci::DARKNESS_LOCUS, $dark, $sex);
        $unknown = self::unknownLoci($geno);
        $input = [$side . '_mode' => self::PARENT_MODES['record'], $side . '_db_genotype' => $geno ? json_encode($geno) : '',
            $side . '_db_baseColor' => (string)($ph['baseColor'] ?? '')];
        $errors = []; $notices = []; $assumptions = [];
        $r = $this->resolveParent($input, $side, $sex, $errors, $notices, $assumptions, true);
        if ($r === null || $errors) return null;
        $data = AgapornisLoci::genotypeData();
        $known = []; $can = []; $each = [];
        $looked = (string)($ph['baseColor'] ?? '') !== '' || isset($ph['loci']);
        // 羽色が2通りに読める記録（ダーク1因子とバイオレット1因子のグリーンなど）は、読み方ごとの親を重みつきで持つ
        $readings = $r['alternatives'] ?? [[1.0, $r]];
        $valueIn = function (array $p, string $locus) use ($data) {
            $value = $p['loci'][$locus];
            if (($group = AgapornisLoci::groupOf($locus)) !== $locus) {
                // 連鎖する座位は、記録のハプロタイプ（無ければ座位ごとの値から作った並べ方）から読む。並べ方が違ってもアレルの組は同じ
                [$h1, $h2] = $p[$group][0];
                $pair = $h2 === null ? [$h1[$locus]] : [$h1[$locus], $h2[$locus]];
                sort($pair);
                $value = $data['loci'][$locus]['byAlleles'][count($pair) === 1 ? $pair[0] . '|W' : implode('|', $pair)] ?? $value;
            }
            return $value;
        };
        // ダークかバイオレットか羽色では決まらない色でも、片方が記録にあって読み方が1つに絞れたら、もう片方も決まる（以前は「どちらもありうる」と数え、
        // ダークグリーンでバイオレットなしの子を、ダーク1因子と読まなかった）
        $settled = AgapornisLoci::settledLookalike((string)($ph['baseColor'] ?? ''), self::recordedLoci($geno, $sex)) !== null ? AgapornisLoci::LOOKALIKE_LOCI : [];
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
        foreach ($readings as $i => $_) $readings[$i][2] = ($each[$i] ?? []) + $can;
        return ['options' => $r, 'readings' => $readings, 'known' => $known, 'can' => $can];
    }

    /**
     * 記録の推定の確率（[[染色体1, 染色体2, 確率], ...]）を、いまの並べ方の順に並べ直す。
     * 並べ方と1対1に対応しない（記録の後で遺伝子型を変えたなど）・確率の和が 1 でないときは null（使わない）。
     */
    private static function recordedPhaseWeights($stored, array $arrangements): ?array
    {
        if (!is_array($stored) || count($stored) !== count($arrangements)) return null;
        $byKey = [];
        foreach ($stored as $row) {
            if (!is_array($row) || count($row) !== 3 || !is_array($row[0]) || !is_array($row[1]) || !is_numeric($row[2]) || $row[2] < 0) return null;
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
                $i = $loci[$l]['genotypes'][$g] ?? null;
                if ($i === null) continue;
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
     * 「最短世代数」（minGenerations）も、この定型の手順の中での世代数で、あらゆる交配の中での最短ではない。
     *
     * $evaluate が true のとき、変異が2つ以上の目標について、変異を足す順番と雌雄の割り当てをすべて
     * （変異は最大4つなので 24 通り × 8 通り）実際の交配計算で再現し、最終世代で目標が出る確率を比べる（evaluation）。
     * 最も確率の高い割り当てで scenario を作る。探索の範囲はこの「逐次の鎖」の中だけで、範囲外の経路
     * （発現個体どうしの直接交配、2系統の並行、戻し交配など）は比べていない。
     * $evaluate が false なのは、手順の文だけを全色で見る検査のとき（変異が2つ以上の目標は固定の順番の手順で、確かめていない。
     * シーグリーンを含む 61 色では、その手順から目標は出ない）。人に示す計画は、いつも確かめたもの。
     */
    public function findPath(string $targetKey, bool $evaluate = true): array
    {
        [$targetKey, $colorDef] = AgapornisLoci::colourNamed($targetKey);
        if ($colorDef === null) {
            return ['errors' => [AgapornisLoci::colourError($targetKey)]];
        }

        $genotype = $colorDef['genotype'];
        $warnings = $this->generateWarnings($genotype);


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
        $scenario = $this->generateBreedingScenario($genotype, $targetKey, $plan);
        $told = $plan === null ? null : $this->describeChain($plan['trace'], $targetKey);
        if ($told !== null) $scenario = $this->nameCarriers($scenario, $told);
        $scenario = $this->addFinalCautions($this->addLookalikeCautions($scenario), $genotype, $told);

        return [
            // 実際の交配計算による計画の検算と、順番・雌雄の割り当ての比較（$evaluate のときだけ）
            'evaluation' => $evaluation,
            'targetKey' => $targetKey,
            'genotype' => $genotype,
            'warnings' => $warnings,
            'minGenerations' => $this->minGenerations($genotype, $scenario),
            // v7.2: 交配シナリオ
            'scenario' => $scenario,
        ];
    }
    
    /** 画面に出す計画（scenario）そのものの世代数。野生型は 0。別の式で数えると、計画の世代数と食い違う（以前は 269 色で違っていた） */
    private function minGenerations(array $genotype, array $scenario): int
    {
        return $this->requiresMutation($genotype) ? (int)$scenario['totalGenerations'] : 0;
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
        if (isset(AgapornisLoci::FOUNDER_COLOURS[$locus])) return AgapornisLoci::FOUNDER_COLOURS[$locus];
        $wild = fn(string $l) => AgapornisLoci::wildAllele($l);
        // 変異アレルの数と種類。伴性のヘミ接合（inoW）はホモと同じ見た目
        $mutants = function (string $l, string $g) use ($wild): array {
            $a = AgapornisLoci::allelesOf($l, $g);
            if (count($a) === 1) $a = [$a[0], $a[0]];
            $a = array_values(array_diff($a, [$wild($l)]));
            sort($a);
            return $a;
        };
        // 変異のある座位が1つだけの色（座位 → 色のキー → 変異アレル）。色の表を読むのは1回だけ（目標ごとに読み直すと、画面を開くたびに0.4秒かかる）
        static $solo = null;
        if ($solo === null) foreach (AgapornisLoci::colours() as $key => $def) {
            $has = [];
            foreach ($def['genotype'] as $l => $g) if ($m = $mutants($l, $g)) $has[$l] = $m;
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
        $loci = AgapornisLoci::genotypeData()['loci']; $dose = fn(string $l): int => $loci[$l]['genotypes'][$genotype[$l] ?? '']['dose'] ?? 0;
        $doubleLocus = AgapornisLoci::HEALTH_RULES['doubleFactor']['locus'];
        if (AgapornisLoci::isDoubleFactor($doubleLocus, $genotype[$doubleLocus] ?? '')) $warnings[] = ['key' => "double_factor_$doubleLocus"];

        // 重ねる変異の数（基本の色を作るパーブルーとダークは数えない）
        $combined = count(array_filter(array_diff(array_keys($genotype), [AgapornisLoci::SERIES_LOCUS, AgapornisLoci::DARKNESS_LOCUS]), fn($l) => $dose($l) > 0));
        if ($combined >= 2) $warnings[] = ['key' => 'pf_warning_complex', 'params' => ['tier' => $combined]];

        return $warnings;
    }

    // ========================================
    // v7.2: 人間が読める交配シナリオ生成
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
            $alleles = AgapornisLoci::allelesOf($gene['locus'], $gene['allele']);
            if ($gene['colorKey'] !== $targetKey || !AgapornisLoci::isDominant($gene['type']) || !in_array(AgapornisLoci::wildAllele($gene['locus']), $alleles, true)) continue;
            foreach (AgapornisLoci::colours() as $key => $def) {
                $rest = $genotype; $other = $def['genotype'];
                $wild = AgapornisLoci::wildAllele($gene['locus']);
                $isWild = !isset($other[$gene['locus']]) || AgapornisLoci::splitGenotype($gene['locus'], (string)$other[$gene['locus']]) === [$wild, $wild];
                unset($rest[$gene['locus']], $other[$gene['locus']]);
                if ($isWild && $rest == $other && $def['eye'] === AgapornisLoci::colours()[$targetKey]['eye']) return $gene + ['partner' => (string)$key];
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
            if (AgapornisLoci::isWild($locus, $allele)) continue;

            $locusInfo = AgapornisLoci::LOCI[$locus] ?? null;
            if (!$locusInfo) continue;

            $isSexLinked = $locusInfo['sex_linked'];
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
            'totalGenerations' => 1,
            'phases' => [
                [
                    'phase' => 1,
                    'title_key' => 'pf_scenario_wildtype',
                    'description_key' => 'pf_scenario_wildtype_desc',
                    'pairings' => [
                        ['male_key' => AgapornisLoci::wildColour(), 'female_key' => AgapornisLoci::wildColour(), 'result_key' => 'pf_scenario_green_result']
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

        if (AgapornisLoci::isDominant($gene['type'])) {   // 優性かを先に見る（伴性というだけで、劣性とは決まらない）
            return $this->generateDominantScenario($gene, $targetKey);
        } elseif (!empty($requiredGenes['slr'])) {
            return $this->generateSLRScenario($gene, $targetKey);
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
                    'title_params' => ['gene' => $this->geneOf($gene)],
                    'pairings' => [
                        [
                            'male_key' => AgapornisLoci::wildColour(),
                            'male_note_key' => 'pf_any_male',
                            'female_key' => $gene['colorKey'],
                            'female_note_key' => 'pf_expressing_female',
                            'result_key' => 'pf_scenario_slr_result1',
                            'result_params' => ['gene' => $this->geneOf($gene)],
                        ]
                    ],
                ],
                [
                    'phase' => 2,
                    'title_key' => 'pf_scenario_slr_phase2',
                    'title_params' => ['gene' => $this->geneOf($gene)],
                    'pairings' => [
                        [
                            'male_text_key' => 'pf_split_male',
                            'male_note_key' => 'pf_split_male_from_g1',
                            'female_text_key' => 'pf_any_female',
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
    private function generateDominantScenario(array $gene, string $targetKey, ?string $partner = null): array
    {
        $isIncomplete = ($gene['type'] === 'AID');
        $needsHomozygous = AgapornisLoci::isDoubleFactor($gene['locus'], $gene['allele']);

        if ($needsHomozygous) {
            // 2因子（DD など）が目標: 1因子どうしを交配して 25% の2因子を得る（1世代）。
            // 交配に使うのは1因子の個体なので、色は1因子の色（ダークならダークグリーン）で示す。以前は目標の色（オリーブ）で示していて、
            // 「オリーブ × オリーブ」（2因子どうし）を勧めているように読めた。出典は2因子どうしの交配を避け、1因子どうしで2因子を作るよう勧める
            // （Van den Abeele 2016, Lovebirds Compendium p.277）。
            // 1因子の色: 目標の色の定義と、この座位だけが「野生型アレル1つ＋変異アレル1つ」に変わった色の定義を探す
            // 他の座位は「目標の色」と同じものを探す（以前は親の色 $gene['colorKey'] と比べていて、DF バイオレットグリーンの目標に
            // バイオレットアクアどうし（子はみなアクア系で目標は 0%）を勧めていた）
            $targetDef = AgapornisLoci::colours()[$targetKey]['genotype'];
            $wild = AgapornisLoci::wildAllele($gene['locus']);
            $sf = ['text_key' => 'pf_sf_individual'];   // 1因子の色が定義に無いときは「SF 個体」とだけ示す
            foreach (AgapornisLoci::colours() as $key => $def) {
                $g = $def['genotype'];
                $alleles = isset($g[$gene['locus']]) ? AgapornisLoci::allelesOf($gene['locus'], $g[$gene['locus']]) : [];
                $rest = $g; $restTarget = $targetDef;
                unset($rest[$gene['locus']], $restTarget[$gene['locus']]);
                if (count($alleles) === 2 && count(array_keys($alleles, $wild, true)) === 1 && $rest == $restTarget) { $sf = ['key' => (string)$key]; break; }
            }
            return [
                'totalGenerations' => 1,
                'phases' => [
                    [
                        'phase' => 1,
                        'title_key' => 'pf_scenario_dom_phase1',
                        'title_params' => ['gene' => $this->geneOf($gene)],
                        'pairings' => [
                            [
                                'male_' . key($sf) => current($sf),
                                'male_note_key' => $isIncomplete ? 'pf_sf_individual' : 'pf_expressing',
                                'female_' . key($sf) => current($sf),
                                'female_note_key' => $isIncomplete ? 'pf_sf_individual' : 'pf_expressing',
                                'result_key' => 'pf_scenario_dom_result1',
                                'result_params' => ['gene' => $this->geneOf($gene)],
                            ]
                        ],
                    ],
                ],
                'summary_key' => 'pf_scenario_dom_summary',
                'summary_params' => ['target' => $targetKey],
            ];
        } else {
            // Dd/Vvでよい場合: 1世代。始祖が2因子（ペールヘッド）なら、野生型との子はみな1因子
            $starter = AgapornisLoci::splitGenotype($gene['locus'], AgapornisLoci::colours()[$gene['colorKey']]['genotype'][$gene['locus']]);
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
                                'female_key' => $partner ?? AgapornisLoci::wildColour(),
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
        $target = AgapornisLoci::colours()[$targetKey]['genotype'];
        $out = [];
        for ($i = 1; $i < count($trace); $i++) {
            $brood = $this->simulateCross($trace[$i - 1]['male'], $trace[$i - 1]['female']);
            $parents = [];
            foreach (AgapornisLoci::SEXES as $sex) {
                $looks = []; $mine = null;
                foreach ($brood['genotype'] as $row) {
                    if ($row['sex'] !== $sex) continue;
                    $g = $calc->convertToGenotypeArrayV7($row['genotype'], $sex);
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
                foreach ($target as $locus => $want) {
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
            if ($i === count($told)) unset($scenario['phases'][$i]['description_key'], $scenario['phases'][$i]['description_params']);   // 「全ての遺伝子を持つ個体同士」とは限らない
            $pairing = &$scenario['phases'][$i]['pairings'][0];
            $shares = [];
            foreach ($row['parents'] as $sex => $p) {
                $pairing[$sex . '_note_key'] = 'pf_carrying_genes';
                $pairing[$sex . '_note_params'] = ['genes' => $p['genes']];
                if ($i === count($told)) { unset($pairing[$sex . '_key']); $pairing[$sex . '_text_key'] = 'pf_prev_gen_carrier'; }
                if ($p['alike'] < 1 - AgapornisLoci::ROUNDING) $shares[] = AgapornisLoci::SEX_MARKS[$sex] . ' ' . $percent($p['alike']) . '%';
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
            $alleles = AgapornisLoci::allelesOf($locus, (string)$value);
            if (count($alleles) !== 2 || $alleles[0] === $alleles[1] || in_array(AgapornisLoci::wildAllele($locus), $alleles, true) || $both($locus)) continue;
            $colour = fn(string $x) => $this->getAlleleColorKey($locus, $x . $x);
            $notes[] = ['key' => 'pf_caution_two_alleles', 'params' => ['a' => $alleles[0], 'b' => $alleles[1], 'color_a' => $colour($alleles[0]), 'color_b' => $colour($alleles[1])]];
        }
        static $f = null;   // どの道でも同じ値（ページを作るたびに数百回呼ばれるので、1度だけ計算する）
        $f ??= (new PairEvaluator([]))->offspringInbreeding(['(sire)', '(dam)'], ['(sire)', '(dam)']);   // 血縁の無い両親の、兄妹どうしの子
        $notes[] = ['key' => 'pf_caution_siblings', 'params' => ['f' => GeneticsCalculator::ratePercent($f)]];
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
        $alleles = AgapornisLoci::allelesOf($gene['locus'], $gene['allele']);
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
                    'title_params' => ['gene' => $this->geneOf($gene)],
                    'pairings' => [
                        [
                            'male_key' => $gene['colorKey'],
                            'male_note_key' => 'pf_expressing',
                            'female_key' => AgapornisLoci::wildColour(),
                            'female_note_key' => 'pf_wildtype',
                            'result_key' => 'pf_scenario_ar_result1',
                            'result_params' => ['gene' => $this->geneOf($gene)],
                        ]
                    ],
                ],
                [
                    'phase' => 2,
                    'title_key' => 'pf_scenario_ar_phase2',
                    'title_params' => ['gene' => $this->geneOf($gene)],
                    'pairings' => [
                        [
                            'male_text_key' => 'pf_split_from_g1',
                            'female_text_key' => 'pf_split_from_g1',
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

    /** 計画に書く遺伝子（AgapornisLoci::geneText が名前にする）。INO 座位のパリッドは、ルチノーと取り違えないよう、アレルも添える */
    private function geneOf(array $gene): array
    {
        $locus = $gene['locus'];
        $shown = AgapornisLoci::genotypeData()['loci'][$locus]['genotypes'][AgapornisLoci::colours()[$gene['colorKey']]['genotype'][$locus] ?? '']['mutant'][0] ?? '';
        // 座位の名前が、その座位の1つのアレルの名前でもある（ino）: 別のアレルは、アレルの名前で呼ぶ
        return ['locus' => $locus] + (isset(AgapornisLoci::LOCI[$locus]['alleles'][$locus]) && !in_array($shown, ['', $locus], true) ? ['allele' => $shown] : []);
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
            $geneList[] = $this->geneOf($g);
            $colorKeys[] = $g['colorKey'];
            $availabilities[] = AgapornisLoci::MARKET_AVAILABILITY[$g['colorKey']];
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
                'male_text_key' => 'pf_prev_gen_carrier',
                'male_note_key' => 'pf_carrying_genes',
                'male_note_params' => ['genes' => $previousGenes],
                'female_key' => $nextColorKey,
                'female_note_key' => 'pf_expressing_trait',
                'female_note_params' => ['gene' => $nextGene],
                'female_availability' => $nextAvailability,
                'result_key' => 'pf_some_carry_genes',
                'result_params' => ['genes' => array_slice($geneList, 0, $i + 1)],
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
                    'male_text_key' => 'pf_multi_carrier',
                    'male_note_key' => 'pf_all_required_genes',
                    'female_text_key' => 'pf_multi_carrier_or_expressing',
                    'result_key' => 'pf_final_result',
                    'result_params' => ['target' => $targetKey],
                ]
            ],
            'final_note_key' => 'pf_final_note',
            'final_note_params' => ['target' => $targetKey],
        ];

        // Generations = number of phases
        $totalGenerations = count($phases);

        // 断る区分ごとの、始祖の色
        $told = array_fill_keys(AgapornisLoci::AVAILABILITY_TOLD, []);
        foreach ($availabilities as $i => $level) if (isset($told[$level])) $told[$level][] = ['colorKey' => $colorKeys[$i], 'gene' => $geneList[$i]];

        return [
            'totalGenerations' => $totalGenerations,
            'requiredGenes' => $geneList,
            'phases' => $phases,
            'availability' => $told,
            'summary_key' => 'pf_scenario_multi_summary',
            'summary_params' => [
                'target' => $targetKey,
                'gens' => $totalGenerations,
                'genes' => $geneList,
            ],
            'lineage_advice_key' => 'pf_lineage_advice',
        ];
    }

    /** 交配の表示で、オス側とメス側の個体を入れ替える */
    private function swapPairingSexes(array $pairing): array
    {
        $out = $pairing;
        foreach (['key', 'text_key', 'note_key', 'note_params', 'availability'] as $f) {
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
        return AgapornisLoci::genotypeData()['byColor'][$colorKey][$sex];
    }

    /** 交配結果の子（内部表記の遺伝子型）を、次の交配の親の入力にする。連鎖する組は相ごと（ハプロタイプで）引き継ぐ */
    private function offspringAsParent(array $geno): array
    {
        $bird = [];
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) $bird[$group] = array_combine($cfg['fields'], GametesGenerator::haplotypes($group, $geno[$group]));
        foreach (AgapornisLoci::independentLoci() as $locus) {
            $bird[$locus] = str_replace('/', '', $geno[$locus]);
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
                $have = AgapornisLoci::allelesOf($locus, $g[$locus]);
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
        $target = AgapornisLoci::colours()[$targetKey]['genotype'];
        $other = fn(string $sex) => AgapornisLoci::otherSex($sex);
        $steps = [];
        $trace = [];   // 交配ごとの親（交配計算の入力のまま）。独立検算（scripts/ref-check）が同じ交配を計算し直す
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
        // 最終交配: 最終世代のオス・メスそれぞれ上位3通りの保因個体の組（最大9組）を計算し、目標が最も出やすい組を選ぶ
        // （tqaq のように2種類のアレルが要る目標では、同じ遺伝子型どうしより、別のアレルを持つ兄妹の組が要る）
        $ranked = $this->rankCarriers($last, $target);
        $bestFinal = null;
        foreach (array_slice($ranked['male'], 0, 3) as $m) {
            foreach (array_slice($ranked['female'], 0, 3) as $f) {
                $finalPair = ['male' => $this->offspringAsParent($m['geno']), 'female' => $this->offspringAsParent($f['geno'])];
                $final = $this->simulateCross($finalPair['male'], $finalPair['female']);
                $p = ['male' => 0.0, 'female' => 0.0];
                foreach ($final['phenotype'] as $row) {
                    if ($row['colorKey'] === $targetKey) $p[$row['sex']] += $row['probability'];
                }
                $cand = ['total' => $p['male'] + $p['female'], 'male' => $p['male'] / 0.5, 'female' => $p['female'] / 0.5,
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

    /**
     * 変異を足す順番（全順列）と雌雄の割り当て（各交配で2通り）をすべて再現し、最終世代で目標が出る確率で比べる。
     * 変異は最大4つなので、最大 24 × 8 = 192 本。枝刈りは要らない大きさである。
     * @return array ['legacy' => 従来の固定順の鎖, 'best' => 最良の鎖, 'alternatives' => 上位3本, 'searched' => 本数]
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
            'searched' => count($chains),
            'legacy' => $legacy,
            'best' => $best['final']['total'] > 0 ? $best : null,
            'improved' => $best['final']['total'] > $legacy['final']['total'] + AgapornisLoci::ROUNDING,
            'alternatives' => $alternatives,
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
     * 血統書（pedigree.js）が使う表（index.php が PEDIGREE_DATA として注入）。座位ごとの遺伝子型と確度は BirdRecord が個体ごとに答える
     *
     * - loci:       座位の順序
     * - sexLinked:  伴性座位
     * - academic:   遺伝子型 → 学術表記（伴性メスのヘミ接合を含む）
     * - symbols:    学術表記の変異アレルの記号 → 名前（紙面の「記号の読み方」）。wild は野生型の記号
     */
    public static function pedigreeData(): array
    {
        $academic = [];
        foreach (AgapornisLoci::genotypeOptions() as $sets) foreach ($sets as $rows) foreach ($rows as [$value, $label]) $academic[$value] = explode(' ', $label)[0];   // 因子の数の添え書きは除く
        $symbols = []; $names = [AgapornisLoci::notation(true), AgapornisLoci::notation(false)];
        foreach ($names[0]['alleles'] as $a => $name) $symbols[explode('/', $academic[$a . $a])[0]] = ['ja' => $name, 'en' => $names[1]['alleles'][$a]];
        return ['academic' => $academic, 'symbols' => $symbols, 'wild' => $names[0]['wild']];
    }

    /**
     * 表現型から遺伝子型を推定
     */
    public function estimate(string $sex, string $baseColor, string $darkFactor): array
    {
        // 色の定義。羽色の名前は、どの入口でも同じ規則で読む
        [$baseColor, $colorDef] = AgapornisLoci::colourNamed($baseColor);
        if ($colorDef === null) return ['errors' => [AgapornisLoci::colourError($baseColor)]];
        if (!in_array($sex, AgapornisLoci::SEXES, true)) return ['errors' => [['code' => 'sex_unknown', 'value' => $sex]]];
        
        $genotype = $colorDef['genotype'];
        $isFemale = ($sex === 'female');
        
        // ダークファクター適用（画面からは小文字 sf/df、旧呼び出しは大文字 SF/DF）
        // 判断できない（INO 系で濃さ未入力）ときは dark を未設定のままにし、確信度 0 にする
        $look = ['baseColor' => $baseColor, 'darkness' => $darkFactor];
        $dark = AgapornisLoci::resolveDarkGenotype($look);
        if ($dark !== null) {
            $genotype[AgapornisLoci::DARKNESS_LOCUS] = $dark;
        } else {
            unset($genotype[AgapornisLoci::DARKNESS_LOCUS]);
        }
        
        // メスの伴性座位はヘミ接合
        if ($isFemale) foreach ($genotype as $locus => $val) $genotype[$locus] = AgapornisLoci::ofSex($locus, $val, $sex) ?? $val;
        
        // 結果をフォーマット
        $results = [];
        $eumelanin = AgapornisLoci::eumelaninCombination($genotype);
        foreach (AgapornisLoci::LOCI as $locusKey => $config) {
            $isSexLinked = $config['sex_linked'];

            $genoValue = $genotype[$locusKey] ?? null;
            
            if ($genoValue === null) {
                // 野生型（ダーク dd・バイオレット vv も LOCI の野生型アレルから作る）
                $wild = AgapornisLoci::wildAllele($locusKey);
                $genoValue = ($isSexLinked && $isFemale) ? $wild . 'W' : $wild . $wild;
            }
            // 見た目からの結論（standing）は、同じ見た目になる遺伝子型の数で決まる: 1つなら sure、変異か濃さが見えていて2通り以上なら narrowed、
            // 見た目から何も言えない・隠れたスプリットがありうるなら unknown。1つでも、見た目に出ない個体がありうる座位は look。
            // 推定の画面も血統書も、この結論をそのまま使う
            $can = AgapornisLoci::genotypesOfLook($locusKey, $look, $sex);
            $isConfirmed = $can !== null && count($can) === 1;
            $split = $can !== null && AgapornisLoci::observedLocus($locusKey, $look) === ['type' => 'form', 'value' => null];
            $standing = $isConfirmed ? 'sure' : ($can === null || $split ? 'unknown' : 'narrowed');
            $caveat = null;
            if ($locusKey === AgapornisLoci::SHOWN_OVER_INO && $isConfirmed && AgapornisLoci::inoShown($genotype)) $caveat = 'ino_cinnamon';
            if ($isConfirmed && ($caveat === 'ino_cinnamon' || AgapornisLoci::mayNotShow($locusKey, $genoValue))) $standing = 'look';

            $results[] = [
                'locusKey' => $locusKey,
                'genotype' => $genoValue,
                'standing' => $standing,
                'isConfirmed' => $isConfirmed,
                'confidence' => AgapornisLoci::CONFIDENCE[$standing],
                'alternatives' => $standing === 'narrowed' ? $can : [],
                'caveat' => $caveat,
            ];
        }        
        return [
            'loci' => $results,
            'eumelaninCombination' => $eumelanin,
            'splitPossibilities' => $this->calculateSplitPossibilities($genotype, $isFemale),
        ];
    }
    
    /**
     * スプリットの可能性を計算
     */
    private function calculateSplitPossibilities(array $genotype, bool $isFemale): array
    {
        // 見た目に出ない劣性のアレルを隠し持てるのは、その座位で野生型アレルを2本持つ（変異が見えていない）ときだけ。
        // ホモで発現している座位（ルチノーの inoino・アクアの aqaq など）には空きの染色体が無いので、その座位のスプリットは無い。
        // 伴性の座位はオスだけ（メスはヘミ接合）。アレルは LOCI から引く（以前はエッジドを小文字の ed と書いていて、EdEd の個体にも出ていた）
        $possibilities = [];
        foreach (AgapornisLoci::LOCI as $locus => $cfg) {
            $sexLinked = $cfg['sex_linked'];
            if (($sexLinked && $isFemale) || AgapornisLoci::isDominant($cfg['type'])) continue;
            $wild = AgapornisLoci::wildAllele($locus);
            $current = (string)($genotype[$locus] ?? AgapornisLoci::wildGenotype($locus));
            $alleles = AgapornisLoci::allelesOf($locus, $current);
            if (array_diff($alleles, [$wild])) continue;
            foreach (array_keys($cfg['alleles']) as $allele) {
                if ((string)$allele === $wild) continue;
                $possibilities[] = ['locus' => $locus, 'allele' => (string)$allele];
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

    /** @var array<string, array> 登録済みの個体（番号 → 記録） */
    private array $birds = [];

    /** @param array $birds 登録済みの個体の記録の一覧（id・sex・pedigree・genotype・observed・inbreedingGen） */
    public function __construct(array $birds = [])
    {
        foreach ($birds as $b) {
            if (!is_array($b) || ($id = GeneticsCalculator::birdId($b['id'] ?? null)) === null) continue;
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
        $id = GeneticsCalculator::birdId($bird['id'] ?? null);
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
            foreach (AgapornisLoci::PARENTS as $side) if (isset($line[$side])) $from[] = $line[$side];
        }
        return false;
    }

    /** 性別が書かれていなければ、$sex の個体として読む */
    private static function sexed(array $bird, string $sex): array
    {
        return in_array($bird['sex'] ?? null, AgapornisLoci::SEXES, true) ? $bird : ['sex' => $sex] + $bird;
    }

    /** 配列の鍵。数字だけの番号を PHP が整数の鍵に変えないように、頭に印を付ける */
    public static function key(string $id): string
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
            if (preg_match('/^(sire|dam)(_(sire|dam)){0,2}$/', (string)$field) && ($id = GeneticsCalculator::birdId($value)) !== null) $out[(string)$field] = $id;
        }
        return $out;
    }

    /**
     * この父母から生まれる子の近交係数（Wright の F）＝ 父と母の血縁係数。
     *   φ(a, a) = (1 + F_a) / 2、φ(a, b) = (φ(aの父, b) + φ(aの母, b)) / 2（a は b の祖先でない側）
     * 共通祖先の祖先を二重に数えず、一方が他方の祖先である組も数える。親が記録に無い個体は、血縁の無い始祖として扱う。
     */
    private function inbreeding(array $sire, array $dam): float
    {
        [$table, $one, $other] = $this->twoBirds($sire, $dam);
        $depth = []; $kin = [];
        return $this->kinship($table, $depth, $kin, $one, $other);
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
        $row = array_map(fn($side) => $fields[$side] ?? null, AgapornisLoci::PARENTS);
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
                foreach (AgapornisLoci::PARENTS as $i => $side) {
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
     * @return array ['stop' => refuse（組ませない）|confirm（確かめてから記録できる）|null, 'type' => 断りの見出し（辞書の block_*）|null, 'rule' => 理由の符号|null]。stop が無くて rule があれば警告
     */
    public function validate(array $sire, array $dam, bool $plan, ?float $f = null): array
    {
        $no = fn(string $type, string $rule) => ['stop' => $plan ? 'refuse' : 'confirm', 'type' => $type, 'rule' => $rule];
        if (($sire['sex'] ?? null) !== 'male') return $no('fact', 'sex_male');
        if (($dam['sex'] ?? null) !== 'female') return $no('fact', 'sex_female');
        $s = GeneticsCalculator::birdId($sire['id'] ?? null); $d = GeneticsCalculator::birdId($dam['id'] ?? null);
        // 番号の無い個体どうしを「同じ個体」とは読まない
        if ($s !== null && $s === $d) return $no('fact', 'same_bird');
        // 矛盾は、互いが互いの祖先になっているときだけ。一方だけが他方の祖先（父 × 娘・祖父 × 孫）は、近交係数で判定する
        $ps = self::pedigree($sire); $pd = self::pedigree($dam);
        if ($s !== null && $d !== null && in_array($s, $pd, true) && in_array($d, $ps, true)) return $no('fact', 'pedigree_conflict');
        // 親子・全兄弟は、近交係数が必ず critical 以上になる
        $f ??= $this->inbreeding($sire, $dam);
        if (self::kinLevel($f) === AgapornisLoci::barred()) return $no('absolute', 'danger');
        if (self::tooClose($f)) return $plan ? $no('ethics', 'warning') : ['stop' => null, 'type' => null, 'rule' => 'warning'];
        return ['stop' => null, 'type' => null, 'rule' => null];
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
        $out = [];
        foreach (array_keys(AgapornisLoci::LOCI) as $locus) {
            $value = in_array($locus, $unknown, true) ? ($seen[$locus] ?? null) : GeneticsCalculator::recordLocusGenotype($genotype, $locus, $sex);
            $out[$locus] = $value ?? AgapornisLoci::wildGenotype($locus, $sex);
        }
        return $out;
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

    /** 羽色の見た目から遺伝子型が1つに確定する座位（standing が sure。見た目に出ない個体がありうる座位は入れない） [座位 => 遺伝子型] */
    public static function sureLoci(array $bird, string $sex): array
    {
        $observed = is_array($bird['observed'] ?? null) ? $bird['observed'] : [];
        $colour = (string)($observed['baseColor'] ?? '');
        $darkness = (string)(GeneticsCalculator::lookOf(self::recorded($bird), $observed)['darkness'] ?? '');
        static $cache = [];
        $key = "$sex|$colour|$darkness";
        if (isset($cache[$key])) return $cache[$key];
        $sure = [];
        foreach ((new GenotypeEstimator())->estimate($sex, $colour, $darkness)['loci'] ?? [] as $l) {
            if ($l['standing'] === 'sure') $sure[$l['locusKey']] = $l['genotype'];
        }
        return $cache[$key] = $sure;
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
        return ['gen' => $gen, 'lineages' => $lineages, 'series' => $g[AgapornisLoci::SERIES_LOCUS],
            'doubleFactor' => AgapornisLoci::isDoubleFactor($rules['doubleFactor']['locus'], $g[$rules['doubleFactor']['locus']]),
            'splits' => count(array_filter($info, fn($i) => $i['mutant'] && !$i['expressed']))];
    }

    /** 遺伝子型が「不明」で、羽色からも決まらない座位 */
    private static function openLoci(array $bird): array
    {
        return array_values(array_diff(GeneticsCalculator::unknownLoci(self::recorded($bird)), array_keys(self::seenLoci($bird, self::sexOf($bird)))));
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
        $id = GeneticsCalculator::birdId($bird['id'] ?? null);
        $line = $this->lineOf($bird);
        $look = GeneticsCalculator::lookOf(self::recorded($bird), is_array($bird['observed'] ?? null) ? $bird['observed'] : []);
        foreach (AgapornisLoci::HEALTH_RULES['lineages'] as $key => $rule) {
            foreach ($rule['genes'] as $locus => $alleles) {
                if (!in_array($locus, $open, true)) continue;
                $info = AgapornisLoci::genotypeData()['loci'][$locus]['genotypes'];
                $can = [];
                foreach (AgapornisLoci::PARENTS as $side) {
                    $parentSex = AgapornisLoci::sexOfPlace($side);
                    $parent = isset($line[$side]) ? $this->lookup($line[$side]) : null;
                    $known = $parent !== null && ($parent['sex'] ?? '') === $parentSex && !in_array($locus, self::openLoci($parent), true);
                    $can[] = $known ? [self::genotypeOf($parent)[$locus]] : AgapornisLoci::canonicalGenotypes($locus)[$parentSex];
                }
                $young = [];
                foreach ($can[0] as $m) foreach ($can[1] as $f) $young += array_filter(GeneticsCalculator::crossTable()[$locus][$m][$f][$sex]);
                // 自分の見た目と合うものだけを残す（羽色の記録が無ければ、見た目からは何も言えない）
                $young = array_intersect(array_keys($young), AgapornisLoci::genotypesOfLook($locus, $look, $sex) ?? array_keys($young));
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
        $id = GeneticsCalculator::birdId($bird['id'] ?? null);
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
        $id = GeneticsCalculator::birdId($bird['id'] ?? null);
        $line = $this->lineOf($bird);
        $parents = array_filter(array_map(fn($side) => isset($line[$side]) ? $this->lookup($line[$side]) : null, AgapornisLoci::PARENTS));
        if (count($parents) < count(AgapornisLoci::PARENTS)) return array_fill_keys(array_keys(AgapornisLoci::HEALTH_RULES['lineages']), 0);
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
     * 健康の規則（AgapornisLoci::HEALTH_RULES）で組を評価する。引数は、父と母の traits の結果と、近交係数
     * @return array ['canBreed', 'riskLevel' => SEVERITIES のうち、当てはまった項目のいちばん重いもの, 'blocks' => 組ませない項目, 'warnings' => そのほかの項目]。
     *               項目は ['rule' => 符号, 'severity' => 重さ] と、文に入れる値（gen・colour・f・male・female）
     */
    public static function judge(array $s, array $d, float $f): array
    {
        $rules = AgapornisLoci::HEALTH_RULES;
        $gen = 1 + max($s['gen'], $d['gen']);
        $items = [];
        foreach ($rules['lineages'] as $key => $rule) {
            $run = 1 + max($gen - 1, $s['runs'][$key] ?? 0, $d['runs'][$key] ?? 0);   // 手で入れた世代数と、血統から数えた世代数の大きいほう
            if ($run < $rule['limit'] || !$s['lineages'][$key] || !$d['lineages'][$key]) continue;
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
        $level = AgapornisLoci::SEVERITIES[max([0, ...array_map(fn($x) => AgapornisLoci::weightOf($x['severity']), $items)])];
        $worst = fn($x) => $x['severity'] === AgapornisLoci::barred();
        return ['canBreed' => $level !== AgapornisLoci::barred(), 'riskLevel' => $level, 'kin' => self::planKin($f),
            'blocks' => array_values(array_filter($items, $worst)), 'warnings' => array_values(array_filter($items, fn($x) => !$worst($x)))];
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
        return !$this->lineOf($bird);
    }

    /** 父か母の、どちらか（か両方）が記録に無いか。無い親には血縁が無いと仮定するので、「確かめた」とは言えない */
    public function parentUnknown(array $bird): bool
    {
        return count(array_intersect_key($this->lineOf($bird), array_flip(AgapornisLoci::PARENTS))) < count(AgapornisLoci::PARENTS);
    }

    /**
     * 2羽とも不明な親のうち、同じ個体かもしれない側（sire / dam）。近交係数は、不明な親どうしを別の個体と仮定するので、同じ個体なら実際はもっと高い。
     * 分かっている祖父母が食い違う側は、同じ個体ではあり得ないので除く。父も母も記録に無い個体が入る組は、unrecorded が血縁の仮定を言うので空
     */
    public function possiblySharedParents(array $a, array $b): array
    {
        if ($this->unrecorded($a) || $this->unrecorded($b)) return [];
        [$table, $one, $other] = $this->twoBirds($a, $b);
        if ($one === $other) return [];
        return array_values(array_filter(AgapornisLoci::PARENTS, fn($side) => self::sameParentGrand($table, $one, $other, $side) !== null));
    }

    /** 組の2羽の親子の表と、その中での番号。番号の無い個体（手で入力した個体）には仮の番号を付け、ほかのどの個体とも別の個体として扱う */
    private function twoBirds(array $a, array $b): array
    {
        $a['id'] = GeneticsCalculator::birdId($a['id'] ?? null) ?? '(sire)';
        $b['id'] = GeneticsCalculator::birdId($b['id'] ?? null) ?? '(dam)';
        return [$this->parentTable([$a, $b]), (string)$a['id'], (string)$b['id']];
    }

    /** 表の上での $id の親（$i: 0 = 父・1 = 母）。不明（空欄か、仮の個体）なら null */
    private static function knownParent(array $table, string $id, int $i): ?string
    {
        $p = $table[self::key($id)][$i] ?? null;
        return $p === "($id:" . AgapornisLoci::PARENTS[$i] . ')' ? null : $p;
    }

    /**
     * 2羽とも不明な $side の親が同じ個体かもしれないとき、その個体の父母のうち分かっているもの [父|null, 母|null]。
     * どちらかの親が分かっている・分かっている祖父母が食い違う・自分の子孫が自分の親になる（同じ個体ではあり得ない）ときは null
     */
    private static function sameParentGrand(array $table, string $x, string $y, string $side): ?array
    {
        $i = array_search($side, AgapornisLoci::PARENTS, true);
        if (self::knownParent($table, $x, $i) !== null || self::knownParent($table, $y, $i) !== null) return null;
        $grand = [];
        foreach (AgapornisLoci::PARENTS as $j => $_) {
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

    /** 血統欄の世代の数（父母・祖父母・曾祖父母） */
    private static function pedigreeDepth(): int
    {
        return max(array_map(fn($p) => count(explode('_', $p)), AgapornisLoci::ancestorPlaces()));
    }

    /**
     * 先祖の不明な親が、2羽の側で同じ1羽だったときの近交係数（いちばん高いもの）。いまの値と健康の区切り（HEALTH_RULES）が変わらなければ null。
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
            for ($g = 0; $g < self::pedigreeDepth(); $g++) {   // 本人から、血統欄の最後の世代の子まで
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
        $now = $most = $f($table);
        foreach ($half($one) as $x) foreach ($half($other) as $y) foreach (AgapornisLoci::PARENTS as $i => $side) {
            if ($x === $y || ($grand = self::sameParentGrand($table, $x, $y, $side)) === null) continue;
            $same = $table;
            $same[self::key($x)][$i] = $same[self::key($y)][$i] = "($x:$side)";
            $same[self::key("($x:$side)")] = $grand;
            $most = max($most, $f($same));
        }
        return self::kinLevel($most) !== self::kinLevel($now) ? $most : null;
    }

    /** 1組の評価をまとめて返す（infer.php の action: pair）。unrecorded は、父母の記録が無い側、halfRecorded は、片方の親だけが不明な側。sharedParents は possiblySharedParents、ancestorF は sharedAncestorF、ifUnknown は healthIfUnknown */
    public function evaluate(array $sire, array $dam, bool $plan): array
    {
        $f = $this->inbreeding($sire, $dam);
        $sides = fn(callable $test) => array_values(array_filter(AgapornisLoci::PARENTS, fn($side) => $test($side === 'sire' ? $sire : $dam)));
        $validation = $this->validate($sire, $dam, $plan, $f);
        [$sire, $dam] = [self::sexed($sire, 'male'), self::sexed($dam, 'female')];   // 性別が書かれていない個体の遺伝子型は、組の側の性別で読む
        $out = ['f' => $f, 'validation' => $validation + ['kin' => self::kinLevel($f)], 'health' => self::judge($this->traits($sire), $this->traits($dam), $f),
            'unrecorded' => $sides(fn($b) => $this->unrecorded($b)), 'halfRecorded' => $sides(fn($b) => $this->parentUnknown($b) && !$this->unrecorded($b)),
            'sharedParents' => $this->possiblySharedParents($sire, $dam), 'ancestorF' => $this->sharedAncestorF($sire, $dam),
            'ifUnknown' => $this->healthIfUnknown($sire, $dam, $f)];
        $out += ['kinUnsure' => self::kinUnsure($out)];
        return $out + ['unsure' => self::unsure($out)];
    }

    /**
     * 評価が、確かめていないことに拠っているか。拠っていれば、代わりに出す見出しの符号と重さ（調べ済みのように「安全」とは言わない）
     * @return array{rule: string, severity: string}|null
     */
    private static function unsure(array $e): ?array
    {
        if ($e['health']['canBreed'] && in_array(AgapornisLoci::barred(), array_column($e['ifUnknown'], 'severity'), true)) return ['rule' => 'unknown_critical', 'severity' => 'high'];
        if ($e['health']['riskLevel'] !== AgapornisLoci::SEVERITIES[0]) return null;
        $rule = $e['kinUnsure'] ?? ($e['ifUnknown'] ? 'unknown_loci' : null);
        return $rule === null ? null : ['rule' => $rule, 'severity' => 'moderate'];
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
    /** 条件に合う組の数（出すのは先頭の数組だけ） */
    private int $candidates = 0;

    public function __construct(array $birds, string $targetKey)
    {
        $targetKey = AgapornisLoci::colorKeyFromName($targetKey);
        $target = PathFinder::targets()[$targetKey] ?? null;
        $this->targetKey = $targetKey;
        if ($target === null) return;   // 一覧に無い色: make が断る
        $this->target = $target;
        $this->want = $target['allowed'];
        $this->pairs = new PairEvaluator($birds);
        $phases = new KinPhases($birds);
        foreach ($birds as $b) {
            if (!is_array($b) || ($id = GeneticsCalculator::birdId($b['id'] ?? null)) === null || !empty($b['away'])) continue;   // away: もう居ない個体。血縁と世代数を数えるためだけに受け取る
            if (!in_array($b['sex'] ?? '', AgapornisLoci::SEXES, true)) continue;
            $b['id'] = $id;
            $b['genotype'] = $phases->genotype($id);   // 相は、登録の親子の記録から求めたもの
            if ($b['sex'] === 'male') $this->males[] = $this->bird($b, 'male'); else $this->females[] = $this->bird($b, 'female');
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
        foreach ($record['readings'] as [$w, $p]) {
            $g = $p['loci'];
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

    /** 1座位の交配で、子の遺伝子型が条件を満たす確率 [息子のうち, 娘のうち]。$ok は座位の遺伝子型 → bool */
    private function locusChance(string $locus, string $m, string $f, string $tag, callable $ok): array
    {
        return $this->memo["$tag|$locus|$m|$f"] ??= array_map(
            fn($sex) => array_sum(array_filter(GeneticsCalculator::crossTable()[$locus][$m][$f][$sex], $ok, ARRAY_FILTER_USE_KEY)), AgapornisLoci::SEXES);
    }

    /** 連鎖する組で、子が目標の見た目になる確率 [息子のうち, 娘のうち] */
    private function groupChance(string $group, array $m, array $f): array
    {
        $table = GeneticsCalculator::linkedCrossTable()[$group];
        $mk = GametesGenerator::pairKey($m[0], $m[1]); $fk = GametesGenerator::pairKey($f[0], $f[1]);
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
        }, AgapornisLoci::SEXES);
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
        if ($this->target === null) return ['errors' => [AgapornisLoci::colourError($this->targetKey)]];
        $out = ['error' => null, 'males' => count($this->males), 'females' => count($this->females)];
        if (!$this->males && !$this->females) return ['error' => 'no_birds'] + $out;
        if (!$this->males || !$this->females) return ['error' => 'need_both_sex'] + $out;
        $chances = $this->anyChance();
        $missing = $this->missing();
        $out += ['oneGeneration' => $chances, 'combinationOnly' => !$chances && !$missing, 'missing' => $missing, 'wanted' => $this->wanted(),
            'mixed' => AgapornisLoci::eumelaninCombination(AgapornisLoci::colours()[$this->targetKey]['genotype']),
            'pairs' => [], 'candidates' => 0, 'blocked' => 0, 'limited' => 0, 'relatedness' => null, 'finalF' => null, 'siblingF' => null, 'finalHealth' => null, 'finalParents' => null, 'finalStop' => null, 'onlyRelated' => false, 'unrecorded' => false, 'halfRecorded' => [], 'sharedParents' => false, 'ancestorF' => null, 'kinUnsure' => null];
        $noted = function (array $plan): array {
            $used = array_merge(array_column($plan['pairs'], 'male'), array_column($plan['pairs'], 'female'));
            $records = array_column(array_merge($this->males, $this->females), 'record', 'id');
            $higher = array_filter(array_map(fn($p) => $this->pairs->sharedAncestorF($records[$p['male']], $records[$p['female']]), $plan['pairs']), fn($f) => $f !== null);
            // 近交係数を出した2羽: 出した組と、間の世代なら、1番目と2番目の組をまたぐ2羽（最後の世代の近交係数に入る）
            $couples = array_map(fn($p) => [$p['male'], $p['female']], $plan['pairs']);
            if (!$plan['oneGeneration'] && count($couples) > 1) foreach ($couples[0] as $a) foreach ($couples[1] as $b) $couples[] = [$a, $b];
            $flock = array_column(array_merge($this->males, $this->females), null, 'id');
            foreach ($plan['pairs'] as $i => $p) {
                $checked = $this->pairs->evaluate($records[$p['male']], $records[$p['female']], true);
                $plan['pairs'][$i] += ['kinUnsure' => $checked['kinUnsure'], 'optimal' => self::optimal($p, $checked)];
            }
            $plan['candidates'] = $this->candidates;
            $plan = array_merge($plan, ['ancestorF' => $higher ? max($higher) : null, 'unrecorded' => (bool)array_filter($flock, fn($b) => $b['unrecorded'] && in_array($b['id'], $used, true)),
                'halfRecorded' => array_values(array_column(array_filter($flock, fn($b) => $b['parentUnknown'] && !$b['unrecorded'] && in_array($b['id'], $used, true)), 'id')),
                'sharedParents' => (bool)array_filter($couples, fn($c) => $this->pairs->possiblySharedParents($records[$c[0]], $records[$c[1]]))]);
            return array_merge($plan, ['kinUnsure' => PairEvaluator::kinUnsure($plan)]);   // 最後の世代の近交係数（まだ居ない個体の組）を、確かめたものと見せてよいか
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
        return $this->pairs->validate($m['record'], $f['record'], true, $ic)['stop'] === null ? $ic : null;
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
        $safe = !$checked['health']['blocks'] && !$checked['health']['warnings'] && $checked['unsure'] === null;
        return $safe && !$pair['assumed'] && !$pair['averaged'] && $pair['probability'] >= AgapornisLoci::OPTIMAL_SHARE;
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
                self::keepTop($rows, ['m' => $i, 'f' => $j, 'chance' => $c, 'ic' => $ic, 'ok' => $health['canBreed'], 'risk' => AgapornisLoci::weightOf($health['riskLevel']),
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
            // 足りないのは、どの遺伝子型でも要るアレル（グリーンの目標は + が要る。+ と組めば足りる tq・aq は挙げない）。どの目標のどの座位にも、必ずある（php-test が確かめる）
            $sets = array_map(fn($v) => self::allelesOf($locus, $v), array_values($reachable ?: $vals));
            $must = array_values(array_unique(isset($sets[1]) ? array_intersect(...$sets) : $sets[0]));
            $out[] = ['locus' => $locus, 'status' => $reachable ? 'needs_generation' : (count($knownBirds) < count($birds) ? 'unknown' : 'absent'),
                'alleles' => $reachable ? $must : array_values(array_diff($must, $pool)), 'maybe' => $reachable && !$within($sure)];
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
            foreach (AgapornisLoci::SEXES as $i => $sex) $out[$i] += $cross[$sex];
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
            if (array_intersect(...$looks)) $k['lookalike'] = true;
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
            $all = []; $by = [0.0, 0.0];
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
            // 残す子が、必ずその性質か（2因子・見えていない変異・系列）。残すと書いたアレルを持たない子は除いて見る
            $left = function (string $locus) use ($loci, $m, $d, $sexes, $keep, $i): array {
                $all = $this->kids[$this->kidsAt($locus, $m, $d)][$sexes[$i]];
                foreach ($keep[$i] as $k) if ($k['locus'] === $locus) $all = array_filter($all, fn($g) => ($n = count(array_diff($k['alleles'], $loci[$locus]['genotypes'][$g]['alleles']))) === 0 || (!empty($k['anyOf']) && $n < count($k['alleles']))) ?: $all;
                return array_map(fn($g) => ['value' => $g] + $loci[$locus]['genotypes'][$g], array_values($all));
            };
            $always = fn(string $locus, callable $test): bool => !array_filter($left($locus), fn($g) => !$test($g));
            $series = array_unique(array_column($left(AgapornisLoci::SERIES_LOCUS), 'value'));
            $sure = ['series' => count($series) === 1 ? (string)reset($series) : $m['traits']['series'],
                'doubleFactor' => $always($rules['doubleFactor']['locus'], fn($g) => AgapornisLoci::isDoubleFactor($rules['doubleFactor']['locus'], $g['value'])),
                'splits' => count(array_filter(array_keys($loci), fn($l) => $always($l, fn($g) => $g['mutant'] && !$g['expressed'])))];
            $of = fn(array $own) => ['gen' => 0, 'lineages' => $own, 'runs' => PairEvaluator::childRuns($m['traits'], $d['traits'], $own)] + $sure;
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
                    $near = PairEvaluator::tooClose($ic);
                    if ($near || !PairEvaluator::judge($m['traits'], $f['traits'], $ic)['canBreed']) { $blocked++; $near || $limited++; continue; }
                    // 持つかどうかが子で分かれる座位が2つ以上なら、連鎖があるので座位ごとの確率を掛けず、確率を出さない
                    $split = array_values(array_filter($covered, fn($i) => $chances[$i] < 1 - AgapornisLoci::ROUNDING));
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
                'sexPercent' => $by !== null && abs($by[0] - $by[1]) > AgapornisLoci::ROUNDING ? array_map(fn($x) => GeneticsCalculator::displayPercent(100 * $x), $by) : null,
                'range' => $max - $min > AgapornisLoci::ROUNDING ? array_map(fn($x) => GeneticsCalculator::displayPercent(100 * $x), [$min, $max]) : null,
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
        $stop = fn(array $a, array $b, ?float $f): ?string => $needsNew ? null : (!$this->reaches($typeOf($a), $typeOf($b)) ? 'later' : ($f !== null && PairEvaluator::tooClose($f) ? 'related' : null));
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
                if (PairEvaluator::tooClose($f) || ($best && $f >= $best['f'] - AgapornisLoci::ROUNDING)) continue;
                $carries = $this->shareAlleles($this->keepOf($r, $birds, $goals, $sex), $this->heldBy($birds[$id]))[0];
                $health = $this->finalHealth($r, ['bird' => (string)$id], $birds, [$carries, []], [$sex], $f);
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
        $ends = fn(array $b) => $b['rank'][0] === 0 && $b['rank'][1] === 0 && !PairEvaluator::tooClose($b['rank'][2]);
        if (!$ends($best)) {
            $more = [];
            foreach ($each() as $r) self::keepTop($more, $r, $order, self::WIDE_TRIES);
            if ($ends($wider = $bestOf($more))) $best = $wider;
        }
        ['first' => $first, 'second' => $second, 'rank' => [, , $f]] = $best;
        $rows = array_values(array_filter($rows, fn($r) => $ids($r) !== $ids($first) && $ids($r) !== $ids($second)));
        $shared = count(array_intersect($ids($first), $ids($second)));
        $rest = array_slice($rows, 0, self::MIDDLE_PAIRS - 2);
        $pairs = $show(array_merge([$first, $second], $rest), array_merge($this->shareAlleles($keep($first), $keep($second)), array_map($keep, $rest)));
        return $done(['finalParents' => $parents($first, $second, 2), 'finalStop' => $stop($first, $second, $f), 'pairs' => $pairs, 'finalF' => $f, 'siblingF' => $needsNew ? null : max($sibling($first), $sibling($second)),
            'finalHealth' => $final($first, $second, $f),
            'relatedness' => $f > 0 ? ['kind' => ['related', 'half_siblings', 'full_siblings'][$shared], 'f' => $f, 'severity' => PairEvaluator::kinLevel($f)] : null]);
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
    /** 性別が決まっているか（性別の欄か、書いた値の染色体の本数から）。決まらなければ、$sex は、入力した値を読むためだけに使う（伴性の座位の相は決めない） */
    private bool $sexed;
    /** @var array<string, string> 入力した座位 → 遺伝子型（正規の表記） */
    private array $known = [];
    /** @var string[] 「不明」の座位 */
    private array $unknown;
    private string $colour;
    /** 羽色と合わず、使わなかった申告（濃さ・眼の色）: 符号 → 書かれていた値（BirdRecord の refused と同じ形） */
    private array $refused = [];
    /** 「不明」の座位の変異は見た目に出ていないと、利用者が確かめた（羽色の一覧に無い組み合わせの個体） */
    private bool $unseen;

    /** @param array $in sex・known（座位 → 遺伝子型。入力した座位だけ）・unknown（「不明」の座位）・colour（色キー。空なら遺伝子型から導く）・
     *   darkness（表の濃さ欄 sf / df。利用者の申告なので、ダークの遺伝子型として記録する。羽色と合わなければ使わない） */
    public function __construct(array $in)
    {
        $sexes = AgapornisLoci::sexesOf(is_string($in['sex'] ?? null) ? $in['sex'] : '', is_array($in['known'] ?? null) ? $in['known'] : []);
        if (!$sexes) throw new InvalidArgumentException('invalid genotype');
        $this->sexed = count($sexes) === 1;
        $this->sex = $sexes[0];
        foreach (is_array($in['known'] ?? null) ? $in['known'] : [] as $locus => $value) {
            $canonical = is_string($value) ? AgapornisLoci::ofSex($locus, $value, $this->sex) : null;
            if ($canonical === null) throw new InvalidArgumentException('invalid genotype');
            $this->known[$locus] = $canonical;
        }
        $this->unknown = array_values(array_intersect(array_keys(AgapornisLoci::LOCI), is_array($in['unknown'] ?? null) ? array_filter($in['unknown'], 'is_string') : []));
        $this->colour = is_string($in['colour'] ?? null) ? $in['colour'] : '';
        $this->unseen = ($in['unseen'] ?? null) === true;
        if (!AgapornisLoci::eyeFits($this->colour, $in['eyeColor'] ?? '')) $this->refused['eye_mismatch'] = BirdRecord::brief($in['eyeColor']);
        $dark = AgapornisLoci::toldDark($in); $locus = AgapornisLoci::DARKNESS_LOCUS;
        if ($dark === null || isset($this->known[$locus])) return;
        $unknown = $this->unknown;
        $this->known[$locus] = $dark;
        $this->unknown = array_values(array_diff($unknown, [$locus]));
        if ($this->colour === '' || $this->reading() !== null) return;
        unset($this->known[$locus]);
        $this->unknown = $unknown;
        $this->refused['dark_conflict'] = BirdRecord::brief($in['darkness']);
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
            $flat = $this->overlay([], []);
            $key = AgapornisLoci::findColorKey($flat) ?? '';
            // 一覧に無い組み合わせは、選べる羽色が無い: 不明の座位の変異が見た目に出ていないことを利用者に確かめてから（unseen）記録する
            if ($this->unknown && ($key !== '' || !$this->unseen)) return ['error' => 'reg_color_required'] + ($key === '' ? ['combination' => true] : []);
            if ($this->unknown) $genotype[AgapornisLoci::RECORD_UNSEEN_LOCI] = $this->unknown;
            return ['genotype' => $genotype, 'observed' => ['baseColor' => $key, 'source' => AgapornisLoci::LOOK_BY['genotype']]];
        }
        if ($this->reading() === null) return ['error' => 'reg_color_conflict'];
        return ['genotype' => $genotype, 'observed' => ['baseColor' => $this->colour, 'source' => AgapornisLoci::LOOK_BY['seen']]];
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
        if (!isset(AgapornisLoci::colours()[$colour])) return true;
        $values = array_filter($values, fn($v, $l) => is_string($v) && isset(AgapornisLoci::genotypeData()['loci'][$l]['genotypes'][$v]), ARRAY_FILTER_USE_BOTH);
        foreach (AgapornisLoci::sexesOf($sex, $values) as $s) {
            $known = array_filter($values, fn($v, $l) => AgapornisLoci::ofSex($l, $v, $s) !== null, ARRAY_FILTER_USE_BOTH);
            if ((new self(['sex' => $s, 'known' => $known, 'colour' => $colour]))->reading() !== null) return true;
        }
        return false;
    }

    /** 記録（sex・genotype・observed）の羽色と、確かめた遺伝子型が両立しないか（登録画面が断る食い違いと同じ判定）。「不明」の座位は数えない */
    public static function recordClashes(array $bird): bool
    {
        $sex = is_string($bird['sex'] ?? null) ? $bird['sex'] : ''; $colour = ((array)($bird['observed'] ?? []))['baseColor'] ?? null;
        return is_string($colour) && !self::colourFits($sex, GeneticsCalculator::recordedLoci((array)($bird['genotype'] ?? []), $sex), $colour);
    }

    /**
     * 家系図の入力画面の答え: 直したあとの遺伝子型と羽色の記録、両方が合うか（登録画面が断る食い違いと同じ判定）。
     * 羽色と、だれが言った羽色かは、いつもここで一緒に決める: 利用者が選んだ（空にした）羽色はそのまま、遺伝子型から導いた羽色は、遺伝子型を直したら導き直す
     * @param array $in bird（直す前の記録）・values・changed・sex（BirdRecord::edit と同じ）・colour（利用者が替えたときだけ。替えていなければ無い）
     */
    public static function edited(array $in): array
    {
        $list = fn($v): array => is_array($v) ? $v : []; $text = fn($v): string => is_string($v) ? $v : '';
        $bird = new BirdRecord($list($in['bird'] ?? null)); $sex = $text($in['sex'] ?? null);
        $genotype = $bird->edit($list($in['values'] ?? null), $list($in['changed'] ?? null), $sex);
        $observed = $bird->look();
        if (isset($in['colour'])) $observed = ['baseColor' => $text($in['colour'])] + ($text($in['colour']) !== '' ? ['source' => AgapornisLoci::LOOK_BY['seen']] : []);
        elseif ($genotype !== $bird->table() && $bird->derived())
            $observed = GeneticsCalculator::unknownLoci($genotype) ? ['source' => AgapornisLoci::LOOK_BY['seen']] + $observed : (new BirdRecord(['sex' => $sex, 'genotype' => $genotype]))->observedFromGenotype();
        return ['genotype' => BirdRecord::asObject($genotype), 'observed' => (object)$observed, 'fits' => !self::recordClashes(['sex' => $sex, 'genotype' => $genotype, 'observed' => $observed])];
    }

    /** いまの入力で、並べ方が決まっていない組 → 並べ方の一覧（[染色体1, 染色体2]）。書いた座位も、羽色から決まる座位も数える（読み方は GeneticsCalculator::readOwn） */
    private function open(): array
    {
        $own = (new GeneticsCalculator())->readOwn(['sex' => $this->sexed ? $this->sex : '', 'genotype' => GeneticsCalculator::listUnknown($this->known, $this->unknown), 'phenotype' => ['baseColor' => $this->colour]]);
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
    public function phases(array $choices = [], array $stored = [], array $estimate = []): array
    {
        $out = [];
        foreach ($this->open() as $group => $arr) {
            $labels = array_map([GeneticsCalculator::class, 'phaseLabel'], $arr);
            $row = ['loci' => AgapornisLoci::LINKAGE_GROUPS[$group]['loci'], 'labels' => $labels, 'selected' => GeneticsCalculator::storedPhase($group, $stored)];
            if (isset($estimate[$group])) {
                ['consistent' => $consistent, 'informative' => $informative, 'arrangements' => $options] = $estimate[$group];
                usort($options, fn($a, $b) => $b['probability'] <=> $a['probability']);
                $row['estimate'] = ['consistent' => $consistent, 'informative' => $informative, 'fixed' => isset($estimate[$group]['fixed']),
                    'options' => array_map(fn($a) => [$a['label'], $a['percent']], $options)] + array_filter(['noDouble' => !empty($estimate[$group]['noDouble']), 'priorSensitive' => !empty($estimate[$group]['priorSensitive'])]);
                if ($row['estimate']['fixed']) $row['selected'] = $options[0]['label'];
            }
            if (self::chose($group, $choices, $labels)) $row['selected'] = $choices[$group];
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
    private function withPhase(array $genotype, array $phases, array $choices = [], array $stored = []): array
    {
        $open = $this->open(); $data = AgapornisLoci::genotypeData();
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => ['loci' => $loci, 'fields' => [$f1, $f2], 'flag' => $flag]) {
            if (!$this->sexed && AgapornisLoci::isSexLinkedGroup($group)) continue;   // オスかメスかで染色体の本数が違う
            $row = $phases[$group] ?? null;
            if ($row !== null && $row['selected'] !== null && (self::chose($group, $choices, $row['labels']) || $row['selected'] === GeneticsCalculator::storedPhase($group, $stored))) {
                $genotype = GeneticsCalculator::putPhase($genotype, $group, $open[$group][array_search($row['selected'], $row['labels'], true)]);
                continue;
            }
            // 並べ方を選んでいない: 書いた座位の値で作った並べ方の1つ目を置き、2通り以上あれば「未確定」と印を付ける
            $arr = GeneticsCalculator::phaseArrangements($loci, array_map(fn($l) => $data['loci'][$l]['genotypes'][$this->known[$l] ?? AgapornisLoci::wildGenotype($l, $this->sex)]['alleles'], $loci));
            $genotype[$group] = [$f1 => $arr[0][0], $f2 => $arr[0][1]];
            $genotype[$flag] = count($arr) < 2;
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
        if (!empty($record['combination'])) $record['name'] = (new BirdRecord(['sex' => $this->sex, 'genotype' => $this->overlay([], []) + [AgapornisLoci::RECORD_UNKNOWN_LOCI => []]]))->view()['name'];
        return $record + ['phases' => $phases] + ($this->refused ? ['refused' => $this->refused] : []);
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
        foreach ($this->birds as $k => $b) foreach (array_unique(array_filter(array_map(fn($s) => $this->parent($k, $s), AgapornisLoci::PARENTS))) as $p) $this->young[$p][] = $k;
    }

    /** 番号の鍵（数字だけの番号を、PHP が整数の鍵に替えないように）。番号が無ければ null */
    private static function key($id): ?string
    {
        return ($id = GeneticsCalculator::birdId($id)) === null ? null : PairEvaluator::key($id);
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
        return $this->kin($k ?? '', [], AgapornisLoci::PHASE_KIN_REACH, [$k ?? ''], true);
    }

    /**
     * @param string[] $except 数えない子（鍵）
     * @param string[] $path ここまでに求めている途中の個体（鍵）。その並べ方は、いま求めているものなので使わない
     */
    private function kin(string $k, array $except, int $reach, array $path, bool $rare): array
    {
        [$sire, $dam] = array_map(fn($s) => $this->parent($k, $s), AgapornisLoci::PARENTS);
        $with = fn(?string $p) => array_values(array_diff($p === null ? [] : $this->young[$p] ?? [], [$k]));
        // 父と母の両方が同じ子だけが、同じ父母の兄弟姉妹。どちらかが分からない子は、分かるほうの親の、ほかの相手との子として数える
        $both = array_values(array_intersect($with($sire), $with($dam)));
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
        if ($rec === null || $reach < 1 || in_array($k, $path, true) || !($open = $this->calc->readOwn($rec)['open'] ?? [])) return $rec;
        $path[] = $k; sort($except);
        $memo = implode('|', $path) . '||' . implode('|', $except) . ($rare ? 'r' : '');
        return $rec + ['weights' => $this->memo[$memo] ??= array_map(function (bool $asRare) use ($k, $rec, $except, $reach, $path, $open) {
            $out = [];
            foreach ($this->calc->phasePosterior($rec, ...array_values($this->kin($k, $except, $reach - 1, $path, false))) as $group => $e) if ($e['informative'] && in_array($group, $open, true)) $out[$group] = self::rows($e);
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
        if (!($open = $this->calc->readOwn(['genotype' => $genotype] + $rec)['open'] ?? [])) return $genotype;
        foreach ($this->calc->phasePosterior($rec, ...array_values($this->kin($k, [], AgapornisLoci::PHASE_KIN_REACH, [$k], false))) as $group => $e) {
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
    /** 羽色の側の申告のうち、使わなかったもの: 符号（colour_unknown・eye_mismatch・dark_conflict）→ 書かれていた値 */
    private array $refused = [];

    /** @param array $bird sex・genotype・observed（羽色の記録。無ければ null）・phenotype（羽色の名前） */
    public function __construct(array $bird)
    {
        $text = fn($v): string => is_string($v) ? $v : '';
        $this->genotype = is_array($bird['genotype'] ?? null) ? $bird['genotype'] : [];
        $this->sex = $text($bird['sex'] ?? null);
        $this->observed = is_array($bird['observed'] ?? null) ? $bird['observed'] : null;
        if (is_string($this->observed['baseColor'] ?? null)) $this->observed['baseColor'] = AgapornisLoci::colorKeyFromName($this->observed['baseColor']);
        $this->phenotype = $text($bird['phenotype'] ?? null);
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

    private static function alleleIn(array $haplotype, string $locus): string
    {
        $a = $haplotype[$locus] ?? null;
        return is_string($a) && $a !== '' ? $a : (string)AgapornisLoci::wildAllele($locus);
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
     * 血統書に書く、座位ごとの [遺伝子型, 確度の段階（CONFIDENCE のキー）]。性別が分からない個体は、ありうる性別のどちらでも同じ値になる座位だけを書く
     * （以前はオスと決めて読み、性別不明のルチノーに ino/ino 100% と書いていた。メスなら ino は1本）
     */
    private function certificate(): array
    {
        $rows = array_map(fn($s) => $this->certificateOf($s), $this->sexes() ?: AgapornisLoci::SEXES);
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
        static $seen = [];
        $colour = is_string($this->observed['baseColor'] ?? null) ? $this->observed['baseColor'] : '';
        $look = GeneticsCalculator::lookOf($this->genotype, $this->observed ?? []); $darkness = $look['darkness'] ?? '';
        $byLook = $seen["$sex|$colour|$darkness"] ??= array_column(
            (new GenotypeEstimator())->estimate($sex, $colour, $darkness)['loci'] ?? [], null, 'locusKey');
        $rows = [];
        foreach (array_keys(AgapornisLoci::LOCI) as $l) {
            $recorded = $this->recorded($l);
            $standing = $byLook[$l]['standing'] ?? 'unknown';
            $known = !empty($byLook[$l]['isConfirmed']) ? $byLook[$l]['genotype'] : '';
            $definite = $recorded !== '';
            if ($known !== '' && ($known === $recorded || !$definite)) $rows[$l] = [$known, $standing];
            elseif ($definite) $rows[$l] = [$recorded, 'recorded'];
            else $rows[$l] = ['', $standing];
        }
        // ダークグリーンに見える個体は「ダーク1因子」か「バイオレット1因子」のどちらか。片方の記録があれば、もう片方も決まる
        $pair = AgapornisLoci::toldDark($look) === null ? AgapornisLoci::settledLookalike($colour, array_map(fn($r) => $r[0], array_filter($rows, fn($r) => $r[1] === 'recorded'))) : null;
        foreach ($pair ?? [] as $l => $v) if ($rows[$l][0] === '') $rows[$l] = [$v, 'recorded'];
        return $rows;
    }

    /**
     * 画面が表示に使う読み:
     *   loci: 座位 → 遺伝子型、recorded: 座位 → 記録に書かれた遺伝子型（無ければ ''）、short: 短い表示、certificate: 血統書の行、
     *   colour: 遺伝子型から決まる色キー（定義に無ければ null）、name: その色の名前 [ja, en]。
     *   derived: 記録の羽色は、遺伝子型から導いたものか。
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
            'derived' => $this->derived(),
            'phaseOpen' => (new GeneticsCalculator())->readOwn(['sex' => $this->sex, 'genotype' => $this->genotype, 'phenotype' => AgapornisLoci::observedInput($this->observed)])['open'] ?? [],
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
        return ['baseColor' => $key, 'source' => AgapornisLoci::LOOK_BY['genotype']];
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
        $this->observed ??= ['baseColor' => ''];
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
     * 外から届いた濃さ（sf / df）は、ダークの遺伝子型として記録し、羽色の記録からは外す（同じ事実を2か所に置かない）。
     * 記録がダークを「不明」と言うときは使わない。記録のダーク・羽色と合わないときも使わず、断り（refused）に残す
     */
    private function takeDarkness(): void
    {
        $told = $this->observed['darkness'] ?? null;
        $look = GeneticsCalculator::lookOf($this->genotype, $this->observed ?? []);
        unset($this->observed['darkness']);
        $dark = AgapornisLoci::toldDark(['darkness' => $told]); $locus = AgapornisLoci::DARKNESS_LOCUS;
        if ($dark === null || $dark === $this->recorded($locus)) return;
        if ($this->recorded($locus) === '' && !isset($look['darkness'])) return;   // 記録がダークを「不明」と言っている
        if (!isset($look['darkness']) || in_array('dark_conflict', array_column(AgapornisLoci::phenotypeConflicts($look), 'code'), true)) { $this->refused['dark_conflict'] = self::brief($told); return; }
        $this->genotype = GeneticsCalculator::withLocus($this->genotype, $locus, $dark, $this->sex);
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

    /** 連鎖する座位の欄を、ハプロタイプに合わせる（ハプロタイプにだけ書いてある座位も、欄に書く）。食い違ったままだと、読む順のちがう計算で結果が変わる */
    private function alignLinkedLoci(): void
    {
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) {
            if ($this->haplotypes($group) === null) continue;
            foreach ($cfg['loci'] as $l) {
                if (!in_array($l, $this->unknown(), true)) $this->genotype[$l] = $this->locus($l);
            }
        }
    }

    /** 読めなかった値を、知らせに出す短い文字にする（真偽値は true・false、配列は …） */
    public static function brief($value): string
    {
        return is_scalar($value) ? preg_replace('/^(.{' . AgapornisLoci::BRIEF_CHARS . '}).*/us', '$1', is_bool($value) ? var_export($value, true) : (string)$value) ?? '…' : '…';
    }

    /**
     * 外部のファイルの記録: 正本に無い表記の遺伝子型を外し、その座位を「不明」にして、いまの形に直す（野生型へ読み替えない）
     * @return string[] 知らせに出す「座位: 書かれていた値」
     */
    private function import(): array
    {
        $loci = []; $written = [];
        $drop = function (array &$holder, string $key, string $locus, callable $known) use (&$loci, &$written): void {
            $value = $holder[$key] ?? null;
            if ($value === null || $value === '' || $known($value)) return;
            $loci[$locus] = $locus;
            if (!in_array($value, ['unknown', '?'], true)) $written[] = $locus . ': ' . self::brief($value);
            unset($holder[$key]);
        };
        $data = AgapornisLoci::genotypeData();
        // 性別にありえない値も読まない: メスの伴性のスプリット（+ino）、オスの Z が1本の値（inoW）
        $possible = fn(string $l, $v): bool => is_string($v) && AgapornisLoci::ofSex($l, $v, $this->sex) !== null;
        foreach (array_keys(AgapornisLoci::LOCI) as $l) $drop($this->genotype, $l, $l, fn($v) => $possible($l, $v));
        // 性別不明の記録で、Z が1本の値（cinW）と2本の値（+op）が混ざる: どちらの性別でも成り立たないので、伴性の座位は読まない
        if (!$this->sexes()) foreach (AgapornisLoci::sexLinkedLoci() as $l) $drop($this->genotype, $l, $l, fn($v) => false);
        // 空の欄は、書き忘れか「分からない」。野生型と読まず、ハプロタイプにも無ければ「不明」にする
        foreach (array_keys(AgapornisLoci::LOCI) as $l) {
            if (($this->genotype[$l] ?? null) === '' && GeneticsCalculator::recordLocusGenotype($this->genotype, $l, $this->sex) === null) $loci[$l] = $l;
        }
        foreach (AgapornisLoci::LINKAGE_GROUPS as $group => $cfg) {
            foreach (AgapornisLoci::LINKAGE_GROUPS[$group]['fields'] as $f) {
                if (!is_array($this->genotype[$group][$f] ?? null)) continue;
                foreach ($cfg['loci'] as $l) $drop($this->genotype[$group][$f], $l, $l, fn($v) => is_string($v) && isset(AgapornisLoci::LOCI[$l]['alleles'][$v]));
            }
        }
        // 正本に無い欄（座位名の書き誤りなど）: どの座位のつもりだったかは分からない。外して知らせ、書かれていない座位を野生型と読まない
        $strange = array_diff(array_map('strval', array_keys($this->genotype)), GeneticsCalculator::recordFields());
        foreach ($strange as $key) {
            $written[] = self::brief($key) . ': ' . self::brief($this->genotype[$key]);
            unset($this->genotype[$key]);
        }
        $colour = $this->observed['baseColor'] ?? '';
        if ($colour !== '' && !(is_string($colour) && isset(AgapornisLoci::colours()[$colour]))) {
            $this->refused['colour_unknown'] = self::brief($colour);
            $this->observed = array_diff_key($this->observed, ['source' => 1]);
            $this->observed['baseColor'] = '';
            unset($this->genotype[AgapornisLoci::RECORD_UNSEEN_LOCI]);   // 羽色は書いてあった: 「見た目に出ていない」とは読まない
        }
        // 眼の色は羽色から決まるので、記録に持たない。羽色と違う値が書いてあれば、使わずに知らせる
        $eye = $this->observed['eyeColor'] ?? '';
        if (!AgapornisLoci::eyeFits((string)($this->observed['baseColor'] ?? ''), $eye)) $this->refused['eye_mismatch'] = self::brief($eye);
        unset($this->observed['eyeColor']);
        $this->normalize();
        // 「不明」の一覧は、いつも書く（一覧の無い記録を、登録の中に入れない）
        if ($this->genotype || $loci || $strange) $this->markUnknown(array_values($loci));
        return $written;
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
        $value = fn(string $l): string => AgapornisLoci::ofSex($l, is_string($values[$l] ?? null) ? $values[$l] : '', '') ?? '';
        $touched = array_values(array_filter(array_keys(AgapornisLoci::LOCI),
            fn($l) => in_array($l, $changed, true) || ($sex !== $this->sex && !empty(AgapornisLoci::LOCI[$l]['sex_linked']))));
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
     * infer.php の records の1件の答え。
     * @param array $in bird（記録）・do: view（読むだけ）/ import（外部のファイルの記録）/ colour（外部のファイルの記録と同じに読んだうえで、羽色の記録を遺伝子型から作る）
     */
    public static function answer(array $in): array
    {
        $bird = new self(is_array($in['bird'] ?? null) ? $in['bird'] : []);
        $do = $in['do'] ?? 'view';
        if ($do === 'view') return ['view' => $bird->view()];
        $unreadable = $bird->import();
        if ($do === 'colour') [$bird->observed, $bird->renamed] = [$bird->observedFromGenotype(), true];
        return ['record' => $bird->record(), 'unreadable' => $unreadable, 'refused' => (object)$bird->refused, 'view' => $bird->view()];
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
 * 画面と検査に渡す、遺伝の定数の一覧（JS の定数の名前 => 値）。どの表を渡すかは、ここだけが決める。
 * index.php・debug_test.php・js-check・pedigree-check は、この一覧をそのまま使う（同じ注入を4か所に書くと、画面の表だけが欠けても検査が気づかない）
 */
final class PageData
{
    /** 世代ごとの呼び名（辞書の鍵）: 本鳥、父母、祖父母…。登録の欄と血統書が使う */
    public const GENERATION_NAMES = ['cert_subject', 'parents', 'grandparents', 'great_grandparents', 'cert_great_great_grandparents'];

    /** 血統書に描く世代の数（本鳥を含む）の選び。先頭が、開いたときの値 */
    public const CERTIFICATE_GENERATIONS = [3, 5];

    /** 祖先の位置 → その名前を作る辞書の鍵（順につなぐ）。登録画面の欄・家系図・祖先の知らせが、同じ名前で呼ぶ */
    public static function ancestorNames(): array
    {
        $out = ['sire' => ['sire'], 'dam' => ['dam'], 'sire_sire' => ['paternal_gf'], 'sire_dam' => ['paternal_gm'], 'dam_sire' => ['maternal_gf'], 'dam_dam' => ['maternal_gm']];
        foreach (['sire' => 'paternal_line', 'dam' => 'maternal_line'] as $side => $line)
            foreach (['sire_sire' => 'gf_father', 'sire_dam' => 'gf_mother', 'dam_sire' => 'gm_father', 'dam_dam' => 'gm_mother'] as $rest => $name) $out[$side . '_' . $rest] = [$line, $name];
        return $out;
    }

    /** 画面が読む、遺伝子型の表の欄だけ。計算の答え（羽色・相・血縁・健康・計画）は infer.php が返すので、その元の表は渡さない */
    private const GENOTYPE_FIELDS = ['loci', 'ancestors', 'darknessByDark', 'darknessLocus', 'darknessWords', 'health', 'recordUnknownLoci', 'briefChars', 'phaseKinSteps', 'placeSex', 'childPlace', 'sexMarks', 'maxOffspring', 'maxInbreedingGen', 'awayStatuses'];
    private static function genotypes(): array
    {
        $all = array_intersect_key(AgapornisLoci::genotypeData(), array_flip(self::GENOTYPE_FIELDS));
        foreach ($all['loci'] as &$l) $l = ['genotypes' => array_map(fn($g) => ['alleles' => $g['alleles']], $l['genotypes'])];
        return $all;
    }

    /** 表の各行の、挙げた欄だけ */
    private static function only(array $table, array $fields): array
    {
        return array_map(fn($row) => array_intersect_key($row, array_flip($fields)), $table);
    }

    /** 配合の画面で父の相を選ぶ欄: 性染色体の組・送る欄の名前・組の座位・選び方 */
    public static function fatherPhase(): array
    {
        $group = current(array_filter(array_keys(AgapornisLoci::LINKAGE_GROUPS), [AgapornisLoci::class, 'isSexLinkedGroup'])); $cfg = AgapornisLoci::LINKAGE_GROUPS[$group];
        return ['group' => $group, 'sex' => AgapornisLoci::placeSex()['sire'], 'field' => 'f_' . $cfg['phase'], 'loci' => $cfg['loci'], 'choices' => AgapornisLoci::PHASES];
    }

    public static function constants(bool $ja): array
    {
        return [
            'COLOR_LABELS' => AgapornisLoci::labels($ja),
            'COLOR_MASTER' => self::only(AgapornisLoci::colours(), ['ja', 'en', 'eye']),
            'GENERATION_NAMES' => self::GENERATION_NAMES,
            'LABEL_TO_KEY' => AgapornisLoci::labelToKey(),
            'ALBS_ELSEWHERE' => AgapornisLoci::namesAlbsUsesElsewhere(),
            'LOCI_MASTER' => self::only(AgapornisLoci::LOCI, ['name']),
            'PEDIGREE_DATA' => GenotypeEstimator::pedigreeData(),   // 血統書用（学術表記・記号の名前）
            'GENOTYPE_DATA' => self::genotypes(),   // JS は genodata.js 経由で引く
            'ANCESTOR_NAMES' => self::ancestorNames(),
            'PARENT_MODES' => GeneticsCalculator::PARENT_MODES,
            'FATHER_PHASE' => self::fatherPhase(),
        ];
    }
}

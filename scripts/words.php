<?php
/** 検査が使う遺伝の語（正本 genetics.php から読む）。呼ぶ側が genetics.php を読み込んでおく */
function lociAndAlleles(): array   // 座位とアレルの名前の全部（記号のアレルも含む）
{
    $words = array_keys(AgapornisLoci::LOCI);
    foreach (AgapornisLoci::LOCI as $locus) foreach ($locus['alleles'] as $allele => $_) $words[] = (string)$allele;
    return $words;
}
/** そのうち、名前として書けるもの（+ などの記号を除く） */
function namedWords(): array { return array_values(preg_grep('/^[A-Za-z]\w*$/', lociAndAlleles())); }
/** 健康の評価が返す理由の符号の全部（評価の式 $items[] = ['rule' => …] から拾う。f_ は近交係数の区切りごと） */
function healthCodes(): array
{
    preg_match_all('/\$items\[\] = [^\n]*/', file_get_contents(dirname(__DIR__) . '/genetics.php'), $x);
    preg_match_all('/\'rule\' => [\'"]([a-z_]+)/', implode("\n", $x[0]), $x); $out = [];
    foreach (array_unique($x[1]) as $code) array_push($out, ...($code === 'f_' ? array_map(fn($level) => $code . $level, array_keys(AgapornisLoci::HEALTH_RULES['inbreeding'])) : [$code]));
    return $out;
}

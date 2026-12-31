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

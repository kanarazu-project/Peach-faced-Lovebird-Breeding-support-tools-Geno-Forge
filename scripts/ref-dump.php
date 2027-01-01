<?php
/**
 * 独立検算（scripts/ref-check）のための出力係。遺伝の計算はしない。
 * 標準入力の JSON（交配の入力・家系図・配偶子の入力）を本番の計算（genetics.php）へそのまま渡し、結果を JSON で返す。
 * 検算の式は scripts/ref-check（Python）にだけあり、genetics.php の関数を使わない。
 */
require_once __DIR__ . '/../genetics.php';
// 本番の計算が PHP の警告・注意を出したら、結果を返さずに失敗する（ref-check が NG にする）。警告つきの結果を「一致」と数えない
set_error_handler(function (int $no, string $msg, string $file, int $line) {
    if (!(error_reporting() & $no)) return false;
    fwrite(STDERR, "PHP warning in " . basename($file) . ":{$line}: {$msg}\n");
    exit(1);
});
$req = json_decode(stream_get_contents(STDIN), true);
$out = [];

// 語彙（座位・アレルの名前、入力欄の名前、連鎖群の並び、組換え率）。規則ではなく名前の表
$data = AgapornisLoci::genotypeData();
$out['vocab'] = [
    'loci' => array_combine(array_keys($data['loci']), array_map(fn($l, $k) => ['wild' => AgapornisLoci::wildAllele($k), 'sexLinked' => $l['sexLinked'],
        'alleles' => array_values(array_unique(array_merge(...array_values(array_map(fn($g) => $g['alleles'], $l['genotypes'])))))], $data['loci'], array_keys($data['loci']))),
    'groups' => array_map(fn($g) => $g['loci'], AgapornisLoci::LINKAGE_GROUPS),
    'rates' => AgapornisLoci::RECOMBINATION_RATES,
    // 本番が各遺伝子型に当てた見た目（アレルの並び → 表現型の形。野生型と同じ見た目は null）
    'looks' => array_map(fn($l) => array_values(array_map(fn($g) => [$g['alleles'], $g['phenoForm']], $l['genotypes'])), $data['loci']),
];

$calc = new GeneticsCalculator();
foreach ($req['crosses'] ?? [] as $id => $input) {
    $r = $calc->calculateOffspring($input + ['no_filter' => 1]);
    $out['crosses'][$id] = [
        'errors' => array_column($r['errors'] ?? [], 'code'),
        'assumptions' => array_column($r['assumptions'] ?? [], 'code'),
        'genotype' => array_map(fn($g) => [$g['sex'], $g['genotype'], $g['probability']], $r['genotype'] ?? []),
        'phenotype' => array_map(fn($p) => [$p['sex'], $p['colorKey'], $p['probability']], $r['phenotype'] ?? []),
        'names' => array_map(fn($p) => [$p['sex'], $p['colorKey'] . '|' . preg_replace('/ \((?:no Dark; )?ALBS: .*\)$/', '', $p['name']['en']), $p['probability']], $r['phenotype'] ?? []),
    ];
}
// 画面と CSV の羽色の表と、省く基準（省くかどうかの判定を照合するため）
foreach ($req['cuts'] ?? [] as $id => $input) {
    $r = $calc->calculateOffspring($input + ['offspring_records' => 1]);
    $out['cuts'][$id] = [
        'threshold' => isset($r['omitted']) ? (new ReflectionClassConstant('GeneticsCalculator', 'LIST_THRESHOLD'))->getValue() : null,
        // 羽色の表: 画面と同じもの（記録の下書きつき）と、CSV と同じ全部のもの
        'colours' => array_map(fn($p) => [$p['sex'], $p['colorKey'], $p['probability']], $r['phenotype'] ?? []),
        'coloursOmitted' => $r['omitted']['phenotypeProbability'] ?? null,
        'coloursAll' => array_map(fn($p) => [$p['sex'], $p['colorKey'], $p['probability']], $calc->calculateOffspring($input + ['phenotype_only' => 1])['phenotype'] ?? []),
    ];
}
// 画面と同じ計算: 羽色の表の和と、省いた分の申告だけを返す
foreach ($req['defaults'] ?? [] as $id => $input) {
    $r = $calc->calculateOffspring($input + ['offspring_records' => 1]);
    $out['defaults'][$id] = [
        'phenotypeSum' => array_sum(array_column($r['phenotype'] ?? [], 'probability')),
        'coloursOmitted' => $r['omitted']['phenotypeProbability'] ?? null,
    ];
}
foreach ($req['gametes'] ?? [] as $id => $g) {
    // PHP 7.4 でも読めるよう match 式を使わない（README の要件。規則表 php74-no-match）。知らない種類は例外（match と同じ）
    switch ($g['kind']) {
        case 'Zmale': case 'A1': $out['gametes'][$id] = GametesGenerator::gametes($g['h1'], $g['h2']); break;
        case 'Zfemale': $out['gametes'][$id] = GametesGenerator::generateZLinkedFemale($g['h1']); break;
        default: throw new InvalidArgumentException('unknown gamete kind: ' . $g['kind']);
    }
}
// 表記の読み方: 座位と文字列 → 本番が読んだアレルの並び（読めなければ null）
foreach ($req['parse'] ?? [] as $id => [$locus, $text]) $out['parse'][$id] = AgapornisLoci::splitGenotype($locus, $text);
foreach ($req['families'] ?? [] as $id => $f) {
    $r = (new FamilyEstimatorV3())->estimate($f['map'], $f['target']);
    foreach ($r['loci'] as $l) {
        if ($l['locusKey'] === $f['locus']) {
            $out['families'][$id] = ['candidates' => array_column($l['candidates'], 'exactPercent', 'genotype'), 'inconsistent' => !empty($l['inconsistent']),
                'jointTop' => $r['confidence']['jointTop'] ?? null, 'allLoci' => $r['confidence']['allLoci'] ?? null, 'tops' => array_column($r['loci'], 'topPercent', 'locusKey')];
        }
    }
}
// 色の名前: 座位 → 表記 の遺伝子型 → 本番の色キー（定義に無ければ null）。表記は語彙の表で正規の形にそろえるだけ
foreach ($req['colours'] ?? [] as $id => $g) {
    $canon = [];
    foreach ($g as $l => $text) $canon[$l] = $data['loci'][$l]['genotypes'][$text]['canonical'] ?? null;
    $out['colours'][$id] = in_array(null, $canon, true) ? null : AgapornisLoci::findColorKey($canon);
}
// 連鎖の相の推定: 家族の個体の一覧と、求める個体の番号 → 組ごとの並べ方の事後確率
// 見た目からの推定（GenotypeEstimator）: 座位ごとに [座位, アレル, 確度の段階, 見た目が同じ候補のアレル]。遺伝子型の文字列は本番の読み方でアレルに分ける
$est = new GenotypeEstimator();
foreach ($req['estimates'] ?? [] as $id => [$sex, $colour, $darkness]) {
    $r = $est->estimate($sex, $colour, $darkness, false);
    $out['estimates'][$id] = isset($r['error']) ? null : array_map(fn($l) => [$l['locusKey'], AgapornisLoci::splitGenotype($l['locusKey'], $l['genotype']),
        $l['standing'], array_map(fn($g) => AgapornisLoci::splitGenotype($l['locusKey'], $g), $l['alternatives'])], $r['loci']);
}
foreach ($req['phases'] ?? [] as $id => $c) {
    $out['phases'][$id] = (new KinPhases($c['birds']))->posterior($c['id']);
}
// 登録の個体からの繁殖計画: 個体の一覧と目標 → 計画の答え（そのまま）と、目標の色の定義（座位 → 表記。名前の表）と、雄 × 雌の全部の組の評価（近交係数・認めるか・注意の段）
foreach ($req['plans'] ?? [] as $id => $c) {
    $byId = array_column($c['birds'], null, 'id'); $eval = new PairEvaluator($c['birds']); $pairs = [];
    foreach ($c['birds'] as $m) foreach ($c['birds'] as $f) if ($m['sex'] === 'male' && $f['sex'] === 'female') {
        $e = $eval->evaluate($m, $f, true);
        $pairs[$m['id'] . ' ' . $f['id']] = ['f' => $e['f'], 'canBreed' => $e['health']['canBreed'], 'risk' => $e['health']['riskLevel'], 'stop' => $e['validation']['stop']];
    }
    $out['plans'][$id] = ['plan' => (new BreedingPlan($c['birds'], $c['target']))->make(), 'target' => $data['byColor'][$c['target']], 'pairs' => $pairs];
}
if (!empty($req['paths'])) {
    // 候補の鎖の全部は、画面に出さない。検算だけが、内部の計算を直に呼ぶ
    $pf = new PathFinder(); $inner = function (string $name, ...$a) use ($pf) { $m = new ReflectionMethod($pf, $name); $m->setAccessible(true); return $m->invoke($pf, ...$a); };
    foreach (AgapornisLoci::colours() as $key => $def) {
        if (!($genes = $inner('chained', $def['genotype'], (string)$key))) continue;
        $e = $inner('evaluateChains', $genes, (string)$key);
        $out['paths'][$key] = ['target' => $def['genotype'], 'chains' => array_values(array_filter([$e['legacy'], $e['best']])),
            'best' => $e['best'] === null ? null : ($e['best']['final']['total'] ?? null)];
    }
}
echo json_encode($out);

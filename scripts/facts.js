// 検査だけが使う、正本の表（genetics.php の AgapornisLoci::genotypeData の全部）の引き方。
// 画面には、画面が読む欄しか渡らない（PageData::constants）。検査が組み立てる個体は、画面の部品でなくこの表から作る。
// js-check・browser-test・ui-fuzz が使う。画面の中では、同じ関数を文字列にして window.Facts に置く
const { execFileSync } = require('child_process');
function makeFacts(data) {
  const info = (l, g) => data.loci[l]?.genotypes[g] || null;
  const facts = {
    data,
    alleles: (l, g) => info(l, g)?.alleles || null,
    mutants: (l, g) => info(l, g)?.mutant || [],
    canonical: (l, g) => info(l, g)?.canonical ?? g,
    isWild: (l, g) => !g || !!info(l, g)?.wild,
    isExpressed: (l, g) => !!info(l, g)?.expressed,
    wildGenotype: (l, sex = 'male') => data.loci[l].wild[sex],
    colorGenotype: (colour, sex = 'male') => data.byColor[colour]?.[sex] || null,
    // 羽色の一覧どおりの個体の、全座位を確かめた記録（「不明」の一覧が空）
    recordOf: (colour, sex = 'male') => ({ ...Object.fromEntries(Object.keys(data.loci).map(l => [l, facts.wildGenotype(l, sex)])), ...facts.colorGenotype(colour, sex), [data.recordUnknownLoci]: [] }),
    linkageGroupOf: l => Object.keys(data.linkageGroups).find(g => data.linkageGroups[g].includes(l)) || null,
    // 変異アレル（g の1つ目）を1つだけ持つオスの遺伝子型
    carrier: (l, g) => (Object.values(data.loci[l].genotypes).find(x => x.dose === 1 && x.alleles.length === 2 && x.mutant[0] === facts.mutants(l, g)[0]) || {}).canonical ?? null,
  };
  return facts;
}
const table = () => JSON.parse(execFileSync('php', ['-r', 'require $argv[1]; echo json_encode(AgapornisLoci::genotypeData());', `${__dirname}/../genetics.php`], { maxBuffer: 1 << 26 }));
module.exports = { facts: () => makeFacts(table()), inPage: () => `window.Facts = (${makeFacts})(${JSON.stringify(table())});` };

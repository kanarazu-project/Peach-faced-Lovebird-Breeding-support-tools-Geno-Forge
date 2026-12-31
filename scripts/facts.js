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
const table = () => JSON.parse(execFileSync('php', ['-r', 'require $argv[1]; echo json_encode(AgapornisLoci::genotypeData() + ["health" => AgapornisLoci::healthRules(), "recordUnknownLoci" => AgapornisLoci::RECORD_UNKNOWN_LOCI, "linkageGroups" => array_map(fn($g) => $g["loci"], AgapornisLoci::LINKAGE_GROUPS), "colourLookalikes" => array_filter(array_map(fn($c) => AgapornisLoci::violetLookalike(["baseColor" => (string)$c]), array_combine($k = array_keys(AgapornisLoci::colours()), $k))), "recordPhaseWeights" => AgapornisLoci::RECORD_PHASE_WEIGHTS]);', `${__dirname}/../genetics.php`], { maxBuffer: 1 << 26 }));
/** 部品の内側（_ で始まる名前）を、検査が読む・差し替える口。検査は、内側の名前をここでだけ触る。名前が変わっていれば、黙って空を返さずに落とす */
function inner(part, name, ...put) {
  if (!(name in part)) throw new Error('部品に無い名前: ' + name);
  const now = part[name];
  if (put.length) part[name] = put[0];
  return typeof now === 'function' && !put.length ? now.bind(part) : now;
}
/** 種の決まった乱数（0 以上 1 未満） */
const mulberry32 = a => () => { a = (a + 0x6D2B79F5) >>> 0; let t = a; t = Math.imul(t ^ (t >>> 15), t | 1); t ^= t + Math.imul(t ^ (t >>> 7), t | 61); return ((t ^ (t >>> 14)) >>> 0) / 4294967296; };
/** 書体は外部のサーバーから読む。返事が来ないと、どのページも「開いた」にならないので、ここで答える（2026-12-29 の CI は、これと同じ形で5分待って落ちた） */
function noFonts(target) { return target.route('https://fonts.googleapis.com/**', r => r.fulfill({ contentType: 'text/css', body: '' })); }
/** 件数の固定（.claude/pins.tsv）と合わなければ、その理由。合えば null（Python の側は shared.pin_message） */
const pinMessage = (key, actual) => { const r = require('child_process').spawnSync(__dirname + '/pins', [key, String(actual)], { encoding: 'utf8' }); return r.status === 0 ? null : r.stdout.trim() || 'scripts/pins が動かない'; };
/** ブラウザを開く: どの窓も、書体のサーバーを待たず、検査の道具（正本の引き方と more）を持つ */
async function openBrowser(more = '') {
  const browser = await require('playwright').chromium.launch(), make = browser.newContext.bind(browser), tools = inPage() + more;
  browser.newContext = async o => { const c = await make(o); await c.addInitScript(tools); await noFonts(c); return c; };
  browser.newPage = async o => (await browser.newContext(o)).newPage();
  return browser;
}
const inPage = () => `window.Facts = (${makeFacts})(${JSON.stringify(table())}); window.inner = ${inner}; window.mulberry32 = ${mulberry32};`;
module.exports = { pinMessage, inner, mulberry32, openBrowser, facts: () => makeFacts(table()) };

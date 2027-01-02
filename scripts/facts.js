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
/** 画面の知らせ（トースト）を、出しながら window[name] に控える（呼び直すと、控えは空から） */
function hearToasts(name) {
  window[name] = []; const show = window.showToast; if (show.heardAs?.includes(name)) return;   // 二重に控えない
  window.showToast = Object.assign((...a) => { window[name].push(a[0]); return show(...a); }, { heardAs: [...show.heardAs || [], name] });
}
/** 家系図の読み込みの窓で、この内容のファイルを選ぶ */
function chooseFamilyFile(map) {
  const files = new DataTransfer(); files.items.add(new File([JSON.stringify(map)], 'f.json')); document.getElementById('familyImportFile').files = files.files;
}
/** 家系図の位置 k に手で書く個体（v: 名前など）。聞かれたこと全部に「同じ鳥」と答える利用者の形: もうある手で書いた祖先か、この図のほかの手で書いた欄（同じ性別）と名前が同じなら、その番号。無ければ、新しい番号。子の欄と、名前もコードも無い欄は、番号を持たない */
function handBox(k, v) {
  const b = BirdDB.placed({ sex: GenoData.sexAt(k) || 'male', ...v });
  if (GenoData.childIndex(k) !== null || !BirdDB.handNameOf(b)) return b;
  const kin = BirdDB.handNamesakes(k, b)[0], other = GenoData.ancestors().map(p => p !== k && GenoData.sexAt(p) === GenoData.sexAt(k) && FamilyMap.data[p]).find(x => x && !x.dbId && x.id && BirdDB.alike(x, b));
  return { ...b, id: v.id || kin?.id || other?.id || BirdDB.handId() };
}
/** 相（並べ方）の推定を見る家族を登録して、番号を返す: 父は両方の変異を同じ染色体に持ち、息子は両方の保因（父母の記録から推定できる）。other は、親の記録が無い、息子と同じ遺伝子型（推定できない） */
function phaseFamily(names = { sire: '相の父', dam: '相の母', son: '息子', other: '別' }) {
  const w = sex => ({ ...Object.fromEntries(Object.keys(Facts.data.loci).map(l => [l, Facts.wildGenotype(l, sex)])), [GENOTYPE_DATA.recordUnknownLoci]: [] }), both = Facts.colorGenotype('opaline_cinnamon_green', 'male');
  const sire = BirdDB.addBird({ name: names.sire, sex: 'male', genotype: { ...w('male'), ...both } }), dam = BirdDB.addBird({ name: names.dam, sex: 'female', genotype: w('female') });
  const split = { ...w('male'), cinnamon: Facts.carrier('cinnamon', both.cinnamon), opaline: Facts.carrier('opaline', both.opaline) };
  const son = BirdDB.addBird({ name: names.son, sex: 'male', genotype: split, sire: { id: sire.id, name: names.sire }, dam: { id: dam.id, name: names.dam }, pedigree: { sire: sire.id, dam: dam.id } }), other = BirdDB.addBird({ name: names.other, sex: 'male', genotype: split });
  return { sire: sire.id, dam: dam.id, son: son.id, other: other.id };
}
/** 登録画面の保存を押し、確かめる間に止めた欄が戻る（保存が済んだ・断られた）まで待つ */
async function saveForm() { document.getElementById('birdForm').requestSubmit(); await new Promise(go => setTimeout(go, 50)); while (Latest.now('birdForm').release) await new Promise(go => setTimeout(go, 50)); }
/** 家系図1枚 map の、手で書いた欄（番号が無い）に、handBox と同じ答えで番号を付ける（近い世代から順に。同じ性別の欄の同じ名前は、同じ番号） */
function handMap(map) {
  const out = { ...map }, hand = b => !!b && !b.dbId && !!BirdDB.handNameOf(b), seen = GenoData.ancestors().filter(k => hand(out[k]) && out[k].id).map(k => [k, out[k]]);   // seen: もう番号のある手書きの欄も、同じ名前の相手
  GenoData.ancestors().forEach(k => { const b = out[k]; if (!hand(b) || b.id) return; const kin = BirdDB.handNamesakes(k, b)[0], other = seen.find(([p, x]) => GenoData.sexAt(p) === GenoData.sexAt(k) && BirdDB.alike(x, b)); out[k] = { ...b, id: kin?.id || other?.[1].id || BirdDB.handId() }; seen.push([k, out[k]]); });
  return out;
}
/** 取り込みで、同じ名前の祖先が同じ鳥かを聞かれたら、どれにも「同じ鳥」と答える利用者（画面の importBirdDB と同じ、2度がけ）。B は、その画面の BirdDB */
async function readAll(B, text) { const r = await B.importJSON(text); return r.ask ? B.importJSON(text, 'merge', {}, { file: true, hands: true }) : r; }
/** 登録する個体の、祖先の欄の文字に、聞かれたこと全部に「同じ鳥」と答えたときの答え（picks）を付ける: もうある手書きの祖先と同じ名前は、その祖先。同じ個体の2か所の同じ名前は、同じ1羽 */
function sameBirds(bird) {
  const ask = BirdDB.tryPedigree(null, bird.pedigree || {}, {}).ask, picks = {};
  ask.hands.forEach(x => { picks[x.field] = x.kin[0].id; });
  ask.twice.forEach(g => { const open = g.fields.filter(f => !(f in picks)); if (open.length > 1) open.forEach(f => { picks[f] = BirdDB.PICK_NEW + open[0]; }); });
  return { ...bird, picks };
}
/** 記録に無い座位を、確かめた野生型として全部そろえた個体で、登録を作り直す: [名前, 性別, 変異の座位, ほかの欄] の一覧。同じ名前で書いた祖先は、同じ鳥 */
function registerFull(list) {
  clearBirds();
  list.forEach(([name, sex, g, more = {}]) => BirdDB.addBird({ name, sex, ...sameBirds(more), genotype: { ...Object.fromEntries(Object.keys(Facts.data.loci).map(l => [l, Facts.wildGenotype(l, sex)])), [Facts.data.recordUnknownLoci]: [], ...g } }));
}
/** 登録の個体を、家系図の位置に置いて描く: { 位置: 番号 } */
function placeBirds(at) {
  for (const [place, id] of Object.entries(at)) FamilyMap.data[place] = BirdDB.mapBird(BirdDB.getBird(id));
  FamilyMap.renderUI();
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
const inPage = () => `window.Facts = (${makeFacts})(${JSON.stringify(table())}); window.inner = ${inner}; window.mulberry32 = ${mulberry32}; window.hearToasts = ${hearToasts}; window.chooseFamilyFile = ${chooseFamilyFile}; window.sameBirds = ${sameBirds}; window.readAll = ${readAll}; window.handBox = ${handBox}; window.handMap = ${handMap}; window.saveForm = ${saveForm}; window.phaseFamily = ${phaseFamily}; window.registerFull = ${registerFull}; window.placeBirds = ${placeBirds};`;
/** ブラウザの代わりの土台（node）で、家系図と画面の入口を除く画面の JS を読み込む。保存は、この土台の中だけ */
function standIn(consts, root) {
  const mem = () => { const m = new Map(); return { getItem: k => m.has(k) ? m.get(k) : null, setItem: (k, v) => { m.set(k, String(v)); }, removeItem: k => { m.delete(k); } }; }, vm = require('vm');
  const page = { ...consts, LANG: 'ja', location: { search: '', href: '' }, document: { readyState: 'complete', getElementById: () => null, querySelector: () => null, querySelectorAll: () => [], addEventListener() {} },
    console: { log() {}, warn() {}, error() {} }, URLSearchParams, localStorage: mem(), sessionStorage: mem(), setTimeout, clearTimeout, addEventListener() {} };
  page.window = page; vm.createContext(page);
  for (const f of consts.PAGE_SCRIPTS.filter(f => !['family.js', 'app.js'].includes(f))) vm.runInContext(require('fs').readFileSync(`${root}/${f}`, 'utf8'), page);
  return page;
}
/** 血縁の行列に1羽足す（最初の個体から順に。up は父母の番号 [父, 母]、始祖は null）: A[i][j] は2羽の血縁の強さ、A[i][i] - 1 は近交係数 */
function kinRow(A, up) {
  const i = A.length; A.push([]);
  for (let j = 0; j < i; j++) A[i][j] = A[j][i] = up ? (A[j][up[0]] + A[j][up[1]]) / 2 : 0;
  A[i][i] = 1 + (up ? A[up[0]][up[1]] / 2 : 0);
}
/** 乱数検査の落ちた種の知らせ（種ごとに、違いの最初の3つと、そこまでの操作の終わり）。落ちた数を返す */
function badSeeds(name, results, last) {
  const bad = results.filter(r => r.errs.length);
  bad.forEach(r => console.log(`NG   ui-fuzz: ${name} ${r.seed}: ${r.errs.slice(0, 3).join(' / ')}\n       操作: ${r.log.slice(-last).join(' → ')}`));
  return bad;
}
module.exports = { pinMessage, inner, mulberry32, standIn, kinRow, badSeeds, readAll, openBrowser, facts: () => makeFacts(table()) };

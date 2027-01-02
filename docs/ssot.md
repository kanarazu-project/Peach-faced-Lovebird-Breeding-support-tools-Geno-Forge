# SSOT（Single Source of Truth）— Geno-Forge

遺伝の事実と判定規則の正本は `genetics.php` だけに置く。遺伝子型の記述先も `genetics.php` だけである。
JS は `page_data.php` が渡した定数を表として引くだけにし、PHP の他のファイルは `AgapornisLoci` などの関数を呼ぶ。
原則の初出は README.md「File Structure and SSOT」。この文書はその詳細と、守らせる仕組みの一覧である。

## 1. 正本と注入の経路

`genetics.php` に、遺伝のクラスをすべて（14 個）まとめて置くのは、SSOT の厳格な仕様である（利用者の決定、2026-12-22）。行数やクラスの数を理由に、ファイルを分ける提案・分割をするな。
同じファイルの中でも、同じ対応表を2つ書くな（例: 入力欄の名前は、座位名に `f_`・`m_`・`geno_` を付けたもの。対応表を別に持たない）。
クラスどうしの使い方は一方向にせよ。土台の `AgapornisLoci` はほかのクラスを使わず、使うクラスをたどって自分に戻る輪を作るな（以前は、土台が表を作る途中で `PathFinder` を呼び、`PathFinder` がその表を使えないために、紛れる色の判定が2つあった）。守られているかは php-test「Dependencies between the classes go one way」が確かめる。

```
genetics.php（正本）
  AgapornisLoci        LOCI / colours()（COLOUR_SERIES・COLOR_NAME_PARTS・COLOUR_COMBINATIONS から作る）/ ALBS_PEACHFACED_CLASSES（albsClass）/ genotypeOptions() /
                       LINKAGE_GROUPS / RECOMBINATION_RATES / independentLoci() / hiddenByIno() / lociHiddenByIno() /
                       splitGenotype() / wildAllele() / resolveDarkGenotype() / phenotypeConflicts() /
                       canonicalGenotypes() / canonicalGenotype() / wildGenotype() / genotypeData() /
                       INHERITANCE（遺伝の型 AR・AD・AID → 優性・不完全優性）/ worldWord()（国際名と記号）
  GametesGenerator     配偶子と組換え、子の鍵の形
  GeneticsCalculator   計算の画面で相を選べる組（cisTransOpen()）・子の確率・座位ごとの交配表（crossTable()）・連鎖する組の交配表（linkedCrossTable()）。繁殖計画が引く
  FamilyEstimatorV3    家系推定
  FamilyLines          記録から、誰の親が誰かを決める（近交係数も相の推定も、ここで同じ親をたどる。座位の値の候補も、親子の記録からここで絞る。血統の輪は、つながった家族ごとに別々に解く。試す回数には上限があり、超えたら3羽ずつの絞り込みの答えのまま返す。ありうる値は落とさない）
  KinPhases            親子の記録から相を求める（使うたび。記録には書かない）
  GenotypeEstimator    表現型からの推定・確信度・pedigreeData()
  PathFinder           目標までの経路・その手順の世代数・系統の助言（LINEAGE_ADVICE。計画の答えの advice も）
  PairEvaluator / BreedingPlan  近交係数・交配の可否・健康の規則／繁殖計画
  BirdForm / BirdRecord         登録の記録と相・家系図の入力／保存した記録の読み・取り込み
  Api                  infer.php が受ける問いと答えの形
  PageData             JS と検査に渡す定数の一覧（constants()。どの表を渡すかは、ここだけが決める）
      │
      └─ page_data.php（PageData::constants() と、辞書・版・CSV の言葉）→ index.php（1つずつ const X にする）→ JS 定数 → genodata.js（引き出し）→ *.js
```

画面へ渡すのは、画面の部品が読む表と欄だけ。読まれない表・欄は `scripts/js-check` が、この表と実物の食い違いは `scripts/doc-check` が不合格にする。

| JS 定数 | 正本 |
|---|---|
| COLOR_MASTER | AgapornisLoci::colours() の、名前（ja・en）と眼の色 |
| COLOR_LABELS | AgapornisLoci の各メソッド・定数 |
| LOCI_MASTER | AgapornisLoci::LOCI の座位の順と、座位の名前 |
| PEDIGREE_DATA | GenotypeEstimator::pedigreeData()（学術表記・記号の名前） |
| PARENT_MODES | GeneticsCalculator::PARENT_MODES（配合の親の入力方法と、送る値） |
| PARENT_MODE | GeneticsCalculator::PARENT_MODE（親の入力元を書く欄の名前） |
| PARENT_RECORD | GeneticsCalculator::PARENT_RECORD（登録から選んだ親の、番号・遺伝子型・羽色の欄の名前） |
| PARENT_REGISTER | GeneticsCalculator::PARENT_REGISTER（配合の親を選んだ登録がデモか自分のものか、の欄の名前） |
| PAIR_PHASE | GeneticsCalculator::PAIR_PHASE（登録から選んだ父母の、並べ方の組の重みを書く欄の名前。値は phases の答えの pair をそのまま入れる） |
| FATHER_PHASE | PageData::fatherPhase()（父の相を選ぶ欄の名前・連鎖の組・座位・選び方。LINKAGE_GROUPS と PHASES から作る） |
| INPUT_LOOK | GeneticsCalculator::INPUT_LOOK（羽色・濃さの入力の欄の名前） |
| TOASTS | PageData::TOASTS（消える知らせの種類 → 読み上げの役） |
| BOXES | page_data.php の boxes()（知らせの箱のひな形。PHP も JS も filledBox で中身を入れる） |
| GENOTYPE_DATA | PageData::genotypes()（下の欄。どの欄を渡すかは、ここだけが決める） |
| ANCESTOR_NAMES | page_data.php の ancestorLabels()（祖先の位置 → 名前。辞書の鍵は PageData::ancestorNames） |
| GENERATION_NAMES | PageData（世代の呼び名の、辞書の鍵） |
| PARENT_SIDES | AgapornisLoci::PARENT_SIDES の鍵（配合の親の側） |
| LANG / T | getLang()・getLangDict()（画面の言語と、その辞書） |
| APP_NAME / APP_ICON / APP_VERSION / CALC_SECONDS | version.php の定数 |
| APP_BUILD | appBuild()（version.php。いま動いているファイルの版） |
| ASKED | PageData::asked（URL の条件を、正本の書き方にそろえたもの）。JS では PAGE_QUERY で引く |
| CSV_WORDS | csvWords()（page_data.php。CSV の欄と読める言葉） |
| NOTATION_HTML / LIMITS_HTML | renderNotation()・renderInbreedingLimitSection()（page_data.php。表記の説明・上限の一覧の HTML） |
| NONE | PageData::NONE（値の無い欄の書き方） |
| MARKS | PageData::MARKS（画面の印） |
| TABS | PageData::TABS（画面の一覧と、その印）。JS では genodata.js の tabName で引く |

選択肢の HTML も、注入の1つ。遺伝子型の欄は index.php の genotypeFields（AgapornisLoci::genotypeOptions()）、羽色の一覧は colourOptions（groupedByCategory()）、性別は sexOptions が作る。JS は、遺伝子型の欄をひな形（`<template>`）から写し、登録から作る選択肢だけを fillOptions で足す。

`GENOTYPE_DATA` の欄（JS は `genodata.js` の `GenoData` から引く）:

| 欄 | 中身 |
|---|---|
| parents | 親の位置（父・母。AgapornisLoci::PARENTS）。`GenoData.parents` が引く |
| nameLanguages | 羽色名を読む言語の順（AgapornisLoci::NAME_LANGUAGES。GenoData.namesIn が回す） |
| percentSign | 割合の印（AgapornisLoci::PERCENT_SIGN。付けるのは withSign） |
| ancestors | 祖先の位置（AgapornisLoci::ancestorPlaces） |
| darknessByDark / darknessLocus / darknessWords | ダーク因子の遺伝子型 → 濃さの言葉、濃さを決める座位、濃さの書き方 → 濃さの言葉 |
| health | 重さの段階（severities）と、系統の名前・上限を越えたときの重さ（lineages）、血縁の近さの段に当たる続柄（kin）。規則の数と判定は PHP（PairEvaluator） |
| recordUnknownLoci | 記録の「不明」の座位の一覧の鍵 |
| childPlace | 家系図の子の位置の名前の頭（うしろは並びの番号）。`GenoData.childPlace`・`childIndex` が引く |
| fDigits | 近交係数の表示の桁（AgapornisLoci::F_DIGITS）。`GenoData.percentF` が引く |
| fSpare | 近交係数を、切り捨てる前に余分に求める桁（AgapornisLoci::F_SPARE）。`GenoData.percentF` が引く |
| briefChars | 知らせに出す、使わなかった値の長さ（字）。birds.js の `brief` が引く |
| placeSex | 親の位置（血統欄の鍵 sire・dam と、配合計算の欄の頭 f・m）→ 性別。`GenoData.sexAt`・`sideOf` が引く |
| sexMarks | 性別 → 記号（♂・♀）。性別の一覧でもある。`GenoData.sexes`・`isSexed`・`sexMark`・`otherSex` が引く |
| unsaid | 性別・濃さ・相の欄の「言っていない」の値（AgapornisLoci::UNSAID） |
| lookFields | 記録の observed に残す欄（AgapornisLoci::LOOK_FIELDS）。ほかの欄は、取り込みが使わずに知らせる |
| ofSex | 性別 → 伴性の座位の書き方を、その性別の書き方にする表（AgapornisLoci::sexForms。成り立たなければ null）。`GenoData.ofSex` が引く |
| zKinds | 伴性の座位の値の種類（Z が1本・2本・2本でなければ書けない） |
| sexesByZ | 値の種類の組 → ありうる性別（AgapornisLoci::sexesOf と同じ表） |
| joins | 座位の名前をつなぐ印（AgapornisLoci::JOINS） |
| maxOffspring / maxMapBirds / maxInbreedingGen / awayStatuses | 子の数の上限・家系図1枚に入る個体の数（親子の照合で1度に聞ける組の数）・近親の世代数の上限・居ない個体の状態 |

`AgapornisLoci::genotypeData()` のほかの欄（色の定義の遺伝子型・色の署名・色名の部品・優性やアレルの数など）は、PHP の計算と検査（`scripts/facts.js`）だけが引く。画面には、答え（羽色・相・血縁・健康・計画）を infer.php が返す。

### 画面と記録の状態

SSOT は、遺伝の事実だけでなく、画面と記録の状態にも当てる。状態ごとに持ち主を1つ決め、ほかの所は持ち主に聞く。写しを持って、あとから合わせる作りにするな。遺伝でない判定も同じ: 個体を計画や一覧に出すか（いまは `BirdDB.isAway`）と、記録から求める値（月齢など）は、birds.js に関数を1つ置き、画面はその答えを使う。

この表は、状態の持ち主だけを挙げる。書き方・文言・見た目・区切り・位置の名前・箱の形など、「どの関数を通すか」の一覧は `.claude/ssot-doors.tsv` が正本で、ここへ写すな（表の「直し方」の列に、通す入口が書いてある）。

| 状態 | 持ち主（正本） | 使う側 |
|---|---|---|
| モード（デモ・自分の登録） | `BirdDB._currentMode`（変えるのは `BirdDB.setMode` だけ） | `BirdDB.getMode()`。モードごとの作業を持つ画面は `BirdDB.on('leave', …)`・`BirdDB.on('enter', …)` で、替わる前後に呼ばれる |
| 個体の記録 | `BirdDB` の保存データ | `getBird`・`getAllBirds`。変わった知らせは `BirdDB.onChange` で受ける |
| 祖先と親子のつながり | どの鳥も1羽に1つの記録で、番号は作ったときに付ける（手で書いた祖先の番号も、書いた文字ではない。名前を直しても同じ番号）。同じ鳥とまとめた記録の前の番号は `joined` がまとめた先を持ち、`BirdDB.idNow` がたどる。登録画面で祖先の欄に文字だけで書いた鳥は、答え（`picks`: もうある記録の番号・同じ1羽の印）が無ければ、同じ名前の祖先が居ても新しい1羽で、聞く相手は `BirdDB.tryPedigree` の `ask` が挙げる（文字から同じ鳥と決めない）。取り込むファイルの手で書いた祖先は、番号で見分ける（書き出したあとで名前を直した・コードを覚えた記録も、同じ番号なら同じ1羽。控えの名前が勝つのは、置き換える個体がその名前で呼ぶときだけ）。ファイルの文字だけで書いた祖先（番号が無い）は、`BirdDB.importJSON` が、読む前に聞くもの（`ask`: ファイルの中の同じ文字・もうある手で書いた祖先と同じ名前）を返し、答え（`names`）が `_namePicks` で `picks` になる（聞く相手を挙げる決まりは `_namesakes` だけ。書かれた祖先が番号か文字かの読み方は `_said` だけ）。家系図に手で書いた欄も、書いたときに番号（`id`）を持つ: 同じ名前の手書きの祖先（`BirdDB.handNamesakes`）・この図のほかの手書きの欄（`BirdDB.alike`）と同じ鳥かを `FamilyMap._whichHand` が聞き、同じ鳥と答えたらその番号、答えなければ新しい番号（`BirdDB.handId`）。欄がどの記録かは、番号だけで決まる（`BirdDB.recordAt`。文字からは決めない）。名前を直した・つないだ祖先の前の名前は `formerly`（番号の無いファイルの読み直しだけが使う。控えのファイルには出さない）。登録した個体は `birds`、登録していない祖先（手で書いた祖先・登録から消した個体・名前の分からない中間の祖先）は `kin`。どちらも、持つのは父母の番号だけ。書く入口は `BirdDB._write`、2つの記録を同じ鳥としてまとめる入口は `BirdDB._join` だけ | 祖父母より上と、父母の名前は、`getBird`・`getAllBirds`・`leftBirds` が、読むたびに父母をたどって付ける（`BirdDB._resolved`・`_lineOf`）。登録画面の下見は `BirdDB.tryPedigree` |
| 記録が変わった印（`updatedAt`） | `BirdDB._stamp`。中身が変わった個体に、どの道の保存でも付ける | 家系図・計算の結果・登録画面が、記録が変わったかを見る |
| 名前を付けて保存した家系図（`familyMaps`） | `BirdDB.savedFamilyMaps` と `BirdDB.storeFamilyMaps`（読み書きはここだけ） | 家系図の保存・読み込み、控えの書き出し・取り込み |
| ダーク因子の申告（1因子・2因子・なし） | 記録の遺伝子型の `dark`（書いた値か「不明」）だけ。ファイルの記録がダークを「不明」と書き、濃さも書いていれば、濃さの申告を採る。羽色の記録・家系図の個体は、濃さの欄を持たない | ファイルに書かれた濃さは、取り込むときに `BirdRecord::takeDarkness` がダークの遺伝子型へ移す。記録から見た目を読む所は `GeneticsCalculator::lookOf` |
| 見た目（羽色・濃さ）から言える遺伝子型 | `AgapornisLoci::observedLocus`（`genetics.php`） | 家系推定・見た目からの推定・相の推定・組の評価・血統書（`genotypesOfLook`）。遺伝子型と同じ見た目の個体が持ちうる値は `genotypesAlike`（配合結果の登録の下書き） |
| 記録の値が、確かめた値か | `GeneticsCalculator::unknownLoci`（`genetics.php`。書き込む口は `withLocus`・`listUnknown`） | 交配計算・家系推定・相の推定・計画・血統書・登録画面。「不明」の一覧の座位・値の無い座位・一覧の無い記録の野生型は、確かめた値でない。一覧が有るか無いかを、ほかの場所で聞かない（取り込んだ記録は、必ず一覧を持つ） |
| 性別の分からない個体で、ありうる性別 | `AgapornisLoci::sexesOf`（`genetics.php`。記録からは `GeneticsCalculator::sexesOfRecord`） | 家系推定・相の推定・健康評価・血統書・取り込み・登録画面 |
| 伴性座位の表記の、性別ごとの読み | 座位の表の `bySex`（`AgapornisLoci::ofSex`） | 配合計算・家系推定・推定・繁殖計画・色の表・取り込み |
| 見た目の読み（色の名前・濃さ・眼の色の合い方） | `AgapornisLoci::colourReading`・`darkFromTold`・`eyeRefused` | 登録・取り込み・推定・配合。断り方の符号もここが決める |
| 祖先の位置が何世代前か | `AgapornisLoci::placeDepth`（位置の一覧は `ancestorPlaces`） | 登録画面の欄の並び・家系推定 |
| 血縁の近さの段・計画で認めない血縁の例 | `PairEvaluator::kinFacts`・`kinLevels`・`kinBarred` | 画面の説明・アプリ内 README・辞書の `{…}` |
| 近交係数が拠っている仮定の断り | サーバーの答えの4つの欄（`unrecorded`・`halfRecorded`・`sharedParents`・`ancestorF`）。文は `PairJudge.kinshipNotes` | 配合結果・健康評価・家系図・計画 |
| 名前だけの個体が、登録のどの鳥か | `BirdDB.twinOf` | 登録画面・取り込み・家系図 |
| その親の子の一覧 | `BirdDB.childrenOf` | 相の推定・取り込み |
| 画面の文 | `lang.php` の辞書（JS は `uiText(key)`。正本の数と名前の差し込みは `PageData::fill`） | 全画面。訳が無いときの英文を JS に書かない |
| 説明文の中の数字（組換え率・上限・件数） | `GeneticsCalculator::textFacts`（`genetics.php`） | 辞書の `{RATES}`・`{F_LIMIT}` のような印（`lang.php`・`readme_lang.php`） |
| 祖先の位置 | `AgapornisLoci::ancestorPlaces`（位置をつなぐ・割るのは `placeStep`・`placeSteps`・`upPlace`） | 家系図・血統欄・繁殖計画（`GenoData.ancestors()`） |
| 記録に書かれた座位の遺伝子型の読み方（欄の順番・ハプロタイプ） | `GeneticsCalculator::recordLocusGenotype` と `writtenValue`（`genetics.php`） | 配合計算・家族推定・健康評価・繁殖計画・画面の表示・血統書・ファイルの取り込み |
| 羽色の名前 | 羽色の記録（`observed`）。定義に無い組み合わせは遺伝子型から `BirdRecord::view` が作る。記録の `phenotype` は、取り込んだファイルに書かれていた、作れない名前だけ（`BirdDB._ownName`） | `BirdDB.phenotypeLabel` が、いまの言語で作る |
| 家系図に置いた登録済みの個体 | 登録の記録。家系図が保存するのは番号（`dbId`）と、家系図の中だけで直した欄（`editedHere` がその名前）だけ。直した欄と、登録から消えた個体の最後の中身は、家系図が持ち主 | 開くときは `FamilyMap.opened`、保存するときは `FamilyMap.packed`、描くときと登録が変わったときは `FamilyMap._followRecords`。登録の記録から図の1羽を作るのは `BirdDB.mapBird`、性別の分からない個体に置いた場所の性別を補うのは `BirdDB.seated` だけ。登録から消える・性別が替わる直前に BirdDB が `'leaving'` を知らせ、家系図（`FamilyMap._handOver`）が最後の中身を受け取る |
| 家系図を保存したか | 保存した一覧（`familyMaps`）と、いまの中身の比較（`FamilyMap._isSaved`） | 印は持たない。置き換える前の確認と、別の窓の作りかけを残すかの判断が、これを読む |
| 作業中の家系図 | その窓（`sessionStorage`。`FamilyMap._keepOwn`・`_ownWork`） | モードの往復・読み込み直しは、ここから戻す。`localStorage` の同じ名前の控えは、次に開く窓が続きから始めるためだけのもの |
| 画面ごとの、いちばん新しい問い（待つ間に古くなったか） | `Latest`（genodata.js。`begin`・`now`・`is`・`end`） | 血統書・健康評価・繁殖計画・家系図の取り込み・推論・親子の矛盾、`newest` の種類ごとの問い合わせ、入力の窓で開いている1羽（登録画面 `'birdForm'`・家系図 `'familyInput'`）。画面ごとに旗を作らない（入口の検査 stale-flag が止める）。待ったあとは、`is` で確かめてから画面に書く |
| 窓の印 | 開いている間は `FamilyMap._windowMark`。ページを離れるときに `sessionStorage` の `genoforge_window` へ渡し、次のページが受け取って消す | 作業中の家系図の控えが、別の窓のものかを見る。タブを複製すると新しい印になる |
| 登録画面で選んだ相 | `Latest` の `'birdForm'` の `chosen`（`app.js`。組 → 並べ方、「不明」は null） | 相の欄はここから描き、保存と問い合わせはここから送る。欄から読み戻さない |
| 性別を替えて選べなくなった伴性の値 | 登録画面は `Latest` の `'birdForm'` の `aside`、家系図は `'familyInput'` の `aside`（入れる・戻す規則は `carryBySex` だけ） | どちらの性別でも選べる座位は入れない |
| 出ている計算の条件（親の番号・選び方・相） | サーバーが URL から読みそろえた条件（`PageData::asked` → 注入の `ASKED` → `PAGE_QUERY`。大文字・別名をそろえるのはここだけ） | 結果の見出し・血縁の知らせ・古い結果の印。サーバーが書いた HTML から読み戻さない |
| 親子の記録から求めた親の並べ方 | サーバーの答え（`BirdDB.phases`。登録の版ごと） | 相の欄・計算へ送る記録。隠し欄は、送る直前に `prepareFeasibility` が入れる |
| ブラウザに保存する物の名前と出入口 | `SAVED` と `Disk`（`genodata.js`） | `localStorage`・`sessionStorage` に直に触れない |
| 画面の見た目 | `style.css`（1つの選択子は、同じ条件の中では1か所） | `index.php`・JS に `<style>` を書かない（血統書とアプリ内 README は、単独で開く別の文書なので自分で持つ） |
| 1回の計算の上限 | `CALC_SECONDS`（`version.php`） | サーバーの打ち切り（`serverSetup`）・画面の待ち時間（`fetchApp`） |
| 入力欄の値・画面の開閉 | その欄・窓。読むのは `fieldValue`・`chosenRadio`・`fieldValues`・`isOpen`（`genodata.js`）だけ。例外は、`.claude/ssot-structure.tsv` の screen の行に理由つきで書いたもの | 記録・答え・結果は、画面から読み戻さず、その持ち主から取る |
| 登録した個体を選ぶ欄で、選んである個体 | `picks`（`app.js`。登録ごとに1つ） | 欄はここから描く。替えるのは `pickBird`（窓ごとの控え `SAVED.FORMS` の `picks` へも、ここだけが書く）、送る値は `pickedParent` |
| 計算の結果の条件で選んであった親 | `askedParent`・`askedRegister`（`app.js`） | 結果の見出し・古い結果の印・最初の選択 |
| 配合画面で父に選んだ相 | `fatherPhases`（`app.js`。目印は `fatherKey`: 登録から選んだ父は登録と番号、直接入力は Z の座位の遺伝子型） | ラジオはここから描く。ほかの所から入れるのは `setFatherPhase` だけ |
| 計画の図に並べる親 | 最終の組の子が持つ `from`（サーバーの `finalParents`） | `BreedingPlanner._convertToFamilyMapFormat` |
| 保存してよい欄 | `scripts/ui-fuzz` の `KEPT`（ブラウザに保存する全部の欄の一覧） | 一覧に無い欄が保存されると落ちる。欄を足すときは、ほかの欄から求まらないこと・持ち主が1つであることを確かめてから、一覧に足す |

## 2. JS・他の PHP に置いてよいもの

- 描画、入力の受け取り、表引き、`GenoData` への問い合わせ（`GenoData.colour(キー)`・`GenoData.ancestors()` など）。
- 個体の記録（デモの鳥・サンプル家系）。`ssot-data:begin` 〜 `ssot-data:end` で囲み、表記は正本の選択肢に合わせる。
- テストの入力と期待値（`.claude/ssot-literal.tsv` に載せたファイル）。

遺伝子型の文字列（'++' 'inoW' 'EdEd' など）、どの遺伝子型が表現するか、何が何を隠すか、表記の読み替え、率の数字は、
JS にも他の PHP にも書かない。結果は infer.php（Api）に答えさせ、表示に使う事実だけを注入して引く。ほかの PHP は `AgapornisLoci` を呼ぶ。

## 3. 守らせる仕組み

| 層 | 仕組み | 対象 |
|---|---|---|
| 手順 | `.claude/skills/genetics-change/SKILL.md`（CLAUDE.md から名指し・経路表に登録） | 遺伝のデータ・判定を変える作業 |
| 名指しの照合 | `scripts/route-check`（セッションの開始時・pre-commit・agent-check） | 実在する Skill が CLAUDE.md で名指しされ、経路表 .claude/skill-routes.tsv に登録され、名指しの語が経路でも同じ Skill に一致するか。実在する docs/*.md がどれも CLAUDE.md から名指しされているか |
| リテラル検査 | `scripts/ssot-literal-check`（語彙は genetics.php から読む） | genetics.php 以外の *.js / *.php の遺伝子型リテラル（出現1つずつ）。ssot-data ブロックは正本の選択肢・色と照合 |
| 写しを作れる口 | `scripts/ssot-structure`（pre-commit・agent-check。台帳 `.claude/ssot-structure.tsv`） | 定数の外の遺伝の事実・同じコードの繰り返し（変数の名前・引用符が違っても同じと数える）・見た目（`style.css`）の二重定義と使われない規則は、1つでもあれば不合格。書き換わる状態・ブラウザの保存・画面からの読み取りは、そこにしか無い事実だけを、理由つきで台帳に載せる（理由の無いもの・新しいものは不合格）。台帳は減る方向にしか動かせない |
| 入口の検査 | `scripts/ssot-doors`（pre-commit・agent-check。表 `.claude/ssot-doors.tsv`） | 保存・サーバーへの問い・注入された表の読み取り・色の値・割合の境目など、入口ごとに「どのファイルに何か所だけ」を表に書き、ほかで書けば不合格。JS のファイルと PHP のクラス・ファイルの依存の向き（使っていない許しも不合格）、ほかのファイルの内部（`_名前`）への出入り、1つの画面の部品を2つのファイルが引くこと、座位の名前・組換え率と同じ値の直書きも見る。正本の一覧（羽色・座位・性別・親の選び方・健康の段階・記録の状態など）は、正本から読んだ語で写しを探すので、一覧に足した語も自動で見張る。正本（genetics.php）は画面へ出さず、外を読み書きせず、文を作らない。文書・手順・試験が教える関数名とファイル名は、実在するものだけ。知らせ（`BirdDB.on`）と送り手の名前、押したときの処理と宣言も両側で照らす。どの検査にも、違反を1つ植えて捕まる変異を付ける（`hm-door-…`）。どの不合格にも直し方が出る。直し方の無い行は、それだけで不合格 |
| 検査の共用の道具 | `scripts/shared.py`（注釈の外し方・製品と辞書のファイル・組の分け方・終了コードの読み方・写しで検査を走らせる方法（`attempt`）・誤りを当てる前に元の版で全部通ることの確かめ（`clean_run`）・写しの作り方・`.claude/doc-free.tsv` の読み方）・`scripts/tree-files`（調べるファイルの一覧）・`scripts/php-server.sh`（検査用のサーバー）・`scripts/facts.js`（検査に渡す表と `inner`）・`scripts/pins`（件数の固定の読み方）・`scripts/ci-browser`（ブラウザの版） | どの検査も、これらを呼ぶ。同じ読み方を検査ごとに書かない |
| 値をずらす検査 | `scripts/ssot-shift` | 組換え率4つを正本と独立検算の両方で別の値にし、計算と全言語の文がすべてついてくるか。写しの書き方（`3 / 100` など）によらない |
| 規則表 | `.claude/rule-lint.tsv` の js-rate-fallback / js-health-numbers / js-no-genetic-calc / inject-* | JS の率・健康の上限の直書き、サーバーへ移した計算が JS に戻ること、注入の欠落 |
| 一致検査 | `scripts/pedigree-check` | pedigree.js の確信度・見た目から確定する遺伝子型と PHP の推定（全色 × 性別 × 座位 × 濃さ欄） |
| 独立検算 | `scripts/ref-check`（計算は Python。genetics.php の関数を使わない。`scripts/ref-dump.php` は入力を本番へ渡して結果を返すだけ） | 配偶子・交配（乱数 400 組）・相・成り立たない入力・家系推定（総当たり。ダークとバイオレットが紛れる見た目の個体がいる家系は、2座位を1組で数え上げる。子のいない家系図で対象のいない側の記録が矛盾する例と、性別不明の個体（オス・メスの家系図を半々で混ぜ、記録のアレルの数で性別を決める）の例を含む）・繁殖計画の再現（全目標）・登録の個体からの繁殖計画と組の評価（乱数の小さな群れ 400 と、手で書いた群れ。2世代ぶんの道を総当たりし、近交係数は Wright の定義から、注意の段は README の表から数える。「1世代で出る」・組の割合・最後の組を止めずに言える条件・最後の組の近交係数を照合する。まだ合わない照合は NG にせず、合わない数を「知らせ」の行に出す）・座位ごとの遺伝様式（出典の本文から書いた表 `REF_MODES` と、本番が遺伝子型に当てた見た目の突き合わせ）・連鎖の相の推定（乱数 500 例。親と子の記録から、順序つきの染色体の組を数え上げる）・記録の種類（手入力・「不明」の一覧つきの登録データ・一覧なしの旧い登録データ）を混ぜた家系推定・相の確率を記録した親の交配（連鎖する組の中の不明の座位をホモで埋め、記録の確率を残りの座位の並べ方へまとめ直す例を含む）・記録の「不明」の座位を羽色から読む交配（約 70 色。参照は出典の様式の表から「同じ見た目で変異アレルが最も少ない遺伝子型」を作り、本番からは色キーだけを受け取る。INO が隠す座位（REF_HIDDEN_BY_INO）と、グリーン系で紛れるダーク・バイオレットの組（REF_LOOKALIKES、pp.554–555）は出典から書いた規則で、読み方と前提の申告を照合する）・見た目からの推定（GenotypeEstimator。段階ごとの合格の条件は README の検査の説明） |
| ミューテーションテスト | `scripts/mutation-test`（agent-check には入れていない。CI（.github/workflows/mutation.yml）が週1回、全量を 20 のジョブ（--shard 1/20〜20/20）に分けて並行に走らせる。誤りごとに別の写しで並行して走らせる（-j N、既定は CPU の数）。agent-check と pre-commit は `--targets` で、書き換える箇所がちょうど1つずつあることと、どの誤りにも、当てて名指しの検査が捕まえた記録 .claude/mutation-proof.tsv があり、捕まえたあとに誤りも検査の中身（php-test は試験の本文と共通の関数、ref-check は全体）も変わっていないことを確かめる。誤りを足した・中身や印や名指しや検査を変えたら、`--pending` が足りない分だけを当てて記録を書く。多ければ作業ブランチの CI で20台を走らせ、ログを `--take` で取り込む。記録は手で書かない） | genetics.php の写しに誤りを155種入れ、ref-check と php-test が検出するか。誤りが破る核契約の約束ごとに、名指しした検査が NG を出すか。検査ごとの効き目の表 .claude/mutation-claims.tsv（約束・検査・誤りの名前）の行ごとに、その誤りでその検査が実際に NG を出すか |
| 直しの前後の比べ | `scripts/change-scope`（製品のファイルを変えたコミットの pre-commit。手でも走らせる。手順は `.claude/skills/fix/SKILL.md`）が、画面の `scripts/page-before-after`（2つの版に同じ操作をさせ、見える文・欄・保存・問い・エラーを比べる）と、`genetics.php` の `scripts/before-after` を走らせ、変わった欄を、先に書いた宣言 `.claude/change-scope.tsv` と突き合わせる（宣言に無い欄が変われば不合格） | 直す前の版と直した版に、同じ乱数の群れの問い（計画・組の評価・相・登録・取り込み・家系の照合と推定・配合）を解かせ、止まる・遅くなるなら不合格。答えの変わった欄を件数と例で出す。入力はコミットから決めた種で毎回変わる |
| 一致検査 | `scripts/js-check` | birds.js の色キー（全色 × 性別）と定義に無い組み合わせの色名（ハプロタイプにだけ書いた記録と、座位の欄に書いた記録の名前が同じか）、genodata.js の引き方、組の評価（PairEvaluator: 近交係数は教科書の値と血縁行列、可否、健康の規則）、繁殖計画（BreedingPlan の確率・組の順・足りない座位を calculateOffspring と手持ちの記録に照合し、planner.js が画面の計画にしたものを見る）。検査の間 PHP を1つ動かし、infer.php と同じ計算を1件ずつ聞く |
| ブラウザ検査 | `scripts/browser-test`（Playwright + Chromium。無い環境では SKIP、CI は BROWSER_TEST_REQUIRED=1 で必須） | debug_test.php の JS テスト（件数は README）、debug_test.php・index.php のページのエラー、index.php での確率・色名。編集の検査: 家系図・登録画面で開いて無変更で保存しても記録が変わらないこと（全色 × 雌雄・デモ）、子の検査の性別、推定対象、血統欄の写し、配布用サンプルとデモの親子の整合。画面の操作の検査: 性別の変更・子の追加の取り消し・エラーの表示・キーボード・父母の欄の並び・狭い画面での重なり・家系図の並びと全言語の表示・入力欄の名前・別のタブとの食い違い・読めない保存データ・計算の画面の入力の保持（核契約 C25） |
| 画面の操作の乱数検査 | `scripts/ui-fuzz`（検証入口では種を固定。CI の `fresh-seeds.yml` が、新しい種でも回す） | サーバー: 交配計算・繁殖計画・推定・家系推定・CSV に壊れた値・配列・壊れた JSON を送り、PHP のエラー・警告が出ないこと。ブラウザ: デモの記録の一貫性、登録・編集・削除・計画・健康チェック・血統書・書き出し → 読み込みを乱数で並べ、ページのエラーと記録の不変条件。2つの窓の操作を混ぜ、1手ごとに、保存データの全部の欄を別の台帳と比べる。サーバーの答えを止めたまま、健康評価・繁殖計画・家系図の推論を乱数の順に操作し、答えを乱数の順に放して、出ている結果を、いまの入力で初めから聞いた結果と比べる。登録画面の祖先の欄の同じ名前（もうある手書きの祖先 × 書く位置 × 名前の形 × 答え方）と、家系図に手で書いた欄の操作（書く・書き替える・保存・消す・開き直す）で、聞かれること・つながる相手・できる記録を、決まりの文から作った期待値と比べる |
| 回帰テスト | `scripts/php-test`（debug_test.php） | 計算・推定の挙動 |
| アプリの名前と版 | `version.php` の `APP_NAME`・`APP_VERSION` | 画面の題名・血統書・アプリ内 README はここから引く。README.md の題名との一致は `scripts/doc-check` が確かめる。保存先の名前 `genoforge_…` は、公開後に変えない（保存済みの記録が読めなくなる）。公開先の URL はサーバーの場所で、名前とは別。保存した記録の形に版の番号は無い（形を変えたら、旧い形は読まない） |
| 文書の数字 | `scripts/doc-check` | README のファイル行数・色と座位の数・ALBS 区分と AOC の数・PHP テスト数・コード規模が、コードと一致するか。アプリ内 README の辞書（readme_lang.php）は英語版が正本で、全言語が英語版と同じ項目を持つか（欠け・余り・空の値・HTML タグの違いなし）、readme.php が引く項目と英語版の項目が一致するか。画面の辞書（lang.php・lang_pathfinder.php・lang_guardian.php）も英語版が正本で、源ごと・統合後のどちらでも全言語が英語版と同じ項目を持つか、差し込み記号 {…} と HTML タグが英語版と同じか、コードが引く項目と計算が返す符号の項目（calc_…）が英語版にあるか、言語の切り替えが辞書の全言語を扱うか。世代の上限の文言の数字が genetics.php の HEALTH_RULES と同じか。商用利用の扱いが「要相談」で統一されているか。CLAUDE.md の検証入口の一覧と README の agent-check の説明が、scripts/agent-check が呼ぶ検査とちょうど同じか。訂正の記録（docs/harness-corrections.md）の各行が 5 列で、日付の形が正しく、昇格先が空でないか |
| 核契約 | `scripts/contract-check` | docs/core-contract.md の約束（計算の約束 C1〜 とハーネスの約束 H1〜）の1行ごとに、守る検査（php-test・ref-check・scripts・規則表）が1つ以上名指しされていて実在するか。どの約束にも効き目（mutation-test の誤りの印・`mut:` で名指しするハーネスの変異・`self:` の理由）が1つ以上あるか。`mut:` の名指しと .claude/harness-mutations.tsv の行が両方向で一致するか |
| 件数の固定 | `.claude/pins.tsv`（js-check・pedigree-check・ref-check・doc-check・rule-lint・ssot-literal-check が自分の件数を照合する） | 照合の件数（節や対象が黙って消えると減る）と、例外の件数（例外の印・「慎重すぎてよい」座位）。食い違えば不合格。件数が変わる変更では、同じ変更で固定の値を直す |
| 機械的に作った誤り | `scripts/auto-mutation`（検証入口は `--list`、genetics.php を変えたら、main へ入れる前に作業ブランチの CI で全数を 20 分割で。ほかに週1回） | genetics.php の演算子・定数を 1 か所書き換えた誤りを、どの検査も落とさないなら、台帳 `.claude/auto-mutants.tsv` に分類と理由つきで載っていること。台帳の誤りが実在すること・分類ごとの件数 |
| 規則の台帳 | `scripts/rule-ledger`（台帳は .claude/rule-ledger.tsv） | 規則を書いた文書（一覧は `scripts/rule-ledger` の `files`）の節が1つ残らず台帳にあり、節ごとに守り方（検査の名指しか、機械で確かめない理由）が宣言され、節の本文が台帳に載せたときから変わっていないか。変わっていれば足された行を示して止める |
| ハーネスの変異検査 | `scripts/harness-mutation`（表は .claude/harness-mutations.tsv。agent-check に入っている） | 追跡しているファイルの写しに、ハーネスの検査が捕まえるべき壊し方（配線の抜け・SKIP の許可・名指しの抜け・生成物の手直し・自己修復の停止・pre-commit が作業ツリーを読むことなど。数は表の行数）を1つずつ入れ、名指しの検査が NG を出すか。先に、壊していない写しで同じ検査が合格することを確かめる |
| 編集直後の関門 | `.claude/hooks/post-edit-check.sh`（PostToolUse。どの道具のあとに走るかは .claude/settings.json） | 編集したファイルだけに rule-lint と ssot-literal-check を当て、違反があれば終了コード 2 で次へ進ませない。コミット時は .githooks/pre-commit、全量は CI の agent-check |
| 付録の照合 | `scripts/appendix-check`（読み取りが local/ にあるときだけ動く。agent-check には入れていない）。読み取りは `scripts/appendix-ocr` が頁の画像から作る。目で読んだ結果は `scripts/appendix-eye.json` | 出典の付録の交配表 2,921（一致 2,832、原典の誤植 89、未確定 0）と本番の交配計算 |
| 入口 | `scripts/agent-check` | 上の検査をまとめて実行。main へ入れる前は `--auto`（前に全部合格した版からの差分が文書と規則だけなら、それを読まない検査を省く。判定は `scripts/agent-auto-test` が確かめる）。どれかが SKIP したら NG（意図して飛ばすときだけ AGENT_CHECK_ALLOW_SKIP=1）。呼ぶ検査の並びは規則表 agent-wired-* が縛る |
| CI | `.github/workflows/verify.yml` | push（main と作業ブランチ `claude/**`）と pull request で `scripts/agent-check --light`（harness-mutation だけを外す）、週1回と手動で `scripts/agent-check` を全部。重い検査（mutation.yml・auto-mutation.yml）も週1回と手動だけ |
| pre-commit | `.githooks/pre-commit`（有効化: `bash scripts/install-hooks`、クローンごとに1回） | 走らせる検査の一覧は `.githooks/pre-commit` の冒頭。遺伝の計算の誤りは、当てた記録が無ければ止め、記録が古いだけなら警告する（agent-check と CI は、当て直すまで不合格のまま） |

## 4. 残っている課題

| 箇所 | 中身 | 見立て |
|---|---|---|
| 不完全浸透（優性の変異が見た目に出ない個体） | 確率としては扱っていない（家系図がドミナントパイドで矛盾したときに、ありうる説明として知らせるだけ。座位の一覧は `AgapornisLoci::NON_PENETRANCE_REPORTED`、説明の文は `contradictionNote`（見分けにくいシナモンイノも、ここが答える）、「見た目だけからは確定と書かない」の判定は `mayNotShow`、その確度は `CONFIDENCE` の `look`（INO の個体のシナモンのように、見えるが見分けにくい座位は `faint`）。Test 22-37）。優性・不完全優性の変異が色に出ていない個体は「持っていない」と確定する（`sure`）。`NON_PENETRANCE_REPORTED` の座位だけは `look`。著者の 2026 年の eBook に、見た目に出ない SF ドミナントパイドの 1 例がある（docs/evidence.md 7 節、水準 C） | 頻度の資料が得られたら、確信度と家系推定の観察の扱いを見直す |
| AGASSCOM に載るが扱っていない変異 | AGASSCOM Group 1 には pale（伴性、SL ino の対立遺伝子。OGVZW 2017）、gray、quartz（gray winged）がある | 座位・アレルを足すかは未判断 |
| 交配計算画面の相の入力 | Z の連鎖群（父）だけ cis / trans を選べる。dark–parblue は欄が無い（エンジンは `f_a1_phase` / `m_a1_phase` を受ける）。3座位ヘテロは cis / trans では並べ方が決まらない | 欄が無い組は「相が不明」として平均で計算し、前提に出る。欄を足すかは未判断 |
| 家系推定の事前分布 | 親が家系図にいない個体は全アレル等頻度（実測の頻度は無い）。連鎖は使わない。座位は1つずつ推定し、組で推定するのは alignJointTop・alignSexTop が選ぶ座位だけ | 仮定として表示し、結論が事前分布に左右される座位に印（priorSensitive）。実測の頻度が手に入れば置き換える |
| PathFinder の型 | 変異を1つずつ足す鎖だけを比べる。並行系統・戻し交配は比べない。伴性の変異1つの計画は2世代（発現オス × 任意のメスなら1世代で発現メスが出る） | 範囲を画面と README に明記。型そのものの見直しは未着手 |
| 独立検算が共有する仮定 | 組換え率の値（本番も検算も出典の同じ頁の値を使う）、dark–parblue の率が雌雄で同じ、等頻度の事前分布、優性パイドの1因子と2因子が同じ見た目 | 一致しても確かめたことにならない。一次資料での確認が要る |
| 二重組換えの割合 | 出典（Lovebirds Compendium p.231）の3つの値（3%・30%・33%）から 0% に決まる。直接数えた実測ではなく、33% が足し算（地図距離）なら真の値は不明。OGVZW の FAQ（2023）の「opaline–cinnamon +/- 40%」（種もデータも無し）とは合わない | 3点交雑の実測が見つかれば置き換える |
| INO が隠す座位 | `AgapornisLoci::hiddenByIno()`。一覧と典拠は README.md の Epistasis（推論で足した座位は利用者の判断、2026-12-07）。INO × バイオレットは AGASSCOM に「見えない」との記述（水準 C。Compendium に直接の記述なし）で、隠していない。docs/evidence.md 2d 節 | バイオレットの見え方が確かめられたら足す |
| グリーン系のバイオレット | 出典（Compendium pp.551–555）で確認: 野生型のグリーンとは違って見えるが、ダーク1因子のグリーンとほとんど同じに見える。色の署名で別の色にする。逆推定は、「ただのグリーン」の見た目なら vv（バイオレットを持てばダークグリーンの見た目になるため。`AgapornisLoci::looksPlainGreen`、2026-12-20）、ダークグリーンに見える色は、濃さの申告が無ければ2通り、ダーク1因子と申告してあれば1通り（ダークグリーンなら vv、バイオレットダークグリーンなら Vv）、オリーブ・色名のダークと違う濃さの申告・INO では結論しない | 解決 |
| ALBS の Blue (True) | ALBS には Blue (True)（*blue*）の区分があるが、パーブルー座位のアレルは + / tq / aq だけで扱えない | 座位にアレルを足すか、扱わないと明記したまま残すか |

解決済み（2026-12-27）: 記号の見方（tqaq・+W などの説明） → AgapornisLoci::notation が LOCI と ALLELE_NAMES から作り、page_data.php の renderNotation が配合結果・推定・家系推定の結果に出す。血統書の学術表記の記号と名前は GenotypeEstimator::pedigreeData の symbols。
解決済み（2026-12-07）: 相の確率的な推定 → GeneticsCalculator::phasePosterior（家族の全員の並べ方を同時に数える。計算は jointTable の1つ。父母の組の重みは KinPhases::pair）。登録画面は推定を表示し、1つに決まれば選ぶ。「不明」のままなら確率は保存しない。使うたびに KinPhases が親子の記録から求め、交配計算（前提 phase_estimated）と繁殖計画が重みとして使う。家系推定の相（FamilyEstimatorV3::inferLinkagePhase）も同じ計算に置き換えた（以前は存在しない色名 lacewing などの文字列と割合のしきい値で当てていた）。
解決済み（2026-12-07）: 計算結果からの個体登録 → 交配計算の結果の「見た目 × 性別」の組ごとに「個体として登録」（GeneticsCalculator::offspringRecordTemplate、offspring_records を頼んだときだけ作る）。組の子すべてで同じ座位は記録し、違う座位は「不明」。連鎖する組のハプロタイプが1つに決まれば相は確定。DB から選んだ親は父・母に入る。
解決済み（2026-12-07）: 個体の記録の「不明」 → 記録に genotype.unknown_loci（欄の名前は AgapornisLoci::RECORD_UNKNOWN_LOCI）。登録画面の欄の既定は「不明」、不明があれば羽色（見た目）を記録し、記録した座位と照合する。家系推定は一覧の座位だけを羽色の観察へ回し、交配計算は羽色どおりに埋めて前提に出す（record_unknown_loci）。一覧の座位は値を持たない（2026-12-30。以前は仮の野生型も書いていて、「値がある」と「不明」の2通りに読めた。書く口は GeneticsCalculator::listUnknown だけ）。一覧の無い記録（手で書いたファイル）は、野生型の値を確かめた値と数えない（記録から分からない）。
解決済み（2026-11-18）: planner.js のメンデル比の係数 → CROSS_TABLE。連鎖する組 → LINKED_CROSS_TABLE（相が不明なら並べ方の平均と幅）。
登録画面の相 → 連鎖する組でヘテロが2座位以上のとき並べ方を選ぶ欄（app.js refreshPhaseFields）。並べ方・選ばれている相・ハプロタイプと相の印は genetics.php の BirdForm が決める。
解決済み（2026-12-26）: 登録の羽色と遺伝子型の照合・相の並べ方と推定の選択 → genetics.php の BirdForm（infer.php の action: form）。登録画面と CSV の取り込みは、入力（性別・遺伝子型・羽色・親子の遺伝子型）を送り、返った記録を保存する。家系図の入力の照合も同じ判定（AgapornisLoci::colourFits。答えの組み立ては BirdForm::edited）。つながらなければ保存せずに知らせる。
解決済み（2026-12-26）: 保存した記録の読み方・短い表示・血統書の行・羽色のキーと名前・外部のファイルの記録の受け入れ → genetics.php の BirdRecord（infer.php の action: records）。家系図の入力の反映 → BirdForm::edited（action: genotype）。JS は性別・遺伝子型・羽色だけをまとめて送り、答えを覚えておいて表示する（BirdDB.view・views）。つながらなければ知らせ、読めていない個体の編集・血統書・家系図の入力は開かない。
解決済み（2026-12-25）: 近交係数・交配の可否・健康の評価・繁殖計画 → genetics.php の PairEvaluator・BreedingPlan（infer.php の action: pair・plan）。JS は1羽に1つの記録（番号・遺伝子型・羽色・父母の番号）を送り、返った符号と数値を文にする。注入していた CROSS_TABLE・LINKED_CROSS_TABLE は外した。通信できないときは、その旨を出して止まる（利用者の決定）。
解決済み（2026-12-27）: 旧い版の保存データを直す処理 → 外した（公開前で、利用者がまだいない。利用者の決定）。外部のファイルは BirdRecord::import が、座位のキーで書いた値だけを読み、片方のアレルしか無いハプロタイプと読めない値を「不明」にする。ハプロタイプ・相・書かれていない座位は作らない。公開後に記録の形を変えるときは、移行の処理を足す。

外部のファイルの色名 → `AgapornisLoci::colorKeyFromName()`（書き方をそろえ、旧称は LEGACY_COLOR_NAMES で引く）。infer.php が呼ぶ。

連鎖する座位の、座位の欄とハプロタイプの食い違い → 登録と取り込みのとき、BirdRecord::alignLinkedLoci が座位の欄をハプロタイプにそろえる。

血統欄の祖父母・曾祖父母 → 登録済みの個体の親は、その個体の記録が正本で、子孫は写しを持たない。登録していない祖先も、1羽に1つの記録（`kin`）を持つ（上の「画面と記録の状態」）。サーバーへ送る記録も同じ形で、父母だけを書く（`BirdDB.numbering`。曾祖父母までの写しを送って genetics.php が突き合わせていた形は、写しごとやめた。`Api` は父母のほかの欄を断る）。名前の分からない祖先は blank の1件として送る。

breeding.js → 削除。定義に無い組み合わせの色名 → generateColorName だけが作る（画面へは BirdRecord::view）。ブラウザ用 JS テスト → scripts/browser-test。
レースウィング → シナモンイノ（cinnamon ino）として色の定義に追加（ALBS に区分が無く AOC）。
解決済み（2026-12-04）: 交配計算の入力 → 未知の羽色・無効な遺伝子型・性別と両立しない伴性遺伝子型はエラー（resolveParent）。相の指定を計算に通し、不明なら平均と前提。
家系推定 → 家系図全体からの厳密な事後確率（locusPosterior）。overallConfidence は廃止し、meanLocus と allLoci に分けた。矛盾は inconsistent。
PathFinder → 順番と雌雄の割り当てを実際の交配計算で比べる（evaluateChains）。登録画面 → 5座位（fallow_bronze・pied_dom・edged・orangeface・pale_headed）の欄を追加、色は遺伝子型から導出（データ版 7.3.15）。
解決済み（2026-12-04 追加監査）: 家系図の入力画面 → 欄の名前を座位名にそろえ、全14座位を保存（6座位が保存されずに落ちていた）。
遺伝子型の文法 → splitGenotype は常染色体の W 表記を読まない。色名 → 色の署名と1対1（COLOR_NAME_PARTS）。
整合性チェック → FamilyEstimatorV3 と同じ推定（checkOffspringConsistency）。登録データの野生型 → 家系推定では既知として使わない。
交配計算の遺伝子型の一覧 → いつも全部（和は1。育成経路だけが使う）。画面と CSV の羽色の表は phenotypeTable が作り、羽色が多すぎて省いた確率は omitted に載せる。
組換え率 → 原典（Lovebirds Compendium pp.230–231）で確認し、cin–op を出典の 33% に直した（以前は干渉なしの仮定で導いた 31.2%）。配偶子の型は3つの値から決まる（GametesGenerator::gametes）。出典の計算例を回帰テストにした。
dark–parblue の組換え率 → 出典 p.294 の明記と計算例に合わせて 14% に直した（以前は p.231 の 7% を率として使っていた）。docs/evidence.md 3a 節。
グリーン系のダーク1因子 → 逆推定は Dd か dd（darkGenotypesOfPhenotype）。ユーメラニン変異どうしの組み合わせ → 逆推定で確定しない（EUMELANIN_LOCI・eumelaninCombination）。docs/evidence.md 2・2c 節。
原典照合の監査（2026-12-04）→ docs/audit-compendium.md。PathFinder の DD の計画の表示（1因子どうし）と警告、3座位ヘテロの前提（double_crossover）を追加。（連鎖の相の推定に残っていた lacewing の文字列照合は 2026-12-07 に置き換えた）
Pallidino（pldino のオス）→ 出典どおり中間の色として独自の見た目にした（ALLELE_DOMINANCE を空に。2026-12-05）。Z の3座位のモデル → 出典の3つの値に従う（docs/evidence.md 6節）。
ペールヘッドの遺伝様式 → 出典（Lovebirds Compendium pp.325–329）どおり不完全優性（AID）に直した。オレンジフェイスは出典（p.319）どおり劣性のまま。docs/audit-compendium.md。

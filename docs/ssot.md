# SSOT（Single Source of Truth）— Geno-Forge

遺伝の事実と判定規則の正本は `genetics.php` だけに置く。遺伝子型の記述先も `genetics.php` だけである。
JS は `index.php` が注入した定数を表として引くだけにし、PHP の他のファイルは `AgapornisLoci` などの関数を呼ぶ。
原則の初出は README.md「File Structure and SSOT」。この文書はその詳細と、守らせる仕組みの一覧である。

## 1. 正本と注入の経路

```
genetics.php（正本）
  AgapornisLoci        LOCI / COLOR_DEFINITIONS / ALBS_PEACHFACED_CLASSES（albsClass・internationalName）/ GENOTYPE_OPTIONS / UI_GENOTYPE_LOCI /
                       LINKAGE_GROUPS / RECOMBINATION_RATES / INDEPENDENT_LOCI / COLOR_PART_LABELS /
                       splitGenotype() / wildAllele() / isExpressedAlleles() / resolveDarkGenotype() /
                       canonicalGenotypes() / canonicalGenotype() / wildGenotype() / genotypeData()
  GeneticsCalculator   子の確率・座位ごとの交配表（crossTable()）・連鎖する組の交配表（linkedCrossTable()）。繁殖計画が引く
  FamilyEstimatorV3    家系推定
  GenotypeEstimator    表現型からの推定・確信度（phenotypeConfidence）・ACADEMIC_NOTATION・pedigreeData()
  PathFinder           目標までの経路・最短世代数
      │
      └─ index.php（const X = <?= json_encode(...) ?>）→ JS 定数 → genodata.js（引き出し）→ *.js
```

| JS 定数 | 正本 |
|---|---|
| LOCI_MASTER | AgapornisLoci::LOCI |
| COLOR_MASTER | AgapornisLoci::COLOR_DEFINITIONS |
| COLOR_LABELS / LABEL_TO_KEY / COLOR_GROUPED / CATEGORY_LABELS / COLOR_PART_LABELS | AgapornisLoci の各メソッド・定数 |
| GENOTYPE_OPTIONS / UI_GENOTYPE_LOCI | AgapornisLoci::GENOTYPE_OPTIONS / UI_GENOTYPE_LOCI |
| LINKAGE_GROUPS / RECOMBINATION_RATES / INDEPENDENT_LOCI | AgapornisLoci の同名定数 |
| PEDIGREE_DATA | GenotypeEstimator::pedigreeData()（座位順・伴性座位・野生型・学術表記・確信度表） |
| GENOTYPE_DATA | AgapornisLoci::genotypeData()（下記） |
| LINKED_CROSS_TABLE | GeneticsCalculator::linkedCrossTable()（連鎖する組 → 父のハプロタイプの組 → 母のハプロタイプ（伴性は1本）→ 性別ごとの子の遺伝子型の組。calcZLinkedV7 / calcAutosomal1V7 で組換え率込み。JS は GenoData.linkedProbability で引く） |
| CROSS_TABLE | GeneticsCalculator::crossTable()（座位 → 父の遺伝子型 → 母の遺伝子型 → 性別ごとの子の分布。calculateOffspring を1座位ずつ走らせて集計。JS は GenoData.cross / crossProbability で引く） |

`GENOTYPE_DATA` の中身（JS は `genodata.js` の `GenoData` から引く）:

| キー | 中身 | 主な利用者 |
|---|---|---|
| loci[座位].genotypes[表記] | canonical / alleles / mutant / dose / wild / expressed / hemi / phenoForm。並び順違い（ino+）と旧表記（eded）も引ける | 全 JS |
| loci[座位].wild / byAlleles | 野生型（オス/メス）、アレルの組 → 正規の遺伝子型 | planner.js, birds.js |
| byColor[色][性別] | 色の定義の遺伝子型（伴性メスはヘミ接合） | family.js（整合性チェックの補完） |
| targets[色] | 繁殖計画の目標（required / slr / tier / minGen は PathFinder / difficulty / inbreedingLimit）と、確率の判定に使う allowed（座位ごとに目標と同じ見た目の遺伝子型。INO の色はダークを問わない） | planner.js |
| plannerSlrKeys | 繁殖計画の伴性キー（ino / cin / op）→ 座位 | planner.js |
| inoTypes | パーブルー → INO 色（表示の優先順） | guardian.js |
| colorKey | 定義済みの色の署名 → 色キー（bySignature）と、INO の発現時に署名から除く座位（hiddenByIno）。署名は座位ごとの見た目（phenoForm。ALLELE_DOMINANCE と優性のそろえ方込み）。PHP の findColorKey も同じ署名で引く | birds.js（colorKeyOf）, genetics.php |
| colorName | 定義に無い組み合わせの色名の規則（部品は COLOR_NAME_PARTS、基本色の名前は COLOR_DEFINITIONS）。PHP の generateColorName も同じ表を使う | birds.js（composeColorName）, genetics.php |
| darknessByDark | ダーク因子の遺伝子型 → 濃さ欄の値 | birds.js |

## 2. JS・他の PHP に置いてよいもの

- 描画、入力の受け取り、表引き、座位名・アレル名での問い合わせ（`GenoData.dose('dark', g)` など）。
- 個体の記録（デモの鳥・サンプル家系）。`ssot-data:begin` 〜 `ssot-data:end` で囲み、表記は正本の選択肢に合わせる。
- テストの入力と期待値（`.claude/ssot-literal.tsv` に載せたファイル）。

遺伝子型の文字列（'++' 'inoW' 'EdEd' など）、どの遺伝子型が表現するか、何が何を隠すか、表記の読み替え、率の数字は、
JS にも他の PHP にも書かない。PHP で計算した結果を注入して引くか、`AgapornisLoci` を呼ぶ。

## 3. 守らせる仕組み

| 層 | 仕組み | 対象 |
|---|---|---|
| 手順 | `.claude/skills/genetics-change/SKILL.md`（CLAUDE.md から名指し・経路表に登録） | 遺伝のデータ・判定を変える作業 |
| リテラル検査 | `scripts/ssot-literal-check`（語彙は genetics.php から読む） | genetics.php 以外の *.js / *.php の遺伝子型リテラル（出現1つずつ）。ssot-data ブロックは正本の選択肢・色と照合 |
| 規則表 | `.claude/rule-lint.tsv` の js-rate-fallback / inject-* | JS の率の直書き、注入の欠落 |
| 一致検査 | `scripts/pedigree-check` | pedigree.js の確信度と PHP の phenotypeConfidence（全色 × 性別 × 座位 × 濃さ欄） |
| 一致検査 | `scripts/js-check` | birds.js の色キー（全色 × 性別）と定義に無い組み合わせの色名（PHP の generateColorName と照合）、guardian.js の INO 型、planner.js の目標・ino/pld の区別・確率（PHP の calculateOffspring と照合）、genodata.js の引き方 |
| ブラウザ検査 | `scripts/browser-test`（Playwright + Chromium。無い環境では SKIP、CI は BROWSER_TEST_REQUIRED=1 で必須） | debug_test.php の JS テスト（30件）、debug_test.php・index.php のページのエラー、index.php での確率・色名 |
| 回帰テスト | `scripts/php-test`（debug_test.php） | 計算・推定の挙動 |
| 文書の数字 | `scripts/doc-check` | README のファイル行数・色と座位の数・ALBS 区分と AOC の数・PHP テスト数・コード規模が、コードと一致するか |
| 入口 | `scripts/agent-check` | 上の検査をまとめて実行 |
| CI | `.github/workflows/verify.yml` | push（main）と pull request で `scripts/agent-check` を全量実行 |
| pre-commit | `.githooks/pre-commit`（有効化: `bash scripts/install-hooks`、クローンごとに1回） | route-check と、ステージした変更ファイルへの rule-lint・ssot-literal-check |

## 4. 残っている課題

| 箇所 | 中身 | 見立て |
|---|---|---|
| ペールヘッドの遺伝様式 | LOCI では AR（常染色体劣性）。ABE-international の遺伝表（ブリーダーの資料、典拠の記載なし）は incomplete dominant としている | 一次資料（OGVZW・Lovebirds Compendium など）で確かめるまで未確認。どちらかに決める前に確認が要る |
| AGASSCOM に載るが扱っていない変異 | AGASSCOM Group 1 には pale（伴性、SL ino の対立遺伝子。OGVZW 2017）、gray、quartz（gray winged）がある | 座位・アレルを足すかは未判断 |
| ALBS の Blue (True) | ALBS には Blue (True)（*blue*）の区分があるが、パーブルー座位のアレルは + / tq / aq だけで扱えない | 座位にアレルを足すか、扱わないと明記したまま残すか |

解決済み（2026-11-18）: planner.js のメンデル比の係数 → CROSS_TABLE。連鎖する組 → LINKED_CROSS_TABLE（相が不明なら並べ方の平均と幅）。
登録画面の相 → 連鎖する組でヘテロが2座位以上のとき並べ方を選ぶ欄（app.js refreshPhaseFields）、保存は BirdDB.applyPhase でハプロタイプと相の印へ。
保存済みの記録 → データ版 7.3.14 の移行（BirdDB.migratePhaseAndKeys）で、欄のキーを座位キーへ、相の印を付け直し、旧い cis/trans の指定を反映。
breeding.js → 削除。定義に無い組み合わせの色名 → generateColorName と birds.js が同じ表。ブラウザ用 JS テスト → scripts/browser-test。
レースウィング → シナモンイノ（cinnamon ino）として色の定義に追加（ALBS に区分が無く AOC）。

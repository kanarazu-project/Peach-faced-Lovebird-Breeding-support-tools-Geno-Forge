# 核契約（計算が常に守る約束）

Gene-Forge の「計算が正しい」とは、次の約束がすべて成り立つことを言う。精度を上げた・直したと言うときは、この約束を壊していないことを示す。

- 1行が1つの約束。「守る検査」の欄に、その約束を確かめる検査を1つ以上、次の書き方で名指しする。
  - `php-test: 〈debug_test.php のテスト名の先頭〉`
  - `ref-check: 〈scripts/ref-check の照合名の先頭〉`
  - `script: 〈scripts/ の検査の名前〉`
  - `rule-lint: 〈.claude/rule-lint.tsv の規則 id〉`
- `scripts/contract-check` が、すべての行に検査が名指しされていること、名指しされた検査が実在することを照合する（agent-check が走らせる）。
  検査の名前を変えたら、この表も直す。検査の無い約束は、守られている保証が無いものとして扱う。
- 約束を変える・足すのは、遺伝の判定を変えることと同じ。docs/ssot.md と genetics-change Skill に従う。

| ID | 約束 | 守る検査 |
|---|---|---|
| C1 | 確率は保存される。子の遺伝子型の確率の和は 1、オスとメスは半々で、表現型にまとめても和は変わらない。 | `ref-check: 2. 子の遺伝子型の確率の和が1` `ref-check: 3. 表現型へ集計しても確率が保たれる` `php-test: Cross table: every locus pair` `ref-check: 2・6. 子の遺伝子型の分布が参照計算と一致` |
| C2 | 確率を黙って捨てない。一覧に載せた分と省いた分の和は 1 で、省くときは基準と省いた確率を申告する。 | `ref-check: 2・3. 既定の経路: 一覧の和 + 省いた分 = 1` `ref-check: 2・3. 既定の経路: 省くときは省いた確率を申告する` `php-test: Default calculation never drops probability silently` `ref-check: 2・3. 既定の経路: 一覧に載る遺伝子型は、正確な確率が基準以上のものちょうど` |
| C3 | 分からないことを野生型で埋めない（Unknown ≠ Wild Type）。羽色が無い・未知の親はエラー、記録で「不明」の座位は羽色から読み、そうしたことを前提として載せる。 | `php-test: Unknown is not wild type` `php-test: Missing information is not confirmed wild type` `php-test: Bird records: loci marked unknown are unknown` `ref-check: 5・8. 成り立たない入力・分からない入力は` |
| C4 | 読めない入力は計算しない。無効な表記・文字列でない値・ハプロタイプと座位ごとの値の食い違いはエラーにし、別の値に置き換えない。 | `php-test: Genotype grammar` `ref-check: 11. 表記の読み方が文法どおり` `php-test: Full review of genetics.php` |
| C5 | 性染色体の数が合う。メスの伴性座位はヘミ接合（Z と W）、オスに W の表記は無い。娘は父の Z をそのまま受け取る。 | `php-test: Sex-linked input` `ref-check: 5. 性別と Z の本数が合う` `php-test: FamilyEstimator: son of lutino dam always carries ino` `ref-check: 1・7. 配偶子の分布が参照計算と一致` `php-test: Family inference: exact posterior` |
| C6 | 連鎖は出典の組換え率で計算する。相が分からないときは並べ方を平均し、そうしたことを前提として載せる。 | `php-test: Recombination: the published rates` `php-test: Recombination: dark-blue 14%` `php-test: Phase input` `ref-check: 前提: 隣り合う座位の組換え率` `ref-check: 8. 相が分からない入力は平均で計算し` `ref-check: 12. 相の推定: 並べ方ごとの事後確率が参照計算と一致` `ref-check: 13. 相の確率を記録した親` `php-test: Linkage phase: posterior from parents and offspring` |
| C7 | 見た目で決まらない遺伝子型を確定にしない。推定の確信度は、見た目から決まる度合いだけを表す。 | `php-test: GenotypeEstimator: confidence reflects what phenotype can determine` `php-test: Dark vs violet in the green series` `ref-check: 15. 推定の確信度 100` `ref-check: E. 決まらない遺伝子型を確定にしない` `php-test: Prior sensitivity` |
| C8 | INO に隠される座位（ダーク・パイド2種・ダイリュート・ファロー2種・エッジド）は、INO の個体の見た目からは読まない。見える座位は読む。 | `php-test: INO birds:` `ref-check: 14. INO の個体のダークを不明にしたとき` `ref-check: 3・10. 見た目のまとめ方が、出典から書いた様式・隠蔽と一致` `php-test: Colour key by phenotype` |
| C9 | 家系推定は、家系図の全員の遺伝子型の割り当てを数え上げた確率と一致する。成り立たない家系図には確率を作らず、矛盾として返す。 | `ref-check: 9. 家系推定の事後確率が総当たりと一致` `ref-check: 9. 矛盾した家系図は` `ref-check: E. 成り立たない候補が残らない` `php-test: Family inference: exact posterior` |
| C10 | 仮定を置いて計算したときは、その前提を結果に載せる（隠れたスプリットなし・相が不明・羽色の読み方が2通り など）。 | `ref-check: 13. 記録の「不明」の座位: 前提に` `ref-check: 14. 「不明」の座位を記録の羽色から読む: 前提に載る` `php-test: Unknown is not wild type` `ref-check: 14. INO の個体のダークを不明にしたとき` `ref-check: 14. ダーク1因子のグリーンで、ダークもバイオレットも記録から決まらないとき` |
| C11 | 計画が勧める交配は、交配計算で実際に再現でき、目標が出る。 | `ref-check: 10. 計画の各世代の親が、前の世代の交配から実際に生まれる` `ref-check: 10. 計画の比較で、どの目標にも目標が生まれる最善の経路がある` `php-test: PathFinder: plans are reproduced with the calculator` |
| C12 | 色の署名・色名・国際名は、見た目と1対1に対応する。 | `php-test: Signature, colour name and international name agree` `php-test: Round trip: genotype -> colour -> estimate` `php-test: ALBS classes` |
| C13 | 遺伝の事実と判定は genetics.php にだけあり、JS は注入された表から引く。 | `script: ssot-literal-check` `script: js-check` `script: pedigree-check` `rule-lint: inject-genotype-data` |
| C14 | 文書と画面の文言に書いた遺伝の数字は、計算と一致する。 | `php-test: UI text: the genetic numbers in the dictionary match the calculator` `script: doc-check` |
| C15 | 検査は誤りを捕まえる。わざと入れた誤りは、どれも少なくとも1つの検査で NG になる。 | `script: mutation-test` |

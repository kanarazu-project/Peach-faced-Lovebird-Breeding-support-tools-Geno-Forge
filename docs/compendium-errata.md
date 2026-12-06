# Lovebirds Compendium の誤植のまとめ

出典: Dirk Van den Abeele, *Lovebirds Compendium – genus Agapornis*（2016）。

Gene-Forge の交配計算を出典と突き合わせる中で見つけた、出典の側の誤植の一覧。計算の検証の副産物であり、書籍の校正を目的にした全頁の点検ではない。
英語版は `docs/compendium-errata.en.md`（`python3 scripts/errata-en` が `scripts/appendix-eye.json` から作る。訂正を足したら作り直せ）。
調べ方・数え方の詳細は `docs/audit-compendium.md`、機械で再現する道具は `scripts/appendix-check`（訂正の中身は `scripts/appendix-eye.json`）にある。

## 数

| 場所 | 誤植の数 | 確かめ方 |
|---|---|---|
| 本文 | 2 か所（p.429 の表、p.231 の一覧の書き方） | 頁の画像 |
| 付録の交配表（pp.638–763、全 2,921 表） | **89 表**（全体の 3.0%） | 高解像度の頁の画像（151 ppi）を目で読んだ |

付録の 89 表の内訳:

| 種類 | 表の数 | 訂正を入れたときの確認 |
|---|---|---|
| 行の誤植（下の「行の誤植」） | 50 | 訂正を入れると全行が計算と一致（機械で確認） |
| 見出しの誤植で、親の一部が欠けているもの（`/aqua` などの脱落） | 9 | 同上（6 表は見出しを読み替えて一致、3 表は母に `/aqua` などを足すと一致） |
| 見出しは type 2 × type 2、数字は type 1 × type 1 | 3 | 両親の type を入れ替えると全行一致 |
| 数字の入れ替わり（4.475%）のうち、見出しの誤植の表に入れたもの | 3 | 4.745% にすると全行一致 |
| 見出しが成り立たない（`D` の脱落） | 24 | `D` を補うと 23 表は行が合う（16 表は全行、7 表は読めた行）。1 表は合い切らない |

同じ誤植が、aqua・turquoise・blue の 3 つの付録の同じ位置に並ぶことが多い（1 つの付録を写して残りを作った跡と見られる）。

## 本文

| 頁 | 印刷されている内容 | 正しい内容 | 根拠 |
|---|---|---|---|
| p.429 右段の表 | 見出しは `green/opaline-SL ino × green`（ハイフン＝同じ染色体、cis）。数字は左段（trans）と同じ並び（green/SL ino 17.5% など） | cis なら逆（green 17.5%、green/SL ino 7.5%、green/opaline 7.5%、green/opaline-SL ino 17.5%） | 次の頁（p.430 右段）に同じ交配の正しい表がある。直前の文も cis のオスの話をしている |
| p.231 "Crossing-over rates" | `Dark factor and blue: 7%` | 組換え率は 14%（p.294 "14% possibility of crossing-over, so 86% link gametes"）。7% は、2 種類ある組換え型の配偶子の片方の割合 | 同じ一覧の Z 染色体の値（3%・30%・33%）は組換え型の合計で書かれていて、dark–blue だけ書き方が違う。付録の表はすべて 14% の値 |

p.231 は誤植というより書き方の不統一。そのまま率として使うと、計算が半分の値になる。

### 同じ一覧が著者の 2026 年の eBook にもある

p.231 の一覧は、著者の無料の eBook *Principles of Avian Genetics for Aviculture*（2026、https://genetics.ogvzw.org/ebookaviangenetics 、"Crossing-over in practice" の章、ビューアの 76 頁目。2026-12-06 に頁の画像で確認）にも載っている: "Autosomal mutations: Dark factor – blue: 7%"。Z 染色体の率（3%・33%・30%）は合計で書かれている。eBook には Compendium p.294 の「14%」の記述が無いので、eBook だけを読む人は 7% を訂正する手がかりを持たない。続く計算例（green/SL ino/opaline のオス、30% → 17.5% と 7.5%）は正しい。

## 付録: 見出しの誤植（15 表）

| 頁 | 印刷されている見出し | 誤植 |
|---|---|---|
| p.718・728・738 | `DF dominant mutant D green x DD green` | 母の `/aqua`（p.728 は /turquoise、p.738 は /blue）が無い。行には `DD green/aqua` の子がいる |
| p.718・728・738（各 2 表） | `DF dominant mutant DD green x D green type 1`、`… type 2` | 母の `/aqua`（/turquoise・/blue）が無い |
| p.721・731・741 | `DF dominant mutant D green/aqua type 2 x DF dominant mutant D green/aqua type 2`（/turquoise・/blue） | 行の数字が type 1 × type 1 のもの（green 0.49%、type 1 が 36.98%、type 2 が 0.98%、DD green 18.49%）。type 2 × type 2 なら green 18.49%、type 1 が 0.98%、type 2 が 36.98%、DD green 0.49% |
| p.726・736（2 表） | `SF dominant mutant D green/turquoise type 2 x SF dominant mutant D green/turquoise type 1`、p.736 は /blue の type 1 × type 2 と type 2 × type 1 | `DF dominant mutant D turquoise`（blue）の行が 4.475%。正しくは 4.745% |
| p.675 | （見出しが無い） | `SL recessive mutant D blue x green/blue` の表の直後に、見出しの無い 4 行（25% × 4）がある。`SL recessive mutant DD blue x green/blue` の見出しが落ちている |

## 付録: 見出しが成り立たない（24 表）

相（type 1・type 2）は、ダーク 1 因子でパーブルーのスプリットの個体にしか付かない。次の見出しは、type が付いているのに `D` が無い。

| 頁 | 表の数 | 印刷されている見出しの例 | 欠けているもの |
|---|---|---|---|
| p.716 | 2 | `SF dominant mutant green/aqua type 1 x SF dominant mutant DD green/aqua` | 父の `D` |
| p.726 | 2 | `SF dominant mutant green/turquoise type 1 x SF dominant mutant DD green/turquoise` | 父の `D` |
| p.737 | 2 | `SF dominant mutant green/blue type 1 x SF dominant mutant DD green/blue` | 父の `D` |
| p.719 | 6 | `DF dominant mutant D green/aqua type 1 x SF dominant mutant green/aqua type 1` | 母の `D` |
| p.729 | 6 | `DF dominant mutant D green/turquoise type 1 x SF dominant mutant green/turquoise type 2` | 母の `D` |
| p.740 | 6 | `DF dominant mutant DD green/blue x SF dominant mutant green/blue type 1` | 母の `D` |

24 表のうち 22 表は、見出しを頁の画像で 1 表ずつ確かめた（2026-12-06）。残り 2 表（p.716 の type 1 × DD、p.729 の type 1 × type 1）は読み取りだけで、画像では見ていない。

## 付録: 行の誤植（56 表）

うち 6 表（p.718・728・738 の `… x D green type 1 / type 2`）は、上の「見出しの誤植」と同じ表。

| 頁 | 表（父 × 母） | 誤植 | 印刷 → 正しい内容 |
|---|---|---|---|
| p.639 | D green/aqua type 1/SL recessive mutant × green/aqua | メスの行の括弧が (males) と印刷されている | 「SL recessive mutant D green/aqua type 2 (males)」→ SL recessive mutant D green/aqua type 2 (females) |
| p.640 | DD green/aqua/SL recessive mutant × D green/aqua type 1 | 名前の頭に余分な SL（SL D green/aqua type 1/SL recessive mutant） | 正: 5.375% D green/aqua type 1/SL recessive mutant (males)；正: 0.875% D green/aqua type 2/SL recessive mutant (males) |
| p.640 | D green/aqua type 2/SL recessive mutant × green/aqua | オスの行 2 つの括弧が (females) と印刷されている | 「green/aqua (females)」→ green/aqua (males)；「aqua (females)」→ aqua (males) |
| p.648 | D aqua/SL recessive mutant × SL recessive mutant D green/aqua type 2 | (males) が抜けている | 「SL recessive mutant aqua」→ SL recessive mutant aqua (males) |
| p.653 | D green/turquoise type 1/SL recessive mutant × green/turquoise | メスの行の括弧が (males) と印刷されている（p.639 と同じ位置） | 「SL recessive mutant D green/turquoise type 2 (males)」→ SL recessive mutant D green/turquoise type 2 (females) |
| p.653 | D green/turquoise type 2/SL recessive mutant × green/turquoise | オスの行 2 つの括弧が (females) と印刷されている（p.640 と同じ位置） | 「green/turquoise (females)」→ green/turquoise (males)；「turquoise (females)」→ turquoise (males) |
| p.653 | D green/turquoise type 2/SL recessive mutant × D green/turquoise type 2 | 「1.505% SL recessive mutant D green (females)」が 2 回印刷されている（行の重複） | 「SL recessive mutant D green (females)」の行が 2 回ある |
| p.661 | D turquoise/SL recessive mutant × SL recessive mutant D green/turquoise type 2 | (males) が抜けている（p.648 と同じ位置） | 「SL recessive mutant turquoise」→ SL recessive mutant turquoise (males) |
| p.666 | D green/blue type 1/SL recessive mutant × green/blue | メスの行の括弧が (males) と印刷されている（p.639 と同じ位置） | 「SL recessive mutant D green/blue type 2 (males)」→ SL recessive mutant D green/blue type 2 (females) |
| p.666 | D green/blue type 2/SL recessive mutant × green/blue | オスの行 2 つの括弧が (females) と印刷されている（p.640 と同じ位置） | 「green/blue (females)」→ green/blue (males)；「blue (females)」→ blue (males) |
| p.674 | D blue/SL recessive mutant × SL recessive mutant D green/blue type 2 | (males) が抜けている（p.648 と同じ位置） | 「SL recessive mutant blue」→ SL recessive mutant blue (males) |
| p.679 | DD green/SL recessive mutant/orange face × orange face DD green | orange face green/SL recessive mutant (males) と印刷（DD が抜けている） | 「orange face green/SL recessive mutant (males)」→ orange face DD green/SL recessive mutant (males) |
| p.690 | D green/aqua type 1/mutant × D green/mutant | 「.375%」と印刷（先頭の 5 が欠けている） | mutant green/aqua は 5.375% |
| p.696 | DD green/turquoise/mutant × D green/turquoise type 1/mutant | 行が 1 つ抜けている（0.875% D green/turquoise type 2） | 正: 0.875% D green/turquoise type 2 |
| p.700 | D green/blue type 1/mutant × D green/mutant | 「.375%」と印刷（先頭の 5 が欠けている。p.690 と同じ位置） | mutant green/blue は 5.375% |
| p.705 | green/mutant/orange face × DD green/mutant/orange face | 2 行に「probability of possibility of」と余分な語、1 行は「625%」（小数点が無い） | 正: 12.5% D green/orange face；正: 25% D green/mutant/orange face；mutant D green は 6.25% |
| p.707 | SF pale headed D green/mutant × mutant D green | 「SF pale headed D green」と印刷（mutant が抜けている） | 「SF pale headed D green」→ SF pale headed mutant D green |
| p.712 | DD green/opaline/mutant × mutant DD green | 「mutant green/opaline (males)」と印刷（DD が抜けている） | 「mutant green/opaline (males)」→ mutant DD green/opaline (males) |
| p.712 | green/opaline/mutant × opaline mutant green | 見出しは green × green なのに、行は 8 つとも DD green と印刷されている | 「DD green/opaline/mutant (males)」→ green/opaline/mutant (males)；「mutant DD green/opaline (males)」→ mutant green/opaline (males)；「opaline DD green/mutant (males)」→ opaline green/mutant (males)；「opaline mutant DD green (males)」→ opaline mutant green (males)；「DD green/mutant (females)」→ green/mutant (females)；「mutant DD green (females)」→ mutant green (females)；「opaline DD green/mutant (females)」→ opaline green/mutant (females)；「opaline mutant DD green (females)」→ opaline mutant green (females) |
| p.712 | mutant D green/opaline × opaline mutant D green | 「mutant DD opaline green (females)」と語順が崩れている | 「mutant opaline green (females)」→ opaline mutant DD green (females) |
| p.713 | opaline mutant D green × opaline mutant D green | 「2.5%」と印刷（1 が欠けている） | opaline mutant DD green (females) は 12.5% |
| p.713 | SF dominant mutant DD green × D aqua | DD の個体に type1 が付いている | 正: 25% SF dominant mutant DD green/aqua |
| p.713 | SF dominant mutant D green × aqua | ダークの無い個体に type 1 が付いている | 「SF dominant mutant green/aqua type 1」→ SF dominant mutant green/aqua |
| p.713 | SF dominant mutant D green × D aqua | 「D green/aqua type 1」が 2 回印刷されている（2 つ目は type 2） | 「D green/aqua type 1」→ D green/aqua type 2 |
| p.713 | SF dominant mutant D green × DD aqua | DD の個体に type 2 が付いている | 「SF dominant mutant DD green/aqua type 2」→ SF dominant mutant DD green/aqua |
| p.713 | SF dominant mutant green × D aqua | ダークの無い個体に type2 が付いている | 「SF dominant mutant green/aqua type 2」→ SF dominant mutant green/aqua |
| p.714 | SF dominant mutant D green/aqua type 1 × D green/aqua type 1 | 「SF dominant mutant green/aqua type 2」と印刷（D が抜けている） | 「SF dominant mutant green/aqua type 2」→ SF dominant mutant D green/aqua type 2 |
| p.716 | SF dominant mutant D green/aqua type 1 × SF dominant mutant D green/aqua type 2 | 「4.475%」と印刷（4.745% の数字の入れ替わり。p.726・736 と同じ位置） | DF dominant mutant D aqua は 4.745% |
| p.716 | SF dominant mutant D green/aqua type 2 × SF dominant mutant D green/aqua type 1 | 「4.475%」と印刷（4.745% の数字の入れ替わり） | DF dominant mutant D aqua は 4.745% |
| p.717 | SF dominant mutant D green/aqua type 2 × SF dominant mutant aqua | 2 行が「21%」と印刷（21.5%） | SF dominant mutant green/aqua は 21.5%；SF dominant mutant D aqua は 21.5% |
| p.718 | DF dominant mutant DD green × D green/aqua type 1 | 見出しの母が「D green type 1」と印刷（/aqua が抜けている） | （見出しの読み替えだけ） |
| p.718 | DF dominant mutant DD green × D green/aqua type 2 | 見出しの母が「D green type 2」と印刷（/aqua が抜けている） | （見出しの読み替えだけ） |
| p.723 | SF dominant mutant DD green × D turquoise | DD の個体に type1 が付いている（p.713 と同じ位置） | 「SF dominant mutant DD green/turquoise type 1」→ SF dominant mutant DD green/turquoise |
| p.723 | SF dominant mutant DD green × D green/turquoise type 2 | 「SF dominant mutant D green/type 1」と印刷（turquoise が抜けている） | 「SF dominant mutant D green」→ SF dominant mutant D green/turquoise type 1 |
| p.723 | SF dominant mutant D green × turquoise | ダークの無い個体に type 1 が付いている（p.713 と同じ位置） | 「SF dominant mutant green/turquoise type 1」→ SF dominant mutant green/turquoise |
| p.723 | SF dominant mutant D green × D turquoise | 「D green/turquoise type 1」が 2 回印刷されている（2 つ目は type 2。p.713 と同じ位置） | 「D green/turquoise type 1」→ D green/turquoise type 2 |
| p.723 | SF dominant mutant D green × DD turquoise | DD の個体に type 2 が付いている（p.713 と同じ位置） | 「SF dominant mutant DD green/turquoise type 2」→ SF dominant mutant DD green/turquoise |
| p.723 | SF dominant mutant green × D turquoise | ダークの無い個体に type2 が付いている（p.713 と同じ位置） | 「SF dominant mutant green/turquoise type 2」→ SF dominant mutant green/turquoise |
| p.724 | SF dominant mutant D green/turquoise type 1 × D green/turquoise type 1 | 「SF dominant mutant green/turquoise type 2」と印刷（D が抜けている。p.714 と同じ位置） | 「SF dominant mutant green/turquoise type 2」→ SF dominant mutant D green/turquoise type 2 |
| p.726 | SF dominant mutant D green/turquoise type 1 × SF dominant mutant D green/turquoise type 2 | 「4.475%」と印刷（4.745% の数字の入れ替わり） | DF dominant mutant D turquoise は 4.745% |
| p.727 | SF dominant mutant D green/turquoise type 2 × SF dominant mutant turquoise | 2 行が「21%」と印刷（21.5%。p.717 と同じ位置） | SF dominant mutant green/turquoise は 21.5%；SF dominant mutant D turquoise は 21.5% |
| p.728 | DF dominant mutant DD green × D green/turquoise type 1 | 見出しの母が「D green type 1」と印刷（/turquoise が抜けている） | （見出しの読み替えだけ） |
| p.728 | DF dominant mutant DD green × D green/turquoise type 2 | 見出しの母が「D green type 2」と印刷（/turquoise が抜けている） | （見出しの読み替えだけ） |
| p.734 | SF dominant mutant DD green × D blue | DD の個体に type1 が付いている（p.713 と同じ位置） | 正: 25% SF dominant mutant DD green/blue |
| p.734 | SF dominant mutant DD green × D green/blue type 2 | 「SF dominant mutant D green/type 1」と印刷（blue が抜けている。p.723 と同じ位置） | 正: 3.5% SF dominant mutant D green/blue type 1 |
| p.734 | SF dominant mutant D green × blue | ダークの無い個体に type 1 が付いている（p.713 と同じ位置） | 「SF dominant mutant green/blue type 1」→ SF dominant mutant green/blue |
| p.734 | SF dominant mutant D green × D blue | 「D green/blue type 1」が 2 回印刷されている（2 つ目は type 2。p.713 と同じ位置） | 「D green/blue type 1」→ D green/blue type 2 |
| p.734 | SF dominant mutant D green × DD blue | DD の個体に type 2 が付いている（p.713 と同じ位置） | 「SF dominant mutant DD green/blue type 2」→ SF dominant mutant DD green/blue |
| p.734 | SF dominant mutant green × D blue | ダークの無い個体に type2 が付いている（p.713 と同じ位置） | 「SF dominant mutant green/blue type 2」→ SF dominant mutant green/blue |
| p.735 | SF dominant mutant D green/blue type 1 × D green/blue type 1 | 「SF dominant mutant green/blue type 2」と印刷（D が抜けている。p.714 と同じ位置） | 「SF dominant mutant green/blue type 2」→ SF dominant mutant D green/blue type 2 |
| p.737 | SF dominant mutant D green/blue type 2 × SF dominant mutant blue | 2 行が「21%」と印刷（21.5%。p.717 と同じ位置） | SF dominant mutant green/blue は 21.5%；SF dominant mutant D blue は 21.5% |
| p.738 | DF dominant mutant DD green × D green/blue type 1 | 見出しの母が「D green type 1」と印刷（/blue が抜けている） | （見出しの読み替えだけ） |
| p.738 | DF dominant mutant DD green × D green/blue type 2 | 見出しの母が「D green type 2」と印刷（/blue が抜けている） | （見出しの読み替えだけ） |
| p.749 | SF pale headed SF dominant mutant D green × SF pale headed SF dominant mutant D green | 3 行のダークが違って印刷されている（green の行 2 つに D、DD green の行 1 つに D） | 「SF pale headed DF dominant mutant D green」→ SF pale headed DF dominant mutant green（3.125%）；「SF pale headed DF dominant mutant D green」→ SF pale headed DF dominant mutant DD green（3.125%）；正: 1.562% DF pale headed DF dominant mutant green |
| p.752 | SF dominant mutant SL recessive mutant D green × SF dominant mutant D green | 「green SL recessive mutant (females)」と語順が崩れている | 正: 3.125% SL recessive mutant green (females) |
| p.758 | SF pale headed SF dominant mutant green × SF dominant mutant green | 「SF pale headed」とだけ印刷（green が抜けている） | 正: 12.5% SF pale headed green |

## 誤植の型（まとめ）

| 型 | 例 |
|---|---|
| 性別の括弧の取り違え | メスの行に `(males)`（p.639・653・666）、オスの行に `(females)`（p.640・653・666） |
| 性別の括弧の脱落 | `SL recessive mutant aqua`（p.648）、turquoise（p.661）、blue（p.674） |
| 数字の欠け | `.375%`（5.375%。p.690・700）、`625%`（6.25%。p.705）、`2.5%`（12.5%。p.713）、`21%`（21.5%。p.717・727・737） |
| 数字の入れ替わり | `4.475%`（4.745%。p.716・726・736 の 6 表） |
| ダークの脱落・付け違い | `D`・`DD` の脱落（p.679・712・714・724・735）、green の行に `D`（p.749） |
| type の付け違い | ダークの無い個体・DD の個体に type（p.713・723・734）、type 1 が 2 回（2 つ目は type 2） |
| 語の脱落・余分な語 | `mutant`・`green`・`turquoise`・`blue` の脱落、`SL` の重複（p.640）、`probability of possibility of`（p.705） |
| 行の重複・脱落 | 同じ行が 2 回（p.653）、1 行が無い（p.696） |
| 見出しと行の食い違い | 見出しは green × green、行は全て DD green（p.712） |
| 見出しの数字の取り違え | type 2 × type 2 の見出しに type 1 × type 1 の数字（p.721・731・741） |

## 誤植ではないもの（紛らわしい点）

- 付録 XVI（p.748 など）は、行の中で `SF dominant mutation` と書く（見出しは `mutant`）。表記ゆれとして同じ語に読んだ。
- 付録は `green/mutant/aqua` のように、スプリットの順を入れ替えて書くことがある。同じ個体の別の書き方として読んだ。
- p.551 と pp.554–555 は、バイオレット 1 因子のグリーンを「野生型とはっきり違う」とも「D green とほとんど同じ」とも書く。何と比べるかの違いで、矛盾ではない。

## 限界

- 付録で目で読んだのは、OCR が読めなかった行・計算と合わなかった行だけ。同じ表のほかの行は、OCR の読み取りが計算と一致したことに依る。
- 計算と一致する形の誤植（もしあれば）は、この方法では見つからない。
- 本文の表・写真のキャプションは、計算例として使った箇所しか点検していない。
- 頁番号は印刷の頁番号。

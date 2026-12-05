# 原典照合の監査記録: Lovebirds Compendium（2026-12-04）

対象の書籍: Van den Abeele, D. (2016). *Lovebirds Compendium – genus Agapornis*（769 頁の PDF。利用者から提供）。
照合の方法: 全頁を文字起こし（tesseract 5.3.4）して検索し、数値・交配式・表は該当頁の画像で確かめた。画像で確かめた頁は各項に「画像」と書く。
頁番号は書籍に印刷された番号。引用は該当箇所の短い句だけにとどめる。規則ごとの典拠と証拠水準は `docs/evidence.md`。

- 監査の対象コミット: `d06c3dc`（この監査の直前）
- 監査で入れた修正のコミット: この記録と同じコミット（末尾の「修正」参照）。先行して `b896c79`（cin–op 33%）、`187c7c0`（dark–blue 14%）、`26defc4`・`746c794`・`d06c3dc`（逆推定と国際名）

判定の分類: 1 確定バグ / 2 科学的欠落 / 3 数理モデルの仮定 / 4 表示・説明 / 5 原典の誤記 / 6 OCR の誤認識 / 7 対応済み / 8 科学的未解明 / 9 根拠不足

## 判定の一覧

| ISSUE | 判定 | 要点 |
|---|---|---|
| 01 組換え率の典拠 | 7（対応済み）＋ 9 | Z の3つの値は p.231 どおり。**dark–blue は p.231 の 7% ではなく p.294 の 14%**（指示書の表は p.231 だけを見ている）。どの値も、観察数・測り方・一次研究は書かれていない |
| 02 Z の3座位の不整合 | 3（利用者の判断: 出典に従う） | 実装は「3つの文献値を同時に満たす」型（二重組換え 0%）。直接の実測ではないことを、結果の前提として表示するようにした |
| 03 ino・pallid・pale の座位 | 7 ＋ 8 | ino と pallid は同じ座位の複対立遺伝子として実装済み。pale は実装していない（出典でも未確定） |
| 04 Rubino と命名 | 7 | Rubino という座位も色名も無い。opaline と ino の組み合わせとして扱っている |
| 05 pp.429–430 の表の矛盾 | 5 | **原典の誤記と確認（画像）。** p.429 右段の表は見出しが cis、数値が trans。実装は正しい値を出す。独立に計算した値で回帰テストを足した |
| 06 DD どうしの交配 | 4（1件は確定バグ） | HealthGuardian に警告あり。**PathFinder はオリーブの計画を「オリーブ × オリーブ」と表示していた**（意図は1因子どうし）。表示を直し、警告を足した |
| 07 INO による隠蔽 | 7 ＋ 8 ＋ 9 | 変異ごとに判定（下の表）。ダークは隠蔽、ドミナントパイドは熟練者には分かる、バイオレット・ファロー・ダイリュート・マーブルドは直接の記述なし |
| 08 逆推定の限界 | 7 ＋ 3 | ダーク1因子の見分けは逆推定で確定しないよう修正済み。Anticipation は実装に入っていない |
| 09（新規）cinnamon-ino turquoise | 8 | 出典は「通常の ino turquoise と見分けるのがとても難しい」とする。色の定義は別の色のまま（記録だけ） |
| 10（新規）cin–ino の率の書き方 | 9 | 出典自身が「said to be barely 3%」と書く（伝聞の形） |
| 11（新規）付録の交配表 | 7（一致）＋ 9 | 照合できた 831 表のうち 825 表が一致。6 表は見出しと行が合わず、原因は未確定 |
| 12（新規）ペールヘッドの遺伝様式 | 1（修正済み） | 出典は不完全優性（SF / DF）。実装は常染色体劣性だった。オレンジフェイスは出典どおり劣性のまま |

## ISSUE-01: 組換え率の典拠

- p.231（画像）: "Cinnamon and SL ino: 3%"・"Cinnamon and opaline: 33%"・"SL ino and opaline: 30%"・"Dark factor and blue: 7%"。p.428 も Z の3つを同じ値で挙げ、pale については "still need to be determined" とする。
- p.294（画像）: "a 14% possibility of crossing-over, so 86% link gametes compared to 14% crossing-over gametes"。pp.294–295 の表とバイオレットの章（pp.555–560）の表は、すべて 14% で計算した値。p.231 の 7% は組換え型の片方の種類の割合。**指示書の表（Dark–Blue 7%）は p.231 だけに基づいていて、出典全体とは合わない。**
- 実測か推定か: どの値にも、観察した個体数・世代数・測り方の記載は無い。p.441 は cin–ino を "said to be barely 3%" と伝聞の形で書く。p.442 は距離を "barely 3 centiMorgan" と書き、乗換えの割合と同じ数として扱っている。
- 参考文献（pp.625–637）: 乗換え・連鎖の測定を扱う文献は、文字起こしの検索では見つからなかった（crossing / linkage / recombination の語が無い）。**一次の測定原典には遡れていない。**
- 付録（pp.638–763）: 交配表の集まり。2026-12-05 に照合した（下の「付録の交配表の照合」）。
- Aqua・Turquoise への適用: 出典は aqua を "an allele of the bl-locus" とし（p.300）、aqua・turquoise でも D green/aqua の type 1 / type 2 を同じ扱いにする。blue と同じ座位の対立遺伝子なので、ダークとの距離は同じという扱いは出典に沿う。ただし A. roseicollis に真のブルーは無い（p.552）。
- 他種からの転用: 出典は p.231 で「ラブバードで分かっている」値として挙げる。種ごとの内訳は書かれていない。ダーク因子の計算例は属全体（blue は personatus など）について書かれていて、roseicollis だけで測った値とは書かれていない。
- 実装: `genetics.php:234`（`RECOMBINATION_RATES` = 0.03 / 0.30 / 0.33 / 0.14）。

## ISSUE-02: Z の3座位の組換えモデル

- 観察値: 無し（出典に原データなし）。
- 文献の値: 3%・30%・33%。
- モデルから導く値: 乗換えが区間ごとに独立なら cin–op は 31.2%、二重組換えは 0.9%。3つの文献値をそのまま満たすなら二重組換えは (3 + 30 − 33) ÷ 2 = 0%。
- 実装が採る値: 後者（`generateZLinkedMale`、`genetics.php:1782`）。配偶子は 組換えなし 67% / cin–ino だけ 3% / ino–op だけ 30% / 両方 0%、合計 100%。
- 33% は直接の観察か、足し算か: 出典からは決まらない。centiMorgan と乗換えの割合を同じ数で書いている（p.442）ので、地図距離の足し算である可能性は残る。二重組換え・干渉についての記述は無い。
- 採否の理由: 出典の2座位の表（opaline–cinnamon: 16.75% / 8.25%、p.441）は 33% で書かれている。独立モデル（31.2%）はこの表を再現しない。どちらのモデルも、3座位がすべてヘテロの場合についてはデータが無い。そこで、2座位の結果はすべて文献値に合わせ、**3座位がすべてヘテロのオスが入る計算では、結果が「二重組換え 0%」という未確認の値に依存することを前提として表示する**（`z_double_crossover`、`genetics.php:3335`）。二重組換えが起きないと主張するものではない。
- 影響の大きさ: 3座位ヘテロのオスの配偶子で、両端だけ組み換わった型（例 `cin|ino|op` を cis-trans 混合の親から得る型）が 0% か 0.45% ずつかの違い。2座位までの計算と、PathFinder の計画（変異を1つずつ足す）は影響を受けない。
- 検算: `scripts/ref-check` が、対ごとの組換え率 3%・30%・33%、配偶子の合計 1、Z の全ハプロタイプの組 936 通りを確かめる。

## ISSUE-03: SL ino・pallid・pale

- p.427: "SL ino and pallid are definitely alleles of each other"。p.428: pale が SL ino の対立遺伝子かは "still not entirely certain"。
- 実装: ino 座位のアレルは `+`・`pld`・`ino`（`genetics.php` LOCI）。pallid と ino は同じ座位なので、あいだの組換えは計算に無い。`pldino` はオスだけ（メスの入力はエラー）、見た目は中間の色 Pallidino（出典 pp.397–399 "an intermediate colour"、"clearly have a paler colour than the normal pallids"）。**2026-12-05 に修正**: 以前は pld を優位として `pldino` をパリッドと同じ見た目にしていた。`ALLELE_DOMINANCE` を空にし、名前 Pallidino・国際名 pallidino を足した。
- pale: 実装していない（`docs/ssot.md` 4節）。未確定の規則を確定として扱っている箇所は無い。
- 2016 年以降の研究: OGVZW の記事（Van den Abeele, 2017, "Agapornis roseicollis pale?"）が、roseicollis の pale を SL ino の対立遺伝子と考える試験交配を報告している（1つがいの結果）。査読論文は確認していない。水準 C。

## ISSUE-04: Rubino と命名

- p.229・p.428: opaline-SL ino は乗換えで成り立つ組み合わせで、"rubino" は古い呼び名。国際名は変異名をハイフンでつなぐ。
- 実装: `rubino` という座位・色キー・名前は無い（コード全体を検索）。opaline + ino は色キー `opaline_lutino` など、国際名 "opaline ino green"。命名の順（opaline → cinnamon → ino）は `INTL_NAME_PARTS`（`genetics.php:426`）で、出典の例（opaline-cinnamon、cinnamon-SL ino）と合う。
- 残る点: 国際名はハイフンでなく空白でつないでいる（"opaline ino green"。出典は "opaline-SL ino green"）。別名（rubino・lacewing）から色を引く辞書は無い。`genetics.php` の連鎖の相の推定に、色名の文字列 `lacewing` を探す古い処理が残っている（色キーに lacewing は無いので一致しない。未修正、次の課題）。

## ISSUE-05: pp.429–430 の表（原典の誤記）

画像で確認した内容:

| 頁・位置 | 見出し | 数値 | 判定 |
|---|---|---|---|
| p.429 左段 | green/opaline/SL ino × green（スラッシュ＝別々の染色体、trans） | 親型 17.5%、組換え型 7.5% | 正しい |
| p.429 右段 | green/opaline-SL ino × green（ハイフン＝同じ染色体、cis） | 左段と同じ並び（green/SL ino 17.5% など） | **誤記。** cis なら逆になる。直前の文は「back-crossing で SL ino のメスも出る」と cis のオスの話をしている |
| p.430 右段 | green/opaline-SL ino × green | green 17.5%、green/SL ino 7.5%、green/opaline 7.5%、green/opaline-SL ino 17.5%（メスも同じ比） | 正しい |

- OCR の誤認識ではない（画像で数値と見出しを確認）。見出しのハイフンとスラッシュも画像で確認した。
- 独立の計算: 父の配偶子は親型 (1 − 0.30) ÷ 2 = 35% ずつ、組換え型 0.30 ÷ 2 = 15% ずつ。雌雄半々で 17.5% と 7.5%。
- 実装: 正しい値を出す（修正不要）。回帰テスト `debug_test.php` Test 22-34 は、出典の誤った表ではなく、この独立の計算値を使う。p.430 左段の表（trans のオス × opaline のメス）も同じテストで確かめた。
- 連鎖相の保存・継承: `scripts/browser-test`（登録 → 保存 → 編集 → エクスポート → インポート）と `scripts/ref-check`（4世代）で確認済み。FamilyEstimatorV3 は連鎖を使わない（相を推定しない）。PathFinder の検算は子のハプロタイプをそのまま次の親に渡す。

## ISSUE-06: ダーク2因子どうしの交配

- p.277: "The combination of two birds with both a double dark factor must be avoided"。理由は羽の構造（羽枝の間隔、羽小枝のかみ合わせ）で、同じ段落に "It cannot be said that this mutation produces weaker young" とある。勧めは DD × ダークなし、DD を作るなら D × D。
- 実装:
  - HealthGuardian: DD × DD に警告 `DARK_DF_ACCUMULATION`（`guardian.js:383`、重さ moderate）がある。文言は「体格が小さくなるおそれ」。出典の理由は羽の質と体格（"plumage and size will be better"）で、致死・虚弱ではない。文言は変えていない。
  - **PathFinder（確定バグ、表示）**: オリーブなど DD が目標の計画で、1因子どうしの交配を「オリーブ（SF 個体）× オリーブ（SF 個体）」と、目標の色名で表示していた。さらに2段目に「DF 個体 × 任意のメス → 目標」という、DD の目標では成り立たない交配を出していた。→ 1因子の色（ダークグリーン）で表示し、2段目を削除、警告 `pf_warning_dd_pairing`（11言語）を追加（`genetics.php:4270`・`4109`）。
- 分離: 遺伝的に成り立つか（DD × DD → 100% DD）は交配計算が出す。勧めるかどうかは警告で示す。
- 追加の研究: DD どうしの交配の観測データは見つけていない。

## ISSUE-07: SL ino による他の変異の隠蔽（変異ごと）

| 変異 | 判定 | 出典と要点 | 水準 | 実装 |
|---|---|---|---|---|
| ダーク因子 | 体色では隠蔽、腰の青みに残る | p.264 "not visible by looking at the colour"、pp.387–388（残った色素で腰に青み、ダークで強まる） | B | `COLOR_LOCI_HIDDEN_BY_INO = ['dark']`（`genetics.php:395`） |
| バイオレット | 根拠不足 | Compendium に直接の記述なし。AGASSCOM は「見えない」（水準 C） | C | 同じ色にまとめない。逆推定で結論しない |
| オパーリン | 隠蔽されない | pp.428–430: opaline-SL ino は別の表現型として扱われ、aqua・turquoise での見た目も書かれている | B | 別の色（`opaline_lutino` など） |
| シナモン | 部分的 | p.267 "clearly recognizable"。ただし p.445 は cinnamon-SL ino turquoise を通常の ino turquoise と "very difficult to distinguish" とする | B | 別の色（シナモンイノ）。ターコイズ系での見分けにくさは記録だけ |
| ドミナントパイド | 部分的（熟練者には分かる） | p.503: 組み合わせは勧めない（"characteristics of both mutations will disappear"）。一方で、実物の dominant pied SL ino green は "clearly noticeable to the trained eye"（マスクが小さい、風切の外弁が黄色） | B（1例） | 逆推定で結論しない |
| マーブルド（edged）・ダイリュート | 根拠不足 | p.503 がドミナントパイドとの組み合わせについて「特徴が消える」と書くだけ。INO との組は p.266 の一般の記述だけ | B（一般） | 逆推定で結論しない |
| ペールファロー・ブロンズファロー | 根拠不足 | p.483 "Combinations of pale fallow with other eumelanin mutations are pointless"。見た目の記述なし | B（一般） | 逆推定で結論しない |
| レセッシブパイド | 根拠不足 | INO との組の記述なし | D | 逆推定で結論しない |
| オレンジフェイス・ペールヘッド（サイタシン系） | 隠蔽されない（機構から） | pp.387–388: INO では黄色と赤のサイタシンだけが見える。直接の観察の記述は探していない | B（機構） | 別の色（`orangefaced_lutino` など） |

- 色素の仕組みからの推測と、実物で確かめられたことの区別: 実物についての記述があるのは、ダーク（p.264）とドミナントパイド（p.503 の1羽）だけ。
- 隠蔽された変異は遺伝子型から消していない（`debug_test.php` Test 22-33 の最後の検査）。

## ISSUE-08: 逆推定の限界

- p.277: ダーク1因子は腰の色・緑の中の青み・風切の外弁で見分けるが、大型のタイプでは差が "minimally noticeable"。
- 実装: グリーン系の「ダーク1因子」の色名は逆推定で `Dd` か `dd`（確信度 50）。「グリーン」と入力された個体は `dd` 100% のままで、**1因子を見落としている可能性は反映していない**（モデルの仮定。濃さの欄で明示できる）。
- Anticipation（p.233）: 著者が "I personally suspect" と書く仮説。実装には入っていない。ターコイズは固定の表現型として扱う。

## 付録の交配表の照合（pp.638–763、2026-12-05。読み取りを作り直して再実施）

- 資料: 利用者から提供された付録の文字起こし（126 頁、約 48,000 行。先頭の注記によれば、ダークの D / DD の表記を文脈から直してあり、画像で確かめたのは p.638 だけ）。手元の PDF は頁の画像が 650 × 904 画素（79 ppi）で、3段組みの本文の数字は画像からは読めない。**太字の見出しは 4 倍に拡大すれば読める**。
- 方法: `scripts/appendix-check`。「親 × 親」の見出しと「N% probability of 子」の行を遺伝子型に直し、本番の交配計算（`scripts/ref-dump.php` 経由）と比べる。付録の置き換え語は、SL recessive mutant・opaline → オパーリン、autosomal recessive mutant → ダイリュート、SF / DF dominant mutant → ドミナントパイド、SF / DF pale headed → ペールヘッド、orange face → オレンジフェイス、aqua・turquoise・blue → パーブルー座位の変異アレル1つ、として計算した。
- 文字起こしの誤読の直し方（**計算結果は見ない**）:
  - 見出し・行の折り返しをつなぐ（行末の `/` が落ちた折り返し、行末ハイフンを含む）。
  - 名前は、付録の凡例の語に1文字違いの語、`/` が別の字（i・l・V・!）に化けた・落ちた箇所、D が色の語にくっついた箇所（`Dgreen`）だけを直す。
  - 数字は、表の和が 100 にならないときに限り、先頭の 4↔1 の誤読・小数点の脱落の候補のうち「文字起こしによく出る値」で、和が 100 になる組が1通りのものを採る（「読み直し」として別に数える）。
- 結果（最初の実施では、照合できた表は 831、一致 825、不一致 6 だった）:

| 区分 | 表の数 |
|---|---|
| 文字起こしから取り出した表 | 2,864 |
| 全行を照合（名前も数字も読めた） | 1,856（一致 **1,852**、不一致 4） |
| 数字を和の制約で読み直して全行を照合 | 329（一致 **329**、不一致 0） |
| 全行を照合できた表の計 | **2,185（76%）**。一致 2,181、不一致 4（4 表とも原典の誤植。下） |
| 見出しの記述が成り立たない（type があるのにダーク1因子でない） | 22（21 表は原典の誤植、1 表は文字起こしの誤り。下） |
| 読めた行だけを照合（部分。表として合ったとは数えない） | 561 表。読めた行が全て一致 297 表、1行以上が不一致 264 表 |
| 照合できない | 96（親の名前が読めない 61、読めた行が無い 23、行が無い 9、親の相が決まらない 2、見出しが読めない 1） |

- 部分照合の行: 一致 5,997 行、不一致 576 行。不一致の行の内訳は、本の数字と計算値が1文字違い（42.5 と 12.5、4.75 と 1.75 などの誤読の型）376 行、計算に無い子（名前の誤読か、見出しの食い違い）161 行、その他 39 行。**この 576 行は、誤読か原典の誤りかを1行ずつは確かめていない**（数字は画像から読めない）。
- 全行が一致した表は 125 頁（p.638〜p.763）にまたがり、付録 I〜XVIII のすべての型を含む。
- **dark–blue の率**: 付録の表の値は、すべて組換え率 14% の値（43% と 7% を 2・4・8 で割った値と、その積）。14% への修正（`187c7c0`）を付録全体が裏づける。

### 前回「未確定」とした 6 表の判定

| 頁 | 見出し | 判定 | 根拠 |
|---|---|---|---|
| p.648・661・663 | `… x SL recessive mutant D green` ＋次の行 `aqua type 2` など | **文字起こしの折り返し**（読み取りの問題） | 行末の `/` が落ちた折り返しをつなぐと、全行が計算と一致 |
| p.718・728・738 | `DF dominant mutant D green x DD green` | **原典の誤植** | 頁の画像で、見出しがこのとおり印刷されていることを確認。行には `DD green/aqua`（/turquoise・/blue）の子がいる。母に `/aqua` を足すと全行が一致。3つの付録の同じ位置（著者が表を写して作ったことと整合） |

### 新しく分かった原典の誤植（頁の画像で見出しを確認）

| 頁 | 印刷されている見出し | 内容 | 確認 |
|---|---|---|---|
| p.716・726・737 | `SF dominant mutant green/aqua type 2 x SF dominant mutant DD green/aqua` など 4 表 | 父の `D` が落ちている（type はダーク1因子の個体にしか付かない）。`D` を補うと、読めた行は全て一致（p.737 は全行一致） | 画像（3 頁とも） |
| p.719・729・740 | `DF dominant mutant D green/aqua type 1 x SF dominant mutant green/aqua type 1` など 17 表 | 母の `D` が落ちている。`D` を補うと、7 表は全行一致、3 表は読めた行が全て一致、7 表は行に誤読があり1か所の変更では合わない | 画像（各頁 1〜2 表。同じ頁の残りの表は同じ型だが、1表ずつは見ていない） |
| p.731 | `DF dominant mutant D green/turquoise type 2 x DF dominant mutant D green/turquoise type 2` | 見出しは type 2 × type 2 と印刷されている。行の数字（文字起こし）は type 1 × type 1 の値（グリーン 0.49%、DD グリーン 18.49% など、10 行とも）。両親の type を入れ替えると全行一致 | 見出しは画像。数字は文字起こしだけ |
| p.718 ほか | `DF dominant mutant DD green x D green type 1` | 母の `/aqua` が落ちている（`D green type 1`）。文字起こしでも「親の名前が読めない」に入っている | 画像（p.718・728） |

- p.642 の `… x SL recessive mutant DD green/aqua type 1`: 頁の画像では `D green/aqua type 1`。**文字起こしの D / DD の補正の誤り**（原典は正しい）。`DD` を `D` にすると全行一致。
- これらは本番の計算の誤りを示さない: どの表も、見出しを1か所直すと行が計算と合う。逆に、見出しのとおりに計算した値は本の行と合わない。
- 限界: 数字そのものは画像で確かめられない（79 ppi）。照合は文字起こしの数字に依る。高解像度の原本があれば、部分照合の 561 表と照合できない 96 表を確定できる。

## 新規: ペールヘッドとオレンジフェイスの遺伝様式（2026-12-05 に修正）

- ペールヘッド: 出典 p.325 "The inheritance of pale headed is 'incomplete dominant'"。SF と DF を区別し、p.327 は `SF pale headed green × green` を 50% green / 50% SF とする。付録（V・X・XVI・XVIII）も SF / DF pale headed で表を作る。
  - 実装は `type: AR` だった（1因子は見た目に出ないスプリット扱い）。**`AID`（不完全優性）に修正した**（`genetics.php` LOCI）。1因子は独自の見た目・名前（SF Pale Headed、国際名 SF pale headed / DF pale headed）。色の定義の 12 色は2因子。アレルの表記は変えていない。回帰テスト `debug_test.php` Test 22-35。
- オレンジフェイス: 出典 p.319 は、優性とする文献を「理屈の上では正しい」としつつ、ヘテロの特徴はグリーンの個体でしかはっきり見えず経験が要るので、"the orange face factor is considered autosomal recessive in Europe" と書く。付録もスプリット（/orange face）で表を作る。
  - 実装は `type: AR`。**出典の扱いと同じなので変えていない。** 前回の報告で「オレンジフェイスも出典と合っていない」と書いたのは、p.325 の一文（ヘテロも見分けられる）だけを見た早合点で、誤りだった。

## 座位ごとの遺伝様式（独立検算の表 `REF_MODES` の典拠。2026-12-05 に頁の画像で照合）

`scripts/ref-check` の `REF_MODES` は、本番の `LOCI` の `type` を読まずに、下の文から書いた。照合は、PDF の頁を 200 dpi で描画し、該当の行を切り出して目で読んだ。判定はすべて「本番と一致」。水準は B（原典の頁で確認。測定の詳細は書かれていない）。

| 座位 | 頁 | 原文（短い引用） | 様式 |
|---|---|---|---|
| parblue（aqua） | p.299 | "This mutation is an allele of the bl-locus and inherits autosomal recessive." | 劣性・複対立 |
| parblue（turquoise） | p.311 | "This turquoise mutation inherits autosomal recessive and is an allele of the bl-locus." | 劣性・複対立 |
| parblue（aqua × turquoise） | p.313 | "do not produce green birds split aqua and turquoise, but an intermediate colour" | 別の見た目 |
| dark | p.276 | "a bird can never be split for a dark factor since the inheritance is autosomal incomplete dominant" | 不完全優性 |
| violet | p.551 | "Violet is an autosomal incomplete dominant mutation" | 不完全優性 |
| fallow_pale | p.483 | "which we call pale fallow. In this autosomal recessive mutation" | 劣性 |
| fallow_bronze | p.477 | "The bronze fallow phenotype results because of an autosomal recessive mutation" | 劣性 |
| pied_dom | p.501 | "no clear visual difference between single factored and double factored pied birds. Hence this mutation is not considered as incomplete dominant but simply as dominant." | 優性 |
| pied_rec | p.514 | "The inheritance is of course autosomal recessive." | 劣性 |
| dilute | p.461 | "The inheritance of dilute is autosomal recessive." | 劣性 |
| edged（マーブルド） | p.452 | "Marbled is an autosomal recessive eumelanin mutation" | 劣性 |
| orangeface | p.319 | "the orange face factor is considered autosomal recessive in Europe" | 劣性 |
| pale_headed | p.325 | "The inheritance of pale headed is incomplete dominant" | 不完全優性 |
| ino（SL ino） | p.387 | "This SL ino or sex-linked recessive ino mutant" | 伴性劣性 |
| ino（pallid） | p.397 | "Pallid is an SL recessive mutation … This mutation is an allele of the SL ino gene." | 伴性劣性・複対立 |
| opaline | p.331 | "Opaline is a sex-linked recessive mutation" | 伴性劣性 |
| cinnamon | p.409 | "Cinnamon is a sex-linked recessive mutation" | 伴性劣性 |

注: 本番の `edged` 座位はマーブルド（p.452）にあたる。p.525 の "Dominant edged is an autosomal incomplete dominant mutation" は別の変異で、本番には座位がない。

## 原典の誤記・内部の食い違い（確認できたもの）

| 箇所 | 内容 | 確認 |
|---|---|---|
| p.429 右段の表 | 見出しは cis、数値は trans | 画像 |
| p.231 "Dark factor and blue: 7%" と p.294 "14%" | 同じ一覧の Z の値は配偶子全体に対する割合、dark–blue だけ片方の種類の割合 | 画像（p.231 は利用者提供の画像、p.294 は PDF） |
| 付録 p.716・718・719・726・728・729・731・737・738・740 | 見出しの誤植（`D` の脱落 21 表、`/aqua`・`/turquoise`・`/blue` の脱落、type の取り違え 1 表）。上の「付録の交配表の照合」 | 画像（見出し）。p.719・729・740 は各頁 1〜2 表 |
| p.551 と pp.554–555 | バイオレット1因子のグリーンを「野生型とはっきり違う」とも「D green とほとんど同じ」とも書く（矛盾ではなく、何と比べるかの違い） | 文字起こし |

## 独立検算と検証の実行結果

- `bash scripts/agent-check`: 結果はこの記録のコミットの本文とレポートに書く（実行したものだけ）。
- `scripts/ref-check` の対象: 配偶子の合計、2座位・3座位の組換え率、cis / trans の全ての組（Z 936 組、dark–blue 441 組）、複対立遺伝子（ino 座位の3アレル、parblue の3アレルを含む全数）、性染色体、多世代での相の継承、家系推定、PathFinder の計画の再現。エピスタシス（どの遺伝子型が同じ見た目か）は独立検算の対象外で、回帰テストだけが見ている。

## 修正（この監査で入れたもの）

| 対象 | 変更 | テスト |
|---|---|---|
| PathFinder の DD の計画（ISSUE-06） | 1因子の色で表示、成り立たない2段目を削除、警告を追加 | Test 22-34 |
| 3座位ヘテロのオス（ISSUE-02） | 前提 `z_double_crossover` を表示（11言語） | Test 22-34 |
| pp.429–430 の表（ISSUE-05） | 実装の変更なし。独立に計算した値の回帰テストを追加 | Test 22-34 |

## 未解明・未実施

- 組換え率の一次の測定（個体数・方法）: 出典に無く、遡れていない。
- 付録の交配表のうち、全行を照合できなかった 679 表（全 2,864 表の 24%）: 561 表は読めた行だけを照合（不一致の 576 行は誤読か原典の誤りかを1行ずつは未確認）、22 表は見出しが成り立たない（原典の誤植 21・文字起こしの誤り 1）、96 表は照合できない。数字は手元の PDF（79 ppi）からは読めず、高解像度の原本が要る。
- 写真とキャプションの照合: 未実施。
- INO × バイオレット・ファロー・ダイリュート・マーブルド・レセッシブパイドの個別の見た目: 直接の記述なし。
- D'Angieri (1997) の原著: 未入手。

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

## ISSUE-01: 組換え率の典拠

- p.231（画像）: "Cinnamon and SL ino: 3%"・"Cinnamon and opaline: 33%"・"SL ino and opaline: 30%"・"Dark factor and blue: 7%"。p.428 も Z の3つを同じ値で挙げ、pale については "still need to be determined" とする。
- p.294（画像）: "a 14% possibility of crossing-over, so 86% link gametes compared to 14% crossing-over gametes"。pp.294–295 の表とバイオレットの章（pp.555–560）の表は、すべて 14% で計算した値。p.231 の 7% は組換え型の片方の種類の割合。**指示書の表（Dark–Blue 7%）は p.231 だけに基づいていて、出典全体とは合わない。**
- 実測か推定か: どの値にも、観察した個体数・世代数・測り方の記載は無い。p.441 は cin–ino を "said to be barely 3%" と伝聞の形で書く。p.442 は距離を "barely 3 centiMorgan" と書き、乗換えの割合と同じ数として扱っている。
- 参考文献（pp.625–637）: 乗換え・連鎖の測定を扱う文献は、文字起こしの検索では見つからなかった（crossing / linkage / recombination の語が無い）。**一次の測定原典には遡れていない。**
- 付録（pp.638–765）: 交配表の集まり。小さい活字で文字起こしの質が低く、**数値の照合はしていない**（未実施）。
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

## 原典の誤記・内部の食い違い（確認できたもの）

| 箇所 | 内容 | 確認 |
|---|---|---|
| p.429 右段の表 | 見出しは cis、数値は trans | 画像 |
| p.231 "Dark factor and blue: 7%" と p.294 "14%" | 同じ一覧の Z の値は配偶子全体に対する割合、dark–blue だけ片方の種類の割合 | 画像（p.231 は利用者提供の画像、p.294 は PDF） |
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
- 付録（pp.638–765）の交配表の数値の照合: 未実施。
- 写真とキャプションの照合: 未実施。
- INO × バイオレット・ファロー・ダイリュート・マーブルド・レセッシブパイドの個別の見た目: 直接の記述なし。
- D'Angieri (1997) の原著: 未入手。

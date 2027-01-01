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
| 09（新規）cinnamon-ino turquoise | 8 | 出典は「通常の ino turquoise と見分けるのがとても難しい」とする。色の定義は別の色のまま（記録だけ）。家系推定で記録が合わないときの、ありうる説明としては知らせる（`contradictionNote`） |
| 10（新規）cin–ino の率の書き方 | 9 | 出典自身が「said to be barely 3%」と書く（伝聞の形） |
| 11（新規）付録の交配表 | 5・7 | 全表を照合済み。食い違いは無く、残りは原典の誤植（下の「付録の交配表の照合」） |
| 12（新規）ペールヘッドの遺伝様式 | 1（修正済み） | 出典は不完全優性（SF / DF）。実装は常染色体劣性だった。オレンジフェイスは出典どおり劣性のまま |

## ISSUE-01: 組換え率の典拠

- p.231（画像）: "Cinnamon and SL ino: 3%"・"Cinnamon and opaline: 33%"・"SL ino and opaline: 30%"・"Dark factor and blue: 7%"。p.428 も Z の3つを同じ値で挙げ、pale については "still need to be determined" とする。
- p.294（画像）: "a 14% possibility of crossing-over, so 86% link gametes compared to 14% crossing-over gametes"。pp.294–295 の表とバイオレットの章（pp.555–560）の表は、すべて 14% で計算した値。p.231 の 7% は組換え型の片方の種類の割合。**指示書の表（Dark–Blue 7%）は p.231 だけに基づいていて、出典全体とは合わない。**
- 実測か推定か: どの値にも、観察した個体数・世代数・測り方の記載は無い。p.441 は cin–ino を "said to be barely 3%" と伝聞の形で書く。p.442 は距離を "barely 3 centiMorgan" と書き、乗換えの割合と同じ数として扱っている。
- 参考文献（pp.625–637）: 乗換え・連鎖の測定を扱う文献は、文字起こしの検索では見つからなかった（crossing / linkage / recombination の語が無い）。**一次の測定原典には遡れていない。**
- 付録（pp.638–763）: 交配表の集まり。2026-12-05 に照合した（下の「付録の交配表の照合」）。
- Aqua・Turquoise への適用: 出典は aqua を "an allele of the bl-locus" とし（p.300）、aqua・turquoise でも D green/aqua の type 1 / type 2 を同じ扱いにする。blue と同じ座位の対立遺伝子なので、ダークとの距離は同じという扱いは出典に沿う。ただし A. roseicollis に真のブルーは無い（p.552）。
- 他種からの転用: 出典は p.231 で「ラブバードで分かっている」値として挙げる。種ごとの内訳は書かれていない。ダーク因子の計算例は属全体（blue は personatus など）について書かれていて、roseicollis だけで測った値とは書かれていない。
- 実装: `genetics.php`（`RECOMBINATION_RATES` = 0.03 / 0.30 / 0.33 / 0.14）。

## ISSUE-02: Z の3座位の組換えモデル

- 観察値: 無し（出典に原データなし）。
- 文献の値: 3%・30%・33%。
- モデルから導く値: 乗換えが区間ごとに独立なら cin–op は 31.2%、二重組換えは 0.9%。3つの文献値をそのまま満たすなら二重組換えは (3 + 30 − 33) ÷ 2 = 0%。
- 実装が採る値: 後者（`GametesGenerator::gametes()`）。配偶子は 組換えなし 67% / cin–ino だけ 3% / ino–op だけ 30% / 両方 0%、合計 100%。
- 33% は直接の観察か、足し算か: 出典からは決まらない。centiMorgan と乗換えの割合を同じ数で書いている（p.442）ので、地図距離の足し算である可能性は残る。二重組換え・干渉についての記述は無い。
- 採否の理由: 出典の2座位の表（opaline–cinnamon: 16.75% / 8.25%、p.441）は 33% で書かれている。独立モデル（31.2%）はこの表を再現しない。どちらのモデルも、3座位がすべてヘテロの場合についてはデータが無い。そこで、2座位の結果はすべて文献値に合わせ、**3座位がすべてヘテロのオスが入る計算では、結果が「二重組換え 0%」という未確認の値に依存することを前提として表示する**（`double_crossover`、`genetics.php`）。二重組換えが起きないと主張するものではない。
- 影響の大きさ: 3座位ヘテロのオスの配偶子で、両端だけ組み換わった型（例 `cin|ino|op` を cis-trans 混合の親から得る型）が 0% か 0.45% ずつかの違い。2座位までの計算と、PathFinder の計画（変異を1つずつ足す）は影響を受けない。
- 検算: `scripts/ref-check` が、対ごとの組換え率 3%・30%・33%、配偶子の合計 1、Z の全ハプロタイプの組 936 通りを確かめる。

## ISSUE-03: SL ino・pallid・pale

- p.427: "SL ino and pallid are definitely alleles of each other"。p.428: pale が SL ino の対立遺伝子かは "still not entirely certain"。
- 実装: ino 座位のアレルは `+`・`pld`・`ino`（`genetics.php` LOCI）。pallid と ino は同じ座位なので、あいだの組換えは計算に無い。`pldino` はオスだけ（メスの入力はエラー）、見た目は中間の色 Pallidino（出典 pp.397–399 "an intermediate colour"、"clearly have a paler colour than the normal pallids"）。**2026-12-05 に修正**: 以前は pld を優位として `pldino` をパリッドと同じ見た目にしていた。`ALLELE_DOMINANCE` を空にし、名前 Pallidino・国際名 pallidino を足した。
- pale: 実装していない（`docs/ssot.md` 4節）。未確定の規則を確定として扱っている箇所は無い。
- 2016 年以降の研究: OGVZW の記事（Van den Abeele, 2017, "Agapornis roseicollis pale?"）が、roseicollis の pale を SL ino の対立遺伝子と考える試験交配を報告している（1つがいの結果）。査読論文は確認していない。水準 C。

## ISSUE-04: Rubino と命名

- p.229・p.428: opaline-SL ino は乗換えで成り立つ組み合わせで、"rubino" は古い呼び名。国際名は変異名をハイフンでつなぐ。
- 実装: `rubino` という座位・色キー・名前は無い（コード全体を検索）。opaline + ino は色キー `opaline_lutino` など。命名の順（opaline → cinnamon → ino）は `COLOR_NAME_PARTS` で、出典の例（opaline-cinnamon、cinnamon-SL ino）と合う。
- 国際名（出典の書き方をまねた英語の名前）は、2026-12-29 に消した（名前は座位・アレルの名前から作る。`docs/evidence.md`）。別名（rubino・lacewing）から色を引く辞書は無い。`genetics.php` の連鎖の相の推定に、色名の文字列 `lacewing` を探す古い処理は、2026-12-07 に置き換えた（`docs/ssot.md` の置き換えの記録）。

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
- 連鎖相の保存・継承: `scripts/browser-test`（登録 → 保存 → 編集 → エクスポート → インポート）と `scripts/ref-check`（4世代）で確認済み。FamilyEstimatorV3 は座位の確率には連鎖を使わず、相は `inferLinkagePhase` が別に推定する。PathFinder の検算は子のハプロタイプをそのまま次の親に渡す。

## ISSUE-06: ダーク2因子どうしの交配

- p.277: "The combination of two birds with both a double dark factor must be avoided"。理由は羽の構造（羽枝の間隔、羽小枝のかみ合わせ）で、同じ段落に "It cannot be said that this mutation produces weaker young" とある。勧めは DD × ダークなし、DD を作るなら D × D。
- 実装:
  - HealthGuardian: DD × DD に警告 `double_factor`（`genetics.php` の `PairEvaluator::judge`、文は `lang_guardian.php` の `double_factor_dark_detail`、重さ moderate）がある。出典の理由は羽の質と体格（"plumage and size will be better"）で、致死・虚弱ではない。2026-12-07 に、理由の文言 `hg_dark_df_reason` を「体格縮小・繁殖能力低下」から「羽の質と体格の低下」に直した（繁殖能力の低下は出典に無く、同じ段落の "It cannot be said that this mutation produces weaker young" と合わない）。
  - **PathFinder（確定バグ、表示）**: オリーブなど DD が目標の計画で、1因子どうしの交配を「オリーブ（SF 個体）× オリーブ（SF 個体）」と、目標の色名で表示していた。さらに2段目に「DF 個体 × 任意のメス → 目標」という、DD の目標では成り立たない交配を出していた。→ 1因子の色（ダークグリーン）で表示し、2段目を削除、2因子どうしの注意を足した。
  - 世代の上限（2026-12-23）: 画面と README にあった「ダーク2因子どうしは3世代まで」は、判定に使われておらず、出典（p.277）にも無い。ネット検索（英・日・蘭、7回）でも世代の上限を示す出典は見つからなかった（近い記述はセキセイの1992年の記事の検索要約だけで、本文は未確認）。→ 削除し、「2因子どうしは避ける」に書き換えた（11言語）。
- 分離: 遺伝的に成り立つか（DD × DD → 100% DD）は交配計算が出す。勧めるかどうかは警告で示す。
- 追加の研究: DD どうしの交配の観測データは見つけていない。

## ISSUE-07: SL ino による他の変異の隠蔽（変異ごと）

| 変異 | 判定 | 出典と要点 | 水準 | 実装 |
|---|---|---|---|---|
| ダーク因子 | 体色では隠蔽、腰の青みに残る | p.264 "not visible by looking at the colour"、pp.387–388（残った色素で腰に青み、ダークで強まる） | B | `AgapornisLoci::hiddenByIno()` に含む |
| バイオレット | 根拠不足 | Compendium に直接の記述なし。AGASSCOM は「見えない」（水準 C） | C | 同じ色にまとめない。逆推定で結論しない |
| オパーリン | 隠蔽されない | pp.428–430: opaline-SL ino は別の表現型として扱われ、aqua・turquoise での見た目も書かれている | B | 別の色（`opaline_lutino` など） |
| シナモン | 部分的 | p.267 "clearly recognizable"。ただし p.445 は cinnamon-SL ino turquoise を通常の ino turquoise と "very difficult to distinguish" とする | B | 別の色（シナモンイノ）。ターコイズ系での見分けにくさは記録だけ |
| ドミナントパイド | 部分的（熟練者には分かる） | p.503: 組み合わせは勧めない（"characteristics of both mutations will disappear"）。一方で、実物の dominant pied SL ino green は "clearly noticeable to the trained eye"（マスクが小さい、風切の外弁が黄色） | B（1例） | 逆推定で「決められない」にする（`AgapornisLoci::lociHiddenByIno`、`docs/evidence.md` の 2d） |
| マーブルド（edged）・ダイリュート | 根拠不足 | p.503 がドミナントパイドとの組み合わせについて「特徴が消える」と書くだけ。INO との組は p.266 の一般の記述だけ | B（一般） | 逆推定で「決められない」にする（`AgapornisLoci::lociHiddenByIno`、`docs/evidence.md` の 2d） |
| ペールファロー・ブロンズファロー | 根拠不足 | p.483 "Combinations of pale fallow with other eumelanin mutations are pointless"。見た目の記述なし | B（一般） | 逆推定で「決められない」にする（`AgapornisLoci::lociHiddenByIno`、`docs/evidence.md` の 2d） |
| レセッシブパイド | 根拠不足 | INO との組の記述なし | D | 逆推定で「決められない」にする（`AgapornisLoci::lociHiddenByIno`、`docs/evidence.md` の 2d） |
| オレンジフェイス・ペールヘッド（サイタシン系） | 隠蔽されない（機構から） | pp.387–388: INO では黄色と赤のサイタシンだけが見える。直接の観察の記述は探していない | B（機構） | 別の色（`orangefaced_lutino` など） |

- 色素の仕組みからの推測と、実物で確かめられたことの区別: 実物についての記述があるのは、ダーク（p.264）とドミナントパイド（p.503 の1羽）だけ。
- 隠蔽された変異は遺伝子型から消していない（`debug_test.php` Test 22-33 の最後の検査）。

## ISSUE-08: 逆推定の限界

- p.277: ダーク1因子は腰の色・緑の中の青み・風切の外弁で見分けるが、大型のタイプでは差が "minimally noticeable"。
- 実装: グリーン系の「ダーク1因子」の色名は逆推定で `Dd` か `dd`（段階 `narrowed`）。「グリーン」と入力された個体は `dd` 100% のままで、**1因子を見落としている可能性は反映していない**（モデルの仮定。濃さの欄で明示できる）。
- Anticipation（p.233）: 著者が "I personally suspect" と書く仮説。実装には入っていない。ターコイズは固定の表現型として扱う。

## 付録の交配表の照合（pp.638–763、2026-12-05〜06。高解像度の頁の画像で全表を確定）

- 資料:
  - 利用者から提供された付録の PDF 2 本（pp.638–700、pp.701–763。頁の画像は 1,250 × 1,738 画素、151 ppi）。数字まで目で読める。
  - 利用者から提供された付録の文字起こし（126 頁、約 48,000 行）。
  - 最初に受け取った全頁の PDF は圧縮版（650 × 904 画素、79 ppi）で、付録の数字は読めなかった。「数字は画像から読めない」という以前の報告は、この圧縮版に限った話だった（docs/harness-corrections.md）。
- 方法（`scripts/appendix-ocr`・`scripts/appendix-check`・`scripts/appendix-eye.json`）:
  1. 高解像度の頁を 3 段に切り、段ごとに拡大して tesseract にかける。設定を変えた読み取りを 7 本作る。文字起こしと合わせて 8 本。
  2. 名前は、付録の凡例の語から作った「文法上ありうる名前の全一覧」のうち、いちばん近いもの（編集距離）に読む。**計算結果は見ない**。
  3. **1段目**: どれか 1 本の読み取りで全行が計算と一致した表は確定（数十行の表が誤読で偶然ぜんぶ合うことは無い）。多数決は使わない（同じ画像からの読み取りは同じ読み違いをする。p.655 で 12 本中 8 本が 1.505 を 4.505 と読んだ）。
  4. **2段目**: 1段目で決まらなかった表は、行ごとに突き合わせる。「計算結果のどの子にも、少なくとも 1 本の読み取りが同じ名前・同じ値で読んだ行がちょうど 1 つある」とき一致。半数以上の読み取りが読んだのに計算と合わない行があれば、ここでは決めない。1段目より弱い（行ごとに、計算と合った読み取りを選んでいる）ので、別に数える。
  5. **目で読む**: 残った表は、頁の画像からその表を切り出し、問題の行を目で読んだ。結果は `scripts/appendix-eye.json` に書く。OCR の読み違い・読めなかった行は「画像に印刷されている値」（eye）、原典の誤植は「印刷の名前 → 正しい名前・値」（fix）、OCR が落とした見出しは head。**誤植は、その訂正を入れると全行が計算と一致することをスクリプトが確かめる**（合わなければ誤植と数えない）。
- 結果（1回目: 照合 831・一致 825。2回目: 2,185・2,181。3回目: 2,751・2,745）:

| 区分 | 表の数 |
|---|---|
| 表（基準の読み取り） | **2,921** |
| 1段目: 1 本の読み取りで全行一致（数字を和の制約で読み直した 25 表を含む） | 2,795 |
| 2段目: 行ごとの突き合わせで全行一致 | 37 |
| 一致の計 | **2,832** |
| 原典の誤植（訂正を入れると全行一致） | **65**（`appendix-eye.json` の fix 56、`KNOWN_MISPRINTS` 9） |
| 見出しの記述が成り立たない（type があるのに D が無い。原典の誤植） | **24** |
| 読めた行だけ照合・照合できない | **0** |
| 本番の計算と食い違う表 | **0** |

- 目で読んだ値（eye）を使った表は 36 表（一致の表と、誤植の表の両方を含む）。見出しを読み直した表（head）は 8 表。
- 原典の誤植は 89 表（65 ＋ 24）で、全 2,921 表の 3.0%。同じ誤植が aqua・turquoise・blue の 3 つの付録の同じ位置に並ぶ（著者が 1 つの付録を写して作ったことと整合）。
- 表として数えなかったもの: p.690 の本文の 1 文（「green x aqua」を含むので見出しに見えた）。p.675 には、見出しの無い 4 行（25% × 4。`SL recessive mutant DD blue x green/blue` の行）が印刷されている（見出しの脱落）。
- **dark–blue の率**: 付録の表の値は、すべて組換え率 14% の値。14% への修正（`187c7c0`）を付録全体が裏づける。
- 限界: 2段目の 37 表は、行ごとに読み取りを選んでいる。目で読んだのは問題のあった行だけで、同じ表のほかの行は OCR の読み取り（計算と一致）に依る。

### 原典の誤植の一覧（頁の画像で確認）

#### 見出しの誤植（`KNOWN_MISPRINTS`、9 表）

| 頁 | 見出し | 誤植 |
|---|---|---|
| p.718・728・738 | `DF dominant mutant D green x DD green` | 母の `/aqua`（/turquoise・/blue）が無い。行には `DD green/aqua` の子がいる |
| p.721・731・741 | `DF dominant mutant D green/aqua type 2 x … type 2`（/turquoise・/blue） | 行の数字は type 1 × type 1 の値（green 0.49%、type 1 が 36.98%、type 2 が 0.98%）。両親の type を入れ替えると全行一致 |
| p.726・736（2 表） | `SF dominant mutant D green/turquoise type 2 x … type 1`（p.736 は /blue の type 1 × type 2 と type 2 × type 1） | `DF dominant mutant D turquoise`（blue）の行が 4.475%（4.745% の数字の入れ替わり） |

#### 見出しの記述が成り立たない（24 表）

p.716（2）・726（2）・737（2）は父の `D` が、p.719（6）・729（6）・740（6）は母の `D` が抜けている（例: `DF dominant mutant D green/aqua type 1 x SF dominant mutant green/aqua type 1`。type はダーク1因子の個体にしか付かない）。`D` を補うと 23 表は行が計算と合う（16 表は全行、7 表は読めた行）。見出しは 24 表のうち 22 表を画像で 1 表ずつ確かめた。

#### 行の誤植（`scripts/appendix-eye.json` の fix、56 表）

名前は空白を除いた書き方（`slrecessivemutant` = SL recessive mutant）。

| 頁 | 表（父 × 母） | 誤植 |
|---|---|---|
| p.639 | `dgreen/aquatype1/slrecessivemutant` × `green/aqua` | メスの行の括弧が (males) と印刷されている |
| p.640 | `dgreen/aquatype2/slrecessivemutant` × `green/aqua` | オスの行 2 つの括弧が (females) と印刷されている |
| p.640 | `ddgreen/aqua/slrecessivemutant` × `dgreen/aquatype1` | 名前の頭に余分な SL（SL D green/aqua type 1/SL recessive mutant） |
| p.648 | `daqua/slrecessivemutant` × `slrecessivemutantdgreen/aquatype2` | (males) が抜けている |
| p.653 | `dgreen/turquoisetype1/slrecessivemutant` × `green/turquoise` | メスの行の括弧が (males) と印刷されている（p.639 と同じ位置） |
| p.653 | `dgreen/turquoisetype2/slrecessivemutant` × `green/turquoise` | オスの行 2 つの括弧が (females) と印刷されている（p.640 と同じ位置） |
| p.653 | `dgreen/turquoisetype2/slrecessivemutant` × `dgreen/turquoisetype2` | 「1.505% SL recessive mutant D green (females)」が 2 回印刷されている（行の重複） |
| p.661 | `dturquoise/slrecessivemutant` × `slrecessivemutantdgreen/turquoisetype2` | (males) が抜けている（p.648 と同じ位置） |
| p.666 | `dgreen/bluetype1/slrecessivemutant` × `green/blue` | メスの行の括弧が (males) と印刷されている（p.639 と同じ位置） |
| p.666 | `dgreen/bluetype2/slrecessivemutant` × `green/blue` | オスの行 2 つの括弧が (females) と印刷されている（p.640 と同じ位置） |
| p.674 | `dblue/slrecessivemutant` × `slrecessivemutantdgreen/bluetype2` | (males) が抜けている（p.648 と同じ位置） |
| p.679 | `ddgreen/slrecessivemutant/orangeface` × `orangefaceddgreen` | orange face green/SL recessive mutant (males) と印刷（DD が抜けている） |
| p.690 | `dgreen/aquatype1/mutant` × `dgreen/mutant` | 「.375%」と印刷（先頭の 5 が欠けている） |
| p.696 | `ddgreen/turquoise/mutant` × `dgreen/turquoisetype1/mutant` | 行が 1 つ抜けている（0.875% D green/turquoise type 2） |
| p.700 | `dgreen/bluetype1/mutant` × `dgreen/mutant` | 「.375%」と印刷（先頭の 5 が欠けている。p.690 と同じ位置） |
| p.705 | `green/mutant/orangeface` × `ddgreen/mutant/orangeface` | 2 行に「probability of possibility of」と余分な語、1 行は「625%」（小数点が無い） |
| p.707 | `sfpaleheadeddgreen/mutant` × `mutantdgreen` | 「SF pale headed D green」と印刷（mutant が抜けている） |
| p.712 | `ddgreen/opaline/mutant` × `mutantddgreen` | 「mutant green/opaline (males)」と印刷（DD が抜けている） |
| p.712 | `green/opaline/mutant` × `opalinemutantgreen` | 見出しは green × green なのに、行は 8 つとも DD green と印刷されている |
| p.712 | `mutantdgreen/opaline` × `opalinemutantdgreen` | 「mutant DD opaline green (females)」と語順が崩れている |
| p.713 | `opalinemutantdgreen` × `opalinemutantdgreen` | 「2.5%」と印刷（1 が欠けている） |
| p.713 | `sfdominantmutantgreen` × `daqua` | ダークの無い個体に type2 が付いている |
| p.713 | `sfdominantmutantdgreen` × `aqua` | ダークの無い個体に type 1 が付いている |
| p.713 | `sfdominantmutantdgreen` × `daqua` | 「D green/aqua type 1」が 2 回印刷されている（2 つ目は type 2） |
| p.713 | `sfdominantmutantddgreen` × `daqua` | DD の個体に type1 が付いている |
| p.713 | `sfdominantmutantdgreen` × `ddaqua` | DD の個体に type 2 が付いている |
| p.714 | `sfdominantmutantdgreen/aquatype1` × `dgreen/aquatype1` | 「SF dominant mutant green/aqua type 2」と印刷（D が抜けている） |
| p.716 | `sfdominantmutantdgreen/aquatype1` × `sfdominantmutantdgreen/aquatype2` | 「4.475%」と印刷（4.745% の数字の入れ替わり。p.726・736 と同じ位置） |
| p.716 | `sfdominantmutantdgreen/aquatype2` × `sfdominantmutantdgreen/aquatype1` | 「4.475%」と印刷（4.745% の数字の入れ替わり） |
| p.717 | `sfdominantmutantdgreen/aquatype2` × `sfdominantmutantaqua` | 2 行が「21%」と印刷（21.5%） |
| p.718 | `dfdominantmutantddgreen` × `dgreen/aquatype1` | 見出しの母が「D green type 1」と印刷（/aqua が抜けている） |
| p.718 | `dfdominantmutantddgreen` × `dgreen/aquatype2` | 見出しの母が「D green type 2」と印刷（/aqua が抜けている） |
| p.723 | `sfdominantmutantgreen` × `dturquoise` | ダークの無い個体に type2 が付いている（p.713 と同じ位置） |
| p.723 | `sfdominantmutantdgreen` × `turquoise` | ダークの無い個体に type 1 が付いている（p.713 と同じ位置） |
| p.723 | `sfdominantmutantdgreen` × `dturquoise` | 「D green/turquoise type 1」が 2 回印刷されている（2 つ目は type 2。p.713 と同じ位置） |
| p.723 | `sfdominantmutantddgreen` × `dturquoise` | DD の個体に type1 が付いている（p.713 と同じ位置） |
| p.723 | `sfdominantmutantdgreen` × `ddturquoise` | DD の個体に type 2 が付いている（p.713 と同じ位置） |
| p.723 | `sfdominantmutantddgreen` × `dgreen/turquoisetype2` | 「SF dominant mutant D green/type 1」と印刷（turquoise が抜けている） |
| p.724 | `sfdominantmutantdgreen/turquoisetype1` × `dgreen/turquoisetype1` | 「SF dominant mutant green/turquoise type 2」と印刷（D が抜けている。p.714 と同じ位置） |
| p.726 | `sfdominantmutantdgreen/turquoisetype1` × `sfdominantmutantdgreen/turquoisetype2` | 「4.475%」と印刷（4.745% の数字の入れ替わり） |
| p.727 | `sfdominantmutantdgreen/turquoisetype2` × `sfdominantmutantturquoise` | 2 行が「21%」と印刷（21.5%。p.717 と同じ位置） |
| p.728 | `dfdominantmutantddgreen` × `dgreen/turquoisetype1` | 見出しの母が「D green type 1」と印刷（/turquoise が抜けている） |
| p.728 | `dfdominantmutantddgreen` × `dgreen/turquoisetype2` | 見出しの母が「D green type 2」と印刷（/turquoise が抜けている） |
| p.734 | `sfdominantmutantgreen` × `dblue` | ダークの無い個体に type2 が付いている（p.713 と同じ位置） |
| p.734 | `sfdominantmutantdgreen` × `blue` | ダークの無い個体に type 1 が付いている（p.713 と同じ位置） |
| p.734 | `sfdominantmutantdgreen` × `dblue` | 「D green/blue type 1」が 2 回印刷されている（2 つ目は type 2。p.713 と同じ位置） |
| p.734 | `sfdominantmutantddgreen` × `dblue` | DD の個体に type1 が付いている（p.713 と同じ位置） |
| p.734 | `sfdominantmutantdgreen` × `ddblue` | DD の個体に type 2 が付いている（p.713 と同じ位置） |
| p.734 | `sfdominantmutantddgreen` × `dgreen/bluetype2` | 「SF dominant mutant D green/type 1」と印刷（blue が抜けている。p.723 と同じ位置） |
| p.735 | `sfdominantmutantdgreen/bluetype1` × `dgreen/bluetype1` | 「SF dominant mutant green/blue type 2」と印刷（D が抜けている。p.714 と同じ位置） |
| p.737 | `sfdominantmutantdgreen/bluetype2` × `sfdominantmutantblue` | 2 行が「21%」と印刷（21.5%。p.717 と同じ位置） |
| p.738 | `dfdominantmutantddgreen` × `dgreen/bluetype1` | 見出しの母が「D green type 1」と印刷（/blue が抜けている） |
| p.738 | `dfdominantmutantddgreen` × `dgreen/bluetype2` | 見出しの母が「D green type 2」と印刷（/blue が抜けている） |
| p.749 | `sfpaleheadedsfdominantmutantdgreen` × `sfpaleheadedsfdominantmutantdgreen` | 3 行のダークが違って印刷されている（green の行 2 つに D、DD green の行 1 つに D） |
| p.752 | `sfdominantmutantslrecessivemutantdgreen` × `sfdominantmutantdgreen` | 「green SL recessive mutant (females)」と語順が崩れている |
| p.758 | `sfpaleheadedsfdominantmutantgreen` × `sfdominantmutantgreen` | 「SF pale headed」とだけ印刷（green が抜けている） |

### 頁ごとの内訳（`APPENDIX_PAGES=1 bash scripts/appendix-check` の出力）

126 頁すべてで、表は「全行を照合」か「成り立たない見出し（原典の誤植）」のどちらかになった。

| 頁 | 表 | 全行を照合 | 部分・読めた行は一致 | 部分・不一致あり | 不一致の行 | 成り立たない見出し | 照合できない |
|---|---|---|---|---|---|---|---|
| 638 | 20 | 20 | 0 | 0 | 0 | 0 | 0 |
| 639 | 17 | 17 | 0 | 0 | 0 | 0 | 0 |
| 640 | 8 | 8 | 0 | 0 | 0 | 0 | 0 |
| 641 | 8 | 8 | 0 | 0 | 0 | 0 | 0 |
| 642 | 7 | 7 | 0 | 0 | 0 | 0 | 0 |
| 643 | 11 | 11 | 0 | 0 | 0 | 0 | 0 |
| 644 | 23 | 23 | 0 | 0 | 0 | 0 | 0 |
| 645 | 15 | 15 | 0 | 0 | 0 | 0 | 0 |
| 646 | 31 | 31 | 0 | 0 | 0 | 0 | 0 |
| 647 | 25 | 25 | 0 | 0 | 0 | 0 | 0 |
| 648 | 21 | 21 | 0 | 0 | 0 | 0 | 0 |
| 649 | 28 | 28 | 0 | 0 | 0 | 0 | 0 |
| 650 | 37 | 37 | 0 | 0 | 0 | 0 | 0 |
| 651 | 19 | 19 | 0 | 0 | 0 | 0 | 0 |
| 652 | 17 | 17 | 0 | 0 | 0 | 0 | 0 |
| 653 | 8 | 8 | 0 | 0 | 0 | 0 | 0 |
| 654 | 7 | 7 | 0 | 0 | 0 | 0 | 0 |
| 655 | 8 | 8 | 0 | 0 | 0 | 0 | 0 |
| 656 | 7 | 7 | 0 | 0 | 0 | 0 | 0 |
| 657 | 17 | 17 | 0 | 0 | 0 | 0 | 0 |
| 658 | 22 | 22 | 0 | 0 | 0 | 0 | 0 |
| 659 | 21 | 21 | 0 | 0 | 0 | 0 | 0 |
| 660 | 25 | 25 | 0 | 0 | 0 | 0 | 0 |
| 661 | 18 | 18 | 0 | 0 | 0 | 0 | 0 |
| 662 | 23 | 23 | 0 | 0 | 0 | 0 | 0 |
| 663 | 30 | 30 | 0 | 0 | 0 | 0 | 0 |
| 664 | 29 | 29 | 0 | 0 | 0 | 0 | 0 |
| 665 | 20 | 20 | 0 | 0 | 0 | 0 | 0 |
| 666 | 18 | 18 | 0 | 0 | 0 | 0 | 0 |
| 667 | 7 | 7 | 0 | 0 | 0 | 0 | 0 |
| 668 | 9 | 9 | 0 | 0 | 0 | 0 | 0 |
| 669 | 8 | 8 | 0 | 0 | 0 | 0 | 0 |
| 670 | 12 | 12 | 0 | 0 | 0 | 0 | 0 |
| 671 | 27 | 27 | 0 | 0 | 0 | 0 | 0 |
| 672 | 20 | 20 | 0 | 0 | 0 | 0 | 0 |
| 673 | 29 | 29 | 0 | 0 | 0 | 0 | 0 |
| 674 | 19 | 19 | 0 | 0 | 0 | 0 | 0 |
| 675 | 29 | 29 | 0 | 0 | 0 | 0 | 0 |
| 676 | 31 | 31 | 0 | 0 | 0 | 0 | 0 |
| 677 | 20 | 20 | 0 | 0 | 0 | 0 | 0 |
| 678 | 24 | 24 | 0 | 0 | 0 | 0 | 0 |
| 679 | 12 | 12 | 0 | 0 | 0 | 0 | 0 |
| 680 | 15 | 15 | 0 | 0 | 0 | 0 | 0 |
| 681 | 21 | 21 | 0 | 0 | 0 | 0 | 0 |
| 682 | 20 | 20 | 0 | 0 | 0 | 0 | 0 |
| 683 | 11 | 11 | 0 | 0 | 0 | 0 | 0 |
| 684 | 9 | 9 | 0 | 0 | 0 | 0 | 0 |
| 685 | 18 | 18 | 0 | 0 | 0 | 0 | 0 |
| 686 | 22 | 22 | 0 | 0 | 0 | 0 | 0 |
| 687 | 22 | 22 | 0 | 0 | 0 | 0 | 0 |
| 688 | 11 | 11 | 0 | 0 | 0 | 0 | 0 |
| 689 | 14 | 14 | 0 | 0 | 0 | 0 | 0 |
| 690 | 31 | 31 | 0 | 0 | 0 | 0 | 0 |
| 691 | 13 | 13 | 0 | 0 | 0 | 0 | 0 |
| 692 | 29 | 29 | 0 | 0 | 0 | 0 | 0 |
| 693 | 38 | 38 | 0 | 0 | 0 | 0 | 0 |
| 694 | 32 | 32 | 0 | 0 | 0 | 0 | 0 |
| 695 | 31 | 31 | 0 | 0 | 0 | 0 | 0 |
| 696 | 14 | 14 | 0 | 0 | 0 | 0 | 0 |
| 697 | 28 | 28 | 0 | 0 | 0 | 0 | 0 |
| 698 | 38 | 38 | 0 | 0 | 0 | 0 | 0 |
| 699 | 32 | 32 | 0 | 0 | 0 | 0 | 0 |
| 700 | 32 | 32 | 0 | 0 | 0 | 0 | 0 |
| 701 | 12 | 12 | 0 | 0 | 0 | 0 | 0 |
| 702 | 28 | 28 | 0 | 0 | 0 | 0 | 0 |
| 703 | 39 | 39 | 0 | 0 | 0 | 0 | 0 |
| 704 | 33 | 33 | 0 | 0 | 0 | 0 | 0 |
| 705 | 25 | 25 | 0 | 0 | 0 | 0 | 0 |
| 706 | 31 | 31 | 0 | 0 | 0 | 0 | 0 |
| 707 | 32 | 32 | 0 | 0 | 0 | 0 | 0 |
| 708 | 26 | 26 | 0 | 0 | 0 | 0 | 0 |
| 709 | 36 | 36 | 0 | 0 | 0 | 0 | 0 |
| 710 | 26 | 26 | 0 | 0 | 0 | 0 | 0 |
| 711 | 22 | 22 | 0 | 0 | 0 | 0 | 0 |
| 712 | 28 | 28 | 0 | 0 | 0 | 0 | 0 |
| 713 | 25 | 25 | 0 | 0 | 0 | 0 | 0 |
| 714 | 22 | 22 | 0 | 0 | 0 | 0 | 0 |
| 715 | 14 | 14 | 0 | 0 | 0 | 0 | 0 |
| 716 | 14 | 12 | 0 | 0 | 0 | 2 | 0 |
| 717 | 30 | 30 | 0 | 0 | 0 | 0 | 0 |
| 718 | 35 | 35 | 0 | 0 | 0 | 0 | 0 |
| 719 | 16 | 10 | 0 | 0 | 0 | 6 | 0 |
| 720 | 36 | 36 | 0 | 0 | 0 | 0 | 0 |
| 721 | 28 | 28 | 0 | 0 | 0 | 0 | 0 |
| 722 | 45 | 45 | 0 | 0 | 0 | 0 | 0 |
| 723 | 37 | 37 | 0 | 0 | 0 | 0 | 0 |
| 724 | 22 | 22 | 0 | 0 | 0 | 0 | 0 |
| 725 | 14 | 14 | 0 | 0 | 0 | 0 | 0 |
| 726 | 13 | 11 | 0 | 0 | 0 | 2 | 0 |
| 727 | 29 | 29 | 0 | 0 | 0 | 0 | 0 |
| 728 | 34 | 34 | 0 | 0 | 0 | 0 | 0 |
| 729 | 17 | 11 | 0 | 0 | 0 | 6 | 0 |
| 730 | 34 | 34 | 0 | 0 | 0 | 0 | 0 |
| 731 | 30 | 30 | 0 | 0 | 0 | 0 | 0 |
| 732 | 35 | 35 | 0 | 0 | 0 | 0 | 0 |
| 733 | 29 | 29 | 0 | 0 | 0 | 0 | 0 |
| 734 | 30 | 30 | 0 | 0 | 0 | 0 | 0 |
| 735 | 18 | 18 | 0 | 0 | 0 | 0 | 0 |
| 736 | 12 | 12 | 0 | 0 | 0 | 0 | 0 |
| 737 | 19 | 17 | 0 | 0 | 0 | 2 | 0 |
| 738 | 36 | 36 | 0 | 0 | 0 | 0 | 0 |
| 739 | 27 | 27 | 0 | 0 | 0 | 0 | 0 |
| 740 | 23 | 17 | 0 | 0 | 0 | 6 | 0 |
| 741 | 31 | 31 | 0 | 0 | 0 | 0 | 0 |
| 742 | 36 | 36 | 0 | 0 | 0 | 0 | 0 |
| 743 | 46 | 46 | 0 | 0 | 0 | 0 | 0 |
| 744 | 31 | 31 | 0 | 0 | 0 | 0 | 0 |
| 745 | 22 | 22 | 0 | 0 | 0 | 0 | 0 |
| 746 | 36 | 36 | 0 | 0 | 0 | 0 | 0 |
| 747 | 31 | 31 | 0 | 0 | 0 | 0 | 0 |
| 748 | 39 | 39 | 0 | 0 | 0 | 0 | 0 |
| 749 | 24 | 24 | 0 | 0 | 0 | 0 | 0 |
| 750 | 20 | 20 | 0 | 0 | 0 | 0 | 0 |
| 751 | 11 | 11 | 0 | 0 | 0 | 0 | 0 |
| 752 | 9 | 9 | 0 | 0 | 0 | 0 | 0 |
| 753 | 17 | 17 | 0 | 0 | 0 | 0 | 0 |
| 754 | 22 | 22 | 0 | 0 | 0 | 0 | 0 |
| 755 | 23 | 23 | 0 | 0 | 0 | 0 | 0 |
| 756 | 10 | 10 | 0 | 0 | 0 | 0 | 0 |
| 757 | 15 | 15 | 0 | 0 | 0 | 0 | 0 |
| 758 | 31 | 31 | 0 | 0 | 0 | 0 | 0 |
| 759 | 27 | 27 | 0 | 0 | 0 | 0 | 0 |
| 760 | 36 | 36 | 0 | 0 | 0 | 0 | 0 |
| 761 | 30 | 30 | 0 | 0 | 0 | 0 | 0 |
| 762 | 25 | 25 | 0 | 0 | 0 | 0 | 0 |
| 763 | 19 | 19 | 0 | 0 | 0 | 0 | 0 |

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
| 付録（pp.638–763） | 交配表 2,921 のうち 89 表に誤植（見出しの `D`・`/aqua` の脱落、type の取り違え、性別の括弧の取り違え・脱落、数字の欠け・入れ替わり、行の重複・脱落、語順の崩れ）。上の「付録の交配表の照合」 | 画像（高解像度） |
| p.551 と pp.554–555 | バイオレット1因子のグリーンを「野生型とはっきり違う」とも「D green とほとんど同じ」とも書く（矛盾ではなく、何と比べるかの違い） | 文字起こし |

## 独立検算と検証の実行結果

- `bash scripts/agent-check`: 結果はこの記録のコミットの本文とレポートに書く（実行したものだけ）。
- `scripts/ref-check` の対象: 配偶子の合計、2座位・3座位の組換え率、cis / trans の全ての組（Z 936 組、dark–blue 441 組）、複対立遺伝子（ino 座位の3アレル、parblue の3アレルを含む全数）、性染色体、多世代での相の継承、家系推定、PathFinder の計画の再現。エピスタシス（どの遺伝子型が同じ見た目か）も、その後、独立検算に入れた（`scripts/ref-check` の `REF_HIDDEN_BY_INO`・`REF_LOOKALIKES`。隠す座位を変えるときは、出典を読み直して両方を直す）。

## 修正（この監査で入れたもの）

| 対象 | 変更 | テスト |
|---|---|---|
| PathFinder の DD の計画（ISSUE-06） | 1因子の色で表示、成り立たない2段目を削除、警告を追加 | Test 22-34 |
| 3座位ヘテロのオス（ISSUE-02） | 前提 `double_crossover` を表示（11言語） | Test 22-34 |
| pp.429–430 の表（ISSUE-05） | 実装の変更なし。独立に計算した値の回帰テストを追加 | Test 22-34 |

## 未解明・未実施

- 組換え率の一次の測定（個体数・方法）: 出典に無く、遡れていない。
- 写真とキャプションの照合: 未実施。
- INO × バイオレット・ファロー・ダイリュート・マーブルド・レセッシブパイドの個別の見た目: 直接の記述なし。
- D'Angieri (1997) の原著: 未入手。

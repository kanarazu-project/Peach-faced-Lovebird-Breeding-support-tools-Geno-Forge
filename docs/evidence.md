# 典拠の記録（遺伝の事実ごとの証拠水準）

遺伝の事実・数値を採用するか決めるときの記録。1つの判断につき、出典・該当箇所・原文・証拠水準・採否と理由を書く。
規則と実装の地図は `docs/ssot.md`、残っている課題はその4節。

## 証拠水準

| 水準 | 意味 |
|---|---|
| A | 観察の原データ、または査読論文を直接確認した |
| B | 原典（書籍・著者の署名のある記事）の該当箇所を直接確認した。数値の測り方・個体数は書かれていない |
| C | 専門団体・専門家の記述を直接確認した。原データも、その記述が引く原典も未確認 |
| D | 記述を見つけていない（UNKNOWN） |

採用の規則: 判定・数値に使うのは A・B。C は「記述がある」と記録するだけで、確定した事実として実装に入れない。D は UNKNOWN のまま扱う（同じ色にまとめない、逆推定で結論を出さない）。

## 1. INO × バイオレット（エピスタシス）

- 出典: AGASSCOM, *Genetics*, 節 "Epistasis (Non Visual Birds)"。https://agasscom.org/site/en/rules/genetics/ （2026-12-04 取得。頁に著者名・日付の記載なし。同じ頁の他の節は D'Angieri, A. *The Colored Atlas of Lovebirds*, TFH, 1997 を引く）
- 原文:
  - "One good example involves the Violet and Ino factor, which are found on different chromosomes. When together in the same bird, the ino trait dominates. We cannot detect the Dark factor, although the bird in question is genetically a Violet Lutino."
  - "We can say that the Ino factor is epistatic to the Violet factor, or that the Violet is hypostatic to the Ino. It is important to note that only the Ino factor's American allele is epistatic to the Violet factor. The Pallid factor interacts with Violet factor to produce a violet ramped dull yellow bird."
  - 例の遺伝子型は `ZiZiVV`・`ZiWVV`（"Violet inos"）。"It is important to say that Violet inos are non-visual violets."
- 証拠水準: **C**（以前は D）。専門団体による直接の記述がある。観察の原データ、査読論文、D'Angieri（1997）の該当箇所は未確認。
- 原文の不整合: バイオレットの話の途中で "We cannot detect the Dark factor" と書いている（バイオレットの誤記か、ダークも見えないという意味かは原文からは決まらない）。例は2因子（VV）だけで、1因子（Vv）は例に無い。
- 区別（遺伝子型・命名・見分け）:

| 遺伝子型（ino 座位） | 見た目の形 | バイオレットの見分け（AGASSCOM の記述） | 水準 | このシミュレータの扱い |
|---|---|---|---|---|
| `inoino` / `inoW`（INO） | ino | 見えない（"non-visual violets"） | C | 遺伝子型は保持。色の署名・色名では別の色（「バイオレットルチノー」）のまま。逆推定では、INO の個体からバイオレットの有無を結論しない |
| `pldpld` / `pldW`（パリッド） | pallid | 見える（"violet ramped dull yellow bird"） | C | 遺伝子型は保持。パーブルー系では名前に出る。逆推定はパーブルー系だけ結論を出す |
| `pldino`（パリッドイノ、オスだけ） | pallid（同じ頁の Example 13 が `ZiaZi` を "100% pallid (par-ino)" とする。実装の ALLELE_DOMINANCE と同じ） | 記述なし。見た目がパリッドなら、パリッドと同じはずという推論にとどまる | D（推論） | パリッドと同じ扱い |

- 採否: **「INO がバイオレットを隠す」を、色の署名（`COLOR_LOCI_HIDDEN_BY_INO`）には入れない。** 理由: 水準 C で、原データも原典も未確認。入れると「バイオレットルチノー」と「ルチノー」が同じ色キーになり、後で覆ったときに記録の色キーが変わる。
  いまの実装は AGASSCOM の記述と矛盾しない: 遺伝子型は消えず（交配計算は全座位を運ぶ）、INO の個体の逆推定はバイオレットについて何も結論しない（`GenotypeEstimator::phenotypeConfidence`・`FamilyEstimatorV3::observation`）。
  食い違うのは名前だけで、AGASSCOM が「見えない」とする個体を「バイオレットルチノー」と呼ぶ。これは遺伝子型の命名で、見分けられるという主張ではない。
- 確定に要るもの: D'Angieri（1997）の該当頁、または Van den Abeele（Lovebirds Compendium / OGVZW）の記述。本を持つ人が該当箇所を見れば確定する。

## 2. INO × ペールファロー・ブロンズファロー・ダイリュート・エッジド（marbled）

- 証拠水準: **D（UNKNOWN）**。見分けについての記述を見つけていない。AGASSCOM の同じ頁は、ペールファロー（roseicollis）・ブロンズファロー（personatus）・Japanese dilute を "Weak Factors"（弱い因子）として挙げるだけで、INO との組み合わせの見た目は書いていない。
- 採否: 同じ色にまとめない。逆推定で結論を出さない。現行のまま。

## 3. dark–parblue の組換え率

| 出典 | 値 | 該当箇所・原文 | 水準 |
|---|---|---|---|
| Van den Abeele, D. (2016). *Lovebirds Compendium – genus Agapornis*, p.231 | 7% | "On an autosomal chromosome: Dark factor and blue: 7%"（「ラブバードで分かっている乗換えの割合」の一覧の中） | B（頁を確認。測り方・個体数の記載なし） |
| AGASSCOM, *Genetics*, 節 "Crossing Over And Linkage"（D'Angieri 1997 を引く） | 1.10% | "Theoretically, we expect Dark Pastels (DDpp) at a rate of 1/16, or 6.25%. We have observed that their real frequency is 1/93, or 1.07%. A crossing rate of 1.07% means that approximately 1.10% was crossed over. So we have Dp = 0.55% and dP = 0.55%, yielding a sum of 1.10%. Thus 98.90% experienced no crossing over." | C（観察は「93 分の 1」の1行だけ。総数・交配の数・判定方法の記載なし） |

**AGASSCOM の導出の独立検算。** 交配は Example 8: ダークグリーン `DDPP` × アクア `ddpp` → F1 `DdPp`（D と P が同じ染色体。相は cis）、F1 どうしの交配で `DDpp` を数える。

- 組換え率を r とすると、F1 の配偶子は DP = dp = (1 − r)/2、Dp = dP = r/2。
- `DDpp` の子は、両親から Dp を受け取ったときだけ生まれる: P(DDpp) = (r/2)²。
- 検算: r = 0.5（独立）なら (0.25)² = 1/16。AGASSCOM の「理論上 1/16」と一致する。
- 観察 1/93 を当てはめると (r/2)² = 1/93 → r/2 = 0.1037 → **r = 20.7%**。
- AGASSCOM は「子の頻度 1.07%」を、そのまま「組換えた配偶子の合計 1.10%（Dp 0.55% + dP 0.55%）」と読んでいる。r = 1.10% なら P(DDpp) = (0.0055)² = 0.003%（33,058 羽に 1 羽）で、93 羽に 1 羽にはならない。**導出が誤っている**（子の頻度と配偶子の頻度を取り違え、両親から同時に受け取る条件の2乗を落としている）。

| 組換え率 r | P(DDpp) | 93 羽で 1 羽以上出る確率 |
|---|---|---|
| 1.10%（AGASSCOM の値） | 0.003%（33,058 羽に 1 羽） | 0.28% |
| 7%（現行・Compendium） | 0.1225%（816 羽に 1 羽） | 10.8% |
| 20.7%（1/93 からの点推定） | 1.075%（93 羽に 1 羽） | 63.4% |
| 50%（独立） | 6.25%（16 羽に 1 羽） | 99.8% |

- 不確かさ: 93 羽中 1 羽の比率の 95% 信頼区間（Clopper–Pearson）は 0.027%〜5.85%。r に直すと **3.3%〜48.4%**。7% は区間の中、1.10% は区間の外。
- 検算が置いている前提（原文に記載なし）: 93 が F2 の総数であること、F1 がすべて cis であること、`DDpp`（モーブ）を見た目で `Ddpp` と区別して数えたこと、雌雄で組換え率が同じであること。
- 採否: **7% を変えない。** 理由: (1) AGASSCOM の 1.10% は、同じ頁の観察値から正しく導くと出てこない。(2) 観察値そのもの（1/93）は 7% と矛盾しない。(3) 1 羽の観察では 3.3%〜48.4% の幅でしか絞れず、7% を置き換える根拠にならない。(4) Compendium の 7% は水準 B。
- 確定に要るもの: D'Angieri（1997）の該当頁（93 の内訳と数え方）、または Compendium の 7% の元になった観察。

## 4. D'Angieri (1997) の原著

- 書誌: D'Angieri, Alessandro (1997). *The Colored Atlas of Lovebirds: Agapornis: More Than a Hobby, a Passion!* T.F.H. Publications, Neptune, NJ. 192 頁。ISBN 978-0-7938-0473-3。挿画 Rossano D'Angieri。（書店の書誌と Google Books の書誌で確認。本文は未確認）
- 調査の結果: **本文に当たれていない。** Web 検索では書誌と古書の出品だけが見つかり、本文の閲覧・検索ができる場所は見つからなかった。この環境からは archive.org・openlibrary.org に接続できない（ネットワークの許可外）。
- したがって、AGASSCOM が引く記述（エピスタシス、1/93、パリッドと INO の対立遺伝子）が原著にどう書かれているかは **未確認**。本を持つ人が、crossing-over と epistasis の節を見れば確定する。

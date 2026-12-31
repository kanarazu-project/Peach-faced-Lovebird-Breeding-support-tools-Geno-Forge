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
| `pldpld` / `pldW`（パリッド） | pallid | 見える（"violet ramped dull yellow bird"） | C | 遺伝子型は保持。パーブルー系では名前に出る。逆推定が結論を出す範囲は、核契約 C7（`docs/core-contract.md`） |
| `pldino`（パリッドイノ、オスだけ） | 中間の色 Pallidino。パリッドよりはっきり淡く、風切はずっと淡い（Lovebirds Compendium pp.397–399、水準 B）。AGASSCOM の同じ頁の Example 13 は `ZiaZi` を "100% pallid (par-ino)" と書いていて合わないが、利用者の判断で Compendium に従う（2026-12-05） | バイオレットとの組の記述なし | B / D | 独自の見た目（`ALLELE_DOMINANCE` を空にした）。定義色は無く、名前は Pallidino |

- 採否: **「INO がバイオレットを隠す」を、色の署名（`AgapornisLoci::hiddenByIno()`）には入れない。** 理由: 水準 C で、原データも原典も未確認。入れると「バイオレットルチノー」と「ルチノー」が同じ色キーになり、後で覆ったときに記録の色キーが変わる。
  いまの実装は AGASSCOM の記述と矛盾しない: 遺伝子型は消えず（交配計算は全座位を運ぶ）、INO の個体の逆推定はバイオレットについて何も結論しない（`GenotypeEstimator::estimate`・`FamilyEstimatorV3::observation`）。
  食い違うのは名前だけで、AGASSCOM が「見えない」とする個体を「バイオレットルチノー」と呼ぶ。これは遺伝子型の命名で、見分けられるという主張ではない。
- Lovebirds Compendium の照合（2026-12-04、全 769 頁を文字起こしして検索し、該当頁は画像でも確認）: **INO とバイオレットの組み合わせの見た目を書いた箇所は無い。**
  間接の手がかりは1つ: p.560 は、バイオレットターコイズを A. roseicollis で組み合わせられる変異として "marbled, bronze fallow, pale fallow, pallid, cinnamon, dilute, recessive pied and dominant pied" を挙げ、pallid は入るが SL ino は入らない。AGASSCOM の記述（INO では見えず、パリッドでは見える）と矛盾しないが、書かれていないというだけで、水準は C のまま。
- 再調査（2026-12-27、ネット上の検索。日・英・蘭・独・西の5言語）: **バイオレットを持つ INO の個体の観察も、交配で確かめた記録も見つからなかった。水準は C、採否は変えない。**
  - Van den Abeele, D. (2014-04-15). *De violetfactor in de groenreeks. Zin of onzin?* https://www.ogvzw.org/7901/ （本文を確認）。
    "violet (welke de structuur in de sponszone wijzigt)" = バイオレットは海綿層の構造を変える。
    "zelfs bij lutino vogels komt de violetfactor dan soms roet in het eten gooien" = ルチノーでも、バイオレット因子が時に問題を起こす。見落とされた因子の話の中の一文で、隠れることと合うが、「見えない」とは書いていない。
  - Van den Abeele, D. (2023-08-31). *FAQ: Does a dark factor affect the colour of SL ino green (lutino) Agapornis roseicollis?* （2b 節の FAQ と同じ。本文を確認）。
    SL ino のメラノソームは "not enough of them to absorb light and create a blue colour in the spongy zone. That is why we only see the yellow colour"。一方、腰には "we see a blue shade on the rump"。頁はバイオレットに触れていない。
  - 推論（出典の記述ではない）: 2つを合わせると、INO の体の羽ではバイオレットは見えないはず。腰の羽には青みが残り、ダーク因子で濃くなるので、バイオレットでも腰の色が変わる可能性が残る。腰の見え方を書いた出典は見つからなかった。
  - 根拠に使わなかったもの: ワカケホンセイインコの飼育者の掲示板（indianringneck.com）に「INO はバイオレットを隠す」という投稿がある。別の種についての匿名の意見で、検索の抜粋でしか読めていない。
  - 本文を読めなかったもの: archive.ogvzw.org・mutabase.ogvzw.org・www.bva-international.com（自動アクセスの確認画面で止まる）、escholarship.org（空の応答。メラニンを欠くステラーカケスの青い羽の論文 Shawkey & Hill 2006, *J. Exp. Biol.* 209(7)）、www.indianringneck.com（406）、www.tailfeathersnetwork.com（許可の無い別のサイトへ転送される）。人がブラウザで開けば読める可能性がある。
- 確定に要るもの（どれか1つ）: D'Angieri（1997）の該当頁（本を持つ人が epistasis の節を見る）。バイオレットを持たない相手とルチノーの交配で、バイオレットの子が出た記録（そのルチノーが見えないまま持っていたと分かる）。Van den Abeele への問い合わせ（腰の見え方も含めて）。

## 2. INO × ペールファロー・ブロンズファロー・ダイリュート・エッジド（marbled）・パイド

- 出典: Van den Abeele, D. (2016). *Lovebirds Compendium – genus Agapornis*, pp.266–267 "Classification of lovebird mutations"（頁を確認）。
- 原文:
  - p.266: "combinations of eumelanin mutations are not accepted. All of these mutations reduce the dark pigment present and the combinations of these are practically unrecognizable."
  - p.266 のユーメラニン変異の一覧: NSL ino、pastel、dark eyed clear、bronze fallow、**SL ino**、**pallid**、**marbled**、**dilute**、**pale fallow**、dun fallow、**cinnamon**、**recessive pied**、**dominant pied**、mottle、dominant edged、euwing、misty、faded、pale。
  - p.266: "Keep this list in mind and realize that it is better not to combine these mutations. An unrecognizable mutation has no use"
  - p.267: "What is possible are crossing-overs (cinnamon-ino, opaline-ino, opaline-pallid, opaline-cinnamon, cinnamon-pallid). These are clearly recognizable and should not pose a problem."
  - p.267（羽の構造の変異: dark factor・violet・slaty・crested）: "These can be combined. Combinations of these mutations with eumelanin or psittacine mutations are also possible."
- 証拠水準: **B**（以前は D）。ただし書かれているのは「ユーメラニン変異どうしの組み合わせは、ほとんど見分けられない」という**一般の記述**で、INO + ダイリュートなど個別の組の見た目（ルチノーと同じに見えるのか）は書かれていない。
- 採否（隠れる座位については 2d 節で置き換えた。2026-12-07）: **同じ色にまとめない。逆推定で結論を出さない。** 理由: 「見分けられない」は「どの変異が入っているか分からない」という意味で、「ルチノーと同じ色」とは書いていない。現行の逆推定（INO の個体では ino・parblue 以外を結論しない）は、この記述と矛盾しない。
- 実装（2026-12-04、利用者の承認を得て変更）: ユーメラニン変異の座位を `AgapornisLoci::EUMELANIN_LOCI` に置き、2つ以上を表現する色（例外: シナモンと ino 座位の組）では、逆推定がそれらの座位を確定しない（`eumelaninCombination`。GenotypeEstimator は確度 unknown と注意書き、FamilyEstimatorV3 は観察に使わない、交配計算は前提 `eumelanin_combination` を表示）。色の定義 314 色のうち 36 色が該当する。色名・色キー・遺伝子型は変えていない。debug_test.php Test 22-33。
- 限界: 出典の記述は組み合わせ一般についてで、ドミナントパイド × シナモンなど個別の組が実際に見分けられないかを確かめた観察ではない。

## 2b. INO × ダーク因子

- 出典と原文（Lovebirds Compendium、頁を確認）:
  - p.264（パネットスクエアの例）: "a male SL ino green with one dark factor (is not visible by looking at the colour)"
  - pp.387–388: SL ino では変形した小さなメラノソームが残り、"there is still a blue hue on the rump. This is the result of these remnant pigments. The presence of any dark factors will therefore also be enhanced."
- 証拠水準: **B**。OGVZW の FAQ（2023、同じ著者）と同じ内容で、書籍でも確認できた。
- 採否: 採用済み（`AgapornisLoci::hiddenByIno()` に dark を入れた。いまはほかに6座位も入っている。一覧と典拠は 2d 節）。体色では見えず、腰の青みにだけ出る。

## 2c. バイオレット（グリーン系での見え方、1因子と2因子）

- 出典と原文（Lovebirds Compendium "Violet"、pp.551–560、頁を確認）:
  - p.551: "the bird will have a clearly different green colour than the wild type. The birds seem to be a darker green and clearly have a violet blue hue across the feathers. These birds are described as 'violet factored' green"
  - p.551: "there is a visual difference between birds with one violet factor and birds with two violet factors."
  - p.552: "Green birds with a violet factor are not admitted at shows, because they might create confusion"
  - p.554–555: "SF violet green looks practically the same as a D green bird. There is some extra blue hue on the green plumage and if the birds normally have a blue rump colour (A. roseicollis, …) this will be more violet than normal." / "DF violet green looks like a D green with one violet factor."
  - p.558: "There is a clear visual distinction between SF violet turquoise and DF violet turquoise A. roseicollis."
  - 名前の付け方: "SF violet green"・"DF violet green"・"SF violet D green (violet factored green)"。"violet turquoise" は「ダーク1因子＋バイオレット1〜2因子」（SF violet D turquoise・DF violet D turquoise）に使う。
- 証拠水準: **B**（以前は D）。
- 分かったこと:
  - グリーン系のバイオレットは**野生型のグリーンとは違って見える**が、**ダーク1因子のグリーン（D green）とほとんど同じに見える**。
  - 1因子（SF）と2因子（DF）は見分けられる。
- 採否:
  - 色の署名で Vv・VV をグリーンと別の色にしている点、SF と DF を別にしている点 → 出典と合う。現行のまま。
  - 逆推定で、グリーン系の個体から `vv` と結論しない点 → **改訂（2026-12-20）**: 「ただのグリーン」の見た目（グリーン系・色名にダークなし・濃さ欄の申告なし）の個体は
    `vv` と読む（`AgapornisLoci::looksPlainGreen`）。上の p.551（野生型とはっきり違う）と pp.554–555（ダーク1因子のグリーンとほぼ同じ）から、
    バイオレットを持つ個体は「ただのグリーン」には見えない（推論。出典が「ただのグリーンは vv」と直接書いているわけではない）。
    以前は読まなかったため、親には「バイオレット1因子はダークグリーンに見える」を使い、子には「グリーンの子がバイオレット1因子でもよい」を使う食い違いがあり、
    ダークグリーンに見える父 × グリーンの母にグリーンの子が 8 羽いると、父を dd・Vv 99.6%（確定）としていた。
    ダークグリーンに見える色は2通りのまま（ダーク1因子と申告してあれば、紛れる相手のダークは dd なので1通りに決まる）。オリーブ（ダーク2因子）・色名のダークと違う濃さを申告したグリーン系・INO は、紛れる相手が出典に無いので結論しない（**未確認**）。
    debug_test.php Test 22-11b、scripts/ref-check の PLAIN_GREEN_VIOLET。
  - **現行と合わない点（実装は変えていない。判断待ち）**:
    1. （解決、2026-12-04）見た目が「ダークグリーン」の個体は、逆推定で `Dd` か `dd` のどちらかとして扱う（`darkGenotypesOfPhenotype`。濃さ欄で明示したときは確定）。以前は `Dd` と確定で読んでいた。debug_test.php Test 22-32。
    2. （解決、2026-12-04）国際名: 1因子を "SF violet"、2因子を "DF violet" と書く（国際名を作る処理は、画面のどこにも出ないので 2026-12-29 に消した）。以前は1因子を "violet" と書いていた。
    3. 色の定義の「バイオレットアクア」（`Vv`・`dd`）は、出典の呼び方では "SF violet aqua"。出典が "violet factored aqua" と呼ぶのはダーク1因子を持つ個体。
       → （解決、2026-12-31、利用者の判断）名前は変えず、パーブルー系のバイオレット1因子でダークを持たない12色（バイオレットアクア・バイオレットターコイズ・バイオレットシーグリーンと、オパーリン・ドミナントパイド・エッジドの重なった色）に、画面の名前で「ダークなし」（英語の名前では no Dark）を添える（`AgapornisLoci::saysNoDark`・`displayName`）。
    4. （解決、2026-12-07）交配計算で「ダークグリーン」に見える個体を `Dd`・`vv` の1通りとして計算していた（取り決め）。いまは「`Dd`・`vv`」と
       「`dd`・`Vv`」（`AgapornisLoci::violetLookalike`）の2通りを `AgapornisLoci::founderShare` の比（どのアレルも等しい頻度とした割合。50 : 50）で平均し、前提 `dark_or_violet` を出す。この比は取り決め
       （どちらが多いかの数字は出典に無い。**未確認**）。記録でダークかバイオレットが分かっていれば、合う読み方だけを使う。
       debug_test.php Test 22-32・22-39、scripts/ref-check 14 節。
    5. （解決、2026-12-07）グリーン系のバイオレット（1因子・2因子）とブルー系のバイオレット2因子に色の名前が無く、記録の羽色として書けなかった。
       ブルー系1因子の色と同じ組み合わせで足した（2026-12 の時点で 60 色。ブルー系1因子は 36 色）（名前は generateColorName と同じ）。グリーン系は品評会に出せない（p.552）ので
       ALBS 区分なし、としていた。**改訂（2026-12-09）**: p.552 は出典（ヨーロッパ）の側の規則で、ALBS の区分表（`ALBS_PEACHFACED_CLASSES`、
       africanlovebirdsociety.org で確認済みの表）には Violet Green - All・Opaline Violet Green - All・Pied Violet Green - All がある。
       区分表に区分のある1因子の 9 色（グリーン・ダークグリーン・オリーブ × ノーマル・オパーリン・ドミナントパイド）に ALBS 名を付けた。
       エッジドのグリーン系バイオレットは区分表に無いので null。2因子はブルー系と同じく ALBS 区分が未確認（null）。
       バイオレットの名前を選ぶのは利用者の申告として扱い、平均しない。
    6. （解決、2026-12-07、利用者の指示）p.555 "DF violet green looks like a D green with one violet factor": 色名「バイオレットダークグリーン」（`Dd`・`Vv`）を、
       `dd`・`VV` と、同じ取り決めの比（80 : 20。2026-12-31 までは 50 : 50）で平均する（`AgapornisLoci::VIOLET_LOOKALIKES`）。見た目からの推定もダーク・バイオレットを2通り（確度 narrowed）にした。
       debug_test.php Test 22-32・22-39、scripts/ref-check 14 節（REF_LOOKALIKES）。

## 2d. SL ino の個体で、ほかの変異が見た目に出るか（2026-12-07、頁の画像で確認）

- 出典と原文（Lovebirds Compendium。PDF の頁 = 本の頁 + 1）:
  - p.388（画像）: "The result is that in A. roseicollis we can only see the yellow and red psittacine in the plumage: a bright yellow bird with a normal red mask. This yellow and red psittacine is not affected in an ino mutation"
  - p.389（画像）: "you can combine this with a number of different mutations of this species, namely with orange face, pale headed, aqua, turquoise and opaline. Combinations with dark factors are genetically possible but produce little or no visual differences, similar to NSL ino. The only thing which is influenced in A. roseicollis is the blue colour on the rump"
  - p.391（文字起こし）: 遺伝式と交配結果で "SF pale headed SL ino green" と "DF pale headed SL ino green" を別の見た目として書き分けている。
  - p.325（文字起こし）: pale headed は "partial psittacine reduction"（赤いサイッタシンが桃色になる。マスクと尾羽の斑で見える）。
  - p.428（画像）: opaline-SL ino green "The opaline factor ensures that the head is entirely red, the tail feathers are also red at the bottom … except for the rump. In the opaline-SL ino green this is nearly completely yellow."
  - p.441（画像）: cinnamon-SL ino "we might suspect at first glance to be an SL ino green … But if you look more closely you will see that the birds have a typical purple blue rump and that the flight feathers are a very light brown"（p.267 も "clearly recognizable"）。
  - p.620（画像）: "An ino on the other hand is a bird with a nearly complete eumelanin reduction and is therefore nearly completely yellow or white. Hence a pied ino green cannot occur in principle because what is completely yellow cannot have yellow spots."
- 証拠水準: **B**（著者の記述。頁を確認。測定の数字は無い）。
- 分かったこと:

| 座位 | SL ino の個体で見た目に出るか | 典拠 |
|---|---|---|
| ダーク | ほとんど出ない（腰の青みだけ） | p.389（既に REF_HIDDEN_BY_INO・AgapornisLoci::hiddenByIno()） |
| パーブルー（アクア・ターコイズ・ブルー） | 出る | p.389・pp.392–395 |
| オレンジフェイス | 出る | p.389 |
| ペールヘッド（SF と DF も） | 出る | p.389・p.391・p.325 |
| オパーリン | 出る（頭全体が赤い） | p.389・p.428 |
| シナモン | 出る（紫がかった青い腰、ごく薄い茶色の風切羽）。ターコイズ系では "very difficult to distinguish"（p.445） | p.441・p.267・p.445 |
| ドミナントパイド | 出ない | p.620「原理的に起こりえない」。ただし p.503 は、実物の dominant pied SL ino green を "clearly noticeable to the trained eye"（マスクが小さい、風切の外弁が黄色）と書く（1例）。**2つの記述は食い違う**。実装は「決められない」とし、無いとも有るとも結論しない |
| レセッシブパイド・ダイリュート・ファロー・エッジド | **未確認**。p.388「見えるのは黄色と赤のサイッタシンだけ」と、これらがユーメラニン変異であること（p.266）から、出ないと推論はできる | [INFER] |
| バイオレット | **未確認**（記述が見つからない） | — |

- 実装（2026-12-07、利用者の指示で変更）: `AgapornisLoci::hiddenByIno()` を上の表の「出ない」7座位にした（推論の5つも利用者の判断で入れた）。
  見た目の読み（`AgapornisLoci::observedLocus`。見た目からの推定と家系推定が使う）は、INO の個体では、この7座位と、出典に記述の無いバイオレットを読まない（ほかの座位は色名どおりに読む）。独立検算 `REF_HIDDEN_BY_INO` も同じ。
- 変更前の突き合わせ（記録）:
  1. 見た目からの推定（`GenotypeEstimator::estimate`）は、INO の個体で ino・parblue・dark 以外の、出ていない座位をすべて「決められない（確度 unknown）」にしている。出典では、オパーリン・シナモン・ペールヘッド・オレンジフェイスは INO でも見える。独立検算 15 節の「本番が慎重すぎる」数（オパーリン 25・シナモン 24・ペールヘッド 48）はこれにあたる。
  2. ドミナントパイドは INO では見えない（p.620）。推定の「決められない」は出典と合う。独立検算（`REF_HIDDEN_BY_INO = ['dark']`）はこれを入れておらず、15 節の「本番が慎重すぎる」ドミナントパイド 48 件は、独立検算の側の誤り。
     交配結果の色のまとめ方（本番は当時 `['dark']` だけ、独立検算の 3・10 節）も、INO の個体のドミナントパイドを別の見た目として数えている。
  3. 色の定義で INO と組む変異は、シナモン・オパーリン・オレンジフェイス（各4色）だけ。どれも出典が「見える」とする変異で、合っている。ペールヘッドの INO（p.391 の SF / DF pale headed SL ino green）は色の定義に無い。
     → （解決、2026-12-07）SF・DF のペールヘッドの INO を、オレンジフェイスの INO と同じ4つの基本色で8色足した（`sf_paleheaded_lutino`・`paleheaded_lutino` など。ALBS 区分は未確認で null）。

## 3. dark–parblue の組換え率

| 出典 | 値 | 該当箇所・原文 | 水準 |
|---|---|---|---|
| Lovebirds Compendium p.231 "Crossing-over rates" | 7% | "On an autosomal chromosome: Dark factor and blue: 7%" | B（頁を確認） |
| Lovebirds Compendium p.294 "Blue" | **14%** | "Genetically there is a 14% possibility of crossing-over, so 86% link gametes compared to 14% crossing-over gametes." | B（頁を画像で確認） |
| AGASSCOM, *Genetics*, 節 "Crossing Over And Linkage"（D'Angieri 1997 を引く） | 1.10% | "We have observed that their real frequency is 1/93, or 1.07%. A crossing rate of 1.07% means that approximately 1.10% was crossed over. So we have Dp = 0.55% and dP = 0.55%" | C |

### 3a. Compendium の中の食い違い（解決: 14% を採用）

**以前の実装（組換え率 7%）は、出典の計算例を再現しなかった。** 出典の p.294 は「乗換えを起こした配偶子が 14%」と明記し、p.294–295 の計算例はすべて 14% で書かれている。p.231 の「7%」は、組換え型の子の**片方の種類**の割合と一致する。

| 交配（p.294–295） | 出典の表 | 組換え率 14% での計算 | 以前（7%）の計算 |
|---|---|---|---|
| D green/blue type 1 × blue | 7% green/blue、43% D green/blue type 1、43% blue、7% D blue | 7 / 43 / 43 / 7（一致） | 3.5 / 46.5 / 46.5 / 3.5 |
| D green/blue type 2 × blue | 7% blue、43% D blue、43% green/blue、7% D green/blue type 1 | 一致 | 3.5 / 46.5 / 46.5 / 3.5 |
| D green/blue type 1 × type 1 の DD blue | 0.5% | 0.07² = 0.49%（一致） | 0.035² = 0.12% |
| D green/blue type 2 × type 2 | 18.49% green、6.02% green/blue、0.98% D green/blue type 1、36.98% type 2、0.49% blue … | 0.43² = 18.49%、2·0.43·0.07 = 6.02%、2·0.07² = 0.98%、2·0.43² = 36.98%、0.07² = 0.49%（すべて一致） | 合わない |

- バイオレットの章（pp.555–560）の表（21.5% / 3.5%）も、14% で計算した値（43% と 7% をバイオレットの有無で半分ずつ）と一致する。
- 同じ p.231 の Z 染色体の値（3%・30%・33%）は、配偶子全体に対する組換えの割合で、出典の計算例（ino–opaline: 親型 17.5% × 4、組換え型 7.5% × 4。cinnamon–ino: 組換え型 0.75% × 4）と合う。**dark–blue の「7%」だけが、組換え型の片方の種類の割合になっている**（p.231 の表の中で書き方がそろっていない）。
- 見立て: 出典が意図する dark–blue の組換え率（配偶子全体に対する割合）は **14%**。根拠は p.294 の明記と、4つの表・バイオレットの章の表がすべて 14% で一致すること。
- 採否: **14% を採用した（2026-12-04、利用者の承認を得て変更）。** `RECOMBINATION_RATES['dark-parblue'] = 0.14`。出典の5つの表を回帰テストにした（debug_test.php Test 22-31）。影響: `D aq / d +` × アクア → アクアダークが cis 46.5% → 43%、trans 3.5% → 7%。

### 3b. AGASSCOM の 1.10%

**AGASSCOM の導出の独立検算。** 交配は Example 8: ダークグリーン `DDPP` × アクア `ddpp` → F1 `DdPp`（D と P が同じ染色体。相は cis）、F1 どうしの交配で `DDpp` を数える。

- 組換え率を r とすると、F1 の配偶子は DP = dp = (1 − r)/2、Dp = dP = r/2。
- `DDpp` の子は、両親から Dp を受け取ったときだけ生まれる: P(DDpp) = (r/2)²。
- 検算: r = 0.5（独立）なら (0.25)² = 1/16。AGASSCOM の「理論上 1/16」と一致する。
- 観察 1/93 を当てはめると (r/2)² = 1/93 → r/2 = 0.1037 → **r = 20.7%**。
- AGASSCOM は「子の頻度 1.07%」を、そのまま「組換えた配偶子の合計 1.10%（Dp 0.55% + dP 0.55%）」と読んでいる。r = 1.10% なら P(DDpp) = (0.0055)² = 0.003%（33,058 羽に 1 羽）で、93 羽に 1 羽にはならない。**導出が誤っている**（子の頻度と配偶子の頻度を取り違え、両親から同時に受け取る条件の2乗を落としている）。

| 組換え率 r | P(DDpp) | 93 羽で 1 羽以上出る確率 |
|---|---|---|
| 1.10%（AGASSCOM の値） | 0.003%（33,058 羽に 1 羽） | 0.28% |
| 7%（以前の値） | 0.1225%（816 羽に 1 羽） | 10.8% |
| 14%（現行・Compendium p.294） | 0.49%（204 羽に 1 羽） | 36.7% |
| 20.7%（1/93 からの点推定） | 1.075%（93 羽に 1 羽） | 63.4% |
| 50%（独立） | 6.25%（16 羽に 1 羽） | 99.8% |

- 不確かさ: 93 羽中 1 羽の比率の 95% 信頼区間（Clopper–Pearson）は 0.027%〜5.85%。r に直すと **3.3%〜48.4%**。7% と 14% は区間の中、1.10% は区間の外。
- 検算が置いている前提（原文に記載なし）: 93 が F2 の総数であること、F1 がすべて cis であること、`DDpp`（モーブ）を見た目で `Ddpp` と区別して数えたこと、雌雄で組換え率が同じであること。
- 採否: **1.10% は採らない。** 理由: (1) 同じ頁の観察値から正しく導くと出てこない。(2) 1 羽の観察では 3.3%〜48.4% の幅でしか絞れない。観察値そのもの（1/93）は 7% とも 14% とも矛盾しない。
- 確定に要るもの: D'Angieri（1997）の該当頁（93 の内訳と数え方）。

## 4. D'Angieri (1997) の原著

- 書誌: D'Angieri, Alessandro (1997). *The Colored Atlas of Lovebirds: Agapornis: More Than a Hobby, a Passion!* T.F.H. Publications, Neptune, NJ. 192 頁。ISBN 978-0-7938-0473-3。挿画 Rossano D'Angieri。（書店の書誌と Google Books の書誌で確認。本文は未確認）
- 調査の結果: **本文に当たれていない。** Web 検索では書誌と古書の出品だけが見つかり、本文の閲覧・検索ができる場所は見つからなかった。この環境からは archive.org・openlibrary.org に接続できない（ネットワークの許可外）。
- したがって、AGASSCOM が引く記述（エピスタシス、1/93、パリッドと INO の対立遺伝子）が原著にどう書かれているかは **未確認**。本を持つ人が、crossing-over と epistasis の節を見れば確定する。
- Lovebirds Compendium が D'Angieri に触れる箇所（照合済み）: p.250（2007 年の *The Encyclopedia of Agapornis*）、p.552（バイオレットの起源をデンマークとする出典として *Colored Atlas of Lovebirds*）、p.618（写真の出典）、参考文献。乗換えやエピスタシスについて D'Angieri を引く箇所は無い。

## 5. 照合に使った資料の扱い

Lovebirds Compendium の PDF（769 頁、画像のみ）は利用者から提供を受け、作業用の場所で文字起こしして検索した。書籍のファイルと文字起こしはリポジトリに入れていない。頁番号は書籍に印刷された番号。

## 6. Z の3座位のモデル（利用者の判断、2026-12-05）

- 判断: **出典に従う。** 3つの文献値（3%・30%・33%）をそのまま使い、配偶子の型はその3つから決める（二重組換え 0%）。独立モデル（cin–op 31.2%）は採らない。
- 理由: 出典の2座位の表（opaline–cinnamon 16.75% / 8.25%、p.441。opaline–SL ino 17.5% / 7.5%、pp.229–230・429–430。cinnamon–SL ino 0.75%、p.444）をすべて再現するのはこの型だけ。
- 残る不確かさ: 二重組換え 0% は直接の実測ではない。3座位すべてヘテロのオスが入る計算では、前提 `double_crossover` を表示する。

## 7. 不完全浸透（non-penetrance）: 優性の変異が見た目に出ない個体

- 出典: Van den Abeele, D. (2026). *Principles of Avian Genetics for Aviculture*（無料の eBook、https://genetics.ogvzw.org/ebookaviangenetics ）、"Non-penetrance" の節（ビューアの 55 頁目）。2026-12-06 に OCR で読んだ（頁の画像では未照合）。Compendium（2016）の OCR には penetrance の語が見当たらない。
- 原文: "an individual may carry a dominant gene for a certain feather pattern, yet some birds with that gene do not develop the pattern. In those cases, the gene is considered 'non-penetrant.'" / "I had a case where two green birds were paired and several of the offspring were dominant pied. … Test mating revealed that the male was SF dominant pied, but the mutation was not visually expressed."
- 証拠水準: **C**（専門家の記述。著者自身の 1 例で、頻度・個体数・種は書かれていない）。
- 実装との関係: Geno-Forge は、優性・不完全優性の変異（ドミナントパイド・ダーク・バイオレット・ペールヘッド）が色に出ていない個体を「持っていない」と確定する（段階は `AgapornisLoci::CONFIDENCE`、例外は `mayNotShow`。`FamilyEstimatorV3` の観察、交配計算の `no_hidden_splits` の前提）。不完全浸透の個体では、この前提が破れる。
- 採否: **確信度・事後確率は現行のまま。家系図が矛盾したときの注記にだけ使う（2026-12-06、利用者の指示）。** `AgapornisLoci::NON_PENETRANCE_REPORTED = ['pied_dom']`。その観察を外せば記録がそろう座位に、`AgapornisLoci::contradictionNote()` の文を添える（同じ仕組みで、見分けの難しいシナモンイノの座位にも添える。`docs/audit-compendium.md` の 09）。確率は変えない。 理由: 頻度の資料が無く、数字を入れると根拠のない確率を作ることになる。1 例はドミナントパイドで、ほかの優性の変異に当てはまるかは書かれていない。
- 実務上の現れ方: 両親がどちらもドミナントパイドに見えないのにドミナントパイドの子が出ると、家系推定はその座位を「矛盾」と報告する。記録の誤りのほかに、不完全浸透の親がありうる。
- 確定に要るもの: 不完全浸透の頻度の観察（何羽中何羽）、または著者への照会。

## 8. 2026 年の eBook にある追加の組換え率（採用しない）

- 出典: 同じ eBook、"Crossing-over in practice"（ビューアの 76 頁目。頁の画像で確認）。
- 原文: "Cinnamon – slate: 7% / Opaline – slate: 40% / Slate – SL ino: 10% / Cinnamon – yellow Cheek (cockatiel): 8.7%"、"In parakeets, slate and opaline are the most widely separated on the Z chromosome, with a crossing-over frequency of 40%."
- 証拠水準: **B**（頁で確認。測定の詳細は書かれていない）。
- 採否: **採用しない。** slate と yellow cheek は、この実装の 14 座位に無い（yellow cheek はオカメインコ）。cin–ino 3%・ino–op 30%・cin–op 33% は Compendium と同じ値。
- 参考: slate を含めても値は足し算で合う（7 ＋ 3 ＝ 10、7 ＋ 33 ＝ 40）。3 つの率から二重組換え 0 を導いた判断（6 節）と同じ型の数字。
- dark–blue は eBook でも "7%" と書かれている（docs/compendium-errata.md）。


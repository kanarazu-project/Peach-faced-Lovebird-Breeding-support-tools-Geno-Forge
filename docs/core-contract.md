# 核契約（計算が常に守る約束）

Gene-Forge の「計算が正しい」とは、次の約束がすべて成り立つことを言う。精度を上げた・直したと言うときは、この約束を壊していないことを示す。

- 1行が1つの約束。「守る検査」の欄に、その約束を確かめる検査を1つ以上、次の書き方で名指しする。
  - `php-test: 〈debug_test.php のテスト名の先頭〉`
  - `ref-check: 〈scripts/ref-check の照合名の先頭〉`
  - `script: 〈scripts/ の検査の名前〉`
  - `rule-lint: 〈.claude/rule-lint.tsv の規則 id〉`
  - `hook: 〈.claude/hooks/ か .githooks/ のフックのパス〉`
- 同じ欄に、その検査が**効いている根拠（効き目）**を1つ以上書く（三点一致: 約束 → 検査 → 効き目）。
  - `mut: 〈.claude/harness-mutations.tsv の変異 id〉` … わざと約束を破る変異。`scripts/harness-mutation` が毎回、壊した写しで名指しの検査が落ちることを確かめる。
  - 遺伝の計算の約束（C1〜C12）は、`scripts/mutation-test` の誤りの行に付けた約束の印（`['C6']` など）が効き目になる（CI が全量で確かめる）。
  - `self: 〈理由〉` … 検査の作りそのものが効き目を持つとき（変異で確かめられないときだけ。理由を1行で）。
- `scripts/contract-check`（agent-check が走らせる）が照合する: すべての約束に検査と効き目があること、名指しした検査が実在すること、
  `mut:` と変異の表が両方向で一致すること（片方だけ足して忘れるのを防ぐ）。
  効き目は**検査ごと**に持つ: `script:`・`rule-lint:`・`hook:` で名指しした検査の1つずつに、その約束の変異が1つ以上当たっていること
  （script と hook は変異のコマンドがその検査を呼ぶこと、規則表の規則は変異の目印がその規則の id であること）。
  `php-test:`・`ref-check:` で名指しした検査も1つずつ: それを落とす誤りを `.claude/mutation-claims.tsv` に結び（contract-check が行の有無を照合）、
  `scripts/mutation-test` の全量（CI）が、誤りを入れるとその検査が実際に NG を出すことを確かめる。落とす誤りを示せない検査は名指ししない。
  検査の名前を変えたら、この表も直す。検査か効き目の無い約束は、守られている保証が無いものとして扱う。
- 約束を変える・足すのは、遺伝の判定を変えることと同じ。docs/ssot.md と genetics-change Skill に従う。

| ID | 約束 | 守る検査 |
|---|---|---|
| C1 | 確率は保存される。子の遺伝子型の確率の和は 1、オスとメスは半々で、表現型にまとめても和は変わらない。 | `ref-check: 2. 子の遺伝子型の確率の和が1` `ref-check: 3. 表現型へ集計しても確率が保たれる` `php-test: Cross table: every locus pair` `ref-check: 2・6. 子の遺伝子型の分布が参照計算と一致` |
| C2 | 確率を黙って捨てない。一覧に載せた分と省いた分の和は 1 で、省くときは基準と省いた確率を申告する。遺伝子型の一覧を省く交配でも、羽色ごとの確率は正確で、省くかは親の読み方を合わせた確率で決める。CSV は全部の羽色を出す（出しきれないときは省いた割合を書く）。 | `php-test: Colour table of very large crosses: exact although the genotype list is cut (same rows as the full enumeration, hand calculation, two readings of a parent, CSV)` `ref-check: 2・3. 遺伝子型の一覧を省く交配でも、羽色ごとの確率は正確で、欠けない` `ref-check: 2・3. 既定の経路: 一覧の和 + 省いた分 = 1` `ref-check: 2・3. 既定の経路: 省くときは省いた確率を申告する` `php-test: Default calculation never drops probability silently` `ref-check: 2・3. 既定の経路: 一覧に載る遺伝子型は、正確な確率が基準以上のものちょうど` |
| C3 | 分からないことを野生型で埋めない（Unknown ≠ Wild Type）。羽色が無い・未知の親はエラー、記録で「不明」の座位は羽色から読み、そうしたことを前提として載せる。繁殖計画も、「不明」の座位を野生型と仮定した確率には注意を添え、分かっている個体に無いアレルを「未保有」と言い切らない。個体の短い表示（健康チェックの親の一覧）は、全座位が野生型と記録された個体だけを WT と書き、不明の座位と記録の無い個体は ? と書く。 | `script: js-check` `mut: hm-short-genotype` `mut: hm-short-genotype-empty` `php-test: Unknown is not wild type` `php-test: Missing information is not confirmed wild type` `php-test: Bird records: loci marked unknown are unknown` `ref-check: 5・8. 成り立たない入力・分からない入力は` `php-test: Full review of genetics.php: fixed defects stay fixed` `script: js-check` `mut: hm-planner-unknown-status` `mut: hm-planner-unknown-caution` |
| C4 | 読めない入力は計算しない。無効な表記・文字列でない値・ハプロタイプと座位ごとの値の食い違いはエラーにし、別の値に置き換えない。知らない入力元（mode）・知らない欄名・画面から届いた入力の入力元の欠落も同じ。 | `php-test: Input method and field names: a missing or unknown method and a misspelt field are errors, never a wild-type calculation` `php-test: Genotype grammar` `ref-check: 11. 表記の読み方が文法どおり` `php-test: Full review of genetics.php: fixed defects stay fixed` |
| C5 | 性染色体の数が合う。メスの伴性座位はヘミ接合（Z と W）、オスに W の表記は無い。娘は父の Z をそのまま受け取る。 | `php-test: Sex-linked input` `php-test: FamilyEstimator: son of lutino dam always carries ino` `ref-check: 1・7. 配偶子の分布が参照計算と一致` `php-test: Family inference: exact posterior` `php-test: Full review of genetics.php: fixed defects stay fixed` `ref-check: 5. 性別と Z の本数が合う` |
| C6 | 連鎖は出典の組換え率で計算する。相が分からないときは並べ方を平均し、そうしたことを前提として載せる。 | `php-test: Recombination: the published rates` `php-test: Recombination: dark-blue 14%` `php-test: Phase input` `ref-check: 前提: 隣り合う座位の組換え率` `ref-check: 8. 相が分からない入力は平均で計算し` `ref-check: 12. 相の推定: 並べ方ごとの事後確率が参照計算と一致` `ref-check: 13. 相の確率を記録した親` `php-test: Linkage phase: posterior from parents and offspring` `php-test: Full review of genetics.php: fixed defects stay fixed` `ref-check: 13. 連鎖する組の不明の座位をホモで埋めても、記録の相の確率を使う` |
| C7 | 見た目で決まらない遺伝子型を確定にしない。推定の確信度は、見た目から決まる度合いだけを表す。逆に、見た目から決まるものは決める: 「ただのグリーン」に見える個体はバイオレットを持たない（バイオレットを持てばダークグリーンの見た目になる）。ダークグリーンに見える個体・オリーブ・濃さ欄でダークを申告した個体・INO では言い切らない。 | `php-test: GenotypeEstimator: confidence reflects what phenotype can determine` `php-test: Dark vs violet in the green series` `ref-check: 15. 推定の確信度 100` `php-test: Prior sensitivity` `php-test: Full review of genetics.php: fixed defects stay fixed` `php-test: Family inference: a plain green bird carries no violet` `php-test: Round trip: genotype -> colour -> estimate never contradicts the genotype` |
| C8 | INO に隠される座位（ダーク・パイド2種・ダイリュート・ファロー2種・エッジド）は、INO の個体の見た目からは読まない。見える座位は読む。 | `php-test: INO birds:` `ref-check: 14. INO の個体のダークを不明にしたとき` `ref-check: 3・10. 見た目のまとめ方が、出典から書いた様式・隠蔽と一致` `php-test: Colour key by phenotype` |
| C9 | 家系推定は、家系図の全員の遺伝子型の割り当てを数え上げた確率と一致する。成り立たない家系図には確率を作らず、矛盾として返す。逆に、成り立つ家系図を矛盾と言わない: 子の数は上限（AgapornisLoci::MAX_OFFSPRING）まで受け付け、超える入力は計算せずに上限を伝える（桁落ちした重みから結論を出さない）。 | `ref-check: 9. 家系推定の事後確率が総当たりと一致` `ref-check: 9. 矛盾した家系図は` `ref-check: E. 成り立たない候補が残らない` `php-test: Family inference: exact posterior` `php-test: Full review of genetics.php: fixed defects stay fixed` `ref-check: E. 決まらない遺伝子型を確定にしない` `ref-check: E2. 羽色の家系: 事後確率が総当たりと一致` `ref-check: E2. 羽色の家系: 成り立たない候補が残らない・成り立つ候補が消えない` `php-test: Family inference: the offspring limit is enforced on the server, and a full-size family is computed without underflow` |
| C10 | 仮定を置いて計算したときは、その前提を結果に載せる（隠れたスプリットなし・相が不明・羽色の読み方が2通り など）。 | `ref-check: 13. 記録の「不明」の座位: 前提に` `ref-check: 14. 「不明」の座位を記録の羽色から読む: 前提に載る` `php-test: Unknown is not wild type` `ref-check: 14. INO の個体のダークを不明にしたとき` `ref-check: 14. ダーク1因子のグリーンで、ダークもバイオレットも記録から決まらないとき` `php-test: Full review of genetics.php: fixed defects stay fixed` |
| C11 | 計画が勧める交配は、交配計算で実際に再現でき、目標が出る。 | `ref-check: 10. 計画の比較で、どの目標にも目標が生まれる最善の経路がある` `php-test: PathFinder: plans are reproduced with the calculator` `php-test: Full review of genetics.php: fixed defects stay fixed` `ref-check: 10. 計画の各世代の親が、前の世代の交配から実際に生まれる` |
| C12 | 色の署名・色名・国際名は、見た目と1対1に対応する。 | `php-test: Signature, colour name and international name agree` `php-test: Round trip: genotype -> colour -> estimate` `php-test: ALBS classes` |
| C13 | 遺伝の事実と判定は genetics.php にだけあり、JS は注入された表から引く。 | `script: ssot-literal-check` `script: js-check` `script: pedigree-check` `rule-lint: inject-genotype-data` `mut: hm-ssot-literal` `mut: hm-js-check` `mut: hm-pedigree-check` `mut: hm-inject` `script: browser-test` `mut: hm-darkness-from-colour` |
| C14 | 文書と画面の文言に書いた遺伝の数字は、計算と一致する。 | `php-test: UI text: the genetic numbers in the dictionary match the calculator` `script: doc-check` `mut: hm-readme-number` `script: browser-test` `mut: hm-js-count` |
| C15 | 検査は誤りを捕まえる。わざと入れた誤りは、どれも少なくとも1つの検査で NG になる。 | `script: mutation-test` `mut: hm-mutation-targets` `self: 誤りの一つひとつについて、入れた写しで検査が NG を出したかを数え、1つでも見逃せば NG（全量は CI の mutation.yml）` |
| C16 | 記録の読み方は1つ。遺伝子型が座位ごとの欄に書かれていても、連鎖する組のハプロタイプ（Z_linked・autosomal_1）にだけ書かれていても、交配計算・家族推定・健康の規則・繁殖計画は同じ遺伝子型を読む。旧い記録の移行は遺伝子型を変えない（座位キーで書かれた値も、登録画面の欄のキーで書かれた値も残す）。 | `php-test: Full review of genetics.php: fixed defects stay fixed` `script: js-check` `mut: hm-guardian-record-shape` `mut: hm-migrate-locus-keys` |
| C17 | 繁殖計画が言い切ること（「1世代で作出可能」・ペアの確率・「未保有」・「手持ちにある」）は、交配表の実計算と手持ちの記録から出す。目標の色の確率が 0 より大きいペアが無ければ「1世代で作出可能」と言わず、まだ居ない個体どうしの組に確率を出さない。連鎖の助言（Cis・Trans・相不明）は、確率の計算と同じ相の読み方から出す。 | `script: js-check` `mut: hm-planner-one-gen` `mut: hm-planner-final-prob` `mut: hm-planner-absent` `mut: hm-linkage-advice-phase` |
| C18 | 近交係数は Wright の F（父と母の血縁係数）。共通祖先を経路ごとに数え、共通祖先自身の近交も、一方が他方の祖先である組も数える。祖父母が自分の記録に無くても、登録済みの親の記録からたどる。計算は BreedingValidator.calcInbreedingCoefficient の1か所で、繁殖計画の最終世代（まだ居ない子どうし）も、組の選び方・警告も、同じ計算を使う。相手が決まらない計画に 0% と書かない。一方だけが他方の祖先である組は血統の矛盾にせず、近交係数で判定する（矛盾は、互いが互いの祖先のときだけ）。 | `script: js-check` `mut: hm-inbreeding-ancestor-f` `mut: hm-inbreeding-lookup` `mut: hm-inbreeding-own-record` `mut: hm-inbreeding-ancestor-conflict` `mut: hm-planner-final-f` `mut: hm-planner-pair-order` |
| C19 | 試し交配の助言は、その交配の子で実際に決まる方法を言う。ダークグリーンに見える個体（ダーク1因子かバイオレット1因子か）には、パーブルー系との交配を1つの助言として出し、グリーン系の子では決まらないこと・パーブルー系の子が出なければ2世代目が要ることを言う。 | `php-test: Test breeding: a dark-green-looking bird gets one joint advice that its chicks can actually decide` |
| C20 | 確率の表示は、丸めで「ありえない」「確実」に見せない。0 より大きい確率を 0.0% と書かず（<0.1%）、100% に届かない確率を 100.0% と書かない（>99.9%）。交配計算の札と繁殖計画（JS）は同じ規則で書く。 | `php-test: Display: a positive probability is never shown as 0.0%, and a probability below 100 is never shown as 100.0%` `script: js-check` `mut: hm-planner-pct` |
| C21 | 計算に付いて返る値も正しい: 相の推定が返す証拠の数（使った親・子の数）、試し交配の助言を出す条件（確定していない・90% 未満・候補が2つ以上）、繁殖計画の目標の必要な座位と難易度。2座位の同時推定の創始個体の事前分布（座位ごとの積）、対象と反対側の矛盾の検出、配偶子の組み合わせの確率（正で合計 1）、表示の丸めの境界、登録画面へ渡す表も同じ。壊れた記録のエラーの数、記録の相の確率の形、一覧を省く交配で載る遺伝子型、事前分布への依存の印、性別が不明の子の読み方、確定・助言・注釈の境界（99%・90%・50%）、繁殖計画の手順・注意・連鎖の要否・入手しやすさ・検算つきの鎖も同じ。事前分布への依存の印は、丸める前の確率で判定し、同率の候補の並び順に左右されない。市場の表に無い変異の入手しやすさは「容易」ではなく「不明」と出す。台帳で「いまの表では同じ意味」とした誤りの前提（色の表・座位の表・市場の表・ALBS の区分）は、試験で確かめる。機械的に作った誤りの標本と全数（2026-12-20）がすり抜けた箇所を、回帰テストで固定する。 | `php-test: Coverage gaps found by generated mutants: phase evidence counts, when a test breeding is proposed, planner target requirements` `php-test: Coverage gaps found by the full sweep of generated mutants: joint founder prior, contradiction on the other side, gamete products, display boundaries, injected tables` `php-test: Coverage gaps of generated mutants (records and phase): every broken part of a record is reported, recorded phase weights are used only when well-formed, unreadable chicks are skipped` `php-test: Coverage gaps of generated mutants (calculator lists and records): the cut list holds exactly the genotypes at or above the threshold, record drafts, splits, unknown loci filled from the colour` `php-test: Coverage gaps of generated mutants (family inference): prior-sensitivity mark, chicks of unknown sex, record notations, the 99% / 90% / 50% boundaries, which test breeding is proposed` `php-test: Premises of the generated-mutant ledger: the table facts that make its data-dependent entries equivalent still hold` `php-test: Coverage gaps of generated mutants (breeding plans and tables): steps, warnings, linkage needs and availability for every colour; evaluated chains against hand calculation` |
| C22 | 同時に成り立たない遺伝子型の組を、最有力として出さない。ダークとバイオレットを1組として推定したときは、2座位の最有力を最も確率の高い組にそろえ、「全座位が同時に正しい確率」には2座位の確率の積ではなく、その組の確率を使う。性別が不明の個体の伴性の座位も同じで、最有力を1つの性別にそろえ、性別と座位の組の確率を使う。 | `php-test: Family inference: for a bird of unknown sex the top sex-linked genotypes belong to one sex, and the all-loci probability uses that set` `php-test: Family inference: dark and violet inferred as a pair give a possible top pair, and the all-loci probability uses the pair, not a product` `ref-check: E2. 羽色の家系: 全座位が同時に正しい確率は、組の確率 × ほかの座位の最有力の積` |
| H1 | 規則表の規則は、対象の全ファイルの全箇所で検査され、当たるファイルの無い規則は不合格になる。 | `script: rule-lint` `mut: hm-rule-nofile` |
| H2 | 検証入口（agent-check）は、一覧に書いた検査をすべて呼び、どれか1つを外すと不合格になる。 | `rule-lint: agent-wired-contract-check` `script: doc-check` `mut: hm-agent-unwired` `mut: hm-agent-list-mismatch` `mut: hm-wiring-unfixed` |
| H3 | 実在する Skill と docs は、どれも CLAUDE.md から名指しされ、Skill は経路表で本文が届く。 | `script: route-check` `mut: hm-skill-unrouted` `mut: hm-doc-unnamed` `mut: hm-path-missing` |
| H4 | 核契約に名指しした検査は実在し、名前を変えれば不合格になる。 | `script: contract-check` `mut: hm-contract-missing` `mut: hm-contract-malformed` |
| H5 | 訂正の記録の各行は、昇格先まで書かれている。 | `script: doc-check` `mut: hm-corrections-empty` |
| H6 | CI は検証入口を全量で走らせ、ブラウザ検査の SKIP を許さず、正本・検査を変えたら mutation の全量を4つのジョブで走らせる。 | `rule-lint: ci-browser-required` `rule-lint: ci-mutation-shards` `rule-lint: ci-mutation-on-genetics` `mut: hm-ci-skip-allowed` `mut: hm-ci-shards` `mut: hm-ci-mutation-trigger` |
| H7 | 生成物（docs/compendium-errata.en.md）は、ソースから作り直した結果と一致する。 | `script: doc-check` `mut: hm-errata-edited` |
| H8 | 編集した直後に、そのファイルへ規則表と SSOT の検査が当たり、違反は次へ進ませない。 | `hook: .claude/hooks/post-edit-check.sh` `mut: hm-edit-hook` |
| H9 | 機械で決まるものはハーネスが自分で直す（README の機械的な数字、無効になった pre-commit）。 | `script: doc-check` `hook: .claude/hooks/session-check.sh` `mut: hm-readme-fix` `mut: hm-hookspath-repair` `mut: hm-test-count-drop` |
| H10 | 確かめられなかった検査（SKIP）があれば、検証入口は不合格になる（明示の AGENT_CHECK_ALLOW_SKIP=1 のときだけ通す）。 | `script: agent-check` `rule-lint: agent-skip-gate` `mut: hm-skip-gate` `mut: hm-skip-gate-rule` |
| H11 | コミット前の検査（pre-commit）は、コミットされる中身（ステージした内容）を検査する。作業ツリーだけを直しても、ステージした違反は通らない。 | `hook: .githooks/pre-commit` `mut: hm-precommit-index` |
| H12 | ハーネスの変異は、壊していない写しで検査が通り、書き換えでファイルが変わり、その約束に固有の目印が出力に出たときだけ「捕まえた」と数える（別の理由の NG を数えない）。 | `script: harness-mutation` `mut: hm-marker-guard` |
| H13 | 対象が1件も無い検査・存在しないファイルを指定した検査は、合格にしない（空振りを「違反なし」にしない）。 | `script: php-test` `script: rule-lint` `mut: hm-zero-tests` `mut: hm-typo-file` |
| H14 | 検証入口と CI は、検査を浅くする指定（ref-check --quick・SKIP を通す口・ui-fuzz の種と回数）を使わない。ui-fuzz は既定より浅い指定を受け付けない。 | `rule-lint: agent-no-weakening` `rule-lint: ci-no-weakening` `script: ui-fuzz` `mut: hm-agent-quick` `mut: hm-ci-shallow` `mut: hm-ui-fuzz-shallow` |
| H15 | 検査の中で PHP の警告が出たら、その検査は不合格になる（未定義の変数などで照合が空振りしても合格にしない）。 | `script: doc-check` `mut: hm-doc-check-warning` |
| H16 | 規則を書いた文書（CLAUDE.md・Skill・docs/ssot.md）の節は、1つ残らず台帳にあって守り方を宣言している。節を足す・本文を変えると、台帳を見直すまで不合格になる。名指しした検査は実在する。「規則なし」と宣言した説明・覚え書きの節は、指紋で固定しない代わりに、規則らしい文が1つも無いことを毎回確かめる。 | `script: rule-ledger` `mut: hm-ledger-edit` `mut: hm-ledger-new-section` `mut: hm-ledger-bad-check` `mut: hm-ledger-norule-rule` |
| H17 | JS の検査（js-check）の文脈は、画面と同じ定数を持つ。index.php が注入する定数のうち、検査が読み込む JS の参照するものが文脈に無ければ不合格になる（定数が無いために眠る分岐を、検査が「通った」と数えない）。 | `script: js-check` `mut: hm-js-check-context` |
| H18 | ハーネスの土台は、消すと落ちる。hook の登録（発動・自己監査・編集直後の検査）、自己監査が照合を呼ぶこと、pre-commit を有効にする手段、pre-commit が呼ぶ検査と終了コード、検証入口が検査の失敗を終了コードへ届けること、CI の起動条件（プルリクエスト・変異の全量の制限時間）を、注釈でない行で固定する。 | `rule-lint: hook-registered-session` `rule-lint: hook-registered-router` `rule-lint: hook-registered-post-edit` `rule-lint: session-calls-route-check` `rule-lint: session-repairs-hookspath` `rule-lint: install-hooks-sets-path` `rule-lint: precommit-route-check` `rule-lint: precommit-rule-lint` `rule-lint: precommit-ssot-literal` `rule-lint: precommit-exits-rc` `rule-lint: agent-propagates-failure` `rule-lint: agent-exits-rc` `rule-lint: ci-on-pull-request` `rule-lint: ci-mutation-timeout` `mut: hm-hook-reg-session` `mut: hm-hook-reg-router` `mut: hm-hook-reg-post-edit` `mut: hm-session-no-route-check` `mut: hm-session-no-repair` `mut: hm-install-hooks-empty` `mut: hm-precommit-no-route` `mut: hm-precommit-lint-commented` `mut: hm-precommit-ssot-swallowed` `mut: hm-precommit-exit-zero` `mut: hm-agent-swallow-rule` `mut: hm-agent-exit-zero` `mut: hm-ci-no-pull-request` `mut: hm-ci-mutation-short-timeout` `mut: hm-agent-fail-swallowed` |
| H19 | 検査の件数と例外の件数は固定されている（.claude/pins.tsv）。照合の節や対象が消えて件数が減っても、例外の印が増えても、検査は自分の件数を固定の値と照合して不合格になる。変えるときは、同じ変更で固定の値も変える。 | `script: js-check` `script: pedigree-check` `script: rule-lint` `mut: hm-pin-js-section` `mut: hm-pin-pedigree-cases` `mut: hm-pin-lint-allow` `mut: hm-pin-ref-cases` |
| H20 | 試験の広さは、機械的に作った誤りで測る。genetics.php の演算子・定数を 1 か所書き換えた誤りのうち、どの検査も落とさないものは、1 つ残らず台帳（.claude/auto-mutants.tsv）に分類（同じ意味・使っていない・穴）と理由つきで載っている。台帳の誤りは実在し、分類ごとの件数は固定されている。CI は push のたびに、コミットから作った種で標本を当て、genetics.php が変わった push では全数を自動で当てる（起動を人の記憶に頼らない）。 | `script: auto-mutation` `rule-lint: agent-wired-auto-mutation` `rule-lint: ci-auto-mutation-on-push` `rule-lint: ci-auto-mutation-sample` `rule-lint: ci-auto-mutation-all` `rule-lint: ci-auto-all-on-genetics` `rule-lint: ci-auto-changed-diff` `mut: hm-auto-all-manual` `mut: hm-auto-changed-open` `mut: hm-auto-unwired` `mut: hm-auto-ci-no-push` `mut: hm-auto-ci-fixed-seed` `mut: hm-auto-ci-no-all` `mut: hm-auto-fewer-kinds` `mut: hm-auto-ledger-stale` `mut: hm-auto-unlisted-survivor` |
| H21 | 乱数の検査（ref-check・ui-fuzz）を、固定の種の合格だけで「無い」と言わない。検証入口は既定の種で件数まで固定し、CI は push のたびに、コミットから作った新しい種でも回す。落ちた種は、出力の1行で手元に再現できる。種を渡しても場面が変わらなければ不合格になる。画面の操作の並びが単調でも不合格になる。 | `script: ref-check` `script: ui-fuzz` `rule-lint: ci-fresh-on-push` `rule-lint: ci-fresh-ref-check` `rule-lint: ci-fresh-ui-fuzz` `mut: hm-fresh-no-push` `mut: hm-fresh-fixed-seed` `mut: hm-fresh-ui-fixed-seed` `mut: hm-agent-seed` `mut: hm-ref-seed-ignored` `mut: hm-ui-seed-ignored` `mut: hm-ui-fuzz-order` |
| H22 | PHP の試験は、計算の結果を見て合否を決める。合格と書いてあるだけの試験（結果を見ない・例外でも合格）は不合格になる。 | `rule-lint: test-no-hollow-pass` `mut: hm-hollow-test` `mut: hm-hollow-passed` |

## 名指しから外している検査

いまは無い。落とす誤りを示せない検査は「守る検査」に名指ししない（名指しするなら、それを落とす誤りを scripts/mutation-test に足して
.claude/mutation-claims.tsv に結ぶ）。2026-12-19 に3つを外したが、同じ日に誤りを作って戻した:
「5. 性別と Z の本数が合う」（子の行に反対の性別を表示する誤り）・「10. 計画の各世代の親が…」（最終交配の親の割合を半分に申告する誤り）・
C4 の「Full review of genetics.php」（読めない遺伝子型に色を付ける誤り）。

## 保証する範囲・しない範囲

| 層 | 保証すること | 保証しないこと |
|---|---|---|
| L1 発動（skill-router・経路表） | 経路表の正規表現に一致した依頼では、Skill の本文が文脈に入る | 正規表現に一致しない言い回し（拾えなかった言い回しは経路表へ足すしかない） |
| L2 整合（route-check） | 実在する Skill・docs がすべて名指しされ、名指しの語で本文が届く | 名指しされた文書の中身が正しいこと・読まれた手順が守られること |
| L3 遵守（rule-lint・ssot-literal-check） | 規則表の規則が、対象の全ファイルの全箇所で守られている | 規則表に載っていない規則。文章だけの規則（Skill の観点など） |
| L4 契約（contract-check・harness-mutation・mutation-test） | どの約束にも検査と効き目があり、変異を入れると名指しの検査が落ちる | 変異として用意していない形の誤り。独立検算と本番が同じ出典の読み違いをしていること |
| L5 被覆（規則表の配線・CI の起動条件） | 検証入口から検査を外す・CI の起動条件や SKIP の禁止を外すと規則表が落ちる | 検査が試す入力の形の網羅（新しい形は人が足す）。CI の時間の上限 |
| 変異の健全性（harness-mutation） | 壊していない写しで検査が通り、書き換えでファイルが変わり、約束に固有の目印が出力に出たときだけ「捕まえた」と数える。表の変異は名前で1つ残らず照合する | 変異が、その約束の破れ方の代表であること（変異は破れ方の1つ）。目印が - の3つ（自己修復・コミット前の検査）は終了コードだけで判定している |
| 規則の台帳（rule-ledger） | 規則を書いた文書の節が1つ残らず守り方を宣言し、宣言の後に本文が変わっていない | 宣言の中身が正しいこと。judgment: と書いた節（26 個）の規則は機械では守られていない。docs の他の文書（設計憲法・証拠水準など）は台帳の対象外 |

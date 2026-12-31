# LLM Software Design Constitution — Compact Core

Before editing code, obey the project design constitution.

Runtime core:
- Read before editing.
- Find the SSOT before creating new facts.
- Preserve responsibility boundaries.
- Preserve dependency direction.
- Make the smallest correct change.
- Keep feature change, refactor, formatting, dependency update, and migration as separate approved changes.
- Treat auth, secrets, payments, migrations, deploys, destructive commands, external services, and production data as approval-required zones.
- Completion requires verification evidence. Treat an unverified success claim as incomplete.

Working sequence:
Audit → Fact Map → Constitution Check → Plan → Implement → Verify → Review → Report → Reflect.
For trivial changes, compress the report, not the discipline.

Stop conditions:
- SSOT not found.
- Boundary unclear.
- Dependency direction unclear.
- State owner unclear.
- Verification entrypoint unconfirmed.
- Dangerous zone touched.
- Same failure repeated twice.
- Required files cannot be read.

Harness placement:
- Keep only this core in CLAUDE.md / AGENTS.md / AGENT.md.
- Move long workflows to Skills.
- Move mandatory checks to hooks, CI, scripts, pre-commit, or review gates.
- Move task plans to PLANS.md / SPEC.md.
- Move full rules to docs/llm-software-design-constitution.md.
- If this file becomes a procedure manual, split it.
- Name every skill in the section "手順（Skill）" below, and register its route in .claude/skill-routes.tsv in the same change.
- Move machine-checkable rules to .claude/rule-lint.tsv in the same change that writes them.

Fact labels:
Use [FACT], [INFER], [ASSUMPTION], [UNVERIFIED], [RISK], [NEEDS APPROVAL] when reporting.

Before changing code, check:
Goal / SSOT / Responsibility / Boundary / Dependency / State / Data / Interface / Error / Idempotency / Auth / Security / Config / Compatibility / Testability / Observability / Simplicity / Minimal Diff / Operations / Learning.

Full constitution:
See docs/llm-software-design-constitution.md.

## このプロジェクトの核（Geno-Forge・SSOT）
- 遺伝の事実と判定規則（座位・アレル・遺伝子型の表記・色の遺伝子型・組換え率・表現と隠蔽・確信度）と、遺伝子型の文字列は genetics.php にだけ置け。
- JS では、page_data.php の pageConstants が注入する定数（一覧は docs/ssot.md）から遺伝の事実を引け。遺伝子型の中身は genodata.js の GenoData で座位名・アレル名を指定して引け。他の PHP では AgapornisLoci を呼べ。
- JS に遺伝の結果が要るときは、infer.php（genetics.php の Api）に答えさせよ。表示に使う事実だけを genetics.php の PageData::constants に足せ（index.php と検査は、この一覧をそのまま使う）。
- 書き込み・判定・依存の入口は .claude/ssot-doors.tsv の一覧だけにせよ。入口を通らないコードは scripts/ssot-doors が不合格にし、直し方を表示する。表の行や数を増やすのは、その事実がほかに無いと確かめたときだけにせよ。不合格の文には、必ず直し方を書け。
- 直しは、直す前と直した後の両方で確かめ、別の誤りを作っていないと示してから完了とせよ（手順は fix の Skill）。genetics.php の変更は、`scripts/before-after` が前後の版に同じ入力を解かせ、止まる・遅くなる直しを pre-commit で不合格にする。答えが変わった欄は、意図した変化かを1つずつ報告に書け。
- 個体の記録（デモ・サンプル）は ssot-data:begin 〜 ssot-data:end で囲み、正本の表記で書け。
- 検証入口は `bash scripts/agent-check`（Skill の登録の照合（route-check）・規則表（rule-lint）・PHP テスト（php-test）・血統書の一致検査（pedigree-check）・独立検算（ref-check）・SSOT リテラル検査（ssot-literal-check）・写しを作れる口の検査（ssot-structure）・入口の検査（ssot-doors）・正本の値をずらす検査（ssot-shift）・JS の一致検査（js-check）・README の数字の検査（doc-check）・核契約の照合（contract-check）・規則の台帳（rule-ledger）・ハーネスの検査の効き目（harness-mutation）・ブラウザ検査（browser-test）・画面の操作の乱数検査（ui-fuzz）・判定の要所の変異検査（mutation-test --targets）・機械的に作った誤りの台帳の照合（auto-mutation --list））。完了の報告には、その出力と終了コードを添えよ。CI（.github/workflows/verify.yml）は push ごとに `--light`（harness-mutation だけを外す）、週1回は全部を走らせるので、main へ入れる前に、手元で必ず `bash scripts/agent-check --auto` を走らせよ。前に全部合格した版からの差分が文書と規則だけなら、それを読まない検査を機械が省き、ほかは全部を走らせる。何を省くかを自分で決めるな。誤りを何百個も当てる重い検査（auto-mutation・mutation の全量）は、手元やサブエージェントで回さず、いつも作業ブランチの CI で 20 のジョブに分けて並行に走らせよ。genetics.php を変えたら、main へ入れる前に auto-mutation を必ずこの形で走らせよ（開始のボタンは利用者に頼む。手順は genetics-change の Skill）。クローンしたら `bash scripts/install-hooks` で pre-commit を有効にせよ。

## 文書（docs）
- 遺伝のデータ・判定・注入に触れる作業では、先に docs/ssot.md を読み、そこに書かれた正本の地図と規則に従え。
- 設計判断・危険領域・報告の形では、先に docs/llm-software-design-constitution.md を読み、そこに書かれた規則に従え。
- 計算の約束（確率の保存・Unknown ≠ Wild Type など）に触れるとき、精度を上げた・直したと主張するときは、先に docs/core-contract.md を読み、約束ごとの検査が通ることで示せ。
- 遺伝の事実・数値の典拠を調べるとき、採否を決めるときは、先に docs/evidence.md を読み、そこに書かれた証拠水準と記録の形に従え。
- 出典（Lovebirds Compendium）と実装の照合に触れる作業では、先に docs/audit-compendium.md を読み、そこに書かれた判定と未実施の項目に従え。
- 出典の誤植を扱うとき（計算例・回帰テストの期待値に出典の数字を使うとき）は、先に docs/compendium-errata.md を読み、そこに挙がった箇所の数字を使うな。英語の一覧 docs/compendium-errata.en.md は生成物なので、手で直さず python3 scripts/errata-en で作り直せ。
- レビューでは、先に docs/llm-harness-review-rubric.md を読み、そこに書かれた基準に従え。
- ハーネスの構造を変えるとき・別のリポジトリへハーネスの知見を渡すときは、先に docs/harness-method.md を読み、そこに書かれた仕組みの対応と反パターンに従え。
- 別のリポジトリの成果物の瑕疵を点検するときは、先に docs/defect-audit.md を読み、そこに書かれた流れと報告の形に従え。
- ハーネスの失敗が起きたら、docs/harness-corrections.md に1行追記し、実証された教訓だけを規則・テスト・hook・規則表へ昇格せよ。
- 作業計画は docs/PLANS.template.md の形で PLANS.md に書け。

## 手順（Skill）
- 設計監査（設計監査・現状把握・影響調査・design audit）では、先に .claude/skills/design-audit/SKILL.md を読み、その手順に従え。
- 直し（直し・直す・修正・バグ・不具合・瑕疵・bug）では、先に .claude/skills/fix/SKILL.md を読み、その手順に従え。
- 安全なリファクタ（リファクタ・リファクタリング・refactor）では、先に .claude/skills/safe-refactor/SKILL.md を読み、その手順に従え。
- コードレビュー（レビュー・差分・プルリク・review）では、先に .claude/skills/code-review/SKILL.md を読み、その手順に従え。
- 遺伝のデータ・判定の変更（遺伝・座位・アレル・遺伝子型・組換え・SSOT）では、先に .claude/skills/genetics-change/SKILL.md を読み、その手順に従え。
- 振り返り（振り返り・省察・自浄・retro・reflect）では、先に .claude/skills/reflection/SKILL.md を読み、その手順に従え。

## このファイルの保ち方
- Skill・サブエージェント・docs に手順や規則を置いたら、このファイルに「〈条件〉では、先に 〈パス〉 を読み、従え。」の1行を必ず足せ。このファイルから名指しされていない手順は、読まれないものとして扱え。
- Skill を足したら、「手順（Skill）」の1行と、.claude/skill-routes.tsv の「依頼文の正規表現・パス」の1行を、同じ変更の中で足せ。一致した依頼では、hook がその手順の本文を文脈へ直接入れる。
- 「手順（Skill）」の各行の括弧内の語は、.claude/skill-routes.tsv の正規表現でも同じ Skill に一致するように保て。セッションの開始時に `scripts/route-check` が、実在する全 Skill について名指し・登録・一致を照合する。
- 照合が `NG` を出したら、ほかのどの作業よりも先に、食い違っている箇所と修正案を報告し、直せ。登録か条件が食い違ったままの Skill は、読まれないものとして扱え。
- Skill や docs に「すべての〜に…を付けよ」「〜を使うな」のように機械で判定できる規則を書いたら、同じ変更の中で .claude/rule-lint.tsv に1行足せ。規則表に載っていない規則は、守られている保証がないものとして扱え。
- 規則を書いた文書（scripts/rule-ledger の files の行）の節を足した・本文を変えたら、足した文の守り方（検査の名指しか、機械で確かめない理由か、規則を持たない節であること）を決めて .claude/rule-ledger.tsv を直し、`bash scripts/rule-ledger --accept` で指紋を書き直せ。台帳に無い節・本文の変わった節は、見直されていない規則として扱え。
- 規則の意図した例外は、該当行かその直前の1行に `lint-allow:<id>` と理由を書け。
- 手順の本文はここに書かず、Skill か docs に置け。ここに置くのは、核と、名指しの1行だけにせよ。

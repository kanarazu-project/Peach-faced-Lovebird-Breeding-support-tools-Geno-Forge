---
name: genetics-change
description: Use when changing genetic data or genetic logic in this simulator — loci, alleles, genotype notation, colour definitions, recombination rates, inheritance, family inference, phenotype confidence, or anything the JS side shows about genetics.
---

# Genetics Change Skill（遺伝のデータ・判定を変える手順）

## Purpose
Keep `genetics.php` the single source of truth (SSOT) for every genetic fact and rule. The full map is `docs/ssot.md`.

## Preconditions
- Read `docs/ssot.md` and locate the SSOT entry for the fact or rule you change.
- Freeze unrelated changes: one genetic change per commit.

## Steps
1. Find the SSOT. Search every class of `genetics.php` for the existing constant or function; `docs/ssot.md` says which class owns what. Extend it there.
2. Change `genetics.php` only. Write new genetic facts as constants or functions in `genetics.php`.
3. When JS needs the result of a rule, let `infer.php` answer it. Never hand JS the material a rule works on (inheritance type, dominance, which loci hide which): the page would decide on its own. When it needs a fact for display, add the field to `PageData` in `genetics.php` (`PageData::constants()`; `PageData::genotypes()` for a `GENOTYPE_DATA` field) and to the table in `docs/ssot.md`; `scripts/js-check` fails on a field that no JS reads. `page_data.php` puts that list and the page's own values (dictionary, version, CSV words) together, and `index.php`, `debug_test.php`, `scripts/js-check` and `scripts/pedigree-check` all use it; do not write a separate injection line.
4. In JS, read the injected constant through `genodata.js` (`GenoData.colour`, `GenoData.ancestors`, `GenoData.health`), or ask the server. A check that builds birds uses `scripts/facts.js`. Keep JS to rendering, input handling and table lookups; write no genotype strings in JS or in PHP files other than `genetics.php`. In other PHP files, call `AgapornisLoci` (e.g. `wildGenotype()`, `canonicalGenotype()`, `genotypeOptions()`).
4a. Bird records (demo or sample data) go inside `ssot-data:begin` / `ssot-data:end` blocks and use canonical genotypes and defined colour keys.
4b. Follow `.claude/skills/fix/SKILL.md` before and after the edit, also when the change is not a fix.
5. Add a regression test that fails on the code before your change, and confirm that it fails there. Put PHP behaviour in `debug_test.php`; put JS behaviour and JS/PHP agreement in `scripts/js-check` (node) or `scripts/browser-test` (real browser). All three run in `scripts/agent-check`.
6. If the change is visible to users, update `README.md`, `genetics_summary.txt` and the in-app README (`readme.php` + `readme_lang.php`, every language) in the same change.
6a. Whenever `genetics.php` changed, run the full generated-mutant set on the working branch in CI before the change goes to main: 20 jobs in parallel, free for this public repository. Always do it there, not here and not in subagents (they share this machine's CPUs).
    1. Push the branch. Finish every edit to `genetics.php` and the tests first: the run counts only for the commit it ran on.
    2. A cloud session's token gets 403 on workflow dispatch, so ask the user, with the link, to press Actions → auto-mutation → Run workflow and to choose the working branch instead of `main`.
    3. Confirm with `gh api` that the run's `head_sha` is your commit and that 20 jobs started, then run `agent-check` here while it runs.
    4. Go on to main only when all 20 jobs passed. A survivor needs a test, or a ledger row with a reason. A ledger row that is now detected is stale: delete it and lower its count in `.claude/pins.tsv`. Check the fix here with `bash scripts/auto-mutation --only <id>`; a new test needs no second full run, a changed `genetics.php` does.
    `agent-check` only checks that the ids exist, and the scheduled run comes once a week, so without this step a hole or a bug stays on main for up to a week. If the user cannot start the run, wait and say so; do not run the full set here.
6b. When you change a genetic rule or calculation, ask for Actions → mutation in the same visit as auto-mutation: a new rule can hide an error that a check used to catch, and the record does not show it. A record of a caught error also goes stale when its named check changes. If `bash scripts/mutation-test --targets` lists more than a few such errors (any change to `scripts/ref-check` does), do not run them here: push, ask the user to start Actions → mutation on the working branch, together with auto-mutation when that is due, then read the 20 job logs into the record with `bash scripts/mutation-test --take <logs>` and commit it.
7. Run `bash scripts/agent-check --auto` (a genetics change always gets every check; it includes `scripts/ssot-literal-check`, `scripts/js-check` and `scripts/browser-test`) and keep its output for the report.
8. When the change introduces a new machine-checkable SSOT rule, add one row to `.claude/rule-lint.tsv` in the same change and seed one violation to confirm it fails.

## Output
- SSOT entry changed (file / constant / function)
- Injection points touched (`PageData::constants()` entries)
- JS consumers checked
- Regression test (name, and its failing output before the change)
- `scripts/agent-check` output and exit code
- `scripts/change-scope`: its last line, and the declaration (`.claude/change-scope.tsv`: each changed field with its reason)
- Docs updated

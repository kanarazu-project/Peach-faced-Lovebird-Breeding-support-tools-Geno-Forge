---
name: code-review
description: Use to review a diff for correctness, regressions, missing tests, design boundary violations, security risks, and documentation drift.
---

# Code Review Skill

## Mode
Operate read-only. Leave all files unchanged.

## Steps
1. Identify changed behavior, not only changed files.
2. Check SSOT, responsibility, boundary, dependency, state, error handling, auth, security, compatibility, tests, and observability.
3. Separate confirmed findings from hypotheses.
4. Report style-only issues only when they hide a correctness or maintainability problem.
5. Require evidence for each finding.
6. For a fix, look for the defect it makes: check it against `.claude/skills/fix/SKILL.md`, and for `genetics.php` read every field `bash scripts/before-after <base>` lists as changed.

## Genetics lenses (for genetics.php and anything that shows genetic results)
Read the code under review through each lens separately; for a large file, split it into ranges and give each range all the lenses (the 2026-12-09 full review of genetics.php found 10 result-changing defects that all existing checks had passed).
1. **Probability**: sums to 1 per sex, nothing dropped silently, normalisation, double counting (docs/core-contract.md C1–C2).
2. **Unknown ≠ wild type**: missing, unreadable or "unknown" input is never filled with the wild type without saying so (C3–C4).
3. **Sex chromosomes**: hens hemizygous, no W on cocks, daughters take the father's Z (C5).
4. **Linkage and phase**: rates from the source, unknown phase averaged and declared, haplotypes kept consistent with per-locus values (C6).
5. **Epistasis and look-alikes**: INO hides seven loci; dark vs violet in the green series; eumelanin combinations (C7–C8).
6. **Input shapes**: vary the shape, not only the values — blank pedigree positions, unknown sex, records with and without haplotypes or an unknown-loci list, colours with two readings.
7. **Claims in text**: every percentage or generation count in a plan or message is reproduced by running the calculator on the pairing it names.
8. **Sources**: a genetic fact cites docs/evidence.md at its evidence level; a change of fact is a genetics change, not a review fix.

## App-wide lenses (for a defect check of the whole app)
Give each lens to a separate reader with its own copy of the tree; a reader proves a finding by running it, on the version before the change as well, and also runs the healthy case that must stay quiet. The 2026-12-28 check with these ten lenses found defects that every existing check had passed, three of them made by the fixes just before it.
1. **Silent failure**: for every catch, default value, early return and dropped row, what does the user see when it happens? A failure, an unread column or a misspelt field is named, never skipped as if it had worked.
2. **Delivery**: every value, caution and assumption the server computes reaches the screen, print and CSV; every key the screen reads exists in the answer.
3. **Twins**: a fix or rule on one side (sire/dam, form/import/family map, health check/plan, registered/removed bird) is also right on the other.
4. **Unexecuted paths**: measure the statements no test runs, then drive them by hand; separate dead code from code nobody connected.
5. **Assumptions**: list what each number assumes and how far it moves without it; the assumption stands beside the number, and nothing resting on one is called certain.
6. **Healthy input refused**: simulate real broods and records; no true parentage, safe pair or correct file is refused, warned about or dropped.
7. **Weight**: compare CPU time, memory and the number of reads with the version before, and at 2 and 4 times the birds.
8. **Evidence chain**: follow each claim from docs/evidence.md to the constant to the sentence and back; no sentence is stronger than its evidence.
9. **Cautions together**: run many pairs and look at what appears at the same time; no "best" beside "forbidden", no advice that leads to a dead end, the gravest first.
10. **Side effects**: diff all saved data before and after every operation; only what the operation promised changes.

## Findings are claims until verified
- A finding from a reviewer, a sub-agent or another model is a claim. Reproduce it on the current code with a command and its output before reporting it as confirmed; otherwise label it unverified.
- Sort confirmed findings into safe fixes and decisions (policy, naming, evidence choices). Report decisions; do not apply them silently.
- A fix is shown by a regression test that fails on the old code and passes on the new one. After changing an inference or calculation path, have the full `scripts/mutation-test` run once, where step 6 of `.claude/skills/genetics-change/SKILL.md` says (never locally): `--targets` only checks that the mutation sites exist and that every error has a record of being caught by its named checks (`.claude/mutation-proof.tsv`, written by `scripts/mutation-test --pending`; never by hand).
- A fix handed over by someone else (another model, thread or persona) is a claim even when all its own checks pass: those only cover the failures its author thought of. Before taking it in, build counterexamples for three suspicions: the same kind of mistake left in another place; something the old code got right that the fix now gets wrong; a healthy input the fix now rejects. Run each counterexample on the old code too, to tell a new defect from an old one, and record your own corrections separately from the handed-over change.

## Output
- Summary
- Required Findings
- Optional Improvements
- Missing Verification
- Approval Risks

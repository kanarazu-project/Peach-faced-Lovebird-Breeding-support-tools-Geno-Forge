---
name: reflection
description: Use at the end of a task, or when asked to reflect, to turn this session's own failures into self-repairing or blocking mechanisms in the harness, each proven by seeding the failure.
---

# Reflection Skill（自己省察と自浄）

## Purpose
Turn what went wrong in this session into a mechanism that catches or repairs it next time, without relying on anyone remembering. A lesson that stays as text is not a fix.

## When
- At the end of a task (the Reflect step of CLAUDE.md's working sequence).
- When the user asks to reflect, or a failure was found by a later check, by CI, by the user, or by another reviewer.

## Steps
1. **Collect evidence, not impressions.** List concrete events of this session:
   - NG outputs and CI failures; commits that fixed an earlier commit of this session; work redone or reverted.
   - Corrections by the user or a reviewer; defects that a later check (full mutation-test, ref-check, a review) found after an earlier check passed.
   - The same manual step done twice or more (e.g. fixing README numbers by hand).
   - Environment drift (a hook or tool that silently stopped working).
2. **Name the root-cause class of each event**, not "be more careful". Classes seen in this repository:
   - a hard-coded expectation that went stale (`browser-test` colour name, README numbers);
   - a mapping by position instead of by name (mutant tags);
   - a check blind to an input shape (blank pedigree positions, unknown sex, haplotype records);
   - a check living in a test whose name says something else (ALBS check inside the prior-sensitivity test);
   - a manual step that depends on memory (running the full mutation-test after changing inference);
   - a check that passes when it could not check (a rule with no matching file, a SKIP in CI);
   - environment drift (core.hooksPath lost when the container was replaced).
3. **Choose the strongest mechanism that fits**, in this order:
   1. **Self-repair** — the harness fixes it itself (`scripts/doc-check --fix` re-staged by pre-commit; the session hook re-enabling pre-commit).
   2. **Derive instead of duplicate** — make the check compute its expectation from the source of truth (`browser-test` asks `generateColorName`).
   3. **Blocking check** — a script or rule-lint row that exits non-zero; never a warning that passes.
   4. **Automatic trigger** — CI or a hook that runs the step nobody should have to remember (`.github/workflows/mutation.yml`).
   5. **Skill or docs text** — last resort; say in the record that it is not machine-enforced.
4. **Prove it by seeding the failure.** Reintroduce the failure on purpose (a broken number, a renamed file, a reversed name order, a missing path), confirm the mechanism fires (NG, or the automatic fix), then restore. Mutate in a way that does not depend on call count or state, or the proof can pass by accident.
5. **Record it** in `docs/harness-corrections.md` as one row (date | what happened | root cause | lesson | promoted to). `scripts/doc-check` rejects a row with an empty "promoted to". If no mechanism is possible, write why in that column.
6. **Name what you added.** New Skill → CLAUDE.md line and `.claude/skill-routes.tsv` row in the same change; new rule → `.claude/rule-lint.tsv`; new check → `scripts/agent-check`, the CLAUDE.md and README lists (`scripts/doc-check` 13), and `docs/ssot.md`.
7. **Run `bash scripts/agent-check --auto`** and report its output and exit code with the list of mechanisms and their seeded-failure evidence.

## Output
- Events (evidence) → root-cause class → mechanism → seeded-failure result, one line each
- Lessons not turned into a mechanism, with the reason
- `scripts/agent-check` output and exit code

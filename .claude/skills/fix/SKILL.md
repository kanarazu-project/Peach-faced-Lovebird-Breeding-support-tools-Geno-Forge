---
name: fix
description: Use whenever a bug or a defect is fixed. Shows that the fix makes no new defect.
---

# Fix Skill（直しが別の誤りを作らないための、前後の確かめ）

## Purpose
A fix is a change like any other: in the 14th round of checks, six of the findings had been made by earlier fixes, and the fixes of that round made two more (a plan three times slower, a crash on one kind of record). Show that a fix does only what it says.

## Before the edit
1. Reproduce the defect on the current code with a command, and keep the output.
2. Write down three things: what the fix changes, what must stay the same, and who relies on the code you will touch. Find the last with `grep` over PHP, JS, `scripts/` and docs: callers, the other side of the pair (sire/dam, form/import/family map, health check/plan), and every place that states the same rule in words.
3. For each caller, ask what happens with the inputs the fix was not written for: missing or unknown values, one bird in two roles, a list of none, one and many, records read in the other order. Add the risky ones to the regression test.
4. One commit holds one cause. Write what may change into `.claude/change-scope.tsv` before the edit (the form is at the top of `scripts/change-scope`): `base` (`git rev-parse HEAD`), `why` (one sentence), and one line for each field of an answer or of the screen that step 2 said would change. A fix that should change no answer has no such line. Do not add a new message, option or feature inside a fix: propose it as its own change.
5. For a change of the screen, run `bash scripts/browser-test --flow '<name>'` for the flows it touches, so that a later failure is known to be new.

## After the edit
6. Run the regression test on the old code (it must fail) and on the new code (it must pass).
7. Run `bash scripts/change-scope` (the pre-commit runs it too). It gives the version before and the version after the same random flocks (`scripts/before-after`, when `genetics.php` changed) and the same steps on the screen (`scripts/page-before-after`), and compares every changed field with the declaration of step 4. A stop, a slowdown, a changed field that is not declared, and a declared field that did not change all fail. For a field that is not declared, look at one example (`bash scripts/before-after --show <number>`) and decide first whether the fix made a defect; add the line to the declaration only when the change is what the fix is for. Never widen the declaration to get past the check.
8. When the screen or the saved records changed, also run `bash scripts/js-check`, `bash scripts/browser-test` and `bash scripts/ui-fuzz` on a copy of the tree. `before-after` does not see them.
9. Before a version goes to main, run `bash scripts/before-after origin/main` too: small slowdowns add up over several commits.

## Output
- What the fix changes, and what it was meant to leave alone
- The regression test, failing before and passing after
- The last line of `change-scope`, and the declaration (each changed field with its reason)
- The defects the fix itself made, counted, even when they were caught before the commit

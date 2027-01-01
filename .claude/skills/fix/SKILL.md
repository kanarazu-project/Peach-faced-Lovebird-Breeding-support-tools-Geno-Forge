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
4. For a change of the screen, run `bash scripts/browser-test --flow '<name>'` for the flows it touches, so that a later failure is known to be new.

## After the edit
5. Run the regression test on the old code (it must fail) and on the new code (it must pass).
6. When `genetics.php` changed, run `bash scripts/before-after` (about a minute and a half). It gives the same random flocks to the version before and the version after. A stop or a slowdown fails. For every field listed as changed, decide whether step 2 said it would change; look at one example with `--show <number>`. A change that step 2 did not name is a defect of the fix: go back to step 2.
7. When the screen or the saved records changed, run `bash scripts/page-before-after` (about 20 seconds): the version before and the version after do the same steps, and every text, field, saved value and request that differs is listed. Read the list as in step 6. Then run `bash scripts/js-check`, `bash scripts/browser-test` and `bash scripts/ui-fuzz` on a copy of the tree. `before-after` does not see them.
8. Before a version goes to main, run `bash scripts/before-after origin/main` too: small slowdowns add up over several commits.

## Output
- What the fix changes, and what it was meant to leave alone
- The regression test, failing before and passing after
- The last line of `before-after`, and for each changed field one sentence saying why it changed
- The defects the fix itself made, counted, even when they were caught before the commit

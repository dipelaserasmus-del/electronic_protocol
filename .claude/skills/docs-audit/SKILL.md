---
name: docs-audit
description: Audit the whole documentation of this repository (Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ) against the plan and the code — OWNER-TODO (owner items recorded elsewhere but missing, stale lines), HANDOFF, the tracker, the knowledge base (docs/agent), the feature guides and the manual — and fix the drift in one PR. Use at the end of each batch, when the owner asks whether the docs or OWNER-TODO are up to date, or after several sessions worked in parallel.
---

# Audit the documents

`close-task` keeps the documents right **for one task**; this skill looks across **all** of them for what slipped
between tasks: an owner action written only in a report or the manual, a decision that changed, a knowledge-base page
that missed a batch, a manual page that describes an old screen. It found five such items the first time it was done by
hand ([Z11](../../../docs/reports/Z11.md)).

Work on a branch `task/<ID>-docs-audit` (a new ID in `tasks.toml`, phase Z) and close it with `close-task`. Report each
finding with where it was found, and what was done.

## 1. Sources of truth

Read, newest first: `docs/plan/tasks.toml` (statuses), the top of `docs/plan/TASK-LOG.md` since the last audit (find it
with `git log --oneline --grep docs-audit`), `docs/plan/HANDOFF.md`, the last `docs/reports/BATCH-*.md`, the reports of
the tasks since then, and `git log --merges --oneline origin/master` for PRs without a task (`docs/…`, `claude/…`
branches).

## 2. OWNER-TODO.md

- **Every owner item is there**: for each task since the last audit, its report's *Owner actions*, «your call» /
  «waiting on the owner» in HANDOFF, «What is left for you» / «What is next» in the batch summary, and notes in the
  manual addressed to the office («subscribe to …», «once, …»). Each one is a try-it step, a question or a deployment
  item in OWNER-TODO. Search: `grep -rn -i "owner action\|your call\|you can\|once,\|after some weeks" docs/reports docs/plan/HANDOFF.md`.
- **«▶ Your next message»** names every open step of the current batch, the open questions and the next decision.
- **Nothing stale**: a ticked step's follow-up still visible elsewhere if it is still to do; *Already decided* lines
  still true (e.g. something «declined» that was later built); questions already answered moved with their date.
- Step numbers: no duplicates (`grep -oE '\*\*[0-9]+\.\*\*' OWNER-TODO.md | sort | uniq -d`); gaps are fine when
  *Already decided* says why.

## 3. Plan and hand-off

- `python3 docs/plan/tools/pert.py --check`; every merged task is `done` with its `pr`.
- HANDOFF's *Current state* and *Open items* match the newest reports (a finished feature not «in progress»).
- Every task in the log has `docs/reports/<ID>.md` (or says in the log why not).

## 4. Knowledge base and guides

- `docs/agent/README.md`: every area, guide and command in the table; no «in progress» for finished work.
- `docs/agent/ARCHITECTURE.md`: the services (`ls app/Services`), models (`ls app/Models`), commands
  (`grep -h signature app/Console/Commands/*.php`), front-end modules (`ls resources/modern`), CI jobs
  (`grep -E '^\s+name:' .github/workflows/ci.yml`), test counts and PR range match the code.
- `PITFALLS.md`: lessons from the recent reports and sessions that cost time are there once.
- Each feature guide (`docs/<AREA>.md`) touched by the recent tasks has a newer `Last update:` than their merge.

## 5. The manual

For each user-visible task since the last audit (report has a try-it step or screenshots): its pages in `docs/manual/`
describe the current screen. Use the `update-manual` skill for every gap; run its link check over the whole manual,
and `python3 tools/manual_parity.py` (the Greek edition, `docs/manual/el/`, says the same as the English one).

## 6. Close

Fix everything found in the same PR (small, mechanical fixes) or, for a real change of meaning, ask the owner in
OWNER-TODO's *Questions for you*. The report lists: findings, fixes, questions. Then `close-task`.

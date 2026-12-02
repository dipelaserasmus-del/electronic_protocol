---
name: close-task
description: Close a task in this repository (Ηλεκτρονικό Πρωτόκολλο) — the evidence report, the tracker, PROGRESS.md, HANDOFF, the task log, OWNER-TODO, the feature guide and knowledge base, then the PR, CI, review comments and the merge. Use whenever a task's code or docs change is ready to commit, before opening or merging its PR, and when the owner asks to "finish", "ship", "open the PR" or "merge" a task here.
---

# Close a task

The rules are in [`CLAUDE.md`](../../../CLAUDE.md) (workflow, hard rules) and
[`docs/agent/CONVENTIONS.md`](../../../docs/agent/CONVENTIONS.md) (documents); the traps in
[`docs/agent/PITFALLS.md`](../../../docs/agent/PITFALLS.md) («Git and GitHub»). This skill is the checklist that applies
them in order, so nothing is left for «a docs PR at the end» (the owner forbids that, also for stacked PRs).

`<ID>` is the task's ID (e.g. `R1r`, `Z11`); `<N>` the PR number. Times: `TZ=Europe/Athens date '+%F %H:%M'`; every
`Last update:` / `Current state —` / log row uses that time.

## 0. Before anything

- Another session may share the checkout: `git branch --show-current` and `git status` (each alone); if another
  session is active, work in a worktree or wait.
- On a branch `task/<ID>-<slug>` from an up-to-date `master`, never on `master`.

## 1. Verify

- PHPUnit for behaviour: `./dev.sh test` (or a filter). A review fix gets a test that fails without it.
- Anything the owner sees: a browser test in `e2e/tests/`, evidence with
  `EVIDENCE=<ID> ./dev.sh e2e <spec> -g "<test>"` (screenshots to `docs/reports/img/<ID>/`). Never take inbox
  screenshots another way (the dev inbox may hold private e-mails); look at each picture before committing it.
- The manual: follow the `update-manual` skill for anything a user, administrator or system operator sees or does
  (pages, the affected pictures only, links); the report says «Manual: …» or «Manual: no change».

## 2. Documents, all in this PR

1. **Report** `docs/reports/<ID>.md`: title `# <ID> — <what, in plain words>`, `Date:` (Greek time) and who asked;
   sections *What was wrong* (or *What was asked*), *What changed*, *How it was verified* (tests, browser, screenshots),
   *Owner actions*. Plain English for the owner; Greek screen labels in italics. No real data.
2. **Tracker** `docs/plan/tasks.toml`: the task's line
   `{ id = "<ID>", title = "…", phase = "…", batch = N, size = "S|M|L", deps = [...], status = "done", pr = <N> }`
   with a `# owner, <date>: …` comment above for a new request. Then `python3 docs/plan/tools/pert.py` and
   `python3 docs/plan/tools/pert.py --check`.
   Before the PR exists, write the line without the number, open the PR, then add `pr = <N>` and the `#<N>` in the
   logs in a second commit.
3. **Task log** `docs/plan/TASK-LOG.md`: a row on top `| <time> | <ID> | #<N> | <what changed, for an agent> |`;
   its `Last update:` gets `<ID>; ` in front.
4. **HANDOFF** `docs/plan/HANDOFF.md`: `## Current state — <time> (<ID> …; …)`; the same row on top of *Recent tasks*;
   the bullets / *Open items* if the state or what waits on the owner changed.
5. **OWNER-TODO.md** (the owner's list, most important first):
   - `Last update: <time> (<ID> <one line>; …)` — new text in front of the old;
   - a **try-it step** for anything the owner can see or run: the next free number
     (`grep -oE '\*\*[0-9]+\.\*\*' OWNER-TODO.md | tr -dc '0-9\n' | sort -n | tail -1`, plus one), under a `###`
     heading named after the change and `(<ID>)`, in the form `- [ ] **<n>.** *Update*, then …: what to do, what
     they should see`;
   - the step's number in **«▶ Your next message»**, and any decision in **Questions for you**;
   - owner actions from other places (a manual note, a «your call» in HANDOFF or a report): they belong here too;
   - the owner's answers: tick the step `[x]` with `*(Done <date>: ok.)*`; a settled question moves to *Already
     decided* with its date; fix lines that are no longer true.
6. **The feature guide** of the area (`docs/<AREA>.md`, see the table in `docs/agent/README.md`) and its stamp.
7. **Knowledge base** `docs/agent/`: a new area or command → the README's table; a new service, model, table,
   command, front-end module or CI job → `ARCHITECTURE.md`; a lesson that cost time → one line in `PITFALLS.md`;
   a new way of writing code → `CONVENTIONS.md`. Update each page's `Last update:`.
8. **Batch end** (when the owner's batch is complete): `docs/reports/BATCH-<n>.md` (what it did, what is left for the
   owner to verify, what is next) and OWNER-TODO's «Your next message» pointing to it; then a `docs-audit` (its own
   small task) for what slipped between the batch's tasks.

Self-check, the same as CI's *Task documents* check (Z14), which a PR cannot merge without:
`python3 docs/plan/tools/check-task-docs.py --branch "$(git branch --show-current)" --pr <N>` (before the PR exists,
leave out `--pr`; the tracker's `pr` is then still missing). A code PR needs the report, `tasks.toml` (status done,
`pr`), new rows for `<ID>` in the task log and HANDOFF, and OWNER-TODO (at least `Last update:`); a documents-only PR
OWNER-TODO or the task log. A real exception: the label `skip-docs-check`, with the reason in the PR.

## 3. Commit, push, PR

Run each git / gh step as **its own command**: no `&&`, `;` or pipes around `git commit`, `git push`, `gh pr …`.

- `git add <files>` — never `local-data/`, `.env*`, real data, private e-mails or screenshots of the real copy.
- `git commit -F <file>` (message in a file): `<ID>: <what>`, a body that says why, the attribution lines of the
  session. No model names elsewhere in code or docs.
- `git push -u origin task/<ID>-<slug>`.
- `gh pr create --base master --title "<ID>: …" --body-file <file>`: what and why, how verified, owner actions.
- Stacked on another open PR: base = that branch; after it merges, `gh pr edit <N> --base master`. Force-push is
  refused: see PITFALLS for the `commit-tree` merge and for closing/reopening a PR when a push starts no CI.

## 4. CI

- First `gh pr checks <N>` until it lists the jobs (right after a push it says «no checks reported»), then
  `gh pr checks <N> --watch --required --interval 30` in the background.
- All **required** jobs green, *Task documents* included. the macOS legs (`dev.sh on macos-latest`, `macos-15-intel`) are optional (owner, 2026-12-01): don't wait for it or
  re-run it; read it only if it ran and failed.
- A red job: read its log (`gh run view <run> --log-failed`; while other jobs still run:
  `gh api --allow-escape-sequences repos/dipelaserasmus-del/electronic_protocol/actions/jobs/<job>/logs`), fix the cause with a test. Never weaken or skip a test.

## 5. Review comments

- `gh pr view <N> --comments` and
  `gh api repos/dipelaserasmus-del/electronic_protocol/pulls/<N>/comments` (the bot posts inline findings).
- For each finding: verify it in the code. Real → fix with a test, commit, push; reply on its thread:
  `gh api repos/dipelaserasmus-del/electronic_protocol/pulls/<N>/comments/<comment id>/replies -f body="Confirmed and
  fixed in <sha>. …"`. Not real → reply why, with the evidence.
- After fixes, comment `@codex review` on the PR (it reviews only the commit it was opened on) and wait for its answer.

## 6. Merge

- Only with required CI green and every finding answered: `gh pr merge <N> --merge` (a merge commit; the owner
  allows this without asking). Branches are kept; merged ones are deleted in bulk only when the owner says so.
- Then `git switch master` and `git pull --ff-only` (each alone).
- Tell the owner in a few lines: what changed for them, the step numbers to try, any question.

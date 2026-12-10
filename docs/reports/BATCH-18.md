# Batch 18 — the finishing touches: completeness, the manual, security, the roles' days (2026-12-09 / 12-10)

Last update: 2026-12-10 05:40 (the batch closed: six tasks in one PR, [#343](https://github.com/dipelaserasmus-del/electronic_protocol/pull/343),
merged only after its required CI jobs were green and the automated review was answered; the last docs audit at its end)

You asked for the last batch before the move: check that nothing you wanted is missing, update every manual, audit the
documents, save a milestone, review the whole code again for security and bugs, simulate each role's work, and act as
a penetration tester. Every step was done by several independent reviewers, and **every finding was confirmed by a
second reviewer who tried to refute it** before anything was changed; every fix has a test that fails without it.

**What you have now, in one paragraph:** nothing you asked for is missing (the 11 gaps found are fixed or are your
questions 16–17). The manual matches the application on all 46 pages. Each role's ordinary day runs as a browser test.
The third security review found 45 problems (2 high), all fixed but three you decide; the penetration test found
nothing critical, high or medium, and its 14 low findings are mitigated. Two more rounds reviewed the fixes themselves
and found 23 gaps, all fixed. The test suite has grown to about 1,580 PHPUnit tests and 305 browser tests.

| Task | Result | Report |
|---|---|---|
| Z31 | Everything you asked for (344 items: the backlog, the traceability table, your decisions) checked against the code: 11 gaps, fixed (CI's `npm audit` blocking, a folder code without the dot, a request id on every log line, stale role texts) or recorded as questions 16–17 | [Z31](Z31.md) |
| M3 | The milestone before this batch: tag `milestone-M3-batch-17` on `1a0335ab` (you push it: step 233) | [MILESTONES](../plan/MILESTONES.md) |
| Z34 | A typical day of each of the five roles as 45 browser tests; fixed what they found: *Απόδειξη* offered to readers, a reader's done date editable after marking done, date errors twice, *Τελευταία αλλαγή* naming the creator, the history's labels (step 227) | [Z34](Z34.md) |
| Z32 | The manual (user, administrator, system operator) and DEPLOYMENT.md read against the code and the running application: 98 fixes, 26 more after a third reading, 10 pictures retaken | [Z32](Z32.md) |
| Z33 | Third security and bug review in nine areas: 45 confirmed (2 high: the full backups stopped after a migration run as root; `./dev.sh real` published the real database on the network), 42 fixed, C8 / C28 your questions 19–20, C29 partly; a review of the fixes found 18 more (one high), all fixed (steps 228–232) | [Z33](Z33.md) |
| Z35 | Penetration test of the running application by six testers: 14 low or informational findings, 13 mitigated (the server answers only to its own names, *Να με θυμάσαι* 30 days, the password typed again is limited, no invisible characters in file names, …), P1 your question 18; a review of the mitigations found 5 gaps, all fixed | [Z35](Z35.md) |
| Z36 | A review of the mitigations (5 gaps fixed: a blocked type behind an invisible character, «Να με θυμάσαι» days on the server, …), this summary, the last docs audit (27 findings fixed), OWNER-TODO | [Z36](Z36.md) |

How it was made safe: the fixes were written in separate copies of the code, each with its whole test suite green,
then merged and the whole suite run again on MySQL 8.4, plus the browser suite on the running stack and the shell
tests of `dev.sh` and `ops.sh`. CI runs all of it on PHP 8.4, 8.5 and 8.6. One incident: for about 40 minutes a
reviewer's test made the shared development container serve its own copy of the code; it was put back and the rule
written down ([PITFALLS](../agent/PITFALLS.md)). No real data was used anywhere.

## What is left for you
1. **After the update, on your real copy (8081):** *Update*, then *Real data: start* (it also moves the real copy's
   ports to this computer only, C40). The real copy then opens only on this computer. To open the demo (8080) or the rehearsal (8090) from another PC,
   set `APP_EXTRA_HOSTS` first (step 230).
2. **This batch's steps:** 227–233 in OWNER-TODO.
3. **Your decisions:** questions 16 (duplicates), 17 (a done date per assignee), 18 (may a reader move the stamp),
   19 (the stamp on Word / LibreOffice files), 20 (encrypted year archives).
4. **At the move:** *Final deployment* in OWNER-TODO, now with Batch 18's settings (`APP_URL` + `APP_EXTRA_HOSTS`,
   `AUTH_REMEMBER_DAYS`, a Docker clean-up once).

## What is next
Nothing else is planned: every task is done except those on hold (GR01 the Greek manual, after you read the English
one; R4r Word and Excel previews; PC02 compressing the PDFs; MC01–MC05 the MCP server). Your answers to questions
16–20, and the rehearsal on port 8090 (steps 218–222), are the way to the move.

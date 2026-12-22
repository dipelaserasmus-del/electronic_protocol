# Batch 24 — nothing forgotten, nothing lost

Date: 2026-12-22 19:03 · Owner, 2026-12-22: chosen from Claude's recommendations («Plan Batch 24», «Start without the e-mail»). PRs #451–#456.

| Task | What | Report |
|---|---|---|
| S09 | *Χρήστες*: *Τελευταία κίνηση* kept for good; active accounts unused for over 90 days marked, with a filter (#453) | [S09.md](S09.md) |
| A15 | *Έλεγχοι*: attachments whose file is missing or was damaged on the disk, looked for once a day; a banner for administrators (#454) | [A15.md](A15.md) |
| R2zb | *Λίστα*: *Εκπρόθεσμα* and *Λήγουν* with their number; `έως:` in the search (#455) | [R2zb.md](R2zb.md) |
| Z62 | The docs audit (#456) | [Z62.md](Z62.md) |

On hold: **R2zc**, a morning e-mail with one's own late and due assignments (owner: the filters first).

## What it means for the office
Whoever opens the list sees how many assignments are late. A file lost from the disk is noticed within a day, and a damaged one within about 25,
while the backups still have it. An account nobody uses is visible, and stays as it is until an administrator decides.

## To know
- Old protocols with a deadline that nobody marked *Διεκπεραιώθηκε* count as late: the first number may be large.
- The check of the files compares with the fingerprints that `attachments:fill-metadata` writes at the move ([DEPLOYMENT.md](../DEPLOYMENT.md)).
- Two new tables and one new column: *Update* runs the migrations.
- Not measured on the office's own data: the time of the files' check and of the list's count. A run of the check reads for at most 20 minutes.

## Owner
Steps **301**–**303** in [OWNER-TODO](../../OWNER-TODO.md). Still open from earlier batches: the notes on the trial of 14 December
(261–263), the backup times (271), steps 273–299, then question 2 and the move. Nothing else is planned.

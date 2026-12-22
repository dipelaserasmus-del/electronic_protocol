# R2zb — *Εκπρόθεσμα* and *Λήγουν*: assignments that are late or due

Date: 2026-12-22 19:05. Batch 24 (owner, 2026-12-22).

## What was missing
The deadline (*Έως*) was a coloured badge and a sort. There was no way to ask for what is late: one had to scroll and look for red.

## What changed
- **Two filters** in the list, after *προς Διεκπεραίωση*: *Εκπρόθεσμα* (the deadline passed) and *Λήγουν* (today and the next 7 days). Only
  assignments for handling that are not done.
- **A number on each**, red for the late ones, when there is something. The list opens after sign-in, so it is the reminder. It is about the
  same user as the list: oneself, or the colleague (or everybody) chosen by those who may choose. The limited users' rule holds.
- **Search:** `έως:` with a date, a period, or `σήμερα`, `αύριο`, `εβδομάδα`, `7μέρες`, `μήνας`; two fields in the advanced search; the
  word is offered while typing. A deadline is ahead, so here `εβδομάδα` is the whole week and `7μέρες` the **next** 7 days (in `πότε:` they
  look back, as before). `έως:31/1/2026` is that day only; «up to» is `έως:..31/1/2026`.
- ΑΡΙΑΔΝΗ has no deadlines: a search with `έως:` shows no box of it.
- The badge's colours are unchanged. Manual: *The list*, *Assignments*, *Search* (both languages), the picture of the list.

## How it was verified
- `ProtocolListTest::test_overdue_and_due_assignments` (the edges: yesterday, today, 7 and 8 days, none, done, for information, another
  user's), `QueryParserTest::test_deadline`, two more cases in `AriadneSearchParamsTest`.
- `e2e/tests/list-deadlines.spec.js`: two assignments, the numbers, the filters, the phone, the search box, the advanced screen.
- **Speed:** the count on 60,000 invented protocols (30,000 assigned, 2,000 of them late): about 60 ms for one user and for everybody. It
  goes through the assignments' index; no new index is needed. Not measured on the office's data.
- Pictures (demo data): [list](img/R2zb/r2zb-overdue.png), [phone](img/R2zb/r2zb-phone.png), [advanced search](img/R2zb/r2zb-advanced.png).

## To know
- On a phone the filters take one more row when both have something; one with nothing is hidden there.
- Old protocols with a deadline that nobody marked *Διεκπεραιώθηκε* all count as late, so the first number may be large.

## Owner actions
None. To try it: step 303 in OWNER-TODO.

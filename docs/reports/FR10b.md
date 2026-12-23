# FR10b — The report on past forwards: the comparison that was missing

Date: 2026-12-23 22:13 · Batch 27, after the owner's first run of FR10a (step 311).

## What was wrong

The report said how often everyone needed was among 5 people offered (forwards to 1–4 people), but not how often **simply the 5 most used people** would have done the same. Without it, that number could not be judged. It also did
not say how well the groups alone are guessed.

## What changed

Part 4 of `tools/forward_report.py` has two more small tables, each with the same three ways (the most used, the sender only, sender + subject + files): forwards to 1–4 people, and forwards to 5 or more. The lines above
them count as before. The application is not touched. The numbers of the owner's run are not in this repository.

## How it was verified

`tests/forwards/test_forward_report.py` (7 tests, invented e-mails; CI): in the new one, twelve senders each have a colleague of their own: the learning finds every one, the most used people none.

## Owner actions

Step 312 in [OWNER-TODO](../../OWNER-TODO.md).

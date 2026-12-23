# Batch 26 — the schools' names, contacts and forwarding

Date: 2026-12-23 02:34 · Owner, 2026-12-22: «Plan it your way»; 2026-12-23: «start the implementation for the rest of the tasks in the batch. since what we're building will be optional I don't see a reason to wait».
PRs #460–#466.

| Task | What | Report |
|---|---|---|
| FR03 | *Ονομασίες αποστολέων*: a list of schools (or any sender) with their other names; *Αρχή έκδοσης* and the search use the proper name (#460) | [FR03.md](FR03.md) |
| FR01 | What sch.gr accepts for one e-mail to many; documents only (#461) | [FR01.md](FR01.md) |
| FR02 | The setting *Επαφές και προώθηση*, off; contacts and groups, from Thunderbird or Excel and back (#462) | [FR02.md](FR02.md) |
| FR04 | The outbox: sent in the background, at most once by itself, within limits, with *Αναίρεση* and a copy in the sent folder (#463) | [FR04.md](FR04.md) |
| FR08 | *Καταχώριση και προώθηση* and *Προώθηση* on *Εισερχόμενα*, and *Προώθηση* on a protocol (#464) | [FR08.md](FR08.md) |
| FR07 | The security review (#465) | [FR07.md](FR07.md) |
| Z63 | The docs audit (#466) | [Z63.md](Z63.md) |

## What it means for the office
An e-mail for the schools is registered and sent on in one step: choose a group, read to how many, click. The number is before the subject, the protocol says to whom it went, and a copy is in the
mailbox's sent folder. **Nothing changes until an administrator turns it on**, except the schools' proper names, which work as soon as they are listed.

## To know
- **Never tried with sch.gr's own server**, only with the demo's: it cannot be reached from where this was built. The limits start below sch.gr's and are settings. Step 306 is the first real test.
- 3,000 recipients a day may be few on a day when most of 200 e-mails go to every school: the rest then leave the next day, by themselves. sch.gr allows 4,000.
- If the computer is off for more than 15 minutes while e-mails wait, they are not sent by themselves: *Προωθήσεις* asks a person, so that nobody gets one twice.
- *Προώθηση* on a protocol is only for those registered from *Εισερχόμενα* from this version on.
- An address that fails later comes back as an e-mail in *Εισερχόμενα*, as today.
- The import on the day of the move empties the contacts and the list of names: *Λήψη CSV* first (the checklist, 4a and 6).
- Seven new tables and one new column: *Update* runs the migrations.

## Chosen for you
No second question before sending: the button says to how many, and *Αναίρεση* takes it back for a minute. The *Υπεύθυνος Πρωτοκόλλου* can save a choice as a new group. Both are easy to change (question 28).

## Owner
Steps **305**–**308** and question **28** in [OWNER-TODO](../../OWNER-TODO.md). Planned next, when you say so: Batch 27, suggested recipients from your rules (FR05) and from past forwards (FR10), and outgoing
documents to a group (FR06).

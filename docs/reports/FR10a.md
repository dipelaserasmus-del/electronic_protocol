# FR10a — What could be learned from the e-mails already forwarded: a report you run

Date: 2026-12-23 20:35 · Batch 27, first part of FR10.

## What was asked

Owner, 2026-12-23: the central account has very many incoming e-mails and the copies of what was forwarded; a script that reads them offline would make the learning possible at once, instead of waiting for new forwards. Nothing
goes to Claude or GitHub. Almost all were handled in Thunderbird, a few in webmail and Outlook; they are large, so the script runs on the development computer, with the e-mails on an external disk.

## What was made

`tools/forward_report.py`: one file, nothing to install. It reads Thunderbird's folders, finds the forwards and their originals, learns from the older ones and guesses the newest 25%, and prints **totals only**. It cannot write
a file or use the network. The application is not touched. How to run it, and how to read it: [FORWARD-LEARNING.md](../FORWARD-LEARNING.md).

## How it was verified

- `tests/forwards/test_forward_report.py` (6 tests, invented e-mails; also in CI): a whole mailbox as Thunderbird keeps it; forwards by Thunderbird, Outlook, webmail and with the e-mail attached; Bcc; answers that are not forwards; deleted
  e-mails; Greek without a declared charset; the same files after as before; nothing private in the report or in an error; writing and the network refused; when nothing can be guessed, it says 0%.
- Speed: 2 GB of invented e-mails in 15 seconds.
- **Not tried with real e-mails**: another program's forwards may be written in a way it does not know. The report's part 2 shows how many it recognised.

## Owner actions

Step 311 in [OWNER-TODO](../../OWNER-TODO.md).

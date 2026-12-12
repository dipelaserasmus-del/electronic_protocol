# R5zl — A receipt that could not be sent is sent later by itself

Date: 2026-12-12 18:25 (Greek time). Owner, 2026-12-12: «do the Automatic retries (R5zl) refer to protocol receipt emails only? if yes implement
this next.» Yes: only receipts to the senders, not assignment e-mails or password resets.

## What was wrong
With the outgoing mail server silent, each registration with a receipt waited about 10 seconds, the receipt was not sent, and
someone had to remember to send it again from the protocol.

## What changed
A new setting, **off by default**: *Ρυθμίσεις → Ειδοποιήσεις → Αυτόματη αποστολή αργότερα, για τις αποδείξεις που δεν στάλθηκαν*. Off: as
before. On:
- The protocol is saved and the receipt is sent by itself when the server answers. *Παρατηρήσεις* show when it was really sent.
- While the server is known to be silent, the next registrations do not wait for it.
- **Never twice by itself** (owner, 2026-12-12: «zero chance that a delayed receipt is sent multiple times»). Each waiting
  receipt has a permit, kept outside the database and used up before the mail server is asked; without it nothing is sent. The
  permit is given back only when the e-mail's text certainly never left. In any doubt, also after a restored backup, a
  cleared cache, a crash, a server that was off for more than 15 minutes, or a return from the old version, a person decides. Only one send at a time for a protocol and address, whoever presses, and a user
  with an older page is asked before a second one.
- **Nothing that looks like spam.** At most 2 a minute, 60 an hour and 300 a day (sch.gr allows 300 recipients an hour from abroad,
  1600 from Greece, and 2000 a day to other providers). If the server speaks of a limit or of spam, refuses the login, or refuses two
  receipts in a row, nothing is tried for 1, 3, then 6 hours. It gives up after 48 hours.
- What waits, and what was not sent, is listed below the setting. The Inbox names what was not sent to the user who asked for
  it, to administrators and to *Υπεύθυνος Πρωτοκόλλου*.
- If the scheduler does not run nothing is promised: the warning as before.

**Limits.** A whole computer put back to an image less than 15 minutes old, with a receipt sent in those minutes, cannot be
noticed. A person can still send a second one on purpose. What happens to an e-mail after sch.gr took it is out of the
application's hands; a copy made by a mail server would carry the same Message-ID, by which mail programs know it. If the recipient's own server refuses the e-mail later, the application does not learn it; the message arrives in the
protocol mailbox, as today.

Code: table `receipt_retries`, `ReceiptRetries`, `SendFailure`, `receipts:retry`, `ReceiptRetriesStatus`, `ProtocolWriter::sendReceipt()`.
Manual: `admin/inbox-and-mail.md`, `admin/settings.md`, both editions; no picture changed.

## How it was verified
- `ReceiptRetriesTest`, with a real SMTP conversation against a small test server that refuses, hangs at any step, or takes the
  e-mail without confirming it: three hours of outage, a wrong address, a limit, a refused login, a process that ended, a
  restored backup, a deleted protocol, the button while the receipt waits or is being sent.
- `test_zero_chance_of_a_second_one`: sixteen combinations of what the server does with the first attempt (takes it, does not
  confirm, says «later» after taking it, refuses) and what is lost afterwards (nothing, the cache, the database's last state,
  both): the server takes the e-mail's text at most once in each, over 60 hours.
- Browser test `receipt-retry.spec.js`, also in CI: the mock mail server really frozen, two protocols saved, the server back,
  each receipt received once.
- Two independent reviews looked for ways to send twice or to look like a spammer. They found several, all rare (for example two
  people pressing *Αποστολή* for the same protocol within seconds); each was closed, most of them with a test.
- Screenshots: [the setting](img/R5zl/r5zl-settings.png), [a protocol saved during the outage](img/R5zl/r5zl-saved.png),
  [what waits](img/R5zl/r5zl-waiting.png).

Not tested: sch.gr's own server.

## Owner actions
Step **263** in [OWNER-TODO](../../OWNER-TODO.md).

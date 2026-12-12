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
- **Never twice by itself.** Only what was certainly not sent is tried again. If the server took the e-mail and did not
  confirm it, a person decides. The button and the automatic sending cannot both send the same one. A restored backup does
  not send again what was sent.
- It tries for 48 hours, at most 120 an hour (sch.gr allows 300 recipients an hour from abroad, 1600 from Greece).
- What waits, and what was not sent, is listed below the setting. The Inbox names what was not sent to the user who asked for
  it, to administrators and to *Υπεύθυνος Πρωτοκόλλου*.
- If the scheduler does not run nothing is promised: the warning as before.

**Limit.** If the recipient's own server refuses the e-mail later, the application does not learn it; the message arrives in the
protocol mailbox, as today.

Code: table `receipt_retries`, `ReceiptRetries`, `SendFailure`, `receipts:retry`, `ReceiptRetriesStatus`, `ProtocolWriter::sendReceipt()`.
Manual: `admin/inbox-and-mail.md`, `admin/settings.md`, both editions; no picture changed.

## How it was verified
- `ReceiptRetriesTest`, with a real SMTP conversation against a small test server that refuses, hangs at any step, or takes the
  e-mail without confirming it: three hours of outage, a wrong address, a limit, a refused login, a process that ended, a
  restored backup, a deleted protocol, the button while the receipt waits or is being sent.
- Browser test `receipt-retry.spec.js`, also in CI: the mock mail server really frozen, two protocols saved, the server back,
  each receipt received once.
- An independent review found two ways to send twice (the button pressed while the receipt waited) and some smaller faults;
  all were corrected, with tests.
- Screenshots: [the setting](img/R5zl/r5zl-settings.png), [a protocol saved during the outage](img/R5zl/r5zl-saved.png),
  [what waits](img/R5zl/r5zl-waiting.png).

Not tested: sch.gr's own server.

## Owner actions
Step **263** in [OWNER-TODO](../../OWNER-TODO.md).

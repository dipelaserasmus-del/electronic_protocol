# R5zk — An e-mail is registered at once, and moved when the mail server answers

Date: 2026-12-12 16:39 (Greek time). Owner, 2026-12-12: three users, the mail server down, two save the same e-mail: «what happens?»;
«I'm not yet convinced that this new mechanism would work flawlessly and during a work day it would be a nightmare to have to
debug potential issues»; «both switches off by default».

## What was wrong
*Καταχώριση* asked the mail server first. With the server silent nothing was registered (and nothing twice), but the work
stopped until it came back, 2–3 hours about once a week.

## What changed
A second setting, **off by default**: *Ρυθμίσεις → Εισερχόμενα → Καταχώριση χωρίς αναμονή του διακομιστή email*. Off: as before. On:
- *Καταχώριση* and *Αναγνωσμένο* finish at once. The protocol is complete, with number and files; the e-mail shows
  *Εκκρεμεί η μεταφορά του email* until the application moves it, by itself, when the server answers.
- **One e-mail, one protocol.** The database itself refuses a second one, whoever presses and from however old a page. The
  second user sees who registered it, and no number is used.
- **In doubt nothing is moved.** If the server renumbered its e-mails or keeps refusing one, or a registration was
  interrupted, it is listed under the settings, in yellow, for an administrator.
- A problem with one e-mail or account does not hold back the others.
- Deleting the protocol before the move gives the e-mail back; restoring it from the trash takes it back again.
- Turned off with e-mails waiting: they are still moved.
- The notice above the settings explains both settings, their limits and warnings. The way back to the old version warns if
  e-mails are waiting, because that version would show them as new.

**Limits.** The webmail shows a waiting e-mail in its inbox. A receipt that could not be sent is said at once, and is not sent
later by itself (R5zl, on hold). The scheduler must run.

Code: table `inbox_moves`, `InboxTicket`, `InboxMoves`, `InboxMover`, `EmailInbox`, `ProtocolWriter::create()`, `ProtocolTrash`,
`inbox:sync`, `InboxSyncStatus`, `legacy:export`. Manual: `admin/inbox-and-mail.md`, `admin/settings.md`,
`user/register-from-email.md`, `sysops/back-to-the-old-version.md`, both editions; no picture changed.

## How it was verified
- **The whole day, in the browser** (`inbox-outage.spec.js`, also in CI) with the mock mail server really frozen: two users
  register, both press *Καταχώριση* on the same e-mail, one reads another; nobody waits; the page opened again shows them as
  done; the server comes back and all are moved.
- **At the same moment:** six separate processes register one e-mail: one protocol. A process killed between the protocol and
  its files: nothing is moved, an administrator is told (`InboxMoveLaterParallelTest`).
- `InboxMoveLaterTest`: two hours of outage minute by minute, a lost answer, e-mails moved in the webmail, a renumbered
  folder, refusals, an account that no longer opens, a full disk, the trash, the settings turned off with e-mails waiting.
- With a real IMAP server (GreenMail): frozen, registering took under 0.1 s; back, all were moved; one moved in the webmail
  first was recognised; after a restart that renumbered the folder the right e-mails were found and moved.
- An independent review found ten cases to correct (for example: *Ανανέωση* without an answer showed registered e-mails as
  new again); each was fixed with a test.
- Screenshots: [the notice](img/R5zk/r5zk-settings.png), [registered, waiting](img/R5zk/r5zk-registered.png),
  [the second user](img/R5zk/r5zk-second-user.png), [what waits, for the administrator](img/R5zk/r5zk-waiting.png).

Not tested: the organisation's own mail server. That is what the trial with 2–3 users is for.

## Owner actions
Step **262** in [OWNER-TODO](../../OWNER-TODO.md), together with 261.

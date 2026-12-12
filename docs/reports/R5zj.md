# R5zj — The inbox opens at once, also while the mail server does not answer

Date: 2026-12-12 12:22 (Greek time). Owner, 2026-12-12: «the mail server … is responding slowly, or not at all, at least once a week
for at least 2-3 hours meaning that our work in protocol falls behind»; «add them to the backlog, both switches off by
default. include the relevant information, limitations and warnings to the settings page».

## What was wrong
Only the pages of the inbox somebody had visited were kept, and changing page asked the mail server even when the page was
kept: with the server silent the user waited a minute and stayed where they were. Each open page also asked the server
once a minute for the red number.

## What changed
A new setting, **off by default**: *Ρυθμίσεις → Εισερχόμενα → Λήψη όλων των email στο παρασκήνιο*. Off: everything as
before. On:
- The scheduler downloads every e-mail of the inbox: a check every 2 minutes in the working hours, every 15 outside them;
  when the server does not answer, again after 5, then every 10 minutes. Each e-mail once, without marking it read.
- The inbox, all its pages and the red number read what was downloaded and never wait for the server. *Ανανέωση* asks it.
- When the server stops answering, the page says since when; a refused login says that an administrator is needed.
- Above the setting: what to expect, with limits and warnings. Below: the state (last download, what is missing, since when
  the server is silent) and *Έλεγχος τώρα*.
- **Registering and *Αναγνωσμένο* still need the mail server**: that is the next task, R5zk.

Also, with the setting off: a server that stopped answering costs one wait instead of two or more; an e-mail whose text did
not arrive is left out instead of kept as an empty one; a moved e-mail is always marked read; the kept e-mails are no
longer copied into new full backups and `ops.sh backup` (they are on the mail server, or were registered). Old backups
restore as before. E-mails of a folder no longer used are removed from the disk when the setting is on.

Code: `InboxSync`, `InboxSyncCommand` (`inbox:sync`), `InboxSyncStatus`, `EmailInbox::showDownloaded()`, `Inbox::publish()` /
`leftSnapshot()`, `InboxCount`, `ImapMailbox::peek()`, `MailboxConnector::dropDead()`, `MailCache`, `FullBackups::NOT_COPIED`.
Manual: `admin/inbox-and-mail.md`, `admin/settings.md`, both editions; no picture changed.

## How it was verified
- The design was given to four reviewers before any code, and the code to three more; each finding was checked by another
  one. What they found was fixed with a test each (for example: one e-mail the server cannot give held back all older ones).
- PHPUnit: `InboxSyncTest` (three hours of outage minute by minute, the server lost half-way, a colleague registering
  during the download, another folder chosen, a full disk, a restore, two applications sharing a cache), `ImapPeekTest` and
  `MessageMoverMoveTest` (the server's real answers, line by line). The inbox's earlier tests pass unchanged.
- With a real IMAP server (GreenMail): no e-mail marked read by the download, the same bytes as the page's own download.
  Frozen (`docker pause`): the inbox opened in 0.17 s and changed page in 0.03 s.
- Browser test `inbox-outage.spec.js`, also in CI: the mail server really frozen, the inbox and its pages open, the notice
  shows, and goes when the server is back.
- Screenshots: [the settings' notice](img/R5zj/r5zj-settings.png), [the state](img/R5zj/r5zj-status.png),
  [the inbox with the server silent](img/R5zj/r5zj-outage.png), [its second page](img/R5zj/r5zj-outage-page-2.png).

Not tested: the organisation's own mail server. That is what the trial with 2–3 users is for.

## Owner actions
Step **261** in [OWNER-TODO](../../OWNER-TODO.md).

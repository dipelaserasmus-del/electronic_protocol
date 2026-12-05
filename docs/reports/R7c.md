# R7c — The folder the inbox reads, chosen by an administrator; every setting in `.env`

Date: 2026-12-05 16:35. Asked by the owner (2026-12-05), planned together in the same session.

## What was asked

1. An administrator chooses a **subfolder** of the mail account for *Εισερχόμενα*, instead of always the main INBOX.
   The choice applies **to every user**; only administrators may change it; every user sees which folder it is.
2. Every installation value in **one file, `.env`**: nothing should ever need a change in the code. The old version
   did need one: the mailbox's server and password in `config/imap.php` (the accounts `sch` / `gmail`) and the folders
   in `config/imapFolders.php`. The owner's old server is set up that way, so the move must carry them over.

Decisions in the planning: every folder of the account may be chosen except the ones e-mails move to (`inProtocol`,
`beenRead`) and sent / drafts / trash / junk; the «last N days» limit applies in a subfolder too; a folder that has
disappeared from the server is said, never quietly replaced by INBOX (a subfolder that filters what is registered must
not turn into unfiltered mail for everyone) and never created.

## What changed

**The inbox's folder** (*Ρυθμίσεις → Λογαριασμός εισερχομένων → Φάκελος εισερχομένων*, setting `inboxFolder`):
- A list of the account's folders, read from the mail server once the section is shown (the settings page never waits
  for it; *Ανανέωση λίστας* reads it again). *INBOX (προεπιλογή)* is the empty value.
- Not offered and refused on save: INBOX itself, folders that cannot hold e-mail, the folders e-mails move to (in either
  spelling), sent / drafts / trash / junk (by the server's mark or by name). A changed folder is checked against the
  server when saved; saving the section's other settings never asks the server.
- Every user's *Εισερχόμενα* and the red number in the top bar read that folder (`MailFolders::source()`); the page
  shows *Φάκελος: …* next to its title, Greek names decoded. A new choice forgets the old count at once.
- A folder gone from the server: *Ο φάκελος «…» δεν βρέθηκε στον λογαριασμό email…* for everyone, no e-mails, no
  error code, not logged every minute by the badge. The folder read is no longer created when missing
  (`ImapMailbox`); the folders e-mails move to still are.

**Nothing installation-specific in the code:**
- `config/imapFolders.php` removed. The folders a registered and a read e-mail move to are `.env`
  `IMAP_FOLDER_REGISTERED` / `IMAP_FOLDER_READ` (defaults as before, `INBOX.inProtocol`, `INBOX.beenRead`).
- The accounts `gmail` and `sch` removed from `config/imap.php` (their server and password had to be typed into the
  file). Migration `2026_12_05_000005`: a stored `sch` / `gmail` becomes `default` (the `.env` account) and the old name
  is kept in `legacyImapAccount`; `legacy:export` writes it back, so after a way back the old code opens its own
  account as before.
- `.env.example` is complete: every value the application reads, the rarely changed ones commented out with their
  default (`# ATTACHMENT_MAX_KB=65536`). Laravel's own options this application does not use (Redis, S3, Pusher…) are
  left out, listed by name in the new test.
- `tests/Unit/EnvTemplateTest.php` (runs in CI): fails when the code reads a `.env` value that `.env.example` or the
  sysops configuration page lacks, when the template names a value nothing reads, or when `config/imap.php` has a
  server or credential not read from `.env`.

**The move:** DEPLOYMENT.md §0 (note the old `config/imap.php` account and `config/imapFolders.php` folders,
privately), §3 (`IMAP_…` from there, `IMAP_FOLDER_*` the very same names), §6 (*Φάκελος εισερχομένων* before the users
sign in); the same in the sysops page *Moving from the old version*.

**Found by the browser test:** a Greek folder name, stored as the server lists it (modified UTF-7,
`INBOX.&A6MDxwO,A7sDtQOvA7E-`), was «not found»: the mail library encodes a path once more unless told it already is.
`MessageMover::folder()` now looks a path up as listed first, then as written in Greek, then by name
(`MessageMoverFolderTest`).

**Found by the code review (Codex, PR #294):** a page left open while an administrator chose another folder would
have registered its own e-mail while moving the e-mail with the same number in the new folder (a number names an
e-mail only within one folder). *Καταχώριση* and *Αναγνωσμένο* now check that the folder opened is the page's
(and its UIDVALIDITY); otherwise they do nothing and say *Ο φάκελος των Εισερχομένων άλλαξε… Πατήστε «Ανανέωση».*
(`test_a_page_left_open_on_the_old_folder_neither_registers_nor_moves`).

**The mock mailbox** (development, CI) has a subfolder `INBOX.Σχολεία` with one invented e-mail
(`docker/dev/make-emails.php`).

Guides: [INBOX.md](../INBOX.md), [SETTINGS.md](../SETTINGS.md), [DEPLOYMENT.md](../DEPLOYMENT.md); knowledge base
ARCHITECTURE (configuration row, `MailFolders`), PITFALLS (UTF-7 folder paths, GreenMail's preload of a subfolder).

Manual: admin [inbox-and-mail.md](../manual/admin/inbox-and-mail.md) (new section *Choose the folder of the Inbox*,
troubleshooting line), [settings.md](../manual/admin/settings.md) (the new setting), user
[register-from-email.md](../manual/user/register-from-email.md) (*Φάκελος: …*), sysops
[configuration.md](../manual/sysops/configuration.md) («everything in `.env`», `IMAP_FOLDER_*`),
[moving-from-the-old-version.md](../manual/sysops/moving-from-the-old-version.md),
[troubleshooting.md](../manual/sysops/troubleshooting.md); pictures `admin-inbox-folder` (new) and `user-inbox`
(retaken: the folder's name).

## How it was verified

- PHPUnit: `InboxFolderTest` (12 tests: a page open on the old folder neither registers nor moves; INBOX by default and its name; every role reads the chosen folder and sees
  it; the badge counts it; registered / read e-mails move to the `.env` folders; a missing folder said, not created,
  INBOX not opened, no count; the settings' list without INBOX, the destination folders, sent, trash, `\Noselect`; the
  destination folders not offered in either spelling; saving checks the server, forgets the count, is in *Ιστορικό
  ενεργειών*; an unknown / destination / INBOX folder refused; a server down saves the rest of the section but no new
  folder; only administrators; the migration both ways and run twice), `MessageMoverFolderTest`, `EnvTemplateTest`
  (3), `TestMailboxAccountTest` (accounts), `LegacyExportTest` (`sch` back on the way back, `default` again after the
  way forward). Whole suite: 1193 tests green, then the changed files again after the last fixes.
- Browser (`e2e/tests/inbox-folder.spec.js`, against GreenMail): the administrator chooses *INBOX.Σχολεία*
  (inProtocol / beenRead not offered), a writer's inbox shows *Φάκελος: INBOX.Σχολεία* and only its e-mail, back to
  INBOX. With it, `inbox.spec.js` and `email-registration.spec.js` (29 tests green on a fresh mailbox), the settings
  specs.

![The setting](img/R7c/r7c-setting.png)

![A writer's inbox reading INBOX.Σχολεία](img/R7c/r7c-inbox-subfolder.png)

## Owner actions

- Step 191 in [OWNER-TODO.md](../../OWNER-TODO.md): choose *INBOX.Σχολεία* on the demo, look at the inbox as `admin`
  and as `writer`, choose INBOX again.
- **Before the move:** on the old server, note privately the account (`host`, `port`, `encryption`, `username`,
  `password`) of `config/imap.php` and the three folders of `config/imapFolders.php`; put them into the new `.env` and
  *Φάκελος εισερχομένων* before the users sign in (DEPLOYMENT.md §0, §3, §6). Never send them to anyone.

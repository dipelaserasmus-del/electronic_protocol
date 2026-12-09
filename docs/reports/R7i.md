# R7i — How long the inbox waits for the mail server, chosen in Ρυθμίσεις

Date: 2026-12-09 12:11 (Greek time). Asked by the owner on 2026-12-09.

## What was asked

> allow the admin to choose an IMAP_TIMEOUT in Ρυθμίσεις > Εισερχόμενα between 30, 60 and 120 seconds. default = 60.
> remove the setting from the .env file.

Until now the seconds the application gives the mail server (to connect, and for each reply) were `IMAP_TIMEOUT` in
`.env`, 30 by default. Only the system operator could change that value, and a restart was needed after the change.

## What changed

- *Ρυθμίσεις* → *Εισερχόμενα* has a new setting, *Χρόνος αναμονής του διακομιστή email*, with three choices:
  *30 δευτερόλεπτα*, *60 δευτερόλεπτα (προεπιλογή)*, *120 δευτερόλεπτα*. If an administrator has never chosen, the
  application waits **60** seconds (it was 30). Any other value is refused when saving.
- The choice applies to every mail account (the main account and the optional test account) and everywhere the
  application talks to the mail server: opening *Εισερχόμενα*, page changes, *Ανανέωση*, *Καταχώριση* /
  *Αναγνωσμένο*, the count next to *Εισερχόμενα* in the menu, and the folder list of *Φάκελος εισερχομένων*. The
  inbox's «the server is slow» message uses the same number.
- `IMAP_TIMEOUT` (and `TEST_IMAP_TIMEOUT`) are gone from `config/imap.php` and `.env.example`. A line left in an
  existing `.env` does nothing.
- Code: `MailboxFailure::timeout()` reads the setting `imapTimeout` (`TIMEOUTS`, `DEFAULT_TIMEOUT`).
  `MailboxConnector` sets it on the IMAP client before every connection, overriding the library's own default of 30.
  The setting is listed in `SettingsCatalog`. Guides: [SETTINGS.md](../SETTINGS.md), [INBOX.md](../INBOX.md).
- **Limit to keep in mind:** the time counts for each step, and one page load makes several. The web server still stops a
  request after 180 seconds (`fastcgi_read_timeout`, unchanged), so with 120 seconds two very slow steps in a row can
  end in «504 Gateway Time-out» instead of the inbox's own message. The administrator manual and the system operator's
  troubleshooting page say so.

## How it was verified

- PHPUnit `ImapTimeoutSettingTest`:
  - 60 when never chosen, and for any stored value other than 30 / 60 / 120;
  - the setting is in the *Εισερχόμενα* section, shows 60 as chosen when never stored, saves 120, and refuses 45,
    an empty value and 600;
  - the IMAP client gets the chosen seconds, for both opening a folder and listing folders (connection to a closed
    port);
  - neither `config/imap.php` nor `.env.example` reads `IMAP_TIMEOUT` any longer.
  - `InboxLoadingTest` and `TestMailboxAccountTest` were adjusted to match. The full suite is green in CI.
- Browser (`e2e/tests/imap-timeout.spec.js`), demo data with the invented test mailbox: the three choices are shown,
  120 is saved, and with 30 and with 60 the inbox loads and moves to the next page. A first version also used the inbox
  with 120: in CI the next spec (R5zb, the e-mail beside its form) then failed every time, and passed when either the
  spec or the client's timeout was left out (two probe runs). Most likely a request waited up to 120 s on the mock mail
  server and still held the mailbox when the next spec began; the spec no longer uses the inbox with 120.

  ![The setting](img/R7i/r7i-setting.png)

- Manual: [Inbox and e-mail](../manual/admin/inbox-and-mail.md) and [Settings](../manual/admin/settings.md)
  (administrator); [Configuration](../manual/sysops/configuration.md) and
  [Troubleshooting](../manual/sysops/troubleshooting.md) (system operator). Text only, no picture changed.

## Owner actions

Try step 220 in [OWNER-TODO.md](../../OWNER-TODO.md). If your `.env` (real copy, or the server after the move) has an
`IMAP_TIMEOUT` line, you can delete it: it is no longer read.

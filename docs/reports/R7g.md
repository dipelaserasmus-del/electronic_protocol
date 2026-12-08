# R7g — A folder gone before «Καταχώριση» or «Αναγνωσμένο» is said as the refresh says it, and not logged

Date: 2026-12-08 16:20 (Greek time). Found by Claude while analysing the owner's logs in task Z25
(its PR #322, not merged yet), where the related refusal for a detached year (`YearDetached`) was made `ShouldntReport`.

## What was wrong

R7c made a missing inbox folder an **expected condition**: when the folder an administrator chose in *Ρυθμίσεις* →
*Φάκελος εισερχομένων* is no longer on the mail server, the inbox page says so to everyone
(*Ο φάκελος «…» δεν βρέθηκε στον λογαριασμό email.*) and nothing is logged; the badge's count does not log it either
(«not one log entry a minute»).

But the two actions on an e-mail opened the mailbox inside a catch-all that called `report()`:

- *Καταχώριση* (`EmailInbox::registerNow()`) and *Αναγνωσμένο* (`EmailInbox::markReadNow()`). If the folder
  disappeared between the list being shown and the click, the log got an **ERROR with a stack trace**, and the user saw
  a generic *Η σύνδεση με τον λογαριασμό email απέτυχε* (or *Το email δεν μεταφέρθηκε στα αναγνωσμένα*) with an error
  code, instead of the folder message.
- Checked as asked: on the refresh path the page made up an error code (`Handler::errorId()`) for the folder case
  although nothing with that code is logged. The page never **showed** it (the view hides the code for the folder
  message), so no user could have been sent to the log for nothing; still, the code was minted for no entry.

## What changed

- `EmailInbox::folderMissing()`: one place that puts the page into the «folder gone» state (the folder message, no
  e-mails, the badge's count forgotten), used by the refresh and now also by *Καταχώριση* and *Αναγνωσμένο*, which
  catch `MailFolderMissing` **before** the catch-all and call no `report()`. Nothing is registered or moved.
- The folder state no longer mints an error code: `$failure` holds `folder` (it only marks the state; the view shows
  no code for it, as before).
- Other failures (the server does not answer, a refused login, anything else) are logged and shown with their code
  exactly as before.

## How it was verified

- Tests first, both failing before the change (`tests/Feature/InboxFolderTest.php`):
  - `test_a_folder_gone_before_an_action_is_said_and_not_logged`: for each of *Καταχώριση* and *Αναγνωσμένο*, the list
    is shown, the folder is removed from the (fake) server, the click shows the folder message (`data-kind="folder"`),
    no connection error, no *Κωδικός σφάλματος*, no e-mails left on the page; `Exceptions::fake()` +
    `assertNothingReported()`; nothing moved, no protocol, the count forgotten.
  - `test_a_folder_gone_on_refresh_is_not_logged_and_has_no_error_code`: nothing reported and no error code made up.
- The whole suite: `./dev.sh test` — 1405 tests, OK (3 skipped, as before).
- Browser: no new screenshot. The message and its look are R7c's, unchanged (its evidence: [R7c.md](R7c.md)); the
  feature test checks the rendered page. Making a folder vanish between two clicks is not something the e2e mail server
  offers.

Manual: no change (the administrator's page already says what to do when the Inbox says its folder was not found).

## Owner actions

None. Nothing to try: it shows only when a folder is deleted on the mail server while someone has the inbox open; the
page then says the same as after *Ανανέωση*, and the log stays clean.

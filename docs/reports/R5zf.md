# R5zf — the inbox's preview honest about the stamp; printing stays the browser's

Date: 2026-12-11 19:58 (Greek time). Owner's request (2026-12-11): «we definitely need to be able to preview, print, stamp
all attachments at any time (stamp after the protocol gets a number of course)».

## What was found
A comparison of the preview on the protocol page and in the inbox (read from the code, then checked against it) showed
that the inbox uses the same preview window and gets less information about each file. Neither page has a print
button of its own: a PDF prints from the browser's PDF bar, which Safari on a Mac does not show (owner's screenshot).
After discussing a print page of our own and the Word/Excel converter (R4r), the owner decided: **Firefox, which most
users have, prints PDFs with its own bar; no print button of ours.** What remained were these faults:

1. After *Καταχώριση*, the e-mail's own attachments (*Εμφάνιση email*) still showed «Με σφραγίδα» greyed out, saying the
   stamp would come «αφού αποδοθεί αριθμός πρωτοκόλλου», although the e-mail had its number (the stamped files are in
   *Τα αρχεία του πρωτοκόλλου* above).
2. An e-mail moved to *Αναγνωσμένα* promised the same, though it never gets a number (owner: «Σήμανση ως αναγνωσμένο
   is supposed to just get them out of the way»).
3. A Word file (docx, odt) is shown converted and without the stamp, yet the window offered ↖ ↑ ↗ and the opacity with
   nothing changing on screen. They do act: on the stamp in the file *Λήψη* gives.
4. The manual said files are «printed with the stamp» without saying how.

## What changed
- `partials/inbox-attachments.blade.php`: `stamp-later` only while the e-mail is still to be done (`! $state`).
- `partials/preview-modal.blade.php` + `preview.js` (`showPlace()`): for a stampable file that is not a PDF or a picture,
  with «Με σφραγίδα» on, a blue line: «Η σφραγίδα μπαίνει στο αρχείο που δίνει η *Λήψη*· η προεπισκόπηση δείχνει το
  αρχείο χωρίς αυτήν». The buttons stay: they work on the downloaded file.
- The manual (both editions): how to print a file (Firefox's printer on the file, under » in a narrow window; Safari:
  *Open in Preview*, ⌘P; a picture: its name, Ctrl+P), the Word note, and that registered or read e-mails' own files open
  as they arrived. `docs/INBOX.md`, `docs/FILES.md` (printing is the browser's, owner).

## How it was verified
- PHPUnit (`tests/Feature/InboxTest.php`): `test_files_are_stamped_only_after_registering` (no greyed switch in the
  registered e-mail's card) and `test_a_read_email_promises_no_stamp`; both fail without the change.
- Browser tests: the registration test (R5c/R5t) opens the registered e-mail's PDF under *Εμφάνιση email*; «a read
  e-mail's files open without a promise of the stamp (R5zf)» (`inbox.spec.js`); «a Word file's window says the stamp is
  in the downloaded file (R5zf)» (`stamp-on-view.spec.js`). They failed before the change. The preview, stamp,
  three-pane inbox and registration specs pass (19 tests).
- Screenshots: [the Word note](img/R5zf/r5zf-word-stamp-note.png), [a read e-mail's PDF](img/R5zf/r5zf-read-no-promise.png).

## Not done, on the owner's decision
A print button of our own, «Εκτύπωση όλων», and R4r (Word / Excel converted to PDF by LibreOffice on the server) stay
out; R4r remains on hold.

## Owner actions
Step **256** in [OWNER-TODO](../../OWNER-TODO.md).

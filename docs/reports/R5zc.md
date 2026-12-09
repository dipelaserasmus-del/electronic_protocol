# R5zc — An e-mail without text says so

Date: 2026-12-09 09:31 (Greek time). Asked by the owner after R5zb: «especially for the email body text in the three
pane layout, if an email has no body text (some emails do unfortunately) display something relevant that shows the
user that the body text is empty so they won't think that the email did not render correctly.»

## What was wrong
An e-mail with no text (often a scanner's or a phone's: files only, or a blank HTML part) showed its headers and then
nothing. In the pane beside the form (R5zb) that is a tall empty column, which looks like an e-mail that failed to load.
An HTML part with only empty tags was worse: an empty frame.

## What changed
- `MailContent::summary()` has a new `empty`: no text (blank lines are none) and no HTML that shows anything.
  `MailContent::htmlShowsSomething()` decides for the HTML: text after removing tags, `<head>`, styles, scripts and
  comments, with `&nbsp;` and zero-width spaces counted as nothing; a picture, `<svg>`, `<object>`, a form field or a
  background is something. When unsure, it counts as something, so a real e-mail is never called empty.
- `partials/inbox-mail-body.blade.php` (both copies: below the form and in the pane) shows, where the text would be,
  a dashed box (`.inbox-no-body`, `role="note"`, `data-empty-body`):
  **Το email δεν έχει κείμενο.** *Ο αποστολέας έστειλε μόνο τα συνημμένα του.* (or *Ο αποστολέας το έστειλε κενό.*
  when there is no file) and below, greyed: *Δεν πρόκειται για σφάλμα εμφάνισης.*
- A blank HTML part draws no empty frame; the note has *Άνοιγμα του (κενού) HTML σε νέα καρτέλα* instead, in case.
- An e-mail that could not be read at all is not called empty: its subject already says to open it in webmail
  (`Inbox::summary()` keeps `empty` false for it).
- `Inbox::SUMMARY_VERSION` 3: the inbox's cached summaries (7 days) are made again with the new key.
- Tests: the check that Livewire's block markers pair up (R5zb) moved to `tests/Support/LivewireBlocks.php` and also
  runs on the page with empty e-mails.

## How it was verified
- `tests/Feature/InboxEmptyBodyTest.php` (invented e-mails built in the test): a file only, blank lines only and a
  blank HTML part are empty; a picture-only HTML and a normal e-mail are not; the page shows the note once per copy
  (below; and below plus the pane with *Δίπλα στη φόρμα*), the right sentence for files / no files, no frame for the
  blank HTML, the link instead; block markers paired. It fails on the view before the change (0 notes instead of 3).
- Codex review: when the regex that removes the head, styles and comments gives up (PCRE's backtrack limit, a very
  large head), the HTML counts as something instead of empty; a test lowers the limit and checks it.
- Codex review: a text part of only no-break or zero-width spaces is blank too (`MailContent::blank()`, used for the
  text and the HTML alike); a multipart/alternative of `U+00A0` and `<p>&nbsp;</p>` is empty, and its blank text box
  is not drawn under the note.
- `InboxBesideTest` still passes (9 tests together).
- Browser (`e2e/tests/inbox-beside.spec.js`, «an e-mail without text says so», `@firefox`, Chromium and Firefox): a
  new mock e-mail `95-no-text` (a PDF and no text, invented); in the pane at 1920 the note is visible with its three
  sentences, the file above it, no text box and no frame; with the old layout the same note is under the form.

| In the pane (Firefox, 1920) | Below the form, as before (Chromium) |
|---|---|
| ![beside](img/R5zc/r5zc-no-text-beside-firefox.png) | ![below](img/R5zc/r5zc-no-text-below.png) |

Also [Chromium, pane](img/R5zc/r5zc-no-text-beside.png) and [Firefox, below](img/R5zc/r5zc-no-text-below-firefox.png).

## Owner actions
Step **216** in [OWNER-TODO.md](../../OWNER-TODO.md): *Update*, then send yourself an e-mail with only a file (no
text) and look at it in *Εισερχόμενα*, beside the form and below it.

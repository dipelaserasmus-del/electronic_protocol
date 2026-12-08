# R5zb — The e-mail beside its form (a reading pane in the inbox)

Date: 2026-12-08 21:40 (Greek time). Asked by the owner: «what if we visually separate the form from the email
content? … the email content, along with its attachments, is displayed "in sync" (scroll-wise) at the right side of the
screen. like having a three pane view resembling an email client». First a prototype with invented e-mails (an
artifact, not in the repository); then the owner's decisions:

- no pinning of an e-mail in the pane;
- **optional, each user's own preference**, and the old layout is always one click away («some of them already got
  used to how the old app is working»); the old layout stays the default;
- after *Καταχώριση*: *Εμφάνιση email* and *Επόμενο email* as before, and the pane follows the green rule of a
  registered e-mail, «this would allow the user to readily print the attachments along with the stamp»;
- the ✓ of the files stay in the form; the pane shows the files too, with their previews;
- the office uses 1920×1080 screens and Firefox; on a narrow window: decide «by how wide the page actually is, not by
  which width option is ticked»;
- «advanced users would be working with the keyboard so set the correct order for form fields» (Tab).

## What was asked
A third column in *Εισερχόμενα*: the list on the left, the forms in the middle, and on the right the e-mail (sender,
files, text, HTML) that stays in place while the forms scroll, so that the form can be filled in without scrolling back
and forth to read the e-mail.

## What changed
- **⚙ → *Το email*** on the inbox page: *Κάτω από τη φόρμα (όπως πριν)* (default) or *Δίπλα στη φόρμα, όπου χωρά*.
  Saved with the account (`UserPreferences` key `inboxMail`); the page is drawn again at once.
- **The pane** (`partials/inbox-pane.blade.php`): one section per e-mail of the page, one shown at a time. It shows
  the e-mail whose form is being worked on (focus or click in it) while that form is on screen; when the user only
  scrolls, the e-mail whose form crosses the middle of the screen (the page already tracked it for the list on the left).
  A click in the list or *Επόμενο email* chooses it at once; *στη φόρμα* in the pane goes back to the form. The form whose
  e-mail is shown has a lavender frame. The pane scrolls on its own, under the top bar.
- **Files**: the ✓ stay in the form only, above the buttons (R5j). The pane lists the same files with 👁; a file whose
  ✓ is off says *δεν θα αποθηκευτεί*. A file opened from the pane opens **over the pane**, without the dark
  background: the form beside it can still be filled in; ←/→, *Λήψη*, ✕ and Esc as in the preview window (R4c).
- **After *Καταχώριση***: the card as before (green, *Εμφάνιση email*, *Επόμενο email*), with one line saying the files
  are on the right. The pane turns green (R5y): the number, *Άνοιγμα πρωτοκόλλου*, and *Τα αρχεία του πρωτοκόλλου* with
  *Με σφραγίδα* (each user's saved choice) to print them at once (R5t); the e-mail itself folded until *Εμφάνιση email*
  (R5l), opened in the card or the pane alike. *Αναγνωσμένο*: grey. Who may not see the protocol sees no file names
  (as R5t's review).
- **Widths, decided by the page's real width** (the window for the full page, `<main>` for the narrow page; no new CSS
  container in the inbox, R3p): from 1400px the list, the forms and the e-mail; from 1100px the forms and the e-mail
  (the list hidden; the pagers still go everywhere); narrower, as before (the e-mail below its form), and the menu
  under ⚙ says *Σε αυτό το πλάτος δεν χωρά δίπλα*. On a 1920 screen in Firefox: list 256px, forms 840px (fields side
  by side), e-mail 752px; at Windows' 125% scaling (1536px) still three columns; at 150% (1280px) two; half a screen
  (960px): as before. Under ⚙ → *Στενό, στο κέντρο*: at the usual width the e-mail stays below; widened to 100rem it
  is beside again.
- **Keyboard**: the pane is after the forms in the page, so Tab goes through a form's fields in the order they are read
  (Φάκελος, Θέμα, Εισερχόμενο's fields, Λέξεις κλειδιά, Διατήρηση, Ανάθεση, the files, the buttons) and on to the next
  e-mail's form. After the last button one stop, shown only when it has the focus: *Μετάβαση στο email (δεξιά)*: Enter
  goes into the pane, *στη φόρμα* there comes back. Screen readers hear which e-mail the pane shows.
- Each e-mail is drawn twice with the pane (below its form, for a narrow window, and in the pane): the HTML frames load
  only when they come into view, so the hidden copy loads nothing; each ✓ is on the page once.
- Browser tests now run in **Firefox** too, for the tests tagged `@firefox` (`e2e/playwright.config.js`; CI installs
  Firefox). Two new invented e-mails in the dev mailbox, one per browser (`docker/dev/make-emails.php`).

## How it was verified
- PHPUnit `tests/Feature/InboxBesideTest.php` (6 tests): the default draws no pane; the choice under ⚙ (422 for an
  unknown value); with the pane, one section per e-mail after the forms, the files without ✓ and in a group of their
  own, each ✓ once; the skip button after each form's last button; the HTML frames wait until seen; an unticked file
  marked; registered: green pane with the protocol's files and the stamp switch, folded e-mail, the card's line; read:
  grey; no file names for a user who may not see the protocol; switching back draws the old layout. `InboxTest` (57)
  unchanged and passing.
- Browser, Chromium and Firefox (`e2e/tests/inbox-beside.spec.js`): the choice under ⚙; three columns at 1920; the list
  click and the form worked on choose the pane; the pane stays under the top bar, also at the end of the page; ✓ only
  in the form, *δεν θα αποθηκευτεί*; a preview over the pane with the form still usable; registering: green pane, the
  protocol's files, the real *Με σφραγίδα*, the e-mail folded then opened; 1280 (two columns), 960 (as before, the note
  under ⚙); the narrow page at 60rem and 100rem. A second test walks the form with Tab and checks the order above, that
  nothing outside the form is reached before its end, and the way into the pane and back. The related specs (inbox,
  envelopes, folder, registration, preferences, preview) pass in Chromium with the old layout.

| 1920, Chromium | 1920, Firefox |
|---|---|
| ![beside](img/R5zb/r5zb-beside-1920.png) | ![beside, Firefox](img/R5zb/r5zb-beside-1920-firefox.png) |
| ![a file over the pane](img/R5zb/r5zb-preview-in-pane.png) | ![registered, Firefox](img/R5zb/r5zb-registered-1920-firefox.png) |
| ![registered](img/R5zb/r5zb-registered-1920.png) | ![the stamp switch, Firefox](img/R5zb/r5zb-registered-preview-firefox.png) |

| 1280 (Firefox) | 960, half a screen (Firefox) |
|---|---|
| ![1280](img/R5zb/r5zb-1280-firefox.png) | ![960](img/R5zb/r5zb-960-half-screen-firefox.png) |

The test browsers cannot draw PDFs (Playwright's Chromium has no viewer, its Firefox has pdf.js off), so the preview
pictures show a placeholder where the document is; *Με σφραγίδα* is off in them because it is the demo user's saved
choice.

- An independent review (three reviewers, each finding checked by a fourth) found eight real defects, all fixed with a
  test: the pane empty after switching the choice on until a scroll (now it picks its e-mail as soon as it is drawn);
  a preview over the pane switched to the window opened empty; a preview over the pane stayed after switching back to
  «below»; after *Μετάβαση στο email* the arrows scrolled the page, not the e-mail (the e-mail's scrolling part takes
  the focus now, and the pane keeps that e-mail while the keyboard is in it); closing a preview over the pane lost the
  keyboard's place (back to its 👁); *Εμφάνιση email*'s `aria-controls` named the hidden copy (both now); ↑ covered the
  pane's last line; with the notepad's strip or a classic scrollbar the fields could stay side by side in a column
  under 40rem (wider ranges). The browser runs found one more: the ⚙ menu opened under a preview over the pane (that
  preview is now below the page's menus). Codex's review on #325: the page's width changed under ⚙ with a
  preview over the pane left the preview where the pane had been (it now follows the page's size and closes when the
  pane goes; tested).
- **An older fault found on the way** (in master too): Livewire marks every `@if` / `@foreach` block with a pair of
  comments and redraws the page by them. Two blocks were unpaired: the envelope's `@if ($envelope === 'none') … @else`
  opened the e-mail's wrapper in each branch (its end marker fell inside the wrapper), and the «same subject / number»
  notice ended with `@endforeach.` (no end marker). After a registration, the next redraw could fail half-way in the
  browser («Cannot read properties of undefined (reading 'before')»): e.g. *Αναγνωσμένο* no longer brought the e-mail
  into view (the browser test R5l failed in CI once the inbox had a second page). Both rewritten (one wrapper tag with
  the look in its class, the strip in a block of its own; the comma / full stop inside the loop). A PHPUnit test checks
  that every element's markers pair up in both layouts, both looks, waiting, done and «similar»; it fails on the old
  markup. The new browser tests also fail on any script error on the page.
- Manual: a section *See the e-mail beside its form* in [register-from-email.md](../manual/user/register-from-email.md)
  with a new picture *user-inbox-beside* (`manual-screens.spec.js`), and a line in *After registering*.

## Owner actions
- Step 213 in [OWNER-TODO.md](../../OWNER-TODO.md): *Update*, then ⚙ → *Το email* → *Δίπλα στη φόρμα* in Firefox on
  one of the office's screens; register one e-mail and print its file with the stamp from the pane; then half a
  screen; then back to *Κάτω από τη φόρμα*.

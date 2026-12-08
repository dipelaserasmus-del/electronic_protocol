# R7f — An e-mail dropped on the list of protocols opens a new protocol filled in from it

Date: 2026-12-08 11:39 (Greek time). Asked by the owner: «if a user with permission to create new protocols
drags-n-drops an eml file in the main list screen, display a pop-up and offer to create a new protocol with that email.
if the user chooses to do so the new protocol screen should open with the form prefilled as if the user had clicked
Νέο and then dragged-n-dropped an eml file there.»

## What was asked

Until now an e-mail (`.eml`) could fill in a protocol only once *Νέο* was open (R1r). Dropped on the list, the browser
did nothing useful with it (or opened the file in place of the page).

## What changed

- **On the list** (`/home/list`), for users who may create protocols (not *Αναγνώστης*): while files are dragged over
  the page it says *✉️ Αφήστε ένα email (.eml) για νέο πρωτόκολλο*. Dropping one `.eml` opens the dialog
  *Νέο πρωτόκολλο από email* with the file's name and *Να γίνει νέο πρωτόκολλο από αυτό το email;*, buttons *Άκυρο* and
  *Νέο πρωτόκολλο*.
- *Νέο πρωτόκολλο* uploads it (a progress bar), checks it as a drop on *Νέο* does (size, files that run code, R1y),
  and opens *Νέο πρωτόκολλο* **filled in exactly as if the e-mail had been dropped there**: the same fields, the
  e-mail and its attachments as new files, the blue note, the sender offered for the receipt, and the red dot on
  *Αποθήκευση* (the filled-in form is a change not saved; leaving asks). Nothing is saved until *Αποθήκευση*.
- Anything else dropped on the list is explained in the dialog and never opened by the browser: other files («open *Νέο*
  and drop them in *Συνημμένα*»), several e-mails («one at a time»), an e-mail over the size limit. A refused file is
  said in the dialog and the list stays.
- How: a small Livewire component of its own on the list page (`ListEmailDrop`, apart from the list's refresh). The
  uploaded file's temporary name is kept for that user (a cache entry per user, for a day); the next *Νέο* page takes
  it **once** (a reload or a
  second tab opens an empty form) and asks for it right after it opens (`ProtocolForm::takeListEmail()`), which runs
  the same code as a drop there (`updatedPicked()`). The name is locked in the page (the browser cannot point it to
  another file) and must be a plain file name; a later drop replaces one not taken yet and removes its file.
- Found on the way, fixed before it shipped: a drop right after closing the dialog (while it was still fading out) was
  lost, because Bootstrap ignores «show» during «hide»; the dialog now opens once it has closed.
- **Independent review** (three reviewers: security, the browser, sameness with a drop on *Νέο*; each finding then
  checked by a reviewer asked to refute it): 5 findings, one of them found twice, none refuted; one reviewer found
  nothing. 4 distinct problems, all fixed with a test:
  1. A file dropped on the dialog while it was open (e.g. the right `.eml` after a PDF) made *Άκυρο* reopen it once:
     the dialog now only takes the new file and moves the focus.
  2. While the e-mail goes up, Esc, a click outside or another drop could change the dialog, yet the first upload still
     opened *Νέο*: now the dialog stays and ignores drops until it is done.
  3. A drag started on the list whose row the list's refresh replaced left the page thinking a drag was still inside
     it, so a later e-mail dropped was opened by the browser: such a drag no longer counts.
  4. The name was first kept in the session, which every request writes back whole: the list's refresh running at the
     same moment could lose it (*Νέο* would open empty). It is now kept per user outside the session; this also means
     another user signing in on the same computer never gets it.
- Feature guides: [PROTOCOLS.md](../PROTOCOLS.md) (the rule, the code, the tests), [SEARCH-AND-LIST.md](../SEARCH-AND-LIST.md).
- Manual: [Register an e-mail](../manual/user/register-from-email.md#or-drop-it-on-the-list) (*Or drop it on the list*),
  [The list](../manual/user/the-list.md) (*Drop an e-mail on the list*); new picture `user-list-email-drop`.

## How it was verified

- PHPUnit `tests/Feature/ListEmailDropTest.php` (8 tests): the dialog only for writers, assigners, managers and
  administrators, not readers; readers can neither upload nor hand an e-mail over; the hand-over opens *Νέο* once,
  empty until the page asks, then filled in as a drop there (fields, 4 new files, note, `form-email-filled`) and saved
  with the e-mail and its attachments; a copy or a protocol's own page leave it; a PDF and a web page named `.eml` are
  refused in the dialog; a later drop replaces an earlier one and removes its file; the locked name cannot be changed;
  names with folders, a copy and a missing temporary file fill nothing (the last says so); another user does not get
  it; a request that wrote the session back meanwhile does not lose it.
- Browser (`e2e/tests/list-email-drop.spec.js`, real drop events): drop → dialog → *Νέο πρωτόκολλο* → the form filled
  in with 4 files and the unsaved-changes dot; a reload opens an empty form; *Άκυρο* stays on the list; a PDF, two
  e-mails and a web page named `.eml` are explained or refused in the dialog without leaving the list; readers have no
  drop target; the review's cases (Esc and a second drop during a slowed-down upload, a drop on the open dialog then
  *Άκυρο*, a drag whose row was replaced). Run 3 times in a row, all green; `email-upload.spec.js` (drop on *Νέο*) green as before.
- Screenshots: [the dialog](img/R7f/list-email-dialog.png), [the filled-in form](img/R7f/list-email-filled-form.png),
  [another file dropped](img/R7f/list-email-not-eml.png).

![The dialog](img/R7f/list-email-dialog.png)

## Owner actions

OWNER-TODO: try it on the list with an e-mail saved from Thunderbird (or dragged straight from it).

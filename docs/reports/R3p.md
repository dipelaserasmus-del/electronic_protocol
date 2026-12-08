# R3p — the inbox's list stays on the left on a narrow page

Date: 2026-12-08 12:52 (Greek time). Asked by the owner: on *Εισερχόμενα email*, with ⚙ → *Στενό, στο κέντρο* and −,
«if they shrink to less than 58% the left side of the emails list disappears. Should it? I think not. Shall we make
sure it's always visible?»

## What was wrong
The narrow page (R3d, R3j) has one general rule: what Bootstrap hides on a small *window* is hidden when the *page* is
that small, so the protocol list drops its extra columns. The inbox's list is `d-none d-lg-block`, so it went away as
soon as the page was under 992px wide (about 58% of a 1700px screen). The e-mails' column kept its width (`col-lg-9`,
measured on the window), so the e-mails stayed three quarters wide with an empty quarter on the right, and the way to
move between the page's e-mails was gone.

## What changed
- On a window from 992px wide, the list stays at **any** width of the narrow page: at least 16rem wide (the place
  *N από M*, the sender, the time), the e-mail takes the rest, nothing is left empty. On a small window (a phone, a
  tablet standing up) it is hidden as before: there is no room beside the e-mail.
- Beside the list the e-mail's column is narrower than the window suggests, so the e-mail's form is laid out by the
  page's width instead of Bootstrap's: on a page under 56rem the fields go one under the other (side by side the date
  was cut, *02/11/202*), under 44rem the sender's lines too. The full page is unchanged.
- Files: `resources/modern/app.scss` (rules under the inbox's), `resources/views/livewire/email-inbox.blade.php`
  (classes `inbox-aside`, `inbox-main`).

## How it was verified
- Browser test `e2e/tests/inbox.spec.js` «the inbox list stays on the left however narrow the page is set (R3p)», on a
  1700px window: at 55rem (52% of the screen, where the list went away) and at 40rem (the narrowest − gives) the list
  is visible, at least 16rem wide, beside the e-mail; the e-mail reaches the right edge; the time and the date are not
  cut and ◀ the date ▶ stay on one line; a click in the list still goes to the e-mail. On a 900px window the list is
  hidden and the e-mail takes the whole width. On `master`'s code the same test fails (*Expected: visible, Received:
  hidden*).
- The other inbox browser tests (R5c, R5o, R5w) pass with the change.
- A first version gave the e-mail's column a CSS container of its own; on this computer the browser tests then ran
  out of memory more often (the inbox page has tens of thousands of elements, Docker's machine 3.6 GB shared by several
  sessions), so the rules measure the page (`main`, already a container on the narrow page) instead.

| 55rem (52% of the screen) | 40rem (the narrowest) |
|---|---|
| ![](img/R3p/r3p-narrow-55rem.png) | ![](img/R3p/r3p-narrow-40rem.png) |

Manual: one sentence in [Register an e-mail](../manual/user/register-from-email.md) (*Find an e-mail*): the list stays
on a narrow page, hidden only on a small window. No picture changes (the manual's pictures use the whole page).

## Owner actions
- Try it: OWNER-TODO step for R3p.

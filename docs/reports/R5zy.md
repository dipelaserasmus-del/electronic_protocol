# R5zy — The header of the inbox's list stays in place

Date: 2026-12-23 08:51. Asked by the owner on 2026-12-23, with a picture of *Εισερχόμενα*: «I can scroll past the header on the left side
panel. I shouldn't be able to do this».

## What was wrong
- *Σελίδα 1 από 6* with its ‹ › was the first row of the list on the left and scrolled away with the e-mails. It always could, but
  the taller rows of R5zv (2026-12-22) made the list longer than most windows, so now it happened all the time.
- When the list followed the chosen e-mail upwards, it brought its row to the very top, where the header is.

## What changed
- The header stays at the top of the list; the e-mails pass under it, the chosen (blue) one too (`app.scss`).
- The list stops with the chosen row below the header (`listFollows()` in `inbox.js`), also when it is reached with Tab.
- Not changed: with one page of e-mails there is no header, as before. The manual's text and pictures still hold.

## How it was verified
- New browser test in `e2e/tests/inbox-list.spec.js`: the list scrolled with the wheel, the header in place and in front of the
  rows; back up to an e-mail, its row below the header. It failed before the change.
- Browser: every inbox spec in the order CI runs them, 50 passed. (The first version of the new test needed 13 e-mails in the mailbox;
  in the full run fewer are left by then. It shows 6 a page now.)
- Picture: [the list scrolled](img/R5zy/r5zy-header.png).

## Owner actions
None. To try it: step 310 in OWNER-TODO.

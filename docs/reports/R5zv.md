# R5zv — The inbox's list on the left says more of each e-mail

Date: 2026-12-22 11:44. Asked by the owner, 2026-12-22 (option Γ of the pictures).

## What was wrong
«N από M», the sender and the time shared one line of a narrow list, so the sender and the subject were cut after a few
letters; the chosen row's time was dark grey on blue.

## What changed
- One line: the number alone, the sender, the time. *N από M* stays on the form and the e-mail.
- The subject over the whole width, up to two lines; *Fwd: / Re: / ΠΡΘ: / ΑΠ:* become one small arrow (only in this list).
- 📎 with the first attachment's name and *+N*. The pointer on a row shows everything in full.
- The list is 20rem wide (was 16) where the page is at least 1650 pixels wide, so the form keeps its room.
- The chosen row's time is readable, and that row stays in view when the list is longer than the window.
- The green ✓ number, *αναγνωσμένο* and the amber mark stay under the time.

## How it was verified
- `tests/Unit/SubjectMarkTest.php` (11 cases) and the inbox tests: 117 pass.
- Browser, `e2e/tests/inbox-list.spec.js`, Chromium: places, at most two lines, contrast over 4.5, widths at four window
  sizes, the chosen row in view; the inbox specs pass too (41). [1920](img/R5zv/r5zv-list.png), [1420](img/R5zv/r5zv-list-1420.png).

Manual: *Register from e-mail*, both languages; its pictures are retaken at the end of the batch, after R5zw and HD02, which
change the same screen.

## Owner actions
Step **294** in OWNER-TODO.

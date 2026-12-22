# R5zw — The inbox's columns can be resized, each user's own

Date: 2026-12-22 11:53. Asked by the owner, 2026-12-22.

## What was wrong
With the e-mail beside its form, the list, the form and the e-mail had fixed widths, the same for everyone.

## What changed
- A grey handle between the columns: drag it; a line shows where the border goes and the columns change when it is let go.
- The widths are saved with the user's account as shares of the page, so they fit another screen, and are there at once
  when the page opens. If the saving fails, a message says so.
- No column gets too narrow (list 12rem, form 25rem, e-mail 20rem), also when the window shrinks.
- Double click on the handle: the original width; ⚙ → *Αρχικά πλάτη των στηλών*: both. Keyboard: ← →, Enter, Esc.
- In a narrow form the fields go one under the other by the form's own width, so the date is never cut.
- The form being worked on stays where it is, and a file open over the e-mail follows its column.

## How it was verified
- `tests/Feature/InboxPanesTest.php`: saved, refused values, per user, drawn by the server, cleared.
- Browser, `e2e/tests/inbox-panes.spec.js` in Chromium (three tests; the first also runs in Firefox in CI): dragging, a new page, a Livewire
  redraw, a smaller window, the limits, keyboard, double click, Esc, the open preview.
  [while dragging](img/R5zw/r5zw-dragging.png), [own widths](img/R5zw/r5zw-own-widths.png), [narrow form](img/R5zw/r5zw-narrow-form.png).
- The other inbox specs pass too (beside, list, folds, inbox).

Weight: one small script, no library; nothing runs unless a handle is used.

Manual: *Register from e-mail*, both languages; its pictures are retaken at the end of the batch.

- CI found the date cut by 4px in the narrowest form with a wide system font (DejaVu Sans): less room at the sides of the
  date there; the browser test now checks that font too (fails without the fix).

## Owner actions
Step **295** in OWNER-TODO.

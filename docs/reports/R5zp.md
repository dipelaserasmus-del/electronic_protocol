# R5zp — The inbox's three-pane view: after registering, the next e-mail takes the pane (and the preview closes)

Date: 2026-12-21 19:27. Asked by the owner, 2026-12-18.

## What was wrong
In the three-pane view (*Περιεχόμενο των email*: *Δίπλα στη φόρμα*), with a file of an e-mail open in the preview
docked over the right pane, registering the e-mail and then scrolling to the next one left the preview open and the
pane on the registered e-mail; the list on the left already showed the next one as current.

The pane follows the e-mail the user works on (`working`: the last focus or click) before the one crossing the middle
of the screen (`current`). A registered e-mail stays `working` (Z29's one-second hold) and is let go only when its
card leaves the screen. Its card is now short (no form) and stays partly on the screen when the user scrolls to the
next e-mail, so it was never let go: the pane and the preview stayed on it.

## What changed
- `resources/modern/inbox.js`: `letGo()`: when the e-mail in the middle changes (`current`) and the e-mail held
  as `working` is a done one (registered or *Αναγνωσμένο*, `is-done`), not held any more and without the focus in
  its pane, it is let go: the pane shows the e-mail in the middle, and the docked preview closes as it does whenever
  the pane changes e-mail. An e-mail still to be done keeps the pane as before (the user may be reading it beside a
  half-filled form).
- Only on scrolling: right after the save the page redraws and the next e-mail comes to the middle by itself; the
  registered e-mail (its stamp in the preview, R5zg) stays in the pane until the user scrolls.
- Found by CI: the redraw may already have brought the next e-mail to the middle, so scrolling on did not change
  `current` and nothing let go. The user's own scrolling (mouse wheel, touch, the scroll keys; not the page's own
  adjustments) now lets a done e-mail go as well.

## How it was verified
- Browser `e2e/tests/inbox-beside.spec.js` (the R5zg test extended): a file open in the docked preview, the e-mail
  registered, the stamp shown; then the mouse wheel to the next e-mail: its pane shows, the registered e-mail's pane
  is hidden, the preview closed ([screenshot](img/R5zp/r5zp-next-email-after-scroll.png); the last e-mail of the page
  was registered, so the test scrolls up to the one before). All 7 tests of the spec pass, the R5zb test included
  (the preview of a registered e-mail stays open while it is not scrolled away).

Manual: no change (the manual says the pane follows the e-mail on the screen; now it does after a save too).

## Owner actions
Step **286** in OWNER-TODO.

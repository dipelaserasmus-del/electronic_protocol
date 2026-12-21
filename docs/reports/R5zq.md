# R5zq — The inbox's three-pane view: the e-mail's bar and subject stay in view above a file's preview

Date: 2026-12-21 19:32. Asked by the owner, 2026-12-18.

## What was asked
In the three-pane view (*Περιεχόμενο των email*: *Δίπλα στη φόρμα*), a file opened with 👁 in the right pane covered
the whole pane, the e-mail's bar (*N από M*, *Το email* / *Πρωτόκολλο …*) and subject included, and the subject
scrolled away with the e-mail's text. The owner: keep the e-mail's head always visible, so the user always knows
whose attachment they are viewing.

## What changed
- `partials/inbox-pane.blade.php`: the subject moved out of the part that scrolls (`.inbox-pane-body`) into
  `.inbox-pane-subject`, right under the bar: the bar and the subject always stay in view. The subject shows two lines
  at most (`line-clamp`), the whole of it in its tooltip (`title`).
- `preview.js` `placeDock()`: the docked preview starts below the shown e-mail's subject, not at the pane's top (if
  the head were ever taller than the pane but 120 px, the pane's top as before).
- `app.scss`: the strip in the pane's purple, green/grey for a registered/read e-mail, as the body.

## How it was verified
- Browser `e2e/tests/inbox-beside.spec.js` (the R5zb test extended): with a PDF open over the pane, the subject's
  tooltip is the whole subject, `-webkit-line-clamp` is 2, the bar is in view and the preview's top is at the
  subject's bottom; the same after scrolling the page
  ([screenshot](img/R5zq/r5zq-head-above-preview.png)). All 7 tests of the spec pass.

Manual: user/register-from-email.md (*See the e-mail beside its form*), both editions: the file opens below the
column's top line and the subject; the picture `user-inbox-beside.png` retaken (the subject's strip); public/manual
rebuilt.

## Owner actions
Step **287** in OWNER-TODO.

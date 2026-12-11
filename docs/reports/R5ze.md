# R5ze — which e-mail the column on the right shows; the envelope on a click; Enter into the column in Firefox

Date: 2026-12-11 13:18 (Greek time). Owner's request (2026-12-11), on the three-pane inbox of R5zb.

## What was wrong
1. **Firefox, Enter on *Μετάβαση στο email (δεξιά)*** did not always put the focus in the column: CI's Firefox leg of
   the R5zb Tab test failed now and then (`inbox-beside.spec.js`, «Tab goes through a form…», on PR #365, which
   changes only documents). `toPane()` focused the pane's body on the first `$nextTick`; in Firefox the pane could
   still be hidden (`x-show`) or redrawn by Livewire then, so the focus stayed on the button.
2. **A click in the list on the left** scrolled the e-mail's card (`article`) to the top: the envelope around it (its
   strip with the number, sender and date, and the stripes) went under the top bar.
3. **Which form the column shows** was hard to tell when that form was half scrolled up: its purple edge was off the
   screen and nothing else said it.

## What changed
- `resources/modern/inbox.js`: `toPane()` focuses the pane's body again every 50 ms, at most 20 times, while the focus
  is still on the button or nowhere (it never takes it from where the user moved it). `go()` scrolls the envelope
  (`.inbox-envelope` / `.inbox-noenvelope`) to the top, not the article, and holds that box.
- `resources/modern/app.scss`: the envelope has its own `scroll-margin-top` (the top bar + .75rem). A tab
  `.inbox-pane-flag` «N από M ▸» on the form in the pane: `position: sticky` just below the top bar, of height 0, so it
  moves nothing and stays in view while any of the form is on the screen; shown only in the three/two-column layout
  (`inbox-beside-fits`) on `is-in-pane`. It is green once the e-mail is registered or read, as the pane.
- `email-inbox.blade.php` draws the tab in each form (hidden unless in the pane, `aria-hidden`: screen readers have
  the number in the header); `partials/inbox-pane.blade.php`: the pane's number is its pair «◂ N από M».

## How it was verified
- Browser tests (`e2e/tests/inbox-beside.spec.js`, Chromium here, Chromium and Firefox in CI, `@firefox`):
  - «a click in the list on the left shows the whole envelope, its top below the top bar (R5ze)»: from the end of the
    page, the second e-mail's envelope begins 0–30 px below the top bar;
  - «the form shown on the right carries a tab, kept in view when half-scrolled (R5ze)»: one tab, the same number as
    the pane's, still just below the top bar with the form 300 px scrolled up;
  - the R5zb Tab test (Enter into the column) passes; its Firefox run in CI checks the fix.
- Screenshots: [the envelope after a click](img/R5ze/r5ze-list-click-envelope.png),
  [the tab on a half-scrolled form](img/R5ze/r5ze-pane-tab-half-scrolled.png).
- In this sandbox the long R5zb test fails at its line 169 (the pane at the very end of the page) on `master` too, with
  the same numbers; CI passes it on `master`. It is not touched here.

## Owner actions
Step **254** in [OWNER-TODO](../../OWNER-TODO.md): *Update*, *Real data: start*, then try the three.

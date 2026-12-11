# R5zh — «Με σφραγίδα» as the stamp button (owner's option B)

Date: 2026-12-11 22:29 (Greek time). Owner: «can we make the stamp into an icon rather than a text button? can you show me
some suggestions?»

## What was shown, what was chosen
Six ways, drawn in the preview window's header off / on / greyed ([the options](img/R5zh/r5zh-options.png)): a seal
with a tick, a rubber stamp drawn for us (Bootstrap Icons has none), a postage stamp, an award, the rubber stamp in red
ink, and the rubber stamp with the word. The owner chose **B**: the rubber stamp in a round button, purple when on.

## What changed
- `components/stamp-toggle.blade.php`: the switch with words became a round button with `x-stamp-icon` (new,
  `components/stamp-icon.blade.php`); the words are in its tooltip and in `aria-label`. The checkbox stays (same ids,
  `data-stamp-toggle`, `data-url`), lying over the button see-through: `preview.js`, Space and screen readers work as
  before.
- `partials/preview-modal.blade.php`: the greyed one before a protocol number (`#preview-stamp-later`, R5z) is the same
  button, disabled, with its tooltip.
- `app.scss` («R5zh»): the button, purple `#6f42c1` when on (the inbox's purple), a ring on keyboard focus, faded when
  disabled.
- The manual (both editions): «the button *Με σφραγίδα*» / «το κουμπί» instead of «switch» / «διακόπτης»; four pictures
  of the protocol form retaken.

## How it was verified
- PHPUnit `StampOnView|InboxTest|InboxBeside` (77 tests): the ids and `data-stamp-toggle` as before.
- Browser specs `stamp-on-view`, `email-registration`, `inbox`, `inbox-beside` (Chromium here, Firefox in CI): 42 of 44
  in one run; the 2 others looked for e-mails an earlier spec of the same run had registered (they pass alone; CI runs
  them in their own part).
- Screenshots: [preview, on](img/R5zh/r5zh-preview-on.png), [greyed before a number](img/R5zh/r5zh-preview-greyed.png),
  [registered e-mail's files](img/R5zh/r5zh-saved-files.png), [the form's Συνημμένα](img/R5zh/r5zh-form-attachments.png).

## Owner actions
Step **258** in [OWNER-TODO](../../OWNER-TODO.md).

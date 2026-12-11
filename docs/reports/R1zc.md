# R1zc — the protocol form: Αρχή έκδοσης first, the dates level with their neighbours

Date: 2026-12-11 19:47 (Greek time). Owner's request (2026-12-11), with two screenshots of the protocol form.

## What was asked
1. In *Εισερχόμενο*, put *Αρχή έκδοσης* (the sender) above *Τόπος έκδοσης* and *Παραλήπτης*.
2. In *Εξερχόμενο*, *Ημ/νία εξερχομένου* sat a little lower than *Απευθύνεται σε* beside it.

## Why the date sat lower
`x-date-input` drew its label with Bootstrap's plain `form-label`: normal size and weight, 0.5rem below. The form's other
fields (`x-form.text`) use `form-label small fw-semibold mb-1`: smaller, bold, 0.25rem below. So the date's box started
lower, by about 10 px, and its label looked different. *Ημ/νία εισερχομένου* beside *Αριθμός εισερχομένου* had the same.

## What changed
- `resources/views/livewire/protocol-form.blade.php`: *Αρχή έκδοσης* first, then *Τόπος έκδοσης* and *Παραλήπτης* on one row,
  then *Περίληψη*. The form's five date fields pass `label-class="form-label small fw-semibold mb-1"`.
- `resources/views/components/date-input.blade.php`: a `label-class` option (default `form-label`, so the search, checks,
  history and suggestions pages look as before).
- The manual (both editions) lists the fields in the new order; `docs/PROTOCOLS.md` notes the rule.

## How it was verified
- Browser test «Αρχή έκδοσης first; each date level with the field beside it (R1zc)» (`e2e/tests/protocol-form.spec.js`):
  the order top to bottom; *Ημ/νία εισερχομένου* and *Ημ/νία εξερχομένου* within 1 px of the text box beside them, with
  the same label size and weight. It failed before the change and passes after.
- The whole protocol-form spec passes but Z17e's large-file test, which fails the same way on `master` in this sandbox.
- Screenshot: [the form's Εισερχόμενο and Εξερχόμενο](img/R1zc/r1zc-incoming-outgoing.png).

## Owner actions
Step **255** in [OWNER-TODO](../../OWNER-TODO.md).

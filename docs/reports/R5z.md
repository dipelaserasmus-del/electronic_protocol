# R5z: «Με σφραγίδα» greyed out in the inbox's preview, before registering

Last update: 2026-12-01 12:30 (Greek time)

## What the owner asked (2026-12-01)

In the inbox, when previewing an e-mail's file: show the «Με σφραγίδα» switch, disabled, with the tooltip «Η σφραγίδα
θα είναι διαθέσιμη αφού αποδοθεί αριθμός πρωτοκόλλου.», so that users know the stamp is there once the e-mail has a
protocol number.

## What was there

R5t (2026-11-25) left the switch out of the preview window for an e-mail's attachments (no number to stamp yet), so
users could not tell that stamping exists for them at all.

## What changed

- The preview window (`partials/preview-modal.blade.php`) has a second, greyed-out switch `#preview-stamp-later`
  (disabled, never saved), with the tooltip on the switch, its label and its box, and the same sentence for screen
  readers.
- `<x-preview-button>` takes `stampLater`; the inbox's attachments pass it for the types that take the stamp
  (`Stamp::STAMPABLE`: pdf, docx, odt, jpg, jpeg, png). Other types (xls, txt …) show no switch, as before.
- `preview.js` shows it for such a file and hides it for every other one; a registered protocol's files keep the
  real switch (R5t).
- Docs: [INBOX.md](../INBOX.md) (the rule), the admin manual's stamp page.

## How it was verified

- PHPUnit: `InboxTest::test_stamp_is_shown_greyed_out_before_registering` (PDF yes, xls no, the disabled switch and
  its tooltip in the page) and `test_files_are_stamped_only_after_registering` (after registering: the real switch,
  not the greyed one). `InboxTest`, `PreviewTest`, `StampOnViewTest`: 70 tests OK.
- Browser (`e2e/tests/email-registration.spec.js`, `EVIDENCE=R5z`): before registering, the PDF's window shows the
  switch greyed out, disabled, with the tooltip; after registering, the real switch and not the greyed one.

![greyed-out switch](img/R5z/r5z-stamp-later.png)

## Owner actions

- Try step 137 in OWNER-TODO. *(Done 2026-12-01 13:18: ok.)*

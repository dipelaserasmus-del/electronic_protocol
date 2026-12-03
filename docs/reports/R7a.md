# R7a — The receipt e-mail looks like the printed receipt, with the stamp

Date: 2026-12-03 13:53 (Greek time). Asked by the owner: make the receipt e-mail (protocol form → *Αποστολή*) look
like the printable receipt (`/receipt/{id}`), with the office's stamp, number and date in the place of *Σφραγίδα*
(empty when no stamp is set up) and the protocol's receiver under *Ο/Η παραλαβών/ούσα*; «make the e-mail look
beautiful».

Before this task the owner reported *Μη δυνατή αποστολή βεβαίωσης καταχώρισης με email* on the real copy (8081):
a configuration matter of the owner's `local-data/test-mailbox.env` (`TEST_SMTP_FROM` held a display name, then a
mistyped address), fixed by the owner; no code change was needed for it.

## What was asked

The two receipt e-mails (`receiptProtocol`, `receiptEmail`) were plain HTML from the old version: two headings, the
date, the sender, and a borderless table of up to 17 fields with abbreviations (*Ημνια.Πρωτοκόλλου*), no stamp.

## What changed

- One e-mail view, `resources/views/emails/receipt.blade.php`, built by `App\Services\Protocols\ReceiptMail`,
  for both receipts (a protocol's, and an e-mail's registered from the inbox: its own title and the e-mail's date in
  the lead). Laid out as the printable receipt: the office's name in a dark-blue header, the number and the date large
  in a box, *Θέμα*, *Αρχή έκδοσης*, *Αρ./Ημ. εισερχομένου*, *Τόπος έκδοσης*, *Φάκελος* (only those filled in), then
  *Ο/Η παραλαβών/ούσα* with *Παραλήπτης* above the line and the stamp, and a footer with when and by whom it was sent.
  Written for mail programs: tables and inline styles, no web fonts; it narrows on a phone.
- **The stamp**: the stamp template (*Ρυθμίσεις → Έντυπη σφραγίδα*) drawn at 300 dpi with the protocol's number and
  date and sent **inside the e-mail** as an inline picture (`cid:stamp.png`; Gmail and others block `data:` pictures),
  at the template's width. It counts as set up when a design was saved or *Ηλεκτρονική-έντυπη σφραγίδα στα συνημμένα*
  is on; otherwise the dashed empty box *Σφραγίδα* stays, as on paper. A stamp that cannot be drawn leaves the box
  empty and never stops the receipt.
- `OutgoingMail::sendHtml()` takes inline pictures (`$inline`).
- The fields the printable receipt does not show (*Περίληψη*, *Διεκπεραίωση*, *Σχετικοί αριθμοί*, the outgoing
  document's) are no longer in the e-mail. The subject lines are unchanged.
- Manual: [user/printing.md](../manual/user/printing.md) (what the e-mail shows), [admin/stamp.md](../manual/admin/stamp.md)
  (the stamp on receipt e-mails); new picture `user-receipt-email`.

- The printed receipt (`/receipt/{id}`) is unchanged on purpose (owner, 2026-12-03): no stamp and no receiver on
  it; the person receiving writes their name, signs and stamps it with the official stamp by hand.

## How it was verified

- PHPUnit `ReceiptMailTest`: the receiver above *Ο/Η παραλαβών/ούσα*; with the stamp in use one inline PNG and its
  `cid:` reference, alt text with number and date; a saved design counts as set up; without a stamp no picture and the
  empty box; without a receiver a blank line. `DateColumnsTest` now checks the dates in the one view. Whole suite green
  (955 tests).
- Browser (`e2e/tests/receipt-email.spec.js`): a protocol with *Παραλήπτης* filled in, *Αποστολή*, the e-mail read back
  from the dev stack's Mailpit: one inline `stamp.png`, the number, the incoming number and date, the receiver, and the
  stamp picture actually loaded.

![The receipt e-mail](img/R7a/r7a-receipt-email.png)

![On a phone](img/R7a/r7a-receipt-email-phone.png)

## Owner actions

- Step 164: *Update*, then send a receipt from your real copy (8081) to the test mailbox and look at it in your mail
  program.

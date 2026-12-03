# R1x — The receipt note appears in Παρατηρήσεις, and a save keeps it

Date: 2026-12-03 14:32 (Greek time). Reported by the owner: in *Απόδειξη παραλαβής με email* the help text says *Στέλνεται η
απόδειξη του πρωτοκόλλου και σημειώνεται στις Παρατηρήσεις.*; the e-mail is sent, but nothing was written in
*Παρατηρήσεις*. The app should append that a receipt was sent to X on a date and time.

## What was wrong

The server did write the note («03/12/2026 14:26:34 απόδειξη παραλαβής σε X») into the protocol's *Παρατηρήσεις*,
but the open form was not told: the field kept showing its old text. Worse, the next *Αποθήκευση* on that page sent
the old text back and **wrote it over the note**, so the note was lost for good. A new protocol saved with a receipt
address was not affected (its page reloads after the save).

## What changed

- After *Αποστολή*, the form appends the same note to *Παρατηρήσεις* (after anything typed and not yet saved), so it
  shows at once and a later save keeps it.
- The note is already saved, so it does not count as an unsaved change: no red dot on *Αποθήκευση*, and leaving the
  page does not ask (`unsaved.js` adds it to the values it compares against).
- The note's form stays as before: `dd/mm/yyyy hh:mm:ss απόδειξη παραλαβής σε <address>`, after a comma when the field
  already has text.

## How it was verified

- PHPUnit (`ProtocolFormTest::test_the_receipt_note_shows_in_the_form_and_survives_a_save`): failed before the change
  (the field still «Παλιά σημείωση»), passes now: the field shows the note, a save of another field keeps it. Whole
  suite green (except `BackupTest`, which fails only in a worktree because of the database name).
- Browser (`e2e/tests/protocol-form.spec.js`, «a receipt by e-mail is noted in Παρατηρήσεις at once, and a save keeps
  it (R1x)»): the note in the field, no red dot, the top bar's *Νέο* leaves without a question; after changing *Θέμα*
  and saving, the reopened protocol still has the note. The whole form spec passes.

![The note in Παρατηρήσεις right after Αποστολή](img/R1x/r1x-receipt-noted.png)

Manual: `user/printing.md` («Send the receipt by e-mail»): what the note says and when it appears.

## Owner actions

Step 159 in [OWNER-TODO.md](../../OWNER-TODO.md). Receipts sent earlier from an open form and followed by a save on
the same page lost their note; this cannot be recovered from the app (the e-mails themselves were sent).

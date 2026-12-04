# R7b — Παραλήπτης is the user who registers; «Αποστολή» of the receipt sends what the form shows

Date: 2026-12-04 14:40 (Greek time). Asked by the owner, 2026-12-04: «when handling a protocol, whether new or from the
emails, fill the Παραλήπτης field with the full name of the user who opened the protocol or the email» and «clicking
Αποστολή at Απόδειξη παραλαβής με email should take into account all current form fields, not the ones that have already
been saved … ask the user whether they want to Save (if there are any changes to the form) and then send the email
receipt».

## What was wrong

1. *Παραλήπτης* was filled in with the user's full name only when registering from the inbox or from an e-mail file
   dropped on *Νέο*. A protocol typed in on *Νέο* (or made with *Αντιγραφή ως νέο*) started with it empty.
2. On a saved protocol, *Αποστολή* in *Απόδειξη παραλαβής με email* made the receipt from the protocol as saved. A
   subject or a receiver typed but not saved yet did not reach the e-mail, and nothing said so.

## What changed

1. A new protocol and a copy start with *Παραλήπτης* = the full name of the signed-in user (only for who may fill in
   *Εισερχόμενο*); the user can change it. A saved protocol keeps its own receiver. The inbox and the `.eml` drop already
   did this and are unchanged.
2. *Αποστολή* with changes not saved now opens the same window as leaving the page, worded for the receipt: it lists
   what changed and offers *Αποθήκευση και αποστολή* or *Ακύρωση* (no *Χωρίς αποθήκευση*). *Αποθήκευση και αποστολή*
   saves the form and then sends the receipt with the saved values; the page reloads with *Οι αλλαγές αποθηκεύτηκαν.*
   and *Στάλθηκε η απόδειξη: …*. A wrong address is refused before anything is saved; a save refused by the form's rules
   sends nothing and shows the errors at their fields. With no changes (or for a user who cannot save the form),
   *Αποστολή* sends at once, as before.

Code: `ProtocolForm::mount()` (the receiver), `ProtocolForm::saveAndSendReceipt()` and `persist()` (the save, shared
with `save()`), `resources/modern/unsaved.js` (`sendReceipt()`, the dialog's `mode`), `protocol-form.blade.php`.

Review (Codex on #272): the edit time limit's old rule locks *Γενικά* of a protocol that has both an incoming and an
outgoing part once the first window has passed; a receiver alone counted as an incoming part, so every outgoing protocol
would have been locked that way. A receiver alone no longer counts (`ProtocolAccess::hasIncoming()`).

## How it was verified

- PHPUnit `ReceiverAndReceiptSendTest` (8): the receiver of a new protocol and of a copy, an existing one kept; the
  receipt after the save carries the new subject and receiver, not the old; a wrong address saves nothing; a refused save
  sends nothing; the automatic receiver keeps an outgoing protocol's *Γενικά* editable in the second edit window; a writer who may not change the protocol cannot save it through the receipt. `ProtocolFormTest`'s
  check of the incoming fields' errors now empties the receiver first. The whole suite passes.
- Browser (`e2e/tests/receipt-email.spec.js`, R7b): the new form shows the user's name in *Παραλήπτης*; a saved protocol,
  the subject changed, *Αποστολή*: the window lists the change and offers *Αποθήκευση και αποστολή*; after it, the
  notice says both and the e-mail in Mailpit has the new subject and the receiver. The form's other browser tests pass.

| | |
|---|---|
| ![Παραλήπτης filled in](img/R7b/r7b-receiver.png) | ![The question](img/R7b/r7b-save-and-send.png) |
| ![Saved and sent](img/R7b/r7b-saved-and-sent.png) | |

Manual: `user/register-a-protocol.md` (the receiver starts with your name), `user/printing.md` (*Αποστολή* with
changes not saved). Pictures unchanged.

## Owner actions

Step 176 in [OWNER-TODO.md](../../OWNER-TODO.md).

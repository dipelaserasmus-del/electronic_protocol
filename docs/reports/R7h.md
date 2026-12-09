# R7h — The words of the dialog for an e-mail dropped on the list

Date: 2026-12-09 09:20 (Greek time). Asked by the owner, 2026-12-09: the dialog «Νέο πρωτόκολλο από email» (R7f) with the owner's
own wording.

## What was asked

The owner gave new text for the question and the note in the dialog that opens when an `.eml` is dropped on the
protocol list. The title and the buttons stay as they were.

| | Before | Now |
|---|---|---|
| Question | *Να γίνει νέο πρωτόκολλο από αυτό το email;* | *Να δημιουργηθεί νέο πρωτόκολλο με βάση αυτό το email;* |
| Note | *Θα ανοίξει η φόρμα «Νέο» συμπληρωμένη από το email, με το email και τα συνημμένα του στα Συνημμένα. Τίποτα δεν αποθηκεύεται μέχρι να πατήσετε Αποθήκευση.* | *Θα ανοίξει η φόρμα «Νέο» προσυμπληρωμένη με στοιχεία από το email και θα περιλαμβάνει ως συνημμένο το παρόν email και ξεχωριστά τα συνημμένα του που αυτό περιέχει. Τίποτα δεν αποθηκεύεται μέχρι να πατήσετε Αποθήκευση.* |

## What changed

- `resources/views/livewire/list-email-drop.blade.php`: the two texts. Nothing else (behaviour as R7f).
- `e2e/tests/list-email-drop.spec.js`: the browser test checks the new question.
- Manual: `user/register-from-email.md` (the question quoted), picture `user-list-email-drop.png` retaken.

## How it was verified

- Browser: `EVIDENCE=R7h ./dev.sh e2e list-email-drop.spec.js`, 4 passed;
  [the dialog with the new text](img/R7h/list-email-dialog.png).
- The manual's picture: `MANUAL=1 ./dev.sh e2e manual-screens.spec.js -g "an e-mail dropped on the list"`, looked at.

## Owner actions

- Step 215 in [OWNER-TODO.md](../../OWNER-TODO.md): drop an e-mail on the list and read the dialog.

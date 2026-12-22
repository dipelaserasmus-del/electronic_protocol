# R6zb — Users taken out of a folder can be taken out of its existing protocols too

Date: 2026-12-22 19:54 · asked by the owner on 2026-12-22.

## What was wrong

On *Φάκελοι και διατήρηση* (`/keep`), a folder's users for *Διεκπεραίωση* and *Ενημέρωση* could be applied to the
protocols already in the folder (R6i, R6za), but only to add users. A user taken out of the folder, or a folder cleared of
all its users, changed nothing in the existing protocols: each had to be edited by hand.

## What changed

- **After *Αποθήκευση*:** when users were taken out of the folder and they are assigned in its protocols, the form stays open
  with a box that offers to remove them there, those users already ticked and the number of protocols shown.
- **Later:** the button *Αφαίρεση χρηστών από τα υπάρχοντα πρωτόκολλα…* in the folder's form opens the same box with nobody
  ticked. It lists every user assigned in the folder's protocols who is not in its settings, so it also works for folders
  changed before this version.
- **Completed protocols are left alone**, whichever years are chosen, unless *Και όσα έχουν διεκπεραιωθεί* is ticked. One
  completed by someone else while the removal runs is left alone too.
- The box warns that assignments made by hand to the ticked users go too (the application does not record where an
  assignment came from) and says how many protocols will have nobody.
- A user moved from *Διεκπεραίωση* to *Ενημέρωση* stays for *Ενημέρωση*. One user replaced with another: both questions are
  asked, and the form closes after the second.
- No e-mails; each removal is in the audit log. Administrators only. Years being locked are not touched.

Different from the mock-up: the other users in the list are marked *δεν είναι στις ρυθμίσεις του φακέλου* instead of «δεν
είναι πια στον φάκελο», because someone assigned only by hand may never have been in the folder's settings.

Code: `FolderCatalog::removalPlan()` / `removeFromExisting()`, `FolderAdmin` (`removeOpen` and the properties after it).

## How it was verified

- PHPUnit `FolderAdminTest`, four new tests: the save that removes a user (counts per choice, completed ones kept, other
  folders and users untouched, no e-mail, audit log) and the button later; *Όχι τώρα*; one user for another and
  *Διεκπεραίωση* to *Ενημέρωση*; users still in the settings, a protocol completed meanwhile, administrators only.
- Browser `e2e/tests/folders.spec.js`: [after the save](img/R6zb/r6zb-after-save.png),
  [with the completed ones](img/R6zb/r6zb-with-completed.png), then the two protocols opened: the open one no longer has the
  user, the completed one does.

Manual: *Folders and retention* (administrator), both editions: a new section.

## Owner actions

Step 304 in [OWNER-TODO](../../OWNER-TODO.md).

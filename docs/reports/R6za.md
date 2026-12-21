# R6za — After saving a folder's new users, the question «apply to the existing protocols?» is asked at once

Date: 2026-12-21 18:59 · asked by the owner on 2026-12-18.

## What was wrong

On *Φάκελοι και διατήρηση* (`/keep`), *Αποθήκευση* closed the folder's form. The button *Εφαρμογή και στα N υπάρχοντα
πρωτόκολλα του φακέλου…* is inside that form and works only on saved users, so an administrator who had just chosen
users for *Διεκπεραίωση* or *Ενημέρωση* lost the chance to apply them to the folder's protocols: they had to find the
folder and open it again.

## What changed

- `FolderAdmin::save()`: when an existing folder's users (Διεκπεραίωση / Ενημέρωση) changed, it still has some, and the
  folder has protocols, the form stays open with the box already open (choice *Όσα δεν έχουν διεκπεραιωθεί*, the counts
  as before) and a green line *Ο φάκελος αποθηκεύτηκε. … θέλετε να εφαρμοστούν και στα N υπάρχοντα πρωτόκολλα του
  φακέλου;*. *Εφαρμογή σε N* applies (no e-mails, as R6i) and closes the form; *Όχι τώρα* closes it without applying.
- Any other save (a new folder, only the description changed, users removed, a folder without protocols) closes the form
  as before. The button in the form (R6i) stays for later.

Guide: [FOLDERS.md](../FOLDERS.md) is generated from the folder list and describes the codes only; the page's behaviour is
in the manual and here.

## How it was verified

- PHPUnit `FolderAdminTest::test_a_save_that_changes_the_users_offers_the_existing_protocols`: the box after the save,
  *Εφαρμογή* (protocols assigned, no e-mail, form closed), *Όχι τώρα* (nothing applied, form closed), and the saves that
  still close at once. `FolderAdminTest`, `FolderRulesTest`: 26 tests green.
- Browser `e2e/tests/folders.spec.js` (R6i's test, now through the new flow, then the old button again): 4 passed;
  [screenshot](img/R6za/r6za-after-save.png).

Manual: *Folders and retention* (administrator), both editions: the steps of «apply to existing protocols».

## Owner actions

Step 283 in [OWNER-TODO](../../OWNER-TODO.md).

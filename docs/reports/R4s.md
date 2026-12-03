# R4s — A writer finds the file they removed in the trash

Date: 2026-12-03 12:16 (Greek time). Asked by the owner: «when a Συγγραφέας removes an attachment from an existing
protocol, the message tells the user that the attachment is moved to the trash, but the same user cannot see it in the
trash; the admin can see it normally».

## What was wrong

Since R4b the trash's *Συνημμένα* tab was for administrators only; R4h opened the trash to writers and assigners, but
only its *Πρωτόκολλα* tab. So a writer who removed a file read *Το «…» μεταφέρθηκε στον κάδο.*, opened *Κάδος*, and
found nothing there: only an administrator could see or bring back the file.

## What changed

- **The trash's *Συνημμένα* for writers and assigners**, with **only the files they removed themselves**
  (`Trash::visibleTo()`, by `deleted_by`). The blue note says *Εμφανίζονται μόνο όσα διαγράψατε εσείς.*
- **Επαναφορά** for those files, while the user may still edit the protocol (the same rule as removing a file:
  `ProtocolAccess::canSave` and the `update` gate, `Trash::mayRestore()`); otherwise the file is shown without the
  button and an administrator restores it.
- **Download** from the trash: whoever sees the file there (`Trash::maySee()`); before: administrators only.
- **Unchanged:** *Οριστική διαγραφή* and *Άδειασμα κάδου* stay with administrators; readers have no trash; other
  writers never see a file someone else removed.
- The form's message after removing a file has a link **Άνοιγμα κάδου** to `/trash?tab=files`.

## How it was verified

- PHPUnit: new `TrashTest::test_writers_see_and_restore_the_files_they_deleted` (notice link; own file seen, another's
  not; download own / refused for another's; purge and purge-all refused; restore own; after the right to edit is gone,
  seen without *Επαναφορά* and restore refused; assigner sees none of a writer's; admin sees all). The writer lines of
  `test_trash_page_for_administrators` and `ProtocolTrashTest` now assert the new rule (the tab is shown, another
  user's file is not). Full suite: 944 passed; the one failure, `BackupTest`, is because it ran on a test database
  with another name (a separate worktree), as in R6n.
- Browser (`e2e/tests/trash.spec.js`, «a writer finds the file they deleted in the trash and restores it (R4s)»): as
  *Συγγραφέας*, save a protocol with a PDF, remove it, the message's *Άνοιγμα κάδου* opens *Συνημμένα*, the file is
  there without *Οριστική διαγραφή*, *Επαναφορά* puts it back on the protocol.

![The message after removing a file](img/R4s/r4s-notice.png)
![A writer's trash, tab Συνημμένα](img/R4s/r4s-writer-trash.png)

Manual: user [trash](../manual/user/trash.md) (who sees what; «Restore a removed file» rewritten; new picture
`user-trash-files.png`, `user-trash.png` retaken: the tab now shows), user [attachments](../manual/user/attachments.md)
(remove a file), admin [trash](../manual/admin/trash.md) (what writers see).

## Owner actions

- Try step 155 in [OWNER-TODO.md](../../OWNER-TODO.md).

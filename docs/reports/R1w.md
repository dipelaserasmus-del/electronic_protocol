# R1w — A folder only for a new completion; the Διεκπεραιώθηκε button without a folder

Date: 2026-12-02 18:50. Asked by the owner (2026-12-02), answering question 7 (b, c) of OWNER-TODO: «i choose the alternatives for
both».

## What was asked

- (b) R1t required a folder whenever a protocol with a *Διεκπεραιώθηκε την* date was saved, so an old protocol
  completed without a folder could not be saved, even for a typo, until it got one. The owner chose the alternative:
  the rule applies only when the date is entered or changed.
- (c) The *Διεκπεραιώθηκε* button (for assignees who cannot edit the protocol, so cannot choose a folder) refused a
  protocol without a folder. The owner chose the alternative: the button records the date anyway; the protocol stays
  flagged ⚠ in the list until someone sets its folder.

## What changed

- **A folder only for a new or changed done date.** `ProtocolWriter::doneNeedsFolder(folder, doneDate, stored, head)`:
  a done date needs a folder only when it differs from the saved one (every date of a new protocol does). An older
  protocol completed without a folder saves as it is; changing its date asks for the folder, as for a new completion.
- **Only for someone who can choose the folder** (`head`, the *Γενικά* section). A user who can set the date but not
  the folder is not blocked, as with the button (c). Of the two R1t messages, the one telling such a user to ask
  someone else (`DONE_NEEDS_FOLDER_LOCKED`) is gone.
- **The *Διεκπεραιώθηκε* button** (`markDone()`) no longer refuses a protocol without a folder.
- **The note under *Διεκπεραιώθηκε την*** («Χρειάζεται φάκελος…») follows the same rule. It also shows at once now. The
  field used `wire:model.change`, which in this Livewire version keeps the change in the browser until the next
  request, so the note waited for some other field to be sent. Now `wire:model.live.change`. This was found by the new
  browser test.
- Where: `ProtocolWriter` (`doneNeedsFolder()`, `validate()`, `markDone()`), `ProtocolForm` (`$storedDoneDate`,
  locked), `protocol-form.blade.php`. Guide: [PROTOCOLS.md](../PROTOCOLS.md); manual:
  [registering a protocol](../manual/user/register-a-protocol.md) (text only).

## How it was verified

- PHPUnit `FolderOnSaveTest`: an old completed protocol without a folder saves (form and writer), while a changed date
  asks for the folder; adding a date to a protocol without a folder still asks; the button marks a protocol done
  without a folder; `doneNeedsFolder()` for a user without `head`, with a folder, with an unchanged date. The R1t
  test that expected the button to refuse now expects it to work (the owner's choice). Full suite: 882 green (run from a
  worktree with its own database; `BackupTest` fails there only on the database's name, as known).
- Browser: `folder-on-save.spec.js` new test (a completed protocol saved without a folder, then a changed date asks
  for one); with `protocol-form`, `assignments`, `checks` and `protocol-list`: 49 passed. One list test (R2m) failed
  once under load and passed alone.

- Asked alongside (owner, 2026-12-02): is a regular user's change of folder audited? Yes, and now a test says so.
  `AuditLogTest::test_a_writer_changing_the_folder_in_the_form_is_recorded`: a writer changes *Φάκελος* in the form, and
  *Ιστορικό ενεργειών* gets an «updated» entry for the protocol (`fakelos` old → new, with the writer and the time).
  Each file moved to the new folder gets an entry of its own (`savedPath` old → new).

Screenshot (`EVIDENCE=R1w`): an older completed protocol saved again without a folder:
![](img/R1w/r1w-old-completed-saved.png)

## Owner actions

- Try it: OWNER-TODO step 153. Question 7 is closed (*Already decided*).

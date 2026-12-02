# R1t — The folder on save: asked for on a new protocol, required once it is handled

Date: 2026-12-02 11:51. Asked by the owner (2026-12-02).

## What was asked

1. When a new protocol is saved and no folder has been set, show the folder suggestion and a warning under *Φάκελος*.
   The user may decide to leave the folder unset, but normally a protocol has one.
2. A pending protocol does not need a folder yet.
3. When *Διεκπεραιώθηκε την* has a date, a folder is mandatory: the protocol cannot be saved without one, and a note
   says why.
4. (Added while the work was under way) the folder suggestion in the new protocol screen should follow *Θέμα* whenever
   it changes, while no folder has been chosen.

Before: the form saved a protocol without a folder at once (it went straight into `storage/app/arxeio/`, no
subfolder); *Διεκπεραιώθηκε την* could be set on a protocol without a folder; the suggestion changed only when the
user left *Θέμα*.

## What changed

- **New protocol, no folder:** the first *Αποθήκευση* saves nothing. A yellow note appears under *Φάκελος*, next to
  the suggestion (*Δεν ορίσατε φάκελο.* … *δείτε την πρόταση παραπάνω*), and the page scrolls to it. The user chooses a
  folder (the note goes) and saves, or presses *Καταχώριση χωρίς φάκελο* to keep the protocol on hold without one. The
  question comes only after every other check has passed; if other fields are wrong, the note appears with their
  errors, so the user is not asked twice.
- **Pending protocols are not asked:** the word «εκκρεμότητα» in the subject (any case or accents, as the checks and
  the search read it) or the «ΕΛΕΥΘΕΡΟ» placeholder.
- **Handled means filed:** a protocol with *Διεκπεραιώθηκε την* is never saved without a folder. This holds for a new
  protocol, an edit (also an old protocol handled without a folder, at its next save) and the *Διεκπεραιώθηκε* button.
  The reason shows under *Φάκελος*, and a short note under the date. The note under the date also shows before
  saving, as soon as a date is typed with no folder. Someone who may not change the folder is told to ask the person
  who registered the protocol or an administrator. *Καταχώριση χωρίς φάκελο* does not get around this rule.
- **The suggestion follows Θέμα:** in a new protocol, *Θέμα* is sent to the server 0.6 s after the user stops typing
  (before: only when the field was left), so *💡 Πρόταση* changes while they type. Saved protocols keep sending it when
  the field is left.
- Where: `ProtocolWriter::validate()` / `markDone()` (the rule), `ProtocolWriter::asksForFolder()` and
  `create(…, askFolder: true)` → `FolderNotChosen` (the question, only from the form; the inbox already refuses an
  e-mail without a folder, R5s), `ProtocolForm` (`$noFolderWarned`, `save($then, $withoutFolder)`), the form's view,
  `x-form.text live="typing"`, `showFormError()` (scrolls to a `data-refused` warning too). Guides:
  [PROTOCOLS.md](../PROTOCOLS.md), [FOLDER-SUGGESTIONS.md](../FOLDER-SUGGESTIONS.md); manual:
  [registering a protocol](../manual/user/register-a-protocol.md) (text only: the form looks the same until a save is
  refused, so its pictures still hold).

## How it was verified

- PHPUnit `tests/Feature/FolderOnSaveTest.php` (9 tests): asked once and kept without a folder on request; a folder
  chosen after the warning; pending and placeholder subjects not asked; other errors together with the warning; a
  handled new protocol refused (also with «without a folder»), then saved with a folder; an edit and the writer refuse a
  done date without a folder (the locked-folder message for the others); the *Διεκπεραιώθηκε* button refuses; other
  callers of `create()` are not asked; *Θέμα* sent as typed in a new protocol, on leaving the field in a saved one.
- Existing tests that saved a new or handled protocol without a folder by chance now set one (they test other things);
  FS03's check of how *Θέμα* is sent now expects the typing mode. Full suite: 875 tests green.
- Browser: `e2e/tests/folder-on-save.spec.js` (2 tests) and the whole e2e suite: 9 specs that saved a new protocol without a folder by chance now choose one, or (checks A09, list R2n, search R3a, the .eml test) keep it without one on purpose through the helper's `withoutFolder` (the new button); all 9 rerun green, the rest of the suite (172) passed. The «ΕΛΕΥΘΕΡΟ» replacement asks about the folder before its own confirmation (the question comes after validation, the placeholder check at numbering): its test now chooses a folder. A duplicated error line under *Διεκπεραιώθηκε την* (the date component already shows it) removed.

Screenshots (`EVIDENCE=R1t`):

- The warning under *Φάκελος* with the suggestion and *Καταχώριση χωρίς φάκελο*:
  ![](img/R1t/r1t-no-folder-warning.png)
- A handled protocol without a folder, refused, with the reason:
  ![](img/R1t/r1t-done-needs-folder.png)

## Review (Codex on #222)

Three findings, all real, each fixed with a test in `FolderOnSaveTest`:

- *Καταχώριση χωρίς φάκελο* did not wait for a file still uploading (the *Αποθήκευση* button does): it could save
  without that file. It now waits the same way.
- With *Γενικά* collapsed, the warning stayed hidden and saving seemed to do nothing: the section now opens with the
  warning, as it does for an error.
- *Αποθήκευση* in the «changes not saved» dialog goes on to the link the user chose; after the folder question it went
  to the protocol instead. The destination is now kept for the answer (`$thenAfterFolder`).

## Owner actions

- Try it: OWNER-TODO step 146.
- Question 7 in OWNER-TODO: three choices made here (pending and placeholder subjects not asked; the rule also on
  saving an existing protocol; the *Διεκπεραιώθηκε* button refuses too). Say if any should be different.

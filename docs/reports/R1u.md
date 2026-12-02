# R1u — The folder question only with attachments; no new protocol without a subject

Date: 2026-12-02 13:14. Asked by the owner (2026-12-02), after trying R1t.

## What was asked

1. Subjects with «εκκρεμότητα» or «ΕΛΕΥΘΕΡΟ» should get no folder warning, but not because of their text: because
   such protocols have no attachments and no *Διεκπεραιώθηκε την* date.
2. No new protocol may be saved unless at least *Θέμα* is filled in: «the bare minimum».
3. The folder suggestion following *Θέμα* as it is typed (R1t) did not seem to work: check it.

## What changed

- **The folder question depends on attachments, not on the subject.** A new protocol saved without a folder is asked
  about only when it has attachments: new files, or an ΑΔΑ (Διαύγεια, no file), which the form also lists as an
  attachment. Without attachments and without *Διεκπεραιώθηκε την* it is saved at once, whatever its subject. The
  subject exemption of R1t («εκκρεμότητα», «ΕΛΕΥΘΕΡΟ») is gone: a pending subject with a file is asked like any other.
  The warning's text now says why: *Το πρωτόκολλο έχει συνημμένα: κανονικά καταχωρίζεται σε φάκελο…*. The rule for
  *Διεκπεραιώθηκε την* (a folder is a must) is unchanged.
- **A subject, always.** `ProtocolWriter` refuses a new protocol with an empty *Θέμα* from every screen and with any
  settings: *Συμπληρώστε το θέμα: χωρίς θέμα δεν καταχωρίζεται νέο πρωτόκολλο. Για να κρατήσετε αριθμό, γράψτε
  «ΕΛΕΥΘΕΡΟ».* An empty subject still takes the first new file's name, as before (R1c), and an e-mail in the inbox
  still takes its attachment's name. *Επιτρέπεται πρωτόκολλο χωρίς θέμα* (`allowEmptyProtocol`) used to allow a new,
  completely empty protocol (a reserved number). It now applies only when a protocol already registered without a
  subject is saved again; its help text, [SETTINGS.md](../SETTINGS.md) and the administrator's manual say so.
- **The suggestion while typing (3) works; nothing changed.** It was checked in a real browser on the dev stack, in
  Chromium and in WebKit (Safari's engine), typing at normal speed without leaving *Θέμα*. The subject reached the
  server 0.6 s after the last key, and the suggestion appeared about 0.2 s later, with the cursor still in the field.
  Likely reasons it did not show for the owner: a form page opened before the update (it keeps the old behaviour until
  it is reloaded), or a half-typed subject below the minimum confidence (70%), which shows nothing until enough words
  are typed.
- Where: `ProtocolWriter::asksForFolder(folder, hasAttachments, doneDate)` and `addsAttachments()`, `SUBJECT_REQUIRED`
  in `validate()`; `ProtocolForm::asksForFolder()` (uploads or ΑΔΑ); the warning's text; `SettingsCatalog`
  (`allowEmptyProtocol`). Guides: [PROTOCOLS.md](../PROTOCOLS.md), [SETTINGS.md](../SETTINGS.md); manual:
  [registering a protocol](../manual/user/register-a-protocol.md), [settings](../manual/admin/settings.md) (text only).

## How it was verified

- PHPUnit `FolderOnSaveTest` (15 tests): the R1t tests that expect the warning now attach a file; new ones: without
  attachments nothing is asked whatever the subject, and a pending subject with a file is asked; an ΑΔΑ counts as an
  attachment; a new protocol needs a subject with every combination of the two settings, a file's name still fills an
  empty subject, and the writer refuses for every caller; a saved protocol without a subject keeps the old rules.
  `ProtocolWriterTest`: the test that expected an empty new protocol to be accepted with `allowEmptyProtocol` on now
  expects the refusal (the owner's new rule). Full suite: 881 tests green.
- Browser: `folder-on-save.spec.js` (3 tests: the warning with a file, a protocol without a file saved at once, the
  subject required); specs that had kept a protocol without a folder on purpose (checks A09, list R2n, search R3a) no
  longer meet the question (no files) and save as before. Whole suite: 184 passed, 22 skipped (as usual).
- The typing check (3): a temporary spec in Chromium and WebKit, not committed (its timings are above).

Screenshots (`EVIDENCE=R1u`):

- The warning, now for a protocol with a file: ![](img/R1u/r1u-no-folder-warning.png)
- No new protocol without a subject: ![](img/R1u/r1u-subject-required.png)
- A handled protocol without a folder, refused (unchanged): ![](img/R1u/r1u-done-needs-folder.png)

## Owner actions

- Try it: OWNER-TODO step 147. Step 146 (R1t) is changed by it.
- If the suggestion still does not follow *Θέμα* for you: reload the form page (or open *Νέο* again), then type a
  subject you have registered before. If it still does not appear, tell me which copy (8081, your Mac) and the
  browser.
- Question 7 in OWNER-TODO is updated: its point (a) was answered by this task; a new point is the setting
  *Επιτρέπεται πρωτόκολλο χωρίς θέμα*.

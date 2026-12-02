# R1v — The setting «Επιτρέπεται πρωτόκολλο χωρίς θέμα» removed

Date: 2026-12-02 14:35. Asked by the owner (2026-12-02), answering question 7 (d, e) of OWNER-TODO: «ΑΔΑ counts;
remove the allowEmptyProtocol setting».

## What was asked

1. (d) An ΑΔΑ (Διαύγεια, no file) counts as an attachment for the folder question: **kept as R1u made it**, nothing to
   change.
2. (e) Remove *Ρυθμίσεις → Καταχώριση → Επιτρέπεται πρωτόκολλο χωρίς θέμα* (`allowEmptyProtocol`). Since R1u it no
   longer allowed a new protocol without a subject; it only let a protocol already registered without one be saved
   again without one.

## What changed

- **The setting is gone** from *Ρυθμίσεις → Καταχώριση* (now: *Έλεγχοι-περιορισμοί καταχώρισης*, *Σχετικοί αριθμοί και
  στα δύο πρωτόκολλα* and the two suggestion settings). A migration deletes its row from the `configs` table
  (`2026_12_02_000001_remove_allow_empty_protocol`); a fresh installation no longer creates it.
- **A new protocol** always needs *Θέμα*, as since R1u (to reserve a number: the subject «ΕΛΕΥΘΕΡΟ»).
- **A protocol saved earlier without a subject**: while *Έλεγχοι-περιορισμοί καταχώρισης* are on, its next save asks
  for a subject (*Συμπληρώστε το θέμα.*), as it did with the setting off, which was its default. With the checks off it
  saves as before.
- Unchanged: a protocol without a subject can still be completed by every writer and assigner who can see it.
- Where: `ProtocolWriter::validate()` (the `allowEmptyProtocol` branch removed), `SettingsCatalog`, `DatabaseSeeder`,
  the migration. Guides: [SETTINGS.md](../SETTINGS.md), [PROTOCOLS.md](../PROTOCOLS.md); manual:
  [settings](../manual/admin/settings.md) (its row removed; its picture shows another section, so no new screenshot).

## How it was verified

- PHPUnit: `FolderOnSaveTest` — the setting is not in the catalogue; a saved protocol without a subject is refused
  with the checks on and saved with them off; the migration deletes the row (twice is harmless) and `down()` puts it
  back, off. `ProtocolWriterTest` — a new empty protocol is refused with the checks on and off. Full suite: 881 green
  (run from a worktree with its own database; `BackupTest` fails there only on the database's name in the file name,
  as known).
- Browser: `settings.spec.js` (the *Καταχώριση* section lists exactly its four settings), `folder-on-save.spec.js`,
  `protocol-form.spec.js`: 29 passed.

Screenshot (`EVIDENCE=R1v`): *Καταχώριση* without the setting: ![](img/R1v/r1v-registration.png)

## Owner actions

- Try it: OWNER-TODO step 150.
- Your real copy (8081): `./dev.sh real artisan migrate --force` removes the row (it is also part of the move).
- Question 7 (d, e) moves to *Already decided*; (b) and (c) are still open.

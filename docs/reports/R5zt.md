# R5zt — Σχετικοί αριθμοί and roomier forms in Εισερχόμενα

Date: 2026-12-22 11:22. Asked by the owner, 2026-12-22.

## What was missing
An e-mail's form had no *Σχετικοί αριθμοί*: they were added after registering, in the protocol. Fields that seldom change
(*Παραλήπτης*, *Τόπος έκδοσης*, *Διατήρηση*) took space in every form.

## What changed
- **Σχετικοί αριθμοί** in each form, as in the protocol form: tags with ✔ (exists, ↗ opens it) or ⚠ (does not exist), a bare
  number is of the year in use, saved with the protocol (and in the other one, when *Σχετικοί αριθμοί και στα δύο
  πρωτόκολλα* is on). There is no list of suggestions while typing, as in the protocol form: the number is checked on Enter.
- ***Επιπλέον πεδία Εισερχόμενων***, at the bottom of the green section: *Σχετικοί αριθμοί*, *Παραλήπτης*, *Τόπος έκδοσης*.
- ***Διατήρηση*** is in *Ανάθεση και απόδειξη παραλαβής*, under *Διεκπεραίωση έως* (for those who do not assign, beside the
  receipt's address). *Λέξεις κλειδιά* take the whole width.
- Both sections open or close **in every e-mail at once** and stay so for the user (closed at first). A closed one says what
  is filled in; a field with an error opens its section in that form only.
- *Καταχωρίστηκε από άλλον* (R5zm) also lists related numbers typed and not saved.

## How it was verified
- `tests/Feature/InboxFoldsTest.php` (6 tests): places and order, per user, tags against the protocols, saved both ways, an
  error in a closed section, one query for the page's numbers. All inbox and related numbers tests pass (112).
- Browser, `e2e/tests/inbox-folds.spec.js` (2 tests) and the inbox and protocol form specs, Chromium; `inbox-beside.spec.js`
  follows the new Tab order. [Open](img/R5zt/r5zt-form.png), [closed](img/R5zt/r5zt-folded.png).

Manual: *Register from e-mail*, both languages (its pictures are retaken with R5zv, which changes the same screen).

## Owner actions
Step **291** in OWNER-TODO.

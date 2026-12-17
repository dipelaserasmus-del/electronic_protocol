# R5zn — A protocol number far above the next one is warned; a number taken meanwhile is refused on save

Date: 2026-12-17 12:21. Asked by the owner, 2026-12-17.

## What was asked

An administrator who types the number (with *Έλεγχοι καταχώρισης* off) can make a mistake that goes unnoticed: 125000
or 22500 instead of 12500, after a copy-paste or a key pressed twice. The form said only *✔ Ελεύθερος*. The mistake
matters more than one wrong number: the next automatic number is the year's highest + 1, so after 125000 every
following protocol would be numbered from 125001, and 112,500 numbers would stay empty.

The owner's decisions (2026-12-17): warn on **any** free number above the next one; also when the number of a saved
protocol is changed; only a warning (no confirmation dialog). And: make sure that *Αποθήκευση* checks once more
whether another user took the number in the meantime.

While looking, one more gap: a number over 999.999 (e.g. 126435500) showed *✔ Ελεύθερος* while typing and was refused
only on save («Ο Αρ. Πρωτοκόλλου είναι έως 999.999.»).

## What changed

- **The form** (`ProtocolForm::checkNumber()`, `protocol-form.blade.php`): a free number above the next one gets the
  new state `ahead`. The field still says *✔ Ελεύθερος*, and under it an amber line with ⚠:
  *Μεγαλύτερος από τον επόμενο (12500): θα μείνουν κενοί οι 12500–124999 (112500 αριθμοί) και η αυτόματη αρίθμηση θα
  συνεχίσει από το 125001. Ελέγξτε ότι γράφτηκε σωστά.* (for one number: *θα μείνει κενός ο 12500*). The field's
  border turns amber instead of green. The save is not blocked.
- The same for a saved protocol whose number is changed. Its own number never warns, also when it is the highest (the
  next number counts it). A free number below the next one (filling a gap) says nothing new.
- Without numbering per year (`yearInUse` off) the next number is the book's, as the save gives it: the latest year's
  highest + 1. A number in an older year does not move it, so it is not warned (`ProtocolNumbering::nextMovedBy()`;
  found by the Codex review of #424: an unchanged protocol of an older year was warned).
- **Over 999.999**: red while typing, with the save's own text (`ProtocolWriter::tooLargeMessage()`, shared).
- **The final check on *Αποθήκευση***: it already existed, for both a new protocol and a saved one's changed number.
  The save takes the numbering lock, looks again whether another protocol has the number, and only then writes; the
  unique index (number, year) is the second safety net. Nothing changed in it. What was missing was a test through
  the form for a saved protocol; now both cases are tested: nothing is saved, the form keeps what was typed, the
  message «Ο Αρ. Πρωτοκόλλου … υπάρχει ήδη για το έτος …» and *✖ Δεσμευμένος από το …* with the link to the other
  protocol.
- Manual: `user/register-a-protocol.md` (English and Greek), the HTML manual rebuilt; no picture changed (the warning
  shows only while a number is typed). Feature guide: [PROTOCOLS.md](../PROTOCOLS.md).

## How it was verified

- PHPUnit (`ProtocolFormTest`): `test_a_number_above_the_next_one_is_warned` (next number: no warning; +1; 125000;
  22500; 126435500 red; a gap below: no warning; saved with the jump), `test_a_saved_protocols_number_changed_above_the_next_one_is_warned`
  (the highest's own number quiet, another year without protocols), `test_without_numbering_per_year_the_next_number_is_the_books`,
  `test_without_numbering_per_year_an_older_years_number_is_not_warned` (fails without the fix),
  `test_a_number_taken_by_another_user_meanwhile_is_refused_on_save` (new and saved). The whole suite on MySQL.
- Browser (`e2e/tests/protocol-form.spec.js`, two tests, `EVIDENCE=R5zn`). The jump is never saved there: it would
  move the shared demo book's numbering for every other test. The race uses a second browser window as another user.

![The amber warning](img/R5zn/r5zn-number-ahead.png)

![Over 999.999](img/R5zn/r5zn-number-too-large.png)

![Taken by another user while the form was open](img/R5zn/r5zn-number-taken-on-save.png)

## Owner actions

- Step **280** in [OWNER-TODO.md](../../OWNER-TODO.md): try a number one key too long.

# R2za — The missing numbers of «Κενά στην αρίθμηση» are links to their «ΚΕΝΟ» rows

Date: 2026-12-21 18:55 · asked by the owner on 2026-12-18 (with screenshots of the band and the «ΚΕΝΟ» rows).

## What was asked

In the list, the yellow band *Κενά στην αρίθμηση* named the missing numbers as plain text. The owner wanted each number
clickable, taking the list to that number as a number typed into *Μετάβαση σε* and ➜ does.

A missing number typed into *Μετάβαση σε* did not do that either: there is no protocol with that number, so the list
went to the nearest protocol with the warning «Ο αριθμός … δεν υπάρχει· εμφανίζεται ο πλησιέστερος».

## What changed

- Each number in the band (a run of numbers: its first, shown as «100–105») is a link. A click calls the same
  `goTo('number', 'N/YYYY')` as *Μετάβαση σε*.
- For a user who sees the gaps (administrators and *Υπεύθυνος Πρωτοκόλλου*, as the band), a number that is one of the
  gaps goes to its green *ΚΕΝΟ* row: the page that holds it, the row in the middle of the screen, framed in yellow for a
  moment (its green stays), the keyboard on its *Καταχώριση με αριθμό …* button. No «nearest» warning.
- The «ΚΕΝΟ» rows exist only in *Όλα* sorted by number (R2c). With another filter, user or sort, the list changes to
  that first and an info message says «Η λίστα άλλαξε σε «Όλα», ταξινομημένη κατά αριθμό, για να φανεί το κενό.».
- Writers do not see the gaps (A11): for them a missing number still goes to the nearest protocol, as before.

Code: `ProtocolList::gapTarget()` (new) before `numberTarget()` in `goTo()`, `list-goto` carries `gap: "year-from"`;
the band's buttons and `data-gap` on the rows in `protocol-list.blade.php`; `app.js` scrolls to `tr.gap-row[data-gap]`;
`.gap-row.goto-flash` in `app.scss`. Guide: [SEARCH-AND-LIST.md](../SEARCH-AND-LIST.md).

## How it was verified

- PHPUnit `tests/Feature/ListGotoTest.php`: `test_a_gap_goes_to_its_row` (the row, its page, no toast, the band's
  buttons), `test_a_gap_switches_the_list_to_show_its_row` (from *Καταχωρίσεις* sorted by date: back to *Όλα* by number,
  the info message). `test_a_missing_number_shows_the_nearest` now runs as a writer, who has no gap rows (the behaviour it
  describes is unchanged for writers). `ListGotoTest`, `NumberGapsTest`, `ProtocolListTest`: 56 tests green.
- Browser `e2e/tests/list-gap-jump.spec.js`: a number left out, then from page 3 a click on it in the band → page 1, the
  row in view, framed, its button focused, no message
  ([screenshot](img/R2za/r2za-notice-click.png)); the number typed into *Μετάβαση σε* from page 2 → the
  same row on page 1, no message ([screenshot](img/R2za/r2za-typed.png)); then the gap is filled again. (The first
  version typed it from *Καταχωρίσεις* page 2; CI's demo database has a single page there, so no pager and no
  *Μετάβαση σε*: the change of filter stays covered by the PHPUnit test above.)
  `list-goto.spec.js`, `protocol-list.spec.js`, `checks.spec.js` pass too (an /inbox scrolling check in
  `protocol-list.spec.js` failed in the sandbox only: this change does not touch the inbox; CI runs it).

Manual: *The list of protocols* (user), both editions: the band's numbers are links; a missing number goes to its row.

## Owner actions

Step 282 in [OWNER-TODO](../../OWNER-TODO.md): click a number in the band.

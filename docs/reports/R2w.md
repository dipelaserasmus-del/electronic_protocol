# R2w: List: one band for missing numbers and the checks

| | |
|---|---|
| Status | ✅ Done |
| Branch | `task/R2w-one-checks-band` |
| Batch | 10 (owner's request, 2026-11-28) |

## What was asked (owner, 2026-11-28)
«I do not see a need to display a second yellow band for the findings, since the basic issues already appear on the
first line. Keep the "105 ευρήματα τις τελευταίες 30 ημέρες" left of the Έλεγχοι hyperlink in small type and remove
the "Φαίνονται στη λίστα σε πράσινες γραμμές «ΚΕΝΟ»" text.»

## What was there
Two yellow bands above the list: *Κενά στην αρίθμηση* (A02, with the link *Έλεγχοι*, A01) and, below it,
*Έλεγχοι: N ευρήματα τις τελευταίες 30 ημέρες. Προβολή* (A01).

## What changed
- **One band** when there are missing numbers: at its right, in small type, *N ευρήματα τις τελευταίες 30 ημέρες*,
  then *Έλεγχοι*. The second band is gone.
- «Φαίνονται στη λίστα σε πράσινες γραμμές «ΚΕΝΟ»» is gone (the rows themselves show it). Kept: the hint when the rows
  are not in view («Επιλέξτε «Όλα», ταξινόμηση κατά αριθμό…») and «(έλεγχος … τελευταίων N μηνών)».
- With **no** missing numbers there is no gaps band, so the findings keep their own band (*Έλεγχοι: N ευρήματα* ·
  *Προβολή*), only then.
- [docs/CHECKS.md](../CHECKS.md) updated.

![One band](img/R2w/r2w-one-band.png)

## How it was verified
PHPUnit: new `IntegrityChecksTest::test_one_band_when_there_are_missing_numbers` (the count inside the gaps band, left
of the link, no second band); `NumberGapsTest` now checks the sentence is gone; the other list tests unchanged.
Browser: `checks.spec.js` (the count found in either band, its link opens *Έλεγχοι*), screenshot above.

## Owner actions
- Step 125 in [OWNER-TODO.md](../../OWNER-TODO.md).

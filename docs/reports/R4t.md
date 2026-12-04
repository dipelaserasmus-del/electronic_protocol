# R4t — The trash opens on the tab that has something

Date: 2026-12-04 08:36 (Greek time). Asked by the owner after trying step 155: «the trash page opens at Πρωτόκολλα rather than
Συνημμένα even if the first section is empty».

## What was wrong

Opened from the menu (no `?tab=`), *Κάδος* always opened on *Πρωτόκολλα* for writers and assigners. Since R4s they
also have *Συνημμένα*, and writers cannot delete protocols (only administrators can), so their *Πρωτόκολλα* is
usually empty while their removed files sit in the other tab.

## What changed

`TrashPage::firstTab()`: without `?tab=`, the usual tab (*Συνημμένα* for administrators, *Πρωτόκολλα* for the others)
unless it is empty and the other one is not; then the other. A tab asked for in the address (the links of the
messages, a reload) is kept as it is.

The owner also asked whether writers can delete their own protocols for good: no. Deleting a protocol is for
administrators only (`ProtocolPolicy::delete`), and so is deleting anything from the trash for good; writers and
assigners can only restore, from the trash, the protocols they registered. Nothing changed there.

## How it was verified

- PHPUnit: `TrashTest::test_the_trash_opens_on_the_tab_that_has_something` (both empty; only files; another writer's
  files do not count; a tab asked for is kept; protocols too; an administrator with only protocols). Trash tests
  green; full suite run.
- Browser: `trash.spec.js` (R4s, R4t): after removing a file, `/trash` as *Συγγραφέας* opens on *Συνημμένα*.

![A writer's trash opening on Συνημμένα](img/R4t/r4t-opens-on-files.png)

Manual: user and admin [trash](../manual/user/trash.md) pages say which tab opens; pictures unchanged.

## Owner actions

- Try step 166 in [OWNER-TODO.md](../../OWNER-TODO.md).

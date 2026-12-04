# R6y — The page shown while the application is closed, in Greek

Date: 2026-12-04 23:54 · Asked by the owner (2026-12-04)

## What was asked

While a restore runs, every user saw Laravel's English page «Be right back.». The owner asked for: «Αυτή τη στιγμή η
εφαρμογή δεν είναι διαθέσιμη. Εκτελούνται εργασίες συντήρησης.»

## What changed

- `resources/views/errors/503.blade.php` now uses the application's own error layout, like the other error pages,
  with no database or session needed. It shows the owner's sentence as its title and «Δοκιμάστε ξανά σε λίγα λεπτά. Ό,τι
  είχε αποθηκευτεί παραμένει αποθηκευμένο.» under it, with the button *Επιστροφή στο Πρωτόκολλο*.
- It is the page of every closed state:
  - a restore from the backups page;
  - `./ops.sh restore`, `import-old` and `export-old`;
  - `php artisan down` during an update.

  A restore from the page also reloads it by itself every 30 seconds, as before.
- The sysops manual's pages that quoted «Be right back», `ops.sh`'s question and OWNER-TODO's step 178 quote the new
  text.

Manual: sysops [backups-and-restore](../manual/sysops/backups-and-restore.md),
[commands](../manual/sysops/commands.md), [ops-sh](../manual/sysops/ops-sh.md),
[back-to-the-old-version](../manual/sysops/back-to-the-old-version.md); no manual pictures (the page had none).

## How it was verified

- PHPUnit `ErrorPagesTest::test_a_closed_application_says_it_is_under_maintenance_in_greek`:
  - after `artisan down --retry=60 --refresh=30`, `/login` and `/home/list` answer 503 with the owner's sentence,
    not «Be right back»;
  - the `Refresh` and `Retry-After` headers are kept;
  - after `up` the page opens again.

  It fails with the old page. `ErrorPagesTest`, `SecurityHeadersTest` and `FullRestoreTest` pass (30 tests).
- In a browser: an app container of this branch (port 8093, its own test database; the demo untouched) put into
  maintenance; the page:

![The page while the application is closed](img/R6y/r6y-maintenance.png)

## Owner actions

- Try the step in [OWNER-TODO](../../OWNER-TODO.md).

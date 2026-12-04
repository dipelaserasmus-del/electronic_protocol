# R6q — Full backups: the database and every file, each file kept once

Date: 2026-12-04 10:52 · Asked by the owner (2026-12-04)

## What was asked

«Evolve this mechanism into a full-fledged backup solution … create and restore a full backup of the system containing
everything.» Then: «remove the old functionality that allows only DB backups and replace it with the mechanism we
discuss here … the ops.sh remains useful so keep it (and improve it if necessary) … do not include the .env file but
include a note of this in the backup page.» Agreed design: a shared file store (each file once, by its content), a
full database dump per backup; later tiered retention (R6r) and restore from the app (R6s); old years to be detached
into a read-only archive warehouse some day (AR01/AR02), which the format already allows for.

This task (R6q) is the first of three: **making, checking and deleting** full backups. Scheduling with tiers is R6r,
restoring from the page is R6s.

## What changed

**For the administrator** (*Διαχείριση → Αντίγραφα ασφαλείας*):

- A new first part, *Πλήρη αντίγραφα*. *Πλήρες αντίγραφο τώρα* asks for a full backup; the `scheduler` container makes
  it within a minute (never in the web page itself: the first one copies every file of every year). The row shows
  *Σε αναμονή*, then *Σε εξέλιξη* with the progress, then *Ολοκληρώθηκε*; the page refreshes itself meanwhile.
- A full backup holds the **whole database and every file** (attachments, trash, stamp, logo), **not `.env`**: a yellow
  note on the page says so and why (passwords, the application's key).
- Each file is kept **once**, however many backups hold it: a new backup adds only the database and the new files
  (*νέα* in the row; the space of all of them under the table). Every backup is still complete on its own.
- A note on the page (owner, 2026-12-04): a backup holds what was registered at the moment the database is copied;
  made while people work, what is registered or changed after that moment is in the next one; for a backup meant for
  a restore (before an update), a time when nobody works. It is not incomplete in itself: every protocol it holds has
  its files (copied before and after the database).
- *Λήψη βάσης* downloads the backup's database; *Έλεγχος* re-reads every file against its fingerprint (SHA-256);
  *Διαγραφή* removes the backup and only the files no other backup needs.
- An e-mail for each full backup (same recipients and the same *Για κάθε αντίγραφο / Μόνο για σφάλματα* as the daily
  one), «ΣΦΑΛΜΑ» on failure or damage, and a red message on every page until *Το είδα*.
- **Removed:** the database-only copies (*Νέο αντίγραφο*, their list, download and delete) and the daily backup's
  setting *Μαζί και ολόκληρη η βάση δεδομένων* (its row is deleted by the migration). The full backup holds both.
  Old `…_back_….sql.gz` files already on the server stay in `storage/app/arxeio/backups` until deleted by hand.
- *Φάκελος για τα αντίγραφα* now serves both kinds; the full backups go in its subfolder `plires`. If that folder is not
  available, a full backup **fails** (and says so) instead of copying every file a second time onto the same disk.

**For the system operator:**

- `php artisan backups:full --now` (one now) and `--list` (the last five; also in `./ops.sh status`).
- `./ops.sh backup` leaves the full backups' store out of its archive (it is a backup already, and large); `./ops.sh
  restore` and `import-old` keep `storage/app/arxeio/backups` as it is (before, restore moved the in-app backups aside
  and import-old deleted them).
- Until R6s, a full backup is restored by hand: its database as before, its files rebuilt from the manifest with a short
  script in the sysops manual (tried on a real backup: every file came back identical).

**Inside** (for developers): `FullBackups`, `FileStore`, `FullBackup` / `full_backups`, `AppVersion`,
`backups:full` (every minute, in the background); layout `plires/antigrafa/<name>/{manifest.json,vasi.sql.gz}` and
`plires/arxeia/<ab>/<sha256>`; the manifest records the app's commit and last migration (for R6s's version check), the
protocol years and each file's year (for AR01). `DatabaseBackup` is now only the dump engine (`dump($target)`), its
temporary files outside `storage/app`. Guide: [BACKUPS.md](../BACKUPS.md).

Plan: R6q, R6r, R6s added to Batch 14; AR01 (detach old years) and AR02 (read-only archive warehouse) recorded for
later with their constraints in BACKLOG.

Manual: admin [backups](../manual/admin/backups.md) (new *Full backups* part, database copies removed),
[settings](../manual/admin/settings.md), [index](../manual/admin/index.md); sysops
[backups-and-restore](../manual/sysops/backups-and-restore.md) (the full backup, restoring it by hand),
[commands](../manual/sysops/commands.md), [troubleshooting](../manual/sysops/troubleshooting.md),
[configuration](../manual/sysops/configuration.md), [daily-operation](../manual/sysops/daily-operation.md),
[install](../manual/sysops/install.md), [moving-from-the-old-version](../manual/sysops/moving-from-the-old-version.md),
[index](../manual/sysops/index.md); pictures `admin-backups`, `admin-settings-backups`.

## How it was verified

- PHPUnit: `FullBackupTest` (12 tests: what goes in and what not, each file once, a changed file as a new version
  while the older backup keeps the old one, delete keeps shared files, a damaged manifest stops the clean-up, the
  check finds damage and tells it, a failure leaves nothing half-written and is told, no fall-back to the same disk,
  one at a time, a run cut off closed, the command and schedule), `BackupTest` rewritten for the dump engine and the
  removed copies, `DailyBackupTest` without the database option, the route snapshot. Whole suite: 1053 tests OK.
- `tests/shell/ops-sh.test.sh`: the store left out of `ops.sh backup`, the in-app backups kept on restore; all checks pass.
- Browser (`EVIDENCE=R6q`), against this branch with its own app and scheduler containers: `backup.spec.js` (asked for
  on the page, made by the scheduler, database downloaded and checked, *Έλεγχος* → *εντάξει*, deleted),
  `daily-backup.spec.js` (the database setting is gone). Screenshots:
  ![The full backups on the page](img/R6q/r6q-backups-page.png)
  ![After Έλεγχος](img/R6q/r6q-checked.png)
  ![The settings section without the database option](img/R6q/r6q-settings.png)
- The manual's restore-by-hand script run on a real full backup of the demo: the rebuilt files matched `storage/app`
  file for file (only `livewire-tmp/`, uploads in flight, is left out on purpose).

## Found by CI and fixed

The browser-test job could not start the demo: *Duplicate entry 'ipiresiasName'* while seeding. Every artisan process
read the office name at start with `Config::getConfigValueOf()`, which **creates** a missing row; the `scheduler`
container runs artisan every minute (one more process with `backups:full`), so a row could appear between the
migrations and the seeder, whose plain insert then failed. The same could stop a fresh installation's
`migrate --seed`. Now `AppServiceProvider` only reads the row, and the seeder writes each setting with
`updateOrInsert` (the seeded value wins over an empty row made meanwhile). `SeederRaceTest` covers both.

## Review findings (automated review) and fixes

1. *A file moved to the trash after the database copy was missing* (real): the database copy still named its old
   place, but the file was copied only at the new one. Now the files are copied before the database copy and the
   changes after it; a path gone meanwhile keeps the content copied before, and a file trashed during the backup is
   also kept under the path it came from (`…moved_to_the_trash_after_the_database_copy…`).
2. *A stored copy damaged without changing its size kept being reused* (real): *Έλεγχος* now removes a damaged copy,
   so the next backup copies the file from the disk again; and a file copied again always replaces the stored copy of
   the same content, repairing it unnoticed (`…damaged_stored_copy_is_replaced_from_the_disk`).
3. *An unreadable file was skipped as if it were gone* (real): only a file that no longer exists is left out; one that
   cannot be read fails the backup and is told (`…unreadable_file_fails_the_backup`).

4. *A backups' folder holding the application's files left every file out* (second review, real): `storage/app` or a
   folder above it is now refused when saved and before each backup (`…cannot_hold_the_applications_files`).
5. *A damaged manifest left its check «running» and blocked the others* (second review, real): manifests are checked
   entry by entry, and a check that cannot finish is recorded as failed and told
   (`…damaged_manifest_fails_the_check_and_the_next_ones_run`).

6. *A wrong size in one manifest made the check delete a good copy shared by other backups* (third review, real): only
   a stored copy whose own content no longer matches its fingerprint is removed
   (`…wrong_size_in_a_manifest_does_not_remove_a_shared_copy`).

7. *Backups that could not be listed made the clean-up remove every stored file* (fourth review, real): the clean-up
   now stops when the backups' folder cannot be listed or fewer manifests are read than the database's good backups
   (`…backups_that_cannot_be_listed_keep_the_store`).

## Owner actions

- Try step 172 in [OWNER-TODO](../../OWNER-TODO.md).
- Keep a copy of `.env` somewhere safe, apart from the backups (`./ops.sh backup` holds it).
- Old database copies (`storage/app/arxeio/backups/*_back_*.sql.gz`) are no longer listed; delete them by hand when
  you no longer need them.

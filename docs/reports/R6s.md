# R6s — Restore a full backup from the backups page

Date: 2026-12-04 15:47 · Asked by the owner (2026-12-04)

## What was asked

«Give the admin the ability to create and restore backups inside the app — if it is safe for the integrity of the
data.» R6q made the full backups and R6r scheduled them; this task restores one, and keeps `./ops.sh` able to do the
same (the conversion for the old version stays in `ops.sh` only, as decided). Coordinated with R6t (cancel a backup,
the scheduler's heartbeat), merged just before: a restore is claimed and cleaned the same way.

## What changed

**On the page** (*Αντίγραφα ασφαλείας*):

- *Επαναφορά* on each good full backup (not one whose *Έλεγχος* found problems, none while another restore waits).
- A red confirmation box: what is lost (everything registered after the backup leaves the application, kept in a
  safety backup), that the application closes for everyone and everyone signs in again. The administrator types
  **their password** and **the backup's date**; *Άκυρο* closes it.
- *Επαναφορές* under the list: *Σε αναμονή* (with *Ακύρωση* until it starts), *Σε εξέλιξη* with its step,
  *Ολοκληρώθηκε*, *Επέστρεψε όπως ήταν*, *Σφάλμα*. A message on every page for the administrators (waiting, done,
  failed) and an e-mail when it ends.

**How it is done** (the scheduler, within a minute, in one process holding the backups' locks):

1. The backup is **checked before anything changes**: every file and the database re-hashed against the manifest, and
   a backup made by a **newer version** of the application refused. A failure here changes nothing.
2. The application is **closed** for everyone (`artisan down`).
3. A **safety backup** of the present state (*πριν από επαναφορά* in the list).
4. The **database** replaced (every table dropped, the backup's loaded), brought to this version (`migrate`); the
   backups' own records and settings put back as they were now (restoring an old backup does not forget the newer
   ones); every session ended.
5. The **files** made to match the backup: each one from the store unless already identical, the ones the backup does
   not have removed, the stamped copies emptied.
6. The application **opened** again.

If anything fails after step 3, the safety backup is put back the same way and the application opens (*Επέστρεψε
όπως ήταν*). If that fails too, the application stays closed and the message names the backup for the system operator.

**For the system operator:** `./ops.sh restore-full` lists the full backups; `./ops.sh restore-full <name>` restores
one the same way, after «yes» (command `backups:restore`); `./ops.sh restore-full --recover <folder>` is the emergency
restore the message gives when even the roll-back failed. The by-hand restore stays in the manual for when the
application does not start at all.

Inside: `FullRestores`, model `FullRestore` / table `full_restores`, `DatabaseBackup::load()`, `FullBackups::makeLocked()`,
`backups:full` does a waiting restore first. Guide: [BACKUPS.md](../BACKUPS.md).

Manual: admin [backups → Restore](../manual/admin/backups.md#restore); sysops
[backups-and-restore](../manual/sysops/backups-and-restore.md), [commands](../manual/sysops/commands.md),
[troubleshooting](../manual/sysops/troubleshooting.md).

## How it was verified

- PHPUnit `FullRestoreTest` (12 tests, on a real database without transactions, since a restore drops and loads
  tables): the database and the files go back, a file the backup did not have is removed, stamped copies emptied, the
  backups' records and settings kept, the safety backup holds the state before, open again, sessions ended, the e-mail;
  only with the password and the date, one at a time, not a damaged-check backup; a damaged backup and one of a newer
  version refused with nothing changed; **a failure in the middle puts the state before back** (this test found a real
  bug while writing: the roll-back first lost this restore's own record); the page (confirm, wrong password, cancel,
  banner, writers refused); the command and a restore cut off. `tests/shell/ops-sh.test.sh`: `restore-full` (list,
  nothing without yes, as `www-data`, `--recover`).
- Browser (`EVIDENCE=R6s`, own app and scheduler containers): a full backup restored from the page through the
  scheduler: the confirmation box with a wrong password refused, then queued, the banner, the application closed and
  reopened, signed in again, *Ολοκληρώθηκε*, the safety backup listed.

## Found while testing, fixed

- *The roll-back first lost this restore's own record* (the restore's test): the backups' records were snapshotted
  again after a failed load, from the old backup's tables. They are now taken once, before anything is loaded.
- *A backup could keep a file's old content* (R6q's quick check, found by the roll-back test): a file is not read again
  when its path, size and modification time match the previous backup; times are whole seconds, so a file rewritten
  with the same size in the very second it was listed looked unchanged, and the safety backup would have held its old
  content. Each manifest now records when its files were listed (`listed_at`, the real clock), and only a file older
  than that is trusted (`FullBackupTest::…not_older_than_the_listing_is_read_again`).
- The restore tests now leave the database clean and seeded for the tests after them.

## Review findings (automated review) and fixes

1. *The roll-back depended on the half-replaced database* (real): a load that died after dropping the tables made the
   roll-back's own steps (the progress line, the version check, the final record) fail before the safety backup was
   loaded. They no longer need any table: the progress line is best-effort, the safety backup's version is not
   checked (it is this version's), the result is recorded if possible and always e-mailed
   (`…load_that_dies_after_dropping_the_tables_is_rolled_back`).
2. *The system operator's restore did not wait for a running daily backup* (real): both ways of restoring now hold the
   daily and the full backups' locks; a restore that cannot start is cancelled, not left for the scheduler to do later
   (`…immediate_restore_waits_for_a_daily_backup`).
3. *«Να με θυμάσαι» still signed people in after a restore* (real): ending the sessions is not enough when the restored
   `remember_token` matches the cookie (even one revoked by a password change after the backup). Every restored
   remember token is now cleared too, as the users page does when it revokes access.
4. *An e-mail registered after the backup stayed blocked in the inbox* (real): the inbox's «already registered» marks
   are in the cache, not in the database, so they survived the restore and kept pointing to a protocol it removed. A
   restore now forgets them all (a generation number in their keys, raised by the restore, per database: the demo and
   the real copy share the cache folder).
5. *The safety backup could hold a damaged copy of a file the restore removes* (real): a file unchanged since an
   earlier backup is reused unread, so a stored copy damaged without changing its size went unnoticed, and the
   restore then deleted the good file. The safety backup is now re-hashed in full before anything is replaced; a
   damaged copy is made again from the file (nobody changes it: the application is closed), and one that cannot be
   made good stops the restore with nothing changed (`…safety_backup_is_checked_and_repaired…`).
6. *No e-mail when the restore and the roll-back both failed* (real): the recipients and the office's name were read
   from the tables the failed load had dropped. They are now read before anything changes
   (`…both_fail_are_e_mailed_and_recovered_by_folder`).
7. *The next backup could keep a wrong version of a restored file* (real): a restored file was given back the backup's
   modification time, older than the safety backup's listing, so the next backup could take it for the safety
   backup's version (same size) without reading it. Its time is now left as the moment of the restore, and the next
   backup reads it (`…next_backup_reads_the_restored_files`).
8. *The command the failure's message gave could not work* (real): when the restore and the roll-back both failed, the
   message said `./ops.sh restore-full <name>`, which looks the backup up in tables that may be gone. There is now an
   emergency restore, `./ops.sh restore-full --recover <folder>` (`backups:restore --recover`). It finds the backup
   by its folder, checks it and loads it without reading the database first, and the message gives that command with
   the safety backup's folder. The test drops every table, makes both loads fail, then runs the given command and
   gets the state before back (`…both_fail_are_e_mailed_and_recovered_by_folder`).

CI's browser run also showed two faults of the browser test, not of the restore: on CI's small data the moment the
application is closed is too short to catch, so the test now waits for the restore to be listed as done (signing in
afresh, with short time limits); and the «Έγινε επαναφορά» banner, shown on every page until «Το είδα», broke the alert
checks of the tests after it, so the test now always closes it at the end.

## Owner actions

- Try step 178 in [OWNER-TODO](../../OWNER-TODO.md) on the demo (not on your real copy).
- Before using it for real: tell the users, choose a time when nobody works.

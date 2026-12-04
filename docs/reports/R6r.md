# R6r — Scheduled full backups, kept by tiers; the year archive; a report on the page

Date: 2026-12-04 12:24 · Asked by the owner (2026-12-04)

## What was asked

After R6q (full backups made on request): scheduled full backups with a **tiered retention** the owner chose
(7 daily, 4 weekly, 12 monthly, one a year **for ever**), at **21:00**; an optional **year archive**; and «a table where
we show the tiered backups that have been successfully taken … mark it with a green checkmark … a simple report» on
`/backups`. On free space the owner first asked for a check of «a few GB», then decided: «just print a summary of all
backups size in the relevant page and let the admins be responsible for keeping up with the free space».

## What changed

**Settings** (*Ρυθμίσεις → Αντίγραφα ασφαλείας*), all off or at the owner's defaults:

- *Προγραμματισμένο πλήρες αντίγραφο* (off) and *Ώρα του πλήρους αντιγράφου* (21:00, an hour after the daily one).
- *Διατήρηση: ημερήσια / εβδομαδιαία / μηνιαία / ετήσια πλήρη αντίγραφα*: empty = 7 days, 4 weeks, 12 months, every
  year for ever.
- *Αρχείο κάθε έτους που κλείνει* (off).

**How it behaves:**

- Every day at 21:00 the `scheduler` asks for a full backup and makes it. If the server was off at that time, one is
  made as soon as it is on again (one is enough: each full backup holds everything). A failure is tried again after half
  an hour, up to three times; e-mail and red message as for any full backup; a yellow message if none was even started
  two hours after its time.
- **Tiers:** the newest backup of each of the last 7 days, 4 weeks, 12 months, and of every year is kept; one backup can
  count for several. The others are deleted after the next scheduled backup, then the stored files no backup needs.
  Periods are counted among those that have a backup, so days the server was off do not push older backups out.
  Backups made with *Πλήρες αντίγραφο τώρα* are never deleted by the tiers.
- **Year archive:** once a protocol year is closed (the year in use has moved past it), one self-contained
  `etos-<year>.zip` with that year's files, the whole database and a manifest of fingerprints, in `plires/etisia/`, made
  after the next good scheduled backup; made once, never deleted by itself (deleting it on the page does not make it
  again). It opens without the application and is what the future archive warehouse will import (AR01).

**On the page** (*Αντίγραφα ασφαλείας*):

- A note whether the scheduled backup is on, and its time.
- **The report**: one row per tier, one mark per day / week / month / year, newest first: green ✓ (a good backup is
  kept; its time and check on hover), red ✗ (over, none kept), yellow ⚠ (its check found problems), ⏳ (not yet), — (before
  it was turned on); a row for the year archives.
- The daily backups' *Πρωτόκολλα* column («3 / 1 / 0») explained by a tooltip on its heading and on each row's numbers
  («3 νέα, 1 με αλλαγές, 0 διαγραμμένα»; owner, 2026-12-04).
  ![The tooltip](img/R6r/r6r-protocols-tooltip.png)
- Each backup's tiers as small labels in its row; *καθυστερημένο* for one made up after the server was off.
- **Αρχεία ετών**: each year archive with its size, *Λήψη*, *Διαγραφή*.
- **Χώρος των αντιγράφων**: how much the full backups, the year archives and the daily backups take, and the total; the
  free space is the administrators' to watch (owner).

**For the system operator:** `./ops.sh status` now shows the real free space of C: on Windows (Ubuntu's own disk only
shows its 1 TB maximum); the sysops manual says how to read it and that Ubuntu's virtual disk does not give space back by
itself (compacting it), and how to open a year archive without the application.

Inside: `ScheduledFullBackups` (due, tiers, prune, report, space, banner), `YearArchives`, model `YearArchive` / table
`year_archives`; `backups:full` runs the schedule first. Guide: [BACKUPS.md](../BACKUPS.md).

Manual: admin [backups](../manual/admin/backups.md) (scheduled backups and what is kept, the report, year archives,
space), [settings](../manual/admin/settings.md); sysops [backups-and-restore](../manual/sysops/backups-and-restore.md),
[daily-operation](../manual/sysops/daily-operation.md) (the real free space of C:); pictures `admin-backups`,
`admin-settings-backups`.

## How it was verified

- PHPUnit `ScheduledFullBackupTest` (10 tests): made at its time and once, not before it was turned on; one made up
  after the server was off; retried after 30 minutes three times; the tiers over two years of daily backups with a gap
  (exactly 7 days, 4 weeks, 12 month-ends, every year-end); after a scheduled backup the others no tier needs are
  deleted and a manual one stays; a closed year's archive with only its files, the database and the manifest, made once,
  not made again after deletion; the year in use decides; the report's ✓ / ✗ / ⏳ / — and the space; the «not made»
  warning; the settings (yearly for ever by default). Whole suite green.
- Browser (`EVIDENCE=R6r`): `backup.spec.js` «scheduled full backups …»: the settings, the report right after turning
  it on (nothing ✗), the space summary.
  ![The settings](img/R6r/r6r-settings.png)
  ![The report and the space on the page](img/R6r/r6r-report.png)

## Review findings (automated review) and fixes

1. *Pruning cleaned the store without the backups' lock* (real): a `backups:full --now` started meanwhile could lose
   files it was writing. Pruning now runs entirely under the lock (`…pruning_waits_for_a_backup_being_written`).
2. *Changing the backup time moved old backups to another period* (real): each scheduled backup now keeps the time it
   was made for (`covered_at`), so a later *Ώρα* no longer turns the 1 January backup into last year's and deletes the
   real year-end one (`…changing_the_time_keeps_each_backups_period`).
3. *A damaged stored copy could go into a year archive for ever* (real): every file is checked against its
   fingerprint first; a damaged one fails the archive, is removed, and the next backup copies it again
   (`…damaged_stored_copy_is_not_put_in_a_year_archive`).

4. *A backup whose check failed could win its period* (second review, real): the tiers choose only among backups
   without a failed check, so the good backup of the day before is not pruned in favour of a damaged one; the damaged
   one stays listed (⚠ in the report) for an administrator to delete (`…damaged_backup_does_not_win_a_tier`).
5. *The space summary forgot full backups in an earlier folder* (second review, real): it adds up every folder that
   still holds full backups, each store once (`…space_counts_every_folder`).

## Owner actions

- Try step 173 in [OWNER-TODO](../../OWNER-TODO.md).
- When you turn it on for real: set *Φάκελος για τα αντίγραφα* to a disk other than C: first (the backups on C: use
  Ubuntu's virtual disk, which does not shrink by itself); look at *Χώρος των αντιγράφων* from time to time.

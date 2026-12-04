# R6t — Cancel a full backup; say when the scheduler is not running

Date: 2026-12-04 14:06. Asked by the owner: «I've started a manual full backup but it stayed in this status for an hour
without any further information. Can you check it out? We also need a way to cancel an ongoing backup as well as an
automatic refresh (unless it's there already) that updates the status of an ongoing backup.»

## What was wrong

- **Why it waited.** Full backups are made by the `scheduler` container (R6p, R6q), not by the web page. The owner's
  local copy of the real data (port 8081) was started before that container existed. *Update* (`git pull`) and the
  migration bring the code but never create a new container, so `ep-real-scheduler` was missing. Nothing picked the
  backup up, and the page kept saying *ξεκινά μέσα σε ένα λεπτό*. The demo (8080) has its scheduler and works.
- **The refresh was already there.** The page reloads itself every 5 seconds while a backup waits, runs or is
  checked (R6q). It had nothing new to show because nothing was running.
- **No way to cancel.** A backup waiting or running could not be stopped. Deleting it was refused while it was busy.

## What changed

- **Ακύρωση** on every busy row (with a confirmation), for administrators (`FullBackups::cancel()`,
  `BackupPage::cancelFull()`):
  - a backup *Σε αναμονή* is cancelled at once. The scheduler starts a row only if it is still waiting, so a backup
    cancelled just as the scheduler reads it is never made;
  - a backup *Σε εξέλιξη* stops at its next step: between files (checked every 5 seconds), after the file copy, after
    the database copy (the copy itself is not interrupted), before the check and before it is finalised. The unfinished
    folder is removed. Meanwhile its row says *Ακύρωση…*;
  - with nothing working on it (the scheduler stopped mid-way), it is closed at once;
  - a check (*Έλεγχος*) waiting or running is cancelled too: the backup stays, not checked;
  - the row says *Ακυρώθηκε* and *από <name>*; it can be deleted. A cancelled backup sends no e-mail and raises no red
    message, and a cancelled scheduled one is not asked for again that day.
- **The scheduler's heartbeat** (`App\Support\SchedulerHeartbeat`): the scheduler writes the time every minute. If it
  hasn't for 3 minutes (or ever), the backups page shows in red *Η υπηρεσία «scheduler» δεν λειτουργεί* with when it
  last ran and what to do, and a waiting row says *δεν ξεκινά: η υπηρεσία «scheduler» δεν λειτουργεί*. The page then
  refreshes every 15 seconds, so the message goes away by itself once the container is started.
- Migration `2026_12_04_000004_add_cancel_to_full_backups` (`cancel_requested_at`, `cancelled_by`; can be run again).
- Guides: [BACKUPS.md](../BACKUPS.md); knowledge base: ARCHITECTURE (the heartbeat), PITFALLS (a new container needs
  `up`, not only `git pull`). Manual: [admin/backups.md](../manual/admin/backups.md) (cancel, the page follows by itself,
  the red message), [sysops/troubleshooting.md](../manual/sysops/troubleshooting.md) (a missing container after an
  update). No manual pictures changed.

## How it was verified

- PHPUnit `tests/Feature/CancelFullBackupTest.php` (7 tests): a waiting backup is cancelled and never made, no e-mail or
  banner, can be deleted, a new one can be asked for; one being made (cancelled during the database copy) stops with no
  backup folder or half-written folder left; with nothing working on it, closed at once, and one cut off while cancelled
  is «cancelled», not «failed»; a check cancelled goes back to «not checked», a late cancel does not stop the next check;
  a cancelled scheduled backup is not asked for again; the page's warning without a heartbeat, gone after a beat, back
  after 4 minutes; the heartbeat is scheduled every minute. Review (Codex, two findings, both confirmed): a check
  cancelled just after the scheduler read it is not run; a cancel while a check reads the database (few files) is not
  recorded as a result; both tests fail without the fix. Found with them: the cancel flag was not cleared after a
  cancelled check (the model in memory had no flag, so the update skipped it); now cleared by query. A third finding
  (confirmed): the demo and the real copy share the cache folder, so the demo's scheduler hid a missing one on the real
  copy, the owner's very case; the heartbeat's key now names the application's database
  (`test_another_applications_scheduler_does_not_count`, fails without the fix). `FullBackupTest`'s «the page stops refreshing» now sets the
  heartbeat first (with no scheduler the page refreshes on purpose). Whole suite: 1092 tests OK.
- Browser, `e2e/tests/backup.spec.js`:
  - *a full backup is cancelled from its row (R6t)*: asked for, *ξεκινά μέσα σε ένα λεπτό*, *Ακύρωση*, the row says
    *Ακυρώθηκε από Διαχειριστής Δοκιμών*, deleted;
  - *the page says when the scheduler is not running (R6t)*: run with the demo's scheduler stopped
    (`docker stop ep-dev-scheduler`), it is skipped while the scheduler runs (CI).

![Waiting, the scheduler running](img/R6t/r6t-waiting.png)

![Cancelled, and by whom](img/R6t/r6t-cancelled.png)

![The scheduler not running: the red message and the waiting row](img/R6t/r6t-scheduler-down.png)

## Owner actions

- **Your real copy (8081): run *Real data: start* once** (VS Code task; or `./dev.sh real up`). It creates the missing
  `ep-real-scheduler`; the backup that has been waiting then starts within a minute (or cancel it first). The same
  after any update that adds a container: *Update* alone does not create it.
- Try-it step 177 in [OWNER-TODO.md](../../OWNER-TODO.md).

# R6x — A full backup that never started: the scheduler releases its old locks when it starts

Date: 2026-12-04 20:24 · Asked by the owner (2026-12-04)

## What was wrong

«The full backups on the demo version do not seem to start.» A full backup asked for at 20:09 stayed *Σε αναμονή*.
The scheduler was running: its log had a line every minute for the daily backup and the heartbeat, but none for
`backups:full`. `schedule:list` said **Has Mutex** next to it.

The scheduler runs `backups:full` «without overlapping», with a lock that lasts up to 12 hours. The containers had been
restarted at about 20:08, while a `backups:full` run was in progress. That run was killed and never released its lock,
so the scheduler skipped the job every minute, silently, and nothing made the backup. The same can happen on any
installation after a restart of the PC or of Docker in the middle of a run.

## What changed

- The `scheduler` container now starts with `php artisan schedule:clear-cache`, then `schedule:work`. Every process
  that held one of those locks ran inside that container and died with it, so releasing them at the start is safe. The
  backups' own locks (one backup or restore at a time) are not touched.
- On the demo, the stale lock was released by hand (`schedule:clear-cache`). The waiting backup started within a
  minute.
- Troubleshooting (sysops): *Σε αναμονή* while the scheduler runs → `docker compose restart scheduler`, and how to see
  the lock (*Has Mutex*). PITFALLS and BACKUPS.md say the same for developers.

Manual: sysops [troubleshooting](../manual/sysops/troubleshooting.md) (a new case); no pictures.

## How it was verified

- PHPUnit `DailyBackupTest::test_the_scheduler_container_releases_the_locks_of_jobs_killed_by_a_restart`. It checks:
  - the `scheduler` service's command releases the locks before `exec … schedule:work`;
  - a `backups:full` lock left by a run that did not finish is gone after that step.

  It fails without the change.
- The command run through the image's entrypoint as `www-data` (it clears, then hands over to the next command);
  `docker compose config` resolves it for the dev stack.
- On the demo: *Has Mutex* before, the backup *Σε εξέλιξη* within a minute after releasing it.

## Owner actions

- The new start command takes effect when the container is created again: run *Demo: start* once (`./dev.sh up`), and
  *Real data: start* once on your real copy (`./dev.sh real up`). *Update* alone does not recreate containers.
- Until then, if a backup stays *Σε αναμονή* while there is no red scheduler message:
  `docker exec ep-real-scheduler php artisan schedule:clear-cache` (real copy) or the same with `ep-dev-scheduler`
  (demo).

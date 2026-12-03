# Αντίγραφα ασφαλείας (backups)

Last update: 2026-12-03 22:10 (R6p: the daily backup, the scheduler container, the page renamed from «Backup»)

Two kinds of backup, on one page (*Διαχείριση → Αντίγραφα ασφαλείας*, `/backups`, administrators):

- **The daily backup** (R6p, owner 2026-12-03; off by default): every day at a chosen time a `.zip` with the protocols
  registered, changed or deleted since the previous one (a CSV of every field), their attached files and, if chosen,
  the whole database; written to the administrator's folder (off the server) or the app's own; the administrators told
  by e-mail every time and in the app on errors; missed days made when the server is on again.
- **Database copies** (B10, R6c): one `.sql.gz` of the whole database, made when an administrator clicks
  *Νέο αντίγραφο*.

Everything (database, files, `.env`) from the command line is `./ops.sh backup` ([OLD-VERSION.md](OLD-VERSION.md),
[sysops manual](manual/sysops/backups-and-restore.md)).

- [For users](#for-users)
- [For developers and AI assistants](#for-developers-and-ai-assistants)

## For users

- The page, the list, the e-mails, the messages: [admin manual, backups](manual/admin/backups.md); the settings:
  [admin manual, settings](manual/admin/settings.md#backups).
- The `scheduler` container, the folder off the PC (`OFFSITE_BACKUP_DIR`), restoring from the archives:
  [sysops manual, backups and restore](manual/sysops/backups-and-restore.md#the-daily-backup-in-the-application);
  when it did not run: [troubleshooting](manual/sysops/troubleshooting.md#the-daily-backup-was-not-made-or-failed).

## For developers and AI assistants

### Where the code is

| What | Where |
|---|---|
| When a backup is due, the runs, retries, retention, the banner | `app/Services/Backups/DailyBackups.php` |
| The archive (which protocols, the CSV, the files, the database, the check) | `app/Services/Backups/DailyArchive.php` |
| The folder: default, the administrator's, its checks | `app/Services/Backups/BackupDestination.php` |
| The e-mail to the administrators | `app/Services/Backups/BackupNotifier.php`, `resources/views/emails/daily-backup.blade.php`; each administrator's choice: `UserPreferences` `backupMail`, ⚙ (`components/page-preferences.blade.php`); the system operator: `BACKUP_NOTIFY_EMAILS` (`config/backups.php`) |
| One row per run | `app/Models/DailyBackup.php`, table `daily_backups` (migration `2026_12_03_000002`) |
| Command | `backups:daily [--now]` (`app/Console/Commands/DailyBackupCommand.php`); scheduled every minute in `routes/console.php` |
| The scheduler | service `scheduler` in `docker-compose.yml` (same image, `user: www-data`, `php artisan schedule:work`); `ep-dev-scheduler` / `ep-real-scheduler` in the dev / real overrides |
| The page `/backups`, download `/downloadDailyBackup/{id}`, «Το είδα» `POST /dailyBackupSeen/{id}` | `app/Livewire/BackupPage.php`, `resources/views/livewire/backup-page.blade.php`, `ConfigController` |
| The banner on every page (administrators) | `resources/views/partials/daily-backup-alert.blade.php` in `layouts/modern.blade.php` |
| Settings (section `backups`) | `SettingsCatalog` (`dailyBackup`, `dailyBackupTime`, `dailyBackupDatabase`, `dailyBackupDir`, `dailyBackupKeepDays`, `dailyBackupNotify`); `SettingsPage::save()` checks the folder and writes `dailyBackupSince` |
| Database copies | `app/Services/DatabaseBackup.php` (also used for the archive's database), `BackupPage::create()` / `delete()`, `ConfigController::downloadBackup()` |

### How it works

**Timing.** `schedule:work` runs `backups:daily` every minute (not in maintenance mode: `ops.sh` restores with the app
down). `DailyBackups::due()` lists the backup times to make: each day's `dailyBackupTime` after the last good run's
`window_to` (before the first good run: after `dailyBackupSince`), oldest first, at most `MAX_CATCH_UP` (31); never a time before
`dailyBackupSince` (written when the setting is turned on, so turning it on in the morning does not make yesterday's
at once). A time with `MAX_TRIES` (3) failures is left; one that failed less than `RETRY_MINUTES` (30) ago waits.
A cache lock (`daily-backup`) keeps one run at a time; a row still `running` after `STALE_MINUTES` is marked failed
(the server was switched off while writing).

**The window.** A run covers `(window_from, window_to]`: from the last good run's `window_to` (before the first good run: the start of the day it
was turned on, `DailyBackups::nextFrom()`, so a failed or missed first day is not lost; review of R6p) to the day's backup time (a manual run: to now). So what is registered after the time goes into the next day, a
failed day's changes go into the next good run, and a manual run during the day leaves the rest to the evening's.

**Which protocols.** `DailyArchive::protocolsOf()`: `created_at` or `updated_at` in the window, or an `audit_log` row
with `protocol_id` in it (changes saved without touching `updated_at`, assignments), or an attachment created, changed
or trashed in it; deleted ones from `trashed_protocols.deleted_at` (their snapshot's fields and assignments, and their files and ΑΔΑ from the attachments' trash,
`TrashedProtocol::attachments()`: review of R6p). *Νέο* when `created_at` is
in the window, else *Αλλαγή*.

Files removed on their own in the period (`attachments.deleted_at` in the window, still in the trash) are copied too,
marked «(αφαιρέθηκε, στον κάδο)» in the CSV; any removed in the period that no protocol row took (its protocol deleted
after the period) get a row of their own, «Αφαιρέθηκαν συνημμένα (στον κάδο)» (review of R6p).

**The archive.** `imerisio-<Y-m-d>_<Hi>.zip` (`-2`, `-3` for a second one of the same minute), written as
`.<name>.partial` and renamed only after `close()` succeeded and the file reopens with `ZipArchive::CHECKCONS` holding
every entry. `protokolla-<day>.csv`: UTF-8 with BOM, `;`, every field of `DailyArchive::COLUMNS`, cells through
`AuditHistory::csvText()` (Z17c: no formulas). Files: `synimmena/<year>/<number>/<stored name>` (made unique in the archive, «name (2).ext»: a deleted protocol's
number may be given again the same day), already-compressed
types stored, the others deflated; a row whose file is missing is counted (`missing_files`) and named in the CSV. The
database (setting on): `DatabaseBackup::create()` (made by the container with `MYSQLDUMP_PATH`, `AppServiceProvider`), added stored under `vasi-dedomenon/`, then removed from the database
copies' folder.

**The folder.** `dailyBackupDir` (else `storage/app/arxeio/backups/daily`). `BackupDestination::problem()` refuses
Windows paths, relative paths, `.`/`..`, `public/` and whatever it links to (`public/storage` → the public disk), the attachments' folders (compared as the disk resolves the path:
doubled «/» collapsed, links followed; review of R6p), and a folder it cannot create or write a
test file in; run when the setting is saved and before each run. If the chosen folder fails, the archive goes to the
default folder (`fell_back`, the reason in `error`) and the administrators are told. In Docker the folder is
`OFFSITE_BACKUP_DIR` (`.env`) mounted at `/mnt/offsite` in `app` and `scheduler`.

**Telling the administrators.** `BackupNotifier::send()`: one e-mail per run of the scheduler (a catch-up of several
days is one e-mail) to every active administrator whose preference `backupMail` (`UserPreferences`, under ⚙ of
`/backups` only for administrators: `<x-page-preferences backups />`) is not `off` (owner, 2026-12-03: on by default),
plus the addresses of `BACKUP_NOTIFY_EMAILS` (`config/backups.php`; the system operator, no account), once each, by the
`intra-mail` mailer; «ΣΦΑΛΜΑ» in the subject when a run failed,
fell back or misses files (review of R6p); `dailyBackupNotify = errors` skips the good ones. `DailyBackups::alert()` (the banner): the last run
failed, misses files or fell back and nobody clicked «Το είδα» (`alert_seen_at`), else a warning when no run exists for a time
`OVERDUE_MINUTES` (120) past and after `dailyBackupSince` (the scheduler is not running).

**Retention.** After each scheduled run, archives of days older than `dailyBackupKeepDays` (empty 90, 0 = for ever)
are deleted wherever they were written (by the row's own path, never a folder scan); the row stays with
`archive = null`. A folder not there (disk unplugged) or a failed delete keeps the name, tried again next time.

### The rules the code keeps (tests check them)

- The e-mails: administrators who turned them off and wrong `BACKUP_NOTIFY_EMAILS` addresses are left out, an address
  once (`…each_administrator_chooses_and_the_system_operator_is_added_by_env`).
- Off by default; nothing runs while off (`DailyBackupTest::test_off_by_default_nothing_runs`).
- Every registered, changed or deleted protocol of the window is in the archive with every field and all its files;
  untouched ones are not; formulas stay text (`…every_field_and_their_files`).
- Nothing between two backups is lost: after the time, missed days, failed days, manual runs, also before the first
  good backup (`…missed_before_the_first_good_backup…`, `…told_retried…`); missing files are told (`…missing_files_are_told`);
  (`…goes_into_the_next_days_backup`, `…made_when_it_is_on_again`, `…failed_days_changes_are_not_lost`,
  `…makes_one_now`).
- A failure: retried after 30 minutes, at most 3 times; e-mail with ΣΦΑΛΜΑ; red banner until «Το είδα» or a good run;
  no half-written file left (`…told_retried…`, `…banner_shows_to_administrators_until_seen`).
- An unavailable chosen folder: written to the app's folder and told (`…falls_back_to_the_apps`).
- The settings refuse a folder the app cannot use (`…check_the_folder…`); only administrators see, run, download,
  delete (`…makes_one_now`, `RouteAccessTest` snapshot).
- The schedule is every minute and skips maintenance mode (`…not_during_maintenance`).
- Database copies: a failed or incomplete dump leaves no file (`BackupTest`).

### Before changing it

- The window logic is what guarantees nothing is lost: a change to `due()` or `run()` must keep `window_from` = the
  last good `window_to`.
- Timestamps are compared in the app's time zone (`APP_TIMEZONE`, the DB stores local times).
- The `scheduler` container runs as `www-data`, like PHP-FPM: files either side writes can be deleted by the other.
  Running `backups:daily` as root (`docker compose exec app …` without `-u www-data`) leaves root-owned folders.
- A new protocol column: add it to `DailyArchive::COLUMNS` (and a date column to `DATES`).
- No change to the production server before the move (CLAUDE.md): the container and `OFFSITE_BACKUP_DIR` come with the
  new version ([DEPLOYMENT.md](DEPLOYMENT.md)).

### Tests

- PHPUnit: `tests/Feature/DailyBackupTest.php` (time travel with `travelTo()`), `BackupTest.php`, `SettingsPageTest.php`,
  `RouteAccessTest.php`.
- Browser: `e2e/tests/daily-backup.spec.js` (settings, «Αντίγραφο τώρα», the zip, the e-mail in Mailpit),
  `backup.spec.js`.

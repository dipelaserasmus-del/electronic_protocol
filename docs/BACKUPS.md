# Αντίγραφα ασφαλείας (backups)

Last update: 2026-12-22 18:48 (A15: `file-check` last in the jobs' order); 2026-12-21 20:00 (Z57: a backup no longer on the disk: `BackupPresence`, marked on the page, no ✓ or space, the banner); 2026-12-16 12:20 (P21: the drives' free space measured on the server, the card and banner, the forecast); 2026-12-15 01:16 (Z53: `daily-cleanup` the scheduler's only way to the clean-up, in its turn); 2026-12-15 01:13 (Z52: the first daily window includes 00:00:00 of the day they were turned on); 2026-12-15 01:12 (Z51: a scheduled backup or test restore already queued waits while the working hours hold, `claimable()`; a manual one is not refused for it); 2026-12-15 00:00 (Z48: a missed full backup waits for the next scheduled one only when that one is outside the working hours, `leftToNext()`); 2026-12-14 21:25 (Z47: the scheduled jobs one after the other, `App\Support\ScheduledJobs`; a missed test restore at the first free time; two runs cut off in a row say so in the banner); 2026-12-14 10:43 (P17: the commands print English; `ops.sh status` lists the backups made before changes, `cleanup` what it freed); 2026-12-12 21:27 (Z46 docs audit); 2026-12-12 11:37 (R5zj: `NOT_COPIED`, the inbox's downloaded e-mails out of new backups); 2026-12-11 13:26 (P16: `ops.sh backup` and the application's 0700 folders); 2026-12-11 11:17 (P15: the scheduler waits for the libraries at its first start, `docker/app/scheduler-start.sh`); 2026-12-11 00:25 (Z43 docs audit: Z41 caught up: the daily zip keeps apart names that are one on Windows, `FileNames::windowsKey()`: final ς and Unicode form as well as capitals); 2026-12-10 14:00 (Z38: the year archive streamed with zipstream-php, encrypted as it is written: no room needed on the server, C28 closed); 2026-12-10 04:25 (Z35 P12: the restore's password limited, `PasswordReconfirm`); 2026-12-10 03:20 (Z33: the file cache's folders open to www-data, C22; a manifest path outside storage/app makes it damaged, C24, C11; the manifest's hash kept in the row, the mysql client with --binary-mode, C24, C25, C11; deleting never follows a link, C26; an encrypted year archive checks the server's free space first, C28 (no longer needed since Z38); the daily CSV in storage/framework, C29); 2026-12-09 12:40 (Z26: no scheduled backup, test restore or clean-up starts in the working hours or the hour before (`WorkingHours::holds()`); a missed full backup left to the next scheduled one within 12 hours); 2026-12-09 12:18 (P08: the emergency restore by folder is also the way to rebuild a new machine from the full-backups folder alone, with a test); 2026-12-08 14:10 (Z25: the scheduler's database jobs wait for SchemaGate: a migration pending or no database); 2026-12-08 12:46 (P06: normal folders from a full backup for someone who is not the system operator: a README.txt in every backup's folder and in the full backups' folder, the standalone converters `convert-to-folders.{cmd,ps1,py}` next to the backups (no application, Docker or server; not for encrypted backups), and *Εξαγωγή σε φακέλους* on the page, written by the scheduler into `full-backups/exports/<name>`; Z24: `remove_checking` also refuses a restore (AR01b review); the manifest's `years_rule`, `scope.detached_years` and `scope.locked_years`; the year archive is not imported; this stamp mended; AR01c: the years detached to ΑΡΙΑΔΝΗ: each file's year by `years_rule` 2, the backups let go of a removed year's files, `filterManifest()` for every reader of a manifest, a restore re-applies the removal, `detached_years` and `year_packages` kept, the note on the page; AR01a: a year package for the archive ΑΡΙΑΔΝΗ holds the full backups' lock while it is written: no backup or restore meanwhile; R7d: the reference-only note also in the settings, whose backups section is in three parts; R6u: optional encryption of the full backups, the key in .env (BACKUP_KEY, ./ops.sh backup-key), its fingerprint on the page; P05: a full backup written out as normal folders, ops.sh export-full; R6v: the monthly test restore into a scratch database, announced, caught up; R6z: English names in the backups' folders and files, older ones renamed once; R6w: the daily backups' section «Έντυπα ημερήσια αντίγραφα» with a «reference and printing only» note; the full backups' three notes side by side; R6x: the scheduler container releases the locks of jobs a restart killed; R6s: restore a full backup from the page, through the scheduler, a safety backup first, put back on a failure; ops.sh restore-full; R6t: cancel a full backup or a check; the scheduler's heartbeat and the warning when it does not run; R6r: scheduled full backups at 21:00, tiers 7 / 4 / 12 / yearly for ever, the year archive, the report and the space on the page; R6q: the full backup with the shared file store; the database-only copies and the daily backup's database option removed)

Two kinds of backup, on one page (*Διαχείριση → Αντίγραφα ασφαλείας*, `/backups`, administrators):

- **The full backup** (R6q, owner 2026-12-04): a **restore point** of the whole system: the whole database and every
  file of `storage/app` (attachments, trash, stamp, logo; not the backups themselves, not the disposable stamped
  copies). The files are kept in a **shared file store**, each file once by its SHA-256, so a new backup costs its
  database and the files that are new since the last one. Asked for on the page, made by the `scheduler` container;
  checked, deleted. **`.env` is not in it** (owner): the page says so. **Scheduled** (R6r, off by default): every day
  at 21:00, kept by tiers (the newest of each of the last 7 days, 4 weeks, 12 months, and of every year for ever), with
  an optional **year archive** (one self-contained zip per closed protocol year) and a report of the tiers and the
  space the backups take on the page. **Restore from the page** (R6s): checked first, the application closed, a
  safety backup, the database and the files as at the backup, put back on a failure; `./ops.sh restore-full` the same.
  **Test restore** (R6v, owner 2026-12-04; monthly off by default): the newest good full backup loaded into a scratch
  database (`<DB_DATABASE>_restore_test`) and checked against its manifest, the live data untouched; the first Sunday
  of the month, announced by e-mail 3 days before, a missed one caught up; or *Δοκιμαστική επαναφορά τώρα*,
  `./ops.sh restore-test`. **Encryption** (R6u, owner 2026-12-04; off by default): for a backup folder others can
  reach, the database, every stored file, the manifest and the year archives encrypted with a key kept in `.env`
  (`BACKUP_KEY`, made by `./ops.sh backup-key`), never on the backup disk; its fingerprint on the page. **Normal
  folders** (P05, P06, owner 2026-12-05 / 2026-12-08): a backup written out as `database.sql.gz` and `files/` under the
  real names, three ways: *Εξαγωγή σε φακέλους* on the page (by the scheduler, into `full-backups/exports/<name>`),
  the converter the application keeps next to the backups (`convert-to-folders.cmd` on Windows, `.py` elsewhere: for
  anyone who has the backup disk, without the application), or `./ops.sh export-full <name> <folder>`; every backup's
  folder holds a `README.txt` that says so.
- **The daily backup** (R6p, owner 2026-12-03; off by default): every day at a chosen time a `.zip` with the protocols
  registered, changed or deleted since the previous one (a CSV of every field) and their attached files, to read and
  print, **not a restore point** (the page's section *Έντυπα ημερήσια αντίγραφα* says so in a yellow note,
  `#daily-reference-only`, R6w; the same note heads the daily part of Ρυθμίσεις → Αντίγραφα ασφαλείας, one partial
  `partials/daily-backup-reference-only.blade.php`, R7d); written to the administrator's folder (off the server) or the app's own; the administrators told by e-mail
  every time and in the app on errors; missed days made when the server is on again.

The database-only copies of B10/R6c (*Νέο αντίγραφο*, `arxeio/backups/<db>_back_<time>.sql.gz`) are gone (R6q): the
full backup holds the database with everything else. Files made by them stay in that folder until deleted by hand.

Everything (database, files, `.env`) from the command line is `./ops.sh backup` ([OLD-VERSION.md](OLD-VERSION.md),
[sysops manual](manual/sysops/backups-and-restore.md)); it leaves the full backups' store out of its archive, and its
`restore` / `import-old` keep `storage/app/arxeio/backups` as it is.

- [For users](#for-users)
- [For developers and AI assistants](#for-developers-and-ai-assistants)


**The archive of old years (AR01a).** Writing a year package for ΑΡΙΑΔΝΗ ([ARCHIVE.md](ARCHIVE.md)) runs under
`FullBackups::exclusively()`: while a year (hours) is written, no full backup, check or restore runs; the scheduled
backup catches up after. The archive folder (`ARCHIVE_DIR`, `/mnt/archive`) is not part of the full backups.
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
| Full backup: asked for, made, checked, deleted, the store cleaned, the banner | `app/Services/Backups/FullBackups.php` (model `FullBackup`, table `full_backups`, migration `2026_12_04_000001`) |
| The shared file store (each file once, by its hash) | `app/Services/Backups/FileStore.php` |
| The app's version in the manifest (commit, last migration) | `app/Support/AppVersion.php` |
| Scheduled full backups: when due, the tiers (`tiersOf()`, `prune()`), the report, the space, the «not made» banner | `app/Services/Backups/ScheduledFullBackups.php` |
| The year archive (`year-<year>.zip`) | `app/Services/Backups/YearArchives.php`, model `YearArchive`, table `year_archives` (migration `2026_12_04_000002`); e-mail `BackupNotifier::sendYear()`, `emails/year-archive.blade.php`; download `/downloadYearArchive/{id}`, «Το είδα» `POST /yearArchiveSeen/{id}` |
| Restore a full backup: asked for, done by the scheduler, put back on a failure, the banner | `app/Services/Backups/FullRestores.php`, model `FullRestore`, table `full_restores` (migration `2026_12_04_000006`); loading a dump `DatabaseBackup::load()`; e-mail `BackupNotifier::sendRestore()`, `emails/full-restore.blade.php`; «Το είδα» `POST /fullRestoreSeen/{id}`; command `backups:restore [name] [--list] [--recover=<folder>]` (`FullRestoreCommand`), `./ops.sh restore-full [name]` |
| A full backup written out as normal folders (P05): `database.sql.gz`, `files/<path>`, `manifest.json`, `README.txt`, each file copied from the store while hashed and compared with the manifest, under `FullBackups::exclusively()`, written as `.<name>.partial` and renamed | `app/Services/Backups/FullBackupExport.php`, command `backups:export {backup} {target}`; `ops.sh export-full` runs it in a one-off container (`compose run -u www-data -v <folder>/.export-<time>:/export`), hands the result to the operator (`chown` as root on the mount only) and moves it into place |
| The page's export (P06): *Εξαγωγή σε φακέλους* asks (`FullExports::request()`: `unavailable()`, the room `needed()` = database + files + `MARGIN` 64 MB, `exports/<name>` not there yet, one at a time under `lockForUpdate`), the scheduler writes it (`work()` after the test restore, under `FullBackups::exclusively()`, not while a year's removal is half-way: `FullBackupExport::exportLocked()` with a progress and a cancel callback), cancel (`cancel()`), delete (`delete()`: only `<directory>/exports/<backup name>`, only the folder its own OK row wrote), a run cut off (`closeStale()`), the banner (`alert()`, kind `export`) | `app/Services/Backups/FullExports.php` (`DIR` = `exports`), model `FullExport`, table `full_exports` (migration `2026_12_09_000002`); «Το είδα» `POST /fullExportSeen/{id}` (`ConfigController::fullExportSeen`) |
| The README and the converters (P06): `README.txt` in every backup's folder (`BackupTools::readme()`, written by `make()` into the `.partial` folder; `backfill()` for older backups), the tools of `resources/backup-tools/` copied into the full backups' folder when missing or different (`install()`, after each backup; `refresh()` from `FullBackups::work()` at most once an hour, every folder that holds good backups); never next to an old `plires`, never stops a backup | `app/Services/Backups/BackupTools.php`; the tools `resources/backup-tools/README.txt`, `convert-to-folders.py` (Python 3.8+, standard library), `convert-to-folders.ps1` (Windows PowerShell 5.1 and PowerShell 7), `convert-to-folders.cmd` (starts the `.ps1`); their tests `tests/converter/test_convert.py`, CI job `converters` |
| Test restore (R6v): when due (`firstSunday()`, `missed()`, `due()`: the first Sunday at `restoreTestTime`, a catch-up on a later day as soon as the working hours allow: Z47), the announcement (`announce()`, `NOTICE_DAYS` 3, once per test time: `restoreTestNoticeFor`), the run (`work()` under `FullBackups::exclusively()`: no backup is written and the store is not cleaned while it reads them), the checks (`perform()`), the scratch database (`createScratch()` / `dropScratch()`: connections `restore_test` and `restore_test_server`, built from the default one at run time; `DatabaseBackup::load($file, 'restore_test')`; `migrate --database=restore_test`), the report row, the banner | `app/Services/Backups/RestoreTests.php`, model `RestoreTest`, table `restore_tests` (migration `2026_12_05_000002`); e-mails `emails/restore-test.blade.php`, `emails/restore-test-notice.blade.php` (`BackupNotifier::sendRestoreTest()`, `sendRestoreTestNotice()`); command `backups:restore-test` (`RestoreTestCommand`); run each minute after the backups by `backups:full` |
| Encryption (R6u): the key (`BackupKey`: from `BACKUP_KEY` / `BACKUP_OLD_KEYS`, `config/backups.php`; three derived keys: encryption, the store's names, the fingerprint), the file format and its reading (`Sealed`: `sealFile()`, `sealString()`, `readable()`, `hashFile()`, `contents()`, `unsealTo()`; `SealWriter` writes, `SealedStream` is the `epsealed://` stream wrapper that decrypts while PHP reads), the setting `fullBackupEncrypt` (`FullBackups::encryptionKey()`), the store under keyed names (`FileStore::for($root, $manifest)`, `name()`, `source()`), the column `key_fingerprint` (migration `2026_12_05_000003`), the command `backups:key` | `app/Services/Backups/BackupKey.php`, `Sealed.php`, `SealWriter.php`, `SealedStream.php`, `app/Console/Commands/BackupKeyCommand.php`; `./ops.sh backup-key [--new]`; the dev stack's key: `dev.sh` (`dev_backup_key`) |
| A backup no longer on the disk (Z57): the check (`check()`: `is_dir` / `is_file`, a folder's first entry, cached `TTL` 10 s, keyed by the rows), the states `missing` / `unreachable`, the banner (`alert()`), the delete guard (`stateOf()`) | `app/Services/Backups/BackupPresence.php`; `BackupPage::render()` (`$absent`, the tiers and `report()` / `space()` without them), `unavailable()`; `partials/daily-backup-alert` (last) |
| The drives' free space (P21): the host's report, levels, room needed, forecast, the banner | `app/Services/Disks/HostDisks.php` (tables `disk_space_days`, `app_size_days`, migration `2026_12_16_000001`; command `disks:record`, `app/Console/Commands/DisksRecordCommand.php`, hourly); written by `./ops.sh disk-report` |
| Command of the full backup | `backups:full [--now] [--list]` (`app/Console/Commands/FullBackupCommand.php`); every minute, in the background, in `routes/console.php` |
| The database dump (the full backup's) | `app/Services/DatabaseBackup.php` (`dump($target)`: mysqldump, checked, gzip checked; `MYSQLDUMP_PATH` through `AppServiceProvider`) |
| When a daily backup is due, the runs, retries, retention, the banner | `app/Services/Backups/DailyBackups.php` |
| The daily archive (which protocols, the CSV, the files, the check) | `app/Services/Backups/DailyArchive.php` |
| The folder: default, the administrator's, its checks; `fullRoot()` = `<folder>/full-backups`; `BackupLayout` renames an older `plires` (R6z) | `app/Services/Backups/BackupDestination.php` |
| The e-mail to the administrators | `app/Services/Backups/BackupNotifier.php` (`send()` daily, `sendFull()` full), `resources/views/emails/daily-backup.blade.php`, `full-backup.blade.php`; each administrator's choice: `UserPreferences` `backupMail`, ⚙ (`components/page-preferences.blade.php`); the system operator: `BACKUP_NOTIFY_EMAILS` (`config/backups.php`) |
| One row per run | `app/Models/DailyBackup.php`, table `daily_backups` (migration `2026_12_03_000002`) |
| Command | `backups:daily [--now]` (`app/Console/Commands/DailyBackupCommand.php`); scheduled every minute in `routes/console.php` |
| The scheduler | service `scheduler` in `docker-compose.yml` (same image, `user: www-data`, `docker/app/scheduler-start.sh`: P15, it waits for `vendor/autoload.php` (`composer install` after the first `up`) instead of failing and restarting; then `php artisan schedule:clear-cache` and `schedule:work`: R6x, the overlap locks of jobs a restart killed are released first, or `backups:full` is skipped silently for up to 12 hours); `ep-dev-scheduler` / `ep-real-scheduler` in the dev / real overrides; Z25: its jobs that use the database (`backups:daily`, `backups:full`, the clean-ups, the archive's) run only while `App\Support\SchemaGate::ready()`: skipped, with one warning an hour, while a migration is pending or the database cannot be reached; the heartbeat still beats and records why (`SchedulerHeartbeat::paused()`), so this page and *Παλαιά έτη* say «Οι προγραμματισμένες εργασίες έχουν σταματήσει προσωρινά» instead of «ξεκινά μέσα σε ένα λεπτό» |
| The page `/backups` (`requestFull`, `verifyFull`, `cancelFull`, `deleteFull`, `requestExport`, `cancelExport`, `deleteExport` (P06), `runDaily`, `deleteDaily`), downloads `/downloadFullBackup/{id}` (the database only) and `/downloadDailyBackup/{id}`, «Το είδα» `POST /fullBackupSeen/{id}`, `/dailyBackupSeen/{id}` | `app/Livewire/BackupPage.php`, `resources/views/livewire/backup-page.blade.php`, `ConfigController` |
| The banner on every page (administrators) | `resources/views/partials/daily-backup-alert.blade.php` in `layouts/modern.blade.php` (`DailyBackups::alert() ?? FullBackups::alert()` …; P06: `FullExports::alert()` last) |
| Settings (section `backups`) | `SettingsCatalog` (`dailyBackup`, `dailyBackupTime`, `dailyBackupDir`, `dailyBackupKeepDays`, `dailyBackupNotify`; the folder and the e-mail setting serve the full backups too); `SettingsPage::save()` checks the folder and writes `dailyBackupSince`. `dailyBackupDatabase` removed (R6q migration) |

### How it works: the full backup (R6q)

**Asked for, made in the background.** *Πλήρες αντίγραφο τώρα* (`FullBackups::request()`) only adds a `queued` row (one
at a time: none while another is `queued` or `running`; Z51: during the working hours an administrator's is not refused
for a scheduled one that only waits for their end, and the page does not grey out its button for one either:
`heldForHours()` on `FullBackup` and `RestoreTest`, the page's `fullBlocked` and `testBlocked`). The `scheduler` container runs `backups:full` every minute
(`runInBackground`, `withoutOverlapping`, not in maintenance mode); `FullBackups::work()` takes the cache lock
`full-backup`, marks a row still `running` as failed (holding the lock, nothing else runs: the server was switched off;
its `.partial` folder is removed), then makes the queued backups and the queued checks. Z51 (Codex review R05): which
queued backups (`claimable()`) is decided at each start: during the working hours a `scheduled` or `catch-up` one waits
(it was asked for before them and the lock was busy), a manual one starts; `RestoreTests::work()` does the same. The page polls
(`wire:poll.5s`) while a row is busy and shows `progress`. Never in a web request: the first backup copies every file of
every year.

**Cancel, and a scheduler that does not run (R6t).** *Ακύρωση* on a busy row (`FullBackups::cancel()`): a `queued`
backup becomes `cancelled` at once (in a transaction; `work()` starts a row, and a check, only with a conditional
`queued → running` update, so one cancelled after it was read is never made); a queued check goes back to «not checked».
A `running` backup or check gets `cancel_requested_at` (+ `cancelled_by`, progress «Ακύρωση…»); the worker checks it
(`stopIfCancelled()`, a `Cancelled` exception) at each 5-second progress tick, after the file copy, after the dump,
before the check and before the rename: the `.partial` folder is removed, status `cancelled`, no e-mail, no banner
(`alert()` reads only ok/failed). The dump itself is not interrupted. When the lock is free (nobody works on it),
`cancel()` closes it at once through `closeStale()`, which turns a `running` row with a cancel into `cancelled`, not
«failed». A cancelled scheduled backup counts as done for its time (`ScheduledFullBackups::due()`). A finished backup
and `requestVerify()` clear a cancel that came too late. The scheduler writes `SchedulerHeartbeat::beat()` every minute
(`Schedule::call`, name `scheduler-heartbeat`; the shared file cache, like the lock; the key names the database,
`SchedulerHeartbeat::key()`, because the demo and the real copy share `storage/framework/cache`); older than
`STALE_MINUTES` (3) or never: the page shows `#scheduler-down` (red), a queued row says it does not start, and the page
polls every 15 s so the warning goes away when the container is started. The owner's case (2026-12-04): a copy started
before the `scheduler` service existed (R6p) has no such container until `./dev.sh real up` / `docker compose up -d`;
`git pull` alone never creates one.

**The layout** in `BackupDestination::fullRoot()` (`<dailyBackupDir>/full-backups`, else `storage/app/arxeio/backups/full-backups`;
**no fall-back** to the app's folder when the chosen one fails, unlike the daily one: it would copy every file a second
time on the same disk; the run fails and is told):

```
full-backups/copies/full-<Y-m-d_His>/manifest.json     versions, years, counts, every file: path, sha256, size, mtime, year
full-backups/copies/full-<Y-m-d_His>/database.sql.gz   the database (DatabaseBackup::dump(): mysqldump, checked)
full-backups/store/<first 2 hex>/<sha256>              the shared store (FileStore), each file once
full-backups/copies/full-<Y-m-d_His>/README.txt        what the folder is, the three ways to normal folders (P06, BackupTools; no data)
full-backups/yearly/year-<year>.zip                    the year archives (YearArchives): database.sql.gz, files/<path>, manifest.json
full-backups/README.txt, convert-to-folders.{cmd,ps1,py}  the folder's README and the converters (P06, resources/backup-tools)
full-backups/exports/<name>/                           the page's exports (P06, FullExports): database.sql.gz, files/<path>, manifest.json, README.txt
full-backups/detached-years.json                       the ledger of the detached years (AR01c)
```

**English names (R6z, owner 2026-12-05).** Before, `plires/antigrafa/plires-…/vasi.sql.gz`, `plires/arxeia`,
`plires/etisia/etos-<year>.zip` (inside: `arxeia/<path>`, `vasi.sql.gz`), and daily `imerisio-….zip` with
`protokolla-<day>.csv`, `synimmena/`. `BackupLayout::adopt()` renames the four folders on the same disk (`rename()`:
atomic, nothing copied) and then the rows' paths (`full_backups.directory`, `year_archives.directory`), in that order;
it never merges when both the old and the new folder exist (logged, left as they are). Where it looks (`parents()`): the app's own folder, the chosen one, and every old root a `full_backups` / `year_archives` row still names (a folder chosen before the current one: review of R6z). A backup does not write next to an old folder whose rename failed (permissions): it fails with a message, so the rename is not blocked for ever by both folders existing (review of R6z). Run by the migration
`2026_12_05_000001` (under the `full-backup` lock; skipped while a backup holds it), at each `FullBackups::work()`
(a chosen disk not there at the update), and by `recover()` (a folder given in the old layout, and the rows of a
database dumped before the rename). Inside the folders the old names stay: `NAME_PATTERN`s accept `plires-` / `etos-` /
`imerisio-`, `FullBackup::databasePath()` finds `vasi.sql.gz`, and the restore reads the database file the manifest
names. `ops.sh backup` leaves out both `arxeio/backups/full-backups` and `…/plires`, and `mail-cache` (R5zj). It reads `storage/app` on the host as
the server's user: `open_for_reading` first opens what the application closed (`chmod -R a+rX` in the container; P16),
and the local disk makes folders 0755 (`directory_visibility`), not 0700.

A backup is written as `copies/.<name>.partial/` and renamed when its manifest is written and every file it lists is
in the store with its size (its `README.txt` is written just before that rename; a README not written is logged and
never stops the backup); a failure removes the partial folder (store files it added are removed by the next clean-up).

**Which files.** `FullBackups::listFiles()`: everything under `storage/app` but `EXCLUDED` (`arxeio/backups/`,
`stamped/`, `livewire-tmp/`), `NOT_COPIED` (`mail-cache/`, R5zj: the inbox's e-mails kept from the mail server) and the backups' own folders when the chosen one is under `storage/app`; links not followed.
The files are copied **before** the database dump, then the ones that changed or appeared during it (`capture()`
twice); a path gone by the second listing keeps the content copied the first time, because the dump may still name it
(a file moved to the trash after the dump: review of R6q). A file moved to the trash while the backup ran is also
recorded under its `trashed_from` path. An extra old path on a restore is harmless; a missing one is not. A file gone
before it is copied (`FileVanished`: it no longer exists) is left out; one that is there but cannot be read fails the
backup. The database's temporary files are in `storage/framework`, not in `storage/app`.

**Each file once.** A file whose path, size and modification time are those of the last good backup in the same store, and whose modification time is older than that backup's listing (`listed_at` in the manifest, the real clock; review of R6s: mtimes are whole seconds),
and whose stored copy is there, is not read again (its hash is taken from that manifest); any other is copied into the
store while it is hashed (`FileStore::put()`: a temporary name, renamed to its hash when complete; when that content
is already stored, the fresh copy still replaces it, so a stored copy damaged without a change of size is repaired). `new_files` / `new_bytes` count what this backup added; `store_bytes` is the whole
store after it.

**The manifest** (`format` 1): `app_commit` (`AppVersion::commit()`, read from `.git`; a worktree's `.git` file is
followed), `last_migration` (the newest migration run), `env_included: false`, `database` (file, sha256, size),
`years_rule` (2 since AR01c), `scope.years` (the protocol years in the database), `scope.detached_years` (the years removed to ΑΡΙΑΔΝΗ) and `scope.locked_years` (frozen, still in it), `counts`, and `files`
with each file's protocol `year` when it belongs to one (attachments joined to protocols). R6s checks the versions before
a restore; the full backups let go of a removed year's files («How it works: detached years (AR01c)», below).

`readManifest()` accepts a manifest only when every entry has a string path, an integer size and a 64-hex SHA-256
(and the database file is a bare name): a damaged one is «unreadable» (review of R6q).

**Checked.** *Έλεγχος* (`requestVerify()`, made by `work()`): the database file and every stored file hashed again and
compared with the manifest; the first five problems in `verify_error`; e-mail and banner on damage. A stored copy
whose own content no longer has its hash is removed (`FileStore::discardIfDamaged()`), so the next backup copies the file
from the disk again instead of reusing it; a manifest that is wrong about a good copy (its size) only fails its own check.
A check that throws is recorded as failed and told; the checks after it still run.

**Deleted.** `FullBackups::delete()` (under the lock: never while a backup that may need the same files is written):
the backup's folder, the row, then `collect()`: the store's files no manifest in that store lists. It stops, removing
nothing, when the `copies` folder cannot be listed, a manifest cannot be read, or fewer manifests are read than good
backups the database knows in that store (their files would look unneeded; review of R6q).

**Told.** `BackupNotifier::sendFull()`: the same recipients and the same `dailyBackupNotify` (all / errors) as the daily
backup; «ΣΦΑΛΜΑ» in the subject on a failure or a damaged check. `FullBackups::alert()` (after the daily one's): the last
full backup failed, or a check found damage, until «Το είδα».

**While people work** (owner, 2026-12-04: a note on the page, `#full-working-hours`): a backup is the state at the
moment of the dump; what is registered or changed after it is not in it. It stays consistent (every row of the dump
has its file: files copied before and after the dump). The one gap left: a file uploaded during the first copy whose
protocol's folder is changed during the dump is stored only under its new path (folder moves keep no old path, unlike
the trash's `trashed_from`).

**Download.** Only the database (`database.sql.gz`) through the browser; the files stay in the backups' folder (many, and
already off the server when a folder is chosen). Normal folders of a whole backup: *Εξαγωγή σε φακέλους* (P06, below),
written next to the backups, from where they are copied anywhere.

### How it works: encryption (R6u)

**Why, and what** (owner, 2026-12-04): a backup folder others can reach (a NAS, a cloud-sync folder, a USB disk that may
be lost) must not give away the protocols. Off by default (`fullBackupEncrypt`, Ρυθμίσεις → Αντίγραφα ασφαλείας).
When on, a full backup writes `copies/<name>/database.sql.gz.enc` and `manifest.json.enc`, every new file of the store
encrypted, and a year archive `yearly/year-<y>.zip.enc`. The daily backup's zip (R6p) is **not** encrypted (owner: it
stays readable on any PC). `ops.sh backup`'s own archive is not either (it holds `.env`, the key with it).

**The key.** 32 random bytes, written as 44 characters (base64) in `.env`: `BACKUP_KEY`. `./ops.sh backup-key` makes one,
writes it into `.env` (a copy of `.env` before: `.env.before-backup-key-<time>`), shows it **once** with its
fingerprint and says to write it down, print it or keep it in a password manager, never on the backup disk; run again,
it shows only the fingerprint. `--new` (after «yes») writes a new key and moves the old one to `BACKUP_OLD_KEYS` (comma
separated), so the backups made with it stay readable; a new key applies to new backups only. `BackupKey` derives
three keys from it (`sodium_crypto_kdf_derive_from_key`, context `EPbackup`): 1 encrypts, 2 names the store's files
(HMAC-SHA256 of the content's hash: the names say nothing about the content, and a file is still kept once per key),
3 gives the **fingerprint** (16 hex, shown `A1B2-C3D4-E5F6-0789`): in every encrypted file's header, in the manifest
(`encryption.key`), in `full_backups.key_fingerprint` / `year_archives.key_fingerprint`, on the page (`#full-encryption`,
the row's `.full-encrypted` lock) and in the setting's help, so the administrators can compare it with the one written
down. The key itself is never stored, logged or printed by the application (`__debugInfo` hides it).

**The file** (`Sealed`): `EPBKENC1` (8 bytes), the fingerprint (8), sodium's secretstream header (24), then chunks of
64 KiB of content (the last fewer, maybe none) each with 17 bytes of authentication (XChaCha20-Poly1305), the last
marked final; the magic and the fingerprint are authenticated with every chunk. A changed byte, another key, a file cut
after a whole chunk or in one, bytes added after the end, a chunk from another file: all refused (a `RuntimeException`
out of the reading call), never read as another content. `sealedSize()` / `plainSize()` convert sizes (the store's
`has()` compares the encrypted size). Written under a temporary name (`.seal-…`) and renamed.

**Reading.** `Sealed::readable($path)` gives `epsealed://<path>` for an encrypted file (the file itself otherwise):
`hash_file`, `copy`, `fopen`, `readfile` read the content through `SealedStream`, decrypted on the way, nothing
written. `gzopen` and `ZipArchive` cannot read a user stream: `DatabaseBackup::load()` decrypts an encrypted dump into
`storage/framework` first (authenticated whole before any table is dropped) and removes it; the year archive is
**streamed** (Z38, owner 2026-12-10, question 20; Z33 C28): `maennchen/zipstream-php` writes it a piece at a time, each
file read decrypted through `SealedStream`, and, when encrypted, the zip goes through `SealWriterStream` (a write-only
PSR-7 stream over `SealWriter`) into `Sealed::write()`'s temporary file beside its name on the backup disk: nothing
unencrypted is written anywhere and the server needs no free room for it (before Z38 it was built in
`storage/framework` from decrypted copies, about twice the year, and refused without that room). The check before the
file takes its name: every byte ZipStream wrote went in and the zip's end records count its entries
(`YearArchives::entries()`, Zip64 too); after, the file is read back decrypted and authenticated whole against the
content's SHA-256. An unencrypted archive is written to `.year-<y>.zip.partial` beside it, its size compared, opened
with `ZipArchive::CHECKCONS` and renamed. Entries use data descriptors (ZipStream's zero header); `ZipArchive`, Python's
`zipfile` and the usual unzip tools read them. ZipStream turns `\ : * ? " < > |` in an entry's name into `_` (not
optional) and a folder code is part of the stored path as typed: such a file is stored under that name, made unique
with « (2)» before the extension where two would meet (`YearArchives::entryNames()`), and its manifest row adds
`entry` (where it is in the zip); `path` stays the stored path (review of Z38). The manifest keeps the **content's** SHA-256 and size (also
of the database), so every check compares the decrypted content: `FullBackups::verify()`, the restore's checks
(`verifyContents()`, `secure()`), the test restore, the export, the year archive. `FileStore::for($root, $manifest)`
gives the store with the manifest's key (`BackupKey::require()`: the message names the fingerprint and `BACKUP_KEY` /
`BACKUP_OLD_KEYS`).

**Writing.** `FullBackups::encryptionKey()`: null when off; on without a usable key the backup **fails** with the reason
(never written unencrypted instead). The dump is made in `storage/framework` (`tempPath()`), encrypted into the partial
folder, the plain copy removed (also on a failure or a cancel). A file reused unread from the last backup counts only
if the store has it under the current naming (`has()`): turning encryption on or changing the key copies each file once
more. Plain and encrypted backups share one store (different names); `collect()` keeps each manifest's own names
(`FileStore::name()`) and cleans nothing when a manifest cannot be read (also when its key is missing).

**Without the key.** `readManifest()` returns null; `manifestProblem()` says which key is missing; the check fails with
that message; the page shows «λείπει το κλειδί …» on the row and no *Λήψη βάσης* / *Επαναφορά* (the download answers 404);
`BACKUP_OLD_KEYS` makes it readable again. The setting can be turned **on** only with a usable key (`SettingsPage::save()`);
a key lost later makes the backups fail and say why.

**Out of the application.** Downloads (`/downloadFullBackup/{id}`, `/downloadYearArchive/{id}`) send the content
decrypted (`ConfigController::sendBackupFile()`, a streamed response, the name without `.enc`). The export (P05) writes
it decrypted, its `manifest.json` without `encryption` and with `database.sql.gz`, the README naming the key. `ops.sh
restore-full` / `restore-test` / `export-full` run artisan in the app container, which reads `.env`'s key; so does the
page's *Εξαγωγή σε φακέλους* (P06: written decrypted, its confirmation says so). The standalone converters cannot
decrypt: an encrypted backup (`manifest.json.enc`, or `encryption` in the manifest) ends with exit code 3 and a message
naming the page's button and `./ops.sh export-full`; its `README.txt` (plain: it holds no data) says the same. Backups made
before, or with the setting off, are as they were.

### How it works: normal folders (P05, P06)

**Why** (owner, 2026-12-05 and 2026-12-08: «include some information pertaining to ./ops.sh export-full … so a user who
is not necessarily the sysops can "convert" the full backup to regular folders»). The store keeps files under their
hashes, so a backup's folder means nothing to someone who opens the disk. Three ways give the same result,
`<folder>/<name>/{database.sql.gz, files/<path>, manifest.json, README.txt}`:

| Way | Who | Code |
|---|---|---|
| *Εξαγωγή σε φακέλους* on a backup's row | an administrator | `FullExports` → `FullBackupExport::exportLocked()`, into `<the backup's directory>/exports` |
| `convert-to-folders.cmd` (double-click) / `python3 convert-to-folders.py` in the full backups' folder | anyone with the backup disk, no application | `resources/backup-tools/` |
| `./ops.sh export-full <name> <folder>` | the system operator | `backups:export` → `FullBackupExport::export()` |

**The export** (P05) copies every file from the store while its SHA-256 is computed and compared with the manifest,
into `.<name>.partial`, renamed when complete; files are only ever created new (`name (2).ext` when a Windows drive
folds two names into one, listed in its README); each file keeps its time; a damaged file stops it and nothing is left;
an encrypted backup is written decrypted; a removed year's files are left out (`filterManifest()`).

**The page** (P06). The button shows on a good backup that is not busy, has its database, a known key and no failed
check, while no export waits or runs (`FullExports::unavailable()`, `$exportBusy`). Its confirmation names the date,
the folder and the size (and, for an encrypted backup, that the export is not encrypted). `request()` refuses an
existing `exports/<name>`, too little room (`needed()`; `$freeSpace` is the tests' hook) or a second export; it adds
a `queued` row to `full_exports`. Each minute `backups:full` runs `FullExports::work()` last (after the test
restore): under the full backups' lock (no backup written, no store cleaned while it reads) it closes a row cut off
(`closeStale()`: its partial folder removed, «Διακόπηκε πριν ολοκληρωθεί …»), claims the oldest `queued` row with a
conditional update and writes it, progress «Αρχεία: 500 από 3.000…». *Ακύρωση*: a waiting one at once, a running one
before its next file (the `$stop` callback throws `Cancelled`, the partial folder is removed), at once when nobody holds
the lock. *Διαγραφή* removes only the folder its own finished row wrote (`<directory>/exports/<backup name>`, the name
pattern, not a link) and a partial one no other export is writing; deleting the backup leaves its exports. A failure
raises a red banner until «Το είδα». The section *Εξαγωγές σε φακέλους* (`#exports-table`) lists the last 20 and every
finished one older than them (its folder stays until its *Διαγραφή*; Codex review).
`exports/` is in no backup (`listFiles()` leaves the backups' folder out; `ops.sh backup` leaves `full-backups` out) and
nothing that cleans the backups looks into it (`collect()` reads `copies/` and `store/`, `closeStale()` only
`copies/.*.partial`, `BackupLayout` renames `plires` only), so a restore leaves it. A year removed after an export was
made stays in that export (`DetachedYears::release()` cleans `copies/` and `store/` only), as in an `ops.sh
export-full` folder.

**The README and the converters** (P06). `make()` writes `copies/<name>/README.txt` (`BackupTools::readme()`, Greek
then English, CRLF, lines of at most 80 characters, no data: so an encrypted backup has a plain one): the date, why the
folder does not open by itself, the three ways with the backup's name in the commands, and for an encrypted one that only
the page and `ops.sh` open it. `install()` copies every file of `resources/backup-tools/` into the full backups' folder
(byte for byte: the `.cmd` and `.ps1` keep CRLF, `.py` mode 0755) when missing or different; `refresh()` (hourly, from
`FullBackups::work()`) does it for every folder holding good backups and writes a README into older backups
(`backfill()`). Nothing reads these files back.

The converters re-implement the reading of a backup: `NAME_PATTERN`, `manifest.json` (FORMAT 1; `database.file`, the
legacy `vasi.sql.gz` written as `database.sql.gz`), `store/<ab>/<sha256>`, `safePath()`, the released years. They write
what `backups:export` writes (`BackupConverterTest` compares tree, bytes and times) with these differences: a missing or
damaged file does not stop them (the rest is written, the README lists it under INCOMPLETE, exit code 2); on Windows
only, a name Windows cannot create (`<>:"|?*`, `\`, control characters, a trailing dot or space, `CON` …) is written
with `_` and listed in the README; they refuse an existing `<target>/<name>` and a target inside `copies/` or `store/`,
check the free space, and remove a target folder they created when they stop. Exit codes: 0 done, 1 stopped (nothing
left), 2 written with missing files, 3 encrypted. Usage: no arguments (asks which backup and where; the `.cmd` pauses
at the end), `<name> <folder>`, `--list`, `--root=<dir>` / `-Root`, `-h`. The `.cmd` sets UTF-8, runs the `.ps1` with
Windows PowerShell (`-ExecutionPolicy Bypass`) and keeps its exit code. The `.ps1` reads JSON with `System.Text.Json`
(PowerShell 7; `ConvertFrom-Json` turns ISO dates into `[datetime]`) or `JavaScriptSerializer` (5.1).

### How it works: scheduled full backups, tiers, year archives (R6r)

**When.** Settings `fullBackup` (off by default), `fullBackupTime` (default 21:00, an hour after the daily one). Turning
it on writes `fullBackupSince` (not audited). Each minute `backups:full` runs `ScheduledFullBackups::run()`: `due()`
asks for one (`FullBackups::request(null, 'scheduled' | 'catch-up')`) when the latest backup time (`latestDue()`) is
after `fullBackupSince` and no scheduled backup was asked for since it (queued, running or good); a failure waits
`RETRY_MINUTES` (30), at most `MAX_TRIES` (3). A server off at the time makes **one** when it is on (a
`catch-up`: each full backup holds everything, missed days need no backup of their own). Z26 (owner, 2026-12-09): never
while `WorkingHours::holds()` (the working hours and the hour before them; `run()` does not ask), and a missed one is
left to the next scheduled one when that comes within `CATCH_UP_SKIP_HOURS` (12, `leftToNext()`): the server back on in
the morning gives one backup that evening at its time, not one at 17:00 and another at 21:00. Z48 (Codex review R01):
only when that next one is itself outside the working hours, so it really starts at its time; a backup time inside
working hours that end late (e.g. every day 11:00–00:30, the backup at 12:00) had every missed backup waiting for the
next, none made and no banner. A retry of a failed one is
not left. `alert()` does not call a backup that waits so «not made» while the scheduler's heartbeat is alive. Then `FullBackups::work()`
makes it. A scheduled backup is «for» the time `coveredAt()`: `covered_at`, stored when it is asked for (review of
R6r: recalculated from the setting, a later `fullBackupTime` moved old backups to the day before, a 1 January one to
the year before, and the tiers could delete the real year-end backup).

**Tiers.** `kept()`: the good scheduled backups, not one whose check failed (it never wins a period over a good one,
and is not pruned: it stays listed until an administrator deletes it; review of R6r). `tiersOf()`: per tier (`TIERS`: daily `Y-m-d`, weekly ISO `o-W`, monthly `Y-m`, yearly `Y`) the newest good
scheduled backup of each of the last N periods **that have one** (`fullKeepDaily` 7, `fullKeepWeekly` 4,
`fullKeepMonthly` 12, `fullKeepYearly` empty = for ever; owner, 2026-12-04). Counting periods that have a backup means
days the server was off do not push older backups out. After a good scheduled backup, `prune()` deletes the scheduled
ones no tier marks (`FullBackups::delete(…, collect: false, locked: true)`), then cleans each store once, all inside
`FullBackups::exclusively()` (the backups' lock: a `backups:full --now` being written is never cleaned under; review of R6r) and updates the last row's
`store_bytes`. Manual and `before-restore` backups are never pruned. Each row shows its tiers (`full-tier`).

**Year archive** (`yearArchive`, off by default): after a good scheduled backup, `YearArchives::makeDue()` makes one zip
per year of the backup's `scope.years` that is **closed** (below the year in use: `yearInUse`, else the calendar year)
and has no good archive yet: `<fullRoot>/yearly/year-<year>.zip` with `database.sql.gz` (that backup's database: users,
folders, history), `files/<path>` (the files whose manifest `year` is that year, taken from the store, each re-hashed
first: a damaged copy fails the archive and is discarded, so the next backup copies it again; review of R6r) and
`manifest.json` (format 1, `kind: year-archive`, counts, every file's sha256); streamed (Z38), written as `.partial`, checked with
`CHECKCONS` and its entry count, its sha256 stored. Made once: deleting it on the page keeps the row (`file = null`),
so it is not made again. A failure is a row `failed`, an e-mail and a banner, and is tried after the next scheduled
backup. ΑΡΙΑΔΝΗ's year packages are written from the database, not from these zips ([ARCHIVE.md](ARCHIVE.md)); a removed year's zip is kept (below).

**The page.** `#full-schedule` (on/off, time); `#tier-report` (`report()`): one row per tier, one cell per calendar
period, newest first: `ok` ✓ (a good scheduled backup kept for it; its time and check in the tooltip), `damaged` (its
check failed), `missing` ✗ (the period is over and none is kept), `pending` (its last backup time is still ahead),
`before` (over before `fullBackupSince`); plus a row of the year archives. `#years-table` (download, delete).
`#backup-space` (`space()`): full backups (per folder that still holds them, the store's size after its last backup,
plus every backup's database: a changed folder setting does not hide the old ones; review of R6r), year archives,
daily archives, total. The drives' free space is in the card below it (P21, owner 2026-12-16, revising «no automatic check» of 2026-12-04): see «How it works: the drives' free space (P21)».

**Told.** E-mails as R6q for each scheduled backup; `sendYear()` for a year archive; `ScheduledFullBackups::alert()`
(after the daily and full ones): a failed year archive (until «Το είδα»), or no scheduled backup asked for
`OVERDUE_MINUTES` (120) after its time (the scheduler is not running).

### How it works: restoring a full backup (R6s)

**Asked for.** *Επαναφορά* on a good backup's row (not one whose check failed, none while another restore waits or
runs) opens `#restore-confirm`: what is lost, that the application closes for everyone, that everyone signs in again.
`FullRestores::request()` needs the administrator's **password** (`App\Services\Auth\PasswordReconfirm`, Z35 P12: at most
5 wrong a minute, and 20 in 15 minutes together with the other re-checks of that administrator's password, e.g. a
year's detaching; the right one waits too; the penetration test guessed 25 in a few seconds) and the backup's **date typed**
(`dateOf()`, `d/m/Y`); it adds a `queued` row to `full_restores` (one at a time, in a transaction). A waiting restore
can be cancelled (`cancel()`, only while `queued`). The banner (`FullRestores::alert()`, first in the chain) tells the
administrators that the application will close.

**Done by the scheduler.** `backups:full` (every minute) calls `FullRestores::work()` before the scheduled backups: it
takes the daily backups' lock and the full backups' lock (`FullBackups::exclusively()`), claims the row with a
conditional `queued → running` update, and `perform()`s it in that process:

1. `check()`: the manifest readable; **not a newer version** (the manifest's `last_migration` must not sort after
   ours, `AppVersion::lastMigration()`); the database file and **every stored file re-hashed** against the manifest.
   A failure here changes nothing (status `failed`, «Δεν έγινε καμία αλλαγή»).
2. `artisan down` (the scheduler then skips every task; web requests get the 503 page).
3. A **safety backup** of the present state: `FullBackups::makeLocked('before-restore')` (the caller holds the lock).
   If it fails, `up`, nothing changed. Then `secure()` re-hashes **all of it** (review of R6s: a file reused unread
   from an earlier backup may point to a stored copy damaged without changing its size, and the restore may remove
   the good file): a damaged copy is made again from the live file (unchanged: the application is closed); one that
   cannot be made good stops here, nothing changed. The e-mail's recipients and office name (`BackupNotifier::audience()`)
   were read at the start, before any table could be dropped.
4. `keep()`: the backups' own records (`KEPT_TABLES`: `full_backups`, `full_restores`, `daily_backups`,
   `year_archives`) and settings (`KEPT_SETTINGS`: `dailyBackup*`, `fullBackup*`, `fullKeep*`, `yearArchive`) as they
   are now, taken **once, before any load** (a roll-back puts back the same). `apply()`: `DatabaseBackup::load()`
   (every table dropped, the dump streamed into the `mysql` client), `migrate --force` to this version, the kept rows
   and settings put back, `sessions` emptied and every `remember_token` cleared (everyone signs in again, also with «Να με θυμάσαι»; review of R6s). The inbox's «already registered» marks (`InboxClaims`, in the cache) are forgotten (`forgetAll()`: a generation in their keys, per database), so an e-mail whose protocol the restore removed can be registered again.
5. `restoreFiles()`: each manifest file copied from the store unless the live one already has its hash (a temporary
   name, re-hashed, renamed; its mtime left as now, not the backup's — review of R6s: an older one would let the next
   backup take it for the safety backup's version, unread); every file of `listFiles()` the manifest does not have removed; `stamped/`
   emptied (stamped copies are named by attachment id, which may now be another file's).
6. `artisan up`; status `ok`; e-mail (`sendRestore()`, always, also on success); the banner until «Το είδα».

**On a failure after step 3:** the safety backup is applied the same way (with the same kept records; nothing in the
roll-back needs a table of the half-replaced database: the progress line is best-effort, the safety backup's version is
not checked, the result is recorded if possible and always e-mailed; review of R6s), `up`, status
`rolled_back` with the reason. If that fails too, the application **stays closed** (its data may be half-replaced),
status `failed`, the message gives `./ops.sh restore-full --recover <the safety backup's folder>`. A row still
`running` when no lock is held was cut off (server off): `failed`, with advice to check the application.

**The emergency restore** (review of R6s: the database may have no table left): `backups:restore --recover=<folder>`
(`FullRestores::recover()`) reads nothing from the database first. The manifest is read from the folder, the store is
`dirname(folder, 2)`, and every file and the dump are re-hashed. Under the same two locks it runs `down`, `load()`,
`migrate`, then `signEveryoneOut()` and `restoreFiles()`, then `up`. There is no safety backup and nothing is kept: the backup's own records are loaded. Its own
row, still `running` and without a name in its dump, is completed from the manifest, and a restore left `running`/`queued` is
marked `failed` («…από τον υπεύθυνο του διακομιστή…»). Full backups made after it stay in their folders, not listed. `php artisan` boots with no table
(the provider's read is guarded).
It is also **the way to rebuild a new machine** from the `full-backups` folder alone (P08, owner 2026-12-09): an empty
installation (no table, no file), the folder copied in anywhere the container sees (`OFFSITE_BACKUP_DIR`, so
`/mnt/offsite/full-backups/copies/<name>`); the backup's row is inserted with its new `directory`
(`FullRestoreTest::test_a_whole_new_machine_is_rebuilt_from_a_copy_of_the_full_backups_folder`; the manual's
[A whole new PC from the application's full backups](manual/sysops/backups-and-restore.md#a-whole-new-pc-from-the-applications-full-backups)).
It does not compare the backup's `app_commit` / `last_migration` with the code, as `performNow()` does: the manual says
to install the same version or a newer one.

**The system operator.** `./ops.sh restore-full` lists the good full backups (`backups:restore --list`); with a name,
after «yes», runs `backups:restore <name>` as `www-data` (`FullRestores::performNow()`: the same steps and the same two
locks, in that process; if a backup or check holds them, the request is cancelled, not left for the scheduler). If the application does not start at all, the by-hand restore of the sysops manual (the manifest read with a
short script) remains.

### How it works: detached years (AR01c)

A year removed for good to the archive ΑΡΙΑΔΝΗ (docs/ARCHIVE.md; the step itself is AR01b) leaves the backups too:
the full backups' shared store lets go of its files (owner's choice b: the archive, and its second copy, are then the
only copy of them), and no restore brings it back.

- **Each file's year.** `FullBackups::yearsOfFiles()` maps every path an attachment row refers to (its file, the trash's
  place of it, where it came from) to the year of its protocol, live or deleted (`trashed_protocols`), attachments in
  the trash too; a path that rows of two years refer to, or a row of no known year, gives `null`. `make()` takes the map
  before and after the dump, and a file gets its year only when both agree (else `null`: never let go of). The manifest
  says `years_rule: 2`, `scope.detached_years` (removed years) and `scope.locked_years` (frozen, still in it).
  `FORMAT` stays 1: the keys are additive, and a new `FORMAT` would make every older backup unreadable.
- **The predicate** `DetachedYears::released($entry, $manifest, $removed)`: `years_rule ≥ 2`, the entry's year an
  integer, and in the table's removed years (never a ledger's). An entry is let go of only if, in that backup's own
  dump, its path belonged to that year alone; every restore of that dump deletes the year's rows again, so nothing of
  the restored database needs the file. Manifests written before AR01c release nothing (their files stay: safe, it only
  costs space).
- **`collect()`** keeps only entries that are not released (an object shared by content with any other entry stays),
  with all its refusals (a folder that cannot be listed, a manifest that cannot be read, a key missing, fewer manifests
  than known backups: nothing removed). The guard (`archive:detach`) runs it on every store when a year is removed and
  records `released_at` / `released_bytes`, or `release_error` (retried hourly).
- **Every reader of a manifest's files** uses `DetachedYears::filterManifest()` (released entries out, `released:
  {year: count}` added): the check (`verify()`: not a problem), the restore's check, its safety-backup check, the
  restore of the files, the recovery, the test restore's file check, the export (its `manifest.json` and README name the
  years). The standalone converters (P06) cannot call it and apply the same rule themselves: the removed years from
  `<full-backups>/detached-years.json` (state `removed`; the HMAC is not checked: it only hides, a forged ledger cannot
  bring anything back), only for `years_rule ≥ 2` and an integer year; the filtered `manifest.json` gets `released`. The year archive (`year-<Y>.zip`) takes entries by `year === Y`: a frozen year is not archived (`dueYears()`),
  and a removed year's zip is **kept** (owner, 2026-12-07).
- **Restores.** `detached_years` and `year_packages` are kept tables, `ariadneUrl` a kept setting. After the load and
  `migrate` and the kept tables, `DetachedYears::reapply()`: the ledgers merged (the backup's folder too), the rows of
  every removed year deleted again (`YearRemover::purgeRows()`, its canary), the paths of those rows not restored
  unless a remaining row refers to them; a locked year whose restored rows differ from its digest gets the error «Τα
  δεδομένα του έτους διαφέρουν από το πακέτο …» (the removal then refuses; nothing is reopened by itself); audit
  `year_reapplied` and an e-mail. The same in the roll-back (idempotent) and in `recover()` (which filters by the
  table's and the signed ledgers' removed years before its load). `ops.sh restore`, `restore-full`, `import-old` call
  `archive:detach --heal` before the application opens.
- **Refusals.** A restore is not asked for or done while a year is `lock_requested`, `locking`, `remove_requested`,
  `remove_checking` or `removing` («Γίνεται απόσπαση του έτους 2019· δοκιμάστε όταν τελειώσει.»; `recover()`, the emergency, does not wait).
  `FullBackups::work()` and `YearPackages::work()` do nothing while a removal is past its point of no return.
- **The monthly test restore**, after `migrate` on the scratch database, deletes the removed years' rows there as a
  restore does and checks none is left (`purge_check`), after the counts were taken; the year's attachments are
  reported apart (`detached_attachments`), its files counted as `released_files`.
- **What remains.** The *database dumps* of older backups and zips still hold the removed year's register rows (text, a
  few MB): immutable, some encrypted, they are not rewritten; every restore deletes those rows again. The page says so.
- **The page** (`#detached-years`, also in the new-backup confirmation and the full backup's e-mail): the removed years
  (not in the application or the backups, in ΑΡΙΑΔΝΗ: the folder and the link; the second copy is the administrators'
  job, ΑΡΙΑΔΝΗ checks it), the locked years still in the backups, a pending release; a link to *Παλαιά έτη*; «χωρίς
  2019» on backups made before the removal; «Τα αποσπασμένα έτη δεν επανέρχονται» in the restore's confirmation.

### How it works: the daily backup (R6p)

**Timing.** `schedule:work` runs `backups:daily` every minute (not in maintenance mode: `ops.sh` restores with the app
down). `DailyBackups::due()` lists the backup times to make: each day's `dailyBackupTime` after the last good run's
`window_to` (before the first good run: after `dailyBackupSince`), oldest first, at most `MAX_CATCH_UP` (31); never a time before
`dailyBackupSince` (written when the setting is turned on, so turning it on in the morning does not make yesterday's
at once). A time with `MAX_TRIES` (3) failures is left; one that failed less than `RETRY_MINUTES` (30) ago waits.
A cache lock (`daily-backup`) keeps one run at a time; a row still `running` after `STALE_MINUTES` is marked failed
(the server was switched off while writing).

**The window.** A run covers `(window_from, window_to]`: from the last good run's `window_to` (before the first good run: the start of the day it
was turned on, `DailyBackups::nextFrom()`, so a failed or missed first day is not lost; review of R6p; Z52, Codex review
R06: that first window includes its start, `[00:00, window_to]`, so a change at exactly 00:00:00 is in it; `run()` queries
from a second before while the stored `window_from` stays 00:00) to the day's backup time (a manual run: to now). So what is registered after the time goes into the next day, a
failed day's changes go into the next good run, and a manual run during the day leaves the rest to the evening's.

**Which protocols.** `DailyArchive::protocolsOf()`: `created_at` or `updated_at` in the window, or an `audit_log` row
with `protocol_id` in it (changes saved without touching `updated_at`, assignments), or an attachment created, changed
or trashed in it; deleted ones from `trashed_protocols.deleted_at` (their snapshot's fields and assignments, and their files and ΑΔΑ from the attachments' trash,
`TrashedProtocol::attachments()`: review of R6p). *Νέο* when `created_at` is
in the window, else *Αλλαγή*.

Files removed on their own in the period (`attachments.deleted_at` in the window, still in the trash) are copied too,
marked «(αφαιρέθηκε, στον κάδο)» in the CSV; any removed in the period that no protocol row took (its protocol deleted
after the period) get a row of their own, «Αφαιρέθηκαν συνημμένα (στον κάδο)» (review of R6p).

**The archive.** `daily-<Y-m-d>_<Hi>.zip` (`-2`, `-3` for a second one of the same minute), written as
`.<name>.partial` and renamed only after `close()` succeeded and the file reopens with `ZipArchive::CHECKCONS` holding
every entry. `protocols-<day>.csv`: UTF-8 with BOM, `;`, every field of `DailyArchive::COLUMNS`, cells through
`AuditHistory::csvText()` (Z17c: no formulas). Files: `attachments/<year>/<number>/<stored name>` (made unique in the archive, «name (2).ext»: a deleted protocol's
number may be given again the same day; names that are one on Windows are kept apart: capitals, and since Z41 also the
Greek final ς and a Mac's decomposed form, `FileNames::windowsKey()`, see FILES.md; test
`DailyBackupTest::test_names_one_on_windows_are_kept_apart_in_the_archive`), already-compressed
types stored, the others deflated; a row whose file is missing is counted (`missing_files`) and named in the CSV. No
database in it since R6q (its option `dailyBackupDatabase` is removed; `with_database` stays on the rows made before).

**The folder.** `dailyBackupDir` (else `storage/app/arxeio/backups/daily`). `BackupDestination::problem()` refuses
Windows paths, relative paths, `.`/`..`, `public/` and whatever it links to (`public/storage` → the public disk), `storage/app` or any folder holding it (review of R6q: the full backup leaves its own folder out, so it would leave out every file), the attachments' folders (compared as the disk resolves the path:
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

### How it works: the drives' free space (P21)

Owner, 2026-12-16: the containers cannot see the real free space of the server's drives (on Windows + WSL2, `/` is the
growable WSL disk of up to 1 TB), so the **host** measures them and the application reads the result.

- **The measurement**: `./ops.sh disk-report` (cron every 30 minutes and `@reboot`, installed by
  `./ops.sh disk-report --install`; one cron is enough, no Windows Task Scheduler) writes
  `storage/conf/host-disks.json` atomically: `{"format":1,"measured_at":"<UTC>","host":"wsl|linux","drives":[{"name",
  "mount","size","free","holds":[…]}]}`. On WSL every `/mnt/<letter>` drive, `holds` from Ubuntu's disk
  (`OPS_UBUNTU_DRIVE`), Docker's (`OPS_DOCKER_DRIVE`, from Docker Desktop's `CustomWslDistroDir`), `OFFSITE_BACKUP_DIR`
  and `ARCHIVE_DIR`; on Linux each filesystem once (by device), holding Docker's root, `storage/app`, the off-site and
  archive folders. `storage/conf` is outside `storage/app`: not in backups or restores; git-ignored.
- **The reader**: `App\Services\Disks\HostDisks`. `report()` (null: none; `broken`: unreadable), `fresh()` (measured
  within `STALE_MINUTES` 120), `stale()` (old **and** the scheduler's heartbeat alive, so a server switched off at night
  gives no false alarm), `freeFor($path)`: the free space of the drive behind an application path from a fresh report
  (`/mnt/offsite`, `/mnt/archive`, else the files' drive). `free($path)`, used by `InboxSync::free()`, `FullExports`
  and `YearPackages::folder()`, is the **smaller** of that and the live `disk_free_space()` (review of P21: a report up
  to two hours old must not hide a disk a download filled since; on WSL the live value is the growable WSL disk).
- **Cron lines**: `ops.sh` marks its two lines `# protocol-disk-report <folder>` and treats as its own only the lines
  that **end** with the whole marker (`own_cron`), so `/srv/protocol` never touches `/srv/protocol-rehearsal`'s
  (review of P21).
- **The levels**: `limits()` from the settings `diskWarnPercent` (default 20) and `diskDangerPercent` (10), each 1–90,
  the smaller one red. Besides the percent, `needed()` is the room the application needs on a drive (owner: «compensate
  … for the cases that the app's data take up X GBs»): twice the database where it is, a month of attachments where
  the files are, three full backups where `BackupDestination::fullRoot()` is, three daily archives where the daily
  folder is. Red when free < needed/2 or under the red percent; yellow when free < needed or under the warning percent.
- **The forecast** (owner: «a prediction … they should not rely solely on it»): `disks:record` (hourly at :23, the
  scheduler) keeps one row a day per drive (`disk_space_days`) and one of the application's sizes (`app_size_days`:
  database, attachments, full backups), 400 days. `rates()` = the fall of the drive's free space and the growth of the
  data the drive holds, by least squares over the last `WINDOW_DAYS` 30 (at least `MIN_DAYS` 7 days, spanning 6);
  `daysLeft()` takes the faster. Every text that shows it says it is an estimate.
- **Where it shows**: the card `#disk-space` on `/backups` (per drive: what it holds, free of size, the bar, the
  level's reason, the estimate; the note «μην βασίζεστε μόνο σε αυτήν»), and the banner for administrators
  (`HostDisks::alert()`, last in `daily-backup-alert`: red > stale > yellow > a forecast under `ALERT_DAYS` 30; no
  «Το είδα»: it leaves when there is room again).

### How it works: a backup no longer on the disk (Z57)

Owner, 2026-12-18: a backup whose files were deleted by hand, or whose disk is not connected, was listed as a good one.
`BackupPresence::check()` looks at the rows that say a file is there (full backups `ok` with a name and a folder, daily
backups with an `archive`, year archives `ok` with a `file`): each row's folder (`directory`) is asked once; one missing,
or empty (an unmounted disk leaves its empty mount point; `FilesystemIterator::valid()`), is **unreachable** for all its
rows, unless it holds the application's mark `.theseas-backups` (`BackupPresence::MARKER`: written by `DailyArchive::write()`,
`YearArchives` and by the check while the folder holds files; CI of Z57: the last zip of a folder deleted by hand left it
empty, not unplugged); otherwise a full backup without its folder `copies/<name>`, an archive without its zip, is **missing**. Only
`is_dir` / `is_file` and a folder's first entry; cached `TTL` (10 s) under a key made of the rows themselves, so a new,
deleted or moved row is checked at once and the page's 5 s poll (or the banner on every page) asks the disk at most
every 10 s. The check **changes no row**. On the page (`$absent`): the row's badge (`BackupPresence::LABELS`:
*δεν βρέθηκε στον δίσκο* / *ο δίσκος/φάκελος δεν είναι διαθέσιμος*, `data-absent`), no *Λήψη* / *Έλεγχος* /
*Επαναφορά* / *Εξαγωγή*; the tiers' badges from `kept()` without them, `report($now, $absentIds)` without them (their
period is not ✓), `space($absent)` without their databases; the shared store of a folder that is there counts as measured last, also by a
backup now missing (review of Z57: a copy deleted by hand leaves the store), a folder not available counts nothing.
*Διαγραφή* stays for a missing one (`FullBackups::delete()` with its folder gone; `deleteArchive()`, `YearArchives::delete()`
forget it), and is refused for an unreachable one (`BackupPage::unavailable()`, checked anew: its row would go while its
files are still on the disk that is away). `prune()` is unchanged. The banner `BackupPresence::alert()` is the last of
`partials/daily-backup-alert` (warning, no *Το είδα*: it goes when the disk is back or the rows are deleted).

### How it works: one job at a time (Z47)

Owner, 2026-12-14: with the server off at night or at weekends, several jobs wait at once when it is on again outside
the working hours; they must run one after the other. `App\Support\ScheduledJobs`: one cache lock (`key()`, named after
the database like the heartbeat, `LOCK_SECONDS` 12 h) and a fixed `ORDER`: `daily-backup` → `full-backup` →
`restore-test` → `cleanup` → `file-check` (A15, [CHECKS.md](CHECKS.md): up to 20 minutes, stops when a backup waits). `run($job, $work)` runs `$work` holding the lock, and not at all (null) while the lock is
held or while a job earlier in the order is `waiting()` (due, or queued: `DailyBackups::due()`,
`ScheduledFullBackups::due()` or a queued `FullBackup`, `RestoreTests::due()` or a queued `RestoreTest`; never during
the working hours). The scheduler tries again the next minute.
- In the turn: `DailyBackups::runDue()` (all of it), `ScheduledFullBackups::run()` (only `FullBackups::work()`: the
  request is made at once, so the page shows it waiting and `alert()` does not call it «not made»),
  `RestoreTests::run()` (only `work()`, likewise), `PurgeTrashDaily::runOnce()` (the claim and the purge; not its
  turn: the date stays unclaimed). In `routes/console.php`, the hourly `daily-cleanup` waits for `$cleanupsTurn` (Z53:
  the scheduler's only way to the clean-up; `attachments:purge-trash` and `audit:purge` are no longer scheduled),
  `logs:prune` (now hourly at :17: 03:17 never came on a server off at night) for a free turn.
- Not in it: what an administrator asks for «now» in this process (`DailyBackups::runNow()`, `FullBackups::makeNow()`,
  `RestoreTests::runNow()`), the restore from the page, the year packages, the detach steps and the exports (these
  already wait for the full backups' lock), the mail jobs.
- `DailyBackups::alert()`: a daily backup waiting for another job (the lock held, the scheduler alive) is not «not made».
- A run cut off (the server switched off: «Διακόπηκε πριν ολοκληρωθεί», `ScheduledJobs::CUT_OFF`) twice in a row:
  `ScheduledJobs::cutOffAdvice()` adds to the failure banner of `DailyBackups::alert()`, `FullBackups::alert()` (scheduled
  kinds only) and `RestoreTests::alert()` that the server may be switched off before it finishes.
- The test restore's catch-up (R6v said: at the same time on a later day): `RestoreTests::due()` gives `catch-up` on any
  later day; `run()` keeps the working hours. A server switched off every evening before 23:00 never ran one.

### The rules the code keeps (tests check them)

Full backup (`FullBackupTest`):
- Asked for on the page, one at a time, made by the scheduler; the database and every file but the backups and the
  stamped copies; each file's year; `.env` not in it, said on the page (`…made_by_the_scheduler_with_the_database_and_every_file`).
- Each file once; a new backup copies only the new ones (`…kept_once…`); a changed file is a new version and the older
  backup keeps the old one (`…changed_file…`).
- Deleting keeps what other backups need (`…keeps_the_files_other_backups_need`); a damaged manifest stops the clean-up.
- Z33 (C26): a backup's folder, a cut-off backup's `.partial` and an export's `.partial` are removed through
  `FullBackups::removeInside()`: a link is removed as a link, never followed (`File::deleteDirectory()` empties the
  target of a link given to it), and a folder that resolves outside the backups' folder is refused
  (`…deleting_never_follows_a_link_planted_in_the_backups_folder`).
- A file moved to the trash after the dump is kept at its old path (`…moved_to_the_trash_after_the_database_copy…`); a
  damaged stored copy is replaced from the disk (`…damaged_stored_copy…`); an unreadable file fails the backup
  (`…unreadable_file…`).
- The check finds damage and tells it (`…tells_damage`); a failure leaves nothing half-written and is told
  (`…nothing_half_written…`); no fall-back to the same disk (`…without_a_copy_on_the_same_disk`); a run cut off is
  closed (`…cut_off…`); the schedule (`…the_command_and_the_schedule`).
- R6t (`CancelFullBackupTest`): a waiting backup is cancelled at once and never made, no e-mail or banner
  (`…waiting_is_cancelled_at_once…`); one being made stops at its next step with nothing half-written
  (`…stops_at_its_next_step…`); with nobody at work it is closed at once, cut off while cancelled is «cancelled»
  (`…closed_at_once`); a check goes back to «not checked», a late cancel does not stop the next check
  (`…check_is_cancelled…`); review: a check is claimed by a conditional queued → running update (`…as_the_scheduler_reads_it…`)
  and the cancel is looked at after the database is read and before the result is saved (`…while_the_database_is_read…`);
  flags are cleared by query (a model read before the cancel has none in memory); a cancelled scheduled one is not asked for again (`…not_asked_for_again`); the page tells a
  scheduler that does not run, the heartbeat every minute (`…scheduler_is_not_running`, `…beats_every_minute`); another
  application's scheduler sharing the cache folder does not count (`…another_applications_scheduler_does_not_count`).
- The database-only copies are gone (`BackupTest::test_the_database_only_copies_are_gone`); the dump is complete and
  checked (`BackupTest`).

Scheduled full backups (`ScheduledFullBackupTest`):
- At its time, once, not before it was turned on (`…made_at_its_time_once…`); one made up after the server was off
  (`…made_once_when_it_is_on_again`); a failure retried after 30 minutes, three times (`…retried…`).
- The tiers keep 7 days, 4 weeks, 12 months and every year, the newest of each period, counting periods with a backup
  (`…keep_7_days_4_weeks_12_months_and_every_year`); the others deleted after a scheduled backup, manual ones kept
  (`…manual_ones_stay`).
- A closed year's archive: its files only, the database, the manifest, once; deleted, not made again
  (`…gets_its_archive_once…`); the year in use decides (`…year_in_use_decides…`).
- The report and the space (`…reports_the_tiers_and_the_space`); the «not made» warning (`…not_made_shows_a_warning`);
  the settings, yearly for ever by default (`…settings_and_when_it_was_turned_on`).

Restore (`FullRestoreTest`, without RefreshDatabase: a restore drops and loads tables):
- The database and the files as at the backup, a file it did not have removed, the stamped copies emptied, the
  backups' records and settings kept, the safety backup holding the state before, open again, sessions ended
  (`…database_and_the_files_go_back…`).
- Only with the password and the date, one at a time, not a backup whose check failed (`…password_and_the_date`).
- Z35 (P12): wrong passwords limited, the right one waits too, shared with YearDetach, the wait shown under the password
  (`PasswordReconfirmTest`).
- A damaged backup or one of a newer version refused before anything changes (`…damaged_backup…`, `…newer_version…`).
- Z33 (C24, C11): `readManifest()` takes a manifest as damaged when an entry's path leaves `storage/app` (`..`, `.`,
  absolute; `FullBackupExport::safePath()`, the export's and the converters' rule) or lies in what a backup leaves out
  (`EXCLUDED`: the backups' own folder, `stamped/`, `livewire-tmp/`). Every reader goes through it, so a restore, the
  check, the test restore and the export refuse such a backup before anything changes; a restore wrote
  `storage/app/<path>` as it came, so one planted on the backups' disk could write a compiled view (code run as
  www-data) (`…manifest_path_outside_the_files_folder…`).
- Z33 (C24, C25, C11): the manifest's own SHA-256 (of its JSON, encrypted or not) is kept in the backup's row when it
  is made (`full_backups.manifest_sha256`). `FullBackups::manifestOf($backup)` reads it only when it still matches,
  and every reader of a backup that has a row goes through it: the restore and its safety backup, the check, the test
  restore, the export, the year archive, the next backup's reuse of unchanged files and the year detach. A manifest
  changed on the backups' disk (a dump and its hash replaced, an entry added, a plain `manifest.json` put next to an
  encrypted backup's) is refused with «άλλαξε μετά τη δημιουργία του» before anything is read or loaded
  (`…manifest_changed_after_the_backup_was_made…`). A backup made before has null: not compared, only its paths are
  checked. The emergency restore by folder (`--recover`, no row) and the clean-up's scan read the folder as it is.
- Z33 (C25): `DatabaseBackup::load()` runs the `mysql` client with `--binary-mode`: the dump is SQL only, the client's
  own commands (`\! <shell command>`, `\. <file>`, `system`) are not run (`…dump_cannot_run_mysql_client_commands`).
- A failure while replacing puts the state before back (`…puts_the_state_before_back`).
- The page: confirm, cancel, banner, administrators only (`…confirms_cancels_and_tells`); the command and a restore
  cut off (`…system_operator_and_a_restore_cut_off`). `tests/shell/ops-sh.test.sh`: `restore-full`.

Detached years (AR01c; `FullBackupDetachedTest`, `FullRestoreDetachedTest`, `RestoreTestDetachedTest`, `BackupPageDetachedTest`):
- Each file's year by years_rule 2, deleted protocols' files too, a path of two years null, FORMAT still 1
  (`…manifest_years_cover_trashed_protocols_files…`); `collect()` lets go only of years_rule-2 entries of a removed year,
  never one shared by content, a null year or an older manifest's (`…collect_releases_only_year_entries…`), nothing
  when a manifest cannot be read (`…releases_nothing_when_a_manifest_is_unreadable…`).
- An older backup's check passes, the export leaves the year's files out and names it (`…verify_of_an_older_backup…`,
  `…export_of_an_older_backup…`); a frozen year is not archived, a removed year's zip is kept (`…year_archive…`); no
  backup or package while a removal is half-way (`…wait_while_a_year_is_removing`).
- A restore of a backup from before the removal: no row or file of the year back, the other years as in the backup, a
  path another year needs restored, the record kept, `year_reapplied` (`…does_not_bring_a_removed_year_back`); the
  roll-back too; the recovery with an empty table trusts a signed ledger whose package matches, a forged one only hides;
  a locked year stays locked and gets the digest error; no restore while a step is active; `--heal` after a raw load.
- The test restore of a backup from before the removal passes and checks the purge on the scratch database.

Normal folders (P05 `FullBackupExportTest`, P06 `FullExportTest`, `BackupToolsTest`, `BackupConverterTest`):
- The export: every manifest entry under its name and time, checked, a damaged one stops it with nothing left, an
  existing folder never overwritten, two names folding into one both kept (`FullBackupExportTest`).
- Asked for on the page, written by the scheduler into `exports/<name>`, a second request refused
  (`…asked_for_on_the_page_written_by_the_scheduler…`); an encrypted backup written decrypted and the confirmation says
  so (`…encrypted_backup_is_written_out_decrypted…`); cancelled while waiting or while written, nothing left
  (`…cancelled_while_waiting_or_while_written`); a run cut off closed (`…one_left_running_is_closed…`); refused without
  room, a key, a good check, a database, or when already exported (`…refused_without_room…`); a failure's banner
  (`…failure_raises_a_banner_until_seen`); delete never outside its own folder (`…delete_removes_only_its_own…`);
  deleting the backup keeps the export, a restore keeps the rows (`…deleting_the_backup_leaves_its_export…`);
  administrators only (`…only_administrators`).
- Every backup has a README, an encrypted one too, saying only the page and `ops.sh` open it; the tools in the folder
  byte-identical to `resources/backup-tools`, brought up to date, never next to an old `plires`; older backups get one
  at the scheduler's next run, at most hourly; nothing else about the backups changes (`BackupToolsTest`);
  `BackupEncryptionTest`: the README is the one plain file of an encrypted backup and holds none of its secrets.
- The converter writes what `backups:export` writes (tree, bytes, times, database, manifest), leaves a removed year out
  the same way, refuses an encrypted backup with exit code 3 (`BackupConverterTest`, needs `python3`: skipped in the dev
  container, run in CI); 19 cases of its own in `tests/converter/test_convert.py` (`CONVERTER=py|pwsh|powershell|cmd`).

Daily backup (`DailyBackupTest`):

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
- Z33 (C29): the day's CSV is written in `storage/framework` (`DailyArchive::tempDir()`), never in `storage/app`,
  whose files every full backup holds: a run cut off (a «Αντίγραφο τώρα» whose request PHP-FPM ended) left a CSV of
  protocol data there (`…days_csv_is_made_outside_the_files_a_full_backup_holds`). «Αντίγραφο τώρα» and «Διαγραφή» of a
  full backup still run inside the page's request (PHP-FPM ends it after 200 s; a killed «Διαγραφή» keeps the
  `full-backup` lock up to 12 hours): moving them to the scheduler is left for later.
- The settings refuse a folder the app cannot use (`…check_the_folder…`); only administrators see, run, download,
  delete (`…makes_one_now`, `RouteAccessTest` snapshot).
- The schedule is every minute and skips maintenance mode (`…not_during_maintenance`).

### Before changing it

- Full backup: a new long step in `make()` or `verify()` calls `stopIfCancelled()` so «Ακύρωση» stays prompt (R6t); a
  new final status must be left out of `busy()` and kept out of `alert()`.
- Full backup: nothing but `FileStore::collect()` removes a store file, and only under the lock with every manifest of
  the store read; a new kind of file under `storage/app` that must not be backed up goes into `FullBackups::NOT_COPIED` (R5zj; never into `EXCLUDED`: `manifestOf()` refuses a backup that names such a path, so older backups holding it could no longer be restored)
  (and ops.sh's `--exclude` if it is large). A change to the manifest that older readers cannot ignore raises `FORMAT`
  (R6s and AR01 read it); an additive key (AR01c's `years_rule`, `scope.*`) does not.
- AR01c: a new reader of a manifest's files uses `DetachedYears::filterManifest()` (a removed year's files are gone from
  the store); only the table's `removed()` decides what is let go of, never a ledger; a new table that records the
  detached years or the archive is kept across restores (`KEPT_TABLES`).
- Restore: `DatabaseBackup::load()` drops every table of the application's connection before loading; a check that
  loads a backup elsewhere (R6v's test restore) must use a scratch database and connection. A new table that belongs
  to the backups themselves goes into `FullRestores::KEPT_TABLES`, a new backup setting must match `KEPT_SETTINGS`.
- `keep()` / `putBack()` are also `./ops.sh restore`'s (`backups:keep-records`, Z33 C27), which may run them on a
  database with no tables yet (a new PC) and, after `update --back`, as the older code with a newer version's rows.
  So: «nothing to keep» (no backups' row in any table, or no table) is not «keep empty tables» — it keeps nothing and
  the loaded records stay (R5); a missing table is left out; `putBack()` replaces only the tables in the file, narrows
  each row to the table's current columns and runs as one transaction, so a failure leaves the loaded records (R6;
  `KeepBackupRecordsTest`). Keep these when changing either.
- The window logic is what guarantees nothing is lost: a change to `due()` or `run()` must keep `window_from` = the
  last good `window_to`.
- Timestamps are compared in the app's time zone (`APP_TIMEZONE`, the DB stores local times).
- The `scheduler` container runs as `www-data`, like PHP-FPM: files either side writes can be deleted by the other.
  Running `backups:daily` as root (`docker compose exec app …` without `-u www-data`) leaves root-owned folders.
- The backups' locks (`full-backup`, the daily one) live in the file cache, whose two hashed folders per key are made
  by whichever process comes first: a root `artisan migrate` (install.md step 5, ops.sh) takes `full-backup` through
  R6z's migration. `config/cache.php` gives the file store `'permission' => 0777` (folders and files open to www-data,
  as the logs' 0666, Z25), and ops.sh `open_cache` opens folders made before it after every root migrate (Z33, C22;
  `CacheLockPermissionsTest`, `ops-sh.test.sh`). `open_cache` is `chmod -R a+rwx`, not `a+rwX` (R7): with
  `'permission'` set, the store chmods a file whose mode is not exactly 0777 after every write, and only the owner may;
  a root file left at 0666 made www-data's `Cache::lock('full-backup')->get()` throw on every try. Without it the scheduler could never take the lock again: every full
  backup stayed *Σε αναμονή*, with no banner. Do not remove the setting or lower it below 0777 (folders need the x bits).
- A new protocol column: add it to `DailyArchive::COLUMNS` (and a date column to `DATES`).
- No change to the production server before the move (CLAUDE.md): the container and `OFFSITE_BACKUP_DIR` come with the
  new version ([DEPLOYMENT.md](DEPLOYMENT.md)).
- Normal folders (P06): the converters in `resources/backup-tools/` read the manifest and the store without the
  application. A change to the backup's layout, the manifest (`database.file`, `files[]`, `years_rule`, `encryption`),
  the store's naming, `NAME_PATTERN`, `safePath()`, the released years' rule or the export's output must be made in
  `convert-to-folders.py` **and** `.ps1` too, with a case in `tests/converter/test_convert.py`; `BackupConverterTest`
  compares the Python one with `backups:export`. Keep them standard-library Python 3.8 and PowerShell 5.1 (no `??`,
  ternaries or `[Parameter()]`); the `.cmd` and `.ps1` stay CRLF (`.gitattributes`), the `.ps1` UTF-8 with BOM. A
  new file in `resources/backup-tools/` is copied next to every backup; nothing may read `exports/` or the tools back.

### Tests

- `tests/Feature/BackupPresenceTest.php` (Z57): deleted by hand (full, daily, year): marked, no tier, no ✓, no space,
  no row changed, the banner, *Διαγραφή* forgets; a folder not available (missing, empty mount point): said so, no
  *Διαγραφή*, refused; the 10-second cache and a new row checked at once. Browser `e2e/tests/backup-missing.spec.js`
  (a daily zip and a full backup's folder deleted in the app container; the second `@scheduler-a`).

- PHPUnit: `tests/Feature/HostDisksTest.php` (P21: report, levels, room needed, forecast, stale, record), `tests/Feature/ScheduledJobsTest.php` (Z47: the order after a weekend off, the turn, the cut-off advice),
  `tests/Feature/FullRestoreTest.php`, `tests/Feature/ScheduledFullBackupTest.php`, `tests/Feature/FullBackupTest.php`,
  `FullBackupExportTest.php` (P05), `FullExportTest.php`, `BackupToolsTest.php`, `BackupConverterTest.php` (P06), `DailyBackupTest.php` (time travel with `travelTo()`), `BackupTest.php`,
  `SettingsPageTest.php`, `RouteAccessTest.php`; `tests/shell/ops-sh.test.sh` (the store out of ops.sh's archive, the
  backups kept on restore).
- The converters: `tests/converter/test_convert.py` (`CONVERTER=py python3 tests/converter/test_convert.py -v`), CI job
  `converters` (ubuntu: python3 and pwsh; windows: python3, pwsh, Windows PowerShell 5.1 and the `.cmd`).
- Browser: `e2e/tests/backup.spec.js` (the full backup made by the scheduler, its database downloaded, checked,
  deleted; R6r: the settings, the report of the tiers and the space; R6t: cancelled from its row; the scheduler warning,
  skipped while the scheduler runs: stop `ep-dev-scheduler` to see it; P06: *Εξαγωγή σε φακέλους* written by the
  scheduler, then deleted), `disk-space.spec.js` (P21: the banner, the card, the limits), `daily-backup.spec.js` (settings, «Αντίγραφο τώρα», the zip, the e-mail in Mailpit).

**The test restore (R6v).** What it may and may not do:
- *Δοκιμαστική επαναφορά τώρα* is disabled, and `requestTest()` asks for nothing, while `RestoreTests::candidate()` (the
  backup `perform()` loads: newest OK with a name, its check not failed) is null; the note shows
  `BackupPage::NOTHING_TO_TEST` (P06, owner's question). The scheduled monthly test still runs and fails with what to do.
- **Never the live data.** The scratch database's name is the live one's plus `_restore_test`, refused if equal. It is
  dropped before and after every run, and on a cancel. Its connection is built from the default one with a
  `DATABASE_URL` resolved into its parts and removed (Laravel prefers the URL over `database`: inherited, it pointed at
  the live database; review of R6v), and `DatabaseBackup::load()` into any other connection first asks the server
  `SELECT DATABASE()`: it must be the connection's own and not the live one, before any table is dropped. The live database gets only the test's own row; the files are
  only read.
- **The right to create it.** The application's MySQL user has rights on its own database only. `GRANT ALL ON
  \`<db>_restore_test\`.*` is given by `docker/mysql/init` (new dev volumes: `laravel_`, `testing_`), `dev.sh up` /
  `real up` / `real load` (existing volumes), CI (`testing_restore_test`), `ops.sh restore-test` and `ops.sh import-old`
  (the server). Without it the run fails with the command to run (`createScratch()`: MySQL errors 1044 / 1045 / 1142).
- **`migrate` on the scratch database runs this version's migrations against an older dump.** A migration that acts
  outside its database must not act from there: R6z's folder rename returns at once on a `_restore_test` database, and
  it also cannot take the `full-backup` lock the test holds (`RestoreTestTest::test_the_scratch_databases_migrate_never_renames_the_live_backup_folders`).
- **The counts** come from the manifest (`counts.protocols`, `attachments`, `users`, `protocols_per_year`), taken
  just before and just after the dump (`FullBackups::rowCounts()`). `counts_exact` says they were equal, so they are
  the dump's own; only then does the test compare them, as loaded, before `migrate`. Otherwise (people worked during
  the dump, or a backup made before R6v) it records `counts_compared: false` and says so, instead of failing a good
  backup (review of R6v). An attachment row whose file is not in
  the backup is reported, not failed: it had no file in the application then.
- **Kept across a restore:** `restore_tests` (in `FullRestores::KEPT_TABLES`) and the `restoreTest*` settings
  (`KEPT_SETTINGS`).


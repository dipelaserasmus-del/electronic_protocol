# R6p — Daily backup of each day's protocols with their files

Date: 2026-12-03 22:15 (Greek time). Asked by the owner on 2026-12-03.

## What was asked

An optional backup that runs by itself every day, after the last user has left. It should keep a daily record against a
hardware or software failure:

- a **CSV** with the full contents of the day's protocols, **with their attachments**, in a **compressed archive**;
- the archives accessible to the administrators, with a **list per day** and some basic figures, next to the existing
  page at `/backups`;
- a **destination the administrator chooses** (off-site), else a folder inside the application;
- an option to include the **database**;
- the administrators **notified for each backup**, especially for an error;
- the server **may be off** at the time: make up for it afterwards;
- a comfortable time, chosen in the settings; a **new section in Ρυθμίσεις**;
- *Backup* renamed *Αντίγραφα ασφαλείας*.

The owner's answers to four questions: the CSV holds protocols **registered or changed** that day (and deleted ones);
the destination is **a folder the server can see** (USB disk, NAS share, cloud-sync folder); notification by
**e-mail and a message in the app**; a **`scheduler` container** runs it, so it runs at its time even when nobody uses
the application.

## What was there

Only *Διαχείριση → Backup*: a database copy (`.sql.gz`) made when an administrator clicked *Νέο αντίγραφο*, kept on
the server, without the files. Nothing in the Docker stack ran on a timer: the daily clean-ups ran on the first
signed-in request of the day.

## What changed

**For the administrator**

- *Ρυθμίσεις* has a new section **Αντίγραφα ασφαλείας** (under *Αρχεία*, after *Κάδος*):
  *Ημερήσιο αντίγραφο ασφαλείας* (off by default), *Ώρα του ημερήσιου αντιγράφου* (default **20:00**, every half
  hour from 12:00 to 23:30), *Μαζί και ολόκληρη η βάση δεδομένων*, *Φάκελος για τα αντίγραφα* (checked when saved:
  a Windows path, a relative path, `..`, the public folder or a folder the application cannot write to is refused
  with the reason), *Διατήρηση … για Ν ημέρες* (default 90, 0 = for ever), *Ειδοποίηση … με e-mail* (every backup /
  errors only).
- The page is now **Αντίγραφα ασφαλείας** (menu and title). On top, **Ημερήσια αντίγραφα**: a status line (on/off,
  time, next backup, folder), *Αντίγραφο τώρα*, and a row per backup with the day and the time it covers up to,
  *χειροκίνητο* / *καθυστερημένο*, the result, protocols new / changed / deleted, files (count, size, missing ones),
  the archive (*+ βάση*), size, *Λήψη* and *Διαγραφή*. Below, the database copies as before.
- Each archive `imerisio-<day>_<time>.zip` holds `protokolla-<day>.csv` (opens in Excel: every field, the state
  *Νέο* / *Αλλαγή* / *Διαγράφηκε*, assignments, who registered it, the ΑΔΑ, the list of its files),
  `synimmena/<year>/<number>/…` (all files of those protocols) and, if chosen, `vasi-dedomenon/…sql.gz`.
- **Nothing is lost between backups.** Each backup covers the changes since the previous good one. What is registered
  after the time goes into the next day's. If the server was off at the time, each missed day is made as soon as it is
  on again (*καθυστερημένο*). A failure is retried after 30 minutes, up to 3 times; its changes then go into the next
  good backup. If the chosen folder is unavailable, the archive is written to the application's folder and the
  administrators are told.
- **Notification:** one e-mail per run to every active administrator, with the figures of the list; «ΣΦΑΛΜΑ» in the
  subject on an error. Owner's follow-up (2026-12-03): each administrator turns these e-mails off for themselves under
  **⚙** of *Αντίγραφα ασφαλείας* (*E-mail για τα αντίγραφα ασφαλείας* → *Όχι*); on for every administrator until then. On an error, a red message on every page for the administrators until *Το είδα* or a later
  good backup. A yellow message if no backup was made two hours after its time (the scheduler is not running).

**For the system operator**

- A fourth container, **`scheduler`** (the same image, as `www-data`, `php artisan schedule:work`), starts with
  `docker compose up -d`. It also runs the nightly clean-ups now; the first-request clean-up stays as a second way in.
  During `ops.sh restore` / `export-old` the application is in maintenance mode, and the scheduler does nothing then.
- **`BACKUP_NOTIFY_EMAILS`** in `.env` (owner's follow-up): the system operator's address gets the same e-mails
  without an account in the application.
- **`OFFSITE_BACKUP_DIR`** in `.env`: a folder outside the PC (e.g. `/mnt/d/protocol-backups`), seen by the
  application as `/mnt/offsite`. `backups:daily --now` makes one by hand.

**Code:** `App\Services\Backups\DailyBackups` (timing, window, retries, retention, banner), `DailyArchive` (protocols
of the window, CSV, files, database, check of the zip), `BackupDestination`, `BackupNotifier`; model and table
`daily_backups`; command `backups:daily`; settings in `SettingsCatalog`; `BackupPage`, two routes
(`/downloadDailyBackup/{id}`, `POST /dailyBackupSeen/{id}`, administrators only); the banner partial;
`docker-compose*.yml`. Guide: [BACKUPS.md](../BACKUPS.md).

**Manual:** admin [backups](../manual/admin/backups.md) (rewritten), [settings](../manual/admin/settings.md#backups),
index and users (the menu's name); sysops [backups and restore](../manual/sysops/backups-and-restore.md) (the daily
backup, the folder off the PC, restoring from the archives), configuration (`OFFSITE_BACKUP_DIR`), daily operation,
install, commands, troubleshooting (*The daily backup was not made, or failed*), index, moving from the old version;
[DEPLOYMENT.md](../DEPLOYMENT.md) (four containers). Pictures retaken: `admin-backups`, `admin-menu`,
`admin-settings`; new `admin-settings-backups`.

## How it was verified

- **PHPUnit** `tests/Feature/DailyBackupTest.php` (19 tests, with time travel): each administrator's choice and
  `BACKUP_NOTIFY_EMAILS` (the one who turned it off gets nothing, an address once, a wrong address left out); off by default; the first backup is the
  first time after it is turned on; nothing before the time; the archive holds the new, the changed (also old protocols
  changed today) and the deleted, every field, every file, not the untouched ones, formulas kept as text; the e-mail to
  active administrators only, «Μόνο για σφάλματα»; later changes go to the next day; two missed days made when the
  server is on again, one e-mail for both; a failure: e-mail, banner, retry after 30 minutes, at most 3, cleared by a
  good one; a failed day's changes in the retry; the chosen folder, and the fallback when it is gone; the database
  inside and not left in the copies' list; retention; the «not made» warning; the banner for administrators only, «Το
  είδα»; the page's *Αντίγραφο τώρα*, download, delete, writers refused; the settings' folder checks and the time's
  range; the schedule every minute and not in maintenance mode; the menu's name. Updated: `SettingsPageTest`,
  `ModernLayoutTest`, `RouteAccessTest` (snapshot: the two new routes are `admin`). Full suite green.
- **Browser** `e2e/tests/daily-backup.spec.js`: the menu's new name; the settings section, a Windows path refused;
  turned on; a protocol with a file; *Αντίγραφο τώρα*; the row; the zip downloaded (CSV and file inside); a path in
  the address refused; the e-mail read back from Mailpit; delete. A second test: ⚙ → *Όχι*, kept after a reload. Also `backup.spec.js`, `settings.spec.js`,
  `settings-pages.spec.js`, `page-preferences.spec.js`, `security-headers.spec.js`, `modern-layout.spec.js` (R3g).
- **In the dev stack**: the `scheduler` container (as `www-data`) logs `backups:daily` every minute; a backup by hand
  made a 4 MB archive of the demo day.

Screenshots (`docs/reports/img/R6p/`):

![Settings section](img/R6p/r6p-settings.png)
![The page after «Αντίγραφο τώρα»](img/R6p/r6p-backups-page.png)
![The e-mail to the administrators](img/R6p/r6p-email.png)
![Each administrator's choice under ⚙](img/R6p/r6p-mail-preference.png)

## Review findings (Codex, PR #259)

- **Before the first good backup, earlier days could be left out** (P1, confirmed): with the first day failed three
  times, or the server off for the first days, the first good backup covered only its own day. Now, until a backup
  succeeds, every time since the setting was turned on is made and the window starts at the start of that day
  (`DailyBackups::nextFrom()`); tests `test_days_missed_before_the_first_good_backup_are_made_too` and the failure test
  (the failed first day's protocol is in the next good archive).
- **Missing files did not count as a problem** (P2, confirmed): an archive without some files was a plain success, so
  «Μόνο για σφάλματα» sent nothing and no banner showed. Now it sends the e-mail with «ΣΦΑΛΜΑ» and shows a yellow
  banner with the number of missing files (`test_missing_files_are_told`).
- **A deleted protocol's files were not copied** (P2, second review, confirmed): a protocol registered with files and
  deleted before the evening's backup had its row in the CSV but no files, so once the trash was emptied they were in
  no backup. Its files are now copied from the trash (`TrashedProtocol::attachments()`), the CSV lists them
  (`test_the_archive_holds_…`: the deleted protocol's file is in the zip).
- Third review (all confirmed, each with a test that fails without the fix):
  - **Two files with one name in the zip** (P2): a deleted protocol's number given again the same day, files of the
    same name: ZipArchive replaced the first and the check refused the whole backup, every retry too. Entry names are
    now unique («name (2).pdf») (`test_two_files_of_the_same_name_and_number_are_both_kept`).
  - **A deleted protocol's assignments and ΑΔΑ were blank** (P2): now taken from the trash's snapshot and its files.
  - **A folder under public/ written another way** (P2, security): `/var/www/html//public/x` or a link into `public/`
    passed the check, and nginx would serve the archives to anyone. The folder is now compared as the disk resolves it
    (doubled «/» collapsed, links followed), when saved and before each backup.
- Fourth review (both confirmed, each with a test that fails without the fix):
  - **A file removed on its own before the backup** (P2): uploaded and moved to the trash between two backups, its
    protocol still there, it was in no archive. Files removed in the period now come from the trash, marked
    «(αφαιρέθηκε, στον κάδο)» in the CSV (`test_a_file_removed_on_its_own_before_the_backup_is_kept`).
  - **`MYSQLDUMP_PATH` ignored by the daily backup** (P2): the container now makes every `DatabaseBackup` with it,
    the page's button too (`test_the_database_copy_uses_mysqldump_path`).
- Fifth review (confirmed): a file removed on its own **and then its protocol deleted** before the backup was still in
  no archive (the protocol's snapshot lists only the files trashed with it). Files of a deleted protocol removed in the
  period are copied too (`test_a_file_removed_on_its_own_before_the_backup_is_kept`, second half).
- Sixth review (both confirmed, each with a test that fails without the fix):
  - **A file removed on one missed day, its protocol deleted on the next, both caught up later**: in no archive. Now
    every file removed in the period that no protocol row took gets a row of its own («Αφαιρέθηκαν συνημμένα (στον
    κάδο)», its protocol's number and subject) and is copied
    (`test_a_removed_file_is_kept_when_its_protocol_goes_on_a_later_missed_day`).
  - **Old archives on an unplugged disk were forgotten**: removing old archives while the chosen disk was away cleared
    their names for good. Now a row keeps its name until its file is really deleted (folder there, delete succeeded)
    and it is tried again after the next backup (`test_old_archives_on_an_unplugged_disk_stay_listed`).
- Seventh review (both confirmed, each with a test that fails without the fix):
  - **A folder served through `public/storage`** (security): `storage/app/public/…` (Laravel's public disk, linked from
    `public/storage`) passed the check. The folder may not be inside the public disk or anything `public/` links to
    (`test_the_settings_check_the_folder…`).
  - **«Διαγραφή» that could not delete the file** (read-only disk) still forgot it and said it was deleted. Now the row
    keeps it and the page says why (`test_a_file_that_cannot_be_deleted_stays_listed`); the nightly clean-up uses the
    same rule (`DailyBackup::deleteArchive()`).
- Eighth review (confirmed): the **ΑΔΑ of a row removed on its own** in the period (also an ΑΔΑ-only row, which has
  no file) was not in the CSV. It is now in the *ΑΔΑ* column, marked «(αφαιρέθηκε)»
  (`test_a_file_removed_on_its_own_before_the_backup_is_kept`).
- CI on PHP 8.4 failed once in A13's `CheckPeriodTest` (not this task's code): the job crossed midnight, Greek time,
  during the test, so the page's «today» was a day after the test's. The test now stops the clock at noon.

## Owner actions

- Try it on 8080 (OWNER-TODO step below): turn it on, *Αντίγραφο τώρα*, open the zip and the CSV in Excel, see the
  e-mail in Mailpit (http://localhost:8025).
- At the move ([DEPLOYMENT.md](../DEPLOYMENT.md)): choose the folder off the PC for `OFFSITE_BACKUP_DIR` (an external
  disk, a NAS or a cloud-sync folder), then turn the daily backup on with `/mnt/offsite`; put the system operator's
  address in `BACKUP_NOTIFY_EMAILS`. Nothing changes on today's
  server.

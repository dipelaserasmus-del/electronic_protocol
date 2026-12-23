# Command-line tools

This page lists every tool the system operator and the administrator have **outside the application's pages**,
what each one does, and whether it changes data. All of them are typed in the **Ubuntu** window, in the code folder:

```bash
cd ~/electronic_protocol
```

| Tool | For | Example |
|---|---|---|
| [`./ops.sh`](#opssh-the-system-operators-tool) | whole jobs in one command: backup, restore, the update to a new version, the moves between the old and the new version, status | `./ops.sh backup` |
| [`php artisan …`](#the-applications-commands-php-artisan) | the application's own commands, one step each (through the `app` container) | `docker compose exec app php artisan migrate:status` |
| [`docker compose …`](#docker-compose-the-containers) | the four containers: start, stop, logs | `docker compose ps` |
| [`mysql`, `mysqldump`](#the-database-directly) | the database directly (inside the `db` container) | see below |

`./dev.sh` is the developers' tool for their own computers. **Never run it on the server.**

The administrator's tasks inside the application (users, settings, the in-app backup, the trash, logs) are in the
[administrator manual](../admin/index.md); nothing there needs a command line.

## `ops.sh`: the system operator's tool

Every command step by step, with examples and what its messages mean: [The `ops.sh` tool](ops-sh.md).
`./ops.sh help` prints the list with examples.

| Command | What it does | Changes data? |
|---|---|---|
| `./ops.sh status` | the containers, the code's version, database changes not applied yet, the last backups, the folder of Ubuntu's disk and every Windows drive's free space | no |
| `./ops.sh disk-report [--install \| --remove]` | measures every drive's free space for the application's *Αντίγραφα ασφαλείας* page; `--install` sets cron to measure every 30 minutes (once per server), `--remove` takes it away ([details](ops-sh.md#disk-report-the-drives-free-space)) | no (writes `storage/conf/host-disks.json`; `--install` the crontab) |
| `./ops.sh backup [folder]` | **everything**: database, files, `.env`, in `<folder>/protocol-backup-<date>_<time>` (default `~/protocol-backups`); checked | no (writes the backup) |
| `./ops.sh restore <backup folder>` | puts a backup back: database and files; backs up the present state first | **yes** (replaces) |
| `./ops.sh restore-full [name]` | puts an in-app full backup back (as *Επαναφορά* on the page): checked first, a safety backup, put back on a failure; without a name, the list. `--recover <folder>`: the emergency restore the failure's message gives when the roll-back failed too | **yes** (replaces) |
| `./ops.sh export-full [name] [folder]` | a full backup of the application written out as normal folders: `database.sql.gz` and `files/` with every file under its real name, each checked; without a name, the list (the same as *Εξαγωγή σε φακέλους* on the page, or the converter next to the backups: [details](backups-and-restore.md#normal-folders-without-the-application)) | no |
| `./ops.sh update [--again \| --back [folder]]` | a new version: shows what is new, asks «yes», closes the application, backs up, takes the code, the containers (image rebuilt if needed), PHP libraries, `migrate`, restart, opens ([Updates](updates.md)); `--again`: the steps once more after a failure; `--back [folder]`: back to the version before an update with that backup's data | no (closes the application for a few minutes); `--back` **yes** (replaces the data) |
| `./ops.sh cleanup [--keep <n>]` | deletes what piles up: the backups made before changes (all but the newest 3), a restore's old files and the `.env` copies after a week, the old server's copied files after a month, Docker's nameless images and build cache older than 30 days; lists it with sizes first, and ends with the space freed ([details](ops-sh.md#cleanup-what-piles-up)) | **yes** (deletes) |
| `./ops.sh backup-key [--new]` | the key of the encrypted full backups: made, written into `.env` (`BACKUP_KEY`) and shown once with its fingerprint; already there: only the fingerprint; `--new` replaces it (asks «yes»; the old one kept in `BACKUP_OLD_KEYS`) | writes `.env` |
| `./ops.sh restore-test` | gives the database user the right to create the test database (once), then checks the newest full backup in it (as *Δοκιμαστική επαναφορά τώρα*); the application does not change | no |
| `./ops.sh import-old <dump> <old storage/app>` | **old → new**: the old version's database (phpMyAdmin export: `.sql`, `.sql.gz` or `.zip`) and files replace the new version's; backs up first | **yes** (replaces) |
| `./ops.sh export-old [folder]` | **new → old**: closes the new version, backs it up, writes the database for the old version and copies the files, with the Windows steps | no (closes the application) |
| `./ops.sh help` | this list, with examples (also `-h`, `--help`); a mistyped command stops with «unknown command» | no |

- A command that replaces data asks you to type `yes`. Adding `--yes` answers it (only for scripts).
- Every command that replaces or closes makes a backup **first**, in `~/protocol-backups` (`before-update-…`,
  `before-back-…`, `before-restore-…`, `before-import-old-…`, `before-export-old-…`). Another folder: `OPS_BACKUP_DIR=/mnt/e ./ops.sh …`.
- A step that fails stops the command with a message that says what was done and what to do; the next steps do not
  run.

Where each one is explained step by step:

- backup and restore: [Backups and restore](backups-and-restore.md);
- old → new, the first time: [Move from the old version](moving-from-the-old-version.md);
- new → old and forward again: [Back to the old version](back-to-the-old-version.md).

## On Windows: compacting the virtual disks

`tools\windows\compact-wsl-disks.ps1`, in *PowerShell as administrator*, with the application down and Docker Desktop
quit: gives back to the Windows drive the space freed inside Ubuntu's and Docker's virtual disks (they only grow by
themselves). Changes no data. Options `-Distro <name>`, `-DockerDisk <path>`.
[Keep the data on another drive](data-on-another-drive.md#free-space-and-getting-it-back).

## On Windows: the office's names on a PC

`tools\windows\protokollo-hosts.cmd` (double-click; it asks for administrator rights and the server's address) or
`protokollo-hosts.ps1 -ServerAddress <address>` / `-Remove`: writes `theseus.protokollo.local` and
`ariadne.protokollo.local` into that PC's hosts file, so the names work without a DNS server or the internet.
[The office's names](lan-names.md).

## `docker compose`: the containers

| Command | What it does |
|---|---|
| `docker compose ps` | are `app`, `db`, `nginx`, `scheduler` running |
| `docker compose up -d` | start them (and create them after an update) |
| `docker compose stop` / `docker compose start` | stop / start them, keeping everything |
| `docker compose restart app scheduler` | restart the application and the timed jobs (after a change of `.env`) |
| `docker compose logs --tail 100 app` | the last lines of the application's output (`-f` to follow) |
| `docker compose exec app php artisan …` | an application command (below) |

**Never** `docker compose down -v`: `-v` deletes the database volume.

## The database directly

Normally not needed: `ops.sh backup` and `restore` do it. The passwords stay inside the `db` container:

```bash
# a copy of the database (the same as ops.sh backup's database.sql.gz)
docker compose exec -T db sh -c 'mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --quick --no-tablespaces --default-character-set=utf8mb4 "$MYSQL_DATABASE"' | gzip > protocol-db.sql.gz
# a MySQL console (to look only; type exit to leave)
docker compose exec db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" --default-character-set=utf8mb4 "$MYSQL_DATABASE"'
```

On the old server (XAMPP) the same tools are `C:\xampp\mysql\bin\mysql.exe` and `mysqldump.exe`, or phpMyAdmin at
`http://localhost/phpmyadmin`.

## The application's commands (`php artisan`)

In the Ubuntu window, in the code folder, through the `app` container:

```bash
cd ~/electronic_protocol
docker compose exec app php artisan <command>
```

For example `docker compose exec app php artisan migrate:status`. A path given to a command (such as
`local-data/stamp`) is inside the code folder.

To see every command with one line of help, or the help of one command:

```bash
docker compose exec app php artisan list
docker compose exec app php artisan help attachments:import
```

Commands run inside the container as `root`. After a command that writes files, give the rights back to the web
server:

```bash
docker compose exec app chmod -R a+rwX storage
```

Make a backup before any command marked **changes data** ([Backups and restore](backups-and-restore.md)).

## Summary

| Command | Changes data? | When |
|---|---|---|
| `about` | no | to see versions and settings |
| `migrate:status` | no | after an update |
| `migrate --force` | **yes** (tables) | after every update; after loading an old database |
| `migrate --force --seed` | **yes** | once, on a new empty installation |
| `migrate:adopt-legacy` | **yes** (records only) | once, after loading the old version's database |
| `key:generate --force` | **yes** (`.env`) | once, at installation |
| `attachments:import` | only with `--apply` | once, at the move from the old version |
| `attachments:fill-metadata` | **yes** (database) | after `attachments:import` |
| `attachments:check-files [--now] [--all]` | **yes** (the findings only) | run by the `scheduler` container once a day; `--now` to run it at once |
| `folders:glossary` | only with `--apply` | once, at the move from the old version |
| `stamp:import` | **yes**, except with `--preview` | to load the official stamp |
| `stamp:old` | only with `--apply` or `--none-stamped` | once, at the move from the old version |
| `legacy:export <file>` | no (writes the file) | the way back to the old version (`ops.sh export-old` runs it) |
| `folders:learn` | **yes** (the suggestions' model) | when *Προτεινόμενος φάκελος* should learn again |
| `folders:suggest-eval` | no | to measure the folder suggestions on this database |
| `attachments:pdf-report` | no | to see how much compressing the PDF attachments would save |
| `manual:build` | no (writes `public/manual`) | not needed on the server: the web pages of this manual come with each update (developers run it after a manual change) |
| `backups:full --now` | no (writes a backup) | a full backup now; without options the scheduler's work, every minute |
| `backups:daily --now` | no (writes a backup) | a daily backup now |
| `backups:key` | no | the fingerprint of the backups' key |
| `backups:restore`, `backups:export`, `backups:restore-test` | `backups:restore` **yes** (replaces) | run by `./ops.sh restore-full`, `export-full`, `restore-test`: use those |
| `backups:keep-records <file>` / `--put-back` | without `--put-back` no (writes `<file>`); `--put-back` **yes** (the in-app backups' records and settings) | run by `./ops.sh restore` (and `update --back`) before and after loading an older database, so the backups page keeps the backups made since: use those |
| `archive:packages` | no (writes the year packages) | run by the `scheduler` container every minute |
| `inbox:sync [--now]` | **yes** (moves waiting e-mails to their folder, downloads the Inbox) | run by the `scheduler` container every minute, when *Λήψη όλων των email στο παρασκήνιο* is on or e-mails wait to be moved; `--now`: without waiting for the next try. Only as `www-data`: `docker compose exec -u www-data app php artisan inbox:sync --now` |
| `receipts:retry [--now]` | **yes** (sends waiting receipts) | run by the `scheduler` container every minute while receipts wait; `--now` as above, also only as `www-data` |
| `forwards:send [--now]` | **yes** (sends the e-mails being forwarded) | run by the `scheduler` container every minute while e-mails wait on *Προωθήσεις*; only if an administrator turned forwarding on. `--now` as above, also only as `www-data` |
| `attachments:purge-trash` | **yes** (deletes for good) | the same work runs by itself once a day (the day's clean-up); by hand if needed |
| `audit:purge` | **yes** (deletes old history) | the same work runs by itself once a day (the day's clean-up); by hand if needed |
| `logs:prune` | **yes** (deletes log files older than `LOG_DAILY_DAYS`, 30 days) | runs by itself every hour outside the working hours; by hand if needed ([how long the logs are kept](daily-operation.md#how-long-the-logs-are-kept)) |
| `users:reset-2fa <username>` / `--all` | **yes** (removes the phone code) | a locked-out administrator lost the phone; everyone, after a new `APP_KEY` |
| `archive:check <package folder>` | no | to check a year package of the archive ΑΡΙΑΔΝΗ (`--quick`: sizes only) |
| `archive:detach --heal` | **yes** (deletes a removed year's rows/files again) | after loading a database by hand (`ops.sh restore`, `restore-full`, `import-old` run it) |
| `down` / `up` | no (the application closes / opens) | during a restore or long work |
| `config:clear` | no | only if someone ran `config:cache` |

## Information

- **`about`** — the Laravel and PHP versions, the environment, whether debug is on, the drivers in use.
- **`migrate:status`** — every database change of the code and whether it has been applied (*Ran*) or not
  (*Pending*).
- **`attachments:pdf-report [--dpi=200] [--quality=80] [--sample=300|all] [--min-percent=25] [--min-mb=1]`** — how
  much space compressing the PDF attachments would save, before anything like it exists. It counts the PDFs that must
  be left as they are (digitally signed or timestamped, encrypted, forms, PDF/A, …) and tries the scanned pictures of
  `--sample` PDFs at `--dpi` and JPEG `--quality`, in memory; the rest are estimated from them. Totals only (no
  names); it only reads the files and changes nothing. About a second per large scan tried.
- **`archive:check <folder> [--quick]`** — checks a year package where it is, without changing it (with `--quick`,
  sizes only). See [The archive of old years](old-years-archive.md#check-a-package-from-the-command-line).

## Installation and updates

- **`migrate --force`** — applies the database changes of a new version. It never deletes protocols. `--force` is
  needed because the server is in `production`.
- **`migrate --force --seed`** — on an **empty** database only: creates the tables, the five roles (*Διαχειριστής*,
  *Υπεύθυνος Πρωτοκόλλου*, *Αναθέτων*, *Συγγραφέας*, *Αναγνώστης*) and the default settings. Never on a database with data.
- **`migrate:adopt-legacy`** — for the old version's database, which was made without the list of applied changes.
  It marks the existing tables as already created, so that `migrate` adds only what is new. It does nothing on a
  database that already has that list, or on an empty one.
- **`key:generate --force`** — writes a new `APP_KEY` into `.env`. Everyone is signed out; no data is lost, but the
  phone codes (*Έλεγχος δύο βημάτων*) must be set up again: run `users:reset-2fa --all` afterwards.

## Moving from the old version

These commands are used once, in the order of [Move from the old version](moving-from-the-old-version.md).

- **`attachments:import <folder> [--apply] [--list]`** — copies the old server's attachment files into
  `storage/app`, to the places the database names. `<folder>` is the old server's `storage/app` folder (with `arxeio`
  inside), for example `local-data/server-files`. Without `--apply` it only counts what it would copy and what it
  cannot find. `--list` also prints the file names (private: do not send them to anyone). It never changes the
  source folder, and it keeps a file that is already in place.
- **`attachments:fill-metadata [--all]`** — writes into the database the size and the fingerprint (SHA-256) of each
  attachment file that has none. *Πιθανές διπλές καταχωρίσεις* uses them. `--all` measures every file again. The files
  are only read.
- **`attachments:check-files [--now] [--all]`** — looks for attachment files that are missing or changed on the disk; the findings are on
  [*Έλεγχοι πρωτοκόλλου*](../admin/checks.md#files-missing-or-changed-on-the-disk). The `scheduler` runs it once a day, outside the working
  hours. `--now` runs it at once; with `--all` it reads every file whole (long). It prints counts only and changes no file.
- **`folders:glossary [--apply] [--brief]`** — the folders' full descriptions and the agreed merges of folders (for
  example Φ.43 into Φ.46, with their files). Without `--apply` it only shows what it would do. `--brief` shows counts
  only. (`--docs` is for developers.)
- **`stamp:import <folder> [--preview]`** — loads the stamp's design (`template.json`) and picture (`emblem.png`) from
  the folder, for example `local-data/stamp`. It replaces the current stamp. `--preview` only draws it into
  `<folder>/preview.png`, so you can look at it first.
- **`stamp:old [--list] [--apply] [--none-stamped]`** — files saved by the old version with its stamp inside.
  Without options it only counts them; `--list` shows one line per file.
  - `--none-stamped`: the old server never stamped; no file is marked as stamped any more. No file is read or changed.
    This is the right choice for a server that never stamped.
  - `--apply`: takes the old stamp out of the PDF files (the files as they were are kept in
    `storage/app/stamp-originals`). Do not use it on a server that never stamped.

## The way back to the old version

- **`legacy:export <file> [--force]`** — writes the whole database as one SQL file that the old version (XAMPP,
  MariaDB 10.4) can load: the dates as the old version keeps them, the assignments as its text, the trashed files'
  paths as it expects, the settings it needs. The tables only the new version uses are kept for a move forward again.
  It only reads the database; the users can keep working. `<file>` is inside the code folder, for example
  `local-data/for-old-version.sql`; it is not replaced without `--force`. Normally `./ops.sh export-old` runs it, after
  closing the application and making a backup ([Back to the old version](back-to-the-old-version.md)).

## Folder suggestions and the manual

- **`folders:learn [--days=N | --all | --from=YYYY-MM-DD --to=YYYY-MM-DD]`** — *Προτεινόμενος φάκελος* learns from the
  protocols (the last 360 days unless told otherwise) and stores what it learned. The same as *Εκμάθηση τώρα* on the
  administrator's page.
- **`folders:suggest-eval [--test=25] [--from=…] [--to=…]`** — how often the suggestion would have been right on this
  database, and how long it takes. Totals only; changes nothing.
- **`manual:build`** — makes the web pages of this manual in `public/manual`. They are already built and come with the
  code at each *Update*; the first page's (sign-in) *Εγχειρίδιο χρήσης*, next to *Πληροφορίες*, opens them.

## Clean-ups and the backups

These run by themselves (see [Daily operation](daily-operation.md)). Run them by hand only to see their result at once.

- **`backups:full --now`** — makes a full backup now (the database and every file, each file once), in the folder of
  the backups, with the e-mail to the administrators; it may take long the first time. Without options it does, in this order:
  a restore asked for on the page (*Επαναφορά*); the scheduled full backup when it is due (*Προγραμματισμένο πλήρες
  αντίγραφο*, never during the working hours) and the full backups and checks asked for on *Αντίγραφα ασφαλείας*; a
  test restore that is due; an *Εξαγωγή σε φακέλους* asked for there (into `full-backups/exports/<name>`). The
  `scheduler` container runs this every minute; it also keeps
  the `README.txt` and the converters (`convert-to-folders.*`) next to the backups up to date. `--list`: the
  last five. As `www-data`: `docker compose exec -u www-data app php artisan backups:full --now`.

- **`backups:key`** — the fingerprint of the key of the encrypted full backups (`BACKUP_KEY`) and of the older ones
  (`BACKUP_OLD_KEYS`), never the key itself, and whether encryption is on: `docker compose exec app php artisan backups:key`.

- **`backups:daily --now`** — makes a daily backup now (as *Αντίγραφο τώρα* on *Αντίγραφα ασφαλείας*), with the
  e-mail to the administrators. Without `--now` it makes only the backups that are due, as the `scheduler` container
  does every minute. Run it as `www-data`, so the web pages can delete its files:
  `docker compose exec -u www-data app php artisan backups:daily --now`.

- **`archive:detach --heal`** — after a database was loaded by hand: a year moved for good to the archive ΑΡΙΑΔΝΗ
  leaves the application again (its rows; its files only when they are exactly the archive's), and the list of such
  years is printed. `./ops.sh restore`, `restore-full` and `import-old` run it. Without `--heal` it is what the
  `scheduler` container runs every minute. As `www-data`: `docker compose exec -u www-data app php artisan archive:detach --heal`.

- **`attachments:purge-trash`** — deletes for good the protocols and the attachment files that have been in the trash
  longer than *Ρυθμίσεις → Κάδος* allows. With 0 days it deletes nothing.
- **`audit:purge`** — removes the history entries older than `AUDIT_KEEP_DAYS`. With an empty value or 0 it removes
  nothing.

## Users

- **`users:reset-2fa <username>`** — removes the phone code (*Έλεγχος δύο βημάτων*) of one user, for example the only
  administrator who lost the phone and cannot sign in. Administrators reset other users on *Χρήστες*. If the code is
  required for that user, the next sign-in sets it up again.
- **`users:reset-2fa --all`** — the same for every user. Needed after a new `APP_KEY`: the codes' keys are stored
  encrypted with it, so the old ones can no longer be read.

```bash
docker compose exec app php artisan users:reset-2fa admin
```

## Maintenance

- **`down`** — closes the application: every page shows «Αυτή τη στιγμή η εφαρμογή δεν είναι διαθέσιμη. Εκτελούνται εργασίες συντήρησης.» (error 503). The commands keep working.
- **`up`** — opens it again.
- **`config:clear`** — removes a cached copy of the configuration. The server does not use one; run it only if
  someone ran `config:cache`, then `docker compose restart app`.
- **`tinker`** — a PHP console inside the application. It can change anything; use it only for a step written in this
  manual (for example a new password in [Troubleshooting](troubleshooting.md#sign-in-problems)).

## Never on the server

These commands delete or replace the database: **`migrate:fresh`**, **`migrate:refresh`**, **`migrate:reset`**,
**`migrate:rollback`**, **`db:wipe`**, and **`db:seed`** on a database with data. They exist for the developers'
copies only.

The same is true of the Docker command `docker compose down -v`, which deletes the database volume.

## See also

- [Move from the old version](moving-from-the-old-version.md)
- [Back to the old version](back-to-the-old-version.md)
- [Updates](updates.md)
- [Daily operation](daily-operation.md)
- [Backups and restore](backups-and-restore.md)

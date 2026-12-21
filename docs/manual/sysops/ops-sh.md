# `ops.sh`: the system operator's tool

`ops.sh` does the server's big jobs in one command each: back up everything, put a backup back, restore one of the
application's full backups, update to a new version, and move the data between the old version (XAMPP) and the new one. It checks each step,
stops at the first problem, and makes a backup of the present state before it replaces anything.

This page explains every command: when to use it, what it does step by step, what you will see, and what to check
afterwards. The short list of every command-line tool is [Command-line tools](commands.md).

`ops.sh` is for the **server**. `./dev.sh` is the developers' tool for their own computers: never run it on the
server.

## Before you start

1. Open the **Ubuntu** window (Start menu → *Ubuntu*) and go to the code folder:

   ```bash
   cd ~/electronic_protocol
   ```

2. Most commands need the application running. If `./ops.sh status` says «the application is not running», start it:

   ```bash
   docker compose up -d
   ```

3. To see the list of commands with examples, at any time:

   ```bash
   ./ops.sh help        # also: ./ops.sh -h, ./ops.sh --help, or just ./ops.sh
   ```

   A mistyped command (`./ops.sh bakup`) changes nothing. It prints the list and «STOPPED: unknown command».

### Windows drives and folders

In the Ubuntu window, Windows drives are under `/mnt`: `C:` is `/mnt/c`, an external disk `E:` is `/mnt/e`. A path
with spaces goes in quotes: `"/mnt/c/xampp/htdocs/my protocol/storage/app"`. From Windows Explorer the code folder is
`\\wsl$\Ubuntu\home\<your user>\electronic_protocol`.

If `/mnt/e` is empty after you plug the disk in, mount it once:

```bash
sudo mkdir -p /mnt/e
sudo mount -t drvfs E: /mnt/e
```

## The rules every command keeps

- **It asks first.** A command that replaces data says what will happen and waits for you to type `yes`. Anything
  else changes nothing.
- **It backs up first.** `restore`, `update --back`, `import-old` and `export-old` first make a backup of the present state in
  `~/protocol-backups` (`before-restore-…`, `before-back-…`, `before-import-old-…`, `before-export-old-…`). If something goes wrong, you
  have the state of just before.
- **It stops at the first problem.** The message starts with `STOPPED:` and says what was done, what was not, and what
  to do. The next steps do not run.
- **It closes the application while it replaces data.** The users see «Αυτή τη στιγμή η εφαρμογή δεν είναι διαθέσιμη. Εκτελούνται εργασίες συντήρησης.» and wait. The command opens it
  again at the end. If a command stops half-way, the application may stay closed on purpose: read the message first.
- **It never touches the old server.** The old version's folder is only read.

## Commands at a glance

| Command | When | Changes data? |
|---|---|---|
| [`status`](#status-is-everything-all-right) | any time: is it running, which version, the last backups, free space | no |
| [`backup [folder]`](#backup-everything-in-one-folder) | every week or month onto an external disk; before every update | no (writes a backup) |
| [`restore <backup folder>`](#restore-put-a-backup-back) | after an update gone wrong, a disk failure, a new PC | **yes**: replaces |
| [`restore-full [name]`](#restore-full-put-back-a-full-backup-of-the-application) | to put back one of the application's full backups from the command line | **yes**: replaces |
| [`restore-full --recover <folder>`](#restore-full---recover-the-emergency-restore) | only when a restore's message tells you to, or to rebuild a new PC from the full backups | **yes**: replaces |
| [`export-full [name] [folder]`](#export-full-a-full-backup-as-normal-folders) | to look something up in a backup, or hand it over, without the application | no |
| [`restore-test`](#restore-test-check-a-full-backup-without-changing-anything) | once on the server (it gives the right the monthly test needs); any time to check the newest full backup | no |
| [`backup-key [--new]`](#backup-key-the-key-of-the-encrypted-full-backups) | once, before the administrators turn on encrypted full backups; `--new` if the key may have leaked | writes `.env` |
| [`import-old <dump> <old files>`](#import-old-the-old-versions-data-into-the-new-one) | the move from the old version; forward again after a way back | **yes**: replaces |
| [`export-old [folder]`](#export-old-the-way-back-to-the-old-version) | the new version has a bug that stops the work | no, but **closes** the application |
| [`update [--again]`](#update-a-new-version) | a new version of the application exists | no, but **closes** the application for a few minutes (a backup first) |
| [`update --back [folder]`](#update-a-new-version) | an update went wrong: back to the version before it, with its backup's data | **yes**: replaces (a backup of now first) |
| [`cleanup [--keep <n>]`](#cleanup-what-piles-up) | every few months, or when `status` shows little free space | **yes**: deletes old backups made before changes and other leftovers |
| [`disk-report [--install\|--remove]`](#disk-report-the-drives-free-space) | once, so that the backups page shows the drives' free space (`--install`) | no (writes `storage/conf/host-disks.json` and this user's cron) |
| [`help`](#before-you-start) | the list with examples | no |

## `status`: is everything all right?

```bash
./ops.sh status
```

Changes nothing. It shows, in order:

1. **Containers**: `app`, `db`, `nginx` and `scheduler` should all say *running* (*Up*).
2. **Version**: the code's version and date, and the application's environment.
3. **Database changes not applied yet**: should say `none`. If it lists changes, run
   `docker compose exec app php artisan migrate --force` (see [Updates](updates.md)). On a new server whose
   database is still empty (after step 4 of [Move from the old version](moving-from-the-old-version.md), before `./ops.sh import-old`) it says
   instead:

   ```text
   all of them: the database is still empty (no tables yet).
     Expected on a new server before its data is loaded: ./ops.sh import-old (docs/DEPLOYMENT.md §5).
   ```

   That is expected there: `import-old` loads the data and applies the changes. Any other error (for example the
   database not answering) is shown in full, followed by `could not read the database's changes (the error above)`.
4. **Last backups**: the backups in `~/protocol-backups` (or `OPS_BACKUP_DIR`), newest first: the three newest of your
   own (`./ops.sh backup`) and the five newest made **before a change** (`before-update-…`, `before-back-…`,
   `before-restore-…`, `before-import-old-…`, `before-export-old-…`; and `backup-key`'s copy of `.env` in the code
   folder). Each line: its date and time, its size, what made it, its folder. Then how many there are of each:

   ```text
     2026-12-14 10:30  1.4G   before an update               /home/<you>/protocol-backups/before-update-2026-12-14_103000
     2026-12-06 21:00  1.3G   ./ops.sh backup                /home/<you>/protocol-backups/protocol-backup-2026-12-06_210000
     In all: 1 made by ./ops.sh backup, 6 made before changes (./ops.sh cleanup keeps the newest 3 of these).
   ```
5. **Last full backups in the application**: the ones made from the backups page or by the schedule. On an empty
   database: `none: the database is still empty`; if the database changes that create their table are not applied
   yet: `none: their table is not there yet (database changes not applied, see above)`. Any other error is shown in
   full, followed by `could not list them (the error above)`.
6. **Free space**:
   - which Windows folder holds Ubuntu's disk (`ext4.vhdx`), where the code, the attachments and the application's
     backups live;
   - the real free space of every Windows drive (`C:`, `E:`, …);
   - when the drives were last measured for the application, and whether cron keeps that up to date
     ([`disk-report`](#disk-report-the-drives-free-space)).

   Inside Ubuntu, `df` shows the virtual disk's maximum size (1 TB), not the drive's real space. Trust these lines
   instead. More in [Keep the data on another drive](data-on-another-drive.md).

Use it after every restart of the PC, after an update, and whenever something looks wrong.

## `backup`: everything in one folder

```bash
./ops.sh backup                           # into ~/protocol-backups
./ops.sh backup /mnt/e/protocol-backups   # straight onto an external disk (E:)
```

Changes nothing; the users can keep working meanwhile. It makes one folder, `protocol-backup-<date>_<time>`, with:

| File | What it holds |
|---|---|
| `database.sql.gz` | the whole database: protocols, users, folders, settings, history |
| `files.tar.gz` | `storage/app`: the attachments, the trash, the stamp, the logo, the daily backups (not the full backups' store: it is a backup already, and large) |
| `env.txt` | the `.env` file: the server's settings and **passwords**, readable only by you |
| `README.txt` | what it is, the code's version, the command that restores it |

It checks that the database copy is complete before it says *Done*, and lists the sizes. **This is the only backup
that holds `.env`**: the application's own backups do not.

Keep the folder private (it holds passwords). A backup that stays on the same PC does not survive the PC: copy it to
a disk that is kept elsewhere. More in [Backups and restore](backups-and-restore.md).

## `restore`: put a backup back

```bash
./ops.sh restore ~/protocol-backups/protocol-backup-2026-12-04_210000
```

Use it when the data must go back to the moment of a `./ops.sh backup`: an update gone wrong, a damaged database, a
new PC. Everything registered after that backup leaves the application.

What it does, after you type `yes`:

1. Checks that the backup's database file is not damaged, then closes the application.
2. **1/4** Makes a backup of the present state (`~/protocol-backups/before-restore-<date>_<time>`).
3. **2/4** Replaces the database with the backup's and brings it to the code's version. The list of the application's
   own backups (*Αντίγραφα ασφαλείας*) and their settings stay as they are now, as a restore from that page keeps them:
   the full backups made after that backup are still listed and can still be restored. On a new PC, whose database
   has no such list yet, the list and settings come from the backup (the old server's full backups, for example on the
   NAS, stay listed).
4. **3/4** Moves the present files aside to `storage/app-before-restore-<date>_<time>` and unpacks the backup's.
   The application's own backups (daily and full) stay as they are now, since they are newer.
5. **4/4** Opens the application.

Afterwards: sign in, open the list and two attachments. When all is well, delete the folder
`storage/app-before-restore-<date>_<time>`.

The backup's `env.txt` is **not** put back by itself. On a new PC, copy it as `.env` before starting the application
([Backups and restore → A whole new PC](backups-and-restore.md#a-whole-new-pc)).

## `restore-full`: put back a full backup of the application

The application makes its own **full backups** (the database and every file) from *Αντίγραφα ασφαλείας*, by hand or
on a schedule. An administrator restores one from that page (*Επαναφορά*). This command does the same from the
Ubuntu window:

```bash
./ops.sh restore-full                              # the list, newest first
./ops.sh restore-full full-2026-12-04_210000     # asks yes, then restores it
```

What it does, after `yes`, in this order:

1. Checks the backup: every file and the database against their fingerprints. It refuses a backup made by a newer
   version of the application. A failure here changes nothing.
2. Closes the application for everyone.
3. Makes a **safety backup** of the present state (listed as *πριν από επαναφορά* on the page) and checks it.
4. Replaces the database and the files with the backup's. The backups' own records and settings stay as they are now.
5. Signs everyone out (also «Να με θυμάσαι»), then opens the application.

If anything fails in step 4, it puts the safety backup back by itself and opens the application. The message says why.

It waits for nothing: if a backup or a check is running, it says «δοκιμάστε ξανά» (try again) and changes nothing.

Before you use it for real, tell the users and choose a time when nobody works. Details:
[Backups and restore → The full backup](backups-and-restore.md#the-full-backup-in-the-application).

### `restore-full --recover`: the emergency restore

Very rarely, a restore fails **and** putting the safety backup back fails too. The application then stays closed,
because its data may be half-replaced. The page's message and the administrators' e-mail give you the exact command,
with the safety backup's folder:

```bash
./ops.sh restore-full --recover /var/www/html/storage/app/arxeio/backups/full-backups/copies/full-2026-12-04_153012
```

Copy it as it is. The path is the one inside the `app` container, so don't change it to a Windows path. This restore
reads nothing from the database first. It checks the backup in that folder, loads it, puts its files back and opens
the application. It makes no safety backup, because the present state is the broken one. Full backups made after that
one stay in their folder but are no longer listed on the page.

First fix what caused the failure, for example a full disk (`./ops.sh status` → *Free space*).

The same command rebuilds a **whole new PC** from the application's full backups, on an empty installation:
[Backups and restore → A whole new PC from the application's full backups](backups-and-restore.md#a-whole-new-pc-from-the-applications-full-backups).

## `export-full`: a full backup as normal folders

The application keeps each file of its full backups only once, under a fingerprint instead of its name
([the layout](backups-and-restore.md#the-full-backup-in-the-application)). To look something up in a backup, or to
hand one over, write it out as an ordinary folder:

```bash
./ops.sh export-full                                               # the list, newest first
./ops.sh export-full full-2026-12-04_210000 /mnt/e/exports         # that backup, onto drive E:
```

It makes `<folder>/<backup name>/` with:

| What | What it holds |
|---|---|
| `database.sql.gz` | the whole database, as it was at that moment |
| `files/` | every file under its real path and name: `files/arxeio/<folder>/…` the attachments, `files/trash/…` the trash, `files/stamp/…`, `files/brand/…` |
| `manifest.json` | the backup's list: every file's path, SHA-256, size and protocol year |
| `README.txt` | what it is, the versions, the counts, and how to load the database into a separate database to look things up |

- **Checked:** every file is checked against the backup's list while it is copied. A damaged one stops the export
  with its name, and nothing is left in the folder.
- **Changes nothing:** nothing in the application changes. Backups wait for it to finish; if one is running, it says
  «δοκιμάστε ξανά».
- **Space:** it needs as much free space in the folder as the backup's files, since each file is written out in full.
  `./ops.sh status` → *Free space*.
- **Overwriting:** it never overwrites. If `<folder>/<backup name>` exists, it stops.
- **Same name, different capitals:** on a Windows drive, `Report.pdf` and `report.pdf` are the same name. When two
  files meet like that, the second is written as `report (2).pdf`, so nothing is lost. The command says how many, and
  `README.txt` lists each one with its real path.
- **Owner:** the folder is yours (your Ubuntu user), so you can move or delete it freely. It holds the protocols and
  their attachments, so keep it private.

**Two other ways to the same result**, when you are not at hand
([details](backups-and-restore.md#normal-folders-without-the-application)):

- **An administrator, on the page:** *Εξαγωγή σε φακέλους* on the backup's row. The scheduler writes it into
  `full-backups/exports/<backup name>` (next to the backups; an encrypted backup decrypted), and the page shows the
  folder; it is deleted there too.
- **Anyone with the backup disk, without the application:** the application keeps a `README.txt` and a converter in
  the `full-backups` folder: on Windows double-click `convert-to-folders.cmd`, elsewhere
  `python3 convert-to-folders.py [<backup name> <folder>]`. It writes what `export-full` writes, without Docker or the
  server. Not for an encrypted backup (exit code 3): the key is only in `.env`. Each backup's folder holds a
  `README.txt` with these commands for that backup.

To put a backup back into the application, use *Επαναφορά* on the page or `./ops.sh restore-full`, not this folder.
## `restore-test`: check a full backup without changing anything

```bash
./ops.sh restore-test
```

1. Gives the database user the right to create the test database `<DB_DATABASE>_restore_test`. It's needed once;
   repeating it is harmless.
2. Runs a test restore now, as *Δοκιμαστική επαναφορά τώρα* on the page does. The newest good full backup is loaded
   into that separate database, brought to this version and compared with its list; every file is checked; the test
   database is deleted.
3. Prints *εντάξει*, or the reason it failed (also on the page and by e-mail).

The application stays open and nothing in it changes. Run it once after installing, so the monthly test can work.
[Backups and restore → The test restore](backups-and-restore.md#the-test-restore-in-the-application).

## `backup-key`: the key of the encrypted full backups

```bash
./ops.sh backup-key          # make the key (once)
./ops.sh backup-key --new    # replace it (asks «yes»)
```

The administrators can have the full backups written **encrypted** (*Ρυθμίσεις → Αντίγραφα ασφαλείας → Κρυπτογράφηση
των πλήρων αντιγράφων*), for a backup folder others can reach: a NAS, a cloud-sync folder, a USB disk that may be lost.
They need a key on the server first; this command makes it.

1. Makes a random key of 44 characters and writes it into `.env` as `BACKUP_KEY` (the `.env` before the change is kept
   as `.env.before-backup-key-<date>`: delete it once you've checked).
2. Shows the key **once**, with its **fingerprint** (like `A1B2-C3D4-E5F6-0789`).
3. **Write the key down or print it, or keep it in a password manager (e.g. Bitwarden), with its fingerprint, apart
   from the server and never on the backup disk.** Without it nobody can read the encrypted backups, not even to
   restore them: if the server and its `.env` are lost and the key is nowhere else, the encrypted backups are lost too.
   On a new server, put the key back into `.env` (`BACKUP_KEY=…`) before restoring.

Run again, it only shows the fingerprint (the page and the settings show it too: compare it with the one written
down). `--new` makes a new key and keeps the old one in `BACKUP_OLD_KEYS`, so the backups made with it stay readable;
the next full backup copies every file once more under the new key. `./ops.sh backup` holds `.env`, so it holds the key
too: keep those backups private and apart from the backups' disk.

The application reads `.env` at every request: no restart is needed (if someone once ran `php artisan config:cache`, the command clears that cached copy, so the new key is used).

## `import-old`: the old version's data into the new one

```bash
./ops.sh import-old /mnt/c/move/protocol.sql "/mnt/c/xampp/htdocs/protocol/storage/app"
```

Two arguments:

- the old version's database, exported with **phpMyAdmin** (Export → Quick → SQL): `.sql`, `.sql.gz` or `.zip`;
- the old version's `storage\app` folder (the one with `arxeio` inside). It need not be under `C:\xampp\htdocs`:
  e.g. `/mnt/c/electronic_protocol/storage/app`. If `arxeio` (or `storage`) is a junction to another drive, that is
  fine: the copy (step 2/7) takes the files it points to. A folder already inside the code folder (e.g.
  `local-data/server-files`) is used as it is, without a copy, and must hold real folders, not links: `ops.sh` refuses
  a link there before changing anything.

Use it for the move, and to go forward again after a [way back](back-to-the-old-version.md). The new version's data is
**replaced** by the old version's.

What it does, after `yes`:

1. Closes the new version.
2. **1/7** Backs up the new version's present state (`before-import-old-…`).
3. **2/7** Copies the old files into `local-data/server-files`; the old folder is only read. A file name too long for
   Linux stops it here, with the name, before anything is loaded.
4. **3/7** Loads the old database.
5. **4/7** Brings its tables to the new version. Nothing is deleted.
6. **5/7** Puts every file in its place, by the database; measures them; matches the folders. The application's own
   backups are kept.
7. **6/7** Loads the stamp, if `local-data/stamp/template.json` is there, and checks the old stamps. The line
   «PDFs whose old stamp is taken out» must say 0.
8. **7/7** Opens the application.

Afterwards, run the checks of [Move from the old version, step 6](moving-from-the-old-version.md#6-checks-in-the-application).
The full procedure, with the rehearsal on port 8090, is in [Move from the old version](moving-from-the-old-version.md).

## `export-old`: the way back to the old version

```bash
./ops.sh export-old                  # into local-data/for-old-version-<date>_<time>
./ops.sh export-old /mnt/c/move      # onto C:, easy to reach from Windows
```

Use it only if a bug of the new version stops the work and the office must go back to the old version (XAMPP) with
the latest data.

What it does, after `yes`:

1. **Closes the new version.** Nobody can register from now on, so nothing is lost on the way.
2. **1/4** Backs it up (`before-export-old-…`).
3. **2/4** Writes the database in the old version's format (`protocol-for-old-version.sql`).
4. **3/4** Copies the files (`storage-app\arxeio` and `storage-app\trash`). It warns about any file name Windows
   cannot hold.
5. **4/4** Writes `README-for-old-version.txt` with the six steps to do on Windows, and prints the folder's Windows
   path.

The new version **stays closed**. Follow the README (the old database is backed up first, then loaded; the files
copied; Docker stopped; Apache started). To open the new version again instead:
`docker compose exec app php artisan up`. The whole way, and forward again, is in
[Back to the old version](back-to-the-old-version.md).

## `update`: a new version

```bash
./ops.sh update            # shows what is new, asks yes, then does it all
./ops.sh update --again    # the steps once more on the same code (after a failed update); never takes new code
./ops.sh update --back     # back to the version before the last update, with its backup's data
```

Checks that no code file was edited on the server, downloads the new version and lists what is new (with nothing new:
«Already the newest version», nothing changes). After `yes` it closes the application, makes a backup like `backup`
(`~/protocol-backups/before-update-<date>_<time>`), takes the new code, starts the containers (the image rebuilt when
the new version changed the `Dockerfile` or `docker/`), installs the PHP libraries, changes the database tables
(`migrate`), restarts `app` and `scheduler` and opens the application. The steps after the new code come from the new
`ops.sh`. A step that fails stops it with the application closed and prints the two ways on: `./ops.sh update --again`
after fixing the cause, or `./ops.sh update --back <the backup>`: a backup of now (`before-back-<date>_<time>`, made
before the code moves, so it names the version running now), then the code, the image, the PHP libraries and a
restart as the version before the update had them, then `restore` with that backup (`yes` first). Everything in
[Updates](updates.md).

## `cleanup`: what piles up

```bash
./ops.sh cleanup             # lists what it would delete, with sizes; asks yes; says what it freed
./ops.sh cleanup --keep 5    # keeps the newest 5 backups made before changes instead of 3
```

What `ops.sh` and the updates leave behind, which nothing else deletes:

| What | Deleted when | Made by |
|---|---|---|
| `~/protocol-backups/before-update-…`, `before-back-…`, `before-restore-…`, `before-import-old-…`, `before-export-old-…` | all but the newest 3 (by the date in the name), or `--keep <n>` | `update`, `update --back`, `restore`, `import-old`, `export-old` |
| `storage/app-before-restore-…` (the files as they were before a restore) | a week old | `restore`, or a restore by hand |
| `.env.before-backup-key-…` (the `.env` before a new key: passwords) | a week old | `backup-key` |
| `local-data/server-files` (the old server's files, copied in by the move) | a month old | `import-old` |
| Docker's images with no name (the ones an update's rebuild replaced), and its build cache older than 30 days | always | updates, security updates |

**Never touched:** your own `./ops.sh backup` folders (`protocol-backup-…`: delete the ones you no longer need by
hand), the application's data, its in-app backups (the scheduler keeps them by their tiers, and the administrators
delete them on the page) and the database's volume. A folder the containers wrote is deleted from inside the `app`
container; one it still cannot delete is listed as *NOT deleted*.

The list shows each folder's size and their `total` (`at least …` only when a folder could not be read whole), then
what Docker **will really delete**: the images with no name (how many, how big) and the build cache older than 30 days,
next to all of the build cache. The newer cache stays (it makes the next update's rebuild faster), so a big build
cache can free `0B` here: `docker builder prune -f` deletes all of it, if you must. At the end:

```text
Done. Freed in all: 1.3 GB (folders and files 98.0 MB, Docker 1.2 GB).
```

On Windows the space returns to the drive only after the virtual disks are compacted
([Free space, and getting it back](data-on-another-drive.md#free-space-and-getting-it-back)).

## `disk-report`: the drives' free space

```bash
./ops.sh disk-report --install   # once: measures now, then every 30 minutes and after each start-up
./ops.sh disk-report             # measures now and shows it
./ops.sh disk-report --remove    # no longer
```

The application cannot see the drives' real free space from inside its containers (on Windows its folder is on
Ubuntu's virtual disk, which always shows 1 TB). This command measures it here, on the server, and writes it to
`storage/conf/host-disks.json`, which the application reads: the administrators see it on *Αντίγραφα ασφαλείας*, with
a message when a drive runs low and an estimate of when it fills up ([Backups → Space](../admin/backups.md#space)).

- **What it measures.** On Windows (WSL): every Windows drive, and which one holds the database (Docker's disk: its
  *disk image location* in Docker Desktop's settings, else `C:`), the attachments and the application's backups
  (Ubuntu's disk), the backups' folder (`OFFSITE_BACKUP_DIR`) and the archive (`ARCHIVE_DIR`). On Linux: the
  filesystems of the same four, each once.
- **`--install`** measures once and shows it, then adds two lines to **this user's** cron (`crontab -l` shows them):
  every 30 minutes, and 90 seconds after the server starts. It writes the drives it found into the lines
  (`OPS_UBUNTU_DRIVE`, `OPS_DOCKER_DRIVE`): cron cannot ask Windows. Run it again after moving Ubuntu's or Docker's
  disk to another drive. Each code folder has its own lines, so a rehearsal copy next to the real one keeps its own.
  Run again, it changes nothing. The last run's messages are in `storage/logs/disk-report.log`.
- **Cron must run.** On WSL cron runs with systemd: if `--install` says `WARNING: cron is not running`, put the two
  lines `[boot]` and `systemd=true` in `/etc/wsl.conf` (`sudo nano /etc/wsl.conf`), run `wsl --shutdown` in Windows
  PowerShell, open Ubuntu again, then `sudo systemctl enable --now cron`. Ubuntu must keep running for cron to run:
  Docker Desktop's integration with Ubuntu keeps it running while Docker Desktop is open.
- **Windows' Task Scheduler** is not needed. Only on a WSL where cron cannot run, a task in it can run
  `wsl -d Ubuntu -- bash -lc "cd ~/electronic_protocol && ./ops.sh disk-report --quiet"` every 30 minutes instead.
- **`--remove`** takes the lines out. The last measurement stays; after two hours the page calls it old.

## Settings for the command

Put a setting in front of the command, on the same line:

| Setting | What it does | Example |
|---|---|---|
| `OPS_BACKUP_DIR` | the folder of the backups (default `~/protocol-backups`): where `backup` writes without a folder and where the backups **made before** each change go; `status`, `update --back` and `cleanup` look there. Give the same one every time | `OPS_BACKUP_DIR=/mnt/e/protocol-backups ./ops.sh restore …` |
| `--yes` or `OPS_YES=1` | answers `yes` for you: only for scripts, never by hand | `./ops.sh restore … --yes` |
| `OPS_WIN_DRIVES` | where `status` and `disk-report` look for the Windows drives (default `/mnt`) | rarely needed |
| `OPS_UBUNTU_DRIVE`, `OPS_DOCKER_DRIVE` | the drive letter (`c`, `e`, …) of Ubuntu's disk and of Docker's disk, for `disk-report`; `--install` writes them into the cron lines | rarely needed |
| `OPS_COMPOSE` | another `docker compose` command | developers only |
| `OPS_DOCKER` | another `docker` command (`cleanup`, the image clean-up of `update`) | developers only |

## Everyday situations

| Situation | What to do |
|---|---|
| Every week or month | plug in the external disk; `./ops.sh backup /mnt/e/protocol-backups`; unplug it and keep it elsewhere |
| A new version | `./ops.sh update` outside office hours ([Updates](updates.md)); it makes its own backup first |
| An update went wrong | fix the cause and `./ops.sh update --again`; or go back with its data: `./ops.sh update --back` (later `./ops.sh update` tries the newest again) |
| An administrator asks to go back to yesterday's full backup | they can do it on the page (*Επαναφορά*); or `./ops.sh restore-full`, then `./ops.sh restore-full <name>` |
| The application stays closed after a failed restore | the command in the message: `./ops.sh restore-full --recover <folder>` |
| The move from the old version | [Move from the old version](moving-from-the-old-version.md), with `./ops.sh import-old` |
| A bug stops the work: back to the old version | `./ops.sh export-old /mnt/c/move`, then its README |
| The administrators want encrypted full backups | `./ops.sh backup-key`; write the key down; they turn on *Κρυπτογράφηση των πλήρων αντιγράφων* |
| A new server, with encrypted full backups on the backup disk | put the written-down key into `.env` (`BACKUP_KEY=…`) before `restore-full` or `export-full` |
| Look up a document as it was in a backup, or hand a backup over | `./ops.sh export-full <name> /mnt/e/exports`, then open `files/` or load `database.sql.gz` into a separate database (`README.txt`) |
| An administrator wants a backup as ordinary folders | they click *Εξαγωγή σε φακέλους* on the page; the result is in `full-backups/exports/<name>`: copy it where they need it |
| Someone has the backup disk but no application (another PC, the server lost) | on Windows double-click `convert-to-folders.cmd` in its `full-backups` folder; Linux / macOS `python3 convert-to-folders.py` there ([details](backups-and-restore.md#normal-folders-without-the-application)); an encrypted backup needs the key on a server: `export-full` |
| Something looks wrong | `./ops.sh status`, then [Troubleshooting](troubleshooting.md) |
| The disk is getting full | `./ops.sh status` → *Free space*; `./ops.sh cleanup`; [Keep the data on another drive](data-on-another-drive.md) |
| The backups page says *Δεν υπάρχει ακόμη μέτρηση*, or that the measurement is old | `./ops.sh disk-report --install` (again); check that cron runs ([`disk-report`](#disk-report-the-drives-free-space)) |
| Every few months | `./ops.sh cleanup`: old backups made before changes, leftovers, old Docker images |

## Messages and what they mean

| Message | Meaning | What to do |
|---|---|---|
| `STOPPED: the application is not running` | the containers are stopped | `docker compose up -d`, then the command again |
| `STOPPED: nothing was changed (you did not type yes)` | you answered something other than `yes` | nothing; run it again if you meant it |
| `STOPPED: unknown command «…»` | a typing mistake | `./ops.sh help` |
| `STOPPED: the database copy is incomplete` | the backup's database copy did not finish | check the free space (`./ops.sh status`), then again |
| `STOPPED: the database did not load` | the file given has an error (shown above the message) | the application stays closed; fix the file, or restore the backup made before (`./ops.sh restore ~/protocol-backups/before-…`) |
| `STOPPED: some files could not be copied` (`import-old`) | a file name too long or not readable | rename that file on the old server; nothing was loaded |
| `STOPPED: files of the code were changed on the server` (`update`) | a code file was edited by hand; nothing was changed | `git checkout -- <file>` for each file listed (settings belong in `.env`), then again |
| `STOPPED: the code is on an older version chosen by hand` (`update`) | after a way back, the code is on an older commit | `git checkout master`, then `./ops.sh update` |
| `STOPPED: the database could not be changed for the new version` (`update`) | `migrate` failed (above); the application stays closed | fix the cause, `./ops.sh update --again`; or `./ops.sh update --back` |
| `error getting credentials … logon session does not exist`, then `WHY: Docker could not read the logins it keeps` and `STOPPED: the image could not be built` (`update`, over SSH) | the image build asks Docker Desktop's stored logins (Windows' Credential Manager), which a terminal opened over SSH with a key cannot reach | once: the empty Docker configuration in `~/.bashrc` ([Remote terminal](remote-terminal.md), [Updates](updates.md#if-a-step-fails)), then `./ops.sh update --again`; or that command in the server's own Ubuntu window |
| `STOPPED: the backup does not name a version this code folder has` (`update --back`) | the backup's `README.txt` has no `code version:`, or one this folder does not know | give the right `before-update-…` folder; else by hand: `git reset --hard <version>`, the steps of [By hand](updates.md#by-hand), `./ops.sh restore <folder>` |
| `a file changed while it was copied` (`backup`) | someone was working | nothing: the archive is still usable |
| `κρυπτογραφημένο με το κλειδί …, που δεν υπάρχει στο .env` (`restore-full`, `export-full`, `restore-test`) | the backup is encrypted and `.env` lacks its key | put that key into `.env` (`BACKUP_KEY`, or `BACKUP_OLD_KEYS` for an older one), then again |
| `δοκιμάστε ξανά` (`restore-full`) | a backup or a check of the application is running | wait a few minutes, then again |
| `WARNING: cron is not running` (`disk-report --install`) | the lines are written, but nothing runs them | start cron ([`disk-report`](#disk-report-the-drives-free-space)) |
| `STOPPED: the drive of Ubuntu's disk could not be found` (`disk-report --install`) | it was run where Windows cannot be asked (through `sudo`, or outside WSL's own window) | run it as yourself in the Ubuntu window |

## See also

- [Command-line tools](commands.md): every tool in one table, the `artisan` commands, `docker compose`.
- [Backups and restore](backups-and-restore.md): the three kinds of backup and how often.
- [Updates](updates.md), [Troubleshooting](troubleshooting.md).

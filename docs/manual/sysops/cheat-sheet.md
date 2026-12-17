# Cheat-sheet: the terminal commands

The system operator's commands on one page, grouped by the question they answer, each with one line on what it does.
Every group ends with the manual page that explains it in full: read it before a command that **replaces data** the
first time. To keep a copy, print this page from the browser (Print → Save as PDF).

Unless a line says *PowerShell*, type the commands in the **Ubuntu** window, in the code folder:

```bash
cd ~/electronic_protocol      # the code folder: every command below starts here
./ops.sh help                 # the list of ops.sh commands, with examples
./ops.sh status               # is everything all right: containers, version, last backups, free space
```

`ops.sh` asks you to type `yes` before it replaces anything, and backs up the present state first.

## Install Docker, the application and a fresh installation

**Windows: Docker Desktop and Ubuntu.** Install Docker Desktop from docker.com (*All-users installation*, *WSL 2*),
turn on *Start Docker Desktop when you sign in* and, after Ubuntu is installed, *WSL integration* for Ubuntu. Then in
*PowerShell as administrator*:

```powershell
wsl --install -d Ubuntu       # installs Ubuntu in WSL; restart Windows if it asks, then open Ubuntu once
```

**The code and the settings** (Ubuntu window):

```bash
sudo apt update && sudo apt install -y git      # git, to download the code
git clone https://github.com/dipelaserasmus-del/electronic_protocol.git ~/electronic_protocol      # the code, in Ubuntu's own disk
cd ~/electronic_protocol
cp .env.example .env          # the settings, from the template
nano .env                     # fill in APP_URL, APP_EXTRA_HOSTS, APP_PORT, DB_PASSWORD, DB_ROOT_PASSWORD, MAIL_..., IMAP_...
```

**Start the containers:**

```bash
docker compose up -d --build      # builds the image (10-20 minutes the first time), starts app, db, nginx, scheduler
docker compose exec -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer app composer install --no-dev --optimize-autoloader --no-interaction      # the PHP libraries
docker compose exec app php artisan key:generate --force      # writes a new APP_KEY into .env (only on a new installation)
docker compose exec app chmod -R a+rwX storage bootstrap/cache      # lets the web server write its files and logs
docker compose ps                 # all four containers must say running
```

**An empty database** (skip it when you bring data with `import-old` or a backup):

```bash
docker compose exec app php artisan migrate --force --seed      # the tables, the five roles and the default settings; no users
```

Then open `APP_URL` in the browser: *Εγγραφή* creates the first administrator, and registration closes. Afterwards:

```bash
./ops.sh restore-test             # once: gives the database user the right the monthly test restore needs
./ops.sh disk-report --install    # once: the backups page shows the drives' free space
```

More: [Install a new server](install.md), [Configuration](configuration.md), [Keep the data on another drive](data-on-another-drive.md).

## Bring in the old version's data: database, attachments, stamp, logo and banner

1. **On the old server**, export the database with phpMyAdmin (`http://localhost/phpmyadmin`): the database →
   *Export* → *Quick*, *SQL* → *Export*. Save it as `C:\move\protocol.sql`.
2. **The stamp:** put the folder `stamp` (`template.json` and `emblem.png`) into the code folder as `local-data/stamp`.
   `import-old` then loads it by itself.
3. **Everything in one command** (database, attachments, trash, stamp):

```bash
./ops.sh import-old /mnt/c/move/protocol.sql "/mnt/c/xampp/htdocs/<old folder>/storage/app"      # asks yes; backs up, copies the files, loads the database, migrate, files in place, stamp
```

The second argument is the old version's `storage\app` folder (the one with `arxeio` inside); a junction to another
drive is fine. The line «PDFs whose old stamp is taken out» must say 0.

**The stamp alone**, later or again:

```bash
docker compose exec app php artisan stamp:import local-data/stamp --preview      # only draws it: look at local-data/stamp/preview.png
docker compose exec app php artisan stamp:import local-data/stamp                # replaces the current stamp
docker compose exec app php artisan stamp:old                                    # counts files with the old stamp inside: must say 0
```

**The logo and the banner** have no command: an administrator uploads them in *Ρυθμίσεις → Λογότυπο και banner*
(square logo, at least 144 × 144; banner about 5:1, at least 1200 wide).

**The steps of `import-old` by hand**, if you need to repeat only one of them. The line that empties `arxeio` and
`trash` runs **only during the move**, never once people work on the new version: `attachments:import` never
overwrites a file already in place, so without it a file the rehearsal put there would stay old.

```bash
mkdir -p local-data/server-files
cp -rL "/mnt/c/xampp/htdocs/<old folder>/storage/app/." local-data/server-files/ 2> local-data/copy-errors.txt      # copies the old files (follows junctions)
sed -E '/^(CREATE DATABASE|USE) /d' /mnt/c/move/protocol.sql | docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" --default-character-set=utf8mb4 "$MYSQL_DATABASE"'      # loads the dump: replaces the database
docker compose exec app php artisan migrate:adopt-legacy                          # marks the old tables as already created
docker compose exec app php artisan migrate --force                               # brings them to the new version
docker compose exec app sh -c 'k=storage/app/.backups-kept; rm -rf "$k"; [ ! -d storage/app/arxeio/backups ] || mv storage/app/arxeio/backups "$k"; rm -rf storage/app/arxeio storage/app/trash; mkdir -p storage/app/arxeio; [ ! -d "$k" ] || mv "$k" storage/app/arxeio/backups'      # empties arxeio and trash (only the rehearsal's files), keeping the application's backups
docker compose exec app php artisan attachments:import local-data/server-files --apply      # puts each file where the database says
docker compose exec app php artisan attachments:fill-metadata                     # sizes and fingerprints of the files
docker compose exec app php artisan folders:glossary --apply                      # the folders' descriptions and agreed merges
docker compose exec app chmod -R a+rwX storage/app
```

More: [Move from the old version](moving-from-the-old-version.md) (with the rehearsal and the checks), [The `ops.sh` tool → import-old](ops-sh.md#import-old-the-old-versions-data-into-the-new-one), [Logo and banner](../admin/branding.md).

## Update to a new version, or go back

```bash
./ops.sh update               # shows what is new, asks yes, backs up, takes the new code, rebuilds if needed, migrate, opens again
./ops.sh update --again       # after a failed update, once the cause is fixed: the steps again on the same code
./ops.sh update --back        # back to the version before the last update, with that update's backup (data registered since is lost)
./ops.sh update --back ~/protocol-backups/before-update-<date>_<time>      # the same, from the backup you name
```

After a way back, `./ops.sh update` takes the newest version again.

**Security updates of PHP, MySQL and nginx** (every few months):

```bash
docker compose build --pull       # the app image again, from the newest Ubuntu image
docker compose pull db nginx      # the newest mysql:8.4 and nginx:stable
docker compose up -d              # replaces the changed containers; data kept
./ops.sh cleanup                  # removes the old images left behind
```

**Which version runs:**

```bash
git log -1 --format='%h %ci %s'                     # the code's version
docker compose exec app php artisan about           # Laravel, PHP, environment, debug
docker compose exec app php artisan migrate:status  # every line must say Ran
```

More: [Updates](updates.md), [The `ops.sh` tool → update](ops-sh.md#update-a-new-version).

## Full backups: create, restore, test

**Everything in one folder, with `.env`** (the only backup that holds the passwords; keep it private):

```bash
./ops.sh backup                            # into ~/protocol-backups/protocol-backup-<date>_<time>
./ops.sh backup /mnt/e/protocol-backups    # straight onto an external disk (E:)
./ops.sh restore ~/protocol-backups/protocol-backup-<date>_<time>      # puts it back: database and files (a backup of now first)
```

**The application's full backups** (the ones on *Διαχείριση → Αντίγραφα ασφαλείας*):

```bash
docker compose exec -u www-data app php artisan backups:full --now     # a full backup now (database and every file)
docker compose exec app php artisan backups:full --list                # the last five
./ops.sh restore-full                      # the list, newest first
./ops.sh restore-full full-<date>_<time>   # checks it, makes a safety backup, restores, signs everyone out
./ops.sh restore-test                      # loads the newest full backup into a test database and checks it; changes nothing
```

**Check a database file by hand:**

```bash
gunzip -t storage/app/arxeio/backups/full-backups/copies/full-<date>_<time>/database.sql.gz && echo "file OK"
zcat storage/app/arxeio/backups/full-backups/copies/full-<date>_<time>/database.sql.gz | tail -n 1     # must start with -- Dump completed
```

**Only when a message tells you, or on a new PC** (the folder as the application sees it):

```bash
./ops.sh restore-full --recover /mnt/offsite/full-backups/copies/full-<date>_<time>      # the emergency restore, no safety backup
```

More: [Backups and restore](backups-and-restore.md) (also [a whole new PC](backups-and-restore.md#a-whole-new-pc) and [from the full backups](backups-and-restore.md#a-whole-new-pc-from-the-applications-full-backups)), [The `ops.sh` tool → restore-full](ops-sh.md#restore-full-put-back-a-full-backup-of-the-application).

## A full backup as ordinary folders

The full backups keep each file once, under its fingerprint. To get one backup as normal folders and file names:

```bash
./ops.sh export-full                                       # the list, newest first
./ops.sh export-full full-<date>_<time> /mnt/e/exports     # writes /mnt/e/exports/full-<date>_<time>: database.sql.gz, files/, manifest.json, README.txt
```

**Without the application** (another PC, the server lost), in the `full-backups` folder on the backup disk:

```bash
python3 convert-to-folders.py full-<date>_<time> /mnt/e/exports      # the same result, no Docker; on Windows double-click convert-to-folders.cmd
```

An encrypted backup needs the key in `.env`: only `export-full` reads it. An administrator can also click *Εξαγωγή σε
φακέλους* on the backup's row.

More: [Backups and restore → One backup as ordinary folders](backups-and-restore.md#normal-folders-without-the-application), [The `ops.sh` tool → export-full](ops-sh.md#export-full-a-full-backup-as-normal-folders).

## Back to the old version (XAMPP)

`export-old` writes the application's **present** data in the old version's format, and **closes** the new version:

```bash
./ops.sh export-old /mnt/c/move-back       # asks yes; backs up, writes protocol-for-old-version.sql and storage-app\arxeio, \trash, README-for-old-version.txt
tail -n 1 /mnt/c/move-back/for-old-version-*/protocol-for-old-version.sql      # must start with -- Export completed
```

To go back with the data of **one full backup** instead, restore that backup first, then export:

```bash
./ops.sh restore-full full-<date>_<time>   # replaces the present data (a safety backup first)
./ops.sh export-old /mnt/c/move-back
```

Then follow `README-for-old-version.txt` on Windows. The last of its steps on this side:

```bash
docker compose stop                                # gives port 80 back to XAMPP; keeps everything (never down -v)
docker compose exec app php artisan up             # instead, to open the new version again
```

Forward again later: `./ops.sh import-old` with a new phpMyAdmin export (the section above).

More: [Back to the old version, and forward again](back-to-the-old-version.md), [The `ops.sh` tool → export-old](ops-sh.md#export-old-the-way-back-to-the-old-version).

## Disk space: check it, free it

**Check:**

```bash
./ops.sh status                    # Free space: every Windows drive, and which one holds Ubuntu's disk
df -h /mnt/c /mnt/e                # the real free space of C: and E: (not df -h ~: that shows 1 TB)
du -sh storage/app/arxeio storage/app/arxeio/backups storage/logs      # attachments, the application's backups, logs
docker system df                   # Docker: images, containers, build cache, the database volume
```

**Free:**

```bash
./ops.sh cleanup                   # lists old backups made before changes, leftovers, unused images; asks yes; says what it freed
./ops.sh cleanup --keep 5          # keeps the newest 5 backups made before changes instead of 3
docker builder prune -f            # all of Docker's build cache, if cleanup was not enough
```

**Never** `docker volume prune` or `docker compose down -v`: the database is a Docker volume. Delete the
application's own backups on *Αντίγραφα ασφαλείας*, not by hand.

**Give the space back to Windows** (a virtual disk only grows; after a large clean-up, outside office hours):

```bash
docker compose exec app php artisan down      # closes the application
```

Quit Docker Desktop, then in *PowerShell as administrator*:

```powershell
cd \\wsl$\Ubuntu\home\<your user>\electronic_protocol
powershell -ExecutionPolicy Bypass -File tools\windows\compact-wsl-disks.ps1      # trims, shuts WSL down, compacts Ubuntu's and Docker's disks
```

Start Docker Desktop, then `docker compose exec app php artisan up`.

More: [Daily operation → Disk space](daily-operation.md#disk-space), [Keep the data on another drive → Free space](data-on-another-drive.md#free-space-and-getting-it-back), [The `ops.sh` tool → cleanup](ops-sh.md#cleanup-what-piles-up).

## An administrator cannot sign in

**A new password** for an administrator (when e-mail does not work either). Replace `admin` and the password:

```bash
docker compose exec app php artisan tinker --execute="App\Models\User::where('username', 'admin')->first()->update(['password' => Illuminate\Support\Facades\Hash::make('a-new-long-password')]);"
```

**Lost phone** (*Έλεγχος δύο βημάτων*):

```bash
docker compose exec app php artisan users:reset-2fa admin      # removes that user's phone code; set up again at the next sign-in
docker compose exec app php artisan users:reset-2fa --all      # every user: needed after a new APP_KEY
```

*Εγγραφή* (the first administrator's registration) is open only on a database with **no active administrator**,
and only while `storage/conf/.denyregister` does not exist. On a server with data (after `import-old` or a restore)
it stays closed: give an administrator a new password as above instead.

More: [Troubleshooting → Sign-in problems](troubleshooting.md#sign-in-problems), [Install a new server → The first administrator](install.md#6-the-first-administrator), [Command-line tools → Users](commands.md#users).

## Never on the server

`docker compose down -v`, `docker volume prune`, and `php artisan` `migrate:fresh`, `migrate:refresh`,
`migrate:reset`, `migrate:rollback`, `db:wipe` (and `db:seed` on a database with data): they delete the database.
Never `./dev.sh` either: it is the developers' tool.

More: [Command-line tools → Never on the server](commands.md#never-on-the-server).

## See also

- [`ops.sh`: the system operator's tool](ops-sh.md): every command step by step, and what its messages mean.
- [Command-line tools](commands.md): every `artisan` command.
- [Troubleshooting](troubleshooting.md).

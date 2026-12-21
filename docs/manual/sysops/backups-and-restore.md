# Backups and restore

This page says how to back up **all** the data (database, files, settings) with one command, how to copy it off the
PC, and how to put it back. The steps by hand, without the tool, follow further down.

## Everything in one command: `./ops.sh backup`

```bash
cd ~/electronic_protocol
./ops.sh backup                 # into ~/protocol-backups
./ops.sh backup /mnt/e          # or straight onto an external disk (E:)
```

It makes one folder, `protocol-backup-<date>_<time>`, with:

| File | What it holds |
|---|---|
| `database.sql.gz` | the whole database: protocols, users, folders, settings, assignments, history, trash list |
| `files.tar.gz` | the whole `storage/app`: the attachments, the trash's files, the stamp, the logo and banner, the daily backups (not the full backups' store: it is a backup already, and large) |
| `env.txt` | the `.env` file: the server's settings and **passwords** (readable only by you) |
| `README.txt` | what it is, the code's version, the command that restores it |

The users can keep working meanwhile. The tool checks that the database copy is complete (its last line) before it
says *Done*; an incomplete copy is deleted and the command stops with a message.

The folder holds passwords: keep the disk in a safe place.

**Restore everything:** `./ops.sh restore ~/protocol-backups/protocol-backup-<date>_<time>` (see
[Restore with one command](#restore-with-one-command)).

This is the only backup that holds `.env`. The application's own backups (below) do not.

## The full backup (in the application)

An administrator clicks *Διαχείριση → Αντίγραφα ασφαλείας → Πλήρες αντίγραφο τώρα*; the `scheduler` container makes it
within a minute ([Backups](../admin/backups.md#full-backups)). It holds the whole database and every file of
`storage/app` (attachments, trash, stamp, logo), **not** `.env`. Each file is kept once, by its content, however many
backups have it, so only the first one copies everything.

It is written in the backups' folder (`OFFSITE_BACKUP_DIR`, below), subfolder `full-backups`; without one, in
`storage/app/arxeio/backups/full-backups`:

```
full-backups/
├── README.txt                         what this folder is, how to get ordinary folders (Greek, then English)
├── convert-to-folders.cmd             the converter: double-click on Windows (runs the .ps1)
├── convert-to-folders.ps1             the converter in PowerShell (Windows PowerShell 5.1 or PowerShell 7)
├── convert-to-folders.py              the same in Python 3.8+ (Linux, macOS)
├── copies/                            one folder per backup
│   ├── full-2026-12-04_210000/
│   │   ├── manifest.json              what this backup holds
│   │   ├── database.sql.gz            the whole database (mysqldump, compressed)
│   │   └── README.txt                 what this folder is, the three ways to ordinary folders
│   ├── full-2026-12-05_210000/
│   │   ├── manifest.json
│   │   ├── database.sql.gz
│   │   └── README.txt
│   └── .full-….partial/               only while a backup is being written
├── store/                             the shared file store: each file once
│   ├── 3f/
│   │   └── 3fa94c…e1                  one file's content, named by its SHA-256 fingerprint (64 characters)
│   └── …                              256 sub-folders 00–ff
├── yearly/                            only with «Αρχείο κάθε έτους που κλείνει»
│   └── year-2025.zip                  one self-contained zip per closed year
└── exports/                           only after «Εξαγωγή σε φακέλους» on the page
    └── full-2026-12-05_210000/        one backup as ordinary folders (below)
```

| What | What it holds |
|---|---|
| `database.sql.gz` | the complete database (protocols, users, folders, settings, history), one per backup: the only part written again in full each time |
| `store/` | the content of every file of `storage/app` (attachments, trash, stamp, logo; not the backups, the stamped copies, the e-mails of the Inbox kept on the disk or upload leftovers), **not** under its own name: under its fingerprint, once, however many backups have it. So the first backup copies everything and later ones add only what is new or changed |
| `manifest.json` | the backup's table of contents: the application's version and last database change (a restore refuses a newer backup), the protocol years, counts, and for every file its original path (e.g. `arxeio/Φ12/2026/…pdf`), fingerprint, size, time and year. A restore rebuilds `storage/app` from it |
| `.….partial`, `store/…/.tmp-…` | a backup or a file being written: renamed only when complete and checked, so nothing half-made looks finished |
| `README.txt`, `convert-to-folders.*` | written by the application next to the backups and kept up to date (after each backup, and hourly): how to read a backup without the application, and the converter that does it ([below](#normal-folders-without-the-application)); in each backup's folder a `README.txt` with that backup's name in the commands. They hold no data |
| `exports/<name>/` | a backup written out as ordinary folders by *Εξαγωγή σε φακέλους* on the page: `database.sql.gz`, `files/<original path>`, `manifest.json`, `README.txt`; independent of the backups (deleting the backup keeps it; in no backup itself). Delete it on the page when no longer needed |
| `yearly/year-<year>.zip` | a closed year on its own, **under the real names**: `database.sql.gz`, `files/<original path>`, `manifest.json`; opens with any zip program |

**Older names.** Backups made before 2026-12-05 had Greek folder names (`plires/antigrafa`, `plires/arxeia`,
`plires/etisia`). The update renames those folders on the same disk (instant: nothing is copied), or the next full
backup does if the backups' disk was not plugged in. Inside them the old names stay: a backup called `plires-…` with
`vasi.sql.gz`, a year archive `etos-<year>.zip`, a daily `imerisio-….zip`. They restore, check and download as before,
and leave with the usual retention.

**Encrypted backups (optional).** With *Κρυπτογράφηση των πλήρων αντιγράφων* on (administrators, in the settings),
a new backup has `manifest.json.enc` and `database.sql.gz.enc` instead, each file of `store/` is encrypted under a name
that is not its fingerprint, and a year archive is `year-<year>.zip.enc`. Nothing in them can be read without the key,
which is only in `.env` (`BACKUP_KEY`, made with [`./ops.sh backup-key`](ops-sh.md#backup-key-the-key-of-the-encrypted-full-backups)).
**Write the key down or keep it in a password manager, apart from the server and the backup disk.** On a new server,
put it into `.env` before restoring. The application reads them with the key: *Λήψη βάσης* and the year archive's
*Λήψη* give the readable file, and `restore-full`, `restore-test` and `export-full` work as before (`export-full`
writes the backup out decrypted, and so does the page's *Εξαγωγή σε φακέλους*). The converter next to the backups
cannot open them: it stops with exit code 3 and points to those two. The daily zips are not encrypted. Backups made
before stay readable as they are.

<a id="normal-folders-without-the-application"></a>
**One backup as ordinary folders** (the database file and every file under its real name: `database.sql.gz`,
`files/<path>`, `manifest.json`, `README.txt`). Three ways, the same result:

| Who | How | Where it goes |
|---|---|---|
| an administrator | *Εξαγωγή σε φακέλους* on the backup's row ([Backups](../admin/backups.md#normal-folders-from-a-full-backup)); the scheduler writes it within a minute | `full-backups/exports/<name>` |
| anyone with the backup disk, no application, Docker or server | Windows: double-click `convert-to-folders.cmd` in `full-backups` (it asks which backup and where; the Desktop by default). Linux / macOS: `python3 convert-to-folders.py` there, or `python3 convert-to-folders.py <name> <folder>`; `--list` lists them | the folder chosen |
| you, on the server | `./ops.sh export-full <name> <folder>` ([the `ops.sh` tool](ops-sh.md#export-full-a-full-backup-as-normal-folders)) | `<folder>/<name>` |

The converter needs nothing installed on Windows (it uses Windows PowerShell, part of Windows 10 and 11) and Python 3.8
or later elsewhere. It only reads the backup, checks each file against the backup's list while copying, never
overwrites a folder, and removes what it wrote if it stops. Its exit codes: 0 done; 1 stopped, nothing left; 2 written,
but some files were missing or damaged (listed in its `README.txt` under INCOMPLETE); 3 an encrypted backup (it cannot
be read without the server's key). On Windows a file name Windows does not allow (`:`, `?`, `*`, … or `CON`) is written
with `_` and listed in the README; two names that differ only in capitals become `name (2).ext`, as with `export-full`.

If Windows warns or refuses to run it (files copied from another computer or the internet are marked): in the blue
window «Windows protected your PC» click *More info* → *Run anyway*; or right-click `convert-to-folders.cmd` and
`convert-to-folders.ps1` → *Properties* → tick *Unblock*, then double-click again. A PC whose
organisation's policy forbids scripts altogether (a managed school PC, Group Policy *AllSigned* or *Restricted*) is
told so by the `.cmd` itself (Unblock does not help there): it needs `python3 convert-to-folders.py`, another PC, or the
page's button. Long file paths (past 260 characters) are written too; if an old Windows PowerShell still stops with a
path *too long*, choose a short folder such as `D:\` or use the Python converter.
Run from a command prompt: `cmd /d /s /c ""E:\full-backups\convert-to-folders.cmd" <name> <folder>"`.

Do not delete or rename anything in `full-backups` by hand (`exports/` aside, though the page's *Διαγραφή* is
simpler): a file in `store` may be needed by every backup. The converter and `export-full` only read it. Delete backups
on the page (*Διαγραφή*): it removes only the files no other backup needs. Copying the whole `full-backups` folder to another
disk copies all the backups. A backup deleted by hand all the same is noticed: the page marks it *δεν βρέθηκε στον
δίσκο* and the administrators see a line about it ([admin manual](../admin/backups.md#a-backup-not-on-the-disk)); it
stays listed until its *Διαγραφή* on the page, so still delete with that button. Each folder of backups (and the daily and year archives' folders) holds an empty file `.theseas-backups`: leave it, it tells the application that an empty folder is the folder itself and not an unplugged disk.

**Years moved to the archive.** When an administrator removes a year for good (*Διαχείριση → Παλαιά έτη (ΑΡΙΑΔΝΗ)*),
the full backups let go of its files, the older backups included: they are then only in the archive. Restoring an older
backup never brings the year back: `./ops.sh restore`, `restore-full` and `import-old` run `php artisan archive:detach --heal`
before the application opens (after loading a database by hand, run it yourself). See
[The archive of old years](old-years-archive.md#years-moved-to-the-archive-and-restores).

**Scheduled, with what is kept.** An administrator can turn on *Προγραμματισμένο πλήρες αντίγραφο* (default 21:00):
the `scheduler` makes one a day and keeps the newest of each of the last 7 days, 4 weeks, 12 months, and of every year
for ever ([Backups](../admin/backups.md#scheduled-full-backups-and-what-is-kept)).

**Year archives.** With *Αρχείο κάθε έτους που κλείνει* on, each closed protocol year gets one self-contained zip,
`full-backups/yearly/year-<year>.zip`: `database.sql.gz` (the database), `files/<path>` (that year's files under their paths in
`storage/app`) and `manifest.json` (every file's SHA-256). Copy it to a disk kept apart; it is made once and never
deleted by itself. To read one without the application: unzip it; the files are under `files/arxeio/…`, the database
loads into any MySQL as in [Restore the database by hand](#restore-the-database-by-hand) (into a separate database if
you only want to look things up).

**Disk space** is watched by you and the administrators; the page shows how much the backups take. On Windows, the
application's own folder is inside Ubuntu's virtual disk, which grows but does not shrink by itself when backups are
deleted (compacting it: [Keep the data on another drive](data-on-another-drive.md#free-space-and-getting-it-back)). Prefer a backups' folder on another
drive (`OFFSITE_BACKUP_DIR`).

**Run one by hand, and see the last ones:**

```bash
docker compose exec -u www-data app php artisan backups:full --now
docker compose exec app php artisan backups:full --list
```

**Restore from a full backup.** An administrator restores from the page
([Backups → Restore](../admin/backups.md#restore)); you, from the command line, the same way:

```bash
./ops.sh restore-full                              # the full backups that can be restored, newest first
./ops.sh restore-full full-2026-12-04_210000     # asks «yes», then restores it
```

It checks every file of the backup first and refuses one made by a newer version of the application; closes the
application; makes a safety backup of now (*before-restore*); puts back the database and the files; keeps the
backups' own records and settings; ends every session; opens the application. If anything fails, it puts the safety
backup back and opens the application. If even that fails, the application stays closed (the database may be
half-replaced) and the message gives the command to run, with the safety backup's folder:

```bash
./ops.sh restore-full --recover /var/www/html/storage/app/arxeio/backups/full-backups/copies/full-2026-12-04_153012
```

This emergency restore reads nothing from the database first: it checks the backup in that folder, loads it, puts
its files back and opens the application, with no safety backup of the broken state. Full backups made after it stay
in their folder but are no longer listed on the page.

**When the application does not start at all** (so `artisan` cannot run), restore by hand (an **encrypted** backup,
`manifest.json.enc`, cannot be rebuilt this way: use `./ops.sh restore-full --recover <its folder>`, which needs only
the `app` container and the key in `.env`, and reads nothing from the database first):

1. The database: `database.sql.gz` of the backup, as in [Restore the database by hand](#restore-the-database-by-hand)
   (use its path in steps 2 and 6).
2. The files, before step 8 of that section: rebuild them from the manifest into a new folder, then swap it in:
   ```bash
   cd ~/electronic_protocol
   B=storage/app/arxeio/backups/full-backups/copies/full-2026-12-04_201500   # or /mnt/d/protocol-backups/full-backups/copies/…
   python3 - "$B" <<'EOF'
   import json, os, shutil, sys
   b = sys.argv[1]; store = os.path.join(os.path.dirname(os.path.dirname(b)), 'store')
   for f in json.load(open(os.path.join(b, 'manifest.json')))['files']:
       dst = os.path.join('storage/app-restored', f['path'])
       os.makedirs(os.path.dirname(dst), exist_ok=True)
       shutil.copy2(os.path.join(store, f['sha256'][:2], f['sha256']), dst)
   print('files:', sum(len(x) for _, _, x in os.walk('storage/app-restored')))
   EOF
   mkdir -p storage/app-restored/arxeio && mv storage/app/arxeio/backups storage/app-restored/arxeio/backups
   mv storage/app storage/app-before-restore-$(date +%Y%m%d-%H%M) && mv storage/app-restored storage/app
   docker compose exec app chmod -R a+rwX storage/app
   ```
   The count printed must be the *Αρχεία* of the backup's row. The present files stay in `storage/app-before-restore-…`.

## The test restore (in the application)

The application can check its own full backups by putting one back **into a separate database**:
`<DB_DATABASE>_restore_test` (with the default `.env`, `laravel_restore_test`). It never touches the live database or
the files.
- It loads the newest good full backup there, runs `migrate` on it, and compares the counts with the backup's list.
- It checks every stored file against its fingerprint, then deletes that database.
- It runs monthly, on the first Sunday, when an administrator turns it on, or at once from the page
  ([Backups](../admin/backups.md#test-restores)).

**Once, on the server:** the database user may create only its own database, so give it the right to create the test
one:

```bash
./ops.sh restore-test      # gives the right (once), then runs a test now and prints the result
```

`./ops.sh import-old` gives the same right during the move. Without it, the test fails with «δεν έχει δικαίωμα να
φτιάξει τη βάση δοκιμής … ./ops.sh restore-test».

It needs room in MySQL for one more copy of the database while it runs, and the `scheduler` container (as the full
backups do).

## The daily backup (in the application)

When an administrator turns on *Ρυθμίσεις → Αντίγραφα ασφαλείας → Ημερήσιο αντίγραφο ασφαλείας*, the application makes
one `.zip` a day, at the chosen time (default 20:00): a CSV with every field of the protocols registered, changed or
deleted since the previous one, and their attached files (no database: the full backup holds it). The administrator's side is in
[Backups](../admin/backups.md#daily-backups).

**What runs it.** The container `scheduler` (the same image as `app`, as the user `www-data`) runs Laravel's
scheduler, which checks every minute whether a backup is due. If the PC was off at the time, the missed days are made
when it is on again, outside the working hours the administrators set (*Ρυθμίσεις → Αντίγραφα ασφαλείας → Ωράριο
λειτουργίας*, default Monday to Friday 07:00–17:00): no scheduled job starts during them or in the hour before. Check that it runs:

```bash
docker compose ps scheduler            # State: running
docker compose logs --tail 20 scheduler   # lines «Running ['artisan' backups:daily]» and «… backups:full» every minute
```

If it is not running, the administrators see the yellow message *Δεν έγινε το αντίγραφο ασφαλείας …* two hours after
the time. `docker compose up -d` starts it.

**A folder off the PC.** By default the daily archives stay in `storage/app/arxeio/backups/daily` and the full backups
in `storage/app/arxeio/backups/full-backups`. To write them to another disk, network folder or cloud-sync folder:

1. In Ubuntu, find the folder as Ubuntu sees it: `D:\protocol-backups` is `/mnt/d/protocol-backups`; a OneDrive folder
   is `/mnt/c/Users/<user>/OneDrive/protocol-backups`. A network share (NAS) must first be mounted in Ubuntu (or mapped
   to a drive letter in Windows, then `/mnt/<letter>`).
2. Put it in `.env`: `OFFSITE_BACKUP_DIR=/mnt/d/protocol-backups`, then `docker compose up -d` (the `app` and
   `scheduler` containers see it as `/mnt/offsite`).
3. Tell the administrator to write `/mnt/offsite` in *Φάκελος για τα αντίγραφα* and save: the application checks that
   it can write there. If it cannot, give the folder write permission for everyone (`chmod a+rwx <folder>`) or check
   that the disk is connected.

If the folder is unavailable at backup time (disk unplugged, NAS off), a daily archive is written to the application's
folder instead, and a full backup fails (it would copy every file again onto the same disk); either way the
administrators are told by e-mail and on the screen. Changing the folder later: the next full backup copies every file
into the new one; the old backups stay where they are.

**The e-mails to you.** The administrators get an e-mail after each backup, daily and full (each can turn them off for themselves).
To get them too, without an account, put your address in `.env`: `BACKUP_NOTIFY_EMAILS=you@example.gr` (several:
separated by commas), then `docker compose restart app scheduler`. A subject with *ΣΦΑΛΜΑ* needs a look
([Troubleshooting](troubleshooting.md#the-daily-backup-was-not-made-or-failed)).

**Run one by hand:** `docker compose exec -u www-data app php artisan backups:daily --now`.

**Restore from daily backups.** Each archive is an ordinary `.zip`:

- a lost attachment: open the archive of a day when its protocol changed, `attachments/<year>/<number>/`;
- what a protocol said on a day: `protocols-<day>.csv` in Excel;
- the whole system: from a [full backup](#the-full-backup-in-the-application), not from the daily archives.

## How often

- The daily backup: on, with its folder on another disk (it then runs by itself; check its e-mails).
- The full backups: *Προγραμματισμένο πλήρες αντίγραφο* on (one a day, kept by tiers), with the folder on another
  disk, and *Μηνιαία δοκιμαστική επαναφορά* on (after `./ops.sh restore-test` once). Without the schedule:
  *Πλήρες αντίγραφο τώρα* every week.
- Before an update: `./ops.sh update` makes its own backup; an update [by hand](updates.md#by-hand) needs one first
  (`./ops.sh backup`).
- `./ops.sh backup` onto a disk that is kept outside the PC: every week or month (or two disks, used in turn). A backup
  on the same PC does not survive the PC.
- A copy of `.env` in a safe place, once, and again after every change: the application's backups do not hold it.

## Copy everything off the PC

Plug in an external disk. In Windows it gets a letter, for example `E:`. In the Ubuntu window it is `/mnt/e`. If
`/mnt/e` is empty, mount it first:

```bash
sudo mkdir -p /mnt/e
sudo mount -t drvfs E: /mnt/e
```

Then copy the whole `storage/app` folder (files, trash, stamp, the daily backups) as one archive. One archive keeps the
Greek file names as they are, whatever the disk's format. The full backups' store is left out (copy the `full-backups` folder
as it is, if you want it there too).

```bash
cd ~/electronic_protocol
tar -czf /mnt/e/protocol-files-$(date +%Y-%m-%d).tar.gz --exclude=app/arxeio/backups/full-backups --exclude=app/mail-cache -C storage app
ls -lh /mnt/e/protocol-files-*.tar.gz
```

You can also copy the folder `\\wsl$\Ubuntu\home\<your user>\electronic_protocol\storage\app` with Windows Explorer.

## A database backup from the command line

The database only, written directly to the external disk:

```bash
cd ~/electronic_protocol
docker compose exec -T db sh -c 'mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --quick --no-tablespaces --default-character-set=utf8mb4 "$MYSQL_DATABASE"' | gzip > /mnt/e/protocol-db-$(date +%Y%m%d-%H%M).sql.gz
```

## Check a backup file

```bash
F=storage/app/arxeio/backups/full-backups/copies/full-2026-12-04_201500/database.sql.gz   # or /mnt/e/protocol-db-….sql.gz
gunzip -t "$F" && echo "file OK"
zcat "$F" | tail -n 1
```

The last line must start with `-- Dump completed`. A whole full backup (every file against its SHA-256) is checked with
*Έλεγχος* on its row of the page.

## Restore with one command

```bash
cd ~/electronic_protocol
./ops.sh restore ~/protocol-backups/protocol-backup-2026-11-29_103000
```

It asks you to type `yes`, then: closes the application («Αυτή τη στιγμή η εφαρμογή δεν είναι διαθέσιμη…»), makes a backup of the present state
(`~/protocol-backups/before-restore-<date>`), loads the backup's database, brings its tables to the running version
(`migrate`), puts the backup's other files in place (the present ones are moved to `storage/app-before-restore-<date>`,
not deleted) and opens the application again. The application's own backups (*Αντίγραφα ασφαλείας*: their folder,
records and settings) stay as they are now, so the full backups made since that backup are still listed; on a new PC,
with none, the records and settings come from the backup. **Everything registered after the backup is lost**, except in that
*before-restore* copy.

Check: sign in, *Λίστα*, open two attachments. Then delete `storage/app-before-restore-<date>`.

## Restore the database by hand

Use this when the database is damaged or lost, or data must go back to an earlier day. **Everything registered after
the backup is lost**: write it down first if you can.

All commands are typed in the Ubuntu window. Replace the file name with yours.

1. Go to the code folder and choose the backup file:
   ```bash
   cd ~/electronic_protocol
   ls -d storage/app/arxeio/backups/full-backups/copies/*/
   ```
   The database of a full backup is its `database.sql.gz`. If the file is on an external disk, copy it into the code folder
   first, for example `cp /mnt/e/protocol-db-20261129-1030.sql.gz ~/electronic_protocol/`, and use that path below.
2. Check the file (see above).
3. **Stop the users.** The pages show «Αυτή τη στιγμή η εφαρμογή δεν είναι διαθέσιμη. Εκτελούνται εργασίες συντήρησης.» (error 503) until step 8:
   ```bash
   docker compose exec app php artisan down
   ```
4. **Keep today's database** too, in case you need it again, and **check the copy before going on**: the next step
   deletes the database, so a failed copy must stop you here.
   ```bash
   docker compose exec -T db sh -c 'mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --quick --no-tablespaces --default-character-set=utf8mb4 "$MYSQL_DATABASE"' > ~/before-restore.sql
   tail -n 1 ~/before-restore.sql
   ```
   The last line must start with `-- Dump completed on`. If it does not (or the command printed an error), **stop**:
   do not go on to step 5; find the cause first ([Troubleshooting](troubleshooting.md)). If it does, compress it:
   ```bash
   gzip ~/before-restore.sql && mv ~/before-restore.sql.gz ~/before-restore-$(date +%Y%m%d-%H%M).sql.gz
   ```
5. **Empty the database** (it is created again at once, empty, with the same user):
   ```bash
   docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -e "DROP DATABASE IF EXISTS \`$MYSQL_DATABASE\`; CREATE DATABASE \`$MYSQL_DATABASE\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL ON \`$MYSQL_DATABASE\`.* TO \`$MYSQL_USER\`@\`%\`;"'
   ```
6. **Load the backup:**
   ```bash
   gunzip -c storage/app/arxeio/backups/full-backups/copies/full-2026-12-04_201500/database.sql.gz | docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" --default-character-set=utf8mb4 "$MYSQL_DATABASE"'
   ```
   No output means success. An error names the line of the file.
7. **Bring the tables to the running version** (needed when the backup is older than the last update; harmless
   otherwise):
   ```bash
   docker compose exec app php artisan migrate --force
   ```
8. **Open the application again:**
   ```bash
   docker compose exec app php artisan up
   ```
9. **Check** in the browser, as an administrator:
   - you can sign in (users and passwords are those of the backup's day);
   - *Λίστα*: the newest protocol is the last one of the backup's day; open two or three attachments;
   - *Έλεγχοι πρωτοκόλλου*: nothing unexpected;
   - make a new full backup (*Διαχείριση → Αντίγραφα ασφαλείας → Πλήρες αντίγραφο τώρα*).

Files attached after the backup's day stay on the disk, but no protocol points to them any more.

## Restore the files

If the attachment files were lost as well (for example on a new PC), put the archive back **before** step 8:

```bash
cd ~/electronic_protocol
tar -xzf /mnt/e/protocol-files-2026-11-29.tar.gz -C storage
docker compose exec app chmod -R a+rwX storage/app
```

The archive holds `app/…`, so it goes back into `storage/app`. Use the database backup from the same day as the files.

## A whole new PC

1. Install the server as in [Install a new server](install.md), steps 1–4 (not step 5: no `migrate --seed`). For
   `.env`, start from the backup's `env.txt` (`cp /mnt/e/protocol-backup-…/env.txt .env`) **before** step 4: the
   database passwords are then the old ones. In step 4, **leave out the `key:generate` line**: the old `APP_KEY` is in
   `env.txt`, and `key:generate --force` would replace it (the users' two-step sign-in and the signed record of the
   years moved to the archive depend on it).
2. Copy the backup folder into the PC (for example to `~/protocol-backups/`) and run
   `./ops.sh restore ~/protocol-backups/protocol-backup-<date>_<time>`.
3. Set `APP_URL` (and `APP_EXTRA_HOSTS`, the other names the users type) in `.env` to the addresses the users type,
   if they changed, and restart: `docker compose restart app`.

## A whole new PC from the application's full backups

Use this when the server is lost and what is left is the application's **full backups**, the `full-backups` folder:
the drive that held it, or its copy on a USB disk. With a `./ops.sh backup` folder, the
[section above](#a-whole-new-pc) is simpler (it also holds `.env`). About an hour, most of it the installation (the
first image build); the restore itself takes a few minutes, longer for many gigabytes on a slow disk.

**Before you start, have:**

- the **whole** `full-backups` folder: the backups (`copies/`) and the shared `store/` beside them. One backup's folder
  alone holds the database and the list of files, not the files;
- the old **`.env`**, if you kept a copy (the full backups do not hold it): its `APP_KEY` keeps the users' two-step
  sign-in working (without it, those users set it up again), and it holds the mail and inbox accounts. If the backups
  are **encrypted**, its `BACKUP_KEY` is required: without it they cannot be read at all;
- the **same version** of the application or a newer one: the emergency restore does not check this itself, and a
  backup made by a newer version does not load into older code;
- the year archive's second copy, if years were moved to ΑΡΙΑΔΝΗ: it is not in the full backups
  ([The archive of old years](old-years-archive.md)).

**Steps:**

1. Install the server as in [Install a new server](install.md), steps 1–4 (**not** step 5: no `migrate --seed`). For
   `.env`, start from the old one if you have it, before step 4, and **leave out its `key:generate` line** (it would
   replace the old key); otherwise fill in a new one as in step 3 (with the old `BACKUP_KEY` for encrypted backups)
   and run step 4 as written. Where the data goes on the new PC:
   [Keep the data on another drive](data-on-another-drive.md).
2. Point the application at the backups: in `.env`, `OFFSITE_BACKUP_DIR` = the folder that **holds** `full-backups`
   (as Ubuntu sees it, for example `/mnt/d/protocol-backups` for `D:\protocol-backups`, or a folder on a USB disk);
   then `docker compose up -d`. Inside the application that folder is `/mnt/offsite`.
3. Find the newest backup: `ls /mnt/d/protocol-backups/full-backups/copies` (names `full-<date>_<time>`).
4. Restore it, naming its folder **as the application sees it**:
   ```bash
   ./ops.sh restore-full --recover /mnt/offsite/full-backups/copies/full-2026-12-08_210000
   ```
   It asks «yes», checks every file of the backup against its list, loads the database, brings it up to this version,
   puts the files back and opens the application. `./ops.sh restore-full` without `--recover` lists nothing on a new
   PC: its list comes from the database, which is still empty.
5. Set `APP_URL` (and `APP_EXTRA_HOSTS`, the other names the users type) in `.env` to the addresses the users type,
   if they changed: `docker compose restart app`. Everyone signs in again.
6. Check: sign in, *Λίστα*, open two attachments; *Διαχείριση → Αντίγραφα ασφαλείας* lists the restored backup and the
   backups' settings as they were; `./ops.sh status`.

On **Linux** the steps are the same with Docker Engine and its `compose` plugin instead of Docker Desktop and WSL: the
code in a folder of the Linux system, `OFFSITE_BACKUP_DIR` an ordinary Linux path.

**Try it once** before you need it, for example at the rehearsal on port 8090: an empty installation, your newest full
backup, and the time it took.

## See also

- [Command-line tools](commands.md)
- [Back to the old version](back-to-the-old-version.md)
- [Daily operation](daily-operation.md)
- [Troubleshooting](troubleshooting.md)
- [Administrator manual](../admin/index.md)

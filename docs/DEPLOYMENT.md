# Moving to the new version (XAMPP → Docker on the same Windows 11 PC)

Last update: 2026-12-22 19:03 (Z62: `fill-metadata` also serves A15); 2026-12-16 12:20 (P21: §8 `./ops.sh disk-report --install`, the rehearsal's own lines removed with it); 2026-12-15 15:20 (P20: the office's names afterwards, §7); 2026-12-15 12:47 (§0: the printable checklist of the day, MOVE-DAY-CHECKLIST.md); 2026-12-15 12:30 (the server signs in by itself and locks the screen, owner); 2026-12-15 07:38 (Z55: a PC switched off every evening, Z47); 2026-12-12 21:27 (Z46 docs audit); 2026-12-11 10:26 (the rehearsal on 8090 from other PCs: name and IP, restart, the firewall rule for 8090, owner); 2026-12-10 14:16 (P13: §5.2 `cp -rL`, the old installation outside `htdocs`); 2026-12-10 10:41 (§1: Docker Desktop's installer, *All-users installation* with WSL 2, not *Per-user*); 2026-12-10 05:41 (Z36 docs audit: §3 `AUTH_REMEMBER_DAYS`; Z32's reading recorded: §6 the 2FA box's label *Έλεγχος δύο βημάτων υποχρεωτικός*, §8 the working hours); 2026-12-10 04:40 (Z35: the `chmod` opens nothing under `public/`, P3/P10); 2026-12-10 04:25 (Z35: §0, §2, §3, §7 `APP_EXTRA_HOSTS`, every name the users type, the server answers to no other); 2026-12-10 03:20 (Z33: §4 the image holds only the code, `.dockerignore`); 2026-12-09 23:50 (Z30 audit: Z25's logs kept 30 days and the containers' logs capped, already in §3 and §8); 2026-12-09 16:11 (Z27: §8 MySQL's binary logs off, delete the rehearsal's old files); 2026-12-09 14:01 (P10: §8 `./ops.sh cleanup`); 2026-12-09 13:08 (P09: §8 updates with `./ops.sh update`); 2026-12-09 11:11 (P07: the owner's drive layout B, Ubuntu's disk on D:, the backups in a plain folder on D:, a weekly USB copy; the worked example in the sysops manual); 2026-12-08 09:43 (AR05: ΑΡΙΑΔΝΗ's address and the switch *Αναζήτηση και στην ΑΡΙΑΔΝΗ*; `ARIADNE_INTERNAL_URL` in §3, only if the server cannot reach the users' address); 2026-12-07 16:04 (AR01c: `ops.sh restore`, `restore-full` and `import-old` run `archive:detach --heal` before the application opens; R7c: the old mailbox settings in its code (`config/imap.php`, `config/imapFolders.php`) → `.env` and *Φάκελος εισερχομένων*, §0, §3, §6; S08: give the role Υπεύθυνος Πρωτοκόλλου after the move, fill a gap on the rehearsal; Z20: §8 the scheduled full backups, the monthly test (`./ops.sh restore-test`), optional encryption (`./ops.sh backup-key`); R6q: the first full backup after the move, made by the scheduler; the database-only copies gone; R6p: the `scheduler` container, the daily backup and `OFFSITE_BACKUP_DIR`; S06: keep APP_KEY, the 2FA keys depend on it; Z17a–d: the addresses after the switch, only the office network unless a VPN or HTTPS; P02: `ops.sh import-old` does §5.2–5.5 in one command; the way back with the latest data; `ops.sh backup`)

The step-by-step move of the production server from the old version (XAMPP: Apache, PHP 8.1, MariaDB 10.4) to the
new one (Docker Desktop: nginx, PHP 8.5, MySQL 8.4), on the **same Windows 11 PC**. Every step has been rehearsed by
*Real data: load* (`./dev.sh real load`, [LOCAL-REAL-DATA.md](LOCAL-REAL-DATA.md)) on your own computer with a copy
of the production data.

**The old installation is never changed.** It is only read (a database export, a copy of its files) and then stopped.
If anything goes wrong, starting XAMPP again brings the old version back exactly as it was ([§9](#9-if-something-goes-wrong)).

- [0. Before the day](#0-before-the-day)
- [1. Docker Desktop and the code](#1-docker-desktop-and-the-code)
- [2. A rehearsal on the server, next to the old version](#2-a-rehearsal-on-the-server-next-to-the-old-version)
- [3. The `.env`](#3-the-env)
- [4. Start the new version](#4-start-the-new-version)
- [5. The data: database and files](#5-the-data-database-and-files)
- [6. Checks in the application](#6-checks-in-the-application)
- [7. The switch: old off, new on port 80](#7-the-switch-old-off-new-on-port-80)
- [8. Every day after: backups, updates](#8-every-day-after-backups-updates)
- [9. If something goes wrong](#9-if-something-goes-wrong)

Commands in `grey boxes` are typed in the **Ubuntu** window (WSL) inside the folder of the new version, unless the
step says *PowerShell* or *the browser*.

## 0. Before the day

**To print for the day:** [MOVE-DAY-CHECKLIST.md](MOVE-DAY-CHECKLIST.md), §5–§7 as one checklist to tick, for a server
where the rehearsal (§2) was done, with the firewall commands for PowerShell.

- **Time:** about 2 hours, outside office hours: no one may register a protocol from the moment of the database
  export (§5) until the new version is open (§7). The rehearsal (§2) can be done any day before, with the office
  working.
- **On your own computer:** the folder `local-data/stamp` (the official stamp, `template.json` + `emblem.png`, R4e).
  Copy it to a USB stick.
- **Passwords to have at hand:** the server's Windows administrator, the old `.env` (mail and mailbox accounts), two
  new passwords for the new database (any long random text; you never type them again).
- **The addresses the users type** for the application, e.g. `http://192.168.1.10` (the PC's address on the office
  network) and/or a name the office network gives it (the PC's Windows name, `protocol.school.local`): look at the
  old version's shortcuts and bookmarks on a few PCs. One goes into `APP_URL`, **every other one** into
  `APP_EXTRA_HOSTS` (§3): the new version answers to no name it is not given (Z35).
- **R7c: the old mailbox settings written in its code** (owner, 2026-12-05: the old server has them). The old version
  kept the mailbox's server and password in `config/imap.php` (the accounts `sch` / `gmail`) and the folders in
  `config/imapFolders.php`, not in `.env`. On the old server, note privately (never in an e-mail, ticket or commit):
  the account with a user name and password filled in (`host`, `port`, `encryption`, `username`, `password`) and the
  three folder names (`inbox`, `inProtocol`, `beenRead`). The new version reads them from `.env` (§3) and *Ρυθμίσεις*
  (§6); nothing in its code is edited.

## 1. Docker Desktop and the code

1. **Docker Desktop** for Windows (docker.com). The installer's *Configuration* page: **All-users installation** (it
   asks for the administrator's password), with **WSL 2**; leave *Allow Windows Containers* unticked. Not *Per-user
   installation*, even if it says *Recommended*: on a server it would belong to one Windows account only. After the
   installation: *Settings → General → Start Docker Desktop when you sign in* **on**; *Settings → Resources → WSL
   integration*: **on** for *Ubuntu*.
2. **Ubuntu** (WSL): in *PowerShell* as administrator `wsl --install -d Ubuntu`, restart if asked, open *Ubuntu* from
   the Start menu and choose a user name and password. **The data on the second drive (P03):** the old version's
   `storage` is on the 2 TB HDD through a folder junction; that does not carry over (the new `storage` is inside
   Ubuntu). Instead, move Ubuntu's disk to the HDD now, while it is empty:
   `wsl --shutdown`, then `wsl --manage Ubuntu --move D:\WSL\Ubuntu` (Docker Desktop quit;
   [the sysops page](manual/sysops/data-on-another-drive.md#move-ubuntus-disk-recommended)). The database (Docker's
   disk) stays on the SSD: layout B, chosen for longevity (owner, 2026-12-09; the four layouts compared in
   [Where to put the data: an example](manual/sysops/drive-layout-example.md)). The backups' folder
   (`OFFSITE_BACKUP_DIR`) is a plain Windows folder on the HDD, `/mnt/d/protocol-backups`, outside Ubuntu's disk; since
   the HDD then holds the files and their backups, a USB copy at least weekly (§8) is the copy that survives the HDD.
3. **Git** and the code, in the Ubuntu window. The code goes in Ubuntu's own disk (`~`), not under `C:\` (`/mnt/c`):
   it is much faster there and keeps Greek file names of any length.
   ```bash
   sudo apt update && sudo apt install -y git
   git clone https://github.com/dipelaserasmus-del/electronic_protocol.git ~/electronic_protocol
   cd ~/electronic_protocol
   ```
   The folder is also reachable from Windows as `\\wsl$\Ubuntu\home\<your user>\electronic_protocol` (to copy files
   in and out).
4. **The stamp:** copy the USB stick's `stamp` folder to `\\wsl$\Ubuntu\home\<your user>\electronic_protocol\local-data\stamp`.

## 2. A rehearsal on the server, next to the old version

Do §3–§6 once **with `APP_PORT=8090`** while XAMPP keeps working on port 80: the new version opens at
`http://localhost:8090` with a copy of today's data, and nobody is disturbed. **Except by e-mail:** with the real `IMAP_…` and
`MAIL_…` lines (§3) the rehearsal works on the **real mailbox** and sends **real e-mails**. Look at *Εισερχόμενα* there (the
e-mails it shows are marked as read), but press neither *Καταχώριση* nor *Αναγνωσμένο*: the e-mail would leave the real
inbox, and its protocol is deleted with the rehearsal. Send no receipt and assign nothing to a colleague either; or leave
the `MAIL_…` lines as in the template until the day of the move (nothing is then sent). To open the rehearsal from another PC
too (`http://192.168.1.10:8090`), put the server's IP address **and its name** in `APP_EXTRA_HOSTS` (§3), then
`docker compose restart app`; if the page does not load at all, the firewall rule of §7 step 3 with TCP **8090**
(delete it after the rehearsal). Check it (§6). A day or two before the move, while the rehearsal still runs, take the
newest version: `./ops.sh update` (§8), and check again. On the day of the move,
start again from a clean new version:
```bash
docker compose down -v      # removes the containers and the rehearsal's database (never the old one)
docker compose up -d        # the containers again, with an empty database
rm -rf local-data/server-files
```
then §5 with a fresh export and a fresh copy of the files (§5.4 also empties the files the rehearsal put in place).

## 3. The `.env`

```bash
cp .env.example .env
nano .env        # or open it from Windows with Notepad: \\wsl$\Ubuntu\home\<user>\electronic_protocol\.env
```

| Line | Value |
|---|---|
| `APP_URL` | **the address the users type**, e.g. `http://192.168.1.10` (rehearsal: `http://localhost:8090`). The password-reset e-mails link to it (Z03). |
| `APP_EXTRA_HOSTS` | Z35: **the other names the users type**, separated by commas: the server's IP address when `APP_URL` has its name, its name when `APP_URL` has the IP address, e.g. `192.168.1.10,protocol.school.local`. Both must be listed if both are used: the application answers to no other name (*400 Bad Request*; against «DNS rebinding», see the system operator's manual, *Security → The server's names*). `localhost` always works. Rehearsal: empty, or the IP address to open it from another PC |
| `APP_PORT` | `80` (rehearsal: `8090`) |
| `APP_DEBUG` | `false` (as in the template) |
| `DB_PASSWORD`, `DB_ROOT_PASSWORD` | the two new passwords (long random text) |
| `MAIL_…` | from the old `.env`: outgoing mail (receipts, assignment notices) |
| `IMAP_…` | the mailbox of *Εισερχόμενα*: from the old `.env`, or (R7c) from the old `config/imap.php` account noted in §0: `IMAP_HOST`, `IMAP_PORT`, `IMAP_ENCRYPTION`, `IMAP_USERNAME`, `IMAP_PASSWORD`; a setting that named `sch` / `gmail` names this account after the move (migration `2026_12_05_000005`, written back by the way back) |
| `IMAP_FOLDER_REGISTERED`, `IMAP_FOLDER_READ` | R7c: the old `config/imapFolders.php`'s `inProtocol` and `beenRead`, the very same names (defaults `INBOX.inProtocol`, `INBOX.beenRead`), or new empty folders are started next to the old ones |
| `LOG_CHANNEL` | `daily` (one log file per day, R6e) with `LOG_DAILY_DAYS=30`: the retention policy, 30 days (Z25; both the template's values, and the default) |
| `AUDIT_KEEP_DAYS` | how long *Ιστορικό ενεργειών* keeps entries; empty = everything (X01) |
| `SESSION_SECURE_COOKIE` | leave empty (Z02: automatic over HTTPS) |
| `AUTH_REMEMBER_DAYS` | Z35: how many days *Να με θυμάσαι* keeps a browser signed in, checked by the server too; empty = 30 (as in the template). Shorter, or `0` (the box hidden: everyone signs in again after `SESSION_LIFETIME` without activity), if the office's PCs are shared (the system operator's manual, *Configuration*) |
| `TRUSTED_PROXIES` | leave empty; only if another server in front of this one does HTTPS: its address or range (the application then sees the HTTPS; see the system operator's manual, *Security*). `*` is not accepted (Z17a) |
| `ARIADNE_INTERNAL_URL` | AR05: leave empty (commented out, as in the template). Only if ΑΡΙΑΔΝΗ runs and the application's server cannot reach it at the address the users type (see *Searching ΑΡΙΑΔΝΗ too* at the end) |
| `MYSQLDUMP_PATH`, `PRINT_MAX_ROWS` | leave as in the template |

`APP_KEY` stays empty here: §4 creates a new one (the old key is not needed: owner, S04). From then on keep it (it is
in `.env`, which `./ops.sh backup` copies): the users' phone codes (*Έλεγχος δύο βημάτων*, S06) are stored encrypted
with it, so a new key later means `php artisan users:reset-2fa --all` and everyone sets them up again.

## 4. Start the new version

```bash
docker compose up -d --build
docker compose exec -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer app composer install --no-dev --optimize-autoloader --no-interaction
docker compose exec app php artisan key:generate --force
docker compose exec app chmod -R a+rwX storage bootstrap/cache
```

The first start builds the image (10–20 minutes: Ubuntu, PHP, the pages' styles). `docker compose ps` shows `app`,
`db`, `nginx` and `scheduler` *running*. The address answers once the database is loaded (§5).
The image holds only the code (Z33): `.dockerignore` keeps `.env` and its copies, `storage/app` (attachments, stamp,
in-app backups), `storage/archive`, `storage/offsite` and `storage/framework` out of every build, so a rebuild on a
server full of data neither copies gigabytes nor bakes passwords or documents into an image. A server whose image was
built before that (the rehearsal) clears the old layers once: `docker builder prune -a -f` and `docker image prune -a -f`,
then `docker compose up -d --build`.

## 5. The data: database and files

**On the day of the move**, from here on nobody registers protocols on the old version.

**In one command (P02):** after the export of §5.1, `./ops.sh import-old /mnt/c/move/protocol.sql
"/mnt/c/xampp/htdocs/<old folder>/storage/app"` does §5.2–5.5 (a backup of the new version's present state first; it
stops at the first step that fails). The steps by hand follow; the system operator's manual explains both
([moving-from-the-old-version.md](manual/sysops/moving-from-the-old-version.md)).

1. **Export the database** on the old server with **phpMyAdmin** (`http://localhost/phpmyadmin`): the database →
   *Export* → *Quick*, *SQL* → *Export*. (Not the old app's *Backup*: it creates empty files.) Save it as
   `C:\move\protocol.sql`.
2. **Copy the attachment files**: the old app's whole `storage\app` folder (with `arxeio` and `trash`), from the
   folder of the old installation: under `C:\xampp\htdocs\…`, or wherever it was installed (e.g. `C:\electronic_protocol`,
   then `/mnt/c/electronic_protocol/storage/app`). `-L` copies the files that a junction points to (P13: on the
   server `arxeio` is a junction to `D:`; without `-L` only the link is copied, and §5.4 finds no `arxeio`):
   ```bash
   mkdir -p local-data/server-files
   cp -rL "/mnt/c/xampp/htdocs/<old folder>/storage/app/." local-data/server-files/ 2> local-data/copy-errors.txt
   cat local-data/copy-errors.txt       # must be empty
   ```
   An error «File name too long» names a file whose name is over Linux's 255 bytes (F08: none on your copy of
   2026-11-16); rename it on the old server, delete `local-data/server-files` and copy again.
3. **Load the database** into an **empty** database (after a rehearsal: §2's `docker compose down -v` and `up -d` first; only
   `./ops.sh import-old` empties it by itself):
   ```bash
   sed -E '/^(CREATE DATABASE|USE) /d' /mnt/c/move/protocol.sql | docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" --default-character-set=utf8mb4 "$MYSQL_DATABASE"'
   docker compose exec app php artisan migrate:adopt-legacy
   docker compose exec app php artisan migrate --force
   ```
   `migrate` brings the old tables to the new version: Greek and emoji everywhere (utf8mb4), long subjects, the
   assignments table, real dates (old impossible dates are kept aside in `legacy_invalid_dates`), the trash, the
   history, the checks. Nothing is deleted.
4. **The files into place, by the database** (only reads `local-data/server-files`; it says what it could not find).
   The first command empties the new version's own `arxeio` and `trash` (only what a rehearsal put there: the import
   keeps a file that is already in place, so a file changed on the old server since then would stay old). Only during
   the move, never once people work on the new version.
   ```bash
   docker compose exec app rm -rf storage/app/arxeio storage/app/trash
   docker compose exec app php artisan attachments:import local-data/server-files --apply
   docker compose exec app php artisan attachments:fill-metadata
   docker compose exec app php artisan folders:glossary --apply
   docker compose exec app chmod -R a+rwX storage/app
   ```
   `fill-metadata` measures each file (size and fingerprint, used by *Πιθανές διπλές καταχωρίσεις*, A05, and by the daily check of the files, A15: without it the check has nothing to compare).
   `folders:glossary` writes the folders' full descriptions and merges Φ.43 into Φ.46, moving their files (D07).
5. **The stamp:**
   ```bash
   docker compose exec app php artisan stamp:import local-data/stamp --preview   # look at local-data/stamp/preview.png
   docker compose exec app php artisan stamp:import local-data/stamp
   docker compose exec app php artisan stamp:old
   ```
   `stamp:old` must say «PDFs whose old stamp is taken out: 0» (the old server never stamped, R4m). If it counts
   any file: `docker compose exec app php artisan stamp:old --none-stamped` (no file is touched).

## 6. Checks in the application

In the browser, at `APP_URL`, as an administrator:

1. ***Διαχείριση → Χρήστες***: no administrator you do not know; everyone who works with the protocol is *Ενεργός*
   (inactive users cannot sign in, R6a). Give the role ***Υπεύθυνος Πρωτοκόλλου*** (S08) to the few users who handle
   protocols as you do (the old version had no such role: nobody has it yet); with two-step sign-in on, tick
   *Έλεγχος δύο βημάτων υποχρεωτικός* for them.
2. ***Λίστα***: the newest protocols, their dates and attachments (open two or three with 👁).
3. ***Ρυθμίσεις***:
   - *Αρίθμηση και έλεγχοι → Αριθμός πρωτοκόλλου για ξεκίνημα*: the first number to check for missing numbers (R2c);
   - *Κάδος*: how many days the trash keeps deleted files (30 if empty; what was already in the old trash counts from
     today);
   - *Λογαριασμός εισερχομένων*: the mailbox account, and (R7c) *Φάκελος εισερχομένων*: the old `inbox` folder of §0
     if it was not `INBOX`. **Before §7**, so that no user ever sees the wrong folder. *Εισερχόμενα* then shows today's
     e-mails, with the folder's name at the top;
   - the three settings for a mail server that does not answer (R5zj, R5zk, R5zl) are **off** after the move, whatever was
     chosen on the 8081 copy or the rehearsal (the settings come from the old database). If your trial went well, turn
     them on after §7: *Εισερχόμενα → Λήψη όλων των email στο παρασκήνιο* and *Καταχώριση χωρίς αναμονή του διακομιστή
     email*, *Ειδοποιήσεις → Αυτόματη αποστολή αργότερα, για τις αποδείξεις που δεν στάλθηκαν*
     ([what to expect](manual/admin/inbox-and-mail.md#when-the-mail-server-does-not-answer)).
4. ***Διαχείριση → Αντίγραφα ασφαλείας → Πλήρες αντίγραφο τώρα*** (R6q): the `scheduler` container makes it within a
   minute; the first copies every file and takes a while (the page shows the progress). When it shows *Ολοκληρώθηκε*,
   click *Έλεγχος*. Keep `.env` separately: it is not in the application's backups.
5. ***Έλεγχοι πρωτοκόλλου → Φέτος***: what the checks find in this year's protocols (missing numbers, dates out of
   order, possible duplicates, protocols without attachment, pending), to look at in the coming days.
6. A test protocol: register one, attach a PDF, look at it with the stamp, then delete it (*Διαγραφή*: it goes to the
   trash). Its number stays free for the next one.
7. On the rehearsal (port 8090), as a ***Υπεύθυνος Πρωτοκόλλου*** (S08): with *Έλεγχοι-περιορισμοί καταχώρισης* off,
   fill one missing number from the green «ΚΕΝΟ» row of the *Λίστα*, then delete that test protocol and restore it from
   the *Κάδος*; turn the checks on again.

## 7. The switch: old off, new on port 80

(After the rehearsal on 8090: set `APP_PORT=80`, `APP_URL` to the real address and `APP_EXTRA_HOSTS` to the other
names the users type (§3) in `.env`, then `docker compose up -d`.)

1. **XAMPP Control Panel**: *Stop* Apache and MySQL; *Config → Autostart*: untick both, so they do not start with
   Windows. Do not uninstall XAMPP: it is the way back (§9).
2. `docker compose up -d` (if it was not running on 80 yet) and open `APP_URL` from another PC of the office, then
   **each other address the users type** (the IP address and the name). *400 Bad Request* = that name is missing from
   `APP_EXTRA_HOSTS`: add it, `docker compose restart app` (Z35).
3. **Windows firewall**: if the other PCs cannot open it, *Windows Defender Firewall → Advanced settings → Inbound
   rules → New rule → Port → TCP 80 → Allow*, for *Private* networks.
4. Tell the users: the same address (or the new one), the same user names and passwords; the sign-in page looks new.
   Passwords set on the old version keep working.
5. **Addresses (Z17a):** sign in from two different PCs, then *Διαχείριση → Ιστορικό ενεργειών*, *Σύνδεση*: the two
   entries must show two different addresses. If both show the same one (for example `172.18.0.1`), the application
   does not see the PCs: set `LOGIN_MAX_PER_IP=0` in `.env` and `docker compose restart app`, so one person's wrong
   passwords do not make everybody wait (the counter per user name still guards against guessing).
6. **Only on the office network** (the firewall rule above is *Private*). If staff must reach it from outside, read
   the system operator's manual, *Security → Reaching it from outside the office*, first: a VPN, or HTTPS through a
   proxy; never port 80 forwarded from the router.
7. The two gaps of the old server ([BLOCK-REGISTRATION.md](BLOCK-REGISTRATION.md),
   [BLOCK-PUBLIC-EMAIL-COPIES.md](BLOCK-PUBLIC-EMAIL-COPIES.md)) are closed by the new version itself; if you applied
   those Apache rules, they go with XAMPP.

Docker Desktop starts with Windows (§1) and the containers restart by themselves (`restart: unless-stopped`): after a
power cut the application comes back once Windows has signed in.

**Afterwards, when the new version runs by its IP address (P20, optional):** the office's names
`http://theseus.protokollo.local` and `http://ariadne.protokollo.local:8088`, which work even with the internet down.
Not on the day of the move: first the server's fixed address, then `tools\windows\protokollo-hosts.cmd` on every PC
and on the server (each PC's hosts file), then `APP_URL`, `APP_EXTRA_HOSTS` (the IP address and the Windows name keep
working), ΑΡΙΑΔΝΗ's `APP_URL` and *Διεύθυνση της ΑΡΙΑΔΝΗΣ*: [The office's names](manual/sysops/lan-names.md).

## 8. Every day after: backups, updates

- **The logs** (Z25): the application's log keeps 30 days by itself (`LOG_DAILY_DAYS`, §3); each container's own
  output is capped at 5 files of 10 MB by `docker-compose.yml`. Nothing to set up
  ([how long the logs are kept](manual/sysops/daily-operation.md#how-long-the-logs-are-kept)).
- **MySQL's binary logs** (Z27): off (`docker/mysql/my.cnf`), nothing to set up. A rehearsal that ran a version before
  Z27 left `binlog.*` files in the database's volume: after updating it, restart `db` and delete them once
  ([how](manual/sysops/daily-operation.md#mysqls-binary-logs)).
- **The daily backup** (R6p): the backups' folder of §1 (on this server the plain folder on the HDD; elsewhere an
  external disk, a NAS or a cloud-sync folder), in `.env` as `OFFSITE_BACKUP_DIR=/mnt/d/protocol-backups`,
  `docker compose up -d`; then the administrator turns on *Ρυθμίσεις → Αντίγραφα ασφαλείας* with
  the folder `/mnt/offsite`, and gets an e-mail after each backup (the system operator too, with
  `BACKUP_NOTIFY_EMAILS=<address>` in `.env`)
  ([backups-and-restore.md](manual/sysops/backups-and-restore.md#the-daily-backup-in-the-application)).
- **Backups:** `./ops.sh backup /mnt/e` (database, files and `.env` in one checked folder, here straight onto the
  external disk E:), weekly for example; *Διαχείριση → Αντίγραφα ασφαλείας → Πλήρες αντίγραφο τώρα* before changes
  (the database and every file, each file kept once, in the backups' folder; not `.env`, R6q). A backup on the same PC
  does not survive the PC. Restore: `./ops.sh restore <folder>`
  ([backups-and-restore.md](manual/sysops/backups-and-restore.md)).
- **Full backups, scheduled** (R6r–R6v): with the backups' folder set, the administrator turns on *Προγραμματισμένο
  πλήρες αντίγραφο* (21:00, kept 7 days / 4 weeks / 12 months / every year) and *Μηνιαία δοκιμαστική επαναφορά* (the
  first Sunday, 23:00); run `./ops.sh restore-test` once, which gives the database user the right the test needs and
  tests the newest backup. A full backup is restored from the page (*Επαναφορά*) or with `./ops.sh restore-full`.
  **Encrypted** (optional, R6u): `./ops.sh backup-key` first, write the key down apart from the server, then
  *Κρυπτογράφηση των πλήρων αντιγράφων*
  ([ops-sh.md](manual/sysops/ops-sh.md#backup-key-the-key-of-the-encrypted-full-backups)).
- **The working hours** (Z26): *Ρυθμίσεις → Αντίγραφα ασφαλείας → Ωράριο λειτουργίας* (default Monday to Friday
  07:00–17:00): the administrator sets the office's real days and hours. The scheduled backups (daily and full), the
  test restore and the clean-ups do not start during them or in the hour before (the mail jobs of R5zj–R5zl, if turned
  on, do); one due then, or missed while the PC was
  off, runs when they end. What an administrator asks for on a page (*… τώρα*) runs at once
  ([settings](manual/admin/settings.md#working-hours),
  [daily operation](manual/sysops/daily-operation.md#what-runs-once-a-day-by-itself)).
  **A PC switched off every evening** (Z47): set the backup times between the end of the working hours and the
  switch-off (e.g. daily 19:00, full 19:30, not the default 21:00); the jobs run one after the other, and a missed test
  restore runs the next time the PC is on outside the working hours. Someone must sign in to Windows after the PC
  switches on, so Docker Desktop starts (OWNER-TODO step 271); on the office's server Windows signs in by itself and
  locks the screen (applied, December 2026: [sysops](manual/sysops/daily-operation.md#signing-in-by-itself)).
- **Updates of the application** (when there is a new version), outside office hours (P09):
  ```bash
  cd ~/electronic_protocol
  ./ops.sh update
  ```
  It shows what is new and asks `yes`; then it closes the application, backs it up (`~/protocol-backups/before-update-…`),
  takes the new code, starts the containers (the image rebuilt if `Dockerfile` or `docker/` changed), installs the PHP
  libraries, changes the database (`migrate`), restarts `app` and `scheduler` and opens the application. A failed step
  leaves it closed and prints `./ops.sh update --again` and the way back. The steps by hand and what to do when it
  stops: [updates.md](manual/sysops/updates.md).
- **Clean-up** (every few months, P10): `./ops.sh cleanup` deletes the backups made before changes but the newest 3,
  a restore's old files, the old server's copied files a month after the move, and Docker's nameless images and build
  cache older than 30 days; it lists them with sizes, asks `yes` and ends with the space freed. Your own `./ops.sh backup` folders stay
  ([ops-sh.md](manual/sysops/ops-sh.md#cleanup-what-piles-up)).
- **The drives' free space** (P21): once, in the new version's folder, `./ops.sh disk-report --install`: Ubuntu's cron
  measures every drive every 30 minutes and after each start-up, and *Αντίγραφα ασφαλείας* shows it, with a message to
  the administrators below 20 % / 10 % (or less room than the application needs there) and an estimate of when a drive
  fills up. Cron must run (systemd in `/etc/wsl.conf`; the command says so). The rehearsal's folder keeps its own
  lines: `./ops.sh disk-report --remove` there when the rehearsal is deleted
  ([ops-sh.md](manual/sysops/ops-sh.md#disk-report-the-drives-free-space)).
- **Security updates of PHP, MySQL, nginx** (every few months): `docker compose build --pull && docker compose pull db nginx && docker compose up -d`.
- **The log:** *Διαχείριση → Αρχεία καταγραφής*; **who did what:** *Διαχείριση → Ιστορικό ενεργειών*.

## 9. If something goes wrong

- **Before §7** nothing has changed for the users: keep working on the old version; `docker compose down` stops the
  new one.
- **After §7**, to go back to the old version **with the latest data**: `./ops.sh export-old /mnt/c/move-back`, then
  the Windows steps it prints (load its SQL into the old database, copy its files, start XAMPP); forward again later
  with `./ops.sh import-old` ([back-to-the-old-version.md](manual/sysops/back-to-the-old-version.md), P02). Only
  stopping Docker and starting XAMPP again loses what was registered on the new version.
- **The new version's database from scratch:** `docker compose down -v` (deletes only the new database, never the old
  one or any file), then §4 and §5 again.
- `docker compose logs app` and *Αρχεία καταγραφής* show errors; an error page shows a «Κωδικός σφάλματος» to search
  for in the log.


**Old years detached to ΑΡΙΑΔΝΗ (AR01c).** Every restore by `ops.sh` (`restore`, `restore-full`, `import-old`) runs
`php artisan archive:detach --heal` before the application opens: a year removed for good does not come back with an
older database. A restore by hand (loading a dump yourself) must do the same before `artisan up`:
`docker compose exec -u www-data app php artisan archive:detach --heal`.

**Searching ΑΡΙΑΔΝΗ too (AR05).** Once ΑΡΙΑΔΝΗ runs (its own installation, [its manual](https://github.com/dipelaserasmus-del/ariadne/blob/master/docs/manual/README.md))
and a year has been detached, as an administrator: *Ρυθμίσεις → Αρχείο παλαιών ετών (ΑΡΙΑΔΝΗ)* → *Διεύθυνση της
ΑΡΙΑΔΝΗΣ* = the address the users type for ΑΡΙΑΔΝΗ (e.g. `http://192.168.1.10:8088`), then tick *Αναζήτηση και στην
ΑΡΙΑΔΝΗ* (off by default) and save. Check: a search of a word you know is in a detached year shows «Στο αρχείο ΑΡΙΑΔΝΗ
(παλαιά έτη) βρέθηκαν …» under the results' count, and its button opens ΑΡΙΑΔΝΗ in a new tab. **No box although
ΑΡΙΑΔΝΗ has such protocols:** the application's server asks ΑΡΙΑΔΝΗ itself, from inside its container, and cannot
reach the users' address — typically one with `localhost` or `127.0.0.1`, which inside the container is the container
itself. Then set `ARIADNE_INTERNAL_URL=http://host.docker.internal:8088` in `.env` (ΑΡΙΑΔΝΗ on the same PC; the
compose file maps that name to the PC), `docker compose up -d` (it also applies that mapping) and search again after a
minute (a failed call is not repeated for 60 s). With `LOG_LEVEL=info` for a while, `docker compose logs app` or *Αρχεία καταγραφής* show «ARIADNE count unavailable»
with the reason.
The search words go to ΑΡΙΑΔΝΗ in the address, so they are in ΑΡΙΑΔΝΗ's web-server log; only counts come back.

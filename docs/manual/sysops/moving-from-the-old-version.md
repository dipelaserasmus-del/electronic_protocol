# Move from the old version

This page moves the server from the old version (XAMPP: Apache, PHP 8.1, MariaDB 10.4) to the new one (Docker
Desktop: nginx, PHP 8.5, MySQL 8.4) on the **same Windows 11 PC**, with all the protocols, files and users.

**The old installation is never changed.** It is only read (a database export, a copy of its files) and then
stopped. If anything goes wrong, starting XAMPP again brings the old version back exactly as it was
(see [The way back](#9-the-way-back)); later, [Back to the old version](back-to-the-old-version.md) takes the new
version's latest data back to it.

Commands in code blocks are typed in the **Ubuntu** window, inside the code folder (`cd ~/electronic_protocol`),
unless the step says *PowerShell* or *the browser*.

## 0. Before the day

- **Time:** about 2 hours, outside office hours. Nobody may register a protocol from the database export (step 5)
  until the new version is open (step 7). The rehearsal (step 2) can be done on any day before, while the office
  works.
- **The official stamp:** a folder `stamp` with `template.json` and `emblem.png`, on a USB stick.
- **Passwords at hand:** the Windows administrator of the server; the old `.env` (mail and mailbox accounts); two new
  database passwords (any long random text).
- **The old mailbox settings written in its code.** The old version kept some of them in files of its code, not in
  `.env`. On the old server, open `config/imap.php` and `config/imapFolders.php` and note (privately, never in an
  e-mail or a ticket):
  - in `config/imap.php`, the account that has a user name and password filled in (`sch`, `gmail` or `default`): its
    `host`, `port`, `encryption`, `username`, `password`;
  - in `config/imapFolders.php`, the three folder names (`inbox`, `inProtocol`, `beenRead`).

  The new version reads all of them from `.env` and *Ρυθμίσεις* (steps 3 and 6).
- **The addresses the users type**, for example `http://192.168.1.10` and/or the PC's name (look at the shortcuts and
  bookmarks on a few PCs). One goes into `APP_URL`, every other one into `APP_EXTRA_HOSTS` (step 3): the new version
  answers to no name it is not given.

## 1. Docker Desktop and the code

1. Install **Docker Desktop** for Windows. The installer's *Configuration* page: **All-users installation** (it asks
   for the administrator's password), with **WSL 2**; leave *Allow Windows Containers* unticked. Not *Per-user
   installation*, even if it says *Recommended*: on a server it would belong to one Windows account only. Then
   *Settings → General → Start Docker Desktop when you sign in*: **on**; *Settings → Resources → WSL integration*:
   **on** for *Ubuntu*.
2. Install **Ubuntu**: in *PowerShell* as administrator `wsl --install -d Ubuntu`, restart if asked, open *Ubuntu*
   from the Start menu and choose a user name and a password.
   **If the old `storage` is on a second drive through a folder junction** (e.g. a 2 TB HDD): the junction does not carry
   over, because the new version's files live inside Ubuntu's disk. Move that disk to the second drive **now**, while it
   is empty: quit Docker Desktop, then `wsl --shutdown` and `wsl --manage Ubuntu --move E:\WSL\Ubuntu`
   ([the steps](data-on-another-drive.md#move-ubuntus-disk-recommended)). Then copying the files (§5) fills the second
   drive, not `C:`; for a while it holds them twice (the old folder and the new copy).
3. Install **git** and get the code, in the Ubuntu window:
   ```bash
   sudo apt update && sudo apt install -y git
   git clone https://github.com/dipelaserasmus-del/electronic_protocol.git ~/electronic_protocol
   cd ~/electronic_protocol
   ```
4. Copy the USB stick's `stamp` folder to `\\wsl$\Ubuntu\home\<your user>\electronic_protocol\local-data\stamp`.

## 2. A rehearsal next to the old version

Do steps 3–6 once **with `APP_PORT=8090`** while XAMPP keeps working on port 80. The new version then opens at
`http://localhost:8090` with a copy of today's data, and nobody is disturbed. Check it (step 6).

**Careful with e-mail:** with the real `IMAP_…` and `MAIL_…` lines the rehearsal works on the **real mailbox** and sends **real
e-mails**. Look at *Εισερχόμενα* there, but press neither *Καταχώριση* nor *Αναγνωσμένο*: the e-mail would leave the real inbox,
and its protocol is deleted with the rehearsal. Send no receipt and assign nothing to a colleague.

To let colleagues test it from their own PCs, put the server's name and its IP address in `APP_EXTRA_HOSTS`
(step 3), for example `APP_EXTRA_HOSTS=protocol-pc,192.168.1.10`, then `docker compose restart app`. They open
`http://protocol-pc:8090` or `http://192.168.1.10:8090`. *400 Bad Request* means the name they typed is missing from
`APP_EXTRA_HOSTS`. If the page does not load at all, add the firewall rule of step 7 for TCP **8090**, and delete it
after the rehearsal.

On the day of the move, start again from a clean new version:

```bash
docker compose down -v      # removes the containers and the rehearsal's database (never the old one)
docker compose up -d        # the containers again, with an empty database
rm -rf local-data/server-files
```

Then do step 5 with a fresh export and a fresh copy of the files. Step 5.4 also empties the files that the
rehearsal put in place.

## 3. The `.env`

```bash
cp .env.example .env
nano .env
```

| Line | Value |
|---|---|
| `APP_URL` | The address the users type, for example `http://192.168.1.10` (rehearsal: `http://localhost:8090`). |
| `APP_EXTRA_HOSTS` | The other names the users type, separated by commas: the PC's name when `APP_URL` has the IP address, the IP address when it has the name, e.g. `192.168.1.10,protocol.school.local`. A name in neither gets *400 Bad Request* ([Security](security.md#the-servers-names)). Rehearsal: empty, or the IP address to open it from another PC. |
| `APP_PORT` | `80` (rehearsal: `8090`). |
| `APP_DEBUG` | `false` (as in the template). |
| `DB_PASSWORD`, `DB_ROOT_PASSWORD` | The two new passwords. |
| `MAIL_…` | From the old `.env`: outgoing mail (receipts, assignment notices). |
| `IMAP_…` | The mailbox of *Εισερχόμενα*: from the old `.env`, **or**, if the old `config/imap.php` had an account (`sch`, `gmail`) with its user name and password filled in, from there (step 0): `IMAP_HOST`, `IMAP_PORT`, `IMAP_ENCRYPTION`, `IMAP_USERNAME`, `IMAP_PASSWORD`. A setting that named `sch` or `gmail` names this account after the move. |
| `IMAP_FOLDER_REGISTERED`, `IMAP_FOLDER_READ` | The old `config/imapFolders.php`'s `inProtocol` and `beenRead` (the template has the old defaults, `INBOX.inProtocol` and `INBOX.beenRead`). They must be the same names, or the new version starts new empty folders next to the old ones. |
| `LOG_CHANNEL` | `daily` with `LOG_DAILY_DAYS=30` (the template's values: the logs are kept 30 days). |
| `AUDIT_KEEP_DAYS` | How long *Ιστορικό ενεργειών* keeps entries; empty = everything. |
| `SESSION_SECURE_COOKIE` | Leave empty. `true` only if another server in front of this one does HTTPS. |
| `MYSQLDUMP_PATH`, `PRINT_MAX_ROWS` | Leave as in the template. |

`APP_KEY` stays empty: step 4 creates a new one (the old key is not needed). From then on **keep it**: it is in `.env`,
which `./ops.sh backup` copies. The users' two-step sign-in codes are stored encrypted with it, so a new key later means
`php artisan users:reset-2fa --all` and everyone sets them up again; the signed record of the years moved to the archive
depends on it too ([The archive of old years](old-years-archive.md)). Details: [Configuration](configuration.md).

## 4. Start the new version

```bash
docker compose up -d --build
docker compose exec -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer app composer install --no-dev --optimize-autoloader --no-interaction
docker compose exec app php artisan key:generate --force
docker compose exec app chmod -R a+rwX storage bootstrap/cache
```

The first start builds the image (10–20 minutes). `docker compose ps` shows `app`, `db`, `nginx` and `scheduler` *running*. The
address answers once the database is loaded (step 5). Do **not** run `migrate --seed` here: the data comes from the old
server.

## 5. The data: database and files

**On the day of the move**, from here on nobody registers protocols on the old version.

**In one command.** After the database export (step 5.1 below), `ops.sh` does steps 5.2–5.5 and stops at the first
one that fails:

```bash
./ops.sh import-old /mnt/c/move/protocol.sql "/mnt/c/xampp/htdocs/<old folder>/storage/app"
```

It asks you to type `yes`, makes a backup of what the new version holds now (the rehearsal's data, in
`~/protocol-backups`), copies the old files into `local-data/server-files` (the old folder is only read), loads the
database, runs `migrate:adopt-legacy` and `migrate`, puts the files in place by the database, measures them, applies
the folder list, loads the stamp of `local-data/stamp` and counts old stamps (`stamp:old`: it must say 0). Then go on
with step 6. The steps by hand, which do the same:

1. **Export the database** on the old server with **phpMyAdmin** (`http://localhost/phpmyadmin`): the database →
   *Export* → *Quick*, *SQL* → *Export*. Do not use the old application's *Backup*: it creates empty files. Save the
   file as `C:\move\protocol.sql`.
2. **Copy the attachment files**: the old application's whole `storage\app` folder (with `arxeio` and `trash`), from
   the folder of the old installation: under `C:\xampp\htdocs\…`, or wherever it was installed (for example
   `C:\electronic_protocol`, which is `/mnt/c/electronic_protocol/storage/app` here). If `storage` or `arxeio` there is a
   junction to a second drive, the path still works, and `-L` copies the files it points to, not the link (without
   it the next steps find no `arxeio`):
   ```bash
   mkdir -p local-data/server-files
   cp -rL "/mnt/c/xampp/htdocs/<old folder>/storage/app/." local-data/server-files/ 2> local-data/copy-errors.txt
   cat local-data/copy-errors.txt       # must be empty
   ```
   An error «File name too long» names a file whose name is longer than 255 bytes (Linux's limit). Rename it on the
   old server, delete `local-data/server-files` and copy again.
3. **Load the database.** It replaces whatever the new database holds (also the rehearsal's data):
   ```bash
   sed -E '/^(CREATE DATABASE|USE) /d' /mnt/c/move/protocol.sql | docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" --default-character-set=utf8mb4 "$MYSQL_DATABASE"'
   docker compose exec app php artisan migrate:adopt-legacy
   docker compose exec app php artisan migrate --force
   ```
   `migrate:adopt-legacy` marks the old tables as already created. `migrate` then brings them to the new version:
   Greek and emoji everywhere (utf8mb4), long subjects, the assignments table, real dates (impossible old dates are
   kept aside in the table `legacy_invalid_dates`), the trash, the history, the checks. Nothing is deleted.
4. **The files into place, by the database.** The import only reads `local-data/server-files` and says what it could
   not find. The first command empties the new version's own `arxeio` and `trash`: only what a rehearsal put there.
   (The import keeps a file that is already in place, so a file changed on the old server since the rehearsal would
   stay old.) Run it **only during the move**, never once people work on the new version.
   ```bash
   docker compose exec app rm -rf storage/app/arxeio storage/app/trash
   docker compose exec app php artisan attachments:import local-data/server-files --apply
   docker compose exec app php artisan attachments:fill-metadata
   docker compose exec app php artisan folders:glossary --apply
   docker compose exec app chmod -R a+rwX storage/app
   ```
   `attachments:fill-metadata` measures each file (size and fingerprint, used by *Πιθανές διπλές καταχωρίσεις*).
   `folders:glossary --apply` writes the folders' full descriptions and merges folder Φ.43 into Φ.46, moving their
   files.
5. **The stamp:**
   ```bash
   docker compose exec app php artisan stamp:import local-data/stamp --preview   # look at local-data/stamp/preview.png
   docker compose exec app php artisan stamp:import local-data/stamp
   docker compose exec app php artisan stamp:old
   ```
   `stamp:old` must say «PDF όπου η παλιά σφραγίδα αφαιρείται: 0» (the old server never stamped files). If it counts
   any file, run `docker compose exec app php artisan stamp:old --none-stamped` (no file is touched). Never run
   `stamp:old --apply` for this server.

## 6. Checks in the application

In the browser, at `APP_URL`, as an administrator:

1. *Διαχείριση → Χρήστες*: no administrator you do not know; everyone who works with the protocol is *Ενεργός*
   (inactive users cannot sign in). Give the role *Υπεύθυνος Πρωτοκόλλου* to the few users who handle the protocol as
   you do (the old version had no such role, so nobody has it yet). With two-step sign-in on, also tick
   *Έλεγχος δύο βημάτων υποχρεωτικός* for them.
2. *Λίστα*: the newest protocols, their dates and attachments (open two or three of them).
3. *Ρυθμίσεις*:
   - *Αρίθμηση και έλεγχοι → Αριθμός πρωτοκόλλου για ξεκίνημα*: the first number to check for missing numbers;
   - *Κάδος*: how many days the trash keeps deleted files (30 if empty; what was already in the old trash counts from
     today);
   - *Λογαριασμός εισερχομένων*: the mailbox account, and *Φάκελος εισερχομένων*: the old `config/imapFolders.php`'s
     `inbox` if it was not `INBOX` (step 0). Set it **before step 7**, so that no user sees the wrong folder.
     *Εισερχόμενα* then shows today's e-mails, with the folder's name at the top.
4. *Διαχείριση → Αντίγραφα ασφαλείας → Πλήρες αντίγραφο τώρα*: within a minute it starts; the first one copies every
   file and takes a while. When it says *Ολοκληρώθηκε*, click *Έλεγχος*.
5. *Έλεγχοι πρωτοκόλλου → Φέτος*: what the checks find in this year's protocols, to look at in the coming days.
6. A test protocol: register one, attach a PDF, look at it with the stamp, then delete it (*Διαγραφή*: it goes to the
   trash). Its number stays free for the next one.
7. On the rehearsal only (port 8090), as a *Υπεύθυνος Πρωτοκόλλου*: with *Έλεγχοι-περιορισμοί καταχώρισης* off, fill
   one missing number from a green «ΚΕΝΟ» row of the *Λίστα*, delete that test protocol and restore it from the
   *Κάδος*; then turn the checks on again.

## 7. The switch: old off, new on port 80

After the rehearsal on 8090: set `APP_PORT=80`, `APP_URL` to the real address and `APP_EXTRA_HOSTS` to the other
names the users type in `.env`, then `docker compose up -d`.

1. **XAMPP Control Panel**: *Stop* Apache and MySQL. *Config → Autostart*: untick both, so they do not start with
   Windows. Do not uninstall XAMPP: it is the way back.
2. `docker compose up -d` (if it was not running on 80 yet), and open `APP_URL` from another PC of the office, then
   each other address the users type. *400 Bad Request* = that name is missing from `APP_EXTRA_HOSTS`: add it,
   `docker compose restart app`.
3. **Windows firewall**: if the other PCs cannot open it, *Windows Defender Firewall → Advanced settings → Inbound
   rules → New rule → Port → TCP 80 → Allow*, for *Private* networks.
4. Tell the users: the same address (or the new one), the same user names and passwords. The sign-in page looks new.
   Passwords set on the old version keep working.
5. **The users' addresses:** sign in from two different PCs, then *Διαχείριση → Ιστορικό ενεργειών*, *Σύνδεση*: the two
   entries must show two different addresses. If both show the same one (for example `172.18.0.1`), the application
   does not see the PCs: set `LOGIN_MAX_PER_IP=0` in `.env` and `docker compose restart app`, so that one person's wrong
   passwords do not make everybody wait ([Security](security.md)).
6. **Only on the office network** (the firewall rule above is for *Private* networks). To reach it from outside, read
   [Security](security.md#reaching-it-from-outside-the-office-only-if-the-owner-decides-so) first: a VPN, or HTTPS
   through a proxy; never port 80 forwarded from the router.
7. Any Apache rules you added to the old server to block registration or public e-mail copies are no longer needed:
   the new version closes both gaps itself.

Docker Desktop starts with Windows, and the containers restart by themselves: after a power cut the application comes
back once someone has signed in to Windows.

## 8. Every day after

- Backups and copies off the PC: [Backups and restore](backups-and-restore.md).
- New versions and security updates: [Updates](updates.md).
- The logs and what runs by itself: [Daily operation](daily-operation.md).

## 9. The way back

- **Before step 7**, nothing has changed for the users: keep working on the old version. `docker compose down` stops
  the new one.
- **After step 7**, to go back to the old version **with the latest data** (also what was registered on the new
  version): [Back to the old version](back-to-the-old-version.md) (`./ops.sh export-old`), and forward again from
  there when the new version is fixed. Going back *without* the new data (`docker compose stop`, then *XAMPP Control
  Panel → Start* Apache and MySQL) loses what was registered on the new version.
- **The new version's database from scratch:** `docker compose down -v` (it deletes only the new database, never the
  old one or any file), then `docker compose up -d`, and steps 4 and 5 again.
- `docker compose logs app` and *Διαχείριση → Αρχεία καταγραφής* show errors. An error page shows a «Κωδικός
  σφάλματος» to search for in the log ([Troubleshooting](troubleshooting.md)).

## See also

- [Install a new server](install.md)
- [Back to the old version](back-to-the-old-version.md)
- [Command-line tools](commands.md)
- [Configuration](configuration.md)

# Install a new server

This page installs the application on a Windows 11 PC with an **empty** database. To bring the data of the old
XAMPP version, follow [Move from the old version](moving-from-the-old-version.md) instead.

Time: about one hour. The first build of the image takes 10–20 minutes.

## Before you start

- **Where it may run.** The licence ([LICENSE](../../../LICENSE), in Greek) allows public bodies and non-profit bodies
  to run it free of charge, on a computer or server **on their own premises** or on the **sch.gr** infrastructure.
  A cloud server or another company's server, use by a business, and paid installation or support need the
  author's written permission; private persons and private schools may install it only to try it out.
- The Windows administrator's password of the PC.
- The address the users will type, for example `http://192.168.1.10` (the PC's address on the office network) or a
  name the office network gives it, for example `http://protocol.school.example`.
- Two new database passwords: any long random text. You will not need to type them again.
- The outgoing mail account (SMTP) and the mailbox of *Εισερχόμενα* (IMAP), if the office uses them.

## 1. Docker Desktop and Ubuntu

1. Install **Docker Desktop** for Windows from docker.com. The installer's *Configuration* page: **All-users
   installation** (it asks for the administrator's password), with **WSL 2**; leave *Allow Windows Containers*
   unticked. Not *Per-user installation*, even if it says *Recommended*: on a server it would belong to one Windows
   account only.
2. In Docker Desktop:
   - *Settings → General → Start Docker Desktop when you sign in*: **on**.
   - *Settings → Resources → WSL integration*: **on** for *Ubuntu* (after step 3).
3. Install **Ubuntu** in WSL. Open *PowerShell* as administrator and type:
   ```powershell
   wsl --install -d Ubuntu
   ```
   Restart Windows if it asks. Open *Ubuntu* from the Start menu and choose a user name and a password.
4. **A larger second drive?** If `C:` is small and the PC has another drive (e.g. a 2 TB `E:`), move Ubuntu's disk
   there **now**, while it is still small: the attachments and the application's backups will then grow on that drive.
   The steps (one command): [Keep the data on another drive](data-on-another-drive.md#move-ubuntus-disk-recommended).

**Why Ubuntu, and not only Docker Desktop?** It is not one or the other: Docker Desktop runs the application's
containers (inside WSL 2 anyway), and Ubuntu is the window where you type the commands and where the code is kept.
Do not run the application from *PowerShell* with the code under `C:\`:

- the system operator's tool `ops.sh` (backup, restore, moving the data to and from the old version) and the other
  scripts are written for Ubuntu's terminal (bash); they do not run in *PowerShell* or *cmd*;
- the code and the attachments (`storage\app`) are shared into the containers; from `C:\` this is much slower, on
  every page;
- the attachments' folders have Greek names and the application writes into them; Ubuntu's own disk handles both,
  a `C:\` folder seen from the containers may not.

You still reach the files from Windows' *File Explorer*: `\\wsl$\Ubuntu\home\<your user>\electronic_protocol`.

## 2. The code

In the Ubuntu window:

```bash
sudo apt update && sudo apt install -y git
git clone https://github.com/dipelaserasmus-del/electronic_protocol.git ~/electronic_protocol
cd ~/electronic_protocol
```

Keep the code in Ubuntu's own disk (`~`), not under `C:\` (`/mnt/c`). It is much faster there, and it accepts Greek
file names of any length.

## 3. The `.env` file

```bash
cp .env.example .env
nano .env
```

You can also open it from Windows with Notepad: `\\wsl$\Ubuntu\home\<your user>\electronic_protocol\.env`.

Change at least these lines:

| Line | Value |
|---|---|
| `APP_URL` | The address the users type, for example `http://192.168.1.10`. Password-reset e-mails link to it. |
| `APP_EXTRA_HOSTS` | The other names the users type, separated by commas: the PC's name when `APP_URL` has its IP address, or the other way round (e.g. `protocol.school.local`). The application answers to no other name (*400 Bad Request*): [Configuration](configuration.md#the-application). Empty if everyone types `APP_URL`. |
| `APP_PORT` | `80` (or another port, if port 80 is taken). |
| `APP_DEBUG` | `false` (as in the template). |
| `DB_PASSWORD`, `DB_ROOT_PASSWORD` | The two new passwords. |
| `LOG_CHANNEL` | `daily` (one log file per day), with `LOG_DAILY_DAYS=30`: the logs are kept 30 days. Both are the template's values. |
| `MAIL_…` | The outgoing mail account. |
| `IMAP_…` | The mailbox of *Εισερχόμενα*. |

Leave `APP_KEY` empty: step 4 fills it. Every line is explained in [Configuration](configuration.md).

**Note:** MySQL takes `DB_PASSWORD` and `DB_ROOT_PASSWORD` only when it creates the database the first time. Choose
them before step 4. Changing them later in `.env` does not change the database's passwords.

## 4. Start the containers

```bash
docker compose up -d --build
docker compose exec -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer app composer install --no-dev --optimize-autoloader --no-interaction
docker compose exec app php artisan key:generate --force
docker compose exec app chmod -R a+rwX storage bootstrap/cache
```

- The first command builds the image and starts `app`, `db`, `nginx` and `scheduler` (the timed jobs: the daily and
  the full backups, the test restores, the year packages, the nightly clean-ups).
- `composer install` downloads the PHP libraries into the code folder (`vendor`). It runs as your Ubuntu user, so
  the files stay yours. Until it has finished, `scheduler` waits and its log says so once a minute (*The scheduler
  waits for the libraries…*); it starts by itself afterwards.
- `key:generate` writes a new `APP_KEY` into `.env`.
- `chmod` lets the web server write into `storage` (files, logs) and `bootstrap/cache`. Nothing under `public/` (the
  folder the web server shows) needs to be writable.

Check that the four containers are *running*:

```bash
docker compose ps
```

## 5. An empty database

```bash
docker compose exec app php artisan migrate --force --seed
```

This creates all the tables, the five roles (*Διαχειριστής*, *Υπεύθυνος Πρωτοκόλλου*, *Αναθέτων*, *Συγγραφέας*,
*Αναγνώστης*) and the
default settings. It does not create any user.

## 6. The first administrator

1. Open `APP_URL` in the browser of the server, for example `http://localhost`.
2. The sign-in page shows a link *Εγγραφή*. Click it.
3. Fill in *Ονοματεπώνυμο*, *Όνομα χρήστη*, *E-mail*, *Κωδικός* (at least 8 characters) and *Ο κωδικός ξανά*, then
   *Εγγραφή*.
4. This user is a *Διαχειριστής*. Registration now **closes**: the link *Εγγραφή* disappears and the page refuses new
   registrations.

How registration works:

- It is open only when **both** are true: the file `storage/conf/.denyregister` does not exist, **and** the
  database has no active administrator.
- The first registration creates that file. Even if the file is deleted later, registration stays closed while an
  active administrator exists.
- All other users are created by an administrator in *Διαχείριση → Χρήστες* (see the
  [administrator manual](../admin/index.md)).

## 7. Open it to the office network

1. From another PC of the office, open `APP_URL`, and each other address the users type. *400 Bad Request* = that
   name is not in `APP_EXTRA_HOSTS` (step 3): add it, then `docker compose restart app`.
2. If it does not open: *Windows Defender Firewall → Advanced settings → Inbound rules → New rule → Port → TCP 80 →
   Allow the connection*, for *Private* networks only. Use your `APP_PORT` if it is not 80.
3. Optional: names instead of the IP address, `http://theseus.protokollo.local` and
   `http://ariadne.protokollo.local:8088`, working even with the internet down: [The office's names](lan-names.md).

## 8. After the installation

- As the administrator, fill in *Ρυθμίσεις* (the school's name, the mailbox account, the trash) and the stamp
  (*Ρυθμίσεις → Έντυπη σφραγίδα*). See the [administrator manual](../admin/index.md).
- Set a folder off the PC (`OFFSITE_BACKUP_DIR`), make a first full backup (*Διαχείριση → Αντίγραφα ασφαλείας →
  Πλήρες αντίγραφο τώρα*), and in *Ρυθμίσεις → Αντίγραφα ασφαλείας* turn on the daily backup and the *Προγραμματισμένο
  πλήρες αντίγραφο* and check the *Ωράριο λειτουργίας*. Run `./ops.sh restore-test` once: it gives the database user the
  right the test restore needs, then checks that first full backup (after a move with `./ops.sh import-old` the right is
  already given). Keep a copy of `.env` in a safe place (the application's backups do not hold it), and plan copies off
  the PC: [Backups and restore](backups-and-restore.md).
- After a restart of Windows, someone must sign in to Windows: Docker Desktop starts at sign-in, and then the
  containers start by themselves. Or let Windows sign in by itself and lock the screen at once
  ([Signing in by itself, then locking the screen](daily-operation.md#signing-in-by-itself)).

## See also

- [Configuration](configuration.md)
- [Move from the old version](moving-from-the-old-version.md)
- [Security](security.md)
- [Troubleshooting](troubleshooting.md)

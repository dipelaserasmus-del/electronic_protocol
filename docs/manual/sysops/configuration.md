# Configuration

This page lists every value of the `.env` file that the application reads, with its meaning and its default.

The file is `.env` in the code folder (`~/electronic_protocol/.env`). The template is `.env.example`. The `.env`
holds passwords: never send it to anyone and never put it in `git`.

**Everything is set here, never in the code.** Unlike the old version, no file under `config/` is edited for an
installation: the mailbox's server and password, and the mail folders, are `.env` values too. The template names
every value the application reads; the rarely changed ones are shown commented out with their default
(`# ATTACHMENT_MAX_KB=65536`): remove the `#` to change one. Laravel's own options that this application does not use
(Redis, Amazon S3, Pusher and similar) are not listed.

Settings that the administrator changes in the browser (*Ρυθμίσεις*) are not here: see the
[administrator manual](../admin/index.md).

## After you change `.env`

- For the application's values, restart the `app` and `scheduler` containers:
  ```bash
  docker compose restart app scheduler
  ```
  The application does not keep a cached copy of its configuration (nobody runs `php artisan config:cache`), but the
  running PHP processes keep the values they have read until they restart. Do not run `config:cache`; if someone did,
  undo it with `docker compose exec app php artisan config:clear`.
- For `APP_PORT`, recreate the containers:
  ```bash
  docker compose up -d
  ```
- `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` and `DB_ROOT_PASSWORD` are used by MySQL **only when it creates the
  database the first time**. Changing them later in `.env` does not change the database; the application would then
  fail to connect.

The column *Production* says what to do on the office server: **set** = you must give a value; **check** = look at it;
**keep** = leave as in the template.

## The application

| Key | Default | Production | Meaning |
|---|---|---|---|
| `APP_NAME` | `Ηλ. Πρωτόκολλο ΘΗΣΕΑΣ` | keep | The name in the browser's title and in e-mails. The session cookie's name is made from it: changing it signs everyone out. |
| `APP_ENV` | `production` | keep | Must be `production` on the server. |
| `APP_KEY` | empty | set | The secret key for sessions and cookies. Made by `php artisan key:generate --force`. A new key signs everyone out, and the users' phone codes (*Έλεγχος δύο βημάτων*), stored encrypted with it, must be set up again: run `users:reset-2fa --all` ([Command-line tools](commands.md#users)). No other data depends on it. |
| `APP_DEBUG` | `false` | keep `false` | `true` shows full technical details of every error to everyone. Never `true` on the server. |
| `APP_URL` | `http://localhost` | **set** | **The address the users type**, for example `http://192.168.1.10`. The links in password-reset e-mails are built from it. The server answers only to this address's name, the names in `APP_EXTRA_HOSTS` and `localhost` (below). |
| `APP_EXTRA_HOSTS` | empty | **check** | **The other names the users type** for the server, separated by commas: its IP address when `APP_URL` has its name, its name when `APP_URL` has the IP address, e.g. `192.168.1.10,protocol.school.local` (a port or `http://` may be written too; only the name counts). The application **answers to no other name**: a browser that opens it by a name that is not listed gets *400 Bad Request* (a short text, no page). This stops another site from reaching the office server through its own name («DNS rebinding»). `APP_URL`'s name, `localhost` and `127.0.0.1` always work. Every way the users open it must be listed: each PC's shortcut, bookmark or typed address. After a change `docker compose restart app`. See [Security](security.md#the-servers-names). |
| `APP_PORT` | `80` | check | The port of the PC where `nginx` answers. Read by `docker-compose.yml`, not by the application. |
| `OFFSITE_BACKUP_DIR` | empty (`storage/offsite`) | your choice | A folder outside the PC for the backups, daily and full (USB disk, network share, cloud-sync folder), as Ubuntu sees it, e.g. `/mnt/d/protocol-backups`. The containers see it as `/mnt/offsite`; the administrator writes that in *Ρυθμίσεις → Αντίγραφα ασφαλείας*. Read by `docker-compose.yml`; after a change `docker compose up -d`. See [Backups and restore](backups-and-restore.md#the-daily-backup-in-the-application). |
| `ARCHIVE_DIR` | empty (`storage/archive`) | your choice | The archive of old years, read by ΑΡΙΑΔΝΗ: a folder on another drive or a network share, as Ubuntu sees it, e.g. `/mnt/e/protocol-archive`. About 72 GB a year. The containers see it as `/mnt/archive`; *Διαχείριση → Παλαιά έτη (ΑΡΙΑΔΝΗ)* writes each year's package there. Nothing in it is encrypted: guard the folder. Read by `docker-compose.yml`; after a change `docker compose up -d`. See [The archive of old years](old-years-archive.md). |
| `ARIADNE_INTERNAL_URL` | empty (the setting *Διεύθυνση της ΑΡΙΑΔΝΗΣ*) | only if needed | The address at which the application's server (not the browsers) reaches ΑΡΙΑΔΝΗ, to count what a search finds in the old years (setting *Αναζήτηση και στην ΑΡΙΑΔΝΗ* in *Ρυθμίσεις → Αρχείο παλαιών ετών (ΑΡΙΑΔΝΗ)*). Empty: the browsers' address, which normally works when ΑΡΙΑΔΝΗ is on another computer of the network. Needed when the server cannot reach that address: inside the container `localhost` is the container itself, so for a ΑΡΙΑΔΝΗ on the same computer write e.g. `http://host.docker.internal:8088` (`docker-compose.yml` maps that name to the computer). Only `http://` or `https://`. The button *Αναζήτηση στην ΑΡΙΑΔΝΗ* always opens the browsers' address. After a change `docker compose restart app`. See [The archive of old years](old-years-archive.md#ariadnes-address). |
| `BACKUP_NOTIFY_EMAILS` | empty | your address | The system operator's e-mail (several: separated by commas): it gets the backups' e-mails, daily and full (*ΣΦΑΛΜΑ* in the subject on an error) without an account in the application. Administrators choose for themselves under ⚙ of *Αντίγραφα ασφαλείας*. After a change `docker compose restart app scheduler`. |
| `BACKUP_KEY` | empty | made by `./ops.sh backup-key` | The key of the **encrypted full backups** (44 characters), used only when the administrators turn on *Κρυπτογράφηση των πλήρων αντιγράφων*. Never on the backup disk. **Keep a copy apart from the server** (written down, printed or in a password manager): without it the encrypted backups cannot be read, not even to restore them. Read at every request: no restart needed. |
| `BACKUP_OLD_KEYS` | empty | written by `./ops.sh backup-key --new` | Earlier keys (separated by commas), so the backups made with them stay readable. |
| `APP_TIMEZONE` | `Europe/Athens` | keep | The time zone of every date the application shows and fills in. Dates already saved are not converted if you change it. |
| `ASSET_URL` | empty | keep empty | Another address for the pages' styles and scripts. Not needed. |

## Logs

| Key | Default | Production | Meaning |
|---|---|---|---|
| `LOG_CHANNEL` | `daily` | keep | One file per day, `storage/logs/laravel-YYYY-MM-DD.log`; old ones are deleted. The older value `stack` writes the same daily files. |
| `LOG_DAILY_DAYS` | `30` | keep | How many days of log files are kept: the retention policy ([How long the logs are kept](daily-operation.md#how-long-the-logs-are-kept)). |
| `LOG_LEVEL` | `debug` (`warning` in the template) | keep `warning` | The lowest level written: `warning` keeps warnings and errors, which is almost all the application itself writes (`info` adds a few notes, e.g. why ΑΡΙΑΔΝΗ's count was unavailable); `debug` keeps everything. |

## Database

| Key | Default | Production | Meaning |
|---|---|---|---|
| `DB_CONNECTION` | `mysql` in the template | keep | Must be `mysql`. Without this line the application would look for another kind of database. |
| `DB_HOST` | `db` | keep | The name of the database container. |
| `DB_PORT` | `3306` | keep | |
| `DB_DATABASE` | `laravel` | keep | The database's name. Also the start of each backup file's name. |
| `DB_USERNAME` | `laravel` | keep | The database user of the application. |
| `DB_PASSWORD` | `change-me` in the template | **set** | That user's password: long random text. |
| `DB_ROOT_PASSWORD` | `change-me-too` in the template | **set** | MySQL's administrator password. Used by `docker-compose.yml` and by the restore commands, not by the application. |
| `MYSQLDUMP_PATH` | empty | keep empty | The program that *Διαχείριση → Αντίγραφα ασφαλείας* (and the daily backup with the database) runs. Empty = `mysqldump` (or `mariadb-dump`) found in the image. Only those two programs are ever run. |

## Records, printouts and files

| Key | Default | Production | Meaning |
|---|---|---|---|
| `AUDIT_KEEP_DAYS` | empty (= 0) | check | Days that *Ιστορικό ενεργειών* keeps entries. Older entries are removed once a day. Empty or `0` keeps everything. Example: `1825` = five years. |
| `PRINT_MAX_ROWS` | `5000` | keep | What *Έως πόσα πρωτόκολλα* starts from on the page *Εκτύπωση*. Users can change it for one print, up to 8000 for the book and 6000 for the attachments and Excel. A larger value here is allowed and needs more memory for PHP. |
| `ATTACHMENT_MAX_KB` | `65536` (64 MB) | keep | The largest attachment, in KB. PHP and nginx accept 66 MB per request (64 MB per file plus the request's own packaging): see [Troubleshooting](troubleshooting.md#uploads-are-refused). |
| `ATTACHMENT_PREVIEW_MAX_KB` | `10240` (10 MB) | keep | The largest Word, spreadsheet or text file that is converted for the preview. Larger ones are only downloaded. |

## Sessions, cache and background work

| Key | Default | Production | Meaning |
|---|---|---|---|
| `SESSION_DRIVER` | `database` in the template | keep | Where sign-ins are kept. |
| `SESSION_LIFETIME` | `120` | check | Minutes without activity before a user is signed out. |
| `SESSION_SECURE_COOKIE` | empty | keep empty | Empty = automatic: over HTTPS the cookies are marked *Secure*, over plain HTTP they are not. `true` forces it (see [Security](security.md)). |
| `TRUSTED_PROXIES` | empty | only behind an HTTPS proxy | The address(es) of another server in front of this one that does HTTPS (comma-separated, ranges allowed). `*` is not accepted (it trusts nobody). Empty trusts none: the forwarded `X-Forwarded-Proto` is ignored. See [Security](security.md). |
| `LOGIN_MAX_PER_USER` | `20` | keep | Wrong passwords for one user name, from any computers, before its sign-ins wait. `0` = off. |
| `LOGIN_MAX_PER_IP` | `50` | keep | Wrong passwords from one computer, for any user names, before its sign-ins wait. `0` = off: only if every sign-in in *Ιστορικό ενεργειών* shows the same address (then one person's mistakes would make everybody wait). |
| `LOGIN_LIMIT_MINUTES` | `15` | keep | How long the two counters above remember a wrong password. |
| `AUTH_REMEMBER_DAYS` | `30` | check | How many days a sign-in with *Να με θυμάσαι* lasts on that browser, also after it is closed and after `SESSION_LIFETIME` (it signs the browser in again by itself). `0` hides *Να με θυμάσαι*: everyone signs in again after `SESSION_LIFETIME` without activity. The owner's choice: 30 suits each user's own office PC; shorter (or `0`) if PCs are shared. The server checks the days too: a remembered sign-in older than them is refused, even from a copied cookie, and lowering the value (or `0`) applies at once to the browsers already remembered. It also ends when its user signs out (*Έξοδος*), the password changes or the user is deactivated. After a change `docker compose restart app`. Laravel's own default was 400 days. |
| `SESSION_DOMAIN` | empty | keep empty | |
| `CACHE_STORE` | `file` | keep | Files in `storage/framework/cache`. An older `.env` with `CACHE_DRIVER` instead still works. |
| `QUEUE_CONNECTION` | `sync` | keep `sync` | Work is done at once. There is no background worker, so do not change it. |
| `BCRYPT_ROUNDS` | `10` | keep | The cost of the password hashes. |

## Outgoing mail (receipts, assignment notices, password reset)

| Key | Default | Production | Meaning |
|---|---|---|---|
| `MAIL_MAILER` | `smtp` | keep | `smtp` sends mail. `log` writes each e-mail into the log instead (useful for a test). |
| `MAIL_HOST` | — | **set** | The SMTP server, for example `smtp.school.example`. |
| `MAIL_PORT` | `587` | set | `465` = encrypted from the start (SSL). Any other port = plain start, then encryption (STARTTLS) if the server offers it. |
| `MAIL_USERNAME`, `MAIL_PASSWORD` | empty | set | The account of the SMTP server. |
| `MAIL_FROM_ADDRESS` | — | **set** | The sender's address of every e-mail, for example `protocol@school.example`. |
| `MAIL_FROM_NAME` | `Ηλ. Πρωτόκολλο ΘΗΣΕΑΣ` in the template | check | The sender's name. |
| `MAIL_TIMEOUT` | `10` | keep | Seconds to wait for the SMTP server, so a slow server does not stop a save. |
| `MAIL_ENCRYPTION` | — | — | Not used by this version: the port decides (see `MAIL_PORT`). |

## Incoming mail (the *Εισερχόμενα* page)

| Key | Default | Production | Meaning |
|---|---|---|---|
| `IMAP_HOST` | — | **set** | The mailbox server, for example `imap.school.example`. |
| `IMAP_PORT` | `993` | set | `993` with `ssl`; `143` with `starttls` or `tls`. |
| `IMAP_ENCRYPTION` | `ssl` | set | `ssl`, `starttls`, or `tls`. `tls` on any port except 993 means STARTTLS (as in the old version, so the old `.env` values keep working). |
| `IMAP_VALIDATE_CERT` | `true` | keep `true` | Check the server's certificate. `false` only for a server with a self-made certificate, and only on the office network. |
| `IMAP_USERNAME`, `IMAP_PASSWORD` | empty | **set** | The mailbox account. |
| `IMAP_PROTOCOL` | `imap` | keep | |
| `IMAP_DEFAULT_ACCOUNT` | `default` | keep | The account name used inside the application. |
| ~~`IMAP_TIMEOUT`~~ | — | remove | No longer read. How long the application waits for the mail server is chosen by an administrator in *Ρυθμίσεις* → *Εισερχόμενα* (30, 60 or 120 seconds; default 60). A line left in an old `.env` does nothing. |
| `IMAP_FOLDER_REGISTERED` | `INBOX.inProtocol` | check | The folder a registered e-mail moves to. Created the first time it is needed. |
| `IMAP_FOLDER_READ` | `INBOX.beenRead` | check | The folder an e-mail marked *Αναγνωσμένο* moves to. Created the first time it is needed. |

The folder *Εισερχόμενα* reads is not here: an administrator chooses it in *Ρυθμίσεις → Λογαριασμός εισερχομένων →
Φάκελος εισερχομένων* (`INBOX` by default), from the folders the mail server lists. That folder is never created by
the application; if it is deleted or renamed on the server, *Εισερχόμενα* says so.

When you move from the old version, the old server may have these values in its code instead of its `.env`: the
mailbox's server, user name and password in `config/imap.php` (the accounts `sch` or `gmail`) and the folders in
`config/imapFolders.php`. Copy them into `IMAP_…` above and into *Ρυθμίσεις* (see
[Moving from the old version](moving-from-the-old-version.md)).

The application creates the two folders above without subscribing to them. On the mail server of the Πανελλήνιο
Σχολικό Δίκτυο (sch.gr) they are created unsubscribed, so webmail and mail programs do not show them until someone
subscribes to them (see [Troubleshooting](troubleshooting.md), «*Εισερχόμενα* is empty or slow»).

## Keys for development only

`TEST_IMAP_…`, `TEST_SMTP_…`, `TEST_MAIL_ONLY_TO` and `ASSETS_AUTO_BUILD` are for the developers' copies. Do not put
them in the server's `.env`.

## See also

- [Install a new server](install.md)
- [Security](security.md)
- [Troubleshooting](troubleshooting.md)

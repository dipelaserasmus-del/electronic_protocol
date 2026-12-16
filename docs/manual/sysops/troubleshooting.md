# Troubleshooting

This page lists common problems of the server, how to find their cause, and how to fix them.

Start every check in the Ubuntu window, in the code folder:

```bash
cd ~/electronic_protocol
docker compose ps
```

## The page does not open

1. **Is Docker Desktop running?** Its whale icon must be in the Windows taskbar. If `docker compose ps` says it
   cannot connect, start Docker Desktop and wait a minute.
2. **Are the containers running?** `docker compose ps` must show `app`, `db`, `nginx` and `scheduler` as *running*. If not:
   ```bash
   docker compose up -d
   docker compose logs --tail 50 nginx
   ```
3. **Is the port free?** If `nginx` stops with «port is already allocated», another program uses port 80 (often
   XAMPP's Apache). Stop it in the *XAMPP Control Panel* and untick it in *Config → Autostart*, or set another
   `APP_PORT` in `.env` and run `docker compose up -d`.
4. **Does it open on the server itself?** Open `http://localhost` (or `http://localhost:<APP_PORT>`) on the server.
   - If it opens there but not on other PCs: the **Windows firewall**. Add an inbound rule: *Windows Defender Firewall
     → Advanced settings → Inbound rules → New rule → Port → TCP 80 → Allow the connection*, for *Private* networks.
   - Check that the PC's address has not changed (`ipconfig` in *PowerShell*). Ask whoever manages the office network
     to give the PC a fixed address, and keep `APP_URL` equal to it.
5. **«400 Bad Request: this server does not answer to that name»** (a short text, no page): the address typed is not
   the server's name in `APP_URL` nor one of `APP_EXTRA_HOSTS`. Add it to `APP_EXTRA_HOSTS` in `.env` (for example the
   PC's new IP address, or its name), then `docker compose restart app`
   ([Configuration](configuration.md#the-application)). The name that was refused is in the application's log
   («Refused a request for the name …», *Αρχεία καταγραφής* or `storage/logs/`), once an hour per name.

## Error 502 or 504

- **502 Bad Gateway**: `nginx` works but cannot reach `app`. The `app` container is stopped, is starting, or fails:
  ```bash
  docker compose logs --tail 100 app
  docker compose restart app
  ```
  Right after a start or an update, `app` may still be building the pages' styles: wait one or two minutes. If the log
  says that `vendor/autoload.php` is missing, run `composer install` (see [Updates](updates.md)); `scheduler` then
  says *The scheduler waits for the libraries…* and starts by itself once they are there.
- **504 Gateway Time-out**: a request took longer than **180 seconds** (the limit in
  `docker/nginx/conf.d/app.conf`). This happens almost only in *Εισερχόμενα*, when the mail server is very slow. The
  application waits for each step of the mail server as long as an administrator chose in *Ρυθμίσεις* →
  *Εισερχόμενα* → *Χρόνος αναμονής του διακομιστή email* (30, 60 or 120 seconds; default 60), and there are several
  steps. With 120 seconds two slow steps in a row can reach the 180 seconds: if 504 appears often, ask an
  administrator to choose 60. When the mail server is slow, the inbox page itself says so; try again later. A 504
  after *Καταχώριση* may come after the protocol was saved, while the mail server was still moving the e-mail: it can
  then stay in *Εισερχόμενα*, but it is not registered twice. Another click on *Καταχώριση* (by anyone) only says, in
  amber, «Η φόρμα σας ΔΕΝ καταχωρίστηκε», by whom and with which number it was registered, and *Αναγνωσμένο* moves it
  out of the inbox.

## An error page with «Κωδικός σφάλματος»

An unexpected error shows the page *Κάτι πήγε στραβά* with a code, for example `E-7K2QX9`. The same code is written in
the log with the full description.

- An administrator who is signed in also sees *Τεχνικές λεπτομέρειες* on the error page.
- In the browser: *Διαχείριση → Αρχεία καταγραφής*, the day of the error, search for the code.
- In the Ubuntu window:
  ```bash
  grep -rn "E-7K2QX9" storage/logs/
  ```
  The lines after it show the error and where it happened. Send that text (never the `.env`) to whoever maintains the
  application.

## E-mails are not sent

Receipts, assignment notices and password-reset e-mails use `MAIL_…` in `.env`.

1. Check `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` and `MAIL_FROM_ADDRESS` ([Configuration](configuration.md)).
   Port `465` means SSL; `587` means STARTTLS. Many mail servers accept only the account's own address as
   `MAIL_FROM_ADDRESS`.
2. After a change: `docker compose restart app scheduler` (the backups' e-mails are sent by `scheduler`).
3. Send a test e-mail (use your own address):
   ```bash
   docker compose exec app php artisan tinker --execute="Illuminate\Support\Facades\Mail::raw('Test', fn(\$m) => \$m->to('you@school.example')->subject('Test'));"
   ```
   An error is printed at once. No output means that the mail server accepted the e-mail.
4. Look in the log for the error of a failed sending (*Διαχείριση → Αρχεία καταγραφής*, search «mail» or the server's
   name).
5. If it waits and then fails: the network may block outgoing port 587 or 465. Ask whoever manages the network.
6. Receipts that failed while the server was silent are sent later by themselves only when an administrator has turned on
   *Αυτόματη αποστολή αργότερα, για τις αποδείξεις που δεν στάλθηκαν* (*Ρυθμίσεις → Ειδοποιήσεις*); the list below that
   setting shows what waits and why.

## *Εισερχόμενα* is empty or slow

1. *Ρυθμίσεις → Λογαριασμός εισερχομένων*: the account must be the one set in `.env` (see the
   [administrator manual](../admin/index.md)).
2. Check `IMAP_HOST`, `IMAP_PORT`, `IMAP_ENCRYPTION`, `IMAP_USERNAME`, `IMAP_PASSWORD`, then
   `docker compose restart app`.
3. The inbox page says what went wrong:
   - the server was **slow**: try again later, or ask an administrator to choose a longer *Χρόνος αναμονής του
     διακομιστή email* (*Ρυθμίσεις* → *Εισερχόμενα*). If it happens often, or for hours, the administrator can turn on
     *Λήψη όλων των email στο παρασκήνιο* and *Καταχώριση χωρίς αναμονή του διακομιστή email* there, so that work goes on
     ([Inbox and e-mail](../admin/inbox-and-mail.md#when-the-mail-server-does-not-answer));
   - the server **refused the user name or password**: check the account;
   - **other** (name not found, connection refused, certificate): search the log for the error code it shows;
   - the **folder** was not found: the folder chosen in *Ρυθμίσεις → Λογαριασμός εισερχομένων → Φάκελος
     εισερχομένων* was deleted or renamed on the mail server; an administrator chooses another one.
4. A **certificate** error: the mail server's certificate is not valid for `IMAP_HOST`. Use the exact name the mail
   provider gives. Only for a server on the office network with a self-made certificate, set
   `IMAP_VALIDATE_CERT=false`.
5. Only e-mails of the last days are shown (*Ρυθμίσεις → Εισερχόμενα*). E-mails already registered or marked as
   read are moved to the mail folders `IMAP_FOLDER_REGISTERED` and `IMAP_FOLDER_READ` (`INBOX.inProtocol` and
   `INBOX.beenRead`), so they leave the inbox. The page shows the folder it reads next to its title (*Φάκελος: …*).
6. The folders `inProtocol` and `beenRead` **do not show** in webmail or a mail program. On the Πανελλήνιο Σχολικό
   Δίκτυο (sch.gr) mail server the application creates them, but nobody is subscribed to them, and mail programs list
   only subscribed folders. The e-mails are there. Subscribe to both folders (under *Εισερχόμενα*) in webmail's folder
   settings, or in Thunderbird with right-click on the account → *Subscribe…*.

## Uploads are refused

The largest file is **64 MB**, set in three places that must agree (nginx and `post_max_size` 2 MB more, for the
request's own packaging):

| Where | Line | After a change |
|---|---|---|
| `docker/php/local.ini` | `upload_max_filesize=64M`, `post_max_size=66M` | `docker compose up -d --build` (the file is copied into the image) |
| `docker/nginx/conf.d/app.conf` | `client_max_body_size 66m;` | `docker compose restart nginx` |
| `.env` | `ATTACHMENT_MAX_KB=65536` | `docker compose restart app` |

- The form does not send a file over the limit. If nginx still refuses a request (413), the form shows *Το αρχείο δεν
  ανέβηκε: ίσως είναι πολύ μεγάλο ή διακόπηκε η σύνδεση. Δοκιμάστε ξανά.*; a raw *413 Request Entity Too Large* page
  means nginx's limit is below the application's.
- A Greek message next to the file comes from the application: the file is too large, or of a type that is never
  accepted (programs and scripts such as `.exe`, `.bat`, `.js`, `.php`, `.html`, `.svg`). This is on purpose.
- Changing the first two files makes `./ops.sh update` stop later (see [Updates](updates.md)). Prefer to keep 64 MB.

## Permission errors on `storage`

The log or the error page says «Permission denied» or «failed to open stream», often after a command was run inside
the container (commands run there as the administrator `root`, and the web server cannot then write to what they
created). Give the rights back:

```bash
docker compose exec app chmod -R a+rwX storage bootstrap/cache
```

The other way round, `./ops.sh backup`, `update` or `export-old` stopping with
`tar: …: Cannot open: Permission denied` (or `cp: cannot open`): a folder the application made was closed to the server's own user. The current
`ops.sh` opens such folders for reading before it copies them; an older one needs
`docker compose exec app chmod -R a+rX storage/app` first ([Updates](updates.md#if-the-update-stops-before-it-starts)).

## Pages without style

If the pages show plain text without colours or menus, the build of the styles failed when `app` started (it needs
the internet the first time). Look for «the frontend could not be built»:

```bash
docker compose logs app | grep -i frontend
docker compose restart app
```

## Sign-in problems

- **«Πολλές προσπάθειες σύνδεσης…»**: after 5 wrong passwords, that user name is locked on that computer for one
  minute, even with the right password. Wait one minute. If the message names more seconds (up to 15 minutes), one of
  the counters against password-guessing programs is full: 20 wrong passwords for this user name from any computers,
  or 50 from this computer (see [Security](security.md)). *Ιστορικό ενεργειών* shows *Αναμονή σύνδεσης (πολλές
  αποτυχίες)* and *Αποτυχημένη σύνδεση* with the addresses: many addresses or user names you do not know are a program
  trying passwords. If every sign-in shows the **same** address, the server does not see the users' computers (see
  [Security](security.md)).
- **The user cannot sign in at all**: in *Διαχείριση → Χρήστες* the user must be *Ενεργός*. An administrator can also
  set a new password there.
- **Lost phone (*Έλεγχος δύο βημάτων*)**: an administrator clicks *Επεξεργασία* on that user in *Διαχείριση →
  Χρήστες*, then *Επαναφορά (χάθηκε το κινητό)*. If it is the only administrator:
  `docker compose exec app php artisan users:reset-2fa <username>`. After a new `APP_KEY` the phones' keys stored before can no
  longer be read: `users:reset-2fa --all` ([Command-line tools](commands.md#users)).
- **«Ξεχάσατε τον κωδικό;»** sends an e-mail with a link. The link is built from `APP_URL`: if it points to a wrong
  address, correct `APP_URL` and restart `app`. The forms accept 5 requests a minute per computer. The e-mail needs
  working outgoing mail (above).
- **«Η σελίδα έληξε» (error 419)**: the page was open longer than `SESSION_LIFETIME` minutes. Reload the page and
  sign in again.
- **The only administrator cannot sign in and e-mail does not work**: set a new password from the command line
  (replace the user name and the password):
  ```bash
  docker compose exec app php artisan tinker --execute="App\Models\User::where('username', 'admin')->first()->update(['password' => Illuminate\Support\Facades\Hash::make('a-new-long-password')]);"
  ```
  The history records that the password changed.

## Wrong dates or times

- Every date of the application follows `APP_TIMEZONE` (default `Europe/Athens`). A difference of 2 or 3 hours means
  that `APP_TIMEZONE` is wrong or missing.
- A difference of some minutes: compare the clocks.
  ```bash
  date
  docker compose exec app date
  ```
  The containers use the time of WSL. If it is behind the Windows clock (it can happen after the PC sleeps), run
  `wsl --shutdown` in *PowerShell*, then start Docker Desktop again. The containers start again by themselves.

## The daily backup was not made, or failed

The administrators get an e-mail with *ΣΦΑΛΜΑ*, or see a message on every page:

- *Δεν έγινε το αντίγραφο ασφαλείας …* (yellow): nothing ran. `docker compose ps scheduler` must say *running*; if
  not, `docker compose up -d`. `docker compose logs --tail 20 scheduler` shows a line for `backups:daily` every minute.
- *… δεν γράφτηκε στον φάκελο που ορίσατε* (yellow): the folder of `OFFSITE_BACKUP_DIR` was not available (disk
  unplugged, NAS off, no permission). The archive is in `storage/app/arxeio/backups/daily`. Connect the disk, then
  `ls -ld <folder>` (the containers write as `www-data`: `chmod a+rwx <folder>` if needed).
- *Στο αντίγραφο ασφαλείας της … λείπουν N συνημμένα* (yellow): some attachment files the database names are not on
  the server's disk; their names are in the backup's CSV file. Look for them (a restore by hand, a disk error) before
  they are needed.
- *… απέτυχε: …* (red): the reason follows; the details are in [Log files](../admin/logs.md) at that time. A full disk is
  the most common cause ([Daily operation](daily-operation.md#disk-space)). It is tried again after half an hour, three
  times; what was not saved goes into the next good backup.
- A backup whose time falls in the working hours (*Ρυθμίσεις → Αντίγραφα ασφαλείας → Ωράριο λειτουργίας*) is made
  when they end; that is not an error.

## A full backup stays «Σε αναμονή», or failed

- *Σε αναμονή* for more than two minutes, and the page says *Η υπηρεσία «scheduler» δεν λειτουργεί*: the `scheduler`
  container makes it, and it is not running. `docker compose ps scheduler` must say *running*; if it is not listed at
  all, the installation was updated without starting the new container: `docker compose up -d` creates it (updating
  the code with `git pull` alone never does; `./ops.sh update` does). The log shows a line for `backups:full` and `scheduler-heartbeat` every
  minute (`docker compose logs --tail 20 scheduler`); the page's message goes away within a minute. The waiting backup
  starts then, or the administrator cancels it (*Ακύρωση*).
- *Σε αναμονή* for more than two minutes while the scheduler **runs** (no red message), and the log has no
  `backups:full` line: the scheduler still holds the lock of a backup that was cut off (the PC or Docker restarted in
  the middle). `docker compose restart scheduler` releases it as it starts; within a minute the backup starts.
  `docker compose exec scheduler php artisan schedule:list` shows *Has Mutex* next to `backups:full` while it is held.
- *Σε αναμονή* while the scheduler runs, and the logs (`grep -rn "framework/cache" storage/logs/`) say «Permission
  denied» or «Operation not permitted» for a file under `storage/framework/cache`: a command run as `root` left it
  there. `./ops.sh restore`, `update` and `import-old` fix this by themselves; by hand:
  `docker compose exec app chmod -R a+rwx storage/framework/cache` (with a small `x`: the files must be open to
  everyone exactly as the application makes them).
- *Σφάλμα* (red, also by e-mail and as a message on every page): the reason follows. *Φάκελος …*: the folder of
  `OFFSITE_BACKUP_DIR` was not available (connect the disk; `chmod a+rwx <folder>` if the containers cannot write). A
  full disk is the other common cause ([Daily operation](daily-operation.md#disk-space)): the first full backup needs
  about the size of `storage/app` free in the backups' folder. Nothing half-written is left; click *Πλήρες αντίγραφο
  τώρα* again.
- *Έλεγχος* found missing or damaged files (red): that backup is not safe to restore. Make a new full backup, and check
  the disk of the backups' folder.

## A drive is running out of space, or its measurement is old

The administrators see a message on every page, and *Αντίγραφα ασφαλείας* shows the drive in yellow or red
([Backups, Space](../admin/backups.md)):

- *Ο δίσκος … έχει ελεύθερο μόνο το …* (yellow, or red under the red limit): the drive itself is filling. Free space
  on it: `./ops.sh cleanup` ([details](ops-sh.md#cleanup-what-piles-up)), fewer full backups kept
  (*Ρυθμίσεις → Αντίγραφα ασφαλείας*), old files of other programs, or the data on a bigger drive
  ([Data on another drive](data-on-another-drive.md)). The message goes away by itself at the next measurement
  (30 minutes) once there is room.
- *Ο δίσκος … έχει ελεύθερα …, λιγότερα από όσα χρειάζεται η εφαρμογή εκεί …*: the percent is fine, but the drive has
  less room than the next backups or a restore need (the message says what it counts). The same remedies.
- *Ο ελεύθερος χώρος των δίσκων μετρήθηκε τελευταία φορά …*: the server no longer measures. `./ops.sh status` says
  why under *Free space*: cron not running in WSL (`sudo systemctl enable --now cron`, see
  [`disk-report`](ops-sh.md#disk-report-the-drives-free-space)) or the cron lines gone (`./ops.sh disk-report --install`).
  `storage/logs/disk-report.log` has the last run's messages.
- *Εκτίμηση: ο δίσκος … θα γεμίσει σε …*: only an estimate from the last weeks' growth; a year imported or a large
  deletion changes it at once. Check the drive and plan the space, but do not rely on the estimate alone.

## A test restore failed

The page and the e-mail say why:
- **«δεν έχει δικαίωμα να φτιάξει τη βάση δοκιμής»:** run `./ops.sh restore-test` once (it gives the database user that
  right, then tests).
- **«Λείπει ή έχει αλλοιωθεί: …»:** a file of the backup is damaged on the disk. Make a new full backup, check the
  backups' disk, and test again.
- **Different counts:** the backup does not hold what it listed when it was made. Make a new full backup and test
  again; if it repeats, keep the backup and the e-mail and ask for help.
- **«Διακόπηκε πριν ολοκληρωθεί»:** the PC or Docker was switched off during the test. Nothing was changed; ask for a
  new one on the page.

A failed test never changes the application or its data.

## A restore failed, or the application stayed closed

- *Σε αναμονή* for more than two minutes: the `scheduler` is not running (as above); the administrator can cancel it.
- *Σφάλμα* with «Δεν έγινε καμία αλλαγή»: the backup was refused before anything changed (a damaged file, a backup of a
  newer version, a full disk for the safety backup). The application is as before.
- *Επέστρεψε όπως ήταν*: something failed while the data was being replaced, and the state before was put back. The
  reason follows; the application is open.
- The application **stays closed** (every page says «Αυτή τη στιγμή η εφαρμογή δεν είναι διαθέσιμη. Εκτελούνται
  εργασίες συντήρησης.») and the message says the roll-back failed too: the data may be
  half-replaced. Run the command the message gives: `./ops.sh restore-full --recover <folder>` (the safety backup's
  folder; it needs no table of the database). It reopens the application when done. Only if that is impossible: `docker compose exec app php
  artisan up` opens it as it is; then restore by hand ([Backups and restore](backups-and-restore.md)).
- A restore *Διακόπηκε* (the server was switched off during it): check the application; if anything is wrong, restore
  the *πριν από επαναφορά* backup.

## The database does not start

`db` stays *starting* or *unhealthy*, and the application shows errors:

```bash
docker compose logs --tail 100 db
df -h ~
```

A full disk is the most common cause ([Daily operation](daily-operation.md#disk-space)). Never run
`docker compose down -v`: it deletes the database. If the database is damaged, restore a backup
([Backups and restore](backups-and-restore.md)).

## See also

- [Configuration](configuration.md)
- [Daily operation](daily-operation.md)
- [Command-line tools](commands.md)
- [Security](security.md)

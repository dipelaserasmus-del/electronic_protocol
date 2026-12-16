# Daily operation

This page explains what the server does by itself, where the logs are, and what to look at from time to time.

<a id="what-starts-by-itself"></a>
## What starts by itself

- **Docker Desktop** starts when a user signs in to Windows (if *Settings → General → Start Docker Desktop when you
  sign in* is on).
- **The containers** `app`, `db`, `nginx` and `scheduler` start with Docker Desktop and restart after a crash
  (`restart: unless-stopped`). A container that you stopped with `docker compose stop` stays stopped until
  `docker compose start` or `docker compose up -d`.
- After a power cut or a restart of the PC, the application is back once someone has signed in to Windows and Docker
  Desktop has started (one or two minutes).

To see the state:

```bash
cd ~/electronic_protocol
docker compose ps
```

All four must be *running* (`db` also *healthy*).

<a id="signing-in-by-itself"></a>
### Signing in by itself, then locking the screen

So that nobody has to sign in after a restart (or after the BIOS switches the PC on), Windows can sign in to the
administrator's account by itself and lock the screen at once. Docker Desktop and the other startup apps keep starting
and running behind the lock screen; anyone at the PC must still type the administrator's password. Applied on the
office's server in December 2026 (owner) and working.

1. **Sign in by itself:** Microsoft Sysinternals **Autologon** (`autologon.exe`), run as the administrator: user name,
   domain (the PC's name) and password, then *Enable*. It keeps the password encrypted as an LSA secret, not in plain
   text in the registry. To undo: run `autologon.exe` again and click *Disable*.
2. **Lock at once:** a scheduled task *Lock after auto-logon*: at the sign-in of that user, 10 seconds later, it runs
   `rundll32.exe user32.dll,LockWorkStation` interactively as that user, also on battery. Create it in *PowerShell* as
   the administrator, **pasted as one line** (pasted as several lines, the commands ran in the wrong order and all
   failed):
   ```powershell
   $user = "$env:USERDOMAIN\$env:USERNAME"; $a = New-ScheduledTaskAction -Execute "rundll32.exe" -Argument "user32.dll,LockWorkStation"; $t = New-ScheduledTaskTrigger -AtLogOn -User $user; $t.Delay = "PT10S"; $p = New-ScheduledTaskPrincipal -UserId $user -LogonType Interactive; $s = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries; Register-ScheduledTask -TaskName "Lock after auto-logon" -Action $a -Trigger $t -Principal $p -Settings $s
   ```
   Try it without a restart: `Start-ScheduledTask -TaskName "Lock after auto-logon"` (the screen locks).

Security: turn on **BitLocker** on the system drive (the password for the automatic sign-in is stored on the disk);
give everyone else a standard (non-administrator) Windows account; after each start the desktop is open as the
administrator for about 10 seconds, before the lock.

## What runs once a day by itself

The container `scheduler` runs the application's timed jobs (Laravel's scheduler, checked every minute). The daily
clean-up runs at midnight, and once an hour after that until it has run that day, but never during the
[working hours](../admin/settings.md#working-hours) (*Ρυθμίσεις → Αντίγραφα ασφαλείας → Ωράριο λειτουργίας*, by default
Monday to Friday 07:00–17:00, and the hour before). As a second way in, the **first page that a signed-in user opens
outside the working hours** starts it too, after the page has been sent (the user does not wait). It does three things:

1. Deletes for good the **protocols** that have been in the trash longer than *Ρυθμίσεις → Κάδος* allows, with their
   files.
2. Deletes for good the **attachments** that have been in the trash that long (default 30 days; 0 = keep them until
   an administrator empties the trash).
3. Removes the **history entries** (*Ιστορικό ενεργειών*) older than `AUDIT_KEEP_DAYS` (empty or 0 = keep
   everything).

It runs only once per day, even if many users sign in at the same moment. If the server was off, it runs at the first
hour outside the working hours once it is on again. If one of its steps fails (the disk or the database not
answering, say), the others still run and the whole clean-up is tried again the next hour. What it deletes is written in the history as an automatic action.

You can also run the same work by hand: see [Command-line tools](commands.md) (`attachments:purge-trash`, `audit:purge`).

**The daily backup** (when an administrator has turned it on in *Ρυθμίσεις → Αντίγραφα ασφαλείας*) is made by the
`scheduler` container at the chosen time or, if the PC was off then, when it is on again, but not during the working
hours (then when they end). Only that container makes
it: if it is stopped, no backup is made and the administrators see a yellow message after two hours. See
[Backups and restore](backups-and-restore.md#the-daily-backup-in-the-application). The full backups of
*Διαχείριση → Αντίγραφα ασφαλείας* are made by the same container at the time set in *Ρυθμίσεις → Αντίγραφα
ασφαλείας* (*Προγραμματισμένο πλήρες αντίγραφο*, outside the working hours), or when an administrator clicks
*Πλήρες αντίγραφο τώρα*.

These jobs never run at the same time: when several wait, they run [one after the
other](../admin/settings.md#one-after-the-other), the daily backup first, then the full backup, the test restore and
the clean-ups.

<a id="switching-the-server-off-at-night"></a>
### Switching the server off at night

If the PC is switched off every evening (a Windows scheduled task) and switched on in the morning (the BIOS), the
jobs can only run in the hours between the end of the working hours and the shutdown. Check three things:

1. **Someone signs in to Windows after the PC switches on.** Docker Desktop, and with it the `scheduler` container,
   starts only then (see [What starts by itself](#what-starts-by-itself)). A PC that switches itself on and waits at
   the sign-in screen runs nothing, unless it signs in by itself
   ([Signing in by itself, then locking the screen](#signing-in-by-itself)).
2. **The times fit in that window.** The administrator sets them in *Ρυθμίσεις → Αντίγραφα ασφαλείας* (an example is in
   [A server switched off every evening](../admin/settings.md#one-after-the-other)). A full backup must also finish
   before the shutdown: the first one copies every file and can take hours, the later ones only the new files. On the
   backups page each row shows how long it took.
3. **The shutdown stops Docker first.** In the scheduled task, quit Docker Desktop a few minutes before the shutdown
   (or switch off later), so a job is not cut off half-way. A job that was cut off is marked «Διακόπηκε πριν
   ολοκληρωθεί» and tried again the next evening; two in a row show a red message to the administrators. The tasks:
   [The shutdown task and the start task](#the-shutdown-and-start-tasks).

If the evening is too short for a full backup, switch the PC off later on one evening a week, or leave it on.

<a id="the-shutdown-and-start-tasks"></a>
#### The shutdown task and the start task

Applied on the office's server in December 2026 (owner) and checked with a reboot. Both are tasks of the Task
Scheduler, run as the administrator (the account that [signs in by itself](#signing-in-by-itself)), *Run only when user
is logged on*, with *Start only if on AC power* unticked.

1. **Daily shutdown** (e.g. at 04:00, after the night's backups): three actions, *Start a program*, run one after the
   other:

   | Program | Arguments |
   |---|---|
   | `wsl.exe` | `-d Ubuntu -- bash -lc "cd ~/electronic_protocol && docker compose stop -t 120"` |
   | `wsl.exe` | `--shutdown` |
   | `shutdown.exe` | `/s /t 60` |

   The first stops the containers and gives MySQL up to 2 minutes to close cleanly (without `-t` it gets 10 seconds
   and is then killed). The second closes WSL, both `Ubuntu` and `docker-desktop` (it names no distribution), so their
   disks are written before Windows switches off. The third gives a minute's warning; with a waiting time, `shutdown`
   also closes the programs still open without saving (as `/f`), so nothing must be left open on the server at night.
2. **Start protocol after logon**: at the sign-in of the administrator, 30 seconds later, one action:
   `wsl.exe` with the arguments
   ```
   -d Ubuntu -- bash -lc "cd ~/electronic_protocol && timeout 600 sh -c 'until docker info >/dev/null 2>&1; do sleep 5; done' && docker compose start"
   ```
   It is needed because the containers are `restart: unless-stopped`: after `docker compose stop` Docker leaves them
   stopped, even after a restart. It waits up to 10 minutes for Docker Desktop, then starts them; it also starts
   Ubuntu, whose disk holds the code. If they are already running (after a power cut), it changes nothing.

Try them by hand in *PowerShell* as the administrator, in the evening: the first action's command, then
`docker compose ps` (inside `wsl -d Ubuntu -- bash -lc "cd ~/electronic_protocol && …"`) shows nothing running;
`wsl --shutdown`, then `wsl -l -v` shows both *Stopped*; `Start-ScheduledTask -TaskName "Start protocol after logon"`,
then `docker compose ps` shows the four *running*, `db` *healthy*. Do not click *Run* on the shutdown task by day: it
switches the PC off (`shutdown /a` within the minute cancels it).

**Remote access over SSH** (Windows' *OpenSSH Server*, if installed): its service starts by hand by default, so after a
restart it does not answer. In *PowerShell* as the administrator:
`Set-Service sshd -StartupType Automatic; Start-Service sshd`, and check with
`Get-Service sshd | Select-Object Name, Status, StartType`. Setting it up: [Remote terminal (SSH)](remote-terminal.md).

**The Inbox and the receipts** (when an administrator has turned these on in *Ρυθμίσεις → Εισερχόμενα* and
*Ειδοποιήσεις*): the same container downloads the Inbox, moves the registered e-mails to their folder and sends the receipts
that could not be sent, also during the working hours. If it is stopped, none of this happens and the settings page says so;
`docker compose up -d` starts it again. See [Inbox and e-mail](../admin/inbox-and-mail.md#when-the-mail-server-does-not-answer).

## The logs

| Log | Where | How to read it |
|---|---|---|
| The application's errors and warnings | `storage/logs` | *Διαχείριση → Αρχεία καταγραφής* in the browser (one day at a time, filters, search), or the files |
| PHP and the start of the `app` container | the container's output (5 × 10 MB, [kept](#how-long-the-logs-are-kept)) | `docker compose logs app` |
| Each request to the web server | the `nginx` container's output | `docker compose logs nginx` |
| MySQL | the `db` container's output | `docker compose logs db` |
| Slow database queries (over 1 second) | `/var/lib/mysql/slow.log` in the `db` container | `docker compose exec db tail -n 50 /var/lib/mysql/slow.log` |

The application's log files: one file per day, `storage/logs/laravel-2026-11-29.log` (`LOG_CHANNEL=daily`, the
templates' value; the older value `stack` now writes the same daily files).

### How long the logs are kept

The application's log is kept for **30 days** (`LOG_DAILY_DAYS=30`), then deleted by itself:

- A day's file is deleted when it is more than 30 days old: by the logging itself when a new day starts, and by the
  `scheduler` container every hour at :17 outside the working hours (`php artisan logs:prune`), which also catches the
  days the first way misses.
- An old single `storage/logs/laravel.log` (from the `stack` setting of earlier versions) is deleted by the same
  job once nothing has been written to it for 30 days.
- Nothing else in `storage/logs` is touched.
- Each day's file is created readable and writable for every process (`0666`), so a command run as `root`
  (`docker compose exec app php artisan …`, `ops.sh`) that writes the day's first line does not lock the web server
  and the `scheduler` out of the log for the rest of that day.

Why 30 days: long enough to look up a *Κωδικός σφάλματος* that a user reports a few weeks later, and short enough
that the log, which holds user numbers, addresses of pages and the subjects of e-mails, is not kept longer than it is
useful. To keep more or fewer days, change `LOG_DAILY_DAYS` in `.env` and restart the `app` and `scheduler`
containers. Keep `LOG_LEVEL=warning`: `debug` writes much more.

The containers' own output (`docker compose logs app`, `nginx`, `db`, `scheduler`: for example nginx's line for every
page visited) is kept by Docker, not by the application: each container keeps at most **5 files of 10 MB**, and the
oldest goes first (`logging` in `docker-compose.yml`). How many days that is depends on how busy the server is; with
a few users it is weeks. The limit applies to a container when it is created again, which `docker compose up -d`
does by itself after an update that changes `docker-compose.yml`.

The other records have their own rules: the history of actions keeps its entries for `AUDIT_KEEP_DAYS` (below); the
database's slow-query log (`/var/lib/mysql/slow.log`) is small and is not part of this policy.

### Timed jobs paused after an update

If the code is newer than the database (an update whose `migrate --force` has not run yet), or the database cannot
be reached, the `scheduler` container does not run the jobs that use the database: the backups, the archive of old
years, the clean-ups. Once an hour it writes one warning to the log, *Scheduled jobs skipped: migrations pending* (or
*database unavailable*), and *Αντίγραφα ασφαλείας* and *Παλαιά έτη (ΑΡΙΑΔΝΗ)* say «Οι προγραμματισμένες εργασίες
έχουν σταματήσει προσωρινά». In the first minute after `migrate --force` the jobs run again by themselves and the
notice goes. Run the missing step ([Updates](updates.md)); nothing else is needed.

To follow the newest log lines in the Ubuntu window:

```bash
cd ~/electronic_protocol
tail -f storage/logs/laravel-$(date +%Y-%m-%d).log
```

Press *Ctrl+C* to stop. To see the last lines of a container's output: `docker compose logs --tail 100 app`.

## The history of actions

*Διαχείριση → Ιστορικό ενεργειών* records who did what and when: protocols, attachments, assignments, folders,
users, settings, sign-ins, downloads. Nothing in it can be changed or deleted from the application. Old entries
leave only through `AUDIT_KEEP_DAYS` in `.env`, for example `AUDIT_KEEP_DAYS=1825` for five years. Restart after you
change it: `docker compose restart app`.

## Disk space

The data is in two virtual disks, each one file on a Windows drive: Ubuntu's (the code and the files) and Docker's (the
images and the database). Both are on `C:` unless Ubuntu's was moved to a larger drive
([Keep the data on another drive](data-on-another-drive.md)); `./ops.sh status` says where Ubuntu's is and shows every
drive's free space.

Look from time to time:

```bash
df -h /mnt/c             # the real free space of C: (and /mnt/d … for the backups' drive)
df -h ~                  # NOT C:'s free space: Ubuntu's virtual disk shows its maximum size (1 TB)
du -sh ~/electronic_protocol/storage/app/arxeio      # the attachment files and backups
du -sh ~/electronic_protocol/storage/app/arxeio/backups
du -sh ~/electronic_protocol/storage/logs
docker system df         # images, containers and the database volume
```

To free space:

- **`./ops.sh cleanup`** (P10): deletes what piles up outside the application. It lists each item with its size and
  asks `yes` first; details in [The `ops.sh` tool](ops-sh.md#cleanup-what-piles-up):
  - the backups made before changes (`~/protocol-backups/before-update-…`, `before-restore-…`, …), all but the newest
    3 (`--keep 5` keeps more); your own `./ops.sh backup` folders (`protocol-backup-…`) are never touched;
  - `storage/app-before-restore-…` (the files as they were before a restore) and `.env.before-backup-key-…`, once a
    week old;
  - `local-data/server-files` (the old server's files copied in by the move), once a month old;
  - Docker's images with no name (replaced by an update's rebuild), and its build cache older than 30 days.
  At the end it says how much space it freed.
- Delete old backups in *Διαχείριση → Αντίγραφα ασφαλείας*, after they have been copied off the PC; the daily ones go
  by themselves after the days set in *Ρυθμίσεις → Αντίγραφα ασφαλείας*, the scheduled full ones by their tiers.
- Space freed inside Ubuntu does not go back to the Windows drive by itself: a virtual disk only grows. After a large
  clean-up, compact it with the script `tools\windows\compact-wsl-disks.ps1`, the application stopped
  ([how](data-on-another-drive.md#free-space-and-getting-it-back)). Keeping the backups on another drive
  (`OFFSITE_BACKUP_DIR`) avoids most of this.
- Empty the trash, or shorten *Ρυθμίσεις → Κάδος* (see the [administrator manual](../admin/index.md)).
- The logs go by themselves after 30 days ([How long the logs are kept](#how-long-the-logs-are-kept)).
- Old images after updates: `./ops.sh update` removes the one a rebuild replaced, `./ops.sh cleanup` the rest and the
  old build cache (by hand: `docker image prune -f`, `docker builder prune -f`).
- Never remove volumes (`docker volume prune`, `docker compose down -v`): the database is a volume.

Also keep free space on `C:` in Windows (*Settings → System → Storage*).

### MySQL's binary logs

MySQL runs **without binary logs** (Z27, `skip-log-bin` in `docker/mysql/my.cnf`). Before, it kept a copy of every
change to the database for 30 days (files `binlog.000001`, `binlog.000002`, … in its volume): nothing used them (the
backups are dumps, there is no second database server), and a restore or the monthly test restore wrote one more
copy of the whole database there. A server that ran an older version still has those files; they are no longer
written, and MySQL does not delete them. Once, after the update that brought Z27 (the restart makes MySQL read the
new setting: `./ops.sh update` does not restart the database; outside office hours, the application is unavailable
for a few seconds):

```bash
cd ~/electronic_protocol
docker compose restart db
docker compose exec db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -N -e "SELECT @@log_bin" 2>/dev/null'   # 0: off
docker compose exec db sh -c 'du -ch /var/lib/mysql/binlog.* 2>/dev/null | tail -1'                     # their size
docker compose exec db sh -c 'rm -f /var/lib/mysql/binlog.[0-9]* /var/lib/mysql/binlog.index'
```

Delete them only when the `SELECT @@log_bin` line prints `0` (if it prints an error, MySQL is still starting: wait a few
seconds and run it again). A new installation never has them.

## A short weekly routine

1. `docker compose ps`: four containers *running* (`app`, `db`, `nginx`, `scheduler`).
2. *Διαχείριση → Αρχεία καταγραφής*: any errors (red) of the week?
3. The week's backup e-mails all say *ολοκληρώθηκε* (a test restore's: *εντάξει*), or *Διαχείριση → Αντίγραφα
   ασφαλείας* shows a green row for each day's daily backup and each scheduled full backup, and the last test restore
   *Εντάξει*. If
   *Προγραμματισμένο πλήρες αντίγραφο* is off, make one there with *Πλήρες αντίγραφο τώρα*. Then `./ops.sh backup`
   onto a disk off the PC ([Backups and restore](backups-and-restore.md)).
4. `./ops.sh status`: enough free space on every drive under *Free space* (or `df -h /mnt/c /mnt/d`; not `df -h ~`,
   which shows Ubuntu's virtual disk at its maximum size). Its last line says whether cron keeps the measurement for
   *Αντίγραφα ασφαλείας* up to date ([`disk-report`](ops-sh.md#disk-report-the-drives-free-space)).

## See also

- [Backups and restore](backups-and-restore.md)
- [Command-line tools](commands.md)
- [Troubleshooting](troubleshooting.md)
- [Administrator manual](../admin/index.md)

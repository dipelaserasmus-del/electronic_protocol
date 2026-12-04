# Daily operation

This page explains what the server does by itself, where the logs are, and what to look at from time to time.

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

## What runs once a day by itself

The container `scheduler` runs the application's timed jobs (Laravel's scheduler, checked every minute). The daily
clean-up runs at midnight; and, as a second way in, the **first page that a signed-in user opens each day** starts it
too, after the page has been sent (the user does not wait). It does three things:

1. Deletes for good the **protocols** that have been in the trash longer than *Ρυθμίσεις → Κάδος* allows, with their
   files.
2. Deletes for good the **attachments** that have been in the trash that long (default 30 days; 0 = keep them until
   an administrator empties the trash).
3. Removes the **history entries** (*Ιστορικό ενεργειών*) older than `AUDIT_KEEP_DAYS` (empty or 0 = keep
   everything).

It runs only once per day, even if many users sign in at the same moment. If nobody signs in on a day, it runs on
the next day that someone does. What it deletes is written in the history as an automatic action.

You can also run the same work by hand: see [Command-line tools](commands.md) (`attachments:purge-trash`, `audit:purge`).

**The daily backup** (when an administrator has turned it on in *Ρυθμίσεις → Αντίγραφα ασφαλείας*) is made by the
`scheduler` container at the chosen time, or as soon as the PC is on again if it was off then. Only that container makes
it: if it is stopped, no backup is made and the administrators see a yellow message after two hours. See
[Backups and restore](backups-and-restore.md#the-daily-backup-in-the-application). The full backups of
*Διαχείριση → Αντίγραφα ασφαλείας* are made by the same container, when an administrator clicks *Πλήρες αντίγραφο τώρα*.

## The logs

| Log | Where | How to read it |
|---|---|---|
| The application's errors and warnings | `storage/logs` | *Διαχείριση → Αρχεία καταγραφής* in the browser (one day at a time, filters, search), or the files |
| PHP and the start of the `app` container | the container's output | `docker compose logs app` |
| Each request to the web server | the `nginx` container's output | `docker compose logs nginx` |
| MySQL | the `db` container's output | `docker compose logs db` |
| Slow database queries (over 1 second) | `/var/lib/mysql/slow.log` in the `db` container | `docker compose exec db tail -n 50 /var/lib/mysql/slow.log` |

The application's log files:

- with `LOG_CHANNEL=daily` (recommended): one file per day, `storage/logs/laravel-2026-11-29.log`; files older than
  `LOG_DAILY_DAYS` (default 14) are deleted by themselves;
- with `LOG_CHANNEL=stack` (the template's value): one file, `storage/logs/laravel.log`, that keeps growing.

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

- Delete old backups in *Διαχείριση → Αντίγραφα ασφαλείας*, after they have been copied off the PC; the daily ones go
  by themselves after the days set in *Ρυθμίσεις → Αντίγραφα ασφαλείας*, the scheduled full ones by their tiers.
- Space freed inside Ubuntu does not go back to the Windows drive by itself: a virtual disk only grows. After a large
  clean-up, compact it with the script `tools\windows\compact-wsl-disks.ps1`, the application stopped
  ([how](data-on-another-drive.md#free-space-and-getting-it-back)). Keeping the backups on another drive
  (`OFFSITE_BACKUP_DIR`) avoids most of this.
- Empty the trash, or shorten *Ρυθμίσεις → Κάδος* (see the [administrator manual](../admin/index.md)).
- Use `LOG_CHANNEL=daily` so that old logs go away.
- Remove old images after updates: `docker image prune -f`. Remove the build cache: `docker builder prune -f`.
- Never remove volumes (`docker volume prune`, `docker compose down -v`): the database is a volume.

Also keep free space on `C:` in Windows (*Settings → System → Storage*).

## A short weekly routine

1. `docker compose ps`: four containers *running* (`app`, `db`, `nginx`, `scheduler`).
2. *Διαχείριση → Αρχεία καταγραφής*: any errors (red) of the week?
3. The week's daily-backup e-mails all say *ολοκληρώθηκε* (or *Διαχείριση → Αντίγραφα ασφαλείας*: a green row for
   each day); a full backup of the week there (*Πλήρες αντίγραφο τώρα*); then `./ops.sh backup` onto a disk off the PC
   ([Backups and restore](backups-and-restore.md)).
4. `df -h ~`: enough free space.

## See also

- [Backups and restore](backups-and-restore.md)
- [Command-line tools](commands.md)
- [Troubleshooting](troubleshooting.md)
- [Administrator manual](../admin/index.md)

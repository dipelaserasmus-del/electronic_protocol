# Back to the old version, and forward again

This page takes the office back to the **old version** (XAMPP) **with the latest data of the new one**, for example
when a bug in the new version stops the work. Later, when the bug is fixed, the same data goes forward again.

Both ways use the system operator's tool `ops.sh` ([Command-line tools](commands.md#opssh-the-system-operators-tool)).
Nothing here is done from the application's pages.

| Way | Command | What moves |
|---|---|---|
| New → old | `./ops.sh export-old` | the database, written in the old version's form, and the attachment files |
| Old → new | `./ops.sh import-old <database file> <old storage\app folder>` | the old version's database and files, as at the first move |

## What the old version gets

Everything it can show: every protocol (also the ones registered in the new version), the users and their passwords,
the folders, the settings, the assignments (*Διεκπεραίωση*), the attachments and the trash. The dates are written
back the way the old version keeps them; the settings the new version removed or moved to `.env` come back with their
old values.

What the old version cannot show stays in the database, unseen, and comes back with the next move forward: the
history (*Ιστορικό ενεργειών*), the notepads, the folder suggestions, the protocols in the new version's trash, the
stamp's place per file.

Differences while the old version runs:

- **The stamp:** the setting *putStamp* is written as *off*. The old version would put the stamp *into* the files
  for good; the new version keeps files clean and stamps them only on screen.
- **E-mail:** the old version uses its own `.env` in the XAMPP folder. If the mail or mailbox passwords changed since
  the move, change them there too.
- **E-mails waiting to be moved:** with *Καταχώριση χωρίς αναμονή του διακομιστή email* on, registered e-mails may still be
  in the mail server's inbox, and the old version would offer them as new. The export then prints a `WARNING` with their
  number. Open the new version (`docker compose exec app php artisan up`), wait until *Ρυθμίσεις → Εισερχόμενα* lists no
  *Email που περιμένουν μεταφορά*, and export again.
- **Receipts waiting to be sent:** with *Αυτόματη αποστολή αργότερα, για τις αποδείξεις που δεν στάλθηκαν* on, some may not
  have been sent yet. The export prints a `WARNING` with their number. The old version does not send them: send them by
  hand from there. After the return to the new version they are not sent by themselves either: an administrator decides in
  *Ρυθμίσεις → Ειδοποιήσεις*.

## New → old: the way back

Time: about 30 minutes. From the first command on, nobody can register in the new version.

1. **In the Ubuntu window**, in the code folder:
   ```bash
   cd ~/electronic_protocol
   ./ops.sh export-old /mnt/c/move-back
   ```
   It asks you to type `yes`, then:
   - closes the new version (its pages say «Αυτή τη στιγμή η εφαρμογή δεν είναι διαθέσιμη…»), so nothing is registered after the export;
   - backs up the new version (database, files and `.env`, as `./ops.sh backup` does) into
     `~/protocol-backups/before-export-old-<date>` ([Backups and restore](backups-and-restore.md));
   - writes `protocol-for-old-version.sql` (the database for the old version) and copies the files
     (`storage-app\arxeio`, `storage-app\trash`) into `C:\move-back\for-old-version-<date>`;
   - writes the Windows steps below into `README-for-old-version.txt` in the same folder.

   Without a folder it writes into `local-data` of the code folder (from Windows:
   `\\wsl$\Ubuntu\home\<your user>\electronic_protocol\local-data`).
2. **Check** that the last line of the SQL file starts with `-- Export completed`:
   ```bash
   tail -n 1 /mnt/c/move-back/for-old-version-*/protocol-for-old-version.sql
   ```
3. **XAMPP Control Panel**: *Start* **MySQL** only (Apache stays stopped, so nobody uses the old version yet).
4. **Keep the old database as it is now**, in case you need it again: phpMyAdmin (`http://localhost/phpmyadmin`) → the
   database → *Export* → *Quick*, *SQL* → *Export*. Keep the file.
5. **Load the file into the old database.** In a *Command Prompt* (`cmd`), with the old database's name from the old
   `.env` (`DB_DATABASE`):
   ```bat
   cd C:\move-back\for-old-version-<date>
   C:\xampp\mysql\bin\mysql.exe -u root -p --default-character-set=utf8mb4 <old database name> < protocol-for-old-version.sql
   ```
   Leave out `-p` if the XAMPP `root` user has no password. No output means it worked. The file replaces the tables it
   names; the old database's other tables are not touched.
6. **The files.** In `C:\xampp\htdocs\<old folder>\storage\app`, rename `arxeio` to `arxeio-before-return` and `trash`
   to `trash-before-return`. Copy the export's `storage-app\arxeio` and `storage-app\trash` into that `storage\app`.
7. **Docker** gives port 80 back. In the Ubuntu window:
   ```bash
   docker compose stop
   ```
   (`stop` keeps everything; `docker compose start` brings it back. Never `down -v`.)
8. **XAMPP Control Panel**: *Start* **Apache**. *Config → Autostart*: tick Apache and MySQL, so they start with Windows.
9. **Check in the browser**, as an administrator: sign in, *Λίστα* (the newest protocols, also the ones of the new
   version), open two attachments, *Ρυθμίσεις*.
10. When everything works for a few days, delete `arxeio-before-return` and `trash-before-return`.

**If step 5 prints an error**, the old database is already partly changed: the file replaces its tables one by one,
so some may be new, some empty, some old. Do **not** start Apache. Load the copy of step 4 back the same way
(`mysql.exe … < <the copy>.sql`) and check that it ends without an error; only then start Apache, with the old
version exactly as it was before step 5. Then look for the cause (the error names the line) before trying again.

## Old → new: forward again

When the new version is fixed, move forward the same way as the first time, with the old version's latest data.
Protocols registered in the old version in the meantime come along, with their assignments and files.

1. **Stop the old version**: *XAMPP Control Panel* → *Stop* Apache (MySQL keeps running for the export).
2. **Export the old database** with phpMyAdmin: the database → *Export* → *Quick*, *SQL* → *Export*. Save it as
   `C:\move\protocol.sql`. Then *Stop* MySQL; *Config → Autostart*: untick both.
3. **In the Ubuntu window**, start the new version and load the old data:
   ```bash
   cd ~/electronic_protocol
   git pull                  # the fixed version
   docker compose up -d      # add --build if the Dockerfile or docker/ changed
   docker compose exec -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer app composer install --no-dev --optimize-autoloader --no-interaction
   docker compose restart app scheduler
   ./ops.sh import-old /mnt/c/move/protocol.sql "/mnt/c/xampp/htdocs/<old folder>/storage/app"
   ```
   (Not `./ops.sh update` here: it would open the new version before the old data is in.)
   `import-old` asks for `yes`, backs up the new version as it is, then does the steps of the first move: the
   database, the changes for the new version (`migrate`), the files by the database, their sizes, the folder list, the
   stamp. A step that fails stops it and says what to do; the application then stays closed.
4. **Check** as in [Move from the old version](moving-from-the-old-version.md#6-checks-in-the-application), step 6.

The history and the other things the old version could not show are there again. What the old version changed in the
meantime (assignments, new protocols, deleted files) is what the new version shows.

## See also

- [Move from the old version](moving-from-the-old-version.md): the first move, step by step
- [Backups and restore](backups-and-restore.md)
- [Command-line tools](commands.md)

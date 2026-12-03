# Backups

The page *Αντίγραφα ασφαλείας* has two parts:

- **Ημερήσια αντίγραφα** (daily backups): every day, at a time you choose, the application makes one archive with
  that day's protocols and their attached files. You switch this on in the settings.
- **Αντίγραφα της βάσης δεδομένων** (database copies): a copy of the whole database, made when you click a button.

Open it from the user menu: *Διαχείριση* → *Αντίγραφα ασφαλείας*.

![The page Αντίγραφα ασφαλείας](../img/admin-backups.png)

## Daily backups

### What a daily backup contains

Each daily backup is one `.zip` file, for example `imerisio-2026-12-03_2000.zip` (the day and the time it covers up
to). Inside it:

- `protokolla-<day>.csv`: one row for every protocol that was **registered, changed or deleted** since the previous
  daily backup, with **all its fields** (number, date, folder, subject, the incoming and outgoing fields, the
  assignments, the remarks, who registered it, the ΑΔΑ) and the list of its files. Excel opens it directly. The column
  *Κατάσταση* says *Νέο*, *Αλλαγή* or *Διαγράφηκε*.
- `synimmena/<year>/<number>/`: the attached files of those protocols, all of them, not only the new ones (also of a
  protocol deleted that day: its files are taken from the trash).
- `vasi-dedomenon/…sql.gz`: a copy of the **whole database**, only if the setting
  *Μαζί και ολόκληρη η βάση δεδομένων* is on.

So with the daily backups of all the days, nothing registered is lost, even if the server's disk breaks.

### Switch it on

1. *Διαχείριση* → *Ρυθμίσεις* → section *Αντίγραφα ασφαλείας* (see [Settings](settings.md#backups)).
2. Turn on *Ημερήσιο αντίγραφο ασφαλείας*.
3. Choose *Ώρα του ημερήσιου αντιγράφου*. The default is 20:00, after the office has closed.
4. If you want the archives on another disk, write its folder in *Φάκελος για τα αντίγραφα* (see
   [Where the backups go](#where-the-backups-go)).
5. Click *Αποθήκευση*.

The first daily backup is made at the next chosen time. To make one at once, click *Αντίγραφο τώρα* on the page.

### When it runs

- Every day at the chosen time, also on weekends and holidays (a day without changes gives a small archive).
- A protocol registered **after** the time is in the next day's backup. Nothing is left out.
- **If the server is switched off** at the time, the backup is made as soon as the server is on again: one archive for
  each day that was missed. In the list these say *καθυστερημένο*.
- **If a backup fails**, the application tries again after half an hour, up to three times. What could not be saved
  goes into the next good backup.

### The list

The table shows one row for each backup, newest first:

| Column | What it shows |
|---|---|
| *Ημέρα* | The day, and up to what time the backup covers. *χειροκίνητο* = made with *Αντίγραφο τώρα*; *καθυστερημένο* = made later because the server was off. |
| *Αποτέλεσμα* | *Ολοκληρώθηκε* (green) or *Σφάλμα* (red, with the reason). *στον φάκελο της εφαρμογής* (yellow): your folder was not available, so the archive went to the application's own folder. |
| *Πρωτόκολλα* | New / changed / deleted protocols in the archive. |
| *Συνημμένα* | How many files and their size. *N λείπουν*: files that are missing from the server's disk; the CSV names them. |
| *Αρχείο* | The file's name; *+ βάση* when the database is inside; *διαγράφηκε* when the archive was deleted (the row stays as the day's record). |

Click *Λήψη* to download an archive, *Διαγραφή* to delete it. Archives older than
*Διατήρηση των ημερήσιων αντιγράφων για Ν ημέρες* (default 90) are deleted by themselves.

### Messages to the administrators

- After every daily backup each active administrator gets an **e-mail** with the day, the result and the numbers of the
  list. When something failed, the subject starts with *ΣΦΑΛΜΑ*. In the settings you can choose e-mails *Μόνο για
  σφάλματα*. The e-mail goes to the address of each administrator in [Users](users.md).
- **Your own choice:** an administrator who does not want these e-mails clicks **⚙** on this page →
  *E-mail για τα αντίγραφα ασφαλείας* → *Όχι*. It is on for every administrator until they turn it off, and it
  changes nothing for the others. You still see a failure as a message in the application.
- The system operator can get the same e-mails without an account in the application (`BACKUP_NOTIFY_EMAILS`, see
  [Configuration](../sysops/configuration.md)).
- When a backup **failed**, administrators also see a red message at the top of every page, until someone clicks
  *Το είδα* or a later backup succeeds.
- A yellow message *Στο αντίγραφο ασφαλείας … λείπουν N συνημμένα* means that some files of the day's protocols were
  not on the server's disk, so they are not in the archive (an e-mail with *ΣΦΑΛΜΑ* says the same). Their names are in
  the CSV; look for the files and tell the system operator.
- A yellow message *Δεν έγινε το αντίγραφο ασφαλείας …* means that no backup was made at all two hours after its time:
  the part of the server that runs it is not working. Tell the system operator
  ([Troubleshooting](../sysops/troubleshooting.md)).

### Where the backups go

With *Φάκελος για τα αντίγραφα* empty, the archives stay on the server, in the folder shown on the page. That protects
against mistakes, but **not** against a broken disk or a stolen server.

To keep them somewhere else, ask the system operator to connect a folder of another disk: a USB disk, a network folder
(NAS), or a folder that synchronises with the cloud (OneDrive, Google Drive, Dropbox). The system operator tells you
what to write in *Φάκελος για τα αντίγραφα*; usually `/mnt/offsite`. When you save, the application checks that it can
write there. If on some day the folder is not available, the backup is still made, in the application's own folder, and
you are told.

## Database copies

### What a copy contains

- A copy contains the **database**: the protocols, the users, the folders and the settings.
- A copy does **not** contain the attached files. The daily backups contain the files of each day; a backup of
  **everything** (database, files, settings) is made on the server's command line with `./ops.sh backup`: see the
  system operator's [Backups and restore](../sysops/backups-and-restore.md).
- A copy is one compressed file. Its name has the date and the time it was made, for example
  `protocol_back_20261129103000.sql.gz`.

### Make a copy

1. Click *Νέο αντίγραφο*. The button shows *Δημιουργία…* while it works. With a large database this takes some
   seconds.
2. A message says *Δημιουργήθηκε το αντίγραφο …*, and the copy appears at the top of the list.

If the message says *Το αντίγραφο δεν δημιουργήθηκε*, the copy failed. The message gives the reason. Tell the system
operator, and give them the time; the details are in [Log files](logs.md).

The list shows each copy with *Αρχείο* (its name), *Δημιουργήθηκε* (date and time) and *Μέγεθος* (size), newest first.
Click *Λήψη* in the copy's row, or its name, to download it; *Διαγραφή* to delete it from the server.

Make a copy before every update of the application and before a large change, for example importing a folder list or
applying rules to existing protocols.

## Keep copies off the server

Copies kept only on the server are lost together with it if its disk breaks or it is stolen. So:

- Use a folder on another disk for the daily backups, or download them regularly.
- Keep at least one copy in another building.
- Keep several copies from different days, not only the latest. A mistake may be noticed days later.
- A copy contains personal data (names, e-mail addresses, the subjects of protocols). Keep it as safely as the paper
  protocol book: a locked place, or an encrypted disk. Do not send it by e-mail.

## Restore

You cannot restore from this page. Restoring replaces the whole database, so everything registered after the copy was
made is lost. Only the system operator restores. See
[Backups and restore](../sysops/backups-and-restore.md). The CSV of a daily backup can also be read on its own, in
Excel, to find what a protocol said on a given day.

## See also

- [Settings](settings.md#backups): the daily backup's settings.
- [The trash](trash.md): a file deleted for good can come back only from a daily backup of a day when it was there.
- [Log files](logs.md): why a copy failed.
- [System operator's manual](../sysops/index.md): the folder off the server, copies of all the files, restoring.
- [Administrator's manual](index.md)

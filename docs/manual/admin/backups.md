# Backups

The page *Αντίγραφα ασφαλείας* has two parts:

- **Πλήρη αντίγραφα** (full backups): the whole database and every file, as they are at that moment. From a full
  backup the application can be set up again as it was. You make one with a button.
- **Έντυπα ημερήσια αντίγραφα** (daily backups): every day, at a time you choose, the application makes one archive
  with that day's protocols and their attached files, **to read and print only**: they cannot restore the
  application. You switch this on in the settings.

Open it from the user menu: *Διαχείριση* → *Αντίγραφα ασφαλείας*.

![The page Αντίγραφα ασφαλείας](../img/admin-backups.png)

## Full backups

### What a full backup contains

- The **whole database**: the protocols, the users, the folders, the settings, the history.
- **Every file**: the attachments, the files in the trash, the stamp and the logo.
- **Not** the file `.env` (the passwords of the database and the e-mail, and the application's key). The page says so
  in a yellow note.

Three notes under the title, side by side, say what a full backup contains (*Τι περιέχει*), that it holds what was
registered up to the moment its database is copied (*Η στιγμή του αντιγράφου*), and that `.env` is not in it (*Χωρίς
το αρχείο .env*). The system operator keeps a copy of it separately (`./ops.sh backup` holds it).

Each file is kept **once**, however many full backups contain it. So the first full backup copies every file and takes
a while; the next ones add only the database and the files that are new since. Every full backup is still complete:
each one can put back everything as it was at its moment, except a year removed to ΑΡΙΑΔΝΗ ([Years in the archive](#years-in-the-archive)).

### Make a full backup

1. Click *Πλήρες αντίγραφο τώρα*.
2. A new row appears with *Σε αναμονή*. Within a minute it becomes *Σε εξέλιξη*, with the progress
   (*Αρχεία … από …*). You can leave the page; the backup goes on.
3. When it is done the row says *Ολοκληρώθηκε*, and you get an e-mail.

The page follows the backup by itself; you do not need to reload it.

To stop a backup, click *Ακύρωση* on its row and confirm. One still *Σε αναμονή* is cancelled at once; one *Σε εξέλιξη*
stops at its next step (while the database is being copied, after that copy), and what it had written is removed. The
row then says *Ακυρώθηκε* and who cancelled it; you can delete it. *Ακύρωση* also stops a check (*Έλεγχος*): the backup
stays as it was, not checked. A cancelled backup sends no e-mail.

A full backup holds what was registered **at the moment the database is copied**. If it is made while people are
working, protocols and attachments registered or changed after that moment are not in it; they go into the next one.
For a backup you mean to restore from (for example before an update), choose a time when nobody is working. The page
says this too.

Only one full backup is made at a time. Make one before every update of the application and before a large change,
for example importing a folder list or applying rules to existing protocols.

### The list

| Column | What it shows |
|---|---|
| *Δημιουργήθηκε* | Date and time; how it was made: *χειροκίνητο* (with the button), *προγραμματισμένο*, *καθυστερημένο* (a scheduled one made later) or *πριν από επαναφορά* (made by a restore); the version of the application that made it. |
| *Αποτέλεσμα* | *Σε αναμονή*, *Σε εξέλιξη*, *Ολοκληρώθηκε* (green), *Ακυρώθηκε* (and by whom) or *Σφάλμα* (red, with the reason). |
| *Πρωτόκολλα* | How many protocols it holds, and their years. |
| *Αρχεία* | How many files and their size; *νέα*: the files this backup copied (the others were already kept). |
| *Βάση* | The size of the database copy. |
| *Έλεγχος* | The result of the last check (below). |

The space the backups take is under [Space](#space).

- *Λήψη βάσης* downloads the database of that backup (one `.sql.gz` file). The files are not downloaded through the
  browser; they stay in the backups' folder. To have them as ordinary folders, use *Εξαγωγή σε φακέλους*.
- *Εξαγωγή σε φακέλους* writes the backup out as ordinary folders: the database and every file under its real name
  ([below](#normal-folders-from-a-full-backup)).
- *Έλεγχος* reads every file of the backup again and compares it with what was recorded when it was made. It runs in the
  background like the backup. *εντάξει* means the backup can be used; a red text lists the files that are missing or
  damaged, and you get an e-mail. A damaged backup should not be used: make a new one and tell the system operator
  (the disk may be failing).
- *Διαγραφή* deletes the backup. Files that other backups still need are kept; only files no backup needs any more are
  removed.

<a id="a-backup-not-on-the-disk"></a>
**A backup that is no longer on the disk.** The page checks, every few seconds, that each backup's files are still there:
a full backup's folder, a daily or year archive's zip. One that was deleted outside the application (by hand, on the
server or on the backups' disk) shows a yellow *δεν βρέθηκε στον δίσκο*; when the backups' disk or folder itself
cannot be reached (an external disk not connected, a network folder not available) it shows *ο δίσκος/φάκελος δεν
είναι διαθέσιμος*. Either way it has no *Λήψη*, *Έλεγχος*, *Επαναφορά* or *Εξαγωγή σε φακέλους*, it counts for no
period in [the report](#the-report) (no ✓) and not in [Space](#space), and a yellow line at the top of every page tells
the administrators. Nothing is changed or deleted by itself: a backup not found stays listed until you press its
*Διαγραφή*, which then removes it from the list; while its disk is not available it has no *Διαγραφή* (connect the
disk and the backup is back as it was). Delete backups with *Διαγραφή*, not by hand.

<a id="normal-folders-from-a-full-backup"></a>
### Normal folders from a full backup

In the backups' folder the files of a full backup are kept under coded names (each file once for every backup), so
the folder cannot be read by just opening it. To look something up in a backup, or to hand one over, have it written
out as **ordinary folders**:

| What | What it holds |
|---|---|
| `database.sql.gz` | the whole database |
| `files/` | every file under its real path and name (the attachments are in `files/arxeio/…`) |
| `manifest.json` | the backup's list |
| `README.txt` | what each one is, and how to read the database |

**From the page:**

1. Click *Εξαγωγή σε φακέλους* on the backup's row. The confirmation says where it will be written and about how much
   space it needs; click *Ναι*.
2. A section *Εξαγωγές σε φακέλους* appears under the full backups. Within a minute the row becomes *Σε εξέλιξη*
   (*Αρχεία … από …*); you can leave the page.
3. When it says *Ολοκληρώθηκε*, it shows the number of files, their size and the folder:
   `…/full-backups/exports/<backup name>` in the folder where that backup was made (normally the backups folder of
   the settings; if that was changed since, the old one: the row shows the exact folder). From there it can be copied anywhere, for example to a
   USB disk. Ask the system operator if you cannot reach that folder.

- One export at a time; the button shows only on a backup that ended well, is not being checked, and whose check (if
  any) found nothing wrong. A backup exported already must have its export deleted first.
- *Ακύρωση* stops it; what it had written is removed. *Διαγραφή* deletes the export's folder; the full backup stays.
  Deleting the full backup leaves its exports.
- Every file is checked against the backup's list while it is copied. If one is damaged, the export stops with
  *Σφάλμα* and the reason, and a red message at the top of every page until someone clicks *Το είδα*.
- An **encrypted** backup is written out **decrypted**: the confirmation says so. Whoever has that folder can read
  everything; keep it as safely as the backups, and delete it when no longer needed.
- An export holds everything as it was in the backup, also a year removed to ΑΡΙΑΔΝΗ after the export was made: delete
  the export if that year must be gone from it too.

**Without the application.** Every backup's folder holds a `README.txt` (Greek, then English) that says what the
folder is and how to get ordinary folders from it. The full backups' folder itself holds a `README.txt` and a small
converter, so **anyone who has the backup disk** (a USB disk, a copy of the folder) can do the same on their own
computer, without the application or the server:

- **Windows:** double-click `convert-to-folders.cmd` in the folder `full-backups`. It lists the backups, asks which
  one and where (it suggests the Desktop), and writes it there. If Windows refuses to run it, see the
  [system operator's note](../sysops/backups-and-restore.md#normal-folders-without-the-application).
- **Linux or macOS:** in that folder, `python3 convert-to-folders.py` (it asks), or
  `python3 convert-to-folders.py <backup name> <folder>`.

The converter only reads the backup; it never changes it. If a file is missing or damaged, it writes the others and
its `README.txt` lists what is missing. It **cannot open an encrypted backup** (the key is only on the server): for
those use *Εξαγωγή σε φακέλους*, or ask the system operator (`./ops.sh export-full`).

To put a backup back into the application use [Restore](#restore), never these folders.

### Scheduled full backups and what is kept

Turn on *Προγραμματισμένο πλήρες αντίγραφο* in [Settings](settings.md#backups). Then a full backup is made every day at
*Ώρα του πλήρους αντιγράφου* (default 21:00, an hour after the daily backup). If the server is off at that time, one is
made when it is on again, but never during the [working hours](settings.md#working-hours): if the server comes on in
the morning, that evening's backup at its usual time covers the missed one (one is enough: each holds everything); if it
comes on late in the evening, after the usual time, one is made at once. If one fails, it is tried again after half an
hour, up to three times.

Not every one is kept. By default the application keeps:

| Kept | Which one |
|---|---|
| the last **7** days | the newest of each day |
| the last **4** weeks | the newest of each week (usually Sunday's) |
| the last **12** months | the newest of each month (the state at the end of the month) |
| **every** year, for ever | the newest of each year (the state at the end of the year) |

One backup can count for several of these; the row shows which (*ημερήσια*, *εβδομαδιαία*, *μηνιαία*, *ετήσια*). A
backup none of them needs is deleted after the next scheduled backup. The numbers are settings. Backups made with
*Πλήρες αντίγραφο τώρα* are never deleted by this: delete them yourself when you no longer need them.

### The report

Above the list, a small table shows, for each kind (*Ημερήσια*, *Εβδομαδιαία*, *Μηνιαία*, *Ετήσια*), one mark per day,
week, month or year, the newest first:

- green ✓: a good backup is kept for it (point at it for its date and the result of its last *Έλεγχος*);
- red ✗: it is over and no backup was made or kept for it;
- yellow ⚠: its backup's *Έλεγχος* found problems;
- ⏳: its time has not come yet; — : before the scheduled backup was turned on.

With *Αρχείο κάθε έτους που κλείνει* on, a last row shows the years that have their archive.

### Year archives

With *Αρχείο κάθε έτους που κλείνει* on, once a protocol year is closed (the year in use has moved to the next one),
the application makes **one archive of that year**, `year-<year>.zip`, after the next scheduled full backup. It holds that
year's files and the whole database, and opens on any computer without the application. Keep it on a disk stored
apart; it is never deleted by itself. The table *Αρχεία ετών* shows each with its size: *Λήψη* downloads it (practical
for small years; copy large ones from the backups' folder), *Διαγραφή* deletes it (it is not made again: keep a copy
first).

### Space

Under the list, *Χώρος των αντιγράφων* shows how much the full backups, the year archives and the daily backups take,
and their total. Backups kept in the application's own folder use the server's disk; a folder on another disk is better.

Under it, *Ελεύθερος χώρος των δίσκων* shows each drive of the server: what it holds (*η βάση δεδομένων*, *τα
συνημμένα*, *ο φάκελος αντιγράφων*, *το αρχείο παλαιών ετών*, *τα πλήρη αντίγραφα*, *τα ημερήσια αντίγραφα*), its free
space, a bar of its use and when it was measured. The server measures it every 30 minutes; the system operator turns
that on once ([`./ops.sh disk-report --install`](../sysops/ops-sh.md#disk-report-the-drives-free-space)). Until then the
card says *Δεν υπάρχει ακόμη μέτρηση* and the free space is the system operator's to watch.

- **A drive running low.** A yellow message on every page when a drive with the application's data has less than
  20 % free, a red one below 10 %. It also comes when a drive has less room than the application needs there,
  whatever its percent: twice the database (a restore first makes a safety backup), the attachments of a month, three
  full and three daily backups where those are written; red below half of that. The limits are in *Ρυθμίσεις →
  Αντίγραφα ασφαλείας → Ελεύθερος χώρος* ([Settings](settings.md#free-space)); the link *Όρια* of the card opens them.
  The message goes by itself when there is room again.
- **The estimate.** *Εκτίμηση: γεμίζει σε* says in about how many days or months a drive fills up, at the rate of the
  last weeks: of the drive's free space, and of the database, the attachments and the backups on it (the shorter of
  the two). It needs a week of measurements. **It is an estimate: do not rely on it alone.** A year imported or a large
  deletion changes it at once. Under 30 days, a yellow message says so on every page.
- **An old measurement.** When the last one is more than two hours old while the application runs, the card says
  *παλιά* and a yellow message asks you to tell the system operator: the measuring on the server stopped.

![The drives' free space on Αντίγραφα ασφαλείας](../img/admin-backups-disk-space.png)

### Encryption

If the backups' folder can be seen by others (a network disk, a folder synced with the cloud, a USB disk that may be
lost), turn on *Κρυπτογράφηση των πλήρων αντιγράφων* in *Ρυθμίσεις → Αντίγραφα ασφαλείας*. From then on every new full
backup (its database, its files and its list) and every year archive is written **encrypted**: whoever finds the disk
cannot read anything, and the file names in the folder say nothing about their content.

- **The key** is on the server, in `.env`, never on the backups' disk. The system operator makes it once with
  `./ops.sh backup-key`, which shows it once: **write it down or print it, or keep it in a password manager (e.g.
  Bitwarden), apart from the server.** Without the key the encrypted backups cannot be read by anyone, not even to
  restore them: if the server is lost with its `.env` and nobody kept the key, the backups are lost too.
- The setting cannot be turned on until the key is there; its help shows the key's **fingerprint** (like
  `A1B2-C3D4-E5F6-0789`). The page shows it too, in a blue note under the title: compare it with the one written down
  with the key.
- Each encrypted backup has a 🔒 *κρυπτογραφημένο* mark in the list. Everything works as before: *Λήψη βάσης* and
  *Λήψη* of a year archive give the readable file, *Έλεγχος*, *Επαναφορά* and the test restores read them with the key.
- An encrypted year archive is encrypted as it is written, straight into the backups' folder: nothing readable is put
  on the server's own disk, so it needs no free room there.
- If the key of a backup is missing from the server, its row says «λείπει το κλειδί …» and has no *Λήψη βάσης* or
  *Επαναφορά*: ask the system operator to put the key back.
- Backups made before stay as they were and readable. A new key (`./ops.sh backup-key --new`) applies to the new
  backups; the old one stays on the server, so the older backups can still be read. After turning encryption on, or a
  new key, the next full backup copies every file once more (encrypted).
- The **daily backups** (zip) are **not** encrypted: they open on any computer.
- *Εξαγωγή σε φακέλους* writes an encrypted backup out decrypted; the converter next to the backups cannot open it
  ([Normal folders](#normal-folders-from-a-full-backup)).

### Test restores

A backup is only known to be good when it has been put back. A **test restore** does that **elsewhere**: it loads the
newest full backup into a separate test database and checks it. The application does not change, and nobody has to
stop working.

What it checks:
- every file of the backup and its database, against the backup's list;
- that the database loads, and is brought up to the current version;
- that the protocols (also per year), the attachments and the users are as many as when the backup was made;
- that every attachment's file is in the backup.

Then the test database is deleted.

- **Every month:** turn on *Μηνιαία δοκιμαστική επαναφορά* in *Ρυθμίσεις → Αντίγραφα ασφαλείας*. It runs on the
  **first Sunday of each month** at *Ώρα της δοκιμαστικής επαναφοράς* (default 23:00, after the scheduled full backup).
  Every administrator gets an e-mail **3 days before**, because the server must be on that evening. If it was off, the
  test runs as soon as the server is on again, outside the [working hours](settings.md#working-hours), after the backups
  that wait ([one after the other](settings.md#one-after-the-other)). The page and the settings show the next date.
- **Now:** *Δοκιμαστική επαναφορά τώρα* under *Δοκιμαστικές επαναφορές*. It starts within a minute; *Ακύρωση* stops it.
  While there is no full backup it could load (none yet, or only ones whose *Έλεγχος* found damage), the button is
  greyed out and the note says «Δεν υπάρχει ακόμη πλήρες αντίγραφο για δοκιμή»: make one with *Πλήρες αντίγραφο τώρα*.
- **The result:** a row with *Εντάξει* (how many protocols, attachments, users, files, and how long it took) or
  *Απέτυχε* with the reason. An e-mail goes out each time, and a red message on every page when it failed. The report
  has a row *Δοκιμαστική επαναφορά* with one mark per month.
- A note like «3 συνημμένα χωρίς αρχείο ήδη στην εφαρμογή» does not fail the test: those attachments had no file in
  the application already when the backup was made.
- If it fails with «δεν έχει δικαίωμα να φτιάξει τη βάση δοκιμής», the system operator runs `./ops.sh restore-test` once.

When a test fails, make a new full backup and test again; if it fails again, ask the system operator.

### When something goes wrong

- A failed full backup shows *Σφάλμα* with the reason, sends an e-mail with *ΣΦΑΛΜΑ* in the subject, and shows a red
  message at the top of every page to the administrators, until someone clicks *Το είδα*.
- If the folder you chose in the settings is not available (the disk is not connected), the full backup **fails**: it is
  not written to the application's own folder instead, because that would copy every file a second time on the same
  disk.
- *Δεν έγινε το πλήρες αντίγραφο ασφαλείας …* (yellow, on every page): the scheduled backup was not even started two
  hours after its time: the part of the server that makes backups is not running. Tell the system operator.
- *Το αρχείο του έτους … δεν δημιουργήθηκε* (red): the reason follows; it is tried again after the next scheduled backup.
- *Η υπηρεσία «scheduler» δεν λειτουργεί* (red, at the top of the full backups): the part of the server that makes
  backups has not run for a few minutes (it shows when it last did). Backups you ask for stay *Σε αναμονή* and their
  row says *δεν ξεκινά*; the scheduled and the daily backups are not made either. Tell the system operator
  ([Troubleshooting](../sysops/troubleshooting.md)); you can cancel the waiting backup. The message goes away by itself
  within a minute of the service being started.
- *Η εξαγωγή σε φακέλους του αντιγράφου … απέτυχε: …* (red, on every page): an export to folders failed; the reason
  follows. Nothing half-written is left; ask again, or tell the system operator if it says a file is damaged.
- *Οι προγραμματισμένες εργασίες έχουν σταματήσει προσωρινά* (red, at the top of the full backups): the application was
  updated but its database not yet, so the server holds the backups back (a row says *δεν ξεκινά ακόμη: εκκρεμεί η
  ενημέρωση της βάσης δεδομένων*). Tell the system operator: the update has one step left
  ([Updates](../sysops/updates.md)). The backups start by themselves within a minute after it, and the message goes.

## Daily backups

### What a daily backup contains

Each daily backup is one `.zip` file, for example `daily-2026-12-03_2000.zip` (the day and the time it covers up
to). Inside it:

- `protocols-<day>.csv`: one row for every protocol that was **registered, changed or deleted** since the previous
  daily backup, with **all its fields** (number, date, folder, subject, the incoming and outgoing fields, the
  assignments, the remarks, who registered it, the ΑΔΑ) and the list of its files. Excel opens it directly. The column
  *Κατάσταση* says *Νέο*, *Αλλαγή* or *Διαγράφηκε*.
- `attachments/<year>/<number>/`: the attached files of those protocols, all of them, not only the new ones (also of a
  protocol deleted that day: its files are taken from the trash).

The database itself is in the [full backups](#full-backups), not in the daily ones. So a daily backup is **for
reference and printing only**: it cannot put the application back. The page says so in a yellow note under the title
*Έντυπα ημερήσια αντίγραφα*: «Προσοχή! Μόνο για αναφορά και εκτύπωση. Δεν χρησιμοποιούνται για επαναφορά
συστήματος.» To restore the application, use a full backup ([Restore](#restore)).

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
- **If the server is switched off** at the time, the backup is made when the server is on again, but not during the
  [working hours](settings.md#working-hours): then when they end. One archive for each day that was missed. In the list these say *καθυστερημένο*.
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
| *Αρχείο* | The file's name; *διαγράφηκε* when the archive was deleted (the row stays as the day's record). |
| *Μέγεθος* | The size of the archive. |

Click *Λήψη* to download an archive, *Διαγραφή* to delete it. An archive deleted outside the application shows *δεν
βρέθηκε στον δίσκο* (or *ο δίσκος/φάκελος δεν είναι διαθέσιμος*), as the [full backups](#a-backup-not-on-the-disk) do;
its *Διαγραφή* then only removes it from the list. Archives older than
*Διατήρηση των ημερήσιων αντιγράφων για Ν ημέρες* (default 90) are deleted by themselves.

### Messages to the administrators

These apply to the full backups too.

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

With *Φάκελος για τα αντίγραφα* empty, the backups (daily and full) stay on the server, in the folders shown on the
page. That protects against mistakes, but **not** against a broken disk or a stolen server. The full backups go in the
subfolder `full-backups` of the folder you choose.

To keep them somewhere else, ask the system operator to connect a folder of another disk: a USB disk, a network folder
(NAS), or a folder that synchronises with the cloud (OneDrive, Google Drive, Dropbox). The system operator tells you
what to write in *Φάκελος για τα αντίγραφα*; usually `/mnt/offsite`. When you save, the application checks that it can
write there. If on some day the folder is not available, the daily backup is still made, in the application's own
folder, and you are told; a full backup fails and you are told. If you change the folder later, the next full backup
copies every file again into the new folder; the old backups stay in the old one.

## Keep copies off the server

Copies kept only on the server are lost together with it if its disk breaks or it is stolen. So:

- Use a folder on another disk for the backups, or download the daily ones regularly.
- Whoever holds the backup disk can turn a backup into ordinary folders with the converter on it, without the
  application ([Normal folders](#normal-folders-from-a-full-backup)); an encrypted backup stays unreadable to them.
- Keep at least one copy in another building.
- Keep several copies from different days, not only the latest. A mistake may be noticed days later.
- A copy contains personal data (names, e-mail addresses, the subjects of protocols). Keep it as safely as the paper
  protocol book: a locked place, or an encrypted disk. Do not send it by e-mail.

<a id="years-in-the-archive"></a>
## Years in the archive (ΑΡΙΑΔΝΗ)

When a year has been moved to the archive ΑΡΙΑΔΝΗ ([Old years](old-years.md)), a blue note at the top of the full
backups says so:

- **Αποσπασμένα έτη**: the years removed for good. They are no longer in the application **nor in the full backups, the
  older ones included** (but not the [exports to normal folders](#normal-folders-from-a-full-backup) made before:
  delete those yourself): the backups let go of their files, which are now only in the archive (the folder and
  ΑΡΙΑΔΝΗ's link are named). **The second copy of the archive is your job**; ΑΡΙΑΔΝΗ checks it (its *Κατάσταση*). The
  year archives (`year-…zip`) are kept as they are: delete one yourself if you wish.
- **Κλειδωμένα**: years moved to the archive but still in the backups.
- If letting go of the space is pending, the note says why (it is tried again every hour).

Backups made before a year was removed show **«χωρίς 2019»**. The older backups' databases still list that year's
register (a few MB, no files): every restore removes those rows again, so **a removed year never comes back with a
restore** — the box of *Επαναφορά* says so. The same note is in the confirmation of *Πλήρες αντίγραφο τώρα* and in the
full backups' e-mails. A restore waits while a year is being moved to the archive.

## Restore

A full backup can be restored from this page: the whole application becomes as it was at the moment of that backup, except a year removed to ΑΡΙΑΔΝΗ.
Use it after a serious mistake or damage, not to recover one file (for one file, use *Κάδος*, or ask the system
operator to take it out of a backup).

**Before you start:** everything registered or changed **after** the backup leaves the application (it is kept in a
safety backup, below). The application **closes for everyone** for some minutes, and afterwards everyone signs in
again, with the users and passwords of the backup's moment. Tell the users first, and choose a time when nobody works.

1. In the row of the full backup, click *Επαναφορά*. (It is not offered for a backup whose *Έλεγχος* found problems.)
2. A red box says what will happen. Type **your password** and **the backup's date** as shown (e.g. `04/12/2026`), then
   click *Επαναφορά*. *Άκυρο* closes the box. After 5 wrong passwords in a minute (or 20 in 15 minutes, counting the
   password typed on *Παλαιά έτη* too) the box answers *Πολλές λανθασμένες προσπάθειες κωδικού* and waits, even for
   the right one.
3. Under the list, *Επαναφορές* shows it *Σε αναμονή*; a yellow message on every page tells the administrators that the
   application will close. Until it starts (within a minute) you can still click *Ακύρωση* there.
4. The application closes; the users see a «be right back» page. In order, the part of the server that makes backups:
   - checks every file of the backup against its fingerprint, and refuses a backup made by a newer version of the
     application (nothing changes then);
   - makes a backup of the present state, *πριν από επαναφορά* in the list;
   - puts back the database and the files of the backup;
   - opens the application again.
5. Sign in again. The row in *Επαναφορές* says *Ολοκληρώθηκε*, a green message says the same, and the administrators
   get an e-mail. Check a few protocols and their attachments.

The list of backups, the year archives and the backups' settings stay as they are now: restoring an old backup does
not make the application forget the newer backups.

**If something fails** while the data is being replaced, the application goes back to how it was just before the
restore (from the *πριν από επαναφορά* backup) and opens again: the row says *Επέστρεψε όπως ήταν*, with the reason.
In the rare case that this fails too, the application stays closed and the message says which backup the system
operator restores (`./ops.sh restore-full …`).

**Changed your mind afterwards?** Restore the *πριν από επαναφορά* backup the same way: it holds the state just
before.

The CSV of a daily backup can also be read on its own, in Excel, to find what a protocol said on a given day.

## See also

- [Settings](settings.md#backups): the backups' settings.
- [The trash](trash.md): a file deleted for good can come back only from a backup (full or daily) of a day when it was there.
- [Log files](logs.md): why a backup failed.
- [System operator's manual](../sysops/index.md): the folder off the server, the `.env` file, restoring.
- [Administrator's manual](index.md)

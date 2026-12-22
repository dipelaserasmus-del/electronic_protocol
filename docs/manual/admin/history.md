# Action history

The page *Ιστορικό ενεργειών* shows who did what and when: every change to protocols, attachments, assignments,
folders, users and settings, every sign-in and every file download.

Open it from the user menu: *Διαχείριση* → *Ιστορικό ενεργειών*. Only administrators see this page, because it shows
the actions and the computers of every user.

![The page Ιστορικό ενεργειών](../img/admin-history.png)

## What is recorded

Each entry says **when**, **who** (the username at that time; it stays even if the user is renamed or deleted),
**from which computer** (its network address), **what** was done and on what, and, for a change, **each field's old and
new value**.

| What | Actions recorded |
|---|---|
| Protocols | created (with every field written), changed (only the fields that changed), moved to the trash, restored (with the old number, if it got a new one), deleted for good |
| Attachments | added, changed (for example renamed, or the place of the stamp), moved to the trash, restored, deleted for good, **downloaded** (and whether with the stamp) |
| Assignments of a protocol (Διεκπεραίωση / Ενημέρωση) | added, changed, removed |
| Folders and their automatic assignments | created, changed, deleted; a merge of two folders as one entry; the rules of the [suggested folder](folder-suggestions.md) (created, changed, moved, deleted) and each learning run |
| The [list of senders' names](sender-names.md) | added, changed, removed |
| [Contacts and their groups](contacts.md) | added, changed, deleted |
| Users | created, changed, deleted. **Passwords are never recorded**: the entry only says that the password changed (`***`). |
| Settings (*Ρυθμίσεις* and the stamp's design) | the setting, its old and its new value |
| Sign-in | signed in, signed out, failed sign-in (the username typed, never the password), a wait after many failures, a request for a new-password link, a failed and a completed password reset; the two-step sign-in: a wrong code, a wait after many wrong codes, turned on, turned off, reset by an administrator |
| E-mail | registered from the Inbox, with how many files |
| Backups (type «Αντίγραφο ασφαλείας», [Backups](backups.md)) | a full backup's database, a daily backup or a year's archive **downloaded** (*Λήψη αρχείου*); a full backup, a daily backup's file, a year's archive or an export to folders **deleted** (*Διαγραφή*), with the backup's name |
| Old years (type «Έτος», [Old years](old-years.md)) | each step of detaching a year: *Αίτηση κλειδώματος έτους*, *Κλείδωμα έτους*, *Αποτυχία κλειδώματος*, *Επαναφορά έτους*, *Αίτηση οριστικής αφαίρεσης*, *Αφαίρεση: έλεγχος απέτυχε*, *Έναρξη οριστικής αφαίρεσης*, *Η αφαίρεση σταμάτησε*, *Συνέχεια οριστικής αφαίρεσης*, *Το έτος αποσπάστηκε*, and *Επανεφαρμογή απόσπασης μετά από επαναφορά* (a restore brought back rows of a removed year, and they were removed again); those of the background work without a user, with who asked. A detached year's own protocol entries leave with it (they are in its package, in ΑΡΙΑΔΝΗ) |

Not recorded: what users only **look at** (the list, a search, a preview) and their own view preferences. Actions
that the application does by itself, such as the daily clean-up of the trash, are recorded without a user.

The history starts on the day the new version of the application started to run. Older changes were never recorded.

Nobody can change or delete entries from the application.

## Read the list

- The newest entries are first, 50 to a page.
- The columns are *Πότε*, *Χρήστης* (with the computer's address under it), *Ενέργεια* (a coloured badge), *Αφορά*
  (what it is about, with a link to the protocol) and *Αλλαγές*.
- In *Αλλαγές*, each change is written as «field: old → new», with the old value struck through. Long values are cut on
  the page; the CSV export has them whole.

## Filter the list

1. Choose any of the filters:
   - *Χρήστης*: one user, *Όλοι*, or «— κανένας (αυτόματα, αποτυχημένες συνδέσεις)» for the automatic actions and the
     failed sign-ins.
   - *Ενέργεια*: for example *Δημιουργία*, *Αλλαγή*, *Στον κάδο*, *Επαναφορά*, *Οριστική διαγραφή*, *Διαγραφή*,
     *Σύνδεση*, *Αποσύνδεση*, *Αποτυχημένη σύνδεση*, *Αναμονή σύνδεσης (πολλές αποτυχίες)*, *Αίτηση συνδέσμου νέου κωδικού*, *Αποτυχία νέου κωδικού*, *Νέος κωδικός (ανάκτηση)*, *Λάθος κωδικός δύο βημάτων*, *Αναμονή κωδικού δύο βημάτων (πολλές αποτυχίες)*, *Ενεργοποίηση ελέγχου δύο βημάτων*, *Απενεργοποίηση ελέγχου δύο βημάτων*, *Επαναφορά ελέγχου δύο βημάτων (Διαχειριστής)*, *Λήψη αρχείου*, *Καταχώριση e-mail*, *Συγχώνευση φακέλων*.
   - *Ημ/νία από* and *Ημ/νία έως*.
   - *Πρωτόκολλο*: a protocol number, for example `125` for the current year or `125/2025` for another year.
2. Click *Αναζήτηση*.
3. *Καθαρισμός* removes all filters.

The filters are kept in the page's address, so you can add a filtered view to your browser's bookmarks.

## A protocol's history

1. Open the protocol.
2. In the column of actions on the right, under *Απόδειξη*, click *Ιστορικό*.

The history page opens for that protocol only: its own changes, those of its attachments and assignments, and what
happened to that number before (for example a protocol that had the number and was deleted).

A shorter way: click *Τελευταία αλλαγή* at the top right of the protocol. Its newest 15 entries open in a small window
below the line, as a short timeline; *Ιστορικό* beside it has the whole list
([Edit, copy or delete a protocol](../user/edit-a-protocol.md#the-protocols-history)). The Υπεύθυνος Πρωτοκόλλου sees that window
too, with this protocol's entries only; the *Ιστορικό ενεργειών* page stays the administrators'.

## Export to a file (CSV)

1. Set the filters that you want.
2. Click *Εξαγωγή CSV*.

The file has everything that the filters show (all pages, not only the one on screen), with the values whole. It opens
in Excel or LibreOffice with the Greek letters correct.

The file contains personal data (names, addresses of computers, subjects of protocols). Keep it safe, and do not send
it without a reason.

## Useful questions it answers

- **Who changed this protocol?** Open the protocol and click *Ιστορικό*.
- **Who deleted a protocol?** Filter *Ενέργεια* = *Στον κάδο*, and the dates.
- **Did someone try to sign in with a wrong password?** Filter *Ενέργεια* = *Αποτυχημένη σύνδεση*. *Αναμονή σύνδεσης
  (πολλές αποτυχίες)* means one of the counters against password guessing was full (see the system operator's
  manual, *Security*).
- **Did someone ask for a new password?** *Αίτηση συνδέσμου νέου κωδικού* (the account, or the e-mail typed when no
  account has it), *Αποτυχία νέου κωδικού* (a wrong or expired link, an unknown user name), *Νέος κωδικός (ανάκτηση)*
  (done). Each is written once per account and computer in 15 minutes.
- **Who changed a setting?** Filter *Ενέργεια* = *Αλλαγή* and look for «Ρύθμιση» in *Αφορά*.
- **Who downloaded a file?** Filter *Ενέργεια* = *Λήψη αρχείου* and the protocol.
- **Who downloaded or deleted a backup?** Filter *Ενέργεια* = *Λήψη αρχείου* or *Διαγραφή* and look for «Αντίγραφο
  ασφαλείας» in *Αφορά*.

## How long entries are kept

The note at the top of the page says it: «Κρατιούνται όλα» (everything is kept) or «Κρατιούνται N ημέρες». The number
of days is set by the system operator in the server's configuration, not in *Ρυθμίσεις*. Older entries are removed once
a day. See the [system operator's manual](../sysops/index.md).

## See also

- [Log files](logs.md): technical errors of the application (a different record).
- [Users](users.md), [Settings](settings.md), [The trash](trash.md): actions that are recorded here.
- [Administrator's manual](index.md)

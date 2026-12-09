# Clean-up of old files

The page *Εκκαθάριση αρχείου* lists the attached files that have passed the retention time of their folder, and moves
them to the trash.

Open it from the user menu: *Φάκελοι και αρχεία* → *Εκκαθάριση*.

![The page Εκκαθάριση αρχείου, with no expired file](../img/admin-cleanup.png)

## When a file expires

Each folder has a retention time, *Διατήρηση*, set on the page *Φάκελοι και διατήρηση* (see
[Folders and retention](folders.md)). When a user adds a file to a protocol, the file gets an end date:

- the protocol date plus the folder's years, for example 5 years (with *Ελεύθερη επιλογή χρόνου διατήρησης* on in
  [Settings](settings.md), the years the user chose for the file);
- no end date, if the retention is a text such as «Μόνιμα», or empty.

A file appears on this page the day after its end date. A file without an end date never appears here.

The end date is fixed when the file is added. If you change a folder's retention later, the files already added keep
their end date.

## What you see

- A blue note says how many attachments have passed their retention, and how many files are in the trash (click
  *κάδο* to open it).
- If there are expired files, a table lists them, sorted by folder and protocol number:
  - *Φάκελος*: the protocol's folder;
  - *Πρωτόκολλο*: its number (a link to the protocol) and subject;
  - *Αρχείο*: the file's name, or «ΑΔΑ» and the ΑΔΑ for a Diavgeia entry;
  - *Έληξε*: the end date.
- If no file has expired, the note says *Κανένα συνημμένο δεν έχει περάσει τον χρόνο διατήρησης.*

## Clean up the expired files

1. Click *Εκτύπωση λίστας*. The list opens in a new tab. Print it or save it as PDF, and keep it: it is the record of
   what you removed. Your office's rules may ask you to sign it.
2. Check the list. If a file must be kept longer, note it: after the move, restore it from the trash. A restored file
   keeps its end date, so it appears on this page again the next time.
3. Click *Μεταφορά στον κάδο* and confirm.
4. A message says how many files moved, with the button *Άνοιγμα κάδου*.

The table shows 100 files a page. The button moves **all** the expired files, on every page. You cannot choose some of
them here.

## What happens to the files

- The files are **not** deleted yet. They go to the trash, and their protocols stay as they are, without these files.
- In the trash you can restore a file, or delete it for good. See [The trash](trash.md).
- Files in the trash are deleted for good after the number of days in the setting *Αυτόματη εκκαθάριση του κάδου μετά
  από Ν ημέρες* (default 30). The blue note of this page says how many days. With 0, they stay until you empty the
  trash.
- Each file moved to the trash is recorded in [Action history](history.md).

## Good practice

- Make a full backup (*Πλήρες αντίγραφο τώρα*) before a large clean-up: it holds every file. See
  [Backups](backups.md#make-a-full-backup).
- Clean up at a fixed time, for example once a year after the school year ends.

## See also

- [Folders and retention](folders.md): set each folder's *Διατήρηση*.
- [The trash](trash.md): restore or delete for good.
- [Settings](settings.md): how long the trash keeps files.
- [Administrator's manual](index.md)

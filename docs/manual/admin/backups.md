# Backups

The page *Αντίγραφα ασφαλείας* is where you make a copy of the database, download it and delete old copies.

Open it from the user menu: *Διαχείριση* → *Backup*.

![The page Αντίγραφα ασφαλείας, before the first copy](../img/admin-backups.png)

## What a copy contains

- A copy contains the **database**: the protocols, the users, the folders and the settings.
- A copy does **not** contain the attached files. The files are kept separately on the server. A backup of
  **everything** (database, files, settings) is made on the server's command line with `./ops.sh backup`: see the
  system operator's [Backups and restore](../sysops/backups-and-restore.md).
- A copy is one compressed file. Its name has the date and the time it was made, for example
  `protocol_back_20261129103000.sql.gz`.

## Make a copy

1. Click *Νέο αντίγραφο*. The button shows *Δημιουργία…* while it works. With a large database this takes some
   seconds.
2. A message says *Δημιουργήθηκε το αντίγραφο …*, and the copy appears at the top of the list.

If the message says *Το αντίγραφο δεν δημιουργήθηκε*, the copy failed. The message gives the reason. Tell the system
operator, and give them the time; the details are in [Log files](logs.md).

The list shows each copy with *Αρχείο* (its name), *Δημιουργήθηκε* (date and time) and *Μέγεθος* (size), newest first.

## Download a copy

Click *Λήψη* in the copy's row, or click its name. The browser saves the file in your downloads folder.

## Why you must keep copies off the server

The copies are kept on the server, in the folder shown in the blue note at the top of the page. If the server's disk
breaks, or the server is lost or stolen, the copies on it are lost together with the database.

So:

- Download each new copy.
- Keep it on another medium: an external disk, a USB stick or another computer. Keep at least one copy in another
  building.
- Keep several copies from different days, not only the latest. A mistake may be noticed days later.
- A copy contains personal data (names, e-mail addresses, the subjects of protocols). Keep it as safely as the paper
  protocol book: a locked place, or an encrypted disk. Do not send it by e-mail.

## How often

Make a copy:

- at the end of every working day, or at least every week;
- before every update of the application (ask the system operator when the update is);
- before a large change, for example importing a folder list or applying rules to existing protocols.

## Delete a copy

Click *Διαγραφή* in the copy's row and confirm. The file is removed from the server. Copies that you downloaded stay on
your medium.

Delete old copies from time to time so that the server's disk does not fill up. Keep the latest ones.

## Restore a copy

You cannot restore a copy from this page. Restoring replaces the whole database with the copy, so everything registered
after the copy was made is lost. Only the system operator restores a copy. See the
[system operator's manual](../sysops/index.md).

## See also

- [The trash](trash.md): a file deleted for good cannot come back from a copy of this page, because the copy has no
  files.
- [Log files](logs.md): why a copy failed.
- [System operator's manual](../sysops/index.md): copies of the attached files, and restoring a copy.
- [Administrator's manual](index.md)

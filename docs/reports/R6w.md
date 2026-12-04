# R6w — The backups page: the daily backups for reading and printing only; the full backups' notes side by side

Date: 2026-12-04 20:33 · Asked by the owner (2026-12-04)

## What was asked

The owner asked whether the daily backups can restore the application. They cannot: each one holds that day's
protocols in a CSV and their files, with no database. The owner then asked for three changes:
- keep the daily backups as they are, but have the page say exactly what they are;
- rename the section *Ημερήσια αντίγραφα* to «Έντυπα Ημερήσια Αντίγραφα», with a warning under the title: «Προσοχή!
  Μόνο για αναφορά και εκτύπωση. Δεν χρησιμοποιούνται για επαναφορά συστήματος»;
- show the three notes that are always under *Πλήρη αντίγραφα* side by side, in blocks, to make them easier to read.

## What changed

On *Αντίγραφα ασφαλείας*:

- **The daily backups' section** is titled *Έντυπα ημερήσια αντίγραφα* (in the page's own capitalisation, like *Πλήρη
  αντίγραφα*). A yellow note under it starts with the owner's text in bold. It goes on to say what a daily backup holds
  (the day's protocols in a CSV that Excel opens, and their files, readable on any computer and without the
  application), that it has no database, and that the full backups are what restores the application.
- **The full backups' three notes** are side by side in three equal-height blocks on a wide screen, and one under the
  other on a narrow one. Each has a short title:
  - *Τι περιέχει*: what a full backup holds, and its folder;
  - *Η στιγμή του αντιγράφου*: what was registered up to the moment the database is copied;
  - *Χωρίς το αρχείο .env*: not in the backups; keep it separately.

  The scheduler's red warning (only when it is not running) and the schedule line stay full width.

Manual: admin [backups](../manual/admin/backups.md) (the two parts, the three notes, the daily backups for reference
only), picture `admin-backups` retaken.

## How it was verified

- PHPUnit `DailyBackupTest`:
  - the page has the new title, then the note, then the owner's sentence;
  - the three notes are inside `#full-notes`, in order.

  The full suites `DailyBackupTest`, `BackupTest` and `FullBackupTest` pass (81 tests).
- Browser test `backup.spec.js`, «backups page: the notes side by side, … (R6w)»:
  - at 1440 px the three notes are on one line, left to right, the same height;
  - at 600 px they are one under the other;
  - the warning and the heading are shown.

  It ran against an app and scheduler of this branch (port 8092, own database). Screenshot:

![The backups page: three notes side by side; the daily backups' title and note](img/R6w/r6w-notes.png)

## Owner actions

- Try the step in [OWNER-TODO](../../OWNER-TODO.md).

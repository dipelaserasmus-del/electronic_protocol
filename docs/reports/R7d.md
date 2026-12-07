# R7d — The backup settings in three parts, the daily part with the «reference only» warning

Date: 2026-12-07 13:05. Asked by the owner: «concerning the /settings?section=backups screen, please add the same
warning text about the daily backups - that they cannot be used to restore the system. use a section separator in the
same screen to distinguish between the daily and full backups».

## What was asked
The backups page (*Αντίγραφα ασφαλείας*) warns since R6w that the daily backups are only for reading and printing.
*Ρυθμίσεις → Αντίγραφα ασφαλείας* did not, and showed the daily and the full backups' settings as one list.

## What changed
- The section is now in three parts, each under a line with a heading: *Έντυπα ημερήσια αντίγραφα* (on/off, time, days
  kept), *Πλήρη αντίγραφα* (schedule, tiers, year archive, encryption, test restore), *Και για τα δύο* (the folder and
  the e-mails, which serve both kinds; moved to the end). No setting, value or rule changed.
- The daily part opens with the same yellow note as the backups page: «Προσοχή! Μόνο για αναφορά και εκτύπωση. Δεν
  χρησιμοποιούνται για επαναφορά συστήματος. …». Both screens draw it from one view,
  `resources/views/partials/daily-backup-reference-only.blade.php`, so the words cannot drift apart.
- How: a setting may carry `part`, the group's `parts` give the heading, icon and an optional notice view
  (`SettingsCatalog`); `settings-page.blade.php` draws a line (`.settings-part-rule`, none above the first part) and an
  `h3#part-<id>`. Other sections are unchanged.
- Docs: [SETTINGS.md](../SETTINGS.md), [BACKUPS.md](../BACKUPS.md), the manual's
  [settings page](../manual/admin/settings.md#backups) (three tables) and its picture `admin-settings-backups.png`.

## How it was verified
- PHPUnit: `DailyBackupTest::test_the_backup_settings_are_in_parts_and_the_daily_part_has_the_warning` (order of the
  parts, the warning, two lines, none in other sections); `DailyBackupTest`, `FullBackupTest` and the settings tests
  pass (100 tests).
- Browser: `e2e/tests/backup.spec.js` «backup settings: … (R7d)» (headings, the warning, two lines, the parts in order),
  with R6w (the backups page's note, now from the partial) and R6r (the full backups' settings) — 3 passed.

![The settings section in three parts](img/R7d/r7d-settings.png)

The backups page, unchanged: ![The backups page's notes](img/R7d/r6w-notes.png)

## Owner actions
- Step 196 in OWNER-TODO: look at *Ρυθμίσεις → Αντίγραφα ασφαλείας* after *Update*.

Manual: `admin/settings.md` (the section's three tables) and its picture.

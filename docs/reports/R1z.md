# R1z — The edit time limit in minutes, hours or days

Date: 2026-12-04 09:56 (Greek time). Asked by the owner: «apply the same logic from *Έλεγχος κενών αριθμών και
ασυνεχειών για το τελευταίο διάστημα* into *Χρονικό όριο που επιτρέπεται η τροποποίηση πρωτοκόλλου (λεπτά)*».

## What was asked

*Ρυθμίσεις → Δικαιώματα → Χρονικό όριο που επιτρέπεται η τροποποίηση πρωτοκόλλου (λεπτά)* took only minutes: a
limit of two days had to be written as 2880. A13 gave the checks' period a number with a unit beside it; this setting
gets the same.

## What changed

- The setting is now *Χρονικό όριο που επιτρέπεται η τροποποίηση πρωτοκόλλου* (no «(λεπτά)»): a number and, beside it,
  *λεπτά* / *ώρες* / *ημέρες* (a new setting `allowWriterUpdateProtocolTimeUnit`, drawn beside the number as A13's unit).
- At most a year in each unit: 525600 λεπτά (the old limit), 8760 ώρες, 365 ημέρες. More is refused at the field, in
  Greek: *Έως 365 ημέρες.*
- Empty or 0 is still «no limit», whatever the unit. No unit saved means minutes, so your current 10 (or whatever you
  set) stays 10 minutes after the update: nothing changes until you choose another unit.
- The check itself (who may still change a protocol, and the form's *Μπορείτε να αλλάξετε το πρωτόκολλο για ακόμη …*)
  reads the number in its unit (`App\Services\Protocols\EditTimeLimit`); the time left was already shown in days,
  hours and minutes (R1o).
- The number keeps its old key, `allowWriterUpdateProtocolTimeInMinutes`: the way back to the old version
  (`LegacyExporter`) writes it in minutes (2 hours → 120) and the unit as minutes, since the old version knows only
  minutes.
- The settings page's check «at most N in this unit» is now general: any number with a unit has its own maximum per
  unit (`unitMax` in `SettingsCatalog`), used by A13's period and by this limit.

## How it was verified

- PHPUnit, new `tests/Feature/EditTimeLimitTest.php`: the number in each unit as minutes, the default unit and «no
  limit», a writer refused after 5 hours with a 4-hour limit and allowed with 4 days (with the time left), the
  administrator saving it with each unit's limit and a wrong unit refused. `LegacyExportTest`: 2 hours go back as
  `120` and `minutes`. `SettingsPageTest`: every unit belongs to exactly one number. The whole suite: 1019 tests pass
  (BackupTest's file-name check differs only because the run used a separately named test database).
- Browser, new `e2e/tests/edit-time-limit.spec.js`, and the existing settings and R1o form tests (8 passed):

  ![The setting: 2 ημέρες](img/R1z/r1z-settings.png)

  ![366 ημέρες refused](img/R1z/r1z-refused.png)

  ![A writer's new protocol: 2 days left](img/R1z/r1z-time-left.png)

  ![Ρυθμίσεις → Δικαιώματα with the default 10 λεπτά](img/R1z/r6m-rights.png)

Manual: [admin/settings.md](../manual/admin/settings.md), the setting's row (no picture shows it).

## Owner actions

- OWNER-TODO step 170: set e.g. 2 *ημέρες* and see a writer's form count two days.

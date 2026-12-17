# R5zo — A banner when «Ενεργό έτος πρωτοκόλλησης» is still last year

Date: 2026-12-17 13:45. Asked by the owner, 2026-12-17.

## What was asked

The offices are closed in the last days of December and the first days of January; nobody registers protocols then.
On the first day back, the administrator may not yet have written the new year in *Ρυθμίσεις → Αρίθμηση και έλεγχοι →
Ενεργό έτος πρωτοκόλλησης*. The owner asked for a banner in that case: red when saving will be refused, amber when it
will not; nothing more (the app does not change the setting by itself: an empty setting already follows the calendar
year). And whether a *Συγγραφέας* sees it: yes, everyone who opens *Νέο*.

What the app did before, checked with the clock at 4 January 2027 (protocols 1–5/2026 from December, one protocol
through *Νέο*, one e-mail through *Εισερχόμενα*):

| *Ενεργό έτος πρωτοκόλλησης* | *Νέο* and *Εισερχόμενα* |
|---|---|
| still 2026, *Έλεγχοι-περιορισμοί* on | refused on *Αποθήκευση* / registration: «Δεν μπορείτε να καταχωρίσετε Νέο Πρωτόκολλο στο παρελθόν έτος 2026…»; nothing said before |
| still 2026, checks off | saved as 6/2026 and 7/2026 (date 4/1/2027), nothing said |
| 2027 | 1/2027 and 2/2027 |
| empty | 6/2027 and 7/2027: the year follows the calendar, the numbering continues |

Nothing else complained in the new year: no date-order warning, no false gaps on *Έλεγχοι*, an e-mail dated 30 December
registered on 4 January without a word.

## What changed

- The new protocol's form (`ProtocolForm::yearBehind()`, `#year-behind`), when the setting holds a year before the
  calendar year:
  - red, with *Έλεγχοι-περιορισμοί* on: *Το «Ενεργό έτος πρωτοκόλλησης» είναι 2026, ενώ σήμερα είναι 2027. Νέο
    πρωτόκολλο δεν καταχωρίζεται μέχρι να αλλάξει.*
  - amber, with them off: *… Το νέο πρωτόκολλο θα καταχωριστεί στο 2026, με τον επόμενο αριθμό του 2026.*
  - an administrator gets a link to the setting (`/settings?setting=yearInUse`) and the two choices (2027: numbering
    from 1; empty: the number continues); every other user *Ενημερώστε τον διαχειριστή.*
- Not on a saved protocol, not with the setting empty or with the current year.
- Manual: `user/register-a-protocol.md` and `admin/settings.md` (English and Greek), HTML rebuilt; no picture changed.
  Guides: [PROTOCOLS.md](../PROTOCOLS.md), [SETTINGS.md](../SETTINGS.md).

## Seen while checking, not changed

*Αριθμός πρωτοκόλλου για ξεκίνημα*, when set, keeps applying to the gap check in the new year: with 3500 there, a
missing 2/2027 is not reported. The owner kept the task to the banner; recorded here in case the setting is used.

## How it was verified

- PHPUnit `ProtocolFormTest::test_a_banner_when_the_year_in_use_is_still_last_year` (clock at 4 January 2027): a
  writer's red banner without the link and the save refused; the administrator's link; amber with the checks off;
  nothing on a saved protocol, with 2027 or empty.
- Browser (`protocol-form.spec.js`, `EVIDENCE=R5zo`): the setting at last year (the browser cannot move the server's
  clock; it is the same situation), a *Συγγραφέας* and then the administrator; the link opens the setting; restored after.

![A writer, checks on](img/R5zo/r5zo-writer-refused.png)

![The administrator, checks off](img/R5zo/r5zo-admin-amber.png)

## Owner actions

- Step **281** in [OWNER-TODO.md](../../OWNER-TODO.md).

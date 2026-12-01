# R3l: the user menu reorganised; the preferences under ⚙ of each page

| | |
|---|---|
| Status | ✅ Done |
| Branch | `claude/great-meitner-lgzf7q` (the cloud session's branch) |

## What was asked (owner, 2026-11-30)
1. The user menu was planned in a designer page made for the purpose (an artifact: drag the items, see the menu per
   role, save). The owner's version:
   - **Εκτύπωση**: unchanged.
   - **Φάκελοι και αρχεία** (was *Φάκελοι*): *Φάκελοι και διατήρηση*, *Έλεγχοι πρωτοκόλλου*, **Έντυπη Σφραγίδα** (was
     *Σφραγίδα αρχείων*), **Εκκαθάριση** (moved from *Διαχείριση*), **Κάδος**: *«keep this under Φάκελοι κ αρχεία
     for the administrators too»* (administrators had theirs under *Διαχείριση*).
   - **Διαχείριση**: *Ρυθμίσεις*, *Χρήστες*, *Backup*, *Αρχεία καταγραφής*, *Ιστορικό ενεργειών*.
   - At the bottom: **Πληροφορίες εφαρμογής…** (was *Περί…*) and *Έξοδος*.
   - A last change in the designer (owner, 2026-11-30): the groups in the order **Διαχείριση, Φάκελοι και αρχεία,
     Εκτύπωση** (Διαχείριση first; the others see Φάκελοι και αρχεία, then Εκτύπωση).
2. *Προτιμήσεις* (the menu's right column) is not about the menu: put each preference on the pages where it applies,
   under a **⚙ at the top right of the page, under the top bar**, with a **tooltip for each section**:
   - *Εμφάνιση των e-mail*: only on the inbox, right after *Ανανέωση*;
   - *Αρχική σελίδα*: only on the main list;
   - *Πλάτος σελίδας*: on every page where it can be used.

## What changed
- **User menu** (`App\Support\Navigation::manage`, `layouts/modern.blade.php`): the groups and labels above; one
  column now (the right column is gone), so it is narrower. *Κάδος* is one item for everybody who may open the trash
  (administrators: all deleted protocols; assigners and writers: their own, as before). The stamp page's own title is
  *Έντυπη Σφραγίδα* too, so the menu and the page say the same.
- **⚙ Προτιμήσεις** (`components/page-preferences.blade.php`): a small button at the right end of each page's title
  row (on the protocol page, of its title line). It opens a menu with only the page's choices:
  - *Πλάτος σελίδας* on every page (all of them are drawn in `<main>`, which the narrow width centres), with − / + / ↺
    while the page is narrow (R3j);
  - *Αρχική σελίδα* on the list pages (`<x-page-preferences home />`);
  - *Εμφάνιση των e-mail* on the inbox, right after *Ανανέωση* (`<x-page-preferences envelope />`).
  - Each section's heading has an ⓘ: pointing at it (or tapping it, or Tab) shows a tooltip that says what the
    choice does and that it follows the account to every computer.
  - The menu stays open while choosing, so the page changes behind it; Esc or a click outside closes it (and the
    tooltip). It is `wire:ignore`: the list polls and the inbox redraws, which would otherwise close it.
- Saving is unchanged (`POST /preferences`, `resources/modern/preferences.js`); only where the choices are shown.

![The list: ⚙ with Πλάτος σελίδας and Αρχική σελίδα, a section's tooltip](img/R3l/r3l-list-tooltip.png)

![The inbox: ⚙ right after Ανανέωση, with Εμφάνιση των e-mail](img/R3l/r3l-inbox.png)

![The user menu of an administrator: Φάκελοι και αρχεία with Κάδος](img/R3l/r3l-user-menu-admin.png)

![The narrow page: ⚙ at the right end of the page, − / + / ↺](img/R3l/r3j-wider.png)

## How verified
- PHPUnit (`./dev.sh test`: 805 tests, green):
  - `ModernLayoutTest::test_menu_items_follow_the_roles`: the groups and their order per role, one *Κάδος*, the
    user menu without preferences, *Πληροφορίες εφαρμογής…*;
  - `ModernLayoutTest::test_each_page_has_its_own_choices_under_the_gear` (new): 19 pages, one ⚙ each, width with its
    tooltip everywhere, *Αρχική σελίδα* only on the lists, no e-mail look outside the inbox, `wire:ignore`, nothing
    for guests;
  - `ModernLayoutTest` (home page, width, narrow width) and `InboxTest::test_each_user_chooses_the_look_and_none_is_the_line`:
    the choices are read from ⚙ now; the inbox's ⚙ comes right after *Ανανέωση*.
- Playwright: `e2e/tests/page-preferences.spec.js` (new): ⚙ under the top bar at the right on 16 pages, only the
  page's sections; the tooltips; the menu stays open while choosing and closes with its tooltip; the inbox's ⚙ next
  to *Ανανέωση* on the same line; the user menu for an administrator and a writer. The specs that used the old menu
  (`modern-layout`, `inbox-envelopes`, `inbox`, `protocol-list`) now use ⚙. Full suite in the cloud sandbox: 163 of
  165 passed; the two others (`attachments-panel` native drag R1e, `printing` Excel file name R7) fail the same way
  on `master` there (the sandbox's browser), so they are not from this change; CI runs the whole suite.
- The protocol page: ⚙ sits in the title line's third column beside *Τελευταία αλλαγή*, so ◀ ▶ stay in the middle
  (the R1q test checks it).
- The manual: *The screen* has a section *Your preferences (⚙)* with a new picture; the admin pages name *Φάκελοι
  και αρχεία*, *Έντυπη Σφραγίδα*; the menu pictures retaken.

## Owner actions
- Try it (OWNER-TODO step 133).

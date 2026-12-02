# R6n — Logo and banner, the suggested folder and the stamp move from the user menu into Ρυθμίσεις

Date: 2026-12-02 13:20. Asked by the owner (2026-12-02), with a picture of the administrator's user menu.

## What was asked

Move three entries of the administrator's user menu into *Ρυθμίσεις*:

- *Λογότυπο και banner* → under *Υπηρεσία/Οργανισμός*;
- *Προτεινόμενος φάκελος* → merged into *Ρυθμίσεις → Προτεινόμενος φάκελος* (the page's content with the settings);
- *Έντυπη Σφραγίδα* → under *Συνημμένα*.

## What changed

- **Ρυθμίσεις** has two new sections in its left-hand menu: *Λογότυπο και banner* right after *Υπηρεσία/Οργανισμός*, and
  *Έντυπη σφραγίδα* right after *Συνημμένα* (group *Αρχεία*). Each shows the old page (upload of the pictures; the stamp
  designer with its *Αρχική σφραγίδα* / *Αποθήκευση*) under the section's title; they have no settings of their own,
  so no settings *Αποθήκευση* either.
- **Ρυθμίσεις → Προτεινόμενος φάκελος**: its three settings and their *Αποθήκευση* first, then what was the page:
  *Κατάσταση*, *Εκμάθηση*, *Κανόνες*. Saving the settings updates *Κατάσταση* at once. The link «Ρυθμίσεις» that the page
  had is gone (the settings are just above).
- **User menu:** the three entries are gone. *Διαχείριση*: Ρυθμίσεις, Χρήστες, Backup, Αρχεία καταγραφής, Ιστορικό
  ενεργειών; *Φάκελοι και αρχεία*: Φάκελοι και διατήρηση, Έλεγχοι πρωτοκόλλου, Εκκαθάριση, Κάδος.
- **Old addresses** `/branding`, `/stamp` and `/folder-suggestions` redirect to `/settings?section=branding|stamp|suggestions`
  (bookmarks keep working). Others than administrators are sent home, as with every *Ρυθμίσεις* address.
- Code: `SettingsCatalog::SECTIONS` gains `branding` and `stamp` (no keys); `SettingsCatalog::PAGES` names the Livewire
  component of a section (`branding-page`, `folder-suggestions`, `stamp-designer`), drawn by `SettingsPage` under the
  section's settings with `<livewire:dynamic-component>`. The components lost their own title and ⚙ (the page has one);
  each still checks the role itself (`boot`). `SettingsPage::save` dispatches `settings-saved`, which `FolderSuggestions`
  listens to. `StampController` and the three wrapper views are removed; the route snapshot loses their three routes.
- Guides: [SETTINGS.md](../SETTINGS.md), [BRANDING.md](../BRANDING.md), [FOLDER-SUGGESTIONS.md](../FOLDER-SUGGESTIONS.md),
  [FILES.md](../FILES.md).
- Manual: admin `index.md` (menu groups, the stamp step), `settings.md` (the two new sections, the page sections),
  `branding.md`, `folder-suggestions.md`, `stamp.md`, sysops `install.md`; pictures `admin-menu`, `admin-settings`,
  `admin-branding`, `admin-stamp`, `admin-folder-suggestions`, `admin-settings-suggestions` retaken
  (`manual-screens.spec.js` now also takes `admin-branding`).

## How it was verified

- PHPUnit: the affected classes (SettingsPage, Branding, FolderSuggester, Stamp, ModernLayout, RouteAccess,
  LivewireAccess) and the full suite. New/changed tests: the section order and headings, the redirects, non-administrators
  sent home and refused by each component, the menu without the three entries, the suggestions section (settings first,
  then state, learning, rules; one title, one ⚙; `settings-saved` refreshes the state).
- Browser: new `e2e/tests/settings-pages.spec.js` (the menu, the settings menu's order, each section with its page, the
  stamp saved from there, the suggestions' state following a saved setting, the old addresses); the specs of branding,
  stamp, folder suggestions, page preferences, settings, security headers and folder-on-save updated to the new places;
  the whole suite run against this branch.

Screenshots:

![The user menu without the three entries](img/R6n/r6n-user-menu.png)
![Ρυθμίσεις → Λογότυπο και banner](img/R6n/r6n-branding.png)
![Ρυθμίσεις → Έντυπη σφραγίδα](img/R6n/r6n-stamp.png)
![Ρυθμίσεις → Προτεινόμενος φάκελος: the settings, then the page](img/R6n/r6n-suggestions.png)

## Owner actions

- Try step 148 in [OWNER-TODO.md](../../OWNER-TODO.md).

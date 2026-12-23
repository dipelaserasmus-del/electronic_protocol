# Ρυθμίσεις: what every setting does

Last update: 2026-12-23 09:48 (FR11: the three choices explained); 2026-12-23 02:34 (Z63: Batch 26); 2026-12-23 01:43 (FR04: `contactsMode` = `forwarding` and its settings); 2026-12-23 01:21 (FR02: `contactsMode`); 2026-12-23 00:34 (FR03: the section *Ονομασίες αποστολέων*); 2026-12-22 11:59 (HD02: `inboxSeasonal` covers the list of protocols too); 2026-12-22 11:35 (R7j: `PRINT_MAX_ROWS` is what *Εκτύπωση* starts from); 2026-12-17 13:45 (R5zo: `yearInUse` behind the calendar year, the banner on the new protocol's form); 2026-12-16 12:20 (P21: `diskWarnPercent`, `diskDangerPercent` in the part *Ελεύθερος χώρος*); 2026-12-15 01:16 (Z53: `attachments:purge-trash` and `audit:purge` no longer scheduled); 2026-12-15 00:00 (Z48: `fullBackupTime`, the catch-up rule with the working hours); 2026-12-14 21:25 (Z47: the scheduled jobs one after the other; a missed test restore at the first free time; `logs:prune` hourly); 2026-12-12 21:27 (Z46 docs audit); 2026-12-12 18:25 (R5zl: `receiptRetry`); 2026-12-12 16:39 (R5zk: `inboxMoveLater`, «Καταχώριση χωρίς αναμονή του διακομιστή email»); 2026-12-12 11:37 (R5zj: `inboxPreload`, «Λήψη όλων των email στο παρασκήνιο»); 2026-12-10 04:25 (Z35: `APP_EXTRA_HOSTS`, the other names of the server; `AUTH_REMEMBER_DAYS`); 2026-12-10 03:19 (Z33: `TRUSTED_PROXIES` read in `config/trustedproxy.php`, so the value in `.env` applies); 2026-12-09 12:11 (R7i: `imapTimeout`, «Χρόνος αναμονής του διακομιστή email», 30 / 60 / 120 s, was `IMAP_TIMEOUT`); 2026-12-09 12:40 (Z26: the working hours, `workDays`, `workStart`, `workEnd`, in a fourth part of «Αντίγραφα ασφαλείας»; no scheduled job starts in them); 2026-12-08 10:58 (R7e: the section «Αρχείο παλαιών ετών (ΑΡΙΑΔΝΗ)» and `ariadneUrl` in the owner's words); 2026-12-08 09:43 (AR05: `ariadneSearch`, «Αναζήτηση και στην ΑΡΙΑΔΝΗ», next to `ariadneUrl`; `ARIADNE_INTERNAL_URL` in `.env`); 2026-12-07 17:35 (AR01b: `ariadneUrl` also on *Παλαιά έτη*; the detach's limits are constants, not settings; AR01c: section «Αρχείο παλαιών ετών (ΑΡΙΑΔΝΗ)», `ariadneUrl`; `yearInUse` never a locked or detached year; R7d: the section «Αντίγραφα ασφαλείας» in three parts under a line, the daily part with the reference-only note; R7c: `inboxFolder`, the accounts `sch` / `gmail` removed; Z20: `fullBackupEncrypt`, R6u; R6v: `restoreTest`, `restoreTestTime`, the monthly test restore; R6z: English names in the backups' folders and files, older ones renamed once; R6r: `fullBackup`, `fullBackupTime`, `fullKeep*`, `yearArchive`, `fullBackupSince`; R6q: `dailyBackupDatabase` removed, the folder and the e-mails serve the full backups too; R1z: `allowWriterUpdateProtocolTimeUnit`, the edit time limit in minutes, hours or days; R6p: section «Αντίγραφα ασφαλείας», `dailyBackup*`, `OFFSITE_BACKUP_DIR`; A13: `gapCheckMonths` + `gapCheckUnit`, the period of every check; Z17a, stamped by the Z18 audit: `LOGIN_MAX_PER_USER`, `LOGIN_MAX_PER_IP`, `LOGIN_LIMIT_MINUTES`; `TRUSTED_PROXIES` without `*`; S06: `twoFactor` in its own section «Ασφάλεια σύνδεσης»; HD01: `inboxSeasonal`; R6o: the title row and the menu stay while a section scrolls; R1v: allowEmptyProtocol removed; R6n: three pages of the user menu are sections; R1u: allowEmptyProtocol only for saved protocols; FS04: rules in folderSuggestMode; W01: `showLogo`; FS02: Προτεινόμενος φάκελος; X01: `AUDIT_KEEP_DAYS`; R6m). Feature guide for `/settings`, and the source for the future administrator and end-user
manual (Z04). Each entry says what the setting really does in the code, its allowed values, what an empty value means,
who it affects, its limits and the settings it works with. **Keep it true:** whoever changes a setting's behaviour or
text updates this file in the same PR (CLAUDE.md).

Roles: **Διαχειριστής** (administrator), **Αναθέτων** (assigner), **Συγγραφέας** (writer), **Αναγνώστης** (reader).

## How the page works
- Only administrators open `/settings` (others are sent to the start page). Menu of sections on the left, one section on
  the right; **Αποθήκευση** saves only the section shown (`App\Livewire\SettingsPage`).
- Everything shown comes from one list, `App\Support\SettingsCatalog` (label, line under the field, ⓘ text, type,
  rules). Only those keys are ever saved, each checked first; a wrong value is shown in red at its field and **nothing**
  of that section is saved.
- Values live in the `configs` table (key → value). A switch is stored `1` / `0`; empty and `0` both mean off. Spaces at
  the ends of a value are removed.
- Changes take effect at once (the code reads the table every time; nothing is cached), unless an entry says otherwise.
- `?setting=<key>` in the address opens that setting's section (used by links and tests).
- R6n (owner, 2026-12-02): some sections are pages of their own (`SettingsCatalog::PAGES`, each a Livewire component that
  checks the role itself): *Λογότυπο και banner* (after *Υπηρεσία/Οργανισμός*, no settings; [BRANDING.md](BRANDING.md)),
  *Έντυπη σφραγίδα* (after *Συνημμένα*, no settings; the stamp designer) and, under its three settings, the page of
  *Προτεινόμενος φάκελος* (state, learning, rules; [FOLDER-SUGGESTIONS.md](FOLDER-SUGGESTIONS.md)). They were in the
  user menu; `/branding`, `/stamp` and `/folder-suggestions` redirect to `/settings?section=…`.
- R6o (owner, 2026-12-02): on wide screens the title row (`.settings-title`: *Ρυθμίσεις*, ⚙) is sticky under the top bar
  and the menu (`.settings-nav`) sticky under it (`resources/modern/app.scss`, `--settings-title-height`); a long section
  (the stamp) scrolls beneath the title row. A taller title row needs that variable changed with it.

## Υπηρεσία/Οργανισμός

### Όνομα υπηρεσίας / σχολείου — `ipiresiasName`
- **Values:** text, required, up to 255 characters. Fresh installation: «Όνομα Σχολείου».
- **Does:** shown under the application's name in the top bar (also on the login page), in the head and foot of
  printouts, in the Excel file's head and its file name, on registration receipts, in assignment e-mails, and in the
  stamp on files, where the stamp design has the «υπηρεσία» field (the default design has it; the stamp itself
  follows *Ηλεκτρονική-έντυπη σφραγίδα*).
- **Who:** everyone sees it, from the next page, printout or e-mail on.

### Χρώμα της πάνω μπάρας στις οθόνες της εφαρμογής — `titleColor`
- **Values:** `#` and 3–8 hex digits (`#1f4e79`), or a colour name of 3–20 English letters (`teal`). Empty: the
  application's blue.
- **Does:** colours the top bar of every page of the new layout, for everyone. Not the login page.
- **Limits:** a name the browser does not know (e.g. `abcd`) passes the check but shows the default blue.

### Λογότυπο και banner της υπηρεσίας — `showLogo`
- **Values:** on / off. Never stored (fresh installation, and every existing installation until an administrator
  saves it off): **on** (W01, owner 2026-12-01: optional, on by default). `SettingsCatalog` gives it `'default' => '1'`
  so the page shows the switch on; `App\Support\Branding::showLogo()` reads it the same way.
- **Does:** on: the logo at the top left of every page of the new layout (before the application's name) and the
  banner above the sign-in form on the first page. Off: neither; the first page shows the application's name and
  the institution instead of the banner. The pictures themselves: [BRANDING.md](BRANDING.md).
- **Who:** everyone, from the next page on.

## Ασφάλεια σύνδεσης

### Έλεγχος δύο βημάτων (κωδικός από εφαρμογή στο κινητό) — `twoFactor`
- **Values:** on / off. Never stored = **off** (S06, owner 2026-12-03).
- **Does:** on: `TwoFactorGate` asks, after the password, for a 6-digit code from an authenticator app (TOTP) of
  every user who has set one up or for whom an administrator ticked *Έλεγχος δύο βημάτων υποχρεωτικός* on *Χρήστες*
  (`users.two_factor_required`); the user menu gets *Έλεγχος δύο βημάτων…* (set up / turn off). Off: nobody is asked,
  the menu item and `/account/two-factor` are gone (404); the keys users set up and the per-user switches are kept.
- **Limits:** a computer can be remembered for 5 days (`TwoFactor::TRUST_DAYS`); wrong codes wait as wrong passwords
  do; the keys are encrypted with `APP_KEY` (a new key: `users:reset-2fa --all`).
- Details: [USERS-AND-ACCESS.md](USERS-AND-ACCESS.md) («How a request is guarded»).

## Πρωτόκολλο → Αρίθμηση και έλεγχοι

### Ενεργό έτος πρωτοκόλλησης — `yearInUse`
- **Values:** empty or a 4-digit year. Fresh installation: the current year.
- **With a year:** every new protocol gets this year and the next number of this year (its highest number + 1; a year
  with no protocols starts at 1). In January write the new year. R5zo (owner, 2026-12-17): while it holds a past year,
  the new protocol's form says so as it opens, to everyone (`#year-behind`; red with *Έλεγχοι-περιορισμοί* on, as the
  save is refused, amber otherwise; the administrator gets a link to `/settings?setting=yearInUse`). The app never
  changes it by itself (owner: an empty value follows the calendar year).
- **Empty:** the year is the current calendar year, and the number is the last-created protocol's number + 1: the
  numbering **never** starts again from 1, also not in a new year.
- **With *Έλεγχοι-περιορισμοί καταχώρισης* on:** if the year here is not the current calendar year, **no new protocol
  is saved**, from the form or the Inbox, until it is corrected (or emptied).
- **Who chooses another year:** only an administrator, and only with *Έλεγχοι-περιορισμοί* off, can type another year
  and number in the form. For everyone else, and always for e-mails registered from the Inbox, the year is this one.
- **Also used by:** the default year of *Αναζήτηση* and *Εκτύπωση*; a protocol restored from the trash whose number is
  taken meanwhile (it gets this year, the next free number and today's date); the «Του ενεργού έτους» choice when
  folder rules are applied to existing protocols; the «Καταχώριση με αριθμό N» button on the list's gaps (only on gaps
  of this year).
- **Existing data:** changing it changes nothing already saved.

- **AR01c:** a year locked or detached to ΑΡΙΑΔΝΗ is refused here («Το έτος 2019 είναι κλειδωμένο ή έχει αποσπαστεί …»).
### ▢ Αρχή αρίθμησης και κενοί αριθμοί (frame of the next two)
The two work together: the gap check starts at the larger of *Αριθμός πρωτοκόλλου για ξεκίνημα* (current year only)
and the first number of the last *N* months, and runs to the year's last number.

### Αριθμός πρωτοκόλλου για ξεκίνημα — `firstProtocolNum`
- **Values:** empty or a whole number ≥ 0; empty or 0 = 1. Fresh installation: 0.
- **Use 1 — the very first number:** only when the database has **no protocol at all, of any year**. A new year with
  older years present starts at 1, not at this number.
- **Use 2 — the gap check:** in the current **calendar** year, numbers below it are never reported as missing (e.g.
  when this year's numbering continues from another book). If it is at or above the year's last number, that year is
  not checked at all.
- The list's gap notice says «έλεγχος από τον αριθμό X» when X > 1.

### Έλεγχος κενών αριθμών και ασυνεχειών για το τελευταίο διάστημα — `gapCheckMonths` + `gapCheckUnit`
- **Values:** a number and, beside it, its unit (`gapCheckUnit`: ημέρες / εβδομάδες / μήνες, stored `days` / `weeks` /
  `months`); at most 730 days, 104 weeks or 24 months. Empty number = 6 months, whatever the unit; no unit saved = months (what the setting
  meant before A13, owner 2026-12-03). The number keeps the old key, which the old version reads as months: the way
  back (`legacy:export`) writes a period in days or weeks as whole months, rounded up.
- **Does (A13):** the period of every check, ending today: the missing numbers below, the list's *Έλεγχοι: N ευρήματα
  …* line (was always 30 days) and the period *Έλεγχοι* opens with (and its quick button, e.g. *6 μήνες*).
- **Missing numbers:** each year touched by the period is checked separately (a year with fewer than two protocols is
  skipped), from the first number dated inside the window (or *Αριθμός για ξεκίνημα*, if larger) to the year's highest
  number. Missing numbers appear on the *Λίστα* as a yellow «Κενά στην αρίθμηση» notice and as green «ΚΕΝΟ» rows.
- **Who:** administrators and assigners see the missing numbers (writers not, A11); the *Έλεγχοι* line also writers.
- **Limits:** the green rows show only with the «Όλα» view, sorted by number; otherwise the notice asks for «Όλα».
  Recomputed on every refresh of the list.

## Πρωτόκολλο → Λίστες και αναζήτηση

### Αυτόματη ανανέωση της λίστας πρωτοκόλλων ανά Ν λεπτά — `minutesRefreshInterval`
- **Values:** required, 0–1440; decimals with a dot (`0.5` = every 30 seconds; `0,5` is refused). 0 = off.
  Fresh installation: 5.
- **Does:** the protocol list (rows and gap notice) reloads itself, for everyone. Nothing else on the page reloads.

### Αριθμός πρωτοκόλλων που εμφανίζονται ανά σελίδα — `showRowsInPage`
- **Values:** required, 5–1000. Fresh installation: 25.
- **Does:** rows per page of the protocol list only (not search, not the Inbox). A page past the end shows the last.

### Αριθμός αποτελεσμάτων αναζήτησης ανά σελίδα — `maxRowsInFindPage`
- **Values:** empty or 1–100000; empty = 30.
- **Does:** page size of *Σύνθετη αναζήτηση* and of the search box's results. Not a limit: every result is reachable,
  in pages. Which protocols a user may see is decided by *Περιορισμός λίστας*.

## Πρωτόκολλο → Καταχώριση

### Έλεγχοι-περιορισμοί καταχώρισης — `protocolValidate`
- **Values:** on / off. Fresh installation: on.
- **Always checked (on or off):** valid dates, field lengths, a protocol date, a year 1000–9999, a number ≥ 1.
- **On — every save, new or edited, from the form or the Inbox:**
  - *Θέμα* is required (a new protocol needs it even with the checks off, R1u).
  - Incoming: if any of number / date / place / issuing authority is filled, date, place and authority are required,
    and so is the recipient (for an e-mail the place is not required).
  - Outgoing: date and «σε ποιον» go together, also when the summary is filled.
  - With an assignment for Διεκπεραίωση and any outgoing field filled, the done date is required.
  - A new protocol's year must be the current calendar year (see *Ενεργό έτος*).
  - Administrators cannot choose number or year, nor delete from the form, nor use the gap button; the date only
    with *Δικαίωμα τροποποίησης ημερομηνίας*.
- **Off:** none of the above. An administrator types number, year and date, deletes from the form, and registers a
  missing number from the list's «ΚΕΝΟ» rows.

### ~~Επιτρέπεται πρωτόκολλο χωρίς θέμα — `allowEmptyProtocol`~~ (removed, R1v)
- Removed by the owner (2026-12-02); the migration `2026_12_02_000001_remove_allow_empty_protocol` deletes its row.
  A **new** protocol always needs a subject (R1u; a number is reserved with the subject «ΕΛΕΥΘΕΡΟ»). A protocol saved
  earlier without one must get a subject at its next save while *Έλεγχοι-περιορισμοί* are on (as with the setting off,
  its default); with them off it saves as before.
- **Related rule (unchanged):** a protocol without a subject can be completed by every writer and assigner who can see it.

### Σχετικοί αριθμοί και στα δύο πρωτόκολλα — `saveCycleSxetiko`
- **Values:** on / off. Fresh installation: off.
- **On save** (new or edited protocol): each number written in *Σχετικοί* as `N/YYYY` and **separated by commas**, that
  exists, gets this protocol's number **and the other numbers of this protocol's Σχετικοί**. Not written where the
  other protocol's field would pass 255 characters. It also writes into protocols the user cannot see or edit, and
  moves their «last change» time (which restarts their edit time limit).
- **For older protocols:** while it is saved on, the section shows «Εφαρμογή και στα υπάρχοντα πρωτόκολλα…»: it first
  says how many protocols would change, then adds only the **back-link** (each protocol named by A gets A's number;
  numbers separated by commas, spaces or `;`), as many as fit, keeps their «last change» time, sends no e-mail.
  Administrators only. Details: [RELATED-NUMBERS.md](RELATED-NUMBERS.md).

### ▢ Προτάσεις κατά την πληκτρολόγηση (frame of the next two; R6m, on the page since 2026-11-27)
While typing in *Τόπος έκδοσης*, *Αρχή έκδοσης*, *Παραλήπτης* and *Απευθύνεται σε* (protocol form, Inbox, *Σύνθετη
αναζήτηση*), each field offers the values written most often in the latest protocols the user may see (with
*Περιορισμός λίστας* on, only their own and assigned ones), in alphabetical order. The list is made when the page opens.

### Προτάσεις: από πόσα πρόσφατα πρωτόκολλα — `rowsToSearchGiaSimplirosi`
- **Values:** empty or 1–50000; empty = 1000.
- **Does:** the suggestions come from the latest *N* protocols (by entry). More gives more (and older) values but a
  slower page.

### Προτάσεις: πόσες τιμές ανά πεδίο — `rowsToShowGiaSimplirosi`
- **Values:** empty or 1–1000; empty = 50.
- **Does:** each field offers its *N* most used values. (Before R6m the code raised any value below 50 to 50, so the
  old stored 10 showed 50: hence the default 50.)

## Πρωτόκολλο → Προτεινόμενος φάκελος

FS02 (owner, 2026-11-30). How the suggestion works, and the page under these settings (R6n; was *Φάκελοι → Προτεινόμενος φάκελος*) where an
administrator runs the learning: [FOLDER-SUGGESTIONS.md](FOLDER-SUGGESTIONS.md).

### Προτεινόμενος φάκελος κατά την καταχώριση — `folderSuggestMode`
- **Values:** empty (*Ανενεργό*, fresh installation), `rules` (*Μόνο από κανόνες*), `learn` (*Από κανόνες και από
  εκμάθηση*).
- **Does:** a folder is suggested under *Φάκελος* in the inbox and the new protocol form (FS03): with `rules`, only
  from the administrator's rules (*Προτεινόμενος φάκελος → Κανόνες*, FS04); with `learn`, from the rules first, then
  from what was learned from the protocols. Learning itself runs only from the page under these settings or
  `php artisan folders:learn`, whatever this says.
- **Who:** everyone who registers, from the next page on.

### Ελάχιστη βεβαιότητα της εκμάθησης (%) — `folderSuggestMinConfidence`
- **Values:** empty or 0–100; empty = 70.
- **Does:** a learned suggestion is shown only when the model gives it at least this probability. Higher: fewer
  suggestions, more often right. The percentage is never shown to users (owner, 2026-11-30: the model is over-confident).

### Εκμάθηση σε κάθε καταχώριση — `folderSuggestLearnOnSave`
- **Values:** switch, off by default (owner, 2026-11-30).
- **Does:** on, and with `folderSuggestMode` = `learn` and a learning run done, every **new** protocol with a folder
  adds its words to the stored model when it is saved (a few milliseconds; a failure is only logged, the save stands).
  Edits, folder changes and deletions are not followed: the next *Εκμάθηση τώρα* replaces everything.

## Πρωτόκολλο → Ονομασίες αποστολέων
A page of its own, no settings (FR03): [SENDER-NAMES.md](SENDER-NAMES.md).

## Πρωτόκολλο → Δικαιώματα

### Δικαιώματα τροποποίησης πρωτοκόλλων — `allowWriterUpdateProtocol`
- **Values:** 0 Κανένας · 1 Μόνο όποιος το καταχώρισε · 2 Όλοι οι Συγγραφείς και Αναθέτοντες (required). Fresh
  installation: 1.
- **Does:** whether writers and assigners may change an **existing** protocol: 0 none; 1 only the protocols they
  registered themselves (assigners too); 2 all they can see. Administrators always may; readers never.
- **Exceptions (whatever the value):** a protocol without a subject is open to every writer and assigner; a user
  assigned for Διεκπεραίωση (not Ενημέρωση) may fill *Εξερχόμενο* and the done date until the done date is set
  (an assigned reader only the done date).
- Checked when saving, so a change applies at once to every protocol. With *Περιορισμός λίστας*, «all» means all
  they can see.

### Χρονικό όριο που επιτρέπεται η τροποποίηση πρωτοκόλλου — `allowWriterUpdateProtocolTimeInMinutes` + `allowWriterUpdateProtocolTimeUnit`
- **Values:** a number and, beside it, its unit (`allowWriterUpdateProtocolTimeUnit`: λεπτά / ώρες / ημέρες, stored
  `minutes` / `hours` / `days`; R1z, owner 2026-12-04, as the checks' period of A13); at most a year: 525600 minutes,
  8760 hours or 365 days (`EditTimeLimit::MAX`, refused on saving with «Έως 365 ημέρες.»). Empty or 0 = no limit,
  whatever the unit. No unit saved = minutes, so an installation from before R1z keeps its limit. Fresh installation:
  10 minutes. The number keeps its old key: the way back (`LegacyExporter`) turns hours or days into minutes and the
  unit into `minutes`. Read through `App\Services\Protocols\EditTimeLimit::minutes()`.
- **Does:** for writers and assigners who may change the protocol at all; not for administrators. Counted from the
  protocol's creation **and** from its last change:
  - both older than *N* minutes → everything locked;
  - created earlier but changed within *N* minutes → with both incoming and outgoing data, only *Εξερχόμενο* and the
    done date stay open; with outgoing data only, *Εισερχόμενο* is locked; otherwise all stays open.
- The form shows the time left. A protocol without a subject stays open; an assigned handler keeps *Εξερχόμενο* and
  the done date until the done date is set.
- Any change to the protocol restarts the count, also the automatic one of *Σχετικοί αριθμοί*.

### Δικαίωμα τροποποίησης ημερομηνίας πρωτοκόλλων — `allowWriterChangeDate`
- **Values:** on / off. Fresh installation: off.
- **On:** writers, assigners and administrators set the protocol date (if they may save the protocol at all).
  Readers never.
- **Off:** a new protocol gets today's date; an existing one keeps its own. «Αντιγραφή ως νέο» keeps the source's date
  only with the right.
- Administrators also set it whenever *Έλεγχοι-περιορισμοί* are off. Registering from the Inbox always uses today.

### Περιορισμός λίστας — `limitProtocolAccessList`
- **Values:** on / off. Fresh installation: off.
- **On:** writers and readers see only protocols they registered or that are assigned to them (Διεκπεραίωση or
  Ενημέρωση): in the list, search, field suggestions, «similar protocols» hints, go-to-number, and by direct address
  or file link. The *Εκτύπωση* menu is hidden and its addresses refused. In the Inbox, the files of an e-mail already
  registered in a protocol they cannot see are hidden.
- Administrators and assigners see everything. Applies at once.

### Ελεύθερη επιλογή χρόνου διατήρησης — `allowUserChangeKeepSelect`
- **Values:** on / off. Fresh installation: on.
- **Does:** retention (*Διατήρηση*) is kept **per file**, set when a file or ΑΔΑ is added (form or Inbox), and gives
  the file's expiry date (protocol date + years) used by *Εκκαθάριση αρχείου*.
  - On: the folder (Φ) suggests it; whoever adds the file may change it.
  - Off: the field is locked and the server always uses the folder's retention, whatever is sent.
- Each folder's retention is set in *Φάκελοι και διατήρηση*. Files already added keep theirs.

## Αρχεία → Συνημμένα

### Ηλεκτρονική-έντυπη σφραγίδα στα συνημμένα (αρχική επιλογή) — `putStamp`
- **Values:** on / off. Fresh installation: off.
- **Does:** the default of «Με σφραγίδα» for users who never chose; each user's own choice (in *Συνημμένα* or the
  preview) always wins. So a change applies at once to every file, for those users.
- The stamp is a drawing (not a digital signature) added to a **copy** when a file is viewed, downloaded or printed;
  the stored file never changes. Formats: PDF, docx, odt, JPG, PNG (not encrypted PDFs, not pictures over 30 MP).
  Only protocol attachments. Files that already carry an old stamp inside are not stamped again.
- Design: *Σφραγίδα* page (administrators). Place and see-through per file: in the preview.

### Διεύθυνση Διαύγειας — `diavgeiaUrl`
- **Values:** empty or an `http(s)` address, up to 255 characters. Fresh installation:
  `http://static.diavgeia.gov.gr/doc/`.
- **Does:** an ΑΔΑ becomes a link to this address + the ΑΔΑ, in the *Λίστα* and the protocol form (search results and
  the trash show it as plain text). Empty: no link. End it with `/`.

### Τα συνημμένα αρχεία EML ή HTML να εμφανίζονται πρώτα στη λίστα πρωτοκόλλων — `emailFileFirst`
- **Values:** on / off. Fresh installation: off.
- **Does:** only in the *Λίστα*: the e-mail's own file (recognised by its name `email_YYYYMMDD_HHMMSS.eml|html`) is
  shown first (on) or after the other files (off; first if it is the only one). Either way it is shown as
  «dd/mm/yyyy · hh:mm:ss». Everyone.

### Μορφή αποθήκευσης των αρχείων email — `saveEmailAs`
- **Values:** σελίδα html (stored empty) · αρχείο e-mail eml (`eml`). Fresh installation: eml.
- **Does:** when an e-mail is registered from the Inbox, the e-mail itself is kept with the protocol as
  `email_<date>_<time>.eml` (the message exactly as received) or `.html` (a page with its text). Never stamped.
  Applies to new registrations only.

## Αρχεία → Κάδος

### Αυτόματη εκκαθάριση του κάδου μετά από Ν ημέρες — `trashRetentionDays`
- **Values:** empty or 0–3650; empty = 30; 0 = never automatically.
- **Does:** deleted attachments and deleted protocols wait in *Διαχείριση → Κάδος* (restorable) and are deleted for
  good *N* days after deletion. Checked once a day: at midnight by the `scheduler` container (R6p), and at the first
  use of the application that day. Items in the trash before the upgrade count from the upgrade day. A change applies to
  everything already in the trash.

## Αρχεία → Αντίγραφα ασφαλείας

R6p (owner, 2026-12-03); R6q (owner, 2026-12-04): the folder and the e-mail setting serve the full backups too.
How it works: [BACKUPS.md](BACKUPS.md).

R7d (owner, 2026-12-07): the section is drawn in three parts, each under a line (a setting's `part`, the group's
`parts` in `SettingsCatalog`): *Έντυπα ημερήσια αντίγραφα* (`dailyBackup`, `dailyBackupTime`, `dailyBackupKeepDays`) with
the backups page's yellow note «Μόνο για αναφορά και εκτύπωση…» (`partials/daily-backup-reference-only.blade.php`,
`#part-daily-notice`), *Πλήρη αντίγραφα* (`fullBackup` … `restoreTestTime`), *Και για τα δύο* (`dailyBackupDir`,
`dailyBackupNotify`).

### Ημερήσιο αντίγραφο ασφαλείας — `dailyBackup`
- **Values:** on / off. Fresh installation: off.
- **Does:** every day a `.zip` with the protocols registered, changed or deleted since the previous one (CSV of every
  field) and their files. Turning it on writes `dailyBackupSince` (not audited): the first backup is the first time
  after that. *Αντίγραφο τώρα* on the page works also while it is off.

### Ώρα του ημερήσιου αντιγράφου — `dailyBackupTime`
- **Values:** 12:00 – 23:30, every half hour. Fresh installation: 20:00.
- **Does:** when the day's backup is made; later changes go into the next day's. A server off at that time makes it
  when it is on again (one archive per missed day), outside the working hours (`workDays`; Z26).

### Φάκελος για τα αντίγραφα — `dailyBackupDir`
- **Values:** empty or an absolute path as the server sees it; checked on save (created if missing, a test file
  written). Not a Windows path, not under `public/` or the attachments' folders. Fresh installation: empty =
  `storage/app/arxeio/backups/daily`.
- **Does:** where the archives go; the full backups in its subfolder `full-backups` (empty: `storage/app/arxeio/backups/full-backups`).
  In Docker, `/mnt/offsite` = `OFFSITE_BACKUP_DIR` of `.env`. If it is unavailable at backup time, a daily archive goes
  to the default folder and the administrators are told; a full backup fails and is told (no second copy of every file
  on the same disk). Changed later: the next full backup copies every file into the new folder; the old one stays.
- **Removed (R6q):** `dailyBackupDatabase` («Μαζί και ολόκληρη η βάση δεδομένων»): the full backup holds the database;
  its row is deleted by the migration `2026_12_04_000001`.

### Διατήρηση των ημερήσιων αντιγράφων για Ν ημέρες — `dailyBackupKeepDays`
- **Values:** empty or 0–3650; empty = 90; 0 = for ever.
- **Does:** older archives are deleted (where they were written) after each backup; their rows stay in the list.

### Προγραμματισμένο πλήρες αντίγραφο — `fullBackup`
- **Values:** on / off. Fresh installation: off. R6r (owner, 2026-12-04).
- **Does:** every day a full backup (database + every file) made by the scheduler, kept by the tiers below. Turning it
  on writes `fullBackupSince` (not audited): no backup counts as missed before it. Manual backups are never removed by
  the tiers.

### Ώρα του πλήρους αντιγράφου — `fullBackupTime`
- **Values:** 12:00 – 23:30, every half hour. Fresh installation: 21:00 (owner: an hour after the daily one).
- **Does:** when it is asked for; a server off then makes one when it is on again, outside the working hours
  (`workDays`), unless the next scheduled one comes within `CATCH_UP_SKIP_HOURS` (12) at a time outside the working hours: then that
  one covers it (Z26; Z48: a next one held by the working hours covers nothing).

### Διατήρηση: ημερήσια / εβδομαδιαία / μηνιαία / ετήσια πλήρη αντίγραφα — `fullKeepDaily`, `fullKeepWeekly`, `fullKeepMonthly`, `fullKeepYearly`
- **Values:** empty or a number (1–365 / 520 / 240 / 100). Empty: 7 days, 4 weeks, 12 months, every year for ever
  (owner, 2026-12-04).
- **Does:** the newest scheduled backup of each of the last N periods that have one is kept; one no tier keeps is
  deleted after the next scheduled backup (then the files no backup needs).

### Αρχείο κάθε έτους που κλείνει — `yearArchive`
- **Values:** on / off. Fresh installation: off.
- **Does:** once a protocol year is closed (the year in use, `yearInUse` or the calendar year, is past it), one
  self-contained `year-<year>.zip` (that year's files, the database, a manifest) in `full-backups/yearly`, made after the next
  good scheduled full backup; made once, never removed by itself. Needs `fullBackup`.

### Κρυπτογράφηση των πλήρων αντιγράφων — `fullBackupEncrypt`
- **Values:** on / off. Fresh installation: off (owner, 2026-12-04: optional). Turned **on** only with a usable key in
  `.env` (`BACKUP_KEY`, 44 characters, made by `./ops.sh backup-key`); otherwise the save is refused with the reason.
  Its help shows the key's fingerprint, or what is missing.
- **Does:** new full backups and year archives are written encrypted (the database, the manifest, every stored file
  under a keyed name, `year-<y>.zip.enc`); everything that reads them uses the key (R6u, [BACKUPS.md](BACKUPS.md#how-it-works-encryption-r6u)).
  On with the key gone later: the backups fail and say why (never written unencrypted). Backups made before stay as
  they are. The daily zips are never encrypted. Without the key nobody can read encrypted backups.

### Μηνιαία δοκιμαστική επαναφορά — `restoreTest`
- **Values:** on / off. Fresh installation: off. Turning it on writes `restoreTestSince` (a Sunday before is not
  counted as missed).
- **Does:** on the first Sunday of each month at `restoreTestTime`, the newest good full backup is loaded into a
  scratch database (`<DB_DATABASE>_restore_test`), never the live one, and checked: every file and the database
  re-hashed, the counts (protocols, per year, attachments, users) compared with the manifest, `migrate` run on it,
  every attachment's file looked for in the backup; then the scratch database is dropped. The administrators get an
  e-mail 3 days before (`restoreTestNoticeFor` records it); a missed Sunday runs as soon as the server is on again
  outside the working hours (Z47; before: at the same time on a later day). The result: a row on the backups page, an e-mail, a banner when it failed, a row in the report (R6v).
  The database user needs the right to create that database: `./ops.sh restore-test` gives it once.

### Ώρα της δοκιμαστικής επαναφοράς — `restoreTestTime`
- **Values:** the half hours, as `dailyBackupTime`. Default 23:00 (after the scheduled full backup at 21:00, so that
  one is tested). If a backup still runs then, the test waits for it.

### Ειδοποίηση των Διαχειριστών με e-mail — `dailyBackupNotify`
- **Values:** «Για κάθε αντίγραφο» (`all`, default) / «Μόνο για σφάλματα» (`errors`).
- **Does:** for the daily and the full backups and the year archives: one e-mail per run to every active administrator (`intra-mail` mailer) whose preference `backupMail` is not
  `off` (owner, 2026-12-03: each chooses under ⚙ of the backups page, on by default), and to `BACKUP_NOTIFY_EMAILS`;
  failures always, and also as a banner in the app.

## Αρχεία → Αρχείο παλαιών ετών (ΑΡΙΑΔΝΗ)

AR01c (owner, 2026-12-07); AR05 added the switch (owner, 2026-12-08); R7e: the description and `ariadneUrl`'s texts are
the owner's (planner, 2026-12-08): the address is where ΘΗΣΕΑΣ opens the detached years (which years they are it
knows from its own record, address or not). Both kept as they are across a restore
(`FullRestores::KEPT_SETTINGS` keeps every key starting with `ariadne`).

### Διεύθυνση της ΑΡΙΑΔΝΗΣ — `ariadneUrl`
- **Values:** empty or an `http(s)` address, up to 255 characters (`javascript:` and relative addresses are refused),
  e.g. `http://192.168.1.10:8088`.
- **Does:** where ΑΡΙΑΔΝΗ, the archive of old years, answers. A number of a year detached to ΑΡΙΑΔΝΗ (the link
  `/protocol/5/2019`, a related number `5/2019`, the search `αρ:5/2019`) shows «Άνοιγμα στην ΑΡΙΑΔΝΗ» to
  `<address>/2019/protocol/5`, for every role (ΑΡΙΑΔΝΗ has no sign-in); the backups page links to it. Empty: the page
  only says the year is in the archive. AR01b: *Παλαιά έτη (ΑΡΙΑΔΝΗ)* links each locked or detached year there and
  the lock's confirmation «Η ΑΡΙΑΔΝΗ δείχνει το έτος» opens `<address>/2019` (and `<address>/status`, its copy check).
  See [ARCHIVE.md](ARCHIVE.md). AR05: also the address the button «Αναζήτηση στην ΑΡΙΑΔΝΗ» opens, and the address the
  server asks for the counts unless `ARIADNE_INTERNAL_URL` is set (below, *Values in `.env`*).

### Αναζήτηση και στην ΑΡΙΑΔΝΗ — `ariadneSearch`
- **Values:** on / off (`bool`); **off** by default (`'0'`; anything but `'1'` is off).
- **Does (AR05):** the search results (`/search` and `/find`) also show «Στο αρχείο ΑΡΙΑΔΝΗ (παλαιά έτη) βρέθηκαν
  [επίσης] N πρωτόκολλα (2015: 12).» with the button «Αναζήτηση στην ΑΡΙΑΔΝΗ» (the same search there, in a new tab,
  only the detached years), for every user, limited users too, and only when ΑΡΙΑΔΝΗ finds something. The server asks
  ΑΡΙΑΔΝΗ only how many protocols it finds per year, after the results are shown, and waits at most a second; ΑΡΙΑΔΝΗ
  down or slow means no box (and no call for a minute). Needs `ariadneUrl` and at least one detached year; searches
  ΑΡΙΑΔΝΗ cannot run (assignment, «καταχωρίστηκε από», pending, a protocol number or range, incoming / outgoing dates,
  empty fields, attachment name, a year still in the application, a folder that is not exactly one code, a word whose
  last part is one character) show no box. The help (`more`) says the count can differ a little (ΑΡΙΑΔΝΗ finds words
  from their start). See [SEARCH-AND-LIST.md](SEARCH-AND-LIST.md#the-box-of-αριαδνη-ar05).

The detach's limits are **constants, not settings** (AR01b, `App\Services\Archive\YearDetach`): the lock needs a checked
full backup of the last **24 hours**, the removal waits **24 hours** after the lock, a scheduler run works at most
**11 hours**; the current year and the three before it are never detached.

## E-mail → Λογαριασμός εισερχομένων

### Λογαριασμός εισερχομένων — `defaultImapEmail`
- **Values:** empty or one of the accounts defined in `.env` (`IMAP_HOST`, `IMAP_USERNAME`, `IMAP_PASSWORD` …; a test
  account only with `TEST_IMAP_HOST`). Fresh installation: `default`.
- **Does:** the mail account the *Εισερχόμενα* open and their count badge in the menu counts (its folder:
  `inboxFolder`). **Empty: no Inbox for anyone, administrators included.**
- R7c: the old accounts `sch` / `gmail` (server and password typed into the old `config/imap.php`) are gone; a stored
  `sch` / `gmail` became `default` (migration `2026_12_05_000005`, the old name kept in the unshown row
  `legacyImapAccount`, which `legacy:export` writes back).

### Φάκελος εισερχομένων — `inboxFolder`
- **Values:** empty (= `INBOX`, the default) or a folder of the account as the mail server lists it (IMAP path,
  modified UTF-7 for Greek names; shown decoded). Kind `mailfolder`: the select's options are read from the server
  when the section is drawn (`SettingsPage::loadMailFolders()`, `MailFolders::choices()`, cached 10 minutes; *Ανανέωση
  λίστας* reads again); the page itself never waits for the server.
- **Does (R7c, owner, 2026-12-05):** the folder every user's *Εισερχόμενα* read, and the badge counts
  (`MailFolders::source()`); its name is shown on the page to everyone (*Φάκελος: …*). Not offered and refused on
  save: INBOX itself (the empty value), `\Noselect` folders, the folders e-mails move to (`IMAP_FOLDER_REGISTERED`,
  `IMAP_FOLDER_READ`, in either spelling), sent / drafts / trash / junk (by attribute or name). A changed folder (or
  account) is checked against the server on save (unreachable: refused, nothing saved); an unchanged one never asks
  the server. Saving a new one forgets the badge's count.
- A folder later gone from the server: the inbox says so to everyone (`MailboxFailure::FOLDER`), shows no e-mails,
  never opens INBOX instead and never creates it.
- Needs *Λογαριασμός εισερχομένων*.

### Χρήστες με δικαίωμα καταχώρισης email — `allowedEmailUsers`
- **Values:** empty or usernames separated by spaces, commas or `;`; whole names, case does not matter; up to 2000
  characters.
- **Does:** empty = every administrator, assigner and writer has the Inbox. With names, only they, **and always every
  administrator** (owner, 2026-11-27: an administrator never needs to be listed). Readers never, listed or not.
- Needs *Λογαριασμός εισερχομένων*.

## E-mail → Εισερχόμενα

### Να εμφανίζονται email των τελευταίων N ημερών — `daysToCheckEmailBack`
- **Values:** empty or 1–3650; empty = only today's. Fresh installation: 7.
- **Does:** the Inbox and its count badge show the e-mails received from the start of the day *N* days ago. Older ones
  stay in the mailbox, only hidden. Registered e-mails and those marked «Αναγνωσμένο» leave the Inbox anyway.

### Αριθμός emails που να εμφανίζονται ανά σελίδα — `emailNumFetch`
- **Values:** empty or 1–200; empty = 1. Fresh installation: 5. Fewer load faster (suggested 5–10).

### Ταξινόμηση email στα Εισερχόμενα — `emailFetchOrderDesc`
- **Values:** Νεότερα πρώτα (1) · Παλαιότερα πρώτα (0); required. Fresh installation: 0.
- **Does:** only the **starting** order. Each user switches their own with ↑/↓ in the Inbox and keeps it; changing the
  setting no longer affects a user who has switched.

### Διακόσμηση των email (αρχική επιλογή) στη σελίδα των Εισερχομένων — `inboxEnvelope`
- **Values:** Αεροπορικός · Χάρτινος με γραμματόσημο · Λιτός · Καμία. Unset = Αεροπορικός.
- **Does:** the default look; each user's choice in their menu (on the Inbox page) wins, and can be cleared back to
  this default.

### Εποχικός στολισμός στα Εισερχόμενα και στη λίστα πρωτοκόλλων — `inboxSeasonal`
- **Values:** on / off. Never stored (fresh installation) = **on** (`UserPreferences::seasonPeriod()`).
- **Does:** in the holiday periods (`App\Support\Season`: Christmas 1/12–15/1, Orthodox Easter −15 days to Easter
  Monday, summer 1/6–30/8, Greek time) the three envelope looks get a small seasonal touch, the inbox's list and
  pane and the list of protocols a thin line (HD02), and the ⚙ of both pages a switch; each user's «Όχι» lasts until the next period (`seasonOff` in `users.preferences`). Off: nobody sees it and
  there is no switch; the users' «Όχι» stays stored, harmlessly. With «Καμία» the inbox never changes. (HD01, HD02, see [INBOX.md](INBOX.md).)

### Χρόνος αναμονής του διακομιστή email — `imapTimeout`
- **Values:** 30 · 60 · 120 (seconds); required on save. Never stored, or anything else stored = **60**
  (`MailboxFailure::timeout()`, `TIMEOUTS`, `DEFAULT_TIMEOUT`).
- **Does (R7i, owner, 2026-12-09):** the seconds the mail server is given to connect and for each reply, on every
  account (`MailboxConnector` sets it on the client before connecting): the Inbox's load, page changes and refresh,
  its actions, the count badge and the folder list of *Φάκελος εισερχομένων*. The Inbox's «slow server» message uses
  it too (a failure after ≥ 80 % of it). Was `IMAP_TIMEOUT` of `.env` (30), no longer read; the library's own
  default (30) is overridden. Each step has the full time, so a page can wait longer; nginx cuts a request at 180 s.

### Λήψη όλων των email στο παρασκήνιο — `inboxPreload`
- **Values:** on / off. Never stored = **off** (`InboxSync::enabled()`; also off without an account).
- **Does (R5zj, owner, 2026-12-12):** the scheduler's `inbox:sync` downloads every e-mail of the inbox (those of
  `daysToCheckEmailBack`), every 2 minutes in the working hours (`WorkingHours`), 15 outside them, 5 then 10 after a
  failure. The Inbox, its pages and the count badge then read what was downloaded and never ask the mail server;
  «Ανανέωση» does. Registering and «Αναγνωσμένο» still need it, unless `inboxMoveLater` is on. Off, or the scheduler stopped for half an hour: as before.
  In the part «Όταν ο διακομιστής email δεν απαντά», under a notice with what to expect
  (`partials/inbox-offline-notice`); its state below the settings (`InboxSyncStatus`). See [INBOX.md](INBOX.md).

### Καταχώριση χωρίς αναμονή του διακομιστή email — `inboxMoveLater`
- **Values:** on / off. Never stored = **off** (`InboxMoves::enabled()`).
- **Does (R5zk, owner, 2026-12-12):** registering an e-mail and «Αναγνωσμένο» do not ask the mail server. A row of
  `inbox_moves`, unique per e-mail, is saved with the protocol; the scheduler's `inbox:sync` moves the e-mail when the
  server answers (every minute; after 2, 5, then every 10 while it does not). Until then the Inbox shows it as registered,
  «Εκκρεμεί η μεταφορά του email». Turned off with e-mails waiting: those are still moved. Works without `inboxPreload`
  too, but then only for e-mails already on the page. What waits, or needs an administrator, is listed below the settings
  (`InboxSyncStatus`). See [INBOX.md](INBOX.md).

## E-mail → Ειδοποιήσεις

### Αποστολή email σε όποιον ανατίθεται πρωτόκολλο — `sendEmailOnDiekperaiosiChange`
- **Values:** on / off.
- **Does:** on every save, each user **newly** added to an assignment (Διεκπεραίωση or Ενημέρωση, also by a folder's
  automatic assignments and Inbox registrations) gets an e-mail; also the person saving, if they assign themselves.
  Each send is noted in *Παρατηρήσεις*; a user without a valid address gives a warning. Turning it on sends nothing for
  existing assignments. The form's «Ανάθεση» button always sends, whatever this setting.

### Αποστολή απόδειξης για κάθε e-mail που καταχωρίζεται — `alwaysSendReceitForEmails`
- **Values:** on / off.
- **Does:** in the Inbox, «Καταχώριση» is hidden and «Καταχώριση και απόδειξη» remains; **the server enforces it too**
  (R6m): every registration sends a receipt. The address is filled in from the e-mail's Reply-To, else its sender;
  if neither exists the user must type one. «Αναγνωσμένο» (not registering) sends nothing. The protocol form's own
  receipt is not affected.

### Αυτόματη αποστολή αργότερα, για τις αποδείξεις που δεν στάλθηκαν — `receiptRetry`
- **Values:** on / off. Never stored = **off** (`ReceiptRetries::enabled()`).
- **Does (R5zl, owner, 2026-12-12):** a receipt (only a receipt: not the assignment e-mails) that the outgoing mail server
  did not take is written in `receipt_retries` and sent by the scheduler's `receipts:retry` (every minute; after 2, 5, 10,
  then every 15 while the server is silent), for 48 hours, at most 2 a minute, 60 an hour and 300 a day; when the server refuses us (its limit, the login, two
  refusals in a row) nothing for 1, 3, then 6 hours. While the server is known to
  be silent a save does not ask it. Only what was certainly not sent is tried again, and each with a single-use permit. What waits or needs a person is listed
  below the setting (`ReceiptRetriesStatus`). Off with receipts waiting: they are still sent. See [INBOX.md](INBOX.md).

## E-mail → Επαφές και προώθηση

### Επαφές και προώθηση e-mail — `contactsMode`
- **Values:** `0` *Κλειστό* / `contacts` *Μόνο επαφές* / `forwarding` *Επαφές και προώθηση* (FR04). Never stored, or anything else = **off** (`ContactsMode::value()`).
- **Does (FR02, owner, 2026-12-22):** optional for the whole application. Off: no menu entry, button or field, and every
  route and Livewire action refuses (404). *Μόνο επαφές*: administrators have *Διαχείριση → Επαφές*; nothing is sent (an address book: to prepare the groups, or for the Thunderbirds).
  Turning it off keeps the contacts and groups. See [FORWARDING.md](FORWARDING.md).
- **`forwarding` (FR04):** *Υπεύθυνος Πρωτοκόλλου* and administrators have *Προωθήσεις* and may forward. Turned off while forwards wait, the page asks
  whether they are sent or cancelled, and saves after the answer.

### Προώθηση and Όρια αποστολής — shown only with `forwarding` (FR04)
Whole numbers; a stored value outside the range counts as the default (`ForwardLimits`). sch.gr's own limits: [FR01](reports/FR01.md).

| Key | Label | Default | Range |
|---|---|---|---|
| `forwardUndoSeconds` | *Χρόνος για «Αναίρεση» μιας προώθησης* | 60 | 30–600 |
| `forwardSentFolder` | *Φάκελος απεσταλμένων* | empty = found by its mark or name | a folder of the mailbox |
| `forwardPerMessage` | *Παραλήπτες σε κάθε μήνυμα* | 50 | see `ForwardLimits::SETTINGS` |
| `forwardPerHour` | *Παραλήπτες την ώρα* | 1000 | " |
| `forwardPerDay` | *Παραλήπτες την ημέρα* | 3000 | " |
| `forwardPerDayOther` | *Από αυτούς, σε άλλους παρόχους* | 1500 | " |
| `forwardMaxMb` | *Μέγιστο μέγεθος μηνύματος (MB)* | 28 | " |

## Not on the page

### Values in `.env` (R6m: were settings)
| `.env` | Was | Default | Does |
|---|---|---|---|
| `MYSQLDUMP_PATH` | «Διαδρομή του mysqldump» (`mysqldumpPath`) | empty = `mysqldump` / `mariadb-dump` found on the PATH (the Docker image has it) | the program *Διαχείριση → Αντίγραφα ασφαλείας* (and the daily backup with the database) runs; only those two programs are ever run |
| `PRINT_MAX_ROWS` | «Μέγιστες γραμμές εκτύπωσης και Excel» (`maxRowsInXlsExport`) | 5000 | what «Έως πόσα πρωτόκολλα» on *Εκτύπωση* starts from (R7j): changed there for one print, up to `PrintRange::CEILINGS` (a larger value here wins); the printout says when more were left out |
| `AUDIT_KEEP_DAYS` | — (new, X01) | empty = keep everything | days the audit log keeps who-did-what; older entries removed once a day ([AUDIT-LOG.md](AUDIT-LOG.md)) |
| `TRUSTED_PROXIES` | — (new, review of Z04) | empty = none | another server in front that does HTTPS: its address(es) or ranges, so the application sees HTTPS (links, Secure cookies) and the visitors' addresses; `*` not accepted (Z17a); read in `config/trustedproxy.php` (Z33: an `env()` in `bootstrap/app.php` ran before `.env` was loaded, so the value never applied on the server) |
| `APP_EXTRA_HOSTS` | — (new, Z35 P7) | empty | the other names the users type for the server (commas; its IP address or its name), besides `APP_URL`'s and `localhost`: any other Host is refused with 400 (`config/app.php` `app.extra_hosts`, `App\Http\Middleware\TrustedHosts`; [USERS-AND-ACCESS.md](USERS-AND-ACCESS.md)) |
| `AUTH_REMEMBER_DAYS` | — (new, Z35 P8) | 30 | days a «Να με θυμάσαι» sign-in lasts (the guard's `remember`, in minutes; Laravel's default was 400 days); 0 = the box hidden and ignored (`config/auth.php` `auth.remember_days`) |
| `LOGIN_MAX_PER_USER`, `LOGIN_MAX_PER_IP`, `LOGIN_LIMIT_MINUTES` | — (new, Z17a) | 20, 50, 15 | wrong passwords per user name (any address) and per address (any user name) over the minutes, before sign-ins wait; 0 = off |
| `OFFSITE_BACKUP_DIR` | — (new, R6p) | empty = `storage/offsite` | read by `docker-compose.yml`, not the app: the host folder mounted at `/mnt/offsite` in `app` and `scheduler`, for `dailyBackupDir` |
| `BACKUP_NOTIFY_EMAILS` | — (new, R6p) | empty | addresses (commas) that get the backups' e-mails (daily and full) without an account, e.g. the system operator (`config/backups.php`) |
| `ARIADNE_INTERNAL_URL` | — (new, AR05) | empty = `ariadneUrl` | the address at which the application's **server** reaches ΑΡΙΑΔΝΗ for the counts of `ariadneSearch` (`config/services.php`, `services.ariadne.internal_url`); only an http(s) address is used. Needed only when the server cannot reach the browsers' address: inside Docker `localhost` is the app container itself, so a ΑΡΙΑΔΝΗ on the same computer is e.g. `http://host.docker.internal:8088` (`docker-compose.yml` maps that name with `extra_hosts: host-gateway`). The button always opens `ariadneUrl` |
| `APP_TIMEZONE` | the hidden key `timeZone` (never on the new page) | Europe/Athens | the application's time zone: every date it shows and fills in, also the Inbox's and the e-mail's HTML copy |

Their `configs` rows (and `timeZone`'s) now read «Δεν χρησιμοποιείται πια: ορίζεται στο .env ως … (δείτε το
.env.example).», with the old value at the end (migration `2026_11_27_000002`). Template: `.env.example`.

### `configs` keys still read, not on the page
| Key | Read by | Effect | Status |
|---|---|---|---|
| `protocolArrowStep` | `ProtocolController` `/goto/…/bb|ff` | step of the «jump N» addresses; no button uses them | hidden by the owner's decision (R6d) |
| `wideListProtocol` | old layout (login pages only) | full-width old layout | kept until the old layout goes (Z01) |
| `stampTemplate` | `StampTemplate` | the stamp's design | edited on the *Σφραγίδα* page, not here |
| `trashRetentionStart`, `trashLastPurge` | trash | internal dates | not settings |

### Dead keys (nothing reads them)
`safeNewProtocolNum`, `updatesAutoCheck` (hidden, R6d), `needsUpdate`, `alwaysShowFakelosInViewEmails` (R5s: every
e-mail needs a folder), `mysqldumpPath`, `maxRowsInXlsExport`, `timeZone` (R6m, above). Removed rows: `searchField1–3`,
`showUserInfo`, `allowListValuesMatchingInput` (R6c), `gapCheckFromNumber` (moved into `firstProtocolNum`).

## Changing a setting (for developers and AI assistants)
1. Text, type, rules and section: `app/Support/SettingsCatalog.php` (`definitions()` and `SECTIONS`); the page draws
   itself from it. Keep the owner's wording; ask before rewriting it.
2. Behaviour: where the key is read (`grep -rn "'<key>'" app resources`). Change the text and this file with it.
3. Tests: `tests/Feature/SettingsPageTest.php` (sections, validation, every setting has its line and ⓘ) plus the
   feature's own tests; `e2e/tests/settings.spec.js` for the page.
4. Removing a setting: take it out of the catalog, decide what reads it (`.env`, fixed value, nothing), leave or
   annotate its `configs` row with a migration (as `2026_11_27_000002`), and list it above.

## Ωράριο λειτουργίας (Z26, owner 2026-12-09)

`App\Support\WorkingHours`. During the working hours and the `LEAD_MINUTES` (60) before them, none of these scheduled jobs
starts (the mail jobs `inbox:sync`, `receipts:retry` and `forwards:send` do, every minute: R5zj–R5zl, FR04; the first only asks more often then):
`DailyBackups::runDue()`, `ScheduledFullBackups::run()` (its request), `RestoreTests::run()` (its request), the clean-ups
in `routes/console.php` (`logs:prune`, the hourly `daily-cleanup`) and the
first-request clean-up (`PurgeTrashDaily::runOnce()`). What an administrator asks for on the backups page runs at once.
Z47: outside them, these jobs run one after the other, in the order daily backup → full backup → test restore →
clean-ups (`App\Support\ScheduledJobs`, [BACKUPS.md](BACKUPS.md) «one job at a time»).

### Εργάσιμες μέρες — `workDays`
- **Values:** ISO day numbers, comma-separated (`1` Monday … `7` Sunday); empty: no working hours. Fresh installation
  (row missing or null): `1,2,3,4,5`.
- **Does:** the days the hours below apply to; drawn as a button per day (kind `days`).

### Ωράριο: από — `workStart`
- **Values:** 00:00 – 23:30, every half hour. Fresh installation: 07:00.
- **Does:** the start; jobs do not start from `LEAD_MINUTES` before it.

### Ωράριο: έως — `workEnd`
- **Values:** 00:00 – 23:30, every half hour, not the same as `workStart`. Fresh installation: 17:00.
- **Does:** the end; earlier than the start means hours past midnight. Jobs that waited run from then.

P21 (owner, 2026-12-16): a fifth part, *Ελεύθερος χώρος* (`part-space`), with the two limits of the drives' free space
(the card on `/backups` and the banner; [BACKUPS.md](BACKUPS.md), «the drives' free space»). Only the first setting of
a part carries `part`.

### Προειδοποίηση κάτω από (% ελεύθερο) — `diskWarnPercent`
- **Values:** 1 – 90 (%). Fresh installation (row missing or null): 20.
- **Does:** a drive with less free space is yellow on the page and gives a yellow message to administrators.

### Κόκκινο μήνυμα κάτω από (% ελεύθερο) — `diskDangerPercent`
- **Values:** 1 – 90 (%). Fresh installation: 10. Given the wrong way round, the smaller of the two is the red one.
- **Does:** under it the drive is red and every administrator sees a red message until there is room again. Besides
  the percent, a drive is also yellow / red when it has less than / half of the room the application needs there.

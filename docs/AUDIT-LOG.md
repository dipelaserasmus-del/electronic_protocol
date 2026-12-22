# Ιστορικό ενεργειών (audit log)

Last update: 2026-12-23 01:43 (FR04: forwarded e-mails); 2026-12-23 01:21 (FR02: contacts and groups); 2026-12-23 00:34 (FR03: the list of senders' names); 2026-12-22 14:14 (X05: a number without its year); 2026-12-15 01:16 (Z53: `audit:purge` by hand, the scheduler runs it in `daily-cleanup`); 2026-12-11 09:30 (X04: the history under «Τελευταία αλλαγή» a light timeline, small, no link); 2026-12-10 13:40 (X03: the protocol's history under «Τελευταία αλλαγή», also for the Υπεύθυνος Πρωτοκόλλου); 2026-12-10 05:41 (Z36 docs audit: the backups' entries written by hand, Z33 C36); 2026-12-10 04:50 (Z33: the CSV streamed from its own address, C37; backups downloaded or deleted on the page, type `backup`, C36); 2026-12-07 17:35 (AR01b: the detach steps' actions; a download from a frozen year recorded without its protocol; AR01c: `year_reapplied`, type `year`; a detached year's history leaves with it, a second query-level exception; S06: the two-step sign-in's entries; Z17e: reset requests and failed resets; Z17c: the CSV keeps formulas as text; Z17a: login_locked, password_reset; FS04: folder_suggest_rule; FS02: folders_learned; X02: the page; X01: recording)

The application writes down **who did what and when**: every protocol, attachment, assignment, folder, user and
setting created, changed or deleted, every sign-in, download and e-mail registration. Nothing in the log can be changed
or deleted from the application; old entries leave only by the retention you choose.

- [For administrators](#for-administrators): what is recorded, how long it is kept.
- [For developers and AI assistants](#for-developers-and-ai-assistants): where the code is, how a change is recorded,
  what is not, the rules the code keeps.

## For administrators

**Where to see it** (administrators only: it shows every user's actions and computers):

- *Διαχείριση → Ιστορικό ενεργειών* (`/history`): newest first, 50 a page. Filters: *Χρήστης* (or «κανένας»: the
  automatic clean-ups and failed sign-ins), *Ενέργεια*, *Ημ/νία από / έως*, *Πρωτόκολλο* (`125`: the current year's, `125/2025`; X05); *Αναζήτηση*
  applies them, *Καθαρισμός* clears them. The filters are in the address, so a search can be bookmarked.
- A protocol's **Ιστορικό** (in its column of actions on the right, next to *Απόδειξη*) opens the page for that protocol:
  its own changes and those of its attachments and assignments, and what was written when it had that number (moved to
  the trash and deleted for good, or brought back with a new number).
- **Τελευταία αλλαγή** at the top right of a protocol (X03): administrators and the Υπεύθυνος Πρωτοκόλλου click it
  (or Tab + Enter) and its 15 newest entries open in a small window below it (X04: a light timeline at 12px, a dot per
  action, one heading line and at most two lines of changes per entry, closed until clicked, floating over the page),
  newest first, with date and time, user and changes; no link in it, the protocol's *Ιστορικό* button opens the page
  above. The Υπεύθυνος Πρωτοκόλλου gets this
  protocol's entries only, not the page; for the other roles the line is plain text.
- Each line: when, who and from which computer, the action, what it is about (a link to the protocol), and each change
  as *field: ~~old~~ → new* (a user as their user name, a date as 28/11/2026, yes / no). Long values are cut on the page.
- **Εξαγωγή CSV**: everything the filters show (all pages), whole, for Excel (Greek letters kept, «;» between columns).

### What is recorded

Each entry: **when**, **who** (the user name as it was then, kept even if the user is renamed or deleted), **from
where** (the computer's IP address), **what** (the action and what it is about) and, for a change, **each field's old
and new value**.

| What | Actions |
|---|---|
| Protocols | created (with every field written), changed (only the fields that changed, old → new), to the trash, back from the trash (with the old number if it got a new one), deleted for good |
| Attachments | added, changed (e.g. renamed, the stamp's place on the file), to the trash, back, deleted for good, **downloaded** (and whether with the stamp) |
| Assignments of a protocol (Διεκπεραίωση / Ενημέρωση) | added, changed, removed |
| The list of senders' names (FR03) | added, changed, removed |
| Contacts and groups (FR02; types `contact`, `contact_group`) | added, changed (a group: its members' names), deleted |
| Forwarded e-mails (FR04; type `forward`, on the protocol when it has one) | asked (`forward_asked`: how many recipients, groups, addresses; also «again»), cancelled (`forward_cancelled`). What was then sent to whom is on *Προωθήσεις* |
| Folders and their automatic assignments | created, changed, deleted; a **merge** of two folders as one entry (how many protocols and files moved); a **learning run** of the suggested folder (FS02: the period and totals) |
| Users | created, changed, deleted. The **password is never written**: only that it changed (`***`) |
| Settings (*Ρυθμίσεις*, the stamp's design) | the setting and its old → new value |
| Sign-in | signed in, signed out, **failed sign-in** (the user name typed, never the password), **a sign-in made to wait** because too many wrong passwords came (`login_locked`, Z17a: once per user name and address in a counting period), **a new password by e-mail** (`password_reset`, Z17a), **a reset link asked for** (`password_reset_requested`: the account, or the e-mail typed when none has it) and **a refused new password** (`password_reset_failed`, wrong or expired link, unknown user name), each once per name and address in 15 minutes (`AuditAuthEvents::once()`, Z17e); two-step sign-in (S06): **a wrong code** (`two_factor_failed`), **codes made to wait** (`two_factor_locked`, once per user and period), set up (`two_factor_enabled`), turned off by the user (`two_factor_disabled`), **reset** by an administrator or `users:reset-2fa` (`two_factor_reset`); the key itself is never written |
| E-mail | registered from the Inbox (with how many files), besides the protocol's own «created» entry |
| Backups (Z33, C36; type `backup`, «Αντίγραφο ασφαλείας») | **downloaded** (`downloaded`: a full backup's database, a daily backup's zip, a year archive; `ConfigController`) and **deleted** on the page (`deleted`: a full backup, a daily backup's file, a year archive, an export to folders; `BackupPage`), with `name` and `kind` (`full`, `daily`, `year`, `export`) in the context. The scheduler's own pruning of the tiers is not recorded (the application's bookkeeping) |
| Old years (ΑΡΙΑΔΝΗ, AR01c) | **a removed year's rows deleted again** after a restore or a load by hand (`year_reapplied`, «Επανεφαρμογή απόσπασης μετά από επαναφορά», type «Έτος»: the years, the backup, the counts). The two steps (AR01b, type «Έτος», no protocol; by the scheduler with «αυτόματα» and who asked): **lock asked for** (`year_lock_requested`, «Αίτηση κλειδώματος έτους»: the package, the backup, the two confirmations), **locked** (`year_locked`), **lock failed** (`year_lock_failed`, the reason), **back in the application** (`year_unlocked`, «Επαναφορά έτους»), **removal asked for** (`year_remove_requested`), **removal's check failed** (`year_remove_failed`, nothing deleted), **removal started** (`year_removal_started`, the point of no return), **stopped** (`year_removal_stopped`, the reason), **continued** (`year_removal_resumed`), **the year detached** (`year_removed`: the counts, the bytes, what the backups freed). Lock amber, unlock green, removal red |

A year detached to ΑΡΙΑΔΝΗ (AR01c): its protocols' entries are not shown while it is locked (they are in its package's
history), and when it is removed for good **they leave the application with it** (owner, 2026-12-07); the entries of the
detach steps themselves (type «Έτος», no protocol) stay. A download of a file of a year while it is frozen (AR01b) is
recorded without its protocol (`frozen_year` in the context): the year's own history must stay as its package has it.

Not recorded: what users only **look at** (the list, a search, a preview), their own view preferences (list order,
inbox look) and the application's own bookkeeping (e.g. the date of the trash's last clean-up). What the application
does on its own, like the trash's daily clean-up, is recorded **without a user**, marked automatic.

### How long it is kept

`AUDIT_KEEP_DAYS` in the server's `.env`: entries older than this many days are removed once a day. **Empty or 0
(the default) keeps everything.** Example: `AUDIT_KEEP_DAYS=1825` keeps five years. It is in `.env`, not in
*Ρυθμίσεις*, because it is a decision about the records, made once.

## For developers and AI assistants

### Where the code is

| Part | File |
|---|---|
| Table `audit_log` (no foreign keys: an entry outlives its user and protocol) | `database/migrations/2026_11_28_000001_create_audit_log_table.php` |
| An entry (append-only: updating or deleting one through the model throws) | `app/Models/AuditEntry.php` |
| Writing entries, the system mode, the retention | `app/Services/Audit/AuditLog.php` (`record()`, `protocol()`, `asSystem()`, `purgeExpired()`) |
| Changes of a model, by themselves | `app/Models/Concerns/Audited.php`, used by `Protocol`, `Attachment`, `ProtocolAssignment`, `FolderAssignment`, `Keepvalue`, `User`, `Config` |
| Sign-ins | `app/Listeners/AuditAuthEvents.php`, registered in `AppServiceProvider` |
| Written by hand | `Attachments\Trash::trash()` (saved quietly), `Protocols\ProtocolTrash` (trash, restore, purge: queries), `ProtocolController::download()`, `Mail\EmailRegistration::register()`, `Folders\FolderMerge::apply()` (a query for all protocols), `Folders\Suggestions\FolderSuggester::learn()` (`folders_learned`), `Livewire\FolderSuggestions` (FS04: the rules, kind `folder_suggest_rule`: created / updated / deleted with every field (conditions in words), a move with each rule's old and new place), `StampPlaceController::update()` (a file's stamp place, saved quietly: no re-hashing), `ConfigController` (Z33 C36: a full backup's database, a daily backup's zip or a year archive downloaded) and `Livewire\BackupPage` (a full backup, a daily backup's file, a year archive or an export to folders deleted), type `backup` with `name` and `kind` in the context |
| Retention | `config('app.audit_keep_days')` ← `AUDIT_KEEP_DAYS`; daily in `PurgeTrashDaily` (with the trash) and `php artisan audit:purge` (by hand; Z53: no longer scheduled, `daily-cleanup` runs it) |
| Page (X02): filters, pages, CSV; administrators (`AuditHistory::allowed`) | `app/Livewire/AuditHistory.php`, `resources/views/livewire/audit-history.blade.php`, route `/history`, the CSV's route `/history/export` (`AuditExportController`, Z33), menu in `Navigation::manage()`, the form's `data-action="history"` pill |
| The popover under «Τελευταία αλλαγή» (X03): Διαχειριστής and Υπεύθυνος Πρωτοκόλλου, a protocol they may open, `LIMIT` (15) newest entries of `audit_log.protocol_id`, loaded on demand | `app/Http/Controllers/ProtocolHistoryController.php`, route `/protocol-history/{protocol}` (`throttle:60,1,protocol-history`), `resources/views/protocols/history-popover.blade.php`, `resources/modern/protocol-history.js` (Alpine `protocolHistory`, read at each opening; a redirect is shown as «not available»), the line in `livewire/protocol-form.blade.php` (`historyPopover`) |
| An entry in Greek (actions, what it is about, field labels per kind, names for ids, dates) | `app/Services/Audit/AuditPresenter.php` |
| Tests | `tests/Feature/AuditLogTest.php`, `AuditHistoryTest.php`, `ProtocolHistoryPopoverTest.php` (X03), `e2e/tests/history.spec.js`, `protocol-history.spec.js` (X03); also `EmailRegistrationTest` (e-mail), `FolderGlossaryTest` (merge), `BackupAuditTest` (backups, Z33) |

### An entry

`action` (`AuditLog::ACTIONS`), `entity_type` + `entity_id` (what it is about), `protocol_id` (the protocol it belongs
to: X02's per-protocol history), `changes` (`{field: [old, new]}`; a created row: `[null, value]` for each non-empty
field; a deleted one: `[value, null]`), `context` (what helps to read it: `ref` «8/2026», a file `name`, a setting
`key`, `automatic`), `user_id` + `username`, `ip`, `created_at`.

### The rules the code keeps (tests check them)
- **The CSV is streamed from its own address** (Z33, C37): *Εξαγωγή CSV* (`AuditHistory::export()`) redirects to
  `GET /history/export?user=&action=&from=&to=&protocol=` (`AuditExportController`, administrators only, `throttle:10,1,history-export`),
  which streams `AuditHistory::csv()` 500 entries at a time (`chunkByIdDesc`). As a Livewire action the whole file was
  kept in memory (and again in base64 in Livewire's answer): an unfiltered export of a log some years old ran out of
  memory. Both use `AuditHistory::filtered()`, so the file has what the page shows
  (`AuditHistoryTest::test_the_export_is_streamed_from_its_own_address_for_administrators_only`).
- **The CSV keeps formulas as text:** a cell starting with `= + - @`, a tab or CR gets a leading `'`
  (`AuditHistory::csvText()`, Z17c: a typed name or subject would run in Excel) (`AccessAndLimitsTest`).
- **Append-only:** the application never updates or deletes an entry; only `purgeExpired()` removes old ones, with a
  query, and only when `AUDIT_KEEP_DAYS` > 0 (never those of a year locked or detached to ΑΡΙΑΔΝΗ: its digest must not
  change). The second exception (AR01c): `YearRemover::purgeRows()` deletes, with a query, the entries of a year removed
  to ΑΡΙΑΔΝΗ (they are in its package's history, without IP addresses); the page and its CSV leave out a hidden year's
  entries (`DetachedYears::excludeAudit()`: an entry with no protocol, a sign-in, always stays).
- **The popover is the page's rule for one protocol** (X03): `ProtocolHistoryController` answers 403 unless
  `Roles::managesProtocols()` and the user may view the protocol; it reads only `protocol_id = id` (minus a detached
  year, `excludeAudit`) and words entries with `AuditPresenter`, as the page does; only an administrator gets the link to
  `/history`, which stays `AuditHistory::allowed()` (`ProtocolHistoryPopoverTest`).
- **Never a secret:** `User::auditMasked()` = password (`***`); a failed sign-in keeps only the typed user name.
- **Only real changes:** an update records only changed fields; `id`, `created_at`, `updated_at` never; a save that
  changes nothing writes nothing.
- **Who did it:** the signed-in user, except inside `AuditLog::asSystem()` (the daily clean-ups: no user,
  `automatic: true`) and the sign-in events (the user signing in or out; a failed one: nobody).
- **A failed write never stops the user's work:** `record()` catches and reports (laravel.log).

### Before changing it
- **Model events only.** `DB::table(...)`, `Model::where(...)->update()/delete()` and `saveQuietly()` write nothing by
  themselves. A new place that changes what a user did that way must call `AuditLog::record()` (as `ProtocolTrash`
  and `FolderMerge` do). Data fixes run by the administrator from the command line (`attachments:fill-metadata`,
  `stamp:old`, `folders:glossary`, migrations) are recorded only where they go through the models.
- Replace related rows **row by row** (delete what was removed, update what changed, create what is new), as
  `FolderCatalog::setAssignments()` does (review of X01): deleting all and creating them again records nothing for a
  removal and a «created» for every unchanged row.
- A new model whose changes matter: `use Audited;` and, if it belongs to a protocol, `auditProtocolId()`.
- A setting the application writes for itself goes in `Config::NOT_AUDITED`.
- The log grows with every save and download: the page filters by `created_at`, `user_id`, `action`, `protocol_id`
  (indexed) and pages it; the protocol filter also reads `context->ref` for the protocol's own entries.
- A new action or kind: its Greek label in `AuditPresenter::ACTIONS` / `TYPES` (and a colour in `COLOURS`); a field
  whose label differs by kind in `TYPE_FIELDS`.

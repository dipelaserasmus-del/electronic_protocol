# Architecture

Last update: 2026-12-14 21:25 (Z47: `App\Support\ScheduledJobs`, the scheduler's jobs one after the other); 2026-12-12 21:27 (Z46 docs audit); 2026-12-12 18:25 (R5zl: `ReceiptRetry`, `receipts:retry`); 2026-12-12 16:39 (R5zk: `InboxMove`, `inbox:sync` moves what waits); 2026-12-12 12:22 (R5zj: `inbox:sync`); 2026-12-11 12:59 (Z45: the browser tests in five parts in CI); 2026-12-11 11:17 (P15: the scheduler's start script); 2026-12-11 00:25 (Z43 docs audit: Batches 19–20 and PRs #349–#356 in the opening, `manual:build` committed and kept current, the GR01/GR02 checks and the *Wiki* workflow in CI, Z38: the year archive streamed, `SealWriterStream`, X03's route in the Routes row, test counts); 2026-12-10 13:55 (X03: `protocol-history.js`, `ProtocolHistoryController`); 2026-12-10 05:28 (Batch 18: Batches 17–18 in the opening, `backups:keep-records`, MEDIUMTEXT notes, `ProtocolNumbering`'s bypass; `TrustedHosts`, `no-store`, the sign-in services `SignInCounters` / `PasswordReconfirm` / `RememberLimit`, `SafeBack`, the streamed audit CSV, `tests/js/` node tests, test counts); 2026-12-10 03:20 (Z31: the global `RequestId` middleware; `Keepvalue::forCode()` finds a folder by any spelling of its code); 2026-12-09 23:50 (Z30 audit: Z27 `my.cnf`, Z25 the containers' log cap, P11 `update --back`, R7i the setting `imapTimeout` (`Support\Mail\MailboxFailure`, no `IMAP_TIMEOUT`), Z29 `SecurityHeaders` keeps the dev debug bar out of responses with their own CSP, the test counts); 2026-12-09 15:01 (Z26: the working hours gate the scheduler's jobs); 2026-12-09 14:01 (P10: `ops.sh cleanup`); 2026-12-09 13:08 (P09: `ops.sh update`); 2026-12-08 21:40 (R5zb: Playwright in Chromium, and Firefox for tests tagged `@firefox`); 2026-12-08 14:10 (Z25: `SchemaGate` before the scheduled jobs that use the database, `logs:prune` and `LogRetention`); 2026-12-08 12:46 (P06: `FullExports` / model `FullExport` / table `full_exports`, `BackupTools`, `resources/backup-tools/`, `backups:full` also runs the page's exports, CI job `converters`); 2026-12-08 12:01 (R7f: `ListEmailDrop` on the list hands a dropped .eml to Νέο); 2026-12-08 09:43 (AR05: `App\Support\Ariadne` also counts a search in ΑΡΙΑΔΝΗ, `AriadneCountController` and `/search/ariadne`, the application's first outgoing HTTP call, `extra_hosts` host-gateway and `ARIADNE_INTERNAL_URL`, `ariadne-hint.js`, `Http::preventStrayRequests()` in `FeatureTestCase`, test counts); 2026-12-08 09:30 (Z24: Batch 16 and ΑΡΙΑΔΝΗ in the opening paragraph, test counts, `YearPackage` / `DetachedYear` in the models row, `archive:detach` in the commands row, the detached years' services, the `ARCHIVE_DIR` mount, the backup folders); 2026-12-07 17:35 (AR01b: `YearDetach`, the two steps' state machine run by `archive:detach`; AR01c: the detached years — `DetachedYear`, `DetachedYears`, `DetachedLedger`, `YearRemover`, the `HideDetachedYears` scope on Protocol and its bypass list, `archive:detach`; PC01: `attachments:pdf-report` in the commands row; AR00: `Archive\PackageFormat`, `Archive\PackageChecker`, `archive:check`, `resources/archive-format/1/`; Z23: Batches 1–15, PRs #1–#299; R7c: `MailFolders` (the inbox's folder a setting, the destination folders in `.env`), `config/imapFolders.php` removed, `EnvTemplateTest`; S08: the fifth role, Roles helpers, `manager()` in the tests; Z20: R6v `RestoreTests` / `RestoreTest`, P05 `FullBackupExport`, R6z `BackupLayout`, R6u encryption, their commands; R6s: `FullRestores`, `FullRestore` / `full_restores`, `backups:restore`; R6t: `SchedulerHeartbeat`, the `scheduler-heartbeat` event, `FullBackups::cancel()`; R6r: `ScheduledFullBackups`, `YearArchives`, `year_archives`; R6q: the full backup, `full_backups`, `backups:full`, the shared file store; R1z: `EditTimeLimit`; R6p: the `scheduler` container, the daily backup, `daily_backups`, `backups:daily`; R7a: `ReceiptMail`, inline pictures in `OutgoingMail`; Z18: test counts, the sign-in listener, the uploads' throttle, Office-file checks; S06: `TwoFactor`, `TwoFactorGate`, `users:reset-2fa`; V03: Node 26 from the official image, a PHP 8.6 leg in CI; Z17: PHP workers and nginx's rules, PackedFile, the inbox's download by size; HD01: `Season`, the envelopes' holiday drawings inlined by Vite; R6n: settings sections that are pages; Z15: macOS on Intel only; Z14: the Task documents workflow; Z13: the Intel macOS leg; Z11: Batch 11 and P02 added: folder suggestions, branding, the manual's HTML, the way back, counts)

## In one paragraph

A Laravel 13 application (PHP 8.4/8.5, **MySQL only**) for a Greek school office's protocol registry: every incoming
and outgoing document gets a number in a yearly book, with its files, its assignments to colleagues and its e-mail.
It started as the upstream project `g-theodoroy/electronic_protocol` (Laravel 8, jQuery, Bootstrap 3) and was rebuilt
module by module (Batches 1–15, PRs #1–#299) into Livewire 4 pages on Bootstrap 5, staying usable after every merge.
The rebuild plan is complete; later work came as owner requests. Batch 16 (PRs #301–#310) added
the archive of old years: a closed year is written as a year package and detached to ΑΡΙΑΔΝΗ, a separate read-only
application in the public repository `ariadne` ([ARCHIVE.md](../ARCHIVE.md)). Batch 17 (PRs #312–#341) brought the
owner's smaller requests: the inbox, the server's upkeep with `ops.sh`, the logs, the working hours. Batch 18 (PR #343,
six tasks in one PR) was the finishing batch: the completeness check, the manual read against the application, a third
security review, each role's day as browser tests and a penetration test. Batch 19 (PRs #344, #346) put the manual in Greek (`docs/manual/el/`), in the repository's wiki and as committed web pages (`public/manual/`), and gave ΑΡΙΑΔΝΗ a Greek manual. Batch 20 (PRs #347–#356) added the protocol's history under «Τελευταία αλλαγή» (X03) and the streamed encrypted year archive (Z38), then grew one task at a time: patch releases (V05, V06), e-mails with a mislabelled charset (Z39), file names the same on Windows, Linux and macOS (Z41), two fixes found at the rehearsal (P12, P13), a test helper (Z40) and OWNER-TODO's next message (Z42). Later tasks (PRs #357–#379, also batch 20 in the tracker): the inbox and the receipts work while the mail server is silent, three settings off by default (R5zj, R5zk, R5zl, [INBOX.md](../INBOX.md)); smaller requests for the inbox, the form and the list; fixes found at the rehearsal (P14–P16); CI's browser tests in five parts (Z45). Production moves from
XAMPP on Windows 11 to Docker Desktop (with WSL Ubuntu) on the same PC ([DEPLOYMENT.md](../DEPLOYMENT.md)); the data
can also go back to the old version ([OLD-VERSION.md](../OLD-VERSION.md)).

## The stack

| Layer | What | Where |
|---|---|---|
| Containers | `app` (PHP-FPM 8.5 on Ubuntu 26.04; 12 workers, 200 s per request, Z17d; Node 26 LTS copied from the official `node` image for the Vite build only, `NODE_VERSION`, V03), `db` (MySQL 8.4; binary logs off, `docker/mysql/my.cnf`, Z27), `nginx` (PHP only for `index.php`, no hidden files, no version: Z17d), `scheduler` (R6p: the same image as `www-data`, `docker/app/scheduler-start.sh`: waits for `vendor/autoload.php` (P15), then `php artisan schedule:work` after `schedule:clear-cache` (R6x): the daily backup, the nightly clean-ups; R6t: `SchedulerHeartbeat::beat()` every minute, read by the backups page to warn when it does not run; Z47: `App\Support\ScheduledJobs` runs its jobs one after the other (daily backup → full backup → test restore → clean-ups, one lock); `OFFSITE_BACKUP_DIR` mounted at `/mnt/offsite` in it and in `app`; `ARCHIVE_DIR` (default `./storage/archive`) mounted at `/mnt/archive` in both, where the year packages are written, AR01a; AR05: `app` has `extra_hosts: host.docker.internal:host-gateway`, so it can reach a ΑΡΙΑΔΝΗ on the same computer, whose `localhost` it is not); every container's Docker log capped at 5 × 10 MB (`x-logging`, Z25); dev adds GreenMail (IMAP) and Mailpit (SMTP) | `docker-compose.yml`, `docker-compose.dev.yml`, `docker-compose.real.yml`, `Dockerfile`, `docker/`; `dev.sh` (development), `ops.sh` (production: backup, restore, cleanup (P10), update [--back] (P09, P11: the steps after the pull run in the new `ops.sh`, `_update-steps`), import-old, export-old) |
| Configuration | every installation value in `.env` (template `.env.example`, explained in `docs/manual/sysops/configuration.md`; `tests/Unit/EnvTemplateTest.php` fails on a value the code reads that either lacks); nothing in `config/` is edited per installation (R7c, owner) | `.env.example`, `config/*.php` |
| Routes | everything after sign-in in one `auth` group (AR05: `/search/ariadne`, `search.ariadne`, `throttle:60,1,ariadne-count`, every signed-in user; X03: `/protocol-history/{protocol}` → `ProtocolHistoryController`, `throttle:60,1,protocol-history`, 403 unless Διαχειριστής or Υπεύθυνος Πρωτοκόλλου who may open that protocol, see [USERS-AND-ACCESS.md](../USERS-AND-ACCESS.md)); role middleware per controller; Livewire's upload endpoint `auth` + `throttle:20,1,livewire-upload` (`config/livewire.php`, Z17b) | `routes/web.php`, `bootstrap/app.php` (aliases, global `SecurityHeaders`, web-group middleware) |
| Pages | Livewire components with Blade views on `layouts.modern`; a few plain controllers for files, JSON and print views | `app/Livewire/*`, `resources/views/livewire/*`, `app/Http/Controllers/*` |
| R7f: an `.eml` dropped on the list | `ListEmailDrop` (dialog, upload, name kept per user in the cache) → `ProtocolFormController::create()` → `ProtocolForm::takeListEmail()` ([PROTOCOLS.md](../PROTOCOLS.md)) | `app/Livewire/ListEmailDrop.php`, `resources/views/livewire/list-email-drop.blade.php` |
| Domain services | saving, numbering, access, search, mail (the inbox's folder and the destination folders: `Mail\MailFolders`, R7c), the year package of the archive (`Archive\PackageFormat`: the format's rules, `fold`, safe file names; `Archive\PackageChecker`: the check; AR00; `Archive\YearPackages` / `YearPackageWriter`: writing a year into `/mnt/archive`, model `YearPackage`, page `OldYearsPage`; AR01a; the detached years: `Archive\DetachedYears` (memoised), `DetachedLedger`, `YearRemover`, the refusal `YearDetached` (AR01c), the two steps `YearDetach` (AR01b); see Data), files, stamp, trash, checks, audit, two-step sign-in (`Auth\TwoFactor`, S06), the full and the daily backup (`Backups\*`, R6q, R6p; the restore R6s, the test restore `RestoreTests` R6v, the export `FullBackupExport` P05, the page's export to folders `FullExports` and the README / converters next to the backups `BackupTools` P06, the English layout `BackupLayout` R6z, optional encryption `BackupKey` / `Sealed` / `SealedStream` / `SealWriter` R6u; the year archive (`YearArchives`) streamed with `maennchen/zipstream-php`, encrypted as it is written through `SealWriterStream`, Z38), folder suggestions, branding pictures, the manual's HTML, the export to the old version | `app/Services/**` (`Folders/Suggestions`, `Branding`, `Manual`, `Legacy` since Batch 11 / P02) |
| Small helpers | dates, names, navigation, roles, preferences, settings catalogue, mail parsing, holiday periods (`Season`, HD01), Office-file checks (`PackedFile`, `OfficeImages`, Z17b); ΑΡΙΑΔΝΗ (`Ariadne`: its links, AR01c; AR05: a search turned into ΑΡΙΑΔΝΗ's parameters, `searchParams()`, and the counts asked from its `/search/count`, `counts()`, see *Outgoing calls* below); the sign-in audit listener and the reset e-mail | `app/Support/**`, `app/Listeners/AuditAuthEvents.php`, `app/Notifications/ResetPasswordNotification.php` |
| Models | `Protocol`, `Attachment` (soft deletes), `ProtocolAssignment`, `Keepvalue` (folders), `FolderAssignment`, `FolderSuggestRule`, `User`, `Role`, `Config` (settings rows), `TrashedProtocol`, `AuditEntry`, `UserNote`, `InboxMove` (one row per e-mail registered or read without waiting for the mail server, table `inbox_moves`, its unique key keeps an e-mail from being registered twice; R5zk), `ReceiptRetry` (one row per receipt that could not be sent, table `receipt_retries`; R5zl), `FullBackup` (one row per full backup, R6q), `YearArchive` (one row per year archive, R6r), `FullRestore` (one row per restore of a full backup, R6s), `RestoreTest` (one row per test restore, R6v), `FullExport` (one row per *Εξαγωγή σε φακέλους*, table `full_exports`, P06), `DailyBackup` (one row per daily backup run, R6p), `YearPackage` (one row per year package written for ΑΡΙΑΔΝΗ, AR01a), `DetachedYear` (one row per year that left *open* for ΑΡΙΑΔΝΗ, kept for ever, AR01c; `Protocol` carries the global scope `Scopes\HideDetachedYears`, see *Years detached to ΑΡΙΑΔΝΗ* below); the learned folder model is plain tables (`folder_suggest_words`, `folder_suggest_folders`, `folder_suggest_days`) read by `FolderModel` / `FolderSuggestion` | `app/Models/*` |
| Front end | Bootstrap 5 + bootstrap-icons + small modules (tags, date input, preview, notes, search, inbox, inbox count, checks table, preferences, unsaved-changes guard, the protocol's history under «Τελευταία αλλαγή» `protocol-history.js` (X03: Alpine `protocolHistory`, fetched from `/protocol-history/{id}` on first open), the box of ΑΡΙΑΔΝΗ `ariadne-hint.js` (AR05: Alpine `ariadneHint` fetches `/search/ariadne` after the results)), built by Vite into `public/build` (rebuilt by the container's entrypoint when sources change); assets are never inlined, except the inbox's holiday drawings `resources/modern/seasons/*.svg` (HD01: `assetsInlineLimit` in `vite.config.js`) | `resources/modern/*`, `vite.config.js`, `docker/app/build-assets.sh` |
| Print | self-contained views for the book, attachments list, receipt, Excel | `layouts/print.blade.php`, `printed*.blade.php`, `receipt.blade.php`, `PrintController` |
| Commands | `receipts:retry [--now]` (R5zl: the receipts that wait for the outgoing mail server, every minute in the scheduler while one waits; as `www-data`); `inbox:sync [--now]` (R5zj: the inbox downloaded in the background when the setting `inboxPreload` is on, every minute in the scheduler, its mutex named after the database; R5zk: first the e-mails of `inbox_moves` are moved, also with both settings off while one waits; as `www-data`, never root; [INBOX.md](../INBOX.md)); `logs:prune` (Z25: the log files' retention, `LOG_DAILY_DAYS` = 30 days, `App\Services\Logs\LogRetention`, nightly in the scheduler; no database); `archive:packages` (AR01a: the year packages asked for on *Παλαιά έτη (ΑΡΙΑΔΝΗ)*, every minute in the scheduler); `archive:detach [--heal]` (AR01c / AR01b: every minute in the scheduler, the guard of the detached years and the two steps of detaching, the lock's check and the removal, `YearDetach::work()`; `--heal` after a database was loaded by hand); `archive:check {path} [--quick]` (AR00: a year package of ΑΡΙΑΔΝΗ checked where it is, read-only; [ARCHIVE-PACKAGE.md](../ARCHIVE-PACKAGE.md)); `backups:restore [name] [--list] [--recover=<folder>]` (R6s, the system operator's restore of a full backup, `./ops.sh restore-full`); `backups:restore-test` (R6v, `./ops.sh restore-test`); `backups:export {backup} {target}` (P05, `./ops.sh export-full`); `backups:key` (R6u, the key's fingerprint; `./ops.sh backup-key` writes the key); `backups:keep-records {file} [--put-back]` (Z33 C27: `./ops.sh restore` and `update --back` keep the in-app backups' records and settings in a JSON file across loading an older database, `FullRestores::keep()` / `putBack()`, [BACKUPS.md](../BACKUPS.md)); `backups:full [--now] [--list]` (R6q, every minute in the background by the scheduler: makes the full backups and checks asked for on the page; R6r: first the scheduled one when due, then the tiers and the year archives; then the test restore R6v and an export to folders asked for on the page, P06); `backups:daily [--now]` (R6p, every minute by the scheduler: makes the backups that are due); `users:reset-2fa` (S06, a lost phone; `--all` after a new APP_KEY); data moves and maintenance: import of the old server's files, metadata, glossary, stamp (`stamp:import`, `stamp:old`), trash, audit retention, `migrate:adopt-legacy` / `legacy:export` (old ↔ new), `folders:learn` / `folders:suggest-eval`, `attachments:pdf-report` (PC01: what compressing the PDFs would save, reads only, totals only; `App\Services\Attachments\PdfSizeAnalysis`), `manual:build` (W02; `public/manual/` built and committed since W04, both editions, the Greek one as `manual/el/`, GR01; `ManualBuiltTest` fails on a stale build: rebuild with `./dev.sh artisan manual:build` and commit it in the same PR; [MANUAL-HTML.md](../MANUAL-HTML.md)) | `app/Console/Commands/*`, `routes/console.php` |

## How a request flows

1. nginx → PHP-FPM → `public/index.php`. Global middleware `RequestId` first (Z31/B07: `request_id` on every log line of
   the request, `X-Request-Id` on the response, the same id an error page shows), then `SecurityHeaders` (headers; CSP on HTML; Secure cookies
   over HTTPS; signed-in pages `no-store`, Z33), then `TrustedHosts` (Z35 P7: any Host other than `APP_URL`'s name,
   `APP_EXTRA_HOSTS` and localhost is a plain 400, logged once an hour per name), then the web group (session, CSRF, `EnsureActiveUser`, `TwoFactorGate` (S06: a user who owes the 2FA
   code reaches only its pages), `TouchUserActivity`, `PurgeTrashDaily` which
   runs the daily clean-ups after the response, on the first signed-in request of the day; since R6p the `scheduler`
   container runs them at midnight too, and the daily backup at its time). Z25: both wait while `App\Support\SchemaGate`
   says the database is not ready (a migration pending, or no database to reach): the scheduled jobs that use the
   database have `->when($databaseReady)` in `routes/console.php`, `PurgeTrashDaily` leaves the day unclaimed, and
   `AppServiceProvider::boot()` reports its config read only when the gate is open; one warning an hour instead.
   Z26: the scheduler's own heavy jobs (backups, test restore, clean-ups) never start during the working hours (`App\Support\WorkingHours::holds()`,
   settings `workDays` / `workStart` / `workEnd`, plus the hour before): `->when($outsideWorkingHours)` for the
   clean-ups, `holds()` inside `DailyBackups::runDue()`, `ScheduledFullBackups::run()`, `RestoreTests::run()` and
   `PurgeTrashDaily::runOnce()` (also run hourly by the scheduler as `daily-cleanup`); jobs asked for on a page run at once.
   The mail jobs run in the working hours on purpose: `inbox:sync` (R5zj, R5zk; every 2 minutes then, every 15 outside them)
   and `receipts:retry` (R5zl).
2. `routes/web.php`: the `auth` group; controllers declare role middleware in `middleware()` (`writer`, `admin`,
   `email`, `limitList`); routes with a throttle use their own prefix (`throttle:N,1,<name>`).
3. A Livewire page checks the role in `boot()` (every request) or `mount()` + every action; ids the browser must not
   change are `#[Locked]`.
4. Reading protocols: `ProtocolPolicy` (`view`, `isLimited()` for «Περιορισμός λίστας» → `scopeOwnOrAssigned`).
   Five roles (S08): Αναγνώστης < Συγγραφέας < Αναθέτων < Υπεύθυνος Πρωτοκόλλου < Διαχειριστής; the rules ask
   `App\Support\Roles::writes()` / `assigns()` / `managesProtocols()` ([USERS-AND-ACCESS.md](../USERS-AND-ACCESS.md)).
   Writing protocols: **only** through `ProtocolWriter` (create / update / markDone / assign / attachments / receipt),
   which asks `ProtocolAccess` what this user may change (the edit time limit in its unit: `EditTimeLimit`, R1z), takes the number under a lock (`ProtocolNumbering`),
   validates, saves, then sends mail and the receipt after the commit. All mail goes through `OutgoingMail` (never
   throws; inline pictures as `cid:`); the receipt's HTML and stamp come from `ReceiptMail` (R7a).
5. Model events: the `Audited` trait writes the audit log for model changes; writes that bypass models
   (`DB::table`, mass `update()`, `saveQuietly`) record by hand where a user did them. Sign-in events (login, logout,
   failed, `login_locked`, `password_reset`) are written by `App\Listeners\AuditAuthEvents`, registered in
   `AppServiceProvider::boot()`; reset requests and failed resets by the password controllers (Z17a, Z17e).
6. Files never come from the request path: downloads read the path from the database after the access check
   (`SafeFile`); the stamp is put on a cached copy, never on the stored file. Word / Excel / OpenDocument files are
   checked before they are opened (`PackedFile::tooLarge()`, `OfficeImages::hasExternal()`, Z17b).

**Outgoing calls (AR05).** The application's only outgoing HTTP call (through Laravel's `Http` client) is
`App\Support\Ariadne::counts()`: ΑΡΙΑΔΝΗ's `/search/count`, asked by `App\Http\Controllers\AriadneCountController`
(`/search/ariadne`, which the results page fetches after it is drawn), never while a page renders. At most 1 s
(connect 0.5 s), no redirects, the answer capped at 16 KB and checked, cached 5 minutes, ΑΡΙΑΔΝΗ marked down 60 s
(`ariadne:down`) after a failure. The address is `ARIADNE_INTERNAL_URL` (`config/services.php`) or the setting
`ariadneUrl`. The contract: [ARCHIVE.md](../ARCHIVE.md#the-searchcount-contract-ar05); the box:
[SEARCH-AND-LIST.md](../SEARCH-AND-LIST.md#the-box-of-αριαδνη-ar05). (The rest goes out as mail: IMAP and SMTP.)

## Data

- **Dates** are DATE columns, read as `CarbonImmutable` through the `DateOnly` cast (it also accepts the old Ymd
  integers; it refuses display text). `Protocol::dateOf()` gives the same.
- **Numbers**: unique per year (`protocolnum`, `etos`); given on save; administrators with the checks off may choose
  one; the placeholder subject «ΕΛΕΥΘΕΡΟ» keeps a number free.
- **Assignments**: table `protocol_assignments` (type `d` διεκπεραίωση / `e` ενημέρωση), mirrored in the legacy text
  column `diekperaiosi`.
- **Settings**: rows in `configs` (key/value), described in `SettingsCatalog` (labels, validation, sections); a few
  values live in `.env` instead (see [SETTINGS.md](../SETTINGS.md)). Some sections are whole pages
  (`SettingsCatalog::PAGES`, R6n: logo and banner, stamp designer, folder suggestions), not user-menu entries.
- **Text**: utf8mb4 everywhere (emoji, Greek), long texts as TEXT, except Παρατηρήσεις (`protocols.paratiriseis`),
  MEDIUMTEXT on every installation, up to 1,000,000 characters (Z33 C38, migration `2026_12_10_000001`,
  [PROTOCOLS.md](../PROTOCOLS.md)); MySQL's `utf8mb4_general_ci` makes searches ignore case and accents.
- **Files**: `storage/app/arxeio/<folder>/<num>-<Ymd>_<name>`, the trash in `storage/app/trash`, full backups in
  `storage/app/arxeio/backups/full-backups` (with its `README.txt`, the converters `convert-to-folders.*` and the page's `exports/`, P06) and daily backups in `…/backups/daily`, or both under the chosen folder ([BACKUPS.md](../BACKUPS.md)), the year packages for ΑΡΙΑΔΝΗ in `/mnt/archive` (`ARCHIVE_DIR` on the host, [ARCHIVE.md](../ARCHIVE.md)), stamped copies in their own cache folder ([FILES.md](../FILES.md)).
- **Years detached to ΑΡΙΑΔΝΗ** (AR01c, [ARCHIVE.md](../ARCHIVE.md)): `detached_years` (one row per year that left
  *open*), a signed ledger in three places (`DetachedLedger`), `App\Services\Archive\DetachedYears` (memoised,
  `forget()`). **`Protocol` has a global scope**, `Scopes\HideDetachedYears`: every Eloquent query of protocols (and
  every `whereHas` / relation through them) leaves out the hidden years; nothing is added when there are none. The
  **bypass list** (must see every row: `Protocol::allYears()` or the table raw): `ProtocolNumbering`
  (`next()`: the row count, the year's highest number and, without yearly numbering, the highest number of the latest
  year, Z33 C32; `exists()`), `ProtocolForm::checkNumber`, `ProtocolTrash::restore`'s «taken» check,
  `UserAccounts::uses()` and the users page's count, `FolderCatalog::protocolCount(s)`, `FolderMerge`'s refusal,
  `YearPackageWriter`, `YearPackages`, `Backups/*`, `RestoreTests`, `LegacyExporter`, `DetachedYears`, `YearRemover`,
  migrations. The other models have no scope: their readers filter with `DetachedYears::excludeAttachments()` /
  `excludeAudit()` (hidden, or frozen for anything that writes). Writers refuse a frozen year
  (`assertWritable()`, `assertProtocolWritable()`, `assertAttachmentWritable()`); a model safety net
  (`DetachedYears::boot()`) throws on saving or deleting a Protocol, Attachment, ProtocolAssignment or TrashedProtocol
  of a frozen year. `archive:detach` (every minute; `--heal` after a load by hand) is the guard.
  **The two steps** (AR01b): `App\Services\Archive\YearDetach` — `requestLock()` / `unlock()` / `requestRemove()` /
  `resume()` only write `detached_years` rows (conditional updates by state); `work()`, from `archive:detach` under
  `FullBackups::exclusively()`, does the lock's full check and the removal (check, point of no return
  `removal_started_at`, files, rows, the backups' let-go), resumable and bounded by an 11 h budget. `YearDetach` also
  bypasses the scope (raw queries).
- **Migrations** also adopt the old production schema (`migrate:adopt-legacy` records an old install's tables as
  migrated; then `migrate` converts it). Never edit an applied migration; add one. A data migration reads protocols
  with `DB::table('protocols')` or `Protocol::allYears()`, never the scoped model (AR01c).

## Tests and CI

- Sign-in (Batch 18): `App\Services\Auth\SignInCounters` counts a try before the password or 2FA code is checked,
  under a lock, keyed by the collation's weight of the name (Z33 C1/C2); `PasswordReconfirm` limits the password typed
  again for *Επαναφορά* and *Παλαιά έτη* (Z35 P12); the `users` provider is `remember-limited`
  (`RememberLimitedUserProvider` + `RememberLimit`, `users.remember_set_at`): «Να με θυμάσαι» lasts `AUTH_REMEMBER_DAYS`
  on the server too (Z36). `SafeBack` instead of `back()` (Z33 C43). `GET /history/export` streams the audit CSV
  (`AuditExportController`, Z33 C37).
- PHPUnit (≈1600 tests) on a real MySQL (`./dev.sh test`, fresh `testing` database); `tests/Feature/FeatureTestCase.php`
  gives roles (`admin()`, `manager()`, `assigner()`, `writer()`, `reader()`), `setting()`, `protocolForm()`, `saveProtocol()`,
  and calls `Http::preventStrayRequests()` (AR05): a feature test that makes an outgoing HTTP call fails unless it
  `Http::fake()`s it.
- Front-end unit tests: `node --test tests/js/` (plain Node, no packages: the notepad's per-user storage, the upload
  waiting line; Z33), a step of CI's browser-tests job.
- Playwright (≈320 browser tests in 71 specs, among them a typical day of each role `z34-*.spec.js`) against the running dev stack (`./dev.sh e2e`; `EVIDENCE=<ID>` saves screenshots);
  times in Europe/Athens. Two projects (R5zb): `chromium` runs every test, `firefox` the tests tagged `@firefox` (the
  office's browser; layouts browsers may draw differently).
- CI (`.github/workflows/ci.yml`): PHPUnit on PHP 8.4, 8.5 and 8.6 (8.6: readiness for the next PHP, not a required check; V03), *Full-backup converters* (job `converters`, P06: `tests/converter/test_convert.py` on ubuntu with python3 and pwsh, on windows with python3, pwsh, Windows PowerShell 5.1 and the `.cmd`; not a required check unless the owner decides), the browser suite on the full Docker stack (Z45: in five parts at the same time, `e2e/parts.txt`, each with its own stack; `e2e/check-parts.sh` checks that every test is in exactly one; one result job keeps the required name *Browser tests (full Docker stack)*), image
  builds (amd64, arm64), `composer audit` + `npm audit`, *Way back* (`legacy:export` loads into MariaDB 10.4, P02), `pert.py --check` (PROGRESS.md matches tasks.toml), the two editions of the manual alike (`tools/manual_parity.py`, GR01) and the manual's conversion to wiki pages (`tests/wiki/`, `tools/manual_wiki.py --check`, GR02) in the same job, *Task documents* (its own workflow `task-docs.yml`: a task's PR
  carries its documents, `check-task-docs.py`, Z14) and a data
  hygiene check, `dev.sh` / `ops.sh` tests on Ubuntu and macOS on Intel (`macos-15-intel`; macOS optional, not a required check: owner, 2026-12-01). A route-middleware snapshot (`RouteAccessTest`) fails on any
  route change until it is regenerated (`UPDATE_ROUTE_SNAPSHOT=1`). After a merge to `master` that changes the manual, the *Wiki* workflow (`wiki.yml`, GR02) rewrites the repository's wiki from `docs/manual` ([MANUAL-WIKI.md](../MANUAL-WIKI.md)).
- Required checks of `master` (branch protection, owner 2026-12-02): every job above except the macOS leg, the PHP 8.6 leg, the five
  *Browser tests (part n)* (their result job *Browser tests (full Docker stack)* is the required one, Z45) and the converters' job (P06: new, not in the list until the owner decides); *Task
  documents* (Z14) and *Way back* (Z15) added. Changing the list is the owner's decision.
- The automated reviewer (Codex) comments on each PR; findings are verified, fixed with tests and answered.

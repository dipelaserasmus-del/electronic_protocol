# Knowledge base for developers and AI agents: start here

Last update: 2026-12-23 02:06 (FR08: forwarding from the inbox); 2026-12-23 01:21 (FR02: FORWARDING.md in the table); 2026-12-23 00:34 (FR03: SENDER-NAMES.md in the table); 2026-12-22 19:03 (Z62: A15's service in the table); 2026-12-16 19:05 (Z56: the LAN names and the remote terminal in the table); 2026-12-15 12:47 (the move-day checklist); 2026-12-15 07:37 (Z55: ScheduledJobs and the Codex review in the table); 2026-12-13 14:30 (W08: the refresh-project-pages skill); 2026-12-12 18:25 (R5zl: `ReceiptRetries` in the inbox row); 2026-12-12 16:39 (R5zk: `InboxMoves` in the inbox row); 2026-12-12 12:22 (R5zj: `InboxSync` in the inbox row); 2026-12-10 09:55 (GR02: the manual in the wiki, MANUAL-WIKI.md); 2026-12-10 09:58 (GR01: the Greek edition of the manual, docs/manual/el, its glossary and parity check); 2026-12-10 05:41 (Batch 18 audit: Z17a–e, Z33, Z35 in the security reviews row; `App\Services\Auth\*` and `SafeBack` in the users row; `backups:keep-records` in the backups row); 2026-12-09 14:19 (Z28: docs/assistant, an assistant over the documents); 2026-12-08 12:46 (P06: normal folders from a full backup in the backups' row: `FullExports`, `BackupTools`, `resources/backup-tools/`); 2026-12-08 09:43 (AR05: the box of ΑΡΙΑΔΝΗ in the search row, `App\Support\Ariadne`, `AriadneCountController`); 2026-12-07 17:35 (AR01b: detaching a year in two steps, `YearDetach`, in the archive row; PC01: `attachments:pdf-report` in the files row; AR02: ΑΡΙΑΔΝΗ in its own repository; AR00: the year package of ΑΡΙΑΔΝΗ, ARCHIVE-PACKAGE.md, in the areas table; TH01: the name and the ship in the branding row; R6u: encryption in the backups row; N07: the notepad edited in one formatted mode; R6p: BACKUPS.md, the daily backup, in the areas table; Z18: the set-up and old-server guides and the sign-in listener in the areas table; Z16: the first docs-audit with the skill; R6n and HD01 in the areas table; Z14: update-manual, docs-audit, the Task documents check; Z12: the close-task skill; Z11: folder suggestions complete; ARCHITECTURE brought up to Batch 11 and P02; P02: OLD-VERSION.md, ops.sh; W03: BRANDING.md; W02: MANUAL-HTML.md; W01: BRANDING.md; K01)

How to pick up the development of this application **without reading the whole repository**: read this page, then
only the guide of the area you work on. Everything here is kept true in the same PR as the code it describes.

## Read in this order

1. **[`CLAUDE.md`](../../CLAUDE.md)**: the working rules agreed with the owner (one branch and PR per task, tests first,
   evidence, docs in every PR, the hard rules on real data). Binding.
2. **[`docs/plan/HANDOFF.md`](../plan/HANDOFF.md)**: the current state, the environment, what is open. Short.
3. **This folder**:
   - [ARCHITECTURE.md](ARCHITECTURE.md): the stack, the layers, how a request flows, where things live;
   - [CONVENTIONS.md](CONVENTIONS.md): how code is written here (and why);
   - [PITFALLS.md](PITFALLS.md): what has bitten before (environment, CI, data, git, tests).
4. **The feature guide** of the area (table below): where its code is, how it works, the rules it keeps, its tests,
   what to check before changing it.

History, when you need the «why» of something: the task's report `docs/reports/<ID>.md` (find the ID in the guide or
with `git log --grep <ID>`), the plan [`BACKLOG.md`](../plan/BACKLOG.md) / [`tasks.toml`](../plan/tasks.toml), the
batch summaries `docs/reports/BATCH-*.md`, the task log [`docs/plan/TASK-LOG.md`](../plan/TASK-LOG.md).

## The areas and their guides

| Area | Guide | Entry points |
|---|---|---|
| Protocols: the form, saving, numbering, dates, access per field, assignments, receipts | [PROTOCOLS.md](../PROTOCOLS.md) | `App\Services\Protocols\ProtocolWriter` (the only write path), `App\Livewire\ProtocolForm`, `App\Services\ProtocolNumbering`, `App\Services\Protocols\ProtocolAccess` |
| The list and search (AR05: the box of what ΑΡΙΑΔΝΗ finds in the old years) | [SEARCH-AND-LIST.md](../SEARCH-AND-LIST.md) | `App\Livewire\ProtocolList`, `App\Services\Search\*`, `App\Livewire\SearchPage`, `SearchController`; `App\Support\Ariadne`, `AriadneCountController` (AR05) |
| Inbox and e-mail (IMAP, registering e-mails, receipts, outgoing mail; the columns' own widths, R5zw; the holiday touch, HD01, HD02) | [INBOX.md](../INBOX.md) | `App\Livewire\EmailInbox`, `App\Services\Mail\*` (R5zj: `InboxSync`, the background download; R5zk: `InboxMoves`, `InboxMover`, registered now and moved later; R5zl: `ReceiptRetries`, receipts sent later), `App\Support\Mail\*`, `App\Support\Season` |
| The archive of old years, ΑΡΙΑΔΝΗ (Batch 16): the **year package**, format 1 — the contract between ΘΗΣΕΑΣ (writes) and the separate `ariadne` repository (reads): a plain folder that opens with no application, `year.sqlite`, `manifest.json`, `SHA256SUMS`, one search rule (fold); its checker (AR00) | [ARCHIVE-PACKAGE.md](../ARCHIVE-PACKAGE.md) (the format), [ARCHIVE.md](../ARCHIVE.md) (ΘΗΣΕΑΣ's side: writing packages, AR01a; ΑΡΙΑΔΝΗ, the reader, in its own repository `ariadne`, AR02), design in [BACKLOG.md](../plan/BACKLOG.md) *AR00–AR04* | `App\Services\Archive\*` (writing: `YearPackages`; the detached years: `DetachedYears`, `YearRemover`; the two steps of detaching: `YearDetach`, AR01b), `App\Livewire\OldYearsPage`, `resources/archive-format/1/`, `resources/views/archive/`, `archive:check`, `archive:packages`, `archive:detach` |
| Backups: the full backup (database + every file, a shared store with each file once, manifest, check; R6q; optional encryption with the key in .env, R6u; written out as normal folders: `ops.sh export-full` P05, *Εξαγωγή σε φακέλους* and the standalone converters next to the backups P06) and the daily backup (CSV + files, scheduler, folder off the server, e-mails; R6p); the database-only copies are gone | [BACKUPS.md](../BACKUPS.md) | `App\Services\Backups\*`, `App\Livewire\BackupPage`, `backups:full`, `backups:daily`, `backups:export`, `backups:keep-records` (kept across `./ops.sh restore`, Z33), the `scheduler` container (its jobs one after the other: `App\Support\ScheduledJobs`, Z47); `resources/backup-tools/` (P06) |
| Files: attachments, preview, the stamp, the trash, retention | [FILES.md](../FILES.md) | `App\Models\Attachment`, `App\Support\SafeFile`, `App\Services\Attachments\*`, `App\Services\Stamp\*`, `App\Services\Protocols\ProtocolTrash`, `attachments:pdf-report` (PC01) |
| Users, roles, sign-in, access control, security headers, printing | [USERS-AND-ACCESS.md](../USERS-AND-ACCESS.md) | `App\Policies\ProtocolPolicy`, `bootstrap/app.php`, `routes/web.php`, `App\Http\Middleware\*`, `App\Services\Auth\*` (`SignInCounters`, `TwoFactor`, `PasswordReconfirm`, `RememberLimit`; Z33, Z35, Z36), `App\Support\SafeBack` (Z33), `PrintController` |
| Folders (codes, retention, automatic assignments, glossary, merges) | [FOLDERS.md](../FOLDERS.md) | `App\Livewire\FolderAdmin`, `App\Services\Folders\*` |
| Related numbers (Σχετικοί αριθμοί in both protocols) | [RELATED-NUMBERS.md](../RELATED-NUMBERS.md) | `App\Services\Protocols\RelatedNumbers`, `App\Support\RelatedNumbers` |
| The first page (sign-in form under the banner), the logo top left (W01); the administrator's own pictures (W03); the name ΘΗΣΕΑΣ and the ship (TH01) | [BRANDING.md](../BRANDING.md) | `resources/views/welcome.blade.php`, `App\Support\Branding`, `components/brand-logo.blade.php`, `public/images/brand/`, `App\Livewire\BrandingPage`, `App\Services\Branding\BrandImages` |
| The manual as web pages (`manual:build`, W02; built and committed since W04, kept current by `ManualBuiltTest`; the Greek edition as `manual/el/`, `<a id>` anchors, GR01) | [MANUAL-HTML.md](../MANUAL-HTML.md) | `App\Services\Manual\ManualBuilder`, `Anchor`, `manual:build`, `public/manual/` |
| The manual in the repository's wiki, both editions, published after each merge (GR02) | [MANUAL-WIKI.md](../MANUAL-WIKI.md) | `tools/manual_wiki.py`, `.github/workflows/wiki.yml`, `tests/wiki/` |
| A question-answering assistant over the documents (which files to give it, its instructions, test questions per role; Z28) | [docs/assistant/ASSISTANT.md](../assistant/ASSISTANT.md) | [test-questions.md](../assistant/test-questions.md); kept true by the `update-manual` skill |
| Settings (Ρυθμίσεις and the `.env` values; since R6n also the sections that are whole pages: logo and banner, stamp designer, folder suggestions) | [SETTINGS.md](../SETTINGS.md) | `App\Support\SettingsCatalog` (`PAGES`), `App\Livewire\SettingsPage`, `App\Models\Config` |
| Folder suggestions (Προτεινόμενος φάκελος; Batch 11, complete: learning, rules, the suggestion in the inbox and the form) | [FOLDER-SUGGESTIONS.md](../FOLDER-SUGGESTIONS.md) | `App\Services\Folders\Suggestions\*`, `folders:suggest-eval` |
| The listed senders' names (Ονομασίες αποστολέων: *Αρχή έκδοσης*, the search; FR03) | [SENDER-NAMES.md](../SENDER-NAMES.md) | `App\Services\Senders\*`, `App\Livewire\SendersPage`, `App\Models\KnownSender` |
| Contacts and groups, and forwarding (optional, `contactsMode`; FR02, FR04, FR07, FR08) | [FORWARDING.md](../FORWARDING.md) | `App\Services\Contacts\*`, `App\Services\Forwarding\*`, `App\Livewire\ContactsPage`, `ForwardsPage`, `App\Support\ContactsMode` |
| Learning from past forwards (FR10a: the owner's offline report; not part of the application) | [FORWARD-LEARNING.md](../FORWARD-LEARNING.md) | `tools/forward_report.py`, `tests/forwards/` |
| Integrity checks (Έλεγχοι πρωτοκόλλου) | [CHECKS.md](../CHECKS.md) | `App\Services\Integrity\*`, `App\Livewire\IntegrityChecks`, `App\Services\Attachments\FileChecks` (A15) |
| Audit log (Ιστορικό ενεργειών) | [AUDIT-LOG.md](../AUDIT-LOG.md) | `App\Services\Audit\*`, `App\Models\Concerns\Audited`, `App\Livewire\AuditHistory`, `App\Listeners\AuditAuthEvents` (sign-in, Z17a) |
| Smaller parts without a guide | — | the notepad (`NotesController`, `resources/modern/notes.js`, `UserNote`; N07: one `contenteditable` mode, stored as N05's markdown through `render()` / `serialize()`), user preferences (`App\Support\UserPreferences`, `PreferencesController`; shown under ⚙ of each page: `components/page-preferences.blade.php`, R3l), the log viewer (`App\Livewire\LogViewer`, `App\Services\Logs\*`), the layout and menus (`layouts/modern.blade.php`, `App\Support\Navigation`) |
| Data between the old and the new version, both ways; backup and restore of everything (`ops.sh`, sysops only); the update to a new version `ops.sh update [--back]` (P09, P11) and `ops.sh cleanup` (P10) | [OLD-VERSION.md](../OLD-VERSION.md) | `ops.sh`, `App\Services\Legacy\LegacyExporter`, `legacy:export`, `migrate:adopt-legacy` |
| Running it: development, the real-data copy, the move to production | [DEVELOPMENT.md](../DEVELOPMENT.md), [LOCAL-REAL-DATA.md](../LOCAL-REAL-DATA.md), [DEPLOYMENT.md](../DEPLOYMENT.md) and its printable [MOVE-DAY-CHECKLIST.md](../MOVE-DAY-CHECKLIST.md); set-up of a new PC [LOCAL-SETUP.md](../LOCAL-SETUP.md), VS Code on [Fedora](../VSCODE-FEDORA.md) / [macOS](../VSCODE-MACOS.md); the old server's two open gaps until the move, if the owner changes their mind: [BLOCK-REGISTRATION.md](../BLOCK-REGISTRATION.md), [BLOCK-PUBLIC-EMAIL-COPIES.md](../BLOCK-PUBLIC-EMAIL-COPIES.md); the office's LAN names (P20) in the manual's [lan-names.md](../manual/sysops/lan-names.md) (`tools/windows/protokollo-hosts.*`), the server's remote terminal over SSH (P23) in [remote-terminal.md](../manual/sysops/remote-terminal.md) | `dev.sh`, `docker-compose*.yml`, `Dockerfile`, `docker/` |
| The manual for users, administrators and system operators, in English and in Greek (`docs/manual/el/`, GR01) | [docs/manual/](../manual/README.md) · the Greek words and style: [GLOSSARY-EL.md](GLOSSARY-EL.md) | screenshots: `e2e/tests/manual-screens.spec.js` (`MANUAL=1`); both editions alike: `python3 tools/manual_parity.py` (CI) |
| Versions and security reviews | [VERSIONS.md](../reports/VERSIONS.md), [Z03.md](../reports/Z03.md); second review [Z17a](../reports/Z17a.md)–[Z17e](../reports/Z17e.md); third review [Z33.md](../reports/Z33.md); penetration test [Z35.md](../reports/Z35.md); Codex reliability review [Z48.md](../reports/Z48.md) (R01–R09, fixed in Z47–Z54) | `composer.lock`, `package-lock.json` |

## When you change something

Closing a task (report, tracker, HANDOFF, OWNER-TODO, this knowledge base, PR, CI, review, merge): follow the
`close-task` skill, [`.claude/skills/close-task/SKILL.md`](../../.claude/skills/close-task/SKILL.md). Claude Code loads it
by itself; other tools can read it as a checklist. Two more skills (Z14):
[`update-manual`](../../.claude/skills/update-manual/SKILL.md) (the manual's pages and pictures after a change people
see; `close-task` calls it) and [`docs-audit`](../../.claude/skills/docs-audit/SKILL.md) (all documents against the plan
and the code, at the end of a batch); [`refresh-project-pages`](../../.claude/skills/refresh-project-pages/SKILL.md) (W08)
refreshes the three project pages (versions, ledger, PR Log) in English and Greek on the site, the wiki and claude.ai. CI's *Task documents* check (`docs/plan/tools/check-task-docs.py`) refuses a
task's PR without its report, tracker line, log rows and OWNER-TODO update.

- The guide of the area is updated in the same PR (its «Last update» stamp too); a new area of some size gets a guide
  in the same format (the existing ones are the model: For users / For developers and AI assistants → Where the code
  is, How it works, The rules the code keeps, Before changing it, Tests).
- A screen that changes: retake the manual's pictures and fix the manual's page (`docs/manual/`).
- A lesson that cost time: one line in [PITFALLS.md](PITFALLS.md).

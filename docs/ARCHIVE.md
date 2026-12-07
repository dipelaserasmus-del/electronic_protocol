# The archive of old years (ΑΡΙΑΔΝΗ)

Last update: 2026-12-07 16:04 (AR01c: ΘΗΣΕΑΣ knows the detached years: the record `detached_years`, the signed ledger, the Protocol scope and the explicit filters, the write guards, the links to ΑΡΙΑΔΝΗ, `YearRemover`, the backups and restores; AR03: ΑΡΙΑΔΝΗ checks the archive and its second copy; AR04: ΑΡΙΑΔΝΗ's manual for every role, ΘΗΣΕΑΣ's manual points to it; AR02: ΑΡΙΑΔΝΗ in its own repository, `ariadne`; AR01a: year packages written from *Παλαιά έτη (ΑΡΙΑΔΝΗ)* by the scheduler into `ARCHIVE_DIR`,
checked there before they are put in place)

Old protocol years leave ΘΗΣΕΑΣ for **ΑΡΙΑΔΝΗ**, a separate, read-only application in its own repository (`ariadne`)
that reads one **year package** per year from an archive folder on another drive. The design and the owner's decisions
are in [BACKLOG.md](plan/BACKLOG.md), *AR00–AR04*; the package's format, the contract between the two applications,
is [ARCHIVE-PACKAGE.md](ARCHIVE-PACKAGE.md). This guide is ΘΗΣΕΑΣ's side.

| Step | Task | State |
|---|---|---|
| The format of a year package and its checker | AR00 | done |
| ΘΗΣΕΑΣ writes a year package (this page's first part) | AR01a | done |
| ΑΡΙΑΔΝΗ reads the packages ([github.com/dipelaserasmus-del/ariadne](https://github.com/dipelaserasmus-del/ariadne)) | AR02 | done |
| ΑΡΙΑΔΝΗ's documents and its manual for every role ([its manual](https://github.com/dipelaserasmus-del/ariadne/blob/master/docs/manual/README.md)) | AR04 | done |
| ΑΡΙΑΔΝΗ checks the archive and its second copy (`ARCHIVE_COPY_DIR`, weekly at night, *Κατάσταση*) | AR03 | done |
| ΘΗΣΕΑΣ knows the detached years (links, guards, backups) | AR01c | done |
| Detaching a year in two steps | AR01b | |

## The archive folder

- The host's **`ARCHIVE_DIR`** (`.env`; empty: `storage/archive`) is mounted as **`/mnt/archive`** in the `app` and
  `scheduler` containers (`docker-compose.yml`), like `OFFSITE_BACKUP_DIR`. `config('archive.root')` is
  `/mnt/archive`; tests point it to a temporary folder.
- The owner's real copy (`docker-compose.real.yml`) mounts `local-data/archive` there instead: real years' packages
  never go to the project's `storage/archive`. `./dev.sh real up` creates it and makes it writable.
- In production the system operator chooses another drive or a network share; about **72 GB a year** (owner's
  figures, 2026-12-07). Nothing is encrypted: guarding the folder is the administrator's job (owner).
- Inside it: `<year>/` one package per year, `.<year>.partial/` while one is written, `index.html` the list of years
  (written again after each package; not part of any package), `.detached-years.json` (AR01c: a copy of the ledger of
  the detached years, below; not part of any package or of the package format: ΑΡΙΑΔΝΗ reads only the year folders).

## Writing a package (AR01a)

**The page.** *Διαχείριση → Παλαιά έτη (ΑΡΙΑΔΝΗ)* (`/old-years`, `App\Livewire\OldYearsPage`), administrators only:
its own page, not a section of the backups (owner, 2026-12-07: detaching removes data, a backup does not). One row
per protocol year (`YearPackages::years()`): protocols, files and their size, the year's package in the folder (its
date, counts, path, last check), and the one action that applies: *Δημιουργία πακέτου* / *Νέο πακέτο* (a closed year
with protocols and a ready folder), *Ακύρωση* (waiting or being written), *Έλεγχος*. The folder's path, whether it
is there and writable, and its free space are shown above the table. The page refreshes itself while a package is
written or checked; a warning when the scheduler has not run for a few minutes (as on the backups page).

**Rules** (`YearPackages::request()`): only a **closed** year (before the year in use, `YearArchives::currentYear()`),
with protocols, the folder ready, room for the year's files plus 2 % and 256 MB; one package at a time.

**The work** (`archive:packages`, every minute, in the background, `withoutOverlapping(1440)`): `YearPackages::work()`
holds the full backups' lock (`FullBackups::exclusively()`): no restore changes files while a package reads them, no
backup is written meanwhile (the scheduled one catches up after). A package or a check cut off (the server switched
off) is closed at the next run and its `.partial` folder removed.

**The writer** (`YearPackageWriter::write()`), reading only:

1. `year.sqlite` built in `storage/framework/archive/` (SQLite's locks are unreliable on a share), from the tables:
   protocols of `etos = year` (names written in; assignments `d` → `handle`, `e` → `inform`; ΑΔΑ of their live
   attachments), the protocols' trash (`trashed_protocols`) of the year, the history (`audit_log` of those protocols,
   no IP), the folders (`keepvalues`), the users named (name and username only). `protocols.search` is the folded
   text (`PackageFormat::fold`).
2. Every attachment, also in the trash and of deleted protocols, copied to `files/<YYYY-MM>/<number>/<n>-<name>`
   (`files/deleted/<id>/…`), hashed while copied. One the application lists but no longer has goes to
   `missing_files` (said on the page and in the package), never a reason to refuse the year.
3. The pages (Blade views `resources/views/archive/*`, assets `resources/archive/assets/`): `index.html` with the
   search (`assets/search.js` over `assets/register.js`), a page per protocol, the register by month,
   `register/deleted.html`; `register.csv` (UTF-8 with BOM, «;», a cell starting with `= + - @` kept as text: Z17c,
   `AuditHistory::csvText`); `README.txt` in Greek; `manifest.json`; `SHA256SUMS`.
4. **Checked in the archive folder** (`PackageChecker`, full: every file read back from the archive disk).
5. **The year compared before and after** (`YearPackageWriter::fingerprint()`: counts, last changes, the newest
   history entry of its protocols): a year changed while it was written fails («άλλαξε όσο γραφόταν»).
6. `.<year>.partial` renamed to `<year>`; a package already there renamed aside first and removed after; the folder's
   `index.html` written again.

The row (`year_packages`) keeps the counts, the folder, the manifest's SHA-256, the last check. A new package of the
same year marks the older row `cancelled` («Αντικαταστάθηκε από νεότερο πακέτο»).

## The detached years (AR01c)

ΘΗΣΕΑΣ's side of a year that leaves it for ΑΡΙΑΔΝΗ. AR01b adds the two steps on *Παλαιά έτη* (lock, then remove for
good, behind their gates); AR01c is everything those steps rely on. Until AR01b, nothing in the application moves a
year out of *open* (the tests put a year in a state with `DetachedYears::forceState()`).

**The record.** `detached_years` (model `App\Models\DetachedYear`): one row per year that ever left *open*, with its
state, the package it was checked against (`package_*`, `digest`), the full backup of the gate, who and when for each
step, and after the removal its counts and what the backups let go of (`released_at`, `released_bytes`,
`release_error`). The states:

| State | Frozen (nothing of it changes) | Hidden (gone from the application) | Rows may be deleted |
|---|---|---|---|
| `open` (or no row) | | | |
| `lock_requested`, `locking` | ✓ | | |
| `locked`, `remove_requested` | ✓ | ✓ | |
| `removing`, `removed` | ✓ | ✓ | ✓ |

The row stays for ever (the year is in ΑΡΙΑΔΝΗ); it is kept across every restore (`FullRestores::KEPT_TABLES`, with
`year_packages`). `detached_year_files` is AR01b's working plan of the removal (path, the package's SHA-256, done);
`year_packages.digest` the year's full-content digest at packaging (`DetachedYears::digest()`, also checked before and
after the package is written: a year changed meanwhile fails «άλλαξε όσο γραφόταν»).

**The ledger** (`App\Services\Archive\DetachedLedger`): the record outside the database, `detached-years.json`, signed
with HMAC-SHA256 under `APP_KEY`, in three places: `storage/app/arxeio/backups/` (a restore never touches it), the
full backups' folder (and every folder full backups were written to), the archive folder (`.detached-years.json`).
Written whole (a temporary file renamed) after every change of state (`DetachedYears::changed()`) and by the guard
when a copy is missing or old. An entry of the wrong shape (unknown state, unreadable time) is left out of its copy,
which then does not verify; one bad copy never stops the guard or a restore. Merged into the table after a load
(`DetachedYears::mergeLedgers()`): a copy that verifies wins over one that does not whatever its date; then `removed`;
then the newest change. A copy that does not verify may only make a year more restricted (open → `locked` with an
error), never open one; no entry moves a year out of `removing` / `removed` or out of a removal that started. A removed year that only a ledger knows is trusted only when the signature holds, its
package in the archive has the manifest the entry names, and the year is old enough (`newestDetachable()`);
otherwise it is only hidden and frozen (state `locked` with an error, an e-mail «ΣΦΑΛΜΑ»). A ledger never decides what
the backups let go of: only the table's `removed()` does.

**`App\Services\Archive\DetachedYears`** (static; the table read raw and memoised per process: `forget()` after every
change, after a database load, in long jobs): `frozen()`, `hidden()` (the table, and any ledger entry on this server's
disk, so a raw load hides at once), `removed()`, `purgeable()` (the table only); `assertWritable()`,
`assertProtocolWritable()`, `assertAttachmentWritable()` (the message «Το έτος 2019 είναι κλειδωμένο ή έχει
αποσπαστεί στο αρχείο ΑΡΙΑΔΝΗ: …»; `YearDetached` is a 409, or a message in the form); `excludeAttachments()` /
`excludeAudit()` (NOT EXISTS with an IS NULL branch); `newestDetachable()` = max(calendar year, `yearInUse`, the
newest protocol year) − 4; `digest()`; `released()` / `filterManifest()` (the backups, see BACKUPS.md); `reapply()`;
`guard()`; `summary()` / `backupLines()`; `boot()` (the model safety net).

**Hiding.** One global scope, `App\Models\Scopes\HideDetachedYears`, on `Protocol` only: `etos NOT IN (hidden)`, and
nothing at all when no year is hidden (the same SQL as before, a test compares it). It fails closed: a reader nobody
thought of shows nothing of a hidden year — the list, the search, printing and Excel, the checks, gaps and date order,
suggestions, similar protocols, folders, the daily archive, related numbers, `/goto`, the home page, the users'
open assignments (through `whereHas`), the bindings of `/home/{protocol}` and `/receipt/{protocol}` (404). The other
models get no scope (the package writer and the audit retention read them); explicit filters instead: the list's
user menu (a raw join), the expired files, both tabs of the trash, the history page and its CSV, the folder
suggestions' training set; and with *frozen* instead of *hidden*: the trash's and the history's daily clean-ups, the
expired files' «move to the trash», `attachments:fill-metadata`, `stamp:old`, the folder rules applied to existing
protocols (so nothing changes a frozen year and its digest). The readers that must see every row bypass the scope
(`Protocol::allYears()` or the table raw): the numbering (`next`, `exists`, the empty-book rule), the form's number
check, the trash's «number taken» check, the in-use counts of users and folders (a user or folder used only by a
locked year is still in use), the folder merge's refusal, the package writer, `YearPackages`, the backups and
restores, the test restore, `legacy:export` (a locked year is still exported; a removed one has no rows),
`DetachedYears`, `YearRemover`. The list is in docs/agent/ARCHITECTURE.md; a test keeps every raw query on the
protocols' tables in an allow-list.

**Freezing** (every role, «Έλεγχοι καταχώρισης» on or off): `ProtocolWriter::validate()` refuses a save into, out of or
inside a frozen year (outside the `protocolValidate` block; it reads the stored year again, so a form opened before
the lock is refused too; this covers new protocols, edits, copies, e-mail registration and new files); every other
writer method (`markDone`, `assign`, `delete`, `removeAttachment`, `renameAttachment`, `emailReceipt`) refuses first;
`ProtocolTrash` (trash, restore — also its «new number in the year in use» —, purge), `Attachments\Trash` (trash,
restore, purge; they save quietly, so no model event sees them), the stamp's place; related numbers never write into
a frozen protocol; a folder with protocols of a frozen year is not merged («Ο φάκελος έχει πρωτόκολλα του
κλειδωμένου έτους …»); the year in use cannot be a frozen year; a package of a frozen year is not written again. The
model safety net (`DetachedYears::boot()`, from `AppServiceProvider`): saving or deleting a `Protocol`, `Attachment`,
`ProtocolAssignment` or `TrashedProtocol` of a frozen year throws, checked against the table at that moment. A write
that slipped in anyway (an edit that passed validation milliseconds before the freeze) changes the digest, which AR01b
compares after the freeze and again before removal: it can fail a lock, never lead to a deletion.

A recovery (`FullRestores::recover()`) is refused before it loads anything when the package of a removed year is not
in the archive as recorded («συνδέστε πρώτα τον φάκελο του αρχείου»): after the load only the package proves the year
removed. The trash's «Άδειασμα κάδου» leaves a locked year's files (and says how many); its buttons are not offered on a
frozen year's rows, and a refused action is a message.

**Files.** `/download`, `/preview`, `/trash/{id}/download` and the stamp's place answer 404 for a file of a hidden year,
for administrators too (before their fallback for a file whose protocol is not found).

**Links to ΑΡΙΑΔΝΗ** (`App\Support\Ariadne::url()`, setting `ariadneUrl`, docs/SETTINGS.md): `/protocol/N/Y`,
`/home/{id}` and `/goto` of a hidden year show «Το έτος 2019 έχει μεταφερθεί στο αρχείο ΑΡΙΑΔΝΗ (μόνο για ανάγνωση)»
and «Άνοιγμα στην ΑΡΙΑΔΝΗ» (`<url>/2019/protocol/5`, every role: ΑΡΙΑΔΝΗ has no sign-in), the same page whether or not
the number existed; a related number of a hidden year is a grey tag linked there (form and list); a search
`αρ:5/2019` says so; the list and the search name the hidden years.

**`App\Services\Archive\YearRemover`**: `plan()` (the year's protocols, its deleted protocols — one whose id is live in
another year left out —, all their attachments, history, and the files no other row refers to, each inside
`storage/app` and outside the backups' folders), `purgeRows()` (chunks of protocol ids selected again by year, each in
its own transaction with a canary: the rows of every other year counted before and after, any difference rolls the
chunk back; idempotent, resumable; queries, so the model safety net never sees them), `purgeFiles()` (AR01b's plan:
each file deleted only when its SHA-256 is the package's; a mismatch or a file the package lacks stops everything with
the rows untouched; the stamped copies too), `deleteMatchingPackage()` (the guard's: a file whose content is one of
the package's). A removed year's **history leaves ΘΗΣΕΑΣ with it** (owner, 2026-12-07; it is in the package, without
IP addresses; docs/AUDIT-LOG.md). What stays: the row, the detach entries (`entity_type 'year'`), the ledgers, users,
folders, settings; the year's archive zip `year-<Y>.zip` too (owner, 2026-12-07: the administrators delete it if they
wish).

**The guard** (`archive:detach`, every minute; `archive:detach --heal` after a load by hand, called by `ops.sh restore`,
`restore-full` and `import-old`): the ledgers merged and written again; the rows of a removed year that came back with
a raw load deleted (its files only when they are the package's, under the backups' lock); the backups let go of a
removed year's files (`FullBackups::collect()` on every store; retried hourly with `release_error` while a store
cannot be read).

**E-mails** (`BackupNotifier::sendDetached()`, view `emails/detached-year`): to every active administrator, whatever
their backup e-mail choice (owner, 2026-12-07), and `BACKUP_NOTIFY_EMAILS`: a year re-applied after a restore or a
load, a ledger that does not verify. AR01b adds the steps' e-mails.

**Rules for changes here.** A new reader of protocols needs nothing (the scope); a raw query on `protocols`,
`attachments`, `trashed_protocols` or `audit_log` is reviewed and added to the allow-list
(`DetachedYearsScopeTest::test_raw_sql_sites_are_in_the_allow_list`); a new writer of a protocol or attachment calls
`assertProtocolWritable()` / `assertAttachmentWritable()` first (and a new raw writer must); a new reader of a backup's
manifest files uses `filterManifest()` (docs/BACKUPS.md); YearRemover never takes a year from user input.

## ΑΡΙΑΔΝΗ (AR02)

A separate application in its own public repository, **`ariadne`** (on the owner's computer at
`.claude/worktrees/ariadne`, ignored by this repository, so git works there). It reads the packages from the same
folder (`ARCHIVE_DIR`, mounted read-only at `/archive`), never ΘΗΣΕΑΣ's code or database. Its copy of the contract
(`resources/archive-format/1/`, `docs/ARCHIVE-PACKAGE.md`) is compared with this repository's master by its CI: change
the format here first, then copy it there. Its own rules: its `CLAUDE.md`.

## Rules for changes here

- The package's format is the contract with ΑΡΙΑΔΝΗ: change [ARCHIVE-PACKAGE.md](ARCHIVE-PACKAGE.md) and
  `resources/archive-format/1/` first, keep `archive:check` and `YearPackageFormatTest` right, and copy the change to
  the `ariadne` repository.
- Writing a package only **reads** the application's data. Anything that removes a year is AR01b, behind its gates;
  AR01c's `YearRemover` is only ever called for a year in `removing` / `removed` (the record says so, never a user).
- Never in a web request: a year is hours of copying.

## Tests

`tests/Feature/YearPackagesTest.php` (a whole package of an invented year: files live, in the trash, of a deleted
protocol and lost; names, history, search; escaped pages; the CSV's formulas; nothing in the application changed; the
rules; a year changed while written; cancel; a new package replacing the old; the check finding damage; a cut-off run;
the page for administrators only) and `tests/Feature/YearPackageFormatTest.php` (the format and the checker).
AR01c: `DetachedYearsScopeTest` (every reader, the unchanged SQL, the bypasses, the raw-SQL allow-list),
`DetachedYearsGuardTest` (every writer and role, the safety net, the daily clean-ups), `DetachedYearsRoutesTest`,
`DetachedYearsLinksTest`, `DetachedLedgerTest`, `YearRemoverTest`, `FullBackupDetachedTest`, `FullRestoreDetachedTest`,
`RestoreTestDetachedTest`, `BackupPageDetachedTest`; fixture `tests/Support/DetachedYearsFixture.php`.

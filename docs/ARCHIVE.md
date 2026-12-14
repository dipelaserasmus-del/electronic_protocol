# The archive of old years (ΑΡΙΑΔΝΗ)

Last update: 2026-12-15 01:04 (Z49: a busy numbering lock refuses the year's lock); 2026-12-10 04:25 (Z35 P12: the password's limit shared with the restore, `PasswordReconfirm`); 2026-12-09 23:50 (Z30 audit: Z25's notice that the scheduled jobs are paused); 2026-12-08 09:43 (AR05: the search also counts what ΑΡΙΑΔΝΗ finds in the detached years, the box and its button in «Links to ΑΡΙΑΔΝΗ», the `/search/count` contract between the two applications, `ARIADNE_INTERNAL_URL`); 2026-12-08 09:30 (Z24: «Επαναφορά» from `remove_checking`, not `removing`; AR01b re-review: a proven removal merges when the archive is back, «Επαναφορά» and recovery refuse it; a file counted right before its deletion; AR01b review: `remove_checking`, the ledger's `removal_started_at`, counts kept across stops, the stamped copies, the backup gate; AR01b: detaching a year in two steps, `YearDetach`, the gates, the state machine, the scheduler's checks, the removal and its resume, the page's states, the e-mails; AR01c: ΘΗΣΕΑΣ knows the detached years: the record `detached_years`, the signed ledger, the Protocol scope and the explicit filters, the write guards, the links to ΑΡΙΑΔΝΗ, `YearRemover`, the backups and restores; AR03: ΑΡΙΑΔΝΗ checks the archive and its second copy; AR04: ΑΡΙΑΔΝΗ's manual for every role, ΘΗΣΕΑΣ's manual points to it; AR02: ΑΡΙΑΔΝΗ in its own repository, `ariadne`; AR01a: year packages written from *Παλαιά έτη (ΑΡΙΑΔΝΗ)* by the scheduler into `ARCHIVE_DIR`,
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
| Detaching a year in two steps (this page, «Detaching a year») | AR01b | done |
| ΘΗΣΕΑΣ's search also counts what ΑΡΙΑΔΝΗ finds in the old years, with a button to the same search there (ΑΡΙΑΔΝΗ's `/search/count`; [SEARCH-AND-LIST.md](SEARCH-AND-LIST.md#the-box-of-αριαδνη-ar05)) | AR05 | done |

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
good, behind their gates: «Detaching a year» below); AR01c is everything those steps rely on. Only those steps (and the
ledger's merge) move a year out of *open*; tests may also put a year in a state with `DetachedYears::forceState()`.

**The record.** `detached_years` (model `App\Models\DetachedYear`): one row per year that ever left *open*, with its
state, the package it was checked against (`package_*`, `digest`), the full backup of the gate, who and when for each
step, and after the removal its counts and what the backups let go of (`released_at`, `released_bytes`,
`release_error`). The states:

| State | Frozen (nothing of it changes) | Hidden (gone from the application) | Rows may be deleted |
|---|---|---|---|
| `open` (or no row) | | | |
| `lock_requested`, `locking` | ✓ | | |
| `locked`, `remove_requested`, `remove_checking` (AR01b: the removal's check, nothing deleted) | ✓ | ✓ | |
| `removing` (always with `removal_started_at`: past the point of no return), `removed` | ✓ | ✓ | ✓ |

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
`αρ:5/2019` says so; the list and the search name the hidden years («Τα έτη 2015, 2016 βρίσκονται στο αρχείο ΑΡΙΑΔΝΗ»;
AR05: «Το έτος 2015 βρίσκεται …» for one year). AR05: with *Αναζήτηση και στην ΑΡΙΑΔΝΗ* on (`ariadneSearch`), the
search results also show «Στο αρχείο ΑΡΙΑΔΝΗ (παλαιά έτη) βρέθηκαν [επίσης] N πρωτόκολλα (2015: 12).» with the button
«Αναζήτηση στην ΑΡΙΑΔΝΗ» (`<url>/search?…&years=<the hidden years>`, a new tab), for every user, only when ΑΡΙΑΔΝΗ
finds something; the server asks ΑΡΙΑΔΝΗ's `/search/count` (below) after the results are shown. Which searches can be
passed on, the 1 s rule, the cache and the down flag: [SEARCH-AND-LIST.md](SEARCH-AND-LIST.md#the-box-of-αριαδνη-ar05).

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
load, a ledger that does not verify, and AR01b's steps (below).

**Rules for changes here.** A new reader of protocols needs nothing (the scope); a raw query on `protocols`,
`attachments`, `trashed_protocols` or `audit_log` is reviewed and added to the allow-list
(`DetachedYearsScopeTest::test_raw_sql_sites_are_in_the_allow_list`); a new writer of a protocol or attachment calls
`assertProtocolWritable()` / `assertAttachmentWritable()` first (and a new raw writer must); a new reader of a backup's
manifest files uses `filterManifest()` (docs/BACKUPS.md); YearRemover never takes a year from user input.

## Detaching a year (AR01b)

Two steps on *Παλαιά έτη (ΑΡΙΑΔΝΗ)*, by an administrator; the long work only in the scheduler, never in a web request
(the page's actions only write rows). `App\Services\Archive\YearDetach`.
While the scheduler runs but its jobs wait (`SchemaGate`: new code before `migrate`, or the database not answering)
the page says so (`SchedulerHeartbeat::paused()`, notice `#scheduler-paused`) and polls every 15 s (Z25).

**The state machine.** Every transition is a conditional `UPDATE … WHERE id = ? AND state = ?` (`YearDetach::move()`):
a click and the scheduler never both win.

```
open ─«Κλείδωμα & απόκρυψη…» (gates, 2 confirmations, year typed, password; under ProtocolNumbering::locked)─▶ lock_requested (FROZEN)
lock_requested ─scheduler claims─▶ locking ─every check ok─▶ locked (FROZEN + HIDDEN, remove_after = +24 h)
lock_requested | locking ─«Ακύρωση» / a check fails / cut off 3 times─▶ open (+ error)
locked | remove_requested | remove_checking ─«Επαναφορά» (one click)─▶ open
locked ─(now ≥ remove_after, no error) «Οριστική αφαίρεση…» (year typed, password, «κατανοώ»)─▶ remove_requested
remove_requested ─scheduler─▶ remove_checking [check, nothing deleted] ─any proof fails─▶ locked (+ error)
remove_checking [check ok] ─state removing + removal_started_at in one UPDATE: THE POINT OF NO RETURN─▶ removing [files → rows] ─▶ removed ─▶ backups let go
removing [after it] ─a file differs / a canary / a stop─▶ blocked ─«Συνέχεια…» (password)─▶ goes on
```

**Step 1, the request** (`requestLock()`; the page's checklist is `lockProblems()`, the same gates with ✓ / ✗ and a link
to fix each): an administrator; the password (`PasswordReconfirm`, Z35: at most 5 wrong a minute per administrator, and 20 in 15 minutes together
with the restore's); the year typed;
two confirmations, «Η ΑΡΙΑΔΝΗ δείχνει το έτος» (link `Ariadne::url(Y)`) and «Το αρχείο έχει δεύτερο αντίγραφο (ευθύνη
των διαχειριστών)» (link `<url>/status`, ΑΡΙΑΔΝΗ's copy check, AR03). Then the gates:

1. an old year: `Y ≤ newestDetachable()` — never the current year and the three before it, also with `yearInUse` set
   lower or a protocol of a later year («Το τρέχον έτος και τα τρία πριν από αυτό δεν αποσπώνται (νεότερο: 2022)»);
2. the year has protocols (live or deleted);
3. it is open and no other year is in a step (one at a time);
4. **the package** (`packageProblem()`): the year's current `YearPackage` is `ok`, checked `ok`, not busy, has a digest
   (written by AR01c or later), lies in the archive folder now, its `manifest.json` has the SHA-256 recorded, the
   manifest's counts are the application's (`YearPackageWriter::countsProblem()`: protocols, assignments, attachments
   with the missing files, deleted protocols, history) and the year's `fingerprint()` is the one stored at packaging
   (`year_packages.fingerprint`, AR01b) — the cheap look; the full digest is the scheduler's;
5. **the full backup** (`backupProblem()`): the newest full backup that is `ok`, **checked** (`verify_status ok`),
   finished within the last **24 hours** (`BACKUP_HOURS`, owner, 2026-12-07) and whose manifest's `scope.years` holds
   the year; a later backup not checked does not hide it (a backup or check under way is refused by gate 6);
6. nothing busy: no full backup or its check, restore, package or package check waiting or running.

Inside `ProtocolNumbering::locked()` (GET_LOCK and a transaction, so no number of the year is taken or restored in
between; Z49: when that lock is not free within 15 s nothing is done and the page says so) the row becomes `lock_requested` with the package (`package_*`, `digest`, the manifest's counts), the backup
and the confirmations; from that moment the year is **frozen** (AR01c's guards) but still listed. The ledgers are
written, `year_lock_requested`, an e-mail.

**The lock's check** (`work()`, state `locking`): the gates again (the backup's age at the job's start), the package
still the one asked for, a quick `digest(Y)`, then `PackageChecker` in full (every file of the package read again; a
progress «X/Y αρχεία» on the page; between files it looks at the row: «Ακύρωση» or «Επαναφορά» stops it with nothing
changed), the manifest's SHA-256 and the counts again, and the full digest once more after the long read. All equal:
`locked`, `locked_at`, `remove_after = locked_at + 24 h` (`WAIT_HOURS`); the year is **hidden**. Anything else: `open`
with the reason, `year_lock_failed`, an e-mail «ΣΦΑΛΜΑ». A check cut off (the server stopped: `locking` found while
the scheduler holds the lock) is asked again, at most 3 times (`detached_years.attempts`), then given up.

**«Επαναφορά»** (`unlock()`, one click with a confirmation, no password: owner): `open` from `lock_requested`,
`locking`, `locked`, `remove_requested` and `remove_checking` (the removal's check, before its point of no return); the plan is dropped; the year
is as it was (nothing of it changed while frozen). After the point of no return: «Η αφαίρεση έχει ήδη ξεκινήσει: δεν
αναιρείται.» «Ακύρωση» while the lock is checked is the same call (`cancel()`).

**Step 2, the request** (`requestRemove()`): `locked`, `now ≥ remove_after` (the page says «από 08/12/2026 14:30»),
no error on the row (an error after a failed check keeps it disabled with the reason: «Επαναφορά», a new package if
needed, a new lock), the password, the year typed, «Κατανοώ ότι είναι οριστικό…», the year still old enough, the
archive folder there with the `manifest.json` recorded at the lock, nothing busy. Then `remove_requested`,
`year_remove_requested`, an e-mail.

**The removal** (`work()`):

- **A, the check, nothing changed** (state `remove_checking`; review of AR01b: not `removing`, which AR01c's restore,
  re-apply and ledger merge treat as past the point of no return — so a check cut off and followed by a restore or a
  raw load never deletes anything): the package in full again; its manifest as
  at the lock; `digest(Y)` as at the lock; the counts; then **the plan** (`detached_year_files`): every file of
  `YearRemover::plan()` (no other row refers to it) hashed now — its SHA-256 must be one of the package's files (the
  package's entries carry the package's own sequence numbers, not the application's attachment ids, so a file is
  matched by content); a file missing now is recorded as not in the package. A file of the year whose content is not
  in the package refuses the removal. Any failure: back to `locked` with the error, `year_remove_failed`, an e-mail;
  nothing deleted. «Επαναφορά» still works here.
- **B, the point of no return**: `remove_checking` → `removing` with `removal_started_at`, one conditional update; the
  ledgers (`removing` with `removal_started_at`, part of the signed entry),
  `year_removal_started`, an e-mail. From here the page offers no undo.
- **C, the files** (`YearRemover::purgeFiles()`): each deleted only when its SHA-256 is the package's, and only if no
  other row refers to it now; each file's outcome (its bytes, recorded just before it is deleted, or kept for another
  row) is in the plan, one row per path, so the totals survive a crash or a stop without counting a file twice. Then the stamped copies of **every** attachment of the year (a cache),
  whatever became of the original (missing, kept, deleted before a crash). A file that differs, or one missing at the plan that is back,
  **stops** the removal (`blocked`, the reason, `year_removal_stopped`, an e-mail «ΣΦΑΛΜΑ», the banner) with the rows
  untouched.
- **D, the rows** (`YearRemover::purgeRows()`, chunks with the canary; each chunk's counts added to `removed_counts`
  inside the chunk's own transaction), then a check that nothing of the year is left in any table.
- **E, the end**: `removed`, `removed_at`, `removed_counts` (rows, files and bytes deleted, files kept for another
  row, orphans: files in the same folders that no row refers to, never touched); the plan emptied; the ledgers; the
  full backups let go of the year's files (`DetachedYears::release()`; a store that cannot be read: `release_error`,
  retried hourly by the guard); `year_removed`; an e-mail with the counts, the space freed and that the year-archive
  zip `year-<Y>.zip` is **kept** (owner, 2026-12-07).

**The ledger after a load.** A ledger entry carries `removal_started_at` once the removal passed its point of no
return (older copies have no such key). Merged into the table (`mergeLedgers()`), a `remove_checking` entry, or a
`removing` one without its start, becomes `locked` with the error «Η αφαίρεση διακόπηκε … πριν ξεκινήσει η διαγραφή
(τίποτα δεν διαγράφηκε)» — never the point of no return. A
signed entry that **proves** a removal (`removed`, or `removing` with its start; `DetachedYears::provesRemoval()`)
merges whatever its date: kept only `locked` while its package is not in the archive, it becomes `removing` (and the
removal ends) once the archive is mounted again; meanwhile «Επαναφορά» refuses it («Η αφαίρεση του … έχει ήδη
ξεκινήσει …: δεν αναιρείται»), the ledgers are not written over it, and a recovery without the archive is refused
before anything is loaded (`removedForRecovery()` counts it).

**Resuming.** Every phase is idempotent and the state says where to go on: `removing` resumes at C (a plan lost to a restore or a load is made again from the rows left and the package); a crash in the
middle (the process dies) leaves the row as it is and the next run goes on; `blocked` waits for «Συνέχεια…»
(`resume()`, the password; `year_removal_resumed`) after an administrator fixed the cause (e.g. put back the file
that differs). One run works at most 11 hours (`BUDGET_SECONDS`, the backups' lock holds 12), then stops cleanly: a
check goes back to waiting, a removal goes on at the next run.

**The scheduler.** `archive:detach` (every minute, in the background): the guard (AR01c), then `YearDetach::work()`
under `FullBackups::exclusively()` (null, tried again next minute, when a backup, package or restore holds it). Not with
`--heal`. While a removal is past its point of no return, backups and packages wait (AR01c).

**Downloads while frozen.** A download of a file of a frozen year is recorded in the history without its protocol
(`context.frozen_year`): the year's own history must stay as its package has it, or the lock's digest would fail.

**The banner** (`YearDetach::alert()`, after the backups' alerts in `partials/daily-backup-alert`): a removal that
stopped, an error after the point of no return, or a year hidden by a ledger that does not verify; linked to
*Παλαιά έτη (ΑΡΙΑΔΝΗ)*, until «Το είδα» (`POST /detachedYearSeen/{id}`).

**The page's rows** (data attribute `data-detach`): *Στην εφαρμογή* (with a checked package: «Κλείδωμα &
απόκρυψη…», or for a recent year «Δεν αποσπάται: το τρέχον έτος και τα τρία πριν από αυτό (νεότερο που αποσπάται:
2022)»); *Κλειδώνεται…* (progress; «Ακύρωση»); *Κλειδωμένο* από … («Επαναφορά»; «Οριστική αφαίρεση…» disabled with
«από …» until `remove_after`, or with the error; «Άνοιγμα στην ΑΡΙΑΔΝΗ»); *Αφαίρεση: έλεγχος…* («Επαναφορά»);
*Αφαιρείται…* («Δεν αναιρείται»); *Σταμάτησε* (the reason; «Συνέχεια…»); *Αποσπάστηκε ✓* (date, counts, the space the
backups freed or what is pending; «Άνοιγμα στην ΑΡΙΑΔΝΗ»). The cards `#lock-confirm` (the checklist, the confirmations,
the year, the password), `#remove-confirm` (what leaves: counts and size, the history, the backups' files, the kept
zip, one way; the checkbox, the year, the password), `#resume-confirm`. The page refreshes itself (`wire:poll.5s`)
while a step is under way.

**E-mails** (`BackupNotifier::DETACHED_EVENTS`): lock requested, locked, lock failed («ΣΦΑΛΜΑ»), unlocked, removal
requested, removal check failed («ΣΦΑΛΜΑ»), removal started, stopped («ΣΦΑΛΜΑ»), resumed, removed.

**History** (docs/AUDIT-LOG.md): `year_lock_requested`, `year_locked`, `year_lock_failed`, `year_unlocked`,
`year_remove_requested`, `year_remove_failed`, `year_removal_started`, `year_removal_stopped`,
`year_removal_resumed`, `year_removed`; entity `year`, no protocol; the scheduler's entries are the application's,
with `by` (who asked) in the context.

**Constants, not settings**: `BACKUP_HOURS = 24`, `WAIT_HOURS = 24`, `BUDGET_SECONDS = 11 h`, `MAX_TRIES = 3`.

**Development.** `php artisan db:seed --class=OldYearSeeder` (never in production) adds an invented year 2015 with a
checked package and a checked full backup of now, for trying the steps and for the browser test.

## ΑΡΙΑΔΝΗ (AR02)

A separate application in its own public repository, **`ariadne`** (on the owner's computer at
`.claude/worktrees/ariadne`, ignored by this repository, so git works there). It reads the packages from the same
folder (`ARCHIVE_DIR`, mounted read-only at `/archive`), never ΘΗΣΕΑΣ's code or database. Its copy of the contract
(`resources/archive-format/1/`, `docs/ARCHIVE-PACKAGE.md`) is compared with this repository's master by its CI: change
the format here first, then copy it there. Its own rules: its `CLAUDE.md`.

### The `/search/count` contract (AR05)

The only call from ΘΗΣΕΑΣ to ΑΡΙΑΔΝΗ, made by ΘΗΣΕΑΣ's **server** (`App\Support\Ariadne::counts()`), never by the
browsers (no CORS header on ΑΡΙΑΔΝΗ's side; browsers only follow the button to its `/search`).

- **Request:** `GET <address>/search/count?q=…&year=…&from=…&to=…&folder=…&years=2015,2016` — the same parameters as
  ΑΡΙΑΔΝΗ's `/search` page (empty ones left out). `<address>` is `ARIADNE_INTERNAL_URL` (`.env`, `config/services.php`)
  when set, else the setting `ariadneUrl`. ΑΡΙΑΔΝΗ caps `q` at 200 characters and `folder` at 50; `years` (at most 50
  entries, each `^\d{4}$`, others dropped; given but none valid → nothing) limits both `/search/count` and `/search`,
  and its search form keeps it, so the button's page counts the same years as the box. ΘΗΣΕΑΣ always sends `years` =
  its hidden years (a year ΑΡΙΑΔΝΗ holds but ΘΗΣΕΑΣ still shows, written but not detached, is never counted twice).
- **Answer:** `200`, `{"format": 1, "ready": true, "complete": true, "years": {"2015": 9, "2016": 14}}`,
  `Cache-Control: no-store`, `X-Content-Type-Options: nosniff`. One `COUNT(*)` per year (no attachments, no order, no
  2000-row cap), years with 0 left out; an empty search → `years: {}`. `ready: false` when ΑΡΙΑΔΝΗ's archive folder is
  missing. `complete: false` when its time budget ran out (`archive.count_budget`, 0.8 s from the request's start,
  opening the packages included: below ΘΗΣΕΑΣ's 1 s, so ΑΡΙΑΔΝΗ stops about when ΘΗΣΕΑΣ stops waiting).
- **ΘΗΣΕΑΣ accepts** only a 200 of at most 16 KB with `format` 1, `ready` and `complete` `true`, and `years` a map of
  4-digit years to integers ≥ 0; anything else (an older ΑΡΙΑΔΝΗ without the route answers 404) means no box and
  ΑΡΙΑΔΝΗ marked down for 60 s. It waits at most 1 s (connect 0.5 s), follows no redirect, caches a good answer 5
  minutes, and keeps only its hidden years.
- **Privacy:** only counts per year come back, never a protocol. The search words travel to ΑΡΙΑΔΝΗ in the address, so
  they are in ΑΡΙΑΔΝΗ's nginx access log (ΘΗΣΕΑΣ logs only the reason of a failure, never the words).
- **Changing it:** a new key may be added to the answer; a change of meaning is a new `format`, which ΘΗΣΕΑΣ refuses
  until it is taught it (so an older ΘΗΣΕΑΣ shows no box rather than a wrong one). Change ΑΡΙΑΔΝΗ first (its
  `tests/Feature/SearchCountTest.php`), then `Ariadne::read()` here and `AriadneCountTest`.

## Rules for changes here

- The package's format is the contract with ΑΡΙΑΔΝΗ: change [ARCHIVE-PACKAGE.md](ARCHIVE-PACKAGE.md) and
  `resources/archive-format/1/` first, keep `archive:check` and `YearPackageFormatTest` right, and copy the change to
  the `ariadne` repository.
- Writing a package only **reads** the application's data. Anything that removes a year is AR01b, behind its gates;
  AR01c's `YearRemover` is only ever called for a year in `removing` / `removed` (the record says so, never a user).
- A new step of the detach (AR01b) is a conditional update of `detached_years` from the states it may leave, followed by
  `DetachedYears::changed()` (memo and ledgers), an audit entry and an e-mail; nothing is deleted before
  `removal_started_at` is set, and nothing after it is undone.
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
AR01b: `DetachYearGatesTest` (every gate with its message and no row, the age rule, non-administrators),
`DetachYearLockTest` (frozen at once, the full check, hidden; damaged package, changed counts or digest, «Ακύρωση» during
the check; a cut-off check retried then given up; «Επαναφορά» from every state; the numbering lock; a download while
frozen), `DetachYearRemovalTest` (the wait and every refusal; a failed check deletes nothing; the whole removal: rows,
files, stamped copies, history, detach entries kept, backups let go, zip kept, e-mails; twelve years of which only one
leaves; a file that differs blocks and «Συνέχεια» resumes; crashes after a file and after a chunk; a lost plan; the
work budget; a removed year stays closed), `OldYearsPageTest` (each state's action; the actions only write rows; the
banner); fixture `tests/Support/DetachStepsFixture.php` (a real package and a checked backup). Browser:
`e2e/tests/old-years-detach.spec.js` (step 1 and «Επαναφορά»; needs the `OldYearSeeder`, else skipped).
AR05: `AriadneSearchParamsTest`, `AriadneCountTest`, `AriadneBoxTest` (see [SEARCH-AND-LIST.md](SEARCH-AND-LIST.md));
browser `e2e/tests/ariadne-search.spec.js` (its evidence part needs a real ΑΡΙΑΔΝΗ with invented data, `ARIADNE_E2E`).

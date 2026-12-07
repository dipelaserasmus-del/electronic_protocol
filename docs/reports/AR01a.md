# AR01a — ΘΗΣΕΑΣ writes a year package

Date: 2026-12-07 13:54 · Batch 16 (ΑΡΙΑΔΝΗ) · Owner's design of 2026-12-07 ([BACKLOG.md](../plan/BACKLOG.md), *AR00–AR04*); the
page on its own, *Διαχείριση → Παλαιά έτη (ΑΡΙΑΔΝΗ)* (owner's choice, 2026-12-07)

## Why

Old years will leave ΘΗΣΕΑΣ for the read-only archive ΑΡΙΑΔΝΗ, as year packages (AR00's format). Before anything
can be removed, ΘΗΣΕΑΣ must be able to write a year as a package, prove it whole where it is, and do so without
changing anything. A package is also useful on its own: a readable, printable copy of a closed year, outside the
application.

## What was done

- **The page** *Διαχείριση → Παλαιά έτη (ΑΡΙΑΔΝΗ)* (`/old-years`, administrators only, `OldYearsPage`): the archive
  folder (path, available, free space), one row per year (protocols, files, size, its package: date, counts, path,
  last check), and *Δημιουργία πακέτου* / *Νέο πακέτο*, *Έλεγχος*, *Ακύρωση*; two notes (what the archive is;
  nothing is removed here). It follows the work by itself and warns when the scheduler does not run.
- **The work in the scheduler** (`archive:packages` every minute, `YearPackages`): one package at a time, only closed
  years with protocols, a ready folder with room; holding the full backups' lock, so no restore changes files
  meanwhile; a run cut off by a switched-off server is closed next time.
- **The writer** (`YearPackageWriter`), reading only: `year.sqlite` built locally and copied; every file, also in the
  trash and of deleted protocols, copied and hashed; files the application listed but had lost are said
  (`missing_files`), not hidden; the pages (search from the disk, one per protocol, the register by month, the deleted
  protocols), `register.csv` (formulas kept as text, Z17c), `README.txt` in Greek, `manifest.json`, `SHA256SUMS`;
  then **checked in the archive folder** (every file read back), **the year compared before and after** (a year
  changed meanwhile fails), and only then renamed into place; the archive's own `index.html` lists the years.
- **The folder**: `ARCHIVE_DIR` in `.env` mounted as `/mnt/archive` (app and scheduler), like `OFFSITE_BACKUP_DIR`;
  the owner's real copy uses `local-data/archive` (real data never in the project folder), made by
  `./dev.sh real up`.
- **Format 1 completed before its first use** (AR00 not yet merged when it was found): `missing_files` (a lost file
  must be said, not dropped or a reason to refuse a year), `register/deleted.html` and `history.label` (each action
  in Greek, as ΘΗΣΕΑΣ shows it, so ΑΡΙΑΔΝΗ never needs ΘΗΣΕΑΣ's code); a protocol dated in another
  year is no longer an error of the check (the application allows it and flags it, R2f).
- **Documents**: the feature guide [ARCHIVE.md](../ARCHIVE.md); the manual: administrators
  [old-years.md](../manual/admin/old-years.md) (with its picture), system operators
  [old-years-archive.md](../manual/sysops/old-years-archive.md) and `ARCHIVE_DIR` in the configuration page; the
  knowledge base (areas, architecture, pitfalls).

## How it was verified

- PHPUnit `tests/Feature/YearPackagesTest.php` (9 tests) on an invented year: protocols 1, 2, 4 with 3 deleted; files
  live, in the trash, of the deleted protocol, and one already lost. The package passes the checker; the register has
  the Greek labels, the people by name, the folded search; numbers 1–4 with 3 missing; every file in its place with
  its name made safe; the lost one in `missing_files`; the deleted protocol and its file; the history; users without
  e-mails; dates on the pages as `07/01/2019`, the history in Greek; a subject `<script>…` escaped on its page; a remark `=HYPERLINK(…)` kept as text in the CSV; the README
  plain text; the archive's list of years; **no file and no row of the application changed**. Also: the rules
  (open year, no protocols, folder missing, one at a time), a year changed while written fails and leaves nothing,
  cancel waiting and while written, a new package replacing the old one only after it is checked, *Έλεγχος* finding a
  changed file, a run cut off, the page for administrators only (writer and Υπεύθυνος Πρωτοκόλλου refused), the menu,
  the command. With AR00's `YearPackageFormatTest`, 26 tests; the whole suite green.
- Browser (`e2e/tests/old-years.spec.js`, on this branch's own app and scheduler): the menu item; the year in use
  moved to the next year so the demo's year is closed; *Δημιουργία πακέτου*; the page follows it to *Πακέτο ✓* and
  *ελέγχθηκε*; then the package's `index.html` **opened from the disk** (`file://`): a word typed in capitals without
  accents finds the protocol, its page opens, the register of a month opens; the year in use put back. A writer gets
  403.

![Asked for](img/AR01a/ar01a-requested.png)
![Written and checked](img/AR01a/ar01a-written.png)
![The package's search, from the disk](img/AR01a/ar01a-package-search.png)
![A protocol's page in the package](img/AR01a/ar01a-package-protocol.png)

## Review

The automated review of the PR found two real gaps, each fixed with a test:

- An attachment trashed on its own, whose protocol was deleted later, was left out of the package (the trash's record
  of the deleted protocol lists only the files trashed with it). Every attachment of a deleted protocol is kept now:
  the package is the only copy once the year leaves the application.
- A file whose name has «%20» (kept in the safe name) got a link that opened another, missing file. Every part of a
  link is URL-encoded now; the browser test follows every file link of the package from the disk.

### Review on the stacked PRs (#305–#307, after the merge)

The automated review of the next PRs read AR01a's code again and found four more real gaps, fixed in #305 with tests:

- A deleted protocol whose number was given again: both protocols' history had the same number, so the new one's page
  showed the old one's history. `history.deleted_protocol` (format 1, an addition older readers can ignore) keeps them
  apart; a live protocol's history is `deleted_protocol IS NULL`.
- The room needed on the archive disk left out the files of deleted protocols; so did the «changed while written»
  fingerprint.
- A cancel asked while the package was being checked in the archive folder was ignored: it is honoured now before the
  package is put in place.

## Owner actions

- Step 197 in OWNER-TODO: try it on the demo.
- At the move (later, when AR01b exists): a folder on another drive for `ARCHIVE_DIR` and a second copy of it.
- Noticed while doing this, not changed: the **daily backup's CSV** (R6p) does not keep cells starting with `=` as
  text, as the history's CSV and now the archive's do (Z17c); a protocol's subject like `=HYPERLINK(…)` would be a
  formula when an administrator opens it in Excel. A small fix of its own, if you want it (question 10).

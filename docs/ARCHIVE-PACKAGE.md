# The year package (format 1)

Last update: 2026-12-14 14:09 (P19: `archive:check` prints the problems in English, `problems_en`); 2026-12-11 00:25 (Z43 docs audit: Z41 caught up: stored file names in Unicode NFC); 2026-12-08 09:30 (Z24: this stamp caught up; AR01a: `missing_files` and `counts.missing_files`,
`register/deleted.html`, history's Greek `label` and `deleted_protocol` (a deleted protocol's history kept apart), a
protocol dated in another year allowed; AR02: the backlog link absolute, so ΑΡΙΑΔΝΗ's copy works; AR00: format 1
written: the folder, year.sqlite, manifest.json, SHA256SUMS, the pages, the search rule; the checker `archive:check`)

The **contract** between ΘΗΣΕΑΣ, which writes one package for each protocol year it detaches, and **ΑΡΙΑΔΝΗ**, the
separate read-only archive that reads them (repository `ariadne`). Neither application reads the other's code or
database: only this format. Why and how the archive works as a whole: [BACKLOG.md](https://github.com/dipelaserasmus-del/electronic_protocol/blob/master/docs/plan/BACKLOG.md), *AR00–AR04*
(owner, 2026-12-07).

The machine-readable parts are in [`resources/archive-format/1/`](../resources/archive-format/1/):
[`year.sql`](../resources/archive-format/1/year.sql) (the tables of `year.sqlite`) and
[`manifest.schema.json`](../resources/archive-format/1/manifest.schema.json). The `ariadne` repository keeps a copy
of that folder and of this page, unchanged; a change of the format starts here.

## Rules every package keeps

1. **Readable with no application.** If ΑΡΙΑΔΝΗ (or ΘΗΣΕΑΣ) does not work, a user opens `index.html` from the disk in
   any browser, searches, opens a protocol's page and its files, and prints. Nothing comes from the network: no
   server, no CDN, no fonts from the internet.
2. **Plain files in long-lived formats**: HTML, CSV, JSON, SQLite, the attachments as they were. Not a zip: a year is
   about 72 GB, browsed directly; a zip would need a second copy to make and to open.
3. **Self-contained.** Every name is written in (who registered, who handled, the folder's description); no id of the
   application that wrote it is needed to understand it.
4. **Never changed once complete.** Readers open it read-only; the archive folder may be mounted read-only. A package
   written again (before its year is detached) replaces the whole folder.
5. **Proven whole.** `SHA256SUMS` lists every file; `manifest.json` says what should be there. The checker (below)
   compares both with what is on the disk.

## The folder

```
<archive>/                         the archive folder (on another drive or a share; the administrator guards it)
  2019/                            one package per protocol year, named by the year
    index.html                     the year's search (JavaScript, from the disk: file://)
    README.txt                     in Greek: what this is, how to open it, how to check it, with no application
    manifest.json                  what the package holds (format, year, counts, every file's size and SHA-256)
    SHA256SUMS                     every file of the package but itself, as `sha256sum` writes and checks
    year.sqlite                    the year's data (tables below)
    register.csv                   the register: one row per protocol, Greek headings (UTF-8 with BOM, «;»)
    register/2019-01.html …        the register month by month, printable, no JavaScript
    register/deleted.html          the protocols deleted before the package was written, with their files
    protocols/00123.html …         one page per protocol: every field, its people, its files; no JavaScript
    assets/                        the pages' style and script, and the search's data (register.js)
    files/2019-03/00123/1-<name>   the attachments: month of the protocol's date / number / order-name
    files/deleted/<id>/1-<name>    the files of protocols deleted before the package was written
```

- **Names.** `protocols/` and `files/` use the number with at least five digits (`00123`). A stored file's name is
  `<order>-<name>`, made safe on Windows, macOS and Linux (`PackageFormat::fileName()`, through `FileNames::clean()`:
  Unicode NFC (Z41: a Mac's decomposed name and the same name typed on Windows or Linux are one form), no
  `\ / : * ? " < > |` or control characters, no trailing dot or space, not `CON`, `NUL`, …; at most 80 characters, the extension kept), so a
  path stays well within Windows' 260 characters. The name the users saw is in `attachments.name`.
- **Months**: 60,000 files in one folder are very slow in Windows Explorer.
- **Files in the trash** (an attachment removed from a protocol, or a whole protocol deleted) are kept too: the
  package is the only copy once the year leaves ΘΗΣΕΑΣ. They are marked (`attachments.deleted_at`,
  `attachments.deleted_protocol`) and shown apart.

## year.sqlite

SQLite 3, one file, `PRAGMA user_version = 1`, closed cleanly (no `-journal`, `-wal` or `-shm` next to it). The writer
builds it on a local disk and copies it into place (SQLite's locks are unreliable on network shares). Readers open it
as `file:year.sqlite?mode=ro&immutable=1`: no lock, no journal, also on a read-only disk or a share.

| Table | What |
|---|---|
| `package` | key / value: `format`, `year`, `created_at`, `application`, `version`, `organization` |
| `columns` | the register's columns in order with their Greek labels (`number` → *Αρ. πρωτοκόλλου*): what a reader shows as headings |
| `protocols` | the register, one row per protocol (`number` is the key); every field of the form, the people as names, `page` (its page in the package) and `search` (below) |
| `protocols_fts` | full-text index (FTS5) over `protocols.search` |
| `assignments` | who handled (`handle`) or was informed (`inform`) of each protocol |
| `attachments` | every file: protocol, original name, `path` in the package, type, size, SHA-256, ΑΔΑ, when added, when and by whom moved to the trash, how long it is kept |
| `deleted_protocols` | protocols deleted before the package was written: number, date, subject, who and when, and every field as JSON |
| `missing_files` | attachments the application listed whose file was already gone when the package was written (lost before): said openly, not hidden and not a reason to refuse the year |
| `history` | what happened to the year's protocols: when, who (name), action and its Greek `label` (as the application showed it, so no reader needs the application's code), number, `deleted_protocol` (set for a deleted protocol's entries: its number may have been given again; a live protocol's history is `number = ? AND deleted_protocol IS NULL`), changes (JSON); no IP addresses |
| `folders` | the folders (*Φάκελοι*) as they were: code, description, years kept |
| `users` | the people named anywhere in the package: name and username only (no e-mails, no passwords) |

Dates are text `YYYY-MM-DD`; times `YYYY-MM-DDTHH:MM:SS+02:00` (Europe/Athens, with its offset); an empty value is
`NULL`. The columns and their comments: [`year.sql`](../resources/archive-format/1/year.sql).

### Searching: one rule for every reader

Text is compared **folded**: Unicode NFD, the combining marks removed, lower case, final `ς` as `σ`. «ΑΊΤΗΣΗ»,
«Αίτηση» and «αιτηση» are the same word, as in ΘΗΣΕΑΣ's own search (`TagList::fold`).

- PHP: `PackageFormat::fold()`.
- JavaScript (the package's `index.html`, ΑΡΙΑΔΝΗ's pages):
  `s.normalize('NFD').replace(/\p{Mn}/gu, '').toLowerCase().replace(/ς/g, 'σ')`.
- `protocols.search` holds every text column of the protocol folded and joined by a space; `protocols_fts` indexes it
  with `unicode61 remove_diacritics 0` (it must not fold again: SQLite's own folding does not know Greek accents).
  A query is folded the same way; `"<word>"*` finds words that start with it (`MATCH '"παπαδοπουλ"*'`).
- Searching inside the attachments is not in format 1 (owner, 2026-12-07: later, when the hardware allows). A later
  format may add an `attachment_text` table; readers of format 1 ignore tables they do not know.

## manifest.json

UTF-8 JSON, checked against [`manifest.schema.json`](../resources/archive-format/1/manifest.schema.json):

```json
{
  "format": 1,
  "kind": "year-package",
  "year": 2019,
  "created_at": "2027-01-15T21:30:00+02:00",
  "generator": { "application": "Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ", "version": "…", "organization": "…" },
  "counts": { "protocols": 12034, "assignments": 15011, "attachments": 60112, "deleted_attachments": 310,
              "deleted_protocols": 12, "missing_files": 0, "history": 80453, "folders": 140, "users": 25,
              "files": 60112, "bytes": 77309411328 },
  "numbers": { "first": 1, "last": 12040, "missing": [17, 2201] },
  "dates": { "first": "2019-01-02", "last": "2019-12-31" },
  "database": { "path": "year.sqlite", "size": 52428800, "sha256": "…" },
  "files": [ { "path": "files/2019-01/00001/1-Αίτηση.pdf", "size": 183022, "sha256": "…", "attachment": 1, "number": 1 } ]
}
```

`files` is in the order of `attachments.id`, one entry per row of `attachments`. `numbers.missing`: the numbers
between the first and the last that have no protocol (deleted ones included, which are in `deleted_protocols`).

## SHA256SUMS

Every file of the package except `SHA256SUMS` itself, sorted by path, one per line: 64 lowercase hex digits, two
spaces, the path with `/`. Exactly the format of GNU `sha256sum`, so a package can be checked with no application:

- Linux / macOS: `cd 2019 && sha256sum -c --quiet SHA256SUMS` (macOS: `shasum -a 256 -c`).
- Windows (PowerShell), from the package's folder:
  `Get-Content SHA256SUMS | % { $h,$p = $_ -split '  ',2; if ((Get-FileHash -Algorithm SHA256 -LiteralPath $p).Hash -ne $h.ToUpper()) { "ΔΙΑΦΟΡΑ: $p" } }`
  (prints nothing when every file is right). The `README.txt` of each package repeats both.

## Pages

- `index.html`: search (number, dates, folder, words) over `assets/register.js`, which sets
  `window.ARIADNE_REGISTER = {…}`; loaded with `<script src>`, because browsers refuse `fetch()` from `file://`.
- `protocols/<number>.html` and `register/<YYYY-MM>.html`: plain HTML with the style inline or in `assets/`, readable
  and printable with JavaScript off; Greek labels from `columns`; a print style (A4, no menus).
- Every page names the organization and says «Αρχείο πρωτοκόλλου <έτος> — μόνο για ανάγνωση».
- The register as one PDF is **not** in format 1: the application has no PDF writer, and the printable HTML register
  (or the browser's *Print → PDF*) gives the same; a later format may add `register.pdf`.

## Writing a package (AR01a)

Written into `<archive>/.<year>.partial/`, checked there, then renamed to `<archive>/<year>/` (on the same disk: a
rename, nothing copied). A package of the same year already there (only before its year is detached) is renamed
aside first and removed after the new one is in place. An interrupted write leaves only a `.partial` folder, which
the next write removes; readers ignore folders that are not a four-digit year.

## Checking a package

`php artisan archive:check <folder> [--quick]` (ΘΗΣΕΑΣ; ΑΡΙΑΔΝΗ has the same check): every required file present,
`manifest.json` against its schema, every file against `SHA256SUMS` (`--quick`: their presence only, no SHA-256 —
minutes instead of hours for 72 GB), no file that is not listed, no path leaving the package, the database whole
(`integrity_check`; `--quick`: `quick_check`) and matching the manifest: the counts, the files row by row, every
protocol's page, the first, last and missing numbers, the first and last dates. A protocol dated in another year
is not an error (the application allows it and flags it, R2f); its files go under that date's month. It only reads.
Each problem comes in Greek (`problems`: stored, the «Παλαιά έτη (ΑΡΙΑΔΝΗ)» page) and English (`problems_en`: what
`archive:check` prints; P19). ΑΡΙΑΔΝΗ's copy of `PackageChecker` may take the same change when next synced.
Code: `App\Services\Archive\PackageChecker`; the format's helpers (`fold`, `fileName`, `filePath`, `protocolPage`):
`App\Services\Archive\PackageFormat`; tests: `tests/Feature/YearPackageFormatTest.php` with a small package of
invented data written by `tests/Support/YearPackageSample.php`.

## Versions of the format

`format` is one integer. Additions an older reader can ignore (a new table, a new optional manifest field, a new
page) keep the number and are listed below; anything an older reader would misread (a column renamed or with a new
meaning, a moved file) is a new number. A reader **refuses** a format it does not know, and says a newer version is
needed; it never guesses. ΑΡΙΑΔΝΗ keeps reading every format it ever read, for ever (years are never destroyed).

| Format | Date | What |
|---|---|---|
| 1 | 2026-12-07 | the first (AR00) |

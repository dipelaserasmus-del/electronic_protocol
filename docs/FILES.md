# Συνημμένα και αρχεία (attachments and files)

Last update: 2026-12-22 18:48 (A15: files missing or changed on the disk); 2026-12-22 14:14 (X05: the bin finds a number of the current year, or N/YYYY); 2026-12-22 13:47 (R1zd: one steady line per file); 2026-12-21 20:02 (Z58: `daily-cleanup` no longer logged as failed when there was nothing to do); 2026-12-15 01:16 (Z53: the day's clean-up has one way in from the scheduler, `daily-cleanup`; a step that fails gives the day back); 2026-12-11 22:29 (R5zh: «Με σφραγίδα» a round button with a rubber stamp, option B of six shown to the owner); 2026-12-11 19:58 (R5zf: a Word file's window says the stamp is in the file «Λήψη» gives; printing is the browser's own, the manual says how); 2026-12-10 20:03 (Z41, Codex review: a shortened stored name ends in a mark of the whole name, an old longer name is still replaced, new folder codes at most 40 characters); 2026-12-10 19:58 (Z41: no two stored names in a folder differ only in capitals, a new stored path keeps to 160 characters; the checker counts both); 2026-12-10 18:52 (Z41: a stored name is NFC and never ends in a dot or a space, a new folder code neither; the same name on Windows, Linux and macOS); 2026-12-10 11:38 (question 18: readers may not move the stamp on a file); 2026-12-10 05:27 (Z36: the blocklist also checks the name as stored, without invisible characters; the old inbox copies' clean-up never fails a page); 2026-12-10 05:02 (Z33 review: a .txt opens with the charset of its bytes, R17); 2026-12-10 04:50 (Z33 review: «σε 1 δευτερόλεπτο» on the upload waiting line, R14); 2026-12-10 04:40 (Z35: no disk under `public/`, `OldInboxCopies`, P3/P10; a stored name has no invisible character, P2/P5); 2026-12-10 05:05 (Z33: a batch refused by the upload throttle waits and goes again, C44; shared files in the trash, re-uploads, folder moves, stamped copies of deleted files, PDF reader limits; the .eml preview's HTML through MailHtml::strip(), shared with the inbox's frame); 2026-12-08 09:30 (Z24: AR01c's frozen and hidden years in the files and the trash; PC02 on hold; AR01c: files of years locked or detached to ΑΡΙΑΔΝΗ (404, the trash leaves them); #308: PC02 on hold, not needed now; PC01: `attachments:pdf-report`, how much compressing the PDFs would save, reads only; R6z: English names in the backups' folders and files, older ones renamed once; R6r: the year archives in full-backups/yearly; R6q: the full backups' store under arxeio/backups/full-backups; the database copies gone; R6p: the daily backup with the files, guide BACKUPS.md; *Backup* is *Αντίγραφα ασφαλείας*; R1y: a .eml sniffed as HTML but starting with mail headers (From and Date) is an e-mail, message/rfc822; R4t: the trash opens on the tab that has something; V03: markpdf kept only as the PDF stamp's fail-over; Z17e: files go up in batches of at most 64 MB and 20 files, a file over the limit named in Greek, nginx/PHP 2 MB headroom; R4s: writers and assigners see, download and restore the files they deleted; R4r: the PDF preview planned for later, on hold; Z17b: archive limits, Word pictures found in any part, the backups folder however written, trailing spaces and dots, uploads need a signed-in non-reader, another protocol's file never replaced, the stamp program's limits; Z16: R6n's move recorded in this stamp; R6n: the stamp designer is a section of Ρυθμίσεις; R1r: two files of one save with the same name both kept)

Every protocol can carry files (and ΑΔΑ rows without a file). The file is stored **as it came**, under
`storage/app/arxeio/<folder>/`, and the database row (`attachments`) points to it. The stamp is put on a **copy** when a
file is viewed, downloaded or printed; deleting moves files (and whole protocols) to a **trash** that empties itself
after the retention days; *Εκκαθάριση* moves files whose keeping time has passed to that trash; *Αντίγραφα ασφαλείας* copies the
database, and the daily backup (R6p) each day's protocols with their files: [BACKUPS.md](BACKUPS.md).

- [For users](#for-users)
- [For developers and AI assistants](#for-developers-and-ai-assistants): where the code is, the storage layout, how it
  works, the rules the code keeps, what to check before changing it.

## For users

- Attaching, previewing, downloading, renaming and deleting files: [user manual, attachments](manual/user/attachments.md).
- The stamp (designer, «Με σφραγίδα» or the originals, its place on one file): [admin manual, stamp](manual/admin/stamp.md).
- The trash (files and protocols, restore, retention) and *Εκκαθάριση*: [admin manual, trash](manual/admin/trash.md);
  what writers see there: [user manual, trash](manual/user/trash.md).
- Database copies and the daily backup (*Αντίγραφα ασφαλείας*) and copying the attachments off the PC:
  [admin manual, backups](manual/admin/backups.md), guide [BACKUPS.md](BACKUPS.md);
  the daily routine is also in [DEPLOYMENT.md §8](DEPLOYMENT.md#8-every-day-after-backups-updates).
- Settings named below (`putStamp`, `trashRetentionDays`, `allowUserChangeKeepSelect`): [SETTINGS.md](SETTINGS.md).

## For developers and AI assistants

### Where the code is

| Part | File |
|---|---|
| The row: path, name, type, `keep`/`expires` (`App\Casts\DateOnly`), `size`/`sha256`, soft deletes, `deleted_by`, `trashed_from`, `stamp_in_file`/`stamp_place`/`stamp_opaque` | `app/Models/Attachment.php` (`fillFileMetadata()`, `storedFilePath()`, `fileCandidates()`, `expiresDate()`) |
| Storing new files, moving them on a folder change, rename, remove | `app/Services/Protocols/ProtocolWriter.php` (`storeAttachments()`, `folderPath()`, `moveFiles()`, `undoCreate()`, `renameAttachment()`, `removeAttachment()`) |
| Stored file names (clean, byte/char limits, free name) | `app/Support/FileNames.php` (`clean()`, `fit()`, `available()`) |
| Upload refusal; download headers | `app/Support/SafeFile.php` (`refuse()`, `download()`, `content()`, `kind()`), `config/attachments.php` |
| Routes `/download/{attachment}`, `/preview/{attachment}` | `app/Http/Controllers/ProtocolController.php` (`download()`, `preview()`) |
| Preview (text, csv, docx, odt, xlsx, xls, ods, eml → one sandboxed HTML page; an e-mail's HTML through `App\Support\Mail\MailHtml::strip()`, Z33) | `app/Services/Attachments/Preview.php`, browser side `resources/modern/preview.js` |
| Word pictures linked «External» (Z03) | `app/Support/OfficeImages.php` (`hasExternal()`) |
| Stamped copies (cache) | `app/Services/Stamp/StampedCopy.php` (`pathFor()`, `copy()`, `forget()`, `applies()`, `wanted()`, `place()`) |
| Stamp template, drawing | `app/Services/Stamp/StampTemplate.php` (setting `stampTemplate`), `app/Services/Stamp/StampRenderer.php` (GD, 600 dpi) |
| Putting the stamp on a file (pdf, docx, odt, jpg, png) | `app/Services/Protocols/Stamp.php` (`prepare()`, `apply()`, `pdf()`, markpdf fallback); `app/Services/Stamp/Pdf/PdfStamper.php` (incremental update), `OldStampRemover.php` (R4g) |
| Stamp place / opaque on one file (`POST /attachments/{id}/stamp-place`; not readers, question 18: `ProtocolPolicy::mayPlaceStamp()`, the preview gets no address for them) | `app/Http/Controllers/StampPlaceController.php` |
| Stamp designer, R6n: *Ρυθμίσεις → Έντυπη σφραγίδα* (`/settings?section=stamp`; `/stamp` redirects) (administrators) | `app/Livewire/StampDesigner.php`, drawn by `SettingsPage` (`SettingsCatalog::PAGES`) |
| Attachments' trash | `app/Services/Attachments/Trash.php` |
| Protocols' trash (snapshot) | `app/Services/Protocols/ProtocolTrash.php`, `app/Models/TrashedProtocol.php` |
| Trash page `/trash`, trashed file download `/trash/{id}/download` | `app/Livewire/TrashPage.php`, `ProtocolFormController::trash()` / `trashDownload()` |
| *Εκκαθάριση* `/arxeio` (expired files → trash), print list `/expired` | `app/Livewire/ArchivePage.php`, `app/Services/Attachments/Expired.php`, `ConfigController::arxeio()` / `expired()` |
| Daily clean-up | `app/Http/Middleware/PurgeTrashDaily.php` (web group, `bootstrap/app.php`), `routes/console.php` schedule |
| Database copies `/backups`, `/downloadBackup/{name}` | `app/Services/DatabaseBackup.php`, `app/Livewire/BackupPage.php`, `ConfigController::downloadBackup()` |
| The daily backup (R6p) | `app/Services/Backups/*`, `backups:daily`, the `scheduler` container: [BACKUPS.md](BACKUPS.md) |
| Folder merge moves files | `app/Services/Folders/FolderMerge.php` (run by `folders:glossary --apply`) |
| Commands | `attachments:import` (`ImportServerFiles` → `App\Services\Attachments\ServerFiles`), `attachments:fill-metadata`, `attachments:check-files` (A15, daily: [CHECKS.md](CHECKS.md)), `attachments:purge-trash`, `stamp:import`, `stamp:old`, `folders:glossary`, `attachments:pdf-report` (PC01, `PdfSizeReport` → `App\Services\Attachments\PdfSizeAnalysis`) (`app/Console/Commands/`) |
| Size limits (64 MB) | `config/attachments.php` `max_kb`, `config/livewire.php` upload rule, `docker/php/local.ini` (`post_max_size=66M`), `docker/nginx/conf.d/app.conf` `client_max_body_size 66m` (Z17e: 2 MB for the request's packaging) |
| Sending files (Z17e) | `protocol-form.blade.php`, the attachments card's `x-data`: `send(files)` uploads in batches of at most `max_kb` and 20 files (PHP `max_file_uploads`) after `newSelection()` (refusals of all batches kept), `updatedPicked()` appends, refuses in the browser one over `max_kb` (`#upload-too-large`); Livewire's own upload error in Greek (`lang/el/validation.php` `uploaded`, attribute `picked` = «αρχείο») |

### Storage layout

Default disk `local` = `storage/app` (`config/filesystems.php`). In the Docker stack it is the project folder itself
(bind mount `./:/var/www/html`); `./dev.sh real` mounts `local-data/storage/app` instead.

| Path (under `storage/app`) | What |
|---|---|
| `arxeio/<folder>/<num>-<Ymd>_<name>` | A protocol's file. `<folder>` = `protocols.fakelos` as typed (`ProtocolWriter::folderPath()`, `arxeio` alone when there is none); `<num>` = `protocolnum`, `<Ymd>` = the protocol date; `<name>` = `FileNames::clean()` of the uploaded name, the whole name cut by `FileNames::fit()`. A row may add a `prefix` after `_`. |
| `arxeio/emails/…` | The registered e-mail's own copy when the protocol has no folder (`EmailRegistration`: `dir`). |
| `trash/<folder>/…` | A trashed file: `arxeio/` replaced by `trash/` (`trash/` prepended otherwise), made unique with `FileNames::available()` («name (2).ext»). |
| `stamped/<id>-<key>.<ext>` | Stamped copies (`StampedCopy::DIR`); `<key>` = 16 hex of a sha1 over what the stamp depends on. Disposable. |
| `stamp/emblem.png` | The stamp's emblem (`StampTemplate::EMBLEM`), not public. |
| `stamp-originals/<path>` | PDFs as they were before `stamp:old --apply` took the old stamp out. |
| `arxeio/backups/` | The backups (`DatabaseBackup::DIR`); a protocol may not use the folder `backups`. Not in a full backup, kept as they are by `ops.sh restore` / `import-old`. The old database copies `<db>_back_<YmdHis>.sql.gz` (R6c) are no longer made or listed (R6q); files made before stay until deleted by hand. |
| `arxeio/backups/full-backups/` | Full backups when no folder is chosen (`BackupDestination::FULL_DEFAULT_DIR`, R6q): `copies/<name>/` (manifest, database), `store/<ab>/<sha256>` (each file once), `yearly/year-<year>.zip` (R6r: a closed year's files and the database, self-contained). [BACKUPS.md](BACKUPS.md) |
| `arxeio/backups/daily/daily-<Y-m-d>_<Hi>.zip` | Daily backups when no folder is chosen (`BackupDestination::DEFAULT_DIR`, R6p). |

No disk is rooted under `public/` (Z35, P3/P10 of the penetration test: the `tmp` disk on `public/tmp` was removed, so
no code can write a file that nginx would serve without sign-in). What the old inbox (before R5a) left in
`public/tmp/u<id>` is still deleted, by `App\Support\OldInboxCopies`, on logout (the user's own) and when the inbox opens
(everyone's), then `public/tmp` itself once it is empty; a failure there is logged and never stops the page or the
sign-out, which comes first (Z36); nginx answers 404 for anything under `/tmp/`. The row: `attachments.savedPath` (path on the default disk, VARCHAR 255), `name` (shown, renamed
freely), `mimeType` (sent by the browser; used only for downloads of non-inline types), `trashed_from` (where to go back).

### How it works

**Upload.** The form (`ProtocolForm`, panel: drop anywhere, ΑΔΑ per file), the e-mail registration and the legacy
adapters all call `ProtocolWriter::create()/update()` with `attachments` rows. `validate()` runs `SafeFile::refuse()`
on every `UploadedFile` (size `attachments.max_kb`; every extension of the name against `blocked_extensions`; the
content sniffed with finfo). `storeAttachments()` then writes each file with `storeAs($dir, FileNames::fit(...))` and
`Attachment::updateOrCreate()`s the row (same name again in a later save = same path, overwritten, `stamp_in_file`
false, and the protocol's own row on that path takes the new name, type and a typed ΑΔΑ, never a second row on one
file: Z33; two files of **one** save with the same name are both kept, the second as «name (2).ext» through
`FileNames::available()`, review of R1r). `keep` is
the folder's retention (`Keepvalue::retentionOf()`) unless `allowUserChangeKeepSelect`; `expires` = protocol date +
`keep` years. A file that cannot be written gives a warning and no row; with `$allOrNothing` (e-mail registration)
it throws and `undoCreate()` removes the whole protocol. The model's `saving` hook measures `size`/`sha256`. Changing
the folder runs `moveFiles()` after commit (only files directly in the old folder; a name taken in the new one stays
with a warning). As in `FolderMerge`, a row changes only once its file has moved: a file not found on the disk keeps
its path (the new one could be another protocol's file), and a move that fails leaves the row with its file and warns
«έμεινε στον παλιό φάκελο: δεν μετακινήθηκε» (Z33). It works by file: a file another protocol's live row also points
to (old rows sharing a path, as in the trash) is **copied** to the new folder, not moved, so that row keeps it, and
rows of the protocol itself on one file all follow it (Z33, R9).

**Download and preview.** Both allow whoever `Gate::allows('view', $protocol)` (an attachment without a protocol:
administrators), else 404. `download()` asks `StampedCopy::pathFor()`: the stamped copy when the file `applies()`
(protocol file, extension in `Stamp::STAMPABLE`, not `stamp_in_file`) and the user `wanted()` it (preference
`stamped`, default the setting `putStamp`), unless `?original=1`; it records `downloaded` in the audit log and serves
through `SafeFile::download()`. A missing file gives a flash message and `back()`. `preview()` converts the **stored**
file (not stamped) for the converted kinds; PDFs and images are previewed through the download URL (`preview.js`).

**The stamp copy.** `copy()` returns `stamped/<id>-<key>.<ext>` if present; otherwise, under
`Cache::lock('stamped-copy-<id>')`, it forgets older copies, copies the stored file to a `.part` name, runs
`Stamp::prepare()/placeAt()/opaque()/apply()` and moves it into place. `apply()`: PDF → `PdfStamper` (incremental,
`%EP-STAMP`); unreadable PDF → markpdf (`vendor/yasapurnama/document-watermark/bin/markpdf_linux-amd64`; **kept on purpose, only as
this fail-over**, commit pinned: owner, 2026-12-03, V03, see PITFALLS «Production facts»); encrypted →
unchanged; jpg/png → drawn with GD (A4-sized, EXIF applied, ≤ `MAX_PIXELS`); docx/odt → image in the first header
(docx with external pictures: unchanged). Any failure leaves the copy as the original.

**Trash and restore.** `Trash::trash()` moves the file `arxeio/` → `trash/`, sets `trashed_from`, `protocol_label`,
`deleted_by`, `deleted_at`, saved quietly and audited; a file another live row also points to (old rows sharing a
path) is **copied** to `trash/`, not moved, so that row keeps its file (Z33). `restore()` (protocol must exist) moves it
back to `trashed_from` or a free name next to it. `purge()` deletes the file (never one another live row points to) and
force-deletes the row; a trashed file that a live row still expects at its `trashed_from` (shared and moved before Z33)
is moved back there instead of deleted (Z33). If that move fails (false, or a throw when the folder cannot be made
again) the row and its file stay in the trash and `purge()` returns false: the daily clean-up tries again, and
*Οριστική διαγραφή*, *Άδειασμα κάδου* and a protocol's purge say that it stayed (Z33, R8). Deleting a protocol (`ProtocolWriter::delete()` → `ProtocolTrash::trash()`) snapshots the row,
assignments and the ids of the attachments trashed with it into `trashed_protocols`, then deletes the `protocols` row
(number free). `ProtocolTrash::restore()` gives back the same id, the original number if free, else the next number
of the year in use dated today, a note in *Παρατηρήσεις*; files that cannot come back stay in the trash with
`deleted_at` = now.

**Who sees the files' trash (R4s).** `Trash::visibleTo()`: administrators every trashed file; writers and assigners
only the ones with `deleted_by` = themselves (the form's notice «μεταφέρθηκε στον κάδο» links to `/trash?tab=files`);
readers none. `Trash::maySee()` guards the download, `Trash::mayRestore()` the restore (administrators any; the others
while they may still edit the protocol: `ProtocolAccess::canSave` and the `update` gate, the rule of deleting it).
Purge and *Άδειασμα κάδου*: administrators only. Without `?tab=` the page opens on *Συνημμένα* for administrators,
*Πρωτόκολλα* for the others, or on the other tab when that one is empty and the other is not (R4t, `firstTab()`).

**Years locked or detached to ΑΡΙΑΔΝΗ (AR01c).** A file of a hidden year answers 404 on `/download`, `/preview`,
`/trash/{id}/download` and the stamp's place, for administrators too. Trash, restore and purge refuse a frozen year
(`DetachedYears::assertAttachmentWritable()`). Its rows in the trash have no buttons, and a refused action is a
message. *Άδειασμα κάδου* and the daily purge leave a locked year's files (*Άδειασμα κάδου* says how many).
*Εκκαθάριση*'s move to the trash skips frozen years. A hidden year's trashed files are not listed. See
[ARCHIVE.md](ARCHIVE.md).

**Daily purge.** One piece of work, `PurgeTrashDaily::runOnce()`, two ways in: the `scheduler` container's hourly
`daily-cleanup` and `PurgeTrashDaily::terminate()` (after the response, signed-in requests only). It
claims today in config `trashLastPurge` with one UPDATE, then runs `ProtocolTrash::purgeExpired()`,
`Trash::purgeExpired()` (first removing the stamped copies of files no longer live, Z33) and `AuditLog::purgeExpired()`;
a row that fails in either purge is reported and skipped, so it never stops the rest (Z33, R8). Z53 (Codex review
R07): each of the three steps runs even when one before it threw, and a step that threw gives the day back (the
date it had), so the next hour tries again; the scheduler no longer runs `attachments:purge-trash` and `audit:purge`
at midnight as a second path (both stay for running by hand). Z58: `daily-cleanup` does not return `runOnce()`'s
bool (a scheduled callback that returns false is a failed job, «exit code 1» in the scheduler's log every hour once the
day was done); `ScheduledJobsTest::test_the_hourly_cleanup_is_not_a_failed_job_when_there_is_nothing_to_do`. `trashRetentionDays` empty = 30, 0 = never; files trashed
before R4b count from `trashRetentionStart`. Same work by hand: `attachments:purge-trash`. *Εκκαθάριση* (`Expired::trashAll()`) only moves expired files to the trash.

**Backup.** `DatabaseBackup::create()` runs `mysqldump` (or `mariadb-dump`; `MYSQLDUMP_PATH` only if its basename is
one of them) without a shell, password in a 0600 options file, checks `-- Dump completed`, gzips and verifies the
size, else throws and leaves no file. Only names matching `NAME_PATTERN` are listed, downloaded or deleted. The
attachments are **not** in it; the daily backup (R6p, [BACKUPS.md](BACKUPS.md)) holds each day's files, and
`./ops.sh backup` all of them.

**PDF size report (PC01).** `attachments:pdf-report` answers «would compressing the PDFs be worth it?» before
anything is built (owner, 2026-12-07; the compression itself, PC02, is on hold: «not needed now», owner 2026-12-07 after PC01's numbers; the stored .eml is left as it is too: [BACKLOG.md](plan/BACKLOG.md)).
It reads every PDF attachment not in the trash and changes nothing. `PdfSizeAnalysis::analyse()` per file: left alone
when signed or timestamped (`/ByteRange`, `/Sig`, `/DocTimeStamp`, `/Perms`, found in the raw bytes: a signature's
bytes are never inside a packed stream), encrypted, a form with fields, with embedded files, PDF/A, or not understood;
otherwise every image XObject of the pages (and of their forms, 3 levels down) once, its dpi measured against its
page (the smaller of long/long and short/short, so a logo is never a scan). Grey and colour JPEG or Flate pictures of
a **random sample** (`--sample`, seeded) are scaled to `--dpi` and saved again as JPEG `--quality` with GD, in memory
(Flate ones handed to GD as a BMP, the buffer reversed and each row flipped back, so the colours are the PDF's own; up to `MAX_PIXELS`, 80 MP, PHP's limit raised to 2 GB); the smaller of old and
new counts. Black-and-white is estimated by area above 300 dpi; CMYK, JPEG 2000, indexed, TIFF Predictor 2 and the rest count
as unchanged. Pictures of files outside the sample are projected from the tried ones of the same kind and dpi band. When
the strict `PdfReader` refuses a file, a looser pass finds the image objects in the raw bytes (all measured against the
first `/MediaBox`). The command prints totals only (no names, numbers, subjects, paths), like `folders:suggest-eval`:
the files and space, what is left alone and why, kinds of pictures, the tried bands, the saving for files «worth it»
(`--min-percent` and `--min-mb`) and for all, the share inside stored `.eml` files (any name: the inbox's `email_…` and those dropped on *Νέο*; they keep the PDF again, ×1.37 as
base64; an `.html` copy keeps no attachment), per protocol year. PDF/A is also looked for inside packed XMP metadata;
any error while reading one file makes it «not understood», never stops the report.

### The rules the code keeps (tests check them)
- **A list of files uses `.file-row`** (R1zd): badge, 👁, `.file-row-main` (the name and what goes with it; the only part that
  wraps), then the buttons. Never `flex-wrap` on the row: the buttons then move with the name's length (`file-rows.spec.js`).

- The stored file is never changed by viewing: new files are stored unstamped; the stamp is only in `stamped/`, and
  its key changes with the template, the stamp's values, the file (`sha256`, else size+mtime), the renderer
  `REVISION`, `stamp_place` and `stamp_opaque` (`StampOnViewTest`).
- Files saved before R4f (`stamp_in_file`) are never stamped again; `stamp:old --none-stamped` clears the mark only,
  `--apply` keeps the old bytes in `stamp-originals/` (`OldStampsTest`).
- Only pdf, png, jpg/jpeg, gif, webp, txt open inline, with the extension's type; everything else downloads, risky
  stored types become `application/octet-stream`; always `nosniff`, `private, no-store`, and `sandbox` CSP except
  pdf/raster images (`SafeFileTest`, `secure-files.spec.js`).
- A .txt opens as `charset=utf-8` only when its bytes are UTF-8 (the first MB, as much as the preview reads, without a
  character cut at its end); else the charset the e-mail declared for it, if browsers know it (`SafeFile::content()`'s
  4th argument, the inbox only), else `windows-1253`, the rule of `Preview::text()` (Z33 review, R17: an e-mail's files
  are stored as sent since C13, and a Greek .txt of an older program opened as garbage;
  `test_a_text_file_opens_with_the_charset_of_its_bytes`).
- Uploads over `max_kb`, with a blocked extension anywhere in the name, or sniffed as a program/HTML/SVG are refused
  and nothing is saved (`SafeFileTest`); spaces and dots at the end of the name do not hide the extension, nor do
  invisible characters, which the stored name loses: the name as `FileNames::clean()` stores it is checked too (Z36,
  `FilesAndMailLimitsTest::test_invisible_characters_do_not_hide_a_blocked_type`), and the list
  has the Windows types that run code or open disk images (`chm`, `iso`, `vhd`, `mht`…, Z17b).
- R1y: a `.eml` saved by Thunderbird starts with `X-Mozilla-Status` lines, which libmagic does not know as mail; with a
  short text part it then finds `<!DOCTYPE html>` in the first 4 KB and says `text/html`. `SafeFile::sniff()` takes a
  `.eml` (last extension) whose content starts with a header block holding `From` and `Date` for `message/rfc822`;
  `ProtocolWriter` stores that type. Only `text/html` is overridden, never a program; an `.eml` is still downloaded or
  previewed sandboxed (`ThunderbirdEmlTest`, e2e `email-upload.spec.js`).
- Uploading (Livewire's `upload-file` endpoint, `config/livewire.php`) needs a signed-in user, 20 a minute
  (`throttle:20,1,livewire-upload`); `ProtocolForm::_startUpload()` refuses readers (Z17b, `FilesAndMailLimitsTest`).
  Z33 (C44): a batch the throttle refuses (21 large files in a minute: one over half the limit goes up alone) is not
  «ίσως είναι πολύ μεγάλο»: `ProtocolForm::_uploadErrored()` says nothing while `uploadWaitFor()` (the middleware's own
  key: prefix + sha1 of the user id) is over the limit; `send()` asks `uploadWait()`, shows `#upload-waiting`, waits and
  sends that batch again (up to 5 times), then names what it gave up on (`uploadGaveUp()`). The throttle's numbers stay
  as Z17b set them (`test_a_batch_refused_by_the_upload_throttle_waits_and_is_not_called_too_large`). The wait is at
  least 1 s: the line says «1 δευτερόλεπτο», otherwise «… δευτερόλεπτα» (review R14; `tests/js/upload-waiting.test.mjs`
  evaluates the line's `x-text`).
- Word, Excel and OpenDocument files whose parts unpack to more than `attachments.unpacked_max_mb` (150) or have more
  than 10,000 parts are not previewed (a notice) or stamped (left as they are): `PackedFile::tooLarge()`; a PDF stream
  unpacks to at most `PdfReader::$maxDecoded` (64 MB), and a PDF whose numbers would make the reader allocate without
bound (a PNG predictor's `/Columns` longer than the data, more than `PdfReader::MAX_OBJECTS` = 500,000 cross-reference
entries) is refused before anything is allocated, so it goes to the markpdf fail-over (or is served as it is) instead of
ending the request (Z33,
`FilesAndMailLimitsTest::test_a_pdf_whose_numbers_ask_for_unbounded_memory_is_refused`); the old stamp program (`markpdf`) runs at most 30 s and 1 GB
  (`prlimit`) (Z17b).
- A file uploaded again under its name keeps the protocol's one row on that path, whatever its ΑΔΑ or sniffed type
  (Z33, `ProtocolWriterTest::test_a_file_uploaded_again_under_its_name_keeps_one_row`).
- A new file never replaces **another** protocol's file that has the same stored name (5/2025 and 5/2026 of one date
  in one folder): it gets «name (2).ext» (Z17b).
- The preview page has CSP `sandbox; default-src 'none'; img-src data:; style-src 'unsafe-inline'; font-src data:`;
  document text is escaped; e-mail HTML loses scripts, frames, `meta`/`base`/`link`, `cid:` pictures become `data:`;
  a docx with an «External» picture is shown without pictures and not stamped (`PreviewTest`); since Z17b
  `OfficeImages::hasExternal()` takes the External ids of **every** `.rels` file at any depth and the picture
  references of every part (PhpWord reads a main part named in `_rels/.rels` with `document.xml.rels`, and headers in
  sub-folders), `FilesAndMailLimitsTest`.
- A stored name fits 255 bytes and `savedPath` 255 characters, keeps its extension, never cuts a character
  (`FileNamesTest`, `TrashTest::test_same_long_name_twice_still_fits`).
- A stored and shown name is the same on Windows, Linux and macOS, so a plain copy keeps it (Z41, owner 2026-12-10):
  `FileNames::clean()` makes it Unicode NFC (a Mac sends «ί» as ι + a combining accent, NFD, another name than the
  same one typed on Windows or Linux) and drops dots and spaces at its end (Windows drops them: «Αίτηση.» was copied
  as «Αίτηση» or refused); `fit()` and `available()` never add one. A new folder code (its files' folder,
  `arxeio/<code>`) does not end in a dot or a space either (`FolderCatalog::CODE_PATTERN`; an existing code is kept).
  Characters Windows refuses were already replaced (`< > : " / \ | ? *`), a reserved name (`CON`, `NUL`, …) cannot
  occur because every stored name starts with «<number>-<date>_», and a name fits Windows' 255 characters per name
  (255 bytes ≤ 255 UTF-16 units). Files stored before Z41 keep their names (the old server's came from Windows: no
  trailing dots, no names differing only in capitals; their paths can be up to about 219 characters).
- **Capitals** (Z41, owner: «serious»): Linux tells «Report.pdf» from «report.pdf», Windows does not, so no two stored
  names in a folder differ only in capitals. `FileNames::windowsKey()` compares as Windows does (simple upper case,
  Greek too: final ς as σ; NFC); `sameOnWindows()` finds a clash among this save's paths and the attachments' rows
  (also trashed: the column's `utf8mb4_general_ci` already ignores capitals, its matches are compared exactly);
  `available()` counts a clash as taken («name (2).ext»). `ProtocolWriter` replaces the protocol's own file uploaded
  again in other capitals (R4f; before, a second file no row pointed to, the row left on the old one) and keeps any
  other clash next to it; before Z41 the database also gave the second file of a pair in one save the first one's
  row. A folder change leaves a file in the old folder when the new one has it in other capitals; the trash, a
  restore and a folder merge go through `available()`.
- **Path length** (Z41): Windows refuses a whole path past 260 characters (Explorer, copy, older programs). A new
  stored path keeps to `FileNames::PORTABLE_PATH_CHARS` (160): `fit()` shortens the name on the disk (the name shown
  stays whole) and `available()` its «(N)» name, so a copy leaves 99 characters for the folder it goes into
  («D:\protocol-backups\full-…\files\», the export to folders). A folder change keeps the name (the folder codes are
  short: a new one has at most `FolderCatalog::CODE_MAX_CHARS`, 40). Codex review on PR 353: a shortened name ends in
  «~» + 6 hex of the whole name's SHA-1, so two names cut alike stay two stored names (the second upload «replaced»
  the first, R4f) and the same name gives the same one; a folder that leaves no room keeps `MIN_BASE_CHARS` (20) of
  the name within the column (a folder code accepted before Z41 that leaves no room: a name that fits the column
  stays whole, and the result is never longer than the rule before Z41 gave); a file stored before Z41 under its longer name (`fit(…, MAX_PATH_CHARS, false)`, the old
  rule) is still found and replaced. Since the later review rounds, `ProtocolWriter::storedName()` decides every stored
  name in one place: the protocol's own live file in the same folder (not one of this save, not a path another
  protocol's row shares) whose stored name is the new one, or else whose shown name is the new file's (both compared
  with `windowsKey()`), is replaced (R4f); so a file stored under any older rule is found by its name (a longer path, a
  name with a dot at its end or decomposed, a «(2)» shortened to fit or given because another protocol has the name, in
  any capitals). Otherwise a name taken by a row (also another protocol's, trashed) or by this save, also in other
  capitals, gets «(N)»; a file on the disk that no row points to is written over, as before. `tools/check-attachment-names.php` / `./dev.sh real check-names` counts paths over 160 characters and names
  differing only in capitals too, for the old server's files (counts only; `--list` names them).
- **Backups and restores** (Z41, owner: «check the new mechanism against the backup and restore cycles»): the full
  backups keep files by checksum (names only in the manifest), `restore-full` and `ops.sh restore` put the stored
  names back on Linux, the export and the converters already wrote «(2)» for a name taken in other capitals and took
  long paths, `attachments:import` finds old files whatever their case and form; the daily zip's `unique()` now uses
  `windowsKey()` (it ignored capitals but not the Unicode form). The table of every cycle: [Z41.md](reports/Z41.md).
- Tests: `FileNamesTest::test_names_are_compared_as_windows_compares_them`,
  `ProtocolWriterTest::test_no_two_stored_names_in_a_folder_differ_only_in_capitals`,
  `test_a_stored_path_leaves_room_for_the_folder_it_is_copied_into`, `test_a_file_stored_before_the_shorter_paths_is_still_replaced`,
  `FileNamesTest::test_two_long_names_cut_alike_stay_two_stored_names`, `test_a_folder_that_leaves_no_room_still_keeps_names_apart`,
  `CheckAttachmentNamesScriptTest`. Tests: `FileNamesTest::test_a_name_never_ends_in_a_dot_or_a_space`,
  `test_a_name_is_stored_in_one_unicode_form`, `FolderAdminTest::test_a_new_code_does_not_end_in_a_dot_or_a_space`,
  `KeywordSuggestionsTest::test_a_name_from_a_mac_gives_the_same_words`; browser `attachment-names.spec.js` (Z41).
- A stored and shown name has no `\p{C}` code point (Z35, P2/P5 of the penetration test): `FileNames::clean()` turns
  controls (C0, C1) into «-» and drops the invisible ones (zero-width space, LRM / RLM, the bidi overrides and isolates,
  the byte-order mark, private-use and unassigned code points; an emoji loses only its joiner). Flysystem refuses a path
  with any of them (`CorruptedPathDetected`): before, an e-mail whose attachment had one was not registered at all and a
  file picked in Νέο was dropped; a right-to-left override also showed «Report(U+202E)cod.pdf» as «Reportfdp.doc». A rename
  goes through `TextInput::clean()` (which drops the bidi controls too) and `FileNames::clean()`. Names stored before
  keep their characters (`FileNamesTest::test_clean_leaves_no_invisible_or_control_character`, `InvisibleCharactersTest`).
- A change of folder re-points a row only when its file has moved, and copies a file another protocol shares (Z33,
  `ProtocolWriterTest::test_changing_the_folder_repoints_a_row_only_when_its_file_moved`,
  `test_changing_the_folder_leaves_a_shared_file_to_the_other_protocol`).
- A folder cannot leave `arxeio/` (`..`, leading `/`, `\`, NUL) and cannot be `backups`, also written `./backups`
  or `.//backups` (compared after `.` and empty segments are dropped, as the disk does: Z17b)
  (`ProtocolWriterTest::test_folder_can_not_lead_out_of_the_archive`, `SecurityReviewTest::test_the_backups_folder_is_not_a_protocol_folder`).
- Trashing never overwrites a file in `trash/`; purging never deletes a file a live row points to; rows trashed
  before R4b are looked for in `trash/` only (`TrashTest`). Trashing a file another live row shares copies it, and the
  purge gives a shared file moved before Z33 back to the live row's path (Z33,
  `TrashTest::test_trashing_a_file_another_live_row_shares_leaves_that_rows_file`,
  `test_purging_a_shared_file_moved_before_z33_gives_it_back_to_the_live_row`); one that cannot go back stays in the
  trash, and the clean-up goes on with the other rows (Z33,
  `TrashTest::test_a_shared_file_that_can_not_go_back_stays_in_the_trash_and_the_clean_up_goes_on`,
  `ProtocolTrashTest::test_purging_a_protocol_keeps_a_shared_file_that_can_not_go_back`).
- A trashed or purged file keeps no stamped copy in `stamped/`; the daily clean-up removes those of files no longer
  live (Z33, `TrashTest::test_trash_and_purge_remove_the_stamped_copies`).
- The daily clean-up runs once a day however many requests arrive (`TrashTest`) and is recorded as the system, not the
  user whose request ran it (`AuditLogTest`).
- Restoring a protocol: original number if free, else a new one; who may restore: administrators any, writers and
  assigners only their own (`ProtocolTrashTest`).
- Trashed files: writers and assigners see, download and restore only those they deleted, restore only while they may
  edit the protocol, never purge (`TrashTest::test_writers_see_and_restore_the_files_they_deleted`).
- Download and preview follow the protocol's view rule; stamp place: anyone who may view; purging the trash, *Εκκαθάριση*,
  backups, stamp designer: administrators, checked in `boot()` on every request (`SecurityReviewTest`).
- A failed or incomplete dump, or a full disk while compressing, reports an error and leaves no file (`BackupTest`).

### Before changing it

- **«Με σφραγίδα» is a button (R5zh, owner's option B).** `x-stamp-toggle` draws a round button with `x-stamp-icon`
  (a rubber stamp; Bootstrap Icons has none), purple when on; the checkbox (`data-stamp-toggle`, ids `…-input`) lies over
  it see-through, so `preview.js`, Space and screen readers work unchanged. The greyed one before a number
  (`#preview-stamp-later`) is the same, disabled. Styles: «R5zh» in `app.scss`.
- **Printing is the browser's (owner, 2026-12-11).** No print button of our own: a PDF prints from the browser's PDF bar
  (Firefox: always there; Safari: *Open in Preview*, ⌘P), as shown, so stamped when «Με σφραγίδα» is on. A Word file
  (docx, odt) is previewed converted and unstamped: `#preview-word-stamp-note` says the stamp, ↖ ↑ ↗ and the opacity act
  on the file «Λήψη» gives (`showPlace()` in `preview.js`, R5zf).
- Paths in `savedPath` are relative to the default disk and assumed to start with `arxeio/` or `trash/`; `Trash`,
  `Attachment::fileCandidates()`, `FolderMerge` and `ServerFiles` all rewrite that prefix. Changing the layout means
  a migration of every row and of the production copy (`attachments:import` copies by the row's path).
- Old rows can share a path, and old trashed rows still say `arxeio/…`: keep the "never delete a live file" checks.
- `StampedCopy::forget()` must run whenever what the stamp shows changes outside the key, and when a file leaves
  (`Trash::trash()` and `purge()` call it: the trash saves quietly, so the soft-delete event that did it never runs;
  Z33). The daily clean-up (`Trash::purgeExpired()`) also runs `StampedCopy::forgetOrphans()`: copies of attachments
  no longer live, such as those left before Z33.
  Bump `StampRenderer::REVISION` when the drawing changes so old copies are made again. `stamped/` can be emptied.
- `size`/`sha256` feed the duplicate check and the check of the files on the disk (A15; both in docs/CHECKS.md) and the stamp key; old files need
  `attachments:fill-metadata` at migration. Production was never stamped: run `stamp:old --none-stamped`, never `--apply`.
- Raising the 64 MB limit means `config/attachments.php`, `config/livewire.php`, `docker/php/local.ini` and nginx together.
- Known, kept on purpose (Z33 review, C8; the owner's answer to question 19, 2026-12-10: «Do not alter the original. Keep it as it is»): `Stamp::word()` does not add the stamp to the stored package, it reads the
  whole document with PhpWord and writes a new one. What PhpWord's readers do not model is lost in the stamped copy:
  an `.odt` keeps only its paragraphs, headings and lists (no tables, pictures or styles); a `.docx` gets embedded
  objects (`w:object`) as the text «<Object: …>» and shapes and text boxes (`mc:AlternateContent`) as plain text, and
  a document with its own default header gets a second one. The original is intact (`?original=1`, «Χωρίς
  σφραγίδα»). The fix is to stamp in place (ZipArchive: an image part, a relationship and a header/footer part or a
  run in the existing one for docx; a frame in the master page's header in `styles.xml` and `Pictures/` for odt),
  checked in Word and LibreOffice; until then the owner may choose to leave `.odt` unstamped.
- A new previewed type: add to `Preview::CONVERTED`, keep the CSP and the sandboxed frame; a new inline type: add to
  `attachments.inline` only if it cannot run script.
- Planned for later (R4r, on hold, owner 2026-12-03): Word / Excel previewed as a PDF made by a separate converter
  service, today's HTML as the fallback; the recommendation is in [BACKLOG.md](plan/BACKLOG.md) («Later»).
- PC01's report must stay read-only and print totals only (`PdfSizeReportTest`); a later compression (PC02) must never
  rewrite a file `PdfSizeAnalysis::signed()` or the other skip reasons name.
- Downloads, trash, restore, purge, rename and stamp-place changes write the audit log (docs/AUDIT-LOG.md); code that
  saves quietly (`saveQuietly()`) records by hand.

### Tests

- PHPUnit: `tests/Feature/AttachmentsPanelTest.php`, `AttachmentRenameTest.php`, `AttachmentMetadataTest.php`,
  `SafeFileTest.php`, `PreviewTest.php`, `StampTest.php`, `StampPlaceTest.php`, `StampOnViewTest.php`,
  `OldStampsTest.php`, `TrashTest.php`, `ProtocolTrashTest.php`, `BackupTest.php`, `ServerFilesTest.php`,
  `FolderGlossaryTest.php`, `ProtocolWriterTest.php` (files not stored, folder moves), `SecurityReviewTest.php`,
  `PdfSizeReportTest.php` (PC01);
  `tests/Unit/PdfSignedCheckTest.php` (PC01: a pattern-engine failure counts as signed);
  `tests/Unit/FileNamesTest.php`.
- Browser: `e2e/tests/attachments-panel.spec.js`, `attachment-names.spec.js`, `attachment-rename.spec.js`,
  `preview.spec.js`, `stamp.spec.js`, `stamp-on-view.spec.js`, `trash.spec.js`, `protocol-trash.spec.js`,
  `backup.spec.js`, `secure-files.spec.js`.

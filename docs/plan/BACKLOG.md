# Backlog — electronic_protocol rebuild

Status: **v3 — module-by-module rebuild plan, approved approach** (2026-11-12).

📊 **Live progress (PERT/CPM, diagrams): [PROGRESS.md](PROGRESS.md)** · status/dependencies are kept in [tasks.toml](tasks.toml) · hand-off notes: [HANDOFF.md](HANDOFF.md)
Source: owner's requirements document (Greek) + code-review findings (🔎). Every owner request is mapped in the **Traceability** table at the end.

Legend
- **Cat**: SEC security · BUG · DATA schema/data · BE backend · UI · EMAIL · AUTO checks · AUDIT · MOD modernization · INFRA
- **Pri**: P0 urgent · P1 high · P2 normal · P3 low
- **Size**: S (< ~1h agent work) · M (one session) · L (one session, split further if needed when started)
- 👤 = needs owner action before/after (e.g. provide emails, run a data migration on real data locally)

## Decisions (owner)

| Topic | Decision |
|-------|----------|
| Approach | **Module-by-module rebuild inside the running app.** Old code for a module is deleted once the new module passes tests. App stays usable after every merge. Upstream (g-theodoroy) changes will no longer be merged. |
| Stack | Laravel (current) · PHP latest safe stable · **MySQL only** · **Blade + Livewire + Alpine + Bootstrap 5** · Vite |
| Workflow | Branch `task/<ID>-slug` → PR to `master` → **Claude merges when CI is green** → evidence report `docs/reports/<ID>.md` |
| Production | (2026-11-16) After the rebuild production runs the **Docker stack** (same image + MySQL 8.4 as dev/CI), replacing XAMPP (PHP 8.1, MariaDB 10.4), on the same Windows 11 PC via Docker Desktop + WSL 2. Owner migrates the old DB and files into it; no XAMPP compatibility work. |
| Real data | Stays on owner's machine (git-ignored `local-data/`). Claude uses synthetic data / row-less schema dumps. |
| Emails | Repo is a public fork (can't be private). Commit only public-safe `.eml`; sensitive ones stay in owner's `local-data/emails/`. 📧 **Remind owner before every email task.** |
| Errors | Clear message for everyone; technical details only for administrators. |
| Global search | Gmail-style box in top bar with filters (`από:`, `φάκελος:`, `έτος:` …); results on a **separate page**. |
| "Δεσμευμένος" | Number already used by another protocol. |
| Subject from attachment | Filename (no extension) as grey placeholder; applied on save if left empty; click to edit. |
| Keywords | Significant words of email subject + body (Greek stop-words removed). |
| Auto-assignment | Admin maps folder (Φ.) → users for διεκπεραίωση and/or ενημέρωση; every protocol added to that folder is auto-assigned. |
| Duplicates | Subject, incoming number, sender, attachment contents: all equal → "identical", some equal → "partially identical". |
| Gaps | Reminder banner only, no auto-fill. Scope: "check from number" + "last N months" (default 6), per year. Saving onto an existing number keeps failing (correct). Deleting a protocol is only done to replace it. |
| Collapsed sections | Remembered per browser. |
| Audit log | Required, low priority: who did what and when. |
| Folder codes | (2026-11-20) **The dot after Φ is optional and never counts** (the old app wrote both `Φ.2` and `Φ12`): `Φ12` = `Φ.12` = `φ12` in search (fields, `φάκελος:`, free words), the folder picker and folder merges; protocols keep their code as written. The dots inside the number count (`Φ.1.1` ≠ `Φ.11`). `App\Support\FolderCode` (+ `folderKey` in tags.js). |
| Names and addresses | (2026-12-15) Latin names **Theseus** and **Ariadne** (the myth's English spellings, [BRANDING.md](../BRANDING.md)). On the office LAN: `http://theseus.protokollo.local` (port 80) and `http://ariadne.protokollo.local:8088`, both names to the server's fixed address, **no front server** (task P20). The names work without the internet: each PC's `hosts` file, not the router's or sch.gr's DNS (kept out for now). |
| HTTPS | (2026-12-15) **Optional, outside the project's scope**: the application runs over plain HTTP inside the LAN (passwords cross the LAN unencrypted: accepted). A system operator who puts it anywhere else brings and manages a reverse proxy with a certificate; the application only needs `APP_URL=https://…` and `TRUSTED_PROXIES` ([security.md](../manual/sysops/security.md#https-optional)). No HTTPS on the dev stack either. |
| Free space | (2026-12-16, revises 2026-12-04) The application **shows the drives' real free space and warns** (task P21): measured on the server by a cron job in Ubuntu (`./ops.sh disk-report`, WSL or a Linux-only server; Windows' Task Scheduler only as a fall-back), read by the app from a file, shown on *Αντίγραφα ασφαλείας*. Set up on the 8090 rehearsal too. Limits (question 23): 20 % / 10 %, also corrected for the application's own size (the room a backup or a restore needs); a forecast of the time left, always shown as an estimate not to rely on alone. |
| Folders | (2026-11-19) The owner's list is the folders glossary ([`docs/FOLDERS.md`](../FOLDERS.md)). Heading + text in one description. Φ.13 kept, «(Καταργήθηκε)». **Φ.43 is merged into Φ.46 — also in every later data migration / the move to the new version** (`merges` in `folders.json`). |

## Plan overview

| Phase | Purpose |
|-------|---------|
| 0 Foundation | Tests, CI, Docker, evidence tooling — the safety net |
| 1 Urgent patches | Exploitable / data-corrupting issues, fixed in current code now |
| 2 Platform | Upgraded backend, new frontend stack, shared layout & components |
| 3 Data model | Schema fixes, each verified 👤 on real data locally before merge |
| 4 Module rebuilds | Each module rewritten with its requested features built in |
| 5 Finish | Integrity checks, audit log, removal of all legacy code, final security review |

---

## Phase 0 — Foundation

| ID | Task | Cat | Pri | Size | Depends |
|----|------|-----|-----|------|---------|
| F01 | GitHub Actions CI: composer install, PHPUnit on MySQL 8, PHP lint, `composer audit`, `npm audit` | INFRA | P0 | S | — |
| F03 | Local Docker dev stack: fix Dockerfile (🔎 PHP 8.4 no longer bundles `ext-imap`; current build very likely fails), MySQL, mock IMAP/SMTP server with synthetic emails. 📧 | INFRA | P0 | M | — |
| F02 | Test foundation: factories, synthetic Greek seeders, **characterization tests** of current behavior (login, register, create/edit/copy, list, search, download, roles, settings). These become the spec of legacy rules | INFRA | P0 | L | F01 |
| F04 | Real-data loader for owner: import production MySQL dump + attachments from `local-data/` into the local stack 👤 | INFRA | P0 | S | F03 |
| L01 | 👤 Owner's computer: VS Code + Docker, `./dev.sh up`, load the real DB/attachments with the F04 loader, open the app locally. Claude prepares `.vscode/` tasks + a step-by-step guide; the owner runs it (real data never leaves the owner's machine). Ask the owner's OS at start | INFRA | P1 | S | F04 |
| L02 | 👤 Owner's second computer (macOS) + Fedora VS Code from RPM; switch between them at any time (`docs/LOCAL-SETUP.md`) | INFRA | P1 | S | L01 |
| F05 | Evidence tooling: Playwright E2E + screenshots against Docker stack, report template | INFRA | P0 | M | F02, F03 |
| F08 | 🔎 (from the owner's e-mails, 2026-11-16) Attachment file names must fit **255 bytes** on Linux (Docker production, WSL 2): today names are cut at 120 *characters*, but Greek letters take 2 bytes, so a long Greek name + the `num-date_key_` prefix fails to save. Cut by bytes on a character boundary for new files; `./dev.sh real check-names` counts existing files whose names are too long, before the owner copies files from Windows (NTFS allows them). Confirmed 2026-11-16: the attachment is **recorded but the file is not written** and registration reports success (`test_known_bug_long_greek_attachment_name_*`); also names of only illegal characters lose the extension and nameless attachments get an empty name (`test_known_bug_attachment_names_without_usable_characters`) | BUG/INFRA | P1 | S | F04 |
| F06 | nginx looks up the `app` container through Docker DNS while running, so a recreated app container (new IP, e.g. after Docker Desktop restarts) no longer causes 502 until nginx is restarted. Found by the owner on the Mac | INFRA | P1 | S | F03 |

## Phase 1 — Urgent patches (current code)

Written as small reusable services so the rebuilt modules reuse them instead of redoing them.

| ID | Task | Cat | Pri | Size | Depends |
|----|------|-----|-----|------|---------|
| S00 | 🔎 **Open admin registration**: `POST /register` always routed, no `.denyregister` check, default `role_id = 1` (Διαχειριστής). Confirm with test, fix | SEC | **P0** | S | F02 |
| B03 | Manually edited protocol number **and date** overwritten on save. 🔎 `safeNewProtocolNum` ignores submitted number. Respect manual edits; taken number → inline error, nothing lost; find date reset cause | BUG | P0 | M | F02 |
| B08 | 🔎 Numbering race (`MAX()+1`, no lock) → duplicate-key 500s with concurrent users. Locked transaction + retry; concurrency test | BUG | P0 | M | F02 |
| S02 | Access control: users find protocols not assigned to them by number (owner report); 🔎 `download/{attachment}` has no check. Central Laravel Policy for protocols/attachments + tests | SEC | P0 | M | F02 |
| A02 | Missing-number banner on the main list (owner: **important**). Settings "check from number" + "last N months". Gap service reused later by R2/A01 | AUTO | P1 | M | B08 |
| S04 | 🔎 `.env` with `APP_KEY` committed. Remove from git, `.env.example`, rotation instructions 👤 | SEC | P1 | S | — |
| B04 | Descriptive error pages instead of bare 500: friendly message + error ID; details for admins | BE | P1 | S | — |
| B09 | 🔎 (from F02, confirmed by test) **All outgoing email crashes (HTTP 500)**: receipts, "send receipt" button, assignment notifications use the SwiftMailer API (`setBody`, `Mail::failures`) removed in Laravel 9. Protocol is saved, user sees an error. Port to Laravel Mail/Mailables | BUG | **P0** | S | F02 |
| B07 | Diagnose random timeouts/500s: request IDs, structured logs, slow-query log (Z31: a request id on every log line and in X-Request-Id; the lines keep Laravel's format with their context, which the log viewer R6e reads); fix top causes that aren't solved by later modules 📧 | BUG | P1 | M | F03, B04 |
| B10 | 🔎 (owner, 2026-11-16) **Ρυθμίσεις → Backup creates empty files and says "success"**: `mysqldump | gzip` checked only gzip's exit code; no `--no-tablespaces` (PROCESS privilege), host fixed to localhost, password unquoted in a shell command, `mysqldumpPath` run by the shell, wrong date (`m` for minutes). Also download/delete accept any name (part of R6c). Until deployed: export with phpMyAdmin | BUG/SEC | P1 | S | — |

## Phase 2 — Platform

| ID | Task | Cat | Pri | Size | Depends |
|----|------|-----|-----|------|---------|
| N01 | PHP latest safe stable in Docker/CI; update all Composer packages; replace abandoned ones; drop `ext-imap`/c-client; `webklex/php-imap` latest (native sockets) | MOD/SEC | P1 | M | F01–F03 |
| N02 | Laravel structure: `App\Models\*`, `bootstrap/app.php`, class-based routes, route groups with `auth`, policies registered | MOD | P1 | M | N01 |
| N03 | Frontend toolchain: Vite, Bootstrap 5, Livewire, Alpine. New app layout with **top navigation bar** and global-search slot, used by all rebuilt pages (legacy pages keep old layout until rebuilt) | MOD/UI | P1 | M | N02, F05 |
| N04 | Shared UI components: **pill action buttons** (text + margin, single row, overflow menu on narrow screens); **date input** (single number → day of current month/year, `9`→`09`, calendar picker, prev/next/today buttons); file-type icon + size badge; inline notices; toasts; confirm dialog | UI | P1 | M | N03 |

## Phase 3 — Data model (each 👤 verified on real data locally via F04 before merge)

| ID | Task | Cat | Pri | Size | Depends |
|----|------|-----|-----|------|---------|
| D01 | `thema`, `in_perilipsi`, `out_perilipsi` VARCHAR(255) → TEXT. 🔎 Owner (2026-11-16): an e-mail with a subject over 255 characters is not registered (MySQL 1406 "Data too long for column 'thema'"), the inbox just reloads; the error shown is the raw SQL with the e-mail's data. Replace `test_known_bug_*subject_over_255*` in `StoreFromEmailTest`; also check `in_arxi_ekdosis` (long sender names) and show a clear message, never the SQL. Moved to Batch 4 | DATA/BUG | P1 | S | F02 |
| D02 | 🔎 Assignments stored as text `"d14,e10,"` searched with `LIKE` → proper `protocol_assignments` table (user, type d/e; Z31: one done date per protocol, `diekp_date`: a done date per assignee was left out in D02 and is a question for the owner, OWNER-TODO); backfill and fast, correct filtering | DATA | P1 | M | F04 |
| D03 | Attachment metadata: size, SHA-256 hash, `deleted_by`; backfill command (for U05, A05, T01) | DATA | P2 | S | F04 |
| D05 | 🔎 (from F03) Convert tables from `utf8` (3-byte) to `utf8mb4` so emoji/symbols can be stored without errors 👤. Real examples from the owner: an e-mail with an emoji fails to register; an emoji in an attachment name leaves a protocol without that attachment | DATA | P1 | S | F04 |
| D07 | (owner, 2026-11-19) **Folder glossary**: the owner's official folder list with full descriptions (`database/data/folders.json`, `docs/FOLDERS.md`) applied with `php artisan folders:glossary [--apply]` (only descriptions; retention/remarks kept; Φ.37–Φ.42 untouched). **Merge Φ.43 → Φ.46**: protocols, attachment files, rules; Φ.43 removed. 👤 runs it on the real copy, then at deployment | DATA | P2 | S | R6b |
| D08 | (owner, 2026-11-20) Folder codes written without the dot (`Φ12`) in old protocols: search (folder field, `φάκελος:`, free words) and the folder merge find every spelling, not only the list's | DATA | P2 | S | D07 |
| D04 | 🔎 Dates stored as integers `Ymd` → real DATE columns; backfill | DATA | P2 | M | F04 |

## Phase 4 — Module rebuilds

Each module: new services + Livewire screens on N03/N04, POST/DELETE + CSRF for all actions (🔎 S03), escaped output (🔎 S05), policy checks (S02), tests, legacy code for that module deleted.

### R1 Protocol entry
| ID | Task | Cat | Pri | Size | Depends |
|----|------|-----|-----|------|---------|
| R1a | Protocol service: numbering (B03/B08 services), validation, **input sanitation** (`--` bug + fuzz `' " ; % _ \ < > &`, emoji, Greek), copy **incl. date**, writer may edit date when setting enabled, replace ΕΛΕΥΘΕΡΟ placeholder with confirmation; write assignments to `protocol_assignments` and drop the text column `diekperaiosi` (D02 keeps it in sync until then; also receipts/prints still read the text) | BE/BUG | P0 | M | D01, D02 |
| R1b | Protocol form screen: number with "**already used**" indicator, TAB → day field, date components, inline non-blocking notices for existing subject / incoming number (replaces YES/NO dialog), pill actions | UI | P1 | M | R1a, N04 |
| R1c | Attachments panel: always open on new/copy, **whole-window drag-and-drop**, file icons + size, subject placeholder from filename | UI | P1 | M | R1b, D03 |
| R1d | Auto-assignment on save using folder rules (rules UI in R6b) | BE | P2 | S | R1a, R6b |

### R2 Protocol list
| ID | Task | Cat | Pri | Size | Depends |
|----|------|-----|-----|------|---------|
| R2 | Main list rebuilt: filters (mine / assigned / pending / done), sorting, sticky header, pill actions, gap banner (A02) integrated | UI | P1 | M | N04, D02 |

### R3 Search
| ID | Task | Cat | Pri | Size | Depends |
|----|------|-----|-----|------|---------|
| R3a | Advanced search screen: year optional prefilled with current year, Enter submits (also "Σχετικοί αριθμοί"), **partial match** on incoming number and text fields, accent/case/symbol-insensitive folder autocomplete. 👤 Owner (2026-11-18): folder choice **«Χωρίς φάκελο»** (protocols on hold / placeholders) and a **pending check** for a date range: protocols without a folder **or** with ΕΚΚΡΕΜΟΤΗΤΑ in the subject (added as a suffix while pending, removed later; accent/case-insensitive). An empty result must say clearly that nothing is pending in that range | UI/BE | P1 | M | N04, D02 |
| R3b | Gmail-style query parser: free text + `από:` `προς:` `φάκελος:` `έτος:` `αρ:` `θέμα:` … (unit tests) | BE | P2 | M | R3a |
| R3c | Global search box in top bar + **separate results page**, live suggestions, access-controlled | UI | P2 | M | R3b |

### R4 Attachments & trash
| ID | Task | Cat | Pri | Size | Depends |
|----|------|-----|-----|------|---------|
| R4a | Secure file handling: policy-checked download, safe `Content-Disposition`, upload type/size validation (🔎 S06) | SEC | P1 | S | S02 |
| R4b | **Trash with retention**: setting "keep N days", daily auto-purge (scheduler), trash page with original protocol (number/year/subject, link), deleted by/when, restore / delete now; covers attachments of deleted protocols. 🔎 (D03) the trash button moves the file to `trash/` but keeps the `arxeio/` path in `savedPath` | DATA/BE | P1 | M | R4a, D03 |

### R5 Email
📧 Remind owner to provide emails before starting.
| ID | Task | Cat | Pri | Size | Depends |
|----|------|-----|-----|------|---------|
| R5a | Email service: IMAP via new library, **EML cache** (mailbox + UIDVALIDITY + UID, headers-only on revisit, locking for concurrent users, expiry), correct charset decoding (**`??` bug**: ISO-8859-7, Windows-1253, RFC 2047). 🔎 Owner's example (2026-11-16): Horde webmail splits a sender name *inside* a 2-byte Greek letter across encoded words; both decoders (mail-mime-parser and `HeaderDecoder`) then show `??`; join adjacent encoded words before decoding (`test_known_bug_sender_name_split_inside_a_greek_letter_*`). Registration must be all-or-nothing: an attachment that fails must not leave a protocol behind with the e-mail still in the inbox (the emoji example is fixed by D05; R5a needs its own test with an attachment that fails to save) | EMAIL | P1 | L | N01 |
| R5b | **winmail.dat** (TNEF): extract body + inner attachments, show/register those instead | EMAIL | P2 | L | R5a |
| R5c | Inbox screen: **left sidebar** message list (click scrolls to message), **collapsible plain/HTML sections** remembered per browser, empty page → back to page 1, file icons + sizes from MIME structure, pill actions | UI | P1 | M | R5a, N04 |
| R5d | Register-from-email flow: AJAX save with **specific inline error** (no reload, email stays visible as not registered), no green attachment-count popup, inline notices, subject placeholder, **keyword suggestions** from significant words | EMAIL/UI | P1 | M | R5c, R1a |

### R6 Administration
| ID | Task | Cat | Pri | Size | Depends |
|----|------|-----|-----|------|---------|
| R6a | Users & roles screens; registration only for first admin (S00 kept) | UI/SEC | P2 | M | N04 |
| R6b | Folders (Φ.) screen + **auto-assignment rules** (folder → d-users / e-users) | UI/BE | P2 | M | N04, D02 |
| R6c | Settings (incl. gap-check and trash-retention settings), backups (🔎 path traversal fix), archive/expired screens | UI/SEC | P2 | M | N04, R4b |

### R7 Printing & exports
| ID | Task | Cat | Pri | Size | Depends |
|----|------|-----|-----|------|---------|
| R7 | Protocol book print, receipts (+ email receipt), XLS export, attachment-clearance print: rebuilt on new layout, output checked against legacy output | UI | P2 | M | R2 |

### Batch 9.6 — owner's requests (2026-11-23)
Answers (owner, 2026-11-23): `putStamp` is on in production; preview option (b) (browser + JS converters for docx/xlsx; done on the server instead, see [R4c](../reports/R4c.md));
one note per user, with sections and to-dos; Batch 9.6 runs **before Batch 10** (so Z01–Z03 cover the new pages).
Stamp: attachments must print **with or without** the stamp, the stamp's contents are editable (owner, 2026-11-24: by
**Διαχειριστής and Συγγραφέας** — Αναθέτων too, as it has every Συγγραφέας right; Αναγνώστης cannot; position stays
**top right of the first page** for now), and it follows the
organisation's official stamp (the owner's image is in git-ignored `local-data/`: it names the organisation, so it is
**never committed**; the repository ships an invented «ΥΠΗΡΕΣΙΑ ΔΟΚΙΜΗΣ» stamp).

| ID | Task | Cat | Pri | Size | Depends |
|----|------|-----|-----|------|---------|
| R3h | **Direct links** `/protocol/{num}` (this year) and `/protocol/{num}/{year}` → the protocol's form. Not found, not allowed, bad number/year → the **same** «Δεν υπάρχει» page (does not reveal that a protocol exists), with a search link. «Σύνδεσμος» pill in the form copies the link | UI/SEC | P2 | S | R1b |
| R3i | **Relative dates + who registered**: `πότε:` = `ημ:`; values `σήμερα`, `χθες`, `εβδομάδα` (Mon→today), `7μέρες`/`τελευταίες7` (any N), `μήνας`, `πέρσι`, for every date operator; `χρήστης:`/`καταχώρισε:`/`user:` on `protocols.user_id` (partial name, like `ανάθεση:`); `format()` writes them back. Advanced search: quick date buttons and «Καταχωρίστηκε από». E.g. `πότε:7μέρες χρήστης:Α είναι:εκκρεμές` | BE/UI | P2 | M | R3f |
| R4d | **Rename an attachment**: ✎ next to the name for users who may edit the protocol; only `attachments.name` changes (extension fixed, characters cleaned; the file on disk keeps its path); found at once by `συνημμένο:`; recorded by X01 once it exists | UI | P2 | S | R1c |
| R4c | **Preview in the app**: 👁 opens a large modal with ‹ › over the protocol's files (inbox attachments too). PDF in the browser's viewer, images, txt/csv as escaped text; docx (docx-preview) and xlsx/ods (SheetJS) converted in the browser, sandboxed, approximate layout noted; other types → «Δεν υποστηρίζεται» + download. Same access checks as download | UI/SEC | P2 | M | R4a |
| R4e | **Stamp designer**: the stamp is a template, not a fixed image: optional emblem (high-resolution PNG), text lines (size, bold, spacing, alignment) and field lines with `{αριθμός}` `{ημερομηνία}` `{έτος}` `{υπηρεσία}` over a dotted line, colour, size in mm, position on the page (corner + offset, first/all pages). Editor in Ρυθμίσεις → «Σφραγίδα» with live preview; drawn at 600 dpi (sharp in print). Owner's stamp: rebuilt locally from `local-data/official stamp.jpg` (emblem from the public state emblem, vector → PNG) into `local-data/stamp/`, loaded with `php artisan stamp:import` by the owner only | UI/BE | P1 | M | R6c |
| R4f | **Stamp when viewing / printing, not on save**: new files are stored **unstamped**; preview / download / print give the stamped copy by default (cached, rebuilt when number, date or template change) with a «Με σφραγίδα» toggle (remembered per user) to get the original. Inbox registration the same. `attachments.stamp_in_file` (new column): files saved before R4f already carry the old stamp → shown as stored in both modes, with a note «η σφραγίδα είναι μέσα στο αρχείο» (never stamped twice). The form's «Χωρίς σφραγίδα» checkbox goes | BE/UI | P1 | M | R4c, R4e |
| R4g | **Old stamped files** (investigation): can the old stamp be removed from PDFs stamped by the watermark library (it adds one image per page over the imported page)? Report + tests on synthetic stamped files; only if safe, an owner-run command producing unstamped copies (originals kept) | BE | P3 | S | R4f |
| R4h | **Deleted protocols to the trash** (owner, 2026-11-24): «Διαγραφή» (administrators, as now) moves the protocol to the trash instead of deleting it: a snapshot (row + assignments as JSON, original number / year / date, deleted by / when) in a new `trashed_protocols` table; the `protocols` row goes, so **its number is free again** (unique number+year kept; deleting to re-register a number still works, Q-2); its attachments stay in the trash with it. Trash page: tab «Πρωτόκολλα» (number, subject, folder, deleted by / when, files), «Οριστική διαγραφή» (administrators); «Επαναφορά» (owner, 2026-11-24): **administrators any protocol; Συγγραφέας (and Αναθέτων, which has every Συγγραφέας right) only the protocols they registered themselves** (`protocols.user_id` kept in the snapshot); Αναγνώστης none; non-administrators see only the trashed protocols they may restore (`ProtocolPolicy::restore`). Restore: the **original number** if that number / year is still free, otherwise a **new number** (current year, taken atomically as on save, protocol date = today); attachments and assignments come back with it; the **notes** (Παρατηρήσεις) get «Επαναφορά από τον κάδο DD/MM/YYYY HH:MM (χρήστης) — αρχικός αρ. πρωτ. N/YYYY, ημ/νία …». The same retention days and daily clean-up as attachments. Not found by list / search / links (R3h: administrators see «Στον κάδο» with a link); folder merges (D07) also update trashed snapshots; an inbox e-mail registered as a trashed protocol says so. Protocols deleted before R4h are gone for good (their files stay in the attachments trash) | DATA/BE/UI | P1 | M | R4b |
| R5p | **Envelopes in the inbox**: each e-mail inside an envelope (air-mail border, sender + date as the address strip, gap between envelopes; replaces R5o's thin line, keeps «N από M»). 2–3 versions as screenshots, the owner chooses | UI | P3 | S | R5o |
| N05 | **Notepad per user**: tab on the right edge of every page, closed by default; side panel with the user's one note (`user_notes`, text): sections (headings, foldable), to-dos (`- [ ]`, ticked with a click in view mode), basic markdown (bold, italic, lists, links; HTML escaped, unsafe links blocked); small toolbar; autosave ~1 s after typing with «Αποθηκεύτηκε HH:MM»; a second tab with an older copy is warned, not silently overwritten; open/closed per browser. Private to the user (administrators too) | UI/BE | P2 | M | N04 |
| N06 | **Symfony advisories** (CI, 2026-11-26): composer audit failed on CVE-2026-133755 (mailer, STARTTLS), CVE-2026-133746 / 133754 (routing), CVE-2026-133743 (http-kernel); Symfony updated to 8.1.12 (lock only) | Security | P1 | S | N01 |
| N07 | **Notepad in one mode** (owner, 2026-12-05): no Προβολή / Επεξεργασία; the note is edited in its formatted form (contenteditable), as in Apple Notes; the toolbar keeps bold, italic, list, to-do, link and gains Τίτλος / Επικεφαλίδα / Υποεπικεφαλίδα (H1–H3, again = plain text); headings fold by an arrow, to-dos tick on a circle; pasted content as plain text; stored text unchanged (N05 markdown, typed marks escaped) | UI | P2 | S | N05 |
| N08 | **Notepad date / time; real up migrates** (owner, 2026-12-05): two toolbar buttons type today's date (`05/12/2026`) and the time (`14:05`), Europe/Athens; the owner's «buttons do nothing in Safari» was an old `public/build` after `git pull` + `real artisan migrate`: `./dev.sh real up` now migrates after building the frontend | UI / Dev | P2 | S | N07 |
| R6e | **Log viewer** (administrators, Διαχείριση): Livewire page like macOS Console: rows (time, coloured level, message), click → stack trace with highlighting; level filters, search with highlighted matches, pages by day (‹ date ›, calendar) and within a day, auto-refresh toggle. Reads big files from the end in chunks; only whitelisted files in `storage/logs` (no path traversal); output escaped. Needs `LOG_CHANNEL=daily` (+ days kept): in the deployment guide, not on the server now; an old single `laravel.log` is split by each line's date | UI/SEC | P2 | M | R6c |

### Batch 9.7 — owner's requests after Batch 9.6 (2026-11-25)

| ID | Task | Cat | Pri | Size | Depends |
|----|------|-----|-----|------|---------|
| R3j | **Narrow page width**: under *Στενό, στο κέντρο*, − / + (5 rem steps, 40–160 rem) and ↺ (back to the default); applied at once, the menu stays open; saved per user (`narrowWidth`) | UI | P2 | S | R3d |
| R4i | **Stamp for everyone, designer for administrators**: *Σφραγίδα αρχείων* only for Διαχειριστής; «Με σφραγίδα» (form's Συνημμένα, preview window) for every user whatever *Σφραγίδα στα συνημμένα*, which becomes the default choice for users who have not chosen | UI | P1 | S | R4f |
| R5q | **Inbox look per user**: *Εμφάνιση των e-mail* in the user menu (users with the inbox): Καμία (R5o's thin line «↓ N από M ↓»), air mail, paper, plain; applied at once; the setting `inboxEnvelope` only the default (with Καμία too) | UI | P2 | S | R5p |
| R2m | **List header**: title «Λίστα Πρωτοκόλλων» (+ whose / which); no «Νέο» (the top bar, always in view, has it); «Ανανέωση» → ↻ next to «Λίστα» in the top bar (list pages); a small ↑ back to the top at the bottom right. The top bar stays in view on every page (already so; now tested) | UI | P2 | S | R2l |
| R4j | **No preview for this type**: instead of a 👁 that opens «not supported», a grey 👁 that is not clickable (tooltip says why), left out of ‹ ›; previewed: PDF, pictures, txt / csv, docx / odt, xlsx / xls / ods | UI | P3 | S | R4c |
| R5r | **A refused Καταχώριση is seen**: the reason right above the buttons («Δεν καταχωρίστηκε.» + «Μετάβαση στο πεδίο»); the page scrolls to the first wrong field and focuses it; «Καταχωρίζεται…» and the spinners only after 0.5 s (a quick refusal does not look like a save) | UI | P1 | S | R5k |
| R5s | **A folder for every e-mail** (owner, 2026-11-25: an e-mail without ticked attachments was registered with no folder): `EmailRegistration::checkFolder` always; the inbox picker without «— Χωρίς φάκελο»; setting `alwaysShowFakelosInViewEmails` removed. The protocol form keeps «Χωρίς φάκελο» (on hold) | Logic | P1 | S | R5c |
| R4k | **Number and date always readable**: the stamp's lines with {αριθμός}, {ημερομηνία} or {έτος} on opaque white (the others stay transparent), so text or graphics under the stamp never hide them | UI | P1 | S | R4e |
| R5t | **Stamp after registering**: an e-mail's attachments have no number yet, so their preview has no «Με σφραγίδα»; once registered, the protocol's saved files are listed under the result with 👁 and the switch (preview / print stamped). The window shows the switch only for files that can be stamped | UI | P2 | S | R4f, R4i |
| R2n | **No folder = flagged** in the list: ⚠ «Χωρίς» in the Φάκελος column (on narrow screens next to the date) with what to do, the row tinted as R2f's dates | UI | P2 | S | R2f |
| R5u | **Inbox look only where it shows**: «Εμφάνιση των e-mail» in the user menu only on the inbox page (`@section('envelopeChoice')`) | UI | P3 | S | R5q |
| R6f | **Ρυθμίσεις regrouped as GitHub's settings** (owner, 2026-11-25: «the settings screen is becoming bloated»): a menu of 13 small sections under the headings Πρωτόκολλο, Αρχεία, E-mail, Συντήρηση; one section at a time (title, what it is for, its settings, its own Αποθήκευση); `?section=` / `?setting=` in the address. approved by the owner from the screenshots | UI | P2 | M | R6d |
| R6g | **Folders page**: Κωδικός and Πρωτ. sort the table (▲ / ▼, in the address); each folder's code (and its count) opens the top bar's search «φάκελος:…» with that folder's protocols | UI | P2 | S | R6b |
| R6h | **Fix (owner's report, 2026-11-25)**: editing folder «Φ12» (in 606 protocols) and saving said «the code is used and does not change»: the form tidied the code to «Φ.12» and the save took it for a rename. The stored code in another spelling now stays as stored and is not checked as a new code | Bug | P1 | S | R6b, D08 |
| R6i | **Automatic assignment to existing protocols** (owner, 2026-11-25: «does it apply to the 606 already in Φ12?» — no, only to protocols saved from then on): in the folder's form, «Εφαρμογή και στα υπάρχοντα πρωτόκολλα…» asks which (not completed / all / the year in use, each with how many change) and adds the saved rules, merged as on save; no e-mails; administrators only | Feature | P1 | S | R1d, R6b |
| R1l | **Form: a refused save is seen**: the first field marked wrong is scrolled into view and focused (it may be far above the floating Αποθήκευση), as the inbox (R5r) | UI | P1 | S | R1j |
| R1m | **ΑΔΑ-only attachment** (owner, 2026-11-25): the pill says ΑΔΑ (not ΑΡΧΕΙΟ), the code is the link (Διαύγεια) on the left; no «Μόνο ΑΔΑ», no ΑΔΑ badge on the right. Files with an ΑΔΑ unchanged | UI | P3 | S | R1c |
| R1n | **Fix (owner's report, 2026-11-25)**: a new protocol, Θέμα typed, Αποθήκευση → the browser's «leave page?» on the way to the saved protocol. R1k's guard was re-armed during the save by any other request without a redirect, and by any input event (also the page's own). Now only the save's own answer (or what the user types) re-arms it, and a redirect keeps it quiet | Bug | P1 | S | R1k |
| R4l | **Shorter trash notice** (owner, 2026-11-25): «Το πρωτόκολλο N/YYYY μεταφέρθηκε στον κάδο.» only, «κάδο» linking to Κάδος → Πρωτόκολλα. Notices may carry one link of this site (`link` => [text, path], put at «:link») | UI | P3 | S | R4h |
| R2o | **«Χωρίς φάκελο»** (owner, 2026-11-25): R2n's ⚠ in the Φάκελος column says «Χωρίς φάκελο» (was «Χωρίς»), on two lines if the column is narrow | UI | P3 | S | R2n |
| R2p | **ΑΔΑ in the list** (owner, 2026-11-25): as R1m in the form, an ΑΔΑ-only attachment in Συνημμένα is a pill «ΑΔΑ» and its code (the Διαύγεια link), always shown; files with an ΑΔΑ keep the small badge | UI | P3 | S | R1m |
| R6j | **Logs: Σήμερα** (owner, 2026-11-25): next to the day (the browser's own calendar has no Today), off while today is shown; the calendar's max is at least today | UI | P3 | S | R6e |
| R6k | **Log export** (owner, 2026-11-25): «Εξαγωγή» downloads the day's entries as shown (levels, search, every page), oldest first, in the log's own form. «Απόκρυψη προσωπικών στοιχείων» (owner's choice: on by default) masks e-mail addresses, a failed e-mail's fields and the values in database errors; off: the full text, with a warning | Feature | P2 | S | R6e |
| R2q | **Από / Προς tooltip on lines** (owner, 2026-11-25): one line per part (sender, Αρ. εισερχομένου, Ημ/νία) instead of « · »; line breaks in the text (no HTML), `white-space: pre-line` | UI | P3 | S | R2k |
| R2r | **The e-mail file in the list** (owner, 2026-11-25): the EML of a protocol from the inbox goes after the real attachments (unless it is the only file), shown as «12/11/2026 · 10:36:26» (its name on hover); Ρυθμίσεις → Συνημμένα «Το αρχείο του e-mail πρώτο στα συνημμένα της λίστας» (off) for everyone | UI | P2 | S | R2k |
| R6l | **Related numbers for existing protocols** (owner, 2026-11-26): under the setting saveCycleSxetiko (while on), «Εφαρμογή και στα υπάρχοντα πρωτόκολλα…» counts, asks, then gives every protocol named in another's Σχετικοί that one's number (back-links only, idempotent, ≤255, no e-mail, updated_at kept); administrators only. docs/RELATED-NUMBERS.md for administrators and developers | Feature | P2 | S | R6c |
| R3k | **No «Νέο» for readers** (owner, 2026-11-26): they cannot create, so the top bar, the search page and the old menu do not show it to them | UI | P2 | S | R3d |
| R3l | **User menu reorganised; preferences under ⚙** (owner, 2026-11-30): the menu as planned in a designer page: «Φάκελοι και αρχεία» (folders, checks, «Έντυπη Σφραγίδα», Εκκαθάριση, Κάδος for every role that has one), Διαχείριση (Ρυθμίσεις, Χρήστες, Backup, logs, history), «Πληροφορίες εφαρμογής…»; the user's own choices leave the menu for a ⚙ at the right end of each page's title row, only those the page can use (width: every page; home page: the list; e-mail look: the inbox, after «Ανανέωση»), each with a tooltip | UI | P2 | S | A09 |
| R1o | **Time left, readable** (owner, 2026-11-26): «για ακόμη 4 μέρες, 2 ώρες, 56 λεπτά» instead of «5936 λεπτά» (zero parts out, singulars, rounded up) | UI | P2 | S | R1b |
| R5v | **Inbox order per user** (owner, 2026-11-26): «11–20 από 55» no longer twice (only at the pager); the order next to it is a button with ↑ / ↓ that swaps it, kept per user (users.preferences inboxOrder; the setting emailFetchOrderDesc is the default) | UI | P2 | S | R5g |
| R2s | **Printed book for paper** (owner, 2026-11-26): /printed as a sheet on screen, A4 landscape with the institution, title and «Σελίδα N από M» at each page's foot, a dark group header, light column headings, thin lines, shaded rows, column widths, ✧ ✦ values on their own lines, a total; the attachments printout and the receipt share the layout | UI | P2 | S | R7 |
| R4m | **No old stamps** (owner, 2026-11-26): the production server never stamped, so the R4f migration's «stamp inside» marks were wrong (real copy: 0 PDFs with the old stamp of 5336 + 183 + 164 Word). The migration marks only with the old putStamp on; `stamp:old --none-stamped` clears every mark (files untouched); deployment list updated | Bug | P1 | S | R4g |
| R5w | **Back to the top in the inbox** (owner, 2026-11-26): the list's round ↑ (R2m) on the inbox page too, from a shared partial; room at the inbox's end so it covers nothing | UI | P2 | S | R2m |
| R5x | **A registered e-mail marked green** (owner, 2026-11-26): its envelope gets a green stripe down the left, in every look (in «Καμία» the card's left border), so it stands apart from the new ones; marked-read e-mails are not marked | UI | P2 | S | R5q |
| R5y | **Inbox: saved e-mail easy to find** (owner, 2026-11-27): one spinner (the notice «Καταχωρίζεται…»; the buttons only disabled); registered: the whole e-mail tinted green with a green border and one round its envelope (replaces R5x's stripe); moved to «Αναγνωσμένα»: the same in grey; once it shrinks the page scrolls to its top | UX | P2 | S | R5x |
| F10 | **apt fallback** (CI, 2026-11-26): half of security.ubuntu.com answered 404 for hours for a listed update (libtiff6), failing every other image build; if the install fails, the security suite is taken from the image's main archive (archive.ubuntu.com) and the install runs again | CI | P1 | S | F09 |
| R4n | **Stamp place per file** (owner, 2026-11-26): where the usual place hides something, ↖ ↑ ↗ in the preview window move the stamp of that file to the top left, centre or right, for every user who sees the protocol (attachments.stamp_place; the stored file unchanged, the stamped copy made again; Word header too) | Feature | P2 | S | R4f |
| R4o | **Stamp on pictures** (owner, 2026-11-26): JPG and PNG get the stamp drawn on a copy (GD), the picture taken as an A4 page (210 mm wide upright, 297 mm turned), a photo's EXIF orientation applied first; over 30 MP left as they are; ↖ ↑ ↗ work too | Feature | P2 | S | R4n |
| R4p | **Opaque stamp per file** (owner, 2026-11-27): next to ↖ ↑ ↗ in the preview, see-through (as it is: the number and date on white, R4k) or opaque (all of the stamp on white), kept for the file (`attachments.stamp_opaque`), for every user who sees the protocol; the stored file never changes | Feature | P2 | S | R4n |
| R4q | **E-mail files previewed; 👁 in the list** (owner, 2026-11-27): an .eml attachment is shown as an e-mail (Από, Προς, Κοιν., date, Θέμα, its files, then its HTML or text) in the sandboxed preview; the list's Συνημμένα has 👁 too (‹ › through that protocol's files), the column a little wider, Θέμα a little narrower | Feature | P2 | S | R4c |
| R2t | **List head fixed** (owner, 2026-11-27): the title, the gaps notice, the filters and the pager stay in place under the top bar while the list scrolls; the column titles stick right under them; a thin shadow while stuck; not on small or low screens | UX | P2 | S | R2e |
| R2u | **List: 👁 first, head blends in** (owner, 2026-11-27): a file's line is its type, 👁, its name (as in the form), then its size, dimmed; each filter has a tooltip saying what it shows (Δικά μου: registered by or assigned to; Καταχωρίσεις: registered by); the fixed head has the page's own background (it showed as a lighter band) | UX | P3 | S | R2t, R4q |
| R1q | **Form: buttons and keyboard** (owner, 2026-11-27): ◀ Προηγούμενο / Επόμενο ▶ in the middle of the title line; Αντιγραφή ως νέο, Απόδειξη, Διαγραφή stacked at the right of the number; «Σύνδεσμος» removed; TAB: Έτος → number → date → the first section's fields (layout buttons, section ▴, the folder list out of the TAB order); the cursor starts at the number or the date; a new file: «ΝΕΟ», its line tinted | UX | P2 | S | R1j |
| R2v | **Receipt for paper** (owner, 2026-11-27): /receipt restyled as the protocol book (R2s): the number and the date large in a box, the details filled in (Θέμα, Αρχή έκδοσης, Αρ./Ημ. εισερχομένου, Τόπος έκδοσης, Φάκελος), a place to sign and stamp | UX | P3 | S | R2s |
| R1p | **Keyword suggestions in the form** (owner, 2026-11-26): as in the inbox (R5d/R5e), + buttons under Λέξεις κλειδιά from the subject (after leaving Θέμα) and the names of the files added or saved; keywords in use first; a click adds it; only while the field can be changed | UI | P2 | S | R5d |

## Phase 5 — Finish

| ID | Task | Cat | Pri | Size | Depends |
|----|------|-----|-----|------|---------|
| A01 | Integrity check engine + "Έλεγχοι" page + list banner (absorbs A02 gap rule, adds last-30-days report) | AUTO | P2 | M | R2 |
| A03 | Rule: dates must not go backwards as numbers increase | AUTO | P2 | S | A01 |
| A04 | Rule: contains "εκκρεμότητα" (accent/case-insensitive) | AUTO | P3 | S | A01 |
| A05 | Rule: identical / partially identical protocols (subject, in_num, sender, attachment hash) without `sxetiko` | AUTO | P2 | M | A01, D03 |
| A06 | Rule: no attachment and none of `sxetiko` / "εκκρεμότητα" / "ΕΛΕΥΘΕΡΟ" / no folder. 👤 Owner (2026-11-18): a protocol without a folder is on hold or a placeholder until the actual content reaches the department: not an error here; A04 may list them as pending | AUTO | P2 | S | A01 |
| X01 | **Audit log — recording**: append-only `audit_log` table (user, action, entity, old→new values, IP, time); automatic capture of create/update/delete on protocols, attachments, assignments, users, folders, settings; logins / logouts / failed logins; attachment downloads; email registrations; retention setting | AUDIT | P3 | M | N02 |
| X02 | **Audit log — viewing**: admin page with filters (user, action, date, protocol), per-protocol "History" tab, CSV export; not editable from UI | AUDIT | P3 | M | X01 |
| X03 | **The protocol's history under «Τελευταία αλλαγή»** (owner, 2026-12-10): a click on the line opens a small popover below it with the protocol's entries, newest first, date/time, user, change; only Διαχειριστής and Υπεύθυνος Πρωτοκόλλου (enforced on the server; the manager sees only this protocol's entries, not the history page); capped, «Όλο το ιστορικό» for administrators | AUDIT | P2 | M | X02, S08 |
| X04 | **X03's window restyled** (owner, 2026-12-11: «not up to my standards»): closed by default, text the size of a tooltip, a small window that moves nothing and looks like a tooltip rather than a list; the owner chose from rendered options «B. light timeline» at 12px; no link (the «Ιστορικό» button beside it has the whole history) | AUDIT | P2 | S | X03 |
| Z01 | Remove legacy code: old layout, jQuery 1.9, Bootstrap 3, old plugins/controllers/views; Vue 2; D04 transitional cast `LegacyYmdDate` → `date`. **Split (owner, 2026-11-28):** Z01a unused files / routes / methods; Z01b the 4 sign-in pages rebuilt, then the old layout (Bootstrap 3, jQuery 3.1 + Vue 1 in `public/js/app.js`, plugins) removed; Z01c tests moved off the old form post (`POST /home`, `/getValues`), then those removed; Z01d real dates (receipt e-mails, factories first) | MOD | P2 | M | R1–R7 |
| Z02 | Auth hardening: rate limiting login/reset, secure cookies, security headers/CSP (🔎 S07) | SEC | P2 | S | Z01 |
| Z03 | Final security review of whole app + dependency audit; final evidence report | SEC | P1 | M | Z02 |
| P01 | **Deployment guide** ([docs/DEPLOYMENT.md](../DEPLOYMENT.md)): moving the production server from XAMPP to Docker Desktop on the same Windows 11 PC, with a rehearsal next to the old version, the data steps rehearsed by *Real data: load*, checks, the switch, backups and updates, the way back | DOC | P1 | S | V02 |
| Z04 | **End-user manual** (owner, 2026-11-26): written when everything else is done. **Details (owner, 2026-11-29):** for the office staff, plus an administrator's and a sysops manual; English first, Greek once final; wiki-like Markdown in one movable folder (`docs/manual/`); task-based quick guide | DOC | P2 | M | Z03 |
| V01 | **Versions report** (owner, 2026-11-26): table of the platform, frameworks, libraries and servers: the original (upstream / production) version, the current one, the newest available / supported; 🔴 end of life or serious open vulnerabilities, 🟠 outdated, 🟡 behind on patches. [`docs/reports/VERSIONS.md`](../reports/VERSIONS.md) | SEC | P2 | S | — |
| V02 | Update the versions report after the development (release versions) | SEC | P2 | S | Z03, V01 |
| Z17 | **Second security review** (owner, 2026-12-02: «multiple users logged in or trying to log in, files from the internet, potentially dangerous; none of the users' actions may break the system or leak data; is there a mechanism against scripts guessing credentials?»). Four independent reviewers (sign-in and deployment, files and e-mail, access between users, injection and overload), each finding checked in the code. Fixed in four PRs: **Z17a** sign-in and sessions (counters per user name and per address, reset tokens per account, other sessions ended, forgotten sessions not kept alive, `TRUSTED_PROXIES=*` refused, registration lock, e-mail links from APP_URL); **Z17b** files and e-mail; **Z17c** access between users, Excel formulas, search limits; **Z17d** server settings (PHP workers, timeouts, nginx) and the deployment guide for internet access | SEC | P1 | M | M2 |

## Phase 6 — Extensions (after the plan)

### Batch 11 — Προτεινόμενος φάκελος (owner, 2026-11-30)
A suggested folder under *Φάκελος* when registering: from the administrator's rules (if this then that, regular
expressions) or learned from earlier protocols (subject, attachment names, sender); a click selects it. Owner's
decisions: inbox **and** form; **one** suggestion; learning from the **last 360 days** by default, all years or a range
on request; **no scheduler**, learning only when an administrator asks; learning on each save a separate switch, **off**
by default; the user's choice counted only if it costs nothing. Guide:
[docs/FOLDER-SUGGESTIONS.md](../FOLDER-SUGGESTIONS.md).

| ID | Task | Cat | Pri | Size | Depends |
|----|------|-----|-----|------|---------|
| FS01 | Words of a protocol / e-mail, naive Bayes model, `folders:suggest-eval` (learns from the older, tests on the newest 25%; totals, percentages, timings only). 👤 Owner runs it on the real copy | BE | P2 | S | A10 |
| FS02 | Model stored as (word, folder, count) rows; `folders:learn`; settings Off / Rules / Rules + learning, minimum confidence (70), learning on each save (off); admin page, «Εκμάθηση τώρα» (360 days / all / from–to) in the request (owner, after FS01's measurement: no background process; no percentage shown to users) | BE/UI | P2 | M | FS01 |
| FS03 | One suggestion under *Φάκελος* (inbox and form) above a threshold, click selects, reasons in a tooltip; a counter row per day (shown / taken / other), acceptance on the admin page | UI | P2 | M | FS02 |
| FS04 | Rules page: conditions (subject / sender address / name / file name; contains / starts / equals / regex, checked, PCRE limits), all / any → folder; rules before learning; «Δοκιμή» on the last protocols | UI/BE | P2 | M | FS03 |
| R1r | (owner, 2026-12-01) **An e-mail file in the new form**: a `.eml` chosen or dropped in the new protocol form fills it in as the inbox does (subject, incoming fields, Παρατηρήσεις, the e-mail's date for Τόπος έκδοσης and the receipt); its attachments become new files; only empty fields; nothing saved until Αποθήκευση; the receipt to the sender only on a click. E-mails registered from any mail program | UI/BE | P2 | S | R1c, R5c |
| R1s | (owner, 2026-12-01, trying R1r on a Mac) **Safari headers, the e-mail note in view**: the form's `<legend>` headers (Γενικά, Διεκπεραίωση, Ανάθεση…) were drawn on the card's top border in Safari (flex fieldset ignores the legend's float): `fieldset.card` a block; after an `.eml` fills the form, the page scrolls to the note | UI | P2 | S | R1r |
| R1t | (owner, 2026-12-02) **The folder on save**: a new protocol saved without a folder is asked about first (a warning under *Φάκελος* next to the suggestion; *Καταχώριση χωρίς φάκελο* keeps it on hold), not when pending («εκκρεμότητα» in the subject) or a placeholder; with *Διεκπεραιώθηκε την* a folder is a must (form, writer, the *Διεκπεραιώθηκε* button), a note says why; the suggestion follows *Θέμα* as it is typed | UI | P2 | S | FS03 |
| R1u | (owner, 2026-12-02, after R1t) **The folder question by attachments; a subject always**: a new protocol is asked about its folder only when it has attachments (files or an ΑΔΑ), not because of «εκκρεμότητα» / «ΕΛΕΥΘΕΡΟ» in the subject; no new protocol is saved without *Θέμα*, whatever the settings (*Επιτρέπεται πρωτόκολλο χωρίς θέμα* now only for saved protocols) | UI | P2 | S | R1t |
| R1v | (owner, 2026-12-02, answering question 7 d–e) **ΑΔΑ counts; the setting goes**: an ΑΔΑ stays an attachment for the folder question; *Επιτρέπεται πρωτόκολλο χωρίς θέμα* (`allowEmptyProtocol`) is removed (row deleted by a migration); a protocol saved earlier without a subject gets one at its next save while the checks are on | UI | P2 | S | R1u |
| R1w | (owner, 2026-12-02, question 7 b–c: «the alternatives for both») **A folder for a new completion only**: «Διεκπεραιώθηκε την» needs a folder only when the date is entered or changed, and only for whoever can choose the folder; an old protocol completed without one saves as it is; the *Διεκπεραιώθηκε* button records the date also without a folder (the list flags ⚠) | UI | P2 | S | R1v |
| HD01 | (owner, 2026-12-02, «just for fun») **A seasonal touch on the envelopes**: at Christmas (1/12–15/1), Orthodox Easter (−15 days to Easter Monday) and in summer (1/6–30/8) the three envelope looks change one colour and get a small drawing (snowman, two eggs, a beach umbrella; on the paper envelope a reindeer whose red nose is the wax seal, or a cracked red egg); «Καμία» never changes. Each user turns it off under ⚙ until the next period; an administrator turns it off for everyone (*Εποχικός στολισμός…*, on by default). Guide: [INBOX.md](../INBOX.md) | UI | P3 | S | R5q, R3m |
| D12 | (owner, 2026-11-30) `./dev.sh real load` (task *Real data: load…*) also runs `stamp:import local-data/stamp` when the folder is there, after the glossary; a failure is a warning | DATA | P3 | S | D10 |

### Batch 14 — owner's requests after Batch 13 (2026-12-03)

| ID | Task | Cat | Pri | Size | Depends |
|----|------|-----|-----|------|---------|
| R6p | (owner, 2026-12-03) **Daily backup**: optional (off by default), every day at a chosen time (default 20:00, after the office closes; 12:00–23:30) a compressed archive (`.zip`) with a CSV of every field of the protocols registered, changed or deleted since the previous one, their attachments, and optionally the whole database; to a folder the administrator chooses (off the server: `OFFSITE_BACKUP_DIR` → `/mnt/offsite`), else the app's own; nothing lost between backups (later changes, days the server was off: made when it is on again, failed days: retried, then in the next good one); a list per day with figures next to the database copies on `/backups`; an e-mail to every administrator for each backup («ΣΦΑΛΜΑ» on errors, or errors only; each administrator may turn them off for themselves, on by default; the system operator's address by `BACKUP_NOTIFY_EMAILS`) and a banner on errors; a new section in Ρυθμίσεις; *Backup* renamed *Αντίγραφα ασφαλείας*; a `scheduler` container (owner's answers: changed and new protocols; a server folder; e-mail + banner; the container). Guide: [BACKUPS.md](../BACKUPS.md) | Feature | P2 | M | R6c |
| R6q | (owner, 2026-12-04) **Full backup**: everything needed to put the system back (the whole database, every file of `storage/app` but the backups and the disposable stamped copies) as a **restore point**; the files kept in a **shared file store** in the backup folder, each file once by its SHA-256 (a backup costs its database dump and the day's new files, not all the years again); a manifest per backup (app version, last migration, protocol years, every file with its hash, size and year); made by the `scheduler` container on request (*Πλήρες αντίγραφο τώρα*), never in the web request; *Έλεγχος* re-reads every file against the manifest; deleting a backup removes the files no other backup needs; e-mail and banner as R6p; **`.env` not included**, said on the page (owner); the database-only copies (R6c) and R6p's «include the database» option removed (the full backup replaces both); `ops.sh backup` leaves the store out of its archive. Guide: [BACKUPS.md](../BACKUPS.md) | Feature | P2 | L | R6p |
| R6r | (owner, 2026-12-04) **Scheduled full backups, tiered retention**: optional, at a chosen time; kept 7 daily, 4 weekly, 12 monthly, one a year for ever (the newest backup of each week / month / year; Z31: the earlier «Sunday's» / «the first of the month» was not the owner's wording, who gave only the counts, R6r.md) (owner's choice; numbers in Ρυθμίσεις); a backup is removed only when no tier needs it; an optional **year archive** (self-contained: one protocol year's files and the database at year end, for a disk kept off-site; also the unit AR01 imports) | Feature | P2 | M | R6q |
| P03 | (owner, 2026-12-04) **The data on a larger second drive**: the old version's `storage` is on a 2 TB HDD through a folder junction, which does not carry over (the new `storage` is inside Ubuntu's virtual disk). Owner's choice (option A of two): move Ubuntu's disk to the HDD with `wsl --manage … --move` (export/import on older WSL), the database (Docker's disk) stays on the SSD, backups on a third place; `./ops.sh status` names the folder of Ubuntu's disk and every drive's free space; `tools/windows/compact-wsl-disks.ps1` gives freed space back (a virtual disk only grows); «sparse» disks not used yet. Option B (a Windows folder shared into the containers, like the junction) documented as what not to do. Page: [data-on-another-drive.md](../manual/sysops/data-on-another-drive.md) | Ops | P2 | S | R6r |
| R6s | (owner, 2026-12-04) **Restore from the app** (only if safe for the data: it is, this way): an administrator picks a backup, confirms with the password; everything checked against the manifest first; the scheduler does it with the app closed: a safety backup of now, the database loaded, `migrate`, the files made to match the manifest from the store; put back automatically on a failure; a backup of a newer app version refused; the backup records survive the restore; `ops.sh` restores and checks the same format (the emergency path when the app does not start); the conversion for the old version stays in `ops.sh` only (owner) | Feature | P2 | L | R6q |
| R6u | (owner, 2026-12-04) **Optional encryption of the full backups** (off by default): for a backup folder others can reach (a NAS, a cloud-sync folder, a USB disk that may be lost). The database dump, each file of the shared store, the manifest and the year archive encrypted (off by default, owner: optional in any case; PHP's built-in sodium, one stream per file; the store's names are not the plain hashes, so they say nothing about the content); each file is still kept once. The key is **never on the backup disk**: in `.env` (`BACKUP_KEY`), shown once to be written down or printed, with a fingerprint on the page; without it the backups cannot be read, said plainly before turning it on. *Έλεγχος*, the restore (R6s) and `ops.sh` read it; backups made before it stay readable; a new key applies to new backups only. The key is 44 characters, printable or kept in a password manager such as Bitwarden. The daily backup's zip (R6p) is **not** encrypted: it stays readable on any PC (owner's answers, 2026-12-04) | Feature | P2 | M | R6q, R6s |
| R6v | (owner, 2026-12-04) **Monthly test restore**: a backup is only known to be good when it has been put back. Once a month (day and time in Ρυθμίσεις; and *Δοκιμαστική επαναφορά τώρα*) the scheduler loads the latest full backup into a **scratch database** (never the live one, never the live files), runs `migrate`, checks every file against the manifest from the store and compares the counts (protocols per year, attachments, users) with the manifest, then drops the scratch database. A row in the list (✓ / ✗, how long it took), e-mail and banner as R6p; the report of R6r shows the last good test. **When:** the first Sunday of the month, after the scheduled full backup (owner, 2026-12-04). The administrators are **told in advance** (on the backups page and in Ρυθμίσεις: the next date; an e-mail a few days before), because the server may be off at weekends; a missed test runs at the same time on the next day the server is on, as R6p catches up |  Feature | P2 | M | R6r, R6s |
| S08 | (owner, 2026-12-05) **Fifth role «Υπεύθυνος Πρωτοκόλλου»**: some writers need full control over protocols, new or existing, as an administrator has, without the administration. Chain Αναγνώστης < Συγγραφέας < Αναθέτων < **Υπεύθυνος Πρωτοκόλλου** < Διαχειριστής: everything an Αναθέτων does (assign, other users' lists), and in the form **exactly the administrator's powers**: every field, no edit time limit, the edit settings (`allowWriterUpdateProtocol`, the time limit) do not apply; number, year, date and delete **only with «Έλεγχοι καταχώρισης» off, as for the administrator** (a note at that setting says so). Sees every protocol (never limited), prints and exports. **Gaps** (*Κενά στην αρίθμηση*, «ΚΕΝΟ» rows): Διαχειριστής and Υπεύθυνος Πρωτοκόλλου only, **no longer Αναθέτων**, who cannot fill them (changes A11). **Trash:** restores anything, as the administrator; emptying for good stays administrator-only. No administration pages (Χρήστες, Ρυθμίσεις, Backup, Εκκαθάριση, Ιστορικό, Σφραγίδα, folder changes). Role added by a migration safe to re-run (restores, test restore), found by name; `legacy:export` writes it as Αναθέτων (the old code does not know it). One test runs every protocol action and page for all five roles. Owner actions: give the role on *Χρήστες* after the move; two-step sign-in advised for it; the rehearsal fills one gap as this role | Feature | P1 | M | S02, S07, A11 |

### Z29 — the flaky inbox browser tests (owner, 2026-12-09)
«make a task for the flaky inbox browser tests». On #339 (a docs-only change, head b97200b, run 48350921377) the
browser tests failed in chromium and passed on one re-run; the same code had passed on master (d5e8a67). Two tests, on
the first try and the retry:
- `e2e/tests/inbox-beside.spec.js:208` *Tab goes through a form in order, then to the pane only when asked (R5zb)*
  (`@firefox`, but run in chromium too): `locator.click: Test timeout of 60000ms exceeded`; the firefox run passed
  (11.7 s).
- `e2e/tests/security-headers.spec.js:10` *no page breaks the page rule (Z02)*: on `/inbox`, *Loading the stylesheet
  `/_debugbar/assets?type=css&mtime=…` violates … `style-src 'unsafe-inline'`*. Normally the debugbar's CSS is inline;
  that time it was a `<link>`, which the page rule blocks. The same message is in the R5zb test's browser log, so both
  may have one cause (the bar's stylesheet blocked, the bar not hidden by `.phpdebugbar { display: none }` and in the
  way of the click?).

| ID | Task | Cat | Pri | Size | Depends |
|----|------|-----|-----|------|---------|
| Z29 | Find why the debugbar sometimes emits its assets as links on `/inbox` (an AJAX/Livewire request? the first request after start-up? the app's log had `Table 'laravel.configs' doesn't exist` before `migrate`) and why the click hangs; reproduce (repeat the two specs, `--repeat-each`), fix the cause (e.g. the debugbar's inline assets always on, or off in the e2e stack, or the page rule allowing them in local only), then show both pass many times in a row. Never weaken, skip or add retries to the tests. | test | P2 | S | R5zb, Z02 |

### Batch 18 — finishing touches (owner, 2026-12-09)
«let's plan the last batch (?) - finishing touches. we're about done with the development of the project. please check if
there is any batch with pending tasks, make sure everything we wanted has been implemented, update all manuals, audit all
docs up to this point, save this point as a milestone and start a full codebase review for security issues, potential bugs
that we may have not caught. simulate typical workflows for all user roles and report back when done. lastly, you'll act
as a penetration tester and try to find vulnerabilities for the app, try to mitigate them and make a report.»
No batch had tasks left (Batch 17 closed by Z30; R4r, PC02, MC01–MC05 on hold by the owner).

| ID | Task | Cat | Pri | Size | Depends |
|----|------|-----|-----|------|---------|
| Z34 | **A typical day of every role** as browser tests (`e2e/tests/z34-<role>.spec.js`): the writer (new protocol with files, an e-mail registered, edit, copy, search, preview, receipt, notepad, trash), the reader (read-only pages, refusals), the assigner with a writer (assign → done), the Υπεύθυνος Πρωτοκόλλου (numbers, dates, delete and restore), the administrator (users, folders, settings, history, logs, backups); every bug they meet fixed with a test | test | P1 | M | Z30 |
| Z31 | **Everything asked for, checked against the code**: each backlog item, the decisions, the traceability table and OWNER-TODO's decisions, by independent reviewers, each gap verified; real gaps fixed, the rest recorded (questions, wording) | review | P1 | M | Z30 |
| Z32 | **The whole manual** (user, administrator, system operator) and DEPLOYMENT.md checked against the application, page by page; fixes reviewed against the code; the affected pictures retaken; links checked | docs | P1 | M | Z31, Z34 |
| Z33 | **Third security review and bug hunt** over the whole code (authentication, access per route and per Livewire action, files, e-mail, injection, backups and operations, business logic, configuration and front end), after Z03 and Z17; each finding tried to refute by independent reviewers; the confirmed ones fixed with tests | security | P1 | L | Z32 |
| Z35 | **Penetration test** of the running application with an account of every role: access control, files, injection / XSS, hostile e-mail, server and configuration, sign-in and sessions; each finding reproduced by a second tester; mitigations with tests; a report | security | P1 | L | Z33 |
| Z36 | Batch 18 closed: `BATCH-18.md`, the last docs audit, OWNER-TODO | docs | P2 | S | Z35 |

### Batch 19 — the manual in Greek and in the wiki (owner, 2026-12-10)

Owner, 2026-12-10: «let's start GR01, the Greek manual»; «concerning the multi-role user manual, we need it in greek and
we can also upload it to the repository's wiki»; «publish the wiki too, English and Greek».

| ID | Task | Area | Pri | Size | Deps |
|---|---|---|---|---|---|
| GR01 | The manual in Greek (`docs/manual/el/`, the same pages and pictures), with a glossary taken from the application's own words; both editions kept alike by a CI check | docs | P2 | L | Z32 |
| GR02 | The manual, both editions, as the repository's GitHub wiki, published after each merge | docs | P2 | M | GR01 |
| Z37 | Question 18 (owner, 2026-12-10: «no, readers may not move the stamp»): a reader may not choose a file's stamp place or opacity | security | P2 | S | Z35 |
| W04 | The manual built as web pages and committed (owner, 2026-12-10: «build the manual»), both editions, kept current by a test | docs | P2 | S | GR01, W02 |
| Z38 | Question 20 (owner, 2026-12-10: «add it», Z33 C28): an encrypted year archive no longer needs about twice the year's size free on the server; streamed with `maennchen/zipstream-php` (MIT) | security | P2 | M | Z33 |
| GR03 | ΑΡΙΑΔΝΗ's manual in Greek (its repository), with the same glossary; its wiki too, both editions (owner, 2026-12-10: «publish ΑΡΙΑΔΝΗ's wiki too, English and Greek») | docs | P3 | M | GR01, GR02 |

### The inbox when the mail server does not answer (owner, 2026-12-12): R5zj, R5zk, R5zl

Owner: «the mail server we (have to) use is responding slowly, or not at all, at least once a week for at least 2-3 hours
meaning that our work in protocol falls behind»; «could this mechanism be optional for the admin to enable/disable?»;
«yes, add them to the backlog, both switches off by default. include the relevant information, limitations and warnings to
the settings page so the admin understands what may happen when they enable this feature … we'll give it a go with 2 or 3
users soon and report back».

| ID | Task | Area | Pri | Size | Deps |
|---|---|---|---|---|---|
| R5zj | The whole inbox downloaded in the background, its pages opened without the mail server (setting `inboxPreload`, off) | inbox | P1 | M | R5zi |
| R5zk | Register first, move the e-mail later: registering and «Αναγνωσμένο» without the mail server (setting `inboxMoveLater`, off) | inbox | P1 | L | R5zj |
| R5zl | Optional: a receipt whose sending failed is tried again by itself (sch.gr's [sending limits](https://www.sch.gr/assist/odigies/ilektroniki-allilografia-e-mail/ilektroniki-allilografia-sto-psd/) kept) | inbox | P3 | M | R5zk |

Both settings: off = as before; turned on and off at any moment, each alone; what may happen is said on the settings page.
Four reviewers tried to break the design before any code was written; what they changed is part of it:

- **R5zj.** `inbox:sync` every minute in the scheduler (a mutex named after the database: the demo and the real copy share
  the cache folder): lists the folder every 2 minutes in the working hours, 15 outside them, 5 then 10 after a failure;
  downloads what is missing, newest first, one at a time, without marking it read. While it works, opening and changing
  pages and the badge never ask the server; a page says how many of its e-mails are not downloaded. «Ανανέωση» asks it.
  The downloaded e-mails stay out of new full backups, not through `EXCLUDED` (older backups would be refused).
- **R5zk.** A row in `inbox_moves`, unique per e-mail, written **in the protocol's own transaction**: a second
  registration rolls back whole, with no number used. The scheduler moves the pending ones, in the mailbox each was
  registered from; a renumbered or moved e-mail is looked for by Message-ID and content, and nothing is moved in doubt
  (an administrator sees it under the settings). A request killed between the protocol and its files is never moved by
  itself. A protocol deleted while its e-mail still waits gives the e-mail back to the inbox.
- **Tests:** two registrations at the same moment in two processes; the server down, hanging, or lost before, during and
  after a move; a process killed at each step; e-mails moved in the webmail; a renumbered folder; the settings turned off
  with moves pending; in the browser, a day with the mail server really frozen (`docker pause`, also in CI).

### The LAN names (owner, 2026-12-15): P20

Owner: «I like the idea to have thisseas.protokollo.local and ariadne.protokollo.local as the addresses for our apps»;
«go with Theseus and Ariadne»; «assume all our PCs run windows 10 or 11»; «our sch.gr can provide custom entries but
let's keep them out of this for now. I would like to be able to have the app working throughout our LAN even if our
internet connection is down»; HTTPS «could be outside of our scope for some sysops».

| ID | Task | Area | Pri | Size | Deps |
|---|---|---|---|---|---|
| P20 | The LAN names `theseus.protokollo.local` and `ariadne.protokollo.local`: the deployment guide and the sysops manual (English and Greek), a script for the PCs' `hosts` file | deployment | P2 | M | P01, AR05 |

- **Why these choices.** Windows 10/11 look a two-part `.local` name up like any other, so `.local` is fine on an
  all-Windows LAN. A name per application (not `protokollo.local/theseus`): Laravel runs at a site's root, and two
  applications under one name would share cookies and protections. ΑΡΙΑΔΝΗ keeps its port 8088: users reach it through
  ΘΗΣΕΑΣ's button, so no front server (no extra container, no `TRUSTED_PROXIES` to get right); one can be added later.
- **Without the internet.** The PCs ask the router for names, and the router passes on what it does not know to the
  internet (sch.gr): an entry there fails when the line is down. Each PC's `hosts` file
  (`C:\Windows\System32\drivers\etc\hosts`) answers without either. The server's IP address and its Windows name
  keep working as fall-backs.
- **What the task does.** A PowerShell script, run once as administrator on each PC (and the server), that adds or
  updates the two lines and can take them out again; the guide's steps: the server's fixed address first (outside the
  router's DHCP range, or a reservation), `APP_URL=http://theseus.protokollo.local`, `APP_EXTRA_HOSTS` = the IP address
  and the Windows name, *Διεύθυνση της ΑΡΙΑΔΝΗΣ* = `http://ariadne.protokollo.local:8088`,
  `ARIADNE_INTERNAL_URL=http://host.docker.internal:8088` (the containers do not read Windows' `hosts` file),
  ΑΡΙΑΔΝΗ's own allowed names, the firewall (80 and 8088, private network), a bookmark with `http://` (a typed name
  may be taken for a search), Firefox's DNS over HTTPS checked once. Nothing on today's production server before the
  move (working rule 9).
- **Not in it.** HTTPS (owner: optional, outside the scope), DNS entries at the router or sch.gr (later, if wanted).

### The drives' free space on the backups page (owner, 2026-12-16): P21

Owner: «would running a `df -h` suffice in the scheduler, save the relevant information somewhere and then the app could
periodically check the free space? especially since the backups and possibly the previous years … may take too much
space»; «add disk task but prioritize it to run inside wsl as a cron job (for the cases where the server runs linux
only)»; «my previous decision on 2026-12-04 was based on your suggestion that it was not possible to get a reliable free
space report from WSL»; «we'll also set this up on the rehearsal version on the prod server». This **revises the
2026-12-04 decision** (R6r: «let the admins be responsible for keeping up with the free space»): the application now shows
the drives' free space and warns.

| ID | Task | Area | Pri | Size | Deps |
|---|---|---|---|---|---|
| P21 | The drives' free space measured on the server by a cron job (`./ops.sh disk-report`), shown on *Αντίγραφα ασφαλείας* with warnings | ops + backups | P2 | M | P03, R6r |

- **Why on the server, not in the scheduler.** The `scheduler` container sees only its own filesystems, and the project
  folder inside it is on Ubuntu's virtual disk (`ext4.vhdx`), whose `df` shows its maximum size (1 TB), not a drive's real
  space. PHP's `disk_free_space()` in the app (`InboxSync`, `FullExports`, `YearPackages`) measures the same wrong thing on
  Windows. On the server itself, in Ubuntu, `df /mnt/c`, `df /mnt/d` give the Windows drives' real free space (`./ops.sh
  status` already prints them, P03).
- **What the task does.**
  - `./ops.sh disk-report` writes `storage/app/host-disks.json` (written to a temporary file, then renamed): when it was
    measured, `wsl` or `linux`, and per drive its size, free space and what is on it. **WSL:** every Windows drive
    (`/mnt/<letter>`), which one holds Ubuntu's disk (the code, attachments, in-app backups), Docker's disk (the database)
    where it can be found, and the drives of `OFFSITE_BACKUP_DIR` and `ARCHIVE_DIR`. **Linux:** the filesystems of the
    project folder, Docker's data root (the database), `OFFSITE_BACKUP_DIR` and `ARCHIVE_DIR`, each filesystem once.
  - `./ops.sh disk-report --install` adds one line to the user's crontab (every 30 minutes, marked with the folder's path,
    so the rehearsal's copy and the real one each have their own; run again it changes nothing); `--remove` takes it out.
    On WSL it checks that cron runs (systemd on in `/etc/wsl.conf`, `cron` active) and says what to do if not;
    `./ops.sh status` says whether the report is set up and how old it is.
  - **Ubuntu's cron is the way, on WSL and on a Linux-only server alike.** Windows' Task Scheduler is not needed with it
    (one or the other, never both); the manual gives it only as the fall-back for a WSL where cron cannot run
    (`wsl -d Ubuntu -- … ./ops.sh disk-report`).
  - **On *Αντίγραφα ασφαλείας*** (administrators): a *Ελεύθερος χώρος* card under the backups' size: each drive, free of
    size, what is on it, when it was measured. A **warning banner** for the administrators when a drive that holds the
    application's data is below its limit, and when the report is **older than 2 hours while the scheduler runs** (the
    cron job stopped).
  - **The limits (owner, 2026-12-16, question 23: «go with your suggestion»).** A warning below **20 %** free and a red one
    below **10 %** (settings in *Ρυθμίσεις → Αρχεία → Αντίγραφα ασφαλείας*). **Corrected for the application's size**
    (owner: «compensate this if needed for the cases that the app's data (DB and attachments) take up X GBs»): a
    percentage alone misleads on a small drive with a large database, or a huge drive. So a drive is also in warning when
    its free space is less than the room the application needs to keep working on it: on the drive of the database, twice
    the database (a restore from the page first makes a safety backup, then loads the dump); on the drive of the
    attachments, a month of their growth; on the backups' drive, three of the latest full backups' own cost (dump + new
    files). Red when it is less than half of that. The banner says which rule it is (the percentage or the room needed).
  - **A forecast, as an estimate (owner: «give a prediction (also based on the recent automatic backups size) as to how
    much time the admin has until they are out of space … they should not rely solely on this prediction»).** Per drive:
    the growth per day over the last 30 days, worked out two ways, and the shorter time shown: (a) the drive's own free
    space, from one report a day kept in the database (counts everything, also other programs and the retention's
    deletions); (b) the application's own growth: the database, the attachments and the recent automatic backups' cost
    (the daily backups and the full backups' manifests; the tiers' deletions taken off). Shown as «περίπου N ημέρες» /
    «περίπου N μήνες», with the words **«Εκτίμηση από τον ρυθμό των τελευταίων εβδομάδων: μην βασίζεστε μόνο σε αυτήν»**;
    under 7 days of figures, or no growth, no number («Δεν υπάρχουν ακόμη αρκετά στοιχεία» / «Δεν αυξάνεται»). A warning
    banner when the estimate is under 30 days, worded as an estimate. Tests: steady growth, a jump (an imported year), a
    retention deletion, too few days, a stale report. No file yet: a line for the administrators naming the system operator's
    command, no banner.
  - The app's own free-space checks (`InboxSync`, `FullExports`) use the report's figure for their drive when it is fresh,
    `disk_free_space()` otherwise, as now.
  - Docs: BACKUPS.md, the sysops manual (data-on-another-drive, daily-operation, the install page) and the administrator's
    backups page, English and Greek; DEPLOYMENT.md (set it up at the move). Tests: `tests/shell/ops-sh.test.sh` (fake
    `df`, `crontab`, WSL and Linux), PHPUnit (reading the file, a broken or old file, the limits, the banner), the browser
    (the card and the banner, screenshots).
- **The rehearsal (owner, 2026-12-16).** After the merge the owner runs `./ops.sh disk-report --install` in the 8090
  rehearsal's folder on the server: an owner-approved exception to working rule 9 for the rehearsal only (one crontab line
  of the rehearsal's user, nothing of the old version touched); `--remove` takes it out. At the move the real folder gets
  its own line (DEPLOYMENT.md).
- **Not in it.** E-mails about free space (the banner, as for the backups), cleaning up by itself, charts over time.

### Batch 23 — the e-mail screen (owner, 2026-12-22): R5zs, R5zt, R5zu, R7j, R5zv, R5zw, HD02

The requests of 2026-12-22, in seven tasks, one PR each, in this order; then Z60, the docs audit.

| ID | Task | Area | Pri | Size | Deps |
|---|---|---|---|---|---|
| R5zs | «N από M» on the form and on the pane at the same height | inbox | P3 | S | R5ze, R5zq |
| R5zt | *Σχετικοί αριθμοί* in each form; *Επιπλέον πεδία Εισερχόμενων*; *Διατήρηση* moved; both folds remembered | inbox | P2 | M | R5zr, R1zb |
| R5zu | *Περίληψη* takes the e-mail's first 1,000 characters, long lists of recipients shortened | inbox | P2 | M | D01, R5zt |
| R7j | The print pages: how much of a summary, and how many protocols, are printed | print | P2 | M | R5zu |
| R5zv | The inbox's list on the left: more of the subject, the attachment's name | inbox | P2 | S | R5zs |
| R5zw | The three panes' widths changed by dragging, saved per user | inbox | P2 | M | R5zt, R5zv |
| HD02 | The holiday touch on every pane of the inbox and on the home screen | inbox, list | P3 | S | HD01, R5zw |
| R5zx | The date control on one line on every page (added after the batch, owner) | all pages | P3 | S | R5zw |
| R1zd | The files of a protocol: one steady line each; no N+1 pop-up on opening a protocol (added after the batch, owner) | form, inbox | P2 | S | R5zx |
| X05 | A protocol number typed without its year is the current year's, everywhere (added after the batch, owner) | history, search, bin | P2 | S | X02 |

- **R5zs.** The form's pill (`.inbox-pane-flag`) is held at the top bar + .5rem + .4rem; the pane's (`.inbox-pane-n`) is
  centred in a header that starts at the top bar + .75rem: by the CSS about 9px lower, as in the owner's screenshot. Both
  get their place from one shared value. Browser test: the two centres within 1px while the form's pill is held, on the
  full and the narrow page, waiting and registered. At the very top of the page the form's pill still sits in its card.
- **R5zt.**
  - *Σχετικοί αριθμοί*: the protocol form's tag box moved to a shared partial (`12` → `12/<year in use>`, green / orange /
    grey ΑΡΙΑΔΝΗ, subject on hover, ↗). `EmailInbox::addTag / editTag / removeTag` take `sxetiko` too; `sxetiko` joins
    `FIELDS`, the saved input, `EmailRegistration::defaults()` and `lostEntries()`. The links are looked up in one query
    for the page, not one per e-mail. `saveCycleSxetiko` applies by itself (`ProtocolWriter::afterSave()`).
  - *Επιπλέον πεδία Εισερχόμενων*, at the end of the green section, after *Περίληψη*: *Σχετικοί*, *Παραλήπτης*, *Τόπος
    έκδοσης*, in that order.
  - *Διατήρηση* goes into *Ανάθεση και απόδειξη παραλαβής*, under *Διεκπεραίωση έως*; for a user who may not assign (no
    such field) it stays in the same section, beside *Απόδειξη παραλαβής σε*.
  - **Found while planning:** *Ανάθεση και απόδειξη παραλαβής* is a plain `<details>`: it opens for one e-mail and
    nothing is remembered. So both folds get the wanted behaviour, as R5zr's switch: preferences `inboxExtra` and
    `inboxAssign` (closed by default), every form at once, saved with the account. A field with an error opens its fold
    in that form only and does not change the preference; a closed fold with something typed in it says so.
- **R5zu.**
  - Today: the first **250** characters (`EmailRegistration::defaults()`), not 255. The new limit for the
    text taken from an e-mail is **1,000** characters, a longer one ending in «…». The field itself still takes 16,000
    (`Protocol::LONG_TEXT_MAX`) for whoever types or pastes more; the whole e-mail is kept with the protocol as its file.
  - An e-mail with **HTML only** offers an empty *Περίληψη* (only the text part is read): its HTML is turned into text.
  - The same for an .eml dropped in the new protocol's form (R1r), which uses the same defaults.
  - The text goes into the page once per e-mail: check the page's size and memory with a full page of long e-mails (R3p).
  - **Long lists of recipients shortened; the forwarding headers stay** (owner, 2026-12-22: «trim down just the part of a long
    list of recipients … rather than the whole header. the header usually contains useful information that can help prove
    when that email was forwarded and from whom»; replaces the same day's «filter out the forwarding headers»). Before
    the text is cut at 1,000:
    - only *Προς / To*, *Κοιν. / Cc* (and *Bcc*) lines inside a forwarded message's header block, with their folded lines, at
      every level, `>` marks included: more than **two** recipients → the first two and «… και άλλοι N»;
    - *Από*, *Ημερομηνία / Στάλθηκε*, *Θέμα*, the separator lines and everything people wrote stay as they are;
    - a block is recognised by its separator or by several header lines in a row; a lone «Προς: …» in a letter is not
      touched, and when unsure nothing is shortened. A comma inside a quoted name does not split it;
    - only the summary offered in the form: the e-mail shown, and its stored file, keep every recipient;
    - tests with invented e-mails: Gmail, Outlook and Thunderbird, Greek and English, one and several levels, two and forty
      recipients, and letters with such words that must stay untouched.
  - Excel, the daily CSV and the year packages show what is stored. The list's detailed view: a few lines, the rest on
    opening the protocol.
- **R7j.** On *Εκτύπωση* (`/print`) and the attachments' print, a choice next to the range: *Περίληψη: έως 250 / έως 500 /
  ολόκληρη*. It starts at **500** each time and is not saved, neither for the office nor per user (owner, 2026-12-22: «the user could
  change this setting on demand just before hitting print»). It goes with the print's address, so a link without it prints
  500. Both summaries (incoming, outgoing), typed or from an e-mail; a cut one ends in «…». Excel ignores it. «Ολόκληρη»
  is Claude's addition. This settles **question 24** (its earlier answers, a fixed 1,000 and an office-wide setting, are replaced).
  - **How many protocols** (owner, 2026-12-22: «offer a setting in that screen to let the user choose the limit … default to
    5000»): a field *Έως πόσα πρωτόκολλα*, for the printout and for Excel, from `PRINT_MAX_ROWS` (5000) each time, not saved.
    In the address too, checked on the server: never above a ceiling, so that one request cannot use up PHP's 256 MB or
    nginx's 180 seconds. The ceiling is **measured** first with synthetic protocols with long summaries, for each of the three
    outputs (Excel is the heavy one); if it is low for Excel, Excel gets its own.
  - The notice says «όριο στις Ρυθμίσεις», where the limit has not been since R6m (`.env`): it will point to the field.
- **R5zv** (owner, 2026-12-22, from pictures: option Γ, «add both today»). Each row of `#inbox-sidebar`: the number alone (the total
  is in the list's header and in «N από M» of the form and the pane), the sender and the date on one line; the subject over
  the full width, up to two lines, its leading «Fwd: / Re: / ΠΡΘ: / ΑΠ:» shown as one small ↪ / ↩ (with a text for screen
  readers; only here, the subject itself is unchanged); the first attachment's name and «+N». The whole sender, subject and
  attachment names in a tooltip. The done badges (✓ number, αναγνωσμένο, R5zm's amber) keep their place and room. The list is
  20rem wide where the page has room, 16rem otherwise. The chosen row's date is dark on blue now: readable contrast.
  Attachment names must come from what the list already loads, with no extra request per e-mail to the mail server; a
  background-synced inbox (R5zj) too.
- **R5zw** (owner, 2026-12-22: «would it be possible for the panes widths to be re-sizable», «their choice should be
  persisted/saved per user»). Two borders in the three-pane view (list | form | e-mail), one in the view without the list:
  dragging, ← → on the keyboard (`role="separator"`), double click = the original width.
  - Saved per user on release, in `UserPreferences` (new key, checked on the server), as **shares of the page's width**, so they
    fit another screen; drawn by the server at once (no jump on load), kept through Livewire's updates and page changes. The way
    back under ⚙ too. If saving fails, the message says so.
  - A least width for each pane, applied again when the window gets smaller; below the widths where the panes exist nothing
    changes and the saved shares wait.
  - The page has tens of thousands of elements: while dragging only a guide line moves, the panes change once on release;
    dragging works over a PDF / HTML frame (pointer capture, frames ignore the pointer meanwhile).
  - The form's fields must follow the form's **own** width: today R3p's thresholds count a fixed 16rem list. No container on
    `.inbox-main` as a whole (INBOX.md: the browser tests ran short of memory); find a cheaper way and measure it.
  - The docked file preview (`preview.js`) follows the pane; `keep` / `adjust` in `inbox.js` keep the e-mail being read in place.
    Specs in Chromium and, if available, Firefox.
- **HD02** (owner, 2026-12-22: «apply the seasonal decorations in all the panes in the email screen as well as the home
  screen? keep it subtle of course»). HD01's touch, today only on the envelopes, also on: the list on the left (a thin line in
  the season's colours along its top), the form's and the e-mail pane's bars (the same line, one small drawing), and the home
  screen, taken as **the list of protocols** (the page after login): the same line and one small drawing at its title.
  - Existing drawings and colours; nothing moves, nothing covers a text or takes a click, no layout shift, not in print,
    hidden from screen readers; readable in the dark theme.
  - The same switches: `inboxSeasonal` for everyone, ⚙ per user until the next period, now also in the list's ⚙; their texts
    say what they cover. «Καμία» in the inbox stays without any decoration there.
  - Evidence for the three seasons with a fixed date.

### Batch 24 — nothing forgotten, nothing lost (owner, 2026-12-22): S09, A15, R2zb, R2zc

From Claude's recommendations of 2026-12-22. Four tasks, one PR each, in this order; then Z62, the docs audit. S09 and A15
come first because they also help before the move. Milestone M4 is the point to come back to.

| ID | Task | Area | Pri | Size | Deps |
|---|---|---|---|---|---|
| S09 | *Τελευταία κίνηση* kept for good; unused accounts marked | users | P2 | S | R6a, X01 |
| A15 | *Έλεγχοι*: files missing or changed on the disk | checks, files | P1 | M | D03, A06, Z47 |
| R2zb | Overdue and due assignments: filters, count, search | list, search | P1 | M | R2u, R3i |
| R2zc | A morning e-mail with one's own assignments due | mail | P3 | M | R2zb, Z26 |

- **S09.** Today the column reads the open sessions, so it goes blank when the session is gone, and an account unused for
  months looks like one that signed out yesterday.
  - A new column on `users` keeps the time, written at most once every few minutes by what already notes the activity
    (`TouchUserActivity`) and at each sign-in. Filled in once, by the migration, from the sign-ins in *Ιστορικό ενεργειών*.
    A user with none shows *ποτέ*.
  - An **active** account without activity for more than 90 days gets a quiet mark, and the page a filter for them.
    Nothing is deactivated by itself. Without any record the mark says «no sign-in recorded», not «unused»: right after
    the move everybody is so.
  - Not an entry in the history at each change; administrators only, as the page. The way back to the old version
    (`legacy:export`) copies it along, as every added column of `users`. The manual's *Who is online* changes.
- **A15.** *Χωρίς συνημμένο* finds protocols without an attachment's row; nothing tells of a row whose file is no longer on
  the disk or is no longer the same.
  - A scheduled job outside the working hours, in line with the others (`ScheduledJobs`): each night whether **every**
    file is there with its size; the whole content (SHA-256, stored since D03) for a part of them, so that all are read
    within about a month. How many a night is measured on the demo. It only reads: no file and no fingerprint is changed.
  - The result is stored; *Έλεγχοι* shows it at once in a part of its own, for all years and not only the page's range:
    protocol, file, *λείπει* or *άλλαξε*, since when, and when the last look was.
  - **Missing from before is apart.** The office's data came with files already missing. A file with no stored fingerprint
    was never seen by the new version: these are counted in one folded line, so a new loss is not lost among them.
  - If very many go missing at once, the disk or folder is not available: one message says so, no list of thousands.
  - Left out: files in the trash, *ΑΔΑ* rows (no file), detached years. The stamp *μέσα στο αρχείο* and every other way the
    application itself changes a file must store the new fingerprint: checked first, else they would all show as changed.
  - The message says what to do: the file is in the full backups. Who sees what: as the rest of *Έλεγχοι*.
- **R2zb.** *Έως* is a coloured badge and a sort; there is no way to ask for «what is late».
  - Two more filters after *προς Διεκπεραίωση*: *Εκπρόθεσμα* (deadline before today) and *Λήγουν* (today and the next 7
    days), only assignments for handling not yet done. With *Όλοι οι χρήστες* or a colleague for those who may choose
    them today; the limited users' rule stays.
  - A number on each filter for oneself, only when there is something; red for *Εκπρόθεσμα*. The list opens after sign-in,
    so this is the reminder on the home screen. One count query, measured on many protocols, with an index if needed.
  - In the search: `έως:` as the other dates (`έως:εβδομάδα`, a day, a range), a date field in the advanced search, and the
    words in the box's suggestions. ΑΡΙΑΔΝΗ's count must not break on a field it does not know: left out of what is sent.
  - The badge's colours stay as they are. On the phone the filters must still fit on their line.
- **R2zc.** *On hold: «Start without the e-mail» (owner, 2026-12-22); the filters first.* One e-mail per user, on working days at a set time (the working days of *Ωράριο λειτουργίας*), with their own
  overdue and due assignments: number, subject, deadline, link. Nobody with nothing gets one.
  - *Ρυθμίσεις → Ειδοποιήσεις*, **off by default**, with the time; each user can stop their own under ⚙.
  - Never twice the same day, also after a restart; not sent late in the day if the server was off in the morning. Inactive
    users and users without an e-mail are left out; a refused e-mail goes to the log, no repeated tries.
  - The subject goes into the e-mail, as in the assignment's e-mail today. The rehearsal copies must not send: the same
    protection as the other scheduled e-mails, checked first.
  - **Question 26** (OWNER-TODO): whether it is wanted, and whether anyone else is told. Without an answer it is built off
    and tells only the person assigned.
- **Not in it.** Search inside PDFs (a measurement first), restricted folders, automatic accessibility checks, HTTPS: each its own
  decision, after the move.

### Batches 26–28 — contacts and forwarding (owner, 2026-12-22): FR01–FR10
Owner: «Plan it your way», after the summary and suggestions of 2026-12-22, and «make this contacts and forwarding
mechanism optional inside the app. The admin should decide whether they will enable it app-wide». **Batch 26 done 2026-12-23** ([BATCH-26.md](../reports/BATCH-26.md)), started
(owner: «since what we're building will be optional I don't see a reason to wait»). The background and the decisions of 2026-12-10/12 are under «Later» below;
where the two differ, this section holds.

**The owner's answers (2026-12-22)**
- **The office's flow.** An e-mail arrives at the central account; an *Υπεύθυνος Πρωτοκόλλου* forwards it to a person, some
  people or a department, or to some or all school units. Department staff have accounts but do not use the application
  daily: the forwarded e-mail is how they first hear of it. Those called to act on a protocol may write an outgoing
  document and add it to that protocol.
- **Volume.** 50–100 e-mails in the working hours and 5–10 after them (handled the next day); up to 200 on a busy day. The
  mail server may be very slow at busy times.
- **A copy in the mailbox's sent folder:** yes.
- **Replies** may go to the office or the original sender; the owner sees this as mostly about receipts. Chosen here: **the
  office**, so that an answer arrives in *Εισερχόμενα* and can be registered. The original sender stays visible in the text.
- **The protocol's number** is not essential to the schools. It stays before the subject when there is one (it costs nothing
  and helps when a school calls or answers); *Προώθηση* without a protocol remains possible.

**Added the same day by the owner**
- «learning from past forwards would be very useful»: planned now (FR10), no longer «only if needed».
- «most of the emails are going to be forwarded to specific groups or recipients rather than one recipient so having an easy
  way to select groups is important».
- «for us is is very important to be able to include the designated naming in our searches so we can easily find protocols
  that derived from that school unit»: the schools' names (FR03) come first, on their own (below).

**Optional, app-wide.** One setting, *Επαφές και προώθηση email*, **off by default**, which only an administrator changes, with
three values: off, contacts only (nothing is sent), contacts and forwarding. The schools' names (FR03) do not depend on it.
Off: no menu entry, button, field or suggestion, and the routes and Livewire actions refuse too (not only hidden). Turning
it off keeps the contacts and the record of past forwards; the forwards still waiting are shown first and the administrator
chooses to let them go or cancel them. Every task below has a test with the setting off.

**The schools' designated names (FR03): on its own, not part of forwarding** (owner, 2026-12-22: «a simple sender/contact
alias(es) would suffice … we do not need aliases or stored contacts for every sender of course, just for the school units under
our supervision. this would not influence the forwarding of emails»)
- **A short list of the supervised school units**, kept by administrators: the designated name, its e-mail address(es) and its
  aliases, as its e-mails write it (`1o DHMOTIKO SCHOLEIO AGIOU` for *1ο Δημοτικό Σχολείο Αγίου Νικολάου*). Pasted or
  imported from CSV once. Every other sender stays exactly as today. No setting: an empty list changes nothing.
- **A new e-mail from a listed school** (by its address, else by an alias of one school only): *Αρχή έκδοσης* is prefilled with
  the designated name and the address (`Name <address>`, as `MailContent::sender` writes it), and the name the e-mail came with is
  shown beside it. The user can change it, as today. The same for an .eml dropped in the protocol form.
- **Protocols already registered** are not rewritten: a search for the designated name also finds those whose *Αρχή έκδοσης* has
  one of the school's addresses or aliases, in the search box, `από:` and the advanced search (the *Λίστα* has no text search),
  and the results show the designated name under the sender. **Done: FR03, [SENDER-NAMES.md](../SENDER-NAMES.md).** One registered from the inbox has the address there unless the user took it out.
- **An alias that fits two schools** (a name cut short) is never decided by itself: the page says so when it is typed.
- To check: the folder suggestions learn from *Αρχή έκδοσης* (`Features::of`), and `DuplicateRule` compares it: both must
  take the old and the designated name of a school as the same sender.
- The contacts of FR02, when they come, take the schools from this list, so nothing is typed twice.

**Choosing groups (FR08).** One field for groups and contacts: typing finds both, without accents and by other names. The
user's most used and latest groups are one click away under it. A chosen group shows how many it has and opens to take
out someone for this e-mail only; several groups together count each address once. A choice can be saved as a new group.

**Learning (FR10).** From the first forward (FR08) the application records what was forwarded to whom, so it can learn from
then on; the sent folder's older forwards may give it a start (first the measurement on the owner's copy, totals only). It
offers groups first, as the suggested folder does (FS01–FS04); the user ticks them and nothing is sent by itself. The
administrator's rules come before what was learned.

**How it is built**
- **Nobody waits for the mail server.** A forward is written to an outbox in the database and the scheduler sends it
  (`QUEUE_CONNECTION` stays `sync`), as `ReceiptRetries` does. Its rules are kept: a permit outside the database, claimed
  rows, and **at most once by itself**: a forward that may have gone out is never sent again without a person («check»).
  This settles the open point of 2026-12-12 (whether a queue is needed): it is, because of the slow server, not the size.
- **Its own copy of the e-mail**, kept until it is sent: `saveEmailAs` may store only an HTML page with the protocol, and an
  e-mail forwarded without a protocol is stored nowhere.
- **A new message from the office's account** with the original text and attachments and a short header (from, date, subject),
  not the original sender's address as *From*: mail servers would take that for a forgery.
- **Bcc in batches**, so the attachments go to the server once per batch and not once per recipient. Symfony's transport
  stops at the first address the server refuses, before the text is given: that address is set aside, shown, and the batch
  goes to the others. Without this, one wrong address would stop a whole group.
- **Limits.** `docs/reports/R5zl.md` records sch.gr's: 1,600 recipients an hour from Greece, 2,000 a day to other providers.
  At 100 recipients, 16 forwards reach the hourly one. The outbox counts recipients, not messages, stays below the limits,
  leaves room for receipts and sends small forwards before large ones. At most 100 recipients a message, 30 MB
  ([FR01](../reports/FR01.md), with the values the outbox starts with).
- **Against mistakes.** Before sending: the groups by name and the total («σε 63 παραλήπτες»), duplicates counted once. Then
  *Αναίρεση* for at least 30 seconds, and until the scheduler takes it. The same e-mail already forwarded: when, by whom
  and to whom, before a second one.
- **Rights.** Forwarding: *Υπεύθυνος Πρωτοκόλλου* and administrators, from the server side in every action. (Decided
  2026-12-12 for large groups; the flow above is theirs too. Other roles only if the owner asks.)
- **Department staff who are users.** A contact may be linked to a user. After choosing such recipients with *Καταχώριση και
  προώθηση*, the form offers *Διεκπεραίωση* or *Ενημέρωση* for them in the same step, never by itself; the e-mail then has
  the protocol's link.
- **The sent copy** is put in the sent folder in the background, after the send. It is looked for by Message-ID first, so a
  lost answer gives no second copy; a failure here never sends the e-mail again.
- **The record**: whom, when and by whom, on the protocol and in *Ιστορικό ενεργειών*. *Εξερχόμενο* is never filled.
- **Failures** that come back later (a full mailbox) arrive as e-mails in *Εισερχόμενα*, as today.

| ID | Task | Batch | Size | Depends |
|----|------|-------|------|---------|
| FR03 | **Senders' aliases** (first the supervised schools): the list of senders with their designated name, addresses and aliases; *Αρχή έκδοσης* prefilled with the designated name; searches by it find the old protocols too. Independent of forwarding | 26 | M | — |
| FR01 | **What sch.gr accepts**: from its own documentation, and a test with the owner's test mailbox and addresses only: the most recipients and size per message, whether it keeps a sent copy itself, the sent folder's name | 26 | S | — |
| FR02 | **The setting and the directory**: contacts (correct name, addresses, nicknames, kind, school code, linked user) and groups; an administrator's page; import from CSV and Thunderbird's address books with a preview; export for the Thunderbirds. Sends nothing | 26 | L | FR03 |
| FR04 | **The outbox**: rows, batches, limits, *Αναίρεση*, refused addresses, «check», the sent copy; a list of what waits and what failed. Tested with a silent, a slow and a refusing server | 26 | L | FR01, FR02 |
| FR08 | **Forwarding from the inbox**: *Καταχώριση και προώθηση* / *Προώθηση* (+ *Αναγνωσμένο*) / *Καταχώριση*; the recipients field with groups first (most used, search, part of a group), the confirmation, *Διεκπεραίωση* / *Ενημέρωση* for linked users; forwarding an e-mail already registered, from its protocol | 26 | L | FR04 |
| FR07 | **Security review, tests per role and with the setting off, manual (both editions), `docs/FORWARDING.md`**: before anyone turns it on | 26 | M | FR08 |
| FR05 | **Rules**: sender, subject or file name → groups and contacts offered, never sent by themselves; shown / taken / changed counted | 27 | M | FR03, FR07 |
| FR10a | **The report on past forwards** (owner, 2026-12-23): a script the owner runs offline on Thunderbird's folders, totals only ([FORWARD-LEARNING.md](../FORWARD-LEARNING.md)) | 27 | M | — |
| FR10b | **The report compares** the people and the groups offered with simply the most used ones (after the owner's first run) | 27 | S | FR10a |
| FR10 | **Learning from past forwards**: first the measurement on the owner's copy (totals only), then recipients offered from the sender's contact and groups, the subject and the files' names, after the rules | 27 | L | FR05 |
| FR06 | **Outgoing documents to a group**, from the protocol's form, through the same outbox | 27 | M | FR07 |
| FR09 | **Later, only if needed** (on hold): LDAP, if exporting to the Thunderbirds is not enough | 28 | L | FR02 |

**When.** Now, before the move (owner, 2026-12-23), off until an administrator turns it on. The recommendation had been to wait: the switch-over should have as few new things as
possible; forwarding is the first feature that e-mails many people outside the office, which cannot be taken back; and
the way back to the old version does not carry the contacts. FR03 is separate, small and sends
nothing: it can be built before the move. FR02 sends nothing either.

### Later — not in the current development cycle
Recorded for future consideration; `status = "on-hold"` in the tracker, so it stays out of the plan's totals and
batches until the owner schedules it.

**R4r — Word / Excel preview as a PDF** (owner, 2026-12-03, answering question 5). The preview is used to decide
**whether to print** a file, so what counts is real pages: page count, page breaks, orientation, headers and footers
(and the stamp in its true place in the Word header). Today's R4c preview (PhpWord / PhpSpreadsheet → HTML) has none of
that for Word; spreadsheets are acceptable. Recommendation:

- **A separate converter service**, called on demand: its own container in the same `docker compose`, on an internal
  network only (no internet, so linked pictures and links fetch nothing), memory / CPU / time limits, macros off. The
  app sends the stored file over HTTP and gets a PDF back, caches it (key: file hash + stamp settings, like
  `StampedCopy`) and shows it in the existing PDF viewer; printing from it gives exactly what was shown. Behind a
  small interface (`convert(file) → pdf`), so the engine can be changed without touching the app. Office parsers have
  a long history of security holes: a crafted file reaching the converter stays inside it.
- **Engine: Gotenberg first** (a ready HTTP service around LibreOffice and Chromium; simplest, smallest), with fonts
  of the same metrics as Office's (Carlito, Caladea, Liberation, DejaVu; Microsoft's own fonts cannot be shipped).
  Compare it with **OnlyOffice's converter** (AGPL community edition, often closer on MS files, heavier, ~2–3 GB) on a
  dozen synthetic documents, judged by page count and page breaks; keep the one that gets them right more often.
- **Fallback**: on an error or time-out, today's HTML preview, so the preview never gets worse.
- **Scope**: docx / odt (and then old .doc, .rtf for free); xlsx / ods may stay HTML or become PDF (wide sheets split
  by their print settings): decide on the comparison. Same access checks and size limit as now.
- **Rejected**: PhpWord → PDF (same poor layout as its HTML); rendering in the browser (docx-preview / SheetJS:
  approximate, needs scripts on untrusted files inside the sandbox); Microsoft 365 / Google viewers (the documents
  would leave the server); commercial converters (Aspose, Apryse …: licence cost); Collabora / OnlyOffice as editors
  (too heavy for a preview).
- **Costs**: one more container to run and update (1–3 GB), 1–5 s on the first view of a file, a CI job with the
  converter, tests by page count and text (`pdftotext`) on synthetic files, e2e screenshots; the deployment guide
  (the new service at the migration only, nothing on today's server), FILES.md, the manual's attachments page.
- No free converter matches what Word prints 100%: on a long document the page count may now and then differ by one.

**PC01 / PC02 — compressing the PDF attachments** (owner, 2026-12-07: «most of our attachments … are scanned PDF
files … some senders use subpar quality settings and create really large PDF files … how easy would it be to
automatically compress PDF files that are not digitally signed … during hours when the server is idle?»; then «let's
start with a report command you run on the real copy and decide what to do later»). Discussed with the owner:

- **Never a signed file**: rewriting a PDF breaks its signature and timestamp (they cover the file's exact bytes); also
  left alone: encrypted, forms, embedded files, PDF/A, our own stamp (the stamp is an incremental update for this
  reason). **PC01** (done) measures how many there are and what the rest would save: `attachments:pdf-report`.
- **The stored `.eml`** of a protocol registered from the inbox keeps every attachment again (base64, ×1.37): compressing
  only the PDF frees at most ~40% for those; touching the `.eml` changes the evidence of what was received.
- **Changing a received document at all** is a break with «stored as it came». If done: conservative settings (images
  above ~200–250 dpi brought down, high JPEG quality, colour kept), kept only when ≥ 25% and ≥ 1 MB smaller, checked
  (opens, same pages and page sizes) before an atomic replace, the original kept for 30–90 days
  (`compress-originals/`, as `stamp-originals/`) with a way back, an audit entry with both sizes.
- **When**: nightly by the `scheduler` container (not on save: a 60 MB scan takes tens of seconds and a PHP worker), in
  batches with a time budget, never with a full backup. `size` / `sha256` re-measured by the model, stamped copies follow
  by their key; the daily backup should not count it as a change.
- **Tool**: Ghostscript (`pdfwrite`, explicit downsampling; AGPL, used as a separate program; ~50 MB in the image);
  qpdf / pdfcpu are lossless only (little gain on scans); OCRmyPDF (Ghostscript + Tesseract, Greek) would add searchable
  text too — a larger feature, noted.
- **Backups**: the full backups' store keeps the old file until the tiers let it go (months); year archives keep it.
- **Owner's decisions before PC02**: may received files be changed, how long the originals stay; the `.eml` untouched?;
  a small loss of image quality acceptable or lossless only; OCR later? Nothing installed on the production server
  before the move (owner, 2026-11-16): PC02 would ship with the new version.
- **Owner's answer (2026-12-07, after running PC01 on the real copy): not needed now.** The saving was small next to
  the risk of changing received documents, and most of it was in e-mailed PDFs whose stored `.eml` keeps the original
  anyway. The larger duplicate is the stored `.eml` itself (it holds the ticked attachments again, base64, ×1.37).
  Removing them from the `.eml` was discussed and left aside: the `.eml` is the proof of what arrived (its DKIM
  signature covers the attachments; unticked attachments exist only there), and the preview, the backups, ΑΡΙΑΔΝΗ's
  packages and a `.eml` dropped on *Νέο* all read whole e-mails; the `.html` setting (`saveEmailAs`) already stores
  e-mails without attachments for whoever wants that. **If space ever gets tight**, in this order: (1) extend the
  report, read only: how much of the `.eml` space is attachments also stored as files, and what packing would save;
  (2) pack the stored `.eml` losslessly (gzip, byte for byte the same when read; it wins back mostly the base64
  overhead), unpacked wherever the application reads it; (3) only then think of removing attachments from old e-mails.

| ID | Task | Cat | Pri | Size | Depends |
|----|------|-----|-----|------|---------|
| PC01 | **PDF size report** (owner, 2026-12-07): `attachments:pdf-report`, read only, totals only: PDFs left alone (signed, encrypted, forms, embedded files, PDF/A, unreadable), kinds of pictures, a sample re-encoded with GD at `--dpi` / `--quality`, the rest projected; saving for files worth it, inside stored `.eml`, per year; run by the owner on the real copy | Tool | P3 | M | — |
| PC02 | **Compress the PDF attachments** (on hold: not needed now, owner 2026-12-07 after PC01's numbers): nightly, never signed files, originals kept for a while, as above | Feature | P3 | M | PC01 |
| R4r | **Word / Excel preview as a PDF** (owner, 2026-12-03; later, not this cycle): a separate converter service on an internal network (Gotenberg first, OnlyOffice compared), PDF cached and shown in the PDF viewer, HTML preview as the fallback; recommendation above | Feature | P3 | M | R4c |

**MC01–MC05 — An MCP server: asking an AI assistant about what is stored in the application** (owner, 2026-12-09:
«would it be feasible to setup an MCP server that controls this app and is able to answer questions pertaining to the
content stored within the app? e.g. show me changes that user X did last week … and show me a list of the PDFs he
handled»; then «write up the MCP server plan in the backlog but flag it for future implementation»). **On hold, for
the future.** Z28's assistant answers from the documents; this one would answer from the data, through the
application's own rules.

- **The first decision is the owner's, before any code: where the data goes.** An assistant on a cloud model sends
  what the tools return (subjects, names, senders, e-mail text, file names) to the model's provider. That runs
  against this repository's hard rule that real data never reaches Claude, and it is a data-protection question for
  a public office (the data protection officer's opinion first). The options: (a) accept it, after that opinion;
  (b) tools that return only counts, numbers and dates, never subjects, names or text; (c) a model that runs on the
  office's own hardware. Nothing below starts before this is answered.
- **Option (c), a model on the office's own hardware** (owner, 2026-12-09: «what kind of LLM that I can download could
  handle something like this?»; also deferred, nothing bought or installed now). The model does not connect to the
  MCP server itself: a client program on an office PC runs it, talks to the server and gives the chat window (for
  example LM Studio, which speaks MCP, or Open WebUI on Ollama with an MCP adapter), all offline, so nothing leaves the
  office. The tools do the work (search, filters, access); the model only reads a Greek question, picks the tool,
  fills its fields (a user, «last week» as two dates) and answers in Greek: reliable **tool calling** and **Greek**
  matter more than size.
  - **Hardware**, on a separate office PC, not the protocol server (a model keeps the graphics card or processor busy):
    a card with 16 GB runs a ~14–20B model, compressed (examples as of mid-2026: gpt-oss-20b, Qwen3-14B); 24 GB or a
    Mac with 32 GB+ a ~24–32B one (Qwen3-30B-A3B, Mistral Small, Gemma 3 27B); 80 GB+ the large open models
    (gpt-oss-120b), close to the cloud. An office PC without a graphics card runs a ~8B model, a minute or more per
    answer and less reliable with tools: for a trial only. The names will be out of date by then: choose among the
    current ones.
  - **Greek**: Qwen, Gemma and Mistral read and write it reasonably; the Greek-tuned models of ILSP (Meltemi, Krikri)
    are better at Greek but weaker at tools: tried, not assumed.
  - **Chosen by a test**, as Z28's for the documents assistant: about 20 real questions in Greek, each with the tool and
    fields it should give, run against two or three candidates; the one that picks the right tool most often wins.
  - **Fewer, plainer tools** (clear names, dates in one format, small results) help a small model more than a larger one.
- **Not a database connection.** A generic MySQL MCP server would skip the access rules, show the trash and the
  detached years as if they were current, and answer from raw column names. The tools sit on the application's own
  code instead: `ProtocolSearch` / `SearchCriteria` for search, `ProtocolPolicy` and `Roles::writes()` /
  `assigns()` / `managesProtocols()` for who may see what, `AuditEntry` for the history, `Attachment` and
  `ProtocolAssignment` for files and assignments.
- **Who is asking.** Each user signs in with their own token (made on their ⚙ page, revocable, with an expiry), and
  every tool answers as that user: a writer gets what the writer's screens show, the history only for administrators
  (as `/history` today). No shared service account.
- **Read-only first** (MC02), the tools mirroring screens that exist:
  - `search_protocols` (the search box's words, a year, dates, a folder);
  - `get_protocol` (one protocol, as its page shows it);
  - `user_activity` (user, from, to, kind of action: the history's filters, administrators only);
  - `files` (a protocol's files, or the files a user registered, was assigned or downloaded in a period: «handled» is
    defined in MC01 with the owner);
  - `my_assignments` and `checks` (the missing numbers and the other checks, for who sees them today).
  Results capped (as the search and the CSV export are), dates in Greek time, links to the protocol's page.
- **Recorded.** Every call is an entry in *Ιστορικό ενεργειών* (who, which tool, the question's parameters), so an
  administrator sees what was asked through the assistant as they see the rest.
- **The office network only** (question 7, 2026-12-03): the MCP endpoint is a route of the application behind nginx,
  not a new open port; the assistant's client runs on an office PC.
- **Writing later, maybe never** (MC05): «register this e-mail», «assign to …» only after the read tools have been
  used for a while, each with a confirmation on screen and through `ProtocolWriter`, the only write path.
- **Library**: an MCP server package for PHP / Laravel, chosen when the work starts (Laravel's own, if there is one
  then, or the official PHP SDK); behind a thin layer so it can be changed.
- **Costs**: a token table and its page, a route with its own rate limit, tests per tool and per role (a writer never
  sees what the writer's screens do not show; a detached year answered as on the list), the security review of the
  new way in, the manual (a user page for the token, an administrator page for what is recorded, a sysops line), the
  guide USERS-AND-ACCESS.md.

| ID | Task | Cat | Pri | Size | Depends |
|----|------|-----|-----|------|---------|
| MC01 | **The owner's decisions** (on hold): where the data may go (cloud with the DPO's opinion / counts only / a local model: hardware, candidates and the test as above); what «handled» means for a file; which roles may use it | Decision | P3 | S | — |
| MC02 | **Read-only MCP server** (on hold): the route behind nginx, a PHP MCP library behind a thin layer, the tools above on `ProtocolSearch` / `ProtocolPolicy` / `AuditEntry`, results capped | Feature | P3 | M | MC01 |
| MC03 | **Per-user tokens** (on hold): made and revoked under ⚙, an expiry, administrators see and revoke any; the tools answer as that user | Feature | P3 | S | MC02 |
| MC04 | **Every call in the history, tests per role, security review, manual and guide** (on hold) | Feature | P3 | M | MC02, MC03 |
| MC05 | **Writing tools** (on hold, maybe never): register / assign with a confirmation, through `ProtocolWriter` | Feature | P4 | M | MC04 |

**FR01–FR07 — Forwarding an e-mail to the right people, with suggested recipients and a directory of contacts**
(owner, 2026-12-10: «with the same logic that the suggested folders feature learns from previous user actions, do the
same with suggesting groups of contacts that an email will be forwarded to … we shall not implement it in this
development cycle»). **Background only since 2026-12-22**: the plan, its order and the tasks are in «Batches 26–28» above, and
where this text differs (LDAP, the queue, what each FR number is), that section holds.

**Decided by the owner (2026-12-12)**, when it was still on hold:
- **At most about 100 recipients** for one e-mail (the worst case). The design is sized for that, not for thousands:
  Bcc split into a few messages within the mail server's limit on recipients per message (a setting); whether a
  queue is needed at that size is decided in FR04.
- **Only *Υπεύθυνος Πρωτοκόλλου* and administrators** (`Roles::managesProtocols()`) may send to large groups. Which
  groups count as large (a mark an administrator sets on the group, or a size) is decided in FR02/FR04.
- **Personal data: no further opinion needed.** The organisation already handles its staff's e-mail; everyone has an
  organisational address or chose to use a personal one, so keeping a teacher's full name and e-mail address in the
  directory is acceptable under the GDPR (owner's assessment).
- **LDAP is optional.** The directory always lives in the application (it works with no LDAP). LDAP is an option an
  administrator turns on: an organisation may already have an LDAP server, or the office may install its own,
  because **every Thunderbird installation needs the same contacts**: every school unit and groups that contain
  them, e.g. *primary schools of section A*, *all primary schools under our supervision*, *kindergartens of city B*,
  *the organisation's own staff*. One directory for both the application and the Thunderbirds ends the separate
  copy on every PC.
- **What is forwarded** (owner, 2026-12-12): the e-mail as it came, with the protocol's number and date put before
  its subject: `Αίτηση άδειας εκπαιδευτικού` → `10040/12-12-2026 Αίτηση άδειας εκπαιδευτικού` (*Προώθηση* alone, with
  no protocol, keeps the subject as it is).
- **Forwarding never fills *Εξερχόμενο*** (owner, 2026-12-12): those fields are for an outgoing document a user writes
  as an answer and fills in themselves; some protocols are only informational and never get them; this has nothing to
  do with whether the protocol is *Διεκπεραιωμένο*. The forward is recorded in the history and on the protocol only.
- **Thunderbird and groups** (owner, 2026-12-12): the latest Thunderbird, on Windows 11 (most PCs), a few Windows 10
  and one Fedora Linux. Typing a group's name may either fill in every member's address or give one entry that
  expands when sent: both are fine. The test with a test LDAP of invented schools and groups is done by the owner on
  one PC when FR01 starts. **If Thunderbird cannot use LDAP groups**, it reads only the individual contacts from the
  LDAP and e-mails to groups are sent from the application (FR04): accepted.
- **No distribution lists on the mail server.** sch.gr runs and maintains the mail server; its own mailing lists are
  organised by sch.gr's criteria (sch.gr/1343) and do not cover the office's needs, so the office does not use them
  and keeps its own groups, each school unit or staff member in specific groups. E-mails also go to individuals
  directly, not always to groups. So the groups live in the application (and its LDAP), never as lists on the mail
  server.

- **How the office works today** (owner): almost every e-mail in the inbox gets a protocol number, and many must also
  reach people or schools that are to be informed or act on it (what *Διεκπεραίωση* is for). This is done in a
  **separate e-mail client**: browse, pick, forward to contacts or groups, and only afterwards register the protocol,
  because registering first takes time. Who receives it depends on **who sent it and what it is about**:
  - from the Ministry of Education → **all school units**;
  - from a school, on a given subject (schools rarely word their subjects the same way) → **a department** of the
    office;
  - outgoing from a department of the office → **a group of schools or teachers**.
- **What the application would offer**, on each e-mail in *Εισερχόμενα*, three ways, chosen by the user:
  1. *Καταχώριση και προώθηση*: register it and forward it, the protocol number and date before the forwarded
     subject (owner, 2026-12-12: `Αίτηση άδειας εκπαιδευτικού` → `10040/12-12-2026 Αίτηση άδειας εκπαιδευτικού`);
  2. *Προώθηση*: forward it only and move it out as *Αναγνωσμένο*, no protocol;
  3. *Καταχώριση*: register only, as today.
  The recipients field under the form is filled with a **suggestion** (groups first, then single contacts), which the
  user ticks, removes from or adds to; nothing is sent without the user's click.
- **The suggestion learns as the folder suggestion does** ([FOLDER-SUGGESTIONS.md](../FOLDER-SUGGESTIONS.md), FS01–FS04):
  - the administrator's **rules** first («sender's address ends in `@minedu.gov.gr` → *Όλες οι σχολικές μονάδες*»,
    «subject contains … → *Τμήμα …*»), the same conditions and checks as FS04 but with a list of recipients as the
    result;
  - then what was **learned**: features as FS01's (the subject's words, the attachments' names, the sender) plus the
    sender's **contact and its groups** (a school, a ministry, a department), so «any primary school» can be learned
    and not one rule per school; the result is a set of groups / contacts, each above a minimum confidence, no
    percentage shown (FS01's measurement: the model is over-confident);
  - **learned from what users do in the application**: each forward stored as (protocol or e-mail, recipients), as
    FS03 counts shown / taken / changed;
  - **before the application has any forwards of its own**, the past can only come from the mailbox's **sent folder**,
    where today's forwards from the other client are (`Fwd:` / `ΠΡΘ:` subjects, their recipients, matched to protocols
    by subject, date and `References` / `In-Reply-To`). FR01's report measures whether that is good enough to start
    from; the owner runs it on the real copy, as FS01 (real data never reaches Claude, totals only in the
    repository).
- **A directory of recipients, with the office's own names** (FR02, FR03). Contacts (a school, a department, a
  teacher, an authority) and **groups** of them (all school units, primary / secondary, a group of teachers, a
  department's list), each with:
  - the **correct name**, the office's pattern, e.g. *1ο Δημοτικό Σχολείο Αγίου Νικολάου*, and its address(es);
  - **labels / nicknames** (aliases): how the contact names itself in its e-mails, e.g. `1o DHMOTIKO SCHOLEIO AG.
    NIKOLAOU`, short names users type («1ο ΔΣ Αγ. Νικολάου»); a school's code (κωδικός σχολικής μονάδας) where known;
  - a kind (school unit, department, person, authority) and the groups it belongs to.
  **Recognised by the address, not the name**: the sender's address picks the contact (the display name is whatever
  the sender typed and is never trusted alone); the inbox then shows and the form fills *Αρχή έκδοσης*
  (`in_arxi_ekdosis`) with the **correct name**, so protocols are found later under one name. An unknown sender
  offers «Προσθήκη ως …» with the nearest contacts, compared after removing accents, case, dots and Greeklish
  (`DHMOTIKO` → `ΔΗΜΟΤΙΚΟ`, `1o` → `1ο`, `AG.` → `ΑΓΙΟΥ`), the way `Suggestions` already offers earlier values.
  Old protocols are not renamed by themselves: a report first of how many would change; rewriting them is the
  owner's decision (FR03).
- **Where the directory comes from** (owner, 2026-12-12: the application always, LDAP optional):
  - **kept in the application**, always available: an administrator's page, import from CSV and from Thunderbird's
    address books (LDIF / CSV export, its mailing lists becoming groups), which needs no server and no credentials;
  - **an LDAP server, optional** (off by default, a library such as LdapRecord (MIT) behind a thin layer,
    credentials in `.env`): either an LDAP the organisation **already has** (the school network's directory, if the
    office has read access), read only and synchronised when an administrator asks, its entries not edited in the
    application but labels and groups of the office's own added on top; or an LDAP **of the office's own**, there so
    that every Thunderbird reads the same contacts and groups. With the office's own LDAP **the application writes its
    contacts and groups to it** (owner, 2026-12-12): they are edited in one place, on the application's page, and
    every Thunderbird reads them. FR01 still tests how
    Thunderbird shows an LDAP group (`groupOfNames`) when composing, since the groups are the point.
- **Sending**: through `OutgoingMail` (the one way out, as the receipt), from the office's account; the e-mail forwarded
  as it came, the number and date before its subject (owner, 2026-12-12); **groups in Bcc**, so
  schools do not see each other's addresses; sent in batches within the mail server's limits, with a queue so the
  page does not wait for 300 recipients; each forward recorded in *Ιστορικό ενεργειών* and on the protocol (whom, when;
  never in *Εξερχόμενο*'s fields, owner 2026-12-12), failures shown with *Ξανά*. The protocol is
  registered **before** the send (the number exists to put in the subject); a failed send never undoes it.
- **Outgoing from a department** (FR06): the same recipients field on a new protocol's form (an outgoing document
  sent to a group of schools or teachers), suggested from the user, the folder and the subject.
- **Who may send to whom**: forwarding to a large group (all school units) only *Υπεύθυνος Πρωτοκόλλου* and
  administrators (owner, 2026-12-12); a rate limit per user; the security review covers the application becoming a
  way to mass-mail.
- **Costs and risks**: the largest feature since the inbox: a directory with its page and import, possibly an LDAP
  connection (credentials in `.env`, the office network only), a model and rules page like FS02–FS04, a sending queue
  if needed (at most about 100 recipients, owner 2026-12-12), bounces (a report of addresses that failed), the mail
  server's sending limits and the office domain's SPF / DKIM; teachers' names and addresses in the directory (no
  further opinion needed, owner 2026-12-12); tests per role and with Mailpit / GreenMail for hundreds of recipients; the manual (a
  user page, an administrator page for the directory and rules, a sysops line for LDAP) and a feature guide.

The tasks FR01–FR10: the table in «Batches 26–28» above.

**AR00–AR04 — Old years detached into ΑΡΙΑΔΝΗ, a separate read-only archive** (owner, 2026-12-04 for later;
designed with the owner 2026-12-07; all done in Batch 16). After some years a protocol year is no longer used day to day but must stay
searchable, viewable and printable **for ever** (years are never destroyed). An administrator detaches such years from
ΘΗΣΕΑΣ; they are kept as **year packages** on an archive drive and read through **ΑΡΙΑΔΝΗ** (Ariadne: her thread
leads through the labyrinth), a separate, completely independent read-only application in its own **public**
repository, `ariadne`. Why (owner): old years can no longer be changed by accident, a lifetime archive that does not
depend on one application, and the attachments, which take too much space, go to a separate drive. Volume (owner,
2026-12-07): about 12,000 protocols, 60,000 files and **72 GB a year**, so about 360 GB for five live years and
1.4 TB for twenty archived ones.

- **The year package is the contract, not the code.** ΘΗΣΕΑΣ is the only code that knows its own tables: it writes
  the packages. ΑΡΙΑΔΝΗ only reads them and never sees ΘΗΣΕΑΣ's schema, so it keeps working after ΘΗΣΕΑΣ is replaced.
  The format is versioned (`format: 1`) and documented, with a sample package of invented data that both repositories
  test against (AR00).
- **Readable with no application at all.** If ΑΡΙΑΔΝΗ does not work, users still search, open and print: the package
  is a **plain folder** (not a zip: browsed directly, and no second copy of 72 GB needed to build it) holding
  - for people: `index.html`, a search over the register fields that runs in the browser from the disk itself (no
    server; about 12,000 records, a few MB), one page per protocol with links to its files, the year's register as a
    printable pages month by month (*Βιβλίο πρωτοκόλλου <year>*; AR00: no PDF in format 1 — the application has no PDF writer, and the browser prints the pages or saves them as PDF), a `README` in Greek;
  - data: `year.sqlite` (SQLite: one of the formats archives recommend for the long term; a full-text index of the
    register fields), `register.csv`, `files/<year>-<month>/<number>/…` (month folders: 60,000 files in one folder
    are very slow in Windows Explorer);
  - proof: `manifest.json` (format, year, counts, every file's size and SHA-256), `SHA256SUMS`.
  It holds that year's protocols, assignments, related numbers, history and trash entries, with the users' and
  folders' names written in (no lookups needed).
- **Read-only by the disk.** ΑΡΙΑΔΝΗ mounts the archive folder read-only and never writes into a package; its own
  small database (settings, a cache of the search) is disposable and rebuilt from the packages. No database server and
  no import: each year is one `year.sqlite`, so the archive is always rebuildable from the packages alone. (This
  replaces the earlier idea of a MySQL warehouse with a SELECT-only user; «MySQL only» stays the rule for ΘΗΣΕΑΣ.)
- **No sign-in** in ΑΡΙΑΔΝΗ (owner, 2026-12-07): every user may read the archive. **No encryption** from the
  applications: guarding the archive folder is the administrator's job, at the file-system level (owner).
- **Independent installation.** Usually on the same server, but not necessarily (owner): its own Docker set-up and
  operator script; the archive path local, another drive or a network share. The two applications never call each
  other.
- **Detaching, in two steps, started and confirmed by an administrator, never automatic.**
  1. *Lock and hide*, only when: a full backup that passed its check, made within the last **24 hours** (owner, 2026-12-07); the year's package written
     to the archive folder and checked there by ΘΗΣΕΑΣ re-reading every file against the manifest and comparing the
     counts with the database; the administrator's confirmation that ΑΡΙΑΔΝΗ shows the year and that the archive has a
     second copy, with the password. The year disappears from ΘΗΣΕΑΣ's lists and can no longer change; nothing is
     deleted yet, and it can be brought back with one click.
  2. *Remove*, at least **1 day** later (owner, 2026-12-07), with a second confirmation: the package checked again,
     then the year's rows and files removed from ΘΗΣΕΑΣ. **One way**: a removed year never comes back into ΘΗΣΕΑΣ
     (owner).
  Every step recorded in the history, the administrators told by e-mail.
- **The page** (owner, 2026-12-07): its own page, *Διαχείριση → Παλαιά έτη (ΑΡΙΑΔΝΗ)*, administrators only, not a
  section of *Αντίγραφα ασφαλείας* (detaching removes data; a backup does not). One row per closed year: protocols,
  files, size, its state (*Στην εφαρμογή* → *Πακέτο ✓* → *Κλειδωμένο* → *Αποσπάστηκε ✓*) and only the next allowed
  action (*Δημιουργία πακέτου*, *Κλείδωμα & απόκρυψη…*, *Επαναφορά* while locked, *Οριστική αφαίρεση…* after the
  waiting day, *Άνοιγμα στην ΑΡΙΑΔΝΗ*); the years that cannot be detached said as such. *Αντίγραφα ασφαλείας* links to
  it and carries the note on the detached years.
- **Which years.** The administrator picks the year; ΘΗΣΕΑΣ **refuses the current year and the three before it**
  (owner, 2026-12-07: «refusal for YEAR-3 and on»), so in 2026 the newest year that can be detached is 2022.
- **ΘΗΣΕΑΣ after a detach**: no protocol may be registered or moved into a detached year (every role, also with
  *Έλεγχοι καταχώρισης* off); gaps, the trash and the history treat it as gone; a related number or reply that points
  to a detached protocol stays as text with a link to ΑΡΙΑΔΝΗ (its address a setting); a restore never brings a
  detached year back (each manifest lists the years it holds and those detached; the page says where they are).
- **Backups after a detach** (owner, 2026-12-07, option b): the full backups, also the yearly ones kept for ever, **let
  go of a detached year's files**, so detaching frees space on the backup disk too; the safety copy of old years is the
  archive's own **second copy**, checked regularly by ΑΡΙΑΔΝΗ (AR03) — so the letting go waits for AR03. The
  administrators see this **when they make a full backup**: the backups page names the years detached and no longer in
  the backups, where the archive is, and that its second copy is theirs to keep.
- **Documents and manuals for every role** (owner, 2026-12-07): ΑΡΙΑΔΝΗ gets its own knowledge base (CLAUDE.md, how it
  reads a package, its pitfalls) and a manual in three parts as ΘΗΣΕΑΣ has — **user** (search, open, print; and the
  same with no application, from the package's `index.html`), **administrator** (the archive: where it is, its second
  copy, the checks, what to do when one fails), **system operator** (install, update, the archive folder or share,
  the operator script) — AR04. Each ΘΗΣΕΑΣ task updates this application's feature guide (a new `docs/ARCHIVE.md`) and
  its manual: users (a detached year, the link to ΑΡΙΑΔΝΗ), administrators (writing a package, detaching, the note on
  the backups), system operators (the archive folder, ΑΡΙΑΔΝΗ's address).
- **The owner's answers for detaching (2026-12-07, asked with AR01c's design):** a good, checked full backup made
  within the last **24 hours** before the lock; the year's **archive zip** (`year-<Y>.zip`, R6r) is **kept** when the year
  is removed («keep per-year backups so the admin can see they are backed up; if they wish they may delete them
  themselves») — only the shared store of full backups lets go of its files; the removed year's **history leaves**
  ΘΗΣΕΑΣ with it (the package keeps it); the detach e-mails go to **every active administrator**; `legacy:export` still
  includes a locked (not yet removed) year.
- **Searching inside the attachments** (the text of PDFs, OCR of scans): wanted, but too heavy for today's hardware
  (owner, 2026-12-07); for now the register fields are enough. The package format leaves room for a text index later.

| ID | Task | Cat | Pri | Size | Depends |
|----|------|-----|-----|------|---------|
| AR00 | **The year package's format** (format 1): the spec ([ARCHIVE-PACKAGE.md](../ARCHIVE-PACKAGE.md)), the tables and a JSON schema of `manifest.json` (`resources/archive-format/1/`), a sample package of invented data and the checker `archive:check`; AR02 copies them into the `ariadne` repository | Docs | P3 | M | R6r |
| AR01a | **ΘΗΣΕΑΣ writes a year package** into the archive folder (a setting; another drive or a share): the plain folder above, checked by re-reading it there; usable before any detach, as a readable form of a closed year | Feature | P3 | L | AR00 |
| AR01c | **ΘΗΣΕΑΣ knows the detached years**: the record of them, nothing registered or moved into them, gaps / trash / history, links to ΑΡΙΑΔΝΗ, restores that never bring them back, the full backups letting go of their files and the note on the backups page | Feature | P3 | M | AR01a, AR03 |
| AR01b | **Detach a year** in two steps (lock and hide; remove after at least 1 day, one way), with the gates above, the current year and the three before it refused, every step recorded, the administrators told | Feature | P3 | L | AR01a, AR01c, AR02, AR04 |
| AR02 | **ΑΡΙΑΔΝΗ**, new public repository `ariadne` (Laravel + Blade + a local Bootstrap stylesheet: no Livewire and no front-end build, AR02 — a read-only search and view needs neither; SQLite only, own Docker set-up and operator script): the archive mounted read-only, no sign-in, search over the register fields across years, a protocol's page, its files viewed and downloaded, printing, the year's register | Feature | P3 | L | AR00 |
| AR04 | **ΑΡΙΑΔΝΗ's documents**: its knowledge base and its manual for every role (user, administrator, system operator), English like ΘΗΣΕΑΣ's, translated with it; ΘΗΣΕΑΣ's manual and guide point to it | Docs | P3 | M | AR02 |
| AR03 | **The archive's second copy checked** by ΑΡΙΑΔΝΗ: every package of both copies against its `SHA256SUMS` on a schedule and on request, a status page, what to do when one differs | Feature | P3 | M | AR02 |
| AR05 | **Search in ΑΡΙΑΔΝΗ too** (owner, 2026-12-08, Batch 17): optional (*Αναζήτηση και στην ΑΡΙΑΔΝΗ*, off by default); the search results say how many protocols ΑΡΙΑΔΝΗ finds in the detached years, per year, with a button that opens the same search there, only when it finds something; ΘΗΣΕΑΣ's server asks ΑΡΙΑΔΝΗ's `/search/count` after the results are shown, at most 1 s, so the search never waits and works the same when ΑΡΙΑΔΝΗ is down ([SEARCH-AND-LIST.md](../SEARCH-AND-LIST.md)) | Feature | P3 | M | AR01b |
| P06 | **Normal folders from a full backup, without the system operator** (owner, 2026-12-08, Batch 17; the owner chose both ways): a `README.txt` in every backup's folder and in the full backups' folder; standalone converters kept next to the backups (`convert-to-folders.cmd` + `.ps1` on Windows, `.py` on Linux / macOS: no application, Docker or server; not for encrypted backups); *Εξαγωγή σε φακέλους* on the backups page, written by the scheduler into `full-backups/exports/<name>`, cancelled or deleted there ([BACKUPS.md](../BACKUPS.md)) | Feature | P3 | M | P05 |

---

## Execution order

1. **Batch 1:** F01 → F03 → F02 → S00 → B03 → B08 → S02 → A02
2. **Batch 2:** B09 → F04 → L01 👤 → L02 👤 → F05 → S04 → B04 → B07 → F06 (added 2026-11-15)
3. **Batch 3:** N01 → N02 → N03 → N04
4. **Batch 4** (moved earlier by the owner, 2026-11-15): D05 👤 → D01 👤 (moved from Batch 5: long subjects fail, 2026-11-16) → R5a 📧 → F08 (added 2026-11-16) — emoji e-mails can't be registered; the
   inbox downloads every e-mail in full on each visit (main remaining timeout cause, see B07). R5a plugs its cache
   into the **current** inbox page; the new inbox screen stays R5c.
5. **Batch 5:** D02 👤 → D03 👤 → D04 👤
6. **Batch 6:** R1a → R1b → R1c → R2 → R4a → R4b
7. **Batch 7:** R3a → R3b → R3c
   - **Batch 7.5** (owner's notes, 2026-11-18): R1h (folder codes) → R3d (top bar) → R1i (sections: collapsible, movable, one/two columns, per user)
8. **Batch 8:** R5c → R5d → R5b 📧
9. **Batch 9:** R6a → R6b → R1d → R6c → R7
   - **Batch 9.5** (owner's notes, 2026-11-19): R2e (list pager above the list too; previous / next; any page from a list) → R6d (settings explained, numbering settings together, settings without effect hidden) → R2f (dates out of order or in the future flagged in the list and the form) → R2g (the list pager on every paged screen) → R2h (row actions under ⋮) → R5e (inbox: date field; suggestions from file names) → R1j (form: floating save, copy/receipt at the far right, Λίστα in the top bar a link) → R3e (each user's home page; the top bar stays open from 768px) → R2i (list: alternating colours, fixed columns, short rows with ▾) → R3f (search: whole words / numbers) → R1k (unsaved changes: red dot, question before leaving) → R2j (assignment pills ✎ / 👁) → R5f (inbox badge with the number of e-mails) → R5g (inbox pagers) → R3g (Διαχείριση in the user menu) → R2k (list rows two lines, Από / Προς tooltip) → R5h (inbox: scrolling to an e-mail stays) → R5i (long recipient lists folded) → R5j (inbox: files above the buttons, e-mail tinted, Θέμα) → R5k (inbox: progress while registering) → R5l (inbox: done e-mails fold); added during the batch: D07 (your folder list, Φ.43 → Φ.46) → D08 (codes without the dot) → L03 (test mailbox) → R5m (inbox loading) → R5n (inbox from the cache) → R5o (inbox form and colours) → F09 (CI / Docker build time-outs) → R2l (no «Αναζήτηση» button) → D09 (same folder, other code) → D10 (real load with the files) → D11 (files that are not attachments); summary [BATCH-9.5](../reports/BATCH-9.5.md)
   - **Batch 9.6** (owner's requests, 2026-11-23; before Batch 10): R3h (direct links /protocol/N[/YYYY]) → R3i (search: σήμερα / χθες / εβδομάδα / N μέρες, χρήστης:) → R4d (rename attachments) → R4c (preview in the app) → R4e (stamp designer, official stamp) → R4f (stamp when viewing / printing, with or without) → R4g (old stamped files, investigation) → R4h (deleted protocols to the trash, restore with the original or a new number) → R5p (envelopes in the inbox) → N05 (notepad per user) → R6e (log viewer); summary [BATCH-9.6](../reports/BATCH-9.6.md)
   - **Batch 9.7** (owner's requests after Batch 9.6, 2026-11-25): R3j (− / + / ↺ for the narrow page's width) → R4i (stamp: designer for administrators; the switch for everyone) → R5q (inbox look per user, with «Καμία») → R2m (list header, ↻ in the top bar, ↑ back to the top) → R4j (grey 👁 where there is no preview) → R5r (a refused Καταχώριση is seen) → R5s (a folder for every e-mail) → R4k (number and date on white) → R5t (stamp after registering) → R2n (no folder flagged in the list) → R5u (inbox look only on the inbox page) → R6f (settings as GitHub's; approved) → R6g (folders: sort, code → its protocols) → R6h (fix: saving a folder written without the dot) → R6i (folder rules to existing protocols) → R1l (form: refused save brought into view) → R1m (ΑΔΑ-only attachment row) → R1n (fix: «leave page?» on save) → R4l (shorter trash notice, linked) → R2o («Χωρίς φάκελο» in full) → R2p (ΑΔΑ pill in the list) → R6j (logs: Σήμερα) → R6k (logs: export, masked by default) → R2q (Από / Προς tooltip on lines) → R2r (e-mail file last, by its date) → R6l (related numbers to existing protocols) → R3k (no «Νέο» for readers) → R1o (time left in days, hours, minutes) → R5v (inbox order per user, range once) → R2s (printed book for paper) → R4m (old server never stamped) → R5w (inbox: back to the top) → F10 (image: apt fallback) → N06 (Symfony security updates) → R4n (stamp place per file) → R4o (stamp on pictures) → R1p (keyword suggestions in the form) → R5x (inbox: registered e-mail marked green) → R4p (stamp see-through / opaque per file) → R5y (inbox: saved e-mail tinted, followed) → R4q (e-mail files previewed; 👁 in the list) → R2t (list head fixed) → R2u (list: 👁 first, head blends in) → R1q (form: buttons, TAB order, «ΝΕΟ» files) → R2v (receipt for paper)
10. **Batch 10:** A01 → A03 → A04 → A05 → A06 → X01 → X02 → Z01 (a → b → c → d) → Z02 → Z03 → V02 → P01 (the deployment guide); Z04 last (milestone M1 before it, [MILESTONES.md](MILESTONES.md))

11. **Batch 11** (owner, 2026-11-30): FS01 → FS02 → FS03 → FS04 (suggested folder)
12. **Batch 12** (owner, 2026-12-01 / 12-02): P02 (the way back) → R1t → R1u → R1v → R1w → R3m → R6o → HD01; Z16 the docs audit
13. **Batch 13** (owner, 2026-12-02): Z17a → Z17b → Z17c → Z17d → Z17e (second security review), the owner's requests A11, A12, R1x, R4s, R3n, V03, S05, S06, R7a, A13, R4t, R1y; Z18, Z19
14. **Batch 14** (owner, 2026-12-03): R6p → R6q → R6r → R6s → R6t → R6u → R6v (backups) with P03, P04, P05, R6w–R6z, R1z, LIC01, S07, R7b, N07, N08; Z20 the docs audit
15. **Batch 15** (owner, 2026-12-05 / 12-07): S08, RD01, RD02, V04, LIC02, Z21, R7c, Z22, TH01, TH02, D13; Z23 the docs audit
16. **Batch 16** (owner, 2026-12-07): **ΑΡΙΑΔΝΗ** — AR00 → AR01a → AR02 → AR04 → AR03 → AR01c → AR01b; then the docs audit
17. **Batch 17** (owner, 2026-12-08 / 12-09): AR05 the search counts what ΑΡΙΑΔΝΗ finds, with a button to it; P06 normal folders from a full backup without the system operator (README, converters, *Εξαγωγή σε φακέλους*); R7e, R2x, R3o, R7f, R3p, R1za, R5za, Z25, R7g, R5zb, R1zb, R7h, R5zc, R5zd, P07–P11, Z26–Z28, R7i, Z29; Z30 the docs audit; summary [BATCH-17](../reports/BATCH-17.md)
18. **Batch 18 — finishing touches** (owner, 2026-12-09): Z34 (each role's typical day) → Z31 (everything asked for, checked) → Z32 (the manual) → milestone M3 → Z33 (third security review) → Z35 (penetration test) → Z36 (the batch closed, the last docs audit)
19. **Batch 23** (owner, 2026-12-22; Batches 19–22 in HANDOFF): R5zs → R5zt → R5zu → R7j → R5zv → R5zw → HD02; Z60 the docs audit
20. **Batch 24** (owner, 2026-12-22): S09 → A15 → R2zb (R2zc, the e-mail, on hold); Z62 the docs audit
21. **Batch 26** (owner, 2026-12-22/23; Batch 25 was R6zb alone): FR03 → FR01 → FR02 → FR04 → FR08 → FR07; Z63 the docs audit; then FR11, R5zy and, first of Batch 27, the owner's report FR10a, FR10b; Z64 the docs audit. The rest of Batch 27 when the owner says: FR05 → FR10 → FR06

X01 can be moved earlier at any time (it is generic and doesn't depend on module rebuilds).

## Traceability (owner request → task)

| Owner request | Task |
|---|---|
| Action buttons as pills, single row | N04 (+ every R-screen) |
| Navigation at top of every screen | N03 |
| Gmail-style search on every screen | R3b, R3c |
| Empty email page → page 1 | R5c |
| Whole-screen drag-and-drop attachments | R1c |
| Inbox left sidebar with scroll-to | R5c |
| Collapsible plain/HTML with memory | R5c |
| The e-mail beside its form, as in a mail program (three panes; optional, each user's) | R5zb |
| An e-mail without text says so (not taken for one that did not show) | R5zc |
| Search: optional year prefilled, Enter, Σχετικοί αριθμοί | R3a |
| Date prev/next buttons + calendar for protocol date | N04, R1b |
| "Number already used" indicator | R1b |
| Character sanitation (`--`) | R1a |
| `??` characters in email fields | R5a |
| TAB after number → day | R1b |
| Remove green attachments popup | R5d |
| YES/NO dialog → inline notice | R1b, R5d |
| Copy also copies date | R1a |
| Manual number/date not overwritten | B03 |
| Subject from attachment filename | R1c, R5d |
| Single number in date → full date | N04 |
| Attachments open on new/copy | R1c |
| Subject/summary VARCHAR → TEXT | D01 |
| `9` → `09` | N04 |
| EML cache, multi-user | R5a |
| File-type icons | N04, R1c, R5c |
| File size (no slowdown) | D03, R1c, R5c |
| Partial incoming-number search | R3a |
| Folder autocomplete ignoring accents/case/symbols | R3a |
| Keywords from email content | R5d |
| Simple user finds unassigned protocols | S02 |
| Auto-assignment by folder | R6b, R1d |
| Replace ΕΛΕΥΘΕΡΟ protocol on manual number | R1a |
| Gap list on list refresh | A02, R2 |
| Writer may edit protocol date | R1a |
| Descriptive errors instead of 500 | B04 |
| Email registration failure message without reload | R5d |
| Checks: gaps 30 days, εκκρεμότητα, date continuity, duplicates, missing attachment | A01, A03–A06 |
| Modernize all libraries, IMAP security, PHP | N01, N03, Z01 |
| winmail.dat | R5b |
| [New] Trash for deleted attachments with retention | R4b |
| [New] Gap banner with start-number setting | A02 |
| [New] Audit log | X01, X02 |
| Direct link to a protocol number (/protocol/N[/YYYY]) | R3h |
| Preview files in the app | R4c; as a PDF later: R4r (on hold) |
| Rename attachments | R4d |
| Stamp on by default, print with / without, editable official stamp | R4e, R4f, R4g |
| Envelopes between e-mails | R5p |
| Notepad per user (markdown, autosave) | N05 |
| Search: today / yesterday / this week / last N days + who registered | R3i |
| Laravel logs in the app (Console-like) | R6e |
| Deleted protocols to the trash; restore (original or new number, original in the notes) | R4h |
| An .eml dropped in the new protocol form fills it in like the inbox (submit from any mail program) | R1r |
| Daily backup of the day's protocols with their files (CSV, zip), to a folder off the server, e-mails, catch-up after power-off | R6p |
| Full backup and restore in the app, tiered retention, the database-only copies replaced | R6q, R6r, R6s |
| A full backup turned into normal folders by someone who is not the system operator (README, converter, button) | P05, P06 |
| Optional encryption of the backups; a monthly test restore | R6u, R6v |
| Fifth role «Υπεύθυνος Πρωτοκόλλου»: the administrator's powers over protocols, no administration | S08 |
| Detach old years into ΑΡΙΑΔΝΗ, a separate read-only archive | AR00, AR01a, AR01b, AR01c, AR02, AR03, AR04, AR05 |
| The data on a larger second drive (instead of the old junction), free space, compacting | P03 |
| The drives' real free space measured on the server (cron, WSL or Linux), shown on the backups page with warnings; a forecast of the time left, as an estimate | P21 |
| Compress the large scanned PDFs (not signed ones), at night; first measure it on the real copy | PC01, PC02 (on hold) |
| An MCP server: ask an AI assistant about what is stored in the application (changes by a user, the files they handled), through the application's own rules | MC01–MC05 (on hold, for the future) |
| The inbox's browser tests that fail now and then (the R5zb Tab test, the debugbar's stylesheet on /inbox) | Z29 (done) |

## Q&A log
- **Q-1** (B03): number/date at top can be edited, but save resets date to today and number to next free; user re-enters both.
- **Q-2**: Protocols are deleted only to replace/re-create them; saving onto an existing number correctly fails; no auto-fill of gaps.
- **Q-3**: Gap check over a recent window (3–6 months, configurable).
- Rebuild approach and Livewire approved (2026-11-12).

## Context
- App runs on the local network only (not internet-exposed), MySQL, multiple concurrent users. Symptoms: random timeouts, 500 errors, functional and UI bugs.
- Owner can supply some real-world, public-safe emails; the rest synthetic.

## Open questions
- ~~**B03d (pinned):** date reset on save~~ — **closed 2026-11-28:** the owner has not met it again; taken as solved. If it comes back, it is a new task.

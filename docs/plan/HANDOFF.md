# Hand-off

Read this first when (re)starting work, after [`CLAUDE.md`](../../CLAUDE.md); then the knowledge base
[`docs/agent/README.md`](../agent/README.md) (architecture, conventions, pitfalls, the guide of each area). Update this
file in every task's PR: the current state, the open items, a row in the [task log](TASK-LOG.md).

## Current state — 2026-12-03 15:28 (Z18 docs audit at the end of Batch 13; Z17e a file over 64 MB named in Greek and not sent, files sent in batches of at most 64 MB and 20, reset requests and failures in the history; R1x the receipt note shows in Παρατηρήσεις at once and is no longer overwritten by a save; A12 the checks page: «Όλα» / «Δικά μου»; A11 writers see no missing numbers, in the list nor on Έλεγχοι; R3n the advanced search page: title «Σύνθετη αναζήτηση πρωτοκόλλων», no Λίστα / Νέο pills; R4s writers and assigners see and restore the files they removed, in the trash's Συνημμένα; R4r recorded on hold: Word / Excel preview as a PDF by a separate converter service, later, not this cycle (owner's question 5); Batch 13 complete, summary BATCH-13.md: Z17d PHP workers 12, request time limit, nginx only index.php and no hidden files, the guide for access from outside the office; Z17c access between users, the Excel file's formulas, search and number limits, receipts limited; Z17b files and e-mail: Word pictures in any part, archive bombs, large e-mails downloaded in groups, one e-mail can no longer take the inbox down, uploads signed-in non-readers only; Z17a second security review part 1: sign-in counters per user name and per address, reset tokens per account, sessions; milestone M2: the plan complete, tag `milestone-M2-batch-12`, next a second security review Z17; Z16 docs audit since Z11: OWNER-TODO paths after R6n, guides' stamps, knowledge-base rows; R1w the owner's question 7 b–c: a folder only for a done date entered or changed by who can choose it, the Διεκπεραιώθηκε button without a folder; HD01 a holiday touch on the inbox's envelopes, off per user until the next period, setting inboxSeasonal; R6o Ρυθμίσεις: the emblem row level, the title and menu stay while a section scrolls; R1v the setting «Επιτρέπεται πρωτόκολλο χωρίς θέμα» removed, an ΑΔΑ counts as an attachment (question 7 d–e answered); R3m the inbox order under ⚙; R6n Λογότυπο και banner, Προτεινόμενος φάκελος and Έντυπη σφραγίδα moved from the user menu into Ρυθμίσεις sections; R1u the folder question only with attachments (not by the subject), a subject always for a new protocol; Z15 the macOS check on an Intel Mac only; R1t the folder on save: a new protocol without one is asked about (warning + suggestion + «Καταχώριση χωρίς φάκελο»), «Διεκπεραιώθηκε την» needs a folder, the suggestion follows Θέμα as typed; Z14 skills update-manual and docs-audit, CI check of each task's documents; Z13 the macOS check green again: a bash 3.2 trap in the ops.sh test, an Intel Mac leg; P02 note: rehearse ops.sh in a separate clone on 8090, not the 8081 copy; Z12 the close-task skill: closing a task as one checklist; Z11 the owner's list completed: upgrades, sch.gr folders, the suggestions after some weeks; the knowledge base kept; sysops install page: why Ubuntu next to Docker Desktop; Z10 the manual: dragging an e-mail onto Νέο is the writers' way; P02 the way back: `ops.sh` + `legacy:export`, data both ways between the old and the new version, backup/restore of everything, manual pages; R1s Safari headers in the form, the .eml note scrolled into view; Batch 11 complete, summary BATCH-11.md; R1r a .eml chosen or dropped in a new protocol fills the form in as the inbox does; FS04 the administrator's rules: «Προτεινόμενος φάκελος» complete; W03 the administrator's own logo and banner (Διαχείριση → Λογότυπο και banner); W02 Πληροφορίες public, manual:build ready but not run (owner reads the manual first); R5z «Με σφραγίδα» greyed out in the inbox's preview before registering, with a tooltip; W01 the first page is the sign-in form, logo top left (#202); Batches 1–10 complete; Batch 11 «Προτεινόμενος φάκελος»: FS01–FS03 done (#203), Z07 a test fix; R3l done (#196); Z08 a date-dependent test fixed (#200); D12 the stamp in real load (#199); Z09 the macOS check optional; times are Greek time)

- **The plan is done.** The application is rebuilt (Livewire + Bootstrap 5 on Laravel 13, PHP 8.5, MySQL 8.4), the old
  code is gone, the security review is closed, the versions report is at the release
  ([VERSIONS.md](../reports/VERSIONS.md)), the guide for the move is written ([DEPLOYMENT.md](../DEPLOYMENT.md)) and
  so is the manual ([docs/manual/](../manual/README.md), English). Summary: [BATCH-10.md](../reports/BATCH-10.md);
  milestones: [MILESTONES.md](MILESTONES.md).
- **Waiting on the owner:** reading the manual (then one translation into Greek), the rehearsal of the move on port
  8090, the move itself; the try-it steps in [OWNER-TODO.md](../../OWNER-TODO.md). The merged `task/*` branches were deleted on
  2026-11-30 (owner's go-ahead); the owner's list and the Batch 10 summary say what is left for them.
- **Batch 11 (owner, 2026-11-30): Προτεινόμενος φάκελος** — a folder suggested when registering, from rules and
  from learning; plan and owner's decisions in [FOLDER-SUGGESTIONS.md](../FOLDER-SUGGESTIONS.md). FS01 (model +
  `folders:suggest-eval`, run by the owner on the real copy: defaults set from it) and FS02 (stored model, *Διαχείριση →
  Προτεινόμενος φάκελος*, settings, learning on save) and FS03 (the suggestion under *Φάκελος* in the inbox and the
  new protocol form, choices counted per day, acceptance on the page) and FS04 (the administrator's rules: conditions,
  regular expressions with PCRE limits, order, «Δοκιμή», before learning) done: the feature is complete. W03 (#208) and R1r
  (#211) done too: Batch 11 is complete, summary in [BATCH-11.md](../reports/BATCH-11.md).
- **R1r (owner, 2026-12-01)**: a `.eml` from any mail program, chosen or dropped in a new protocol, fills the form in
  as the inbox does; the user saves ([R1r.md](../reports/R1r.md), guide [PROTOCOLS.md](../PROTOCOLS.md)).
- **P02 (owner, 2026-12-01)**: the way back to the old version with the latest data, for sysops only: `ops.sh`
  (`backup`, `restore`, `import-old`, `export-old`, `status`) and `legacy:export` (the database in the old shape, MariaDB
  10.4); checked with the old code itself (`2f06ea6`, PHP 8.1) on MariaDB 10.4. Guide [OLD-VERSION.md](../OLD-VERSION.md),
  manual [back-to-the-old-version.md](../manual/sysops/back-to-the-old-version.md), report [P02.md](../reports/P02.md).
  A migration on a table the old code reads must keep `legacy:export` right (CI job *Way back*).
- **Batch 13 (owner, 2026-12-02): second security review (Z17).** Four reviewers after M2; every finding checked in
  the code; the table of all findings and where each is fixed is in [Z17a.md](../reports/Z17a.md). Z17a (sign-in and
  sessions) Z17b (files and e-mail, [Z17b.md](../reports/Z17b.md)) and Z17c (access between users, Excel formulas, search
  limits, [Z17c.md](../reports/Z17c.md)) and Z17d (PHP workers, timeouts, nginx; access from outside the office,
  [Z17d.md](../reports/Z17d.md)) and Z17e (files over 64 MB, uploads in batches, reset requests in the history,
  [Z17e.md](../reports/Z17e.md)) done; the owner's requests of the same days too: R4s (#243), R3n (#245), A11 (#244),
  A12 (#247), R1x (#250); R4r recorded on hold (Word / Excel preview as PDF, later). Summary
  [BATCH-13.md](../reports/BATCH-13.md); Z18 the docs audit at its end. Owner's answers (2026-12-03): office network
  only (question 7), receipts as now (question 8).
- **Next:** the owner's open steps (154, 155, 158–160) and question 6; then the rehearsal on port 8090 and the move
  ([DEPLOYMENT.md](../DEPLOYMENT.md)), when the owner chooses.
- **Follow-ups**: Z05 and Z06 did the small ones (owner, 2026-11-30); left:
  - the owner's real copy needs `./dev.sh real artisan migrate --force` (its log showed this week's tables missing);
  - optional upgrades, each the owner's call: Guzzle 8, Vite 8, Node 24/26, removing the PDF stamp's markpdf fallback,
    Laravel 14 (2027).

### Recent tasks (all in the [task log](TASK-LOG.md))
| Date | Task | PR | Notes |
|---|---|---|---|
| 2026-12-03 15:28 | Z18 | #252 | docs audit after Z16, end of Batch 13 ([Z18.md](../reports/Z18.md)) |
| 2026-12-03 15:05 | Z17e | #242 | owner 2026-12-03: protocol form `send(files)` in the attachments card's x-data (batches of ≤ 64 MB and ≤ 20 files per `$wire.uploadMultiple('picked', b)` after `newSelection()`, over `max_kb` refused in the browser, `#upload-too-large`), input `x-on:change` instead of `wire:model`; `lang/el/validation.php` `uploaded` + attributes picked/uploads/logoUpload/bannerUpload/emblemUpload; nginx `client_max_body_size 66m`, `post_max_size=66M`; audit `password_reset_requested` (per account sent, or typed e-mail) and `password_reset_failed`, deduped by `AuditAuthEvents::once()`; e2e Z17e test ([Z17e.md](../reports/Z17e.md)) |
| 2026-12-03 14:40 | R1x | #250 | `ProtocolForm::sendReceipt()` appends the stored note to `form.paratiriseis` and dispatches `saved-note` (`unsaved.js` adds it to its start values); before, the stale field was saved back over the note ([R1x.md](../reports/R1x.md)) |
| 2026-12-03 14:22 | A12 | #247 | `/checks`: pills «Όλα» / «Δικά μου» (`IntegrityChecks::$filter`, `#[Url]`); `Checks::run(..., $mine)` keeps findings about `Protocol::ownOrAssigned` protocols and skips the gaps rule; summary «στα δικά σας πρωτόκολλα» ([A12.md](../reports/A12.md)) |
| 2026-12-03 13:16 | A11 | #244 | writers no longer see the gaps: `Checks::seesGaps()` (admin, assigner) gates `NumberGaps::find()` in the list and the gaps rule on `/checks` (`rulesFor()`; the view's table only the `TABLE` keys present); the other findings unchanged for writers (`view`, owner: they see protocols they may not change and ask an administrator) ([A11.md](../reports/A11.md)) |
| 2026-12-03 12:56 | R3n | #245 | advanced search `/find` (`livewire/search-page.blade.php`): title «Σύνθετη αναζήτηση πρωτοκόλλων», the *Λίστα* / *Νέο* `x-pill-actions` removed (the top bar has both), ⚙ kept; `SearchTest`, e2e `search.spec.js` (R3n); manual `user/search.md` + `user-search.png` ([R3n.md](../reports/R3n.md)) |
| 2026-12-03 12:16 | R4s | #243 | the trash's *Συνημμένα* for writers and assigners, only the files they removed (`Trash::visibleTo()` by `deleted_by`); `Trash::maySee()` guards `/trash/{id}/download`, `Trash::mayRestore()` the restore (admin any; others while `ProtocolAccess::canSave` + `update` gate); purge stays admin; the form's toast links `/trash?tab=files` ([R4s.md](../reports/R4s.md)) |
| 2026-12-03 10:54 | R4r | #240 | recorded, **on hold** (owner, 2026-12-03, question 5: not this cycle): Word / Excel preview as a PDF from a separate converter service (Gotenberg first, OnlyOffice compared, HTML fallback); recommendation in BACKLOG.md Phase 6 «Later»; no code |
| 2026-12-03 01:20 | Z17d | #239 | second security review part 4 ([Z17d.md](../reports/Z17d.md)): Dockerfile FPM pool `pm.max_children = 12` (spares 3/2/5), `request_terminate_timeout = 200s`, `pm.max_requests = 500` (build fails if not applied); `expose_php=Off`; nginx `server_tokens off`, PHP only `location = /index.php`, other `.php` and hidden files 404; sysops Security: outside the office (VPN first, else HTTPS + 443 only), server limits; DEPLOYMENT §7 address check; `ServerConfigTest`, e2e `security-headers` Z17d test; Batch 13 summary [BATCH-13.md](../reports/BATCH-13.md) |
| 2026-12-03 00:50 | Z17c | #238 | second security review part 3 ([Z17c.md](../reports/Z17c.md)): `RelatedNumbers::linkOnSave($protocol, $by)` skips protocols the saver may not view; `printedXls` cells `data-type="s"`, `AuditHistory::csvText()`; `QueryParser::MAX_TEXT` 500 / `MAX_WORDS` 12 (overflow listed), `ProtocolSearch::allCodes()` via `once()`; `ProtocolWriter::MAX_NUMBER` 999999, `NumberGaps::MAX_RUN` 10000 (find + between); receipts `RECEIPTS_PER_HOUR` 30 (RateLimiter `receipt:<id>`); `EmailInbox::boot()` → `allowed()`; `FolderAdmin::boot()` auth, `FolderCatalog::protocolCounts($viewer)` limited; `deleteProtocol` checks `canDelete`; owner question 8 (Reply-To receipts) |
| 2026-12-03 00:14 | Z17b | #237 | second security review part 2, files and e-mail ([Z17b.md](../reports/Z17b.md)): `OfficeImages::hasExternal()` over every `.rels` at any depth × every part's picture refs; `PackedFile::tooLarge()` (unpacked > `attachments.unpacked_max_mb` 150 or > 10k parts: no preview, no stamp), `PdfReader::$maxDecoded` 64 MB, markpdf via `Process` 30 s + `prlimit --as=1G`; `MailParser::joinContinuations()` one pass; `ImapMailbox::fetchRaw()` a generator (RFC822.SIZE, 25 MB groups, > 48 MB → `tooLarge()` headers + `X-Protocol-Too-Large`, registration refused); unreadable e-mail summary cached; folder `./backups` normalized; trailing spaces/dots + 18 Windows types blocked; Livewire upload `auth` + `throttle:20,1,livewire-upload` (route snapshot), `ProtocolForm::_startUpload()` refuses readers; another protocol's same stored name → «(2)»; inbox HTML charset pattern bounded |
| 2026-12-02 23:58 | Z17a | #236 | second security review (owner, 2026-12-02; four reviewers, all findings in [Z17a.md](../reports/Z17a.md)); part 1: `LoginController::loginCounters()` + `auth.login_limits` (per user name 20, per IP 50, 15 min; `.env` LOGIN_MAX_PER_USER / _PER_IP / LOGIN_LIMIT_MINUTES, empty = default, 0 = off), `Lockout` → `login_locked` once per period; reset tokens per account (`User::getEmailForPasswordReset()` = `user#<id>`, link `username=`), a link to every active account of the e-mail, reset ends other sessions + `password_reset` audit, one message for unknown name / bad token under username; `TouchUserActivity` only the current session; `TRUSTED_PROXIES=*` ignored; registration lock; mail links from APP_URL; logout without session; Z17b–d planned (batch 13) |
| 2026-12-02 23:30 | M2 | #235 | milestone M2 in [MILESTONES.md](MILESTONES.md): 205/205 tasks, 909 PHPUnit + 188 browser tests; tag `milestone-M2-batch-12`; next Z17 (second security review) |
| 2026-12-02 22:33 | Z16 | #234 | docs audit since Z11 (first with the `docs-audit` skill): OWNER-TODO steps 139/145 and the R3l step 133 follow R6n (pages in Ρυθμίσεις), *Already decided* R5q line corrected; BRANDING/FILES/FOLDER-SUGGESTIONS stamps name R6n, FOLDER-SUGGESTIONS state line; docs/agent README rows (SettingsCatalog::PAGES, Season); PITFALLS: no CI during an Actions outage ([Z16.md](../reports/Z16.md)) |
| 2026-12-02 18:50 | R1w | #232 | owner's question 7 b–c: `ProtocolWriter::doneNeedsFolder(folder, doneDate, stored, head)`: the done date needs a folder only when set or changed in this save and only for a user with `head`; `markDone()` no longer refuses without a folder; `DONE_NEEDS_FOLDER_LOCKED` removed; the form keeps `$storedDoneDate` (#[Locked]) for its note `#done-needs-folder`; the done date `wire:model.live.change` (bare `.change` sent nothing until the next request) ([R1w.md](../reports/R1w.md)) |
| 2026-12-02 18:23 | HD01 | #230 | holiday touch on the inbox envelopes: `App\Support\Season` (Christmas 1/12–15/1, Orthodox Easter −15…+1, summer 1/6–30/8; id names the start year), `UserPreferences::seasonPeriod()/season()`, key `season` on/off → `seasonOff` = period id (back by itself next period); setting `inboxSeasonal` (never stored = on); class `season-<name>` on the envelope, ⚙ switch in `page-preferences`; SVGs `resources/modern/seasons/` inlined (`assetsInlineLimit` for that folder only); `InboxTest` turns the setting off (date-independent classes); `SeasonalEnvelopesTest`, `seasonal-envelopes.spec.js` |
| 2026-12-02 14:41 | R6o | #229 | stamp designer emblem row `align-items-start` + an empty label above «Αφαίρεση»; settings page: `.settings-title` sticky under the top bar (lg+, `--settings-title-height`, tertiary background), `.settings-nav` sticky under it with its own max-height/overflow; manual pictures admin-stamp/settings/branding/(settings-)folder-suggestions retaken ([R6o.md](../reports/R6o.md)) |
| 2026-12-02 14:35 | R1v | #228 | `allowEmptyProtocol` removed (owner, question 7e): out of `SettingsCatalog` (section registration: 4 keys), `DatabaseSeeder`, `ProtocolWriter::validate()` (with `protocolValidate` an empty subject is always refused, also for a saved protocol); migration `2026_12_02_000001_remove_allow_empty_protocol` deletes the row (down: back, null); ΑΔΑ as attachment confirmed (7d) ([R1v.md](../reports/R1v.md)) |
| 2026-12-02 13:35 | R3m | #225 | inbox order moved under ⚙: `x-page-preferences envelope` section «Σειρά των e-mail» (`UserPreferences::INBOX_ORDERS`, key `inboxOrder`), `preferences.js` dispatches `inbox-order-changed` → `EmailInbox::orderChanged()` (page 1); `#inbox-order` and `toggleOrder()` removed; `#inbox-count` keeps `data-total` ([R3m.md](../reports/R3m.md)) |
| 2026-12-02 13:22 | R6n | #226 | Ρυθμίσεις: sections `branding` (after office) and `stamp` (after files) without keys; `SettingsCatalog::PAGES` section → Livewire component drawn under the settings (`dynamic-component`), FolderSuggestions under its settings (refreshed by `settings-saved`); the three entries out of `Navigation::manage`; `/branding`, `/stamp`, `/folder-suggestions` redirect to `/settings?section=…`; StampController and wrapper views removed ([R6n.md](../reports/R6n.md)) |
| 2026-12-02 13:14 | R1u | #224 | the folder question by attachments: `ProtocolWriter::asksForFolder(folder, hasAttachments, doneDate)` (files, e-mail content or ΑΔΑ; the subject no longer counts); a new protocol needs a subject from every caller (`SUBJECT_REQUIRED`), `allowEmptyProtocol` only for saved ones; the typing suggestion of R1t checked in Chromium and WebKit (works; an old open page keeps blur) ([R1u.md](../reports/R1u.md)) |
| 2026-12-02 12:08 | Z15 | #223 | CI `dev.sh` matrix: ubuntu-latest + macos-15-intel; macos-latest (arm64) dropped, its capacity cancellations marked every run failed; put it back when the Intel runners are retired ([Z15.md](../reports/Z15.md)) |
| 2026-12-02 11:51 | R1t | #222 | protocol form: a new protocol without a folder → `FolderNotChosen` after validation (`create(…, askFolder)`), warning `#notice-no-folder` under Φάκελος with the suggestion and «Καταχώριση χωρίς φάκελο» (`save(null, true)`); not for «εκκρεμότητα» / «ΕΛΕΥΘΕΡΟ»; `diekp_date` needs a folder (validate, markDone); Θέμα `.live.debounce.600ms` in a new protocol so the suggestion follows it; e2e helper `saveProtocol({ withoutFolder })` ([R1t.md](../reports/R1t.md)) |
| 2026-12-02 11:49 | Z14 | #221 | skills `update-manual` (pages, affected pictures, links; called by close-task) and `docs-audit` (all documents vs plan and code, at batch end); CI *Task documents* (`task-docs.yml`, `check-task-docs.py` + tests): a task PR with code needs report, tracker done+pr, log and HANDOFF rows, OWNER-TODO; label `skip-docs-check` ([Z14.md](../reports/Z14.md)) |
| 2026-12-02 09:55 | Z13 | #220 | macOS check red since P02: `ops-sh.test.sh` set `FAKE_DUMP_BAD=1 ops …` (function) and bash 3.2 POSIX sh kept it, so later backups failed; fake settings in subshells, the restore checks' backup checked; CI `dev.sh` also on `macos-15-intel` (arm64 pool without capacity) ([Z13.md](../reports/Z13.md)) |
| 2026-12-02 01:06 | Z12 | #218 | `.claude/skills/close-task/SKILL.md`: closing a task as one checklist (verify, documents, self-check, PR, CI, review, merge), pointing to CLAUDE.md / CONVENTIONS / PITFALLS; linked from CLAUDE.md and docs/agent ([Z12.md](../reports/Z12.md)) |
| 2026-12-02 00:43 | Z11 | #217 | OWNER-TODO checked against the plan: step 142 in «Your next message», steps 144 (sch.gr folders) and 145 (suggestions after some weeks), question 6 (optional upgrades), knowledge-base line corrected; knowledge base reassessed and kept, ARCHITECTURE brought up to Batch 11 and P02 ([Z11.md](../reports/Z11.md)) |
| 2026-12-01 20:55 | Z10 | #215 | user manual: writers (Συγγραφέας) save an e-mail by dragging it from their mail program onto a new protocol (owner); step 140 ok |
| 2026-12-01 20:41 | P02 | #213 | `ops.sh` (backup, restore, import-old, export-old) and `legacy:export`: the way back to the old version with the latest data; manual: back-to-the-old-version, Command-line tools, questions table |
| 2026-12-01 20:40 | R1s | #214 | protocol form in Safari: fieldset.card as a block, so a legend header stays inside the card (Γενικά, Διεκπεραίωση, Ανάθεση…); after an .eml fills the form the note is scrolled into view |
| 2026-12-01 18:38 | Batch 11 | #212 | summary: what it did, what is left for the owner, what is next |
| 2026-12-01 16:10 | R1r | #211 | new protocol form: a .eml chosen or dropped fills empty fields as the inbox does (EmailUpload), its attachments become new files, the e-mail's date goes with the save; receipt to the sender only on a click |
| 2026-12-01 14:54 | FS04 | #209 | folder suggestions: the administrator's rules (subject / sender address / name / file name; contains / starts / equals / regex with PCRE limits; all or any), before learning, «Δοκιμή» on the last 500, history |
| 2026-12-01 13:58 | W03 | #208 | Διαχείριση → Λογότυπο και banner: what pictures are needed; upload → WebP files in storage/app/brand, served by /brand/{file}; restore ([BRANDING.md](../BRANDING.md)) |
| 2026-12-01 13:15 | W02 | #205 | Πληροφορίες open to all; `manual:build` (HTML manual) ready, not run ([MANUAL-HTML.md](../MANUAL-HTML.md)) |
| 2026-12-01 13:00 | FS03 | #203 | folder suggestions: one suggestion under Φάκελος in the inbox and the new protocol form (click selects, words in a tooltip, no percentage); choices counted per day; acceptance on the admin page |
| 2026-12-01 12:30 | R5z | #204 | inbox: an e-mail's attachment previewed before registering shows «Με σφραγίδα» greyed out, tooltip «… αφού αποδοθεί αριθμός πρωτοκόλλου» |
| 2026-12-01 12:01 | W01 | #202 | first page = sign-in form under the banner; optional logo top left ([BRANDING.md](../BRANDING.md)) |
| 2026-12-01 11:28 | Z09 | #201 | CI: `dev.sh on macos-latest` no longer a required check (owner); notes in ci.yml, PITFALLS, ARCHITECTURE |
| 2026-12-01 10:37 | D12 | #199 | real data: load also loads the stamp (local-data/stamp) |
| 2026-12-01 09:58 | Z08 | #200 | test: the gap rows' order no longer reads «2/2026» inside a December date (master red since 1 December) |
| 2026-11-30 13:52 | R3l | #196 | user menu as the owner planned it in a designer page; Προτιμήσεις under ⚙ of each page, with tooltips |
| 2026-11-30 14:05 | FS02 | #198 | folder suggestions: stored model, «Εκμάθηση τώρα», settings, learning on save (off), admin page |
| 2026-11-30 13:54 | Z07 | #197 | e2e: the form's section drag test waits for the reset's answer and drags again only when a drop did not land (a 60 s time-out in a local full run) |
| 2026-11-30 12:05 | FS01 | #195 | folder suggestions: the learning model, `folders:suggest-eval`; Batch 11 planned |
| 2026-11-30 12:02 | A10 | #194 | checks: Εκκρεμότητες only by the word «εκκρεμότητα» in the subject; no folder only in «Χωρίς φάκελο» |
| 2026-11-30 10:25 | A09 | #193 | checks: «Χωρίς φάκελο» check, a table column for every check, boxes open/close (table open), 10 ημέρες, spinner |
| 2026-11-30 09:46 | A08 | #192 | checks table: a missing number is a row with «Καταχώριση με το N»; columns tinted, rows striped |
| 2026-11-30 09:08 | A07 | #191 | checks page: a table per protocol (gaps, dates out of order, duplicates) with tooltips, sorting, a new window |
| 2026-11-30 08:53 | Z06 | #190 | route test covers Route::view and Livewire endpoints; LivewireAccessTest: each restricted component refuses by itself; the print page checks «Περιορισμός λίστας» on every request |
| 2026-11-30 08:46 | Z05 | #189 | LOG_LEVEL and CACHE_STORE from the .env templates now read (CACHE_DRIVER still works); manual's configuration page |
| 2026-11-30 08:24 | BATCH-10 summary | #188 | summary refreshed: K01, what is left for the owner to verify, what is next; 163 remote + 150 local merged task branches deleted (each checked) |
| 2026-11-29 01:06 | K01 | #187 | knowledge base for agents: docs/agent/ (start here, architecture, conventions, pitfalls); guides for protocols, inbox, list and search, files, users and access; HANDOFF short, history in TASK-LOG.md |
| 2026-11-29 00:42 | Z04 | #186 | the manual: user, admin, sysops (37 pages, 24 pictures); BATCH-10 summary; the plan complete |
| 2026-11-28 22:31 | R2w | #185 | one yellow band in the list: checks count small, left of «Έλεγχοι»; «ΚΕΝΟ» sentence removed |
| 2026-11-28 22:16 | P01 review | #184 | guide: containers up again after the rehearsal reset; storage/app emptied before the import (as real load) |
| 2026-11-28 17:23 | P01 | #183 | deployment guide docs/DEPLOYMENT.md |
| 2026-11-28 16:50 | V02 | #182 | versions report at the release; Symfony 8.2, commonmark, monolog patches |
| 2026-11-28 15:58 | Z03 | #181 | final security review: 11 findings fixed (reset-link Host, registrant overwrite, docx external pictures …), patch updates |

## Open items / waiting on the owner
| Item | Status |
|---|---|
| The move to the new version | Guide: [DEPLOYMENT.md](../DEPLOYMENT.md) (rehearsal on 8090 first). Steps for the owner in OWNER-TODO «Final deployment». No changes on the production server before it (owner, 2026-11-16). |
| Open registration and public e-mail copies on the old server (S00, R5a) | Left open there by the owner's decision until the move (rules in `docs/BLOCK-*.md`, not applied); the new version closes both. |
| `S04` production `.env` | Owner (2026-11-14): the production key may be recreated; back up the old `.env` before the move. |
| Production server facts | Windows 11, XAMPP 3.3.0 (Apache 2.4.58), PHP 8.1.25, MariaDB 10.4.32; replaced by Docker Desktop + WSL 2 on the same PC. |
| Private test e-mails | `local-data/emails/` (owner, 2026-11-16): may be read locally for their structure, never published; notes in `local-data/emails/NOTES-claude.md` (git-ignored). |
| Knowledge base | Declined by the owner on 2026-11-13 as too early; asked for on 2026-11-29 and built (K01): [docs/agent/](../agent/README.md). |

## Decisions log (short)
- **The Mac is secondary** (owner, 2026-11-16): its checkout is often stale. On the Mac, `git fetch` and pull `master`, then re-read this file, `PROGRESS.md` and `OWNER-TODO.md` before advising or starting work.
- No changes on the production server until the migration, also not the Apache security rules; date stamps in our md files include the time, Greek time (owner, 2026-11-16).
- Private e-mails: Claude may read `local-data/emails/` locally, never publish anything from them (2026-11-16).
- Module-by-module rebuild, Livewire + Bootstrap 5, MySQL only (BACKLOG "Decisions").
- Dev image: Ubuntu 26.04 + distro PHP 8.5 (sandbox can't reach Debian/Alpine mirrors; CI builds it too).
- Dev stack isolated: Compose project `electronic-protocol-dev`, containers `ep-dev-*`, volume `devdbdata`.
- Number may be chosen only by admin with `protocolValidate` OFF (same rule as the form).
- Deleting protocols: admins only. Assign: admin + Αναθέτων. Mark done: admin, Αναθέτων, d-assignee, creator.

## Resuming in a fresh Claude Code cloud session
The cloud sandbox can't use Docker Hub, Debian mirrors or GitHub downloads inside containers, so it needs
a one-time preparation (`docker/dev/cloud-setup.sh`: images from the Google mirror, app image built with host
networking, Composer on the host). If the session runs in the **"electronic_protocol"** cloud environment, its
setup script already did this before Claude started. Then:
```bash
./dev.sh cloud-up     # starts Docker + the stack, migrates/seeds on first run (~2 min)
./dev.sh test
```
Without that environment: `bash docker/dev/cloud-setup.sh` first (~7 min on a cold container).
- Playwright: `NODE_PATH=$(npm root -g) node script.js` (Chromium preinstalled).
- Git tags can't be pushed through the sandbox proxy; milestones are recorded in `MILESTONES.md` (tag `milestone-M<n>-…`, pushed from the owner's computer: M0 and M1 on 2026-11-28, M2 on 2026-12-02).
- Never run `artisan db:wipe` without `--env=testing` (it would wipe the dev demo DB).
- **Owner's Fedora runs Docker Desktop** (VM file sharing): a file replaced by an atomic rename (Claude's Write/Edit tools) can stay stale *inside the containers* for minutes. Before running tests in the containers, rewrite changed files in place (`cat f > tmp && cat tmp > f`).
- Frontend (N03): `docker/dev/cloud-setup.sh` builds the app image, which now runs `npm ci`; the cloud sandbox must reach the npm registry (not yet tried there).

# Έλεγχοι πρωτοκόλλου (integrity checks)

Last update: 2026-12-23 00:34 (FR03: duplicates take a listed sender's names as one sender, [SENDER-NAMES.md](SENDER-NAMES.md)); 2026-12-22 18:48 (A15: the attachments' files on the disk, `FileChecks`); 2026-12-21 19:04 (A14: a run of missing numbers dated when the protocols on either side share the date, `NumberGaps::sureDate()`); 2026-12-10 04:20 (Z33: a limited user's findings filtered in one query, C39); 2026-12-05 13:13 (S08: the missing numbers for administrators and the Υπεύθυνος Πρωτοκόλλου only, no longer assigners; A13: the period of the checks is the setting of the missing numbers, in days, weeks or months (was 30 days); A12: «Όλα» / «Δικά μου» on the page; A11: no missing numbers for writers, who still see every protocol they may open; Z17c: a run of more than 10,000 missing numbers is a typo, not listed; A10: Εκκρεμότητες only by the word in the subject; A09: «Χωρίς φάκελο», a column for every check, boxes that open and close, 10 ημέρες, a spinner; A08: a missing number is a row of the table, columns tinted, rows striped; A07: the table per protocol; R2w: one band in the list; A06: without an attachment, the last of the five checks; A05: possible duplicates; A04: pending protocols; A03: dates out of order; A01: the engine, the page, the gaps rule)

**Έλεγχοι πρωτοκόλλου** (user menu → *Έλεγχοι πρωτοκόλλου*, address `/checks`) shows what looks wrong in the protocol
book for a range of protocol dates, by default the **checks' period** (A13: the setting *Έλεγχος κενών αριθμών και
ασυνεχειών για το τελευταίο διάστημα*, N days, weeks or months; empty = 6 months; was a fixed 30 days). It only reads: nothing is changed on its own. Each
finding links to its protocol, where it is corrected, or left as it is if it is right.

- [For users](#for-users): who sees it, what each check means.
- [For developers and AI assistants](#for-developers-and-ai-assistants): where the code is, how to add a check, the
  rules the code keeps.

## For users

**Who:** administrators, the Υπεύθυνος Πρωτοκόλλου (S08), assigners (Αναθέτων) and writers (Συγγραφέας): the users who
register protocols. Readers do not
have it. With *Περιορισμός λίστας* on, a writer sees only findings about protocols they may open (their own and those
assigned to them); a writer also sees protocols they may not change, and asks an administrator (owner, 2026-12-03).
Missing numbers only for those who can register a past number: administrators and the Υπεύθυνος Πρωτοκόλλου (A11 for
writers, owner 2026-12-03; S08 for assigners, owner 2026-12-05). They and the assigners see every other finding.

**The range:** *Ημ/νία από* / *Ημ/νία έως* (typed like every date: `9`, `9/4`, `09/04/2026`), *Έλεγχος* runs it.
*10 ημέρες*, the checks' period (e.g. *6 μήνες*, A13) and *Φέτος* set the range and run the checks in one click (no *Έλεγχος* needed); a
spinner (*Έλεγχος σε εξέλιξη…*) shows while a run is on its way. At most three years at a time. The range is in the address, so a
check can be bookmarked.

**Όλα / Δικά μου (A12, owner 2026-12-03):** pills under the range, as the list's: *Δικά μου* keeps the findings
about protocols the user registered or is assigned to (`Protocol::ownOrAssigned`, the list's `m` filter), without the
gaps box (missing numbers are no one's); the summary ends *στα δικά σας πρωτόκολλα*. In the address (`?filter=m`).

**The table *Ανά πρωτόκολλο*** (A07, owner 2026-11-30), above the checks' boxes: one row per protocol that a check
found something about (A09: a column for every check), with its number,
date and subject and a ✓ in the column of each check. A missing number (or run of numbers) is a row of its own
(A08), *Λείπει από την αρίθμηση*, with *Καταχώριση με το N* in its column when you may choose the number (as in the
box below; a ✓ otherwise). Each check's column has its own tint and the rows are striped, as the lines of each box. A
check's heading explains the check when the mouse is over it; a ✓ shows what was found (the same text as in the
check's box). The number and each ✓ open the protocol in a new window. A click on a heading sorts the table by it
(again: the other way); the checks' columns put the marked rows first. The table appears only when a check
found something.

**Open and closed** (A09): the table is open when the page opens, each check's box closed (its title and count show);
a click on a heading opens or closes it, and what you opened stays open when the checks run again.

**In the list:** one yellow band (R2w, owner 2026-11-28). With missing numbers it is *Κενά στην αρίθμηση*, and at its
right, in small type, how many findings the other checks have in the checks' period («τους τελευταίους 6 μήνες»,
A13), then the link *Έλεγχοι*. Without
missing numbers, a band *Έλεγχοι: N ευρήματα* with *Προβολή* appears only when the other checks find something.

### The checks

| Check | What it reports | Task |
|---|---|---|
| **Κενά στην αρίθμηση** | Numbers missing between the protocols of the range, one line per run of missing numbers, with the protocols on either side (number and date). A14 (owner, 2026-12-18): when the closest protocol below the run and the closest above it share their date (`NumberGaps::sureDate()`), that date is certain: it ends the message («Ημερομηνία: …»), fills the gap row's date column (`meta['sure_date']`, `td.gap-date`) and the list's «ΚΕΝΟ» row (`.gap-date`, only the rows of the page drawn); otherwise no date is shown (the finding's `date` stays the neighbour's, for sorting). A run counts when one of the two protocols around it is dated in the range (so a gap right at the edge of the range is found, and one between two protocols dated elsewhere is not); a protocol's numbering year may differ from its date's year. In the current year, numbers below *Αρ.Πρωτοκόλλου για ξεκίνημα* are not checked. If you may choose the number (administrator, *Έλεγχοι καταχώρισης* off), *Καταχώριση με το N* opens a new protocol with that number. | A01 |
| **Ημερομηνίες εκτός σειράς** | Protocols whose date breaks the order of the numbers (a date going backwards as the numbers go up) or is after today: the ⚠ of the list, for the whole range. The message names the protocols before and after it (number and date). Which protocols are out of order is decided as in the list: the fewest whose removal leaves the dates in order, in each numbering year. A protocol counts when it, or the one before or after it, is dated in the range, so a date typed far off (even a year wrong) is found among its neighbours. Counted in the list's *Έλεγχοι* line. | A03 |
| **Πιθανές διπλές καταχωρίσεις** | Two protocols that look like the same document registered twice: the **same attached file** (identical content), the **same incoming number** (unless both senders are written and differ), or the **same subject, sender and incoming date**. Case, accents and spaces around do not matter. A file, number or subject that more than 3 protocols share is routine (a logo, an e-mail signature, a circular) and is not compared. Two protocols that name each other in *Σχετικοί αριθμοί* are not reported: if they are not duplicates, write one's number in the other's *Σχετικοί*. One line per pair, about the later one, naming the earlier (number and date) and every reason. The other one is looked for in the same numbering year and the one before. Counted in the list's *Έλεγχοι* line. | A05 |
| **Χωρίς συνημμένο** | Protocols with no attachment: no file and no *ΑΔΑ* row (a deleted attachment does not count). Left out when the protocol says why: it has *Σχετικοί αριθμοί* (the document is in the related protocol), *εκκρεμότητα* in the subject (it is coming, see *Εκκρεμότητες*), the «ΕΛΕΥΘΕΡΟ» placeholder, or no folder (on hold until its content arrives, your decision of 2026-11-18). Upload the document, or write in *Σχετικοί* where it is. Counted in the list's *Έλεγχοι* line. | A06 |
| **Εκκρεμότητες** | The pending protocols of the range: the word *εκκρεμότητα* in the subject (any case or accents, also *ΕΚΚΡΕΜΟΤΗΤΕΣ*). Only the subject (your decision of 2026-11-30, A10): a protocol without a folder is the next check, not counted twice. The search's *Έλεγχος εκκρεμοτήτων* still finds both. A reminder, not a mistake, so the list's *Έλεγχοι* line does not count it. | A04, A10 |
| **Χωρίς φάκελο** | Protocols of the range without a folder, except the «ΕΛΕΥΘΕΡΟ» placeholder. On hold until their content arrives (your decision of 2026-11-18), so the list's *Έλεγχοι* line does not count them. | A09 |

**Αρχεία που λείπουν ή άλλαξαν στον δίσκο (A15, owner 2026-12-22):** a box of its own at the end, not a `Rule`: it is about the disk, for all
years, whatever the range, and is not in the table nor in the list's count. Found once a day by the scheduler, not when the page opens. The
administrators also get the banner of the backups' failures, until *Το είδα*.

The list's own gap notice (A02) and its *Έλεγχοι* line look at the same period (A13, owner 2026-12-03): the setting
*Έλεγχος κενών αριθμών και ασυνεχειών για το τελευταίο διάστημα* in *Ρυθμίσεις → Αρίθμηση και έλεγχοι*, a number and
its unit (ημέρες / εβδομάδες / μήνες), at most 730 days, 104 weeks or 24 months. The page opens with that period and
looks at the range you choose.

## For developers and AI assistants

### Where the code is

| Part | File |
|---|---|
| Engine: the rule list, who may see what, the default range | `app/Services/Integrity/Checks.php` |
| A rule's contract | `app/Services/Integrity/Rule.php` |
| A finding (message, reference, protocol id, date, subject, meta) | `app/Services/Integrity/Finding.php` |
| Rules | `app/Services/Integrity/Rules/*.php` (`NumberGapRule`, `DateOrderRule`, `DuplicateRule`, `MissingAttachmentRule`, `PendingRule`, `NoFolderRule`) |
| Dates out of order (shared with the list's ⚠ and the form's warning, R2f) | `App\Services\DateOrder` (`flags()`, `message()`) |
| What «pending» means (shared with the search's pending check, R3a) | `ProtocolSearch::PENDING_WORD`, `pendingReasons()` |
| Files' SHA-256 (D03: `attachments.sha256`, indexed; `attachments:fill-metadata` for old files) and related numbers (`RelatedNumbers::numbers()`) | `App\Models\Attachment`, `App\Services\Protocols\RelatedNumbers` |
| Gaps in a date range | `App\Services\NumberGaps::between()` (A02's `find()` stays for the list) |
| Page | `app/Livewire/IntegrityChecks.php`, `resources/views/livewire/integrity-checks.blade.php`, route `/checks` |
| The table per protocol (A07) | `Checks::TABLE` (its columns), `Checks::byProtocol()` (its rows), sorting in the browser: `resources/modern/checks-table.js` (Alpine `checksTable`) |
| The files on the disk (A15): the daily check, its findings, the banner | `app/Services/Attachments/FileChecks.php`, `attachments:check-files` (`CheckFilesCommand`), models `AttachmentProblem` / `FileCheckRun`, `Checks::filesFor()` (who sees what); `FileChecksTest`, `e2e/tests/file-checks.spec.js` |
| Menu entry | `App\Support\Navigation::manage()` (group *Φάκελοι*) |
| List line | `ProtocolList::render()` (`checksCount`); in `protocol-list.blade.php` `#checks-count` inside `#numberGaps`, or `#checks-notice` when there are no gaps (R2w) |
| Tests | `tests/Feature/IntegrityChecksTest.php`, `e2e/tests/checks.spec.js` |

### Adding a check

1. A class in `app/Services/Integrity/Rules/` implementing `Rule`: `key()` (stable, used in `#check-<key>` and tests),
   `title()`, `explanation()` (Greek, for users), `inList()` (counted in the list's line?), `findings($from, $to, $viewer)` (`$viewer`: who reads it, so a message
   names another protocol only if they may see it).
2. Add it to `Checks::RULES` in the page's order.
3. Return `Finding::about($protocol, $message)` for a finding about one protocol, so the engine can hide it from users
   who may not see that protocol.
4. For a column in the table *Ανά πρωτόκολλο*: its key in `Checks::TABLE` (a finding needs a `protocolId`; one
   without becomes a row of its own, as the gaps) and a tint in `app.scss` (`.checks-col-<key>`).
5. Tests in `IntegrityChecksTest` (or the rule's own test), a row in the table above, a step in `OWNER-TODO.md`.

### The rules the code keeps (tests check them)
- **A run of more than `NumberGaps::MAX_RUN` (10,000) missing numbers is not listed** (Z17c: a typed 99999999 made
  `range()` list every number before it and the list failed for everybody), in `find()` and `between()`
  (`AccessAndLimitsTest::test_a_huge_number_is_refused_and_gaps_ignore_runs_that_are_typos`).
- Rules only read. A finding never changes data; correcting is done in the protocol form.
- `Checks::allowed()` (`Roles::writes()`): every role but the reader; the page's `mount()` and `render()` refuse others (403).
- A11 / S08: `Checks::seesGaps()` (`Roles::managesProtocols()`: administrators, Υπεύθυνος Πρωτοκόλλου) decides whether the gaps rule runs at all (`rulesFor()`: the
  page has no gaps box nor column for others, the list no gaps band nor «ΚΕΝΟ» rows). A finding with a `protocolId` is
  shown only if the user may open it when the list is limited (`ProtocolPolicy::isLimited`): `visible()` asks
  `ownOrAssigned()` in one query per rule, the policy's `view` rule for a limited user (Z33, C39: a `Gate` call per
  finding cost two queries each on every render and refresh of the list;
  `test_the_lists_count_for_a_limited_user_does_not_query_per_finding`), not by the right to change it (owner, 2026-12-03: writers ask an administrator). The view's table takes only the `TABLE` keys
  present in the results.
- The list's line counts only `inList()` rules over `Checks::defaultRange()`; the gaps are not counted twice.
- A12: `Checks::run(..., $mine)` applies `mine()` after `visible()` (one `whereIn` + `ownOrAssigned` query per rule)
  and skips the gaps rule; `IntegrityChecks::$filter` ('' / 'm', `#[Url]`, anything else falls back to '').
- `Checks::byProtocol()` (A07, A08): rows only from the `TABLE` rules' findings, one per protocol id, ordered by year
  and number; a gap's finding has no protocol, so it is a row of its own (`id` null, `gap` = the run, sorted by its
  first number and by the date of a protocol next to it), shown to those who see the gaps' box.
  *Καταχώριση με το N*: the same condition as the box (`userMayChooseNumber()`, the run in the form's year).
- The table is sorted in the browser (no new run of the checks per click); its `wire:key` changes on every render, so
  Livewire replaces it and the order starts again from the number.
- The range: both dates valid, from ≤ to, at most `Checks::MAX_DAYS`.
- `NumberGaps::between()`: a missing run is reported only if its previous or next existing number is dated in the
  range; the years checked are the `etos` of the protocols dated in the range (review of A01).
- `DateOrderRule`: the same `DateOrder::flags()` as the list's ⚠, over the `etos` of the protocols dated in the range;
  a flagged protocol counts if it or its neighbour by number is dated in the range; the message is
  `DateOrder::message($flag, $viewer)`, which hides a neighbour the viewer may not see.
- `PendingRule`: `thema` LIKE `%εκκρεμοτητ%` (`ProtocolSearch::PENDING_WORD`, matched by MySQL's
  `utf8mb4_general_ci`), protocols dated in the range; `inList()` false. Not a blank `fakelos` (A10: that is
  `NoFolderRule`), unlike the search's pending check, which keeps both.
- `NoFolderRule` (A09): `fakelos` null or empty, protocols dated in the range, not `ProtocolWriter::isPlaceholder()`;
  `inList()` false.
- The boxes and the table open and close with Bootstrap's collapse; the collapsing element and its heading's button
  carry `wire:ignore.self`, so Livewire's update keeps what the user opened (their contents still update). The table's
  inner part has a new `wire:key` per render (its order starts again), the section around it a fixed one.
- `MissingAttachmentRule`: `whereDoesntHave('attachments')` (soft-deleted ones excluded by the relation; an ΑΔΑ-only
  row counts as an attachment); left out: non-blank `sxetiko`, blank `fakelos`, `thema` LIKE `%εκκρεμοτητ%`,
  `ProtocolWriter::isPlaceholder()`.
- `DuplicateRule`: a pair is reported once, about the later protocol (year, number); never when either names the
  other in `sxetiko` (`N/YYYY`, leading zeros ignored); a group of more than `MAX_SHARED` (3) protocols sharing a
  value is skipped; a deleted attachment does not count (soft deletes); the other protocol is named only if the
  viewer may see it («με άλλο πρωτόκολλο» otherwise).

- **`FileChecks` (A15)** only reads files and never writes `attachments`. «Newly missing» = a known `sha256` and no file; no `sha256` and no file =
  lost before (`old_missing`, counted only). So nothing may clear or renew a fingerprint because a file is gone or damaged:
  `Attachment`'s `saving` hook keeps it when the path is the same and the file is missing, or is still what an open `changed` finding saw
  (`keepsFingerprint()`). Code that changes a stored file in place must save the row after it (`OldStamps`), or it is reported.
  More than half of at least 10 known files missing, or no `arxeio/`: `unavailable`, nothing recorded, no reading. The reading part goes on
  from `file_check_runs.last_id`; the job is last in `ScheduledJobs::ORDER` and gives way to a waiting backup.

### Before changing it
- The list runs `Checks::listCount()` on every load and auto-refresh: an `inList()` rule must be cheap for the checks'
  period, up to two years (`CheckPeriod::MAX`; the default is 6 months, was 30 days before A13).
- The period is `App\Services\Integrity\CheckPeriod::current()` (A13): `gapCheckMonths` (the number; the old version's
  key, `LegacyExporter` sends it back in whole months) and `gapCheckUnit` (`days` / `weeks` / `months`, empty = months).
  `NumberGaps::find()`, `Checks::defaultRange()` / `listCount()`, the list's texts (`phrase()`) and the page's button
  (`label()`) all read it; the period ends today and includes it.
  `DateOrderRule` reads the dates of the whole numbering year (one query of three columns per year), as the list's ⚠
  does.
- `DuplicateRule` looks for the other protocol only in the numbering years of the range and the year before
  (`etos`), with `whereIn` on the range's own values: about 100 ms for the list's count on the dev data. Widening it
  to the whole book makes every list load read it.
- Old files have no hash until `php artisan attachments:fill-metadata` runs (deployment guide): without it, the
  «same file» reason finds only files saved by the new version.
- Tests: the protocols of `IntegrityChecksTest::book()` / `registered()` are complete (a folder and an ΑΔΑ row) so
  one check's test is not counted by another; e2e protocols get unique subjects (a rerun must not find an earlier
  run's protocols alike).
- Changing `DateOrder` changes the list's ⚠, the form's warning and this check together (on purpose: one judgement).
- `NumberGaps::find()` (the list's notice, R2c's «ΚΕΝΟ» rows) and `between()` (the page) look at different windows on
  purpose; keep `find()` as it is unless the list's notice should change too.

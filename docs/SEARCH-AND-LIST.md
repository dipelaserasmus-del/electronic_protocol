# Λίστα πρωτοκόλλων και αναζήτηση (protocol list and search)

Last update: 2026-12-23 00:34 (FR03: the listed senders' designated names, `SenderNames::orListed()`); 2026-12-22 19:01 (R2zb: *Εκπρόθεσμα*, *Λήγουν* and `έως:`); 2026-12-22 14:14 (X05: a protocol number without its year is the current year's); 2026-12-22 11:59 (HD02: in the holidays a line over the head and a drawing at the title, `UserPreferences::season()`, guide INBOX.md; off under ⚙); 2026-12-21 18:55 (R2za: the gaps band's numbers and a missing number in «Μετάβαση σε» go to the «ΚΕΝΟ» row, `gapTarget()`); 2026-12-12 11:00 (R2z: «Ανανέωση» and «Τελευταία ανανέωση» before the list's ⚙); 2026-12-11 09:13 (R3q: sorting by a column shows `#list-sorting` and dims the list (`.list-busy`) while `sortBy` runs); 2026-12-11 00:25 (Z43 docs audit: Z41 caught up: keyword suggestions read a Mac's decomposed names and texts as NFC, whole accented words); 2026-12-08 12:30 (R7f: a .eml dropped on the list → «Νέο πρωτόκολλο από email», guide PROTOCOLS.md); 2026-12-08 12:04 (R3o: the results page has no «Σύνθετη αναζήτηση» / «Λίστα» pills, the search box's sliders button carries the search to /find; R2x: «Μετάβαση σε» a protocol number or a date in the upper pager, `goTo()`, `?goto=`); 2026-12-08 09:43 (AR05: the box «Στο αρχείο ΑΡΙΑΔΝΗ (παλαιά έτη) βρέθηκαν …» under the results' count, setting `ariadneSearch`, `/search/ariadne`, which searches ΑΡΙΑΔΝΗ can run, the 1 s rule, the cache and the down flag, every user; the note «Το έτος 2015 βρίσκεται …» singular for one year); 2026-12-03 14:14 (A13: the checks' period, `gapCheckUnit`; A11: the gaps band and «ΚΕΝΟ» rows not for writers; R3n: the advanced search page titled «Σύνθετη αναζήτηση πρωτοκόλλων», no Λίστα / Νέο pills; Z17c: at most 500 characters and 12 words a search; folder codes read once a request; K01)

The **protocol list** (`/home/list`, the landing page) shows the protocol book a page at a time, newest first, with
filters (all / mine / registered by / to handle / to inform / handled), a user selector for administrators and
assigners, sorting by column, rows for missing numbers («ΚΕΝΟ») and warnings (⚠ date out of order, no folder). The
**search** has two screens: the box in the top bar (Gmail-style text, `φάκελος:Φ.1 έτος:2026 …`, suggestions while
typing, results at `/search`) and the advanced screen (`/find`, one field per column, the pending check). Both only
read, and both show only the protocols the user may see.

- [For users](#for-users)
- [For developers and AI assistants](#for-developers-and-ai-assistants): where the code is, how a request flows, the
  rules the code keeps, what to check before changing it.

## For users

The user's manual: [the list](manual/user/the-list.md) and [search](manual/user/search.md). In short: the filters'
pills explain themselves on hover; a column title sorts (again: the other way); *Αναλυτικά* opens every row (the
browser remembers it); ▾ opens one row, ⋮ has *Αντιγραφή ως νέο* and *Απόδειξη*. *Μετάβαση σε* in the upper pager
(R2x) goes to a protocol number (`10600`, another year `10600/2025`) or, with *Αρ. ▾* switched to *Ημ/νία*, to a date
(its most recent protocol): the list turns to that page and lights the row; on a phone a *Μετάβαση* button opens it.
An e-mail file (`.eml`) dropped on the list offers a new protocol from it (R7f; [PROTOCOLS.md](PROTOCOLS.md)).
In the search box, words are found in any field, without accents or capitals; `=120` finds 120 only, not 1205; `/` puts the cursor in the box; the help on
`/search` lists every search word. With *Περιορισμός λίστας* on, writers and readers see (and find) only the protocols
they registered or that are assigned to them. With *Αναζήτηση και στην ΑΡΙΑΔΝΗ* on (AR05), the results also say how many
protocols ΑΡΙΑΔΝΗ, the archive of old years, finds for the same search, with a button that opens that search there
([the box of ΑΡΙΑΔΝΗ](#the-box-of-αριαδνη-ar05)).

## For developers and AI assistants

### Where the code is

| Part | File |
|---|---|
| List routes `/home/list`, `/home/list/{filter?}/{userId?}` → page | `routes/web.php`, `ProtocolFormController::list()`, `resources/views/protocols/list.blade.php` |
| The list: filters, user selector, sorting, pages, gap rows, poll | `app/Livewire/ProtocolList.php`, `resources/views/livewire/protocol-list.blade.php` |
| R7f: a `.eml` dropped on the list → dialog → *Νέο* filled in (its own component, apart from the list's poll; rules in [PROTOCOLS.md](PROTOCOLS.md)) | `app/Livewire/ListEmailDrop.php`, `resources/views/livewire/list-email-drop.blade.php` |
| «Μετάβαση σε» (R2x): the box in the upper pager's slot; finding the row; scrolling to it and lighting it | `ProtocolList::goTo()`, `numberTarget()`, `dateTarget()`, `mount()` (`?goto=`); the box in `protocol-list.blade.php`, the slot in `components/list-pager.blade.php`; the `list-goto` listener in `resources/modern/app.js`; `.list-goto*`, `.goto-flash` in `resources/modern/app.scss` |
| A page past the last one → the last page (list and both searches) | `app/Livewire/Concerns/PagesWithinRange.php` (`pageOf()`) |
| Missing numbers for the list (A02, R2c): `find()`, `runs()`, `compact()` | `app/Services/NumberGaps.php` (`between()` is the `/checks` page's, see [CHECKS.md](CHECKS.md)) |
| ⚠ dates out of order / in the future | `App\Services\DateOrder` (`flags()`, `message()`) |
| The checks' count in the yellow band | `App\Services\Integrity\Checks::listCount()` ([CHECKS.md](CHECKS.md)) |
| Who may see a protocol (*Περιορισμός λίστας*) | `ProtocolPolicy::isLimited()`, `Protocol::scopeOwnOrAssigned()` (also `scopeAssignedTo()`, `scopeAssignedFor()`) |
| Landing page, the menu's lists | `App\Support\Home::LIST`, `Navigation::landing()`, `Navigation::lists()`, `config/landing-page.php`, middleware `RedirectAfterLogin` |
| Per-user choices (home page `home`: `all`/`d`/`e`; page `width`) | `App\Support\UserPreferences` (`HOMES`, `get()`) |
| Search box in the top bar + its script | `resources/views/search/box.blade.php` (in `layouts/modern.blade.php`), `resources/modern/search.js` (`OPERATORS`, `operatorHints()`) |
| `/search` (results) and `/search/suggest` (JSON while typing) | `app/Http/Controllers/SearchController.php`; results: `app/Livewire/SearchResults.php`, `resources/views/livewire/search-results.blade.php` |
| `/find` (advanced search, pending check) | `ProtocolFormController::search()`, `app/Livewire/SearchPage.php`, `resources/views/livewire/search-page.blade.php`, `resources/views/search/field.blade.php` |
| Shared results table, search-word help | `resources/views/search/results.blade.php`, `resources/views/search/help.blade.php` |
| Text → criteria → query | `app/Services/Search/QueryParser.php`, `SearchCriteria.php`, `ProtocolSearch.php` |
| Marking matches (escaped) | `app/Support/Highlight.php` (`html()`) |
| Values offered while typing in the form and the inbox (not the search) | `app/Support/Suggestions.php` (`for()`, `keywords()`, `spellings()`, `folders()`), `app/Support/KeywordSuggestions.php` (`for()`) |
| The box of ΑΡΙΑΔΝΗ (AR05): the search → ΑΡΙΑΔΝΗ's parameters, the count asked from the server | `App\Support\Ariadne` (`enabled()`, `searchParams()`, `wordsAllowed()`, `searchUrl()`, `counts()`, `RULED`), `ProtocolSearch::exactFolder()` |
| The box's route `/search/ariadne` (`search.ariadne`, `throttle:60,1,ariadne-count`) | `app/Http/Controllers/AriadneCountController.php`, `resources/views/search/ariadne-box.blade.php` |
| The box's slot under the count line, and its script | `resources/views/search/ariadne.blade.php` (included by `search/results.blade.php`), `resources/modern/ariadne-hint.js` (Alpine `ariadneHint`) |
| Settings | `showRowsInPage`, `maxRowsInFindPage`, `minutesRefreshInterval`, `gapCheckMonths` + `gapCheckUnit` (A13), `firstProtocolNum`, `yearInUse`, `limitProtocolAccessList`, `ariadneUrl` + `ariadneSearch` (AR05) (`App\Support\SettingsCatalog`); `ARIADNE_INTERNAL_URL` in `.env` (`config/services.php`, `services.ariadne.internal_url`) |

### How it works

**The list's render** (`ProtocolList`, every load, every filter/sort click, every poll):
1. `mount($routeFilter, $routeUser)` takes the defaults from the old path (`/home/list/d/5`, `a` = all users); a query
   string (`?filter=…&user=…`, Livewire `#[Url]`) wins over the path. `normalise()` then resets anything not allowed:
   unknown filter → `''`; `who` other than `me` for non-administrators/assigners, or an unknown user id → `me`;
   `''` + `all` → `me` (the same list); `field` not in `SORTS` → `protocolnum`; `sort` not `asc`/`desc` → `asc`.
   `updated()` re-normalises and resets the page after any change from the browser.
2. `query()`: `Protocol::with('attachments','assignments')`, ordered by `etos` desc, then the chosen column (for
   `diekperaiosi` a sub-select `MIN(user_id)` of the `d` assignments), then `protocolnum` desc. If
   `ProtocolPolicy::isLimited($user)`, `ownOrAssigned($user->id)` first; then the filter for `$for` (null = everybody):
   `''` (with a chosen user: `ownOrAssigned`), `m` `ownOrAssigned`, `a` `user_id`, `d` assigned `d` and
   `diekp_date` null, `e` assigned `e`, `f` assigned `d` and `diekp_date` set.
3. `pageOf($query, showRowsInPage ?: 25)`.
4. Around it, `render()` computes: `NumberGaps::find()` (only for administrators and protocol managers, `Checks::seesGaps()`; S08: not assigners, A11: not writers nor readers),
   `DateOrder::flags()` for the `etos` of the page's rows, `Checks::listCount($user)` (same roles), `userGroups()`
   (selector: users with open `d` assignments first, with their count), `gapRows()`, the poll interval
   (`60 × minutesRefreshInterval` seconds; 0 = no `wire:poll`), `canCreate`
   (`ProtocolNumbering::userMayChooseNumber()`), the title.
5. The view: one yellow band `#numberGaps` (*Κενά στην αρίθμηση*, the first 12 numbers per year as runs of `NumberGaps::runs()`,
   each a button `.gap-jump` `data-gap-jump="year-from"` calling `goTo('number', 'from/year')` (R2za), and on
   its right `#checks-count` + link *Έλεγχοι*), or `#checks-notice` when there are no gaps but `checksCount > 0`
   (R2w). Then the pills (`FILTERS`, tooltips `FILTER_HELP`; R2zb: `o` *Εκπρόθεσμα* and `w` *Λήγουν* are `d` with the deadline
   before today / today to `DUE_DAYS` ahead, their number from `dueCounts()`: **one query, the same conditions as `query()`**, for the
   user the list is about; change both together; with 0 the pill is hidden below `md`), the selector `#list-who`, *Αναλυτικά* (Alpine,
   `localStorage` key `protocolList.detailed`, not a user preference), the pager above and below.
6. Rows: ⚠ `.date-flag` with `DateOrder::message($flag, auth()->user())`; *Χωρίς φάκελο* `.folder-flag` when
   `fakelos` is blank (R2n); assignee pills, deadline colour `deadlineTone()`; files ordered by `EmailFile::ordered()`;
   ⋮ menu (`data-action="copy"` only for `can('create')`, `receipt`).
7. «ΚΕΝΟ» rows (R2c): `gapRows()` only when the list is the whole book in number order (`filter ''`, `who me`,
   `field protocolnum`); each run from `NumberGaps::runs()` is keyed `"year:number"` of the protocol it follows (desc:
   `to + 1`; asc: `from − 1`, or for a year's first run the nearest existing number below). The button
   *Καταχώριση με αριθμό N* (`/home?num=N`) appears only if `canCreate` and the run's year is `yearInUse`. The row
   carries `data-gap="year-from"` (R2za: the target of a jump).
8. ↻ next to *Λίστα* in the top bar dispatches `list-refresh` (`resources/modern/app.js`); `refreshList()` just re-renders.
   R2z: *Ανανέωση* `#list-refresh` before ⚙ calls the same; `#list-refreshed-at` is the time of the last render (every
   render reads the list again: a refresh, the automatic one, a filter, a page), so it needs no state of its own.

**«Μετάβαση σε» (R2x, owner 2026-12-08).** The upper pager (`<x-list-pager>`) has a slot after «Σελίδα … από N»; the
list fills it with a thin separator (`.vr`) and a small form: *Αρ. ▾* / *Ημ/νία ▾* (Alpine `mode`, `localStorage` key
`protocolList.gotoMode`), a text field (the date one is a `data-date-input` field, so the date input's script expands
«9» and opens the calendar), ➜. `wire:ignore` keeps what was typed across renders. Below `md` the form hides behind a
*Μετάβαση* button. Enter or ➜ calls `goTo($mode, $value)`:
1. number: `N` or `N/YYYY` (no year: `yearInUse`). R2za (owner, 2026-12-18): first `gapTarget()`: for a user who sees
   the gaps (`Checks::seesGaps()`) and a number in `NumberGaps::find()`, the list is switched to `filter ''`, `who me`,
   `protocolnum` (desc if the field changed; an info toast says so) and the target is the protocol its «ΚΕΝΟ» row is drawn
   under (`gapRows()`' key), with `gap: "year-from"` in `list-goto`; `app.js` then scrolls to `tr.gap-row[data-gap]`,
   frames it (`.gap-row.goto-flash`: an outline, the row's green stays) and focuses `a.gap-create`. No «nearest» toast.
   Otherwise `numberTarget()` looks in `query()` (same filter, user, limit) for
   that year: the exact row, else the nearest number of that year (the lower on a tie). When the filter or user choice
   hid it but the whole list has it (within what a limited user may see), the toast says «δεν είναι σε αυτή τη λίστα»
   with a link «Εμφάνιση στα «Όλα»» to `/home/list?goto=N/YYYY`.
2. date: `DateInput::expand()` (the form's rules). A list sorted by anything but number or date is first sorted by
   number, descending (an info toast says so). `dateTarget()`: the highest `etos`/`protocolnum` of that day; none →
   the nearest earlier day's, else the nearest later day's (a warning toast names the day shown).
3. The page: the row's place in `query()->toBase()->pluck('protocols.id')` (the same ORDER BY as the page, ids only)
   ÷ `perPage()`; `setPage()`; then `dispatch('list-goto', id:)`. `app.js` waits for the row to be drawn,
   `scrollIntoView({block: 'center'})` (clear of the sticky head), adds `.goto-flash` (3 s), focuses the row's link and
   removes `goto` from the address (`?goto=` is used once).
4. `mount()` runs the same for `?goto=10600/2026` or `?goto=2026-11-10`.

**A search from the top box:** typing calls `/search/suggest?q=` after 250 ms (`search.js`, earlier request aborted;
route throttled `120,1,suggest`). `SearchController::suggest()` cuts the text to 200 characters, parses it with
`QueryParser`, returns nothing for fewer than 2 characters or empty criteria, else `ProtocolSearch::query()` limited
to `SUGGEST + 1` (6 + 1, for `more`), each subject passed through `Highlight::html()`. The script also offers the
search words (`OPERATORS`) whose name starts with the last word typed. Enter opens `/search?q=` → `SearchResults`:
`QueryParser::parseBox()`, every year unless `έτος:` is given (X05: but a bare **protocol number** is `yearInUse`'s, `SearchCriteria::$numberYear`, and comes first; `έτος:όλα` or a protocol date lifts it), `pageOf(…, maxRowsInFindPage ?: 30)`, the words not used
(`$parser->ignored`), and *Σύνθετη αναζήτηση* = `/find?` + `SearchPage::paramsFor($criteria)`.

**The query parser** (`QueryParser::tokens()`, `parse()`): words, `"quoted phrases"` (an unclosed quote takes the
rest), `op:value`, `op:"value"`. Operator names are folded (`TagList::fold`: case, accents, final ς) and looked up in
`OPERATORS`: `αρ` (`125`, `120-130`, `125/2026` also sets the year), `έτος` (`2026`, `όλα`), `ημ`/`πότε`, `ημεισ`,
`ημεξ` (a date, `a..b`, `a - b`, or `relative()`: σήμερα, χθες, εβδομάδα, μήνας, φέτος, πέρσι, `7μέρες`), `έως` (R2zb: `diekp_eos`; its relative words look ahead, `relativeAhead()`), `φάκελος`
(`κανένας` = `NO_FOLDER`), text fields (`θέμα`, `από`, `προς`, `εισ`, `τόπος`, `παραλήπτης`, `περίληψη`,
`περίληψηεξ`, `σχετ`, `λέξη`, `παρατηρήσεις`, `συνημμένο`, `αδα`; one value per field), `ανάθεση` (name or
`κανένας`), `χρήστης` (who registered it), `κενό:<field>`, `είναι:εκκρεμές`, plus English and short forms. An unknown
operator is an ordinary word; a known one with a value it cannot use is left out and reported in `$ignored`.
`format()` writes criteria back as text (`NAMES`), so `parse(format($c))` gives the same criteria; relative dates stay
relative.

**`ProtocolSearch::query($c, $user)`**: newest first; `ownOrAssigned` if limited; then AND of every condition: number /
range, `etos`, date ranges (`DATE` columns), folder (`whereFolder()`: an exact code in any spelling via `FolderCode`,
else codes starting with it or whose code + description contain all its words, plus `LIKE`), text fields
(`contains()`), `sxetiko` numbers matched whole by `REGEXP`, empty fields, attachment conditions all on **the same**
attachment, assignee / registrar by id or name (`LIKE`; an unknown name gives no results), free words (`anyField()`:
any text field, the folder, an exact folder code, an attachment's name or ΑΔΑ, or the number `125` / `125/2026`), and
pending (`fakelos` blank or `thema LIKE %εκκρεμοτητ%`).

**The advanced search** (`SearchPage`, `/find`): every field is `#[Url]` (bookmarkable); the year is pre-filled with
`yearInUse` when the address has none (`yearPrefilled`), cleared = every year. `criteria()` validates the fields
(errors on the field, no search), expands short dates (`DateInput::expand`), and parses *Οπουδήποτε* (`w`) with
`QueryParser`: a field filled in on the form wins over the same thing typed; a typed year wins over the pre-filled one;
a typed protocol date clears a pre-filled year; the assignee/registrar menus win over `ανάθεση:` / `χρήστης:`;
*Ολόκληρες λέξεις* (`whole`) prefixes every text and word with `=`. `quickDate()` fills the dates from
`QUICK_DATES` and clears the year. `pendingCheck()` resets every field except the year and the protocol dates, so
`onlyPendingRange()` can say «Καμία εκκρεμότητα …» (`rangeText()`) when the result is empty; the badges come from
`ProtocolSearch::pendingReasons()`.

**Suggestions** in the protocol form and the inbox (not the search box): `Suggestions::for()` (datalists from the
latest `rowsToSearchGiaSimplirosi` protocols, `rowsToShowGiaSimplirosi` values each), `keywords()`, `spellings()`,
`folders()`; `KeywordSuggestions::for()` offers keywords for an e-mail being registered (Z41: it first reads the
subject, the text and the file names as Unicode NFC, because a Mac sends them decomposed (NFD) and the words were cut
at each accent, «βεβαι» for «βεβαίωση»; `KeywordSuggestionsTest::test_a_name_from_a_mac_gives_the_same_words`). All
of them respect
`isLimited()` through `ownOrAssigned`.

### The box of ΑΡΙΑΔΝΗ (AR05)

Owner, 2026-12-08. Under the results' count line (`#search-count`), on `/search` and `/find`, also when nothing was found
here:

> Στο αρχείο **ΑΡΙΑΔΝΗ** (παλαιά έτη) βρέθηκαν επίσης **23 πρωτόκολλα** (2015: 9 · 2016: 14). [Αναζήτηση στην ΑΡΙΑΔΝΗ ↗]

«επίσης» only when ΘΗΣΕΑΣ found some (`found > 0`); «βρέθηκε 1 πρωτόκολλο» for one; the years oldest first. The button
(`#search-ariadne-open`) opens the same search in ΑΡΙΑΔΝΗ in a new tab (`target="_blank" rel="noopener"`), limited to
the detached years. **No box** at all when ΑΡΙΑΔΝΗ finds nothing, does not answer, or cannot run the search.

**When the slot is drawn** (`Ariadne::searchParams($criteria, $ignored)`, called by `SearchResults` with
`$parser->ignored` and by `SearchPage` with none, only after a search): `Ariadne::enabled()` — the setting
`ariadneSearch` is `'1'` (off by default), `ariadneUrl` is an http(s) address, and `DetachedYears::hidden()` is not
empty (a year being locked, `lock_requested`, is still ΘΗΣΕΑΣ's) — and the search maps to ΑΡΙΑΔΝΗ's `/search`
parameters (`q`, `year`, `from`, `to`, `folder`, and always `years` = the hidden years, comma-separated):

| Criterion | ΑΡΙΑΔΝΗ |
|---|---|
| free words (`words`) | into `q`; a leading `=` and a phrase's quotes dropped (ΑΡΙΑΔΝΗ finds each word from its start, AND). A number word `125` or `125/2019` as it is (ΑΡΙΑΔΝΗ reads it as a number or a word, as ΘΗΣΕΑΣ) |
| a text field (`θέμα:`, `από:`, `αδα:` …, every one but `συνημμένο:`) | its words into `q`: found in **any** field there (broader; the count still equals the button's page). Only field text that looks like a number (`σχετ:5/2019`, `θέμα:125`): no box (it would be a protocol number there) |
| `συνημμένο:` (attachment name) | no box |
| `αρ:` a number or a range | no box (AR01c's notice already links an exact number of a detached year) |
| `έτος:` | a detached year → `year`; a year still in ΘΗΣΕΑΣ → no box. **The advanced search fills in `yearInUse`**: no box until the year is cleared (or set to a detached one) |
| `ημ:` / `πότε:` (protocol date, relative ones too) | `from` / `to` as `Y-m-d`; a range that touches no detached year → no box |
| `ημεισ:`, `ημεξ:` (incoming / outgoing dates), `έως:` (the deadline) | no box |
| `φάκελος:` | exactly one folder of the list (`ProtocolSearch::exactFolder()`, «φ1.1» → «Φ.1.1») → `folder`; a prefix, a description or `κανένας` → no box. ΑΡΙΑΔΝΗ matches the code exactly: older spellings of a code there are not counted |
| `κενό:`, `ανάθεση:`, `χρήστης:`, `είναι:εκκρεμές` (and the advanced search's menus, the pending check) | no box |
| a part not used (`$ignored`) | no box |
| final checks (`wordsAllowed()`) | at most 200 characters and 12 words (FTS signs dropped, folded), and **the last part of each word at least 2 characters**: ΑΡΙΑΔΝΗ's index splits «Υ.Α.» into «υ», «α» and matches the last part as a prefix, so «Υ.Α.» or a 1-letter word gives no box. A year alone (nothing in `q`, `from`, `to`, `folder`) → no box |

Every public property of `SearchCriteria` is listed in `Ariadne::RULED`; a criterion added later without a rule gives
no box, and `AriadneSearchParamsTest::test_every_criterion_has_a_rule` fails until it gets one.

**How the box arrives** (the results never wait for ΑΡΙΑΔΝΗ; the page's render makes no network call):
1. The slot `<div id="search-ariadne" wire:ignore wire:key="ariadne-…" x-data="ariadneHint" data-url="/search/ariadne?…&found=N" hidden>`
   is drawn with the results. The key is the parameters + ΘΗΣΕΑΣ's total, so paging or sorting the same search keeps
   the box and asks nothing again.
2. `ariadne-hint.js` `fetch`es `data-url` (same origin; the CSP is unchanged) and puts the answer's HTML in the slot only
   on a 200; anything else (204, an error, offline) leaves it hidden, silently.
3. `AriadneCountController` (signed in, `throttle:60,1,ariadne-count`): `enabled()` again, then the parameters checked
   again (only `q`, `year`, `from`, `to`, `folder`, `found`; each a string; `q` through `wordsAllowed()`; `year` a
   hidden one; real `Y-m-d` dates; `folder` ≤ 50 characters; `found` digits; `years` always the hidden years, whatever
   the address says). Wrong → 204 with no call.
4. `Ariadne::counts()` asks ΑΡΙΑΔΝΗ's `/search/count` **from the server** (the contract: [ARCHIVE.md](ARCHIVE.md#the-searchcount-contract-ar05))
   at `ARIADNE_INTERNAL_URL` if set (http(s)), else `ariadneUrl`: GET, `connectTimeout(0.5)`, **`timeout(1)`**, no
   redirects, `Accept: application/json`, User-Agent `thiseas-ariadne-count`, the body read streamed and capped at 16 KB.
   Any status but 200, a larger body, not JSON, `format` ≠ 1, `ready` / `complete` not `true`, or `years` not a map of
   4-digit years to integers ≥ 0 is a failure.
5. **Cache:** a good answer is kept 5 minutes (`ariadne:count:<sha1(address|parameters)>`). **Down flag:** on any
   failure `ariadne:down` is set for 60 s (no call at all until then, cached answers neither) and one `Log::info('ARIADNE count unavailable', ['reason' => …])`
   is written, never with the search words. A failure is not cached.
6. Only the hidden years are kept (and only `year` if one was asked), years with 0 left out; none → 204; else 200 with
   `search/ariadne-box.blade.php` and `Cache-Control: no-store`.

**The box = the button's page:** the count is ΑΡΙΑΔΝΗ's own count for exactly the parameters the button opens
(`Ariadne::searchUrl($params)`, with `years`), so the two agree; the button always uses `ariadneUrl` (the browsers'
address), never `ARIADNE_INTERNAL_URL`. It can differ a little from what ΘΗΣΕΑΣ's own matching would find in those
years: ΑΡΙΑΔΝΗ matches words from their start and in any field, has no attachment names, and matches a folder code
exactly (the setting's help says so for the words).

**Every user** gets the box, limited users (*Περιορισμός λίστας*) too (owner, 2026-12-08): ΑΡΙΑΔΝΗ has no sign-in and
everyone may read it, so its counts are not limited to `ownOrAssigned` (an exception to «Limited users» below).

### The rules the code keeps (tests check them)
- **A search uses at most `QueryParser::MAX_TEXT` (500) characters and `MAX_WORDS` (12) words**; the rest is listed
  under «Δεν χρησιμοποιήθηκαν» (Z17c: thousands of words, by a link, kept PHP and MySQL busy); `ProtocolSearch::allCodes()`
  runs once per request (`once()`) (`AccessAndLimitsTest::test_a_search_uses_at_most_a_few_words`).
- *Περιορισμός λίστας*: `isLimited()` is true only with `limitProtocolAccessList` on and role writer or reader. Then
  the list (every filter), `/search`, `/search/suggest`, `/find`, the registrar filter and `Suggestions::*` return only
  `ownOrAssigned` protocols. The ⚠ explanation names a neighbour only if the viewer may see it. Missing numbers are not
  limited (numbers only). (`test_limit_setting_applies_to_every_filter`, `test_the_explanation_hides_protocols_the_user_may_not_see`,
  `test_limited_writers_only_find_their_own_or_assigned_protocols`, `test_the_registrar_filter_keeps_the_access_limit`,
  `test_suggestions_are_few_marked_escaped_and_only_what_the_user_may_see`)
- Only administrators and assigners choose another user or everybody; a writer's `who` falls back to `me`
  (`test_assigners_see_another_users_or_everybodys_list_writers_never`).
- Sorting only by `SORTS` keys; anything else falls back, never reaches SQL (`test_sorting_by_any_column_and_bad_values_fall_back`).
- The path gives defaults, the query string wins (`test_query_string_wins_over_the_old_path`); a page past the end shows
  the last page (`test_a_page_beyond_the_last_shows_the_last_page`); rows per page follow `showRowsInPage`.
- Gap rows only in the whole list by number, in number order, both directions; the register button only for users who
  may choose the number, for `yearInUse` (`NumberGapsTest::test_missing_numbers_are_rows_in_the_list`,
  `test_ascending_row_for_a_run_starting_at_the_start_number`, `test_banner_is_hidden_without_gaps_and_for_readers`);
  one band with the checks' count (`IntegrityChecksTest::test_one_band_when_there_are_missing_numbers`,
  `test_the_gaps_are_not_counted_twice_in_the_list`).
- Text matching: `LIKE` under the column collation `utf8mb4_general_ci` (`config/database.php`, D05), so case,
  Greek accents and final ς do not matter; `%`, `_`, `\` typed by the user are escaped by `ProtocolSearch::like()`
  (`test_text_fields_match_part_of_the_text_without_case_or_accents`, `test_percent_and_underscore_are_plain_characters`).
- `=value` (or *Ολόκληρες λέξεις*): `REGEXP_LIKE` with `wordPattern()`: no letter, digit or combining mark next to it;
  accents by `VARIANTS` and `\p{M}*` (the regexp does not fold them) (`test_whole_words_and_numbers`).
- Related numbers are matched whole (`12` ≠ `112`, `5/2012`) (`test_related_numbers_are_matched_whole`).
- Highlighting escapes the text and the terms first, marks folded matches with `<mark><strong>`, strips a leading `=`
  (`test_highlight_ignores_case_and_accents_and_escapes`); the results table prints only `Highlight::html()` output raw.
- `parse(format($c))` round-trips (`QueryParserTest::test_format_and_parse_give_the_same_criteria`); unknown operators
  are words, bad values are reported (`test_unknown_operators_are_words_and_wrong_values_are_reported`).
- The pending check keeps only the year and the dates (`test_pending_check_button_keeps_only_the_year_and_the_dates`).
- AR05, the box of ΑΡΙΑΔΝΗ: searches ΑΡΙΑΔΝΗ can run map to its parameters, the others give no slot
  (`AriadneSearchParamsTest::test_searches_ariadne_can_run_are_passed_on`, `test_searches_ariadne_cannot_run_give_no_box`,
  `test_every_criterion_has_a_rule`); drawing the page asks nothing (`AriadneBoxTest::test_the_quick_search_draws_the_slot_without_asking_ariadne`,
  `test_the_advanced_search_has_the_slot_only_without_the_prefilled_year`); the route re-checks its parameters and asks only
  the hidden years (`test_wrong_parameters_ask_nothing`); limited users get it (`test_a_limited_user_gets_the_box`); at
  most a second, no redirects, the answer checked, a failure marks ΑΡΙΑΔΝΗ down for a minute, an answer kept 5 minutes,
  the server's own address asked and the browsers' opened (`AriadneCountTest`).
- «Μετάβαση σε» (R2x) finds rows only through `query()`, so the filter, the chosen user and *Περιορισμός λίστας* hold;
  the «Όλα» link is offered only when the whole list the user may see has the number; anything but a number (`N`,
  `N/YYYY`) or a date is refused with a message (`ListGotoTest`).

- **The senders' names (FR03, [SENDER-NAMES.md](SENDER-NAMES.md)):** a word, and *Αρχή έκδοσης*, also match a listed sender by its designated name
  (`SenderNames::orListed()` next to `contains()`); the result then shows the name under the sender (`.sender-name`).

### Before changing it
- **Performance:** `ProtocolList::render()` runs on every load, click and auto-refresh poll for every open list.
  It runs `NumberGaps::find()` (all numbers of each year in the checks' period, `CheckPeriod`, A13), `DateOrder::flags()` (all
  dates of each numbering year on the page), `Checks::listCount()` (the checks' period of rules, 6 months by default since A13) and `userGroups()`. Anything
  added there multiplies by users × polls; measure on a book-sized dataset and keep it per year or per range.
- **«Μετάβαση σε» counts the rows** by plucking the ids of the whole filtered list (one query of ids, on a click, not
  on polls). If `query()`'s ORDER BY changes, the jump follows it; keep the last tie-breaker unique (`etos`,
  `protocolnum`), or the page the jump computes and the page shown may differ.
- **The sort whitelist:** `orderBy($this->field)` is safe only because `normalise()` limits `field` to `SORTS` (and
  `sort` to asc/desc). A new sortable column goes in `SORTS` and gets a header in the view; never sort by a raw value.
- **Limited users:** any new query that lists protocols (a filter, a search condition, a suggestion, a count naming
  protocols) must apply `ownOrAssigned` when `ProtocolPolicy::isLimited()`; a message about another protocol must check
  `Gate::forUser($viewer)->allows('view', …)` as `DateOrder::message()` does. Add a limited-writer test. (The box of
  ΑΡΙΑΔΝΗ is the one exception, by the owner's decision: it counts ΑΡΙΑΔΝΗ's protocols, which everyone may read.)
- **The box of ΑΡΙΑΔΝΗ (AR05):** a new criterion of `SearchCriteria` or a new operator needs a rule in
  `Ariadne::searchParams()` and a name in `Ariadne::RULED` (passed on only if ΑΡΙΑΔΝΗ's `/search` can run it exactly
  enough, else no box). Keep the page's render free of network calls: ΑΡΙΑΔΝΗ is asked only by `/search/ariadne`, after
  the results. Keep the count and the button on the same parameters. Never wait longer than ΑΡΙΑΔΝΗ's own budget
  (0.8 s) plus a little: a slow ΑΡΙΑΔΝΗ must cost no PHP worker more than a second.
- **Escaping/highlighting:** keep user text out of `LIKE` patterns except through `like()`, out of `REGEXP` except
  through `wordPattern()` or a digits-only value (`sxetiko`). In Blade, `{!! !!}` only for `Highlight::html()`;
  `suggest`'s `html` is rendered with `x-html`, so it must stay `Highlight` output.
- **The query parser's prefixes:** a new operator goes in `OPERATORS` (folded key), `NAMES` (if `format()` writes it),
  `hint()`, `resources/views/search/help.blade.php` and `OPERATORS` in `resources/modern/search.js`; a new name may
  turn a word users type today (`x:`) into an operator. Keep the round-trip test passing and extend `paramsFor()` if
  the advanced screen has no field for it.
- Changing `DateOrder` also changes the form's warning and the `/checks` rule; changing `NumberGaps::find()` changes
  the list's band and rows (see [CHECKS.md](CHECKS.md)). The two search pages share `search/results.blade.php`.

### Tests
- `tests/Feature/ProtocolListTest.php`: filters, old addresses, user selector, limit, sorting, pager, ⚠ and folder
  flags, row actions, detailed view, title and ↻. `tests/Feature/ListGotoTest.php`: «Μετάβαση σε» (R2x), a gap's row (R2za).
- `tests/Feature/NumberGapsTest.php`: `find()`, the band, gap rows and their button, the settings.
- `tests/Feature/SearchTest.php` (`/find`, `ProtocolSearch`), `tests/Feature/SearchWhenAndWhoTest.php` (relative dates,
  registrar, quick dates), `tests/Feature/GlobalSearchTest.php` (box, `/search`, `/search/suggest`),
  `tests/Unit/QueryParserTest.php`, `tests/Unit/KeywordSuggestionsTest.php`.
- `tests/Feature/AccessControlTest.php` (the limit elsewhere), `tests/Feature/DateOrderTest.php`,
  `tests/Feature/IntegrityChecksTest.php` (the list's band and count).
- AR05: `tests/Feature/AriadneSearchParamsTest.php` (the mapping), `AriadneCountTest.php` (the call, `Http::fake`),
  `AriadneBoxTest.php` (the route, the box's texts, the slot); `DetachedYearsLinksTest` (the notes, singular for one year).
- e2e: `e2e/tests/protocol-list.spec.js`, `list-goto.spec.js` (R2x), `list-gap-jump.spec.js` (R2za), `search.spec.js`, `global-search.spec.js`, `search-when-who.spec.js`,
  `ariadne-search.spec.js` (AR05: ΑΡΙΑΔΝΗ unreachable → no box, in CI; the box from a `page.route` answer, skipped
  without a detached year; the evidence against a real ΑΡΙΑΔΝΗ only with `ARIADNE_E2E`).

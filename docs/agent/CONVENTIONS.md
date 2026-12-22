# Conventions

Last update: 2026-12-22 14:14 (X05: typed protocol numbers); 2026-12-22 13:15 (R5zx: a date field and the field beside it); 2026-12-14 14:09 (P19: every command English); 2026-12-14 13:42 (P18: the scheduled commands English too); 2026-12-14 10:43 (P17: terminal output English, TwoLanguageException); 2026-12-11 00:25 (Z43 docs audit: stored file names through FileNames, Z41; GR01: the Greek manual is the exception to English docs, both editions and public/manual in the same PR); 2026-12-10 05:41 (Z33/Z35: untrusted requests — SafeBack, 18-digit route ids, string-only values, env() only in config); 2026-12-08 12:25 (R5za: task IDs with two letters after R5z; RD01: the README is a front page; S08: role rules through Roles::writes / assigns / managesProtocols; Z14: update-manual, docs-audit, Task documents check; Z12: the close-task skill; K01)

How code and documents are written in this repository, and why. The working rules (branches, PRs, evidence, the
hard rules on real data) are in [`CLAUDE.md`](../../CLAUDE.md) and are not repeated here.

## Code

- **One write path per thing.** Protocols are saved only through `ProtocolWriter` (the form, the inbox, tests and
  scripts alike); its result (`SaveResult`) carries messages and warnings. A failure after the protocol is saved is a
  warning on it, never «register it again».
- **Check permissions on the server, every time.** Hiding a button is not a check. Livewire: `boot()` (or the
  action itself) re-checks the role; ids and flags the browser must not change are `#[Locked]`. Every list, export,
  printout, suggestion or count of protocols respects `ProtocolPolicy::isLimited()` (`scopeOwnOrAssigned`).
- **Roles by what they may do, not by name** (S08, five roles): a rule about protocols asks `Roles::writes()` (all but
  the reader), `Roles::assigns()` (Διαχειριστής, Υπεύθυνος Πρωτοκόλλου, Αναθέτων) or `Roles::managesProtocols()`
  (Διαχειριστής, Υπεύθυνος Πρωτοκόλλου); an administration page asks for `Roles::ADMIN` alone. A list of names
  forgets a role. A role row is found by its name, never by its id.
- **Escape first, then mark.** Users' text is escaped before any highlighting or formatting (`Highlight::html`,
  notifications that turn back only bare tags, the notepad). Blade `{!! !!}` only on such prepared HTML.
- **A typed protocol number** goes through `App\Support\ProtocolNumber::parse()` (X05, owner): `125` is the current year's
  (`yearInUse`), `125/2025` another's. Never ask the user for the current year.
- **Dates**: work with `CarbonImmutable` (`DateOnly` cast, `Protocol::dateOf()`); typed dates go through
  `DateInput::expand()` (`9`, `9/4`, `09/04/2026`); the format shown is `d/m/Y`; times are Europe/Athens
  (`APP_TIMEZONE`).
  On a page: `<x-date-input>` directly in a `.row`'s column (it gets the width the control needs), `beside-date` on the
  field next to it (R5zx; `date-control.spec.js` checks every page: a new page with a date goes in its list).
- **Greek text**: comparisons that must ignore case and accents use MySQL's collation in queries and
  `TagList::fold()` in PHP; never `strtolower` alone. Stored file names go through `FileNames` (Z41): `clean()`
  (Unicode NFC, no dot or space at the end), `fit()` (255 bytes per name and at most 160 characters for the whole
  stored path; a shortened name ends in `~` + a mark of the name), `available()` (never overwrites; a path in other
  capitals counts as taken). Two paths are the same file when `FileNames::sameOnWindows()` says so. A query on a name
  or path ignores capitals (the collation): compare exactly in PHP after it (PITFALLS, «The database ignores
  capitals»).
- **Settings**: a user-facing setting is defined once in `SettingsCatalog` (label, help, validation, section) and read
  with `Config::getConfigValueOf()`; deployment values live in `.env` / `config/*.php`. Document both in
  [SETTINGS.md](../SETTINGS.md).
- **Audit**: models that matter use `Audited`; a write that bypasses model events (`DB::table`, mass `update()`,
  `saveQuietly()`) calls `AuditLog::record()` itself when a user did it. Replace related rows one by one (delete what
  went, update what changed, create what is new), not delete-all-and-recreate.
- **Throttles**: `throttle:N,1,<prefix>` with a prefix of its own (without one, all throttled routes of a user share
  one bucket).
- **Requests are untrusted** (Z33, Z35): never `back()`, `redirect()->back()` or `url()->previous()`, which follow the
  Referer even to another site; use `App\Support\SafeBack` (`RedirectBackTest` scans `app/`). A route id is
  `->where('<id>', '[0-9]{1,18}')`: a longer number does not fit an `int` (a TypeError, 500). A query or form value is
  used only when it `is_string()` (a list such as `q[]=…` must not reach the code). `.env` is read only in
  `config/*.php` (`config()` everywhere else): `env()` in `bootstrap/app.php` or a middleware runs before `.env` is
  loaded (C41: `config/trustedproxy.php`, `TrustedHosts`).
- **No new dependencies** without the owner. Updates stay within the allowed versions unless the owner agrees.
- **Comments say why**, with the task ID that decided it, e.g. `// R2w (owner, 2026-11-28): one band …`, so the
  report can be found. User-facing texts are Greek; code, comments and docs are English, except `README.md` and the
  manual's Greek edition (`docs/manual/el/`, its words from [GLOSSARY-EL.md](GLOSSARY-EL.md), GR01).
- **Terminal output is English** (P17, owner 2026-12-14): `ops.sh`, `dev.sh` and every artisan command they call print
  English (lines, descriptions, argument help). A Greek screen label the operator must find stays Greek inside «…»
  (`Check: sign in, «Λίστα», …`); the names ΘΗΣΕΑΣ / ΑΡΙΑΔΝΗ and folder codes (`Φ.12`) too. A service failure shown both
  on a page (Greek) and in a command (English) is a `App\Exceptions\TwoLanguageException($greek, $english)`; the command
  prints `TwoLanguageException::english($e)`. Stored data (a backup's, restore's or year package's error) stays Greek, also where a command prints it (owner, 2026-12-14, question 21). `ConsoleEnglishTest`
  checks the scripts and the commands they call; P18 added the scheduler's jobs (taken from the schedule) and `users:reset-2fa`; P19 every `App\` command and every shell script (a service message both a page and a command show: Greek + English, e.g. `PackageChecker` `problems` / `problems_en`, `FolderMerge` `error` / `error_en`).
- **No model names or IDs** in commits, PRs or code.

## Tests

- A behaviour change comes with a PHPUnit test; a screen change with a browser test (`e2e/tests/*.spec.js`) and, for
  the evidence, `EVIDENCE=<ID> ./dev.sh e2e <spec> -g "<name>"`.
- A bug found by review gets a test that fails without the fix (check it by putting the old code back briefly).
- Never weaken or skip a test to make CI green; a test that documents a known bug is named `known_bug_*` until the
  fixing task replaces it.
- Test data is invented (factories, `DevSeeder`); never real names, addresses or files.
- Saving in tests: `$this->saveProtocol($user, $fields, $protocol)`, `saveErrors()`, `assertSaveForbidden()`
  (`FeatureTestCase`).

## Documents

The whole closing procedure (documents, PR, CI, review, merge) as one checklist: the `close-task` skill,
[`.claude/skills/close-task/SKILL.md`](../../.claude/skills/close-task/SKILL.md) (Z12); the manual with `update-manual` (both editions and the rebuilt `public/manual` in the same PR: GR01, W04), a
sweep of all documents with `docs-audit` (Z14). CI's *Task documents* check enforces the task's own documents.

- **Task IDs:** area letter(s), the area's number, one letter (`R5q`); once the 26 letters are used, two (`R5za`,
  R5za). CI's *Task documents* check reads the ID from the branch `task/<ID>-<slug>`.
- Each task: a report `docs/reports/<ID>.md` (what was asked, what was there, what changed, how it was verified,
  owner actions), and in the same PR: `tasks.toml` (status, pr), `python3 docs/plan/tools/pert.py`, HANDOFF (state +
  task log), OWNER-TODO (try-it step, `Last update:`), and the area's guide.
- Date stamps for the owner and for agents include the Greek time: `2026-11-29 01:45`
  (`TZ=Europe/Athens date '+%F %H:%M'`).
- `README.md` (Greek) is the repository's front page (RD01): what it is, features, links to the manual and the
  guides, a short Docker quick start that must match `docs/manual/sysops/install.md`; install details live in the
  manual. Its licence section changes only with `LICENSE`, `NOTICE`, the about page and `LicenceTest`.
- The owner reads OWNER-TODO and the reports: plain English, short, no jargon; Greek screen labels in italics.

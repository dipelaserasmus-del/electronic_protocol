# Pitfalls

Last update: 2026-12-23 22:52 (Z64: a browser test that counts on the mailbox); 2026-12-23 02:34 (Z63: Batch 26); 2026-12-22 19:03 (Z62: guards a filtered test run misses); 2026-12-22 15:42 (Z61: a shallow clone, a port taken in CI); 2026-12-22 13:47 (R1zd: pop-ups no browser test sees); 2026-12-22 12:05 (Z60: brackets after a Blade directive, markers inside a heading); 2026-12-21 22:46 (Z59: no CI on a conflicting PR, the tracker's lost comma, root-run artisan and compiled views); 2026-12-17 10:49 (the schema page after a migration); 2026-12-17 07:47 (F11: the mirror-sync line); 2026-12-16 19:05 (Z56: a cancelled run's red summary, an apt mirror mid-sync, Docker's docs from the sandbox); 2026-12-16 12:20 (P21: tests never read the dev server's disk report; a settings part's key only on its first setting); 2026-12-15 01:31 (Z50: the test container's memory_limit, big test data in pieces); 2026-12-12 21:27 (Z46 docs audit); 2026-12-12 16:39 (R5zk: unique keys inside the numbering, MOVE of a missing UID); 2026-12-12 12:22 (R5zj: the scheduler's mutexes shared by two stacks, webklex and BODY.PEEK, two PHPUnit runs at once); 2026-12-11 13:26 (P16: the local disk's 0700 folders and ops.sh on the host); 2026-12-11 12:59 (Z45: the browser tests in parts, the @scheduler tags); 2026-12-11 11:17 (P15: the scheduler's start waits for vendor/); 2026-12-11 09:14 (Z44: `set -euo pipefail` and an optional line in `.env.real`); 2026-12-11 01:32 (V07: the debug bar removed, the Z29 entry says so); 2026-12-11 00:25 (Z43 docs audit: parallel sessions take the same task ID; one rule for tests that fail now and then; merging master, never one side of a document whole (V06); the cloud sandbox's known failures (X03/Z40/P13); GreenMail 2.1.17 garbles 8-bit headers (V05); a directory listing has no fixed order (Z41); wire:ignore on HTML a script fills (X03 review); npm of the official `node:26` image (V03/V05); the year archive streams through Sealed::readable() since Z38); 2026-12-10 19:58 (Z41: the database ignores capitals in attachments.savedPath and name); 2026-12-10 19:48 (Z40: waitForURL on the address already open); 2026-12-10 16:40 (Z39: the inbox's pane shows the e-mail in focus, else the one in the middle of the screen: a test that clicks in a pane after a reflow gives the e-mail the focus first); 2026-12-10 14:16 (P13: a junction is a link in WSL, `cp -rL`); 2026-12-10 14:02 (P12: artisan's errors go to stdout); 2026-12-10 05:41 (Z36 docs audit: the raw-query and `dev.sh reset` entries once each); 2026-12-10 05:28 (Batch 18: never `nginx-reconnect.test.sh` from a worktree; `./dev.sh reset` and root-owned seeded folders; `refreshApplication()` and Vite; no DDL in a feature test; the remember-limited provider); 2026-12-10 03:20 (Batch 18: two `./dev.sh test` at once; parallel Playwright runs; a raw query on `protocols` and the hidden years' allow-list); 2026-12-09 22:40 (Z29: the debug bar in documents with their own CSP; x-intersect:leave during a redraw; flaky ≠ random); 2026-12-09 16:11 (Z27: my.cnf needs a restart of db); 2026-12-09 14:26 (Z26: scheduler tests and the working hours); 2026-12-09 13:08 (P09: a script that `git pull`s itself); 2026-12-08 21:40 (R5zb: the browser tests run in Firefox too for tests tagged `@firefox`; a Bootstrap modal ignores a close during its fade-in; Livewire tests share one signed-in user); 2026-12-08 14:10 (Z25: new code in the scheduler before `migrate`, `SchemaGate`; a refusal implements ShouldntReport); 2026-12-08 13:45 (P06: a .cmd started from PowerShell 7 cannot autoload Windows PowerShell modules; the full-backup converters re-read the backup format in Python and PowerShell: keep them in step; CRLF, PowerShell 5.1); 2026-12-08 12:01 (R7f: Livewire copies mount() parameters into same-named public properties; its temporary file touches its path in tests; data that must outlive concurrent requests not in the session); 2026-12-08 10:57 (R2x: a Greek character right after a PHP variable in a string; 2026-12-08 17:10 (AR05: the contract's files copied byte for byte into ariadne; `localhost` inside the app container; `dev.sh e2e` passes only the env vars it names; `Http::preventStrayRequests()`; `page.route` sees only the browser's calls; a faked response's body read twice); 2026-12-08 09:30 (Z24: the AR01a entries on a copied vendor/ and on a git merge's stale files merged into «Testing from a worktree» and «Edited files stay old inside the container»); 2026-12-07 17:35 (AR01b: an audit entry of a frozen year breaks its digest; trait helper names; AR01c: Protocol's global scope and its bypasses; NOT EXISTS with IS NULL, never NOT IN; DetachedYears is memoised (forget()); a manifest's FORMAT stays 1; the raw-SQL allow-list; AR01a: a copied vendor/ needs dump-autoload; a git merge leaves stale files in the container; a list rebuilt on «change» loses the click); 2026-12-07 12:56 (AR00: SQLite FTS5 does not fold Greek; an immutable read-only SQLite; PHPUnit for a worktree in a one-off container; TH01: the cloud sandbox stops dockerd between commands; public/build built on the host; R7c: IMAP folder paths in modified UTF-7, GreenMail's preload of a subfolder; Z21: the cloud sandbox's npm certificate goes to the image build as a secret; RD01: PW_CHROMIUM in the sandbox; R6u: encrypted backup files are read through a stream wrapper gzopen and ZipArchive cannot use; N08: the real copy shares public/build, rebuilt only at a container start; N07: the Playwright container draws no bold Greek in Chromium; a contenteditable is tested in WebKit too; R6v: PHPUnit and a branch app in the same worktree share storage/framework/down; R6x: a killed `withoutOverlapping` job keeps its lock up to its expiry, and the scheduler skips it silently; R6s: a restore cannot be tested inside a transaction; the 503 page reloads a browser tab by itself; R6t: a new container needs `up`, not only `git pull`; R6q: a feature run by the scheduler needs a scheduler container of your own when testing from a worktree; a `.first()` row check after a click can match an older row; R6p: the dev nginx keeps an old config until reloaded; `Storage::put()` onto a folder fails silently; the scheduler runs as www-data; A13: `LegacyExportTest` keeps its rows: remove the settings it writes; Z18: PHP drops files past 20 a request, nginx/PHP headroom over the file limit, the upload throttle counts requests, empty env values read as 0, parallel sessions' OWNER-TODO step numbers, old assets in browser tests; V03: markpdf kept only as the fail-over, its pin; Node from the official image; S06: worktree caches and own app container; 2FA codes in tests; 2FA keys depend on APP_KEY; Z17a: listeners run twice in feature tests; Z16: no CI during a GitHub Actions outage; R1w: `wire:model.change` sends nothing by itself; HD01: the inbox's envelopes change with the date; R1u: the folder question only with attachments, a subject always; Z15: macOS on Intel only; R1t: a new protocol without a folder is asked about first; Z13: VAR=x before a function on macOS sh; the Intel macOS leg; Z11: `gh pr checks --watch` right after a push; P02; R1s: CI is Chromium only; Safari's legend; testing from a worktree)

What has cost time before, one item each: the symptom, then what to do. Add a line when something new bites.

## Environment (the owner's Fedora PC, Docker Desktop)

- **New code runs in the scheduler before `migrate` (Z25).** The `scheduler` container picks up new code on its next
  minute (a bind mount, a new `schedule:run` process each minute), while the database waits for `migrate`: a job using
  a new table failed every minute, ~1,100 stack traces in 17 hours on the owner's two copies. A new scheduled job that
  uses the database gets `->when($databaseReady)` in `routes/console.php` (`SchemaGate`), and code that runs on every
  process (a provider's `boot()`) reports a database error only when `SchemaGate::ready()`. The demo (8080) and the
  real copy (8081) also share `storage/logs`: their entries are told apart by `development.` / `real.`.
- **A refusal shown to the user is not a fault to log (Z25).** An exception that renders a 4xx (`YearDetached`) also
  reaches the log as an ERROR with a stack trace unless it `implements ShouldntReport`; a Livewire `exception()` hook
  that stops it is not enough for the controllers that throw it too.

- **A scheduled job stops running without a word (R6x).** A `withoutOverlapping()` job killed by a container restart
  keeps its mutex until it expires (`backups:full`: 12 hours), and `schedule:work` just skips it: no log line, the full
  backup stays *Σε αναμονή*. `schedule:list` shows *Has Mutex*. The scheduler container now runs
  `schedule:clear-cache` before `schedule:work` (`docker/app/scheduler-start.sh`, which also waits for `vendor/`, P15:
  the code folder is mounted, so on a new server the libraries arrive only with `composer install` after `up`); any new
  scheduler-like container needs the same.

- **More than 20 files in one upload: the rest vanish (Z17e).** PHP's `max_file_uploads=20` drops every file past the
  20th of one request, without an error. The protocol form's `send(files)` sends batches of at most 20 files and
  `max_kb`; keep any new multi-file upload under that too.
- **A file of exactly the limit is refused (Z17e).** nginx's `client_max_body_size` and PHP's `post_max_size` count the
  whole request, packaging included: they need headroom over the largest file (66m / 66M for 64 MB). Change
  `config/attachments.php`, `docker/php/local.ini` and `docker/nginx/conf.d/app.conf` together.
- **The upload throttle counts requests (Z17b, Z17e).** Livewire's upload endpoint has `throttle:20,1,livewire-upload`:
  one request per file uses it up after 20 small files; batch them.
- **An empty `.env` value turns a limit off (Z17a).** `LOGIN_MAX_PER_IP=` reads as `''`, and `(int) ''` is 0, which
  means «off». Read numbers as `is_numeric(env('X')) ? (int) env('X') : default` (`config/auth.php`).
- **Edited files stay old inside the container.** Docker Desktop's file sharing can keep a file that was replaced
  with a new inode (`sed -i`, `cp` + `mv`, a git merge: AR01a) stale in `ep-dev-app`, so tests run old code. Prefer in-place edits; after
  `sed -i` or a merge, compare `md5sum < file` on the host with `docker exec ep-dev-app sh -c "md5sum < /var/www/html/<file>"`,
  and if they differ, move the file away and back (`mv f f.tmp && mv f.tmp f`). A test that «cannot extend final class» after
  removing `final` was this.
- **The dev nginx can serve with an old config (R6p).** A long-running `ep-dev-nginx` keeps the rules it started with:
  `security-headers.spec.js` then fails (`/build/.source-hash` 200 instead of 404) although `nginx -T` shows the new
  file. `docker exec ep-dev-nginx nginx -s reload`.
- **A new container needs `up`, not only `git pull` (R6t).** The owner's *Update* task is `git pull`; a service added
  to the compose files (R6p's `scheduler`) does not exist until `./dev.sh up` / `./dev.sh real up` (or
  `docker compose up -d`). The real copy ran for a day without `ep-real-scheduler`, so a full backup waited for an hour.
  When a task adds a service, the owner's try-it step says to run *Demo: start* / *Real data: start* again.
- **The demo and the real copy share the cache folder (R6t review).** Both stacks mount the checkout, so
  `storage/framework/cache` is one folder (only `storage/app` is separate), and the file store ignores `CACHE_PREFIX`.
  A cache key that must belong to one application names its database (`SchedulerHeartbeat::key()`); the backups' locks
  (`full-backup`, the daily one) are shared too, so a backup on one can make the other wait a minute.
- **`withoutOverlapping()` is shared by the demo and the real copy (R5zj).** Its mutex is in the shared cache folder under a
  name made of the command only: both schedulers start a job in the same second and one is skipped. A job that must run in
  each names its database: `->createMutexNameUsing(...)` (`inbox:sync`). `storage/framework/down` is shared too.
- **webklex/php-imap and `BODY.PEEK` (R5zj).** Asked for one item, `fetch()` drops the answer (the server names it
  `BODY[TEXT]`); asked for several, a later `FLAGS` line replaces the text. Never `?? ''` for a missing part: it becomes an
  e-mail without text. A dead connection waits the whole timeout again at every NOOP / LOGOUT: let go of it
  (`MailboxConnector::dropDead()`). There is no working fallback for a server without `MOVE`.
- **A unique index inside `ProtocolNumbering` (R5zk).** It tries the save again on a unique violation (a number taken
  meanwhile), so any other unique key written in that transaction must throw an exception that is not a database one
  (`EmailAlreadyRegistered`).
- **IMAP `MOVE` of a UID that is gone answers OK (R5zk).** Ask whether it is there before, and whether it has gone after
  (`ImapMailbox::has()`, with the folder selected again).
- **Commands as root leave files the web cannot delete (R6p).** PHP-FPM and the `scheduler` container run as
  `www-data`; `./dev.sh artisan …` / `docker compose exec app …` run as root, and folders they create are root's. Run
  `backups:daily` as `-u www-data` on a server.
- **The dev log mixes in the real-data copy.** `./dev.sh up` (demo, port 8080) and `./dev.sh real up` (the owner's
  real data, port 8081) share the checkout's `storage/logs`. A screenshot or export of *Αρχεία καταγραφής* on a
  development computer can show real names and files: never commit one.
- **The dev inbox may hold the owner's private e-mails.** `./dev.sh up` / `./dev.sh mail` load `local-data/emails/`
  into the mock mailbox; `./dev.sh e2e` loads only invented ones (`--no-private`). Take inbox evidence only through
  `EVIDENCE=<ID> ./dev.sh e2e … -g "<test>"`.
- **`localhost` inside the app container is the container itself (AR05).** The server asking ΑΡΙΑΔΝΗ at
  `http://localhost:8088` (the browsers' address) reaches nothing: no box, ΑΡΙΑΔΝΗ marked down. Set
  `ARIADNE_INTERNAL_URL=http://host.docker.internal:8088` (`docker-compose.yml` gives `app` that name with
  `extra_hosts: host-gateway`); the button keeps the browsers' `ariadneUrl`.
- **`./dev.sh e2e` passes only the env vars it names** to the Playwright container (`EVIDENCE`, `MANUAL`, `ARIADNE_E2E`
  since AR05, `APP_URL`; CI and `E2E_HOST_NODE=1` run on the host and see everything): a new variable a spec reads must
  be added to its `docker run -e` list, or on the owner's computer the spec never sees it.
- **The specs that freeze the mail server skip themselves in that container** (R5zj, R5zk, R5zl): `inbox-outage.spec.js` and
  `receipt-retry.spec.js` run `docker pause`, which the Playwright container cannot. A plain `./dev.sh e2e` reports them
  as skipped, not as failed. Run them with `E2E_HOST_NODE=1 ./dev.sh e2e tests/inbox-outage.spec.js` (Node and the browsers
  on the host), or let CI.
- **`dev.sh` runs with `set -euo pipefail`.** A `grep` that finds nothing inside `$(…)` or a pipe stops the whole
  script (an `.env.real` without the line looked for, Z44): write `{ grep … || true; } | …` in helpers that read
  optional lines. `tests/shell/dev-sh.test.sh` fakes `hostname` and `ip` so the network names are the same on CI.
- **Two sessions may share the checkout.** Before git commands after a pause: `git branch --show-current`,
  `git status`; another session may have switched branches. Prefer `git worktree add` for parallel work.
- **docs.docker.com is not reachable from the cloud sandbox** (P22): read Docker's behaviour from its source instead,
  e.g. `curl https://raw.githubusercontent.com/docker/cli/master/cli-plugins/manager/manager_unix.go` (the CLI's plugin
  folders), and say in the report that the docs could not be read.
- **Cloud sandbox: `dockerd` stops when the command that started it ends** (TH01): `./dev.sh cloud-up` starts it in the
  background of its own shell; in a later session step the daemon was gone («Cannot connect to the Docker daemon»). Run
  `dockerd` as its own long-running background command first, then `cloud-up`. With no `public/build`, `cloud-up`'s
  `npm ci` inside the running container still fails on the proxy (`SELF_SIGNED_CERT_IN_CHAIN`; Z21 covers only the image
  build): run `npm ci && npm run build` on the host, then `cloud-up` again.
- **Cloud sandbox: npm inside the image build and the proxy** (R3l, fixed in Z21): the sandbox's TLS proxy broke
  `npm ci` inside `docker build` (`SELF_SIGNED_CERT_IN_CHAIN`), so `./dev.sh cloud-up` stopped at «build-assets».
  `docker/dev/cloud-setup.sh` now passes the proxy's certificate (the file `NODE_EXTRA_CA_CERTS` names) as the build
  secret `extra_ca`; the Dockerfile mounts it only for `build-assets`, which uses it when present; it is not stored
  in the image, and other builds (CI, the owner's) get no secret and nothing changes. An image built before Z21 by
  hand stays: `docker rmi electronic-protocol-app` makes cloud-setup build it again. `E2E_HOST_NODE=1 ./dev.sh e2e`
  runs the browser tests with the sandbox's own Playwright.
  If its browser is another build than `e2e`'s Playwright expects («Executable doesn't exist at /opt/pw-browsers/…»),
  add `PW_CHROMIUM=$(ls /opt/pw-browsers/chromium-*/chrome-linux*/chrome | head -1)` (the config's `executablePath`, RD01).
- **Known failures in the cloud sandbox, not in CI** (X03, Z40, P13): the browser tests R1e's native drag, R7's print
  page and Z17e's 70 MB upload (the file over the limit) fail there because the sandbox's Chromium is older than CI's.
  `tests/shell/ops-sh.test.sh`'s `backup` check fails without a UTF-8 locale (its Greek file name), so run it with
  `LC_ALL=C.UTF-8`. All of these fail on `master` too. Check a failure on `master` before digging; CI is the proof for
  these.
- **`package.json` / `package-lock.json` are updated with the npm of the official `node:26` image** (V03, V05): the
  same Node 26 the app image copies (`ARG NODE_VERSION=26` in the `Dockerfile`), not the cloud sandbox's or a host's
  npm, so the lock keeps its format and the diff shows only the packages that changed. Example:
  `docker run --rm -v "$PWD":/app -w /app node:26-trixie-slim npm update <pkg>`.
- **A change to `docker/mysql/my.cnf` needs `docker compose restart db`** (Z27): the file is bind-mounted, so
  `docker compose up -d` sees no change, and `./ops.sh update` restarts only `app` and `scheduler`; say so in the
  manual for the owner's server (the binary logs' section of `sysops/daily-operation.md` does).
- **Real data never reaches the repository**: `local-data/` (database dumps, files, e-mails) is git-ignored; never
  read the real database, not even counts; e-mails in `local-data/emails/` may be read locally for structure only.
- **The owner's computer name and IP addresses do not go into the documents either** (Z44): they were in OWNER-TODO, the
  report and the tracker of this public repository and had to be taken out again. Write `<name>.local`, `<IP address>`,
  also when quoting the owner.

## Git and GitHub

- **Chained or piped git commands may be refused** by the session's permission check (`cd … && git commit && git
  push`, `git push | tail`): run each step as its own command; commit messages from a file (`git commit -F`).
- **Force-pushes are refused**; never force-push `master`. To update a rebased branch, add commits on top or push a
  merge commit (`git commit-tree <rebased>^{tree} -p origin/<branch> -p <rebased>`).
- **A rebased push may start no CI run** for the PR; `gh workflow run` does not count for the PR. Close and reopen
  the PR (with a comment) to start one.
- **No CI at all, even after close/reopen**: check https://www.githubstatus.com (component *Actions*) before
  pushing empty commits; during an outage (2026-12-02, R6o's step PR) runs stay queued. Wait until *Actions* is
  operational, then close/reopen the PR once.
- **A CI job can hang or never get a runner** (macOS arm64 shortage; a job shown «in progress» hours after its run
  finished). Re-run with `gh run rerun <id> --failed` once the run is complete; read the job's annotations before
  blaming a timeout; don't change branch protection without the owner.
- **The macOS leg (`dev.sh on macos-15-intel`, Intel; arm64 `macos-latest` dropped in Z15) is optional** (owner, 2026-12-01, for the rest of the development): not a required
  check, so merge when the required ones are green; a cancelled or queued Mac job is not re-run. A Mac job that ran
  and **failed** is still read (a bash 3.2 / BSD problem in `dev.sh`). The owner may ask for a Mac run on a PR.
- **A red «Browser tests (full Docker stack)» on a commit you have since pushed over** (Batch 21, three times): the
  push cancelled that run's parts and the summary job counts `cancelled` as failed. Check the run
  (`gh api repos/<repo>/actions/runs/<id> --jq .conclusion` says `cancelled`) and look only at the current head.
- **The image build failing at `apt-get update` with «File has unexpected size … Mirror sync in progress?»** is
  Ubuntu's mirror (P24's CI), not the PR. Since F11 the image fetches indexes by hash and tries `apt-get update` five
  times (*F11: … trying again* lines in the log); if it still fails, the mirror was out longer than 7½ minutes. Re-run the failed jobs once, **after the whole run has finished**:
  `rerun-failed-jobs` is refused with «This workflow is already running» before that.
- **`gh pr checks <N> --watch` right after `gh pr create`** exits at once with «no checks reported» (the run is not
  registered yet): check that `gh pr checks <N>` lists the jobs, then watch (Z11).
- **`gh pr merge` merges at once**: read the review comments first; the reviewer reviews the commit present when the
  PR was opened (comment `@codex review` to review later pushes).
- **Stacked PRs**: retarget with `gh pr edit N --base master` after the lower one merges; the tracker files conflict
  mechanically (keep both lines).
- **Merging `master` into a branch: never take one side of a document whole** (V06): Z39 merged `master` with V05 and
  kept V05's side of `docs/reports/VERSIONS.md`, losing its own note of the Guzzle advisory, and V06 had to put it
  back. A lock file may come from one side (then re-run the update), but resolve documents (VERSIONS.md, the tracker,
  HANDOFF and TASK-LOG, OWNER-TODO, the reports) line by line, keeping both sides. After the merge, run
  `git diff origin/master...HEAD -- docs OWNER-TODO.md` to check your own lines are still there.
- **A PR that conflicts with `master` gets no CI at all** (Batch 22: #427's push showed no checks): GitHub does not run
  `pull_request` workflows on a PR it cannot merge. Merge `master` in first. Several task PRs waiting: each merge makes
  the others conflict in the tracker files, so merge one, merge `master` into all the others at once (their CI runs in
  parallel), merge the next green one.
- **Two `tasks.toml` lines added at the end on both sides lose a comma** in the merge (Batch 22: «Unclosed array»): end
  every `{ id = … }` line with `,` (a trailing comma is valid TOML), then `pert.py`. `check-task-docs.py` reads the
  **committed** tracker: commit before running it.
- **`./dev.sh artisan …` and `docker exec … tinker` run as root**: compiled views or caches they write can leave the app
  (www-data) failing with «touch(): Utime failed» on every page (the inbox never becomes ready, every e2e times out).
  `docker exec ep-dev-app sh -c 'php artisan view:clear; chown -R www-data:www-data storage/framework bootstrap/cache'`.
- **Parallel sessions take the same OWNER-TODO step number (Z17e: 155 → 158 → 159 → 160).** Whoever merges later
  renumbers: after merging `master`, give your step the next free number and fix it in the report, the summary line and
  the batch summary; `grep -oE '\*\*[0-9]+\.\*\*' OWNER-TODO.md | sort | uniq -d` finds duplicates. When several
  green PRs wait, agree an order with the other sessions (each merge makes the others conflict and re-run CI).
- **Parallel sessions take the same task ID** (Batch 20: the junction task went from P12 to P13 because PR #349 opened
  first as P12; the file-names task went from Z40 to Z41 because PR #355 merged first as Z40). Before naming a branch
  `task/<ID>-<slug>`, check `docs/plan/tasks.toml` on `origin/master` and the branches of the open PRs
  (`gh pr list --json headRefName`). Whoever merges later renames everything that carries the ID: the
  branch-independent files (the report, `docs/reports/img/<ID>/`, the tracker, the TASK-LOG and HANDOFF rows,
  OWNER-TODO, the guide) and the code and test comments (`grep -rn '<old ID>'`). Task IDs in commit messages that are
  already pushed stay as they are.

## Tests
- **Playwright closes `alert()` by itself**: the development N+1 warning was on the protocol page for days with every test green.
  `file-rows.spec.js` looks for its text on every page, with *Έλεγχοι καταχώρισης* on and off (the demo data has it on) (R1zd).

- **The drives' report (P21).** `HostDisks` reads `storage/conf/host-disks.json`, which a dev machine may have from `./ops.sh disk-report`; `TestCase::setUp()` points `HostDisks::$file` at a missing temp file, and a test that wants a report writes its own there. Otherwise banners and free-space checks in unrelated tests depend on the machine.
- **Settings parts (P21).** Only the **first** setting of a part carries `'part'` in `SettingsCatalog`: a second one draws the part's heading again (`#part-space` twice; `DailyBackupTest` counts the part rules).

- **The test container's `memory_limit` is 256 MB, CI's is looser** (Z50): a test that builds a big string runs out
  locally, part-way through the whole suite only, once the tests before it hold a little more, while CI stays green.
  Build big test data in pieces (`deflate_add()` a megabyte at a time), never one `str_repeat()` of tens of MB.
- **The database ignores capitals** (`utf8mb4_general_ci`, every text column, `attachments.savedPath` and `name`
  too): `where('savedPath', 'x/Report.pdf')` also finds `x/report.pdf`, and `updateOrCreate` merged two such files into
  one row (Z41). Compare exactly in PHP after the query (`->get()->sole(fn ($a) => $a->name === …)`), or use
  `FileNames::sameOnWindows()` for paths; a test that looks a file up by name the same way.
- **A directory listing has no fixed order** (Z41): `RecursiveDirectoryIterator`, `scandir(..., SCANDIR_SORT_NONE)`,
  `readdir` and `find` return files in whatever order the disk gives, and that order differs between machines
  (`CheckAttachmentNamesScriptTest` passed locally and failed in CI). Sort before you print or compare
  (`tools/check-attachment-names.php` sorts each group with `sort($group, SORT_STRING)`).
- **A browser test that fails «now and then» has a cause** (Z29, Z39, Z40): what earlier tests left, or a wait that
  returns before the page's own work ends (Z40, `waitForURL` on the address already open, below). The suite shares one database
  and one mock mailbox (`workers: 1`), so which e-mails are waiting, and where on their page, depends on the specs before
  it; a test must not depend on rows other tests leave (unique subjects with `Date.now()`, look things up by id). Reproduce with the same earlier specs (`./dev.sh e2e tests/a.spec.js tests/b.spec.js …`), not `--repeat-each`
  alone (a test that registers its e-mail cannot repeat on the same mailbox), and look for the cause; never add retries.
- **The development debug bar went into documents with a rule of their own** (Z29): it injects into every HTML response,
  also an e-mail's HTML in its sandboxed frame (`style-src 'unsafe-inline'` only), where its stylesheet link is blocked
  and the bar shows as text; Z02's page-rule test reported it as `/inbox` breaking its rule whenever such a frame
  scrolled into view. `SecurityHeaders` disabled the bar on a response that carries its own CSP; V07 removed the
  package, so no test needs to hide `.phpdebugbar` any more. A dev stack started before V07 still lists it in its
  package cache, `/tmp/ep-dev-packages.php` / `ep-dev-services.php` inside the app container (`APP_PACKAGES_CACHE`),
  so every artisan command, `./dev.sh test` included, fails with «Class "Fruitcake\LaravelDebugbar\ServiceProvider" not
  found» (`./dev.sh test` silently: exit 1): `rm -f /tmp/ep-dev-*.php` in the container, or recreate it (V08).
- **A test that checks a once-an-hour message may find an older one** (Z30): `SchemaGate` warns once an hour; the dev
  stack's start had written it, so `scheduler-paused.spec.js` found that one before midnight and nothing after. A test
  that checks such a message clears its mark first (`clearHourlyWarningMark()`).
- **Random factory data can match what a test searches for** (V07): the users' search reads e-mails too, and a random
  `…alexandro@example.net` matched «alex» once in CI. A test of a search or a filter gives every searched field of its rows
  (name, username, e-mail) a fixed value.
- **`waitForURL` on the address already open returns at once** (Z40): a save of a protocol at `/home/N` redirects to
  `/home/N`, so `waitForURL(/\/home\/\d+$/)` was satisfied before the click and the redirect reloaded the page during
  the next step (X03's popover emptied in CI). Arm `page.waitForEvent('framenavigated', …main frame)` before the click
  and await it (`saveProtocol()` does); `save-helper.spec.js` slows the redirect to keep it so.
- **A regex can give up silently** (R5zc): on PCRE's backtrack limit `preg_replace` returns null; decide what null
  means (`MailContent`: not empty) and test it by lowering `pcre.backtrack_limit`.
- **`x-intersect:leave` fires during a redraw** (Z29): an element that shrinks or moves in a Livewire update can leave
  the screen for a moment before a script scrolls it back. Do not treat that as the user scrolling away (the inbox's
  `done()` holds the registered e-mail for a second).
- **HTML that a script puts into a Livewire component is undone by the next re-render** (X03 review): Livewire morphs
  the element back to what the server drew, so the history popover's fetched entries vanished when the form re-rendered
  while it was open. Mark such an element `wire:ignore` (`#protocol-history-pop` in `protocol-form.blade.php`) and test
  a re-render while it is open (`protocol-history.spec.js` calls `$wire.$refresh()`).

- **IMAP folder names are kept as the server lists them (R7c).** A Greek folder is modified UTF-7
  (`INBOX.&A6MDxwO,A7sDtQOvA7E-`). webklex's `getFolderByPath($path)` (utf7 = false) encodes it once more and never
  finds it: look a listed path up with `getFolderByPath($path, true, …)` (`MessageMover::folder()`); show it with
  `MailFolders::label()`. `FakeMailbox` cannot catch this: the browser test against GreenMail did.
- **GreenMail's preload (R7c):** it needs `-Dgreenmail.setup.test.smtp` too, or it stops at start («Requires enabled
  SMTP(S)»); a subfolder is a directory inside `INBOX/` (`INBOX/Σχολεία/` → `INBOX.Σχολεία`), a top-level one other
  than INBOX is refused. Docker Desktop mounts only the project's folders (not the scratchpad under `/tmp`).
- **GreenMail 2.1.17 garbles 8-bit headers** (V05): it loads the preloaded test e-mails as Latin-1, so the raw Greek
  headers of `08-raw-8bit-headers.eml` reach the app as mojibake and the browser test that registers it fails (CI,
  twice). Stay on 2.1.16 until a later release passes with that e-mail. The version is written in three places, and
  nothing checks that they agree: `docker-compose.dev.yml`, `docker-compose.real.yml` and the image list in
  `docker/dev/cloud-setup.sh`. Change all three together (VERSIONS.md, «Mail test servers»).

- **SQLite's full-text search does not fold Greek (AR00).** FTS5's `unicode61` tokenizer, even with `remove_diacritics 2`,
  found none of «εκπαιδευτικου», «ΑΙΤΗΣΗ», «αδεια» in «Αίτηση ΕΚΠΑΙΔΕΥΤΙΚΟΎ για άδεια» (SQLite 3.46). The year package
  stores the text already folded (`PackageFormat::fold`, as `TagList::fold`) in `protocols.search` and indexes that
  with `remove_diacritics 0`; every reader folds the query the same way (PHP and JavaScript: ARCHIVE-PACKAGE.md).
- **The contract's files are copied byte for byte into `ariadne` (AR05).** ΑΡΙΑΔΝΗ's CI job «The package format matches
  ΘΗΣΕΑΣ» compares `docs/ARCHIVE-PACKAGE.md` and `resources/archive-format/1/*` with this repository's master: any edit
  here, even the `Last update:` line (Z24), fails every ΑΡΙΑΔΝΗ PR until the same file is copied there. Change both in
  the same task.
- **Opening a package's SQLite (AR00).** `new PDO('sqlite:file:<path>?mode=ro&immutable=1')`: read-only and
  immutable, so no lock and no `-journal` are attempted — needed on a read-only mount or a network share. Escape `%`,
  `?`, `#` in the path (`PackageChecker::open()`).
- **PHPUnit for a worktree without its own stack (AR00).** `ep-dev-app` serves the main checkout, not a worktree. Tests
  that need no MySQL run in a one-off container of the same image with the worktree mounted and the main checkout's
  `vendor/` borrowed read-only: `docker run --rm -u $(id -u):$(id -g) -v "$PWD":/app -v <main>/vendor:/app/vendor:ro -w /app
  -e APP_KEY=base64:<32 random bytes> -e APP_ENV=testing -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: --entrypoint php
  electronic-protocol-app vendor/bin/phpunit --filter <Test>` (wrapped in `timeout 100`). Without `DB_CONNECTION=sqlite`
  it waits for the MySQL host `db`, which that container cannot reach, and hangs; a `docker run --rm` whose client is
  killed keeps running: find it by its mount (`docker inspect -f '{{.Name}} {{range .Mounts}}{{.Source}} {{end}}'`)
  and stop only that one. Tests on the database still need `./dev.sh test` (or CI).
- **A result list rebuilt on «change» loses the click (AR01a).** The package's search listened to `input` and
  `change`; a click on a result blurs the box, `change` fires, the list is rebuilt and the link under the mouse is
  gone: the click does nothing. Rebuild only when the search really changed (`search.js` keeps the last one).
- **Never an unquoted heredoc for Markdown (AR00).** `cat > x <<EOF` (unquoted) runs every `` `…` `` of the text as a
  command: a script writing docs ran `./dev.sh test` from a backticked mention. Quote it (`<<'EOF'`) or write the file
  with the editor tool.

- **A branch app and PHPUnit in the same worktree (R6v).** `FullRestoreTest` and `RestoreTestTest` run `artisan down`,
  which writes `storage/framework/down` in the worktree. An app container serving that worktree (for a browser test)
  then shows the maintenance page to Playwright until the test runs `up`. Run the browser tests after PHPUnit, not
  during it.

- **`Storage::put()` onto an existing folder fails silently (R6p).** To make a write fail in a test, a file in the
  place of a folder works only if the folder is not there yet: `Storage::deleteDirectory()` first.
- **`LegacyExportTest` is not rolled back (A13):** it drops and reloads the tables (DDL commits), so every row it writes
  stays for the tests after it unless its `tearDown()` deletes it. A setting written there (`gapCheckUnit = weeks`)
  made `NumberGapsTest` fail only in the full run. Add each key it writes to the deletes in `tearDown()`.
- **Event listeners run twice in feature tests (Z17a):** `FeatureTestCase::setUp()` calls `AppServiceProvider::boot()`
  again (to share settings with views on the fresh database), so every `Event::listen` there is registered twice: an
  audit entry written by a listener (login, logout, `password_reset`) appears twice. Assert that it exists, not a count
  of 1; the running application registers each once (`php artisan event:list`).
- **The inbox's envelopes depend on the date (HD01):** in the holidays (1/12–15/1, Orthodox Easter −15…+1, 1/6–30/8)
  each envelope gets `season-<name>` and the inbox's ⚙ a switch, so a test comparing exact envelope classes passes on
  some days only: turn `inboxSeasonal` off (as `InboxTest::setUp()`) or fix the date (`Carbon::setTestNow`, as
  `SeasonalEnvelopesTest`). The ⚙ menu is inside the inbox component's HTML. e2e locators by class are unaffected.
- **A new protocol saved from the form with attachments and without a folder is not saved at once (R1t, R1u):** the
  form asks first; and no new protocol is saved without a subject (R1u), in any test. A test that
  does not care about the folder chooses one (`fakelos: 'first'` / `->set('form.fakelos', 'Φ.1')`); one that wants none
  says so (`saveProtocol(page, { withoutFolder: true })`, `->call('save', null, true)`). A protocol with
  `diekp_date` needs a folder in every test (factory: `'fakelos' => 'Φ.1'`).

- **`VAR=x some_function` leaks on macOS** (Z13): macOS's `/bin/sh` is bash 3.2 in POSIX mode and keeps `VAR` set
  after a shell function returns (bash 5 does not), so a shell test's fake setting reached every later step and only
  the Mac failed. Put it in a subshell: `(FAKE_X=1 ops …)`. A test step that can fail is checked (`if ! …`) and
  prints why, never left to `set -e` to stop the script silently.
- **A macOS job cancelled after 15 min with no runner** is GitHub's arm64 capacity (its annotation says so), not our
  `timeout-minutes`; the Intel leg (`macos-15-intel`) usually gets a runner at once (Z13), so since Z15 it is the only
  macOS leg. When GitHub retires its Intel runners, go back to `macos-latest`.

- **Livewire's HTML has `<!--[if BLOCK]>…-->` markers** between elements: assert on text, or allow `<!--.*?-->` in
  patterns.
- **Times**: the browser and Node run in Europe/Athens (`playwright.config.js`); between 00:00 and 02:00/03:00 Greek
  time UTC is still the day before.
- **A test that fails in a full run and passes alone** (the R1i section drag test once): a rerun only shows whether it
  reproduces; it is not a fix. Look for the cause («now and then», above).
- **Livewire fills a public property from a mount() parameter of the same name** before `mount()` runs (R7f): a check
  in `mount()` does not stop it. Give a property that `mount()` validates another name (`$listEmailFile` for
  `?string $listEmail`).
- **`TemporaryUploadedFile` touches its path in tests** (Livewire, `runningUnitTests()`): making one for a deleted file
  makes an empty file, so `exists()` is then true. Look in `FileUploadConfiguration::storage()` first
  (`ListEmailDrop::stored()`, R7f).
- **The session is written back whole at the end of every request**: a value put by one request can be lost when a
  request that read the session before it (a `wire:poll`, `chkForUpdates`) ends after it. A hand-over between pages
  that must not be lost goes in the cache per user (R7f: `ListEmailDrop::key()`).
- **Bootstrap's `Modal.show()` does nothing while the dialog is still closing or already open** (no event either):
  show it again on `hidden.bs.modal`, and only refresh an open one (R7f `list-email-drop.blade.php`).
- **Livewire round-trips in browser tests**: after a click that calls the server (e.g. «Καθαρισμός»), wait for its
  visible result before the next input, or the reply overwrites what was typed or chosen meanwhile (K01: the X02
  history test chose «login», the clear's reply reset it).
- **The test factory** writes protocols without a folder and attachments; checks that count «pending» or «without
  attachment» see them: give test protocols a folder and an ΑΔΑ row when that matters (`IntegrityChecksTest::book()`).
- **Browser tests use the built assets (Z17b).** `./dev.sh e2e` runs against `public/build`: after pulling front-end
  changes run `./dev.sh assets` first, or layout tests fail on old CSS / JS (an R6o test did).
- **The real copy (8081) and the demo share one folder, so one `public/build`** (N08). It is rebuilt only when a
  container starts (`build-assets.sh` from `dev.sh up` / `real up`), never by `git pull` or `artisan`. New Blade with an
  old script fails silently: Alpine calls methods that do not exist (the owner's notepad buttons «did nothing in
  Safari»). Check `public/build/.source-hash` against the sources; tell the owner *Update* + *Real data: start*.
- **Tests run without Vite** (no `/build/` links in test HTML).
- **Z45: CI runs the browser tests in five parts** (`e2e/parts.txt`, one machine and one fresh dev stack each). A test
  must not count on what an earlier spec file left: in CI another part may run that file. A test that waits for the
  scheduler's minute is tagged `@scheduler-a` or `@scheduler-b` (the shorter one); a new part is a line in `parts.txt`
  and a number in ci.yml's matrix (`check-parts.sh` fails otherwise). Locally `./dev.sh e2e` still runs them all.
- **R5zb: tests tagged `@firefox` run in Firefox too** (`playwright.config.js` projects; the office's computers use
  Firefox; CI installs it; not in the cloud sandbox, which has only Chromium). Two projects share one mock mailbox and
  one database: a test that registers an e-mail needs one e-mail per browser (`96-` / `97-beside-pane` in
  `make-emails.php`). Evidence from Firefox is saved as `<name>-firefox.png`. Neither test browser draws a PDF
  (Chromium headless has no viewer, Playwright's Firefox has pdf.js off): preview pictures show a placeholder.
- **A Bootstrap modal ignores `hide()` while it fades in** (`_isTransitioning`): a click on ✕ or Esc in the first
  ~300 ms does nothing, and a test that clicks at once fails at random. The preview docked over the inbox's pane drops
  `fade` (R5zb). A PDF shown by the browser in a frame can also keep Esc from reaching Bootstrap: `preview.js` closes
  the docked preview on Esc itself.
- **The inbox's pane shows the e-mail whose form has the focus, else the one in the middle of the screen**
  (`inboxPage().wanted()`). After the focus went elsewhere (⚙) and the page reflowed (narrow → full), `#pane-<uid>` may
  be hidden behind another e-mail's pane, depending on what earlier specs left in the inbox: R5zb's Tab test timed out so
  in CI on master (Z39). Give the e-mail the focus (`message.focus()`) and wait for its pane before clicking in it.
- **Brackets right after a Blade directive are its argument**, a space between or not: `@endif (έτους …)` drew nothing of
  the text in brackets, without an error (R7j: the print page's note never showed the range). Put the brackets in an expression.
  In a Livewire view an `@if` also leaves its `<!--[if BLOCK]>` comments inside the element: a test that reads a heading exactly
  fails; a `{!! $x ? '…' : '' !!}` leaves none (HD02).
- **Livewire block markers must pair up per element** (R5zb, found in master's inbox): an `@if`/`@else` that opens the
  same wrapper in each branch (closed after `@endif`), or `@endforeach.` (a character right after it), leaves the
  `<!--[if BLOCK]>` / `<!--[if ENDBLOCK]>` comments of a block in two different elements, and a later redraw fails in
  the browser with «Cannot read properties of undefined (reading 'before')», silently: the page stops updating half-way
  (no PHP error). It showed only when a test needed the page to scroll after the redraw. Check pairing in PHPUnit by
  `Tests\Support\LivewireBlocks::assertBlocksPair()` (R5zc; `InboxBesideTest` uses it), and listen to `pageerror` in browser tests.
- **A timed-out Playwright test never reaches its `finally`**: a preference it set stays for the tests after it, which
  then fail far from the cause (R5zb: the inbox left «beside» broke R5i, R5x and R5l). Reset in `test.afterEach`.
  And a Bootstrap modal is still `display: none` while its backdrop fades in: `toBeHidden()` right after `show()`
  passes at once. Wait for `toBeVisible()` before closing it.
- **Livewire tests share one signed-in user**: `Livewire::actingAs($a)->test(…)` then `Livewire::actingAs($b)->test(…)`
  leaves `$b` signed in for `$a`'s later calls too, so `auth()->user()->can(…)` in `$a`'s view checks `$b`. Set
  `auth()->setUser($a)` before acting on `$a`'s component again (R5zb's access test).
- **CI and e2e run Chromium (and Firefox for `@firefox`); the owner uses Safari on a Mac.** A `<legend>` inside a flex fieldset (Bootstrap's
  `.card`) is drawn on the top border in Safari (R1s; keep `fieldset.card { display: block }`). For layout doubts,
  render the page with Playwright's `webkit` too (the `mcr.microsoft.com/playwright` image has it).
  N07: the container's Chromium has no bold face for the Greek system font: bold text and `font-weight: 600/700` look
  regular in its screenshots (the manual's too), WebKit's draw them bold. Check weights in WebKit, not by eye in
  Chromium. Editing in a `contenteditable` (`execCommand`, Enter in lists and headings) differs between engines: run
  its spec with a throw-away config `{ ...base, use: { ...base.use, browserName: 'webkit' } }` once.
- **Testing from a worktree** (`.claude/worktrees/<name>`, the main checkout busy): the app container sees it under
  `/var/www/html/.claude/worktrees/<name>`. Copy `vendor` (`cp -a --reflink=auto`; a symlink makes Composer load the main
  checkout's `app/`, and a copy without a new class map says «not found» for a new class, AR01a) and run `composer
  dump-autoload` inside the worktree (`docker exec -w /var/www/html/.claude/worktrees/<name> ep-dev-app composer
  dump-autoload`); link `.env.development` (the dev stack has no `.env`); copy `node_modules`, `npm run
  build`; serve with `php -S 127.0.0.1:8091 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`
  from its `public/` (`artisan serve` drops APP_KEY); e2e with `--network container:ep-dev-app` and
  `APP_URL=http://127.0.0.1:8091`. Tell the session that runs `./dev.sh test` first (one `testing` database).
  S05/S06 (2026-12-03), what worked without touching the shared stack: PHPUnit with `docker exec -w <worktree>
  -e DB_DATABASE=testing_<id> -e APP_PACKAGES_CACHE=/tmp/ep-<id>-packages.php` (and `APP_SERVICES/CONFIG/ROUTES/
  EVENTS_CACHE`): `ep-dev-app` keeps its caches in `/tmp/ep-dev-*.php`, shared with the main checkout, so a package
  added or removed in the worktree is not seen (or a removed provider is still loaded) without your own; the browser
  tests against your own container (`docker run -d --network electronic-protocol-dev_app-network -p 8091:8091 -v
  <worktree>:/var/www/html -e APP_ENV=development -e DB_DATABASE=ep_<id> -e APP_URL=http://localhost:8091
  --entrypoint php electronic-protocol-app artisan serve --host 0.0.0.0 --port 8091`, then `migrate --seed` +
  `DevSeeder` in it) with `APP_URL=http://localhost:8091 EVIDENCE=<ID> ./dev.sh e2e <spec>`. Remove both after merge.
  R6q (2026-12-04): work done by the `scheduler` (full backups) needs a second container of your own with the same
  mount and env, `-u www-data --entrypoint php electronic-protocol-app artisan schedule:work` (the shared
  `ep-dev-scheduler` runs the main checkout's code and database). Mount the worktree **at `/var/www/html`**, not the
  main folder: paths the app shows or stores (the backups' folder) are then the normal ones in screenshots.
- **A restore drops and loads tables** (R6s): a test class that restores cannot use RefreshDatabase (DDL commits, and
  mysqldump in another process sees only committed rows); `FullRestoreTest` extends `TestCase` and runs
  `migrate:fresh --seed` per test, like the migration tests. `DatabaseBackup::load()` drops **every** table of the
  connection it is given: a test restore into a scratch database (R6v) needs its own connection.
- **Encrypted backup files are read through a stream wrapper** (R6u): `Sealed::readable()` gives `epsealed://<path>`,
  which `hash_file`, `copy`, `fopen`, `readfile` read decrypted, but **`gzopen` and `ZipArchive::addFile` cannot**
  (they need a real file descriptor / path): decrypt into `storage/framework` with `Sealed::unsealTo()` first, as
  `DatabaseBackup::load()` does, and remove it; or avoid them: `YearArchives::make()` streams each file through
  `Sealed::readable()` into zipstream-php (Z38), so nothing decrypted is written. A decryption failure is a `RuntimeException`
  thrown out of the PHP call that reads (not a `false`): catch it where a bool is expected (`Sealed::hashFile()`).
  Never compare a stored file's size with the manifest's directly: an encrypted one is `Sealed::sealedSize()` of it
  (`FileStore::has()`); and never build a store path from a hash by hand: `FileStore::for($root, $manifest)->path()`.
- **The full-backup converters re-read the backup format outside PHP** (P06): `resources/backup-tools/convert-to-folders.py`
  and `.ps1` re-implement the manifest, `store/<ab>/<sha256>`, `NAME_PATTERN`, `safePath()` and the released years, so
  a change to any of them (or to `FullBackupExport`'s output) is made there too, with a case in
  `tests/converter/test_convert.py` (`BackupConverterTest` compares the Python one with `backups:export`; it is skipped
  in the dev container, which has no python3; pwsh is in CI only, job `converters`). The `.cmd` and `.ps1` must stay
  CRLF (`.gitattributes`; `BackupTools::install()` copies bytes as they are), the `.ps1` UTF-8 with BOM and valid in
  Windows PowerShell 5.1: no `??`, no ternary, no `[Parameter()]`, wrap returned lists (`,$list`), `ContainsKey`;
  PowerShell 7's `ConvertFrom-Json` turns ISO dates into `[datetime]` (hence `System.Text.Json`). Run the `.cmd` from a
  script as `cmd /d /s /c ""<path>.cmd" <args>"`: plain `cmd /c` breaks on paths with spaces.
- **A `.cmd` that runs Windows PowerShell, started from PowerShell 7 (CI's Windows steps, a user's terminal):** PowerShell 5.1
  inherits `PSModulePath` and cannot autoload some modules (`Get-ExecutionPolicy` failed with `CouldNotAutoloadMatchingModule`).
  Read such things in `cmd` itself (`reg query`), or use only built-in .NET in the script (P06).
- **Browser tests across a maintenance window** (R6s): Laravel's 503 page has `Refresh: 30`, so the tab reloads itself
  and a `page.goto()`'s status can belong to another navigation; a login retried inside `expect.poll` can hang on a
  page that is not the login form. Tell closed from open with `page.request.get()`, then clear cookies and sign in once.
- **A row check right after a click can match an older row** (R6q): `expect(rows.first()).toHaveAttribute(…)` passed at
  once on the previous backup's row before Livewire drew the new one. Wait for `toHaveCount(before + 1)` first.
- **`wire:model.change` / `.blur` send nothing by themselves** (Livewire 4): the value waits for the next request, so
  anything the page shows from it (a note, a suggestion) lags until another field is sent. Use `.live.change` /
  `.live.blur` when the page must react. Livewire tests do not see this (`->set()` always makes a request); a browser
  test does (R1w).
- **No test reaches the network (AR05).** `FeatureTestCase` calls `Http::preventStrayRequests()`: a feature test whose
  code makes an outgoing HTTP call (today only `Ariadne::counts()`) throws unless it `Http::fake()`s it; assert
  `Http::assertNothingSent()` where nothing should go out.
- **A faked `Http::response()` reused across calls (AR05).** One fake answers every matching call with the same body
  stream; code that reads the body as a stream (`Ariadne::capped()`, `stream => true`) finds it already read the second
  time. Rewind a seekable stream before reading it.
- **`page.route()` sees only the browser's requests (AR05).** It can stand in for `/search/ariadne` (the page's own
  fetch), never for ΑΡΙΑΔΝΗ's `/search/count`, which the application's server asks. A browser test of the real call
  needs a real ΑΡΙΑΔΝΗ (`ARIADNE_E2E`, invented data).
- **In-memory models are stale**: a test that changes rows behind a model must reload it (`fresh()`) before passing it
  on, as a real request would.

- **2FA codes in tests (S06):** the TOTP library reads the real clock, not Carbon's: `travel()` does not give a new
  code. A second code in one test is the next step's (`TwoFactorTest::codeAt(1)`, accepted within ±1 step). The
  «remembered computer» cookie does use Carbon (`now()`), so its 5 days can be travelled. The test client encrypts
  the cookies it sends: give it the decrypted value of a response cookie (`TwoFactorTest::trustCookie()`).
  Ask the clock **once** for a code a test sends twice (a replay): two `currentCode()` calls straddle a 30-second
  step now and then and give a fresh, valid code (P10's CI, `test_a_user_turns_it_on_and_off_from_the_own_page`).
- **A Greek character right after a variable in a PHP string (R2x).** PHP's names take any byte above 127, so in
  `"… $where· εμφανίζεται"` the variable is `$where·` (undefined: an empty string and a warning). Write `{$where}·`
  whenever `·`, `…`, a Greek letter or «» follows a variable directly.

## Detached years (AR01c)

- **`Protocol` has a global scope** (`HideDetachedYears`): a year locked or detached to ΑΡΙΑΔΝΗ is invisible to every
  `Protocol::…` query, `whereHas('protocol')`, `$attachment->protocol` (null!) and route binding. Code that must see
  every row (numbering, in-use counts, backups, the archive, a data migration) uses `Protocol::allYears()` or
  `DB::table('protocols')`; an «attachment without a protocol» fallback (administrators may download it) must ask
  `DetachedYears::attachmentHidden()` first. The list is in [ARCHITECTURE.md](ARCHITECTURE.md).
- **`NOT IN (subquery)` drops the NULL rows**: filtering attachments or the history by «protocol not of a hidden year»
  with `protocol_id NOT IN (…)` loses every sign-in entry and every attachment without a protocol. Use `NOT EXISTS`
  with an explicit `IS NULL` branch (`DetachedYears::excludeAttachments()`).
- **A raw query on `protocols`, `attachments`, `trashed_protocols` or `audit_log`** is not seen by the scope: review it
  (hidden years) and add it, with a comment, to the allow-list of
  `DetachedYearsScopeTest::test_raw_sql_sites_are_in_the_allow_list`, which fails on any new file and on a new query
  in a listed file (it counts them). Z34 hit it with the audit history's protocol label (`AuditPresenter`).
- **`DetachedYears` is memoised per process**: after changing `detached_years` (or loading a database) call
  `DetachedYears::forget()` (`changed()` also rewrites the ledgers); a long job calls it between steps. `tests/TestCase`
  calls it in `setUp()`.
- **A backup manifest's `FORMAT` stays 1**: `readManifest()` refuses any other, so a new `FORMAT` would make every older
  backup unreadable. Add keys (as `years_rule`, `scope.locked_years`); a reader of a manifest's files goes through
  `DetachedYears::filterManifest()` (a removed year's files are no longer in the store).
- **A frozen year throws from model events** (`YearDetached`): a bulk job that saves protocols or attachments through
  their models skips frozen years itself (as `FolderCatalog::applyRulesToExisting()`), or one row stops the whole run.
- **Any new history entry of a frozen year's protocol breaks its lock (AR01b).** The year's digest (and the package's
  fingerprint) include the `audit_log` rows of its protocols: an entry written while the year is frozen (a download
  was one) fails the lock's check («Τα δεδομένα του έτους άλλαξαν μετά το πακέτο»). Record such an entry without its
  `protocol_id` (as `ProtocolController::download` does, `frozen_year` in the context), or not at all.
- **`Eloquent\Builder::update()` does not apply the model's casts** (AR01b): `DetachedYear::whereKey(…)->update(['removed_counts'
  => $array])` fails; `json_encode()` it (or save a model).
- **A test trait that `use`s another may not reuse its method names** for something else (AR01b: `DetachStepsFixture`
  uses `DetachedYearsFixture`, whose `detach()` puts a year in a state; the steps' service is `detacher()`).

## Production facts (owner's decisions)

- **The old server's `arxeio` is a Windows junction to `D:`** (P13, found at the rehearsal): in WSL a junction is a
  symbolic link, and `cp -r dir/. dst/` copies a link *inside* `dir` as a link, which the `app` container cannot
  follow. Copy old files with `cp -rL`; `[ -d x ]` follows links, so it does not catch this. The old installation is
  in `C:\electronic_protocol`, not under `C:\xampp\htdocs`.
- **Laravel's local disk made folders 0700** (Flysystem's «private» default; P16, found at the rehearsal): owned by
  www-data in the container, closed to the server's user that runs `ops.sh` on the host, so its `tar` stopped every
  backup and update. `config/filesystems.php` sets `directory_visibility` `public`; `ops.sh` `open_for_reading` opens
  older ones from inside the container. A host-side read of `storage/app` goes after `open_for_reading`. The shell
  tests catch it only as a non-root user (CI; in the sandbox `runuser -u nobody -- env HOME=/tmp sh tests/shell/…`).
- **No changes on the production (XAMPP) server before the move**: no rules, scripts or checks there; such steps go
  into [DEPLOYMENT.md](../DEPLOYMENT.md).
- **markpdf stays, only as the PDF stamp's fail-over** (owner, 2026-12-03, V03): `yasapurnama/document-watermark`
  (its `markpdf` binary) is kept on purpose for the rare PDF that `PdfStamper` cannot read (`Stamp::markpdf()`). Do
  not remove it in a clean-up and do not use it for anything else. Its commit is **pinned** (`da116bc` in
  `composer.json`): the fork's newer commits stamp differently (first page only, position, new binaries), so moving
  the pin is its own task with a look at stamped PDFs. Only `markpdf_linux-amd64` is used (arm64: no fail-over).
- **The 2FA keys depend on `APP_KEY`** (S06): stored encrypted with it; a new key makes them unreadable (the user
  cannot give a code, nothing breaks): `users:reset-2fa --all`. Keep `APP_KEY` (it is in `.env`, in `ops.sh backup`).
- **The old server never stamped files**: after `migrate`, `php artisan stamp:old` must count 0; never run
  `stamp:old --apply` on its files.
- **A protocol without a folder is on hold**, not an error (checks count it as pending).
- **`APP_URL` must be the address users type** (password-reset links use it).
- **A migration changes the schema page too:** after any migration that adds, drops or changes a table, column, key
  or index, run `./dev.sh artisan schema:page` and describe what it lists as «to write» (English and Greek) in
  `pages/schema.json`, plus any new link between tables under `relations`. `SchemaPageTest` fails the PR otherwise
  (`schema:page --check` says the same). The site's `pages/schema.html` / `schema.el.html` read that file.
- **A migration on a table the old version reads** (`protocols`, `attachments`, `users`, `configs`, `keepvalues`,
  `roles`) must keep the way back working: `legacy:export` (see [OLD-VERSION.md](../OLD-VERSION.md)); and it must be
  idempotent, since the way forward re-runs it on an exported database (P02). The CI job *Way back* checks it and
  is a required check since Z15: a PR that breaks the export cannot merge.
- **Running the old code (2f06ea6) for a check**: PHP 8.1 needs `output_buffering=4096` (as XAMPP has), else a space
  sent before `<?php` stops every cookie and nobody can sign in. With Docker Desktop, never change `HOME` for a script
  that calls `docker` (its context lives in `~/.docker`); `ops.sh` has `OPS_BACKUP_DIR` for that (P02).
- **A script that `git pull`s itself** (`ops.sh update`, P09): bash reads the file as it runs, so after the pull it may
  read the new file at the old offset. End the branch with `exec` of the new script (or `exit`) inside the `case`, and
  put the steps after the pull in the new script (`_update-steps`), never after `esac`.
- **`artisan … 2>/dev/null` hides no error** (P12): Laravel renders a failed console command's exception on stdout
  (`Handler::renderForConsole` → `renderThrowable($e, $output)`), and `migrate:status` prints «Migration table not
  found» there too. In a script, capture the output and test the exit status (`if out=$(artisan … 2>&1); then …`),
  never `2>/dev/null || echo none`.
- **`| head` under `set -o pipefail`** (P11): the writer gets SIGPIPE once `head` has its lines, the pipeline
  returns 141 and `set -e` ends the script, but only when the output passes the pipe's buffer (a long `git log`). Limit
  at the source (`git log --max-count`), or read everything (`sed -n 1p`).
- **A scheduler test that passes at night and fails by day** (Z26): the scheduled jobs wait during the working hours
  (`App\Support\WorkingHours::holds()`, default Monday–Friday 06:00–17:00 with the hour before). A test that reads the
  real clock (`filtersPass()`, the first-request clean-up, `run()` without `travelTo`) must pin a time outside them
  (`$this->travelTo(...)` a Saturday or an evening) or set `workDays` to `''`.

## Batch 18 (2026-12-10)
- **Never two `./dev.sh test` at once.** Each run wipes and refills the one `testing` database first, so a filtered run
  started while the full suite runs breaks the full run from that point (errors, not failures). Run the full suite
  alone; filtered runs before or after it. The runs also share `Storage::fake`'s folder (the same checkout): files
  «disappear» and tests fail by the dozen (R5zj). A full run takes about 20 minutes.
- **Parallel Playwright runs** against the dev stack need their own `--output=<dir>`, or they delete each other's
  results; tests that change global settings (*Ρυθμίσεις*, *Περιορισμός λίστας*) make the other run's tests fail.
  A penetration test or a review that changes settings on the dev stack is such a run.
- **A folder by its code:** `Keepvalue::where('fakelos', $code)` misses `Φ12` vs `Φ.12`; use `Keepvalue::forCode()`
  or `FolderCatalog::spellings()` (Z31/D08).
- **Never run `tests/shell/nginx-reconnect.test.sh` from a worktree** (or any `docker compose up` there): it recreates
  the shared `app` container mounted from that worktree, and the dev stack serves that branch (Z33: about 40 minutes,
  8 of them 500s). Recreate it from the main checkout: `docker compose -p electronic-protocol-dev --env-file
  .env.development -f docker-compose.yml -f docker-compose.dev.yml up -d --no-deps app`.
- **`./dev.sh reset` and seeded folders.** Seeders run as root, so the demo folders they create under `storage/app`
  were root 0700 and the scheduler (www-data) failed on them: backups, the folder-on-save and attachment browser
  tests failed. `reset` now opens `storage` like `up` does; after any root `artisan` in the container, `chmod -R a+rwX
  storage`.
- **A test that boots a new application** (`refreshApplication()`, e.g. to re-read `.env`) lost `withoutVite()`, and
  CI (no `public/build`) failed with `ViteManifestNotFoundException` while it passed locally. `TestCase` re-applies it;
  check such tests with `public/build` moved aside.
- **No DDL inside a feature test** (`Schema::table(...)->dropColumn`): MySQL commits the test's transaction, and the
  later tests of the run see the changed schema. Simulate a missing column through the code's own check instead
  (`RememberMeTest` sets `RememberLimit::$ready`).
- **A user's remember token**: never switch `config/auth.php`'s `users` provider back to `eloquent`; Laravel itself
  never checks a remember cookie's age (Z36).
- **A cloud session's clone is shallow**: `git blame`, `git log` and commit counts see only the last days, and the
  ledger counted every original line as new. `git rev-parse --is-shallow-repository`, then `git fetch --unshallow origin`.
- **«failed to bind host port 0.0.0.0:33060» in CI** (Z61): 33060 is in the range Linux gives to outgoing connections, so
  now and then the runner already uses it. The browser tests set `DB_FORWARD_PORT` below that range.
- **A filtered test run misses the guards** (S09): `ManualBuiltTest` (a manual page changed without `artisan manual:build`) and
  `DetachedYearsScopeTest` (a new raw query on `protocols`, `attachments` or `audit_log` not reviewed) failed only in CI; so did
  `ConsoleEnglishTest` for A15 (it counts the scheduled commands). Before a PR add to the filter:
  `ManualBuilt|DetachedYearsScope|SchemaPage|CraftedParameters|ConsoleEnglish`.
- **A new method on an interface breaks classes written inside tests** (FR04): `Mailbox::append()` was in `ImapMailbox` and `FakeMailbox`, but an anonymous `implements Mailbox` in `InboxMoveLaterTest` ended the whole PHPUnit run in CI.
  Search for `implements <Interface>` in `tests/` too.
- **Browser tests beside a PHPUnit run** (FR08): PHPUnit in the container runs as root and compiles a changed Blade file; the page then fails for `www-data` («touch(): Utime failed»). `docker exec ep-dev-app chown -R www-data storage/framework/views`.
- **A UID is an e-mail only together with its mailbox, folder and UIDVALIDITY** (FR08): the session's may be another tab's. A file's name does not say where it came from: store it (`attachments.from_email`).
- **A browser test that needs a full mailbox passes alone and fails in the full run** (R5zy): the specs before it register or move the demo's e-mails, so fewer are left. Make the page smaller (6 e-mails a page) instead of counting on how many there are, and run
  the inbox specs in CI's order.

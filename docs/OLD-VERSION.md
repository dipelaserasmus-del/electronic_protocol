# The old version and the new one: data both ways, backup, restore

Last update: 2026-12-16 18:28 (P24: update --again with a newer version waiting); 2026-12-16 13:38 (P22: `compose_up` / `creds_hint`, the image build over SSH); 2026-12-12 21:27 (Z46 docs audit); 2026-12-12 18:25 (R5zl: the export warns about receipts waiting to be sent); 2026-12-12 16:39 (R5zk: the export warns about e-mails waiting to be moved); 2026-12-11 09:16 (P14: import-old and update put back the code's missing placeholders in storage/); 2026-12-11 00:25 (Z43 docs audit: P13 caught up: import-old copies with `cp -rL`, a junction followed; a linked `arxeio`/`trash` inside the code folder refused); 2026-12-10 14:02 (P12: `status` on an empty database, artisan's errors on stdout); 2026-12-10 03:20 (Z33: import-old opens storage/app after the stamp, every root migrate opens the cache, C22, C30; restore keeps the in-app backups' records, C27); 2026-12-09 23:50 (Z30 audit: P11's `ops.sh update --back` and the update far behind, described in §update); 2026-12-09 14:01 (P10: `ops.sh cleanup`, what it deletes and never deletes); 2026-12-09 13:08 (P09: `ops.sh update`, the update to a new version in one command; how it stays safe while `git` replaces `ops.sh` under it); 2026-12-07 16:04 (AR01c: a locked year is still exported, a removed one has no rows; `import-old` runs `archive:detach --heal`; S08: a role the old code does not know, its users written as Αναθέτων; Z15: the CI job way-back required; P02; the rehearsal on a developer's PC)

The system operator's tool `ops.sh` and the command `legacy:export`: moving all the data from the old version (XAMPP,
PHP 8.1, MariaDB 10.4, upstream code `2f06ea6`) to the new one and **back**, and a backup / restore of everything. None
of it is in the application's pages (owner, 2026-12-01: the way back must exist, for sysops only, should a bug of the
new version stop the work).

## For system operators

The manual explains it: [Back to the old version](manual/sysops/back-to-the-old-version.md),
[Move from the old version](manual/sysops/moving-from-the-old-version.md),
[Backups and restore](manual/sysops/backups-and-restore.md), [Command-line tools](manual/sysops/commands.md).
In short: `./ops.sh backup | restore <folder> | import-old <dump> <old storage/app> | export-old [folder] | status`;
and `./ops.sh update` for a new version ([Updates](manual/sysops/updates.md), P09), `./ops.sh cleanup` for what piles
up ([ops-sh.md](manual/sysops/ops-sh.md#cleanup-what-piles-up), P10).

## For developers and AI assistants

### Where the code is

| What | Where |
|---|---|
| The tool (bash, production server; never dev.sh's stacks unless `OPS_COMPOSE` says so, and never dev.sh's real-data copy: its files and `.env` are elsewhere; to rehearse on a developer's PC use a separate clone, [LOCAL-REAL-DATA.md](LOCAL-REAL-DATA.md#rehearsing-opssh-on-this-computer-port-8090)) | `ops.sh` |
| The database in the old shape | `App\Services\Legacy\LegacyExporter`, command `legacy:export` (`App\Console\Commands\LegacyExport`) |
| The way forward (unchanged; the first move uses it too) | `migrate:adopt-legacy` (`AdoptLegacySchema`), the migrations, `attachments:import`, `attachments:fill-metadata`, `folders:glossary`, `stamp:import` |
| What the old code expects | the upstream code at `2f06ea6` (`git show 2f06ea6:app/Http/Controllers/ProtocolController.php`); its schema = the `2014_*`–`2019_*` migrations |

### How it works

**New → old** (`ops.sh export-old`): `artisan down`, a full backup, `legacy:export`, a copy of `storage/app/arxeio` and
`trash`, a README with the Windows steps. The application stays closed. `LegacyExporter`:

- reads every base table in one `START TRANSACTION WITH CONSISTENT SNAPSHOT`, `time_zone` `+00:00` (like mysqldump);
- writes the DDL from `SHOW CREATE TABLE`, made readable for MariaDB 10.4 (`legacyDdl()`: no `/*!NNNNN … */`, no
  `utf8mb4_0900_*`, no `DEFAULT ENCRYPTION`) and in the old shape: the `DATE_COLUMNS` as `int unsigned`,
  `protocols.diekperaiosi` (text) after `in_paraliptis`;
- rows (`transform()`): dates → `YYYYMMDD` integers; an empty date with a value in `legacy_invalid_dates` gets the old
  value back (D04 in reverse); `diekperaiosi` = `Assignments::asText()` of `protocol_assignments` (`''` when none, as the
  old form writes); a trashed attachment's `savedPath` `trash/…` → `arxeio/…` (the old code looks for the file at
  `str_replace('arxeio','trash', savedPath)`); `configs`: the settings moved to `.env` get their old value (after
  «Παλιά τιμή:») or the old default, the removed ones are added with the old seeder's defaults (`OLD_SETTINGS`),
  `putStamp` = `0`;
- leaves out `migrations` (so `migrate:adopt-legacy` works on the way forward), `protocol_assignments` (rebuilt from
  the text) and `legacy_invalid_dates` (its values went back); `sessions`, `password_resets` etc. without rows;
- keeps the tables only the new version has (audit_log, user_notes, trashed_protocols, folder_*): MariaDB and the old
  code ignore them, and the way forward adopts them (their `create_*_table` migrations are recorded as run; the other
  migrations are idempotent);
- writes `<file>.part`, renames it when complete; last line `-- Export completed <time>`.

**Old → new** (`ops.sh import-old`): `artisan down`, a backup, the old files copied into `local-data/server-files`
with `cp -rL` (when outside the code folder; P13: links are followed, so an `arxeio` that is a Windows junction to
another drive arrives as a real folder; a folder given inside the code folder whose `arxeio` or `trash` is a link is
refused before anything changes, with the `cp -rL` command to use), the dump loaded (`CREATE DATABASE`/`USE` lines
dropped), `migrate:adopt-legacy`,
`migrate`, `rm -rf storage/app/arxeio storage/app/trash`, `attachments:import … --apply`, `fill-metadata`,
`folders:glossary --apply`, `stamp:import local-data/stamp` (if there), `stamp:old` (count only), `chmod -R a+rwX
storage/app`, the code's placeholders put back (P14, below), `artisan up` — the same steps as `./dev.sh real load` and DEPLOYMENT §5.
P14 (the rehearsal, 2026-12-11): the code tracks a few placeholders in the data folders (`storage/app/arxeio/emails/dummy`,
`storage/app/trash/dummy`, `storage/app/arxeio/protocol.sqlite*`); the `rm -rf` above (and a restore) deleted them, and
`update` then stopped on them as «files of the code were changed on the server». `restore_placeholders` (ops.sh) puts
back only the **missing** tracked files under `storage/` (`git ls-files -d`), at the end of `import-old` and before
`update`'s check; a placeholder changed, or any code file outside `storage/`, still stops `update`
(`tests/shell/ops-sh.test.sh`, «P14»).

P22 (the owner over SSH, 2026-12-16): `update`, `--again` and `--back` run `compose up` through `compose_up` (output
through `tee`, kept in a temporary file). A failure whose output has `error getting credentials` / `logon session does
not exist` (Docker Desktop's credential helper `desktop.exe`, unreachable from a Windows OpenSSH session signed in with a
key) gets `creds_hint`'s explanation before the caller's `STOPPED` text: the server's own Ubuntu window, or an empty
`DOCKER_CONFIG` after the owner checks that `compose` and `buildx` are still found (plugins are looked for in
`$DOCKER_CONFIG/cli-plugins`, `cliPluginsExtraDirs`, then the system folders: not checked on Docker Desktop's WSL
integration, so no automatic retry). A new `compose up` in `ops.sh` goes through `compose_up` too; `dev.sh up` has its
own `compose_up_build`.

P24: `update --again` never merges (`[ -z "$again" ] && git merge --ff-only`); when `@{u}` is ahead it now says so
(`newer=1`: the list *NOT taken by --again*, the plan, *2/2 The code stays as it is*, a note after `now:`) instead of
«UPDATE to the newest version». Keep the two paths' texts apart when changing either (`tests/shell/ops-sh.test.sh`, «P24»). The `chmod` comes after the stamp
(Z33, C30): `stamp:import` runs as root, and an emblem file or `stamp/` folder left root's (Flysystem makes new folders
0700) could not be replaced, removed or even seen by the stamp designer (www-data). After every root `migrate`
(`restore`, `import-old`, `update`) ops.sh opens `storage/framework/cache` too (`open_cache`, C22): see BACKUPS.md,
«Before changing it».

**backup**: `database.sql.gz` (mysqldump, checked for `-- Dump completed`), `files.tar.gz` (`storage/app`), `env.txt`
(600), `README.txt`. **restore**: down, a backup of now, the database replaced, `migrate`, `storage/app` moved aside
(`storage/app-before-restore-<time>`) and the archive unpacked, up. Around the load (Z33, C27) the in-app backups'
records and settings (`FullRestores::KEPT_TABLES`, `KEPT_SETTINGS`) are kept as they are now, as a restore from the
page keeps them: `backups:keep-records <file>` before `load_db`, `--put-back` after `migrate` (`KeepBackupRecordsTest`);
the in-app backups' folders stay too, so rows and folders agree (before, the full backups made since lost their rows).
A database with no backups' records at all (a new PC: install steps 1–4, or step 5's empty tables) keeps nothing, so
the old server's records in the loaded dump stay (R5); a missing table is left out. The put-back is one transaction and
takes only the columns each table has now (`update --back` runs the older code with a newer version's rows): a failure
leaves the loaded records, never an emptied table (R6).

- **Detached years (AR01c).** `legacy:export` still exports a year locked for ΑΡΙΑΔΝΗ (it is not removed: it exists
  only in this application and the archive); a year removed for good has no rows left, so the old version never sees
  it again. `import-old` runs `archive:detach --heal` after `migrate` and before the files: a year already removed on
  this server (its ledger in `storage/app/arxeio/backups/`, signed with `APP_KEY`) leaves the old database again.
- **Waiting e-mails (R5zk).** `legacy:export` warns when `inbox_moves` has open rows: those e-mails are registered but still
  in the mail server's inbox, and the old version would offer them as new. The table is exported and ignored there. The same warning for `receipt_retries` (R5zl): the old version does not send those receipts.

### The rules the code keeps (tests check them)

- The live database is only read by `legacy:export`; the file is complete or not there.
- The export loads into **MariaDB 10.4** and gives the old shape (CI job `way-back`); the old code (`2f06ea6`, PHP 8.1)
  works on it: list, protocol, search, settings, users, folders, print, trash pages, a new protocol, a changed
  assignment (P02 report, checked by hand with that code).
- Round trip: new → old → (old edits) → new keeps the old version's changes (assignments added *and removed*, new
  protocols, dates) and the new-only tables, with no pending migration (`LegacyExportTest`).
- `ops.sh`: nothing is replaced without `yes`; every replace / close makes a backup first; a failed step stops before the
  next (an incomplete dump is not kept; a failed load leaves files untouched and the application closed)
  (`tests/shell/ops-sh.test.sh`).
- `ops.sh status` (P12): artisan writes a failed command's error on **stdout** (Laravel's console renders exceptions
  there), so `artisan … 2>/dev/null` hides nothing. `status` captures each answer and reads it: an empty database
  («Migration table not found») is said as «still empty» with `import-old`, a table not created yet as «not there
  yet»; any other error is printed whole with «could not …», never passed off as `none`.

### Before changing it

- **A new migration** that changes a table the old code uses (`users`, `protocols`, `attachments`, `configs`,
  `keepvalues`, `roles`): make sure `legacy:export` still gives the old code what it reads (a renamed or dropped
  column needs a step in `transform()` / `legacyDdl()`), and that the migration is idempotent on a database that
  already has the change (the way forward re-runs every non-`create_*_table` migration). A new table: nothing to do,
  unless its content is derived from an old column (then add it to `SKIP`, like `protocol_assignments`).
- A new setting the old code reads under another meaning: `legacySetting()`.
- **A new role** (S08): the old code knows four, by name (its middleware refuses any other, and has no home page for
  it). `transform()` leaves the row of `Υπεύθυνος Πρωτοκόλλου` out and writes its users as Αναθέτων; after a move
  forward again the role is back (its migration) and an administrator gives it to them again.
- `ops.sh` runs on the production server (WSL Ubuntu); keep it free of developer assumptions (no `.env.development`,
  no `local-data/db`).
- **`update` (P09) replaces `ops.sh` while it runs.** The `update` branch checks (no tracked change, on a branch with
  an upstream, fast-forward only), asks `yes`, closes, backs up, `git merge --ff-only @{u}`, then `exec`s the **new**
  `ops.sh _update-steps <old commit> <backup>`: everything after the pull (containers, `--build` when `Dockerfile` or
  `docker/` changed between the two commits, composer, `migrate`, restart, `up`) lives there, so a new step belongs
  in `_update-steps` and takes effect on the update that brings it. Both branches end in `exit` / `exec`: bash reads a
  script as it goes, and nothing after the `case` may be read from a file `git` just replaced. Keep `_update-steps`'s
  arguments stable (an older `update` calls the newer one). A failed step leaves the application closed and prints
  `update --again` and the way back, `update --back <backup>` (P11): the version comes from the backup's
  `README.txt` («code version:»), a backup of now (`before-back-*`) is made **before** the code moves (its README names
  the version that ran with that data; one made by `restore` after the move named the older one), the **branch** is moved back with `git reset --hard` (a detached checkout left
  `master` on the new commit, so a later `update` said «newest» and skipped `migrate`), then `up -d` (`--build` when
  the image differs), `composer install`, `restart app scheduler`, and `exec` of the old version's `ops.sh restore
  <backup> --yes` with `OPS_BACKUP_MADE=<before-back folder>` (its own `restore`, arguments unchanged since P02: keep
  them so; a `restore` that knows `OPS_BACKUP_MADE` skips its own backup, an older one makes a second, harmless one). The list of new commits is cut by
  `git log --max-count`, never `| head` (SIGPIPE under `pipefail`). After the move back `./ops.sh` is the older
  version's (before P11 it took `--back` for a forward update): a failure from then on prints plain commands
  (`back_failed`), never «again: `./ops.sh update --back`».
- **`cleanup` (P10)** deletes only what `ops.sh` itself leaves: `before-*` backups beyond the newest `--keep` (3), by
  the date-time at the end of the name (`stamp_of`, which also reads the `-YYYYMMDD-HHMM` of a restore by hand);
  `storage/app-before-restore-*` and `.env.before-backup-key-*` older than a week by that date; `local-data/server-files`
  by its modification time after 30 days; `docker image prune -f` and `docker builder prune -f --filter until=720h`.
  Never `protocol-backup-*` (the operator's own), the in-app backups or a volume. A new kind of leftover a command
  makes belongs in its list, with a test; `update` prunes only after its own `--build`.

### Tests

`tests/Feature/LegacyExportTest.php` (DDL, round trip through the mysql client), `tests/shell/ops-sh.test.sh` (fake
docker, and for `update` a bare repository as GitHub with a server's and a developer's clone; CI `dev-sh` job), CI job `way-back` (MariaDB 10.4; a required check of `master` since Z15, owner 2026-12-02). The check with the real old code: [P02 report](reports/P02.md).

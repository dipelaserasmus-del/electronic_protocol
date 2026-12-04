# R6z — English names in the backups' folders and files

Date: 2026-12-05 00:45 · Asked by the owner (2026-12-05)

## What was asked

«Please use English words for the standardized filenames in the backup structure, e.g. plires should be full-backup (or
equivalent), antigrafa should be copies, etos should be year, vasi should be database.»

## What changed

**The names:**

| Before | Now |
|---|---|
| `plires/` (in the chosen folder, or `storage/app/arxeio/backups/plires`) | `full-backups/` |
| `plires/antigrafa/plires-<date>_<time>/` | `full-backups/copies/full-<date>_<time>/` |
| `…/vasi.sql.gz` | `…/database.sql.gz` (also the download: `full-…-database.sql.gz`) |
| `plires/arxeia/<ab>/<sha256>` | `full-backups/store/<ab>/<sha256>` |
| `plires/etisia/etos-<year>.zip` (inside `vasi.sql.gz`, `arxeia/<path>`) | `full-backups/yearly/year-<year>.zip` (inside `database.sql.gz`, `files/<path>`) |
| daily `imerisio-<day>_<time>.zip` (inside `protokolla-<day>.csv`, `synimmena/`) | `daily-<day>_<time>.zip` (inside `protocols-<day>.csv`, `attachments/`) |

`manifest.json` and the `daily` folder already had English names. The page's Greek texts are unchanged: these are the
names on the disk.

**Backups made before keep working.** `BackupLayout` renames the four folders once, on the same disk. A rename is
instant and nothing is copied. It then moves the paths the database holds for them (full backups, year archives).
- It runs in the update's migration.
- At each full-backup run, it also covers a backups' disk that was not plugged in during the update.
- It runs in the emergency restore when the folder given still has the old names (an e-mail sent before the update).
- It looks in the app's own folder, the chosen one, and any older folder the backup rows still name (a folder chosen
  before the current one; found by the automated review).
- It never merges: if both the old and the new folder exist, it leaves both and logs it.
- If the rename fails (for example, the folder belongs to another user), a backup fails with a message instead of
  starting a new layout next to the old one, which would block the rename for good (found by the automated review).

Inside the renamed folders the old names stay: `plires-…`, `vasi.sql.gz`, `etos-<year>.zip`, `imerisio-….zip`. The
checks, the restore and the downloads read both, and the old ones leave with the usual retention. `ops.sh backup`
leaves out the full backups under either name.

**Documents:**
- the sysops page *Backups and restore* now shows the layout as a tree with what each part holds (the owner asked
  whether this was written down), and a note on the older names;
- BACKUPS.md, FILES.md, SETTINGS.md, the admin manual, the sysops index and the ops.sh guide use the new names;
- two manual pictures retaken (`admin-backups`, `admin-settings-backups`).

Planned next, from the same message: **P05**, `./ops.sh export-full <name> <folder>`, a full backup written out as
`database.sql.gz` and `files/` with every file under its real name.

## How it was verified

- New `BackupLayoutTest` (7 tests):
  - a new backup's paths, database file and download name are the new ones;
  - a backup turned into the old layout (folders, name, `vasi.sql.gz`, rows, a year archive) is renamed by the
    migration's step. Its rows move, its database is found, its check passes, it downloads, and the next backup
    reuses its stored files (nothing copied again);
  - a chosen folder with the old layout is renamed at the next backup;
  - backups in a folder chosen before the current one are renamed too (review);
  - a failed rename stops the backup, with nothing written next to the old folder; once the rename can work, the next
    backup renames and is made (review);
  - when both folders exist, nothing is merged;
  - the name patterns accept both the new and the old names.
- `FullRestoreTest`: the emergency restore given an old-layout folder renames first, restores, and moves every row.
- All backup test classes pass (170 tests), and the ops.sh shell test passes; it now also checks that the old folder
  is left out of `ops.sh backup`.
- Browser: `backup.spec.js` and `daily-backup.spec.js` (7 tests, including the restore) against an app and scheduler of
  this branch (port 8094, its own database). The backups it made are in `full-backups/copies/full-…` and `store/`, and
  the daily one is `daily-….zip`.

## Owner actions

- Try the step in [OWNER-TODO](../../OWNER-TODO.md). After *Update* (with its `migrate`), the backups already made on
  the demo and on your real copy are in `full-backups/` and still listed, checked and restorable.

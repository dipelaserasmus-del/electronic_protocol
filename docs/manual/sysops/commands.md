# Commands

This page lists the commands of the application (`php artisan …`) that an operator may need, what each one does,
and whether it changes data.

## How to run a command

In the Ubuntu window, in the code folder, through the `app` container:

```bash
cd ~/electronic_protocol
docker compose exec app php artisan <command>
```

For example `docker compose exec app php artisan migrate:status`. A path given to a command (such as
`local-data/stamp`) is inside the code folder.

To see every command with one line of help, or the help of one command:

```bash
docker compose exec app php artisan list
docker compose exec app php artisan help attachments:import
```

Commands run inside the container as `root`. After a command that writes files, give the rights back to the web
server:

```bash
docker compose exec app chmod -R a+rwX storage
```

Make a backup before any command marked **changes data** ([Backups and restore](backups-and-restore.md)).

## Summary

| Command | Changes data? | When |
|---|---|---|
| `about` | no | to see versions and settings |
| `migrate:status` | no | after an update |
| `migrate --force` | **yes** (tables) | after every update; after loading an old database |
| `migrate --force --seed` | **yes** | once, on a new empty installation |
| `migrate:adopt-legacy` | **yes** (records only) | once, after loading the old version's database |
| `key:generate --force` | **yes** (`.env`) | once, at installation |
| `attachments:import` | only with `--apply` | once, at the move from the old version |
| `attachments:fill-metadata` | **yes** (database) | after `attachments:import` |
| `folders:glossary` | only with `--apply` | once, at the move from the old version |
| `stamp:import` | **yes**, except with `--preview` | to load the official stamp |
| `stamp:old` | only with `--apply` or `--none-stamped` | once, at the move from the old version |
| `attachments:purge-trash` | **yes** (deletes for good) | runs by itself daily; by hand if needed |
| `audit:purge` | **yes** (deletes old history) | runs by itself daily; by hand if needed |
| `down` / `up` | no (the application closes / opens) | during a restore or long work |
| `config:clear` | no | only if someone ran `config:cache` |

## Information

- **`about`** — the Laravel and PHP versions, the environment, whether debug is on, the drivers in use.
- **`migrate:status`** — every database change of the code and whether it has been applied (*Ran*) or not
  (*Pending*).

## Installation and updates

- **`migrate --force`** — applies the database changes of a new version. It never deletes protocols. `--force` is
  needed because the server is in `production`.
- **`migrate --force --seed`** — on an **empty** database only: creates the tables, the four roles and the default
  settings. Never on a database with data.
- **`migrate:adopt-legacy`** — for the old version's database, which was made without the list of applied changes.
  It marks the existing tables as already created, so that `migrate` adds only what is new. It does nothing on a
  database that already has that list, or on an empty one.
- **`key:generate --force`** — writes a new `APP_KEY` into `.env`. Everyone is signed out; no data is lost.

## Moving from the old version

These commands are used once, in the order of [Move from the old version](moving-from-the-old-version.md).

- **`attachments:import <folder> [--apply] [--list]`** — copies the old server's attachment files into
  `storage/app`, to the places the database names. `<folder>` is the old server's `storage/app` folder (with `arxeio`
  inside), for example `local-data/server-files`. Without `--apply` it only counts what it would copy and what it
  cannot find. `--list` also prints the file names (private: do not send them to anyone). It never changes the
  source folder, and it keeps a file that is already in place.
- **`attachments:fill-metadata [--all]`** — writes into the database the size and the fingerprint (SHA-256) of each
  attachment file that has none. *Πιθανές διπλές καταχωρίσεις* uses them. `--all` measures every file again. The files
  are only read.
- **`folders:glossary [--apply] [--brief]`** — the folders' full descriptions and the agreed merges of folders (for
  example Φ.43 into Φ.46, with their files). Without `--apply` it only shows what it would do. `--brief` shows counts
  only. (`--docs` is for developers.)
- **`stamp:import <folder> [--preview]`** — loads the stamp's design (`template.json`) and picture (`emblem.png`) from
  the folder, for example `local-data/stamp`. It replaces the current stamp. `--preview` only draws it into
  `<folder>/preview.png`, so you can look at it first.
- **`stamp:old [--list] [--apply] [--none-stamped]`** — files saved by the old version with its stamp inside.
  Without options it only counts them; `--list` shows one line per file.
  - `--none-stamped`: the old server never stamped; no file is marked as stamped any more. No file is read or changed.
    This is the right choice for a server that never stamped.
  - `--apply`: takes the old stamp out of the PDF files (the files as they were are kept in
    `storage/app/stamp-originals`). Do not use it on a server that never stamped.

## Clean-ups

Both run by themselves once a day (see [Daily operation](daily-operation.md)). Run them by hand only to see their
result at once.

- **`attachments:purge-trash`** — deletes for good the protocols and the attachment files that have been in the trash
  longer than *Ρυθμίσεις → Κάδος* allows. With 0 days it deletes nothing.
- **`audit:purge`** — removes the history entries older than `AUDIT_KEEP_DAYS`. With an empty value or 0 it removes
  nothing.

## Maintenance

- **`down`** — closes the application: every page shows «Be right back.» (error 503). The commands keep working.
- **`up`** — opens it again.
- **`config:clear`** — removes a cached copy of the configuration. The server does not use one; run it only if
  someone ran `config:cache`, then `docker compose restart app`.
- **`tinker`** — a PHP console inside the application. It can change anything; use it only for a step written in this
  manual (for example a new password in [Troubleshooting](troubleshooting.md#sign-in-problems)).

## Never on the server

These commands delete or replace the database: **`migrate:fresh`**, **`migrate:refresh`**, **`migrate:reset`**,
**`migrate:rollback`**, **`db:wipe`**, and **`db:seed`** on a database with data. They exist for the developers'
copies only.

The same is true of the Docker command `docker compose down -v`, which deletes the database volume.

## See also

- [Move from the old version](moving-from-the-old-version.md)
- [Updates](updates.md)
- [Daily operation](daily-operation.md)
- [Backups and restore](backups-and-restore.md)

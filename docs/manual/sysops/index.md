# System operator's manual

This manual is for the person who installs, runs, updates, backs up and repairs the server of the
«Ηλεκτρονικό Πρωτόκολλο» application.

Everyday use of the application is in the [user manual](../user/index.md). The administration pages inside the
application (*Διαχείριση*: users, settings, backups, logs) are in the [administrator manual](../admin/index.md).

## What the server is made of

The application runs with **Docker** on one PC of the office. On Windows 11 this is **Docker Desktop** with the
**WSL 2** back end and an **Ubuntu** system inside WSL. Three containers work together:

| Container | What it does | Image |
|---|---|---|
| `nginx` | The web server. It receives the browsers' requests on port 80 (or `APP_PORT`) and passes them to `app`. | `nginx:stable` |
| `app` | The application: PHP 8.5 (PHP-FPM) with Laravel. It also builds the pages' styles and scripts when they change. | `electronic-protocol-app`, built from the `Dockerfile` (Ubuntu 26.04) |
| `db` | The database: MySQL 8.4. Only `app` can reach it; it has no port open to the network. | `mysql:8.4` |

All three restart by themselves (`restart: unless-stopped`) when Docker Desktop starts.

## Where things live

All paths are inside the **code folder**, normally `~/electronic_protocol` in Ubuntu. From Windows the same folder is
`\\wsl$\Ubuntu\home\<your user>\electronic_protocol`.

| What | Where | Notes |
|---|---|---|
| The code | the code folder (a `git` copy) | The `app` and `nginx` containers see this folder directly (it is mounted, not copied). |
| The settings of the server | `.env` in the code folder | Passwords, addresses, mail accounts. Never share it. See [Configuration](configuration.md). |
| The attachment files | `storage/app/arxeio` | One folder per protocol folder. |
| Deleted files (the trash) | `storage/app/trash` | Kept for the days set in *Ρυθμίσεις → Κάδος*. |
| The database backups | `storage/app/arxeio/backups` | `.sql.gz` files made in *Διαχείριση → Backup*. |
| The stamp's picture | `storage/app/stamp` | |
| The logs | `storage/logs` | `laravel.log` or one file per day. |
| The database itself | the Docker volume `dbdata` | Its full name is `electronic_protocol_dbdata` (the folder name + `_dbdata`). It is not a folder you can open. |
| The web server's settings | `docker/nginx/conf.d/app.conf` | |
| PHP's limits | `docker/php/local.ini` | Upload size 64 MB. |
| MySQL's settings | `docker/mysql/my.cnf` | |

**Important:** the database lives only in the Docker volume. `docker compose down -v` deletes it. Never use `-v` on
a working server.

## How to type the commands

Unless a page says otherwise, open the **Ubuntu** window (Start menu → *Ubuntu*) and go to the code folder first:

```bash
cd ~/electronic_protocol
```

Commands of the application are run inside the `app` container, for example:

```bash
docker compose exec app php artisan about
```

To see whether the three containers are running:

```bash
docker compose ps
```

## Pages of this manual

1. [Install a new server](install.md): Docker Desktop, Ubuntu, the code, `.env`, the first administrator.
2. [Move from the old version](moving-from-the-old-version.md): from XAMPP to Docker on the same PC, with the
   data, a rehearsal and the way back.
3. [Configuration](configuration.md): every value of `.env`, its meaning and its default.
4. [Backups and restore](backups-and-restore.md): what a backup holds, how to copy it off the PC, how to restore.
5. [Updates](updates.md): a new version of the application, security updates of the images, versions.
6. [Daily operation](daily-operation.md): what runs by itself, the logs, disk space, the history's retention.
7. [Troubleshooting](troubleshooting.md): the page does not open, errors 502 / 504, e-mail, uploads, sign-in.
8. [Commands](commands.md): the `artisan` commands an operator may need, and which of them change data.
9. [Security](security.md): what the application does by itself and what the operator must do.

## See also

- [User manual](../user/index.md)
- [Administrator manual](../admin/index.md)

# Updates

This page updates the application to a new version, applies the security updates of PHP, MySQL and nginx, and
shows how to check which versions are running.

Do updates outside office hours, and make a full backup first (database, files and `.env`):

```bash
cd ~/electronic_protocol
./ops.sh backup
```

See [Backups and restore](backups-and-restore.md). If a new version has a bug that stops the work, the way back to
the last good state is `./ops.sh restore` with that backup; the way back to the old XAMPP version is
[Back to the old version](back-to-the-old-version.md).

## Update the application

In the Ubuntu window:

```bash
cd ~/electronic_protocol
git pull
docker compose exec -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer app composer install --no-dev --optimize-autoloader --no-interaction
docker compose exec app php artisan migrate --force
docker compose up -d
docker compose restart app scheduler
```

- `git pull` brings the new code.
- `composer install` brings the PHP libraries of the new version.
- `migrate --force` changes the database tables for the new version. It never deletes protocols.
- `up -d` starts a container that the new version added (for example `scheduler`); it changes nothing otherwise.
- `restart app scheduler` makes PHP read the new code and settings, also for the timed jobs.

**The pages' styles and scripts are rebuilt by themselves** when the `app` container starts, if their sources
changed. The first start after such an update takes a minute or two longer. To follow it:

```bash
docker compose logs -f app
```

The line «Building the frontend (public/build)...» appears while it works. Press *Ctrl+C* to stop following the log
(the container keeps running).

If the new version changed the `Dockerfile` or the files in `docker/`, rebuild the image as well:

```bash
docker compose up -d --build
```

Then open the application and check *Λίστα* and one protocol.

### If `git pull` refuses

`git pull` refuses when a file of the code was changed by hand on the server. See which files:

```bash
git status
```

Do not change files of the code on the server; settings belong in `.env`, which `git` does not touch. To throw away a
change to one file and take the official one:

```bash
git checkout -- docker/nginx/conf.d/app.conf
```

(Use the file name that `git status` showed.)

## Security updates of PHP, MySQL and nginx

The images get security fixes from Ubuntu, MySQL and nginx. Take them every few months, and soon after an important
security warning:

```bash
cd ~/electronic_protocol
docker compose build --pull
docker compose pull db nginx
docker compose up -d
```

- `build --pull` builds the `app` image again from the newest Ubuntu 26.04 image.
- `pull db nginx` downloads the newest `mysql:8.4` and `nginx:stable` images (patch versions only: 8.4 stays 8.4).
- `up -d` replaces the containers that changed. The database and the files are kept.

Docker reuses the steps of an earlier build when it can. To be sure that the newest Ubuntu packages (PHP among them)
are installed, build without that reuse:

```bash
docker compose build --pull --no-cache app
docker compose up -d
```

Old images stay on the disk after an update. To remove the ones no container uses:

```bash
docker image prune -f
```

## Docker Desktop and Windows

- Keep **Windows** updated (*Settings → Windows Update*).
- Keep **Docker Desktop** updated: it shows a notice when a new version exists (*Settings → Software updates*).
- After a Windows update that restarts the PC, someone must sign in to Windows so that Docker Desktop and the
  containers start.

## Check the versions

```bash
cd ~/electronic_protocol
git log -1 --format='%h %ci %s'
docker compose exec app php -v
docker compose exec db mysql --version
docker compose exec nginx nginx -v
docker compose exec app php artisan about
```

`php artisan about` shows the Laravel version, the environment (`production`), whether debug is off, and the
drivers in use.

To see whether every database change of the version has been applied:

```bash
docker compose exec app php artisan migrate:status
```

Every line must say *Ran*. A line with *Pending* means that `migrate --force` was not run after the update. Until it
is, the timed jobs that use the database (backups, archive, clean-ups) are paused, with one warning an hour in the log
([Timed jobs paused after an update](daily-operation.md#timed-jobs-paused-after-an-update)).

## If an update goes wrong

1. Look at the error: `docker compose logs app` and *Διαχείριση → Αρχεία καταγραφής*.
2. To go back to the previous version of the code, find it and check it out:
   ```bash
   git log --oneline -5
   git checkout <the previous commit>
   docker compose exec -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer app composer install --no-dev --optimize-autoloader --no-interaction
   docker compose restart app
   ```
3. If `migrate` had already changed the database, restore the backup made before the update
   ([Backups and restore](backups-and-restore.md)).
4. To return to the newest version later: `git checkout master`, then the update steps again.

## See also

- [Backups and restore](backups-and-restore.md)
- [Command-line tools](commands.md)
- [Troubleshooting](troubleshooting.md)

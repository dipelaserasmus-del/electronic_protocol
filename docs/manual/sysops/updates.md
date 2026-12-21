# Updates

This page updates the application to a new version, applies the security updates of PHP, MySQL and nginx, and
shows how to check which versions are running.

Do updates outside office hours: the application closes for a few minutes. The update makes its own backup first;
if a new version has a bug that stops the work, the way back to the last good state is in
[If an update goes wrong](#if-an-update-goes-wrong), and the way back to the old XAMPP version is
[Back to the old version](back-to-the-old-version.md).

## Update the application

In the Ubuntu window:

```bash
cd ~/electronic_protocol
./ops.sh update
```

1. It checks that no code file was changed by hand on the server (see [below](#if-the-update-stops-before-it-starts)),
   downloads the new version and lists what is new, newest first. With nothing new it says
   «Already the newest version» and changes nothing.
2. It asks you to type `yes`.
3. It **closes** the application (the pages say it is under maintenance) and makes a **backup** of the database, the
   files and `.env` in `~/protocol-backups/before-update-<date>_<time>`, as `./ops.sh backup` does
   ([Backups and restore](backups-and-restore.md)). If the backup fails, nothing is updated and the application opens
   again.
4. It takes the new code, then:
   - starts the containers, also one the new version added (for example `scheduler`); if the new version changed the
     `Dockerfile` or the files in `docker/`, it first **rebuilds the image** (this can take some minutes);
   - installs the PHP libraries of the new version (`composer install`);
   - changes the database tables for the new version (`migrate`; it never deletes protocols);
   - restarts `app` and `scheduler`, so that PHP reads the new code, also for the timed jobs;
   - **opens** the application and prints the version it now runs and the backup it made; after a rebuild it removes
     the image the rebuild replaced (it has no name and is never used again).

Each update leaves its backup in `~/protocol-backups`. When there are more than 3 of them it says so:
`./ops.sh cleanup` deletes all but the newest 3 (and other leftovers, after asking).

**The pages' styles and scripts are rebuilt by themselves** when the `app` container starts, if their sources
changed. The first page after such an update takes a minute or two longer. To follow it:

```bash
docker compose logs -f app
```

The line «Building the frontend (public/build)...» appears while it works. Press *Ctrl+C* to stop following the log
(the container keeps running).

Then open the application and check *Λίστα* and one protocol.

`./ops.sh update` takes its steps after the new code from the **new** `ops.sh`: a version that needs one more step
brings that step with itself. (The first time, the server needs a version of the code that has the command: one that
came with the move, or after one update by hand, below.)

### If the update stops before it starts

It changes nothing and says why:

- **«files of the code were changed on the server»**: a file was edited by hand on the server, and the new version
  would overwrite it or refuse to come in. It lists the files. Settings belong in `.env`, which the update never
  touches. To throw away a change to one file and take the official one:

  ```bash
  git checkout -- docker/nginx/conf.d/app.conf
  ```

  (Use the file name the message showed.) Then `./ops.sh update` again.

  The code also keeps a few empty placeholder files in the data folders (`storage/app/arxeio/emails/dummy`,
  `storage/app/trash/dummy`, `storage/app/arxeio/protocol.sqlite*`). `import-old` and a restore empty those folders.
  The update puts back the ones that are missing by itself and says so («placeholder file(s) of the code put back»):
  they never stop it. A placeholder that was *changed*, or any other code file, still stops it as above. (An `ops.sh`
  older than this rule stopped on them too: `git checkout -- storage`, then `./ops.sh update`.)
- **«the files could not be archived (tar exit 2)»**, after lines `tar: app/…: Cannot open: Permission denied`: the
  backup before the update could not read a folder the application made (`stamped`, `mail-cache`, `livewire-tmp`, a
  new folder under `arxeio`). Such folders were closed to everyone but the web server; `ops.sh` now opens them for
  reading first (from inside the container) and the application makes new ones readable. With an `ops.sh` older than
  this, open them yourself, then `./ops.sh update` again:

  ```bash
  docker compose exec app chmod -R a+rX storage/app
  ```
- **«the code is on an older version chosen by hand»**: someone ran `git checkout <commit>`, so the code is on an
  older commit and not on a branch. `git checkout master`, then `./ops.sh update`. (The way back of
  `./ops.sh update --back` keeps the branch and never leads here.)
- **«could not be downloaded»**: no internet, or GitHub cannot be reached. Try again later.
- **«does not follow GitHub's (no upstream)»**: the code folder was not made with `git clone`, or its branch was
  changed by hand. Run `git branch --set-upstream-to=origin/master`, then `./ops.sh update`.
- **«the code on the server has its own commits that GitHub's version lacks»**: someone committed on the server.
  Nothing was changed; ask the developer before going on.

### If a step fails

The application stays **closed** and the message says what failed (above it) and the two ways on:

- fix the cause (for example free space: `./ops.sh status`) and run the steps again on the same code:
  ```bash
  ./ops.sh update --again
  ```
  (`--again` runs every step once more, the image rebuilt, after a new backup; also useful when an update was
  interrupted, for example by a power cut. It never takes new code: if GitHub has a newer version meanwhile, it lists
  it as *NOT taken by --again* and says at the end that `./ops.sh update` takes it; run that afterwards.)
- or go back to the version before, with its data: `./ops.sh update --back` (the message prints it with the
  backup's folder), as in [If an update goes wrong](#if-an-update-goes-wrong).

**«error getting credentials … A specified logon session does not exist»** while the image is built: Docker asks for
the logins it keeps before every image build, even when it only needs public images; with Docker Desktop they are kept
in Windows' Credential Manager, which a terminal opened over SSH with a key cannot reach. `./ops.sh` says so below
Docker's message. Either:

- over SSH, **once for good** (recommended; confirmed with Docker Desktop's WSL integration), an empty Docker
  configuration for your sessions, then a new SSH session and `./ops.sh update --again`:
  ```bash
  mkdir -p ~/.docker-nocreds && echo '{}' > ~/.docker-nocreds/config.json
  echo 'export DOCKER_CONFIG=$HOME/.docker-nocreds' >> ~/.bashrc
  ```
  What it changes, how to check and undo it: [Remote terminal (SSH)](remote-terminal.md) (*Building the application's
  image*). Only this once instead: `DOCKER_CONFIG=~/.docker-nocreds ./ops.sh update --again`. If in doubt, check first
  that Docker finds its parts with it (both must answer):
  `DOCKER_CONFIG=~/.docker-nocreds docker compose ps && DOCKER_CONFIG=~/.docker-nocreds docker buildx version`; or
- run `./ops.sh update --again` in the server's own Ubuntu window (at the server itself, or over a remote desktop).

Updates that do not rebuild the image, backups and restores work over SSH as they are. Setting up SSH, and what else
works differently over it: [Remote terminal (SSH)](remote-terminal.md).

### By hand

What `./ops.sh update` does, step by step (for a server whose `ops.sh` does not have the command yet):

```bash
cd ~/electronic_protocol
./ops.sh backup
git pull
docker compose up -d                  # add --build if the Dockerfile or docker/ changed
docker compose exec -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer app composer install --no-dev --optimize-autoloader --no-interaction
docker compose exec app php artisan migrate --force
docker compose restart app scheduler
```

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

Old images stay on the disk after a security update. To remove the ones no container uses, and the old build cache:

```bash
./ops.sh cleanup
```

(`./ops.sh update` removes by itself the image its own rebuild replaced.)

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

Anyone signed in sees the application's own version without a command: *Πληροφορίες εφαρμογής…* in the user menu,
*Έκδοση*, the date and the id of the last change (the same as `git log` above).

To see whether every database change of the version has been applied:

```bash
docker compose exec app php artisan migrate:status
```

Every line must say *Ran*. A line with *Pending* means that `migrate --force` did not run after the update (`./ops.sh update --again` runs it). Until it
is, the timed jobs that use the database (backups, archive, clean-ups) are paused, with one warning an hour in the log
([Timed jobs paused after an update](daily-operation.md#timed-jobs-paused-after-an-update)).

## If an update goes wrong

1. Look at the error: the update's message, `docker compose logs app` and *Διαχείριση → Αρχεία καταγραφής*.
2. To go back to the version before the update, with its data:
   ```bash
   ./ops.sh update --back
   ```
   It takes the newest `~/protocol-backups/before-update-…` (or the folder you give:
   `./ops.sh update --back ~/protocol-backups/before-update-<date>_<time>`, as the failed update printed it), reads
   in its `README.txt` which version of the code it was made with, and asks `yes`. Then it closes the application,
   backs up the present state first (`~/protocol-backups/before-back-<date>_<time>`, with the version running now, so
   `./ops.sh update --back` with that folder would bring this state back too), moves the code back to that version, rebuilds the image if that version had another, installs that version's PHP
   libraries, restarts `app` and `scheduler`, and runs `./ops.sh restore` with the backup: the database and the
   files as they were before the update, and the application opens
   ([Backups and restore](backups-and-restore.md)). What was registered after the update is not in that backup.
3. To try the newest version again later (after a fix on GitHub, or the cause fixed on the server):
   `./ops.sh update`. The way back moved the code's branch back too, so the update finds the new version new again
   and does every step.

## See also

- [Backups and restore](backups-and-restore.md)
- [Command-line tools](commands.md)
- [Troubleshooting](troubleshooting.md)

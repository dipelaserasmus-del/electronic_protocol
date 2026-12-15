# The archive of old years

The administrators keep old protocol years in an **archive**: one folder per year (a *package*), read by the separate
application ΑΡΙΑΔΝΗ, and openable with no application at all. The application writes the packages from
*Διαχείριση → Παλαιά έτη (ΑΡΙΑΔΝΗ)* ([the administrator's page](../admin/old-years.md)). Your part: the folder.

## Choose the folder

- **Where:** another drive or a network share, not the disk of the database. About **72 GB per year**, and the
  archive keeps every year for ever.
- **Not encrypted:** the packages are plain folders that open in a browser. Put the folder where only the office can
  reach it, and keep a **second copy** on another disk.
- **In `.env`:** `ARCHIVE_DIR`, the folder as Ubuntu sees it, e.g. `/mnt/e/protocol-archive` for
  `E:\protocol-archive`. Empty: `storage/archive` inside the application's folder (only for trying it out).

## Set it

1. Create the folder, e.g. on Windows `E:\protocol-archive`.
2. In the application's folder, in `.env`: `ARCHIVE_DIR=/mnt/e/protocol-archive`.
3. Apply it, and let the application write into it:

   ```bash
   docker compose up -d
   docker compose exec app chmod a+rwx /mnt/archive
   ```

4. Ask an administrator to open *Παλαιά έτη (ΑΡΙΑΔΝΗ)*: it shows the folder as *διαθέσιμος* and its free space.

The containers always see the folder as `/mnt/archive`, whatever `ARCHIVE_DIR` is.

## What is in it

```
E:\protocol-archive\
  index.html            # the list of the years (open it in a browser)
  2019\                 # one package per year: never change, rename or add anything inside
    index.html          # search, protocols, files, the register by month
    README.txt          # the same, in Greek, and how to check the folder
    SHA256SUMS          # the fingerprint of every file of the package
    ...
  .2020.partial\        # a package being written (removed if it fails)
```

## Check a package from the command line

```bash
docker compose exec app php artisan archive:check /mnt/archive/2019            # every file (hours for 72 GB)
docker compose exec app php artisan archive:check /mnt/archive/2019 --quick    # sizes only (minutes)
```

`✓ Year 2019: … all correct` or the list of problems (in English; the «Παλαιά έτη (ΑΡΙΑΔΝΗ)» page shows them in Greek). With no application at all, from the package's folder:
`sha256sum -c --quiet SHA256SUMS` on Linux, or the PowerShell line in its `README.txt` on Windows.

## ΑΡΙΑΔΝΗ, the reader

ΑΡΙΑΔΝΗ is installed from its own repository next to this application (usually on the same computer) and reads the
same folder, read-only: in its `.env`, `ARCHIVE_DIR` is the same path as here. Its system operator's manual:
[install, configuration, maintenance](https://github.com/dipelaserasmus-del/ariadne/blob/master/docs/manual/sysops/index.md)
(`./ariadne.sh up`, port 8088).

<a id="ariadnes-address"></a>
## ΑΡΙΑΔΝΗ's address

After ΑΡΙΑΔΝΗ is installed, give its address (as the users' browsers reach it, e.g. `http://192.168.1.10:8088`) to an
administrator: *Ρυθμίσεις → Αρχείο παλαιών ετών (ΑΡΙΑΔΝΗ)*. The protocol numbers of years moved to the archive then
open there. With the office's names, that address is `http://ariadne.protokollo.local:8088`
([The office's names](lan-names.md)).

### The search in ΑΡΙΑΔΝΗ: the server must reach it

With the setting *Αναζήτηση και στην ΑΡΙΑΔΝΗ* (off by default) the search results also show how many protocols ΑΡΙΑΔΝΗ
finds in the archived years ([the user's page](../user/search.md#ariadne)). For this the application's **server**, not
the browser, asks ΑΡΙΑΔΝΗ (its page `/search/count`, which answers only counts per year). It waits at most a second,
keeps an answer for 5 minutes, and after a failure does not ask again for 60 seconds; the search itself always works.

- **ΑΡΙΑΔΝΗ on another computer of the network:** the address the browsers use (e.g. `http://192.168.1.10:8088`)
  normally works for the server too. Nothing to do.
- **ΑΡΙΑΔΝΗ on the same computer, or an address the server cannot reach:** inside the `app` container `localhost` is
  the container itself, so `http://localhost:8088` fails there. Set `ARIADNE_INTERNAL_URL` in `.env`
  ([Configuration](configuration.md)), e.g. `http://host.docker.internal:8088` (`docker-compose.yml` maps
  `host.docker.internal` to the computer), then `docker compose up -d` (a container made before this version gets
  the name) and `docker compose restart app` (it reads `.env` again). The button *Αναζήτηση στην ΑΡΙΑΔΝΗ* still opens
  the browsers' address.
- **Check it** from the container, with the address the server uses:

  ```bash
  docker compose exec app curl -s "http://host.docker.internal:8088/search/count?q=test"
  ```

  A reply such as `{"format":1,"ready":true,…}` means the server reaches ΑΡΙΑΔΝΗ. Then search in the application for a
  word you know is in an archived year. Still no box: with `LOG_LEVEL=info` for a while, the logs (`storage/logs`)
  show `ARIADNE count unavailable` with the reason (never the search words).
- **Privacy:** the search words travel in the address of each request, so they are written to **ΑΡΙΑΔΝΗ's access log**
  (its web server's log), as for anyone who searches in ΑΡΙΑΔΝΗ directly. Guard that log as you guard the archive.
  An ΑΡΙΑΔΝΗ older than this feature answers `404` and the box simply does not appear: update ΑΡΙΑΔΝΗ.

## Years moved to the archive, and restores

A year removed for good from the application must never come back with an older database. The application keeps its
record in its database and in a signed file, `detached-years.json` (signed with `APP_KEY`: keep `.env`), in three
places: `storage/app/arxeio/backups/`, the full backups' folder, and the archive folder (`.detached-years.json`). Leave
them alone.

- `./ops.sh restore`, `restore-full` and `import-old` run `php artisan archive:detach --heal` before the application
  opens: the rows of such a year are removed again, and its files only if they are exactly the archive's.
- If you load a database **by hand**, run the same before `artisan up`:

  ```bash
  docker compose exec -u www-data app php artisan archive:detach --heal
  ```

- The `scheduler` container runs `archive:detach` every minute (it does nothing when no year is in the archive). It
  also does the two steps an administrator asks for on *Παλαιά έτη* (the lock's check, the removal): they wait for it,
  so keep the `scheduler` running. A removal that the server's stop cut in the middle goes on by itself at its next run;
  one that stopped on a file that differs from the archive's copy waits for an administrator (*Συνέχεια…*, after the
  right file is put back, e.g. from a backup).
- While a year is being removed, full backups and packages wait for it, and a restore from the backups page is refused
  until the step ends (`./ops.sh restore-full` too; only the emergency recovery does not wait).

## Copies

The archive is not part of the full backups (they keep the application's own data). Copy the archive folder to a
second disk yourself, e.g. with `robocopy E:\protocol-archive F:\protocol-archive /MIR` after each new package
(`/MIR` makes `F:` the same as `E:`: it also deletes on `F:` what is no longer on `E:`; check the two paths before you
run it), and check the copy with `archive:check` or `sha256sum -c`.

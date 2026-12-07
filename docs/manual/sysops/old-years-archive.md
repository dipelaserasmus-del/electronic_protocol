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
  index.html            the list of the years (open it in a browser)
  2019\                 one package per year: never change, rename or add anything inside
    index.html          search, protocols, files, the register by month
    README.txt          the same, in Greek, and how to check the folder
    SHA256SUMS          the fingerprint of every file of the package
    ...
  .2020.partial\        a package being written (removed if it fails)
```

## Check a package from the command line

```bash
docker compose exec app php artisan archive:check /mnt/archive/2019            # every file (hours for 72 GB)
docker compose exec app php artisan archive:check /mnt/archive/2019 --quick    # sizes only (minutes)
```

`✓ Έτος 2019: … όλα σωστά` or the list of problems. With no application at all, from the package's folder:
`sha256sum -c --quiet SHA256SUMS` on Linux, or the PowerShell line in its `README.txt` on Windows.

## ΑΡΙΑΔΝΗ, the reader

ΑΡΙΑΔΝΗ is installed from its own repository next to this application (usually on the same computer) and reads the
same folder, read-only: in its `.env`, `ARCHIVE_DIR` is the same path as here. Its system operator's manual:
[install, configuration, maintenance](https://github.com/dipelaserasmus-del/ariadne/blob/master/docs/manual/sysops/index.md)
(`./ariadne.sh up`, port 8088).

## Copies

The archive is not part of the full backups (they keep the application's own data). Copy the archive folder to a
second disk yourself, e.g. with `robocopy E:\protocol-archive F:\protocol-archive /MIR` after each new package
(`/MIR` makes `F:` the same as `E:`: it also deletes on `F:` what is no longer on `E:`; check the two paths before you
run it), and check the copy with `archive:check` or `sha256sum -c`.

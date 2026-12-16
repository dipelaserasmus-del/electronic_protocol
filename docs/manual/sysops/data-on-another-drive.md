# Keep the data on another drive

Who: the system operator. When: best **during the installation or the move from the old version**, right after Ubuntu
is installed (step 1 of [Install a new server](install.md) or of [Move from the old version](moving-from-the-old-version.md));
it can also be done later, with the application stopped.

On Windows, the application keeps its data in two virtual disks, each one file on a Windows drive. By default both are
on `C:`. When `C:` is small (an SSD) and the PC has a larger second drive (for example a 2 TB HDD, `E:`), move
Ubuntu's disk there: the attachments and the application's own backups then grow on that drive, and nothing in the
application changes.

- [Where the data is](#where-the-data-is)
- [Move Ubuntu's disk (recommended)](#move-ubuntus-disk-recommended)
- [Docker's disk (the database)](#dockers-disk-the-database)
- [See the files from Windows](#see-the-files-from-windows)
- [Free space, and getting it back](#free-space-and-getting-it-back)
- [What not to do](#what-not-to-do)

## Where the data is

| What | Where it lives | The file on Windows (default) |
|---|---|---|
| The code, the attachments, the trash, the stamp, the application's own backups (`storage/app`) | Ubuntu's file system: `~/electronic_protocol` | `ext4.vhdx`, in Ubuntu's folder under `C:\Users\<you>\AppData\Local\…` |
| The database | a Docker volume (`dbdata`) | Docker Desktop's disk, `docker_data.vhdx` (shown in *Docker Desktop → Settings → Resources → Advanced → Disk image location*) |
| The backups' folder off the PC (optional) | `OFFSITE_BACKUP_DIR` in `.env` | a USB disk, a NAS, a cloud-sync folder |

The old XAMPP version used a folder junction to put `storage` on the second drive. That does not carry over: the new
version's `storage` is inside Ubuntu, not a Windows folder. Moving Ubuntu's disk does the same job.

**Recommended layout** for a PC with an SSD (`C:`) and a large HDD (`E:`):

- Windows and Docker's disk (the database, small and busy) stay on `C:`.
- Ubuntu's disk (the code and all the files) goes to `E:`.
- The backups' folder (`OFFSITE_BACKUP_DIR`) on a **third** place: a USB disk or a NAS. Not on `E:` as well: one broken
  drive must not take the data and its backups together.
- No third place, and the backups must stay on the large drive? Put them in a plain Windows folder there (outside
  Ubuntu's disk) and copy them to a USB disk at least weekly. The layouts compared, with an example:
  [Where to put the data: an example](drive-layout-example.md).

## Move Ubuntu's disk (recommended)

Best right after `wsl --install -d Ubuntu`, before the code and the data are copied in (the disk is then small and the
move takes a minute). Later it works the same, only longer.

1. **Stop everything.** Quit Docker Desktop (its icon by the clock → *Quit Docker Desktop*). Then in *PowerShell*:
   ```powershell
   wsl --list --verbose          # the name of Ubuntu's distribution, e.g. «Ubuntu» or «Ubuntu-24.04»
   wsl --shutdown
   ```
   Later in the application's life, before this: `docker compose exec app php artisan down` in Ubuntu, and a backup
   (`./ops.sh backup /mnt/<usb>`).
2. **Make the folder** on the second drive, e.g. `E:\WSL\Ubuntu` (empty).
3. **Move it** (one command; current WSL versions):
   ```powershell
   wsl --manage Ubuntu --move E:\WSL\Ubuntu
   ```
   If WSL answers that `--move` is unknown, update it first (`wsl --update`), or use the older way:
   ```powershell
   wsl --export Ubuntu E:\ubuntu-export.tar           # a full copy; check its size before going on
   wsl --unregister Ubuntu                            # removes the one on C: (the copy above is kept)
   wsl --import Ubuntu E:\WSL\Ubuntu E:\ubuntu-export.tar
   ```
   After `--import`, Ubuntu signs in as `root`. Put your own user back: in Ubuntu,
   `printf '[user]\ndefault=<your user>\n' | sudo tee -a /etc/wsl.conf`, then `wsl --terminate Ubuntu` in *PowerShell*.
   Delete `E:\ubuntu-export.tar` once all is well.
4. **Start Docker Desktop.** In *Settings → Resources → WSL integration*, check that *Ubuntu* is still **on**.
5. **Check** in Ubuntu: `cd ~/electronic_protocol && ./ops.sh status`. Under *Free space* it names the folder of
   Ubuntu's disk (`E:\WSL\Ubuntu`) and that drive's free space. The application answers as before;
   `docker compose exec app php artisan up` if you took it down.

## Docker's disk (the database)

The database is small (tens to hundreds of MB) and is read and written all day: keep it on the SSD. Move it only if
`C:` is really short of space: *Docker Desktop → Settings → Resources → Advanced → Disk image location* → a folder on
the other drive → *Apply & restart*. Docker moves its disk itself.

## See the files from Windows

*File Explorer* → `\\wsl$\Ubuntu\home\<your user>\electronic_protocol\storage\app` (newer Windows also show *Linux* in
the left pane). Ubuntu must be running: on the server it is, because Docker Desktop keeps it running; otherwise open
*Ubuntu* once from the Start menu. Docker does not need to be running to see the files.

**Look and copy out; do not rename, move or delete there.** The database names every file by its path: a file changed
behind the application's back breaks its protocol. To remove files, use the application (*Κάδος*, *Διαχείριση*).

## Free space, and getting it back

**Watch it** with `./ops.sh status` (*Free space*: every Windows drive, and which one holds Ubuntu's disk), or in
Ubuntu `df -h /mnt/e` for drive `E:`. Not `df -h ~`: inside Ubuntu that shows the virtual disk's maximum size (1 TB),
not the drive's real free space. The administrators see on *Αντίγραφα ασφαλείας* how much the backups take, and,
once you run `./ops.sh disk-report --install`, every drive's real free space with a message when one runs low
([`disk-report`](ops-sh.md#disk-report-the-drives-free-space)).
**Free it** with `./ops.sh cleanup` (old backups made before changes, leftovers, old Docker images; it lists them with
sizes and asks first: [details](ops-sh.md#cleanup-what-piles-up)).

**A virtual disk only grows.** Files deleted inside Ubuntu (old backups, a detached year) free space *inside* the disk,
but `ext4.vhdx` on the Windows drive keeps its size until it is compacted. The same holds for Docker's disk. Compact
them after a large clean-up, for example after deleting many backups or detaching old years; on a 2 TB drive, rarely.

**Compact, with the script** (outside office hours, about 10 minutes):

1. In Ubuntu: `docker compose exec app php artisan down`.
2. Quit Docker Desktop.
3. *PowerShell as administrator*, in the code folder as Windows sees it:
   ```powershell
   cd \\wsl$\Ubuntu\home\<your user>\electronic_protocol
   powershell -ExecutionPolicy Bypass -File tools\windows\compact-wsl-disks.ps1
   ```
   It trims the free space inside Ubuntu, shuts WSL down, compacts Ubuntu's disk and (if found) Docker's, and prints
   each file's size before and after. Give `-Distro Ubuntu-24.04` if your distribution has another name, and
   `-DockerDisk <path>` if Docker's disk is not where Docker Desktop keeps it by default.
4. Start Docker Desktop; in Ubuntu `docker compose exec app php artisan up`; check the application.

**Or by hand** (the same steps): in Ubuntu `sudo fstrim -av`; quit Docker Desktop; `wsl --shutdown`; then in
*PowerShell as administrator* `diskpart` and

```
select vdisk file="E:\WSL\Ubuntu\ext4.vhdx"
attach vdisk readonly
compact vdisk
detach vdisk
exit
```

and the same for Docker's disk (its path: *Docker Desktop → Settings → Resources → Advanced*).

After deleting many rows (removing an old year), the database's own files keep their size: MySQL reuses the space for
new rows but does not give it back. The database is small (tens to hundreds of MB), so this rarely matters; compacting
Docker's disk does not shrink them.

**Not yet:** WSL's «sparse» disks, which give space back by themselves. Recent WSL versions marked them unsafe after
reports of damaged disks, and reports differ on whether they reclaim space at all. Leave them off on this server until
they are declared stable; the compaction above is proven.

## What not to do

- Do **not** put `storage` (or the database) in a Windows folder (`/mnt/e/…`) shared into the containers, like the old
  junction: every file action goes through a slow bridge, Linux permissions do not apply there, some file names are
  refused, `./ops.sh restore` cannot swap the folder, and MySQL on such a folder is slow and can be damaged.
- Do not copy or move `ext4.vhdx` by hand while Ubuntu runs; use `wsl --manage … --move` or export/import.
- Do not keep the backups on the same drive as the data.

## See also

- [Install a new server](install.md) · [Move from the old version](moving-from-the-old-version.md)
- [Where to put the data: an example](drive-layout-example.md) (four layouts compared, one chosen)
- [Backups and restore](backups-and-restore.md) · [Daily operation → Disk space](daily-operation.md#disk-space)
- Microsoft: [WSL disk space](https://learn.microsoft.com/en-us/windows/wsl/disk-space)

# Where to put the data: an example with an SSD and an HDD

Who: the system operator. When: before the installation or the move from the old version, while choosing where
the application's data goes on a PC with a small fast drive (SSD) and a large slow one (HDD).

This page is a worked example: one office's server, the four layouts it could use, and the one it chose (B) and
why. The steps themselves are in [Keep the data on another drive](data-on-another-drive.md).

- [The server in this example](#the-server-in-this-example)
- [Where the data lives](#where-the-data-lives)
- [The four layouts](#the-four-layouts)
- [The chosen layout: B](#the-chosen-layout-b)
- [Why not code on the SSD with the files on the HDD](#why-not-code-on-the-ssd-with-the-files-on-the-hdd)
- [HDD issues](#hdd-issues)
- [Backups on the same HDD](#backups-on-the-same-hdd)
- [Why not XAMPP](#why-not-xampp)
- [Checklist](#checklist)

## The server in this example

| Part | Value | What it means here |
|---|---|---|
| CPU | 6-core desktop processor (8th-generation Core i5) | Ample for an office of a few users |
| RAM | 16 GB | WSL takes up to half of it (8 GB) by default. Enough |
| SSD (`C:`) | 500 GB NVMe, mostly free | Windows, Docker Desktop and the database |
| HDD (`D:`) | 2 TB NAS-class drive, 5400 rpm class, CMR recording | Built for running all day; CMR, so no write slow-downs (avoid SMR drives for virtual disks) |
| Power plan | *Turn off hard disk after: Never* | A stopped HDD makes the next click wait 5–10 s |
| Windows | 11 Pro | Restarts after updates by itself; Docker Desktop then waits for someone to sign in |

**Virtualization.** Docker Desktop needs it. A system information tool may report it as «not supported» on a PC
where Windows' own hypervisor already runs (Windows' security features); it is still on. Check in *Task Manager →
Performance → CPU*: *Virtualization: Enabled* or *A hypervisor has been detected*. Greek Windows names the line
*Λειτουργία αναπαράστασης*. If it is off, turn on VT-x (Intel) or SVM (AMD) in the BIOS.

## Where the data lives

On Windows the application keeps its data in two virtual disks, each one file on a Windows drive
([details](data-on-another-drive.md#where-the-data-is)):

| Virtual disk | What it holds | How it is used |
|---|---|---|
| Ubuntu's disk (`ext4.vhdx`) | The code, `vendor/`, `storage/app` (attachments, trash, stamp), and the in-app backups unless `OFFSITE_BACKUP_DIR` is set | Mostly reads; grows over the years |
| Docker Desktop's disk (`docker_data.vhdx`) | The database, the container images, PHP itself | Small but busy: many small writes, each forced to disk |

The code and the files share Ubuntu's disk, so they cannot be split between two drives the way the old version's
folder junction split `storage`. Sessions are kept in the database (`SESSION_DRIVER=database`): every page writes
to it, so the database's drive is the one daily use feels.

## The four layouts

- **A. Everything on the HDD:** both virtual disks on `D:`.
- **B. Files on the HDD, database on the SSD:** Ubuntu's disk (code and files) on `D:`, Docker's disk on `C:`.
  The layout of [Keep the data on another drive](data-on-another-drive.md#move-ubuntus-disk-recommended).
- **C. Code on the SSD, files on the HDD:** the files bound into the containers from `D:`.
- **D. Everything on the SSD, backups on the HDD:** the default installation, with `OFFSITE_BACKUP_DIR` on `D:`.

| | A. Everything on the HDD | B. Files on HDD, database on SSD | C. Code on SSD, files on HDD | D. Everything on SSD, backups on HDD |
|---|---|---|---|---|
| Normal page clicks | Slower: each page writes the session, and an HDD forced write costs about 12–15 ms. Fine with a few users, but noticeable | Fast: the code is cached in memory after warm-up | Same as B | Fastest |
| First page after a reboot or update | A few seconds slower (thousands of small reads) | A few seconds slower, once | Fast | Fast |
| Opening an attachment | About 30 ms more, not noticeable | Not noticeable | Not noticeable | Not noticeable |
| Backups, test restore, compaction | Database and files compete for one disk head: in office hours the application stalls | HDD busy, database not: the application stays usable | Same as B | Reads from the SSD, writes to `D:`: usable, done soonest |
| Updates (image build, `composer install`) | Slower, rare | Slightly slower, rare | Fast | Fast |
| One drive fails | HDD: data and backups lost together | HDD: files and backups lost together (the USB copy saves them) | Same as B | Either drive: the other still holds a copy |
| Extra setup | Move both disks | Move Ubuntu's disk: one command, written and tested | Real extra work and a silent failure mode ([below](#why-not-code-on-the-ssd-with-the-files-on-the-hdd)) | None |
| Growth lands on | HDD | HDD | HDD | SSD |

Typical figures: a 5400 rpm-class HDD manages about 100 random reads or writes a second at 12–15 ms each and about
180 MB/s in sequence; an NVMe SSD does tens of thousands at under 0.1 ms and over 1 GB/s in sequence.

## The chosen layout: B

![Layout B: Windows, Docker Desktop and the database on the SSD; Ubuntu's disk and the backups folder on the HDD; a USB copy off the PC](../img/sysops-drive-layout-b.svg)

This office chose **B, for longevity**: the attachments and the backups grow on the 2 TB drive for years, while daily
use stays fast because the database, the one part every page writes to, stays on the SSD. D would be slightly faster
and survives one failing drive, but puts the growth on the smaller drive; a D installation can become B later with the
same one command, the application stopped.

The cost of B: the files and their backups share the HDD, so a **regular USB copy is essential** (see
[Backups on the same HDD](#backups-on-the-same-hdd)).

## Why not code on the SSD with the files on the HDD

Layout C only speeds up the first page after a reboot, and both ways of building it add risk.

1. **A Windows folder such as `D:\protocol\storage`, seen as `/mnt/d/…` inside the containers.** This is the old
   junction again, which [Keep the data on another drive → What not to do](data-on-another-drive.md#what-not-to-do)
   forbids: every file access crosses a slow bridge between Windows and Linux (every attachment, every file a full
   backup hashes), Linux permissions do not apply, some Greek file names fail, and `./ops.sh restore` cannot swap the
   folder.
2. **A second Linux virtual disk on `D:`, attached with `wsl --mount --vhd`.** Fast, but an administrator task must
   attach it at every boot before Docker Desktop starts the containers. If the attach fails, Docker silently creates an
   empty folder on the SSD: new attachments land there and the old ones look missing. `./ops.sh status`, the
   compaction script and this manual all assume one Ubuntu disk.

## HDD issues

In layouts A, B and C:

- **Spin-down:** set *Turn off hard disk after: Never* in the Windows power plan.
- **Memory hides the HDD:** WSL's file cache serves repeat reads from RAM; with 16 GB this works well.
- **Virtual disks only grow:** space freed inside Ubuntu comes back only after
  [compacting](data-on-another-drive.md#free-space-and-getting-it-back), slower on an HDD: plan it for an evening.
- **Fragmentation:** a growing `ext4.vhdx` fragments on an HDD; mild, and Windows' weekly drive optimisation handles it.

## Backups on the same HDD

Backups on the HDD protect against mistakes, deleted protocols, a bad update and a damaged database. In layout B they do
not survive the HDD itself failing: that drive holds the files and every backup. So:

- **Keep the backups in a plain folder on `D:`, outside Ubuntu's disk:** `OFFSITE_BACKUP_DIR=/mnt/d/protocol-backups`
  in `.env`, and `/mnt/offsite` in *Ρυθμίσεις → Αντίγραφα ασφαλείας*. Left at the default, they stay inside
  `ext4.vhdx`, and one damaged file would take the data and its backups together. As a Windows folder they are readable
  from *File Explorer*. The slow Windows bridge only matters at night, and after the first full backup only new files
  are written ([the full backup](backups-and-restore.md#the-full-backup-in-the-application)).
- **Copy to a USB disk at least weekly:** `./ops.sh backup /mnt/<usb>`
  ([Backups and restore](backups-and-restore.md)). It is the only copy off the HDD, and it covers theft or fire.

## Why not XAMPP

The old version's XAMPP stays installed only as the [way back](back-to-the-old-version.md), not as a platform for the
new version:

- **Versions:** the new version needs PHP 8.5 and MySQL 8.4; XAMPP ships an older PHP and MariaDB.
- **Missing pieces:** the scheduled jobs (daily and full backups, test restore, clean-ups) run in the `scheduler`
  container; the security rules are in the nginx configuration (the Apache files were removed); `./ops.sh` is written
  for bash and `docker compose`.
- **Never tested:** the automated tests run only on the Linux and Docker set-up.

## Checklist

- [ ] *Task Manager → Performance → CPU*: virtualization enabled (Greek Windows: *Λειτουργία αναπαράστασης*).
- [ ] Install Docker Desktop and Ubuntu ([Install a new server](install.md) or
      [Move from the old version](moving-from-the-old-version.md)). Right after installing Ubuntu, while it is empty,
      move its disk to the HDD: quit Docker Desktop, `wsl --shutdown`, then `wsl --manage Ubuntu --move D:\WSL\Ubuntu`.
      Docker's disk stays on the SSD.
- [ ] Rehearse on port 8090 while the old version keeps port 80.
- [ ] `OFFSITE_BACKUP_DIR=/mnt/d/protocol-backups` in `.env`; the daily and scheduled full backups on in
      *Ρυθμίσεις → Αντίγραφα ασφαλείας*.
- [ ] `./ops.sh status`: Ubuntu's disk is on `D:`; each drive's free space.
- [ ] Windows power plan: *Turn off hard disk after: Never*.
- [ ] A USB copy at least weekly: `./ops.sh backup /mnt/<usb>`.
- [ ] After Windows restarts for an update, sign in once so Docker Desktop starts the containers.

## See also

- [Keep the data on another drive](data-on-another-drive.md) · [Backups and restore](backups-and-restore.md)
- [Daily operation → Disk space](daily-operation.md#disk-space)

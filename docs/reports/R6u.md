# R6u — Optional encryption of the full backups

Date: 2026-12-05 10:46 · Asked by the owner (2026-12-04)

## What was asked

Full backups that can go to a folder others can reach (a NAS, a cloud-sync folder, a USB disk that may be lost),
**encrypted, off by default**. The key **never on the backup disk**: in `.env`, shown once to be written down, printed
or kept in a password manager (e.g. Bitwarden), with a fingerprint on the page. Without it the backups cannot be read,
said plainly before turning it on. *Έλεγχος*, the restore and `ops.sh` read them; backups made before stay readable; a
new key applies to new backups only. The daily backup's zip is **not** encrypted (owner's answers, 2026-12-04).

## What changed

**The setting** *Κρυπτογράφηση των πλήρων αντιγράφων* (Ρυθμίσεις → Αντίγραφα ασφαλείας, off). Its help says that
without the key nobody can read the backups, not even to restore them, and shows the key's fingerprint, or what is
missing. It cannot be turned on without a usable key.

**The key.** `./ops.sh backup-key` makes a random key of 44 characters, writes it into `.env` (`BACKUP_KEY`; the `.env`
before is kept aside), shows it **once** with its fingerprint (`5DF6-6E3F-D764-A8FB` style) and says to write it down
apart from the server. Run again, it shows only the fingerprint. `--new` (after «yes») replaces it and keeps the old one
in `BACKUP_OLD_KEYS`, so the older backups stay readable. `php artisan backups:key` shows the fingerprints, never the key.

**What is encrypted** (when on): the database (`database.sql.gz.enc`), the backup's list (`manifest.json.enc`), every file
of the shared store, and each year archive (`year-<year>.zip.enc`). The store's file names are made from the content's
hash **with the key**, so they say nothing about the files, and each file is still kept once. Nothing readable is written
on the backup disk: the database is dumped on the server and encrypted from there; a year archive is built on the server
and only its encrypted form is copied out.

**How** (PHP's built-in sodium, one stream per file): XChaCha20-Poly1305 in 64 KiB chunks, the last marked final, the
key's fingerprint in every file. A changed byte, another key, a file cut short or with bytes added are refused, never
read as another content.

**Reading them.** *Έλεγχος*, *Επαναφορά*, the test restore (R6v), the export (P05, written out decrypted), and
`./ops.sh restore-full` / `restore-test` / `export-full` all read them with the key in `.env`. *Λήψη βάσης* and the year
archive's *Λήψη* give the readable file. On the page: a blue note with the key's fingerprint, and a 🔒 *κρυπτογραφημένο*
mark on each encrypted backup. A backup whose key is missing says «λείπει το κλειδί …» and offers no download or restore.
The store is never cleaned while a backup cannot be read. Backups made before, or with the setting off, are unchanged.

**Also:** the dev stack makes its own key (`dev.sh up`), so encryption can be tried and tested. The help of
*Φάκελος για τα αντίγραφα* still said «υποφάκελο plires» (left from R6z): now `full-backups`.

**Manual:**
- admin: *Backups → Encryption*, the setting in *Settings*;
- sysops: the `ops.sh` guide (*backup-key*, the commands table, everyday situations, a message), *Backups and restore*
  (encrypted backups; the by-hand restore does not apply to them), *Configuration* (`BACKUP_KEY`, `BACKUP_OLD_KEYS`),
  *Command-line tools*, the questions table;
- pictures: no change (the settings picture shows only the top of the section).
- BACKUPS.md: a new section *How it works: encryption*; PITFALLS: the decrypting stream that `gzopen` and `ZipArchive`
  cannot read.

## How it was verified

- `SealedTest` (5 tests): the content comes back whole at every size around a chunk; a changed byte, a file cut after
  a whole chunk or inside one, the header alone, bytes added, a chunk from another file are refused; another key cannot
  read it and the message names the key it needs, an old key in `BACKUP_OLD_KEYS` can; the key's format.
- `BackupEncryptionTest` (10 tests, real dumps and restores):
  - nothing readable on the backup disk (no content, Greek subject, SQL or file path in any file; the store's names are
    not the hashes), the check passes, a second backup adds no file;
  - a damaged encrypted file fails the check and is discarded;
  - without the key: the message names it, the store is not cleaned, the page shows no download, the download is 404;
    `BACKUP_OLD_KEYS` makes it readable again;
  - on without a key: the backup fails (never written plain) and the setting refuses to be turned on;
  - plain and encrypted backups share one store; deleting the plain ones keeps the encrypted one good;
  - restore, test restore, export, year archive and both downloads of an encrypted backup.
- The whole suite: 1170 tests, all pass. Two older tests needed care: the R6v «older backup» test now rolls back two
  migrations, and the new migration adds its column only where missing (an installation adopted without migration
  records runs it again).
- Shell tests of `ops.sh backup-key`: written once and shown, the rest of `.env` kept; a second run neither shows nor
  replaces it; `--new` needs «yes» and keeps the old key.
- Browser (`backup.spec.js`, «R6u»), on this branch's own app and scheduler: the setting and its fingerprint, turned
  on, a full backup made by the scheduler with the lock and the fingerprint on the page, the database downloaded
  readable, checked, deleted, the setting put back.

![The setting with the key's fingerprint](img/R6u/r6u-setting.png)
![The page: the fingerprint and an encrypted backup](img/R6u/r6u-backups-page.png)

## Owner actions

- Only if you want encrypted backups: on the server `./ops.sh backup-key`, **write the key down** (or Bitwarden), then
  turn on *Κρυπτογράφηση των πλήρων αντιγράφων*. On your demo copy `./dev.sh up` makes a key already.

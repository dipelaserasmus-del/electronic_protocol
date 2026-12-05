# R6v — The monthly test restore

Date: 2026-12-05 02:02 · Asked by the owner (2026-12-04; answers to question 8 the same day)

## What was asked

A backup is only known to be good when it has been put back. The owner's answers set when and how to run the test:
- **When:** on the **first Sunday of the month**, after the scheduled full backup.
- **Warning:** the administrators are **told in advance**, because the server may be off at weekends.
- **Missed tests:** a missed test runs when the server is on again.

## What changed

**The test (`RestoreTests`).** It loads the newest good full backup into a **separate scratch database**,
`<DB_DATABASE>_restore_test`, never the live one. Then:
1. It refuses a backup made by a newer version.
2. It re-hashes the database and every stored file against the manifest.
3. It loads the database there and compares the protocols (also per year), attachments and users with the counts the
   backup recorded. Backups now record users and protocols per year too.
4. It runs `migrate` on it, as a restore does.
5. It looks up every attachment's file in the backup. One missing there is noted, not failed: it was already missing
   in the application then.
6. It drops the scratch database, also on a failure or a cancel.

The live database gets only the test's own row, and the files are only read. It runs under the full backups' lock, so
no backup is written and the store is not cleaned meanwhile.

**When:**
- A setting, *Μηνιαία δοκιμαστική επαναφορά*, off by default, with *Ώρα της δοκιμαστικής επαναφοράς*, default 23:00,
  after the scheduled full backup at 21:00.
- It runs on the first Sunday of each month at that time.
- An e-mail goes to the administrators **3 days before**. The page and the settings show the next date.
- If the server was off, the test runs at the same time on the next day it is on.
- *Δοκιμαστική επαναφορά τώρα* on the page asks for one at once; *Ακύρωση* stops it.

**The result:**
- a row under *Δοκιμαστικές επαναφορές* (✓ with the counts and the time, or the reason it failed);
- an e-mail;
- a red banner when it failed (*Το είδα* closes it);
- a row *Δοκιμαστική επαναφορά* in the report of the tiers, one mark per month.

**The right to create the scratch database.** The application's MySQL user may create only its own database. The
right to create `<db>_restore_test` is given in these places:

| Where | What gives it |
|---|---|
| New dev volumes | the init script |
| The demo, the real copy | `./dev.sh up`, `./dev.sh real up`, `./dev.sh real load` |
| CI | its own step |
| The server | `./ops.sh restore-test` (once; it then runs a test) and `./ops.sh import-old` (at the move) |

Without it, the test fails with that command in its message.

**After master moved on (R6z):**
- The R6v migration is dated after R6z's (`2026_12_05_000002`).
- R6z's folder-renaming migration does nothing on a `_restore_test` database, so a test of an older backup never
  renames the live backups' folders. The lock would also stop it.
- `ops.sh` gets `restore-test`, with shell tests.

**Manual and guides:**
- admin *Backups → Test restores*;
- sysops *Backups and restore → The test restore*, the `ops.sh` guide, commands and troubleshooting (*A test restore
  failed*);
- SETTINGS.md (two settings), BACKUPS.md (the rules the code keeps), PITFALLS;
- OWNER-TODO *Final deployment*: run `./ops.sh restore-test` once.

The picture `admin-backups` was retaken.

**Found by the automated review, fixed:**
- **The live data at risk.** With `DATABASE_URL` in `.env`, Laravel takes the database from that address over the
  name. The scratch connection inherited it, so it would have pointed at the **live** database, and loading drops
  every table first. Now the URL is resolved into its parts and removed for the scratch connection. Loading into any
  connection other than the application's also asks MySQL which database it really uses, and refuses unless it is its
  own and not the live one.
- **A false alarm.** The counts a backup records were taken after the dump. A good backup made while people worked
  could then fail the test. Now they are counted just before and just after the dump, and compared only when equal;
  otherwise the page and the e-mail say the numbers were not compared.

## How it was verified

- `RestoreTestTest`, 14 tests. Three come from the review: a `DATABASE_URL` never points the test at the live
  database; a connection that is really the live database is refused before anything is dropped (both fail without the
  fix); counts that changed during the dump are not compared. The others:
  - a good backup passes, with the live database's rows and the files unchanged and the scratch database gone;
  - an older backup is brought up to this version;
  - the scratch database's `migrate` never renames the live backup folders (R6z);
  - a damaged file fails it, with a banner and an e-mail;
  - counts that differ fail it;
  - an attachment already without its file is noted, not failed;
  - with no full backup yet, it says what to do;
  - the first Sunday is announced and a missed one caught up;
  - a good test asked for after the Sunday counts for it;
  - the page asks for one, cancels it, and the setting counts from when it was turned on;
  - a running test cancelled stops and drops its database.
- 169 tests of the backup, restore and settings classes pass. Shell tests for `ops.sh restore-test` (the right first,
  then the test as www-data; a right that cannot be given stops it) and `dev.sh` pass.
- Browser test `backup.spec.js` «test restore: … (R6v)». It ran against an app and scheduler of this branch (port
  8095, its own database and scratch-database right): a full backup, then *Δοκιμαστική επαναφορά τώρα*, the row
  *Εντάξει* with the counts. Afterwards no `*_restore_test` database was left on the server.

![The test restores under the full backups: two tests, each Εντάξει with the counts and the time](img/R6v/r6v-test-restore.png)

## Owner actions

- Try the step in [OWNER-TODO](../../OWNER-TODO.md): run *Demo: start* (and *Real data: start* for your real copy) once,
  so the database user gets the right to create the test database.
- At the move: `./ops.sh restore-test` once (in *Final deployment*).

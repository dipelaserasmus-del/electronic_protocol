# Batch 14 — Backups that can put the system back, and your requests (2026-12-03 / 12-05)

Last update: 2026-12-05 12:42 (the batch closed: 20 tasks and the docs audit Z20, all merged, each only after its required CI jobs were green and the
automated review was answered)

You asked (2026-12-03 / 12-04) for backups you can rely on: a daily copy of the day's protocols to read and print, a
**full backup** from which the application can be put back as it was, kept by tiers, **restored from the page**,
tested every month, optionally encrypted, with English names on disk, and written out as normal folders when needed.
Besides the backups, this batch took your requests of the same days (the table's last rows).

**What you have now, in one paragraph:** *Αντίγραφα ασφαλείας* makes a **full backup** (the whole database and every
file, each file kept once, so later backups add only what is new) on request or every evening at 21:00, keeps the
newest of each of the last 7 days, 4 weeks, 12 months and every year, checks any of them on request (*Έλεγχος*), puts
one back with your password and its date (*Επαναφορά*: a safety backup of now first, put back by itself if anything
fails), tests the newest one every first Sunday in a separate database without touching the application, and can
write them encrypted with a key that never goes to the backup disk. The **daily backup** is a zip of the day's
protocols in a CSV with their files, for reading and printing only. `./ops.sh` does the same from the command line,
plus writing a full backup out as normal folders.

| Task | Result | PR | Report |
|---|---|---|---|
| R6p | The daily backup: every day at your time a zip with the day's protocols (a CSV with every field) and their files, to a folder off the PC, an e-mail each time, missed days made up (step 169) | [#259](https://github.com/dipelaserasmus-del/electronic_protocol/pull/259) | [R6p](R6p.md) |
| R6q | The full backup: the whole database and every file in a shared store (each file once), its list of contents, *Έλεγχος*; `.env` not in it, as you asked; the database-only copies gone (step 172) | [#265](https://github.com/dipelaserasmus-del/electronic_protocol/pull/265) | [R6q](R6q.md) |
| R6r | Scheduled full backups at 21:00, kept 7 days / 4 weeks / 12 months / every year; a report with a ✓ per period and the space they take; an archive of each closed year (step 173) | [#268](https://github.com/dipelaserasmus-del/electronic_protocol/pull/268) | [R6r](R6r.md) |
| R6s | *Επαναφορά* of a full backup from the page: checked first, the application closed for a few minutes, a safety backup, put back by itself on a failure; `./ops.sh restore-full` and an emergency command (step 178) | [#274](https://github.com/dipelaserasmus-del/electronic_protocol/pull/274) | [R6s](R6s.md) |
| R6t | Cancel a waiting or running full backup or check; a red message when the scheduler does not run (your waiting backup: your real copy had no scheduler) (step 177) | [#271](https://github.com/dipelaserasmus-del/electronic_protocol/pull/271) | [R6t](R6t.md) |
| R6x | A full backup that never started on the demo: the scheduler kept the lock of a run cut off by a restart; it now releases such locks when it starts (step 179) | [#276](https://github.com/dipelaserasmus-del/electronic_protocol/pull/276) | [R6x](R6x.md) |
| R6w | The daily backups are *Έντυπα ημερήσια αντίγραφα*, with your warning: for reading and printing only; the full backups' three notes side by side (step 180) | [#277](https://github.com/dipelaserasmus-del/electronic_protocol/pull/277) | [R6w](R6w.md) |
| R6y | While the application is closed (a restore, an update), every page says «Αυτή τη στιγμή η εφαρμογή δεν είναι διαθέσιμη. Εκτελούνται εργασίες συντήρησης.» (step 182) | [#279](https://github.com/dipelaserasmus-del/electronic_protocol/pull/279) | [R6y](R6y.md) |
| R6z | English names in the backups' folders and files (`full-backups/copies/full-…/database.sql.gz`, `store`, `yearly`); older backups renamed once and still working; the layout drawn in the sysops manual (step 183) | [#280](https://github.com/dipelaserasmus-del/electronic_protocol/pull/280) | [R6z](R6z.md) |
| R6v | The monthly test restore: the first Sunday the newest full backup is loaded into a separate test database and checked; an e-mail 3 days before; a missed one caught up (step 184) | [#281](https://github.com/dipelaserasmus-del/electronic_protocol/pull/281) | [R6v](R6v.md) |
| R6u | Optional encryption of the full backups: the key in `.env` only (`./ops.sh backup-key`, shown once to write down), its fingerprint on the page; the daily zips stay readable (step 188) | [#284](https://github.com/dipelaserasmus-del/electronic_protocol/pull/284) | [R6u](R6u.md) |
| P03 | Your 2 TB HDD: at the move, Ubuntu's disk goes to the HDD with one command, the database stays on the SSD; free space and getting it back (step 175) | [#269](https://github.com/dipelaserasmus-del/electronic_protocol/pull/269) | [P03](P03.md) |
| P04 | `./ops.sh help` and `./dev.sh help` with every command and examples; a new guide to `ops.sh` for the system operator (step 181) | [#278](https://github.com/dipelaserasmus-del/electronic_protocol/pull/278) | [P04](P04.md) |
| P05 | `./ops.sh export-full <name> <folder>`: a full backup written out as `database.sql.gz` and `files/` under their real names, each checked (step 185) | [#282](https://github.com/dipelaserasmus-del/electronic_protocol/pull/282) | [P05](P05.md) |
| R1z | The edit time limit in minutes, hours or days; your 10 minutes stay 10 minutes (step 170 ok) | [#264](https://github.com/dipelaserasmus-del/electronic_protocol/pull/264) | [R1z](R1z.md) |
| LIC01 | Your licence: «Άδεια Μη Εμπορικής Χρήσης» (LICENSE), the original author's MIT notice (NOTICE), *Πληροφορίες* rewritten (step 171) | [#266](https://github.com/dipelaserasmus-del/electronic_protocol/pull/266) | [LIC01](LIC01.md) |
| S07 | A writer who registered a protocol that is also assigned to them edits all of it again, not only *Εξερχόμενο* (step 174 ok) | [#270](https://github.com/dipelaserasmus-del/electronic_protocol/pull/270) | [S07](S07.md) |
| R7b | *Παραλήπτης* starts with your full name on *Νέο* and on a copy; *Αποστολή* of the e-mail receipt with unsaved changes asks, saves, then sends what the form shows (step 176) | [#272](https://github.com/dipelaserasmus-del/electronic_protocol/pull/272) | [R7b](R7b.md) |
| N07 | The notepad in one mode, as in Apple Notes: you write straight into the formatted text, buttons for title, headings, bold, lists, to-do (step 186) | [#283](https://github.com/dipelaserasmus-del/electronic_protocol/pull/283) | [N07](N07.md) |
| N08 | The notepad's buttons for today's date and the time; *Real data: start* also applies the new tables, so *Update* + *Real data: start* is the whole update (step 187) | [#285](https://github.com/dipelaserasmus-del/electronic_protocol/pull/285) | [N08](N08.md) |

The documents were checked across the batch at its end: [Z20](Z20.md) (eight small gaps, fixed).

## What is left for you
1. **After every update, on your real copy (8081):** *Update*, then *Real data: start* (since N08 that is all).
2. **The backups, in order:** 169 (daily), 172 and 173 (full and scheduled), 177 and 179 (the scheduler), 178 and 182
   (restore, on the demo only), 180, 183, 184 (the test restore), 185 (export); 188 (encryption) only if you want it.
   175 (your HDD) is reading, for the move.
3. **Your other requests:** 171 (the licence, and your e-mail to Γ. Θεοδώρου), 176 (Παραλήπτης and the receipt),
   181 (help), 186 and 187 (the notepad).
4. **At the move** (*Final deployment* in OWNER-TODO): a folder off the PC for the backups (`OFFSITE_BACKUP_DIR`),
   turn on the scheduled full backup and the monthly test, `./ops.sh restore-test` once, `./ops.sh backup-key` if you
   want encryption (write the key down).

## What is next
Every task of the plan is done. The rehearsal of the move on port 8090 and the move itself
([DEPLOYMENT.md](../DEPLOYMENT.md)), when it suits you; then the manual in Greek. Kept for the end, as you said
(2026-12-05): AR02 and AR01, detaching old years into a separate read-only archive (the year archives of R6r are ready
for it); R4r (Word / Excel previews as real PDFs) stays for later.

# AR01b — Detach a year in two steps

Date: 2026-12-07 19:33 · Batch 16 (ΑΡΙΑΔΝΗ), the last task · Owner's design of 2026-12-07 and the owner's answers (a checked full backup
within **24 hours**, the year zip **kept**, the history leaves with the year, e-mails to **every** administrator) ·
Guide: [ARCHIVE.md](../ARCHIVE.md), manual: [Old years](../manual/admin/old-years.md)

## Why

The point of the whole batch: a closed, old year leaves ΘΗΣΕΑΣ for ΑΡΙΑΔΝΗ, so the application stops changing it by
accident and its files go to the archive's drive — with nothing deleted before the copy is proven, and a way back
until the last moment.

## What was done

On *Διαχείριση → Παλαιά έτη (ΑΡΙΑΔΝΗ)*, for each closed year older than the current year and the three before it:

1. **Step 1, lock and hide** (*Κλείδωμα & απόκρυψη…*): a checklist of every condition, each ✓ or ✗:
   - the year's package written and checked in the archive folder, equal to the database (counts, digest);
   - a good, checked full backup made within the last 24 hours that holds the year;
   - nothing else in progress.

   Then the administrator types the year and their password and ticks «ΑΡΙΑΔΝΗ shows the year» and «the archive has a
   second copy». The scheduler reads the package again in full and locks the year: it disappears from lists and
   search and can no longer change. **«Επαναφορά» brings it back with one click** until step 2 starts.
2. **Step 2, remove** (*Οριστική αφαίρεση…*), at least 24 hours later: password, the year typed again, «κατανοώ». The
   scheduler then:
   - re-proves the package in full (a state of its own, *έλεγχος*, still undoable);
   - crosses the point of no return;
   - deletes the year's files (each one hashed against the package first, only paths no other year uses, the stamped
     copies too), then its rows in batches checking that no other year is touched;
   - checks nothing of the year is left;
   - marks it *Αποσπάστηκε ✓*, and the backups let go of its files.

   **Resumable** after any crash or a time limit (*Συνέχεια…* if it stopped on something a person must see). **The year
   zip is kept**; the year's history leaves with it (owner).
3. **Told at every step:**
   - an e-mail to every active administrator (and `BACKUP_NOTIFY_EMAILS`);
   - an entry in the history;
   - a banner on failures, with «Το είδα».

Also:
- **The year's fingerprint** no longer changes when someone downloads one of its files while it is frozen (the download
  is recorded without the protocol).
- **`OldYearSeeder`** (refuses production) makes an invented old year to try it on the demo.

## How it was made safe

A review of AR01b's first version confirmed six defects (three of them about the same counts). Two skeptics had to
agree on each. All are fixed with tests that fail without the fix. The most serious:
- **the removal's check counted as «removing»**, so a crash during it, followed by a restore, would have deleted the
  year unproven: it now has its own state;
- **the backup gate looked only at the newest backup**;
- **the deleted counts were lost** after a stop;
- **stamped copies could stay** on disk.

A focused review of those fixes found one more, also fixed: a removal that had started, merged while the archive was not
mounted, could leave the year stuck and the record of detached years frozen. A started removal now always resumes when
the archive is back; «Επαναφορά» and the emergency recovery refuse it.

The PR's automated review found one more, also fixed with a test: deleting the year's register entries did not watch
the 11-hour limit, so on a large or slow database it could outlast the full backups' 12-hour lock. It now stops between
batches, like the file deletion does, and the next run goes on from there.

## How it was verified

- PHPUnit: the whole suite, **1339 tests, all passing**. The new tests cover:
  - every gate;
  - the lock, unlock and cancel;
  - the removal across twelve years (a shared path and files with the same content in other years: nothing of another
    year touched);
  - a damaged file that stops it, then «Συνέχεια»;
  - crashes after a file, after a row batch, during the check, and right after a deletion;
  - a lost plan, the time limit, the counts;
  - a proven removal merged without the archive;
  - the recovery refused without the archive;
  - a removed year refused for good, its link to ΑΡΙΑΔΝΗ.
- Browser (`e2e/tests/old-years-detach.spec.js`, on this branch's own app and scheduler, with `OldYearSeeder`), step 1:
  - every gate ✓, the confirmations;
  - locked by the scheduler, gone from search;
  - the list's note, the related number's archive mark, `/protocol/1/2015` → «Άνοιγμα στην ΑΡΙΑΔΝΗ»;
  - the backups page's note;
  - then «Επαναφορά» and the year back.

  (Skips in CI, where no old year exists; step 2 is proved by PHPUnit.)

![The confirmation](img/AR01b/ar01b-lock-confirm.png)
![Locked](img/AR01b/ar01b-locked.png)
![A detached protocol's link](img/AR01b/ar01b-protocol-in-ariadne.png)
![The backups page's note](img/AR01b/ar01b-backups-note.png)
![Back with «Επαναφορά»](img/AR01b/ar01b-unlocked.png)

## Owner actions

- Step 202 in OWNER-TODO: try step 1 and «Επαναφορά» on the demo with the invented year 2015.
- At the move: detaching a real year only after ΑΡΙΑΔΝΗ and the archive's second copy are set up (AR02, AR03).

# AR01c — ΘΗΣΕΑΣ knows the detached years

Date: 2026-12-07 17:08 · Batch 16 (ΑΡΙΑΔΝΗ) · Owner's design of 2026-12-07 and the owner's answers of the same day (24-hour backup, the
year zip kept, a removed year's history leaves, e-mails to every administrator) · Guide: [ARCHIVE.md](../ARCHIVE.md)

## Why

Before any year can be detached (AR01b), ΘΗΣΕΑΣ must know which years are detached, keep them out of sight and out of
reach of every change, point to ΑΡΙΑΔΝΗ for them, and make sure no backup or restore ever brings a removed year back —
while the backups let go of its files (the owner's choice b: the archive's checked second copy is the safety copy).

## How it was done

The mechanism was designed first by a panel (three independent designs — safety first, minimal change, backups and
restores first — scored by two judges against the code, then one final design), implemented in one piece, then
reviewed adversarially (five reviewers, each finding challenged by two skeptics): five defects confirmed and two more
from split votes, all fixed with tests that fail without the fix.

## What was done

- **The record** (`detached_years`, model `DetachedYear`): the states `open → lock_requested → locking → locked →
  remove_requested → removing → removed`; *frozen* is every state but open, *hidden* from `locked` on. It survives a full
  restore (`FullRestores::KEPT_TABLES`) and a lost database: a **ledger** `detached-years.json` signed with the
  application's key (HMAC) in three places (the application's backups folder, the backup disk, the archive folder).
  **Trust rules**: a copy that does not verify may only make a year stricter, never open it; nothing moves a year out of
  its removal; a removal from a ledger alone needs a valid signature, the year's package present with the recorded
  manifest, and a year old enough; a malformed copy is left out, never fatal.
- **Hidden**: a global scope on protocols leaves hidden years out of lists, search, printing, Excel, receipts, links,
  checks, gaps, suggestions, related numbers (a no-op while no year is hidden: the same SQL); explicit filters where it
  cannot reach (the user menu's counts, expired files, both trash tabs, the history, the folder suggestions' learning);
  the numbering and the users and folders counts see every year on purpose.
- **Frozen**: `ProtocolWriter` refuses any new, changed or moved protocol in a frozen year — every role, also with
  *Έλεγχοι καταχώρισης* off — and so do the trash's restores, the attachments' trash, the stamp's place, both related
  numbers writers, a folder merge, `yearInUse`, writing a package; a model-level safety net (on saving protocols,
  attachments, assignments) catches any other writer; files of a hidden year answer 404, administrators included.
- **ΑΡΙΑΔΝΗ**: the setting *Διεύθυνση της ΑΡΙΑΔΝΗΣ* (`ariadneUrl`, a new section after *Αντίγραφα ασφαλείας*);
  `/protocol/N/Y`, `/home/{id}` and «go to number» for a detached year say it is in the archive, with a link; related
  numbers and both searches mark them.
- **Backups**: each file of a full backup records its year (deleted protocols' files too; a path shared by two years
  has no year and is never released); manifests record the detached and locked years; the shared store **lets go of a
  removed year's files** (`collect`), and every reader of a backup (check, restore, the safety backup, the emergency
  recovery, the monthly test restore, the export) leaves them out instead of failing. **The year archive zip is kept**
  (owner). A restore is refused while a detach step runs; after it, the detached years are applied again (`reapply`),
  also in the roll-back and the emergency recovery, which now refuses before loading anything if the archive folder is
  not mounted. The monthly test restore also runs the removal on its scratch database and records that nothing of the
  year is left. `ops.sh` heals after `restore`, `restore-full`, `--recover` and `import-old`.
- **The removal service** `YearRemover` (used by AR01b, the healing and the test restore): files before rows, every
  file hashed against the package before it is deleted, only paths no other year refers to, in batches with a check
  that no other year was touched, resumable after a crash; **the year's history leaves with it** (owner).
- **Told**: the backups page says which years are in the archive and not in the backups, where they are, and that the
  archive's second copy is the administrators'; a «χωρίς <έτος>» mark on backups that no longer hold a year; e-mails
  to every active administrator (owner) and the history (*Έτος*: «Εφαρμόστηκε ξανά»).
- `archive:detach [--heal]` (every minute: rewrites a missing or old ledger copy, applies a removal recorded in a trusted
  ledger). Docs: ARCHIVE.md (the mechanism, the trust rules), BACKUPS, SETTINGS, AUDIT-LOG, OLD-VERSION, DEPLOYMENT,
  RELATED-NUMBERS, PROTOCOLS, the knowledge base; the manual (users, administrators: backups, settings, old years;
  system operators: the archive, the commands).

The detach page itself (asking for the lock and the removal, the gates, the 24-hour backup) is AR01b.

## How it was verified

- PHPUnit: the whole suite, **1301 tests, all passing** (the new: scope, guards, routes, links, ledger, remover,
  backups, restores, test restore, backups page, the review's nine). They include: nothing of a non-detached year is
  ever touched (years around the detached one seeded), a restore of a backup made before the removal does not bring the
  year back (also with an emptied table, from the ledger alone), a forged or unsigned ledger never opens a year or
  causes a removal, older backups still check and restore after the store let go, the same SQL while no year is hidden.
- `tests/shell/ops-sh.test.sh` (the healing after each restore path).
- No new screen yet: the browser test comes with AR01b's page.

## Owner actions

None now. Your answers of 2026-12-07 are in [BACKLOG.md](../plan/BACKLOG.md). You try it with AR01b (the page that detaches a year).

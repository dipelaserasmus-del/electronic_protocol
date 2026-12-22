# Milestones

## M0 — Planning complete (2026-11-12)
Tag: `milestone-M0-planning`

Agreed in the planning conversation:
- Backlog v3 (`docs/plan/BACKLOG.md`): module-by-module rebuild, Laravel + Livewire + Bootstrap 5, MySQL only.
- Workflow: one branch `task/<ID>-slug` per task → PR to `master` → Claude merges when CI is green → evidence report in `docs/reports/`.
- **Data policy**
  - Production database and files stay on the owner's machine (git-ignored `local-data/`), used only offline by the owner through the local Docker stack (task F04).
  - Claude never reads, uploads or commits production data. Claude works with synthetic data and, if needed, schema dumps without rows.
  - Emails: only owner-approved, public-safe `.eml` files are committed (repo is a public fork). Sensitive emails stay in `local-data/emails/`.
- Next: Batch 1 = F01 → F03 → F02 → S00 → B03 → B08 → S02 → A02.

## M1 — Rebuild feature-complete, before Batch 10 (2026-11-28 00:34)
Tag: `milestone-M1-batch-9.7` (on `master` after PR #166 and this milestone's PR). The M0 tag above is pushed
at the same time (it could not be pushed from the cloud sandbox in 2026-11).

Where the project stands:
- **148 of 161 tasks done** (Batches 1–9, 9.5, 9.6, 9.7; PRs #2–#166). Every module of the old application has its
  new Livewire + Bootstrap 5 screen: protocol form, list, search, attachments (preview, stamp, trash), e-mail inbox,
  administration (users, folders, settings, logs, backup), printing. Summaries: `docs/reports/BATCH-*.md`.
- **Platform:** Laravel 13, PHP 8.5 (Ubuntu 26.04 image), MySQL only, utf8mb4; `composer audit` clean
  (versions: `docs/reports/VERSIONS.md`).
- **Tests:** 722 PHPUnit tests on MySQL, 148 Playwright browser tests in 33 specs; CI runs both (plus `dev.sh` on
  Linux and macOS).
- **Feature guides:** `docs/SETTINGS.md`, `docs/RELATED-NUMBERS.md`, `docs/FOLDERS.md`.
- **Still to do (Batch 10):** A01, A03–A06 (integrity checks), X01–X02 (audit log), Z01 (remove the old code),
  Z02 (auth hardening), Z03 (final security review), V02 (versions report), then the deployment guide and Z04
  (end-user manual, details from the owner). B03d stayed pinned until the owner could reproduce it (closed after M1, 2026-11-28: not seen again).
- The old code (jQuery / Bootstrap 3 / Vue 2 pages) is still in the tree until Z01; production still runs the old
  version and is untouched until the migration.

## M2 — The plan complete, before the second security review (2026-12-02 23:30)
Tag: `milestone-M2-batch-12` (on `master` after PR #234 and this milestone's PR), pushed from the owner's computer.

Where the project stands:
- **205 of 205 tasks done** (Batches 1–12; PRs #2–#234). The old code is gone (Z01); every screen is Livewire +
  Bootstrap 5. Since M1: integrity checks (A01–A10), the audit log (X01–X02), auth hardening and the first security
  review (Z02, Z03, 11 findings fixed), the deployment guide (P01) and the way back to the old version (`ops.sh`, P02),
  the manual (Z04, 40 pages), the knowledge base for agents (K01, `docs/agent/`), Batch 11 «Προτεινόμενος φάκελος»
  (FS01–FS04), the first page and branding (W01–W03), the skills `close-task`, `update-manual`, `docs-audit` and the
  CI check *Task documents* (Z12, Z14), and the owner's Batch 12 refinements (R1t–R1w, R3m, R6n, R6o, HD01).
- **Platform:** Laravel 13, Livewire 4, PHP 8.5 (8.4 also tested), MySQL 8.4; `composer audit` / `npm audit` clean at
  V02 (`docs/reports/VERSIONS.md`).
- **Tests:** 909 PHPUnit tests (7201 assertions) on MySQL, 188 Playwright browser tests in 45 specs; CI runs both,
  plus `dev.sh` on Linux (and, optional, macOS Intel), the *Way back* job and *Task documents*.
- **Feature guides:** 14 (`docs/agent/README.md` lists them).
- **Next:** a second, deeper security review (Z17): sign-in by scripts, files from the internet, users who must not
  see each other's data, inputs that could break the system for everyone. Then the owner's rehearsal of the move
  (port 8090) and the move itself (`docs/DEPLOYMENT.md`).
- Production still runs the old version and is untouched until the migration.

## M3 — Every batch done, before the finishing touches of Batch 18 (2026-12-10 03:12)
Tag: `milestone-M3-batch-17` on `1a0335ab` (`master` after PR #342, Batch 17 closed and its docs audit), pushed by the
owner from their computer on 2026-12-10 (`git ls-remote --tags origin`; tags cannot be pushed from the cloud sandbox):

```bash
git fetch origin && git tag -a milestone-M3-batch-17 1a0335ab -m "M3: every batch done, before Batch 18" && git push origin milestone-M3-batch-17
```

Where the project stands:
- **294 of 301 tasks done** (Batches 1–17; PRs #2–#342); the other 7 are on hold by the owner's choice (R4r Word /
  Excel preview, PC02 PDF compression, MC01–MC05 an MCP server for the future). Since M2: the second security review
  (Z17a–e), two-step sign-in (S06), the fifth role *Υπεύθυνος Πρωτοκόλλου* (S08), the daily and full backups with
  tiers, restores, test restores and encryption (R6p–R6z), the licence (LIC01–02), the name ΘΗΣΕΑΣ (TH01–02),
  ΑΡΙΑΔΝΗ, the read-only archive of old years in its own repository (AR00–AR05), `ops.sh update`, `update --back`,
  `cleanup` (P09–P11), the working hours (Z26), the owner's requests of Batches 13–17.
- **Platform:** Laravel 13, Livewire 4, PHP 8.5 (8.4 and 8.6 also tested), MySQL 8.4, Node 26, Vite 8; `composer
  audit` / `npm audit` clean.
- **Tests:** about 1,450 PHPUnit tests on MySQL, 270 Playwright browser tests in 62 specs; CI also runs `dev.sh` /
  `ops.sh` tests, the converters, the *Way back* job and *Task documents*.
- **Documents:** 25 feature guides, the manual (46 pages: user, administrator, system operator), DEPLOYMENT.md.
- **Next (Batch 18, the owner's «finishing touches»):** everything asked for checked against the code (Z31), the
  manual page by page (Z32), a third security review and bug hunt (Z33), each role's typical day as browser tests
  (Z34), a penetration test of the running application (Z35), then the batch's close (Z36). After it: the owner's
  rehearsal of the move on port 8090 and the move itself.
- Production still runs the old version and is untouched until the migration.

## M4 — Batch 23 and its follow-ups done (2026-12-22 15:42)
Tag: `milestone-M4-batch-23` on `41fd77f7` (`master` after PR #448, X05). Asked for by the owner on 2026-12-22, to be able to
come back to this point. To be pushed by the owner from their computer (OWNER-TODO, step 300; tags cannot be pushed
from the cloud sandbox). Until then the commit itself marks the point: it stays in `master`'s history.

```bash
git fetch origin && git tag -a milestone-M4-batch-23 41fd77f7 -m "M4: Batch 23 and its follow-ups done (R5zx, R1zd, X05)" && git push origin milestone-M4-batch-23
```

Where the project stands:
- **389 of 403 tasks done** (Batches 1–23 and R5zx, R1zd, X05; PRs #2–#448); the other 14 are on hold by the owner's choice
  (R4r, PC02, MC01–MC05, FR01–FR07). Since M3: the third security review and the penetration test (Z33, Z35), the Greek
  manual, the wiki and the project's web pages (GR01–GR03, W04–W08), the protocol's history in its form (X03), the
  reliability fixes (Z47–Z54), the rehearsal of the move (2026-12-14/15) and its fixes (P14–P25), the owner's requests of
  Batches 20–23 (the three-pane inbox, missing numbers as links, resizable columns, the print page's choices).
- **Platform:** Laravel 13.46.0, Livewire 4.4.12, PHP 8.5 (8.4 and 8.6 also tested), MySQL 8.4; versions and what is newer:
  [VERSIONS.md](../reports/VERSIONS.md).
- **Tests:** 1,856 PHPUnit tests on MySQL, 381 Playwright browser tests in 82 specs.
- **Documents:** the feature guides, the manual (49 pages, English and Greek), DEPLOYMENT.md.
- **Next:** nothing is planned; the owner's open steps, then the move. Production still runs the old version.

### Going back to M4
- **The project (`master`).** The owner asks for it («go back to M4»); it is done with a PR that puts the files back as
  they were at `41fd77f7` (`git restore --source=41fd77f7 --staged --worktree .`), or that reverts only the PRs they
  name. Never by rewriting `master`: what came after stays in the history and can be brought back.
- **Only to look at it** on a development computer: `git switch --detach 41fd77f7`, then `./dev.sh up`; `git switch master`
  returns to the newest.
- **The database.** Going back in the code does not undo a later change of the database. The last migration at M4 is
  `2026_12_16_000001_create_disk_space_days_tables`. If a newer one has run, load the data again after going back: the
  demo with `./dev.sh reset`, the copy of the real data with `./dev.sh real load`. An installation run with `ops.sh` goes
  back one update with `./ops.sh update --back`, which also restores the backup made before that update (what was
  registered since is lost).

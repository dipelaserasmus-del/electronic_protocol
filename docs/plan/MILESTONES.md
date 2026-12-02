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

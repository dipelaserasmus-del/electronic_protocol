# Hand-off

Read this first when (re)starting work, after [`CLAUDE.md`](../../CLAUDE.md); then the knowledge base
[`docs/agent/README.md`](../agent/README.md) (architecture, conventions, pitfalls, the guide of each area). Update this
file in every task's PR: the current state, the open items, a row in the [task log](TASK-LOG.md).

## Current state — 2026-11-30 08:24 (Batches 1–10 complete, 168/168 tasks with K01; times are Greek time)

- **The plan is done.** The application is rebuilt (Livewire + Bootstrap 5 on Laravel 13, PHP 8.5, MySQL 8.4), the old
  code is gone, the security review is closed, the versions report is at the release
  ([VERSIONS.md](../reports/VERSIONS.md)), the guide for the move is written ([DEPLOYMENT.md](../DEPLOYMENT.md)) and
  so is the manual ([docs/manual/](../manual/README.md), English). Summary: [BATCH-10.md](../reports/BATCH-10.md);
  milestones: [MILESTONES.md](MILESTONES.md).
- **Waiting on the owner:** reading the manual (then one translation into Greek), the rehearsal of the move on port
  8090, the move itself; the try-it steps in [OWNER-TODO.md](../../OWNER-TODO.md). The merged `task/*` branches were deleted on
  2026-11-30 (owner's go-ahead); the owner's list and the Batch 10 summary say what is left for them.
- **Follow-ups noticed, not yet tasks** (raise them with the owner before starting):
  - `.env.example` lists `LOG_LEVEL` and `CACHE_STORE`, which the application does not read (`config/cache.php`
    reads `CACHE_DRIVER`; the log keeps every level): tidy or wire them;
  - `RouteAccessTest` collects only routes to `App\` controllers: `Route::view('/checks')`, `Route::view('/history')`
    and Livewire's endpoints are not in the snapshot (their pages check the role themselves); widen the test;
  - `PrintPage` (`/print`) has no role check of its own: it relies on `PrintController`'s middleware;
  - the owner's real copy needs `./dev.sh real artisan migrate --force` (its log showed this week's tables missing);
  - optional upgrades, each the owner's call: Guzzle 8, Vite 8, Node 24/26, removing the PDF stamp's markpdf fallback,
    Laravel 14 (2027).

### Recent tasks (all in the [task log](TASK-LOG.md))
| Date | Task | PR | Notes |
|---|---|---|---|
| 2026-11-30 08:24 | BATCH-10 summary | #188 | summary refreshed: K01, what is left for the owner to verify, what is next; 163 remote + 150 local merged task branches deleted (each checked) |
| 2026-11-29 01:06 | K01 | #187 | knowledge base for agents: docs/agent/ (start here, architecture, conventions, pitfalls); guides for protocols, inbox, list and search, files, users and access; HANDOFF short, history in TASK-LOG.md |
| 2026-11-29 00:42 | Z04 | #186 | the manual: user, admin, sysops (37 pages, 24 pictures); BATCH-10 summary; the plan complete |
| 2026-11-28 22:31 | R2w | #185 | one yellow band in the list: checks count small, left of «Έλεγχοι»; «ΚΕΝΟ» sentence removed |
| 2026-11-28 22:16 | P01 review | #184 | guide: containers up again after the rehearsal reset; storage/app emptied before the import (as real load) |
| 2026-11-28 17:23 | P01 | #183 | deployment guide docs/DEPLOYMENT.md |
| 2026-11-28 16:50 | V02 | #182 | versions report at the release; Symfony 8.2, commonmark, monolog patches |
| 2026-11-28 15:58 | Z03 | #181 | final security review: 11 findings fixed (reset-link Host, registrant overwrite, docx external pictures …), patch updates |

## Open items / waiting on the owner
| Item | Status |
|---|---|
| The move to the new version | Guide: [DEPLOYMENT.md](../DEPLOYMENT.md) (rehearsal on 8090 first). Steps for the owner in OWNER-TODO «Final deployment». No changes on the production server before it (owner, 2026-11-16). |
| Open registration and public e-mail copies on the old server (S00, R5a) | Left open there by the owner's decision until the move (rules in `docs/BLOCK-*.md`, not applied); the new version closes both. |
| `S04` production `.env` | Owner (2026-11-14): the production key may be recreated; back up the old `.env` before the move. |
| Production server facts | Windows 11, XAMPP 3.3.0 (Apache 2.4.58), PHP 8.1.25, MariaDB 10.4.32; replaced by Docker Desktop + WSL 2 on the same PC. |
| Private test e-mails | `local-data/emails/` (owner, 2026-11-16): may be read locally for their structure, never published; notes in `local-data/emails/NOTES-claude.md` (git-ignored). |
| Knowledge base | Declined by the owner on 2026-11-13 as too early; asked for on 2026-11-29 and built (K01): [docs/agent/](../agent/README.md). |

## Decisions log (short)
- **The Mac is secondary** (owner, 2026-11-16): its checkout is often stale. On the Mac, `git fetch` and pull `master`, then re-read this file, `PROGRESS.md` and `OWNER-TODO.md` before advising or starting work.
- No changes on the production server until the migration, also not the Apache security rules; date stamps in our md files include the time, Greek time (owner, 2026-11-16).
- Private e-mails: Claude may read `local-data/emails/` locally, never publish anything from them (2026-11-16).
- Module-by-module rebuild, Livewire + Bootstrap 5, MySQL only (BACKLOG "Decisions").
- Dev image: Ubuntu 26.04 + distro PHP 8.5 (sandbox can't reach Debian/Alpine mirrors; CI builds it too).
- Dev stack isolated: Compose project `electronic-protocol-dev`, containers `ep-dev-*`, volume `devdbdata`.
- Number may be chosen only by admin with `protocolValidate` OFF (same rule as the form).
- Deleting protocols: admins only. Assign: admin + Αναθέτων. Mark done: admin, Αναθέτων, d-assignee, creator.

## Resuming in a fresh Claude Code cloud session
The cloud sandbox can't use Docker Hub, Debian mirrors or GitHub downloads inside containers, so it needs
a one-time preparation (`docker/dev/cloud-setup.sh`: images from the Google mirror, app image built with host
networking, Composer on the host). If the session runs in the **"electronic_protocol"** cloud environment, its
setup script already did this before Claude started. Then:
```bash
./dev.sh cloud-up     # starts Docker + the stack, migrates/seeds on first run (~2 min)
./dev.sh test
```
Without that environment: `bash docker/dev/cloud-setup.sh` first (~7 min on a cold container).
- Playwright: `NODE_PATH=$(npm root -g) node script.js` (Chromium preinstalled).
- Git tags can't be pushed through the sandbox proxy; milestones are recorded in `MILESTONES.md` (tag `milestone-M<n>-…`, pushed from the owner's computer: M0 and M1 on 2026-11-28).
- Never run `artisan db:wipe` without `--env=testing` (it would wipe the dev demo DB).
- **Owner's Fedora runs Docker Desktop** (VM file sharing): a file replaced by an atomic rename (Claude's Write/Edit tools) can stay stale *inside the containers* for minutes. Before running tests in the containers, rewrite changed files in place (`cat f > tmp && cat tmp > f`).
- Frontend (N03): `docker/dev/cloud-setup.sh` builds the app image, which now runs `npm ci`; the cloud sandbox must reach the npm registry (not yet tried there).

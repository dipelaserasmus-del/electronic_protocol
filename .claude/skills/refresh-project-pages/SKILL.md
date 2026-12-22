---
name: refresh-project-pages
description: Refresh the three project pages of this repository (Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ) — the stack versions page, the Ship of Theseus Ledger and the GitHub PR Log — in English and Greek, on the project site (pages/, GitHub Pages), in the wiki page and as the owner's claude.ai copies, then PR, CI and merge. Use when the owner runs /refresh-project-pages or asks to "update the artifacts", "refresh the project pages", "update the versions page / the ledger / the PR log" in both languages or "upload them to the wiki".
---

# Refresh the project pages

Three pages, each in English and Greek, live in four places that must agree:

| Page | Site files (source of record) | claude.ai copies (owner's, private) |
|---|---|---|
| Stack versions | `pages/versions.html`, `pages/versions.el.html` (+ `docs/reports/VERSIONS.md`) | EN https://claude.ai/artifact/RcJieW2JyUHXu2b8sJsnrB · EL https://claude.ai/artifact/XiLko6Q5QhiHRxuUqevLHL |
| Ship of Theseus Ledger | `pages/theseus.html`, `pages/theseus.el.html` | EN https://claude.ai/artifact/GCReAGwqKnFGQw66WnTQay · EL https://claude.ai/artifact/Bhn11M8j2hyxYT29ErX8fy |
| GitHub PR Log | `pages/prlog.html`, `pages/prlog.el.html` (generated) | EN doc https://claude.ai/artifact/Fnbw8x9QdsMwXmrd39xs8e (id 77bdf079-fac8-4091-ad02-c771a416389b) · EL doc https://claude.ai/artifact/5udSmMFXNSgRZbQU9NQYFP (id 27bdb0b2-bbbc-43ec-b1eb-6211638397c6) |

A fourth page, the **database schema** (`pages/schema.html`, `pages/schema.el.html`, data `pages/schema.json`), is
not refreshed here (claude.ai copies: EN https://claude.ai/artifact/3ZjWMLohrBsrb6SWyortmN · EL
https://claude.ai/artifact/1yUfYVqx6N62xVDt4gM4Pg, four files each): `php artisan schema:page` updates it in the PR of each migration and `SchemaPageTest` enforces it.
Check it only in step 5 (it loads `schema.json`, so open it through a local HTTP server, not `file://`).

The site (https://dipelaserasmus-del.github.io/electronic_protocol/) is published by `.github/workflows/pages.yml` on
a merge that changes `pages/`; the wiki page *Σελίδες για το έργο · Pages about the project* comes from
`docs/wiki/project-pages.md` through `.github/workflows/wiki.yml`. Guide: [`docs/MANUAL-WIKI.md`](../../../docs/MANUAL-WIKI.md).
Times: `TZ=Europe/Athens date '+%F %H:%M'`.

## Rules that hold throughout

- The repository and the site are **public**. Nothing from the owner's mailbox other than what the PR Log already
  shows (public pull-request facts); never e-mail addresses, the byline, account notices. `prlog_page.py` drops
  those; check its «private lines left out» count and grep the output (step 3).
- Never invent a figure. A version or count that could not be checked keeps its old value and the page says
  «checked <date>» only for what was checked; say in the report what was not.
- Greek and English carry **the same facts and numbers**; Greek uses Greek number formats (1.267 · 3,7%) and the
  labels already used on the Greek pages. Translate only new or changed text; keep the rest word for word.
- Do not change the two morning scheduled tasks (`trig_01XM9s5YAYUGdp7W6WQqtKZE`, `trig_01VYNXqfCX1ZUquMuKcRU8E6`):
  they keep the English PR Log doc. This skill keeps the Greek doc and the site copies.

## 0. Branch

`git status` and `git branch --show-current` (each alone); then a branch `pages/refresh-<YYYY-MM-DD>` from an
up-to-date `master` (not a `task/` branch: a refresh is not a planned task, so the *Task documents* check skips it).

## 1. Versions

1. What is installed now: `composer.lock`, `package-lock.json`, `e2e/package-lock.json`, `Dockerfile*`,
   `docker-compose*.yml`, `.github/workflows/*.yml` (action versions). Advisories: `composer audit --locked
   --format=json` and `npm audit --json` (run them through `./dev.sh` / Docker if PHP or Node is missing here).
2. Newest releases: Packagist (`https://repo.packagist.org/p2/<vendor>/<pkg>.json`), npm
   (`https://registry.npmjs.org/<pkg>/latest`), image tags (Docker registry), Ubuntu packages. A host the network
   refuses: keep the old «newest» and note it.
3. Update `docs/reports/VERSIONS.md` first (its stamp line, each changed row, the colour flag r/o/y/g), then the same
   rows in `pages/versions.html` and `pages/versions.el.html` (stamp line `Checked …` / `Έλεγχος …`, the cells, the
   notes). Rows are in the page's HTML; edit them in place, both languages in the same edit pass.

## 2. Ship of Theseus Ledger

0. The whole history is needed: `git rev-parse --is-shallow-repository` must say `false`, else `git fetch --unshallow origin`
   (a cloud session clones only the last days; on 2026-12-22 that gave «0 original lines»; the script now refuses).
1. `N=$(gh api 'repos/dipelaserasmus-del/electronic_protocol/pulls?state=all&per_page=1' --jq '.[0].number')`, then
   `python3 tools/project_pages/ledger_stats.py --prs $N --out <scratchpad>/ledger.json` (about half a minute; the
   first run in a session also clones laravel/laravel, laravel/framework and laravel/ui without file contents and
   builds the stock-Laravel line list, about four minutes, cached in `~/.cache/theseus-ledger`). The script's rules
   are the page's method; they were calibrated against the page as first published (`8507005`), where they give the
   same figures or within 3% (see its docstring). Do not count by any other rule.
2. Copy its figures into both `pages/theseus*.html`, keeping each page's labels (each key says where it goes):
   `N` / `OLD` ← `planks` / `old_planks` (the hull: only these two change it; never touch the drawing code);
   `cmp2` ← `lines.everything` / `stock_left_out` / `packages_config_left_out`; `kinds` ← `original_by_kind`;
   `left` ← `original_left_by_folder` (and the bar scale `c/<largest>`); `years` ← `commits_per_year` (and
   `c/<2026 count>`, the «(N days)» label); `days` ← `commits_per_day`; `raw` ← `commit_grid_raw`; `ph` ←
   `tasks.by_phase` (phase letters → the page's phase names; the bar scale `c/<largest>`, and in Greek the
   highlight test `c==<largest>`); `cmp` ← `compare` (before → now, ratio = now / before to one decimal).
3. Then the prose: the date and `master` sha in the first paragraph, every number written in a sentence (planks,
   the legend's new planks = N − OLD, percentages, `lines.*` counts, `original_author_lines` and
   `author_replaced_pct`, `app_original` / `app_total`, `seed_two_files`, `packages_config_original_lines`,
   `rebuild_commits` / `rebuild_days` / `commits_per_day_avg` / the peak, `last_commit_athens`, the axis's last day,
   `tasks.*` with `agent_hours_not_on_hold`, Markdown files and `markdown_words` rounded to ten thousands), the
   hull's `aria-label` and the comment block at the top. `grep -n` each old number in both files afterwards: none
   may be left. Check the hull at 1280 and 390 px: the same ship, only more or fewer planks.

## 3. GitHub PR Log

1. English doc: check that its newest day is yesterday (the 06:43 scheduled task writes it). If a day is missing,
   say so in the report; do not write it here unless the owner asked.
2. Greek doc: read both docs (Claude Docs `read` of the project, then the tab's body node, projection `outline`).
   For every English day newer than the Greek doc's newest day, translate the day (heading «Ddd DD Μμμ YYYY» in
   Greek, e.g. «Κυρ 13 Δεκ 2026»; same table, links, SHAs, CI job names in italics) and insert it in the Greek doc
   directly above its newest day: an `insert` op with `"side":"after"` on the last block of the *Ώρες εργασίας*
   section and the Markdown under `"source"` (not `"with"`; type Greek characters, not `\u` escapes). Several days
   in one call are fine; for many days use two or three calls, each anchored on the last block the previous one
   returned. Also translate the two paragraphs under *Πρόοδος του έργου* and *Ώρες εργασίας* if their numbers
   changed, and set the Greek doc's italic note to the new time («Ελληνικό αντίγραφο … μεταφρασμένο στις …»).
3. Export both docs as Markdown (`export`, format `markdown`, file = the tab id: EN `825ad1b5-0d48`, EL
   `4c373d2d-ac61`); the host saves each to a file. Then
   `python3 tools/project_pages/prlog_page.py --lang en --in <file> --out pages/prlog.html --when "<DD Mon YYYY, HH:MM>"`
   and the same with `--lang el` → `pages/prlog.el.html`, its `--when` in Greek («13 Δεκ 2026, 14:24»). Check: `grep -c -E 'dipelas\.erasmus|@dipelas|gmail' pages/prlog*.html` is 0.

## 4. The wiki page and the index

`docs/wiki/project-pages.md`: the *Ενημέρωση · Updated* column gets today's date for each page refreshed (this is
also what makes the Wiki workflow publish again). `pages/index.html` and the README section *Σελίδες για το έργο*
change only if a page was added or renamed. `python3 tools/manual_wiki.py --check`.

## 5. Check

- `python3 tests/project_pages/test_project_pages.py` and `python3 tests/wiki/test_manual_wiki.py`.
- Each of the six pages in Chromium at 1280 px and 390 px (Playwright, `deviceScaleFactor: 1`): no console error,
  no sideways scroll (`document.documentElement.scrollWidth <= innerWidth`), charts drawn. Look at the screenshots.

## 6. PR, CI, merge

Commit (attribution lines as the session gives them), push, open a PR to `master` titled `Project pages refreshed
<YYYY-MM-DD>` with what changed per page, wait for all required CI jobs, read review comments, merge (owner's standing
permission in CLAUDE.md). After the merge: the *Pages* run on `master` must succeed (`gh api
'repos/dipelaserasmus-del/electronic_protocol/actions/workflows/pages.yml/runs?per_page=1'`); if it fails with
«Multiple artifacts named github-pages», start a fresh run (`.../actions/workflows/pages.yml/dispatches -f ref=master`)
rather than re-running the old one. The *Wiki* run must succeed too. github.io cannot be fetched from the cloud
sandbox: rely on the deployment status (`.../deployments?environment=github-pages`) and ask the owner to click.

## 7. The claude.ai copies

Republish the four HTML artifacts from the merged site files, each with its language link pointing at the other
language's artifact instead of the site file:
- `versions.html` with `href="versions.el.html"` → the EL artifact URL; `versions.el.html` with `href="versions.html"`
  → the EN artifact URL; the same for `theseus*.html`.
- Copy each to the scratchpad, swap the link with `sed`, then `Artifact` `read` the artifact URL (a publish to an
  artifact from another conversation needs it read first) and publish the file with `url` set to it. Keep each
  page's `<meta name="claude:search">`.
The PR Log docs are already current from step 3.

## 8. Report to the owner

One short list: per page what changed (new days, new versions, the ledger's new figures), what could not be checked,
the PR, and the links (site, wiki page, the six claude.ai copies). Update `OWNER-TODO.md` only if the owner has
something to do; otherwise just its `Last update:` with «project pages refreshed».

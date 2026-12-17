# Το εγχειρίδιο στο wiki (the manual in the repository's wiki)

Last update: 2026-12-17 10:49 (the database schema page on the site and the wiki page); 2026-12-13 14:30 (W08: the refresh-project-pages skill, the PR Log on the site); 2026-12-13 12:10 (W07: the project site in pages/, GitHub Pages, Greek and English); 2026-12-13 10:39 (W05: the pages about the project from docs/wiki, linked from Home and _Sidebar); 2026-12-11 00:25 (Z43 docs audit: GR03 follow-up caught up: the repository from `GITHUB_REPOSITORY` or `origin`); 2026-12-10 10:26 (GR03: ΑΡΙΑΔΝΗ's wiki, the same tool); 2026-12-10 09:55 (GR02: first version)

The manual, in both editions (English, `docs/manual/`, and Greek, `docs/manual/el/`), is published as the GitHub
wiki of this repository: <https://github.com/dipelaserasmus-del/electronic_protocol/wiki>. ΑΡΙΑΔΝΗ's manual the same
way, in its own repository's wiki (GR03: copies of `tools/manual_wiki.py` and the workflow; keep the copies equal). The repository stays the
source: the wiki is **rewritten after every merge to master** that changes the manual, so an edit made in the wiki's
own editor is lost at the next publish (the footer of every wiki page says so).

## For the owner

- **Once**: the wiki has to exist before anything can be published to it. On GitHub: the repository's *Wiki* tab →
  *Create the first page* → any text → *Save page*. (If there is no *Wiki* tab: *Settings* → *General* → *Features* →
  tick *Wikis*.) Then *Actions* → *Wiki* → *Run workflow* publishes the manual at once; after that it follows every
  merge by itself.
- The repository is public, so the wiki is public too: it holds the same pages as `docs/manual/`, invented demo data
  only.
- To change a page: change `docs/manual/…` (both editions, the `update-manual` skill), not the wiki.

## For developers and AI assistants

### Where the code is

| What | Where |
|---|---|
| The conversion | `tools/manual_wiki.py` (Python 3, no packages): `--out <folder>` writes the pages, `--check` builds in a temporary folder and reports problems |
| Publishing | `.github/workflows/wiki.yml`: on a push to master touching `docs/manual/**` or `docs/wiki/**` (or by hand, *Run workflow*): clone `<repo>.wiki.git` with the job's `GITHUB_TOKEN` (`contents: write`), write the pages, commit, push |
| Tests | `tests/wiki/test_manual_wiki.py` (an invented little manual in both editions) and `--check` on the real one: CI's *Progress tracker & data hygiene* |

### How it works

- A wiki has no folders: each page is named after its first heading, in its own language (`Αναζήτηση`, `Search`);
  `:` and brackets become ` – `, other punctuation is dropped, spaces become `-` (GitHub shows them as spaces). Two
  pages with the same title get their part after a dash: `Ο κάδος – Χρήστης`, `The trash – Administrator`. Two names
  still equal stop the build.
- The page's first heading is dropped (the wiki shows the page's name as its title).
- Links between the manual's pages become wiki links, anchors kept (`Search#search-words`; the Greek pages carry the
  English ids as `<a id>`, GR01). Pictures are shown from the repository (`raw.githubusercontent.com/…/master/
  docs/manual/img/…`): the wiki holds no pictures. Links to other repository files go to GitHub; other sites are
  untouched; code blocks are left as they are. The repository is `GITHUB_REPOSITORY` (in CI), else the checkout's
  `origin` remote, else ΘΗΣΕΑΣ's (GR03 follow-up: the same file in ΑΡΙΑΔΝΗ links its own repository; tested in
  `tests/wiki/test_manual_wiki.py`).
- `Home` (both editions side by side), `_Sidebar` (each edition's first page and its three parts, Greek first) and
  `_Footer` (where the pages come from) are written by the tool.
- **The project site (W07):** `pages/` holds the versions page and the Ship of Theseus Ledger as plain HTML, each in
  English (`versions.html`, `theseus.html`) and Greek (`*.el.html`), with `index.html` linking them;
  `.github/workflows/pages.yml` publishes the folder as it is to GitHub Pages
  (https://dipelaserasmus-del.github.io/electronic_protocol/) on a push to `master` that changes it, so visitors need
  no account anywhere. The owner turns Pages on once (*Settings → Pages → Source: GitHub Actions*). When the versions
  report changes, update both `pages/versions.html` and `pages/versions.el.html` in the same PR.
- **Refreshing all project pages (W08):** the `refresh-project-pages` skill
  ([SKILL.md](../.claude/skills/refresh-project-pages/SKILL.md)) brings the three refreshed pages (versions, Ship of Theseus
  Ledger, GitHub PR Log) up to date in English and Greek, on the site, in the wiki page and as the owner's claude.ai
  copies. `tools/project_pages/prlog_page.py` turns the PR Log doc's Markdown export into `pages/prlog.html` and
  `pages/prlog.el.html` (without the owner's byline, the charts or the rows about their GitHub account);
  `tools/project_pages/ledger_stats.py` measures the ledger's figures from git. Tests:
  `tests/project_pages/test_project_pages.py` (in CI).
- **Pages about the project (W05):** each `docs/wiki/*.md` (optional; today `project-pages.md`, the links to the
  project site) becomes a wiki page named the
  same way, its links converted the same way (`../reports/VERSIONS.md` → GitHub), and `Home` and `_Sidebar` link it
  under «Το έργο · The project». A name equal to a manual page's stops the build. Without the folder the output is as
  before, so ΑΡΙΑΔΝΗ's copy of the tool can take this change unchanged. The README's «Σελίδες για το έργο» carries the
  same links: change both.
- The output folder is emptied first, except `.git`: a page removed from the manual disappears from the wiki.

### Before changing it

- A new page in the manual needs nothing here: it gets its name from its heading. A page whose heading changes gets a
  new wiki address (the old one disappears).
- If the job fails at «Clone the wiki», the wiki does not exist yet (see *For the owner*).

# Το εγχειρίδιο σε HTML (the manual as web pages)

Last update: 2026-12-13 10:43 (R3r: the user menu links to the manual of the user's role); 2026-12-10 11:00 (W04: built and committed, both editions; ManualBuiltTest keeps it current); 2026-12-10 10:02 (GR01: the Greek edition `manual/el/`, the first page's link opens it, `<a id>` anchors); 2026-12-10 04:40 (Z35: nginx's headers and page rule for `/manual/`, P10); 2026-12-01 12:34 (W02)

The manual is written in Markdown in [docs/manual/](manual/README.md). `php artisan manual:build` turns it into a
folder of web pages, `public/manual/`, which the web server sends to anyone (no sign-in): the first page's
*Εγχειρίδιο χρήσης* opens it, in Greek. **Built and committed** since W04 (owner, 2026-12-10: «build the manual»),
both editions: the Greek one at `manual/el/`, the English one at `manual/`.

## For the owner

After an *Update*, *Εγχειρίδιο χρήσης* on the first page (before signing in) opens the Greek manual at
`http://<server>/manual/el/index.html`; each page leads to the English edition from its first page. Nothing to do:
every later change of the Markdown comes with a new build in the same PR (a test refuses a PR without it).

## For developers and AI assistants

### Where the code is

| What | Where |
|---|---|
| The command | `app/Console/Commands/ManualBuild.php`: `manual:build [--source=docs/manual] [--target=public/manual]` |
| The conversion | `app/Services/Manual/ManualBuilder.php` (league/commonmark, which Laravel already uses: GitHub-flavoured Markdown, tables, heading ids) |
| One page's frame | `resources/views/manual/page.blade.php` (its own styles, no script: the folder also opens from a disk) |
| «Is it built?», the link | `App\Support\Manual` (`isBuilt()`, `url()`), used by `welcome.blade.php`; `forUser()` (R3r), used by the user menu in `layouts/modern.blade.php` |

### How it works

- Same tree: `README.md` → `index.html`, `user/sign-in.md` → `user/sign-in.html`; pictures (`img/`) copied as they are.
- **Two editions** (GR01): the Greek one, `docs/manual/el/`, becomes `manual/el/` (its pages' *Εγχειρίδιο χρήσης*
  leads to `el/index.html`, `lang="el"`); the English pages are `lang="en"`. The first page's link opens the Greek
  edition when it is built, the English one otherwise (`Manual::url()`).
- **The user menu** (R3r): administrators get all three parts (`admin`, `user`, `sysops`), every other role the user
  manual, each part's `index.html` in a new tab, Greek when it is there. Which links are shown only: the pages stay open
  to everyone. A part renamed in `docs/manual` is renamed in `Manual::PARTS` too.
- Links between pages go to the `.html` pages, anchors kept: headings get GitHub-style ids (`## For users` →
  `#for-users`). Links to repository files outside the manual (e.g. `../DEPLOYMENT.md`) go to the file on GitHub.
  Other sites are untouched.
- Each page: its first `#` heading is the title; a bar on top with *Εγχειρίδιο χρήσης* (the manual's first page) and
  *Η εφαρμογή →* (the site's root, by relative links: works under any address).
- Raw HTML inside the Markdown is escaped (shown as text, never run), except a named place written exactly
  `<a id="name"></a>` (letters of any alphabet, digits, `-`, `_`): it becomes an anchor (`App\Services\Manual\Anchor`), so the Greek
  pages, whose headings have Greek ids, keep the English sections' ids for `page.md#section` links.
- nginx sends the pages with `nosniff`, `SAMEORIGIN`, the `same-origin` referrer and a page rule (Z35, P10 of the
  penetration test: `location /manual/` in `docker/nginx/conf.d/app.conf`): `default-src 'none'; style-src
  'unsafe-inline'; img-src 'self'`, no forms, framed only by this site. A page that needs a script, a style file or
  a picture from another site needs that rule changed too.
- The target is emptied before each build, **only** if a previous build made it (the marker file `.manual-build`);
  a non-empty folder without the marker stops the command and nothing is deleted.

### Before changing it

- `public/manual/` is committed and must be what `manual:build` makes from `docs/manual` now:
  `tests/Feature/ManualBuiltTest.php` rebuilds into a temporary folder and compares every file (W04). After any change
  of `docs/manual` (or the builder, or the page frame): `./dev.sh artisan manual:build` and commit `public/manual`.
- After building: open a few pages (a table, a picture, a link to another section, a link to GitHub).

### Tests

- `tests/Feature/ManualBuildTest.php`: an invented little manual in a temporary folder (pages, links, anchors, a
  picture, a table, escaped HTML, rebuild, a foreign folder kept, the command), and the first page's link
  («σύντομα» while not built, a link once built, to the Greek edition when there is one; GR01: named places, the
  Greek edition's first page and language) on a temporary public folder: the tests hold whether the real
  `public/manual` is built or not. R3r: the links of each role; in the browser `e2e/tests/modern-layout.spec.js`. `e2e/tests/welcome.spec.js` accepts both states too.

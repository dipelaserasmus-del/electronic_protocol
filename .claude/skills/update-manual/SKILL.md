---
name: update-manual
description: Keep the manual (docs/manual/: user, administrator, system operator) true after a change in this repository (Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ) — find the pages and pictures a change touches, fix the text, retake only the affected screenshots, keep the indexes and links right. Use whenever a task changes something a user, administrator or system operator sees or does (a screen, a Greek label, a menu, a setting, a permission, a message, a new feature; dev.sh, ops.sh, .env, Docker, deployment), before closing the task, and when the owner asks to update or check the manual.
---

# Update the manual

The manual is [`docs/manual/`](../../../docs/manual/README.md): three parts (`user/`, `admin/`, `sysops/`), short
«how do I …» pages linked to each other, pictures in `img/`. **Two editions** (GR01): English (`docs/manual/`) and
Greek (`docs/manual/el/`, the same files and tree, the same pictures). A change goes into **both, in the same PR**. Its
rules are in its README; this skill applies them to one change. It is called from step 1 of
`close-task`, and its result is listed in the task's report.

## 1. What does the change touch?

Decide who notices it: a **user** (Συγγραφέας, Αναγνώστης, anyone assigned protocols), an **administrator**, or the
**system operator** (install, run, update, back up, repair). Then find the pages, in this order:

1. The part's `index.md` table and the README of `docs/manual/` (which page covers what).
2. Search the manual for what changed, **old and new spelling**: the Greek labels (exactly as on the screen, e.g.
   `grep -rn "Αποθήκευση" docs/manual`), menu paths (`Διαχείριση →`), setting names (their labels in
   `App\Support\SettingsCatalog`), commands and options (`./ops.sh`, `./dev.sh`, `artisan …`), `.env` keys, file and
   folder names.
3. The feature guide of the area (`docs/<AREA>.md`, see `docs/agent/README.md`): its «For users» part names the screens.
4. Pictures: `grep -rn "img/" docs/manual` for the pages found, and `e2e/tests/manual-screens.spec.js` for the test
   that takes each picture (`shot(page, '<name>')` → `img/<name>.png`).

Nothing a person sees or does changed (a refactor, a test, an internal fix)? Say «Manual: no change» in the report and
stop.

## 2. Fix the text

- Describe the application **as it is now**, not as it changed («Since R1r …» belongs in reports, not in the manual).
- Greek screen labels quoted exactly, in italics: *Νέο*, *Διαχείριση → Χρήστες*. A changed label is changed on every
  page that quotes it.
- Plain English, short sentences, one task per page; steps numbered when order matters; who may do it (role) at the top
  when it is not everyone.
- Examples use invented data only: never real names, schools, subjects, numbers or addresses (the repository is public).
- A new feature: a section in the page where people will look for it, or a new page (then its line in the part's
  `index.md`, and in `sysops/index.md`'s questions table when it answers a system operator's question).
- A removed feature: remove its text, its picture and every link to it.
- Settings: the page shows the label, what it does and the default; `admin/settings.md` lists every section.

### The Greek edition

- The same change in `docs/manual/el/<same path>`, written with the words of
  [`docs/agent/GLOSSARY-EL.md`](../../../docs/agent/GLOSSARY-EL.md) (the app's own labels win; polite plural; labels in
  italics byte-exact; code unchanged). A new page: also its Greek title in the glossary's page table.
- A new section another page links to (`page.md#section`): the Greek page gets `<a id="section"></a>` (the English
  heading's id) on the line before its translated heading.
- Pictures are shared: a Greek page links `../../img/<name>.png`.
- `python3 tools/manual_parity.py <page>` (e.g. `user/search.md`) must print `OK`: same headings, pictures, links,
  code, labels, tables and anchors in both editions. CI runs it on every page.

## 3. Pictures

- Retake **only** the pictures of the changed screens, with the demo data:
  `MANUAL=1 ./dev.sh e2e manual-screens.spec.js -g "<test name>"` (the test names: `test('user: the list', …)`).
- A new screen worth a picture: a new `test(…)` in `manual-screens.spec.js` with `shot(page, '<part>-<name>')`, and the
  picture referenced from its page.
- The full set (`./dev.sh reset && MANUAL=1 ./dev.sh e2e manual-screens.spec.js`) only when many screens changed:
  `./dev.sh reset` wipes the **shared** demo database, so first check that no other session is running tests
  (`ListAgents`; see PITFALLS «Two sessions may share the checkout»).
- Look at every new picture before committing it: demo data only, nothing from the real copy (8081) or the owner's
  private e-mails, the screen actually shows what the text says.

## 4. Check

- Links: every relative link and picture in the changed pages exists:
  ```bash
  python3 - <<'EOF'
  import re, pathlib
  for p in pathlib.Path('docs/manual').rglob('*.md'):   # both editions
      for t in re.findall(r'\]\(([^)#\s]+)', p.read_text()):
          if not t.startswith(('http', 'mailto:')) and not (p.parent / t).resolve().exists():
              print(f'{p}: {t}')
  EOF
  ```
- Labels: each Greek label you quote is in the code (`grep -rn "<label>" resources/views app`).
- Both editions: `python3 tools/manual_parity.py` prints `OK` (CI's *Progress tracker & data hygiene* runs it).
- The HTML manual (`public/manual/`, built since W04): `./dev.sh artisan manual:build` after the change, and commit
  `public/manual` in the same PR (`ManualBuiltTest` fails otherwise; [MANUAL-HTML.md](../../../docs/MANUAL-HTML.md)).

## 5. Record

The assistant's test questions ([docs/assistant/test-questions.md](../../../docs/assistant/test-questions.md), Z28):
an expected answer the change makes wrong, or a page they link that was renamed or removed, is changed in the same PR.

In the task's report, under *What changed*: «Manual: <pages>, pictures <names>», or «Manual: no change». The pages go in
the same PR as the code (`close-task`).

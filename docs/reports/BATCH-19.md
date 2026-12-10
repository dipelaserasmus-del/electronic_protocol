# Batch 19 — the manuals in Greek and in the wikis

Date: 2026-12-10 10:26 · Owner, 2026-12-10: «let's start GR01, the Greek manual»; «we need it in greek and we can also upload it to
the repository's wiki»; «publish the wiki too, English and Greek»; «start GR03 ΑΡΙΑΔΝΗ's Greek manual»; «publish
ΑΡΙΑΔΝΗ's wiki too». PR #344 (ΘΗΣΕΑΣ), [ariadne PR #6](https://github.com/dipelaserasmus-del/ariadne/pull/6).

| Task | What | Report |
|---|---|---|
| GR01 | ΘΗΣΕΑΣ's manual in Greek, `docs/manual/el/` (46 pages, about 74,000 words): a glossary from the application's own words, 16 groups translated and each corrected by a second reviewer (214 corrections), the two editions kept alike in CI, anchors in the HTML manual | [GR01.md](GR01.md) |
| GR02 | Both editions as the repository's wiki, rewritten after each merge (`tools/manual_wiki.py`, the *Wiki* workflow) | [GR02.md](GR02.md) |
| Z37 | Question 18 answered: readers may not move the stamp or change its opacity on a file (refused on the server, no buttons in their preview) | [Z37.md](Z37.md) |
| W04 | The manual built as web pages (`public/manual`, both editions; the first page opens the Greek one), kept current by a test | [W04.md](W04.md) |
| GR03 | ΑΡΙΑΔΝΗ's manual in Greek (14 pages, 24 corrections) and its wiki, both editions; the two applications' Greek manuals link each other | [GR03.md](GR03.md) |

## What it means for the office

The people who read the manuals now read them in Greek, in the same words as the screens. The English editions stay
(for anyone who prefers them and for the AI assistants), and every change goes into both: CI refuses a PR whose two
editions differ in their headings, pictures, links, labels or code. The wikis give both editions on GitHub, with a
page list and a sidebar, without opening any folder; the repositories stay the source.

## Rules from the batch

- A manual change goes into both editions in the same PR (`update-manual`; ΑΡΙΑΔΝΗ's CLAUDE.md).
- The Greek words: [GLOSSARY-EL.md](../agent/GLOSSARY-EL.md); a word changed there, the pages follow.
- A section another page links to keeps its English id in the Greek page as `<a id="…"></a>`.
- The wiki is generated: never edit it on GitHub.

## Docs audit

A targeted one (the batch changed only documents, their tools and CI): the knowledge base's index (both
repositories), the guides of the HTML manual and the wiki, the assistant's guide, the two skills, HANDOFF, the task
log, the tracker and OWNER-TODO name the Greek edition and the wikis; `pert.py --check`, both parity checks and both
wiki checks pass.

## Owner

Steps 235 (read ΘΗΣΕΑΣ's Greek manual) and 238 (read ΑΡΙΑΔΝΗ's Greek manual); 234, 236 (W04) and 237 done.

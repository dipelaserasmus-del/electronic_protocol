# Batch 10 — checks, history, the old code removed, security, release (2026-11-28/29)

The last batch of the plan: 21 tasks, all merged to `master`, each only after every CI job was green (unit tests on
PHP 8.4 and 8.5, the full browser suite on the Docker stack, image builds, security audit) and the automated review
had been checked; review findings were fixed with tests and answered. Milestone M1 recorded the state before it
([MILESTONES.md](../plan/MILESTONES.md)).

What it brought: **Έλεγχοι πρωτοκόλλου** (five checks of the book), **Ιστορικό ενεργειών** (who changed what and when),
**the old code gone** (Bootstrap 3, jQuery, Vue 1, the old form, the transitional dates), **security** (headers,
limits, a final review with 11 fixes), the **versions report at the release**, the **guide for the move** and the
**manual**.

### Έλεγχοι πρωτοκόλλου ([docs/CHECKS.md](../CHECKS.md))

| Task | Result | PR | Report |
|---|---|---|---|
| A01 | The page, the engine, missing numbers with their neighbours, the list's line | [#168](https://github.com/dipelaserasmus-del/electronic_protocol/pull/168) | [A01](A01.md) |
| A03 | Dates out of order (the list's ⚠ for a whole period) | [#170](https://github.com/dipelaserasmus-del/electronic_protocol/pull/170) | [A03](A03.md) |
| A04 | Pending protocols (εκκρεμότητα, no folder) | [#171](https://github.com/dipelaserasmus-del/electronic_protocol/pull/171) | [A04](A04.md) |
| A05 | Possible duplicates (same file, incoming number, or subject + sender + date) | [#172](https://github.com/dipelaserasmus-del/electronic_protocol/pull/172) | [A05](A05.md) |
| A06 | Without an attachment (and no reason given) | [#173](https://github.com/dipelaserasmus-del/electronic_protocol/pull/173) | [A06](A06.md) |
| R2w | One yellow band in the list (your request) | [#185](https://github.com/dipelaserasmus-del/electronic_protocol/pull/185) | [R2w](R2w.md) |

### Ιστορικό ενεργειών ([docs/AUDIT-LOG.md](../AUDIT-LOG.md))

| Task | Result | PR | Report |
|---|---|---|---|
| X01 | Recording: protocols, attachments, assignments, folders, users, settings, sign-ins, downloads, e-mail; append-only; `AUDIT_KEEP_DAYS` | [#174](https://github.com/dipelaserasmus-del/electronic_protocol/pull/174) | [X01](X01.md) |
| X02 | The page for administrators, a protocol's history, CSV | [#175](https://github.com/dipelaserasmus-del/electronic_protocol/pull/175) | [X02](X02.md) |

### The old code removed

| Task | Result | PR | Report |
|---|---|---|---|
| Z01a | What nothing used (jQuery 1.9, icons, old sources, routes) | [#176](https://github.com/dipelaserasmus-del/electronic_protocol/pull/176) | [Z01a](Z01a.md) |
| Z01b | Sign-in pages in the new look; the old layout, Bootstrap 3, jQuery 3.1 + Vue 1 removed | [#177](https://github.com/dipelaserasmus-del/electronic_protocol/pull/177) | [Z01b](Z01b.md) |
| Z01c | The old form's save and autocomplete; 46 test saves through the saving code | [#178](https://github.com/dipelaserasmus-del/electronic_protocol/pull/178) | [Z01c](Z01c.md) |
| Z01d | Real dates (the receipts fixed first) | [#179](https://github.com/dipelaserasmus-del/electronic_protocol/pull/179) | [Z01d](Z01d.md) |

### Security and release

| Task | Result | PR | Report |
|---|---|---|---|
| Z02 | Security headers and page rule, Secure cookies over HTTPS, reset limits, separate throttles | [#180](https://github.com/dipelaserasmus-del/electronic_protocol/pull/180) | [Z02](Z02.md) |
| Z03 | Final security review: 11 findings fixed (reset link, registrant overwritten, Word pictures …), patch updates | [#181](https://github.com/dipelaserasmus-del/electronic_protocol/pull/181) | [Z03](Z03.md) |
| V02 | Versions report at the release: no red rows left | [#182](https://github.com/dipelaserasmus-del/electronic_protocol/pull/182) | [V02](V02.md) |
| P01 | The guide for the move ([docs/DEPLOYMENT.md](../DEPLOYMENT.md)); review fixes | [#183](https://github.com/dipelaserasmus-del/electronic_protocol/pull/183), [#184](https://github.com/dipelaserasmus-del/electronic_protocol/pull/184) | [P01](P01.md) |
| Z04 | The manual: user, administrator, system operator ([docs/manual/](../manual/README.md)) | [#186](https://github.com/dipelaserasmus-del/electronic_protocol/pull/186) | [Z04](Z04.md) |
| B03d | Closed: the date reset was not seen again (your decision) | [#169](https://github.com/dipelaserasmus-del/electronic_protocol/pull/169) | — |
| M1 | Milestone before the batch | [#167](https://github.com/dipelaserasmus-del/electronic_protocol/pull/167) | [MILESTONES](../plan/MILESTONES.md) |

### What is left

- **The move** (your timing): [docs/DEPLOYMENT.md](../DEPLOYMENT.md), with a rehearsal on port 8090 first.
- **The manual in Greek**, once you have read the English edition and asked for changes.
- Your try-it steps in [OWNER-TODO.md](../../OWNER-TODO.md) (118–126).
- Optional, each your decision: Guzzle 8, Vite 8, Node 24/26, removing the old PDF stamping fallback, Laravel 14 when
  it comes (2027).

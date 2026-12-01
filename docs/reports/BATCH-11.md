# Batch 11 — Προτεινόμενος φάκελος, your look, smaller requests (2026-11-30 / 12-01)

Last update: 2026-12-01 17:05 (written while R1r, #211, waited for CI)

Your requests after the plan was complete: 14 tasks. Each was merged to `master` only after its required CI jobs
were green (unit tests on PHP 8.4 and 8.5, the full browser suite on the Docker stack, image builds, security audit,
the tracker check, `dev.sh` on Linux) and the automated review had been read; its findings were fixed with tests and
answered.

What it brought: **Προτεινόμενος φάκελος** (a folder suggested when registering, from what the application learned
and from your own rules), **your look** (the sign-in page under your banner, your logo, *Πληροφορίες* for everyone),
**an e-mail file dropped on a new protocol**, and smaller fixes.

### Προτεινόμενος φάκελος ([docs/FOLDER-SUGGESTIONS.md](../FOLDER-SUGGESTIONS.md))

| Task | Result | PR | Report |
|---|---|---|---|
| FS01 | The words of a protocol, the learning model, `folders:suggest-eval`: you ran it on your real copy, and its figures set the defaults (words seen twice, 70%, no percentage shown) | [#195](https://github.com/dipelaserasmus-del/electronic_protocol/pull/195) | [FS01](FS01.md) |
| FS02 | The model stored; *Εκμάθηση τώρα* (360 days / all years / from–to), only when you ask (no scheduler); the settings; learning on each save (off) | [#198](https://github.com/dipelaserasmus-del/electronic_protocol/pull/198) | [FS02](FS02.md) |
| FS03 | One suggestion under *Φάκελος* in the inbox and the new protocol form: a click chooses it, the words in a tooltip, no percentage; how often it is taken, counted per day | [#203](https://github.com/dipelaserasmus-del/electronic_protocol/pull/203) | [FS03](FS03.md) |
| FS04 | Your rules (if this, then that; regular expressions with safety limits), tried before learning; *Δοκιμή* on the last 500 protocols; every change in the history | [#209](https://github.com/dipelaserasmus-del/electronic_protocol/pull/209) | [FS04](FS04.md) |

### Your look, the first page, the information page

| Task | Result | PR | Report |
|---|---|---|---|
| W01 | The first page is the sign-in form under your banner; your logo at the top left of every page (a setting) | [#202](https://github.com/dipelaserasmus-del/electronic_protocol/pull/202) | [W01](W01.md) |
| W02 | *Πληροφορίες* open to every visitor; `manual:build` (the HTML manual), not run until you say | [#205](https://github.com/dipelaserasmus-del/electronic_protocol/pull/205) | [W02](W02.md) |
| W03 | *Διαχείριση → Λογότυπο και banner*: what pictures are needed; you upload your own, restore the default | [#208](https://github.com/dipelaserasmus-del/electronic_protocol/pull/208) | [W03](W03.md) |

### Registering

| Task | Result | PR | Report |
|---|---|---|---|
| R1r | An e-mail file (`.eml`) chosen or dropped on a new protocol fills the form in as the inbox does; its attachments become the protocol's files | [#211](https://github.com/dipelaserasmus-del/electronic_protocol/pull/211) (waiting for CI when this was written) | [R1r](R1r.md) |
| R5z | In the inbox, *Με σφραγίδα* in a file's preview is greyed out before registering (a tooltip says why) | [#204](https://github.com/dipelaserasmus-del/electronic_protocol/pull/204) | [R5z](R5z.md) |
| D12 | *Real data: load* also loads your stamp from `local-data/stamp` | [#199](https://github.com/dipelaserasmus-del/electronic_protocol/pull/199) | [D12](D12.md) |

### Tests and CI

| Task | Result | PR | Report |
|---|---|---|---|
| Z07 | A browser test of the form's sections made sturdier (it failed once in a full local run) | [#197](https://github.com/dipelaserasmus-del/electronic_protocol/pull/197) | [Z07](Z07.md) |
| Z08 | A test that failed from 1 December: it read «2/2026» inside the date «01/12/2026» (the application was right) | [#200](https://github.com/dipelaserasmus-del/electronic_protocol/pull/200) | [Z08](Z08.md) |
| Z09 | The macOS check optional, as you asked: merges no longer wait for a Mac | [#201](https://github.com/dipelaserasmus-del/electronic_protocol/pull/201) | [Z09](Z09.md) |

Also merged: a note for the sch.gr mail server (#210), and your «ok» for steps 135 and 137 (#206, #207).

**CI this batch:** GitHub's machines twice lost the Ubuntu package servers for a while (FS02, R1r): the Docker builds
and the browser tests could not start or ran past their time, and were run again once the servers answered. GitHub's
macOS machines were often unavailable; since Z09 that check is optional. Neither was a fault in the code.

## What is left for you to verify

In order of importance; report by number (`140 ok`, `141: …`) as in [OWNER-TODO.md](../../OWNER-TODO.md).

**First, on your real copy (8081):** *Update*, then `./dev.sh real artisan migrate --force` (this batch added four
tables: three for the suggestions, one for the rules).

1. **This batch's steps:**
   - 140 *Προτεινόμενος φάκελος → Κανόνες*: write a rule, *Δοκιμή*, save; then see it suggested.
   - 141 drop an `.eml` file on *Νέο* (R1r, once merged).
   - 139 your logo and banner; 138 the first page and *Πληροφορίες* signed out.
   - 134 *Run Task… → Real data: load …* with your stamp.
   - 133 the menu as you planned it (R3l, Batch 10's last request); 130 *Χωρίς φάκελο* in the checks.
2. **Still open from Batch 10** (see [BATCH-10.md](BATCH-10.md)): 120–129 *Έλεγχοι πρωτοκόλλου* and the history, 126
   the manual, and the preparation for the move.

## What is next

Your call, as before:

1. **Your answers to the steps above**: whatever you find, a small task with its own PR.
2. **The suggestions in daily use**: after some weeks, *Προτεινόμενος φάκελος → Αποδοχή* shows how often they are
   taken; with that, the minimum confidence (70%) can be tuned, or rules added where learning is unsure.
3. **The manual in Greek**, after you have read the English edition (`manual:build` then makes its HTML).
4. **The move** ([DEPLOYMENT.md](../DEPLOYMENT.md)): the rehearsal on 8090, then the switch on a day of your choosing.

# Batch 20 — the owner's answers of 2026-12-10

Date: 2026-12-10 14:00 · Owner, 2026-12-10: the answers to questions 16–20, the M3 tag pushed, and «let's add a feature
where the user clicks the "Τελευταία αλλαγή" and a small popup under it shows» the protocol's history. PRs #347 (X03),
#348 (Z38), #349 (P12), #350 (P13), #351 (Z39), #352 (V05), #353 (Z41), #354 (V06), #355 (Z40) and #356 (Z42); the batch
grew after it was first closed.

| Task | What | Report |
|---|---|---|
| X03 | *Τελευταία αλλαγή* on a protocol opens its history in a small popover (date and time, who, what changed; the newest 15; *Όλο το ιστορικό* for administrators), for *Διαχειριστής* and *Υπεύθυνος Πρωτοκόλλου* only, enforced on the server; the answers to questions 16–20 recorded | [X03.md](X03.md) |
| Z38 | Encrypted year archives streamed (`maennchen/zipstream-php`, MIT) and encrypted as they are written: no longer twice the year's size free on the server | [Z38.md](Z38.md) |
| V05 | Patch releases of 2026-12-10 (Laravel 13.46.0, Livewire 4.4.12, Symfony 8.2.1, Guzzle 8.6.5, PHPUnit 13.5.2, Vite 8.4.2, sass 1.109.0); VERSIONS.md and the versions page in line | [V05.md](V05.md) |
| V06 | Guzzle checked again: 8.6.5 still the newest, its advisory GHSA-q8xj-qg45-4pvq (low) noted; filp/whoops 2.19.4 | [V06.md](V06.md) |
| Z39 | An e-mail body whose declared charset cannot read it is read as UTF-8, else Windows-1253, else ISO-8859-1: no longer «unreadable», a 500 or a failed registration | [Z39.md](Z39.md) |
| Z40 | The browser tests' saveProtocol waits for the save's own redirect (X03's test red now and then in CI) | [Z40.md](Z40.md) |
| Z41 | File names the same on Windows, Linux and macOS: NFC, no dot or space at the end, no two names differing only in capitals, new stored paths within 160 characters | [Z41.md](Z41.md) |
| Z42 | OWNER-TODO's next message in two parts: the application, then the rehearsal on 8090 in order | [Z42.md](Z42.md) |
| P12 | `./ops.sh status` on a new server's empty database says «still empty» instead of artisan's SQLSTATE page (found at the rehearsal on 8090) | [P12.md](P12.md) |
| P13 | `./ops.sh import-old` copies the files a junction points to (`cp -rL`) and refuses a link in a folder used in place (found at the rehearsal on 8090) | [P13.md](P13.md) |

## The answers recorded

- **16** duplicates in *Έλεγχοι*: A05's narrower rule stays, without the *Πανομοιότυπα* labels (people reply to or
  forward old e-mails with new content). No change.
- **17** one *Διεκπεραιώθηκε την* date per protocol. No change.
- **18** answered before, done in Z37 (readers may not move the stamp).
- **19** the stamp on Word / LibreOffice files: «do not alter the original, keep it as it is». Z33's C8 closed as decided.
- **20** «add it»: Z38.
- **Step 233**: `milestone-M3-batch-17` is on GitHub at 1a0335ab.

## What it means for the office

Whoever answers for the protocol book (the administrators and the Υπεύθυνος Πρωτοκόλλου) sees who did what to a
protocol, and when, without leaving it. Writers, assigners and readers see nothing new. The history page stays the
administrators'. With encrypted backups, a closed year's archive no longer needs free space on the server.

## Docs check

A targeted one (two tasks): the manual (both editions, the HTML build, the parity check), the guides AUDIT-LOG,
USERS-AND-ACCESS, BACKUPS and FILES, the knowledge base's ARCHITECTURE, the assistant's questions, VERSIONS, HANDOFF,
the task log, the tracker, MILESTONES and OWNER-TODO were searched for the old wording («twice», the room refusal,
questions 16–20 waiting, the M3 tag waiting). One stale line was fixed (HANDOFF: «M3 waits for the owner»).
`pert.py --check`, `manual_parity.py` and the task documents check pass. The batch grew after it was first closed (V05,
V06, Z39, Z40, Z41, Z42, P12, P13); the docs audit Z43 covers them.

## Owner

Steps **239** (X03, the history under *Τελευταία αλλαγή*), **240** (Z38, only if you use encryption: nothing to do),
**241** (Z39), **242** (P12), **243** (P13), **244** and **245** (Z41); OWNER-TODO's next message groups them (Z42).
Nothing is planned after this batch; R4r, PC02 and MC01–MC05 stay on hold.

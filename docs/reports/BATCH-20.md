# Batch 20 — the owner's answers of 2026-12-10

Date: 2026-12-10 14:00 · Owner, 2026-12-10: the answers to questions 16–20, the M3 tag pushed, and «let's add a feature
where the user clicks the "Τελευταία αλλαγή" and a small popup under it shows» the protocol's history. PRs #347 (X03),
#348 (Z38), #349 (P12), #350 (P13), #351 (Z39), #352 (V05), #353 (Z41), #354 (V06), #355 (Z40) and #356 (Z42), then
#357–#379 (the owner's requests of 2026-12-11 and 2026-12-12), then #380–#400 (2026-12-12 to 2026-12-15: the project
pages, English output, the scheduler, the Codex review); the batch grew after it was first closed.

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
| Z43 | The docs audit of Batches 19 and 20 (#357) | [Z43.md](Z43.md) |
| V07 | The development debug bar removed (#359) | [V07.md](V07.md) |
| R3q | Waiting notices when the inbox or the list is reordered; *Επεξεργασία* of a user scrolls to its form (#360) | [R3q.md](R3q.md) |
| Z44 | The real copy (8081) opened to the network on the owner's choice, by the computer's name (#361, #364) | [Z44.md](Z44.md) |
| X04 | X03's window restyled: a light timeline, closed until clicked (#363) | [X04.md](X04.md) |
| P14, P15, P16 | Found at the rehearsal: `ops.sh update` after `import-old` (#362), the scheduler waits for the libraries (#366), folders the application closed (#369) | [P14.md](P14.md), [P15.md](P15.md), [P16.md](P16.md) |
| Z45 | CI's browser tests in five parts at once (#367) | [Z45.md](Z45.md) |
| R1zc | The protocol form: *Αρχή έκδοσης* first, the dates level with their neighbours (#370) | [R1zc.md](R1zc.md) |
| R5ze, R5zf, R5zg, R5zh, R5zi | The inbox: which e-mail the column shows (#368), the stamp in the preview (#371, #372), its round button (#373), the red dot on *Ανανέωση* (#374) | [R5ze.md](R5ze.md), [R5zf.md](R5zf.md), [R5zg.md](R5zg.md), [R5zh.md](R5zh.md), [R5zi.md](R5zi.md) |
| R2z | *Ανανέωση* and *Τελευταία ανανέωση* on the list (#375) | [R2z.md](R2z.md) |
| R5zj, R5zk, R5zl | While the mail server does not answer, three settings, off by default: the inbox downloaded in the background (#377), registering first and moving the e-mail later (#378), receipts sent later (#379) | [R5zj.md](R5zj.md), [R5zk.md](R5zk.md), [R5zl.md](R5zl.md) |
| Z46 | The docs audit of the tasks after Z43 (#380) | [Z46.md](Z46.md) |
| V08 | Guzzle 8.7.0 and league/commonmark 2.10.12 (#381) | [V08.md](V08.md) |
| R3r | The manual in the user menu, by role (#383; step 265) | [R3r.md](R3r.md) |
| W05, W06, W07, W08 | The project pages in the README and the wiki (#382), the manual and installed version on *Πληροφορίες* (#384), the pages on GitHub Pages in Greek and English (#386; step 264), one skill that refreshes them everywhere (#388; step 267) | [W05.md](W05.md), [W06.md](W06.md), [W07.md](W07.md), [W08.md](W08.md) |
| — | Docs-only PRs without a task: OWNER-TODO steps 265 and 266 ticked (#385), step 264 done, Pages live (#387), the project pages refreshed on 2026-12-13 with the ledger's measuring script fixed (#389, a follow-up to W08) | — |
| P17, P18, P19 | Found at the rehearsal: `ops.sh status` lists every backup, `cleanup` shows what it really frees (#390; step 268); English output for the scheduler's jobs (#391; step 269) and every other command (#392; step 270) | [P17.md](P17.md), [P18.md](P18.md), [P19.md](P19.md) |
| Z47 | A server switched off every evening: the scheduled jobs one after the other, a missed test restore at the first free time (#393; step 271) | [Z47.md](Z47.md) |
| Z48–Z54 | The Codex reliability review of 2026-12-14 (R01–R09), checked and fixed: a missed full backup made up inside late working hours (#394; step 272), two saves of one protocol at once and the numbering lock's timeout (Z49, #395), automatic numbers stop at 999,999 (Z50, #396), a backup already waiting no longer starts in the working hours (Z51, #397), the first daily backup includes midnight (Z52, #398), the day's clean-up tried again when a step fails (Z53, #399), two *Αποστολή ξανά* at once send one receipt (Z54, #400); R09 was fixed by Z47 | [Z48.md](Z48.md) … [Z54.md](Z54.md) |
| Z55 | The docs audit of the tasks after Z46 (#401) | [Z55.md](Z55.md) |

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
V06, Z39, Z40, Z41, Z42, P12, P13); the docs audit Z43 covers them, Z46 the next 19 tasks and Z55 PRs #381–#400.

## Owner

Steps **239** (X03, the history under *Τελευταία αλλαγή*), **240** (Z38, only if you use encryption: nothing to do),
**241** (Z39), **242** (P12), **243** (P13), **244** and **245** (Z41), and for the later tasks **246**, **247**, **249**,
**250**, **252–263** (248 and 251 ok; 261–263: the trial of 2026-12-14, your notes), **267**–**272** (264–266 ok); OWNER-TODO's next message groups them.
Nothing is planned after this batch; R4r, PC02, MC01–MC05 and FR01–FR07 stay on hold.

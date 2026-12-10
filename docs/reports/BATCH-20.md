# Batch 20 — the owner's answers of 2026-12-10

Date: 2026-12-10 14:00 · Owner, 2026-12-10: the answers to questions 16–20, the M3 tag pushed, and «let's add a feature
where the user clicks the "Τελευταία αλλαγή" and a small popup under it shows» the protocol's history. PRs #347 (X03)
and #348 (Z38).

| Task | What | Report |
|---|---|---|
| X03 | *Τελευταία αλλαγή* on a protocol opens its history in a small popover (date and time, who, what changed; the newest 15; *Όλο το ιστορικό* for administrators), for *Διαχειριστής* and *Υπεύθυνος Πρωτοκόλλου* only, enforced on the server; the answers to questions 16–20 recorded | [X03.md](X03.md) |
| Z38 | Encrypted year archives streamed (`maennchen/zipstream-php`, MIT) and encrypted as they are written: no longer twice the year's size free on the server | [Z38.md](Z38.md) |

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
`pert.py --check`, `manual_parity.py` and the task documents check pass.

## Owner

Steps **239** (the history under *Τελευταία αλλαγή*) and **240** (only if you use encryption: nothing to do).
Nothing is planned after this batch; R4r, PC02 and MC01–MC05 stay on hold.

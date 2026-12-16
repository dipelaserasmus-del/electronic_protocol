# Batch 21 — the office's names, the drives' free space and the remote terminal

Date: 2026-12-16 19:05 · Owner, 2026-12-15 and 2026-12-16: after the rehearsal on 8090, the names on the LAN, the
drives' free space, a two-user test of the inbox, then remote access to the server over SSH. PRs #402–#416; the docs
audit Z56 closes it.

| Task | What | Report |
|---|---|---|
| P20 | `http://theseus.protokollo.local` and `http://ariadne.protokollo.local:8088` on the office LAN, also with the internet down: `tools/windows/protokollo-hosts.cmd` writes each PC's hosts file (#406) | [P20.md](P20.md) |
| R5zm | The second of two saves of the same e-mail a moment apart: an amber card *Η φόρμα σας ΔΕΝ καταχωρίστηκε*, by whom, and what was filled in that the protocol does not have; the stamp button only when a file takes a stamp (#409; Batch 20 in the tracker) | [R5zm.md](R5zm.md) |
| V09 | Symfony 8.2.2, the security releases of the day (#411) | [V09.md](V09.md) |
| P21 | The drives' real free space: `./ops.sh disk-report` from Ubuntu's cron, the card and banner on *Αντίγραφα ασφαλείας* (20 % / 10 %, corrected for the room the application needs), an estimate of the days left (#410) | [P21.md](P21.md) |
| P21b | *Troubleshooting*: what to do about each free-space message (#412) | [P21b.md](P21b.md) |
| P22 | `ops.sh` explains «error getting credentials» from an image build over SSH and the two ways on (#413) | [P22.md](P22.md) |
| P23 | The manual page *Remote terminal (SSH)*, English and Greek (#415) | [P23.md](P23.md) |
| P24 | `./ops.sh update --again` says when a newer version on GitHub is NOT taken (#416) | [P24.md](P24.md) |
| Z56 | The docs audit of #402–#416 | [Z56.md](Z56.md) |

Documents only, no task: #402 (the rehearsal on 8090 done; the office's first year 2026), #403 (the server signs in by
itself and locks the screen), #404 ([the move-day checklist](../MOVE-DAY-CHECKLIST.md)), #405 (the names Theseus and
Ariadne, the LAN addresses, HTTPS optional), #407 (the nightly shutdown and the start-after-logon tasks), #408 (P21
planned), #414 (the project pages refreshed).

## What it means for the office

The server switches itself off at night and comes back, signs in and locks the screen by itself, and the system
operator can reach its Ubuntu from another computer over SSH (*Remote terminal (SSH)*). After the move the staff type
`theseus.protokollo.local` instead of an address, even with the internet down. The administrators see on
*Αντίγραφα ασφαλείας* how full the drives are, with a warning before one is full. Two people registering the same
e-mail at once can no longer miss that only the first save counted.

## Owner

Steps **273** (print the move-day checklist), **274** (after the move: the LAN names on each PC), **275** (the two-user
test again), **276** (`./ops.sh disk-report --install` on the 8090 rehearsal), **277** (an image build over SSH shows
the hint; tell whether its check commands answered on Docker Desktop), **278** (read *Remote terminal (SSH)*) and
**279** (nothing to do). Still open from Batch 20: the notes on the trial of 14 December (261–263) and the backup times
for your evenings (271; 272 optional). Then question 2 and the move ([DEPLOYMENT.md](../DEPLOYMENT.md)). Nothing else is
planned; R4r, PC02, MC01–MC05 and FR01–FR07 stay on hold.

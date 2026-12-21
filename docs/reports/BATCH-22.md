# Batch 22 — the list's missing numbers, the three-pane inbox, backups deleted by hand

Date: 2026-12-21 22:46 · Owner, 2026-12-17 and 2026-12-18: a warning for a typed number far above the next one, a
banner when the protocol year is still last year's, then the requests of 18 December (the missing numbers as links,
folders, dates of missing numbers, the three-pane inbox, Κείμενο ⟷ HTML, backups deleted by hand, the clean-up's
false failure). PRs #418–#435; the docs audit Z59 closes it. Also between batches, in Batch 21 in the tracker: F11
(#419), V10 (#420) and RD03 (#421).

| Task | What | Report |
|---|---|---|
| R5zn | A number typed far above the next one (125000 for 12500) is still *✔ Ελεύθερος*, with an amber warning of the numbers left empty; a number taken meanwhile is refused on save (#424) | [R5zn.md](R5zn.md) |
| R5zo | A banner on *Νέο* when *Ενεργό έτος πρωτοκόλλησης* is still last year: red when saving will be refused, amber when it would continue last year's numbering (#425) | [R5zo.md](R5zo.md) |
| R2za | The numbers of *Κενά στην αρίθμηση* are links to their *ΚΕΝΟ* rows; a missing number typed into *Μετάβαση σε* does the same (#427) | [R2za.md](R2za.md) |
| R6za | After a save that changes a folder's users, the form stays open and offers *Εφαρμογή και στα υπάρχοντα πρωτόκολλα* (#428) | [R6za.md](R6za.md) |
| A14 | A missing number shows its date when the protocols before and after it share it (#429) | [A14.md](A14.md) |
| P25 | Over SSH, the empty Docker configuration set once in `~/.bashrc`, recommended first in the manual and by `ops.sh` (#430) | [P25.md](P25.md) |
| R5zp | Three-pane inbox: after a save, scrolling on takes the pane to the next e-mail and closes the docked preview (#431) | [R5zp.md](R5zp.md) |
| R5zq | Three-pane inbox: the pane's bar and subject stay in view, the preview docks below them (#432) | [R5zq.md](R5zq.md) |
| R5zr | One Κείμενο ⟷ HTML switch (as on a phone) for every e-mail at once, kept per user; the old folds are gone (#433) | [R5zr.md](R5zr.md) |
| Z57 | /backups marks a backup whose files are no longer on the disk (or whose disk is not available), leaves it out of the tiers and the space, and a banner says so (#434) | [Z57.md](Z57.md) |
| Z58 | The hourly clean-up no longer shows as a failed job in the scheduler's log (#435) | [Z58.md](Z58.md) |
| Z59 | The docs audit of #418–#435 | [Z59.md](Z59.md) |

Documents only, no task: #418 and #422 (the project pages refreshed), #423 (the database schema page on the site),
#426 (the manual's cheat-sheet of the system operator's commands).

## What it means for the office

The list leads straight to a missing number, with its date when it is certain, and warns about a mistyped number or a
year left on last year's. In the three-pane inbox the file you are looking at always shows whose it is, and the next
e-mail takes the pane once you scroll on; text or HTML is one switch, remembered for you on every computer. A folder's
new users can be applied to its existing protocols right after the save. A backup deleted by hand, or on a disk that is
unplugged, is no longer shown as a good one.

## Owner

Steps **280**–**289** in [OWNER-TODO](../../OWNER-TODO.md) (Z58 has nothing to try). Still open from earlier batches:
the notes on the trial of 14 December (261–263), the backup times for your evenings (271; 272 optional) and steps
273–279 of Batch 21. Then question 2 and the move ([DEPLOYMENT.md](../DEPLOYMENT.md)). Nothing else is planned; R4r,
PC02, MC01–MC05 and FR01–FR07 stay on hold.

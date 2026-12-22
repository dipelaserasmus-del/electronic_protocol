# R1zd — The files of a protocol: one steady line each; the N+1 pop-up

Date: 2026-12-22 13:47. Reported by the owner on 2026-12-22, from the development machine: opening a protocol showed a browser pop-up
(«Found the following N+1 queries…»), and in *Συνημμένα* the buttons beside the files moved from line to line.

## What was wrong
- **The pop-up.** While the page was drawn, the form read the same protocol again (with its assignments and files) to check its
  number and its date: two or three times instead of once. Only for whoever may change the number (administrators, the
  Υπεύθυνος Πρωτοκόλλου) while *Έλεγχοι καταχώρισης* is off. The pop-up comes from a tool that is installed only for development; in
  production there is none, just a few needless reads. No data was affected.
- **Why no test saw it:** the tests' browser closes pop-ups by itself, and the demo data has *Έλεγχοι καταχώρισης* on.
- **The files.** The row was allowed to wrap: a long name pushed 👁, ✎ or ✕ to another line, differently in every row.

## What changed
- `ProtocolForm`: the protocol read for drawing is used by the checks too.
- Every file's row has the same places: type, size, 👁 at the left; the name in the middle, the only part that wraps; ✎ and ✕ at the
  right. An ΑΔΑ or the stamp's note is under the name. On a phone every name is on its own line under its buttons.
- The same row for files not saved yet (*ΝΕΟ*; in a narrow panel the *ΑΔΑ* box is under every name) and for the saved files of a
  registered e-mail in *Εισερχόμενα*, which wrapped too.
- Manual: *Attachments* says where ✎ is; pictures `user-protocol`, `user-protocol-full`.

## How it was verified
- `ProtocolFormTest`: the page of a saved protocol reads its files and assignments once. It fails on the old code.
- `e2e/tests/file-rows.spec.js`: five names, short to very long, at seven widths (390 to 1920px), saved and not: every control in the
  same place in every row. And three protocols and every page of the menu, with *Έλεγχοι καταχώρισης* on and off: no N+1
  warning. On the old code it shows the owner's message.
- Pictures: [saved](img/R1zd/r1zd-files.png), [not saved yet](img/R1zd/r1zd-new-files.png), [phone](img/R1zd/r1zd-files-phone.png).

## Owner actions
None. To try it: step 298 in OWNER-TODO.

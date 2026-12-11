# R5zg — the stamp at once on a file open while registering; no link to an empty HTML

Date: 2026-12-11 22:08 (Greek time). Owner's report (2026-12-11), with a screenshot of an e-mail without text.

## What was wrong
1. With the e-mail beside its form (three columns), a PDF opened with 👁 in the column on the right stays open over it
   while the form is filled in. Pressing *Καταχώριση* gave the e-mail its number, but the window kept *Με σφραγίδα*
   greyed out («η σφραγίδα θα είναι διαθέσιμη αφού αποδοθεί αριθμός πρωτοκόλλου») until it was closed and the file
   opened again. The window reads a file's details when it opens: it was still the e-mail's attachment, not yet the
   protocol's file.
2. An e-mail without text whose HTML part shows nothing offered *Άνοιγμα του (κενού) HTML σε νέα καρτέλα*. Owner: «does
   not make any sense» — there is nothing to open.

## What changed
- `resources/modern/preview.js`: on `inbox-done` (sent when an e-mail is registered or moved), if the window shows one
  of that e-mail's attachments, `toSaved()` finds the same file among *Τα αρχεία του πρωτοκόλλου* by the attachment's
  key (Codex review: two attachments may share a name; registration keeps the key in the stored name, the saved file's
  row carries it as `data-mail-key`) (the pane's or
  the card's, whichever is on screen; it waits for the redraw) and shows it from there: the real switch, the stamped copy,
  ‹ › through the protocol's files. A file whose ✓ was off was not kept: only the greyed promise goes.
- `partials/inbox-mail-body.blade.php`: no link to a blank HTML part.
- The manual (both editions), `docs/INBOX.md`.

## How it was verified
- Browser test «registered with its PDF open: the window offers the stamp at once (R5zg)» (`inbox-beside.spec.js`,
  Chromium here, Firefox in CI): the window stays open on the same file, *Με σφραγίδα* shown, the greyed one hidden, the
  file from `/download/<id>`. It failed before the change (the switch stayed hidden).
- `test_saved_files_carry_the_key_of_their_attachment` (two attachments named the same: each saved row carries its own
  attachment's key); it fails without `data-mail-key`.
- `tests/Feature/InboxEmptyBodyTest.php`: no «(κενού) HTML» and no link to the blank part; InboxTest passes.
- The three-pane inbox and preview specs pass (9 tests).
- Screenshot: [the window right after Καταχώριση](img/R5zg/r5zg-stamp-after-register.png).

## Also shown to the owner
Six ways to draw «Με σφραγίδα» as an icon (round button with a seal, a rubber stamp, a postage stamp, an award, the
rubber stamp in red ink, icon with a short word), off / on / greyed, in the preview's header. Waiting for the owner's
choice; not part of this change.

## Owner actions
Step **257** in [OWNER-TODO](../../OWNER-TODO.md).

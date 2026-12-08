# R5za — With an envelope, the e-mail's number and date show once

Date: 2026-12-08 12:25 (Greek time). Asked by the owner, with a screenshot of the inbox: «selecting any decoration
(other than no-decoration) results in showing two times the N out of M as well as the datetime. Whenever we have a
decoration showing we only need once this information.»

## What was wrong
With any look of *Εμφάνιση των e-mail* other than *Καμία* (*Αεροπορικός*, *Χάρτινος*, *Λιτός φάκελος*, with or without
the holiday touch), each e-mail showed «N από M» and its date twice: on the envelope's address strip (R5p) and again
in the lavender header right under it (badge on the left, date with seconds on the right), which was there before
the envelopes existed.

## What changed
- With an envelope, the header shows only the subject. «N από M» and the date stay on the envelope's strip.
- They are still in the header for screen readers (Bootstrap's `visually-hidden`): the strip is `aria-hidden`, so
  without them a screen reader would no longer hear the number or the date.
- *Καμία (μόνο μια γραμμή)* is unchanged: no strip, so the header keeps the blue «N από M» and the date.
- One template change in `resources/views/livewire/email-inbox.blade.php`; no new setting.

## How it was verified
- PHPUnit `InboxTest::test_an_envelope_shows_the_place_and_the_date_once`: for each of the three envelopes, «N από M»
  and the date once on the strip and only `visually-hidden` in the header (no badge); with «none» the header shows
  them. It fails on the old template and passes now. The inbox, season, envelope and preference tests (107) pass; the
  full suite runs in CI (locally, from a worktree, the restore tests fail on the database name, unrelated).
- Browser: `e2e/tests/inbox-envelopes.spec.js` «an envelope shows «N από M» and the date once (R5za)», run with the
  Christmas touch on (today's date), invented e-mails only:

| Air mail | Paper | Plain | None (unchanged) |
|---|---|---|---|
| ![airmail](img/R5za/r5za-airmail.png) | ![paper](img/R5za/r5za-paper.png) | ![plain](img/R5za/r5za-plain.png) | ![none](img/R5za/r5za-none.png) |

- Manual: the picture *user-inbox* retaken (it showed the double line); one sentence in
  [register-from-email.md](../manual/user/register-from-email.md) says where the number is.

## Owner actions
- Step 207 in [OWNER-TODO.md](../../OWNER-TODO.md): *Update*, open *Εισερχόμενα*, try each look under ⚙.

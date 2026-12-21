# R5zr — The inbox: Κείμενο ⟷ HTML in one place, with a switch saved per user

Date: 2026-12-21 19:42. Asked by the owner, 2026-12-18 (with a picture of an iOS switch); «Drop the collapse» the same day.

## What was asked
Each e-mail showed its text and its HTML in two folded sections, one under the other (*Κείμενο*, *Εμφάνιση HTML*),
each opened or closed for the whole page and remembered by the browser (R5c). The owner asked for the two in the same
place, with a switch between them that works like the iOS switch, the choice remembered for the whole page whatever
the e-mail, per user. Asked whether to keep the old fold as well, the owner decided: drop it.

## What changed
- `UserPreferences`: a new key `inboxPart`, `html` (default) or `text` (`inboxPart()`); `/preferences` refuses
  any other value. Saved with the account, so it follows the user to every computer.
- `partials/inbox-mail-body.blade.php`: one `.inbox-part` per e-mail: *Κείμενο* [switch] *HTML* and ↗ (the HTML in a
  new tab), then the text or the HTML frame. The server draws the user's choice already (no flicker); an e-mail with
  only one of the two shows that one, without a switch. The same in the card below the form and in the pane beside it.
- `inbox.js` `inboxPart(part, both)`: the switch (or a click on either word) changes every e-mail of the page at once
  (`inbox-part` event), keeps the clicked switch where it was (R5o's `keepInPlace`), fits the HTML frames that come
  into view and saves the choice (`savePreference`; a toast if the save fails). R5c's folds and their browser keys
  (`inbox.part.text` / `inbox.part.html`) are gone: the keys are removed when the page loads.
- `app.scss`: the switch as on a phone: grey with the knob left for the text, green (#34c759) with the knob right for
  the HTML; the word shown in the normal colour, the other grey.
- Decision recorded (owner, 2026-12-18): «Drop the collapse»: no fold any more, no question in OWNER-TODO.

## How it was verified
- PHPUnit `tests/Feature/InboxPartTest.php` (new): HTML by default with the switch on and the text hidden; text only
  and HTML only shown without a switch; the choice saved per user (`text`), refused for a wrong value, another user
  keeps HTML; the pane follows the same choice. `InboxTest` asserts the switch instead of the folds. The inbox tests
  (75) pass.
- Browser `e2e/tests/inbox.spec.js`: R5c's test replaced: the old key removed, HTML by default, the switch turns every
  e-mail of the page to the text, kept after a reload (the account), the word «HTML» switches back
  ([HTML](img/R5zr/r5zr-html.png), [text](img/R5zr/r5zr-text.png)); R5o's test: the clicked switch stays in place both
  ways. `inbox.spec.js` (27) and `inbox-beside.spec.js` (7) pass.

Manual: user/register-from-email.md (*Ανάγνωση ενός e-mail*), both editions: the switch, the choice kept with the
account; the picture `user-inbox-beside.png` retaken (the switch in the pane); public/manual rebuilt.

## Owner actions
Step **288** in OWNER-TODO.

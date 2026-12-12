# R5zi — A red dot on the inbox's «Ανανέωση» when new e-mails arrived

Date: 2026-12-12 10:40 (Greek time). Owner, 2026-12-12: «do it, but instead of a text display a small red dot on top right of
"Ανανέωση" button».

## What was asked
The protocol list refreshes itself every few minutes; the inbox does not, on purpose: someone may be filling in a form.
Only the red number next to *Εισερχόμενα* changed by itself, so on the inbox page itself nothing near the list said that
it was no longer complete.

## What changed
- A small red dot on the top right corner of *Ανανέωση* when e-mails arrived after the list was read. Pointing at the dot
  says *Ήρθαν νέα email*. Pressing *Ανανέωση* (or changing page) reads the list again and the dot goes.
- It uses the check the red number already makes (every minute while the tab is shown, and on coming back to it), with no
  extra question to the mail server. One answer is shared by everybody for a minute, so the dot may take up to about two
  minutes to appear.
- It compares the newest e-mail, not the number of e-mails: when one is registered and another arrives the number stays
  the same, but the dot still shows. An e-mail registered by a colleague shows no dot: nothing new arrived.
- Code: `InboxCount::check()`, `/inbox/count` (`newest`, `box`), `EmailInbox` (`newest`, `box`, event `inbox-newest`),
  `inbox-count.js`, `inbox.js` (`newMail()`), `email-inbox.blade.php`.
- Manual: `user/register-from-email.md`, both editions. Pictures: no change (the dot is not there normally).

## How it was verified
- PHPUnit, the inbox's tests (107), with a new one: the newest e-mail in the page and in the check, the same count with a
  newer e-mail, an empty inbox. The tests of `/inbox/count` now check `count` by its name, since the answer has two more
  fields; the new test checks the whole answer.
- Browser test «R5zi»: no dot when nothing is new, the dot at the button's top right corner, it stays when the mail server
  does not answer, it goes after *Ανανέωση*. The check's answer is simulated there; no new e-mail is sent.
- Screenshots: [with the dot](img/R5zi/r5zi-dot.png), [after *Ανανέωση*](img/R5zi/r5zi-refreshed.png).

## Owner actions
Step **259** in [OWNER-TODO](../../OWNER-TODO.md).

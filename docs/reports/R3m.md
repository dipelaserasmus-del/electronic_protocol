# R3m — Inbox: the order (νεότερα / παλαιότερα πρώτα) under ⚙

Date: 2026-12-02 13:35. Asked by the owner (2026-12-02): «place the *νεότερα / παλαιότερα πρώτα* setting under the gear button».

## What was asked
The inbox's order was a small link at the top right, next to *Τελευταία ανανέωση* (R5v). The owner wanted it with the
page's other choices, under **⚙**.

## What changed
- The link *νεότερα πρώτα ↓* / *παλαιότερα πρώτα ↑* is gone from the heading row.
- Under ⚙ on the *Εισερχόμενα* page, after *Εμφάνιση των e-mail*, a new section **Σειρά των e-mail** (with an ⓘ
  tooltip) offers *Νεότερα πρώτα* and *Παλαιότερα πρώτα*; a ✓ marks the current one.
- A click saves the choice with the account, as before, and lists the e-mails again in that order from the first page.
  The menu stays open. Until a user chooses, the setting *Σειρά e-mail* (Ρυθμίσεις) decides, as before.
- With a single page (no pager) the heading still says how many e-mails there are (*8 email*).

![the order under ⚙](img/R3m/r3m-order-menu-oldest.png)

## How it was verified
- PHPUnit `InboxTest::test_each_user_chooses_the_order_under_the_gear_and_the_range_is_shown_once` (replaces R5v's
  click test): no link in the heading, the two choices in the menu with the current one pressed, the choice saved via
  `/preferences`, the list from page 1 in the new order, another user still on the setting. `InboxTest` and the
  preference tests: 50 passed.
- Browser: `e2e/tests/inbox.spec.js` «the inbox order is chosen under the gear» — opens ⚙, switches the order, the first
  e-mail changes, the choice survives a reload, and back. Screenshot above (synthetic mailbox).

Manual: *Open the inbox* and *Choose the look of the e-mails* in `docs/manual/user/register-from-email.md` updated
(text only; that page has no picture of the heading row).

## Owner actions
Try step 149 in [OWNER-TODO.md](../../OWNER-TODO.md).

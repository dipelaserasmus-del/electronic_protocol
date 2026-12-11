# R3q — «Please wait» while reordering; the user form brought into view

Date: 2026-12-11 09:13. Asked by the owner.

## What was wrong
- *Εισερχόμενα*: choosing the other order under ⚙ (*Σειρά των e-mail*) takes several seconds (the mail server is read
  again) and nothing showed that the application was working, so users would click elsewhere.
- *Λίστα*: sorting by a column title showed only a small grey «φόρτωση…» at the far right of the filters.
- *Χρήστες*: *Επεξεργασία* on a user far down the list opened the form at the top of the page, out of view.

## What changed
- Inbox: a blue notice «Αλλαγή σειράς των email… Παρακαλώ περιμένετε.» with a spinner appears at the click (before the
  choice is even saved) and goes when the list is drawn again (`resources/modern/preferences.js`, `email-inbox.blade.php`).
- List: while `sortBy` runs, the notice «Ταξινόμηση της λίστας… Παρακαλώ περιμένετε.» shows above the table and the
  table is dimmed and not clickable (`.list-busy`).
- Users: `UserAdmin::edit` scrolls the page smoothly to the top, where the form is.

## How it was verified
- Browser tests: `inbox.spec.js` «changing the inbox order shows that it is working (R3q)», `protocol-list.spec.js`
  «sorting by a column shows that it is working (R2y)», `users.spec.js` «editing a user from far down the list scrolls
  up to the form (R6aa)» (Livewire's answers slowed down in the tests so the notices can be seen). The whole of
  `inbox`, `protocol-list`, `users` and `page-preferences` specs pass (51); PHPUnit `UserAdmin|Users` passes.
- Screenshots: [inbox](img/R3q/r3q-inbox-reordering.png), [list](img/R3q/r2y-list-sorting.png),
  [users](img/R3q/r6aa-user-form-in-view.png).

Manual: no change (no screen, label or step changes; only waiting notices).

## Owner actions
Step 247 in OWNER-TODO.

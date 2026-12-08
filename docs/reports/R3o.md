# R3o — No «Σύνθετη αναζήτηση» / «Λίστα» buttons on the search results page

Date: 2026-12-08 10:44 (Greek time). Asked by the owner, on the real copy (8081): «remove buttons Σύνθετη Αναζήτηση & Λίστα from
page /search?q= as they are not needed here».

## What was asked
The results page of the search box (`/search?q=…`) had two pills in its title row: *Σύνθετη αναζήτηση* (the advanced
search with the same search filled in, R3c) and *Λίστα*. Both are already in the top bar: the sliders button of the
search box and the *Λίστα* menu. The same was done for the advanced search page in R3n.

## What changed
- `resources/views/livewire/search-results.blade.php`: the two pills are gone; the ⚙ (the page's preferences) stays.
- `resources/views/search/box.blade.php`: so that nothing is lost, the search box's sliders button
  (*Σύνθετη αναζήτηση*), on the results page, opens the advanced search **with the same search filled in**
  (`SearchPage::paramsFor`, as the pill did). On every other page, or with an empty search, it opens `/find` as before.
- `App\Livewire\SearchResults` no longer builds the pill's address.

## How it was verified
- PHPUnit: `GlobalSearchTest::test_the_results_page_has_no_pills_and_the_box_button_carries_the_search` (no pills; the
  box button carries `w=…` on `/search?q=αίτηση`, plain `/find` on an empty search and on the list);
  `test_the_advanced_screen_opens_with_the_same_search` now follows the box's button. Search tests: 33 passed.
- Browser: `e2e/tests/global-search.spec.js` checks that the title row has no pills and opens the advanced search from
  the box's button with the same words, folder and year. Screenshot:

  ![The results page without the pills](img/R3o/results-page.png)

- Manual: [user/search.md](../manual/user/search.md) (*The results page*) says where the advanced search and the list
  are now; its picture `user-search-results.png` retaken with the demo data.

## Owner actions
- Step 206 in [OWNER-TODO.md](../../OWNER-TODO.md).

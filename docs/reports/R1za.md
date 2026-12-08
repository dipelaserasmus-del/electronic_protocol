# R1za — The protocol page's layout choices under ⚙, only where they apply

Date: 2026-12-08 13:20 (Greek time). Asked by the owner on 2026-12-08: «place these controls under the gear button at the top right
of the screen. include it only in screens where it's relevant. especially when the user has selected "Στενό, στο
κέντρο" the Δύο στήλες option is not appliable, right? let's make sure that we only show the relevant settings based on
the preferences the users set.»

## What was asked

The protocol page had a row above its sections with *Μία στήλη* / *Δύο στήλες* and *Επαναφορά διάταξης* (R1i). The
owner wanted them under ⚙ (the page's own choices, R3l), only on the page they apply to, and *Δύο στήλες* not offered
when it cannot work.

The owner's guess was right, with one exception. Two columns are drawn only in a window of 1200 pixels or more, and
with *Στενό, στο κέντρο* only when the page is at least 1100 pixels wide. At its usual width (about half the screen,
at least 60rem = 960 pixels) the narrow page is always one column, so the choice did nothing there. A narrow page made
wider with + past 1100 pixels does show two columns again.

## What changed

- The row above the sections is gone. ⚙ of the protocol page (new, open, copy) has a section *Διάταξη ενοτήτων*:
  *Μία στήλη*, *Δύο στήλες* (✓ on the current one) and *Επαναφορά διάταξης*. Its ⓘ says how to drag (⠿) and fold
  (▴ / ▾) a section, and that two columns need a wide page. No other page has this section.
- *Μία στήλη* / *Δύο στήλες* are hidden whenever two columns cannot be drawn: the same two limits as the sections'
  own CSS (a window under 1200px; `.layout-narrow` with `<main>` under 1100px, a container query). It follows the
  width at once: *Όλη η οθόνη* / *Στενό, στο κέντρο* and − / + while the menu is open. *Επαναφορά διάταξης* stays (it
  also restores the order and folded sections).
- The menu is `wire:ignore`, so `ProtocolForm::setColumns()` / `resetLayout()` send a `form-columns` event and
  `resources/modern/preferences.js` moves the ✓.
- Code: `resources/views/components/page-preferences.blade.php` (prop `form`), `protocol-form.blade.php`,
  `app/Livewire/ProtocolForm.php`, `resources/modern/app.scss` (`.form-columns-choice`), `resources/modern/preferences.js`.
- Manual: [register-a-protocol.md](../manual/user/register-a-protocol.md#arrange-the-sections),
  [the-screen.md](../manual/user/the-screen.md#your-preferences-); pictures `user-new-protocol`, `user-protocol`,
  `user-protocol-full` retaken (no row), new `user-protocol-layout`.
- Guide: [PROTOCOLS.md](../PROTOCOLS.md).

## How it was verified

- PHPUnit: `ProtocolFormTest::test_the_layout_choices_are_under_the_gear` (no row; the section in ⚙ with its ✓ and
  tooltip; `form-columns` sent with the stored value, 2 after a reset or an invalid value),
  `ModernLayoutTest::test_each_page_has_its_own_choices_under_the_gear` (the section only on the protocol page).
  `ProtocolFormTest`, `ModernLayoutTest`, `InboxTest`, `SeasonalEnvelopesTest`: 126 passed.
- Browser (`e2e/tests/protocol-form.spec.js`): the new test *the layout choices under ⚙ … (R1za)* checks the whole
  screen (both choices, ✓ moves, the menu stays open), *Στενό, στο κέντρο* at its usual width (no columns choice, one
  column on the page), widened with + to 1100px (the choice back, two columns on the page), a 1100px window (hidden)
  and the list (no section). The R1i test now chooses through ⚙. `page-preferences.spec.js` passes.

![⚙ of the protocol page on the whole screen](img/R1za/r1za-menu-full.png)

![⚙ with Στενό, στο κέντρο: only Επαναφορά διάταξης](img/R1za/r1za-menu-narrow.png)

## Owner actions

Try step 209 in [OWNER-TODO.md](../../OWNER-TODO.md).

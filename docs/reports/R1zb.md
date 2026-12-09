# R1zb — A copy offers the original's number for «Σχετικοί αριθμοί»

Date: 2026-12-09 07:41 (Greek time). Asked by the owner on 2026-12-09.

## What was asked

When a user copies a protocol (*Αντιγραφή ως νέο*), the form should **suggest** the original protocol's number for
*Σχετικοί αριθμοί*, the way keywords are suggested: offered, not added by itself.

## What changed

- The copy form shows, under *Σχετικοί αριθμοί*, *Πρόταση από το αρχικό πρωτόκολλο:* with one button, *+ N/YYYY* (the
  number of the protocol that was copied). A click adds it as a tag (green ✔, it exists); the suggestion then goes.
- Nothing is added unless the user clicks. The suggestion also goes when the number is typed by hand, in any spelling
  (`121`, `0121`, `121/2026`); it comes back if the tag is removed.
- A new protocol and the editing of a saved one show no suggestion.
- Code: `ProtocolForm::$copyOfNumber` (locked, set when the copy opens) and `suggestedRelated()`;
  `#related-suggestions` in `protocol-form.blade.php`, styled as the keyword suggestions. Guides:
  [PROTOCOLS.md](../PROTOCOLS.md), [RELATED-NUMBERS.md](../RELATED-NUMBERS.md).

## How it was verified

- PHPUnit `ProtocolFormTest::test_a_copy_suggests_the_original_number_as_related`: offered on a copy, the field keeps
  the original's own *Σχετικοί*, a click adds it and hides it, removing the tag brings it back, a bare `03` of the same
  year counts as the same number; nothing on edit or on a new protocol. Full suite green.
- Browser (`e2e/tests/protocol-form.spec.js`, «a copy offers the original's number … (R1zb)»), demo data:

  ![The copy offers the number](img/R1zb/r1zb-copy-offers-number.png)

  ![After the click](img/R1zb/r1zb-copy-number-added.png)

- Manual: [Edit, copy or delete a protocol](../manual/user/edit-a-protocol.md#copy-as-new), step 3 (text only).

## Owner actions

Try step 214 in [OWNER-TODO.md](../../OWNER-TODO.md).

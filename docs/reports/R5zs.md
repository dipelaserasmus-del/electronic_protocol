# R5zs — The two «N από M» of the three-pane inbox at the same height

Date: 2026-12-22 11:13. Asked by the owner, 2026-12-22.

## What was wrong
In the three-pane view (*Περιεχόμενο των email*: *Δίπλα στη φόρμα*) the form's *N από M ▸* and the e-mail's *◂ N από M* are a
pair. While the form scrolls, its pill is held under the top bar, 9.3 px higher than the other one.

## What changed
`app.scss`: the form's pill is held where the pane is and centred on the height of the pane's bar, both from two shared
values (`--inbox-pane-top`, `--inbox-pane-bar`), so a later change of either moves both. Nothing else moves.

## How it was verified
- Browser, `e2e/tests/inbox-beside.spec.js` (new test, also for Firefox in CI): with an envelope and with *Καμία*, at two
  scroll positions, the middles of the two pills are less than 1 px apart. Before the change the test measured 9.3 px.
  All 8 tests of the file pass in Chromium. [Screenshot](img/R5zs/r5zs-same-height.png).

Manual: no change (its picture shows the form at the top; retaken with R5zv, which changes the same screen).

## Owner actions
Step **290** in OWNER-TODO.

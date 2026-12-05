# LIC02 — NOTICE says from when the licence applies

Date: 2026-12-05 16:10 (Greek time). Asked by the owner.

## What was asked

A parallel session pointed out a gap. From 2026-11-10, when the rebuild began, to 2026-12-04, when LIC01 merged at
12:05 Greek time, the public repository's only licence file was the original MIT one. `NOTICE` did not say from when the
new licence applies.

The owner chose to state the cut-off in `NOTICE` and to assume that nobody has taken a copy or forked the project
before then. The parallel session checked GitHub on 2026-12-05: no forks, no stars, no releases, 22 unique visitors in
14 days.

## What changed

- `NOTICE`, under the copyright line:

  «Η άδεια του αρχείου LICENSE ισχύει για τις εκδόσεις από τις 4 Δεκεμβρίου 2026 (PR #266) και μετά. Για παλαιότερες
  εκδόσεις ισχύει το αρχείο άδειας που τις συνόδευε.»

  The wording is neutral on purpose: it does not say that the 2026 work before that date was MIT. The old file named
  only the 2017 author, so how it applies to the 2026 work is a question for a lawyer, and `NOTICE` should not answer it.
- Not done, on purpose:
  - The milestone tags (M0, M1, M2) were not moved or deleted. That would revoke nothing, because the commits stay in
    `master`'s history, and it would break `MILESTONES.md`.
  - History was not rewritten (CLAUDE.md: never force-push `master`).
- `LicenceTest` checks the new sentence.

## How it was verified

- `LicenceTest` (PHPUnit), in CI.
- No screen changes, so no browser test was needed. Manual: no change.

## Owner actions

None. If a lawyer's review happens later, add the 2026-11-10 → 2026-12-04 window to the questions (noted in
OWNER-TODO, *Already decided*).

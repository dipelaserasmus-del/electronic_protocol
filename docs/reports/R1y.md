# R1y — An e-mail saved by Thunderbird is no longer refused as «a file that can run code»

Date: 2026-12-04 08:53 (Greek time). Reported by the owner: an e-mail saved as `.eml` could not be dropped on a new
protocol (refused as possibly unsafe), while the PDF attached to it could.

## What was wrong

Every upload is checked by its name and by its content (`SafeFile::refuse()`, R4a): a web page renamed to `.pdf` is
refused. The content check asks libmagic, the server's file-type detector, which recognises an e-mail only by its first
line (`Return-Path:`, `From `, …). An e-mail saved by Thunderbird starts with Thunderbird's own lines
(`X-Mozilla-Status`, `X-Mozilla-Status2`), so libmagic does not see an e-mail; it then looks for HTML in the first
4 KB. When the e-mail's text part is short, its HTML part (`<!DOCTYPE html>`) begins inside those 4 KB, so the whole file
was called a web page (`text/html`) and refused with *δεν επιτρέπεται: είδος αρχείου που μπορεί να εκτελέσει κώδικα*.

The owner's file showed exactly this, checked locally only (nothing from it is in this repository): `text/html`, and
`message/rfc822` once the two Thunderbird lines were removed. Of the e-mails saved earlier, the other Thunderbird ones
passed only because their HTML began later in the file.

## What changed

- A file named `.eml` that libmagic calls `text/html` is taken for an e-mail (`message/rfc822`) when its content starts
  with a block of mail headers (`Name: value` lines up to the first empty line) that holds `From` and `Date`, both
  required in every e-mail (`SafeFile::sniff()`).
- The `.eml` is stored with the type `message/rfc822` instead of `text/html`.
- Nothing else is loosened: only `text/html` is overridden, and only for the `.eml` extension (`x.html.eml` is still
  refused by its name); programs are refused as before. An `.eml` was never shown as a page of the application: it is
  downloaded, or previewed as an e-mail in a sandbox without scripts (R4q).

## How it was verified

- PHPUnit `ThunderbirdEmlTest` (an invented e-mail laid out as Thunderbird saves it, with a short text part and HTML
  early): libmagic says `text/html` for it and `message/rfc822` without the Thunderbird lines (the cause, kept as a
  test); it is accepted now (refused before), also with LF line ends; dropped in a new protocol it fills the form and
  its attachment is added; saved, it is stored as `message/rfc822` and downloads. Still refused: a web page named
  `.eml`, Thunderbird's lines followed by headers without `Date`, a page inside the headers, headers with no empty
  line after them, the same e-mail named `.txt` or `.html.eml`. `SafeFileTest`, `EmailUploadFormTest`, `PreviewTest`,
  `FilesAndMailLimitsTest` pass; the whole suite too (1014 tests; only `BackupTest`, which fails in a worktree because
  of the database name, as in R1x).
- The owner's file, locally: `SafeFile::sniff()` gives `message/rfc822`, `refuse()` accepts it.
- Browser (`e2e/tests/email-upload.spec.js`, «an e-mail saved by Thunderbird is dropped in like any other, not
  refused as a web page (R1y)»): a real drop on the new protocol page fills *Θέμα*, adds the `.eml` and its attachment,
  no refusal message. The whole spec passes.

![The form filled from a Thunderbird e-mail](img/R1y/thunderbird-eml-accepted.png)

Manual: no change (it already says an e-mail saved by Thunderbird can be dropped on the form).

## Owner actions

- Try it: drop the same `.eml` on *Νέο* again (see OWNER-TODO).

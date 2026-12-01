# R1r: an e-mail file (.eml) fills in a new protocol

Last update: 2026-12-01 16:10 (Greek time)

## What the owner asked (2026-12-01)

In the new protocol form, a `.eml` file that is uploaded or dropped should fill the form in the same way the inbox does.
The user can then register e-mails from their own mail program. The form is only filled in and then waits: the user
saves it as it is, or changes fields first.

## What was there

The form took a `.eml` like any other file, as an attachment. Only the inbox (Εισερχόμενα, IMAP) filled a form from an
e-mail (`EmailRegistration::defaults()`).

## What changed

- **`App\Services\Mail\EmailUpload`** reads a file named `.eml` the way the inbox reads an e-mail (`MailParser` →
  `MailContent::summary()`, so it handles Greek charsets, broken encoded words and winmail.dat) and returns:
  - the inbox's values (`EmailRegistration::defaults()`): *Θέμα*; *Αριθμός εισερχομένου* = the time it was sent and
    *Ημ/νία εισερχομένου* = its date (the owner's rule of 2026-11-20); *Αρχή έκδοσης* = the sender; *Παραλήπτης* = the
    user; *Περίληψη εισερχομένου* = the start of the text; and *Παρατηρήσεις* «παρελήφθη με email», which the inbox
    writes on save;
  - the e-mail's date (`email_date`);
  - each attachment as a Livewire temporary upload, as if the user had chosen it (winmail.dat's files instead of it).
- **The form** (`ProtocolForm::updatedPicked()` → `fillFromEmail()`), for a **new** protocol only (a copy as new
  counts as new):
  - fills only the fields that are **empty** and that the user **may change** (`ProtocolAccess` head / in). Anything
    typed before the drop stays;
  - keeps the `.eml` as a new file and adds its attachments as new files (*ΝΕΟ*), each with *αφαίρεση*. An attachment
    that runs code is refused with the usual message, and the rest are filled in;
  - shows a blue note at the top: what was filled in and how many attachments were added, then «Ελέγξτε τη φόρμα και
    πατήστε Αποθήκευση». Nothing is saved before *Αποθήκευση*;
  - on save, sends the e-mail's date (a locked property) while the `.eml` is still among the new files. As in the
    inbox, *Τόπος έκδοσης* is then not asked for, and the receipt says when the e-mail was sent;
  - does **not** fill *Αποστολή απόδειξης στο email* by itself, because a receipt is sent on save. A button under it,
    «Στον αποστολέα του email: …», fills in the sender's (Reply-To / From) address on a click.
- One e-mail fills the form (review of #211): another `.eml` dropped while it is among the new files is only attached,
  with a note, so the date and the receipt address are always those of the e-mail that filled the form; removing that
  e-mail drops its date and address, and another `.eml` can then fill what is still empty.
- Two files of one save with the same name (an e-mail's «image001.png» twice, or two dropped files) are both kept: the
  second is stored as «name (2).ext» (`ProtocolWriter::storeAttachments()`, review of #211). Before, the second
  overwrote the first, also for two same-named files dropped in the form. A file uploaded in a later save still
  replaces the one stored under its name (R4f).
- A file named `.eml` that is not an e-mail is attached with a note («δεν διαβάστηκε ως email»). In a saved protocol a
  `.eml` is only attached, as before.
- The drop box says «Ένα email αποθηκευμένο ως .eml συμπληρώνει και τη φόρμα.» in a new form.

Choices made here (the owner may change them):
- **Only empty fields are filled in.** A dropped e-mail never overwrites what the user typed.
- **The e-mail is stored as the `.eml` the user dropped**, even when *saveEmailAs* would store an inbox e-mail as
  `.html`. The user chose that file.
- **The folder stays optional**, as in the form (the inbox requires one); the FS03/FS04 suggestion under *Φάκελος*
  works from the filled-in subject, sender and file names.
- **No forced receipt:** *alwaysSendReceitForEmails* is the inbox's rule. Here a receipt is sent only after the click.
- Only `.eml` (by extension). Outlook's `.msg` is another format and is attached as a file.

## How it was verified

- PHPUnit `tests/Feature/EmailUploadFormTest.php` (12 tests): filled in as the inbox, the attachments added, saved
  without *Τόπος έκδοσης* with every file; typed fields stay, changed before saving; without the `.eml` the date no
  longer goes with the save; the receipt only on a click; winmail.dat; an attachment that runs code; a non-e-mail
  `.eml`; a saved protocol; the date cannot be set from the browser; two e-mails never mix; same-named attachments both kept (review). Full suite: 863 tests OK.
- Browser (`e2e/tests/email-upload.spec.js`, `EVIDENCE=R1r ./dev.sh e2e`): a chosen `.eml` fills the form, a field is
  changed and the protocol is saved with its four files; a `.eml` **dropped on the window** (a real drop event) fills
  the form, winmail.dat's files are shown instead of it, and the sender button fills the receipt address.

| The form after the drop | Saved |
|---|---|
| ![filled](img/R1r/eml-filled-form.png) | ![saved](img/R1r/eml-saved-protocol.png) |

The e-mails are the invented ones in `tests/fixtures/emails/synthetic`.

## Owner actions

- Try step 141 in [OWNER-TODO.md](../../OWNER-TODO.md) with an e-mail saved from Thunderbird.
- Say if any of the choices above should be different.

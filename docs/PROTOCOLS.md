# Πρωτόκολλα: the form, saving, numbering, access

Last update: 2026-12-22 13:47 (R1zd: the form reads the protocol once per page); 2026-12-22 13:15 (R5zx: the date control on one line everywhere); 2026-12-17 13:45 (R5zo: the banner when the year in use is still last year); 2026-12-17 12:21 (R5zn: a free number above the next one warned in amber; over 999.999 red while typing; the save's re-check tested through the form); 2026-12-15 01:07 (Z50: the automatic numbers stop at 999,999, ProtocolNumbersExhausted); 2026-12-15 01:04 (Z49: Codex review R02/R03, the update worked out again under the lock, a busy numbering lock refuses); 2026-12-12 21:27 (Z46 docs audit); 2026-12-11 19:47 (R1zc: Αρχή έκδοσης above Τόπος έκδοσης and Παραλήπτης; the form's date labels as its other labels, so a date is level with the field beside it); 2026-12-10 04:50 (Z33 review: a receipt from the form keeps another user's note, R10; the refusal shows where a long value differs, R11; the form keeps fingerprints, not a second copy, R12; the receipt-limit warning names the saved form's button, R13); 2026-12-10 04:25 (Z35: `TextInput` drops the bidi controls, P2/P5); 2026-12-10 03:55 (Z33: legacy numbering continues from the highest number, C32; Παρατηρήσεις MEDIUMTEXT everywhere, C38; only the form's own fields reach the writer, C6; receipts on save limited, C17; the save's notice escaped once, C20; notes and links keep updated_at, C34; a save writes only what the user changed, two users on one protocol, C31); 2026-12-09 09:20 (R7h: the list's e-mail dialog in the owner's words; R1zb: a copy offers the original's number under Σχετικοί αριθμοί; R1za: the layout choices under ⚙, the columns choice only where two columns fit; R7f: a .eml dropped on the list offers a new protocol and opens Νέο filled in from it; AR01c: nothing registered into, moved into or out of, or changed in a year locked or detached to ΑΡΙΑΔΝΗ; the number check says so; R7b: the receiver starts as the user's name on a new protocol and a copy; «Αποστολή» of the receipt saves unsaved changes first, after asking; S07: being assigned for διεκπεραίωση only adds, the creator keeps the whole form; R1z: the edit time limit in minutes, hours or days; R7a: the receipt e-mail laid out as the printable receipt, the stamp inside it, the receiver; Z17b, Z17e, stamped by the Z18 audit: the form's files (readers cannot upload, another protocol's file never replaced, uploads in batches): see FILES.md; R1x: the receipt note shows in Παρατηρήσεις at once and survives a save; Z17c: a chosen number at most 999,999; receipts 30 an hour per user; delete follows the button; R1w: a folder only for a new or changed done date, by who can choose it; the button without a folder; R1v: allowEmptyProtocol removed; R1u: the folder question only with attachments; a new protocol needs a subject; R1t: a folder asked for on a new protocol's save, required with «Διεκπεραιώθηκε την»; the suggestion follows Θέμα as typed; R1s: Safari headers; the e-mail note scrolled into view)

A **protocol** (`protocols` row, `App\Models\Protocol`) is one entry of the registry: a number in a numbering year
(`protocolnum`/`etos`, unique together), the protocol date, a folder (`fakelos`), a subject (`thema`), the incoming and
outgoing parts, related numbers, keywords, notes, the users it is assigned to and its attachments. This guide covers the
form at `/home`, how a save goes through `ProtocolWriter`, how numbers are given, who may change which part, dates,
automatic assignments and receipts. The list (`/home/list`), search, trash, checks and the audit log have their own code.

- [For users](#for-users): what users do here.
- [For developers and AI assistants](#for-developers-and-ai-assistants): where the code is, how a save works, the rules
  the code keeps, what to check before changing it.

## For users

- **Νέο πρωτόκολλο** (`/home`): fill the sections, *Αποθήκευση*; the number is given on save (the next free one). Only an
  administrator with *Έλεγχοι καταχώρισης* off types a number; the field then says *✔ Ελεύθερος*, *✖ Δεσμευμένος* or
  that the number is held by an «ΕΛΕΥΘΕΡΟ» placeholder, which the new protocol may replace after a tick. R5zn (owner,
  2026-12-17): a free number above the next one (a copy-paste, a key pressed twice) is still *✔ Ελεύθερος* but with an
  amber ⚠ line (the numbers left empty, where the automatic numbering would go on) and an amber border; it can be
  saved. Also when a saved protocol's number changes. Over 999.999 is red while typing.
- **Open / edit** (`/home/{id}`, or the link `/protocol/125/2026`): parts you may not change are read-only; a time limit
  shows how long you may still change it. *Αντιγραφή ως νέο* (`/home/{id}/1`), *Απόδειξη* (`/receipt/{id}`).
- R5zo (owner, 2026-12-17): **«Ενεργό έτος πρωτοκόλλησης» still a past year** (January, not yet changed): a banner on
  the new protocol's form as it opens (`ProtocolForm::yearBehind()`, `#year-behind`), for every user who registers: red
  when `protocolValidate` is on (the save is refused by `ProtocolWriter`'s year rule), amber when it would be saved in
  that year; administrators get the link to the setting, others «Ενημερώστε τον διαχειριστή». Not on saved protocols,
  not with the setting empty or ahead.
- **Warnings that do not block**: a subject or incoming number + date already registered, a protocol date out of order
  with the numbers around it or after today, a number above the next one (R5zn).
- **Ανάθεση**, *Διεκπεραιώθηκε*, receipt by e-mail, attachments (drop anywhere on the window).
- **Arranging the sections** (R1i): drag by ⠿, fold with ▴ / ▾; *Μία στήλη* / *Δύο στήλες* / *Επαναφορά διάταξης* are
  under ⚙, section *Διάταξη ενοτήτων* (R1za, owner 2026-12-08; `<x-page-preferences :form>`). The columns choice
  (`.form-columns-choice`) is hidden by the same limits as `.form-sections.two-columns` in `app.scss` (a window under
  1200px; `.layout-narrow` `<main>` under 1100px, a container query): change one, change the other. The menu is
  `wire:ignore`; `setColumns()` / `resetLayout()` dispatch `form-columns` and `preferences.js` moves the ✓.
- R1zb (owner, 2026-12-09): a copy offers the original's number (`#[Locked] $copyOfNumber`, `N/YYYY`, set in `mount()`)
  under *Σχετικοί αριθμοί* (`#related-suggestions`, «Πρόταση από το αρχικό πρωτόκολλο»), a click = `addTag('sxetiko', …)`;
  nothing is added unasked. `suggestedRelated()` hides it once the field holds that number in any spelling (a bare
  `N` of the form's year, a leading zero: `Services\Protocols\RelatedNumbers::numbers()`) (`ProtocolFormTest`,
  `protocol-form.spec.js` R1zb).
- R7b (owner, 2026-12-04): a new protocol (and a copy) starts with `in_paraliptis` = the user's `name` when the user
  has `ProtocolAccess::$in` (`ProtocolForm::mount()`), as the inbox and a dropped `.eml` already did
  (`EmailRegistration::defaults()`); a saved protocol keeps its own. «Αποστολή» of the receipt goes through
  `unsaved.js` `sendReceipt()`: no unsaved changes (or a page that does not save) → `sendReceipt()` as before; changes →
  `#unsaved-dialog` in `mode = 'receipt'` (no «Χωρίς αποθήκευση», button «Αποθήκευση και αποστολή») →
  `ProtocolForm::saveAndSendReceipt()`: address checked first (nothing saved when wrong), `persist()` (the save,
  shared with `save()`), then `ProtocolWriter::emailReceipt()` on the fresh protocol; both outcomes in the reload's
  notice; a refused save sends nothing (`ReceiverAndReceiptSendTest`, e2e `receipt-email.spec.js` R7b).
  `ProtocolAccess::hasIncoming()` no longer counts `in_paraliptis` (Codex review on #272): a receiver alone, now filled
  in by itself, must not lock an outgoing-only protocol's head fields in the second edit window.
- **The folder on save** (R1t, R1u, owner 2026-12-02): a new protocol **with attachments** (files or an ΑΔΑ) saved
  without a folder is not saved at once: a warning under *Φάκελος*, next to the suggestion, and *Καταχώριση χωρίς
  φάκελο* to keep it on hold without one. Without attachments it is saved as it is, whatever its subject. A protocol
  with *Διεκπεραιώθηκε την* is never saved without a folder (also on edit and with the *Διεκπεραιώθηκε* button); a
  note says why.
- **A subject, always** (R1u, owner 2026-12-02): a new protocol is never saved without *Θέμα* («the bare minimum»),
  whatever the settings; a number is reserved with the subject «ΕΛΕΥΘΕΡΟ». An empty subject still takes the first new
  file's name (R1c).
- **An e-mail file (`.eml`) in a new protocol** (R1r, owner 2026-12-01): an e-mail saved from any mail program, chosen or
  dropped in *Συνημμένα*, fills the form in as the inbox does and its attachments become new files; the user checks the
  form, changes what they want and saves. Lets an office register e-mails from its own mail program.
  **Dropped on the list** (R7f, owner 2026-12-08), a `.eml` opens a dialog «Νέο πρωτόκολλο από email» (its words the owner's, R7h); on *Νέο
  πρωτόκολλο* the page *Νέο* opens filled in from it exactly as if it had been dropped there.
- The user manual has the details: [registering a protocol](manual/user/register-a-protocol.md) (`manual/user/`).
- What the settings do: [SETTINGS.md](SETTINGS.md); folders and their automatic assignments: [FOLDERS.md](FOLDERS.md).

## For developers and AI assistants

### Where the code is

| Part | File |
|---|---|
| The only write path: `create()`, `update()`, `markDone()`, `assign()`, `delete()`, `removeAttachment()`, `renameAttachment()`, `emailReceipt()` (private `sendReceipt()`), `clean()`, `isPlaceholder()`, `PLACEHOLDER`, `SECTIONS`, `DATES` | `app/Services/Protocols/ProtocolWriter.php` |
| What a save did (`messages`, `warnings`, `attachmentsAdded`, `replacedPlaceholder`) | `app/Services/Protocols/SaveResult.php` |
| Z33 (C31): a field changed meanwhile by someone else too (`current`); the values a form starts from (`ProtocolWriter::formValues()`) | `app/Services/Protocols/ProtocolChanged.php` |
| R1t: the folder on save: `ProtocolWriter::asksForFolder()`, `create(…, askFolder: true)` throws `FolderNotChosen`; `DONE_NEEDS_FOLDER*` messages; the form's `$noFolderWarned`, `save($then, $withoutFolder)` | `app/Services/Protocols/FolderNotChosen.php`, `ProtocolWriter`, `ProtocolForm` |
| All-or-nothing failure of an e-mail registration | `app/Services/Protocols/AttachmentsNotSaved.php` (caller `App\Services\Mail\EmailRegistration`) |
| Numbers: `next()`, `isManual()`, `userMayChooseNumber()`, `create()`, `locked()`, `LOCK` | `app/Services/ProtocolNumbering.php`, exception `app/Services/ProtocolNumberTaken.php` |
| Which parts a user may change, time limit (`for()`, `canSave`, `head`/`in`/`out`/`doneDate`, `number`, `date`, `canAssign`, `canDelete`, `secondsLeft`) | `app/Services/Protocols/ProtocolAccess.php` |
| Roles and gates (`role()`, `isLimited()`, `isAssigned()`, `view`, `update`, `create`, `delete`, `assign`, `complete`) | `app/Policies/ProtocolPolicy.php` |
| The form (Livewire): `mount()`, `save()`, `assignOnly()`, `markDone()`, `sendReceipt()`, `deleteProtocol()`, tags, sections | `app/Livewire/ProtocolForm.php`, `resources/views/livewire/protocol-form.blade.php` |
| An e-mail file filling in a new form (R1r): `is()`, `read()` (the inbox's `EmailRegistration::defaults()`, its attachments as Livewire temporary uploads); the form's `fillFromEmail()`, `useEmailReplyTo()` | `app/Services/Mail/EmailUpload.php`, `ProtocolForm` |
| R7f: an e-mail dropped on the list: the dialog and upload (`allowed()`, `updatedEmail()`, `key()`, `take()`, `stored()`, `discard()`, `safeName()`); the hand-over in `ProtocolFormController::create()`; the form's `$listEmailFile`, `takeListEmail()` | `app/Livewire/ListEmailDrop.php`, `resources/views/livewire/list-email-drop.blade.php`, `ProtocolForm` |
| Pages and links | `app/Http/Controllers/ProtocolFormController.php` (`create`, `show`, `link`), `ProtocolController::gotonum()`, `PrintController::receipt()` |
| Assignments (table `protocol_assignments`, `d` = διεκπεραίωση, `e` = ενημέρωση): `parse()`, `replace()`, `asText()` | `app/Support/Assignments.php` |
| Assignment e-mail, noted in Παρατηρήσεις | `app/Services/Protocols/AssignmentMail.php` |
| A folder's automatic assignments: `for()`, `merge()`, `describe()` | `app/Support/FolderRules.php` |
| Dates out of order (form warning, list ⚠, checks): `check()`, `flags()`, `message()` | `app/Services/DateOrder.php` |
| Dates: cast (CarbonImmutable), typed input (`expand()`, `shift()`, `FORMAT` = `d/m/Y`) | `app/Casts/DateOnly.php`, `app/Support/DateInput.php` |
| Same subject / same incoming number notices | `app/Support/SimilarProtocols.php` |
| Related numbers (`RelatedNumbers::linkOnSave()`; the form's pills `App\Support\RelatedNumbers::resolve()`) | see [RELATED-NUMBERS.md](RELATED-NUMBERS.md) |
| Model: `DATE_COLUMNS`, `dateOf()`, `LONG_TEXT_MAX`, virtual `diekperaiosi`, scopes `assignedTo`, `assignedFor`, `ownOrAssigned` | `app/Models/Protocol.php` |
| Section layout per user (`FORM_SECTIONS`, `FORM_ZONES`, `formLayout()`) | `app/Support/UserPreferences.php` |

Routes (`routes/web.php`, all behind `auth`): `GET /home` (new; `?num=N` prefills a number for whoever may choose it),
`GET /home/{protocol}/{copyAsNew?}` (edit/view, `/1` = copy as new), `GET /protocol/{num}/{year?}` (direct link, R3h),
`GET /goto/{etos}/{protocolnum}/{step?}` (previous/next, `?find=1` opens that number), `GET /receipt/{protocol}`
(printable receipt). There is no POST route for a protocol: saving is a Livewire action.

### How it works

A save from the form (`ProtocolForm::save()`):

1. The form builds the input: `$form` fields (only those of `ProtocolForm::FIELDS`: `$form` is the browser's to change,
   and a key it added, e.g. `email_date`, used to win over the component's own; Z33, C6), assignments as `["d14", "e10"]` from `$handle`/`$inform`,
   `replace_placeholder`, and `protocolnum_proposed => ''` (any number typed in the new form is the user's choice). An
   empty subject takes the first new file's name (`SubjectFromFile::guess()`). New files and their ΑΔΑ become rows
   `['file' => …, 'ada' => …]`.
2. `ProtocolWriter::create()` / `update()`: `ProtocolAccess::for($user, $protocol)`. Refused (reader, or the policy's
   `update` denies) → `AuthorizationException` (the form shows a toast).
3. `clean()`: every text through `TextInput` (single-line, multi-line, lists; it drops controls, zero-width spaces, the
   BOM and, since Z35 (P2/P5), the bidi controls and marks of `TextInput::INVISIBLE`), dates through `DateInput::expand()` to
   `dd/mm/yyyy` (or the marker `INVALID`), assignments through `Assignments::parse()`.
4. `pick()`: for each part of `SECTIONS` the user may not change, the **stored** value replaces what was posted.
   Assignments and `diekp_eos` only from administrators/assigners (`canAssign`); the protocol date only with
   `$access->date` (else today for a new one, the stored one on edit); number and year only with `$access->number`.
5. `validate()`: dates, lengths (255 / `Protocol::LONG_TEXT_MAX`), folder path (no `..`, not `backups`), e-mail,
   uploads (`SafeFile::refuse()`), new assignees exist; with `protocolValidate` on also the year (current only, new
   protocols), the subject and the fields that need each other. All errors at once, as `ValidationException` keyed by
   field; the form puts them in its error bag and dispatches `form-refused`.
6. `FolderRules::merge()` adds the folder's automatic assignments (new protocol, or moved into another folder) (R1d).
7. Numbering, under the MySQL lock `ProtocolNumbering::LOCK` (`GET_LOCK`, 15 s) and a transaction:
   - no chosen number: `ProtocolNumbering::create()` takes `next($etos)` and inserts; a unique-key clash is retried
     with the next number (5 attempts) (B08);
   - chosen number (`locked()`): free → insert; held by an «ΕΛΕΥΘΕΡΟ» placeholder without attachments and confirmed →
     that row becomes the new protocol (same id, number, year); otherwise a `protocolnum` error;
   - update: `locked()` locks the protocol row and reads it again (Z49, Codex review R02): when it changed since the
     merge of step 1 (another save committed in between), everything is worked out again against it
     (`prepareUpdate()`: access, merge, checks, assignments), so a concurrent assignment is not removed and the same
     field changed by both is refused (`ProtocolChanged`); then it checks that no other protocol has the number and saves.
   `ProtocolNumberTaken` and `UniqueConstraintViolationException` become the message «… υπάρχει ήδη …».
   Z50 (Codex review R04; owner, question 22: six digits is the rule): an automatic number past `MAX_NUMBER` (999,999),
   first try, retry or a restore from the trash with a new number (`nextWithin()`), throws `ProtocolNumbersExhausted`:
   a `protocolnum` error «Οι αριθμοί πρωτοκόλλου του <έτος> εξαντλήθηκαν…», nothing written, the trash item left as it was;
   numbers are never wrapped or reused.
   Z49 (Codex review R03): a lock not free within 15 s (`GET_LOCK` 0) or an error (NULL) throws
   `ProtocolNumberingBusy` before any work: a `protocolnum` error «Η αποθήκευση άργησε…», nothing saved, the form kept
   (the trash's restore says it in a toast, a year's lock as its problem). It used to go ahead without the lock.
8. The model saves; setting `$protocol->diekperaiosi` (text form) makes the `saved` event call
   `Assignments::replace()`, which locks the protocol row and adds/removes `protocol_assignments` rows.
   `Protocol`, `ProtocolAssignment` and `Attachment` use the `Audited` trait: each created/updated/deleted is written
   to the audit log ([AUDIT-LOG.md](AUDIT-LOG.md)).
9. After the row is saved, each further step runs in `afterCommit()`: a failure is reported and becomes a **warning** on
   the saved protocol, never a second registration. `update()` moves files if the folder changed (`moveFiles()`);
   `afterSave()` stores attachments (in `arxeio/<folder>/`, named `<num>-<Ymd>_` + the file's name, `FileNames::fit()`; retention from the folder unless
   `allowUserChangeKeepSelect`), links related numbers (`saveCycleSxetiko`), and with `sendEmailOnDiekperaiosiChange`
   e-mails **only the assignees this save added** (`AssignmentMail::send()`). `create()` then sends the receipt to
   `reply_to_email` if given (`sendReceipt()`, noted in Παρατηρήσεις; the e-mail is `ReceiptMail`, see below). R5zl: with
   `receiptRetry` on and the mail server not answering, it is sent later by the scheduler, and the note is written then
   (`SaveResult::$receiptLater`); «Αποστολή» to an address that already got one, or may have, from the scheduler asks first
   (`$receiptAgain`). Every receipt goes through `ReceiptRetries` (`alone()`, `claim()`): add no path around it
   ([INBOX.md](INBOX.md), «Receipts sent later»).
10. The form flashes the headline plus `messages`/`warnings` (each escaped there, `'html' => true`: the layout shows such a
    notice as it is; Z33, C20: escaped twice it showed «Φ.1 &amp; 2»; `ModernLayoutTest`) and redirects to `/home/{id}` (or to `$then`, only a path
    of this site: `ProtocolForm::sameSite()`).

Other actions: `assign()` (button *Ανάθεση*, gate `assign`) replaces the assignments and deadline, clears `diekp_date`,
and always e-mails the users it adds. `markDone()` (gate `complete` **and** `ProtocolAccess::doneDate`) sets
`diekp_date` and appends «… διεκπεραιώθηκε από …» to Παρατηρήσεις. `delete()` (gate `delete`, administrators) moves the
protocol to the trash (`ProtocolTrash`); its number is free again. `emailReceipt()`: not readers, gate `view`.

The e-mail inbox registers through `create(..., allOrNothing: true)`: if a file cannot be stored, the protocol, its rows
and files are removed again and `AttachmentsNotSaved` is thrown, so the e-mail can be registered again (R5c).

### The rules the code keeps (tests check them)
- **Years detached to ΑΡΙΑΔΝΗ** (AR01c, [ARCHIVE.md](ARCHIVE.md); `DetachedYearsGuardTest`): `validate()` refuses a
  save into, out of or inside a frozen year for every role, with «Έλεγχοι καταχώρισης» on or off (outside their block;
  the stored year read again); every other public writer method refuses first; the form's number check answers
  «Το έτος … είναι στο αρχείο ΑΡΙΑΔΝΗ», never «Ελεύθερος»; the numbering counts the hidden rows (the unique index does).
- **The receipt e-mail** (R7a, owner 2026-12-03; `ReceiptMailTest`, e2e `receipt-email.spec.js`):
  `App\Services\Protocols\ReceiptMail::build()` renders `emails/receipt.blade.php` for both receipts (a protocol's;
  an inbox e-mail's with `$emaildate`), laid out as `/receipt` (`receipt.blade.php`): keep the two in step, except that the printed receipt never gets the stamp or the receiver (owner, 2026-12-03: name, signature and the official stamp by hand). Mail-safe
  HTML only (tables, inline styles). *Ο/Η παραλαβών/ούσα* shows `in_paraliptis`. The stamp is `StampTemplate::current()`
  drawn at 300 dpi with `valuesFor()` and sent as an inline part `stamp.png` (`OutgoingMail::sendHtml(..., $inline)`,
  HTML `cid:stamp.png`; never `data:`, mail programs block it), only when `ReceiptMail::stampIsSetUp()` (a saved
  `stampTemplate` or `putStamp` on); otherwise the empty box. A stamp that fails to draw is reported and left out.
- Z17c (second security review): a chosen number is at most `ProtocolNumbering::MAX_NUMBER` (999,999; Z50, owner's answer
  to question 22: the automatic ones too, `nextWithin()`); «Αποστολή
  απόδειξης» at most `RECEIPTS_PER_HOUR` (30) an hour per user (`RateLimiter`, key `receipt:<id>`); Z33 (C17): the
  receipt sent with a save (`create()` → `receiptOnSave()`: the form's `reply_to_email`, the inbox's «Καταχώριση και
  απόδειξη») at most `RECEIPTS_ON_SAVE_PER_HOUR` (120, key `receipt-save:<id>`; higher because the inbox may require a
  receipt for every e-mail), over it the protocol is saved and the warning `RECEIPT_ON_SAVE_LIMITED` says to send it
  later with what the saved protocol shows, «Απόδειξη παραλαβής με email» → «Αποστολή» (review R13: every «…» it names
  is on the saved form, `test_the_receipt_limit_warning_names_what_the_saved_protocol_shows`); `deleteProtocol`
  checks `ProtocolAccess::$canDelete` (number unlocked) as the button does (`AccessAndLimitsTest`).
- R1x (owner, 2026-12-03): a receipt sent from a saved protocol (`ProtocolForm::sendReceipt()`) appends the same note
  `ProtocolWriter::sendReceipt()` stored («d/m/Y H:i:s απόδειξη παραλαβής σε <address>») to the form's
  `paratiriseis` (after any unsaved text), and dispatches `saved-note` so `resources/modern/unsaved.js` adds it to its
  saved values (no red dot, no question). Before, the field kept its old text and a later save wrote it back over the
  note (`ProtocolFormTest::test_the_receipt_note_shows_in_the_form_and_survives_a_save`, e2e R1x).
- **The folder on save** (R1t, owner 2026-12-02; `tests/Feature/FolderOnSaveTest.php`, e2e `folder-on-save.spec.js`):
  `validate()` refuses a new protocol with an empty subject (`SUBJECT_REQUIRED`, whatever `protocolValidate` /
  R1u; the setting `allowEmptyProtocol` was removed, R1v) and a `diekp_date` set or changed in this save with an empty folder, by a user with `head`
  (`doneNeedsFolder()`; R1w, owner's question 7 b–c: a stored date saved again unchanged passes, and so does a user who
  cannot choose the folder), errors at `fakelos` (`DONE_NEEDS_FOLDER`) and `diekp_date`; `markDone()` (the button) records
  the date also without a folder (R1w). Only the
  form passes `askFolder`: after every other check passed, a new protocol for which `asksForFolder()` is true (no
  folder, no done date, and attachments: a file, an e-mail's content or an ΑΔΑ; R1u, the subject no longer counts) throws
  `FolderNotChosen` and nothing is saved; the form shows `#notice-no-folder` (marked `data-refused`, brought into view
  by `showFormError()`) with *Καταχώριση χωρίς φάκελο* = `save(null, true)`. With other errors the warning shows with
  them. The warning opens a collapsed *Γενικά*; its button waits for an upload in progress, and the leave dialog's
  destination (`save($then)`) is kept for the answer (`$thenAfterFolder`; Codex review on #222). Other callers (the inbox, which refuses no folder itself, R5s) are not asked. In a new protocol Θέμα is
  `wire:model.live.debounce.600ms` (`x-form.text live="typing"`), so the suggestion follows it as typed.
- An e-mail file (`.eml`, by its extension) added to a **new** protocol (also a copy as new) fills in only the fields
  that are empty and that the user may change (`EmailUpload::FIELDS`: Θέμα, Παρατηρήσεις «παρελήφθη με email», and the
  incoming fields as the inbox fills them); nothing is saved until *Αποθήκευση*. The `.eml` stays as a new file, and
  each attachment of it becomes one (winmail.dat's files instead of it), refused like any upload when it runs code. The
  e-mail's date (`emailDate`, locked) goes with the save as `email_date` only while the `.eml` is still among the new
  files: Τόπος έκδοσης is then not asked for and the receipt says when the e-mail was sent, as in the inbox. The
  receipt address is never filled in by itself (a receipt is sent on save): a button offers the sender. In a saved
  protocol a `.eml` is only attached. One e-mail fills the form (`emailSource`): another `.eml` while it is among the
  new files is only attached, so two e-mails' date and receipt address never mix; removing it drops its date and
  address (the fields stay). A file named `.eml` that is not an e-mail is attached with a note
  (`tests/Feature/EmailUploadFormTest.php`; e2e `email-upload.spec.js`). The page then scrolls to the note
  (`form-email-filled` → `resources/modern/app.js`, R1s).
- **A `.eml` dropped on the list** (R7f): `ListEmailDrop` (on `/home/list`, only for users who may create a protocol,
  `ProtocolPolicy::create`; its `_startUpload()` and `updatedEmail()` refuse anyone else) catches a drop of files from
  outside the page (the form's detection, R1e) and asks in a dialog; only one file that is a `.eml` is offered, other
  drops are explained there (never opened by the browser). On *Νέο πρωτόκολλο* it is uploaded like any file, refused
  in the dialog as on *Νέο* (`SafeFile`, R1y), and the temporary file's name is kept **for that user in the cache**
  (`ListEmailDrop::key()`, a day, as long as Livewire keeps the file; a later drop not taken yet replaces it and removes
  its file). Not in the session (review of R7f): every request writes the session back whole when it ends, so the list's
  refresh running at the same moment could lose the name. `/home` takes it **once** (`ListEmailDrop::take()`, an atomic
  `Cache::pull`, a name with no folders only, in `ProtocolFormController::create()`); a copy or a protocol's own page
  leave it. While it goes up the dialog cannot be closed and ignores further drops (the first upload would open *Νέο*
  anyway); a file dropped on the open dialog only replaces its content (Bootstrap sends no event for `show()` on a shown
  dialog); a drag that began on the page whose element the list's refresh removed no longer blocks drops. The form keeps it locked (`$listEmailFile`: not named `listEmail`, or Livewire would copy mount()'s parameter
  into it unchecked) and **asks for it right after the page opens** (`takeListEmail()`, from an `x-init`): the same
  `updatedPicked()` as a drop here, so the fields, files, refusals and note are the same and the filled-in fields count as
  unsaved changes (`unsaved.js` noted the empty form first; filling them in `mount()` would have made them the saved
  state, with no question on leaving). A temporary file gone meanwhile (Livewire removes them after a day) is said in
  the note. In tests Livewire's temporary-file constructor touches its path, so `ListEmailDrop::stored()` looks for the
  file before making one (`tests/Feature/ListEmailDropTest.php`; e2e `list-email-drop.spec.js`).
- The sections that are a `<fieldset class="card">` with a `<legend>` header stay `display: block` (`app.scss`, R1s): as a
  flex box (Bootstrap's card) Safari draws the legend on the top border. CI runs Chromium only, which never shows it.

- **Two users on one protocol** (Z33, C31; `ProtocolConcurrentEditTest`): the form keeps what it loaded
  (`#[Locked] $loaded` = `ProtocolWriter::fingerprints(formValues())`) and passes it to `update(..., $loaded)`, which
  merges three ways (`merge()`, before `clean()`/`pick()`): a field posted as loaded takes what the protocol holds
  **now**; changed only here → the posted value; changed here and meanwhile elsewhere to something else →
  `ProtocolChanged` (a `ValidationException` per field, «Άλλος χρήστης το άλλαξε… τώρα έχει: «…»», nothing saved) whose
  `current` values the form takes (as fingerprints) into `$loaded`, so «Αποθήκευση» again keeps the user's value. A
  value over 150 characters is shown from a little before where it starts to differ from the user's (R11: notes are
  appended at the end, the beginning is what the user had seen). Assignments: this save's additions and removals
  (posted vs loaded) applied to the ones now, so an «Ανάθεση» made meanwhile stays and its e-mail is not undone. Only
  the fields the user may change are compared (`MERGED` + `SECTIONS` against `ProtocolAccess`). Z49: the merge is done
  again under the numbering lock against the row locked and read again when it changed after the first merge (two
  saves at the same moment; the tests give `update()` a model read before the other save).
  - `$loaded` holds a **fingerprint** per field (xxh128 of the `clean()`ed value; the number trimmed as typed; the
    assignments as `["d14", "e10"]`), not a copy (review R12): the browser sends the snapshot back with every request
    and Livewire refuses one over `livewire.payload.max_size` (1 MB, about 7 bytes per Greek character), so a copy of
    Παρατηρήσεις halved how long the notes could grow before every request of the form failed
    (`test_long_notes_do_not_stop_the_form` measures the request as the browser builds it; Livewire's test requests
    post a form, so its guard never runs in tests).
  - A receipt sent from the form (R1x) moves the starting point of Παρατηρήσεις to what the field showed before the
    user typed plus the note (review R10; `ProtocolForm::sendReceipt()`): nothing typed → the field as it now shows
    (a note someone else added since stays at the save); typed, nobody else → the notes saved now; typed here and
    changed elsewhere → `ProtocolWriter::UNKNOWN_START`, so the save is refused once, as when both typed. Before, it
    moved to the whole stored notes, and the next save wrote the field over another user's «διεκπεραιώθηκε» note. `update()` without `$loaded` (tests'
  `saveProtocol()`, scripts) writes every posted field as before. Known limit: the protocol is read when the request
  starts, not under a row lock, so a change landing in the same few milliseconds can still be overwritten; `markDone()`,
  `assign()` and the notes save without the numbering lock anyway.
- **One write path.** Every protocol save, from the form, the inbox and the tests (`FeatureTestCase::saveProtocol()`),
  goes through `ProtocolWriter`; the form only shows the rules, the writer applies them again.
- **Locked parts keep their stored values whatever is posted** (`test_locked_parts_keep_their_stored_values_whatever_is_posted`);
  a writer's save keeps the assignments and deadline (`test_a_writer_saving_keeps_the_assignments`).
- **Only an administrator with `protocolValidate` off chooses the number** (`ProtocolNumbering::userMayChooseNumber()`;
  `test_writer_cannot_choose_a_number_with_a_crafted_request`, `test_a_number_posted_by_a_writer_is_ignored_whatever_the_old_setting`,
  `test_an_existing_number_chosen_by_an_administrator_is_rejected`). Number and year must be whole numbers as typed
  (`test_number_and_year_must_be_whole_numbers_as_typed`).
- **Numbers never clash**: allocation and insert run under one lock; a clash is retried, a chosen number that is taken
  is an error, not an SQL failure (`ProtocolNumberingTest`: `test_duplicate_from_a_concurrent_insert_is_retried_with_next_number`,
  `test_lock_is_held_during_allocation_and_released_after`, `test_manual_number_taken_at_save_time_raises_specific_exception`).
- **Next number** = max of the year + 1; `firstProtocolNum` on an empty book (`test_next_number_is_max_plus_one_per_year`).
- R5zn (owner, 2026-12-17): **a free number above `next($etos)` is the state `ahead`** of `ProtocolForm::checkNumber()`
  (`['ahead', ['next', 'typed', 'empty']]`, `#number-ahead`, `border-warning` instead of `is-valid`): a warning, never
  quieted by R1g, never a save error. Measured against `ProtocolNumbering::nextMovedBy($etos)`: `next()`, or null
  without numbering per year for a year older than the latest (`next()` reads only the latest year, so such a number
  never moves it; Codex review of #424). A saved protocol's own number and year never warn. Over
  `MAX_NUMBER` is the state `too-large` with `ProtocolWriter::tooLargeMessage()`, the save's own text. A number taken
  by another user after the form showed it free is refused by the save's check under the lock, the form keeps its
  values and the field turns to *✖ Δεσμευμένος* (`ProtocolFormTest`: `test_a_number_above_the_next_one_is_warned`,
  `test_a_saved_protocols_number_changed_above_the_next_one_is_warned`,
  `test_without_numbering_per_year_the_next_number_is_the_books`, `test_without_numbering_per_year_an_older_years_number_is_not_warned`,
  `test_a_number_taken_by_another_user_meanwhile_is_refused_on_save`; e2e `protocol-form.spec.js`, never saving a jump).
- **«ΕΛΕΥΘΕΡΟ»** (`isPlaceholder()`: the subject, ignoring case, `Έ`, spaces and `.!-*`) is replaced only after confirmation
  and never when it has attachments (also trashed ones); a real protocol is never replaced
  (`test_manual_number_held_by_a_placeholder_needs_confirmation_then_replaces_it`, `test_a_real_protocol_or_a_placeholder_with_attachments_is_never_replaced`).
- **`user_id` stays the registrant** whoever saves later (Z03; `SecurityReviewTest::test_the_registrant_stays_whoever_saves`): it
  decides «own entries» and what a limited user sees.
- **`markDone()` follows `ProtocolAccess`** (setting «nobody may edit», the time limit), not only the gate
  (`test_marking_done_follows_the_edit_rules`); gate `complete`: `test_mark_done_requires_assignment_or_role`.
- **Readers never register or save** (`test_reader_can_not_register_through_the_form`, `test_reader_cannot_create_protocols`,
  `test_reader_sees_a_read_only_form`); a reader assigned for διεκπεραίωση may only mark it done
  (`test_reader_assigned_for_handling_marks_it_done`).
- **Writer edits** follow `allowWriterUpdateProtocol` (0 nobody, 1 own entries, 2 all) and
  `allowWriterUpdateProtocolTimeInMinutes` in its unit `allowWriterUpdateProtocolTimeUnit` (λεπτά / ώρες / ημέρες, R1z,
  `EditTimeLimit`; `test_writer_update_follows_allow_writer_update_setting`,
  `test_writer_outside_the_time_limit_can_not_save`, `EditTimeLimitTest`). Exceptions: a protocol without subject is open to every writer
  (`test_protocol_without_subject_is_editable_by_writers`); the user assigned for διεκπεραίωση may save the outgoing part
  and the done date until it is done (`test_writer_assigned_for_diekperaiosi_can_save_even_when_not_the_creator`).
  **The assignment only adds (S07):** what the rules before it leave open stays open, so the writer who registered a
  protocol assigned to them (e.g. by the folder's rule) changes all of it, within the time limit; with
  `allowWriterUpdateProtocol` 2 a handler keeps the head too (`CreatorAlsoHandlerTest`). Before S07 the handler rule ran
  last and locked *Γενικά* and *Εισερχόμενο* even for the creator.
- **«Περιορισμός λίστας»** (`limitProtocolAccessList`, `ProtocolPolicy::isLimited()`): writers and readers see only
  their own and assigned protocols, everywhere: form, copy, receipt, prints, direct link, notices
  (`AccessControlTest`: `test_update_of_hidden_protocol_is_forbidden`, `test_copy_as_new_no_longer_bypasses_the_limit`,
  `test_receipt_respects_the_limit`; `DirectLinkTest::test_missing_forbidden_and_malformed_links_get_the_same_page`).
  Opening a hidden protocol (form, link, receipt) is a 404, never a 403, so its existence is not told.
- **The form cannot be pointed at another protocol**: `protocolId`/`copyOf` are `#[Locked]` and `view` is checked on every
  request (`test_the_form_can_not_be_pointed_at_another_protocol`).
- **Only administrators and assigners assign** (`test_only_admin_and_assigner_can_assign`); unknown users are refused, an
  old assignment to a deleted user does not block a save (`test_unknown_users_can_not_be_assigned`,
  `test_assignment_to_a_deleted_user_does_not_block_saving`); e-mails only to added users
  (`test_assignment_emails_go_only_to_users_added_by_this_save`).
- **Folder rules** apply whoever saves, add a user once, διεκπεραίωση replaces ενημέρωση, skip inactive users, apply again
  only when the folder changes (`FolderRulesTest`).
- **Dates are real dates**: the five `Protocol::DATE_COLUMNS` are `DATE` columns read as `CarbonImmutable` (`DateOnly`);
  a typed date is expanded or refused, never stored wrong (`DateColumnsTest`: `test_impossible_dates_are_refused`,
  `test_cast_conversions`; `test_date_is_completed_or_refused`). `DateInput` and `resources/modern/date-input.js` share
  `tests/fixtures/date-input-cases.json`.
- **Warnings never block**: same subject / incoming number (`test_same_subject_is_a_notice_not_a_question`), date out of
  order or in the future (`test_a_date_out_of_order_or_in_the_future_is_a_warning_that_does_not_block`, `DateOrderTest`).
- **Saved means saved**: a later failure is a warning on the saved protocol
  (`test_failure_after_saving_leads_to_the_saved_protocol_with_a_warning`); a file not stored is reported and not
  recorded (`test_file_that_can_not_be_stored_is_reported_and_not_recorded`).
- **The folder cannot leave the archive** (`test_folder_can_not_lead_out_of_the_archive`) or be `backups`
  (`test_the_backups_folder_is_not_a_protocol_folder`); a protocol with attachments cannot lose its folder.
- **Texts** round-trip verbatim and are shown escaped (`test_special_characters_round_trip_in_every_text_field`,
  `test_special_characters_are_shown_escaped_in_form_list_and_search`); too long is a message, not an SQL error
  (`test_texts_longer_than_their_column_are_refused_with_a_message`). Παρατηρήσεις takes up to 1,000,000 characters
  and is MEDIUMTEXT on every installation (Z33, C38: a fresh one was created with TEXT, 64 KB, and a longer text was
  an SQL error; migration `2026_12_10_000001`; `test_long_notes_are_saved_on_a_fresh_installation_too`).

### Before changing it

- **Labels and order in the form (R1zc).** A date field in the form passes `label-class="form-label small fw-semibold mb-1"`,
  the label of `x-form.text`, so its box is level with the field beside it (the plain `form-label` is larger and further
  from the box). *Εισερχόμενο* reads Αρχή έκδοσης, then Τόπος έκδοσης and Παραλήπτης (owner); the browser test checks both.
- **Change rules in the writer/access/policy, not in the view.** The blade only reflects `ProtocolAccess`; a rule only in the
  form can be bypassed by calling the Livewire action directly (that is how Z03 found `markDone`).
- `ProtocolPolicy::update()` and `ProtocolAccess::for()` encode the same writer rules twice (gate vs. which parts): change
  both together. `ProtocolAccess` uses `created_at` and `updated_at` for the time limit: a protocol created out of time but
  changed within it keeps only some parts open (with incoming and outgoing data: only the outgoing part and done date).
  So a note or link another action adds (the receipt's note, the assignment e-mail's note, a related number written on
  another protocol's save) is saved with `ProtocolWriter::saveNote()`, which leaves `updated_at` as it was (Z33, C34: a
  receipt sent to oneself reopened a protocol past the limit, as often as one liked;
  `EditTimeLimitTest::test_a_receipt_or_a_related_number_link_does_not_reopen_a_locked_protocol`). A new write of that
  kind does the same.
  The handler rule comes last in `ProtocolAccess::for()` and may only **open** parts (`canSave`, `out`, `doneDate`), never
  close what an earlier rule opened (S07).
- **Number allocation** must stay inside `ProtocolNumbering::create()`/`locked()`. A new insert path that skips the lock
  breaks B08; on non-MySQL drivers the lock is skipped (only MySQL is supported). Keep the unique index
  `(protocolnum, etos)`: the retry depends on it.
- Without `yearInUse` (legacy mode), `next()` continues from the **highest number of the latest year**
  (`orderByDesc('etos')->orderByDesc('protocolnum')`), never from the most recently created row (Z33, C32: a gap filled
  by hand, a replaced «ΕΛΕΥΘΕΡΟ» or a restore from the trash is created last with a lower number, and every automatic
  number after it clashed). A retry after a clash moves on from the number that clashed (`max(next(), last + 1)`); a
  save that still finds none says `ProtocolWriter::NO_FREE_NUMBER`, not «αριθμός 0 υπάρχει ήδη»
  (`ProtocolNumberingTest::test_legacy_mode_*`).
- **Never set `user_id` on update.** The audit log records who changed what.
- Assignments: write them through `$protocol->diekperaiosi = …` before `save()` (or `Assignments::replace()`); a direct
  `DB::table()` write skips the audit log and the row lock.
- Dates: compare and format with `dateOf()` / the cast, store `Y-m-d`; `DateOnly::set()` throws on `05/01/2026`. Convert
  typed values with `DateInput::expand()` first.
- `afterCommit()` swallows exceptions on purpose (they are `report()`ed); a step that must undo the save belongs before
  the numbering transaction, or uses the all-or-nothing path.
- Livewire 4: `wire:model.blur` only syncs in the browser; use `.live`/`.change` when the server must react (number
  status, date warning). `ProtocolWriter` is fetched with `app()` in `save()`: injected, Livewire would fill it from the
  browser's arguments.
- `DateOrder` is shared with the list's ⚠ and the checks page ([CHECKS.md](CHECKS.md)); `isPlaceholder()` with
  `SimilarProtocols` and `MissingAttachmentRule`; `FolderRules` with folder merges ([FOLDERS.md](FOLDERS.md)).
- Adding a form field: `ProtocolForm::FIELDS` and `LABELS`, `ProtocolWriter` (`SINGLE_LINE`/`MULTI_LINE`/`DATES`, the right
  part of `SECTIONS`, `SHORT`/`LONG` lengths), the migration, `FeatureTestCase::protocolForm()`.

### Tests

| File | Covers |
|---|---|
| `tests/Feature/ProtocolWriterTest.php` | cleaning, locked parts, time limit, placeholder, files (store, move, fail), assignments and their e-mails, lengths, checks on/off |
| `tests/Feature/EmailUploadFormTest.php` | an e-mail file filling in the new form (R1r) |
| `tests/Feature/ListEmailDropTest.php` | an e-mail file dropped on the list opening Νέο filled in (R7f) |
| `tests/Feature/ProtocolFormTest.php` | the Livewire form: number status, layout and sections, tags, notices, date warning, copy, upload, trash, delete, receipt, readers |
| `tests/Feature/ReceiptMailTest.php` | the receipt e-mail: receiver, inline stamp or empty box (R7a) |
| `tests/Feature/ProtocolNumberingTest.php` | next number, lock, concurrent insert retry, taken manual number, the legacy mode (Z33) |
| `tests/Feature/ProtocolConcurrentEditTest.php` | two users on one protocol: a save writes only what its user changed (Z33, C31); two saves at the same moment (Z49) |
| `tests/Feature/AccessControlTest.php` | the policy, «Περιορισμός λίστας», assign/complete gates, prints and receipts |
| `tests/Feature/AssignmentsTest.php` | `protocol_assignments` kept in step by the form, `assign()`, the legacy text form, list filters |
| `tests/Feature/FolderRulesTest.php` | automatic assignments |
| `tests/Feature/DateColumnsTest.php`, `DateOrderTest.php`, `tests/Unit/UiHelpersTest.php` | dates as dates, out-of-order rule, the typed-date cases |
| `tests/Feature/DirectLinkTest.php` | `/protocol/{num}/{year?}` |
| `tests/Feature/Legacy/ProtocolStoreTest.php` | old-form behaviour kept: numbers, dates, required fields, attachments, readers |
| `tests/Feature/SecurityReviewTest.php` | registrant kept, `markDone()` follows `ProtocolAccess`, `backups` folder |
| `e2e/tests/protocol-form.spec.js`, `auto-assign.spec.js` | the form in the browser (R1b–R1q), automatic assignment (R1d) |

Helpers (`tests/Feature/FeatureTestCase.php`): `saveProtocol($user, $fields, $protocol = null)` saves through
`ProtocolWriter` with `protocolForm()`'s defaults (files as `att1`/`ada1` …); `saveErrors(fn)` returns field ⇒ first
message of a refused save; `assertSaveForbidden(fn)` expects an `AuthorizationException`. In e2e use `fillProtocol` /
`saveProtocol` from `e2e/tests/helpers.js` and pick numbers above the proposed next one.

# Εισερχόμενα (inbox and e-mail)

Last update: 2026-12-23 08:51 (R5zy: the header of the list on the left stays in place); 2026-12-23 02:34 (Z63: Batch 26); 2026-12-23 00:34 (FR03: a listed sender's designated name in *Αρχή έκδοσης*, guide [SENDER-NAMES.md](SENDER-NAMES.md)); 2026-12-22 13:15 (R5zx: the date control on one line everywhere); 2026-12-22 11:59 (HD02: the holiday touch on the list and the pane, and on the list of protocols); 2026-12-22 11:53 (R5zw: the columns' widths dragged and saved per user); 2026-12-22 11:44 (R5zv: the list on the left says more of each e-mail); 2026-12-22 11:29 (R5zu: Περίληψη up to 1,000 characters, long lists of recipients shortened); 2026-12-22 11:22 (R5zt: Σχετικοί αριθμοί in each form, two folds per user, Διατήρηση moved); 2026-12-22 11:13 (R5zs: the form's and the pane's «N από M» at the same height); 2026-12-21 19:32 (R5zq: the pane's bar and subject stay in view, a file's preview below them); 2026-12-21 19:27 (R5zp: after registering, scrolling to the next e-mail moves the pane and closes the docked preview); 2026-12-21 19:42 (R5zr: Κείμενο ⟷ HTML with one switch, saved per user; the folds dropped); 2026-12-16 09:26 (R5zm: a save beaten by another user's says so, in amber, with what was not saved; the stamp button only for stampable files); 2026-12-15 01:20 (Z54: two «Αποστολή ξανά» at once for the same address leave one waiting, no error); 2026-12-12 21:27 (Z46 docs audit); 2026-12-12 18:25 (R5zl: receipts sent later, `ReceiptRetries`); 2026-12-12 16:39 (R5zk: registering without the mail server, `InboxMoves`, off by default); 2026-12-12 11:37 (R5zj: the whole inbox downloaded in the background, `InboxSync`, off by default); 2026-12-12 10:40 (R5zi: a red dot on «Ανανέωση» when newer e-mails arrived); 2026-12-11 22:08 (R5zg: a file open while its e-mail is registered turns to the protocol's copy with the real «Με σφραγίδα»; no link to a blank HTML part); 2026-12-11 19:58 (R5zf: «Με σφραγίδα» greyed out only while an e-mail is still to be done, none once registered or read); 2026-12-11 13:18 (R5ze: the form in the pane carries a sticky tab «N από M ▸», its pair in the pane; a click in the list scrolls the envelope, not the article; `toPane()` focus retried for Firefox); 2026-12-11 09:13 (R3q: a new order under ⚙ shows `#inbox-reordering` from the click until Livewire answers); 2026-12-10 15:30 (Z39: a body whose declared charset cannot read it, UTF-8 Greek labelled windows-1253 or an unknown name, read as UTF-8, else Windows-1253, else ISO-8859-1: no longer unreadable in the list, a 500 in the HTML frame or a failed registration; SUMMARY_VERSION 5); 2026-12-10 05:02 (Z33 review: an e-mail's .txt opens with the charset of its bytes or the one declared, R17; summaries cached before C14's body charsets are not used, SUMMARY_VERSION 4, R18; MailHtml::strip never joins the text around a removed tag into a new one, R15, and works in linear time, R16); 2026-12-10 04:40 (Z35: invisible characters out of names, subjects and senders, P2/P5; no `tmp` disk, P3/P10); 2026-12-10 04:05 (Z33: receipts on registration limited per user, C17; a page of large e-mails read one at a time, the parser keeps no extra copies of an e-mail; attachments stored and served as sent; a body without a charset read as UTF-8, else Windows-1253; an e-mail without Date or From kept as a page too; the stored e-mail named by its time in Greek time; «registered» recorded before the move, the claim's lock 240 s; the HTML frame without link/meta/base hints, `X-DNS-Prefetch-Control: off`); 2026-12-09 22:40 (Z29: a registered e-mail keeps the pane while the page redraws; the debug bar stays out of the e-mail's frame); 2026-12-09 12:11 (R7i: the seconds given to the mail server are the setting `imapTimeout`, no longer `IMAP_TIMEOUT`); 2026-12-09 11:02 (R5zc: an e-mail without text says so, in both copies); 2026-12-09 09:48 (R5zd: the ⚙ choice in the owner's words: «Περιεχόμενο των email», «Κάτω από τη φόρμα», «Δίπλα στη φόρμα, εφόσον υπάρχει χώρος»); 2026-12-08 21:40 (R5zb: the e-mail beside its form, each user's choice under ⚙ «Το email»: a pane on the right that follows the form worked on, green with the protocol's files to print once registered, previews over the pane, decided by the page's real width, Tab order); 2026-12-08 16:20 (R7g: a folder gone before *Καταχώριση* / *Αναγνωσμένο* is the folder message, not logged, no error code; R5za: with an envelope «N από M» and the date only on its strip, the header keeps them for screen readers; R3p: on a wide window the list on the left stays at any narrow-page width, the form laid out by the page's width; R7c: the folder read is the setting `inboxFolder` (any folder of the account, chosen by an administrator, shown to everyone, never created), the folders e-mails move to in `.env`, `config/imapFolders.php` removed; R7a: the receipt is `ReceiptMail` / `emails/receipt`; Z17c: access checked on every request (boot); Z17b: the page's e-mails downloaded by size, too large ones as headers only, an unreadable one cached as such, the header parameters joined in one pass; HD01; R3m; R3l)

**Εισερχόμενα** (top bar → *Εισερχόμενα*, address `/inbox`) reads one folder of the organisation's mailbox over IMAP
(INBOX, or the folder an administrator chose: *Φάκελος εισερχομένων*, R7c) and shows its e-mails, a page at a time, each with a form that registers it as an incoming protocol: the e-mail itself and the
attachments kept ticked are stored with the protocol, the e-mail moves out of the inbox, and a receipt («απόδειξη
παραλαβής») can be sent to the sender. *Αναγνωσμένο* moves an e-mail out without a protocol. A red badge next to
*Εισερχόμενα* counts the e-mails waiting. The list is never refreshed by itself (someone may be filling in a form): a red
dot on *Ανανέωση* says that newer e-mails arrived (R5zi).

- [For users](#for-users): who has it, what the buttons do.
- [For developers and AI assistants](#for-developers-and-ai-assistants): where the code is, how a request flows, the
  rules the code keeps, what to check before changing it.

## For users

**Who:** administrators always; assigners and writers when *Χρήστες με δικαίωμα καταχώρισης email* is empty or names
them; readers never. With *Λογαριασμός εισερχομένων* empty there is no inbox for anyone.

**What:** the e-mails of the last *N* days (setting) in the folder of *Ρυθμίσεις → Λογαριασμός εισερχομένων → Φάκελος
εισερχομένων* (INBOX by default; its name next to the title, for everyone; the same for every user), *N* a page, oldest or newest first (each user's ↑/↓). Each one
has its text or HTML (one switch between them, R5zr), its attachments (open, preview, tick to keep), and the form. *Φάκελος* is
required. *Καταχώριση* registers it; *Καταχώριση και απόδειξη* also sends a receipt (the only button when the
administrator requires a receipt for every e-mail). The look of the e-mails («φάκελος» envelope) is each user's choice
under ⚙ right after *Ανανέωση* (R3l; `components/page-preferences.blade.php`). In the holidays (Christmas 1/12–15/1,
Orthodox Easter −15 days to Easter Monday, summer 1/6–30/8) the envelopes get a small seasonal touch, the list and the e-mail's column a thin line (HD02), which each user
turns off under ⚙ until the next period and an administrator turns off for everyone (HD01).

**The e-mail beside its form** (R5zb): each user chooses under ⚙ → *Περιεχόμενο των email* *Κάτω από τη φόρμα*
(default) or *Δίπλα στη φόρμα, εφόσον υπάρχει χώρος*: the e-mail (sender, files, text, HTML) in a column on the right that stays in
place and shows the e-mail of the form being worked on, as in a mail program; after *Καταχώριση* it turns green with the
protocol's files and *Με σφραγίδα*. Only where the page is wide enough (from 1400px with the list, from 1100px without
it); narrower, the e-mail stays below its form.

Step by step, with pictures: [the user manual](manual/user/register-from-email.md).

## For developers and AI assistants

### Where the code is

| Part | File |
|---|---|
| Page (Livewire): load, pages, order, register, *Αναγνωσμένο*, tags, «register anyway» | `app/Livewire/EmailInbox.php`, `resources/views/livewire/email-inbox.blade.php`, wrapper `resources/views/inbox.blade.php` |
| Browser side: waiting counter, scrolling to a refused field / a done e-mail; R5zb: which e-mail the pane shows (`inboxPage`: `pane`, `working`, `mailShown`), the ✓ mirrored in the pane | `resources/modern/inbox.js`; the badge: `resources/modern/inbox-count.js` (every minute and on tab return) |
| The e-mail beside its form (R5zb): the choice (`UserPreferences::inboxMailBeside()`, key `inboxMail`, under ⚙ `components/page-preferences.blade.php`), the pane, the shared parts, the widths, the preview over the pane | `partials/inbox-pane.blade.php`, `partials/inbox-mail-body.blade.php` (the e-mail itself, below the form and in the pane), `partials/inbox-saved-files.blade.php` (a registered e-mail's files, card and pane), `partials/inbox-attachments.blade.php` (`$pane`); `app.scss` («R5zb» mixins); `resources/modern/preview.js` (`openModal(dock)`) |
| Routes `/inbox`, `/inbox/count`, `/viewEmailAttachment/{uid}/{key}`, `/previewEmailAttachment/{uid}/{key}`, `/viewEmailHtml/{uid}`, old `/viewEmails` (301) | `routes/web.php`, `app/Http/Controllers/InboxController.php` (middleware `auth`, `writer:home/list`, `email`) |
| Who may open it (route middleware, top bar, every Livewire call) | `app/Support/InboxAccess.php`; middleware `App\Http\Middleware\ProtocolEmail` (alias `email`); menu `Navigation` |
| A mailbox folder (interface), the IMAP one, opening it (bound in the container) | `app/Services/Mail/Mailbox.php`, `ImapMailbox.php`, `MailboxConnector.php` |
| A page of e-mails: UIDs, download once, summaries, the shared snapshot | `app/Services/Mail/Inbox.php`, `InboxPage.php`, `InboxMessage.php` |
| Holiday touch on the envelopes (HD01): the periods and Orthodox Easter; on / off per user and the setting; the drawings | `app/Support/Season.php`; `UserPreferences::seasonPeriod()`, `season()`, key `season` → stored `seasonOff`; `resources/modern/app.scss` (`season-*`), `resources/modern/seasons/*.svg` (inlined by `vite.config.js`) |
| The whole inbox downloaded in the background (R5zj, setting `inboxPreload`, off): the run, its waits and state; the command; its state under the settings | `app/Services/Mail/InboxSync.php`; `inbox:sync` (`InboxSyncCommand`, `routes/console.php`); `app/Livewire/InboxSyncStatus.php`; what the administrator is told: `partials/inbox-offline-notice.blade.php` |
| Registered or read without the mail server (R5zk, setting `inboxMoveLater`, off): the claim, what is known of it, the moves | `app/Services/Mail/InboxTicket.php`, `InboxMoves.php`, `InboxMover.php`, `EmailAlreadyRegistered.php`; model `InboxMove`, table `inbox_moves`; run by `inbox:sync` before the download; listed by `InboxSyncStatus` |
| Raw e-mails on disk (`storage/app/mail-cache/<mailbox>/<UIDVALIDITY>/<UID>.eml`) | `app/Services/Mail/MailCache.php` |
| One registration / move per e-mail across users | `app/Services/Mail/InboxClaims.php` |
| The badge's count (one per minute for everybody) | `app/Services/Mail/InboxCount.php` |
| Registering an e-mail as a protocol | `app/Services/Mail/EmailRegistration.php` → `App\Services\Protocols\ProtocolWriter::create()` |
| Which folder is read, where e-mails move, the folders an administrator may choose (R7c) | `app/Services/Mail/MailFolders.php` (`source()` = setting `inboxFolder` or INBOX, `registered()` / `read()` = `config('imap.folders.*')` ← `.env` `IMAP_FOLDER_REGISTERED` / `IMAP_FOLDER_READ`, `choosable()`, `choices()`, `label()`); `MailFolderMissing`; `MailboxConnector::folders()` (IMAP LIST); the setting's field `SettingsPage::loadMailFolders()`, `livewire/partials/setting-field.blade.php` (kind `mailfolder`) |
| Moving between IMAP folders; finding / creating a folder | `app/Support/Imap/MessageMover.php` (`folder()`: as listed, then as written in Greek, then by name) |
| Raw e-mail → parsed message (split Greek encoded words, RFC 2231 continuations joined) | `app/Support/Mail/MailParser.php`, `EncodedWords.php` |
| What is shown / stored of an e-mail: summary, text, HTML, attachments by key | `app/Support/Mail/MailContent.php` |
| winmail.dat (TNEF, Outlook) | `app/Support/Mail/Tnef.php` |
| IMAP header decoding without ext-imap (Greek legacy charsets) | `app/Support/Imap/HeaderDecoder.php` (set in `config/imap.php` → `decoding.decoder.header`) |
| Why the server failed (slow / login / other) | `app/Support/Mail/MailboxFailure.php` |
| The stored e-mail file in the list (`email_YYYYMMDD_HHMMSS.eml` or `.html`, label, order) | `app/Support/EmailFile.php` |
| Receipt and all outgoing mail | `ProtocolWriter::sendReceipt()` (`ReceiptMail`, view `emails/receipt`, R7a), `app/Services/OutgoingMail.php`; assignment notices `App\Services\Protocols\AssignmentMail` (mailer `intra-mail`) |
| Stored copy as a page (`saveEmailAs` empty) | `resources/views/viewEmail.blade.php` |
| Local real-data copy: test mailbox and SMTP redirect (L03) | `config/imap.php` account `test` (`TEST_IMAP_*`), `app/Support/Mail/TestMailRedirect.php` |
| IMAP account | `config/imap.php` ← `IMAP_HOST`, `IMAP_PORT`, `IMAP_ENCRYPTION` (`tls` on a port other than 993 = STARTTLS), `IMAP_VALIDATE_CERT`, `IMAP_USERNAME`, `IMAP_PASSWORD`, `IMAP_DEFAULT_ACCOUNT`, `IMAP_PROTOCOL`; `imap.deferred_inbox` |
| Seconds the server is given (R7i) | the setting `imapTimeout` (*Ρυθμίσεις → Εισερχόμενα*: 30 / 60 / 120, default 60; was `IMAP_TIMEOUT` of `.env`): `MailboxFailure::timeout()`, set on the client by `MailboxConnector` before every connect, for every account |
| Dev mock mailbox | `docker/dev/make-emails.php` (synthetic `.eml` → `tests/fixtures/emails/synthetic`, preload `docker/dev/mail-preload`), GreenMail service `imap` in `docker-compose.dev.yml` (`protocol@school.test` / `secret`, port 3143; R7c: also the subfolder `INBOX.Σχολεία` with one e-mail), `./dev.sh mail` |

Settings read (see [SETTINGS.md](SETTINGS.md)): `defaultImapEmail` (the account; empty = no inbox), `inboxFolder` (R7c: the folder; empty = INBOX), `allowedEmailUsers`,
`daysToCheckEmailBack` (`InboxCount::since()`), `emailNumFetch` (per page, at least 1), `emailFetchOrderDesc` (starting
order; `UserPreferences::inboxNewestFirst()`; each user changes it under ⚙ «Σειρά των e-mail», R3m), `inboxEnvelope` (default look; `UserPreferences::envelope()`), `inboxSeasonal` (HD01: holiday touch; never stored = on),
`saveEmailAs` (`eml` or empty = `.html`), `emailFileFirst` (`EmailFile::firstSetting()`, the list only),
`alwaysSendReceitForEmails`, `inboxPreload` (R5zj), `inboxMoveLater` (R5zk), `receiptRetry` (R5zl; all three never stored = off), also
`allowUserChangeKeepSelect` and `yearInUse`.

### How it works

**Opening the page** (deferred, R5m/R5n):
1. `GET /inbox` → `InboxController::show()` draws `inbox.blade.php` without the mail server. `EmailInbox::mount()`
   sets `connecting` and calls `showSnapshot()`: `Inbox::snapshot()` (the UID list of the last successful check by any
   user, cache key per account + folder, 7 days) and `Inbox::cachedPage()` read only the cache; e-mails done since
   (`InboxClaims::done()`) show as done. No snapshot: only the waiting banner with a seconds counter.
2. The browser calls `connect()` (`wire:init`) → `load()` → `MailboxConnector::open()` (webklex client, `connect()`,
   `ImapMailbox`, which looks the folder up and throws `MailFolderMissing` if it is not there: R7c, it is never
   created; the page then says so, `failureKind` `folder`, no e-mails, no error code, not logged).
3. `Inbox::page()`: `uidValidity()` (EXAMINE), `uidsSince(InboxCount::since())` (one UID SEARCH SINCE), the page's
   slice by arrival (UID), then `load()` under a per-mailbox cache lock (`MailCache::lockName()`, wait 60 s): only the
   UIDs not in `MailCache` are fetched by `fetchRaw()` (header + body; this marks them seen on the server); since Z17b a
   generator: `RFC822.SIZE` first, then groups of at most `ImapMailbox::CHUNK_BYTES` (25 MB), each stored before the next
   is downloaded; one over `TOO_LARGE` (48 MB) is not downloaded: `ImapMailbox::tooLarge()` keeps its headers, a
   `X-Protocol-Too-Large` header and a note, and `EmailInbox` refuses to register it; then
   `MailCache::keepOnly()` drops what left the folder and older UIDVALIDITYs. Within the page, e-mails sort by Date.
   `load()` returns nothing: `page()` reads each raw e-mail from `MailCache` only when its summary is not cached, one at
   a time (Z33: it held the page's raw e-mails all together, on every visit, and a page of large e-mails ran the request
   out of memory, a fatal error no catch sees, so on every visit).
4. Summaries: `Inbox::summary()` = `MailContent::summary(MailParser::parse($raw))`, cached 7 days under
   `SUMMARY_VERSION` (bump it when the summary's shape changes, or how it reads an e-mail: 4, Z33 review R18, after
   C14 changed the text of every body without a charset, `test_summaries_cached_before_the_body_charset_fix_are_not_used`;
   5, Z39, so an e-mail with a mislabelled body is no longer kept as unreadable for 7 days).
   Renders read only these. An e-mail that cannot be
   parsed is cached with the subject «(Το e-mail δεν μπορεί να διαβαστεί…)» (Z17b: it was parsed again, and failed, on
   every visit). `MailParser::joinContinuations()` joins RFC 2231 sections in one pass (Z17b: one pass per parameter
   took minutes for thousands of parameters). Z33: `MailParser` joins without copying the e-mail: the header blocks are
   found with `strpos` / anchored regexes, the bodies are never split into lines, and `parse()` writes the joined e-mail
   into a `php://temp` stream in pieces of 256 KB (the line-by-line walk held about 2.7 times the e-mail); a «header
   block» over 1 MB is passed on as it is.
5. After success: `rememberSnapshot()`, `InboxCount::put($total, newest, box)`, events `inbox-count` for the badge and `inbox-newest` for the dot (R5zi), `show()` builds
   each form with `EmailRegistration::defaults()` (a form already typed in keeps its text) and puts
   `session('inbox')` = mailbox + UIDVALIDITY: the attachment / HTML routes serve only messages of that session's
   inbox, from the cache (`InboxController::mail()`).
6. Failure: `report()`, a reference code (`Handler::errorId()`), `MailboxFailure::kind()` (`slow` also when the
   attempt took ≥ 80 % of the timeout); e-mails already shown stay, marked not current (`stale`).

**Done by someone else** (R5m; R5zm, owner, 2026-12-16): `doneByOther()`, `alreadyDone()` and `waiting()` mark the
state `by_whom`, and the card's first line says by whom, from the state's `user` (*Καταχωρίστηκε από τον χρήστη …*,
*από εσάς* for the user's own; `InboxMoves::state()` no longer repeats it as a message). When that happens at this user's
own *Καταχώριση* (`register()`: not done before the click, `by_whom` after it), the state gets `lost` =
`lostEntries()`: the fields they had typed that differ both from what the form offered (`EmailRegistration::defaults()`
for this user: subject, number, date, their own name as Παραλήπτης) and from the saved protocol (case ignored; dates
`d/m/Y`); the protocol's value only for whoever may `view` it (else `null`, and the table has no such column). Such a
card is amber (`.is-saved.is-lost`, card, pane and the list's badge), headed *Η φόρμα σας ΔΕΝ καταχωρίστηκε*. After
«Ανανέωση» it is an ordinary «registered by …» again. The «Με σφραγίδα» button of `inbox-saved-files` shows only when
one of the files `StampedCopy::applies()` (an .eml alone: none).

`refresh()`, `gotoPage()` (clamped to the last page; an emptied page goes back to page 1), `toggleOrder()` (user
preference `inboxOrder`) ask the server again. `config('imap.deferred_inbox')` false: `mount()` loads at once (tests).

**With the background download** (R5zj, `inboxPreload`; off by default, then nothing of this runs):
- `inbox:sync` runs every minute in the scheduler and decides by itself (`InboxSync::state()`, in the cache, named after the
  database) whether it is time. It publishes the folder's whole list first (`Inbox::publish()`), downloads the missing
  e-mails newest first, **one at a time**, with `fetchRaw($uids, peek: true)` (not marked read; `MessageMover::move()` marks
  them when they leave), reads each one's summary, lists again after a long download and runs `keepOnly()`.
- `InboxSync::active()` (on, tried within `ALIVE_MINUTES`, a snapshot there, the folder not gone): `EmailInbox` goes through
  `showDownloaded()` on opening and on every page change, and `InboxCount` answers from the snapshot. **No such path may
  ask the mail server**: what is not downloaded is said (`$missing`). «Ανανέωση» asks it; failed, the page shows what was
  downloaded meanwhile. `$failure` is only for a request that asked the server; the sync's own trouble is `silentSince`.
- An e-mail that left is taken out of the shared snapshot at once (`leftSnapshot()`); one that comes back for a moment
  shows as done (`InboxClaims`).
- A failure is logged once per outage. An e-mail that killed two runs is left out for two hours (`SKIP_MINUTES`). `MailCache` paths are in
  `FullBackups::NOT_COPIED`, **not** `EXCLUDED`: a manifest naming an `EXCLUDED` path is refused, and older backups hold some.
- Reading the text with `BODY.PEEK[TEXT]` has traps (`ImapMailbox::peek()`, `ImapPeekTest`): two items must be asked for,
  and an answer without the text means «left out», never «empty».

**Without waiting for the mail server** (R5zk, `inboxMoveLater`; off by default, then no row is ever written):
- `registerLater()` / `readLater()` replace steps 5–6 below from the move on. `InboxTicket::claim()` runs **inside the
  protocol's transaction** and inserts the row of `inbox_moves`; its unique `message_key` (mailbox, UIDVALIDITY, UID) is what
  refuses a second registration, in any process and with the cache lost: the protocol rolls back whole and no number is
  used. `EmailAlreadyRegistered` is **not** a database exception: `ProtocolNumbering` tries those again. The same content
  under another UID is refused too while the first row is open.
- Statuses: `saving` (protocol saved, its files not yet) → `pending` (`stored()`, after the files and before any e-mail is
  sent) → `moved` or `gone` (someone moved it in the webmail). `check`: nothing is done by itself, an administrator looks;
  `closed`: they did. A `saving` row of 10 minutes was cut off: `check`.
- **A row counts whatever the setting is now**: `doneByOther()`, `waiting()` (also when «Ανανέωση» fails) and the badge read
  it, and `inbox:sync` runs while one is open. `InboxClaims` and the cache only make the answer faster.
- `InboxMover::run()` (before the download, its own time limit): in the account and folder the e-mail was registered from;
  `sent_at` is written before the move, since the answer may be lost; moved only when it is certainly the same e-mail (UID
  under the same UIDVALIDITY, else Message-ID **and** SHA-256, one match). An account that cannot be opened leaves the
  others going; a refusal counts for that e-mail (`refusals`, 5 → `check`); one at which the server stops answering goes
  behind the others (`attempts`, 10 → `check`).
- An e-mail found under another number gets a second, finished row under it before it is moved (`InboxMoves::also()`): a page
  that still shows either number is refused. A run that was killed left in the state which e-mail or account it was at:
  that one goes behind the others.
- A protocol deleted while its e-mail waits gives it back (`released()`). The trash takes the row with it and restoring
  brings it back, unless the e-mail was registered again (`takeWith()`, `putBack()`).
- `legacy:export` warns when rows are open: the old version would offer those e-mails as new.
- Tests: `InboxMoveLaterTest`, `InboxMoveLaterParallelTest` (real processes at once, one killed half-way),
  `e2e/tests/inbox-outage.spec.js` (the mail server really frozen).

**Registering** (`EmailInbox::register($uid, $receipt, $confirmed)`):
1. `allowed()`; `alwaysSendReceitForEmails` = `1` forces `$receipt`; the UID must be on this page and not done
   (also by another user); the raw e-mail must still be in the cache.
2. Fields the user may not set are emptied (`ProtocolAccess`: assignments, Εξερχόμενο, completion date; retention
   follows the folder unless `allowUserChangeKeepSelect`). A receipt needs an address (`reply_to_email`, filled from
   Reply-To, else From).
3. `EmailRegistration::checkFolder()` (folder required, R5s); an empty subject takes the first attachment's name
   (`SubjectFromFile::guess()`); `SimilarProtocols::sameSubject()` / `sameIncoming()` found something → refused once
   with `forms.<uid>.similar`; a second click with `$confirmed` registers it.
4. `claimed()`: `InboxClaims::lock()` (240 s: Z33, longer than any request may run, PHP-FPM 200 s); another holder → «Άλλος χρήστης καταχωρίζει…»; done meanwhile → shown.
5. `EmailRegistration::register()`: parses the raw e-mail; files = the e-mail itself (`.eml` as received, or `.html`
   from `viewEmail`, never stamped, dir `arxeio/emails` without a folder) + each ticked attachment by key (prefix
   `<key>_`); number, year (`yearInUse`) and date (today) given on save; `paratiriseis` «παρελήφθη με email» when empty;
   `email_date` from the Date header and the stored e-mail's name `email_<YmdHis>` both in the application's time zone
   (Z33: the name kept the sender's offset, so the list, `EmailFile::label()`, showed a UTC time;
   `test_stored_email_is_named_by_its_time_in_the_apps_time_zone`) → `ProtocolWriter::create(..., allOrNothing: true)` (validation, numbering,
   folder rules, stamp, then `sendReceipt()` with the `receiptEmail` view; Z33, C17: at most
   `ProtocolWriter::RECEIPTS_ON_SAVE_PER_HOUR` (120) receipts on save an hour per user, over it a warning and no receipt) → audit `email_registered` → move to
   `imapFolders.inProtocol` (a failed move is a warning, the protocol stays). Z33: between the save and the move,
   `register()`'s `$saved` callback records the claim «registered» (`InboxClaims::remember()`): a request killed while
   the server was slow to move the e-mail left a protocol, the e-mail in the inbox and no record, so it could be
   registered again (`test_an_email_is_claimed_as_registered_before_it_is_moved`).
6. The page: `InboxCount::forget()` and a fresh count, `done[$uid]` (number, messages, warnings), `InboxClaims::remember()`
   (7 days, with the user's name), event `inbox-done`. A refused registration dispatches `inbox-register-refused`.

**Αναγνωσμένο** (`markRead()`): the same claim, `move()` to `imapFolders.beenRead`. A registered e-mail whose move
failed may still be moved this way; it is never registered again.

**Outgoing mail:** every send goes through `OutgoingMail::sendHtml()`: a failure is logged and returns `false`
(`lastError`, and since R5zl `lastFailure`: what it means for trying again), never an exception. A sent receipt is appended to *Παρατηρήσεις* («… απόδειξη παραλαβής σε …»); a
failed one is a warning. `ProtocolWriter::emailReceipt()` sends one again from the protocol form.

**Forwarding** (FR08, only while `contactsMode` is `forwarding`): *Καταχώριση και προώθηση…* and *Προώθηση…* in each e-mail, `Concerns\ForwardsEmails`; see [FORWARDING.md](FORWARDING.md).

**Receipts sent later** (R5zl, setting `receiptRetry`, off by default; `App\Services\Mail\ReceiptRetries`, `SendFailure`,
model `ReceiptRetry`, table `receipt_retries`, command `receipts:retry`, list `ReceiptRetriesStatus` under *Ειδοποιήσεις*):
- `SendFailure::of()` reads how far the SMTP conversation went (Symfony's debug log on the exception): `server` (nothing can
  be sent now), `blocked` (refused before any address: the login, the sender), `later` (this address refused for now),
  `refused` (for good), `unsure` (from `DATA` on, anything but a final «no», also a «try later»). **`unsure` is never sent again by itself**: status `check`, a person decides.
- One waiting row per protocol and address (`open_key`). **Whoever sends it, the scheduler or a user's button, claims it
  first** (`take()`, pending → sending); a row left `sending` by a process that ended becomes `check`. Z54 (Codex review
  R08): «Αποστολή ξανά» on two rows for the same protocol and address at the same moment: the second save meets the
  unique `open_key` and is taken as «another one waits» (`retry()` closes its row, as its check before does); a permit
  that no row got is taken back.
- **At most once by itself** (owner, 2026-12-12: «zero chance»). Each row has a permit in the cache, outside the database, used
  up before the server is asked (`usePermit()`); no permit, no sending, but `check`. So a restored backup, a database copied
  to another computer, a cleared cache, two schedulers or a crash cannot send a second one
  (`test_zero_chance_of_a_second_one`). Only a send that certainly did not happen gives the permit back; a person's
  «Αποστολή ξανά» makes a new one. Do not add a path that sends without it. The e-mail's Message-ID is the row's token.
- One at a time for a protocol and address, whoever sends (`alone()`, the database's `GET_LOCK`). Nobody looked at the waiting
  receipts for 15 minutes (`wasAway()`: the server was off, or the whole computer was put back to an older state): `check`.
  `legacy:export` takes the permits away (`forgetPermits()`): the office may send them by hand in the old version.
- The same doubt holds for a user's button (`doubt()`, inside `alreadySent()`): a waiting row without its permit becomes `check`
  before anything is sent, and `claim()` never goes on without one.
- A user who presses «Αποστολή» for an address the application already sent to (a page opened before) is asked first
  (`alreadySent()`).
- `server` or `unsure` ends the run and holds (`holding()`): meanwhile saves write their receipt here without asking the
  server. `brake()` decides after every failure, a user's or the
  scheduler's: `blocked`, a refusal that speaks of the account (`SendFailure::aboutUs()`: x.7.x, limit, spam …) or two refusals
  in a row hold everybody for 1, 3, then 6 hours. A refused address is never tried again; «later» twice more, an hour or two
  apart. Each try counts in the limits, also one that fails.
- Without a running scheduler nothing is promised: the warning as before. One not sent after all is said on the Inbox page to
  who asked for it and to who manages the protocols (`attentionFor()`), and on the protocol.
- The receipt is made when it is sent; the note in *Παρατηρήσεις* is written then. Tests: `ReceiptRetriesTest` (a real SMTP
  conversation, `tests/Support/smtp-server.php`), `e2e/tests/receipt-retry.spec.js` (the mock server frozen).

### The rules the code keeps (tests check them)
- Access: `InboxAccess::allows()` = an account set, and administrator, or `allowedEmailUsers` empty, or the username
  in it (whole names, any case); readers never. The route middleware and `EmailInbox::allowed()` (every Livewire call)
  both check it (`test_only_writers_with_inbox_access`); since Z17c in `boot()`, so a page left open after the
  user lost the inbox is refused at its next request, also a re-render (`AccessAndLimitsTest`).
- An e-mail is downloaded once per UIDVALIDITY; the cache keeps only what is still in the folder, never deletes `.part`
  files or UIDs newer than the list (`test_messages_are_downloaded_once_then_read_from_the_cache`,
  `test_cache_keeps_only_what_is_still_in_the_inbox_and_follows_uidvalidity`,
  `test_expiry_leaves_files_of_concurrent_requests_alone`).
- Nothing is written under `public/` (old `public/tmp/u<id>` copies are deleted on `show()`, the user's own on logout,
  then the empty folder: `App\Support\OldInboxCopies`; Z35 removed the `tmp` disk and nginx refuses `/tmp/`)
  (`test_page_shows_decoded_greek_and_writes_nothing_to_public_tmp`, `test_the_old_public_copies_and_then_their_folder_are_removed`).
- The HTML view: `sandbox allow-same-origin allow-popups allow-popups-to-escape-sandbox; default-src 'none'; img-src
  data: cid:; style-src 'unsafe-inline'; font-src data:` and `nosniff`: no scripts, no remote pictures (tracking)
  (`test_html_preview_is_served_to_inbox_users_only_in_a_sandbox`). Z33: the CSP does not cover DNS prefetching,
  preconnect or a refresh, so the HTML goes through `App\Support\Mail\MailHtml::strip()` (every `<link>`, `<meta>`,
  `<base>`; scripts, frames and objects with their contents; the same helper as the .eml preview) and the response sends
  `X-DNS-Prefetch-Control: off` (`test_html_preview_asks_nothing_from_outside_through_hints`, `MailHtmlTest`).
  Z33 review: what is removed never leaves its neighbours joined into a new tag (`<li<link>nk rel=preconnect>` is
  `<li nk rel=preconnect>`, not a `<link>`: a space takes the removed element's place after anything but `>` or a
  space, R15), and the work is linear in the HTML (each container's closing tag is looked for once, not once per
  opening: 60,000 unclosed `<embed>` took 12 s a view, R16).
- Attachments are stored and served as they were sent, byte for byte: `MailContent` reads a file's bytes
  (`getBinaryContentStream()`), never `getContent()`, which turns text files (`text/plain`, `text/html`; no charset =
  ISO-8859-1) into UTF-8 (Z33: a UTF-8 CSV without a charset was stored as mojibake, a Windows-1253 one changed;
  `test_text_attachments_are_stored_as_they_were_sent`). The same for a winmail.dat before it is opened.
- A .txt opens with the charset of its bytes, since they are no longer UTF-8 by force (Z33 review, R17): UTF-8 when they
  are, else the charset its part declares (`MailContent::attachment()['charset']`, if browsers know it: ISO-8859-7
  writes «Ά» as another byte than Windows-1253), else Windows-1253 (`test_a_text_attachment_opens_with_its_own_charset`;
  the rule is `SafeFile`'s, FILES.md). The stored copy keeps no declared charset: opened from the protocol it is UTF-8
  or Windows-1253, as the preview reads it.
- Attachments are served through `SafeFile::content()` (opened inline only when safe) and previewed through
  `Attachments\Preview::responseFor()`, only for messages of the user's session inbox
  (`test_attachment_is_served_with_its_greek_name_to_inbox_users_only`, `test_attachments_are_previewed_for_inbox_users_only`).
- One e-mail, one protocol, whoever has it on screen (`test_an_email_is_registered_once_whoever_has_it_on_screen`,
  `test_an_email_being_registered_by_another_user_waits`, `test_a_registered_email_whose_move_failed_can_still_be_marked_read`).
- All or nothing: a file that cannot be stored leaves no protocol and the e-mail in the inbox
  (`test_attachment_that_cannot_be_saved_leaves_nothing_behind`, `test_missing_saved_email_is_reported_and_nothing_is_created`).
- Every e-mail needs a folder (`test_every_email_needs_a_folder`); an error about a field the page lacks is said above
  the form (`test_a_refused_registration_says_why_above_the_buttons`).
- Before registering, an attachment of a type that takes the stamp (`Stamp::STAMPABLE`) opens in the preview with
  «Με σφραγίδα» greyed out and the tooltip «Η σφραγίδα θα είναι διαθέσιμη αφού αποδοθεί αριθμός πρωτοκόλλου.» (R5z);
  after registering, the protocol's files have the real switch (R5t) (`test_stamp_is_shown_greyed_out_before_registering`,
  `test_files_are_stamped_only_after_registering`). R5zf: greyed out only while the e-mail is still to be done
  (`! $state`): registered, its own attachments (*Εμφάνιση email*) open as they arrived with no promise; moved to
  *Αναγνωσμένα*, it never gets a number (`test_a_read_email_promises_no_stamp`). R5zg: a file open in the window while
  its e-mail is registered turns to the same file among the new protocol's (`toSaved()` in `preview.js`, on
  `inbox-done`, matched by the attachment's key in the stored name, `data-mail-key`), so the real switch is there at once; a file not kept loses only the promise.
- The copy kept as a page (`saveEmailAs` empty, `viewEmail.blade.php`) reads every header null-safe: an e-mail
  without a Date or a From header, or with a From naming no address (`undisclosed-recipients:;`), is registered too
  (Z33: a server error, and the e-mail could never be registered; `test_email_without_date_or_sender_can_be_stored_as_html_page`).
- A failed move after registering is a warning, not an error (`test_failed_move_after_registering_is_a_warning`).
- R7c: every user reads the folder of `inboxFolder` and sees its name; the badge counts it; registered / read e-mails
  move to the `.env` folders; a folder gone from the server is said, never created or replaced by INBOX; only
  administrators choose it, from the server's folders minus INBOX, the destination folders, `\Noselect`, sent / drafts
  / trash / junk; a changed choice is checked on save, an unchanged one never asks the server (`InboxFolderTest`);
  a Greek folder is found as the server lists it (`MessageMoverFolderTest`).
- Review of R7c: *Καταχώριση* / *Αναγνωσμένο* act only when the mailbox opened is the page's (`id()` and UIDVALIDITY,
  `EmailInbox::otherMailbox()`): after the folder changed, a page's UID may name another e-mail there
  (`test_a_page_left_open_on_the_old_folder_neither_registers_nor_moves`).
- R7g: a folder gone between the list and a click on *Καταχώριση* / *Αναγνωσμένο* shows the folder message as the
  refresh does (`EmailInbox::folderMissing()`), nothing registered or moved, nothing logged; the refresh makes up no
  error code for it (`test_a_folder_gone_before_an_action_is_said_and_not_logged`,
  `test_a_folder_gone_on_refresh_is_not_logged_and_has_no_error_code`).
- Receipt: needs an address; `alwaysSendReceitForEmails` is enforced on the server (`test_receipt_needs_an_address_and_is_sent_to_it`,
  `test_always_receipt_is_enforced_on_the_server`); a mail server that is down never breaks saving (`MailSendingTest`).
- The number and date are given on save, also for users who may choose them in the protocol form
  (`test_users_who_may_choose_number_or_date_register_too`).
- Greek: encoded words split inside a letter, legacy charsets (Windows-1253 / ISO-8859-7), RFC 2231 names, emoji and
  long names are decoded and stored correctly; a text or HTML body without a charset is read as UTF-8 when it is valid
  UTF-8, else as Windows-1253, as the headers are (a body with bytes Windows-1253 lacks stays ISO-8859-1: the converter
  refuses such bytes, and the e-mail would not be readable) (Z33: the parser's default, ISO-8859-1, gave «ÊáëçìÝñá»;
  `MailParser::bodyCharsets()`, `test_bodies_without_a_charset_are_read_as_utf8_or_greek`). A declared charset is
  followed when the parser can read the body in it (`MailParser::readable()`: UTF-8 / US-ASCII always, the others read
  once to see); when it cannot (Z39: UTF-8 Greek labelled `windows-1253`, whose bytes such as 0x9A Windows-1253 lacks,
  made glibc's iconv refuse the whole text and the parser throw `UnsupportedCharsetException`: listed as «δεν μπορεί να
  διαβαστεί», `/viewEmailHtml` a 500, registering failed; an unknown name such as `x-unknown-8bit` gave the bytes
  unconverted), the same rule applies, and ISO-8859-1 when neither fits, so every reader (`MailContent`, the frame,
  the .html copy, the .eml preview) gets UTF-8 and never an exception
  (`test_bodies_whose_bytes_do_not_fit_their_declared_charset_are_read_anyway`,
  `test_bodies_that_fit_their_declared_charset_are_read_as_declared`,
  `test_an_email_whose_bodies_are_mislabelled_is_shown_and_registered`; browser: `94-mislabelled-charset`, mock
  server only). A UTF-8 body with a stray byte stays UTF-8 (one replacement character), never taken for Windows-1253.
  The raw e-mail stays byte for byte (`MailParser` changes only the parsed
  copy) (`ImapHeaderDecoderTest`, `EncodedWordsTest`, `MailParserTest`, `EmailRegistrationTest`).
- winmail.dat: its files (keys `<part>-<n>`) replace it, its text / HTML / subject fill in what the e-mail lacks; an
  unreadable one stays a plain attachment (`TnefTest`, `test_winmail_files_are_shown_and_registered_instead_of_it`,
  `test_read_receipt_and_broken_winmail`).
- Deferred page: drawn without the server, the snapshot shown while connecting, a renumbered mailbox (other
  UIDVALIDITY) drops typed forms, failure kinds (`InboxLoadingTest`).
- The badge: one count for everybody, at most once a minute, one request at a time, recounted after an action
  (`test_the_top_bar_badge_counts_the_inbox_for_everybody`, `test_the_badge_count_is_asked_once_at_a_time`,
  `test_the_badge_after_an_action_is_counted_not_worked_out`).
- The dot on *Ανανέωση* (R5zi): `/inbox/count` also gives `newest` (the highest UID of the whole inbox) and `box` (a mark
  of folder + UIDVALIDITY, since UIDs compare only within it); `inboxPage.newMail()` compares them with the list's own.
  Never by the count: one registered and one arrived leave it the same. No answer from the mail server: the dot stays
  as it was; a successful read of the list clears it (`test_the_page_and_the_minutes_check_tell_the_newest_email`, the
  browser test «R5zi»).
- The list's rows (R5zv, owner 2026-12-22): the number alone, the sender and the time on one line (`.inbox-sidebar-when`
  floats right, the ✓ number under it), the subject on up to two lines with «Fwd: / Re: / ΠΡΘ: / ΑΠ:» as one mark
  (`SubjectMark`, only here), the first attachment's name and «+N», everything in full in `title`; all from the cached
  summaries. The chosen row stays in view in the list (`listFollows()`), below its
  header: `.inbox-sidebar-pager` («Σελίδα 1 από 6») is sticky, the rows pass under it (R5zy). Beside the pane 20rem from 1650px of page
  (1710px of window), where the form keeps its 40rem, 16rem below that.
- The list on the left (R3p): on a window from 992px it stays at any width of the narrow page (16rem at least, the
  e-mail takes the rest, nothing empty on the right); below 992px it is hidden. Beside it, the form's columns follow
  the page's width (`main`, the narrow page's container), not the window's (e2e `inbox.spec.js`, «… however narrow the
  page is set (R3p)»).

**The e-mail beside its form** (R5zb): with `inboxMail` = `beside` the page root has `inbox-beside` and the view
draws, after the forms' column, `<aside class="inbox-reading">` with one `<section id="pane-<uid>">` per e-mail
(`x-show="pane === uid"`). Each e-mail stays drawn below its form too: `app.scss` shows one copy by the page's width
(`@media` for the full page, `@container` on `<main>` for the narrow one; mixins `inbox-beside-fits` / `-list` /
`-list-wide`). `inboxPage.pane` = `working` (the article that had the last focus or click, `x-on:focusin` /
`x-on:pointerdown`, cleared by `x-intersect:leave` when it leaves the screen) else `current` (the article crossing the
middle, `x-intersect`), applied 150 ms later (no flicker while scrolling); `go()`, `toggleMail()`, `toPane()` at once.
Registered or moved to *Αναγνωσμένα* (`inbox-done`, R5y): `done()` makes it `working` and holds it for a second
(`held`), because its form goes at once and its short card is above the screen for a moment, which fires
`x-intersect:leave` before `followDone()` scrolls it back; without the hold an e-mail near the end of its page lost the
pane to the next one (Z29). When the hold ends, a card that is off the screen by then (the user scrolled away meanwhile)
is let go as by `left()`, else the pane would stay on it (Codex review on #341). R5zp: a done e-mail's card is short
and may never leave the screen, so `letGo()` also lets it go when `current` changes (the user scrolled to another
e-mail), and on the user's own scrolling (`wheel`, `touchmove`, the scroll keys: CI of R5zp, the redraw had already
brought the next e-mail to the middle, so `current` did not change), when it is no longer held and the focus is not in
its pane; the docked preview closes with the pane's change.
An e-mail still to be done keeps the pane as before.
**The columns' widths** (R5zw, owner 2026-12-22): `partials/inbox-divider` (`role="separator"`) on each border,
`inbox-panes.js`: pointer drag with only a guide line moving (a page of e-mails is slow to lay out again), ← →, Enter or
double click = original, Esc = give up. Saved as `inboxListWidth` / `inboxMailWidth` in **thousandths of `.inbox-layout`**
(`UserPreferences::RANGES`; null = original), drawn by the server as `--inbox-list` / `--inbox-mail` on `<body>`, which
Livewire never redraws. The least widths (list 12rem to 35%, e-mail 20rem, form 25rem) are `clamp()`s in `app.scss`, so a
smaller window applies them again; `LIMITS` in `inbox-panes.js` must say the same. As the form's column can have any width,
its fields stack by the width of their own row (`clamp()` with `100%` on `.col-md-*`, under 35.5rem), not by the page's; no
CSS container there (R3p: memory). After a change `keepInPlace()` holds the form and a `resize` event moves the docked preview.
The pane's attachments have no ✓ (`$pane`): `data-tick` names the form's checkbox, the server draws `is-off` from
`forms.<uid>.files` and `inbox.js` follows a change at once. A 👁 inside the pane opens the preview modal docked over
the pane (`preview.js`: no backdrop, no fade, no focus trap, the page still scrolls; `--dock-*` from the pane's box,
closed when the pane shows another e-mail or goes). R5zq: the subject is out of the part that scrolls, in
`.inbox-pane-subject` under the bar (two lines at most, `line-clamp`, the whole in `title`), and `placeDock()` starts
the preview below it: whose file it is stays in view. R5ze: the article in the pane shows `.inbox-pane-flag` («N από M ▸»,
`position: sticky` under the top bar, height 0, only with `is-in-pane` in `inbox-beside-fits`), the pane's pair
`.inbox-pane-n` («◂ N από M»); `go()` scrolls the envelope (`.inbox-envelope` / `.inbox-noenvelope`, own
`scroll-margin-top`), not the article, so the strip above the form is not under the top bar; `toPane()` focuses the
pane's body again every 50 ms (up to 1 s) while the focus is still on the button or nowhere (Firefox: the pane is
still hidden or redrawn on the first `$nextTick`). A registered e-mail's files: `$savedFilesOf()` in the view, once per
protocol, for the card (`inbox-beside-off`, a narrow window) and the pane.

### Before changing it
- **Greek charsets.** Always parse through `MailParser::parse()`, never `Message::from()` directly; never decode
  header pieces one by one ("??"). Keep `HeaderDecoder` in `config/imap.php` (ext-imap is not installed). Add a
  synthetic case to `make-emails.php` (and a test) for any new kind of broken header.
- **Memory** (Z33): a request may hold one raw e-mail at a time, up to `ImapMailbox::TOO_LARGE` (48 MB), with
  `memory_limit` 256M. Never collect a page's raw e-mails in an array, never `preg_split` / `explode` a whole e-mail;
  parse through `MailParser::parse()` (a stream) (`FilesAndMailLimitsTest::test_a_page_of_large_e_mails_holds_one_at_a_time`,
  `test_a_large_e_mail_is_parsed_without_copies_of_it_in_memory`).
- **Slow servers.** The organisation's server is often slow in the mornings. Each IMAP step gets the setting `imapTimeout`
  (`MailboxFailure::timeout()`, at most 120 s, R7i); nginx allows 180 s (`fastcgi_read_timeout`, `docker/nginx/conf.d/app.conf`). Keep server calls out of `render()` and
  clicks (they read the cache); keep one search + one fetch per page; keep the page deferred. More round trips or a
  per-message fetch bring the old timeouts back.
- **A missing folder is expected, not an error** (R7c, R7g): every path that opens the mailbox (`load()`, the actions,
  `InboxCount::ask()`) catches `MailFolderMissing` *before* its `\Throwable` catch, shows the folder message
  (`folderMissing()`) and calls no `report()`; a new path that opens the mailbox does the same.
- **Cache keys** include the mailbox and UIDVALIDITY: a UID alone is not an e-mail. Change the summary's shape, or
  how an e-mail is read into it (a charset) → bump `Inbox::SUMMARY_VERSION`.
- **Moving e-mails:** use `MessageMover::move()` (re-selects the source; webklex's `Message::move()` expunged in the
  wrong, read-only folder, B07). Folder paths may use `.` or `/` as delimiter.
- **The folder read is never created** (R7c): `ImapMailbox` uses `MessageMover::folder()`, not `ensureFolder()`. A
  setting naming a folder deleted on the server must show the message, not an empty new folder. Folder paths are kept
  as the server lists them (modified UTF-7): webklex's `getFolderByPath($p, false)` encodes once more, so look them up
  with `true` first (`MessageMover::folder()`); show them with `MailFolders::label()`.
- **Nothing installation-specific in `config/`** (R7c, owner): accounts and folders come from `.env`
  (`EnvTemplateTest` fails on a value the code reads that `.env.example` or the sysops configuration page lacks).
- **Created, not subscribed.** `MessageMover::ensureFolder()` creates `inProtocol` / `beenRead` on first use, without
  an IMAP SUBSCRIBE. On the sch.gr (Πανελλήνιο Σχολικό Δίκτυο) mail server, which most schools use, the folders then
  exist but do not show in webmail or Thunderbird until the user subscribes (owner, 2026-12-01). The manuals say
  so (admin *Inbox and mail*, sysops *Configuration* and *Troubleshooting*); if the app ever subscribes itself, update them.
- **Attachments of any type and size** (20 MB+, no name, TNEF, `application/octet-stream`): never execute or trust the
  type for inline display; sizes are read from streams; names are cleaned when stored (`FileNames`, F08). Z35 (P2/P5,
  penetration test): a stored name keeps no `\p{C}` code point (Flysystem refuses the path, and the all-or-nothing
  registration failed for the whole e-mail on one attachment named with a zero-width space or an LRM), and
  `MailContent::clean()` drops the invisible characters of `TextInput::INVISIBLE` (bidi controls and marks, zero-width
  spaces, BOM) from subjects, senders' names and attachments' names, so a right-to-left override cannot reorder what
  the page, the protocol and the receipt show (`InvisibleCharactersTest`).
- **The HTML view's CSP** is the only thing between a sender's HTML and the application's origin: do not add
  `allow-scripts`, remote `img-src` or `style-src` hosts. What it does not cover (`<link rel=dns-prefetch>`,
  `preconnect`, `<meta http-equiv=refresh>`) is removed by `MailHtml::strip()`: an e-mail's HTML shown anywhere new
  goes through it too. A change there keeps its two tested rules: no removal joins the text around it into a tag, and
  no pattern that searches the rest of the e-mail once per match (an outside sender controls the HTML's size). `allow-same-origin` is there only so the page can size the frame.
- **Private mail in the dev inbox.** `./dev.sh mail` also loads `local-data/emails/*.eml` (the owner's private
  e-mails) into GreenMail. `./dev.sh e2e` reloads with `--no-private`: only invented e-mails, because e2e screenshots
  are committed. Never take screenshots, fixtures or text from the dev inbox outside `./dev.sh e2e`; check images before
  committing.
- **Never connect tests to a real mailbox.** PHPUnit uses `FakeMailbox::install($this->app)`; the real-data copy talks
  to GreenMail, and its outgoing mail goes to Mailpit or through `TestMailRedirect`.
- **Outgoing mail** must stay non-fatal: a protocol is saved before any e-mail is sent (`ProtocolWriter::afterCommit()`).
- **«N από M» and the date once (R5za):** with an envelope they are on its strip (`aria-hidden`), so the header
  keeps them only as `visually-hidden` for screen readers; with «none» (no strip) the header shows them. A new element
  that repeats the strip's data follows the same rule.
- **The holiday touch (HD01)** is a class on the envelope (`season-<name>`), never a different markup: turning it off
  redraws the page from the cache (`envelope-changed`) and keeps what is typed in the forms. A period's id names the
  year it *starts* (`christmas-2026` lasts into January 2027), so «Όχι» holds across the new year and the next period
  comes back by itself. Tests that compare the envelopes' classes either turn `inboxSeasonal` off (`InboxTest`) or fix
  the date (`SeasonalEnvelopesTest`); the ⚙ menu is part of the inbox component, so «season-» appears there too.
  HD02: the list, the pane's bar and `/home/list` have `season-line-<name>` (a background of 3px, so nothing moves) and
  `.season-pic`; not the form's bar (its envelope is around it), and nothing in the inbox with «Καμία».
  New drawings go in `resources/modern/seasons/` (inlined into the stylesheet, no extra download).
- **Layout beside the list (R3p).** `.inbox-aside` / `.inbox-main` (`app.scss`) undo the narrow page's general
  «hide `.d-lg-block` under 992px of content» for the list, and lay the form out by `main`'s width (thresholds = 16rem
  of list + 40rem / 28rem of e-mail). Do not give `.inbox-main` a container of its own: the page has tens of thousands
  of elements and the browser tests ran short of memory with it. A new `col-md-*` / `col-sm-*` in the form follows
  these rules by itself.
- **An e-mail without text says so** (R5zc, owner 2026-12-09): `MailContent::summary()['empty']` (no text, and no HTML
  that shows anything: `MailContent::htmlShowsSomething()`, which says «something» when unsure) makes
  `inbox-mail-body` show `.inbox-no-body` where the text would be, in both copies, and no frame for a blank HTML part
  (and no link to it either, R5zg: the owner, nothing to open). An e-mail that could not be read is never «empty» (its subject says why). A new key in the
  summary, or a change in how `MailContent` / `MailParser` read what it holds (a charset, the text), needs
  `Inbox::SUMMARY_VERSION` raised: the summaries are cached for 7 days.
- **Περίληψη offered** (R5zu, owner 2026-12-22; also for a dropped .eml): `App\Support\Mail\SummaryText::of()`: the text part,
  or an HTML-only e-mail's HTML as text (`html_text` of the summary), at most 1,000 characters with «…». In a forwarded
  message's header block, To / Cc / Bcc with more than two recipients keep the first two and «… και άλλοι N»; From, date and
  subject stay (they show who forwarded it and when). A block needs its separator line, or From + date + To; every item must
  surely be a recipient, otherwise nothing changes. The e-mail shown and its file are never changed.
- **The forms' two folds** (R5zt, owner 2026-12-22): *Επιπλέον πεδία Εισερχόμενων* (Σχετικοί αριθμοί, Παραλήπτης, Τόπος
  έκδοσης) and *Ανάθεση και απόδειξη παραλαβής* (with Διατήρηση, `partials/inbox-keep`) are `<details data-fold="inboxExtra |
  inboxAssign">`, open or closed in every e-mail at once, saved per user (`UserPreferences`, default closed; the click and
  the re-apply after each redraw in `inbox.js`). An error inside opens the fold in that form only (`data-fold-error`) and
  does not change the choice. A closed fold says what is filled in (`foldNote()`); a new field in a fold goes there too.
- **Σχετικοί αριθμοί** (R5zt) are the protocol form's tags (`partials/related-tags`, shared: ids and extra arguments are
  parameters), a bare number is of the year in use; all forms are looked up in one query (`RelatedNumbers::resolveMany()`).
- **Κείμενο ⟷ HTML** (R5zr, owner 2026-12-18): one `.inbox-part` per e-mail in `inbox-mail-body` (both copies), the
  text or the HTML frame, with a phone-style switch (`[data-part-switch]`, a checkbox with `role="switch"`, on = HTML)
  when the e-mail has both. The choice is the user's preference `inboxPart` (`html` default / `text`,
  `UserPreferences::inboxPart()`, the view's `$mailPart`); the server draws it (the other part `display: none`), and
  `inbox.js` `inboxPart()` turns every e-mail of the page at once (`inbox-part` event, the clicked switch kept in
  place) and saves it with `savePreference`. R5c's folds and their `localStorage` keys `inbox.part.*` were dropped
  (owner: «Drop the collapse»); the keys are removed on load.
- **Livewire's block markers must pair up** (R5zb): every `@if` / `@foreach` in the view gets a start and an end
  comment, which the redraw relies on. Never open a wrapper in each branch of an `@if` / `@else` and close it after
  `@endif` (choose its class in one tag instead), never write a character right after `@endforeach` (`@endforeach.`
  loses its end marker), and no `@if` inside a `wire:ignore` element. Unpaired markers break a later redraw half-way in
  the browser («reading 'before'»); `InboxBesideTest::test_livewire_block_markers_pair_up_in_every_state` checks it.
- **The e-mail beside its form (R5zb).** Anything shown of an e-mail goes in `inbox-mail-body` (both copies) or, if
  only for one, under `$where`; no ids in there (the two copies must not clash); an `<iframe>` with the pane drawn uses
  `data-src` + `x-intersect.once` (the hidden copy loads nothing). The ✓ of the files stay in the form only (one
  `wire:model` per file). The pane is after the forms in the page: Tab goes form to form (owner: keyboard users); keep
  `to-pane` the form's last stop. The pane is held by its column: nothing may sit below the columns inside
  `.inbox-page` (it would push the pane up under the top bar; `padding-bottom: 0` there, the room for ↑ in
  `.inbox-main`). The tab on the form and the pane's number are at the same
  height while the form scrolls: both from `--inbox-pane-top` and `--inbox-pane-bar` (R5zs). The widths: change the four thresholds together (`app.scss`), and the e2e test's 1920/1280/960.
  A new form field follows the order rule by itself if it is in reading order in the markup.
- Fields added to the inbox form: add them to `EmailInbox::FIELDS` (else errors go above the form), to the input list
  in `registerChecked()` and to `EmailRegistration::defaults()`.

### Tests
- `tests/Feature/InboxTest.php`: page, cache, HTML / attachment routes, registering, claims, receipts, winmail, badge.
- `tests/Feature/InboxPanesTest.php`, `e2e/tests/inbox-panes.spec.js` (R5zw): the widths saved, checked, drawn, dragged, their limits, the preview.
- `tests/Unit/SubjectMarkTest.php`, `e2e/tests/inbox-list.spec.js` (R5zv, R5zy): the list's rows, widths, contrast, its header in place.
- `tests/Unit/SummaryTextTest.php` (each mail program's headers, and letters that must stay), `tests/Feature/InboxSummaryTest.php`, `e2e/tests/email-summary.spec.js` (R5zu).
- `tests/Feature/InboxFoldsTest.php`, `e2e/tests/inbox-folds.spec.js` (R5zt): the two folds, Σχετικοί αριθμοί, errors in a closed fold.
- `tests/Feature/InboxPartTest.php` (R5zr): Κείμενο ⟷ HTML, the switch, the choice per user, one-part e-mails, the pane.
- `tests/Feature/InboxLoadingTest.php`: the deferred page, snapshot, failure kinds.
- `tests/Feature/InboxFolderTest.php` (R7c): the chosen folder for everyone, its name, the badge, the `.env` folders,
  a missing folder, the setting's list and checks, the migration of `sch` / `gmail`; `tests/Unit/MessageMoverFolderTest.php`,
  `tests/Unit/EnvTemplateTest.php`.
- `tests/Feature/EmailRegistrationTest.php`: `EmailRegistration::register()` (decoding, long values, emoji, all or nothing).
- `tests/Feature/Legacy/MailSendingTest.php`: receipts and assignment mails, mail server down.
- `tests/Feature/InboxEmptyBodyTest.php` (R5zc): which e-mails are «empty», the note in both copies, no blank frame.
- `tests/Feature/InboxBesideTest.php` (R5zb): the choice, the pane's sections, ✓ once, the frames waiting, the green /
  grey pane, access to the files; browser: `e2e/tests/inbox-beside.spec.js` (Chromium and Firefox: widths, the pane
  following the form, the preview over it, registering, Tab order, a done e-mail's hold, Z29).
- `tests/Feature/SeasonalEnvelopesTest.php` (HD01): the periods' first and last days, Orthodox Easter 2024–2031, Greek
  time, the class per look, «Καμία» unchanged, off until the next period (across the new year), the ⚙ switch, the setting.
- `tests/Feature/TestMailboxAccountTest.php`: the `test` account and `TestMailRedirect` (L03).
- `tests/Unit/ImapHeaderDecoderTest.php`, `EncodedWordsTest.php`, `MailParserTest.php`, `TnefTest.php`.
- Helpers: `tests/Support/FakeMailbox.php` (messages by UID, `validity`, `fetches`, `moves`, `refuseMoves`,
  `unreachable`, `failWith`), `tests/Support/TnefBuilder.php`; fixtures `tests/fixtures/emails/synthetic/*.eml`.
- e2e (`./dev.sh e2e`, mock mailbox reloaded `--no-private`): `e2e/tests/inbox.spec.js`, `email-registration.spec.js`,
  `inbox-envelopes.spec.js`, `seasonal-envelopes.spec.js` (HD01: the period of the day it runs, or none),
  `inbox-folder.spec.js` (R7c: choose `INBOX.Σχολεία`, a writer reads it, back to INBOX).

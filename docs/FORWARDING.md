# Contacts, groups and forwarding

Last update: 2026-12-23 22:52 (Z64: where learning from past forwards stands); 2026-12-23 02:17 (FR07: the security review); 2026-12-23 02:06 (FR08: the buttons); 2026-12-23 01:43 (FR04: the outbox); 2026-12-23 01:21 (FR02: contacts and groups)

Optional for the whole application (owner, 2026-12-22): one setting, `contactsMode`, administrators only, **off by default**. The plan is in
[BACKLOG](plan/BACKLOG.md) («Batches 26–28»); what sch.gr accepts is in [FR01](reports/FR01.md). For users: the manual's pages on [contacts](manual/admin/contacts.md) and [forwarding](manual/user/forward-an-email.md). Suggested recipients are not built yet (Batch 27); the owner's offline report on past forwards: [FORWARD-LEARNING.md](FORWARD-LEARNING.md).

## Where the code is

| What | Where |
|---|---|
| On or off | `App\Support\ContactsMode`: `contacts()` before anything of this is shown or done, `forwarding()` before anything is sent |
| Contacts and groups | tables `contacts` (`addresses`, `aliases` JSON lists; `code`, `user_id` optional), `contact_groups`, `contact_group_members`; models `Contact`, `ContactGroup` |
| Checking, saving, deleting one, each in the action history | `App\Services\Contacts\Directory` |
| Many at once (Excel, CSV, Thunderbird's CSV and LDIF) and back out | `App\Services\Contacts\ContactFiles`: `read()` → `plan()` (shown) → `import()` |
| The page | `/contacts`, `App\Livewire\ContactsPage`, `livewire/contacts-page.blade.php`; the file is read in the browser (`resources/modern/senders.js`) |
| The outbox | `App\Services\Forwarding\Outbox`: `add()`, `cancel()`, `retry()`, `seen()`, `before()`; `run()` by `forwards:send` (scheduler, every minute) |
| Its rows | `forwards` (one a click, stays as the record), `forward_batches` (one a message to the server), `forward_recipients` (one an address); the e-mail itself in `storage/app/private/forwards/<token>.eml` until nobody needs it |
| The message | `ForwardMessage`: rebuilt from the original (text, HTML, inline pictures, attachments) with the note and the sender's details above; same Message-ID for every batch |
| Limits, pauses | `ForwardLimits` (settings, and their least and most), `SendingPause` (also keeps the receipts' pause: the same account) |
| The copy in the sent folder | `SentCopies`: after the last batch, looked up by Message-ID before it is put |
| Whom | `Recipients::of($pick)`: groups, contacts, typed addresses and who was left out → each address once, always from the database; `find()`, `offered()` |
| The window | `ForwardBox` (one a page, outside the forms), opened by the event `forward-open`; modes `register`, `only`, `protocol` |
| On «Εισερχόμενα» | `Concerns\ForwardsEmails` of `EmailInbox`: `askForward()` opens it, `registerAndForward()` does both, `forwarded()` marks it read |
| A protocol's e-mail | `ProtocolEmail`: its `.eml`, or made again from the page and the e-mail's own files |
| «Προωθείται σε …» | `ForwardedNote`, on the e-mail's card and the protocol |
| Page and notices | `/forwards` (`ForwardsPage`), `ForwardsStatus` under the setting, `SettingsPage::turnForwardingOff()` |

## The rules the code keeps (tests check them)

- **Off means off.** `Navigation` shows nothing; the route and every Livewire action answer 404 (403 to who is not an administrator, on or off). The
  contacts stay in the database. New code in front of a database without the tables counts as off.
- **An address belongs to one contact**, so that a sender is one of them. Names may repeat. An e-mail goes to the **first** address (`Contact::address()`);
  the others only recognise the contact. `Directory::isAddress()` refuses line breaks and lists.
- **Groups hold contacts, not groups.** Deleting a group keeps its contacts; deleting a contact takes it out of its groups; deleting a user
  leaves the contact.
- **An import takes nothing out.** A line is the contact with one of its addresses, or its code; else a new one. A known contact keeps its name (the line's
  becomes another name) and its kind unless the line says one. A line that cannot be used, or fits two contacts, is left out and named. `import()` makes the
  plan again on what the directory has at that moment, in one transaction.
- **The CSV reads back unchanged.** Cells that a spreadsheet would run as a formula get a `'`, which `read()` takes off.

**The outbox**

- **Nothing goes in without `Outbox::add()`**, which refuses while forwarding is off, to roles that may not, with a wrong address, over the size, and while the
  scheduler does not run (nobody would send it). `ForwardRefused` carries the text for the user.
- **At most once by itself.** A batch is «sending» and its permit (cache, outside the database) used up before the server is asked. No permit, a process that ended, a
  lost answer, nobody here for 15 minutes: «check», for a person. Do not add a path that sends without a permit. Same rules as [the receipts](INBOX.md).
- **Certainly not sent** (silent, limit, login) waits again, and `SendingPause` holds all of them. One address refused: set aside, the rest go; «for now» is tried 3 times.
  The e-mail itself refused: every batch of it stops.
- **Limits count recipients tried** in the last hour and day, not e-mails. The batch that fits goes first, so small ones do not wait.
- **The copy never causes a second sending**: it has its own state (`forwards.copy`), and its failure is only shown.
- **Off with forwards waiting**: the administrator chooses first. Let go, they are still sent; `retry()` refuses.
- The old version never sends them: `LegacyExporter` takes the permits away. The full backups do not copy `forwards/`.

**The buttons (FR08)**

- **The browser's choice is only ids.** `Recipients` and the assignments are worked out again on the server at the click; a user nobody chose as a recipient is not assigned.
- **Registered first, then forwarded.** What the outbox would refuse is checked before the registration. Refused by the form: nothing goes in, and the form's assignments are put back.
  Registered and not forwarded: the card says it. Registered by somebody else meanwhile: not forwarded.
- **The window belongs to one mailbox folder** (`ForwardBox::$from`): a UID means nothing without it.
- **The link to the protocol only to linked users**, in a message of their own (`forward_recipients.linked`).
- **Only the e-mail goes out**, never a file added to the protocol: `attachments.from_email`, set only by `EmailRegistration` and taken away when a file is put over it. Never by its name. *Εξερχόμενο* is never filled.
- A done protocol is not opened again by an assignment from here.

**Against misuse (FR07)**

- **Who**: `Roles::managesProtocols` and `ContactsMode::forwarding()` in `boot()` or in the action itself, and again in `Outbox::check()`. A page left open does nothing after the setting or the role changed.
- **An incoming e-mail is not trusted.** `ForwardMessage` makes a new message: no header of the original goes along (Reply-To, Bcc, receipts, lists), nor who else had got it. «Από, Ημερομηνία, Θέμα» stand
  above its text also when its HTML tries to hide them: `bodyStart()` trusts a `<body>` only after a real head, and the lines' own style wins over its style sheets.
- **The sender writes the Message-ID**, so it only *says* «forwarded before»; whether a second click is the same forward is decided by the e-mail's bytes.
- **Nobody gets it unseen**: `ForwardBox::$seen` is whom the window showed; if a group changed meanwhile, it asks again.
- Names and subjects lose line breaks; an address with anything but an address is refused.
- The e-mails wait outside the web folder (`storage/app/forwards`). Readers of the protocol see groups and numbers, not addresses; those who forward see the addresses on «Προωθήσεις», administrators also in the history.
- Links and files of the e-mail go to the recipients as they came: it is the person who looks first (the manual says so).

Not the same as [*Ονομασίες αποστολέων*](SENDER-NAMES.md) (FR03), which corrects senders' names and works without this. Its senders can be copied here.

## Before changing it

`ContactsTest`, `ForwardFromInboxTest`, `ForwardingSecurityTest` (each role with each choice of the setting), `ForwardOutboxTest` (a real SMTP conversation: `tests/Support/smtp-server.php`), `LivewireAccessTest`, `RouteAccessTest`; browser `e2e/tests/contacts.spec.js`,
`forwards.spec.js`, `forward-from-inbox.spec.js`. A real Thunderbird has not read the LDIF yet: OWNER-TODO, step 307.

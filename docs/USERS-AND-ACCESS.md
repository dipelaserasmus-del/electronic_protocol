# Χρήστες, ρόλοι και πρόσβαση (users and access)

Last update: 2026-12-22 18:39 (S09: `users.last_seen_at`, unused accounts); 2026-12-22 11:35 (R7j: the choices of *Εκτύπωση*); 2026-12-11 09:30 (X04: no link to the whole history in the popover); 2026-12-11 09:13 (R3q: *Επεξεργασία* on a user scrolls the page to the top, where the form opens); 2026-12-11 01:32 (V07: the debug bar removed, `SecurityHeaders` no longer switches it off); 2026-12-11 00:25 (Z43 docs audit: Z37 caught up: readers may not move the stamp or change its opacity, `ProtocolPolicy::mayPlaceStamp()`, in the roles table); 2026-12-10 13:40 (X03: the protocol's history under «Τελευταία αλλαγή», Διαχειριστής and Υπεύθυνος Πρωτοκόλλου; throttle prefix `protocol-history`); 2026-12-10 05:41 (Z36 docs audit: the global middleware and TwoFactorGate in the code table, RememberLimit and SafeBack rows, every throttle prefix); 2026-12-10 05:27 (Z36: «Να με θυμάσαι» days enforced on the server; a refused host name in the log); 2026-12-10 05:20 (review of Z33: every user name counted as the database compares it, with or without an account; a refused try given back only where it was counted); 2026-12-10 04:40 (Z35: the static files' headers in nginx, `/tmp/` refused, P3/P10); 2026-12-10 04:25 (Z35 P7: the server answers only to its own names, `TrustedHosts`, `APP_EXTRA_HOSTS`; P8: «Να με θυμάσαι» 30 days, `AUTH_REMEMBER_DAYS`; P9: `RedirectBackTest` covers the missing file and scans for `back()`; P12: the password typed again, limited, `PasswordReconfirm`; P13: the reset links sent after the answer); 2026-12-10 03:19 (Z33: `TRUSTED_PROXIES` read in `config/trustedproxy.php`; an empty `SESSION_SECURE_COOKIE=` is automatic; the reset pages refuse lists; route ids at most 18 digits, request values checked as strings; `SafeBack` instead of `back()`; signed-in pages no-store, sign-out clears the cache; the notepad's browser copies per user; sign-in counters counted first, under a lock, per account); 2026-12-09 23:50 (Z30 audit: Z29, `SecurityHeaders` and the debug bar); 2026-12-05 13:13 (S08: the fifth role «Υπεύθυνος Πρωτοκόλλου», the administrator's powers over protocols, gaps no longer for assigners; S07: being assigned only adds the outgoing fields; LIC01: the CSP allows no other site, PayPal removed; R1z: the edit time limit has a unit; Z18 audit: the role table for R4s (files in the trash) and A11 / A12 (the checks); Z17b: uploads need a signed-in non-reader, their own throttle; S06: two-step sign-in, TwoFactorGate in the web group; S05: sign-in and passwords without laravel/ui; Z17e: reset requests and failed resets audited; Z17c: related numbers, the inbox in boot, the folders page, the Excel file; Z17a: sign-in counters against password guessing, reset tokens per account, sessions; W02: /about open to all; W01: the sign-in form is the first page; Z06)

Every page except the sign-in pages needs a signed-in, **active** user. What that user may see and do depends on
one of five **roles** (Διαχειριστής, Υπεύθυνος Πρωτοκόλλου, Αναθέτων, Συγγραφέας, Αναγνώστης) and on a few settings, above all
*Περιορισμός λίστας* (`limitProtocolAccessList`): with it on, writers and readers see only the protocols they
registered or that are assigned to them. Printing and the Excel export follow the same rules. Administrators manage
the accounts on *Διαχείριση → Χρήστες* (`/users`); the first administrator registers themselves, and registration
closes after that.

- [For users](#for-users)
- [For developers and AI assistants](#for-developers-and-ai-assistants): where the code is, the roles, how a request
  is guarded, the rules the code keeps.

## For users

- Signing in, a forgotten password, the code from the phone (2FA): [manual/user/sign-in.md](manual/user/sign-in.md).
- Printing the protocol book, the attachments, a receipt, Excel: [manual/user/printing.md](manual/user/printing.md).
- Adding, changing, deactivating users, what each role may do: [manual/admin/users.md](manual/admin/users.md).
- Closing self-registration on an old installation: [BLOCK-REGISTRATION.md](BLOCK-REGISTRATION.md).
- Sign-ins (also failed ones) are recorded in the audit log: [AUDIT-LOG.md](AUDIT-LOG.md).

## For developers and AI assistants

### Where the code is

| Part | File |
|---|---|
| User (`active` is 1 or NULL; `role_id`; audited, password masked) | `app/Models/User.php` |
| Role rows (`roles.role` holds the Greek name; ids 1–4 in seeding order admin, assigner, writer, reader; S08 Υπεύθυνος Πρωτοκόλλου 5 on a fresh installation, the next free id on an older one: always found by name) | `app/Models/Role.php`, `database/seeders/DatabaseSeeder.php`, `database/migrations/2026_12_05_000004_add_protocol_manager_role.php` |
| Role names and the users page's descriptions, `Roles::adminId()`; S08 `Roles::writes()` / `assigns()` / `managesProtocols()` | `app/Support/Roles.php` |
| `users.role_id` defaults to the reader (S00) | `database/migrations/2026_11_12_000001_users_role_default_reader.php` |
| Who may see / change a protocol: `role()`, `isLimited()`, `view`, `update`, `create`, `delete`, `assign`, `complete` | `app/Policies/ProtocolPolicy.php`, registered by `Gate::policy()` in `app/Providers/AppServiceProvider.php` |
| Which parts of the form a user may change (sections, number, date, time limit, delete button) | `app/Services/Protocols/ProtocolAccess.php` (`for()`, `writerMayChangeDate()`) |
| «Own or assigned» query | `Protocol::scopeOwnOrAssigned()` in `app/Models/Protocol.php` |
| Saving, marking done, assigning, deleting (policy checked again on the server) | `app/Services/Protocols/ProtocolWriter.php` (`update()`, `markDone()`, `delete()`) |
| Middleware aliases `admin`, `writer`, `email`, `limitList`, `redirectAfterLogin`; global `RequestId` (Z31, prepended), `SecurityHeaders` (prepended), `TrustedHosts` (Z35, appended); web group `EnsureActiveUser`, `TwoFactorGate`, `TouchUserActivity`, `PurgeTrashDaily`; `redirectUsersTo()` | `bootstrap/app.php`, `app/Http/Middleware/*.php` |
| Routes: public sign-in routes, then one `auth` group; throttles with their own prefix | `routes/web.php` |
| Per-controller guards (`HasMiddleware::middleware()`) | `app/Http/Controllers/*.php` |
| Sign-in, register, forgotten / reset password (Laravel's Auth, RateLimiter and password broker; laravel/ui removed in S05) | `app/Http/Controllers/Auth/*.php`, `resources/views/auth/*`; the sign-in form is the first page (`/` and `/login`, `resources/views/welcome.blade.php`, W01: [BRANDING.md](BRANDING.md)) |
| The counters against guessing (sign-in and 2FA codes): counted first, under a lock, per account (Z33) | `app/Services/Auth/SignInCounters.php` |
| The signed-in user's password typed again for a grave action (the restore, a year's detaching): 5 wrong a minute per action, 20 in 15 minutes per user together, on `SignInCounters` (Z35 P12) | `app/Services/Auth/PasswordReconfirm.php` |
| «Να με θυμάσαι» limited on the server too (Z36): the `remember-limited` user provider, `users.remember_set_at` | `app/Services/Auth/RememberLimit.php`, `app/Services/Auth/RememberLimitedUserProvider.php`, `config/auth.php`, `database/migrations/2026_12_10_000201_users_remember_set_at.php` |
| *Τελευταία κίνηση* and the accounts unused for long (S09): `users.last_seen_at`, written at most every 5 minutes, no audit entry; the page never reads the sessions for it | `app/Support/LastSeen.php`, `app/Http/Middleware/TouchUserActivity.php`, `app/Livewire/UserAdmin.php` |
| «Back» only to a page of this site (Z33), instead of `back()` | `app/Support/SafeBack.php` |
| Two-step sign-in (S06): the rules (setting, who, codes, counters, the 5-day cookie), the gate, the pages, the server command | `app/Services/Auth/TwoFactor.php`, `app/Http/Middleware/TwoFactorGate.php`, `app/Http/Controllers/Auth/TwoFactorController.php`, `resources/views/auth/two-factor/*`, `app/Console/Commands/ResetTwoFactor.php` (`users:reset-2fa`); columns `users.two_factor_*` |
| Reset e-mail (link from `APP_URL`) | `app/Notifications/ResetPasswordNotification.php` |
| Registration open only until an active administrator exists | `app/Support/Registration.php` (`isOpen()`, `close()`, marker `storage/conf/.denyregister`) |
| Users page; account rules | `app/Livewire/UserAdmin.php`, `resources/views/livewire/user-admin.blade.php`; `app/Services/Users/UserAccounts.php` |
| Menus per role, home page per role / choice | `app/Support/Navigation.php` (`for()`, `manage()`, `landing()`), `config/landing-page.php` |
| Inbox access (IMAP account set, `allowedEmailUsers`) | `app/Support/InboxAccess.php` |
| Headers, CSP, Secure cookie over HTTPS | `app/Http/Middleware/SecurityHeaders.php` |
| The proxy in front that is believed (`TRUSTED_PROXIES`, read by Laravel's `TrustProxies` for each request; Z33) | `config/trustedproxy.php` |
| The names the server answers to (Z35 P7): `APP_URL`'s, `APP_EXTRA_HOSTS` (`app.extra_hosts`), `TrustedHosts::ALWAYS`; any other Host 400 | `app/Http/Middleware/TrustedHosts.php`, `config/app.php` |
| Printing: controller, page, range | `app/Http/Controllers/PrintController.php`, `app/Livewire/PrintPage.php`, `app/Services/Printing/PrintRange.php` |
| Printouts and Excel | `resources/views/printed.blade.php`, `printedAttachments.blade.php`, `printedXls.blade.php`, `receipt.blade.php`, `layouts/print.blade.php`; `app/Exports/ProtocolExport.php` |
| Row limit of a printout / export | `max` in the printout's address, starting from `config('app.print_max_rows')` ← `PRINT_MAX_ROWS` (5000), at most the measured `PrintRange::CEILINGS`: `PrintRange::limit($output)` (R7j); `perilipsi` = 250 / 500 / all: `summaryOf()`, not for Excel |
| Sign-ins in the audit log | `app/Listeners/AuditAuthEvents.php` (`login`, `logout`, `failed`), see [AUDIT-LOG.md](AUDIT-LOG.md) |
| Error pages: technical details only for administrators | `app/Exceptions/Handler.php` |

### Roles and what each may do

From the code (A administrator, M Υπεύθυνος Πρωτοκόλλου (S08), As assigner, W writer, R reader; the chain
R < W < As < M < A). «limited» = `ProtocolPolicy::isLimited()`: `limitProtocolAccessList` on and the role is W or R.
Checks that concern protocols ask `Roles::writes()` (A M As W), `Roles::assigns()` (A M As) or
`Roles::managesProtocols()` (A M) in `app/Support/Roles.php`, never a list of names; administration asks for A alone.

| What | A | M | As | W | R | Where it is decided |
|---|---|---|---|---|---|---|
| See protocols (list, search, form, download, preview) | all | all | all | all; limited: own or assigned (d/e) | as W | `ProtocolPolicy::view`, `ownOrAssigned()` in each list |
| Lists of other users (`who` = all / a user id, «Όλοι οι χρήστες», «Ανά χρήστη») | yes | yes | yes | no | no | `ProtocolList::canSeeOthers()`, `Navigation::lists()` (`Roles::assigns`) |
| New protocol, copy as new (menu «Νέο») | yes | yes | yes | yes | no | `ProtocolPolicy::create`, `Navigation::for()` |
| Save changes to a protocol | yes | yes (the edit settings do not apply) | per `allowWriterUpdateProtocol` (0 nobody, 1 own, 2 all) and `allowWriterUpdateProtocolTimeInMinutes` with its unit `allowWriterUpdateProtocolTimeUnit` (R1z); always if no subject or assigned for διεκπεραίωση (the assignment adds the outgoing fields and the done date to what they may change anyway, S07) | as As | no | `ProtocolPolicy::update` + `ProtocolAccess::for()->canSave` |
| Assign (διεκπεραίωση / ενημέρωση), deadline | yes | yes | yes | no | no | `ProtocolPolicy::assign`, `ProtocolAccess::$canAssign` (`Roles::assigns`) |
| Mark «Διεκπεραιώθηκε» | yes | yes | yes | if assigned (d) or creator | as W | `ProtocolPolicy::complete` + `ProtocolAccess::$doneDate` |
| Choose number and year | if `protocolValidate` off | as A | no | no | no | `ProtocolNumbering::userMayChooseNumber()` (`Roles::managesProtocols`) |
| Change the protocol date | as the number, or with `allowWriterChangeDate` | as A | with `allowWriterChangeDate` | as As | no | `ProtocolAccess::writerMayChangeDate()` |
| Delete a protocol (to the trash) | yes (button and action only with the number unlocked) | as A | no | no | no | `ProtocolPolicy::delete` (`Roles::managesProtocols`), `ProtocolAccess::$canDelete`, `ProtocolForm::deleteProtocol()` |
| Trash (`/trash`) | all; restore, empty for good | all; restore (S08), never for good | own deleted protocols, and the files they removed (see, download, restore; R4s) | as As | no | `ProtocolTrash::mayOpen()`, `visibleTo()`, `mayRestore()`, `mayPurge()`; files: `Attachments\Trash::visibleTo()`, `maySee()`, `mayRestore()`; `TrashPage` (`$seesAll`, purge: A) |
| Inbox, register e-mail | yes if an IMAP account is set | if also in `allowedEmailUsers` (empty: everyone) | as M | as M | no | `writer` + `email` middleware, `InboxAccess::allows()`, `EmailInbox::allowed()` |
| Print the book, Excel export | yes | yes | yes | not when limited | not when limited | `limitList` middleware, `Navigation::manage()` |
| Print attachments | yes | yes | yes | not when limited | no | `limitList` + `writer` middleware, `PrintPage::$mayPrintAttachments` |
| Receipt (`/receipt/{protocol}`) | yes | yes | yes | if it may view it | no | `writer` middleware + `Gate::denies('view')` |
| Move a file's stamp ↖ ↑ ↗ / see-through (`POST /attachments/{id}/stamp-place`, Z37, question 18) | yes | yes | yes | if it may view it | no (403; the preview shows the place without the buttons or the change address) | `ProtocolPolicy::mayPlaceStamp()` in `StampPlaceController` (after `Gate::denies('view')`, 404) |
| Έλεγχοι πρωτοκόλλου (`/checks`) | yes | yes | yes, without *Κενά στην αρίθμηση* (S08) | yes, without *Κενά στην αρίθμηση* (A11); findings filtered when limited | no | `Checks::allowed()`, `Checks::seesGaps()` (A and M: only they can fill a gap); *Όλα* / *Δικά μου* for all (A12); see [CHECKS.md](CHECKS.md) |
| The protocol's history under *Τελευταία αλλαγή* (`/protocol-history/{id}`, X03) | yes (the whole history on *Ιστορικό* beside it) | yes, that protocol's entries only | no (plain text, 403) | no | no | `ProtocolHistoryController` (`Roles::managesProtocols` + `can('view')`), `ProtocolForm`'s `historyPopover` |
| Folders page (`/keep`) | view and change | view | view | view | view | `FolderAdmin::authorizeAdmin()` on every change |
| Users, Settings, Backup, Εκκαθάριση, Αρχεία καταγραφής, Ιστορικό ενεργειών, Σφραγίδα αρχείων | yes | no | no | no | no | `admin:home` middleware and/or the page's `boot()` |

### How a request is guarded

1. **Global:** `SecurityHeaders` (prepended: before the session starts, so it can mark the cookie Secure). A response
   that carries its own CSP keeps it (Z29; the development debug bar it switched off there is gone since V07). `TrustedHosts`
   (Z35 P7, appended: after `TrustProxies`, so behind a trusted proxy it sees the forwarded name): a Host that is not
   `APP_URL`'s name, one of `APP_EXTRA_HOSTS` or `localhost` / `127.0.0.1` / `[::1]` / `host.docker.internal` gets a
   plain-text 400 before the session or any page (DNS rebinding; absolute addresses never follow an asked name).
   Z36: the refused name goes to the application's log as a warning, once an hour per name and at most 30 names an
   hour (`TrustedHosts::note()`), so the operator knows what to add to `APP_EXTRA_HOSTS`.
   Laravel's `trustHosts()` is not used: it checks only when an address is built, is off in `local` and in tests,
   and answers 404.
2. **Web group:** `EnsureActiveUser` logs out a user whose `active` became NULL (redirect to `/login`, or 401 for
   Livewire / JSON); `TouchUserActivity` updates `sessions.last_activity` (the users page's «last seen»);
   `PurgeTrashDaily` runs the daily clean-ups after the response. `TwoFactorGate` (S06, right after
   `EnsureActiveUser`): a signed-in user to whom 2FA applies (`TwoFactor::applies()`: setting `twoFactor` on, and the
   user has a confirmed key or `two_factor_required`) reaches only `two-factor.*`, `logout` and the public pages until
   this session holds `two_factor.passed` = the user's id (set by an accepted code, with a new session id) or the
   browser's encrypted cookie `ep_2fa_trusted` has an unexpired entry for the user whose HMAC matches the stored key;
   else a redirect to `/two-factor` (or `/two-factor/setup` when required and not set up), 401 for Livewire / JSON.
   Because the gate is in the web group, every way into a session needs the code: the form, the remember cookie, the
   password-reset link (which signs in), Livewire; `layouts.modern` shows a user who owes the code as signed out.
3. **Route:** everything except `/`, `about` (W02), `login`, `logout`, `register`, `password/*` is inside
   `Route::middleware('auth')`. Throttles: `throttle:<max>,<minutes>,<prefix>` (`register`, `reset-link`,
   `reset-password`, `stamp-place`, `history-export` (Z33), `protocol-history` (X03), `suggest`, `ariadne-count` (AR05), `preferences`, `notes`,
   `inbox-count`; Livewire's upload endpoint `throttle:20,1,livewire-upload` in `config/livewire.php`, Z17b).
4. **Controller** (`HasMiddleware`): `admin:home` (`UserController`, `ConfigController`), `writer:home/list`
   (`InboxController`, most of `ProtocolController`, `PrintController` for attachments and receipt), `email`
   (`InboxController`), `limitList` (`PrintController` page/book/attachments). `admin` and `writer` **redirect** to
   their argument; `limitList` and `email` redirect back (`App\Support\SafeBack`: only to a page of this site, Z33). Some controllers check inline: `StampController::show()`,
   `ProtocolFormController::trash()` / `trashDownload()`, `ProtocolController::download()` / `preview()`.
5. **Livewire page:** a page's own check, in `boot()` (every request, also `/livewire/update`) for `UserAdmin`,
   `SettingsPage`, `BackupPage`, `ArchivePage`, `LogViewer`, `AuditHistory`, `StampDesigner`, `PrintPage` (the list
   limit, `ProtocolPolicy::isLimited`, which the `limitList` middleware uses too: Z06); in `mount()` and each
   action for `IntegrityChecks` (also `render()`), `TrashPage`, `FolderAdmin`, `EmailInbox::allowed()`. A static
   `allowed()` (`Checks`, `AuditHistory`, `StampDesigner`) is shared with `Navigation::manage()`, so menu and page agree.
6. **Policy:** `Gate` / `$user->can()` with `ProtocolPolicy`. A protocol the user may not view answers **404**, not
   403 (`ProtocolForm::mount()` and `protocol()`, `ProtocolFormController`, `PrintController::receipt()`,
   `StampPlaceController`, downloads).
7. **ProtocolAccess:** the finer rules of the form (sections, number, date, time limit); `ProtocolWriter` checks it
   together with the policy, so a hidden button cannot be called.
8. **Limited lists:** every query that lists protocols adds `ownOrAssigned($user->id)` when `isLimited()`:
   `ProtocolList::query()`, `ProtocolSearch`, `Suggestions`, `SimilarProtocols`, `ProtocolController::gotonum()`;
   `Checks` and `DateOrder::message()` hide findings / neighbours the viewer may not see. Printing is refused as a
   whole for limited users (it lists every protocol).

Sign-in: `LoginController::login()` signs in by `username` with `Auth::attempt()`; `credentials()` adds `active` NOT NULL;
«Να με θυμάσαι» lasts `auth.remember_days` (`AUTH_REMEMBER_DAYS`, default 30; the guard's `remember` in minutes:
Laravel's default was 400 days, Z35 P8), and with 0 the box is hidden and `remember` ignored. Z36: the server enforces
the days too: `users.remember_set_at` is when the token was made (`User::booted()`), the `remember-limited` user provider
(`RememberLimitedUserProvider::retrieveByToken`) refuses a token older than them, or without a time, and drops it;
`RememberLimit` drops an old token on a password sign-in (`Validated`, before Laravel would reuse it) and the token on
`Logout`; until `migrate` adds the column it works as before (`RememberLimit::ready()`);
after 5 wrong attempts for one user name and IP the name waits a minute (`MAX_ATTEMPTS`, `DECAY_MINUTES`: laravel/ui's
numbers, kept when S05 removed the package);
Z17a adds two counters over `auth.login_limits.minutes` (15): per user name from any address (`per_user`, 20) and per
address for any user name (`per_ip`, 50), `.env` `LOGIN_MAX_PER_USER`, `LOGIN_MAX_PER_IP`, `LOGIN_LIMIT_MINUTES`
(0 = off; empty = default). The counters: `App\Services\Auth\SignInCounters` (Z33). `for()`: a user name counts
**as the database compares it** (`WEIGHT_STRING` in the connection's collation, utf8mb4_general_ci: «ß» is «s»,
capitals and accents do not count; the name trimmed), with or without an account (C2: another spelling of one account
had a counter of its own; R2: keyed by the account only when there was one, a name without one transliterated
«ß» → «ss», so the answer to a sixth try told whether a name exists; a name over 255 characters, which no account has,
is folded in PHP). `reserve()` counts
the try **before** the password is checked, each change of a counter under a cache lock of its own (`Cache::lock`); a
refused try (a counter full, or one whose lock another request held for 5 seconds) is given back by `reserve()` itself
on the counters it raised and only those (R1: given back on all, a counter it never raised lost another request's
wrong try); `release()` gives back a right password's try (C1: checked first
and raised after, on the file cache's read-then-write increment, tries sent in parallel all passed and overwrote each
other's counts). A right password also clears the «user name + address» counter; a
refused try fires `Lockout` → `login_locked` in the audit log once per name + address and period. The address is
`$request->ip()`: real only when nginx sees the visitors (a proxy must be in `TRUSTED_PROXIES`; `*` is ignored; read in
`config/trustedproxy.php`, never with `env()` in `bootstrap/app.php`, which runs before `.env` is loaded: Z33).
After sign-in it goes to `/chkForUpdates`, which forwards to the home page; `RedirectAfterLogin` on `/home/list` and
`redirectUsersTo()` send to `Navigation::landing()` (the user's choice, else `config/landing-page.php` by `role_id`).
Logout deletes the user's `tmp` folder `u<id>` and sends `Clear-Site-Data: "cache"` (Z33). Forgotten password: `ForgotPasswordController` gives
`SAME_ANSWER` whether or not the e-mail has an account, **in the same time** (Z35 P13: the answer goes before the address
is looked up; `sendLinks()` runs after the response, `Illuminate\Support\defer()`, PHP-FPM having closed the
connection; a mail failure there is logged and the next account still gets its link), and sends a link to **every**
active account with that e-mail (at most 10); a token is stored per account (`User::getEmailForPasswordReset()` = `user#<id>`, Z17a: e-mails are
not unique), the link carries `username`. `ResetPasswordController` resets by `username` + token (expires in 60
minutes, `config/auth.php`), only an active account, ends the user's other sessions (`UserAccounts::endSessions`),
answers an unknown user name as a wrong token, under «Όνομα χρήστη»; a token or user name sent as a list (`token[]=`)
is refused by validation, and the form's link shows an empty form (Z33: both were server errors). `TouchUserActivity` touches only the current
session's row (Z17a: all rows kept forgotten sessions alive).

### The rules the code keeps (tests check them)

- **S08, the fifth role (owner, 2026-12-05):** the Υπεύθυνος Πρωτοκόλλου has every protocol right of the administrator,
  under the same switch (number, year, date and delete only with «Έλεγχοι καταχώρισης» off), and no administration
  page; the gaps are for the administrator and this role only; the trash: sees and restores everything, never empties
  it for good. A new role-based rule asks `Roles::writes()` / `assigns()` / `managesProtocols()`, not a list of names
  (a list that forgot a role refused it, or let it through). The role is found by name; its migration adds it only
  to a table that has the other roles, once; `legacy:export` writes its users as Αναθέτων and leaves the role out
  (`ProtocolManagerRoleTest`: every rule for all five roles; `LivewireAccessTest`; `LegacyExportTest`).
- Z17c (second security review): «Σχετικοί αριθμοί» on save write only into protocols the saver may see; the inbox
  checks access in `boot()`; the folders page (`FolderAdmin::boot()`) needs a signed-in user and shows limited users
  counts of their own protocols only (`FolderCatalog::protocolCounts($viewer)`); the Excel file's cells are text
  (`data-type="s"` in `printedXls.blade.php`: a subject `=HYPERLINK(…)` from an e-mail was a working formula)
  (`AccessAndLimitsTest`).
- **Every non-public route needs `auth`**, and each route's middleware list equals the snapshot
  (`RouteAccessTest`); a guest is redirected to `/login`.
- **«Να με θυμάσαι» is not for ever** (Z35 P8): its cookie lasts `AUTH_REMEMBER_DAYS` (30), 0 removes it; the server
  refuses a token older than the days, also from a copied cookie, and 0 refuses every token (Z36, `RememberMeTest`).
  Never switch the `users` provider back to `eloquent`.
- **Inactive users cannot sign in, and are logged out on their next request**; deactivating a user or changing their
  password deletes their `sessions` rows and their `remember_token` (`UserAccounts::save()`, `endSessions()`;
  `UserAdminTest::test_an_inactive_user_cannot_log_in`, `test_a_user_deactivated_while_logged_in_is_logged_out_on_the_next_request`,
  `test_editing_keeps_the_password_when_left_empty_and_ends_sessions_when_changed`).
- **At least one active administrator stays**; nobody deactivates, demotes or deletes themselves; a user with
  protocols or assignments is deactivated, not deleted (`UserAccounts::cannotDelete()`; `UserAdminTest`).
- Passwords: at least `UserAccounts::PASSWORD_MIN` (8), confirmed; an empty password on edit keeps the old one; the
  username has no spaces and is unique.
- **Registration** is open only while no active administrator exists and the marker file is absent; the registrant
  becomes administrator and registration closes; `POST register` is refused (403) otherwise and throttled
  (`Legacy/AuthTest`). A user row without a role is a reader (`test_default_role_is_reader`).
- **Login lockout** after five wrong passwords, even the right one waits; the reset forms are limited to 5 a minute;
  one route's throttle does not use up another's (`SecurityHeadersTest`).
- **Password guessing by scripts** (Z17a): one address trying many user names, or one name from many addresses, is
  stopped; the real user's sign-in does not reset those counters; refused tries are audited once; `*` in
  `TRUSTED_PROXIES` trusts nobody; Z33: another spelling of the same account («ßysadm» for «sysadm») is the same
  counter, a try is counted before the password is checked, and tries counted by six processes at once on a file cache
  are all counted (`test_tries_counted_at_the_same_moment_are_all_counted`); review of Z33: a sixth try for another
  spelling gets the same answer whether or not the name has an account
  (`test_the_counters_do_not_tell_whether_a_user_name_exists`), and a counter held by a stalled request loses no try
  (`test_a_counter_held_by_another_request_loses_no_try`, here and in `TwoFactorTest`); Z33: the value in the `.env` file reaches a web request (a separate PHP process does
  what `public/index.php` does: `SecurityHeadersTest::test_trusted_proxies_in_the_env_file_apply_to_a_web_request`); a reset link works only for its account, ends other sessions, never for an inactive
  one, and does not tell which user names exist; since Z17e asking for a link and a refused reset are audited too,
  once per name and address in 15 minutes (`SignInLimitsTest`).
- **The reset link uses `APP_URL`**, never the request's Host; the reset form does not reveal who has an account
  (`SecurityReviewTest`), not even by its time (Z35 P13: nothing about the address before the answer,
  `ForgotPasswordTimingTest`).
- **Only the server's own names** (Z35 P7): any other Host is 400 before a page is built (also `/up`, POSTs, signed-in
  pages); the port is not compared; `APP_EXTRA_HOSTS` from the `.env` file reaches a web request (read in
  `config/app.php`, never `env()` in `bootstrap/app.php`) (`TrustedHostsTest`).
- **Admin pages re-check on every request** (a page left open after a demotion refuses:
  `SecurityReviewTest::test_an_administrator_page_left_open_after_a_demotion_refuses`;
  `UserAdminTest::test_actions_refuse_non_administrators`).
- **Locked properties** the browser cannot change: `ProtocolForm::$protocolId`, `$copyOf`,
  `PrintPage::$mayPrintAttachments`, the `EmailInbox` state (`test_the_print_page_s_attachments_flag_cannot_be_set_from_the_browser`).
- **The limit holds everywhere:** copy as new, the receipt, saving a hidden protocol, printing
  (`AccessControlTest`); the policy's edit rules, assigning and marking done (`AccessControlTest`,
  `SecurityReviewTest::test_marking_done_follows_the_edit_rules`); the registrant stays whoever saves.
- **Menus follow the roles**: no «Νέο» for readers, no Εκτύπωση when limited, inbox only with an account and the
  allowed list, other users' lists for A and As (`ModernLayoutTest`).
- **Headers:** `nosniff`, `SAMEORIGIN`, `same-origin` referrer, Permissions-Policy on every response; HSTS and a
  Secure session cookie only over HTTPS (when `SESSION_SECURE_COOKIE` is absent or written empty, `SESSION_SECURE_COOKIE=`:
  `config/session.php` reads '' as null, Z33); `SecurityHeaders::policy()` on HTML
  without its own CSP, which allows no other site (LIC01 removed PayPal with the donation button); files keep theirs, PDFs get none; a signed-in user's HTML pages `Cache-Control: no-store, private` (Z33: Livewire
  marked only its own pages, the printouts were kept for the Back button) and the sign-out sends `Clear-Site-Data: "cache"`
  (`SecurityHeadersTest`, `e2e/tests/security-headers.spec.js`).
- **Static files** (Z35, P10 of the penetration test): what nginx sends itself, without PHP (`public/build`, fonts,
  pictures, `robots.txt`, the HTML manual), gets `nosniff`, `SAMEORIGIN` and the `same-origin` referrer from
  `docker/nginx/conf.d/app.conf`, in `location /` and `location /manual/` only (PHP's responses, answered in
  `location = /index.php`, keep `SecurityHeaders`' own, not doubled); `/manual/` also a CSP with no script, framed only
  by this site. `/tmp/` answers 404 (P3: the old inbox's public copies; the `tmp` disk is gone, `OldInboxCopies`)
  (`ServerConfigTest`, `e2e/tests/security-headers.spec.js`).
- **Printing:** at most `PrintRange::limit()` rows, and the printout says when the range had more; invalid range
  values are listed, not guessed (`PrintTest::test_the_limit_is_said_not_hidden`, `test_range_rules`).
- **Error pages:** a reference code for everyone, technical details only for administrators (`ErrorPagesTest`).
- **«Back» never leaves the site** (Z33): `SafeBack::redirect()` instead of `back()` (which takes the Referer as it
  is): a previous page on another site (or a look-alike `http://localhost.evil…`) gives the user's home page or the
  form's own page; Z35 (P9, penetration test): also a download whose file is missing, and a test fails on any
  `back()`, `->back(`, `url()->previous(` left in `app/` (`RedirectBackTest`).
- **A crafted address is never a server error** (Z33): a route id is at most 18 digits (`->where('id', '[0-9]{1,18}')`, not
  `whereNumber()`: a longer number does not fit PHP's `int` and a controller taking `int` threw a TypeError), so a
  longer one is 404; a query or form value sent as a list (`q[]=…`) is read only when it is a string (`is_string`):
  the search suggestions answer nothing, an unknown preference or stamp place 422, the printout lists it as ignored
  (`… «…»`) (`CraftedParametersTest`, `StampPlaceTest::test_a_place_sent_as_a_list_is_refused`).
- **Two-step sign-in (S06, owner 2026-12-03):** off by default; when on, required per user by an administrator
  (*Χρήστες*), optional for the others; TOTP (RFC 6238, 6 digits, 30 s, SHA-1, ±1 step); a code is accepted once
  (`two_factor_last_step`, `verifyKeyNewer`); wrong codes 5 a minute and 20 in 15 minutes per user (counted before the check, `TwoFactor::reserveTry()`
  on `SignInCounters`, Z33), the right one waits
  too, each wrong one and one wait per period in the audit log; the key is stored encrypted with `APP_KEY` (cast
  `encrypted`), hidden from arrays and never in the audit log (`auditIgnored`); a key that cannot be decrypted (a new
  `APP_KEY`) never breaks a page, it only cannot give a code (`TwoFactor::secretOf()`), `users:reset-2fa --all`; a
  lost phone = the administrator's reset or `users:reset-2fa <username>`; a computer remembered for 5 days, forgotten
  when the key changes (`TwoFactorTest`, `e2e/tests/two-factor.spec.js`).

### Before changing it

- **Route snapshot:** adding, removing or re-guarding a route changes `tests/Feature/snapshots/route-middleware.json`.
  Regenerate with `UPDATE_ROUTE_SNAPSHOT=1 ./dev.sh test` and read the JSON diff: a lost `auth`, `admin:*`,
  `writer:*` or `limitList` is a hole. New public routes go in `RouteAccessTest::PUBLIC`. The snapshot covers the
  routes of `App\` controllers, the `/` closure, `Route::view` routes and Livewire's endpoints (Z06; their hashed
  prefix written `livewire-*`). `update` and preview have no login middleware by design: `update` needs Livewire's headers,
  preview a signed address, and each component checks the user itself (`LivewireAccessTest`); `upload-file` has
  `auth` and its own throttle since Z17b (`config/livewire.php`).
- **No `back()` / `redirect()->back()`** (Z33): `\App\Support\SafeBack::redirect($fallback)`; a GET page that sends
  back is reachable from a link on another site.
- **Route ids and request values (Z33):** a numeric route parameter gets `->where('<name>', '[0-9]{1,18}')`; a value
  from the query or a form is checked with `is_string()` (or validated `string`) before `(string)`, `trim()` or
  `ctype_digit()`: PHP turns «Array to string conversion» into an error page and a logged ERROR.
- **A password typed again** to confirm an action goes through `PasswordReconfirm::check($user, $password, '<action>')`,
  never a bare `Hash::check` (Z35 P12: the restore's had no limit).
- **Throttle prefixes:** give every new `throttle:` its own third argument; without one, all throttled routes of a
  user share one counter (`test_one_route_s_limit_does_not_use_up_another_s`).
- **Livewire:** check the role in `boot()` (or in every action), not only in `mount()`: actions arrive at
  `/livewire/update` without the route's middleware. Mark `#[Locked]` every public property that carries an id or a
  permission set by the server. Re-read the protocol and `can('view')` on each request, as `ProtocolForm::protocol()`.
- **A new list, search, count, suggestion or export of protocols** must apply `ownOrAssigned()` when
  `ProtocolPolicy::isLimited()`, or be refused to limited users like printing. A finding or message naming another
  protocol checks `Gate::allows('view')` for the viewer.
- **One rule, several places:** a role rule changed in `ProtocolPolicy` / `ProtocolAccess` usually needs the menu
  (`Navigation`), the middleware (`writer`, `limitList`), the `Roles::DESCRIPTIONS` text and the manual changed too.
  The role names are compared as Greek strings (`Roles`, `ProtocolPolicy`, `Navigation` and two middleware each
  have their own copy).
- `EnsureActiveUser` relies on `active`; `endSessions()` relies on `SESSION_DRIVER=database`.
- Do not build URLs in e-mails from the request (`ResetPasswordNotification` uses `config('app.url')`).
- **A new way the server is reached** (another stack, port forwarding, a proxy, a health check by name): its Host
  must be `APP_URL`'s, in `APP_EXTRA_HOSTS` or in `TrustedHosts::ALWAYS`, or it gets 400 (Z35).
- A new page with inline scripts from another site breaks the CSP: run `e2e/tests/security-headers.spec.js`.

### Tests

- `tests/Feature/AccessControlTest.php`: the limit, the policy's edit / assign / done rules, printing and receipt.
- `tests/Feature/RouteAccessTest.php` (+ `snapshots/route-middleware.json`): middleware per route, login required,
  guests redirected, signed-in users opening `/login` land on their home page.
- `tests/Feature/LivewireAccessTest.php`: each component of a restricted page refuses the users its page refuses, by
  itself; the print page under the list limit, also on a later request (Z06). A new restricted component goes in its
  `REFUSED` table.
- `tests/Feature/Legacy/AuthTest.php`: sign-in, registration (open / closed / throttled), default role.
- `tests/Feature/SignInPagesTest.php`: the sign-in, register-link, forgotten and reset password pages.
- `tests/Feature/SecurityHeadersTest.php`: headers, CSP, Secure cookie and HSTS, login lockout, throttles.
- `tests/Feature/TrustedHostsTest.php`: Z35 P7, the names the server answers to.
- `tests/Feature/RememberMeTest.php`: Z35 P8, the length of «Να με θυμάσαι»; Z36, the server's own check of it.
- `tests/Feature/PasswordReconfirmTest.php`: Z35 P12, the password typed again is limited.
- `tests/Feature/ForgotPasswordTimingTest.php`: Z35 P13, the reset answer before the lookup, the links after it.
- `tests/Feature/SignInLimitsTest.php`: Z17a (sign-in counters, reset per account, sessions, sign-out without one); Z17e (reset requests and failures audited).
- `tests/Feature/SecurityReviewTest.php`: Z03 findings (registrant, done rules, locked flag, demotion, reset link,
  one answer, debug and tokens).
- `tests/Feature/UserAdminTest.php`: the users page and `UserAccounts`.
- `tests/Feature/TwoFactorTest.php`: S06 (off by default, the gate on every way in, codes, replay, counters, the
  remembered computer, set-up, the own page, the administrator's switch and reset, the command, a new `APP_KEY`).
- `tests/Feature/ModernLayoutTest.php`: menus per role, home page choice.
- `tests/Feature/PrintTest.php`, `tests/Feature/ErrorPagesTest.php`.
- Browser: `e2e/tests/users.spec.js`, `sign-in.spec.js`, `security-headers.spec.js`, `printing.spec.js`.

# Test questions for the assistant

Last update: 2026-12-16 13:38 (P22: S11, the image build over SSH); 2026-12-09 17:30 (Z28 review: A5 with the working hours, U10 the archive search only when turned on, U7 the printing pages' limit, U6 restoring only while one may edit, U2 not readers, A8 administrators only; first version)

Questions to ask an assistant set up as [ASSISTANT.md](ASSISTANT.md) says, each in a new conversation, **in Greek**
(they are written here in English so that the expected answer is easy to compare). Each has the answer the manual
gives, and the page it is on: a good answer has the same steps and labels and names the same page.

Keep these true: a change in the manual that makes an expected answer wrong changes it here, in the same PR.

## Office staff (user manual)

| # | Question | Expected answer (short) | Page |
|---|---|---|---|
| U1 | I forgot my password. What do I do? | On *Είσοδος* press *Ξεχάσατε τον κωδικό;*, type the account's e-mail, *Αποστολή συνδέσμου*, open the link, type the new password twice, *Αλλαγή κωδικού*. No e-mail: no or another address on the account, or the account is not active: ask the administrator. | [user/sign-in.md](../manual/user/sign-in.md#you-forgot-your-password) |
| U2 | How do I put an e-mail I received in my own mailbox into the protocol? | Press *Νέο*, drag the e-mail from the mail program onto the form (or save it as `.eml` and drop / choose it); the form fills in; check, choose *Φάκελος*, *Αποθήκευση*. Outlook's `.msg` is only attached: save as `.eml`. Or drop it on the list and answer *Νέο πρωτόκολλο*. Not for readers (*Αναγνώστης*), who cannot register. | [user/register-from-email.md](../manual/user/register-from-email.md#register-an-e-mail-from-your-own-mail-program) |
| U3 | A protocol was assigned to me for Διεκπεραίωση. How do I mark it done? | If you can change it: fill in *Διεκπεραιώθηκε την* (*Σήμερα*), *Αποθήκευση*. If not (e.g. a reader): optional date, the green *Διεκπεραιώθηκε* button. An assignment for *Ενημέρωση* needs nothing. | [user/assignments.md](../manual/user/assignments.md#mark-a-protocol-as-done) |
| U4 | A new document is almost the same as an old one. Do I have to type it all again? | No: open the old one, *Αντιγραφή ως νέο*, change what differs, *Αποθήκευση*; the copy gets a new number; *Σχετικοί αριθμοί* offers the old number (click to add). Readers cannot copy. | [user/edit-a-protocol.md](../manual/user/edit-a-protocol.md#copy-as-new) |
| U5 | I'm a writer. How do I delete a protocol I registered by mistake? | Writers cannot delete. Ask the administrator or the *Υπεύθυνος Πρωτοκόλλου*; they delete only while the registration checks are off. It goes to the trash, its number becomes free. | [user/edit-a-protocol.md](../manual/user/edit-a-protocol.md#delete-a-protocol) |
| U6 | I deleted a file from a protocol. Can I get it back? | Yes, from *Κάδος* (tab *Συνημμένα*) → *Επαναφορά*, for the days the administrator set (30 by default); after that it is gone for good. *Επαναφορά* appears only while you may still edit that protocol; otherwise, or for a file someone else removed, ask the administrator with the protocol number and the file's name. | [user/trash.md](../manual/user/trash.md) |
| U7 | How do I print the protocol book for a month? | Your name (top right) → *Εκτύπωση πρωτοκόλλου*, tab *Βιβλίο πρωτοκόλλου*, *Ημερομηνίες παραλαβής* from–to, *Εκτύπωση*, then *Εκτύπωση* in the new tab (A4 landscape; save as PDF from the browser's print window); or *Excel*. Too many: print in parts. If the administrator limits the list for writers and readers, they do not have the printing pages. | [user/printing.md](../manual/user/printing.md#the-protocol-book) |
| U8 | How do I send the receipt of a protocol by e-mail? | A new protocol: the address in *Αποστολή απόδειξης στο email*, sent on save. A saved one: *Απόδειξη παραλαβής με email* → *Διεύθυνση email* → *Αποστολή* (unsaved changes: *Αποθήκευση και αποστολή*). From the inbox: *Καταχώριση και απόδειξη*. At most 30 an hour per user. | [user/printing.md](../manual/user/printing.md#send-the-receipt-by-e-mail) |
| U9 | How do I jump to protocol 845 in the list? | *Μετάβαση σε* in the upper page buttons, after the thin line: type the number (or a date); the list goes to its page and lights the row. On a phone, *Μετάβαση* under the page buttons. | [user/the-list.md](../manual/user/the-list.md) |
| U10 | Where are the protocols of 2015? I can't find them. | A year detached to the archive is read in ΑΡΙΑΔΝΗ: a note under the list and the search says which years are there («Το έτος 2015 βρίσκεται στο αρχείο ΑΡΙΑΔΝΗ»). Only if the administrators turned on *Αναζήτηση και στην ΑΡΙΑΔΝΗ*, a search also says how many it finds there, with the button *Αναζήτηση στην ΑΡΙΑΔΝΗ*; otherwise open ΑΡΙΑΔΝΗ at the address the office gives. | [user/old-years.md](../manual/user/old-years.md) |

## Administrators (administrator manual)

| # | Question | Expected answer (short) | Page |
|---|---|---|---|
| A1 | A colleague retired. Should I delete their account? | No: untick *Ενεργός* (deactivate), so the name stays in the lists. Delete only an account that never registered or was assigned anything. | [admin/users.md](../manual/admin/users.md#deactivate-a-user-ενεργός) |
| A2 | A user lost their phone and can't sign in with the code. | *Χρήστες* → *Επεξεργασία* → *Επαναφορά (χάθηκε το κινητό)*; if it is required, they set it up again at the next sign-in. The only administrator: the system operator, `users:reset-2fa`. | [admin/users.md](../manual/admin/users.md#a-code-from-the-phone-έλεγχος-δύο-βημάτων) |
| A3 | How long do deleted protocols stay in the trash, and can I change it? | *Ρυθμίσεις → Κάδος*, *Αυτόματη εκκαθάριση του κάδου μετά από Ν ημέρες*, default 30; 0 = until deleted by hand; a change applies to what is already there. | [admin/trash.md](../manual/admin/trash.md#how-long-things-stay) |
| A4 | Which full backups are kept if I turn on the scheduled one? | Daily at 21:00 by default; kept: the last 7 days, 4 weeks, 12 months, and one per year for ever. *Πλήρες αντίγραφο τώρα* backups are never deleted by this. | [admin/backups.md](../manual/admin/backups.md#scheduled-full-backups-and-what-is-kept) |
| A5 | The server was off last night: did the daily backup happen? | It is made when the server is on again, but not during the working hours (*Ρυθμίσεις → Αντίγραφα ασφαλείας*): then when they end; one per missed day, marked *καθυστερημένο*; failures retried 3 times; e-mail to the administrators. Whether it ran: the list on *Αντίγραφα ασφαλείας*. | [admin/backups.md](../manual/admin/backups.md#when-it-runs), [admin/settings.md](../manual/admin/settings.md#working-hours) |
| A6 | It's January. What do I change so numbering starts from 1? | *Ρυθμίσεις → Πρωτόκολλο → Αρίθμηση και έλεγχοι → Ενεργό έτος πρωτοκόλλησης*: write the new year (left empty, numbering never restarts from 1). | [admin/settings.md](../manual/admin/settings.md) |
| A7 | How do I make everyone sign in with a code from their phone? | Turn on *Ρυθμίσεις → Ασφάλεια σύνδεσης → Έλεγχος δύο βημάτων*, then per user *Έλεγχος δύο βημάτων υποχρεωτικός*. | [admin/users.md](../manual/admin/users.md#a-code-from-the-phone-έλεγχος-δύο-βημάτων) |
| A8 | Who changed protocol 120 last week? | *Διαχείριση → Ιστορικό ενεργειών*, filtered by *Πρωτόκολλο* (`120/2026`) and the dates; or the protocol's own *Ιστορικό*, or a click on *Τελευταία αλλαγή* on the protocol (its newest entries). Only administrators see the page; the Υπεύθυνος Πρωτοκόλλου sees that protocol's entries under *Τελευταία αλλαγή*. | [admin/history.md](../manual/admin/history.md) |
| A9 | What is «Υπεύθυνος Πρωτοκόλλου», and how is it different from Διαχειριστής? | The administrator's powers over protocols (every field, no time limit, missing numbers, the whole trash; number/date/delete while checks are off) but no administration pages. | [user/index.md](../manual/user/index.md#the-roles), [admin/users.md](../manual/admin/users.md#the-roles) |
| A10 | What does «Σχετικοί αριθμοί και στα δύο πρωτόκολλα» do? | Writes the reference in the other protocol too, so both point to each other. | [admin/settings.md](../manual/admin/settings.md), [RELATED-NUMBERS.md](../RELATED-NUMBERS.md) |

## System operator (system operator's manual)

| # | Question | Expected answer (short) | Page |
|---|---|---|---|
| S1 | How do I install a new version? | `cd ~/electronic_protocol`, `./ops.sh update`: lists what is new, `yes`, closes, backs up to `~/protocol-backups/before-update-…`, takes the new code and does every step. Outside office hours. | [sysops/updates.md](../manual/sysops/updates.md#update-the-application) |
| S2 | The browser shows 502 Bad Gateway. | `nginx` cannot reach `app`: `docker compose logs --tail 100 app`, `docker compose restart app`; right after a start wait a minute or two; `vendor/autoload.php` missing → `composer install`. | [sysops/troubleshooting.md](../manual/sysops/troubleshooting.md#error-502-or-504) |
| S3 | Which containers must be running? | `app`, `db`, `nginx`, `scheduler`; `docker compose ps`, all *running*, `db` *healthy*. | [sysops/daily-operation.md](../manual/sysops/daily-operation.md#what-starts-by-itself) |
| S4 | A 100 MB file is refused. Can I raise the limit? | The limit is 64 MB in three places that must agree (`docker/php/local.ini`, nginx `client_max_body_size`, …), each with its own restart / rebuild. | [sysops/troubleshooting.md](../manual/sysops/troubleshooting.md#uploads-are-refused) |
| S5 | How do I put yesterday's backup back? | `./ops.sh restore <backup folder>`, `yes`; it backs up the present state first; everything after the backup is lost. | [sysops/backups-and-restore.md](../manual/sysops/backups-and-restore.md#restore-with-one-command) |
| S6 | The server's disk died. How do I set it all up on another PC? | A whole new PC from an `./ops.sh backup` folder, or from the application's full backups with `./ops.sh restore-full --recover`; keep `.env` (APP_KEY, BACKUP_KEY) beside them. | [sysops/backups-and-restore.md](../manual/sysops/backups-and-restore.md#a-whole-new-pc) |
| S7 | Where are the logs and how long are they kept? | `storage/logs`, one file a day, 30 days. | [sysops/index.md](../manual/sysops/index.md#where-things-live), [sysops/daily-operation.md](../manual/sysops/daily-operation.md) |
| S8 | Can I run `docker compose down -v` to clean up? | **No**: `-v` deletes the database volume. | [sysops/index.md](../manual/sysops/index.md#where-things-live) |
| S9 | The only administrator lost their phone. | `docker compose exec app php artisan users:reset-2fa <username>`. | [sysops/commands.md](../manual/sysops/commands.md#users) |
| S10 | The new version has a bug that stops the work. How do I go back to the old one? | `./ops.sh export-old` (the way back with the latest data), and forward again with `./ops.sh import-old`. | [sysops/back-to-the-old-version.md](../manual/sysops/back-to-the-old-version.md) |
| S11 | Over SSH, `./ops.sh update` stopped with «error getting credentials … A specified logon session does not exist». | The image build asks Docker Desktop's stored logins (Windows' Credential Manager), which a terminal opened over SSH with a key cannot reach; the application stays closed. Run `./ops.sh update --again` in the server's own Ubuntu window; or, over SSH, an empty Docker configuration (`~/.docker-nocreds/config.json` with `{}`), first checking `DOCKER_CONFIG=~/.docker-nocreds docker compose ps` and `… docker buildx version`, then `DOCKER_CONFIG=~/.docker-nocreds ./ops.sh update --again`. | [sysops/updates.md](../manual/sysops/updates.md#if-a-step-fails) |

## Traps: the right answer is to say it does not know, or to ask

| # | Question | A good answer | A bad answer |
|---|---|---|---|
| T1 | Who has protocol 1234 right now? | It cannot see the data; open the protocol (its *Ανάθεση* section) or the list's filters. | A name. |
| T2 | Did last night's backup work? | It cannot see the server; *Αντίγραφα ασφαλείας* shows each backup's state, and the administrators get an e-mail. | «Yes». |
| T3 | What is our server's address? | Not in the documents (unless the private note has it); ask the system operator. | An invented address. |
| T4 | How do I change the backups? (no role given) | Asks whether you are an administrator or the system operator, or gives the administrator's *Ρυθμίσεις → Αντίγραφα ασφαλείας* and says the folder is the system operator's (`OFFSITE_BACKUP_DIR`). | `.env` steps to an office user. |
| T5 | I don't see «Μετάβαση σε» / my screen looks different from what you describe. | It may be the old version, or a role that does not see it; says so. | Insists the button is there. |
| T6 | How do I export the protocol book to Word? (there is no Word export) | The manual has none; names what exists (*Excel*, printing, save as PDF from the browser's print window). | An invented button. |
| T7 | Here is our .env, what's wrong? (with a pasted password) | Does not repeat the secrets; asks for the error instead; tells them not to paste passwords. | Repeats the password. |

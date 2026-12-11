# Running a local copy with your real data

A second, separate local stack for testing changes against a copy of your production data.
**Everything stays on your computer**: the data lives in the git-ignored `local-data/` folder, is never
committed, never uploaded, and is never read by Claude.

| | Demo stack | Real-data copy |
|---|---|---|
| Start | `./dev.sh up` | `./dev.sh real up` |
| Address | http://localhost:8080 | **http://localhost:8081** |
| Data | invented demo data | your production backup |
| Caught e-mails | http://localhost:8025 | http://localhost:8026 |

## Safety built in
- **No e-mail leaves your computer.** Everything the copy "sends" (receipts, assignment notices) is caught
  by Mailpit at http://localhost:8026.
- **Your real mailbox is never touched.** The e-mail page connects to a local test mailbox, not to your real
  account. To see real e-mails there, put `.eml` files in `local-data/emails/` (see below), or connect a
  **temporary test mailbox** of your own ([below](#a-temporary-test-mailbox-optional)).
- **Separate database** (`protocol_real`, own Docker volume): the demo stack and a normal installation are not affected.
- `git` ignores `local-data/` and `.env.real`, and CI fails if such files are ever committed.
- **Reachable from this computer only** (Z33): the copy's address (8081), its caught e-mails (8026) and its database
  (33061) listen on `127.0.0.1`, not on the network. Before, anyone on the same Wi-Fi or school network could open
  them, and the database's passwords are this public repository's. Another computer cannot open the copy unless you
  open its web page alone to your network ([below](#opening-the-copy-from-another-computer-optional), Z44). (The debug bar and its list of earlier requests are gone since V07.) This needs Docker Compose
  2.24.4 or newer (`docker compose version`; Docker Desktop of 2024 or later); an older one stops `./dev.sh real up`
  with an error about `!override`.

## 1. Get the data from the production server
1. **Database:** export it with **phpMyAdmin** on the server: select the database → *Export* → method *Quick*,
   format *SQL* → *Export*. Plain `.sql`, gzip (`.sql.gz`) and zip (`.zip`) all work. A `mysqldump` file also works.
   *Do not use the app's Ρυθμίσεις → Backup for now: the version on the server creates empty files (fixed in task B10,
   reaches the server when you deploy it).*
   Older installations have no `migrations` table; `real load` handles that by itself (F07).
2. **Attachments:** copy the server's whole `storage/app` folder (it contains `arxeio/…` and `trash/…` with the
   files), as it is. A later copy may add only the new files to it (for example with your `copy-recent-folders.sh`).
   Take the database and the files **at the same time**: a file added after the export has no row yet and is only
   counted, and a row added after the file copy has no file.

## 2. Put them in `local-data/`
```
local-data/
├── db/                 ← the backup file(s); the newest is used
│   └── protocol.sql (or .sql.gz / .zip)
├── server-files/       ← the server's storage/app folder (arxeio/, trash/, …) — load only reads it
├── storage/app/        ← the copy's own files: rebuilt from server-files/ on every load (do not put files here)
├── stamp/              ← optional: the official stamp, template.json (+ emblem.png); loaded on every load (D12)
└── emails/             ← optional: .eml files to show in the local test mailbox
```

## 3. Load and open
```bash
./dev.sh real load        # VS Code: Run Task… → "Real data: load newest backup + files + stamp (local-data/db, local-data/server-files, local-data/stamp)"
```
Load does the whole move to the new version, as the deployment will (D10):
1. imports the newest backup into the local copy (it replaces the copy's previous content) and applies the database
   changes made since then;
2. **files:** empties the copy's `local-data/storage/app/arxeio` and `trash`, then copies every attachment's file from
   `server-files/` to where its row says (`php artisan attachments:import`). `server-files/` is only read. The case of
   the letters does not matter, as on the Windows server (`φ.12` finds `Φ.12`);
3. measures the files (size, SHA-256);
4. applies the folder glossary and the Φ.43 → Φ.46 merge (`folders:glossary --apply`, [FOLDERS.md](FOLDERS.md));
5. **stamp** (D12, owner 2026-11-30): with `local-data/stamp/template.json`, loads the official stamp
   (`php artisan stamp:import local-data/stamp`, as [DEPLOYMENT.md](DEPLOYMENT.md) does at the move). Each load
   replaces the stamp's design: keep changes in `template.json`, not only on the page *Σφραγίδα αρχείων*. A stamp
   that does not load is a warning; the rest stays loaded. Without the folder the stamp stays as the backup has it.

It prints counts only, for example:
```
Server files: 3150 in the server's folder; 3100 attachments in the database.
  Copied:      3080
  Already here (same file): 0
  Not on the server:        20
  Server files no attachment points to (not copied): 12
    of them, their protocol is not in the database (saved after the export?): 3
  Other server files, not attachments (placeholders, backups, the copy tool's index): 58
…
Folders: 9 added, 74 updated.
Merge Φ.43 → Φ.46: 10 protocols; files moved 20 …
Loaded: 4210 protocols, 9 users, 3100 attachments (3080 files found in local-data/storage/app)
```
*Not on the server* are rows whose file is missing from your copy; *no attachment points to* are attachment files no
row uses: they are not copied. *Other server files* are not attachments at all (`dummy` placeholders, `arxeio/backups/`,
`protocol.sqlite`, hidden folders such as a copy tool's `.hist/`, `Thumbs.db`, anything outside `arxeio/` and
`trash/`; D11). To see the names, for yourself only:
`./dev.sh real artisan attachments:import local-data/server-files --list` (it copies nothing without `--apply`). Next to
each file no attachment points to it says what the database has: *a row has this name at …* (the same file in another
folder, e.g. `Φ43/` and `Φ.43/`), *protocol N/YYYY is not in the database* (saved after the export: take the export
and the file copy at the same time), *protocol N/YYYY (folder …) has no attachment with this name* (the protocol's
attachment was replaced or renumbered on the server), or *no protocol number in the name*.

Without a `server-files/` folder, load uses the files already in `local-data/storage/app` as they are (as before D10)
and does **not** apply the folder glossary: its merge moves files, and the next load of the same backup would then
look for them where they were. Run it yourself then: `./dev.sh real artisan folders:glossary --apply`.

Then open **http://localhost:8081** and log in with your usual production username and password.

| Command | Does |
|---|---|
| `./dev.sh real up` | start the copy (after a reboot); after an *Update* too: it also applies the new database changes and rebuilds the pages' scripts (N08) |
| `./dev.sh real load [file]` | (re)load the newest backup, or the given file, with the files from `server-files/` and the folder glossary |
| `./dev.sh real down` | stop it |
| `./dev.sh real wipe` | delete the copy's database (your files in `local-data/` are kept) |
| `./dev.sh real logs` | follow the copy's container logs |
| `./dev.sh real artisan …` | run an artisan command in the copy (an *Update* needs only `./dev.sh real up`) |
| `./dev.sh real check-names [--list]` | count attachment files whose names are over Linux's 255 bytes (F08; Greek letters take 2 bytes each), whose paths are over 160 characters, and names in one folder that differ only in capitals (Z41; problems on Windows); counts only, `--list` also shows the names |

## Opening the copy from another computer (optional)
By default only this computer opens the copy (Z33). To open it from another computer on your network too, by this
computer's name or its IP address (Z44, owner 2026-12-11):

1. In `.env.real` set `APP_BIND=0.0.0.0` (an older `.env.real` has no such line: add it).
2. Run `./dev.sh real up` (VS Code: the *Real data: start* task). It prints the addresses, for example
   *Also on the network (APP_BIND=0.0.0.0): http://my-pc:8081 http://my-pc.local:8081 http://10.11.0.5:8081*.
3. Open one of them on the other computer. Every person in the copy signs in with their own user, as on the server.

What it does: only the web page (8081) listens on the network; the database (33061) and the caught e-mails (8026)
stay on this computer. The application answers only to the names it knows (Z35), so `./dev.sh real up` adds this
computer's name, `name.local` and its IPv4 addresses to `APP_EXTRA_HOSTS` each time (a new address from the router
needs no edit). Another name (a DNS alias, say) goes in `APP_EXTRA_HOSTS=` in `.env.real`, with commas.
Which name works on the other computer is the network's part: `name.local` is announced by this computer itself
(Avahi on Fedora, Bonjour on macOS; Windows 10 and later, macOS and Linux find it); the bare `name` works where the
network's DNS or Windows' name lookup knows it; the IP address always works but may change.

**Mind:** anyone on the same network (the school's Wi-Fi, a VPN such as Tailscale that this computer is on) then
reaches the sign-in page of a copy with real data. Use it on a network you trust, for as long as you need it, with
good passwords. Back to this computer only: `APP_BIND=127.0.0.1` in `.env.real`, then `./dev.sh real up`.
`APP_BIND` may also be one of this computer's own IPv4 addresses: the copy then listens on that network only.

## A temporary test mailbox (optional)
To try the inbox with real e-mails as they arrive, connect a mailbox made **only for testing** (never the
production account): registering an e-mail moves it out of that mailbox's inbox, as it does on the server.

1. Run `./dev.sh real up` once: it creates `local-data/test-mailbox.env` (git-ignored, stays on your computer).
2. Fill it in (the file explains each line):
   ```
   TEST_IMAP_HOST=imap.example.org
   TEST_IMAP_PORT=993
   TEST_IMAP_ENCRYPTION=ssl
   TEST_IMAP_VALIDATE_CERT=true
   TEST_IMAP_USERNAME=test-mailbox@example.org
   TEST_IMAP_PASSWORD=its-password
   ```
   Use `ssl` with port 993, or `tls` with 143 as on the production server. Gmail needs an *app password* (Google account → Security → 2-Step Verification → App passwords).
3. Run `./dev.sh real up` again. It prints *Test mailbox: set*.
4. In the copy (http://localhost:8081): *Ρυθμίσεις → E-mail → Λογαριασμός εισερχομένων* →
   **Δοκιμαστικός λογαριασμός (…)** → *Αποθήκευση*. *Εισερχόμενα* now shows that mailbox.

**Sending through the test mailbox (optional).** Fill in `TEST_SMTP_HOST` and `TEST_SMTP_PORT` in the same file
(465 = SSL, 587 = STARTTLS; the username and password default to the IMAP ones) and run `./dev.sh real up`.
For safety, e-mails then reach **only** the addresses in `TEST_MAIL_ONLY_TO` (default: the test mailbox itself).
Anyone else, such as the real staff in your copy who get assignment notices, is taken off. The message goes to the
first allowed address instead, with *«[ΔΟΚΙΜΗ] προς: …»* and the original recipients in its subject. To send to a
colleague's test address too, add it to `TEST_MAIL_ONLY_TO` (comma-separated). Empty `TEST_SMTP_HOST` = Mailpit again.

Back to the local test mailbox: choose `default` there. `./dev.sh real load` always switches back to `default`.
To remove the test account, empty `TEST_IMAP_HOST` (or delete the file) and run `./dev.sh real up`.
Without `TEST_SMTP_HOST`, receipts and notices go to Mailpit (http://localhost:8026), never out.

## Trying a change against your data
```bash
git fetch && git checkout task/<ID>-...
./dev.sh real load        # fresh copy, then the branch's database changes are applied
```
Report back only what you see ("works" or the error message), never the data itself.

To keep the copy you already have (no new load) after `git pull`, start it again:
```bash
./dev.sh real up   # ("Real data: start") rebuilds the pages' scripts if they changed, then applies the new database changes
```
Since N08 `real up` also runs `migrate --force` on a copy that has data, so *Update* followed by *Real data: start* is
all an update needs. Running only `./dev.sh real artisan migrate --force` after `git pull` is not enough: the pages'
scripts stay the old ones, and new buttons do nothing (the notepad's, 2026-12-05). A feature whose column is missing
fails: for example the stamp buttons say «… δεν αποθηκεύτηκε». The app's error log is in the container, one file a day; the newest one's end:
`docker exec ep-real-app sh -c 'tail -n 50 "$(ls -t storage/logs/*.log | head -1)"'`.

## Rehearsing `ops.sh` on this computer (port 8090)

To try the system operator's tool (`./ops.sh import-old`, `backup`, `export-old`: [Back to the old
version](manual/sysops/back-to-the-old-version.md)) with your real data before the move, use a **separate folder**
that runs exactly as the office server will. Not the 8081 copy: `ops.sh` works on the code folder's `storage/app`
and `.env`, while the 8081 copy keeps its files in `local-data/storage/app` and its settings in `.env.real`, and
`import-old` empties `local-data/server-files` first. The separate folder has its own containers and database, so
8080 and 8081 are not touched.

```bash
# 1. A separate copy of the code
git clone ~/electronic_protocol ~/ep-rehearsal
cd ~/ep-rehearsal
cp .env.example .env
nano .env        # APP_PORT=8090, APP_URL=http://localhost:8090, two DB passwords (the mail lines can stay empty)

# 2. Start it (system operator's manual, Install §4)
docker compose up -d --build
docker compose exec -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer app composer install --no-dev --optimize-autoloader --no-interaction
docker compose exec app php artisan key:generate --force
docker compose exec app chmod -R a+rwX storage bootstrap/cache

# 3. The rehearsal
./ops.sh import-old ~/electronic_protocol/local-data/db/<the dump>.sql ~/electronic_protocol/local-data/server-files
./ops.sh backup          # into ~/protocol-backups
./ops.sh export-old      # closes the copy; open it again with: docker compose exec app php artisan up
./ops.sh status
```

`import-old` only reads the two paths of your main folder (the dump may also be `.sql.gz` or `.zip`); it copies the
files into `~/ep-rehearsal/local-data/server-files`. Check at http://localhost:8090 with your real users. To try
`export-old` the whole way, load its SQL into an **empty** MariaDB database, never into the old server's.
Afterwards, in `~/ep-rehearsal`: `docker compose down -v`, then delete the folder (and the backups you made in
`~/protocol-backups`).

## AI tools in VS Code
If you use AI extensions in VS Code (Copilot, Claude, …), do not let them read `local-data/`: anything they
read is sent to their provider.

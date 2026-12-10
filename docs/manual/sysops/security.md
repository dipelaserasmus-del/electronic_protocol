# Security

This page says what the application protects by itself, and what the operator of the server must do.

## What the application does by itself

### Sign-in and accounts

- After **5 wrong passwords** for one user name from one computer, that user name is locked on that computer for
  **one minute**, even with the right password.
- Against programs that guess passwords, two more counters, each over **15 minutes**: **20 wrong passwords for one
  user name** from any computers, and **50 wrong passwords from one computer** for any user names. When one is full,
  sign-ins it covers wait until the 15 minutes have passed, even with the right password. The numbers are set in
  `.env` (`LOGIN_MAX_PER_USER`, `LOGIN_MAX_PER_IP`, `LOGIN_LIMIT_MINUTES`; `0` turns one off): see
  [Configuration](configuration.md). The history (*Ιστορικό ενεργειών*) shows each such wait as *Αναμονή σύνδεσης
  (πολλές αποτυχίες)*, once per user name and computer.
- A user name counts for its account however it is typed (capitals, accents, «ß» for «s»: the database finds the same
  account, so the counter is the same). A name that has no account is counted the same way, so the answers never
  tell which user names exist. Every try is counted before the password is checked, so a program that sends
  many tries at the same moment gets no more than one that sends them one by one.
- The password-reset forms (*Ξεχάσατε τον κωδικό;*) accept 5 requests a minute per computer. They give the same answer
  whether or not an e-mail has an account, and whether or not a user name exists, and in the same time: the e-mail is
  looked up and the link sent only after the answer has gone (a slow mail server cannot tell who has an account
  either; if it fails, the log says so).
- The password-reset link is always built from `APP_URL`, never from the address in the request. Each link works
  only for the account it was sent for (several accounts may share one e-mail: each gets its own link). A new password
  set this way signs the user out on every other computer.
- *Να με θυμάσαι* keeps a browser signed in for **30 days** (`AUTH_REMEMBER_DAYS`; `0` removes the box), not for
  ever: see [Configuration](configuration.md). The server counts the days from when the sign-in was remembered, so a
  copied cookie stops too. It ends earlier when the user signs out, the password changes or the user is deactivated.
  A browser remembered by an earlier version of the application, before the server counted the days, signs in once
  more.
- Inactive users (not *Ενεργός*) cannot sign in.
- **Registration** is open only on a new installation, for the first administrator. It closes when that
  administrator exists, and stays closed while any active administrator exists.
- Passwords are stored only as hashes. The history records that a password changed, never the password.
- **Two-step sign-in (optional).** When an administrator turns on *Ρυθμίσεις → Ασφάλεια σύνδεσης → Έλεγχος δύο
  βημάτων*, users can add a 6-digit code from a phone app after the password, and an administrator can require it per
  user (*Διαχείριση → Χρήστες*). A computer can be remembered for 5 days. The codes' keys are stored encrypted with
  `APP_KEY`; a lost phone is reset on *Χρήστες*, or for the only administrator with `users:reset-2fa`
  ([Command-line tools](commands.md#users)). Recommended for administrators, and for everyone if the application is
  reached from outside the office.

### Pages and cookies

- Every response carries security headers: `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`,
  `Referrer-Policy: same-origin`, and on the application's pages a `Permissions-Policy` that turns off the camera, the
  microphone, the location and payments. The files the web server sends by itself (styles, scripts, fonts, pictures,
  the manual's web pages) carry the first three too.
- Every page has a content rule (Content-Security-Policy): scripts, styles, pictures, fonts and requests only from
  this server.
- Cookies are encrypted, *HttpOnly* and *SameSite=Lax*. **Over HTTPS every cookie is also marked *Secure*** by itself,
  and the browser is told to keep using HTTPS for one year (HSTS). Over plain HTTP nothing of this is sent.
- A signed-in user's pages are marked *no-store*: the browser does not keep them, so after *Έξοδος* the Back button
  on a shared computer shows the sign-in page, not the previous user's protocols or printouts. Signing out also
  tells the browser to drop what it cached of this site (`Clear-Site-Data`; browsers act on it over HTTPS only).
- Error pages show technical details only to administrators; everyone else sees a code to look up in the log.
- `APP_DEBUG` is off unless `.env` says `true`.

### No requests to other sites

The pages load nothing from the internet: no fonts, styles or scripts from other sites. The HTML of incoming e-mails
is shown without its pictures and styles from the internet, so a sender cannot learn when or where an e-mail was
opened. No page sends anything to another site.

### Files

- Program and script files (`.exe`, `.bat`, `.js`, `.php`, `.html`, `.svg`, `.chm`, `.iso` and similar) are refused
  as attachments, also when hidden behind a second extension, a space or dot at the end, or renamed.
- Attachment files are kept outside the web server's folder. They are given only after a check that the user may see
  that protocol, and they are never shown as a web page.
- Word files that link to other files or to web addresses are previewed without those pictures.
- A file that is small but unpacks to a huge size (an «archive bomb») is not previewed or stamped; the old stamp
  program gets at most 30 seconds. Only signed-in users who may write upload files, at most 20 uploads a minute (one upload carries up to 20 files
  and 64 MB together).
- An e-mail larger than 48 MB is not downloaded into the inbox: it shows its sender and subject with a note to open it
  in webmail. The inbox downloads large e-mails a few at a time, so they cannot stop it for everybody.

### The history of actions

*Ιστορικό ενεργειών* records who did what, when and from which computer: protocols, attachments, assignments,
folders, users, settings, sign-ins (also failed ones), downloads. The application can only **add** entries: nobody can
change or delete one from the application. Old entries leave only through `AUDIT_KEEP_DAYS`
([Configuration](configuration.md)).

### The server's names

The application answers only to the names it is told it has: the name in `APP_URL`, the names in `APP_EXTRA_HOSTS`
and the server's own `localhost` / `127.0.0.1` (the port does not matter). Any other name in the address gets
*400 Bad Request*, before any page or sign-in form. Without this, a page on the internet that an office user opens
could point a name of its own at the office server («DNS rebinding») and then read and use the application as a page
of its own site: try passwords from that user's PC, read every page that needs no sign-in. So list **every** address
the users type, the IP address and the name alike (see [In `.env`](#in-env)).

### The containers

Only `nginx` has a port open to the network (`APP_PORT`, default 80). The database (`db`) and PHP (`app`) can be
reached only by the other containers.

## What the operator must do

### In `.env`

- **`APP_URL` = the address the users type**, for example `http://192.168.1.10` or
  `https://protocol.school.example`. A wrong value sends wrong links in password-reset e-mails.
- **`APP_EXTRA_HOSTS` = the other names the users type** for the server, separated by commas: if some PCs open
  `http://192.168.1.10` and others `http://protocol.school.local` (or the PC's Windows name), one goes in `APP_URL` and
  the others here. A name in neither gets *400 Bad Request* ([The server's names](#the-servers-names)). After the
  switch, open the application from a PC the way each user does.
- **`APP_DEBUG=false`.** With `true`, every error page shows technical details to everyone.
- **`APP_ENV=production`.**
- **Long random passwords** for `DB_PASSWORD` and `DB_ROOT_PASSWORD`, chosen before the first start.
- Keep `.env` private: it holds the database and mail passwords. Keep one copy in a safe place, off the PC.

After a change: `docker compose restart app scheduler`.

### The PC and the network

- Keep **Windows** and **Docker Desktop** updated. Take the security updates of the images every few months
  ([Updates](updates.md)).
- Open the port only to the office network: the Windows firewall rule for TCP 80 (or `APP_PORT`) only for
  *Private* networks. Do not forward the port from the office router to the internet.
- Lock the Windows session of the server when nobody is in front of it; give the Windows administrator's password
  only to the operator.
- Give the application's administrator role only to people who need it. Set users that leave as not *Ενεργός* in
  *Διαχείριση → Χρήστες*.

### Reaching it from outside the office (only if the owner decides so)

The application is built for the office network. If staff must sign in from home:

1. **Best: a VPN**, not an open port. The office router's VPN, or a VPN program on the server PC (for example
   WireGuard or Tailscale), lets the staff's computers join the office network; the application stays unreachable
   for everyone else, and nothing below is needed.
2. **Otherwise, HTTPS first, never plain HTTP over the internet.** Over HTTP every password and every page travels
   readable. Put a reverse proxy with a certificate in front of `nginx` (see [HTTPS](#https-optional) below; Caddy for Windows gets a
   free certificate by itself for a domain name that points to the office), and forward from the router **only port
   443, to the proxy**. Then `APP_URL=https://…`, `TRUSTED_PROXIES` = the proxy's address (not `*`), and the firewall
   rule for `APP_PORT` stays *Private* only.
3. **Check the addresses** (see below): sign in from two computers; *Ιστορικό ενεργειών* must show two different
   addresses. If every sign-in shows the same one, the counters per computer cannot tell visitors apart: set
   `LOGIN_MAX_PER_IP=0` until it is fixed (the counter per user name still works).
4. Strong passwords for everyone (at least 8 characters already; longer for administrators), and look at
   *Ιστορικό ενεργειών* → *Αποτυχημένη σύνδεση* / *Αναμονή σύνδεσης* now and then.

### The server's own limits

PHP runs 12 workers at a time; a request that takes more than 200 seconds is stopped (nginx waits 180). nginx runs
only the application's `index.php`, never another `.php` file, never serves hidden files (`.env`, `.git`) or anything
under `/tmp/`, and does not tell its version; PHP does not either. Nothing users send or e-mails bring is ever written
under `public/` (the folder the web server shows), and no folder there is opened for writing. These are part of the image and the shipped nginx configuration: nothing
to set.

### HTTPS (optional)

On the office network the application usually runs over plain HTTP. To use HTTPS, put a reverse proxy (a web server
with the certificate) in front of `nginx`. Then:

1. Set `APP_URL` to the `https://…` address.
2. The proxy must send the header `X-Forwarded-Proto: https` (most do by default).
3. Set `TRUSTED_PROXIES` in `.env` to the proxy's address as the application sees it, or a range that holds it. To
   find it: sign in once through the proxy with `TRUSTED_PROXIES` still empty, then look at the address of that
   *Σύνδεση* in *Ιστορικό ενεργειών* (for example `172.18.0.1`, then `172.16.0.0/12` covers it). `*` (any address) is
   **not accepted** any more: anyone could then name their own address and escape the sign-in counters. Without
   `TRUSTED_PROXIES` the application ignores the header, takes the pages for plain HTTP and builds `http://` links
   inside `https://` pages, which browsers block.
4. With `TRUSTED_PROXIES` set, `SESSION_SECURE_COOKIE` can stay empty (the application now sees HTTPS and marks the
   cookies *Secure* by itself); `true` also works.
5. Let the proxy answer only to that address, and let only the proxy reach the application's port. The name the
   proxy forwards (`X-Forwarded-Host`, else the `Host` it sends) must be `APP_URL`'s or in `APP_EXTRA_HOSTS`.
6. `docker compose restart app`.

If HTTPS reaches the application directly (no proxy), leave both empty: it is automatic.

### Backups off the PC

A backup on the same PC does not survive a broken disk, a theft or a virus. Let the application write its backups to
a folder off the PC (`OFFSITE_BACKUP_DIR`), and copy an `./ops.sh backup` to a disk kept elsewhere
([Backups and restore](backups-and-restore.md)). If others can reach that folder or disk (a NAS, a cloud-sync folder,
a USB disk that may be lost), have the full backups encrypted: `./ops.sh backup-key`, then *Ρυθμίσεις → Αντίγραφα
ασφαλείας → Κρυπτογράφηση των πλήρων αντιγράφων*; keep the key apart from the server and never on the backup disk. An
`./ops.sh backup` folder holds `.env` with every password: keep it private.

### Check from time to time

- *Διαχείριση → Χρήστες*: no administrator you do not know.
- *Διαχείριση → Ιστορικό ενεργειών*: many failed sign-ins for one user name.
- *Διαχείριση → Αρχεία καταγραφής*: repeated errors.

## See also

- [Configuration](configuration.md)
- [Updates](updates.md)
- [Backups and restore](backups-and-restore.md)
- [Administrator manual](../admin/index.md)

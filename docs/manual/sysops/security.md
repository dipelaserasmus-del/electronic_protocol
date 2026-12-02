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
- The password-reset forms (*Ξεχάσατε τον κωδικό;*) accept 5 requests a minute per computer. They give the same answer
  whether or not an e-mail has an account, and whether or not a user name exists.
- The password-reset link is always built from `APP_URL`, never from the address in the request. Each link works
  only for the account it was sent for (several accounts may share one e-mail: each gets its own link). A new password
  set this way signs the user out on every other computer.
- Inactive users (not *Ενεργός*) cannot sign in.
- **Registration** is open only on a new installation, for the first administrator. It closes when that
  administrator exists, and stays closed while any active administrator exists.
- Passwords are stored only as hashes. The history records that a password changed, never the password.

### Pages and cookies

- Every response carries security headers: `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`,
  `Referrer-Policy: same-origin`, and a `Permissions-Policy` that turns off the camera, the microphone, the location
  and payments.
- Every page has a content rule (Content-Security-Policy): scripts, styles, pictures, fonts and requests only from
  this server.
- Cookies are encrypted, *HttpOnly* and *SameSite=Lax*. **Over HTTPS every cookie is also marked *Secure*** by itself,
  and the browser is told to keep using HTTPS for one year (HSTS). Over plain HTTP nothing of this is sent.
- Error pages show technical details only to administrators; everyone else sees a code to look up in the log.
- `APP_DEBUG` is off unless `.env` says `true`.

### No requests to other sites

The pages load nothing from the internet: no fonts, styles or scripts from other sites. The HTML of incoming e-mails
is shown without its pictures and styles from the internet, so a sender cannot learn when or where an e-mail was
opened. The only outside link is the original author's donation button on the page *Σχετικά*.

### Files

- Program and script files (`.exe`, `.bat`, `.js`, `.php`, `.html`, `.svg`, `.chm`, `.iso` and similar) are refused
  as attachments, also when hidden behind a second extension, a space or dot at the end, or renamed.
- Attachment files are kept outside the web server's folder. They are given only after a check that the user may see
  that protocol, and they are never shown as a web page.
- Word files that link to other files or to web addresses are previewed without those pictures.
- A file that is small but unpacks to a huge size (an «archive bomb») is not previewed or stamped; the old stamp
  program gets at most 30 seconds. Only signed-in users who may write upload files, at most 20 a minute.
- An e-mail larger than 48 MB is not downloaded into the inbox: it shows its sender and subject with a note to open it
  in webmail. The inbox downloads large e-mails a few at a time, so they cannot stop it for everybody.

### The history of actions

*Ιστορικό ενεργειών* records who did what, when and from which computer: protocols, attachments, assignments,
folders, users, settings, sign-ins (also failed ones), downloads. The application can only **add** entries: nobody can
change or delete one from the application. Old entries leave only through `AUDIT_KEEP_DAYS`
([Configuration](configuration.md)).

### The containers

Only `nginx` has a port open to the network (`APP_PORT`, default 80). The database (`db`) and PHP (`app`) can be
reached only by the other containers.

## What the operator must do

### In `.env`

- **`APP_URL` = the address the users type**, for example `http://192.168.1.10` or
  `https://protocol.school.example`. A wrong value sends wrong links in password-reset e-mails.
- **`APP_DEBUG=false`.** With `true`, every error page shows technical details to everyone.
- **`APP_ENV=production`.**
- **Long random passwords** for `DB_PASSWORD` and `DB_ROOT_PASSWORD`, chosen before the first start.
- Keep `.env` private: it holds the database and mail passwords. Keep one copy in a safe place, off the PC.

After a change: `docker compose restart app`.

### The PC and the network

- Keep **Windows** and **Docker Desktop** updated. Take the security updates of the images every few months
  ([Updates](updates.md)).
- Open the port only to the office network: the Windows firewall rule for TCP 80 (or `APP_PORT`) only for
  *Private* networks. Do not forward the port from the office router to the internet.
- Lock the Windows session of the server when nobody is in front of it; give the Windows administrator's password
  only to the operator.
- Give the application's administrator role only to people who need it. Set users that leave as not *Ενεργός* in
  *Διαχείριση → Χρήστες*.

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
5. Let the proxy answer only to that address, and let only the proxy reach the application's port.
6. `docker compose restart app`.

If HTTPS reaches the application directly (no proxy), leave both empty: it is automatic.

### Backups off the PC

A backup on the same PC does not survive a broken disk, a theft or a virus. Copy the database backups **and** the
attachment files (`storage/app`) to a disk outside the PC every week, and keep that disk in a safe place
([Backups and restore](backups-and-restore.md)).

### Check from time to time

- *Διαχείριση → Χρήστες*: no administrator you do not know.
- *Διαχείριση → Ιστορικό ενεργειών*: many failed sign-ins for one user name.
- *Διαχείριση → Αρχεία καταγραφής*: repeated errors.

## See also

- [Configuration](configuration.md)
- [Updates](updates.md)
- [Backups and restore](backups-and-restore.md)
- [Administrator manual](../admin/index.md)

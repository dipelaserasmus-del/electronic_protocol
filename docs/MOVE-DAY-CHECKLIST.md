# The day of the move: checklist

To print and tick by hand. The full explanation of each step: [DEPLOYMENT.md](DEPLOYMENT.md) §5–§7 and the system
operator's manual, [Move from the old version](manual/sysops/moving-from-the-old-version.md). For a server where the
rehearsal on port 8090 was done (DEPLOYMENT.md §2), with `./ops.sh import-old`.

Time: **about 2 hours**, outside office hours. From the export (step 3) until the switch (step 9) nobody registers
on the old version.

Date: ____________ Start: ______ Users told: ☐

## Before the day

- [ ] The backup times (owner's step 271): daily **19:00**, full **19:30** (the first full backup took about 30 minutes) ☐ or: daily ______ full ______
- [ ] The stamp on the server: `local-data/stamp/template.json` (+ `emblem.png`) in `~/electronic_protocol`
- [ ] The addresses the users type, from the old shortcuts on 2–3 office PCs:
  name **protokollo.local** other name ______________ IP ______________
  a path after the name (e.g. `/…/public`)? ☐ no ☐ yes: shortcuts to replace on the day
- [ ] At hand: the Windows administrator's password, my own sign-in for the application, a USB disk

## A. The old version: stop, export

- [ ] **1.** Everyone has stopped. XAMPP stays **on** (phpMyAdmin needs it).
- [ ] **2.** The new version up to date (Ubuntu window):
  ```
  cd ~/electronic_protocol && ./ops.sh update
  ```
- [ ] **3.** `http://localhost/phpmyadmin` → the database → *Export* → *Quick*, *SQL* → saved as
  `C:\move\protocol.sql`. Time: ______ — **from now on nobody registers on the old version.**

## B. Into the new version (still on port 8090)

- [ ] **4a.** If senders were listed on this version (*Ρυθμίσεις → Ονομασίες αποστολέων*): *Λήψη CSV* first; the import empties the list ☐
  The same for *Επαφές*, if it was turned on: *Λήψη → CSV* ☐
- [ ] **4.** The import (type `yes`; the file copy is the slowest part):
  ```
  ./ops.sh import-old /mnt/c/move/protocol.sql /mnt/c/electronic_protocol/storage/app
  ```
  Ends with `Done.` ☐ «PDFs whose old stamp is taken out: 0» ☐
  If it stops: note the last lines; the old version is untouched (way back: switch nothing, start using it again).

## C. Checks (in the browser, still on port 8090)

- [ ] **5.** *Χρήστες*: no unknown administrator ☐ everyone who works *Ενεργός* ☐ *Υπεύθυνος Πρωτοκόλλου* given ☐
  *Λίστα*: today's newest protocols ☐ two or three attachments open ☐
- [ ] **6.** *Ρυθμίσεις* (the import brought the old database's settings):
  - *Αντίγραφα ασφαλείας*: folder `/mnt/offsite` ☐ daily on ☐ *Προγραμματισμένο πλήρες αντίγραφο* on ☐
    the times of step 271 ☐ *Ωράριο λειτουργίας* ☐
  - *Αρίθμηση και έλεγχοι → Αριθμός πρωτοκόλλου για ξεκίνημα* ☐ *Κάδος* (days) ☐
  - **Moving in January, or later in the new year:** *Ενεργό έτος πρωτοκόλλησης* = the new year ☐ and
    *Αριθμός πρωτοκόλλου για ξεκίνημα* empty, or this year's own first number ☐
  - *Λογαριασμός εισερχομένων* ☐ *Φάκελος εισερχομένων* ☐ → *Εισερχόμενα* shows today's e-mails ☐
  - the three settings for a mail server that does not answer: **off** for now (on after the switch, if wanted)
  - *Ονομασίες αποστολέων* → *Πολλοί μαζί* → *Άνοιγμα CSV*: the list of 4a back ☐ *Επαφές* (turn the setting on again) → *Εισαγωγή πολλών* ☐
- [ ] **7.** *Αντίγραφα ασφαλείας → Πλήρες αντίγραφο τώρα* (runs in the background; go on), later *Έλεγχος* →
  *εντάξει* ☐
- [ ] **8.** A test protocol with a PDF, **no e-mail recipient** (or a real receipt goes out); the stamp looks
  right ☐ then *Διαγραφή* ☐

## D. The switch: old off, new on port 80

- [ ] **9.** *XAMPP Control Panel*: *Stop* Apache and MySQL ☐ *Config → Autostart*: both unticked ☐
  (do **not** uninstall XAMPP: it is the way back)
- [ ] **10.** In `.env` (`nano .env`):
  ```
  APP_PORT=80
  APP_URL=http://protokollo.local
  APP_EXTRA_HOSTS=<every other name and the IP, with commas>
  ```
  then:
  ```
  docker compose up -d
  ```
- [ ] **11.** The firewall, in **PowerShell as administrator** (right-click → *Run as administrator*):
  ```
  New-NetFirewallRule -DisplayName "Electronic Protocol (HTTP 80)" -Direction Inbound -Protocol TCP -LocalPort 80 -Action Allow -Profile Private
  ```
  and the rehearsal's rule for port 8090 switched off:
  ```
  Get-NetFirewallPortFilter | Where-Object LocalPort -eq 8090 | Get-NetFirewallRule | Disable-NetFirewallRule
  ```
  Check (one rule for 80, enabled; the 8090 one `False`):
  ```
  Get-NetFirewallPortFilter | Where-Object { $_.LocalPort -in 80, 8090 } | Get-NetFirewallRule | Format-Table DisplayName, Enabled, Profile
  ```
  The network must be *Private* (*Settings → Network & internet → the connection*), or the rule lets nothing in.
- [ ] **12.** From **another office PC**, each address opens the sign-in page: name ☐ other name ☐ IP ☐
  *400 Bad Request* = that name is missing from `APP_EXTRA_HOSTS`: add it, `docker compose restart app`.
- [ ] **13.** Signed in from two PCs → *Διαχείριση → Ιστορικό ενεργειών*, the two *Σύνδεση* lines show two different
  addresses ☐ (the same one, e.g. `172.18.0.1`: `LOGIN_MAX_PER_IP=0` in `.env`, `docker compose restart app`)
- [ ] **14.** Users told: same user names and passwords, new sign-in page ☐ shortcuts replaced (if they had a path) ☐
  Open at: ______

## E. After

- [ ] The same evening: `./ops.sh status` shows the full backup of step 7 as checked ☐
  USB copy: `./ops.sh backup /mnt/<usb letter>` ☐
- [ ] The next morning: the daily backup's e-mail arrived ☐ `docker compose logs --tail 20 scheduler` clean ☐
- [ ] **Moved before New Year?** On 1 January, or before the first protocol of the year: *Ρυθμίσεις → Αρίθμηση και έλεγχοι →
  Ενεργό έτος πρωτοκόλλησης* = the new year, so the numbers start again from 1 ☐
- [ ] The unused accounts made inactive (*Χρήστες*), when convenient: only after the move, the import brings the old users ☐
- [ ] The first days: if something stops the work, the way back to the old version with the latest data:
  `./ops.sh export-old`, then [back-to-the-old-version.md](manual/sysops/back-to-the-old-version.md).

Notes:

&nbsp;

&nbsp;

&nbsp;

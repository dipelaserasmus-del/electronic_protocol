# Settings

The page *Ρυθμίσεις* is where you choose how the application works for every user: numbering, rights, files and
e-mail.

Open it from the user menu: *Διαχείριση* → *Ρυθμίσεις*.

![The page Ρυθμίσεις, section Υπηρεσία/Οργανισμός](../img/admin-settings.png)

## How the page works

- On the left is the list of sections: first *Υπηρεσία/Οργανισμός*, *Λογότυπο και banner* and *Ασφάλεια σύνδεσης*,
  then the groups *Πρωτόκολλο*, *Αρχεία* and *E-mail*. Click a section to show it on the right.
- Three sections are pages of their own: *Λογότυπο και banner* ([Logo and banner](branding.md)), *Έντυπη σφραγίδα*
  ([The file stamp](stamp.md)) and, under its settings, *Προτεινόμενος φάκελος* ([Suggested folder](folder-suggestions.md)).
  Each has its own buttons.
- Each setting has a short line under it. The ⓘ next to its name gives a longer explanation.
- *Αποθήκευση* saves only the section that you see. If a value is wrong, it is shown in red at its field and **nothing**
  of that section is saved. Correct it and save again.
- A saved change applies at once, for everyone, from their next page.
- A switch is either on or off. A number field that you leave empty takes the default written below.
- Every change is recorded in [Action history](history.md), with the old and the new value.

## Υπηρεσία/Οργανισμός

| Setting | What it does | Default |
|---|---|---|
| *Όνομα υπηρεσίας / σχολείου* | The name of your school or office. It appears under the application's name at the top of every page and on the sign-in page, on printouts, in the Excel file, on receipts, in assignment e-mails and in the stamp of attached files. Required. | «Όνομα Σχολείου» |
| *Λογότυπο και banner της υπηρεσίας* | On: the logo of your office at the top left of every page, and the office's banner above the sign-in form. Off: only the application's name (also on the sign-in page). To put your own pictures: [Logo and banner](branding.md). | On |
| *Χρώμα της πάνω μπάρας στις οθόνες της εφαρμογής* | The colour of the top bar, for everyone. Write a colour code such as `#1f4e79` or an English colour name such as `darkgreen`, or choose the colour in the box beside the field. Useful to tell a test copy apart from the real one. A name that the browser does not know shows the default blue. | Empty: the application's blue |

## Λογότυπο και banner

No settings: your own logo and banner. See [Logo and banner](branding.md).

## Ασφάλεια σύνδεσης

| Setting | What it does | Default |
|---|---|---|
| *Έλεγχος δύο βημάτων (κωδικός από εφαρμογή στο κινητό)* | On: after the password, a 6-digit code from an app on the phone (Authy, Google or Microsoft Authenticator) is asked of every user who has set it up, or for whom you required it on [Users](users.md#a-code-from-the-phone-έλεγχος-δύο-βημάτων). Every user may set it up from the user menu (*Έλεγχος δύο βημάτων…*). A computer can be remembered for 5 days. Off: no code is asked of anyone; what users set up is kept for when you turn it on again. | Off |

## Πρωτόκολλο → Αρίθμηση και έλεγχοι

| Setting | What it does | Default |
|---|---|---|
| *Ενεργό έτος πρωτοκόλλησης* | The year of new protocols. Each new protocol takes this year and the next number of this year; a year with no protocols starts at 1. **In January, write the new year.** Until you do, everyone who opens *Νέο* sees a banner saying so (red when saving will be refused). If you leave it empty, the year is the current year, but the numbering never starts again from 1. It is also the default year of the search and of printing. | The year of installation |
| *Αριθμός πρωτοκόλλου για ξεκίνημα* | Two uses. 1) The number of the very first protocol, only when there is no protocol at all, of any year. 2) In the current year, numbers below it are never reported as missing (for example, when this year's numbering continues from a paper book). Empty or 0 means 1. | 0 |
| *Έλεγχος κενών αριθμών και ασυνεχειών για το τελευταίο διάστημα* | How far back the checks look: a number and, beside it, *ημέρες*, *εβδομάδες* or *μήνες*. It is the period of the missing numbers (on the *Λίστα*, a yellow band *Κενά στην αρίθμηση* and green «ΚΕΝΟ» rows, for administrators and protocol managers), of the findings counted in the yellow band (*Έλεγχοι: N ευρήματα …*), and the period the page *Έλεγχοι* opens with. At most 730 days, 104 weeks or 24 months. | Empty: 6 months |

The last two settings are in one frame, *Αρχή αρίθμησης και κενοί αριθμοί*, because they work together: the check
starts at the larger of the two numbers and goes up to the last number of the year.

**Important:** if *Έλεγχοι-περιορισμοί καταχώρισης* is on and the active year is not the current year, **no new
protocol can be saved**, from the form or from the Inbox, until you correct the year.

## Πρωτόκολλο → Λίστες και αναζήτηση

| Setting | What it does | Default |
|---|---|---|
| *Αυτόματη ανανέωση της λίστας πρωτοκόλλων ανά Ν λεπτά* | The protocol list reloads by itself every N minutes, for everyone. 0 turns it off. A decimal number is written with a dot: `0.5` is every 30 seconds. | 5 |
| *Αριθμός πρωτοκόλλων που εμφανίζονται ανά σελίδα* | Rows per page of the protocol list (not of the search or the Inbox). From 5 to 1000. | 25 |
| *Αριθμός αποτελεσμάτων αναζήτησης ανά σελίδα* | Rows per page of the search results. It is not a limit: every result can be reached, page by page. | Empty: 30 |

## Πρωτόκολλο → Καταχώριση

| Setting | What it does | Default |
|---|---|---|
| *Έλεγχοι-περιορισμοί καταχώρισης* | On: every save is checked. A subject is required (a **new** protocol always needs one, even with the checks off; to reserve a number, type «ΕΛΕΥΘΕΡΟ» as the subject); the incoming and outgoing fields must be complete together; a new protocol must have the current year; administrators and protocol managers (*Υπεύθυνος Πρωτοκόλλου*) cannot choose the number or the year, cannot delete protocols, and change the date only with *Δικαίωμα τροποποίησης ημερομηνίας*. Off: none of these checks. An administrator or a protocol manager can then type the number, year and date, delete a protocol, and register a missing number from the list: this switch gives the protocol manager these rights exactly as it gives them to you. | On |
| *Σχετικοί αριθμοί και στα δύο πρωτόκολλα* | When a protocol is saved with a number such as `125/2026` in its *Σχετικοί αριθμοί*, protocol 125/2026 also gets this protocol's number in its own *Σχετικοί αριθμοί*. Write several numbers separated by commas. Nothing is written if the other protocol's field would pass 255 characters. | Off |

**For older protocols.** While *Σχετικοί αριθμοί και στα δύο πρωτόκολλα* is saved on, the button *Εφαρμογή και στα
υπάρχοντα πρωτόκολλα…* appears under it.

1. Click it. The page counts how many protocols would change, and how many numbers each would get.
2. Read the text. Only numbers written as number/year count. What is already written stays; the new numbers go at the
   end. Protocols in the trash do not change. No e-mail is sent.
3. Click *Εφαρμογή σε N* to apply, or *Άκυρο*.

**Suggestions while typing.** The frame *Προτάσεις κατά την πληκτρολόγηση* holds two settings. While a user types in
*Τόπος έκδοσης*, *Αρχή έκδοσης*, *Παραλήπτης* and *Απευθύνεται σε*, the field offers the values written most often in
recent protocols that this user may see.

| Setting | What it does | Default |
|---|---|---|
| *Προτάσεις: από πόσα πρόσφατα πρωτόκολλα* | The suggestions come from the latest N protocols. More gives more and older values, but the page opens more slowly. | Empty: 1000 |
| *Προτάσεις: πόσες τιμές ανά πεδίο* | Each field offers its N most used values, in alphabetical order. | Empty: 50 |

## Πρωτόκολλο → Προτεινόμενος φάκελος

| Setting | What it does | Default |
|---|---|---|
| *Προτεινόμενος φάκελος κατά την καταχώριση* | Whether a folder is suggested when registering: off, only from rules, or from rules and from learning. | *Ανενεργό* |
| *Ελάχιστη βεβαιότητα της εκμάθησης (%)* | A learned suggestion is shown only when the application is at least this sure. | Empty: 70 |
| *Εκμάθηση σε κάθε καταχώριση* | Each new protocol with a folder is added at once to what was learned. | Off |

Under these settings, in the same section: the state, *Εκμάθηση* and *Κανόνες*. See [Suggested folder](folder-suggestions.md).

## Πρωτόκολλο → Ονομασίες αποστολέων

No settings: the list of senders with their proper names. See [Senders' names](sender-names.md).

## Πρωτόκολλο → Δικαιώματα

| Setting | What it does | Default |
|---|---|---|
| *Δικαιώματα τροποποίησης πρωτοκόλλων* | Who among writers and assigners may change an existing protocol: *Κανένας* (nobody), *Μόνο όποιος το καταχώρισε* (only the protocols they registered), or *Όλοι οι Συγγραφείς και Αναθέτοντες* (all the protocols they can see). Administrators and protocol managers always may; readers never. | *Μόνο όποιος το καταχώρισε* |
| *Χρονικό όριο που επιτρέπεται η τροποποίηση πρωτοκόλλου* | How long after its registration or its last change a protocol may still be changed by writers and assigners: a number and, beside it, *λεπτά*, *ώρες* or *ημέρες* (at most a year: 525600 λεπτά, 8760 ώρες or 365 ημέρες). After that, it is locked for them (not for administrators and protocol managers). The form shows the time left. Empty or 0: no limit. | 10 λεπτά |
| *Δικαίωμα τροποποίησης ημερομηνίας πρωτοκόλλων* | On: writers, assigners, protocol managers and administrators may set the protocol date. Off: a new protocol gets today's date. A protocol registered from the Inbox always gets today's date. | Off |
| *Περιορισμός λίστας* | On: writers and readers see only the protocols they registered or that were assigned to them, everywhere (list, search, links to files). The *Εκτύπωση* menu is hidden from them. Administrators, protocol managers and assigners always see everything. | Off |
| *Ελεύθερη επιλογή χρόνου διατήρησης* | On: when a file is added, its retention (*Διατήρηση*) is suggested by the folder and the user may change it. Off: the field is locked and the folder's retention is always used. Files already added keep theirs. | On |

Exceptions to the rights, whatever the settings: a protocol without a subject is open to every writer and assigner,
and a user assigned for Διεκπεραίωση may fill in the outgoing part and the completion date until that date is set.
The assignment only adds these: a writer who registered the protocol, or every writer with *Όλοι οι Συγγραφείς και
Αναθέτοντες*, still changes the rest of it.

## Αρχεία → Συνημμένα

| Setting | What it does | Default |
|---|---|---|
| *Ηλεκτρονική-έντυπη σφραγίδα στα συνημμένα (αρχική επιλογή)* | The starting choice of the button «Με σφραγίδα» for users who never chose. Each user's own choice always wins. See [The file stamp](stamp.md). | Off |
| *Διεύθυνση Διαύγειας* | The web address in front of an ΑΔΑ. With it, an ΑΔΑ becomes a link in the list and in the protocol form. End it with `/`. Empty: no link. | `http://static.diavgeia.gov.gr/doc/` |
| *Τα συνημμένα αρχεία EML ή HTML να εμφανίζονται πρώτα στη λίστα πρωτοκόλλων* | On the *Λίστα* only: the file of a registered e-mail is shown before the other files (on) or after them (off). | Off |
| *Μορφή αποθήκευσης των αρχείων email* | How an e-mail registered from the Inbox is kept with its protocol: *αρχείο e-mail eml* (the message exactly as received) or *σελίδα html* (a page with its text). Only new registrations. | *αρχείο e-mail eml* |

## Αρχεία → Έντυπη σφραγίδα

No settings: the design of the stamp on attached files. See [The file stamp](stamp.md).

## Αρχεία → Κάδος

| Setting | What it does | Default |
|---|---|---|
| *Αυτόματη εκκαθάριση του κάδου μετά από Ν ημέρες* | Deleted attachments and protocols wait in the trash for N days, and then are deleted for good. The check runs once a day. 0: they stay until you delete them. A change applies also to what is already in the trash. | Empty: 30 |

See [The trash](trash.md).

<a id="backups"></a>
## Αρχεία → Αντίγραφα ασφαλείας

The section is in four parts, each under a line: the daily backups, the full backups, what serves both, and the
working hours.

**Έντυπα ημερήσια αντίγραφα.** The yellow note above them says what the backups page says: *Προσοχή! Μόνο για αναφορά
και εκτύπωση. Δεν χρησιμοποιούνται για επαναφορά συστήματος.* They hold no database; the application is restored from
the full backups.

| Setting | What it does | Default |
|---|---|---|
| *Ημερήσιο αντίγραφο ασφαλείας* | Every day one `.zip` with the protocols registered, changed or deleted since the previous one (a CSV with all their fields) and their attached files. | Off |
| *Ώρα του ημερήσιου αντιγράφου* | When it is made, every half hour from 12:00 to 23:30. What is registered later goes into the next day's backup. If the server is off at that time, the backup is made when it is on again, after the [working hours](#working-hours). | 20:00 |
| *Διατήρηση των ημερήσιων αντιγράφων για Ν ημέρες* | Older archives are deleted (also from your folder). 0: kept for ever. | Empty: 90 |

**Πλήρη αντίγραφα.**

| Setting | What it does | Default |
|---|---|---|
| *Προγραμματισμένο πλήρες αντίγραφο* | Every day a full backup (the whole database and every file); the tiers below decide which are kept. | Off |
| *Ώρα του πλήρους αντιγράφου* | When it is made, every half hour from 12:00 to 23:30. If the server is off then, it is made when it is on again, after the [working hours](#working-hours); if the next one is due within 12 hours, outside the working hours (the server back on in the morning), that evening's one covers it. | 21:00 |
| *Διατήρηση: ημερήσια / εβδομαδιαία / μηνιαία / ετήσια πλήρη αντίγραφα* | How many days, weeks, months and years keep a full backup (the newest of each). | Empty: 7, 4, 12, for ever |
| *Αρχείο κάθε έτους που κλείνει* | When a protocol year closes, one archive of it (its files and the database) that opens without the application. Made once. | Off |
| *Κρυπτογράφηση των πλήρων αντιγράφων* | New full backups and year archives are written encrypted, for a backup folder others can reach. **Without the key nobody can read them, not even to restore them.** The key is on the server (`.env`), made by the system operator with `./ops.sh backup-key`; its help shows the key's fingerprint, or what is missing (then it cannot be turned on). The daily backups are not encrypted. See [Encryption](backups.md#encryption). | Off |
| *Μηνιαία δοκιμαστική επαναφορά* | On the first Sunday of each month the newest full backup is loaded into a separate test database and checked; the application does not change. An e-mail 3 days before; a missed one runs as soon as the server is on again, outside the working hours. See [Test restores](backups.md#test-restores). | Off |
| *Ώρα της δοκιμαστικής επαναφοράς* | When the monthly test runs, every half hour from 12:00 to 23:30. | 23:00 |

**Και για τα δύο.**

| Setting | What it does | Default |
|---|---|---|
| *Φάκελος για τα αντίγραφα* | Where the daily and the full backups go (the full ones in its subfolder `full-backups`), as the server sees it (e.g. `/mnt/offsite`: ask the system operator). Checked when you save. If it is not available at the time, a daily archive goes to the application's folder and a full backup fails; you are told either way. | Empty: the application's folder |
| *Ειδοποίηση των Διαχειριστών με e-mail* | For the daily and the full backups and the year archives: *Για κάθε αντίγραφο* or *Μόνο για σφάλματα*. To the e-mail address of every active administrator who has not turned them off (⚙ of *Αντίγραφα ασφαλείας*), and of `BACKUP_NOTIFY_EMAILS` (the system operator). | *Για κάθε αντίγραφο* |

<a id="working-hours"></a>
**Ωράριο λειτουργίας.** The blue note above them says what they are for. During the working hours, and in the hour
before they begin, the application starts **none** of its scheduled jobs: the daily and the full backup, the monthly
test restore, and the clean-ups of the trash, the audit log and the log files. So the server stays quick for the users.
A job that falls in them, or one missed while the server was off (a power cut at night), is made when they end, not
when the server comes on in the morning. What you ask for yourself with the *… τώρα* buttons of
[Backups](backups.md) runs at once, also during the working hours.

| Setting | What it does | Default |
|---|---|---|
| *Εργάσιμες μέρες* | The days with working hours: a button for each day, Δε to Κυ. None chosen: no working hours, every job at its own time. | Monday to Friday |
| *Ωράριο: από* | When the users start. Jobs do not start from an hour before (with 07:00, from 06:00). | 07:00 |
| *Ωράριο: έως* | When the last user leaves; the jobs that waited are made from then. An end before the start means hours past midnight. | 17:00 |

<a id="one-after-the-other"></a>
**One after the other.** The scheduled jobs never run at the same time. When several wait (the server was off at
their times, or the working hours held them back), they run in this order, each when the one before has finished:
the daily backup, the full backup, the test restore, then the clean-ups. So a long full backup only delays the
daily backup of that evening; it is not «not made».

**A server switched off every evening.** Choose times when the server is on and outside the working hours. For
example, with working hours 07:00–19:00 and the server switched off at 21:00, nothing may start before 19:00 and
everything must finish before 21:00: *Ώρα του ημερήσιου αντιγράφου* 19:00, *Ώρα του πλήρους αντιγράφου* 19:30 (a
missed test restore follows them by itself). A full backup still running when the server switches off is cut off and
tried again the next evening; when two in a row were cut off, the red message on every page says so. Then choose an
earlier time, or ask the system operator to switch the server off later
([Switching the server off at night](../sysops/daily-operation.md#switching-the-server-off-at-night)).

![Ωράριο λειτουργίας in the section Αντίγραφα ασφαλείας of Ρυθμίσεις](../img/admin-settings-working-hours.png)

<a id="free-space"></a>
**Ελεύθερος χώρος.** The limits of the messages about the drives' free space, measured on the server and shown on
[Backups](backups.md#space). A message also comes when a drive has less room than the application needs there
(twice the database, the attachments of a month, three backups), whatever its percent.

| Setting | What it does | Default |
|---|---|---|
| *Προειδοποίηση κάτω από (% ελεύθερο)* | A yellow message to the administrators when a drive with the application's data has less free space. | 20 |
| *Κόκκινο μήνυμα κάτω από (% ελεύθερο)* | A red message below this, or below half of the room the application needs. | 10 |

![The section Αντίγραφα ασφαλείας of Ρυθμίσεις](../img/admin-settings-backups.png)

See [Backups](backups.md): [full backups](backups.md#full-backups), [daily backups](backups.md#daily-backups).

<a id="archive"></a>
## Αρχεία → Αρχείο παλαιών ετών (ΑΡΙΑΔΝΗ)

| Setting | What it does | Default |
|---|---|---|
| *Διεύθυνση της ΑΡΙΑΔΝΗΣ* | The address where ΑΡΙΑΔΝΗ, the archive of old years, opens, e.g. `http://192.168.1.10:8088` (the system operator gives it). A protocol number of a year moved to the archive then opens there («Άνοιγμα στην ΑΡΙΑΔΝΗ»), for every user. Only an `http://` or `https://` address. Kept as it is when a backup is restored. | Empty: the page only says the year is in the archive |
| *Αναζήτηση και στην ΑΡΙΑΔΝΗ* | The search results also say how many protocols ΑΡΙΑΔΝΗ finds in the years moved to the archive, with the button *Αναζήτηση στην ΑΡΙΑΔΝΗ* for the same search there (in a new tab). For every user, also users who see only some protocols: ΑΡΙΑΔΝΗ is read by everyone, with no sign-in. Needs the address above. The application asks ΑΡΙΑΔΝΗ only for counts per year and waits at most a second; if ΑΡΙΑΔΝΗ does not answer, the search works as always, without the box. Some searches give no box (assignment, registered by, pending, a protocol number, a year still in the application, …): see [Search](../user/search.md#ariadne). Kept as it is when a backup is restored. If the box never appears, the server may not reach the address: ask the system operator ([ΑΡΙΑΔΝΗ's address](../sysops/old-years-archive.md#ariadnes-address)). | Off |

![The section Αρχείο παλαιών ετών (ΑΡΙΑΔΝΗ) of Ρυθμίσεις](../img/admin-settings-archive.png)

See [Old years (ΑΡΙΑΔΝΗ)](old-years.md).

## E-mail

The first three sections are explained, with the tasks they serve, in [Inbox and e-mail](inbox-and-mail.md).

| Section | Setting | Default |
|---|---|---|
| *Λογαριασμός εισερχομένων* | *Λογαριασμός εισερχομένων*: the mail account that the Inbox reads. Empty (—): no Inbox for anyone, administrators included. | The main account that the system operator set up |
| *Λογαριασμός εισερχομένων* | *Φάκελος εισερχομένων*: the folder of that account that every user's Inbox reads; the list comes from the mail server (*Ανανέωση λίστας* reads it again). See [Inbox and e-mail](inbox-and-mail.md#choose-the-folder-of-the-inbox). | *INBOX (προεπιλογή)* |
| *Λογαριασμός εισερχομένων* | *Χρήστες με δικαίωμα καταχώρισης email*: usernames that may use the Inbox. Empty: every administrator, protocol manager, assigner and writer. | Empty |
| *Εισερχόμενα* | *Να εμφανίζονται email των τελευταίων N ημερών* | 7 |
| *Εισερχόμενα* | *Αριθμός emails που να εμφανίζονται ανά σελίδα*: from 1 to 200. | 5 |
| *Εισερχόμενα* | *Ταξινόμηση email στα Εισερχόμενα*: *Νεότερα πρώτα* or *Παλαιότερα πρώτα*. | *Παλαιότερα πρώτα* |
| *Εισερχόμενα* | *Διακόσμηση των email (αρχική επιλογή) στη σελίδα των Εισερχομένων* | *Αεροπορικός φάκελος* |
| *Εισερχόμενα* | *Εποχικός στολισμός στα Εισερχόμενα και στη λίστα πρωτοκόλλων*: a small change to the inbox and the list at Christmas, Easter and in summer; each user can turn it off for themselves. | On |
| *Εισερχόμενα* | *Χρόνος αναμονής του διακομιστή email*: how long the Inbox waits for the mail server at each step (connecting, each reply): 30, 60 or 120 seconds. See [Inbox and e-mail](inbox-and-mail.md). | 60 seconds |
| *Εισερχόμενα* | *Λήψη όλων των email στο παρασκήνιο*: the Inbox opens also while the mail server does not answer. See [Inbox and e-mail](inbox-and-mail.md). | Off |
| *Εισερχόμενα* | *Καταχώριση χωρίς αναμονή του διακομιστή email*: an e-mail is registered at once and moved to its folder later, when the mail server answers. See [Inbox and e-mail](inbox-and-mail.md). | Off |
| *Ειδοποιήσεις* | *Αποστολή email σε όποιον ανατίθεται πρωτόκολλο* | Off |
| *Ειδοποιήσεις* | *Αποστολή απόδειξης για κάθε e-mail που καταχωρίζεται* | Off |
| *Ειδοποιήσεις* | *Αυτόματη αποστολή αργότερα, για τις αποδείξεις που δεν στάλθηκαν*: a receipt is sent by itself once the outgoing mail server answers. See [Inbox and e-mail](inbox-and-mail.md). | Off |
| *Επαφές και προώθηση* | *Επαφές και προώθηση e-mail*: *Κλειστό*, *Μόνο επαφές* (the page *Επαφές* for administrators; nothing is sent), or *Επαφές και προώθηση* (e-mails can also be sent on to them). If e-mails wait to be sent when you turn it off, the page asks whether to send or cancel them. See [Contacts and groups](contacts.md). | *Κλειστό* |
| *Επαφές και προώθηση* | *Χρόνος για «Αναίρεση» μιας προώθησης*: how long an e-mail waits before it is sent, so that a mistake can be taken back. This and the next two rows appear only with *Επαφές και προώθηση*. | 60 seconds |
| *Επαφές και προώθηση* | *Φάκελος απεσταλμένων*: where the copy of what is sent goes in the office's mailbox. Empty: the application finds it. | Empty |
| *Επαφές και προώθηση* | *Όρια αποστολής*: recipients in each message, per hour and per day, of them at other providers, and the size of a message. Keep them below what sch.gr allows, which is written under each one. | 50, 1000, 3000, 1500, 28 MB |

## Settings that are not on this page

Some values are set by the system operator in the server's configuration, not here: the time zone, the most rows in
one printout or Excel file, how long the action history is kept, and the mail accounts. See the
[system operator's manual](../sysops/index.md).

## See also

- [Users](users.md): the roles that the *Δικαιώματα* section talks about.
- [Folders and retention](folders.md): each folder's retention.
- [The file stamp](stamp.md): the design of the stamp.
- [Inbox and e-mail](inbox-and-mail.md)
- [Administrator's manual](index.md)

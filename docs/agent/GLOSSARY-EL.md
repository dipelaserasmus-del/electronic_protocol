# Glossary and style guide for the Greek manual (GR01)

Last update: 2026-12-17 14:20 (the page sysops/cheat-sheet.md); 2026-12-16 14:10 (P23: the page sysops/remote-terminal.md); 2026-12-15 15:20 (P20: the page sysops/lan-names.md); 2026-12-10 09:42 (GR01: first version, checked against the code)

The words and the style of the Greek edition of the manual (`docs/manual/el/`). Use it for every change of a Greek page
(the `update-manual` skill), and check a page with `python3 tools/manual_parity.py <page>` (e.g. `user/search.md`).

This is the only reference for every translator of `docs/manual/` → `docs/manual/el/`. If a page needs a term that is missing here, use the word the application shows on its screens: grep `resources/views`, `app/Livewire`, `app/Support/SettingsCatalog.php`, `app/Support/Navigation.php`, `app/Support/AuditPresenter.php`. Then report the term so it can be added. Do not make up a synonym.

**What decides the word, in order:**
1. The application's own label or message, copied exactly.
2. This glossary.
3. Plain modern Greek as an office in a Greek public service writes it.

**Verified against the code (2026-12-10).** Where the two drafts disagreed, the code decided:
- The app writes «καταχώριση» 32 times and «καταχώρηση» 0 times.
- It says «υπεύθυνος του διακομιστή» 16 times.
- «ημερομηνία πρωτοκόλλου» appears in app messages (`ProtocolWriter.php:658`, a setting label in `admin/settings.md`). The field itself is *Ημερομηνία παραλαβής*.
- «φυλλομετρητής» is the app's word for browser (`vendor/notifications/email.blade.php:153`, `archive/readme.blade.php:9`).
- *Σημειώσεις* / *Οι σημειώσεις μου* is the notepad (`partials/notepad.blade.php:6,10`). «Σημειωματάριο» appears only in the root README.
- A saved attachment is removed with ✕ titled *Στον κάδο* (`protocol-form.blade.php:532`). An upload not yet saved is removed with *αφαίρεση* (`:550`).

---

## 1. Page titles (all 49 pages)

Each Greek page's first heading is exactly the text below. **Every link to a page uses this title as its link text.** A link that adds a section after a colon translates that section the same way, e.g. `[Ρυθμίσεις: Αρχεία → Αντίγραφα ασφαλείας](settings.md#backups)`. The variants "Administrator manual" and "administrator manual" all become «Εγχειρίδιο διαχειριστή».

| File | English title | Ελληνικός τίτλος |
|---|---|---|
| README.md | Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ: manual | Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ: εγχειρίδιο |
| user/index.md | User manual | Εγχειρίδιο χρήστη |
| user/the-screen.md | The screen | Η οθόνη |
| user/sign-in.md | Signing in and out | Σύνδεση και αποσύνδεση |
| user/the-list.md | The list of protocols | Η λίστα πρωτοκόλλων |
| user/register-a-protocol.md | Register a protocol | Καταχώριση πρωτοκόλλου |
| user/register-from-email.md | Register an e-mail | Καταχώριση e-mail |
| user/forward-an-email.md | Forward an e-mail | Προώθηση e-mail |
| user/edit-a-protocol.md | Edit, copy or delete a protocol | Επεξεργασία, αντιγραφή ή διαγραφή πρωτοκόλλου |
| user/attachments.md | Attachments | Συνημμένα |
| user/assignments.md | Assignments | Αναθέσεις |
| user/search.md | Search | Αναζήτηση |
| user/checks.md | Protocol checks | Έλεγχοι πρωτοκόλλου |
| user/printing.md | Printing | Εκτύπωση |
| user/notepad.md | Your notepad | Οι σημειώσεις σας |
| user/old-years.md | Old years: ΑΡΙΑΔΝΗ | Παλαιά έτη: ΑΡΙΑΔΝΗ |
| user/trash.md | The trash | Ο κάδος |
| admin/index.md | Administrator's manual | Εγχειρίδιο διαχειριστή |
| admin/users.md | Users | Χρήστες |
| admin/settings.md | Settings | Ρυθμίσεις |
| admin/branding.md | Logo and banner | Λογότυπο και banner |
| admin/stamp.md | The file stamp | Η έντυπη σφραγίδα |
| admin/folders.md | Folders and retention | Φάκελοι και διατήρηση |
| admin/folder-suggestions.md | Suggested folder | Προτεινόμενος φάκελος |
| admin/sender-names.md | Senders' names | Ονομασίες αποστολέων |
| admin/contacts.md | Contacts and groups | Επαφές και ομάδες |
| admin/inbox-and-mail.md | Inbox and e-mail | Εισερχόμενα και e-mail |
| admin/backups.md | Backups | Αντίγραφα ασφαλείας |
| admin/old-years.md | Old years (ΑΡΙΑΔΝΗ) | Παλαιά έτη (ΑΡΙΑΔΝΗ) |
| admin/trash.md | The trash | Ο κάδος |
| admin/cleanup.md | Clean-up of old files | Εκκαθάριση παλαιών αρχείων |
| admin/checks.md | Protocol checks | Έλεγχοι πρωτοκόλλου |
| admin/history.md | Action history | Ιστορικό ενεργειών |
| admin/logs.md | Log files | Αρχεία καταγραφής |
| sysops/index.md | System operator's manual | Εγχειρίδιο διακομιστή |
| sysops/install.md | Install a new server | Εγκατάσταση νέου διακομιστή |
| sysops/daily-operation.md | Daily operation | Καθημερινή λειτουργία |
| sysops/configuration.md | Configuration | Ρυθμίσεις του διακομιστή |
| sysops/security.md | Security | Ασφάλεια |
| sysops/backups-and-restore.md | Backups and restore | Αντίγραφα ασφαλείας και επαναφορά |
| sysops/updates.md | Updates | Ενημερώσεις της εφαρμογής |
| sysops/moving-from-the-old-version.md | Move from the old version | Μετάβαση από την παλιά έκδοση |
| sysops/back-to-the-old-version.md | Back to the old version, and forward again | Επιστροφή στην παλιά έκδοση και ξανά εμπρός |
| sysops/old-years-archive.md | The archive of old years | Το αρχείο παλαιών ετών |
| sysops/lan-names.md | The office's names: theseus.protokollo.local and ariadne.protokollo.local | Τα ονόματα του γραφείου: theseus.protokollo.local και ariadne.protokollo.local |
| sysops/data-on-another-drive.md | Keep the data on another drive | Τα δεδομένα σε άλλη μονάδα δίσκου |
| sysops/drive-layout-example.md | Where to put the data: an example with an SSD and an HDD | Πού να μπουν τα δεδομένα: ένα παράδειγμα με SSD και HDD |
| sysops/commands.md | Command-line tools | Εργαλεία γραμμής εντολών |
| sysops/ops-sh.md | `ops.sh`: the system operator's tool | `ops.sh`: το εργαλείο του υπεύθυνου του διακομιστή |
| sysops/remote-terminal.md | Remote terminal (SSH) | Απομακρυσμένο τερματικό (SSH) |
| sysops/troubleshooting.md | Troubleshooting | Αντιμετώπιση προβλημάτων |
| sysops/cheat-sheet.md | Cheat-sheet: the terminal commands | Σύνοψη εντολών του τερματικού |

**Notes on the titles:**
- *Εκκαθάριση αρχείου* is the page's on-screen name. Quote it in italics in the text. The title says «παλαιών αρχείων» because «αρχείο» alone would read as "archive".
- The sysops title avoids «διαχειριστής συστήματος», which collides with the role *Διαχειριστής* (§4).
- The configuration page says «του διακομιστή» so it is never confused with the app page *Ρυθμίσεις*.
- The update page says «της εφαρμογής» so it is never confused with the assignment type *Ενημέρωση*.

---

## 2. Glossary

Italics in the Ελληνικά column mean an on-screen label: copy it exactly. Plain text is the prose word.

### 2.1 The application and the protocol

| English | Ελληνικά | Σημείωση |
|---|---|---|
| Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ (the application) | «Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ», then «η εφαρμογή» | Short form «Ηλ. Πρωτόκολλο ΘΗΣΕΑΣ» (`layouts/modern.blade.php:12`). Never «το σύστημα», «το λογισμικό» or «app». The name is never declined. |
| application | εφαρμογή | |
| protocol (one registered entry) | πρωτόκολλο (τα πρωτόκολλα) | *Όλα τα πρωτόκολλα* (`Navigation.php:125`). Never «εγγραφή» or «καταχώριση» as a noun for the entry. |
| document (the paper or file sent or received) | έγγραφο | Keep it apart from «πρωτόκολλο» (the entry). |
| register (a protocol, a document, an e-mail) | καταχωρίζω (καταχωρίζεται, καταχωρίστηκε, να καταχωριστεί) | Always with ι. «Καταχωρίστηκε με αριθμό …» (`ProtocolForm.php:267`). Forbidden: «καταχωρώ», «καταχωρήθηκε», «καταχωρούμε». «πρωτοκολλώ» only in an intro sentence about documents. |
| registration | καταχώριση (οι καταχωρίσεις) | Forbidden: «καταχώρηση». Quote *Ενεργό έτος πρωτοκόλλησης* as it is. |
| registered by | καταχωρίστηκε από · ο χρήστης που το καταχώρισε | Form *Καταχώριση: …* (`protocol-form.blade.php:35`); search field *Καταχωρίστηκε από*. |
| protocol number | αριθμός πρωτοκόλλου | Label *Αριθμός πρωτοκόλλου*; list column *Αριθμός*. Written as 125/2026. «αρ. πρωτ.» only in narrow table cells. |
| protocol date | ημερομηνία πρωτοκόλλου | App messages use this. When you mean the field, quote the label *Ημερομηνία παραλαβής*. The list column is *Ημ/νία*. |
| year | έτος (τα έτη) | Never «χρονιά» or «χρόνος». "this year" = «φέτος». "current year" = «τρέχον έτος». |
| active year | ενεργό έτος | Setting *Ενεργό έτος πρωτοκόλλησης*. |
| numbering | αρίθμηση | Settings *Αρίθμηση και έλεγχοι*. |
| missing number / gap | κενός αριθμός · αριθμός που λείπει | Band *Κενά στην αρίθμηση*; rows «ΚΕΝΟ» / «ΚΕΝΑ». |
| free / taken / kept number | *✔ Ελεύθερος* · *Δεσμευμένος* · *Κρατημένος ως «ΕΛΕΥΘΕΡΟ»* | Masculine (ο αριθμός). The subject «ΕΛΕΥΘΕΡΟ» stays in capitals. Verb: «κρατώ έναν αριθμό». |
| field | πεδίο | |
| form | φόρμα | Not «έντυπο». |
| section (of the form or of settings) | ενότητα | *Διάταξη ενοτήτων*. |
| incoming (document); Incoming section | εισερχόμενο (έγγραφο) · η ενότητα *Εισερχόμενο* | Singular. Not the page *Εισερχόμενα* (§4). |
| outgoing (document); Outgoing section | εξερχόμενο (έγγραφο) · η ενότητα *Εξερχόμενο* | |
| incoming number / incoming date | *Αριθμός εισερχομένου* · *Ημ/νία εισερχομένου* | In prose: «ο αριθμός του εισερχομένου», «η ημερομηνία του εισερχομένου». |
| issuing authority; sender of an incoming document | *Αρχή έκδοσης* | List column *Από*. English "*Αρχή έκδοσης* (the sender)" becomes «*Αρχή έκδοσης* (ο αποστολέας)». Never shorten it to «έκδοση». |
| place of issue | *Τόπος έκδοσης* | |
| *Παραλήπτης* (field) | *Παραλήπτης* | A field of the INCOMING section only: the person in the office who received the document. |
| recipient of an outgoing document | ο παραλήπτης · field *Απευθύνεται σε* | List column *Προς*. Never call the outgoing field «Παραλήπτης». |
| subject | θέμα · *Θέμα* | «(χωρίς θέμα)» for an e-mail with no subject. |
| summary | *Περίληψη* | *Περίληψη εισερχομένου* / *εξερχομένου* where the label says so. |
| remarks / notes (the field) | παρατηρήσεις · *Παρατηρήσεις* | Not «σημειώσεις» (that is the notepad). |
| keywords | λέξεις κλειδιά (μία λέξη κλειδί) | No hyphen. |
| related numbers | σχετικοί αριθμοί · *Σχετικοί αριθμοί* | |
| folder (filing folder, Φ.12) | φάκελος · φάκελος αρχειοθέτησης | Field *Φάκελος*. Write «αρχειοθέτησης» whenever a disk folder or mail folder is near. |
| folder code | κωδικός φακέλου | Column *Κωδικός*. |
| without a folder | *Χωρίς φάκελο* · *Καταχώριση χωρίς φάκελο* | |
| retention (time) | διατήρηση · χρόνος διατήρησης | Field *Διατήρηση*; values «N έτη». |
| expiry / expired | λήξη · *Έληξε* · ημερομηνία λήξης | |
| ADA (Διαύγεια number) | ο ΑΔΑ · ΑΔΑ (Διαύγεια) | Always in capitals. Link *Στη Διαύγεια*. |
| stamp | σφραγίδα | Switch *Με σφραγίδα*; settings *Έντυπη σφραγίδα*. The office's own rubber stamp is «η σφραγίδα της υπηρεσίας». |
| stamp position; transparent / opaque | θέση της σφραγίδας · διάφανη / αδιαφανής σφραγίδα | |
| receipt | απόδειξη παραλαβής · short «απόδειξη» | Button *Απόδειξη*; section *Απόδειξη παραλαβής*. The e-mail's title is «Βεβαίωση καταχώρισης…»; quote it only when quoting the e-mail. Never «παραλαβή» alone. |
| received by (signature line) | *Ο/Η παραλαβών/ούσα* | |
| protocol book | βιβλίο πρωτοκόλλου · *Βιβλίο πρωτοκόλλου* | |
| pending (protocol) | εκκρεμές · σε εκκρεμότητα | Search word `είναι:εκκρεμές`; subject marker «ΕΚΚΡΕΜΟΤΗΤΑ». |

### 2.2 Screen, navigation and common actions

| English | Ελληνικά | Σημείωση |
|---|---|---|
| screen / page | οθόνη / σελίδα | «σελίδα» for an app page; «οθόνη» for the display. |
| top bar | η πάνω μπάρα | Not «γραμμή πλοήγησης», «navbar» or «γραμμή εργαλείων». |
| main menu | κύριο μενού | |
| user menu | το μενού χρήστη (το όνομά σας πάνω δεξιά) | Groups *Διαχείριση*, *Φάκελοι και αρχεία*, *Εκτύπωση*. |
| New (top-bar item); new protocol | *Νέο* · νέο πρωτόκολλο | Form title *Νέο πρωτόκολλο*. |
| List (top-bar item); the list of protocols | *Λίστα* · η λίστα πρωτοκόλλων | Capital letter and italics only for the label. Any other list is «λίστα» or «κατάλογος». |
| Inbox (page) | η σελίδα *Εισερχόμενα* | The page heading reads *Εισερχόμενα email*. Write «στα *Εισερχόμενα*». |
| About | *Πληροφορίες εφαρμογής…* (menu) · σελίδα *Πληροφορίες* | |
| home page | αρχική σελίδα · *Αρχική σελίδα* | |
| preferences (⚙ on a page) | *Προτιμήσεις* · «οι *Προτιμήσεις* (⚙)» | Each user's own choices. Not the *Ρυθμίσεις*. |
| page width / full screen / narrow | *Πλάτος σελίδας* · *Όλη η οθόνη* · *Στενό, στο κέντρο* | |
| layout; one / two columns; reset layout | διάταξη · *Διάταξη ενοτήτων* · *Μία στήλη* / *Δύο στήλες* · *Επαναφορά διάταξης* | |
| button | κουμπί | Use it as a classifier: «το κουμπί *Αποθήκευση*». |
| press / click | πατήστε | For buttons, links, menu items and keys. «Κάντε κλικ σε» only for clicking into a field or an area (as the app: «Κάντε κλικ», `protocol-form.blade.php:221`). Double-click = «διπλό κλικ». Forbidden: «κλικάρετε». |
| choose (from a list) / tick / untick | επιλέξτε / επιλέξτε (✓) / καταργήστε την επιλογή | Checkbox = «πλαίσιο επιλογής». Forbidden: «τσεκάρετε». |
| switch (on/off setting) | διακόπτης | |
| on / off; turn on / off | ενεργό / ανενεργό · ενεργοποιώ / απενεργοποιώ | Setting tables: «Ενεργό: …», «Ανενεργό: …»; Default column «Ενεργό» / «Ανενεργό» (app value 'Ανενεργό', `SettingsCatalog.php:201`). |
| default | προεπιλογή | |
| type | πληκτρολογήστε (exact values, commands) · γράψτε (free text) | |
| point at / hover | αφήστε τον δείκτη του ποντικιού πάνω σε | On a touch screen: «αγγίξτε». |
| drag / drop | σύρετε … και αφήστε | The app also says «Ρίξτε ένα email»; quote it where the label says so. |
| handle (⠿) | λαβή | |
| fold / open (▴ ▾) | σύμπτυξη / ανάπτυξη | |
| tab (browser, notepad, page tab) | καρτέλα · «σε νέα καρτέλα» | |
| window / dialog | παράθυρο · παράθυρο *Επιβεβαίωση* | Buttons *Ναι*, *Άκυρο*. |
| link | σύνδεσμος | Never «λινκ». Never «σύνδεση» (that is sign-in or connection). |
| browser | φυλλομετρητής | The app's word. Forbidden: «browser», «πρόγραμμα περιήγησης». |
| message / toast / alert / banner (an alert) | μήνυμα · κόκκινο / κίτρινο / μπλε μήνυμα | "a red banner appears" = «εμφανίζεται κόκκινο μήνυμα». «banner» is only the office's picture. |
| yellow band | κίτρινη λωρίδα | |
| label (text on screen) | ένδειξη | «οι ενδείξεις της οθόνης». |
| tag / pill | ετικέτα | |
| warning (⚠) | προειδοποίηση | |
| filters / sort | φίλτρα / ταξινόμηση (ταξινομώ κατά …) | List filters *Όλα*, *Δικά μου*, *Καταχωρίσεις*, *προς Διεκπεραίωση*, *προς Ενημέρωση*, *Διεκπεραιώθηκε*. |
| user filter | *Χρήστης*: *Εγώ* / *Όλοι οι χρήστες* | |
| Detailed | *Αναλυτικά* | |
| go to | *Μετάβαση* · *Μετάβαση σε* | |
| refresh / updates by itself | ανανέωση · ανανεώνεται | ↻ «Ανανέωση της λίστας». Never «ενημερώνεται» for the list or the inbox counter. |
| row actions | *Ενέργειες* | Not «Επιλογές». |
| all details / collapse | *Όλα τα στοιχεία* / *Σύντμηση* | |
| page N of M; previous / next page | Σελίδα N από M · *Προηγούμενη* / *Επόμενη* | Protocol navigation: *◀ Προηγούμενο* / *Επόμενο ▶*. |
| row / column | γραμμή / στήλη | |
| total | *Σύνολο* | |
| save; unsaved changes | αποθήκευση · *Αποθήκευση* · αλλαγές που δεν έχουν αποθηκευτεί | Message «Οι αλλαγές αποθηκεύτηκαν.» Dialog «Οι αλλαγές δεν έχουν αποθηκευτεί», buttons *Ακύρωση*, *Χωρίς αποθήκευση*, *Αποθήκευση*. |
| cancel | *Άκυρο* or *Ακύρωση*, as on that screen | The app uses both. Do not normalise them. |
| close | *Κλείσιμο* | |
| edit (a protocol) | αλλάζω / αλλαγή in prose · *Επεξεργασία* in titles and buttons | «Μπορείτε να αλλάξετε το πρωτόκολλο για ακόμη …». «τροποποίηση» only inside setting labels (*Δικαιώματα τροποποίησης πρωτοκόλλων*). |
| copy as new | *Αντιγραφή ως νέο* | |
| delete (a protocol) | *Διαγραφή* → «μεταφέρεται στον κάδο» | Always say that it goes to the trash. |
| last change | *Τελευταία αλλαγή* | |
| print; printout | εκτύπωση · *Εκτύπωση* · *Εκτύπωση πρωτοκόλλου* · *Εκτύπωση συνημμένων* | |
| print fields | *Έτος* · *Αριθμοί* · *Ημερομηνίες παραλαβής* | |
| export (Excel, CSV) | εξαγωγή · «εξαγωγή σε Excel» · *Εξαγωγή CSV* | |
| notepad; my notes | οι σημειώσεις (σας) · button *Σημειώσεις* · box *Οι σημειώσεις μου* | Forbidden: «σημειωματάριο», «μπλοκ». |
| to-do (notepad) | εκκρεμότητα των σημειώσεων · button *Εκκρεμότητα* | |
| notepad toolbar | *Τίτλος*, *Επικεφαλίδα*, *Υποεπικεφαλίδα*, *Έντονα*, *Πλάγια*, *Λίστα*, *Σύνδεσμος*, *Σημερινή ημερομηνία*, *Τρέχουσα ώρα* | |
| notepad: load newer / keep mine | *Φόρτωση των νεότερων* · *Κράτηση των δικών μου* | |
| date field / calendar / today | πεδίο ημερομηνίας · ημερολόγιο · *Σήμερα* | |
| empty | κενό | «Κενό: 30». |

### 2.3 Search and checks

| English | Ελληνικά | Σημείωση |
|---|---|---|
| search box | πλαίσιο αναζήτησης (*Αναζήτηση… ( / )*) | |
| advanced search | σύνθετη αναζήτηση · *Σύνθετη αναζήτηση* | Not «προχωρημένη» or «εξειδικευμένη». |
| search words (`αρ:`, `έτος:`…) | λέξεις αναζήτησης | Not «λέξεις κλειδιά» (that is the field). The words themselves stay in code font. |
| results | αποτελέσματα · «Αποτελέσματα για «…»» | |
| Anywhere / whole words | *Οπουδήποτε* · *Ολόκληρες λέξεις* | |
| date from / to | *Ημ/νία από* · *Ημ/νία έως* | |
| more fields; field must be empty | *Περισσότερα πεδία* · *Να είναι κενό το πεδίο* | |
| clear | *Καθαρισμός* | |
| only pending; the pending check | *Μόνο εκκρεμότητες* · ο *Έλεγχος εκκρεμοτήτων* | |
| suggestions while typing | προτάσεις · *Προτάσεις κατά την πληκτρολόγηση* | |
| accents and capitals do not matter | οι τόνοι και τα κεφαλαία δεν έχουν σημασία | |
| search in / open in ΑΡΙΑΔΝΗ | *Αναζήτηση στην ΑΡΙΑΔΝΗ* · *Άνοιγμα στην ΑΡΙΑΔΝΗ* | |
| protocol checks (page) | έλεγχοι πρωτοκόλλου · *Έλεγχοι πρωτοκόλλου* | List link *Έλεγχοι*; buttons *Έλεγχος*, *Έλεγχος σε εξέλιξη…*. |
| finding(s) | εύρημα (ευρήματα) | «Έλεγχοι: N ευρήματα». |
| check names | *Κενά στην αρίθμηση* · *Ημερομηνίες εκτός σειράς* · *Πιθανές διπλές καταχωρίσεις* · *Χωρίς συνημμένο* · *Εκκρεμότητες* | Not «διπλότυπα». |
| by protocol (view) | *Ανά πρωτόκολλο* | |
| register with number N | *Καταχώριση με αριθμό N* / *Καταχώριση με το N* | |
| registration checks (setting) | *Έλεγχοι-περιορισμοί καταχώρισης* | Not the page *Έλεγχοι πρωτοκόλλου*. |

### 2.4 Files and attachments

| English | Ελληνικά | Σημείωση |
|---|---|---|
| file | αρχείο | Qualify it wherever it could mean an archive or a log (§4). |
| attachment(s) | συνημμένο (τα συνημμένα) · ενότητα *Συνημμένα* | Not «επισύναψη» as a noun for the file. |
| attach | επισυνάπτω (επισυνάπτεται, επισυνάφθηκε) · επισύναψη (the act) | |
| upload | ανεβάζω (ανεβαίνει, ανέβηκε) · ανέβασμα | Forbidden: «μεταφόρτωση». |
| download | λήψη · *Λήψη* | Verb in prose: «κατεβάζω» is allowed; buttons stay *Λήψη*. |
| preview (👁) | προεπισκόπηση · *Προεπισκόπηση* | |
| rename | μετονομασία · *Μετονομασία* | |
| remove a saved attachment | ✕ *Στον κάδο* → «μεταφέρεται στον κάδο» | |
| remove an upload not yet saved | *αφαίρεση* (lower case on screen) | Badge *ΝΕΟ*. |
| file name | όνομα αρχείου | |
| picture / screenshot / logo image | εικόνα | Never for a Docker image (§2.11). |
| Excel file | αρχείο Excel | |
| .eml file | αρχείο .eml | |

### 2.5 Assignments

| English | Ελληνικά | Σημείωση |
|---|---|---|
| assign / assignment | αναθέτω (ανατίθεται, ανατέθηκε) / ανάθεση | Section and button *Ανάθεση*. "assigned to you" = «σας έχει ανατεθεί». |
| for action (handling) | *Διεκπεραίωση* · «για διεκπεραίωση» · list *προς Διεκπεραίωση* | Capital letter when it names the type or the list; «προς» in lower case. Drop the gloss «(handling)». |
| for information | *Ενημέρωση* · «για ενημέρωση» · list *προς Ενημέρωση* | Drop the gloss «(information)». |
| mark as done / done | «πατήστε *Διεκπεραιώθηκε*» · διεκπεραιώθηκε | Never «ολοκληρώθηκε» (except the menu abbreviation *Ολοκλ.*). |
| done on | *Διεκπεραιώθηκε την* | |
| deadline | προθεσμία · field *Διεκπεραίωση έως* | |
| open / pending assignments | εκκρεμείς αναθέσεις · column *Εκκρεμή* | |
| per user / all users | *Ανά χρήστη* (*Διεκπ.* / *Ενημ.* / *Ολοκλ.*) · *Όλοι οι χρήστες* | |
| automatic assignment | αυτόματη ανάθεση · *Αυτόματη ανάθεση* | |
| assignment e-mail | e-mail ανάθεσης | Setting *Αποστολή email σε όποιον ανατίθεται πρωτόκολλο*. |
| colleague | συνάδελφος (οι συνάδελφοι) | |

### 2.6 E-mail and the Inbox

| English | Ελληνικά | Σημείωση |
|---|---|---|
| e-mail (a message) | το e-mail (τα e-mail) | Never declined. Labels keep their own spelling (*email* or *e-mail*). Forbidden in prose: «email», «emails», «μέιλ», «ηλεκτρονικό μήνυμα». |
| e-mail address | διεύθυνση e-mail | |
| register an e-mail | καταχώριση e-mail | Buttons *Καταχώριση*, *Καταχώριση και απόδειξη*, *Ναι, καταχώριση*. |
| mark as read | *Αναγνωσμένο* · «μεταφέρθηκε στα αναγνωσμένα» | |
| show / hide the e-mail | *Εμφάνιση email ▾* / *Απόκρυψη ▴* | |
| to the form / go to the e-mail | *στη φόρμα* · *Μετάβαση στο email (δεξιά)* | |
| headers From / To / Cc / Reply-To | *Από* · *Προς* · *Κοιν.* · *Απάντηση σε* | |
| sender (of an e-mail) | αποστολέας | Only for e-mails. |
| receipt by e-mail | *Απόδειξη παραλαβής με email* · *Αποστολή απόδειξης στο email* | |
| new protocol from an e-mail | *Νέο πρωτόκολλο από email* | |
| mail program (Outlook, Thunderbird) | πρόγραμμα αλληλογραφίας | |
| webmail | webmail | |
| mail server; SMTP server | διακομιστής e-mail · διακομιστής SMTP | Label *Χρόνος αναμονής του διακομιστή email*. |
| mail account | λογαριασμός e-mail · *Λογαριασμός εισερχομένων* | |
| mailbox | γραμματοκιβώτιο | |
| mail folder (IMAP) | φάκελος του γραμματοκιβωτίου (INBOX) · *Φάκελος εισερχομένων* | |
| incoming / outgoing mail | εισερχόμενη / εξερχόμενη αλληλογραφία | |
| try again; please wait | *Δοκιμή ξανά* · «Παρακαλώ περιμένετε…» | |
| inbox look | *Εμφάνιση των e-mail* · *Σειρά των e-mail* (*Νεότερα πρώτα* / *Παλαιότερα πρώτα*) · *Περιεχόμενο των email* | |
| notification | ειδοποίηση · *Ειδοποιήσεις* | |

### 2.7 Roles and people

| English | Ελληνικά | Σημείωση |
|---|---|---|
| administrator (always the app role, even in lower case in English) | Διαχειριστής (οι Διαχειριστές) | Capital letter, as the app writes it («Ζητήστε από τον Διαχειριστή»). Never «admin». |
| protocol manager | Υπεύθυνος Πρωτοκόλλου (οι Υπεύθυνοι Πρωτοκόλλου) | Always both words. Never a bare «υπεύθυνος». |
| assigner | Αναθέτων (οι Αναθέτοντες) | Avoid the oblique cases: «ο ρόλος *Αναθέτων*», «για τους Αναθέτοντες». |
| writer | Συγγραφέας (οι Συγγραφείς) | Not «συντάκτης». |
| reader | Αναγνώστης (οι Αναγνώστες) | |
| role | ρόλος | «με τον ρόλο *Διαχειριστής*». |
| user | χρήστης | Database user = «χρήστης της βάσης δεδομένων». |
| system operator / the operator / whoever runs the server | ο υπεύθυνος του διακομιστή (gen. του υπεύθυνου του διακομιστή) | The app's own wording. Always in full. Forbidden: «διαχειριστής συστήματος», «Διαχειριστής», «τεχνικός», «χειριστής», «sysadmin». |
| office; your school or office | η υπηρεσία · το σχολείο ή η υπηρεσία σας | Follows *Υπηρεσία/Οργανισμός*. «γραφείο» only for a room. |
| office staff | το προσωπικό της υπηρεσίας | |
| owner (security.md, configuration.md: the office's decision-maker) | η υπηρεσία | «μόνο αν το αποφασίσει η υπηρεσία». |
| owner (file owner, ops-sh.md) | ιδιοκτήτης (του αρχείου / φακέλου) | |
| account | λογαριασμός (χρήστη) | Not «προφίλ». |
| active / inactive; deactivate | ενεργός / ανενεργός · απενεργοποιώ | *Ενεργός*, filter *Μόνο ανενεργοί*. |
| full name | *Ονοματεπώνυμο* | |
| username | όνομα χρήστη | Sign-in label *Όνομα χρήστη*; quote the user form's *Username (για τη σύνδεση)* exactly. |
| last activity | *Τελευταία κίνηση* | |
| who is online | ποιοι είναι συνδεδεμένοι | |
| rights | δικαιώματα · section *Δικαιώματα* | Linux permissions = «δικαιώματα πρόσβασης αρχείων». |
| limit the list | *Περιορισμός λίστας* | |
| time limit | χρονικό όριο | |
| Windows administrator | λογαριασμός διαχειριστή των Windows | Always «των Windows». |
| MySQL administrator password | ο κωδικός του root της MySQL | |
| password manager | πρόγραμμα διαχείρισης κωδικών (password manager) | Never «διαχειριστής κωδικών». |

### 2.8 Administration pages

| English | Ελληνικά | Σημείωση |
|---|---|---|
| Administration (menu group) | *Διαχείριση* | A menu group, not the role. |
| administration pages | σελίδες διαχείρισης | |
| users page / new user | *Χρήστες* · *Νέος χρήστης* | |
| settings (administrator) | ρυθμίσεις · *Ρυθμίσεις* (μία ρύθμιση) | Paths: *Ρυθμίσεις → Κάδος*. |
| settings sections | *Υπηρεσία/Οργανισμός* · *Λογότυπο και banner* · *Ασφάλεια σύνδεσης* · *Αρίθμηση και έλεγχοι* · *Λίστες και αναζήτηση* · *Καταχώριση* · *Προτεινόμενος φάκελος* · *Δικαιώματα* · *Συνημμένα* · *Έντυπη σφραγίδα* · *Κάδος* · *Αντίγραφα ασφαλείας* · *Αρχείο παλαιών ετών (ΑΡΙΑΔΝΗ)* · *Λογαριασμός εισερχομένων* · *Εισερχόμενα* · *Ειδοποιήσεις* | Groups *Πρωτόκολλο*, *Αρχεία*, *E-mail*. |
| office name | *Όνομα υπηρεσίας / σχολείου* | |
| logo / banner | λογότυπο / banner | Buttons *Αλλαγή εικόνας*, *Δική σας εικόνα*. |
| stamp designer | *Πλάτος (mm)*, *Χρώμα*, *Απόσταση γραμμών (mm)*, *Πλαίσιο γύρω από τη σφραγίδα*, *Εικόνα*, *Εμφάνιση εμβλήματος*, *Μέγεθος (pt)*, *Στοίχιση*, *Αραίωση (%)*, *Έντονα*, *Γωνία* | emblem = «έμβλημα». |
| Folders page | *Φάκελοι και διατήρηση* | Buttons *Νέος φάκελος*, *Εισαγωγή λίστας*. |
| merge / import (folders) | συγχώνευση / εισαγωγή | |
| suggested folder; rules; learning | προτεινόμενος φάκελος · *Κανόνες* (*Νέος κανόνας*, *+ Συνθήκη*) · *Εκμάθηση* · *Εκμάθηση τώρα* · *💡 Πρόταση:* | |
| clean-up (expired attachments) | εκκαθάριση · menu *Εκκαθάριση* · page *Εκκαθάριση αρχείου* · *Μεταφορά στον κάδο* · *Εκτύπωση λίστας* | |
| trash | κάδος · *Κάδος* · «στον κάδο» | Tabs *Πρωτόκολλα* / *Συνημμένα*. Not «κάδος ανακύκλωσης» or «απορρίμματα». |
| restore from the trash | *Επαναφορά* · επαναφορά από τον κάδο | |
| delete for good | *Οριστική διαγραφή* · διαγράφεται οριστικά | |
| empty the trash; automatic emptying | *Άδειασμα κάδου* · *Αυτόματη εκκαθάριση του κάδου μετά από Ν ημέρες* | |
| action history / audit log | ιστορικό ενεργειών · *Ιστορικό ενεργειών* | One protocol's button is *Ιστορικό*. Not «αρχείο ελέγχου» or «audit log». |
| history columns | *Πότε* · *Χρήστης* · *Ενέργεια* · *Αφορά* · *Αλλαγές* · *Εξαγωγή CSV* | Actions: *Δημιουργία*, *Αλλαγή*, *Στον κάδο*, *Επαναφορά*, *Οριστική διαγραφή*, *Σύνδεση*, *Αποσύνδεση*, *Αποτυχημένη σύνδεση*… |
| entry (in history or log) | εγγραφή | Only for log, history and database rows, never for a protocol. |
| log files | αρχεία καταγραφής · *Αρχεία καταγραφής* | *Απόκρυψη προσωπικών στοιχείων*, *Εξαγωγή (N)*. Not «logs» or «ημερολόγια». |
| level (of a log entry) | επίπεδο | warning / error stay as they are in the log. |
| working hours | ωράριο λειτουργίας · *Ωράριο λειτουργίας* · εκτός ωραρίου λειτουργίας | *Εργάσιμες μέρες*. |
| installation | εγκατάσταση | |

### 2.9 Backups

| English | Ελληνικά | Σημείωση |
|---|---|---|
| backup (noun) | αντίγραφο ασφαλείας (τα αντίγραφα ασφαλείας) | Short «αντίγραφο» only when no other copy is near. Never «backup» in prose. |
| back up (verb) | παίρνω αντίγραφο ασφαλείας | «Πάρτε αντίγραφο ασφαλείας». |
| full backup | πλήρες αντίγραφο (ασφαλείας) · πληθ. πλήρη αντίγραφα | *Πλήρες αντίγραφο τώρα*; *Προγραμματισμένο πλήρες αντίγραφο*. |
| daily backup | ημερήσιο αντίγραφο (ασφαλείας) | *Έντυπα ημερήσια αντίγραφα* · *Αντίγραφο τώρα*. |
| scheduled / manual / catch-up | προγραμματισμένο / *χειροκίνητο* / *καθυστερημένο* | |
| retention tiers | κλίμακα διατήρησης | Setting *Διατήρηση: ημερήσια / εβδομαδιαία / μηνιαία / ετήσια πλήρη αντίγραφα*. |
| check (verify) | έλεγχος · *Έλεγχος* | Result *εντάξει*. |
| restore | επαναφορά · *Επαναφορά* · *Επαναφορές* | Not «ανάκτηση». |
| safety copy before a restore | αντίγραφο πριν από την επαναφορά | Row tag *πριν από επαναφορά*. |
| emergency restore (`restore-full --recover`) | επαναφορά έκτακτης ανάγκης | |
| test restore; test database | δοκιμαστική επαναφορά · *Μηνιαία δοκιμαστική επαναφορά* · *Δοκιμαστική επαναφορά τώρα* · βάση δοκιμής | |
| export to folders; normal folders | *Εξαγωγή σε φακέλους* · απλοί φάκελοι | |
| converter (`convert-to-folders.*`) | μετατροπέας | |
| download database | *Λήψη βάσης* | |
| year archive (`year-<year>.zip`) | αρχείο έτους · *Αρχείο έτους* · *Αρχεία ετών* | Not the ΑΡΙΑΔΝΗ package. |
| encryption | κρυπτογράφηση · κρυπτογραφημένο · *Κρυπτογράφηση των πλήρων αντιγράφων* | |
| key; fingerprint | κλειδί (κρυπτογράφησης) · αποτύπωμα | Not «δακτυλικό αποτύπωμα». |
| backup space; backups folder | *Χώρος των αντιγράφων* · *Φάκελος για τα αντίγραφα* | |
| off-site copies | αντίγραφα εκτός του διακομιστή | |
| status | *Σε αναμονή* · *Σε εξέλιξη* · *Ολοκληρώθηκε* · *Απέτυχε* · *Ακυρώθηκε* · *ΣΦΑΛΜΑ* | |
| I've seen it | *Το είδα* | |
| the report | η αναφορά | |
| damaged / missing | κατεστραμμένο / λείπει (λείπουν) | |
| the backup's list (`manifest.json`) | η λίστα του αντιγράφου (`manifest.json`) | |

### 2.10 Old years (ΑΡΙΑΔΝΗ)

| English | Ελληνικά | Σημείωση |
|---|---|---|
| ΑΡΙΑΔΝΗ | η ΑΡΙΑΔΝΗ · της ΑΡΙΑΔΝΗΣ · στην ΑΡΙΑΔΝΗ | Always in capitals, no accents. |
| old years | παλαιά έτη · *Παλαιά έτη (ΑΡΙΑΔΝΗ)* | «παλαιά» for years; «παλιά» for the old version. |
| archive of old years | το αρχείο παλαιών ετών · το αρχείο της ΑΡΙΑΔΝΗΣ | Settings *Αρχείο παλαιών ετών (ΑΡΙΑΔΝΗ)*. Give it in full at least once per section. |
| year package | πακέτο (του έτους) · *Δημιουργία πακέτου* · *Νέο πακέτο* · *Πακέτο στο αρχείο* | |
| detach (a year) | απόσπαση · αποσπώ (αποσπάται, αποσπάστηκε) · αποσπασμένο έτος | |
| lock and hide | κλείδωμα και απόκρυψη · *Κλείδωμα & απόκρυψη…* · *Κλειδωμένο* | |
| remove for good (step 2) | οριστική αφαίρεση · *Οριστική αφαίρεση…* · *Συνέχεια…* | Not «διαγραφή». |
| bring a locked year back | επαναφορά του έτους · *Επαναφορά* | |
| read-only | μόνο για ανάγνωση | |
| second copy | δεύτερο αντίγραφο | |
| month-by-month register | βιβλίο πρωτοκόλλου ανά μήνα | |

### 2.11 Sign-in and security

| English | Ελληνικά | Σημείωση |
|---|---|---|
| sign in / sign out | συνδέομαι (συνδεθείτε) / αποσυνδέομαι · σύνδεση / αποσύνδεση | Buttons *Είσοδος* / *Έξοδος*; history *Σύνδεση* / *Αποσύνδεση*. Sign-in page = «η σελίδα σύνδεσης». |
| sign up (new account) | *Εγγραφή* | Never «καταχώριση». |
| password | κωδικός πρόσβασης · label *Κωδικός* | Not «συνθηματικό». |
| remember me | *Να με θυμάσαι* | |
| forgot password; new password | *Ξεχάσατε τον κωδικό;* · *Νέος κωδικός* · *Αποστολή συνδέσμου* · *Αλλαγή κωδικού* · *Ο κωδικός ξανά* | |
| two-step verification | έλεγχος δύο βημάτων · *Έλεγχος δύο βημάτων…* | Not «ταυτοποίηση / πιστοποίηση δύο παραγόντων», not «σύνδεση δύο βημάτων». |
| authenticator app; phone code; QR | εφαρμογή κωδικών (στο κινητό) · κωδικός από το κινητό · *Κωδικός από την εφαρμογή* · κωδικός QR | |
| enable / disable | *Ενεργοποίηση* / *Απενεργοποίηση* | |
| required; reset (lost phone) | *Έλεγχος δύο βημάτων υποχρεωτικός* · *Επαναφορά (χάθηκε το κινητό)* | |
| don't ask again | *Να μη ζητηθεί ξανά σε αυτόν τον υπολογιστή για N ημέρες* | |
| session | συνεδρία | |
| certificate (self-signed) | πιστοποιητικό (αυτο-υπογεγραμμένο) | |
| firewall | τείχος προστασίας (firewall) | Give «(firewall)» at its first use on each page. |
| request | αίτημα | |

### 2.12 Server and operations (sysops)

| English | Ελληνικά | Σημείωση |
|---|---|---|
| server | διακομιστής | Forbidden: «server» or «σέρβερ» in prose. |
| the server PC / computer | ο υπολογιστής του διακομιστή · υπολογιστής | Not «PC» in prose. |
| web server | διακομιστής ιστού (web server) | |
| database | βάση δεδομένων (short «βάση») | |
| table; migrate | πίνακας · ενημέρωση των πινάκων της βάσης (`migrate`) | |
| dump / load | εξαγωγή της βάσης (dump) / φόρτωση | |
| Docker, Docker Desktop, WSL, Ubuntu, Git | unchanged | το Docker, το WSL, το Ubuntu, τα Windows, το git. |
| container | το container (τα container) | Never declined, no -s. Not «περιέκτης», «κοντέινερ» or «τα containers». |
| image (Docker) | το image (τα image) | Not «εικόνα». |
| volume (Docker) | το volume | Not «τόμος». |
| build / rebuild | δημιουργία (build) του image / νέα δημιουργία (rebuild) | |
| scheduler | η υπηρεσία «scheduler» (in quoted app messages) · το container `scheduler` | |
| scheduled tasks | προγραμματισμένες εργασίες | |
| in the background | στο παρασκήνιο | |
| update (to a new version) | ενημέρωση της εφαρμογής · ενημέρωση σε νέα έκδοση | Never bare and never in italics. «αναβάθμιση» only where the app says it. |
| security updates | ενημερώσεις ασφαλείας | |
| version; old / new version | έκδοση · η παλιά έκδοση · η νέα έκδοση | |
| the move from the old version | η μετάβαση (από την παλιά έκδοση) | Not «μετανάστευση». |
| rehearsal | δοκιμαστική μετάβαση | Not «πρόβα». |
| the switch (cut-over) | η αλλαγή έκδοσης | |
| back to the previous version (`update --back`) | επιστροφή στην προηγούμενη έκδοση | Not «rollback» in prose. |
| test installation / demo data | δοκιμαστική εγκατάσταση · επινοημένα δεδομένα επίδειξης | |
| configuration | ρυθμίσεις του διακομιστή | |
| `.env` file; key (a line); value; template | το αρχείο `.env` · μεταβλητή · τιμή · πρότυπο | A `.env` line is never «κλειδί». |
| commented out | σε σχόλιο (με `#` μπροστά) | |
| restart / start / stop; running | επανεκκίνηση / εκκίνηση / διακοπή (σταματώ) · σε λειτουργία | |
| maintenance | λειτουργία συντήρησης · «κλείνει την εφαρμογή» / «την ανοίγει ξανά» | |
| command; command line; argument; exit code | εντολή · γραμμή εντολών · όρισμα · κωδικός εξόδου | |
| run (a command) | εκτελέστε | |
| script | το script (τα script) | |
| cleanup (`ops.sh cleanup`); leftovers | καθαρισμός · υπολείμματα | Not «εκκαθάριση», which is the app page. |
| disk / drive (C:, E:) / virtual / external | δίσκος · μονάδα δίσκου · εικονικός δίσκος · εξωτερικός δίσκος | |
| USB stick | μνήμη USB | Not «στικάκι». |
| network share | κοινόχρηστος φάκελος δικτύου (NAS) | |
| cloud-sync folder | φάκελος που συγχρονίζεται με υπηρεσία cloud (π.χ. OneDrive) | |
| folder / directory on disk | φάκελος (στον δίσκο) | |
| code folder | ο φάκελος του κώδικα (`~/electronic_protocol`) | |
| path; mount; junction | διαδρομή · προσάρτηση · σύνδεσμος φακέλου (junction) | |
| compact (virtual disks) / compress | συμπύκνωση / συμπίεση (συμπιεσμένο) | |
| the Ubuntu window | το παράθυρο του Ubuntu (τερματικό) | |
| Start menu / Windows Explorer | μενού Έναρξη / Εξερεύνηση αρχείων | |
| port; router; proxy | θύρα · router · reverse proxy / proxy | Not «πόρτα». |
| address; IP address | διεύθυνση · διεύθυνση IP | |
| office network | το τοπικό δίκτυο της υπηρεσίας | |
| cookie / cache | cookie / cache | Never declined. |
| PHP libraries; Ubuntu packages | βιβλιοθήκες PHP · πακέτα λογισμικού του Ubuntu | |
| power cut | διακοπή ρεύματος | |
| error / failed | σφάλμα · απέτυχε · αποτυχία · *Κωδικός σφάλματος* | |
| troubleshooting; daily operation | αντιμετώπιση προβλημάτων · καθημερινή λειτουργία | |

---

## 3. Resolved collisions

1. **Administrator.** English "administrator" (173 uses) and "administrators" always mean the app role and become **Διαχειριστής / Διαχειριστές**, capitalised. "Administration" (the menu group) is *Διαχείριση*. The exceptions are non-role senses (Windows, MySQL, password manager; see §2.7). Those never use a bare «διαχειριστής». The fixed title «Εγχειρίδιο διαχειριστή» keeps a lower-case d (the root README uses this form).
2. **System operator.** Always «ο υπεύθυνος του διακομιστή», in full. "ask the system operator" = «ρωτήστε τον υπεύθυνο του διακομιστή». Never «διαχειριστής συστήματος». The app's backup-tools text files (`resources/backup-tools/README.txt`) use it, but they are not screens. A bare «υπεύθυνος» is forbidden because it collides with *Υπεύθυνος Πρωτοκόλλου*.
3. **Incoming.** The form section is *Εισερχόμενο* (singular). The page is *Εισερχόμενα* (plural). The mail folder is INBOX or *Φάκελος εισερχομένων*. Write «η ενότητα *Εισερχόμενο*», «η σελίδα *Εισερχόμενα*», «ο φάκελος INBOX».
4. **Recipient and sender.** *Παραλήπτης* is the office person who received an incoming document. The recipient of an outgoing document is the field *Απευθύνεται σε*. The sender of an incoming document is the field *Αρχή έκδοσης*. «αποστολέας» is used only for e-mails.
5. **Ενημέρωση.** It is the assignment type and list (*Ενημέρωση*, *προς Ενημέρωση*). A software update is «ενημέρωση της εφαρμογής» or «ενημέρωση σε νέα έκδοση». A list or counter refreshing is «ανανεώνεται».
6. **Επαναφορά** has five meanings: restore from the trash, restore a backup, bring a locked year back, reset two-step for a user, reset the layout. Always name the object: «επαναφορά από τον κάδο», «επαναφορά του αντιγράφου», «επαναφορά του έτους», «επαναφορά της διάταξης».
7. **Έλεγχος.** *Έλεγχοι πρωτοκόλλου* (the findings page), *Έλεγχοι-περιορισμοί καταχώρισης* (the setting), *Έλεγχος* (verifying a backup or package) and *Έλεγχος δύο βημάτων*. Never shorten one to «οι έλεγχοι» when another is near.
8. **Αρχείο.** It means file, archive and log. Always qualify: «συνημμένο αρχείο», «αρχείο παλαιών ετών» / «αρχείο της ΑΡΙΑΔΝΗΣ», «αρχείο έτους» (backup zip), «αρχείο καταγραφής». *Εκκαθάριση αρχείου* and the settings group *Αρχεία* are quoted as labels.
9. **Φάκελος.** It means the filing folder (Φ.12), the mail folder, a disk folder and the envelope look (*Αεροπορικός φάκελος*). Write «φάκελος αρχειοθέτησης», «φάκελος του γραμματοκιβωτίου», «φάκελος στον δίσκο» wherever two could be meant.
10. **Κωδικός.** It means password, folder code, error code, the phone code and the exit code. Write «κωδικός πρόσβασης», «κωδικός φακέλου», «κωδικός σφάλματος», «κωδικός από το κινητό», «κωδικός εξόδου» wherever two are near.
11. **Κλειδί.** It is the encryption key only. A `.env` line is «μεταβλητή». A keyboard key is «πλήκτρο».
12. **Εκκρεμότητα.** A pending protocol (check *Εκκρεμότητες*, «ΕΚΚΡΕΜΟΤΗΤΑ») is not the notepad to-do (*Εκκρεμότητα*, in notepad.md write «εκκρεμότητα των σημειώσεων»). Neither is the same as open assignments («εκκρεμείς αναθέσεις», *Εκκρεμή*).
13. **Notes.** *Παρατηρήσεις* is the protocol field. *Σημειώσεις* is the private notepad. A coloured notice on screen is «μήνυμα». The callout "Note:" is «Σημείωση:».
14. **Settings and preferences.** *Ρυθμίσεις* are the administrators' settings for everyone. *Προτιμήσεις* (⚙) are each user's own choices. The server's `.env` is «ρυθμίσεις του διακομιστή».
15. **Register.** A protocol or e-mail: «καταχωρίζω / καταχώριση». A new account: *Εγγραφή*. Database or log rows: «εγγραφές». A protocol is never an «εγγραφή».
16. **Done.** Assignments: *Διεκπεραιώθηκε*. Jobs and backups: *Ολοκληρώθηκε*.
17. **Delete and remove.** A protocol or a saved attachment: *Διαγραφή* / ✕ *Στον κάδο*, which moves it to the trash. From the trash: *Οριστική διαγραφή*. An upload not yet saved: *αφαίρεση*. An old year: *Οριστική αφαίρεση*. Expired attachments: *Εκκαθάριση*. `ops.sh cleanup`: «καθαρισμός».
18. **Ιστορικό.** *Ιστορικό* is one protocol's button. *Ιστορικό ενεργειών* is the administrators' page. "audit log" = *Ιστορικό ενεργειών*.
19. **Receipt.** *Απόδειξη* / «απόδειξη παραλαβής» is the receipt. *Ημερομηνία παραλαβής* is the field for the protocol date. «Βεβαίωση καταχώρισης» is only the receipt e-mail's title.
20. **Υπηρεσία.** It is the office. A software service is «το container `scheduler`», or «η υπηρεσία «scheduler»» only inside a quoted app message.
21. **Πακέτο.** It is the ΑΡΙΑΔΝΗ year package only. Software: «πακέτα λογισμικού του Ubuntu», «βιβλιοθήκες PHP».
22. **Image and picture.** A Docker image is «image». A picture or screenshot is «εικόνα».
23. **Σύνδεση and σύνδεσμος.** «σύνδεση» is sign-in or a network connection. «σύνδεσμος» is a hyperlink. A folder junction is «σύνδεσμος φακέλου».
24. **Banner.** It is only the office's picture (*Λογότυπο και banner*). An alert is «μήνυμα».
25. **Switch.** A setting toggle is «διακόπτης». The cut-over is «η αλλαγή έκδοσης».
26. **Keep and *Διατήρηση*.** *Διατήρηση* is the files' retention label. In configuration.md's Production column, "keep" = «αφήστε ως έχει», not «διατηρήστε». For backups, «κρατώ» or «φυλάσσω».
27. **Παλαιά and παλιά.** Use *Παλαιά έτη* (label) and «παλαιά έτη» for years. Use «η παλιά έκδοση» for the old XAMPP version.
28. **Λίστα.** *Λίστα* (capital, italics) is the page. Any other list is «λίστα» or «κατάλογος». The notepad button *Λίστα* and *Εισαγωγή λίστας* are quoted as labels.
29. **Gender of *Νέο*.** *Νέο* and *ΝΕΟ* are neuter (πρωτόκολλο, αρχείο). *Νέος χρήστης* and *Νέος φάκελος* are masculine. Copy the label's gender in the words around it.
30. **Cancel.** *Άκυρο* and *Ακύρωση* both exist. Quote what the screen shows.
31. **e-mail spelling.** Prose: «e-mail». Labels: their own spelling (*Εισερχόμενα email*, *Εμφάνιση των e-mail*, section *E-mail*).
32. **Δικαιώματα.** It means user rights (*Δικαιώματα*), Linux file permissions («δικαιώματα πρόσβασης αρχείων») and the database user's right («δικαίωμα»).

### Forbidden alternatives (quick check before you finish a page)

| Do not write | Write |
|---|---|
| καταχώρηση, καταχωρώ, καταχωρήθηκε | καταχώριση, καταχωρίζω, καταχωρίστηκε |
| λέξεις-κλειδιά | λέξεις κλειδιά |
| διαχειριστής συστήματος, sysadmin, τεχνικός | ο υπεύθυνος του διακομιστή |
| admin, διαχειριστής (for the role) | Διαχειριστής |
| server, σέρβερ | διακομιστής |
| backup, αντίγραφο ασφαλείας ασφαλείας | αντίγραφο ασφαλείας · αντίγραφο πριν από την επαναφορά |
| ανάκτηση (restore) | επαναφορά |
| μεταφόρτωση | ανέβασμα / ανεβάζω |
| κατέβασμα (as a label) | *Λήψη* |
| email, emails, μέιλ, ηλεκτρονικό μήνυμα (in prose) | e-mail (τα e-mail) |
| τα containers, κοντέινερ, περιέκτης | τα container |
| εικόνα (Docker) | image |
| σημειωματάριο | οι σημειώσεις (*Σημειώσεις*) |
| browser, πρόγραμμα περιήγησης | φυλλομετρητής |
| λινκ | σύνδεσμος |
| κλικάρετε, τσεκάρετε, σεϊβάρετε | πατήστε, επιλέξτε, αποθηκεύστε |
| logs, ημερολόγια, audit log, αρχείο ελέγχου | αρχεία καταγραφής · ιστορικό ενεργειών |
| διπλότυπα | πιθανές διπλές καταχωρίσεις |
| προχωρημένη αναζήτηση | σύνθετη αναζήτηση |
| ταυτοποίηση δύο παραγόντων, σύνδεση δύο βημάτων | έλεγχος δύο βημάτων |
| κάδος ανακύκλωσης, απορρίμματα | κάδος |
| ολοκληρώθηκε (assignment) | διεκπεραιώθηκε |
| χρονιά | έτος |
| Παραλήπτης (outgoing) | *Απευθύνεται σε* |
| μετανάστευση, πρόβα, rollback | μετάβαση, δοκιμαστική μετάβαση, επιστροφή στην προηγούμενη έκδοση |
| πόρτα, στικάκι | θύρα, μνήμη USB |
| συνθηματικό | κωδικός πρόσβασης |

---

## 4. Style

### 4.1 Voice and register
- Write modern standard monotonic Greek in the **polite plural**: «Πατήστε», «Επιλέξτε», «Ανοίξτε», «Πληκτρολογήστε», «σας». Address the reader directly. Write «Μπορείτε να…», not «Ο χρήστης μπορεί να…».
  - "Press *Αποθήκευση*." → «Πατήστε *Αποθήκευση*.»
  - "You can change it for 30 minutes." → «Μπορείτε να το αλλάξετε για 30 λεπτά.»
- Use **short, active sentences**, one action per sentence in procedures. Do not add, merge or drop content. Describing what the app does in the passive is fine: «αποθηκεύεται», «μεταφέρεται στον κάδο».
- Replace "he or she" / "they" with role nouns or plurals: "the writer can change it" → «οι Συγγραφείς μπορούν να το αλλάξουν». Never write «ο/η».
- Do not use anglicisms where Greek has an established word: ρύθμιση, σύνδεσμος, καρτέλα, μήνυμα. The app keeps some words in Latin; keep them too: banner, webmail, scheduler, Username, Excel, CSV, PDF, QR, IMAP, SMTP.
- **Foreign terms and product names** stay in Latin, are never declined, and take no English -s: τα container, τα image, τα cookie, τα script, τα e-mail. Article genders: ο nginx, ο Apache, η MySQL / MariaDB, το PHP, το Docker, το WSL, το Ubuntu, τα Windows, το XAMPP, το git, το NAS.

### 4.2 Screen labels
- Every label is in *italics*, **copied byte-exact**: capitals, accents, punctuation, «…», arrows, symbols (▾ ✔ ⚙ 💡). Never translate a label, add or change its accents, or decline it.
- Put the declined word outside the italics, or add a classifier noun:
  - "in *Ρυθμίσεις*" → «στις *Ρυθμίσεις*»
  - "the *Εισερχόμενο* section" → «η ενότητα *Εισερχόμενο*»
  - "turn off *Έλεγχοι-περιορισμοί καταχώρισης*" → «απενεργοποιήστε τη ρύθμιση *Έλεγχοι-περιορισμοί καταχώρισης*»
  - "press *Διεκπεραιώθηκε*" → «πατήστε *Διεκπεραιώθηκε*»
- Menu paths keep → exactly as written: «Ανοίξτε τη σελίδα από το μενού χρήστη: *Διαχείριση* → *Χρήστες*.»
- App messages that the English quotes are given **verbatim in Greek from the app**, not translated back: «Καταχωρίστηκε με αριθμό 125/2026.», «Οι αλλαγές αποθηκεύτηκαν.» Variable parts become «…».
- Text that an English-only tool prints (ops.sh `STOPPED: …`, «Already the newest version», Docker *running* / *Up*, log lines) stays in English. So do labels of English programs (Docker Desktop *Settings → General*, XAMPP Control Panel, phpMyAdmin *Export → Quick → SQL*). Explain them in Greek around them.

### 4.3 English glosses after Greek labels
- **Drop a gloss that only translates the label:**
  - "*Διαχειριστής* (administrator)" → «*Διαχειριστής*»
  - "*Σήμερα* (today)" → «*Σήμερα*»
  - "### Κενά στην αρίθμηση (missing numbers)" → «### Κενά στην αρίθμηση»
  - "the *Διεκπεραίωση* (handling) list" → «η λίστα *προς Διεκπεραίωση*»
- **Keep a gloss that explains, translated into Greek:**
  - "*Αρχή έκδοσης* (the sender)" → «*Αρχή έκδοσης* (ο αποστολέας)»
  - "*Υπεύθυνος Πρωτοκόλλου* (protocol manager)" → «*Υπεύθυνος Πρωτοκόλλου*» (role name; nothing to explain)

### 4.4 Roles
- Role names are capitalised wherever the English names the role, even in lower case: administrators → Διαχειριστές, writers → Συγγραφείς, protocol managers → Υπεύθυνοι Πρωτοκόλλου, assigners → Αναθέτοντες, readers → Αναγνώστες.
- Use italics only where the source italicises (role tables, quoted labels).
  - "Only administrators see it." → «Τη βλέπουν μόνο οι Διαχειριστές.»
  - "ask the system operator" → «ρωτήστε τον υπεύθυνο του διακομιστή»

### 4.5 Code and literals: unchanged
- Code blocks, inline code, commands, paths, file names, `.env` variables, placeholders (`<date>`, `<folder>`), search words (`αρ:125/2026`, `κενό:φάκελος`), URLs, typed values (`0.5`, `yes`) and image file names all stay **byte-for-byte**.
- Translate only the prose around them, and comments after `#` inside code blocks.
  - "Run `./ops.sh update`." → «Εκτελέστε `./ops.sh update`.»
  - `./ops.sh backup   # makes a full backup` → `./ops.sh backup   # παίρνει πλήρες αντίγραφο ασφαλείας`

### 4.6 Headings, structure, links, anchors
- Translate every heading. Keep the **same number, order and level** of headings, and the same lists, tables, steps, images and links, in the same order (the parity checks compare them).
- Headings are noun phrases in sentence case, with no final full stop and never all caps: «Καταχώριση πρωτοκόλλου». "Step 1:" → «Βήμα 1:». Numbered sysops headings keep their numbers: «## 2. Δοκιμαστική μετάβαση δίπλα στην παλιά έκδοση».
- Headings that are already Greek labels (e.g. in settings.md, «## Αρχεία → Αντίγραφα ασφαλείας») stay exactly as they are.
- **Link texts that name a page are the Greek title from §1.** Paths between manual pages stay the same (`../admin/backups.md`). External links stay.
- **Paths one level deeper:**
  - Images in `el/<part>/`: `../img/x.png` → `../../img/x.png`
  - Images in `el/README.md`: `img/` → `../img/`
  - The LICENSE link: `../../../LICENSE` → `../../../../LICENSE`
- **Anchors (one rule for everyone):**
  - Every `#fragment` in every link stays **byte-identical** to the English one.
  - On the target page, add the line `<a id="<the English fragment>"></a>` directly before each translated heading that some link targets. This is the same form as the 8 existing anchors.
  - Keep the 8 existing `<a id>` lines unchanged.
  - `python3 tools/manual_parity.py <page>` lists the anchors your page still needs (and every other difference).
  - Example: English `## Who is online` targeted by `users.md#who-is-online` becomes:
    ```
    <a id="who-is-online"></a>
    ## Ποιοι είναι συνδεδεμένοι
    ```
- **Images:** translate the alt text and keep the file: `![The page Αντίγραφα ασφαλείας](../img/admin-backups.png)` → `![Η σελίδα Αντίγραφα ασφαλείας](../../img/admin-backups.png)`.
- Keep the source's bold and italics on the matching Greek words. Bold is for warnings and key facts. Italics are only for screen labels and English program menus.

### 4.7 Fixed phrases

| English | Ελληνικά |
|---|---|
| ## See also (40 pages) | ## Δείτε επίσης |
| **Important:** | **Σημαντικό:** |
| **Note:** | **Σημείωση:** |
| Tip / Warning / Example | Συμβουλή / Προσοχή / Παράδειγμα |
| This page explains … / lists … / says … | Η σελίδα αυτή εξηγεί … / παραθέτει … / λέει … |
| Open it from the user menu: *Διαχείριση* → *…* | Ανοίξτε τη από το μενού χρήστη: *Διαχείριση* → *…* |
| ask the system operator | ρωτήστε τον υπεύθυνο του διακομιστή |
| for example / e.g. / etc. / i.e. | για παράδειγμα / π.χ. / κ.λπ. / δηλ. |
| Setting \| What it does \| Default | Ρύθμιση \| Τι κάνει \| Προεπιλογή |
| On: … Off: … (in settings tables) | Ενεργό: … Ανενεργό: … |
| Key \| Default \| Production \| Meaning | Μεταβλητή \| Προεπιλογή \| Σε παραγωγή \| Σημασία |
| set / check / keep (Production column) | ορίστε / ελέγξτε / αφήστε ως έχει |
| Command \| When \| Changes data? | Εντολή \| Πότε \| Αλλάζει δεδομένα; |
| Message \| Meaning \| What to do | Μήνυμα \| Σημασία \| Τι κάνετε |
| yes / no; Empty | ναι / όχι; Κενό (a typed `yes` stays) |
| Part \| For \| Start here (README) | Μέρος \| Για ποιον \| Ξεκινήστε εδώ |

In `docs/manual/el/README.md`, the line "This is the English edition, written to be translated into Greek once…" becomes:

> Αυτή είναι η ελληνική έκδοση, μεταφρασμένη από την αγγλική, η οποία παραμένει το κείμενο αναφοράς.

### 4.8 Numbers, dates, punctuation
- **Dates** are dd/mm/yyyy (08/12/2026), as the app shows them. Times use the 24-hour clock (14:30).
- **Written-out dates:** «9 Απριλίου 2026». **Date placeholders:** «ηη/μμ/εεεε».
- **Protocol numbers:** N/YYYY (125/2026).
- **Ranges:** en dash («07:00–17:00», «Δευτέρα–Παρασκευή») or «από … έως …».
- **Decimals and thousands in prose:** decimal comma («1,5 GB»), thousands dot («72.000 αρχεία»). Typed values and screen quotes stay as they are.
- **Units** take a space (64 MB, 30 ημέρες). Percentages are written «70%».
- «ημέρες» in settings and values; «μέρες» only in casual phrases (and the label *Εργάσιμες μέρες*).
- **Quotation marks:** Greek «…» for quotes, messages and typed words; “…” only nested inside «…». Never English "…" in prose.
- All-caps Greek has no accents (ΑΡΙΑΔΝΗ, ΕΚΚΡΕΜΟΤΗΤΑ, ΣΦΑΛΜΑ).
- **Keyboard keys** are written in Latin as printed on the keys: Enter, Esc, Ctrl+C, «Ctrl + κλικ». The `/` key stays in backticks where the source has them. Arrows stay as ↑ ↓ ← →.
- Symbols and emoji (⚙ ⓘ ✓ ✔ ✖ ✗ ⚠ ⋮ ⠿ ▴ ▾ ↻ 👁 💡 🔒 ⏳) stay where the source has them.

### 4.9 Names
- Write «Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ» in full at the start of each part, never declined. After that, write «η εφαρμογή».
- ΑΡΙΑΔΝΗ is declined as the app does: η ΑΡΙΑΔΝΗ, της ΑΡΙΑΔΝΗΣ, στην ΑΡΙΑΔΝΗ. "ΑΡΙΑΔΝΗ's manual" → «το εγχειρίδιο της ΑΡΙΑΔΝΗΣ».

---

---

## 5. Settled during the translation (GR01)

The translators' and reviewers' open points, decided, and the words they added. Use them like the rest.

- **Buttons and chips:** «πατήστε» for every button, link, list item and suggestion chip (the keyword chips, the
  related-number chip, the 💡 folder suggestion); «κάντε κλικ σε» only for clicking into an area (a panel, a round
  box). A label after an article: prefer a classifier («το κουμπί *Αποστολή*»); «το *Αποστολή*» is tolerated when the
  noun was just named.
- **Roles that would need an oblique case:** «όσοι έχουν τον ρόλο *Συγγραφέας*», «από όποιον έχει τον ρόλο *Υπεύθυνος
  Πρωτοκόλλου*»: the label stays undeclined.
- **Κλειδί (amends §3.11):** also the two-step set-up key, where the app says so («Γράψτε στην εφαρμογή αυτό το κλειδί»).
- **The scheduler:** «το container `scheduler`» in the sysops pages; in the administrator's pages, inside the app's own
  notice, «η υπηρεσία «scheduler»» as the app writes it.
- **Labels the English splits over two lines** are written on one line in Greek (the parity check reads a label on one
  line only).
- **Tree listings in code blocks** carry their descriptions as `# comments`, so they can be translated.
- **No history in the manual:** «since Batch …» and the like are reworded in both editions (the manual describes the
  application as it is).

| English | Ελληνικά |
|---|---|
| 6-digit code | 6ψήφιος κωδικός (the app's spelling) |
| seasonal / holiday decoration | εποχικός στολισμός (setting *Εποχικός στολισμός …*); «στις γιορτές και το καλοκαίρι» |
| envelope (the e-mail's look), its top strip, stripes | φάκελος αλληλογραφίας, πάνω λωρίδα, ρίγες |
| drag and drop (an e-mail, a file) | σύρετε … και αφήστε το πάνω σε …; not «απόθεση» |
| IMAP subscribe / subscribed | κάνω συνδρομή (subscribe) σε φάκελο · χωρίς συνδρομή; never «εγγραφή» |
| sliders button (opens *Σύνθετη αναζήτηση*) | το κουμπί με τα ρυθμιστικά |
| tooltip | το κείμενο που εμφανίζεται όταν αφήνετε τον δείκτη του ποντικιού πάνω σε … |
| badge, pill, tag | ετικέτα |
| panel (notepad), frame (a settings box) | πλαίσιο |
| preview window | το παράθυρο της προεπισκόπησης |
| spreadsheet | υπολογιστικό φύλλο |
| see-through / opaque (stamp, background) | διάφανη / αδιαφανής · διάφανο φόντο |
| done date | ημερομηνία διεκπεραίωσης |
| mark as done (heading) | Δήλωση διεκπεραίωσης |
| learning (folder suggestions) | εκμάθηση (*Εκμάθηση*) |
| condition, regular expression | συνθήκη, κανονική έκφραση |
| test copy of the application | δοκιμαστική εγκατάσταση (not «αντίγραφο») |
| the "be right back" page | σελίδα συντήρησης |
| archive made by tar/zip | συμπιεσμένο αρχείο · αρχείο zip |
| decrypted; put together | αποκρυπτογραφημένο; συναρμολογείται |
| let go of space / files | αποδέσμευση του χώρου · αποδεσμεύουν τα αρχεία τους |
| the full backups' store (`store/`) | η αποθήκη των πλήρων αντιγράφων |
| self-contained | αυτοτελές |
| password reset (an event in the history) | ορισμός νέου κωδικού |
| administrators are told | ειδοποιούνται (not «ενημερώνονται») |
| the automated tests (CI) | οι αυτοματοποιημένες δοκιμές |
| developer | προγραμματιστής |
| HTTP header; domain name; IP range | κεφαλίδα; όνομα τομέα (domain); περιοχή διευθύνσεων |
| web site; web page | ιστότοπος; ιστοσελίδα |
| process (PHP worker) | διεργασία |
| build cache (Docker) | η cache της δημιουργίας (build) |
| mount (a drive); unpack | προσαρτώ; αποσυμπιέζω |
| virtualization; distribution (WSL); back end (WSL 2) | εικονικοποίηση; διανομή; υπόστρωμα |
| Windows Notepad | Σημειωματάριο (Notepad), the Windows program only |
| PowerShell as administrator | *PowerShell* ως διαχειριστής των Windows |
| SSD / HDD | ο SSD, ο HDD |
| reader (ΑΡΙΑΔΝΗ) | η εφαρμογή ανάγνωσης |
| detach steps | βήματα απόσπασης |

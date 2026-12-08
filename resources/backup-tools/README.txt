ΗΛΕΚΤΡΟΝΙΚΟ ΠΡΩΤΟΚΟΛΛΟ ΘΗΣΕΑΣ: ΠΛΗΡΗ ΑΝΤΙΓΡΑΦΑ ΑΣΦΑΛΕΙΑΣ
(English below)

Τι είναι αυτός ο φάκελος
  Εδώ γράφει η εφαρμογή τα πλήρη αντίγραφα ασφαλείας: τη βάση δεδομένων και όλα τα αρχεία
  (συνημμένα, κάδος, σφραγίδα, λογότυπο).
    copies/    ένας φάκελος για κάθε αντίγραφο (manifest.json: η λίστα του, database.sql.gz: η βάση)
    store/     τα αρχεία όλων των αντιγράφων μία φορά το καθένα, με όνομα το «αποτύπωμά» τους
               (SHA-256), όχι το πραγματικό τους όνομα
    yearly/    τα ετήσια πακέτα
    exports/   τα αντίγραφα που γράφτηκαν ως κανονικοί φάκελοι από τη σελίδα (αν υπάρχει)
  Περιέχει τα πρωτόκολλα και τα συνημμένα τους: κρατήστε τον ιδιωτικό.
  Δεν περιέχει το αρχείο .env του server (κωδικοί, APP_KEY).

ΜΗ διαγράφετε, μετονομάζετε ή αλλάζετε τίποτα μέσα στο copies/ ή στο store/: τα αντίγραφα
μοιράζονται τα αρχεία του store/ και θα χαλάσουν. Αντίγραφα διαγράφονται από τη σελίδα
Αντίγραφα ασφαλείας της εφαρμογής.

Πώς γίνεται ένα αντίγραφο κανονικοί φάκελοι (βάση + αρχεία με τα πραγματικά τους ονόματα)
  α) Διαχειριστής της εφαρμογής: σελίδα «Αντίγραφα ασφαλείας», στη γραμμή του αντιγράφου
     «Εξαγωγή σε φακέλους». Το αποτέλεσμα εμφανίζεται στο exports/<όνομα αντιγράφου>.
  β) Όποιος έχει αυτόν τον φάκελο (π.χ. σε έναν δίσκο USB), χωρίς την εφαρμογή:
       Windows:        διπλό κλικ στο convert-to-folders.cmd: ρωτά ποιο αντίγραφο και πού
                       (προτείνει την Επιφάνεια εργασίας). Αν ο οργανισμός δεν επιτρέπει σενάρια
                       PowerShell σε αυτόν τον υπολογιστή, το λέει: τότε python ή το (α) ή το (γ).
       Linux / macOS:  python3 convert-to-folders.py
                       ή  python3 convert-to-folders.py <όνομα αντιγράφου> <φάκελος>
     Το αντίγραφο μόνο διαβάζεται, δεν αλλάζει. Αν λείπει ή έχει αλλοιωθεί κάποιο αρχείο,
     γράφονται τα υπόλοιπα και το README.txt του αποτελέσματος λέει ποια λείπουν.
  γ) Διαχειριστής συστήματος (στον server):  ./ops.sh export-full <όνομα αντιγράφου> <φάκελος>
  Τα κρυπτογραφημένα αντίγραφα (manifest.json.enc) γίνονται φάκελοι μόνο με το (α) ή το (γ):
  το κλειδί τους είναι μόνο στον server.

Το αποτέλεσμα, <φάκελος>/<όνομα αντιγράφου>/, έχει:
    database.sql.gz   όλη η βάση δεδομένων (mysqldump)
    files/            κάθε αρχείο με τη διαδρομή του (files/arxeio/... τα συνημμένα)
    manifest.json     η λίστα του αντιγράφου
    README.txt        τι είναι το καθένα και πώς διαβάζεται η βάση
  Για να επιστρέψει ένα αντίγραφο στην εφαρμογή: «Επαναφορά» στη σελίδα ή ./ops.sh restore-full,
  ποτέ από αυτούς τους φακέλους.

------------------------------------------------------------------------------------------------

ELECTRONIC PROTOCOL ΘΗΣΕΑΣ: FULL BACKUPS

What this folder is
  The application writes its full backups here: the database and every file
  (attachments, trash, stamp, logo).
    copies/    one folder per backup (manifest.json: its list, database.sql.gz: the database)
    store/     the files of all the backups, each once, named by their fingerprint (SHA-256),
               not by their real name
    yearly/    the yearly packages
    exports/   backups written out as ordinary folders from the page (when there are any)
  It holds the protocols and their attachments: keep it private.
  It does not hold the server's .env file (passwords, APP_KEY).

DO NOT delete, rename or change anything in copies/ or store/: the backups share the files in
store/ and would break. Delete backups on the application's backups page.

How to turn a backup into ordinary folders (the database + the files under their real names)
  a) Administrator of the application: page «Αντίγραφα ασφαλείας», in the backup's row
     «Εξαγωγή σε φακέλους». The result appears in exports/<backup name>.
  b) Anyone with this folder (e.g. on a USB disk), without the application:
       Windows:        double-click convert-to-folders.cmd: it asks which backup and where
                       (it suggests the Desktop). If the organisation does not allow PowerShell
                       scripts on that PC, it says so: then python, or (a) or (c).
       Linux / macOS:  python3 convert-to-folders.py
                       or  python3 convert-to-folders.py <backup name> <folder>
     The backup is only read, never changed. If a file is missing or damaged, the others are
     written and the result's README.txt lists what is missing.
  c) System operator (on the server):  ./ops.sh export-full <backup name> <folder>
  Encrypted backups (manifest.json.enc) only with (a) or (c): their key is only on the server.

The result, <folder>/<backup name>/, holds:
    database.sql.gz   the whole database (mysqldump)
    files/            every file under its path (files/arxeio/... are the attachments)
    manifest.json     the backup's list
    README.txt        what each one is and how to read the database
  To put a backup back into the application: «Επαναφορά» on the page or ./ops.sh restore-full,
  never from these folders.

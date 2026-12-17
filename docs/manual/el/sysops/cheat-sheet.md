# Σύνοψη εντολών του τερματικού

Οι εντολές του υπεύθυνου του διακομιστή σε μία σελίδα, ομαδοποιημένες ανά ερώτηση, η καθεμία με μία γραμμή για το τι
κάνει. Κάθε ομάδα τελειώνει με τη σελίδα του εγχειριδίου που την εξηγεί αναλυτικά: διαβάστε την πριν εκτελέσετε για
πρώτη φορά μια εντολή που **αντικαθιστά δεδομένα**. Για να κρατήσετε αντίγραφο, τυπώστε τη σελίδα από τον
φυλλομετρητή (Print → Save as PDF).

Εκτός αν μια γραμμή γράφει *PowerShell*, πληκτρολογείτε τις εντολές στο παράθυρο του **Ubuntu**, στον φάκελο του
κώδικα:

```bash
cd ~/electronic_protocol      # ο φάκελος του κώδικα: όλες οι παρακάτω εντολές ξεκινούν από εδώ
./ops.sh help                 # οι εντολές του ops.sh, με παραδείγματα
./ops.sh status               # είναι όλα εντάξει: container, έκδοση, τελευταία αντίγραφα, ελεύθερος χώρος
```

Το `ops.sh` σας ζητά να πληκτρολογήσετε `yes` πριν αντικαταστήσει οτιδήποτε, και παίρνει πρώτα αντίγραφο της
τρέχουσας κατάστασης.

## Εγκατάσταση του Docker, της εφαρμογής και νέα εγκατάσταση

**Windows: Docker Desktop και Ubuntu.** Εγκαταστήστε το Docker Desktop από το docker.com (*All-users installation*,
*WSL 2*), ενεργοποιήστε το *Start Docker Desktop when you sign in* και, αφού εγκατασταθεί το Ubuntu, το *WSL
integration* για το Ubuntu. Έπειτα, στο *PowerShell* ως διαχειριστής:

```powershell
wsl --install -d Ubuntu       # εγκαθιστά το Ubuntu στο WSL· κάντε επανεκκίνηση αν σας ζητηθεί και ανοίξτε το Ubuntu μία φορά
```

**Ο κώδικας και οι ρυθμίσεις** (παράθυρο του Ubuntu):

```bash
sudo apt update && sudo apt install -y git      # το git, για τη λήψη του κώδικα
git clone https://github.com/dipelaserasmus-del/electronic_protocol.git ~/electronic_protocol      # ο κώδικας, στον δίσκο του Ubuntu
cd ~/electronic_protocol
cp .env.example .env          # οι ρυθμίσεις, από το πρότυπο
nano .env                     # συμπληρώστε APP_URL, APP_EXTRA_HOSTS, APP_PORT, DB_PASSWORD, DB_ROOT_PASSWORD, MAIL_..., IMAP_...
```

**Εκκίνηση των container:**

```bash
docker compose up -d --build      # δημιουργεί το image (10-20 λεπτά την πρώτη φορά), ξεκινά τα app, db, nginx, scheduler
docker compose exec -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer app composer install --no-dev --optimize-autoloader --no-interaction      # οι βιβλιοθήκες PHP
docker compose exec app php artisan key:generate --force      # γράφει νέο APP_KEY στο .env (μόνο σε νέα εγκατάσταση)
docker compose exec app chmod -R a+rwX storage bootstrap/cache      # ο διακομιστής ιστού μπορεί να γράφει τα αρχεία του και τα αρχεία καταγραφής
docker compose ps                 # και τα τέσσερα container πρέπει να είναι σε λειτουργία (running)
```

**Κενή βάση δεδομένων** (παραλείψτε την όταν φέρνετε δεδομένα με το `import-old` ή από αντίγραφο):

```bash
docker compose exec app php artisan migrate --force --seed      # οι πίνακες, οι πέντε ρόλοι και οι προεπιλεγμένες ρυθμίσεις· κανένας χρήστης
```

Έπειτα ανοίξτε το `APP_URL` στον φυλλομετρητή: η *Εγγραφή* δημιουργεί τον πρώτο Διαχειριστή και η εγγραφή κλείνει.
Μετά:

```bash
./ops.sh restore-test             # μία φορά: δίνει στον χρήστη της βάσης το δικαίωμα που χρειάζεται η μηνιαία δοκιμαστική επαναφορά
./ops.sh disk-report --install    # μία φορά: η σελίδα των αντιγράφων δείχνει τον ελεύθερο χώρο των δίσκων
```

Περισσότερα: [Εγκατάσταση νέου διακομιστή](install.md), [Ρυθμίσεις του διακομιστή](configuration.md), [Τα δεδομένα σε άλλη μονάδα δίσκου](data-on-another-drive.md).

## Τα δεδομένα της παλιάς έκδοσης: βάση, συνημμένα, σφραγίδα, λογότυπο και banner

1. **Στον παλιό διακομιστή**, κάντε εξαγωγή της βάσης με το phpMyAdmin (`http://localhost/phpmyadmin`): η βάση →
   *Export* → *Quick*, *SQL* → *Export*. Αποθηκεύστε την ως `C:\move\protocol.sql`.
2. **Η σφραγίδα:** βάλτε τον φάκελο `stamp` (`template.json` και `emblem.png`) στον φάκελο του κώδικα ως
   `local-data/stamp`. Το `import-old` τη φορτώνει μόνο του.
3. **Όλα με μία εντολή** (βάση, συνημμένα, κάδος, σφραγίδα):

```bash
./ops.sh import-old /mnt/c/move/protocol.sql "/mnt/c/xampp/htdocs/<old folder>/storage/app"      # ζητά yes· αντίγραφο, αντιγραφή αρχείων, φόρτωση βάσης, migrate, αρχεία στη θέση τους, σφραγίδα
```

Το δεύτερο όρισμα είναι ο φάκελος `storage\app` της παλιάς έκδοσης (αυτός που περιέχει το `arxeio`)· ένας σύνδεσμος
φακέλου (junction) σε άλλη μονάδα δίσκου δεν πειράζει. Η γραμμή «PDFs whose old stamp is taken out» πρέπει να γράφει 0.

**Μόνο η σφραγίδα**, αργότερα ή ξανά:

```bash
docker compose exec app php artisan stamp:import local-data/stamp --preview      # μόνο τη σχεδιάζει: δείτε το local-data/stamp/preview.png
docker compose exec app php artisan stamp:import local-data/stamp                # αντικαθιστά την τρέχουσα σφραγίδα
docker compose exec app php artisan stamp:old                                    # μετρά τα αρχεία με την παλιά σφραγίδα μέσα: πρέπει να γράφει 0
```

**Το λογότυπο και το banner** δεν έχουν εντολή: τα ανεβάζει ένας Διαχειριστής στις *Ρυθμίσεις → Λογότυπο και banner*
(τετράγωνο λογότυπο, τουλάχιστον 144 × 144· banner περίπου 5:1, πλάτος τουλάχιστον 1200).

**Τα βήματα του `import-old` με το χέρι**, αν χρειαστεί να επαναλάβετε μόνο ένα από αυτά. Η γραμμή που αδειάζει τα
`arxeio` και `trash` εκτελείται **μόνο κατά τη μετάβαση**, ποτέ όταν δουλεύουν ήδη χρήστες στη νέα έκδοση: το
`attachments:import` δεν αντικαθιστά ποτέ ένα αρχείο που υπάρχει ήδη, οπότε χωρίς αυτήν ένα αρχείο της δοκιμαστικής
μετάβασης θα έμενε παλιό.

```bash
mkdir -p local-data/server-files
cp -rL "/mnt/c/xampp/htdocs/<old folder>/storage/app/." local-data/server-files/ 2> local-data/copy-errors.txt      # αντιγράφει τα παλιά αρχεία (ακολουθεί τους συνδέσμους φακέλων)
sed -E '/^(CREATE DATABASE|USE) /d' /mnt/c/move/protocol.sql | docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" --default-character-set=utf8mb4 "$MYSQL_DATABASE"'      # φορτώνει την εξαγωγή: αντικαθιστά τη βάση
docker compose exec app php artisan migrate:adopt-legacy                          # σημειώνει τους παλιούς πίνακες ως ήδη δημιουργημένους
docker compose exec app php artisan migrate --force                               # τους φέρνει στη νέα έκδοση
docker compose exec app sh -c 'k=storage/app/.backups-kept; rm -rf "$k"; [ ! -d storage/app/arxeio/backups ] || mv storage/app/arxeio/backups "$k"; rm -rf storage/app/arxeio storage/app/trash; mkdir -p storage/app/arxeio; [ ! -d "$k" ] || mv "$k" storage/app/arxeio/backups'      # αδειάζει τα arxeio και trash (μόνο τα αρχεία της δοκιμαστικής μετάβασης), κρατώντας τα αντίγραφα της εφαρμογής
docker compose exec app php artisan attachments:import local-data/server-files --apply      # βάζει κάθε αρχείο εκεί που λέει η βάση
docker compose exec app php artisan attachments:fill-metadata                     # μεγέθη και αποτυπώματα των αρχείων
docker compose exec app php artisan folders:glossary --apply                      # οι περιγραφές των φακέλων αρχειοθέτησης και οι συμφωνημένες συγχωνεύσεις
docker compose exec app chmod -R a+rwX storage/app
```

Περισσότερα: [Μετάβαση από την παλιά έκδοση](moving-from-the-old-version.md) (με τη δοκιμαστική μετάβαση και τους ελέγχους), [`ops.sh` → import-old](ops-sh.md#import-old-the-old-versions-data-into-the-new-one), [Λογότυπο και banner](../admin/branding.md).

## Ενημέρωση σε νέα έκδοση, ή επιστροφή

```bash
./ops.sh update               # δείχνει τι νέο υπάρχει, ζητά yes, παίρνει αντίγραφο, φέρνει τον νέο κώδικα, rebuild αν χρειάζεται, migrate, ανοίγει ξανά
./ops.sh update --again       # μετά από ενημέρωση που απέτυχε, αφού διορθωθεί η αιτία: τα βήματα ξανά στον ίδιο κώδικα
./ops.sh update --back        # επιστροφή στην προηγούμενη έκδοση, με το αντίγραφο εκείνης της ενημέρωσης (χάνονται όσα καταχωρίστηκαν μετά)
./ops.sh update --back ~/protocol-backups/before-update-<date>_<time>      # το ίδιο, από το αντίγραφο που ορίζετε
```

Μετά από μια επιστροφή, το `./ops.sh update` φέρνει ξανά τη νεότερη έκδοση.

**Ενημερώσεις ασφαλείας των PHP, MySQL και nginx** (κάθε λίγους μήνες):

```bash
docker compose build --pull       # το image της εφαρμογής ξανά, από το νεότερο image του Ubuntu
docker compose pull db nginx      # τα νεότερα mysql:8.4 και nginx:stable
docker compose up -d              # αντικαθιστά τα container που άλλαξαν· τα δεδομένα μένουν
./ops.sh cleanup                  # αφαιρεί τα παλιά image που έμειναν
```

**Ποια έκδοση εκτελείται:**

```bash
git log -1 --format='%h %ci %s'                     # η έκδοση του κώδικα
docker compose exec app php artisan about           # Laravel, PHP, περιβάλλον, debug
docker compose exec app php artisan migrate:status  # κάθε γραμμή πρέπει να γράφει Ran
```

Περισσότερα: [Ενημερώσεις της εφαρμογής](updates.md), [`ops.sh` → update](ops-sh.md#update-a-new-version).

## Πλήρη αντίγραφα: δημιουργία, επαναφορά, δοκιμή

**Όλα σε έναν φάκελο, μαζί με το `.env`** (το μόνο αντίγραφο που περιέχει τους κωδικούς· κρατήστε το ιδιωτικό):

```bash
./ops.sh backup                            # στο ~/protocol-backups/protocol-backup-<date>_<time>
./ops.sh backup /mnt/e/protocol-backups    # κατευθείαν σε εξωτερικό δίσκο (E:)
./ops.sh restore ~/protocol-backups/protocol-backup-<date>_<time>      # επαναφορά: βάση και αρχεία (πρώτα αντίγραφο της τρέχουσας κατάστασης)
```

**Τα πλήρη αντίγραφα της εφαρμογής** (αυτά της *Διαχείριση → Αντίγραφα ασφαλείας*):

```bash
docker compose exec -u www-data app php artisan backups:full --now     # ένα πλήρες αντίγραφο τώρα (βάση και κάθε αρχείο)
docker compose exec app php artisan backups:full --list                # τα πέντε τελευταία
./ops.sh restore-full                      # η λίστα, νεότερο πρώτο
./ops.sh restore-full full-<date>_<time>   # το ελέγχει, παίρνει αντίγραφο ασφαλείας, κάνει επαναφορά, αποσυνδέει όλους
./ops.sh restore-test                      # φορτώνει το νεότερο πλήρες αντίγραφο σε δοκιμαστική βάση και το ελέγχει· δεν αλλάζει τίποτα
```

**Έλεγχος ενός αρχείου βάσης με το χέρι:**

```bash
gunzip -t storage/app/arxeio/backups/full-backups/copies/full-<date>_<time>/database.sql.gz && echo "file OK"
zcat storage/app/arxeio/backups/full-backups/copies/full-<date>_<time>/database.sql.gz | tail -n 1     # πρέπει να αρχίζει με -- Dump completed
```

**Μόνο όταν το ζητά ένα μήνυμα, ή σε νέο υπολογιστή** (ο φάκελος όπως τον βλέπει η εφαρμογή):

```bash
./ops.sh restore-full --recover /mnt/offsite/full-backups/copies/full-<date>_<time>      # η επαναφορά έκτακτης ανάγκης, χωρίς αντίγραφο ασφαλείας πρώτα
```

Περισσότερα: [Αντίγραφα ασφαλείας και επαναφορά](backups-and-restore.md) (και [ένας εντελώς νέος υπολογιστής](backups-and-restore.md#a-whole-new-pc), [από τα πλήρη αντίγραφα](backups-and-restore.md#a-whole-new-pc-from-the-applications-full-backups)), [`ops.sh` → restore-full](ops-sh.md#restore-full-put-back-a-full-backup-of-the-application).

## Ένα πλήρες αντίγραφο ως απλοί φάκελοι

Τα πλήρη αντίγραφα κρατούν κάθε αρχείο μία φορά, με το αποτύπωμά του. Για ένα αντίγραφο με κανονικούς φακέλους και
ονόματα αρχείων:

```bash
./ops.sh export-full                                       # η λίστα, νεότερο πρώτο
./ops.sh export-full full-<date>_<time> /mnt/e/exports     # γράφει το /mnt/e/exports/full-<date>_<time>: database.sql.gz, files/, manifest.json, README.txt
```

**Χωρίς την εφαρμογή** (άλλος υπολογιστής, ο διακομιστής χάθηκε), στον φάκελο `full-backups` του δίσκου των αντιγράφων:

```bash
python3 convert-to-folders.py full-<date>_<time> /mnt/e/exports      # το ίδιο αποτέλεσμα, χωρίς Docker· στα Windows διπλό κλικ στο convert-to-folders.cmd
```

Ένα κρυπτογραφημένο αντίγραφο χρειάζεται το κλειδί του `.env`: μόνο το `export-full` το διαβάζει. Ένας Διαχειριστής
μπορεί επίσης να πατήσει *Εξαγωγή σε φακέλους* στη γραμμή του αντιγράφου.

Περισσότερα: [Αντίγραφα ασφαλείας και επαναφορά → Ένα αντίγραφο ως απλοί φάκελοι](backups-and-restore.md#normal-folders-without-the-application), [`ops.sh` → export-full](ops-sh.md#export-full-a-full-backup-as-normal-folders).

## Επιστροφή στην παλιά έκδοση (XAMPP)

Το `export-old` γράφει τα **τρέχοντα** δεδομένα της εφαρμογής στη μορφή της παλιάς έκδοσης και **κλείνει** τη νέα
έκδοση:

```bash
./ops.sh export-old /mnt/c/move-back       # ζητά yes· αντίγραφο, γράφει τα protocol-for-old-version.sql, storage-app\arxeio, \trash, README-for-old-version.txt
tail -n 1 /mnt/c/move-back/for-old-version-*/protocol-for-old-version.sql      # πρέπει να αρχίζει με -- Export completed
```

Για επιστροφή με τα δεδομένα **ενός πλήρους αντιγράφου**, κάντε πρώτα επαναφορά εκείνου του αντιγράφου, μετά εξαγωγή:

```bash
./ops.sh restore-full full-<date>_<time>   # αντικαθιστά τα τρέχοντα δεδομένα (πρώτα αντίγραφο ασφαλείας)
./ops.sh export-old /mnt/c/move-back
```

Έπειτα ακολουθήστε το `README-for-old-version.txt` στα Windows. Το τελευταίο βήμα του από αυτή την πλευρά:

```bash
docker compose stop                                # αφήνει τη θύρα 80 στο XAMPP· κρατά τα πάντα (ποτέ down -v)
docker compose exec app php artisan up             # αντί γι' αυτό, για να ανοίξει ξανά η νέα έκδοση
```

Ξανά εμπρός αργότερα: `./ops.sh import-old` με νέα εξαγωγή από το phpMyAdmin (η παραπάνω ενότητα).

Περισσότερα: [Επιστροφή στην παλιά έκδοση και ξανά εμπρός](back-to-the-old-version.md), [`ops.sh` → export-old](ops-sh.md#export-old-the-way-back-to-the-old-version).

## Χώρος στον δίσκο: έλεγχος και αποδέσμευση

**Έλεγχος:**

```bash
./ops.sh status                    # ελεύθερος χώρος: κάθε μονάδα δίσκου των Windows, και ποια έχει τον δίσκο του Ubuntu
df -h /mnt/c /mnt/e                # ο πραγματικός ελεύθερος χώρος των C: και E: (όχι df -h ~: δείχνει 1 TB)
du -sh storage/app/arxeio storage/app/arxeio/backups storage/logs      # συνημμένα, τα αντίγραφα της εφαρμογής, αρχεία καταγραφής
docker system df                   # Docker: image, container, cache του build, το volume της βάσης
```

**Αποδέσμευση:**

```bash
./ops.sh cleanup                   # δείχνει παλιά αντίγραφα πριν από αλλαγές, υπολείμματα, αχρησιμοποίητα image· ζητά yes· λέει πόσο χώρο ελευθέρωσε
./ops.sh cleanup --keep 5          # κρατά τα 5 νεότερα αντίγραφα πριν από αλλαγές αντί για 3
docker builder prune -f            # όλη η cache του build του Docker, αν ο καθαρισμός δεν έφτασε
```

**Ποτέ** `docker volume prune` ή `docker compose down -v`: η βάση δεδομένων είναι volume του Docker. Τα αντίγραφα της
ίδιας της εφαρμογής διαγράφονται στη σελίδα *Αντίγραφα ασφαλείας*, όχι με το χέρι.

**Επιστροφή του χώρου στα Windows** (ένας εικονικός δίσκος μόνο μεγαλώνει· μετά από μεγάλο καθαρισμό, εκτός ωραρίου):

```bash
docker compose exec app php artisan down      # κλείνει την εφαρμογή
```

Κλείστε το Docker Desktop και έπειτα, στο *PowerShell* ως διαχειριστής:

```powershell
cd \\wsl$\Ubuntu\home\<your user>\electronic_protocol
powershell -ExecutionPolicy Bypass -File tools\windows\compact-wsl-disks.ps1      # trim, τερματισμός του WSL, συμπύκνωση των δίσκων του Ubuntu και του Docker
```

Ξεκινήστε το Docker Desktop και έπειτα `docker compose exec app php artisan up`.

Περισσότερα: [Καθημερινή λειτουργία → Χώρος στον δίσκο](daily-operation.md#disk-space), [Τα δεδομένα σε άλλη μονάδα δίσκου → Ελεύθερος χώρος](data-on-another-drive.md#free-space-and-getting-it-back), [`ops.sh` → cleanup](ops-sh.md#cleanup-what-piles-up).

## Ένας Διαχειριστής δεν μπορεί να συνδεθεί

**Νέος κωδικός** για έναν Διαχειριστή (όταν ούτε το e-mail λειτουργεί). Αλλάξτε το `admin` και τον κωδικό:

```bash
docker compose exec app php artisan tinker --execute="App\Models\User::where('username', 'admin')->first()->update(['password' => Illuminate\Support\Facades\Hash::make('a-new-long-password')]);"
```

**Χαμένο κινητό** (*Έλεγχος δύο βημάτων*):

```bash
docker compose exec app php artisan users:reset-2fa admin      # αφαιρεί τον κωδικό κινητού του χρήστη· ρυθμίζεται ξανά στην επόμενη σύνδεση
docker compose exec app php artisan users:reset-2fa --all      # για όλους τους χρήστες: απαραίτητο μετά από νέο APP_KEY
```

Η *Εγγραφή* (η εγγραφή του πρώτου Διαχειριστή) είναι ανοιχτή μόνο σε βάση **χωρίς ενεργό Διαχειριστή**, και μόνο όσο
δεν υπάρχει το `storage/conf/.denyregister`. Σε διακομιστή με δεδομένα (μετά το `import-old` ή μια επαναφορά) μένει
κλειστή: δώστε σε έναν Διαχειριστή νέο κωδικό όπως παραπάνω.

Περισσότερα: [Αντιμετώπιση προβλημάτων → Προβλήματα σύνδεσης](troubleshooting.md#sign-in-problems), [Εγκατάσταση νέου διακομιστή → Ο πρώτος Διαχειριστής](install.md#6-the-first-administrator), [Εργαλεία γραμμής εντολών → Χρήστες](commands.md#users).

## Ποτέ στον διακομιστή

`docker compose down -v`, `docker volume prune`, και τα `php artisan` `migrate:fresh`, `migrate:refresh`,
`migrate:reset`, `migrate:rollback`, `db:wipe` (και `db:seed` σε βάση με δεδομένα): διαγράφουν τη βάση δεδομένων.
Ούτε ποτέ το `./dev.sh`: είναι το εργαλείο των προγραμματιστών.

Περισσότερα: [Εργαλεία γραμμής εντολών → Ποτέ στον διακομιστή](commands.md#never-on-the-server).

## Δείτε επίσης

- [`ops.sh`: το εργαλείο του υπεύθυνου του διακομιστή](ops-sh.md): κάθε εντολή βήμα προς βήμα, και τι σημαίνουν τα μηνύματά του.
- [Εργαλεία γραμμής εντολών](commands.md): κάθε εντολή `artisan`.
- [Αντιμετώπιση προβλημάτων](troubleshooting.md).

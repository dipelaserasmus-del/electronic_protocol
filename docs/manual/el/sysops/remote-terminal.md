# Απομακρυσμένο τερματικό (SSH)

Πώς ανοίγετε το τερματικό Ubuntu του διακομιστή από έναν άλλο υπολογιστή του γραφείου (Linux, macOS ή Windows), ώστε ο
υπεύθυνος του διακομιστή να εκτελεί το `./ops.sh` χωρίς να κάθεται μπροστά στον διακομιστή. Όλα γίνονται μία φορά, στα
**Windows** του διακομιστή (στο *PowerShell* ως διαχειριστής) και σε κάθε υπολογιστή-πελάτη. Στην εφαρμογή δεν
αλλάζει τίποτα.

Στα παραδείγματα: `<server>` είναι το όνομα του υπολογιστή-διακομιστή, `<user>` ο λογαριασμός του στα Windows (ένας
διαχειριστής), `<short>` ένα σύντομο όνομα που διαλέγετε, `<pc name>` το όνομα του υπολογιστή-πελάτη, `192.168.1.10`
μια διεύθυνση του δικτύου του γραφείου.

<a id="which-ssh-server-windows-own"></a>
## Ποιος διακομιστής SSH: αυτός των Windows

Χρησιμοποιήστε τον **διακομιστή OpenSSH των Windows**, με το Ubuntu ως κέλυφος (shell). Όχι έναν διακομιστή SSH μέσα
στο Ubuntu (WSL):

- με το προεπιλεγμένο δίκτυο του WSL (NAT) οι άλλοι υπολογιστές δεν φτάνουν σε τίποτα που ακούει μέσα στο Ubuntu·
- το WSL προωθεί τις θύρες στις οποίες ακούει το Ubuntu στο `localhost` των Windows, οπότε ένας διακομιστής SSH στο
  Ubuntu μπορεί να πιάσει τη θύρα 22 και να εμποδίσει αυτόν των Windows. Αν υπάρχει, απενεργοποιήστε τον στο Ubuntu:
  ```bash
  sudo systemctl disable --now ssh.socket ssh.service
  ```
  (και οι δύο μονάδες: από το Ubuntu 22.10 το `ssh.socket` ακούει στη θύρα 22 και ξεκινά την υπηρεσία όταν χρειαστεί·
  ή αφαιρέστε τον: `sudo apt remove openssh-server`).

**Μην** αλλάξετε το WSL σε `networkingMode=mirrored` (στο `.wslconfig`) γι' αυτό: με αυτή τη ρύθμιση οι θύρες της
εφαρμογής που δημοσιεύει το Docker Desktop (η 80, και η 8090 μιας πρόβας) σταμάτησαν να απαντούν από τους άλλους
υπολογιστές, ενώ το `localhost` στον διακομιστή λειτουργούσε ακόμη. Αν μπήκε: αφαιρέστε τη γραμμή, `wsl --shutdown`, και
ξεκινήστε ξανά το Ubuntu.

<a id="install-the-ssh-server-on-windows"></a>
## Εγκατάσταση του διακομιστή SSH στα Windows

Στο *PowerShell* ως διαχειριστής. Ο συνηθισμένος τρόπος είναι:

```powershell
Add-WindowsCapability -Online -Name OpenSSH.Server~~~~0.0.1.0
```

Σε υπολογιστή του οποίου το Windows Update διαχειρίζεται κεντρικά (WSUS, όπως σε πολλά σχολικά δίκτυα) αυτό μπορεί να
κολλήσει γύρω στο 50 %. Το `dism` δείχνει αντί γι' αυτό την αιτία:

```powershell
dism /Online /Add-Capability /CapabilityName:OpenSSH.Server~~~~0.0.1.0
```

Το σφάλμα `0x800f0954` σημαίνει ότι το εμποδίζει η κεντρική διαχείριση. Τότε εγκαταστήστε τον με το `winget`:

```powershell
winget install Microsoft.OpenSSH.Preview
```

Εγκαθιστά την υπηρεσία `sshd`· οι ρυθμίσεις της βρίσκονται στο `C:\ProgramData\ssh\`.

<a id="start-it-with-windows-with-ubuntu-as-the-shell"></a>
## Εκκίνηση μαζί με τα Windows, με το Ubuntu ως κέλυφος

```powershell
Set-Service -Name sshd -StartupType Automatic
Start-Service sshd
New-ItemProperty -Path "HKLM:\SOFTWARE\OpenSSH" -Name DefaultShell -Value "C:\Windows\System32\wsl.exe" -PropertyType String -Force
```

Μια σύνδεση ανοίγει πλέον το Ubuntu, στο `/mnt/c/Users/<user>` (τον φάκελο του χρήστη στα Windows). Πηγαίνετε πρώτα
στον φάκελο του κώδικα:

```bash
cd ~/electronic_protocol
```

<a id="the-firewall-and-the-network"></a>
## Το τείχος προστασίας και το δίκτυο

Η εγκατάσταση δημιουργεί έναν κανόνα του τείχους προστασίας για τη θύρα 22. Με το `winget` το όνομά του είναι ένας
κωδικός μέσα σε άγκιστρα (`{…}`). Δείτε τον:

```powershell
Get-NetFirewallRule | Where-Object { $_.DisplayName -like "*SSH*" } | Format-Table Name, DisplayName, Enabled, Profile
```

Πρέπει να είναι `Enabled` `True` και `Profile` μόνο `Private` (ποτέ `Public`). Για να αλλάξετε έναν κανόνα με όνομα σε
άγκιστρα, βάλτε το όνομα σε απλά εισαγωγικά, για παράδειγμα `Set-NetFirewallRule -Name '{…}' -Profile Private`: χωρίς
εισαγωγικά το PowerShell παίρνει τα άγκιστρα για μπλοκ κώδικα (script block).

Το δίκτυο του διακομιστή πρέπει να είναι *Private* (*Settings → Network & internet → Ethernet → Network profile type*).

Ελέγξτε ότι ακούει:

```powershell
netstat -ano | findstr ":22 "
```

Μια γραμμή `TCP 0.0.0.0:22 … LISTENING` είναι σωστή.

<a id="sign-in-with-a-key-not-a-password"></a>
## Σύνδεση με κλειδί, όχι με κωδικό

Σε κάθε **πελάτη** (Linux ή macOS, σε τερματικό), δημιουργήστε μία φορά ένα κλειδί:

```bash
ssh-keygen -t ed25519 -C "<pc name>"
cat ~/.ssh/id_ed25519.pub
```

Η δεύτερη εντολή τυπώνει μία γραμμή που αρχίζει με `ssh-ed25519`: το δημόσιο κλειδί. Στον **διακομιστή**, για
λογαριασμό διαχειριστή τα κλειδιά μπαίνουν σε ένα αρχείο για όλους τους διαχειριστές,
`C:\ProgramData\ssh\administrators_authorized_keys` (όχι στον φάκελο `.ssh` του χρήστη). Στο *PowerShell* ως
διαχειριστής, στον διακομιστή:

```powershell
Add-Content -Path C:\ProgramData\ssh\administrators_authorized_keys -Value '<the key line>'
icacls.exe "C:\ProgramData\ssh\administrators_authorized_keys" /inheritance:r /grant "*S-1-5-32-544:F" /grant "*S-1-5-18:F"
```

Η γραμμή `icacls` χρειάζεται: ο διακομιστής αγνοεί το αρχείο αν μπορούν να το αλλάξουν και άλλοι. Ονομάζει τις ομάδες
με τους αριθμούς τους (`*S-1-5-32-544` = Administrators, `*S-1-5-18` = SYSTEM), που είναι ίδιοι σε κάθε γλώσσα των
Windows: σε ελληνικά Windows το όνομα `Administrators` δεν βρίσκεται.

Το ίδιο γίνεται και από τον πελάτη: συνδεθείτε με τον κωδικό (`ssh <user>@<server>.local`), πληκτρολογήστε
`powershell.exe`, μετά τη γραμμή `Add-Content`. Αν απαντήσει *access denied*, κάντε το στον διακομιστή.

**Μη χρησιμοποιήσετε το `ssh-copy-id`**: με το Ubuntu ως κέλυφος γράφει το κλειδί στο `~/.ssh` του Ubuntu, που ο
διακομιστής SSH των Windows δεν διαβάζει.

Έλεγχος από τον πελάτη: το `ssh <user>@<server>.local` πρέπει να συνδέεται **χωρίς** να ζητά κωδικό.

<a id="then-switch-off-passwords"></a>
### Μετά, απενεργοποίηση των κωδικών

Όταν κάθε πελάτης συνδέεται με το κλειδί του, στο *PowerShell* ως διαχειριστής:

```powershell
(Get-Content C:\ProgramData\ssh\sshd_config) -replace '^#?PasswordAuthentication .*','PasswordAuthentication no' | Set-Content C:\ProgramData\ssh\sshd_config
Restart-Service sshd
```

Η επανεκκίνηση μπορεί να κόψει τη σύνδεση στην οποία την πληκτρολογήσατε: κρατήστε ανοιχτή και δεύτερη σύνδεση, και
δοκιμάστε μια νέα σύνδεση πριν την κλείσετε.

<a id="a-short-name-on-the-client"></a>
### Ένα σύντομο όνομα στον πελάτη

Στο `~/.ssh/config` του πελάτη:

```
Host <short>
    HostName <server>.local
    User <user>
```

Μετά αρκεί `ssh <short>`. Αν το όνομα `<server>.local` δεν βρίσκεται, χρησιμοποιήστε τη διεύθυνση του διακομιστή
(`HostName 192.168.1.10`).

<a id="what-works-differently-over-ssh"></a>
## Τι λειτουργεί διαφορετικά μέσω SSH

- **Εντολές στην ίδια γραμμή** (`ssh <short> "./ops.sh status"`) μπορεί να μη λειτουργούν: τα Windows δίνουν την εντολή
  στο `wsl.exe` σε μορφή που δεν δέχεται. Συνδεθείτε, και μετά πληκτρολογήστε την εντολή.
- **Η αντιγραφή αρχείων** (`scp`, `sftp`) εξυπηρετείται από τα Windows, όχι από το Ubuntu: οι διαδρομές στον διακομιστή
  είναι διαδρομές των Windows. Μια σχετική διαδρομή ξεκινά στο `C:\Users\<user>`· μια απόλυτη γράφεται
  `/C:/Users/<user>/…`. Οι φάκελοι του ίδιου του Ubuntu (`~/protocol-backups`, ο φάκελος του κώδικα) δεν είναι
  προσβάσιμοι έτσι. Το `C:\` των Windows είναι το `/mnt/c` στο Ubuntu, οπότε μεταφέρετε τα αρχεία μέσω ενός φακέλου που
  βλέπουν και τα δύο, για παράδειγμα `C:\Users\<user>\transfer`:
  ```bash
  # once, signed in to the server (Ubuntu)
  mkdir -p /mnt/c/Users/<user>/transfer
  # on the client
  scp backup.tar.gz <short>:transfer/
  # then, signed in to the server (Ubuntu)
  cp /mnt/c/Users/<user>/transfer/backup.tar.gz ~/
  ```
- **Η δημιουργία του image της εφαρμογής** μέσω SSH σταματά με *error getting credentials … A specified logon session
  does not exist*: το Docker Desktop φυλάει τα στοιχεία σύνδεσής του στη Διαχείριση διαπιστευτηρίων των Windows, όπου
  δεν φτάνει μια σύνδεση με κλειδί. Η λύση, επιβεβαιωμένη στον διακομιστή με την ενσωμάτωση WSL του Docker Desktop
  (βρέθηκαν τα compose και buildx, το image ξαναδημιουργήθηκε, τα δημόσια images κατέβηκαν χωρίς σύνδεση): **κενές
  ρυθμίσεις Docker**. Αφού το SSH είναι ο συνήθης τρόπος πρόσβασης, ορίστε τις **μία φορά, μόνιμα**, συνδεδεμένοι
  μέσω SSH:
  ```bash
  mkdir -p ~/.docker-nocreds && echo '{}' > ~/.docker-nocreds/config.json
  echo 'export DOCKER_CONFIG=$HOME/.docker-nocreds' >> ~/.bashrc
  ```
  Μετά αποσυνδεθείτε και συνδεθείτε ξανά (νέα σύνδεση SSH) και ελέγξτε: το `echo $DOCKER_CONFIG` δείχνει
  `/home/<user>/.docker-nocreds`. Από εκεί και πέρα το `./ops.sh update` δημιουργεί το image και μέσω SSH.
  - *Τι χάνετε:* μια σύνδεση στο Docker Hub αποθηκευμένη στο Docker Desktop δεν χρησιμοποιείται σε αυτές τις συνδέσεις.
    Η εφαρμογή δεν χρειάζεται καμία: χρησιμοποιεί μόνο δημόσια images.
  - *Για να το αναιρέσετε:* σβήστε τη γραμμή `export DOCKER_CONFIG=…` από το `~/.bashrc` και συνδεθείτε ξανά.
  - *Μόνο μία φορά, αντί γι' αυτό:* βάλτε `DOCKER_CONFIG=~/.docker-nocreds` μπροστά από τη μία εντολή, π.χ.
    `DOCKER_CONFIG=~/.docker-nocreds ./ops.sh update --again`.

  Το `./ops.sh` εξηγεί το σφάλμα και τυπώνει αυτούς τους τρόπους, με τις εντολές ελέγχου για όταν έχετε αμφιβολία· ή
  εκτελέστε την εντολή στο δικό του παράθυρο Ubuntu του διακομιστή ([Ενημερώσεις της εφαρμογής: Αν ένα βήμα
  αποτύχει](updates.md#if-a-step-fails)). Οι ενημερώσεις που δεν ξαναδημιουργούν το image, τα αντίγραφα ασφαλείας και οι
  επαναφορές λειτουργούν σε κάθε περίπτωση μέσω SSH.
- **Μια σύνδεση που κόβεται** σταματά την εντολή που έτρεχε σε αυτήν. Μια ενημέρωση που διακόπηκε ολοκληρώνεται με
  `./ops.sh update --again` (παίρνει πρώτα νέο αντίγραφο ασφαλείας και εκτελεί ξανά κάθε βήμα).

<a id="from-outside-the-office"></a>
## Από έξω από το γραφείο

**Ποτέ** μην προωθήσετε τη θύρα 22 από τον δρομολογητή (router) του γραφείου στον διακομιστή. Αν ο υπεύθυνος του
διακομιστή πρέπει να φτάνει στον διακομιστή από το σπίτι, εγκαταστήστε το **Tailscale** (ένα VPN) στα Windows του
διακομιστή και στον πελάτη, και βάλτε στο `HostName` το όνομα ή τη διεύθυνση του διακομιστή στο Tailscale. Δείτε και
[Ασφάλεια: Πρόσβαση από έξω από το γραφείο](security.md#reaching-it-from-outside-the-office-only-if-the-owner-decides-so).

## Δείτε επίσης

- [Καθημερινή λειτουργία](daily-operation.md): η υπηρεσία SSH μετά από επανεκκίνηση
- [Ενημερώσεις της εφαρμογής](updates.md)
- [`ops.sh`: το εργαλείο του υπεύθυνου του διακομιστή](ops-sh.md)
- [Ασφάλεια](security.md)

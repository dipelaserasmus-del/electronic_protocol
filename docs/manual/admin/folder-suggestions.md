# Suggested folder

When a protocol is registered, the application can suggest its folder (*Φάκελος*). It learns the suggestion from the
protocols already registered: the words of their subject, the names of their attachments and their sender. For
example, if the e-mails of one sender with «άδεια» in the subject usually go to one folder, a new such e-mail gets that
folder as a suggestion.

The suggestion is only a help: the user clicks it to choose that folder, or ignores it. It is **off** until an
administrator turns it on.

Users see it under *Φάκελος* in the *Εισερχόμενα* and in the form of a new protocol: *💡 Πρόταση: Φ.12 · …*, one
folder, without a percentage. A click chooses it; the mouse over it shows the words it went by (*θέμα: …,
αποστολέας: …*).

![A suggested folder under Φάκελος](../img/user-folder-suggestion.png)

The suggestion comes from your **rules** (if this, then that), or else from what the application **learned**.

## Learning

Open *Ρυθμίσεις* from the user menu, then *Προτεινόμενος φάκελος* on the left. Only administrators see it. The
section has the [settings](#the-settings) at the top; under them the state, *Εκμάθηση* and *Κανόνες*.

![Ρυθμίσεις → Προτεινόμενος φάκελος, under the settings](../img/admin-folder-suggestions.png)

1. Under *Εκμάθηση*, choose which protocols to learn from:
   - *Τελευταίες 360 ημέρες* (the usual choice);
   - *Όλα τα έτη*;
   - *Από – έως*: two dates.
2. Click *Εκμάθηση τώρα*. Months of protocols take less than a second.
3. *Κατάσταση* shows the last learning: when, by whom, the period, how many protocols and folders.

*Αποδοχή* in *Κατάσταση* says how often users took the suggestion: of the new protocols registered with a suggestion
shown, how many got the suggested folder and how many another one, for the last 30 days and in all. Only these
numbers are kept, one line per day: not which protocol, user or folder.

Only protocols **with a folder** are learned from. What was learned before is replaced each time. Learning does not run
by itself: run it again from time to time (for example once a month), or turn on *Εκμάθηση σε κάθε καταχώριση* below.
Each run is recorded in the [action history](history.md).

## Rules

On the same page, under *Κανόνες*. A rule says: *if* the subject, the sender's address, the sender's name or a file's
name contains / starts with / is exactly some text, or matches a regular expression, *then* suggest this folder.

![Κανόνες: a new rule and its Δοκιμή](../img/admin-folder-suggestion-rules.png)

1. Click *Νέος κανόνας*.
2. *Όνομα*: a name you will recognise (for example *Άδειες εκπαιδευτικών*). *Τότε πρότεινε τον φάκελο*: choose the
   folder.
3. A condition: the field (*Θέμα*, *Διεύθυνση αποστολέα*, *Όνομα αποστολέα*, *Όνομα αρχείου*), the check (*περιέχει*,
   *αρχίζει από*, *είναι ακριβώς*, *κανονική έκφραση*) and the text. Capitals, accents and double spaces do not
   count (*αδεια* finds *Άδεια*). *+ Συνθήκη* adds another; choose whether *όλες οι συνθήκες* or *μία από τις
   συνθήκες* must hold.
4. *Δοκιμή* shows how many of the last 500 protocols the rule would match, how many of them already have its folder
   (✔) and the first ten. Nothing is saved.
5. *Αποθήκευση*. A wrong regular expression, or one that would be too slow, is refused with a message under it.

Rules are tried in the order of the list, **before** what was learned: the first rule that matches decides. Use ↑ ↓ to
change the order, the switch to turn a rule off without deleting it, *Αλλαγή* and *Διαγραφή*. A rule whose folder no
longer exists (renamed or merged) shows ⚠ and suggests nothing until you change it. Every change of a rule is recorded
in the [action history](history.md).

For users, the tooltip of a rule's suggestion says *Από τον κανόνα «…» του διαχειριστή*.

**Regular expressions** (for those who know them): written without delimiters, for example `^(αίτηση|δήλωση)\b`.
Capitals do not count; accents **do** (`αιτηση` does not find *αίτηση*: write `αίτηση` or `α[ιί]τηση`).

## The settings

At the top of *Ρυθμίσεις* → *Προτεινόμενος φάκελος*, saved with their own *Αποθήκευση*:

| Setting | What it does |
|---|---|
| *Προτεινόμενος φάκελος κατά την καταχώριση* | *Ανενεργό* (default), *Μόνο από κανόνες* (your rules only), or *Από κανόνες και από εκμάθηση* (your rules first, then what was learned). Learning works in any case; the learned suggestion is shown only with the last choice. |
| *Ελάχιστη βεβαιότητα της εκμάθησης (%)* | A suggestion is shown only when the application is at least this sure (empty = 70). Higher: fewer suggestions, more often right. |
| *Εκμάθηση σε κάθε καταχώριση* | Off by default. On: each new protocol with a folder is added at once to what was learned. Changes and deletions count at the next *Εκμάθηση τώρα*. |

![Ρυθμίσεις → Προτεινόμενος φάκελος](../img/admin-settings-suggestions.png)

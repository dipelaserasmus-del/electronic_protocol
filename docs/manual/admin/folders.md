# Folders and retention

The page *Φάκελοι και διατήρηση* holds the list of folders (Φ.) that protocols are filed in, how long the files of
each folder are kept, and who gets each new protocol of a folder automatically.

Open it from the user menu: *Φάκελοι και αρχεία* → *Φάκελοι και διατήρηση*. Every user can open this page and read it; only
administrators see the buttons that change it.

![The page Φάκελοι και διατήρηση](../img/admin-folders.png)

## What you see

- The columns *Κωδικός*, *Περιγραφή*, *Διατήρηση*, *Παρατηρήσεις*, *Αυτόματη ανάθεση* and *Πρωτ.* (how many protocols
  are in the folder).
- Click *Κωδικός* or *Πρωτ.* at the top of the column to sort the table by it.
- Click a folder's code, or its number of protocols, to see the protocols of that folder.
- The box *Κωδικός ή λέξη* finds a folder by its code or by a word in its description.
- In *Αυτόματη ανάθεση*, a badge «Δ: name» means an assignment for Διεκπεραίωση, «Ε: name» for Ενημέρωση.

## Folder codes

A code starts with «Φ.» and a number or a letter, for example `Φ.12` or `Φ.11.2`. It may also have letters, digits,
spaces, dots, dashes and underscores, but it does not end in a dot or a space, and it has at most 40 characters: the
code is also the name of the folder its files are kept in, and Windows drops a dot or a space at the end of a folder's
name and limits how long a whole path may be.

The dot right after Φ does not count: `Φ12`, `Φ.12` and `φ12` are the same folder, in the search and in the folder
list of the form. The dots inside the number do count: `Φ.1.1` is not `Φ.11`.

## Add a folder

1. Click *Νέος φάκελος*.
2. Fill in *Κωδικός*, *Διατήρηση (έτη ή κείμενο)*, *Περιγραφή* and, if you want, *Παρατηρήσεις*.
3. If you want, choose users under *Αυτόματη ανάθεση* (see below).
4. Click *Αποθήκευση*.

## Change a folder

Click *Επεξεργασία* in the folder's row, change the fields and click *Αποθήκευση*.

You cannot change the code of a folder that has protocols: the protocols would keep a code that is in no list. If you
need another code, add a new folder.

## Retention (Διατήρηση)

*Διατήρηση* says how long the attached files of the folder are kept.

- **A number** is years, for example `5`. When a user adds a file to a protocol of this folder, the file gets an end
  date: the protocol date plus these years. After that date the file appears on the page *Εκκαθάριση*. See
  [Clean-up of old files](cleanup.md).
- **A text**, for example «Μόνιμα» or «Κατά κρίση», is only shown. Files of such a folder never reach the clean-up.
- **Empty**: no end date.

The retention is kept **with each file**, when the file is added. If you change a folder's retention later, the files
already added keep their old end date. Only new files take the new value.

Whether users may change the suggested retention of a file is decided by the setting *Ελεύθερη επιλογή χρόνου
διατήρησης*. See [Settings](settings.md).

## Automatic assignments

A folder can assign its protocols to users automatically.

1. Click *Επεξεργασία* in the folder's row.
2. Under *Αυτόματη ανάθεση*, tick users in *για Διεκπεραίωση* and / or *για Ενημέρωση*. Only active users can be
   chosen.
3. Click *Αποθήκευση*.

From then on, every new protocol in this folder, and every protocol that is moved into it, is assigned to these users,
whoever registers it. The users get an e-mail as with every assignment, if the setting *Αποστολή email σε όποιον
ανατίθεται πρωτόκολλο* is on. In the protocol form, under *Φάκελος*, the user sees who will get the protocol.

### Apply to the protocols already in the folder

The rules apply only to protocols saved from now on. To apply them to the protocols already in the folder:

1. Save the rules: when you changed the users and the folder already has protocols, the form stays open after
   *Αποθήκευση*, with the question below already asked (*Ο φάκελος αποθηκεύτηκε … θέλετε να εφαρμοστούν και στα N
   υπάρχοντα πρωτόκολλα του φακέλου;*). Later, you can also open the folder with *Επεξεργασία* and click
   *Εφαρμογή και στα N υπάρχοντα πρωτόκολλα του φακέλου…* under the users.
2. Choose which protocols: *Όσα δεν έχουν διεκπεραιωθεί* (those without a «Διεκπεραιώθηκε» date), *Όλα*, or
   *Του ενεργού έτους*. Next to each choice you see how many protocols will change.
3. Click *Εφαρμογή σε N*, or *Άκυρο* (*Όχι τώρα* right after a save; it closes the form).

Assignments that already exist stay. The users do **not** get an e-mail for these older protocols.

### Remove users from the protocols already in the folder

A user you take out of the folder's settings stays in the protocols they already have, until you remove them there too:

1. Untick the user and click *Αποθήκευση*. If they are assigned in protocols of the folder, the form stays open and asks
   *Ποιοι χρήστες να αφαιρεθούν από τα υπάρχοντα πρωτόκολλα;*, with them already ticked. Later, you can also open the
   folder with *Επεξεργασία* and click *Αφαίρεση χρηστών από τα υπάρχοντα πρωτόκολλα…*.
2. Check who is ticked. The list also has the other users who are assigned in the folder's protocols without being in its
   settings (*δεν είναι στις ρυθμίσεις του φακέλου*); they are not ticked.
3. Choose *Όλων των ετών* or *Μόνο του ενεργού έτους*.
4. Completed protocols (with a «Διεκπεραιώθηκε» date) do **not** change, unless you tick *Και όσα έχουν διεκπεραιωθεί*.
   They would then no longer show that they had been assigned to these users.
5. Click *Αφαίρεση από N πρωτόκολλα*, or *Όχι τώρα* (*Άκυρο* when you opened it with the button).

Assignments made by hand to the ticked users are removed too: the application cannot tell them apart. The page says how
many protocols will be left with nobody. A user you moved from *για Διεκπεραίωση* to *για Ενημέρωση* stays in the
protocols for *Ενημέρωση*. No e-mail is sent, and each removal is written in the history.

If you replaced one user with another, the form asks both questions: whom to add, and whom to remove.

## Delete a folder

Click *Διαγραφή* in the folder's row and confirm. You can delete only a folder that has no protocols; otherwise the
button is grey and says how many protocols use it. The folder's automatic assignments are deleted with it.

## Import a folder list

If you keep your folders in a spreadsheet (Excel, LibreOffice), you can bring them in at once.

1. Click *Εισαγωγή λίστας*.
2. In the spreadsheet, select the rows and copy them. The columns must be in this order: *Κωδικός*, *Περιγραφή*,
   *Διατήρηση* (years or text), *Παρατηρήσεις*.
3. Paste them in the box. You can also type the values with «;» between them.
4. Click *Έλεγχος*. Nothing is saved yet. A table shows each line as *νέος* (new), *αλλαγή* (changed), *ίδιος* (the
   same) or with its error. Lines with an error are not imported.
5. Click *Εισαγωγή* and confirm.

Folders that already exist take the values of the list. An empty cell leaves that value as it is.

## Merging two folders

Merging two folders into one (moving all protocols and files of one folder to another) is not done on this page. Ask
the system operator. Each merge is recorded in [Action history](history.md) as *Συγχώνευση φακέλων*.

## See also

- [Clean-up of old files](cleanup.md): the files that have passed their retention.
- [Settings](settings.md): *Ελεύθερη επιλογή χρόνου διατήρησης* and the assignment e-mails.
- [Users](users.md): only active users get automatic assignments.
- [Administrator's manual](index.md)

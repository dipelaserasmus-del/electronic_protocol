# Users

The page *Χρήστες* is where you add the people who use the application, give each one a role, and stop or remove
their access.

Open it from the user menu: *Διαχείριση* → *Χρήστες*.

![The page Χρήστες, with the list of users and the five roles](../img/admin-users.png)

## What you see

- A list of all users, with the columns *Ονοματεπώνυμο*, *Username*, *E-mail*, *Ρόλος*, *Πρωτ.* (the protocols that the
  user registered), *Εκκρεμή* (open assignments for Διεκπεραίωση; click the number to see them) and
  *Τελευταία κίνηση*.
- Your own row has the mark *εσείς*. An inactive user has the mark *ανενεργός* and grey text.
- Above the list: a search box (*Όνομα, username ή e-mail*), a role filter (*Όλοι οι ρόλοι*) and a state filter
  (*Ενεργοί και ανενεργοί*, *Μόνο ενεργοί*, *Μόνο ανενεργοί*, *Ενεργοί χωρίς κίνηση 90 ημερών*).
- Under the list: *Ρόλοι*, one card per role with what the role can do and how many active users have it. Click the
  number to show only those users.

## The roles

| Role | What the user can do |
|---|---|
| *Διαχειριστής* | Everything that the *Υπεύθυνος Πρωτοκόλλου* does, and also the administration pages: *Χρήστες*, *Φάκελοι*, *Ρυθμίσεις*, *Αντίγραφα ασφαλείας*, *Εκκαθάριση*, *Ιστορικό ενεργειών* and the others, and deletes files and protocols from the *Κάδος* for good. |
| *Υπεύθυνος Πρωτοκόλλου* | Everything that the *Αναθέτων* does, and also handles protocols as the administrator does: changes every field of every protocol, with no time limit, whatever the *Δικαιώματα* settings say; sees the missing numbers (*Κενά στην αρίθμηση*); sees and restores everything in the *Κάδος*; sees a protocol's history by clicking *Τελευταία αλλαγή* ([Edit, copy or delete a protocol](../user/edit-a-protocol.md#the-protocols-history)), without the *Ιστορικό ενεργειών* page. With the setting *Έλεγχοι-περιορισμοί καταχώρισης* off, also chooses the number and the date of a protocol (for example to fill a missing number) and deletes protocols, exactly as the administrator. Has no administration pages. |
| *Αναθέτων* | Everything that the *Συγγραφέας* does, and also assigns protocols for Διεκπεραίωση or Ενημέρωση and sees the lists of all users. |
| *Συγγραφέας* | Registers protocols and e-mails. Corrects protocols as the settings allow. With *Περιορισμός λίστας* on, sees only the protocols that this user registered or that were assigned to this user. |
| *Αναγνώστης* | Sees protocols (with *Περιορισμός λίστας* on, only those assigned to this user) and marks «Διεκπεραιώθηκε» on the protocols assigned to this user for Διεκπεραίωση (once the date is set, it is read-only for this user). Cannot register protocols, has no *Απόδειξη*, and cannot move the stamp or change its opacity in the preview. |

What a *Συγγραφέας* or an *Αναθέτων* may change in an existing protocol depends on the *Δικαιώματα* section of the
settings. See [Settings](settings.md). Those settings do not apply to the *Υπεύθυνος Πρωτοκόλλου* and the
*Διαχειριστής*.

**Give the role *Υπεύθυνος Πρωτοκόλλου* to few people.** It can fill missing numbers after the fact and delete
protocols, the most sensitive actions on the protocol book (each one is recorded in *Ιστορικό ενεργειών*). If
two-step sign-in is on, tick *Έλεγχος δύο βημάτων υποχρεωτικός* for these users (see below).

## Add a user

1. Click *Νέος χρήστης*.
2. Fill in *Ονοματεπώνυμο*, *Username (για τη σύνδεση)* and *E-mail*. The username cannot contain spaces and must be
   different from every other username.
3. Choose the *Ρόλος*. A short text under the list says what the role can do.
4. Type the password in *Κωδικός* and again in *Ξανά ο κωδικός*. It must have at least 8 characters.
5. Leave *Ενεργός: συνδέεται και εμφανίζεται στις αναθέσεις* ticked.
6. Click *Αποθήκευση*.

Give the username and the password to the person. The e-mail address is used for assignment e-mails and for a
forgotten password, so write an address that the person reads.

## Change a user, or reset a password

1. Click *Επεξεργασία* in the user's row.
2. Change what you need: name, username, e-mail or role.
3. To give a new password, type it in *Νέος κωδικός (κενό: μένει ο ίδιος)* and in *Ξανά ο κωδικός*. If you leave these
   fields empty, the password does not change.
4. Click *Αποθήκευση*.

When you change a password, the user is signed out on every computer and must sign in with the new password.

Users can also set a new password themselves: on the sign-in page they click *Ξεχάσατε τον κωδικό;* and receive an
e-mail. This needs a correct e-mail address in their account, and a working mail server (see
[Inbox and e-mail](inbox-and-mail.md)).

## Deactivate a user (Ενεργός)

When a person stops working with the protocol, deactivate the account instead of deleting it.

1. Click *Επεξεργασία* in the user's row.
2. Untick *Ενεργός: συνδέεται και εμφανίζεται στις αναθέσεις*. A warning says that the user will be signed out.
3. Click *Αποθήκευση*.

What happens:

- The user is signed out at once and cannot sign in again.
- The user is no longer offered in the assignment lists and in the automatic assignments of folders.
- The user's name stays on every protocol that the user registered or was assigned.

To give access again, tick *Ενεργός* and save.

## A code from the phone (Έλεγχος δύο βημάτων)

When *Ρυθμίσεις → Ασφάλεια σύνδεσης → Έλεγχος δύο βημάτων* is on (see [Settings](settings.md#ασφάλεια-σύνδεσης)),
users sign in with their password and a 6-digit code from an app on their phone. How users set it up and use it:
[Signing in and out](../user/sign-in.md#a-code-from-your-phone-έλεγχος-δύο-βημάτων).

**Require it for a user.** Click *Επεξεργασία*, tick *Έλεγχος δύο βημάτων υποχρεωτικός: κωδικός από εφαρμογή στο
κινητό σε κάθε είσοδο* and save. At the next sign-in, after the password, the user is asked to set it up and cannot
use the application before. The user cannot turn it off. Other users may turn it on for themselves.

In the list, a *2FA* badge next to the name shows who has it set up (a shield with an exclamation mark: required but
not set up yet).

**A lost or changed phone.** Click *Επεξεργασία*; under the box, *Ρυθμισμένος από …* shows when it was set up. Click
*Επαναφορά (χάθηκε το κινητό)* and confirm. The code of the old phone stops working at once, and computers that were
remembered for 5 days are asked again. If it is required, the user sets it up again at the next sign-in; if it was the
user's own choice, the user signs in with the password only until turning it on again.

If you are the only administrator and you lost your phone, the system operator resets it on the server
([Command-line tools](../sysops/commands.md#users)). Keep a second administrator.

## Delete a user

Click *Διαγραφή* in the user's row and confirm. You can delete only a user who never registered a protocol and has no
assignment, for example an account made by mistake. Otherwise the button is grey: point to it to read why. In that
case deactivate the user instead, so that the name stays in the lists.

## Who is online

The column *Τελευταία κίνηση* shows the date and time when the user last used the application, accurate to about 5 minutes. It
stays after the user signs out. It says *δεν έχει καταγραφεί* when no activity is known: for a new user who has not signed in
yet, and, just after the move from the old version, for everyone who has not signed in to the new one. On a narrow screen this
column is hidden: make the window wider.

**Accounts nobody uses.** An active user without activity for more than 90 days has the mark *χωρίς κίνηση … ημέρες*
beside the name. To see them all, choose *Ενεργοί χωρίς κίνηση 90 ημερών* in the state filter; it also shows users with no known
activity whose account is older than 90 days. The application does not deactivate anyone by itself: if a person no longer uses
the application, press *Επεξεργασία* and clear *Ενεργός*.

## Rules that protect you

- **At least one active administrator always remains.** The application refuses to deactivate, demote or delete the
  last active *Διαχειριστής*.
- **You cannot lock yourself out.** You cannot deactivate your own account, remove the role *Διαχειριστής* from
  yourself, or delete yourself. Another administrator must do it. For this reason, keep a second administrator.
- **Registration is closed.** Only the very first user of a new installation creates an account alone, and becomes the
  administrator. From then on, nobody can register alone: new users are created only on this page.

Every change on this page is recorded in [Action history](history.md). Passwords are never recorded: the history only
says that the password changed. Wrong codes from the phone, and every set-up, switch-off and reset of the code, are
recorded too.

## See also

- [Settings](settings.md): what each role may change.
- [Folders and retention](folders.md): automatic assignments to users.
- [Action history](history.md): who changed which user.
- [Administrator's manual](index.md)

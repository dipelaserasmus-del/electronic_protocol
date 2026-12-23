# Contacts and groups

A list of the schools, departments, people and services that your office writes to, in groups. **It is optional and off** until an
administrator turns it on. Only administrators see it. **Nothing is sent from this page.**

You can keep the list here once, and give the same address book to every Thunderbird in the office.

## The three choices

| Choice | What there is | For whom |
|---|---|---|
| *Κλειστό* | Nothing. | Nobody |
| *Μόνο επαφές* | An address book: the page *Επαφές*, with contacts and groups. No button that sends an e-mail exists anywhere. Use it to prepare and check your groups before you turn forwarding on, or to give the same address book to every Thunderbird. | Administrators |
| *Επαφές και προώθηση* | The same address book, and the buttons *Προώθηση* and *Καταχώριση και προώθηση* in *Εισερχόμενα* and on protocols: they send an e-mail to the contacts and groups you choose. | Forwarding: *Υπεύθυνος Πρωτοκόλλου* and administrators. The page *Επαφές*: administrators only |

## Turn it on

1. Open *Ρυθμίσεις*, then *Επαφές και προώθηση* under *E-mail*.
2. Choose *Μόνο επαφές* and click *Αποθήκευση*.
3. *Επαφές* is now in the user menu, under *Διαχείριση*.

With *Επαφές και προώθηση* the *Υπεύθυνος Πρωτοκόλλου* and the administrators can also [forward e-mails](../user/forward-an-email.md) to them, and new choices appear below:
the time for *Αναίρεση*, the sent folder of the mailbox, and how many e-mails are sent at a time. Leave them as they are if you are not sure.

If you choose *Κλειστό* again, the page disappears for everyone. The contacts and groups stay, and are there if you turn it on again.

![Επαφές](../img/admin-contacts.png)

## Add a contact

1. Click *Νέα επαφή*.
2. *Ονομασία*: the correct name.
3. *Είδος*: *Σχολική μονάδα*, *Τμήμα*, *Πρόσωπο*, *Υπηρεσία / φορέας* or *Άλλο*. *Κωδικός μονάδας* is for a school unit's code; it may be empty.
4. The e-mail addresses, one on each line. **The first one is where e-mails go**; the others only help to recognise the contact. An
   address belongs to one contact.
5. Other names, if you want to find the contact by them too. You can also choose the groups, and the user of the application who is this contact: when an
   e-mail is forwarded to them, the protocol can be assigned to them too.
6. Click *Αποθήκευση*.

The search box finds a contact by its name, other names, address or code, without accents. The list beside it shows only one group, or
the contacts that are in no group.

## Make a group

1. Click *Νέα ομάδα* and write its name, for example *Όλα τα δημοτικά*.
2. Tick the contacts. The search box above them makes the list shorter; what you have ticked stays ticked. The number of members is shown.
3. Click *Αποθήκευση*.

The *Υπεύθυνος Πρωτοκόλλου* can also make a group, from the recipients chosen for an e-mail ([how](../user/forward-an-email.md#choose-who-gets-it)).

A contact can be in many groups. If you delete a group, its contacts stay.

## Many contacts at once

1. Click *Εισαγωγή πολλών*.
2. Bring the contacts in one of these ways:
   - **From Thunderbird**: export the address book as **LDIF** there, then click *Άνοιγμα αρχείου*. Its mailing lists become groups. A CSV
     from Thunderbird works too, without the lists.
   - **From Excel**: up to six columns: name, e-mail, other names, kind, code, groups. Copy the cells and paste them. Two or more in one cell
     are separated by `|`.
   - *Από τις Ονομασίες αποστολέων*: the senders of [that list](sender-names.md) that have an e-mail.
3. *Είδος των νέων*: what the new contacts are, if their line does not say it. You can also put them all in one group.
4. Click *Έλεγχος*. The page says how many are new, which will be completed, and which lines cannot be used and why. Nothing is saved yet.
5. Click *Εισαγωγή*.

A contact that already exists (the same address or code) gets what is new. Nothing is taken out, so you can import the same file again.

## Take the contacts out

*Λήψη* saves all of them in a file:

- **CSV**: opens in Excel, and *Εισαγωγή πολλών* reads it again.
- **LDIF**: for the Thunderbirds of the office. Each group becomes a mailing list there.

**Before the move to the new version's final database**, save the CSV: the import of the old version's data empties this list too. Turn the setting on
again afterwards and import the file.

Every change is recorded in the [action history](history.md).

## See also

- [Senders' names](sender-names.md): a different list, which corrects the names of senders in *Αρχή έκδοσης* and the search.
- [Settings](settings.md)
- [Administrator's manual](index.md)

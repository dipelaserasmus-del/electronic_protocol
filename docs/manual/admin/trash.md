# The trash

The page *Κάδος* keeps the deleted protocols and the deleted attachments for some days, so that you can restore them
or delete them for good.

Open it from the user menu: *Φάκελοι και αρχεία* → *Κάδος*. It opens on *Συνημμένα*, or on *Πρωτόκολλα* when the
trash holds only protocols.

![The page Κάδος, tab Συνημμένα](../img/admin-trash.png)

## What goes to the trash

- **Protocols** that an administrator or a *Υπεύθυνος Πρωτοκόλλου* deleted from the protocol form, with all their attachments.
- **Attachments** that a user removed from a protocol.
- **Expired attachments** that you moved from *Εκκαθάριση*. See [Clean-up of old files](cleanup.md).

Nothing is deleted at once. The page has two tabs, *Πρωτόκολλα* and *Συνημμένα*; the number on each tab is how many
items it holds.

Writers and assigners also have a *Κάδος* in their menu, but they see only the protocols that they registered
themselves, and in the *Συνημμένα* tab only the files that they removed themselves. They can restore these protocols,
and these files while they may still edit the protocol, but they cannot delete anything for good.

A *Υπεύθυνος Πρωτοκόλλου* sees everything in the trash, as you do, and can restore any protocol or file. Only an
administrator deletes for good (*Οριστική διαγραφή*, *Άδειασμα κάδου*).

## How long things stay

The setting *Αυτόματη εκκαθάριση του κάδου μετά από Ν ημέρες* (in *Ρυθμίσεις* → *Κάδος*) decides it. The default is
30 days.

- After N days from its deletion, an item is deleted for good, automatically. The check runs once a day, outside the
  [working hours](settings.md#working-hours).
- With 0, items stay until you delete them yourself.
- A change of the setting applies also to the items already in the trash.

The note at the top of each tab says how many days apply. In each row you see the date when the item will be deleted
for good (*οριστικά* in the protocols tab, *Οριστική διαγραφή* in the files tab). With 0 there is no date: the files
tab says «χειροκίνητα», the protocols tab shows nothing.

A row of a year being locked for the archive says «Κλειδωμένο έτος (ΑΡΙΑΔΝΗ)» instead of the buttons: nothing of that
year can be restored or deleted for good. Once the year is locked it leaves the trash ([Old years](old-years.md)).

## Deleted protocols (tab Πρωτόκολλα)

Each row shows the *Αριθμός* and date, the *Θέμα* and who registered it, the *Φάκελος*, the *Διαγραφή* (when and by
whom it was deleted, and when it goes for good) and the *Αρχεία* (how many files it had).

Use the box *Αριθμός ή θέμα* to find a protocol.

### Restore a protocol

1. Click *Επαναφορά* in the row and confirm.
2. The protocol comes back with its attachments.

When a protocol is deleted, its number becomes free again. So, on restore:

- if nobody took the number meanwhile, the protocol gets back its number;
- if the number was given to another protocol, the restored protocol gets a new number (the next free number of the
  active year) and today's date. A note in *Παρατηρήσεις* keeps the old number.

### Delete a protocol for good

Click *Οριστική διαγραφή* in the row and confirm. The protocol and all its files are removed. **This cannot be undone.**

## Deleted attachments (tab Συνημμένα)

The note at the top says how many files are in the trash, how much space they take, and how many days they stay.

Each row shows the *Αρχείο* (click it to open the file), the *Πρωτόκολλο* it belonged to, the *Διαγραφή* (when and by
whom) and the *Οριστική διαγραφή* date.

- If the protocol was deleted too, the row says «το πρωτόκολλο είναι στον κάδο» or «το πρωτόκολλο διαγράφηκε». Such a
  file cannot be restored alone: restore its protocol from the *Πρωτόκολλα* tab.
- «(το αρχείο λείπει)» means that the file is no longer on the server's disk. Only its record remains.

### Restore an attachment

Click *Επαναφορά* in the row. The file returns to its protocol.

### Delete an attachment for good

Click *Οριστική διαγραφή* in the row and confirm. **This cannot be undone.**

### Empty the trash

Click *Άδειασμα κάδου* (only in the *Συνημμένα* tab) and confirm. **All** the files of the tab are deleted for good.
Deleted protocols are not touched by this button.

### A file that stays in the trash

In very old records two protocols can share one file. If the trash holds the only copy of a file that another protocol
still uses, deleting it for good first gives the file back to that protocol's folder. If this cannot be done (for
example, the folder cannot be created on the server's disk), the file stays in the trash and you see the message
«έμεινε στον κάδο: ανήκει και σε άλλο πρωτόκολλο και δεν μπόρεσε να επιστρέψει στον φάκελό του». The daily clean-up tries
again every day; ask the [system operator](../sysops/index.md) to check the folder's permissions on the server.

## Good practice

- Before you delete for good or empty the trash, make sure that nothing there is still needed. A file deleted for good
  comes back only from a [full backup](backups.md#full-backups) made while it was still there (a
  [daily backup](backups.md#daily-backups) of a day its protocol was registered, changed or deleted also holds a copy of
  it, for reference): make a full backup first if in doubt.
- Every restore and every deletion for good is recorded in [Action history](history.md).

## See also

- [Clean-up of old files](cleanup.md): how expired files reach the trash.
- [Settings](settings.md): *Αυτόματη εκκαθάριση του κάδου μετά από Ν ημέρες*.
- [User manual](../user/index.md): how users delete attachments.
- [Administrator's manual](index.md)

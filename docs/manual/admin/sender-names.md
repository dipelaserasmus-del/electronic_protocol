# Senders' names

The e-mails of some senders carry a badly set name, for example a school that sends as `1o DHMOTIKO SCHOLEIO AGIOU`. Here you
write each such sender's proper name once, with its other names (aliases), and the application uses it. Only administrators see
this page.

What it does for a sender on the list:

- **A new e-mail**: *Αρχή έκδοσης* is filled in with the proper name and the address. Under the field
  it says *Αυτόματα διορθωμένο. Επαναφορά;* with the name (or address) the e-mail came with: a click on it puts that back, and another click corrects it again.
- **The search**: the proper name also finds the protocols registered earlier under the other names. Under the sender,
  the result shows the proper name.

The protocols themselves are not changed, and every sender who is not on the list stays as it is. List only those you need, for
example the schools you supervise. With an empty list, nothing changes. The list does not send or forward anything.

## Open the list

Open *Ρυθμίσεις* from the user menu, then *Ονομασίες αποστολέων* on the left.

![Ρυθμίσεις → Ονομασίες αποστολέων](../img/admin-sender-names.png)

## Add a sender

1. Click *Νέος αποστολέας*.
2. *Ονομασία*: the proper name, as you want to read it and search for it.
3. *E-mail, ένα σε κάθε γραμμή*: the sender's addresses. An e-mail from one of them is always recognised, whatever name it
   carries. An address belongs to one sender only.
4. *Άλλες ονομασίες, μία σε κάθε γραμμή*: the names the e-mails carry, exactly as you see them. They are for protocols
   registered without the address, and for e-mails from another address.
5. Click *Αποθήκευση*.

*Αλλαγή* and *Αφαίρεση* are next to each sender. Removing a sender from the list changes no protocol.

## Many senders at once

1. In Excel, put three columns: the name, the e-mail, the other names. Two or more addresses or names in one cell are
   separated by `|`.
2. Click *Πολλοί μαζί*. Copy the cells from Excel and paste them, or click *Άνοιγμα CSV* and choose a CSV file. The file's
   lines appear in the box, so that you can see them first.
3. Click *Προσθήκη στη λίστα*. If a line is wrong, nothing is saved and the page says which line and why.

A sender that is already on the list gets the new addresses and names. Nothing is taken out.

*Λήψη CSV* saves the whole list in a file that *Πολλοί μαζί* can read again. **Do this before the move to the new version's
final database**: the import of the old version's data empties the list. Then add it again from the file.

## A name that fits two senders

A name that was cut short may be the beginning of two senders' names. The list then says *Ταιριάζει και σε: …* beside it.
That name alone does not decide the sender of a new e-mail: write the address too.

A search for the proper name still finds the protocols that have exactly that other name, unless they have the address of another
sender on the list. If two senders share it, check the result.

Every change of the list is recorded in the [action history](history.md).

## See also

- [Search](../user/search.md): the search box and the advanced search.
- [Register an e-mail](../user/register-from-email.md)
- [Settings](settings.md)
- [Administrator's manual](index.md)

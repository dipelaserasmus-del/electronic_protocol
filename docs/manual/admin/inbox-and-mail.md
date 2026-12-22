# Inbox and e-mail

This page explains the administrator's part of e-mail: which mail account and folder the *Εισερχόμενα* (Inbox) read,
who may register e-mails, and which e-mails the application sends.

How users register an e-mail from the Inbox is in the [user manual](../user/index.md).

## What the system operator does, and what you do

| The system operator (server configuration) | You (*Ρυθμίσεις*) |
|---|---|
| Sets up the mail accounts that the application may read: the server, the username and the password of each mailbox. | Choose which of these accounts the Inbox uses, and which of its folders. |
| Sets the folders that registered and read e-mails move to. | |
| Sets up the outgoing mail server, through which the application sends e-mails. | Choose which e-mails the application sends automatically. |
| | Choose who may use the Inbox, and how it looks. |

You cannot add a mail account or change its password from the application. If the school gets a new mailbox, or its
password changes, ask the system operator. See the [system operator's manual](../sysops/index.md).

The settings below are in the user menu: *Διαχείριση* → *Ρυθμίσεις*, group *E-mail*. See also
[Settings](settings.md).

## Choose the mail account of the Inbox

1. Open *Ρυθμίσεις* → *Λογαριασμός εισερχομένων*.
2. In *Λογαριασμός εισερχομένων*, choose the account. The list shows the accounts that the system operator set up.
3. Click *Αποθήκευση*.

The Inbox shows the e-mails of one folder of that account: its main folder (INBOX), unless you choose another one
(next section). The red number next to *Εισερχόμενα* in the top bar counts them.

E-mails you register leave that folder for the mail folder `INBOX.inProtocol`. E-mails marked *Αναγνωσμένο* go to
`INBOX.beenRead`. The application creates each folder the first time it needs it. The system operator may give them
other names.

## Choose the folder of the Inbox

Some schools sort the e-mails to register into a folder of their own, by a rule in webmail or by hand, so that the
Inbox shows only those. To make the Inbox read such a folder:

1. Open *Ρυθμίσεις* → *Λογαριασμός εισερχομένων*.
2. In *Φάκελος εισερχομένων*, choose the folder. The list is read from the mail server when the section opens; if the
   folder was made just now, press *Ανανέωση λίστας*.
3. Click *Αποθήκευση*.

![The setting «Φάκελος εισερχομένων»](../img/admin-inbox-folder.png)

The choice applies to **every user**. The Inbox page shows the folder's name at the top (*Φάκελος: …*), and the red
number counts that folder's e-mails. *INBOX (προεπιλογή)* goes back to the main folder.

The list leaves out the folders that registered and read e-mails move to (their e-mails would come back as new), and
the sent, drafts, trash and junk folders.

If the folder is later deleted or renamed on the mail server, the Inbox says *Ο φάκελος «…» δεν βρέθηκε στον
λογαριασμό email* and shows no e-mails, for everyone, until you choose another folder here. It never shows the main
folder instead, and never creates the folder again.

**Mailboxes of the Πανελλήνιο Σχολικό Δίκτυο (sch.gr):** the two folders are created, but you are not subscribed to
them. Webmail and mail programs (Thunderbird, Outlook) show only the folders you are subscribed to, so the folders seem
to be missing. The e-mails are not lost. To see them, subscribe to `inProtocol` and `beenRead` (under *Εισερχόμενα*):
in webmail, in the settings for folders; in Thunderbird, right-click the account → *Subscribe…*. Do this once for
each place you read the mailbox from.

If you choose the empty choice (—), **nobody** has an Inbox, administrators included. The menu item *Εισερχόμενα*
disappears. Use this if the school does not register e-mails, or while the mail account has a problem.

## Choose who may register e-mails

In the same section, *Χρήστες με δικαίωμα καταχώρισης email*:

- **Empty**: every administrator, protocol manager, assigner and writer has the Inbox.
- **With usernames**: only these users have it, and always every administrator. Write the usernames (as on the page
  *Χρήστες*), separated by spaces, commas or «;». Upper or lower case does not matter. You do not need to write the
  administrators.
- Readers (*Αναγνώστης*) never have the Inbox, even if you write their username.

Click *Αποθήκευση*. Users not on the list no longer see *Εισερχόμενα* in the top bar.

## How the Inbox looks

Section *Ρυθμίσεις* → *Εισερχόμενα*:

- *Να εμφανίζονται email των τελευταίων N ημερών*: the Inbox shows e-mails received from the start of the day N days
  ago (default 7). Older e-mails stay in the mailbox; they are only hidden. Empty: only today's e-mails.
- *Αριθμός emails που να εμφανίζονται ανά σελίδα*: how many e-mails one page shows (default 5). Fewer load faster;
  5 to 10 is a good value.
- *Ταξινόμηση email στα Εισερχόμενα*: the starting order, *Νεότερα πρώτα* or *Παλαιότερα πρώτα*. Each user can change
  their own order in the Inbox; after that, this setting no longer affects that user.
- *Διακόσμηση των email (αρχική επιλογή) στη σελίδα των Εισερχομένων*: the starting look of each e-mail
  (*Αεροπορικός φάκελος*, *Χάρτινος φάκελος με γραμματόσημο*, *Λιτός φάκελος*, *Καμία (μόνο μια γραμμή)*). Each user can
  choose their own.
- *Εποχικός στολισμός στα Εισερχόμενα και στη λίστα πρωτοκόλλων*: on (the default), the envelopes change a little in
  the holidays, and the inbox's columns and the list of protocols get a thin line and a small drawing
  (Christmas 1 December – 15 January, Easter from 15 days before Orthodox Easter to Easter Monday, summer 1 June –
  30 August); each user can turn it off for themselves, with the ⚙ of the *Εισερχόμενα* page or of the list, until the next
  holidays. Off: nobody sees it, and the choice is not under the ⚙.
- *Χρόνος αναμονής του διακομιστή email*: how long the Inbox waits for the mail server at each step (connecting, and
  each reply) before it says the server did not answer: 30, 60 (the default) or 120 seconds. It applies when the Inbox
  opens, on every change of page and refresh, to the count next to *Εισερχόμενα* in the menu and to the folder list of
  *Λογαριασμός εισερχομένων*. Choose 120 if the server is often slow (in the mornings, for example); with 30 the Inbox
  says sooner that the server did not answer. With *Λήψη όλων των email στο παρασκήνιο* on (below), opening the Inbox,
  changing page and the count do not wait for the server; *Ανανέωση* still does.

An e-mail leaves the Inbox when it is registered, or when a user marks it *Αναγνωσμένο*.

### When the mail server does not answer

If your mail server is sometimes slow or silent for hours, turn on *Λήψη όλων των email στο παρασκήνιο* (off by default).
The application then downloads all the e-mails of the Inbox by itself, every 2 minutes in the working hours and every 15
outside them, and the Inbox and all its pages open at once, also while the mail server does not answer. Try it with a few
users first; you can turn it off at any time and nothing is lost. What to expect:

- While the server does not answer, the Inbox says since when, and shows what had been downloaded. E-mails that arrive
  after that appear when it answers again.
- *Καταχώριση* and *Αναγνωσμένο* still need the mail server, unless you also turn on the setting below.
- The first download may take several minutes. The e-mails stay on the application's disk while they are in the Inbox
  (about 2 MB each) and are deleted within about an hour after they leave it; with less than 500 MB free the download stops. They are not copied into the full backups.
- The download does not mark the e-mails as read in the webmail. They are marked when they are registered or moved with
  *Αναγνωσμένο*; those that *Ανανέωση* brings before the download are marked at once.
- E-mails over 48 MB are not downloaded: open them in the webmail.
- An e-mail moved or deleted in the webmail may still show here for a few minutes, or for as long as the server is silent.
- *Ανανέωση* always asks the mail server, so it waits when the server is slow.

*Κατάσταση λήψης στο παρασκήνιο*, below the settings, shows the last successful download, how many e-mails are waiting to
be downloaded and since when the server does not answer. *Έλεγχος τώρα* asks for a check within a minute. The download is
done by the scheduler; if that stops, the state says so, and within half an hour the Inbox asks the mail server again for
each page, as with the setting off.

#### Registering without waiting for the mail server

With *Καταχώριση χωρίς αναμονή του διακομιστή email* (off by default) *Καταχώριση* and *Αναγνωσμένο* finish at once. The
protocol is saved with its number and files, and the application moves the e-mail to its folder later, when the mail server
answers. Together with the setting above, work goes on while the server is silent. What to expect:

- Until it is moved, the e-mail stays in the Inbox as registered, with *Εκκρεμεί η μεταφορά του email*. Nobody needs to do
  anything, and it must not be registered again.
- If two users register the same e-mail, one protocol is made; the second user sees who registered it.
- In the **webmail** the e-mail still shows in the inbox while it waits. Do not use the webmail to tell whether an e-mail was
  registered.
- Receipts and assignment e-mails are sent at the moment of registering, as always. If the outgoing server does not answer
  either, the registration takes a little longer and a warning says what was not sent. Receipts can be sent later by
  themselves: see [Receipts that could not be sent](#receipts-that-could-not-be-sent).
- If you delete the protocol before its e-mail is moved, the e-mail can be registered again. Restoring the protocol from
  the trash takes the e-mail back, unless someone registered it meanwhile.
- You can turn it off at any time. The e-mails that wait are still moved.

*Email που περιμένουν μεταφορά*, below the settings, lists the e-mails not moved yet. One in yellow needs you, because the
application was not certain and moved nothing; the line says why:

- the mail server renumbered its e-mails, or refused this one, or stops answering at it: press *Δοκιμή ξανά*, or move the
  e-mail in the webmail and press *Το μετέφερα από το webmail*;
- the registration was interrupted: open the protocol and check its files, then *Δοκιμή ξανά*. If files are missing, delete
  the protocol and register the e-mail again.

## How a registered e-mail is kept

Section *Ρυθμίσεις* → *Συνημμένα*, *Μορφή αποθήκευσης των αρχείων email*:

- *αρχείο e-mail eml*: the message exactly as received (default). It can be opened later with an e-mail program.
- *σελίδα html*: a page with the text of the message.

The choice applies to e-mails registered from now on. The e-mail's own file never gets the stamp.

## E-mails that the application sends

Section *Ρυθμίσεις* → *Ειδοποιήσεις*.

### Assignment e-mails

*Αποστολή email σε όποιον ανατίθεται πρωτόκολλο* (default off).

- On: each time a protocol is saved, every user **newly** assigned to it (for Διεκπεραίωση or Ενημέρωση) gets an
  e-mail. This includes the automatic assignments of folders and of e-mails registered from the Inbox. Each e-mail sent
  is noted in the protocol's *Παρατηρήσεις*.
- Turning it on sends nothing for assignments that already exist.
- A user without a valid e-mail address gets no e-mail, and the person who saves sees a warning. Check the addresses
  on the page *Χρήστες*.
- Whatever this setting, the button *Ανάθεση* in the protocol form always sends the e-mail.

### Receipts for registered e-mails

*Αποστολή απόδειξης για κάθε e-mail που καταχωρίζεται* (default off).

- Off: in the Inbox, users choose between *Καταχώριση* (no receipt) and *Καταχώριση και απόδειξη*.
- On: only *Καταχώριση και απόδειξη* remains, and **every** registration sends a receipt with the protocol number to the
  sender. The address is taken from the e-mail (its reply address, else its sender); if there is none, the user types
  one.
- Marking an e-mail *Αναγνωσμένο* sends nothing.
- The receipt of the protocol form (*Απόδειξη*) is not affected by this setting.

### Receipts that could not be sent

*Αυτόματη αποστολή αργότερα, για τις αποδείξεις που δεν στάλθηκαν* (default off). It concerns receipts only, not assignment
e-mails.

- Off: a receipt that could not be sent is a warning, and the user sends it again from the protocol.
- On: when the outgoing mail server does not answer, the protocol is saved and the application sends the receipt by itself
  once the server answers. Until then the next registrations do not wait for the server. The protocol's *Παρατηρήσεις* show the time the receipt was
  really sent.
- **Only what was certainly not sent is sent, and once.** In any doubt (the server took the e-mail and did not confirm it, a
  backup was restored, the application's server was off for more than 15 minutes) the receipt waits for your decision.
- An address that the server refuses at once is not tried again. If the recipient's own server refuses the e-mail later,
  the application does not learn it: a message arrives in the protocol mailbox.
- It tries for 48 hours and sends slowly: at most 2 receipts a minute, 60 an hour and 300 a day, far below the limits of
  sch.gr. If the server says that a limit was passed, refuses the login, or refuses two receipts in a row, no receipt is tried for 1 hour, then 3, then 6.
- If the protocol is deleted first, nothing is sent.

*Αποδείξεις που δεν στάλθηκαν ακόμη*, below the setting, lists them. *Να μη σταλεί* cancels one that waits. One in yellow was
not sent, or may have been; the line says why. Press *Αποστολή ξανά* to send it, or *Εντάξει* to take it off the list. The
Inbox also names these to the user who asked for the receipt, to administrators and to protocol managers. If you turn the setting off, the
receipts that wait are still sent.

## When e-mail does not work

- **The Inbox says that its folder was not found**: the folder of *Φάκελος εισερχομένων* is no longer on the mail
  server. Choose another one (or *INBOX (προεπιλογή)*) in *Ρυθμίσεις* → *Λογαριασμός εισερχομένων*.
- **The Inbox is empty or shows an error**: check that *Λογαριασμός εισερχομένων* is not empty. If it is set, the mail
  account may have a problem (for example a changed password). Look in [Log files](logs.md) for the time of the error,
  and tell the system operator.
- **Users do not receive assignment e-mails or receipts**: check that the setting is on and that the user's e-mail
  address is correct. If both are right, the outgoing mail server may have a problem: tell the system operator.
- **«Ξεχάσατε τον κωδικό;» does not send an e-mail**: the same outgoing mail server is used. See [Users](users.md).

## See also

- [Settings](settings.md): every e-mail setting with its default.
- [Users](users.md): e-mail addresses of users.
- [Folders and retention](folders.md): automatic assignments.
- [User manual](../user/index.md): registering an e-mail.
- [System operator's manual](../sysops/index.md): mail accounts and the outgoing mail server.
- [Administrator's manual](index.md)

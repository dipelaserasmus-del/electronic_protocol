# Suggested folder

When a protocol is registered, the application can suggest its folder (*Φάκελος*). It learns the suggestion from the
protocols already registered: the words of their subject, the names of their attachments and their sender. For
example, if the e-mails of one sender with «άδεια» in the subject usually go to one folder, a new such e-mail gets that
folder as a suggestion.

The suggestion is only a help: the user clicks it to choose that folder, or ignores it. It is **off** until an
administrator turns it on.

> The suggestion under *Φάκελος* in the Inbox and the protocol form, and the administrator's rules (if this, then that),
> come in the next versions. This page describes the part that is ready: learning and the settings.

## Learning

Open it from the user menu: *Φάκελοι και αρχεία* → *Προτεινόμενος φάκελος*. Only administrators see this page.

![The page Προτεινόμενος φάκελος](../img/admin-folder-suggestions.png)

1. Under *Εκμάθηση*, choose which protocols to learn from:
   - *Τελευταίες 360 ημέρες* (the usual choice);
   - *Όλα τα έτη*;
   - *Από – έως*: two dates.
2. Click *Εκμάθηση τώρα*. Months of protocols take less than a second.
3. *Κατάσταση* shows the last learning: when, by whom, the period, how many protocols and folders.

Only protocols **with a folder** are learned from. What was learned before is replaced each time. Learning does not run
by itself: run it again from time to time (for example once a month), or turn on *Εκμάθηση σε κάθε καταχώριση* below.
Each run is recorded in the [action history](history.md).

## The settings

In *Ρυθμίσεις* → *Προτεινόμενος φάκελος* (the link *Ρυθμίσεις* on the page opens it):

| Setting | What it does |
|---|---|
| *Προτεινόμενος φάκελος κατά την καταχώριση* | *Ανενεργό* (default), *Μόνο από κανόνες*, or *Από κανόνες και από εκμάθηση*. Learning works in any case; the learned suggestion is shown only with the last choice. |
| *Ελάχιστη βεβαιότητα της εκμάθησης (%)* | A suggestion is shown only when the application is at least this sure (empty = 70). Higher: fewer suggestions, more often right. |
| *Εκμάθηση σε κάθε καταχώριση* | Off by default. On: each new protocol with a folder is added at once to what was learned. Changes and deletions count at the next *Εκμάθηση τώρα*. |

![Ρυθμίσεις → Προτεινόμενος φάκελος](../img/admin-settings-suggestions.png)

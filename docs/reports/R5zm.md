# R5zm — A save that another user beat by a moment says so, in amber

Date: 2026-12-16 09:26. Asked by the owner after a trial with two users on the 8081 copy.

## What was wrong

Two users filled in the form of the same e-mail on *Εισερχόμενα* (one chose Φ10, the other Φ1) and pressed
*Καταχώριση* half a second apart. The application did the important part right: one protocol, with the data of the
first click, and nothing registered a second time. But the second user's card turned **green**, like a save of their
own, with *Καταχωρίστηκε με αριθμό …* and only a small line *Το email έχει ήδη καταχωριστεί (όνομα): δεν καταχωρίζεται
ξανά.* under it. Nothing said that their own form had been thrown away, or what was in it, so neither user could tell
whose data was saved.

The owner also asked: the round stamp button (*Με σφραγίδα*) next to *Τα αρχεία του πρωτοκόλλου …* is useless when no
file takes a stamp (an e-mail saved on its own, as an .eml).

## What changed

- **The click that lost** turns the card **amber**, not green (the card, the column beside it and the badge in the list
  on the left), headed in large letters **Η φόρμα σας ΔΕΝ καταχωρίστηκε**, then *Το email καταχωρίστηκε ήδη, λίγο πριν
  από εσάς, από τον χρήστη … με αριθμό …* with *Άνοιγμα πρωτοκόλλου ↗*.
- Under it, a small table: **what that user had filled in that the protocol does not have** (field, their value, the
  protocol's value), for example *Φάκελος Φ.1.1 / Φ.1*. Only what they typed or chose counts, not what the form offered
  by itself (the subject, the number, the date, their own name as *Παραλήπτης*). If they may not see the protocol
  (*Περιορισμός λίστας*), only their own values are listed. If nothing differs: *Ό,τι είχατε συμπληρώσει υπάρχει ήδη
  στο πρωτόκολλο.*
- **Any e-mail registered by someone else** now says by whom in its first line: *Καταχωρίστηκε από τον χρήστη … με
  αριθμό …* (*από εσάς* for one's own), instead of the old extra line. After *Ανανέωση* the amber card becomes such an
  ordinary «registered by …» card.
- **The stamp button** of *Τα αρχεία του πρωτοκόλλου* shows only when one of the files takes a stamp (PDF, docx, odt,
  JPG, PNG).

Code: `EmailInbox::register()` / `lostEntries()`, `InboxMoves::state()`, `email-inbox.blade.php`, `inbox-pane.blade.php`,
`inbox-saved-files.blade.php`, `app.scss`. Guide: [INBOX.md](../INBOX.md).

## How it was verified

- PHPUnit: `InboxMoveLaterTest::test_the_second_of_two_saves_says_its_form_was_not_saved` (two users, the second's
  summary not saved: amber, by whom, the table; after *Ανανέωση* an ordinary card; the first user's own card says *από
  εσάς*), `InboxTest::test_an_email_is_registered_once_whoever_has_it_on_screen` (same folder: «already in the
  protocol»), `InboxTest::test_files_are_stamped_only_after_registering` (a user who may not see the protocol: only their
  own values, no protocol column), `InboxTest::test_no_stamp_button_for_a_protocol_with_only_its_email`,
  `InboxBesideTest` (the column beside is amber too). The whole suite.
- Browser (`e2e/tests/inbox-outage.spec.js`, the R5zk test, both settings on and the mail server frozen): the second
  user picks another folder and gets the amber card with the folder in the table.

![The second user's card](img/R5zm/r5zm-not-saved.png)

Manual: *Register an e-mail → After registering* (both languages) and the troubleshooting page of the system operator's
manual.

## Owner actions

Step **275** in OWNER-TODO: repeat the two-user test on the 8081 copy after the update.

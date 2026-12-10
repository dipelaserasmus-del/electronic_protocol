# Signing in and out

This page explains how to sign in to the application, how to get a new password, and how to sign out.

![The sign-in page](../img/user-sign-in.png)

## Sign in

1. Open the address of the application in your browser. The office administrator gives you this address.
2. The first page opens at once with the sign-in form *Είσοδος*, under the banner of your office. There is
   nothing else to press first. At the bottom of the page, *Πληροφορίες* opens information about the application
   and its licence (also without signing in); *Εγχειρίδιο χρήσης* opens this manual in a new tab once the system
   operator has published it as web pages, and until then it is marked «σύντομα» (coming soon).
3. In *Όνομα χρήστη*, type your user name.
4. In *Κωδικός*, type your password.
5. Optional: tick *Να με θυμάσαι* (see below).
6. Press *Είσοδος*.

The application opens your home page. By default it is the list of protocols (*Όλα τα πρωτόκολλα*); for writers
(*Συγγραφέας*) and readers (*Αναγνώστης*) it is *προς Διεκπεραίωση*, the protocols assigned to you for handling. You can
choose another home page under ⚙ of the list: see [The screen](the-screen.md).

If the user name or the password is wrong, a message in red appears under the field. Type them again. Passwords
are case-sensitive: check that Caps Lock is off.

## «Να με θυμάσαι»

When you tick *Να με θυμάσαι*, the browser keeps you signed in, also after you close it, for 30 days (the number is
set by the server's operator; if the box is not there, it was turned off). The next time you open the application,
you do not need to type your password. *Έξοδος* ends it at once, on every browser where you ticked it. After the
30 days (counted from the first time you ticked it) the application asks for your password again.

- Tick it only on your own office computer.
- Do not tick it on a shared or public computer.

## A code from your phone (Έλεγχος δύο βημάτων)

The administrator can ask for a second step at sign-in: after your password, a 6-digit code from an app on your phone
(Authy, Google Authenticator or Microsoft Authenticator). Then nobody can enter your account with your password
alone. It is off unless the administrator turns it on; when it is on, you can also choose it for yourself.

**Set it up (once).** If the administrator requires it, the page *Ρύθμιση ελέγχου δύο βημάτων* opens right after
your password. Otherwise open it yourself: your name at the top right → *Έλεγχος δύο βημάτων…* → *Ενεργοποίηση…*.

1. Install one of the apps on your phone.
2. In the app, choose to add an account and scan the QR code on the page. If the phone cannot scan it, type the key
   written under the code instead.
3. Type the 6-digit code that the app shows, then press *Ενεργοποίηση*.

**Every sign-in.** After your password the page *Έλεγχος δύο βημάτων* asks for the code. Open the app, type the code
that it shows now and press *Είσοδος*. A code changes every 30 seconds and works only once; if it is refused, wait for
the next one.

- Tick *Να μη ζητηθεί ξανά σε αυτόν τον υπολογιστή για 5 ημέρες* on your own office computer: for 5 days only the
  password is asked there. Never on a shared computer.
- After 5 wrong codes in a minute you wait a little, as with passwords.

**Turn it off.** On *Έλεγχος δύο βημάτων…*, type the current code under *Απενεργοποίηση* and press it. If the
administrator requires it for you, it cannot be turned off.

**You lost or changed your phone.** Ask the administrator to reset it. At your next sign-in you set it up again with
the new phone.

## Too many wrong passwords

After 5 wrong passwords within one minute, the application stops accepting attempts for a short time. The message
says *Πολλές προσπάθειες σύνδεσης. Παρακαλώ δοκιμάστε ξανά σε … δευτερόλεπτα.* Wait for the number of seconds
shown, then try again. After many wrong passwords (for example, a program trying to guess yours) the wait can be up
to 15 minutes.

If you still cannot sign in, ask for a new password (below) or ask the administrator.

## You forgot your password

1. On the page *Είσοδος*, press *Ξεχάσατε τον κωδικό;*.
2. The page *Νέος κωδικός* opens. In *E-mail*, type the e-mail address of your account.
3. Press *Αποστολή συνδέσμου*.
4. Open the e-mail that you receive and press the link in it.
5. The page *Νέος κωδικός* opens again, with your user name already in *Όνομα χρήστη*, and two more fields:
   - *Νέος κωδικός*: your new password.
   - *Ο κωδικός ξανά*: the same new password again.
6. Press *Αλλαγή κωδικού*. You can now sign in with the new password.

A new password signs you out on every other computer where you were signed in. If several accounts share the e-mail
address, each gets its own link, which changes only that account's password.

If no e-mail arrives, your account may have no e-mail address, or a different one, or it is not active (inactive
accounts get no link). Ask the administrator.

## Your account is not active

If the administrator has marked your account as inactive, you cannot sign in, even with the right password. Ask
the administrator to activate it again.

## Sign out

1. At the top right, press your name.
2. In the menu, press *Έξοδος*.

Sign out when you leave a shared computer. After you sign out, the browser's Back button shows the sign-in page,
not your pages.

## See also
- [The screen](the-screen.md)
- [User manual: contents](index.md)

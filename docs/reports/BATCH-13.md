# Batch 13 — The second security review (2026-12-02 / 12-03)

Last update: 2026-12-03 16:29 (Z18 docs audit: R4s, R3n, A11, A12, R1x, V03, S05 and S06 added, the steps fixed; all merged, each only after its
required CI jobs were green and the automated review was answered)

You asked (2026-12-02), after milestone M2 (tag `milestone-M2-batch-12`): «multiple users will be logged in (or trying
to log in), upload multiple types of files, potentially dangerous, since they will be coming from the internet; make
sure none of the users' actions can break the system or allow it to leak data; is there a mechanism that hinders users
from using scripts to try guessing credentials?»

Besides the review, this batch took your requests of the same days: R4s, R3n, A11, A12, R1x, the upgrades (V03),
laravel/ui removed (S05) and the two-step sign-in (S06) (the table's last rows).

**How:** four reviewers read the whole application, each with one area and without the others' conclusions: sign-in
and the server; files and e-mail; access between users; injected code and overload. Every finding was checked in the
code before anything was changed, and every fix has a test. The table of all findings is in [Z17a.md](Z17a.md).

**Your question about scripts:** before, there was one limit: 5 wrong passwords for one user name **from one
computer**, then a minute's wait. A script could try one password on every user name, or one user name from many
computers, without end. Now also: **20 wrong passwords for one user name from any computers**, and **50 from one
computer for any user names**, in 15 minutes; then those sign-ins wait, even with the right password, and *Ιστορικό
ενεργειών* shows it. In the worst case a script gets about 1,900 guesses a day at one user name, against passwords of
at least 8 characters.

| Task | Result | PR | Report |
|---|---|---|---|
| Z17a | Sign-in: the two counters above; a «forgotten password» link works only for its own account (accounts sharing an office mailbox could reset each other's, an administrator's too) and signs that account out everywhere else; a session left open on another computer now ends after 2 hours; `TRUSTED_PROXIES=*` refused | [#236](https://github.com/dipelaserasmus-del/electronic_protocol/pull/236) | [Z17a](Z17a.md) |
| Z17b | Files and e-mail: a crafted Word file can no longer bring another protocol's scan into its preview; one hostile e-mail can no longer stop the inbox for everyone; large e-mails are downloaded a few at a time, over 48 MB only shown; «archive bombs» are not opened; more dangerous file types refused; readers cannot upload | [#237](https://github.com/dipelaserasmus-del/electronic_protocol/pull/237) | [Z17b](Z17b.md) |
| Z17c | Between users: a limited writer can no longer write into others' protocols through *Σχετικοί αριθμοί*; the Excel file keeps a subject like «=…» as text (it could run as a formula); searches, typed numbers and receipts have limits; a page left open loses the inbox at once | [#238](https://github.com/dipelaserasmus-del/electronic_protocol/pull/238) | [Z17c](Z17c.md) |
| Z17d | The server: 12 PHP workers instead of 5 (five slow requests no longer stop everybody), 200 s per request; nginx runs only the application and serves no hidden files; no versions shown; the manual says how to reach it from outside the office safely | [#239](https://github.com/dipelaserasmus-del/electronic_protocol/pull/239) | [Z17d](Z17d.md) |
| Z17e | Your two questions: a file over 64 MB is named in Greek and not sent; several files go up in batches of at most 64 MB and 20 files (two of 40 MB together were both refused); asking for a new-password link and a refused attempt are in *Ιστορικό ενεργειών* | [#242](https://github.com/dipelaserasmus-del/electronic_protocol/pull/242) | [Z17e](Z17e.md) |
| R4s | Your report: a writer finds the file they removed in *Κάδος → Συνημμένα* and can restore it (only their own; the administrator still sees all) (step 155) | [#243](https://github.com/dipelaserasmus-del/electronic_protocol/pull/243) | [R4s](R4s.md) |
| R3n | The advanced search page is called *Σύνθετη αναζήτηση πρωτοκόλλων*, without the *Λίστα* / *Νέο* buttons (the top bar has both) (step 156 ok) | [#245](https://github.com/dipelaserasmus-del/electronic_protocol/pull/245) | [R3n](R3n.md) |
| A11 | Writers no longer see *Κενά στην αρίθμηση*, in the list nor on *Έλεγχοι*; every other finding stays (step 157 ok) | [#244](https://github.com/dipelaserasmus-del/electronic_protocol/pull/244) | [A11](A11.md) |
| A12 | *Έλεγχοι* has *Όλα* / *Δικά μου*, as the list (step 158) | [#247](https://github.com/dipelaserasmus-del/electronic_protocol/pull/247) | [A12](A12.md) |
| R1x | A receipt sent by e-mail is noted in *Παρατηρήσεις* at once, and a save afterwards keeps the note (step 159) | [#250](https://github.com/dipelaserasmus-del/electronic_protocol/pull/250) | [R1x](R1x.md) |
| V03 | Your answer to question 6: the libraries and build tools at current versions (Node 26, Vite 8, Guzzle 8, Playwright); the tests also on PHP 8.6; markpdf kept as the stamp's fail-over (step 161) | [#241](https://github.com/dipelaserasmus-del/electronic_protocol/pull/241) | [V03](V03.md) |
| S05 | Sign-in and passwords on Laravel's own code; the old laravel/ui package removed; nothing changes for you (step 162) | [#253](https://github.com/dipelaserasmus-del/electronic_protocol/pull/253) | [S05](S05.md) |
| S06 | Your request: a 6-digit code from a phone app at sign-in, off until you turn it on; required per user, reset for a lost phone (step 163) | [#254](https://github.com/dipelaserasmus-del/electronic_protocol/pull/254) | [S06](S06.md) |

## What is left for you
1. Questions 7 and 8 answered (2026-12-03): the office network only; receipts as now.
2. **Steps 154 and 160**: the wrong-password waits, big files and what *Ιστορικό ενεργειών* shows; **155, 158 and 159**:
   the trash for writers, *Δικά μου* on *Έλεγχοι*, the receipt note (156 and 157 checked by you); **161–163**: the
   upgrades, sign-in on Laravel's own code, the two-step sign-in.
3. **After the move**: the address check (DEPLOYMENT.md §7 step 5).

## What is next
The rehearsal of the move on port 8090 and the move itself ([DEPLOYMENT.md](../DEPLOYMENT.md)), when it suits you.

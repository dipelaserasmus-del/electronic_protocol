# Learning from past forwards (FR10)

Last update: 2026-12-23 22:13 (FR10b: compared with the most used people and groups)

**State:** FR10a, the report the owner runs, is ready. FR10 (suggested recipients in the application) is decided from its numbers. Nothing here is part of the running application.

## Run the report

On the development computer, not the server. Python 3.9 or newer is enough (Fedora and macOS with developer tools have it); nothing is installed.

1. **Let Thunderbird have the whole e-mails**, not only their titles: *Account Settings → Synchronisation & Storage → Keep messages for this account on this computer*, and wait until it has downloaded them. An e-mail kept
   only on the server is not in its files.
2. **Copy its folders to the disk.** In Thunderbird: *Help → Troubleshooting Information → Profile Folder → Open Folder*. Close Thunderbird, and copy `ImapMail` (and `Mail`, if it has the account's local folders) to the external disk. The
   sent e-mails matter most; the inbox and its subfolders give the original of each forward.
3. **Run it** in the code folder, with the folder's own path (more than one may be given, e.g. an archive of older years):

   ```bash
   python3 tools/forward_report.py "/run/media/$USER/DISK/ImapMail"
   ```

   It says how many GB are left. About ten seconds per GB on a fast disk; an external one may need more. `Ctrl+C` stops it, with no harm.
4. **Read the report**, and send it if you agree: it has only totals. `--show-groups` also shows the addresses of each group found, to help in making the groups of *Επαφές*: **that part is for you only**.

If it says that no folder of sent e-mails was recognised, add `--mine office@example.gr` (more than once for more addresses).

## What it promises

- It only reads. The script refuses, for itself, to write or change any file, to run another program and to use the network (`guard()`; on Linux the system also gives it a network with nothing in it).
- No name, address, subject, folder or file name in the report or in an error message.
- Claude writes and tests it with invented e-mails only. The real ones, and the disk, stay with the owner.

## How it works

| Step | Rule |
|---|---|
| Files | Thunderbird's folders (mbox) and single e-mails (`.eml`, maildir). E-mails deleted but not yet compacted, copies in more than one folder and `.pst`/`.msg` are left out |
| Ours | The senders found in a folder named *Sent* / *Απεσταλμένα* (also in IMAP's own spelling), or `--mine` |
| A forward | Thunderbird's mark `X-Forwarded-Message-Id`; else `Fwd:`, `FW:`, `ΠΡΘ:` first in the subject (Outlook, webmail). `Re: Fwd:` is an answer |
| Its original | By the mark; else the newest received with the same subject in the 120 days before; else only its sender, from the lines above the forwarded text |
| Whom it went to | To, Cc and Bcc together, without the office itself. Five or more people are «a group», the same one while 80% of them are the same |
| What it learns from | Words of the subject and of the files' names, the sender's address, domain and name. A year ago counts half |
| The test | The newest 25%, one by one in order: a guess from everything before it, then the real recipients |

## How to read the numbers

- **«Without recipients (Bcc not kept)»**: how much of the past cannot teach anything.
- **«The most possible»**: how often the same people had been chosen before. No method can do better.
- **«From the sender only»** near **«Sender, subject and files»**: the administrator's rules (FR05) would be enough, without learning. Much lower: learning is worth it.
- **The two small tables** (1–4 people, 5 or more): the same three ways for each kind. Learning is worth it only where its line is clearly better than «Always the most used».
- **«It is sure of its first guess in … and then right in …»**: when the application could offer one group, already ticked or not.

Tests: `python3 tests/forwards/test_forward_report.py -v` (CI: *Progress tracker & data hygiene*). Next: FR10, after the owner has seen the numbers; forwarding itself: [FORWARDING.md](FORWARDING.md).

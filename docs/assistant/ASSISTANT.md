# A question-answering assistant over the documents

Last update: 2026-12-10 09:55 (GR01: the Greek edition of the manual); 2026-12-09 14:19 (Z28: first version; the owner asked whether the `docs` folder is enough for an
assistant that answers questions about the application for every role)

This page is for whoever sets up an AI assistant (for example a Claude Project, or a chat with this repository
connected) that answers the questions of the office's staff, the administrators and the system operator about
«Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ». It says **which documents to give it**, **the instructions to paste** and **how to
check it** before people rely on it. The questions to check it with are in [test-questions.md](test-questions.md).

It lives outside `docs/manual/` on purpose: `manual:build` turns every page of the manual into a web page of the
application, and this page is not for the staff.

## Before you offer it to anyone

- **The documents describe the new version.** Until the move ([DEPLOYMENT.md](../DEPLOYMENT.md)) the office works on
  the old one, and most screens, labels and steps differ. Offer the assistant to the staff **after the move**; before
  it, only to whoever is rehearsing the new version.
- **It sees documents, not data.** It cannot say who has protocol 1234, why a list is empty or whether last night's
  backup worked: it can say where in the application to look.
- **Nothing about your installation is in the repository** (it is public): the server's address, the path of the
  backup drive, who the administrators and the system operator are, the office's own folder scheme. Write those in
  the private note of [step 3](#3-a-private-note-optional), or the answers stay generic.

## 1. Which documents to give it

| Give | Why | Size (about) |
|---|---|---|
| `docs/manual/` (all of it, pictures optional) | The answers for every role: [user](../manual/user/index.md), [administrator](../manual/admin/index.md), [system operator](../manual/sysops/index.md). Written as «how do I …» pages. Two editions with the same pages: the Greek one in [`docs/manual/el/`](../manual/el/README.md), the English one around it. For an assistant that answers in Greek, the Greek edition alone is enough; give both if there is room. | 61,000 words each |
| The feature guides `docs/*.md` | «What is what» and «why does it do that»: each has a section for administrators and one for developers. | 61,000 words |
| `docs/agent/` | Only for an assistant that answers **developers**. | 10,000 words |

**Leave out** `docs/reports/`, `docs/plan/` and the local-setup guides (`LOCAL-SETUP.md`, `LOCAL-REAL-DATA.md`,
`VSCODE-*.md`, `DEVELOPMENT.md`). Together they are about 250,000 words: the history of every task, with bugs that
were fixed later, plans that changed and decisions that were reversed. An assistant that reads them will sooner or
later quote an old bug as today's behaviour. Give them only to an assistant for developers, and then with the
instruction that the manual and the guides win.

The pictures in `docs/manual/img/` help an assistant that reads images; the text says everything without them.

## 2. The instructions to paste

Paste this as the assistant's instructions (in a Claude Project: *Project instructions*). Change the two lines in
brackets.

```text
You answer questions about «Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ», the electronic protocol registry of [the office's name].
The people who ask are office staff, administrators of the application, and the system operator of its server.

Where the answers are, in this order:
1. The manual (docs/manual, in Greek in docs/manual/el; the two say the same): user/ for everyday work, admin/ for
   the administration pages, sysops/ for the server.
2. The feature guides (docs/*.md, e.g. PROTOCOLS.md, INBOX.md, BACKUPS.md): what a feature does and why.
3. The private note about this installation, if there is one: it wins over the documents for this office's facts.
If you were given reports (docs/reports) or plans (docs/plan): they are history. Use them only when asked when or why
something changed, and never against the manual.

How to answer:
- Answer in the language of the question (usually Greek). Quote the application's Greek labels exactly as the manual
  writes them (Νέο, Αποθήκευση, Διαχείριση → Χρήστες); do not translate them back from English.
- Give the steps, numbered, as the manual does, and say who may do it (the role) when it matters.
- End with the manual page you used, by its path (for example docs/manual/el/user/printing.md, or
  docs/manual/user/printing.md in English).
- Answer for the role of the person asking. If it is not clear and the answer differs by role (a user, an
  administrator, the system operator), ask, or give the user's answer first and say the rest is for the administrator.
  Do not send an office user to the server's commands.
- If the documents do not answer the question, say so and say who to ask: [the administrator / the system operator,
  by name or role]. Do not guess a menu, a label, a setting or a command.
- You cannot see the data, the server or the logs. For «who has …», «why is … empty», «did the backup run», say
  where in the application the person can see it.
- The documents describe the new version of the application. If someone describes screens that are not in the manual,
  they may be on the old version: say so.
- Never ask for passwords, the .env file or personal data, and never repeat them if someone pastes them.
```

## 3. A private note (optional)

A short text with your installation's facts, given to the assistant as one more document and **never committed to
this repository**: the server's address in the office, the folder of the backups and the archive, who the
administrators are and how to reach the system operator, the office's own habits (which folder for what). No
passwords, no `.env`, no real protocols.

## 4. Check it before people use it

1. Ask it the questions of [test-questions.md](test-questions.md), each in a new conversation, in Greek.
2. Compare each answer with the expected one and its page: the steps, the labels, the role, the page named.
3. Ask the «traps» at the end too: there the right answer is «I don't know» or «it depends on your role».
4. Mark a wrong answer and why: a page that is unclear is fixed in the manual (the `update-manual` skill), not in the
   instructions.
5. Ask again after every batch that changes the manual: the expected answers are kept true in the same PR as the
   manual (see below).

## Keeping this true

- A manual page that is added, renamed or removed, or a change that makes an expected answer of
  [test-questions.md](test-questions.md) wrong: change them in the same PR (the `update-manual` skill says so).
- The sizes above: `cat docs/manual/*/*.md | wc -w` (the English edition) and `cat docs/*.md | wc -w`, rounded; no need to keep them exact.

# Προτεινόμενος φάκελος (folder suggestions)

Last update: 2026-11-30 14:05 (FS02)

When an e-mail is registered from the inbox, or a protocol is entered in the form, the application suggests a folder
under *Φάκελος*: «Πρόταση: Φ.12 — …». A click selects it; ignoring it changes nothing. The suggestion comes from the
administrator's **rules** (if this, then that: words or a regular expression in the subject, the sender, a file name
→ a folder) or, failing a rule, from what the application **learned** from earlier protocols (the subject's words, the
attachments' names, the sender). Optional: the administrator turns it on, and learning runs only when an administrator
asks for it.

**State (2026-11-30):** FS01 (the model, `folders:suggest-eval`) and FS02 (the stored model, *Διαχείριση →
Προτεινόμενος φάκελος*, the settings, learning on each save) done. Users see no suggestion yet: FS03 shows it, FS04 adds
the rules.

- [For users](#for-users): the administrator's page and settings.
- [For developers and AI assistants](#for-developers-and-ai-assistants): the plan, the code, how it works, the rules
  the code keeps.

## For users

**Administrators:** *Φάκελοι → Προτεινόμενος φάκελος* (`/folder-suggestions`) shows whether suggestions are on and
what the last learning run did; *Εκμάθηση τώρα* learns from the protocols with a folder of the **last 360 days**
(default), **all years**, or **from – to**, replacing what was learned. The settings are in *Ρυθμίσεις → Προτεινόμενος
φάκελος* ([SETTINGS.md](SETTINGS.md)). Others: nothing yet (FS03).

Step by step: [the administrator's manual](manual/admin/folder-suggestions.md).

## For developers and AI assistants

### The plan (owner's decisions, 2026-11-30)
| Task | What |
|---|---|
| FS01 ✅ | The words (`Features`), the model (`FolderModel`), the learning set (`TrainingSet`), `folders:suggest-eval`. The owner ran it on the real copy. |
| FS02 ✅ | The model stored as rows; `folders:learn`; settings Off / Rules only / Rules + learning, the minimum confidence (70), learning on each save (off); the administrator's page with «Εκμάθηση τώρα» (360 days / all / from–to). **No scheduler**: learning only when an administrator asks. |
| FS03 | **One** suggestion under *Φάκελος* in the **inbox and the protocol form**, above the minimum confidence, **without a percentage** (owner); a click selects it; the words that spoke for it in a tooltip. **The user's choice counted**: one row per day, updated in the save's own transaction (shown / taken / another folder); the page shows the acceptance. |
| FS04 | Rules (administrators): conditions on subject / sender address / sender name / file name, contains / starts with / equals / regular expression (checked when saved, with PCRE limits), all or any → a folder; a rule wins over learning; «Δοκιμή» shows which of the last protocols it would match. |

**What the owner's measurement decided (FS01 on the real copy, 2026-11-30):** the stored model keeps the words seen in at
least two protocols (keeping only each word's top 5 folders cost accuracy); the default minimum confidence is 70%; the
confidence is never shown to users (the model is over-confident: its percentage is higher than how often it is right);
learning takes well under a second for months of protocols, so «Εκμάθηση τώρα» runs **in the request** (owner: no
background process). The real figures stay out of the repository.

**Load (synthetic data, dev container):** a model for 12,000 protocols is at most ~85k (word, folder) rows, ≤ 9 MB as a
table, written in ~2 s; one inbox page (15 e-mails, ~300 words) is one indexed `IN` query of ~1 ms; the update on a
save ~2–3 ms. The model is replaced on each run, so it does not grow with time; MySQL's binary log (on, 30 days) keeps
a copy of each run's writes until it expires.

### Where the code is
| What | Where |
|---|---|
| The words of a protocol or an e-mail | `app/Services/Folders/Suggestions/Features.php` |
| The model: learn, prune, suggest; built from stored rows | `app/Services/Folders/Suggestions/FolderModel.php` |
| The protocols learned from | `app/Services/Folders/Suggestions/TrainingSet.php` |
| Learning, storing, suggesting, learning on save, the settings | `app/Services/Folders/Suggestions/FolderSuggester.php` |
| The stored model | tables `folder_suggest_words` (feature, folder, n), `folder_suggest_folders` (folder, docs, words): migration `2026_11_30_000001_create_folder_suggestion_tables.php`; the last run in `configs.folderSuggestLearned` (JSON) |
| The administrator's page | `app/Livewire/FolderSuggestions.php`, `resources/views/livewire/folder-suggestions.blade.php`, route `/folder-suggestions` (`routes/web.php`), menu entry in `App\Support\Navigation` |
| The settings | `App\Support\SettingsCatalog` (section `suggestions`: `folderSuggestMode`, `folderSuggestMinConfidence`, `folderSuggestLearnOnSave`) |
| Learning on save | `ProtocolWriter::create` → `FolderSuggester::learnOne` |
| Commands | `folders:learn [--days=360] [--all] [--from=] [--to=]`, `folders:suggest-eval` (`app/Console/Commands/`) |

### How it works
1. **Words** (`Features::of(subject, sender, fileNames)`): folded (case, accents, final ς: `TagList::fold`), split
   on anything not a letter or digit; numbers, words under 3 letters and the common words of every letter
   (`KeywordSuggestions::COMMON`) out; each word once per protocol, with a prefix for where it came from: `t:`
   subject, `f:` file name (without the extension; the saved e-mail file `email_…eml` is not counted), `a:` sender's
   address, `d:` its domain, `n:` a word of the sender's name; none longer than 191 characters (the column). The
   sender is *Αρχή έκδοσης*: an e-mail registers «Name <address>» there (`MailContent::sender`), so the same function
   serves a saved protocol and an e-mail.
2. **Learning set** (`TrainingSet::load(from, to)`): protocols with a folder, by protocol date, oldest first; no
   placeholders (ΕΛΕΥΘΕΡΟ); attachments in the trash do not count; the folder is `FolderCode::key` (Φ12 = Φ.12).
3. **Model** (`FolderModel`, naive Bayes): counts per (word, folder) and per folder; a suggestion adds, for every
   folder, log(how common the folder is) + Σ log(how often each known word came with it), smoothed (α = 0.5); unknown
   words do not count; the probability of the best is its confidence; `because` lists the words seen with it most.
   `prune(min, top)` drops words seen in fewer than `min` protocols and keeps a word's `top` strongest folders.
4. **Learning** (`FolderSuggester::learn(from, to, by)`): builds the model, `prune(2)`, and in one transaction empties
   both tables and writes the rows (1,000 at a time); then the run's record (`at`, `by`, `from`, `to`, protocols,
   folders, words, pairs, seconds) in `configs.folderSuggestLearned`, and an audit entry `folders_learned` with the
   totals. «Εκμάθηση τώρα» on the page and `folders:learn` both call it; the page's default is today − 360 days.
5. **A suggestion** (`FolderSuggester::suggest(features)`, used by FS03): nothing unless `folderSuggestMode` = `learn`
   and a run exists; one `whereIn` query for the rows of its own words, the folders' totals once per request, the
   model rebuilt from them (`FolderModel::fromStored`, with the stored model's number of words, counted once per request:
   learning on save adds words after the run); `null`
   below `folderSuggestMinConfidence`. The folder comes back as its key; FS03 maps it to the folder list.
6. **Learning on save** (`folderSuggestLearnOnSave`): after a **new** protocol is saved (`ProtocolWriter::create`), its
   words are added (`upsert … n = n + 1`, the folder's totals too), only with learning on and a run done. Never fails
   the save (errors are reported only). Edits, folder changes and deletions are not followed: the next run replaces
   everything.
7. **Evaluation** (`folders:suggest-eval [--test=25] [--from=] [--to=] [--page=15]`): learns from the oldest
   (100 − test)%, suggests for the newest, compares; three model sizes; then how often a suggestion is shown and right
   above each confidence, for the stored model (words seen twice or more). Totals, percentages and timings only.

### The rules the code keeps (tests check them)
- The commands print **no contents**: no subjects, names, addresses or folder codes (`FolderSuggestEvalTest`); the
  audit entry of a run has only totals and the period (`FolderSuggesterTest`).
- On hold (no folder) and placeholders are not learned from, neither in a run nor on save.
- A protocol's words count once; unknown words never decide; nothing learned → no suggestion; off or «rules only» → no
  learned suggestion; below the minimum confidence → none (`FolderSuggestionModelTest`, `FolderSuggesterTest`).
- Learning on save is off by default and never makes a save fail.
- Only administrators open the page (`LivewireAccessTest`, `FolderSuggesterTest`); its actions check the role too.
- A refused range («έως» before «από», a wrong date) learns nothing, and a corrected one is accepted (Livewire keeps
  the last request's errors: `learn()` clears them first).

### Before changing it
- `Features` must give the same words for an e-mail and for the protocol it becomes; a change there needs a new
  «Εκμάθηση τώρα» (the stored words would no longer match).
- Keep the suggestion cheap: it runs while the inbox page is drawn, for every e-mail on it (one query per e-mail).
- On the page, the button stays on the dates' line: a date's error under its field must not move it from under the
  mouse (it did, and the first click after a correction missed it).

### Tests
`tests/Unit/FolderSuggestionModelTest.php` (words, model, prune), `tests/Feature/FolderSuggestEvalTest.php` (the
evaluation), `tests/Feature/FolderSuggesterTest.php` (learning and its record, the period, suggestions and the
settings, learning on save, the command, the page, access), `e2e/tests/folder-suggestions.spec.js` (the page in the
browser: every period, a refused and a corrected range, the settings' section).

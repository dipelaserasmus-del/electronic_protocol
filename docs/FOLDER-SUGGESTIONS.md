# Προτεινόμενος φάκελος (folder suggestions)

Last update: 2026-11-30 12:05 (FS01)

When an e-mail is registered from the inbox, or a protocol is entered in the form, the application suggests a folder
under *Φάκελος*: «Πρόταση: Φ.12 — … (87%)». A click selects it; ignoring it changes nothing. The suggestion comes from
the administrator's **rules** (if this, then that: words or a regular expression in the subject, the sender, a file
name → a folder) or, failing a rule, from what the application **learned** from earlier protocols (the subject's
words, the attachments' names, the sender). Optional: the administrator turns it on, and learning runs only when an
administrator asks for it.

**State (2026-11-30):** FS01 done: the learning model and `folders:suggest-eval`, which measures how well and how fast
it would work on a database. Nothing is shown to users yet; the plan is below.

- [For users](#for-users): what it will do.
- [For developers and AI assistants](#for-developers-and-ai-assistants): the plan, the code, how it works, the rules
  the code keeps.

## For users

Nothing to see yet. The administrator (owner) runs the evaluation on the real copy:
`./dev.sh real artisan folders:suggest-eval` prints only totals, percentages and timings.

## For developers and AI assistants

### The plan (owner's decisions, 2026-11-30)
| Task | What |
|---|---|
| FS01 | The words (`Features`), the model (`FolderModel`), the learning set (`TrainingSet`), `folders:suggest-eval`. No screen. The owner runs it on the real copy; the result decides the defaults (threshold, period). |
| FS02 | The model stored in a table (word, folder, count); `folders:learn`; *Ρυθμίσεις*: Off / Rules only / Rules + learning, and **learning on each save** (separate switch, **off** by default). An admin page: last run, how long, size, «Εκμάθηση τώρα» for the **last 360 days** (default), **all years** or **from–to**; it runs in a process of its own after the page has answered. **No scheduler** (owner): learning only when an administrator asks. |
| FS03 | **One** suggestion under *Φάκελος* in the **inbox and the protocol form**, above a confidence threshold; a click selects it; the words that spoke for it in a tooltip. **The user's choice recorded** (owner: only if it costs nothing): one counter row per day, updated in the save's own transaction (shown / taken / another folder); the admin page shows the acceptance. |
| FS04 | Rules (administrators): conditions on subject / sender address / sender name / file name, contains / starts with / equals / regular expression (checked when saved, with PCRE limits), all or any → a folder; a rule wins over learning; «Δοκιμή» shows which of the last protocols it would match. |

**Load (measured before FS01, synthetic data, dev container):** a model for 12,000 protocols is ~85k (word, folder)
rows, ≤ 9 MB as a table, written in ~2 s; one inbox page (15 e-mails, ~300 words) is one indexed `IN` query of
~1 ms; the update on a save ~2–3 ms. The model is replaced on each run, so it does not grow with time; it is written
to MySQL's binary log too (on, 30 days). A slower server may take about twice as long.

### Where the code is
| What | Where |
|---|---|
| The words of a protocol or an e-mail | `app/Services/Folders/Suggestions/Features.php` |
| The model: learn, prune, suggest | `app/Services/Folders/Suggestions/FolderModel.php` |
| The protocols learned from | `app/Services/Folders/Suggestions/TrainingSet.php` |
| The evaluation | `app/Console/Commands/FolderSuggestEval.php` (`folders:suggest-eval`) |

### How it works
1. **Words** (`Features::of(subject, sender, fileNames)`): folded (case, accents, final ς: `TagList::fold`), split
   on anything not a letter or digit; numbers, words under 3 letters and the common words of every letter
   (`KeywordSuggestions::COMMON`) out; each word once per protocol, with a prefix for where it came from: `t:`
   subject, `f:` file name (without the extension; the saved e-mail file `email_…eml` is not counted), `a:` sender's
   address, `d:` its domain, `n:` a word of the sender's name. The sender is *Αρχή έκδοσης*: an e-mail registers
   «Name <address>» there (`MailContent::sender`), so the same function serves a saved protocol and an e-mail.
2. **Learning set** (`TrainingSet::load(from, to)`): protocols with a folder, by protocol date, oldest first; no
   placeholders (ΕΛΕΥΘΕΡΟ); attachments in the trash do not count; the folder is `FolderCode::key` (Φ12 = Φ.12).
3. **Model** (`FolderModel`, naive Bayes): counts per (word, folder) and per folder; a suggestion adds, for every
   folder, log(how common the folder is) + Σ log(how often each known word came with it), smoothed (α = 0.5); unknown
   words do not count; the probability of the best is its confidence; `because` lists the words seen with it most.
   `prune(min, top)` drops words seen in fewer than `min` protocols and keeps a word's `top` strongest folders.
4. **Evaluation** (`folders:suggest-eval [--test=25] [--from=] [--to=] [--page=15]`): learns from the oldest
   (100 − test)%, suggests for the newest, compares; three model sizes (all words / seen twice / twice and top 5
   folders); right %, words, pairs, the table's estimated size (105 bytes a row, measured), times; then how often a
   suggestion is shown and right above each confidence.

### The rules the code keeps (tests check them)
- `folders:suggest-eval` prints **no contents**: no subjects, names, addresses or folder codes (the owner sends its
  output; `FolderSuggestEvalTest`).
- On hold (no folder) and placeholders are not learned from.
- A protocol's words count once; unknown words never decide; nothing learned → no suggestion (`FolderSuggestionModelTest`).

### Before changing it
- `Features` must give the same words for an e-mail and for the protocol it becomes; a change there needs a new
  learning run (FS02's stored model).
- Keep the suggestion cheap: it runs while the inbox page is drawn, for every e-mail on it.

### Tests
`tests/Unit/FolderSuggestionModelTest.php` (words, model, prune), `tests/Feature/FolderSuggestEvalTest.php` (the
command: split, totals, nothing private in the output, refusals).

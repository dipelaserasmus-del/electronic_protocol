# Προτεινόμενος φάκελος (folder suggestions)

Last update: 2026-12-23 00:34 (FR03: a listed sender is one sender under all its names, [SENDER-NAMES.md](SENDER-NAMES.md)); 2026-12-09 16:11 (Z27: MySQL's binary log is off); 2026-12-02 22:33 (Z16: the state line's menu path; R6n: the page is a section of Ρυθμίσεις; R1t: the form's Θέμα sent as typed; a save without a folder shows the suggestion with a warning; FS04; FS03)

When an e-mail is registered from the inbox, or a protocol is entered in the form, the application suggests a folder
under *Φάκελος*: «Πρόταση: Φ.12 — …». A click selects it; ignoring it changes nothing. The suggestion comes from the
administrator's **rules** (if this, then that: words or a regular expression in the subject, the sender, a file name
→ a folder) or, failing a rule, from what the application **learned** from earlier protocols (the subject's words, the
attachments' names, the sender). Optional: the administrator turns it on, and learning runs only when an administrator
asks for it.

**State (2026-12-02):** FS01 (the model, `folders:suggest-eval`), FS02 (the stored model, *Ρυθμίσεις → Προτεινόμενος
φάκελος* since R6n, the settings, learning on each save) and FS03 (the suggestion under *Φάκελος* in the inbox and
the new protocol form, the choices counted) and FS04 (the administrator's rules) done: Batch 11 complete.

- [For users](#for-users): the administrator's page and settings.
- [For developers and AI assistants](#for-developers-and-ai-assistants): the plan, the code, how it works, the rules
  the code keeps.

## For users

**Administrators:** *Ρυθμίσεις → Προτεινόμενος φάκελος* (R6n: the settings and, under them, the page; `/folder-suggestions` redirects there) shows whether suggestions are on and
what the last learning run did; *Εκμάθηση τώρα* learns from the protocols with a folder of the **last 360 days**
(default), **all years**, or **from – to**, replacing what was learned. The settings are in *Ρυθμίσεις → Προτεινόμενος
φάκελος* ([SETTINGS.md](SETTINGS.md)). *Αποδοχή* on the page: of the new protocols saved with a suggestion shown, how
many took it and how many chose another folder (the last 30 days, and in all). *Κανόνες* on the page (FS04): «if the
subject / the sender's address / the sender's name / a file name contains / starts with / is exactly / matches the
regular expression … (all or any of the conditions), then this folder»; tried in their order before learning, the first
that matches wins; on/off, ↑ ↓, *Αλλαγή*, *Διαγραφή*, and *Δοκιμή*: which of the last 500 protocols it matches and
whether they already have its folder.

**Everyone who registers:** with *Μόνο από κανόνες* (rules) or *Από κανόνες και από εκμάθηση* (rules, then learning), a line under *Φάκελος* in the inbox (each e-mail) and
in the form of a new protocol: «💡 Πρόταση: Φ.12 · description». One folder, no percentage; a click chooses it (the
line goes); the mouse over it shows the words it went by («θέμα: άδεια, … · αποστολέας: …») or the rule («Από τον
κανόνα «…» του διαχειριστή»). Nothing while editing a
saved protocol, or when the field already has that folder.

Step by step: [the administrator's manual](manual/admin/folder-suggestions.md).

## For developers and AI assistants

### The plan (owner's decisions, 2026-11-30)
| Task | What |
|---|---|
| FS01 ✅ | The words (`Features`), the model (`FolderModel`), the learning set (`TrainingSet`), `folders:suggest-eval`. The owner ran it on the real copy. |
| FS02 ✅ | The model stored as rows; `folders:learn`; settings Off / Rules only / Rules + learning, the minimum confidence (70), learning on each save (off); the administrator's page with «Εκμάθηση τώρα» (360 days / all / from–to). **No scheduler**: learning only when an administrator asks. |
| FS03 ✅ | **One** suggestion under *Φάκελος* in the **inbox and the protocol form**, above the minimum confidence, **without a percentage** (owner); a click selects it; the words that spoke for it in a tooltip. **The user's choice counted**: one row per day, updated in the save's own transaction (shown / taken / another folder); the page shows the acceptance. |
| FS04 ✅ | Rules (administrators): conditions on subject / sender address / sender name / file name, contains / starts with / equals / regular expression (checked when saved, with PCRE limits), all or any → a folder; a rule wins over learning; «Δοκιμή» shows which of the last protocols it would match. |

**What the owner's measurement decided (FS01 on the real copy, 2026-11-30):** the stored model keeps the words seen in at
least two protocols (keeping only each word's top 5 folders cost accuracy); the default minimum confidence is 70%; the
confidence is never shown to users (the model is over-confident: its percentage is higher than how often it is right);
learning takes well under a second for months of protocols, so «Εκμάθηση τώρα» runs **in the request** (owner: no
background process). The real figures stay out of the repository.

**Load (synthetic data, dev container):** a model for 12,000 protocols is at most ~85k (word, folder) rows, ≤ 9 MB as a
table, written in ~2 s; one inbox page (15 e-mails, ~300 words) is one indexed `IN` query of ~1 ms; the update on a
save ~2–3 ms. The model is replaced on each run, so it does not grow with time (MySQL's binary log, which kept a
copy of each run's writes for 30 days, is off since Z27).

### Where the code is
| What | Where |
|---|---|
| The words of a protocol or an e-mail | `app/Services/Folders/Suggestions/Features.php` |
| The model: learn, prune, suggest; built from stored rows | `app/Services/Folders/Suggestions/FolderModel.php` |
| The protocols learned from | `app/Services/Folders/Suggestions/TrainingSet.php` |
| Learning, storing, suggesting, learning on save, the settings | `app/Services/Folders/Suggestions/FolderSuggester.php` |
| The stored model | tables `folder_suggest_words` (feature, folder, n), `folder_suggest_folders` (folder, docs, words): migration `2026_11_30_000001_create_folder_suggestion_tables.php`; the last run in `configs.folderSuggestLearned` (JSON) |
| The administrator's page | `app/Livewire/FolderSuggestions.php`, `resources/views/livewire/folder-suggestions.blade.php`, drawn under the section's settings by `SettingsPage` (`SettingsCatalog::PAGES`; R6n), `settings-saved` refreshes its state; `/folder-suggestions` redirects (`routes/web.php`) |
| The settings | `App\Support\SettingsCatalog` (section `suggestions`: `folderSuggestMode`, `folderSuggestMinConfidence`, `folderSuggestLearnOnSave`) |
| Learning on save | `ProtocolWriter::create` → `FolderSuggester::learnOne` |
| The rules (FS04) | `app/Services/Folders/Suggestions/SuggestRules.php` (fields, checks, `texts`, `matches`, `matching`, `errors`, `folder`), model `App\Models\FolderSuggestRule`, table `folder_suggest_rules` (position, name, folder, match, conditions JSON, active): migration `2026_12_01_000002_create_folder_suggest_rules_table.php`; the page's *Κανόνες* in `FolderSuggestions` (`newRule`, `editRule`, `saveRule`, `deleteRule`, `toggleRule`, `moveRule`, `tryRule`); the action history: kind `folder_suggest_rule` |
| The suggestion shown, the choice counted | `app/Services/Folders/Suggestions/FolderSuggestion.php` (`for`, `taken`, `count`, `acceptance`); the line `resources/views/components/folder-suggestion.blade.php` (`<x-folder-suggestion>`); `EmailInbox::folderSuggestion`, `ProtocolForm::folderSuggestion`; table `folder_suggest_days` (day, shown, taken, other): migration `2026_12_01_000001_create_folder_suggest_days_table.php` |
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
7. **Rules** (FS04, `SuggestRules`): a condition looks at the subject, the sender's address or name (from *Αρχή
   έκδοσης*, «Name <x@y>») or each file name (not the saved e-mail file). «περιέχει», «αρχίζει από», «είναι ακριβώς»
   compare folded texts (case, accents, final ς, repeated spaces do not count); «κανονική έκφραση» is the administrator's
   pattern without delimiters, run as `~…~iu` (case does not count, **accents do**) with `pcre.backtrack_limit` 10,000
   and `pcre.recursion_limit` 1,000, restored after: a pattern past the limits only fails to match. Saving checks it:
   it must compile, and must not run past the limits on 200 repeated letters (`(a+)+$`). All or any of the conditions;
   at most 10, values up to 200 characters; the folder must be in the list (stored as its code there).
   `FolderSuggestion::for` tries the active rules in order (`position`, read once per request) **before learning**, in
   both «Μόνο από κανόνες» and «Από κανόνες και από εκμάθηση»; the first that matches and whose folder is still in the
   list wins (`rule` = its name; the tooltip names it). «Δοκιμή» runs the rule in the form, unsaved, on the last 500
   protocols (by id) with their attachments' names: how many match, how many already have its folder, the first 10.
   Adding, changing, switching, moving and deleting a rule are in the action history (`folder_suggest_rule`): a new
   rule with every field (name, folder, «Αν ισχύει», the conditions in words, on/off), a deleted one with every field
   as it was, a change with what changed, a move with each rule's old and new place (Codex review on #209: the page and
   the CSV show only the changes).
8. **Shown** (`FolderSuggestion::for(subject, sender, fileNames)`): a rule's folder, or FolderSuggester's suggestion as a folder of
   today's list (`keepvalues`, read once per request; a learned folder no longer in the list: none), its description,
   and `because` with the words as they were written (`θέμα: …, όνομα αρχείου: …, αποστολέας: …, διεύθυνση, τομέας`).
   Inbox: from the subject the protocol will have (typed, or the attachment's name for an e-mail without one), the
   form's *Αρχή έκδοσης* and the e-mail's attachments; form: *Θέμα* (or the file's guess), *Αρχή έκδοσης* and the files
   being added, for a new protocol only. *Θέμα* and *Αρχή έκδοσης* are sent when the field is left (`.live.blur`, both
   places; Codex review on #203); the new protocol form's *Θέμα* also as it is typed (`.live.debounce.600ms`, R1t,
   owner 2026-12-02: the suggestion follows the subject until a folder is chosen), so the line follows an edit and the save counts the suggestion that was on the page. `<x-folder-suggestion>` draws the line unless the field already has that folder
   (`FolderSuggestion::taken`: the same code as FolderCode compares it); a click is `$set` of the field, so the folder's
   retention follows it as with the picker.
9. **Counted** (owner: only if it costs nothing): the inbox and the form send the suggestion again with the save
   (`folder_suggested`, computed on the server as for the page); `ProtocolWriter::create` calls `FolderSuggestion::count`
   **inside the save's transaction** (one upsert of today's row: shown + 1, taken or other + 1). A refused save counts
   nothing (checked before the transaction). Only numbers per day: no protocol, user or folder.
10. **Evaluation** (`folders:suggest-eval [--test=25] [--from=] [--to=] [--page=15]`): learns from the oldest
   (100 − test)%, suggests for the newest, compares; three model sizes; then how often a suggestion is shown and right
   above each confidence, for the stored model (words seen twice or more). Totals, percentages and timings only.

### The rules the code keeps (tests check them)
- The commands print **no contents**: no subjects, names, addresses or folder codes (`FolderSuggestEvalTest`); the
  audit entry of a run has only totals and the period (`FolderSuggesterTest`).
- On hold (no folder) and placeholders are not learned from, neither in a run nor on save.
- A protocol's words count once; unknown words never decide; nothing learned → no suggestion; off or «rules only» → no
  learned suggestion; below the minimum confidence → none (`FolderSuggestionModelTest`, `FolderSuggesterTest`).
- Learning on save is off by default and never makes a save fail.
- The suggestion is one folder of the list, never with a percentage; none while editing; hidden when already chosen;
  the choice counted with the save, taken or another, a refused save not (`FolderSuggestionShownTest`).
- Rules (FS04, `FolderSuggestRulesTest`): case, accents and spaces never count except accents in a regular expression;
  each condition its own field; the e-mail file is not a file name; all / any; a pattern that does not compile, or is
  too slow, is refused at its field; one past the limits on a long text only fails to match, quickly; the first active
  rule with its folder in the list wins, before learning, in both modes; off → nothing; «Δοκιμή» saves nothing; the
  history keeps every change; only administrators.
- Only administrators open the page (`LivewireAccessTest`, `FolderSuggesterTest`); its actions check the role too.
- A refused range («έως» before «από», a wrong date) learns nothing, and a corrected one is accepted (Livewire keeps
  the last request's errors: `learn()` clears them first).

### Before changing it
- `Features` must give the same words for an e-mail and for the protocol it becomes; a change there needs a new
  «Εκμάθηση τώρα» (the stored words would no longer match).
- Keep the suggestion cheap: it runs while the inbox page is drawn, for every e-mail on it (one query per e-mail).
- The count runs inside the save's transaction, under the numbering lock: keep it one upsert of today's row. A save
  undone after its commit (the inbox's files not stored, `undoCreate`) leaves its count: one in many, accepted.
- A rule keeps its folder as the code chosen: a folder renamed or merged later leaves the rule without a folder (⚠ on
  the page; it suggests nothing) until the administrator changes it.
- On the page, the button stays on the dates' line: a date's error under its field must not move it from under the
  mouse (it did, and the first click after a correction missed it).

### Tests
`tests/Unit/FolderSuggestionModelTest.php` (words, model, prune), `tests/Feature/FolderSuggestEvalTest.php` (the
evaluation), `tests/Feature/FolderSuggesterTest.php` (learning and its record, the period, suggestions and the
settings, learning on save, the command, the page, access), `tests/Feature/FolderSuggestionShownTest.php` (FS03: the suggestion,
the form, the inbox, the counts, the acceptance), `tests/Feature/FolderSuggestRulesTest.php` (FS04: conditions, checks,
order and modes, the form's tooltip, the page's actions and «Δοκιμή», the history, access), `e2e/tests/folder-suggestions.spec.js` (the page in the browser: every
period, a refused and a corrected range, the settings' section; FS03: the line in the form and the inbox, its tooltip,
the click; FS04: a rule refused, corrected, tried, saved, suggested in the form, deleted).

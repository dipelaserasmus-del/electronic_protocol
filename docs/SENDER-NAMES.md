# Ονομασίες αποστολέων (senders' aliases)

Last update: 2026-12-23 09:48 (FR11: a corrected sender says so, and one click puts it back); 2026-12-23 00:34 (FR03: first version)

Some senders' e-mails, mostly schools', carry a badly set name (`1o DHMOTIKO SCHOLEIO AGIOU`). An administrator lists such senders,
each with its designated name, e-mail addresses and other names (aliases). A new e-mail of a listed sender fills *Αρχή έκδοσης*
in with the designated name, and a search for that name also finds the protocols registered under the others. Nothing stored is
rewritten; an empty list changes nothing. **Not part of forwarding** and not a directory of contacts: only the senders who need it
(owner, 2026-12-22: the schools under supervision; the name made general, «senders aliases», 2026-12-23).

For users: [the manual's page](manual/admin/sender-names.md).

## Where the code is

| What | Where |
|---|---|
| The list | table `known_senders` (`name` unique, `addresses` and `aliases` JSON lists), model `App\Models\KnownSender` |
| Which listed sender it is; the prefill; the search | `App\Services\Senders\SenderNames` (scoped: one instance and one read of the list per request; `KnownSender` forgets it when saved or deleted) |
| Checking, saving, many at once, the CSV | `App\Services\Senders\SenderList` |
| The page | *Ρυθμίσεις → Ονομασίες αποστολέων* (`SettingsCatalog::PAGES`), `App\Livewire\SendersPage`, `livewire/senders-page.blade.php`, `resources/modern/senders.js` (reads a CSV in the browser: UTF-8, else windows-1253) |
| Used by | `EmailRegistration::defaults()` (inbox and `.eml` in the form), `ProtocolSearch` (`orListed()`: the words and *Αρχή έκδοσης*), `search/results.blade.php`, `SearchController::suggest()`, the note under *Αρχή έκδοσης* (`partials/sender-corrected.blade.php`, in the inbox and in a form filled from an `.eml`), `Features::ofListed()` and `SuggestRules::texts()` (folder suggestions), `DuplicateRule` |

## The rules the code keeps (tests check them)

- **The address decides.** Without a listed address, a name decides only if it can be one sender's: `alsoFits()` finds the other
  senders that have the same name, or whose designated name begins with it, also across Greek and Latin letters (`sound()`). Such
  a name is marked on the page and never prefills.
- **A correction is always said** (FR11, owner 2026-12-23), also when the e-mail has only an address: a click puts back what the e-mail had, another corrects it again. The note is there only while the field holds one of the two.
- **Names are compared whole**, without case, accents or double spaces; never «contains».
- **The search** looks for the text in the designated names, then for those senders' addresses, or their other names when the
  protocol does not have another listed sender's address. The user's rights apply as in any search. A number alone (`12`) does
  not look at the list. «1o» with a Latin letter is «1ο».
- **Folder suggestions and duplicates** take all the names of a listed sender as one sender; a rule written for an old name still works.
- **Many at once: all lines or none**, and nothing is taken out. The CSV reads back unchanged (`SenderList::csv()`, `import()`).
- Administrators only; each change is in the action history (`known_sender`).

## Before changing it

- `orListed()` matches the address inside the text of *Αρχή έκδοσης* (`Name <address>`, `MailContent::sender()`): change both together.
- The archive ΑΡΙΑΔΝΗ searches its own packages and does not know the list.
- `import-old` replaces the database: the list goes with it (export first, [the checklist](MOVE-DAY-CHECKLIST.md)).

Tests: `tests/Feature/SenderNamesTest.php`, `e2e/tests/senders.spec.js`.

# Contacts, groups and forwarding

Last update: 2026-12-23 01:21 (FR02: contacts and groups; the forwarding itself follows with FR04, FR08, FR07)

Optional for the whole application (owner, 2026-12-22): one setting, `contactsMode`, administrators only, **off by default**. The plan is in
[BACKLOG](plan/BACKLOG.md) («Batches 26–28»); what sch.gr accepts is in [FR01](reports/FR01.md). For users: [the manual's page](manual/admin/contacts.md).

## Where the code is

| What | Where |
|---|---|
| On or off | `App\Support\ContactsMode`: `contacts()` before anything of this is shown or done |
| Contacts and groups | tables `contacts` (`addresses`, `aliases` JSON lists; `code`, `user_id` optional), `contact_groups`, `contact_group_members`; models `Contact`, `ContactGroup` |
| Checking, saving, deleting one, each in the action history | `App\Services\Contacts\Directory` |
| Many at once (Excel, CSV, Thunderbird's CSV and LDIF) and back out | `App\Services\Contacts\ContactFiles`: `read()` → `plan()` (shown) → `import()` |
| The page | `/contacts`, `App\Livewire\ContactsPage`, `livewire/contacts-page.blade.php`; the file is read in the browser (`resources/modern/senders.js`) |

## The rules the code keeps (tests check them)

- **Off means off.** `Navigation` shows nothing; the route and every Livewire action answer 404 (403 to who is not an administrator, on or off). The
  contacts stay in the database. New code in front of a database without the tables counts as off.
- **An address belongs to one contact**, so that a sender is one of them. Names may repeat. An e-mail goes to the **first** address (`Contact::address()`);
  the others only recognise the contact. `Directory::isAddress()` refuses line breaks and lists.
- **Groups hold contacts, not groups.** Deleting a group keeps its contacts; deleting a contact takes it out of its groups; deleting a user
  leaves the contact.
- **An import takes nothing out.** A line is the contact with one of its addresses, or its code; else a new one. A known contact keeps its name (the line's
  becomes another name) and its kind unless the line says one. A line that cannot be used, or fits two contacts, is left out and named. `import()` makes the
  plan again on what the directory has at that moment, in one transaction.
- **The CSV reads back unchanged.** Cells that a spreadsheet would run as a formula get a `'`, which `read()` takes off.
- The linked user is only written here; it does nothing until FR08.

Not the same as [*Ονομασίες αποστολέων*](SENDER-NAMES.md) (FR03), which corrects senders' names and works without this. Its senders can be copied here.

## Before changing it

`ContactsTest`, `LivewireAccessTest`, `RouteAccessTest`; browser `e2e/tests/contacts.spec.js`. A real Thunderbird has not read the LDIF yet: OWNER-TODO, step 307.

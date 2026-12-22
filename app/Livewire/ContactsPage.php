<?php

namespace App\Livewire;

use App\Models\Contact;
use App\Models\ContactGroup;
use App\Models\User;
use App\Services\Contacts\ContactFiles;
use App\Services\Contacts\Directory;
use App\Support\ContactsMode;
use App\Support\Roles;
use App\Support\TagList;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * FR02 (owner, 2026-12-22): «Διαχείριση → Επαφές», administrators only and only while the directory is on (ContactsMode): the
 * contacts and their groups, one by one or many at once (Excel, CSV, Thunderbird), and back out as CSV or LDIF. Sends nothing.
 */
class ContactsPage extends Component
{
    /** Contacts drawn at once; more are found with the search */
    public const SHOWN = 200;

    #[Url(except: 'contacts')]
    public string $tab = 'contacts';

    /** Only the contacts with this text in a name, an address or the code */
    public string $search = '';

    /** Only this group's contacts ('' all, 'none' those in no group) */
    public string $inGroup = '';

    /** The contact being added (id null) or changed; null: no form open */
    public ?array $contact = null;

    /** The same for a group: id, name, members (ids, as text) */
    public ?array $group = null;

    public bool $manyOpen = false;

    /** What is pasted, or read from the file by the browser (resources/modern/senders.js) */
    public string $many = '';

    /** The group they all go to as well */
    public string $manyGroup = '';

    /** The kind of the new ones whose line says none */
    public string $manyKind = 'other';

    /** @var list<string> */
    public array $manyErrors = [];

    /** What the import would do (ContactFiles::plan()), shown before it is done; null: not asked */
    public ?array $plan = null;

    /** The senders' names of FR03 are what is imported, not the box */
    public bool $fromSenders = false;

    public function boot(): void
    {
        abort_unless(Roles::of(auth()->user()) === Roles::ADMIN, 403);
        abort_unless(ContactsMode::contacts(), 404);
    }

    public function show(string $tab): void
    {
        $this->cancel();
        $this->tab = $tab === 'groups' ? 'groups' : 'contacts';
    }

    public function cancel(): void
    {
        $this->reset('contact', 'group', 'manyOpen', 'many', 'manyGroup', 'manyKind', 'manyErrors', 'plan', 'fromSenders');
        $this->resetErrorBag();
    }

    public function add(): void
    {
        $this->cancel();
        $this->contact = ['id' => null, 'name' => '', 'kind' => 'school', 'code' => '', 'addresses' => '', 'aliases' => '', 'user_id' => '',
            'groups' => ctype_digit($this->inGroup) ? [$this->inGroup] : []];
    }

    public function edit(int $id): void
    {
        $c = Contact::findOrFail($id);
        $this->cancel();
        $this->contact = ['id' => $c->id, 'name' => $c->name, 'kind' => $c->kind, 'code' => (string) $c->code, 'addresses' => implode("\n", $c->addresses),
            'aliases' => implode("\n", $c->aliases), 'user_id' => (string) $c->user_id, 'groups' => $c->groups()->pluck('contact_groups.id')->map(fn ($g) => (string) $g)->all()];
    }

    public function save(): void
    {
        if ($this->contact === null) {
            return;
        }
        $this->resetErrorBag();
        $text = fn (string $field) => is_scalar($this->contact[$field] ?? null) ? (string) $this->contact[$field] : '';
        $id = $this->contact['id'] ?? null;
        $stored = $id === null ? null : Contact::findOrFail((int) $id);
        $values = Directory::tidy(['name' => $text('name'), 'kind' => $text('kind'), 'code' => $text('code'), 'user_id' => $text('user_id'),
            'addresses' => preg_split('/[\s,;|]+/u', $text('addresses')) ?: [], 'aliases' => preg_split('/[\r\n|]+/u', $text('aliases')) ?: []]);
        $errors = Directory::errors($values, Contact::when($stored, fn ($q) => $q->whereKeyNot($stored->id))->get());
        foreach ($errors as $field => $message) {
            $this->addError("contact.$field", $message);
        }
        if ($errors !== []) {
            return;
        }
        $saved = Directory::save($stored, $values, self::ids($this->contact['groups'] ?? []));
        $this->contact = null;
        $this->dispatch('toast', message: "Αποθηκεύτηκε: {$saved->name}.", type: 'success');
    }

    public function delete(int $id): void
    {
        $c = Contact::findOrFail($id);
        Directory::delete($c);
        $this->cancel();
        $this->dispatch('toast', message: "Διαγράφηκε η επαφή: {$c->name}.", type: 'success');
    }

    public function addGroup(): void
    {
        $this->cancel();
        $this->tab = 'groups';
        $this->group = ['id' => null, 'name' => '', 'members' => []];
    }

    public function editGroup(int $id): void
    {
        $g = ContactGroup::findOrFail($id);
        $this->cancel();
        $this->tab = 'groups';
        $this->group = ['id' => $g->id, 'name' => $g->name, 'members' => $g->contacts()->pluck('contacts.id')->map(fn ($c) => (string) $c)->all()];
    }

    public function saveGroup(): void
    {
        if ($this->group === null) {
            return;
        }
        $this->resetErrorBag();
        $id = $this->group['id'] ?? null;
        $stored = $id === null ? null : ContactGroup::findOrFail((int) $id);
        $name = trim((string) preg_replace('/\s+/u', ' ', is_scalar($this->group['name'] ?? null) ? (string) $this->group['name'] : ''));
        if (($error = Directory::groupError($name, $stored?->id)) !== null) {
            $this->addError('group.name', $error);

            return;
        }
        $saved = Directory::saveGroup($stored, $name, self::ids($this->group['members'] ?? []));
        $this->group = null;
        $this->dispatch('toast', message: "Αποθηκεύτηκε η ομάδα: {$saved->name}.", type: 'success');
    }

    public function deleteGroup(int $id): void
    {
        $g = ContactGroup::findOrFail($id);
        Directory::deleteGroup($g);
        $this->cancel();
        if ($this->inGroup === (string) $id) {
            $this->inGroup = '';
        }
        $this->dispatch('toast', message: "Διαγράφηκε η ομάδα: {$g->name}. Οι επαφές της μένουν.", type: 'success');
    }

    public function openMany(): void
    {
        $this->cancel();
        $this->manyOpen = true;
    }

    /** «Έλεγχος»: what the import would do; nothing is saved */
    public function check(): void
    {
        $this->fromSenders = false;
        $this->makePlan();
    }

    /** «Από τις Ονομασίες αποστολέων» (FR03) */
    public function checkSenders(): void
    {
        $this->cancel();
        $this->manyOpen = $this->fromSenders = true;
        $this->makePlan();
    }

    private function makePlan(): void
    {
        $plan = ContactFiles::plan($this->read(), $this->manyGroup, $this->manyKind);
        $this->manyErrors = $plan['error'] !== null ? [$plan['error']] : [];
        $this->plan = $plan['error'] !== null ? null : self::shortened($plan);
    }

    public function import(): void
    {
        if ($this->plan === null) {
            return;
        }
        $done = ContactFiles::import($this->read(), $this->manyGroup, $this->manyKind);
        if ($done['error'] !== null) {
            $this->manyErrors = [$done['error']];

            return;
        }
        $this->cancel();
        $this->tab = 'contacts';
        $this->dispatch('toast', message: 'Νέες επαφές: '.count($done['new']).' · συμπληρώθηκαν: '.count($done['changed']).' · χωρίς αλλαγή: '.$done['same'].'.', type: 'success');
    }

    /** Another text or group: what was shown is no longer what would be done */
    public function updated(string $property): void
    {
        if (in_array($property, ['many', 'manyGroup'], true)) {
            $this->plan = null;
            $this->fromSenders = $property === 'manyGroup' && $this->fromSenders;
            if ($this->fromSenders) {
                $this->makePlan();
            }
        }
    }

    private function read(): array
    {
        return $this->fromSenders ? ['rows' => Directory::sendersAsRows(), 'groups' => []] : ContactFiles::read($this->many);
    }

    /** The page needs the numbers and a few names, not thousands of them */
    private static function shortened(array $plan): array
    {
        foreach (['new', 'changed', 'groups', 'problems', 'notes'] as $list) {
            $plan[$list.'Count'] = count($plan[$list]);
            $plan[$list] = array_slice($plan[$list], 0, 20);
        }

        return $plan;
    }

    public function download(): StreamedResponse
    {
        return response()->streamDownload(fn () => print (ContactFiles::csv()), 'epafes-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function downloadLdif(): StreamedResponse
    {
        return response()->streamDownload(fn () => print (ContactFiles::ldif()), 'epafes-thunderbird-'.now()->format('Y-m-d').'.ldif', ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /** @return list<int> */
    private static function ids(mixed $ids): array
    {
        return array_values(array_map('intval', array_filter((array) $ids, fn ($id) => is_scalar($id) && ctype_digit((string) $id))));
    }

    public function render()
    {
        $groups = ContactGroup::withCount('contacts')->orderBy('name')->get()->sortBy('name', SORT_NATURAL)->values();
        $all = Contact::with(['groups:id,name', 'user:id,name'])->orderBy('name')->orderBy('id')->get()->sortBy('name', SORT_NATURAL)->values();
        $find = TagList::fold(trim($this->search));
        $rows = $all->filter(fn (Contact $c) => match ($this->inGroup) {
            '' => true,
            'none' => $c->groups->isEmpty(),
            default => $c->groups->contains('id', (int) $this->inGroup),
        })->filter(fn (Contact $c) => $find === '' || str_contains(TagList::fold(implode("\n", [$c->name, (string) $c->code, ...$c->addresses, ...$c->aliases])), $find));

        return view('livewire.contacts-page', ['groups' => $groups, 'all' => $all, 'found' => $rows->count(), 'rows' => $rows->take(self::SHOWN),
            'users' => $this->contact === null ? collect() : User::where('active', 1)->orderBy('name')->get(['id', 'name', 'email']),
            'senders' => \App\Models\KnownSender::exists()]);
    }
}

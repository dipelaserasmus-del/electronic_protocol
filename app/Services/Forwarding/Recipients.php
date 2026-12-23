<?php

namespace App\Services\Forwarding;

use App\Models\Contact;
use App\Models\ContactGroup;
use App\Models\Forward;
use App\Models\ForwardRecipient;
use App\Models\User;
use App\Services\Contacts\Directory;
use App\Support\TagList;
use Illuminate\Support\Collection;

/**
 * FR08: whom an e-mail goes to, from what was chosen (groups, contacts, addresses typed, members taken out for this e-mail): always
 * worked out here again, never taken from the browser. Each address once.
 */
final class Recipients
{
    /** @var array<string, array{address: string, name: ?string, contact_id: ?int, user_id: ?int}> by address */
    public array $people = [];

    /** @var array<int, array{name: string, count: int, out: int}> by group; how many get it, and how many were taken out */
    public array $groups = [];

    /** @var array<int, array{name: string, address: string}> contacts chosen one by one */
    public array $contacts = [];

    /** @var array<int, string> the users of the application among them who may be assigned a protocol: id => name */
    public array $users = [];

    /** @var array{groups: list<int>, contacts: list<int>, without: list<int>, typed: list<string>} what of it still exists */
    public array $pick = ['groups' => [], 'contacts' => [], 'without' => [], 'typed' => []];

    /** @param array<string, mixed> $pick */
    public static function of(array $pick): self
    {
        $ids = fn (string $key) => array_values(array_unique(array_map('intval', array_filter((array) ($pick[$key] ?? []), fn ($v) => is_int($v) || (is_string($v) && ctype_digit($v))))));
        $to = new self();
        $without = $ids('without');
        $groups = ContactGroup::with('contacts')->whereIn('id', $ids('groups'))->get()->keyBy('id');
        foreach ($ids('groups') as $id) {
            if (($g = $groups->get($id)) === null) {
                continue;
            }
            [$out, $in] = $g->contacts->partition(fn (Contact $c) => in_array($c->id, $without, true));
            $to->groups[$id] = ['name' => $g->name, 'count' => $in->count(), 'out' => $out->count()];
            $to->pick['groups'][] = $id;
            $to->pick['without'] = array_values(array_unique([...$to->pick['without'], ...$out->modelKeys()]));
            $in->each($to->add(...));
        }
        $contacts = Contact::whereIn('id', $ids('contacts'))->get()->keyBy('id');
        foreach ($ids('contacts') as $id) {
            if (($c = $contacts->get($id)) !== null) {
                $to->contacts[$id] = ['name' => $c->name, 'address' => $c->address()];
                $to->pick['contacts'][] = $id;
                $to->add($c);
            }
        }
        foreach (array_filter((array) ($pick['typed'] ?? []), is_string(...)) as $address) {
            $address = mb_strtolower(trim($address));
            if (Directory::isAddress($address) && ! in_array($address, $to->pick['typed'], true)) {
                $to->pick['typed'][] = $address;
                $to->people[$address] ??= ['address' => $address, 'name' => null, 'contact_id' => null, 'user_id' => null];
            }
        }
        $linked = array_filter(array_column($to->people, 'user_id'));
        $to->users = $linked === [] ? [] : User::whereIn('id', $linked)->whereNotNull('active')->orderBy('name')->pluck('name', 'id')->all();

        return $to;
    }

    private function add(Contact $c): void
    {
        $address = mb_strtolower($c->address());
        if ($address !== '') {
            $this->people[$address] ??= ['address' => $address, 'name' => $c->name, 'contact_id' => $c->id, 'user_id' => $c->user_id];
        }
    }

    /** @return list<string> as they are written in the record: «Όλα τα σχολεία (χωρίς 2)» */
    public function groupNames(): array
    {
        return array_values(array_map(fn ($g) => $g['name'].($g['out'] ? " (χωρίς {$g['out']})" : ''), $this->groups));
    }

    /** «Όλα τα σχολεία, Τμήμα Α και 2 ακόμη»: the groups first */
    public function inWords(): string
    {
        $one = [...array_values(array_map(fn ($c) => $c['name'], $this->contacts)), ...$this->pick['typed']];
        $some = array_slice($one, 0, 3);

        return implode(', ', [...$this->groupNames(), ...$some]).(count($one) > 3 ? ' και '.(count($one) - 3).' ακόμη' : '');
    }

    /**
     * What typing finds, groups first: without accents, by any name, the address or the code.
     *
     * @return array{groups: Collection<int, ContactGroup>, contacts: Collection<int, Contact>}
     */
    public static function find(string $typed, int $most = 8): array
    {
        $words = array_values(array_filter(preg_split('/\s+/u', TagList::fold(trim($typed))) ?: [], fn ($w) => $w !== ''));
        if ($words === []) {
            return ['groups' => collect(), 'contacts' => collect()];
        }
        $has = function (string $text) use ($words) {
            $text = TagList::fold($text);

            return array_filter($words, fn ($w) => ! str_contains($text, $w)) === [];
        };

        return ['groups' => ContactGroup::withCount('contacts')->orderBy('name')->get()->filter(fn (ContactGroup $g) => $has($g->name))->take($most)->values()->toBase(),
            'contacts' => Contact::orderBy('name')->get()->filter(fn (Contact $c) => $has(implode("\n", [$c->name, (string) $c->code, ...$c->addresses, ...$c->aliases])))->take($most)->values()->toBase()];
    }

    /**
     * One click away: the groups this user forwarded to most in the last months (the latest first among equals), then the others by
     * name; and the last contacts chosen one by one.
     *
     * @return array{groups: Collection<int, ContactGroup>, contacts: Collection<int, Contact>}
     */
    public static function offered(User $user, int $groups = 8, int $contacts = 5): array
    {
        $past = Forward::where('user_id', $user->id)->where('created_at', '>', now()->subMonths(6))
            ->whereHas('recipients', fn ($q) => $q->where('status', '!=', ForwardRecipient::CANCELLED))->orderByDesc('id')->limit(300)->get(['id', 'groups', 'total']);
        $used = [];
        foreach ($past as $f) {
            foreach ($f->groups as $name) {
                $name = preg_replace('/ \(χωρίς \d+\)$/u', '', $name);
                $used[$name] = ($used[$name] ?? 0) + 1;
            }
        }
        $order = array_flip(array_keys($used));   // the latest first
        $all = ContactGroup::withCount('contacts')->orderBy('name')->get()
            ->sortBy(fn (ContactGroup $g) => [-($used[$g->name] ?? 0), $order[$g->name] ?? PHP_INT_MAX])->take($groups)->values();
        $alone = $past->filter(fn (Forward $f) => $f->groups === [])->take(30)->modelKeys();
        $ids = $alone === [] ? collect() : ForwardRecipient::whereIn('forward_id', $alone)->whereNotNull('contact_id')->orderByDesc('id')->pluck('contact_id')->unique()->take($contacts);
        $found = Contact::whereIn('id', $ids)->get()->keyBy('id');

        return ['groups' => $all->toBase(), 'contacts' => $ids->map(fn ($id) => $found->get($id))->filter()->values()->toBase()];
    }
}

<?php

namespace App\Services\Contacts;

use App\Models\Contact;
use App\Models\ContactGroup;
use App\Models\KnownSender;
use App\Models\User;
use App\Services\Audit\AuditLog;
use App\Services\Senders\SenderNames;
use App\Support\TagList;
use Illuminate\Support\Facades\DB;

/**
 * FR02: the directory of contacts and groups as an administrator edits it: what is wrong with one as typed, saving and deleting
 * (each in the action history). Many at once: ContactFiles.
 *
 * An address belongs to one contact, so that an e-mail's sender is one of them; two contacts may have the same name.
 */
final class Directory
{
    public const MAX_LENGTH = 191;

    /**
     * @param array{name?: mixed, kind?: mixed, code?: mixed, addresses?: list<string>, aliases?: list<string>, user_id?: mixed} $typed
     * @return array{name: string, kind: string, code: ?string, addresses: list<string>, aliases: list<string>, user_id: ?int}
     */
    public static function tidy(array $typed): array
    {
        $text = fn (string $key) => is_scalar($typed[$key] ?? null) ? (string) $typed[$key] : '';
        $name = SenderNames::tidyName($text('name'));
        $addresses = array_values(array_unique(array_filter(array_map(fn ($a) => mb_strtolower(trim((string) $a, " \t\r\n<>")), $typed['addresses'] ?? []), fn ($a) => $a !== '')));
        $aliases = [];
        foreach ($typed['aliases'] ?? [] as $a) {
            $a = SenderNames::nameOf((string) $a);
            if ($a !== '' && SenderNames::key($a) !== SenderNames::key($name)) {
                $aliases[SenderNames::key($a)] ??= $a;
            }
        }
        $code = (string) preg_replace('/\s+/u', '', $text('code'));

        return ['name' => $name, 'kind' => isset(Contact::KINDS[$text('kind')]) ? $text('kind') : 'other', 'code' => $code === '' ? null : $code,
            'addresses' => $addresses, 'aliases' => array_values($aliases), 'user_id' => ctype_digit($text('user_id')) && (int) $text('user_id') > 0 ? (int) $text('user_id') : null];
    }

    /**
     * What is wrong with a contact (as tidy() gives it) next to the other contacts, by field; empty: it can be saved.
     *
     * @param iterable<Contact> $others
     * @return array<string, string>
     */
    public static function errors(array $contact, iterable $others): array
    {
        $errors = [];
        if ($contact['name'] === '') {
            $errors['name'] = 'Γράψτε το όνομα της επαφής.';
        } elseif (mb_strlen($contact['name']) > self::MAX_LENGTH) {
            $errors['name'] = 'Έως '.self::MAX_LENGTH.' χαρακτήρες.';
        }
        if ($contact['addresses'] === []) {
            $errors['addresses'] = 'Γράψτε τουλάχιστον μία διεύθυνση e-mail.';
        }
        foreach ($contact['addresses'] as $a) {
            if (! self::isAddress($a)) {
                $errors['addresses'] = "Δεν είναι διεύθυνση e-mail: «{$a}».";
            }
        }
        foreach ($contact['aliases'] as $a) {
            if (mb_strlen($a) > self::MAX_LENGTH) {
                $errors['aliases'] = 'Κάθε ονομασία έως '.self::MAX_LENGTH.' χαρακτήρες.';
            }
        }
        if ($contact['code'] !== null && ! preg_match('/^[\p{L}\p{N}._\/-]{1,32}$/u', $contact['code'])) {
            $errors['code'] = 'Έως 32 γράμματα και αριθμοί.';
        }
        foreach ($others as $o) {
            if ($same = array_intersect($contact['addresses'], $o->addresses)) {
                $errors['addresses'] = 'Η διεύθυνση «'.reset($same)."» είναι ήδη στην επαφή «{$o->name}».";
            }
            if ($contact['code'] !== null && $o->code !== null && TagList::fold($o->code) === TagList::fold($contact['code'])) {
                $errors['code'] = "Ο κωδικός είναι ήδη στην επαφή «{$o->name}».";
            }
        }
        if ($contact['user_id'] !== null && User::whereKey($contact['user_id'])->doesntExist()) {
            $errors['user_id'] = 'Ο χρήστης δεν υπάρχει.';
        }

        return $errors;
    }

    /** An address that can be given to a mail server as it is: no line, comma or bracket of its own */
    public static function isAddress(string $address): bool
    {
        return mb_strlen($address) <= self::MAX_LENGTH && filter_var($address, FILTER_VALIDATE_EMAIL) !== false && preg_match('/[\s,;<>"()]/', $address) === 0;
    }

    /**
     * @param array $values checked with errors()
     * @param list<int>|null $groups its groups; null: as they are
     */
    public static function save(?Contact $contact, array $values, ?array $groups = null): Contact
    {
        return DB::transaction(function () use ($contact, $values, $groups) {
            $before = $contact !== null ? self::snapshot($contact) : [];
            $contact ??= new Contact();
            $new = ! $contact->exists;
            $contact->fill($values)->save();
            if ($groups !== null) {
                $contact->groups()->sync(ContactGroup::whereIn('id', $groups)->pluck('id'));
            }
            self::record($new ? 'created' : 'updated', 'contact', $contact->id, $contact->name, $before, self::snapshot($contact));

            return $contact;
        });
    }

    public static function delete(Contact $contact): void
    {
        $was = self::snapshot($contact);
        $contact->delete();
        self::record('deleted', 'contact', $contact->id, $contact->name, $was, []);
    }

    /** What is wrong with a group's name; null: nothing */
    public static function groupError(string $name, ?int $except): ?string
    {
        if ($name === '') {
            return 'Γράψτε το όνομα της ομάδας.';
        }
        if (mb_strlen($name) > self::MAX_LENGTH || str_contains($name, '|')) {
            return 'Έως '.self::MAX_LENGTH.' χαρακτήρες, χωρίς «|».';
        }

        return self::groupNamed($name, $except) !== null ? 'Υπάρχει ήδη ομάδα με αυτό το όνομα.' : null;
    }

    public static function groupNamed(string $name, ?int $except = null): ?ContactGroup
    {
        return ContactGroup::orderBy('id')->get()->first(fn (ContactGroup $g) => $g->id !== $except && SenderNames::key($g->name) === SenderNames::key($name));
    }

    /** @param list<int> $members the contacts in it, all of them */
    public static function saveGroup(?ContactGroup $group, string $name, array $members): ContactGroup
    {
        return DB::transaction(function () use ($group, $name, $members) {
            $before = $group !== null ? self::groupSnapshot($group) : [];
            $group ??= new ContactGroup();
            $new = ! $group->exists;
            $group->fill(['name' => $name])->save();
            $group->contacts()->sync(Contact::whereIn('id', $members)->pluck('id'));
            self::record($new ? 'created' : 'updated', 'contact_group', $group->id, $group->name, $before, self::groupSnapshot($group));

            return $group;
        });
    }

    public static function deleteGroup(ContactGroup $group): void
    {
        $was = self::groupSnapshot($group);
        $group->delete();
        self::record('deleted', 'contact_group', $group->id, $group->name, $was, []);
    }

    /**
     * The listed senders (FR03) as contacts, so that no school is typed twice: a new contact for each sender with an address, or
     * what is missing in the contact that has one of its addresses. As every import, nothing is taken out.
     */
    public static function sendersAsRows(): array
    {
        return KnownSender::orderBy('name')->get()->filter(fn (KnownSender $s) => $s->addresses !== [])
            ->map(fn (KnownSender $s) => ['name' => $s->name, 'addresses' => $s->addresses, 'aliases' => $s->aliases, 'kind' => '', 'code' => '', 'groups' => []])->values()->all();
    }

    /** @return array<string, string> */
    public static function snapshot(Contact $c): array
    {
        return ['name' => $c->name, 'kind' => Contact::KINDS[$c->kind] ?? $c->kind, 'code' => (string) $c->code, 'addresses' => implode(', ', $c->addresses),
            'aliases' => implode(' | ', $c->aliases), 'user_id' => $c->user_id === null ? '' : (string) User::whereKey($c->user_id)->value('name'),
            'groups' => $c->groups()->pluck('name')->implode(' | ')];
    }

    /** @return array<string, string> */
    private static function groupSnapshot(ContactGroup $g): array
    {
        return ['name' => $g->name, 'members' => $g->contacts()->pluck('name')->implode(' | ')];
    }

    private static function record(string $action, string $type, int $id, string $name, array $before, array $after): void
    {
        $changes = [];
        foreach ($before + $after as $field => $_) {
            [$old, $new] = [$before[$field] ?? '', $after[$field] ?? ''];
            if ($old !== $new) {
                $changes[$field] = [$old === '' ? null : $old, $new === '' ? null : $new];
            }
        }
        if ($changes !== []) {
            AuditLog::record($action, $type, $id, null, $changes, ['name' => $name]);
        }
    }
}

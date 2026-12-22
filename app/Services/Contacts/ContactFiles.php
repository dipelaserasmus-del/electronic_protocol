<?php

namespace App\Services\Contacts;

use App\Livewire\AuditHistory;
use App\Models\Contact;
use App\Models\ContactGroup;
use App\Services\Senders\SenderNames;
use App\Support\TagList;
use Illuminate\Support\Facades\DB;

/**
 * FR02: many contacts at once, from text (cells copied from Excel, a CSV, an address book Thunderbird exported as CSV or LDIF), and
 * back out: a CSV that reads back unchanged and an LDIF for the Thunderbirds, where a group is a mailing list.
 *
 * A line is the contact that has one of its addresses, or its code; otherwise a new one. The contact gets what is new;
 * nothing is taken out. A line that cannot be used is left out and named. plan() says what would happen, import() does it.
 */
final class ContactFiles
{
    public const MAX = 3000;

    public const COLUMNS = ['Ονομασία', 'E-mail', 'Άλλες ονομασίες', 'Είδος', 'Κωδικός', 'Ομάδες'];

    /** Thunderbird's CSV has its columns' names in the language of the program */
    private const THUNDERBIRD = [
        'name' => ['display name', 'εμφανιζόμενο όνομα', 'όνομα εμφάνισης', 'προβαλλόμενο όνομα'],
        'first' => ['first name', 'όνομα', 'μικρό όνομα'],
        'last' => ['last name', 'επώνυμο', 'επίθετο'],
        'nick' => ['nickname', 'ψευδώνυμο', 'παρατσούκλι'],
        'mail' => ['primary email', 'κύρια διεύθυνση email', 'κύριο email', 'κύρια διεύθυνση ηλ. ταχυδρομείου', 'πρωτεύον email', 'κύρια ηλ. διεύθυνση'],
        'mail2' => ['secondary email', 'δευτερεύουσα διεύθυνση email', 'δευτερεύον email', 'πρόσθετο email', 'δευτερεύουσα ηλ. διεύθυνση'],
    ];

    /** @return array{rows: array<int, array>, groups: array<string, list<string>>} the lines by number; the lists' names with their members' addresses */
    public static function read(string $text): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", (string) preg_replace('/^\x{FEFF}/u', '', $text));

        return preg_match('/^dn::?\s/mi', $text) ? self::readLdif($text) : ['rows' => self::readCsv($text), 'groups' => []];
    }

    /** @return array<int, array> */
    private static function readCsv(string $text): array
    {
        $first = strtok(ltrim($text, "\n"), "\n") ?: '';
        $separator = str_contains($first, "\t") ? "\t" : (str_contains($first, ';') ? ';' : (str_contains($first, ',') ? ',' : (str_contains($text, ';') ? ';' : "\t")));
        $in = fopen('php://temp', 'r+');
        fwrite($in, $text);
        rewind($in);
        $rows = [];
        $columns = null;
        for ($n = 1; ($cells = fgetcsv($in, null, $separator, '"', '')) !== false; $n++) {
            $cells = array_map(fn ($c) => trim((string) preg_replace("/^'(?=[=+\-@])/", '', trim((string) $c))), $cells);
            if (implode('', $cells) === '') {
                continue;
            }
            if ($rows === [] && $columns === null) {
                $columns = self::thunderbirdColumns($cells);
                if ($columns !== [] || SenderNames::key($cells[0]) === SenderNames::key(self::COLUMNS[0])) {
                    continue;   // the titles
                }
            }
            if ($columns) {
                $of = fn (string $what) => isset($columns[$what]) ? ($cells[$columns[$what]] ?? '') : '';
                $rows[$n] = self::row($of('name') ?: trim($of('first').' '.$of('last')), [$of('mail'), $of('mail2')], [$of('nick')]);
                continue;
            }
            $kind = SenderNames::key($cells[3] ?? '');
            $rows[$n] = self::row($cells[0], preg_split('/[|,\s]+/u', $cells[1] ?? '') ?: [], explode('|', $cells[2] ?? ''),
                (string) array_search($kind, array_map(SenderNames::key(...), Contact::KINDS), true), $cells[4] ?? '', explode('|', $cells[5] ?? ''));
            if ($kind !== '' && $rows[$n]['kind'] === '') {
                $rows[$n]['problem'] = 'Άγνωστο είδος «'.$cells[3].'».';
            }
        }
        fclose($in);

        return $rows;
    }

    /** @return array<string, int> empty: not Thunderbird's */
    private static function thunderbirdColumns(array $titles): array
    {
        $titles = array_map(SenderNames::key(...), $titles);
        $found = [];
        foreach (self::THUNDERBIRD as $what => $names) {
            foreach ($names as $name) {
                if (($at = array_search(SenderNames::key($name), $titles, true)) !== false) {
                    $found[$what] ??= (int) $at;
                }
            }
        }

        return isset($found['mail']) && (isset($found['name']) || isset($found['first']) || isset($found['last'])) ? $found : [];
    }

    private static function readLdif(string $text): array
    {
        $rows = $groups = [];
        $line = 1;
        foreach (preg_split('/\n{2,}/', $text, -1, PREG_SPLIT_OFFSET_CAPTURE) ?: [] as [$entry, $at]) {
            $line = substr_count(substr($text, 0, $at), "\n") + 1;
            $of = [];
            foreach (explode("\n", str_replace("\n ", '', $entry)) as $l) {   // a line that begins with a space continues the one before
                if (preg_match('/^([\w;-]+):(:?)\s*(.*)$/', $l, $m)) {
                    $of[strtolower($m[1])][] = trim($m[2] === ':' ? (string) base64_decode($m[3]) : $m[3]);
                }
            }
            $one = fn (string $key) => mb_check_encoding($of[$key][0] ?? '', 'UTF-8') ? $of[$key][0] ?? '' : '';
            if ($of === [] || ! isset($of['dn'])) {
                continue;
            }
            if (in_array('groupofnames', array_map('strtolower', $of['objectclass'] ?? []), true)) {
                $name = trim(mb_substr((string) preg_replace('/\s+/u', ' ', str_replace('|', ' ', $one('cn'))), 0, Directory::MAX_LENGTH));
                if ($name !== '') {
                    $members = array_map(fn ($m) => preg_match('/.*mail=([^,]+)/is', $m, $x) ? mb_strtolower(trim($x[1])) : '', $of['member'] ?? []);
                    $groups[$name] = array_values(array_unique([...$groups[$name] ?? [], ...array_filter($members)]));
                }
                continue;
            }
            $rows[$line] = self::row($one('cn') ?: trim($one('givenname').' '.$one('sn')), [$one('mail'), $one('mozillasecondemail')], [$one('mozillanickname')]);
        }

        return ['rows' => $rows, 'groups' => $groups];
    }

    private static function row(string $name, array $addresses, array $aliases, string $kind = '', string $code = '', array $groups = []): array
    {
        return ['name' => $name, 'addresses' => $addresses, 'aliases' => $aliases, 'kind' => $kind, 'code' => $code,
            'groups' => array_values(array_filter(array_map(fn ($g) => trim((string) preg_replace('/\s+/u', ' ', $g)), $groups), fn ($g) => $g !== ''))];
    }

    /**
     * What an import would do. Nothing is written.
     *
     * @param string $into a group they all go to as well
     * @param string $kind for the new contacts whose line says none (an address book of Thunderbird never does)
     * @return array{new: list<string>, changed: list<string>, same: int, groups: list<string>, members: int, problems: list<string>, notes: list<string>, error: ?string}
     */
    public static function plan(array $read, string $into = '', string $kind = ''): array
    {
        return self::work($read, $into, $kind, false);
    }

    /** The same, done; the plan is made again, on what the directory has now */
    public static function import(array $read, string $into = '', string $kind = ''): array
    {
        return DB::transaction(fn () => self::work($read, $into, $kind, true));
    }

    private static function work(array $read, string $into, string $kind, bool $write): array
    {
        $out = ['new' => [], 'changed' => [], 'same' => 0, 'groups' => [], 'members' => 0, 'problems' => [], 'notes' => [], 'error' => null];
        ['rows' => $rows, 'groups' => $lists] = $read;
        $into = trim((string) preg_replace('/\s+/u', ' ', $into));
        if ($rows === [] && $lists === []) {
            return ['error' => 'Δεν βρέθηκε καμία επαφή.'] + $out;
        }
        if (count($rows) > self::MAX) {
            return ['error' => 'Έως '.self::MAX.' επαφές κάθε φορά.'] + $out;
        }
        if ($into !== '' && (mb_strlen($into) > Directory::MAX_LENGTH || str_contains($into, '|'))) {
            return ['error' => 'Το όνομα της ομάδας: έως '.Directory::MAX_LENGTH.' χαρακτήρες, χωρίς «|».'] + $out;
        }

        $list = Contact::orderBy('id')->when($write, fn ($q) => $q->lockForUpdate())->get();
        $byAddress = $byCode = $byName = [];
        $note = function (Contact $c) use (&$byAddress, &$byCode, &$byName): void {
            foreach ($c->addresses as $a) {
                $byAddress[$a] = $c;
            }
            if ($c->code !== null) {
                $byCode[TagList::fold($c->code)] = $c;
            }
            $byName[SenderNames::key($c->name)] ??= $c;
        };
        $list->each($note);
        $before = $touched = $member = [];   // by contact: as stored; the contact; its groups' keys => names

        foreach ($rows as $line => $row) {
            $where = "Γραμμή $line".($row['name'] !== '' ? " ({$row['name']})" : '').': ';
            $new = Directory::tidy($row['kind'] === '' ? ['kind' => $kind] + $row : $row);
            $matches = array_filter([...array_map(fn ($a) => $byAddress[$a] ?? null, $new['addresses']), $new['code'] !== null ? $byCode[TagList::fold($new['code'])] ?? null : null]);
            $matches = array_values(array_combine(array_map(spl_object_id(...), $matches), $matches));
            if (isset($row['problem'])) {
                $out['problems'][] = $where.$row['problem'];
                continue;
            }
            if (count($matches) > 1) {
                $out['problems'][] = $where."τα στοιχεία της ανήκουν σε δύο επαφές, «{$matches[0]->name}» και «{$matches[1]->name}».";
                continue;
            }
            $contact = $matches[0] ?? null;
            if ($contact !== null) {
                $new = ['kind' => $row['kind'] === '' ? $contact->kind : $row['kind'], 'code' => $contact->code ?? $new['code'], 'user_id' => $contact->user_id]
                    + Directory::tidy(['name' => $contact->name, 'addresses' => [...$contact->addresses, ...$new['addresses']], 'aliases' => [...$contact->aliases, $new['name'], ...$new['aliases']]]);
            } elseif ($new['name'] === '' && $new['addresses'] !== []) {
                $new['name'] = $new['addresses'][0];   // an address book collects addresses without a name
            }
            // the others are looked up by address and code above: only what is wrong with the line itself is left
            if ($errors = Directory::errors($new, [])) {
                $out['problems'][] = $where.implode(' ', $errors);
                continue;
            }
            $long = array_filter($row['groups'], fn ($g) => mb_strlen($g) > Directory::MAX_LENGTH);
            if ($long !== []) {
                $out['problems'][] = $where.'πολύ μεγάλο όνομα ομάδας.';
                continue;
            }
            if ($contact === null) {
                if (isset($byName[SenderNames::key($new['name'])])) {
                    $out['notes'][] = $where.'υπάρχει και άλλη επαφή με αυτό το όνομα, με άλλη διεύθυνση.';
                }
                $contact = new Contact();
            }
            $id = spl_object_id($contact);
            $before[$id] ??= $contact->exists ? self::values($contact) : null;
            $touched[$id] = $contact->fill($new);
            $note($contact);
            foreach ([...$row['groups'], ...($into !== '' ? [$into] : [])] as $g) {
                $member[$id][SenderNames::key($g)] = $g;
            }
        }
        foreach ($lists as $name => $addresses) {
            $missing = 0;
            foreach ($addresses as $a) {
                if (($contact = $byAddress[$a] ?? null) === null) {
                    $missing++;
                    continue;
                }
                $id = spl_object_id($contact);
                $before[$id] ??= $contact->exists ? self::values($contact) : null;
                $touched[$id] = $contact;
                $member[$id][SenderNames::key($name)] = (string) $name;
            }
            if ($missing > 0) {
                $out['notes'][] = "Ομάδα «{$name}»: $missing ".($missing === 1 ? 'μέλος δεν βρέθηκε' : 'μέλη δεν βρέθηκαν').' στις επαφές.';
            }
        }

        $groups = ContactGroup::with('contacts:id')->get()->keyBy(fn (ContactGroup $g) => SenderNames::key($g->name));
        foreach ($lists as $name => $addresses) {   // also a list without members, or none of them known
            if (! $groups->has($key = SenderNames::key((string) $name))) {
                $out['groups'][] = (string) $name;
                $groups->put($key, $write ? Directory::saveGroup(null, (string) $name, []) : new ContactGroup(['name' => $name]));
            }
        }
        foreach ($touched as $id => $contact) {
            $was = $before[$id];
            $join = array_filter($member[$id] ?? [], fn ($name, $key) => $was === null || ! ($groups->get($key)?->contacts->contains('id', $contact->id) ?? false), ARRAY_FILTER_USE_BOTH);
            foreach ($join as $key => $name) {
                if (! $groups->has($key)) {
                    $out['groups'][] = $name;
                    $groups->put($key, $write ? Directory::saveGroup(null, $name, []) : new ContactGroup(['name' => $name]));
                }
            }
            $out['members'] += count($join);
            if ($was !== null && $was === self::values($contact) && $join === []) {
                $out['same']++;
                continue;
            }
            $out[$was === null ? 'new' : 'changed'][] = $contact->name;
            if ($write) {
                $stored = $was === null ? null : Contact::findOrFail($contact->id);
                $ids = array_map(fn ($key) => $groups->get($key)->id, array_keys($join));
                Directory::save($stored, self::values($contact), [...($stored?->groups()->pluck('contact_groups.id')->all() ?? []), ...$ids]);
            }
        }

        return $out;
    }

    private static function values(Contact $c): array
    {
        return ['name' => $c->name, 'kind' => $c->kind, 'code' => $c->code, 'addresses' => $c->addresses, 'aliases' => $c->aliases, 'user_id' => $c->user_id];
    }

    /** Every contact as read() takes it: UTF-8 with BOM and «;» (Excel in Greek opens it as it is) */
    public static function csv(): string
    {
        $out = fopen('php://temp', 'w+');
        fwrite($out, "\u{FEFF}");
        fputcsv($out, self::COLUMNS, ';', '"', '');
        foreach (Contact::with('groups')->orderBy('name')->orderBy('id')->get() as $c) {
            fputcsv($out, array_map(AuditHistory::csvText(...), [$c->name, implode(' | ', $c->addresses), implode(' | ', $c->aliases), Contact::KINDS[$c->kind] ?? '',
                (string) $c->code, $c->groups->pluck('name')->implode(' | ')]), ';', '"', '');
        }
        rewind($out);

        return (string) stream_get_contents($out);
    }

    /** For Thunderbird (Εργαλεία → Εισαγωγή → Βιβλία διευθύνσεων, LDIF): the contacts, then the groups as mailing lists */
    public static function ldif(): string
    {
        $line = fn (string $key, string $value) => $key.(preg_match('/^[\x21-\x39\x3b\x3d-\x7e][\x20-\x7e]*$/', $value) && ! str_ends_with($value, ' ') ? ': '.$value : ':: '.base64_encode($value))."\n";
        $dn = fn (Contact $c) => 'cn='.str_replace([',', '='], ' ', $c->name).',mail='.$c->address();
        $out = '';
        foreach (Contact::orderBy('name')->orderBy('id')->get() as $c) {
            $out .= $line('dn', $dn($c));
            foreach (['top', 'person', 'organizationalPerson', 'inetOrgPerson', 'mozillaAbPersonAlpha'] as $class) {
                $out .= $line('objectclass', $class);
            }
            $out .= $line('cn', $c->name).$line('mail', $c->address());
            $out .= isset($c->addresses[1]) ? $line('mozillaSecondEmail', $c->addresses[1]) : '';
            $out .= isset($c->aliases[0]) ? $line('mozillaNickname', $c->aliases[0]) : '';
            $out .= "\n";
        }
        foreach (ContactGroup::with('contacts')->orderBy('name')->get() as $g) {
            $out .= $line('dn', 'cn='.str_replace([',', '='], ' ', $g->name)).$line('objectclass', 'top').$line('objectclass', 'groupOfNames').$line('cn', $g->name);
            foreach ($g->contacts as $c) {
                $out .= $line('member', $dn($c));
            }
            $out .= "\n";
        }

        return $out;
    }
}

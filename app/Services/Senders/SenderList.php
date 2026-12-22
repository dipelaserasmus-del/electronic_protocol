<?php

namespace App\Services\Senders;

use App\Livewire\AuditHistory;
use App\Models\KnownSender;
use App\Services\Audit\AuditLog;
use Illuminate\Support\Facades\DB;

/**
 * FR03: the list of senders as the administrator edits it: what is wrong with a sender as typed, saving and deleting (in the
 * action history), many at once from a spreadsheet's cells or a CSV, and the CSV back.
 *
 * Many at once: a line per sender with three columns (name, addresses, other names) separated by tabs (cells copied from
 * Excel) or «;»; several addresses or other names in a cell by «|» (addresses also by «,» or a space). A sender already in
 * the list gets what is new; nothing is taken out. All lines or none.
 */
final class SenderList
{
    public const MAX = 1000;

    public const MAX_LENGTH = 191;

    public const COLUMNS = ['Ονομασία', 'E-mail', 'Άλλες ονομασίες'];

    /**
     * @param list<string> $addresses
     * @param list<string> $aliases
     * @return array{name: string, addresses: list<string>, aliases: list<string>}
     */
    public static function tidy(string $name, array $addresses, array $aliases): array
    {
        $name = SenderNames::tidyName($name);
        $addresses = array_values(array_unique(array_filter(array_map(fn ($a) => mb_strtolower(trim((string) $a, " \t\r\n<>")), $addresses), fn ($a) => $a !== '')));
        $kept = [];
        foreach ($aliases as $a) {
            $a = SenderNames::nameOf((string) $a);   // pasted from an e-mail with its address: the name alone
            $key = SenderNames::key($a);
            if ($a !== '' && $key !== SenderNames::key($name)) {
                $kept[$key] ??= $a;
            }
        }

        return ['name' => $name, 'addresses' => $addresses, 'aliases' => array_values($kept)];
    }

    /**
     * What is wrong with a sender (as tidy() gives it) next to the other senders, by field; empty: it can be saved.
     *
     * @param iterable<KnownSender> $others
     * @return array<string, string>
     */
    public static function errors(array $known, iterable $others): array
    {
        $errors = [];
        if ($known['name'] === '') {
            $errors['name'] = 'Γράψτε την ονομασία του αποστολέα.';
        } elseif (mb_strlen($known['name']) > self::MAX_LENGTH) {
            $errors['name'] = 'Έως '.self::MAX_LENGTH.' χαρακτήρες.';
        }
        foreach ($known['addresses'] as $a) {
            if (mb_strlen($a) > self::MAX_LENGTH || ! filter_var($a, FILTER_VALIDATE_EMAIL)) {
                $errors['addresses'] = "Δεν είναι διεύθυνση e-mail: «{$a}».";
            }
        }
        foreach ($known['aliases'] as $a) {
            if (mb_strlen($a) > self::MAX_LENGTH) {
                $errors['aliases'] = 'Κάθε ονομασία έως '.self::MAX_LENGTH.' χαρακτήρες.';
            }
        }
        if ($known['addresses'] === [] && $known['aliases'] === [] && ! isset($errors['name'])) {
            $errors['addresses'] = 'Γράψτε τουλάχιστον μία διεύθυνση e-mail ή μία άλλη ονομασία.';
        }
        $key = SenderNames::key($known['name']);
        $aliases = array_map(SenderNames::key(...), $known['aliases']);
        foreach ($others as $o) {
            if ($key !== '' && SenderNames::key($o->name) === $key) {
                $errors['name'] = 'Υπάρχει ήδη στη λίστα.';
            }
            if ($same = array_intersect($known['addresses'], $o->addresses)) {
                $errors['addresses'] = 'Η διεύθυνση «'.reset($same)."» είναι ήδη στον αποστολέα «{$o->name}».";
            }
            if (in_array(SenderNames::key($o->name), $aliases, true)) {
                $errors['aliases'] = "«{$o->name}» είναι η ονομασία άλλου αποστολέα της λίστας.";
            }
        }

        return $errors;
    }

    /** @param array{name: string, addresses: list<string>, aliases: list<string>} $values checked with errors() */
    public static function save(?KnownSender $known, array $values): KnownSender
    {
        $before = $known !== null ? self::snapshot($known) : [];
        $known ??= new KnownSender();
        $new = ! $known->exists;
        $known->fill($values)->save();
        $changes = [];
        foreach (self::snapshot($known) as $field => $value) {
            if (($before[$field] ?? null) !== $value) {
                $changes[$field] = [$before[$field] ?? null, $value];
            }
        }
        if ($changes !== []) {
            AuditLog::record($new ? 'created' : 'updated', 'known_sender', $known->id, null, $changes, ['name' => $known->name]);
        }

        return $known;
    }

    public static function delete(KnownSender $known): void
    {
        $was = array_map(fn ($v) => [$v, null], self::snapshot($known));
        $known->delete();
        AuditLog::record('deleted', 'known_sender', $known->id, null, $was, ['name' => $known->name]);
    }

    /** @return array{name: string, addresses: string, aliases: string} */
    private static function snapshot(KnownSender $s): array
    {
        return ['name' => $s->name, 'addresses' => implode(', ', $s->addresses), 'aliases' => implode(' | ', $s->aliases)];
    }

    /**
     * Many at once (see the class). Nothing is saved when a line is wrong.
     *
     * @return array{added: int, changed: int, same: int, errors: list<string>}
     */
    public static function import(string $text): array
    {
        $out = ['added' => 0, 'changed' => 0, 'same' => 0, 'errors' => []];
        $rows = self::rows($text);
        if ($rows === []) {
            return ['errors' => ['Δεν υπάρχει καμία γραμμή.']] + $out;
        }
        if (count($rows) > self::MAX) {
            return ['errors' => ['Έως '.self::MAX.' αποστολείς κάθε φορά.']] + $out;
        }

        return DB::transaction(function () use ($rows, $out) {
            $list = KnownSender::orderBy('id')->lockForUpdate()->get();
            $plan = [];
            foreach ($rows as $line => $row) {
                $new = self::tidy($row[0], preg_split('/[|,\s]+/u', $row[1] ?? '') ?: [], explode('|', $row[2] ?? ''));
                $known = $list->first(fn (KnownSender $s) => SenderNames::key($s->name) === SenderNames::key($new['name']));
                if ($known !== null) {
                    $new = self::tidy($known->name, [...$known->addresses, ...$new['addresses']], [...$known->aliases, ...$new['aliases']]);
                }
                $errors = self::errors($new, $list->reject(fn (KnownSender $s) => $s === $known));
                foreach ($errors as $error) {
                    $out['errors'][] = "Γραμμή $line: $error";
                }
                if ($errors === []) {
                    if ($known === null) {
                        $list->push($known = new KnownSender());
                    }
                    // the lines after this one are checked against it as it will be
                    $plan[spl_object_id($known)] = [$known, $new, $plan[spl_object_id($known)][2] ?? ($known->exists ? clone $known : null)];
                    $known->fill($new);
                }
            }
            if ($out['errors'] !== []) {
                return $out;
            }
            foreach ($plan as [, $new, $stored]) {
                if ($stored !== null && self::snapshot($stored) === ['name' => $new['name'], 'addresses' => implode(', ', $new['addresses']), 'aliases' => implode(' | ', $new['aliases'])]) {
                    $out['same']++;
                    continue;
                }
                self::save($stored, $new);
                $out[$stored === null ? 'added' : 'changed']++;
            }

            return $out;
        });
    }

    /** @return array<int, list<string>> the lines with something in them, by their number in the text (the titles left out) */
    private static function rows(string $text): array
    {
        $text = preg_replace('/^\x{FEFF}/u', '', $text) ?? '';
        $first = strtok($text, "\n") ?: '';
        $separator = str_contains($first, "\t") || ! str_contains($text, ';') ? "\t" : ';';
        $in = fopen('php://temp', 'r+');
        fwrite($in, $text);
        rewind($in);
        $rows = [];
        for ($n = 1; ($row = fgetcsv($in, null, $separator, '"', '')) !== false; $n++) {
            $row = array_map(fn ($c) => trim((string) preg_replace("/^'(?=[=+\-@])/", '', trim((string) $c))), $row);   // csvText()'s mark
            if (implode('', $row) === '' || ($n === 1 && SenderNames::key($row[0]) === SenderNames::key(self::COLUMNS[0]))) {
                continue;
            }
            $rows[$n] = array_values($row);
        }
        fclose($in);

        return $rows;
    }

    /** The whole list as import() reads it: UTF-8 with BOM and «;» (Excel in Greek opens it as it is) */
    public static function csv(): string
    {
        $out = fopen('php://temp', 'w+');
        fwrite($out, "\u{FEFF}");
        fputcsv($out, self::COLUMNS, ';', '"', '');
        foreach (KnownSender::orderBy('name')->get() as $s) {
            fputcsv($out, array_map(AuditHistory::csvText(...), [$s->name, implode(' | ', $s->addresses), implode(' | ', $s->aliases)]), ';', '"', '');
        }
        rewind($out);

        return (string) stream_get_contents($out);
    }
}

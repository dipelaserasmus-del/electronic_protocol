<?php

namespace App\Services\Folders\Suggestions;

use App\Models\FolderSuggestRule;
use App\Models\Keepvalue;
use App\Support\EmailFile;
use App\Support\FolderCode;
use App\Support\TagList;

/**
 * FS04: the administrator's rules (if this, then that). A rule has conditions on the subject, the sender's address, the
 * sender's name or a file name: «περιέχει», «αρχίζει από», «είναι ακριβώς» (case, accents and extra spaces never count)
 * or a regular expression (checked when saved; run with PCRE limits, so a pattern that would run for long only fails to
 * match). All or any of them → the rule's folder. Active rules are tried in their order before learning; the first that
 * matches and whose folder is still in the list suggests it.
 *
 * Not to be confused with App\Support\FolderRules (R1d: a folder's automatic assignments).
 */
final class SuggestRules
{
    public const FIELDS = ['subject' => 'Θέμα', 'address' => 'Διεύθυνση αποστολέα', 'name' => 'Όνομα αποστολέα', 'file' => 'Όνομα αρχείου'];

    public const OPS = ['contains' => 'περιέχει', 'starts' => 'αρχίζει από', 'equals' => 'είναι ακριβώς', 'regex' => 'κανονική έκφραση'];

    public const MAX_CONDITIONS = 10;

    public const MAX_VALUE = 200;

    /** PCRE limits while a rule's regular expression runs (PHP's defaults are 1,000,000 / 100,000) */
    private const BACKTRACK_LIMIT = 10000;

    private const RECURSION_LIMIT = 1000;

    /**
     * The active rules that match these texts (self::texts), in their order (lazily: the caller takes the first whose
     * folder is still in the list).
     *
     * @param array{subject: string, address: string, name: list<string>, file: list<string>} $texts
     * @return \Generator<int, FolderSuggestRule>
     */
    public static function matching(array $texts): \Generator
    {
        foreach (self::active() as $rule) {
            if (self::matches((array) $rule->conditions, $rule->match, $texts)) {
                yield $rule;
            }
        }
    }

    /**
     * Does a rule (its conditions and match) fit these texts (self::texts)?
     *
     * @param list<array{field: string, op: string, value: string}> $conditions
     * @param array{subject: string, address: string, name: list<string>, file: list<string>} $texts
     */
    public static function matches(array $conditions, string $match, array $texts): bool
    {
        if ($conditions === []) {
            return false;
        }
        foreach ($conditions as $c) {
            $values = $texts[$c['field'] ?? ''] ?? null;
            $hit = false;
            foreach (is_array($values) ? $values : [(string) $values] as $text) {
                if (self::test((string) ($c['op'] ?? ''), (string) ($c['value'] ?? ''), $text)) {
                    $hit = true;
                    break;
                }
            }
            if ($match === 'any' && $hit) {
                return true;
            }
            if ($match !== 'any' && ! $hit) {
                return false;
            }
        }

        return $match !== 'any';
    }

    /**
     * What the conditions look at: the subject, the sender's address and name (Αρχή έκδοσης is «Name <x@y>» for an
     * e-mail), the files' names (not the saved e-mail file itself).
     *
     * @param list<string> $fileNames
     * @return array{subject: string, address: string, name: list<string>, file: list<string>}
     */
    public static function texts(?string $subject, ?string $sender, array $fileNames = []): array
    {
        $sender = (string) $sender;

        return [
            'subject' => (string) $subject,
            'address' => (string) (Features::address($sender) ?? ''),
            // FR03: a rule written for the name a sender's e-mails carry still matches, now that the form has the designated one
            'name' => app(\App\Services\Senders\SenderNames::class)->namesOf($sender),
            'file' => array_values(array_filter(array_map('strval', $fileNames), fn (string $n) => ! EmailFile::is($n))),
        ];
    }

    /**
     * What is wrong with a rule as typed, by field: name, folder, match, conditions.<n>.value … (empty: it can be saved).
     *
     * @param array{name?: string, folder?: string, match?: string, conditions?: array} $rule
     * @return array<string, string>
     */
    public static function errors(array $rule): array
    {
        $errors = [];
        $name = trim((string) ($rule['name'] ?? ''));
        if ($name === '') {
            $errors['name'] = 'Δώστε ένα όνομα στον κανόνα.';
        } elseif (mb_strlen($name) > 100) {
            $errors['name'] = 'Έως 100 χαρακτήρες.';
        }
        if (self::folder((string) ($rule['folder'] ?? '')) === null) {
            $errors['folder'] = trim((string) ($rule['folder'] ?? '')) === '' ? 'Επιλέξτε τον φάκελο που προτείνει.' : 'Δεν υπάρχει τέτοιος φάκελος.';
        }
        if (! in_array($rule['match'] ?? '', ['all', 'any'], true)) {
            $errors['match'] = 'Όλες ή μία από τις συνθήκες.';
        }
        $conditions = array_values((array) ($rule['conditions'] ?? []));
        if ($conditions === []) {
            $errors['conditions'] = 'Προσθέστε τουλάχιστον μία συνθήκη.';
        } elseif (count($conditions) > self::MAX_CONDITIONS) {
            $errors['conditions'] = 'Έως '.self::MAX_CONDITIONS.' συνθήκες.';
        }
        foreach ($conditions as $n => $c) {
            if (! isset(self::FIELDS[$c['field'] ?? '']) || ! isset(self::OPS[$c['op'] ?? ''])) {
                $errors["conditions.$n.value"] = 'Επιλέξτε πεδίο και έλεγχο.';
                continue;
            }
            $value = (string) ($c['value'] ?? '');
            if (trim($value) === '') {
                $errors["conditions.$n.value"] = 'Συμπληρώστε τι να ελέγχει.';
            } elseif (mb_strlen($value) > self::MAX_VALUE) {
                $errors["conditions.$n.value"] = 'Έως '.self::MAX_VALUE.' χαρακτήρες.';
            } elseif ($c['op'] === 'regex' && ($problem = self::regexProblem($value)) !== null) {
                $errors["conditions.$n.value"] = $problem;
            }
        }

        return $errors;
    }

    /** The folder's code as it is in the list for what was typed or chosen («φ12» → «Φ.12»), or null */
    public static function folder(string $typed): ?string
    {
        $typed = trim($typed);
        if ($typed === '') {
            return null;
        }
        foreach (Keepvalue::pluck('fakelos') as $code) {
            if (FolderCode::key((string) $code) === FolderCode::key($typed)) {
                return (string) $code;
            }
        }

        return null;
    }

    /** «Θέμα περιέχει «άδεια»» */
    public static function describe(array $c): string
    {
        return (self::FIELDS[$c['field'] ?? ''] ?? '?').' '.(self::OPS[$c['op'] ?? ''] ?? '?').' «'.($c['value'] ?? '').'»';
    }

    /** @return list<array{field: string, op: string, value: string}> only the condition's own keys, trimmed (not a regex) */
    public static function clean(array $conditions): array
    {
        return array_values(array_map(fn ($c) => ['field' => (string) ($c['field'] ?? ''), 'op' => (string) ($c['op'] ?? ''),
            'value' => ($c['op'] ?? '') === 'regex' ? (string) ($c['value'] ?? '') : trim((string) ($c['value'] ?? ''))], $conditions));
    }

    /** @return \Illuminate\Support\Collection<int, FolderSuggestRule> the active rules in order, once per request */
    private static function active(): \Illuminate\Support\Collection
    {
        return once(fn () => FolderSuggestRule::where('active', true)->orderBy('position')->orderBy('id')->get());
    }

    private static function test(string $op, string $value, string $text): bool
    {
        if ($op === 'regex') {
            return self::regex($value, $text) === 1;
        }
        $v = self::norm($value);
        $t = self::norm($text);
        if ($v === '') {
            return false;
        }

        return match ($op) {
            'contains' => str_contains($t, $v),
            'starts' => str_starts_with($t, $v),
            'equals' => $t === $v,
            default => false,
        };
    }

    /** Case, accents, final ς and repeated spaces do not count */
    private static function norm(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', TagList::fold($text)));
    }

    /** The administrator's pattern, without delimiters: case does not count, Unicode */
    private static function pattern(string $value): string
    {
        return '~'.str_replace('~', '\~', $value).'~iu';
    }

    /** 1 match, 0 none, false a pattern that does not compile or ran past the limits */
    private static function regex(string $value, string $text): int|false
    {
        $backtrack = ini_get('pcre.backtrack_limit');
        $recursion = ini_get('pcre.recursion_limit');
        ini_set('pcre.backtrack_limit', (string) self::BACKTRACK_LIMIT);
        ini_set('pcre.recursion_limit', (string) self::RECURSION_LIMIT);
        try {
            return @preg_match(self::pattern($value), $text);
        } finally {
            ini_set('pcre.backtrack_limit', (string) $backtrack);
            ini_set('pcre.recursion_limit', (string) $recursion);
        }
    }

    /** Why a regular expression cannot be used, or null */
    private static function regexProblem(string $value): ?string
    {
        error_clear_last();
        if (@preg_match(self::pattern($value), '') === false) {
            // «preg_match(): Compilation failed: missing closing parenthesis at offset 3»: PCRE's own words, in English
            $why = preg_replace('/^preg_match\(\):\s*(Compilation failed:\s*)?/', '', (string) (error_get_last()['message'] ?? ''));

            return 'Η κανονική έκφραση δεν είναι σωστή'.($why !== '' ? " ($why)" : '').': ελέγξτε τις παρενθέσεις και τα σύμβολα.';
        }
        // a pattern that runs past the limits on a long text of the same letter (catastrophic backtracking, «(a+)+$»)
        foreach (['a', 'α', '1', ' '] as $ch) {
            if (self::regex($value, str_repeat($ch, 200).'!') === false) {
                return 'Η κανονική έκφραση είναι πολύ αργή (π.χ. φωλιασμένα + ή *): απλοποιήστε την.';
            }
        }

        return null;
    }
}

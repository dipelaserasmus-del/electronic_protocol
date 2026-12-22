<?php

namespace App\Services\Search;

use App\Support\DateInput;
use App\Support\TagList;
use Carbon\CarbonImmutable;

/**
 * R3b: a Gmail-style search text → SearchCriteria, and back (format()).
 *
 *   αίτηση μετάθεσης από:δήμος φάκελος:Φ.1 έτος:2026 θέμα:"άδεια μητρότητας"
 *
 * Words without an operator must all be found somewhere (any text field, the folder, an attachment, or the number).
 * "Quoted text" is one word. Operator names ignore case and accents (φακελος: = Φάκελος:) and have short and English
 * forms (φακ:, folder:). An unknown operator is an ordinary word ("ώρα:10" is searched as text). A known operator
 * with a value it cannot use (έτος:abc) is reported in $ignored and left out.
 */
final class QueryParser
{
    /** operator (folded) => what it sets; the first name of each is the one format() writes */
    private const OPERATORS = [
        'αρ' => 'number', 'αριθμοσ' => 'number', 'num' => 'number',
        'ετοσ' => 'year', 'year' => 'year',
        'ημ' => 'date:protocoldate', 'ημερομηνια' => 'date:protocoldate', 'date' => 'date:protocoldate',
        'ποτε' => 'date:protocoldate', 'when' => 'date:protocoldate',   // R3i
        'ημεισ' => 'date:in_date', 'ημεξ' => 'date:out_date',
        'εωσ' => 'date:diekp_eos', 'προθεσμια' => 'date:diekp_eos', 'due' => 'date:diekp_eos',   // R2zb
        'φακελοσ' => 'folder', 'φακ' => 'folder', 'folder' => 'folder',
        'θεμα' => 'text:thema', 'subject' => 'text:thema',
        'απο' => 'text:in_arxi_ekdosis', 'from' => 'text:in_arxi_ekdosis',
        'προσ' => 'text:out_to', 'to' => 'text:out_to',
        'εισ' => 'text:in_num', 'εισερχομενο' => 'text:in_num',
        'τοποσ' => 'text:in_topos_ekdosis',
        'παραληπτησ' => 'text:in_paraliptis',
        'περιληψη' => 'text:in_perilipsi',
        'περιληψηεξ' => 'text:out_perilipsi',
        'σχετ' => 'text:sxetiko', 'σχετικοι' => 'text:sxetiko', 'σχετικο' => 'text:sxetiko',
        'λεξη' => 'text:keywords', 'λεξεισ' => 'text:keywords',
        'παρατηρησεισ' => 'text:paratiriseis', 'σημ' => 'text:paratiriseis',
        'συνημμενο' => 'text:name', 'αρχειο' => 'text:name', 'file' => 'text:name',
        'αδα' => 'text:ada', 'ada' => 'text:ada',
        'αναθεση' => 'assignee', 'assignee' => 'assignee',
        'χρηστησ' => 'registrar', 'καταχωρισε' => 'registrar', 'καταχωρησε' => 'registrar', 'user' => 'registrar',   // R3i
        'κενο' => 'empty', 'empty' => 'empty',
        'ειναι' => 'is', 'is' => 'is',
    ];

    /** Names written by format() (and shown in the help), per target */
    public const NAMES = [
        'number' => 'αρ', 'year' => 'έτος', 'date:protocoldate' => 'ημ', 'date:in_date' => 'ημεισ', 'date:out_date' => 'ημεξ', 'date:diekp_eos' => 'έως', 'folder' => 'φάκελος', 'text:thema' => 'θέμα',
        'text:in_arxi_ekdosis' => 'από', 'text:out_to' => 'προς', 'text:in_num' => 'εισ', 'text:in_topos_ekdosis' => 'τόπος',
        'text:in_paraliptis' => 'παραλήπτης', 'text:in_perilipsi' => 'περίληψη', 'text:out_perilipsi' => 'περίληψηεξ',
        'text:sxetiko' => 'σχετ', 'text:keywords' => 'λέξη', 'text:paratiriseis' => 'παρατηρήσεις', 'text:name' => 'συνημμένο',
        'text:ada' => 'αδα', 'assignee' => 'ανάθεση', 'empty' => 'κενό', 'is' => 'είναι',
        'registrar' => 'χρήστης',
    ];

    /**
     * R3i: relative dates (folded value => the word format() writes); "N μέρες" is matched apart (RELATIVE_DAYS).
     * εβδομάδα = Monday to today, μήνας = the 1st to today, φέτος / πέρσι = the whole year.
     */
    private const RELATIVE = [
        'σημερα' => 'σήμερα', 'today' => 'σήμερα',
        'χθεσ' => 'χθες', 'yesterday' => 'χθες',
        'εβδομαδα' => 'εβδομάδα', 'week' => 'εβδομάδα',
        'μηνασ' => 'μήνας', 'month' => 'μήνας',
        'φετοσ' => 'φέτος', 'thisyear' => 'φέτος',
        'περσι' => 'πέρσι', 'lastyear' => 'πέρσι',
    ];

    /** 7μέρες, 7ημέρες, τελευταίες7, 7days, last7 (folded): the last N days, today included */
    private const RELATIVE_DAYS = '/^(?:(\d{1,4})(?:μερεσ|ημερεσ|μερα|ημερα|days|day|d)|(?:τελευταιεσ|last)(\d{1,4}))$/u';

    /** Values meaning "none" (φάκελος:κανένας, ανάθεση:κανένας) and "every year" (έτος:όλα), folded */
    private const NONE = ['κανενασ', 'κανενα', 'χωρισ', 'none', '-'];
    private const ALL = ['ολα', 'all', '*'];
    private const PENDING = ['εκκρεμεσ', 'εκκρεμη', 'εκκρεμοτητα', 'pending'];

    /** field names accepted by κενό: (folded) */
    private const EMPTY_NAMES = ['φακελοσ' => 'fakelos', 'αναθεση' => 'diekperaiosi'];

    /** @var list<string> what was left out, as typed, with the reason */
    public array $ignored = [];

    /** the text set the year (έτος:…, also έτος:όλα, or αρ:N/YYYY) */
    public bool $yearGiven = false;

    /**
     * Z17c (second security review): at most MAX_TEXT characters and MAX_WORDS search words: each word adds about 16
     * conditions and a search in the attachments, so a «search» of thousands of words (a link anyone could send) kept
     * PHP and MySQL busy; five at once stopped the application for everybody. What is over is listed as not used.
     */
    public const MAX_TEXT = 500;

    public const MAX_WORDS = 12;

    public function parse(string $text, ?CarbonImmutable $today = null): SearchCriteria
    {
        $this->ignored = [];
        $this->yearGiven = false;
        $c = new SearchCriteria();
        if (mb_strlen($text) > self::MAX_TEXT) {
            $text = mb_substr($text, 0, self::MAX_TEXT);
            $this->ignored[] = 'ό,τι μετά τους '.self::MAX_TEXT.' χαρακτήρες';
        }
        foreach (self::tokens($text) as [$op, $value, $raw]) {
            $target = $op === null ? null : (self::OPERATORS[TagList::fold($op)] ?? null);
            if ($target === null && count($c->words) >= self::MAX_WORDS) {
                $over = ($over ?? 0) + 1;
                continue;
            }
            if ($target === null) {
                $c->words[] = $raw;
                continue;
            }
            if ($value === '') {
                $this->ignored[] = "«{$raw}»: χωρίς τιμή";
                continue;
            }
            if (! $this->apply($c, $target, $value, $today)) {
                $this->ignored[] = "«{$raw}»: " . $this->hint($target);
            }
        }
        $c->words = array_values(array_filter($c->words, fn ($w) => $w !== ''));
        if (isset($over)) {
            $this->ignored[] = "{$over} ακόμη λέξεις (έως ".self::MAX_WORDS.')';
        }
        return $c;
    }

    /**
     * X05 (owner, 2026-12-22): parse() for the search box of the top bar: a number without a year is the current year's
     * («125», αρ:125, σχετ:125), unless the text gives a year (έτος:2025, έτος:όλα) or a protocol date.
     */
    public function parseBox(string $text): SearchCriteria
    {
        $c = $this->parse($text);
        if (! $this->yearGiven && ! isset($c->dates['protocoldate'])) {
            $c->numberYear = \App\Support\ProtocolNumber::currentYear();
            if ($c->number !== null) {
                $c->year = $c->numberYear;   // αρ: is the protocol's own number: nothing of another year can match
            }
        }

        return $c;
    }

    private function apply(SearchCriteria $c, string $target, string $value, ?CarbonImmutable $today): bool
    {
        $folded = TagList::fold($value);
        if (str_starts_with($target, 'text:')) {
            $field = substr($target, 5);
            if (isset($c->text[$field])) {
                return false;   // one value per field (the first one counts)
            }
            $c->text[$field] = $value;
            return true;
        }
        switch ($target) {
            case 'number':
                if (preg_match('~^(\d{1,9})/(\d{4})$~', $value, $m)) {
                    [$c->number, $c->numberTo, $c->year] = [(int) $m[1], null, (int) $m[2]];
                    $this->yearGiven = true;
                    return true;
                }
                $n = SearchCriteria::parseNumber($value);
                if ($n) {
                    [$c->number, $c->numberTo] = $n;
                }
                return (bool) $n;
            case 'year':
                if (in_array($folded, self::ALL, true)) {
                    $c->year = null;
                    return $this->yearGiven = true;
                }
                if (preg_match('/^\d{4}$/', $value)) {
                    $c->year = (int) $value;
                    return $this->yearGiven = true;
                }
                return false;
            case 'date:protocoldate':
            case 'date:in_date':
            case 'date:out_date':
            case 'date:diekp_eos':
                $field = substr($target, 5);
                if ($relative = $field === 'diekp_eos' ? self::relativeAhead($value, $today) : self::relative($value, $today)) {
                    [$c->relative[$field], $c->dates[$field]] = $relative;
                    return true;
                }
                $range = self::dateRange($value, $today);
                if ($range) {
                    $c->dates[$field] = $range;
                    unset($c->relative[$field]);
                }
                return (bool) $range;
            case 'registrar':
                $c->registrarName = $value;
                return true;
            case 'folder':
                $c->folder = in_array($folded, self::NONE, true) ? SearchCriteria::NO_FOLDER : $value;
                return true;
            case 'assignee':
                if (in_array($folded, self::NONE, true)) {
                    $c->empty[] = 'diekperaiosi';
                } else {
                    $c->assigneeName = $value;
                }
                return true;
            case 'empty':
                $field = self::EMPTY_NAMES[$folded] ?? self::textField($folded);
                if ($field === null) {
                    return false;
                }
                $c->empty[] = $field;
                return true;
            case 'is':
                if (in_array($folded, self::PENDING, true)) {
                    $c->pending = true;
                    return true;
                }
                return false;
        }
        return false;
    }

    private function hint(string $target): string
    {
        return match ($target) {
            'number' => 'αριθμός, από-έως ή αριθμός/έτος (π.χ. αρ:125, αρ:120-130, αρ:125/2026)',
            'year' => 'τετραψήφιο έτος ή «όλα»',
            'date:protocoldate', 'date:in_date', 'date:out_date' => 'ημερομηνία, διάστημα ή σήμερα, χθες, εβδομάδα, 7μέρες, μήνας, φέτος, πέρσι (π.χ. ημ:9/1/2026, ημ:1/1/2026..31/3/2026, πότε:χθες)',
            'date:diekp_eos' => 'ημερομηνία, διάστημα ή σήμερα, αύριο, εβδομάδα, 7μέρες, μήνας (π.χ. έως:9/1/2026, έως:..31/1/2026, έως:εβδομάδα)',
            'empty' => 'όνομα πεδίου (π.χ. κενό:φάκελος, κενό:θέμα)',
            'is' => 'μόνο είναι:εκκρεμές',
            default => str_starts_with($target, 'text:') ? 'μία τιμή ανά πεδίο (βάλτε τη φράση σε εισαγωγικά)' : 'μη έγκυρη τιμή',
        };
    }

    /** a text field by its operator name (κενό:θέμα) */
    private static function textField(string $folded): ?string
    {
        $t = self::OPERATORS[$folded] ?? null;
        return $t !== null && str_starts_with($t, 'text:') ? substr($t, 5) : null;
    }

    /**
     * R3i: a relative date → [the word format() writes, [from, to]], or null when the value is not one.
     *
     * @return array{0: string, 1: array{0: CarbonImmutable, 1: CarbonImmutable}}|null
     */
    public static function relative(string $value, ?CarbonImmutable $today = null): ?array
    {
        $today = ($today ?? CarbonImmutable::now())->startOfDay();
        $folded = TagList::fold(trim($value));
        if (preg_match(self::RELATIVE_DAYS, $folded, $m)) {
            $n = (int) ($m[1] !== '' ? $m[1] : $m[2]);
            return $n >= 1 ? ["{$n}μέρες", [$today->subDays($n - 1), $today]] : null;
        }
        $word = self::RELATIVE[$folded] ?? null;
        $range = match ($word) {
            'σήμερα' => [$today, $today],
            'χθες' => [$today->subDay(), $today->subDay()],
            'εβδομάδα' => [$today->startOfWeek(\Carbon\CarbonInterface::MONDAY), $today],
            'μήνας' => [$today->startOfMonth(), $today],
            'φέτος' => [$today->startOfYear(), $today->endOfYear()->startOfDay()],
            'πέρσι' => [$today->subYear()->startOfYear(), $today->subYear()->endOfYear()->startOfDay()],
            default => null,
        };
        return $range ? [$word, $range] : null;
    }

    /**
     * R2zb: the same words for a deadline, which is ahead: εβδομάδα and μήνας are whole (to Sunday, to the month's end), 7μέρες
     * the next 7 days from today, and αύριο. The others as in relative().
     *
     * @return array{0: string, 1: array{0: CarbonImmutable, 1: CarbonImmutable}}|null
     */
    public static function relativeAhead(string $value, ?CarbonImmutable $today = null): ?array
    {
        $today = ($today ?? CarbonImmutable::now())->startOfDay();
        if (in_array(TagList::fold(trim($value)), ['αυριο', 'tomorrow'], true)) {
            return ['αύριο', [$today->addDay(), $today->addDay()]];
        }
        $found = self::relative($value, $today);
        if ($found === null || preg_match('/^(τελευταιεσ|last)\d/u', TagList::fold(trim($value)))) {   // «the last 7» is not ahead
            return null;
        }
        [$word, [$from]] = $found;

        return match (true) {
            $word === 'εβδομάδα' => [$word, [$from, $from->addDays(6)]],
            $word === 'μήνας' => [$word, [$from, $from->endOfMonth()->startOfDay()]],
            str_ends_with($word, 'μέρες') => [$word, [$today, $today->addDays((int) $word - 1)]],
            default => $found,
        };
    }

    /**
     * One day (also short: 9/1), a range with ".." (either side may be left empty) or " - " / "-" between two dates.
     *
     * @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable}|null
     */
    public static function dateRange(string $value, ?CarbonImmutable $today = null): ?array
    {
        if (str_contains($value, '..')) {
            [$a, $b] = array_map('trim', explode('..', $value, 2));
        } elseif (preg_match('~^(\S+/\S+)\s*-\s*(\S+/\S+)$~', $value, $m)) {
            [$a, $b] = [$m[1], $m[2]];
        } else {
            $a = $b = $value;
        }
        $parse = function (string $t) use ($today) {
            if ($t === '') {
                return false;   // open end
            }
            $v = DateInput::expand($t, $today);
            return $v ? CarbonImmutable::createFromFormat('!' . DateInput::FORMAT, $v) : null;
        };
        [$from, $to] = [$parse($a), $parse($b)];
        if ($from === null || $to === null || ($from === false && $to === false)) {
            return null;
        }
        [$from, $to] = [$from ?: null, $to ?: null];
        if ($from && $to && $from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        return [$from, $to];
    }

    /**
     * The search text split in [operator|null, value, as typed]: words, "quoted phrases", op:value, op:"quoted value".
     *
     * @return list<array{0: ?string, 1: string, 2: string}>
     */
    public static function tokens(string $text): array
    {
        preg_match_all('/([\p{L}\p{N}_]+):(?:"([^"]*)"?|(\S*))|"([^"]*)"?|(\S+)/u', $text, $all, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        $out = [];
        foreach ($all as $m) {
            if ($m[1] !== null) {
                $out[] = [$m[1], trim($m[2] ?? $m[3] ?? ''), $m[0]];
            } elseif ($m[4] !== null) {
                $out[] = [null, trim($m[4]), trim($m[4])];
            } else {
                $out[] = [null, $m[5], $m[5]];
            }
        }
        return $out;
    }

    /** SearchCriteria → search text, so parse(format($c)) gives the same criteria (shown on the advanced screen). */
    public static function format(SearchCriteria $c): string
    {
        // quoted when it has spaces, or when it would be read back as a search word ("θέμα:άδεια" typed in quotes)
        $q = static fn (string $v) => preg_match('/[\s"]|^[\p{L}\p{N}_]+:/u', $v) || $v === '' ? '"' . str_replace('"', '', $v) . '"' : $v;
        $parts = array_map($q, $c->words);
        if ($c->number !== null) {
            $parts[] = self::NAMES['number'] . ':' . $c->number . ($c->numberTo !== null ? '-' . $c->numberTo : '');
        }
        if ($c->year !== null) {
            $parts[] = self::NAMES['year'] . ':' . $c->year;
        }
        foreach (SearchCriteria::DATE_FIELDS as $field => $_) {
            if (($range = $c->dates[$field] ?? null) && ($range[0] || $range[1])) {
                if (isset($c->relative[$field])) {   // R3i: stays relative (a saved search keeps meaning "today")
                    $parts[] = self::NAMES["date:$field"] . ':' . $c->relative[$field];
                    continue;
                }
                [$from, $to] = [$range[0]?->format('d/m/Y') ?? '', $range[1]?->format('d/m/Y') ?? ''];
                $parts[] = self::NAMES["date:$field"] . ':' . ($from === $to ? $from : "$from..$to");
            }
        }
        if ($c->folder !== '') {
            $parts[] = self::NAMES['folder'] . ':' . ($c->folder === SearchCriteria::NO_FOLDER ? 'κανένας' : $q($c->folder));
        }
        foreach ($c->text as $field => $value) {
            if (trim($value) !== '' && isset(self::NAMES["text:$field"])) {
                $parts[] = self::NAMES["text:$field"] . ':' . $q(trim($value));
            }
        }
        $assignee = $c->assigneeName ?? ($c->assigneeId !== null ? \App\Models\User::find($c->assigneeId)?->name : null);
        if (($assignee ?? '') !== '') {
            $parts[] = self::NAMES['assignee'] . ':' . $q($assignee);
        }
        $registrar = $c->registrarName ?? ($c->registrarId !== null ? \App\Models\User::find($c->registrarId)?->name : null);
        if (($registrar ?? '') !== '') {
            $parts[] = self::NAMES['registrar'] . ':' . $q($registrar);
        }
        foreach (array_unique($c->empty) as $field) {
            $parts[] = match ($field) {
                'diekperaiosi' => self::NAMES['assignee'] . ':κανένας',
                'fakelos' => self::NAMES['empty'] . ':φάκελος',
                default => self::NAMES['empty'] . ':' . self::NAMES["text:$field"],
            };
        }
        if ($c->pending) {
            $parts[] = self::NAMES['is'] . ':εκκρεμές';
        }
        return implode(' ', $parts);
    }
}

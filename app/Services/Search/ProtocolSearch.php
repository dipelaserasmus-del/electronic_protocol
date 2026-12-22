<?php

namespace App\Services\Search;

use App\Models\Keepvalue;
use App\Models\Protocol;
use App\Models\User;
use App\Policies\ProtocolPolicy;
use App\Services\Senders\SenderNames;
use App\Support\FolderCode;
use App\Support\TagList;
use Illuminate\Database\Eloquent\Builder;

/**
 * R3: runs a SearchCriteria. Writers/readers limited to their own protocols (Ρυθμίσεις → limitProtocolAccessList)
 * only find those, as in the list. Newest first.
 *
 * Text is matched by MySQL's utf8mb4_general_ci (D05): "εκκρεμοτητα" finds "ΕΚΚΡΕΜΟΤΗΤΑ" and "Εκκρεμότητα", "οδοσ"
 * finds "οδός". % and _ typed by the user are plain characters, not wildcards.
 *
 * R3f (owner, 2026-11-20): a value starting with "=" is matched as a whole word (or number): "=120" finds "120",
 * "120/3" and "αρ. 120", not "234120" or "1205". Case, accents and final ς are still ignored.
 *
 * FR03: a text looked for in Αρχή έκδοσης is also looked for in the designated names of the senders (SenderNames).
 */
final class ProtocolSearch
{
    /** The word marking a pending protocol in its subject (any case/accents, also ΕΚΚΡΕΜΟΤΗΤΕΣ) */
    public const PENDING_WORD = 'εκκρεμοτητ';

    public function query(SearchCriteria $c, User $user): Builder
    {
        $q = Protocol::query()->with('attachments', 'assignments');
        $year = $c->year ?? $c->numberYear;   // X05: of a number typed without one; null = any year's
        // X05: the protocol whose number was typed comes first, before those that only contain the number somewhere
        if (count($c->words) === 1 && preg_match('~^(\d{1,9})(?:/(\d{4}))?$~D', self::wholeOf(trim($c->words[0]))[0], $m) && (isset($m[2]) || $year)) {
            $q->orderByRaw('(protocolnum = ? AND etos = ?) DESC', [(int) $m[1], (int) ($m[2] ?? $year)]);
        }
        $q->orderByDesc('etos')->orderByDesc('protocolnum');
        if (ProtocolPolicy::isLimited($user)) {
            $q->ownOrAssigned((int) $user->id);
        }

        if ($c->number !== null) {
            $c->numberTo === null ? $q->where('protocolnum', $c->number) : $q->whereBetween('protocolnum', [$c->number, $c->numberTo]);
        }
        if ($c->year !== null) {
            $q->where('etos', $c->year);
        }
        foreach ($c->dates as $field => [$from, $to]) {
            if (! array_key_exists($field, SearchCriteria::DATE_FIELDS)) {
                continue;
            }
            if ($from) {
                $q->where($field, '>=', $from->format('Y-m-d'));   // D04: DATE columns
            }
            if ($to) {
                $q->where($field, '<=', $to->format('Y-m-d'));
            }
        }

        if ($c->folder === SearchCriteria::NO_FOLDER) {
            $q->where(fn ($w) => self::isEmpty($w, 'fakelos'));
        } elseif (trim($c->folder) !== '') {
            $this->whereFolder($q, trim($c->folder));
        }

        // conditions on attachments: all of them on the same attachment (review of R3a: a name and an ΑΔΑ found on two
        // different attachments of a protocol is not a match)
        $onAttachment = [];

        foreach ($c->text as $field => $value) {
            $value = trim($value);
            if ($value === '' || ! array_key_exists($field, SearchCriteria::TEXT_FIELDS)) {
                continue;
            }
            [$value, $whole] = self::wholeOf($value);
            if ($value === '') {
                continue;
            }
            if (in_array($field, SearchCriteria::ATTACHMENT_FIELDS, true)) {
                $onAttachment[] = fn ($a) => self::contains($a, $field, $value, $whole);
            } elseif ($field === 'sxetiko' && preg_match('~^\d+(/\d{4})?$~D', $value, $m)) {
                // a related number is matched whole: "12" finds "12/2026" and "12", not "112" or "5/2012"
                // X05: without a year it is the year searched («12» finds «12/2026» and a bare «12» of 2026, not «12/2025»)
                if (isset($m[1]) || ! $year) {
                    $q->where('sxetiko', 'REGEXP', '(^|[^0-9/])' . $value . '([^0-9]|$)');
                } else {
                    $q->where(fn ($w) => $w->where('sxetiko', 'REGEXP', "(^|[^0-9/]){$value}/{$year}([^0-9]|$)")
                        ->orWhere(fn ($b) => $b->where('etos', $year)->where('sxetiko', 'REGEXP', "(^|[^0-9/]){$value}(?![0-9])(?!/[0-9]{4}([^0-9]|$))")));
                }
                if ($whole) {
                    self::contains($q, 'sxetiko', $value, true);   // and no letter next to it: not "Α120" (review of R3f)
                }
            } elseif ($field === 'in_arxi_ekdosis') {
                $q->where(function ($w) use ($field, $value, $whole) {
                    self::contains($w, $field, $value, $whole);
                    app(SenderNames::class)->orListed($w, $value, $whole);   // FR03
                });
            } else {
                self::contains($q, $field, $value, $whole);
            }
        }

        foreach (array_unique($c->empty) as $field) {
            match (true) {
                $field === 'diekperaiosi' => $q->whereDoesntHave('assignments', fn ($a) => $a->where('type', 'd')),
                in_array($field, SearchCriteria::ATTACHMENT_FIELDS, true) => $onAttachment[] = fn ($a) => self::isEmpty($a, $field),
                array_key_exists($field, SearchCriteria::EMPTY_FIELDS) => $q->where(fn ($w) => self::isEmpty($w, $field)),
                default => null,
            };
        }

        if ($onAttachment) {
            $q->whereHas('attachments', function ($a) use ($onAttachment) {
                foreach ($onAttachment as $condition) {
                    $condition($a);
                }
            });
        }

        if ($c->assigneeId !== null) {
            $q->assignedTo($c->assigneeId, 'd');
        }
        if (($name = trim((string) $c->assigneeName)) !== '') {
            $ids = User::where('name', 'LIKE', self::like($name))->pluck('id');   // unknown name → no results
            $q->whereHas('assignments', fn ($a) => $a->where('type', 'd')->whereIn('user_id', $ids));
        }

        // R3i: who registered it
        if ($c->registrarId !== null) {
            $q->where('user_id', $c->registrarId);
        }
        if (($name = trim((string) $c->registrarName)) !== '') {
            $q->whereIn('user_id', User::where('name', 'LIKE', self::like($name))->pluck('id'));   // unknown name → no results
        }

        foreach ($c->words as $word) {
            [$word, $whole] = self::wholeOf(trim($word));
            if ($word !== '') {
                $q->where(fn ($w) => $this->anyField($w, $word, $whole, $year));
            }
        }

        if ($c->pending) {
            $q->where(fn ($w) => $w->where(fn ($f) => self::isEmpty($f, 'fakelos'))->orWhere('thema', 'LIKE', '%' . self::PENDING_WORD . '%'));
        }

        return $q;
    }

    /** R3b: one free word, anywhere: a text field, the folder, an attachment, or the number (125: of $year when given; or 125/2026) */
    private function anyField(Builder $w, string $word, bool $whole = false, ?int $year = null): void
    {
        foreach (array_diff(array_keys(SearchCriteria::TEXT_FIELDS), SearchCriteria::ATTACHMENT_FIELDS) as $field) {
            $w->orWhere(fn ($f) => self::contains($f, $field, $word, $whole));
        }
        app(SenderNames::class)->orListed($w, $word, $whole);   // FR03
        $w->orWhere(fn ($f) => self::contains($f, 'fakelos', $word, $whole));
        // D08: a word that is a folder's code ("φ12", "Φ.12") finds every spelling of it; a number alone stays a number
        if (preg_match('/^\p{L}/u', $word) && ($codes = self::exactFolders($word, self::allCodes()))) {
            $w->orWhereIn('fakelos', $codes);
        }
        $w
            ->orWhereHas('attachments', fn ($a) => $a->where(fn ($x) => self::contains($x, 'name', $word, $whole))
                ->orWhere(fn ($x) => self::contains($x, 'ada', $word, $whole)));
        if (preg_match('~^(\d{1,9})(?:/(\d{4}))?$~', $word, $m)) {
            $w->orWhere(fn ($n) => isset($m[2]) ? $n->where('protocolnum', (int) $m[1])->where('etos', (int) $m[2]) : $n->where('protocolnum', (int) $m[1])->when($year, fn ($y) => $y->where('etos', $year)));
        }
    }

    /** Why a protocol is pending (for the badges of the pending check): 'folder' and/or 'subject' */
    public static function pendingReasons(Protocol $p): array
    {
        return array_keys(array_filter([
            'folder' => trim((string) $p->fakelos) === '',
            'subject' => str_contains(TagList::fold((string) $p->thema), self::PENDING_WORD),
        ]));
    }

    /**
     * R1h (owner, 2026-11-18): a folder's code (case, accents and the dots before the number optional, the dots inside
     * the number not: "φ11" = Φ.11 and Φ11, never Φ1.1; "12" = Φ12) is matched exactly. Other text finds every folder
     * whose code starts with it ("φ1." → Φ1.1, Φ1.2) or whose code and description contain all its words, and also a
     * protocol's folder containing it (old codes missing from the list).
     */
    private function whereFolder(Builder $q, string $typed): void
    {
        $folders = Keepvalue::pluck('describe', 'fakelos');
        $written = self::protocolCodes();
        // D08 (owner, 2026-11-20): the old app wrote both "Φ.2" and "Φ12": every spelling of a code is the same folder
        $exact = self::exactFolders($typed, array_merge($folders->keys()->all(), $written));
        if ($exact) {
            $q->whereIn('fakelos', $exact);
            return;
        }
        $words = preg_split('/\s+/u', TagList::fold($typed), -1, PREG_SPLIT_NO_EMPTY);
        $codes = $folders->filter(function ($describe, $code) use ($typed, $words) {
            $text = TagList::fold($code . ' ' . $describe);
            return FolderCode::startsWith($typed, (string) $code)
                || array_reduce($words, fn ($all, $w) => $all && str_contains($text, $w), true);
        })->keys()->all();
        // …and the protocols' own spellings of those folders, or of codes starting with the text
        $keys = array_flip(array_map(fn ($c) => FolderCode::key((string) $c), $codes));
        foreach ($written as $code) {
            if (isset($keys[FolderCode::key($code)]) || FolderCode::startsWith($typed, $code)) {
                $codes[] = $code;
            }
        }
        $q->where(fn ($w) => $w->whereIn('fakelos', array_values(array_unique($codes)))->orWhere('fakelos', 'LIKE', self::like($typed)));
    }

    /** D08: the folder codes as the protocols have them (old protocols may write a folder differently from the list) */
    private static function protocolCodes(): array
    {
        return Protocol::query()->whereNotNull('fakelos')->where('fakelos', '!=', '')->distinct()->pluck('fakelos')
            ->map(fn ($c) => (string) $c)->all();
    }

    /** D08: the list's codes and the protocols' spellings */
    private static function allCodes(): array
    {
        // Z17c: once per request, not once per search word (two scans of the folders for each)
        return once(fn () => array_values(array_unique(array_merge(Keepvalue::pluck('fakelos')->map(fn ($c) => (string) $c)->all(), self::protocolCodes()))));
    }

    /** R3c: the folder's code when the text names exactly one folder ("φ.1.1" → "Φ.1.1"); otherwise the text */
    public static function folderCode(string $typed): string
    {
        return self::exactFolder($typed) ?? $typed;
    }

    /** AR05: the folder's code when the text names exactly one folder of the list ("φ.1.1" → "Φ.1.1"); otherwise null */
    public static function exactFolder(string $typed): ?string
    {
        $exact = self::exactFolders($typed, Keepvalue::pluck('fakelos')->all());
        return count($exact) === 1 ? $exact[0] : null;
    }

    /**
     * @param  list<string>  $codes
     * @return list<string> the codes the text names (FolderCode::same)
     */
    private static function exactFolders(string $typed, array $codes): array
    {
        return array_values(array_map('strval', array_filter($codes, fn ($code) => FolderCode::same($typed, (string) $code))));
    }

    /** R3f: "=120" → ['120', true] (whole word); "120" → ['120', false] */
    public static function wholeOf(string $value): array
    {
        return str_starts_with($value, '=') ? [trim(substr($value, 1)), true] : [$value, false];
    }

    /** The column contains the text; whole (R3f): as a word of its own, not inside a longer word or number. */
    public static function contains($query, string $column, string $value, bool $whole)
    {
        // whole: the regexp alone, which ignores case and accents itself (review of R3f: also Latin accents and accents
        // stored as separate marks, which the collation's LIKE does not always match)
        return $whole
            ? $query->whereRaw("REGEXP_LIKE(`{$column}`, ?, 'i')", [self::wordPattern($value)])
            : $query->where($column, 'LIKE', self::like($value));   // the collation's matching (case, accents)
    }

    /**
     * Accented / final forms of a base letter, for the whole-word pattern (the regexp does not fold accents): Greek,
     * and the Latin letters of the collation's folding (review of R3f: "=cafe" finds "café")
     */
    private const VARIANTS = [
        'α' => 'αά', 'ε' => 'εέ', 'η' => 'ηή', 'ι' => 'ιίϊΐ', 'ο' => 'οό', 'υ' => 'υύϋΰ', 'ω' => 'ωώ', 'σ' => 'σς',
        'a' => 'aàáâãäåā', 'c' => 'cçćč', 'e' => 'eèéêëēěę', 'i' => 'iìíîïī', 'n' => 'nñńň', 'o' => 'oòóôõöøō',
        'u' => 'uùúûüūů', 'y' => 'yýÿ', 's' => 'sśš', 'z' => 'zźżž', 'r' => 'rř', 'd' => 'dď', 't' => 'tť', 'l' => 'lł',
    ];

    /** R3f: ICU pattern of the text as a whole word: no letter or digit just before or after it */
    public static function wordPattern(string $value): string
    {
        $body = '';
        foreach (mb_str_split(self::baseLetters($value)) as $ch) {
            if (preg_match('/\s/u', $ch)) {
                $body .= '\\s+';
            } elseif (preg_match('/\p{L}/u', $ch)) {
                // any accented form of the letter, also with its accents as separate marks (decomposed)
                $body .= '[' . (self::VARIANTS[$ch] ?? $ch) . ']\\p{M}*';
            } else {
                $body .= preg_match('/\p{N}/u', $ch) ? $ch : '\\' . $ch;
            }
        }

        // an accent stored as a separate mark is part of the word, never a boundary (review of R3f)
        return '(^|[^\\p{L}\\p{N}\\p{M}])' . $body . '([^\\p{L}\\p{N}\\p{M}]|$)';
    }

    /** Lower case, without accents or final forms: "Άδεια", "άδεια" (decomposed), "ΆΔΕΙΑ" → "αδεια"; "Café" → "cafe" */
    private static function baseLetters(string $value): string
    {
        $value = mb_strtolower(trim($value));
        if (class_exists(\Normalizer::class)) {
            $value = preg_replace('/\p{M}+/u', '', (string) \Normalizer::normalize($value, \Normalizer::FORM_D));
        } else {
            $value = strtr($value, ['ά' => 'α', 'έ' => 'ε', 'ή' => 'η', 'ί' => 'ι', 'ϊ' => 'ι', 'ΐ' => 'ι', 'ό' => 'ο', 'ύ' => 'υ', 'ϋ' => 'υ', 'ΰ' => 'υ', 'ώ' => 'ω']);
        }

        return str_replace('ς', 'σ', $value);
    }

    /** "contains" pattern for LIKE; the user's % _ \ are plain characters */
    public static function like(string $value): string
    {
        return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value) . '%';
    }

    private static function isEmpty($query, string $column)
    {
        return $query->where(fn ($w) => $w->whereNull($column)->orWhere($column, ''));
    }
}

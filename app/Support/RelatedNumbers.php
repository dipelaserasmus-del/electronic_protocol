<?php

namespace App\Support;

use App\Models\Protocol;
use Illuminate\Support\Facades\Gate;

/**
 * R1e/R1f: the "Σχετικοί αριθμοί" field ("12/2026, 40/2025"), split and edited by TagList::related(). Each reference
 * is "number/year" or a bare number (= the protocol's own year); anything else is kept as plain text.
 */
class RelatedNumbers
{
    /**
     * Every reference in order:
     * - exists: a protocol with that number exists (green tag);
     * - protocol: that protocol, only when the user may open it (link + subject), else null;
     * - detached / ariadne (AR01c): the year is in the archive ΑΡΙΑΔΝΗ: no lookup here, its link there (null when the
     *   address is not set).
     *
     * @return list<array{text: string, exists: bool, protocol: ?Protocol, detached?: bool, ariadne?: ?string}>
     */
    public static function resolve(?string $value, int $year): array
    {
        return self::resolveMany([$value], $year)[0];
    }

    /**
     * R5zt: resolve() for several fields at once (the inbox: one form per e-mail), looked up in one query.
     *
     * @param array<array-key, ?string> $values
     * @return array<array-key, list<array{text: string, exists: bool, protocol: ?Protocol, detached?: bool, ariadne?: ?string}>> by the same keys
     */
    public static function resolveMany(array $values, int $year): array
    {
        $all = [];
        foreach ($values as $key => $value) {
            $all[$key] = [];
            foreach (TagList::related($year)->tokens($value) as $text) {
                if (preg_match('~^(\d{1,9})(?:/(\d{4}))?$~', $text, $m)) {
                    $all[$key][] = ['text' => $text, 'num' => (int) $m[1], 'year' => isset($m[2]) ? (int) $m[2] : $year];
                } else {
                    $all[$key][] = ['text' => $text, 'num' => null, 'year' => null];
                }
            }
        }
        $hidden = \App\Services\Archive\DetachedYears::hidden();
        $wanted = array_filter(array_merge(...array_values($all)), fn ($r) => $r['num'] !== null && ! in_array($r['year'], $hidden, true));
        $found = collect();
        if ($wanted) {
            $found = Protocol::query()
                ->where(function ($q) use ($wanted) {
                    foreach ($wanted as $r) {
                        $q->orWhere(fn ($q) => $q->where('etos', $r['year'])->where('protocolnum', $r['num']));
                    }
                })
                ->get()
                ->keyBy(fn ($p) => $p->protocolnum . '/' . $p->etos);
        }
        $one = function ($r) use ($found, $hidden) {
            if ($r['num'] !== null && in_array($r['year'], $hidden, true)) {
                return ['text' => $r['text'], 'exists' => false, 'protocol' => null, 'detached' => true,
                    'ariadne' => \App\Support\Ariadne::url($r['year'], $r['num'])];
            }
            $p = $r['num'] !== null ? $found->get($r['num'] . '/' . $r['year']) : null;
            return [
                'text' => $r['text'],
                // R1f (reported to the owner): a limited user sees that another's number exists (green), not its link
                // or subject; Z03 kept it: numbers run in sequence, so «N exists» tells next to nothing
                'exists' => $p !== null,
                'protocol' => $p && Gate::allows('view', $p) ? $p : null,   // others' protocols: no link, no subject
            ];
        };
        return array_map(fn ($refs) => array_map($one, $refs), $all);
    }
}

<?php

namespace App\Services\Integrity;

use App\Models\Protocol;
use App\Models\User;
use App\Policies\ProtocolPolicy;
use Carbon\CarbonImmutable;

/**
 * A01: the integrity checks of the protocol book («Έλεγχοι», /checks). Each rule is a class in RULES; the page runs
 * them all over a date range (the checks' period unless the user picks another), the list's head shows how many
 * findings that period has (rules with inList()). A13 (owner, 2026-12-03): the period is the setting of the missing
 * numbers' check (CheckPeriod: N days, weeks or months; was a fixed 30 days).
 *
 * Who: administrators, assigners and writers (the users who register protocols).
 * A finding about one protocol is shown only to users who may see that protocol (with «Περιορισμός λίστας» a
 * writer sees only their own and those assigned to them); a writer also sees protocols they may not change, and asks
 * an administrator to correct them (owner, 2026-12-03).
 * A11 (owner, 2026-12-03): no missing numbers for writers: they cannot register a protocol with a past number (the
 * list's gaps notice is not shown to them either, seesGaps()).
 */
final class Checks
{
    /** Longest range the page checks at once (some rules read every protocol of the range) */
    public const MAX_DAYS = 3 * 366;

    /** @var list<class-string<Rule>> in the page's order */
    public const RULES = [
        Rules\NumberGapRule::class,
        Rules\DateOrderRule::class,
        Rules\DuplicateRule::class,
        Rules\MissingAttachmentRule::class,
        Rules\PendingRule::class,
        Rules\NoFolderRule::class,   // A09
    ];

    /** A07: the checks the page's table has a column for, in its order (A09: all of them) */
    public const TABLE = ['gaps', 'dates', 'duplicates', 'attachments', 'pending', 'nofolder'];

    /** A09: the page's shortest quick range («10 ημέρες») */
    public const SHORT_DAYS = 10;

    /** @param  list<class-string<Rule>>  $classes  the rules to run (tests give their own) */
    public function __construct(private readonly array $classes = self::RULES) {}

    public static function allowed(?User $user): bool
    {
        return \App\Support\Roles::writes($user);
    }

    /**
     * A11: missing numbers (the gaps rule here, the list's gaps notice and «ΚΕΝΟ» rows). S08 (owner, 2026-12-05): only
     * those who can fill them, the administrator and the Υπεύθυνος Πρωτοκόλλου (with «Έλεγχοι καταχώρισης» off); no
     * longer the assigners, who cannot.
     */
    public static function seesGaps(?User $user): bool
    {
        return \App\Support\Roles::managesProtocols($user);
    }

    /** A11: the rules $user is shown: without the gaps rule for those who do not see gaps */
    private function rulesFor(User $user): array
    {
        return array_values(array_filter($this->rules(), fn (Rule $rule) => $rule->key() !== 'gaps' || self::seesGaps($user)));
    }

    /** @return list<Rule> */
    public function rules(): array
    {
        return array_map(fn (string $class) => app($class), $this->classes);
    }

    /** [from, to] of the default range: the checks' period (A13, CheckPeriod), or the last $days days; today included */
    public static function defaultRange(?CarbonImmutable $today = null, ?int $days = null): array
    {
        $today ??= CarbonImmutable::today();

        return $days === null ? CheckPeriod::current()->range($today) : [$today->subDays($days - 1), $today];
    }

    /**
     * Every rule's findings that $user may see; A12 $mine: only about protocols $user registered or is assigned
     * («Δικά μου», as the list's filter: Protocol::ownOrAssigned), so no missing numbers either.
     *
     * @return array<string, array{rule: Rule, findings: list<Finding>}> by rule key, in RULES order
     */
    public function run(User $user, CarbonImmutable $from, CarbonImmutable $to, bool $mine = false): array
    {
        $out = [];
        foreach ($this->rulesFor($user) as $rule) {
            if ($mine && $rule->key() === 'gaps') {
                continue;   // A12: missing numbers are no one's; the box would only say «κανένα»
            }
            $found = $this->visible($user, $rule->findings($from, $to, $user));
            $out[$rule->key()] = ['rule' => $rule, 'findings' => $mine ? $this->mine($user, $found) : $found];
        }

        return $out;
    }

    /**
     * A07: the page's table, one row per protocol that a TABLE check found something about, and (A08) one row per run
     * of missing numbers (no protocol: 'id' null, 'gap' the run: year, from, to; 'date' the date of a protocol next to
     * it, for sorting), ordered by year and number. 'marks' holds the messages of each check, by key.
     *
     * @param  array<string, array{rule: Rule, findings: list<Finding>}>  $results  what run() returned
     * @return list<array{id: ?int, ref: string, etos: int, num: int, date: ?CarbonImmutable, subject: ?string, gap: ?array, marks: array<string, list<string>>}>
     */
    public static function byProtocol(array $results): array
    {
        $rows = [];
        foreach (self::TABLE as $key) {
            foreach ($results[$key]['findings'] ?? [] as $f) {
                $gap = $f->protocolId === null ? $f->meta : null;
                [$num, $etos] = $gap ? [(int) $gap['from'], (int) $gap['year']] : array_map('intval', explode('/', $f->ref) + [1 => 0]);
                $id = $gap ? "gap-{$etos}-{$num}" : $f->protocolId;
                $rows[$id] ??= ['id' => $f->protocolId, 'ref' => $f->ref, 'etos' => $etos, 'num' => $num,
                    'date' => $f->date, 'subject' => $gap ? null : $f->subject, 'gap' => $gap, 'marks' => []];
                $rows[$id]['marks'][$key][] = $f->message;
            }
        }
        $rows = array_values($rows);
        usort($rows, fn ($a, $b) => [$a['etos'], $a['num']] <=> [$b['etos'], $b['num']]);

        return $rows;
    }

    /**
     * A15: the attachments whose file is missing or changed on the disk, of all years (App\Services\Attachments\FileChecks),
     * that $user may see; $mine as in run().
     *
     * @return list<Finding>
     */
    public function filesFor(User $user, bool $mine = false): array
    {
        $found = $this->visible($user, \App\Services\Attachments\FileChecks::findings());

        return $mine ? $this->mine($user, $found) : $found;
    }

    /** How many findings of the inList() rules the checks' period has (the list's «Έλεγχοι» line) */
    public function listCount(User $user, ?CarbonImmutable $today = null): int
    {
        [$from, $to] = self::defaultRange($today);
        $n = 0;
        foreach ($this->rulesFor($user) as $rule) {
            if ($rule->inList()) {
                $n += count($this->visible($user, $rule->findings($from, $to, $user)));
            }
        }

        return $n;
    }

    /**
     * A12: the findings about protocols $user registered or is assigned to (no missing numbers: they are no one's)
     *
     * @param  list<Finding>  $findings
     * @return list<Finding>
     */
    private function mine(User $user, array $findings): array
    {
        $ids = array_values(array_unique(array_filter(array_map(fn (Finding $f) => $f->protocolId, $findings))));
        $own = $ids ? Protocol::whereIn('id', $ids)->ownOrAssigned($user->id)->pluck('id')->flip() : collect();

        return array_values(array_filter($findings, fn (Finding $f) => $f->protocolId !== null && $own->has($f->protocolId)));
    }

    /**
     * @param  list<Finding>  $findings
     * @return list<Finding>
     */
    private function visible(User $user, array $findings): array
    {
        // A11 (owner, 2026-12-03): a writer sees every problematic protocol they may open, also those they may not
        // change (they ask an administrator to correct it); only «Περιορισμός λίστας» limits it
        if (! ProtocolPolicy::isLimited($user)) {
            return $findings;
        }
        $ids = array_values(array_unique(array_filter(array_map(fn (Finding $f) => $f->protocolId, $findings))));
        // Z33 (C39): ProtocolPolicy::view for a limited user (own or assigned) in one query, as mine() does; asked per
        // protocol it cost two queries a finding on every render and refresh of the list
        $seen = $ids ? Protocol::whereIn('id', $ids)->ownOrAssigned($user->id)->pluck('id')->flip() : collect();

        return array_values(array_filter($findings, fn (Finding $f) => $f->protocolId === null || $seen->has($f->protocolId)));
    }
}

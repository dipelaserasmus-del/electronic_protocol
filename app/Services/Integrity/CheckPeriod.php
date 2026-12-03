<?php

namespace App\Services\Integrity;

use App\Models\Config;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * A13 (owner, 2026-12-03): how far back the checks look, one setting for all of them: the missing numbers (NumberGaps,
 * the list's gaps notice), the list's «Έλεγχοι: N ευρήματα …» line and the default range of «Έλεγχοι» (/checks).
 * Ρυθμίσεις → Αρίθμηση και έλεγχοι: a number (gapCheckMonths, the old version's key, kept for the way back) and its unit
 * (gapCheckUnit: ημέρες / εβδομάδες / μήνες; empty = μήνες, as before A13). Empty number: 6 months.
 *
 * The period ends today and includes it: «the last 30 days» is today and the 29 days before it.
 */
final class CheckPeriod
{
    public const DEFAULT_AMOUNT = 6;

    public const DEFAULT_UNIT = 'months';

    /** unit => [plural, singular] (the settings' list shows the plural) */
    public const UNITS = ['days' => ['ημέρες', 'ημέρα'], 'weeks' => ['εβδομάδες', 'εβδομάδα'], 'months' => ['μήνες', 'μήνας']];

    /** the longest period of each unit (about two years; the checks page reads at most Checks::MAX_DAYS) */
    public const MAX = ['days' => 730, 'weeks' => 104, 'months' => 24];

    public function __construct(public readonly int $amount, public readonly string $unit) {}

    /** The saved setting (defaults for what is empty or wrong) */
    public static function current(): self
    {
        $unit = (string) Config::getConfigValueOf('gapCheckUnit');
        $unit = isset(self::UNITS[$unit]) ? $unit : self::DEFAULT_UNIT;
        $amount = (int) Config::getConfigValueOf('gapCheckMonths');
        if ($amount <= 0) {
            return new self(self::DEFAULT_AMOUNT, self::DEFAULT_UNIT);   // review of A13: empty = 6 months, whatever the unit
        }

        return new self(min($amount, self::MAX[$unit]), $unit);
    }

    /** The first day of the period that ends $today */
    public function start(?CarbonInterface $today = null): CarbonImmutable
    {
        $today = CarbonImmutable::parse(($today ?? CarbonImmutable::today())->toDateString());

        $start = match ($this->unit) {
            'days' => $today->subDays($this->amount),
            'weeks' => $today->subWeeks($this->amount),
            default => $today->subMonthsNoOverflow($this->amount),
        };

        return $start->addDay();
    }

    /** [from, to]: the period that ends $today */
    public function range(?CarbonInterface $today = null): array
    {
        $today = CarbonImmutable::parse(($today ?? CarbonImmutable::today())->toDateString());

        return [$this->start($today), $today];
    }

    /** «30 ημέρες», «1 μήνας» (a button's label) */
    public function label(): string
    {
        return $this->amount.' '.self::UNITS[$this->unit][$this->amount === 1 ? 1 : 0];
    }

    /** «τις τελευταίες 30 ημέρες», «τους τελευταίους 6 μήνες», «τον τελευταίο μήνα» */
    public function phrase(): string
    {
        if ($this->amount === 1) {
            return ['days' => 'την τελευταία ημέρα', 'weeks' => 'την τελευταία εβδομάδα', 'months' => 'τον τελευταίο μήνα'][$this->unit];
        }

        return ($this->unit === 'months' ? 'τους τελευταίους ' : 'τις τελευταίες ').$this->label();
    }

    /** The old version knows only months: the period in whole months, rounded up (the way back, LegacyExporter) */
    public static function asMonths(int $amount, string $unit): int
    {
        return match ($unit) {
            'days' => max(1, (int) ceil($amount / 30)),
            'weeks' => max(1, (int) ceil($amount * 7 / 30)),
            default => $amount,
        };
    }
}

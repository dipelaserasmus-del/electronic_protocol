<?php

namespace App\Services\Protocols;

use App\Models\Config;

/**
 * R1z (owner, 2026-12-04): how long after its registration or last change a writer may still change a protocol, as
 * the checks' period of A13: a number (allowWriterUpdateProtocolTimeInMinutes, the old version's key, kept for the way
 * back, which reads it as minutes) and its unit (allowWriterUpdateProtocolTimeUnit: λεπτά / ώρες / ημέρες; empty or
 * wrong = λεπτά, so an installation from before R1z keeps its limit). Empty number or 0 = no limit, whatever the unit.
 */
final class EditTimeLimit
{
    public const DEFAULT_UNIT = 'minutes';

    /** unit => [plural, singular] (the settings' list shows the plural) */
    public const UNITS = ['minutes' => ['λεπτά', 'λεπτό'], 'hours' => ['ώρες', 'ώρα'], 'days' => ['ημέρες', 'ημέρα']];

    /** minutes in one unit */
    public const FACTOR = ['minutes' => 1, 'hours' => 60, 'days' => 1440];

    /** the longest limit of each unit: a year, as the minutes before R1z (525600) */
    public const MAX = ['minutes' => 525600, 'hours' => 8760, 'days' => 365];

    /** The saved limit in minutes (0 = no limit) */
    public static function minutes(): int
    {
        $unit = (string) Config::getConfigValueOf('allowWriterUpdateProtocolTimeUnit');

        return self::toMinutes((int) (Config::getConfigValueOf('allowWriterUpdateProtocolTimeInMinutes') ?? 0), $unit);
    }

    /** A number in its unit as minutes (at most a year; 0 or less = 0, no limit) */
    public static function toMinutes(int $amount, string $unit): int
    {
        $unit = isset(self::UNITS[$unit]) ? $unit : self::DEFAULT_UNIT;
        if ($amount <= 0) {
            return 0;
        }

        return min($amount, self::MAX[$unit]) * self::FACTOR[$unit];
    }
}

<?php

namespace App\Support;

use App\Models\Config;
use Carbon\Carbon;

/**
 * X05 (owner, 2026-12-22): a protocol number as a user types it, the same everywhere: «125» is the current year's, «125/2025»
 * another year's. The current year is the one new protocols get (yearInUse), else the calendar's.
 */
final class ProtocolNumber
{
    public static function currentYear(): int
    {
        return (int) (Config::getConfigValueOf('yearInUse') ?: Carbon::now()->year);
    }

    /** @return array{0: int, 1: int}|null [number, year]; null when the text is not a protocol number */
    public static function parse(string $text): ?array
    {
        return preg_match('~^\s*(\d{1,9})\s*(?:/\s*(\d{4})\s*)?$~D', $text, $m)
            ? [(int) $m[1], isset($m[2]) ? (int) $m[2] : self::currentYear()]
            : null;
    }
}

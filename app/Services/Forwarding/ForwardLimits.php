<?php

namespace App\Services\Forwarding;

use App\Models\Config;
use App\Models\ForwardBatch;

/**
 * FR04: how much goes out at once, an hour and a day, in **recipients** (what sch.gr counts: docs/reports/FR01.md), below its limits so that
 * there is room for the receipts and for what colleagues send from the same account. Settings; a wrong value counts as the default.
 * Counted from the batches tried in the last 60 minutes and 24 hours (not by the clock's hour, where twice as many could go).
 */
final class ForwardLimits
{
    /** setting => [default, least, most] */
    public const SETTINGS = [
        'forwardPerMessage' => [50, 1, 100],
        'forwardPerHour' => [1000, 100, 5000],
        'forwardPerDay' => [3000, 100, 20000],
        'forwardPerDayOther' => [1500, 100, 10000],
        'forwardMaxMb' => [28, 1, 50],
        'forwardUndoSeconds' => [60, 30, 600],
    ];

    public static function of(string $setting): int
    {
        [$default, $least, $most] = self::SETTINGS[$setting];
        $value = (string) Config::getConfigValueOf($setting);

        return ctype_digit($value) && (int) $value >= $least && (int) $value <= $most ? (int) $value : $default;
    }

    /** May a message to so many go now? One larger than a limit goes alone, or it would never go */
    public static function room(int $recipients, int $other): bool
    {
        foreach ([['tried', $recipients, 'forwardPerHour', 60], ['tried', $recipients, 'forwardPerDay', 1440], ['tried_other', $other, 'forwardPerDayOther', 1440]] as [$column, $n, $setting, $minutes]) {
            $used = (int) ForwardBatch::where('tried_at', '>', now()->subMinutes($minutes))->sum($column);
            if ($n > 0 && $used > 0 && $used + $n > self::of($setting)) {
                return false;
            }
        }

        return true;
    }

    /** At another provider than the office's (its limit is lower): not under the same last two names, e.g. sch.gr */
    public static function isOther(string $address): bool
    {
        $network = fn (string $a) => implode('.', array_slice(explode('.', mb_strtolower(substr((string) strrchr($a, '@'), 1))), -2));

        return $network($address) !== $network((string) config('mail.from.address'));
    }
}

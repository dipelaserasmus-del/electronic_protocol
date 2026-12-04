<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * R6t (owner, 2026-12-04: a full backup stayed «Σε αναμονή» for an hour): the scheduler container writes the time here
 * every minute (routes/console.php), so the backups page can tell when nothing is running to make what was asked for,
 * instead of «starts within a minute» for ever. In the cache, which the app and the scheduler containers share (the
 * full backups' lock is there too).
 */
final class SchedulerHeartbeat
{
    public const KEY = 'scheduler:heartbeat';

    /** Older than this: the scheduler is not running (it beats every minute; a slow minute is not an alarm) */
    public const STALE_MINUTES = 3;

    public static function beat(): void
    {
        Cache::forever(self::KEY, CarbonImmutable::now()->getTimestamp());
    }

    public static function last(): ?CarbonImmutable
    {
        $ts = Cache::get(self::KEY);

        return is_numeric($ts) ? CarbonImmutable::createFromTimestamp((int) $ts, config('app.timezone')) : null;
    }

    public static function alive(): bool
    {
        $last = self::last();

        return $last !== null && $last->greaterThan(CarbonImmutable::now()->subMinutes(self::STALE_MINUTES));
    }
}

<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * R6t (owner, 2026-12-04: a full backup stayed «Σε αναμονή» for an hour): the scheduler container writes the time here
 * every minute (routes/console.php), so the backups page can tell when nothing is running to make what was asked for,
 * instead of «starts within a minute» for ever. In the cache, which the app and the scheduler containers share (the
 * full backups' lock is there too).
 *
 * Review of R6t: the key names the application's database. On the owner's computer the demo and the real-data copy run
 * from the same checkout and share storage/framework/cache (the file store ignores CACHE_PREFIX): with one fixed key the
 * demo's scheduler made the copy look healthy without a scheduler of its own.
 */
final class SchedulerHeartbeat
{
    public const KEY = 'scheduler:heartbeat';

    /** The key of this application: its database (host and name), so two stacks sharing a cache folder are told apart */
    public static function key(): string
    {
        $c = config('database.connections.'.config('database.default'));

        return self::KEY.':'.($c['host'] ?? '').'/'.($c['database'] ?? '');
    }

    /** Older than this: the scheduler is not running (it beats every minute; a slow minute is not an alarm) */
    public const STALE_MINUTES = 3;

    public static function beat(): void
    {
        Cache::forever(self::key(), CarbonImmutable::now()->getTimestamp());
        // Z25 review: the scheduler runs, but SchemaGate may hold its database jobs back (a migration pending); the pages
        // that trust the heartbeat must say so, not «starts within a minute». Kept as long as the heartbeat counts.
        $state = SchemaGate::state();
        if ($state['ready']) {
            Cache::forget(self::key().':paused');
        } else {
            Cache::put(self::key().':paused', $state['pending'] !== [] ? 'migrations' : 'database', self::STALE_MINUTES * 60);
        }
    }

    /**
     * Z25: why the scheduler, though running, holds back the jobs that use the database: 'migrations' (the code is newer
     * than the database: `migrate --force` not run yet) or 'database' (it could not reach it); null when they run
     */
    public static function paused(): ?string
    {
        $reason = Cache::get(self::key().':paused');

        return is_string($reason) && self::alive() ? $reason : null;
    }

    public static function last(): ?CarbonImmutable
    {
        $ts = Cache::get(self::key());

        return is_numeric($ts) ? CarbonImmutable::createFromTimestamp((int) $ts, config('app.timezone')) : null;
    }

    public static function alive(): bool
    {
        $last = self::last();

        return $last !== null && $last->greaterThan(CarbonImmutable::now()->subMinutes(self::STALE_MINUTES));
    }
}

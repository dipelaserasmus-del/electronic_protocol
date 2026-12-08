<?php

namespace App\Support;

use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Z25 (the owner's logs, 2026-12-07/08): after `git pull` the scheduler container runs the new code at once, while the
 * database waits for `php artisan migrate`; `archive:packages` then failed on a missing table every minute for 17 hours
 * (two copies, ~1,100 stack traces). The scheduled jobs that use the database ask this first (routes/console.php,
 * `->when(...)`): with a migration not yet run, or no database to reach, they are skipped, and one warning an hour says
 * why instead of an error a minute. They run again by themselves on the first minute after `migrate`.
 *
 * The answer is kept for the process (one `schedule:run` a minute asks once for all its jobs). The hourly warning's mark
 * is in the cache (file store: no database needed), keyed by the database as SchedulerHeartbeat's, so the demo and the
 * real-data copy sharing one checkout each say it for themselves.
 */
final class SchemaGate
{
    public const WARN_KEY = 'scheduler:schema-gate-warned';

    public const WARN_SECONDS = 3600;

    /** @var array{ready: bool, reason: ?string, pending: list<string>}|null */
    private static ?array $state = null;

    /** this process has warned (or found the hour's mark): every job of the minute asks, one warning is enough */
    private static bool $warned = false;

    /** The scheduled jobs that use the database may run */
    public static function ready(): bool
    {
        $state = self::state();
        if (! $state['ready']) {
            self::warnOncePerHour($state);
        }

        return $state['ready'];
    }

    /** @return array{ready: bool, reason: ?string, pending: list<string>} */
    public static function state(): array
    {
        if (self::$state !== null) {
            return self::$state;
        }
        try {
            $pending = self::pendingMigrations();
            $state = ['ready' => $pending === [], 'reason' => $pending === [] ? null : 'migrations pending', 'pending' => $pending];
        } catch (Throwable $e) {
            $state = ['ready' => false, 'reason' => 'database unavailable: '.strtok($e->getMessage(), "\n"), 'pending' => []];
        }

        return self::$state = $state;
    }

    /**
     * The migrations not yet run: the files of database/migrations and any path a package registers, against the
     * `migrations` table (none yet: every file).
     *
     * @return list<string>
     */
    public static function pendingMigrations(): array
    {
        /** @var Migrator $migrator */
        $migrator = app('migrator');
        $files = array_keys($migrator->getMigrationFiles(array_merge([database_path('migrations')], $migrator->paths())));
        $repository = $migrator->getRepository();
        $ran = $repository->repositoryExists() ? $repository->getRan() : [];

        return array_values(array_diff($files, $ran));
    }

    /** Forget the process's answer (tests; a long-running process after `migrate`) */
    public static function reset(): void
    {
        self::$state = null;
        self::$warned = false;
    }

    public static function warnKey(): string
    {
        $c = config('database.connections.'.config('database.default'));

        return self::WARN_KEY.':'.($c['host'] ?? '').'/'.($c['database'] ?? '');
    }

    /** @param array{ready: bool, reason: ?string, pending: list<string>} $state */
    private static function warnOncePerHour(array $state): void
    {
        if (self::$warned) {
            return;
        }
        self::$warned = true;
        try {
            if (! Cache::add(self::warnKey(), time(), self::WARN_SECONDS)) {
                return;
            }
        } catch (Throwable) {
            // a cache it cannot write (a folder not writable, a store that needs the database it cannot reach): warn,
            // rather than say nothing; once for this process (the dev stack's log, 2026-12-08: five a minute without it)
        }
        Log::warning('Scheduled jobs skipped: '.$state['reason'].'; they run again by themselves once it is fixed'
            .($state['pending'] !== [] ? ' (php artisan migrate --force; with dev.sh: ./dev.sh artisan migrate --force or ./dev.sh real artisan migrate --force)' : ''), [
                'pending' => array_slice($state['pending'], 0, 10),
                'pending_count' => count($state['pending']),
                'next_warning_in_minutes' => intdiv(self::WARN_SECONDS, 60),
            ]);
    }
}

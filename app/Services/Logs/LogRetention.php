<?php

namespace App\Services\Logs;

use Carbon\CarbonImmutable;

/**
 * Z25: the retention policy of the application's own log (storage/logs): LOG_DAILY_DAYS days, 30 by default.
 *
 * Monolog's daily channel deletes its old files only when it opens a new day's file, so a quiet copy, or one that changed
 * LOG_CHANNEL, could keep older files; this pass, run daily by the scheduler (`logs:prune`), deletes them as well:
 * - laravel-YYYY-MM-DD.log whose day is more than the kept days ago;
 * - the single laravel.log of the old `stack` / `single` setting, once nothing has been written to it for that long
 *   (every entry in it is then older than the policy).
 * Only those two names, as LogReader reads them; nothing else in the folder is touched. Needs no database.
 */
final class LogRetention
{
    public function __construct(private ?string $dir = null)
    {
        $this->dir ??= storage_path('logs');
    }

    public static function days(): int
    {
        return max(1, (int) config('logging.channels.daily.days', 30));
    }

    /** @return list<string> the names of the files deleted */
    public function prune(?int $days = null, ?CarbonImmutable $now = null): array
    {
        $days = max(1, $days ?? self::days());
        $now ??= CarbonImmutable::now();
        $oldestKept = $now->startOfDay()->subDays($days)->toDateString();
        $deleted = [];
        foreach (scandir((string) $this->dir) ?: [] as $name) {
            $path = $this->dir.'/'.$name;
            if (! is_file($path)) {
                continue;
            }
            $old = preg_match('/^laravel-(\d{4}-\d{2}-\d{2})\.log$/', $name, $m)
                ? $m[1] < $oldestKept
                : ($name === 'laravel.log' && (int) filemtime($path) < $now->subDays($days)->getTimestamp());
            if ($old && @unlink($path)) {
                $deleted[] = $name;
            }
        }
        sort($deleted);

        return $deleted;
    }
}

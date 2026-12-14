<?php

namespace App\Http\Middleware;

use App\Models\Config;
use App\Services\Attachments\Trash;
use Closure;
use Illuminate\Http\Request;

/**
 * R4b: the trash's daily clean-up without a scheduler. The stack has no cron container, so the first request of each
 * day runs it, after the response has been sent (the user doesn't wait). The date is claimed with one UPDATE, so two
 * requests at the same moment don't both run it. Where a scheduler runs, routes/console.php does the same.
 * Z26 (owner, 2026-12-09): not during the working hours (App\Support\WorkingHours): the date is left unclaimed, and the
 * scheduler (every hour, runOnce()) or the first request after them does it.
 * Z47: never at the same time as another scheduled job, and after the backups that wait (App\Support\ScheduledJobs).
 * Z53 (Codex review R07): the scheduler's only way to the day's clean-up (`daily-cleanup`, every hour; the commands
 * `attachments:purge-trash` and `audit:purge` are for running by hand), and a step that fails gives the day back.
 */
class PurgeTrashDaily
{
    public function handle(Request $request, Closure $next)
    {
        return $next($request);
    }

    public function terminate(Request $request, $response): void
    {
        if (! $request->user()) {
            return;
        }
        self::runOnce();
    }

    /** The day's clean-up, once a day and never during the working hours; true when this call did it */
    public static function runOnce(): bool
    {
        $today = now()->toDateString();
        try {
            if (Config::where('key', 'trashLastPurge')->value('value') === $today) {
                return false;
            }
            // Z25: not with a migration still to run (new code before `migrate`): the date is left unclaimed, so the
            // first request after it does the clean-up; SchemaGate says why once an hour instead of an error here
            if (! \App\Support\SchemaGate::ready() || \App\Support\WorkingHours::holds()) {
                return false;
            }
            // Z47: in its turn, after the backups that wait (they still hold what it deletes) and never while another
            // scheduled job runs (ScheduledJobs); not its turn: the date is left unclaimed, tried again later
            return \App\Support\ScheduledJobs::run(\App\Support\ScheduledJobs::CLEANUP, function () use ($today): bool {
                Config::getConfigValueOf('trashLastPurge');   // makes sure the row exists
                $before = Config::where('key', 'trashLastPurge')->value('value');
                $claimed = Config::where('key', 'trashLastPurge')
                    ->where(fn ($q) => $q->whereNull('value')->orWhere('value', '!=', $today))
                    ->update(['value' => $today]);
                if (! $claimed) {
                    return false;
                }
                // Z53 (Codex review R07): each step on its own, so one that fails does not stop the others; when one
                // failed the day is given back (the date it had), so the next hour's `daily-cleanup` or the next
                // request tries again instead of waiting for tomorrow. Each step only deletes what is past its days,
                // so running it again is harmless.
                $failed = null;
                foreach ([
                    fn () => app(\App\Services\Protocols\ProtocolTrash::class)->purgeExpired(),   // R4h: protocols first, with their files
                    fn () => app(Trash::class)->purgeExpired(),
                    fn () => \App\Services\Audit\AuditLog::purgeExpired(),   // X01: the audit log's retention (AUDIT_KEEP_DAYS)
                ] as $step) {
                    try {
                        $step();
                    } catch (\Throwable $e) {
                        report($e);
                        $failed ??= $e;
                    }
                }
                if ($failed !== null) {
                    Config::where('key', 'trashLastPurge')->where('value', $today)->update(['value' => $before]);

                    return false;
                }

                return true;
            }) ?? false;
        } catch (\Throwable $e) {
            report($e);
        }

        return false;
    }
}

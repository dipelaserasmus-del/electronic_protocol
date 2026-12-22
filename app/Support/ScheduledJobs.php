<?php

namespace App\Support;

use App\Models\FullBackup;
use App\Models\RestoreTest;
use App\Services\Backups\DailyBackups;
use App\Services\Backups\RestoreTests;
use App\Services\Backups\ScheduledFullBackups;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Z47 (owner, 2026-12-14): the scheduler's own jobs run one after the other, never at the same time. When several are
 * waiting (the server was off at their times, or the working hours held them back), they run in a fixed order:
 * the daily backup (quick, it keeps the latest changes), the full backup, the test restore (it tests the newest full
 * backup), then the day's clean-up (the trash and the audit log: after the backups, which still hold what it deletes), and last
 * the look at the attachments' files (A15), which stops by itself when a backup waits.
 *
 * A job takes its turn with run(): it is not run (null) while another one holds the turn, or while a job earlier in
 * ORDER is waiting; the scheduler tries it again the next minute. What an administrator asks for on a page («… τώρα»)
 * does not wait here. The year packages, the detach steps and the exports already wait for the full backups' lock.
 *
 * The lock's name carries the application's database: the demo and the real-data copy share the cache folder.
 */
final class ScheduledJobs
{
    public const DAILY_BACKUP = 'daily-backup';

    public const FULL_BACKUP = 'full-backup';

    public const RESTORE_TEST = 'restore-test';

    public const CLEANUP = 'cleanup';

    /** A15: App\Services\Attachments\FileChecks */
    public const FILE_CHECK = 'file-check';

    /** The order the waiting jobs run in */
    public const ORDER = [self::DAILY_BACKUP, self::FULL_BACKUP, self::RESTORE_TEST, self::CLEANUP, self::FILE_CHECK];

    /** How the jobs' clean-up of a run the server's shutdown cut off begins its error (DailyBackups, FullBackups, RestoreTests) */
    public const CUT_OFF = 'Διακόπηκε πριν ολοκληρωθεί';

    /** As long as the longest job (a first full backup) may hold the turn; released at its end, also on an error */
    public const LOCK_SECONDS = 12 * 3600;

    public static function key(): string
    {
        $c = config('database.connections.'.config('database.default'));

        return 'scheduled-jobs:'.($c['host'] ?? '').'/'.($c['database'] ?? '');
    }

    /**
     * $work run in $job's turn; null (and $work not run) when it is not its turn now.
     *
     * @template T
     *
     * @param callable(): T $work
     * @return T|null
     */
    public static function run(string $job, callable $work, ?CarbonImmutable $now = null): mixed
    {
        if (self::waitingBefore($job, $now) !== null) {
            return null;
        }
        $lock = Cache::lock(self::key(), self::LOCK_SECONDS);
        if (! $lock->get()) {
            return null;
        }
        try {
            return $work();
        } finally {
            $lock->release();
        }
    }

    /** Another job holds the turn now */
    public static function busy(): bool
    {
        $lock = Cache::lock(self::key(), self::LOCK_SECONDS);
        if ($lock->get()) {
            $lock->release();

            return false;
        }

        return true;
    }

    /** The first job before $job in ORDER that is waiting to run, or null */
    public static function waitingBefore(string $job, ?CarbonImmutable $now = null): ?string
    {
        $now ??= CarbonImmutable::now();
        foreach (self::ORDER as $earlier) {
            if ($earlier === $job) {
                return null;
            }
            if (self::waiting($earlier, $now)) {
                return $earlier;
            }
        }

        return null;
    }

    /** $job has something to do now (due, asked for or queued); never during the working hours, when none may start */
    public static function waiting(string $job, ?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();
        if (WorkingHours::holds($now)) {
            return false;
        }
        try {
            return match ($job) {
                self::DAILY_BACKUP => DailyBackups::enabled() && app(DailyBackups::class)->due($now) !== [],
                self::FULL_BACKUP => FullBackup::where('status', FullBackup::QUEUED)->exists()
                    || app(ScheduledFullBackups::class)->due($now) !== null,
                self::RESTORE_TEST => RestoreTest::where('status', RestoreTest::QUEUED)->exists()
                    || app(RestoreTests::class)->due($now) !== null,
                default => false,
            };
        } catch (\Throwable) {
            return false;   // no database (a migration still to run): nothing waits here, SchemaGate says why
        }
    }

    /**
     * Z47: the advice added to a job's failure banner when its last two runs were both cut off (the server switched off
     * or asleep before they finished, e.g. shut down every evening at the job's time); '' otherwise.
     *
     * @param Builder<\Illuminate\Database\Eloquent\Model> $finished the job's runs that ended (scheduled ones, failed or good)
     */
    public static function cutOffAdvice(Builder $finished): string
    {
        $errors = (clone $finished)->orderByDesc('id')->limit(2)->pluck('error');
        if ($errors->count() < 2 || $errors->contains(fn ($e) => ! str_starts_with((string) $e, self::CUT_OFF))) {
            return '';
        }

        return ' Διακόπηκε και η προηγούμενη φορά: μήπως ο διακομιστής κλείνει ή κοιμάται πριν τελειώσει; Ορίστε ώρα που ο '
            .'διακομιστής είναι ανοιχτός (Ρυθμίσεις → Αντίγραφα ασφαλείας) ή κλείνετέ τον αργότερα.';
    }
}

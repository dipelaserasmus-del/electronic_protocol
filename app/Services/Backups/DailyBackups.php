<?php

namespace App\Services\Backups;

use App\Models\Config;
use App\Models\DailyBackup;
use App\Support\SchedulerHeartbeat;
use App\Support\ScheduledJobs;
use App\Support\WorkingHours;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * R6p (owner, 2026-12-03): the daily backup. Off by default (setting dailyBackup). Every day at dailyBackupTime
 * (default 20:00, after the office closes) an archive of the day's protocols with their attachments is written to the administrator's folder or the app's own (BackupDestination).
 *
 * The scheduler container runs `backups:daily` every minute; it does something only when a backup is due. Each run
 * covers the changes since the previous good run (window_from = its window_to), so nothing is lost: not what was
 * registered after the backup's time, not the days the server was off (each missed day gets its own archive when the
 * server is on again, up to MAX_CATCH_UP days; older changes go into the first of them), not a day that failed (its
 * changes go into the next good run). A failure is tried again after RETRY_MINUTES, at most MAX_TRIES times a day.
 * Z26 (owner, 2026-12-09): never during the working hours (App\Support\WorkingHours): a backup due or missed then is
 * made when they end.
 */
final class DailyBackups
{
    public const DEFAULT_TIME = '20:00';

    public const DEFAULT_KEEP_DAYS = 90;

    public const MAX_CATCH_UP = 31;

    public const MAX_TRIES = 3;

    public const RETRY_MINUTES = 30;

    /** A backup not made this long after its time shows a warning to the administrators (is the scheduler running?) */
    public const OVERDUE_MINUTES = 120;

    /** A run still «running» after this long was cut off (server switched off, process killed) */
    public const STALE_MINUTES = 120;

    public function __construct(private DailyArchive $archive, private BackupNotifier $notifier) {}

    public static function enabled(): bool
    {
        return (string) Config::getConfigValueOf('dailyBackup') === '1';
    }

    /** @return array<string, string> the times offered: every half hour from 12:00 to 23:30 */
    public static function times(): array
    {
        $times = [];
        for ($m = 12 * 60; $m < 24 * 60; $m += 30) {
            $t = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
            $times[$t] = $t;
        }

        return $times;
    }

    public static function time(): string
    {
        $t = (string) Config::getConfigValueOf('dailyBackupTime');

        return isset(self::times()[$t]) ? $t : self::DEFAULT_TIME;
    }

    public static function keepDays(): int
    {
        $v = trim((string) Config::getConfigValueOf('dailyBackupKeepDays'));

        return $v === '' ? self::DEFAULT_KEEP_DAYS : max(0, (int) $v);
    }

    /** The moment of $day's backup */
    public static function scheduledAt(CarbonImmutable $day): CarbonImmutable
    {
        [$h, $m] = array_map('intval', explode(':', self::time()));

        return $day->startOfDay()->setTime($h, $m);
    }

    /** The latest backup time that has passed */
    public static function latestDue(CarbonImmutable $now): CarbonImmutable
    {
        $today = self::scheduledAt($now);

        return $now->greaterThanOrEqualTo($today) ? $today : self::scheduledAt($now->subDay());
    }

    /** When the daily backup was turned on (dailyBackupSince), or null */
    public static function since(): ?CarbonImmutable
    {
        $since = Config::getConfigValueOf('dailyBackupSince');

        return $since ? CarbonImmutable::parse($since) : null;
    }

    /**
     * Where the next run starts: the last good run's end; before the first good one, the start of the day it was turned
     * on (review of R6p: a first day that failed or was missed is not left out); null: the start of the run's own day.
     */
    public static function nextFrom(): ?CarbonImmutable
    {
        return self::lastCutoff() ?? self::since()?->startOfDay();
    }

    /** Where the last good run ended (the next one starts there), or null before the first */
    public static function lastCutoff(): ?CarbonImmutable
    {
        $last = DailyBackup::where('status', DailyBackup::OK)->max('window_to');

        return $last ? CarbonImmutable::parse($last) : null;
    }

    /**
     * The backup times due now, oldest first: every day's time since the last good run (before the first good run:
     * since the setting was turned on), at most MAX_CATCH_UP; never a time before it was turned on. A time that failed
     * MAX_TRIES times is left (its changes go into the next one);
     * a time that failed less than RETRY_MINUTES ago waits.
     *
     * @return list<CarbonImmutable>
     */
    public function due(CarbonImmutable $now): array
    {
        $latest = self::latestDue($now);
        // review of R6p: before the first good run, every time since it was turned on (days missed or failed then too)
        $last = self::lastCutoff() ?? self::since();
        $times = [];
        if ($last === null) {
            $times[] = $latest;
        } else {
            for ($t = $latest; $t->greaterThan($last) && count($times) < self::MAX_CATCH_UP; $t = self::scheduledAt($t->subDay())) {
                array_unshift($times, $t);
            }
        }

        // the first one is the first time after the setting was turned on (not yesterday's, made at once)
        $since = self::since();

        return array_values(array_filter($times, function (CarbonImmutable $t) use ($now, $since) {
            if ($since !== null && $t->lessThan($since)) {
                return false;
            }
            $failed = DailyBackup::where('status', DailyBackup::FAILED)->where('window_to', $t)->where('kind', '!=', 'manual');
            if ((clone $failed)->count() >= self::MAX_TRIES) {
                return false;
            }
            $lastFail = (clone $failed)->max('finished_at');

            return $lastFail === null || CarbonImmutable::parse($lastFail)->addMinutes(self::RETRY_MINUTES)->lessThanOrEqualTo($now);
        }));
    }

    /**
     * The scheduler's call (every minute): the due backups, one e-mail for them all, then the old archives removed.
     *
     * @return list<DailyBackup> the runs made (none when nothing was due or another run holds the lock)
     */
    public function runDue(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        if (! self::enabled() || WorkingHours::holds($now)) {
            return [];
        }

        // Z47: in its turn, never while another scheduled job runs (ScheduledJobs); first in the order
        return ScheduledJobs::run(ScheduledJobs::DAILY_BACKUP, fn () => $this->runDueNow($now), $now) ?? [];
    }

    /** @return list<DailyBackup> */
    private function runDueNow(CarbonImmutable $now): array
    {
        $lock = Cache::lock('daily-backup', self::STALE_MINUTES * 60);
        if (! $lock->get()) {
            return [];
        }
        try {
            $this->closeStale($now);
            $due = $this->due($now);
            if ($due === []) {
                return [];
            }
            $runs = [];
            $late = end($due)->addMinutes(15)->lessThan($now);   // the server was off at the time
            foreach ($due as $i => $t) {
                $kind = ($late || $i < count($due) - 1) ? 'catch-up' : 'scheduled';
                $runs[] = $this->run($t, $kind, null);
            }
            $this->notifier->send($runs);
            $this->prune($now);

            return $runs;
        } finally {
            $lock->release();
        }
    }

    /**
     * «Αντίγραφο τώρα» on the backups page: today's changes since the last good run, up to now. The day's scheduled
     * run still follows at its time, for what changes after this.
     */
    public function runNow(?int $userId): ?DailyBackup
    {
        $lock = Cache::lock('daily-backup', self::STALE_MINUTES * 60);
        if (! $lock->get()) {
            return null;
        }
        try {
            $run = $this->run(CarbonImmutable::now()->startOfSecond(), 'manual', $userId);
            $this->notifier->send([$run]);

            return $run;
        } finally {
            $lock->release();
        }
    }

    private function run(CarbonImmutable $to, string $kind, ?int $userId): DailyBackup
    {
        $from = self::nextFrom();
        if ($from !== null && $from->greaterThanOrEqualTo($to)) {
            $from = null;   // a manual run after the day's time: only this day's
        }
        $day = $to->startOfDay();
        // Z52 (Codex review R06): each window starts just after the previous good run's end (a change at that moment is
        // in that run). The first one starts at midnight of the day the backups were turned on, which belongs to it: a
        // change at exactly 00:00:00 was left out of every backup. Its query starts a second before (the stored window
        // still says 00:00); a manual run after the day's time ($from null) already did
        $since = $from !== null && self::lastCutoff() === null ? $from->subSecond() : $from;
        $run = DailyBackup::create([
            'day' => $day, 'kind' => $kind, 'status' => DailyBackup::RUNNING, 'window_from' => $from, 'window_to' => $to,
            'started_at' => CarbonImmutable::now(), 'user_id' => $userId,
        ]);
        $name = $this->name($to);
        $chosen = BackupDestination::chosen();
        $errors = [];
        foreach (array_filter([$chosen, BackupDestination::defaultPath()]) as $dir) {
            try {
                $problem = $dir === $chosen ? BackupDestination::problem($dir) : null;
                if ($problem !== null) {
                    throw new \RuntimeException($problem);
                }
                $stats = $this->archive->write($dir, $name, $day, $since, $to);
                $run->fill($stats + ['archive' => $name, 'directory' => $dir, 'fell_back' => $errors !== []]);
                break;
            } catch (\Throwable $e) {
                $errors[] = ($dir === $chosen ? 'Φάκελος '.$dir.': ' : '').$e->getMessage();
                Log::error('Daily backup failed', ['dir' => $dir, 'error' => $e->getMessage()]);
            }
        }
        $run->status = $run->archive ? DailyBackup::OK : DailyBackup::FAILED;
        // written to the app's folder because the chosen one failed: a good backup, but the administrators are told
        $run->error = $errors === [] ? null : implode("\n", $errors).($run->archive ? "\nΓράφτηκε στον φάκελο της εφαρμογής: ".$run->directory : '');
        $run->finished_at = CarbonImmutable::now();
        $run->save();

        return $run;
    }

    /** daily-<day>_<HHMM>.zip (R6z: imerisio-… before); a second run of the same minute gets -2, -3 … */
    private function name(CarbonImmutable $to): string
    {
        $base = 'daily-'.$to->format('Y-m-d_Hi');
        $name = $base.'.zip';
        for ($i = 2; DailyBackup::where('archive', $name)->exists(); $i++) {
            $name = $base.'-'.$i.'.zip';
        }

        return $name;
    }

    /** Runs cut off (the server switched off while writing) are recorded as failed */
    private function closeStale(CarbonImmutable $now): void
    {
        DailyBackup::where('status', DailyBackup::RUNNING)->where('started_at', '<', $now->subMinutes(self::STALE_MINUTES))
            ->update(['status' => DailyBackup::FAILED, 'finished_at' => $now, 'error' => 'Διακόπηκε πριν ολοκληρωθεί (π.χ. κλείσιμο του διακομιστή).']);
    }

    /** Archives older than dailyBackupKeepDays are deleted (0: kept for ever); the row stays, as the day's record */
    public function prune(CarbonImmutable $now): int
    {
        $days = self::keepDays();
        if ($days === 0) {
            return 0;
        }
        $removed = 0;
        DailyBackup::whereNotNull('archive')->where('day', '<', $now->startOfDay()->subDays($days))->get()
            ->each(function (DailyBackup $run) use (&$removed) {
                // review of R6p: a folder that is not there now (disk unplugged) or a file that cannot be deleted keeps
                // its row's name: tried again after the next backup, still downloadable meanwhile
                if (! is_dir((string) $run->directory)) {
                    return;
                }
                if (! $run->deleteArchive()) {
                    return;
                }
                $run->update(['archive' => null]);
                $removed++;
            });

        return $removed;
    }

    /**
     * The banner for administrators (null: none): the last run failed and nobody closed the message, or the backup
     * of a past time was not made at all (the scheduler is not running?).
     *
     * @return array{type: string, message: string, id: ?int}|null
     */
    public static function alert(?CarbonImmutable $now = null): ?array
    {
        if (! self::enabled()) {
            return null;
        }
        $now ??= CarbonImmutable::now();
        $last = DailyBackup::where('status', '!=', DailyBackup::RUNNING)->orderByDesc('id')->first();
        if ($last && $last->status === DailyBackup::FAILED && $last->alert_seen_at === null) {
            return ['type' => 'danger', 'id' => $last->id,
                'message' => 'Το αντίγραφο ασφαλείας της '.$last->day->format('d/m/Y').' απέτυχε: '.strtok((string) $last->error, "\n")
                    .ScheduledJobs::cutOffAdvice(DailyBackup::where('status', '!=', DailyBackup::RUNNING))];   // Z47
        }
        if ($last && $last->status === DailyBackup::OK && $last->missing_files > 0 && $last->alert_seen_at === null) {
            // review of R6p: an archive without some of its files is not a complete backup
            return ['type' => 'warning', 'id' => $last->id,
                'message' => 'Στο αντίγραφο ασφαλείας της '.$last->day->format('d/m/Y').' λείπουν '.$last->missing_files
                    .' συνημμένα: δεν βρέθηκαν στον δίσκο του διακομιστή (τα ονόματά τους είναι στο αρχείο CSV).'];
        }
        if ($last && $last->status === DailyBackup::OK && $last->fell_back && $last->alert_seen_at === null) {
            return ['type' => 'warning', 'id' => $last->id,
                'message' => 'Το αντίγραφο ασφαλείας της '.$last->day->format('d/m/Y').' δεν γράφτηκε στον φάκελο που ορίσατε, '
                    .'μόνο στον φάκελο της εφαρμογής: '.strtok((string) $last->error, "\n")];
        }
        $expected = self::latestDue($now->subMinutes(self::OVERDUE_MINUTES));
        $since = Config::getConfigValueOf('dailyBackupSince');
        // Z26: with the scheduler running, one that waits for the end of the working hours is not «not made»; Z47: nor one
        // that waits for another scheduled job to finish (a long full backup)
        if ($since && $expected->greaterThan(CarbonImmutable::parse($since))
            && ! (SchedulerHeartbeat::alive() && (WorkingHours::holds($now) || ScheduledJobs::busy()))
            && ! DailyBackup::where('window_to', '>=', $expected)->exists()) {
            return ['type' => 'warning', 'id' => null,
                'message' => 'Δεν έγινε το αντίγραφο ασφαλείας της '.$expected->format('d/m/Y H:i').'. Ελέγξτε ότι λειτουργεί '
                    .'το δοχείο «scheduler» (docker compose ps).'];
        }

        return null;
    }
}

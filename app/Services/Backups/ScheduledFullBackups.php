<?php

namespace App\Services\Backups;

use App\Models\Config;
use App\Models\DailyBackup;
use App\Models\FullBackup;
use App\Models\YearArchive;
use App\Support\SchedulerHeartbeat;
use App\Support\ScheduledJobs;
use App\Support\WorkingHours;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * R6r (owner, 2026-12-04): scheduled full backups and their tiered retention.
 *
 * Off by default (setting fullBackup). Every day at fullBackupTime (default 21:00, an hour after the daily backup) a full
 * backup is asked for; the scheduler's `backups:full` makes it (FullBackups::work()). A server off at that time makes
 * one when it is on again (one is enough: each full backup holds everything); a failure is tried again after
 * RETRY_MINUTES, at most MAX_TRIES times.
 * Z26 (owner, 2026-12-09): never during the working hours (App\Support\WorkingHours): a backup due or missed then waits
 * until they end; and a missed one is not made up when the next scheduled one comes within CATCH_UP_SKIP_HOURS (the
 * server back on in the morning: tonight's covers it), so the HDD is not read through twice in one evening; Z48: only when
 * that next one is outside the working hours, so it really starts at its time.
 *
 * Kept (owner's choice): the newest backup of each of the last 7 days, 4 weeks, 12 months, and of every year for ever
 * (numbers in Ρυθμίσεις). A backup may count for several tiers; one no tier needs is deleted after the next scheduled
 * backup, then the store's files no backup needs. The periods counted are those that have a backup, so days the server
 * was off do not push older backups out. Manual backups are not touched: an administrator deletes them.
 * The page shows how much the backups take; the drives' free space is HostDisks' (P21, revising 2026-12-04).
 */
final class ScheduledFullBackups
{
    public const DEFAULT_TIME = '21:00';

    /** tier => [date format of its period, default count (null: for ever), setting] */
    public const TIERS = [
        'daily' => ['Y-m-d', 7, 'fullKeepDaily'],
        'weekly' => ['o-W', 4, 'fullKeepWeekly'],
        'monthly' => ['Y-m', 12, 'fullKeepMonthly'],
        'yearly' => ['Y', null, 'fullKeepYearly'],
    ];

    public const LABELS = ['daily' => 'Ημερήσια', 'weekly' => 'Εβδομαδιαία', 'monthly' => 'Μηνιαία', 'yearly' => 'Ετήσια'];

    public const SCHEDULED = ['scheduled', 'catch-up'];

    public const MAX_TRIES = 3;

    public const RETRY_MINUTES = 30;

    /** Z26: a missed backup is left to the next scheduled one when that comes within this many hours */
    public const CATCH_UP_SKIP_HOURS = 12;

    /** A scheduled backup not even asked for this long after its time: the scheduler is not running */
    public const OVERDUE_MINUTES = 120;

    public function __construct(private FullBackups $backups, private YearArchives $years) {}

    public static function enabled(): bool
    {
        return (string) Config::getConfigValueOf('fullBackup') === '1';
    }

    public static function time(): string
    {
        $t = (string) Config::getConfigValueOf('fullBackupTime');

        return isset(DailyBackups::times()[$t]) ? $t : self::DEFAULT_TIME;
    }

    public static function since(): ?CarbonImmutable
    {
        $since = Config::getConfigValueOf('fullBackupSince');

        return $since ? CarbonImmutable::parse($since) : null;
    }

    /** @return array<string, ?int> tier => how many periods are kept (null: for ever) */
    public static function keep(): array
    {
        $keep = [];
        foreach (self::TIERS as $tier => [, $default, $setting]) {
            $v = trim((string) Config::getConfigValueOf($setting));
            $keep[$tier] = $v === '' ? $default : max(1, (int) $v);
        }

        return $keep;
    }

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

    /** Z26: the next backup time after $now */
    public static function nextAt(CarbonImmutable $now): CarbonImmutable
    {
        $today = self::scheduledAt($now);

        return $today->greaterThan($now) ? $today : self::scheduledAt($now->addDay());
    }

    /**
     * Z26: a missed backup waits for the next scheduled one, which comes soon (see CATCH_UP_SKIP_HOURS).
     * Z48 (Codex review R01): only when that one can start at its time. A backup time inside the working hours is held
     * until they end, and then it is a missed backup itself: with hours that end within CATCH_UP_SKIP_HOURS before the
     * backup time (e.g. 11:00–00:30 with the backup at 12:00) each one waited for the next, none was made, and the
     * banner, asking the same question, said nothing.
     */
    public static function leftToNext(CarbonImmutable $now): bool
    {
        $next = self::nextAt($now);

        return $next->lessThanOrEqualTo($now->addHours(self::CATCH_UP_SKIP_HOURS)) && ! WorkingHours::holds($next);
    }

    /**
     * The backup time a scheduled backup was made for (a late one: the time it made up for). Kept when it is asked for
     * (review of R6r: recalculated from the setting, a later time moved old backups to the day before); older rows
     * without it fall back to the time setting.
     */
    public static function coveredAt(FullBackup $b): CarbonImmutable
    {
        return $b->covered_at ?? self::latestDue($b->requested_at);
    }

    /** The kind of the backup to ask for now («scheduled», or «catch-up» when made up for a time long past), or null */
    public function due(CarbonImmutable $now): ?string
    {
        $since = self::since();
        if (! self::enabled() || $since === null) {
            return null;
        }
        $latest = self::latestDue($now);
        if ($latest->lessThan($since)) {
            return null;
        }
        $made = FullBackup::whereIn('kind', self::SCHEDULED)->where('requested_at', '>=', $latest);
        // R6t: one cancelled by an administrator counts as done for its time (not asked for again every minute)
        if ((clone $made)->whereIn('status', [FullBackup::QUEUED, FullBackup::RUNNING, FullBackup::OK, FullBackup::CANCELLED])->exists()) {
            return null;
        }
        $failed = (clone $made)->where('status', FullBackup::FAILED);
        if ((clone $failed)->count() >= self::MAX_TRIES) {
            return null;
        }
        $lastFail = (clone $failed)->max('finished_at');
        if ($lastFail !== null && CarbonImmutable::parse($lastFail)->addMinutes(self::RETRY_MINUTES)->greaterThan($now)) {
            return null;
        }

        if (! $latest->addMinutes(15)->lessThan($now)) {
            return 'scheduled';
        }

        // Z26: a retry of tonight's that failed is made; one missed while the server was off is left to the next
        // scheduled one when that comes soon
        return (clone $failed)->exists() || ! self::leftToNext($now) ? 'catch-up' : null;
    }

    /**
     * The scheduler's minute (`backups:full`): asks for the scheduled backup when due (Z26: not during the working hours),
     * makes what waits, then, after a good scheduled one, applies the tiers and makes the year archives due.
     *
     * @return list<FullBackup> the backups made or checked
     */
    public function run(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        if (! WorkingHours::holds($now) && ($kind = $this->due($now)) !== null) {
            $this->backups->request(null, $kind, self::latestDue($now));
        }
        // Z47: made in its turn (after a daily backup that waits or runs; ScheduledJobs), with the tiers' clean-up and the
        // year archive after it; asked for above at once, so the page shows it waiting
        return ScheduledJobs::run(ScheduledJobs::FULL_BACKUP, function (): array {
            $done = $this->backups->work();
            $good = collect($done)->first(fn (FullBackup $b) => $b->status === FullBackup::OK && in_array($b->kind, self::SCHEDULED, true)
                && $b->wasChanged('status'));
            if ($good !== null) {
                $this->prune();
                $this->years->makeDue($good);
            }

            return $done;
        }, $now) ?? [];
    }

    /**
     * Which tiers each good scheduled backup counts for: per tier the newest backup of each of its last N periods that
     * have one.
     *
     * @param  Collection<int, FullBackup>  $backups
     * @return array<int, list<string>> backup id => its tiers (a backup missing here is kept by none)
     */
    public static function tiersOf(Collection $backups, ?array $keep = null): array
    {
        $keep ??= self::keep();
        $sorted = $backups->sortByDesc(fn (FullBackup $b) => [self::coveredAt($b)->timestamp, $b->id])->values();
        $marks = [];
        foreach (self::TIERS as $tier => [$format]) {
            $seen = [];
            foreach ($sorted as $b) {
                $period = self::coveredAt($b)->format($format);
                if (isset($seen[$period])) {
                    continue;
                }
                if ($keep[$tier] !== null && count($seen) >= $keep[$tier]) {
                    break;
                }
                $seen[$period] = true;
                $marks[$b->id][] = $tier;
            }
        }

        return $marks;
    }

    /**
     * The good scheduled backups the tiers choose from. Review of R6r: not one whose check found damage, so a known
     * unrestorable backup never wins a period over a good one; such a backup is not pruned either: it stays listed, with
     * its failed check, until an administrator deletes it.
     *
     * @return Collection<int, FullBackup>
     */
    public static function kept(): Collection
    {
        return FullBackup::where('status', FullBackup::OK)->whereIn('kind', self::SCHEDULED)
            ->where(fn ($q) => $q->whereNull('verify_status')->orWhere('verify_status', '!=', FullBackup::FAILED))->get();
    }

    /**
     * The scheduled backups no tier keeps are deleted, then the store cleaned once. Manual backups stay.
     *
     * @return int how many were deleted
     */
    public function prune(): int
    {
        // review of R6r: all of it under the backups' lock, so the store is never cleaned while a backup is written
        return (int) $this->backups->exclusively(function () {
            $backups = self::kept();
            $marks = self::tiersOf($backups);
            $deleted = 0;
            $roots = [];
            foreach ($backups as $b) {
                if (! isset($marks[$b->id]) && $this->backups->delete($b, collect: false, locked: true) === null) {
                    $deleted++;
                    $roots[(string) $b->directory] = true;
                }
            }
            foreach (array_keys($roots) as $root) {
                if ($root !== '' && is_dir($root) && $this->backups->collect($root) !== null) {
                    FullBackup::where('status', FullBackup::OK)->where('directory', $root)->orderByDesc('id')->first()
                        ?->update(['store_bytes' => (new FileStore($root))->bytes()]);
                }
            }

            return $deleted;
        });
    }

    /**
     * The report of the page: one row per tier, one cell per period, newest first.
     * A cell: ok (a good backup is kept for it), missing (due, none), before (before it was turned on), pending (not due yet).
     *
     * Z57: $absent, the ids of backups not on the disk (BackupPresence): they count for no period.
     *
     * @param  list<int>  $absent
     * @return array<string, list<array{label: string, state: string, title: string}>>
     */
    public static function report(?CarbonImmutable $now = null, array $absent = []): array
    {
        $now ??= CarbonImmutable::now();
        $since = self::since();
        // all good scheduled ones, also those whose check failed (shown as ⚠), not only the tiers' candidates
        $backups = FullBackup::where('status', FullBackup::OK)->whereIn('kind', self::SCHEDULED)->whereNotIn('id', $absent)->get();
        $keep = self::keep();
        $months = ['', 'Ιαν', 'Φεβ', 'Μαρ', 'Απρ', 'Μαΐ', 'Ιουν', 'Ιουλ', 'Αυγ', 'Σεπ', 'Οκτ', 'Νοε', 'Δεκ'];
        $cell = function (CarbonImmutable $from, CarbonImmutable $to, string $label) use ($now, $since, $backups): array {
            // the backups made for a time in [from, to)
            $in = $backups->filter(fn (FullBackup $b) => self::coveredAt($b)->greaterThanOrEqualTo($from) && self::coveredAt($b)->lessThan($to))
                ->sortByDesc(fn (FullBackup $b) => $b->id);
            $last = $in->first();
            if ($last !== null) {
                $title = 'Ολοκληρώθηκε '.$last->finished_at->format('d/m/Y H:i')
                    .($last->verify_status === FullBackup::OK ? ' · έλεγχος εντάξει' : ($last->verify_status === FullBackup::FAILED ? ' · ο έλεγχος βρήκε προβλήματα' : ''));

                return ['label' => $label, 'state' => $last->verify_status === FullBackup::FAILED ? 'damaged' : 'ok', 'title' => $title];
            }
            // a period whose last backup time is still ahead (today before its time, this week, month, year) is not over
            $lastDue = self::scheduledAt($to->subDay());
            if ($lastDue->greaterThan($now)) {
                return ['label' => $label, 'state' => 'pending', 'title' => 'Δεν έχει έρθει ακόμη η ώρα του'];
            }
            if ($since === null || $lastDue->lessThan($since)) {
                return ['label' => $label, 'state' => 'before', 'title' => 'Πριν ενεργοποιηθεί το προγραμματισμένο αντίγραφο'];
            }

            return ['label' => $label, 'state' => 'missing', 'title' => 'Δεν έγινε ή δεν κρατήθηκε αντίγραφο για αυτό το διάστημα'];
        };
        $rows = [];
        for ($i = 0, $d = $now->startOfDay(); $i < ($keep['daily'] ?? 7); $i++, $d = $d->subDay()) {
            $rows['daily'][] = $cell($d, $d->addDay(), $d->format('d/m'));
        }
        for ($i = 0, $w = $now->startOfWeek(); $i < ($keep['weekly'] ?? 4); $i++, $w = $w->subWeek()) {
            $rows['weekly'][] = $cell($w, $w->addWeek(), 'εβδ. '.$w->isoWeek());
        }
        for ($i = 0, $m = $now->startOfMonth(); $i < ($keep['monthly'] ?? 12); $i++, $m = $m->subMonthNoOverflow()) {
            $rows['monthly'][] = $cell($m, $m->addMonthNoOverflow(), $months[$m->month].' '.$m->format('y'));
        }
        $first = min($since?->year ?? $now->year, (int) ($backups->min(fn (FullBackup $b) => self::coveredAt($b)->year) ?? $now->year));
        for ($y = $now->year; $y >= max($first, $now->year - (($keep['yearly'] ?? 10) - 1)); $y--) {
            $start = CarbonImmutable::create($y, 1, 1, 0, 0, 0, $now->timezone);
            $rows['yearly'][] = $cell($start, $start->addYear(), (string) $y);
        }

        return $rows;
    }

    /**
     * How much the backups take (the drives' free space: HostDisks, P21).
     *
     * Z57: $absent (BackupPresence::check()): the backups not on the disk count nothing; a folder of full backups
     * that is not available, not its store either.
     *
     * @param  array{full?: array<int, string>, daily?: array<int, string>, years?: array<int, string>}  $absent
     * @return array{full: int, years: int, daily: int, total: int, full_dir: string}
     */
    public static function space(array $absent = []): array
    {
        $root = BackupDestination::fullRoot();
        $gone = fn (string $kind) => array_keys($absent[$kind] ?? []);
        $ok = fn () => FullBackup::where('status', FullBackup::OK);
        $full = (int) $ok()->whereNotIn('id', $gone('full'))->sum('database_bytes');
        // review of R6r: every folder that still holds full backups (the setting may have changed), each store once.
        // Review of Z57: the store is shared and a copy deleted by hand leaves it, so a folder that is there counts the
        // size measured last (also by a backup now missing); a folder not available, nothing.
        $unreachable = array_keys(array_filter($absent['full'] ?? [], fn ($s) => $s === BackupPresence::UNREACHABLE));
        $offline = $ok()->whereIn('id', $unreachable)->distinct()->pluck('directory')->all();
        foreach ($ok()->whereNotNull('directory')->distinct()->pluck('directory') as $dir) {
            if (! in_array($dir, $offline, true)) {
                $full += (int) $ok()->where('directory', $dir)->orderByDesc('id')->value('store_bytes');
            }
        }
        $years = (int) YearArchive::where('status', YearArchive::OK)->whereNotNull('file')->whereNotIn('id', $gone('years'))->sum('size');
        $daily = (int) DailyBackup::whereNotNull('archive')->whereNotIn('id', $gone('daily'))->sum('size');

        return ['full' => $full, 'years' => $years, 'daily' => $daily, 'total' => $full + $years + $daily, 'full_dir' => $root];
    }

    /**
     * The banner (after the failures FullBackups::alert() shows): a scheduled backup not even asked for long after its
     * time (the scheduler is not running), or a year archive that failed.
     *
     * @return array{type: string, message: string, id: ?int, kind: string}|null
     */
    public static function alert(?CarbonImmutable $now = null): ?array
    {
        $now ??= CarbonImmutable::now();
        $failed = YearArchive::where('status', YearArchive::FAILED)->whereNull('alert_seen_at')->orderByDesc('id')->first();
        if ($failed) {
            return ['type' => 'danger', 'id' => $failed->id, 'kind' => 'year',
                'message' => 'Το αρχείο του έτους '.$failed->year.' δεν δημιουργήθηκε: '.strtok((string) $failed->error, "\n")];
        }
        if (! self::enabled() || ($since = self::since()) === null) {
            return null;
        }
        $expected = self::latestDue($now->subMinutes(self::OVERDUE_MINUTES));
        // Z26: with the scheduler running, a backup that waits for the end of the working hours or for the next scheduled
        // one is not «not made»
        $waits = SchedulerHeartbeat::alive() && (WorkingHours::holds($now) || self::leftToNext($now));
        if ($expected->greaterThan($since) && ! $waits
            && ! FullBackup::whereIn('kind', self::SCHEDULED)->where('requested_at', '>=', $expected)->exists()) {
            return ['type' => 'warning', 'id' => null, 'kind' => 'full',
                'message' => 'Δεν έγινε το πλήρες αντίγραφο ασφαλείας της '.$expected->format('d/m/Y H:i').'. Ελέγξτε ότι λειτουργεί '
                    .'το δοχείο «scheduler» (docker compose ps).'];
        }

        return null;
    }
}

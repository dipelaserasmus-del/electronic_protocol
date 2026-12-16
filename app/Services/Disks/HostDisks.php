<?php

namespace App\Services\Disks;

use App\Models\Config;
use App\Models\DailyBackup;
use App\Models\FullBackup;
use App\Services\Backups\BackupDestination;
use App\Services\Backups\ScheduledFullBackups;
use App\Support\FileBadge;
use App\Support\SchedulerHeartbeat;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * P21 (owner, 2026-12-16): the drives' real free space, on «Αντίγραφα ασφαλείας» and in a banner for the administrators.
 *
 * The containers cannot measure it (on Windows the code folder is on Ubuntu's virtual disk, whose size is its 1 TB
 * maximum), so `./ops.sh disk-report` measures it on the server, from the user's cron, into storage/conf/host-disks.json
 * (format 1: measured_at, host, drives[] with name, mount, size, free, holds ⊆ database, files, offsite, archive).
 *
 * The limits (owner, question 23: «go with your suggestion»): a warning below diskWarnPercent (20 %) free, red below
 * diskDangerPercent (10 %), and also, «compensated» for the application's size, when a drive has less than the room the
 * application needs there (needed()); red below half of it. The forecast: the growth per day over the last 30 days,
 * of the drive's free space and of the application's own size on it, the shorter time shown, always as an estimate
 * («they should not rely solely on this prediction»).
 */
final class HostDisks
{
    public const FILE = 'conf/host-disks.json';

    /** Older than this while the scheduler runs: the cron job stopped (it measures every 30 minutes) */
    public const STALE_MINUTES = 120;

    public const DEFAULT_WARN = 20;

    public const DEFAULT_DANGER = 10;

    /** The forecast: over these days, from at least MIN_DAYS of figures */
    public const WINDOW_DAYS = 30;

    public const MIN_DAYS = 7;

    /** A forecast under this many days is a banner */
    public const ALERT_DAYS = 30;

    /** History kept (rows a day) */
    public const KEEP_DAYS = 400;

    public const ROLES = ['database', 'files', 'offsite', 'archive'];

    /** Where the containers see each role's folder (docker-compose.yml) */
    private const MOUNTS = ['offsite' => '/mnt/offsite', 'archive' => '/mnt/archive'];

    /** For the tests: another file than the server's report */
    public static ?string $file = null;

    public static function path(): string
    {
        return self::$file ?? storage_path(self::FILE);
    }

    /**
     * The server's report: null when there is none, ['broken' => true] when it cannot be read, else the report with
     * measured_at as a date.
     *
     * @return array{broken?: bool, measured_at?: CarbonImmutable, host?: string, drives?: list<array{name: string, mount: string, size: int, free: int, holds: list<string>}>}|null
     */
    public static function report(): ?array
    {
        $file = self::path();
        if (! is_file($file)) {
            return null;
        }
        $raw = @file_get_contents($file, false, null, 0, 65536);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (! is_array($data) || ($data['format'] ?? null) !== 1 || ! is_string($data['measured_at'] ?? null) || ! is_array($data['drives'] ?? null)) {
            return ['broken' => true];
        }
        try {
            $at = CarbonImmutable::parse($data['measured_at'])->setTimezone(config('app.timezone'));
        } catch (Throwable) {
            return ['broken' => true];
        }
        $drives = [];
        foreach ($data['drives'] as $d) {
            if (! is_array($d) || ! is_string($d['name'] ?? null) || $d['name'] === '' || mb_strlen($d['name']) > 191
                || ! is_int($d['size'] ?? null) || ! is_int($d['free'] ?? null) || $d['size'] <= 0 || $d['free'] < 0 || $d['free'] > $d['size']
                || ! is_array($d['holds'] ?? null)) {
                return ['broken' => true];
            }
            $drives[] = ['name' => $d['name'], 'mount' => is_string($d['mount'] ?? null) ? $d['mount'] : $d['name'],
                'size' => $d['size'], 'free' => $d['free'],
                'holds' => array_values(array_intersect(self::ROLES, array_filter($d['holds'], 'is_string')))];
        }

        return ['measured_at' => $at, 'host' => ($data['host'] ?? '') === 'wsl' ? 'wsl' : 'linux', 'drives' => $drives];
    }

    /** Measured within STALE_MINUTES */
    public static function fresh(?array $report, ?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();

        return isset($report['measured_at']) && $report['measured_at']->greaterThan($now->subMinutes(self::STALE_MINUTES));
    }

    /** Old while the scheduler runs: the server's cron job stopped (a server that was off is not an alarm) */
    public static function stale(?array $report, ?CarbonImmutable $now = null): bool
    {
        return isset($report['measured_at']) && ! self::fresh($report, $now) && SchedulerHeartbeat::alive();
    }

    /** The role of a folder as the containers see it: the backups' folder, the archive, or the application's own */
    public static function roleOf(string $path): string
    {
        foreach (self::MOUNTS as $role => $mount) {
            if ($path === $mount || str_starts_with($path, $mount.'/')) {
                return $role;
            }
        }

        return 'files';
    }

    /**
     * The free space of the drive that holds a folder, from a fresh report; null without one (the caller measures as
     * before). InboxSync and FullExports: on Windows disk_free_space() measures Ubuntu's virtual disk, not the drive.
     */
    public static function freeFor(string $path): ?int
    {
        $report = self::report();
        if (! self::fresh($report)) {
            return null;
        }
        $role = self::roleOf($path);
        foreach ($report['drives'] as $d) {
            if (in_array($role, $d['holds'], true)) {
                return $d['free'];
            }
        }

        return null;
    }

    /** Tests: the live free space of a path (default `disk_free_space`) */
    public static ?\Closure $liveFree = null;

    /**
     * The free space the application's own checks use (InboxSync, FullExports, YearPackages): the smaller of the live
     * measurement inside the container and the drive's free space in a fresh host report (review of P21: the report
     * may be 30 minutes old while a download fills the disk, so it only ever lowers the live value; on WSL the live
     * value is the growable WSL disk and the report's drive is the real limit). False when neither is known.
     */
    public static function free(string $path): int|float|false
    {
        $live = self::$liveFree !== null ? (self::$liveFree)($path) : @disk_free_space($path);
        $host = self::freeFor($path);
        if ($host === null) {
            return $live;
        }

        return $live === false ? $host : min($live, $host);
    }

    /**
     * The scheduler, hourly: today's row of each drive (from a fresh report) and of the application's size. Old rows go
     * after KEEP_DAYS.
     */
    public static function record(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $day = $now->toDateString();
        $report = self::report();
        $rows = 0;
        if (self::fresh($report, $now)) {
            foreach ($report['drives'] as $d) {
                DB::table('disk_space_days')->upsert([['day' => $day, 'drive' => $d['name'], 'size' => $d['size'], 'free' => $d['free']]],
                    ['day', 'drive'], ['size', 'free']);
                $rows++;
            }
        }
        $space = ScheduledFullBackups::space();
        DB::table('app_size_days')->upsert([['day' => $day, 'database_bytes' => self::databaseBytes(),
            'files_bytes' => (int) DB::table('attachments')->sum('size'), 'backups_bytes' => $space['total']]],
            ['day'], ['database_bytes', 'files_bytes', 'backups_bytes']);
        $old = $now->subDays(self::KEEP_DAYS)->toDateString();
        DB::table('disk_space_days')->where('day', '<', $old)->delete();
        DB::table('app_size_days')->where('day', '<', $old)->delete();

        return $rows;
    }

    public static function databaseBytes(): int
    {
        return (int) DB::selectOne('SELECT COALESCE(SUM(data_length + index_length), 0) AS b FROM information_schema.tables WHERE table_schema = DATABASE()')->b;
    }

    /** @return array{warn: int, danger: int} */
    public static function limits(): array
    {
        $warn = (int) Config::getConfigValueOf('diskWarnPercent');
        $danger = (int) Config::getConfigValueOf('diskDangerPercent');
        $warn = $warn >= 1 && $warn <= 90 ? $warn : self::DEFAULT_WARN;
        $danger = $danger >= 1 && $danger <= 90 ? $danger : self::DEFAULT_DANGER;

        return ['warn' => max($warn, $danger), 'danger' => min($warn, $danger)];
    }

    /**
     * The room the application needs on a drive that holds these roles: twice the database (a restore from the page
     * makes a safety backup, then loads the dump), a month of attachments, three of the latest full backups' own cost
     * (dump + new files) where they are written, three daily backups where those are.
     *
     * @param  list<string>  $holds
     * @return array{bytes: int, parts: list<string>}
     */
    public static function needed(array $holds, ?array $sizes = null): array
    {
        $sizes ??= self::sizes();
        $bytes = 0;
        $parts = [];
        if (in_array('database', $holds, true) && $sizes['database'] > 0) {
            $bytes += 2 * $sizes['database'];
            $parts[] = 'δύο φορές τη βάση δεδομένων';
        }
        if (in_array('files', $holds, true) && $sizes['files_per_day'] > 0) {
            $bytes += (int) round(30 * $sizes['files_per_day']);
            $parts[] = 'τα συνημμένα ενός μήνα';
        }
        if (in_array(self::roleOf(BackupDestination::fullRoot()), $holds, true) && $sizes['full_backup'] > 0) {
            $bytes += 3 * $sizes['full_backup'];
            $parts[] = 'τρία πλήρη αντίγραφα';
        }
        if (in_array(self::roleOf(BackupDestination::current()), $holds, true) && $sizes['daily_backup'] > 0) {
            $bytes += 3 * $sizes['daily_backup'];
            $parts[] = 'τρία ημερήσια αντίγραφα';
        }

        return ['bytes' => $bytes, 'parts' => $parts];
    }

    /** @return array{database: int, files_per_day: float, full_backup: int, daily_backup: int} */
    public static function sizes(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $latest = DB::table('app_size_days')->orderByDesc('day')->first();
        $full = FullBackup::where('status', FullBackup::OK)->orderByDesc('id')->first();

        return [
            'database' => $latest ? (int) $latest->database_bytes : 0,
            'files_per_day' => max(0.0, self::slope(self::appSeries('files_bytes', $now)) ?? 0.0),
            'full_backup' => $full ? (int) $full->database_bytes + (int) $full->new_bytes : 0,
            'daily_backup' => (int) DailyBackup::whereNotNull('archive')->orderByDesc('id')->value('size'),
        ];
    }

    /**
     * The bytes used per day by what a drive holds, over the last WINDOW_DAYS, in two ways: the drive's own free space
     * (everything, also other programs and the backups' retention) and the application's size on it. Null without
     * MIN_DAYS of figures.
     *
     * @param  list<string>  $holds
     * @return array{drive: ?float, app: ?float}
     */
    public static function rates(string $drive, array $holds, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $from = $now->subDays(self::WINDOW_DAYS - 1)->toDateString();
        $free = DB::table('disk_space_days')->where('drive', $drive)->where('day', '>=', $from)->orderBy('day')->pluck('free', 'day')->all();
        $freeSlope = self::slope(array_map('intval', $free));
        $app = null;
        $columns = [];
        if (in_array('database', $holds, true)) {
            $columns[] = 'database_bytes';
        }
        if (in_array('files', $holds, true)) {
            $columns[] = 'files_bytes';
        }
        if (in_array(self::roleOf(BackupDestination::fullRoot()), $holds, true)) {
            $columns[] = 'backups_bytes';
        }
        foreach ($columns as $column) {
            $s = self::slope(self::appSeries($column, $now));
            if ($s !== null) {
                $app = ($app ?? 0.0) + $s;
            }
        }

        return ['drive' => $freeSlope === null ? null : -$freeSlope, 'app' => $app];
    }

    /** @return array<string, int> day => bytes */
    private static function appSeries(string $column, CarbonImmutable $now): array
    {
        $from = $now->subDays(self::WINDOW_DAYS - 1)->toDateString();

        return array_map('intval', DB::table('app_size_days')->where('day', '>=', $from)->orderBy('day')->pluck($column, 'day')->all());
    }

    /**
     * The least-squares slope per day of a series keyed by date (Y-m-d): null with fewer than MIN_DAYS days, or less than
     * MIN_DAYS - 1 days between the first and the last.
     *
     * @param  array<string, int|float>  $series
     */
    public static function slope(array $series): ?float
    {
        if (count($series) < self::MIN_DAYS) {
            return null;
        }
        $points = [];
        $first = null;
        foreach ($series as $day => $value) {
            $t = CarbonImmutable::parse((string) $day)->startOfDay();
            $first ??= $t;
            $points[] = [$first->diffInDays($t), (float) $value];
        }
        $n = count($points);
        if ($points[$n - 1][0] < self::MIN_DAYS - 1) {
            return null;
        }
        $mx = array_sum(array_column($points, 0)) / $n;
        $my = array_sum(array_column($points, 1)) / $n;
        $sxx = $sxy = 0.0;
        foreach ($points as [$x, $y]) {
            $sxx += ($x - $mx) ** 2;
            $sxy += ($x - $mx) * ($y - $my);
        }

        return $sxx > 0 ? $sxy / $sxx : null;
    }

    /**
     * The days left at the faster of the two rates: null without figures, INF when nothing grows.
     *
     * @param  array{drive: ?float, app: ?float}  $rates
     */
    public static function daysLeft(int $free, array $rates): ?float
    {
        $known = array_filter($rates, fn ($r) => $r !== null);
        if ($known === []) {
            return null;
        }
        $rate = max($known);

        return $rate > 0 ? $free / $rate : INF;
    }

    /** «περίπου 25 ημέρες», «περίπου 4 μήνες», «περισσότερο από 2 χρόνια» */
    public static function forecastText(?float $days): string
    {
        if ($days === null) {
            return 'Δεν υπάρχουν ακόμη αρκετά στοιχεία (χρειάζονται '.self::MIN_DAYS.' ημέρες μετρήσεων).';
        }
        if (is_infinite($days)) {
            return 'Ο χώρος δεν μειώνεται με τον ρυθμό των τελευταίων εβδομάδων.';
        }
        if ($days < 1) {
            return 'περίπου μία ημέρα ή λιγότερο';
        }
        if ($days < 60) {
            $n = (int) floor($days);

            return 'περίπου '.$n.($n === 1 ? ' ημέρα' : ' ημέρες');
        }
        $months = (int) round($days / 30.4);
        if ($months > 24) {
            return 'περισσότερο από 2 χρόνια';
        }

        return 'περίπου '.$months.' μήνες';
    }

    /**
     * Every drive of the report, with its level and forecast, for the page and the banner.
     *
     * @return array{state: string, measured_at?: CarbonImmutable, stale?: bool, host?: string, drives?: list<array<string, mixed>>}
     */
    public static function overview(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $report = self::report();
        if ($report === null) {
            return ['state' => 'missing'];
        }
        if (! empty($report['broken'])) {
            return ['state' => 'broken'];
        }
        $limits = self::limits();
        $sizes = self::sizes($now);
        $drives = [];
        foreach ($report['drives'] as $d) {
            $pct = $d['free'] / $d['size'] * 100;
            $row = $d + ['percent' => $pct, 'labels' => self::labels($d['holds']), 'level' => 'ok', 'reason' => null, 'needed' => 0,
                'needed_parts' => [], 'days' => null, 'forecast' => null];
            if ($d['holds'] !== []) {
                $need = self::needed($d['holds'], $sizes);
                $row['needed'] = $need['bytes'];
                $row['needed_parts'] = $need['parts'];
                if ($pct < $limits['danger']) {
                    [$row['level'], $row['reason']] = ['danger', 'percent'];
                } elseif ($need['bytes'] > 0 && $d['free'] < $need['bytes'] / 2) {
                    [$row['level'], $row['reason']] = ['danger', 'room'];
                } elseif ($pct < $limits['warn']) {
                    [$row['level'], $row['reason']] = ['warning', 'percent'];
                } elseif ($need['bytes'] > 0 && $d['free'] < $need['bytes']) {
                    [$row['level'], $row['reason']] = ['warning', 'room'];
                }
                $row['days'] = self::daysLeft($d['free'], self::rates($d['name'], $d['holds'], $now));
                $row['forecast'] = self::forecastText($row['days']);
            }
            $drives[] = $row;
        }

        return ['state' => 'ok', 'measured_at' => $report['measured_at'], 'stale' => self::stale($report, $now), 'host' => $report['host'], 'drives' => $drives];
    }

    /** @param list<string> $holds */
    public static function labels(array $holds): string
    {
        $names = ['database' => 'η βάση δεδομένων', 'files' => 'τα συνημμένα', 'offsite' => 'ο φάκελος αντιγράφων', 'archive' => 'το αρχείο παλαιών ετών'];
        $out = array_map(fn ($h) => $names[$h], $holds);
        if (in_array(self::roleOf(BackupDestination::fullRoot()), $holds, true)) {
            $out[] = 'τα πλήρη αντίγραφα';
        }
        if (in_array(self::roleOf(BackupDestination::current()), $holds, true)) {
            $out[] = 'τα ημερήσια αντίγραφα';
        }

        return implode(', ', array_unique($out));
    }

    /**
     * The banner for the administrators: a drive below its limit (red first), the report gone old while the scheduler
     * runs, a forecast under ALERT_DAYS. Null when all is well or there is no report yet.
     *
     * @return array{type: string, message: string, id: null, kind: string}|null
     */
    public static function alert(?CarbonImmutable $now = null): ?array
    {
        try {
            $o = self::overview($now);
        } catch (Throwable) {
            return null;   // the tables before their migration: the backups' banners say what matters
        }
        if ($o['state'] !== 'ok') {
            return null;
        }
        $danger = $warning = $soon = null;
        foreach ($o['drives'] as $d) {
            if ($d['level'] === 'danger') {
                $danger ??= $d;
            } elseif ($d['level'] === 'warning') {
                $warning ??= $d;
            }
            if ($d['days'] !== null && ! is_infinite($d['days']) && $d['days'] < self::ALERT_DAYS
                && ($soon === null || $d['days'] < $soon['days'])) {
                $soon = $d;
            }
        }
        if ($danger) {
            return self::banner('danger', self::levelMessage($danger));
        }
        if ($o['stale']) {
            return self::banner('warning', 'Ο ελεύθερος χώρος των δίσκων μετρήθηκε τελευταία φορά '.$o['measured_at']->format('d/m/Y H:i')
                .': η μέτρηση του διακομιστή (./ops.sh disk-report) δεν τρέχει πια. Ενημερώστε τον υπεύθυνο του διακομιστή.');
        }
        if ($warning) {
            return self::banner('warning', self::levelMessage($warning));
        }
        if ($soon) {
            return self::banner('warning', 'Εκτίμηση: ο δίσκος '.$soon['name'].' θα γεμίσει σε '.self::forecastText($soon['days'])
                .', με τον ρυθμό των τελευταίων εβδομάδων. Είναι εκτίμηση: μην βασίζεστε μόνο σε αυτήν.');
        }

        return null;
    }

    /** @param array<string, mixed> $d */
    public static function levelMessage(array $d): string
    {
        $free = FileBadge::size($d['free']);
        if ($d['reason'] === 'room') {
            return 'Ο δίσκος '.$d['name'].' έχει ελεύθερα '.$free.', λιγότερα από όσα χρειάζεται η εφαρμογή εκεί (περίπου '
                .FileBadge::size($d['needed']).': '.implode(', ', $d['needed_parts']).').';
        }

        return 'Ο δίσκος '.$d['name'].' έχει ελεύθερο μόνο το '.self::percent($d['percent']).' ('.$free.').';
    }

    public static function percent(float $p): string
    {
        return ($p < 10 ? number_format($p, 1, ',', '') : (string) (int) round($p))."\u{00A0}%";   // never «15» and «%» on two lines
    }

    /** @return array{type: string, message: string, id: null, kind: string} */
    private static function banner(string $type, string $message): array
    {
        return ['type' => $type, 'message' => $message, 'id' => null, 'kind' => 'disk'];
    }
}

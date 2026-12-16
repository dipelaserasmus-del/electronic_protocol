<?php

namespace App\Services\Archive;

use App\Models\YearPackage;
use App\Services\Backups\Cancelled;
use App\Services\Backups\FullBackups;
use App\Services\Backups\YearArchives;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/**
 * AR01a (owner, 2026-12-07): the year packages for the archive ΑΡΙΑΔΝΗ, on «Διαχείριση → Παλαιά έτη (ΑΡΙΑΔΝΗ)».
 * An administrator asks for one closed year (request()); the scheduler writes it (work(), `archive:packages` every
 * minute) into the archive folder (config archive.root, the host's ARCHIVE_DIR) and checks it there; «Έλεγχος» reads
 * a package again. A year is about 72 GB: never in a web request.
 *
 * It runs holding the full backups' lock (FullBackups::exclusively()): no restore changes the files while a package
 * reads them, and no backup is written meanwhile (the scheduled one catches up after). Only reads the application's
 * data: detaching a year is AR01b.
 */
final class YearPackages
{
    /** Room kept free on the archive disk besides the year's files (the database, the pages) */
    public const MARGIN = 268435456;

    public function __construct(private FullBackups $backups, private YearPackageWriter $writer) {}

    public static function root(): string
    {
        return rtrim((string) config('archive.root'), '/');
    }

    /**
     * The archive folder as the page shows it.
     *
     * @return array{path: string, ready: bool, free: ?int, problem: ?string}
     */
    public static function folder(): array
    {
        $root = self::root();
        $problem = match (true) {
            ! is_dir($root) => "Ο φάκελος του αρχείου ($root) δεν υπάρχει: ο διαχειριστής του διακομιστή ορίζει το ARCHIVE_DIR στο .env.",
            ! is_writable($root) => "Ο φάκελος του αρχείου ($root) δεν γράφεται από την εφαρμογή.",
            default => null,
        };
        // P21: the drive's real free space from the server's report, as before without a recent one
        $free = is_dir($root) ? (\App\Services\Disks\HostDisks::freeFor($root) ?? @disk_free_space($root)) : false;

        return ['path' => $root, 'ready' => $problem === null, 'free' => $free === false ? null : (int) $free, 'problem' => $problem];
    }

    /** Only closed years: the year in use (and later) may still change */
    public static function closed(int $year): bool
    {
        return $year < YearArchives::currentYear();
    }

    /**
     * The years of the application, newest first, with what a package of each would hold and its last package.
     *
     * @return list<array{year: int, detached: ?\App\Models\DetachedYear, protocols: int, files: int, bytes: int, closed: bool, last: ?YearPackage, current: ?YearPackage}>
     */
    public static function years(): array
    {
        $protocols = DB::table('protocols')->groupBy('etos')->selectRaw('etos, COUNT(*) n')->pluck('n', 'etos');
        $files = DB::table('attachments')->join('protocols', 'protocols.id', '=', 'attachments.protocol_id')
            ->groupBy('protocols.etos')->selectRaw('protocols.etos, COUNT(*) n, COALESCE(SUM(attachments.size), 0) b')->get()->keyBy('etos');
        $packages = YearPackage::orderByDesc('id')->get()->groupBy('year');
        // AR01c: a removed year has no protocols left: it is still listed, with its package's counts
        $detached = \App\Models\DetachedYear::all()->keyBy('year');
        $years = collect($protocols->keys())->merge($packages->keys())->merge($detached->keys())->map(fn ($y) => (int) $y)->unique()->sortDesc();

        return $years->map(function (int $y) use ($protocols, $files, $packages, $detached) {
            $rows = $packages->get($y, collect());
            $d = $detached->get($y);
            $counts = $d?->state === \App\Models\DetachedYear::REMOVED ? (array) $d->package_counts : [];

            return [
                'detached' => $d,
                'year' => $y,
                'protocols' => (int) ($protocols[$y] ?? $counts['protocols'] ?? 0),
                'files' => (int) ($files[$y]->n ?? $counts['files'] ?? 0),
                'bytes' => (int) ($files[$y]->b ?? $counts['bytes'] ?? 0),
                'closed' => self::closed($y),
                'last' => $rows->first(),                                         // the newest request, whatever its state
                'current' => $rows->firstWhere('status', YearPackage::OK),        // the package in the folder now
            ];
        })->values()->all();
    }

    /**
     * «Δημιουργία πακέτου»: asked for; the scheduler writes it within a minute.
     *
     * @return string|null why not
     */
    public function request(int $year, ?int $userId): ?string
    {
        if (! self::closed($year)) {
            return "Το $year δεν έχει κλείσει ακόμη: πακέτο γράφεται μόνο για έτη πριν από το έτος σε χρήση.";
        }
        // AR01c: a year locked or detached keeps the package it was checked against
        if (DetachedYears::state($year) !== \App\Models\DetachedYear::OPEN) {
            return "Το $year είναι κλειδωμένο ή αποσπασμένο: το πακέτο του δεν γράφεται ξανά (πρώτα «Επαναφορά» του έτους).";
        }
        if (! DB::table('protocols')->where('etos', $year)->exists()) {
            return "Το $year δεν έχει πρωτόκολλα.";
        }
        $folder = self::folder();
        if (! $folder['ready']) {
            return $folder['problem'];
        }
        $need = self::needed($year);
        if ($folder['free'] !== null && $folder['free'] < $need) {
            return sprintf('Δεν χωράει: χρειάζονται περίπου %s, ο δίσκος του αρχείου έχει ελεύθερα %s.', self::size($need), self::size($folder['free']));
        }

        return DB::transaction(function () use ($year, $userId) {
            if (YearPackage::whereIn('status', [YearPackage::QUEUED, YearPackage::RUNNING])->lockForUpdate()->exists()) {
                return 'Γράφεται ήδη ένα πακέτο: ένα κάθε φορά.';
            }
            YearPackage::create(['year' => $year, 'status' => YearPackage::QUEUED, 'requested_at' => CarbonImmutable::now(), 'user_id' => $userId]);

            return null;
        });
    }

    /** «Έλεγχος»: the package read again where it is, by the scheduler */
    public function requestCheck(YearPackage $package): bool
    {
        if ($package->status !== YearPackage::OK || $package->busy() || ! is_dir((string) $package->path())) {
            return false;
        }
        $package->update(['check_status' => YearPackage::QUEUED, 'check_error' => null]);

        return true;
    }

    /** «Ακύρωση»: waiting, cancelled at once; being written, it stops at its next file */
    public function cancel(YearPackage $package, ?int $userId): void
    {
        $now = CarbonImmutable::now();
        if (YearPackage::whereKey($package->id)->where('status', YearPackage::QUEUED)
            ->update(['status' => YearPackage::CANCELLED, 'finished_at' => $now, 'cancelled_by' => $userId]) > 0) {
            return;
        }
        YearPackage::whereKey($package->id)->where('status', YearPackage::RUNNING)
            ->update(['cancel_requested_at' => $now, 'cancelled_by' => $userId]);
    }

    /**
     * The scheduler's call: the packages asked for, then the checks asked for.
     *
     * @return list<YearPackage>|null null when the full backups' lock is taken (tried again next minute)
     */
    public function work(): ?array
    {
        // AR01c: never while a year's removal is half-way (it resumes first)
        if (DetachedYears::removalUnderway()) {
            return [];
        }
        if (! YearPackage::where('status', YearPackage::QUEUED)->exists() && ! YearPackage::where('check_status', YearPackage::QUEUED)->exists()
            && ! YearPackage::where('status', YearPackage::RUNNING)->orWhere('check_status', YearPackage::RUNNING)->exists()) {
            return [];
        }

        return $this->backups->exclusively(function () {
            $this->closeStale();
            $done = [];
            while ($next = YearPackage::where('status', YearPackage::QUEUED)->orderBy('id')->first()) {
                if (YearPackage::whereKey($next->id)->where('status', YearPackage::QUEUED)
                    ->update(['status' => YearPackage::RUNNING, 'started_at' => CarbonImmutable::now()]) === 0) {
                    continue;
                }
                $done[] = $this->make($next->fresh());
            }
            while ($next = YearPackage::where('check_status', YearPackage::QUEUED)->orderBy('id')->first()) {
                $next->update(['check_status' => YearPackage::RUNNING]);
                $result = (new PackageChecker)->check((string) $next->path());
                $next->update(['check_status' => $result['ok'] ? YearPackage::OK : YearPackage::FAILED, 'checked_at' => CarbonImmutable::now(),
                    'check_error' => $result['ok'] ? null : implode("\n", array_slice($result['problems'], 0, 20))]);
                $done[] = $next;
            }

            return $done;
        });
    }

    private function make(YearPackage $package): YearPackage
    {
        $root = self::root();
        $package->update(['directory' => $root, 'progress' => 'Ξεκινά']);
        try {
            $folder = self::folder();
            if (! $folder['ready']) {
                throw new \RuntimeException($folder['problem']);
            }
            $manifest = $this->writer->write($package->year, $root,
                function (string $what) use ($package) {
                    YearPackage::whereKey($package->id)->update(['progress' => mb_substr($what, 0, 255)]);
                },
                function () use ($package) {
                    if (YearPackage::whereKey($package->id)->whereNotNull('cancel_requested_at')->exists()) {
                        throw new Cancelled();
                    }
                });
            // the rows before this one no longer describe the folder: only this one is «current»
            YearPackage::where('year', $package->year)->where('id', '<>', $package->id)->where('status', YearPackage::OK)
                ->update(['status' => YearPackage::CANCELLED, 'progress' => null, 'error' => 'Αντικαταστάθηκε από νεότερο πακέτο.']);
            $package->update(['status' => YearPackage::OK, 'finished_at' => CarbonImmutable::now(), 'progress' => null,
                'protocols' => $manifest['counts']['protocols'], 'files' => $manifest['counts']['files'],
                'missing_files' => $manifest['counts']['missing_files'], 'bytes' => $manifest['counts']['bytes'],
                'manifest_sha256' => hash_file('sha256', "$root/{$package->year}/manifest.json"), 'digest' => $this->writer->digest, 'fingerprint' => $this->writer->fingerprint,
                'check_status' => YearPackage::OK, 'checked_at' => CarbonImmutable::now()]);
        } catch (Cancelled) {
            File::deleteDirectory("$root/.{$package->year}.partial");
            $package->update(['status' => YearPackage::CANCELLED, 'finished_at' => CarbonImmutable::now(), 'progress' => null]);
        } catch (\Throwable $e) {
            Log::error('Year package failed', ['year' => $package->year, 'error' => $e->getMessage()]);
            File::deleteDirectory("$root/.{$package->year}.partial");
            $package->update(['status' => YearPackage::FAILED, 'finished_at' => CarbonImmutable::now(), 'progress' => null,
                'error' => mb_substr($e->getMessage(), 0, 4000)]);
        }

        return $package->fresh();
    }

    /** Holding the lock nothing else runs: a package or a check still «running» was cut off (the server switched off) */
    private function closeStale(): void
    {
        $now = CarbonImmutable::now();
        foreach (YearPackage::where('status', YearPackage::RUNNING)->get() as $p) {
            File::deleteDirectory(self::root()."/.{$p->year}.partial");
            $p->update($p->cancel_requested_at !== null
                ? ['status' => YearPackage::CANCELLED, 'finished_at' => $now, 'progress' => null]
                : ['status' => YearPackage::FAILED, 'finished_at' => $now, 'progress' => null,
                    'error' => 'Διακόπηκε πριν ολοκληρωθεί (π.χ. κλείσιμο του διακομιστή).']);
        }
        YearPackage::where('check_status', YearPackage::RUNNING)->update(['check_status' => YearPackage::QUEUED]);
    }

    /** About what a package of the year takes on the archive disk */
    public static function needed(int $year): int
    {
        $bytes = (int) DB::table('attachments')->join('protocols', 'protocols.id', '=', 'attachments.protocol_id')
            ->where('protocols.etos', $year)->sum('attachments.size')
            // review of AR01a: the files of the year's deleted protocols go into the package too
            + (int) DB::table('attachments')->whereIn('protocol_id', DB::table('trashed_protocols')->where('etos', $year)->select('protocol_id'))->sum('size');

        return (int) ($bytes * 1.02) + self::MARGIN;
    }

    public static function size(int $bytes): string
    {
        return match (true) {
            $bytes >= 1073741824 => number_format($bytes / 1073741824, 1, ',', '.').' GB',
            $bytes >= 1048576 => number_format($bytes / 1048576, 1, ',', '.').' MB',
            default => number_format($bytes / 1024, 0, ',', '.').' KB',
        };
    }
}

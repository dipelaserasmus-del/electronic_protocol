<?php

namespace App\Services\Backups;

use App\Models\DailyBackup;
use App\Models\FullBackup;
use App\Models\YearArchive;
use Illuminate\Support\Facades\Cache;

/**
 * Z57 (owner, 2026-12-18): a backup whose files are no longer on the disk (deleted by hand, or a disk that is not
 * connected) is shown so on /backups, instead of as a good backup: «δεν βρέθηκε στον δίσκο», or «ο δίσκος/φάκελος δεν
 * είναι διαθέσιμος» when its folder cannot be reached at all; such a backup drops out of the tiers' ✓ and the space the
 * backups take. Only file-system checks (is_dir / is_file, a directory read for its first entry), cached for a few
 * seconds (the page polls every 5 s; a slow network folder is asked once a while), and never a change to a row: the
 * administrator deletes it with the page's «Διαγραφή» (refused while the disk is not available).
 *
 * A folder «not available»: missing, or empty while backups are recorded in it (a disk that is not mounted leaves its
 * empty mount point behind). A backup «not found»: its folder is there, its own folder / zip is not.
 */
final class BackupPresence
{
    public const MISSING = 'missing';

    public const UNREACHABLE = 'unreachable';

    public const LABELS = [self::MISSING => 'δεν βρέθηκε στον δίσκο', self::UNREACHABLE => 'ο δίσκος/φάκελος δεν είναι διαθέσιμος'];

    /** seconds a check is kept (the page polls every 5 s; the banner is on every page an administrator opens) */
    public const TTL = 10;

    /** Z57: an empty file the application keeps in each folder of backups (see reachable()) */
    public const MARKER = '.theseas-backups';

    /**
     * The backups not on the disk: kind ('full', 'daily', 'years') => [id => MISSING | UNREACHABLE]; one present is not
     * listed.
     *
     * @return array{full: array<int, string>, daily: array<int, string>, years: array<int, string>}
     */
    public static function check(bool $fresh = false): array
    {
        $full = FullBackup::where('status', FullBackup::OK)->whereNotNull('name')->whereNotNull('directory')->get(['id', 'name', 'directory']);
        $daily = DailyBackup::whereNotNull('archive')->whereNotNull('directory')->get(['id', 'archive', 'directory']);
        $years = YearArchive::where('status', YearArchive::OK)->whereNotNull('file')->whereNotNull('directory')->get(['id', 'file', 'directory']);
        // the rows themselves in the key: a backup made, deleted or moved is checked at once
        $key = 'backup-presence:'.md5(json_encode([$full->toArray(), $daily->toArray(), $years->toArray()]));
        if ($fresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, self::TTL, function () use ($full, $daily, $years) {
            $reachable = [];
            $reach = function (string $dir) use (&$reachable): bool {
                return $reachable[$dir] ??= self::reachable($dir);
            };
            $out = ['full' => [], 'daily' => [], 'years' => []];
            foreach ($full as $b) {
                $out['full'][$b->id] = ! $reach((string) $b->directory) ? self::UNREACHABLE : (is_dir((string) $b->folder()) ? null : self::MISSING);
            }
            foreach ([['daily', $daily, 'archive'], ['years', $years, 'file']] as [$kind, $rows, $column]) {
                foreach ($rows as $r) {
                    $out[$kind][$r->id] = ! $reach((string) $r->directory) ? self::UNREACHABLE
                        : (is_file(rtrim((string) $r->directory, '/').'/'.$r->{$column}) ? null : self::MISSING);
                }
            }

            return array_map(fn (array $states) => array_filter($states), $out);
        });
    }

    /** The state of one backup, checked now (before a delete): null when it is on the disk */
    public static function stateOf(string $kind, int $id): ?string
    {
        return self::check(fresh: true)[$kind][$id] ?? null;
    }

    /**
     * A folder there, with something in it (an unmounted disk leaves an empty mount point). Its last backup deleted by
     * hand leaves it empty but not unplugged: the application's mark in it (MARKER, written with the backups and here,
     * while it holds them) says it is the folder itself.
     */
    public static function reachable(string $dir): bool
    {
        clearstatcache(true, $dir);
        if ($dir === '' || ! is_dir($dir)) {
            return false;
        }
        if (is_file(self::markerOf($dir))) {
            return true;
        }
        try {
            $there = (new \FilesystemIterator($dir))->valid();
        } catch (\Throwable) {
            return false;   // not readable
        }
        if ($there) {
            self::mark($dir);   // folders of backups made before the mark
        }

        return $there;
    }

    /** The mark of a folder of backups (an empty file; best effort: a folder that cannot take it is judged by its files) */
    public static function mark(string $dir): void
    {
        $marker = self::markerOf($dir);
        if (! is_file($marker)) {
            @file_put_contents($marker, '');
        }
    }

    private static function markerOf(string $dir): string
    {
        return rtrim($dir, '/').'/'.self::MARKER;
    }

    /**
     * The banner (partials/daily-backup-alert, after the others): how many backups are not on the disk, or that a
     * folder of backups is not available. No «Το είδα»: it goes when the disk is back or the rows are deleted.
     *
     * @return array{type: string, message: string, id: null, kind: string}|null
     */
    public static function alert(): ?array
    {
        $states = self::check();
        $all = array_merge(array_values($states['full']), array_values($states['daily']), array_values($states['years']));
        if ($all === []) {
            return null;
        }
        $unreachable = count(array_filter($all, fn ($s) => $s === self::UNREACHABLE));
        $missing = count($all) - $unreachable;
        $parts = [];
        if ($unreachable > 0) {
            $parts[] = 'ο δίσκος ή ο φάκελος '.($unreachable === 1 ? 'ενός αντιγράφου ασφαλείας' : $unreachable.' αντιγράφων ασφαλείας').' δεν είναι διαθέσιμος';
        }
        if ($missing > 0) {
            $parts[] = ($missing === 1 ? 'ένα αντίγραφο ασφαλείας δεν βρέθηκε' : $missing.' αντίγραφα ασφαλείας δεν βρέθηκαν').' στον δίσκο (σβήστηκε με το χέρι;)';
        }

        return ['type' => 'warning', 'id' => null, 'kind' => 'presence', 'message' => \Illuminate\Support\Str::ucfirst(implode('· ', $parts)).'.'];
    }
}

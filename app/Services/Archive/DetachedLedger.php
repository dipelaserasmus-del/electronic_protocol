<?php

namespace App\Services\Archive;

use App\Services\Backups\BackupDestination;
use App\Services\Backups\FullBackups;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * AR01c: the record of the detached years outside the database, so a raw load (ops.sh restore, import-old), a recovery
 * of a full backup or a new server never brings a removed year back. `detached-years.json`, written after every
 * change of a year's state (DetachedYears::changed()) and by the guard every minute, to:
 *   1. storage/app/arxeio/backups/detached-years.json (left alone by every restore: FullBackups::EXCLUDED);
 *   2. the full backups' folder (BackupDestination::fullRoot()) and every other folder full backups were written to;
 *   3. the archive folder, as `.detached-years.json` (not part of any package; ΑΡΙΑΔΝΗ reads only the year folders).
 * Each copy is written to a temporary file and renamed. Signed with the installation's key (HMAC-SHA256 with
 * APP_KEY): an entry that does not verify only hides and freezes its year, it never makes anything be deleted.
 *
 *   {"format":1,"years":{"2019":{"state":"removed","changed_at":"…","package_manifest_sha256":"…","digest":"…"}},"hmac":"…"}
 */
final class DetachedLedger
{
    public const FILE = 'detached-years.json';

    public const FORMAT = 1;

    public static function localPath(): string
    {
        return FullBackups::storageRoot().'/arxeio/backups/'.self::FILE;
    }

    /**
     * Every copy: the local one first, then the backups' folders, the archive's, and $extraRoot's (a recovery's).
     *
     * @return list<string>
     */
    public static function paths(?string $extraRoot = null): array
    {
        $roots = [];
        try {
            // a recovery may run with no table left: the settings and the backups' records are then unknown
            $roots[] = BackupDestination::fullRoot();
            $roots = array_merge($roots, DB::table('full_backups')->whereNotNull('directory')->distinct()->pluck('directory')->all());
        } catch (QueryException) {
        }
        if ($extraRoot !== null) {
            $roots[] = $extraRoot;
        }
        $paths = [self::localPath()];
        foreach ($roots as $root) {
            $paths[] = rtrim((string) $root, '/').'/'.self::FILE;
        }
        $paths[] = YearPackages::root().'/.'.self::FILE;

        return array_values(array_unique($paths));
    }

    /** The entries as the table holds them (every row, also «open»: an unlock must win over an older lock) */
    public static function fromDatabase(): array
    {
        $years = [];
        try {
            foreach (DB::table('detached_years')->orderBy('year')->get() as $r) {
                $years[(string) (int) $r->year] = ['state' => (string) $r->state,
                    'changed_at' => \Carbon\CarbonImmutable::parse($r->updated_at ?? $r->created_at ?? 'now')->toIso8601String(),
                    'package_manifest_sha256' => $r->package_manifest_sha256, 'digest' => $r->digest];
            }
        } catch (QueryException) {
        }

        return $years;
    }

    public static function hmac(array $years): string
    {
        ksort($years, SORT_STRING);

        return hash_hmac('sha256', json_encode($years, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), (string) config('app.key'));
    }

    public static function encode(array $years): string
    {
        ksort($years, SORT_STRING);

        return json_encode(['format' => self::FORMAT, 'years' => (object) $years, 'hmac' => self::hmac($years)],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
    }

    /**
     * One copy, or null when it is not there or cannot be read.
     *
     * @return array{years: array<string, array>, trusted: bool}|null
     */
    public static function read(string $path): ?array
    {
        $json = is_file($path) ? @file_get_contents($path) : false;
        $data = $json === false ? null : json_decode($json, true);
        if (! is_array($data) || ($data['format'] ?? null) !== self::FORMAT || ! is_array($data['years'] ?? null)) {
            return null;
        }
        $years = [];
        foreach ($data['years'] as $year => $entry) {
            if (preg_match('/^\d{4}$/', (string) $year) && is_array($entry)) {
                $years[(string) $year] = $entry;
            }
        }

        return ['years' => $years, 'trusted' => is_string($data['hmac'] ?? null) && hash_equals(self::hmac($data['years']), $data['hmac'])];
    }

    /**
     * Every copy read and merged: «removed» always wins (the step is one way), else the newest change. Each entry says
     * whether a copy that verifies holds it.
     *
     * @return array<int, array{state: string, changed_at: string, trusted: bool, package_manifest_sha256: ?string, digest: ?string}>
     */
    public static function merged(?string $extraRoot = null): array
    {
        $out = [];
        foreach (self::paths($extraRoot) as $path) {
            $ledger = self::read($path);
            foreach ($ledger['years'] ?? [] as $year => $entry) {
                $entry += ['state' => '', 'changed_at' => '1970-01-01T00:00:00+00:00'];
                $entry['trusted'] = $ledger['trusted'];
                $have = $out[(int) $year] ?? null;
                $wins = $have === null
                    || ($entry['state'] === 'removed' && ($have['state'] !== 'removed' || (! $have['trusted'] && $entry['trusted'])))
                    || ($have['state'] !== 'removed' && strcmp((string) $entry['changed_at'], (string) $have['changed_at']) > 0);
                if ($wins) {
                    $out[(int) $year] = $entry;
                }
            }
        }
        ksort($out);

        return $out;
    }

    /**
     * Every copy made equal to the table: written where it is missing or differs. A copy whose folder is not there is
     * skipped (a backups' disk not mounted, no archive yet); the local one's folder is made.
     *
     * @return int copies written
     */
    public static function sync(?string $extraRoot = null): int
    {
        $years = self::fromDatabase();
        if ($years === [] && self::read(self::localPath()) === null) {
            return 0;   // nothing ever detached: no file anywhere
        }
        $content = self::encode($years);
        $written = 0;
        foreach (self::paths($extraRoot) as $i => $path) {
            $dir = dirname($path);
            if ($i === 0 && ! is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            if (! is_dir($dir) || (is_file($path) && @file_get_contents($path) === $content)) {
                continue;
            }
            $tmp = $dir.'/.'.basename($path).'.'.bin2hex(random_bytes(4)).'.tmp';
            if (@file_put_contents($tmp, $content) === strlen($content) && @rename($tmp, $path)) {
                $written++;
            } else {
                @unlink($tmp);
                Log::warning('Detached years: a copy of the ledger was not written', ['path' => $path]);
            }
        }

        return $written;
    }
}

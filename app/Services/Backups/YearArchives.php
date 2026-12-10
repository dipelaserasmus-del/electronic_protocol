<?php

namespace App\Services\Backups;

use App\Models\Config;
use App\Models\FullBackup;
use App\Models\YearArchive;
use App\Support\AppVersion;
use App\Support\FileBadge;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use ZipArchive;

/**
 * R6r (owner, 2026-12-04): the year archive (setting yearArchive, off by default). Once a protocol year is closed (the
 * year in use has moved past it: yearInUse, or the calendar year), one self-contained zip of it is made from the next
 * good scheduled full backup: that year's files, the whole database of that moment (users, folders, history: the year
 * reads on its own) and a manifest with every file's SHA-256. For a disk kept apart, and the unit the archive
 * warehouse will import (AR01). Made once; never removed by the tiers.
 *
 *   <full backups' folder>/yearly/year-<year>.zip   (R6z: etisia/etos-<year>.zip before)
 *     manifest.json   format, year, counts, the full backup it came from, every file (path, sha256, size)
 *     database.sql.gz the database
 *     files/<path>    the year's files, under their paths in storage/app
 */
final class YearArchives
{
    public const FORMAT = 1;

    public const DIR = 'yearly';

    /** R6u: year-<y>.zip.enc when encrypted */
    public const NAME_PATTERN = '/^(year|etos)-\d{4}\.zip(\.enc)?$/';

    /** Z33 (C28): tests give the free space of a folder (null: disk_free_space) */
    public static ?\Closure $freeSpace = null;

    /** Already compressed: stored as they are */
    private const STORED = ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'zip', 'gz', '7z', 'rar', 'docx', 'xlsx', 'pptx', 'odt', 'ods', 'odp', 'mp3', 'mp4'];

    public function __construct(private BackupNotifier $notifier) {}

    public static function enabled(): bool
    {
        return (string) Config::getConfigValueOf('yearArchive') === '1';
    }

    /** The protocol year in use: later years are not closed */
    public static function currentYear(?CarbonImmutable $now = null): int
    {
        return (int) (Config::getConfigValueOf('yearInUse') ?: ($now ?? CarbonImmutable::now())->year);
    }

    /** @return list<int> the closed years of a full backup that have no archive yet (a deleted one counts as made) */
    public static function dueYears(FullBackup $from): array
    {
        $manifest = FullBackups::manifestOf($from);
        $years = array_map('intval', $manifest['scope']['years'] ?? []);
        $made = YearArchive::where('status', YearArchive::OK)->pluck('year')->map(fn ($y) => (int) $y)->all();
        $current = self::currentYear();
        $frozen = \App\Services\Archive\DetachedYears::frozen();   // AR01c: a year locked or detached to ΑΡΙΑΔΝΗ is not archived (again)

        return array_values(array_filter($years, fn (int $y) => $y < $current && ! in_array($y, $made, true) && ! in_array($y, $frozen, true)));
    }

    /** @return list<YearArchive> the archives made (or failed) now */
    public function makeDue(FullBackup $from): array
    {
        if (! self::enabled()) {
            return [];
        }
        $made = [];
        foreach (self::dueYears($from) as $year) {
            $made[] = $this->make($year, $from);
        }

        return $made;
    }

    public function make(int $year, FullBackup $from): YearArchive
    {
        $dir = rtrim((string) $from->directory, '/').'/'.self::DIR;
        $name = 'year-'.$year.'.zip';
        $partial = $dir.'/.'.$name.'.partial';
        $temps = [];
        $archive = new YearArchive(['year' => $year, 'status' => YearArchive::FAILED, 'directory' => $dir,
            'full_backup_id' => $from->id, 'created_at' => CarbonImmutable::now()]);
        try {
            $manifest = FullBackups::manifestOf($from);   // Z33: the one the application wrote, or not archived
            $database = $from->databasePath();
            if ($manifest === null || $database === null) {
                throw new RuntimeException('Το πλήρες αντίγραφο '.$from->name.' δεν διαβάζεται.');
            }
            if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
                throw new RuntimeException("Δεν δημιουργείται ο φάκελος $dir.");
            }
            $store = FileStore::for((string) $from->directory, $manifest);
            // R6u: encrypted when the backups are (the setting's key), or when the backup it comes from is (its key):
            // then the zip is made on the server (storage/framework), never unencrypted on the backup disk, from
            // decrypted temporary copies (ZipArchive reads only real files), and only its encrypted form goes there
            $key = FullBackups::encryptionKey() ?? $store->key();
            if ($key !== null) {
                $partial = $temps[] = FullBackups::tempPath($name);
            }
            $plain = function (string $path) use (&$temps): string {
                if (! Sealed::isSealed($path)) {
                    return $path;
                }
                $copy = $temps[] = FullBackups::tempPath('year-file');
                Sealed::unsealTo($path, $copy);

                return $copy;
            };
            $files = array_values(array_filter($manifest['files'], fn ($f) => ($f['year'] ?? null) === $year));
            if ($key !== null) {
                // Z33 (C28): the decrypted copies of the whole year and the zip made from them are all on the server's disk
                // until the zip is closed (ZipArchive reads its files only then): about twice the year, on the disk the
                // application, its uploads and its sessions need. Not started without that room (tried again later)
                $need = 2 * (array_sum(array_column($files, 'size')) + (int) ($manifest['database']['size'] ?? 0)) + (256 << 20);
                $where = storage_path('framework');
                $free = self::$freeSpace !== null ? (self::$freeSpace)($where) : @disk_free_space($where);
                if ($free !== false && $free < $need) {
                    throw new RuntimeException('Δεν υπάρχει αρκετός χώρος στον διακομιστή για το κρυπτογραφημένο αρχείο του '.$year
                        .': χρειάζονται περίπου '.FileBadge::size($need).' ελεύθερα στον δίσκο της εφαρμογής, υπάρχουν '
                        .FileBadge::size((int) $free).'. Θα ξαναδοκιμαστεί μετά το επόμενο πλήρες αντίγραφο.');
                }
            }
            $zip = new ZipArchive;
            if ($zip->open($partial, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException("Δεν δημιουργείται το $partial.");
            }
            $zip->addFile($plain($database), FullBackups::DATABASE);
            $zip->setCompressionName(FullBackups::DATABASE, ZipArchive::CM_STORE);
            foreach ($files as $f) {
                $source = $store->path($f['sha256']);
                // review of R6r: the content itself, not only its size: a damaged copy would be archived for ever
                if (! $store->intact($f['sha256'], (int) $f['size'])) {
                    $store->discardIfDamaged($f['sha256']);   // the next full backup copies it from the disk again

                    throw new RuntimeException('Το αρχείο '.$f['path'].' λείπει ή έχει αλλοιωθεί στα αντίγραφα· θα ξαναδοκιμαστεί μετά το επόμενο αντίγραφο.');
                }
                $entry = 'files/'.$f['path'];
                $zip->addFile($plain($source), $entry);
                $ext = strtolower(pathinfo($f['path'], PATHINFO_EXTENSION));
                $zip->setCompressionName($entry, in_array($ext, self::STORED, true) ? ZipArchive::CM_STORE : ZipArchive::CM_DEFLATE);
            }
            $protocols = DB::table('protocols')->where('etos', $year)->count();
            $zip->addFromString('manifest.json', json_encode([
                'format' => self::FORMAT, 'kind' => 'year-archive', 'application' => 'Ηλεκτρονικό Πρωτόκολλο', 'year' => $year,
                'created_at' => CarbonImmutable::now()->toIso8601String(), 'from_backup' => $from->name,
                'app_commit' => $manifest['app_commit'] ?? AppVersion::commit(), 'last_migration' => $manifest['last_migration'] ?? null,
                'env_included' => false, 'database' => FullBackups::DATABASE,
                'counts' => ['protocols' => $protocols, 'files' => count($files), 'bytes' => array_sum(array_column($files, 'size'))],
                'files' => array_map(fn ($f) => ['path' => $f['path'], 'sha256' => $f['sha256'], 'size' => (int) $f['size']], $files),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
            if (! $zip->close()) {
                throw new RuntimeException('Το αρχείο zip δεν ολοκληρώθηκε (γεμάτος δίσκος;).');
            }
            $check = new ZipArchive;
            if ($check->open($partial, ZipArchive::CHECKCONS) !== true || $check->numFiles !== count($files) + 2) {
                throw new RuntimeException('Το αρχείο zip δεν ελέγχθηκε σωστά.');
            }
            $check->close();
            if ($key !== null) {
                $name .= Sealed::SUFFIX;
                Sealed::sealFile($partial, $dir.'/'.$name, $key);
            } elseif (! @rename($partial, $dir.'/'.$name)) {
                throw new RuntimeException("Δεν ολοκληρώθηκε η εγγραφή στον φάκελο $dir.");
            }
            $archive->fill(['status' => YearArchive::OK, 'file' => $name, 'protocols' => $protocols, 'files' => count($files),
                'size' => (int) filesize($dir.'/'.$name), 'sha256' => hash_file('sha256', $dir.'/'.$name),
                'key_fingerprint' => $key?->fingerprint]);
        } catch (\Throwable $e) {
            Log::error('Year archive failed', ['year' => $year, 'error' => $e->getMessage()]);
            @unlink($partial);
            $archive->error = mb_substr($e->getMessage(), 0, 2000);
        } finally {
            foreach ($temps as $temp) {
                @unlink($temp);
            }
        }
        $archive->save();
        $this->notifier->sendYear($archive);

        return $archive;
    }

    /** The archive's zip is deleted; the row stays (the year counts as made, it is not made again) */
    public function delete(YearArchive $archive): ?string
    {
        $path = $archive->path();
        if ($path !== null && (! @unlink($path) || file_exists($path))) {
            return 'Το αρχείο δεν διαγράφηκε: ο φάκελος '.$archive->directory.' δεν επιτρέπει διαγραφή.';
        }
        $archive->update(['file' => null]);

        return null;
    }
}

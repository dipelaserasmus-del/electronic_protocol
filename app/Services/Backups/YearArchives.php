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
use ZipStream\CompressionMethod;
use ZipStream\ZipStream;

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
            BackupPresence::mark($dir);   // Z57: its last backup deleted by hand leaves it empty, not unplugged
            $store = FileStore::for((string) $from->directory, $manifest);
            $files = array_values(array_filter($manifest['files'], fn ($f) => ($f['year'] ?? null) === $year));
            $protocols = DB::table('protocols')->where('etos', $year)->count();
            // R6u: encrypted when the backups are (the setting's key), or when the backup it comes from is (its key).
            // Z38 (owner, 2026-12-10, question 20; Z33 C28): the zip is streamed (ZipStream), each file read decrypted
            // through Sealed::readable() and the zip encrypted as it is written, straight into the backups' folder:
            // nothing unencrypted is written anywhere and the server's disk needs no room for it (it needed about twice
            // the year's size, ZipArchive reading its files only when it closes)
            $key = FullBackups::encryptionKey() ?? $store->key();
            $entries = self::entryNames(array_column($files, 'path'));
            $fill = function ($out) use ($files, $store, $database, $from, $manifest, $year, $protocols, $entries): int {
                $zip = new ZipStream(outputStream: $out, sendHttpHeaders: false, defaultEnableZeroHeader: true);
                $this->addStream($zip, FullBackups::DATABASE, $database, CompressionMethod::STORE);
                foreach ($files as $f) {
                    // review of R6r: the content itself, not only its size: a damaged copy would be archived for ever
                    if (! $store->intact($f['sha256'], (int) $f['size'])) {
                        $store->discardIfDamaged($f['sha256']);   // the next full backup copies it from the disk again

                        throw new RuntimeException('Το αρχείο '.$f['path'].' λείπει ή έχει αλλοιωθεί στα αντίγραφα· θα ξαναδοκιμαστεί μετά το επόμενο αντίγραφο.');
                    }
                    $ext = strtolower(pathinfo($f['path'], PATHINFO_EXTENSION));
                    $this->addStream($zip, $entries[$f['path']], $store->path($f['sha256']),
                        in_array($ext, self::STORED, true) ? CompressionMethod::STORE : CompressionMethod::DEFLATE);
                }
                $zip->addFile('manifest.json', json_encode([
                    'format' => self::FORMAT, 'kind' => 'year-archive', 'application' => 'Ηλεκτρονικό Πρωτόκολλο', 'year' => $year,
                    'created_at' => CarbonImmutable::now()->toIso8601String(), 'from_backup' => $from->name,
                    'app_commit' => $manifest['app_commit'] ?? AppVersion::commit(), 'last_migration' => $manifest['last_migration'] ?? null,
                    'env_included' => false, 'database' => FullBackups::DATABASE,
                    'counts' => ['protocols' => $protocols, 'files' => count($files), 'bytes' => array_sum(array_column($files, 'size'))],
                    // review of Z38: «entry» only for a file the zip writer could not keep under files/<path>
                    'files' => array_map(fn ($f) => ['path' => $f['path'], 'sha256' => $f['sha256'], 'size' => (int) $f['size']]
                        + ($entries[$f['path']] !== 'files/'.$f['path'] ? ['entry' => $entries[$f['path']]] : []), $files),
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), compressionMethod: CompressionMethod::DEFLATE);

                return $zip->finish();
            };
            $count = count($files) + 2;
            if ($key !== null) {
                $name .= Sealed::SUFFIX;
                $sink = null;
                $content = Sealed::write($dir.'/'.$name, $key, function (SealWriter $w) use ($fill, &$sink, $count) {
                    $sink = new SealWriterStream($w);
                    $written = $fill($sink);
                    // checked before the file takes its name: every byte went in, and the zip's end records count its entries
                    if ($written !== $sink->written() || self::entries($sink->tail()) !== $count) {
                        throw new RuntimeException('Το αρχείο zip δεν ελέγχθηκε σωστά.');
                    }
                });
                // and read back from the disk, decrypted and authenticated whole: the bytes written
                if (Sealed::hashFile($dir.'/'.$name) !== $content['sha256']) {
                    @unlink($dir.'/'.$name);

                    throw new RuntimeException('Το αρχείο zip δεν ελέγχθηκε σωστά.');
                }
            } else {
                $out = @fopen($partial, 'wb');
                if ($out === false) {
                    throw new RuntimeException("Δεν δημιουργείται το $partial.");
                }
                try {
                    $written = $fill($out);
                    if (! fflush($out)) {
                        throw new RuntimeException('Το αρχείο zip δεν ολοκληρώθηκε (γεμάτος δίσκος;).');
                    }
                } finally {
                    fclose($out);
                }
                clearstatcache(true, $partial);
                if (filesize($partial) !== $written) {
                    throw new RuntimeException('Το αρχείο zip δεν ολοκληρώθηκε (γεμάτος δίσκος;).');
                }
                $check = new ZipArchive;
                if ($check->open($partial, ZipArchive::CHECKCONS) !== true || $check->numFiles !== $count) {
                    throw new RuntimeException('Το αρχείο zip δεν ελέγχθηκε σωστά.');
                }
                $check->close();
                if (! @rename($partial, $dir.'/'.$name)) {
                    throw new RuntimeException("Δεν ολοκληρώθηκε η εγγραφή στον φάκελο $dir.");
                }
            }
            $archive->fill(['status' => YearArchive::OK, 'file' => $name, 'protocols' => $protocols, 'files' => count($files),
                'size' => (int) filesize($dir.'/'.$name), 'sha256' => hash_file('sha256', $dir.'/'.$name),
                'key_fingerprint' => $key?->fingerprint]);
        } catch (\Throwable $e) {
            Log::error('Year archive failed', ['year' => $year, 'error' => $e->getMessage()]);
            @unlink($partial);
            $archive->error = mb_substr($e->getMessage(), 0, 2000);
        }
        $archive->save();
        $this->notifier->sendYear($archive);

        return $archive;
    }

    /**
     * review of Z38: each file's name in the zip, files/<path>, as ZipStream will write it: it turns \\ : * ? " < > | into
     * «_» (File::filterFilename, not optional), and a folder code is part of the stored path as typed. A name it would
     * change, or one two paths would share, gets « (2)», « (3)» … before its extension; the manifest says where («entry»)
     *
     * @param  list<string>  $paths
     * @return array<string, string> path => entry
     */
    public static function entryNames(array $paths): array
    {
        $plain = fn (string $path) => str_replace(['\\', ':', '*', '?', '"', '<', '>', '|'], '_', 'files/'.$path);
        $taken = [FullBackups::DATABASE => true, 'manifest.json' => true];
        foreach ($paths as $path) {   // the paths ZipStream keeps as they are take their own names first
            if ($plain($path) === 'files/'.$path) {
                $taken['files/'.$path] = true;
            }
        }
        $names = [];
        foreach ($paths as $path) {
            $name = $plain($path);
            if ($name !== 'files/'.$path) {
                $dot = strrpos($name, '.');
                $stem = $dot !== false && $dot > strrpos($name, '/') ? substr($name, 0, $dot) : $name;
                $ext = substr($name, strlen($stem));
                for ($n = 2; isset($taken[$name]); $n++) {
                    $name = "$stem ($n)$ext";
                }
                $taken[$name] = true;
            }
            $names[$path] = $name;
        }

        return $names;
    }

    /** Z38: a stored file into the zip, decrypted on the way when it is encrypted (SealedStream), its size given */
    private function addStream(ZipStream $zip, string $entry, string $path, CompressionMethod $method): void
    {
        $in = @fopen(Sealed::readable($path), 'rb');
        if ($in === false) {
            throw new RuntimeException('Δεν διαβάζεται το '.basename($path).'.');
        }
        try {
            $zip->addFileFromStream($entry, $in, compressionMethod: $method);
        } finally {
            fclose($in);
        }
    }

    /**
     * Z38: how many entries a zip says it has, from its last bytes (the end of central directory record, or the Zip64
     * one when the count does not fit in it); null when they are not there
     */
    public static function entries(string $tail): ?int
    {
        $at = strrpos($tail, "PK\x05\x06");
        if ($at === false || strlen($tail) < $at + 22) {
            return null;
        }
        $count = unpack('v', substr($tail, $at + 10, 2))[1];
        if ($count !== 0xFFFF) {
            return $count;
        }
        $at64 = strrpos(substr($tail, 0, $at), "PK\x06\x06");

        return $at64 === false || strlen($tail) < $at64 + 40 ? null : unpack('P', substr($tail, $at64 + 32, 8))[1];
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

<?php

namespace App\Services\Backups;

use App\Models\Config;
use Illuminate\Support\Facades\Storage;

/**
 * R6p: where the daily backups are written. The administrator's folder (setting dailyBackupDir: a NAS or Windows
 * share, a USB disk, a cloud-sync folder, as the server sees it; in Docker a folder mounted into the containers,
 * OFFSITE_BACKUP_DIR → /mnt/offsite), else the app's own folder storage/app/arxeio/backups/daily.
 * R6q: the full backups in its subfolder «full-backups» (fullRoot(); R6z: English names, «plires» before).
 */
final class BackupDestination
{
    /** On the local disk, next to the database copies (a protocol folder can never be «backups»: Z17b) */
    public const DEFAULT_DIR = 'arxeio/backups/daily';

    /** R6q: the full backups' folder inside the chosen one (or inside the app's own: arxeio/backups/full-backups) */
    public const FULL_SUBDIR = 'full-backups';

    public const FULL_DEFAULT_DIR = 'arxeio/backups/full-backups';

    public static function defaultPath(): string
    {
        return Storage::disk('local')->path(self::DEFAULT_DIR);
    }

    /**
     * R6q: where the full backups go: <chosen folder>/full-backups, else storage/app/arxeio/backups/full-backups. No fall-back to
     * the app's folder, unlike the daily one: it would copy every file of every year a second time on the same disk.
     */
    public static function fullRoot(): string
    {
        $chosen = self::chosen();

        return $chosen !== null ? rtrim($chosen, '/').'/'.self::FULL_SUBDIR : Storage::disk('local')->path(self::FULL_DEFAULT_DIR);
    }

    /** The administrator's folder, or null for the app's own */
    public static function chosen(): ?string
    {
        $dir = self::normalize((string) Config::getConfigValueOf('dailyBackupDir'));

        return $dir === '' ? null : $dir;
    }

    public static function current(): string
    {
        return self::chosen() ?? self::defaultPath();
    }

    /**
     * Why a folder cannot take the backups (Greek, for the settings page and the error e-mail), or null when it can.
     * It is created if missing and a small file is written and removed, so a share that is mounted read-only, full or
     * not mounted at all is found out when the setting is saved, not first at night.
     */
    public static function problem(string $dir): ?string
    {
        $dir = trim($dir);
        if (preg_match('~^[A-Za-z]:[\\\\/]|^\\\\\\\\~', $dir)) {
            return 'Γράψτε τη διαδρομή όπως τη βλέπει ο διακομιστής της εφαρμογής, όχι των Windows: π.χ. /mnt/offsite '
                .'(ο φάκελος OFFSITE_BACKUP_DIR του .env, δείτε τον οδηγό εγκατάστασης).';
        }
        if (! str_starts_with($dir, '/') || $dir === '') {
            return 'Γράψτε πλήρη διαδρομή φακέλου, που αρχίζει με «/» (π.χ. /mnt/offsite).';
        }
        $dir = self::normalize($dir);
        if (preg_match('~(^|/)\.\.?(/|$)~', $dir) || str_contains($dir, "\0")) {
            return 'Η διαδρομή δεν μπορεί να περιέχει «.» ή «..».';
        }
        // review of R6p: compared as the disk resolves them (doubled «/», links), not as typed: a folder under public/
        // would be served by nginx to anyone
        $real = self::resolved($dir);
        if (self::inside($real, public_path()) || self::publiclyLinked($real)) {
            return 'Όχι μέσα στον φάκελο public: τα αντίγραφα θα μπορούσε να τα κατεβάσει οποιοσδήποτε.';
        }
        // review of R6q: not the application's files or a folder holding them (the full backup leaves its own folder
        // out, so storage/app or a folder above it would leave out every file)
        foreach ([storage_path('app'), Storage::disk('local')->path('')] as $files) {
            if (self::inside(self::resolved($files), $real)) {
                return 'Όχι ο φάκελος των αρχείων της εφαρμογής ή ένας φάκελος που τον περιέχει: επιλέξτε έναν φάκελο εκτός '
                    .'της εφαρμογής (π.χ. /mnt/offsite).';
            }
        }
        $arxeio = Storage::disk('local')->path('arxeio');
        if (self::inside($real, $arxeio) && ! self::inside($real, $arxeio.'/backups')) {
            return 'Όχι μέσα στους φακέλους των συνημμένων (arxeio).';
        }
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            return "Ο φάκελος $dir δεν υπάρχει και δεν μπορεί να δημιουργηθεί (είναι συνδεδεμένος ο δίσκος;).";
        }
        $probe = $dir.'/.write-test-'.bin2hex(random_bytes(4));
        if (@file_put_contents($probe, 'ok') !== 2) {
            @unlink($probe);

            return "Η εφαρμογή δεν μπορεί να γράψει στον φάκελο $dir (δικαιώματα ή γεμάτος δίσκος).";
        }
        @unlink($probe);

        return null;
    }

    /** Doubled «/» collapsed, no «/» at the end */
    public static function normalize(string $dir): string
    {
        $dir = preg_replace('~/+~', '/', trim($dir)) ?? '';

        return $dir === '/' ? $dir : rtrim($dir, '/');
    }

    /** The path with its existing part resolved by the disk (links followed); the part not made yet appended as typed */
    private static function resolved(string $dir): string
    {
        $dir = self::normalize($dir);
        $rest = '';
        while ($dir !== '/' && $dir !== '' && ! file_exists($dir)) {
            $rest = '/'.basename($dir).$rest;
            $dir = dirname($dir);
        }
        $real = realpath($dir === '' ? '/' : $dir);

        return rtrim($real === false ? $dir : $real, '/').$rest;
    }

    /**
     * Review of R6p: inside a folder that public/ links to (Laravel's public/storage → storage/app/public, or any other
     * link there): nginx serves it too. The public disk's root counts even before `storage:link` is run.
     */
    private static function publiclyLinked(string $real): bool
    {
        $targets = [storage_path('app/public'), (string) config('filesystems.disks.public.root')];
        foreach (array_keys((array) config('filesystems.links', [])) as $link) {
            $targets[] = (string) $link;
        }
        foreach ((array) glob(rtrim(public_path(), '/').'/{,.}*', GLOB_BRACE) as $entry) {
            if (is_link($entry)) {
                $targets[] = $entry;
            }
        }
        foreach (array_filter($targets) as $target) {
            if (self::inside($real, $target)) {
                return true;
            }
        }

        return false;
    }

    private static function inside(string $path, string $base): bool
    {
        $base = self::resolved($base);

        return $path === $base || str_starts_with($path.'/', $base.'/');
    }
}

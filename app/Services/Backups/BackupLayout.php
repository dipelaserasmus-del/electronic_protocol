<?php

namespace App\Services\Backups;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * R6z (owner, 2026-12-05): the backups' folders and files have English names. Backups made before keep working: this
 * renames their folders once, on the same disk (instant, nothing copied), and the paths the database holds for them:
 *
 *   plires/            → full-backups/
 *   plires/antigrafa/  → full-backups/copies/
 *   plires/arxeia/     → full-backups/store/
 *   plires/etisia/     → full-backups/yearly/
 *
 * Inside, the old names stay (a backup «plires-…» with «vasi.sql.gz», «etos-<year>.zip», «imerisio-….zip»): the manifest
 * names its database file, and the name patterns accept both. Run by the migration for the app's own folder and the
 * chosen one, and at each full-backup run (under its lock) for a chosen folder that was not available then (a USB
 * disk unplugged during the update).
 */
final class BackupLayout
{
    public const LEGACY_ROOT = 'plires';

    /** @var (callable(string, string): bool)|null the rename (tests make it fail: permissions cannot stop root) */
    public static $renamer = null;

    private static function move(string $from, string $to): bool
    {
        return self::$renamer !== null ? (bool) (self::$renamer)($from, $to) : @rename($from, $to);
    }

    /** old sub-folder => new one, inside the full backups' folder */
    public const LEGACY_DIRS = ['antigrafa' => FullBackups::DIR, 'arxeia' => FileStore::DIR, 'etisia' => YearArchives::DIR];

    /**
     * The folders that may hold an old layout: the app's own (storage/app/arxeio/backups) and the chosen one.
     *
     * @return list<string>
     */
    public static function parents(): array
    {
        $parents = [dirname(Storage::disk('local')->path(BackupDestination::FULL_DEFAULT_DIR))];
        if (($chosen = BackupDestination::chosen()) !== null) {
            $parents[] = rtrim($chosen, '/');
        }
        // review of R6z: a folder chosen before the current one still holds backups the rows name (the setting changes,
        // the backups stay where they were): every old root a row points to
        if (Schema::hasTable('full_backups')) {
            foreach (DB::table('full_backups')->where('directory', 'like', '%/'.self::LEGACY_ROOT)->distinct()->pluck('directory') as $dir) {
                $parents[] = dirname((string) $dir);
            }
        }
        if (Schema::hasTable('year_archives')) {
            foreach (DB::table('year_archives')->where('directory', 'like', '%/'.self::LEGACY_ROOT.'/etisia')->distinct()->pluck('directory') as $dir) {
                $parents[] = dirname((string) $dir, 2);
            }
        }

        return array_values(array_unique($parents));
    }

    /** Every parent; true when nothing old is left anywhere it could look */
    public static function adoptAll(): bool
    {
        $done = true;
        foreach (self::parents() as $parent) {
            $done = self::adopt($parent) && $done;
        }

        return $done;
    }

    /**
     * Renames <parent>/plires and its three sub-folders, then the rows that name them. True when there is nothing old
     * left there (renamed now, or nothing to rename); false when it could not (logged; tried again at the next run).
     */
    public static function adopt(string $parent): bool
    {
        $old = rtrim($parent, '/').'/'.self::LEGACY_ROOT;
        $new = rtrim($parent, '/').'/'.BackupDestination::FULL_SUBDIR;
        if (! is_dir($old)) {
            // already renamed: rows with the old path may still come back (an emergency restore of a database dumped
            // before the rename); the update matches nothing otherwise
            if (is_dir($new)) {
                self::moveRows($old, $new);
            }

            return true;
        }
        if (file_exists($new)) {
            // both: one made by hand, or a half-done earlier run; never merged blindly
            Log::warning('Backups: both the old and the new folder exist, nothing renamed', ['old' => $old, 'new' => $new]);

            return false;
        }
        foreach (self::LEGACY_DIRS as $from => $to) {
            if (is_dir("$old/$from") && ! file_exists("$old/$to") && ! self::move("$old/$from", "$old/$to")) {
                Log::warning('Backups: an old folder could not be renamed', ['folder' => "$old/$from"]);

                return false;
            }
        }
        if (! self::move($old, $new)) {
            Log::warning('Backups: the old folder could not be renamed', ['folder' => $old]);

            return false;
        }
        self::moveRows($old, $new);
        Log::info('Backups: old folder names renamed to English', ['folder' => $new]);

        return true;
    }

    /** The paths the database holds: full backups and restores (the root), year archives (root/etisia) */
    private static function moveRows(string $old, string $new): void
    {
        DB::transaction(function () use ($old, $new) {
            foreach (['full_backups', 'full_restores'] as $table) {
                if (Schema::hasTable($table) && Schema::hasColumn($table, 'directory')) {
                    DB::table($table)->where('directory', $old)->update(['directory' => $new]);
                    DB::table($table)->where('directory', $old.'/')->update(['directory' => $new]);
                }
            }
            if (Schema::hasTable('year_archives')) {
                DB::table('year_archives')->where('directory', $old.'/etisia')
                    ->update(['directory' => $new.'/'.YearArchives::DIR]);
            }
        });
    }

    /** The lock the full backups take: no backup or restore writes while the folders are renamed */
    public static function adoptAllLocked(): bool
    {
        $lock = Cache::lock('full-backup', 600);
        if (! $lock->get()) {
            return false;   // a backup runs: its next run does it
        }
        try {
            return self::adoptAll();
        } finally {
            $lock->release();
        }
    }
}

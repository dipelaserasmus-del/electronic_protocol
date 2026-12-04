<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * R6q: which code and which database shape the app is at, for the full backup's manifest (a restore checks that a
 * backup is not from a newer version: R6s). Read from the files of .git (the container has no git program); a
 * worktree's «.git» file is followed. Null when it cannot be told.
 */
final class AppVersion
{
    public static function commit(): ?string
    {
        $git = base_path('.git');
        if (is_file($git) && preg_match('/^gitdir:\s*(.+)$/m', (string) @file_get_contents($git), $m)) {
            $git = str_starts_with(trim($m[1]), '/') ? trim($m[1]) : base_path(trim($m[1]));
        }
        $head = trim((string) @file_get_contents($git.'/HEAD'));
        if (preg_match('/^[0-9a-f]{40}$/', $head)) {
            return $head;
        }
        if (! preg_match('/^ref:\s*(\S+)$/', $head, $m)) {
            return null;
        }
        $ref = $m[1];
        // a worktree keeps its HEAD but shares the refs of the main repository (commondir)
        $common = is_file($git.'/commondir') ? realpath($git.'/'.trim((string) file_get_contents($git.'/commondir'))) : $git;
        foreach (array_unique([$git, $common]) as $dir) {
            $sha = trim((string) @file_get_contents($dir.'/'.$ref));
            if (preg_match('/^[0-9a-f]{40}$/', $sha)) {
                return $sha;
            }
            foreach (@file($dir.'/packed-refs') ?: [] as $line) {
                if (preg_match('/^([0-9a-f]{40}) '.preg_quote($ref, '/').'$/', trim($line), $p)) {
                    return $p[1];
                }
            }
        }

        return null;
    }

    /** The newest migration run (by its dated name): the database's shape */
    public static function lastMigration(): ?string
    {
        return DB::table('migrations')->max('migration');
    }
}

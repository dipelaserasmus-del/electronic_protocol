<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * R6q: which code and which database shape the app is at, for the full backup's manifest (a restore checks that a
 * backup is not from a newer version: R6s). Read from the files of .git, without the git program; a worktree's «.git»
 * file is followed. Null when it cannot be told. W06: label() is the version shown on «Πληροφορίες».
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

    /**
     * W06 (owner, 2026-12-13): the installed version for people, «2026-12-13 (57b1ba65)»: the date and short id of the
     * code's last commit, the two `./ops.sh update` prints. The date needs the git program (the image has it for
     * Composer); without its answer the id alone. Null when the commit cannot be told.
     */
    public static function label(): ?string
    {
        $commit = self::commit();
        if ($commit === null) {
            return null;
        }
        $short = substr($commit, 0, 8);
        try {
            // --git-dir: no «dubious ownership» error, the web server does not own the code folder
            $result = Process::timeout(5)->run([
                'git', '--git-dir='.base_path('.git'), '--no-pager', 'log', '-1', '--no-show-signature', '--date=short', '--format=%cd', $commit,
            ]);
            $date = $result->successful() ? trim($result->output()) : '';
        } catch (Throwable) {
            $date = '';   // no git program, or no answer in time
        }

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? "$date ($short)" : $short;
    }

    /** The newest migration run (by its dated name): the database's shape */
    public static function lastMigration(): ?string
    {
        return DB::table('migrations')->max('migration');
    }
}

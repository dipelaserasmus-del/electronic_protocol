<?php

namespace App\Console\Commands;

use App\Exceptions\TwoLanguageException;
use App\Models\FullBackup;
use App\Models\FullRestore;
use App\Services\Backups\FullRestores;
use Illuminate\Console\Command;

/**
 * R6s: restore a full backup now, in this process (the system operator: `./ops.sh restore-full <name>`), the same way
 * the page does through the scheduler: checked first, the application closed, a safety backup, the database and the
 * files replaced, put back on a failure. --list: the full backups that can be restored. --recover=<folder>: the
 * emergency way back when a restore and its roll-back both failed (the folder the failure's message names): no table
 * is needed (review of R6s).
 */
class FullRestoreCommand extends Command
{
    protected $signature = 'backups:restore {backup? : the full backup\'s name (full-…)} {--list : the full backups}'
        .' {--recover= : emergency: a backup\'s folder (.../full-backups/copies/full-…), without reading the database}';

    protected $description = 'Restore a full backup (the database and the files)';

    public function handle(FullRestores $restores): int
    {
        if (($folder = $this->option('recover')) !== null) {
            try {
                $manifest = $restores->recover((string) $folder);
            } catch (\Throwable $e) {
                $this->error(TwoLanguageException::english($e));

                return self::FAILURE;
            }
            $this->info('Restored from the folder '.$folder.' ('.count($manifest['files']).' files). '
                .'Backups newer than this one stay in their folder, off the list.');

            return self::SUCCESS;
        }
        if ($this->option('list') || ! $this->argument('backup')) {
            foreach (FullBackup::where('status', FullBackup::OK)->orderByDesc('id')->limit(30)->get() as $b) {
                $this->line($b->name.'  '.$b->kind.'  '.$b->protocols.' protocols'.($b->verify_status ? '  check: '.$b->verify_status : ''));
            }

            return $this->argument('backup') ? self::SUCCESS : ($this->option('list') ? self::SUCCESS : self::FAILURE);
        }
        $backup = FullBackup::where('name', $this->argument('backup'))->where('status', FullBackup::OK)->first();
        if ($backup === null) {
            $this->error('There is no good full backup by that name (backups:restore --list).');

            return self::FAILURE;
        }
        try {
            $restore = $restores->performNow($backup);
        } catch (\RuntimeException $e) {
            $this->error(TwoLanguageException::english($e));

            return self::FAILURE;
        }
        if ($restore->status === FullRestore::OK) {
            $this->info('Restored '.$backup->name.'. The backup of the state before it: '
                .(FullBackup::find($restore->safety_backup_id)?->name ?? '—'));

            return self::SUCCESS;
        }
        $this->error($restore->status.': '.$restore->error);

        return self::FAILURE;
    }
}

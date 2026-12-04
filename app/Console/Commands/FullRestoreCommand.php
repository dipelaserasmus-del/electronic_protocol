<?php

namespace App\Console\Commands;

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
    protected $signature = 'backups:restore {backup? : το όνομα του πλήρους αντιγράφου (full-…)} {--list : τα πλήρη αντίγραφα}'
        .' {--recover= : έκτακτη ανάγκη: ο φάκελος ενός αντιγράφου (.../full-backups/copies/full-…), χωρίς να διαβαστεί η βάση}';

    protected $description = 'Επαναφορά ενός πλήρους αντιγράφου ασφαλείας (βάση και αρχεία)';

    public function handle(FullRestores $restores): int
    {
        if (($folder = $this->option('recover')) !== null) {
            try {
                $manifest = $restores->recover((string) $folder);
            } catch (\Throwable $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }
            $this->info('Ολοκληρώθηκε η επαναφορά από τον φάκελο '.$folder.' ('.count($manifest['files']).' αρχεία). '
                .'Αντίγραφα νεότερα από αυτό μένουν στον φάκελό τους, εκτός λίστας.');

            return self::SUCCESS;
        }
        if ($this->option('list') || ! $this->argument('backup')) {
            foreach (FullBackup::where('status', FullBackup::OK)->orderByDesc('id')->limit(30)->get() as $b) {
                $this->line($b->name.'  '.$b->kind.'  '.$b->protocols.' πρωτόκολλα'.($b->verify_status ? '  έλεγχος: '.$b->verify_status : ''));
            }

            return $this->argument('backup') ? self::SUCCESS : ($this->option('list') ? self::SUCCESS : self::FAILURE);
        }
        $backup = FullBackup::where('name', $this->argument('backup'))->where('status', FullBackup::OK)->first();
        if ($backup === null) {
            $this->error('Δεν υπάρχει καλό πλήρες αντίγραφο με αυτό το όνομα (backups:restore --list).');

            return self::FAILURE;
        }
        try {
            $restore = $restores->performNow($backup);
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        if ($restore->status === FullRestore::OK) {
            $this->info('Ολοκληρώθηκε η επαναφορά του '.$backup->name.'. Αντίγραφο της προηγούμενης κατάστασης: '
                .(FullBackup::find($restore->safety_backup_id)?->name ?? '—'));

            return self::SUCCESS;
        }
        $this->error($restore->status.': '.$restore->error);

        return self::FAILURE;
    }
}

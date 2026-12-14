<?php

namespace App\Console\Commands;

use App\Models\DailyBackup;
use App\Services\Backups\DailyBackups;
use Illuminate\Console\Command;

/**
 * R6p: the daily backup. Run every minute by the scheduler container (routes/console.php); does something only when a
 * backup is due (DailyBackups::due()). --now: one now, as «Αντίγραφο τώρα» on the backups page (for the sysops).
 */
class DailyBackupCommand extends Command
{
    protected $signature = 'backups:daily {--now : one backup now, whatever its set time}';

    protected $description = 'Daily backup (the day\'s protocols with their attachments, and the database if asked for)';

    public function handle(DailyBackups $backups): int
    {
        if ($this->option('now')) {
            $run = $backups->runNow(null);
            if ($run === null) {
                $this->warn('A backup is already running.');
                return self::FAILURE;
            }
            $runs = [$run];
        } else {
            $runs = $backups->runDue();
        }
        foreach ($runs as $r) {
            $line = $r->day->format('d/m/Y').': '.($r->status === DailyBackup::OK ? 'done, '.$r->directory.'/'.$r->archive : 'ERROR: '.$r->error);
            $r->status === DailyBackup::OK ? $this->info($line) : $this->error($line);
        }

        return collect($runs)->contains(fn ($r) => $r->status !== DailyBackup::OK) ? self::FAILURE : self::SUCCESS;
    }
}

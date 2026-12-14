<?php

namespace App\Console\Commands;

use App\Services\Archive\DetachedYears;
use App\Services\Archive\YearDetach;
use Illuminate\Console\Command;

/**
 * AR01c: the guard of the years detached to ΑΡΙΑΔΝΗ (DetachedYears::guard()), every minute by the scheduler: the
 * ledgers merged and written again, a removed year's rows deleted again after a raw load, the backups let go of its
 * files. `--heal`: the same at once, after the system operator loaded a database (ops.sh restore, import-old) and
 * before the application opens. AR01b: then the two steps asked for on «Παλαιά έτη (ΑΡΙΑΔΝΗ)» (YearDetach::work()):
 * the lock's check, the removal; never with --heal (the application is closed then).
 */
class ArchiveDetachCommand extends Command
{
    protected $signature = 'archive:detach {--heal : after a database was loaded by hand: the record merged and a removed year\'s rows deleted again, now}';

    protected $description = 'The archive of old years (ΑΡΙΑΔΝΗ): the detached years stay out of the application (also after a restore)';

    public function handle(): int
    {
        DetachedYears::forget();
        $done = DetachedYears::guard();
        foreach ($done['purged'] as $year) {
            $this->line("$year removed again (a database load had brought it back).");
        }
        foreach ($done['released'] as $year) {
            $this->line("The backups let go of the files of $year.");
        }
        if ($this->option('heal')) {
            $hidden = DetachedYears::hidden();
            $this->line($hidden === [] ? 'No detached year.' : 'Detached or locked years (out of the application): '.implode(', ', $hidden).'.');

            return self::SUCCESS;
        }
        $worked = app(YearDetach::class)->work();
        if ($worked === null) {
            $this->line('Another backup job is under way; tried again in a minute.');
        }
        foreach ($worked ?? [] as $year) {
            $this->line("Year $year: ".DetachedYears::state($year).'.');
        }

        return self::SUCCESS;
    }
}

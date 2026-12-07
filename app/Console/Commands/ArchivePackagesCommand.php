<?php

namespace App\Console\Commands;

use App\Services\Archive\YearPackages;
use Illuminate\Console\Command;

/**
 * AR01a: the year packages asked for on «Παλαιά έτη (ΑΡΙΑΔΝΗ)», and their checks (YearPackages::work()). Run every minute
 * by the scheduler container, in the background: a year is about 72 GB.
 */
class ArchivePackagesCommand extends Command
{
    protected $signature = 'archive:packages';

    protected $description = 'Αρχείο παλαιών ετών (ΑΡΙΑΔΝΗ): γράφει και ελέγχει τα πακέτα ετών που ζητήθηκαν';

    public function handle(YearPackages $packages): int
    {
        $done = $packages->work();
        if ($done === null) {
            $this->line('Περιμένει: τρέχει πλήρες αντίγραφο ή επαναφορά.');
        }
        foreach ($done ?? [] as $p) {
            $this->line($p->year.': '.$p->status.($p->error ? ' — '.strtok($p->error, "\n") : '').($p->check_status ? ' (έλεγχος: '.$p->check_status.')' : ''));
        }

        return self::SUCCESS;
    }
}

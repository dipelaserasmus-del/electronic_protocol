<?php

namespace App\Console\Commands;

use App\Services\Logs\LogRetention;
use Illuminate\Console\Command;

/** Z25: the log files' retention (LOG_DAILY_DAYS, 30 by default); run daily by the scheduler container */
class PruneLogsCommand extends Command
{
    protected $signature = 'logs:prune';

    protected $description = 'Αρχεία καταγραφής: σβήνει όσα είναι παλαιότερα από LOG_DAILY_DAYS ημέρες';

    public function handle(LogRetention $retention): int
    {
        $deleted = $retention->prune();
        $this->line('Αρχεία καταγραφής που σβήστηκαν ('.LogRetention::days().' ημέρες): '.($deleted ? implode(', ', $deleted) : 'κανένα'));

        return self::SUCCESS;
    }
}

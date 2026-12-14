<?php

namespace App\Console\Commands;

use App\Services\Logs\LogRetention;
use Illuminate\Console\Command;

/** Z25: the log files' retention (LOG_DAILY_DAYS, 30 by default); run daily by the scheduler container */
class PruneLogsCommand extends Command
{
    protected $signature = 'logs:prune';

    protected $description = 'Log files: deletes those older than LOG_DAILY_DAYS days';

    public function handle(LogRetention $retention): int
    {
        $deleted = $retention->prune();
        $this->line('Log files deleted ('.LogRetention::days().' days): '.($deleted ? implode(', ', $deleted) : 'none'));

        return self::SUCCESS;
    }
}

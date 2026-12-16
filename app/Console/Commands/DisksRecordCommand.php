<?php

namespace App\Console\Commands;

use App\Services\Disks\HostDisks;
use Illuminate\Console\Command;

/** P21: today's row of each drive (from ./ops.sh disk-report) and of the application's size, for the forecast; hourly */
class DisksRecordCommand extends Command
{
    protected $signature = 'disks:record';

    protected $description = 'Free space: records today\'s figures of the drives and of the application\'s size';

    public function handle(): int
    {
        $rows = HostDisks::record();
        $this->line($rows > 0 ? "Drives recorded: $rows." : 'No recent report from the server (./ops.sh disk-report): only the application\'s size recorded.');

        return self::SUCCESS;
    }
}

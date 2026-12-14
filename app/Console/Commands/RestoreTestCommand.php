<?php

namespace App\Console\Commands;

use App\Exceptions\TwoLanguageException;
use App\Models\RestoreTest;
use App\Services\Backups\RestoreTests;
use Illuminate\Console\Command;

/**
 * R6v: a test restore now, in this process, for the system operator (`./ops.sh restore-test`, after it grants the right
 * to create the scratch database). The scheduler makes the monthly one through `backups:full`.
 */
class RestoreTestCommand extends Command
{
    protected $signature = 'backups:restore-test';

    protected $description = 'Test restore: the newest full backup loaded into a separate scratch database and checked (the application does not change)';

    public function handle(RestoreTests $tests): int
    {
        $this->line('Scratch database: '.RestoreTests::scratchName());
        try {
            $test = $tests->runNow();
        } catch (\RuntimeException $e) {
            $this->error(TwoLanguageException::english($e));

            return self::FAILURE;
        }
        $r = $test->results ?? [];
        if ($test->status === RestoreTest::OK) {
            $this->info('Ok: '.$test->backup_name.' ('.($r['counts']['protocols'] ?? 0).' protocols, '.($r['counts']['attachments'] ?? 0)
                .' attachments, '.($r['files'] ?? 0).' files, '.$test->seconds().' s)');
            if (($r['attachments_without_file'] ?? 0) > 0) {
                $this->warn($r['attachments_without_file'].' attachment(s) already without a file in the application when the backup was made.');
            }

            return self::SUCCESS;
        }
        $this->error('ERROR'.($test->backup_name ? ' ('.$test->backup_name.')' : '').': '.$test->error);

        return self::FAILURE;
    }
}

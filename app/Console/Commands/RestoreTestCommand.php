<?php

namespace App\Console\Commands;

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

    protected $description = 'Δοκιμαστική επαναφορά: το νεότερο πλήρες αντίγραφο σε χωριστή βάση δοκιμής, ελεγμένο (η εφαρμογή δεν αλλάζει)';

    public function handle(RestoreTests $tests): int
    {
        $this->line('Βάση δοκιμής: '.RestoreTests::scratchName());
        try {
            $test = $tests->runNow();
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $r = $test->results ?? [];
        if ($test->status === RestoreTest::OK) {
            $this->info('Εντάξει: '.$test->backup_name.' ('.($r['counts']['protocols'] ?? 0).' πρωτόκολλα, '.($r['counts']['attachments'] ?? 0)
                .' συνημμένα, '.($r['files'] ?? 0).' αρχεία, '.$test->seconds().' δευτ.)');
            if (($r['attachments_without_file'] ?? 0) > 0) {
                $this->warn($r['attachments_without_file'].' συνημμένα χωρίς αρχείο ήδη στην εφαρμογή τη στιγμή του αντιγράφου.');
            }

            return self::SUCCESS;
        }
        $this->error('ΣΦΑΛΜΑ'.($test->backup_name ? ' ('.$test->backup_name.')' : '').': '.$test->error);

        return self::FAILURE;
    }
}

<?php

namespace App\Console\Commands;

use App\Services\Mail\InboxSync;
use Illuminate\Console\Command;

/**
 * R5zj: the inbox's e-mails downloaded in the background (App\Services\Mail\InboxSync), every minute by the scheduler
 * container (routes/console.php); it decides by itself whether it is time. --now: without waiting for it.
 * R5zk: before it, the e-mails registered without the mail server are moved (InboxMover).
 */
class InboxSyncCommand extends Command
{
    /** Longest a run may take, in seconds: a server that sends a byte at a time never times out by itself */
    public const HARD_LIMIT = 900;

    protected $signature = 'inbox:sync {--now : χωρίς αναμονή για την επόμενη ώρα ελέγχου}';

    protected $description = 'Μεταφορά των email που καταχωρίστηκαν χωρίς τον διακομιστή και λήψη των εισερχόμενων στο παρασκήνιο (Ρυθμίσεις → Εισερχόμενα)';

    public function handle(InboxSync $sync): int
    {
        // files made by root could not be written by the web application afterwards: the inbox would stop working
        if (function_exists('posix_geteuid') && posix_geteuid() === 0 && ! app()->runningUnitTests()) {
            $this->error('Not as root: docker compose exec -u www-data app php artisan inbox:sync');

            return self::FAILURE;
        }
        if (function_exists('pcntl_alarm') && ! app()->runningUnitTests()) {
            pcntl_alarm(self::HARD_LIMIT);   // ends the process: the next run starts clean
        }
        if ($this->option('now')) {
            InboxSync::askNow();
            \App\Services\Mail\InboxMover::askNow();
        }
        // R5zk: first what was registered without the mail server, also when the download is off
        $this->line('moves: '.app(\App\Services\Mail\InboxMover::class)->run());
        $this->line('inbox:sync: '.$sync->run());

        return self::SUCCESS;   // a mail server that does not answer is not a failed job (InboxSync logs it once)
    }
}

<?php

namespace App\Console\Commands;

use App\Services\Mail\ReceiptRetries;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/** R5zl: the receipts that wait for the outgoing mail server (App\Services\Mail\ReceiptRetries), every minute by the scheduler */
class ReceiptsRetryCommand extends Command
{
    protected $signature = 'receipts:retry {--now : χωρίς αναμονή για την επόμενη ώρα προσπάθειας}';

    protected $description = 'Αποστολή των αποδείξεων παραλαβής που δεν στάλθηκαν (Ρυθμίσεις → Ειδοποιήσεις)';

    public function handle(): int
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0 && ! app()->runningUnitTests()) {
            $this->error('Not as root: docker compose exec -u www-data app php artisan receipts:retry');

            return self::FAILURE;
        }
        if (function_exists('pcntl_alarm') && ! app()->runningUnitTests()) {
            pcntl_alarm(ReceiptRetries::HARD_LIMIT);
        }
        $mailer = (string) config('mail.default');
        if ((int) config("mail.mailers.$mailer.timeout") < ReceiptRetries::TIMEOUT) {
            config(["mail.mailers.$mailer.timeout" => ReceiptRetries::TIMEOUT]);
            Mail::purge($mailer);
        }
        if ($this->option('now')) {
            ReceiptRetries::askNow();
        }
        $this->line('receipts:retry: '.app(ReceiptRetries::class)->run());

        return self::SUCCESS;   // a mail server that does not answer is not a failed job
    }
}

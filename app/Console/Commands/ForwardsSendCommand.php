<?php

namespace App\Console\Commands;

use App\Services\Forwarding\Outbox;
use App\Services\Forwarding\SendingPause;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/** FR04: the forwarded e-mails that wait in the outbox (App\Services\Forwarding\Outbox), every minute by the scheduler */
class ForwardsSendCommand extends Command
{
    protected $signature = 'forwards:send {--now : without waiting for the next try}';

    protected $description = 'Sends the forwarded e-mails that wait («Προωθήσεις»)';

    public function handle(): int
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0 && ! app()->runningUnitTests()) {
            $this->error('Not as root: docker compose exec -u www-data app php artisan forwards:send');

            return self::FAILURE;
        }
        if (function_exists('pcntl_alarm') && ! app()->runningUnitTests()) {
            pcntl_alarm(Outbox::HARD_LIMIT);
        }
        $mailer = (string) config('mail.default');
        if (! app()->runningUnitTests() && (int) config("mail.mailers.$mailer.timeout") < Outbox::TIMEOUT) {
            config(["mail.mailers.$mailer.timeout" => Outbox::TIMEOUT]);
            Mail::purge($mailer);
        }
        if ($this->option('now')) {
            SendingPause::forget();
        }
        $this->line('forwards:send: '.app(Outbox::class)->run());

        return self::SUCCESS;   // a mail server that does not answer is not a failed job
    }
}

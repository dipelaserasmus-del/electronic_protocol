<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * B09: all outgoing e-mail goes through here.
 *
 * The old code used the SwiftMailer API ($message->setBody(), Mail::failures()) removed in Laravel 9,
 * so every send crashed with HTTP 500 after the protocol had already been saved.
 * A failed send must never break the user's action: it is logged and reported as `false`.
 */
class OutgoingMail
{
    /** Last error message (for the user notification), null after a successful send. */
    public ?string $lastError = null;

    /** R5zl: what the failure means for trying again (Mail\SendFailure), null after a successful send */
    public ?string $lastFailure = null;

    /** R5zl: the refusal was about the account, not this e-mail (Mail\SendFailure::aboutUs) */
    public bool $lastAboutUs = false;

    /**
     * @param string|null $mailer  null = default mailer; 'intra-mail' = mailer for internal notifications
     * @param array<string, array{data: string, mime: string}> $inline  R7a: pictures the HTML shows as `cid:<name>`
     * @param string|null $messageId  R5zl: its own Message-ID, so that mail servers and programs know a second copy as the same e-mail
     */
    public function sendHtml(string $to, string $subject, string $html, ?string $mailer = null, array $inline = [], ?string $messageId = null): bool
    {
        $this->lastError = $this->lastFailure = null;
        $this->lastAboutUs = false;
        try {
            Mail::mailer($mailer)->html($html, function ($message) use ($to, $subject, $inline, $messageId) {
                if ($messageId !== null) {
                    $message->getHeaders()->addIdHeader('Message-ID', $messageId);
                    $message->getHeaders()->addTextHeader('Auto-Submitted', 'auto-generated');   // RFC 3834: no automatic replies to it
                }
                $message->to($to)->subject($subject);
                foreach ($inline as $name => $part) {
                    $message->embedData($part['data'], $name, $part['mime']);
                }
                if ($from = config('mail.from.address')) {
                    $message->from($from, config('mail.from.name'));
                }
            });
            return true;
        } catch (\Throwable $e) {
            $this->lastError = $e->getMessage();
            $this->lastFailure = \App\Services\Mail\SendFailure::of($e);
            $this->lastAboutUs = \App\Services\Mail\SendFailure::aboutUs($e);
            Log::warning('Outgoing e-mail failed', ['to' => $to, 'subject' => $subject, 'mailer' => $mailer, 'error' => $e->getMessage()]);
            return false;
        }
    }
}

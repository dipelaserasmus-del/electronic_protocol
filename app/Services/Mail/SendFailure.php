<?php

namespace App\Services\Mail;

use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;

/**
 * R5zl: what a failed send means for trying it again, from the point the conversation with the server had reached
 * (Symfony keeps it on the exception). What matters most: an e-mail that may have been sent is never sent again by itself.
 */
final class SendFailure
{
    /** the server could not be reached, did not answer or refuses everybody: nothing can be sent now */
    public const SERVER = 'server';
    /** refused for now, for this address */
    public const LATER = 'later';
    /** refused for good: a wrong address, or the e-mail itself */
    public const REFUSED = 'refused';
    /** the whole e-mail was given and no answer came: it may have been sent */
    public const UNSURE = 'unsure';

    public static function of(\Throwable $e): string
    {
        while (! $e instanceof TransportException && $e->getPrevious() !== null) {
            $e = $e->getPrevious();
        }
        if (! $e instanceof TransportException) {
            return self::REFUSED;   // the e-mail could not even be made
        }
        $said = $e->getDebug();
        $code = $e instanceof UnexpectedResponseException ? (int) $e->getCode() : 0;
        if (preg_match('/ < 354/', $said) === 1) {
            return match (true) {
                $code >= 500 => self::REFUSED,
                $code >= 400 => self::LATER,
                default => self::UNSURE,
            };
        }
        if (str_contains($said, '> RCPT TO:') && $code > 0 && $code !== 421) {
            // 5.7.x is a rule of the server about who sends and how much, not about this address
            return in_array($code, [501, 550, 551, 553], true) && preg_match('/\b5\.7\.\d/', $e->getMessage()) !== 1 ? self::REFUSED : self::LATER;
        }

        return self::SERVER;
    }
}

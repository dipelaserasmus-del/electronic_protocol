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
    /** refused before any address was given: the login, the sender. It says nothing about this receipt */
    public const BLOCKED = 'blocked';
    /** refused for now, for this address */
    public const LATER = 'later';
    /** refused for good: a wrong address, or the e-mail itself */
    public const REFUSED = 'refused';
    /** the server had begun to take the e-mail and did not refuse it for good: it may have been sent */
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
        // From «DATA» on the e-mail's own text may be at the server. Only a final «no» proves that it was not sent; a «later» is
        // not trusted either: a filter may have passed it on.
        if (str_contains($said, '> DATA')) {
            return $code >= 500 ? self::REFUSED : self::UNSURE;
        }
        if (str_contains($said, '> RCPT TO:')) {
            return match (true) {
                $code === 0 || $code === 421 => self::SERVER,
                $code >= 500 && ! self::aboutUs($e) => self::REFUSED,
                default => self::LATER,
            };
        }

        // a login refused, and the connection closed before the other way to log in: the refusal is only in what was said
        $login = preg_match('/> AUTH .* < 5\d\d/s', $said) === 1 && ! str_contains($said, '> MAIL FROM:');

        return self::aboutUs($e) || $login || $code >= 500 || ($code >= 400 && str_contains($said, '> MAIL FROM:')) ? self::BLOCKED : self::SERVER;
    }

    /**
     * The server speaks of the account (how much it sends, whether it may), not of this receipt: asking again soon is what would
     * make it a suspect. In doubt yes: the cost is a pause.
     */
    public static function aboutUs(\Throwable $e): bool
    {
        $text = $e->getMessage();
        if (preg_match('/\b5\.2\.[12]\b|mailbox (is )?full/i', $text) === 1) {
            return false;   // the recipient's mailbox
        }

        return ($e instanceof UnexpectedResponseException && in_array((int) $e->getCode(), [530, 534, 535, 554], true))
            || preg_match('/\b[45]\.(7\.\d+|4\.5|5\.3|1\.8)\b|authenticat|limit|quota|exceeded|too (many|much)|\brate\b|blocked|suspended|spam|polic(y|ies)|blacklist|reputation/i', $text) === 1;
    }
}

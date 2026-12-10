<?php

namespace App\Support\Mail;

/**
 * Z33 (C19): an e-mail's HTML made safe to draw in the application's sandboxed frames (the inbox's HTML frame,
 * `InboxController::html()`, and the .eml preview, `Attachments\Preview::mail()`).
 *
 * The frames' CSP (`default-src 'none'`, no scripts) blocks what is loaded, but not everything that reaches outside:
 * DNS prefetching and preconnect hints (`<link rel="dns-prefetch" href="//u123.track.example">`) are resolved by the
 * browser even then, and `<meta http-equiv="refresh">` navigates the frame; either tells the sender when the e-mail
 * was opened. So every `<link>`, `<meta>` and `<base>` goes, and the elements the sandbox blocks anyway (scripts, frames,
 * objects) with their contents. The e-mail's own styles and body stay.
 */
final class MailHtml
{
    /** Elements removed with their contents */
    private const CONTAINERS = 'script|iframe|object|embed|frameset|frame|noscript|template';

    /** Elements removed where they open (no contents, or what is left of a container the first pattern could not match) */
    private const TAGS = 'script|iframe|object|embed|frameset|frame|noscript|template|applet|meta|base|link';

    public static function strip(string $html): string
    {
        $out = preg_replace('~<('.self::CONTAINERS.')\b.*?</\1\s*>~is', '', $html);
        // the regex gave up (PCRE's limits on a large e-mail): the tags alone go below, their contents stay as text
        $out = preg_replace('~<('.self::TAGS.')\b[^>]*+>?~i', '', $out ?? $html);
        if ($out === null) {
            // never the HTML as it was: the tags are made text
            $tags = explode('|', self::TAGS);
            $out = str_ireplace(array_map(fn ($t) => "<$t", $tags), array_map(fn ($t) => "&lt;$t", $tags), $html);
        }

        return $out;
    }
}

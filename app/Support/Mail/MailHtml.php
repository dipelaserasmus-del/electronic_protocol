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

    /** Elements removed where they open (no contents, or a container that never closes) */
    private const TAGS = 'script|iframe|object|embed|frameset|frame|noscript|template|applet|meta|base|link';

    public static function strip(string $html): string
    {
        $out = self::containers($html);
        // the search failed (PCRE's limits): the tags alone go below, their contents stay as text
        $out = self::tags($out ?? $html);
        if ($out === null) {
            // never the HTML as it was: the tags are made text
            $tags = explode('|', self::TAGS);
            $out = str_ireplace(array_map(fn ($t) => "<$t", $tags), array_map(fn ($t) => "&lt;$t", $tags), $html);
        }

        return $out;
    }

    /**
     * Each container removed from where it opens to where it first closes; one that never closes stays for tags().
     * Z33 review (R16): in time linear in the HTML. The pattern `<(…)\b.*?</\1\s*>` searched the rest of the e-mail
     * for the end of each container that has none (`<embed>` is void), so 60,000 of them kept a PHP worker busy for
     * about 12 s on every view; now each container's next closing tag is looked for once and remembered.
     */
    private static function containers(string $html): ?string
    {
        $out = '';
        $at = 0;
        $closes = [];   // container => [offset, length] of its next closing tag after the scan point, or false: none
        while (($found = preg_match('~<('.self::CONTAINERS.')\b~i', $html, $open, PREG_OFFSET_CAPTURE, $at)) === 1) {
            $start = $open[0][1];
            $name = strtolower($open[1][0]);
            $after = $start + strlen($open[0][0]);
            $close = $closes[$name] ?? null;
            if ($close === null || ($close !== false && $close[0] < $after)) {
                $ok = preg_match('~</'.$name.'\s*+>~i', $html, $end, PREG_OFFSET_CAPTURE, $after);
                if ($ok === false) {
                    return null;
                }
                $close = $closes[$name] = $ok === 1 ? [$end[0][1], strlen($end[0][0])] : false;
            }
            if ($close === false) {
                $out .= substr($html, $at, $after - $at);
                $at = $after;
                continue;
            }
            self::cut($out, substr($html, $at, $start - $at));
            $at = $close[0] + $close[1];
        }

        return $found === false ? null : $out.substr($html, $at);
    }

    /** Every tag of TAGS removed where it opens, to its `>` (or the end) */
    private static function tags(string $html): ?string
    {
        $out = '';
        $at = 0;
        while (($found = preg_match('~<(?:'.self::TAGS.')\b[^>]*+>?~i', $html, $tag, PREG_OFFSET_CAPTURE, $at)) === 1) {
            self::cut($out, substr($html, $at, $tag[0][1] - $at));
            $at = $tag[0][1] + strlen($tag[0][0]);
        }

        return $found === false ? null : $out.substr($html, $at);
    }

    /**
     * The text before a removed element added to $out (in place: a copy each time would make it quadratic again).
     * Z33 review (R15): the two never join into a new tag. A browser reads `<li<link>nk rel=preconnect …>` as one
     * harmless tag named «li<link»; deleting the inner `<link>` alone gave a working `<link rel=preconnect>`. So where
     * something other than `>` or a space comes before the removed element, a space takes its place («<li nk …>»),
     * which ends any tag name there.
     */
    private static function cut(string &$out, string $before): void
    {
        $out .= $before;
        if ($out !== '' && strpbrk(substr($out, -1), "> \t\r\n\f") === false) {
            $out .= ' ';
        }
    }
}

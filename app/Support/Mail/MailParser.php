<?php

namespace App\Support\Mail;

use ZBateson\MailMimeParser\Message;

/**
 * The one place that turns a raw e-mail into a mail-mime-parser Message (inbox page, registration, attachments).
 *
 * Before parsing, text that some mail programs (Horde webmail, owner's examples 2026-11-16) split in the middle of a
 * Greek letter is joined again, in the message's headers and in the headers of every MIME part:
 *  - adjacent RFC 2047 encoded words (sender names, subjects, `name="=?…?="` parameters): EncodedWords::rejoin;
 *  - RFC 2231 parameter continuations (`filename*0*=utf-8''%CE; filename*1*=%91…`): one `filename*=` parameter.
 * Decoding the pieces one by one gave "??" (sender names, attachment names). Only the parsed copy changes; the raw
 * e-mail that is cached and stored with the protocol stays byte for byte as received.
 */
final class MailParser
{
    /**
     * Z33 (C12): a header block larger than this is not one (a part without headers, or made so on purpose): it is
     * passed on as it is, never split into lines in memory. Real ones are a few KB (6000 parameters: about 90 KB).
     */
    private const HEADER_BLOCK_MAX = 1 << 20;

    /** Z33 (C12): bytes copied at a time into the parser's stream */
    private const CHUNK = 1 << 18;

    public static function parse(string $raw): Message
    {
        return self::bodyCharsets(self::message($raw));
    }

    /**
     * Z33 (C14): a text or HTML body without a charset (older Greek systems, scripts using mail()) is read as UTF-8 when
     * it is valid UTF-8, else as Windows-1253: the rule of the headers (HeaderDecoder). The parser's own default,
     * ISO-8859-1, turned Greek into «ÊáëçìÝñá» (the inbox, Περίληψη, the HTML frame, the .html copy). A charset that is
     * given is followed. Attachments are read as bytes anyway (MailContent).
     *
     * Z39: a charset that is given but that the parser cannot read the body in (UTF-8 Greek labelled windows-1253: bytes
     * such as 0x9A that Windows-1253 lacks; an unknown name such as `x-unknown-8bit`) made it throw
     * UnsupportedCharsetException on every read (glibc's iconv refuses the whole text, //IGNORE or not): the inbox listed
     * the e-mail as unreadable, /viewEmailHtml gave a 500, registering failed. Such a body gets the same rule, and
     * ISO-8859-1 (every byte a character, never an exception) when neither fits. A charset the body can be read in is
     * followed, also where the bytes would be valid UTF-8 too.
     */
    private static function bodyCharsets(Message $mail): Message
    {
        $parts = [];
        for ($i = 0, $n = $mail->getTextPartCount(); $i < $n; $i++) {
            $parts[] = $mail->getTextPart($i);
        }
        for ($i = 0, $n = $mail->getHtmlPartCount(); $i < $n; $i++) {
            $parts[] = $mail->getHtmlPart($i);
        }
        foreach ($parts as $part) {
            if (! $part instanceof \ZBateson\MailMimeParser\Message\IMimePart) {
                continue;
            }
            $charset = $part->getHeaderParameter('Content-Type', 'charset');
            $declared = $charset !== null && strcasecmp($charset, 'binary') !== 0;
            if ($declared && self::readable($part, $charset)) {
                continue;
            }
            $bytes = (string) $part->getBinaryContentStream()?->getContents();
            if (mb_check_encoding($bytes, 'UTF-8')) {
                $part->setCharsetOverride('UTF-8');
            } elseif (@iconv(\App\Support\Imap\HeaderDecoder::LEGACY_CHARSET, 'UTF-8', $bytes) !== false) {
                $part->setCharsetOverride(\App\Support\Imap\HeaderDecoder::LEGACY_CHARSET);
            } elseif ($declared) {
                $part->setCharsetOverride('ISO-8859-1');   // Z39: the declared one cannot be read
            }
            // else (no charset) bytes Windows-1253 lacks: the parser's own ISO-8859-1
        }

        return $mail;
    }

    /**
     * Z39: whether the parser reads the body in its declared charset as UTF-8, without an exception. UTF-8 and US-ASCII
     * always are (mbstring: a stray byte becomes one replacement character, the rest stays); the others are read once to
     * see: the charsets only iconv knows (Windows-1253 among them) throw on one byte they lack, and a name neither knows
     * gives the bytes unconverted.
     */
    private static function readable(\ZBateson\MailMimeParser\Message\IMimePart $part, string $charset): bool
    {
        if (in_array(strtolower(trim($charset)), ['utf-8', 'utf8', 'us-ascii'], true)) {
            return true;
        }
        try {
            return mb_check_encoding((string) $part->getContentStream()?->getContents(), 'UTF-8');
        } catch (\Throwable) {
            return false;
        }
    }

    private static function message(string $raw): Message
    {
        if (! self::mayNeedJoining($raw)) {
            return Message::from($raw, false);
        }
        // Z33 (C12): the joined e-mail goes into a temporary stream (in a file past 2 MB) piece by piece; built as a
        // string it held two more copies of the e-mail at once (with the inbox page's other e-mails: past memory_limit)
        $stream = fopen('php://temp', 'r+');
        foreach (self::pieces($raw) as $piece) {
            if (is_string($piece)) {
                fwrite($stream, $piece);
                continue;
            }
            [$offset, $length] = $piece;
            for ($at = $offset, $end = $offset + $length; $at < $end; $at += self::CHUNK) {
                fwrite($stream, substr($raw, $at, min(self::CHUNK, $end - $at)));
            }
        }
        rewind($stream);

        return Message::from($stream, true);
    }

    /** The raw e-mail with split encoded words and parameter continuations joined in all its header blocks. */
    public static function normalize(string $raw): string
    {
        if (! self::mayNeedJoining($raw)) {
            return $raw;
        }
        $out = '';
        foreach (self::pieces($raw) as $piece) {
            $out .= is_string($piece) ? $piece : substr($raw, $piece[0], $piece[1]);
        }

        return $out;
    }

    /** nothing to join (also skips the walk through the header blocks for most large e-mails) */
    private static function mayNeedJoining(string $raw): bool
    {
        return str_contains($raw, '=?') || preg_match('/\*0\*?\s*=/', $raw);
    }

    /**
     * The e-mail in order, as header blocks (joined, as strings) and everything else as [offset, length] of $raw:
     * the bodies, most of the bytes, are never copied or split into lines (Z33, C12). A header block runs to the first
     * empty line; a part's header block starts after a line "--boundary" of a boundary declared before it (not after
     * the closing "--boundary--"); a header block without an empty line after it (the end of the e-mail) stays as it is.
     *
     * @return \Generator<int, string|array{int, int}>
     */
    private static function pieces(string $raw): \Generator
    {
        $length = strlen($raw);
        $boundaries = [];
        $at = 0;   // start of a header block
        while (true) {
            // the empty line that ends the header block: a line of CR/LF only (or the end, after a line end)
            if (preg_match('/\G\r*+(?:\n|\z)/', $raw, $m, 0, $at)) {
                $end = $at;
                $empty = strlen($m[0]);
            } elseif (preg_match('/\n(\r*+(?:\n|\z))/', $raw, $m, PREG_OFFSET_CAPTURE, $at)) {
                $end = $m[1][1];
                $empty = strlen($m[1][0]);
            } else {
                yield [$at, $length - $at];   // headers without a body

                return;
            }
            if ($end - $at > self::HEADER_BLOCK_MAX) {
                yield [$at, $end - $at];
            } elseif ($end > $at) {
                $block = substr($raw, $at, $end - $at);
                yield self::normalizeHeaders($block);
                foreach (self::boundaries($block) as $b) {
                    $boundaries['--'.$b] = true;
                }
            }
            $next = self::nextPart($raw, $end + $empty, $boundaries);
            if ($next === null) {
                if ($length > $end) {
                    yield [$end, $length - $end];   // the empty line and the rest
                }

                return;
            }
            yield [$end, $next - $end];   // the empty line, the body and the boundary line
            $at = $next;
        }
    }

    /**
     * Where the next part's header block starts: after the first line from $from that is "--boundary" of a boundary
     * declared so far (null: none). Only lines starting with "--" are looked at.
     *
     * @param array<string, true> $boundaries
     */
    private static function nextPart(string $raw, int $from, array $boundaries): ?int
    {
        if ($boundaries === []) {
            return null;
        }
        $length = strlen($raw);
        $line = $from;   // always the start of a line
        while ($line < $length) {
            if (substr_compare($raw, '--', $line, 2) !== 0) {
                $found = strpos($raw, "\n--", $line);
                if ($found === false) {
                    return null;
                }
                $line = $found + 1;
            }
            $eol = strpos($raw, "\n", $line);
            $lineEnd = $eol === false ? $length : $eol + 1;
            if (isset($boundaries[rtrim(substr($raw, $line, min($lineEnd - $line, 1000)), " \t\r\n")])) {
                return $lineEnd;
            }
            $line = $lineEnd;
        }

        return null;
    }

    /** One header block: each header (with its continuation lines) normalized on its own. */
    private static function normalizeHeaders(string $block): string
    {
        if (! str_contains($block, '=?') && ! preg_match('/\*0\*?\s*=/', $block)) {
            return $block;
        }
        $eol = str_contains($block, "\r\n") ? "\r\n" : "\n";
        $fields = preg_split('/(?<=\n)(?![ \t])/', $block);
        foreach ($fields as &$field) {
            $end = substr($field, strlen(rtrim($field, "\r\n")));
            $text = rtrim($field, "\r\n");
            if (preg_match('/\*0\*?\s*=/', $text)) {
                $text = self::joinContinuations($text);
            }
            if (str_contains($text, '=?')) {
                $text = EncodedWords::rejoin($text);
            }
            $field = str_replace("\r\n", $eol, $text).$end;
        }

        return implode('', $fields);
    }

    /** @return list<string> multipart boundaries declared in a header block */
    private static function boundaries(string $block): array
    {
        preg_match_all('/boundary\s*=\s*(?:"([^"]+)"|([^\s;"]+))/i', $block, $m, PREG_SET_ORDER);

        return array_map(fn (array $x) => $x[1] !== '' ? $x[1] : $x[2], $m);
    }

    /**
     * RFC 2231 continuations of a parameter (name*0*=…; name*1*=…) → one extended parameter name*=charset''…,
     * so the bytes are decoded together. Sections without "*" are plain text and are percent-encoded on the way.
     */
    private static function joinContinuations(string $field): string
    {
        $pattern = '/;\s*([A-Za-z0-9_.-]+)\*(\d+)(\*?)\s*=\s*("[^"]*"|[^;\s]*)/';
        preg_match_all($pattern, $field, $all, PREG_SET_ORDER);
        $params = [];
        foreach ($all as [, $name, $index, $extended, $value]) {
            $params[strtolower($name)][(int) $index] = [$extended === '*', trim($value, '"'), $name];
        }

        // Z17b (second security review): the sections are removed in one pass, not one pass per parameter: a header
        // with thousands of parameters took minutes (an e-mail that made the inbox fail on every visit)
        $joined = [];
        foreach ($params as $key => $sections) {
            ksort($sections);
            if (! isset($sections[0])) {
                continue;
            }
            [$firstExtended, $firstValue, $name] = $sections[0];
            $prefix = "utf-8''";
            if ($firstExtended && substr_count($firstValue, "'") >= 2) {
                $cut = strpos($firstValue, "'", strpos($firstValue, "'") + 1) + 1;
                $prefix = substr($firstValue, 0, $cut);
                $sections[0][1] = substr($firstValue, $cut);
            }
            $encoded = '';
            foreach ($sections as [$extended, $value]) {
                $encoded .= $extended ? $value : rawurlencode($value);
            }
            $joined[$key] = $name.'*='.$prefix.$encoded;
        }
        if ($joined === []) {
            return $field;
        }
        // remove the sections of the joined parameters, add each joined one
        $field = (string) preg_replace_callback($pattern, fn (array $m) => isset($joined[strtolower($m[1])]) ? '' : $m[0], $field);

        return rtrim($field, " \t;\r\n").";\r\n ".implode(";\r\n ", $joined);
    }
}

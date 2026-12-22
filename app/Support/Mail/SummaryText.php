<?php

namespace App\Support\Mail;

/**
 * R5zu (owner, 2026-12-22): Περίληψη offered for an e-mail: the first 1,000 characters of its text (of its HTML when it has
 * no text part), with long lists of recipients inside forwarded messages' headers shortened to the first two. The rest of
 * those headers stays: it says when, by whom and from whom the e-mail was forwarded. When unsure, nothing is shortened.
 * Only what the form offers: the e-mail shown and the file kept with the protocol are never changed.
 */
final class SummaryText
{
    public const MAX = 1000;

    /** Recipients kept of a longer list */
    private const KEEP = 2;

    /** @param array<string, mixed> $summary MailContent::summary() */
    public static function of(array $summary): string
    {
        $text = (string) ($summary['text'] ?? '');

        return self::cut(self::shortenRecipients(MailContent::blank($text) ? (string) ($summary['html_text'] ?? '') : $text));
    }

    /** At most $max characters, «…» at the end of a longer text included. */
    public static function cut(string $text, int $max = self::MAX): string
    {
        $text = trim((string) preg_replace('~^\s+|\s+$~u', '', $text));

        return mb_strlen($text) <= $max ? $text : rtrim(mb_substr($text, 0, $max - 1)).'…';
    }

    /** An HTML body as plain text: a line per block or table row. */
    public static function fromHtml(string $html): string
    {
        foreach ([['<!--', '-->'], ['<head', '</head>'], ['<style', '</style>'], ['<script', '</script>'], ['<title', '</title>']] as [$from, $to]) {
            $html = self::without($html, $from, $to);   // not one regex: a large <style> passes PCRE's limits (as in htmlShowsSomething)
        }
        // the lines of <pre> are lines
        $parts = preg_split('~(<pre\b[^>]*>|</pre\s*>)~i', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];
        foreach ($parts as $i => $part) {
            $parts[$i] = $i % 4 === 2 ? str_replace("\n", '<br>', $part) : $part;
        }
        $html = (string) preg_replace('~\s+~', ' ', implode('', $parts));   // bytes: \s is ASCII only here, so UTF-8 stays whole
        $html = (string) preg_replace('~<(?:/t[dh])\b[^>]*>~i', ' ', $html);
        // a block starts and ends at the start of a line (\x01); blank lines only where the sender left one (<br>, an empty
        // paragraph): the margins between paragraphs would take many of the 1,000 characters
        $html = (string) preg_replace('~<br\b[^>]*>~i', "\n", $html);
        $html = (string) preg_replace('~<(?:hr|/?(?:p|div|tr|table|ul|ol|li|h[1-6]|blockquote|pre|section|article|header|footer))\b[^>]*>~i', "\x01", $html);
        $text = (string) preg_replace('~ *\x01[ \x01]*~', "\x01", strip_tags($html));
        $text = str_replace("\x01", "\n", (string) preg_replace('~(^|\n)\x01~', '$1', $text));
        $text = str_replace("\u{00A0}", ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $lines = array_map(fn ($line) => trim((string) preg_replace('~ {2,}~', ' ', $line)), explode("\n", $text));

        return trim((string) preg_replace("~\n{3,}~", "\n\n", implode("\n", $lines)));
    }

    private static function without(string $html, string $from, string $to): string
    {
        $out = '';
        $at = 0;
        while (($start = stripos($html, $from, $at)) !== false) {
            if ($from !== '<!--' && preg_match('~[\s>/]~', $html[$start + strlen($from)] ?? '>') !== 1) {   // <header> is not <head>
                $out .= substr($html, $at, $start + strlen($from) - $at);
                $at = $start + strlen($from);
                continue;
            }
            $end = stripos($html, $to, $start);
            if ($end === false) {
                break;   // never closed: left as it is
            }
            $out .= substr($html, $at, $start - $at);
            $at = $end + strlen($to);
        }

        return $out.substr($html, $at);
    }

    /** The headers of a forwarded or quoted message, as mail programs write them in Greek and English */
    private const LABELS = [
        'from' => 'Από|From',
        'date' => 'Ημερομηνία|Ημ/νία|Date',
        'sent' => 'Στάλθηκε|Εστάλη|Sent',
        'subject' => 'Θέμα|Subject',
        'to' => 'Προς|To',
        'cc' => 'Κοιν(?:οποίηση)?\.?|Cc|Bcc|Κρυφή κοινοποίηση|Ιδιαίτερη κοινοποίηση',
        'other' => 'Απάντηση σε|Reply-To|Σπουδαιότητα|Importance|Συνημμένα|Attachments',
    ];

    private const EMAIL = '[^\s<>@,;:"()\[\]]+@[^\s<>@,;:"()\[\]]+';

    /** To / Cc / Bcc of every forwarded message's header block: more than two recipients → the first two, «… και άλλοι N». */
    public static function shortenRecipients(string $text): string
    {
        $lines = preg_split('~\r\n|\r|\n~', $text) ?: [$text];
        $out = [];
        $count = count($lines);
        for ($i = 0; $i < $count;) {
            if (self::label($lines[$i]) === null) {
                $out[] = $lines[$i++];
                continue;
            }
            [$block, $next] = self::block($lines, $i, self::separated($lines, $i));
            array_push($out, ...$block);
            $i = $next;
        }

        return implode("\n", $out);
    }

    /**
     * The run of header lines from $start: as it was, or with its recipients shortened when it is surely a header block.
     *
     * @return array{0: list<string>, 1: int} its lines, the first line after it
     */
    private static function block(array $lines, int $start, bool $separated): array
    {
        $prefix = self::prefix($lines[$start]);
        $kinds = [];
        $headers = [];   // [first line, line after it, kind, the list shortened or null]
        $i = $start;
        while (isset($lines[$i]) && self::prefix($lines[$i]) === $prefix && ($label = self::label($lines[$i])) !== null) {
            $more = [];
            for ($j = $i + 1; isset($lines[$j]) && count($more) < 400 && self::prefix($lines[$j]) === $prefix
                && ($rest = self::body($lines[$j])) !== '' && self::label($lines[$j]) === null && ! self::separator($lines[$j]); $j++) {
                $more[] = $rest;
            }
            $whole = count($more) < 400;   // folded on more lines: left as it is
            $isList = in_array($label['kind'], ['to', 'cc'], true);
            [$used, $list] = $isList ? self::recipients($label['value'], $more) : [count($more) <= 2 ? count($more) : 0, null];
            $kinds[$label['kind']] = true;
            $headers[] = [$i, $i + 1 + $used, $label, $whole ? $list : null];
            $i += 1 + $used;
            if ($used < count($more)) {
                break;   // something else follows: the text of the message
            }
        }
        $dated = isset($kinds['date']) || isset($kinds['sent']);
        $sure = $separated ? count($kinds) >= 2 : isset($kinds['from'], $kinds['to']) && $dated;
        // names without addresses («Α; Β; Γ», Outlook) only where it is surely a mail program's block
        $names = $separated || isset($kinds['sent']);
        $out = [];
        foreach ($headers as [$from, $to, $label, $list]) {
            if ($sure && $list !== null && count($list['items']) > self::KEEP && ($names || $list['addresses'])) {
                $left = count($list['items']) - self::KEEP;
                $out[] = $label['head'].implode($list['by'].' ', array_slice($list['items'], 0, self::KEEP))
                    .($left === 1 ? ' … και άλλος 1' : " … και άλλοι $left");
            } else {
                array_push($out, ...array_slice($lines, $from, $to - $from));
            }
        }

        return [$out, $i];
    }

    /**
     * A recipients' header and the lines it is folded on: how many of the next lines are its own, and the list (null: not
     * surely a list of recipients, so it stays).
     *
     * @return array{0: int, 1: ?array{items: list<string>, by: string, addresses: bool}}
     */
    private static function recipients(string $value, array $more): array
    {
        $best = self::parse($value);
        $used = 0;
        $joined = $value;
        $failed = 0;
        foreach ($more as $k => $line) {
            $joined = trim($joined.' '.$line);
            // only addresses go on to the next line: after «Α; Β; Γ;» the text may follow at once, and a sentence, also a
            // Greek question with its «;», looks like a name (Codex review on #440)
            $list = str_contains($line, '@') ? self::parse($joined) : null;
            $list = $list !== null && $list['addresses'] ? $list : null;
            if ($list !== null) {
                [$best, $used, $failed] = [$list, $k + 1, 0];
            } elseif (++$failed > 2) {
                break;
            }
        }
        $kept = trim($value.' '.implode(' ', array_slice($more, 0, $used)));
        $next = $more[$used] ?? '';
        if ($next !== '' && (preg_match('~[,;]$~', $kept) === 1 || preg_match('~[@;]~', $next) === 1)) {
            return [$used, null];   // the list may go on in a way not understood
        }

        return [$used, $best];
    }

    /** @return array{items: list<string>, by: string, addresses: bool}|null null when any item is not surely a recipient */
    private static function parse(string $value): ?array
    {
        // between recipients: outside «"…"» and «<…>»
        if (preg_match_all('~"[^"]*"|<[^<>]*>|[^"<>,;]+|[,;]|["<>]~u', $value, $m) === false || $m[0] === []) {
            return null;
        }
        $by = in_array(';', $m[0], true) ? ';' : ',';
        $items = [''];
        foreach ($m[0] as $token) {
            $token === $by ? $items[] = '' : $items[count($items) - 1] .= $token;
        }
        $items = array_map(trim(...), $items);
        if (end($items) === '') {
            array_pop($items);   // «…; » at the end
        }
        $addresses = true;
        foreach ($items as $item) {
            $e = self::EMAIL;
            if (preg_match("~^(?:\"[^\"]*\"|[^<>\"@]*|'?$e'?)\s*<(?:mailto:)?$e>(?:\s*<mailto:$e>)?$~u", $item)
                || preg_match("~^'?$e'?(?:\s*<mailto:$e>)?$~u", $item) || preg_match("~^[^<>\"@\[\]]*\[mailto:$e\]$~u", $item)) {
                continue;
            }
            if ($by === ';' && preg_match('~^[^<>@:"]{2,80}$~u', $item)) {
                $addresses = false;
                continue;
            }
            return null;
        }

        return $items === [] ? null : ['items' => $items, 'by' => $by, 'addresses' => $addresses];
    }

    /** The quote marks before a line («> > ») */
    private static function prefix(string $line): string
    {
        return preg_match('~^(?:\s*>)+~', $line, $m) ? (string) preg_replace('~\s+~', '', $m[0]) : '';
    }

    private static function body(string $line): string
    {
        return trim((string) preg_replace('~^(?:\s*>)+|^\s+|\s+$~u', '', $line));
    }

    /** @return array{kind: string, head: string, value: string}|null head: the line up to its value, as it was */
    private static function label(string $line): ?array
    {
        static $regex = null;
        $regex ??= '~^((?:\s*>)*\s*\*?(?:'.implode('|', array_map(fn ($kind, $words) => "(?<$kind>$words)", array_keys(self::LABELS), self::LABELS)).')\s*:\*?\s*)(?<value>.*)$~iu';
        if (preg_match($regex, $line, $m) !== 1) {
            return null;
        }
        foreach (array_keys(self::LABELS) as $kind) {
            if (($m[$kind] ?? '') !== '') {
                return ['kind' => $kind, 'head' => rtrim($m[1]).' ', 'value' => trim($m['value'])];
            }
        }

        return null;
    }

    /** A mail program's line before the headers of the message it forwards or answers */
    private static function separator(string $line): bool
    {
        $line = self::body($line);

        return preg_match('~^(?:_{8,}|-{8,})$~', $line) === 1
            || preg_match('~^-{2,}\s*[^-]*(?:Forwarded|Original|Προωθ|Αρχικ)[^-]*-{2,}$~iu', $line) === 1
            || preg_match('~^(?:Begin forwarded message|(?:Έναρξη|Αρχή) προωθημένου μηνύματος)\s*:?$~iu', $line) === 1;
    }

    /** Whether such a line comes right before line $i (blank lines between them allowed) */
    private static function separated(array $lines, int $i): bool
    {
        for ($j = $i - 1; $j >= 0 && $j >= $i - 3; $j--) {
            if (self::body($lines[$j]) !== '') {
                return self::separator($lines[$j]);
            }
        }

        return false;
    }
}

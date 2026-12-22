<?php

namespace App\Services\Folders\Suggestions;

use App\Support\EmailFile;
use App\Support\KeywordSuggestions;
use App\Support\TagList;

/**
 * FS01: the words a folder suggestion learns from and looks at, the same for a saved protocol and for an e-mail being
 * registered (which becomes a protocol with these fields, EmailRegistration::fieldsFor). Each word carries a prefix
 * saying where it came from, so «άδεια» in the subject and in a file name count separately:
 *  - `t:` a word of the subject (Θέμα);
 *  - `f:` a word of an attachment's name (not the saved e-mail file itself, EmailFile);
 *  - `a:` the sender's address and `d:` its domain (Αρχή έκδοσης is «Name <x@y.gr>» for an e-mail, MailContent::sender);
 *  - `n:` a word of the sender's name.
 * Words are folded (case, accents, final ς: TagList::fold); numbers, words shorter than MIN_LETTERS and the common
 * words of every letter (KeywordSuggestions::COMMON) are left out. Each word counts once per protocol.
 */
final class Features
{
    public const MIN_LETTERS = 3;

    /** @var array<string, true>|null */
    private static ?array $common = null;

    /**
     * of(), with a listed sender (FR03) under its designated name, whatever name its e-mails carry
     *
     * @return list<string>
     */
    public static function ofListed(?string $subject, ?string $sender, array $fileNames = []): array
    {
        return self::of($subject, app(\App\Services\Senders\SenderNames::class)->sender((string) $sender), $fileNames);
    }

    /**
     * @param list<string> $fileNames
     * @return list<string>
     */
    public static function of(?string $subject, ?string $sender, array $fileNames = []): array
    {
        $out = [];
        foreach (self::words((string) $subject) as $w) {
            $out['t:'.$w] = true;
        }
        foreach ($fileNames as $name) {
            if (EmailFile::is($name)) {
                continue;
            }
            foreach (self::words((string) preg_replace('/\.[\p{L}\p{N}]{1,5}$/u', '', (string) $name)) as $w) {
                $out['f:'.$w] = true;
            }
        }

        $sender = (string) $sender;
        $address = self::address($sender);
        if ($address !== null) {
            $out['a:'.$address] = true;
            $out['d:'.substr($address, strrpos($address, '@') + 1)] = true;
        }
        // the name without its <address> (and without an address written alone)
        $name = preg_replace('/<[^>]*>|\S+@\S+/u', ' ', $sender) ?? '';
        foreach (self::words($name) as $w) {
            $out['n:'.$w] = true;
        }

        // FS02: stored in a column of 191 characters; anything longer is not a word worth learning
        return array_values(array_filter(array_keys($out), fn (string $f) => mb_strlen($f) <= 191));
    }

    /** "Name <X@Y.gr>" or "x@y.gr" → "x@y.gr"; null when there is no address */
    public static function address(string $text): ?string
    {
        return preg_match('/[\w.+\-]+@[\w\-]+(?:\.[\w\-]+)+/u', $text, $m) ? mb_strtolower($m[0]) : null;
    }

    /** @return list<string> */
    private static function words(string $text): array
    {
        self::$common ??= array_fill_keys(KeywordSuggestions::COMMON, true);
        $words = preg_split('/[^\p{L}\p{N}]+/u', TagList::fold($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_filter($words, fn (string $w) => mb_strlen($w) >= self::MIN_LETTERS
            && ! preg_match('/^\p{N}+$/u', $w) && ! isset(self::$common[$w])));
    }
}

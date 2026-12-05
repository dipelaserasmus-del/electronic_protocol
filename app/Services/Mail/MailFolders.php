<?php

namespace App\Services\Mail;

use App\Models\Config;
use Illuminate\Support\Facades\Cache;

/**
 * R7c (owner, 2026-12-05): which folder of the mail account the inbox reads, and where its e-mails go.
 *
 *   source()     — the folder every user's Εισερχόμενα (and the top bar's count) reads: the setting inboxFolder,
 *                  chosen by an administrator in Ρυθμίσεις; empty = INBOX
 *   registered() — where a registered e-mail moves (.env IMAP_FOLDER_REGISTERED, default INBOX.inProtocol)
 *   read()       — where «Αναγνωσμένο» moves it (.env IMAP_FOLDER_READ, default INBOX.beenRead)
 *   choices()    — the folders an administrator may choose, read from the mail server
 *
 * Folder values are IMAP paths as the server lists them (modified UTF-7 for Greek names: «INBOX.&A6MDxwO,A7sDtQPv-»);
 * label() shows them in Greek. Was config/imapFolders.php, edited in the code for each installation.
 */
final class MailFolders
{
    public const INBOX = 'INBOX';

    /** the setting's key */
    public const SETTING = 'inboxFolder';

    /** server folders listed for the settings page, kept this long (the mail server is slow in the mornings) */
    private const LIST_SECONDS = 600;

    /** IMAP special-use attributes (RFC 6154) of folders that never hold incoming mail to register */
    private const SPECIAL = ['\\sent', '\\drafts', '\\trash', '\\junk', '\\all', '\\flagged'];

    /** the same, by name, for servers that do not mark them (the last part of the path, any case) */
    private const SPECIAL_NAMES = ['sent', 'sent items', 'sent messages', 'sent mail', 'drafts', 'trash', 'deleted items',
        'deleted messages', 'junk', 'junk e-mail', 'junk email', 'spam', 'bulk mail', 'outbox', 'templates'];

    public static function source(): string
    {
        $folder = trim((string) Config::getConfigValueOf(self::SETTING));

        return $folder === '' ? self::INBOX : $folder;
    }

    public static function registered(): string
    {
        return (string) config('imap.folders.registered', 'INBOX.inProtocol');
    }

    public static function read(): string
    {
        return (string) config('imap.folders.read', 'INBOX.beenRead');
    }

    /** The folder as people read it: modified UTF-7 decoded (Greek names), INBOX as «INBOX» */
    public static function label(string $path): string
    {
        if (strcasecmp($path, self::INBOX) === 0) {
            return self::INBOX;
        }
        $decoded = str_contains($path, '&') ? @mb_convert_encoding($path, 'UTF-8', 'UTF7-IMAP') : $path;

        return is_string($decoded) && $decoded !== '' ? $decoded : $path;
    }

    /**
     * The folders an administrator may choose for the inbox, path => label, INBOX left out (it is the setting's empty
     * value). Not offered: folders that cannot hold e-mail (\Noselect), the folders registered and read e-mails move to
     * (their e-mails would come back as new), and sent / drafts / trash / junk.
     *
     * @param list<array{path: string, delimiter: string, flags: list<string>}> $folders as MailboxConnector::folders()
     * @return array<string, string>
     */
    public static function choosable(array $folders): array
    {
        // as .env writes them: in Greek, or as the server lists them (modified UTF-7)
        $done = array_map(fn ($f) => self::normalise($f), [self::registered(), self::read(), self::label(self::registered()), self::label(self::read())]);
        $choices = [];
        foreach ($folders as $f) {
            $path = (string) $f['path'];
            $flags = array_map(fn ($flag) => strtolower((string) $flag), (array) ($f['flags'] ?? []));
            $parts = $f['delimiter'] !== '' ? explode($f['delimiter'], self::label($path)) : [self::label($path)];
            if (strcasecmp($path, self::INBOX) === 0 || in_array('\\noselect', $flags, true) || in_array('\\nonexistent', $flags, true)
                || array_intersect($flags, self::SPECIAL) !== [] || in_array(mb_strtolower((string) end($parts)), self::SPECIAL_NAMES, true)
                || in_array(self::normalise($path), $done, true) || in_array(self::normalise(self::label($path)), $done, true)) {
                continue;
            }
            $choices[$path] = self::label($path);
        }
        uksort($choices, fn ($a, $b) => strnatcasecmp($choices[$a], $choices[$b]));

        return $choices;
    }

    /**
     * choosable() of an account's folders, from the server (kept LIST_SECONDS, $fresh asks again).
     *
     * @return array<string, string>
     * @throws \Throwable when the server cannot be reached or refuses the login
     */
    public static function choices(string $account, bool $fresh = false): array
    {
        $key = 'mail-folders:'.sha1($account.'|'.config("imap.accounts.$account.host").'|'.config("imap.accounts.$account.username"));
        if ($fresh) {
            Cache::forget($key);
        }

        return self::choosable(Cache::remember($key, self::LIST_SECONDS, fn () => app(MailboxConnector::class)->folders($account)));
    }

    /** «INBOX/a» and «INBOX.a» are the same folder on servers that accept either delimiter in the settings */
    private static function normalise(string $path): string
    {
        return mb_strtolower(str_replace('/', '.', $path));
    }
}

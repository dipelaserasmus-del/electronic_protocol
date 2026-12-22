<?php

namespace App\Services\Mail;

use App\Support\Imap\MessageMover;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\Folder;
use Webklex\PHPIMAP\IMAP;

/** A folder on the IMAP server (webklex/php-imap): one search for the list, one fetch for all missing messages. */
final class ImapMailbox implements Mailbox
{
    private Folder $folder;

    private ?string $uidValidity = null;

    /**
     * R7c: the folder is looked up, never created (it was: a setting naming a folder deleted on the server would have
     * made an empty one and shown it as the inbox). The folders e-mails move to are still created (MessageMover::move).
     *
     * @throws MailFolderMissing
     */
    public function __construct(private Client $client, private string $account, string $folder)
    {
        $this->folder = MessageMover::folder($client, $folder) ?? throw new MailFolderMissing($folder);
    }

    public function id(): string
    {
        return $this->account.'/'.$this->folder->path;
    }

    public function uidValidity(): string
    {
        return $this->uidValidity ??= (string) ($this->folder->examine()['uidvalidity'] ?? '0');
    }

    public function uidsSince(\DateTimeInterface $since): array
    {
        $uids = $this->folder->query()->setSequence(IMAP::ST_UID)->since($since->format('d-m-Y'))->search()
            ->map(fn ($uid) => (int) $uid)->all();
        sort($uids);

        return array_values($uids);
    }

    /**
     * Z17b (second security review): the page's messages were downloaded all at once and kept in memory together: a
     * sender mailing a few e-mails of 25–40 MB made the page fail (memory) on every visit. Now the sizes come first,
     * then groups of at most CHUNK_BYTES, each handed to the caller (which stores it) before the next is downloaded. A
     * message over TOO_LARGE is not downloaded: its headers and a note stand in for it (TOO_LARGE_HEADER), so the page
     * shows who sent what, and registering it is refused (EmailInbox).
     */
    public const CHUNK_BYTES = 25 * 1024 * 1024;

    public const TOO_LARGE = 48 * 1024 * 1024;

    public const TOO_LARGE_HEADER = 'X-Protocol-Too-Large';

    public function fetchRaw(array $uids, bool $peek = false): iterable
    {
        if ($uids === []) {
            return;
        }
        // R5zj: the folder selected now must be the one the UIDs were listed in: after a lost connection the library
        // connects again by itself, and a server that renumbered the folder meanwhile would give other e-mails
        $selected = (string) ($this->client->openFolder($this->folder->path, true)['uidvalidity'] ?? '');
        if ($this->uidValidity !== null && $selected !== '' && $selected !== $this->uidValidity) {
            throw new \RuntimeException('the folder was renumbered (UIDVALIDITY) while its e-mails were read');
        }
        $connection = $this->client->getConnection();
        // R5zj: an empty answer is not an error: e-mails moved out since the list was read
        $sizes = array_map('intval', (array) $connection->sizes($uids, IMAP::ST_UID)->setCanBeEmpty(true)->validatedData());

        $group = [];
        $bytes = 0;
        foreach ($uids as $uid) {
            $size = $sizes[$uid] ?? 0;
            if ($size > self::TOO_LARGE) {
                $header = $connection->headers([$uid], 'RFC822', IMAP::ST_UID)->setCanBeEmpty(true)->validatedData()[$uid] ?? null;
                if ($header !== null) {
                    yield $uid => self::tooLarge($header, $size);
                }
                continue;
            }
            if ($group !== [] && $bytes + $size > self::CHUNK_BYTES) {
                yield from $this->download($connection, $group, $peek);
                [$group, $bytes] = [[], 0];
            }
            $group[] = $uid;
            $bytes += $size;
        }
        if ($group !== []) {
            yield from $this->download($connection, $group, $peek);
        }
    }

    /** @param list<int> $uids @return array<int, string> */
    private function download(mixed $connection, array $uids, bool $peek): array
    {
        // the same two parts the inbox always fetched (header + text); the text fetch marks the message as seen
        $headers = $connection->headers($uids, 'RFC822', IMAP::ST_UID)->setCanBeEmpty(true)->validatedData();
        $bodies = $peek ? self::peek($connection, $uids)
            : $connection->content($uids, 'RFC822', IMAP::ST_UID)->setCanBeEmpty(true)->validatedData();

        $raw = [];
        foreach ($uids as $uid) {
            // R5zj: both parts or nothing: without its text an e-mail would be kept, and registered, as an empty one
            if (isset($headers[$uid], $bodies[$uid])) {
                $raw[$uid] = self::join($headers[$uid], $bodies[$uid]);
            }
        }

        return $raw;
    }

    /**
     * R5zj: the text without marking the e-mail read. Two items are asked for on purpose: the server answers
     * BODY.PEEK[TEXT] as BODY[TEXT], and for one item the library drops an answer whose name is not the one asked. With
     * several items a later line about the same e-mail (someone opened it in the webmail: FLAGS) replaces its text: such
     * an e-mail, or one with anything unexpected in its answer, is left out (the next download gets it).
     *
     * @param list<int> $uids @return array<int, string>
     */
    private static function peek(mixed $connection, array $uids): array
    {
        $rows = $connection->fetch(['UID', 'BODY.PEEK[TEXT]'], $uids, null, IMAP::ST_UID)->setCanBeEmpty(true)->validatedData();
        $bodies = [];
        foreach ($uids as $uid) {
            $row = $rows[$uid] ?? null;
            if (is_array($row) && is_string($row['BODY[TEXT]'] ?? null) && array_diff(array_keys($row), ['UID', 'BODY[TEXT]', 'FLAGS']) === []) {
                $bodies[$uid] = $row['BODY[TEXT]'];
            }
        }

        return $bodies;
    }

    /** The stand-in of a message too large to download: its headers, a marker header and a note as the text */
    public static function tooLarge(string $header, int $size): string
    {
        $mb = number_format($size / 1048576, 0, ',', '.');
        $header = (string) preg_replace('~^content-(type|transfer-encoding|disposition):.*(\r?\n[ \t].*)*\r?\n?~mi', '', rtrim($header, "\r\n")."\r\n");

        return self::TOO_LARGE_HEADER.': '.$size."\r\n".rtrim($header, "\r\n")."\r\nContent-Type: text/plain; charset=utf-8\r\n\r\n"
            ."Το e-mail είναι πολύ μεγάλο ({$mb} MB) για να το διαβάσει εδώ η εφαρμογή. Ανοίξτε το στο πρόγραμμα αλληλογραφίας"
            ." (webmail) και καταχωρίστε τα συνημμένα του από τη φόρμα «Νέο».\r\n";
    }

    public function move(int $uid, string $folder): void
    {
        MessageMover::move($this->client, $this->folder->path, $uid, $folder, $this->uidValidity);
    }

    public function has(int $uid): bool
    {
        return in_array((string) $uid, $this->search(['UID', (string) $uid]), true);
    }

    public function findByMessageId(string $messageId): array
    {
        return array_map('intval', $this->search(['HEADER', 'Message-ID', $this->client->getConnection()->escapeString($messageId)]));
    }

    public function append(string $raw): void
    {
        $this->folder->appendMessage($raw, ['\\Seen'], now()->format('d-M-Y H:i:s O'));
    }

    /**
     * R5zk: a search in the folder as it is now (selected again), refused if the server renumbered it meanwhile. Only the
     * numbers of its answer: without a match the library gives back the server's «OK» line.
     *
     * @param list<string> $what @return list<string>
     */
    private function search(array $what): array
    {
        $selected = (string) ($this->client->openFolder($this->folder->path, true)['uidvalidity'] ?? '');
        if ($selected !== $this->uidValidity()) {
            throw new \RuntimeException('the folder was renumbered (UIDVALIDITY) meanwhile');
        }
        $found = $this->client->getConnection()->search($what, IMAP::ST_UID)->setCanBeEmpty(true)->validatedData();

        return array_values(array_filter((array) $found, fn ($v) => is_string($v) && ctype_digit($v)));
    }

    /**
     * Header + body as one e-mail. The header comes back without the empty line that separates it from the body;
     * without that line the body would be read as more headers.
     */
    public static function join(string $header, string $body): string
    {
        return rtrim($header, "\r\n")."\r\n\r\n".$body;
    }
}

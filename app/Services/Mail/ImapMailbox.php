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

    public function fetchRaw(array $uids): iterable
    {
        if ($uids === []) {
            return;
        }
        $this->client->openFolder($this->folder->path);
        $connection = $this->client->getConnection();
        $sizes = array_map('intval', (array) $connection->sizes($uids, IMAP::ST_UID)->validatedData());

        $group = [];
        $bytes = 0;
        foreach ($uids as $uid) {
            $size = $sizes[$uid] ?? 0;
            if ($size > self::TOO_LARGE) {
                $header = $connection->headers([$uid], 'RFC822', IMAP::ST_UID)->validatedData()[$uid] ?? null;
                if ($header !== null) {
                    yield $uid => self::tooLarge($header, $size);
                }
                continue;
            }
            if ($group !== [] && $bytes + $size > self::CHUNK_BYTES) {
                yield from $this->download($connection, $group);
                [$group, $bytes] = [[], 0];
            }
            $group[] = $uid;
            $bytes += $size;
        }
        if ($group !== []) {
            yield from $this->download($connection, $group);
        }
    }

    /** @param list<int> $uids @return array<int, string> */
    private function download(mixed $connection, array $uids): array
    {
        // the same two parts the inbox always fetched (header + text); the text fetch marks the message as seen
        $headers = $connection->headers($uids, 'RFC822', IMAP::ST_UID)->validatedData();
        $bodies = $connection->content($uids, 'RFC822', IMAP::ST_UID)->validatedData();

        $raw = [];
        foreach ($uids as $uid) {
            if (isset($headers[$uid])) {
                $raw[$uid] = self::join($headers[$uid], $bodies[$uid] ?? '');
            }
        }

        return $raw;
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
        MessageMover::move($this->client, $this->folder->path, $uid, $folder);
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

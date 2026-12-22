<?php

namespace Tests\Support;

use App\Services\Mail\Mailbox;
use App\Services\Mail\MailboxConnector;

/**
 * In-memory mailbox for tests: messages by UID, a UIDVALIDITY, and a record of every download.
 * Bind it with FakeMailbox::install($this->app) and the inbox page reads from it instead of an IMAP server.
 */
final class FakeMailbox implements Mailbox
{
    /** @var array<int, string> */
    public array $messages = [];

    public string $validity = '1001';

    /** @var list<list<int>> UIDs asked for by each fetchRaw() call */
    public array $fetches = [];

    public bool $unreachable = false;

    /** @var list<array{int, string}> [uid, folder] of every move */
    public array $moves = [];

    /** R5c: the next move fails (server refuses) */
    public bool $refuseMoves = false;

    /** Z33 (C18): called at the start of every move (what the inbox has recorded by then; a move that hangs) */
    public ?\Closure $beforeMove = null;

    /** R5m: opening fails with this (a timeout, a refused login) instead of "connection refused" */
    public ?\Throwable $failWith = null;

    /**
     * R7c: the account's folders as the server lists them (path => attributes); the messages are those of whichever
     * folder is opened (one set: tests look at $opened)
     *
     * @var array<string, list<string>>
     */
    public array $folders = ['INBOX' => ['\\HasChildren'], 'INBOX.inProtocol' => ['\\HasNoChildren'], 'INBOX.beenRead' => ['\\HasNoChildren']];

    /** R7c: the folder last opened, and every folder opened */
    public string $folder = 'INBOX';

    /** @var list<string> */
    public array $opened = [];

    /** R7c: how many times the folders were listed */
    public int $listed = 0;

    public static function install(\Illuminate\Foundation\Application $app): self
    {
        $mailbox = new self;
        $app->instance(MailboxConnector::class, new class($mailbox) extends MailboxConnector {
            public function __construct(private FakeMailbox $mailbox) {}

            public function open(string $account, string $folder): Mailbox
            {
                $this->reach();
                if (! array_key_exists($folder, $this->mailbox->folders)) {
                    throw new \App\Services\Mail\MailFolderMissing($folder);   // R7c: as ImapMailbox, never created
                }
                $this->mailbox->folder = $folder;
                $this->mailbox->opened[] = $folder;

                return $this->mailbox;
            }

            public function folders(string $account): array
            {
                $this->reach();
                $this->mailbox->listed++;

                return array_map(fn ($path) => ['path' => $path, 'delimiter' => '.', 'flags' => $this->mailbox->folders[$path]],
                    array_keys($this->mailbox->folders));
            }

            private function reach(): void
            {
                if ($this->mailbox->failWith !== null) {
                    throw $this->mailbox->failWith;
                }
                if ($this->mailbox->unreachable) {
                    throw new \RuntimeException('connection refused');
                }
            }
        });

        return $mailbox;
    }

    public function id(): string
    {
        return 'test/'.$this->folder;
    }

    public function uidValidity(): string
    {
        return $this->validity;
    }

    /** how many times the folder was searched (R5f review: the badge's count) */
    public int $searches = 0;

    public function uidsSince(\DateTimeInterface $since): array
    {
        $this->searches++;
        $uids = array_keys($this->messages);
        sort($uids);

        return $uids;
    }

    /** R5zj: UIDs downloaded without marking them read @var list<int> */
    public array $peeked = [];

    /** R5zj: called before every download (a server that stops half-way, a colleague at work meanwhile) */
    public ?\Closure $beforeFetch = null;

    public function fetchRaw(array $uids, bool $peek = false): iterable
    {
        if ($this->beforeFetch !== null) {
            ($this->beforeFetch)($uids);
        }
        $this->fetches[] = $uids;
        if ($peek) {
            array_push($this->peeked, ...$uids);
        }

        return array_intersect_key($this->messages, array_flip($uids));
    }

    public function move(int $uid, string $folder): void
    {
        if ($this->beforeMove !== null) {
            ($this->beforeMove)($uid, $folder);
        }
        if ($this->refuseMoves) {
            throw new \RuntimeException('NO MOVE failed');
        }
        $this->moves[] = [$uid, $folder];
        unset($this->messages[$uid]);
        if ($this->loseAnswers) {
            throw new \RuntimeException('empty response');
        }
    }

    /** R5zk: a server that moves the e-mail but whose answer is lost */
    public bool $loseAnswers = false;

    public function has(int $uid): bool
    {
        return isset($this->messages[$uid]);
    }

    public function findByMessageId(string $messageId): array
    {
        return array_keys(array_filter($this->messages, fn (string $raw) => stripos($raw, $messageId) !== false));
    }

    /** FR04: the folder of every e-mail put in a folder @var list<string> */
    public array $appended = [];

    public function append(string $raw): void
    {
        $this->appended[] = $this->folder;
        $this->messages[($this->messages === [] ? 0 : max(array_keys($this->messages))) + 1] = $raw;
        if ($this->loseAnswers) {
            throw new \RuntimeException('empty response');
        }
    }

    /** UIDs downloaded so far, in order. @return list<int> */
    public function downloaded(): array
    {
        return array_merge([], ...$this->fetches);
    }
}

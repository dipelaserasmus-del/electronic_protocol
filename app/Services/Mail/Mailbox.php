<?php

namespace App\Services\Mail;

/**
 * One mailbox folder on the mail server, as far as the inbox page needs it. ImapMailbox talks to the real server;
 * tests use an in-memory one.
 */
interface Mailbox
{
    /** Name of the account + folder, for cache keys. */
    public function id(): string;

    /**
     * IMAP UIDVALIDITY: as long as it stays the same, a UID always means the same message. When the server rebuilds
     * the folder it changes, and every cached message of the folder is stale.
     */
    public function uidValidity(): string;

    /** UIDs of the messages received on or after $since, oldest first. @return list<int> */
    public function uidsSince(\DateTimeInterface $since): array;

    /**
     * Complete raw messages (headers + body). Missing UIDs are left out. Z17b: may be a generator that downloads a few
     * at a time, so a page of large e-mails is never in memory at once (the caller stores each as it comes).
     *
     * R5zj: $peek: without marking them read on the server (the background download: nobody has seen them yet).
     *
     * @param list<int> $uids @return iterable<int, string>
     */
    public function fetchRaw(array $uids, bool $peek = false): iterable;

    /**
     * R5c: move a message to another folder of the account (registered → inProtocol, read → beenRead).
     * @throws \Throwable when the server refuses
     */
    public function move(int $uid, string $folder): void;

    /** R5zk: the message is in the folder now (the server says OK to moving one that is not) */
    public function has(int $uid): bool;

    /** R5zk: the messages with this Message-ID, as far as the server's search goes (part of it matches too) @return list<int> */
    public function findByMessageId(string $messageId): array;

    /** FR04: a whole e-mail put into this folder, as read (a sent one). @throws \Throwable when the server refuses */
    public function append(string $raw): void;
}

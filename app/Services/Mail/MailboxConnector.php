<?php

namespace App\Services\Mail;

use App\Support\Mail\MailboxFailure;
use Webklex\IMAP\Facades\Client;

/** Opens a folder of a configured IMAP account. Bound in the container so tests can use an in-memory mailbox. */
class MailboxConnector
{
    /** @throws \Throwable when the server can't be reached or refuses the login */
    public function open(string $account, string $folder): Mailbox
    {
        $client = Client::account($account);
        $client->timeout = MailboxFailure::timeout();   // R7i: the setting, for every account (was IMAP_TIMEOUT)
        self::dropDead($client);
        try {
            $client->connect();
        } catch (\Throwable $e) {
            self::dropDead($client);
            throw $e;
        }

        return new ImapMailbox($client, $account, $folder);
    }

    /**
     * R5zj: a connection that timed out is let go of without another word to the server. The library says goodbye first
     * (NOOP, LOGOUT) when it connects again or ends, and each of those waited the whole timeout once more.
     */
    private static function dropDead(\Webklex\PHPIMAP\Client $client): void
    {
        try {
            if ($client->connection === null || ! ($client->connection->meta()['timed_out'] ?? false)) {
                return;
            }
        } catch (\Throwable) {
            // no stream to ask: nothing to say goodbye to either
        }
        $client->connection?->reset();
        $client->connection = null;
        $client->setActiveFolder(null);
    }

    /**
     * R7c: every folder of the account, as the server lists it (IMAP LIST "" "*"), with its attributes (\Noselect,
     * \Sent, \Trash …) for MailFolders::choosable().
     *
     * @return list<array{path: string, delimiter: string, flags: list<string>}>
     * @throws \Throwable when the server can't be reached or refuses the login
     */
    public function folders(string $account): array
    {
        $client = Client::account($account);
        $client->timeout = MailboxFailure::timeout();   // R7i: the setting, for every account (was IMAP_TIMEOUT)
        self::dropDead($client);
        $client->connect();
        try {
            $folders = [];
            foreach ((array) $client->getConnection()->folders('', '*')->validatedData() as $path => $item) {
                $folders[] = ['path' => (string) $path, 'delimiter' => (string) ($item['delimiter'] ?? '.'),
                    'flags' => array_values(array_map('strval', (array) ($item['flags'] ?? [])))];
            }

            return $folders;
        } finally {
            $client->disconnect();
        }
    }
}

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
        $client->connect();

        return new ImapMailbox($client, $account, $folder);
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

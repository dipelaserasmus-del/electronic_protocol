<?php

namespace App\Support\Imap;

use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\Exceptions\ImapServerErrorException;
use Webklex\PHPIMAP\Folder;
use Webklex\PHPIMAP\IMAP;

/**
 * B07: move an e-mail between IMAP folders reliably.
 *
 * webklex/php-imap 6.2 `Message::move()` first EXAMINEs the target folder — which, per RFC 3501, makes the
 * target the selected (read-only) mailbox — but its folder cache still believes the source is open, so it
 * does not re-select it. The MOVE then runs against the wrong, read-only mailbox and the final EXPUNGE is
 * rejected ("NO EXPUNGE failed. Command not valid in this state"). Users saw an error after the protocol was
 * already stored, while the e-mail stayed in the inbox.
 *
 * Here the source folder is explicitly (re)selected and the message is moved by UID, with IMAP MOVE. R5zj: the server
 * must support MOVE: the library's fallback (COPY + \Deleted + EXPUNGE) is never reached, a refusal throws.
 */
class MessageMover
{
    /**
     * Find a folder by its full path, then by its name. (Client::getFolder() decides by looking for the configured
     * delimiter, '/' by default, so a path like "INBOX.inProtocol" on a '.'-delimited server was never found and
     * the app tried to create it again → "already exists" error.)
     */
    public static function folder(Client $client, string $folder): ?Folder
    {
        // R7c: first as the server lists it (the setting «Φάκελος εισερχομένων» stores that, modified UTF-7 for Greek
        // names: getFolderByPath(…, false) would encode its «&» once more and never find it), then as written in
        // Greek (.env), then by name
        return $client->getFolderByPath($folder, true, true) ?? $client->getFolderByPath($folder, false, true)
            ?? $client->getFolderByName($folder, true);
    }

    /** The folder, created if it does not exist yet. */
    public static function ensureFolder(Client $client, string $folder): Folder
    {
        // expunge=false: createFolder() would otherwise EXPUNGE with no mailbox selected → "Command not valid in this state"
        return self::folder($client, $folder) ?? $client->createFolder($folder, false);
    }

    public static function move(Client $client, string $sourceFolder, int|string $uid, string $targetFolder, ?string $uidValidity = null): void
    {
        $target = self::ensureFolder($client, $targetFolder)->path;
        $source = self::ensureFolder($client, $sourceFolder)->path;

        $selected = (string) ($client->openFolder($source, true)['uidvalidity'] ?? '');   // force a real SELECT (read-write) of the source
        if ($uidValidity !== null && $selected !== '' && $selected !== $uidValidity) {
            throw new \RuntimeException('the folder was renumbered (UIDVALIDITY): the UID may be another e-mail');   // R5zk
        }
        $connection = $client->getConnection();
        try {
            // R5zj: e-mails downloaded in the background are not marked read: done with, they are (as before, when the
            // page's own download marked them). A server that refuses the mark still moves the e-mail
            $connection->store(['\Seen'], $uid, null, '+', true, IMAP::ST_UID)->validatedData();
        } catch (ImapServerErrorException $e) {
            report($e);
        }
        $connection->moveMessage($target, $uid, null, IMAP::ST_UID)->validatedData();
    }
}

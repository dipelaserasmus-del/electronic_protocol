<?php

namespace App\Services\Mail;

/**
 * R7c: the folder the inbox reads (Ρυθμίσεις → «Φάκελος εισερχομένων») is not on the mail server (deleted or renamed
 * there). It is never created: the page says so to everyone, instead of quietly showing another folder.
 */
final class MailFolderMissing extends \RuntimeException
{
    public function __construct(public readonly string $folder)
    {
        parent::__construct("The mail folder «{$folder}» does not exist on the server.");
    }
}

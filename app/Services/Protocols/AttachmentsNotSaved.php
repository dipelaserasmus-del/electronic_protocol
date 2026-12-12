<?php

namespace App\Services\Protocols;

/**
 * R5c: an all-or-nothing save (e-mail registration) could not store one of its files; nothing was kept, so the user
 * can simply try again (the e-mail stays in the inbox).
 */
final class AttachmentsNotSaved extends \RuntimeException
{
    /** @param bool $undone R5zk: false: the protocol could not be removed again; it is there without all its files */
    public function __construct(?\Throwable $previous = null, public readonly bool $undone = true)
    {
        parent::__construct('Δεν ήταν δυνατή η αποθήκευση των συνημμένων αρχείων.', 0, $previous);
    }
}

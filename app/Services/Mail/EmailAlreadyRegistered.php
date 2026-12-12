<?php

namespace App\Services\Mail;

use App\Models\InboxMove;

/**
 * R5zk: this e-mail was registered (or marked read) already: thrown inside the protocol's transaction, so the second
 * protocol is never saved and no number is used. Not a database exception on purpose: the numbering tries those again.
 */
final class EmailAlreadyRegistered extends \RuntimeException
{
    public function __construct(public readonly ?InboxMove $move)
    {
        parent::__construct('The e-mail is already registered.');
    }
}

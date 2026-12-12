<?php

namespace App\Services\Protocols;

use App\Models\Protocol;

/** R1a: what a save did, for the message shown to the user (plain text lines; the screen escapes them). */
final class SaveResult
{
    /** @var list<string> done as asked (e-mails sent, placeholder replaced) */
    public array $messages = [];

    /** @var list<string> saved, but something needs the user's attention (a file not stored, an e-mail not sent) */
    public array $warnings = [];

    public int $attachmentsAdded = 0;

    /** R5zj: the registered e-mail left the inbox (false: its move failed, it is still there) */
    public bool $emailMoved = false;

    /** R5zl: the receipt was not sent now; the application sends it by itself later (what is said about it) */
    public ?string $receiptLater = null;

    /** R5zl: not sent: it was already, or may have been (said in $warnings); emailReceipt(again: true) sends a second one */
    public bool $receiptAgain = false;

    public function __construct(public Protocol $protocol, public bool $replacedPlaceholder = false) {}
}

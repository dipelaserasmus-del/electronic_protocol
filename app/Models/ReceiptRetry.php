<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** R5zl: a receipt that could not be sent and waits for the mail server (App\Services\Mail\ReceiptRetries) */
class ReceiptRetry extends Model
{
    public $timestamps = false;

    public const PENDING = 'pending';
    /** the server is being asked now */
    public const SENDING = 'sending';
    public const SENT = 'sent';
    /** it may have been sent: never again by itself, a person decides */
    public const CHECK = 'check';
    /** not sent, and no longer tried */
    public const FAILED = 'failed';
    /** a person said so, or the receipt was sent with the protocol's button */
    public const CLOSED = 'closed';

    public const WAITING = [self::PENDING, self::SENDING];

    /** shown until someone does something about it */
    public const ATTENTION = [self::CHECK, self::FAILED];

    protected $guarded = ['id'];

    protected $casts = ['protocol_id' => 'integer', 'attempts' => 'integer', 'next_try_at' => 'immutable_datetime', 'expires_at' => 'immutable_datetime',
        'created_at' => 'immutable_datetime', 'finished_at' => 'immutable_datetime'];
}

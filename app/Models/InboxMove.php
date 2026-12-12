<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** R5zk: an e-mail registered or marked read before the mail server moved it (App\Services\Mail\InboxMoves) */
class InboxMove extends Model
{
    public $timestamps = false;

    /** the protocol is saved, its files are not all stored yet */
    public const SAVING = 'saving';
    /** waits for the scheduler to move the e-mail */
    public const PENDING = 'pending';
    /** nothing is done by itself: an administrator looks at it */
    public const CHECK = 'check';
    public const MOVED = 'moved';
    /** was no longer in the inbox: someone moved it in the webmail */
    public const GONE = 'gone';
    /** an administrator looked at it */
    public const CLOSED = 'closed';

    public const OPEN = [self::SAVING, self::PENDING, self::CHECK];

    protected $guarded = ['id'];

    protected $casts = [
        'uid' => 'integer', 'protocol_id' => 'integer', 'attempts' => 'integer', 'refusals' => 'integer',
        'sent_at' => 'immutable_datetime', 'next_try_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'finished_at' => 'immutable_datetime',
    ];

    public function open(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }
}

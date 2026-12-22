<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * FR04: one message of a forward, to some of its recipients. The statuses are those of ReceiptRetry (R5zl).
 *
 * @property int $id
 * @property int $forward_id
 * @property string $token
 * @property string $status
 * @property string|null $error
 * @property Forward $forward
 */
class ForwardBatch extends Model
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
    /** cancelled, or asked again as a new batch */
    public const CLOSED = 'closed';

    public const WAITING = [self::PENDING, self::SENDING];

    protected $guarded = ['id'];

    protected $casts = ['forward_id' => 'integer', 'tried' => 'integer', 'tried_other' => 'integer', 'next_try_at' => 'immutable_datetime',
        'tried_at' => 'immutable_datetime', 'finished_at' => 'immutable_datetime'];

    /** @return BelongsTo<Forward, $this> */
    public function forward(): BelongsTo
    {
        return $this->belongsTo(Forward::class);
    }

    /** @return HasMany<ForwardRecipient, $this> */
    public function recipients(): HasMany
    {
        return $this->hasMany(ForwardRecipient::class);
    }
}

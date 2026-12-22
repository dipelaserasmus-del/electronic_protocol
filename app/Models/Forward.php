<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * FR04: an e-mail someone forwarded (App\Services\Forwarding\Outbox). The row stays: whom, when and by whom.
 *
 * @property int $id
 * @property string $token
 * @property string $source_key
 * @property int|null $protocol_id
 * @property string|null $label
 * @property string $subject
 * @property string|null $original_from
 * @property string|null $note
 * @property list<string> $groups
 * @property int $total
 * @property int $bytes
 * @property int|null $user_id
 * @property string|null $user_name
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable|null $send_after
 * @property \Carbon\CarbonImmutable|null $expires_at
 * @property \Carbon\CarbonImmutable|null $finished_at
 * @property \Carbon\CarbonImmutable|null $seen_at
 * @property string $copy
 * @property int $copy_tries
 * @property string|null $copy_error
 */
class Forward extends Model
{
    public $timestamps = false;

    public const COPY_NONE = 'none';
    public const COPY_PENDING = 'pending';
    public const COPY_DONE = 'done';
    public const COPY_FAILED = 'failed';

    protected $guarded = ['id'];

    protected $casts = ['protocol_id' => 'integer', 'user_id' => 'integer', 'groups' => 'array', 'total' => 'integer', 'bytes' => 'integer',
        'copy_tries' => 'integer', 'created_at' => 'immutable_datetime', 'send_after' => 'immutable_datetime', 'expires_at' => 'immutable_datetime',
        'finished_at' => 'immutable_datetime', 'seen_at' => 'immutable_datetime', 'copy_next_at' => 'immutable_datetime'];

    /** @return HasMany<ForwardBatch, $this> */
    public function batches(): HasMany
    {
        return $this->hasMany(ForwardBatch::class);
    }

    /** @return HasMany<ForwardRecipient, $this> */
    public function recipients(): HasMany
    {
        return $this->hasMany(ForwardRecipient::class);
    }

    /** Its own copy of the e-mail, on the «local» disk, until nothing more is to be sent */
    public function path(): string
    {
        return 'forwards/'.$this->token.'.eml';
    }
}

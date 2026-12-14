<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * R6v: one test restore of a full backup into a scratch database (App\Services\Backups\RestoreTests).
 */
class RestoreTest extends Model
{
    public $timestamps = false;

    public const QUEUED = 'queued';
    public const RUNNING = 'running';
    public const OK = 'ok';
    public const FAILED = 'failed';
    public const CANCELLED = 'cancelled';

    protected $guarded = ['id'];

    protected $casts = [
        'due_for' => 'immutable_datetime',
        'requested_at' => 'immutable_datetime',
        'started_at' => 'immutable_datetime',
        'finished_at' => 'immutable_datetime',
        'cancel_requested_at' => 'immutable_datetime',
        'alert_seen_at' => 'immutable_datetime',
        'results' => 'array',
    ];

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function busy(): bool
    {
        return in_array($this->status, [self::QUEUED, self::RUNNING], true);
    }

    /** Z51: a scheduled or catch-up test waiting only for the working hours to end: it does not hold back an administrator's */
    public function heldForHours(): bool
    {
        return $this->status === self::QUEUED && in_array($this->kind, \App\Services\Backups\RestoreTests::SCHEDULED, true)
            && \App\Support\WorkingHours::holds();
    }

    /** How long it took, in whole seconds (null while it has not ended) */
    public function seconds(): ?int
    {
        return $this->started_at && $this->finished_at ? max(0, $this->finished_at->getTimestamp() - $this->started_at->getTimestamp()) : null;
    }
}

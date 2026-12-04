<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * R6s: one restore of a full backup (App\Services\Backups\FullRestores).
 */
class FullRestore extends Model
{
    public $timestamps = false;

    public const QUEUED = 'queued';
    public const RUNNING = 'running';
    public const OK = 'ok';
    public const FAILED = 'failed';
    /** it failed, and the state before it was put back from the safety backup */
    public const ROLLED_BACK = 'rolled_back';
    public const CANCELLED = 'cancelled';

    protected $guarded = ['id'];

    protected $casts = [
        'requested_at' => 'immutable_datetime',
        'started_at' => 'immutable_datetime',
        'finished_at' => 'immutable_datetime',
        'alert_seen_at' => 'immutable_datetime',
    ];

    public function backup(): BelongsTo
    {
        return $this->belongsTo(FullBackup::class, 'full_backup_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function busy(): bool
    {
        return in_array($this->status, [self::QUEUED, self::RUNNING], true);
    }
}

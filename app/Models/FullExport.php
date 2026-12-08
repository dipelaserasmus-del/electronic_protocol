<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * P06: one «Εξαγωγή σε φακέλους» of a full backup (App\Services\Backups\FullExports): asked for on the backups page,
 * written by the scheduler into <directory>/exports/<backup_name> (folder, when done).
 */
class FullExport extends Model
{
    public $timestamps = false;

    public const QUEUED = 'queued';
    public const RUNNING = 'running';
    public const OK = 'ok';
    public const FAILED = 'failed';
    public const CANCELLED = 'cancelled';

    protected $guarded = ['id'];

    protected $casts = [
        'requested_at' => 'immutable_datetime',
        'started_at' => 'immutable_datetime',
        'finished_at' => 'immutable_datetime',
        'cancel_requested_at' => 'immutable_datetime',
        'alert_seen_at' => 'immutable_datetime',
        'files' => 'integer',
        'bytes' => 'integer',
        'renamed' => 'integer',
    ];

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function backup(): BelongsTo
    {
        return $this->belongsTo(FullBackup::class, 'full_backup_id');
    }

    public function busy(): bool
    {
        return in_array($this->status, [self::QUEUED, self::RUNNING], true);
    }
}

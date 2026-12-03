<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * R6p: one run of the daily backup (App\Services\Backups\DailyBackups): the day, the period of changes it covers,
 * its counts and its archive. Written only by the service.
 */
class DailyBackup extends Model
{
    public $timestamps = false;

    public const RUNNING = 'running';
    public const OK = 'ok';
    public const FAILED = 'failed';

    protected $guarded = ['id'];

    protected $casts = [
        'day' => 'immutable_date',
        'window_from' => 'immutable_datetime',
        'window_to' => 'immutable_datetime',
        'started_at' => 'immutable_datetime',
        'finished_at' => 'immutable_datetime',
        'alert_seen_at' => 'immutable_datetime',
        'with_database' => 'boolean',
        'fell_back' => 'boolean',
        'size' => 'integer',
        'attachments_bytes' => 'integer',
    ];

    /** The archive's full path, or null when it is not there any more */
    public function archivePath(): ?string
    {
        if (! $this->archive || ! $this->directory) {
            return null;
        }
        $path = rtrim($this->directory, '/').'/'.$this->archive;

        return is_file($path) ? $path : null;
    }

    public function protocolsTotal(): int
    {
        return $this->protocols_new + $this->protocols_changed + $this->protocols_deleted;
    }
}

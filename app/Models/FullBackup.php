<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * R6q: one full backup (App\Services\Backups\FullBackups): asked for, made by the scheduler, its figures, where it is.
 * The backup is the folder <directory>/antigrafa/<name> (manifest.json, vasi.sql.gz); its files are in the shared
 * store <directory>/arxeia, each once by its SHA-256.
 */
class FullBackup extends Model
{
    public $timestamps = false;

    public const QUEUED = 'queued';
    public const RUNNING = 'running';
    public const OK = 'ok';
    public const FAILED = 'failed';
    /** R6t: cancelled on the page (status of the backup; a cancelled check goes back to «not checked») */
    public const CANCELLED = 'cancelled';

    protected $guarded = ['id'];

    protected $casts = [
        'requested_at' => 'immutable_datetime',
        'covered_at' => 'immutable_datetime',
        'started_at' => 'immutable_datetime',
        'finished_at' => 'immutable_datetime',
        'verified_at' => 'immutable_datetime',
        'alert_seen_at' => 'immutable_datetime',
        'cancel_requested_at' => 'immutable_datetime',
        'files' => 'integer',
        'files_bytes' => 'integer',
        'new_files' => 'integer',
        'new_bytes' => 'integer',
        'database_bytes' => 'integer',
        'store_bytes' => 'integer',
        'protocols' => 'integer',
    ];

    /** The backup's own folder (manifest and database), or null before it is made */
    public function folder(): ?string
    {
        return $this->name && $this->directory ? rtrim($this->directory, '/').'/antigrafa/'.$this->name : null;
    }

    /** The database dump, when it is there */
    public function databasePath(): ?string
    {
        $folder = $this->folder();

        return $folder !== null && is_file($folder.'/vasi.sql.gz') ? $folder.'/vasi.sql.gz' : null;
    }

    /** R6t: who cancelled it */
    public function canceller(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function busy(): bool
    {
        return in_array($this->status, [self::QUEUED, self::RUNNING], true)
            || in_array($this->verify_status, [self::QUEUED, self::RUNNING], true);
    }
}

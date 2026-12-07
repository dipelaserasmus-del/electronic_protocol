<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * AR01a: one year package written for the archive ΑΡΙΑΔΝΗ (App\Services\Archive\YearPackages); the package is the
 * folder <directory>/<year> (docs/ARCHIVE-PACKAGE.md).
 */
class YearPackage extends Model
{
    public $timestamps = false;

    public const QUEUED = 'queued';
    public const RUNNING = 'running';
    public const OK = 'ok';
    public const FAILED = 'failed';
    public const CANCELLED = 'cancelled';

    protected $guarded = ['id'];

    protected $casts = [
        'year' => 'integer',
        'requested_at' => 'immutable_datetime',
        'started_at' => 'immutable_datetime',
        'finished_at' => 'immutable_datetime',
        'cancel_requested_at' => 'immutable_datetime',
        'checked_at' => 'immutable_datetime',
        'protocols' => 'integer',
        'files' => 'integer',
        'missing_files' => 'integer',
        'bytes' => 'integer',
        'user_id' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** waiting or being written or checked */
    public function busy(): bool
    {
        return in_array($this->status, [self::QUEUED, self::RUNNING], true)
            || in_array($this->check_status, [self::QUEUED, self::RUNNING], true);
    }

    /** The package's folder, when this row wrote one */
    public function path(): ?string
    {
        return $this->status === self::OK && $this->directory ? rtrim($this->directory, '/').'/'.$this->year : null;
    }
}

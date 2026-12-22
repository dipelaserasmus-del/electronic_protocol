<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A15: one nightly look at the attachments' files (App\Services\Attachments\FileChecks) */
class FileCheckRun extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $attributes = ['files' => 0, 'old_missing' => 0, 'unmeasured' => 0, 'files_read' => 0, 'bytes_read' => 0, 'last_id' => 0, 'unavailable' => false];

    protected $casts = ['started_at' => 'datetime', 'finished_at' => 'datetime', 'files' => 'integer', 'old_missing' => 'integer',
        'unmeasured' => 'integer', 'files_read' => 'integer', 'bytes_read' => 'integer', 'last_id' => 'integer', 'unavailable' => 'boolean'];
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * R6r: one year archive (App\Services\Backups\YearArchives): a self-contained zip of a closed protocol year.
 * R6u: year-<y>.zip.enc when encrypted (key_fingerprint names its key); the download decrypts it.
 */
class YearArchive extends Model
{
    public $timestamps = false;

    public const OK = 'ok';
    public const FAILED = 'failed';

    protected $guarded = ['id'];

    protected $casts = [
        'created_at' => 'immutable_datetime',
        'alert_seen_at' => 'immutable_datetime',
        'year' => 'integer',
        'size' => 'integer',
        'files' => 'integer',
        'protocols' => 'integer',
    ];

    /** The zip's full path, or null when it is not there */
    public function path(): ?string
    {
        if (! $this->file || ! $this->directory) {
            return null;
        }
        $path = rtrim($this->directory, '/').'/'.$this->file;

        return is_file($path) ? $path : null;
    }
}

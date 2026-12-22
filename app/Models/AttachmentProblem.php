<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A15: an attachment whose file is missing, changed or unreadable (App\Services\Attachments\FileChecks) */
class AttachmentProblem extends Model
{
    public const MISSING = 'missing';

    public const CHANGED = 'changed';

    public const UNREADABLE = 'unreadable';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['attachment_id' => 'integer', 'found_at' => 'datetime', 'alert_seen_at' => 'datetime'];

    public function attachment()
    {
        return $this->belongsTo(Attachment::class);
    }
}

<?php

namespace App\Models;

use App\Services\Senders\SenderNames;
use Illuminate\Database\Eloquent\Model;

/**
 * FR03: a sender whose e-mails carry another name than its own (App\Services\Senders\SenderNames).
 *
 * @property int $id
 * @property string $name the designated name
 * @property list<string> $addresses
 * @property list<string> $aliases its other names, as its e-mails write them
 */
class KnownSender extends Model
{
    protected $fillable = ['name', 'addresses', 'aliases'];

    protected $casts = ['addresses' => 'array', 'aliases' => 'array'];

    protected static function booted(): void
    {
        // what this request had read of the list is no longer true
        static::saved(fn () => app()->forgetInstance(SenderNames::class));
        static::deleted(fn () => app()->forgetInstance(SenderNames::class));
    }
}

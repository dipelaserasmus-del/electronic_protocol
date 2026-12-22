<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * FR02: someone the office writes to (App\Services\Contacts\Directory, the only code that writes it).
 *
 * @property int $id
 * @property string $name
 * @property string $kind one of KINDS
 * @property string|null $code a school unit's code
 * @property list<string> $addresses e-mails go to the first; the others are how it is recognised
 * @property list<string> $aliases
 * @property int|null $user_id
 */
class Contact extends Model
{
    public const KINDS = ['school' => 'Σχολική μονάδα', 'department' => 'Τμήμα', 'person' => 'Πρόσωπο', 'authority' => 'Υπηρεσία / φορέας', 'other' => 'Άλλο'];

    protected $fillable = ['name', 'kind', 'code', 'addresses', 'aliases', 'user_id'];

    protected $casts = ['addresses' => 'array', 'aliases' => 'array', 'user_id' => 'integer'];

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(ContactGroup::class, 'contact_group_members')->orderBy('name');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Where its e-mails go */
    public function address(): string
    {
        return (string) ($this->addresses[0] ?? '');
    }
}

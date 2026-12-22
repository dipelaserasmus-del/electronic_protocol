<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * FR02: a group of contacts (App\Services\Contacts\Directory). No groups inside groups: a contact may be in many.
 *
 * @property int $id
 * @property string $name
 */
class ContactGroup extends Model
{
    protected $fillable = ['name'];

    public function contacts(): BelongsToMany
    {
        return $this->belongsToMany(Contact::class, 'contact_group_members')->orderBy('name');
    }
}

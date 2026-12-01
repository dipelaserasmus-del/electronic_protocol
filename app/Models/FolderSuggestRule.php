<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * FS04: an administrator's rule for the suggested folder (App\Services\Folders\Suggestions\SuggestRules).
 *
 * @property int $id
 * @property int $position
 * @property string $name
 * @property string $folder the folder's code, as chosen
 * @property string $match 'all' or 'any' of the conditions
 * @property list<array{field: string, op: string, value: string}> $conditions
 * @property bool $active
 */
class FolderSuggestRule extends Model
{
    protected $fillable = ['position', 'name', 'folder', 'match', 'conditions', 'active'];

    protected $casts = ['conditions' => 'array', 'active' => 'boolean', 'position' => 'integer'];
}

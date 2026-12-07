<?php

namespace App\Models\Scopes;

use App\Services\Archive\DetachedYears;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * AR01c: the protocols of the years detached to the archive ΑΡΙΑΔΝΗ (locked and on) are left out of every Eloquent
 * query of Protocol, and of every whereHas / relation through it: a reader nobody thought of shows nothing of them
 * (fails closed). Nothing is added when no year is hidden (the same SQL as before). The readers that must see every
 * row use Protocol::allYears() or the table raw (docs/agent/ARCHITECTURE.md, the bypass list).
 */
final class HideDetachedYears implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $hidden = DetachedYears::hidden();
        if ($hidden !== []) {
            $builder->whereNotIn($model->qualifyColumn('etos'), $hidden);
        }
    }
}

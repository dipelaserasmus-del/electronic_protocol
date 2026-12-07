<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AR01c: every protocol query leaves out the hidden years (App\Models\Scopes\HideDetachedYears), and a year's removal
 * selects by year: protocols.etos gets an index of its own. Safe to run twice and on legacy databases that may have
 * one already (as 2026_11_18_000003); the unique (protocolnum, etos) index does not serve etos alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        $has = collect(Schema::getIndexes('protocols'))->contains(fn ($i) => ($i['columns'][0] ?? null) === 'etos');
        if (! $has) {
            Schema::table('protocols', fn (Blueprint $table) => $table->index('etos', 'protocols_etos_index'));
        }
    }

    public function down(): void
    {
        if (collect(Schema::getIndexes('protocols'))->contains(fn ($i) => $i['name'] === 'protocols_etos_index')) {
            Schema::table('protocols', fn (Blueprint $table) => $table->dropIndex('protocols_etos_index'));
        }
    }
};

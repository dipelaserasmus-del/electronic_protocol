<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * R1v (owner, 2026-12-02): the setting «Επιτρέπεται πρωτόκολλο χωρίς θέμα» (allowEmptyProtocol) is removed. Since R1u a
 * new protocol always needs a subject; a protocol saved without one gets a subject at its next save while the
 * registration checks are on (as with the setting off, its default). Nothing reads the row any more.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('configs')->where('key', 'allowEmptyProtocol')->delete();
    }

    /** The row back, off (the old default). */
    public function down(): void
    {
        if (! DB::table('configs')->where('key', 'allowEmptyProtocol')->exists()) {
            $now = now()->format('Y-m-d H:i:s');
            DB::table('configs')->insert(['key' => 'allowEmptyProtocol', 'value' => null, 'created_at' => $now, 'updated_at' => $now]);
        }
    }
};

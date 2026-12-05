<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * S08 (owner, 2026-12-05): the fifth role, «Υπεύθυνος Πρωτοκόλλου» (App\Support\Roles::MANAGER), on an installation
 * that already has its roles. A fresh installation gets it from the seeder, after the other four (ids 1–5): here the
 * table is still empty then, and an id taken now would push the seeded roles to other ids.
 *
 * Safe to run again: a restore and the monthly test restore run `migrate` on an older dump; migrate:adopt-legacy too.
 * The code finds the role by its name, never by its id.
 */
return new class extends Migration
{
    private const ROLE = 'Υπεύθυνος Πρωτοκόλλου';

    public function up(): void
    {
        if (! DB::table('roles')->exists() || DB::table('roles')->where('role', self::ROLE)->exists()) {
            return;
        }
        $now = Carbon::now()->format('Y-m-d H:i:s');
        DB::table('roles')->insert(['role' => self::ROLE, 'created_at' => $now, 'updated_at' => $now]);
    }

    public function down(): void
    {
        $id = DB::table('roles')->where('role', self::ROLE)->value('id');
        if ($id === null) {
            return;
        }
        // its users fall back to the closest role the others know
        $assigner = DB::table('roles')->where('role', 'Αναθέτων')->value('id');
        DB::table('users')->where('role_id', $id)->update(['role_id' => $assigner]);
        DB::table('roles')->where('id', $id)->delete();
    }
};

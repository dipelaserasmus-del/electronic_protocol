<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * S06 (owner, 2026-12-03): two-step sign-in with a 6-digit code from an authenticator app (TOTP).
 * - two_factor_secret: the app's key, encrypted with APP_KEY (the model's `encrypted` cast); null = not set up
 * - two_factor_confirmed_at: when the user confirmed it with a first code
 * - two_factor_required: an administrator asks this user to use it (Χρήστες)
 * - two_factor_last_step: the 30-second step of the last code accepted, so a code cannot be used twice
 * Nullable / with a default: the old version ignores them and the way back (legacy:export) copies them as they are.
 * Idempotent: legacy tables are re-migrated on the way forward and in tests.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'two_factor_secret' => fn (Blueprint $t) => $t->text('two_factor_secret')->nullable(),
            'two_factor_confirmed_at' => fn (Blueprint $t) => $t->timestamp('two_factor_confirmed_at')->nullable(),
            'two_factor_required' => fn (Blueprint $t) => $t->boolean('two_factor_required')->default(false),
            'two_factor_last_step' => fn (Blueprint $t) => $t->unsignedBigInteger('two_factor_last_step')->nullable(),
        ] as $column => $add) {
            if (! Schema::hasColumn('users', $column)) {
                Schema::table('users', $add);
            }
        }
    }

    public function down(): void
    {
        foreach (['two_factor_secret', 'two_factor_confirmed_at', 'two_factor_required', 'two_factor_last_step'] as $column) {
            if (Schema::hasColumn('users', $column)) {
                Schema::table('users', fn (Blueprint $t) => $t->dropColumn($column));
            }
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Z36 (review of Z35 P8): when the user's «Να με θυμάσαι» token was made. The cookie's own expiry (AUTH_REMEMBER_DAYS)
 * binds only the browser that got it; a copied cookie was accepted for as long as the token stayed. The server now
 * refuses a token older than the days (App\Services\Auth\RememberLimit). Tokens made before this column existed have
 * no time and are refused: each remembered browser signs in once more. Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'remember_set_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('remember_set_at')->nullable()->after('remember_token');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'remember_set_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('remember_set_at');
            });
        }
    }
};

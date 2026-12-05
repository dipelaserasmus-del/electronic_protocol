<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * R6u: the fingerprint of the key an encrypted full backup or year archive was made with (null: not encrypted). The
 * key itself is never stored: it is in .env (BACKUP_KEY).
 */
return new class extends Migration
{
    public function up(): void
    {
        // only where missing: an installation adopted without migration records (migrate:adopt-legacy) runs it again
        if (! Schema::hasColumn('full_backups', 'key_fingerprint')) {
            Schema::table('full_backups', function (Blueprint $table) {
                $table->string('key_fingerprint', 16)->nullable()->after('store_bytes');
            });
        }
        if (! Schema::hasColumn('year_archives', 'key_fingerprint')) {
            Schema::table('year_archives', function (Blueprint $table) {
                $table->string('key_fingerprint', 16)->nullable()->after('sha256');
            });
        }
    }

    public function down(): void
    {
        Schema::table('full_backups', fn (Blueprint $table) => $table->dropColumn('key_fingerprint'));
        Schema::table('year_archives', fn (Blueprint $table) => $table->dropColumn('key_fingerprint'));
    }
};

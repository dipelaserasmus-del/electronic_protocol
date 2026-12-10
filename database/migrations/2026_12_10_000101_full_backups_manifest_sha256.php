<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Z33 (C24, C25, C11): the SHA-256 of a full backup's manifest as the application wrote it (of its JSON, also when it
 * is encrypted). The manifest names the dump and every file with their hashes, on a disk others may write (a NAS, a
 * synced folder, a USB disk): a manifest that no longer matches is refused. Null: a backup made before, not compared.
 */
return new class extends Migration
{
    public function up(): void
    {
        // only where missing: an installation adopted without migration records (migrate:adopt-legacy) runs it again
        if (! Schema::hasColumn('full_backups', 'manifest_sha256')) {
            Schema::table('full_backups', function (Blueprint $table) {
                $table->char('manifest_sha256', 64)->nullable()->after('key_fingerprint');
            });
        }
    }

    public function down(): void
    {
        Schema::table('full_backups', fn (Blueprint $table) => $table->dropColumn('manifest_sha256'));
    }
};

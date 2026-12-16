<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P21 (owner, 2026-12-16): one row a day per drive (the server's report, ./ops.sh disk-report) and one a day of the
 * application's own size, for the forecast of the time left on «Αντίγραφα ασφαλείας» (App\Services\Disks\HostDisks).
 * New tables: the old version never reads them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('disk_space_days')) {
            Schema::create('disk_space_days', function (Blueprint $table) {
                $table->id();
                $table->date('day');
                $table->string('drive', 191);                  // «C:» on Windows, the mount point on Linux
                $table->unsignedBigInteger('size');
                $table->unsignedBigInteger('free');
                $table->unique(['day', 'drive']);
            });
        }
        if (! Schema::hasTable('app_size_days')) {
            Schema::create('app_size_days', function (Blueprint $table) {
                $table->id();
                $table->date('day')->unique();
                $table->unsignedBigInteger('database_bytes');   // tables and indexes
                $table->unsignedBigInteger('files_bytes');      // every attachment, the trash's too
                $table->unsignedBigInteger('backups_bytes');    // full backups, year archives, daily backups
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('disk_space_days');
        Schema::dropIfExists('app_size_days');
    }
};

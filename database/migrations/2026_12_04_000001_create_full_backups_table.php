<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * R6q (owner, 2026-12-04): full backups, one row per backup (App\Services\Backups\FullBackups). The backup itself is a
 * folder with its manifest and database dump; its files are in the shared file store next to it.
 * The daily backup's «include the database» (dailyBackupDatabase) goes: the full backup replaces it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('full_backups', function (Blueprint $table) {
            $table->id();
            $table->string('name', 64)->nullable();            // plires-<Y-m-d_His>: the backup's folder
            $table->string('kind', 16);                         // manual | scheduled | before-restore
            $table->string('status', 16)->index();              // queued | running | ok | failed
            $table->dateTime('requested_at');
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->string('directory', 1024)->nullable();      // the store's root (…/full-backups; …/plires before R6z)
            $table->string('app_commit', 40)->nullable();
            $table->string('last_migration', 255)->nullable();
            $table->unsignedInteger('protocols')->default(0);
            $table->string('years', 255)->nullable();           // the protocol years it holds, «2019-2026»
            $table->unsignedInteger('files')->default(0);
            $table->unsignedBigInteger('files_bytes')->default(0);
            $table->unsignedInteger('new_files')->default(0);   // copied into the store by this backup
            $table->unsignedBigInteger('new_bytes')->default(0);
            $table->unsignedBigInteger('database_bytes')->default(0);
            $table->unsignedBigInteger('store_bytes')->default(0); // the whole store after this backup
            $table->string('progress', 255)->nullable();
            $table->text('error')->nullable();
            $table->string('verify_status', 16)->nullable();    // queued | running | ok | failed
            $table->dateTime('verified_at')->nullable();
            $table->text('verify_error')->nullable();
            $table->dateTime('alert_seen_at')->nullable();
            $table->unsignedInteger('user_id')->nullable();
        });

        DB::table('configs')->where('key', 'dailyBackupDatabase')->delete();
    }

    public function down(): void
    {
        Schema::dropIfExists('full_backups');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * R6v (owner, 2026-12-04): the test restores. The latest full backup loaded into a scratch database (never the live
 * one) and checked; once a month by the scheduler, or asked for on the backups page (App\Services\Backups\RestoreTests).
 * One row per test; its record survives a restore (FullRestores::KEPT_TABLES).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restore_tests', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16);                           // scheduled | catch-up | manual
            $table->dateTime('due_for')->nullable();              // scheduled: the first Sunday's time it was for
            $table->unsignedBigInteger('full_backup_id')->nullable();
            $table->string('backup_name', 64)->nullable();        // the backup tested, kept if the backup is deleted later
            $table->string('status', 16)->index();                // queued | running | ok | failed | cancelled
            $table->dateTime('requested_at');
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->string('progress', 255)->nullable();
            $table->text('error')->nullable();
            $table->json('results')->nullable();                  // what was compared: counts, files, migrations
            $table->dateTime('cancel_requested_at')->nullable();
            $table->dateTime('alert_seen_at')->nullable();
            $table->unsignedInteger('user_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restore_tests');
    }
};

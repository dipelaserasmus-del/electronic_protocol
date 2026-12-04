<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * R6s (owner, 2026-12-04): restores of a full backup, asked for on the backups page, done by the scheduler with the
 * application closed (App\Services\Backups\FullRestores). One row per restore; its record survives the restore.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('full_restores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('full_backup_id');
            $table->string('backup_name', 64)->nullable();        // the backup's name, kept if the backup is deleted later
            $table->string('status', 16)->index();                // queued | running | ok | failed | rolled_back | cancelled
            $table->dateTime('requested_at');
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->unsignedBigInteger('safety_backup_id')->nullable();   // the backup of the state before it
            $table->string('progress', 255)->nullable();
            $table->text('error')->nullable();
            $table->dateTime('alert_seen_at')->nullable();
            $table->unsignedInteger('user_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('full_restores');
    }
};

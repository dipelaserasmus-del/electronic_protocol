<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * P06 (owner, 2026-12-08): «Εξαγωγή σε φακέλους» on the backups page: a full backup written out by the scheduler as
 * ordinary folders (database.sql.gz, files/<real path>) into <backups folder>/exports/<name> (App\Services\Backups\
 * FullExports). One row per request; its record survives a restore (FullRestores::KEPT_TABLES). A new table: the old
 * version never reads it (legacy:export).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('full_exports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('full_backup_id')->nullable()->index();
            $table->string('backup_name', 64);                    // the backup exported, kept if the backup is deleted later
            $table->string('directory', 1024);                    // the backups' folder it was written into (<directory>/exports)
            $table->string('folder', 1024)->nullable();           // the result: <directory>/exports/<backup_name>
            $table->string('status', 16)->index();                // queued | running | ok | failed | cancelled
            $table->dateTime('requested_at');
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->unsignedInteger('files')->default(0);
            $table->unsignedBigInteger('bytes')->default(0);
            $table->unsignedInteger('renamed')->default(0);       // written as «name (2).ext» (the same name in other capitals)
            $table->string('progress', 255)->nullable();
            $table->text('error')->nullable();
            $table->dateTime('cancel_requested_at')->nullable();
            $table->dateTime('alert_seen_at')->nullable();
            $table->unsignedInteger('user_id')->nullable();       // who asked
            $table->unsignedInteger('cancelled_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('full_exports');
    }
};

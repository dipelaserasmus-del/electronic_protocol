<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * R6p (owner, 2026-12-03): the daily backups. One row per run: the day it is for, the period of changes it covers
 * (window_from, window_to], how it ended, its counts and where its archive was written.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_backups', function (Blueprint $table) {
            $table->id();
            $table->date('day')->index();
            $table->string('kind', 16);                       // scheduled | catch-up | manual
            $table->string('status', 16)->index();            // running | ok | failed
            $table->dateTime('window_from')->nullable();
            $table->dateTime('window_to')->index();
            $table->dateTime('started_at');
            $table->dateTime('finished_at')->nullable();
            $table->unsignedInteger('protocols_new')->default(0);
            $table->unsignedInteger('protocols_changed')->default(0);
            $table->unsignedInteger('protocols_deleted')->default(0);
            $table->unsignedInteger('attachments')->default(0);
            $table->unsignedBigInteger('attachments_bytes')->default(0);
            $table->unsignedInteger('missing_files')->default(0);
            $table->boolean('with_database')->default(false);
            $table->string('archive', 255)->nullable();        // file name
            $table->string('directory', 1024)->nullable();     // where it was written
            $table->boolean('fell_back')->default(false);      // the chosen folder failed: written to the app's folder
            $table->unsignedBigInteger('size')->default(0);
            $table->text('error')->nullable();
            $table->dateTime('alert_seen_at')->nullable();      // an administrator closed the failure's banner
            $table->unsignedInteger('user_id')->nullable();     // who started a manual run
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_backups');
    }
};

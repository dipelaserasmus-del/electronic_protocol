<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AR01c (owner, 2026-12-07): one row per protocol year that ever left the open state on its way to the archive ΑΡΙΑΔΝΗ
 * (App\Models\DetachedYear, App\Services\Archive\DetachedYears): locked (frozen and hidden), then removed for good
 * (AR01b). The permanent record of a removed year: kept across restores (FullRestores::KEPT_TABLES). A new table: the
 * old version never reads it (legacy:export).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('detached_years')) {
            return;
        }
        Schema::create('detached_years', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year')->unique();
            $table->string('state', 20);   // open | lock_requested | locking | locked | remove_requested | removing | removed
            $table->unsignedBigInteger('package_id')->nullable();
            $table->string('package_directory', 1024)->nullable();
            $table->char('package_manifest_sha256', 64)->nullable();
            $table->json('package_counts')->nullable();
            $table->char('digest', 64)->nullable();
            $table->unsignedBigInteger('backup_id')->nullable();
            $table->string('backup_name', 64)->nullable();
            $table->json('confirmations')->nullable();
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->dateTime('requested_at')->nullable();
            $table->unsignedBigInteger('locked_by')->nullable();
            $table->dateTime('locked_at')->nullable();
            $table->dateTime('remove_after')->nullable();
            $table->unsignedBigInteger('unlocked_by')->nullable();
            $table->dateTime('unlocked_at')->nullable();
            $table->unsignedBigInteger('remove_requested_by')->nullable();
            $table->dateTime('remove_requested_at')->nullable();
            $table->dateTime('removal_started_at')->nullable();   // the point of no return
            $table->dateTime('removed_at')->nullable();
            $table->json('removed_counts')->nullable();
            $table->dateTime('released_at')->nullable();
            $table->unsignedBigInteger('released_bytes')->nullable();
            $table->text('release_error')->nullable();
            $table->string('progress', 255)->nullable();
            $table->text('error')->nullable();
            $table->boolean('blocked')->default(false);
            $table->dateTime('cancel_requested_at')->nullable();
            $table->dateTime('alert_seen_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('detached_years');
    }
};

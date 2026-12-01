<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FS03: how the suggested folder fared, one row per day (owner, 2026-11-30: counted only if it costs nothing, so one
 * row updated in the save's own transaction): new protocols saved with a suggestion shown, how many took it, how many
 * chose another folder. No protocol, user or folder is recorded. A table already there is left alone (migrate:adopt-legacy).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('folder_suggest_days')) {
            Schema::create('folder_suggest_days', function (Blueprint $table) {
                $table->date('day')->primary();
                $table->unsignedInteger('shown')->default(0);
                $table->unsignedInteger('taken')->default(0);
                $table->unsignedInteger('other')->default(0);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('folder_suggest_days');
    }
};

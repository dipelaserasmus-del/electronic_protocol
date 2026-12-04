<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * R6r (owner, 2026-12-04): the year archives, one self-contained zip per closed protocol year (that year's files, the
 * whole database at that moment, a manifest), made once after a scheduled full backup, never removed by the tiers.
 * Also the unit the archive warehouse will import (AR01).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('year_archives', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year')->index();
            $table->string('status', 16);                       // ok | failed
            $table->string('file', 64)->nullable();             // year-<year>.zip (etos-<year>.zip before R6z)
            $table->string('directory', 1024)->nullable();
            $table->unsignedInteger('protocols')->default(0);
            $table->unsignedInteger('files')->default(0);
            $table->unsignedBigInteger('size')->default(0);
            $table->string('sha256', 64)->nullable();
            $table->unsignedBigInteger('full_backup_id')->nullable();   // the full backup it was made from
            $table->dateTime('created_at');
            $table->text('error')->nullable();
            $table->dateTime('alert_seen_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('year_archives');
    }
};

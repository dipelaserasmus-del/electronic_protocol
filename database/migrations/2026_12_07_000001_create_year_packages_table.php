<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AR01a (owner, 2026-12-07): the year packages written for the archive ΑΡΙΑΔΝΗ (App\Services\Archive\YearPackages):
 * asked for on «Παλαιά έτη (ΑΡΙΑΔΝΗ)», written by the scheduler, checked where they are. One row per request; the
 * package itself is the folder <directory>/<year>. A new table: the old version never reads it (legacy:export).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('year_packages', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year')->index();
            $table->string('status', 16);                        // queued | running | ok | failed | cancelled
            $table->dateTime('requested_at');
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();   // who asked
            $table->string('directory', 1024)->nullable();       // the archive folder it was written into
            $table->unsignedInteger('protocols')->default(0);
            $table->unsignedInteger('files')->default(0);
            $table->unsignedInteger('missing_files')->default(0);
            $table->unsignedBigInteger('bytes')->default(0);
            $table->char('manifest_sha256', 64)->nullable();     // which package this row wrote (its manifest.json)
            $table->string('progress', 255)->nullable();
            $table->text('error')->nullable();
            $table->dateTime('cancel_requested_at')->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->string('check_status', 16)->nullable();      // null | queued | running | ok | failed
            $table->dateTime('checked_at')->nullable();
            $table->text('check_error')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('year_packages');
    }
};

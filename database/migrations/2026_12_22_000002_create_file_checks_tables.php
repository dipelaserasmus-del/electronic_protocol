<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A15: the nightly look at the attachments' files (App\Services\Attachments\FileChecks): a row per file with a problem, and
 * one per run. New tables: the old version never reads them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('attachment_problems')) {
            Schema::create('attachment_problems', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('attachment_id')->unique();
                $table->string('problem', 20);                    // missing, changed, unreadable
                $table->char('found_sha256', 64)->nullable();     // changed: what the file on the disk is now
                $table->timestamp('found_at')->useCurrent();      // the first run that found it
                $table->timestamp('alert_seen_at')->nullable();   // «Το είδα» on the administrators' banner
            });
        }
        if (! Schema::hasTable('file_check_runs')) {
            Schema::create('file_check_runs', function (Blueprint $table) {
                $table->id();
                $table->timestamp('started_at')->useCurrent()->index();
                $table->timestamp('finished_at')->nullable();
                $table->unsignedInteger('files')->default(0);         // files with a known fingerprint, all looked for
                $table->unsignedInteger('old_missing')->default(0);   // missing and never measured: lost before this version
                $table->unsignedInteger('unmeasured')->default(0);    // there, but without a fingerprint to compare
                $table->unsignedInteger('files_read')->default(0);    // read whole and compared in this run
                $table->unsignedBigInteger('bytes_read')->default(0);
                $table->unsignedBigInteger('last_id')->default(0);    // the next run reads on from this attachment
                $table->boolean('unavailable')->default(false);       // the files' folder is not there: nothing recorded
                $table->text('error')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attachment_problems');
        Schema::dropIfExists('file_check_runs');
    }
};

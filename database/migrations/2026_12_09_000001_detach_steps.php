<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AR01b: the two steps of detaching a year (App\Services\Archive\YearDetach).
 * - detached_years.attempts: how many times a lock or removal check was cut off (the server stopped); after three the
 *   step is given up with an error.
 * - year_packages.fingerprint: YearPackageWriter::fingerprint() of the year when its package was written, the lock's
 *   quick check that nothing of the year changed since (the full digest is compared in the scheduler).
 * - detached_year_files.bytes / kept: what each planned file came to (deleted with its size, or kept for another row),
 *   so the removal's totals survive a crash or a stop.
 * New columns of tables the old version never reads.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('detached_years', 'attempts')) {
            Schema::table('detached_years', fn (Blueprint $table) => $table->unsignedTinyInteger('attempts')->default(0)->after('blocked'));
        }
        if (! Schema::hasColumn('year_packages', 'fingerprint')) {
            Schema::table('year_packages', fn (Blueprint $table) => $table->text('fingerprint')->nullable()->after('digest'));
        }
        // the removal's plan records what each file came to: its bytes when deleted, kept when another row needs it
        if (! Schema::hasColumn('detached_year_files', 'bytes')) {
            Schema::table('detached_year_files', function (Blueprint $table) {
                $table->unsignedBigInteger('bytes')->nullable();
                $table->boolean('kept')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('detached_years', 'attempts')) {
            Schema::table('detached_years', fn (Blueprint $table) => $table->dropColumn('attempts'));
        }
        if (Schema::hasColumn('detached_year_files', 'bytes')) {
            Schema::table('detached_year_files', fn (Blueprint $table) => $table->dropColumn(['bytes', 'kept']));
        }
        if (Schema::hasColumn('year_packages', 'fingerprint')) {
            Schema::table('year_packages', fn (Blueprint $table) => $table->dropColumn('fingerprint'));
        }
    }
};

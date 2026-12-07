<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AR01c: the full-content digest of the year a package was written from (DetachedYears::digest()), so locking the year
 * (AR01b) can prove the application still holds exactly what the package holds. A package without one (written before
 * AR01c) is refused by the lock: a new package is written.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('year_packages', 'digest')) {
            Schema::table('year_packages', fn (Blueprint $table) => $table->char('digest', 64)->nullable()->after('manifest_sha256'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('year_packages', 'digest')) {
            Schema::table('year_packages', fn (Blueprint $table) => $table->dropColumn('digest'));
        }
    }
};

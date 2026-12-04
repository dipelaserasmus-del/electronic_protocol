<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * R6r (review): the backup time a scheduled full backup was made for, kept when it is asked for. Recalculated from the
 * setting, a later fullBackupTime moved old backups to the day before (a 1 January one to the previous year) and the
 * tiers could delete the real year-end backup.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('full_backups', function (Blueprint $table) {
            $table->dateTime('covered_at')->nullable()->after('requested_at');
        });
    }

    public function down(): void
    {
        Schema::table('full_backups', function (Blueprint $table) {
            $table->dropColumn('covered_at');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * R6t (owner, 2026-12-04): a full backup or its check can be cancelled from the page. The scheduler stops at its next
 * step when it sees cancel_requested_at; cancelled_by is who asked.
 */
return new class extends Migration
{
    /** Idempotent, as every migration that is not a create_*_table one (migrate:adopt-legacy runs them again) */
    public function up(): void
    {
        if (Schema::hasColumn('full_backups', 'cancel_requested_at')) {
            return;
        }
        Schema::table('full_backups', function (Blueprint $table) {
            $table->dateTime('cancel_requested_at')->nullable()->after('progress');
            $table->unsignedInteger('cancelled_by')->nullable()->after('cancel_requested_at');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('full_backups', 'cancel_requested_at')) {
            return;
        }
        Schema::table('full_backups', function (Blueprint $table) {
            $table->dropColumn(['cancel_requested_at', 'cancelled_by']);
        });
    }
};

<?php

use App\Services\Backups\BackupLayout;
use Illuminate\Database\Migrations\Migration;

/**
 * R6z (owner, 2026-12-05): the backups' folders get English names (plires → full-backups, antigrafa → copies, arxeia →
 * store, etisia → yearly). Renamed on the same disk, then the paths the database holds. A backup running now, or a
 * chosen folder not available now (an unplugged disk): the next full-backup run does it (FullBackups::work()).
 */
return new class extends Migration
{
    public function up(): void
    {
        BackupLayout::adoptAllLocked();
    }

    public function down(): void
    {
        // the new names stay: the code before R6z is not run on renamed folders
    }
};

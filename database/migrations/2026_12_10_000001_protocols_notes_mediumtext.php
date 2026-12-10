<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Z33 (C38): protocols.paratiriseis is MEDIUMTEXT on every installation. ProtocolWriter accepts up to 1,000,000
 * characters and adds its notes to it (receipts, assignment e-mails, «διεκπεραιώθηκε από»). A database converted from
 * the old utf8 one already has MEDIUMTEXT (MySQL widened the TEXT column when converting it to utf8mb4); a fresh one
 * was created as utf8mb4 from the start and kept TEXT (64 KB, about 32,000 Greek letters), so a longer text was an SQL
 * error. Safe to run twice; nothing to undo (narrowing it again could cut stored notes).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql' || ! Schema::hasColumn('protocols', 'paratiriseis')) {
            return;
        }
        $type = DB::table('information_schema.COLUMNS')->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'protocols')->where('COLUMN_NAME', 'paratiriseis')->value('DATA_TYPE');
        if (in_array(strtolower((string) $type), ['mediumtext', 'longtext'], true)) {
            return;
        }
        DB::statement('ALTER TABLE `protocols` MODIFY `paratiriseis` MEDIUMTEXT NULL');
    }

    public function down(): void
    {
    }
};

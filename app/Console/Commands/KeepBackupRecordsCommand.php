<?php

namespace App\Console\Commands;

use App\Services\Backups\FullRestores;
use Illuminate\Console\Command;

/**
 * Z33 (C27): the in-app backups' records and settings (FullRestores::KEPT_TABLES, KEPT_SETTINGS) carried across a load
 * of an older database by `./ops.sh restore` (and so `./ops.sh update --back`), as a restore from the page carries them:
 *   php artisan backups:keep-records <file>               written to <file> (JSON) before the load
 *   php artisan backups:keep-records <file> --put-back    put back from <file> after the load and `migrate`
 * Without it the old database brought back the backups' rows of its own day: the full backups made since then had
 * folders but no rows (not listed, not restorable, never pruned), and backups pruned since came back as «OK».
 */
class KeepBackupRecordsCommand extends Command
{
    protected $signature = 'backups:keep-records {file : the JSON file} {--put-back : put the records of <file> back}';

    protected $description = 'The backups\' records, kept before a database is loaded and put back after it';

    public function handle(FullRestores $restores): int
    {
        $file = (string) $this->argument('file');
        if (! $this->option('put-back')) {
            $kept = $restores->keep();
            $json = json_encode($kept, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
            $old = umask(0077);   // the backups' records name folders and people: readable only by whoever wrote them
            try {
                if (@file_put_contents($file, $json) !== strlen($json)) {
                    $this->error("$file was not written.");

                    return self::FAILURE;
                }
            } finally {
                umask($old);
            }
            $this->line($kept['tables'] === [] ? 'The database has no backup records: after the load they stay as the loaded database has them.'
                : 'The backups\' records are kept: '.$file);

            return self::SUCCESS;
        }
        $kept = json_decode((string) @file_get_contents($file), true);
        if (! is_array($kept) || ! is_array($kept['tables'] ?? null) || ! is_array($kept['settings'] ?? null)) {
            $this->error("$file is missing or cannot be read: the backups' records are as the loaded database has them.");

            return self::FAILURE;
        }
        if ($kept['tables'] === [] && $kept['settings'] === []) {
            // Z33 (R5): the database before the load had none (a new PC): the loaded database's records stay
            $this->line('The database before the load had no backup records: they stay as the loaded database has them.');

            return self::SUCCESS;
        }
        try {
            $restores->putBack($kept);   // Z33 (R6): one transaction
        } catch (\Throwable $e) {
            $this->error('The backups\' records were not put back ('.$e->getMessage().'): they stay as the loaded database has them.');

            return self::FAILURE;
        }
        $this->line('The backups\' records are put back as they were before the load.');

        return self::SUCCESS;
    }
}

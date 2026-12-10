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

    protected $description = 'Οι εγγραφές των αντιγράφων ασφαλείας κρατούνται πριν από τη φόρτωση μιας βάσης και επανέρχονται μετά';

    public function handle(FullRestores $restores): int
    {
        $file = (string) $this->argument('file');
        if (! $this->option('put-back')) {
            $kept = $restores->keep();
            $json = json_encode($kept, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
            $old = umask(0077);   // the backups' records name folders and people: readable only by whoever wrote them
            try {
                if (@file_put_contents($file, $json) !== strlen($json)) {
                    $this->error("Δεν γράφτηκε το $file.");

                    return self::FAILURE;
                }
            } finally {
                umask($old);
            }
            $this->line($kept['tables'] === [] ? 'Η βάση δεν έχει εγγραφές αντιγράφων ασφαλείας: μετά τη φόρτωση μένουν όπως στη βάση που φορτώνεται.'
                : 'Κρατήθηκαν οι εγγραφές των αντιγράφων ασφαλείας: '.$file);

            return self::SUCCESS;
        }
        $kept = json_decode((string) @file_get_contents($file), true);
        if (! is_array($kept) || ! is_array($kept['tables'] ?? null) || ! is_array($kept['settings'] ?? null)) {
            $this->error("Το $file λείπει ή δεν διαβάζεται: οι εγγραφές των αντιγράφων ασφαλείας είναι όπως στη βάση που φορτώθηκε.");

            return self::FAILURE;
        }
        if ($kept['tables'] === [] && $kept['settings'] === []) {
            // Z33 (R5): the database before the load had none (a new PC): the loaded database's records stay
            $this->line('Η βάση πριν από τη φόρτωση δεν είχε εγγραφές αντιγράφων ασφαλείας: μένουν όπως στη βάση που φορτώθηκε.');

            return self::SUCCESS;
        }
        try {
            $restores->putBack($kept);   // Z33 (R6): one transaction
        } catch (\Throwable $e) {
            $this->error('Οι εγγραφές των αντιγράφων ασφαλείας δεν επανήλθαν ('.$e->getMessage().'): έμειναν όπως στη βάση που φορτώθηκε.');

            return self::FAILURE;
        }
        $this->line('Οι εγγραφές των αντιγράφων ασφαλείας επανήλθαν όπως ήταν πριν από τη φόρτωση.');

        return self::SUCCESS;
    }
}

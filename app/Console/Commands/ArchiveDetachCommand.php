<?php

namespace App\Console\Commands;

use App\Services\Archive\DetachedYears;
use Illuminate\Console\Command;

/**
 * AR01c: the guard of the years detached to ΑΡΙΑΔΝΗ (DetachedYears::guard()), every minute by the scheduler: the
 * ledgers merged and written again, a removed year's rows deleted again after a raw load, the backups let go of its
 * files. `--heal`: the same at once, after the system operator loaded a database (ops.sh restore, import-old) and
 * before the application opens. AR01b adds the lock and removal steps here.
 */
class ArchiveDetachCommand extends Command
{
    protected $signature = 'archive:detach {--heal : after a database was loaded by hand: the record merged and a removed year\'s rows deleted again, now}';

    protected $description = 'Αρχείο παλαιών ετών (ΑΡΙΑΔΝΗ): τα αποσπασμένα έτη μένουν εκτός εφαρμογής (και μετά από επαναφορά)';

    public function handle(): int
    {
        DetachedYears::forget();
        $done = DetachedYears::guard();
        foreach ($done['purged'] as $year) {
            $this->line("Το $year αφαιρέθηκε ξανά (είχε επανέλθει με φόρτωση βάσης).");
        }
        foreach ($done['released'] as $year) {
            $this->line("Τα αντίγραφα άφησαν τα αρχεία του $year.");
        }
        if ($this->option('heal')) {
            $hidden = DetachedYears::hidden();
            $this->line($hidden === [] ? 'Κανένα αποσπασμένο έτος.' : 'Αποσπασμένα ή κλειδωμένα έτη (εκτός εφαρμογής): '.implode(', ', $hidden).'.');
        }

        return self::SUCCESS;
    }
}

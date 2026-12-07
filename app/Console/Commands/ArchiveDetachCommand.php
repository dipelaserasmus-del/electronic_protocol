<?php

namespace App\Console\Commands;

use App\Services\Archive\DetachedYears;
use App\Services\Archive\YearDetach;
use Illuminate\Console\Command;

/**
 * AR01c: the guard of the years detached to ΑΡΙΑΔΝΗ (DetachedYears::guard()), every minute by the scheduler: the
 * ledgers merged and written again, a removed year's rows deleted again after a raw load, the backups let go of its
 * files. `--heal`: the same at once, after the system operator loaded a database (ops.sh restore, import-old) and
 * before the application opens. AR01b: then the two steps asked for on «Παλαιά έτη (ΑΡΙΑΔΝΗ)» (YearDetach::work()):
 * the lock's check, the removal; never with --heal (the application is closed then).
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

            return self::SUCCESS;
        }
        $worked = app(YearDetach::class)->work();
        if ($worked === null) {
            $this->line('Γίνεται άλλη εργασία αντιγράφων· ξαναδοκιμάζεται σε ένα λεπτό.');
        }
        foreach ($worked ?? [] as $year) {
            $this->line("Έτος $year: ".DetachedYears::state($year).'.');
        }

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Services\Archive\PackageChecker;
use Illuminate\Console\Command;

/**
 * AR00: check a year package (format 1, docs/ARCHIVE-PACKAGE.md) where it is: every file against SHA256SUMS, nothing
 * missing or extra, the manifest, the database. Read-only. --quick: sizes only, no SHA-256 (minutes instead of hours
 * for a year of 72 GB).
 */
class ArchiveCheckCommand extends Command
{
    protected $signature = 'archive:check {path : ο φάκελος του πακέτου ενός έτους} {--quick : μόνο μεγέθη, χωρίς SHA-256}';

    protected $description = 'Έλεγχος ενός πακέτου έτους (αρχείο παλαιών ετών, ΑΡΙΑΔΝΗ): αρχεία, manifest, βάση';

    public function handle(PackageChecker $checker): int
    {
        $result = $checker->check($this->argument('path'), ! $this->option('quick'));
        $m = $result['manifest'];
        if ($result['ok']) {
            $this->info(sprintf('✓ Έτος %d: %d πρωτόκολλα, %d αρχεία (%s), όλα σωστά%s.', $m['year'], $m['counts']['protocols'],
                $m['counts']['files'], number_format($m['counts']['bytes'] / 1048576, 1).' MB', $this->option('quick') ? ' (γρήγορος έλεγχος: μόνο μεγέθη)' : ''));

            return self::SUCCESS;
        }
        $this->error('✗ Το πακέτο έχει προβλήματα:');
        foreach ($result['problems'] as $p) {
            $this->line('  - '.$p);
        }

        return self::FAILURE;
    }
}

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
    protected $signature = 'archive:check {path : the folder of one year\'s package} {--quick : sizes only, no SHA-256}';

    protected $description = 'Checks one year package (the archive of old years, ΑΡΙΑΔΝΗ): files, manifest, database';

    public function handle(PackageChecker $checker): int
    {
        $result = $checker->check($this->argument('path'), ! $this->option('quick'));
        $m = $result['manifest'];
        if ($result['ok']) {
            $this->info(sprintf('✓ Year %d: %d protocols, %d files (%s), all correct%s.', $m['year'], $m['counts']['protocols'],
                $m['counts']['files'], number_format($m['counts']['bytes'] / 1048576, 1).' MB', $this->option('quick') ? ' (quick check: sizes only)' : ''));

            return self::SUCCESS;
        }
        $this->error('✗ The package has problems:');
        foreach ($result['problems_en'] as $p) {
            $this->line('  - '.$p);
        }

        return self::FAILURE;
    }
}

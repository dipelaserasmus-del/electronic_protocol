<?php

namespace App\Console\Commands;

use App\Models\FullBackup;
use App\Services\Backups\FullBackups;
use App\Services\Backups\FullRestores;
use App\Services\Backups\RestoreTests;
use App\Services\Backups\ScheduledFullBackups;
use Illuminate\Console\Command;

/**
 * R6q: the full backups. Run every minute by the scheduler container (routes/console.php): makes the backups asked for
 * on the backups page and the checks asked for (FullBackups::work()). R6r: first asks for the scheduled one when due,
 * and after a good scheduled one applies the tiers and makes the year archives (ScheduledFullBackups::run()). --now: one now, in this process (the system
 * operator; ops.sh); it waits for one being made. --list: the last five, for `ops.sh status`.
 * R6v: then the monthly test restore when due, or one asked for on the page (RestoreTests::run()).
 * P06: then a full backup written out as folders, asked for on the page («Εξαγωγή σε φακέλους», FullExports::work()).
 */
class FullBackupCommand extends Command
{
    protected $signature = 'backups:full {--now : ένα πλήρες αντίγραφο τώρα} {--list : τα τελευταία πλήρη αντίγραφα (ops.sh status)}';

    protected $description = 'Πλήρη αντίγραφα ασφαλείας (βάση και όλα τα αρχεία): όσα ζητήθηκαν από τη σελίδα, και οι έλεγχοί τους';

    public function handle(FullBackups $backups, ScheduledFullBackups $scheduled, FullRestores $restores, RestoreTests $tests): int
    {
        if ($this->option('list')) {
            $last = FullBackup::orderByDesc('id')->limit(5)->get();
            foreach ($last as $b) {
                $this->line(($b->finished_at ?? $b->requested_at)->format('Y-m-d H:i').'  '.$b->status.'  '.($b->folder() ?? '').($b->error ? '  '.strtok($b->error, "\n") : ''));
            }
            if ($last->isEmpty()) {
                $this->line('none');
            }

            return self::SUCCESS;
        }
        if ($this->option('now')) {
            $made = $backups->makeNow();
            if ($made === null) {
                $this->warn('Ένα πλήρες αντίγραφο περιμένει ή γίνεται ήδη· θα ολοκληρωθεί από τον scheduler.');

                return self::FAILURE;
            }
            $done = [$made];
        } else {
            // R6s: a restore asked for on the page comes first (it closes the application while it runs)
            if (($restore = $restores->work()) !== null) {
                $restore->status === \App\Models\FullRestore::OK
                    ? $this->info('Επαναφορά: ολοκληρώθηκε ('.$restore->backup_name.')')
                    : $this->error('Επαναφορά: '.$restore->status.': '.$restore->error);
            }
            $done = $scheduled->run();
            // R6v: after the backups (the scheduled one is made first, then tested)
            if (($test = $tests->run()) !== null) {
                $test->status === \App\Models\RestoreTest::OK
                    ? $this->info('Δοκιμαστική επαναφορά: εντάξει ('.$test->backup_name.')')
                    : $this->error('Δοκιμαστική επαναφορά: '.$test->status.': '.$test->error);
            }
            // P06: a backup written out as folders, asked for on the page (holds the lock: after everything else)
            if (($export = app(\App\Services\Backups\FullExports::class)->work()) !== null) {
                $this->info('Εξαγωγή σε φακέλους ('.$export->backup_name.'): '.$export->status
                    .($export->folder ? ': '.$export->folder : '').($export->error ? ': '.strtok($export->error, "\n") : ''));
            }
        }
        $failed = false;
        foreach ($done as $b) {
            if ($b->status !== FullBackup::OK) {
                $this->error('ΣΦΑΛΜΑ: '.$b->error);
                $failed = true;
            } elseif ($b->verify_status === FullBackup::FAILED) {
                $this->error('Έλεγχος '.$b->name.': '.$b->verify_error);
                $failed = true;
            } else {
                $this->info(($b->verify_status === FullBackup::OK && $b->verified_at?->greaterThan($b->finished_at) ? 'Έλεγχος εντάξει: ' : 'Ολοκληρώθηκε: ')
                    .$b->folder().' ('.$b->files.' αρχεία, '.$b->new_files.' νέα)');
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}

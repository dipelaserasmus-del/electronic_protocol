<?php

namespace App\Console\Commands;

use App\Models\FullBackup;
use App\Services\Backups\FullBackupExport;
use App\Support\FileBadge;
use Illuminate\Console\Command;

/**
 * P05: a full backup written out as an ordinary folder (database.sql.gz, files/<real path>, manifest.json, README.txt)
 * in <target>; every file checked against the manifest; nothing in the application changes. The system operator runs
 * it through `./ops.sh export-full <name> <folder>`.
 */
class FullBackupExportCommand extends Command
{
    protected $signature = 'backups:export {backup : το όνομα του πλήρους αντιγράφου (full-…)} {target : ο φάκελος όπου γράφεται}';

    protected $description = 'Ένα πλήρες αντίγραφο ως κανονικός φάκελος: η βάση (database.sql.gz) και τα αρχεία με τα ονόματά τους';

    public function handle(FullBackupExport $export): int
    {
        $backup = FullBackup::where('name', (string) $this->argument('backup'))->where('status', FullBackup::OK)->first();
        if ($backup === null) {
            $this->error('Δεν υπάρχει ολοκληρωμένο πλήρες αντίγραφο με το όνομα «'.$this->argument('backup').'». Αυτά υπάρχουν:');
            foreach (FullBackup::where('status', FullBackup::OK)->whereNotNull('name')->orderByDesc('id')->limit(30)->get() as $b) {
                $this->line('  '.$b->name.'  '.$b->finished_at?->format('d/m/Y H:i').'  '.$b->files.' αρχεία');
            }

            return self::FAILURE;
        }
        try {
            $done = $export->export($backup, (string) $this->argument('target'), fn (string $line) => $this->line($line));
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info('Έτοιμο: '.$done['folder'].' ('.$done['files'].' αρχεία, '.FileBadge::size($done['bytes']).', και database.sql.gz).');

        return self::SUCCESS;
    }
}

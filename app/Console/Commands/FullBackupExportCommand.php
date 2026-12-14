<?php

namespace App\Console\Commands;

use App\Exceptions\TwoLanguageException;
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
    protected $signature = 'backups:export {backup : the full backup\'s name (full-…)} {target : the folder to write into}';

    protected $description = 'A full backup as an ordinary folder: the database (database.sql.gz) and the files under their names';

    public function handle(FullBackupExport $export): int
    {
        $backup = FullBackup::where('name', (string) $this->argument('backup'))->where('status', FullBackup::OK)->first();
        if ($backup === null) {
            $this->error('There is no finished full backup named «'.$this->argument('backup').'». These are there:');
            foreach (FullBackup::where('status', FullBackup::OK)->whereNotNull('name')->orderByDesc('id')->limit(30)->get() as $b) {
                $this->line('  '.$b->name.'  '.$b->finished_at?->format('d/m/Y H:i').'  '.$b->files.' files');
            }

            return self::FAILURE;
        }
        try {
            $done = $export->export($backup, (string) $this->argument('target'), fn (string $greek, string $english) => $this->line($english));
        } catch (\Throwable $e) {
            $this->error(TwoLanguageException::english($e));

            return self::FAILURE;
        }
        $this->info('Ready: '.$done['folder'].' ('.$done['files'].' files, '.FileBadge::size($done['bytes']).', and database.sql.gz).');

        return self::SUCCESS;
    }
}

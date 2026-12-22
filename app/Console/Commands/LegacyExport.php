<?php

namespace App\Console\Commands;

use App\Services\Legacy\LegacyExporter;
use Illuminate\Console\Command;

/**
 * P02: the database for the OLD version (the way back), see LegacyExporter. Only reads the database. Prints counts
 * only, never names or subjects. The files go back with ops.sh export-old (or a copy of storage/app/arxeio and trash).
 */
class LegacyExport extends Command
{
    protected $signature = 'legacy:export
        {file : the .sql file to write, e.g. local-data/for-old-version.sql (a path inside the code folder)}
        {--force : replace the file if it exists}';

    protected $description = 'Write the database as an SQL file the old version (XAMPP, MariaDB 10.4) can load: the way back';

    public function handle(LegacyExporter $exporter): int
    {
        $file = (string) $this->argument('file');
        $path = str_starts_with($file, '/') ? $file : base_path($file);
        if (file_exists($path) && ! $this->option('force')) {
            $this->error("$file exists: choose another name or add --force.");

            return self::FAILURE;
        }
        if (! is_dir(dirname($path)) && ! @mkdir(dirname($path), 0775, true)) {
            $this->error('Cannot create the folder '.dirname($file).'.');

            return self::FAILURE;
        }

        $result = $exporter->export($path, function (string $table, int $rows) {
            $this->line(sprintf('  %-28s %8d', $table, $rows));
        });

        $n = $result['notes'];
        $this->newLine();
        $this->line('In the old shape:');
        $this->line("  protocols with assignments as text (diekperaiosi): {$n['protocols_assignments_text']}");
        $this->line("  old impossible dates put back: {$n['invalid_dates_back']}");
        $this->line("  trashed attachments with the old path: {$n['trash_paths']}");
        $this->line("  attachments of protocols in the trash (kept; the old version lists them in its trash): {$n['attachments_of_trashed_protocols']}");
        $this->line("  settings of the old version put back: {$n['settings_back']}");
        $this->line("  «Υπεύθυνος Πρωτοκόλλου» users written as «Αναθέτων» (the old version has no such role): {$n['managers_as_assigners']}");
        if ($n['receipts_waiting'] > 0) {
            $this->warn("  WARNING: {$n['receipts_waiting']} receipt(s) still wait to be sent (R5zl). The old version will not send them, and after a return the new one asks an administrator first (the list: «Ρυθμίσεις → Ειδοποιήσεις»).");
        }
        if ($n['forwards_waiting'] > 0) {
            $this->warn("  WARNING: {$n['forwards_waiting']} forwarded e-mail(s) still wait to be sent (FR04). The old version will not send them, and after a return the new one asks a person first (the list: «Προωθήσεις»).");
        }
        if ($n['emails_waiting'] > 0) {
            $this->warn("  WARNING: {$n['emails_waiting']} registered or read e-mail(s) still wait in the mail server's inbox (R5zk). The old version would offer them as new. "
                .'Open the new version (docker compose exec app php artisan up), wait for the mail server (docker compose exec -u www-data app php artisan inbox:sync --now), and export again; or move them in the webmail (the list: «Ρυθμίσεις → Εισερχόμενα»).');
        }
        $this->info(sprintf('Written: %s (%.1f MB). Its last line starts with «%s».', $file, filesize($path) / 1048576, LegacyExporter::END_MARKER));

        return self::SUCCESS;
    }
}

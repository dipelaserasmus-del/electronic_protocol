<?php

namespace App\Http\Controllers;

use App\Services\Attachments\Expired;
use Illuminate\Routing\Controllers\HasMiddleware;

/**
 * R6c: administration pages (administrators only). The pages are Livewire components; their changes are actions of
 * the page (CSRF-checked), no longer plain links:
 *  - /settings  App\Livewire\SettingsPage (was POST /settings, which stored any posted key)
 *  - /backups   App\Livewire\BackupPage   (was GET /backup and GET /deleteBackup/{name})
 *  - /arxeio    App\Livewire\ArchivePage  (was GET /delExpired and GET /delDeleted; emptying the trash is on /trash)
 *  - /expired   the expired attachments to print
 */
class ConfigController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return ['auth', 'admin:home'];
    }

    public function index()
    {
        return view('config');
    }

    /** R6e: the application's log (administrators: this controller's middleware) */
    public function logs()
    {
        return view('logs');
    }

    public function backups()
    {
        return view('backup');
    }

    /**
     * R6q: a full backup's database (database.sql.gz), by its row (the path comes from the row, never from the address).
     * The files of a full backup are not downloaded through the browser: they are many and stay in the backups' folder.
     */
    public function downloadFullBackup(int $id)
    {
        $backup = \App\Models\FullBackup::findOrFail($id);
        $path = $backup->databasePath();
        abort_unless($path !== null && preg_match(\App\Services\Backups\FullBackups::NAME_PATTERN, (string) $backup->name), 404);
        // Z33 (C36): the whole database leaves the server: recorded, as a single attachment's download is
        \App\Services\Audit\AuditLog::record('downloaded', 'backup', $backup->id, null, null, ['name' => $backup->name, 'kind' => 'full']);

        return self::sendBackupFile($path, $backup->name.'-database.sql.gz', 'application/gzip');
    }

    /**
     * R6u: an encrypted file is sent decrypted (the administrator, signed in, gets the database or the zip itself); one
     * whose key is not in .env is not found (the page shows no link for it)
     */
    private static function sendBackupFile(string $path, string $name, string $type)
    {
        $fingerprint = \App\Services\Backups\Sealed::fingerprint($path);
        if ($fingerprint === null) {
            return response()->download($path, $name, ['Content-Type' => $type]);
        }
        abort_if(\App\Services\Backups\BackupKey::find($fingerprint) === null, 404);
        $source = \App\Services\Backups\Sealed::readable($path);

        return response()->streamDownload(function () use ($source) {
            readfile($source);
        }, $name, ['Content-Type' => $type, 'Content-Length' => (string) \App\Services\Backups\Sealed::plainSize((int) filesize($path))]);
    }

    /** R6r: a year archive's zip, by its row */
    public function downloadYearArchive(int $id)
    {
        $archive = \App\Models\YearArchive::findOrFail($id);
        $path = $archive->path();
        abort_unless($path !== null && preg_match(\App\Services\Backups\YearArchives::NAME_PATTERN, (string) $archive->file), 404);
        \App\Services\Audit\AuditLog::record('downloaded', 'backup', $archive->id, null, null, ['name' => $archive->file, 'kind' => 'year']);   // Z33 (C36)

        return self::sendBackupFile($path, preg_replace('/\.enc$/', '', (string) $archive->file), 'application/zip');
    }

    /** R6s: «Το είδα» on the banner of a restore that ended */
    public function fullRestoreSeen(int $id)
    {
        \App\Models\FullRestore::whereKey($id)->whereNull('alert_seen_at')->update(['alert_seen_at' => now()]);

        return \App\Support\SafeBack::redirect();   // Z33 (C43)
    }

    /** AR01b: «Το είδα» on the banner of a year's removal that stopped (it comes back with a new stop) */
    public function detachedYearSeen(int $id)
    {
        \App\Models\DetachedYear::whereKey($id)->whereNull('alert_seen_at')->update(['alert_seen_at' => now()]);

        return \App\Support\SafeBack::redirect();   // Z33 (C43)
    }

    /** R6v: «Το είδα» on the banner of a failed test restore */
    public function restoreTestSeen(int $id)
    {
        \App\Models\RestoreTest::whereKey($id)->whereNull('alert_seen_at')->update(['alert_seen_at' => now()]);

        return \App\Support\SafeBack::redirect();   // Z33 (C43)
    }

    /** P06: «Το είδα» on the banner of a failed export to folders */
    public function fullExportSeen(int $id)
    {
        \App\Models\FullExport::whereKey($id)->whereNull('alert_seen_at')->update(['alert_seen_at' => now()]);

        return \App\Support\SafeBack::redirect();   // Z33 (C43)
    }

    /** A15: «Το είδα» on the banner of the attachments' files missing or changed on the disk */
    public function fileProblemsSeen(int $id)
    {
        \App\Services\Attachments\FileChecks::seen($id);

        return \App\Support\SafeBack::redirect();
    }

    /** R6r: «Το είδα» on the banner of a failed year archive */
    public function yearArchiveSeen(int $id)
    {
        \App\Models\YearArchive::whereKey($id)->whereNull('alert_seen_at')->update(['alert_seen_at' => now()]);

        return \App\Support\SafeBack::redirect();   // Z33 (C43)
    }

    /** R6q: «Το είδα» on the banner of a failed full backup or check */
    public function fullBackupSeen(int $id)
    {
        \App\Models\FullBackup::whereKey($id)->whereNull('alert_seen_at')->update(['alert_seen_at' => now()]);

        return \App\Support\SafeBack::redirect();   // Z33 (C43)
    }

    /** R6p: a daily backup's zip, by its row (the path comes from the row, never from the address) */
    public function downloadDailyBackup(int $id)
    {
        $run = \App\Models\DailyBackup::findOrFail($id);
        $path = $run->archivePath();
        abort_unless($path !== null && preg_match(\App\Services\Backups\DailyArchive::NAME_PATTERN, (string) $run->archive), 404);
        \App\Services\Audit\AuditLog::record('downloaded', 'backup', $run->id, null, null, ['name' => $run->archive, 'kind' => 'daily']);   // Z33 (C36)

        return response()->download($path, $run->archive, ['Content-Type' => 'application/zip']);
    }

    /** R6p: «Το είδα» on the banner of a failed daily backup (it comes back only with a new failure) */
    public function dailyBackupSeen(int $id)
    {
        \App\Models\DailyBackup::whereKey($id)->whereNull('alert_seen_at')->update(['alert_seen_at' => now()]);

        return \App\Support\SafeBack::redirect();   // Z33 (C43)
    }

    public function arxeio()
    {
        return view('arxeio');
    }

    /** The list to print; /expired/1 (the old "files in the trash" list) is the trash page now */
    public function expired(Expired $expired, $deleted = null)
    {
        if ($deleted) {
            return redirect('/trash');
        }
        return view('expired', ['items' => $expired->query()->get()]);
    }
}

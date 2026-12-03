<?php

namespace App\Livewire;

use App\Models\DailyBackup;
use App\Services\Backups\BackupDestination;
use App\Services\Backups\DailyBackups;
use App\Services\DatabaseBackup;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;

/**
 * R6c: "Backup" (administrators): make a copy of the database (B10: App\Services\DatabaseBackup), list the copies with
 * size and date, download (GET /downloadBackup/{name}) and delete them. Creating and deleting are actions of the page:
 * before they were plain links (GET /backup, GET /deleteBackup/{name}) without a CSRF check.
 * R6p (owner, 2026-12-03): «Αντίγραφα ασφαλείας»: the daily backups first (App\Services\Backups\DailyBackups), a row
 * per run with its figures, «Αντίγραφο τώρα», download (GET /downloadDailyBackup/{id}) and delete; then the database copies.
 */
class BackupPage extends Component
{
    /** Z03 (security review): on every request, not only when the page opens (a demoted administrator's open page) */
    public function boot(): void
    {
        abort_unless(auth()->user()?->role?->role === Roles::ADMIN, 403);
    }

    public function mount(): void
    {
        self::authorizeAdmin();
    }

    private static function authorizeAdmin(): void
    {
        abort_unless(auth()->user()?->role?->role === Roles::ADMIN, 403);
    }

    public function create(): void
    {
        self::authorizeAdmin();
        try {
            $name = app(DatabaseBackup::class)->create();   // R6p review: MYSQLDUMP_PATH through the container's binding
            $this->dispatch('toast', message: "Δημιουργήθηκε το αντίγραφο $name.", type: 'success');
        } catch (\RuntimeException $e) {
            Log::error('Backup failed: '.$e->getMessage());
            $this->dispatch('toast', message: 'Το αντίγραφο δεν δημιουργήθηκε. '.$e->getMessage(), type: 'error');
        }
    }

    /** R6p: a daily backup now (today's changes since the last one), with the e-mail, as the scheduled one */
    public function runDaily(): void
    {
        self::authorizeAdmin();
        $run = app(DailyBackups::class)->runNow(auth()->id());
        if ($run === null) {
            $this->dispatch('toast', message: 'Ένα αντίγραφο γίνεται ήδη· δοκιμάστε σε λίγο.', type: 'warning');
        } elseif ($run->status === DailyBackup::OK) {
            $this->dispatch('toast', message: 'Δημιουργήθηκε το ημερήσιο αντίγραφο '.$run->archive.'.', type: $run->fell_back ? 'warning' : 'success');
        } else {
            $this->dispatch('toast', message: 'Το ημερήσιο αντίγραφο απέτυχε: '.strtok((string) $run->error, "\n"), type: 'error');
        }
    }

    /** R6p: the archive of a daily backup is deleted (the row stays, as the day's record) */
    public function deleteDaily(int $id): void
    {
        self::authorizeAdmin();
        $run = DailyBackup::findOrFail($id);
        // review of R6p: the row forgets the file only when it is really gone (a read-only disk keeps it listed)
        if (! $run->deleteArchive()) {
            $this->dispatch('toast', message: 'Το αρχείο δεν διαγράφηκε: ο φάκελος '.$run->directory.' δεν επιτρέπει διαγραφή.', type: 'error');
            return;
        }
        $run->update(['archive' => null]);
        $this->dispatch('toast', message: 'Διαγράφηκε το αρχείο του αντιγράφου.', type: 'success');
    }

    public function delete(string $name): void
    {
        self::authorizeAdmin();
        abort_unless(DatabaseBackup::isValidName($name), 404);
        Storage::disk('local')->delete(DatabaseBackup::DIR.'/'.$name);
        $this->dispatch('toast', message: "Διαγράφηκε το $name.", type: 'success');
    }

    /** @return list<array{name: string, size: int, time: int}> newest first */
    public static function files(): array
    {
        $disk = Storage::disk('local');
        $files = [];
        foreach ($disk->files(DatabaseBackup::DIR) as $path) {
            $name = basename($path);
            if (DatabaseBackup::isValidName($name)) {
                $files[] = ['name' => $name, 'size' => (int) $disk->size($path), 'time' => (int) $disk->lastModified($path)];
            }
        }
        usort($files, fn ($a, $b) => [$b['time'], $b['name']] <=> [$a['time'], $a['name']]);

        return $files;
    }

    public function render()
    {
        $now = CarbonImmutable::now();
        $next = DailyBackups::scheduledAt($now);

        return view('livewire.backup-page', ['files' => self::files(), 'dir' => Storage::disk('local')->path(DatabaseBackup::DIR),
            'daily' => DailyBackup::orderByDesc('window_to')->orderByDesc('id')->limit(120)->get(),
            'dailyOn' => DailyBackups::enabled(), 'dailyDir' => BackupDestination::current(), 'dailyChosen' => BackupDestination::chosen() !== null,
            'dailyNext' => $now->lessThan($next) ? $next : DailyBackups::scheduledAt($now->addDay()),
            'dailyDatabase' => (string) \App\Models\Config::getConfigValueOf('dailyBackupDatabase') === '1']);
    }
}

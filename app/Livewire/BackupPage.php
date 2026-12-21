<?php

namespace App\Livewire;

use App\Models\DailyBackup;
use App\Services\Audit\AuditLog;
use App\Services\Backups\BackupDestination;
use App\Services\Backups\BackupPresence;
use App\Services\Backups\DailyBackups;
use App\Models\FullBackup;
use App\Models\FullExport;
use App\Services\Backups\FullExports;
use App\Models\FullRestore;
use App\Models\RestoreTest;
use App\Services\Backups\RestoreTests;
use App\Services\Backups\FullRestores;
use App\Models\YearArchive;
use App\Services\Backups\FullBackups;
use App\Services\Backups\ScheduledFullBackups;
use App\Services\Backups\YearArchives;
use App\Support\Roles;
use App\Support\SchedulerHeartbeat;
use Carbon\CarbonImmutable;
use Livewire\Component;

/**
 * R6c: «Backup» (administrators). Changes are actions of the page: before they were plain links (GET /backup,
 * GET /deleteBackup/{name}) without a CSRF check.
 * R6p (owner, 2026-12-03): «Αντίγραφα ασφαλείας»: the daily backups (App\Services\Backups\DailyBackups), a row per
 * run with its figures, «Αντίγραφο τώρα», download (GET /downloadDailyBackup/{id}) and delete.
 * R6q (owner, 2026-12-04): the full backups first (App\Services\Backups\FullBackups): asked for here, made by the
 * scheduler (the page refreshes itself while one waits or runs), checked, deleted; the database of one downloaded
 * (GET /downloadFullBackup/{id}). The database-only copies (R6c's «Νέο αντίγραφο») are gone: the full backup holds the
 * database with everything else.
 * R6r: the report of the tiers (a ✓ per period with a good scheduled backup), the space the backups take, the year
 * archives (download GET /downloadYearArchive/{id}, delete).
 * R6t (owner, 2026-12-04): «Ακύρωση» of a full backup or a check waiting or running; a warning when the scheduler has not
 * run for a few minutes (SchedulerHeartbeat), so a backup asked for never waits without a word.
 * R6v (owner, 2026-12-04): the test restores: the next monthly one, «Δοκιμαστική επαναφορά τώρα», their results, a row in
 * the report of the tiers.
 * P06 (owner, 2026-12-08): «Εξαγωγή σε φακέλους» on a backup's row: the scheduler writes it out as ordinary folders into
 * <backups folder>/exports (App\Services\Backups\FullExports); their rows under the full backups, cancelled or deleted.
 */
class BackupPage extends Component
{
    /** «Δοκιμαστική επαναφορά τώρα» with no backup it could load (P06, owner's question) */
    public const NOTHING_TO_TEST = 'Δεν υπάρχει ακόμη πλήρες αντίγραφο για δοκιμή: κάντε πρώτα ένα («Πλήρες αντίγραφο τώρα»).';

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

    /** R6q: «Πλήρες αντίγραφο τώρα»: asked for; the scheduler container makes it within a minute */
    /** R6s: the restore being confirmed (the card above the list), and what the administrator typed */
    public ?int $restoreId = null;

    public string $restorePassword = '';

    public string $restoreDate = '';

    /** R6s: «Επαναφορά» on a row: the confirmation card */
    public function askRestore(int $id): void
    {
        self::authorizeAdmin();
        $this->restoreId = FullBackup::where('status', FullBackup::OK)->findOrFail($id)->id;
        $this->restorePassword = $this->restoreDate = '';
        $this->resetErrorBag();
    }

    public function closeRestore(): void
    {
        $this->restoreId = null;
        $this->restorePassword = $this->restoreDate = '';
        $this->resetErrorBag();
    }

    /** R6s: confirmed with the password and the backup's date: asked for; the scheduler does it within a minute */
    public function requestRestore(): void
    {
        self::authorizeAdmin();
        $backup = FullBackup::findOrFail((int) $this->restoreId);
        $problem = app(FullRestores::class)->request($backup, auth()->user(), $this->restorePassword, $this->restoreDate);
        $this->restorePassword = '';
        if ($problem !== null) {
            $this->addError(str_contains($problem, 'κωδικ') ? 'restorePassword' : 'restoreDate', $problem);   // Z35 (P12): also «Πολλές λανθασμένες προσπάθειες κωδικού»

            return;
        }
        $this->closeRestore();
        $this->dispatch('toast', message: 'Η επαναφορά ξεκινά μέσα σε ένα λεπτό· η εφαρμογή θα κλείσει για όλους για λίγα λεπτά.', type: 'warning');
    }

    /** R6s: a restore that still waits can be cancelled */
    public function cancelRestore(int $id): void
    {
        self::authorizeAdmin();
        $ok = app(FullRestores::class)->cancel(FullRestore::findOrFail($id));
        $this->dispatch('toast', message: $ok ? 'Ακυρώθηκε η επαναφορά.' : 'Η επαναφορά έχει ήδη ξεκινήσει.', type: $ok ? 'success' : 'warning');
    }

    /** R6v: «Δοκιμαστική επαναφορά τώρα»: the scheduler does it within a minute; the application does not change */
    public function requestTest(): void
    {
        self::authorizeAdmin();
        if (RestoreTests::candidate() === null) {   // nothing to test: it would only fail (P06, owner's question)
            $this->dispatch('toast', message: self::NOTHING_TO_TEST, type: 'warning');

            return;
        }
        $ok = app(RestoreTests::class)->request(auth()->id()) !== null;
        $this->dispatch('toast', message: $ok ? 'Η δοκιμαστική επαναφορά ξεκινά μέσα σε ένα λεπτό· η εφαρμογή δεν αλλάζει.'
            : 'Μια δοκιμαστική επαναφορά περιμένει ή γίνεται ήδη.', type: $ok ? 'success' : 'warning');
    }

    /** R6v: a test waiting or running cancelled (a running one at its next step) */
    public function cancelTest(int $id): void
    {
        self::authorizeAdmin();
        $ok = app(RestoreTests::class)->cancel(RestoreTest::findOrFail($id));
        $this->dispatch('toast', message: $ok ? 'Ακυρώθηκε η δοκιμαστική επαναφορά.' : 'Δεν γίνεται τίποτα για να ακυρωθεί.', type: $ok ? 'success' : 'warning');
    }

    public function requestFull(): void
    {
        self::authorizeAdmin();
        if (app(FullBackups::class)->request(auth()->id()) === null) {
            $this->dispatch('toast', message: 'Ένα πλήρες αντίγραφο περιμένει ή γίνεται ήδη.', type: 'warning');

            return;
        }
        $this->dispatch('toast', message: 'Το πλήρες αντίγραφο ξεκινά μέσα σε ένα λεπτό. Η σελίδα δείχνει την πρόοδό του.', type: 'success');
    }

    /** R6q: «Έλεγχος»: every file of the backup read again, by the scheduler */
    public function verifyFull(int $id): void
    {
        self::authorizeAdmin();
        $ok = app(FullBackups::class)->requestVerify(FullBackup::findOrFail($id));
        $this->dispatch('toast', message: $ok ? 'Ο έλεγχος ξεκινά μέσα σε ένα λεπτό.' : 'Αυτό το αντίγραφο δεν μπορεί να ελεγχθεί τώρα.', type: $ok ? 'success' : 'warning');
    }

    /** R6t: «Ακύρωση»: waiting → cancelled now; running → stops at its next step (or now, with no scheduler at work) */
    public function cancelFull(int $id): void
    {
        self::authorizeAdmin();
        $message = app(FullBackups::class)->cancel(FullBackup::findOrFail($id), auth()->id());
        $this->dispatch('toast', message: $message ?? 'Δεν γίνεται τίποτα για να ακυρωθεί.', type: $message === null ? 'warning' : 'success');
    }

    /** R6q: the backup's folder deleted, then the store's files no other backup needs */
    public function deleteFull(int $id): void
    {
        self::authorizeAdmin();
        $backup = FullBackup::findOrFail($id);
        if ($this->unavailable('full', $backup->id)) {
            return;
        }
        $problem = app(FullBackups::class)->delete($backup);
        if ($problem === null) {   // Z33 (C36): who deleted which backup, in Ιστορικό ενεργειών
            AuditLog::record('deleted', 'backup', $backup->id, null, null, ['name' => $backup->name, 'kind' => 'full']);
        }
        $this->dispatch('toast', message: $problem ?? 'Διαγράφηκε το πλήρες αντίγραφο.', type: $problem === null ? 'success' : 'error');
    }

    /** P06: «Εξαγωγή σε φακέλους»: the scheduler writes the backup out as ordinary folders within a minute */
    public function requestExport(int $id): void
    {
        self::authorizeAdmin();
        $problem = app(FullExports::class)->request(FullBackup::findOrFail($id), auth()->user());
        $this->dispatch('toast', message: $problem ?? 'Η εξαγωγή σε φακέλους ξεκινά μέσα σε ένα λεπτό. Η σελίδα δείχνει την πρόοδό της.',
            type: $problem === null ? 'success' : 'warning');
    }

    /** P06: an export waiting (cancelled now) or being written (stops before its next file) */
    public function cancelExport(int $id): void
    {
        self::authorizeAdmin();
        $message = app(FullExports::class)->cancel(FullExport::findOrFail($id)->id, auth()->user());
        $this->dispatch('toast', message: $message ?? 'Δεν γίνεται τίποτα για να ακυρωθεί.', type: $message === null ? 'warning' : 'success');
    }

    /** P06: an export that ended: its folder and its row (the full backup stays) */
    public function deleteExport(int $id): void
    {
        self::authorizeAdmin();
        $export = FullExport::findOrFail($id);
        $problem = app(FullExports::class)->delete($export->id);
        if ($problem === null) {
            AuditLog::record('deleted', 'backup', $export->id, null, null, ['name' => $export->backup_name, 'kind' => 'export']);   // Z33 (C36)
        }
        $this->dispatch('toast', message: $problem ?? 'Διαγράφηκε η εξαγωγή.', type: $problem === null ? 'success' : 'error');
    }

    /** R6r: a year archive's zip deleted (the year counts as made: it is not made again) */
    public function deleteYear(int $id): void
    {
        self::authorizeAdmin();
        $archive = YearArchive::findOrFail($id);
        if ($this->unavailable('years', $archive->id)) {
            return;
        }
        $problem = app(YearArchives::class)->delete($archive);
        if ($problem === null) {
            AuditLog::record('deleted', 'backup', $archive->id, null, null, ['name' => $archive->file, 'kind' => 'year']);   // Z33 (C36)
        }
        $this->dispatch('toast', message: $problem ?? 'Διαγράφηκε το αρχείο του έτους.', type: $problem === null ? 'success' : 'error');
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
        if ($this->unavailable('daily', $run->id)) {
            return;
        }
        // review of R6p: the row forgets the file only when it is really gone (a read-only disk keeps it listed)
        if (! $run->deleteArchive()) {
            $this->dispatch('toast', message: 'Το αρχείο δεν διαγράφηκε: ο φάκελος '.$run->directory.' δεν επιτρέπει διαγραφή.', type: 'error');
            return;
        }
        AuditLog::record('deleted', 'backup', $run->id, null, null, ['name' => $run->archive, 'kind' => 'daily']);   // Z33 (C36)
        $run->update(['archive' => null]);
        $this->dispatch('toast', message: 'Διαγράφηκε το αρχείο του αντιγράφου.', type: 'success');
    }

    /**
     * Z57: a backup on a disk that is not available is not deleted: its row would go while its files are still on that
     * disk. One not found on a disk that is there is deleted as any other (its row, and the store's unused files).
     */
    private function unavailable(string $kind, int $id): bool
    {
        if (BackupPresence::stateOf($kind, $id) !== BackupPresence::UNREACHABLE) {
            return false;
        }
        $this->dispatch('toast', message: 'Ο δίσκος ή ο φάκελος του αντιγράφου δεν είναι διαθέσιμος· συνδέστε τον και δοκιμάστε ξανά.', type: 'warning');

        return true;
    }

    public function render()
    {
        $now = CarbonImmutable::now();
        $next = DailyBackups::scheduledAt($now);
        // Z57: the backups whose files are not on the disk (or whose disk is not available): marked, no ✓, no space
        $absent = BackupPresence::check();

        $full = FullBackup::with('canceller')->orderByDesc('id')->limit(120)->get();
        $restores = FullRestore::with('requester')->orderByDesc('id')->limit(20)->get();
        $tests = RestoreTest::with('requester')->orderByDesc('id')->limit(12)->get();
        // the last 20, and every finished one older than that: its folder stays until its «Διαγραφή» (Codex review of P06)
        $recent = FullExport::orderByDesc('id')->limit(20)->pluck('id')->all();
        $exports = FullExport::with('requester')->where(fn ($q) => $q->whereIn('id', $recent)->orWhere('status', FullExport::OK))
            ->orderByDesc('id')->get();
        $exportBusy = $exports->contains(fn (FullExport $e) => $e->busy());
        // Z51 (Codex review): a scheduled one that only waits for the working hours to end does not grey out «… τώρα»
        $blocks = fn ($job) => $job->busy() && ! $job->heldForHours();

        return view('livewire.backup-page', ['full' => $full, 'fullRoot' => BackupDestination::fullRoot(),
            'fullBusy' => $full->contains(fn (FullBackup $b) => $b->busy()) || $restores->contains(fn (FullRestore $r) => $r->busy())
                || $tests->contains(fn (RestoreTest $t) => $t->busy()) || $exportBusy,
            // P06: the exports to folders, and whether one waits or runs (no second «Εξαγωγή σε φακέλους» meanwhile)
            'fullBlocked' => $full->contains($blocks) || $restores->contains(fn (FullRestore $r) => $r->busy())
                || $tests->contains($blocks) || $exportBusy,
            'exports' => $exports, 'exportBusy' => $exportBusy,
            'tests' => $tests, 'testable' => RestoreTests::candidate() !== null, 'testBusy' => $tests->contains(fn (RestoreTest $t) => $t->busy()),
            'testBlocked' => $tests->contains($blocks), 'testOn' => RestoreTests::enabled(),
            'testNext' => RestoreTests::nextLabel($now), 'testTime' => RestoreTests::time(),
            'testReport' => RestoreTests::enabled() || $tests->isNotEmpty() ? RestoreTests::report($now) : [],
            'restores' => $restores, 'restoring' => $this->restoreId ? $full->firstWhere('id', $this->restoreId) : null,
            'restoreBusy' => $restores->contains(fn (FullRestore $r) => $r->busy()),
            'schedulerAlive' => SchedulerHeartbeat::alive(), 'schedulerLast' => SchedulerHeartbeat::last(),
            'schedulerPaused' => SchedulerHeartbeat::paused(),   // Z25
            'scheduledOn' => ScheduledFullBackups::enabled(), 'scheduledTime' => ScheduledFullBackups::time(),
            'tiers' => ScheduledFullBackups::tiersOf(ScheduledFullBackups::kept()->reject(fn (FullBackup $b) => isset($absent['full'][$b->id]))),
            'report' => ScheduledFullBackups::enabled() || ScheduledFullBackups::kept()->isNotEmpty() ? ScheduledFullBackups::report($now, array_keys($absent['full'])) : [],
            'space' => ScheduledFullBackups::space($absent), 'absent' => $absent,
            'disks' => \App\Services\Disks\HostDisks::overview($now),   // P21: the drives' free space from the server
            'yearsOn' => YearArchives::enabled(), 'years' => YearArchive::orderByDesc('year')->orderByDesc('id')->get(),
            'daily' => DailyBackup::orderByDesc('window_to')->orderByDesc('id')->limit(120)->get(),
            'dailyOn' => DailyBackups::enabled(), 'dailyDir' => BackupDestination::current(), 'dailyChosen' => BackupDestination::chosen() !== null,
            'dailyNext' => $now->lessThan($next) ? $next : DailyBackups::scheduledAt($now->addDay()),
            // R6u: encryption on or off, the key's fingerprint (or what is wrong with it), and which keys .env has
            'encryptOn' => (string) \App\Models\Config::getConfigValueOf('fullBackupEncrypt') === '1',
            'keyNow' => \App\Services\Backups\BackupKey::current(), 'keyProblem' => \App\Services\Backups\BackupKey::problem(),
            'keyKnown' => fn (?string $fingerprint) => $fingerprint === null || \App\Services\Backups\BackupKey::find($fingerprint) !== null,
            // AR01c: the years detached to ΑΡΙΑΔΝΗ (the note, the «χωρίς 2019» badges)
            'detached' => \App\Services\Archive\DetachedYears::summary(), 'detachedLines' => \App\Services\Archive\DetachedYears::backupLines()]);
    }
}

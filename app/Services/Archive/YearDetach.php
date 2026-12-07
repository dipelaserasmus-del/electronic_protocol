<?php

namespace App\Services\Archive;

use App\Models\Attachment;
use App\Models\DetachedYear;
use App\Models\FullBackup;
use App\Models\FullRestore;
use App\Models\User;
use App\Models\YearPackage;
use App\Services\Audit\AuditLog;
use App\Services\Backups\Cancelled;
use App\Services\Backups\FullBackups;
use App\Services\ProtocolNumbering;
use App\Support\Ariadne;
use App\Support\Roles;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

/**
 * AR01b (owner, 2026-12-07): detaching a closed year to the archive ΑΡΙΑΔΝΗ, in two steps, on «Παλαιά έτη (ΑΡΙΑΔΝΗ)»
 * (docs/ARCHIVE.md, «Detaching a year»).
 *
 * 1. «Κλείδωμα & απόκρυψη» (requestLock()): with the year's package checked and a checked full backup of the last
 *    24 hours, the year is frozen at once (nothing of it is registered or changed); the scheduler (work()) reads the
 *    package again in full and compares every row of the year with it (DetachedYears::digest()); then the year is
 *    hidden from the application. «Επαναφορά» (unlock()) brings it back with one click, until step 2 starts.
 * 2. «Οριστική αφαίρεση» (requestRemove()), at least a day later, with the password and the year typed: the scheduler
 *    checks the package and the year again (nothing is deleted when anything differs), then passes the point of no
 *    return (removal_started_at) and deletes the year's files (each only when its content is the package's), then its
 *    rows (YearRemover); the full backups let go of its files.
 *
 * Every transition is a conditional UPDATE (… WHERE state = …): a click and the scheduler never both win. Long work only
 * in the scheduler (`archive:detach`, every minute, holding the full backups' lock); the page only writes rows.
 */
final class YearDetach
{
    /** The full backup the lock needs: checked, and finished within these hours (owner, 2026-12-07: 24) */
    public const BACKUP_HOURS = 24;

    /** Step 2 waits this long after the lock */
    public const WAIT_HOURS = 24;

    /** One scheduler run works this long at most, then stops cleanly (the backups' lock holds 12 h); the next resumes */
    public const BUDGET_SECONDS = 11 * 3600;

    /** A lock or removal check cut off this many times (the server stopped) is given up */
    public const MAX_TRIES = 3;

    /** Wrong passwords per administrator and minute */
    private const PASSWORD_TRIES = 5;

    /** Tests: a shorter work budget */
    public static int $budget = self::BUDGET_SECONDS;

    private float $started = 0;

    private bool $outOfTime = false;

    private float $lastLook = 0;

    public function __construct(private FullBackups $backups, private YearRemover $remover) {}

    // ---------------------------------------------------------------- step 1: the lock

    /**
     * What the lock needs, as the page lists it (✓ / ✗ with how to fix it).
     *
     * @param  bool  $job  the scheduler's second look: the year's own state and «nothing busy» are not asked again
     * @return list<array{key: string, label: string, problem: ?string, link: ?string}>
     */
    public function lockProblems(int $year, bool $job = false): array
    {
        DetachedYears::forget();
        $newest = DetachedYears::newestDetachable();
        $gates = [];
        $gates[] = self::gate('age', "Παλαιό έτος (νεότερο που αποσπάται: $newest)",
            $year <= $newest ? null : "Το τρέχον έτος και τα τρία πριν από αυτό δεν αποσπώνται (νεότερο: $newest).");
        $has = DB::table('protocols')->where('etos', $year)->exists() || DB::table('trashed_protocols')->where('etos', $year)->exists();
        $gates[] = self::gate('rows', 'Το έτος έχει πρωτόκολλα στην εφαρμογή', $has ? null : "Το $year δεν έχει πρωτόκολλα.");
        if (! $job) {
            $gates[] = self::gate('state', 'Κανένα άλλο έτος δεν αποσπάται τώρα', $this->stateProblem($year));
        }
        $gates[] = self::gate('package', 'Το πακέτο του έτους στο αρχείο, ελεγμένο, ίδιο με την εφαρμογή',
            $this->packageProblem($year, $job)[0], '#old-years-table');
        $gates[] = self::gate('backup', 'Πλήρες αντίγραφο ασφαλείας των τελευταίων '.self::BACKUP_HOURS.' ωρών, ελεγμένο, με το έτος',
            $this->backupProblem($year)[0], url('/backups'));
        if (! $job) {
            $gates[] = self::gate('idle', 'Δεν γίνεται τώρα αντίγραφο, επαναφορά ή πακέτο', self::busyProblem(), url('/backups'));
        }

        return $gates;
    }

    /**
     * «Κλείδωμα & απόκρυψη»: the year frozen at once; the scheduler checks it in full and hides it.
     *
     * @return string|null why not
     */
    public function requestLock(int $year, User $user, string $password, string $typedYear, bool $ariadneShows, bool $secondCopy): ?string
    {
        if (($why = self::identity($user, $password)) !== null) {
            return $why;
        }
        if (trim($typedYear) !== (string) $year) {
            return "Πληκτρολογήστε το έτος ακριβώς: $year.";
        }
        if (! $ariadneShows) {
            return "Επιβεβαιώστε ότι η ΑΡΙΑΔΝΗ δείχνει το έτος $year.";
        }
        if (! $secondCopy) {
            return 'Επιβεβαιώστε ότι το αρχείο έχει δεύτερο αντίγραφο (ευθύνη των διαχειριστών).';
        }
        foreach ($this->lockProblems($year) as $gate) {
            if ($gate['problem'] !== null) {
                return $gate['problem'];
            }
        }
        [, $package] = $this->packageProblem($year);
        [, $backup] = $this->backupProblem($year);
        $manifest = json_decode((string) file_get_contents($package->path().'/manifest.json'), true);
        $now = CarbonImmutable::now();

        // under the numbering lock: no protocol of the year is registered or restored from the trash in between
        $problem = app(ProtocolNumbering::class)->locked(function () use ($year, $user, $package, $backup, $manifest, $now) {
            $row = DetachedYear::where('year', $year)->lockForUpdate()->first();
            if ($row !== null && $row->state !== DetachedYear::OPEN) {
                return "Το $year είναι ήδη κλειδωμένο ή αποσπασμένο.";
            }
            if (DetachedYear::whereIn('state', DetachedYear::ACTIVE)->lockForUpdate()->exists()) {
                return 'Γίνεται ήδη η απόσπαση ενός έτους: ένα κάθε φορά.';
            }
            DetachedYear::updateOrCreate(['year' => $year], [
                'state' => DetachedYear::LOCK_REQUESTED,
                'package_id' => $package->id,
                'package_directory' => rtrim((string) $package->directory, '/'),
                'package_manifest_sha256' => $package->manifest_sha256,
                'package_counts' => $manifest['counts'] ?? [],
                'digest' => $package->digest,
                'backup_id' => $backup->id,
                'backup_name' => $backup->name,
                'confirmations' => ['ariadne_shows_year' => true, 'second_copy' => true, 'user_id' => $user->id, 'at' => $now->toIso8601String()],
                'requested_by' => $user->id, 'requested_at' => $now,
                'locked_by' => null, 'locked_at' => null, 'remove_after' => null,
                'remove_requested_by' => null, 'remove_requested_at' => null, 'removal_started_at' => null,
                'progress' => 'Σε αναμονή του ελέγχου', 'error' => null, 'blocked' => false, 'attempts' => 0,
                'cancel_requested_at' => null, 'alert_seen_at' => null,
            ]);

            return null;
        });
        if ($problem !== null) {
            return $problem;
        }
        DetachedYears::changed();
        AuditLog::record('year_lock_requested', 'year', $year, null, null,
            ['package' => $package->id, 'backup' => $backup->name, 'confirmations' => ['ariadne_shows_year' => true, 'second_copy' => true]]);
        DetachedYears::notify($year, 'lock_requested', [
            'Ο/η '.$user->name.' ζήτησε το κλείδωμα του '.$year.'. Από τώρα δεν καταχωρίζεται και δεν αλλάζει τίποτα σε αυτό το έτος.',
            'Η εφαρμογή ελέγχει στο παρασκήνιο το πακέτο του αρχείου, αρχείο προς αρχείο, και κάθε εγγραφή του έτους· μετά το έτος κρύβεται από την εφαρμογή.',
            'Αντίγραφο ασφαλείας που καλύπτει το έτος: '.$backup->name.'.',
        ]);

        return null;
    }

    /**
     * «Επαναφορά» (and «Ακύρωση» while it is checked): the year back in the application, as it was, until the removal
     * has started deleting. One click, no password (owner).
     *
     * @return string|null why not
     */
    public function unlock(int $year, ?User $user): ?string
    {
        DetachedYears::forget();
        if (in_array(DetachedYears::state($year), [DetachedYear::REMOVING, DetachedYear::REMOVED], true)) {
            return 'Η αφαίρεση έχει ήδη ξεκινήσει: δεν αναιρείται.';
        }
        // review of AR01b: a signed record says the removal started (or is done), e.g. a year kept locked because its
        // package was not in the archive at the merge: never reopened
        foreach (DetachedLedger::merged() as $y => $entry) {
            if ($y === $year && ($entry['trusted'] ?? false) && DetachedYears::provesRemoval($entry)) {
                return "Η αφαίρεση του $year έχει ήδη ξεκινήσει σύμφωνα με το υπογεγραμμένο αρχείο των αποσπασμένων ετών: δεν αναιρείται. "
                    .'Συνδέστε τον φάκελο του αρχείου (ARCHIVE_DIR)· η αφαίρεση συνεχίζεται μόλις το πακέτο βρεθεί.';
            }
        }
        $now = CarbonImmutable::now();
        $n = DetachedYear::where('year', $year)
            ->whereIn('state', [DetachedYear::LOCK_REQUESTED, DetachedYear::LOCKING, DetachedYear::LOCKED, DetachedYear::REMOVE_REQUESTED, DetachedYear::REMOVE_CHECKING])
            ->update(['state' => DetachedYear::OPEN, 'unlocked_by' => $user?->id, 'unlocked_at' => $now, 'progress' => null,
                'error' => null, 'blocked' => false, 'attempts' => 0, 'alert_seen_at' => null, 'updated_at' => $now]);
        if ($n === 0) {
            DetachedYears::forget();

            return in_array(DetachedYears::state($year), [DetachedYear::REMOVING, DetachedYear::REMOVED], true)
                ? 'Η αφαίρεση έχει ήδη ξεκινήσει: δεν αναιρείται.'
                : "Το $year δεν είναι κλειδωμένο.";
        }
        DB::table('detached_year_files')->where('year', $year)->delete();
        DetachedYears::changed();
        AuditLog::record('year_unlocked', 'year', $year, null, null, [], $user);
        DetachedYears::notify($year, 'unlocked', [
            ($user ? 'Ο/η '.$user->name : 'Η εφαρμογή').' έφερε το '.$year.' πίσω στην εφαρμογή: φαίνεται και αλλάζει όπως πριν.',
            'Για να αποσπαστεί ξανά: νέο πακέτο (αν άλλαξε κάτι), νέο κλείδωμα.',
        ]);

        return null;
    }

    /** «Ακύρωση» while the lock is waiting or checked: the same as «Επαναφορά» */
    public function cancel(int $year, ?User $user): ?string
    {
        return $this->unlock($year, $user);
    }

    // ---------------------------------------------------------------- step 2: the removal

    /**
     * «Οριστική αφαίρεση…»: asked for; the scheduler checks everything again before it deletes anything.
     *
     * @return string|null why not
     */
    public function requestRemove(int $year, User $user, string $password, string $typedYear, bool $understood): ?string
    {
        if (($why = self::identity($user, $password)) !== null) {
            return $why;
        }
        if (trim($typedYear) !== (string) $year) {
            return "Πληκτρολογήστε το έτος ακριβώς: $year.";
        }
        if (! $understood) {
            return 'Επιβεβαιώστε ότι κατανοείτε ότι η αφαίρεση είναι οριστική.';
        }
        DetachedYears::forget();
        $row = DetachedYear::where('year', $year)->first();
        if ($row === null || $row->state !== DetachedYear::LOCKED) {
            return "Το $year δεν είναι κλειδωμένο: πρώτα «Κλείδωμα & απόκρυψη».";
        }
        if ($row->error) {
            return "Το κλείδωμα του $year έχει σφάλμα: ".$row->error;
        }
        if ($row->remove_after === null || CarbonImmutable::now()->lessThan($row->remove_after)) {
            return 'Η οριστική αφαίρεση γίνεται από '.($row->remove_after?->format('d/m/Y H:i') ?? '—').' (μία ημέρα μετά το κλείδωμα).';
        }
        if ($year > ($newest = DetachedYears::newestDetachable())) {
            return "Το τρέχον έτος και τα τρία πριν από αυτό δεν αποσπώνται (νεότερο: $newest).";
        }
        if (! DetachedYears::packageMatches($year, $row->package_manifest_sha256)) {
            return 'Ο φάκελος του αρχείου ('.YearPackages::root().") δεν έχει το πακέτο του $year όπως κλειδώθηκε (λείπει ή άλλαξε το manifest.json): συνδέστε τον φάκελο του αρχείου.";
        }
        if (($busy = self::busyProblem()) !== null) {
            return $busy;
        }
        $now = CarbonImmutable::now();
        if (! $this->move($row, DetachedYear::LOCKED, ['state' => DetachedYear::REMOVE_REQUESTED, 'remove_requested_by' => $user->id,
            'remove_requested_at' => $now, 'progress' => 'Σε αναμονή του ελέγχου', 'attempts' => 0])) {
            return "Η κατάσταση του $year άλλαξε μόλις τώρα: ξαναδοκιμάστε.";
        }
        AuditLog::record('year_remove_requested', 'year', $year, null, null, ['package_counts' => $row->package_counts]);
        DetachedYears::notify($year, 'remove_requested', [
            'Ο/η '.$user->name.' ζήτησε την οριστική αφαίρεση του '.$year.' από την εφαρμογή.',
            'Πρώτα ελέγχονται ξανά το πακέτο του αρχείου και κάθε εγγραφή του έτους· αν κάτι διαφέρει, δεν διαγράφεται τίποτα. '
                .'Μέχρι να ξεκινήσει η διαγραφή, «Επαναφορά» φέρνει το έτος πίσω.',
        ]);

        return null;
    }

    /**
     * «Συνέχεια…»: a removal that stopped (a file that differs from the package, a canary) goes on, after an
     * administrator fixed the cause.
     *
     * @return string|null why not
     */
    public function resume(int $year, User $user, string $password): ?string
    {
        if (($why = self::identity($user, $password)) !== null) {
            return $why;
        }
        $now = CarbonImmutable::now();
        $n = DetachedYear::where('year', $year)->where('state', DetachedYear::REMOVING)->where('blocked', true)
            ->update(['blocked' => false, 'error' => null, 'alert_seen_at' => null, 'progress' => 'Συνεχίζει', 'updated_at' => $now]);
        if ($n === 0) {
            return "Η αφαίρεση του $year δεν έχει σταματήσει.";
        }
        DetachedYears::changed();
        AuditLog::record('year_removal_resumed', 'year', $year);
        DetachedYears::notify($year, 'removal_resumed', ['Ο/η '.$user->name.' ζήτησε να συνεχιστεί η αφαίρεση του '.$year.'.']);

        return null;
    }

    // ---------------------------------------------------------------- the scheduler

    /**
     * The scheduler's call (`archive:detach`, every minute): the lock checks and removals asked for, a removal that
     * stopped half-way resumed.
     *
     * @return list<int>|null the years worked on; null when the full backups' lock is taken (tried again next minute)
     */
    public function work(): ?array
    {
        DetachedYears::forget();
        try {
            $pending = DetachedYear::whereIn('state', [DetachedYear::LOCK_REQUESTED, DetachedYear::LOCKING, DetachedYear::REMOVE_REQUESTED, DetachedYear::REMOVE_CHECKING])->exists()
                || DetachedYear::where('state', DetachedYear::REMOVING)->where('blocked', false)->exists();
        } catch (QueryException) {
            return [];
        }
        if (! $pending) {
            return [];
        }

        return $this->backups->exclusively(function () {
            $this->started = microtime(true);
            $this->outOfTime = false;
            $this->recoverCutOff();
            $done = [];
            // a removal past its point of no return first: nothing else waits half-done
            foreach (DetachedYear::where('state', DetachedYear::REMOVING)->whereNotNull('removal_started_at')->where('blocked', false)->orderBy('id')->get() as $row) {
                if ($this->outOfTime) {
                    break;
                }
                $done[] = $row->year;
                $this->delete($row->fresh());
            }
            foreach (DetachedYear::where('state', DetachedYear::LOCK_REQUESTED)->orderBy('id')->get() as $row) {
                if ($this->outOfTime) {
                    break;
                }
                $done[] = $row->year;
                $this->lock($row);
            }
            foreach (DetachedYear::where('state', DetachedYear::REMOVE_REQUESTED)->orderBy('id')->get() as $row) {
                if ($this->outOfTime) {
                    break;
                }
                $done[] = $row->year;
                $this->removalCheck($row);
            }

            return array_values(array_unique($done));
        });
    }

    /**
     * Holding the lock nothing else runs: a check still «locking», or a removal check («removing» before its point of
     * no return), was cut off (the server stopped). Asked again, at most MAX_TRIES times, then given up with an error.
     */
    private function recoverCutOff(): void
    {
        foreach (DetachedYear::where('state', DetachedYear::LOCKING)->get() as $row) {
            $tries = $row->attempts + 1;
            if ($tries >= self::MAX_TRIES) {
                $this->lockFailed($row, 'Ο έλεγχος του κλειδώματος διακόπηκε '.self::MAX_TRIES.' φορές (π.χ. κλείσιμο του διακομιστή): ζητήστε το ξανά.');
            } else {
                $this->move($row, DetachedYear::LOCKING, ['state' => DetachedYear::LOCK_REQUESTED, 'attempts' => $tries, 'progress' => 'Διακόπηκε· ξαναρχίζει']);
            }
        }
        foreach (DetachedYear::where('state', DetachedYear::REMOVE_CHECKING)->get() as $row) {
            $tries = $row->attempts + 1;
            DB::table('detached_year_files')->where('year', $row->year)->delete();
            if ($tries >= self::MAX_TRIES) {
                $this->removalCheckFailed($row, 'Ο έλεγχος πριν από την αφαίρεση διακόπηκε '.self::MAX_TRIES.' φορές (π.χ. κλείσιμο του διακομιστή).');
            } else {
                $this->moveRemoving($row, ['state' => DetachedYear::REMOVE_REQUESTED, 'attempts' => $tries, 'progress' => 'Διακόπηκε· ξαναρχίζει']);
            }
        }
    }

    /** The lock's check: the gates again, the package read in full, every row of the year against it; then hidden */
    private function lock(DetachedYear $row): void
    {
        if (! $this->move($row, DetachedYear::LOCK_REQUESTED, ['state' => DetachedYear::LOCKING, 'progress' => 'Έλεγχος του πακέτου'])) {
            return;
        }
        $year = $row->year;
        try {
            foreach ($this->lockProblems($year, job: true) as $gate) {
                if ($gate['problem'] !== null) {
                    throw new RuntimeException($gate['problem']);
                }
            }
            [, $package] = $this->packageProblem($year, true);
            if ($package->id !== $row->package_id || $package->manifest_sha256 !== $row->package_manifest_sha256) {
                throw new RuntimeException('Το πακέτο του έτους άλλαξε μετά την αίτηση: ζητήστε ξανά το κλείδωμα.');
            }
            if (DetachedYears::digest($year) !== $row->digest) {   // the quick look first
                throw new RuntimeException(self::DIFFERS);
            }
            $this->checkPackage($row, (string) $package->path(), DetachedYear::LOCKING, 'Έλεγχος του πακέτου');
            if (! DetachedYears::packageMatches($year, $row->package_manifest_sha256)) {
                throw new RuntimeException('Το manifest.json του πακέτου άλλαξε όσο ελεγχόταν.');
            }
            if (($why = YearPackageWriter::countsProblem((array) $row->package_counts, $year)) !== null) {
                throw new RuntimeException($why);
            }
            $this->stopUnless($row, DetachedYear::LOCKING, force: true);
            if (DetachedYears::digest($year) !== $row->digest) {   // and once more after the long check
                throw new RuntimeException(self::DIFFERS);
            }
            $now = CarbonImmutable::now();
            if (! $this->move($row, DetachedYear::LOCKING, ['state' => DetachedYear::LOCKED, 'locked_by' => $row->requested_by, 'locked_at' => $now,
                'remove_after' => $now->addHours(self::WAIT_HOURS), 'progress' => null, 'error' => null, 'attempts' => 0])) {
                return;   // «Επαναφορά» meanwhile
            }
            $by = User::find($row->requested_by);
            AuditLog::asSystem(fn () => AuditLog::record('year_locked', 'year', $year, null, null,
                ['by' => $by?->username, 'package' => $row->package_id, 'remove_after' => $now->addHours(self::WAIT_HOURS)->toIso8601String()]));
            DetachedYears::notify($year, 'locked', [
                "Το $year ελέγχθηκε: το πακέτο του αρχείου διαβάστηκε ξανά αρχείο προς αρχείο και κάθε εγγραφή του έτους είναι ίδια με το πακέτο.",
                "Το $year δεν φαίνεται πια στην εφαρμογή· φαίνεται στην ΑΡΙΑΔΝΗ. Τα αρχεία και οι εγγραφές του μένουν ακόμη στην εφαρμογή και στα αντίγραφα ασφαλείας.",
                '«Επαναφορά» το φέρνει πίσω. Η οριστική αφαίρεση γίνεται από '.$now->addHours(self::WAIT_HOURS)->format('d/m/Y H:i').'.',
            ]);
        } catch (Cancelled) {
            if ($this->outOfTime) {
                $this->move($row, DetachedYear::LOCKING, ['state' => DetachedYear::LOCK_REQUESTED, 'progress' => 'Συνεχίζεται στην επόμενη εκτέλεση']);
            }
            // else «Επαναφορά» / «Ακύρωση» meanwhile: the row is already open
        } catch (\Throwable $e) {
            $this->lockFailed($row, $e->getMessage());
        }
    }

    private function lockFailed(DetachedYear $row, string $why): void
    {
        if (! $this->move($row, DetachedYear::LOCKING, ['state' => DetachedYear::OPEN, 'error' => mb_substr($why, 0, 4000), 'progress' => null])) {
            return;
        }
        Log::warning('Year lock failed', ['year' => $row->year, 'error' => $why]);
        $by = User::find($row->requested_by);
        AuditLog::asSystem(fn () => AuditLog::record('year_lock_failed', 'year', $row->year, null, null, ['by' => $by?->username, 'error' => mb_substr($why, 0, 500)]));
        DetachedYears::notify($row->year, 'lock_failed', [
            'Το κλείδωμα του '.$row->year.' δεν έγινε· το έτος μένει στην εφαρμογή όπως ήταν.', 'Αιτία: '.$why,
        ]);
    }

    /** Phase A of the removal: everything proven again, nothing changed; then the point of no return */
    private function removalCheck(DetachedYear $row): void
    {
        if (! $this->move($row, DetachedYear::REMOVE_REQUESTED, ['state' => DetachedYear::REMOVE_CHECKING, 'removal_started_at' => null,
            'progress' => 'Αφαίρεση: έλεγχος του πακέτου', 'error' => null, 'blocked' => false])) {
            return;
        }
        $year = $row->year;
        try {
            if ($year > ($newest = DetachedYears::newestDetachable())) {
                throw new RuntimeException("Το τρέχον έτος και τα τρία πριν από αυτό δεν αποσπώνται (νεότερο: $newest).");
            }
            if (! DetachedYears::packageMatches($year, $row->package_manifest_sha256)) {
                throw new RuntimeException('Ο φάκελος του αρχείου ('.YearPackages::root().") δεν έχει το πακέτο του $year όπως κλειδώθηκε.");
            }
            $dir = YearPackages::root().'/'.$year;
            $this->checkPackage($row, $dir, DetachedYear::REMOVE_CHECKING, 'Αφαίρεση: έλεγχος του πακέτου');
            if (! DetachedYears::packageMatches($year, $row->package_manifest_sha256)) {
                throw new RuntimeException('Το manifest.json του πακέτου άλλαξε όσο ελεγχόταν.');
            }
            $this->look($row, 'Αφαίρεση: έλεγχος των εγγραφών');
            if (DetachedYears::digest($year) !== $row->digest) {
                throw new RuntimeException(DetachedYears::DIGEST_DIFFERS);
            }
            if (($why = YearPackageWriter::countsProblem((array) $row->package_counts, $year)) !== null) {
                throw new RuntimeException($why);
            }
            $this->look($row, 'Αφαίρεση: τα αρχεία του έτους σε σύγκριση με το πακέτο');
            $this->plan($year, $this->manifest($year));
            $this->stopUnless($row, DetachedYear::REMOVE_CHECKING, force: true);
        } catch (Cancelled) {
            DB::table('detached_year_files')->where('year', $year)->delete();
            if ($this->outOfTime) {
                $this->moveRemoving($row, ['state' => DetachedYear::REMOVE_REQUESTED, 'progress' => 'Συνεχίζεται στην επόμενη εκτέλεση']);
            }

            return;
        } catch (\Throwable $e) {
            DB::table('detached_year_files')->where('year', $year)->delete();
            $this->removalCheckFailed($row, $e->getMessage());

            return;
        }

        // Phase B: the point of no return
        $now = CarbonImmutable::now();
        if (DetachedYear::whereKey($row->id)->where('state', DetachedYear::REMOVE_CHECKING)
            ->update(['state' => DetachedYear::REMOVING, 'removal_started_at' => $now, 'progress' => 'Αφαιρείται: αρχεία', 'attempts' => 0,
                'removed_counts' => null, 'updated_at' => $now]) === 0) {
            DB::table('detached_year_files')->where('year', $year)->delete();

            return;   // «Επαναφορά» in the last moment
        }
        DetachedYears::changed();
        $by = User::find($row->remove_requested_by);
        AuditLog::asSystem(fn () => AuditLog::record('year_removal_started', 'year', $year, null, null,
            ['by' => $by?->username, 'files' => DB::table('detached_year_files')->where('year', $year)->count()]));
        DetachedYears::notify($year, 'removal_started', [
            "Ο έλεγχος πέρασε: το πακέτο του αρχείου και κάθε εγγραφή του $year είναι ίδια.",
            'Τα αρχεία και οι εγγραφές του έτους διαγράφονται τώρα από την εφαρμογή. Αυτό δεν αναιρείται· το έτος μένει στην ΑΡΙΑΔΝΗ.',
        ]);
        $this->delete($row->fresh());
    }

    private function removalCheckFailed(DetachedYear $row, string $why): void
    {
        if (! $this->moveRemoving($row, ['state' => DetachedYear::LOCKED, 'error' => mb_substr($why, 0, 4000), 'progress' => null])) {
            return;
        }
        Log::warning('Year removal check failed', ['year' => $row->year, 'error' => $why]);
        $by = User::find($row->remove_requested_by);
        AuditLog::asSystem(fn () => AuditLog::record('year_remove_failed', 'year', $row->year, null, null, ['by' => $by?->username, 'error' => mb_substr($why, 0, 500)]));
        DetachedYears::notify($row->year, 'remove_failed', [
            'Δεν διαγράφηκε τίποτα: το '.$row->year.' μένει κλειδωμένο, κρυμμένο από την εφαρμογή, με τα αρχεία και τις εγγραφές του.',
            'Αιτία: '.$why,
            '«Επαναφορά» φέρνει το έτος πίσω· για να αποσπαστεί: νέο πακέτο (αν άλλαξε κάτι), νέο κλείδωμα.',
        ]);
    }

    /** Phases C–E, past the point of no return: the files, the rows, the end. Resumable. */
    private function delete(DetachedYear $row): void
    {
        $year = $row->year;
        try {
            $left = DB::table('protocols')->where('etos', $year)->exists() || DB::table('trashed_protocols')->where('etos', $year)->exists();
            if ($left && ! DB::table('detached_year_files')->where('year', $year)->exists()) {
                // the plan was lost (a restore or a load while stopped): made again from the rows left and the package
                $this->plan($year, $this->manifest($year));
            }
            $dirs = DB::table('detached_year_files')->where('year', $year)->pluck('path')->map(fn ($p) => dirname((string) $p))->unique()->values()->all();
            $total = DB::table('detached_year_files')->where('year', $year)->count();
            // each file's outcome is recorded with it (detached_year_files.bytes / kept): the totals survive a stop
            $this->remover->purgeFiles($year, function (int $i, int $n, array $so) use ($row, $total) {
                $done = DB::table('detached_year_files')->where('year', $row->year)->where('done', true)->count();
                $this->progress($row, "Αφαιρείται: αρχεία $done/$total, μετά οι εγγραφές");
                $this->budget();
            });
            DetachedYear::whereKey($row->id)->update(['progress' => 'Αφαιρείται: οι εγγραφές']);

            // Phase D: the rows; each chunk's counts recorded on the row inside the chunk's own transaction
            $plan = $this->remover->plan($year);
            $this->remover->purgeRows($year, null, function (array $chunk) use ($row) {
                $c = json_decode((string) DB::table('detached_years')->where('id', $row->id)->lockForUpdate()->value('removed_counts'), true) ?: [];
                foreach ($chunk as $k => $n) {
                    $c[$k] = (int) ($c[$k] ?? 0) + $n;
                }
                DB::table('detached_years')->where('id', $row->id)->update(['removed_counts' => json_encode($c)]);
            }, fn () => $this->budget());   // between chunks, like between files: the rest waits for the next run
            $this->assertGone($year, array_merge($plan['protocols'], $plan['trashed']));
            $files = DB::table('detached_year_files')->where('year', $year);
            $counts = (json_decode((string) DB::table('detached_years')->where('id', $row->id)->value('removed_counts'), true) ?: []) + [
                'protocols' => 0, 'assignments' => 0, 'attachments' => 0, 'trashed' => 0, 'history' => 0, 'invalid_dates' => 0];
            $counts['files'] = (clone $files)->whereNotNull('bytes')->count();
            $counts['bytes'] = (int) (clone $files)->sum('bytes');
            $counts['files_kept'] = (clone $files)->where('kept', true)->count();
            $counts['orphans'] = $this->orphans($dirs);
        } catch (Cancelled) {
            return;   // the work budget: the next run goes on
        } catch (\Exception $e) {
            $this->stopped($row, $e->getMessage());

            return;
        }

        // Phase E: the end
        $now = CarbonImmutable::now();
        if (DetachedYear::whereKey($row->id)->where('state', DetachedYear::REMOVING)->update(['state' => DetachedYear::REMOVED, 'removed_at' => $now,
            'removed_counts' => json_encode($counts), 'progress' => null, 'error' => null, 'blocked' => false, 'updated_at' => $now]) === 0) {
            return;
        }
        DB::table('detached_year_files')->where('year', $year)->delete();
        DetachedYears::changed();
        DetachedYears::release([$year]);
        $after = DetachedYear::find($row->id);
        $by = User::find($row->remove_requested_by);
        AuditLog::asSystem(fn () => AuditLog::record('year_removed', 'year', $year, null, null, ['by' => $by?->username, 'counts' => $counts,
            'released_bytes' => $after?->released_bytes, 'release_error' => $after?->release_error]));
        $c = (array) $row->package_counts;
        DetachedYears::notify($year, 'removed', array_values(array_filter([
            "Το $year αφαιρέθηκε από την εφαρμογή· βρίσκεται στο αρχείο ΑΡΙΑΔΝΗ (φάκελος: ".YearPackages::root().').',
            'Πρωτόκολλα: '.($c['protocols'] ?? $counts['protocols'] ?? 0).', συνημμένα: '.($counts['attachments'] ?? 0)
                .', διαγραμμένα πρωτόκολλα: '.($counts['trashed'] ?? 0).', εγγραφές ιστορικού: '.($counts['history'] ?? 0).'.',
            'Αρχεία που διαγράφηκαν: '.$counts['files'].' ('.YearPackages::size((int) $counts['bytes']).')'
                .($counts['files_kept'] > 0 ? '; αρχεία που κράτησε (τα χρειάζεται άλλο έτος): '.$counts['files_kept'] : '').'.',
            $counts['orphans'] > 0 ? 'Αρχεία στους ίδιους φακέλους που καμία εγγραφή δεν αναφέρει (δεν αγγίχτηκαν): '.$counts['orphans'].'.' : null,
            $after?->released_at !== null
                ? 'Τα πλήρη αντίγραφα ασφαλείας άφησαν τα αρχεία του έτους: ελευθερώθηκαν '.YearPackages::size((int) $after->released_bytes).'.'
                : 'Η αποδέσμευση χώρου των πλήρων αντιγράφων εκκρεμεί: '.($after?->release_error ?? '—').' (ξαναδοκιμάζεται κάθε ώρα).',
            'Τα ετήσια αρχεία (year-'.$year.'.zip) μένουν όπως είναι: τα διαγράφετε εσείς, αν θέλετε.',
            'Το δεύτερο αντίγραφο του αρχείου είναι ευθύνη των διαχειριστών.',
        ])));
    }

    /** A removal that stopped and needs a person: the rows (or what is left of them) untouched */
    private function stopped(DetachedYear $row, string $why): void
    {
        $now = CarbonImmutable::now();
        DetachedYear::whereKey($row->id)->where('state', DetachedYear::REMOVING)
            ->update(['blocked' => true, 'error' => mb_substr($why, 0, 4000), 'alert_seen_at' => null, 'progress' => null, 'updated_at' => $now]);
        DetachedYears::changed();
        Log::error('Year removal stopped', ['year' => $row->year, 'error' => $why]);
        AuditLog::asSystem(fn () => AuditLog::record('year_removal_stopped', 'year', $row->year, null, null, ['error' => mb_substr($why, 0, 500)]));
        DetachedYears::notify($row->year, 'removal_stopped', [
            'Η αφαίρεση του '.$row->year.' σταμάτησε. Ό,τι διαγράφηκε ήδη δεν επανέρχεται· ό,τι έμεινε δεν αγγίζεται μέχρι να το ζητήσει διαχειριστής.',
            'Αιτία: '.$why,
            'Διορθώστε την αιτία (π.χ. επαναφέρετε το αρχείο που άλλαξε από το πακέτο) και πατήστε «Συνέχεια…» στα Παλαιά έτη (ΑΡΙΑΔΝΗ).',
        ]);
    }

    /**
     * The removal's plan (detached_year_files), before the point of no return: every file of the year that no other
     * row refers to, with its SHA-256, which must be one of the package's files (the package's entries carry its own
     * sequence numbers, not the application's attachment ids: matched by content); a file missing now is recorded as
     * not in the package (if it comes back, the removal stops). Refused when a file of the year is not in the package.
     */
    private function plan(int $year, array $manifest): void
    {
        $inPackage = array_flip(array_column((array) ($manifest['files'] ?? []), 'sha256'));
        $plan = $this->remover->plan($year);
        $deletable = array_flip($plan['files']);
        DB::table('detached_year_files')->where('year', $year)->delete();
        foreach (array_chunk($plan['attachments'], 500) as $chunk) {
            $rows = [];
            foreach (Attachment::withTrashed()->whereIn('id', $chunk)->orderBy('id')->get() as $a) {
                foreach (YearRemover::pathsOfRow((object) ['savedPath' => $a->savedPath, 'trashed_from' => $a->trashed_from, 'deleted_at' => $a->deleted_at]) as $path) {
                    if (! isset($deletable[$path])) {
                        continue;   // another row refers to it: it stays
                    }
                    $full = YearRemover::safe($path);
                    $sha = $full !== null && is_file($full) ? hash_file('sha256', $full) : null;
                    if ($sha !== null && ! isset($inPackage[$sha])) {
                        throw new RuntimeException("Το αρχείο $path (συνημμένο #{$a->id}) δεν είναι στο πακέτο (το περιεχόμενό του διαφέρει): γράψτε νέο πακέτο.");
                    }
                    $rows[] = ['year' => $year, 'attachment_id' => $a->id, 'path' => $path, 'sha256' => $sha, 'in_package' => $sha !== null, 'done' => false];
                }
            }
            $rows === [] || DB::table('detached_year_files')->insert($rows);
        }
    }

    /** @return array<string, mixed> the year's package manifest, as recorded at the lock */
    private function manifest(int $year): array
    {
        $row = DetachedYear::where('year', $year)->first();
        if (! DetachedYears::packageMatches($year, $row?->package_manifest_sha256)) {
            throw new RuntimeException('Ο φάκελος του αρχείου ('.YearPackages::root().") δεν έχει το πακέτο του $year όπως κλειδώθηκε.");
        }
        $m = json_decode((string) file_get_contents(YearPackages::root().'/'.$year.'/manifest.json'), true);
        if (! is_array($m)) {
            throw new RuntimeException('Το manifest.json του πακέτου δεν διαβάζεται.');
        }

        return $m;
    }

    /** Nothing of the year is left in any table */
    private function assertGone(int $year, array $ids): void
    {
        $left = DB::table('protocols')->where('etos', $year)->count() + DB::table('trashed_protocols')->where('etos', $year)->count();
        foreach (array_chunk($ids, 1000) as $chunk) {
            $left += DB::table('attachments')->whereIn('protocol_id', $chunk)->count()
                + DB::table('protocol_assignments')->whereIn('protocol_id', $chunk)->count()
                + DB::table('audit_log')->whereIn('protocol_id', $chunk)->count();
        }
        if ($left > 0) {
            throw new RuntimeException("Έμειναν $left εγγραφές του έτους $year μετά τη διαγραφή.");
        }
    }

    /** Files left in the folders the year's files were in that no row refers to (never touched: their year is unknown) */
    private function orphans(array $dirs): int
    {
        $n = 0;
        foreach ($dirs as $dir) {
            $full = YearRemover::safe($dir);
            if ($full === null || ! is_dir($full)) {
                continue;
            }
            $paths = [];
            foreach (scandir($full) ?: [] as $name) {
                if (is_file($full.'/'.$name)) {
                    $paths[] = $dir.'/'.$name;
                }
            }
            foreach (array_chunk($paths, 500) as $chunk) {
                $known = DB::table('attachments')->where(fn ($q) => $q->whereIn('savedPath', $chunk)->orWhereIn('trashed_from', $chunk))
                    ->get(['savedPath', 'trashed_from'])->flatMap(fn ($r) => [$r->savedPath, $r->trashed_from])->filter()->flip();
                foreach ($chunk as $p) {
                    $known->has($p) || $n++;
                }
            }
        }

        return $n;
    }

    // ---------------------------------------------------------------- the gates

    /** @return array{0: ?string, 1: ?YearPackage} why the year's package does not do, and the package */
    public function packageProblem(int $year, bool $job = false): array
    {
        $p = YearPackage::where('year', $year)->where('status', YearPackage::OK)->orderByDesc('id')->first();
        $problem = match (true) {
            $p === null => "Δεν υπάρχει πακέτο του $year στο αρχείο: «Δημιουργία πακέτου».",
            ! $job && $p->busy() => "Το πακέτο του $year ελέγχεται τώρα: περιμένετε να τελειώσει.",
            $p->check_status !== YearPackage::OK => "Το πακέτο του $year δεν έχει ελεγχθεί με επιτυχία: «Έλεγχος».",
            ! $p->digest => "Το πακέτο του $year γράφτηκε από παλαιότερη έκδοση: γράψτε νέο πακέτο («Νέο πακέτο»).",
            rtrim((string) $p->directory, '/') !== YearPackages::root() || ! is_dir((string) $p->path()) =>
                "Το πακέτο του $year δεν είναι στον φάκελο του αρχείου (".YearPackages::root().'): συνδέστε τον φάκελο ή γράψτε νέο πακέτο.',
            ! is_file($p->path().'/manifest.json') || hash_file('sha256', $p->path().'/manifest.json') !== $p->manifest_sha256 =>
                "Το manifest.json του πακέτου του $year άλλαξε από τότε που γράφτηκε: «Έλεγχος» ή νέο πακέτο.",
            default => null,
        };
        if ($problem === null) {
            $manifest = json_decode((string) file_get_contents($p->path().'/manifest.json'), true);
            if (! is_array($manifest) || YearPackageWriter::countsProblem((array) ($manifest['counts'] ?? []), $year) !== null
                || ($p->fingerprint !== null && $p->fingerprint !== YearPackageWriter::fingerprint($year))) {
                $problem = 'Το έτος άλλαξε μετά το πακέτο: «Νέο πακέτο».';
            }
        }

        return [$problem, $p];
    }

    /**
     * The full backup of the gate: the newest one that is done, checked (verify ok), finished within BACKUP_HOURS and
     * holds the year. A later backup still being made or checked, or not checked, does not hide it (review of AR01b);
     * a backup or check under way is refused by the «nothing busy» gate instead.
     *
     * @return array{0: ?string, 1: ?FullBackup} why none does, and the backup
     */
    public function backupProblem(int $year): array
    {
        $since = CarbonImmutable::now()->subHours(self::BACKUP_HOURS);
        $checked = FullBackup::where('status', FullBackup::OK)->where('verify_status', FullBackup::OK);
        $recent = (clone $checked)->where('finished_at', '>=', $since)->orderByDesc('finished_at')->orderByDesc('id')->get();
        foreach ($recent as $b) {
            $manifest = $b->folder() !== null ? FullBackups::readManifest($b->folder()) : null;
            if (in_array($year, array_map('intval', (array) ($manifest['scope']['years'] ?? [])), true)) {
                return [null, $b];
            }
        }
        $hours = self::BACKUP_HOURS;
        if ($recent->isNotEmpty()) {
            return ["Κανένα ελεγμένο πλήρες αντίγραφο των τελευταίων $hours ωρών δεν περιέχει το $year (ή δεν διαβάζεται): «Πλήρες αντίγραφο τώρα», μετά «Έλεγχος».", null];
        }
        $older = (clone $checked)->orderByDesc('finished_at')->first();
        if ($older !== null) {
            return ['Το νεότερο ελεγμένο πλήρες αντίγραφο ('.$older->finished_at?->format('d/m/Y H:i').") είναι παλαιότερο από $hours ώρες: «Πλήρες αντίγραφο τώρα» και μετά «Έλεγχος».", null];
        }

        return FullBackup::where('status', FullBackup::OK)->exists()
            ? ['Κανένα πλήρες αντίγραφο δεν έχει ελεγχθεί με επιτυχία: «Έλεγχος» στα Αντίγραφα ασφαλείας.', null]
            : ['Δεν υπάρχει πλήρες αντίγραφο ασφαλείας: «Πλήρες αντίγραφο τώρα» και μετά «Έλεγχος» στα Αντίγραφα ασφαλείας.', null];
    }

    private function stateProblem(int $year): ?string
    {
        if (DetachedYears::state($year) !== DetachedYear::OPEN) {
            return "Το $year είναι ήδη κλειδωμένο ή αποσπασμένο.";
        }
        $active = DetachedYears::activeYear();

        return $active === null ? null : "Γίνεται ήδη η απόσπαση του $active: ένα έτος κάθε φορά.";
    }

    /** A full backup, a restore or a package waiting or running: no step meanwhile */
    public static function busyProblem(): ?string
    {
        return match (true) {
            FullBackup::whereIn('status', [FullBackup::QUEUED, FullBackup::RUNNING])->orWhereIn('verify_status', [FullBackup::QUEUED, FullBackup::RUNNING])->exists() =>
                'Γίνεται πλήρες αντίγραφο ασφαλείας ή ο έλεγχός του: δοκιμάστε όταν τελειώσει.',
            FullRestore::whereIn('status', [FullRestore::QUEUED, FullRestore::RUNNING])->exists() => 'Μια επαναφορά περιμένει ή γίνεται: δοκιμάστε όταν τελειώσει.',
            YearPackage::whereIn('status', [YearPackage::QUEUED, YearPackage::RUNNING])->orWhereIn('check_status', [YearPackage::QUEUED, YearPackage::RUNNING])->exists() =>
                'Γράφεται ή ελέγχεται ένα πακέτο: δοκιμάστε όταν τελειώσει.',
            default => null,
        };
    }

    /** @return array{key: string, label: string, problem: ?string, link: ?string} */
    private static function gate(string $key, string $label, ?string $problem, ?string $link = null): array
    {
        return ['key' => $key, 'label' => $label, 'problem' => $problem, 'link' => $link];
    }

    /** An administrator, with their password (throttled) */
    private static function identity(User $user, string $password): ?string
    {
        if ($user->role?->role !== Roles::ADMIN) {
            return 'Μόνο οι διαχειριστές αποσπούν έτη.';
        }
        $key = 'year-detach-password:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, self::PASSWORD_TRIES)) {
            return 'Πολλές λανθασμένες προσπάθειες: δοκιμάστε σε '.RateLimiter::availableIn($key).' δευτερόλεπτα.';
        }
        if (! Hash::check($password, (string) $user->password)) {
            RateLimiter::hit($key, 60);

            return 'Λάθος κωδικός.';
        }
        RateLimiter::clear($key);

        return null;
    }

    // ---------------------------------------------------------------- helpers of the long work

    private const DIFFERS = 'Τα δεδομένα του έτους άλλαξαν μετά το πακέτο: γράψτε νέο πακέτο και ζητήστε ξανά το κλείδωμα.';

    /** The package read again in full (every file's SHA-256); stops when the row left $state or the budget is spent */
    private function checkPackage(DetachedYear $row, string $dir, string $state, string $label): void
    {
        $result = (new PackageChecker)->check($dir, true, function (int $i, int $n) use ($row, $state, $label) {
            $this->stopUnless($row, $state);
            $this->progress($row, "$label, $i/$n αρχεία");
        });
        if (! $result['ok']) {
            throw new RuntimeException("Ο έλεγχος του πακέτου βρήκε προβλήματα:\n- ".implode("\n- ", array_slice($result['problems'], 0, 20)));
        }
    }

    /** A look at the row (at most every 2 s unless $force): stops when another hand moved it, or the budget is spent */
    private function stopUnless(DetachedYear $row, string $state, bool $force = false): void
    {
        $this->budget();
        if (! $force && microtime(true) - $this->lastLook < 2) {
            return;
        }
        $this->lastLook = microtime(true);
        $now = DetachedYear::whereKey($row->id)->first(['state', 'removal_started_at']);
        if ($now === null || $now->state !== $state) {
            throw new Cancelled();
        }
    }

    private function look(DetachedYear $row, string $progress): void
    {
        $this->stopUnless($row, DetachedYear::REMOVE_CHECKING, force: true);
        $this->progress($row, $progress);
    }

    private function budget(): void
    {
        if ($this->started > 0 && microtime(true) - $this->started > self::$budget) {
            $this->outOfTime = true;
            throw new Cancelled();
        }
    }

    private float $lastProgress = 0;

    private function progress(DetachedYear $row, string $text): void
    {
        if (microtime(true) - $this->lastProgress >= 2) {
            $this->lastProgress = microtime(true);
            DetachedYear::whereKey($row->id)->update(['progress' => mb_substr($text, 0, 255)]);
        }
    }

    /** A conditional transition: only from $from; the record (ledgers) written again when it moved */
    private function move(DetachedYear $row, string|array $from, array $values): bool
    {
        $n = DetachedYear::whereKey($row->id)->whereIn('state', (array) $from)->update($values + ['updated_at' => CarbonImmutable::now()]);
        if ($n > 0) {
            DetachedYears::changed();
        }

        return $n > 0;
    }

    /** From the removal's check (REMOVE_CHECKING) only: before the point of no return */
    private function moveRemoving(DetachedYear $row, array $values): bool
    {
        $n = DetachedYear::whereKey($row->id)->where('state', DetachedYear::REMOVE_CHECKING)
            ->update($values + ['updated_at' => CarbonImmutable::now()]);
        if ($n > 0) {
            DetachedYears::changed();
        }

        return $n > 0;
    }

    // ---------------------------------------------------------------- the page and the banner

    /**
     * The banner of the administrators (after the backups'): a removal that stopped or failed after its point of no
     * return, or a year hidden by a record that does not verify; until «Το είδα».
     *
     * @return array{type: string, id: int, kind: string, message: string}|null
     */
    public static function alert(): ?array
    {
        try {
            $row = DetachedYear::whereNull('alert_seen_at')
                ->where(fn ($q) => $q->where('blocked', true)
                    ->orWhere(fn ($w) => $w->whereNotNull('error')->whereNotNull('removal_started_at'))
                    ->orWhere(fn ($w) => $w->where('state', DetachedYear::LOCKED)->where('error', 'like', 'Το έτος % είναι αποσπασμένο σύμφωνα με το αρχείο%')))
                ->orderByDesc('id')->first();
        } catch (QueryException) {
            return null;
        }

        return $row === null ? null : ['type' => 'danger', 'id' => $row->id, 'kind' => 'detached',
            'message' => 'Παλαιά έτη (ΑΡΙΑΔΝΗ), '.$row->year.': '.($row->blocked ? 'η αφαίρεση σταμάτησε — ' : '').strtok((string) $row->error, "\n")];
    }

    /** The page's link to the year in ΑΡΙΑΔΝΗ */
    public static function ariadne(int $year): ?string
    {
        return Ariadne::url($year);
    }
}

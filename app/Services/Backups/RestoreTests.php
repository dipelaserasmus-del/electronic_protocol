<?php

namespace App\Services\Backups;

use App\Models\Config;
use App\Models\FullBackup;
use App\Models\RestoreTest;
use App\Services\DatabaseBackup;
use App\Support\AppVersion;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * R6v (owner, 2026-12-04): the test restore. A backup is only known to be good when it has been put back, so once a
 * month the latest good full backup is put back **elsewhere** and checked, never touching the live data:
 *   1. its manifest read, and not made by a newer version of the application;
 *   2. the database and every file re-hashed against the manifest (from the store);
 *   3. the database loaded into a scratch database («<DB_DATABASE>_restore_test», its own connection), the counts
 *      compared with the manifest's (protocols, per year, attachments, users), `migrate` run on it to this version, and
 *      every attachment's file looked for in the backup;
 *   4. the scratch database dropped.
 * Nothing is written to the live database but this test's own row, nor to the files.
 *
 * When (owner, 2026-12-04): the first Sunday of each month at restoreTestTime (default 23:00, after the scheduled full
 * backup at 21:00). The server may be off at weekends: a missed test runs as soon as the server is on again (until the
 * next month's; Z47, owner 2026-12-14: no longer at the same time on a later day, which a server switched off every
 * evening never reached); Z26: never during the working hours (App\Support\WorkingHours), it then waits for them to
 * end; Z47: after the daily and the full backups that wait, never at the same time (App\Support\ScheduledJobs). The administrators are told in advance: the next date on the backups page and in
 * Ρυθμίσεις, and an e-mail NOTICE_DAYS days before. «Δοκιμαστική επαναφορά τώρα» on the page asks for one at once.
 * The result: a row in the list, an e-mail, a banner when it failed, a row in the report of the tiers.
 *
 * The scratch database is made by the application, so the database user needs the right to create it: the dev and CI
 * set-ups grant it; on the server `./ops.sh restore-test` grants it once (`./ops.sh import-old` does at the move).
 */
final class RestoreTests
{
    public const DEFAULT_TIME = '23:00';

    /** The e-mail that announces the test goes this many days before it */
    public const NOTICE_DAYS = 3;

    /** The connections: the scratch database, and the server (no database chosen) to create and drop it */
    public const SCRATCH = 'restore_test';

    private const SERVER = 'restore_test_server';

    public const SUFFIX = '_restore_test';

    public function __construct(private FullBackups $backups, private DatabaseBackup $database, private BackupNotifier $notifier) {}

    public static function enabled(): bool
    {
        return (string) Config::getConfigValueOf('restoreTest') === '1';
    }

    public static function time(): string
    {
        $t = (string) Config::getConfigValueOf('restoreTestTime');

        return isset(DailyBackups::times()[$t]) ? $t : self::DEFAULT_TIME;
    }

    public static function since(): ?CarbonImmutable
    {
        $since = Config::getConfigValueOf('restoreTestSince');

        return $since ? CarbonImmutable::parse($since) : null;
    }

    /** The first Sunday of $month's month, at the test's time */
    public static function firstSunday(CarbonImmutable $month): CarbonImmutable
    {
        $day = $month->startOfMonth();
        while (! $day->isSunday()) {
            $day = $day->addDay();
        }
        [$h, $m] = array_map('intval', explode(':', self::time()));

        return $day->setTime($h, $m);
    }

    /** The latest test time that has passed */
    public static function latestDue(CarbonImmutable $now): CarbonImmutable
    {
        $first = self::firstSunday($now);

        return $now->greaterThanOrEqualTo($first) ? $first : self::firstSunday($now->startOfMonth()->subMonthNoOverflow());
    }

    /** The next test time (after now) */
    public static function next(CarbonImmutable $now): CarbonImmutable
    {
        $first = self::firstSunday($now);

        return $now->lessThan($first) ? $first : self::firstSunday($now->startOfMonth()->addMonthNoOverflow());
    }

    /** The next test, for Ρυθμίσεις and the page: «Επόμενη: Κυριακή 03/01/2027 στις 23:00.» (empty when off) */
    public static function nextLabel(?CarbonImmutable $now = null): string
    {
        try {
            if (! self::enabled()) {
                return '';
            }
            $now ??= CarbonImmutable::now();
            $missed = self::missed($now);
            $next = self::next($now);

            return ($missed !== null ? 'Η δοκιμή της Κυριακής '.$missed->format('d/m/Y').' δεν έγινε ακόμη: γίνεται μόλις ο '
                .'διακομιστής είναι ανοιχτός'.(\App\Support\WorkingHours::label() !== null ? ', εκτός του ωραρίου λειτουργίας' : '').'. ' : '')
                .'Επόμενη: Κυριακή '.$next->format('d/m/Y').' στις '.$next->format('H:i').'.';
        } catch (\Throwable) {
            return '';   // the catalog is also read without a database (docs, tests)
        }
    }

    /** A test that was due and did not run (the server off that Sunday): the time it was for, or null */
    public static function missed(CarbonImmutable $now): ?CarbonImmutable
    {
        $since = self::since();
        if (! self::enabled() || $since === null) {
            return null;
        }
        $at = self::latestDue($now);
        if ($at->lessThan($since) || self::covered($at)) {
            return null;
        }

        return $at;
    }

    /** A test was made for the time $at: the scheduled one, or a good one asked for on the page after it */
    private static function covered(CarbonImmutable $at): bool
    {
        return RestoreTest::where('due_for', $at)->exists()
            || RestoreTest::where('requested_at', '>=', $at)->where('status', RestoreTest::OK)->exists();
    }

    /** The kind of test to ask for now («scheduled», or «catch-up» on a later day), or null; run() keeps the working hours */
    public function due(CarbonImmutable $now): ?string
    {
        $at = self::missed($now);
        if ($at === null) {
            return null;
        }
        if ($now->isSameDay($at)) {
            return 'scheduled';
        }
        // owner, 2026-12-04: the server may be off at weekends; Z47 (owner, 2026-12-14): a missed test runs as soon as the
        // server is on (outside the working hours), not at its time on a later day: a server switched off every evening
        // before it never ran one
        return 'catch-up';
    }

    /**
     * The scheduler's minute (`backups:full`, after the full backups): the announcement e-mail when it is time, the
     * test when due, then the test that waits.
     */
    public function run(?CarbonImmutable $now = null): ?RestoreTest
    {
        $now ??= CarbonImmutable::now();
        $this->announce($now);
        if (! \App\Support\WorkingHours::holds($now) && ($kind = $this->due($now)) !== null) {
            $this->request(null, $kind, self::latestDue($now));
        }

        // Z47: in its turn, after the daily and the full backups that wait (ScheduledJobs): it tests the newest one
        return \App\Support\ScheduledJobs::run(\App\Support\ScheduledJobs::RESTORE_TEST, fn () => $this->work(), $now);
    }

    /** The e-mail NOTICE_DAYS days before the next test (once for each test time) */
    public function announce(CarbonImmutable $now): bool
    {
        $since = self::since();
        if (! self::enabled() || $since === null) {
            return false;
        }
        $next = self::next($now);
        $key = $next->format('Y-m-d H:i');
        if ($now->lessThan($next->subDays(self::NOTICE_DAYS)->setTime(8, 0)) || (string) Config::getConfigValueOf('restoreTestNoticeFor') === $key) {
            return false;
        }
        Config::setConfigValueOf('restoreTestNoticeFor', $key);
        try {
            $this->notifier->sendRestoreTestNotice($next);
        } catch (\Throwable $e) {
            Log::warning('Test restore: the announcement could not be sent', ['error' => $e->getMessage()]);
        }

        return true;
    }

    /**
     * The backup a test loads: the newest good one (not one whose check found damage: that one is known bad already).
     * Null when there is none; the page then greys out «Δοκιμαστική επαναφορά τώρα» (P06, owner's question).
     */
    public static function candidate(): ?FullBackup
    {
        return FullBackup::where('status', FullBackup::OK)->whereNotNull('name')
            ->where(fn ($q) => $q->whereNull('verify_status')->orWhere('verify_status', '!=', FullBackup::FAILED))
            ->orderByDesc('id')->first();
    }

    /** The kinds the scheduler asks for (due()); they never start during the working hours (Z26, Z51) */
    public const SCHEDULED = ['scheduled', 'catch-up'];

    /**
     * «Δοκιμαστική επαναφορά τώρα» (or the scheduled one): null when one already waits or runs. Z51: an administrator's
     * is not refused for a scheduled one that only waits for the working hours to end.
     */
    public function request(?int $userId, string $kind = 'manual', ?CarbonImmutable $dueFor = null): ?RestoreTest
    {
        return DB::transaction(function () use ($userId, $kind, $dueFor) {
            $busy = RestoreTest::whereIn('status', [RestoreTest::QUEUED, RestoreTest::RUNNING])->lockForUpdate();
            if (! in_array($kind, self::SCHEDULED, true) && \App\Support\WorkingHours::holds()) {
                $busy->where(fn ($q) => $q->where('status', RestoreTest::RUNNING)->orWhereNotIn('kind', self::SCHEDULED));
            }
            if ($busy->exists()) {
                return null;
            }

            return RestoreTest::create(['kind' => $kind, 'due_for' => $dueFor, 'status' => RestoreTest::QUEUED,
                'requested_at' => CarbonImmutable::now(), 'user_id' => $userId]);
        });
    }

    /** «Ακύρωση»: one waiting at once; one running stops at its next step (the scratch database dropped) */
    public function cancel(RestoreTest $test): bool
    {
        $now = CarbonImmutable::now();
        if (RestoreTest::whereKey($test->id)->where('status', RestoreTest::QUEUED)
            ->update(['status' => RestoreTest::CANCELLED, 'finished_at' => $now, 'cancel_requested_at' => $now]) > 0) {
            return true;
        }

        return RestoreTest::whereKey($test->id)->where('status', RestoreTest::RUNNING)
            ->update(['cancel_requested_at' => $now, 'progress' => 'Ακύρωση…']) > 0;
    }

    /**
     * The test that waits, holding the full backups' lock (no backup is written, and the store is not cleaned, while
     * it reads them). Null when none waits or the lock is taken (it waits for the next minute).
     */
    public function work(): ?RestoreTest
    {
        if (! RestoreTest::whereIn('status', [RestoreTest::QUEUED, RestoreTest::RUNNING])->exists()) {
            return null;
        }

        return $this->backups->exclusively(function () {
            $this->closeStale();
            // Z51 (Codex review R05): a scheduled or catch-up test waiting since before the working hours waits for their
            // end (it started when the lock was free, also in them); an administrator's starts at once
            $next = RestoreTest::where('status', RestoreTest::QUEUED)
                ->when(\App\Support\WorkingHours::holds(), fn ($q) => $q->whereNotIn('kind', self::SCHEDULED))
                ->orderBy('id')->first();
            // claimed only if still waiting (it may have been cancelled since it was read)
            if ($next === null || RestoreTest::whereKey($next->id)->where('status', RestoreTest::QUEUED)
                ->update(['status' => RestoreTest::RUNNING, 'started_at' => CarbonImmutable::now()]) === 0) {
                return null;
            }

            return $this->perform($next->fresh());
        });
    }

    /** Asked for and made at once, in this process (`backups:restore-test`, ops.sh, tests) */
    public function runNow(?int $userId = null): RestoreTest
    {
        $test = $this->request($userId) ?? throw new \App\Exceptions\TwoLanguageException('Μια δοκιμαστική επαναφορά περιμένει ή γίνεται ήδη.',
            'A test restore is waiting or under way already.');
        $done = $this->work();
        if ($done === null) {
            RestoreTest::whereKey($test->id)->update(['status' => RestoreTest::CANCELLED, 'finished_at' => CarbonImmutable::now(),
                'error' => 'Δεν ξεκίνησε: γινόταν ένα αντίγραφο ή ένας έλεγχος.']);
            throw new \App\Exceptions\TwoLanguageException('Γίνεται ένα αντίγραφο ή ένας έλεγχος· δοκιμάστε ξανά όταν τελειώσει.',
                'A backup or a check is under way: try again when it is done.');
        }

        return $done;
    }

    /** The name of the scratch database: the live one's with SUFFIX (never the live one) */
    public static function scratchName(): string
    {
        $base = (new \Illuminate\Support\ConfigurationUrlParser)->parseConfiguration(config('database.connections.'.config('database.default')));

        return (string) ($base['database'] ?? '').self::SUFFIX;
    }

    private function perform(RestoreTest $test): RestoreTest
    {
        $problems = [];
        $results = [];
        $scratch = null;
        try {
            $backup = self::candidate();
            if ($backup === null) {
                throw new RuntimeException('Δεν υπάρχει πλήρες αντίγραφο για δοκιμή. Κάντε πρώτα ένα («Πλήρες αντίγραφο τώρα»).');
            }
            $test->update(['full_backup_id' => $backup->id, 'backup_name' => $backup->name]);

            // 1. the manifest, the version
            $folder = (string) $backup->folder();
            $manifest = FullBackups::manifestOf($backup);   // Z33: the one the application wrote, or refused
            if ($manifest === null) {
                throw new RuntimeException(FullBackups::manifestProblemOf($backup));   // R6u: or its key is not in .env
            }
            $ours = AppVersion::lastMigration();
            $theirs = $manifest['last_migration'] ?? null;
            if (is_string($theirs) && is_string($ours) && strcmp($theirs, $ours) > 0) {
                throw new RuntimeException('Το αντίγραφο φτιάχτηκε από νεότερη έκδοση της εφαρμογής ('.$theirs.').');
            }
            // AR01c: the files of removed years are let go of by the store: not checked (counted apart)
            $removed = \App\Services\Archive\DetachedYears::removed();
            $manifest = \App\Services\Archive\DetachedYears::filterManifest($manifest, $removed);
            $results['released_files'] = array_sum($manifest['released'] ?? []);

            // 2. every file and the database against the manifest
            $this->step($test, 'Έλεγχος των αρχείων…');
            $store = FileStore::for((string) $backup->directory, $manifest);   // R6u: an encrypted backup's key
            $db = $folder.'/'.$manifest['database']['file'];
            if (Sealed::hashFile($db) !== $manifest['database']['sha256']) {
                throw new RuntimeException('Η βάση δεδομένων του αντιγράφου ('.$manifest['database']['file'].') λείπει ή έχει αλλοιωθεί.');
            }
            $checked = [];
            $bad = 0;
            $tick = microtime(true);
            foreach ($manifest['files'] as $i => $f) {
                if (! ($checked[$f['sha256']] ??= $store->intact($f['sha256'], (int) $f['size'])) && ++$bad <= 5) {
                    $problems[] = 'Λείπει ή έχει αλλοιωθεί: '.$f['path'];
                }
                if (microtime(true) - $tick > 5) {
                    $this->stopIfCancelled($test);
                    $this->step($test, 'Έλεγχος των αρχείων: '.($i + 1).' από '.count($manifest['files']).'…');
                    $tick = microtime(true);
                }
            }
            if ($bad > 5) {
                $problems[] = '… και άλλα '.($bad - 5).' αρχεία.';
            }
            $results['files'] = count($manifest['files']);
            $results['bad_files'] = $bad;
            $this->stopIfCancelled($test);

            // 3. the database, elsewhere
            $this->step($test, 'Φόρτωση της βάσης σε χωριστή βάση δοκιμής…');
            $scratch = $this->createScratch();
            $this->database->load($db, self::SCRATCH);
            $this->stopIfCancelled($test);
            $conn = DB::connection(self::SCRATCH);
            // counted as loaded, before migrate. Compared with the manifest only when its counts are the dump's own
            // (counts_exact: nothing changed while it was dumped; review of R6v: else a good backup made while people
            // worked would fail); then a difference means the dump did not load whole
            $counts = $manifest['counts'] ?? [];
            $exact = ($counts['counts_exact'] ?? false) === true;
            $loaded = FullBackups::rowCounts($conn);
            $found = array_intersect_key($loaded, array_flip(['protocols', 'attachments', 'users']));
            $results['counts'] = $found;
            $results['per_year'] = $loaded['protocols_per_year'];
            $results['counts_compared'] = $exact;
            $labels = ['protocols' => 'πρωτόκολλα', 'attachments' => 'συνημμένα', 'users' => 'χρήστες'];
            if ($exact) {
                foreach ($found as $what => $n) {
                    if (isset($counts[$what]) && (int) $counts[$what] !== $n) {
                        $problems[] = 'Η βάση δοκιμής έχει '.$n.' '.$labels[$what].' αντί για '.(int) $counts[$what].'.';
                    }
                }
                if (isset($counts['protocols_per_year']) && is_array($counts['protocols_per_year'])) {
                    $expected = array_map('intval', $counts['protocols_per_year']);
                    ksort($expected);
                    $sorted = $loaded['protocols_per_year'];
                    ksort($sorted);
                    if ($expected !== $sorted) {
                        $problems[] = 'Τα πρωτόκολλα ανά έτος της βάσης δοκιμής διαφέρουν από του αντιγράφου.';
                    }
                }
            }
            if ($found['users'] === 0) {
                $problems[] = 'Η βάση δοκιμής δεν έχει χρήστες.';
            }

            // brought to this version, as a restore does
            $this->step($test, 'Ενημέρωση της βάσης δοκιμής στην τρέχουσα έκδοση…');
            $before = $conn->table('migrations')->count();
            if (Artisan::call('migrate', ['--database' => self::SCRATCH, '--force' => true]) !== 0) {
                $problems[] = 'Η ενημέρωση της βάσης (migrate) απέτυχε: '.trim(mb_substr(Artisan::output(), -300));
            }
            $results['migrations_run'] = $conn->table('migrations')->count() - $before;
            $this->stopIfCancelled($test);

            // AR01c: the removed years' rows (in a backup made before their removal) deleted here as a restore does,
            // and none left: the purge is exercised every month, on the scratch database only
            $detachedAttachments = 0;
            $purgeOk = true;
            foreach ($removed as $year) {
                $detachedAttachments += $conn->table('attachments')->where(fn ($q) => $q
                    ->whereIn('protocol_id', $conn->table('protocols')->select('id')->where('etos', $year))
                    ->orWhereIn('protocol_id', $conn->table('trashed_protocols')->select('protocol_id')->where('etos', $year)))->count();
                $remover = new \App\Services\Archive\YearRemover;
                $plan = $remover->plan($year, $conn);
                try {
                    $remover->purgeRows($year, $conn);
                } catch (\Throwable $e) {
                    $purgeOk = false;
                    $problems[] = 'Η αφαίρεση του αποσπασμένου έτους '.$year.' στη βάση δοκιμής απέτυχε: '.$e->getMessage();

                    continue;
                }
                $left = $conn->table('protocols')->where('etos', $year)->count() + $conn->table('trashed_protocols')->where('etos', $year)->count();
                foreach (array_chunk(array_merge($plan['protocols'], $plan['trashed']), 1000) as $ids) {
                    foreach (['attachments', 'protocol_assignments', 'audit_log'] as $table) {
                        $left += $conn->table($table)->whereIn('protocol_id', $ids)->count();
                    }
                    if ($conn->getSchemaBuilder()->hasTable('legacy_invalid_dates')) {
                        $left += $conn->table('legacy_invalid_dates')->where('table_name', 'protocols')->whereIn('row_id', $ids)->count();
                    }
                }
                if ($left > 0) {
                    $purgeOk = false;
                    $problems[] = 'Έμειναν '.$left.' εγγραφές του αποσπασμένου έτους '.$year.' στη βάση δοκιμής.';
                }
            }
            if ($removed !== []) {
                $results['purge_check'] = $purgeOk ? 'ok' : 'failed';
                $results['detached_attachments'] = $detachedAttachments;
            }

            // every attachment's file in the backup (one missing there was missing from the application then: noted)
            $paths = [];
            foreach ($manifest['files'] as $f) {
                $paths[$f['path']] = true;
            }
            $missing = [];
            foreach ($conn->table('attachments')->whereNotNull('savedPath')->where('savedPath', '!=', '')->pluck('savedPath') as $p) {
                if (! isset($paths[$p])) {
                    $missing[] = $p;
                }
            }
            $results['attachments_without_file'] = count($missing);
            $results['attachments_without_file_examples'] = array_slice($missing, 0, 5);
        } catch (Cancelled) {
            $this->dropScratch($scratch);
            RestoreTest::whereKey($test->id)->update(['status' => RestoreTest::CANCELLED, 'finished_at' => CarbonImmutable::now(), 'progress' => null]);

            return $test->fresh();
        } catch (\Throwable $e) {
            Log::error('Test restore failed', ['id' => $test->id, 'error' => $e->getMessage()]);
            $problems[] = $e instanceof QueryException ? 'Σφάλμα της βάσης δοκιμής: '.$e->getMessage() : $e->getMessage();
        }
        $this->dropScratch($scratch);

        $test->update(['status' => $problems === [] ? RestoreTest::OK : RestoreTest::FAILED, 'finished_at' => CarbonImmutable::now(),
            'progress' => null, 'results' => $results, 'error' => $problems === [] ? null : mb_substr(implode("\n", $problems), 0, 2000)]);
        try {
            $this->notifier->sendRestoreTest($test);
        } catch (\Throwable $e) {
            Log::warning('Test restore: the e-mail could not be sent', ['error' => $e->getMessage()]);
        }

        return $test;
    }

    /** The scratch database made empty (one left by a test cut off is dropped first), its connection ready */
    private function createScratch(): string
    {
        // review of R6v: a DATABASE_URL in .env wins over «database» in Laravel; inherited by the scratch connection it
        // would point at the live database, whose tables load() drops. Its parts are taken from it, and it is removed.
        $base = (new \Illuminate\Support\ConfigurationUrlParser)->parseConfiguration(config('database.connections.'.config('database.default')));
        unset($base['url']);
        $name = (string) ($base['database'] ?? '').self::SUFFIX;
        if ($name === self::SUFFIX || $name === (string) ($base['database'] ?? '') || ! in_array($base['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('Η δοκιμαστική επαναφορά γίνεται μόνο με βάση MySQL/MariaDB.');
        }
        // the server's connection: a session of its own (CREATE / DROP DATABASE commit, never the application's work)
        config(['database.connections.'.self::SERVER => $base, 'database.connections.'.self::SCRATCH => ['database' => $name] + $base]);
        DB::purge(self::SERVER);
        DB::purge(self::SCRATCH);
        $quoted = '`'.str_replace('`', '``', $name).'`';
        try {
            DB::connection(self::SERVER)->statement('DROP DATABASE IF EXISTS '.$quoted);
            DB::connection(self::SERVER)->statement('CREATE DATABASE '.$quoted.' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        } catch (QueryException $e) {
            // 1044: access denied to that database
            if (in_array((int) ($e->errorInfo[1] ?? 0), [1044, 1045, 1142], true)) {
                throw new RuntimeException('Ο χρήστης της βάσης δεν έχει δικαίωμα να φτιάξει τη βάση δοκιμής «'.$name.'». '
                    .'Ο υπεύθυνος του διακομιστή τρέχει μία φορά: ./ops.sh restore-test', 0, $e);
            }
            throw $e;
        }

        return $name;
    }

    private function dropScratch(?string $name): void
    {
        if ($name === null) {
            return;
        }
        try {
            DB::purge(self::SCRATCH);
            DB::connection(self::SERVER)->statement('DROP DATABASE IF EXISTS `'.str_replace('`', '``', $name).'`');
        } catch (\Throwable $e) {
            Log::warning('Test restore: the scratch database was not dropped', ['database' => $name, 'error' => $e->getMessage()]);
        } finally {
            DB::purge(self::SERVER);
        }
    }

    private function stopIfCancelled(RestoreTest $test): void
    {
        if (RestoreTest::whereKey($test->id)->whereNotNull('cancel_requested_at')->exists()) {
            throw new Cancelled();
        }
    }

    private function step(RestoreTest $test, string $text): void
    {
        RestoreTest::whereKey($test->id)->update(['progress' => $text]);
    }

    /** Holding the lock, nothing runs: a test still «running» was cut off (the server switched off) */
    private function closeStale(): void
    {
        $now = CarbonImmutable::now();
        RestoreTest::where('status', RestoreTest::RUNNING)->whereNotNull('cancel_requested_at')
            ->update(['status' => RestoreTest::CANCELLED, 'finished_at' => $now, 'progress' => null]);
        RestoreTest::where('status', RestoreTest::RUNNING)->update(['status' => RestoreTest::FAILED, 'finished_at' => $now,
            'progress' => null, 'error' => 'Διακόπηκε πριν ολοκληρωθεί (π.χ. κλείσιμο του διακομιστή).']);
    }

    /**
     * The report's row: one cell per month, newest first (ok, failed, missing, pending, before).
     *
     * @return list<array{label: string, state: string, title: string}>
     */
    public static function report(CarbonImmutable $now, int $months = 12): array
    {
        $since = self::since();
        $names = ['', 'Ιαν', 'Φεβ', 'Μαρ', 'Απρ', 'Μαΐ', 'Ιουν', 'Ιουλ', 'Αυγ', 'Σεπ', 'Οκτ', 'Νοε', 'Δεκ'];
        $from = $now->startOfMonth()->subMonthsNoOverflow($months - 1);
        $tests = RestoreTest::whereIn('status', [RestoreTest::OK, RestoreTest::FAILED])->where('requested_at', '>=', $from)->get();
        $cells = [];
        for ($i = 0, $m = $now->startOfMonth(); $i < $months; $i++, $m = $m->subMonthNoOverflow()) {
            $label = $names[$m->month].' '.$m->format('y');
            $end = $m->addMonthNoOverflow();
            // a test belongs to the month it was for (a catch-up on the 2nd of the next month too), else to when it ran
            $in = $tests->filter(function (RestoreTest $t) use ($m, $end) {
                $when = $t->due_for ?? $t->requested_at;

                return $when->greaterThanOrEqualTo($m) && $when->lessThan($end);
            });
            $good = $in->where('status', RestoreTest::OK)->sortByDesc('id')->first();
            $last = $good ?? $in->sortByDesc('id')->first();
            if ($last !== null) {
                $cells[] = ['label' => $label, 'state' => $good ? 'ok' : 'failed',
                    'title' => ($good ? 'Επιτυχής δοκιμή ' : 'Η δοκιμή απέτυχε ').$last->finished_at?->format('d/m/Y H:i')
                        .($good ? '' : ': '.strtok((string) $last->error, "\n"))];

                continue;
            }
            $due = self::firstSunday($m);
            if ($due->greaterThan($now)) {
                $cells[] = ['label' => $label, 'state' => 'pending', 'title' => 'Την Κυριακή '.$due->format('d/m/Y H:i')];
            } elseif ($since === null || $due->lessThan($since)) {
                $cells[] = ['label' => $label, 'state' => 'before', 'title' => 'Πριν ενεργοποιηθεί η μηνιαία δοκιμή'];
            } else {
                $cells[] = ['label' => $label, 'state' => 'missing', 'title' => 'Δεν έγινε δοκιμή για αυτόν τον μήνα'];
            }
        }

        return $cells;
    }

    /**
     * The banner for administrators: the last test failed and nobody clicked «Το είδα».
     *
     * @return array{type: string, message: string, id: int, kind: string}|null
     */
    public static function alert(): ?array
    {
        $last = RestoreTest::whereIn('status', [RestoreTest::OK, RestoreTest::FAILED])->orderByDesc('id')->first();
        if ($last === null || $last->status !== RestoreTest::FAILED || $last->alert_seen_at !== null) {
            return null;
        }

        return ['type' => 'danger', 'id' => $last->id, 'kind' => 'test',
            'message' => 'Η δοκιμαστική επαναφορά της '.$last->requested_at->format('d/m/Y H:i').' απέτυχε: '.strtok((string) $last->error, "\n")
                .\App\Support\ScheduledJobs::cutOffAdvice(RestoreTest::whereIn('status', [RestoreTest::OK, RestoreTest::FAILED]))];   // Z47
    }
}

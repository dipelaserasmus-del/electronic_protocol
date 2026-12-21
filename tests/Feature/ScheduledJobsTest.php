<?php

namespace Tests\Feature;

use App\Http\Middleware\PurgeTrashDaily;
use App\Models\Config;
use App\Models\DailyBackup;
use App\Models\FullBackup;
use App\Models\Protocol;
use App\Models\RestoreTest;
use App\Services\Backups\DailyBackups;
use App\Services\Backups\FullBackups;
use App\Services\Backups\RestoreTests;
use App\Services\Backups\ScheduledFullBackups;
use App\Support\ScheduledJobs;
use App\Support\SchedulerHeartbeat;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;

/**
 * Z47 (owner, 2026-12-14): the scheduler's jobs one after the other, never at the same time. With the server back on
 * after the working hours and several jobs missed, they run in turn: the daily backup, the full backup, the test
 * restore, the clean-up. A missed test restore runs as soon as the server is on, not at its time on a later day; a job
 * cut off twice in a row says the server may be switched off before it finishes.
 *
 * The owner's case: working hours Monday–Friday 07:00–19:00, the server on 06:00–21:00 on weekdays and off at weekends.
 */
class ScheduledJobsTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.mysqldump_path' => '/usr/bin/mysqldump']);
        $this->setting('workEnd', '19:00');
    }

    private function at(string $when): CarbonImmutable
    {
        $this->travelTo($t = CarbonImmutable::parse($when));

        return $t;
    }

    /** Daily at 19:00 and full at 19:30, both on since the Wednesday before; the test restore on its first Sunday */
    private function allOn(): void
    {
        $this->setting('dailyBackup', '1');
        $this->setting('dailyBackupTime', '19:00');
        $this->setting('dailyBackupSince', '2026-12-02 08:00:00');
        $this->setting('fullBackup', '1');
        $this->setting('fullBackupTime', '19:30');
        $this->setting('fullBackupSince', '2026-12-02 08:00:00');
        $this->setting('restoreTest', '1');
        $this->setting('restoreTestSince', '2026-11-01 00:00:00');
        Protocol::factory()->create();
    }

    public function test_a_job_does_not_run_while_another_holds_the_turn(): void
    {
        $this->allOn();
        $this->at('2026-12-07 19:00');   // a Monday, the working hours just over
        $lock = Cache::lock(ScheduledJobs::key(), 86400);
        $this->assertTrue($lock->get());
        try {
            $this->assertTrue(ScheduledJobs::busy());
            $this->assertSame([], app(DailyBackups::class)->runDue(CarbonImmutable::now()), 'waits for the other job');
            $this->assertSame(0, DailyBackup::count());
            $this->at('2026-12-07 21:05');
            SchedulerHeartbeat::beat();
            $this->assertNull(DailyBackups::alert(), 'waiting for another job is not «not made»');
        } finally {
            $lock->release();
        }
        $this->assertFalse(ScheduledJobs::busy());
        $this->assertNotSame([], app(DailyBackups::class)->runDue(CarbonImmutable::now()));
    }

    public function test_after_a_weekend_off_the_jobs_run_one_after_the_other_in_order(): void
    {
        $this->allOn();
        // the server off from Friday 21:00 to Monday 06:00; the first Sunday of December 2026 (the 6th) missed
        $this->at('2026-12-07 06:00');
        $this->assertNull(ScheduledJobs::waitingBefore(ScheduledJobs::CLEANUP), 'nothing starts in the working hours or the hour before');
        $this->assertFalse(PurgeTrashDaily::runOnce());

        $this->at('2026-12-07 19:00');
        $this->assertTrue(ScheduledJobs::waiting(ScheduledJobs::DAILY_BACKUP), 'Saturday\'s, Sunday\'s and Monday\'s');
        $this->assertTrue(ScheduledJobs::waiting(ScheduledJobs::RESTORE_TEST), 'Sunday\'s test, at once now (Z47)');
        $this->assertSame(ScheduledJobs::DAILY_BACKUP, ScheduledJobs::waitingBefore(ScheduledJobs::RESTORE_TEST));
        $this->assertSame(ScheduledJobs::DAILY_BACKUP, ScheduledJobs::waitingBefore(ScheduledJobs::CLEANUP));

        // the test restore and the clean-up wait while a daily backup waits
        $this->assertNull(app(RestoreTests::class)->run(CarbonImmutable::now()));
        $this->assertSame(RestoreTest::QUEUED, RestoreTest::sole()->status, 'asked for, so the page shows it waiting');
        $this->assertFalse(PurgeTrashDaily::runOnce());
        $this->assertNotSame(CarbonImmutable::now()->toDateString(), Config::getConfigValueOf('trashLastPurge'), 'left unclaimed');

        // first the daily backups
        $runs = app(DailyBackups::class)->runDue(CarbonImmutable::now());
        $this->assertNotEmpty($runs);
        $this->assertSame(DailyBackup::OK, end($runs)->status, (string) end($runs)->error);
        $this->assertFalse(ScheduledJobs::waiting(ScheduledJobs::DAILY_BACKUP));

        // the test restore still waits: tonight's full backup (19:30) is due
        $this->at('2026-12-07 19:31');
        $this->assertSame(ScheduledJobs::FULL_BACKUP, ScheduledJobs::waitingBefore(ScheduledJobs::RESTORE_TEST));
        $this->assertNull(app(RestoreTests::class)->run(CarbonImmutable::now()), 'after the full backup');

        // then the full backup
        [$b] = app(ScheduledFullBackups::class)->run(CarbonImmutable::now());
        $this->assertSame([FullBackup::OK, 'scheduled'], [$b->status, $b->kind], (string) $b->error);
        $this->assertFalse(ScheduledJobs::waiting(ScheduledJobs::FULL_BACKUP));

        // then the test restore, then the clean-up
        $this->assertSame(ScheduledJobs::RESTORE_TEST, ScheduledJobs::waitingBefore(ScheduledJobs::CLEANUP));
        $test = app(RestoreTests::class)->run(CarbonImmutable::now());
        $this->assertNotNull($test);
        $this->assertSame('catch-up', $test->kind);
        $this->assertNull(ScheduledJobs::waitingBefore(ScheduledJobs::CLEANUP));
        $this->assertTrue(PurgeTrashDaily::runOnce());
    }

    public function test_the_full_backup_waits_for_a_daily_backup_that_waits(): void
    {
        $this->allOn();
        $this->at('2026-12-07 19:45');
        // tonight's full backup is due, and so are the daily backups missed over the weekend
        $this->assertSame([], app(ScheduledFullBackups::class)->run(CarbonImmutable::now()));
        $this->assertSame(FullBackup::QUEUED, FullBackup::sole()->status, 'asked for: it waits for its turn');
        app(DailyBackups::class)->runDue(CarbonImmutable::now());
        [$b] = app(ScheduledFullBackups::class)->run(CarbonImmutable::now());
        $this->assertSame(FullBackup::OK, $b->status, (string) $b->error);
    }

    public function test_what_an_administrator_asks_for_does_not_wait_for_the_turn(): void
    {
        $this->allOn();
        $this->at('2026-12-07 19:00');
        $lock = Cache::lock(ScheduledJobs::key(), 86400);
        $this->assertTrue($lock->get());
        try {
            $this->assertNotNull(app(DailyBackups::class)->runNow(null), '«Αντίγραφο τώρα»');
            $this->assertSame(FullBackup::OK, app(FullBackups::class)->makeNow()?->status, '`backups:full --now`');
        } finally {
            $lock->release();
        }
    }

    public function test_the_clean_ups_of_the_schedule_wait_for_the_backups(): void
    {
        $this->allOn();
        $events = collect(app(Schedule::class)->events());
        $this->at('2026-12-07 19:00');
        $cleanup = $events->first(fn ($e) => $e->description === 'daily-cleanup');
        $this->assertFalse($cleanup->filtersPass($this->app), 'the clean-up of the day waits for the backups');
        $this->assertFalse(PurgeTrashDaily::runOnce(), 'and so does what it runs');
        $logs = $events->first(fn ($e) => str_contains((string) $e->command, 'logs:prune'));
        $this->assertTrue($logs->filtersPass($this->app), 'the log files are no backup\'s business');
        $lock = Cache::lock(ScheduledJobs::key(), 86400);
        $this->assertTrue($lock->get());
        try {
            $this->assertFalse($logs->filtersPass($this->app), 'but not while another job runs');
        } finally {
            $lock->release();
        }
    }

    /**
     * Z58 (owner, 2026-12-18): the hourly `daily-cleanup` returned runOnce()'s bool, and a callback that returns false is
     * a failed job to Laravel's scheduler («failed exit code 1» in the scheduler's log every hour after the day's
     * clean-up was done). Done already, or not its turn: the job itself succeeded.
     */
    public function test_the_hourly_cleanup_is_not_a_failed_job_when_there_is_nothing_to_do(): void
    {
        $this->at('2026-12-07 19:00');
        $cleanup = collect(app(Schedule::class)->events())->first(fn ($e) => $e->description === 'daily-cleanup');
        Config::updateOrCreate(['key' => 'trashLastPurge'], ['value' => now()->toDateString()]);   // done today already
        $this->assertFalse(PurgeTrashDaily::runOnce());
        $cleanup->run($this->app);
        $this->assertSame(0, $cleanup->exitCode, 'nothing to do is no failure');

        Config::where('key', 'trashLastPurge')->update(['value' => '2026-12-06']);   // today's not done yet: done now
        $cleanup->run($this->app);
        $this->assertSame(0, $cleanup->exitCode);
        $this->assertSame('2026-12-07', Config::where('key', 'trashLastPurge')->value('value'));
    }

    public function test_a_missed_test_restore_runs_as_soon_as_the_server_is_on_outside_the_working_hours(): void
    {
        $this->setting('restoreTest', '1');
        $this->setting('restoreTestSince', '2026-11-01 00:00:00');
        // the server off on Sunday the 6th and switched off at 21:00 every evening: 23:00 never comes
        $this->at('2026-12-07 10:00');
        $this->assertNull(app(RestoreTests::class)->run(CarbonImmutable::now()), 'not in the working hours');
        $this->assertSame(0, RestoreTest::count());
        $this->assertStringContainsString('γίνεται μόλις ο διακομιστής είναι ανοιχτός, εκτός του ωραρίου λειτουργίας.', RestoreTests::nextLabel());
        $this->at('2026-12-07 19:00');
        app(RestoreTests::class)->run(CarbonImmutable::now());
        $this->assertSame('catch-up', RestoreTest::sole()->kind);
    }

    public function test_two_runs_cut_off_in_a_row_say_the_server_may_be_switched_off_before_they_finish(): void
    {
        $cut = 'Διακόπηκε πριν ολοκληρωθεί (π.χ. κλείσιμο του διακομιστή).';
        $advice = 'Διακόπηκε και η προηγούμενη φορά: μήπως ο διακομιστής κλείνει ή κοιμάται πριν τελειώσει;';
        $row = fn (string $at, string $kind = 'scheduled') => FullBackup::create(['kind' => $kind, 'status' => FullBackup::FAILED,
            'requested_at' => $at, 'finished_at' => $at, 'error' => $cut]);

        $row('2026-12-07 21:00:00');
        $this->assertStringNotContainsString($advice, FullBackups::alert()['message'], 'once is not a pattern');
        $row('2026-12-08 21:00:00', 'catch-up');
        $this->assertStringContainsString($advice, FullBackups::alert()['message']);
        $row('2026-12-08 10:00:00', 'manual');
        $this->assertStringNotContainsString($advice, FullBackups::alert()['message'], 'only the scheduled ones');

        foreach (['2026-12-07', '2026-12-08'] as $day) {
            DailyBackup::create(['day' => $day, 'kind' => 'scheduled', 'status' => DailyBackup::FAILED, 'window_to' => $day.' 20:00:00',
                'started_at' => $day.' 20:00:00', 'finished_at' => $day.' 22:00:00', 'error' => $cut]);
        }
        $this->setting('dailyBackup', '1');
        $this->assertStringContainsString($advice, DailyBackups::alert()['message']);

        RestoreTest::create(['kind' => 'scheduled', 'status' => RestoreTest::FAILED, 'requested_at' => '2026-12-06 23:00:00', 'error' => 'other']);
        RestoreTest::create(['kind' => 'catch-up', 'status' => RestoreTest::FAILED, 'requested_at' => '2026-12-07 19:00:00', 'error' => $cut]);
        $this->assertStringNotContainsString($advice, RestoreTests::alert()['message'], 'the one before failed otherwise');
        RestoreTest::create(['kind' => 'catch-up', 'status' => RestoreTest::FAILED, 'requested_at' => '2026-12-08 19:00:00', 'error' => $cut]);
        $this->assertStringContainsString($advice, RestoreTests::alert()['message']);
    }
}

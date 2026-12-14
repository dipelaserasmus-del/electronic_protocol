<?php

namespace Tests\Feature;

use App\Http\Middleware\PurgeTrashDaily;
use App\Livewire\SettingsPage;
use App\Models\Config;
use App\Models\DailyBackup;
use App\Models\FullBackup;
use App\Models\Protocol;
use App\Models\RestoreTest;
use App\Services\Backups\DailyBackups;
use App\Services\Backups\RestoreTests;
use App\Services\Backups\ScheduledFullBackups;
use App\Support\SchedulerHeartbeat;
use App\Support\WorkingHours;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Livewire\Livewire;

/**
 * Z26 (owner, 2026-12-09): no scheduled job starts during the working hours (default Monday to Friday 07:00–17:00) or in
 * the hour before them; a missed full backup waits for the evening; the administrator sets the days and hours.
 */
class WorkingHoursTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.mysqldump_path' => '/usr/bin/mysqldump']);
    }

    private function at(string $when): CarbonImmutable
    {
        $this->travelTo($t = CarbonImmutable::parse($when));

        return $t;
    }

    public function test_the_defaults_are_monday_to_friday_seven_to_five_with_an_hour_before(): void
    {
        $this->assertSame([1, 2, 3, 4, 5], WorkingHours::days());
        $this->assertSame('Δευτέρα–Παρασκευή 07:00–17:00', WorkingHours::label());
        // 2026-12-07 is a Monday
        $this->assertFalse(WorkingHours::holds(CarbonImmutable::parse('2026-12-07 05:59')));
        $this->assertTrue(WorkingHours::holds(CarbonImmutable::parse('2026-12-07 06:00')), 'the hour before');
        $this->assertTrue(WorkingHours::holds(CarbonImmutable::parse('2026-12-07 16:59')));
        $this->assertFalse(WorkingHours::holds(CarbonImmutable::parse('2026-12-07 17:00')));
        $this->assertFalse(WorkingHours::holds(CarbonImmutable::parse('2026-12-12 10:00')), 'Saturday');
        $this->assertFalse(WorkingHours::holds(CarbonImmutable::parse('2026-12-13 10:00')), 'Sunday');
        $this->assertSame('2026-12-07 17:00', WorkingHours::nextFree(CarbonImmutable::parse('2026-12-07 08:20'))->format('Y-m-d H:i'));
        $this->assertSame('2026-12-07 21:00', WorkingHours::nextFree(CarbonImmutable::parse('2026-12-07 21:00'))->format('Y-m-d H:i'));
    }

    public function test_other_days_and_hours_none_and_hours_past_midnight(): void
    {
        $this->setting('workDays', '1,3');
        $this->setting('workStart', '09:00');
        $this->setting('workEnd', '13:30');
        $this->assertSame('Δευτέρα, Τετάρτη 09:00–13:30', WorkingHours::label());
        $this->assertTrue(WorkingHours::holds(CarbonImmutable::parse('2026-12-09 08:00')), 'Wednesday, the hour before');
        $this->assertFalse(WorkingHours::holds(CarbonImmutable::parse('2026-12-08 10:00')), 'Tuesday');
        $this->assertFalse(WorkingHours::holds(CarbonImmutable::parse('2026-12-09 13:30')));

        $this->setting('workDays', '5');
        $this->setting('workStart', '22:00');
        $this->setting('workEnd', '06:00');
        $this->assertTrue(WorkingHours::holds(CarbonImmutable::parse('2026-12-12 03:00')), 'Friday night into Saturday');
        $this->assertTrue(WorkingHours::holds(CarbonImmutable::parse('2026-12-11 21:00')), 'the hour before');
        $this->assertFalse(WorkingHours::holds(CarbonImmutable::parse('2026-12-12 06:00')));

        $this->setting('workDays', '');
        $this->assertNull(WorkingHours::label());
        $this->assertFalse(WorkingHours::holds(CarbonImmutable::parse('2026-12-07 10:00')), 'no working hours');
    }

    public function test_a_full_backup_missed_overnight_waits_for_the_evening_not_the_morning(): void
    {
        $this->setting('fullBackup', '1');
        $this->setting('fullBackupSince', '2026-12-04 09:00:00');
        Protocol::factory()->create();
        SchedulerHeartbeat::beat();
        // off from Friday afternoon to Monday morning: Saturday's and Sunday's 21:00 missed
        $this->at('2026-12-07 08:15');
        $this->assertSame([], app(ScheduledFullBackups::class)->run(CarbonImmutable::now()), 'not in the working hours');
        $this->assertNull(ScheduledFullBackups::alert(), 'waiting is not «not made»: the scheduler runs');
        $this->at('2026-12-07 17:00');
        $this->assertSame([], app(ScheduledFullBackups::class)->run(CarbonImmutable::now()), 'tonight\'s comes within 12 hours');
        $this->assertSame(0, FullBackup::count());
        $this->at('2026-12-07 21:00');
        [$b] = app(ScheduledFullBackups::class)->run(CarbonImmutable::now());
        $this->assertSame([FullBackup::OK, 'scheduled'], [$b->status, $b->kind], (string) $b->error);
        $this->assertSame(1, FullBackup::count(), 'one backup that evening, not two');
    }

    public function test_a_full_backup_missed_with_the_server_back_at_night_is_made_at_once(): void
    {
        $this->setting('fullBackup', '1');
        $this->setting('fullBackupSince', '2026-12-04 09:00:00');
        Protocol::factory()->create();
        $this->at('2026-12-07 23:30');   // the server back on after 21:00: the next one is tomorrow evening
        [$b] = app(ScheduledFullBackups::class)->run(CarbonImmutable::now());
        $this->assertSame([FullBackup::OK, 'catch-up'], [$b->status, $b->kind], (string) $b->error);
    }

    public function test_a_full_backup_time_inside_the_working_hours_waits_for_their_end(): void
    {
        $this->setting('fullBackup', '1');
        $this->setting('fullBackupTime', '13:00');
        $this->setting('fullBackupSince', '2026-12-04 09:00:00');
        Protocol::factory()->create();
        $this->at('2026-12-07 13:00');
        $this->assertSame([], app(ScheduledFullBackups::class)->run(CarbonImmutable::now()));
        $this->at('2026-12-07 17:00');
        [$b] = app(ScheduledFullBackups::class)->run(CarbonImmutable::now());
        $this->assertSame(FullBackup::OK, $b->status, (string) $b->error);
        $this->assertSame('2026-12-07 13:00', ScheduledFullBackups::coveredAt($b)->format('Y-m-d H:i'));
    }

    /**
     * Z48 (Codex review R01): hours that end within 12 hours before a backup time inside them (every day 11:00–00:30,
     * the backup at 12:00). The free night always had the next 12:00 within 12 hours, which is itself held: each missed
     * backup waited for the next, none was ever made, and the banner said nothing while the scheduler ran.
     */
    public function test_a_backup_time_inside_hours_that_end_late_is_made_up_when_they_end_and_told_until_then(): void
    {
        $this->setting('workDays', '1,2,3,4,5,6,7');
        $this->setting('workStart', '11:00');
        $this->setting('workEnd', '00:30');
        $this->setting('fullBackup', '1');
        $this->setting('fullBackupTime', '12:00');
        $this->setting('fullBackupSince', '2026-12-04 09:00:00');
        Protocol::factory()->create();

        $this->at('2026-12-07 12:00');
        $this->assertSame([], app(ScheduledFullBackups::class)->run(CarbonImmutable::now()), 'in the working hours');
        $this->at('2026-12-08 00:30');
        $this->assertFalse(ScheduledFullBackups::leftToNext(CarbonImmutable::now()), 'the next 12:00 is held too: it does not cover this one');
        SchedulerHeartbeat::beat();
        $this->assertNotNull(ScheduledFullBackups::alert(), 'not asked for although the hours ended: told, though the scheduler runs');
        [$b] = app(ScheduledFullBackups::class)->run(CarbonImmutable::now());
        $this->assertSame([FullBackup::OK, 'catch-up'], [$b->status, $b->kind], (string) $b->error);
        $this->assertSame('2026-12-07 12:00', ScheduledFullBackups::coveredAt($b)->format('Y-m-d H:i'));
        $this->assertNull(ScheduledFullBackups::alert());

        $this->at('2026-12-08 09:00');
        $this->assertSame([], app(ScheduledFullBackups::class)->run(CarbonImmutable::now()), 'one a day: 2026-12-07 12:00 is covered');
        $this->at('2026-12-09 00:30');
        [$b] = app(ScheduledFullBackups::class)->run(CarbonImmutable::now());
        $this->assertSame('2026-12-08 12:00', ScheduledFullBackups::coveredAt($b)->format('Y-m-d H:i'), 'and the next night the next one');
        $this->assertSame(2, FullBackup::count());
    }

    /**
     * Z51 (Codex review R05): the working hours stopped only new requests. A scheduled backup asked for just before them
     * (and kept waiting by a busy lock) started inside them; now it waits for their end. An administrator's does not.
     */
    public function test_a_scheduled_backup_waiting_when_the_working_hours_begin_waits_for_their_end(): void
    {
        Protocol::factory()->create();
        $this->at('2026-12-07 05:59');   // Monday, one minute before the hour before 07:00
        $scheduled = app(\App\Services\Backups\FullBackups::class)->request(null, 'catch-up', CarbonImmutable::parse('2026-12-06 21:00'));
        $this->assertNotNull($scheduled);

        $this->at('2026-12-07 06:30');   // the lock was busy until now
        $this->assertSame([], app(\App\Services\Backups\FullBackups::class)->work(), 'not in the working hours');
        $this->assertSame(FullBackup::QUEUED, $scheduled->fresh()->status);

        // «Πλήρες αντίγραφο τώρα» on the page: not greyed out, and asked for (Codex review of Z51: the page checked any waiting row)
        Livewire::actingAs($this->admin())->test(\App\Livewire\BackupPage::class)
            ->assertViewHas('fullBlocked', false)->call('requestFull')->assertDispatched('toast', type: 'success');
        [$manual] = app(\App\Services\Backups\FullBackups::class)->work();
        $this->assertNotNull($manual, 'an administrator\'s is not refused for the one that waits');
        $this->assertSame([FullBackup::OK, 'manual'], [$manual->status, $manual->kind], (string) $manual->error);
        $this->assertSame(FullBackup::QUEUED, $scheduled->fresh()->status, 'and it did not take the waiting one along');

        $this->at('2026-12-07 17:00');
        app(\App\Services\Backups\FullBackups::class)->work();
        $this->assertSame(FullBackup::OK, $scheduled->fresh()->status, 'made once the working hours end');
        $this->assertSame(2, FullBackup::count());
    }

    public function test_a_scheduled_test_restore_waiting_when_the_working_hours_begin_waits_for_their_end(): void
    {
        $this->at('2026-12-07 05:59');
        $test = app(RestoreTests::class)->request(null, 'catch-up', CarbonImmutable::parse('2026-12-06 23:00'));
        $this->assertNotNull($test);
        $this->at('2026-12-07 06:30');
        $this->assertNull(app(RestoreTests::class)->work());
        $this->assertSame(RestoreTest::QUEUED, $test->fresh()->status);
        Livewire::actingAs($this->admin())->test(\App\Livewire\BackupPage::class)->assertViewHas('testBlocked', false);
        $this->assertNotNull(app(RestoreTests::class)->request(null, 'manual'), 'an administrator\'s may be asked for meanwhile');
        Livewire::actingAs($this->admin())->test(\App\Livewire\BackupPage::class)->assertViewHas('testBlocked', true)
            ->assertViewHas('fullBlocked', true);   // the administrator's waits to start: as before
        $this->assertNull(app(RestoreTests::class)->request(null, 'catch-up'), 'a second scheduled one is not');
    }

    public function test_with_no_working_hours_a_missed_backup_is_made_when_the_server_is_on_as_before(): void
    {
        $this->setting('workDays', '');
        $this->setting('fullBackup', '1');
        $this->setting('fullBackupSince', '2026-12-04 09:00:00');
        Protocol::factory()->create();
        $this->at('2026-12-07 08:15');   // tonight's is more than 12 hours away
        [$b] = app(ScheduledFullBackups::class)->run(CarbonImmutable::now());
        $this->assertSame('catch-up', $b->kind);
    }

    public function test_a_daily_backup_missed_overnight_is_made_when_the_working_hours_end(): void
    {
        $this->setting('dailyBackup', '1');
        $this->setting('dailyBackupSince', '2026-12-04 08:00:00');
        SchedulerHeartbeat::beat();
        Protocol::factory()->create();
        $this->at('2026-12-07 09:00');
        $this->assertSame([], app(DailyBackups::class)->runDue(CarbonImmutable::now()));
        $this->assertNull(DailyBackups::alert(), 'waiting is not «not made»');
        $this->at('2026-12-07 17:00');
        $runs = app(DailyBackups::class)->runDue(CarbonImmutable::now());
        $this->assertNotEmpty($runs);
        $this->assertSame(DailyBackup::OK, end($runs)->status, (string) end($runs)->error);
    }

    public function test_without_the_scheduler_a_backup_not_made_is_still_told(): void
    {
        $this->setting('dailyBackup', '1');
        $this->setting('dailyBackupSince', '2026-12-04 08:00:00');
        $this->at('2026-12-07 09:00');
        $this->assertNotNull(DailyBackups::alert(), 'no heartbeat: the scheduler is not running');
    }

    public function test_a_test_restore_missed_waits_for_the_working_hours_to_end(): void
    {
        $this->setting('restoreTest', '1');
        $this->setting('restoreTestSince', '2026-11-01 00:00:00');
        $this->setting('restoreTestTime', '12:00');
        // the first Sunday of December 2026 is the 6th; the server was off; Monday at 12:00 is in the working hours
        $this->at('2026-12-07 12:00');
        app(RestoreTests::class)->run(CarbonImmutable::now());
        $this->assertSame(0, RestoreTest::count());
        $this->at('2026-12-07 17:00');
        app(RestoreTests::class)->run(CarbonImmutable::now());
        $this->assertSame('catch-up', RestoreTest::first()?->kind);
    }

    public function test_the_clean_ups_wait_and_run_once_a_day_after_the_working_hours(): void
    {
        Config::setConfigValueOf('trashLastPurge', '2026-12-06');
        $this->at('2026-12-07 10:00');
        $this->assertFalse(PurgeTrashDaily::runOnce(), 'not during the working hours');
        $this->assertSame('2026-12-06', Config::getConfigValueOf('trashLastPurge'), 'the day left unclaimed');
        $this->at('2026-12-07 17:30');
        $this->assertTrue(PurgeTrashDaily::runOnce());
        $this->assertFalse(PurgeTrashDaily::runOnce(), 'once a day');

        $events = collect(app(Schedule::class)->events());
        $cleanup = $events->first(fn ($e) => $e->description === 'daily-cleanup');
        $this->assertNotNull($cleanup, 'the hourly clean-up of the day');
        $logs = $events->first(fn ($e) => str_contains((string) $e->command, 'logs:prune'));
        foreach (['daily-cleanup' => $cleanup, 'logs:prune' => $logs] as $name => $event) {
            $this->at('2026-12-07 10:00');
            $this->assertFalse($event->filtersPass($this->app), $name.' waits in the working hours');
            $this->at('2026-12-07 23:00');
            $this->assertTrue($event->filtersPass($this->app), $name.' runs after them');
        }
    }

    public function test_the_scheduler_has_one_way_to_the_clean_up_of_the_day(): void
    {
        // Z53 (Codex review R07): `attachments:purge-trash` and `audit:purge` were also scheduled at midnight, a second
        // path next to `daily-cleanup` the same night; they stay as commands for running by hand
        $events = collect(app(Schedule::class)->events());
        foreach (['attachments:purge-trash', 'audit:purge'] as $command) {
            $this->assertNull($events->first(fn ($e) => str_contains((string) $e->command, $command)), $command.' not scheduled');
            $this->assertArrayHasKey($command, \Illuminate\Support\Facades\Artisan::all(), $command.' still there by hand');
        }
        $this->assertSame(1, $events->filter(fn ($e) => $e->description === 'daily-cleanup')->count());
    }

    public function test_the_administrator_sets_the_days_and_hours_with_an_explanation(): void
    {
        $page = Livewire::actingAs($this->admin())->test(SettingsPage::class, ['section' => 'backups'])
            ->assertSee('Ωράριο λειτουργίας')
            ->assertSee('Τι είναι το ωράριο λειτουργίας.')
            ->assertSee('Προεπιλογή: Δευτέρα έως Παρασκευή, 07:00–17:00.')
            ->assertSet('values.workDays', '1,2,3,4,5')
            ->assertSet('values.workStart', '07:00')
            ->assertSet('values.workEnd', '17:00');

        $page->set('values.workDays', '1,2,3,4,5,6')->set('values.workEnd', '15:00')->call('save')->assertHasNoErrors();
        $this->assertSame([1, 2, 3, 4, 5, 6], WorkingHours::days());
        $this->assertSame('15:00', WorkingHours::end());

        $page->set('values.workEnd', '07:00')->call('save')->assertHasErrors('values.workEnd');
        $page->set('values.workEnd', '15:00')->set('values.workDays', '8')->call('save')->assertHasErrors('values.workDays');
        $page->set('values.workDays', '')->call('save')->assertHasNoErrors();
        $this->assertSame([], WorkingHours::days(), 'no day: no working hours');
    }
}

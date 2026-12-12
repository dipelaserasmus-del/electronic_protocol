<?php

namespace Tests\Feature;

use App\Models\Config;
use App\Support\SchemaGate;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Z25: the owner's logs held ~1,100 stack traces in 17 hours: `archive:packages` ran every minute on new code before
 * `migrate` (a missing table). The scheduled jobs that use the database now ask SchemaGate first: skipped while a
 * migration is pending or the database is out of reach, one warning an hour, running again once migrated.
 */
class SchemaGateTest extends FeatureTestCase
{
    private ?string $extra = null;

    /** the jobs that use the database: each must be skipped while the gate is closed */
    private const GUARDED = ['attachments:purge-trash', 'audit:purge', 'backups:daily', 'backups:full', 'archive:packages', 'archive:detach', 'inbox:sync', 'receipts:retry'];

    protected function setUp(): void
    {
        parent::setUp();
        // Z26: a Saturday, outside the working hours, so the clean-ups' own rule does not hide this one
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-12 10:00'));
        SchemaGate::reset();
        Cache::forget(SchemaGate::warnKey());
        // R5zj: a job of a feature that is off by default
        $this->setting('inboxPreload', '1');
        $this->setting('defaultImapEmail', 'default');
        // R5zl: a job that runs only while a receipt waits
        \App\Services\Mail\ReceiptRetries::add(\App\Models\Protocol::factory()->number(1)->create(), 'sender@example.test', null, null);
    }

    protected function tearDown(): void
    {
        if ($this->extra !== null) {
            array_map('unlink', glob($this->extra.'/*') ?: []);
            @rmdir($this->extra);
        }
        SchemaGate::reset();
        parent::tearDown();
    }

    /** a migration the database has not run, as after `git pull` (a folder of its own, given to the migrator) */
    private function pendingMigration(): string
    {
        $this->extra = sys_get_temp_dir().'/z25-migrations-'.uniqid();
        mkdir($this->extra);
        file_put_contents($this->extra.'/2099_01_01_000001_z25_not_run_yet.php',
            "<?php\nreturn new class extends Illuminate\\Database\\Migrations\\Migration { public function up(): void {} };\n");
        app('migrator')->path($this->extra);
        SchemaGate::reset();

        return '2099_01_01_000001_z25_not_run_yet';
    }

    /** @return array<string, \Illuminate\Console\Scheduling\Event> command name => its scheduled event */
    private function events(): array
    {
        $out = [];
        foreach (app(Schedule::class)->events() as $event) {
            $name = preg_match("/artisan'? ([\\w:-]+)/", (string) $event->command, $m) ? $m[1] : (string) $event->description;
            $out[$name] = $event;
        }

        return $out;
    }

    public function test_a_migrated_database_is_ready_and_every_job_runs(): void
    {
        $this->assertSame([], SchemaGate::pendingMigrations());
        $this->assertTrue(SchemaGate::ready());
        $events = $this->events();
        foreach (self::GUARDED as $name) {
            $this->assertArrayHasKey($name, $events, "$name is scheduled");
            $this->assertTrue($events[$name]->filtersPass($this->app), "$name runs on a migrated database");
        }
    }

    public function test_a_pending_migration_skips_the_database_jobs_with_one_warning_an_hour(): void
    {
        $name = $this->pendingMigration();
        Log::spy();

        $this->assertSame([$name], SchemaGate::pendingMigrations());
        $events = $this->events();
        foreach (self::GUARDED as $job) {
            $this->assertFalse($events[$job]->filtersPass($this->app), "$job is skipped while a migration is pending");
        }
        // the heartbeat (the scheduler is alive) and the logs' retention (files only) still run
        $this->assertTrue($events['scheduler-heartbeat']->filtersPass($this->app));
        $this->assertTrue($events['logs:prune']->filtersPass($this->app));

        // the next minutes are new processes: still one warning within the hour
        SchemaGate::reset();
        $this->assertFalse(SchemaGate::ready());
        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context) => str_contains($message, 'migrations pending')
            && str_contains($message, 'migrate --force') && $context['pending'] === [$name] && $context['pending_count'] === 1);
        Log::shouldNotHaveReceived('error');

        // an hour later: once more
        Cache::forget(SchemaGate::warnKey());
        SchemaGate::reset();
        $this->assertFalse(SchemaGate::ready());
        Log::shouldHaveReceived('warning')->twice();
    }

    /** found on the dev stack (Z25): a cache it cannot write must not turn the hourly warning into one per job */
    public function test_a_cache_it_cannot_write_still_warns_once_a_minute_not_once_a_job(): void
    {
        $this->pendingMigration();
        Log::spy();
        Cache::shouldReceive('add')->andThrow(new \ErrorException('file_put_contents(…): Failed to open stream'));
        foreach (range(1, 5) as $job) {
            $this->assertFalse(SchemaGate::ready());
        }
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_after_migrate_the_jobs_run_again_by_themselves(): void
    {
        $this->pendingMigration();
        $this->assertFalse(SchemaGate::ready());
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        // MigrationsEnded forgets the process's answer
        $this->assertTrue(SchemaGate::ready());
        $this->assertTrue($this->events()['archive:packages']->filtersPass($this->app));
        \Illuminate\Support\Facades\DB::table('migrations')->where('migration', '2099_01_01_000001_z25_not_run_yet')->delete();
    }

    public function test_no_database_to_reach_closes_the_gate_and_says_why(): void
    {
        $default = config('database.default');
        config(['database.connections.z25_unreachable' => array_merge(config("database.connections.$default"), ['host' => '127.0.0.1', 'port' => 1])]);
        config(['database.default' => 'z25_unreachable']);
        Log::spy();
        try {
            $this->assertFalse(SchemaGate::ready());
            $this->assertStringStartsWith('database unavailable', (string) SchemaGate::state()['reason']);
        } finally {
            config(['database.default' => $default]);
            \Illuminate\Support\Facades\DB::purge('z25_unreachable');
        }
        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message) => str_contains($message, 'database unavailable'));
    }

    public function test_the_first_request_clean_up_waits_for_migrate_without_claiming_the_day(): void
    {
        Config::setConfigValueOf('trashLastPurge', '2000-01-01');
        $this->pendingMigration();
        Log::spy();
        $middleware = new \App\Http\Middleware\PurgeTrashDaily;
        $request = Request::create('/');
        $request->setUserResolver(fn () => $this->admin());
        $middleware->terminate($request, response(''));

        $this->assertSame('2000-01-01', Config::where('key', 'trashLastPurge')->value('value'), 'the day is left for the first request after migrate');
        Log::shouldNotHaveReceived('error');

        SchemaGate::reset();
        app('migrator')->getRepository()->log('2099_01_01_000001_z25_not_run_yet', 99);
        $middleware->terminate($request, response(''));
        $this->assertSame(now()->toDateString(), Config::where('key', 'trashLastPurge')->value('value'));
    }

    public function test_the_boot_writes_no_error_while_the_database_is_starting(): void
    {
        // the owner's log: «Connection refused» from every request and scheduler minute while MySQL started
        $default = config('database.default');
        config(['database.connections.z25_unreachable' => array_merge(config("database.connections.$default"), ['host' => '127.0.0.1', 'port' => 1])]);
        config(['database.default' => 'z25_unreachable']);
        \Illuminate\Support\Facades\Exceptions::fake();
        Log::spy();
        try {
            (new \App\Providers\AppServiceProvider($this->app))->boot();
        } finally {
            config(['database.default' => $default]);
            \Illuminate\Support\Facades\DB::purge('z25_unreachable');
        }
        \Illuminate\Support\Facades\Exceptions::assertNothingReported();
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_the_boot_still_reports_a_failure_on_a_database_that_is_up_to_date(): void
    {
        \Illuminate\Support\Facades\Exceptions::fake();
        $this->assertTrue(SchemaGate::ready());
        // a fault that is not the database's state: still an error in the log
        \Illuminate\Support\Facades\View::partialMock()->shouldReceive('share')->with('ipiresiasName', \Mockery::any())
            ->andThrow(new \RuntimeException('Z25 boom'));
        (new \App\Providers\AppServiceProvider($this->app))->boot();
        \Illuminate\Support\Facades\Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'Z25 boom');
    }

    /** review of Z25: the heartbeat beats while the gate holds the jobs back: the pages must not say «starts within a minute» */
    public function test_the_backups_and_old_years_pages_say_the_jobs_wait_for_the_database(): void
    {
        $admin = $this->admin();
        \App\Support\SchedulerHeartbeat::beat();
        $this->assertNull(\App\Support\SchedulerHeartbeat::paused());
        \Livewire\Livewire::actingAs($admin)->test(\App\Livewire\BackupPage::class)->call('requestFull')
            ->assertSee('ξεκινά μέσα σε ένα λεπτό')->assertDontSee('έχουν σταματήσει προσωρινά');

        $this->pendingMigration();
        \App\Support\SchedulerHeartbeat::beat();   // the next minute's heartbeat sees the gate closed
        $this->assertSame('migrations', \App\Support\SchedulerHeartbeat::paused());
        \Livewire\Livewire::actingAs($admin)->test(\App\Livewire\BackupPage::class)
            ->assertSee('Οι προγραμματισμένες εργασίες έχουν σταματήσει προσωρινά')
            ->assertSee('η εφαρμογή ενημερώθηκε, αλλά η βάση δεδομένων όχι ακόμη')
            ->assertSee('δεν ξεκινά ακόμη: εκκρεμεί η ενημέρωση της βάσης δεδομένων')->assertDontSee('ξεκινά μέσα σε ένα λεπτό')
            ->assertDontSee('Η υπηρεσία «scheduler» δεν λειτουργεί')->assertSeeHtml('wire:poll');
        \Livewire\Livewire::actingAs($admin)->test(\App\Livewire\OldYearsPage::class)
            ->assertSee('Οι προγραμματισμένες εργασίες έχουν σταματήσει προσωρινά')->assertSeeHtml('wire:poll.15s');

        // migrated: the next heartbeat clears it
        app('migrator')->getRepository()->log('2099_01_01_000001_z25_not_run_yet', 99);
        SchemaGate::reset();
        \App\Support\SchedulerHeartbeat::beat();
        $this->assertNull(\App\Support\SchedulerHeartbeat::paused());
        \Livewire\Livewire::actingAs($admin)->test(\App\Livewire\BackupPage::class)
            ->assertDontSee('έχουν σταματήσει προσωρινά')->assertSee('ξεκινά μέσα σε ένα λεπτό');
    }
}

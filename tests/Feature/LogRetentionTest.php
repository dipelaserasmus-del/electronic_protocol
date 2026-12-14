<?php

namespace Tests\Feature;

use App\Services\Logs\LogRetention;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

/**
 * Z25: the log files' retention policy: 30 days (owner, 2026-12-08). One file a day (`daily`, also behind the old
 * `stack` value), LOG_DAILY_DAYS=30 in every template, and `logs:prune` daily for what Monolog's own pruning misses (the
 * old single laravel.log, a day with no new entry). The tests write no log at all.
 */
class LogRetentionTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/z25-logs-'.uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*') ?: []);
        rmdir($this->dir);
        parent::tearDown();
    }

    private function touchFile(string $name, ?CarbonImmutable $mtime = null): void
    {
        file_put_contents("$this->dir/$name", "[2026-01-01 00:00:00] development.ERROR: x\n");
        if ($mtime) {
            touch("$this->dir/$name", $mtime->getTimestamp());
        }
    }

    public function test_files_older_than_the_kept_days_are_deleted_and_nothing_else(): void
    {
        $now = CarbonImmutable::parse('2026-12-31 03:17:00');
        $this->touchFile('laravel-2026-12-31.log');
        $this->touchFile('laravel-2026-12-01.log');   // 30 days ago: kept
        $this->touchFile('laravel-2026-11-30.log');   // 31: deleted
        $this->touchFile('laravel-2025-06-01.log');
        $this->touchFile('laravel.log', $now->subDays(31));   // the old single file, untouched for longer: deleted
        $this->touchFile('other.log', $now->subYears(2));     // not the application's log: never touched
        $this->touchFile('laravel-2020-01-01.log.gz', $now->subYears(2));
        mkdir("$this->dir/laravel-2020-01-02.log");

        $deleted = (new LogRetention($this->dir))->prune(30, $now);

        $this->assertSame(['laravel-2025-06-01.log', 'laravel-2026-11-30.log', 'laravel.log'], $deleted);
        $left = array_values(array_diff(scandir($this->dir), ['.', '..']));
        sort($left);
        $this->assertSame(['laravel-2020-01-01.log.gz', 'laravel-2020-01-02.log', 'laravel-2026-12-01.log', 'laravel-2026-12-31.log', 'other.log'], $left);
        rmdir("$this->dir/laravel-2020-01-02.log");
    }

    public function test_the_old_single_file_stays_while_it_still_has_recent_entries(): void
    {
        $now = CarbonImmutable::parse('2026-12-31 03:17:00');
        $this->touchFile('laravel.log', $now->subDays(29));
        $this->assertSame([], (new LogRetention($this->dir))->prune(30, $now));
        $this->assertFileExists("$this->dir/laravel.log");
    }

    public function test_the_policy_is_30_days_and_one_file_a_day_by_default(): void
    {
        $this->assertSame(30, LogRetention::days());
        $logging = require base_path('config/logging.php');
        $this->assertSame(['daily'], $logging['channels']['stack']['channels'], 'a copy whose .env still says `stack` keeps 30 days too');
        $this->assertSame(30, $logging['channels']['daily']['days']);
        foreach (['.env.example', '.env.development.example', '.env.real.example'] as $template) {
            $env = (string) file_get_contents(base_path($template));
            $this->assertMatchesRegularExpression('/^LOG_CHANNEL=daily$/m', $env, $template);
            $this->assertMatchesRegularExpression('/^LOG_DAILY_DAYS=30$/m', $env, $template);
        }
        // the tests' errors stayed out of the log the development copy's log viewer shows
        $this->assertMatchesRegularExpression('/^LOG_CHANNEL=null$/m', (string) file_get_contents(base_path('.env.testing')));
        // (env() reads «null» as null; under PHPUnit the log manager then takes the `null` channel: nothing is written)
        $handlers = app('log')->driver()->getLogger()->getHandlers();
        $this->assertCount(1, $handlers);
        $this->assertInstanceOf(\Monolog\Handler\NullHandler::class, $handlers[0]);
    }

    /** Z47: every hour at :17, no longer only at 03:17, which a server switched off at night never reached */
    public function test_logs_prune_is_scheduled_hourly_and_prunes_the_application_logs(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'logs:prune'));
        $this->assertNotNull($event, 'logs:prune is scheduled');
        $this->assertSame('17 * * * *', $event->expression);

        $this->touchFile('laravel-2000-01-01.log');
        $this->app->instance(LogRetention::class, new LogRetention($this->dir));
        $this->artisan('logs:prune')->expectsOutputToContain('laravel-2000-01-01.log')->assertSuccessful();
        $this->assertFileDoesNotExist("$this->dir/laravel-2000-01-01.log");
    }

    /** review of Z25: a day's file made by a root `artisan` must stay writable for www-data (PHP-FPM, the scheduler) */
    public function test_the_log_files_are_created_writable_for_every_process(): void
    {
        $logging = require base_path('config/logging.php');
        $this->assertSame(0666, $logging['channels']['daily']['permission']);
        $this->assertSame(0666, $logging['channels']['single']['permission']);

        $logger = app('log')->build(array_merge($logging['channels']['daily'], ['path' => "$this->dir/laravel.log"]));
        $logger->warning('Z25');
        $file = "$this->dir/laravel-".now()->format('Y-m-d').'.log';
        $this->assertFileExists($file);
        $this->assertSame('0666', substr(sprintf('%o', fileperms($file)), -4));
    }

    /** review of Z25: an empty or 0 LOG_DAILY_DAYS is the policy's 30 days, never Monolog's «keep everything» */
    public function test_an_empty_or_zero_days_value_is_30(): void
    {
        foreach (['', '0'] as $value) {
            $_ENV['LOG_DAILY_DAYS'] = $_SERVER['LOG_DAILY_DAYS'] = $value;
            try {
                $logging = require base_path('config/logging.php');
            } finally {
                unset($_ENV['LOG_DAILY_DAYS'], $_SERVER['LOG_DAILY_DAYS']);
            }
            $this->assertSame(30, $logging['channels']['daily']['days'], "LOG_DAILY_DAYS='$value'");
        }
        $_ENV['LOG_DAILY_DAYS'] = $_SERVER['LOG_DAILY_DAYS'] = '45';
        try {
            $this->assertSame(45, (require base_path('config/logging.php'))['channels']['daily']['days']);
        } finally {
            unset($_ENV['LOG_DAILY_DAYS'], $_SERVER['LOG_DAILY_DAYS']);
        }
    }

    /** Z25, question 14 (owner: «yes, cap it»): each container's own output is capped, the oldest file dropped first */
    public function test_every_container_caps_its_own_output(): void
    {
        $compose = (string) file_get_contents(base_path('docker-compose.yml'));
        $this->assertMatchesRegularExpression('/^x-logging: &logging\n  driver: json-file\n  options:\n    max-size: "10m"\n    max-file: "5"$/m', $compose);
        preg_match_all('/^  ([a-z]+):\n(?:    .*\n)*?    logging: \*logging$/m', $compose, $m);
        $this->assertSame(['app', 'scheduler', 'db', 'nginx'], $m[1]);
    }
}

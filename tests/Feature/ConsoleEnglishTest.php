<?php

namespace Tests\Feature;

use App\Models\FullBackup;
use App\Services\Backups\BackupKey;
use App\Services\Backups\FullBackupExport;
use App\Services\Backups\FullRestores;
use App\Services\Backups\RestoreTests;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Cache;

/**
 * P17 (owner, the update rehearsal 2026-12-14): everything ops.sh and dev.sh print is English, also what the artisan
 * commands they call print (the application's pages, e-mails and stored data stay Greek). A Greek screen label the
 * operator must find stays Greek, always in «…»; the names of the applications and the folder codes (Φ.12) too.
 */
class ConsoleEnglishTest extends FeatureTestCase
{
    /** Greek that may stay in a console text: «labels», the applications' names, folder codes */
    private static function greekLeft(string $text): string
    {
        $text = preg_replace(['/«[^»]*»/u', '/Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ|ΘΗΣΕΑΣ|ΑΡΙΑΔΝΗ/u', '/Φ\.?\d+/u'], '', $text);

        return preg_match('/[\x{0370}-\x{03FF}\x{1F00}-\x{1FFF}]+[^\n]*/u', (string) $text, $m) ? $m[0] : '';
    }

    /** @return list<string> the artisan commands ops.sh and dev.sh run */
    private static function commandsTheScriptsRun(): array
    {
        $names = [];
        foreach (['ops.sh', 'dev.sh'] as $script) {
            preg_match_all('/\b(?:artisan|artisan_www|php artisan)\s+([a-z][a-z0-9-]*(?::[a-z0-9-]+)?)/', (string) file_get_contents(base_path($script)), $m);
            $names = array_merge($names, $m[1]);
        }

        return array_values(array_unique($names));
    }

    public function test_the_commands_ops_sh_and_dev_sh_run_print_english(): void
    {
        $names = self::commandsTheScriptsRun();
        foreach (['backups:full', 'backups:keep-records', 'backups:key', 'backups:restore', 'backups:restore-test', 'backups:export',
            'archive:detach', 'migrate:adopt-legacy', 'attachments:import', 'attachments:fill-metadata', 'folders:glossary',
            'stamp:import', 'stamp:old', 'legacy:export'] as $expected) {
            $this->assertContains($expected, $names, 'found in the scripts');
        }
        $this->assertGreaterThanOrEqual(13, $this->assertCommandsEnglish($names));
    }

    /** P18 (owner, 2026-12-14): the scheduler's jobs (their output is in the scheduler's log) and users:reset-2fa too */
    public function test_the_scheduled_commands_and_users_reset_2fa_print_english(): void
    {
        $names = ['users:reset-2fa'];
        foreach (app(\Illuminate\Console\Scheduling\Schedule::class)->events() as $event) {
            if (preg_match("/artisan'?\\s+'?([a-z][a-z0-9-]*:[a-z0-9-]+)/", (string) $event->command, $m)) {
                $names[] = $m[1];
            }
        }
        foreach (['attachments:purge-trash', 'audit:purge', 'backups:daily', 'backups:full', 'archive:packages', 'archive:detach',
            'inbox:sync', 'receipts:retry', 'logs:prune'] as $expected) {
            $this->assertContains($expected, $names, 'scheduled');
        }
        $this->assertSame(9, $this->assertCommandsEnglish(array_values(array_unique($names))), 'audit:purge is a closure: below');

        // the closure commands of routes/console.php
        foreach (file(base_path('routes/console.php')) as $i => $line) {
            if (! preg_match('#^\s*(//|\*|/\*)#', $line)) {
                $this->assertSame('', self::greekLeft(preg_replace('#\s//\s.*$#u', '', $line)), 'routes/console.php:'.($i + 1));
            }
        }
        $this->artisan('audit:purge')->expectsOutputToContain('Audit log entries removed: ')->assertSuccessful();
        $this->artisan('logs:prune')->expectsOutputToContain('Log files deleted')->assertSuccessful();
        $this->artisan('users:reset-2fa')->expectsOutput('Give the username, or --all for everyone.')->assertFailed();
        $this->artisan('users:reset-2fa', ['username' => 'nobody'])->expectsOutput('No user has this username.')->assertFailed();
    }

    /** @param  list<string>  $names @return int how many of the application's own commands were read */
    private function assertCommandsEnglish(array $names): int
    {
        $commands = app(Kernel::class)->all();
        $checked = 0;
        foreach ($names as $name) {
            $command = $commands[$name] ?? null;
            if ($command === null || ! str_starts_with(get_class($command), 'App\\')) {
                continue;   // Laravel's own (migrate, up, down, about, tinker…): English already; closures: see above
            }
            $file = (new \ReflectionClass($command))->getFileName();
            foreach (token_get_all((string) file_get_contents($file)) as $token) {
                if (is_array($token) && in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
                    $this->assertSame('', self::greekLeft($token[1]), "$name ($file, line {$token[2]}): Greek in what it prints");
                }
            }
            $checked++;
        }

        return $checked;
    }

    public function test_ops_sh_and_dev_sh_print_english(): void
    {
        foreach (['ops.sh', 'dev.sh'] as $script) {
            foreach (file(base_path($script)) as $i => $line) {
                if (preg_match('/^\s*#/', $line)) {
                    continue;   // a comment
                }
                $code = preg_replace('/\s#\s.*$/u', '', $line);
                $this->assertSame('', self::greekLeft((string) $code), "$script:".($i + 1).': Greek in what it prints');
            }
        }
    }

    public function test_the_two_messages_seen_at_the_rehearsal_are_english(): void
    {
        $file = storage_path('framework/testing/kept-english-'.getmypid().'.json');
        try {
            // ./ops.sh restore (update --back's last step) on a database with no backup records
            $this->artisan('backups:keep-records', ['file' => $file])
                ->expectsOutput('The database has no backup records: after the load they stay as the loaded database has them.')
                ->assertSuccessful();
            file_put_contents($file, json_encode(['tables' => [], 'settings' => []]));
            $this->artisan('backups:keep-records', ['file' => $file, '--put-back' => true])
                ->expectsOutput('The database before the load had no backup records: they stay as the loaded database has them.')
                ->assertSuccessful();
        } finally {
            @unlink($file);
        }
        $this->artisan('archive:detach', ['--heal' => true])->expectsOutput('No detached year.')->assertSuccessful();
    }

    public function test_a_failure_the_page_shows_in_greek_reaches_the_terminal_in_english(): void
    {
        // the page keeps the Greek text (getMessage()); the command prints the English one
        $lock = Cache::lock('full-backup', 60);
        $this->assertTrue($lock->get());
        try {
            $this->artisan('backups:restore-test')
                ->expectsOutputToContain('try again when it is done')->assertFailed();
            try {
                app(RestoreTests::class)->runNow();
                $this->fail('a test restore while a backup holds the lock');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('δοκιμάστε ξανά', $e->getMessage(), 'Greek for the page');
            }
        } finally {
            $lock->release();
        }
        $this->artisan('backups:restore', ['--recover' => '/nowhere/full-2020-01-01_000000'])
            ->expectsOutput('The folder /nowhere/full-2020-01-01_000000 holds no full backup (manifest.json).')->assertFailed();

        config(['backups.key' => '']);
        $this->artisan('backups:key')->expectsOutputToContain('No key is set (BACKUP_KEY in the server\'s .env')->assertFailed();
        $this->assertStringStartsWith('Δεν έχει οριστεί κλειδί', (string) BackupKey::problem(), 'the page\'s text stays Greek');
        config(['backups.key' => 'not-a-key']);
        $this->assertStringStartsWith('BACKUP_KEY in .env is not a valid key', (string) BackupKey::problem(english: true));

        $b = FullBackup::create(['name' => 'full-2026-12-14_100000', 'kind' => 'manual', 'status' => FullBackup::OK, 'requested_at' => now()]);
        try {
            app(FullBackupExport::class)->export($b, '/nowhere');
            $this->fail('an export into a folder that is not there');
        } catch (\App\Exceptions\TwoLanguageException $e) {
            $this->assertSame('Ο φάκελος /nowhere δεν υπάρχει.', $e->getMessage());
            $this->assertSame('The folder /nowhere does not exist.', $e->english);
        }
        $this->assertNull(FullRestores::detaching(true));
    }
}

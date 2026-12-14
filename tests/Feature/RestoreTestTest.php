<?php

namespace Tests\Feature;

use App\Livewire\BackupPage;
use App\Livewire\SettingsPage;
use App\Models\Attachment;
use App\Models\Config;
use App\Models\FullBackup;
use App\Models\Protocol;
use App\Models\RestoreTest;
use App\Models\User;
use App\Services\Backups\FileStore;
use App\Services\Backups\FullBackups;
use App\Services\Backups\RestoreTests;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * R6v (owner, 2026-12-04): the monthly test restore. The latest full backup loaded into a scratch database and checked
 * against its manifest, the live data untouched; the first Sunday of the month, announced, a missed one caught up.
 *
 * A full backup dumps with mysqldump in another process, which sees only committed rows: no RefreshDatabase here, each
 * test starts from a fresh, seeded database (as FullRestoreTest).
 */
class RestoreTestTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh', ['--seed' => true])->assertSuccessful();
        Storage::fake('local');
        config(['mail.default' => 'array', 'mail.mailers.intra-mail' => ['transport' => 'array'],
            'database.mysqldump_path' => '/usr/bin/mysqldump']);
        Config::setConfigValueOf('updatesAutoCheck', 0);
        $this->travelTo(CarbonImmutable::parse('2026-12-04 10:00'));
        $this->admin = User::factory()->admin()->create();
    }

    protected function tearDown(): void
    {
        // the tests after this one (RefreshDatabase) expect a clean, seeded database: these rows were committed
        $this->artisan('migrate:fresh', ['--seed' => true]);
        parent::tearDown();
    }

    private function attach(Protocol $p, string $path, ?string $content): Attachment
    {
        if ($content !== null) {
            Storage::put($path, $content);
        }

        return Attachment::create(['protocol_id' => $p->id, 'name' => basename($path), 'savedPath' => $path, 'mimeType' => 'application/pdf']);
    }

    private function backup(): FullBackup
    {
        $b = app(FullBackups::class)->makeNow($this->admin->id);
        $this->assertSame(FullBackup::OK, $b->status, (string) $b->error);
        $this->travel(1)->minutes();

        return $b;
    }

    private function scratchExists(): bool
    {
        return DB::table('information_schema.schemata')->where('schema_name', RestoreTests::scratchName())->exists();
    }

    /** @return array<string, int> every live table's rows but the test restores' own */
    private function liveState(): array
    {
        $state = [];
        foreach (DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
            $table = array_values((array) $row)[0];
            if (! in_array($table, ['restore_tests', 'configs', 'cache', 'cache_locks', 'jobs'], true)) {
                $state[$table] = DB::table($table)->count();
            }
        }

        return $state;
    }

    private function lastSubject(): string
    {
        return app('mail.manager')->mailer('intra-mail')->getSymfonyTransport()->messages()->last()->getOriginalMessage()->getSubject();
    }

    public function test_a_good_backup_passes_and_the_live_data_is_untouched(): void
    {
        $p = Protocol::factory()->create(['protocolnum' => 1, 'etos' => 2026]);
        Protocol::factory()->create(['protocolnum' => 1, 'etos' => 2025]);
        $this->attach($p, 'arxeio/Φ.1/1-a.pdf', 'content');
        $b = $this->backup();
        $before = $this->liveState();
        $files = Storage::allFiles();

        $this->assertNotNull(app(RestoreTests::class)->request($this->admin->id));
        $this->artisan('backups:full')->assertSuccessful();   // the scheduler's minute

        $t = RestoreTest::sole();
        $this->assertSame(RestoreTest::OK, $t->status, (string) $t->error);
        $this->assertSame($b->name, $t->backup_name);
        $this->assertEquals(['protocols' => 2, 'attachments' => 1, 'users' => User::count()], $t->results['counts']);
        $this->assertSame(['2025' => 1, '2026' => 1], $t->results['per_year']);
        $this->assertSame(1, $t->results['files']);
        $this->assertSame(0, $t->results['migrations_run'], 'made by this version: nothing to bring up to date');
        $this->assertSame(0, $t->results['attachments_without_file']);
        $this->assertFalse($this->scratchExists(), 'the scratch database is dropped');
        $this->assertSame($before, $this->liveState(), 'nothing in the live database changed');
        $this->assertSame($files, Storage::allFiles(), 'nor in the files');
        $this->assertStringStartsWith('Δοκιμαστική επαναφορά 04/12/2026: εντάξει', $this->lastSubject());
        $this->assertNull(RestoreTests::alert());
    }

    public function test_an_older_backup_is_brought_up_to_this_version_on_the_scratch_database(): void
    {
        Protocol::factory()->create(['protocolnum' => 1]);
        // a backup made by the version before R6v: no restore_tests table (R6u's migration came after it: two less)
        $this->artisan('migrate:rollback', ['--step' => 2, '--force' => true])->assertSuccessful();
        $this->backup();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();

        $t = app(RestoreTests::class)->runNow($this->admin->id);

        $this->assertSame(RestoreTest::OK, $t->status, (string) $t->error);
        $this->assertSame(2, $t->results['migrations_run']);
        $this->assertFalse($this->scratchExists());
    }

    /**
     * R6z + R6v: a backup made before the English names brings the folder-renaming migration with it; run on the scratch
     * database it must not rename the live application's backup folders.
     */
    public function test_the_scratch_databases_migrate_never_renames_the_live_backup_folders(): void
    {
        Protocol::factory()->create(['protocolnum' => 1]);
        DB::table('migrations')->where('migration', '2026_12_05_000001_backups_english_names')->delete();
        $this->backup();   // its database has not run that migration
        DB::table('migrations')->insert(['migration' => '2026_12_05_000001_backups_english_names', 'batch' => 99]);
        $old = Storage::disk('local')->path('arxeio/backups/plires/antigrafa');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($old);   // as if an older folder were left

        $t = app(RestoreTests::class)->runNow($this->admin->id);

        $this->assertSame(RestoreTest::OK, $t->status, (string) $t->error);
        $this->assertSame(1, $t->results['migrations_run'], 'the migration ran on the scratch database');
        $this->assertDirectoryExists($old, 'and renamed nothing of the live application');
    }

    public function test_a_damaged_file_fails_it_with_a_banner_and_an_e_mail(): void
    {
        $p = Protocol::factory()->create(['protocolnum' => 1]);
        $this->attach($p, 'arxeio/Φ.1/1-a.pdf', 'content');
        $b = $this->backup();
        $f = FullBackups::readManifest($b->folder())['files'][0];
        file_put_contents((new FileStore($b->directory))->path($f['sha256']), 'CONTENT');   // same size, other bytes

        $t = app(RestoreTests::class)->runNow($this->admin->id);

        $this->assertSame(RestoreTest::FAILED, $t->status);
        $this->assertStringContainsString('Λείπει ή έχει αλλοιωθεί: arxeio/Φ.1/1-a.pdf', $t->error);
        $this->assertStringStartsWith('ΣΦΑΛΜΑ στη δοκιμαστική επαναφορά', $this->lastSubject());
        $this->assertSame('test', RestoreTests::alert()['kind']);
        $this->actingAs($this->admin)->post('/restoreTestSeen/'.$t->id)->assertRedirect();
        $this->assertNull(RestoreTests::alert(), '«Το είδα»');
    }

    public function test_counts_that_differ_from_the_manifest_fail_it(): void
    {
        Protocol::factory()->create(['protocolnum' => 1]);
        $b = $this->backup();
        $manifest = json_decode(file_get_contents($b->folder().'/manifest.json'), true);
        $this->assertTrue($manifest['counts']['counts_exact'], 'nothing changed during the dump: compared');
        $manifest['counts']['protocols'] = 5;
        file_put_contents($b->folder().'/manifest.json', $json = json_encode($manifest));
        $b->update(['manifest_sha256' => hash('sha256', $json)]);   // Z33: as if the backup had been made so

        $t = app(RestoreTests::class)->runNow();

        $this->assertSame(RestoreTest::FAILED, $t->status);
        $this->assertStringContainsString('Η βάση δοκιμής έχει 1 πρωτόκολλα αντί για 5.', $t->error);
        $this->assertFalse($this->scratchExists(), 'dropped after a failure too');
    }

    /**
     * Review of R6v: with DATABASE_URL in .env, Laravel takes the database from the URL; inherited by the scratch
     * connection it pointed at the live database, whose tables load() drops. The test must still go to its own database.
     */
    public function test_a_database_url_never_points_the_test_at_the_live_database(): void
    {
        Protocol::factory()->create(['protocolnum' => 1]);
        $this->backup();
        $live = config('database.connections.'.config('database.default'));
        $url = sprintf('mysql://%s:%s@%s:%s/%s', rawurlencode($live['username']), rawurlencode((string) $live['password']),
            $live['host'], $live['port'], $live['database']);
        config(['database.connections.'.config('database.default').'.url' => $url]);
        $before = $this->liveState();

        $t = app(RestoreTests::class)->runNow($this->admin->id);

        $this->assertSame(RestoreTest::OK, $t->status, (string) $t->error);
        $this->assertSame($before, $this->liveState(), 'the live tables are all there');
        $this->assertSame(1, Protocol::count());
        $this->assertFalse($this->scratchExists());
    }

    /** Review of R6v: load() into another connection checks, on the server, that it is not the live database */
    public function test_loading_into_a_connection_that_is_really_the_live_database_is_refused(): void
    {
        Protocol::factory()->create(['protocolnum' => 1]);
        $b = $this->backup();
        $live = config('database.connections.'.config('database.default'));
        // names another database, but its URL leads to the live one
        config(['database.connections.disguised' => ['database' => 'something_else', 'url' => sprintf('mysql://%s:%s@%s:%s/%s',
            rawurlencode($live['username']), rawurlencode((string) $live['password']), $live['host'], $live['port'], $live['database'])] + $live]);
        $before = $this->liveState();

        try {
            app(\App\Services\DatabaseBackup::class)->load($b->databasePath(), 'disguised');
            $this->fail('loaded into the live database');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('δεν φορτώνεται τίποτα', $e->getMessage());
        }
        $this->assertSame($before, $this->liveState(), 'nothing was dropped');
    }

    /**
     * Review of R6v: a backup made while people work records counts that may not be the dump's; the test then does not
     * compare them (a good backup does not fail), and says so. A quiet backup's counts are compared (above).
     */
    public function test_counts_that_changed_during_the_dump_are_not_compared(): void
    {
        Protocol::factory()->create(['protocolnum' => 1]);
        // a protocol registered while the database is being dumped
        $this->app->bind(\App\Services\DatabaseBackup::class, fn () => new class extends \App\Services\DatabaseBackup
        {
            public function dump(string $target): void
            {
                parent::dump($target);
                Protocol::factory()->create(['protocolnum' => 2]);
            }
        });
        $b = $this->backup();
        $manifest = FullBackups::readManifest($b->folder());
        $this->assertFalse($manifest['counts']['counts_exact']);
        $this->assertSame(2, $manifest['counts']['protocols'], 'counted after the dump');
        $this->app->forgetInstance(\App\Services\DatabaseBackup::class);
        $this->app->offsetUnset(\App\Services\DatabaseBackup::class);

        $t = app(RestoreTests::class)->runNow($this->admin->id);

        $this->assertSame(RestoreTest::OK, $t->status, (string) $t->error);
        $this->assertFalse($t->results['counts_compared']);
        $this->assertSame(1, $t->results['counts']['protocols'], 'the dump had one');
        \Livewire\Livewire::actingAs($this->admin)->test(BackupPage::class)->assertSee('Οι αριθμοί δεν συγκρίθηκαν');
    }

    public function test_an_attachment_already_without_its_file_is_noted_not_failed(): void
    {
        $p = Protocol::factory()->create(['protocolnum' => 1]);
        $this->attach($p, 'arxeio/Φ.1/lost.pdf', null);

        $this->backup();
        $t = app(RestoreTests::class)->runNow();

        $this->assertSame(RestoreTest::OK, $t->status, (string) $t->error);
        $this->assertSame(1, $t->results['attachments_without_file']);
        $this->assertSame(['arxeio/Φ.1/lost.pdf'], $t->results['attachments_without_file_examples']);
    }

    public function test_no_full_backup_yet_fails_with_what_to_do(): void
    {
        $t = app(RestoreTests::class)->runNow();

        $this->assertSame(RestoreTest::FAILED, $t->status);
        $this->assertStringContainsString('Δεν υπάρχει πλήρες αντίγραφο για δοκιμή', $t->error);
    }

    public function test_the_first_sunday_announced_and_a_missed_one_caught_up(): void
    {
        $tests = app(RestoreTests::class);
        $this->assertNull($tests->due(CarbonImmutable::parse('2027-01-03 23:00')), 'off by default');
        Config::setConfigValueOf('restoreTest', '1');
        Config::setConfigValueOf('restoreTestSince', '2026-12-04 10:00:00');

        // the first Sunday of December 2026 (the 6th) is after it was turned on; January 2027's is the 3rd
        $this->assertSame('2026-12-06 23:00', RestoreTests::next(CarbonImmutable::parse('2026-12-04 10:00'))->format('Y-m-d H:i'));
        $this->assertSame('2027-01-03 23:00', RestoreTests::next(CarbonImmutable::parse('2026-12-06 23:00'))->format('Y-m-d H:i'));
        $this->assertStringContainsString('Επόμενη: Κυριακή 06/12/2026 στις 23:00.', RestoreTests::nextLabel(CarbonImmutable::parse('2026-12-04 10:00')));

        // told 3 days before, once
        $this->assertFalse($tests->announce(CarbonImmutable::parse('2026-12-03 07:59')));
        $this->assertTrue($tests->announce(CarbonImmutable::parse('2026-12-03 08:00')));
        $this->assertStringStartsWith('Δοκιμαστική επαναφορά την Κυριακή 06/12/2026 23:00', $this->lastSubject());
        $this->assertFalse($tests->announce(CarbonImmutable::parse('2026-12-04 09:00')), 'once');

        $this->assertNull($tests->due(CarbonImmutable::parse('2026-12-06 22:59')));
        $this->assertSame('scheduled', $tests->due(CarbonImmutable::parse('2026-12-06 23:00')));
        // the server was off that Sunday: Z47, on Monday as soon as it is on (run() keeps the working hours), then once
        $this->assertSame('catch-up', $tests->due(CarbonImmutable::parse('2026-12-07 06:00')));
        $this->assertStringContainsString('δεν έγινε ακόμη: γίνεται μόλις ο διακομιστής είναι ανοιχτός, εκτός του ωραρίου λειτουργίας.',
            RestoreTests::nextLabel(CarbonImmutable::parse('2026-12-07 10:00')));
        $tests->request(null, 'catch-up', RestoreTests::latestDue(CarbonImmutable::parse('2026-12-07 19:00')));
        $this->assertNull($tests->due(CarbonImmutable::parse('2026-12-08 23:00')), 'one for each first Sunday');

        // the report: December asked for; November before it was turned on; January not yet
        RestoreTest::query()->update(['status' => RestoreTest::OK, 'finished_at' => '2026-12-07 23:05:00']);
        $cells = collect(RestoreTests::report(CarbonImmutable::parse('2026-12-08 10:00'), 2))->pluck('state', 'label')->all();
        $this->assertSame(['Δεκ 26' => 'ok', 'Νοε 26' => 'before'], $cells);
    }

    public function test_a_good_test_asked_for_after_the_sunday_counts_for_it(): void
    {
        Config::setConfigValueOf('restoreTest', '1');
        Config::setConfigValueOf('restoreTestSince', '2026-12-01 00:00:00');
        RestoreTest::create(['kind' => 'manual', 'status' => RestoreTest::OK, 'requested_at' => '2026-12-07 09:00:00']);

        $this->assertNull(app(RestoreTests::class)->due(CarbonImmutable::parse('2026-12-07 23:00')));
    }

    public function test_with_no_backup_to_test_the_page_greys_out_the_button_and_asks_for_none(): void
    {
        // P06, owner's question: the button was enabled with no full backup, and the test could only fail
        $this->actingAs($this->admin);
        Livewire::test(BackupPage::class)
            ->assertSeeHtml('id="test-none"')->assertSee(BackupPage::NOTHING_TO_TEST)
            ->assertSeeHtml('id="test-run" disabled')
            ->call('requestTest')
            ->assertDispatched('toast', message: BackupPage::NOTHING_TO_TEST, type: 'warning');
        $this->assertSame(0, RestoreTest::count(), 'nothing asked for');

        // a backup whose check found damage is not tested either
        $b = $this->backup();
        $b->update(['verify_status' => FullBackup::FAILED]);
        $this->assertNull(RestoreTests::candidate());
        Livewire::test(BackupPage::class)->call('requestTest');
        $this->assertSame(0, RestoreTest::count());

        $b->update(['verify_status' => null]);
        $this->assertTrue($b->is(RestoreTests::candidate()));
        Livewire::test(BackupPage::class)->assertDontSeeHtml('id="test-none"')->assertDontSeeHtml('id="test-run" disabled');
    }

    public function test_the_page_asks_for_one_and_cancels_it_and_the_setting_counts_from_now(): void
    {
        $this->backup();
        $this->travelTo(CarbonImmutable::parse('2026-12-04 10:00'));   // the setting below counts from this minute
        $this->actingAs($this->admin);
        Livewire::test(BackupPage::class)
            ->assertSee('Δοκιμαστικές επαναφορές')
            ->call('requestTest')
            ->assertSee('Σε αναμονή');
        $t = RestoreTest::sole();
        $this->assertSame([RestoreTest::QUEUED, $this->admin->id, 'manual'], [$t->status, $t->user_id, $t->kind]);
        Livewire::test(BackupPage::class)->call('requestTest');
        $this->assertSame(1, RestoreTest::count(), 'one at a time');
        Livewire::test(BackupPage::class)->call('cancelTest', $t->id)->assertSee('Ακυρώθηκε');
        $this->assertSame(RestoreTest::CANCELLED, $t->fresh()->status);

        Livewire::test(SettingsPage::class, ['section' => 'backups'])->set('values.restoreTest', '1')->call('save')->assertHasNoErrors();
        $this->assertSame('2026-12-04 10:00:00', (string) Config::getConfigValueOf('restoreTestSince'));
        Livewire::test(BackupPage::class)->assertSee('πρώτη Κυριακή κάθε μήνα στις 23:00')
            ->assertSee('Επόμενη: Κυριακή 06/12/2026 στις 23:00.');
    }

    public function test_a_running_test_cancelled_stops_and_drops_its_database(): void
    {
        Protocol::factory()->create(['protocolnum' => 1]);
        $this->backup();
        $tests = app(RestoreTests::class);
        $t = $tests->request($this->admin->id);
        // cancelled while it runs: the request reaches it at its next step (here: before it loads, as the page would)
        RestoreTest::whereKey($t->id)->update(['status' => RestoreTest::RUNNING]);
        $this->assertTrue($tests->cancel($t));
        RestoreTest::whereKey($t->id)->update(['status' => RestoreTest::QUEUED]);   // as if claimed just after

        $done = $tests->work();

        $this->assertSame(RestoreTest::CANCELLED, $done->status);
        $this->assertFalse($this->scratchExists());
    }
}

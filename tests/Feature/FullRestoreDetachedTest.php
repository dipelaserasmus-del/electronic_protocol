<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\Config;
use App\Models\DetachedYear;
use App\Models\FullBackup;
use App\Models\FullRestore;
use App\Models\Protocol;
use App\Models\User;
use App\Models\YearPackage;
use App\Services\Archive\DetachedLedger;
use App\Services\Archive\DetachedYears;
use App\Services\Archive\YearRemover;
use App\Services\Backups\FullBackups;
use App\Services\Backups\FullRestores;
use App\Services\DatabaseBackup;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\DetachedYearsFixture;
use Tests\TestCase;

/**
 * AR01c: a restore never brings a removed year back: the record is kept, the rows of the year are deleted again and its
 * files left out (FullRestores::apply(), recover(), and archive:detach --heal after a load by hand); a locked year stays
 * locked; a restore waits while a year is being detached.
 *
 * As FullRestoreTest: a restore drops and loads tables, so each test starts from a fresh, seeded database.
 */
class FullRestoreDetachedTest extends TestCase
{
    use DetachedYearsFixture;

    private User $admin;

    private array $y;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh', ['--seed' => true])->assertSuccessful();
        Storage::fake('local');
        config(['mail.default' => 'array', 'mail.mailers.intra-mail' => ['transport' => 'array'],
            'database.mysqldump_path' => '/usr/bin/mysqldump']);
        Config::setConfigValueOf('updatesAutoCheck', 0);
        Config::setConfigValueOf('yearInUse', 2026);
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00'));
        $this->useArchive();
        $this->admin = User::factory()->admin()->create();
        DetachedYears::forget();
        $this->y = $this->twoYears();
    }

    protected function tearDown(): void
    {
        $this->artisan('up');
        $this->dropArchive();
        $this->artisan('migrate:fresh', ['--seed' => true]);
        parent::tearDown();
    }

    private function backup(): FullBackup
    {
        $b = app(FullBackups::class)->makeNow($this->admin->id);
        $this->assertSame(FullBackup::OK, $b->status, (string) $b->error);
        $this->travel(1)->minutes();

        return $b;
    }

    /** 2019 removed as AR01b will: the record, its rows, its files (only the package's), the backups let go */
    private function remove(): void
    {
        $this->detach(2019, DetachedYear::REMOVED);
        YearPackage::create(['year' => 2019, 'status' => YearPackage::OK, 'requested_at' => now(), 'directory' => $this->archiveRoot]);
        $remover = new YearRemover;
        $remover->deleteMatchingPackage(2019, $remover->plan(2019)['files']);
        $remover->purgeRows(2019);
        DetachedYears::release([2019]);
        DetachedYears::forget();
    }

    private function nothingOf2019(): void
    {
        $this->assertSame(0, DB::table('protocols')->where('etos', 2019)->count());
        $this->assertSame(0, DB::table('trashed_protocols')->where('etos', 2019)->count());
        foreach (['arxeio/Φ.1/2019-2.pdf', 'trash/Φ.1/2019-3.pdf'] as $f) {
            $this->assertFalse(Storage::exists($f), $f);
        }
    }

    public function test_restoring_a_pre_lock_backup_does_not_bring_a_removed_year_back(): void
    {
        // a 2025 row that points to a 2019 file's path: that file stays (another year needs it)
        Attachment::create(['protocol_id' => $this->y['p25'][2]->id, 'name' => 'shared.pdf', 'savedPath' => 'arxeio/Φ.1/2019-1.pdf']);
        $b = $this->backup();
        $rows25 = DB::table('protocols')->where('etos', 2025)->orderBy('id')->get()->toJson();
        $this->remove();
        $this->assertNull(app(FullRestores::class)->request($b, $this->admin, 'password', FullRestores::dateOf($b)));
        $this->artisan('backups:full')->assertSuccessful();

        $r = FullRestore::sole();
        $this->assertSame(FullRestore::OK, $r->status, (string) $r->error);
        $this->nothingOf2019();
        $this->assertSame($rows25, DB::table('protocols')->where('etos', 2025)->orderBy('id')->get()->toJson(), '2025 as in the backup');
        $this->assertSame('content of 2025-1', Storage::get('arxeio/Φ.1/2025-1.pdf'));
        $this->assertSame('content of 2019-1', Storage::get('arxeio/Φ.1/2019-1.pdf'), 'the path a 2025 row needs is restored');
        $this->assertSame(DetachedYear::REMOVED, DetachedYear::where('year', 2019)->value('state'), 'the record is kept');
        $this->assertSame(1, YearPackage::where('year', 2019)->count(), 'the packages are kept');
        $this->assertTrue(DB::table('audit_log')->where('action', 'year_reapplied')->exists());
    }

    public function test_roll_back_path_also_reapplies(): void
    {
        $b = $this->backup();
        $this->remove();
        $this->app->instance(DatabaseBackup::class, new class('/usr/bin/mysqldump') extends DatabaseBackup {
            public int $loads = 0;

            public function load(string $source, ?string $connection = null): void
            {
                parent::load($source, $connection);
                if (++$this->loads === 1) {
                    throw new \RuntimeException('a disk error in the middle');
                }
            }
        });
        $r = app(FullRestores::class)->performNow($b);
        $this->assertSame(FullRestore::ROLLED_BACK, $r->status, (string) $r->error);
        $this->nothingOf2019();
        $this->assertSame(DetachedYear::REMOVED, DetachedYear::where('year', 2019)->value('state'));
        // and the re-apply itself is safe to run again
        $this->assertSame([], DetachedYears::reapply()['years']);
    }

    public function test_recover_with_empty_table_uses_trusted_ledger_and_package_sha(): void
    {
        $b = $this->backup();
        $this->remove();
        @unlink(DetachedLedger::localPath());   // only the backups' folder and the archive keep the record
        DB::table('detached_years')->delete();
        app(FullRestores::class)->recover($b->folder());
        $this->nothingOf2019();
        $this->assertSame(DetachedYear::REMOVED, DetachedYear::where('year', 2019)->value('state'));
        $this->assertFileExists(DetachedLedger::localPath(), 'the copy on this server written again');
    }

    public function test_recover_with_a_forged_ledger_only_hides(): void
    {
        $b = $this->backup();
        $this->detach(2019, DetachedYear::REMOVED);   // recorded, nothing deleted yet
        foreach (DetachedLedger::paths() as $path) {
            if (is_file($path)) {
                $json = json_decode(file_get_contents($path), true);
                $json['hmac'] = str_repeat('f', 64);
                file_put_contents($path, json_encode($json));
            }
        }
        DB::table('detached_years')->delete();
        app(FullRestores::class)->recover($b->folder());
        $this->assertSame(2, DB::table('protocols')->where('etos', 2019)->count(), 'nothing deleted on a ledger that does not verify');
        $row = DetachedYear::where('year', 2019)->sole();
        $this->assertSame([DetachedYear::LOCKED, sprintf(DetachedYears::UNTRUSTED, 2019)], [$row->state, $row->error]);
        $this->assertSame(0, Protocol::where('etos', 2019)->count(), 'hidden');
    }

    /**
     * Review of AR01b: a recovery whose record says the removal's check was under way (or «removing» without its
     * start) deletes nothing: the year stays locked and hidden; only a removal past its point of no return is applied.
     */
    public function test_recover_during_a_removals_check_deletes_nothing(): void
    {
        $b = $this->backup();
        $this->detach(2019, DetachedYear::LOCKED);
        foreach ([DetachedYear::REMOVE_CHECKING, DetachedYear::REMOVING] as $state) {
            $years = DetachedLedger::fromDatabase();
            $years['2019']['state'] = $state;   // an entry of the check, or an older one without removal_started_at
            $years['2019']['changed_at'] = now()->addMinute()->toIso8601String();
            unset($years['2019']['removal_started_at']);
            foreach (DetachedLedger::paths() as $path) {
                is_dir(dirname($path)) && file_put_contents($path, DetachedLedger::encode($years));
            }
            DB::table('detached_years')->delete();
            app(FullRestores::class)->recover($b->folder());
            $row = DetachedYear::where('year', 2019)->sole();
            $this->assertSame([DetachedYear::LOCKED, null], [$row->state, $row->removal_started_at], $state);
            $this->assertSame(2, DB::table('protocols')->where('etos', 2019)->count(), "$state: nothing deleted");
            $this->assertTrue(Storage::exists('arxeio/Φ.1/2019-2.pdf'), $state);
            $this->assertSame(0, Protocol::where('etos', 2019)->count(), 'hidden');
            $this->travel(2)->minutes();
        }
    }

    /** Re-review of AR01b: a recovery whose record proves a removal under way needs the archive, like a removed year */
    public function test_recover_refused_without_the_archive_when_a_removal_is_under_way(): void
    {
        $b = $this->backup();
        $this->detach(2019, DetachedYear::REMOVING, ['removal_started_at' => now()]);
        $count = DB::table('protocols')->count();
        // the record in the table, then only in the signed ledgers (a database that cannot be read)
        foreach (['table', 'ledger'] as $case) {
            $case === 'ledger' && DB::table('detached_years')->delete();
            rename($this->archiveRoot, $this->archiveRoot.'-away');
            try {
                app(FullRestores::class)->recover($b->folder());
                $this->fail("$case: the recovery was not refused");
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('συνδέστε πρώτα τον φάκελο του αρχείου', $e->getMessage(), $case);
            } finally {
                rename($this->archiveRoot.'-away', $this->archiveRoot);
            }
            $this->assertSame($count, DB::table('protocols')->count(), "$case: nothing loaded");
        }
    }

    public function test_a_locked_year_stays_locked_after_restoring_an_older_backup_and_step_two_refuses_on_digest(): void
    {
        $b = $this->backup();
        DB::table('protocols')->where('id', $this->y['p19'][0]->id)->update(['thema' => 'Διορθώθηκε μετά το αντίγραφο']);
        $this->detach(2019);   // locked against the corrected year
        $r = app(FullRestores::class)->performNow($b);
        $this->assertSame(FullRestore::OK, $r->status, (string) $r->error);
        $row = DetachedYear::where('year', 2019)->sole();
        $this->assertSame([DetachedYear::LOCKED, DetachedYears::DIGEST_DIFFERS], [$row->state, $row->error]);
        $this->assertSame(2, DB::table('protocols')->where('etos', 2019)->count(), 'a locked year is never deleted by a restore');
        $this->assertSame(0, Protocol::where('etos', 2019)->count(), 'still hidden');
    }

    public function test_restore_request_and_performNow_refused_while_a_detach_step_is_active(): void
    {
        $b = $this->backup();
        $this->detach(2019, DetachedYear::LOCK_REQUESTED);
        $this->assertSame('Γίνεται απόσπαση του έτους 2019· δοκιμάστε όταν τελειώσει.',
            app(FullRestores::class)->request($b, $this->admin, 'password', FullRestores::dateOf($b)));
        $this->expectExceptionMessage('Γίνεται απόσπαση του έτους 2019');
        app(FullRestores::class)->performNow($b);
    }

    public function test_heal_after_a_raw_load_hides_at_once_purges_rows_and_deletes_only_files_matching_the_package(): void
    {
        $b = $this->backup();
        $this->remove();
        // the system operator loads the old database by hand and puts its files back (one of them changed since)
        app(DatabaseBackup::class)->load($b->folder().'/'.FullBackups::readManifest($b->folder())['database']['file']);
        Storage::put('arxeio/Φ.1/2019-2.pdf', 'content of 2019-2');
        Storage::put('trash/Φ.1/2019-3.pdf', 'changed by hand');
        $this->assertSame(2, DB::table('protocols')->where('etos', 2019)->count());
        $this->assertSame(0, Protocol::where('etos', 2019)->count(), 'hidden at once: the ledger on this server');
        $this->assertSame([], DB::table('detached_years')->pluck('year')->all(), 'the loaded database has no record');

        $this->artisan('archive:detach', ['--heal' => true])->assertSuccessful();

        $this->assertSame(0, DB::table('protocols')->where('etos', 2019)->count() + DB::table('trashed_protocols')->where('etos', 2019)->count());
        $this->assertFalse(Storage::exists('arxeio/Φ.1/2019-2.pdf'), 'the package\'s file deleted');
        $this->assertSame('changed by hand', Storage::get('trash/Φ.1/2019-3.pdf'), 'a file that is not the package\'s stays');
        $this->assertSame(DetachedYear::REMOVED, DetachedYear::where('year', 2019)->value('state'));
        $this->assertSame(3, DB::table('protocols')->where('etos', 2025)->count());
    }

    /** review of AR01c: a recovery with the archive not mounted is refused before anything is loaded */
    public function test_recover_refused_before_any_load_when_the_archive_is_not_mounted(): void
    {
        $b = $this->backup();
        $this->remove();
        $count = DB::table('protocols')->count();
        rename($this->archiveRoot, $this->archiveRoot.'-away');
        try {
            app(FullRestores::class)->recover($b->folder());
            $this->fail('the recovery was not refused');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('συνδέστε πρώτα τον φάκελο του αρχείου', $e->getMessage());
        } finally {
            rename($this->archiveRoot.'-away', $this->archiveRoot);
        }
        $this->assertSame($count, DB::table('protocols')->count(), 'nothing loaded');
        $this->assertFalse(app()->isDownForMaintenance());
        // mounted again: it works
        app(FullRestores::class)->recover($b->folder());
        $this->nothingOf2019();
    }
}

<?php

namespace Tests\Feature;

use App\Models\Config;
use App\Models\DetachedYear;
use App\Models\FullBackup;
use App\Models\RestoreTest;
use App\Models\User;
use App\Services\Archive\DetachedYears;
use App\Services\Archive\YearRemover;
use App\Services\Backups\FullBackups;
use App\Services\Backups\RestoreTests;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\DetachedYearsFixture;
use Tests\TestCase;

/**
 * AR01c: the monthly test restore of a backup made before a year was removed passes: the year's files (let go of by
 * the store) are not looked for, and its rows are deleted on the scratch database as a restore would (the purge
 * exercised every month), the live database untouched.
 */
class RestoreTestDetachedTest extends TestCase
{
    use DetachedYearsFixture;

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
        DetachedYears::forget();
    }

    protected function tearDown(): void
    {
        $this->dropArchive();
        $this->artisan('migrate:fresh', ['--seed' => true]);
        parent::tearDown();
    }

    public function test_a_backup_from_before_the_removal_passes_and_the_purge_is_checked_on_the_scratch_database(): void
    {
        $y = $this->twoYears();
        $b = app(FullBackups::class)->makeNow($y['admin']->id);
        $this->assertSame(FullBackup::OK, $b->status, (string) $b->error);
        $this->travel(1)->minutes();
        // 2019 removed (as AR01b will), the store let go of its files
        $this->detach(2019, DetachedYear::REMOVED);
        $remover = new YearRemover;
        $remover->deleteMatchingPackage(2019, $remover->plan(2019)['files']);
        $remover->purgeRows(2019);
        DetachedYears::release([2019]);
        $live = [DB::table('protocols')->count(), DB::table('attachments')->count(), DB::table('audit_log')->count()];

        $t = app(RestoreTests::class)->runNow($y['admin']->id);

        $this->assertSame(RestoreTest::OK, $t->status, (string) $t->error);
        $this->assertTrue($t->results['counts_compared'], 'the counts are the dump\'s, taken before the purge');
        $this->assertSame(['2019' => 2, '2025' => 3], $t->results['per_year']);
        $this->assertSame(4, $t->results['released_files'], 'one also under the path it came from');
        $this->assertSame(3, $t->results['detached_attachments'], 'the year\'s attachments reported apart');
        $this->assertSame('ok', $t->results['purge_check']);
        $this->assertSame(0, $t->results['attachments_without_file']);
        $this->assertSame($live, [DB::table('protocols')->count(), DB::table('attachments')->count(), DB::table('audit_log')->count()],
            'the live database untouched');
        $this->assertSame(1, User::where('id', $y['admin']->id)->count());
    }
}

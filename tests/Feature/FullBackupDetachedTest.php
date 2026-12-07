<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\DetachedYear;
use App\Models\FullBackup;
use App\Models\YearArchive;
use App\Models\YearPackage;
use App\Services\Archive\DetachedYears;
use App\Services\Archive\YearPackages;
use App\Services\Backups\FileStore;
use App\Services\Backups\FullBackupExport;
use App\Services\Backups\FullBackups;
use App\Services\Backups\YearArchives;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Support\DetachedYearsFixture;

/**
 * AR01c: the full backups know each file's year (years_rule 2) and let go of a removed year's files; every reader of
 * an older backup leaves them out; a manifest that cannot be read keeps everything; nothing waits half-removed.
 */
class FullBackupDetachedTest extends FeatureTestCase
{
    use DetachedYearsFixture;

    private array $y;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.mysqldump_path' => '/usr/bin/mysqldump']);
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00'));
        $this->setting('yearInUse', 2026);
        $this->useArchive();
        $this->y = $this->twoYears();
    }

    protected function tearDown(): void
    {
        $this->dropArchive();
        parent::tearDown();
    }

    private function backup(): FullBackup
    {
        $b = app(FullBackups::class)->makeNow();
        $this->assertSame(FullBackup::OK, $b->status, (string) $b->error);
        $this->travel(1)->seconds();

        return $b;
    }

    private function files(FullBackup $b): array
    {
        return collect(FullBackups::readManifest($b->folder())['files'])->keyBy('path')->all();
    }

    private function stored(FullBackup $b, string $content): bool
    {
        return is_file($b->directory.'/'.FileStore::DIR.'/'.substr(hash('sha256', $content), 0, 2).'/'.hash('sha256', $content));
    }

    public function test_manifest_years_cover_trashed_protocols_files_and_shared_or_moved_paths_get_null(): void
    {
        Attachment::create(['protocol_id' => $this->y['p25'][2]->id, 'name' => 'x.pdf', 'savedPath' => 'arxeio/Φ.1/2019-3.pdf']);   // shared by 2019 and 2025
        $this->detach(2018);   // a locked year (no rows) to show in the scope
        $b = $this->backup();
        $m = FullBackups::readManifest($b->folder());
        $f = $this->files($b);
        $this->assertSame([1, 2], [$m['format'], $m['years_rule']]);
        $this->assertSame(['years' => [2019, 2025], 'detached_years' => [], 'locked_years' => [2018]], $m['scope']);
        $this->assertSame(2019, $f['arxeio/Φ.1/2019-1.pdf']['year']);
        $this->assertSame(2019, $f['arxeio/Φ.1/2019-2.pdf']['year'], 'a file in the trash');
        $this->assertSame(2019, $f['trash/Φ.1/2019-3.pdf']['year'], 'a file of a deleted protocol');
        $this->assertSame(2025, $f['arxeio/Φ.1/2025-1.pdf']['year']);
        $this->assertNull($f['arxeio/no-protocol.pdf']['year']);
        $years = FullBackups::yearsOfFiles();
        $this->assertNull($years['arxeio/Φ.1/2019-3.pdf'], 'a path of two years: never let go of');
    }

    public function test_collect_releases_only_year_entries_of_years_rule_2_manifests(): void
    {
        $b = $this->backup();
        $this->assertTrue($this->stored($b, 'content of 2019-2'));
        // an older backup (before AR01c): its manifest has no years_rule
        $old = $this->backup();
        $m = json_decode(file_get_contents($old->folder().'/manifest.json'), true);
        unset($m['years_rule']);
        // it listed, of 2019, only one file (by its content)
        $m['files'] = array_values(array_filter($m['files'], fn ($f) => $f['year'] !== 2019));
        $m['files'][] = ['path' => 'arxeio/old-2019.pdf', 'sha256' => hash('sha256', 'content of 2019-3'), 'size' => 17, 'mtime' => 1, 'year' => 2019];
        file_put_contents($old->folder().'/manifest.json', json_encode($m));

        $this->detach(2019, DetachedYear::REMOVED);
        $this->assertNotNull(app(FullBackups::class)->collect($b->directory));

        $this->assertFalse($this->stored($b, 'content of 2019-2'), 'released: only a 2019 file in a years_rule 2 manifest');
        $this->assertTrue($this->stored($b, 'content of 2019-3'), 'kept: an older manifest lists it');
        $this->assertTrue($this->stored($b, 'content of 2019-1'), 'kept: the same content is a 2025 file');
        $this->assertTrue($this->stored($b, 'content of 2025-1'));
        $this->assertTrue($this->stored($b, 'a file of no protocol'), 'year null: kept');
    }

    public function test_collect_releases_nothing_when_a_manifest_is_unreadable_a_key_missing_or_manifests_fewer(): void
    {
        $b = $this->backup();
        file_put_contents($b->folder().'/manifest.json', '{broken');
        $this->detach(2019, DetachedYear::REMOVED);
        DB::table('protocols')->where('etos', 2019)->delete();
        DB::table('trashed_protocols')->where('etos', 2019)->delete();
        $this->assertNull(app(FullBackups::class)->collect($b->directory));
        DetachedYears::guard();
        $row = DetachedYear::where('year', 2019)->sole();
        $this->assertNull($row->released_at);
        $this->assertStringContainsString('δεν καθαρίστηκε', (string) $row->release_error);
        $this->assertTrue($this->stored($b, 'content of 2019-2'));
    }

    public function test_verify_of_an_older_backup_passes_and_reports_released_files_as_information(): void
    {
        $b = $this->backup();
        $this->detach(2019, DetachedYear::REMOVED);
        app(FullBackups::class)->collect($b->directory);
        $filtered = DetachedYears::filterManifest(FullBackups::readManifest($b->folder()));
        $this->assertSame([2019 => 4], $filtered['released'], 'three files, and one also under the path it came from (moved to the trash as the backup ran)');
        $this->assertStringContainsString('Χωρίς 4 αρχεία του 2019', (string) DetachedYears::releasedNote($filtered));
        app(FullBackups::class)->requestVerify($b);
        app(FullBackups::class)->work();
        $this->assertSame([FullBackup::OK, null], [$b->fresh()->verify_status, $b->fresh()->verify_error]);
    }

    public function test_export_of_an_older_backup_skips_released_files_and_readme_names_the_years(): void
    {
        $b = $this->backup();
        $this->detach(2019, DetachedYear::REMOVED);
        app(FullBackups::class)->collect($b->directory);
        $target = $this->archiveRoot.'/export';
        File::ensureDirectoryExists($target);
        app(FullBackupExport::class)->export($b, $target);
        $out = $target.'/'.$b->name;
        $this->assertFileDoesNotExist($out.'/files/arxeio/Φ.1/2019-2.pdf');
        $this->assertFileExists($out.'/files/arxeio/Φ.1/2025-1.pdf');
        $this->assertStringContainsString('2019 (4 files)', file_get_contents($out.'/README.txt'));
        $this->assertSame([2019 => 4], json_decode(file_get_contents($out.'/manifest.json'), true)['released']);
    }

    public function test_year_archive_of_the_removed_year_is_kept_and_dueYears_skips_frozen_years(): void
    {
        $this->setting('yearArchive', '1');
        $b = $this->backup();
        $this->assertContains(2019, YearArchives::dueYears($b));
        $archive = collect(app(YearArchives::class)->makeDue($b))->firstWhere('year', 2019);
        $this->assertSame(YearArchive::OK, $archive?->status, (string) $archive?->error);
        DB::table('year_archives')->where('year', 2019)->delete();   // as if not archived yet
        $this->detach(2019);
        $this->assertNotContains(2019, YearArchives::dueYears($b), 'a frozen year is not archived (again)');
        // owner, 2026-12-07: the year's zip stays when the year is removed (the administrators delete it if they wish)
        $this->detach(2019, DetachedYear::REMOVED);
        DetachedYears::guard();
        $this->assertFileExists($archive->directory.'/'.$archive->file);
    }

    public function test_backup_and_package_work_wait_while_a_year_is_removing(): void
    {
        $this->detach(2019, DetachedYear::REMOVING, ['removal_started_at' => now()]);
        $asked = app(FullBackups::class)->request(null);
        $this->assertSame([], app(FullBackups::class)->work());
        $this->assertSame(FullBackup::QUEUED, $asked->fresh()->status);
        YearPackage::create(['year' => 2018, 'status' => YearPackage::QUEUED, 'requested_at' => now()]);
        $this->assertSame([], app(YearPackages::class)->work());
        $this->assertSame(YearPackage::QUEUED, YearPackage::where('year', 2018)->value('status'));
    }
}

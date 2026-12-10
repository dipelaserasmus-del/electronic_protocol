<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\FullBackup;
use App\Models\Protocol;
use App\Models\YearArchive;
use App\Services\Backups\BackupDestination;
use App\Services\Backups\BackupLayout;
use App\Services\Backups\FileStore;
use App\Services\Backups\FullBackups;
use App\Services\Backups\YearArchives;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * R6z (owner, 2026-12-05): the backups' folders and files have English names; backups made before keep working, their
 * folders renamed once (by the migration, or at the next full-backup run for a disk that was not there).
 */
class BackupLayoutTest extends FeatureTestCase
{
    protected function tearDown(): void
    {
        BackupLayout::$renamer = null;
        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.mysqldump_path' => '/usr/bin/mysqldump']);
        $this->travelTo(CarbonImmutable::parse('2026-12-05 10:00'));
    }

    private function make(): FullBackup
    {
        $b = app(FullBackups::class)->makeNow();
        $this->assertSame(FullBackup::OK, $b?->status, (string) $b?->error);
        $this->travel(1)->seconds();

        return $b;
    }

    private function withFile(): void
    {
        $p = Protocol::factory()->create(['etos' => 2025, 'protocolnum' => 3]);
        Storage::put('arxeio/Φ.1/3-a.pdf', 'pdf of 2025');
        Attachment::create(['protocol_id' => $p->id, 'name' => '3-a.pdf', 'savedPath' => 'arxeio/Φ.1/3-a.pdf', 'mimeType' => 'application/pdf']);
    }

    /**
     * Turns a backup made now into one made before R6z: the old folder names, «plires-…», «vasi.sql.gz», the rows' paths;
     * and a year archive «etos-2025.zip» in «etisia». Returns the old root.
     */
    private function asBeforeTheRename(FullBackup $b, string $parent): string
    {
        $new = $parent.'/full-backups';
        $old = $parent.'/plires';
        $oldName = 'plires-'.substr($b->name, strlen('full-'));
        rename($b->folder().'/database.sql.gz', $b->folder().'/vasi.sql.gz');
        $manifest = json_decode(file_get_contents($b->folder().'/manifest.json'), true);
        $manifest['database']['file'] = 'vasi.sql.gz';
        $manifest['store'] = 'arxeia';
        file_put_contents($b->folder().'/manifest.json', json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $b->update(['manifest_sha256' => null]);   // Z33: a backup that old has no manifest hash in its row
        rename($b->folder(), $new.'/copies/'.$oldName);
        rename($new.'/copies', $new.'/antigrafa');
        rename($new.'/store', $new.'/arxeia');
        File::ensureDirectoryExists($new.'/etisia');
        file_put_contents($new.'/etisia/etos-2025.zip', 'a year archive');
        rename($new, $old);
        $b->update(['name' => $oldName, 'directory' => $old]);
        YearArchive::create(['year' => 2025, 'status' => YearArchive::OK, 'file' => 'etos-2025.zip', 'directory' => $old.'/etisia',
            'full_backup_id' => $b->id, 'size' => 14, 'created_at' => CarbonImmutable::now()]);

        return $old;
    }

    public function test_new_backups_have_english_names(): void
    {
        $this->withFile();
        $b = $this->make();
        $root = Storage::disk('local')->path('arxeio/backups/full-backups');
        $this->assertSame($root, $b->directory);
        $this->assertMatchesRegularExpression('/^full-\d{4}-\d{2}-\d{2}_\d{6}$/', $b->name);
        $this->assertSame($root.'/copies/'.$b->name, $b->folder());
        $this->assertFileExists($b->folder().'/database.sql.gz');
        $this->assertFileExists($b->folder().'/manifest.json');
        $this->assertSame('database.sql.gz', FullBackups::readManifest($b->folder())['database']['file']);
        $this->assertFileExists($root.'/store/'.substr(hash('sha256', 'pdf of 2025'), 0, 2).'/'.hash('sha256', 'pdf of 2025'));
        $this->assertSame(['copies', 'store'], collect(File::directories($root))->map(fn ($d) => basename($d))->sort()->values()->all());

        $this->actingAs($this->admin())->get('/downloadFullBackup/'.$b->id)->assertOk()->assertDownload($b->name.'-database.sql.gz');
    }

    public function test_backups_made_before_are_renamed_once_and_keep_working(): void
    {
        $this->withFile();
        $b = $this->make();
        $parent = Storage::disk('local')->path('arxeio/backups');
        $old = $this->asBeforeTheRename($b, $parent);
        $oldName = $b->fresh()->name;

        $this->artisan('migrate', ['--path' => 'database/migrations/2026_12_05_000001_backups_english_names.php', '--force' => true]);
        // the migration ran with the others already: called again as it runs
        $this->assertTrue(BackupLayout::adoptAllLocked());

        $new = $parent.'/full-backups';
        $this->assertDirectoryDoesNotExist($old);
        $this->assertDirectoryExists($new.'/copies/'.$oldName, 'the backup keeps its own name');
        $this->assertDirectoryExists($new.'/store');
        $this->assertFileExists($new.'/yearly/etos-2025.zip');
        $b->refresh();
        $this->assertSame($new, $b->directory);
        $this->assertSame($new.'/copies/'.$oldName.'/vasi.sql.gz', $b->databasePath(), 'its old database file is found');
        $archive = YearArchive::sole();
        $this->assertSame($new.'/yearly', $archive->directory);
        $this->assertSame($new.'/yearly/etos-2025.zip', $archive->path());

        // checked, downloaded, and its stored files reused by the next backup
        app(FullBackups::class)->requestVerify($b);
        app(FullBackups::class)->work();
        $this->assertSame(FullBackup::OK, $b->fresh()->verify_status, (string) $b->fresh()->verify_error);
        $this->actingAs($this->admin())->get('/downloadFullBackup/'.$b->id)->assertOk()->assertDownload($oldName.'-database.sql.gz');
        $this->actingAs($this->admin())->get('/downloadYearArchive/'.$archive->id)->assertOk();
        $next = $this->make();
        $this->assertSame([$new, 0], [$next->directory, $next->new_files], 'the same store: nothing copied again');

        // a second run finds nothing to do
        $this->assertTrue(BackupLayout::adoptAllLocked());
        $this->assertSame($new, $b->fresh()->directory);
    }

    public function test_a_chosen_folder_not_there_at_the_update_is_renamed_at_the_next_backup(): void
    {
        $dir = sys_get_temp_dir().'/r6z-offsite-'.bin2hex(random_bytes(3));
        $this->setting('dailyBackupDir', $dir);
        $this->withFile();
        try {
            $b = $this->make();
            $old = $this->asBeforeTheRename($b, $dir);
            $this->assertDirectoryExists($old);

            $next = $this->make();   // FullBackups::work() renames first, under its lock
            $this->assertDirectoryDoesNotExist($old);
            $this->assertSame([$dir.'/full-backups', $dir.'/full-backups'], [$b->fresh()->directory, $next->directory]);
            $this->assertSame(0, $next->new_files);
            $this->assertSame($dir.'/full-backups/yearly', YearArchive::sole()->directory);
        } finally {
            File::deleteDirectory($dir);
        }
    }

    /** Review of R6z: backups in a folder chosen before the current one are renamed too (their rows name it) */
    public function test_backups_in_a_folder_chosen_before_are_renamed_too(): void
    {
        $first = sys_get_temp_dir().'/r6z-first-'.bin2hex(random_bytes(3));
        $this->setting('dailyBackupDir', $first);
        $this->withFile();
        try {
            $b = $this->make();
            $old = $this->asBeforeTheRename($b, $first);
            $this->setting('dailyBackupDir', '');   // the app's own folder now; the backups stay on the first disk

            $this->assertTrue(BackupLayout::adoptAllLocked());
            $this->assertDirectoryDoesNotExist($old);
            $b->refresh();
            $this->assertSame($first.'/full-backups', $b->directory);
            $this->assertNotNull($b->databasePath());
            $this->assertSame($first.'/full-backups/yearly', YearArchive::sole()->directory);
            app(FullBackups::class)->requestVerify($b);
            app(FullBackups::class)->work();
            $this->assertSame(FullBackup::OK, $b->fresh()->verify_status, (string) $b->fresh()->verify_error);
        } finally {
            File::deleteDirectory($first);
        }
    }

    /** Review of R6z: an old folder that cannot be renamed stops the backup; no new layout is written next to it */
    public function test_a_backup_does_not_start_a_new_layout_next_to_an_old_one_not_renamed(): void
    {
        $this->withFile();
        $b = $this->make();
        $parent = Storage::disk('local')->path('arxeio/backups');
        $old = $this->asBeforeTheRename($b, $parent);
        BackupLayout::$renamer = fn () => false;   // as when the folder belongs to another user
        try {
            $failed = app(FullBackups::class)->makeNow();
            $this->assertSame(FullBackup::FAILED, $failed->status);
            $this->assertStringContainsString('δεν μετονομάστηκε', (string) $failed->error);
            $this->assertDirectoryDoesNotExist($parent.'/full-backups', 'nothing written next to the old folder');
        } finally {
            BackupLayout::$renamer = null;
        }
        $this->travel(1)->seconds();
        $next = $this->make();   // the permission fixed: renamed, then made
        $this->assertDirectoryDoesNotExist($old);
        $this->assertSame([$parent.'/full-backups', 0], [$next->directory, $next->new_files]);
        $this->assertSame($parent.'/full-backups', $b->fresh()->directory);
    }

    public function test_when_both_the_old_and_the_new_folder_exist_nothing_is_merged(): void
    {
        $parent = Storage::disk('local')->path('arxeio/backups');
        File::ensureDirectoryExists($parent.'/plires/antigrafa');
        File::ensureDirectoryExists($parent.'/full-backups/copies');
        $this->assertFalse(BackupLayout::adopt($parent));
        $this->assertDirectoryExists($parent.'/plires/antigrafa', 'left as it is');
        $this->assertDirectoryExists($parent.'/full-backups/copies');
    }

    public function test_the_names_and_their_patterns(): void
    {
        $this->assertSame(['full-backups', 'arxeio/backups/full-backups'], [BackupDestination::FULL_SUBDIR, BackupDestination::FULL_DEFAULT_DIR]);
        $this->assertSame(['copies', 'store', 'yearly', 'database.sql.gz'], [FullBackups::DIR, FileStore::DIR, YearArchives::DIR, FullBackups::DATABASE]);
        foreach (['full-2026-12-05_210000', 'plires-2026-12-04_210000', 'full-2026-12-05_210000-2'] as $ok) {
            $this->assertMatchesRegularExpression(FullBackups::NAME_PATTERN, $ok);
        }
        $this->assertDoesNotMatchRegularExpression(FullBackups::NAME_PATTERN, '../full-2026-12-05_210000');
        $this->assertMatchesRegularExpression(YearArchives::NAME_PATTERN, 'year-2025.zip');
        $this->assertMatchesRegularExpression(YearArchives::NAME_PATTERN, 'etos-2025.zip');
        $this->assertMatchesRegularExpression(\App\Services\Backups\DailyArchive::NAME_PATTERN, 'daily-2026-12-05_2000.zip');
        $this->assertMatchesRegularExpression(\App\Services\Backups\DailyArchive::NAME_PATTERN, 'imerisio-2026-12-04_2000.zip');
    }
}

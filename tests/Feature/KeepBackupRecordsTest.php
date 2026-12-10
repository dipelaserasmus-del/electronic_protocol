<?php

namespace Tests\Feature;

use App\Models\Config;
use App\Models\FullBackup;

/**
 * Z33 (C27): `./ops.sh restore` (and `update --back`) loads an older database. The in-app backups' records and settings
 * are kept as they are now around the load, as a restore from the page keeps them (FullRestores::KEPT_TABLES): the
 * backups made since stay listed, restorable and pruned; the ones pruned since do not come back.
 */
class KeepBackupRecordsTest extends FeatureTestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = storage_path('framework/testing/kept-'.getmypid().'.json');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    public function test_the_backups_records_and_settings_are_put_back_after_a_load(): void
    {
        $now = FullBackup::create(['name' => 'full-2026-12-09_210000', 'kind' => 'scheduled', 'status' => FullBackup::OK,
            'requested_at' => now(), 'directory' => '/mnt/offsite/full-backups']);
        Config::setConfigValueOf('fullBackupTime', '21:00');
        Config::setConfigValueOf('printMaxRows', '700');

        $this->artisan('backups:keep-records', ['file' => $this->file])->assertSuccessful();
        $this->assertSame('600', substr(sprintf('%o', fileperms($this->file)), -3), 'readable only by whoever wrote it');

        // what the older database brings: a backup pruned since, its settings of then, and other data of then
        FullBackup::query()->delete();
        $pruned = FullBackup::create(['name' => 'full-2026-11-01_210000', 'kind' => 'scheduled', 'status' => FullBackup::OK,
            'requested_at' => now()->subMonth(), 'directory' => '/mnt/offsite/full-backups']);
        Config::setConfigValueOf('fullBackupTime', '23:00');
        Config::setConfigValueOf('printMaxRows', '500');

        $this->artisan('backups:keep-records', ['file' => $this->file, '--put-back' => true])->assertSuccessful();

        $this->assertSame([$now->name], FullBackup::pluck('name')->all(), 'the backups as they were before the load');
        $this->assertNull(FullBackup::find($pruned->id));
        $this->assertSame('21:00', (string) Config::getConfigValueOf('fullBackupTime'));
        $this->assertSame('500', (string) Config::getConfigValueOf('printMaxRows'), 'other settings as the loaded database has them');
    }

    public function test_a_missing_file_changes_nothing_and_says_so(): void
    {
        FullBackup::create(['name' => 'full-2026-11-01_210000', 'kind' => 'scheduled', 'status' => FullBackup::OK, 'requested_at' => now()]);
        $this->artisan('backups:keep-records', ['file' => $this->file, '--put-back' => true])
            ->expectsOutputToContain('δεν διαβάζεται')->assertFailed();
        $this->assertSame(1, FullBackup::count());
    }
}

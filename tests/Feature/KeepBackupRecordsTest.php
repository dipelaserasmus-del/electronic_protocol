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

    public function test_a_database_with_no_backups_records_keeps_nothing_and_the_loaded_ones_stay(): void
    {
        // Z33 (R5): a new PC (install steps 1–4, or step 5's migrate --seed) has no backups' records: kept as «nothing»,
        // not as empty tables, or the put-back after the load would empty the old server's records
        foreach (\App\Services\Backups\FullRestores::KEPT_TABLES as $table) {
            $this->assertSame(0, \Illuminate\Support\Facades\DB::table($table)->count(), $table);
        }
        Config::setConfigValueOf('fullBackupTime', '21:00');   // a new install's own setting

        $this->artisan('backups:keep-records', ['file' => $this->file])->assertSuccessful();

        // the old server's dump: its backups (on the NAS) and their settings
        $old = FullBackup::create(['name' => 'full-2026-12-09_210000', 'kind' => 'scheduled', 'status' => FullBackup::OK,
            'requested_at' => now(), 'directory' => '/mnt/nas/full-backups']);
        Config::setConfigValueOf('fullBackupTime', '22:30');

        $this->artisan('backups:keep-records', ['file' => $this->file, '--put-back' => true])->assertSuccessful();

        $this->assertSame([$old->name], FullBackup::pluck('name')->all(), 'the loaded database\'s backups stay');
        $this->assertSame('22:30', (string) Config::getConfigValueOf('fullBackupTime'), 'and its settings');
    }

    public function test_the_columns_a_newer_version_added_are_left_out(): void
    {
        // Z33 (R6): update --back runs the older code's put-back with the rows the newer version kept (its columns)
        $kept = ['tables' => ['full_backups' => [['id' => 7, 'name' => 'full-2026-12-09_210000', 'kind' => 'scheduled',
            'status' => FullBackup::OK, 'requested_at' => now()->format('Y-m-d H:i:s'), 'a_newer_column' => 'x']]], 'settings' => []];
        file_put_contents($this->file, json_encode($kept));

        $this->artisan('backups:keep-records', ['file' => $this->file, '--put-back' => true])->assertSuccessful();

        $this->assertSame(['full-2026-12-09_210000'], FullBackup::pluck('name')->all());
    }

    public function test_a_put_back_that_fails_leaves_the_loaded_records_as_they_are(): void
    {
        // Z33 (R6): the delete and the inserts are one transaction: a failure (here a duplicate id) after the delete
        // does not leave the tables empty
        $loaded = FullBackup::create(['name' => 'full-2026-11-01_210000', 'kind' => 'scheduled', 'status' => FullBackup::OK, 'requested_at' => now()]);
        $row = ['id' => 7, 'name' => 'full-2026-12-09_210000', 'kind' => 'scheduled', 'status' => FullBackup::OK,
            'requested_at' => now()->format('Y-m-d H:i:s')];
        file_put_contents($this->file, json_encode(['tables' => ['full_backups' => [$row, $row]], 'settings' => [
            ['key' => 'fullBackupTime', 'value' => '04:00']]]));
        Config::setConfigValueOf('fullBackupTime', '21:00');

        $this->artisan('backups:keep-records', ['file' => $this->file, '--put-back' => true])
            ->expectsOutputToContain('they stay as the loaded database has them')->assertFailed();

        $this->assertSame([$loaded->name], FullBackup::pluck('name')->all());
        $this->assertSame('21:00', (string) Config::getConfigValueOf('fullBackupTime'));
    }

    public function test_a_missing_file_changes_nothing_and_says_so(): void
    {
        FullBackup::create(['name' => 'full-2026-11-01_210000', 'kind' => 'scheduled', 'status' => FullBackup::OK, 'requested_at' => now()]);
        $this->artisan('backups:keep-records', ['file' => $this->file, '--put-back' => true])
            ->expectsOutputToContain('is missing or cannot be read')->assertFailed();
        $this->assertSame(1, FullBackup::count());
    }
}

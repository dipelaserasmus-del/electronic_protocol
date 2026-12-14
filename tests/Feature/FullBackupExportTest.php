<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\FullBackup;
use App\Models\Protocol;
use App\Services\Backups\FileStore;
use App\Services\Backups\FullBackupExport;
use App\Services\Backups\FullBackups;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * P05 (owner, 2026-12-05): «an easy way to "convert" a full backup into a normal file structure with a db file for
 * management reasons … through the sysops script». A full backup written out as database.sql.gz and files/<real path>,
 * each file checked against the manifest; nothing in the application changes.
 */
class FullBackupExportTest extends FeatureTestCase
{
    private string $target;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.mysqldump_path' => '/usr/bin/mysqldump']);
        $this->travelTo(CarbonImmutable::parse('2026-12-05 10:00'));
        $this->target = sys_get_temp_dir().'/p05-export-'.bin2hex(random_bytes(3));
        File::ensureDirectoryExists($this->target);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->target);
        parent::tearDown();
    }

    private function backupWithFiles(): FullBackup
    {
        $p = Protocol::factory()->create(['etos' => 2025, 'protocolnum' => 4]);
        Storage::put('arxeio/Φ.12/4-Απόφαση Δ/νσης.pdf', 'the decision');
        Storage::put('arxeio/Φ.12/4-copy.pdf', 'the decision');   // the same content: one stored copy, two files out
        Storage::put('trash/Φ.1/old.pdf', 'in the trash');
        Storage::put('stamp/emblem.png', 'emblem');
        Attachment::create(['protocol_id' => $p->id, 'name' => 'a.pdf', 'savedPath' => 'arxeio/Φ.12/4-Απόφαση Δ/νσης.pdf', 'mimeType' => 'application/pdf']);
        $b = app(FullBackups::class)->makeNow();
        $this->assertSame(FullBackup::OK, $b->status, (string) $b->error);
        $this->travel(1)->seconds();

        return $b;
    }

    public function test_a_backup_becomes_a_database_file_and_its_files_under_their_real_names(): void
    {
        $b = $this->backupWithFiles();
        $before = Storage::allFiles();

        $this->artisan('backups:export', ['backup' => $b->name, 'target' => $this->target])->assertSuccessful();

        $out = $this->target.'/'.$b->name;
        $this->assertSame('the decision', file_get_contents($out.'/files/arxeio/Φ.12/4-Απόφαση Δ/νσης.pdf'));
        $this->assertSame('the decision', file_get_contents($out.'/files/arxeio/Φ.12/4-copy.pdf'));
        $this->assertSame('in the trash', file_get_contents($out.'/files/trash/Φ.1/old.pdf'));
        $this->assertSame('emblem', file_get_contents($out.'/files/stamp/emblem.png'));
        $this->assertStringContainsString('-- Dump completed', gzdecode(file_get_contents($out.'/database.sql.gz')));
        $this->assertSame(FullBackups::readManifest($b->folder()), json_decode(file_get_contents($out.'/manifest.json'), true));
        $readme = file_get_contents($out.'/README.txt');
        foreach ([$b->name, 'database.sql.gz', 'files/', '.env'] as $said) {
            $this->assertStringContainsString($said, $readme);
        }
        $manifest = FullBackups::readManifest($b->folder());
        $this->assertSame(count($manifest['files']), count(File::allFiles($out.'/files')), 'every file of the manifest, and only those');
        $one = collect($manifest['files'])->firstWhere('path', 'arxeio/Φ.12/4-copy.pdf');
        $this->assertSame((int) $one['mtime'], filemtime($out.'/files/arxeio/Φ.12/4-copy.pdf'), 'each file keeps its own time');
        $this->assertSame([], glob($this->target.'/.*.partial') ?: []);
        $this->assertSame($before, Storage::allFiles(), 'nothing in the application changed');
    }

    public function test_a_backup_made_before_the_english_names_exports_the_same_way(): void
    {
        $b = $this->backupWithFiles();
        // its database file under the old name, as R6z left older backups
        rename($b->folder().'/database.sql.gz', $b->folder().'/vasi.sql.gz');
        $m = json_decode(file_get_contents($b->folder().'/manifest.json'), true);
        $m['database']['file'] = 'vasi.sql.gz';
        file_put_contents($b->folder().'/manifest.json', json_encode($m, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $b->update(['manifest_sha256' => null]);   // Z33: a backup that old has no manifest hash in its row

        $this->artisan('backups:export', ['backup' => $b->name, 'target' => $this->target])->assertSuccessful();
        $this->assertFileExists($this->target.'/'.$b->name.'/database.sql.gz', 'written out under the English name');
    }

    /**
     * Review of P05: on a Windows drive «Report.pdf» and «report.pdf» are one name. Two entries that land on the same
     * name (here made so on Linux) are both kept: the second as «… (2).pdf», listed in the README; nothing overwritten.
     */
    public function test_two_files_landing_on_one_name_are_both_kept(): void
    {
        $b = $this->backupWithFiles();
        $m = json_decode(file_get_contents($b->folder().'/manifest.json'), true);
        $emblem = collect($m['files'])->firstWhere('path', 'stamp/emblem.png');
        $m['files'][] = ['path' => 'arxeio/Φ.12/4-copy.pdf'] + $emblem;   // another content under a name already taken
        file_put_contents($b->folder().'/manifest.json', $json = json_encode($m, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $b->update(['manifest_sha256' => hash('sha256', $json)]);   // Z33: as if the backup had been made so

        $this->artisan('backups:export', ['backup' => $b->name, 'target' => $this->target])
            ->expectsOutputToContain('1 file(s) written under another name')->assertSuccessful();

        $out = $this->target.'/'.$b->name;
        $this->assertSame('the decision', file_get_contents($out.'/files/arxeio/Φ.12/4-copy.pdf'), 'the first one is not overwritten');
        $this->assertSame('emblem', file_get_contents($out.'/files/arxeio/Φ.12/4-copy (2).pdf'));
        $this->assertStringContainsString('files/arxeio/Φ.12/4-copy (2).pdf   is   arxeio/Φ.12/4-copy.pdf', file_get_contents($out.'/README.txt'));
    }

    public function test_a_damaged_stored_copy_stops_it_and_leaves_nothing(): void
    {
        $b = $this->backupWithFiles();
        $hash = hash('sha256', 'emblem');
        file_put_contents((new FileStore($b->directory))->path($hash), 'emblXm');   // the same size, other content

        $this->artisan('backups:export', ['backup' => $b->name, 'target' => $this->target])
            ->expectsOutputToContain('stamp/emblem.png')->assertFailed();
        $this->assertSame([], array_values(array_diff(scandir($this->target), ['.', '..'])), 'no half-written folder');
    }

    public function test_it_refuses_an_unknown_backup_an_existing_folder_and_a_missing_target(): void
    {
        $b = $this->backupWithFiles();
        $this->artisan('backups:export', ['backup' => 'full-2020-01-01_000000', 'target' => $this->target])
            ->expectsOutputToContain($b->name)->assertFailed();   // the list of those that can be exported

        File::ensureDirectoryExists($this->target.'/'.$b->name);
        $this->artisan('backups:export', ['backup' => $b->name, 'target' => $this->target])
            ->expectsOutputToContain('exists already: choose another or delete it')->assertFailed();

        $this->artisan('backups:export', ['backup' => $b->name, 'target' => $this->target.'/no/such/folder'])
            ->expectsOutputToContain('/no/such/folder does not exist.')->assertFailed();
    }

    public function test_it_waits_for_a_backup_being_written(): void
    {
        $b = $this->backupWithFiles();
        $lock = \Illuminate\Support\Facades\Cache::lock('full-backup', 60);
        $this->assertTrue($lock->get());
        try {
            $this->artisan('backups:export', ['backup' => $b->name, 'target' => $this->target])
                ->expectsOutputToContain('try again when it is done')->assertFailed();
        } finally {
            $lock->release();
        }
    }

    public function test_a_path_leaving_the_folder_is_refused(): void
    {
        $this->assertFalse(FullBackupExport::safePath('../etc/passwd'));
        $this->assertFalse(FullBackupExport::safePath('/etc/passwd'));
        $this->assertFalse(FullBackupExport::safePath('arxeio/../../x'));
        $this->assertTrue(FullBackupExport::safePath('arxeio/Φ.12/4-Απόφαση Δ/νσης.pdf'));
    }
}

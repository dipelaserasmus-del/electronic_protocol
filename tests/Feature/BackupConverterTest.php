<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\DetachedYear;
use App\Models\FullBackup;
use App\Models\Protocol;
use App\Services\Archive\DetachedLedger;
use App\Services\Backups\FullBackupExport;
use App\Services\Backups\FullBackups;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Support\DetachedYearsFixture;

/**
 * P06 (owner, 2026-12-08): the converter the application puts next to its full backups (convert-to-folders.py) writes a
 * backup out exactly as `./ops.sh export-full` (backups:export) does: the same files under the same names, the same
 * bytes and times, the same database and manifest; the files of a year detached to ΑΡΙΑΔΝΗ left out the same way.
 * Needs python3 (CI's runner has it; the dev container has not: skipped there).
 */
class BackupConverterTest extends FeatureTestCase
{
    use DetachedYearsFixture;

    private string $target;

    protected function setUp(): void
    {
        parent::setUp();
        if (trim((string) shell_exec('command -v python3 2>/dev/null')) === '') {
            $this->markTestSkipped('python3 is not installed here (it is in CI).');
        }
        config(['database.mysqldump_path' => '/usr/bin/mysqldump']);
        $this->travelTo(CarbonImmutable::parse('2026-12-08 10:00'));
        $this->target = sys_get_temp_dir().'/p06-convert-'.bin2hex(random_bytes(3));
        File::ensureDirectoryExists($this->target.'/export');
        File::ensureDirectoryExists($this->target.'/converted');
    }

    protected function tearDown(): void
    {
        if (isset($this->target)) {
            File::deleteDirectory($this->target);
        }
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

    /** @return array{0: int, 1: string} the exit code and what it said */
    private function convert(FullBackup $b, string $into): array
    {
        $script = $b->directory.'/convert-to-folders.py';
        $this->assertFileExists($script, 'put next to the backups by the backup');
        exec(implode(' ', array_map('escapeshellarg', ['python3', $script, $b->name, $into])).' 2>&1', $out, $code);

        return [$code, implode("\n", $out)];
    }

    /** @return array<string, array{0: string, 1: int}> path under files/ => [sha256, mtime] */
    private function tree(string $folder): array
    {
        $tree = [];
        foreach (File::allFiles($folder.'/files', true) as $f) {
            $tree[str_replace('\\', '/', $f->getRelativePathname())] = [hash_file('sha256', $f->getPathname()), $f->getMTime()];
        }
        ksort($tree, SORT_STRING);

        return $tree;
    }

    private function assertSameExport(FullBackup $b): array
    {
        $this->artisan('backups:export', ['backup' => $b->name, 'target' => $this->target.'/export'])->assertSuccessful();
        [$code, $said] = $this->convert($b, $this->target.'/converted');
        $this->assertSame(0, $code, $said);

        $a = $this->target.'/export/'.$b->name;
        $c = $this->target.'/converted/'.$b->name;
        $this->assertSame($this->tree($a), $this->tree($c), 'the same files, bytes and times');
        $this->assertSame(hash_file('sha256', $a.'/database.sql.gz'), hash_file('sha256', $c.'/database.sql.gz'));
        $manifest = json_decode(file_get_contents($a.'/manifest.json'), true);
        $this->assertSame($manifest, json_decode(file_get_contents($c.'/manifest.json'), true));
        $this->assertFileExists($c.'/README.txt');
        $this->assertSame([], glob($this->target.'/converted/.*.partial') ?: [], 'nothing half-written left');

        return $manifest;
    }

    public function test_the_converter_writes_what_ops_sh_export_full_writes(): void
    {
        $p = Protocol::factory()->create(['etos' => 2025, 'protocolnum' => 4]);
        Storage::put('arxeio/Φ.12/4-Απόφαση Δ/νσης.pdf', 'the decision');
        Storage::put('arxeio/Φ.12/4-copy.pdf', 'the decision');   // the same content: one stored copy, two files out
        Storage::put('trash/Φ.1/old.pdf', 'in the trash');
        Storage::put('stamp/emblem.png', 'emblem');
        Attachment::create(['protocol_id' => $p->id, 'name' => 'a.pdf', 'savedPath' => 'arxeio/Φ.12/4-Απόφαση Δ/νσης.pdf', 'mimeType' => 'application/pdf']);
        $b = $this->backup();

        $manifest = $this->assertSameExport($b);
        $this->assertSame(4, count($manifest['files']));
        $this->assertSame('the decision', file_get_contents($this->target.'/converted/'.$b->name.'/files/arxeio/Φ.12/4-Απόφαση Δ/νσης.pdf'));
        $this->assertNotNull(FullBackups::readManifest($b->folder()), 'the backup is only read');

        [$code, $said] = $this->convert($b, $this->target.'/converted');
        $this->assertNotSame(0, $code, 'never over an earlier one');
        $this->assertStringContainsString('υπάρχει ήδη', $said);
    }

    public function test_a_year_detached_to_the_archive_is_left_out_the_same_way(): void
    {
        $this->setting('yearInUse', 2026);
        $this->useArchive();
        $this->twoYears();
        $b = $this->backup();
        $this->detach(2019, DetachedYear::REMOVED);
        app(FullBackups::class)->collect($b->directory);
        DetachedLedger::sync();   // the ledger in the backups' folder: what the converter reads

        $manifest = $this->assertSameExport($b);
        $this->assertSame([2019 => 4], $manifest['released']);
        $this->assertFileDoesNotExist($this->target.'/converted/'.$b->name.'/files/arxeio/Φ.1/2019-2.pdf');
        $this->assertFileExists($this->target.'/converted/'.$b->name.'/files/arxeio/Φ.1/2025-1.pdf');
        $this->assertStringContainsString('2019 (4 files)', file_get_contents($this->target.'/converted/'.$b->name.'/README.txt'));
    }

    public function test_an_encrypted_backup_is_refused_with_the_way_that_works(): void
    {
        config(['backups.key' => \App\Services\Backups\BackupKey::generate(), 'backups.old_keys' => '']);
        $this->setting('fullBackupEncrypt', '1');
        Storage::put('stamp/emblem.png', 'emblem');
        $b = $this->backup();

        [$code, $said] = $this->convert($b, $this->target.'/converted');
        $this->assertSame(3, $code, $said);
        $this->assertStringContainsString('./ops.sh export-full '.$b->name, $said);
        $this->assertSame([], array_values(array_diff(scandir($this->target.'/converted'), ['.', '..'])), 'nothing written');
        // the application's own export opens it
        app(FullBackupExport::class)->export($b, $this->target.'/export');
        $this->assertSame('emblem', file_get_contents($this->target.'/export/'.$b->name.'/files/stamp/emblem.png'));
    }
}

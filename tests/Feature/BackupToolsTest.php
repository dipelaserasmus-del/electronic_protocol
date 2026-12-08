<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\FullBackup;
use App\Models\Protocol;
use App\Services\Backups\BackupDestination;
use App\Services\Backups\BackupKey;
use App\Services\Backups\BackupLayout;
use App\Services\Backups\BackupTools;
use App\Services\Backups\FullBackupExport;
use App\Services\Backups\FullBackups;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * P06 (owner, 2026-12-08): «include some information pertaining to ./ops.sh export-full <backup-name> <folder> along with
 * the full backup so a user who is not necessarily the sysops can "convert" the full backup to regular folders». Each
 * backup's folder holds a README.txt (the three ways to ordinary folders), the backups' folder the conversion tools
 * (resources/backup-tools), kept up to date; nothing about the backups changes.
 */
class BackupToolsTest extends FeatureTestCase
{
    /** The tools the application ships, by name */
    private const TOOLS = ['README.txt', 'convert-to-folders.cmd', 'convert-to-folders.ps1', 'convert-to-folders.py'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.mysqldump_path' => '/usr/bin/mysqldump']);
        $this->travelTo(CarbonImmutable::parse('2026-12-08 10:15:30'));
    }

    private function root(): string
    {
        return Storage::disk('local')->path(BackupDestination::FULL_DEFAULT_DIR);
    }

    private function backup(): FullBackup
    {
        if (! Protocol::where('etos', 2026)->where('protocolnum', 7)->exists()) {
            $p = Protocol::factory()->create(['etos' => 2026, 'protocolnum' => 7, 'thema' => 'Ιδιωτικό θέμα']);
            Storage::put('arxeio/Φ.7/7-Απόφαση.pdf', 'the decision of seven');
            Attachment::create(['protocol_id' => $p->id, 'name' => 'a.pdf', 'savedPath' => 'arxeio/Φ.7/7-Απόφαση.pdf', 'mimeType' => 'application/pdf']);
        }
        $b = app(FullBackups::class)->makeNow();
        $this->assertSame(FullBackup::OK, $b->status, (string) $b->error);
        $this->travel(1)->seconds();

        return $b;
    }

    public function test_every_new_backup_has_a_readme_and_the_folder_has_the_tools(): void
    {
        foreach (self::TOOLS as $tool) {
            $this->assertFileExists(BackupTools::source().'/'.$tool, 'shipped with the application');
        }
        $b = $this->backup();

        $readme = file_get_contents($b->folder().'/'.BackupTools::README);
        foreach ([$b->name, '08/12/2026 10:15', 'Εξαγωγή σε φακέλους', 'full-backups/exports/'.$b->name,
            '..\\..\\convert-to-folders.cmd', 'python3 ../../convert-to-folders.py '.$b->name.' <φάκελος>', './ops.sh export-full '.$b->name.' <φάκελος>',
            './ops.sh export-full '.$b->name.' <folder>', 'database.sql.gz', 'files/', '.env', './ops.sh restore-full'] as $said) {
            $this->assertStringContainsString($said, $readme);
        }
        $this->assertLessThan(strpos($readme, 'Electronic Protocol'), strpos($readme, 'Ηλεκτρονικό Πρωτόκολλο'), 'Greek first, then English');
        $this->assertStringNotContainsString('κρυπτογραφημένο. Μόνο', $readme);
        foreach (['Απόφαση', 'Ιδιωτικό', 'arxeio/'] as $data) {
            $this->assertStringNotContainsString($data, $readme, 'no data in it');
        }
        foreach (explode("\r\n", $readme) as $line) {
            $this->assertLessThanOrEqual(80, mb_strlen($line), "short lines: $line");
        }

        foreach (self::TOOLS as $tool) {
            $this->assertFileEquals(BackupTools::source().'/'.$tool, $this->root().'/'.$tool, "$tool next to the backups, byte for byte");
        }
        $this->assertTrue(is_executable($this->root().'/convert-to-folders.py'));
        $this->assertSame([], glob($this->root().'/.*.tmp') ?: [], 'no temporary file left');
    }

    public function test_an_encrypted_backup_has_one_too_saying_only_the_page_and_ops_sh_open_it(): void
    {
        config(['backups.key' => BackupKey::generate(), 'backups.old_keys' => '']);
        $this->setting('fullBackupEncrypt', '1');
        $b = $this->backup();
        $this->assertTrue($b->encrypted());

        $readme = file_get_contents($b->folder().'/'.BackupTools::README);
        $this->assertStringContainsString('Μόνο οι τρόποι 1 και 3', $readme);
        $this->assertStringContainsString('Only ways 1 and 3', $readme);
        $this->assertStringContainsString('./ops.sh export-full '.$b->name, $readme);
        foreach (['Απόφαση', 'Ιδιωτικό', 'arxeio/', BackupKey::current()->fingerprint] as $data) {
            $this->assertStringNotContainsString($data, $readme, 'no data in it');
        }
        $this->assertFileExists($this->root().'/convert-to-folders.py');
    }

    public function test_the_tools_are_brought_up_to_date_and_never_made_next_to_an_old_layout(): void
    {
        $b = $this->backup();
        file_put_contents($this->root().'/convert-to-folders.py', '# an older version');
        unlink($this->root().'/convert-to-folders.ps1');

        $this->assertSame(2, BackupTools::install($this->root()));
        $this->assertFileEquals(BackupTools::source().'/convert-to-folders.py', $this->root().'/convert-to-folders.py');
        $this->assertFileEquals(BackupTools::source().'/convert-to-folders.ps1', $this->root().'/convert-to-folders.ps1');
        $this->assertSame(0, BackupTools::install($this->root()), 'nothing to do when they are the same');

        // the next backup brings them up to date too
        file_put_contents($this->root().'/README.txt', 'old');
        $this->backup();
        $this->assertFileEquals(BackupTools::source().'/README.txt', $this->root().'/README.txt');
        // P06 review: the first file a Windows user opens, CRLF like each backup's README (.gitattributes, install())
        $this->assertDoesNotMatchRegularExpression("/(?<!\r)\n/", file_get_contents($this->root().'/README.txt'));

        // R6z: a full-backups folder written next to «plires» would stop its rename for ever
        $parent = sys_get_temp_dir().'/p06-legacy-'.bin2hex(random_bytes(3));
        try {
            File::ensureDirectoryExists($parent.'/'.BackupLayout::LEGACY_ROOT.'/antigrafa');
            File::ensureDirectoryExists($parent.'/'.BackupDestination::FULL_SUBDIR);
            $this->assertSame(0, BackupTools::install($parent.'/'.BackupDestination::FULL_SUBDIR));
            $this->assertSame([], array_values(array_diff(scandir($parent.'/'.BackupDestination::FULL_SUBDIR), ['.', '..'])));
            $this->assertSame(0, BackupTools::install($parent.'/missing'), 'not a folder that is not there');
            $this->assertDirectoryDoesNotExist($parent.'/missing');
        } finally {
            File::deleteDirectory($parent);
        }
        $this->assertNotNull($b->fresh());
    }

    public function test_a_backup_made_before_gets_its_readme_at_the_schedulers_next_run(): void
    {
        $b = $this->backup();
        unlink($b->folder().'/'.BackupTools::README);
        unlink($this->root().'/convert-to-folders.cmd');
        // an encrypted one of an older folder layout, known only by its folder
        $old = $this->root().'/'.FullBackups::DIR.'/plires-2020-01-02_030405';
        File::ensureDirectoryExists($old);
        file_put_contents($old.'/'.FullBackups::MANIFEST.'.enc', 'EPBKENC1');
        File::ensureDirectoryExists($this->root().'/'.FullBackups::DIR.'/.full-2026-12-08_101600.partial');   // not a backup

        Cache::forget('backup-tools-refreshed');
        $this->artisan('backups:full')->assertSuccessful();   // the scheduler's minute

        $readme = file_get_contents($b->folder().'/'.BackupTools::README);
        $this->assertStringContainsString('./ops.sh export-full '.$b->name, $readme);
        $this->assertStringContainsString($b->finished_at->format('d/m/Y H:i'), $readme, 'the date of the row');
        $this->assertStringNotContainsString('Μόνο οι τρόποι 1 και 3', $readme);
        $oldReadme = file_get_contents($old.'/'.BackupTools::README);
        $this->assertStringContainsString('02/01/2020 03:04', $oldReadme, 'the date of the name');
        $this->assertStringContainsString('Μόνο οι τρόποι 1 και 3', $oldReadme);
        $this->assertFileDoesNotExist($this->root().'/'.FullBackups::DIR.'/.full-2026-12-08_101600.partial/'.BackupTools::README);
        $this->assertFileEquals(BackupTools::source().'/convert-to-folders.cmd', $this->root().'/convert-to-folders.cmd');

        // once an hour, not every minute
        unlink($b->folder().'/'.BackupTools::README);
        $this->artisan('backups:full')->assertSuccessful();
        $this->assertFileDoesNotExist($b->folder().'/'.BackupTools::README);
        $this->assertSame(1, BackupTools::backfill($this->root()));
        $this->assertFileExists($b->folder().'/'.BackupTools::README);
    }

    public function test_the_readme_and_the_tools_change_nothing_else_about_the_backups(): void
    {
        $b = $this->backup();
        $second = $this->backup();
        $manifest = FullBackups::readManifest($second->folder());
        foreach ($manifest['files'] as $f) {
            $this->assertStringNotContainsString('convert-to-folders', $f['path'], 'the tools are not in a backup');
            $this->assertStringNotContainsString('full-backups', $f['path']);
        }
        $this->assertSame(['arxeio/Φ.7/7-Απόφαση.pdf'], array_values(array_unique(array_column($manifest['files'], 'path'))));

        app(FullBackups::class)->requestVerify($b);
        app(FullBackups::class)->work();
        $this->assertSame([FullBackup::OK, null], [$b->fresh()->verify_status, $b->fresh()->verify_error]);

        // the export (ops.sh export-full) does not carry the backup's README over: it writes its own
        $target = sys_get_temp_dir().'/p06-tools-'.bin2hex(random_bytes(3));
        File::ensureDirectoryExists($target);
        try {
            app(FullBackupExport::class)->export($b, $target);
            $this->assertStringContainsString('written out as an ordinary folder', file_get_contents($target.'/'.$b->name.'/README.txt'));
            $this->assertSame(1, count(File::allFiles($target.'/'.$b->name.'/files')));
        } finally {
            File::deleteDirectory($target);
        }

        $this->assertNull(app(FullBackups::class)->delete($b->fresh()));
        $this->assertDirectoryDoesNotExist($b->folder());
        $this->assertFileExists($this->root().'/convert-to-folders.py', 'the tools stay');
        app(FullBackups::class)->requestVerify($second->fresh());
        app(FullBackups::class)->work();
        $this->assertSame(FullBackup::OK, $second->fresh()->verify_status, 'the store still has what the other backup needs');
    }
}

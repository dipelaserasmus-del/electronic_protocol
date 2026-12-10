<?php

namespace Tests\Feature;

use App\Livewire\BackupPage;
use App\Livewire\SettingsPage;
use App\Models\Attachment;
use App\Models\Config;
use App\Models\FullBackup;
use App\Models\FullRestore;
use App\Models\Protocol;
use App\Models\RestoreTest;
use App\Models\User;
use App\Models\YearArchive;
use App\Services\Backups\BackupKey;
use App\Services\Backups\FileStore;
use App\Services\Backups\FullBackups;
use App\Services\Backups\FullRestores;
use App\Services\Backups\RestoreTests;
use App\Services\Backups\Sealed;
use App\Services\Backups\YearArchives;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * R6u (owner, 2026-12-04): optional encryption of the full backups, for a backup folder others can reach (a NAS, a
 * cloud-sync folder, a USB disk that may be lost). Off by default; the key in .env (BACKUP_KEY), never on the backup
 * disk; the database, every stored file, the manifest and the year archive encrypted; the check, the restore, the test
 * restore and the export read them with the key; backups made before stay readable; the daily zip is not encrypted.
 *
 * A restore and a test restore load dumps, which mysqldump makes from committed rows only: no RefreshDatabase here,
 * each test starts from a fresh, seeded database (as FullRestoreTest).
 */
class BackupEncryptionTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh', ['--seed' => true])->assertSuccessful();
        Storage::fake('local');
        config(['mail.default' => 'array', 'mail.mailers.intra-mail' => ['transport' => 'array'],
            'database.mysqldump_path' => '/usr/bin/mysqldump', 'backups.key' => BackupKey::generate(), 'backups.old_keys' => '']);
        Config::setConfigValueOf('updatesAutoCheck', 0);
        Config::setConfigValueOf('fullBackupEncrypt', '1');
        $this->travelTo(CarbonImmutable::parse('2026-12-05 10:00'));
        $this->admin = User::factory()->admin()->create();
    }

    protected function tearDown(): void
    {
        $this->artisan('up');
        // the tests after this one (RefreshDatabase) expect a clean, seeded database: these rows were committed
        $this->artisan('migrate:fresh', ['--seed' => true]);
        parent::tearDown();
    }

    private function attach(Protocol $p, string $path, string $content): Attachment
    {
        Storage::put($path, $content);

        return Attachment::create(['protocol_id' => $p->id, 'name' => basename($path), 'savedPath' => $path, 'mimeType' => 'application/pdf']);
    }

    private function backup(): FullBackup
    {
        $b = app(FullBackups::class)->makeNow($this->admin->id);
        $this->assertSame(FullBackup::OK, $b->status, (string) $b->error);
        $this->travel(1)->minutes();

        return $b;
    }

    /** Every file under the backups' folder */
    private function backupFiles(FullBackup $b): array
    {
        return array_map(fn ($f) => $f->getPathname(), File::allFiles((string) $b->directory, true));
    }

    public function test_nothing_readable_reaches_the_backup_disk_and_the_backup_checks_good(): void
    {
        $p = Protocol::factory()->create(['protocolnum' => 1, 'etos' => 2026, 'thema' => 'Απόρρητο θέμα πρωτοκόλλου']);
        $this->attach($p, 'arxeio/Φ.1/1-a.pdf', 'SECRET-CONTENT-OF-THE-ATTACHMENT');
        Storage::put('stamp/emblem.png', 'SECRET-EMBLEM');
        $b = $this->backup();

        $folder = $b->folder();
        // P06: and its README.txt (how to get ordinary folders from it), which holds no data
        $this->assertSame([\App\Services\Backups\BackupTools::README, FullBackups::DATABASE.Sealed::SUFFIX, FullBackups::MANIFEST.Sealed::SUFFIX],
            array_values(array_diff(scandir($folder), ['.', '..'])), 'only encrypted files in the backup\'s folder');
        $tools = array_map(fn ($f) => $f->getFilename(), File::files(\App\Services\Backups\BackupTools::source()));
        $this->assertSame(BackupKey::current()->fingerprint, $b->key_fingerprint);
        $this->assertTrue($b->encrypted());
        foreach ($this->backupFiles($b) as $path) {
            $bytes = file_get_contents($path);
            if (dirname($path) === rtrim($b->directory, '/') && in_array(basename($path), $tools, true)) {
                // P06: the conversion tools next to the backups, exactly as the application ships them (no data)
                $this->assertFileEquals(\App\Services\Backups\BackupTools::source().'/'.basename($path), $path);

                continue;
            }
            if ($path !== $folder.'/'.\App\Services\Backups\BackupTools::README) {
                $this->assertTrue(Sealed::isSealed($path), "$path is encrypted");
            }
            foreach (['SECRET-CONTENT', 'SECRET-EMBLEM', 'Απόρρητο', 'CREATE TABLE', 'arxeio/', 'sha256'] as $plain) {
                $this->assertStringNotContainsString($plain, $bytes, "$plain readable in $path");
            }
        }
        $manifest = FullBackups::readManifest($folder);
        $this->assertSame(['cipher' => FullBackups::CIPHER, 'key' => $b->key_fingerprint], $manifest['encryption']);
        $entry = collect($manifest['files'])->firstWhere('path', 'arxeio/Φ.1/1-a.pdf');
        $this->assertSame(hash('sha256', 'SECRET-CONTENT-OF-THE-ATTACHMENT'), $entry['sha256'], 'the manifest keeps the content\'s hash');
        $this->assertFileDoesNotExist($b->directory.'/store/'.substr($entry['sha256'], 0, 2).'/'.$entry['sha256'], 'the store\'s names are not the hashes');
        $this->assertSame([], glob(storage_path('framework').'/backup-*') ?: [], 'the plain dump made on the server is removed');

        app(FullBackups::class)->requestVerify($b);
        app(FullBackups::class)->work();
        $this->assertSame(FullBackup::OK, $b->fresh()->verify_status, (string) $b->fresh()->verify_error);

        $second = $this->backup();
        $this->assertSame(0, $second->new_files, 'each file is still kept once');
    }

    public function test_a_damaged_encrypted_file_fails_the_check(): void
    {
        $this->attach(Protocol::factory()->create(), 'arxeio/Φ.1/1-a.pdf', 'content');
        $b = $this->backup();
        $manifest = FullBackups::readManifest($b->folder());
        $stored = (new FileStore($b->directory, BackupKey::current()))->path($manifest['files'][0]['sha256']);
        $bytes = file_get_contents($stored);
        file_put_contents($stored, substr_replace($bytes, chr(ord($bytes[50]) ^ 1), 50, 1));   // same size, one bit

        app(FullBackups::class)->requestVerify($b);
        app(FullBackups::class)->work();

        $this->assertSame(FullBackup::FAILED, $b->fresh()->verify_status);
        $this->assertStringContainsString('arxeio/Φ.1/1-a.pdf', (string) $b->fresh()->verify_error);
        $this->assertFileDoesNotExist($stored, 'the damaged copy is discarded: the next backup copies the file again');
    }

    public function test_without_the_key_nothing_is_read_and_the_message_names_it(): void
    {
        $this->attach(Protocol::factory()->create(), 'arxeio/Φ.1/1-a.pdf', 'content');
        $b = $this->backup();
        $fingerprint = BackupKey::display($b->key_fingerprint);
        $lost = (string) config('backups.key');
        config(['backups.key' => BackupKey::generate()]);   // .env with another key

        $this->assertNull(FullBackups::readManifest($b->folder()));
        $this->assertStringContainsString($fingerprint, FullBackups::manifestProblem($b->folder()));
        app(FullBackups::class)->requestVerify($b);
        app(FullBackups::class)->work();
        $this->assertStringContainsString($fingerprint, (string) $b->fresh()->verify_error);
        $this->assertNull(app(FullBackups::class)->collect($b->directory), 'the store is not cleaned while a backup cannot be read');
        $this->assertNotSame([], File::allFiles($b->directory.'/store'));
        Livewire::actingAs($this->admin)->test(BackupPage::class)
            ->assertSeeHtml('full-key-missing')->assertDontSeeHtml('/downloadFullBackup/'.$b->id);
        $this->actingAs($this->admin)->get('/downloadFullBackup/'.$b->id)->assertNotFound();

        config(['backups.old_keys' => $lost]);   // ./ops.sh backup-key --new keeps it there
        $this->assertNotNull(FullBackups::readManifest($b->folder()));
    }

    public function test_turned_on_without_a_key_the_backup_fails_and_the_setting_refuses(): void
    {
        config(['backups.key' => '']);
        $b = app(FullBackups::class)->makeNow($this->admin->id);
        $this->assertSame(FullBackup::FAILED, $b->status);
        $this->assertStringContainsString('BACKUP_KEY', (string) $b->error, 'never written unencrypted instead');
        $this->assertSame([], glob($b->directory.'/'.FullBackups::DIR.'/{,.}*', GLOB_BRACE) ? array_values(array_filter(glob($b->directory.'/'.FullBackups::DIR.'/{,.}*', GLOB_BRACE), fn ($f) => ! in_array(basename($f), ['.', '..'], true))) : []);

        Config::setConfigValueOf('fullBackupEncrypt', '0');
        $page = Livewire::actingAs($this->admin)->test(SettingsPage::class, ['section' => 'backups']);
        $page->set('values.fullBackupEncrypt', '1')->call('save')->assertHasErrors('values.fullBackupEncrypt');
        $this->assertSame('0', (string) Config::getConfigValueOf('fullBackupEncrypt'));
        config(['backups.key' => BackupKey::generate()]);
        $page->set('values.fullBackupEncrypt', '1')->call('save')->assertHasNoErrors();
        $this->assertSame('1', (string) Config::getConfigValueOf('fullBackupEncrypt'));
    }

    public function test_backups_made_before_stay_readable_and_turning_it_off_writes_plain_ones_again(): void
    {
        $this->attach(Protocol::factory()->create(), 'arxeio/Φ.1/1-a.pdf', 'content');
        Config::setConfigValueOf('fullBackupEncrypt', '0');
        $plain = $this->backup();
        Config::setConfigValueOf('fullBackupEncrypt', '1');
        $sealed = $this->backup();
        Config::setConfigValueOf('fullBackupEncrypt', '0');
        $again = $this->backup();

        $this->assertFileExists($plain->folder().'/'.FullBackups::MANIFEST);
        $this->assertNull($plain->key_fingerprint);
        $this->assertFileExists($sealed->folder().'/'.FullBackups::MANIFEST.Sealed::SUFFIX);
        $this->assertFileExists($again->folder().'/'.FullBackups::DATABASE);
        $this->assertSame(1, $sealed->new_files, 'the encrypted store holds the file once more, encrypted');
        // one store, both kinds: deleting the plain ones keeps the encrypted backup's files, and the reverse
        $this->assertNull(app(FullBackups::class)->delete($plain));
        $this->assertNull(app(FullBackups::class)->delete($again));
        foreach ([$sealed->fresh()] as $b) {
            app(FullBackups::class)->requestVerify($b);
        }
        app(FullBackups::class)->work();
        $this->assertSame(FullBackup::OK, $sealed->fresh()->verify_status, (string) $sealed->fresh()->verify_error);
    }

    public function test_an_encrypted_backup_is_restored(): void
    {
        $p1 = Protocol::factory()->create(['protocolnum' => 1, 'thema' => 'Πριν από το αντίγραφο']);
        $this->attach($p1, 'arxeio/Φ.1/1-a.pdf', 'version one');
        $b = $this->backup();
        Protocol::factory()->create(['protocolnum' => 2, 'thema' => 'Μετά το αντίγραφο']);
        Storage::put('arxeio/Φ.1/1-a.pdf', 'version two');

        $this->assertNull(app(FullRestores::class)->request($b, $this->admin, 'password', FullRestores::dateOf($b)));
        $this->artisan('backups:full')->assertSuccessful();

        $r = FullRestore::sole();
        $this->assertSame(FullRestore::OK, $r->status, (string) $r->error);
        $this->assertSame(['Πριν από το αντίγραφο'], Protocol::pluck('thema')->all());
        $this->assertSame('version one', Storage::get('arxeio/Φ.1/1-a.pdf'));
        $this->assertNotNull(FullBackup::find($r->safety_backup_id)->key_fingerprint, 'the safety backup is encrypted too');
        $this->assertSame([], glob(storage_path('framework').'/backup-*') ?: [], 'the decrypted dump is removed');
    }

    public function test_the_test_restore_reads_an_encrypted_backup(): void
    {
        $this->attach(Protocol::factory()->create(['protocolnum' => 1]), 'arxeio/Φ.1/1-a.pdf', 'content');
        $this->backup();

        $t = app(RestoreTests::class)->runNow($this->admin->id);

        $this->assertSame(RestoreTest::OK, $t->status, (string) $t->error);
        $this->assertSame(1, $t->results['counts']['protocols']);
    }

    public function test_the_export_writes_it_out_decrypted(): void
    {
        $this->attach(Protocol::factory()->create(), 'arxeio/Φ.1/1-a.pdf', 'the decision');
        $b = $this->backup();
        $target = storage_path('framework/testing-export-'.bin2hex(random_bytes(3)));
        File::ensureDirectoryExists($target);
        try {
            $this->artisan('backups:export', ['backup' => $b->name, 'target' => $target])->assertSuccessful();

            $out = $target.'/'.$b->name;
            $this->assertSame('the decision', file_get_contents($out.'/files/arxeio/Φ.1/1-a.pdf'));
            $this->assertStringContainsString('-- Dump completed', gzdecode(file_get_contents($out.'/database.sql.gz')));
            $manifest = json_decode(file_get_contents($out.'/manifest.json'), true);
            $this->assertSame(FullBackups::DATABASE, $manifest['database']['file']);
            $this->assertArrayNotHasKey('encryption', $manifest);
            $this->assertStringContainsString(BackupKey::display($b->key_fingerprint), file_get_contents($out.'/README.txt'));
        } finally {
            File::deleteDirectory($target);
        }
    }

    public function test_the_year_archive_is_encrypted_and_downloaded_decrypted(): void
    {
        Config::setConfigValueOf('yearArchive', '1');
        Config::setConfigValueOf('yearInUse', '2026');
        $this->attach(Protocol::factory()->create(['etos' => 2025, 'protocolnum' => 7]), 'arxeio/Φ.1/7-a.pdf', 'SECRET-2025');
        $b = $this->backup();

        [$archive] = app(YearArchives::class)->makeDue($b);

        $this->assertSame([YearArchive::OK, 'year-2025.zip.enc'], [$archive->status, $archive->file], (string) $archive->error);
        $this->assertSame($b->key_fingerprint, $archive->key_fingerprint);
        $this->assertTrue(Sealed::isSealed($archive->path()));
        $this->assertFileDoesNotExist($archive->directory.'/year-2025.zip');
        $this->assertSame([], glob(storage_path('framework').'/backup-*') ?: [], 'the plain zip and copies made on the server are removed');

        $response = $this->actingAs($this->admin)->get('/downloadYearArchive/'.$archive->id)->assertOk();
        $this->assertStringContainsString('year-2025.zip', (string) $response->headers->get('content-disposition'));
        $this->assertStringNotContainsString('.enc', (string) $response->headers->get('content-disposition'));
        $zipPath = storage_path('framework/testing-year.zip');
        file_put_contents($zipPath, $response->streamedContent());
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($zipPath) === true);
        $this->assertSame('SECRET-2025', $zip->getFromName('files/arxeio/Φ.1/7-a.pdf'));
        $zip->close();
        @unlink($zipPath);
    }

    /**
     * Z38 (owner, 2026-12-10, question 20; Z33 C28): an encrypted year archive is streamed, each file read decrypted and
     * the zip encrypted as it is written into the backups' folder. Nothing unencrypted is written on the server, so it no
     * longer needs (or asks for) about twice the year's size free there; the archive is whole and every file as stored.
     */
    public function test_an_encrypted_year_archive_is_streamed_without_room_on_the_server(): void
    {
        Config::setConfigValueOf('yearArchive', '1');
        Config::setConfigValueOf('yearInUse', '2026');
        $contents = [];
        foreach ([7 => 'pdf', 8 => 'txt', 9 => 'docx'] as $n => $ext) {
            $contents["arxeio/Φ.1/$n-a.$ext"] = "SECRET-2025-$n ".str_repeat(chr(65 + $n), 200000 + $n);   // over a 64 KB chunk
            $this->attach(Protocol::factory()->create(['etos' => 2025, 'protocolnum' => $n]), "arxeio/Φ.1/$n-a.$ext", $contents["arxeio/Φ.1/$n-a.$ext"]);
        }
        $b = $this->backup();
        $this->assertFalse(property_exists(YearArchives::class, 'freeSpace'), 'the server\'s free space is no longer a condition');
        $before = glob(storage_path('framework').'/*') ?: [];

        [$archive] = app(YearArchives::class)->makeDue($b);

        $this->assertSame([YearArchive::OK, 'year-2025.zip.enc'], [$archive->status, $archive->file], (string) $archive->error);
        $this->assertSame(3, $archive->files);
        $this->assertSame($before, glob(storage_path('framework').'/*') ?: [], 'nothing written on the server');
        $this->assertSame([], glob($archive->directory.'/.*partial') ?: []);
        $this->assertSame([], glob($archive->directory.'/.seal-*') ?: []);
        $this->assertSame($archive->sha256, hash_file('sha256', $archive->path()));

        $zipPath = storage_path('framework/testing-year.zip');
        Sealed::unsealTo($archive->path(), $zipPath);
        try {
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($zipPath, \ZipArchive::CHECKCONS) === true);
            $this->assertSame(5, $zip->numFiles);
            foreach ($contents as $path => $content) {
                $this->assertSame($content, $zip->getFromName('files/'.$path));
            }
            $manifest = json_decode($zip->getFromName('manifest.json'), true);
            $this->assertSame(['protocols' => 3, 'files' => 3], array_intersect_key($manifest['counts'], ['protocols' => 0, 'files' => 0]));
            $this->assertStringStartsWith("\x1f\x8b", (string) $zip->getFromName(\App\Services\Backups\FullBackups::DATABASE), 'the database, decrypted');
            $zip->close();
        } finally {
            @unlink($zipPath);
        }
    }

    /** Z38: the zip's end records give its count of entries, also the Zip64 one */
    public function test_the_count_of_entries_is_read_from_the_end_records(): void
    {
        $eocd = fn (int $count) => "PK\x05\x06".pack('vvvvVVv', 0, 0, $count, $count, 0, 0, 0);
        $this->assertSame(5, YearArchives::entries('anything'.$eocd(5)));
        $zip64 = "PK\x06\x06".pack('P', 44).pack('vvVV', 45, 45, 0, 0).pack('PP', 70000, 70000).pack('PP', 0, 0);
        $locator = "PK\x06\x07".pack('VPV', 0, 0, 1);
        $this->assertSame(70000, YearArchives::entries($zip64.$locator.$eocd(0xFFFF)));
        $this->assertNull(YearArchives::entries('no end records'));
        $this->assertNull(YearArchives::entries(substr($eocd(5), 0, 15)));
    }

    public function test_the_database_is_downloaded_decrypted_and_the_page_shows_the_fingerprint(): void
    {
        $b = $this->backup();

        $response = $this->actingAs($this->admin)->get('/downloadFullBackup/'.$b->id)->assertOk();
        $this->assertStringContainsString('-- Dump completed', gzdecode($response->streamedContent()));

        Livewire::actingAs($this->admin)->test(BackupPage::class)
            ->assertSeeHtml('id="full-encryption"')->assertSee(BackupKey::display($b->key_fingerprint))
            ->assertSeeHtml('full-encrypted')->assertSeeHtml('/downloadFullBackup/'.$b->id);
        $this->artisan('backups:key')->expectsOutputToContain(BackupKey::display($b->key_fingerprint))->assertSuccessful();
    }
}


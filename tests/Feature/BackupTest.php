<?php

namespace Tests\Feature;

use App\Services\DatabaseBackup;
use Illuminate\Support\Facades\Storage;

/**
 * B10: Ρυθμίσεις → Backup produced empty files and still reported success
 * (`mysqldump … | gzip` checked only gzip's exit code; the dump itself failed).
 * R6q: the dump is the full backup's database (DatabaseBackup::dump()); the database-only copies of the page are gone.
 */
class BackupTest extends FeatureTestCase
{
    private string $target;

    protected function setUp(): void
    {
        parent::setUp();
        $this->target = sys_get_temp_dir().'/r6q-dump-'.bin2hex(random_bytes(4)).'.sql.gz';
    }

    protected function tearDown(): void
    {
        @unlink($this->target);
        parent::tearDown();
    }

    private function dump(?string $binary = '/usr/bin/mysqldump'): ?\Throwable
    {
        try {
            (new DatabaseBackup($binary))->dump($this->target);

            return null;
        } catch (\RuntimeException $e) {
            return $e;
        }
    }

    public function test_the_dump_is_complete_and_compressed(): void
    {
        $this->assertNull($this->dump());

        $sql = gzdecode(file_get_contents($this->target));
        $this->assertStringContainsString('CREATE TABLE `protocols`', $sql);
        $this->assertStringContainsString('CREATE TABLE `users`', $sql);
        $this->assertStringContainsString('INSERT INTO `roles`', $sql, 'committed rows are included');
        $this->assertStringContainsString('-- Dump completed', $sql);
    }

    public function test_a_failed_dump_throws_and_leaves_no_file(): void
    {
        config(['database.connections.mysql.password' => 'wrong-password']);

        $this->assertNotNull($this->dump());
        $this->assertFileDoesNotExist($this->target);
    }

    public function test_password_with_shell_characters_is_not_a_problem(): void
    {
        // the old code put the password unquoted into a shell command; this one would have broken it
        config(['database.connections.mysql.password' => 'a b$c&d"e\\f']);

        $this->assertStringContainsString('mysqldump', (string) $this->dump()?->getMessage(), 'only the login fails; nothing is run by a shell');
        $this->assertFileDoesNotExist($this->target);
    }

    public function test_the_path_cannot_run_another_program(): void
    {
        $this->assertSame('/usr/bin/mysqldump', (new DatabaseBackup('/bin/sh'))->binary(), 'falls back to mysqldump on PATH');
        $this->assertSame('/usr/bin/mysqldump', (new DatabaseBackup('/usr/bin/mysqldump; touch /tmp/x'))->binary());
    }

    public function test_wrong_path_falls_back_to_mysqldump_on_path(): void
    {
        $this->assertNull($this->dump('c:\xampp\mysql\bin\mysqldump.exe'));   // R6m: MYSQLDUMP_PATH
        $this->assertFileExists($this->target);
    }

    /** review of R6p: the container's DatabaseBackup runs MYSQLDUMP_PATH (the full backup's database too) */
    public function test_the_container_uses_mysqldump_path(): void
    {
        $dir = sys_get_temp_dir().'/r6p-bin-'.bin2hex(random_bytes(3));
        mkdir($dir);
        symlink('/usr/bin/mysqldump', $dir.'/mysqldump');
        config(['database.mysqldump_path' => $dir.'/mysqldump']);
        try {
            $this->assertSame($dir.'/mysqldump', app(DatabaseBackup::class)->binary());
        } finally {
            @unlink($dir.'/mysqldump');
            @rmdir($dir);
        }
    }

    /** R6q: the database-only copies are gone: no list, no download, no delete, no link */
    public function test_the_database_only_copies_are_gone(): void
    {
        Storage::disk('local')->put(DatabaseBackup::DIR.'/testing_back_20261116120000.sql.gz', gzencode('-- x'));
        $admin = $this->admin();

        $this->actingAs($admin)->get('/downloadBackup/testing_back_20261116120000.sql.gz')->assertNotFound();
        $this->actingAs($admin)->get('/deleteBackup/testing_back_20261116120000.sql.gz')->assertNotFound();
        \Livewire\Livewire::actingAs($admin)->test(\App\Livewire\BackupPage::class)
            ->assertDontSee('testing_back_20261116120000.sql.gz')->assertDontSee('Νέο αντίγραφο');
    }

    /** Codex review on #25: a full disk made gzwrite() fail silently and the backup was still reported as created. */
    public function test_compression_to_a_full_disk_fails_instead_of_reporting_success(): void
    {
        if (! is_writable('/dev/full')) {
            $this->markTestSkipped('/dev/full is not available here');
        }
        $source = tempnam(sys_get_temp_dir(), 'dump');
        file_put_contents($source, str_repeat("INSERT INTO t VALUES (1);\n", 50000)."-- Dump completed\n");
        try {
            $this->expectException(\RuntimeException::class);
            (new DatabaseBackup)->gzip($source, '/dev/full');
        } finally {
            unlink($source);
        }
    }

    public function test_compression_of_a_multi_megabyte_dump_is_verified_and_kept(): void
    {
        $source = tempnam(sys_get_temp_dir(), 'dump');
        $target = $source.'.gz';
        $lines = '';
        for ($i = 0; $i < 60000; $i++) {
            $lines .= "INSERT INTO t VALUES ($i, '".md5((string) $i)."');\n";   // ~3 MB, several 1 MB chunks
        }
        file_put_contents($source, $lines);
        try {
            (new DatabaseBackup)->gzip($source, $target);
            $this->assertSame($lines, gzdecode(file_get_contents($target)));
        } finally {
            @unlink($source);
            @unlink($target);
        }
    }

    public function test_backup_pages_are_for_admins_only(): void
    {
        $this->actingAs($this->writer())->get('/backups')->assertRedirect();
        \Livewire\Livewire::actingAs($this->writer())->test(\App\Livewire\BackupPage::class)->assertForbidden();
        $this->actingAs($this->admin())->get('/backup')->assertNotFound();   // R6c: creating is an action of the page, not a link
    }
}

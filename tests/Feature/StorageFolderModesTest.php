<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * P16 (the owner's rehearsal, 2026-12-11): `./ops.sh backup` and `./ops.sh update` (which starts with a backup) archive
 * storage/app as the server's own user, outside the containers. The folders the application made with Storage were
 * Flysystem's «private» 0700, owned by www-data (stamped/, livewire-tmp/, mail-cache/ after the first previews,
 * uploads and inbox; a new folder Φ.… under arxeio/ after the first protocol filed there), so tar stopped with
 * «Permission denied» and nothing could be updated. The local disk now makes them 0755; files stay readable (0644).
 */
class StorageFolderModesTest extends FeatureTestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('framework/testing/folder-modes-'.getmypid());
        File::deleteDirectory($this->root);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_the_local_disk_makes_folders_every_user_of_the_server_can_read(): void
    {
        // the local disk as the application configures it, in a folder of its own
        $disk = Storage::build(array_merge(config('filesystems.disks.local'), ['root' => $this->root]));
        $old = umask(0022);   // PHP-FPM's and a shell's usual umask
        try {
            $disk->put('arxeio/Φ.99/2026/1-test.pdf', '%PDF-1.4 test');   // a protocol's file in a new folder
            $disk->makeDirectory('stamped');                                // a folder made on its own
            $disk->put('mail-cache/a/b.json', '{}');
        } finally {
            umask($old);
        }

        foreach (['arxeio', 'arxeio/Φ.99', 'arxeio/Φ.99/2026', 'stamped', 'mail-cache', 'mail-cache/a'] as $folder) {
            $mode = fileperms($this->root.'/'.$folder) & 0777;
            $this->assertSame('755', sprintf('%o', $mode), $folder.': readable and enterable by the server\'s user');
        }
        foreach (['arxeio/Φ.99/2026/1-test.pdf', 'mail-cache/a/b.json'] as $file) {
            $mode = fileperms($this->root.'/'.$file) & 0777;
            $this->assertSame(0004, $mode & 0004, $file.': readable by the server\'s user');
            $this->assertSame(0, $mode & 0002, $file.': not writable by others');
        }
    }

    public function test_the_application_and_livewire_use_that_disk(): void
    {
        // the uploads in progress (livewire-tmp/) and every Storage:: call without a disk go to «local»
        $this->assertSame('local', config('filesystems.default'));
        $this->assertContains(config('livewire.temporary_file_upload.disk'), [null, 'local']);
        $this->assertSame('public', config('filesystems.disks.local.directory_visibility'));
    }
}

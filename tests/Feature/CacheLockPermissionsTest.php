<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

/**
 * Z33 (C22): the file cache holds the backups' locks (`full-backup`, the daily one). A root `artisan` (the migration of
 * install.md step 5, `./ops.sh update`, `import-old`, `restore`) used to create a lock's two hashed folders as root 0755,
 * and from then on the scheduler and PHP-FPM (www-data) could never take that lock again: no full backup, check,
 * restore, test restore or export. The folders and files the store makes are open to every user of the container, as
 * the logs' files are (Z25).
 */
class CacheLockPermissionsTest extends FeatureTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/cache-perm-'.getmypid());
        File::deleteDirectory($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_a_lock_taken_by_root_leaves_folders_every_process_can_write(): void
    {
        // the file store as the application configures it, in a folder of its own
        $store = Cache::build(array_merge(config('cache.stores.file'), ['path' => $this->dir]));
        $old = umask(0022);   // a root shell's umask (docker exec may give 0000, which would hide the problem)
        try {
            $lock = $store->lock('full-backup', 600);
            $this->assertTrue($lock->get());
            $lock->release();
            $store->put('some-key', 'value', 60);
        } finally {
            umask($old);
        }

        $folders = File::directories($this->dir);
        $this->assertNotEmpty($folders);
        foreach ($folders as $first) {
            $this->assertSame('0777', substr(sprintf('%o', fileperms($first)), -4), $first);
            foreach (File::directories($first) as $second) {
                $this->assertSame('0777', substr(sprintf('%o', fileperms($second)), -4), $second);
                foreach (File::files($second) as $file) {
                    $this->assertSame(0666, fileperms($file->getPathname()) & 0666, $file->getPathname());
                }
            }
        }
    }
}

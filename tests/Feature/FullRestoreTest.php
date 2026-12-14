<?php

namespace Tests\Feature;

use App\Livewire\BackupPage;
use App\Models\Attachment;
use App\Models\Config;
use App\Models\FullBackup;
use App\Models\FullRestore;
use App\Models\Protocol;
use App\Models\User;
use App\Services\Backups\FileStore;
use App\Services\Backups\FullBackups;
use App\Services\Backups\FullRestores;
use App\Services\Backups\Sealed;
use App\Services\DatabaseBackup;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * R6s (owner, 2026-12-04): restore a full backup from the page. Checked before anything changes; the application
 * closed; a safety backup; the database and the files as at the backup; the backups' records and settings kept; put
 * back on a failure; a newer version's backup refused.
 *
 * A restore drops and loads tables, which a test transaction cannot hold (and mysqldump reads only committed rows), so
 * this test does not use RefreshDatabase: each test starts from a fresh, seeded database.
 */
class FullRestoreTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh', ['--seed' => true])->assertSuccessful();
        Storage::fake('local');
        config(['mail.default' => 'array', 'mail.mailers.intra-mail' => ['transport' => 'array'],
            'database.mysqldump_path' => '/usr/bin/mysqldump']);
        Config::setConfigValueOf('updatesAutoCheck', 0);
        $this->travelTo(CarbonImmutable::parse('2026-12-04 10:00'));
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

    /** A backup with protocol 1 and its file; then protocol 2, the file changed, another file, a setting changed */
    private function scenario(): FullBackup
    {
        $p1 = Protocol::factory()->create(['protocolnum' => 1, 'thema' => 'Πριν από το αντίγραφο']);
        $this->attach($p1, 'arxeio/Φ.1/1-a.pdf', 'version one');
        $b = $this->backup();

        $p2 = Protocol::factory()->create(['protocolnum' => 2, 'thema' => 'Μετά το αντίγραφο']);
        Storage::put('arxeio/Φ.1/1-a.pdf', 'version two');
        $this->attach($p2, 'arxeio/Φ.1/2-b.pdf', 'after the backup');
        Storage::put('stamped/1-x.pdf', 'a stamped copy');
        Config::setConfigValueOf('fullKeepDaily', '3');

        return $b;
    }

    public function test_the_database_and_the_files_go_back_and_the_backups_records_stay(): void
    {
        DB::table('users')->update(['remember_token' => 'remembered-before-the-backup']);
        $b = $this->scenario();
        $claims = app(\App\Services\Mail\InboxClaims::class);
        $claims->remember('INBOX', '1', 42, ['protocol' => '2/2026']);   // an e-mail registered after the backup
        $later = $this->backup();   // a newer backup: still listed after the restore
        // R6v: a test restore's record, newer than the backup, is kept too
        $test = \App\Models\RestoreTest::create(['kind' => 'manual', 'status' => 'ok', 'requested_at' => CarbonImmutable::now()]);
        // P06: and an export to folders
        $export = \App\Models\FullExport::create(['full_backup_id' => $later->id, 'backup_name' => $later->name, 'directory' => $later->directory,
            'status' => 'ok', 'requested_at' => CarbonImmutable::now()]);

        $this->assertNull(app(FullRestores::class)->request($b, $this->admin, 'password', FullRestores::dateOf($b)));
        $this->assertSame(FullRestore::QUEUED, FullRestore::sole()->status);
        $this->artisan('backups:full')->assertSuccessful();   // the scheduler's minute

        $r = FullRestore::sole();
        $this->assertSame(FullRestore::OK, $r->status, (string) $r->error);
        $this->assertSame(['Πριν από το αντίγραφο'], Protocol::pluck('thema')->all(), 'the protocols as at the backup');
        $this->assertSame('version one', Storage::get('arxeio/Φ.1/1-a.pdf'));
        $this->assertFalse(Storage::exists('arxeio/Φ.1/2-b.pdf'), 'a file the backup did not have is removed');
        $this->assertFalse(Storage::exists('stamped/1-x.pdf'), 'stamped copies emptied');
        $this->assertSame('3', (string) Config::getConfigValueOf('fullKeepDaily'), 'the backups\' settings stay as they were');
        $this->assertNotNull(FullBackup::find($later->id), 'the newer backup is still listed');
        $this->assertNotNull(\App\Models\RestoreTest::find($test->id), 'and the test restores');
        $this->assertNotNull(\App\Models\FullExport::find($export->id), 'and the exports to folders');
        $safety = FullBackup::find($r->safety_backup_id);
        $this->assertSame([FullBackup::OK, 'before-restore'], [$safety->status, $safety->kind]);
        $this->assertArrayHasKey('arxeio/Φ.1/2-b.pdf', collect(FullBackups::readManifest($safety->folder())['files'])->keyBy('path')->all(),
            'the state before is in the safety backup');
        $this->assertFalse(app()->isDownForMaintenance(), 'open again');
        $this->assertSame(0, DB::table('sessions')->count(), 'everyone signs in again');
        $this->assertSame(0, DB::table('users')->whereNotNull('remember_token')->count(), 'no «Να με θυμάσαι» cookie still works');
        $this->assertNull($claims->done('INBOX', '1', 42), 'its protocol is gone: the e-mail can be registered again');
        $this->assertStringStartsWith('Επαναφορά αντιγράφου ασφαλείας: ολοκληρώθηκε', app('mail.manager')->mailer('intra-mail')
            ->getSymfonyTransport()->messages()->last()->getOriginalMessage()->getSubject());
    }

    public function test_asked_for_only_with_the_password_and_the_date(): void
    {
        $b = $this->backup();
        $restores = app(FullRestores::class);
        $this->assertSame('Λάθος κωδικός.', $restores->request($b, $this->admin, 'wrong', FullRestores::dateOf($b)));
        $this->assertStringContainsString('Γράψτε την ημερομηνία', $restores->request($b, $this->admin, 'password', '01/01/2020'));
        $this->assertSame(0, FullRestore::count());
        $this->assertNull($restores->request($b, $this->admin, 'password', FullRestores::dateOf($b)));
        $this->assertStringContainsString('περιμένει ή γίνεται ήδη', $restores->request($b, $this->admin, 'password', FullRestores::dateOf($b)));
        $b->update(['verify_status' => FullBackup::FAILED]);
        FullRestore::query()->delete();
        $this->assertStringContainsString('βρήκε προβλήματα', $restores->request($b->fresh(), $this->admin, 'password', FullRestores::dateOf($b)));
    }

    public function test_a_damaged_backup_is_refused_before_anything_changes(): void
    {
        $b = $this->scenario();
        file_put_contents((new FileStore($b->directory))->path(hash('sha256', 'version one')), 'version 1!!');   // same size
        $r = app(FullRestores::class)->performNow($b);

        $this->assertSame(FullRestore::FAILED, $r->status);
        $this->assertStringContainsString('Δεν έγινε καμία αλλαγή', $r->error);
        $this->assertSame(2, Protocol::count(), 'nothing changed');
        $this->assertSame('version two', Storage::get('arxeio/Φ.1/1-a.pdf'));
        $this->assertFalse(app()->isDownForMaintenance());
        $this->assertNull($r->safety_backup_id, 'not even a safety backup was needed');
    }

    /**
     * Z33 (C24, C11): a manifest is a file on the backups' disk (a NAS, a synced folder, a USB disk). An entry whose
     * path leaves storage/app (`../framework/views/<hash>.php`: a compiled view, run on the next page) or points into the
     * backups' own folder makes the manifest damaged: nothing is written, nothing changes.
     */
    public function test_a_manifest_path_outside_the_files_folder_is_refused_and_nothing_is_written(): void
    {
        $b = $this->scenario();
        $payload = '<?php echo "planted";';
        $hash = hash('sha256', $payload);
        $store = new FileStore($b->directory);
        @mkdir(dirname($store->path($hash)), 0777, true);
        file_put_contents($store->path($hash), $payload);
        $base = FullBackups::storageRoot();
        foreach (['../escaped-'.getmypid().'.php', 'arxeio/../../escaped-'.getmypid().'.php', '/tmp/escaped-'.getmypid().'.php',
            './arxeio/x.pdf', 'arxeio/backups/full-backups/store/planted'] as $path) {
            $m = json_decode(file_get_contents($b->folder().'/manifest.json'), true);
            $original = $m;
            $m['files'][] = ['path' => $path, 'sha256' => $hash, 'size' => strlen($payload), 'year' => null];
            file_put_contents($b->folder().'/manifest.json', json_encode($m, JSON_UNESCAPED_UNICODE));
            $b->update(['manifest_sha256' => null]);   // as a backup made before Z33: no hash to compare, the paths still are

            $this->assertNull(FullBackups::readManifest($b->folder()), $path);
            $r = app(FullRestores::class)->performNow($b->fresh());
            $this->assertSame(FullRestore::FAILED, $r->status, $path);
            $this->assertStringContainsString('Δεν έγινε καμία αλλαγή', (string) $r->error, $path);
            $this->assertSame(2, Protocol::count(), 'nothing changed: '.$path);
            $this->assertFileDoesNotExist(dirname($base).'/escaped-'.getmypid().'.php');
            $this->assertFileDoesNotExist('/tmp/escaped-'.getmypid().'.php');
            $this->assertFileDoesNotExist($base.'/arxeio/backups/full-backups/store/planted');
            file_put_contents($b->folder().'/manifest.json', json_encode($original, JSON_UNESCAPED_UNICODE));
            FullRestore::query()->delete();
        }
    }

    public function test_a_backup_of_a_newer_version_is_refused(): void
    {
        $b = $this->scenario();
        $m = json_decode(file_get_contents($b->folder().'/manifest.json'), true);
        $m['last_migration'] = '2099_01_01_000000_a_future_change';
        file_put_contents($b->folder().'/manifest.json', $json = json_encode($m, JSON_UNESCAPED_UNICODE));
        $b->update(['manifest_sha256' => hash('sha256', $json)]);   // Z33: made so by that version, not changed afterwards

        $r = app(FullRestores::class)->performNow($b);
        $this->assertSame(FullRestore::FAILED, $r->status);
        $this->assertStringContainsString('νεότερη έκδοση', $r->error);
        $this->assertSame(2, Protocol::count());
    }

    public function test_a_failure_while_replacing_puts_the_state_before_back(): void
    {
        $b = $this->scenario();
        // the database is replaced, then something fails: the restore must go back to the state before
        $this->app->instance(DatabaseBackup::class, new class('/usr/bin/mysqldump') extends DatabaseBackup {
            public int $loads = 0;

            public function load(string $source, ?string $connection = null): void
            {
                parent::load($source, $connection);
                if (++$this->loads === 1) {
                    throw new \RuntimeException('a disk error in the middle');
                }
            }
        });
        $r = app(FullRestores::class)->performNow($b);

        $this->assertSame(FullRestore::ROLLED_BACK, $r->status, (string) $r->error);
        $this->assertStringContainsString('a disk error in the middle', $r->error);
        $this->assertSame(['Πριν από το αντίγραφο', 'Μετά το αντίγραφο'], Protocol::orderBy('protocolnum')->pluck('thema')->all(), 'as it was before');
        $this->assertSame('version two', Storage::get('arxeio/Φ.1/1-a.pdf'));
        $this->assertTrue(Storage::exists('arxeio/Φ.1/2-b.pdf'));
        $this->assertFalse(app()->isDownForMaintenance(), 'open again');
    }

    /** review of R6s: a load that dies after dropping every table is still rolled back from the safety backup */
    public function test_a_load_that_dies_after_dropping_the_tables_is_rolled_back(): void
    {
        $b = $this->scenario();
        $this->app->instance(DatabaseBackup::class, new class('/usr/bin/mysqldump') extends DatabaseBackup {
            public int $loads = 0;

            public function load(string $source, ?string $connection = null): void
            {
                if (++$this->loads === 1) {   // an import interrupted: the tables dropped, nothing loaded
                    DB::statement('SET FOREIGN_KEY_CHECKS=0');
                    foreach (DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
                        DB::statement('DROP TABLE `'.array_values((array) $row)[0].'`');
                    }
                    DB::statement('SET FOREIGN_KEY_CHECKS=1');
                    throw new \RuntimeException('the import was interrupted');
                }
                parent::load($source, $connection);
            }
        });
        $r = app(FullRestores::class)->performNow($b);

        $this->assertSame(FullRestore::ROLLED_BACK, $r->status, (string) $r->error);
        $this->assertSame(FullRestore::ROLLED_BACK, FullRestore::find($r->id)->status, 'recorded');
        $this->assertSame(['Πριν από το αντίγραφο', 'Μετά το αντίγραφο'], Protocol::orderBy('protocolnum')->pluck('thema')->all());
        $this->assertFalse(app()->isDownForMaintenance());
    }

    /**
     * review of R6s: when the load and the roll-back both fail with no table left, the administrators are still told,
     * and the command the message gives brings the state before back
     */
    public function test_a_restore_and_roll_back_that_both_fail_are_e_mailed_and_recovered_by_folder(): void
    {
        $b = $this->scenario();
        $this->app->instance(DatabaseBackup::class, new class('/usr/bin/mysqldump') extends DatabaseBackup {
            public function load(string $source, ?string $connection = null): void
            {
                DB::statement('SET FOREIGN_KEY_CHECKS=0');
                foreach (DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
                    DB::statement('DROP TABLE `'.array_values((array) $row)[0].'`');
                }
                DB::statement('SET FOREIGN_KEY_CHECKS=1');
                throw new \RuntimeException('the disk is gone');
            }
        });
        $r = app(FullRestores::class)->performNow($b);

        $this->assertSame(FullRestore::FAILED, $r->status);
        $this->assertTrue(app()->isDownForMaintenance(), 'stays closed: its data is half-replaced');
        $mail = app('mail.manager')->mailer('intra-mail')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertStringStartsWith('ΣΦΑΛΜΑ στην επαναφορά', $mail->getSubject());
        $this->assertSame($this->admin->email, $mail->getTo()[0]->getAddress(), 'read before the tables were dropped');

        // review of R6s: the way back the message gives works with no table: the safety backup found by its folder
        $this->assertMatchesRegularExpression('#\./ops\.sh restore-full --recover (\S+/copies/full-[0-9_-]+)#', $r->error);
        preg_match('#--recover (\S+/copies/full-[0-9_-]+)#', $r->error, $m);
        $this->app->forgetInstance(DatabaseBackup::class);
        $this->app->forgetInstance(FullRestores::class);
        $this->assertSame(0, count(DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")), 'no table left');
        $this->artisan('backups:restore', ['--recover' => $m[1]])->assertSuccessful();

        $this->assertSame(['Πριν από το αντίγραφο', 'Μετά το αντίγραφο'], Protocol::orderBy('protocolnum')->pluck('thema')->all(), 'the state before');
        $this->assertSame('version two', Storage::get('arxeio/Φ.1/1-a.pdf'));
        $this->assertFalse(app()->isDownForMaintenance(), 'open again');
        $this->assertSame(FullRestore::FAILED, FullRestore::sole()->status);
        $this->assertStringContainsString('υπεύθυνο του διακομιστή', FullRestore::sole()->error);
        $this->assertSame(FullBackup::OK, FullBackup::where('name', basename($m[1]))->value('status'), 'the safety backup listed as good');
    }

    /**
     * review of R6s: a stored copy damaged without changing its size, which the safety backup reuses unread (the file
     * unchanged since an earlier backup), is made again from the file before the restore removes that file
     */
    /**
     * P08 (owner, 2026-12-09): a whole new machine rebuilt from a full backup alone. The full-backups folder is copied
     * in from elsewhere (a USB disk, the old HDD) to a folder outside storage, as OFFSITE_BACKUP_DIR would be; the new
     * installation has an empty database (no table) and no attachment. The emergency restore by folder needs neither,
     * and brings the protocols, their files and the backup's own record back.
     */
    public function test_a_whole_new_machine_is_rebuilt_from_a_copy_of_the_full_backups_folder(): void
    {
        $b = $this->scenario();
        $usb = sys_get_temp_dir().'/new-machine-'.uniqid();
        $this->copyTree((string) $b->directory, $usb.'/full-backups');
        try {
            // the new machine: no attachment, no backup in its own storage, an empty database
            foreach (Storage::allDirectories() as $dir) {
                Storage::deleteDirectory($dir);
            }
            foreach (Storage::allFiles() as $file) {
                Storage::delete($file);
            }
            DB::statement('SET FOREIGN_KEY_CHECKS=0');
            foreach (DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
                DB::statement('DROP TABLE `'.array_values((array) $row)[0].'`');
            }
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
            $this->assertSame([], Storage::allFiles());

            $this->artisan('backups:restore', ['--recover' => $usb.'/full-backups/copies/'.$b->name])->assertSuccessful();

            $this->assertSame(['Πριν από το αντίγραφο'], Protocol::pluck('thema')->all(), 'the protocols as at the backup');
            $this->assertSame('version one', Storage::get('arxeio/Φ.1/1-a.pdf'), 'the files from the copied store');
            $this->assertSame($usb.'/full-backups', FullBackup::where('name', $b->name)->value('directory'), 'listed in its new place');
            $this->assertSame(FullBackup::OK, FullBackup::where('name', $b->name)->value('status'));
            $this->assertFalse(app()->isDownForMaintenance(), 'open');
        } finally {
            $this->removeTree($usb);
        }
    }

    private function copyTree(string $from, string $to): void
    {
        @mkdir($to, 0777, true);
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($from, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST) as $item) {
            $target = $to.'/'.substr($item->getPathname(), strlen($from) + 1);
            $item->isDir() ? @mkdir($target, 0777, true) : copy($item->getPathname(), $target);
        }
    }

    private function removeTree(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }

    /**
     * R6z: the emergency restore given a folder of the old layout (…/plires/antigrafa/plires-…, as an e-mail sent before
     * the update named it): the folders are renamed first, the backup loaded from its new place, the rows moved.
     */
    public function test_the_emergency_restore_accepts_a_folder_named_before_the_english_names(): void
    {
        $b = $this->scenario();
        $parent = dirname($b->directory);
        $oldName = 'plires-'.substr($b->name, strlen('full-'));
        rename($b->folder(), $b->directory.'/copies/'.$oldName);
        rename($b->directory.'/copies', $b->directory.'/antigrafa');
        rename($b->directory.'/store', $b->directory.'/arxeia');
        rename($b->directory, $parent.'/plires');
        DB::table('full_backups')->update(['directory' => $parent.'/plires']);
        DB::table('full_backups')->where('id', $b->id)->update(['name' => $oldName]);

        $this->artisan('backups:restore', ['--recover' => $parent.'/plires/antigrafa/'.$oldName])->assertSuccessful();

        $this->assertDirectoryDoesNotExist($parent.'/plires');
        $this->assertDirectoryExists($parent.'/full-backups/copies/'.$oldName);
        $this->assertSame(['Πριν από το αντίγραφο'], Protocol::pluck('thema')->all());
        $this->assertSame('version one', Storage::get('arxeio/Φ.1/1-a.pdf'));
        $this->assertSame([$parent.'/full-backups'], DB::table('full_backups')->distinct()->pluck('directory')->all(), 'every row moved');
        $this->assertFalse(app()->isDownForMaintenance());
    }

    public function test_the_safety_backup_is_checked_and_repaired_before_anything_is_replaced(): void
    {
        $b = $this->scenario();
        touch(Storage::path('arxeio/Φ.1/2-b.pdf'), time() - 60);   // older than the next listing: reused unread later
        $later = $this->backup();
        $hash = hash('sha256', 'after the backup');
        $stored = (new FileStore((string) $later->directory))->path($hash);
        file_put_contents($stored, str_repeat('x', strlen('after the backup')));   // the same size, other content

        $r = app(FullRestores::class)->performNow($b);

        $this->assertSame(FullRestore::OK, $r->status, (string) $r->error);
        $this->assertFalse(Storage::exists('arxeio/Φ.1/2-b.pdf'), 'the backup did not have it');
        $this->assertSame($hash, hash_file('sha256', $stored), 'the safety backup can give it back');
    }

    /**
     * review of R6s: a restored file is not given back its old modification time, so the next backup reads it instead
     * of taking it for the safety backup's version (the same size, a time older than that backup's listing)
     */
    public function test_the_next_backup_reads_the_restored_files(): void
    {
        $p1 = Protocol::factory()->create(['protocolnum' => 1]);
        $this->attach($p1, 'arxeio/Φ.1/1-a.pdf', 'version one');
        touch(Storage::path('arxeio/Φ.1/1-a.pdf'), time() - 120);
        $b = $this->backup();
        Storage::put('arxeio/Φ.1/1-a.pdf', 'version two');   // the same size

        $r = app(FullRestores::class)->performNow($b);
        $this->assertSame(FullRestore::OK, $r->status, (string) $r->error);
        $this->assertSame('version one', Storage::get('arxeio/Φ.1/1-a.pdf'));
        $safety = FullBackup::findOrFail($r->fresh()->safety_backup_id);
        $this->assertGreaterThanOrEqual(FullBackups::readManifest($safety->folder())['listed_at'],
            filemtime(Storage::path('arxeio/Φ.1/1-a.pdf')), 'not older than the safety backup\'s listing');

        $next = $this->backup();
        $this->assertSame(hash('sha256', 'version one'),
            collect(FullBackups::readManifest($next->folder())['files'])->keyBy('path')['arxeio/Φ.1/1-a.pdf']['sha256']);
    }

    /** review of R6s: the system operator's restore also waits for a daily backup that is running */
    /**
     * Z33 (C25): the dump is streamed into the `mysql` client, which also runs client commands (`\! <shell command>`,
     * `\. file`) found in its input. A dump changed on the backups' disk must load as SQL only.
     */
    public function test_a_dump_cannot_run_mysql_client_commands(): void
    {
        $marker = sys_get_temp_dir().'/z33-client-command-'.getmypid();
        @unlink($marker);
        $dump = sys_get_temp_dir().'/z33-dump-'.getmypid().'.sql.gz';
        file_put_contents($dump, gzencode("CREATE TABLE z33_probe (id INT);\n\\! touch $marker\nsystem touch $marker\nINSERT INTO z33_probe VALUES (1);\n"));
        try {
            try {
                app(DatabaseBackup::class)->load($dump);
            } catch (\RuntimeException) {
                // refusing the whole dump is as good as loading it as SQL only
            }
            $this->assertFileDoesNotExist($marker, 'a shell command of the dump ran');
        } finally {
            @unlink($dump);
            @unlink($marker);
        }
    }

    /**
     * Z33 (C24, C25, C11): the manifest names the dump and every file with their SHA-256, and the backups' disk can be
     * written by others (a NAS, a synced folder, a USB disk). Its own SHA-256 is kept in the backup's row when it is made:
     * a manifest changed afterwards (a dump and its hash replaced, an entry added, a plain manifest put next to an
     * encrypted one) is refused by the restore, the check, the test restore and the export, before anything is read.
     */
    public function test_a_manifest_changed_after_the_backup_was_made_is_refused(): void
    {
        $b = $this->scenario();
        $this->assertSame(64, strlen((string) $b->fresh()->manifest_sha256));
        $folder = $b->folder();
        $m = json_decode(file_get_contents($folder.'/manifest.json'), true);
        // a dump of the attacker's, with its hash written into the manifest: every hash matches, the manifest does not
        $evil = gzencode("CREATE TABLE z33_planted (id INT);\n");
        file_put_contents($folder.'/'.$m['database']['file'], $evil);
        $m['database']['sha256'] = Sealed::hashFile($folder.'/'.$m['database']['file']);
        $m['database']['size'] = strlen($evil);
        file_put_contents($folder.'/manifest.json', json_encode($m, JSON_UNESCAPED_UNICODE));

        $this->assertNull(FullBackups::manifestOf($b->fresh()));
        $this->assertNotNull(FullBackups::readManifest($folder), 'readable, only not the one the application wrote');
        $r = app(FullRestores::class)->performNow($b->fresh());
        $this->assertSame(FullRestore::FAILED, $r->status);
        $this->assertStringContainsString('άλλαξε μετά', (string) $r->error);
        $this->assertStringContainsString('Δεν έγινε καμία αλλαγή', (string) $r->error);
        $this->assertSame(2, Protocol::count(), 'nothing changed');
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('z33_planted'));

        $test = app(\App\Services\Backups\RestoreTests::class)->runNow();
        $this->assertSame(\App\Models\RestoreTest::FAILED, $test->status);
        $this->assertStringContainsString('άλλαξε μετά', (string) $test->error);
    }

    public function test_the_immediate_restore_waits_for_a_daily_backup(): void
    {
        $b = $this->backup();
        $daily = \Illuminate\Support\Facades\Cache::lock('daily-backup', 60);
        $daily->get();
        try {
            app(FullRestores::class)->performNow($b);
            $this->fail('no exception');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('δοκιμάστε ξανά', $e->getMessage());
        } finally {
            $daily->release();
        }
        $this->assertSame(FullRestore::CANCELLED, FullRestore::sole()->status, 'not left for the scheduler to do later');
    }

    public function test_the_page_confirms_cancels_and_tells(): void
    {
        $b = $this->backup();
        $page = Livewire::actingAs($this->admin)->test(BackupPage::class)
            ->assertSeeHtml('full-restore')
            ->call('askRestore', $b->id)->assertSeeHtml('id="restore-confirm"')->assertSee('χάνεται από την εφαρμογή')
            ->set('restorePassword', 'wrong')->set('restoreDate', FullRestores::dateOf($b))->call('requestRestore')
            ->assertHasErrors('restorePassword');
        $this->assertSame(0, FullRestore::count());
        $page->set('restorePassword', 'password')->set('restoreDate', FullRestores::dateOf($b))->call('requestRestore')
            ->assertHasNoErrors()->assertDispatched('toast', type: 'warning')->assertDontSeeHtml('id="restore-confirm"')
            ->assertSee('Σε αναμονή');
        $r = FullRestore::sole();
        $this->actingAs($this->admin)->get('/home')->assertSee('Ζητήθηκε επαναφορά');
        $this->actingAs(User::factory()->writer()->create())->get('/home')->assertDontSee('Ζητήθηκε επαναφορά');

        Livewire::actingAs($this->admin)->test(BackupPage::class)->call('cancelRestore', $r->id)->assertDispatched('toast', type: 'success');
        $this->assertSame(FullRestore::CANCELLED, $r->fresh()->status);
        $this->artisan('backups:full')->assertSuccessful();
        $this->assertSame(FullRestore::CANCELLED, $r->fresh()->status, 'a cancelled restore is not done');
        Livewire::actingAs(User::factory()->writer()->create())->test(BackupPage::class)->assertForbidden();
    }

    public function test_the_command_for_the_system_operator_and_a_restore_cut_off(): void
    {
        $b = $this->scenario();
        $this->artisan('backups:restore --list')->assertSuccessful()->expectsOutputToContain($b->name);
        $this->artisan('backups:restore', ['backup' => $b->name])->assertSuccessful()->expectsOutputToContain('Restored '.$b->name.'. The backup of the state before it: full-');
        $this->assertSame(1, Protocol::count());

        $cut = FullRestore::create(['full_backup_id' => $b->id, 'backup_name' => $b->name, 'status' => FullRestore::RUNNING,
            'requested_at' => now(), 'started_at' => now()]);
        $this->assertNull(app(FullRestores::class)->work());
        $this->assertSame(FullRestore::FAILED, $cut->fresh()->status, 'the server was switched off during it');
        $this->assertStringContainsString('Διακόπηκε', $cut->fresh()->error);
    }
}

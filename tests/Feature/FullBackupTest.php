<?php

namespace Tests\Feature;

use App\Livewire\BackupPage;
use App\Models\Attachment;
use App\Models\FullBackup;
use App\Models\Protocol;
use App\Services\Backups\BackupDestination;
use App\Services\Backups\FileStore;
use App\Services\Backups\FileVanished;
use App\Services\Backups\FullBackups;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * R6q (owner, 2026-12-04): the full backup. The whole database and every file, as a restore point; each file kept once
 * in a shared store; asked for on the page, made by the scheduler; checked; deleted without losing what other backups
 * need; .env not in it; the database-only copies gone.
 */
class FullBackupTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.mysqldump_path' => '/usr/bin/mysqldump']);
        $this->travelTo(CarbonImmutable::parse('2026-12-04 10:00'));
    }

    private function backups(): FullBackups
    {
        return app(FullBackups::class);
    }

    private function make(): FullBackup
    {
        $b = $this->backups()->makeNow();
        $this->assertNotNull($b);
        $this->travel(1)->seconds();   // a second backup gets its own name

        return $b;
    }

    private function attach(Protocol $p, string $path, string $content): Attachment
    {
        Storage::put($path, $content);

        return Attachment::create(['protocol_id' => $p->id, 'name' => basename($path), 'savedPath' => $path, 'mimeType' => 'application/pdf']);
    }

    /** @return array<string, array{path: string, sha256: string, size: int, year: ?int}> by path */
    private function files(FullBackup $b): array
    {
        $manifest = FullBackups::readManifest($b->folder());
        $this->assertNotNull($manifest, 'manifest.json readable');

        return collect($manifest['files'])->keyBy('path')->all();
    }

    private function storeCount(FullBackup $b): int
    {
        return count(File::allFiles($b->directory.'/'.FileStore::DIR));
    }

    public function test_asked_for_on_the_page_made_by_the_scheduler_with_the_database_and_every_file(): void
    {
        $admin = $this->admin();
        $p = Protocol::factory()->create(['etos' => 2025, 'protocolnum' => 7]);
        $this->attach($p, 'arxeio/Φ.1/7-20250102_a.pdf', 'pdf one');
        Storage::put('trash/Φ.1/old.pdf', 'in the trash');
        Storage::put('stamp/emblem.png', 'emblem');
        Storage::put('stamped/1-abc.pdf', 'disposable');
        Storage::put('mail-cache/default_INBOX/1001/5.eml', 'an e-mail still on the mail server');   // R5zj
        Storage::put('arxeio/backups/daily/daily-2026-12-03_2000.zip', 'a daily archive');
        Storage::put('arxeio/backups/x_back_1.sql.gz', 'an old database copy');

        $page = Livewire::actingAs($admin)->test(BackupPage::class)
            ->assertSee('Το αρχείο .env δεν περιλαμβάνεται')
            ->assertSee('τη στιγμή που αντιγράφεται η βάση δεδομένων')   // owner, 2026-12-04: made while people work
            ->call('requestFull')->assertDispatched('toast', type: 'success')
            ->assertSee('Σε αναμονή')->assertSeeHtml('wire:poll');
        $b = FullBackup::sole();
        $this->assertSame([FullBackup::QUEUED, 'manual', $admin->id], [$b->status, $b->kind, $b->user_id]);
        $page->call('requestFull')->assertDispatched('toast', type: 'warning');   // one at a time
        $this->assertSame(1, FullBackup::count());

        $this->artisan('backups:full')->assertSuccessful();   // the scheduler's minute
        $b->refresh();
        $this->assertSame(FullBackup::OK, $b->status, (string) $b->error);
        $this->assertSame(Storage::disk('local')->path(BackupDestination::FULL_DEFAULT_DIR), $b->directory);
        $this->assertMatchesRegularExpression(FullBackups::NAME_PATTERN, $b->name);

        $files = $this->files($b);
        $this->assertSame(['arxeio/Φ.1/7-20250102_a.pdf', 'stamp/emblem.png', 'trash/Φ.1/old.pdf'], array_keys($files),
            'every file but the backups and the stamped copies');
        $this->assertSame(hash('sha256', 'pdf one'), $files['arxeio/Φ.1/7-20250102_a.pdf']['sha256']);
        $this->assertSame(2025, $files['arxeio/Φ.1/7-20250102_a.pdf']['year'], 'each file knows its protocol year (AR01)');
        $this->assertSame('pdf one', file_get_contents((new FileStore($b->directory))->path(hash('sha256', 'pdf one'))));

        $manifest = FullBackups::readManifest($b->folder());
        $this->assertFalse($manifest['env_included']);
        $this->assertSame([2025], $manifest['scope']['years']);
        $this->assertSame([], $manifest['scope']['detached_years']);
        $this->assertNotNull($manifest['last_migration']);
        $sql = gzdecode(file_get_contents($b->databasePath()));
        $this->assertStringContainsString('CREATE TABLE `protocols`', $sql);
        $this->assertStringContainsString('-- Dump completed', $sql);
        $this->assertSame(hash_file('sha256', $b->databasePath()), $manifest['database']['sha256']);
        $this->assertSame([1, '2025', 3, 3], [$b->protocols, $b->years, $b->files, $b->new_files]);
        $this->assertFileDoesNotExist(storage_path('app/.env'));
        $this->assertSame([], glob($b->directory.'/'.FullBackups::DIR.'/.*.partial', GLOB_ONLYDIR) ?: [], 'no half-written backup');

        \App\Support\SchedulerHeartbeat::beat();   // R6t: with the scheduler running, the page stops refreshing when nothing waits
        Livewire::actingAs($admin)->test(BackupPage::class)->assertSee('Ολοκληρώθηκε')->assertSee('έτη 2025')->assertDontSeeHtml('wire:poll');
        $this->actingAs($admin)->get('/downloadFullBackup/'.$b->id)->assertOk()->assertDownload($b->name.'-database.sql.gz');
        $this->actingAs($this->writer())->get('/downloadFullBackup/'.$b->id)->assertRedirect();
        $this->actingAs($admin)->get('/downloadFullBackup/999')->assertNotFound();
    }

    public function test_each_file_is_kept_once_and_a_new_backup_copies_only_the_new_ones(): void
    {
        $p = Protocol::factory()->create(['etos' => 2026]);
        $this->attach($p, 'arxeio/Φ.1/1-a.pdf', 'same content');
        $this->attach($p, 'arxeio/Φ.2/1-copy.pdf', 'same content');
        $this->attach($p, 'arxeio/Φ.1/2-b.pdf', 'other');
        $first = $this->make();
        $this->assertSame([3, 2], [$first->files, $first->new_files], 'the same content stored once');
        $this->assertSame(2, $this->storeCount($first));

        $this->attach($p, 'arxeio/Φ.1/3-c.pdf', 'new today');
        $second = $this->make();
        $this->assertSame([4, 1, strlen('new today')], [$second->files, $second->new_files, $second->new_bytes]);
        $this->assertSame(3, $this->storeCount($second));
        $this->assertGreaterThanOrEqual(strlen('same contentothernew today'), $second->store_bytes);
    }

    public function test_a_changed_file_is_a_new_version_and_the_older_backup_keeps_the_old_one(): void
    {
        $p = Protocol::factory()->create();
        $this->attach($p, 'arxeio/Φ.1/1-a.pdf', 'version one');
        $first = $this->make();
        $this->travel(1)->minutes();
        Storage::put('arxeio/Φ.1/1-a.pdf', 'version two, longer');
        $second = $this->make();

        $this->assertSame(hash('sha256', 'version one'), $this->files($first)['arxeio/Φ.1/1-a.pdf']['sha256']);
        $this->assertSame(hash('sha256', 'version two, longer'), $this->files($second)['arxeio/Φ.1/1-a.pdf']['sha256']);
        $this->assertSame(1, $second->new_files);
    }

    public function test_deleting_a_backup_keeps_the_files_other_backups_need(): void
    {
        $admin = $this->admin();
        $p = Protocol::factory()->create();
        $this->attach($p, 'arxeio/Φ.1/1-a.pdf', 'kept by both');
        $this->attach($p, 'arxeio/Φ.1/2-b.pdf', 'only in the first');
        $first = $this->make();
        Storage::delete('arxeio/Φ.1/2-b.pdf');
        $second = $this->make();
        $store = new FileStore($first->directory);

        Livewire::actingAs($admin)->test(BackupPage::class)->call('deleteFull', $first->id)->assertDispatched('toast', type: 'success');
        $this->assertNull(FullBackup::find($first->id));
        $this->assertDirectoryDoesNotExist($first->folder());
        $this->assertTrue($store->has(hash('sha256', 'kept by both'), 12), 'the second backup still needs it');
        $this->assertFalse($store->has(hash('sha256', 'only in the first'), 17), 'no backup needs it any more');
        $this->assertSame(1, $this->storeCount($second));

        Livewire::actingAs($this->writer())->test(BackupPage::class)->assertForbidden();
        $this->assertNotNull(FullBackup::find($second->id));
    }

    /**
     * Z33 (C26): the backups' folder may be on a disk others write (a NAS, a USB disk). A backup's folder replaced by a
     * link to storage/app, or a link left as a cut-off backup's «.partial», is removed as a link: what it points to stays.
     */
    public function test_deleting_never_follows_a_link_planted_in_the_backups_folder(): void
    {
        $p = Protocol::factory()->create();
        $this->attach($p, 'arxeio/Φ.1/1-a.pdf', 'an attachment');
        $b = $this->make();
        $folder = $b->folder();
        File::deleteDirectory($folder);
        symlink(Storage::path('arxeio/Φ.1'), $folder);

        $this->assertNull($this->backups()->delete($b));
        $this->assertNull(FullBackup::find($b->id));
        $this->assertFalse(is_link($folder) || file_exists($folder), 'the link is gone');
        $this->assertSame('an attachment', Storage::get('arxeio/Φ.1/1-a.pdf'), 'its target is untouched');

        // a backup cut off, whose «.partial» is a link: closed, the link removed, its target untouched
        $partial = $b->directory.'/'.FullBackups::DIR.'/.full-2026-12-04_090000.partial';
        symlink(Storage::path('arxeio/Φ.1'), $partial);
        $cut = FullBackup::create(['kind' => 'manual', 'status' => FullBackup::RUNNING, 'requested_at' => now(), 'started_at' => now(), 'directory' => $b->directory]);
        $this->backups()->work();
        $this->assertSame(FullBackup::FAILED, $cut->fresh()->status);
        $this->assertFalse(is_link($partial));
        $this->assertSame('an attachment', Storage::get('arxeio/Φ.1/1-a.pdf'));

        // a folder that resolves outside the backups' folder (its parent a link) is refused, not emptied
        $other = $this->make();
        $copies = $other->directory.'/'.FullBackups::DIR;
        rename($copies, $copies.'-real');
        File::ensureDirectoryExists(Storage::path('elsewhere/'.$other->name));
        Storage::put('elsewhere/'.$other->name.'/keep.txt', 'keep');
        symlink(Storage::path('elsewhere'), $copies);
        try {
            $this->assertStringContainsString('δεν επιτρέπει διαγραφή', (string) $this->backups()->delete($other));
            $this->assertSame('keep', Storage::get('elsewhere/'.$other->name.'/keep.txt'));
        } finally {
            unlink($copies);
            rename($copies.'-real', $copies);
        }
    }

    public function test_a_store_with_an_unreadable_manifest_is_not_cleaned(): void
    {
        $p = Protocol::factory()->create();
        $this->attach($p, 'arxeio/Φ.1/1-a.pdf', 'precious');
        $first = $this->make();
        $second = $this->make();
        file_put_contents($first->folder().'/manifest.json', '{broken');

        $this->assertNull($this->backups()->delete($second));
        $this->assertTrue((new FileStore($first->directory))->has(hash('sha256', 'precious'), 8), 'a damaged manifest does not make its files look unneeded');
    }

    public function test_the_check_reads_every_file_again_and_tells_damage(): void
    {
        $admin = $this->admin();
        $p = Protocol::factory()->create();
        $this->attach($p, 'arxeio/Φ.1/1-a.pdf', 'good content');
        $b = $this->make();

        Livewire::actingAs($admin)->test(BackupPage::class)->call('verifyFull', $b->id)->assertDispatched('toast', type: 'success');
        $this->assertSame(FullBackup::QUEUED, $b->fresh()->verify_status);
        $this->backups()->work();
        $this->assertSame(FullBackup::OK, $b->fresh()->verify_status);
        $mails = count($this->sentMails('intra-mail'));

        file_put_contents((new FileStore($b->directory))->path(hash('sha256', 'good content')), 'bad content!');   // same size, other bytes
        $this->backups()->requestVerify($b->fresh());
        $this->backups()->work();
        $b->refresh();
        $this->assertSame(FullBackup::FAILED, $b->verify_status);
        $this->assertStringContainsString('arxeio/Φ.1/1-a.pdf', $b->verify_error);
        $this->assertCount($mails + 1, $this->sentMails('intra-mail'));
        $this->assertStringStartsWith('ΣΦΑΛΜΑ στον έλεγχο', $this->sentMails('intra-mail')->last()->getOriginalMessage()->getSubject());
        $this->actingAs($admin)->get('/home')->assertSee('daily-backup-alert', false)->assertSee('βρήκε προβλήματα');
        $this->actingAs($admin)->post('/fullBackupSeen/'.$b->id)->assertRedirect();
        $this->actingAs($admin)->get('/home')->assertDontSee('daily-backup-alert', false);
    }

    public function test_a_failure_leaves_nothing_half_written_and_is_told(): void
    {
        $admin = $this->admin();
        Protocol::factory()->create();
        config(['database.connections.mysql.password' => 'wrong-password']);
        $b = $this->backups()->makeNow();

        $this->assertSame(FullBackup::FAILED, $b->status);
        $this->assertStringContainsString('mysqldump', $b->error);
        $this->assertSame([], glob($b->directory.'/'.FullBackups::DIR.'/*') ?: [], 'no backup folder');
        $this->assertSame([], glob($b->directory.'/'.FullBackups::DIR.'/.*.partial') ?: [], 'no half-written one');
        $subject = $this->sentMails('intra-mail')->last()->getOriginalMessage()->getSubject();
        $this->assertStringStartsWith('ΣΦΑΛΜΑ στο πλήρες αντίγραφο ασφαλείας 04/12/2026', $subject);
        $this->actingAs($this->writer())->get('/home')->assertDontSee('daily-backup-alert', false);
        $this->actingAs($admin)->get('/home')->assertSee('daily-backup-alert', false)->assertSee('απέτυχε');
        $this->actingAs($this->writer())->post('/fullBackupSeen/'.$b->id);
        $this->assertNull($b->fresh()->alert_seen_at, 'only administrators');
        $this->actingAs($admin)->post('/fullBackupSeen/'.$b->id)->assertRedirect();
        $this->actingAs($admin)->get('/home')->assertDontSee('daily-backup-alert', false);
    }

    public function test_the_chosen_folder_is_used_and_an_unavailable_one_fails_without_a_copy_on_the_same_disk(): void
    {
        $dir = sys_get_temp_dir().'/r6q-offsite-'.bin2hex(random_bytes(3));
        $this->setting('dailyBackupDir', $dir);
        Protocol::factory()->create();
        Storage::put('arxeio/Φ.1/1-a.pdf', 'x');
        try {
            $b = $this->make();
            $this->assertSame(FullBackup::OK, $b->status, (string) $b->error);
            $this->assertSame($dir.'/full-backups', $b->directory);
            $this->assertFileExists($b->folder().'/manifest.json');

            $this->setting('dailyBackupDir', '/proc/no-such-disk');
            $failed = $this->make();
            $this->assertSame(FullBackup::FAILED, $failed->status);
            $this->assertStringContainsString('/proc/no-such-disk', $failed->error);
            $this->assertDirectoryDoesNotExist(Storage::disk('local')->path(BackupDestination::FULL_DEFAULT_DIR), 'no fall-back: it would copy every file again');
        } finally {
            File::deleteDirectory($dir);
        }
    }

    public function test_one_at_a_time_and_a_backup_cut_off_is_closed_as_failed(): void
    {
        $lock = Cache::lock('full-backup', 60);
        $lock->get();
        $this->backups()->request(null);
        $this->assertSame([], $this->backups()->work(), 'another one is running');
        $this->assertSame('Γίνεται ένα αντίγραφο ή ένας έλεγχος· δοκιμάστε όταν τελειώσει.',
            $this->backups()->delete(FullBackup::create(['kind' => 'manual', 'status' => FullBackup::FAILED, 'requested_at' => now()])));
        $lock->release();
        FullBackup::query()->delete();

        // the server was switched off while one was being written
        $root = Storage::disk('local')->path(BackupDestination::FULL_DEFAULT_DIR);
        File::ensureDirectoryExists($root.'/copies/.full-2026-12-04_090000.partial');
        $cut = FullBackup::create(['kind' => 'manual', 'status' => FullBackup::RUNNING, 'requested_at' => now(), 'started_at' => now(), 'directory' => $root]);
        $this->backups()->work();
        $this->assertSame(FullBackup::FAILED, $cut->fresh()->status);
        $this->assertStringContainsString('Διακόπηκε', $cut->fresh()->error);
        $this->assertDirectoryDoesNotExist($root.'/copies/.full-2026-12-04_090000.partial');
    }

    public function test_a_file_gone_before_it_is_copied_is_left_out(): void
    {
        $this->expectException(FileVanished::class);
        (new FileStore(sys_get_temp_dir().'/r6q-store-'.bin2hex(random_bytes(3))))->put('/no/such/file.pdf');
    }

    /** review of R6q (P1): a file moved to the trash just after the database copy is still under the path the copy names */
    public function test_a_file_moved_to_the_trash_after_the_database_copy_is_kept_at_its_old_path(): void
    {
        $p = Protocol::factory()->create(['etos' => 2026]);
        $a = $this->attach($p, 'arxeio/Φ.1/1-a.pdf', 'moved during the backup');
        $this->app->instance(\App\Services\DatabaseBackup::class, new class('/usr/bin/mysqldump', $a) extends \App\Services\DatabaseBackup {
            public function __construct(?string $binary, private Attachment $a) { parent::__construct($binary); }

            public function dump(string $target): void
            {
                parent::dump($target);   // the database copy still has the file at arxeio/…
                app(\App\Services\Attachments\Trash::class)->trash($this->a);
            }
        });

        $b = app(FullBackups::class)->makeNow();
        $this->assertSame(FullBackup::OK, $b->status, (string) $b->error);
        $files = $this->files($b);
        $this->assertArrayHasKey('arxeio/Φ.1/1-a.pdf', $files, 'where the database copy says it is');
        $this->assertSame(hash('sha256', 'moved during the backup'), $files['arxeio/Φ.1/1-a.pdf']['sha256']);
        $this->assertArrayHasKey('trash/Φ.1/1-a.pdf', $files, 'and where it is now');
    }

    /** review of R6q (P1): a stored copy damaged without changing size is not reused once found */
    public function test_a_damaged_stored_copy_is_replaced_from_the_disk(): void
    {
        $p = Protocol::factory()->create();
        $this->attach($p, 'arxeio/Φ.1/1-a.pdf', 'good content');
        $first = $this->make();
        $store = new FileStore($first->directory);
        $hash = hash('sha256', 'good content');
        file_put_contents($store->path($hash), 'bad content!');   // same size

        $this->backups()->requestVerify($first);
        $this->backups()->work();
        $this->assertSame(FullBackup::FAILED, $first->fresh()->verify_status);

        $second = $this->make();
        $this->assertTrue($store->intact($hash, 12), 'copied again from the disk');
        $this->backups()->requestVerify($second);
        $this->backups()->work();
        $this->assertSame(FullBackup::OK, $second->fresh()->verify_status);

        // a copy damaged unnoticed is repaired when the same content is copied again
        file_put_contents($store->path($hash), 'bad content!');
        $this->attach($p, 'arxeio/Φ.2/1-same.pdf', 'good content');
        $this->make();
        $this->assertTrue($store->intact($hash, 12));
    }

    /** review of R6q (P2): a file that is there but cannot be read fails the backup instead of being left out */
    public function test_an_unreadable_file_fails_the_backup(): void
    {
        // a socket is there (file_exists) but cannot be opened, even by root, as a file without permission cannot
        $sock = sys_get_temp_dir().'/r6q-unreadable-'.bin2hex(random_bytes(3));
        $server = stream_socket_server('unix://'.$sock);
        try {
            (new FileStore(sys_get_temp_dir().'/r6q-store-'.bin2hex(random_bytes(3))))->put($sock);
            $this->fail('no exception');
        } catch (FileVanished) {
            $this->fail('taken for a file that is gone');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Δεν διαβάζεται το αρχείο', $e->getMessage());
        } finally {
            fclose($server);
            @unlink($sock);
        }
    }

    /** review of R6q: the application's files, or a folder holding them, cannot be the backups' folder */
    public function test_the_folder_cannot_hold_the_applications_files(): void
    {
        foreach ([storage_path('app'), storage_path(), base_path(), Storage::disk('local')->path('')] as $dir) {
            $this->assertStringContainsString('Όχι ο φάκελος των αρχείων της εφαρμογής', (string) BackupDestination::problem($dir), $dir);
        }
        $this->setting('dailyBackupDir', storage_path());   // saved before this rule
        Protocol::factory()->create();
        $b = $this->backups()->makeNow();
        $this->assertSame(FullBackup::FAILED, $b->status, 'not a «good» backup without files');
    }

    /** review of R6q: a damaged manifest fails its check instead of leaving it running and blocking the others */
    public function test_a_damaged_manifest_fails_the_check_and_the_next_ones_run(): void
    {
        $p = Protocol::factory()->create();
        $this->attach($p, 'arxeio/Φ.1/1-a.pdf', 'content');
        $bad = $this->make();
        $good = $this->make();
        $m = json_decode(file_get_contents($bad->folder().'/manifest.json'), true);
        $m['files'][0]['sha256'] = '../../etc/passwd';
        file_put_contents($bad->folder().'/manifest.json', json_encode($m));

        $this->backups()->requestVerify($bad->fresh());
        $this->backups()->requestVerify($good->fresh());
        $this->backups()->work();
        $this->assertSame(FullBackup::FAILED, $bad->fresh()->verify_status);
        $this->assertStringContainsString('manifest.json', $bad->fresh()->verify_error);
        $this->assertSame(FullBackup::OK, $good->fresh()->verify_status, 'the next check ran');
    }

    /** review of R6q: a manifest wrong about a good stored copy fails its own check, never removes the shared copy */
    public function test_a_wrong_size_in_a_manifest_does_not_remove_a_shared_copy(): void
    {
        $p = Protocol::factory()->create();
        $this->attach($p, 'arxeio/Φ.1/1-a.pdf', 'shared content');
        $damaged = $this->make();
        $intact = $this->make();
        $m = json_decode(file_get_contents($damaged->folder().'/manifest.json'), true);
        $m['files'][0]['size'] = 999;
        file_put_contents($damaged->folder().'/manifest.json', $json = json_encode($m, JSON_UNESCAPED_UNICODE));
        $damaged->update(['manifest_sha256' => hash('sha256', $json)]);   // Z33: written so by the application, not changed later

        $this->backups()->requestVerify($damaged->fresh());
        $this->backups()->work();
        $this->assertSame(FullBackup::FAILED, $damaged->fresh()->verify_status);
        $this->assertTrue((new FileStore($intact->directory))->intact(hash('sha256', 'shared content'), 14), 'the good copy stays');
        $this->backups()->requestVerify($intact->fresh());
        $this->backups()->work();
        $this->assertSame(FullBackup::OK, $intact->fresh()->verify_status);
    }

    /** review of R6q (P1): backups that cannot be listed or read never make the clean-up remove every stored file */
    public function test_backups_that_cannot_be_listed_keep_the_store(): void
    {
        $p = Protocol::factory()->create();
        $this->attach($p, 'arxeio/Φ.1/1-a.pdf', 'precious');
        $first = $this->make();
        $second = $this->make();
        $store = new FileStore($first->directory);

        // a backup folder gone from view (moved, not readable): the database still counts it
        rename($first->folder(), $first->directory.'/hidden-'.$first->name);
        $this->assertNull($this->backups()->collect($first->directory), 'fewer manifests than backups');
        $this->assertTrue($store->has(hash('sha256', 'precious'), 8));

        // the folder of the backups itself cannot be listed
        rename($first->directory.'/hidden-'.$first->name, $first->folder());
        File::moveDirectory($first->directory.'/copies', $first->directory.'/copies-moved');
        file_put_contents($first->directory.'/copies', 'not a folder');
        $this->assertNull($this->backups()->collect($first->directory));
        $this->assertTrue($store->has(hash('sha256', 'precious'), 8));
    }

    /** review of R6s: a file rewritten in the second it was listed (same size, same mtime) is read again, not trusted */
    public function test_a_file_not_older_than_the_listing_is_read_again(): void
    {
        $p = Protocol::factory()->create();
        $path = 'arxeio/Φ.1/1-a.pdf';
        $this->attach($p, $path, 'aaaa');
        $when = time() + 100;   // not older than any listing of this test: as a file written in the listing's second
        touch(Storage::path($path), $when);
        $this->make();

        Storage::put($path, 'bbbb');   // same size
        touch(Storage::path($path), $when);   // same mtime
        $second = $this->make();
        $this->assertSame(hash('sha256', 'bbbb'), $this->files($second)[$path]['sha256'], 'the new content, not the old one by its size and time');
    }

    public function test_the_command_and_the_schedule(): void
    {
        Protocol::factory()->create();
        $this->artisan('backups:full --now')->assertSuccessful()->expectsOutputToContain('Ολοκληρώθηκε');
        $this->artisan('backups:full --list')->assertSuccessful()->expectsOutputToContain(' ok ');

        $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->command, 'backups:full'));
        $this->assertNotNull($event, 'routes/console.php');
        $this->assertSame('* * * * *', $event->expression);
        $this->assertTrue($event->runInBackground, 'a long first backup does not hold up the daily one');
        $this->assertFalse($event->evenInMaintenanceMode, 'not while ops.sh restores');
    }

    public function test_the_daily_backups_database_option_is_gone(): void
    {
        $this->actingAs($this->admin())->get('/settings?section=backups')->assertOk()
            ->assertDontSee('Μαζί και ολόκληρη η βάση δεδομένων');
    }
}

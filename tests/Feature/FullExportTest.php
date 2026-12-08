<?php

namespace Tests\Feature;

use App\Livewire\BackupPage;
use App\Models\Attachment;
use App\Models\FullBackup;
use App\Models\FullExport;
use App\Models\Protocol;
use App\Services\Backups\BackupKey;
use App\Services\Backups\FileStore;
use App\Services\Backups\FullBackups;
use App\Services\Backups\FullExports;
use App\Services\Backups\FullRestores;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * P06 (owner, 2026-12-08): «Εξαγωγή σε φακέλους» on the backups page: an administrator asks, the scheduler writes the
 * backup out as ordinary folders into <backups folder>/exports/<name> (as ./ops.sh export-full); one at a time,
 * cancelled, deleted (only its own folder), a banner when it fails.
 */
class FullExportTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.mysqldump_path' => '/usr/bin/mysqldump']);
        $this->travelTo(CarbonImmutable::parse('2026-12-08 10:00'));
    }

    protected function tearDown(): void
    {
        FullExports::$freeSpace = null;
        parent::tearDown();
    }

    private function backupWithFiles(): FullBackup
    {
        $p = Protocol::factory()->create(['etos' => 2025, 'protocolnum' => 4]);
        Storage::put('arxeio/Φ.12/4-Απόφαση Δ/νσης.pdf', 'the decision');
        Storage::put('arxeio/Φ.12/4-copy.pdf', 'the decision');
        Storage::put('trash/Φ.1/old.pdf', 'in the trash');
        Storage::put('stamp/emblem.png', 'emblem');
        Attachment::create(['protocol_id' => $p->id, 'name' => 'a.pdf', 'savedPath' => 'arxeio/Φ.12/4-Απόφαση Δ/νσης.pdf', 'mimeType' => 'application/pdf']);
        $b = app(FullBackups::class)->makeNow();
        $this->assertSame(FullBackup::OK, $b->status, (string) $b->error);
        $this->travel(1)->seconds();

        return $b;
    }

    private function out(FullBackup $b): string
    {
        return $b->directory.'/'.FullExports::DIR.'/'.$b->name;
    }

    private function exported(FullBackup $b): FullExport
    {
        $this->assertNull(app(FullExports::class)->request($b, $this->admin()));
        $this->artisan('backups:full')->assertSuccessful();
        $e = FullExport::latest('id')->first();
        $this->assertSame(FullExport::OK, $e->status, (string) $e->error);

        return $e;
    }

    public function test_asked_for_on_the_page_written_by_the_scheduler_as_ordinary_folders(): void
    {
        $b = $this->backupWithFiles();
        $admin = $this->admin();
        $page = Livewire::actingAs($admin)->test(BackupPage::class)
            ->assertSeeHtml('full-export')
            ->assertSee('Να γραφτεί το αντίγραφο της 08/12/2026 ως κανονικοί φάκελοι στο '.$this->out($b).'; Θα χρειαστούν περίπου')
            ->assertDontSee('Η εξαγωγή ΔΕΝ θα είναι κρυπτογραφημένη')
            ->assertDontSeeHtml('id="exports-table"');

        $page->call('requestExport', $b->id)
            ->assertDispatched('toast', message: 'Η εξαγωγή σε φακέλους ξεκινά μέσα σε ένα λεπτό. Η σελίδα δείχνει την πρόοδό της.', type: 'success')
            ->assertSeeHtml('id="exports-table"')->assertSeeHtml('data-status="queued"')->assertSee('Σε αναμονή')
            ->assertSeeHtml('wire:poll')
            ->assertDontSeeHtml('full-export"', 'no second one while one waits');
        $page->call('requestExport', $b->id)->assertDispatched('toast', message: 'Μια εξαγωγή περιμένει ή γίνεται ήδη· μία κάθε φορά.', type: 'warning');
        $e = FullExport::sole();
        $this->assertSame([FullExport::QUEUED, $b->id, $b->name, $b->directory, $admin->id], [$e->status, $e->full_backup_id, $e->backup_name, $e->directory, $e->user_id]);
        $appFiles = fn () => array_values(array_filter(Storage::allFiles(), fn ($f) => ! str_starts_with($f, 'arxeio/backups/')));
        $before = $appFiles();

        $this->artisan('backups:full')->expectsOutputToContain('Εξαγωγή σε φακέλους ('.$b->name.'): ok')->assertSuccessful();   // the scheduler's minute

        $e->refresh();
        $out = $this->out($b);
        $this->assertSame([FullExport::OK, $out, 4, 0, null], [$e->status, $e->folder, $e->files, $e->renamed, $e->progress], (string) $e->error);
        $this->assertSame(strlen('the decision') * 2 + strlen('in the trash') + strlen('emblem'), $e->bytes);
        $this->assertSame('the decision', file_get_contents($out.'/files/arxeio/Φ.12/4-Απόφαση Δ/νσης.pdf'));
        $this->assertSame('the decision', file_get_contents($out.'/files/arxeio/Φ.12/4-copy.pdf'));
        $this->assertSame('in the trash', file_get_contents($out.'/files/trash/Φ.1/old.pdf'));
        $this->assertSame('emblem', file_get_contents($out.'/files/stamp/emblem.png'));
        $this->assertStringContainsString('-- Dump completed', gzdecode(file_get_contents($out.'/database.sql.gz')));
        $this->assertSame(FullBackups::readManifest($b->folder()), json_decode(file_get_contents($out.'/manifest.json'), true));
        $this->assertStringContainsString($b->name, file_get_contents($out.'/README.txt'));
        $this->assertSame([], glob($b->directory.'/'.FullExports::DIR.'/.*.partial') ?: []);
        $this->assertSame($before, $appFiles(), 'nothing in the application changed');

        $page->call('$refresh')->assertSeeHtml('data-status="ok"')->assertSee('Ολοκληρώθηκε')->assertSee($out)
            ->assertSee('4 αρχεία')->assertSee($b->directory.'/'.FullExports::DIR);
        // the next full backup leaves the export out (it is inside the backups' folder)
        $next = app(FullBackups::class)->makeNow();
        $this->assertSame(FullBackup::OK, $next->status, (string) $next->error);
        foreach (FullBackups::readManifest($next->folder())['files'] as $f) {
            $this->assertStringNotContainsString(FullExports::DIR.'/', $f['path']);
        }
        // a second export of the same backup: the first one is deleted first
        $this->assertSame('Η εξαγωγή αυτού του αντιγράφου υπάρχει ήδη ('.$out.')· διαγράψτε την πρώτα.', app(FullExports::class)->request($b, $admin));
    }

    public function test_an_encrypted_backup_is_written_out_decrypted_and_the_confirmation_says_so(): void
    {
        config(['backups.key' => BackupKey::generate(), 'backups.old_keys' => '']);
        $this->setting('fullBackupEncrypt', '1');
        $b = $this->backupWithFiles();
        $this->assertTrue($b->encrypted());
        Livewire::actingAs($this->admin())->test(BackupPage::class)
            ->assertSee('Η εξαγωγή ΔΕΝ θα είναι κρυπτογραφημένη: όποιος έχει τον φάκελο διαβάζει τα αρχεία.');

        $this->exported($b);
        $out = $this->out($b);
        $this->assertSame('the decision', file_get_contents($out.'/files/arxeio/Φ.12/4-copy.pdf'));
        $this->assertStringContainsString('-- Dump completed', gzdecode(file_get_contents($out.'/database.sql.gz')));
        $manifest = json_decode(file_get_contents($out.'/manifest.json'), true);
        $this->assertArrayNotHasKey('encryption', $manifest);
        $this->assertSame(FullBackups::DATABASE, $manifest['database']['file']);

        // without its key in .env the button is not shown and a request is refused
        File::deleteDirectory($out);
        config(['backups.key' => BackupKey::generate()]);
        Livewire::actingAs($this->admin())->test(BackupPage::class)->assertDontSeeHtml('full-export"');
        $this->assertStringContainsString('που δεν υπάρχει στο .env', (string) app(FullExports::class)->request($b->fresh(), $this->admin()));
    }

    public function test_cancelled_while_waiting_or_while_written(): void
    {
        $b = $this->backupWithFiles();
        $admin = $this->admin();
        $page = Livewire::actingAs($admin)->test(BackupPage::class)->call('requestExport', $b->id);
        $page->call('cancelExport', FullExport::sole()->id)->assertDispatched('toast', message: 'Ακυρώθηκε η εξαγωγή.', type: 'success')
            ->assertSeeHtml('data-status="cancelled"')->assertSee('Ακυρώθηκε');
        $this->assertSame([FullExport::CANCELLED, $admin->id], [FullExport::sole()->status, FullExport::sole()->cancelled_by]);
        $this->artisan('backups:full')->assertSuccessful();
        $this->assertDirectoryDoesNotExist($this->out($b), 'not written');
        $page->call('cancelExport', FullExport::sole()->id)->assertDispatched('toast', message: 'Δεν γίνεται τίποτα για να ακυρωθεί.', type: 'warning');

        // being written: the administrator clicks «Ακύρωση» as the scheduler starts it (it holds the lock)
        $page->call('requestExport', $b->id)->assertDispatched('toast', type: 'success');
        $fired = false;
        FullExport::retrieved(function (FullExport $row) use (&$fired, $admin) {
            if (! $fired && $row->status === FullExport::RUNNING) {
                $fired = true;
                $this->assertSame('Ζητήθηκε ακύρωση· σταματά πριν από το επόμενο αρχείο.', app(FullExports::class)->cancel($row->id, $admin));
            }
        });
        $this->artisan('backups:full')->assertSuccessful();
        $this->assertTrue($fired);
        $e = FullExport::latest('id')->first();
        $this->assertSame([FullExport::CANCELLED, null, null], [$e->status, $e->folder, $e->progress]);
        $this->assertDirectoryDoesNotExist($this->out($b));
        $this->assertSame([], glob($b->directory.'/'.FullExports::DIR.'/.*.partial') ?: [], 'nothing half-written left');
        $this->assertNull(FullExports::alert(), 'a cancel is no failure');
    }

    public function test_one_left_running_is_closed_by_the_next_run_or_by_a_cancel_with_nobody_at_work(): void
    {
        $b = $this->backupWithFiles();
        $partial = $b->directory.'/'.FullExports::DIR.'/.'.$b->name.'.partial';
        File::ensureDirectoryExists($partial.'/files');
        $row = FullExport::create(['full_backup_id' => $b->id, 'backup_name' => $b->name, 'directory' => $b->directory,
            'status' => FullExport::RUNNING, 'requested_at' => now(), 'started_at' => now()]);

        $this->artisan('backups:full')->assertSuccessful();
        $this->assertSame([FullExport::FAILED, 'Διακόπηκε πριν ολοκληρωθεί (π.χ. κλείσιμο του διακομιστή).'], [$row->fresh()->status, $row->fresh()->error]);
        $this->assertDirectoryDoesNotExist($partial);

        // the scheduler stopped mid-way: the cancel closes it at once; with the lock held it is only asked for
        $admin = $this->admin();
        $two = FullExport::create(['full_backup_id' => $b->id, 'backup_name' => $b->name, 'directory' => $b->directory,
            'status' => FullExport::RUNNING, 'requested_at' => now(), 'started_at' => now()]);
        $lock = Cache::lock('full-backup', 60);
        $lock->get();
        $this->assertSame('Ζητήθηκε ακύρωση· σταματά πριν από το επόμενο αρχείο.', app(FullExports::class)->cancel($two->id, $admin));
        $this->assertSame([FullExport::RUNNING, 'Ακύρωση…'], [$two->fresh()->status, $two->fresh()->progress]);
        $lock->release();
        Livewire::actingAs($admin)->test(BackupPage::class)->call('cancelExport', $two->id)
            ->assertDispatched('toast', message: 'Ακυρώθηκε η εξαγωγή.', type: 'success');
        $this->assertSame(FullExport::CANCELLED, $two->fresh()->status);
    }

    public function test_refused_without_room_a_key_a_good_check_or_a_finished_backup(): void
    {
        $b = $this->backupWithFiles();
        $admin = $this->admin();
        $exports = app(FullExports::class);

        FullExports::$freeSpace = fn (string $dir) => 1000;
        $this->assertStringStartsWith('Δεν χωράει: χρειάζονται περίπου', (string) $exports->request($b, $admin));
        FullExports::$freeSpace = fn (string $dir) => FullExports::needed($b);
        $this->assertNull($exports->request($b, $admin), 'just enough');
        FullExport::query()->delete();
        FullExports::$freeSpace = null;

        $b->update(['key_fingerprint' => str_repeat('ab', 8)]);
        $this->assertStringContainsString('ABAB-ABAB-ABAB-ABAB, που δεν υπάρχει στο .env', (string) $exports->request($b, $admin));
        $b->update(['key_fingerprint' => null, 'verify_status' => FullBackup::FAILED, 'verify_error' => 'Λείπει: x']);
        $this->assertSame('Ο έλεγχος αυτού του αντιγράφου βρήκε προβλήματα: δεν εξάγεται.', $exports->request($b, $admin));
        Livewire::actingAs($admin)->test(BackupPage::class)->assertDontSeeHtml('full-export"')
            ->call('requestExport', $b->id)->assertDispatched('toast', message: 'Ο έλεγχος αυτού του αντιγράφου βρήκε προβλήματα: δεν εξάγεται.', type: 'warning');
        $b->update(['verify_status' => FullBackup::QUEUED, 'verify_error' => null]);
        $this->assertSame('Αυτό το αντίγραφο δεν μπορεί να εξαχθεί τώρα.', $exports->request($b, $admin), 'busy');
        $b->update(['verify_status' => null]);
        rename($b->folder().'/'.FullBackups::DATABASE, $b->folder().'/moved');
        $this->assertSame('Αυτό το αντίγραφο δεν μπορεί να εξαχθεί τώρα.', $exports->request($b, $admin), 'no database');
        $this->assertSame(0, FullExport::count());
    }

    public function test_a_failure_raises_a_banner_until_seen(): void
    {
        $b = $this->backupWithFiles();
        $admin = $this->admin();
        $this->assertNull(app(FullExports::class)->request($b, $admin));
        // a stored copy damaged after the backup (same size): the export stops and leaves nothing
        $hash = hash('sha256', 'emblem');
        file_put_contents((new FileStore($b->directory))->path($hash), 'EMBLEM');
        $this->artisan('backups:full')->assertSuccessful();

        $e = FullExport::sole();
        $this->assertSame(FullExport::FAILED, $e->status);
        $this->assertStringContainsString('Έχει αλλοιωθεί στο αντίγραφο: stamp/emblem.png', (string) $e->error);
        $this->assertDirectoryDoesNotExist($this->out($b));
        $this->assertSame([], glob($b->directory.'/'.FullExports::DIR.'/.*.partial') ?: []);
        Livewire::actingAs($admin)->test(BackupPage::class)->assertSeeHtml('data-status="failed"')->assertSee('Σφάλμα')
            ->assertSee('Έχει αλλοιωθεί στο αντίγραφο');

        $this->actingAs($admin)->get('/backups')->assertOk()
            ->assertSee('Η εξαγωγή σε φακέλους του αντιγράφου '.$b->name.' απέτυχε')
            ->assertSee(url('/fullExportSeen/'.$e->id));
        $this->actingAs($this->writer())->post('/fullExportSeen/'.$e->id)->assertRedirect();
        $this->assertNotNull(FullExports::alert(), 'only administrators');
        $this->actingAs($admin)->post('/fullExportSeen/'.$e->id)->assertRedirect();
        $this->assertNull(FullExports::alert());
        $this->actingAs($admin)->get('/backups')->assertDontSee('απέτυχε');
    }

    public function test_delete_removes_only_its_own_folder_and_row(): void
    {
        $b = $this->backupWithFiles();
        $e = $this->exported($b);
        $out = $this->out($b);
        $other = $b->directory.'/'.FullExports::DIR.'/kept.txt';
        file_put_contents($other, 'not the export');

        Livewire::actingAs($this->admin())->test(BackupPage::class)
            ->assertSeeHtml('export-delete')->assertSee('Να διαγραφεί ο φάκελος της εξαγωγής; Το πλήρες αντίγραφο μένει.')
            ->call('deleteExport', $e->id)->assertDispatched('toast', message: 'Διαγράφηκε η εξαγωγή.', type: 'success')
            ->assertDontSeeHtml('id="exports-table"');
        $this->assertDirectoryDoesNotExist($out);
        $this->assertSame(0, FullExport::count());
        $this->assertFileExists($other);
        $this->assertNotNull(FullBackups::readManifest($b->folder()), 'the full backup stays');

        // a row that names another folder (never written by it) loses only its row
        $elsewhere = sys_get_temp_dir().'/p06-elsewhere-'.bin2hex(random_bytes(3));
        File::ensureDirectoryExists($elsewhere.'/'.$b->name);
        try {
            $row = FullExport::create(['full_backup_id' => $b->id, 'backup_name' => $b->name, 'directory' => $b->directory,
                'folder' => $elsewhere.'/'.$b->name, 'status' => FullExport::OK, 'requested_at' => now(), 'finished_at' => now()]);
            $odd = FullExport::create(['full_backup_id' => $b->id, 'backup_name' => '../..', 'directory' => $elsewhere,
                'folder' => $elsewhere.'/exports/../..', 'status' => FullExport::OK, 'requested_at' => now(), 'finished_at' => now()]);
            $this->assertNull(app(FullExports::class)->delete($row->id));
            $this->assertNull(app(FullExports::class)->delete($odd->id));
            $this->assertDirectoryExists($elsewhere.'/'.$b->name);
            $this->assertSame(0, FullExport::count());
        } finally {
            File::deleteDirectory($elsewhere);
        }

        // one waiting or running is cancelled first
        $busy = FullExport::create(['full_backup_id' => $b->id, 'backup_name' => $b->name, 'directory' => $b->directory,
            'status' => FullExport::QUEUED, 'requested_at' => now()]);
        $this->assertSame('Η εξαγωγή είναι σε εξέλιξη· ακυρώστε την πρώτα.', app(FullExports::class)->delete($busy->id));
        $this->assertNotNull($busy->fresh());
    }

    public function test_delete_leaves_a_folder_a_later_export_wrote_and_finishes_what_a_cut_off_delete_left(): void
    {
        // P06 review: export 1 moved away by hand, the backup exported again: «Διαγραφή» of row 1 keeps export 2
        $b = $this->backupWithFiles();
        $first = $this->exported($b);
        $moved = $b->directory.'/'.FullExports::DIR.'/on the USB disk';   // (the same disk: rename() does not cross disks)
        try {
            rename($this->out($b), $moved);
            $second = $this->exported($b);
            $this->assertNull(app(FullExports::class)->delete($first->id));
            $this->assertNull($first->fresh());
            $this->assertDirectoryExists($this->out($b), 'export 2 is not row 1\'s');
            $this->assertFileExists($this->out($b).'/database.sql.gz');
            $this->assertNotNull($second->fresh());
        } finally {
            File::deleteDirectory($moved);
        }

        // a delete cut off (a web request's time limit) left its renamed folder: the next «Διαγραφή» removes it
        $exports = $b->directory.'/'.FullExports::DIR;
        File::ensureDirectoryExists($exports.'/.'.$b->name.'.deleting-'.$first->id.'/files/arxeio');
        file_put_contents($exports.'/.'.$b->name.'.deleting-'.$first->id.'/files/arxeio/a.pdf', 'half');
        File::ensureDirectoryExists($exports.'/.mine.deleting-1');   // not one of them: kept
        $this->assertNull(app(FullExports::class)->delete($second->id));
        $this->assertDirectoryDoesNotExist($this->out($b));
        $this->assertSame([$exports.'/.mine.deleting-1'], glob($exports.'/.*.deleting-*') ?: []);
        $this->assertSame(0, FullExport::count());
    }

    public function test_a_waiting_export_of_a_backup_deleted_meanwhile_is_cancelled_without_a_banner(): void
    {
        // P06 review: the tiers (or «Διαγραφή») removed the backup before the scheduler reached the export
        $b = $this->backupWithFiles();
        $admin = $this->admin();
        $this->assertNull(app(FullExports::class)->request($b, $admin));
        $this->assertNull(app(FullBackups::class)->delete($b->fresh()));
        $this->artisan('backups:full')->assertSuccessful();

        $e = FullExport::sole();
        $this->assertSame(FullExport::CANCELLED, $e->status);
        $this->assertStringContainsString('διαγράφηκε πριν γραφτεί η εξαγωγή', (string) $e->error);
        $this->assertNull(FullExports::alert(), 'no red banner for what the application did itself');
        $this->assertDirectoryDoesNotExist($this->out($b));
        Livewire::actingAs($admin)->test(BackupPage::class)->assertSeeHtml('data-status="cancelled"')
            ->assertSee('διαγράφηκε πριν γραφτεί η εξαγωγή');
    }

    public function test_deleting_the_backup_leaves_its_export_and_a_restore_keeps_the_rows(): void
    {
        $b = $this->backupWithFiles();
        $e = $this->exported($b);
        $this->assertNull(app(FullBackups::class)->delete($b->fresh()));
        $this->assertDirectoryExists($e->folder, 'an independent copy');
        Livewire::actingAs($this->admin())->test(BackupPage::class)->assertSee($e->folder)->assertSeeHtml('export-delete');
        $this->assertContains('full_exports', FullRestores::KEPT_TABLES, 'the record of the exports survives a restore');
    }

    public function test_a_finished_export_older_than_the_last_twenty_stays_on_the_page_for_its_delete(): void
    {
        // Codex review of P06: past 20 requests an older finished export left the page while its folder stayed on disk
        $b = $this->backupWithFiles();
        $row = fn (string $status) => FullExport::create(['full_backup_id' => $b->id, 'backup_name' => $b->name,
            'directory' => $b->directory, 'status' => $status, 'requested_at' => now(), 'finished_at' => now()]);
        $old = $row(FullExport::OK);
        $oldCancelled = $row(FullExport::CANCELLED);
        foreach (range(1, 20) as $i) {
            $row(FullExport::CANCELLED);
        }

        Livewire::actingAs($this->admin())->test(BackupPage::class)
            ->assertSeeHtml('data-id="'.$old->id.'" data-status="ok"')
            ->assertDontSeeHtml('data-id="'.$oldCancelled->id.'"');
    }

    public function test_only_administrators(): void
    {
        $b = $this->backupWithFiles();
        foreach (['manager', 'assigner', 'writer', 'reader'] as $role) {
            Livewire::actingAs($this->$role())->test(BackupPage::class)->assertForbidden();
        }
        $this->assertSame(0, FullExport::count());
        $this->assertNotNull($b);
    }
}

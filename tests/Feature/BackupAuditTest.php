<?php

namespace Tests\Feature;

use App\Livewire\BackupPage;
use App\Models\AuditEntry;
use App\Models\DailyBackup;
use App\Models\FullBackup;
use App\Models\Protocol;
use App\Services\Audit\AuditPresenter;
use App\Services\Backups\FullBackups;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * Z33 (C36): a backup downloaded (the whole database, a day's protocols and files, a whole year) or deleted on the
 * backups page is in Ιστορικό ενεργειών, with who, when, from where and which backup, as a single attachment's
 * download already is.
 */
class BackupAuditTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.mysqldump_path' => '/usr/bin/mysqldump']);
        $this->travelTo(CarbonImmutable::parse('2026-12-04 10:00'));
    }

    public function test_downloading_or_deleting_a_backup_is_recorded(): void
    {
        $admin = $this->admin();
        Protocol::factory()->create();
        $full = app(FullBackups::class)->makeNow();
        $this->assertSame(FullBackup::OK, $full->status, (string) $full->error);

        $this->actingAs($admin)->get('/downloadFullBackup/'.$full->id)->assertOk();
        $entry = AuditEntry::where('action', 'downloaded')->where('entity_type', 'backup')->sole();
        $this->assertSame($admin->id, $entry->user_id);
        $this->assertEquals(['name' => $full->name, 'kind' => 'full'], $entry->context);   // MySQL's JSON keeps its own key order
        $this->assertSame('Αντίγραφο ασφαλείας '.$full->name, AuditPresenter::subject($entry));

        Storage::put('daily-test/daily-2026-12-03_2000.zip', 'a zip');
        $daily = DailyBackup::create(['day' => '2026-12-03', 'kind' => 'scheduled', 'status' => 'ok', 'started_at' => '2026-12-03 20:00:00',
            'window_to' => '2026-12-03 20:00:00', 'archive' => 'daily-2026-12-03_2000.zip', 'directory' => Storage::path('daily-test')]);
        $this->actingAs($admin)->get('/downloadDailyBackup/'.$daily->id)->assertOk();
        $this->assertEquals(['name' => 'daily-2026-12-03_2000.zip', 'kind' => 'daily'],
            AuditEntry::where('action', 'downloaded')->where('entity_type', 'backup')->latest('id')->first()->context);

        Livewire::actingAs($admin)->test(BackupPage::class)->call('deleteDaily', $daily->id)->call('deleteFull', $full->id);
        $deleted = AuditEntry::where('action', 'deleted')->where('entity_type', 'backup')->orderBy('id')->get();
        $this->assertEquals([['name' => 'daily-2026-12-03_2000.zip', 'kind' => 'daily'], ['name' => $full->name, 'kind' => 'full']],
            $deleted->pluck('context')->all());
        $this->assertSame([$admin->id, $admin->id], $deleted->pluck('user_id')->all());
    }
}

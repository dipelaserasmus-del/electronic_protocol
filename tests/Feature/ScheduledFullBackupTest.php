<?php

namespace Tests\Feature;

use App\Livewire\BackupPage;
use App\Livewire\SettingsPage;
use App\Models\Attachment;
use App\Models\Config;
use App\Models\FullBackup;
use App\Models\Protocol;
use App\Models\YearArchive;
use App\Services\Backups\FullBackups;
use App\Services\Backups\ScheduledFullBackups;
use App\Services\Backups\YearArchives;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use ZipArchive;

/**
 * R6r (owner, 2026-12-04): scheduled full backups at 21:00, made up after the server was off; tiers 7 daily, 4 weekly,
 * 12 monthly and yearly for ever; manual ones untouched; the year archive of a closed year; the report of the tiers and
 * the space the backups take on the page.
 */
class ScheduledFullBackupTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.mysqldump_path' => '/usr/bin/mysqldump']);
        $this->travelTo(CarbonImmutable::parse('2026-12-04 10:00'));
        $this->setting('fullBackup', '1');
        $this->setting('fullBackupSince', '2026-12-04 09:00:00');
    }

    private function scheduled(): ScheduledFullBackups
    {
        return app(ScheduledFullBackups::class);
    }

    /** @return list<FullBackup> */
    private function minuteAt(string $when): array
    {
        $this->travelTo(CarbonImmutable::parse($when));

        return $this->scheduled()->run(CarbonImmutable::now());
    }

    /** A good scheduled backup row for a given time (no files: for the tiers' arithmetic) */
    private function row(string $at, string $kind = 'scheduled'): FullBackup
    {
        $t = CarbonImmutable::parse($at);

        return FullBackup::create(['kind' => $kind, 'status' => FullBackup::OK, 'requested_at' => $t, 'started_at' => $t,
            'finished_at' => $t->addMinutes(5), 'name' => 'full-'.$t->format('Y-m-d_His'), 'directory' => '/nowhere']);
    }

    public function test_made_at_its_time_once_and_not_before_it_was_turned_on(): void
    {
        Protocol::factory()->create();
        $this->assertSame([], $this->minuteAt('2026-12-04 20:59'), 'not before 21:00');
        [$b] = $this->minuteAt('2026-12-04 21:00');
        $this->assertSame([FullBackup::OK, 'scheduled'], [$b->status, $b->kind], (string) $b->error);
        $this->assertSame([], $this->minuteAt('2026-12-04 21:01'), 'once a day');

        // turned on after today's time: the first is tomorrow's
        FullBackup::query()->delete();
        $this->setting('fullBackupSince', '2026-12-04 21:30:00');
        $this->assertSame([], $this->minuteAt('2026-12-04 21:31'));
    }

    public function test_a_time_missed_while_the_server_was_off_is_made_once_when_it_is_on_again(): void
    {
        // Z26: with no working hours (with them it waits for the evening: WorkingHoursTest); tonight's is over 12 hours away
        $this->setting('workDays', '');
        Protocol::factory()->create();
        $runs = $this->minuteAt('2026-12-07 08:15');   // off from the 4th to the 7th
        $this->assertCount(1, $runs, 'one is enough: each holds everything');
        $this->assertSame('catch-up', $runs[0]->kind);
        $this->assertSame('2026-12-06 21:00', ScheduledFullBackups::coveredAt($runs[0])->format('Y-m-d H:i'));
        $this->assertSame([], $this->minuteAt('2026-12-07 08:16'));
    }

    public function test_a_failure_is_retried_after_half_an_hour_three_times(): void
    {
        config(['database.connections.mysql.password' => 'wrong-password']);
        $this->assertSame(FullBackup::FAILED, $this->minuteAt('2026-12-04 21:00')[0]->status);
        $this->assertSame([], $this->minuteAt('2026-12-04 21:10'), 'waits half an hour');
        $this->assertSame(FullBackup::FAILED, $this->minuteAt('2026-12-04 21:31')[0]->status);
        $this->assertSame(FullBackup::FAILED, $this->minuteAt('2026-12-04 22:02')[0]->status);
        $this->assertSame([], $this->minuteAt('2026-12-04 23:00'), 'three tries');
    }

    public function test_the_tiers_keep_7_days_4_weeks_12_months_and_every_year(): void
    {
        $rows = collect();
        // a backup every evening for two years, the server off 10 days in March 2026
        for ($d = CarbonImmutable::parse('2024-12-01'); $d->lessThanOrEqualTo(CarbonImmutable::parse('2026-12-03')); $d = $d->addDay()) {
            if ($d->between(CarbonImmutable::parse('2026-03-10'), CarbonImmutable::parse('2026-03-19'))) {
                continue;
            }
            $rows->push($this->row($d->format('Y-m-d').' 21:00'));
        }
        $marks = ScheduledFullBackups::tiersOf($rows, ['daily' => 7, 'weekly' => 4, 'monthly' => 12, 'yearly' => null]);
        $kept = collect($marks)->keys();
        $by = fn (string $tier) => $rows->filter(fn ($r) => in_array($tier, $marks[$r->id] ?? [], true))
            ->map(fn ($r) => $r->requested_at->format('Y-m-d'))->sort()->values()->all();

        $this->assertSame(['2026-11-27', '2026-11-28', '2026-11-29', '2026-11-30', '2026-12-01', '2026-12-02', '2026-12-03'], $by('daily'));
        $this->assertSame(['2026-11-15', '2026-11-22', '2026-11-29', '2026-12-03'], $by('weekly'), 'the newest of each week (Sunday, or the latest)');
        $this->assertCount(12, $by('monthly'));
        $this->assertSame('2026-01-31', $by('monthly')[0], 'the month-end state');
        $this->assertSame(['2024-12-31', '2025-12-31', '2026-12-03'], $by('yearly'), 'the year-end state, for ever');
        $this->assertLessThan(30, $kept->count(), 'about 7 + 4 + 12 + years, overlapping');
        $this->assertSame(['daily', 'weekly', 'monthly', 'yearly'], $marks[$rows->last()->id], 'the newest counts for every tier');
    }

    public function test_after_a_scheduled_backup_the_others_no_tier_needs_are_deleted_and_manual_ones_stay(): void
    {
        $p = Protocol::factory()->create();
        Storage::put('arxeio/Φ.1/1-a.pdf', 'a');
        Attachment::create(['protocol_id' => $p->id, 'name' => 'a.pdf', 'savedPath' => 'arxeio/Φ.1/1-a.pdf', 'mimeType' => 'application/pdf']);
        $this->setting('fullKeepDaily', '2');
        $this->setting('fullKeepWeekly', '1');
        $this->setting('fullKeepMonthly', '1');
        $this->setting('fullKeepYearly', '1');
        $manual = app(FullBackups::class)->makeNow();
        $made = [];
        foreach (['2026-12-04', '2026-12-05', '2026-12-06'] as $day) {
            [$made[]] = $this->minuteAt($day.' 21:00');
        }
        $this->assertNull(FullBackup::find($made[0]->id), 'no tier keeps the 4th any more');
        $this->assertDirectoryDoesNotExist($made[0]->folder());
        $this->assertNotNull(FullBackup::find($made[1]->id));
        $this->assertNotNull(FullBackup::find($made[2]->id));
        $this->assertNotNull(FullBackup::find($manual->id), 'manual backups are the administrators\' to delete');
    }

    public function test_a_closed_year_gets_its_archive_once_and_the_tiers_never_remove_it(): void
    {
        $this->setting('yearArchive', '1');
        $this->setting('yearInUse', '2026');
        $old = Protocol::factory()->create(['etos' => 2025, 'protocolnum' => 9]);
        $new = Protocol::factory()->create(['etos' => 2026, 'protocolnum' => 1]);
        Storage::put('arxeio/Φ.1/9-old.pdf', 'of 2025');
        Storage::put('arxeio/Φ.1/1-new.pdf', 'of 2026');
        Attachment::create(['protocol_id' => $old->id, 'name' => 'old.pdf', 'savedPath' => 'arxeio/Φ.1/9-old.pdf', 'mimeType' => 'application/pdf']);
        Attachment::create(['protocol_id' => $new->id, 'name' => 'new.pdf', 'savedPath' => 'arxeio/Φ.1/1-new.pdf', 'mimeType' => 'application/pdf']);

        $this->minuteAt('2026-12-04 21:00');
        $archive = YearArchive::sole();
        $this->assertSame([2025, YearArchive::OK, 'year-2025.zip'], [$archive->year, $archive->status, $archive->file], (string) $archive->error);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($archive->path(), ZipArchive::CHECKCONS));
        $this->assertSame('of 2025', $zip->getFromName('files/arxeio/Φ.1/9-old.pdf'));
        $this->assertFalse($zip->getFromName('files/arxeio/Φ.1/1-new.pdf'), 'only its own year');
        $this->assertStringContainsString('-- Dump completed', gzdecode($zip->getFromName('database.sql.gz')));
        $m = json_decode($zip->getFromName('manifest.json'), true);
        $this->assertSame([2025, 1, false], [$m['year'], $m['counts']['files'], $m['env_included']]);
        $this->assertSame(hash('sha256', 'of 2025'), $m['files'][0]['sha256']);
        $zip->close();
        $this->assertSame(hash_file('sha256', $archive->path()), $archive->sha256);

        $this->minuteAt('2026-12-05 21:00');
        $this->assertSame(1, YearArchive::count(), 'made once');
        $this->assertNotNull($archive->fresh()->path());

        // deleted on the page: not made again
        Livewire::actingAs($this->admin())->test(BackupPage::class)->call('deleteYear', $archive->id)->assertDispatched('toast', type: 'success');
        $this->minuteAt('2026-12-06 21:00');
        $this->assertSame(1, YearArchive::count());
        $this->assertNull($archive->fresh()->file);
    }

    /** review of R6r: pruning cleans the store only holding the lock a backup being written holds */
    public function test_pruning_waits_for_a_backup_being_written(): void
    {
        foreach (['fullKeepDaily', 'fullKeepWeekly', 'fullKeepMonthly', 'fullKeepYearly'] as $key) {
            $this->setting($key, '1');
        }
        $old = $this->row('2026-11-01 21:00');
        $this->row('2026-12-03 21:00');   // the one the tiers keep

        $lock = \Illuminate\Support\Facades\Cache::lock('full-backup', 60);
        $lock->get();   // a `backups:full --now` writing meanwhile
        try {
            $this->assertSame(0, $this->scheduled()->prune());
            $this->assertNotNull(FullBackup::find($old->id), 'nothing deleted, nothing cleaned while a backup is written');
        } finally {
            $lock->release();
        }
        $this->assertSame(1, $this->scheduled()->prune());
        $this->assertNull(FullBackup::find($old->id));
    }

    /** review of R6r: a later backup time does not move old backups to another day (or year) */
    public function test_changing_the_time_keeps_each_backups_period(): void
    {
        $this->setting('fullBackupSince', '2025-12-30 09:00:00');
        Protocol::factory()->create();
        [$dec31] = $this->minuteAt('2025-12-31 21:00');
        [$jan1] = $this->minuteAt('2026-01-01 21:00');
        $this->setting('fullBackupTime', '22:00');

        $this->assertSame('2026-01-01', ScheduledFullBackups::coveredAt($jan1->fresh())->format('Y-m-d'));
        $marks = ScheduledFullBackups::tiersOf(ScheduledFullBackups::kept(), ['daily' => 7, 'weekly' => 4, 'monthly' => 12, 'yearly' => null]);
        $this->assertContains('yearly', $marks[$dec31->id], 'still the year-end backup of 2025');
        $this->assertContains('yearly', $marks[$jan1->id]);
    }

    /** review of R6r: a stored copy damaged without a change of size is not archived for ever */
    public function test_a_damaged_stored_copy_is_not_put_in_a_year_archive(): void
    {
        $this->setting('yearInUse', '2026');
        $p = Protocol::factory()->create(['etos' => 2025]);
        Storage::put('arxeio/Φ.1/1-a.pdf', 'good bytes');
        Attachment::create(['protocol_id' => $p->id, 'name' => 'a.pdf', 'savedPath' => 'arxeio/Φ.1/1-a.pdf', 'mimeType' => 'application/pdf']);
        [$b] = $this->minuteAt('2026-12-04 21:00');   // the year archive is off: the backup only
        $store = new \App\Services\Backups\FileStore($b->directory);
        file_put_contents($store->path(hash('sha256', 'good bytes')), 'bad  bytes');   // same size

        $this->setting('yearArchive', '1');
        [$archive] = app(YearArchives::class)->makeDue($b);
        $this->assertSame(YearArchive::FAILED, $archive->status);
        $this->assertStringContainsString('αλλοιωθεί', $archive->error);
        $this->assertFileDoesNotExist($store->path(hash('sha256', 'good bytes')), 'removed, so the next backup copies it again');
        $this->assertFileDoesNotExist($archive->directory.'/year-2025.zip');

        [$next] = $this->minuteAt('2026-12-05 21:00');   // copied again from the disk, then archived
        $this->assertSame(YearArchive::OK, YearArchive::where('year', 2025)->where('status', YearArchive::OK)->sole()->status);
    }

    /**
     * review of Z38: ZipStream turns \\ : * ? " < > | in an entry's name into «_», and a folder code is the stored path as
     * typed. Each file is still in the archive, under a name of its own: the manifest keeps the stored path and says
     * where the file is in the zip («entry») when that differs; two paths that would meet get different names.
     */
    public function test_a_stored_path_the_zip_writer_would_change_keeps_its_file_and_says_where(): void
    {
        $this->setting('yearInUse', '2026');
        $files = ['arxeio/Φ.1:2/1-a.pdf' => 'colon', 'arxeio/Φ.1_2/1-a.pdf' => 'underscore', 'arxeio/Φ.1/2-b.pdf' => 'plain'];
        foreach ($files as $path => $content) {
            Storage::put($path, $content);
            Attachment::create(['protocol_id' => Protocol::factory()->create(['etos' => 2025])->id, 'name' => basename($path),
                'savedPath' => $path, 'mimeType' => 'application/pdf']);
        }
        [$b] = $this->minuteAt('2026-12-04 21:00');
        $this->setting('yearArchive', '1');
        [$archive] = app(YearArchives::class)->makeDue($b);
        $this->assertSame(YearArchive::OK, $archive->status, (string) $archive->error);

        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($archive->path(), \ZipArchive::CHECKCONS) === true);
        $manifest = collect(json_decode($zip->getFromName('manifest.json'), true)['files'])->keyBy('path');
        $this->assertSame(5, $zip->numFiles);
        foreach ($files as $path => $content) {
            $entry = $manifest[$path]['entry'] ?? 'files/'.$path;
            $this->assertSame($content, $zip->getFromName($entry), $path);
        }
        $this->assertArrayNotHasKey('entry', $manifest['arxeio/Φ.1/2-b.pdf'], 'only where it differs');
        $this->assertArrayHasKey('entry', $manifest['arxeio/Φ.1:2/1-a.pdf']);
        $zip->close();
    }

    /** review of R6r: a backup whose check failed never wins a period, and is not pruned by the tiers */
    public function test_a_damaged_backup_does_not_win_a_tier(): void
    {
        foreach (['fullKeepDaily', 'fullKeepWeekly', 'fullKeepMonthly', 'fullKeepYearly'] as $key) {
            $this->setting($key, '1');
        }
        $good = $this->row('2026-12-30 21:00');
        $damaged = $this->row('2026-12-31 21:00');
        $damaged->update(['verify_status' => FullBackup::FAILED]);

        $marks = ScheduledFullBackups::tiersOf(ScheduledFullBackups::kept());
        $this->assertSame(['daily', 'weekly', 'monthly', 'yearly'], $marks[$good->id], 'the good one is December\'s and the year\'s');
        $this->assertArrayNotHasKey($damaged->id, $marks);
        $this->scheduled()->prune();
        $this->assertNotNull(FullBackup::find($good->id));
        $this->assertNotNull(FullBackup::find($damaged->id), 'left for an administrator to delete');
        $this->setting('fullKeepDaily', '7');   // the report shows the days the daily tier keeps
        $daily = collect(ScheduledFullBackups::report(CarbonImmutable::parse('2027-01-01 10:00'))['daily'])->pluck('state', 'label');
        $this->assertSame('damaged', $daily['31/12'], 'shown with ⚠ in the report');
        $this->assertSame('ok', $daily['30/12']);
    }

    /** review of R6r: the space counts the full backups of every folder they are in */
    public function test_the_space_counts_every_folder(): void
    {
        $a = $this->row('2026-12-01 21:00');
        $a->update(['directory' => '/old/full-backups', 'store_bytes' => 1000, 'database_bytes' => 10]);
        $b = $this->row('2026-12-02 21:00');
        $b->update(['directory' => '/old/full-backups', 'store_bytes' => 1200, 'database_bytes' => 10]);
        $c = $this->row('2026-12-03 21:00');
        $c->update(['directory' => '/new/full-backups', 'store_bytes' => 500, 'database_bytes' => 10]);

        $this->assertSame(1200 + 500 + 30, ScheduledFullBackups::space()['full'], 'the last store size of each folder, every database');
    }

    public function test_the_year_in_use_decides_when_a_year_is_closed(): void
    {
        $this->setting('yearArchive', '1');
        $this->setting('yearInUse', '2025');   // still registering 2025's protocols
        Protocol::factory()->create(['etos' => 2025]);
        $this->minuteAt('2026-12-04 21:00');
        $this->assertSame(0, YearArchive::count());
    }

    public function test_the_page_reports_the_tiers_and_the_space(): void
    {
        Protocol::factory()->create();
        [$b] = $this->minuteAt('2026-12-04 21:00');
        $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00'));   // the 5th was missed

        $report = ScheduledFullBackups::report(CarbonImmutable::now());
        $daily = collect($report['daily'])->pluck('state', 'label');
        $this->assertSame('pending', $daily['06/12'], 'today, before 21:00');
        $this->assertSame('missing', $daily['05/12']);
        $this->assertSame('ok', $daily['04/12']);
        $this->assertSame('before', $daily['03/12'], 'before it was turned on');

        Livewire::actingAs($this->admin())->test(BackupPage::class)
            ->assertSeeHtml('id="tier-report"')->assertSee('Εβδομαδιαία')->assertSee('Ετήσια')
            ->assertSee('κάθε μέρα στις')->assertSee('Χώρος των αντιγράφων')
            ->assertSeeHtml('data-state="ok"')->assertSeeHtml('data-state="missing"')
            ->assertSeeHtml('full-tier');   // the row's tier labels
        $space = ScheduledFullBackups::space();
        $this->assertSame($b->fresh()->store_bytes + $b->database_bytes, $space['full']);
    }

    public function test_a_scheduled_backup_not_made_shows_a_warning(): void
    {
        $admin = $this->admin();
        $this->travelTo(CarbonImmutable::parse('2026-12-04 23:05'));   // 21:00 passed two hours ago, nothing asked
        $this->actingAs($admin)->get('/home')->assertSee('Δεν έγινε το πλήρες αντίγραφο ασφαλείας της 04/12/2026 21:00');
        $this->scheduled()->run(CarbonImmutable::now());
        $this->actingAs($admin)->get('/home')->assertDontSee('Δεν έγινε το πλήρες αντίγραφο');
    }

    public function test_the_settings_and_when_it_was_turned_on(): void
    {
        Config::where('key', 'fullBackup')->update(['value' => '0']);
        Config::where('key', 'fullBackupSince')->delete();
        $page = Livewire::actingAs($this->admin())->test(SettingsPage::class, ['section' => 'backups']);
        $this->assertSame('21:00', ScheduledFullBackups::time());
        $this->assertSame(['daily' => 7, 'weekly' => 4, 'monthly' => 12, 'yearly' => null], ScheduledFullBackups::keep(), 'yearly for ever');
        $page->set('values.fullBackup', '1')->set('values.fullKeepDaily', '0')->call('save')->assertHasErrors('values.fullKeepDaily');
        $page->set('values.fullKeepDaily', '10')->call('save')->assertHasNoErrors();
        $this->assertSame('2026-12-04 10:00:00', Config::getConfigValueOf('fullBackupSince'));
        $this->assertSame(10, ScheduledFullBackups::keep()['daily']);
        $this->assertFalse(YearArchives::enabled(), 'the year archive is off unless turned on');
    }
}

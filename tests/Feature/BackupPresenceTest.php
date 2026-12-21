<?php

namespace Tests\Feature;

use App\Livewire\BackupPage;
use App\Models\DailyBackup;
use App\Models\FullBackup;
use App\Models\YearArchive;
use App\Services\Backups\BackupPresence;
use App\Services\Backups\FullBackups;
use App\Services\Backups\ScheduledFullBackups;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

/**
 * Z57 (owner, 2026-12-18): /backups shows a backup whose files are no longer on the disk: a full backup whose folder, a
 * daily or year archive whose zip was deleted by hand is «δεν βρέθηκε στον δίσκο»; one whose folder cannot be reached
 * (missing, or an empty mount point) «ο δίσκος/φάκελος δεν είναι διαθέσιμος». Either way no ✓ of a tier and no space;
 * no row is changed by the check; «Διαγραφή» forgets one not found, and is refused while the disk is not available.
 */
class BackupPresenceTest extends FeatureTestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-04 10:00'));
        $this->setting('fullBackup', '1');
        $this->setting('fullBackupSince', '2026-12-01 09:00:00');
        $this->root = sys_get_temp_dir().'/z57-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->root.'/full/'.FullBackups::DIR);
        File::ensureDirectoryExists($this->root.'/full/store');
        File::ensureDirectoryExists($this->root.'/daily');
        File::ensureDirectoryExists($this->root.'/years');
        File::ensureDirectoryExists($this->root.'/unplugged');   // an empty mount point
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    private function full(string $at, string $directory, bool $onDisk = true, int $bytes = 100, int $store = 1000): FullBackup
    {
        $t = CarbonImmutable::parse($at);
        $b = FullBackup::create(['kind' => 'scheduled', 'status' => FullBackup::OK, 'requested_at' => $t, 'started_at' => $t,
            'finished_at' => $t->addMinutes(5), 'name' => 'full-'.$t->format('Y-m-d_His'), 'directory' => $directory,
            'database_bytes' => $bytes, 'store_bytes' => $store]);
        if ($onDisk) {
            File::ensureDirectoryExists($b->folder());
            file_put_contents($b->folder().'/'.FullBackups::DATABASE, 'x');
        }

        return $b;
    }

    private function daily(string $day, bool $onDisk, ?string $dir = null): DailyBackup
    {
        $dir ??= $this->root.'/daily';
        $name = 'daily-'.$day.'_2000.zip';
        if ($onDisk) {
            file_put_contents($dir.'/'.$name, 'zip');
        }

        return DailyBackup::create(['day' => $day, 'kind' => 'scheduled', 'status' => 'ok', 'started_at' => $day.' 20:00:00',
            'window_to' => $day.' 20:00:00', 'archive' => $name, 'directory' => $dir, 'size' => 50]);
    }

    public function test_a_backup_deleted_by_hand_is_shown_so_without_a_tier_and_without_space(): void
    {
        $kept = $this->full('2026-12-02 21:00', $this->root.'/full');
        $gone = $this->full('2026-12-03 21:00', $this->root.'/full', bytes: 7000);
        File::deleteDirectory($gone->folder());   // by hand, outside the application
        $this->daily('2026-12-02', true);
        $dailyGone = $this->daily('2026-12-03', false);
        file_put_contents($this->root.'/years/year-2024.zip', 'zip');
        YearArchive::create(['year' => 2024, 'status' => YearArchive::OK, 'file' => 'year-2024.zip', 'directory' => $this->root.'/years', 'size' => 30, 'created_at' => now()]);
        $yearGone = YearArchive::create(['year' => 2025, 'status' => YearArchive::OK, 'file' => 'year-2025.zip', 'directory' => $this->root.'/years', 'size' => 40, 'created_at' => now()]);
        $before = [FullBackup::orderBy('id')->get()->toArray(), DailyBackup::orderBy('id')->get()->toArray(), YearArchive::orderBy('id')->get()->toArray()];

        $states = BackupPresence::check();
        $this->assertSame([$gone->id => BackupPresence::MISSING], $states['full']);
        $this->assertSame([$dailyGone->id => BackupPresence::MISSING], $states['daily']);
        $this->assertSame([$yearGone->id => BackupPresence::MISSING], $states['years']);

        $page = Livewire::actingAs($this->admin())->test(BackupPage::class);
        $html = $page->html();
        $row = fn (string $class, int $id) => $this->rowHtml($html, $class, $id);
        // the full backup not found: marked, no tier, no Λήψη / Έλεγχος / Επαναφορά, only «Διαγραφή»
        $this->assertStringContainsString('data-absent="missing"', $row('full-row', $gone->id));
        $this->assertStringContainsString('δεν βρέθηκε στον δίσκο', $row('full-row', $gone->id));
        $this->assertStringNotContainsString('full-tier', $row('full-row', $gone->id));
        $this->assertStringNotContainsString('verifyFull', $row('full-row', $gone->id));
        $this->assertStringNotContainsString('downloadFullBackup', $row('full-row', $gone->id));
        $this->assertStringContainsString('deleteFull('.$gone->id.')', $row('full-row', $gone->id));
        // the one on the disk takes the tiers the deleted one had
        $this->assertStringContainsString('full-tier', $row('full-row', $kept->id));
        $this->assertStringNotContainsString('data-absent', $row('full-row', $kept->id));
        $this->assertSame([$kept->id], array_keys(ScheduledFullBackups::tiersOf(ScheduledFullBackups::kept()->reject(fn ($b) => isset($states['full'][$b->id])))));
        // the report: its day has no ✓
        $daily = collect(ScheduledFullBackups::report(CarbonImmutable::now(), array_keys($states['full']))['daily'])->pluck('state', 'label');
        $this->assertSame('missing', $daily['03/12']);
        $this->assertSame('ok', $daily['02/12']);
        // the daily and the year archive not found: marked, no Λήψη, «Διαγραφή» to forget them
        $this->assertStringContainsString('δεν βρέθηκε στον δίσκο', $row('daily-row', $dailyGone->id));
        $this->assertStringNotContainsString('downloadDailyBackup', $row('daily-row', $dailyGone->id));
        $this->assertStringContainsString('deleteDaily('.$dailyGone->id.')', $row('daily-row', $dailyGone->id));
        $this->assertStringContainsString('data-absent="missing"', $this->yearRow($html, 2025));
        $this->assertStringNotContainsString('downloadYearArchive', $this->yearRow($html, 2025));
        $this->assertStringContainsString('downloadYearArchive', $this->yearRow($html, 2024));
        // the space: only what is on the disk
        $space = ScheduledFullBackups::space($states);
        $this->assertSame(1000 + 100, $space['full']);
        $this->assertSame(50, $space['daily']);
        $this->assertSame(30, $space['years']);
        $this->assertSame(1000 + 100 + 7000, ScheduledFullBackups::space()['full'], 'without the check: as before');

        // the check changed no row
        $this->assertSame($before, [FullBackup::orderBy('id')->get()->toArray(), DailyBackup::orderBy('id')->get()->toArray(), YearArchive::orderBy('id')->get()->toArray()]);

        // the banner, on any page of an administrator
        $this->actingAs($this->admin())->get('/home')->assertSee('3 αντίγραφα ασφαλείας δεν βρέθηκαν στον δίσκο (σβήστηκε με το χέρι;).');

        // «Διαγραφή» forgets them: the full backup's row goes, the daily keeps its row as the day's record
        $page->call('deleteFull', $gone->id)->assertDispatched('toast', type: 'success');
        $this->assertNull(FullBackup::find($gone->id));
        $page->call('deleteDaily', $dailyGone->id)->assertDispatched('toast', type: 'success');
        $this->assertNull($dailyGone->fresh()->archive);
        $page->call('deleteYear', $yearGone->id)->assertDispatched('toast', type: 'success');
        $this->assertNull($yearGone->fresh()->file);
        $this->assertSame(['full' => [], 'daily' => [], 'years' => []], BackupPresence::check());
        $this->actingAs($this->admin())->get('/home')->assertDontSee('δεν βρέθηκαν στον δίσκο');
    }

    /** Review of Z57: the store is shared; the newest copy deleted by hand leaves it as it was measured last. */
    public function test_a_copy_deleted_by_hand_keeps_the_size_of_the_shared_store(): void
    {
        $this->full('2026-12-02 21:00', $this->root.'/full', store: 1000);
        $gone = $this->full('2026-12-03 21:00', $this->root.'/full', bytes: 7000, store: 100000);
        File::deleteDirectory($gone->folder());   // by hand: the copy's folder, not the store

        $states = BackupPresence::check();
        $this->assertSame([$gone->id => BackupPresence::MISSING], $states['full']);
        $this->assertSame(100000 + 100, ScheduledFullBackups::space($states)['full'], 'the store as measured last, without the missing database');
    }

    public function test_a_folder_that_is_not_available_is_said_so_and_nothing_is_deleted(): void
    {
        $missingRoot = $this->full('2026-12-02 21:00', $this->root.'/elsewhere', onDisk: false);   // the folder is not there
        $emptyMount = $this->daily('2026-12-03', false, $this->root.'/unplugged');           // an empty mount point
        $states = BackupPresence::check();
        $this->assertSame([$missingRoot->id => BackupPresence::UNREACHABLE], $states['full']);
        $this->assertSame([$emptyMount->id => BackupPresence::UNREACHABLE], $states['daily']);

        $page = Livewire::actingAs($this->admin())->test(BackupPage::class);
        $full = $this->rowHtml($page->html(), 'full-row', $missingRoot->id);
        $this->assertStringContainsString('data-absent="unreachable"', $full);
        $this->assertStringContainsString('ο δίσκος/φάκελος δεν είναι διαθέσιμος', $full);
        $this->assertStringNotContainsString('deleteFull', $full, 'no «Διαγραφή» while the disk is away');
        $this->assertStringNotContainsString('deleteDaily', $this->rowHtml($page->html(), 'daily-row', $emptyMount->id));
        $this->assertSame(0, ScheduledFullBackups::space($states)['full']);

        // asked all the same (an old page): refused, the row stays
        $page->call('deleteFull', $missingRoot->id)->assertDispatched('toast', type: 'warning');
        $this->assertNotNull($missingRoot->fresh());
        $page->call('deleteDaily', $emptyMount->id)->assertDispatched('toast', type: 'warning');
        $this->assertNotNull($emptyMount->fresh()->archive);
        $this->setting('fullBackup', '0');   // (else the banner says first that the 3rd's scheduled backup was not made)
        $this->actingAs($this->admin())->get('/home')->assertSee('Ο δίσκος ή ο φάκελος 2 αντιγράφων ασφαλείας δεν είναι διαθέσιμος.');

        // the disk back: as before, at once for a delete (checked anew), within seconds on the page
        File::ensureDirectoryExists($missingRoot->folder());
        file_put_contents($this->root.'/unplugged/'.$emptyMount->archive, 'zip');
        $this->assertNull(BackupPresence::stateOf('full', $missingRoot->id));
        $this->assertNull(BackupPresence::stateOf('daily', $emptyMount->id));
    }

    /** CI of Z57: the only zip of a folder deleted by hand leaves the folder empty; it is not an unplugged disk */
    public function test_the_last_backup_of_a_folder_deleted_by_hand_is_not_found_not_unplugged(): void
    {
        $dir = $this->root.'/daily-alone';
        File::ensureDirectoryExists($dir);
        $only = $this->daily('2026-12-02', true, $dir);
        $this->assertSame([], BackupPresence::check()['daily']);
        $this->assertFileExists($dir.'/'.BackupPresence::MARKER, 'the folder is marked while it holds backups');

        unlink($dir.'/'.$only->archive);
        $this->assertSame([$only->id => BackupPresence::MISSING], BackupPresence::check(fresh: true)['daily']);
        // a mount point never marked (the disk unplugged) stays «not available»
        $this->assertFileDoesNotExist($this->root.'/unplugged/'.BackupPresence::MARKER);
    }

    public function test_the_check_is_kept_a_few_seconds_and_redone_when_the_rows_change(): void
    {
        $b = $this->full('2026-12-02 21:00', $this->root.'/full');
        $this->assertSame([], BackupPresence::check()['full']);
        File::deleteDirectory($b->folder());
        $this->assertSame([], BackupPresence::check()['full'], 'kept for a few seconds (the page polls every 5 s)');
        $this->travel(BackupPresence::TTL + 1)->seconds();
        $this->assertSame([$b->id => BackupPresence::MISSING], BackupPresence::check()['full']);
        // a new backup: checked at once
        File::ensureDirectoryExists($b->folder());
        $this->full('2026-12-03 21:00', $this->root.'/full', onDisk: false);
        $this->assertCount(1, BackupPresence::check()['full']);
    }

    private function rowHtml(string $html, string $class, int $id): string
    {
        $this->assertMatchesRegularExpression('~<tr wire:key="[fd]-'.$id.'" class="'.$class.'~', $html, "$class $id");
        $start = preg_match('~<tr wire:key="[fd]-'.$id.'" class="'.$class.'~', $html, $m, PREG_OFFSET_CAPTURE) ? $m[0][1] : 0;

        return substr($html, $start, strpos($html, '</tr>', $start) - $start);
    }

    private function yearRow(string $html, int $year): string
    {
        $start = strpos($html, 'data-year="'.$year.'"');
        $this->assertNotFalse($start);

        return substr($html, $start, strpos($html, '</tr>', $start) - $start);
    }
}

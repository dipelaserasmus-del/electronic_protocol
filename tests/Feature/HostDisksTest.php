<?php

namespace Tests\Feature;

use App\Models\FullBackup;
use App\Services\Archive\YearPackages;
use App\Services\Disks\HostDisks;
use App\Support\SchedulerHeartbeat;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * P21 (owner, 2026-12-16): the drives' real free space from the server's report (./ops.sh disk-report), on «Αντίγραφα
 * ασφαλείας» with the limits of question 23 (20 % / 10 %, corrected for the room the application needs) and a forecast
 * of the time left, always worded as an estimate.
 */
class HostDisksTest extends FeatureTestCase
{
    private const GB = 1024 ** 3;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00'));
        $this->file = sys_get_temp_dir().'/ep-host-disks-'.getmypid().'.json';
        HostDisks::$file = $this->file;
        @unlink($this->file);
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    /** @param list<array{0: string, 1: int, 2: int, 3: list<string>}> $drives name, size GB, free GB, holds */
    private function report(array $drives, string $at = '2026-12-16 09:45', string $host = 'wsl'): void
    {
        $out = [];
        foreach ($drives as [$name, $size, $free, $holds]) {
            $out[] = ['name' => $name, 'mount' => '/mnt/'.strtolower($name[0]), 'size' => $size * self::GB, 'free' => $free * self::GB, 'holds' => $holds];
        }
        file_put_contents($this->file, json_encode(['format' => 1, 'measured_at' => CarbonImmutable::parse($at)->utc()->format('Y-m-d\TH:i:s\Z'),
            'host' => $host, 'drives' => $out]));
    }

    /** One row a day of a drive's free space (GB), the newest today */
    private function history(string $drive, array $freeGb): void
    {
        $day = CarbonImmutable::today()->subDays(count($freeGb) - 1);
        foreach ($freeGb as $i => $free) {
            DB::table('disk_space_days')->insert(['day' => $day->addDays($i)->toDateString(), 'drive' => $drive, 'size' => 500 * self::GB, 'free' => (int) round($free * self::GB)]);
        }
    }

    /** One row a day of the application's size (bytes), the newest today */
    private function appHistory(array $rows): void
    {
        $day = CarbonImmutable::today()->subDays(count($rows) - 1);
        foreach ($rows as $i => [$db, $files, $backups]) {
            DB::table('app_size_days')->insert(['day' => $day->addDays($i)->toDateString(), 'database_bytes' => $db, 'files_bytes' => $files, 'backups_bytes' => $backups]);
        }
    }

    private function backupsPage(): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->admin())->get('/backups')->assertOk();
    }

    public function test_no_report_yet_says_how_to_set_it_up_and_no_banner(): void
    {
        $this->assertSame(['state' => 'missing'], HostDisks::overview());
        $this->assertNull(HostDisks::alert());
        $this->backupsPage()->assertSee('Δεν υπάρχει ακόμη μέτρηση', false)->assertSee('./ops.sh disk-report --install', false)
            ->assertDontSee('Ο ελεύθερος χώρος του δίσκου ελέγχεται από εσάς ή τον υπεύθυνο του διακομιστή.', false);
    }

    public function test_a_broken_report_is_said_and_never_believed(): void
    {
        foreach (['not json', json_encode(['format' => 2, 'measured_at' => '2026-12-16T08:00:00Z', 'drives' => []]),
            json_encode(['format' => 1, 'measured_at' => '2026-12-16T08:00:00Z', 'drives' => [['name' => 'C:', 'size' => 10, 'free' => 11, 'holds' => []]]]),
            json_encode(['format' => 1, 'measured_at' => 'yesterday-ish?', 'drives' => []])] as $raw) {
            file_put_contents($this->file, $raw);
            $this->assertSame('broken', HostDisks::overview()['state'], $raw);
            $this->assertNull(HostDisks::alert());
            $this->assertNull(HostDisks::freeFor('/mnt/offsite'));
        }
        $this->backupsPage()->assertSee('Η μέτρηση του διακομιστή δεν διαβάζεται', false);
    }

    public function test_the_page_shows_every_drive_with_what_it_holds(): void
    {
        $this->report([['C:', 477, 396, ['database']], ['D:', 1900, 1700, ['offsite']], ['E:', 1000, 800, ['files', 'archive']], ['F:', 100, 50, []]]);
        $page = $this->backupsPage()->getContent();
        $this->assertStringContainsString('μέτρηση 16/12/2026 09:45', $page);
        $this->assertMatchesRegularExpression('#data-drive="C:".*?η βάση δεδομένων.*?396 GB από 477 GB#s', $page);
        $this->assertMatchesRegularExpression('#data-drive="E:".*?τα συνημμένα, το αρχείο παλαιών ετών, τα πλήρη αντίγραφα, τα ημερήσια αντίγραφα#s', $page);
        $this->assertMatchesRegularExpression('#data-drive="D:".*?ο φάκελος αντιγράφων#s', $page);
        $this->assertStringContainsString('μην βασίζεστε μόνο σε αυτήν', $page);
        $this->assertStringContainsString('Δεν υπάρχουν ακόμη αρκετά στοιχεία', $page);
        $this->assertNull(HostDisks::alert(), 'all above their limits');
    }

    public function test_below_20_percent_a_warning_below_10_red_and_the_settings_change_them(): void
    {
        $this->report([['C:', 100, 15, ['database']]]);
        $alert = HostDisks::alert();
        $this->assertSame('warning', $alert['type']);
        $this->assertSame("Ο δίσκος C: έχει ελεύθερο μόνο το 15\u{00A0}% (15 GB).", $alert['message']);
        $this->backupsPage()->assertSee("Ο δίσκος C: έχει ελεύθερο μόνο το 15\u{00A0}%", false);

        $this->report([['C:', 100, 8, ['database']], ['E:', 100, 15, ['files']]]);
        $this->assertSame(['type' => 'danger', 'message' => "Ο δίσκος C: έχει ελεύθερο μόνο το 8,0\u{00A0}% (8,0 GB).", 'id' => null, 'kind' => 'disk'], HostDisks::alert());

        $this->setting('diskWarnPercent', '5');
        $this->setting('diskDangerPercent', '3');
        $this->assertNull(HostDisks::alert());
        $this->setting('diskWarnPercent', '50');
        $this->assertSame('warning', HostDisks::alert()['type']);
        $this->assertSame(['warn' => 50, 'danger' => 3], HostDisks::limits());
        $this->setting('diskWarnPercent', '');
        $this->setting('diskDangerPercent', '');
        $this->assertSame(['warn' => 20, 'danger' => 10], HostDisks::limits());
    }

    public function test_a_drive_also_warns_with_less_room_than_the_application_needs_whatever_its_percent(): void
    {
        // a large database on a small drive: 60 % free is still less than twice the database
        $this->appHistory([[30 * self::GB, 0, 0]]);
        $this->report([['C:', 100, 55, ['database']]]);
        $alert = HostDisks::alert();
        $this->assertSame('warning', $alert['type']);
        $this->assertSame('Ο δίσκος C: έχει ελεύθερα 55 GB, λιγότερα από όσα χρειάζεται η εφαρμογή εκεί (περίπου 60 GB: δύο φορές τη βάση δεδομένων).', $alert['message']);

        // below half of it: red
        $this->report([['C:', 100, 25, ['database']]]);
        $this->assertSame('danger', HostDisks::alert()['type']);

        // the full backups' own cost counts on the drive they are written to (the app's folder here)
        DB::table('app_size_days')->delete();
        FullBackup::create(['name' => 'full-2026-12-15_210000', 'kind' => 'scheduled', 'status' => FullBackup::OK, 'database_bytes' => 5 * self::GB, 'new_bytes' => 15 * self::GB,
            'requested_at' => now(), 'directory' => '/tmp/x']);
        $this->report([['E:', 1000, 210, ['files']]]);
        $this->assertNull(HostDisks::alert(), '21 % free and more than three backups of 20 GB');
        $this->report([['E:', 1000, 55, ['files']]]);
        $this->assertSame('danger', HostDisks::alert()['type'], '5,5 % free');
        $this->setting('diskDangerPercent', '1');
        $this->setting('diskWarnPercent', '2');
        $this->assertSame('Ο δίσκος E: έχει ελεύθερα 55 GB, λιγότερα από όσα χρειάζεται η εφαρμογή εκεί (περίπου 60 GB: τρία πλήρη αντίγραφα).', HostDisks::alert()['message']);
    }

    public function test_an_old_report_warns_only_while_the_scheduler_runs(): void
    {
        $this->report([['C:', 100, 80, ['database']]], '2026-12-16 07:30');
        $this->assertNull(HostDisks::alert(), 'the server was off: nothing runs, not an alarm');
        SchedulerHeartbeat::beat();
        $alert = HostDisks::alert();
        $this->assertSame('warning', $alert['type']);
        $this->assertStringContainsString('μετρήθηκε τελευταία φορά 16/12/2026 07:30', $alert['message']);
        $this->assertStringContainsString('./ops.sh disk-report', $alert['message']);
        $this->backupsPage()->assertSee('παλιά: η μέτρηση του διακομιστή δεν τρέχει', false);
        $this->assertNull(HostDisks::freeFor('/var/www/html/storage/app'), 'an old report is not used for the checks');

        $this->report([['C:', 100, 80, ['database']]], '2026-12-16 08:30');
        $this->assertNull(HostDisks::alert(), 'within two hours');
        Cache::flush();
    }

    public function test_the_forecast_from_the_drive_s_own_free_space_worded_as_an_estimate(): void
    {
        // 1 GB a day less for 10 days: today's free space over that rate
        $this->history('C:', range(29, 20, -1));
        $this->report([['C:', 500, 120, ['database']]]);   // 24 %: above the limits
        $o = HostDisks::overview();
        $this->assertEqualsWithDelta(120.0, $o['drives'][0]['days'], 0.5, 'today\'s free space over the rate');
        $this->assertSame('περίπου 4 μήνες', $o['drives'][0]['forecast']);
        $this->assertNull(HostDisks::alert());

        $this->report([['C:', 100, 21, ['database']]]);
        $alert = HostDisks::alert();
        $this->assertSame('warning', $alert['type']);
        $this->assertSame('Εκτίμηση: ο δίσκος C: θα γεμίσει σε περίπου 21 ημέρες, με τον ρυθμό των τελευταίων εβδομάδων. Είναι εκτίμηση: μην βασίζεστε μόνο σε αυτήν.', $alert['message']);
        $this->backupsPage()->assertSee('περίπου 21 ημέρες', false);
    }

    public function test_the_forecast_from_the_application_s_growth_when_it_is_faster(): void
    {
        // the drive's free space hardly moves (a deletion made room), but the attachments grow 2 GB a day
        $this->history('E:', array_fill(0, 10, 100));
        $rows = [];
        foreach (range(0, 9) as $i) {
            $rows[] = [self::GB, 10 * self::GB + $i * 2 * self::GB, 0];
        }
        $this->appHistory($rows);
        $this->report([['E:', 400, 100, ['files']]]);
        $d = HostDisks::overview()['drives'][0];
        $this->assertEqualsWithDelta(50.0, $d['days'], 0.5);
        $this->assertSame('περίπου 50 ημέρες', $d['forecast']);
        // and the attachments of a month are the room needed there
        $this->assertSame(60 * self::GB, $d['needed']);
    }

    public function test_too_few_days_no_growth_and_a_jump(): void
    {
        $this->history('C:', [30, 29, 28, 27, 26, 25]);   // six days
        $this->report([['C:', 500, 300, ['database']]]);
        $this->assertNull(HostDisks::overview()['drives'][0]['days']);

        DB::table('disk_space_days')->delete();
        $this->history('C:', [30, 31, 30, 31, 30, 31, 30, 31]);
        $this->assertSame('Ο χώρος δεν μειώνεται με τον ρυθμό των τελευταίων εβδομάδων.', HostDisks::overview()['drives'][0]['forecast']);

        // an imported year once (60 GB in a day) among a steady 0,5 GB a day: a forecast, sooner than without it
        DB::table('disk_space_days')->delete();
        $this->history('C:', [300, 299.5, 299, 298.5, 238, 237.5, 237, 236.5, 236, 235.5]);
        $days = HostDisks::overview()['drives'][0]['days'];
        $this->assertGreaterThan(30, $days);
        $this->assertLessThan(600, $days);
        $this->assertSame('περισσότερο από 2 χρόνια', HostDisks::forecastText(800));
        $this->assertSame('περίπου μία ημέρα ή λιγότερο', HostDisks::forecastText(0.4));
        $this->assertSame('περίπου 1 ημέρα', HostDisks::forecastText(1.5));
    }

    public function test_record_keeps_a_row_a_day_and_lets_old_ones_go(): void
    {
        DB::table('disk_space_days')->insert(['day' => '2025-01-01', 'drive' => 'C:', 'size' => 1, 'free' => 1]);
        DB::table('app_size_days')->insert(['day' => '2025-01-01', 'database_bytes' => 1, 'files_bytes' => 1, 'backups_bytes' => 1]);
        $this->report([['C:', 477, 396, ['database']], ['D:', 1900, 1700, ['offsite']]]);
        $this->assertSame(2, HostDisks::record());
        $this->report([['C:', 477, 395, ['database']], ['D:', 1900, 1700, ['offsite']]]);
        $this->travel(1)->hours();
        $this->assertSame(2, HostDisks::record());
        $this->assertSame([['2026-12-16', 'C:', 395 * self::GB], ['2026-12-16', 'D:', 1700 * self::GB]],
            DB::table('disk_space_days')->orderBy('drive')->get()->map(fn ($r) => [$r->day, $r->drive, (int) $r->free])->all());
        $app = DB::table('app_size_days')->get();
        $this->assertCount(1, $app);
        $this->assertGreaterThan(0, $app[0]->database_bytes);

        // an old report: the application's size only
        $this->travel(5)->hours();
        $this->artisan('disks:record')->expectsOutputToContain('No recent report from the server')->assertSuccessful();
        $this->assertSame(2, DB::table('disk_space_days')->count());
    }

    public function test_the_app_s_own_checks_use_the_drive_of_their_folder(): void
    {
        $this->report([['C:', 477, 396, ['database']], ['D:', 1900, 1700, ['offsite']], ['E:', 1000, 12, ['files', 'archive']]]);
        $this->assertSame(1700 * self::GB, HostDisks::freeFor('/mnt/offsite/full-backups'));
        $this->assertSame(12 * self::GB, HostDisks::freeFor(storage_path('app')));
        $this->assertSame(12 * self::GB, HostDisks::freeFor('/mnt/archive'));
        $this->assertSame('files', HostDisks::roleOf('/mnt/offsiteX'));
        HostDisks::$liveFree = fn () => 900 * self::GB;   // inside the container: WSL's growable disk
        config(['archive.root' => sys_get_temp_dir()]);
        $this->assertSame(12 * self::GB, YearPackages::folder()['free'], 'the archive\'s drive from the report');
    }

    public function test_the_checks_take_the_smaller_of_the_live_and_the_host_measurement(): void
    {
        // review of P21: a report up to two hours old must not hide a disk that a download filled since
        $this->report([['C:', 477, 396, ['database']], ['E:', 1000, 120, ['files', 'archive']]]);
        HostDisks::$liveFree = fn () => 900 * self::GB;
        $this->assertSame(120 * self::GB, HostDisks::free(storage_path('app')), 'the real drive, not WSL\'s disk');
        HostDisks::$liveFree = fn () => 100 * 1024 * 1024;
        $this->assertSame(100 * 1024 * 1024, HostDisks::free(storage_path('app')), 'the live value once it is smaller');
        HostDisks::$liveFree = fn () => false;
        $this->assertSame(120 * self::GB, HostDisks::free(storage_path('app')));
        $this->travel(3)->hours();   // the report is old: only the live value
        HostDisks::$liveFree = fn () => 900 * self::GB;
        $this->assertSame(900 * self::GB, HostDisks::free(storage_path('app')));
    }

    public function test_the_settings_page_has_the_limits(): void
    {
        $this->actingAs($this->admin())->get('/settings?section=backups')->assertOk()
            ->assertSee('Ελεύθερος χώρος', false)->assertSee('Προειδοποίηση κάτω από (% ελεύθερο)', false)
            ->assertSee('Κόκκινο μήνυμα κάτω από (% ελεύθερο)', false);
    }
}

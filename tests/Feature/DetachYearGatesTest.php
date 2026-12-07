<?php

namespace Tests\Feature;

use App\Livewire\OldYearsPage;
use App\Models\DetachedYear;
use App\Models\FullBackup;
use App\Models\FullRestore;
use App\Models\Protocol;
use App\Models\User;
use App\Models\YearPackage;
use App\Services\Archive\DetachedYears;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\Support\DetachStepsFixture;

/**
 * AR01b: step 1 («Κλείδωμα & απόκρυψη») is refused, with its reason and without a row, unless every gate holds: an old
 * year (never the current year and the three before it), a checked package equal to the application's year, a checked
 * full backup of the last 24 hours that holds the year, nothing else busy, the password, the year typed, the two
 * confirmations; administrators only.
 */
class DetachYearGatesTest extends FeatureTestCase
{
    use DetachStepsFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpDetach();
    }

    protected function tearDown(): void
    {
        $this->tearDownDetach();
        parent::tearDown();
    }

    private function refused(string $expected, ?string $problem, int $year = 2019): void
    {
        $this->assertNotNull($problem);
        $this->assertStringContainsString($expected, $problem);
        $this->assertNull(DetachedYear::where('year', $year)->first(), 'no row is created');
        $this->assertSame([], DetachedYears::frozen());
    }

    public function test_the_ready_year_is_accepted(): void
    {
        $this->ready();
        foreach ($this->detacher()->lockProblems(2019) as $gate) {
            $this->assertNull($gate['problem'], $gate['key']);
        }
        $this->assertNull($this->requestLock());
        $this->assertSame(DetachedYear::LOCK_REQUESTED, $this->row()->state);
    }

    public function test_current_year_and_three_before_refused(): void
    {
        foreach ([2023, 2024, 2025, 2026] as $year) {
            Protocol::factory()->create(['etos' => $year, 'protocolnum' => 50, 'protocoldate' => "$year-03-01"]);
        }
        $this->ready(2019);
        foreach ([2023, 2024, 2025, 2026] as $year) {
            $this->refused('Το τρέχον έτος και τα τρία πριν από αυτό δεν αποσπώνται (νεότερο: 2022)', $this->requestLock($year), $year);
        }
        // the year in use set lower does not open them
        $this->setting('yearInUse', 2020);
        $this->refused('νεότερο: 2022', $this->requestLock(2023), 2023);
        // a protocol of a later year moves the limit on
        Protocol::factory()->create(['etos' => 2027, 'protocolnum' => 1, 'protocoldate' => '2027-01-02']);
        $this->refused('νεότερο: 2023', $this->requestLock(2024), 2024);
        $this->assertSame(2023, DetachedYears::newestDetachable());
    }

    public function test_each_package_gate(): void
    {
        $this->checkedBackup();
        $this->refused('Δεν υπάρχει πακέτο του 2019', $this->requestLock());

        $p = $this->writePackage();
        $p->update(['check_status' => YearPackage::FAILED]);
        $this->refused('δεν έχει ελεγχθεί με επιτυχία', $this->requestLock());
        $p->update(['check_status' => YearPackage::QUEUED]);
        $this->refused('ελέγχεται τώρα', $this->requestLock());
        $p->update(['check_status' => YearPackage::OK, 'digest' => null]);
        $this->refused('παλαιότερη έκδοση: γράψτε νέο πακέτο', $this->requestLock());
        $digest = DetachedYears::digest(2019);
        $p->update(['digest' => $digest, 'directory' => '/nowhere']);
        $this->refused('δεν είναι στον φάκελο του αρχείου', $this->requestLock());
        $p->update(['directory' => $this->archiveRoot]);
        $sha = $p->manifest_sha256;
        $p->update(['manifest_sha256' => str_repeat('a', 64)]);
        $this->refused('Το manifest.json του πακέτου του 2019 άλλαξε', $this->requestLock());
        $p->update(['manifest_sha256' => $sha]);

        // the counts differ: a row of the year added behind the application's back
        $id = DB::table('protocol_assignments')->insertGetId(['protocol_id' => $this->y['p19'][1]->id, 'user_id' => $this->boss->id, 'type' => 'e']);
        $this->refused('Το έτος άλλαξε μετά το πακέτο', $this->requestLock());
        DB::table('protocol_assignments')->where('id', $id)->delete();
        // the fingerprint differs: a protocol of the year changed (same counts)
        DB::table('protocols')->where('id', $this->y['p19'][0]->id)->update(['updated_at' => now()->addMinute()]);
        $this->refused('Το έτος άλλαξε μετά το πακέτο', $this->requestLock());
    }

    public function test_each_backup_gate(): void
    {
        $this->writePackage();
        $this->refused('Δεν υπάρχει πλήρες αντίγραφο ασφαλείας', $this->requestLock());

        $b = $this->checkedBackup();
        $b->update(['verify_status' => null]);
        $this->refused('δεν έχει ελεγχθεί με επιτυχία', $this->requestLock());
        $b->update(['verify_status' => FullBackup::FAILED]);
        $this->refused('δεν έχει ελεγχθεί με επιτυχία', $this->requestLock());
        $b->update(['verify_status' => FullBackup::OK]);
        $this->travel(25)->hours();
        $this->refused('είναι παλαιότερο από 24 ώρες', $this->requestLock());
        $this->travel(-25)->hours();
        $this->assertNull($this->detacher()->backupProblem(2019)[0], 'within 24 hours');

        // a backup that does not hold the year (made before its protocols, invented here by its manifest's scope)
        $this->assertNotNull($this->detacher()->backupProblem(2018)[0]);
        $this->assertStringContainsString('δεν περιέχει το 2018', $this->detacher()->backupProblem(2018)[0]);
    }

    /** Review of AR01b: a later backup that is not checked (or is being made) does not hide the checked one */
    public function test_the_newest_checked_backup_of_the_last_day_holding_the_year_is_chosen(): void
    {
        $this->writePackage();
        $good = $this->checkedBackup();
        $later = app(\App\Services\Backups\FullBackups::class)->makeNow();   // made, not checked
        $this->assertSame(FullBackup::OK, $later->status);
        $this->assertNull($later->fresh()->verify_status);
        [$problem, $chosen] = $this->detacher()->backupProblem(2019);
        $this->assertNull($problem);
        $this->assertSame($good->id, $chosen->id);
        $this->assertNull($this->requestLock());
        $this->assertSame($good->id, $this->row()->backup_id);

        // a backup being made: the gate still finds the checked one; «nothing busy» refuses, and says why
        DB::table('detached_years')->delete();
        DetachedYears::changed();
        $queued = FullBackup::create(['kind' => 'scheduled', 'status' => FullBackup::QUEUED, 'requested_at' => now()]);
        $this->assertNull($this->detacher()->backupProblem(2019)[0]);
        $this->assertStringContainsString('Γίνεται πλήρες αντίγραφο', (string) $this->requestLock());
        $queued->delete();
    }

    public function test_password_typed_year_and_confirmations(): void
    {
        $this->ready();
        $this->refused('Λάθος κωδικός', $this->requestLock(2019, ['password' => 'wrong']));
        $this->refused('Πληκτρολογήστε το έτος ακριβώς: 2019', $this->requestLock(2019, ['typed' => '2018']));
        $this->refused('η ΑΡΙΑΔΝΗ δείχνει το έτος 2019', $this->requestLock(2019, ['ariadne' => false]));
        $this->refused('δεύτερο αντίγραφο', $this->requestLock(2019, ['copy' => false]));
        // the password is throttled
        foreach (range(1, 5) as $_) {
            $this->requestLock(2019, ['password' => 'wrong']);
        }
        $this->refused('Πολλές λανθασμένες προσπάθειες', $this->requestLock());
        RateLimiter::clear('year-detach-password:'.$this->boss->id);
        $this->assertNull($this->requestLock());
    }

    public function test_already_frozen_another_active_or_something_busy(): void
    {
        $this->ready();
        $this->forceStateOf(2019, DetachedYear::LOCKED);
        $this->assertStringContainsString('ήδη κλειδωμένο', (string) $this->requestLock());
        $this->forceStateOf(2019, DetachedYear::OPEN);

        $this->forceStateOf(2015, DetachedYear::LOCK_REQUESTED);
        $this->assertStringContainsString('Γίνεται ήδη η απόσπαση του 2015', (string) $this->requestLock());
        DB::table('detached_years')->where('year', 2015)->delete();
        DetachedYears::changed();

        $b = FullBackup::create(['kind' => 'manual', 'status' => FullBackup::QUEUED, 'requested_at' => now()]);
        $this->assertStringContainsString('Γίνεται πλήρες αντίγραφο', (string) $this->requestLock());
        $b->delete();
        $r = FullRestore::create(['full_backup_id' => FullBackup::first()->id, 'backup_name' => 'x', 'status' => FullRestore::QUEUED, 'requested_at' => now()]);
        $this->assertStringContainsString('Μια επαναφορά περιμένει', (string) $this->requestLock());
        $r->delete();
        $p = YearPackage::create(['year' => 2018, 'status' => YearPackage::QUEUED, 'requested_at' => now()]);
        $this->assertStringContainsString('Γράφεται ή ελέγχεται ένα πακέτο', (string) $this->requestLock());
        $p->delete();
        $this->assertSame(DetachedYear::OPEN, $this->row()->state);
        $this->assertNull($this->requestLock());
    }

    public function test_non_administrators_get_403(): void
    {
        foreach ([User::factory()->manager()->create(), User::factory()->assigner()->create(), User::factory()->writer()->create(), User::factory()->reader()->create()] as $user) {
            $this->actingAs($user)->get('/old-years')->assertForbidden();
            Livewire::actingAs($user)->test(OldYearsPage::class)->assertForbidden();
            $this->assertSame('Μόνο οι διαχειριστές αποσπούν έτη.', $this->requestLock(2019, ['user' => $user]));
        }
    }

    private function forceStateOf(int $year, string $state): void
    {
        DetachedYears::forceState($year, $state);
    }
}

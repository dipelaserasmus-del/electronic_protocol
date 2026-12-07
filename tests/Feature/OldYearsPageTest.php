<?php

namespace Tests\Feature;

use App\Livewire\OldYearsPage;
use App\Models\DetachedYear;
use App\Services\Archive\DetachedYears;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\DetachStepsFixture;

/**
 * AR01b: «Παλαιά έτη (ΑΡΙΑΔΝΗ)» shows each year's state with only its next action, and its actions only write rows:
 * the checks and the deletions are the scheduler's.
 */
class OldYearsPageTest extends FeatureTestCase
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

    private function page()
    {
        return Livewire::actingAs($this->boss)->test(OldYearsPage::class);
    }

    /** The HTML of one year's row */
    private function rowHtml(string $html, int $year): string
    {
        $this->assertSame(1, preg_match('~<tr[^>]*data-year="'.$year.'".*?</tr>~s', $html, $m), "the row of $year");

        return $m[0];
    }

    private function files(): array
    {
        return collect(File::allFiles(Storage::path('')))->reject(fn ($f) => $f->getFilename() === 'detached-years.json')
            ->mapWithKeys(fn ($f) => [$f->getPathname() => md5_file($f->getPathname())])->all();
    }

    public function test_each_state_shows_only_its_next_action(): void
    {
        $this->ready();
        $this->writePackage(2025);
        $html = $this->page()->html();
        $row = $this->rowHtml($html, 2019);
        $this->assertStringContainsString('Στην εφαρμογή', $row);
        $this->assertStringContainsString('Κλείδωμα &amp; απόκρυψη…', $row);
        $this->assertStringNotContainsString('Οριστική αφαίρεση', $row);
        $recent = $this->rowHtml($html, 2025);
        $this->assertStringNotContainsString('detach-lock', $recent);
        $this->assertStringContainsString('Δεν αποσπάται: το τρέχον έτος και τα τρία πριν από αυτό', $recent);
        $this->assertStringContainsString('(νεότερο που αποσπάται: 2022)', $recent);

        // the lock card: the gates, the confirmations, the year, the password
        $card = $this->page()->call('askLock', 2019)->html();
        $this->assertStringContainsString('id="lock-confirm"', $card);
        $this->assertSame(6, substr_count($card, 'data-ok="1"'), 'age, rows, state, package, backup, idle');
        $this->assertStringContainsString('Η ΑΡΙΑΔΝΗ δείχνει το έτος 2019', $card);
        $this->assertStringContainsString('https://ariadne.example.test/2019', $card);
        $this->assertStringContainsString('https://ariadne.example.test/status', $card);

        $this->assertNull($this->requestLock());
        $row = $this->rowHtml($this->page()->html(), 2019);
        $this->assertStringContainsString('Κλειδώνεται…', $row);
        $this->assertStringContainsString('Ακύρωση', $row);
        $this->assertStringNotContainsString('detach-lock', $row);
        $this->assertStringContainsString('wire:poll.5s', $this->page()->html());

        $this->detacher()->work();
        $row = $this->rowHtml($this->page()->html(), 2019);
        $this->assertStringContainsString('Κλειδωμένο', $row);
        $this->assertStringContainsString('Επαναφορά', $row);
        $this->assertMatchesRegularExpression('~detach-remove"\s+disabled~', $row);
        $this->assertStringContainsString('από 08/12/2026 10:00', $row);
        $this->assertStringContainsString('href="https://ariadne.example.test/2019"', $row);
        $this->assertStringContainsString('Άνοιγμα στην ΑΡΙΑΔΝΗ', $row);

        $this->travel(25)->hours();
        $row = $this->rowHtml($this->page()->html(), 2019);
        $this->assertStringContainsString('wire:click="askRemove(2019)"', $row);
        // an error after a failed check keeps it disabled, with the reason
        DetachedYear::where('year', 2019)->update(['error' => 'Τα δεδομένα του έτους διαφέρουν']);
        $row = $this->rowHtml($this->page()->html(), 2019);
        $this->assertStringNotContainsString('askRemove(2019)', $row);
        $this->assertStringContainsString('Τα δεδομένα του έτους διαφέρουν', $row);
        DetachedYear::where('year', 2019)->update(['error' => null]);

        $card = $this->page()->call('askRemove', 2019)->html();
        $this->assertStringContainsString('id="remove-confirm"', $card);
        $this->assertStringContainsString('μία κατεύθυνση', $card);
        $this->assertStringContainsString('ιστορικό ενεργειών', $card);
        $this->assertStringContainsString('Κατανοώ ότι είναι οριστικό', $card);

        $this->assertNull($this->requestRemove());
        $row = $this->rowHtml($this->page()->html(), 2019);
        $this->assertStringContainsString('Αφαίρεση: έλεγχος…', $row);
        $this->assertStringContainsString('Επαναφορά', $row);

        DetachedYear::where('year', 2019)->update(['state' => DetachedYear::REMOVING, 'removal_started_at' => now(), 'progress' => 'Αφαιρείται: αρχεία 1/3']);
        $row = $this->rowHtml($this->page()->html(), 2019);
        $this->assertStringContainsString('Αφαιρείται…', $row);
        $this->assertStringContainsString('Δεν αναιρείται', $row);
        $this->assertStringNotContainsString('Επαναφορά', $row);

        DetachedYear::where('year', 2019)->update(['blocked' => true, 'error' => 'Το αρχείο διαφέρει από το αντίγραφό του στο πακέτο: x.pdf']);
        $row = $this->rowHtml($this->page()->html(), 2019);
        $this->assertStringContainsString('Σταμάτησε', $row);
        $this->assertStringContainsString('Συνέχεια…', $row);
        $this->assertStringContainsString('x.pdf', $row);

        DetachedYear::where('year', 2019)->update(['blocked' => false, 'error' => null]);
        $this->detacher()->work();
        $row = $this->rowHtml($this->page()->html(), 2019);
        $this->assertStringContainsString('Αποσπάστηκε ✓', $row);
        $this->assertStringContainsString('ελευθερώθηκαν', $row);
        $this->assertStringContainsString('Άνοιγμα στην ΑΡΙΑΔΝΗ', $row);
        $this->assertStringNotContainsString('detach-unlock', $row);
    }

    public function test_lock_remove_and_unlock_only_write_rows(): void
    {
        $this->ready();
        $files = $this->files();
        $page = $this->page()->call('askLock', 2019)
            ->set('typedYear', '2019')->set('password', 'wrong')->set('ariadneShows', true)->set('secondCopy', true)
            ->call('lock', 2019)->assertHasErrors('password')->assertSee('Λάθος κωδικός');
        $this->assertNull($this->row());
        $page->set('password', 'password')->call('lock', 2019)->assertHasNoErrors()
            ->assertSee('Ελέγχεται στο παρασκήνιο· το έτος δεν αλλάζει πια.');
        $row = $this->row();
        $this->assertSame(DetachedYear::LOCK_REQUESTED, $row->state, 'the check is not run in the request');
        $this->assertSame('Σε αναμονή του ελέγχου', $row->progress);
        $this->assertSame($files, $this->files());

        $this->page()->call('unlock', 2019)->assertSee('επέστρεψε στην εφαρμογή');
        $this->assertSame(DetachedYear::OPEN, $this->row()->state);

        $this->assertNull($this->requestLock());
        $this->detacher()->work();
        $this->travel(25)->hours();
        $files = $this->files();
        $this->page()->call('askRemove', 2019)->set('typedYear', '2019')->set('password', 'password')
            ->call('remove', 2019)->assertHasErrors('confirm')->assertSee('κατανοείτε')
            ->set('understood', true)->set('password', 'password')->call('remove', 2019)->assertHasNoErrors()
            ->assertSee('Ζητήθηκε η οριστική αφαίρεση του 2019');
        $this->assertSame(DetachedYear::REMOVE_REQUESTED, $this->row()->state);
        $this->assertSame(0, DB::table('detached_year_files')->count(), 'no plan in the request');
        $this->assertSame(2, DB::table('protocols')->where('etos', 2019)->count());
        $this->assertSame($files, $this->files());
        $this->assertSame([2019], DetachedYears::hidden());

        // the banner's «Το είδα»
        DetachedYear::where('year', 2019)->update(['state' => DetachedYear::REMOVING, 'removal_started_at' => now(), 'blocked' => true, 'error' => 'σταμάτησε εδώ']);
        $this->actingAs($this->boss)->get('/old-years')->assertSee('id="daily-backup-alert"', false)->assertSee('/detachedYearSeen/', false);
        $this->actingAs($this->boss)->post('/detachedYearSeen/'.$this->row()->id)->assertRedirect();
        $this->actingAs($this->boss)->get('/old-years')->assertDontSee('id="daily-backup-alert"', false);
        $this->page()->call('askResume', 2019)->assertSee('σταμάτησε εδώ')->set('password', 'password')->call('resume', 2019)
            ->assertSee('συνεχίζει μέσα σε ένα λεπτό');
        $this->assertFalse($this->row()->blocked);
    }
}

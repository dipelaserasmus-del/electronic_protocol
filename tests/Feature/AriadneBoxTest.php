<?php

namespace Tests\Feature;

use App\Livewire\SearchPage;
use App\Livewire\SearchResults;
use App\Support\Ariadne;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\Support\DetachedYearsFixture;

/**
 * AR05: the search's box «Στο αρχείο ΑΡΙΑΔΝΗ (παλαιά έτη) βρέθηκαν …». The results page draws only a slot, without
 * asking ΑΡΙΑΔΝΗ; the page then asks /search/ariadne (AriadneCountController), which asks ΑΡΙΑΔΝΗ and answers the box,
 * or 204 when there is nothing to show. 2018 and 2019 are detached; 2025 is open.
 */
class AriadneBoxTest extends FeatureTestCase
{
    use DetachedYearsFixture;

    private array $y;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00'));
        $this->y = $this->twoYears();
        $this->detach(2018);
        $this->detach(2019);
        $this->setting('ariadneUrl', 'http://archive.example.test');
        $this->setting('ariadneSearch', '1');
    }

    private function fakeAriadne(array $years): void
    {
        Http::fake(['archive.example.test/search/count*' => Http::response(['format' => 1, 'ready' => true, 'complete' => true, 'years' => $years])]);
    }

    private function box(array $query): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->y['admin'])->get('/search/ariadne?'.http_build_query($query));
    }

    public function test_the_box_says_what_ariadne_found_with_the_button_to_the_same_search(): void
    {
        $this->fakeAriadne(['2019' => 14, '2018' => 9, '2025' => 5]);
        $link = Ariadne::searchUrl(['q' => 'άδεια', 'years' => '2018,2019']);
        $this->box(['q' => 'άδεια', 'years' => '2025', 'found' => 30])->assertOk()
            ->assertSeeText('Στο αρχείο ΑΡΙΑΔΝΗ (παλαιά έτη) βρέθηκαν επίσης 23 πρωτόκολλα (2018: 9 · 2019: 14).')
            ->assertSee('id="search-ariadne-open"', false)->assertSeeText('Αναζήτηση στην ΑΡΙΑΔΝΗ')
            ->assertSee('href="'.e($link).'" target="_blank" rel="noopener"', false)
            ->assertHeader('Cache-Control');
        $this->assertStringContainsString('no-store', $this->box(['q' => 'άδεια'])->headers->get('Cache-Control'));
        $this->assertSame('http://archive.example.test/search?q=%CE%AC%CE%B4%CE%B5%CE%B9%CE%B1&years=2018%2C2019', $link);
        // the years asked are always the detached ones, whatever the address says
        Http::assertSent(fn (Request $r) => ($r->data()['years'] ?? null) === '2018,2019' && ($r->data()['q'] ?? null) === 'άδεια');

        $this->box(['q' => 'άδεια', 'found' => 0])->assertOk()
            ->assertSeeText('Στο αρχείο ΑΡΙΑΔΝΗ (παλαιά έτη) βρέθηκαν 23 πρωτόκολλα (2018: 9 · 2019: 14).')->assertDontSee('επίσης');
        $this->box(['q' => 'άδεια', 'year' => 2019])->assertOk()
            ->assertSeeText('βρέθηκαν 14 πρωτόκολλα (2019: 14).')
            ->assertSee('href="'.e(Ariadne::searchUrl(['q' => 'άδεια', 'year' => 2019, 'years' => '2018,2019'])).'"', false);
        $this->box(['from' => '2018-01-01', 'to' => '2018-12-31', 'folder' => 'Φ.1', 'found' => 2])->assertOk();
        Http::assertSent(fn (Request $r) => array_intersect_key($r->data(), array_flip(['q', 'from', 'to', 'folder', 'years']))
            === ['from' => '2018-01-01', 'to' => '2018-12-31', 'folder' => 'Φ.1', 'years' => '2018,2019']);
    }

    public function test_one_protocol(): void
    {
        $this->fakeAriadne(['2019' => 1]);
        $this->box(['q' => 'άδεια', 'found' => 1])->assertOk()
            ->assertSeeText('Στο αρχείο ΑΡΙΑΔΝΗ (παλαιά έτη) βρέθηκε επίσης 1 πρωτόκολλο (2019: 1).');
        $this->box(['q' => 'άλλο'])->assertOk()
            ->assertSeeText('Στο αρχείο ΑΡΙΑΔΝΗ (παλαιά έτη) βρέθηκε 1 πρωτόκολλο (2019: 1).');
    }

    public function test_nothing_found_there_or_ariadne_down_gives_no_box(): void
    {
        $this->fakeAriadne(['2019' => 0, '2025' => 4]);
        $this->box(['q' => 'άδεια'])->assertNoContent();
        Http::fake(['*' => Http::failedConnection()]);
        $this->box(['q' => 'άλλο'])->assertNoContent();
    }

    public function test_wrong_parameters_ask_nothing(): void
    {
        Http::fake();
        foreach ([
            'no criteria' => [],
            'a year alone' => ['year' => 2019],
            'a year still in ΘΗΣΕΑΣ' => ['q' => 'άδεια', 'year' => 2025],
            'not a year' => ['q' => 'άδεια', 'year' => '19'],
            'a date as typed' => ['from' => '1/1/2019'],
            'no such date' => ['from' => '2019-02-30'],
            'a word of one letter' => ['q' => 'άδεια β'],
            'over 200 characters' => ['q' => str_repeat('λ', 201)],
            'over 12 words' => ['q' => implode(' ', array_fill(0, 13, 'λέξη'))],
            'a long folder' => ['folder' => str_repeat('Φ', 51)],
            'a list' => ['q' => ['άδεια']],
            'found not a number' => ['q' => 'άδεια', 'found' => '-1'],
        ] as $what => $query) {
            $this->box($query)->assertNoContent();
        }
        Http::assertNothingSent();
    }

    public function test_no_box_when_off_without_an_address_or_without_detached_years(): void
    {
        Http::fake();
        $this->setting('ariadneSearch', '0');
        $this->box(['q' => 'άδεια'])->assertNoContent();
        $this->setting('ariadneSearch', '1');
        $this->setting('ariadneUrl', '');
        $this->box(['q' => 'άδεια'])->assertNoContent();
        $this->setting('ariadneUrl', 'http://archive.example.test');
        \App\Services\Archive\DetachedYears::forceState(2018, \App\Models\DetachedYear::OPEN);
        \App\Services\Archive\DetachedYears::forceState(2019, \App\Models\DetachedYear::LOCKING);
        $this->box(['q' => 'άδεια'])->assertNoContent();
        Http::assertNothingSent();
        auth()->forgetGuards();
        $this->get('/search/ariadne?q=άδεια')->assertRedirect('/login');
    }

    /** Owner (2026-12-08): ΑΡΙΑΔΝΗ has no sign-in and every user may read it, so a limited user gets the box too */
    public function test_a_limited_user_gets_the_box(): void
    {
        $this->setting('limitProtocolAccessList', 1);
        $writer = $this->writer();
        $this->assertTrue(\App\Policies\ProtocolPolicy::isLimited($writer));
        $this->fakeAriadne(['2019' => 3]);
        $this->actingAs($writer)->get('/search/ariadne?q=άδεια')->assertOk()->assertSeeText('βρέθηκαν 3 πρωτόκολλα (2019: 3).');
        Livewire::actingAs($writer)->withQueryParams(['q' => 'θέμα'])->test(SearchResults::class)->assertSeeHtml('id="search-ariadne"');
    }

    public function test_the_route_has_its_own_throttle(): void
    {
        $route = Route::getRoutes()->getByName('search.ariadne');
        $this->assertSame('search/ariadne', $route->uri());
        $this->assertContains('throttle:60,1,ariadne-count', $route->gatherMiddleware());
        $this->assertContains('auth', $route->gatherMiddleware());
    }

    /** The slot: drawn under the count line, with the parameters; drawing it asks ΑΡΙΑΔΝΗ nothing */
    public function test_the_quick_search_draws_the_slot_without_asking_ariadne(): void
    {
        Http::fake();
        $page = Livewire::actingAs($this->y['admin'])->withQueryParams(['q' => 'θέμα'])->test(SearchResults::class);
        $found = $page->viewData('protocols')->total();
        $this->assertGreaterThan(0, $found);
        $url = route('search.ariadne', ['q' => 'θέμα', 'years' => '2018,2019', 'found' => $found]);
        $page->assertSeeHtml('id="search-ariadne"')->assertSeeHtml('x-data="ariadneHint" data-url="'.e($url).'" hidden')
            ->assertSeeHtmlInOrder(['id="search-count"', 'id="search-ariadne"', 'id="search-results"']);

        // nothing found in ΘΗΣΕΑΣ: the slot is still there (ΑΡΙΑΔΝΗ may find some)
        Livewire::actingAs($this->y['admin'])->withQueryParams(['q' => 'ανύπαρκτο'])->test(SearchResults::class)
            ->assertSee('Δεν βρέθηκε κανένα πρωτόκολλο.')
            ->assertSeeHtml('data-url="'.e(route('search.ariadne', ['q' => 'ανύπαρκτο', 'years' => '2018,2019', 'found' => 0])).'"');

        foreach (['θέμα ανάθεση:Γιάννης', 'θέμα έτος:2025', 'αρ:1', 'θέμα αρ:abc'] as $q) {
            Livewire::actingAs($this->y['admin'])->withQueryParams(['q' => $q])->test(SearchResults::class)->assertDontSeeHtml('id="search-ariadne"');
        }
        $this->setting('ariadneSearch', '0');
        Livewire::actingAs($this->y['admin'])->withQueryParams(['q' => 'θέμα'])->test(SearchResults::class)
            ->assertSee('Βρέθηκαν')->assertDontSeeHtml('id="search-ariadne"');
        Http::assertNothingSent();
    }

    public function test_the_advanced_search_has_the_slot_only_without_the_prefilled_year(): void
    {
        Http::fake();
        // opened with the year in use filled in: a year of ΘΗΣΕΑΣ, no slot
        Livewire::actingAs($this->y['admin'])->withQueryParams(['w' => 'θέμα', 's' => 1])->test(SearchPage::class)
            ->assertSee('Δεν βρέθηκε κανένα πρωτόκολλο.')->assertDontSeeHtml('id="search-ariadne"');
        // the year cleared: every year
        $page = Livewire::actingAs($this->y['admin'])->withQueryParams(['w' => 'θέμα', 'year' => '', 's' => 1])->test(SearchPage::class);
        $url = route('search.ariadne', ['q' => 'θέμα', 'years' => '2018,2019', 'found' => $page->viewData('protocols')->total()]);
        $page->assertSeeHtml('data-url="'.e($url).'"');
        $page->set('year', '2019')->call('search')
            ->assertSeeHtml('data-url="'.e(route('search.ariadne', ['q' => 'θέμα', 'year' => 2019, 'years' => '2018,2019', 'found' => 0])).'"');
        // not asked for yet: no slot
        Livewire::actingAs($this->y['admin'])->withQueryParams(['w' => 'θέμα', 'year' => ''])->test(SearchPage::class)
            ->assertDontSeeHtml('id="search-ariadne"');
        Http::assertNothingSent();
    }
}

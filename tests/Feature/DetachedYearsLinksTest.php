<?php

namespace Tests\Feature;

use App\Livewire\ProtocolForm;
use App\Livewire\ProtocolList;
use App\Livewire\SearchResults;
use App\Support\Ariadne;
use App\Support\RelatedNumbers;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Tests\Support\DetachedYearsFixture;

/**
 * AR01c: a number of a year detached to ΑΡΙΑΔΝΗ leads there (the direct link, /home/{id}, /goto, a related number,
 * the search), the same whether or not the number existed; open years' links are as before.
 */
class DetachedYearsLinksTest extends FeatureTestCase
{
    use DetachedYearsFixture;

    private array $y;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00'));
        $this->y = $this->twoYears();
    }

    public function test_the_direct_link_home_and_goto_of_a_hidden_year(): void
    {
        $this->detach(2019);
        $admin = $this->y['admin'];
        $this->setting('ariadneUrl', 'http://archive.example.test:8090/');
        $this->assertSame('http://archive.example.test:8090/2019/protocol/1', Ariadne::url(2019, 1));
        $one = $this->actingAs($admin)->get('/protocol/1/2019')->assertNotFound()->assertSee('Άνοιγμα στην ΑΡΙΑΔΝΗ')
            ->assertSee('Το έτος 2019 έχει μεταφερθεί στο αρχείο ΑΡΙΑΔΝΗ (μόνο για ανάγνωση).')
            ->assertSee('href="http://archive.example.test:8090/2019/protocol/1"', false)->assertSee('rel="noopener"', false);
        $none = $this->actingAs($admin)->get('/protocol/99999/2019')->assertNotFound()->assertSee('/2019/protocol/99999', false);
        $card = fn ($r) => preg_replace('~^.*?(<div class="card[^"]*" style="max-width: 40rem" id="protocol-missing">.*?)</main>.*$~s', '$1', $r->getContent());
        $this->assertSame(str_replace('99999', '1', $card($none)), $card($one), 'the same page whether the number existed or not');
        foreach (['reader', 'writer'] as $role) {
            $this->actingAs($this->{$role}())->get('/protocol/1/2019')->assertSee('Άνοιγμα στην ΑΡΙΑΔΝΗ');
        }
        $this->actingAs($admin)->get('/home/'.$this->y['p19'][0]->id)->assertNotFound()->assertSee('/2019/protocol/1', false);
        $this->actingAs($admin)->get('/home/987654')->assertNotFound()->assertDontSee('id="protocol-detached"', false);
        $this->actingAs($admin)->get('/goto/2019/2?find=1')->assertNotFound()->assertSee('/2019/protocol/2', false);

        $this->setting('ariadneUrl', '');
        $this->actingAs($admin)->get('/protocol/1/2019')->assertNotFound()->assertDontSee('Άνοιγμα στην ΑΡΙΑΔΝΗ')
            ->assertSee('Η διεύθυνση της ΑΡΙΑΔΝΗΣ δεν έχει οριστεί (Ρυθμίσεις).');
        // open years: as before
        $this->actingAs($admin)->get('/protocol/1/2025')->assertRedirect('/home/'.$this->y['p25'][0]->id);
        $this->actingAs($admin)->get('/protocol/99/2025')->assertNotFound()->assertSee('Δεν υπάρχει')->assertDontSee('id="protocol-detached"', false);
    }

    public function test_related_numbers_and_the_search(): void
    {
        $this->detach(2019);
        $this->setting('ariadneUrl', 'http://archive.example.test');
        $this->actingAs($this->y['admin']);
        $refs = RelatedNumbers::resolve('5/2019, 1/2025', 2026);
        $this->assertSame([true, 'http://archive.example.test/2019/protocol/5', null], [$refs[0]['detached'], $refs[0]['ariadne'], $refs[0]['protocol']]);
        $this->assertSame($this->y['p25'][0]->id, $refs[1]['protocol']->id);
        $this->assertArrayNotHasKey('detached', $refs[1]);

        $p = $this->y['p25'][1];
        $p->forceFill(['sxetiko' => '5/2019, 1/2025'])->saveQuietly();
        Livewire::actingAs($this->y['admin'])->test(ProtocolForm::class, ['protocol' => $p->fresh()])
            ->assertSeeHtml('tag-archive')->assertSee('Στο αρχείο ΑΡΙΑΔΝΗ (το έτος αποσπάστηκε)')
            ->assertSeeHtml('href="http://archive.example.test/2019/protocol/5"');
        Livewire::actingAs($this->y['admin'])->test(ProtocolList::class)->set('who', 'all')
            ->assertSeeHtml('related-archive')->assertSeeHtml('href="http://archive.example.test/2019/protocol/5"')
            ->assertSeeHtml('/goto/2025/1?find=1')->assertSee('Το έτος 2019 βρίσκεται στο αρχείο ΑΡΙΑΔΝΗ');
        Livewire::actingAs($this->y['admin'])->withQueryParams(['q' => 'αρ:5/2019'])->test(SearchResults::class)
            ->assertSee('Το έτος 2019 έχει μεταφερθεί στο αρχείο ΑΡΙΑΔΝΗ')->assertSeeHtml('href="http://archive.example.test/2019/protocol/5"');
        Livewire::actingAs($this->y['admin'])->withQueryParams(['q' => 'θέμα'])->test(SearchResults::class)
            ->assertSee('Το έτος 2019 βρίσκεται στο αρχείο ΑΡΙΑΔΝΗ');
    }
}

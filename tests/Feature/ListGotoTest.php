<?php

namespace Tests\Feature;

use App\Livewire\ProtocolList;
use App\Models\Protocol;
use Livewire\Livewire;

/**
 * R2x (owner, 2026-12-08): «Μετάβαση σε» in the list's upper pager: a protocol number or a date; the list goes to the
 * page that holds it (under the current filter and sort) and the browser scrolls to the row and lights it.
 */
class ListGotoTest extends FeatureTestCase
{
    private int $year;

    protected function setUp(): void
    {
        parent::setUp();
        $this->year = (int) date('Y');
        $this->setting('showRowsInPage', 2);
        $this->setting('yearInUse', $this->year);
    }

    private function page($test): int
    {
        return $test->viewData('protocols')->currentPage();
    }

    /** @return array<int, Protocol> number => protocol, in this year */
    private function numbers(array $nums, ?int $userId = null): array
    {
        $userId ??= $this->writer()->id;
        $out = [];
        foreach ($nums as $n) {
            $out[$n] = Protocol::factory()->number($n)->create(['user_id' => $userId, 'fakelos' => 'Φ.1']);
        }
        return $out;
    }

    /**
     * the gaps are looked for among the protocols dated in the checks' window (the last 6 months, NumberGaps::find); the
     * factory dates a protocol on a random day of its year, so a gap test dates its protocols today (it failed in CI when
     * the lowest ones fell before the window)
     */
    private function datedToday(array $protocols): void
    {
        Protocol::whereKey(array_map(fn ($x) => $x->id, $protocols))->update(['protocoldate' => now()->toDateString()]);
    }

    public function test_a_number_goes_to_its_page_and_row(): void
    {
        $p = $this->numbers([1, 2, 3, 4, 5, 6, 7]);
        // newest first: 7 6 | 5 4 | 3 2 | 1
        $t = Livewire::actingAs($this->admin())->test(ProtocolList::class)
            ->call('goTo', 'number', ' 3 ');
        $this->assertSame(3, $this->page($t));
        $t->assertDispatched('list-goto', id: $p[3]->id)->assertNotDispatched('toast');
        $this->assertStringContainsString('data-id="'.$p[3]->id.'"', $t->html());
    }

    public function test_a_number_of_another_year(): void
    {
        $this->numbers([1, 2, 3, 4, 5, 6, 7]);
        $w = $this->writer();
        $old = [];
        foreach ([1, 2, 3] as $n) {
            $old[$n] = Protocol::factory()->number($n, $this->year - 1)->create(['user_id' => $w->id]);
        }
        // 7 6 | 5 4 | 3 2 | 1 3/last | 2/last 1/last
        $t = Livewire::actingAs($this->admin())->test(ProtocolList::class)
            ->call('goTo', 'number', '2/'.($this->year - 1));
        $this->assertSame(5, $this->page($t));
        $t->assertDispatched('list-goto', id: $old[2]->id);

        $t->call('goTo', 'number', '1 / '.($this->year - 5));
        $t->assertDispatched('toast', fn ($name, $params) => $params['type'] === 'warning'
            && $params['message'] === 'Δεν υπάρχει πρωτόκολλο του '.($this->year - 5).' σε αυτή τη λίστα.');
    }

    public function test_a_missing_number_shows_the_nearest(): void
    {
        // R2za: a writer does not see the gaps (A11), so a missing number is still «the nearest»; users who see the gaps
        // go to the «ΚΕΝΟ» row (test_a_gap_goes_to_its_row)
        $w = $this->writer();
        $p = $this->numbers([1, 2, 3, 5, 8], $w->id);
        $y = $this->year;
        $t = Livewire::actingAs($w)->test(ProtocolList::class)
            ->call('goTo', 'number', '6');
        $t->assertDispatched('list-goto', id: $p[5]->id)
            ->assertDispatched('toast', fn ($n, $params) => $params['type'] === 'warning'
                && $params['message'] === "Ο αριθμός 6/$y δεν υπάρχει· εμφανίζεται ο πλησιέστερος, 5/$y."
                && ! isset($params['url']));
        $this->assertSame(1, $this->page($t));   // 8 5 | 3 2 | 1

        // equally near: the lower one
        $t->call('goTo', 'number', '4')->assertDispatched('list-goto', id: $p[3]->id);
    }

    /** R2za (owner, 2026-12-18): a missing number goes to its «ΚΕΝΟ» row, drawn under the protocol above it */
    public function test_a_gap_goes_to_its_row(): void
    {
        $p = $this->numbers([1, 2, 3, 5, 8]);
        $this->datedToday($p);
        $y = $this->year;
        // newest first: 8 [ΚΕΝΑ 6–7] 5 | [ΚΕΝΟ 4] 3 2 | 1
        $t = Livewire::actingAs($this->admin())->test(ProtocolList::class)
            ->call('goTo', 'number', '7');
        $t->assertDispatched('list-goto', id: $p[8]->id, gap: "$y-6")->assertNotDispatched('toast');
        $this->assertSame(1, $this->page($t));
        $this->assertStringContainsString('data-gap="'.$y.'-6"', $t->html());

        $t->call('goTo', 'number', "4/$y")->assertDispatched('list-goto', id: $p[5]->id, gap: "$y-4");
        $this->assertSame(1, $this->page($t));   // the row of 4 is drawn right after 5, on 5's page

        // the gaps notice: each number is a button that does the same
        $this->assertStringContainsString("goTo('number', '6/$y')", $t->html());
        $this->assertStringContainsString('data-gap-jump="'.$y.'-4"', $t->html());
    }

    /** R2za: the «ΚΕΝΟ» rows are only in «Όλα» sorted by number: the list changes to it first, and says so */
    public function test_a_gap_switches_the_list_to_show_its_row(): void
    {
        $admin = $this->admin();
        $p = $this->numbers([1, 2, 3, 5, 8], $admin->id);
        $this->datedToday($p);
        $y = $this->year;
        $t = Livewire::actingAs($admin)->test(ProtocolList::class)
            ->set('filter', 'a')->call('sortBy', 'protocoldate')
            ->call('goTo', 'number', '4');
        $t->assertSet('filter', '')->assertSet('field', 'protocolnum')->assertSet('sort', 'desc')
            ->assertDispatched('list-goto', id: $p[5]->id, gap: "$y-4")
            ->assertDispatched('toast', fn ($n, $params) => $params['type'] === 'info'
                && $params['message'] === 'Η λίστα άλλαξε σε «Όλα», ταξινομημένη κατά αριθμό, για να φανεί το κενό.');
        $this->assertStringContainsString('data-gap="'.$y.'-4"', $t->html());
    }

    public function test_a_number_the_filter_hides_offers_the_whole_list(): void
    {
        $me = $this->writer();
        $other = $this->writer();
        $mine = $this->numbers([1, 2, 4], $me->id);
        $this->numbers([3], $other->id);
        $y = $this->year;

        // «Καταχωρίσεις»: only what I registered
        $t = Livewire::actingAs($me)->test(ProtocolList::class)->set('filter', 'a')
            ->call('goTo', 'number', '3');
        $t->assertDispatched('list-goto', id: $mine[2]->id)   // 4 and 2 equally near: the lower
            ->assertDispatched('toast', fn ($n, $params) => $params['message'] === "Ο αριθμός 3/$y δεν είναι σε αυτή τη λίστα· εμφανίζεται ο πλησιέστερος, 2/$y."
                && $params['url'] === url('/home/list').'?goto='.rawurlencode("3/$y")
                && $params['label'] === 'Εμφάνιση στα «Όλα»');
    }

    public function test_the_address_goes_to_a_number_or_a_date(): void
    {
        $p = $this->numbers([1, 2, 3, 4, 5, 6, 7]);
        $t = Livewire::withQueryParams(['goto' => '3/'.$this->year])->actingAs($this->admin())->test(ProtocolList::class);
        $this->assertSame(3, $this->page($t));
        $t->assertDispatched('list-goto', id: $p[3]->id);

        $date = $p[6]->dateOf('protocoldate')->format('Y-m-d');
        Protocol::whereKey(array_map(fn ($x) => $x->id, $p))->update(['protocoldate' => $date]);
        $t = Livewire::withQueryParams(['goto' => $date])->actingAs($this->admin())->test(ProtocolList::class);
        $t->assertDispatched('list-goto', id: $p[7]->id);   // the most recent of that day
        $this->assertSame(1, $this->page($t));
    }

    public function test_a_date_goes_to_the_most_recent_protocol_of_that_day(): void
    {
        $w = $this->writer();
        $y = $this->year;
        $p = [];
        foreach ([1 => '09', 2 => '10', 3 => '10', 4 => '11', 5 => '12'] as $n => $day) {
            $p[$n] = Protocol::factory()->number($n)->onDate("$y-03-$day")->create(['user_id' => $w->id]);
        }
        // 5 4 | 3 2 | 1
        $t = Livewire::actingAs($this->admin())->test(ProtocolList::class)
            ->call('goTo', 'date', "10/03/$y");
        $this->assertSame(2, $this->page($t));
        $t->assertDispatched('list-goto', id: $p[3]->id)->assertNotDispatched('toast');

        // the form's short forms too («9/3/26»)
        $t->call('goTo', 'date', '9/3/'.substr((string) $y, 2))->assertDispatched('list-goto', id: $p[1]->id);

        // no protocol that day: the nearest earlier day
        $t->call('goTo', 'date', "20/03/$y")->assertDispatched('list-goto', id: $p[5]->id)
            ->assertDispatched('toast', fn ($n, $params) => $params['message'] === "Κανένα πρωτόκολλο στις 20/03/$y σε αυτή τη λίστα· εμφανίζεται η πλησιέστερη προηγούμενη ημερομηνία, 12/03/$y.");
        // nothing earlier: the nearest later day, its most recent protocol
        $t->call('goTo', 'date', "01/03/$y")->assertDispatched('list-goto', id: $p[1]->id)
            ->assertDispatched('toast', fn ($n, $params) => $params['message'] === "Κανένα πρωτόκολλο στις 01/03/$y σε αυτή τη λίστα· εμφανίζεται η πλησιέστερη επόμενη ημερομηνία, 09/03/$y.");
    }

    public function test_a_date_under_another_sort_sorts_by_number_again(): void
    {
        $w = $this->writer();
        $y = $this->year;
        $a = Protocol::factory()->number(1)->onDate("$y-03-09")->create(['user_id' => $w->id, 'thema' => 'Β']);
        Protocol::factory()->number(2)->onDate("$y-03-10")->create(['user_id' => $w->id, 'thema' => 'Α']);
        $t = Livewire::actingAs($this->admin())->test(ProtocolList::class)->call('sortBy', 'thema')
            ->call('goTo', 'date', "09/03/$y");
        $t->assertSet('field', 'protocolnum')->assertSet('sort', 'desc')
            ->assertDispatched('list-goto', id: $a->id)
            ->assertDispatched('toast', fn ($n, $params) => $params['type'] === 'info'
                && $params['message'] === 'Η λίστα ταξινομήθηκε ξανά κατά «Αριθμός», για να βρεθεί η ημερομηνία.');

        // a date sort stays as it is; a number is found under any sort
        $t->call('sortBy', 'protocoldate')->assertSet('field', 'protocoldate')
            ->call('goTo', 'date', "09/03/$y")->assertSet('field', 'protocoldate');
        $t->call('sortBy', 'thema')->call('goTo', 'number', '2')->assertSet('field', 'thema');
    }

    public function test_what_is_not_a_number_or_a_date_is_refused(): void
    {
        $this->numbers([1, 2, 3]);
        $t = Livewire::actingAs($this->admin())->test(ProtocolList::class);
        $t->call('goTo', 'number', 'abc')->assertNotDispatched('list-goto')
            ->assertDispatched('toast', fn ($n, $params) => $params['type'] === 'error'
                && $params['message'] === 'Γράψτε αριθμό πρωτοκόλλου, π.χ. 10600 ή 10600/2025.');
        $t->call('goTo', 'date', '32/13/2026')->assertNotDispatched('list-goto')
            ->assertDispatched('toast', fn ($n, $params) => $params['message'] === 'Μη έγκυρη ημερομηνία (π.χ. 9, 9/4 ή 09/04/2026).');
        $t->call('goTo', 'other', '3')->assertNotDispatched('list-goto');
    }

    public function test_the_box_is_in_the_lists_upper_pager_after_a_separator(): void
    {
        $this->numbers([1, 2, 3]);
        $html = Livewire::actingAs($this->admin())->test(ProtocolList::class)->html();
        $this->assertSame(1, substr_count($html, 'id="list-goto-form"'), 'once: the upper pager only');
        $top = substr($html, strpos($html, 'id="pager-top"'));
        $top = substr($top, 0, strpos($top, '</nav>'));
        $this->assertMatchesRegularExpression('~από 2\s*</label>.*class="vr list-goto-separator[^"]*".*Μετάβαση σε.*Εμφάνιση 1–2 από 3~s', $top);

        // other paged lists have no such box
        $this->assertStringNotContainsString('list-goto', Livewire::actingAs($this->admin())->test(\App\Livewire\UserAdmin::class)->html());
    }
}

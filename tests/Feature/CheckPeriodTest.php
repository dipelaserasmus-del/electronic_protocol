<?php

namespace Tests\Feature;

use App\Livewire\IntegrityChecks;
use App\Livewire\ProtocolList;
use App\Livewire\SettingsPage;
use App\Models\Config;
use App\Models\Protocol;
use App\Services\Integrity\CheckPeriod;
use App\Services\NumberGaps;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

/**
 * A13 (owner, 2026-12-03): one period for every check, from «Έλεγχος κενών αριθμών και ασυνεχειών …» (gapCheckMonths)
 * and its unit (gapCheckUnit: ημέρες / εβδομάδες / μήνες): the missing numbers, the list's «Έλεγχοι: N ευρήματα …»
 * line and the default range of «Έλεγχοι» (was a fixed 30 days).
 */
class CheckPeriodTest extends FeatureTestCase
{
    public function test_the_period_in_each_unit_ends_today(): void
    {
        $today = CarbonImmutable::parse('2026-12-03');
        $this->assertSame(['2026-11-04', '2026-12-03'], array_map(fn ($d) => $d->toDateString(), (new CheckPeriod(30, 'days'))->range($today)));
        $this->assertSame('2026-11-06', (new CheckPeriod(4, 'weeks'))->start($today)->toDateString());
        $this->assertSame('2026-06-04', (new CheckPeriod(6, 'months'))->start($today)->toDateString());
        $this->assertSame('2026-12-03', (new CheckPeriod(1, 'days'))->start($today)->toDateString(), 'one day: today');
    }

    public function test_the_words(): void
    {
        $this->assertSame('τις τελευταίες 30 ημέρες', (new CheckPeriod(30, 'days'))->phrase());
        $this->assertSame('τις τελευταίες 2 εβδομάδες', (new CheckPeriod(2, 'weeks'))->phrase());
        $this->assertSame('τους τελευταίους 6 μήνες', (new CheckPeriod(6, 'months'))->phrase());
        $this->assertSame('τον τελευταίο μήνα', (new CheckPeriod(1, 'months'))->phrase());
        $this->assertSame('την τελευταία εβδομάδα', (new CheckPeriod(1, 'weeks'))->phrase());
        $this->assertSame('1 μήνας', (new CheckPeriod(1, 'months'))->label());
        $this->assertSame('10 ημέρες', (new CheckPeriod(10, 'days'))->label());
    }

    public function test_the_setting_with_its_defaults(): void
    {
        $this->assertEquals(new CheckPeriod(6, 'months'), CheckPeriod::current(), 'nothing saved: 6 months, as before A13');
        $this->setting('gapCheckMonths', 3);
        $this->assertEquals(new CheckPeriod(3, 'months'), CheckPeriod::current(), 'a number saved before A13 stays months');
        $this->setting('gapCheckUnit', 'weeks');
        $this->assertEquals(new CheckPeriod(3, 'weeks'), CheckPeriod::current());
        $this->setting('gapCheckUnit', 'years');
        $this->assertEquals(new CheckPeriod(3, 'months'), CheckPeriod::current(), 'an unknown unit: months');
        $this->setting('gapCheckMonths', '');
        $this->setting('gapCheckUnit', 'days');
        $this->assertEquals(new CheckPeriod(6, 'months'), CheckPeriod::current(), 'review of A13: an empty number is 6 months, not 6 days');
        $this->setting('gapCheckUnit', 'months');
        $this->setting('gapCheckMonths', 99);
        $this->assertEquals(new CheckPeriod(24, 'months'), CheckPeriod::current(), 'at most about two years');
    }

    public function test_the_missing_numbers_follow_the_unit(): void
    {
        $today = Carbon::parse('2026-11-12');
        foreach ([1, 3] as $n) {
            Protocol::factory()->number($n, 2026)->onDate('20261020')->create();   // 23 days before
        }
        $this->setting('gapCheckMonths', 4);
        $this->setting('gapCheckUnit', 'weeks');
        $this->assertSame([2026 => [2]], app(NumberGaps::class)->find($today));
        $this->setting('gapCheckUnit', 'days');
        $this->assertSame([], app(NumberGaps::class)->find($today), '4 days: the protocols are older');
    }

    public function test_the_list_and_the_page_use_the_setting(): void
    {
        // the clock stopped at noon: a run that crossed midnight compared the page's «today» with yesterday's (CI, R6p)
        $this->travelTo(CarbonImmutable::today()->setTime(12, 0));
        $today = CarbonImmutable::today();
        $year = $today->year;
        // a date out of order 50 days ago: outside the old fixed 30 days, inside the default 6 months
        $at = $today->subDays(50);
        Protocol::factory()->number(1, $year)->onDate($at->subDay()->format('Ymd'))->create();
        Protocol::factory()->number(2, $year)->onDate($at->addDay()->format('Ymd'))->create();   // after 3
        Protocol::factory()->number(3, $year)->onDate($at->format('Ymd'))->create();
        Protocol::factory()->number(4, $year)->onDate($at->addDays(2)->format('Ymd'))->create();
        $admin = $this->admin();

        if ($year === $at->year) {   // the list counts this year's protocols' findings too; keep the test date-proof
            Livewire::actingAs($admin)->test(ProtocolList::class)->assertSee('1 εύρημα τους τελευταίους 6 μήνες');
        }
        Livewire::actingAs($admin)->test(IntegrityChecks::class)
            ->assertSet('from', $today->subMonthsNoOverflow(6)->addDay()->format('d/m/Y'))
            ->assertSeeHtml('id="check-dates" data-check="dates" data-count="1"')
            ->assertSeeHtml('wire:click="range(\'days\')" id="checks-days"')->assertSee('6 μήνες');

        $this->setting('gapCheckMonths', 30);
        $this->setting('gapCheckUnit', 'days');
        Livewire::actingAs($admin)->test(ProtocolList::class)->assertDontSee('ευρήματα')->assertDontSee('1 εύρημα');
        Livewire::actingAs($admin)->test(IntegrityChecks::class)->assertSet('from', $today->subDays(29)->format('d/m/Y'))
            ->assertSeeHtml('id="check-dates" data-check="dates" data-count="0"');
    }

    public function test_the_gaps_notice_says_the_period(): void
    {
        $today = CarbonImmutable::today();
        foreach ([1, 3] as $n) {
            Protocol::factory()->number($n, $today->year)->onDate($today->format('Ymd'))->create();
        }
        $this->setting('gapCheckMonths', 2);
        $this->setting('gapCheckUnit', 'weeks');
        Livewire::actingAs($this->admin())->test(ProtocolList::class)->assertSeeHtml('id="numberGaps"')
            ->assertSee('(έλεγχος για τις τελευταίες 2 εβδομάδες)');
    }

    public function test_the_administrator_saves_it_with_its_limits(): void
    {
        $page = Livewire::actingAs($this->admin())->test(SettingsPage::class)->call('show', 'numbering');
        $page->set('values.gapCheckMonths', '10')->set('values.gapCheckUnit', 'weeks')->call('save')->assertHasNoErrors();
        $this->assertSame(['10', 'weeks'], [Config::getConfigValueOf('gapCheckMonths'), Config::getConfigValueOf('gapCheckUnit')]);

        $page->set('values.gapCheckMonths', '105')->call('save')->assertHasErrors('values.gapCheckMonths')->assertSee('Έως 104 εβδομάδες.');
        $page->set('values.gapCheckMonths', '25')->set('values.gapCheckUnit', 'months')->call('save')->assertSee('Έως 24 μήνες.');
        $page->set('values.gapCheckMonths', '731')->set('values.gapCheckUnit', 'days')->call('save')->assertHasErrors('values.gapCheckMonths');
        $page->set('values.gapCheckMonths', '730')->call('save')->assertHasNoErrors();
        $page->set('values.gapCheckUnit', 'years')->call('save')->assertHasErrors('values.gapCheckUnit');
        $this->assertSame(['730', 'days'], [Config::getConfigValueOf('gapCheckMonths'), Config::getConfigValueOf('gapCheckUnit')]);
    }

    public function test_the_way_back_reads_months(): void
    {
        $this->assertSame(6, CheckPeriod::asMonths(6, 'months'));
        $this->assertSame(1, CheckPeriod::asMonths(30, 'days'));
        $this->assertSame(2, CheckPeriod::asMonths(31, 'days'));
        $this->assertSame(1, CheckPeriod::asMonths(1, 'weeks'));
        $this->assertSame(6, CheckPeriod::asMonths(6, ''), 'no unit saved: months');
    }
}

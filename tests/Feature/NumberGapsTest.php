<?php

namespace Tests\Feature;

use App\Models\Protocol;
use App\Services\NumberGaps;
use Carbon\Carbon;

/** A02: missing-number reminder on the protocol list. */
class NumberGapsTest extends FeatureTestCase
{
    private function book(int $year, array $numbers, string $mmdd = '0601'): void
    {
        foreach ($numbers as $n) {
            Protocol::factory()->number($n, $year)->onDate($year . $mmdd)->create();
        }
    }

    /** The page's text without tags, spaces collapsed. */
    private function text(string $html): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html))));
    }

    private function gaps(string $today = '2026-11-12'): array
    {
        return app(NumberGaps::class)->find(Carbon::parse($today));
    }

    public function test_finds_a_deleted_number_between_two_existing_ones(): void
    {
        $this->book(2026, [998, 999, 1001, 1002], '1001');

        $this->assertSame([2026 => [1000]], $this->gaps());
    }

    public function test_no_gaps_means_empty_result(): void
    {
        $this->book(2026, [1, 2, 3], '1001');

        $this->assertSame([], $this->gaps());
    }

    public function test_only_protocols_inside_the_window_are_checked(): void
    {
        $this->setting('gapCheckMonths', 3);
        $this->book(2026, [1, 3], '0201');     // February: outside a 3-month window
        $this->book(2026, [10, 12], '1001');   // October: inside

        $this->assertSame([2026 => [11]], $this->gaps());
    }

    public function test_start_number_setting_ignores_lower_numbers(): void
    {
        $this->setting('firstProtocolNum', 50);   // R2c: the start number
        $this->book(2026, [1, 3, 50, 52], '1001');

        $this->assertSame([2026 => [51]], $this->gaps());
    }

    public function test_window_crossing_new_year_checks_each_year_separately(): void
    {
        $this->book(2025, [500, 502], '1215');
        $this->book(2026, [1, 3], '0110');

        $this->assertSame([2025 => [501], 2026 => [2]], $this->gaps('2026-02-01'));
    }

    /** Review finding: start number above the last entry must not produce descending "gaps" */
    public function test_start_number_above_last_entry_gives_no_gaps(): void
    {
        $this->setting('firstProtocolNum', 10);
        $this->book(2026, [1, 2, 3], '1001');

        $this->assertSame([], $this->gaps());
    }

    /** Review finding: links must open the form in the same year as the gap */
    public function test_gap_links_only_for_the_active_protocol_year(): void
    {
        $this->setting('protocolValidate', 0);
        $year = now()->year;
        $this->book($year, [1, 2, 4], now()->format('md'));
        $admin = $this->admin();

        $this->setting('yearInUse', $year - 1);   // form would save into last year's book
        $this->actingAs($admin)->get('/home/list')->assertSee('Κενά στην αρίθμηση')->assertDontSee('/home?num=3', false);

        $this->setting('yearInUse', $year);
        $this->actingAs($admin)->get('/home/list')->assertSee('/home?num=3', false);
    }

    public function test_compact_formatting(): void
    {
        $this->assertSame('37, 88, 100–105', NumberGaps::compact([37, 88, 100, 101, 102, 103, 104, 105]));
    }

    public function test_banner_is_shown_on_protocol_list(): void
    {
        $year = now()->year;
        $this->book($year, [1, 2, 4], now()->format('md'));

        $this->actingAs($this->manager())->get('/home/list')
            ->assertOk()->assertSee('Κενά στην αρίθμηση')->assertSee("έτος $year");
        // S08 (owner, 2026-12-05): no longer for assigners, who cannot fill them
        $this->actingAs($this->assigner())->get('/home/list')->assertOk()->assertDontSee('Κενά στην αρίθμηση');
    }

    /** A11 (owner, 2026-12-03): writers cannot register a past number, so the gaps are not theirs to see */
    public function test_writers_do_not_see_the_gaps(): void
    {
        $year = now()->year;
        $this->book($year, [1, 2, 4], now()->format('md'));

        $this->actingAs($this->writer())->get('/home/list')
            ->assertOk()->assertDontSee('Κενά στην αρίθμηση')->assertDontSee('id="numberGaps"', false);
        $html = \Livewire\Livewire::actingAs($this->writer())->test(\App\Livewire\ProtocolList::class)->call('sortBy', 'protocolnum')->html();
        $this->assertStringNotContainsString('class="gap-row"', $html);
    }

    public function test_banner_is_hidden_without_gaps_and_for_readers(): void
    {
        $year = now()->year;
        $this->book($year, [1, 2, 3], now()->format('md'));
        $this->actingAs($this->writer())->get('/home/list')->assertDontSee('Κενά στην αρίθμηση');

        Protocol::factory()->number(5, $year)->onDate(now()->format('Ymd'))->create();
        $this->actingAs($this->reader())->get('/home/list')->assertDontSee('Κενά στην αρίθμηση');
    }

    public function test_gap_link_prefills_number_for_admin_who_can_choose_numbers(): void
    {
        $this->setting('protocolValidate', 0);
        $year = now()->year;
        $this->book($year, [1, 2, 4], now()->format('md'));
        $admin = $this->admin();

        $this->actingAs($admin)->get('/home/list')->assertSee('/home?num=3', false);
        $this->actingAs($admin)->get('/home?num=3')->assertSee('value="3"', false)
            ->assertSee('placeholder="5"', false);   // R1b: the next free number is shown as a hint
    }

    public function test_filling_the_gap_saves_the_chosen_number(): void
    {
        $this->setting('protocolValidate', 0);
        $year = now()->year;
        $this->book($year, [1, 2, 4], now()->format('md'));

        $this->saveProtocol($this->admin(), ['protocolnum' => 3, 'protocolnum_proposed' => 5, 'thema' => 'Συμπλήρωση κενού']);

        $this->assertDatabaseHas('protocols', ['protocolnum' => 3, 'etos' => $year, 'thema' => 'Συμπλήρωση κενού']);
        $this->assertSame([], app(NumberGaps::class)->find());
    }

    public function test_settings_are_saved_and_validated(): void
    {
        $page = \Livewire\Livewire::actingAs($this->admin())->test(\App\Livewire\SettingsPage::class)->call('show', 'numbering');   // R6f
        $page->set('values.firstProtocolNum', '1000')->set('values.gapCheckMonths', '4')
            ->set('values.gapCheckFromNumber', '7')   // R2c: the old setting is not stored (R6c: only known keys are)
            ->call('save')->assertHasNoErrors();
        $this->assertSame('1000', \App\Models\Config::getConfigValueOf('firstProtocolNum'));
        $this->assertFalse(\App\Models\Config::where('key', 'gapCheckFromNumber')->exists(), 'R2c: the old setting is not stored');
        // 0 is the installer's value (= 1): the page must still save
        $page->set('values.firstProtocolNum', '0')->call('save')->assertHasNoErrors();
        $this->assertSame('4', \App\Models\Config::getConfigValueOf('gapCheckMonths'));

        $page->set('values.gapCheckMonths', '99')->call('save')->assertHasErrors('values.gapCheckMonths');
    }

    /** R2c (owner): missing numbers are rows of the list, a run of them one row, with a button for its first number. */
    public function test_missing_numbers_are_rows_in_the_list(): void
    {
        $this->setting('protocolValidate', 0);
        $year = now()->year;
        $this->book($year, [1, 2, 4, 8, 9], now()->format('md'));   // missing: 3, 5–7
        $admin = $this->admin();

        $html = \Livewire\Livewire::actingAs($admin)->test(\App\Livewire\ProtocolList::class)->html();
        $text = $this->text($html);
        $this->assertSame(2, substr_count($html, 'class="gap-row"'));
        // R2d: the number first, then ΚΕΝΟ / ΚΕΝΑ
        $this->assertStringContainsString("5–7/$year ΚΕΝΑ · 3 αριθμοί", $text);
        $this->assertStringContainsString("3/$year ΚΕΝΟ", $text);
        $this->assertStringContainsString('Καταχώριση με αριθμό 7', $text);
        $this->assertStringContainsString('icon-plus', $html);
        // newest first: 9, 8, [7–5], 4, [3], 2, 1 — the button offers the highest number of the run
        // Z08: a number only where it starts (not after a digit or «/»): the protocols are dated today, and a December
        // date (01/12/2026) holds «2/2026», which came before protocol 2's row
        $at = function (string $t) use ($text): int {
            $this->assertSame(1, preg_match('~(?<![\d/])'.preg_quote($t, '~').'~u', $text, $m, PREG_OFFSET_CAPTURE), "$t is on the page");
            return $m[0][1];
        };
        $order = array_map($at, ["8/$year", "5–7/$year ΚΕΝΑ", "4/$year", "3/$year ΚΕΝΟ", "2/$year"]);
        $sorted = $order; sort($sorted);
        $this->assertSame($sorted, $order, 'rows in number order');
        $this->assertStringContainsString('/home?num=7', $html);
        $this->assertStringContainsString('/home?num=3', $html);
        $this->assertStringNotContainsString('Φαίνονται στη λίστα σε πράσινες γραμμές', $html, 'R2w: the rows say it');

        // ascending: the run follows the protocol below it, the button offers its lowest number
        $asc = \Livewire\Livewire::actingAs($admin)->test(\App\Livewire\ProtocolList::class)->call('sortBy', 'protocolnum')->html();
        $this->assertStringContainsString('/home?num=5', $asc);

        // another filter or sort: no rows, the banner says where to see them
        $other = \Livewire\Livewire::actingAs($admin)->test(\App\Livewire\ProtocolList::class)->call('setFilter', 'd')->html();
        $this->assertStringNotContainsString('class="gap-row"', $other);
        $this->assertStringContainsString('Επιλέξτε «Όλα»', $other);

        // S08: a Υπεύθυνος Πρωτοκόλλου with the checks on sees the rows but can't choose the number: no button
        $this->setting('protocolValidate', 1);
        $manager = \Livewire\Livewire::actingAs($this->manager())->test(\App\Livewire\ProtocolList::class)->html();
        $this->assertSame(2, substr_count($manager, 'class="gap-row"'));
        $this->assertStringNotContainsString('/home?num=', $manager);
        // S08 (owner, 2026-12-05): assigners see no rows, as writers since A11
        $assigner = \Livewire\Livewire::actingAs($this->assigner())->test(\App\Livewire\ProtocolList::class)->html();
        $this->assertStringNotContainsString('class="gap-row"', $assigner);
        $writer = \Livewire\Livewire::actingAs($this->writer())->test(\App\Livewire\ProtocolList::class)->html();
        $this->assertStringNotContainsString('class="gap-row"', $writer);
    }

    /** R2c: the gap check starts at "Αρ.Πρωτοκόλλου για ξεκίνημα"; the old separate setting moves there. */
    public function test_old_gap_start_setting_moves_to_the_start_number(): void
    {
        $this->setting('gapCheckFromNumber', 500);
        $migration = require base_path('database/migrations/2026_11_17_000001_gap_check_from_first_number.php');
        $migration->up();
        $migration->up();   // safe to run again
        $this->assertSame('500', \App\Models\Config::where('key', 'firstProtocolNum')->value('value'));
        $this->assertFalse(\App\Models\Config::where('key', 'gapCheckFromNumber')->exists());
    }

    /** Review of R2c: a run that starts at the start number (no protocol right before it) still has its row upwards. */
    public function test_ascending_row_for_a_run_starting_at_the_start_number(): void
    {
        $this->setting('protocolValidate', 0);
        $this->setting('firstProtocolNum', 5);
        $year = now()->year;
        $this->book($year, [1, 10], now()->format('md'));   // checked: 5–9

        $asc = \Livewire\Livewire::actingAs($this->admin())->test(\App\Livewire\ProtocolList::class)->call('sortBy', 'protocolnum')->html();
        $this->assertStringContainsString('/home?num=5', $asc);
        $asc = $this->text($asc);
        $this->assertStringContainsString("5–9/$year ΚΕΝΑ", $asc);
        $this->assertTrue(strpos($asc, "1/$year") < strpos($asc, '5–9/') && strpos($asc, '5–9/') < strpos($asc, "10/$year"));
    }
}

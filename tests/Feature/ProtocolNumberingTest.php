<?php

namespace Tests\Feature;

use App\Models\Protocol;
use App\Services\ProtocolNumberTaken;
use App\Services\ProtocolNumbering;
use Illuminate\Support\Facades\DB;

/** B08: number allocation is atomic and survives concurrent inserts. */
class ProtocolNumberingTest extends FeatureTestCase
{
    private function make(int $num, int $etos): Protocol
    {
        return Protocol::factory()->number($num, $etos)->create();
    }

    public function test_next_number_is_max_plus_one_per_year(): void
    {
        $this->make(7, 2026);
        $this->make(30, 2025);

        $this->assertSame(8, app(ProtocolNumbering::class)->next(2026));
        $this->assertSame(1, app(ProtocolNumbering::class)->next(2027));
    }

    public function test_duplicate_from_a_concurrent_insert_is_retried_with_next_number(): void
    {
        $this->make(10, 2026);
        $this->make(11, 2026);   // stored by "another request"
        // first read is stale (saw max = 10, as if before the other insert); later reads are correct
        $numbering = new class extends ProtocolNumbering {
            public int $reads = 0;
            public function next(int $etos): int { return ++$this->reads === 1 ? 11 : parent::next($etos); }
        };

        $p = $numbering->create(2026, null, fn (int $num) => Protocol::factory()->number($num, 2026)->create(['thema' => 'δικό μου']));

        $this->assertSame(12, (int) $p->protocolnum);
        $this->assertSame(2, $numbering->reads, 'retried once after the duplicate');
        $this->assertSame(1, Protocol::where('thema', 'δικό μου')->count());
    }

    public function test_manual_number_taken_at_save_time_raises_specific_exception(): void
    {
        $this->make(10, 2026);

        $this->expectException(ProtocolNumberTaken::class);
        app(ProtocolNumbering::class)->create(2026, 10, fn (int $n) => Protocol::factory()->number($n, 2026)->create());
    }

    public function test_lock_is_held_during_allocation_and_released_after(): void
    {
        $heldInside = null;
        app(ProtocolNumbering::class)->create(2026, null, function (int $n) use (&$heldInside) {
            $heldInside = (int) DB::selectOne('SELECT IS_USED_LOCK(?) IS NOT NULL AS u', [ProtocolNumbering::LOCK])->u;
            return Protocol::factory()->number($n, 2026)->create();
        });
        $freeAfter = (int) DB::selectOne('SELECT IS_FREE_LOCK(?) AS f', [ProtocolNumbering::LOCK])->f;

        $this->assertSame(1, $heldInside);
        $this->assertSame(1, $freeAfter);
    }

    public function test_store_with_manual_number_taken_returns_to_form_with_input(): void
    {
        $this->setting('protocolValidate', 0);   // R6d: only an administrator with checks off chooses a number
        $this->make(5, (int) now()->year);

        $admin = $this->admin();
        $this->assertArrayHasKey('protocolnum', $this->saveErrors(fn () => $this->saveProtocol($admin, ['protocolnum' => 5, 'protocolnum_proposed' => 6, 'thema' => 'κρατήστε με'])));
        $this->assertSame(0, \App\Models\Protocol::where('thema', 'κρατήστε με')->count());
    }

    /**
     * Z33 (C32): without «Ενεργό έτος» (legacy mode) the numbering continues from the highest number in use, not from
     * the most recently created row: a gap filled by hand, a replaced «ΕΛΕΥΘΕΡΟ» or a restore from the trash is created
     * last with a lower number, and every automatic number after it was refused as «υπάρχει ήδη».
     */
    public function test_legacy_mode_continues_from_the_highest_number_not_the_newest_row(): void
    {
        $this->setting('yearInUse', '');
        Protocol::factory()->number(1500, 2026)->create(['created_at' => now()->subDays(2)]);
        Protocol::factory()->number(1501, 2026)->create(['created_at' => now()->subDay()]);
        Protocol::factory()->number(1490, 2026)->create(['created_at' => now()]);   // the gap filled last

        $this->assertSame(1502, app(ProtocolNumbering::class)->next(2026));
    }

    public function test_legacy_mode_a_gap_filled_in_an_earlier_year_does_not_set_the_new_years_numbers_back(): void
    {
        $this->setting('yearInUse', '');
        Protocol::factory()->number(1501, 2026)->create(['created_at' => now()->subDay()]);
        Protocol::factory()->number(50, 2025)->create(['created_at' => now()]);

        $this->assertSame(1502, app(ProtocolNumbering::class)->next(2026));
    }

    public function test_legacy_mode_a_new_protocol_after_a_manual_gap_fill_is_saved(): void
    {
        $this->setting('yearInUse', '');
        $this->setting('protocolValidate', 0);
        $year = (int) now()->year;
        Protocol::factory()->number(1500, $year)->create(['created_at' => now()->subDay()]);
        Protocol::factory()->number(1501, $year)->create(['created_at' => now()->subDay()]);
        $this->saveProtocol($this->admin(), ['protocolnum' => 1490, 'protocolnum_proposed' => 1502, 'thema' => 'το κενό']);

        $result = $this->saveProtocol($this->writer(), ['thema' => 'το επόμενο']);

        $this->assertSame(1502, (int) $result->protocol->protocolnum);
    }

    public function test_the_retry_after_a_clash_moves_on_even_when_the_next_number_is_read_the_same(): void
    {
        $this->make(11, 2026);
        // a reading that keeps returning a number in use (as the legacy mode did): the retry must still move on
        $numbering = new class extends ProtocolNumbering {
            public function next(int $etos): int { return 11; }
        };

        $p = $numbering->create(2026, null, fn (int $num) => Protocol::factory()->number($num, 2026)->create(['thema' => 'δικό μου']));

        $this->assertSame(12, (int) $p->protocolnum);
    }

    public function test_a_save_that_finds_no_free_number_says_so_not_number_zero(): void
    {
        $this->app->instance(ProtocolNumbering::class, new class extends ProtocolNumbering {
            public function create(int $etos, ?int $manual, callable $create, int $attempts = 5): Protocol
            {
                throw new \Illuminate\Database\UniqueConstraintViolationException('mysql', 'insert', [], new \Exception('clash'));
            }
        });

        $errors = $this->saveErrors(fn () => $this->saveProtocol($this->writer(), ['thema' => 'χωρίς αριθμό']));

        $this->assertSame(\App\Services\Protocols\ProtocolWriter::NO_FREE_NUMBER, $errors['protocolnum'] ?? null);
    }
}

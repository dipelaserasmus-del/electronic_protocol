<?php

namespace Tests\Feature;

use App\Models\Protocol;
use App\Services\ProtocolNumberTaken;
use App\Services\ProtocolNumbering;
use App\Services\ProtocolNumberingBusy;
use App\Services\ProtocolNumbersExhausted;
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

    /** Z49 (Codex review R03): another connection, as another request, holding the numbering lock */
    private function otherConnection(): \Illuminate\Database\Connection
    {
        config(['database.connections.z49_other' => config('database.connections.'.config('database.default'))]);

        return DB::connection('z49_other');
    }

    private function lockedOut(callable $call): void
    {
        $other = $this->otherConnection();
        $this->assertSame(1, (int) $other->selectOne('SELECT GET_LOCK(?, 1) AS l', [ProtocolNumbering::LOCK])->l);
        $owner = (int) $other->selectOne('SELECT CONNECTION_ID() AS id')->id;
        try {
            $call();
        } finally {
            $heldBy = (int) DB::selectOne('SELECT IS_USED_LOCK(?) AS u', [ProtocolNumbering::LOCK])->u;
            $other->selectOne('SELECT RELEASE_LOCK(?) AS l', [ProtocolNumbering::LOCK]);
            DB::purge('z49_other');
        }
        $this->assertSame($owner, $heldBy, 'the other request still holds it: nothing released what it did not take');
    }

    public function test_a_lock_not_free_in_time_runs_nothing_and_says_so(): void
    {
        $numbering = app(ProtocolNumbering::class);
        $numbering->lockSeconds = 1;
        $calls = 0;
        $this->lockedOut(function () use ($numbering, &$calls) {
            foreach ([
                fn () => $numbering->create(2026, null, function (int $n) use (&$calls) { $calls++; return Protocol::factory()->number($n, 2026)->create(); }),
                fn () => $numbering->locked(function () use (&$calls) { $calls++; }),
            ] as $call) {
                try {
                    $call();
                    $this->fail('ran without the lock');
                } catch (ProtocolNumberingBusy) {
                }
            }
        });
        $this->assertSame(0, $calls, 'the work was not run');
        $this->assertSame(0, Protocol::count(), 'nothing written');
    }

    public function test_an_error_from_get_lock_runs_nothing_either(): void
    {
        $numbering = new class extends ProtocolNumbering {
            protected function getLock(): ?int { return null; }   // GET_LOCK's NULL: an error, e.g. the thread killed
        };
        $this->expectException(ProtocolNumberingBusy::class);
        $numbering->locked(fn () => $this->fail('ran without the lock'));
    }

    public function test_the_lock_is_released_after_the_work_fails(): void
    {
        try {
            app(ProtocolNumbering::class)->locked(fn () => throw new \RuntimeException('the work failed'));
        } catch (\RuntimeException) {
        }
        $this->assertSame(1, (int) DB::selectOne('SELECT IS_FREE_LOCK(?) AS f', [ProtocolNumbering::LOCK])->f);
    }

    public function test_a_save_while_the_lock_is_busy_is_refused_with_the_form_kept(): void
    {
        $numbering = new ProtocolNumbering();
        $numbering->lockSeconds = 1;
        $this->app->instance(ProtocolNumbering::class, $numbering);   // the writer's, waiting 1 s instead of 15
        $this->lockedOut(function () {
            $errors = $this->saveErrors(fn () => $this->saveProtocol($this->writer(), ['thema' => 'περιμένει']));
            $this->assertSame(ProtocolNumberingBusy::MESSAGE, $errors['protocolnum'] ?? null);
        });
        $this->assertSame(0, Protocol::where('thema', 'περιμένει')->count());
    }

    /** Z50 (Codex review R04, owner's answer to question 22): six digits is the rule for the automatic numbers too */
    public function test_the_automatic_numbers_stop_at_999999(): void
    {
        $this->make(999998, 2026);
        $numbering = app(ProtocolNumbering::class);
        $p = $numbering->create(2026, null, fn (int $n) => Protocol::factory()->number($n, 2026)->create());
        $this->assertSame(999999, (int) $p->protocolnum, 'the last one is given');

        $calls = 0;
        try {
            $numbering->create(2026, null, function (int $n) use (&$calls) { $calls++; return Protocol::factory()->number($n, 2026)->create(); });
            $this->fail('a number past 999999 was given');
        } catch (ProtocolNumbersExhausted $e) {
            $this->assertSame(2026, $e->etos);
        }
        $this->assertSame(0, $calls);
        $this->assertSame(2, Protocol::count());
        $this->assertSame(1, app(ProtocolNumbering::class)->nextWithin(2027), 'another year starts again');
    }

    public function test_a_retry_after_a_duplicate_at_the_last_number_stops_there(): void
    {
        $this->make(999998, 2026);
        $this->make(999999, 2026);   // stored by "another request" after this one read the maximum
        $numbering = new class extends ProtocolNumbering {
            public int $reads = 0;
            public function next(int $etos): int { return ++$this->reads === 1 ? 999999 : parent::next($etos); }
        };
        $this->expectException(ProtocolNumbersExhausted::class);
        $numbering->create(2026, null, fn (int $n) => Protocol::factory()->number($n, 2026)->create());
    }

    public function test_a_save_when_the_numbers_are_exhausted_is_refused_with_the_form_kept(): void
    {
        $year = (int) now()->year;
        $this->setting('yearInUse', $year);
        $this->make(999999, $year);
        $errors = $this->saveErrors(fn () => $this->saveProtocol($this->writer(), ['thema' => 'ένα ακόμη']));
        $this->assertStringContainsString('εξαντλήθηκαν', $errors['protocolnum'] ?? '');
        $this->assertSame(0, Protocol::where('thema', 'ένα ακόμη')->count());
    }
}

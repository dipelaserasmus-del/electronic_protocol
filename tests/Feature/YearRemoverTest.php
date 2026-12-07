<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Services\Archive\YearRemover;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Support\DetachedYearsFixture;

/**
 * AR01c: YearRemover deletes exactly one year (rows chunk by chunk under a canary, files only when they are the
 * package's), never a row or a file of another year; idempotent and resumable.
 */
class YearRemoverTest extends FeatureTestCase
{
    use DetachedYearsFixture;

    private array $y;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00'));
        $this->y = $this->twoYears();
        // more protocols of 2019, so the rows go in several chunks
        foreach (range(10, 16) as $n) {
            $p = \App\Models\Protocol::factory()->create(['etos' => 2019, 'protocolnum' => $n, 'protocoldate' => '2019-05-01']);
            \App\Services\Audit\AuditLog::protocol('updated', $p);
        }
        YearRemover::$chunk = 3;
    }

    protected function tearDown(): void
    {
        YearRemover::$chunk = 500;
        YearRemover::$duringChunk = null;
        YearRemover::$afterChunk = null;
        parent::tearDown();
    }

    /** Checksums of every row that is not of 2019 */
    private function others(): array
    {
        $p19 = DB::table('protocols')->where('etos', 2019)->pluck('id')->merge(DB::table('trashed_protocols')->where('etos', 2019)->pluck('protocol_id'))->all();
        $out = [];
        foreach (['protocols' => 'id', 'protocol_assignments' => 'protocol_id', 'attachments' => 'protocol_id', 'audit_log' => 'protocol_id'] as $t => $col) {
            $out[$t] = md5(json_encode(DB::table($t)->where(fn ($q) => $q->whereNull($col)->orWhereNotIn($col, $p19))->orderBy('id')->get()));
        }
        $out['trashed'] = md5(json_encode(DB::table('trashed_protocols')->where('etos', '<>', 2019)->orderBy('id')->get()));
        $out['legacy'] = md5(json_encode(DB::table('legacy_invalid_dates')->whereNotIn('row_id', $p19)->orderBy('id')->get()));
        foreach (['users', 'keepvalues', 'configs'] as $t) {
            $out[$t] = md5(json_encode(DB::table($t)->orderBy('id')->get()));
        }

        return $out;
    }

    private function left(): int
    {
        return DB::table('protocols')->where('etos', 2019)->count() + DB::table('trashed_protocols')->where('etos', 2019)->count();
    }

    public function test_purge_rows_removes_exactly_the_year(): void
    {
        \App\Services\Audit\AuditLog::record('year_removed', 'year', 2019, null);   // a detach entry: stays
        $others = $this->others();
        $plan = (new YearRemover)->plan(2019);
        $this->assertCount(9, $plan['protocols']);
        $this->assertSame([$this->y['deleted19']], $plan['trashed']);
        $this->assertCount(3, $plan['attachments'], 'live, in the trash, and of the deleted protocol');

        $counts = (new YearRemover)->purgeRows(2019);

        $this->assertSame(0, $this->left());
        $this->assertSame([9, 1, 3, 1, 1], [$counts['protocols'], $counts['assignments'], $counts['attachments'], $counts['trashed'], $counts['invalid_dates']]);
        $this->assertSame(0, DB::table('attachments')->whereIn('protocol_id', array_merge($plan['protocols'], $plan['trashed']))->count());
        $this->assertSame(0, DB::table('audit_log')->whereIn('protocol_id', array_merge($plan['protocols'], $plan['trashed']))->count());
        $this->assertSame($others, $this->others(), 'every other row as it was');
        $this->assertTrue(DB::table('audit_log')->where('entity_type', 'year')->exists());
        $this->assertTrue(Storage::exists('arxeio/Φ.1/2019-1.pdf'), 'rows only: no file touched');
    }

    public function test_idempotent_and_resumable(): void
    {
        $others = $this->others();
        YearRemover::$afterChunk = function (int $k) {
            if ($k === 2) {
                throw new \RuntimeException('the server stopped');
            }
        };
        try {
            (new YearRemover)->purgeRows(2019);
            $this->fail('the crash was not injected');
        } catch (\RuntimeException $e) {
            $this->assertSame('the server stopped', $e->getMessage());
        }
        $this->assertSame(3, DB::table('protocols')->where('etos', 2019)->count(), 'two chunks of three done, the rest waits');
        YearRemover::$afterChunk = null;
        (new YearRemover)->purgeRows(2019);
        (new YearRemover)->purgeRows(2019);   // once more: nothing left to do
        $this->assertSame(0, $this->left());
        $this->assertSame($others, $this->others());
    }

    public function test_canary_rolls_back_a_batch_touching_another_year(): void
    {
        $others = $this->others();
        $before = DB::table('protocols')->where('etos', 2019)->count();
        YearRemover::$duringChunk = function ($db) {
            $db->table('protocols')->where('etos', 2025)->limit(1)->delete();   // a faulty delete
        };
        try {
            (new YearRemover)->purgeRows(2019);
            $this->fail('the canary did not stop it');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('θα άλλαζαν εγγραφές άλλου έτους', $e->getMessage());
        }
        $this->assertSame($before, DB::table('protocols')->where('etos', 2019)->count(), 'the chunk rolled back');
        $this->assertSame($others, $this->others());
    }

    public function test_shared_path_and_other_year_files_untouched(): void
    {
        // a 2025 row sharing the path of a 2019 file
        Attachment::create(['protocol_id' => $this->y['p25'][2]->id, 'name' => 'shared.pdf', 'savedPath' => 'arxeio/Φ.1/2019-1.pdf']);
        $hashes = fn () => collect(Storage::allFiles())->reject(fn ($f) => str_starts_with($f, 'arxeio/backups/'))
            ->mapWithKeys(fn ($f) => [$f => hash('sha256', Storage::get($f))])->all();
        $before = $hashes();
        $plan = (new YearRemover)->plan(2019);
        $this->assertNotContains('arxeio/Φ.1/2019-1.pdf', $plan['files'], 'a path another year refers to is never deleted');
        $this->assertContains('trash/Φ.1/2019-2.pdf', $plan['files']);
        $this->assertNull(YearRemover::safe('../.env'));
        $this->assertNull(YearRemover::safe('arxeio/backups/full-backups/x'));
        $this->assertNull(YearRemover::safe('stamped/1-x.pdf'));
        $this->useArchive();
        $this->detach(2019, \App\Models\DetachedYear::REMOVED);
        $result = (new YearRemover)->deleteMatchingPackage(2019, $plan['files']);
        $this->assertSame(2, $result['deleted']);
        $after = $hashes();
        foreach ($before as $path => $hash) {
            if (! in_array($path, $plan['files'], true)) {
                $this->assertSame($hash, $after[$path] ?? null, $path);
            }
        }
        $this->assertSame('content of 2019-1', Storage::get('arxeio/Φ.1/2025-2.pdf'), 'a 2025 file with the same content stays');
        $this->dropArchive();
    }

    public function test_purge_files_hashes_against_the_package_and_stops_on_mismatch_or_reappeared_file(): void
    {
        $live = Attachment::where('protocol_id', $this->y['p19'][0]->id)->sole();
        $open = Attachment::where('protocol_id', $this->y['p25'][0]->id)->sole();
        Storage::put('stamped/'.$live->id.'-abc.pdf', 'stamped 2019');
        Storage::put('stamped/'.$open->id.'-abc.pdf', 'stamped 2025');
        $rows = fn () => DB::table('protocols')->count().'/'.DB::table('attachments')->count();
        $count = $rows();
        $plan = function (array $over = []) use ($live) {
            DB::table('detached_year_files')->delete();
            DB::table('detached_year_files')->insert($over + ['year' => 2019, 'attachment_id' => $live->id, 'path' => 'arxeio/Φ.1/2019-1.pdf',
                'sha256' => hash('sha256', 'content of 2019-1'), 'in_package' => true, 'done' => false]);
        };

        $plan(['sha256' => str_repeat('0', 64)]);
        try {
            (new YearRemover)->purgeFiles(2019);
            $this->fail('a file that differs from the package was deleted');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('διαφέρει από το αντίγραφό του στο πακέτο', $e->getMessage());
        }
        $this->assertTrue(Storage::exists('arxeio/Φ.1/2019-1.pdf'));
        $plan(['in_package' => false]);
        try {
            (new YearRemover)->purgeFiles(2019);
            $this->fail('a file missing from the package was deleted');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('δεν είναι στο πακέτο', $e->getMessage());
        }
        $plan();
        $done = (new YearRemover)->purgeFiles(2019);
        $this->assertSame(1, $done['deleted']);
        $this->assertFalse(Storage::exists('arxeio/Φ.1/2019-1.pdf'));
        $this->assertFalse(Storage::exists('stamped/'.$live->id.'-abc.pdf'));
        $this->assertTrue(Storage::exists('stamped/'.$open->id.'-abc.pdf'), 'stamped copies of the year only');
        $this->assertSame($count, $rows(), 'files only: the rows are untouched');
    }
}

<?php

namespace Tests\Feature;

use App\Models\DetachedYear;
use App\Services\Archive\DetachedLedger;
use App\Services\Archive\DetachedYears;
use App\Services\Backups\BackupDestination;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Support\DetachedYearsFixture;

/**
 * AR01c: the record of the detached years outside the database: three copies written whole, signed with the
 * installation's key; a copy that does not verify, or whose package does not match, or a year too recent, only hides
 * and freezes; «removed» always wins.
 */
class DetachedLedgerTest extends FeatureTestCase
{
    use DetachedYearsFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00'));
        $this->useArchive();
        File::ensureDirectoryExists(BackupDestination::fullRoot());
    }

    protected function tearDown(): void
    {
        $this->dropArchive();
        parent::tearDown();
    }

    /** @return list<string> the three copies */
    private function copies(): array
    {
        return [DetachedLedger::localPath(), BackupDestination::fullRoot().'/'.DetachedLedger::FILE, $this->archiveRoot.'/.'.DetachedLedger::FILE];
    }

    public function test_written_whole_to_three_places_and_signed(): void
    {
        $this->twoYears();
        $this->detach(2019, DetachedYear::REMOVED);
        foreach ($this->copies() as $path) {
            $this->assertFileExists($path);
            $ledger = DetachedLedger::read($path);
            $this->assertTrue($ledger['trusted'], $path);
            $this->assertSame('removed', $ledger['years']['2019']['state']);
        }
        $this->assertSame([], glob(dirname($this->copies()[0]).'/.*.tmp') ?: [], 'no temporary file left');
        $this->assertSame([], glob($this->archiveRoot.'/*.json') ?: [], 'the archive copy is hidden (not a year folder)');
        // a missing copy is written again by the guard
        unlink($this->copies()[1]);
        DetachedYears::guard();
        $this->assertFileExists($this->copies()[1]);
    }

    public function test_a_table_that_cannot_be_read_never_empties_the_ledgers(): void
    {
        // review of AR01c (P1): a restore drops every table while it loads; a guard running then read «no years» and
        // signed that over every copy, erasing the record of the removal
        $this->twoYears();
        $this->detach(2019, DetachedYear::REMOVED);
        $before = array_map('file_get_contents', $this->copies());

        DB::connection()->setTablePrefix('missing_');   // every query now fails: the table is not there
        try {
            $this->assertNull(DetachedLedger::fromDatabase());
            $this->assertSame(0, DetachedLedger::sync());
        } finally {
            DB::connection()->setTablePrefix('');
        }
        $this->assertSame($before, array_map('file_get_contents', $this->copies()), 'every copy as it was');
    }

    public function test_an_older_table_never_writes_away_a_removal_a_signed_copy_records(): void
    {
        // review of AR01c: the table readable but older (a backup made before the removal, loaded, not yet merged)
        $this->twoYears();
        $this->detach(2019, DetachedYear::REMOVED);
        $before = array_map('file_get_contents', $this->copies());
        DB::table('detached_years')->where('year', 2019)->update(['state' => DetachedYear::LOCKED]);

        $this->assertSame(0, DetachedLedger::sync());
        $this->assertSame($before, array_map('file_get_contents', $this->copies()));
        DB::table('detached_years')->delete();
        $this->assertSame(0, DetachedLedger::sync(), 'an empty table neither');
        $this->assertSame($before, array_map('file_get_contents', $this->copies()));
    }

    /**
     * AR01b review with AR01c's sync rule: a signed «removing» with its start is a removal no older table writes away;
     * one without its start (never past the point of no return) is written over, so the year can come back.
     */
    public function test_sync_keeps_a_proven_removing_entry_and_overwrites_an_unproven_one(): void
    {
        $this->twoYears();
        $this->detach(2019, DetachedYear::REMOVING, ['removal_started_at' => now()]);
        $this->assertIsString(DetachedLedger::read($this->copies()[0])['years'][2019]['removal_started_at']);
        $before = array_map('file_get_contents', $this->copies());
        DB::table('detached_years')->where('year', 2019)->update(['state' => DetachedYear::LOCKED, 'removal_started_at' => null]);
        $this->assertSame(0, DetachedLedger::sync());
        $this->assertSame($before, array_map('file_get_contents', $this->copies()));

        // an entry «removing» without removal_started_at (an older copy): merged as locked, then written over
        $years = DetachedLedger::fromDatabase();
        $years['2019']['state'] = DetachedYear::REMOVING;
        foreach ($this->copies() as $path) {
            file_put_contents($path, DetachedLedger::encode($years));
        }
        DB::table('detached_years')->delete();   // a raw load without the record: the merge really runs
        DetachedYears::mergeLedgers();
        $this->assertSame([DetachedYear::LOCKED, null], [DetachedYear::where('year', 2019)->value('state'), DetachedYear::where('year', 2019)->value('removal_started_at')]);
        $this->assertStringContainsString('τίποτα δεν διαγράφηκε', (string) DetachedYear::where('year', 2019)->value('error'));
        $this->assertGreaterThan(0, DetachedLedger::sync());
        $this->assertSame('locked', DetachedLedger::read($this->copies()[0])['years'][2019]['state']);
        // «Επαναφορά» then stays: the guard does not lock it again
        DetachedYear::where('year', 2019)->update(['state' => DetachedYear::OPEN, 'error' => null, 'updated_at' => now()->addMinute()]);
        DetachedYears::changed();
        DetachedYears::guard();
        $this->assertSame(DetachedYear::OPEN, DetachedYear::where('year', 2019)->value('state'));
        $this->assertSame(2, DB::table('protocols')->where('etos', 2019)->count());
    }

    public function test_a_bad_signature_or_package_or_a_recent_year_only_hides(): void
    {
        $this->twoYears();
        $sha = $this->package(2019);
        $write = function (array $years, bool $sign = true) {
            $json = json_decode(DetachedLedger::encode($years), true);
            if (! $sign) {
                $json['hmac'] = str_repeat('0', 64);
            }
            file_put_contents(DetachedLedger::localPath(), json_encode($json));
            DetachedYears::forget();
        };
        $entry = fn (string $sha, string $state = 'removed') => ['state' => $state, 'changed_at' => '2026-12-01T10:00:00+02:00', 'package_manifest_sha256' => $sha, 'digest' => null];
        File::ensureDirectoryExists(dirname(DetachedLedger::localPath()));

        // a raw load with no record: the ledger hides the year at once
        $write(['2019' => $entry($sha)], sign: false);
        $this->assertSame([2019], DetachedYears::hidden());
        $this->assertSame([], DetachedYears::removed(), 'a ledger never says what the backups let go of');

        DetachedYears::mergeLedgers();
        $row = DB::table('detached_years')->where('year', 2019)->first();
        $this->assertSame([DetachedYear::LOCKED, sprintf(DetachedYears::UNTRUSTED, 2019)], [$row->state, $row->error], 'bad signature: hidden only');
        $this->assertSame(2, DB::table('protocols')->where('etos', 2019)->count(), 'nothing deleted');
        $this->assertStringContainsString('ΣΦΑΛΜΑ', $this->sentMails('intra-mail')->last()?->getOriginalMessage()->getSubject() ?? '');

        DB::table('detached_years')->delete();
        $write(['2019' => $entry(str_repeat('a', 64))]);   // signed, but not this package
        DetachedYears::mergeLedgers();
        $this->assertSame(DetachedYear::LOCKED, DB::table('detached_years')->where('year', 2019)->value('state'));

        DB::table('detached_years')->delete();
        $write(['2024' => $entry($sha)]);   // signed, but too recent (2026 − 4 = 2022)
        DetachedYears::mergeLedgers();
        $this->assertSame(DetachedYear::LOCKED, DB::table('detached_years')->where('year', 2024)->value('state'));

        DB::table('detached_years')->delete();
        $write(['2019' => $entry($sha)]);   // signed, its package, old enough
        DetachedYears::mergeLedgers();
        $this->assertSame(DetachedYear::REMOVED, DB::table('detached_years')->where('year', 2019)->value('state'));
        $this->assertSame([2019], DetachedYears::removed());
    }

    public function test_removed_wins_else_the_newest(): void
    {
        $sha = $this->package(2019);
        $a = ['2019' => ['state' => 'removed', 'changed_at' => '2026-11-01T10:00:00+02:00', 'package_manifest_sha256' => $sha, 'digest' => null],
            '2018' => ['state' => 'locked', 'changed_at' => '2026-11-01T10:00:00+02:00', 'package_manifest_sha256' => null, 'digest' => null]];
        $b = ['2019' => ['state' => 'open', 'changed_at' => '2026-12-01T10:00:00+02:00', 'package_manifest_sha256' => null, 'digest' => null],
            '2018' => ['state' => 'open', 'changed_at' => '2026-12-01T10:00:00+02:00', 'package_manifest_sha256' => null, 'digest' => null]];
        File::ensureDirectoryExists(dirname(DetachedLedger::localPath()));
        file_put_contents(DetachedLedger::localPath(), DetachedLedger::encode($a));
        file_put_contents($this->copies()[1], DetachedLedger::encode($b));
        $merged = DetachedLedger::merged();
        $this->assertSame(['removed', 'open'], [$merged[2019]['state'], $merged[2018]['state']]);
    }

    private function ledgerAt(string $path, array $years, bool $sign = true): void
    {
        File::ensureDirectoryExists(dirname($path));
        $json = json_decode(DetachedLedger::encode($years), true);
        if (! $sign) {
            $json['hmac'] = str_repeat('0', 64);
        }
        file_put_contents($path, json_encode($json));
        DetachedYears::forget();
    }

    private function entry(string $state, string $at, ?string $sha = null): array
    {
        return ['state' => $state, 'changed_at' => $at, 'package_manifest_sha256' => $sha, 'digest' => null];
    }

    /** review of AR01c: a copy that does not verify never opens a year, only closes one */
    public function test_an_unverified_copy_only_makes_a_year_more_restricted(): void
    {
        DetachedYears::forceState(2019, DetachedYear::LOCKED);
        $this->ledgerAt(DetachedLedger::localPath(), ['2019' => $this->entry('open', '2030-01-01T00:00:00+02:00'),
            '2018' => $this->entry('locked', '2026-01-01T00:00:00+02:00')], sign: false);
        DetachedYears::mergeLedgers();
        $this->assertSame(DetachedYear::LOCKED, DB::table('detached_years')->where('year', 2019)->value('state'), 'a forged later «open» is ignored');
        $this->assertSame([DetachedYear::LOCKED, sprintf(DetachedYears::UNTRUSTED, 2018)],
            array_values((array) DB::table('detached_years')->where('year', 2018)->first(['state', 'error'])));
    }

    /** review of AR01c: no copy moves a year out of a removal that started */
    public function test_nothing_moves_a_year_out_of_its_removal(): void
    {
        DetachedYears::forceState(2019, DetachedYear::REMOVING, ['removal_started_at' => now()]);
        DetachedYears::forceState(2017, DetachedYear::REMOVED, ['removal_started_at' => now(), 'removed_at' => now()]);
        $this->ledgerAt($this->copies()[1], ['2019' => $this->entry('open', '2030-01-01T00:00:00+02:00'),
            '2017' => $this->entry('locked', '2030-01-01T00:00:00+02:00')]);   // signed, later
        @unlink(DetachedLedger::localPath());
        @unlink($this->copies()[2]);
        DetachedYears::mergeLedgers();
        $this->assertSame([DetachedYear::REMOVED, DetachedYear::REMOVING], DB::table('detached_years')->orderBy('year')->pluck('state')->all());
    }

    /** review of AR01c: a copy that verifies wins over one that does not, whatever their dates */
    public function test_a_signed_copy_wins_over_an_unsigned_one(): void
    {
        $this->ledgerAt(DetachedLedger::localPath(), ['2019' => $this->entry('locked', '2026-11-01T10:00:00+02:00')]);
        $this->ledgerAt($this->copies()[1], ['2019' => $this->entry('open', '2030-01-01T00:00:00+02:00')], sign: false);
        $merged = DetachedLedger::merged();
        $this->assertSame(['locked', true], [$merged[2019]['state'], $merged[2019]['trusted']]);
    }

    /** review of AR01c: a malformed copy does not stop the guard (or a restore): its bad entries are left out */
    public function test_a_malformed_copy_is_left_out_not_fatal(): void
    {
        File::ensureDirectoryExists(dirname(DetachedLedger::localPath()));
        file_put_contents(DetachedLedger::localPath(), json_encode(['format' => 1, 'hmac' => 'x', 'years' => [
            '2019' => ['state' => 'locked', 'changed_at' => ['not', 'a', 'date']],
            '2018' => ['state' => 'whatever', 'changed_at' => '2026-01-01'],
        ]]));
        $this->ledgerAt($this->copies()[1], ['2017' => $this->entry('locked', '2026-11-01T10:00:00+02:00')]);
        $read = DetachedLedger::read(DetachedLedger::localPath());
        $this->assertSame([[], false], [$read['years'], $read['trusted']]);
        DetachedYears::guard();
        $this->assertSame([2017], DB::table('detached_years')->pluck('year')->map(fn ($y) => (int) $y)->all());
    }
}

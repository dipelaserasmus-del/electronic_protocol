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
}

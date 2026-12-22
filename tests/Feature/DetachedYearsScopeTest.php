<?php

namespace Tests\Feature;

use App\Livewire\AuditHistory;
use App\Livewire\ProtocolList;
use App\Livewire\SearchResults;
use App\Livewire\TrashPage;
use App\Models\Attachment;
use App\Models\DetachedYear;
use App\Models\Keepvalue;
use App\Models\Protocol;
use App\Models\User;
use App\Services\Archive\DetachedYears;
use App\Services\Archive\YearPackages;
use App\Services\Archive\YearPackageWriter;
use App\Services\Attachments\Expired;
use App\Services\Attachments\Trash;
use App\Services\Backups\FullBackups;
use App\Services\DateOrder;
use App\Services\Integrity\Checks;
use App\Services\NumberGaps;
use App\Services\ProtocolNumbering;
use App\Services\Protocols\ProtocolTrash;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\DetachedYearsFixture;

/**
 * AR01c: a year locked or detached to ΑΡΙΑΔΝΗ is gone from every reader of the application (the Protocol scope and
 * the explicit filters), with nothing changed when no year is; the readers that must see every row still do.
 */
class DetachedYearsScopeTest extends FeatureTestCase
{
    use DetachedYearsFixture;

    private array $y;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00'));
        $this->setting('yearInUse', 2026);
        $this->y = $this->twoYears();
    }

    /** What every reader shows, as text */
    private function readers(): array
    {
        $admin = $this->y['admin'];
        $out = [];
        $out['list'] = Livewire::actingAs($admin)->test(ProtocolList::class)->set('who', 'all')->html();
        $out['search'] = Livewire::actingAs($admin)->withQueryParams(['q' => 'θέμα'])->test(SearchResults::class)->html();
        $out['print'] = $this->actingAs($admin)->get('/printed?etosForMany=2019')->getContent();
        $out['print25'] = $this->actingAs($admin)->get('/printed?etosForMany=2025')->getContent();
        $out['gaps'] = json_encode([(new NumberGaps)->find(), (new NumberGaps)->between(CarbonImmutable::parse('2019-01-01'), CarbonImmutable::parse('2026-12-31'))]);
        $out['dates'] = json_encode((new DateOrder)->flags([2019, 2025]));
        $out['checks'] = json_encode(app(Checks::class)->run($admin, CarbonImmutable::parse('2019-01-01'), CarbonImmutable::parse('2026-12-31')));
        $out['trash'] = Livewire::actingAs($admin)->test(TrashPage::class)->call('show', 'files')->html().Livewire::actingAs($admin)->test(TrashPage::class)->call('show', 'protocols')->html();
        $out['expired'] = json_encode([app(Expired::class)->query()->pluck('attachments.id'), app(Expired::class)->count()]);
        $out['history'] = Livewire::actingAs($admin)->test(AuditHistory::class)->html();
        $out['goto'] = $this->actingAs($admin)->get('/goto/2025/1/b')->headers->get('Location');

        return $out;
    }

    public function test_without_detached_years_the_sql_is_unchanged(): void
    {
        $this->readers();   // caches warmed
        $log = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->readers();
            $sql = collect(DB::getQueryLog())->map(fn ($q) => $q['query'])
                ->reject(fn ($q) => str_contains($q, 'detached_years') || str_contains($q, '`sessions`') || str_contains($q, '`cache'))->values()->all();
            DB::disableQueryLog();

            return $sql;
        };
        $none = $log();
        DetachedYears::forceState(2019, DetachedYear::OPEN);   // a year unlocked again: open, as one never locked
        $open = $log();

        $this->assertSame($none, $open);
        $this->assertNotEmpty(array_filter($none, fn ($q) => str_contains($q, '`protocols`')));
        $this->assertEmpty(array_filter($none, fn ($q) => str_contains($q, 'not in') && str_contains($q, 'etos')), 'no year filter is added');
    }

    public function test_a_locked_year_disappears_from_every_reader(): void
    {
        $before = $this->readers();
        $this->detach(2019);
        $after = $this->readers();

        foreach (['list', 'search', 'print', 'checks', 'history'] as $reader) {
            $this->assertStringContainsString('Παλαιό θέμα', $before[$reader].$before['trash'], $reader.' showed 2019 before');
        }
        foreach ($after as $reader => $text) {
            $this->assertStringNotContainsString('Παλαιό θέμα', (string) $text, $reader);
            $this->assertStringNotContainsString('2019-1.pdf', (string) $text, $reader);
        }
        $this->assertStringContainsString('Νέο θέμα', $after['list'].$after['search']);
        $this->assertSame($before['print25'], $after['print25'], 'the open year\'s print is byte-identical');
        $this->assertStringNotContainsString('2019', $after['gaps']);
        $this->assertStringNotContainsString('2019', $after['dates']);
        $this->assertStringNotContainsString('3/2019', $after['trash'], 'the deleted protocol of 2019 is not in the trash');
        $this->assertStringContainsString('2025-3.pdf', $after['trash'], 'the open year\'s trash stays');
        $this->assertSame(Attachment::onlyTrashed()->whereIn('protocol_id', collect($this->y['p25'])->pluck('id'))->count(),
            Trash::visibleTo($this->y['admin'])->count());
        $this->assertSame(0, ProtocolTrash::visibleTo($this->y['admin'])->count());
        // the list's open assignments: the writer's 2019 one is not counted
        $groups = (fn () => $this->userGroups())->call(Livewire::actingAs($this->y['admin'])->test(ProtocolList::class)->instance());
        $this->assertSame(1, collect($groups['open'])->firstWhere('id', $this->y['p19'][0]->user_id)['open'] ?? null);
        // the home page's /home/{id}, the receipt
        $this->actingAs($this->y['admin'])->get('/receipt/'.$this->y['p19'][0]->id)->assertNotFound();
        $this->assertSame(3, Protocol::count());
        $this->assertSame(0, $this->y['admin']->openAssignments()->whereHas('protocol', fn ($q) => $q->where('etos', 2019))->count());
    }

    public function test_login_entries_and_protocol_less_attachments_stay_visible(): void
    {
        $this->detach(2019);
        $this->assertTrue(DetachedYears::excludeAudit(\App\Models\AuditEntry::query())->where('action', 'login')->exists(),
            'an entry with no protocol stays (NOT EXISTS with IS NULL, never NOT IN)');
        $this->assertTrue(DetachedYears::excludeAttachments(Attachment::query())->where('savedPath', 'arxeio/no-protocol.pdf')->exists());
        $this->assertFalse(DetachedYears::excludeAttachments(Attachment::withTrashed())->whereIn('protocol_id', [$this->y['p19'][0]->id, $this->y['deleted19']])->exists(),
            'the year\'s files, also of its deleted protocol, are left out');
        $this->assertSame(Attachment::withTrashed()->count() - 3, DetachedYears::excludeAttachments(Attachment::withTrashed())->count());
    }

    public function test_frozen_but_not_hidden_year_is_listed_but_not_writable(): void
    {
        $this->detach(2019, DetachedYear::LOCK_REQUESTED);
        $this->assertSame([2019], DetachedYears::frozen());
        $this->assertSame([], DetachedYears::hidden());
        Livewire::actingAs($this->y['admin'])->test(ProtocolList::class)->set('who', 'all')->assertSee('Παλαιό θέμα 1');
        $this->assertSame(5, Protocol::count(), 'every live protocol (one of 2019 is in the trash)');
        $errors = $this->saveErrors(fn () => $this->saveProtocol($this->y['admin'], ['thema' => 'Αλλαγή'], $this->y['p19'][0]));
        $this->assertSame(DetachedYears::message(2019), $errors['etos']);
    }

    public function test_bypasses_see_every_row(): void
    {
        $this->useArchive();
        $digest = DetachedYears::digest(2019);
        $fingerprint = YearPackageWriter::fingerprint(2019);
        $this->detach(2019);
        $this->assertSame($digest, DetachedYears::digest(2019));
        $this->assertSame($fingerprint, YearPackageWriter::fingerprint(2019));
        $years = collect(YearPackages::years())->keyBy('year');
        $this->assertSame(2, $years[2019]['protocols'], 'two live protocols of 2019 (one is in the trash)');
        $this->assertSame(5, Protocol::allYears()->count());
        $this->assertSame(['2019' => 2, '2025' => 3], FullBackups::protocolsPerYear(DB::connection()), 'the backups count every year');
        // numbering: the hidden rows still hold their numbers
        $this->assertTrue(app(ProtocolNumbering::class)->exists(1, 2019));
        $this->assertSame(3, app(ProtocolNumbering::class)->next(2019), 'after 2/2019 (3/2019 is in the trash)');
        $this->assertSame('2019-1.pdf', basename((string) Attachment::find(DB::table('attachments')->where('savedPath', 'arxeio/Φ.1/2019-1.pdf')->value('id'))->savedPath));
        // the way back still exports a locked year (it is not removed): the exporter reads the table raw
        $this->assertSame(5, DB::table('protocols')->count());
        $this->dropArchive();
    }

    public function test_numbering_exists_and_unique_index_agree_while_locked(): void
    {
        $this->detach(2019);
        $this->setting('protocolValidate', 0);
        $this->assertTrue(app(ProtocolNumbering::class)->exists(2, 2019));
        // the form: a number of a detached year is never «free»
        Livewire::actingAs($this->y['admin'])->test(\App\Livewire\ProtocolForm::class)
            ->set('form.etos', '2019')->set('form.protocolnum', '9')->set('numberTouched', true)
            ->assertSee('είναι στο αρχείο ΑΡΙΑΔΝΗ')->assertDontSee('✔ Ελεύθερος');
        // the empty-book rule: the hidden rows count (no fall-back to firstProtocolNum)
        $this->setting('firstProtocolNum', 500);
        Protocol::query()->delete();   // the visible ones only
        DetachedYears::forget();
        $this->assertSame(1, app(ProtocolNumbering::class)->next(2026));
    }

    public function test_user_and_folder_in_use_counts_include_locked_years(): void
    {
        $user = User::factory()->writer()->create();
        Protocol::factory()->create(['etos' => 2018, 'protocolnum' => 1, 'protocoldate' => '2018-01-01', 'user_id' => $user->id, 'fakelos' => 'Φ.ΜΟΝΟ']);
        $folder = Keepvalue::create(['fakelos' => 'Φ.ΜΟΝΟ', 'describe' => 'Μόνο του 2018']);
        $this->detach(2018);
        $this->assertSame(1, app(\App\Services\Users\UserAccounts::class)->uses($user)['protocols']);
        $this->assertNotNull(app(\App\Services\Users\UserAccounts::class)->cannotDelete($user, $this->y['admin']));
        $this->assertNotNull(app(\App\Services\Folders\FolderCatalog::class)->cannotDelete($folder));
        $listed = User::withCount(['protocols' => fn ($q) => $q->withoutGlobalScope(\App\Models\Scopes\HideDetachedYears::class)])->find($user->id);
        $this->assertSame(1, (int) $listed->protocols_count);
    }

    /**
     * Every raw query on the protocols' tables is a reviewed site: it either must see every row (the bypass list) or
     * leaves the hidden years out itself. A new one is added here after it is checked.
     */
    public function test_raw_sql_sites_are_in_the_allow_list(): void
    {
        $allowed = [
            'app/Console/Commands/FillAttachmentMetadata.php' => 1, 'app/Livewire/FolderSuggestions.php' => 1,
            'app/Console/Commands/PdfSizeReport.php' => 1,   // PC01: read-only totals of every stored PDF (a locked year's still on disk)
            'app/Services/Archive/DetachedYears.php' => 3, 'app/Services/Archive/YearPackageWriter.php' => 15,   // AR01b: databaseCounts() (every row of the year)
            'app/Services/Archive/YearDetach.php' => 9,   // AR01b: the lock and the removal see the hidden year's rows
            'app/Services/Audit/AuditPresenter.php' => 1,   // Z34: an audit row's protocol as «N/YYYY» (admins' history; a hidden year's number too)
            'app/Services/Archive/YearPackages.php' => 6, 'app/Services/Backups/DailyArchive.php' => 1,
            'app/Services/Backups/FullBackups.php' => 4, 'app/Services/Backups/YearArchives.php' => 1,
            'app/Services/Folders/FolderCatalog.php' => 1, 'app/Services/Folders/FolderMerge.php' => 4,
            'app/Services/Folders/Suggestions/FolderSuggester.php' => 1, 'app/Services/Folders/Suggestions/TrainingSet.php' => 2,
            'app/Services/Legacy/LegacyExporter.php' => 1, 'app/Services/Protocols/ProtocolTrash.php' => 5,
            'app/Support/Assignments.php' => 2, 'routes/web.php' => 1,
            'app/Support/LastSeen.php' => 1,   // S09: the latest sign-in per user, of the audit log's login rows (no protocol)
            'app/Services/Disks/HostDisks.php' => 1,   // P21: the size of every stored attachment (a locked year's files still take the disk)
        ];
        $found = [];
        foreach (array_merge(\Illuminate\Support\Facades\File::allFiles(base_path('app')), [new \SplFileInfo(base_path('routes/web.php'))]) as $file) {
            $n = preg_match_all("~DB::table\('(protocols|attachments|trashed_protocols|audit_log)'\)~", (string) file_get_contents($file->getPathname()));
            if ($n > 0) {
                $found[str_replace(base_path().'/', '', $file->getPathname())] = $n;
            }
        }
        foreach ($found as $path => $n) {
            $this->assertArrayHasKey($path, $allowed, "$path queries the protocols' tables raw: review it (hidden years) and add it here");
            $this->assertSame($allowed[$path], $n, "$path has a new raw query on the protocols' tables: review it and update the count");
        }
    }
}

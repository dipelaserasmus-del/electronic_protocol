<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\AuditEntry;
use App\Models\DetachedYear;
use App\Models\FullBackup;
use App\Models\Protocol;
use App\Models\ProtocolAssignment;
use App\Models\YearArchive;
use App\Services\Archive\DetachedLedger;
use App\Services\Archive\DetachedYears;
use App\Services\Archive\YearDetach;
use App\Services\Archive\YearRemover;
use App\Services\Audit\AuditLog;
use App\Services\Backups\FileStore;
use App\Services\Backups\FullBackups;
use App\Services\Protocols\ProtocolTrash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Support\DetachStepsFixture;

/**
 * AR01b, step 2: «Οριστική αφαίρεση» a day after the lock, with the password, the year typed and «κατανοώ»; the
 * scheduler proves everything again (nothing is deleted when anything differs), passes the point of no return, deletes
 * the year's files (each only when it is the package's), then its rows; never anything of another year; resumable after
 * a crash, a stop or the end of the work budget.
 */
class DetachYearRemovalTest extends FeatureTestCase
{
    use DetachStepsFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpDetach();
    }

    protected function tearDown(): void
    {
        $this->tearDownDetach();
        YearRemover::$chunk = 500;
        parent::tearDown();
    }

    /** Locked, a day and a minute later, the removal asked for */
    private function asked(): DetachedYear
    {
        $this->locked();
        $this->travel(24 * 60 + 1)->minutes();
        $this->assertNull($this->requestRemove());

        return $this->row();
    }

    /** @return array<string, string> path => sha256 of every file under storage/app (the ledgers aside: they change) */
    private function disk(): array
    {
        $out = [];
        foreach (File::allFiles(Storage::path('')) as $f) {
            if ($f->getFilename() === DetachedLedger::FILE) {
                continue;
            }
            $out[str_replace(Storage::path(''), '', $f->getPathname())] = hash_file('sha256', $f->getPathname());
        }
        ksort($out);

        return $out;
    }

    private function others(int $year = 2019): array
    {
        $ids = DB::table('protocols')->where('etos', $year)->pluck('id')->merge(DB::table('trashed_protocols')->where('etos', $year)->pluck('protocol_id'))->all();
        $out = [];
        foreach (['protocols' => 'id', 'protocol_assignments' => 'protocol_id', 'attachments' => 'protocol_id', 'audit_log' => 'protocol_id'] as $t => $col) {
            $out[$t] = md5(json_encode(DB::table($t)->where(fn ($q) => $q->whereNull($col)->orWhereNotIn($col, $ids ?: [-1]))
                ->when($t === 'audit_log', fn ($q) => $q->where(fn ($w) => $w->whereNull('entity_type')->orWhere('entity_type', '<>', 'year')))->orderBy('id')->get()));
        }
        $out['trashed'] = md5(json_encode(DB::table('trashed_protocols')->where('etos', '<>', $year)->orderBy('id')->get()));
        foreach (['users', 'keepvalues'] as $t) {
            $out[$t] = md5(json_encode(DB::table($t)->orderBy('id')->get()));
        }

        return $out;
    }

    public function test_removal_refused_before_remove_after_and_allowed_after(): void
    {
        $this->locked();
        $this->assertSame('Η οριστική αφαίρεση γίνεται από 08/12/2026 10:00 (μία ημέρα μετά το κλείδωμα).', $this->requestRemove());
        $this->travel(23)->hours();
        $this->assertStringContainsString('από 08/12/2026 10:00', (string) $this->requestRemove());
        $this->travel(2)->hours();

        $this->assertSame('Λάθος κωδικός.', $this->requestRemove(2019, ['password' => 'nope']));
        $this->assertStringContainsString('Πληκτρολογήστε το έτος ακριβώς', (string) $this->requestRemove(2019, ['typed' => '2091']));
        $this->assertStringContainsString('κατανοείτε', (string) $this->requestRemove(2019, ['understood' => false]));
        DetachedYear::where('year', 2019)->update(['error' => 'κάτι διαφέρει']);
        $this->assertStringContainsString('έχει σφάλμα: κάτι διαφέρει', (string) $this->requestRemove());
        DetachedYear::where('year', 2019)->update(['error' => null]);
        // the archive not reachable, or its manifest changed
        rename($this->archiveRoot.'/2019', $this->archiveRoot.'/2019-away');
        $this->assertStringContainsString('δεν έχει το πακέτο του 2019 όπως κλειδώθηκε', (string) $this->requestRemove());
        rename($this->archiveRoot.'/2019-away', $this->archiveRoot.'/2019');
        $manifest = file_get_contents($this->archiveRoot.'/2019/manifest.json');
        file_put_contents($this->archiveRoot.'/2019/manifest.json', $manifest.' ');
        $this->assertStringContainsString('όπως κλειδώθηκε', (string) $this->requestRemove());
        file_put_contents($this->archiveRoot.'/2019/manifest.json', $manifest);
        $this->assertSame(DetachedYear::LOCKED, $this->row()->state);

        $this->assertNull($this->requestRemove());
        $row = $this->row();
        $this->assertSame(DetachedYear::REMOVE_REQUESTED, $row->state);
        $this->assertSame($this->boss->id, $row->remove_requested_by);
        $this->assertSame('year_remove_requested', AuditEntry::where('entity_type', 'year')->orderByDesc('id')->value('action'));
        // still before the point of no return: «Επαναφορά» brings it back
        $this->assertNull($this->detacher()->unlock(2019, $this->boss));
        $this->assertSame(DetachedYear::OPEN, $this->row()->state);
    }

    public function test_failed_recheck_digest_or_counts_or_unmatched_attachment_deletes_nothing_and_returns_to_locked(): void
    {
        $this->asked();
        $content = Storage::get('arxeio/Φ.1/2019-1.pdf');
        $cases = [
            'digest' => [fn () => DB::table('protocols')->where('id', $this->y['p19'][0]->id)->update(['thema' => 'κρυφή αλλαγή']),
                fn () => DB::table('protocols')->where('id', $this->y['p19'][0]->id)->update(['thema' => $this->y['p19'][0]->thema]), DetachedYears::DIGEST_DIFFERS],
            'file' => [fn () => Storage::put('arxeio/Φ.1/2019-1.pdf', 'other content'), fn () => Storage::put('arxeio/Φ.1/2019-1.pdf', $content), 'δεν είναι στο πακέτο'],
            'package' => [fn () => file_put_contents($this->archiveRoot.'/2019/SHA256SUMS', "0000000000000000000000000000000000000000000000000000000000000000  extra.txt\n", FILE_APPEND),
                fn () => null, 'Ο έλεγχος του πακέτου βρήκε προβλήματα'],
        ];
        $tables = ['protocols', 'protocol_assignments', 'attachments', 'trashed_protocols', 'users', 'keepvalues'];
        foreach ($cases as $name => [$break, $mend, $reason]) {
            $break();
            $rows = $this->rowsChecksum($tables);
            $disk = $this->disk();
            $this->detacher()->work();
            $row = $this->row();
            $this->assertSame(DetachedYear::LOCKED, $row->state, $name);
            $this->assertNull($row->removal_started_at, $name);
            $this->assertStringContainsString($reason, (string) $row->error, $name);
            $this->assertSame($rows, $this->rowsChecksum($tables), "$name: no row changed");
            $this->assertSame($disk, $this->disk(), "$name: no file deleted");
            $this->assertSame(0, DB::table('detached_year_files')->count());
            $this->assertSame('year_remove_failed', AuditEntry::where('entity_type', 'year')->orderByDesc('id')->value('action'));
            $this->assertStringStartsWith('ΣΦΑΛΜΑ: ο έλεγχος πριν από την αφαίρεση του έτους 2019', $this->sentMails('intra-mail')->last()->getOriginalMessage()->getSubject());
            $this->assertSame([2019], DetachedYears::hidden(), 'still hidden');
            // refused while the error is there
            $this->assertStringContainsString('έχει σφάλμα', (string) $this->requestRemove());
            $mend();
            DetachedYear::where('year', 2019)->update(['state' => DetachedYear::REMOVE_REQUESTED, 'error' => null]);
        }
    }

    public function test_removal_deletes_rows_files_stamped_copies_trash_and_history_of_the_year_keeps_detach_entries_releases_backups_and_mails(): void
    {
        $a19 = Attachment::where('protocol_id', $this->y['p19'][0]->id)->first();
        $a25 = Attachment::where('protocol_id', $this->y['p25'][0]->id)->first();
        Storage::put('stamped/'.$a19->id.'-abc.pdf', 'stamped 2019');
        Storage::put('stamped/'.$a25->id.'-abc.pdf', 'stamped 2025');
        AuditLog::protocol('updated', $this->y['p19'][0]);
        AuditLog::protocol('updated', $this->y['p25'][0]);
        $zip = YearArchive::create(['year' => 2019, 'status' => 'ok', 'file' => 'year-2019.zip', 'directory' => '/somewhere', 'created_at' => now()]);
        $p19ids = DB::table('protocols')->where('etos', 2019)->pluck('id')->push($this->y['deleted19'])->all();
        $others = $this->others();
        $disk = collect($this->disk())->reject(fn ($_, $p) => str_contains($p, '2019') || str_starts_with($p, 'stamped/'.$a19->id.'-'))->all();
        $content19only = hash('sha256', 'content of 2019-2');
        $store = fn (string $sha) => is_file(FullBackup::first()->directory.'/'.FileStore::DIR.'/'.substr($sha, 0, 2).'/'.$sha);

        $this->asked();
        $this->assertTrue($store($content19only), 'the backup holds the 2019 file');
        $this->detacher()->work();
        $row = $this->row();
        $this->assertSame(DetachedYear::REMOVED, $row->state, (string) $row->error);
        $this->assertNotNull($row->removal_started_at);
        $this->assertSame(0, DB::table('protocols')->where('etos', 2019)->count() + DB::table('trashed_protocols')->where('etos', 2019)->count());
        foreach (['attachments', 'protocol_assignments', 'audit_log'] as $t) {
            $this->assertSame(0, DB::table($t)->whereIn('protocol_id', $p19ids)->count(), $t);
        }
        $this->assertSame(0, DB::table('legacy_invalid_dates')->whereIn('row_id', $p19ids)->count());
        $this->assertSame(0, DB::table('detached_year_files')->count());
        // files: the year's gone, every other one as it was (the 2025 file with the same content as a 2019 one too)
        $this->assertFalse(Storage::exists('arxeio/Φ.1/2019-1.pdf'));
        $this->assertFalse(Storage::exists('stamped/'.$a19->id.'-abc.pdf'));
        $this->assertSame([], collect($this->disk())->keys()->filter(fn ($p) => str_contains($p, '2019'))->values()->all());
        $this->assertSame($disk, collect($this->disk())->only(array_keys($disk))->all());
        $this->assertSame($others, $this->others());
        // the detach entries stay, of the year's protocols none
        $this->assertSame(['year_lock_requested', 'year_locked', 'year_remove_requested', 'year_removal_started', 'year_removed'],
            AuditEntry::where('entity_type', 'year')->where('entity_id', 2019)->orderBy('id')->pluck('action')->all());
        $removed = AuditEntry::where('action', 'year_removed')->first();
        $this->assertSame(1, $removed->context['counts']['trashed']);
        $this->assertGreaterThan(0, $removed->context['counts']['files']);
        // the backups let go of its files; the year archive zip is kept (owner)
        $this->assertNotNull($row->released_at);
        $this->assertFalse($store($content19only), 'the store let go of the 2019 file');
        $this->assertTrue($store(hash('sha256', 'content of 2019-1')), 'the same content of a 2025 file stays');
        $this->assertSame('year-2019.zip', $zip->fresh()->file);
        // the record
        $this->assertSame([2019], DetachedYears::removed());
        $this->assertSame('removed', DetachedLedger::read(DetachedLedger::localPath())['years'][2019]['state']);
        $subjects = $this->subjects();
        $this->assertTrue(collect($subjects)->contains(fn ($s) => str_starts_with($s, 'Ξεκίνησε η οριστική αφαίρεση του έτους 2019')));
        $this->assertTrue(collect($subjects)->contains(fn ($s) => str_starts_with($s, 'Το έτος 2019 αποσπάστηκε στο αρχείο ΑΡΙΑΔΝΗ')));
        $body = $this->sentMails('intra-mail')->last()->getOriginalMessage()->getHtmlBody();
        $this->assertStringContainsString('ελευθερώθηκαν', $body);
        $this->assertStringContainsString('year-2019.zip', $body);
        // the row of the page keeps the package's counts
        $this->assertSame(2, (int) collect(\App\Services\Archive\YearPackages::years())->firstWhere('year', 2019)['protocols']);
    }

    public function test_nothing_of_another_year_is_touched(): void
    {
        // 2015–2026: protocols, assignments, live, trashed and deleted-protocol files, history
        foreach (range(2015, 2026) as $year) {
            if (in_array($year, [2019, 2025], true)) {
                continue;
            }
            $p = Protocol::factory()->create(['etos' => $year, 'protocolnum' => 1, 'protocoldate' => "$year-04-01"]);
            $q = Protocol::factory()->create(['etos' => $year, 'protocolnum' => 2, 'protocoldate' => "$year-04-02"]);
            ProtocolAssignment::create(['protocol_id' => $p->id, 'user_id' => $this->boss->id, 'type' => 'd']);
            $this->file($p, "arxeio/Φ.$year/a.pdf", "live $year");
            $this->file($p, "arxeio/Φ.$year/b.pdf", "trashed $year")->delete();
            $this->file($q, "arxeio/Φ.$year/c.pdf", "deleted protocol $year");
            AuditLog::protocol('updated', $p);
            app(ProtocolTrash::class)->trash($this->boss, $q);
        }
        // a 2025 row sharing a 2019 path
        Attachment::create(['protocol_id' => $this->y['p25'][2]->id, 'name' => 'shared.pdf', 'savedPath' => 'arxeio/Φ.1/2019-1.pdf']);
        $digests = collect(range(2015, 2026))->reject(fn ($y) => $y === 2019)->mapWithKeys(fn ($y) => [$y => DetachedYears::digest($y)])->all();
        $others = $this->others();
        $disk = collect($this->disk())->reject(fn ($_, $p) => str_contains($p, '2019') && $p !== 'arxeio/Φ.1/2019-1.pdf')->all();

        $this->asked();
        $this->detacher()->work();
        $this->assertSame(DetachedYear::REMOVED, $this->row()->state, (string) $this->row()->error);
        $this->assertTrue(Storage::exists('arxeio/Φ.1/2019-1.pdf'), 'a path a 2025 row refers to stays');
        $this->assertSame($others, $this->others());
        $this->assertSame($disk, collect($this->disk())->only(array_keys($disk))->all());
        $this->assertSame(array_keys($disk), array_keys(collect($this->disk())->only(array_keys($disk))->all()));
        foreach ($digests as $year => $digest) {
            $this->assertSame($digest, DetachedYears::digest($year), "digest of $year");
        }
        // every file another year needs is still in the backups' store
        $b = FullBackup::first();
        foreach (FullBackups::readManifest($b->folder())['files'] as $entry) {
            if (($entry['year'] ?? null) !== 2019) {
                $this->assertFileExists($b->directory.'/'.FileStore::DIR.'/'.substr($entry['sha256'], 0, 2).'/'.$entry['sha256'], $entry['path']);
            }
        }
        // and a new backup is made without the year
        $new = app(FullBackups::class)->makeNow();
        $this->assertSame(FullBackup::OK, $new->status, (string) $new->error);
        $this->assertNotContains(2019, FullBackups::readManifest($new->folder())['scope']['years']);
        $this->assertContains(2019, FullBackups::readManifest($new->folder())['scope']['detached_years']);
    }

    public function test_live_file_differing_from_package_blocks_with_rows_untouched_and_continue_resumes(): void
    {
        $this->asked();
        $planned = null;
        $original = null;
        YearRemover::$afterFile = function () use (&$planned, &$original) {
            if ($planned === null) {
                // after the first file: another file of the plan changes on the disk
                $planned = DB::table('detached_year_files')->where('done', false)->whereNotNull('sha256')->orderBy('id')->value('path');
                $original = Storage::get($planned);
                Storage::put($planned, 'changed by someone');
            }
        };
        $rows = $this->rowsChecksum();
        $this->detacher()->work();
        YearRemover::$afterFile = null;
        $row = $this->row();
        $this->assertSame(DetachedYear::REMOVING, $row->state);
        $this->assertTrue($row->blocked);
        $this->assertStringContainsString('Το αρχείο διαφέρει από το αντίγραφό του στο πακέτο: '.$planned, (string) $row->error);
        $this->assertSame($rows['protocols'], $this->rowsChecksum()['protocols'], 'the rows are untouched');
        $this->assertTrue(Storage::exists($planned));
        $this->assertSame('year_removal_stopped', AuditEntry::where('entity_type', 'year')->orderByDesc('id')->value('action'));
        $this->assertStringStartsWith('ΣΦΑΛΜΑ: η αφαίρεση του έτους 2019 σταμάτησε', $this->sentMails('intra-mail')->last()->getOriginalMessage()->getSubject());
        $this->assertSame([], $this->detacher()->work(), 'a blocked removal waits for a person');
        // the banner, until «Το είδα»
        $this->actingAs($this->boss)->get('/old-years')->assertSee('daily-backup-alert', false)->assertSee('η αφαίρεση σταμάτησε');
        $this->assertNotNull(\App\Services\Archive\YearDetach::alert());

        // «Συνέχεια…» before the cause is fixed: stops again at the same file
        $this->assertSame('Λάθος κωδικός.', $this->detacher()->resume(2019, $this->boss, 'x'));
        $this->assertNull($this->detacher()->resume(2019, $this->boss, 'password'));
        $this->detacher()->work();
        $this->assertTrue($this->row()->blocked);
        // the file restored, «Συνέχεια…»: done
        Storage::put($planned, $original);
        $this->assertNull($this->detacher()->resume(2019, $this->boss, 'password'));
        $this->assertSame('year_removal_resumed', AuditEntry::where('entity_type', 'year')->orderByDesc('id')->value('action'));
        $this->detacher()->work();
        $this->assertSame(DetachedYear::REMOVED, $this->row()->state, (string) $this->row()->error);
        $this->assertFalse(Storage::exists($planned));
        $this->assertNull(\App\Services\Archive\YearDetach::alert(), 'no banner once done');
    }

    /**
     * Review of AR01b: the removal's check (phase A) is not past the point of no return: cut off there (the process
     * dies), nothing may delete the year — not a restore's re-apply, not the guard, not the record merged from a
     * ledger after a raw load. Only phase B (removal_started_at) lets anything be deleted.
     */
    public function test_a_removal_check_cut_off_is_never_purged_by_a_restore_or_a_ledger(): void
    {
        $this->asked();
        $crash = true;
        DB::listen(function ($q) use (&$crash) {
            if ($crash && str_starts_with($q->sql, 'update `detached_years`') && in_array('Αφαίρεση: έλεγχος του πακέτου', $q->bindings, true)) {
                $crash = false;
                throw new \Error('the server stops in the removal\'s check');
            }
        });
        try {
            $this->detacher()->work();
            $this->fail('the crash goes through');
        } catch (\Error $e) {
            $this->assertStringContainsString('removal\'s check', $e->getMessage());
        }
        DetachedYears::forget();
        $row = $this->row();
        $this->assertNull($row->removal_started_at);
        $this->assertNotSame(DetachedYear::REMOVING, $row->state, 'the check is not «removing»');
        $this->assertSame([], DetachedYears::purgeable());
        $this->assertSame([2019], DetachedYears::hidden(), 'still hidden and frozen');
        $disk = $this->disk();

        // a restore's re-apply, the guard: nothing of the year deleted
        DetachedYears::reapply();
        DetachedYears::guard();
        $this->assertSame(2, DB::table('protocols')->where('etos', 2019)->count());
        $this->assertSame(1, DB::table('trashed_protocols')->where('etos', 2019)->count());
        $this->assertSame($disk, $this->disk());

        // a raw load without the record: the ledger written during the check never sets the point of no return
        $entry = DetachedLedger::read(DetachedLedger::localPath())['years'][2019];
        $this->assertArrayNotHasKey('removal_started_at', $entry);
        DB::table('detached_years')->delete();
        DetachedYears::mergeLedgers();
        $row = $this->row();
        $this->assertSame(DetachedYear::LOCKED, $row->state);
        $this->assertNull($row->removal_started_at);
        $this->assertStringContainsString('τίποτα δεν διαγράφηκε', (string) $row->error);
        DetachedYears::reapply();
        $this->assertSame(2, DB::table('protocols')->where('etos', 2019)->count());

        // an older copy that says «removing» without its start: the same, never the point of no return
        $years = DetachedLedger::fromDatabase();
        $years['2019']['state'] = DetachedYear::REMOVING;
        $years['2019']['changed_at'] = now()->addMinute()->toIso8601String();
        unset($years['2019']['removal_started_at']);
        foreach (DetachedLedger::paths() as $path) {
            is_dir(dirname($path)) && file_put_contents($path, DetachedLedger::encode($years));
        }
        DB::table('detached_years')->delete();
        DetachedYears::mergeLedgers();
        $this->assertSame([DetachedYear::LOCKED, null], [$this->row()->state, $this->row()->removal_started_at]);
        DetachedYears::guard();
        $this->assertSame(2, DB::table('protocols')->where('etos', 2019)->count());
        $this->assertSame($disk, $this->disk());
    }

    /** Review of AR01b: past the point of no return the ledger carries its start, and a merge keeps it */
    public function test_the_ledger_carries_the_point_of_no_return(): void
    {
        $this->asked();
        YearRemover::$afterFile = fn () => throw new \Error('crash');
        try {
            $this->detacher()->work();
        } catch (\Error) {
        }
        YearRemover::$afterFile = null;
        $started = $this->row()->removal_started_at;
        $this->assertNotNull($started);
        $this->assertSame($started->toIso8601String(), DetachedLedger::read(DetachedLedger::localPath())['years'][2019]['removal_started_at']);
        $this->assertTrue(DetachedLedger::read(DetachedLedger::localPath())['trusted']);
    }

    /**
     * Re-review of AR01b: a removal past its point of no return, its record lost to a raw load while the archive is not
     * mounted: the year is only kept locked (the package cannot be proven), cannot be reopened, and merges back to
     * «removing» once the archive is there; the ledgers are written again and the removal ends.
     */
    public function test_a_proven_removal_merged_without_the_archive_resumes_when_it_is_back(): void
    {
        $this->asked();
        YearRemover::$afterFile = fn () => throw new \Error('crash');
        try {
            $this->detacher()->work();
        } catch (\Error) {
        }
        YearRemover::$afterFile = null;
        $this->assertNotNull($this->row()->removal_started_at);

        // a raw load without the record, the archive not mounted
        DB::table('detached_years')->delete();
        rename($this->archiveRoot.'/2019', $this->archiveRoot.'/2019-away');
        $this->travel(5)->minutes();
        DetachedYears::guard();
        $row = $this->row();
        $this->assertSame([DetachedYear::LOCKED, null], [$row->state, $row->removal_started_at]);
        $this->assertSame(2, DB::table('protocols')->where('etos', 2019)->count(), 'nothing deleted without the package');
        $this->assertSame('Η αφαίρεση του 2019 έχει ήδη ξεκινήσει σύμφωνα με το υπογεγραμμένο αρχείο των αποσπασμένων ετών: δεν αναιρείται. '
            .'Συνδέστε τον φάκελο του αρχείου (ARCHIVE_DIR)· η αφαίρεση συνεχίζεται μόλις το πακέτο βρεθεί.', $this->detacher()->unlock(2019, $this->boss));
        $this->assertSame(DetachedYear::LOCKED, $this->row()->state);

        // the archive back: merged to «removing» (one way), the ledgers written again, the removal ends
        rename($this->archiveRoot.'/2019-away', $this->archiveRoot.'/2019');
        $this->travel(5)->minutes();
        DetachedYears::guard();
        $row = $this->row();
        $this->assertSame(DetachedYear::REMOVING, $row->state);
        $this->assertNotNull($row->removal_started_at);
        DetachedYears::forceState(2018, DetachedYear::LOCKED);   // another year's change: the ledgers are written again
        $this->assertSame('locked', DetachedLedger::read(DetachedLedger::localPath())['years'][2018]['state']);
        $this->detacher()->work();
        $this->assertSame(DetachedYear::REMOVED, $this->row()->state, (string) $this->row()->error);
        $this->assertSame(0, DB::table('protocols')->where('etos', 2019)->count());
    }

    /** Re-review of AR01b: a file unlinked right before a crash is still counted, once */
    public function test_a_file_deleted_right_before_a_crash_is_counted_once(): void
    {
        $this->asked();
        $plan = (new YearRemover)->plan(2019);
        $files = collect($plan['files'])->filter(fn ($p) => Storage::exists($p));
        $bytes = $files->sum(fn ($p) => Storage::size($p));
        YearRemover::$afterUnlink = fn () => throw new \Error('crash after the unlink');
        try {
            $this->detacher()->work();
        } catch (\Error) {
        }
        YearRemover::$afterUnlink = null;
        $this->detacher()->work();
        $c = $this->row()->removed_counts;
        $this->assertSame([$files->count(), $bytes], [$c['files'], $c['bytes']]);
    }

    /** Review of AR01b: the totals of the removal count what runs cut off (a crash, the budget) deleted too */
    public function test_counts_after_a_crash_and_a_budget_stop_are_the_real_totals(): void
    {
        $this->asked();
        $plan = (new YearRemover)->plan(2019);
        $files = collect($plan['files'])->filter(fn ($p) => Storage::exists($p));
        $bytes = $files->sum(fn ($p) => Storage::size($p));
        $ids = array_merge($plan['protocols'], $plan['trashed']);
        $history = DB::table('audit_log')->whereIn('protocol_id', $ids)->count();
        $this->assertGreaterThanOrEqual(2, $files->count());

        YearRemover::$afterFile = fn () => throw new \Error('crash after a file');
        try {
            $this->detacher()->work();
        } catch (\Error) {
        }
        YearRemover::$afterFile = function () {
            YearDetach::$budget = 0;   // the next file is the last of this run
        };
        $this->detacher()->work();
        YearRemover::$afterFile = null;
        YearDetach::$budget = YearDetach::BUDGET_SECONDS;
        YearRemover::$chunk = 1;
        YearRemover::$afterChunk = fn () => throw new \Error('crash after a chunk');
        try {
            $this->detacher()->work();
        } catch (\Error) {
        }
        YearRemover::$afterChunk = null;
        $this->detacher()->work();

        $row = $this->row();
        $this->assertSame(DetachedYear::REMOVED, $row->state, (string) $row->error);
        $c = $row->removed_counts;
        $this->assertSame([$files->count(), $bytes], [$c['files'], $c['bytes']]);
        $this->assertSame([2, 1, 3, $history], [$c['protocols'], $c['trashed'], $c['attachments'], $c['history']]);
        $this->assertSame($c['files'], AuditEntry::where('action', 'year_removed')->first()->context['counts']['files']);
    }

    /** Review of AR01b: the stamped copies of the year go whatever became of the original; another year's stay */
    public function test_stamped_copies_of_the_year_go_even_when_the_original_was_missing_or_kept(): void
    {
        $missing = Attachment::where('protocol_id', $this->y['p19'][0]->id)->first();
        $kept = Attachment::withTrashed()->where('protocol_id', $this->y['p19'][1]->id)->first();
        $a25 = Attachment::where('protocol_id', $this->y['p25'][0]->id)->first();
        // a 2025 row shares the path of a 2019 file: the file stays
        Attachment::create(['protocol_id' => $this->y['p25'][2]->id, 'name' => 'shared.pdf', 'savedPath' => $kept->savedPath]);
        $this->asked();
        Storage::delete($missing->savedPath);   // lost before the removal
        foreach ([$missing, $kept, $a25] as $a) {
            Storage::put('stamped/'.$a->id.'-x.pdf', 'stamped');
        }
        $this->detacher()->work();
        $this->assertSame(DetachedYear::REMOVED, $this->row()->state, (string) $this->row()->error);
        $this->assertFalse(Storage::exists('stamped/'.$missing->id.'-x.pdf'), 'its original was missing');
        $this->assertFalse(Storage::exists('stamped/'.$kept->id.'-x.pdf'), 'its original was kept for a 2025 row');
        $this->assertTrue(Storage::exists($kept->savedPath));
        $this->assertTrue(Storage::exists('stamped/'.$a25->id.'-x.pdf'), 'another year\'s stays');
    }

    public function test_crash_after_k_files_and_after_k_row_batches_resumes_to_the_same_end_state(): void
    {
        $others = $this->others();
        $this->asked();
        YearRemover::$afterFile = function (int $deleted) {
            throw new \Error('crash after a file');   // the process dies: nothing catches it
        };
        try {
            $this->detacher()->work();
            $this->fail('the crash goes through');
        } catch (\Error $e) {
            $this->assertSame('crash after a file', $e->getMessage());
        }
        YearRemover::$afterFile = null;
        $row = $this->row();
        $this->assertSame(DetachedYear::REMOVING, $row->state);
        $this->assertNotNull($row->removal_started_at);
        $this->assertFalse($row->blocked);
        $this->assertSame(1, DB::table('detached_year_files')->where('done', true)->count());
        $this->assertSame('Η αφαίρεση έχει ήδη ξεκινήσει: δεν αναιρείται.', $this->detacher()->unlock(2019, $this->boss));

        // the rows chunk by chunk, a crash after the first chunk
        YearRemover::$chunk = 1;
        YearRemover::$afterChunk = function (int $k) {
            throw new \Error('crash after a chunk');
        };
        try {
            $this->detacher()->work();
            $this->fail('the crash goes through');
        } catch (\Error $e) {
            $this->assertSame('crash after a chunk', $e->getMessage());
        }
        YearRemover::$afterChunk = null;
        $this->assertSame(1, DB::table('protocols')->where('etos', 2019)->count(), 'one of the two protocols deleted');
        $this->assertSame(DetachedYear::REMOVING, $this->row()->state);

        $this->detacher()->work();
        $this->assertSame(DetachedYear::REMOVED, $this->row()->state, (string) $this->row()->error);
        $this->assertSame(0, DB::table('protocols')->where('etos', 2019)->count() + DB::table('trashed_protocols')->where('etos', 2019)->count());
        $this->assertSame([], collect($this->disk())->keys()->filter(fn ($p) => str_contains($p, '2019'))->values()->all());
        $this->assertSame($others, $this->others());
    }

    public function test_a_lost_plan_is_made_again_from_the_rows_left_and_the_package(): void
    {
        $this->asked();
        YearRemover::$afterFile = fn () => throw new \Error('crash');
        try {
            $this->detacher()->work();
        } catch (\Error) {
        }
        YearRemover::$afterFile = null;
        DB::table('detached_year_files')->delete();
        $this->detacher()->work();
        $this->assertSame(DetachedYear::REMOVED, $this->row()->state, (string) $this->row()->error);
        $this->assertSame([], collect($this->disk())->keys()->filter(fn ($p) => str_contains($p, '2019'))->values()->all());
    }

    public function test_work_budget_stops_cleanly_and_resumes(): void
    {
        // the lock's check out of time: back to waiting, no error
        $this->ready();
        $this->assertNull($this->requestLock());
        YearDetach::$budget = 0;
        $this->detacher()->work();
        $this->assertSame(DetachedYear::LOCK_REQUESTED, $this->row()->state);
        $this->assertNull($this->row()->error);
        YearDetach::$budget = YearDetach::BUDGET_SECONDS;
        $this->detacher()->work();
        $this->assertSame(DetachedYear::LOCKED, $this->row()->state);

        // the removal's check out of time: back to waiting, nothing deleted
        $this->travel(24 * 60 + 1)->minutes();
        $this->assertNull($this->requestRemove());
        YearDetach::$budget = 0;
        $this->detacher()->work();
        $this->assertSame(DetachedYear::REMOVE_REQUESTED, $this->row()->state);
        $this->assertNull($this->row()->removal_started_at);
        $this->assertSame(0, DB::table('detached_year_files')->count());

        // out of time after the first file: the next run goes on
        YearDetach::$budget = YearDetach::BUDGET_SECONDS;
        YearRemover::$afterFile = function () {
            YearDetach::$budget = 0;
        };
        $this->detacher()->work();
        YearRemover::$afterFile = null;
        $row = $this->row();
        $this->assertSame(DetachedYear::REMOVING, $row->state);
        $this->assertFalse($row->blocked);
        $this->assertNull($row->error);
        $this->assertSame(1, DB::table('detached_year_files')->where('done', true)->count());

        // Review of AR01b (#310): out of time after the first batch of rows: the rest waits for the next run
        YearDetach::$budget = YearDetach::BUDGET_SECONDS;
        YearRemover::$chunk = 1;
        YearRemover::$afterChunk = function (int $k) {
            YearDetach::$budget = 0;
        };
        $this->detacher()->work();
        YearRemover::$afterChunk = null;
        $row = $this->row();
        $this->assertSame(DetachedYear::REMOVING, $row->state);
        $this->assertFalse($row->blocked);
        $this->assertNull($row->error);
        $this->assertSame(1, DB::table('protocols')->where('etos', 2019)->count(), 'one batch of rows, then the budget');
        $this->assertSame(1, $row->removed_counts['protocols'] ?? null, 'the batch done is counted');
        $this->assertSame(1, DB::table('trashed_protocols')->where('etos', 2019)->count(), 'the trash waits too');

        YearDetach::$budget = YearDetach::BUDGET_SECONDS;
        $this->detacher()->work();
        $row = $this->row();
        $this->assertSame(DetachedYear::REMOVED, $row->state, (string) $row->error);
        $this->assertSame([2, 1], [$row->removed_counts['protocols'], $row->removed_counts['trashed']]);
        $this->assertSame(0, DB::table('protocols')->where('etos', 2019)->count() + DB::table('trashed_protocols')->where('etos', 2019)->count());
    }

    public function test_new_registration_in_removed_year_still_refused_and_link_points_to_ariadne(): void
    {
        $this->asked();
        $this->detacher()->work();
        $this->assertSame(DetachedYear::REMOVED, $this->row()->state);
        DB::table('configs')->where('key', 'yearInUse')->update(['value' => '2019']);
        $errors = $this->saveErrors(fn () => $this->saveProtocol($this->boss, ['etos' => '2019', 'protocolnum' => '1', 'thema' => 'Ξανά στο 2019']));
        $this->assertSame(DetachedYears::message(2019), $errors['etos']);
        $this->setting('yearInUse', 2026);
        $this->actingAs($this->boss)->get('/protocol/1/2019')->assertNotFound()
            ->assertSee('https://ariadne.example.test/2019/protocol/1', false)->assertSee('Άνοιγμα στην ΑΡΙΑΔΝΗ');
    }
}

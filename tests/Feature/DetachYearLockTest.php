<?php

namespace Tests\Feature;

use App\Models\AuditEntry;
use App\Models\DetachedYear;
use App\Models\Protocol;
use App\Models\User;
use App\Services\Archive\DetachedLedger;
use App\Services\Archive\DetachedYears;
use App\Services\Archive\YearDetach;
use App\Services\Backups\FullBackups;
use App\Support\UserPreferences;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\DetachStepsFixture;

/**
 * AR01b, step 1: the request freezes the year at once (listed, not writable); the scheduler reads the package again in
 * full and compares every row of the year, then hides it; any difference, a damaged package or «Ακύρωση» puts it back
 * open with the reason; «Επαναφορά» is one click from every state before the removal starts.
 */
class DetachYearLockTest extends FeatureTestCase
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
        parent::tearDown();
    }

    private function actions(): array
    {
        return AuditEntry::where('entity_type', 'year')->where('entity_id', 2019)->orderBy('id')->pluck('action')->all();
    }

    public function test_request_freezes_at_once_and_job_checks_in_full_then_hides(): void
    {
        // an administrator who turned the backup e-mails off is told too
        $quiet = User::factory()->admin()->create(['email' => 'quiet-admin@example.test']);
        UserPreferences::set($quiet, 'backupMail', 'off');
        config(['backups.notify_emails' => 'office@example.test']);
        $this->boss->update(['email' => 'boss@example.test']);
        $this->ready();

        $this->actingAs($this->boss);
        $this->assertNull($this->requestLock());
        $row = $this->row();
        $this->assertSame(DetachedYear::LOCK_REQUESTED, $row->state);
        $this->assertSame([2019], DetachedYears::frozen());
        $this->assertSame([], DetachedYears::hidden(), 'frozen but still listed');
        $this->assertSame(3 - 1, Protocol::where('etos', 2019)->count(), 'its live protocols are still seen');
        $this->assertTrue((bool) $row->confirmations['ariadne_shows_year']);
        $this->assertSame('lock_requested', DetachedLedger::read(DetachedLedger::localPath())['years'][2019]['state']);
        $this->assertSame(['year_lock_requested'], $this->actions());

        $this->assertSame([2019], $this->detacher()->work());
        $row->refresh();
        $this->assertSame(DetachedYear::LOCKED, $row->state, (string) $row->error);
        $this->assertSame('2026-12-08 10:00', $row->remove_after->format('Y-m-d H:i'), 'a day after the lock');
        $this->assertSame([2019], DetachedYears::hidden());
        $this->assertSame(0, Protocol::where('etos', 2019)->count(), 'hidden');
        $this->assertSame(2, Protocol::allYears()->where('etos', 2019)->count(), 'nothing deleted');
        $this->assertSame('locked', DetachedLedger::read(DetachedLedger::localPath())['years'][2019]['state']);
        $this->assertSame(['year_lock_requested', 'year_locked'], $this->actions());
        $locked = AuditEntry::where('action', 'year_locked')->first();
        $this->assertNull($locked->user_id, 'written by the scheduler');
        $this->assertSame($this->boss->username, $locked->context['by']);

        $to = $this->sentMails('intra-mail')->map(fn ($m) => $m->getOriginalMessage()->getTo()[0]->getAddress())->unique()->sort()->values()->all();
        $this->assertSame(['boss@example.test', 'office@example.test', 'quiet-admin@example.test'], $to);
        $subjects = $this->subjects();
        $this->assertTrue(collect($subjects)->contains(fn ($s) => str_starts_with($s, 'Αίτηση κλειδώματος του έτους 2019')));
        $this->assertTrue(collect($subjects)->contains(fn ($s) => str_starts_with($s, 'Το έτος 2019 κλειδώθηκε')));
    }

    public function test_the_lock_reads_every_file_of_the_package(): void
    {
        $this->ready();
        $this->assertNull($this->requestLock());
        // one file of the package damaged after it was checked: the full check finds it
        $file = collect(\Illuminate\Support\Facades\File::allFiles($this->archiveRoot.'/2019/files'))->first()?->getPathname();
        $this->assertNotNull($file);
        file_put_contents($file, 'damaged!');
        $this->detacher()->work();
        $row = $this->row();
        $this->assertSame(DetachedYear::OPEN, $row->state);
        $this->assertStringContainsString('Ο έλεγχος του πακέτου βρήκε προβλήματα', (string) $row->error);
        $this->assertSame([], DetachedYears::frozen());
    }

    public function test_with_the_backup_lock_held_work_returns_null_and_nothing_changes(): void
    {
        $this->ready();
        $this->assertNull($this->requestLock());
        $lock = Cache::lock((new \ReflectionClassConstant(FullBackups::class, 'LOCK'))->getValue(), 60);
        $this->assertTrue($lock->get());
        try {
            $this->assertNull($this->detacher()->work());
            $this->assertSame(DetachedYear::LOCK_REQUESTED, $this->row()->state);
        } finally {
            $lock->release();
        }
        $this->detacher()->work();
        $this->assertSame(DetachedYear::LOCKED, $this->row()->state);
    }

    public function test_damaged_package_changed_counts_or_digest_or_cancel_return_to_open_with_reason_audit_and_error_mail(): void
    {
        $this->ready();
        $cases = [
            'digest' => [fn () => DB::table('protocols')->where('id', $this->y['p19'][0]->id)->update(['thema' => 'άλλαξε κρυφά']), 'Τα δεδομένα του έτους άλλαξαν μετά το πακέτο'],
            'counts' => [fn () => DB::table('protocol_assignments')->insert(['protocol_id' => $this->y['p19'][1]->id, 'user_id' => $this->boss->id, 'type' => 'e']), 'Το έτος άλλαξε μετά το πακέτο'],
            'manifest' => [fn () => file_put_contents($this->archiveRoot.'/2019/manifest.json', ' ', FILE_APPEND), 'Το manifest.json του πακέτου του 2019 άλλαξε'],
        ];
        foreach ($cases as $name => [$break, $reason]) {
            $this->assertNull($this->requestLock(), $name);
            $break();
            $mails = count($this->sentMails('intra-mail'));
            $this->detacher()->work();
            $row = $this->row();
            $this->assertSame(DetachedYear::OPEN, $row->state, $name);
            $this->assertStringContainsString($reason, (string) $row->error, $name);
            $this->assertSame('year_lock_failed', AuditEntry::where('entity_type', 'year')->orderByDesc('id')->value('action'), $name);
            $this->assertGreaterThan($mails, count($this->sentMails('intra-mail')));
            $this->assertStringStartsWith('ΣΦΑΛΜΑ: το κλείδωμα του έτους 2019', $this->sentMails('intra-mail')->last()->getOriginalMessage()->getSubject());
            $this->assertSame([], DetachedYears::frozen(), $name);
            // a new package for the next case
            DB::table('detached_years')->delete();
            DetachedYears::changed();
            $this->writePackage();
        }

        // «Ακύρωση» while it waits: open, nothing changed; the job does nothing
        $this->assertNull($this->requestLock());
        $this->assertNull($this->detacher()->cancel(2019, $this->boss));
        $this->assertSame(DetachedYear::OPEN, $this->row()->state);
        $this->assertSame([], $this->detacher()->work());

        // «Ακύρωση» during the check: the job sees it at its next look and stops without changing anything
        $this->assertNull($this->requestLock());
        $detach = $this->detacher();
        // «Ακύρωση» from inside the check, when it writes its first progress
        $unlockOnce = function () {
            static $done = false;
            if (! $done && DetachedYear::where('year', 2019)->value('state') === DetachedYear::LOCKING) {
                $done = true;
                app(YearDetach::class)->unlock(2019, $this->boss);
            }
        };
        DB::listen(function ($q) use ($unlockOnce) {
            if (str_contains($q->sql, 'update `detached_years`') && str_contains($q->sql, 'progress')) {
                $unlockOnce();
            }
        });
        $detach->work();
        $row = $this->row();
        $this->assertSame(DetachedYear::OPEN, $row->state);
        $this->assertNull($row->error, 'a cancel is not an error');
        $this->assertSame(['year_unlocked'], AuditEntry::where('entity_type', 'year')->orderByDesc('id')->limit(1)->pluck('action')->all());
    }

    public function test_crash_in_locking_is_retried_then_released_after_three(): void
    {
        $this->ready();
        // a check cut off once (the server stopped): «locking» with nobody holding the lock; asked again and done
        $this->assertNull($this->requestLock());
        DetachedYear::where('year', 2019)->update(['state' => DetachedYear::LOCKING]);
        $this->detacher()->work();
        $this->assertSame(DetachedYear::LOCKED, $this->row()->state, (string) $this->row()->error);
        $this->assertSame(0, $this->row()->attempts);
        $this->assertNull($this->detacher()->unlock(2019, $this->boss));

        // cut off twice already: the third time it is given up
        $this->assertNull($this->requestLock());
        DetachedYear::where('year', 2019)->update(['state' => DetachedYear::LOCKING]);
        $this->detacher()->work();
        DetachedYear::where('year', 2019)->update(['state' => DetachedYear::LOCKING, 'attempts' => 2]);
        $this->detacher()->work();
        $row = $this->row();
        $this->assertSame(DetachedYear::OPEN, $row->state);
        $this->assertStringContainsString('διακόπηκε 3 φορές', (string) $row->error);
        $this->assertSame('year_lock_failed', AuditEntry::where('entity_type', 'year')->orderByDesc('id')->value('action'));
    }

    public function test_unlock_is_one_click_from_every_pre_removal_state_and_the_year_returns_unchanged(): void
    {
        $this->ready();
        $before = $this->rowsChecksum();
        $digest = DetachedYears::digest(2019);
        foreach ([DetachedYear::LOCK_REQUESTED, DetachedYear::LOCKING, DetachedYear::LOCKED, DetachedYear::REMOVE_REQUESTED, DetachedYear::REMOVE_CHECKING] as $state) {
            $this->assertNull($this->requestLock(), $state);
            DetachedYear::where('year', 2019)->update(['state' => $state]);
            DetachedYears::changed();
            $this->actingAs($this->boss);
            $this->assertNull($this->detacher()->unlock(2019, $this->boss), $state);
            $row = $this->row();
            $this->assertSame(DetachedYear::OPEN, $row->state, $state);
            $this->assertSame($this->boss->id, $row->unlocked_by);
            $this->assertSame([], DetachedYears::frozen());
            $this->assertSame('open', DetachedLedger::read(DetachedLedger::localPath())['years'][2019]['state']);
        }
        $this->assertSame($digest, DetachedYears::digest(2019), 'the year is as it was');
        $this->assertSame(2, Protocol::where('etos', 2019)->count());
        $after = $this->rowsChecksum(['protocols', 'protocol_assignments', 'attachments', 'trashed_protocols', 'users', 'keepvalues']);
        $this->assertSame(array_intersect_key($before, $after), $after);
        $this->assertSame(5, AuditEntry::where('action', 'year_unlocked')->count());
        $this->assertTrue(collect($this->subjects())->contains(fn ($s) => str_starts_with($s, 'Επαναφορά του έτους 2019')));

        // past the point of no return: refused
        $this->assertNull($this->requestLock());
        DetachedYear::where('year', 2019)->update(['state' => DetachedYear::REMOVING, 'removal_started_at' => now()]);
        $this->assertSame('Η αφαίρεση έχει ήδη ξεκινήσει: δεν αναιρείται.', $this->detacher()->unlock(2019, $this->boss));
        $this->assertSame(DetachedYear::REMOVING, $this->row()->state);
    }

    public function test_lock_transition_takes_the_numbering_lock(): void
    {
        $this->ready();
        $locks = [];
        DB::listen(function ($q) use (&$locks) {
            if (str_contains($q->sql, 'GET_LOCK')) {
                $locks[] = $q->sql;
            }
        });
        $this->assertNull($this->requestLock());
        $this->assertNotEmpty($locks, 'the request runs under ProtocolNumbering::locked()');
    }

    public function test_a_download_while_frozen_leaves_the_years_history_alone(): void
    {
        $this->ready();
        $this->assertNull($this->requestLock());
        $a = \App\Models\Attachment::where('protocol_id', $this->y['p19'][0]->id)->first();
        $this->actingAs($this->boss)->get('/download/'.$a->id);
        $entry = AuditEntry::where('action', 'downloaded')->orderByDesc('id')->first();
        $this->assertNotNull($entry);
        $this->assertNull($entry->protocol_id);
        $this->detacher()->work();
        $this->assertSame(DetachedYear::LOCKED, $this->row()->state, (string) $this->row()->error);
    }
}

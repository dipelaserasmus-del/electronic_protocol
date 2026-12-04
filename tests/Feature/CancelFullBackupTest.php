<?php

namespace Tests\Feature;

use App\Livewire\BackupPage;
use App\Models\FullBackup;
use App\Models\Protocol;
use App\Services\Backups\BackupDestination;
use App\Services\Backups\FullBackups;
use App\Services\Backups\ScheduledFullBackups;
use App\Services\DatabaseBackup;
use App\Support\SchedulerHeartbeat;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * R6t (owner, 2026-12-04): «I've started a manual full backup but it stayed in this status for an hour without any further
 * information … we also need a way to cancel an ongoing backup as well as an automatic refresh». The scheduler container
 * was not running: the page now says so (SchedulerHeartbeat), keeps refreshing, and a backup or a check waiting or
 * running can be cancelled.
 */
class CancelFullBackupTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.mysqldump_path' => '/usr/bin/mysqldump']);
        $this->travelTo(CarbonImmutable::parse('2026-12-04 10:00'));
        Mail::fake();
    }

    private function backups(): FullBackups
    {
        return app(FullBackups::class);
    }

    private function root(): string
    {
        return Storage::disk('local')->path(BackupDestination::FULL_DEFAULT_DIR);
    }

    public function test_a_backup_waiting_is_cancelled_at_once_and_never_made(): void
    {
        $admin = $this->admin();
        Protocol::factory()->create();
        $page = Livewire::actingAs($admin)->test(BackupPage::class)->call('requestFull')
            ->assertSee('Σε αναμονή')->assertSeeHtml('wire:click="cancelFull(');
        $b = FullBackup::sole();

        $page->call('cancelFull', $b->id)->assertDispatched('toast', message: 'Ακυρώθηκε το πλήρες αντίγραφο.', type: 'success')
            ->assertSee('Ακυρώθηκε')->assertSee('από '.$admin->name)->assertDontSeeHtml('wire:click="cancelFull(');
        $b->refresh();
        $this->assertSame([FullBackup::CANCELLED, $admin->id], [$b->status, $b->cancelled_by]);
        $this->assertNotNull($b->finished_at);

        $this->assertSame([], $this->backups()->work(), 'the scheduler does not make it');
        $this->assertSame(FullBackup::CANCELLED, $b->fresh()->status);
        $this->assertNull(FullBackups::alert(), 'no banner: it did not fail');
        Mail::assertNothingOutgoing();

        // nothing left to cancel; a new one can be asked for; the cancelled row can be deleted
        $page->call('cancelFull', $b->id)->assertDispatched('toast', type: 'warning');
        $this->assertNotNull($this->backups()->request($admin->id));
        $this->assertNull($this->backups()->delete($b->fresh()));
    }

    public function test_a_backup_being_made_stops_at_its_next_step_and_leaves_nothing_half_written(): void
    {
        $admin = $this->admin();
        Protocol::factory()->create();
        Storage::put('arxeio/Φ.1/1-a.pdf', 'a file');
        // the administrator clicks «Ακύρωση» while the database is copied: the scheduler holds the lock
        $this->app->instance(DatabaseBackup::class, new class('/usr/bin/mysqldump', $admin->id) extends DatabaseBackup {
            public ?string $said = null;

            public function __construct(?string $binary, private int $admin) { parent::__construct($binary); }

            public function dump(string $target): void
            {
                parent::dump($target);
                $this->said = app(FullBackups::class)->cancel(FullBackup::sole(), $this->admin);
            }
        });

        $b = $this->backups()->makeNow($admin->id);
        $this->assertSame('Ζητήθηκε ακύρωση· σταματά στο επόμενο βήμα του.', app(DatabaseBackup::class)->said);
        $this->assertSame([FullBackup::CANCELLED, $admin->id, null], [$b->status, $b->cancelled_by, $b->name]);
        $this->assertSame([], array_values(array_diff(scandir($this->root().'/'.FullBackups::DIR) ?: [], ['.', '..'])),
            'no backup folder, no half-written one');
        Mail::assertNothingOutgoing();
        $this->assertNull(FullBackups::alert());
    }

    public function test_with_nobody_at_work_a_running_backup_is_closed_at_once(): void
    {
        // the scheduler was stopped while it made one: the row says «running», nothing holds the lock
        File::ensureDirectoryExists($this->root().'/antigrafa/.plires-2026-12-04_090000.partial');
        $b = FullBackup::create(['kind' => 'manual', 'status' => FullBackup::RUNNING, 'requested_at' => now(), 'started_at' => now(),
            'directory' => $this->root()]);

        $this->assertSame('Ακυρώθηκε.', $this->backups()->cancel($b, null));
        $this->assertSame(FullBackup::CANCELLED, $b->fresh()->status);
        $this->assertDirectoryDoesNotExist($this->root().'/antigrafa/.plires-2026-12-04_090000.partial');

        // with the lock held (the scheduler at work), it is only asked for
        $other = FullBackup::create(['kind' => 'manual', 'status' => FullBackup::RUNNING, 'requested_at' => now(), 'started_at' => now()]);
        $lock = Cache::lock('full-backup', 60);
        $lock->get();
        $this->assertSame('Ζητήθηκε ακύρωση· σταματά στο επόμενο βήμα του.', $this->backups()->cancel($other, null));
        $this->assertSame([FullBackup::RUNNING, 'Ακύρωση…'], [$other->fresh()->status, $other->fresh()->progress]);
        $lock->release();
        $this->backups()->work();   // the next minute: cut off while cancelled → cancelled, not «failed»
        $this->assertSame(FullBackup::CANCELLED, $other->fresh()->status);
        $this->assertNull(FullBackups::alert());
    }

    public function test_a_check_is_cancelled_back_to_not_checked(): void
    {
        Protocol::factory()->create();
        $b = $this->backups()->makeNow();
        $this->assertSame(FullBackup::OK, $b->status, (string) $b->error);

        $this->assertTrue($this->backups()->requestVerify($b));
        $this->assertSame('Ακυρώθηκε ο έλεγχος.', $this->backups()->cancel($b->fresh(), null));
        $this->assertSame([FullBackup::OK, null], [$b->fresh()->status, $b->fresh()->verify_status]);

        // a check cut off and cancelled, nobody at work: back to «not checked»
        $b->update(['verify_status' => FullBackup::RUNNING]);
        $this->assertSame('Ακυρώθηκε.', $this->backups()->cancel($b->fresh(), null));
        $this->assertSame([FullBackup::OK, null, null], [$b->fresh()->status, $b->fresh()->verify_status, $b->fresh()->cancel_requested_at]);

        // a cancel that came after the backup's last step does not stop its next check
        FullBackup::whereKey($b->id)->update(['cancel_requested_at' => now()]);
        $this->assertTrue($this->backups()->requestVerify($b->fresh()));
        $this->backups()->work();
        $this->assertSame(FullBackup::OK, $b->fresh()->verify_status, (string) $b->fresh()->verify_error);
    }

    /** review of R6t (P2): a check cancelled after the scheduler read it, before it started, is not run */
    public function test_a_check_cancelled_as_the_scheduler_reads_it_is_not_run(): void
    {
        Protocol::factory()->create();
        $b = $this->backups()->makeNow();
        $this->backups()->requestVerify($b);
        $fired = false;
        FullBackup::retrieved(function (FullBackup $row) use (&$fired) {
            if (! $fired && $row->verify_status === FullBackup::QUEUED) {
                $fired = true;   // the administrator clicks «Ακύρωση» just after the scheduler read the row
                $this->assertSame('Ακυρώθηκε ο έλεγχος.', app(FullBackups::class)->cancel(FullBackup::whereKey($row->id)->sole(), null));
            }
        });

        $this->backups()->work();
        $this->assertTrue($fired);
        $this->assertSame([null, null], [$b->fresh()->verify_status, $b->fresh()->verified_at], 'not run: still «not checked»');
        Mail::assertNothingOutgoing();
    }

    /** review of R6t (P2): a cancel while the database is read (few files: no 5-second tick) is not a result */
    public function test_a_check_cancelled_while_the_database_is_read_records_no_result(): void
    {
        Protocol::factory()->create();
        $b = $this->backups()->makeNow();
        $this->backups()->requestVerify($b);
        $fired = false;
        FullBackup::updated(function (FullBackup $row) use (&$fired) {
            if (! $fired && $row->verify_status === FullBackup::RUNNING && $row->progress === 'Έλεγχος…') {
                $fired = true;   // the check has started (the scheduler holds the lock): only asked for
                $this->assertSame('Ζητήθηκε ακύρωση· σταματά στο επόμενο βήμα του.', app(FullBackups::class)->cancel(FullBackup::whereKey($row->id)->sole(), null));
            }
        });

        $this->backups()->work();
        $this->assertTrue($fired);
        $this->assertSame([null, null, null], [$b->fresh()->verify_status, $b->fresh()->verified_at, $b->fresh()->cancel_requested_at]);
        Mail::assertNothingOutgoing();
    }

    public function test_a_cancelled_scheduled_backup_is_not_asked_for_again(): void
    {
        $this->setting('fullBackup', '1');
        $this->setting('fullBackupSince', '2026-12-04 09:00:00');
        $this->travelTo(CarbonImmutable::parse('2026-12-04 21:00'));
        $scheduled = app(ScheduledFullBackups::class);
        $this->assertSame('scheduled', $scheduled->due(CarbonImmutable::now()));
        FullBackup::create(['kind' => 'scheduled', 'status' => FullBackup::CANCELLED, 'requested_at' => now(), 'finished_at' => now()]);

        $this->travel(5)->minutes();
        $this->assertNull($scheduled->due(CarbonImmutable::now()), 'cancelled by an administrator: done for today');
        $this->assertNull(ScheduledFullBackups::alert(), 'and no «not made» warning');
    }

    public function test_the_page_tells_when_the_scheduler_is_not_running(): void
    {
        $admin = $this->admin();
        $page = Livewire::actingAs($admin)->test(BackupPage::class)
            ->assertSee('Η υπηρεσία «scheduler» δεν λειτουργεί')->assertSee('δεν έχει λειτουργήσει ποτέ')
            ->assertSeeHtml('wire:poll.15s');
        $page->call('requestFull')->assertSee('δεν ξεκινά: η υπηρεσία «scheduler» δεν λειτουργεί')->assertSeeHtml('wire:poll.5s');

        SchedulerHeartbeat::beat();
        Livewire::actingAs($admin)->test(BackupPage::class)
            ->assertDontSee('Η υπηρεσία «scheduler» δεν λειτουργεί')->assertSee('ξεκινά μέσα σε ένα λεπτό');

        $this->travel(SchedulerHeartbeat::STALE_MINUTES + 1)->minutes();
        Livewire::actingAs($admin)->test(BackupPage::class)
            ->assertSee('Η υπηρεσία «scheduler» δεν λειτουργεί')->assertSee('τελευταία φορά 04/12/2026 10:00');
    }

    /** review of R6t (P2): the demo's and the real copy's schedulers share a cache folder: each page reads its own */
    public function test_another_applications_scheduler_does_not_count(): void
    {
        $key = 'database.connections.'.config('database.default').'.database';
        $database = config($key);
        config([$key => 'protocol_real']);   // the other stack beats
        SchedulerHeartbeat::beat();
        $this->assertTrue(SchedulerHeartbeat::alive());
        config([$key => $database]);
        $this->assertFalse(SchedulerHeartbeat::alive(), 'not this application\'s scheduler');
        Livewire::actingAs($this->admin())->test(BackupPage::class)->assertSee('Η υπηρεσία «scheduler» δεν λειτουργεί');
    }

    public function test_the_scheduler_beats_every_minute(): void
    {
        $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->first(fn ($e) => $e->description === 'scheduler-heartbeat');
        $this->assertNotNull($event, 'routes/console.php');
        $this->assertSame('* * * * *', $event->expression);

        $this->assertFalse(SchedulerHeartbeat::alive());
        $event->run($this->app);
        $this->assertTrue(SchedulerHeartbeat::alive());
    }
}

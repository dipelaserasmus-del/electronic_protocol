<?php

namespace Tests\Feature;

use App\Livewire\IntegrityChecks;
use App\Models\Attachment;
use App\Models\AttachmentProblem;
use App\Models\FileCheckRun;
use App\Models\Protocol;
use App\Services\Attachments\FileChecks;
use App\Support\ScheduledJobs;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * A15 (owner, 2026-12-22): an attachment whose file is no longer on the disk, or no longer the same, is found at night and
 * shown on «Έλεγχοι»; the files the old application had already lost are counted apart.
 */
class FileChecksTest extends FeatureTestCase
{
    private int $n = 0;

    private function file(string $content = 'περιεχόμενο', array $protocol = []): Attachment
    {
        $p = Protocol::factory()->number(++$this->n, 2024)->create($protocol);
        $a = Attachment::factory()->withFile($content)->create(['protocol_id' => $p->id, 'name' => "αρχείο {$this->n}.pdf"]);
        $path = "arxeio/ελεγχος/{$this->n}.pdf";   // each its own file, whatever the factory names it
        Storage::put($path, $content);
        $a->update(['savedPath' => $path]);

        return $a->fresh();
    }

    private function run_(bool $all = true): FileCheckRun
    {
        return app(FileChecks::class)->run(fn () => false, $all);
    }

    /** @return array<int, string> attachment id => problem */
    private function problems(): array
    {
        return AttachmentProblem::orderBy('attachment_id')->pluck('problem', 'attachment_id')->all();
    }

    public function test_missing_and_changed_files_are_found_and_nothing_is_changed(): void
    {
        [$good, $lost, $shorter, $same] = [$this->file('καλό'), $this->file('χάθηκε'), $this->file('κόπηκε'), $this->file('abcdef')];
        $before = DB::table('attachments')->orderBy('id')->get()->toArray();
        Storage::delete($lost->savedPath);
        Storage::put($shorter->savedPath, 'κό');
        Storage::put($same->savedPath, 'abcdeX');   // the same size: only reading it whole shows it

        $run = $this->run_();
        $this->assertNull($run->error);
        $this->assertSame([4, 0, 0], [$run->files, $run->old_missing, $run->unmeasured]);
        $this->assertSame([$lost->id => 'missing', $shorter->id => 'changed', $same->id => 'changed'], $this->problems());
        $this->assertEquals($before, DB::table('attachments')->orderBy('id')->get()->toArray());
        $this->assertSame('κό', Storage::get($shorter->savedPath));
        $this->assertTrue(Storage::exists($good->savedPath));
    }

    public function test_a_file_put_back_is_no_longer_reported_and_the_first_date_stays_while_it_is_missing(): void
    {
        $a = $this->file('το έγγραφο');
        Storage::delete($a->savedPath);
        $this->travelTo('2026-12-01 20:00:00');
        $this->run_();
        $this->travelTo('2026-12-02 20:00:00');
        $this->run_(all: false);
        $this->assertSame('2026-12-01 20:00:00', (string) AttachmentProblem::sole()->found_at);

        Storage::put($a->savedPath, 'άλλο έγγραφ');   // a wrong file put in its place
        $this->run_(all: false);
        $this->assertSame([$a->id => 'changed'], $this->problems());
        Storage::put($a->savedPath, 'το έγγραφο');
        $this->run_(all: false);
        $this->assertSame([], $this->problems());
    }

    public function test_files_missing_from_before_are_only_counted(): void
    {
        $this->file();
        $old = $this->file();
        $unmeasured = $this->file();
        DB::table('attachments')->whereIn('id', [$old->id, $unmeasured->id])->update(['size' => null, 'sha256' => null]);
        Storage::delete($old->savedPath);

        $run = $this->run_();
        $this->assertSame([1, 1, 1], [$run->files, $run->old_missing, $run->unmeasured]);
        $this->assertSame([], $this->problems());
        Livewire::actingAs($this->admin())->test(IntegrityChecks::class)->assertSee('Ένα ακόμη αρχείο έλειπε')->assertSeeHtml('id="check-files" data-count="0"');
    }

    public function test_the_trash_ada_rows_and_deleted_protocols_are_left_out(): void
    {
        $trashed = $this->file();
        $trashed->delete();
        $orphan = $this->file();
        DB::table('protocols')->where('id', $orphan->protocol_id)->delete();
        Attachment::factory()->create(['ada' => 'ΑΔΑ-ΔΟΚΙΜΗ', 'savedPath' => null]);
        Storage::delete([$trashed->savedPath, $orphan->savedPath]);

        $run = $this->run_();
        $this->assertSame([0, 0, []], [$run->files, $run->old_missing, $this->problems()]);
    }

    /** A disconnected disk is one message, not thousands of lost files; what was known before stays */
    public function test_most_files_missing_at_once_is_the_disk(): void
    {
        $files = array_map(fn () => $this->file(), range(1, 12));
        Storage::delete($files[0]->savedPath);
        $this->run_();
        Storage::delete(array_map(fn ($a) => $a->savedPath, array_slice($files, 1, 8)));

        $this->assertTrue($this->run_()->unavailable);
        $this->assertSame([$files[0]->id => 'missing'], $this->problems());
        $this->actingAs($this->admin())->get('/home/list')->assertSee('δεν ήταν διαθέσιμος');

        foreach (array_slice($files, 1, 8) as $a) {
            Storage::put($a->savedPath, 'περιεχόμενο');
        }
        $this->assertFalse($this->run_()->unavailable);
    }

    /** Every file is read whole within READ_DAYS runs, on from where the last run stopped */
    public function test_each_run_reads_a_part_and_all_are_read_in_turn(): void
    {
        $files = array_map(fn ($i) => $this->file("abc $i"), range(10, 35));   // 26 files: 2 a run
        $last = end($files);
        Storage::put($last->savedPath, 'abc 99');
        for ($i = 1; $i <= 12; $i++) {
            $this->assertSame(2, $this->run_(all: false)->files_read);
        }
        $this->assertSame([], $this->problems());
        $this->run_(all: false);
        $this->assertSame([$last->id => 'changed'], $this->problems());
        $this->assertSame($files[1]->id, $this->run_(all: false)->last_id, 'round again from the first');
    }

    public function test_reading_stops_when_told_and_goes_on_the_next_time(): void
    {
        $files = array_map(fn () => $this->file(), range(1, 30));
        $asked = 0;
        $run = app(FileChecks::class)->run(function () use (&$asked) { return ++$asked > 1; });
        $this->assertSame([1, $files[0]->id], [$run->files_read, $run->last_id]);
        $this->assertSame($files[2]->id, $this->run_(all: false)->last_id);
    }

    /** Renaming a lost or damaged attachment, or its «Διατήρηση», must not make the file look right */
    /** Review of #454: the files with a wrong size are read too, so the time limit holds for them as well */
    public function test_damaged_files_are_not_read_past_the_limit_but_missing_ones_are_noted(): void
    {
        $changed = $this->file('αλλαγμένο.pdf');
        $gone = $this->file('χαμένο.pdf');
        Storage::put($changed->savedPath, 'άλλο μήκος από πριν, πολύ μεγαλύτερο');
        Storage::delete($gone->savedPath);

        $run = app(FileChecks::class)->run(fn () => true);
        $this->assertSame(0, $run->files_read);
        $this->assertSame([$gone->id], AttachmentProblem::pluck('attachment_id')->all());
        $this->run_();
        $this->assertEqualsCanonicalizing([$gone->id, $changed->id], AttachmentProblem::pluck('attachment_id')->all(), 'the next run finds it');
    }

    /** Review of #455: many damaged files, read again every day, must not keep the day's part from being read */
    public function test_known_problems_leave_time_for_the_days_part(): void
    {
        $changed = $this->file('αρχικό');
        $good = $this->file('καλό');
        Storage::put($changed->savedPath, 'χαλασμένο');
        $this->run_();
        FileCheckRun::query()->update(['last_id' => $changed->id]);   // the next part starts at the good one

        $checks = app(FileChecks::class);
        $checks->suspectSeconds = 0;
        $run = $checks->run(fn () => false);
        $this->assertSame([1, $good->id], [$run->files_read, $run->last_id], 'only the part was read');
        $this->assertSame([$changed->id => 'changed'], $this->problems(), 'the known problem stays');
    }

    /** Review of #455: a protocol's other folder moves its files: the same damaged bytes at a new path */
    public function test_moving_a_damaged_file_does_not_hide_the_damage_a_new_file_does(): void
    {
        $a = $this->file('αρχικό');
        $hash = $a->sha256;
        Storage::put($a->savedPath, 'χαλασμένο');
        $this->run_();
        Storage::move($a->savedPath, 'arxeio/άλλος/1.pdf');
        $a->update(['savedPath' => 'arxeio/άλλος/1.pdf']);
        $this->assertSame($hash, $a->fresh()->sha256);
        $this->run_();
        $this->assertSame([$a->id => 'changed'], $this->problems());

        Storage::put('arxeio/άλλος/2.pdf', 'νέο ανέβασμα');
        $a->update(['savedPath' => 'arxeio/άλλος/2.pdf']);
        $this->assertSame(hash('sha256', 'νέο ανέβασμα'), $a->fresh()->sha256);
        $this->run_();
        $this->assertSame([], $this->problems());
    }

    /** Review of #454: --now while the scheduler's check runs would delete that run's row */
    public function test_two_checks_never_run_together(): void
    {
        config(['database.connections.other' => config('database.connections.'.config('database.default'))]);
        $other = DB::connection('other');
        $this->assertSame(1, (int) $other->scalar('SELECT GET_LOCK(?, 0)', [FileChecks::lockName()]));
        $running = FileCheckRun::create(['started_at' => now(), 'last_id' => 5]);

        $this->assertNull(app(FileChecks::class)->run(fn () => false));
        $this->artisan('attachments:check-files --now')->expectsOutputToContain('already running')->assertExitCode(1);
        $this->assertNotNull($running->fresh(), 'the other run keeps its row');

        $other->scalar('SELECT RELEASE_LOCK(?)', [FileChecks::lockName()]);
        DB::purge('other');
        $this->artisan('attachments:check-files --now')->assertExitCode(0);
        $this->assertNotNull(app(FileChecks::class)->run(fn () => false), 'released after a run');
    }

    public function test_a_save_that_is_not_about_the_file_does_not_hide_the_problem(): void
    {
        [$lost, $changed] = [$this->file('χάθηκε'), $this->file('αρχικό')];
        [$lostHash, $changedHash] = [$lost->sha256, $changed->sha256];
        Storage::delete($lost->savedPath);
        Storage::put($changed->savedPath, 'χαλασμένο');
        $this->run_();
        $lost->update(['name' => 'νέο όνομα.pdf']);
        $changed->update(['keep' => '5']);

        $this->assertSame([$lostHash, $changedHash], [$lost->fresh()->sha256, $changed->fresh()->sha256]);
        $this->run_();
        $this->assertSame([$lost->id => 'missing', $changed->id => 'changed'], $this->problems());
    }

    public function test_once_a_day_outside_the_working_hours_after_the_backups(): void
    {
        $this->setting('workEnd', '19:00');
        $this->file();
        $this->travelTo($at = CarbonImmutable::parse('2026-12-07 12:00:00'));   // a Monday
        $this->assertFalse(FileChecks::due($at));
        $this->artisan('attachments:check-files')->assertSuccessful();
        $this->assertSame(0, FileCheckRun::count());

        $this->travelTo(CarbonImmutable::parse('2026-12-07 19:05:00'));
        $this->setting('dailyBackup', '1');
        $this->setting('dailyBackupTime', '19:00');
        $this->setting('dailyBackupSince', '2026-12-02 08:00:00');
        $this->assertSame(ScheduledJobs::DAILY_BACKUP, ScheduledJobs::waitingBefore(ScheduledJobs::FILE_CHECK));
        $this->artisan('attachments:check-files')->assertSuccessful();
        $this->assertSame(0, FileCheckRun::count(), 'the backup first');

        $this->setting('dailyBackup', '0');
        FileCheckRun::create(['started_at' => now()->subHour(), 'last_id' => 0]);   // one the server's shutdown cut off
        $this->artisan('attachments:check-files')->assertSuccessful();
        $this->assertNotNull(FileCheckRun::sole()->finished_at);
        $this->artisan('attachments:check-files')->assertSuccessful();
        $this->assertSame(1, FileCheckRun::count(), 'once a day');
    }

    public function test_the_page_shows_them_for_all_years_to_those_who_may_see_the_protocol(): void
    {
        [$writer, $other] = [$this->writer(), $this->writer()];
        $own = $this->file('ένα', ['user_id' => $writer->id]);
        $foreign = $this->file('δύο', ['user_id' => $other->id]);
        Storage::delete([$own->savedPath, $foreign->savedPath]);
        $this->run_();

        Livewire::actingAs($this->admin())->test(IntegrityChecks::class)->assertSeeHtml('id="check-files" data-count="2"')
            ->assertSee('Λείπει το αρχείο «αρχείο 1.pdf»')->assertSee('αρχείο 2.pdf');
        Livewire::actingAs($writer)->test(IntegrityChecks::class)->call('setFilter', 'm')->assertSeeHtml('id="check-files" data-count="1"');
        $this->setting('limitProtocolAccessList', '1');
        Livewire::actingAs($writer)->test(IntegrityChecks::class)->assertSee('αρχείο 1.pdf')->assertDontSee('αρχείο 2.pdf');
    }

    public function test_the_administrators_banner_until_seen_and_again_for_a_new_one(): void
    {
        [$a, $b] = [$this->file(), $this->file()];
        $admin = $this->admin();
        Storage::delete($a->savedPath);
        $this->run_();
        $this->actingAs($this->writer())->get('/home/list')->assertDontSee('λείπει ή άλλαξε στον δίσκο');
        $this->post('/fileProblemsSeen/'.AttachmentProblem::sole()->id);
        $this->assertNull(AttachmentProblem::sole()->alert_seen_at, 'administrators only');

        $this->actingAs($admin)->get('/home/list')->assertSee('Το αρχείο ενός συνημμένου λείπει ή άλλαξε στον δίσκο');
        $this->post('/fileProblemsSeen/'.AttachmentProblem::sole()->id)->assertRedirect();
        $this->get('/home/list')->assertDontSee('λείπει ή άλλαξε στον δίσκο');

        Storage::delete($b->savedPath);
        $this->run_();
        $this->get('/home/list')->assertSee('Το αρχείο ενός συνημμένου λείπει ή άλλαξε στον δίσκο');
    }
}

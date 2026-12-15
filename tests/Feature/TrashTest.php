<?php

namespace Tests\Feature;

use App\Livewire\TrashPage;
use App\Models\Attachment;
use App\Models\Config;
use App\Models\Protocol;
use App\Services\Attachments\Trash;
use App\Services\Protocols\ProtocolWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/** R4b: the attachments' trash with retention. */
class TrashTest extends FeatureTestCase
{
    private function file(Protocol $p, string $name, string $content = '%PDF'): Attachment
    {
        Storage::put("arxeio/Φ.1/$name", $content);
        return Attachment::create(['protocol_id' => $p->id, 'name' => $name, 'savedPath' => "arxeio/Φ.1/$name", 'mimeType' => 'application/pdf']);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->setting('trashRetentionStart', now()->subYear()->toDateTimeString());   // installed long ago
    }

    private function trash(): Trash
    {
        return app(Trash::class);
    }

    public function test_trashing_moves_the_file_and_records_where_it_was(): void
    {
        $writer = $this->writer();
        $p = Protocol::factory()->number(1)->create(['user_id' => $writer->id, 'thema' => '']);   // open to writers
        $a = $this->file($p, 'α.pdf', 'Α');

        app(ProtocolWriter::class)->removeAttachment($writer, $a);

        $a = Attachment::withTrashed()->find($a->id);
        $this->assertTrue($a->trashed());
        $this->assertSame(['trash/Φ.1/α.pdf', 'arxeio/Φ.1/α.pdf', $writer->id], [$a->savedPath, $a->trashed_from, $a->deleted_by],
            'before R4b the row kept the arxeio/ path');
        Storage::assertMissing('arxeio/Φ.1/α.pdf');
        $this->assertSame('Α', Storage::get('trash/Φ.1/α.pdf'));
    }

    public function test_a_file_already_in_the_trash_with_the_same_name_is_kept(): void
    {
        $p = Protocol::factory()->number(1)->create();
        $first = $this->file($p, 'ίδιο.pdf', 'ΠΡΩΤΟ');
        $this->trash()->trash($first);
        $second = $this->file($p, 'ίδιο.pdf', 'ΔΕΥΤΕΡΟ');
        $this->trash()->trash($second);

        $this->assertSame('ΠΡΩΤΟ', Storage::get(Attachment::withTrashed()->find($first->id)->savedPath), 'before R4b it was deleted');
        $this->assertSame('ΔΕΥΤΕΡΟ', Storage::get(Attachment::withTrashed()->find($second->id)->savedPath));
        $this->assertSame('trash/Φ.1/ίδιο (2).pdf', Attachment::withTrashed()->find($second->id)->savedPath);
    }

    public function test_restore_puts_it_back_also_for_rows_trashed_before_r4b(): void
    {
        $p = Protocol::factory()->number(1)->create();
        $a = $this->file($p, 'β.pdf', 'Β');
        $this->trash()->trash($a);
        $this->assertTrue($this->trash()->restore(Attachment::withTrashed()->find($a->id)));
        $a = Attachment::find($a->id);
        $this->assertSame(['arxeio/Φ.1/β.pdf', null, null], [$a->savedPath, $a->trashed_from, $a->deleted_by]);
        $this->assertSame('Β', Storage::get('arxeio/Φ.1/β.pdf'));

        // the old shape: row still says arxeio/, the file is in trash/
        Storage::put('trash/Φ.1/γ.pdf', 'Γ');
        $old = Attachment::create(['protocol_id' => $p->id, 'name' => 'γ.pdf', 'savedPath' => 'arxeio/Φ.1/γ.pdf']);
        DB::table('attachments')->where('id', $old->id)->update(['deleted_at' => now()]);
        $this->assertTrue($this->trash()->restore(Attachment::withTrashed()->find($old->id)));
        $this->assertSame('Γ', Storage::get('arxeio/Φ.1/γ.pdf'));
        Storage::assertMissing('trash/Φ.1/γ.pdf');
    }

    public function test_deleted_protocol_keeps_its_files_in_the_trash_with_its_number_but_they_cant_be_restored(): void
    {
        $this->setting('protocolValidate', 0);
        $p = Protocol::factory()->number(12)->create(['thema' => 'Διαγραμμένο θέμα']);
        $a = $this->file($p, 'δ.pdf');

        app(ProtocolWriter::class)->delete($this->admin(), $p);

        $a = Attachment::withTrashed()->find($a->id);
        $this->assertSame("12/{$p->etos} · Διαγραμμένο θέμα", $a->protocol_label);
        Storage::assertExists($a->savedPath);
        $this->assertFalse($this->trash()->restore($a));
    }

    public function test_daily_clean_up_respects_the_retention_days(): void
    {
        $p = Protocol::factory()->number(1)->create();
        $old = $this->file($p, 'παλιό.pdf');
        $new = $this->file($p, 'νέο.pdf');
        $this->trash()->trash($old);
        $this->trash()->trash($new);
        DB::table('attachments')->where('id', $old->id)->update(['deleted_at' => now()->subDays(31)]);
        DB::table('attachments')->where('id', $new->id)->update(['deleted_at' => now()->subDays(29)]);
        $oldPath = Attachment::withTrashed()->find($old->id)->savedPath;

        $this->setting('trashRetentionDays', 0);   // until emptied by hand
        $this->assertSame(0, $this->trash()->purgeExpired());

        $this->setting('trashRetentionDays', '');   // default 30
        $this->artisan('attachments:purge-trash')->expectsOutputToContain('Deleted for good: 1')->assertSuccessful();
        $this->assertNull(Attachment::withTrashed()->find($old->id));
        Storage::assertMissing($oldPath);
        $this->assertNotNull(Attachment::withTrashed()->find($new->id));
    }

    /** Production never emptied its trash: what was there on the upgrade day gets its days from that day. */
    public function test_files_trashed_before_the_upgrade_count_from_the_upgrade_day(): void
    {
        $p = Protocol::factory()->number(1)->create();
        $years = $this->file($p, 'πολύ-παλιό.pdf');
        $this->trash()->trash($years);
        DB::table('attachments')->where('id', $years->id)->update(['deleted_at' => now()->subYears(3)]);
        $this->setting('trashRetentionStart', now()->subDays(10)->toDateTimeString());   // upgraded 10 days ago

        $this->assertSame(0, $this->trash()->purgeExpired(), 'not on the first days after the upgrade');
        $this->assertSame(now()->addDays(20)->toDateString(), $this->trash()->purgeDate(Attachment::withTrashed()->find($years->id))->toDateString());
        $this->assertSame(1, $this->trash()->purgeExpired(now()->addDays(21)));
    }

    public function test_the_first_request_of_the_day_runs_the_clean_up_once(): void
    {
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-07 18:00'));   // Z26: after the working hours (WorkingHoursTest)
        $p = Protocol::factory()->number(1)->create();
        $old = $this->file($p, 'παλιό.pdf');
        $this->trash()->trash($old);
        DB::table('attachments')->where('id', $old->id)->update(['deleted_at' => now()->subDays(40)]);
        $this->setting('trashLastPurge', now()->subDay()->toDateString());
        $user = $this->writer();

        $this->actingAs($user)->get('/about')->assertOk();

        $this->assertNull(Attachment::withTrashed()->find($old->id));
        $this->assertSame(now()->toDateString(), Config::getConfigValueOf('trashLastPurge'));

        $again = $this->file($p, 'ξανά.pdf');
        $this->trash()->trash($again);
        DB::table('attachments')->where('id', $again->id)->update(['deleted_at' => now()->subDays(40)]);
        $this->actingAs($user)->get('/about')->assertOk();
        $this->assertNotNull(Attachment::withTrashed()->find($again->id), 'only once a day');
    }

    public function test_a_step_of_the_clean_up_that_fails_gives_the_day_back_and_the_others_still_run(): void
    {
        // Z53 (Codex review R07): the day was claimed before the steps; one that failed left it claimed, so nothing was
        // tried again until the next day, and the steps after it did not run
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-07 18:00'));
        $p = Protocol::factory()->number(1)->create();
        $old = $this->file($p, 'παλιό.pdf');
        $this->trash()->trash($old);
        DB::table('attachments')->where('id', $old->id)->update(['deleted_at' => now()->subDays(40)]);
        $this->setting('trashLastPurge', '2026-12-06');
        // a protocol in the trash too, and its step fails as a whole (the database not answering, say)
        $gone = app(\App\Services\Protocols\ProtocolTrash::class)->trash($this->admin(), Protocol::factory()->number(2)->create());
        \App\Models\TrashedProtocol::whereKey($gone->id)->update(['deleted_at' => now()->subDays(40)]);
        $broken = true;
        \App\Models\TrashedProtocol::retrieved(function () use (&$broken) {
            if ($broken) {
                throw new \RuntimeException('Η βάση δεν απαντά (δοκιμή).');
            }
        });

        $this->assertFalse(\App\Http\Middleware\PurgeTrashDaily::runOnce());
        $this->assertNull(Attachment::withTrashed()->find($old->id), 'the attachments\' step still ran');
        $this->assertSame('2026-12-06', Config::getConfigValueOf('trashLastPurge'), 'the day given back');

        $broken = false;
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-07 19:00'));   // the next hour's `daily-cleanup`
        $this->assertTrue(\App\Http\Middleware\PurgeTrashDaily::runOnce(), 'tried again the same day');
        $this->assertSame('2026-12-07', Config::getConfigValueOf('trashLastPurge'));
        $this->assertNull(\App\Models\TrashedProtocol::find($gone->id), 'the protocol deleted for good this time');
        $this->assertFalse(\App\Http\Middleware\PurgeTrashDaily::runOnce(), 'then once a day as before');
    }

    public function test_trash_page_for_administrators(): void
    {
        $writer = $this->writer();
        $p = Protocol::factory()->number(5)->create(['thema' => 'Θέμα πέντε']);
        $a = $this->file($p, 'ε.pdf');
        $this->trash()->trash($a, $writer);
        $gone = $this->file($p, 'ζ.pdf');
        $this->trash()->trash($gone, null, '99/2025 · Παλιό σβησμένο');
        DB::table('attachments')->where('id', $gone->id)->update(['protocol_id' => 999999]);

        // R4h: writers open the trash; R4s: its files only those they deleted (test below), never another's
        $other = $this->writer();
        $this->actingAs($other)->get('/trash')->assertOk()->assertDontSee('ε.pdf')->assertSee('id="trash-tab-files"', false);
        $this->actingAs($other)->get('/trash?tab=files')->assertOk()->assertDontSee('ε.pdf')->assertDontSee('ζ.pdf');
        $this->actingAs($this->reader())->get('/trash')->assertForbidden();
        $this->actingAs($this->reader())->get("/trash/{$a->id}/download")->assertForbidden();
        Livewire::actingAs($other)->test(TrashPage::class)->call('restore', $a->id)->assertForbidden();
        $this->actingAs($other)->get("/trash/{$a->id}/download")->assertForbidden();

        $admin = $this->admin();
        $this->actingAs($admin)->get('/trash')->assertOk()
            ->assertSee('ε.pdf')->assertSee('5/' . $p->etos)->assertSee('Θέμα πέντε')->assertSee($writer->name)
            ->assertSee('99/2025 · Παλιό σβησμένο')->assertSee('το πρωτόκολλο διαγράφηκε')
            ->assertSee('μένει στον κάδο 30 ημέρες')->assertSee(now()->addDays(30)->format('d/m/Y'));
        $this->assertSame('%PDF', $this->actingAs($admin)->get("/trash/{$a->id}/download")->assertOk()->streamedContent());

        Livewire::actingAs($admin)->test(TrashPage::class)
            ->call('restore', $a->id)
            ->assertDispatched('toast', type: 'success', url: url('/home/' . $p->id), label: "Άνοιγμα πρωτοκόλλου 5/{$p->etos}")   // R1e
            ->call('restore', $gone->id)->assertDispatched('toast', type: 'error')
            ->call('purge', $gone->id);
        $this->assertFalse(Attachment::find($a->id)->trashed());
        $this->assertNull(Attachment::withTrashed()->find($gone->id));

        $this->trash()->trash(Attachment::find($a->id));
        Livewire::actingAs($admin)->test(TrashPage::class)->call('purgeAll')->assertSee('Ο κάδος είναι άδειος.');
        $this->assertSame(0, Attachment::onlyTrashed()->count());
    }

    /**
     * R4s: a writer who deletes an attachment is told «μεταφέρθηκε στον κάδο» and finds it there: the trash's
     * «Συνημμένα» shows writers and assigners the files they deleted; they download and restore them (while they may
     * still edit the protocol), never purge. Before R4s that tab was for administrators only.
     */
    public function test_writers_see_and_restore_the_files_they_deleted(): void
    {
        $writer = $this->writer();
        $p = Protocol::factory()->number(7)->create(['user_id' => $writer->id, 'thema' => '']);   // open to writers
        $mine = $this->file($p, 'δικό-μου.pdf');
        $notMine = $this->file($p, 'άλλου.pdf');
        $this->trash()->trash($notMine, $this->admin());

        Livewire::actingAs($writer)->test(\App\Livewire\ProtocolForm::class, ['protocol' => $p])
            ->call('removeAttachment', $mine->id)
            ->assertDispatched('toast', type: 'success', url: url('/trash?tab=files'), label: 'Άνοιγμα κάδου');
        $this->assertTrue(Attachment::withTrashed()->find($mine->id)->trashed());

        $this->actingAs($writer)->get('/trash?tab=files')->assertOk()
            ->assertSee('δικό-μου.pdf')->assertDontSee('άλλου.pdf')->assertSee('Εμφανίζονται μόνο όσα διαγράψατε εσείς.')
            ->assertSee('data-action="restore-file"', false)
            ->assertDontSee('data-action="purge-file"', false)->assertDontSee('Άδειασμα κάδου');
        $this->assertSame('%PDF', $this->actingAs($writer)->get("/trash/{$mine->id}/download")->assertOk()->streamedContent());
        $this->actingAs($writer)->get("/trash/{$notMine->id}/download")->assertForbidden();
        Livewire::actingAs($writer)->test(TrashPage::class)->call('purge', $mine->id)->assertForbidden();
        Livewire::actingAs($writer)->test(TrashPage::class)->call('purgeAll')->assertForbidden();
        Livewire::actingAs($writer)->test(TrashPage::class)->call('restore', $notMine->id)->assertForbidden();
        $this->assertSame(2, Attachment::onlyTrashed()->count());

        Livewire::actingAs($writer)->test(TrashPage::class, ['tab' => 'files'])
            ->call('restore', $mine->id)->assertDispatched('toast', type: 'success', url: url('/home/' . $p->id));
        $this->assertFalse(Attachment::find($mine->id)->trashed());

        // no longer allowed to edit the protocol: still seen, no longer restored
        app(ProtocolWriter::class)->removeAttachment($writer, Attachment::find($mine->id));
        $p->forceFill(['thema' => 'Κλειστό θέμα'])->saveQuietly();
        $this->setting('allowWriterUpdateProtocol', 0);
        $this->actingAs($writer)->get('/trash?tab=files')->assertOk()
            ->assertSee('δικό-μου.pdf')->assertDontSee('data-action="restore-file"', false);
        Livewire::actingAs($writer)->test(TrashPage::class)->call('restore', $mine->id)->assertForbidden();
        $this->assertTrue(Attachment::withTrashed()->find($mine->id)->trashed());

        // an assigner likewise sees only their own; administrators see all
        $this->actingAs($this->assigner())->get('/trash?tab=files')->assertOk()->assertDontSee('δικό-μου.pdf');
        $this->actingAs($this->admin())->get('/trash?tab=files')->assertOk()->assertSee('δικό-μου.pdf')->assertSee('άλλου.pdf');
    }

    /** R4t (owner, 2026-12-04): the trash opens on the tab that has something when the usual one is empty */
    public function test_the_trash_opens_on_the_tab_that_has_something(): void
    {
        $writer = $this->writer();
        $admin = $this->admin();
        Livewire::actingAs($writer)->test(TrashPage::class)->assertSet('tab', 'protocols');   // both empty
        Livewire::actingAs($admin)->test(TrashPage::class)->assertSet('tab', 'files');

        $p = Protocol::factory()->number(9)->create(['user_id' => $writer->id, 'thema' => '']);
        $this->trash()->trash($this->file($p, 'θ.pdf'), $writer);
        Livewire::actingAs($writer)->test(TrashPage::class)->assertSet('tab', 'files')->assertSee('θ.pdf');
        Livewire::actingAs($writer)->withQueryParams(['tab' => 'protocols'])->test(TrashPage::class)->assertSet('tab', 'protocols');   // asked for
        Livewire::actingAs($this->writer())->test(TrashPage::class)->assertSet('tab', 'protocols');   // not theirs: still empty

        // protocols too: the usual tab again
        $mine = Protocol::factory()->number(10)->create(['user_id' => $writer->id, 'thema' => 'Δέκα']);
        app(ProtocolWriter::class)->delete($admin, $mine);
        Livewire::actingAs($writer)->test(TrashPage::class)->assertSet('tab', 'protocols');

        // an administrator with only protocols in the trash: «Πρωτόκολλα»
        Attachment::onlyTrashed()->forceDelete();
        Livewire::actingAs($admin)->test(TrashPage::class)->assertSet('tab', 'protocols');
    }

    public function test_retention_setting_is_validated(): void
    {
        $page = Livewire::actingAs($this->admin())->test(\App\Livewire\SettingsPage::class)->call('show', 'trash');   // R6f: its section
        $page->set('values.trashRetentionDays', '-1')->call('save')->assertHasErrors('values.trashRetentionDays');
        $page->set('values.trashRetentionDays', '7')->call('save')->assertHasNoErrors();
        $this->assertSame(7, app(Trash::class)->retentionDays());
    }

    /** R6c: "Εκκαθάριση" moves expired files to the trash (was GET /delExpired); emptying it is the trash page's */
    public function test_clean_up_page_uses_the_trash(): void
    {
        $p = Protocol::factory()->number(1)->create();
        $expired = $this->file($p, 'ληγμένο.pdf');
        DB::table('attachments')->where('id', $expired->id)->update(['expires' => '2000-01-01']);
        $admin = $this->admin();

        Livewire::actingAs($admin)->test(\App\Livewire\ArchivePage::class)->call('trashExpired')->assertDispatched('toast');
        $row = Attachment::withTrashed()->find($expired->id);
        $this->assertSame(['trash/Φ.1/ληγμένο.pdf', 'arxeio/Φ.1/ληγμένο.pdf', $admin->id], [$row->savedPath, $row->trashed_from, $row->deleted_by]);

        Storage::put('trash/άσχετο.txt', 'not an attachment');
        Livewire::actingAs($admin)->test(TrashPage::class)->call('purgeAll');
        $this->assertNull(Attachment::withTrashed()->find($expired->id));
        Storage::assertMissing('trash/Φ.1/ληγμένο.pdf');
        Storage::assertExists('trash/άσχετο.txt');
    }

    /** Review of R4b: purging an old-shape row never deletes a live attachment's file at the same arxeio/ path. */
    public function test_purging_an_old_row_never_deletes_a_live_file(): void
    {
        $p = Protocol::factory()->number(1)->create();
        $live = $this->file($p, 'κοινό.pdf', 'ΖΩΝΤΑΝΟ');                    // live, at arxeio/Φ.1/κοινό.pdf
        $old = Attachment::create(['protocol_id' => $p->id, 'name' => 'κοινό.pdf', 'savedPath' => 'arxeio/Φ.1/κοινό.pdf']);
        DB::table('attachments')->where('id', $old->id)->update(['deleted_at' => now()]);   // trashed before R4b, its trash file gone

        $this->trash()->purge(Attachment::withTrashed()->find($old->id));

        $this->assertSame('ΖΩΝΤΑΝΟ', Storage::get($live->savedPath));
        $this->assertNull(Attachment::withTrashed()->find($old->id));
    }

    /**
     * Z33 (C33): old rows can share one arxeio/ path (5/2025 and 5/2026 of one date and folder, before Z17b). Trashing
     * one of them copies the file to the trash: the other row keeps its file, and the purge deletes only the copy.
     */
    public function test_trashing_a_file_another_live_row_shares_leaves_that_rows_file(): void
    {
        [$p1, $p2] = [Protocol::factory()->number(5)->create(), Protocol::factory()->number(6)->create()];
        $a = $this->file($p1, 'κοινό.pdf', 'ΚΟΙΝΟ');
        $b = Attachment::create(['protocol_id' => $p2->id, 'name' => 'κοινό.pdf', 'savedPath' => 'arxeio/Φ.1/κοινό.pdf', 'mimeType' => 'application/pdf']);

        $this->trash()->trash($a);

        $a = Attachment::withTrashed()->find($a->id);
        $this->assertSame(['trash/Φ.1/κοινό.pdf', 'arxeio/Φ.1/κοινό.pdf'], [$a->savedPath, $a->trashed_from]);
        $this->assertSame('ΚΟΙΝΟ', Storage::get('arxeio/Φ.1/κοινό.pdf'), 'before Z33 the file was moved away from the live row');
        $this->assertSame('ΚΟΙΝΟ', Storage::get('trash/Φ.1/κοινό.pdf'));

        // restored, it gets its own file next to the shared one
        $this->assertTrue($this->trash()->restore($a));
        $this->assertSame('arxeio/Φ.1/κοινό (2).pdf', Attachment::find($a->id)->savedPath);
        $this->assertSame('ΚΟΙΝΟ', Storage::get('arxeio/Φ.1/κοινό.pdf'));

        // trashed again and purged: only its own file goes
        $this->trash()->trash(Attachment::find($a->id));
        $this->trash()->purge(Attachment::withTrashed()->find($a->id));
        $this->assertSame('ΚΟΙΝΟ', Storage::get($b->fresh()->savedPath));
    }

    /**
     * Z33 (C33): a shared file moved to the trash before Z33 is the live row's only copy. The purge gives it back to the
     * path that row points to instead of deleting it (before Z33 the purge's guard looked only at the trash/ path).
     */
    public function test_purging_a_shared_file_moved_before_z33_gives_it_back_to_the_live_row(): void
    {
        [$p1, $p2] = [Protocol::factory()->number(5)->create(), Protocol::factory()->number(6)->create()];
        Storage::put('trash/Φ.1/κοινό.pdf', 'ΚΟΙΝΟ');
        $a = Attachment::create(['protocol_id' => $p1->id, 'name' => 'κοινό.pdf', 'savedPath' => 'trash/Φ.1/κοινό.pdf']);
        DB::table('attachments')->where('id', $a->id)->update(['deleted_at' => now()->subDays(40), 'trashed_from' => 'arxeio/Φ.1/κοινό.pdf']);
        $b = Attachment::create(['protocol_id' => $p2->id, 'name' => 'κοινό.pdf', 'savedPath' => 'arxeio/Φ.1/κοινό.pdf']);

        $this->assertSame(1, $this->trash()->purgeExpired());

        $this->assertNull(Attachment::withTrashed()->find($a->id));
        $this->assertSame('ΚΟΙΝΟ', Storage::get($b->fresh()->savedPath), 'before Z33 the only copy was deleted');
        Storage::assertMissing('trash/Φ.1/κοινό.pdf');
    }

    /**
     * Z33 (R8): such a shared file that can not go back (its folder can not be made again) stays in the trash with its
     * row, and the clean-up goes on with the other rows. Before: the throw stopped the daily clean-up at that row every
     * day (and the audit log's retention after it); a move that answered false deleted the row and left the file in
     * trash/ with no row.
     */
    public function test_a_shared_file_that_can_not_go_back_stays_in_the_trash_and_the_clean_up_goes_on(): void
    {
        [$p1, $p2, $p3] = [Protocol::factory()->number(5)->create(), Protocol::factory()->number(6)->create(), Protocol::factory()->number(7)->create()];
        Storage::put('trash/Φ.7/κοινό.pdf', 'ΚΟΙΝΟ');
        $a = Attachment::create(['protocol_id' => $p1->id, 'name' => 'κοινό.pdf', 'savedPath' => 'trash/Φ.7/κοινό.pdf']);
        DB::table('attachments')->where('id', $a->id)->update(['deleted_at' => now()->subDays(40), 'trashed_from' => 'arxeio/Φ.7/κοινό.pdf']);
        $b = Attachment::create(['protocol_id' => $p2->id, 'name' => 'κοινό.pdf', 'savedPath' => 'arxeio/Φ.7/κοινό.pdf']);
        Storage::put('arxeio/Φ.7', 'a file where the folder should be');   // the folder can't be made again
        $c = $this->file($p3, 'άλλο.pdf');
        $this->trash()->trash($c);
        DB::table('attachments')->where('id', $c->id)->update(['deleted_at' => now()->subDays(40)]);

        $this->assertSame(1, $this->trash()->purgeExpired());

        $this->assertNull(Attachment::withTrashed()->find($c->id), 'before Z33 the clean-up stopped at the first row');
        $this->assertTrue(Attachment::withTrashed()->find($a->id)->trashed(), 'its file is still the other row\'s only copy');
        $this->assertSame('ΚΟΙΝΟ', Storage::get('trash/Φ.7/κοινό.pdf'));

        // by hand: the administrator is told it stayed
        $admin = $this->admin();
        Livewire::actingAs($admin)->test(TrashPage::class)->call('purge', $a->id)
            ->assertDispatched('toast', type: 'warning',
                message: 'Το «κοινό.pdf» έμεινε στον κάδο: ανήκει και σε άλλο πρωτόκολλο και δεν μπόρεσε να επιστρέψει στον φάκελό του.');
        Livewire::actingAs($admin)->test(TrashPage::class)->call('purgeAll')
            ->assertDispatched('toast', type: 'warning',
                message: 'Ο κάδος άδειασε (0 αρχεία). Έμεινε 1 αρχείο: ανήκει και σε άλλο πρωτόκολλο και δεν μπόρεσε να επιστρέψει στον φάκελό του.');
        $this->assertTrue(Attachment::withTrashed()->find($a->id)->trashed());

        // once the folder can be made, the next clean-up gives the file back
        Storage::delete('arxeio/Φ.7');
        $this->assertSame(1, $this->trash()->purgeExpired());
        $this->assertNull(Attachment::withTrashed()->find($a->id));
        $this->assertSame('ΚΟΙΝΟ', Storage::get($b->fresh()->savedPath));
    }

    /**
     * Z33 (C10): a trashed or purged file leaves no stamped copy behind (the soft-delete event that forgot it never
     * fires: the trash saves quietly), and the daily clean-up removes the copies such files left before Z33.
     */
    public function test_trash_and_purge_remove_the_stamped_copies(): void
    {
        $p = Protocol::factory()->number(1)->create();
        [$a, $live] = [$this->file($p, 'α.pdf'), $this->file($p, 'β.pdf')];
        Storage::put("stamped/{$a->id}-0123456789abcdef.pdf", 'ΣΦΡΑΓΙΣΜΕΝΟ');
        Storage::put("stamped/{$live->id}-0123456789abcdef.pdf", 'ΣΦΡΑΓΙΣΜΕΝΟ');

        $this->trash()->trash($a);
        Storage::assertMissing("stamped/{$a->id}-0123456789abcdef.pdf");   // before Z33 kept

        Storage::put("stamped/{$a->id}-fedcba9876543210.pdf", 'ΣΦΡΑΓΙΣΜΕΝΟ');   // made before Z33, the row still in the trash
        $this->trash()->purge(Attachment::withTrashed()->find($a->id));
        Storage::assertMissing("stamped/{$a->id}-fedcba9876543210.pdf");

        // left by files trashed or purged before Z33: the daily clean-up removes them, never a live file's copy
        Storage::put('stamped/999999-0123456789abcdef.pdf', 'ΣΦΡΑΓΙΣΜΕΝΟ');
        $gone = $this->file($p, 'γ.pdf');
        DB::table('attachments')->where('id', $gone->id)->update(['deleted_at' => now()]);
        Storage::put("stamped/{$gone->id}-0123456789abcdef.pdf", 'ΣΦΡΑΓΙΣΜΕΝΟ');
        $this->trash()->purgeExpired();
        Storage::assertMissing('stamped/999999-0123456789abcdef.pdf');
        Storage::assertMissing("stamped/{$gone->id}-0123456789abcdef.pdf");
        Storage::assertExists("stamped/{$live->id}-0123456789abcdef.pdf");
    }

    /** Review of R4b: a name at the length limit still gets a free name that fits. */
    public function test_same_long_name_twice_still_fits(): void
    {
        $p = Protocol::factory()->number(1)->create();
        $name = '1-20261116_' . str_repeat('α', 120) . '.pdf';   // 255 bytes, as FileNames::fit can make it
        $this->assertSame(255, strlen($name));
        foreach (['ΠΡΩΤΟ', 'ΔΕΥΤΕΡΟ'] as $content) {
            $this->trash()->trash($this->file($p, $name, $content));
        }
        $paths = Attachment::onlyTrashed()->orderBy('id')->pluck('savedPath')->all();
        $this->assertSame("trash/Φ.1/$name", $paths[0]);
        $this->assertStringEndsWith(' (2).pdf', $paths[1]);
        $this->assertLessThanOrEqual(255, strlen(basename($paths[1])));
        $this->assertSame('ΔΕΥΤΕΡΟ', Storage::get($paths[1]));
    }
}

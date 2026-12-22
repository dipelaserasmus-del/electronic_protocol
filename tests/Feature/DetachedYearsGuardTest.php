<?php

namespace Tests\Feature;

use App\Livewire\ProtocolForm;
use App\Livewire\SettingsPage;
use App\Models\Attachment;
use App\Models\DetachedYear;
use App\Models\Protocol;
use App\Models\ProtocolAssignment;
use App\Models\TrashedProtocol;
use App\Services\Archive\DetachedYears;
use App\Services\Archive\YearDetached;
use App\Services\Archive\YearPackages;
use App\Services\Attachments\Expired;
use App\Services\Attachments\Trash;
use App\Services\Audit\AuditLog;
use App\Services\Folders\FolderMerge;
use App\Services\Protocols\ProtocolTrash;
use App\Services\Protocols\ProtocolWriter;
use App\Services\Protocols\RelatedNumbers;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\DetachedYearsFixture;

/**
 * AR01c: nothing is registered into, moved into or out of, or changed in a year locked or detached to ΑΡΙΑΔΝΗ, by
 * any role, through any writer, with «Έλεγχοι καταχώρισης» on or off; the daily clean-ups leave it as it is.
 */
class DetachedYearsGuardTest extends FeatureTestCase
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

    private function refused(callable $write): void
    {
        try {
            $write();
        } catch (YearDetached|ValidationException $e) {
            $this->assertStringContainsString('2019', $e instanceof ValidationException ? implode(' ', \Illuminate\Support\Arr::flatten($e->errors())) : $e->getMessage());

            return;
        }
        $this->fail('the write was not refused');
    }

    public function test_nothing_registered_into_a_frozen_year(): void
    {
        $this->detach(2019);
        $before = Protocol::allYears()->count();
        foreach (['admin', 'manager', 'assigner', 'writer'] as $role) {
            $user = $this->{$role}();
            foreach ([0, 1] as $validate) {
                $this->setting('protocolValidate', $validate);
                // the year as chosen (administrators), or the year in use left on a locked year (everyone else)
                DB::table('configs')->where('key', 'yearInUse')->update(['value' => '2019']);
                $errors = $this->saveErrors(fn () => $this->saveProtocol($user, ['etos' => '2019', 'protocolnum' => '9', 'thema' => 'Νέο στο 2019']));
                $this->assertSame(DetachedYears::message(2019), $errors['etos'], "$role, protocolValidate $validate");
                // copy as new: the same save
                $errors = $this->saveErrors(fn () => $this->saveProtocol($user, ['etos' => '2019', 'thema' => 'Αντίγραφο του 1/2019']));
                $this->assertArrayHasKey('etos', $errors);
            }
        }
        $this->assertSaveForbidden(fn () => $this->saveProtocol($this->reader(), ['etos' => '2019']));
        $this->assertSame($before, Protocol::allYears()->count());
        // the year in use: the next number as before
        $this->setting('yearInUse', 2026);
        $this->setting('protocolValidate', 1);
        $saved = $this->saveProtocol($this->y['admin'], ['etos' => '2026', 'thema' => 'Του 2026']);
        $this->assertSame([2026, 1], [(int) $saved->protocol->etos, (int) $saved->protocol->protocolnum]);
    }

    public function test_no_protocol_moves_into_or_out_of_a_frozen_year(): void
    {
        $this->setting('protocolValidate', 0);
        $p19 = $this->y['p19'][0];
        // a form opened before the lock
        $form = Livewire::actingAs($this->y['admin'])->test(ProtocolForm::class, ['protocol' => $p19]);
        $this->detach(2019, DetachedYear::LOCK_REQUESTED);
        $form->set('form.thema', 'Αλλαγή μετά το κλείδωμα')->call('save')->assertHasErrors('etos');
        $this->assertSame('Παλαιό θέμα 1', $p19->fresh()->thema);

        $into = $this->saveErrors(fn () => $this->saveProtocol($this->y['admin'], ['etos' => '2019', 'protocolnum' => '50', 'thema' => 'Μετακίνηση'], $this->y['p25'][0]));
        $out = $this->saveErrors(fn () => $this->saveProtocol($this->y['admin'], ['etos' => '2025', 'protocolnum' => '50', 'thema' => 'Έξοδος'], $p19));
        $this->assertSame([DetachedYears::message(2019), DetachedYears::message(2019)], [$into['etos'], $out['etos']]);
        $this->assertSame([2025, 2019], [(int) $this->y['p25'][0]->fresh()->etos, (int) $p19->fresh()->etos]);
    }

    public function test_every_writer_method_refuses_a_frozen_protocol(): void
    {
        $this->detach(2019, DetachedYear::LOCK_REQUESTED);
        $admin = $this->y['admin'];
        $p = $this->y['p19'][0]->fresh();
        $a = Attachment::where('protocol_id', $p->id)->first();
        $writer = app(ProtocolWriter::class);
        $digest = DetachedYears::digest(2019);
        $this->refused(fn () => $writer->markDone($admin, $p, '01/03/2019'));
        $this->refused(fn () => $writer->assign($admin, $p, ['d'.$admin->id], null));
        $this->refused(fn () => $writer->delete($admin, $p));
        $this->refused(fn () => $writer->removeAttachment($admin, $a));
        $this->refused(fn () => $writer->renameAttachment($admin, $a, 'νέο'));
        $this->refused(fn () => $writer->emailReceipt($admin, $p, 'someone@example.org'));
        $this->refused(fn () => $this->saveProtocol($admin, ['etos' => '2019', 'protocolnum' => '1', 'att1' => UploadedFile::fake()->create('νέο.pdf', 10, 'application/pdf')], $p));
        $this->assertSame($digest, DetachedYears::digest(2019), 'nothing of 2019 changed');
    }

    public function test_raw_writers_refuse(): void
    {
        $this->detach(2019, DetachedYear::LOCK_REQUESTED);
        $admin = $this->y['admin'];
        $trash = app(ProtocolTrash::class);
        $files = app(Trash::class);
        $t = TrashedProtocol::where('etos', 2019)->sole();
        $snapshot = $t->toArray();
        $digest = DetachedYears::digest(2019);
        $this->refused(fn () => $trash->trash($admin, $this->y['p19'][1]->fresh()));
        $this->refused(fn () => $trash->restore($admin, $t));
        // also when its number is taken (the «new number in the year in use» fallback)
        DB::table('protocols')->where('id', $this->y['p19'][1]->id)->update(['protocolnum' => 3]);
        DetachedYears::forget();
        $this->refused(fn () => $trash->restore($admin, $t->fresh()));
        DB::table('protocols')->where('id', $this->y['p19'][1]->id)->update(['protocolnum' => 2]);
        $this->refused(fn () => $trash->purge($t));
        $this->assertSame($snapshot, $t->fresh()->toArray(), 'the trash record is unchanged');

        $trashed = Attachment::onlyTrashed()->where('protocol_id', $this->y['p19'][1]->id)->sole();
        $live = Attachment::where('protocol_id', $this->y['p19'][0]->id)->sole();
        $this->refused(fn () => $files->trash($live, $admin));
        $this->refused(fn () => $files->restore($trashed));
        $this->refused(fn () => $files->purge($trashed));
        // Z25: a refusal, not a fault: the 409 is not reported (it was logged as an ERROR with a stack trace)
        \Illuminate\Support\Facades\Exceptions::fake();
        $this->actingAs($admin)->postJson('/attachments/'.$live->id.'/stamp-place', ['place' => 'top-left'])->assertStatus(409)
            ->assertJson(['message' => DetachedYears::message(2019)]);
        \Illuminate\Support\Facades\Exceptions::assertNothingReported();
        $this->assertNull($live->fresh()->stamp_place);

        // related numbers: never written into a frozen protocol
        $this->setting('saveCycleSxetiko', 1);
        $this->saveProtocol($admin, ['etos' => '2025', 'protocolnum' => '3', 'thema' => 'Νέο θέμα 3', 'sxetiko' => '1/2019'], $this->y['p25'][2]);
        app(RelatedNumbers::class)->applyToExisting();
        $this->assertNull($this->y['p19'][0]->fresh()->sxetiko);

        // R6zb: a user taken out of a folder's protocols: the locked year's are neither counted nor changed
        $folder = \App\Models\Keepvalue::where('fakelos', 'Φ.1')->first() ?? \App\Models\Keepvalue::create(['fakelos' => 'Φ.1']);
        $catalog = app(\App\Services\Folders\FolderCatalog::class);
        $key = 'd'.\App\Models\ProtocolAssignment::where('protocol_id', $this->y['p25'][0]->id)->sole()->user_id;
        $this->assertSame(1, $catalog->removalPlan($folder, [$key], false, true)['protocols']);
        $this->assertSame(1, $catalog->removeFromExisting($folder, [$key], false, true));

        $merge = app(FolderMerge::class)->plan('Φ.1', 'Φ.2');
        $this->assertStringContainsString('Ο φάκελος έχει πρωτόκολλα του κλειδωμένου έτους 2019', (string) $merge['error']);
        $this->useArchive();
        $this->assertStringContainsString('κλειδωμένο ή αποσπασμένο', (string) app(YearPackages::class)->request(2019, $admin->id));
        $this->dropArchive();
        Livewire::actingAs($admin)->test(SettingsPage::class)->call('show', 'numbering')->set('values.yearInUse', '2019')->call('save')
            ->assertHasErrors('values.yearInUse');
        $this->assertSame('2026', (string) \App\Models\Config::getConfigValueOf('yearInUse'));
        $this->assertSame($digest, DetachedYears::digest(2019), 'nothing of 2019 changed');
    }

    public function test_model_safety_net_throws(): void
    {
        $this->detach(2019);
        $p = Protocol::allYears()->find($this->y['p19'][0]->id);
        $this->refused(fn () => $p->update(['thema' => 'Αλλαγή']));
        $this->refused(fn () => Protocol::withoutGlobalScopes()->find($p->id)->delete());
        $this->refused(fn () => Attachment::where('protocol_id', $p->id)->first()->update(['name' => 'άλλο.pdf']));
        $this->refused(fn () => Attachment::withTrashed()->where('protocol_id', $this->y['deleted19'])->first()->forceDelete());
        $this->refused(fn () => ProtocolAssignment::where('protocol_id', $p->id)->first()->delete());
        $this->refused(fn () => ProtocolAssignment::create(['protocol_id' => $p->id, 'user_id' => $this->y['admin']->id, 'type' => 'e']));
        $this->refused(fn () => TrashedProtocol::where('etos', 2019)->first()->update(['thema' => 'Αλλαγή']));
        $this->refused(fn () => Protocol::allYears()->find($this->y['p25'][0]->id)->update(['etos' => 2019]));
        $this->assertSame('Παλαιό θέμα 1', DB::table('protocols')->where('id', $p->id)->value('thema'));
        // an open year saves as before
        $this->y['p25'][0]->fresh()->update(['thema' => 'Αλλαγή του 2025']);
        $this->assertSame('Αλλαγή του 2025', $this->y['p25'][0]->fresh()->thema);
    }

    public function test_daily_cleanups_leave_a_frozen_year_and_its_digest_unchanged(): void
    {
        DB::table('attachments')->whereIn('protocol_id', [$this->y['p19'][0]->id, $this->y['p25'][0]->id])->update(['expires' => '2020-01-01', 'size' => null]);
        $this->detach(2019);
        $digest = DetachedYears::digest(2019);
        $this->travelTo(CarbonImmutable::parse('2027-12-07 10:00'));
        $this->setting('trashRetentionDays', 1);
        config(['app.audit_keep_days' => 1]);

        app(Expired::class)->trashAll($this->y['admin']);
        app(ProtocolTrash::class)->purgeExpired();
        app(Trash::class)->purgeExpired();
        AuditLog::purgeExpired();
        $this->artisan('attachments:fill-metadata', ['--all' => true])->assertSuccessful();

        $this->assertSame($digest, DetachedYears::digest(2019), 'nothing of 2019 changed');
        $this->assertFalse(Attachment::withTrashed()->where('protocol_id', $this->y['p25'][2]->id)->exists(), 'the open year\'s trash was emptied');
        $this->assertTrue(Attachment::onlyTrashed()->where('protocol_id', $this->y['p25'][0]->id)->exists(), 'its expired file moved to the trash');
    }

    /** review of AR01c: «Άδειασμα κάδου» empties the rest and leaves a locked year's files, saying so */
    public function test_emptying_the_trash_leaves_a_locked_years_files(): void
    {
        $this->detach(2019);
        $locked = Attachment::onlyTrashed()->whereIn('protocol_id', [$this->y['p19'][1]->id, $this->y['deleted19']])->pluck('id')->all();
        $this->assertCount(2, $locked);
        Livewire::actingAs($this->y['admin'])->test(\App\Livewire\TrashPage::class)->call('show', 'files')->call('purgeAll')
            ->assertDispatched('toast', fn ($name, $params) => str_contains($params['message'], 'Ο κάδος άδειασε (1 αρχεία).')
                && str_contains($params['message'], 'Έμειναν 2 αρχεία κλειδωμένου έτους'));
        $this->assertFalse(Attachment::withTrashed()->where('protocol_id', $this->y['p25'][2]->id)->exists(), 'the open year\'s file purged');
        $this->assertSame($locked, Attachment::onlyTrashed()->whereIn('id', $locked)->pluck('id')->all(), 'the locked year\'s stay');
    }

    /** review of AR01c: the trash's actions on a year still listed while its lock is checked: a message, no buttons */
    public function test_trash_actions_on_a_frozen_but_listed_year_say_why(): void
    {
        $this->detach(2019, DetachedYear::LOCK_REQUESTED);
        $t = TrashedProtocol::where('etos', 2019)->sole();
        $file = Attachment::onlyTrashed()->where('protocol_id', $this->y['p19'][1]->id)->sole();
        $page = Livewire::actingAs($this->y['admin'])->test(\App\Livewire\TrashPage::class)->call('show', 'protocols')
            ->assertSee('Κλειδωμένο έτος (ΑΡΙΑΔΝΗ)')->assertDontSeeHtml('wire:click="restoreProtocol('.$t->id.')"');
        $page->call('restoreProtocol', $t->id)->assertDispatched('toast', fn ($n, $p) => $p['message'] === DetachedYears::message(2019) && $p['type'] === 'error');
        $page->call('purgeProtocol', $t->id)->assertDispatched('toast', fn ($n, $p) => $p['message'] === DetachedYears::message(2019));
        $files = Livewire::actingAs($this->y['admin'])->test(\App\Livewire\TrashPage::class)->call('show', 'files')
            ->assertDontSeeHtml('wire:click="purge('.$file->id.')"');
        $files->call('purge', $file->id)->assertDispatched('toast', fn ($n, $p) => $p['message'] === DetachedYears::message(2019));
        $this->assertNotNull(TrashedProtocol::find($t->id));
        $this->assertNotNull(Attachment::onlyTrashed()->find($file->id));
    }

    /** review of AR01c: «Αρχεία» counts the trash as the trash page shows it */
    public function test_the_files_page_counts_the_trash_as_shown(): void
    {
        $this->detach(2019);
        Livewire::actingAs($this->y['admin'])->test(\App\Livewire\ArchivePage::class)
            ->assertViewHas('trashCount', \App\Services\Attachments\Trash::visibleTo($this->y['admin'])->count())
            ->assertViewHas('trashCount', 1);
    }

    /** review of AR01c: with no year frozen, the safety net looks nothing up */
    public function test_the_safety_net_is_a_no_op_when_nothing_is_frozen(): void
    {
        $a = Attachment::where('protocol_id', $this->y['p25'][0]->id)->sole();
        DetachedYears::frozen();   // the memo, as in any request
        DB::flushQueryLog();
        DB::enableQueryLog();
        $a->update(['name' => 'άλλο όνομα.pdf']);
        ProtocolAssignment::where('protocol_id', $this->y['p25'][0]->id)->first()->update(['type' => 'e']);
        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();
        $this->assertEmpty($queries->filter(fn ($q) => str_contains($q, 'trashed_protocols') || str_contains($q, 'select `etos`')), $queries->implode("\n"));
    }
}

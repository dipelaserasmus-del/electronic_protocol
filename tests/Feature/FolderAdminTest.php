<?php

namespace Tests\Feature;

use App\Livewire\FolderAdmin;
use App\Models\FolderAssignment;
use App\Models\Keepvalue;
use App\Models\Protocol;
use App\Models\User;
use App\Services\Folders\FolderCatalog;
use Livewire\Livewire;

/** R6b: the folders page (App\Livewire\FolderAdmin), its rules and import (App\Services\Folders\FolderCatalog). */
class FolderAdminTest extends FeatureTestCase
{
    private function page(User $user, array $params = [])
    {
        return Livewire::actingAs($user)->test(FolderAdmin::class, $params);
    }

    public function test_everybody_sees_the_folders_only_administrators_change_them(): void
    {
        Keepvalue::create(['fakelos' => 'Φ.950', 'keep' => 5, 'describe' => 'Φάκελος δοκιμής']);
        $this->actingAs($this->reader())->get('/keep')->assertOk()->assertSee('Φ.950')->assertSee('5 έτη')->assertDontSee('Νέος φάκελος');
        $this->actingAs($this->admin())->get('/keep')->assertOk()->assertSee('Νέος φάκελος');

        $writer = $this->writer();
        foreach (['create', 'openImport'] as $action) {
            $this->page($writer)->call($action)->assertForbidden();
        }
        $f = Keepvalue::where('fakelos', 'Φ.950')->first();
        $this->page($writer)->call('delete', $f->id)->assertForbidden();
        $this->assertNotNull($f->fresh());
    }

    /** R6g (owner, 2026-11-25): Κωδικός and Πρωτ. sort the table; each code opens a search for its protocols */
    public function test_the_table_sorts_by_code_or_count_and_each_code_searches_its_protocols(): void
    {
        Keepvalue::query()->delete();
        foreach (['Φ.9002', 'Φ.9010', 'Φ.9001'] as $code) {
            Keepvalue::create(['fakelos' => $code, 'keep' => 5]);
        }
        foreach ([['Φ.9001', 1], ['Φ.9010', 3]] as [$code, $n]) {
            for ($i = 0; $i < $n; $i++) {
                Protocol::factory()->number(100 + $i + ($code === 'Φ.9010' ? 10 : 0))->create(['fakelos' => $code]);
            }
        }
        $order = fn ($page) => array_values(array_map(fn ($m) => $m, (preg_match_all('~class="folder-row[^"]*" data-code="([^"]+)"~', $page->html(), $m) ? $m[1] : [])));

        $page = Livewire::actingAs($this->writer())->test(FolderAdmin::class);
        $this->assertSame(['Φ.9001', 'Φ.9002', 'Φ.9010'], $order($page), 'by code (numbers as numbers), as before');
        $page->assertSeeHtml('data-sort="code" wire:click="sortBy(\'code\')" aria-sort="ascending">Κωδικός ▲</button>');
        $page->call('sortBy', 'code')->assertSet('dir', 'desc');
        $this->assertSame(['Φ.9010', 'Φ.9002', 'Φ.9001'], $order($page));
        $page->call('sortBy', 'count')->assertSet('sort', 'count')->assertSet('dir', 'desc');   // the most used first
        $this->assertSame(['Φ.9010', 'Φ.9001', 'Φ.9002'], $order($page));
        $page->assertSeeHtml('aria-sort="descending">Πρωτ. ▼</button>');
        $page->call('sortBy', 'count')->assertSet('dir', 'asc');
        $this->assertSame(['Φ.9002', 'Φ.9001', 'Φ.9010'], $order($page));
        $page->call('sortBy', 'nonsense')->assertSet('sort', 'count');
        // kept in the address
        $this->actingAs($this->writer())->get('/keep?sort=count&dir=desc')->assertOk()->assertSeeInOrder(['Φ.9010', 'Φ.9001', 'Φ.9002']);

        // every code is a link to the search for its folder (also an unused one: it shows that none is there)
        $html = $page->html();
        foreach (['Φ.9001', 'Φ.9002', 'Φ.9010'] as $code) {
            $this->assertStringContainsString('<a href="'.e(url('/search?q='.urlencode('φάκελος:'.$code))).'" class="text-decoration-none folder-search-link"', $html);
        }
        // the link shows the results at once: that folder's protocols only
        $results = Livewire::actingAs($this->writer())->withQueryParams(['q' => 'φάκελος:Φ.9010'])->test(\App\Livewire\SearchResults::class);
        $results->assertSee('110/')->assertDontSee('>100/');
    }

    public function test_old_write_routes_are_gone(): void
    {
        $f = Keepvalue::create(['fakelos' => 'Φ.951']);
        $this->actingAs($this->admin())->get('/keep/del/'.$f->id)->assertNotFound();
        $this->actingAs($this->admin())->post('/keep', ['fakelos' => 'Φ.952'])->assertStatus(405);
        $this->assertNotNull($f->fresh());
    }

    public function test_adds_a_folder_with_years_or_a_text_and_automatic_assignments(): void
    {
        $d = $this->writer();
        $e = $this->reader();
        $this->page($this->admin())->call('create')
            ->set('form.fakelos', 'Φ.960')->set('form.keep', 'Μόνιμα')->set('form.describe', 'Αιτήσεις')
            ->set('form.d', [(string) $d->id])->set('form.e', [(string) $e->id, (string) $d->id])
            ->call('save')->assertHasNoErrors()->assertDispatched('toast');

        $f = Keepvalue::where('fakelos', 'Φ.960')->firstOrFail();
        $this->assertNull($f->keep);
        $this->assertSame('Μόνιμα', $f->keep_alt);
        $this->assertSame('Μόνιμα', $f->keepLabel());
        // a user for διεκπεραίωση is not also listed for ενημέρωση
        $this->assertEqualsCanonicalizing([[$d->id, 'd'], [$e->id, 'e']],
            FolderAssignment::where('keepvalue_id', $f->id)->get()->map(fn ($a) => [$a->user_id, $a->type])->all());

        $this->page($this->admin())->call('edit', $f->id)->assertSet('form.keep', 'Μόνιμα')->assertSet('form.d', [(string) $d->id])
            ->set('form.keep', '10 έτη')->set('form.d', [])->call('save')->assertHasNoErrors();
        $this->assertSame(10, (int) $f->fresh()->keep);
        $this->assertNull($f->fresh()->keep_alt);
        $this->assertSame(['e'], FolderAssignment::where('keepvalue_id', $f->id)->pluck('type')->all());
    }

    public function test_code_rules(): void
    {
        Keepvalue::create(['fakelos' => 'Φ.970']);
        $page = $this->page($this->admin())->call('create');
        foreach (['', 'Α.1', 'Φ.', 'Φ.1/2', 'Φ.970', 'φ 970'] as $bad) {
            $page->set('form.fakelos', $bad)->call('save')->assertHasErrors('form.fakelos');
        }
        $page->set('form.fakelos', 'Φ.970')->set('form.keep', '0')->call('save')->assertHasErrors('form.keep');
        $inactive = User::factory()->writer()->inactive()->create();
        $page->set('form.fakelos', 'Φ.971')->set('form.keep', '')->set('form.d', [(string) $inactive->id])->call('save')->assertHasErrors('form.d');
        $page->set('form.fakelos', 'φ971')->set('form.d', [])->call('save')->assertHasNoErrors();
        $this->assertSame('Φ.971', Keepvalue::where('fakelos', 'Φ.971')->value('fakelos'));   // written as the folders are
    }

    /**
     * Z41: a folder's code is the name of its files' folder on the disk (arxeio/<code>). Windows drops a dot or space at the
     * end of a folder's name, so «Φ.12.» could not be copied to a Windows disk as it is: such a new code is refused.
     */
    public function test_a_new_code_does_not_end_in_a_dot_or_a_space(): void
    {
        $page = $this->page($this->admin())->call('create');
        foreach (['Φ.12.', 'Φ.12 .', 'Φ.12.3.', 'Φ.'.str_repeat('α', 39)] as $bad) {   // Codex review on #353: room for the names
            $page->set('form.fakelos', $bad)->call('save')->assertHasErrors('form.fakelos');
        }
        foreach (['Φ.12.3', 'Φ.12-α', 'Φ.12_β', 'Φ.7'] as $good) {
            $this->assertMatchesRegularExpression(\App\Services\Folders\FolderCatalog::CODE_PATTERN, $good);
        }
        $page->set('form.fakelos', 'Φ.973.1')->call('save')->assertHasNoErrors();
        $this->assertTrue(Keepvalue::where('fakelos', 'Φ.973.1')->exists());
    }

    /**
     * Codex review on #353: an existing folder whose code ends in a dot (accepted before Z41) keeps its code, so a re-import
     * of the catalogue still updates its other cells; a new code ending in a dot is refused there too, saying why.
     */
    public function test_an_import_still_updates_an_existing_code_ending_in_a_dot(): void
    {
        Keepvalue::create(['fakelos' => 'Φ.12.', 'describe' => 'Παλιά περιγραφή']);
        $rows = app(FolderCatalog::class)->parseImport("Φ.12.\tΝέα περιγραφή\nΦ.13.\tΝέος\n");
        $this->assertSame(['update', 'error'], array_column($rows, 'status'));
        $this->assertStringContainsString('όχι όμως τελεία ή κενό στο τέλος', $rows[1]['error']);

        $this->page($this->admin())->call('openImport')->set('importText', "Φ.12.\tΝέα περιγραφή\n")->call('checkImport')->call('runImport');
        $this->assertSame('Νέα περιγραφή', Keepvalue::where('fakelos', 'Φ.12.')->value('describe'));
        $this->assertFalse(Keepvalue::where('fakelos', 'Φ.13.')->exists());
    }

    public function test_a_code_in_use_is_neither_renamed_nor_deleted(): void
    {
        $used = Keepvalue::create(['fakelos' => 'Φ.980']);
        Protocol::factory()->create(['fakelos' => 'Φ.980']);
        $admin = $this->admin();
        $this->page($admin)->call('edit', $used->id)->set('form.fakelos', 'Φ.981')->call('save')->assertHasErrors('form.fakelos');
        $this->page($admin)->call('edit', $used->id)->set('form.describe', 'Νέα περιγραφή')->call('save')->assertHasNoErrors();
        $this->assertSame('Νέα περιγραφή', $used->fresh()->describe);
        $this->page($admin)->call('delete', $used->id)->assertDispatched('toast', type: 'error');
        $this->assertNotNull($used->fresh());

        $free = Keepvalue::create(['fakelos' => 'Φ.982']);
        FolderAssignment::create(['keepvalue_id' => $free->id, 'user_id' => $admin->id, 'type' => 'd']);
        $this->page($admin)->call('edit', $free->id)->set('form.fakelos', 'Φ.983')->call('save')->assertHasNoErrors();
        $this->page($admin)->call('delete', $free->id)->assertDispatched('toast', type: 'success');
        $this->assertNull($free->fresh());
        $this->assertSame(0, FolderAssignment::where('keepvalue_id', $free->id)->count());
    }

    /**
     * R6h (owner, 2026-11-25): a folder stored as «Φ12» (as the old application wrote codes) is saved unchanged; the form's
     * tidying of the code (Φ12 → Φ.12) is not a rename (D08: the same folder), so a folder in use can be edited
     */
    public function test_a_folder_written_without_the_dot_is_saved_when_in_use(): void
    {
        $folder = Keepvalue::create(['fakelos' => 'Φ12', 'keep_alt' => 'Κατά κρίση', 'remarks' => 'Άδειες']);
        Protocol::factory()->count(2)->create(['fakelos' => 'Φ12']);
        $admin = $this->admin();
        $handler = $this->writer();

        $this->page($admin)->call('edit', $folder->id)->assertSet('form.fakelos', 'Φ12')
            ->set('form.d', [(string) $handler->id])->call('save')->assertHasNoErrors();
        $this->assertSame('Φ12', $folder->fresh()->fakelos, 'its code stays as written: the protocols keep finding it');
        $this->assertSame([$handler->id], FolderAssignment::where('keepvalue_id', $folder->id)->where('type', 'd')->pluck('user_id')->map(fn ($id) => (int) $id)->all());
        // the same with the dot or other spellings typed in: the same folder, not a rename
        foreach (['Φ.12', 'φ12', ' Φ 12 '] as $typed) {
            $this->page($admin)->call('edit', $folder->id)->set('form.fakelos', $typed)->call('save')->assertHasNoErrors();
            $this->assertSame('Φ12', $folder->fresh()->fakelos);
        }
        // a really different code is still refused for a folder in use
        $this->page($admin)->call('edit', $folder->id)->set('form.fakelos', 'Φ.121')->call('save')->assertHasErrors('form.fakelos');
        $this->assertSame('Φ12', $folder->fresh()->fakelos);
    }

    /**
     * R6i (owner, 2026-11-25): a folder's automatic assignment applied to the protocols already in it, those the
     * administrator chooses (not completed / all / the year in use), merged as on save, without e-mails
     */
    public function test_the_rules_are_applied_to_existing_protocols_as_chosen(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $this->setting('yearInUse', 2026);
        $admin = $this->admin();
        $handler = $this->writer();
        $folder = Keepvalue::create(['fakelos' => 'Φ.960']);
        FolderAssignment::create(['keepvalue_id' => $folder->id, 'user_id' => $handler->id, 'type' => 'd']);
        $p = [
            1 => Protocol::factory()->number(1)->create(['fakelos' => 'Φ.960', 'etos' => 2026]),                          // open, this year
            2 => Protocol::factory()->number(2)->create(['fakelos' => 'Φ.960', 'etos' => 2026, 'diekp_date' => 20260301]), // completed
            3 => Protocol::factory()->number(3)->create(['fakelos' => 'Φ.960', 'etos' => 2025]),                          // open, last year
            4 => Protocol::factory()->number(4)->assignedTo($handler)->create(['fakelos' => 'Φ.960', 'etos' => 2026]),    // already hers
            5 => Protocol::factory()->number(5)->assignedTo(null, $handler)->create(['fakelos' => 'Φ.960', 'etos' => 2026]), // only to be informed
        ];
        Protocol::factory()->number(6)->create(['fakelos' => 'Φ.961', 'etos' => 2026]);   // another folder
        $hers = fn ($type = 'd') => Protocol::assignedTo($handler->id, $type)->pluck('protocolnum')->map(fn ($n) => (int) $n)->sort()->values()->all();

        // the counts per choice (only protocols that would change)
        $this->assertSame(['open' => 3, 'all' => 4, 'year' => 3], app(FolderCatalog::class)->existingCounts($folder));

        $page = $this->page($admin)->call('edit', $folder->id)
            ->assertSeeHtml('id="folder-apply-open"')->assertSee('Εφαρμογή και στα 5 υπάρχοντα πρωτόκολλα του φακέλου')
            ->call('openApply')->assertSet('applyOpen', true)
            ->assertSee('Όσα δεν έχουν διεκπεραιωθεί')->assertSee('(3 πρωτόκολλα αλλάζουν)')->assertSee('(4 πρωτόκολλα αλλάζουν)')
            ->assertSee('Εφαρμογή σε 3');
        $page->call('applyToExisting')->assertDispatched('toast', type: 'success')->assertSet('applyOpen', false);
        $this->assertSame([1, 3, 4, 5], $hers(), 'the open ones, and the one she was only informed of: διεκπεραίωση instead');
        $this->assertSame([], $hers('e'));
        $this->assertFalse($p[2]->fresh()->assignments()->exists(), 'a completed one is left as it is');
        \Illuminate\Support\Facades\Mail::assertNothingSent();
        \Illuminate\Support\Facades\Mail::assertNothingQueued();

        // all: now the completed one too; again: nothing more to do
        $page->call('openApply')->set('applyScope', 'all')->call('applyToExisting');
        $this->assertSame([1, 2, 3, 4, 5], $hers());
        $this->assertSame(0, app(FolderCatalog::class)->applyRulesToExisting($folder, 'all'));
        $this->assertSame(0, app(FolderCatalog::class)->applyRulesToExisting($folder, 'nonsense'));
        $this->assertSame([], Protocol::where('fakelos', 'Φ.961')->sole()->assignments->all(), 'other folders untouched');

        // the year in use only
        $other = $this->writer();
        FolderAssignment::create(['keepvalue_id' => $folder->id, 'user_id' => $other->id, 'type' => 'e']);
        $this->assertSame(4, app(FolderCatalog::class)->applyRulesToExisting($folder, 'year'));
        $this->assertSame([1, 2, 4, 5], Protocol::assignedTo($other->id, 'e')->pluck('protocolnum')->map(fn ($n) => (int) $n)->sort()->values()->all());

        // review of R6i: an assignment added by someone else after the batch was read is kept, not undone
        $late = $this->writer();
        $p6 = Protocol::factory()->number(7)->create(['fakelos' => 'Φ.960', 'etos' => 2026]);
        $done = false;
        \Illuminate\Support\Facades\DB::listen(function ($q) use (&$done, $p6, $late) {
            if (! $done && str_contains($q->sql, 'from `protocol_assignments`') && str_contains($q->sql, ' in (')) {
                $done = true;   // the batch's assignments were just read: now another user assigns protocol 7
                \App\Models\ProtocolAssignment::create(['protocol_id' => $p6->id, 'user_id' => $late->id, 'type' => 'd']);
            }
        });
        app(FolderCatalog::class)->applyRulesToExisting($folder, 'all');
        $this->assertTrue($done, 'the batch was read');
        $this->assertTrue(Protocol::assignedTo($late->id, 'd')->whereKey($p6->id)->exists(), 'the late assignment is kept');
        $this->assertTrue(Protocol::assignedTo($handler->id, 'd')->whereKey($p6->id)->exists(), 'and the rule added');

        // administrators only (owner: only the administrator changes folders and their assignments)
        foreach ([$this->assigner(), $handler, $this->reader()] as $u) {
            Livewire::actingAs($u)->test(FolderAdmin::class)->call('openApply')->assertForbidden();
            Livewire::actingAs($u)->test(FolderAdmin::class)->set('editing', $folder->id)->call('applyToExisting')->assertForbidden();
        }
    }

    /**
     * R6za (owner, 2026-12-18): «Αποθήκευση» after the folder's users changed closed the form, and with it the box
     * «Εφαρμογή και στα … υπάρχοντα πρωτόκολλα»: the administrator had to open the folder again. Now the form stays
     * open with the box open; «Όχι τώρα» or «Εφαρμογή» closes it. A save that changes no user closes it as before.
     */
    public function test_a_save_that_changes_the_users_offers_the_existing_protocols(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $this->setting('yearInUse', 2026);
        $admin = $this->admin();
        $handler = $this->writer();
        $folder = Keepvalue::create(['fakelos' => 'Φ.970', 'describe' => 'Δοκιμή']);
        Protocol::factory()->number(1)->create(['fakelos' => 'Φ.970', 'etos' => 2026]);
        Protocol::factory()->number(2)->create(['fakelos' => 'Φ.970', 'etos' => 2026]);

        // a user chosen and saved: the form stays, the box is open with the counts
        $page = $this->page($admin)->call('edit', $folder->id)
            ->set('form.d', [(string) $handler->id])->call('save')
            ->assertHasNoErrors()->assertDispatched('toast', type: 'success')
            ->assertSet('formOpen', true)->assertSet('editing', $folder->id)
            ->assertSet('justSaved', true)->assertSet('applyOpen', true)
            ->assertSeeHtml('id="folder-apply-saved"')->assertSee('Ο φάκελος')->assertSee('στα 2 υπάρχοντα πρωτόκολλα του φακέλου;')
            ->assertSee('Εφαρμογή σε 2')->assertSee('Όχι τώρα');
        $this->assertSame(1, FolderAssignment::where('keepvalue_id', $folder->id)->count(), 'saved');

        // «Εφαρμογή»: the protocols get the user (no e-mail) and the form closes, as after a save
        $page->call('applyToExisting')->assertSet('formOpen', false)->assertSet('justSaved', false)->assertSet('editing', null);
        $this->assertSame(2, Protocol::assignedTo($handler->id, 'd')->count());
        \Illuminate\Support\Facades\Mail::assertNothingSent();

        // «Όχι τώρα»: the form closes, nothing applied
        $other = $this->writer();
        $page->call('edit', $folder->id)->set('form.e', [(string) $other->id])->call('save')
            ->assertSet('applyOpen', true)->call('closeApply')
            ->assertSet('formOpen', false)->assertSet('justSaved', false);
        $this->assertSame(0, Protocol::assignedTo($other->id, 'e')->count());

        // a save that changes no user (only the description): closed at once, as before
        $page->call('edit', $folder->id)->set('form.describe', 'Άλλη περιγραφή')->call('save')
            ->assertSet('formOpen', false)->assertSet('applyOpen', false);

        // users changed, but no protocol in the folder: closed at once
        $empty = Keepvalue::create(['fakelos' => 'Φ.971']);
        $page->call('edit', $empty->id)->set('form.d', [(string) $handler->id])->call('save')
            ->assertSet('formOpen', false)->assertSet('justSaved', false);

        // a new folder: closed at once, as before
        $page->call('create')->set('form.fakelos', 'Φ.972')->set('form.d', [(string) $handler->id])->call('save')
            ->assertHasNoErrors()->assertSet('formOpen', false);
    }

    /** R6zb: a folder with one user for διεκπεραίωση, and protocols: 1 open, 2 completed, 3 open of last year, 4 open with another user too */
    private function folderWithHandler(User $handler, User $byHand): Keepvalue
    {
        $this->setting('yearInUse', 2026);
        $folder = Keepvalue::create(['fakelos' => 'Φ.980']);
        FolderAssignment::create(['keepvalue_id' => $folder->id, 'user_id' => $handler->id, 'type' => 'd']);
        Protocol::factory()->number(1)->assignedTo($handler)->create(['fakelos' => 'Φ.980', 'etos' => 2026]);
        Protocol::factory()->number(2)->assignedTo($handler)->create(['fakelos' => 'Φ.980', 'etos' => 2026, 'diekp_date' => 20260301]);
        Protocol::factory()->number(3)->assignedTo($handler)->create(['fakelos' => 'Φ.980', 'etos' => 2025]);
        Protocol::factory()->number(4)->assignedTo($handler, $byHand)->create(['fakelos' => 'Φ.980', 'etos' => 2026]);
        Protocol::factory()->number(5)->assignedTo($handler)->create(['fakelos' => 'Φ.981', 'etos' => 2026]);   // another folder

        return $folder;
    }

    /** @return list<int> the numbers of the protocols a user has */
    private function numbersOf(User $u, string $type = 'd'): array
    {
        return Protocol::assignedTo($u->id, $type)->pluck('protocolnum')->map(fn ($n) => (int) $n)->sort()->values()->all();
    }

    /** R6zb (owner, 2026-12-22): a user taken out of the folder's settings can be taken out of its protocols too; completed ones only when asked */
    public function test_a_save_that_removes_users_offers_to_remove_them_from_the_existing_protocols(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        [$handler, $byHand] = [$this->writer(), $this->reader()];
        $folder = $this->folderWithHandler($handler, $byHand);

        $page = $this->page($this->admin())->call('edit', $folder->id)->set('form.d', [])->call('save')
            ->assertSet('formOpen', true)->assertSet('applyOpen', false)->assertSet('removeOpen', true)
            ->assertSet('removeUsers', ["d{$handler->id}"])->assertSet('removeCompleted', false)
            ->assertSeeHtml('id="folder-remove-saved"')->assertSee('μόλις αφαιρέθηκε')
            ->assertSee('δεν είναι στις ρυθμίσεις του φακέλου')   // the one assigned by hand: listed, not ticked
            ->assertSee('Το 1 διεκπεραιωμένο δεν αλλάζει.')->assertSeeHtml('<strong>2 πρωτόκολλα</strong>')
            ->assertSee('Αφαίρεση από 3 πρωτόκολλα')->assertSee('Όχι τώρα');
        $page->set('removeYears', 'year')->assertSee('Αφαίρεση από 2 πρωτόκολλα')
            ->set('removeCompleted', true)->assertSee('Αφαίρεση από 3 πρωτόκολλα')->assertSee('δεν θα φαίνεται πια')
            ->set('removeYears', 'all')->assertSee('Αφαίρεση από 4 πρωτόκολλα')
            ->set('removeUsers', [])->assertSee('Αφαίρεση από 0 πρωτόκολλα');
        $this->assertSame([1, 2, 3, 4, 5], $this->numbersOf($handler), 'nothing changes before the button');

        $page->set('removeUsers', ["d{$handler->id}"])->set('removeCompleted', false)
            ->call('removeFromExisting')->assertDispatched('toast', type: 'success')->assertSet('formOpen', false);
        $this->assertSame([2, 5], $this->numbersOf($handler), 'the completed one and the other folder keep her');
        $this->assertSame([4], $this->numbersOf($byHand, 'e'), 'a user not ticked stays');
        \Illuminate\Support\Facades\Mail::assertNothingSent();
        \Illuminate\Support\Facades\Mail::assertNothingQueued();
        $this->assertSame(3, \App\Models\AuditEntry::where('entity_type', 'assignment')->where('action', 'deleted')->count(), 'each removal in the audit log');

        // later, with the button: nobody ticked; the completed one when asked
        $page->call('edit', $folder->id)->assertSeeHtml('id="folder-remove-open"')->call('openRemove')
            ->assertSet('removeUsers', [])->assertDontSee('μόλις αφαιρέθηκε')
            ->set('removeUsers', ["d{$handler->id}"])->assertSee('Αφαίρεση από 0 πρωτόκολλα')
            ->set('removeCompleted', true)->call('removeFromExisting')->assertSet('formOpen', true)->assertSet('removeOpen', false);
        $this->assertSame([5], $this->numbersOf($handler));
    }

    public function test_not_now_leaves_the_protocols_and_a_removed_user_without_protocols_is_not_asked_about(): void
    {
        [$handler, $byHand] = [$this->writer(), $this->reader()];
        $folder = $this->folderWithHandler($handler, $byHand);
        $unused = $this->writer();
        FolderAssignment::create(['keepvalue_id' => $folder->id, 'user_id' => $unused->id, 'type' => 'e']);

        $page = $this->page($this->admin())->call('edit', $folder->id)->set('form.e', [])->call('save')
            ->assertSet('formOpen', false)->assertSet('removeOpen', false);
        $page->call('edit', $folder->id)->set('form.d', [])->call('save')->assertSet('removeOpen', true)
            ->call('closeRemove')->assertSet('formOpen', false);
        $this->assertSame([1, 2, 3, 4, 5], $this->numbersOf($handler));
    }

    public function test_swapping_users_asks_both_and_moving_one_to_information_keeps_them_informed(): void
    {
        [$handler, $byHand, $new] = [$this->writer(), $this->reader(), $this->writer()];
        $folder = $this->folderWithHandler($handler, $byHand);

        // one user for another: both questions, the form closes after the second
        $page = $this->page($this->admin())->call('edit', $folder->id)->set('form.d', [(string) $new->id])->call('save')
            ->assertSet('applyOpen', true)->assertSet('removeOpen', true)
            ->call('applyToExisting')->assertSet('formOpen', true)->assertSet('removeOpen', true)
            ->call('removeFromExisting')->assertSet('formOpen', false);
        $this->assertSame([1, 3, 4], $this->numbersOf($new));
        $this->assertSame([2, 5], $this->numbersOf($handler));

        // διεκπεραίωση → ενημέρωση
        $page->call('edit', $folder->id)->set('form.d', [])->set('form.e', [(string) $new->id])->call('save')
            ->assertSee('μένει για Ενημέρωση')->call('removeFromExisting');
        $this->assertSame([], $this->numbersOf($new));
        $this->assertSame([1, 3, 4], $this->numbersOf($new, 'e'));

        // ενημέρωση → διεκπεραίωση: the application of the rule does it, nothing to remove
        $page->call('closeApply')->call('edit', $folder->id)->set('form.d', [(string) $new->id])->set('form.e', [])->call('save')
            ->assertSet('applyOpen', true)->assertSet('removeOpen', false);
    }

    public function test_removal_ignores_the_folders_own_users_and_what_changed_meanwhile_and_is_for_administrators(): void
    {
        [$handler, $byHand] = [$this->writer(), $this->reader()];
        $folder = $this->folderWithHandler($handler, $byHand);
        $catalog = app(FolderCatalog::class);
        $this->assertSame(0, $catalog->removeFromExisting($folder, ["d{$handler->id}", 'x1', "d1' or 1"], false, true), 'still in the settings');

        // protocol 1 is completed by someone else after the batch was read: left alone
        FolderAssignment::where('keepvalue_id', $folder->id)->delete();
        $one = Protocol::where('protocolnum', 1)->sole();
        $done = false;
        \Illuminate\Support\Facades\DB::listen(function ($q) use (&$done, $one) {
            if (! $done && str_contains($q->sql, 'CONCAT(type, user_id)')) {
                $done = true;
                \Illuminate\Support\Facades\DB::table('protocols')->where('id', $one->id)->update(['diekp_date' => 20260401]);
            }
        });
        $this->assertSame(2, $catalog->removeFromExisting($folder, ["d{$handler->id}"], false, false));
        $this->assertTrue($done);
        $this->assertSame([1, 2, 5], $this->numbersOf($handler));

        // review of R6zb: moved to another year meanwhile, with only the year in use chosen: left alone
        $moved = Protocol::factory()->number(6)->assignedTo($handler)->create(['fakelos' => 'Φ.980', 'etos' => 2026]);
        $movedNow = false;
        \Illuminate\Support\Facades\DB::listen(function ($q) use (&$movedNow, $moved) {
            if (! $movedNow && str_contains($q->sql, 'CONCAT(type, user_id)')) {
                $movedNow = true;
                \Illuminate\Support\Facades\DB::table('protocols')->where('id', $moved->id)->update(['etos' => 2025]);
            }
        });
        $this->assertSame(0, $catalog->removeFromExisting($folder, ["d{$handler->id}"], true, false));
        $this->assertTrue($movedNow);
        $this->assertContains(6, $this->numbersOf($handler));

        foreach ([$this->assigner(), $handler, $byHand] as $u) {
            Livewire::actingAs($u)->test(FolderAdmin::class)->call('openRemove')->assertForbidden();
            Livewire::actingAs($u)->test(FolderAdmin::class)->set('editing', $folder->id)->set('removeOpen', true)->call('removeFromExisting')->assertForbidden();
        }
    }

    public function test_search_by_code_or_word(): void
    {
        Keepvalue::create(['fakelos' => 'Φ.993.2', 'describe' => 'Μετακινήσεις ζωολογικού κήπου']);
        Keepvalue::create(['fakelos' => 'Φ.990', 'describe' => 'Προμήθειες']);
        $admin = $this->admin();
        $this->page($admin)->set('search', 'φ993')->assertSee('Φ.993.2')->assertDontSee('Φ.990');
        $this->page($admin)->set('search', 'ζωολογικου')->assertSee('Φ.993.2')->assertDontSee('Φ.990');
    }

    public function test_keep_id_address_opens_the_folder_for_administrators(): void
    {
        $f = Keepvalue::create(['fakelos' => 'Φ.991']);
        $this->page($this->admin(), ['keepvalue' => $f->id])->assertSet('editing', $f->id)->assertSet('formOpen', true);
        $this->page($this->reader(), ['keepvalue' => $f->id])->assertSet('formOpen', false);
    }

    public function test_import_from_a_pasted_spreadsheet(): void
    {
        Keepvalue::create(['fakelos' => 'Φ.700', 'describe' => 'Παλιά περιγραφή', 'keep' => 5, 'remarks' => 'μένει']);
        Keepvalue::create(['fakelos' => 'Φ.701', 'describe' => 'Ίδια']);
        $text = "Κωδικός\tΠεριγραφή\tΔιατήρηση\tΠαρατηρήσεις\n"
            ."Φ.700\tΝέα περιγραφή\t\t\n"
            ."Φ.701\tΊδια\n"
            ."φ 702\tΝέος φάκελος\tΜόνιμα\tσημείωση\n"
            ."\n"
            ."Φ.703;Με ερωτηματικό;10\n"
            ."Χ.1\tΛάθος κωδικός\n"
            ."Φ.702\tΔιπλός\n";
        $rows = app(FolderCatalog::class)->parseImport($text);
        $this->assertSame(['update', 'same', 'new', 'new', 'error', 'error'], array_column($rows, 'status'));
        $this->assertSame('Φ.702', $rows[2]['fakelos']);
        $this->assertStringContainsString('γραμμή 4', $rows[5]['error']);

        $this->page($this->admin())->call('openImport')->set('importText', $text)->call('checkImport')
            ->assertSee('2 νέοι, 1 αλλαγές, 1 ίδιοι')->call('runImport')->assertDispatched('toast')->assertSet('importOpen', false);

        $old = Keepvalue::where('fakelos', 'Φ.700')->first();
        $this->assertSame('Νέα περιγραφή', $old->describe);
        $this->assertSame(5, (int) $old->keep);          // empty cell: kept
        $this->assertSame('μένει', $old->remarks);
        $this->assertSame('Μόνιμα', Keepvalue::where('fakelos', 'Φ.702')->value('keep_alt'));
        $this->assertSame(10, (int) Keepvalue::where('fakelos', 'Φ.703')->value('keep'));
        $this->assertFalse(Keepvalue::where('fakelos', 'Χ.1')->exists());
    }

    public function test_deleting_a_user_removes_their_folder_rules(): void
    {
        $f = Keepvalue::create(['fakelos' => 'Φ.992']);
        $u = $this->writer();
        FolderAssignment::create(['keepvalue_id' => $f->id, 'user_id' => $u->id, 'type' => 'e']);
        app(\App\Services\Users\UserAccounts::class)->delete($u, $this->admin());
        $this->assertSame(0, FolderAssignment::where('user_id', $u->id)->count());
    }

    /** Review of R6b: a user deactivated after being put in a folder's rules does not block saving the folder */
    public function test_an_inactive_user_in_the_rules_can_be_kept_or_removed(): void
    {
        $admin = $this->admin();
        $gone = $this->writer();
        $f = Keepvalue::create(['fakelos' => 'Φ.994']);
        FolderAssignment::create(['keepvalue_id' => $f->id, 'user_id' => $gone->id, 'type' => 'd']);
        $gone->forceFill(['active' => null])->save();

        $this->page($admin)->call('edit', $f->id)->assertSee('ανενεργός: δεν παίρνει αναθέσεις')
            ->set('form.describe', 'Μόνο η περιγραφή')->call('save')->assertHasNoErrors();
        $this->assertSame('Μόνο η περιγραφή', $f->fresh()->describe);
        $this->assertSame(1, FolderAssignment::where('keepvalue_id', $f->id)->count());

        $this->page($admin)->call('edit', $f->id)->set('form.d', [])->call('save')->assertHasNoErrors();
        $this->assertSame(0, FolderAssignment::where('keepvalue_id', $f->id)->count());

        // an inactive user who was not in the rules is still refused
        $this->page($admin)->call('edit', $f->id)->set('form.e', [(string) $gone->id])->call('save')->assertHasErrors('form.e');
    }

    /** Review of R6b: a spreadsheet cell with a line break comes in quotes and stays one cell of its row */
    public function test_import_keeps_multi_line_cells_in_their_row(): void
    {
        $text = "Φ.710\t\"Πρώτη γραμμή\nΔεύτερη γραμμή\"\t5\t\"με \"\"εισαγωγικά\"\"\"\nΦ.711\tΑπλή\n";
        $rows = app(FolderCatalog::class)->parseImport($text);
        $this->assertSame(['Φ.710', 'Φ.711'], array_column($rows, 'fakelos'));
        $this->assertSame("Πρώτη γραμμή\nΔεύτερη γραμμή", $rows[0]['describe']);
        $this->assertSame('5', $rows[0]['keep']);
        $this->assertSame('με "εισαγωγικά"', $rows[0]['remarks']);
        $this->assertSame([1, 3], array_column($rows, 'line'));

        app(FolderCatalog::class)->import($text);
        $this->assertSame("Πρώτη γραμμή\nΔεύτερη γραμμή", Keepvalue::where('fakelos', 'Φ.710')->value('describe'));
        $this->assertSame(5, (int) Keepvalue::where('fakelos', 'Φ.710')->value('keep'));
    }

    public function test_import_keeps_greek_letters_at_the_end_of_a_cell(): void
    {
        // D07: trim() with "\u{00A0}" removed the last byte of Π (CE A0): "ΑΣΕΠ" became "ΑΣΕ" + half a letter → 500
        $text = "Φ.712\tΕξετάσεις, ΑΣΕΠ\t\tΠΥΣΠ\nΦ.713\t\u{00A0}Με κενά\u{00A0} \n";
        $rows = app(FolderCatalog::class)->parseImport($text);
        $this->assertSame(['Εξετάσεις, ΑΣΕΠ', 'Με κενά'], array_column($rows, 'describe'));
        $this->assertSame('ΠΥΣΠ', $rows[0]['remarks']);

        app(FolderCatalog::class)->import($text);
        $this->assertSame('Εξετάσεις, ΑΣΕΠ', Keepvalue::where('fakelos', 'Φ.712')->value('describe'));
    }

    public function test_import_updates_a_folder_written_without_the_dot_and_keeps_its_code(): void
    {
        // D07: the pasted code was normalised ("Φ2.1" → "Φ.2.1") but the list's was not → a duplicate folder
        Keepvalue::create(['fakelos' => 'Φ714.1', 'describe' => 'Παλιά']);
        $p = Protocol::factory()->number(714)->create(['fakelos' => 'Φ714.1']);

        $rows = app(FolderCatalog::class)->parseImport("Φ.714.1\tΝέα περιγραφή\n");
        $this->assertSame('update', $rows[0]['status']);
        app(FolderCatalog::class)->import("Φ.714.1\tΝέα περιγραφή\n");

        $this->assertSame(['Φ714.1'], Keepvalue::where('describe', 'Νέα περιγραφή')->pluck('fakelos')->all(), 'code kept as written');
        $this->assertSame(0, Keepvalue::where('fakelos', 'Φ.714.1')->count());
        $this->assertSame('Φ714.1', $p->fresh()->fakelos);
    }
}

<?php

namespace Tests\Feature;

use App\Livewire\ProtocolForm;
use App\Models\Config;
use App\Models\Protocol;
use App\Services\Folders\Suggestions\FolderSuggester;
use App\Services\Protocols\ProtocolWriter;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

/**
 * R1t (owner, 2026-12-02): a new protocol is normally filed in a folder. Saved without one, the form asks first (a
 * warning under «Φάκελος», next to the suggestion) and the user may keep it without a folder; a pending protocol or a
 * placeholder is not asked. With «Διεκπεραιώθηκε την» a folder is a must: no save without one, and a note says why.
 * The suggestion follows Θέμα as it is typed while no folder is chosen. Invented data; the seeded folder Φ.1.
 */
class FolderOnSaveTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        FolderSuggester::flush();
    }

    /** Invitations to a day event filed in Φ.1; learned, suggestions on */
    private function learned(): void
    {
        $day = CarbonImmutable::parse('2026-10-01');
        for ($i = 0; $i < 4; $i++) {
            Protocol::factory()->create(['protocoldate' => $day->addDays($i)->format('Y-m-d'), 'fakelos' => 'Φ.1',
                'thema' => 'Πρόσκληση σε ημερίδα']);
        }
        FolderSuggester::learn(null, null);
        Config::setConfigValueOf(FolderSuggester::MODE, 'learn');
    }

    public function test_a_new_protocol_without_a_folder_is_asked_about_once_and_may_stay_without_one(): void
    {
        $this->learned();
        $before = Protocol::count();

        $form = Livewire::actingAs($this->writer())->test(ProtocolForm::class)
            ->set('form.thema', 'Πρόσκληση σε ημερίδα για το νέο έτος')
            ->call('save')->assertHasNoErrors()->assertNoRedirect()->assertDispatched('form-refused')
            ->assertSeeHtml('id="notice-no-folder"')->assertSee('Δεν ορίσατε φάκελο.')
            ->assertSeeHtml('id="folder-suggestion"')->assertSee('δείτε την πρόταση παραπάνω')
            ->assertSeeHtml('id="save-without-folder"');
        $this->assertSame($before, Protocol::count(), 'nothing saved before the user decides');

        $form->call('save', null, true)->assertHasNoErrors()->assertRedirect();
        $saved = Protocol::where('thema', 'Πρόσκληση σε ημερίδα για το νέο έτος')->firstOrFail();
        $this->assertNull($saved->fakelos, 'kept without a folder, as the user chose');
    }

    public function test_choosing_a_folder_after_the_warning_ends_it_and_saves(): void
    {
        $form = Livewire::actingAs($this->writer())->test(ProtocolForm::class)
            ->set('form.thema', 'Χωρίς πρόταση')->call('save')
            ->assertSeeHtml('id="notice-no-folder"')->assertDontSee('δείτε την πρόταση παραπάνω');   // no suggestion here

        $form->set('form.fakelos', 'Φ.1')->assertDontSeeHtml('id="notice-no-folder"')
            ->call('save')->assertHasNoErrors()->assertRedirect();
        $this->assertSame('Φ.1', Protocol::where('thema', 'Χωρίς πρόταση')->value('fakelos'));
    }

    /** Codex review on #222: «Γενικά» collapsed by the user opens with the warning, as it does for an error */
    public function test_the_warning_opens_a_collapsed_general_section(): void
    {
        $me = $this->writer();
        \App\Support\UserPreferences::setFormLayout($me, ['collapsed' => ['general']] + \App\Support\UserPreferences::FORM_DEFAULT);
        $form = Livewire::actingAs($me)->test(ProtocolForm::class);
        $this->assertMatchesRegularExpression('~data-section-toggle="general"[^>]*>\s*<i class="bi bi-chevron-down"~', $form->html());

        $form->set('form.thema', 'Με κλειστά Γενικά')->call('save')->assertSeeHtml('id="notice-no-folder"');
        $this->assertMatchesRegularExpression('~data-section-toggle="general"[^>]*>\s*<i class="bi bi-chevron-up"~', $form->html());
    }

    /** Codex review on #222: «Αποθήκευση» of the leave dialog (save($then)) still goes where the user was going after the question */
    public function test_the_leave_dialogs_destination_survives_the_question(): void
    {
        Livewire::actingAs($this->writer())->test(ProtocolForm::class)
            ->set('form.thema', 'Πριν φύγω')->call('save', '/home/list?page=2')->assertNoRedirect()
            ->assertSeeHtml('id="notice-no-folder"')
            ->call('save', null, true)->assertRedirect('/home/list?page=2');
        $this->assertSame(1, Protocol::where('thema', 'Πριν φύγω')->count());
    }

    /** Codex review on #222: «Καταχώριση χωρίς φάκελο» waits for an upload in progress, as «Αποθήκευση» does */
    public function test_the_without_folder_button_waits_for_uploads(): void
    {
        $html = Livewire::actingAs($this->writer())->test(ProtocolForm::class)
            ->set('form.thema', 'Ανέβασμα')->call('save')->html();
        $this->assertMatchesRegularExpression('~<button[^>]*id="save-without-folder"[^>]*>~', $html);
        preg_match('~<button[^>]*id="save-without-folder"[^>]*>~', $html, $m);
        $this->assertStringContainsString('x-bind:disabled="progress !== null"', $m[0]);
        $this->assertStringContainsString('wire:target="save,picked"', $m[0]);
    }

    public function test_a_pending_protocol_or_a_placeholder_is_not_asked(): void
    {
        foreach (['Αίτηση - ΕΚΚΡΕΜΟΤΗΤΑ', 'εκκρεμότητα: έγγραφο που θα έρθει', ProtocolWriter::PLACEHOLDER] as $subject) {
            Livewire::actingAs($this->writer())->test(ProtocolForm::class)
                ->set('form.thema', $subject)->call('save')->assertHasNoErrors()->assertRedirect();
            $this->assertNull(Protocol::where('thema', $subject)->firstOrFail()->fakelos, $subject);
        }
    }

    public function test_other_errors_come_with_the_folder_warning_not_after_it(): void
    {
        $this->setting('protocolValidate', 1);
        Livewire::actingAs($this->writer())->test(ProtocolForm::class)
            ->set('form.thema', 'Εισερχόμενο')->set('form.in_num', '12/3')->call('save')
            ->assertHasErrors(['in_date'])->assertSeeHtml('id="notice-no-folder"');
        $this->assertSame(0, Protocol::count());
    }

    public function test_a_completed_protocol_can_not_be_saved_without_a_folder(): void
    {
        $form = Livewire::actingAs($this->admin())->test(ProtocolForm::class)
            ->set('form.thema', 'Διεκπεραιωμένο')->set('form.diekp_date', '02/12/2026')
            ->assertSeeHtml('id="done-needs-folder"');   // said before saving

        // also when the user says «without a folder»: completed means filed
        foreach ([[], [null, true]] as $args) {
            $form->call('save', ...$args)->assertHasErrors(['fakelos', 'diekp_date'])->assertNoRedirect()
                ->assertSee(ProtocolWriter::DONE_NEEDS_FOLDER)->assertDontSeeHtml('id="notice-no-folder"');
        }
        $this->assertSame(0, Protocol::where('thema', 'Διεκπεραιωμένο')->count());

        $form->set('form.fakelos', 'Φ.1')->assertDontSeeHtml('id="done-needs-folder"')
            ->call('save')->assertHasNoErrors()->assertRedirect();
        $this->assertSame('2026-12-02', Protocol::where('thema', 'Διεκπεραιωμένο')->firstOrFail()->diekp_date->toDateString());
    }

    public function test_a_saved_protocol_without_a_folder_takes_no_completion_date(): void
    {
        $p = Protocol::factory()->number(1)->create(['fakelos' => null, 'thema' => 'Χωρίς φάκελο']);

        // an edit: the done date needs the folder; the warning about a new protocol is not shown
        Livewire::actingAs($this->admin())->test(ProtocolForm::class, ['protocol' => $p])
            ->set('form.diekp_date', '02/12/2026')->call('save')
            ->assertHasErrors(['fakelos', 'diekp_date'])->assertDontSeeHtml('id="notice-no-folder"');
        $this->assertNull($p->fresh()->diekp_date);

        // the writer, whoever calls it (another screen, an older completed one saved again)
        try {
            app(ProtocolWriter::class)->update($this->admin(), $p, $this->protocolForm(['protocolnum' => 1, 'thema' => 'Χωρίς φάκελο', 'diekp_date' => '02/12/2026']));
            $this->fail('a completion date without a folder is refused');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertSame(ProtocolWriter::DONE_NEEDS_FOLDER, $e->errors()['fakelos'][0]);
        }

        // without a done date the protocol keeps saving without a folder (pending)
        app(ProtocolWriter::class)->update($this->admin(), $p, $this->protocolForm(['protocolnum' => 1, 'thema' => 'Ακόμη χωρίς φάκελο']));
        $this->assertSame('Ακόμη χωρίς φάκελο', $p->fresh()->thema);
    }

    public function test_the_completion_button_refuses_a_protocol_without_a_folder(): void
    {
        $reader = $this->reader();
        $p = Protocol::factory()->number(1)->assignedTo($reader)->create(['fakelos' => null]);

        Livewire::actingAs($reader)->test(ProtocolForm::class, ['protocol' => $p])
            ->call('markDone')->assertHasErrors('diekp_date')->assertNoRedirect()
            ->assertSee('Ζητήστε από όποιον μπορεί να αλλάξει το πρωτόκολλο');
        $this->assertNull($p->fresh()->diekp_date);
    }

    public function test_the_inbox_path_is_not_asked(): void
    {
        // only the form asks (askFolder): other callers of create() save as before
        $result = app(ProtocolWriter::class)->create($this->writer(), $this->protocolForm(['thema' => 'Από άλλη οθόνη']));
        $this->assertNull($result->protocol->fakelos);
    }

    public function test_the_subject_of_a_new_protocol_is_sent_as_it_is_typed_so_the_suggestion_follows_it(): void
    {
        $this->learned();
        $form = Livewire::actingAs($this->writer())->test(ProtocolForm::class);
        $this->assertStringContainsString('wire:model.live.debounce.600ms="form.thema"', $form->html());
        $form->assertDontSeeHtml('id="folder-suggestion"')
            ->set('form.thema', 'Πρόσκληση σε ημερίδα')->assertSeeHtml('id="folder-suggestion"');

        // a saved protocol: sent when the field is left, as before (no suggestion there)
        $p = Protocol::factory()->number(9)->create(['fakelos' => 'Φ.1']);
        $edit = Livewire::actingAs($this->admin())->test(ProtocolForm::class, ['protocol' => $p]);
        $this->assertStringContainsString('wire:model.live.blur="form.thema"', $edit->html());
    }
}

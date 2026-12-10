<?php

namespace Tests\Feature;

use App\Livewire\ProtocolForm;
use App\Models\Protocol;
use App\Services\Protocols\ProtocolWriter;
use Livewire\Livewire;

/**
 * Z33 (C31): two users on one protocol. The form saved every field as it was when the page opened, so a change made
 * meanwhile by someone else (the done date and its note, an assignment, a receipt's note, another field) was undone
 * without a word. A save now writes only what this user changed; what someone else changed meanwhile stays. The same
 * field changed by both is refused once, with what it holds now; saving again keeps this user's value.
 */
class ProtocolConcurrentEditTest extends FeatureTestCase
{
    private function protocol(array $attrs = []): Protocol
    {
        return Protocol::factory()->number(120)->create($attrs + ['thema' => 'Αρχικό θέμα', 'fakelos' => 'Φ.1',
            'keywords' => null, 'paratiriseis' => 'Αρχική σημείωση', 'diekp_date' => null]);
    }

    private function writer_(): ProtocolWriter
    {
        return app(ProtocolWriter::class);
    }

    public function test_marked_done_meanwhile_stays_done_after_another_users_save(): void
    {
        $p = $this->protocol();
        $manager = $this->manager();
        $form = Livewire::actingAs($manager)->test(ProtocolForm::class, ['protocol' => $p]);

        $other = $this->admin();
        $this->actingAs($other);
        $this->writer_()->markDone($other, $p->fresh(), now()->format('d/m/Y'));
        $noted = $p->fresh()->paratiriseis;
        $this->assertStringContainsString('διεκπεραιώθηκε από', $noted);

        $this->actingAs($manager);
        $form->set('form.keywords', 'μισθοδοσία')->call('save')->assertHasNoErrors();

        $p->refresh();
        $this->assertSame('μισθοδοσία', $p->keywords, 'the change of this save');
        $this->assertSame(now()->format('Y-m-d'), $p->dateOf('diekp_date')?->format('Y-m-d'), 'still done');
        $this->assertSame($noted, $p->paratiriseis, 'the note stays');
    }

    public function test_an_assignment_made_meanwhile_stays_and_this_saves_assignments_still_apply(): void
    {
        [$first, $second, $added] = [$this->writer(), $this->writer(), $this->writer()];
        $p = $this->protocol();
        $p->diekperaiosi = "d{$first->id},e{$second->id}";
        $p->save();
        $manager = $this->manager();
        $form = Livewire::actingAs($manager)->test(ProtocolForm::class, ['protocol' => $p]);

        $assigner = $this->assigner();
        $this->actingAs($assigner);
        $this->writer_()->assign($assigner, $p->fresh(), ["d{$first->id}", "e{$second->id}", "d{$added->id}"], null);

        // this user takes «ενημέρωση» away from the second one and changes the subject
        $this->actingAs($manager);   // Livewire's test requests use the signed-in user of the test
        $form->set('inform', [])->set('form.thema', 'Νέο θέμα')->call('save')->assertHasNoErrors();

        $p->refresh();
        $this->assertSame('Νέο θέμα', $p->thema);
        $this->assertEqualsCanonicalizing(["d{$first->id}", "d{$added->id}"],
            $p->assignments->map(fn ($a) => $a->type.$a->user_id)->all(), 'the other\'s addition stays, this user\'s removal applies');
    }

    public function test_a_field_changed_by_someone_else_is_not_set_back_by_a_form_that_did_not_change_it(): void
    {
        $p = $this->protocol();
        $manager = $this->manager();
        $form = Livewire::actingAs($manager)->test(ProtocolForm::class, ['protocol' => $p]);

        $this->saveProtocol($this->admin(), ['protocolnum' => 120, 'thema' => 'Διορθωμένο θέμα', 'fakelos' => 'Φ.2',
            'paratiriseis' => 'Αρχική σημείωση'], $p->fresh());

        $this->actingAs($manager);
        $form->set('form.keywords', 'λέξη')->call('save')->assertHasNoErrors();

        $p->refresh();
        $this->assertSame('Διορθωμένο θέμα', $p->thema);
        $this->assertSame('Φ.2', $p->fakelos);
        $this->assertSame('λέξη', $p->keywords);
    }

    public function test_the_same_field_changed_by_both_is_refused_once_then_this_users_value_is_kept(): void
    {
        $p = $this->protocol();
        $manager = $this->manager();
        $form = Livewire::actingAs($manager)->test(ProtocolForm::class, ['protocol' => $p]);

        $this->saveProtocol($this->admin(), ['protocolnum' => 120, 'thema' => 'Θέμα του άλλου', 'fakelos' => 'Φ.1',
            'paratiriseis' => 'Αρχική σημείωση'], $p->fresh());

        $this->actingAs($manager);
        $form->set('form.thema', 'Δικό μου θέμα')->set('form.keywords', 'λέξη')->call('save')
            ->assertHasErrors('thema')->assertNoRedirect()->assertDispatched('form-refused');
        $this->assertStringContainsString('Θέμα του άλλου', $form->errors()->first('thema'), 'says what it holds now');
        $this->assertSame('Θέμα του άλλου', $p->fresh()->thema, 'nothing saved');
        $this->assertNull($p->fresh()->keywords);

        $form->call('save')->assertHasNoErrors();
        $this->assertSame('Δικό μου θέμα', $p->fresh()->thema, 'saved again: this user\'s value');
        $this->assertSame('λέξη', $p->fresh()->keywords);
    }

    public function test_a_receipt_sent_meanwhile_from_another_page_keeps_its_note(): void
    {
        $writer = $this->writer();
        $p = $this->protocol(['user_id' => $writer->id]);
        $manager = $this->manager();
        $form = Livewire::actingAs($manager)->test(ProtocolForm::class, ['protocol' => $p]);

        $this->actingAs($writer);
        $this->writer_()->emailReceipt($writer, $p->fresh(), 'sender@example.test');

        $this->actingAs($manager);
        $form->set('form.thema', 'Άλλο θέμα')->call('save')->assertHasNoErrors();
        $this->assertStringContainsString('απόδειξη παραλαβής σε sender@example.test', $p->fresh()->paratiriseis);
    }

    public function test_notes_typed_here_while_a_note_was_added_elsewhere_are_refused_once(): void
    {
        $p = $this->protocol();
        $manager = $this->manager();
        $form = Livewire::actingAs($manager)->test(ProtocolForm::class, ['protocol' => $p]);
        $other = $this->admin();
        $this->actingAs($other);
        $this->writer_()->markDone($other, $p->fresh(), now()->format('d/m/Y'));

        $this->actingAs($manager);
        $form->set('form.paratiriseis', 'Αρχική σημείωση, δική μου προσθήκη')->call('save')->assertHasErrors('paratiriseis');
        $this->assertStringContainsString('διεκπεραιώθηκε από', $p->fresh()->paratiriseis);
    }
}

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

    /**
     * Z33 review (R10): a receipt sent from this form after someone else marked the protocol done. The form's starting
     * value moved to the whole stored notes (the other's «διεκπεραιώθηκε» included) while the field held its own text
     * plus the receipt's note, so the next save counted the field as changed here and wrote it over the other's note.
     */
    public function test_a_receipt_sent_from_the_form_after_someone_else_changed_the_notes_keeps_their_note(): void
    {
        $p = $this->protocol();
        $manager = $this->manager();
        $form = Livewire::actingAs($manager)->test(ProtocolForm::class, ['protocol' => $p]);
        $other = $this->admin();
        $this->actingAs($other);
        $this->writer_()->markDone($other, $p->fresh(), now()->format('d/m/Y'));

        $this->actingAs($manager);
        $form->set('receiptEmail', 'sender@example.test')->call('sendReceipt')->assertHasNoErrors();
        $form->set('form.thema', 'Άλλο θέμα')->call('save')->assertHasNoErrors();

        $notes = (string) $p->fresh()->paratiriseis;
        $this->assertSame('Άλλο θέμα', $p->fresh()->thema);
        $this->assertStringContainsString('διεκπεραιώθηκε από', $notes, 'the other\'s note stays');
        $this->assertStringContainsString('απόδειξη παραλαβής σε sender@example.test', $notes, 'the receipt\'s note stays');
    }

    /** R10: notes typed here, then a receipt, while someone else added a note: refused once, then this user's value */
    public function test_notes_typed_before_a_receipt_while_someone_else_added_a_note_are_refused_once(): void
    {
        $p = $this->protocol();
        $manager = $this->manager();
        $form = Livewire::actingAs($manager)->test(ProtocolForm::class, ['protocol' => $p]);
        $other = $this->admin();
        $this->actingAs($other);
        $this->writer_()->markDone($other, $p->fresh(), now()->format('d/m/Y'));

        $this->actingAs($manager);
        $form->set('form.paratiriseis', 'Αρχική σημείωση, δική μου')
            ->set('receiptEmail', 'sender@example.test')->call('sendReceipt')->assertHasNoErrors()
            ->call('save')->assertHasErrors('paratiriseis');
        $this->assertStringContainsString('διεκπεραιώθηκε από', $p->fresh()->paratiriseis, 'nothing saved');

        $form->call('save')->assertHasNoErrors();
        $this->assertStringStartsWith('Αρχική σημείωση, δική μου, ', $p->fresh()->paratiriseis, 'saved again: this user\'s value');
    }

    /** R10: without anyone else, notes typed before a receipt are saved with the receipt's note, no refusal */
    public function test_notes_typed_before_a_receipt_are_saved_with_its_note(): void
    {
        $p = $this->protocol();
        $manager = $this->manager();
        $form = Livewire::actingAs($manager)->test(ProtocolForm::class, ['protocol' => $p]);
        $form->set('form.paratiriseis', 'Αρχική σημείωση, δική μου')
            ->set('receiptEmail', 'sender@example.test')->call('sendReceipt')->assertHasNoErrors()
            ->call('save')->assertHasNoErrors();

        $notes = (string) $p->fresh()->paratiriseis;
        $this->assertStringStartsWith('Αρχική σημείωση, δική μου, ', $notes);
        $this->assertStringContainsString('απόδειξη παραλαβής σε sender@example.test', $notes);
    }

    /**
     * Z33 review (R11): the refusal said the first 150 characters of the value now; what others add to Παρατηρήσεις is
     * appended at the end, so the part the user had not seen was cut off. It shows what was added.
     */
    public function test_the_refusal_shows_what_was_added_at_the_end_of_long_notes(): void
    {
        $long = str_repeat('Παλιά σημείωση για το έγγραφο. ', 10);   // 310 characters
        $p = $this->protocol(['paratiriseis' => $long]);
        $manager = $this->manager();
        $form = Livewire::actingAs($manager)->test(ProtocolForm::class, ['protocol' => $p]);
        $other = $this->admin();
        $this->actingAs($other);
        $this->writer_()->markDone($other, $p->fresh(), now()->format('d/m/Y'));

        $this->actingAs($manager);
        $form->set('form.paratiriseis', $long . ' δική μου')->call('save')->assertHasErrors('paratiriseis');
        $message = $form->errors()->first('paratiriseis');
        $this->assertStringContainsString('διεκπεραιώθηκε από ' . $other->name, $message, 'the note added is shown');
        $this->assertLessThan(400, mb_strlen($message), 'not the whole value');
    }

    /** R11: a long value changed in its middle shows that part */
    public function test_the_refusal_shows_a_long_value_changed_in_the_middle_around_the_change(): void
    {
        $start = str_repeat('α', 200);
        $end = str_repeat('ω', 200);
        $p = $this->protocol(['thema' => $start . ' μέση ' . $end]);
        $manager = $this->manager();
        $form = Livewire::actingAs($manager)->test(ProtocolForm::class, ['protocol' => $p]);
        $this->saveProtocol($this->admin(), ['protocolnum' => 120, 'thema' => $start . ' ΑΛΛΑΓΗ ' . $end, 'fakelos' => 'Φ.1',
            'paratiriseis' => 'Αρχική σημείωση'], $p->fresh());

        $this->actingAs($manager);
        $form->set('form.thema', $start . ' μέση ' . $end . ' και δικό μου')->call('save')->assertHasErrors('thema');
        $this->assertStringContainsString('ΑΛΛΑΓΗ', $form->errors()->first('thema'));
    }

    /**
     * Z33 review (R12): the form kept a second copy of every field ($loaded), sent back with every request; Livewire
     * refuses a request over 1 MB, so long notes stopped the form at half the length they did before. It keeps a
     * fingerprint of each field instead.
     */
    public function test_long_notes_do_not_stop_the_form(): void
    {
        $long = trim(str_repeat('Σημείωση με ελληνικά γράμματα. ', 3300));   // 102,000 characters
        $p = $this->protocol(['paratiriseis' => $long]);
        $manager = $this->manager();
        $form = Livewire::actingAs($manager)->test(ProtocolForm::class, ['protocol' => $p]);
        // the request the browser sends: the snapshot as a JSON string inside the JSON body (Livewire's tests post a
        // form instead, so its size guard never runs here)
        $request = json_encode(['components' => [['snapshot' => json_encode($form->snapshot), 'updates' => [], 'calls' => []]]]);
        $this->assertLessThan(config('livewire.payload.max_size'), strlen($request), 'the notes are in the request once');

        $form->set('form.keywords', 'λέξη')->call('save')->assertHasNoErrors();
        $this->assertSame('λέξη', $p->fresh()->keywords);
        $this->assertSame($long, $p->fresh()->paratiriseis);
    }

    /**
     * Z49 (Codex review R02): the merge read the protocol before the numbering lock. Two saves at the same moment both
     * worked against the row as it was before either: the second's assignments, computed then, removed the one the first
     * had just added. Here the second save gets the model as its request read it, before the first save committed.
     */
    private function readBy(Protocol $p, array $changes): array
    {
        $stale = Protocol::findOrFail($p->id);
        $stale->load('assignments');
        $values = ProtocolWriter::formValues($stale);

        return [$stale, $changes + $values + ['protocolnum_proposed' => ''], $this->writer_()->fingerprints($values)];
    }

    public function test_an_assignment_committed_between_the_merge_and_the_lock_is_not_removed(): void
    {
        [$first, $added] = [$this->writer(), $this->writer()];
        $p = $this->protocol();
        $p->diekperaiosi = "d{$first->id}";
        $p->save();
        $manager = $this->manager();
        [$stale, $input, $loaded] = $this->readBy($p, ['keywords' => 'μισθοδοσία']);

        $assigner = $this->assigner();
        $this->writer_()->assign($assigner, $p->fresh(), ["d{$first->id}", "d{$added->id}"], null);   // commits first

        $this->actingAs($manager);
        $this->writer_()->update($manager, $stale, $input, [], $loaded);

        $p->refresh();
        $this->assertSame('μισθοδοσία', $p->keywords);
        $this->assertEqualsCanonicalizing(["d{$first->id}", "d{$added->id}"],
            $p->assignments->map(fn ($a) => $a->type.$a->user_id)->all(), 'the assignment made meanwhile stays');
    }

    public function test_different_fields_changed_by_two_saves_at_once_both_stay(): void
    {
        $p = $this->protocol();
        [$admin, $manager] = [$this->admin(), $this->manager()];
        [$staleA, $inputA, $loadedA] = $this->readBy($p, ['thema' => 'Θέμα του πρώτου']);
        [$staleB, $inputB, $loadedB] = $this->readBy($p, ['keywords' => 'λέξη του δεύτερου']);

        $this->actingAs($admin);
        $this->writer_()->update($admin, $staleA, $inputA, [], $loadedA);
        $this->actingAs($manager);
        $this->writer_()->update($manager, $staleB, $inputB, [], $loadedB);

        $p->refresh();
        $this->assertSame('Θέμα του πρώτου', $p->thema);
        $this->assertSame('λέξη του δεύτερου', $p->keywords);
    }

    public function test_the_same_field_changed_differently_by_two_saves_at_once_is_refused_for_the_second(): void
    {
        $p = $this->protocol();
        [$admin, $manager] = [$this->admin(), $this->manager()];
        [$staleA, $inputA, $loadedA] = $this->readBy($p, ['thema' => 'Θέμα του πρώτου']);
        [$staleB, $inputB, $loadedB] = $this->readBy($p, ['thema' => 'Θέμα του δεύτερου']);

        $this->actingAs($admin);
        $this->writer_()->update($admin, $staleA, $inputA, [], $loadedA);
        $this->actingAs($manager);
        try {
            $this->writer_()->update($manager, $staleB, $inputB, [], $loadedB);
            $this->fail('the second save was not refused');
        } catch (\App\Services\Protocols\ProtocolChanged $e) {
            $this->assertArrayHasKey('thema', $e->errors());
        }
        $this->assertSame('Θέμα του πρώτου', $p->fresh()->thema, 'the first one\'s value stays');
    }

    public function test_a_save_by_someone_who_cannot_assign_keeps_an_assignment_made_meanwhile(): void
    {
        [$first, $added] = [$this->writer(), $this->writer()];
        $p = $this->protocol();
        $p->diekperaiosi = "d{$first->id}";
        $p->save();
        $stale = Protocol::findOrFail($p->id);
        $stale->load('assignments');
        $this->writer_()->assign($this->assigner(), $p->fresh(), ["d{$first->id}", "d{$added->id}"], null);

        // a script's save without the form's starting point (no merge): it writes what it posts, but the assignments
        // of someone who may not change them are the ones the protocol holds at the save
        $writer = $this->writer();
        $p->forceFill(['user_id' => $writer->id])->saveQuietly();
        $stale->forceFill(['user_id' => $writer->id])->syncOriginal();
        $this->actingAs($writer);
        $this->writer_()->update($writer, $stale, ProtocolWriter::formValues($stale) + ['protocolnum_proposed' => '', 'keywords' => 'κάτι']);

        $this->assertEqualsCanonicalizing(["d{$first->id}", "d{$added->id}"],
            $p->fresh()->assignments->map(fn ($a) => $a->type.$a->user_id)->all());
    }
}

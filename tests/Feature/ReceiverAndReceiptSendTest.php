<?php

namespace Tests\Feature;

use App\Livewire\ProtocolForm;
use App\Models\Protocol;
use Livewire\Livewire;

/**
 * R7b (owner, 2026-12-04): «Παραλήπτης» starts as the full name of the user who registers the protocol (new, a copy,
 * from the inbox or a dropped .eml); and «Αποστολή» of the receipt by e-mail sends what the form shows: with changes not
 * saved the page asks, saves them (saveAndSendReceipt) and then sends the receipt.
 */
class ReceiverAndReceiptSendTest extends FeatureTestCase
{
    public function test_a_new_protocol_starts_with_the_user_as_receiver(): void
    {
        $writer = $this->writer();
        $writer->update(['name' => 'Μαρία Παπαδοπούλου']);

        Livewire::actingAs($writer)->test(ProtocolForm::class)
            ->assertSet('form.in_paraliptis', 'Μαρία Παπαδοπούλου')
            ->set('form.thema', 'Ένα εξερχόμενο')->call('save')->assertHasNoErrors();
        $this->assertSame('Μαρία Παπαδοπούλου', Protocol::firstOrFail()->in_paraliptis, 'saved with the rest; the user may change it');
    }

    public function test_a_copy_is_received_by_the_user_who_makes_it(): void
    {
        $writer = $this->writer();
        $writer->update(['name' => 'Νίκος Γεωργίου']);
        $p = Protocol::factory()->number(3)->incoming()->create(['in_paraliptis' => 'Άλλος Συνάδελφος']);

        Livewire::actingAs($writer)->test(ProtocolForm::class, ['protocol' => $p, 'copy' => true])
            ->assertSet('form.in_paraliptis', 'Νίκος Γεωργίου');
    }

    public function test_an_existing_protocol_keeps_its_receiver(): void
    {
        $p = Protocol::factory()->number(3)->incoming()->create(['in_paraliptis' => 'Άλλος Συνάδελφος']);

        Livewire::actingAs($this->admin())->test(ProtocolForm::class, ['protocol' => $p])
            ->assertSet('form.in_paraliptis', 'Άλλος Συνάδελφος');
    }

    public function test_the_receipt_is_sent_with_the_changes_saved_first(): void
    {
        $writer = $this->writer();
        $p = Protocol::factory()->number(42)->incoming()->create(['user_id' => $writer->id, 'thema' => 'Παλιό θέμα',
            'in_paraliptis' => 'Παλιός παραλήπτης']);

        Livewire::actingAs($writer)->test(ProtocolForm::class, ['protocol' => $p])
            ->set('form.thema', 'Νέο θέμα')->set('form.in_paraliptis', 'Νέα παραλήπτρια')
            ->set('receiptEmail', 'sender@example.test')->call('saveAndSendReceipt')
            ->assertHasNoErrors()->assertRedirect(url("/home/{$p->id}"));

        $p->refresh();
        $this->assertSame('Νέο θέμα', $p->thema);
        $this->assertStringContainsString('απόδειξη παραλαβής σε sender@example.test', $p->paratiriseis);
        $this->assertCount(1, $this->sentMails());
        $html = (string) $this->sentMails()->first()->getOriginalMessage()->getHtmlBody();
        $this->assertStringContainsString('Νέο θέμα', $html, 'the receipt shows what the form showed');
        $this->assertStringContainsString('Νέα παραλήπτρια', $html);
        $this->assertStringNotContainsString('Παλιό θέμα', $html);
        $notice = session('notification')['message'];
        $this->assertStringContainsString('Οι αλλαγές αποθηκεύτηκαν.', $notice);
        $this->assertStringContainsString('Στάλθηκε η απόδειξη: ', $notice);
    }

    public function test_a_wrong_address_saves_nothing(): void
    {
        $writer = $this->writer();
        $p = Protocol::factory()->number(42)->create(['user_id' => $writer->id, 'thema' => 'Παλιό θέμα']);

        Livewire::actingAs($writer)->test(ProtocolForm::class, ['protocol' => $p])
            ->set('form.thema', 'Νέο θέμα')->set('receiptEmail', 'λάθος')->call('saveAndSendReceipt')
            ->assertHasErrors('receipt_email')->assertNoRedirect();
        $this->assertSame('Παλιό θέμα', $p->fresh()->thema);
        $this->assertCount(0, $this->sentMails());
    }

    public function test_a_refused_save_sends_nothing(): void
    {
        $writer = $this->writer();
        $p = Protocol::factory()->number(42)->create(['user_id' => $writer->id, 'thema' => 'Παλιό θέμα']);

        Livewire::actingAs($writer)->test(ProtocolForm::class, ['protocol' => $p])
            ->set('form.in_num', '12/3')->set('receiptEmail', 'sender@example.test')->call('saveAndSendReceipt')
            ->assertHasErrors('in_date')->assertNoRedirect();
        $this->assertCount(0, $this->sentMails());
        $this->assertNull($p->fresh()->in_num);
    }

    public function test_who_may_not_change_it_cannot_save_it_through_the_receipt(): void
    {
        $p = Protocol::factory()->number(42)->create(['thema' => 'Παλιό θέμα']);   // another user's

        Livewire::actingAs($this->writer())->test(ProtocolForm::class, ['protocol' => $p])
            ->set('form.thema', 'Νέο θέμα')->set('receiptEmail', 'sender@example.test')->call('saveAndSendReceipt')
            ->assertDispatched('toast', type: 'error')->assertNoRedirect();
        $this->assertSame('Παλιό θέμα', $p->fresh()->thema);
        $this->assertCount(0, $this->sentMails());
    }

    /**
     * Codex review on #272: the receiver filled in by itself must not make an outgoing-only protocol count as incoming +
     * outgoing, which locks its head fields once the first edit window has passed (the legacy rule in ProtocolAccess).
     */
    public function test_the_automatic_receiver_keeps_an_outgoing_protocol_editable(): void
    {
        $this->setting('allowWriterUpdateProtocolTimeInMinutes', 10);
        $writer = $this->writer();
        $p = Protocol::factory()->number(5)->create(['user_id' => $writer->id, 'in_paraliptis' => $writer->name,
            'out_to' => 'Διεύθυνση', 'out_date' => '2026-12-04']);
        \Illuminate\Support\Facades\DB::table('protocols')->where('id', $p->id)->update(['created_at' => now()->subHour(), 'updated_at' => now()->subMinutes(2)]);

        $access = \App\Services\Protocols\ProtocolAccess::for($writer, $p->fresh());
        $this->assertTrue($access->canSave);
        $this->assertTrue($access->head, 'subject and folder stay editable, as for any outgoing-only protocol');
        $this->assertFalse($access->in);

        $p->update(['in_num' => '12/3']);   // a real incoming part: both, head locked as before
        $this->assertFalse(\App\Services\Protocols\ProtocolAccess::for($writer, $p->fresh())->head);
    }
}

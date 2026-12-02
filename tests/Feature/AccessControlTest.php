<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\Protocol;
use App\Models\User;

/** S02: every route that reads or changes a protocol / attachment goes through ProtocolPolicy. */
class AccessControlTest extends FeatureTestCase
{
    private User $writer;
    private Protocol $foreign;   // not created by / assigned to $writer
    private Protocol $mine;      // assigned to $writer for διεκπεραίωση

    protected function setUp(): void
    {
        parent::setUp();
        $this->setting('limitProtocolAccessList', 1);
        $this->writer = $this->writer();
        $this->foreign = Protocol::factory()->number(1)->create(['thema' => 'Ξένο απόρρητο θέμα']);
        $this->mine = Protocol::factory()->number(2)->assignedTo($this->writer)->create(['thema' => 'Δικό μου θέμα', 'fakelos' => 'Φ.1']);   // R1t: completed needs a folder
    }

    public function test_copy_as_new_no_longer_bypasses_the_limit(): void
    {
        $this->actingAs($this->writer)->get("/home/{$this->foreign->id}/1")->assertNotFound();
        $this->actingAs($this->writer)->get("/home/{$this->mine->id}/1")->assertOk()->assertSee('Δικό μου θέμα');
    }

    public function test_receipt_respects_the_limit(): void
    {
        $this->actingAs($this->writer)->get("/receipt/{$this->foreign->id}")->assertNotFound();
        $this->actingAs($this->writer)->get("/receipt/{$this->mine->id}")->assertOk();
    }

    public function test_update_of_hidden_protocol_is_forbidden(): void
    {
        $this->assertSaveForbidden(fn () => $this->saveProtocol($this->writer, ['protocolnum' => 1, 'thema' => 'αλλοιωμένο'], $this->foreign));

        $this->assertSame('Ξένο απόρρητο θέμα', $this->foreign->fresh()->thema);
    }

    public function test_writer_update_follows_allow_writer_update_setting(): void
    {
        $this->setting('limitProtocolAccessList', 0);
        $own = Protocol::factory()->number(3)->create(['user_id' => $this->writer->id]);
        $save = fn (Protocol $p) => $this->saveProtocol($this->writer, ['protocolnum' => $p->protocolnum, 'etos' => $p->etos,
            'protocoldate' => $p->dateOf('protocoldate')->format('d/m/Y'), 'thema' => 'νέο'], $p->fresh());

        $this->setting('allowWriterUpdateProtocol', 0);   // ΚΑΝΕΙΣ
        $this->assertSaveForbidden(fn () => $save($own));

        $this->setting('allowWriterUpdateProtocol', 1);   // ΕΝΑΣ: only own
        $this->assertSaveForbidden(fn () => $save($this->foreign));
        $save($own);
        $this->assertSame('νέο', $own->fresh()->thema);

        $this->setting('allowWriterUpdateProtocol', 2);   // ΟΛΟΙ
        $save($this->foreign);
        $this->assertSame('νέο', $this->foreign->fresh()->thema);
    }

    /** Review finding on S02: the form lets the assignee save the outgoing reply on someone else's protocol */
    public function test_writer_assigned_for_diekperaiosi_can_save_even_when_not_the_creator(): void
    {
        $this->setting('allowWriterUpdateProtocol', 1);   // ΕΝΑΣ (default): normally only own entries
        $p = $this->mine;                                  // created by someone else, assigned d to $this->writer

        $this->saveProtocol($this->writer, [
            'protocolnum' => $p->protocolnum, 'etos' => $p->etos,
            'protocoldate' => $p->dateOf('protocoldate')->format('d/m/Y'),
            'thema' => $p->thema, 'out_date' => now()->format('d/m/Y'), 'out_to' => 'Διεύθυνση', 'out_perilipsi' => 'Απάντηση',
            'diekp_date' => now()->format('d/m/Y'),   // the form asks for it (R1a: the server too)
        ], $p);

        $this->assertSame('Απάντηση', $p->fresh()->out_perilipsi);
    }

    public function test_protocol_without_subject_is_editable_by_writers(): void
    {
        $this->setting('limitProtocolAccessList', 0);
        $this->setting('allowWriterUpdateProtocol', 1);
        $blank = Protocol::factory()->number(9)->create(['thema' => null]);

        $this->saveProtocol($this->writer, [
            'protocolnum' => 9, 'etos' => $blank->etos,
            'protocoldate' => $blank->dateOf('protocoldate')->format('d/m/Y'), 'thema' => 'Συμπληρώθηκε',
        ], $blank);

        $this->assertSame('Συμπληρώθηκε', $blank->fresh()->thema);
    }

    public function test_attachment_delete_requires_update_permission(): void
    {
        $a = Attachment::factory()->withFile()->create(['protocol_id' => $this->foreign->id]);

        // R1b: an action of the form (was GET /attach/del); the protocol is hidden, so the form doesn't even open
        \Livewire\Livewire::actingAs($this->writer)->test(\App\Livewire\ProtocolForm::class, ['protocol' => $this->foreign])->assertNotFound();
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        try {
            app(\App\Services\Protocols\ProtocolWriter::class)->removeAttachment($this->writer, $a);
        } finally {
            $this->assertNotNull(Attachment::find($a->id));
        }
    }

    public function test_only_admin_and_assigner_can_assign(): void
    {
        $this->setting('limitProtocolAccessList', 0);
        // R1b: "Ανάθεση" of the form (was POST /anathesiSe)
        $assign = fn ($user) => \Livewire\Livewire::actingAs($user)->test(\App\Livewire\ProtocolForm::class, ['protocol' => $this->foreign])
            ->set('handle', [(string) $this->writer->id])->call('assignOnly');

        $assign($this->writer)->assertForbidden();
        $assign($this->reader())->assertForbidden();
        $this->assertSame('', $this->foreign->fresh()->diekperaiosi);
        $assign($this->assigner())->assertRedirect();

        $this->assertSame('d' . $this->writer->id, $this->foreign->fresh()->diekperaiosi);
    }

    public function test_mark_done_requires_assignment_or_role(): void
    {
        $this->setting('limitProtocolAccessList', 0);
        $reader = $this->reader();
        // R1b: "Διεκπεραιώθηκε" of the form (was POST /setDiekpDate)
        $done = fn ($user, Protocol $p) => \Livewire\Livewire::actingAs($user)->test(\App\Livewire\ProtocolForm::class, ['protocol' => $p])->call('markDone');

        $done($reader, $this->foreign)->assertForbidden();
        $this->assertNull($this->foreign->fresh()->diekp_date);

        $done($this->writer, $this->mine)->assertRedirect();
        $this->assertNotNull($this->mine->fresh()->diekp_date);
    }

    public function test_print_endpoints_respect_the_limit(): void
    {
        $this->actingAs($this->writer)->post('/printed', ['etosForMany' => now()->year])
            ->assertRedirect();
        $this->actingAs($this->writer)->post('/printedAttachments', ['etosForMany' => now()->year])
            ->assertRedirect();
    }

    /**
     * Z01c: the old forms' autocomplete (/getValues, jQuery) is gone; the new form's suggestions (App\Support\Suggestions)
     * show only what the user may see: GlobalSearchTest::test_suggestions_are_few_marked_escaped_and_only_what_the_user_may_see.
     */
    public function test_the_old_autocomplete_is_gone(): void
    {
        $this->actingAs($this->writer)->get('/getValues/' . urlencode('θέμα') . '/thema/thema/themaList/0')->assertNotFound();
        $this->actingAs($this->writer)->get('/getValues/thema/thema/themaList/0?term=' . urlencode('Δικό'))->assertNotFound();
    }

    public function test_admin_and_unlimited_users_keep_full_access(): void
    {
        $this->actingAs($this->admin())->get("/home/{$this->foreign->id}")->assertOk();

        $this->setting('limitProtocolAccessList', 0);
        $this->actingAs($this->writer)->get("/home/{$this->foreign->id}")->assertOk();
    }
}

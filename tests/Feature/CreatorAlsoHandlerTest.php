<?php

namespace Tests\Feature;

use App\Livewire\ProtocolForm;
use App\Models\FolderAssignment;
use App\Models\Keepvalue;
use App\Models\Protocol;
use App\Models\User;
use App\Services\Protocols\ProtocolAccess;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/**
 * S07 (owner, 2026-12-04): «I should be able to fully edit the protocol that I created, even if it wasn't assigned to
 * me». Being assigned for διεκπεραίωση only adds the outgoing part and the done date; it never takes away what the user
 * may change anyway (the protocol they registered, or every protocol when allowWriterUpdateProtocol is 2). Before S07 the
 * handler's rule ran last and locked the head and the incoming part even for the creator.
 */
class CreatorAlsoHandlerTest extends FeatureTestCase
{
    private function flags(ProtocolAccess $a): array
    {
        return ['canSave' => $a->canSave, 'head' => $a->head, 'in' => $a->in, 'out' => $a->out, 'doneDate' => $a->doneDate];
    }

    private const ALL = ['canSave' => true, 'head' => true, 'in' => true, 'out' => true, 'doneDate' => true];
    private const OUT_ONLY = ['canSave' => true, 'head' => false, 'in' => false, 'out' => true, 'doneDate' => true];

    private function ownAssigned(User $writer, array $attrs = []): Protocol
    {
        return Protocol::factory()->number(1)->assignedTo($writer)
            ->create(['user_id' => $writer->id, 'thema' => 'Αρχικό θέμα', 'fakelos' => 'Φ.1'] + $attrs);
    }

    private function age(Protocol $p, string $ago): Protocol
    {
        DB::table('protocols')->where('id', $p->id)->update(['created_at' => now()->sub($ago), 'updated_at' => now()->sub($ago)]);

        return $p->fresh();
    }

    public function test_the_creator_assigned_for_diekperaiosi_edits_the_whole_protocol(): void
    {
        $this->setting('allowWriterUpdateProtocol', 1);
        $this->setting('allowWriterUpdateProtocolTimeInMinutes', 0);
        $writer = $this->writer();
        $p = $this->ownAssigned($writer);

        $this->assertSame(self::ALL, $this->flags(ProtocolAccess::for($writer, $p)));

        // the server keeps the head too (it was dropped before S07), with the outgoing part
        $this->saveProtocol($writer, ['protocolnum' => 1, 'etos' => $p->etos, 'protocoldate' => $p->protocoldate->format('d/m/Y'),
            'fakelos' => 'Φ.2', 'thema' => 'Νέο θέμα', 'out_date' => now()->format('d/m/Y'), 'out_to' => 'Σχολείο', 'out_perilipsi' => 'Απάντηση', 'diekp_date' => now()->format('d/m/Y')], $p);
        $p->refresh();
        $this->assertSame(['Φ.2', 'Νέο θέμα', 'Σχολείο'], [$p->fakelos, $p->thema, $p->out_to]);
    }

    public function test_the_form_opens_its_fields_to_the_creator_assigned(): void
    {
        $this->setting('allowWriterUpdateProtocol', 1);
        $this->setting('allowWriterUpdateProtocolTimeInMinutes', 0);
        $writer = $this->writer();
        $p = $this->ownAssigned($writer);

        Livewire::actingAs($writer)->test(ProtocolForm::class, ['protocol' => $p])
            ->set('form.thema', 'Από τη φόρμα')->call('save')->assertHasNoErrors();
        $this->assertSame('Από τη φόρμα', $p->fresh()->thema);
    }

    public function test_a_folder_that_assigns_its_protocols_to_the_creator(): void
    {
        // the owner's case: the folder's automatic assignment gives the new protocol to the writer who registers it
        $this->setting('allowWriterUpdateProtocol', 1);
        $this->setting('allowWriterUpdateProtocolTimeInMinutes', 0);
        $writer = $this->writer();
        $folder = Keepvalue::firstOrCreate(['fakelos' => 'Φ.12']);
        FolderAssignment::create(['keepvalue_id' => $folder->id, 'user_id' => $writer->id, 'type' => 'd']);

        $this->saveProtocol($writer, ['fakelos' => 'Φ.12', 'thema' => 'Εκκρεμότητα']);
        $p = Protocol::where('thema', 'Εκκρεμότητα')->firstOrFail();
        $this->assertSame([(int) $writer->id], array_map('intval', $p->assignments->where('type', 'd')->pluck('user_id')->all()));

        $this->assertSame(self::ALL, $this->flags(ProtocolAccess::for($writer, $p)));
    }

    public function test_the_time_limit_still_closes_the_head_but_not_the_handlers_part(): void
    {
        $this->setting('allowWriterUpdateProtocol', 1);
        $this->setting('allowWriterUpdateProtocolTimeInMinutes', 30);
        $this->setting('allowWriterUpdateProtocolTimeUnit', 'minutes');
        $writer = $this->writer();

        $fresh = $this->age($this->ownAssigned($writer), '5 minutes');
        $access = ProtocolAccess::for($writer, $fresh);
        $this->assertSame(self::ALL, $this->flags($access), 'within the limit: everything');
        $this->assertGreaterThan(0, $access->secondsLeft, 'the countdown of the head stays');

        $late = $this->age($fresh, '2 hours');
        $access = ProtocolAccess::for($writer, $late);
        $this->assertSame(self::OUT_ONLY, $this->flags($access), 'after it: what any handler may change');
        $this->assertSame(0, $access->secondsLeft);
    }

    public function test_nobody_may_edit_leaves_only_the_handlers_part(): void
    {
        $this->setting('allowWriterUpdateProtocol', 0);
        $this->setting('allowWriterUpdateProtocolTimeInMinutes', 0);
        $writer = $this->writer();

        $this->assertSame(self::OUT_ONLY, $this->flags(ProtocolAccess::for($writer, $this->ownAssigned($writer))));
    }

    public function test_with_all_writers_allowed_the_handler_keeps_the_head(): void
    {
        $this->setting('allowWriterUpdateProtocol', 2);
        $this->setting('allowWriterUpdateProtocolTimeInMinutes', 0);
        [$creator, $handler] = [$this->writer(), $this->writer()];
        $p = Protocol::factory()->number(1)->assignedTo($handler)->create(['user_id' => $creator->id, 'thema' => 'Θέμα', 'fakelos' => 'Φ.1']);

        $this->assertSame(self::ALL, $this->flags(ProtocolAccess::for($handler, $p)), 'the assignment does not take away what every writer may do');
    }

    public function test_a_handler_who_did_not_register_it_still_has_only_the_outgoing_part(): void
    {
        $this->setting('allowWriterUpdateProtocol', 1);
        $this->setting('allowWriterUpdateProtocolTimeInMinutes', 0);
        [$creator, $handler] = [$this->writer(), $this->writer()];
        $p = Protocol::factory()->number(1)->assignedTo($handler)->create(['user_id' => $creator->id, 'thema' => 'Θέμα', 'fakelos' => 'Φ.1']);

        $access = ProtocolAccess::for($handler, $p);
        $this->assertSame(self::OUT_ONLY, $this->flags($access));
        $this->assertSame('edit', $access->tone);
        // the server keeps the outgoing part and leaves the head as it was
        $this->saveProtocol($handler, ['protocolnum' => 1, 'etos' => $p->etos, 'protocoldate' => $p->protocoldate->format('d/m/Y'),
            'fakelos' => 'Φ.1', 'thema' => 'Άλλο', 'out_date' => now()->format('d/m/Y'), 'out_to' => 'Δήμος', 'out_perilipsi' => 'Απάντηση', 'diekp_date' => now()->format('d/m/Y')], $p);
        $this->assertSame(['Θέμα', 'Δήμος'], [$p->fresh()->thema, $p->fresh()->out_to]);
    }
}

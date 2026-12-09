<?php

namespace Tests\Feature;

use App\Models\AuditEntry;
use App\Models\Protocol;
use App\Models\ProtocolAssignment;
use App\Services\Audit\AuditLog;
use App\Services\Audit\AuditPresenter;
use App\Services\Protocols\ProtocolAccess;

/**
 * Z34: what the simulated working days of the five roles found (e2e/tests/z34-*.spec.js): the protocol page's
 * «Τελευταία αλλαγή», a reader's done date, and two of Ιστορικό ενεργειών's labels.
 */
class RoleDayFindingsTest extends FeatureTestCase
{
    public function test_last_change_names_who_changed_it_last_not_who_registered_it(): void
    {
        $registrant = $this->assigner();
        $editor = $this->writer();
        $p = Protocol::factory()->create(['user_id' => $registrant->id]);
        $admin = $this->admin();

        // no entry in the history (older than it, or cleaned up): the time, and who registered it, said as such
        $html = $this->actingAs($admin)->get('/home/'.$p->id)->assertOk()->getContent();
        $this->assertStringContainsString('Καταχώριση: '.e($registrant->name), $html);
        $this->assertStringNotContainsString('Τελευταία αλλαγή: '.e($registrant->name), $html);

        AuditLog::protocol('updated', $p, [], $editor);
        AuditLog::record('login', 'user', $admin->id, null, null, [], $admin);   // not about the protocol
        $html = $this->actingAs($admin)->get('/home/'.$p->id)->assertOk()->getContent();
        $this->assertStringContainsString('Τελευταία αλλαγή: '.e($editor->name), $html);
        $this->assertStringNotContainsString('Καταχώριση: ', $html);
    }

    public function test_a_reader_assigned_to_handle_it_sets_the_done_date_once_then_it_is_read_only(): void
    {
        $reader = $this->reader();
        $p = Protocol::factory()->create();
        ProtocolAssignment::create(['protocol_id' => $p->id, 'user_id' => $reader->id, 'type' => 'd']);

        $before = ProtocolAccess::for($reader, $p->fresh());
        $this->assertTrue($before->doneDate, 'the «Διεκπεραιώθηκε» button');

        $p->forceFill(['diekp_date' => now()->toDateString()])->save();
        $after = ProtocolAccess::for($reader, $p->fresh());
        $this->assertFalse($after->doneDate, 'no field left open that nothing can save');
        $this->assertSame(0, $after->secondsLeft, 'no «Μπορείτε να αλλάξετε…»');
    }

    public function test_the_history_names_the_done_date_and_an_assignments_protocol_by_its_number(): void
    {
        $p = Protocol::factory()->create(['protocolnum' => 4321, 'etos' => 2026]);
        $done = AuditEntry::create(['created_at' => now(), 'action' => 'updated', 'entity_type' => 'protocol',
            'entity_id' => $p->id, 'protocol_id' => $p->id, 'changes' => ['diekp_date' => [null, '2026-12-10']]]);
        $assign = AuditEntry::create(['created_at' => now(), 'action' => 'created', 'entity_type' => 'assignment',
            'entity_id' => 1, 'protocol_id' => $p->id, 'changes' => ['protocol_id' => [null, $p->id], 'type' => [null, 'd']]]);
        $gone = AuditEntry::create(['created_at' => now(), 'action' => 'created', 'entity_type' => 'assignment',
            'entity_id' => 2, 'protocol_id' => 999999, 'changes' => ['protocol_id' => [null, 999999]]]);
        AuditPresenter::fresh();

        $this->assertSame('Διεκπεραιώθηκε την', AuditPresenter::changes($done)[0][0]);
        $this->assertSame(['Πρωτόκολλο', '—', '4321/2026'], AuditPresenter::changes($assign)[0]);
        $this->assertSame('#999999', AuditPresenter::changes($gone)[0][2]);
    }
}

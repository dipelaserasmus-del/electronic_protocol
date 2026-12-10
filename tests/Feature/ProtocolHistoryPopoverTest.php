<?php

namespace Tests\Feature;

use App\Http\Controllers\ProtocolHistoryController;
use App\Models\AuditEntry;
use App\Models\Protocol;
use App\Models\User;
use App\Services\Audit\AuditLog;

/**
 * X03 (owner, 2026-12-10): the protocol's history under «Τελευταία αλλαγή», for Διαχειριστής and Υπεύθυνος
 * Πρωτοκόλλου only: a popover loaded on demand from /protocol-history/{id}, newest first, capped, the administrators'
 * link «Όλο το ιστορικό».
 */
class ProtocolHistoryPopoverTest extends FeatureTestCase
{
    private function entry(Protocol $p, string $action, array $changes, User $by, string $at): AuditEntry
    {
        return AuditEntry::create(['created_at' => $at, 'action' => $action, 'entity_type' => 'protocol', 'entity_id' => $p->id,
            'protocol_id' => $p->id, 'user_id' => $by->id, 'username' => $by->username, 'context' => ['ref' => $p->protocolnum.'/'.$p->etos],
            'changes' => $changes]);
    }

    public function test_both_allowed_roles_see_this_protocols_entries_newest_first_with_date_time_user_and_change(): void
    {
        $editor = $this->writer();
        $p = Protocol::factory()->create(['protocolnum' => 4711, 'etos' => 2026]);
        $other = Protocol::factory()->create(['protocolnum' => 4712, 'etos' => 2026]);
        $this->entry($p, 'created', ['thema' => [null, 'Πρώτο θέμα']], $editor, '2026-12-01 09:05:00');
        $this->entry($p, 'updated', ['thema' => ['Πρώτο θέμα', 'Νέο θέμα']], $editor, '2026-12-02 14:30:00');
        $this->entry($other, 'updated', ['thema' => ['Ξένο', 'Ξένο θέμα άλλου πρωτοκόλλου']], $editor, '2026-12-03 10:00:00');

        foreach ([$this->admin(), $this->manager()] as $user) {
            $html = $this->actingAs($user)->get('/protocol-history/'.$p->id)->assertOk()->getContent();
            $this->assertStringContainsString('02/12/2026 14:30', $html);
            $this->assertStringContainsString('01/12/2026 09:05', $html);
            $this->assertStringContainsString(e($editor->name), $html);
            $this->assertStringContainsString('Νέο θέμα', $html);
            $this->assertStringContainsString('Αλλαγή', $html);
            $this->assertStringContainsString('Δημιουργία', $html);
            $this->assertLessThan(strpos($html, '01/12/2026 09:05'), strpos($html, '02/12/2026 14:30'), 'newest first');
            $this->assertStringNotContainsString('Ξένο θέμα άλλου πρωτοκόλλου', $html, 'no entries of other protocols');
        }
    }

    public function test_the_other_roles_get_nothing_not_even_by_asking_the_address(): void
    {
        $p = Protocol::factory()->create();
        $this->entry($p, 'updated', ['thema' => ['α', 'β']], $this->writer(), '2026-12-02 14:30:00');
        foreach ([$this->assigner(), $this->writer(), $this->reader()] as $user) {
            $p->forceFill(['user_id' => $user->id])->save();   // even their own protocol
            $this->actingAs($user)->get('/protocol-history/'.$p->id)->assertForbidden();
            $page = $this->actingAs($user)->get('/home/'.$p->id)->assertOk()->getContent();
            $this->assertStringNotContainsString('data-protocol-history', $page, 'plain text for '.$user->username);
        }
        auth()->logout();
        $this->get('/protocol-history/'.$p->id)->assertRedirect();
    }

    public function test_the_line_opens_the_popover_only_for_the_allowed_roles(): void
    {
        $p = Protocol::factory()->create();
        AuditLog::protocol('updated', $p, [], $this->writer());
        foreach ([$this->admin(), $this->manager()] as $user) {
            $page = $this->actingAs($user)->get('/home/'.$p->id)->assertOk()->getContent();
            $this->assertStringContainsString('data-protocol-history', $page);
            $this->assertStringContainsString(url('/protocol-history/'.$p->id), $page);
        }
    }

    public function test_the_list_is_capped_and_says_how_many_more(): void
    {
        $by = $this->writer();
        $p = Protocol::factory()->create();
        $n = ProtocolHistoryController::LIMIT + 3;
        for ($i = 1; $i <= $n; $i++) {
            $this->entry($p, 'updated', ['thema' => ['x', 'Θέμα αρ. '.$i.'.']], $by, sprintf('2026-11-%02d 10:00:00', $i));
        }
        $html = $this->actingAs($this->admin())->get('/protocol-history/'.$p->id)->assertOk()->getContent();
        $this->assertSame(ProtocolHistoryController::LIMIT, substr_count($html, 'data-history-entry'));
        $this->assertStringContainsString('Θέμα αρ. '.$n.'.', $html, 'the newest kept');
        $this->assertStringNotContainsString('Θέμα αρ. 1.', $html, 'the oldest left out');
        $this->assertStringContainsString('και 4 ακόμη', $html, 'the three left out and the registration');
    }

    public function test_only_administrators_get_the_link_to_the_whole_history(): void
    {
        $p = Protocol::factory()->create(['protocolnum' => 88, 'etos' => 2026]);
        $this->entry($p, 'updated', ['thema' => ['α', 'β']], $this->writer(), '2026-12-02 14:30:00');
        $admin = $this->actingAs($this->admin())->get('/protocol-history/'.$p->id)->assertOk()->getContent();
        $this->assertStringContainsString('Όλο το ιστορικό', $admin);
        $this->assertStringContainsString(e(url('/history').'?protocol='.urlencode('88/2026')), $admin);

        $manager = $this->actingAs($this->manager())->get('/protocol-history/'.$p->id)->assertOk()->getContent();
        $this->assertStringNotContainsString('Όλο το ιστορικό', $manager);
        $this->assertStringNotContainsString('/history', $manager);
        // and the history page itself stays the administrators'
        $this->actingAs($this->manager())->get('/history')->assertForbidden();
    }

    public function test_no_entries_says_so_and_a_missing_or_trashed_protocol_is_not_found(): void
    {
        $p = Protocol::factory()->create();
        // older than the history, or its entries cleaned up after the keeping period (AuditLog::purgeExpired)
        \Illuminate\Support\Facades\DB::table('audit_log')->where('protocol_id', $p->id)->delete();
        $html = $this->actingAs($this->manager())->get('/protocol-history/'.$p->id)->assertOk()->getContent();
        $this->assertStringContainsString('Δεν υπάρχουν εγγραφές', $html);
        $this->actingAs($this->admin())->get('/protocol-history/999999999')->assertNotFound();
        $this->actingAs($this->admin())->get('/protocol-history/abc')->assertNotFound();
        $p->delete();
        $this->actingAs($this->admin())->get('/protocol-history/'.$p->id)->assertNotFound();
    }
}

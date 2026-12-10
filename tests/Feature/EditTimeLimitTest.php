<?php

namespace Tests\Feature;

use App\Livewire\SettingsPage;
use App\Models\Config;
use App\Models\Protocol;
use App\Services\Protocols\EditTimeLimit;
use App\Services\Protocols\ProtocolAccess;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/**
 * R1z (owner, 2026-12-04): «Χρονικό όριο που επιτρέπεται η τροποποίηση πρωτοκόλλου» in λεπτά, ώρες or ημέρες, as the
 * checks' period of A13: the number (allowWriterUpdateProtocolTimeInMinutes) and its unit
 * (allowWriterUpdateProtocolTimeUnit; empty = λεπτά, as before R1z).
 */
class EditTimeLimitTest extends FeatureTestCase
{
    public function test_the_number_in_its_unit_as_minutes(): void
    {
        $this->assertSame(10, EditTimeLimit::toMinutes(10, 'minutes'));
        $this->assertSame(180, EditTimeLimit::toMinutes(3, 'hours'));
        $this->assertSame(2880, EditTimeLimit::toMinutes(2, 'days'));
        $this->assertSame(10, EditTimeLimit::toMinutes(10, ''), 'no unit saved: minutes, as before R1z');
        $this->assertSame(10, EditTimeLimit::toMinutes(10, 'years'), 'a wrong unit: minutes');
        $this->assertSame(0, EditTimeLimit::toMinutes(0, 'days'), '0 = no limit, whatever the unit');
        $this->assertSame(365 * 1440, EditTimeLimit::toMinutes(400, 'days'), 'at most a year');
    }

    public function test_the_saved_setting(): void
    {
        $this->setting('allowWriterUpdateProtocolTimeInMinutes', 10);
        $this->assertSame(10, EditTimeLimit::minutes(), 'an installation from before R1z keeps its 10 minutes');
        $this->setting('allowWriterUpdateProtocolTimeUnit', 'hours');
        $this->assertSame(600, EditTimeLimit::minutes());
        $this->setting('allowWriterUpdateProtocolTimeInMinutes', '');
        $this->assertSame(0, EditTimeLimit::minutes(), 'empty = no limit');
    }

    public function test_a_writer_may_change_a_protocol_within_hours_or_days(): void
    {
        $writer = $this->writer();
        $p = Protocol::factory()->number(1)->create(['user_id' => $writer->id, 'thema' => 'Πριν']);
        DB::table('protocols')->where('id', $p->id)->update(['created_at' => now()->subHours(5), 'updated_at' => now()->subHours(5)]);
        $this->setting('allowWriterUpdateProtocol', 1);
        $this->setting('allowWriterUpdateProtocolTimeInMinutes', 4);

        $this->setting('allowWriterUpdateProtocolTimeUnit', 'hours');   // 4 hours: 5 hours ago is too late
        $this->assertSaveForbidden(fn () => $this->saveProtocol($writer, ['protocolnum' => 1, 'thema' => 'Αργά'], $p->fresh()));

        $this->setting('allowWriterUpdateProtocolTimeUnit', 'days');   // 4 days: still open, with the time left
        $access = ProtocolAccess::for($writer, $p->fresh());
        $this->assertGreaterThan(3 * 86400, $access->secondsLeft);
        $this->saveProtocol($writer, ['protocolnum' => 1, 'thema' => 'Εντός'], $p->fresh());
        $this->assertSame('Εντός', $p->fresh()->thema);
    }

    public function test_the_administrator_saves_it_with_its_limits(): void
    {
        $page = Livewire::actingAs($this->admin())->test(SettingsPage::class)->call('show', 'rights');
        $page->assertSeeHtml('id="s-allowWriterUpdateProtocolTimeUnit"')->assertSee('ώρες');
        $page->set('values.allowWriterUpdateProtocolTimeInMinutes', '3')->set('values.allowWriterUpdateProtocolTimeUnit', 'days')
            ->call('save')->assertHasNoErrors();
        $this->assertSame(['3', 'days'], [Config::getConfigValueOf('allowWriterUpdateProtocolTimeInMinutes'), Config::getConfigValueOf('allowWriterUpdateProtocolTimeUnit')]);

        $page->set('values.allowWriterUpdateProtocolTimeInMinutes', '366')->call('save')
            ->assertHasErrors('values.allowWriterUpdateProtocolTimeInMinutes')->assertSee('Έως 365 ημέρες.');
        $page->set('values.allowWriterUpdateProtocolTimeInMinutes', '8761')->set('values.allowWriterUpdateProtocolTimeUnit', 'hours')
            ->call('save')->assertSee('Έως 8760 ώρες.');
        $page->set('values.allowWriterUpdateProtocolTimeInMinutes', '8760')->call('save')->assertHasNoErrors();
        $page->set('values.allowWriterUpdateProtocolTimeUnit', 'weeks')->call('save')->assertHasErrors('values.allowWriterUpdateProtocolTimeUnit');
        $page->set('values.allowWriterUpdateProtocolTimeInMinutes', '0')->set('values.allowWriterUpdateProtocolTimeUnit', 'minutes')
            ->call('save')->assertHasNoErrors();
        $this->assertSame(['0', 'minutes'], [Config::getConfigValueOf('allowWriterUpdateProtocolTimeInMinutes'), Config::getConfigValueOf('allowWriterUpdateProtocolTimeUnit')]);
    }

    /**
     * Z33 (C34): the time limit counts from the last edit; the notes and links other actions add to a protocol are not
     * edits. A writer whose own protocol was past the limit sent a receipt to themselves (or saved another protocol that
     * names it in «Σχετικοί αριθμοί») and the whole form opened again for the limit's length, as often as they liked.
     */
    public function test_a_receipt_or_a_related_number_link_does_not_reopen_a_locked_protocol(): void
    {
        $writer = $this->writer();
        $year = (int) now()->year;
        $p = Protocol::factory()->number(300, $year)->incoming()->create(['user_id' => $writer->id, 'thema' => 'Παλιό', 'sxetiko' => null]);
        $old = now()->subDays(2)->startOfSecond();
        DB::table('protocols')->where('id', $p->id)->update(['created_at' => $old, 'updated_at' => $old]);
        $this->setting('allowWriterUpdateProtocol', 1);
        $this->setting('allowWriterUpdateProtocolTimeInMinutes', 30);
        $this->setting('saveCycleSxetiko', 1);
        $this->assertFalse(ProtocolAccess::for($writer, $p->fresh())->canSave);

        $this->actingAs($writer);
        app(\App\Services\Protocols\ProtocolWriter::class)->emailReceipt($writer, $p->fresh(), 'me@example.test');
        $this->assertStringContainsString('απόδειξη παραλαβής σε me@example.test', $p->fresh()->paratiriseis);
        $this->saveProtocol($writer, ['thema' => 'Νέο, σχετικό', 'sxetiko' => "300/$year"]);
        $this->assertSame((string) $this->newRef($year), (string) $p->fresh()->sxetiko);

        $this->assertEquals($old, $p->fresh()->updated_at, 'not an edit of the protocol');
        $this->assertFalse(ProtocolAccess::for($writer, $p->fresh())->canSave, 'still locked');
        $this->assertSaveForbidden(fn () => $this->saveProtocol($writer, ['protocolnum' => 300, 'thema' => 'Αλλαγμένο'], $p->fresh()));
    }

    private function newRef(int $year): string
    {
        return Protocol::where('thema', 'Νέο, σχετικό')->firstOrFail()->protocolnum."/$year";
    }
}

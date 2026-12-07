<?php

namespace Tests\Feature;

use App\Models\Attachment;
use Carbon\CarbonImmutable;
use Tests\Support\DetachedYearsFixture;

/**
 * AR01c: no file of a year detached to ΑΡΙΑΔΝΗ is served, to anyone: the administrators' fallback for an attachment
 * whose protocol is not found (Protocol's scope hides it) never applies to it.
 */
class DetachedYearsRoutesTest extends FeatureTestCase
{
    use DetachedYearsFixture;

    public function test_files_of_a_hidden_year_are_404_even_for_administrators(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00'));
        $y = $this->twoYears();
        $live = Attachment::where('protocol_id', $y['p19'][0]->id)->sole();
        $trashed = Attachment::onlyTrashed()->where('protocol_id', $y['p19'][1]->id)->sole();
        $ofDeleted = Attachment::onlyTrashed()->where('protocol_id', $y['deleted19'])->sole();
        $open = Attachment::where('protocol_id', $y['p25'][0]->id)->sole();
        $admin = $y['admin'];
        $this->actingAs($admin)->get('/download/'.$live->id)->assertOk();
        $this->actingAs($admin)->get('/trash/'.$ofDeleted->id.'/download')->assertOk();   // moved to trash/ with its protocol

        $this->detach(2019);

        foreach ([$live, $trashed, $ofDeleted] as $a) {
            $this->actingAs($admin)->get('/download/'.$a->id)->assertNotFound();
            $this->actingAs($admin)->get('/preview/'.$a->id)->assertNotFound();
            $this->actingAs($admin)->get('/trash/'.$a->id.'/download')->assertNotFound();
            $this->actingAs($admin)->postJson('/attachments/'.$a->id.'/stamp-place', ['place' => 'top-left'])->assertNotFound();
        }
        $this->actingAs($admin)->get('/receipt/'.$y['p19'][0]->id)->assertNotFound();
        $this->actingAs($admin)->get('/download/'.$open->id)->assertOk();
        $this->actingAs($admin)->get('/download/'.Attachment::where('savedPath', 'arxeio/no-protocol.pdf')->sole()->id)->assertOk();
    }
}

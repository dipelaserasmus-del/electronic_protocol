<?php

namespace Tests\Feature;

/**
 * Z33 (C5, C21; third security review): an address typed or crafted by hand never ends in a server error (500 and an
 * ERROR with a stack trace in the log). An id longer than PHP's integers is «not found» (404), a parameter sent as a
 * list (q[]=…) is refused or ignored like any other wrong value.
 */
class CraftedParametersTest extends FeatureTestCase
{
    private const HUGE = '99999999999999999999';   // beyond PHP_INT_MAX: an int parameter threw a TypeError

    public function test_an_id_longer_than_an_integer_is_not_found(): void
    {
        $this->actingAs($this->admin());
        foreach (['/keep/', '/trash/%s/download', '/users/', '/downloadFullBackup/', '/downloadYearArchive/', '/downloadDailyBackup/', '/preview/'] as $path) {
            $url = str_contains($path, '%s') ? sprintf($path, self::HUGE) : $path.self::HUGE;
            $this->get($url)->assertNotFound();
        }
        foreach (['/attachments/%s/stamp-place', '/fullBackupSeen/', '/yearArchiveSeen/', '/fullRestoreSeen/', '/restoreTestSeen/',
            '/fullExportSeen/', '/fileProblemsSeen/', '/detachedYearSeen/', '/dailyBackupSeen/'] as $path) {
            $url = str_contains($path, '%s') ? sprintf($path, self::HUGE) : $path.self::HUGE;
            $this->post($url, ['place' => 'left'])->assertNotFound();
        }
    }

    public function test_an_ordinary_id_still_reaches_its_page(): void
    {
        $this->actingAs($this->admin());
        $this->get('/keep/1')->assertOk();
        $this->get('/users/1')->assertOk();
        $this->get('/trash/123456789012345678/download')->assertNotFound();   // 18 digits: looked up, not there
    }

    public function test_lists_in_the_query_are_refused_or_ignored(): void
    {
        $this->actingAs($this->admin());

        $this->getJson('/search/suggest?q[]=ab')->assertOk()->assertExactJson(['items' => [], 'more' => false]);
        $this->postJson('/preferences', ['key' => ['rows'], 'value' => 20])->assertStatus(422);
        $this->get('/home?num[]=1')->assertOk();

        $this->get('/printed?etosForMany[]=2026')->assertRedirect('/print');   // nothing valid left: as for «abc»
        $this->get('/printed?etosForMany=2026&aponum[]=1&apoProtocolDate[]=1/1/2026')->assertOk()
            ->assertSee('Από αριθμό «…»')->assertSee('Από ημ/νία «…»');
        $this->get('/printedAttachments?etosForMany[]=2026')->assertRedirect('/printAttachments');
        $this->get('/printedAttachments?etosForMany=2026&eosnum[]=1')->assertOk()->assertSee('Έως αριθμό «…»');
    }
}

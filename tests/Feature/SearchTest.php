<?php

namespace Tests\Feature;

use App\Livewire\SearchPage;
use App\Models\Attachment;
use App\Models\Keepvalue;
use App\Models\Protocol;
use App\Services\Search\ProtocolSearch;
use App\Services\Search\SearchCriteria;
use App\Support\Highlight;
use Livewire\Livewire;

/** R3a: the advanced search screen (App\Livewire\SearchPage) and the search itself (App\Services\Search\ProtocolSearch). */
class SearchTest extends FeatureTestCase
{
    private function find(array $q): string
    {
        return '/find?' . http_build_query($q + ['s' => 1, 'year' => '']);
    }

    /** @return list<string> subjects found, in order */
    private function subjects(SearchCriteria $c, $user = null): array
    {
        return app(ProtocolSearch::class)->query($c, $user ?? $this->admin())->pluck('thema')->all();
    }

    private function criteria(array $props): SearchCriteria
    {
        $c = new SearchCriteria();
        foreach ($props as $k => $v) {
            $c->{$k} = $v;
        }
        return $c;
    }

    public function test_the_year_is_filled_in_with_the_current_one_and_can_be_cleared(): void
    {
        $this->setting('yearInUse', 2026);
        Protocol::factory()->number(1, 2025)->create(['thema' => 'Περσινό']);
        Protocol::factory()->number(1, 2026)->create(['thema' => 'Φετινό']);
        $reader = $this->reader();

        $this->actingAs($reader)->get('/find')->assertOk()->assertSee('value="2026"', false)->assertDontSee('id="search-results"', false);
        // Enter with only the year: that year's protocols
        $this->actingAs($reader)->get('/find?s=1&year=2026')->assertSee('Φετινό')->assertDontSee('Περσινό');
        // year cleared: every year, newest first
        $this->actingAs($reader)->get('/find?s=1&year=&t[thema]=ινο')->assertSeeTextInOrder(['Φετινό', 'Περσινό']);
    }

    /** Owner, 2026-12-03: the title says «Σύνθετη αναζήτηση»; no «Λίστα» / «Νέο» pills there (the top menu has both) */
    public function test_the_advanced_search_title_row_has_no_list_or_new_pills(): void
    {
        $html = $this->actingAs($this->admin())->get('/find')->assertOk()
            ->assertSee('<h1 class="h4 mb-0 me-auto">Σύνθετη αναζήτηση πρωτοκόλλων</h1>', false)->getContent();
        $row = substr($html, strpos($html, 'class="search-page"'));
        $row = substr($row, 0, strpos($row, 'id="search-form"'));
        $this->assertStringNotContainsString('pill-actions', $row);
        $this->assertStringNotContainsString('>Νέο<', $row);
    }

    public function test_text_fields_match_part_of_the_text_without_case_or_accents(): void
    {
        Protocol::factory()->number(1)->create(['thema' => 'ΕΚΔΡΟΜΉ ΣΤΟ ΜΟΥΣΕΊΟ', 'in_num' => 'Φ.20/12345/Δ1']);
        Protocol::factory()->number(2)->create(['thema' => 'Άλλο θέμα', 'in_num' => '999']);

        $this->assertSame(['ΕΚΔΡΟΜΉ ΣΤΟ ΜΟΥΣΕΊΟ'], $this->subjects($this->criteria(['text' => ['thema' => 'εκδρομη στο']])));
        $this->assertSame(['ΕΚΔΡΟΜΉ ΣΤΟ ΜΟΥΣΕΊΟ'], $this->subjects($this->criteria(['text' => ['in_num' => '2345']])), 'incoming number: any part');
        $this->assertSame(['ΕΚΔΡΟΜΉ ΣΤΟ ΜΟΥΣΕΊΟ'], $this->subjects($this->criteria(['text' => ['thema' => 'μουσειο']])));
        // the results mark the match in the stored spelling
        $this->actingAs($this->reader())->get($this->find(['t' => ['thema' => 'μουσειο']]))
            ->assertSee('ΕΚΔΡΟΜΉ ΣΤΟ <mark><strong>ΜΟΥΣΕΊΟ</strong></mark>', false)->assertDontSee('Άλλο θέμα');
    }

    /** R3f (owner, 2026-11-20): "=" before a value, or «Ολόκληρες λέξεις», matches it as a whole word or number. */
    public function test_whole_words_and_numbers(): void
    {
        foreach (['120', '234120', '451205', '120112', '120/3', 'Φ.20/120/Δ1', 'αρ. 120'] as $i => $in) {
            Protocol::factory()->number($i + 1)->create(['thema' => "Εισερχόμενο $in", 'in_num' => $in]);
        }
        Protocol::factory()->number(20)->create(['thema' => 'Άδεια μητρότητας', 'in_num' => '']);
        Protocol::factory()->number(21)->create(['thema' => 'ΑΔΕΙΟΥΧΟΣ εκπαιδευτικός', 'in_num' => '']);
        Protocol::factory()->number(22)->create(['thema' => 'Ειδική άδεια', 'in_num' => '']);
        $sorted = fn (array $a) => collect($a)->sort()->values()->all();
        $whole = $sorted(['Εισερχόμενο 120', 'Εισερχόμενο 120/3', 'Εισερχόμενο Φ.20/120/Δ1', 'Εισερχόμενο αρ. 120']);

        $this->assertCount(7, $this->subjects($this->criteria(['text' => ['in_num' => '120']])), 'part of the text, as before');
        $this->assertSame($whole, $sorted($this->subjects($this->criteria(['text' => ['in_num' => '=120']]))));
        $this->assertSame($whole, $sorted($this->subjects($this->criteria(['text' => ['in_num' => '= 120']]))));
        // a free word: also the protocol number 120 would count; here the subjects hold it
        $this->assertSame($whole, $sorted($this->subjects($this->criteria(['words' => ['=120']]))));
        // case, accents and final ς still ignored; a longer word is not the word
        $this->assertSame($sorted(['Άδεια μητρότητας', 'Ειδική άδεια']), $sorted($this->subjects($this->criteria(['text' => ['thema' => '=αδεια']]))));
        $this->assertSame(['ΑΔΕΙΟΥΧΟΣ εκπαιδευτικός'], $this->subjects($this->criteria(['text' => ['thema' => '=αδειουχοσ']])));
        $this->assertCount(3, $this->subjects($this->criteria(['text' => ['thema' => 'αδει']])));
        $this->assertSame([], $this->subjects($this->criteria(['text' => ['thema' => '=αδει']])));
        // a phrase, and an attachment's name
        $this->assertSame(['Άδεια μητρότητας'], $this->subjects($this->criteria(['text' => ['thema' => '=ΑΔΕΙΑ ΜΗΤΡΟΤΗΤΑΣ']])));
        $p = Protocol::where('protocolnum', 20)->firstOrFail();
        Attachment::factory()->create(['protocol_id' => $p->id, 'name' => 'αίτηση-120.pdf']);
        Attachment::factory()->create(['protocol_id' => Protocol::where('protocolnum', 21)->value('id'), 'name' => 'αίτηση1205.pdf']);
        $this->assertSame(['Άδεια μητρότητας'], $this->subjects($this->criteria(['text' => ['name' => '=120']])));

        // review of R3f: Latin accents, and accents stored as separate marks, are ignored too
        Protocol::factory()->number(30)->create(['thema' => 'Συνάντηση στο café της πλατείας']);
        Protocol::factory()->number(31)->create(['thema' => 'Cafeteria σχολείου']);
        Protocol::factory()->number(32)->create(['thema' => "Κανονική \u{03B1}\u{0301}\u{03B4}\u{03B5}\u{03B9}\u{03B1} (με χωριστό τόνο)"]);
        $this->assertSame(['Συνάντηση στο café της πλατείας'], $this->subjects($this->criteria(['text' => ['thema' => '=cafe']])));
        $this->assertSame(['Συνάντηση στο café της πλατείας'], $this->subjects($this->criteria(['text' => ['thema' => '=CAFÉ']])));
        $this->assertContains("Κανονική \u{03B1}\u{0301}\u{03B4}\u{03B5}\u{03B9}\u{03B1} (με χωριστό τόνο)", $this->subjects($this->criteria(['text' => ['thema' => '=αδεια']])));
        $this->assertContains('Άδεια μητρότητας', $this->subjects($this->criteria(['text' => ['thema' => "=\u{03B1}\u{0301}\u{03B4}\u{03B5}\u{03B9}\u{03B1}"]])), 'typed decomposed');

        // review of R3f: a separate accent mark is inside the word, not a boundary; related numbers with letters next to them
        $this->assertSame([], $this->subjects($this->criteria(['text' => ['thema' => '=δεια']])), 'not the end of ά+δεια');
        Protocol::factory()->number(40)->create(['thema' => 'Σχετικό σκέτο', 'sxetiko' => '120']);
        Protocol::factory()->number(41)->create(['thema' => 'Σχετικό με γράμμα', 'sxetiko' => 'Α120']);
        $this->assertSame(['Σχετικό σκέτο'], $this->subjects($this->criteria(['text' => ['sxetiko' => '=120']])));
        $this->assertSame(['Σχετικό με γράμμα', 'Σχετικό σκέτο'], $this->subjects($this->criteria(['text' => ['sxetiko' => '120']])), 'without =: as before');

        // typed: εισ:=120; the advanced screen's switch; the hint and the help
        $this->assertSame('=120', (new \App\Services\Search\QueryParser())->parse('εισ:=120')->text['in_num']);
        $this->actingAs($this->admin())->get('/search?q='.urlencode('εισ:=120'))->assertOk()
            ->assertSee('Εισερχόμενο 120/3')->assertDontSee('Εισερχόμενο 234120')->assertSee('<code>εισ:=120</code>', false);
        $this->actingAs($this->admin())->get($this->find(['t' => ['in_num' => '120'], 'whole' => 1]))->assertOk()
            ->assertSee('Εισερχόμενο 120/3')->assertDontSee('Εισερχόμενο 451205')->assertSee('id="s-whole"', false);
        $this->actingAs($this->admin())->get($this->find(['t' => ['in_num' => '120']]))->assertSee('Εισερχόμενο 451205');
        $this->assertSame('Εισ <mark><strong>120</strong></mark>', \App\Support\Highlight::html('Εισ 120', ['=120']));
    }

    public function test_percent_and_underscore_are_plain_characters(): void
    {
        Protocol::factory()->number(1)->create(['thema' => 'Έκπτωση 50% στα εισιτήρια']);
        Protocol::factory()->number(2)->create(['thema' => 'Έκπτωση 500 ευρώ']);
        Protocol::factory()->number(3)->create(['thema' => 'αρχείο_1']);

        $this->assertSame(['Έκπτωση 50% στα εισιτήρια'], $this->subjects($this->criteria(['text' => ['thema' => '50%']])));
        $this->assertSame(['αρχείο_1'], $this->subjects($this->criteria(['text' => ['thema' => '_']])));
    }

    public function test_folder_chosen_is_exact_typed_without_dots_or_by_its_description(): void
    {
        Keepvalue::updateOrCreate(['fakelos' => 'Φ.1'], ['describe' => 'Εγκύκλιοι Υπουργείου']);
        Keepvalue::updateOrCreate(['fakelos' => 'Φ.10'], ['describe' => 'Εκδρομές και μετακινήσεις']);
        Keepvalue::updateOrCreate(['fakelos' => 'Φ.22.1'], ['describe' => 'Προσωπικό']);
        Protocol::factory()->number(1)->create(['thema' => 'Στο Φ.1', 'fakelos' => 'Φ.1']);
        Protocol::factory()->number(2)->create(['thema' => 'Στο Φ.10', 'fakelos' => 'Φ.10']);
        Protocol::factory()->number(3)->create(['thema' => 'Στο Φ.22.1', 'fakelos' => 'Φ.22.1']);
        Protocol::factory()->number(4)->create(['thema' => 'Χωρίς', 'fakelos' => null]);
        Protocol::factory()->number(5)->create(['thema' => 'Κενός', 'fakelos' => '']);

        $this->assertSame(['Στο Φ.1'], $this->subjects($this->criteria(['folder' => 'Φ.1'])), 'Φ.1 is not Φ.10');
        $this->assertSame(['Στο Φ.1'], $this->subjects($this->criteria(['folder' => 'φ1'])), 'dots and case optional');
        $this->assertSame(['Στο Φ.22.1'], $this->subjects($this->criteria(['folder' => 'φ 22.1'])));
        // R1h (owner, 2026-11-18): the dots inside the number count: "φ11" is Φ.11 only, never Φ1.1 / Φ.1.1
        Keepvalue::updateOrCreate(['fakelos' => 'Φ.1.1'], ['describe' => 'Νόμοι']);
        Keepvalue::updateOrCreate(['fakelos' => 'Φ.11'], ['describe' => 'Άλλο']);
        Protocol::factory()->number(7)->create(['thema' => 'Στο Φ.1.1', 'fakelos' => 'Φ.1.1']);
        Protocol::factory()->number(8)->create(['thema' => 'Στο Φ.11', 'fakelos' => 'Φ.11']);
        $this->assertSame(['Στο Φ.11'], $this->subjects($this->criteria(['folder' => 'φ11'])));
        $this->assertSame(['Στο Φ.1.1'], $this->subjects($this->criteria(['folder' => 'φ1.1'])));
        $this->assertSame('Φ.1.1', ProtocolSearch::folderCode('φ1.1'));
        $this->assertSame('Φ.11', ProtocolSearch::folderCode('φ11'));
        // a number alone is the number part: "11" is Φ.11, not Φ.1.1
        $this->assertSame(['Στο Φ.11'], $this->subjects($this->criteria(['folder' => '11'])));
        $this->assertSame(['Στο Φ.10'], $this->subjects($this->criteria(['folder' => 'εκδρομες'])), 'a word of the description');
        $this->assertSame(['Κενός', 'Χωρίς'], $this->subjects($this->criteria(['folder' => SearchCriteria::NO_FOLDER])), '«Χωρίς φάκελο»');
        // a protocol's folder that is not in the folders list is still found by part of its text
        Protocol::factory()->number(6)->create(['thema' => 'Παλιός', 'fakelos' => 'ΠΑΛΙΟ-7']);
        $this->assertSame(['Παλιός'], $this->subjects($this->criteria(['folder' => 'παλιο'])));
    }

    /** D08 (owner, 2026-11-20): the old app wrote both "Φ.2" and "Φ12": the dot after Φ never counts in a search */
    public function test_a_folder_is_found_however_its_protocols_write_it(): void
    {
        Keepvalue::updateOrCreate(['fakelos' => 'Φ.812'], ['describe' => 'Δοκιμαστικός φάκελος']);
        Keepvalue::updateOrCreate(['fakelos' => 'Φ.8.12'], ['describe' => 'Άλλος']);
        Protocol::factory()->number(1)->create(['thema' => 'Με τελεία', 'fakelos' => 'Φ.812']);
        Protocol::factory()->number(2)->create(['thema' => 'Χωρίς τελεία', 'fakelos' => 'Φ812']);   // as the old app saved it
        Protocol::factory()->number(3)->create(['thema' => 'Μικρά', 'fakelos' => 'φ 812']);
        Protocol::factory()->number(4)->create(['thema' => 'Υποφάκελος', 'fakelos' => 'Φ8.12']);
        $all = ['Με τελεία', 'Μικρά', 'Χωρίς τελεία'];
        $sorted = fn (array $a) => collect($a)->sort()->values()->all();   // the set, not the order (newest first)

        foreach (['Φ.812', 'Φ812', 'φ812', 'φ.812', '812'] as $typed) {
            $this->assertSame($all, $sorted($this->subjects($this->criteria(['folder' => $typed]))), "folder «{$typed}»");
        }
        $this->assertSame($all, $sorted($this->subjects($this->criteria(['folder' => 'δοκιμαστικος']))), 'by its description');
        $this->assertSame(['Υποφάκελος'], $this->subjects($this->criteria(['folder' => 'φ8.12'])), 'the dots inside the number count');

        $find = fn (string $text) => $sorted($this->subjects((new \App\Services\Search\QueryParser())->parse($text)));
        $this->assertSame($all, $find('φάκελος:Φ812'));
        $this->assertSame($all, $find('Φ.812'), 'a free word that is a folder code');
        $this->assertSame($all, $find('φ812'));
    }

    public function test_pending_check_finds_no_folder_or_the_word_in_the_subject_within_the_dates(): void
    {
        Keepvalue::updateOrCreate(['fakelos' => 'Φ.1'], ['describe' => 'Εγκύκλιοι']);
        Protocol::factory()->number(1, 2026)->onDate('20260110')->create(['thema' => 'Χωρίς φάκελο', 'fakelos' => null]);
        Protocol::factory()->number(2, 2026)->onDate('20260115')->create(['thema' => 'Αίτηση - εκκρεμότητα', 'fakelos' => 'Φ.1']);
        Protocol::factory()->number(3, 2026)->onDate('20260120')->create(['thema' => 'ΑΔΕΙΑ ΕΚΚΡΕΜΟΤΗΤΕΣ', 'fakelos' => 'Φ.1']);
        Protocol::factory()->number(4, 2026)->onDate('20260125')->create(['thema' => 'Τακτοποιημένο', 'fakelos' => 'Φ.1']);
        Protocol::factory()->number(5, 2026)->onDate('20260301')->create(['thema' => 'Εκτός διαστήματος', 'fakelos' => null]);
        $admin = $this->admin();

        $this->actingAs($admin)->get($this->find(['pending' => 1, 'year' => 2026, 'from' => '01/01/2026', 'to' => '31/01/2026']))
            ->assertOk()->assertSee('3 εκκρεμότητες')
            ->assertSeeInOrder(['id="search-results"', 'ΑΔΕΙΑ ΕΚΚΡΕΜΟΤΗΤΕΣ', 'pending-reason">ΕΚΚΡΕΜΟΤΗΤΑ στο θέμα',
                'Αίτηση - εκκρεμότητα', 'Χωρίς φάκελο', 'pending-reason">χωρίς φάκελο'], false)
            ->assertDontSee('Τακτοποιημένο')->assertDontSee('Εκτός διαστήματος');

        // nothing pending: said clearly, with the range
        $this->actingAs($admin)->get($this->find(['pending' => 1, 'year' => 2026, 'from' => '21/01/2026', 'to' => '31/01/2026']))
            ->assertSee('id="no-pending"', false)->assertSee('Καμία εκκρεμότητα από 21/01/2026 έως 31/01/2026')
            ->assertSee('Όλα τα πρωτόκολλα έχουν φάκελο');
        // with another filter an empty result is just "nothing found", never "nothing pending"
        $this->actingAs($admin)->get($this->find(['pending' => 1, 'year' => 2026, 'from' => '21/01/2026', 't' => ['thema' => 'ζζζ']]))
            ->assertDontSee('id="no-pending"', false)->assertSee('Δεν βρέθηκε κανένα πρωτόκολλο');
    }

    public function test_pending_check_button_keeps_only_the_year_and_the_dates(): void
    {
        Protocol::factory()->number(1)->create(['thema' => 'Εκκρεμότητα', 'fakelos' => 'Φ.1']);

        Livewire::actingAs($this->admin())->test(SearchPage::class)
            ->set('text', ['thema' => 'κάτι άλλο'])->set('folder', 'Φ.9')->set('num', '77')
            ->call('pendingCheck')
            ->assertSet('pending', true)->assertSet('text', [])->assertSet('folder', '')->assertSet('num', '')
            ->assertSee('1 εκκρεμότητα');
    }

    public function test_related_numbers_are_matched_whole(): void
    {
        Protocol::factory()->number(1)->create(['thema' => 'Σχετικό με 12', 'sxetiko' => '12/2026, 40']);
        Protocol::factory()->number(2)->create(['thema' => 'Σχετικό με 112', 'sxetiko' => '112/2026']);
        Protocol::factory()->number(3)->create(['thema' => 'Σχετικό με 5/2012', 'sxetiko' => '5/2012']);
        Protocol::factory()->number(4)->create(['thema' => 'Σκέτο 12', 'sxetiko' => '12']);

        $this->assertSame(['Σκέτο 12', 'Σχετικό με 12'], $this->subjects($this->criteria(['text' => ['sxetiko' => '12']])));
        $this->assertSame(['Σχετικό με 12'], $this->subjects($this->criteria(['text' => ['sxetiko' => '12/2026']])));

        // X05: without a year it is the year searched, not the same number of another year
        Protocol::factory()->number(5)->create(['thema' => 'Σχετικό με περσινό 12', 'sxetiko' => '12/2025']);
        Protocol::factory()->number(6, 2025)->create(['thema' => 'Περσινό σκέτο 12', 'sxetiko' => '12']);
        $this->assertSame(['Σκέτο 12', 'Σχετικό με 12'], $this->subjects($this->criteria(['text' => ['sxetiko' => '12'], 'year' => 2026])));
        $this->assertSame(['Σκέτο 12', 'Σχετικό με 12'], $this->subjects($this->criteria(['text' => ['sxetiko' => '12'], 'numberYear' => 2026])));
        $this->assertCount(4, $this->subjects($this->criteria(['text' => ['sxetiko' => '12']])), 'every year asked');
        $this->assertSame(['Σχετικό με περσινό 12'], $this->subjects($this->criteria(['text' => ['sxetiko' => '12/2025']])));
    }

    public function test_empty_fields_and_attachments(): void
    {
        $withAda = Protocol::factory()->number(1)->create(['thema' => 'Με ΑΔΑ', 'keywords' => 'λέξη']);
        Attachment::factory()->create(['protocol_id' => $withAda->id, 'name' => 'Απόφαση.pdf', 'ada' => '6ΩΡΖ46ΜΤΛΗ-ΑΒΓ']);
        $noAda = Protocol::factory()->number(2)->create(['thema' => 'Χωρίς ΑΔΑ', 'keywords' => null]);
        Attachment::factory()->create(['protocol_id' => $noAda->id, 'name' => 'Έγγραφο.pdf', 'ada' => null]);
        Protocol::factory()->number(3)->create(['thema' => 'Χωρίς συνημμένο', 'keywords' => '']);

        $this->assertSame(['Με ΑΔΑ'], $this->subjects($this->criteria(['text' => ['ada' => 'μτλη']])));
        $this->assertSame(['Χωρίς ΑΔΑ'], $this->subjects($this->criteria(['text' => ['name' => 'εγγραφο']])));
        $this->assertSame(['Χωρίς ΑΔΑ'], $this->subjects($this->criteria(['empty' => ['ada']])), 'an attachment without ΑΔΑ');
        $this->assertSame(['Χωρίς συνημμένο', 'Χωρίς ΑΔΑ'], $this->subjects($this->criteria(['empty' => ['keywords']])), 'NULL and empty text');

        // review of R3a: name and ΑΔΑ must be on the same attachment
        $two = Protocol::factory()->number(4)->create(['thema' => 'Δύο συνημμένα']);
        Attachment::factory()->create(['protocol_id' => $two->id, 'name' => 'Τιμολόγιο.pdf', 'ada' => null]);
        Attachment::factory()->create(['protocol_id' => $two->id, 'name' => 'Απόφαση.pdf', 'ada' => '9ΧΥΖ46ΜΤΛΗ-ΔΕΖ']);
        $this->assertSame([], $this->subjects($this->criteria(['text' => ['name' => 'τιμολογιο', 'ada' => '9ΧΥΖ']])));
        $this->assertSame(['Δύο συνημμένα'], $this->subjects($this->criteria(['text' => ['name' => 'αποφαση', 'ada' => '9ΧΥΖ']])));
        $this->assertSame(['Δύο συνημμένα'], $this->subjects($this->criteria(['text' => ['name' => 'τιμολογιο'], 'empty' => ['ada']])));
        $this->assertSame([], $this->subjects($this->criteria(['text' => ['name' => 'αποφαση', 'ada' => '9ΧΥΖ'], 'empty' => ['ada']])));
    }

    public function test_limited_writers_only_find_their_own_or_assigned_protocols(): void
    {
        $this->setting('limitProtocolAccessList', 1);
        $writer = $this->writer();
        Protocol::factory()->number(1)->create(['thema' => 'Δικό μου', 'user_id' => $writer->id]);
        Protocol::factory()->number(2)->assignedTo($writer)->create(['thema' => 'Ανατεθειμένο σε μένα']);
        // a subject no random user name can contain (the page lists the users: «Σόλων Ξένος» made this test fail now and then)
        Protocol::factory()->number(3)->create(['thema' => 'ΑπόρρητοΆλλου42']);

        $this->assertSame(['Ανατεθειμένο σε μένα', 'Δικό μου'], $this->subjects($this->criteria(['year' => (int) date('Y')]), $writer));
        $this->actingAs($writer)->get($this->find(['year' => date('Y')]))->assertSee('Δικό μου')->assertDontSee('ΑπόρρητοΆλλου42');
    }

    public function test_no_criteria_asks_for_one_and_the_page_needs_login(): void
    {
        $this->actingAs($this->reader())->get('/find?s=1&year=')->assertOk()->assertSee('Συμπληρώστε τουλάχιστον ένα πεδίο');
        auth()->logout();
        $this->get('/find')->assertRedirect('/login');
    }

    public function test_dates_accept_the_short_forms_of_every_date_field(): void
    {
        Livewire::actingAs($this->admin())->test(SearchPage::class)
            ->set('from', '9/1/2026')->set('to', '31/1/26')->call('search')
            ->assertSet('from', '09/01/2026')->assertSet('to', '31/01/2026')->assertHasNoErrors();
        Livewire::actingAs($this->admin())->test(SearchPage::class)
            ->set('from', '31/01/2026')->set('to', '01/01/2026')->call('search')->assertHasErrors('to');
    }

    public function test_number_and_range(): void
    {
        $this->assertSame([125, null], SearchCriteria::parseNumber(' 125 '));
        $this->assertSame([120, 130], SearchCriteria::parseNumber('120 - 130'));
        $this->assertSame([120, 130], SearchCriteria::parseNumber('130–120'));
        $this->assertNull(SearchCriteria::parseNumber('12a'));
    }

    /** X05: the number's field takes the year too; it goes to «Έτος» */
    public function test_a_number_with_its_year_in_the_number_field(): void
    {
        Protocol::factory()->number(7, 2025)->create(['thema' => 'Περσινό επτά']);
        Protocol::factory()->number(7, 2026)->create(['thema' => 'Φετινό επτά']);

        Livewire::actingAs($this->admin())->test(SearchPage::class)->set('num', '7')->call('search')
            ->assertSee('Φετινό επτά')->assertDontSee('Περσινό επτά')
            ->set('num', '7/2025')->call('search')->assertHasNoErrors()->assertSet('num', '7')->assertSet('year', '2025')
            ->assertSee('Περσινό επτά')->assertDontSee('Φετινό επτά');
    }

    public function test_highlight_ignores_case_and_accents_and_escapes(): void
    {
        $this->assertSame('ΑΔΕΙΑ <mark><strong>ΕΚΚΡΕΜΌΤΗΤΑ</strong></mark>', Highlight::html('ΑΔΕΙΑ ΕΚΚΡΕΜΌΤΗΤΑ', 'εκκρεμοτητα'));
        $this->assertSame('<mark><strong>&lt;b&gt;</strong></mark> &amp; οδός', Highlight::html('<b> & οδός', '<b>'));
        $this->assertSame('<mark><strong>Οδός</strong></mark> και <mark><strong>πλατ</strong></mark>εία', Highlight::html('Οδός και πλατεία', ['οδοσ', 'πλατ']));
        $this->assertSame('χωρίς', Highlight::html('χωρίς', ''));
    }

    /** R3b: free words must all be found, each in any field, the folder, an attachment, or as the number */
    public function test_free_words_are_found_anywhere(): void
    {
        $p = Protocol::factory()->number(125, 2025)->create(['thema' => 'Αίτηση μετάθεσης', 'in_arxi_ekdosis' => 'Δήμος Πατρέων', 'fakelos' => 'Φ.1']);
        Attachment::factory()->create(['protocol_id' => $p->id, 'name' => 'Βεβαίωση.pdf', 'ada' => null]);
        Protocol::factory()->number(126, 2025)->create(['thema' => 'Αίτηση άδειας', 'in_arxi_ekdosis' => 'Υπουργείο']);
        Protocol::factory()->number(125, 2026)->create(['thema' => 'Άλλο έτος']);

        $find = fn (string $text) => $this->subjects((new \App\Services\Search\QueryParser())->parse($text));
        $this->assertSame(['Αίτηση μετάθεσης'], $find('αιτηση πατρεων'), 'subject + sender');
        $this->assertSame(['Αίτηση μετάθεσης'], $find('βεβαιωση'), 'attachment name');
        $this->assertSame(['Αίτηση μετάθεσης'], $find('125/2025'), 'number/year');
        $this->assertSame(['Άλλο έτος', 'Αίτηση μετάθεσης'], $find('125'), 'number in every year');
        $this->assertSame(['Αίτηση άδειας', 'Αίτηση μετάθεσης'], $find('αίτηση έτος:2025'));
        $this->assertSame([], $find('"μετάθεσης πατρέων"'), 'a phrase must be in one field');

        // the advanced screen: «Οπουδήποτε» and its search written as text
        $this->actingAs($this->reader())->get($this->find(['w' => 'αιτηση πατρεων', 'year' => 2025]))
            ->assertSeeText('Αίτηση μετάθεσης')->assertDontSee('Αίτηση άδειας')
            ->assertSee('Ως κείμενο: <code class="user-select-all">αιτηση πατρεων έτος:2025</code>', false)
            ->assertSee('<mark><strong>Πατρέων</strong></mark>', false);
    }

    /** R3b: «Οπουδήποτε» on the advanced screen also takes operators; a field filled in on the form wins */
    public function test_the_anywhere_field_takes_operators(): void
    {
        $this->setting('yearInUse', 2026);
        Protocol::factory()->number(1, 2025)->create(['thema' => 'Περσινό χωρίς φάκελο', 'fakelos' => null]);
        Protocol::factory()->number(2, 2026)->create(['thema' => 'Φετινό χωρίς φάκελο', 'fakelos' => null]);
        Protocol::factory()->number(3, 2026)->create(['thema' => 'Φετινό με φάκελο', 'fakelos' => 'Φ.1']);

        Livewire::actingAs($this->reader())->test(SearchPage::class)
            ->set('words', 'φάκελος:κανένας')->call('search')
            ->assertSee('Φετινό χωρίς φάκελο')->assertDontSee('Περσινό χωρίς')->assertDontSee('Φετινό με φάκελο')
            ->set('words', 'φάκελος:κανένας έτος:όλα')->call('search')
            ->assertSee('Περσινό χωρίς φάκελο')->assertSee('Φετινό χωρίς φάκελο')
            ->set('words', 'έτος:abc')->call('search')
            ->assertHasErrors('words')->assertSee('Δεν χρησιμοποιήθηκαν: «έτος:abc»');
    }

    /** review of R3b: the assignee chosen in the menu wins over ανάθεση: typed in «Οπουδήποτε» */
    public function test_the_assignee_menu_wins_over_a_typed_assignee(): void
    {
        $alice = \App\Models\User::factory()->writer()->create(['name' => 'Αλίκη Δοκιμή']);
        $bob = \App\Models\User::factory()->writer()->create(['name' => 'Βασίλης Δοκιμή']);
        Protocol::factory()->number(1)->assignedTo($alice)->create(['thema' => 'Της Αλίκης']);
        Protocol::factory()->number(2)->assignedTo($bob)->create(['thema' => 'Του Βασίλη']);
        Protocol::factory()->number(3)->create(['thema' => 'Κανενός', 'diekperaiosi' => '']);

        $page = fn (string $assignee, string $words) => Livewire::actingAs($this->admin())->test(SearchPage::class)
            ->set('year', '')->set('assignee', $assignee)->set('words', $words)->call('search');
        $page((string) $alice->id, 'ανάθεση:Βασίλης')->assertSee('Της Αλίκης')->assertDontSee('Του Βασίλη');
        $page('none', 'ανάθεση:Βασίλης')->assertSee('Κανενός')->assertDontSee('Του Βασίλη');
        $page((string) $alice->id, 'ανάθεση:κανένας')->assertSee('Της Αλίκης')->assertDontSee('Κανενός');
        $page('', 'ανάθεση:Βασίλης')->assertSee('Του Βασίλη')->assertDontSee('Της Αλίκης');
    }
}

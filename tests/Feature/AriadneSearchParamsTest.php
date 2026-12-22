<?php

namespace Tests\Feature;

use App\Services\Search\QueryParser;
use App\Services\Search\SearchCriteria;
use App\Support\Ariadne;
use Carbon\CarbonImmutable;
use Tests\Support\DetachedYearsFixture;

/**
 * AR05: a ΘΗΣΕΑΣ search turned into ΑΡΙΑΔΝΗ's /search parameters (Ariadne::searchParams), or null when ΑΡΙΑΔΝΗ cannot
 * run the same search: then no box and no call. 2019 is detached; today is in 2026.
 */
class AriadneSearchParamsTest extends FeatureTestCase
{
    use DetachedYearsFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00'));
        $this->twoYears();
        $this->detach(2019);
        $this->setting('ariadneUrl', 'http://archive.example.test');
        $this->setting('ariadneSearch', '1');
    }

    private function params(string $typed): ?array
    {
        $parser = new QueryParser();
        $criteria = $parser->parse($typed);

        return Ariadne::searchParams($criteria, $parser->ignored);
    }

    public function test_searches_ariadne_can_run_are_passed_on(): void
    {
        $cases = [
            'αίτηση άδεια' => ['q' => 'αίτηση άδεια'],
            '"άδεια άσκησης"' => ['q' => 'άδεια άσκησης'],   // a phrase: its words, each from its start
            '=120' => ['q' => '120'],   // whole word: from the start there
            '125' => ['q' => '125'],   // a number word: ΑΡΙΑΔΝΗ reads it as a number or a word, as ΘΗΣΕΑΣ
            '125/2019' => ['q' => '125/2019'],
            'θέμα:μετάθεση' => ['q' => 'μετάθεση'],   // a field's text: found in any field there
            'θέμα:"νέα άδεια" αίτηση' => ['q' => 'αίτηση νέα άδεια'],
            'αδα:ΨΥΩ1ΟΡ1Φ-ΑΒΓ' => ['q' => 'ΨΥΩ1ΟΡ1Φ-ΑΒΓ'],
            'ημ:1/1/2019..31/3/2019' => ['from' => '2019-01-01', 'to' => '2019-03-31'],
            'ημ:1/1/2018..' => ['from' => '2018-01-01'],
            'ημ:..31/12/2025 αίτηση' => ['q' => 'αίτηση', 'to' => '2025-12-31'],
            'άδεια έτος:2019' => ['q' => 'άδεια', 'year' => 2019],
            'φάκελος:φ1.1' => ['folder' => 'Φ.1.1'],   // one folder's code, as the list writes it
            'άδεια φάκελος:Φ.1' => ['q' => 'άδεια', 'folder' => 'Φ.1'],
        ];
        foreach ($cases as $typed => $expected) {
            $this->assertSame($expected + ['years' => '2019'], $this->params($typed), $typed);
        }
    }

    public function test_searches_ariadne_cannot_run_give_no_box(): void
    {
        $cases = [
            'άδεια ανάθεση:Γιάννης', 'άδεια ανάθεση:κανένας', 'άδεια χρήστης:Γιάννης', 'είναι:εκκρεμές', 'άδεια είναι:εκκρεμές',
            'αρ:5', 'αρ:5/2019', 'αρ:120-130', 'άδεια αρ:5',
            'άδεια ημεισ:1/1/2019', 'άδεια ημεξ:1/1/2019..31/1/2019', 'άδεια έως:31/1/2019', 'έως:εβδομάδα',   // R2zb
            'άδεια κενό:θέμα', 'κενό:φάκελος',
            'άδεια φάκελος:κανένας',
            'φάκελος:φ1.', 'φάκελος:Νόμοι',   // a prefix or a description: not one code
            'συνημμένο:απόφαση', 'άδεια συνημμένο:απόφαση',
            'άδεια έτος:2026', 'άδεια έτος:2025',   // a year still in ΘΗΣΕΑΣ
            'έτος:2019',   // a year alone: ΑΡΙΑΔΝΗ finds nothing (AR01c's notice links the year)
            'άδεια ημ:σήμερα', 'ημ:1/1/2020..31/12/2025',   // dates of no detached year
            'σχετ:5/2019', 'θέμα:125',   // a number in a field only would be a protocol number there
            'α', 'άδεια β',   // a word of one letter
            'άδεια αρ:abc',   // a part not used
            implode(' ', array_fill(0, 9, str_repeat('λ', 25))),   // over 200 characters
            'θέμα:"α1 α2 α3 α4 α5 α6 α7" "β1 β2 β3 β4 β5 β6"',   // over 12 words
        ];
        foreach ($cases as $typed) {
            $this->assertNull($this->params($typed), $typed);
        }
    }

    public function test_no_box_when_off_without_an_address_or_without_detached_years(): void
    {
        $this->assertNotNull($this->params('άδεια'));
        $this->setting('ariadneSearch', '0');
        $this->assertNull($this->params('άδεια'), 'the setting off');
        $this->setting('ariadneSearch', '');
        $this->assertNull($this->params('άδεια'), 'never set');
        $this->setting('ariadneSearch', '1');
        $this->setting('ariadneUrl', '');
        $this->assertNull($this->params('άδεια'), 'no address');
        $this->setting('ariadneUrl', 'ftp://archive.example.test');
        $this->assertNull($this->params('άδεια'), 'not http(s)');
        $this->setting('ariadneUrl', 'http://archive.example.test/');
        $this->assertSame('http://archive.example.test/search?q=%CE%AC%CE%B4%CE%B5%CE%B9%CE%B1&years=2019', Ariadne::searchUrl($this->params('άδεια')));
        \App\Services\Archive\DetachedYears::forceState(2019, \App\Models\DetachedYear::LOCK_REQUESTED);
        $this->assertNull($this->params('άδεια'), 'a year being locked is still in ΘΗΣΕΑΣ: no detached year');
    }

    /** AR05 review: ΑΡΙΑΔΝΗ matches a word's last part (letters and digits) as a prefix: that part needs 2 characters */
    public function test_words_are_counted_as_ariadne_splits_them(): void
    {
        foreach (['Υ.Α. άδεια', 'Φ.1', 'α-β', 'x', '...'] as $q) {
            $this->assertFalse(Ariadne::wordsAllowed($q), $q);
        }
        foreach (['άδεια μετάθεσης', 'Φ.12 άδεια', '125', '125/2015', 'ΥΑ-2019'] as $q) {
            $this->assertTrue(Ariadne::wordsAllowed($q), $q);
        }
    }

    public function test_every_year_detached_is_named(): void
    {
        $this->detach(2018);
        $this->assertSame(['q' => 'άδεια', 'years' => '2018,2019'], $this->params('άδεια'));
        $this->assertSame(['q' => 'άδεια', 'from' => '2018-06-01', 'to' => '2018-06-30', 'years' => '2018,2019'], $this->params('άδεια ημ:1/6/2018..30/6/2018'));
    }

    /**
     * The exhaustiveness guard: every criterion of SearchCriteria has a rule (it is passed on, or it gives no box). A
     * criterion added to SearchCriteria fails here until Ariadne::searchParams() and Ariadne::RULED know it.
     */
    public function test_every_criterion_has_a_rule(): void
    {
        $properties = array_map(fn (\ReflectionProperty $p) => $p->getName(),
            (new \ReflectionClass(SearchCriteria::class))->getProperties(\ReflectionProperty::IS_PUBLIC));
        $ruled = Ariadne::RULED;
        sort($properties);
        sort($ruled);
        $this->assertSame($properties, $ruled, 'a new criterion of SearchCriteria needs a rule in Ariadne::searchParams()');

        $d = fn (string $date) => CarbonImmutable::parse($date);
        $set = [
            'number' => [fn (SearchCriteria $c) => $c->number = 5, null],
            'numberTo' => [fn (SearchCriteria $c) => [$c->number, $c->numberTo] = [5, 9], null],
            'year' => [fn (SearchCriteria $c) => $c->year = 2019, ['q' => 'άδεια', 'year' => 2019]],
            'dates' => [fn (SearchCriteria $c) => $c->dates['protocoldate'] = [$d('2019-01-01'), $d('2019-01-31')],
                ['q' => 'άδεια', 'from' => '2019-01-01', 'to' => '2019-01-31']],
            'relative' => [fn (SearchCriteria $c) => [$c->relative['protocoldate'], $c->dates['protocoldate']] = ['πέρσι', [$d('2025-01-01'), $d('2025-12-31')]], null],
            'folder' => [fn (SearchCriteria $c) => $c->folder = 'Φ.1.2', ['q' => 'άδεια', 'folder' => 'Φ.1.2']],
            'text' => [fn (SearchCriteria $c) => $c->text['keywords'] = 'μετάθεση', ['q' => 'άδεια μετάθεση']],
            'empty' => [fn (SearchCriteria $c) => $c->empty = ['thema'], null],
            'assigneeId' => [fn (SearchCriteria $c) => $c->assigneeId = 1, null],
            'assigneeName' => [fn (SearchCriteria $c) => $c->assigneeName = 'Γιάννης', null],
            'registrarId' => [fn (SearchCriteria $c) => $c->registrarId = 1, null],
            'registrarName' => [fn (SearchCriteria $c) => $c->registrarName = 'Γιάννης', null],
            'pending' => [fn (SearchCriteria $c) => $c->pending = true, null],
            'words' => [fn (SearchCriteria $c) => $c->words[] = 'αίτηση', ['q' => 'άδεια αίτηση']],
            'numberYear' => [fn (SearchCriteria $c) => $c->numberYear = 2026, ['q' => 'άδεια']],
        ];
        $this->assertEqualsCanonicalizing($properties, array_keys($set), 'every criterion is tried below');
        foreach ($set as $property => [$apply, $expected]) {
            $c = new SearchCriteria();
            $c->words = ['άδεια'];
            $apply($c);
            $this->assertSame($expected === null ? null : $expected + ['years' => '2019'], Ariadne::searchParams($c), $property);
        }
        $this->assertSame(['q' => 'άδεια', 'years' => '2019'], Ariadne::searchParams((function () { $c = new SearchCriteria(); $c->words = ['άδεια']; return $c; })()));
    }
}

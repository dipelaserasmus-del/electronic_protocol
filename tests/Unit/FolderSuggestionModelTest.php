<?php

namespace Tests\Unit;

use App\Services\Folders\Suggestions\Features;
use App\Services\Folders\Suggestions\FolderModel;
use PHPUnit\Framework\TestCase;

/** FS01: the words a folder suggestion looks at, and the learned model. Invented subjects, names and addresses. */
class FolderSuggestionModelTest extends TestCase
{
    public function test_words_of_the_subject_the_file_names_and_the_sender(): void
    {
        $f = Features::of('ΑΝΑΡΡΩΤΙΚΗ Άδεια εκπαιδευτικού 2026 σχετικά με', 'Γιώργος Δοκιμαστής <G.Dokimi@Example.gr>',
            ['Ιατρική Γνωμάτευση.pdf', 'email_20261112_103626.eml']);

        $this->assertSame(['t:αναρρωτικη', 't:αδεια', 't:εκπαιδευτικου', 'f:ιατρικη', 'f:γνωματευση',
            'a:g.dokimi@example.gr', 'd:example.gr', 'n:γιωργοσ', 'n:δοκιμαστησ'], $f,
            'folded words; numbers, short and common words out; the saved e-mail file is not a file name; address from «Name <address>»');
    }

    public function test_an_address_written_alone_and_each_word_counts_once(): void
    {
        $this->assertSame(['t:αιτηση', 'a:office@school.example.gr', 'd:school.example.gr'],
            Features::of('Αίτηση αίτηση ΑΙΤΗΣΗ', 'Office@School.example.gr'));
        $this->assertSame([], Features::of('', ''));
    }

    public function test_the_folder_whose_words_match_is_suggested_with_the_words_that_spoke_for_it(): void
    {
        $m = new FolderModel;
        for ($i = 0; $i < 6; $i++) {
            $m->learn('φ12', ['t:αδεια', 't:εκπαιδευτικου', 'd:dipe.example.gr']);
            $m->learn('φ23', ['t:εκδρομη', 't:μαθητων', 'd:school.example.gr']);
        }
        $m->learn('φ12', ['t:μαθητων']);

        $s = $m->suggest(['t:αδεια', 't:αγνωστη', 'd:dipe.example.gr']);
        $this->assertSame('φ12', $s['folder']);
        $this->assertGreaterThan(0.95, $s['confidence']);
        $this->assertSame(['t:αδεια', 'd:dipe.example.gr'], $s['because'], 'unknown words do not count');
        $this->assertSame([6, 6], $m->evidence('t:αδεια', 'φ12'));

        $this->assertSame('φ23', $m->suggest(['t:μαθητων'])['folder'], 'seen 6 times with φ23, once with φ12');
        $this->assertNull($m->suggest(['t:αγνωστη']), 'nothing known: no suggestion');
        $this->assertNull((new FolderModel)->suggest(['t:αδεια']), 'nothing learned: no suggestion');
    }

    public function test_an_unsure_suggestion_has_a_low_confidence(): void
    {
        $m = new FolderModel;
        foreach (['φ1', 'φ2', 'φ3'] as $folder) {
            $m->learn($folder, ['t:κοινη']);
        }

        $this->assertEqualsWithDelta(1 / 3, $m->suggest(['t:κοινη'])['confidence'], 0.001);
    }

    public function test_prune_drops_rare_words_and_weak_folders_of_a_word(): void
    {
        $m = new FolderModel;
        $m->learn('φ1', ['t:σπανια', 't:συχνη']);
        $m->learn('φ1', ['t:συχνη']);
        $m->learn('φ2', ['t:συχνη']);
        $this->assertSame(['protocols' => 3, 'folders' => 2, 'words' => 2, 'pairs' => 3], $m->size());

        $m->prune(2, 1);

        $this->assertSame(['protocols' => 3, 'folders' => 2, 'words' => 1, 'pairs' => 1], $m->size());
        $this->assertSame([2, 2], $m->evidence('t:συχνη', 'φ1'));
    }
}

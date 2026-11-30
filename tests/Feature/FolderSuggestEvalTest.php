<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\Protocol;
use App\Services\Folders\Suggestions\TrainingSet;
use Illuminate\Support\Facades\Artisan;

/** FS01: `folders:suggest-eval` learns from the older protocols, tests on the newest, prints only totals and timings. */
class FolderSuggestEvalTest extends FeatureTestCase
{
    public function test_it_reports_accuracy_and_timings_without_any_content(): void
    {
        $kinds = [
            ['Φ.12', 'Αναρρωτική άδεια εκπαιδευτικού', 'Διεύθυνση Δοκιμής <dipe@dokimi.example.gr>', 'Γνωμάτευση.pdf'],
            ['Φ23', 'Εκπαιδευτική εκδρομή μαθητών', 'Σχολείο Δοκιμής <school@dokimi.example.gr>', 'Πρόγραμμα εκδρομής.pdf'],
        ];
        for ($day = 1; $day <= 40; $day++) {
            [$folder, $subject, $sender, $file] = $kinds[$day % 2];
            $p = Protocol::factory()->create(['protocoldate' => sprintf('2026-10-%02d', min($day, 31)), 'etos' => 2026,
                'fakelos' => $folder, 'thema' => "$subject $day", 'in_arxi_ekdosis' => $sender]);
            Attachment::factory()->create(['protocol_id' => $p->id, 'name' => $file]);
        }
        Protocol::factory()->create(['fakelos' => null, 'thema' => 'Χωρίς φάκελο']);         // left out: on hold
        Protocol::factory()->create(['fakelos' => 'Φ.12', 'thema' => 'ΕΛΕΥΘΕΡΟ']);            // left out: placeholder

        TrainingSet::$chunk = 7;   // the 40 attachments are read in several chunks (Codex review on #195)
        try {
            $this->assertSame(0, Artisan::call('folders:suggest-eval', ['--test' => 25]));
        } finally {
            TrainingSet::$chunk = 2000;
        }
        $out = Artisan::output();

        $this->assertStringContainsString('Protocols with a folder: 40, 2026-10-01 to 2026-10-31, 2 folders.', $out);
        $this->assertStringContainsString('Learned from the oldest 30 (to 2026-10-30); tested on the newest 10 (25%).', $out);
        $this->assertStringContainsString('a sender address 100%, attachment names 100%', $out);
        $this->assertMatchesRegularExpression('/twice or more, top 5 folders\s+100%/', $out, 'two clearly different kinds: always right');
        foreach (['Αναρρωτική', 'Γνωμάτευση', 'dokimi', 'Δοκιμής', 'Φ.12', 'Φ23', 'φ12'] as $private) {
            $this->assertStringNotContainsStringIgnoringCase($private, $out, 'no contents, names, addresses or folder codes');
        }
    }

    public function test_a_protocol_with_no_known_word_has_no_suggestion_and_is_not_counted_as_shown(): void
    {
        for ($day = 1; $day <= 20; $day++) {
            $new = $day > 15 && $day < 20;   // tested: the newest 5; days 16–19 share no word with the 15 learned
            Protocol::factory()->create(['protocoldate' => sprintf('2026-10-%02d', $day), 'etos' => 2026, 'fakelos' => 'Φ.12',
                'thema' => $new ? "Ξεχωριστό καινούργιο $day" : "Αναρρωτική άδεια $day", 'in_arxi_ekdosis' => null]);
        }

        $this->assertSame(0, Artisan::call('folders:suggest-eval', ['--test' => 25]));
        $out = Artisan::output();

        $this->assertMatchesRegularExpression('/^\s+0%\s+20%\s+100%$/m', $out,
            'at confidence 0% only the one with a suggestion is shown (20%), and it is right');
    }

    public function test_too_few_protocols_or_a_wrong_date_fail_politely(): void
    {
        Protocol::factory()->create(['fakelos' => 'Φ.12']);

        $this->assertSame(1, Artisan::call('folders:suggest-eval'));
        $this->assertStringContainsString('Too few protocols with a folder', Artisan::output());
        $this->assertSame(1, Artisan::call('folders:suggest-eval', ['--from' => '1/1/2026']));
        $this->assertStringContainsString('--from: a date as YYYY-MM-DD', Artisan::output());
    }
}

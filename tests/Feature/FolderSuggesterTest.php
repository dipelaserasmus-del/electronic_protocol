<?php

namespace Tests\Feature;

use App\Livewire\FolderSuggestions;
use App\Models\Attachment;
use App\Models\AuditEntry;
use App\Models\Config;
use App\Models\Protocol;
use App\Models\User;
use App\Services\Folders\Suggestions\Features;
use App\Services\Folders\Suggestions\FolderSuggester;
use App\Services\Protocols\ProtocolWriter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/** FS02: the stored folder suggestion: learning on request, the settings, learning on save, the administrator's page. Invented data. */
class FolderSuggesterTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        FolderSuggester::flush();
    }

    /** Two kinds of protocols, $each of each, dated from $start one a day */
    private function history(int $each = 4, string $start = '2026-10-01'): void
    {
        $day = CarbonImmutable::parse($start);
        for ($i = 0; $i < $each; $i++) {
            $p = Protocol::factory()->create(['protocoldate' => $day->addDays(2 * $i)->format('Y-m-d'), 'fakelos' => 'Φ.12',
                'thema' => "Αναρρωτική άδεια εκπαιδευτικού $i", 'in_arxi_ekdosis' => 'Διεύθυνση <dipe@dokimi.example.gr>']);
            Attachment::factory()->create(['protocol_id' => $p->id, 'name' => 'Γνωμάτευση.pdf']);
            Protocol::factory()->create(['protocoldate' => $day->addDays(2 * $i + 1)->format('Y-m-d'), 'fakelos' => 'Φ23',
                'thema' => "Εκπαιδευτική εκδρομή μαθητών $i", 'in_arxi_ekdosis' => 'Σχολείο <school@dokimi.example.gr>']);
        }
    }

    private function on(string $mode = 'learn', ?int $min = null, bool $onSave = false): void
    {
        Config::setConfigValueOf(FolderSuggester::MODE, $mode);
        Config::setConfigValueOf(FolderSuggester::MIN_CONFIDENCE, $min);
        Config::setConfigValueOf(FolderSuggester::LEARN_ON_SAVE, $onSave ? '1' : '0');
    }

    public function test_learning_stores_the_model_and_its_record_replacing_the_earlier_one(): void
    {
        $this->history();
        $admin = User::factory()->admin()->create(['name' => 'Διαχειριστής Δοκιμής']);

        $info = FolderSuggester::learn(null, null, $admin);

        $this->assertSame(['protocols' => 8, 'folders' => 2], array_intersect_key($info, ['protocols' => 0, 'folders' => 0]));
        $this->assertSame(['docs' => 4], (array) DB::table('folder_suggest_folders')->where('folder', 'φ12')->first(['docs']));
        $this->assertSame(4, (int) DB::table('folder_suggest_words')->where(['feature' => 't:αδεια', 'folder' => 'φ12'])->value('n'));
        $this->assertSame([], preg_grep('/^t:.*\d/u', DB::table('folder_suggest_words')->pluck('feature')->all()),
            'the numbers in the subjects are not words');
        $this->assertSame('Διαχειριστής Δοκιμής', FolderSuggester::learned()['by']);
        $this->assertEquals(['from' => null, 'to' => null, 'protocols' => 8, 'folders' => 2, 'words' => $info['words']],
            AuditEntry::where('action', 'folders_learned')->sole()->context, 'each run in the audit log, with totals only');

        // a range: only its protocols; the earlier model is gone
        $info = FolderSuggester::learn('2026-10-01', '2026-10-02');
        $this->assertSame(2, $info['protocols']);
        $this->assertSame(1, (int) DB::table('folder_suggest_folders')->where('folder', 'φ12')->value('docs'));
        $this->assertSame('2026-10-01', FolderSuggester::learned()['from']);
    }

    public function test_a_suggestion_only_when_learning_is_on_learned_and_sure_enough(): void
    {
        $this->history();
        $features = Features::of('Αίτηση για αναρρωτική άδεια', 'Διεύθυνση <dipe@dokimi.example.gr>', ['Γνωμάτευση.pdf']);

        $this->on('learn');
        $this->assertNull(FolderSuggester::suggest($features), 'nothing learned yet');
        FolderSuggester::learn(null, null);

        $s = FolderSuggester::suggest($features);
        $this->assertSame('φ12', $s['folder']);
        $this->assertGreaterThan(0.9, $s['confidence']);
        $this->assertNotEmpty($s['because']);
        $this->assertNull(FolderSuggester::suggest(Features::of('Κάτι εντελώς άγνωστο', '')), 'no word known');

        $this->on('rules');
        $this->assertNull(FolderSuggester::suggest($features), 'rules only: no learned suggestion');
        $this->on('');
        $this->assertNull(FolderSuggester::suggest($features), 'off');

        // the threshold: a word seen equally with both folders is a 50% guess
        $this->on('learn', 70);
        $both = Features::of('Εκπαιδευτικού', '');
        $this->assertSame(0, (int) DB::table('folder_suggest_words')->where('feature', 't:εκπαιδευτικου')->where('folder', 'φ23')->count());
        $this->assertNull(FolderSuggester::suggest(Features::of('μαθητων αδεια', '')), 'one word for each folder: not sure enough at 70%');
        $this->on('learn', 0);
        $this->assertNotNull(FolderSuggester::suggest(Features::of('μαθητων αδεια', '')), 'shown at 0%');
        $this->assertNotNull(FolderSuggester::suggest($both));
    }

    public function test_the_default_threshold_is_70_and_the_mode_is_off(): void
    {
        $this->assertSame('', FolderSuggester::mode());
        $this->assertSame(70, FolderSuggester::minConfidence());
        $this->assertFalse(FolderSuggester::learnsOnSave());
    }

    public function test_learning_on_save_adds_a_new_protocol_only_when_switched_on(): void
    {
        $this->history();
        FolderSuggester::learn(null, null);
        $admin = User::factory()->admin()->create();
        $writer = app(ProtocolWriter::class);
        $input = fn (string $subject) => $this->protocolForm(['fakelos' => 'Φ23', 'thema' => $subject]);

        $this->on('learn', null, false);
        $writer->create($admin, $input('Θεατρική εκδρομή'));
        $this->assertSame(0, DB::table('folder_suggest_words')->where('feature', 't:θεατρικη')->count(), 'switch off: nothing added');

        $this->on('learn', null, true);
        $writer->create($admin, $input('Θεατρική εκδρομή'));
        $this->assertSame(1, (int) DB::table('folder_suggest_words')->where(['feature' => 't:θεατρικη', 'folder' => 'φ23'])->value('n'));
        $this->assertSame(5, (int) DB::table('folder_suggest_words')->where(['feature' => 't:εκδρομη', 'folder' => 'φ23'])->value('n'),
            'a word already known (4 protocols) counts once more');
        $this->assertSame(5, (int) DB::table('folder_suggest_folders')->where('folder', 'φ23')->value('docs'));

        // Codex review on #198: the vocabulary of a suggestion is the stored model's, new words included
        FolderSuggester::flush();
        $this->assertSame(DB::table('folder_suggest_words')->distinct()->count('feature'), FolderSuggester::vocabulary());
        $this->assertGreaterThan(FolderSuggester::learned()['words'], FolderSuggester::vocabulary(), 'θεατρικη is a new word');

        $writer->create($admin, $this->protocolForm(['fakelos' => '', 'thema' => 'Χωρίς φάκελο θεατρική']));
        $this->assertSame(1, (int) DB::table('folder_suggest_words')->where(['feature' => 't:θεατρικη', 'folder' => 'φ23'])->value('n'),
            'a protocol on hold (no folder) is not learned from');
    }

    public function test_the_command_learns_the_last_360_days_by_default_all_or_a_range(): void
    {
        $this->history(2, CarbonImmutable::today()->subDays(400)->format('Y-m-d'));   // older than 360 days
        $this->history(2, CarbonImmutable::today()->subDays(10)->format('Y-m-d'));

        $this->assertSame(0, Artisan::call('folders:learn'));
        $out = Artisan::output();
        $this->assertStringContainsString('Learned from 4 protocols', $out);
        $this->assertStringContainsString('Suggestions from learning are off', $out);
        $this->assertSame(0, Artisan::call('folders:learn', ['--all' => true]));
        $this->assertStringContainsString('Learned from 8 protocols', Artisan::output());
        $this->assertSame(1, Artisan::call('folders:learn', ['--from' => '1/10/2026']));
    }

    public function test_the_page_learns_for_the_period_chosen_and_says_what_it_did(): void
    {
        $this->history();
        $admin = User::factory()->admin()->create(['name' => 'Διαχειριστής Δοκιμής']);
        $this->actingAs($admin)->get('/settings?section=suggestions')->assertOk()->assertSee('Προτεινόμενος φάκελος')
            ->assertSee('καμία ακόμη')->assertSee('Ανενεργές');

        Livewire::actingAs($admin)->test(FolderSuggestions::class)
            ->set('period', 'range')->set('from', '1/10/2026')->set('to', '2/10/2026')->call('learn')
            ->assertHasNoErrors()->assertSee('2 πρωτόκολλα, 2 φάκελοι')->assertSee('Διαχειριστής Δοκιμής')
            ->set('period', 'all')->call('learn')->assertSee('8 πρωτόκολλα, 2 φάκελοι')->assertSee('περίοδος: όλα τα έτη')
            ->set('period', 'range')->set('from', '5/10/2026')->set('to', '1/10/2026')->call('learn')->assertHasErrors('to')
            ->set('from', '45/45')->call('learn')->assertHasErrors('from')
            ->tap(fn () => $this->assertSame(8, FolderSuggester::learned()['protocols'], 'a refused range changes nothing'))
            ->set('from', '1/10/2026')->set('to', '2/10/2026')->call('learn')->assertHasNoErrors()->assertSee('2 πρωτόκολλα, 2 φάκελοι');
    }

    /** R6n (owner, 2026-12-02): the page is in Ρυθμίσεις → «Προτεινόμενος φάκελος», no longer in the user menu */
    public function test_only_administrators_open_the_page_and_it_is_not_in_the_menu(): void
    {
        $writer = User::factory()->writer()->create();
        $this->actingAs($writer)->get('/settings?section=suggestions')->assertRedirect('/home');
        Livewire::actingAs($writer)->test(FolderSuggestions::class)->assertForbidden();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get('/folder-suggestions')->assertRedirect('/settings?section=suggestions');
        $this->actingAs($admin)->get('/checks')->assertOk()->assertDontSee('/folder-suggestions');
    }

    /** R6n: the settings and the page in one section: the settings first, then the state, learning and rules */
    public function test_the_settings_and_the_page_are_one_section(): void
    {
        $admin = User::factory()->admin()->create();
        $html = $this->actingAs($admin)->get('/settings?setting=folderSuggestMode')->assertOk()
            ->assertSee('Προτεινόμενος φάκελος κατά την καταχώριση')->assertSee('Ελάχιστη βεβαιότητα της εκμάθησης (%)')
            ->assertSee('Εκμάθηση σε κάθε καταχώριση')->getContent();
        $this->assertMatchesRegularExpression('~id="set-suggestions".*?id="settings-save".*?id="set-suggestions-page".*?id="suggest-state".*?id="suggest-learn".*?id="suggest-folders"~s', $html);
        $this->assertSame(1, substr_count($html, '<h1'), 'one title: Ρυθμίσεις');
        $this->assertSame(1, substr_count($html, 'id="page-prefs"'), 'one ⚙');
        // saving the settings above: the state below says them at once
        Livewire::actingAs($admin)->test(\App\Livewire\SettingsPage::class)->call('show', 'suggestions')
            ->set('values.folderSuggestMode', 'rules')->call('save')->assertDispatched('settings-saved');
        Livewire::actingAs($admin)->test(FolderSuggestions::class)->dispatch('settings-saved')->assertSee('Μόνο από κανόνες');
    }
}

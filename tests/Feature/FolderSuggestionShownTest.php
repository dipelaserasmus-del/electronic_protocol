<?php

namespace Tests\Feature;

use App\Livewire\EmailInbox;
use App\Livewire\FolderSuggestions;
use App\Livewire\ProtocolForm;
use App\Models\Attachment;
use App\Models\Config;
use App\Models\Protocol;
use App\Services\Folders\Suggestions\FolderSuggester;
use App\Services\Folders\Suggestions\FolderSuggestion;
use App\Services\Protocols\ProtocolWriter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\FakeMailbox;

/**
 * FS03: the suggested folder under «Φάκελος» in the inbox and the new protocol form (one folder, no percentage, a click
 * selects it, the words in a tooltip), and the choice counted per day with the save. Invented data; the seeded folders
 * Φ.1 and Φ.1.1.
 */
class FolderSuggestionShownTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        FolderSuggester::flush();
    }

    /** Invitations to a day event in Φ.1, leave requests in Φ.1.1; learned, suggestions on */
    private function learned(string $mode = 'learn'): void
    {
        $day = CarbonImmutable::parse('2026-10-01');
        for ($i = 0; $i < 4; $i++) {
            $p = Protocol::factory()->create(['protocoldate' => $day->addDays(2 * $i)->format('Y-m-d'), 'fakelos' => 'Φ.1',
                'thema' => 'Πρόσκληση σε ημερίδα', 'in_arxi_ekdosis' => 'Σύλλογος <syllogos@dokimi.example.gr>']);
            Attachment::factory()->create(['protocol_id' => $p->id, 'name' => 'Πρόσκληση ημερίδας.pdf']);
            Protocol::factory()->create(['protocoldate' => $day->addDays(2 * $i + 1)->format('Y-m-d'), 'fakelos' => 'Φ.1.1',
                'thema' => 'Αίτηση κανονικής άδειας', 'in_arxi_ekdosis' => 'Εκπαιδευτικός <teacher@dokimi.example.gr>']);
        }
        FolderSuggester::learn(null, null);
        Config::setConfigValueOf(FolderSuggester::MODE, $mode);
    }

    private function counts(): array
    {
        return array_map('intval', (array) DB::table('folder_suggest_days')->first(['shown', 'taken', 'other']));
    }

    public function test_the_suggestion_is_a_folder_of_the_list_with_the_words_as_written(): void
    {
        $this->learned();

        $s = FolderSuggestion::for('Πρόσκληση σε ημερίδα για το νέο έτος', 'Σύλλογος <syllogos@dokimi.example.gr>', ['Πρόσκληση.pdf']);

        $this->assertSame('Φ.1', $s['fakelos']);
        $this->assertSame('ΕΚΠΑΙΔΕΥΤΙΚΗ ΝΟΜΟΘΕΣΙΑ- ΝΟΜΟΛΟΓΙΑ', $s['describe']);
        $this->assertMatchesRegularExpression('/πρόσκληση|ημερίδα|syllogos/u', $s['because'], 'the words with their accents');
        $this->assertStringNotContainsString('%', $s['because'], 'no percentage (owner)');
        $this->assertNull(FolderSuggestion::for('Εντελώς άγνωστο θέμα', null), 'no known word, no suggestion');

        // a folder no longer in the list is not suggested
        \App\Models\Keepvalue::where('fakelos', 'Φ.1')->delete();
        \Illuminate\Support\Once::flush();   // the folders are read once per request
        $this->assertNull(FolderSuggestion::for('Πρόσκληση σε ημερίδα', 'Σύλλογος <syllogos@dokimi.example.gr>'));
    }

    public function test_off_or_rules_only_shows_no_learned_suggestion(): void
    {
        $this->learned('rules');
        $this->assertNull(FolderSuggestion::for('Πρόσκληση σε ημερίδα', 'Σύλλογος <syllogos@dokimi.example.gr>'));
        Config::setConfigValueOf(FolderSuggester::MODE, '');
        $this->assertNull(FolderSuggestion::for('Πρόσκληση σε ημερίδα', 'Σύλλογος <syllogos@dokimi.example.gr>'));
    }

    public function test_the_choice_is_counted_per_day_taken_or_other(): void
    {
        FolderSuggestion::count('Φ.1', 'Φ1');      // the same folder however typed
        FolderSuggestion::count('Φ.1', 'Φ.1.1');
        FolderSuggestion::count('Φ.1', '');        // none chosen: another
        FolderSuggestion::count(null, 'Φ.1');      // no suggestion: nothing counted
        FolderSuggestion::count('', 'Φ.1');

        $this->assertSame(1, DB::table('folder_suggest_days')->count(), 'one row per day');
        $this->assertSame(['shown' => 3, 'taken' => 1, 'other' => 2], $this->counts());

        DB::table('folder_suggest_days')->insert(['day' => CarbonImmutable::today()->subDays(40)->toDateString(), 'shown' => 5, 'taken' => 5, 'other' => 0]);
        $this->assertSame(['shown' => 3, 'taken' => 1, 'other' => 2], FolderSuggestion::acceptance(30));
        $this->assertSame(['shown' => 8, 'taken' => 6, 'other' => 2], FolderSuggestion::acceptance());
    }

    public function test_the_form_suggests_for_a_new_protocol_a_click_selects_and_the_save_counts_it(): void
    {
        $this->learned();
        $this->setting('protocolValidate', 0);
        $page = Livewire::actingAs($this->writer())->test(ProtocolForm::class)
            ->set('form.thema', 'Πρόσκληση σε ημερίδα')->set('form.in_arxi_ekdosis', 'Σύλλογος <syllogos@dokimi.example.gr>');

        $html = $page->html();
        $this->assertStringContainsString('id="folder-suggestion"', $html);
        // Codex review on #203: what it is worked out from is sent when the field is left, so it follows an edit; R1t
        // (owner, 2026-12-02): Θέμα of a new protocol even as it is typed
        $this->assertStringContainsString('wire:model.live.debounce.600ms="form.thema"', $html);
        $this->assertStringContainsString('wire:model.live.blur="form.in_arxi_ekdosis"', $html);
        $this->assertStringContainsString('Πρόταση:', $html);
        $this->assertMatchesRegularExpression('/folder-suggestion-take[^>]*>\s*<span class="fw-semibold">Φ\.1<\/span>/u', $html);

        // the click: the field takes it (its retention follows), the line goes
        $page->set('form.fakelos', 'Φ.1');
        $this->assertStringNotContainsString('id="folder-suggestion"', $page->html(), 'hidden once chosen');

        $page->call('save')->assertHasNoErrors();
        $this->assertSame('Φ.1', Protocol::latest('id')->first()->fakelos);
        $this->assertSame(['shown' => 1, 'taken' => 1, 'other' => 0], $this->counts());
    }

    public function test_another_folder_is_counted_and_a_saved_protocol_gets_no_suggestion(): void
    {
        $this->learned();
        $this->setting('protocolValidate', 0);
        $writer = $this->writer();
        Livewire::actingAs($writer)->test(ProtocolForm::class)
            ->set('form.thema', 'Πρόσκληση σε ημερίδα')->set('form.fakelos', 'Φ.1.1')->call('save')->assertHasNoErrors();
        $this->assertSame(['shown' => 1, 'taken' => 0, 'other' => 1], $this->counts());

        // a refused save counts nothing (checked before the transaction)
        Livewire::actingAs($writer)->test(ProtocolForm::class)->set('form.thema', 'Πρόσκληση σε ημερίδα')->set('form.fakelos', 'Φ.1')
            ->set('form.in_date', '31/02/2026')->call('save')->assertHasErrors('in_date');
        $this->assertSame(1, (int) DB::table('folder_suggest_days')->value('shown'));

        // editing: no suggestion
        $saved = Protocol::where('thema', 'Πρόσκληση σε ημερίδα')->where('fakelos', 'Φ.1.1')->latest('id')->first();
        $html = Livewire::actingAs($this->admin())->test(ProtocolForm::class, ['protocol' => $saved])->html();
        $this->assertStringNotContainsString('id="folder-suggestion"', $html);
    }

    public function test_the_inbox_suggests_per_email_and_the_registration_counts_it(): void
    {
        $this->learned();
        $this->setting('defaultImapEmail', 'default');
        $this->setting('emailNumFetch', 3);
        $this->setting('emailFetchOrderDesc', 0);
        config(['imap.deferred_inbox' => false]);
        $mailbox = FakeMailbox::install($this->app);
        // «Πρόσκληση σε …» with «Πρόσκληση ημερίδας 2026.pdf»
        $mailbox->messages[1] = file_get_contents(base_path('tests/fixtures/emails/synthetic/01-utf8-pdf-greek-filename.eml'));

        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class);
        $html = $page->html();
        $this->assertStringContainsString('id="folder-suggestion-1"', $html);
        $this->assertStringContainsString("\$set('forms.1.fakelos', 'Φ.1')", html_entity_decode($html));
        // Codex review on #203: the subject and the sender are sent when left, and the suggestion follows them
        $this->assertStringContainsString('wire:model.live.blur="forms.1.thema"', $html);
        $this->assertStringContainsString('wire:model.live.blur="forms.1.in_arxi_ekdosis"', $html);
        [$subject, $sender] = [$page->get('forms.1.thema'), $page->get('forms.1.in_arxi_ekdosis')];
        $page->set('forms.1.thema', 'Αίτηση κανονικής άδειας')->set('forms.1.in_arxi_ekdosis', 'Εκπαιδευτικός <teacher@dokimi.example.gr>');
        $this->assertStringContainsString("\$set('forms.1.fakelos', 'Φ.1.1')", html_entity_decode($page->html()));
        $page->set('forms.1.thema', $subject)->set('forms.1.in_arxi_ekdosis', $sender);   // the e-mail's own again

        $page->set('forms.1.fakelos', 'Φ.1')->call('register', 1, false)->assertHasNoErrors();
        $this->assertSame(5, Protocol::where('fakelos', 'Φ.1')->count(), 'the four learned from and the e-mail');
        $this->assertSame(['shown' => 1, 'taken' => 1, 'other' => 0], $this->counts());
    }

    public function test_the_administrators_page_shows_the_acceptance(): void
    {
        $page = Livewire::actingAs($this->admin())->test(FolderSuggestions::class);
        $this->assertStringContainsString('καμία πρόταση ακόμη', $page->html());

        foreach (['Φ.1', 'Φ.1', 'Φ.1.1', 'Φ.1'] as $chosen) {
            FolderSuggestion::count('Φ.1', $chosen);
        }
        $text = preg_replace('/\s+/u', ' ', strip_tags(Livewire::actingAs($this->admin())->test(FolderSuggestions::class)->html()));
        $this->assertStringContainsString('τελευταίες 30 ημέρες: 75% (3 από 4 καταχωρίσεις με πρόταση πήραν τον προτεινόμενο φάκελο, 1 άλλον)', $text);
    }
}

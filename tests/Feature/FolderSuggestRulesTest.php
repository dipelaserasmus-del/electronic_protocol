<?php

namespace Tests\Feature;

use App\Livewire\FolderSuggestions;
use App\Models\Attachment;
use App\Models\AuditEntry;
use App\Models\Config;
use App\Models\FolderSuggestRule;
use App\Models\Protocol;
use App\Services\Folders\Suggestions\FolderSuggester;
use App\Services\Folders\Suggestions\FolderSuggestion;
use App\Services\Folders\Suggestions\SuggestRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Once;
use Livewire\Livewire;

/**
 * FS04: the administrator's rules for the suggested folder: conditions (contains / starts with / equals / regular
 * expression on the subject, the sender's address and name, a file name), all or any, in order before learning,
 * «Δοκιμή», the page. Invented data; the seeded folders Φ.1, Φ.1.1, Φ.1.2.
 */
class FolderSuggestRulesTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        FolderSuggester::flush();
    }

    private function rule(string $folder, array $conditions, string $match = 'all', array $extra = []): FolderSuggestRule
    {
        Once::flush();   // the active rules and the folders are read once per request

        return FolderSuggestRule::create($extra + ['name' => 'Κανόνας '.$folder, 'folder' => $folder, 'match' => $match,
            'conditions' => $conditions, 'position' => (int) FolderSuggestRule::max('position') + 1]);
    }

    private function mode(string $mode): void
    {
        Config::setConfigValueOf(FolderSuggester::MODE, $mode);
    }

    public function test_conditions_ignore_case_accents_and_spaces_and_look_at_their_own_field(): void
    {
        $texts = SuggestRules::texts('ΑΙΤΗΣΗ  κανονικής άδειας', 'Σχολείο Δοκιμής <School@Dokimi.Example.gr>', ['Βεβαίωση.pdf', 'email_20261112_103626.eml']);

        $this->assertSame('school@dokimi.example.gr', $texts['address']);
        $this->assertSame(['Σχολείο Δοκιμής'], $texts['name']);
        $this->assertSame(['Βεβαίωση.pdf'], $texts['file'], 'not the saved e-mail file');

        $yes = [
            ['field' => 'subject', 'op' => 'contains', 'value' => 'κανονικης αδεια'],
            ['field' => 'subject', 'op' => 'starts', 'value' => 'αίτηση κανονικής'],
            ['field' => 'subject', 'op' => 'equals', 'value' => 'Αίτηση κανονικής άδειας'],
            ['field' => 'address', 'op' => 'contains', 'value' => '@dokimi.example.gr'],
            ['field' => 'name', 'op' => 'equals', 'value' => 'σχολειο δοκιμης'],
            ['field' => 'file', 'op' => 'starts', 'value' => 'βεβαιωση'],
            ['field' => 'subject', 'op' => 'regex', 'value' => '^αιτηση\s+κανονικής'],   // case does not count
        ];
        foreach ($yes as $c) {
            $this->assertTrue(SuggestRules::matches([$c], 'all', $texts), SuggestRules::describe($c));
        }
        $no = [
            ['field' => 'subject', 'op' => 'equals', 'value' => 'αίτηση'],
            ['field' => 'name', 'op' => 'contains', 'value' => 'άδεια'],          // the subject's word, not the name's
            ['field' => 'file', 'op' => 'contains', 'value' => 'email'],          // the e-mail file is not looked at
            ['field' => 'subject', 'op' => 'regex', 'value' => 'αδεια'],           // accents count in a regular expression
        ];
        foreach ($no as $c) {
            $this->assertFalse(SuggestRules::matches([$c], 'all', $texts), SuggestRules::describe($c));
        }

        // all / any
        $this->assertFalse(SuggestRules::matches([$yes[0], $no[0]], 'all', $texts));
        $this->assertTrue(SuggestRules::matches([$yes[0], $no[0]], 'any', $texts));
        $this->assertFalse(SuggestRules::matches([], 'any', $texts), 'no condition never matches');
    }

    public function test_a_rule_is_checked_before_it_is_saved_and_a_slow_pattern_is_refused(): void
    {
        $ok = ['name' => 'Άδειες', 'folder' => 'φ1.1', 'match' => 'all', 'conditions' => [['field' => 'subject', 'op' => 'regex', 'value' => '(άδεια|αδεια)']]];
        $this->assertSame([], SuggestRules::errors($ok));
        $this->assertSame('Φ.1.1', SuggestRules::folder('φ1.1'), 'the folder as it is in the list');

        $errors = SuggestRules::errors(['name' => '', 'folder' => 'Φ.999', 'match' => 'x', 'conditions' => [
            ['field' => 'subject', 'op' => 'regex', 'value' => '(άδεια'],
            ['field' => 'subject', 'op' => 'regex', 'value' => '(a+)+$'],
            ['field' => 'subject', 'op' => 'contains', 'value' => '  '],
            ['field' => 'body', 'op' => 'contains', 'value' => 'x'],
        ]]);
        $this->assertSame(['name', 'folder', 'match', 'conditions.0.value', 'conditions.1.value', 'conditions.2.value', 'conditions.3.value'], array_keys($errors));
        $this->assertStringContainsString('δεν είναι σωστή', $errors['conditions.0.value']);
        $this->assertStringContainsString('πολύ αργή', $errors['conditions.1.value']);
        $this->assertSame('Δεν υπάρχει τέτοιος φάκελος.', $errors['folder']);

        // a pattern that runs past the limits on a real text only fails to match: no error, no long wait
        $started = microtime(true);
        $this->assertFalse(SuggestRules::matches([['field' => 'subject', 'op' => 'regex', 'value' => '(\w+\s?)+$']], 'all',
            SuggestRules::texts(str_repeat('λέξη ', 60).'!', null)));
        $this->assertLessThan(1.0, microtime(true) - $started);
        $this->assertSame((string) ini_get('pcre.backtrack_limit'), (string) ini_get('pcre.backtrack_limit'), 'limits restored');
    }

    public function test_the_first_matching_rule_wins_over_learning_in_both_modes_and_off_shows_nothing(): void
    {
        // learned: «άδεια» → Φ.1.2
        $day = CarbonImmutable::parse('2026-10-01');
        for ($i = 0; $i < 4; $i++) {
            Protocol::factory()->create(['protocoldate' => $day->addDays($i)->format('Y-m-d'), 'fakelos' => 'Φ.1.2', 'thema' => 'Αίτηση άδειας']);
        }
        FolderSuggester::learn(null, null);
        $this->mode('learn');
        Once::flush();
        $this->assertSame('Φ.1.2', FolderSuggestion::for('Αίτηση άδειας', null)['fakelos'], 'learning, no rule yet');

        $this->rule('Φ.1.1', [['field' => 'subject', 'op' => 'contains', 'value' => 'άδεια']]);
        $this->rule('Φ.1', [['field' => 'subject', 'op' => 'contains', 'value' => 'αίτηση']]);
        $s = FolderSuggestion::for('Αίτηση άδειας', null);
        $this->assertSame(['Φ.1.1', 'Κανόνας Φ.1.1'], [$s['fakelos'], $s['rule']], 'the first rule, before learning');

        // a rule switched off, or whose folder is gone: the next one
        FolderSuggestRule::where('folder', 'Φ.1.1')->update(['active' => false]);
        Once::flush();
        $this->assertSame('Φ.1', FolderSuggestion::for('Αίτηση άδειας', null)['fakelos']);
        FolderSuggestRule::where('folder', 'Φ.1.1')->update(['active' => true]);
        \App\Models\Keepvalue::where('fakelos', 'Φ.1.1')->delete();
        Once::flush();
        $this->assertSame('Φ.1', FolderSuggestion::for('Αίτηση άδειας', null)['fakelos']);

        // «rules only»: rules yes, learning no
        $this->mode('rules');
        $this->assertSame('Φ.1', FolderSuggestion::for('Αίτηση άδειας', null)['fakelos']);
        $this->assertNull(FolderSuggestion::for('Άδεια', null), 'no rule matches, learning is not asked');
        $this->mode('');
        $this->assertNull(FolderSuggestion::for('Αίτηση άδειας', null), 'off: nothing');
    }

    public function test_the_form_shows_a_rules_suggestion_with_its_name(): void
    {
        $this->mode('rules');
        $this->rule('Φ.1', [['field' => 'address', 'op' => 'equals', 'value' => 'syllogos@dokimi.example.gr']], 'all', ['name' => 'Σύλλογος']);

        $html = Livewire::actingAs($this->writer())->test(\App\Livewire\ProtocolForm::class)
            ->set('form.in_arxi_ekdosis', 'Σύλλογος <syllogos@dokimi.example.gr>')->html();

        $this->assertMatchesRegularExpression('/folder-suggestion-take[^>]*>\s*<span class="fw-semibold">Φ\.1<\/span>/u', $html);
        $this->assertStringContainsString('Από τον κανόνα «Σύλλογος» του διαχειριστή', html_entity_decode($html));
    }

    public function test_the_administrator_adds_tries_changes_orders_and_deletes_rules_and_the_history_keeps_them(): void
    {
        foreach ([['Αίτηση άδειας', 'Φ.1.1'], ['Αίτηση μετάθεσης', 'Φ.1.2'], ['Πρόσκληση', 'Φ.1']] as [$thema, $folder]) {
            $p = Protocol::factory()->create(['thema' => $thema, 'fakelos' => $folder]);
            Attachment::factory()->create(['protocol_id' => $p->id, 'name' => 'Έντυπο.pdf']);
        }
        $page = Livewire::actingAs($this->admin())->test(FolderSuggestions::class);
        $this->assertStringContainsString('Κανένας κανόνας ακόμη', $page->html());

        // refused, at its fields
        $page->call('newRule')->call('saveRule')->assertHasErrors(['rule.name', 'rule.folder', 'rule.conditions.0.value']);
        $this->assertSame(0, FolderSuggestRule::count());

        // «Δοκιμή» on the last protocols, nothing saved
        $page->set('rule.name', 'Αιτήσεις')->set('rule.folder', 'φ1.1')->set('rule.conditions.0.value', 'αιτηση')->call('tryRule')->assertHasNoErrors();
        $this->assertSame(['of' => 3, 'matched' => 2, 'same' => 1], array_intersect_key($page->get('tried'), ['of' => 0, 'matched' => 0, 'same' => 0]));
        $this->assertStringContainsString('ταιριάζει με', $page->html());
        $this->assertSame(0, FolderSuggestRule::count());

        // a second condition on the file name, any of them; saved
        $page->call('addCondition')->set('rule.conditions.1.field', 'file')->set('rule.conditions.1.value', 'έντυπο')->set('rule.match', 'any')
            ->call('saveRule')->assertHasNoErrors();
        $rule = FolderSuggestRule::sole();
        $this->assertSame(['Αιτήσεις', 'Φ.1.1', 'any'], [$rule->name, $rule->folder, $rule->match]);
        $this->assertCount(2, $rule->conditions);
        $this->assertNull($page->get('rule'), 'the form closes');

        // changed, a second one, ordered, switched off, deleted
        $page->call('editRule', $rule->id)->set('rule.name', 'Αιτήσεις εκπαιδευτικών')->call('saveRule')->assertHasNoErrors();
        $page->call('newRule')->set('rule.name', 'Προσκλήσεις')->set('rule.folder', 'Φ.1')->set('rule.conditions.0.value', 'πρόσκληση')->call('saveRule');
        $second = FolderSuggestRule::where('name', 'Προσκλήσεις')->sole();
        $page->call('moveRule', $second->id, -1);
        $this->assertSame(['Προσκλήσεις', 'Αιτήσεις εκπαιδευτικών'], FolderSuggestRule::orderBy('position')->pluck('name')->all());
        $page->call('toggleRule', $second->id);
        $this->assertFalse($second->fresh()->active);
        $page->call('deleteRule', $rule->id);
        $this->assertSame(['Προσκλήσεις'], FolderSuggestRule::pluck('name')->all());

        // the history: every change, as the page and the CSV show it (AuditPresenter::changes; Codex review on #209)
        $entries = AuditEntry::where('entity_type', 'folder_suggest_rule')->orderBy('id')->get();
        $this->assertSame(['created', 'updated', 'created', 'updated', 'updated', 'updated', 'deleted'], $entries->pluck('action')->all(),
            'added, renamed, a second added, the two swapped places, switched off, deleted');
        $shown = fn (AuditEntry $e) => array_column(\App\Services\Audit\AuditPresenter::changes($e, false), 2, 0);
        $this->assertEquals(['Όνομα κανόνα' => 'Αιτήσεις', 'Φάκελος' => 'Φ.1.1', 'Αν ισχύει' => 'μία από τις συνθήκες',
            'Συνθήκες' => 'Θέμα περιέχει «αιτηση» ή Όνομα αρχείου περιέχει «έντυπο»', 'Ενεργός' => 'ναι'], $shown($entries[0]), 'a new rule whole');
        $this->assertSame(['Αιτήσεις', 'Αιτήσεις εκπαιδευτικών'], $entries[1]->changes['name']);
        $this->assertSame(['name'], array_keys($entries[1]->changes), 'only what changed');
        $this->assertEquals([[2, 1], [1, 2]], [$entries[3]->changes['position'], $entries[4]->changes['position']], 'the order');
        $this->assertSame([true, false], $entries[5]->changes['active']);
        $deleted = array_column(\App\Services\Audit\AuditPresenter::changes($entries[6], false), 1, 0);
        $this->assertSame('Θέμα περιέχει «αιτηση» ή Όνομα αρχείου περιέχει «έντυπο»', $deleted['Συνθήκες'], 'a deleted rule: what it matched');
        $this->assertStringEndsWith('Αιτήσεις εκπαιδευτικών → Φ.1.1', \App\Services\Audit\AuditPresenter::subject($entries[6]));

        // a rule whose folder is gone is flagged
        \App\Models\Keepvalue::where('fakelos', 'Φ.1')->delete();
        $this->assertStringContainsString('δεν υπάρχει', Livewire::actingAs($this->admin())->test(FolderSuggestions::class)->html());
    }

    public function test_only_administrators_change_rules(): void
    {
        $rule = $this->rule('Φ.1', [['field' => 'subject', 'op' => 'contains', 'value' => 'x']]);
        foreach (['writer', 'reader'] as $role) {
            Livewire::actingAs($this->{$role}())->test(FolderSuggestions::class)->assertForbidden();
        }
        $this->assertTrue($rule->fresh()->active);
    }
}

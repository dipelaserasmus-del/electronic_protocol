<?php

namespace Tests\Feature;

use App\Livewire\EmailInbox;
use App\Livewire\SendersPage;
use App\Livewire\SearchResults;
use App\Models\AuditEntry;
use App\Models\Protocol;
use App\Models\KnownSender;
use App\Services\Folders\Suggestions\Features;
use App\Services\Folders\Suggestions\SuggestRules;
use App\Services\Integrity\Rules\DuplicateRule;
use App\Services\Mail\EmailRegistration;
use App\Services\Senders\SenderList;
use App\Services\Senders\SenderNames;
use App\Services\Search\ProtocolSearch;
use App\Services\Search\QueryParser;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Tests\Support\FakeMailbox;

/** FR03: the senders' designated names (Ρυθμίσεις → «Ονομασίες αποστολέων»). Invented senders and addresses. */
class SenderNamesTest extends FeatureTestCase
{
    private const NAME = '1ο Δημοτικό Σχολείο Αγίου Νικολάου';

    private const SENT_AS = '1o DHMOTIKO SCHOLEIO AGIOU';

    private function sender(string $name = self::NAME, array $addresses = ['dim1@dokimi.example.gr'], array $aliases = [self::SENT_AS]): KnownSender
    {
        return KnownSender::create(['name' => $name, 'addresses' => $addresses, 'aliases' => $aliases]);
    }

    private function names(): SenderNames
    {
        return app(SenderNames::class);
    }

    private function sentBy(string $sender, array $more = []): Protocol
    {
        return Protocol::factory()->create(['in_arxi_ekdosis' => $sender, 'thema' => 'Έγγραφο'] + $more);
    }

    /** @return list<int> */
    private function found(string $typed, $user = null): array
    {
        return app(ProtocolSearch::class)->query((new QueryParser())->parseBox($typed), $user ?? $this->admin())->pluck('id')->sort()->values()->all();
    }

    public function test_a_listed_senders_email_gets_the_designated_name_and_every_other_sender_stays(): void
    {
        $sent = self::SENT_AS.' <dim1@dokimi.example.gr>';
        $this->assertSame($sent, $this->names()->sender($sent), 'an empty list changes nothing');
        $this->sender();

        $this->assertSame(self::NAME.' <dim1@dokimi.example.gr>', $this->names()->sender($sent));
        $this->assertSame(self::NAME.' <dim1@dokimi.example.gr>', $this->names()->sender('Γραμματεία <DIM1@dokimi.example.gr>'), 'by its address, whatever name');
        $this->assertSame(self::NAME.' <dim1@dokimi.example.gr>', $this->names()->sender('dim1@dokimi.example.gr'));
        $this->assertSame(self::NAME.' <allo@dokimi.example.gr>', $this->names()->sender('1o dhmotiko  scholeio agiou <allo@dokimi.example.gr>'), 'by its other name, another address');
        foreach (['', 'Υπουργείο <info@ypourgeio.example.gr>', self::SENT_AS.' GEORGIOU <x@dokimi.example.gr>'] as $other) {
            $this->assertSame($other, $this->names()->sender($other));
        }

        $summary = ['subject' => 'Θ', 'date' => null, 'from_name' => self::SENT_AS, 'from_email' => 'dim1@dokimi.example.gr', 'reply_to' => null, 'attachments' => []];
        $form = EmailRegistration::defaults($summary + ['text' => '', 'html' => ''], $this->writer());
        $this->assertSame(self::NAME.' <dim1@dokimi.example.gr>', $form['in_arxi_ekdosis']);
        $this->assertSame('dim1@dokimi.example.gr', $form['reply_to_email'], 'the receipt goes where it went');
    }

    public function test_a_name_that_may_be_two_senders_is_not_decided_without_the_address(): void
    {
        $one = $this->sender();
        $this->sender('1ο Δημοτικό Σχολείο Αγίου Γεωργίου', ['dim2@dokimi.example.gr'], []);

        $this->assertSame(['1ο Δημοτικό Σχολείο Αγίου Γεωργίου'], $this->names()->alsoFits(self::SENT_AS, $one->id), 'the other one, though written in Greek');
        $this->assertNull($this->names()->of(self::SENT_AS.' <allo@dokimi.example.gr>'));
        $this->assertSame($one->id, $this->names()->of(self::SENT_AS.' <dim1@dokimi.example.gr>')?->id);
        $this->assertSame('1ο Δημοτικό Σχολείο Αγίου Γεωργίου', $this->names()->of(self::SENT_AS.' <dim2@dokimi.example.gr>')?->name, 'the address decides');
        $this->assertSame([], $this->names()->alsoFits('1o DHMOTIKO SCHOLEIO AGIOU NIKOLAOU', $one->id));
    }

    public function test_the_designated_name_finds_the_protocols_registered_under_the_other_names(): void
    {
        $byAddress = $this->sentBy('Grammateia <dim1@dokimi.example.gr>');
        $byAlias = $this->sentBy(str_replace(' ', '  ', self::SENT_AS).' <unlisted@dokimi.example.gr>');   // repeated spaces too (Codex review on #460)
        $new = $this->sentBy(self::NAME.' <dim1@dokimi.example.gr>');
        $others = [$this->sentBy('2o DHMOTIKO SCHOLEIO <dim2@dokimi.example.gr>'), $this->sentBy(self::SENT_AS.' <dim2@dokimi.example.gr>'),
            $this->sentBy(self::SENT_AS.' GEORGIOU'), $this->sentBy('')];
        $this->assertSame([$new->id], $this->found(self::NAME), 'before the sender is listed');
        $this->sender();
        $this->sender('2ο Δημοτικό Σχολείο Αγίου Νικολάου', ['dim2@dokimi.example.gr'], []);

        $mine = [$byAddress->id, $byAlias->id, $new->id];
        foreach ([self::NAME, '1ο δημοτικο αγιου νικολαου', '"1ο Δημοτικό Σχολείο"', 'από:"1ο Δημοτικό"', '=1ο =Δημοτικό'] as $typed) {
            $this->assertSame($mine, $this->found($typed), $typed);
        }
        foreach (['1o Δημοτικό', '=1o Δημοτικό'] as $typed) {   // the Latin «o»
            $this->assertSame($mine, array_values(array_intersect($mine, $this->found($typed))), $typed);
        }
        $this->assertSame([$others[0]->id, $others[1]->id], $this->found('2ο Δημοτικό'), 'the address decides whose a shared name is');
        $this->assertSame([], $this->found('1ο Γυμνάσιο'));
        $this->sender('77ο Νηπιαγωγείο', ['nip@dokimi.example.gr'], []);
        $seventh = $this->sentBy('Nipiagogeio <nip@dokimi.example.gr>', ['protocolnum' => 5]);
        $this->assertNotContains($seventh->id, $this->found('77'), 'a number alone does not bring the 77th sender');
        $this->assertSame([$seventh->id], $this->found('77ο'));
        $this->assertSame($mine, $this->found(self::NAME), 'nothing stored was changed');
        $this->assertSame('Grammateia <dim1@dokimi.example.gr>', $byAddress->fresh()->in_arxi_ekdosis);
    }

    public function test_the_search_still_shows_only_what_the_user_may_see_and_says_why(): void
    {
        $this->sender();
        $writer = $this->writer();
        $mine = $this->sentBy(self::SENT_AS.' <dim1@dokimi.example.gr>', ['user_id' => $writer->id]);
        $other = $this->sentBy(self::SENT_AS.' <dim1@dokimi.example.gr>', ['user_id' => $this->admin()->id]);
        $this->setting('limitProtocolAccessList', 1);
        $this->assertSame([$mine->id], $this->found(self::NAME, $writer));
        $this->assertSame([$mine->id, $other->id], $this->found(self::NAME));

        $html = Livewire::withQueryParams(['q' => 'Νικολάου'])->actingAs($this->admin())->test(SearchResults::class)->assertOk()->html();
        $this->assertStringContainsString('sender-name', $html);
        $this->assertStringContainsString('<mark><strong>Νικολάου</strong></mark>', $html);
        $this->actingAs($this->admin())->getJson('/search/suggest?q='.urlencode('Νικολάου'))->assertOk()
            ->assertJsonPath('items.0.from', self::NAME.' · '.self::SENT_AS.' <dim1@dokimi.example.gr>');
    }

    public function test_folder_suggestions_rules_and_duplicates_take_a_senders_names_as_one_sender(): void
    {
        $old = self::SENT_AS.' <dim1@dokimi.example.gr>';
        $new = self::NAME.' <dim1@dokimi.example.gr>';
        $rule = [['field' => 'name', 'op' => 'contains', 'value' => 'DHMOTIKO']];
        $a = $this->sentBy($old, ['thema' => 'Αίτηση', 'in_num' => '55', 'in_date' => '2026-12-01', 'protocoldate' => '2026-12-01', 'etos' => 2026]);
        $b = $this->sentBy($new, ['thema' => 'Άλλο', 'in_num' => '55', 'in_date' => '2026-12-02', 'protocoldate' => '2026-12-02', 'etos' => 2026]);
        $days = [CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31')];
        $this->assertNotSame(Features::ofListed('Θ', $old), Features::ofListed('Θ', $new));
        $this->assertFalse(SuggestRules::matches($rule, 'all', SuggestRules::texts('Θ', $new)));
        $this->assertCount(0, (new DuplicateRule())->findings(...$days));
        $this->sender();

        $this->assertSame(Features::ofListed('Θ', $old), Features::ofListed('Θ', $new));
        $this->assertTrue(SuggestRules::matches($rule, 'all', SuggestRules::texts('Θ', $new)), 'a rule written for the old name still works');
        $this->assertTrue(SuggestRules::matches([['field' => 'name', 'op' => 'equals', 'value' => self::NAME]], 'all', SuggestRules::texts('Θ', $old)));
        $this->assertCount(1, (new DuplicateRule())->findings(...$days));
        // Codex review on #460: the other name alone, or another address of the sender
        $a->update(['in_arxi_ekdosis' => self::SENT_AS]);
        $this->assertCount(1, (new DuplicateRule())->findings(...$days));
        KnownSender::sole()->update(['addresses' => ['dim1@dokimi.example.gr', 'b@dokimi.example.gr'], 'aliases' => []]);
        $a->update(['in_arxi_ekdosis' => 'X <b@dokimi.example.gr>']);
        $this->assertCount(1, (new DuplicateRule())->findings(...$days));
    }

    public function test_the_administrator_adds_changes_and_removes_a_sender(): void
    {
        $page = Livewire::actingAs($this->admin())->test(SendersPage::class)->assertSee('Κανένας αποστολέας στη λίστα ακόμη')
            ->call('add')->call('save')->assertHasErrors('sender.name')
            ->set('sender.name', '  1o  Δημοτικό Σχολείο Αγίου Νικολάου ')->call('save')->assertHasErrors('sender.addresses')
            ->set('sender.addresses', "Dim1@Dokimi.example.gr\nοχι")->call('save')->assertHasErrors('sender.addresses')
            ->set('sender.addresses', 'Dim1@Dokimi.example.gr')->set('sender.aliases', self::SENT_AS." <dim1@dokimi.example.gr>\n\n".self::SENT_AS)
            ->call('save')->assertHasNoErrors()->assertSet('known_sender', null)->assertSee(self::NAME);
        $s = KnownSender::sole();
        $this->assertSame([self::NAME, ['dim1@dokimi.example.gr'], [self::SENT_AS]], [$s->name, $s->addresses, $s->aliases], 'the Latin «o» of 1ο too');

        // the same name, address, or another sender's name as an other name: refused
        $page->call('add')->set('sender.name', '1ο δημοτικό σχολείο αγίου νικολαου')->set('sender.addresses', 'dim1@dokimi.example.gr')
            ->call('save')->assertHasErrors(['sender.name', 'sender.addresses'])
            ->set('sender.name', '2ο Δημοτικό')->set('sender.addresses', 'dim2@dokimi.example.gr')->set('sender.aliases', self::NAME)
            ->call('save')->assertHasErrors('sender.aliases')
            ->set('sender.name', '1ο Δημοτικό Σχολείο Αγίου Γεωργίου')->set('sender.aliases', '')->call('save')->assertHasNoErrors()
            ->assertSee('Ταιριάζει και σε: 1ο Δημοτικό Σχολείο Αγίου Γεωργίου');

        $page->set('search', 'γεωργιου')->assertDontSee('dim1@')->assertSee('dim2@')->set('search', '')
            ->call('edit', $s->id)->set('sender.aliases', '')->call('save')->assertHasNoErrors()->call('delete', $s->id);
        $this->assertSame(1, KnownSender::count());
        $this->assertSame(['created', 'created', 'updated', 'deleted'], AuditEntry::where('entity_type', 'known_sender')->orderBy('id')->pluck('action')->all());
        $this->actingAs($this->admin())->get('/history')->assertOk()->assertSee('Ονομασία αποστολέα '.self::NAME);
        $this->actingAs($this->admin())->get('/settings?section=senders')->assertOk()->assertSee('Ονομασίες αποστολέων');
    }

    public function test_many_at_once_all_or_none_and_the_csv_reads_back(): void
    {
        $this->sender();
        // copied from Excel: tabs, the titles, an empty line, a sender of the list with one more address
        $done = SenderList::import("Ονομασία\tE-mail\tΆλλες ονομασίες\n".self::NAME."\tb@dokimi.example.gr\t\n\n2ο Δημοτικό\tdim2@dokimi.example.gr, c@dokimi.example.gr\t2o DHMOTIKO | \"2nd\"\n");
        $this->assertSame(['added' => 1, 'changed' => 1, 'same' => 0, 'errors' => []], $done);
        $this->assertSame(['dim1@dokimi.example.gr', 'b@dokimi.example.gr'], KnownSender::where('name', self::NAME)->sole()->addresses, 'nothing is taken out');
        $this->assertSame(['dim2@dokimi.example.gr', 'c@dokimi.example.gr'], KnownSender::where('name', '2ο Δημοτικό')->sole()->addresses);

        // one wrong line: nothing is saved
        $done = SenderList::import("3ο Δημοτικό;dim3@dokimi.example.gr;\n4ο Δημοτικό;dim3@dokimi.example.gr;\n5ο Δημοτικό;λάθος;\n");
        $this->assertCount(2, $done['errors']);
        $this->assertStringStartsWith('Γραμμή 2: ', $done['errors'][0]);
        $this->assertSame(2, KnownSender::count());
        $this->assertSame(['Δεν υπάρχει καμία γραμμή.'], SenderList::import(" \n")['errors']);

        // the CSV, into an empty list (the new version after the move)
        $csv = SenderList::csv();
        $this->assertStringStartsWith("\u{FEFF}", $csv);
        $was = KnownSender::orderBy('name')->get(['name', 'addresses', 'aliases'])->toArray();
        $this->assertSame(2, SenderList::import($csv)['same']);
        KnownSender::query()->delete();
        app()->forgetInstance(SenderNames::class);
        $this->assertSame(2, SenderList::import($csv)['added']);
        $this->assertSame($was, KnownSender::orderBy('name')->get(['name', 'addresses', 'aliases'])->toArray());

        Livewire::actingAs($this->admin())->test(SendersPage::class)->call('openMany')->set('many', 'Χωρίς τίποτα')->call('addMany')
            ->assertSee('Δεν αποθηκεύτηκε τίποτα')->set('many', "6ο Δημοτικό\tdim6@dokimi.example.gr")->call('addMany')->assertSet('manyOpen', false)
            ->call('download')->assertFileDownloaded();
        $this->assertSame(3, KnownSender::count());
    }

    public function test_the_inbox_offers_the_designated_name_says_how_it_came_and_saves_what_the_user_leaves(): void
    {
        $this->sender();
        $this->setting('defaultImapEmail', 'default');
        $this->setting('protocolValidate', 0);
        config(['imap.deferred_inbox' => false]);
        $mailbox = FakeMailbox::install($this->app);
        $mail = fn (string $from) => "From: $from\r\nTo: protocol@sender.test\r\nSubject: Documents\r\nDate: Tue, 22 Dec 2026 10:00:00 +0200\r\nMessage-ID: <".md5($from)
            ."@dokimi.example.gr>\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nText\r\n";
        $mailbox->messages[1] = $mail('"'.self::SENT_AS.'" <dim1@dokimi.example.gr>');
        $mailbox->messages[3] = $mail('dim1@dokimi.example.gr');
        $mailbox->messages[2] = $mail('"Some Office" <office@dokimi.example.gr>');

        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class)
            ->assertSet('forms.1.in_arxi_ekdosis', self::NAME.' <dim1@dokimi.example.gr>')
            ->assertSet('forms.2.in_arxi_ekdosis', 'Some Office <office@dokimi.example.gr>')
            ->assertSee('Αυτόματα διορθωμένο. Επαναφορά;')->assertSee(self::SENT_AS.'</button>', false)
            // FR11: the e-mail has no name at all
            ->assertSet('forms.3.in_arxi_ekdosis', self::NAME.' <dim1@dokimi.example.gr>');
        $notes = fn () => substr_count($page->html(), 'sender-corrected');
        $this->assertSame(2, $notes());
        $this->assertStringContainsString('>dim1@dokimi.example.gr</button>', $page->html());
        // put back, corrected again, and nothing once the user wrote something else
        $page->set('forms.3.in_arxi_ekdosis', 'dim1@dokimi.example.gr')->assertSee('Όπως ήρθε στο e-mail. Διόρθωση;')->assertSee(self::NAME.'</button>', false);
        $page->set('forms.3.in_arxi_ekdosis', 'Κάποιος άλλος');
        $this->assertSame(1, $notes());
        $page->set('forms.1.fakelos', 'Φ.1')->call('register', 1)->assertHasNoErrors();
        $this->assertSame(self::NAME.' <dim1@dokimi.example.gr>', Protocol::where('thema', 'Documents')->sole()->in_arxi_ekdosis);
    }

    /** FR11: the same note when an e-mail file fills the protocol form in */
    public function test_the_form_filled_from_an_e_mail_file_says_the_sender_was_corrected(): void
    {
        $this->sender();
        $eml = fn () => \Illuminate\Http\UploadedFile::fake()->createWithContent('mail.eml', 'From: "'.self::SENT_AS."\" <dim1@dokimi.example.gr>\r\nTo: protocol@sender.test\r\n"
            ."Subject: Documents\r\nDate: Tue, 22 Dec 2026 10:00:00 +0200\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nText\r\n");
        $page = Livewire::actingAs($this->writer())->test(\App\Livewire\ProtocolForm::class)->assertDontSee('Αυτόματα διορθωμένο')->set('picked', [$eml()])
            ->assertSet('form.in_arxi_ekdosis', self::NAME.' <dim1@dokimi.example.gr>')->assertSee('Αυτόματα διορθωμένο. Επαναφορά;')->assertSee(self::SENT_AS.'</button>', false)
            ->set('form.in_arxi_ekdosis', self::SENT_AS.' <dim1@dokimi.example.gr>')->assertSee('Όπως ήρθε στο e-mail. Διόρθωση;');
        $page->call('removeUpload', 0)->assertDontSee('Όπως ήρθε στο e-mail');

        // what the user had typed stays, without a note
        Livewire::actingAs($this->writer())->test(\App\Livewire\ProtocolForm::class)->set('form.in_arxi_ekdosis', 'Κάποιος')->set('picked', [$eml()])
            ->assertSet('form.in_arxi_ekdosis', 'Κάποιος')->assertDontSee('Αυτόματα διορθωμένο');
    }
}

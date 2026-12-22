<?php

namespace Tests\Feature;

use App\Livewire\ContactsPage;
use App\Models\AuditEntry;
use App\Models\Config;
use App\Models\Contact;
use App\Models\ContactGroup;
use App\Models\KnownSender;
use App\Models\User;
use App\Services\Contacts\ContactFiles;
use App\Services\Contacts\Directory;
use App\Support\ContactsMode;
use App\Support\Navigation;
use Livewire\Livewire;

/** FR02: the directory of contacts (Διαχείριση → «Επαφές») and the setting that turns it on. Invented contacts and addresses. */
class ContactsTest extends FeatureTestCase
{
    private const LDIF = <<<'L'
        dn: cn=Dimotiko Ena,mail=dim1@dokimi.example.gr
        objectclass: top
        objectclass: person
        objectclass: mozillaAbPersonAlpha
        cn:: MW8gzpTOt868zr/PhM65zrrPjCDOo8+Hzr/Ou861zq/OvyDOlM6/zrrOuc68z47OvQ==
        mail: Dim1@dokimi.example.gr
        mozillaNickname: 1o DS

        dn: cn=Nipio,mail=nip1@dokimi.example.gr
        objectclass: person
        cn: Nipio
        mail: nip1@dokimi.example.gr
        mozillaSecondEmail: nip1b@dokimi.ex
         ample.gr

        dn:: Y249zpHOoM6fzqXOo86ZzpHOoSxtYWlsPQ==
        objectclass: person
        cn: Without address

        dn: cn=lista
        objectclass: top
        objectclass: groupOfNames
        cn:: zpTOt868zr/PhM65zrrOrA==
        member: cn=Dimotiko Ena,mail=dim1@dokimi.example.gr
        member: cn=Gone,mail=gone@dokimi.example.gr
        L;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setting(ContactsMode::SETTING, ContactsMode::CONTACTS);
    }

    private function contact(string $name, string $address, array $more = []): Contact
    {
        return Contact::create($more + ['name' => $name, 'addresses' => [$address], 'aliases' => []]);
    }

    private function import(string $text, string $into = ''): array
    {
        return ContactFiles::import(ContactFiles::read($text), $into);
    }

    public function test_off_by_default_nothing_is_visible_and_every_way_in_refuses(): void
    {
        $admin = $this->admin();
        $c = $this->contact('1ο Δημοτικό', 'dim1@dokimi.example.gr');

        foreach (['0', '', null, 'something'] as $off) {
            $this->setting(ContactsMode::SETTING, $off);
            $this->assertFalse(ContactsMode::contacts());
        }
        Config::where('key', ContactsMode::SETTING)->delete();   // as an installation that never saved it
        \Illuminate\Support\Facades\Cache::flush();
        $this->assertFalse(ContactsMode::contacts());
        $this->assertSame(ContactsMode::OFF, \App\Support\SettingsCatalog::values()[ContactsMode::SETTING]);

        $this->assertStringNotContainsString('/contacts', json_encode(Navigation::manage($admin), JSON_UNESCAPED_SLASHES));
        $this->actingAs($admin)->get('/contacts')->assertNotFound();
        $this->get('/home')->assertDontSee('/contacts');
        foreach ([['delete', $c->id], ['add'], ['checkSenders'], ['download'], ['downloadLdif']] as $call) {
            $this->setting(ContactsMode::SETTING, ContactsMode::CONTACTS);
            $open = Livewire::actingAs($admin)->test(ContactsPage::class)->assertOk();   // a page opened while it was on
            $this->setting(ContactsMode::SETTING, ContactsMode::OFF);
            $open->call(...$call)->assertStatus(404);
        }
        $this->assertModelExists($c);

        $this->setting(ContactsMode::SETTING, ContactsMode::CONTACTS);
        $this->actingAs($admin)->get('/contacts')->assertOk()->assertSee('dim1@dokimi.example.gr');   // kept while it was off
        $this->assertStringContainsString('/contacts', json_encode(Navigation::manage($admin), JSON_UNESCAPED_SLASHES));
    }

    public function test_only_administrators(): void
    {
        foreach ([$this->manager(), $this->assigner(), $this->writer(), $this->reader()] as $user) {
            $this->actingAs($user)->get('/contacts')->assertForbidden();
            Livewire::actingAs($user)->test(ContactsPage::class)->assertForbidden();
            $this->assertStringNotContainsString('/contacts', json_encode(Navigation::manage($user), JSON_UNESCAPED_SLASHES));
        }
    }

    public function test_a_contact_is_added_changed_and_deleted_and_each_is_in_the_history(): void
    {
        $colleague = $this->writer();
        $group = ContactGroup::create(['name' => 'Όλα τα δημοτικά']);
        $page = Livewire::actingAs($this->admin())->test(ContactsPage::class)->call('add')->call('save')
            ->assertHasErrors(['contact.name', 'contact.addresses'])
            ->set('contact.name', ' 1o  Δημοτικό Σχολείο Δοκιμών')->set('contact.addresses', 'όχι')->call('save')->assertHasErrors('contact.addresses')
            ->set('contact.addresses', "Dim1@dokimi.example.gr\nold@dokimi.example.gr")->set('contact.aliases', "1ο ΔΣ\n1ο Δημοτικό Σχολείο ΔΟΚΙΜΩΝ")
            ->set('contact.code', '901 0001')->set('contact.user_id', (string) $colleague->id)->set('contact.groups', [(string) $group->id, '99999', ['x']])
            ->call('save')->assertHasNoErrors()->assertSet('contact', null)->assertSee('Όλα τα δημοτικά');

        $c = Contact::sole();
        $this->assertSame(['1ο Δημοτικό Σχολείο Δοκιμών', 'school', '9010001', ['dim1@dokimi.example.gr', 'old@dokimi.example.gr'], ['1ο ΔΣ'], $colleague->id],
            [$c->name, $c->kind, $c->code, $c->addresses, $c->aliases, $c->user_id]);
        $this->assertSame('dim1@dokimi.example.gr', $c->address());
        $this->assertSame([$group->id], $c->groups->pluck('id')->all());

        // another with one of its addresses, or its code: refused; with its name: allowed
        $page->call('add')->set('contact.name', '1ο Δημοτικό Σχολείο Δοκιμών')->set('contact.addresses', 'OLD@dokimi.example.gr')->set('contact.code', '9010001')->call('save')
            ->assertHasErrors(['contact.addresses', 'contact.code'])
            ->set('contact.addresses', 'allo@dokimi.example.gr')->set('contact.code', '')->call('save')->assertHasNoErrors();
        $this->assertSame(2, Contact::count());

        $page->call('edit', $c->id)->assertSet('contact.groups', [(string) $group->id])->set('contact.groups', [])->call('save')->assertHasNoErrors();
        $this->assertSame([], $c->fresh()->groups->all());
        $page->call('delete', $c->id);
        $this->assertModelMissing($c);
        $this->assertSame(['created', 'created', 'updated', 'deleted'], AuditEntry::where('entity_type', 'contact')->orderBy('id')->pluck('action')->all());
        $this->assertSame(['groups' => ['Όλα τα δημοτικά', null]], AuditEntry::where('entity_type', 'contact')->where('action', 'updated')->sole()->changes);
    }

    public function test_a_deleted_user_leaves_the_contact(): void
    {
        $user = $this->writer();
        $c = $this->contact('Συνάδελφος', 'x@dokimi.example.gr', ['user_id' => $user->id]);
        User::whereKey($user->id)->delete();
        $this->assertNull($c->fresh()->user_id);
    }

    public function test_groups_are_made_filled_and_deleted_without_their_contacts(): void
    {
        [$a, $b] = [$this->contact('Α', 'a@dokimi.example.gr'), $this->contact('Β', 'b@dokimi.example.gr')];
        $page = Livewire::actingAs($this->admin())->test(ContactsPage::class)->call('addGroup')->call('saveGroup')->assertHasErrors('group.name')
            ->set('group.name', 'Νηπιαγωγεία')->set('group.members', [(string) $a->id, (string) $b->id, '777'])->call('saveGroup')->assertHasNoErrors();
        $g = ContactGroup::sole();
        $this->assertSame(['Α', 'Β'], $g->contacts->pluck('name')->all());
        $page->call('addGroup')->set('group.name', 'ΝΗΠΙΑΓΩΓΕΙΑ')->call('saveGroup')->assertHasErrors('group.name');
        $page->call('editGroup', $g->id)->set('group.members', [(string) $b->id])->call('saveGroup')->assertHasNoErrors();
        $this->assertSame(['Β'], $g->fresh()->contacts->pluck('name')->all());
        $page->call('show', 'contacts')->set('inGroup', (string) $g->id)->assertSee('b@dokimi.example.gr')->assertDontSee('a@dokimi.example.gr')
            ->set('inGroup', 'none')->assertSee('a@dokimi.example.gr')->assertDontSee('b@dokimi.example.gr');
        $page->call('deleteGroup', $g->id);
        $this->assertSame([0, 2], [ContactGroup::count(), Contact::count()]);
        $this->assertSame(['created', 'updated', 'deleted'], AuditEntry::where('entity_type', 'contact_group')->orderBy('id')->pluck('action')->all());
    }

    public function test_an_import_is_shown_before_it_is_done_and_takes_nothing_out(): void
    {
        $old = $this->contact('1ο Δημοτικό Σχολείο Δοκιμών', 'dim1@dokimi.example.gr', ['kind' => 'school', 'aliases' => ['παλιό']]);
        $text = "Ονομασία;E-mail;Άλλες ονομασίες;Είδος;Κωδικός;Ομάδες\n"
            ."1o DHMOTIKO;dim1@dokimi.example.gr|dim1b@dokimi.example.gr;1ο ΔΣ;;9010001;Όλα τα σχολεία|Δημοτικά\n"
            ."2ο Δημοτικό;dim2@dokimi.example.gr;;σχολικη μοναδα;;ΔΗΜΟΤΙΚΆ\n"
            ."Χωρίς e-mail;;;;;\n"
            ."Λάθος;dim3dokimi;;;;\n"
            ."Κάτι;k@dokimi.example.gr;;Πλανήτης;;\n"
            ."Δύο;dim1b@dokimi.example.gr|dim2@dokimi.example.gr;;;;\n"
            ."2ο δημοτικό;other@dokimi.example.gr;;;;\n";
        $page = Livewire::actingAs($this->admin())->test(ContactsPage::class)->call('openMany')->call('import')->set('many', $text)->set('manyGroup', 'Από το Excel')->call('check');
        $plan = $page->get('plan');
        $this->assertSame([2, 1, 0, 3, 4, 1], [$plan['newCount'], $plan['changedCount'], $plan['same'], $plan['groupsCount'], $plan['problemsCount'], $plan['notesCount']]);
        $this->assertSame([1, 0, 0], [Contact::count(), ContactGroup::count(), AuditEntry::where('entity_type', 'contact')->count()], 'only shown');
        $page->set('many', $text.' ')->assertSet('plan', null)->call('import');
        $this->assertSame(1, Contact::count(), 'another text: shown again first');

        $page->call('check')->call('import')->assertSet('manyOpen', false);
        $old->refresh();
        $this->assertSame(['1ο Δημοτικό Σχολείο Δοκιμών', 'school', '9010001', ['dim1@dokimi.example.gr', 'dim1b@dokimi.example.gr'], ['παλιό', '1o DHMOTIKO', '1ο ΔΣ']],
            [$old->name, $old->kind, $old->code, $old->addresses, $old->aliases]);
        $this->assertEqualsCanonicalizing(['Από το Excel', 'Δημοτικά', 'Όλα τα σχολεία'], $old->groups->pluck('name')->all());
        $this->assertEquals(['Από το Excel' => 3, 'Δημοτικά' => 2, 'Όλα τα σχολεία' => 1], ContactGroup::withCount('contacts')->orderBy('name')->pluck('contacts_count', 'name')->all());

        // the list written out reads back unchanged, also a name Excel would take for a formula
        $this->contact('=1+1', 'formula@dokimi.example.gr');
        $csv = ContactFiles::csv();
        $again = $this->import($csv);
        $this->assertSame([[], [], 4, []], [$again['new'], $again['changed'], $again['same'], $again['problems']]);
        ContactGroup::query()->delete();
        Contact::query()->delete();
        $this->import($csv);
        $this->assertSame($csv, ContactFiles::csv());
    }

    public function test_a_thunderbird_address_book_comes_in_with_its_lists_and_goes_out_again(): void
    {
        $text = implode("\n", array_map('trim', explode("\n", self::LDIF)));
        $text = str_replace("dokimi.ex\nample", "dokimi.ex\n ample", $text);
        $done = $this->import(str_replace("\n", "\r\n", $text));
        $this->assertSame(['1ο Δημοτικό Σχολείο Δοκιμών', 'Nipio'], $done['new']);
        $this->assertCount(1, $done['problems']);
        $this->assertStringContainsString('Without address', $done['problems'][0]);
        $this->assertStringContainsString('1 μέλος δεν βρέθηκε', $done['notes'][0]);
        $this->assertSame(['nip1@dokimi.example.gr', 'nip1b@dokimi.example.gr'], Contact::where('name', 'Nipio')->sole()->addresses);
        $g = ContactGroup::sole();
        $this->assertSame(['Δημοτικά', ['1ο Δημοτικό Σχολείο Δοκιμών']], [$g->name, $g->contacts->pluck('name')->all()]);

        $ldif = ContactFiles::ldif();
        $this->assertStringContainsString("objectclass: groupOfNames\ncn:: ", $ldif);
        $this->assertSame(1, preg_match('/^[\x20-\x7e\n]*$/', $ldif), 'plain letters only: the rest as base64');
        $same = $this->import($ldif);
        $this->assertSame([[], [], 2], [$same['new'], $same['changed'], $same['same']]);
        ContactGroup::query()->delete();
        Contact::query()->delete();
        $this->import($ldif);
        $this->assertSame($ldif, ContactFiles::ldif());
    }

    public function test_a_group_without_contacts_survives_the_way_out_and_in(): void
    {
        Directory::saveGroup(null, 'Κενή ομάδα', []);
        $this->contact('Α', 'a@dokimi.example.gr');
        $ldif = ContactFiles::ldif();
        ContactGroup::query()->delete();
        $this->assertSame(['Κενή ομάδα'], ContactFiles::plan(ContactFiles::read($ldif))['groups']);
        $this->assertSame(0, ContactGroup::count());
        ContactFiles::import(ContactFiles::read($ldif));
        ContactFiles::import(ContactFiles::read($ldif));
        $this->assertSame(['Κενή ομάδα' => 0], ContactGroup::withCount('contacts')->pluck('contacts_count', 'name')->all());
    }

    public function test_thunderbirds_csv_in_english_and_in_greek(): void
    {
        $this->import("First Name,Last Name,Display Name,Nickname,Primary Email,Secondary Email\nΝίκη,Δοκιμή,,,niki@dokimi.example.gr,\n,,\"Τμήμα Α, Προσωπικό\",ΤΑ,tma@dokimi.example.gr,tma2@dokimi.example.gr\n,,,,only@dokimi.example.gr,\n");
        $this->assertEqualsCanonicalizing(['Νίκη Δοκιμή', 'only@dokimi.example.gr', 'Τμήμα Α, Προσωπικό'], Contact::pluck('name')->all());
        $this->assertSame(['tma@dokimi.example.gr', 'tma2@dokimi.example.gr'], Contact::where('name', 'like', 'Τμήμα%')->sole()->addresses);
        $done = $this->import("Όνομα,Επώνυμο,Εμφανιζόμενο όνομα,Ψευδώνυμο,Κύρια διεύθυνση email\nΆννα,Δοκιμή,Άννα Δοκιμή,,anna@dokimi.example.gr\n");
        $this->assertSame(['Άννα Δοκιμή'], $done['new']);
    }

    public function test_the_listed_senders_become_contacts_without_typing_them_again(): void
    {
        KnownSender::create(['name' => '1ο Δημοτικό', 'addresses' => ['dim1@dokimi.example.gr'], 'aliases' => ['1o DHMOTIKO']]);
        KnownSender::create(['name' => 'Χωρίς διεύθυνση', 'addresses' => [], 'aliases' => ['xx']]);
        Livewire::actingAs($this->admin())->test(ContactsPage::class)->call('checkSenders')->assertSet('plan.newCount', 1)->set('manyGroup', 'Σχολεία')->set('manyKind', 'school')->call('import');
        $this->assertSame(['1ο Δημοτικό', ['1o DHMOTIKO'], 'Σχολεία', 'school'], [Contact::sole()->name, Contact::sole()->aliases, Contact::sole()->groups->sole()->name, Contact::sole()->kind]);
    }

    public function test_the_kind_chosen_for_the_import_is_for_new_contacts_whose_line_says_none(): void
    {
        $this->contact('Τμήμα Α', 'tma@dokimi.example.gr', ['kind' => 'department']);
        ContactFiles::import(ContactFiles::read("Τμήμα Α;tma@dokimi.example.gr\n2ο ΔΣ;dim2@dokimi.example.gr\nΝίκη;niki@dokimi.example.gr;;Πρόσωπο\n"), '', 'school');
        $this->assertEquals(['Τμήμα Α' => 'department', '2ο ΔΣ' => 'school', 'Νίκη' => 'person'], Contact::pluck('kind', 'name')->all());
        ContactFiles::import(ContactFiles::read('3ο ΔΣ;dim3@dokimi.example.gr'), '', 'κάτι');
        $this->assertSame('other', Contact::where('name', '3ο ΔΣ')->value('kind'));
    }

    public function test_wrong_input_is_refused_as_a_whole(): void
    {
        $page = Livewire::actingAs($this->admin())->test(ContactsPage::class)->call('openMany');
        $page->set('many', '')->call('check')->assertSet('manyErrors', ['Δεν βρέθηκε καμία επαφή.']);
        $page->set('many', "Α;a@dokimi.example.gr")->set('manyGroup', 'α|β')->call('check')->assertSet('plan', null);
        $this->assertNotSame([], $page->get('manyErrors'));
        $this->assertFalse(Directory::isAddress("a@dokimi.example.gr\r\nBcc: x@y.gr"));
    }
}

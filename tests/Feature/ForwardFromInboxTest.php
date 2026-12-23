<?php

namespace Tests\Feature;

use App\Livewire\EmailInbox;
use App\Livewire\ForwardBox;
use App\Livewire\ForwardedNote;
use App\Livewire\ProtocolForm;
use App\Models\AuditEntry;
use App\Models\Contact;
use App\Models\ContactGroup;
use App\Models\Forward;
use App\Models\ForwardRecipient;
use App\Models\Protocol;
use App\Models\User;
use App\Services\Contacts\Directory;
use App\Services\Forwarding\ForwardMessage;
use App\Services\Forwarding\ForwardRefused;
use App\Services\Forwarding\Outbox;
use App\Services\Forwarding\ProtocolEmail;
use App\Services\Forwarding\Recipients;
use App\Support\ContactsMode;
use App\Support\Mail\MailContent;
use App\Support\Mail\MailParser;
use App\Support\SchedulerHeartbeat;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\FakeMailbox;

/** FR08: forwarding from «Εισερχόμενα» and from a protocol: who may, choosing whom, what is registered and what goes into the outbox. Invented. */
class ForwardFromInboxTest extends FeatureTestCase
{
    private FakeMailbox $mailbox;

    private User $who;

    /** @var array<string, Contact> */
    private array $contacts = [];

    /** @var array<string, ContactGroup> */
    private array $groups = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-14 10:00:00', config('app.timezone')));
        SchedulerHeartbeat::beat();
        config(['imap.deferred_inbox' => false, 'mail.from.address' => 'office@sch.test']);
        foreach (['defaultImapEmail' => 'default', 'emailNumFetch' => 5, 'emailFetchOrderDesc' => 0, 'yearInUse' => '2026', ContactsMode::SETTING => ContactsMode::FORWARDING] as $k => $v) {
            $this->setting($k, $v);
        }
        $this->mailbox = FakeMailbox::install($this->app);
        foreach ([1, 2, 3] as $n) {
            $this->mailbox->messages[$n] = "From: Υπηρεσία <ypiresia$n@example.test>\r\nTo: office@sch.test\r\nDate: Mon, 14 Dec 2026 09:1$n:00 +0200\r\nMessage-ID: <m$n@example.test>\r\nMIME-Version: 1.0\r\nSubject: Message $n\r\n"
                ."Content-Type: multipart/mixed; boundary=\"b\"\r\n\r\n--b\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nBody $n\r\n--b\r\nContent-Type: application/pdf; name=\"doc$n.pdf\"\r\n"
                ."Content-Disposition: attachment; filename=\"doc$n.pdf\"\r\nContent-Transfer-Encoding: base64\r\n\r\n".base64_encode("%PDF-1.4 $n")."\r\n--b--\r\n";
        }
        $this->who = $this->manager();
        $contact = fn (string $name, string $address, array $more = []) => $this->contacts[$name] = Directory::save(null, Directory::tidy(['name' => $name, 'addresses' => [$address], 'kind' => 'school'] + $more));
        $contact('1ο Δημοτικό', 'dim1@sch.test', ['aliases' => ['Πρώτο Σχολείο'], 'code' => '9010001']);
        $contact('2ο Δημοτικό', 'dim2@sch.test');
        $contact('Νηπιαγωγείο Άνω Πόλης', 'nip@sch.test');
        $contact('Τμήμα Προσωπικού', 'tmima@office.test');
        $ids = fn (string ...$names) => array_map(fn ($n) => $this->contacts[$n]->id, $names);
        $this->groups['all'] = Directory::saveGroup(null, 'Όλα τα σχολεία', $ids('1ο Δημοτικό', '2ο Δημοτικό', 'Νηπιαγωγείο Άνω Πόλης'));
        $this->groups['dim'] = Directory::saveGroup(null, 'Δημοτικά', $ids('1ο Δημοτικό', '2ο Δημοτικό'));
    }

    private function inbox(): Testable
    {
        return Livewire::actingAs($this->who)->test(EmailInbox::class);
    }

    private function box(string $mode, int $id, string $subject = ''): Testable
    {
        if ($mode !== ForwardBox::PROTOCOL) {
            $this->inbox();   // the page it is opened from
        }

        return Livewire::actingAs($this->who)->test(ForwardBox::class)->call('open', $mode, $id, $subject, [], ForwardBox::folder($this->mailbox->id(), $this->mailbox->uidValidity()));
    }

    private function pick(array $groups = [], array $contacts = [], array $without = [], array $typed = []): array
    {
        return ['groups' => array_map(fn ($g) => $this->groups[$g]->id, $groups), 'contacts' => array_map(fn ($c) => $this->contacts[$c]->id, $contacts),
            'without' => array_map(fn ($c) => $this->contacts[$c]->id, $without), 'typed' => $typed];
    }

    /** @return list<string> */
    private function addresses(Forward $f): array
    {
        return $f->recipients()->orderBy('address')->pluck('address')->all();
    }

    public function test_off_or_another_role_no_button_and_every_action_refused(): void
    {
        $page = $this->inbox();
        $page->assertSeeHtml('data-action="register-forward"')->assertSeeHtml('data-action="forward"');
        foreach (['0', ContactsMode::CONTACTS] as $off) {
            $box = $this->box(ForwardBox::ONLY, 1);
            $page = $this->inbox()->set('forms.1.fakelos', 'Φ.1');
            $this->setting(ContactsMode::SETTING, $off);
            $this->inbox()->assertDontSeeHtml('data-action="register-forward"')->assertDontSeeHtml('data-action="forward"')->assertDontSee('Προώθηση');
            $page->call('registerAndForward', 1, $this->pick(['all']))->assertForbidden();
            $this->inbox()->call('askForward', 1, true)->assertForbidden();
            $box->call('send')->assertNotFound();
            Livewire::actingAs($this->who)->test(ForwardBox::class)->assertNotFound();
            $this->setting(ContactsMode::SETTING, ContactsMode::FORWARDING);
        }
        foreach (['assigner', 'writer'] as $role) {
            $this->who = $this->$role();
            $this->inbox()->assertDontSeeHtml('data-action="register-forward"')->call('registerAndForward', 1, $this->pick(['all']))->assertForbidden();
            $this->inbox()->call('askForward', 1, false)->assertForbidden();
            Livewire::actingAs($this->who)->test(ForwardBox::class)->assertForbidden();
        }
        $this->assertSame([0, 0], [Forward::count(), Protocol::count()]);
        $this->assertCount(3, $this->mailbox->messages);
    }

    public function test_whom_each_address_once_and_someone_taken_out_for_this_e_mail(): void
    {
        $to = Recipients::of($this->pick(['all', 'dim'], ['Τμήμα Προσωπικού', '1ο Δημοτικό'], [], ['DIM2@sch.test', 'x@y.test', 'όχι', "a@b.test\r\nBcc: c@d.test"]));
        $this->assertSame(['dim1@sch.test', 'dim2@sch.test', 'nip@sch.test', 'tmima@office.test', 'x@y.test'], collect($to->people)->keys()->sort()->values()->all());
        $to = Recipients::of($this->pick(['all'], [], ['2ο Δημοτικό']) + []);
        $this->assertSame([['Όλα τα σχολεία (χωρίς 1)'], ['dim1@sch.test', 'nip@sch.test']], [$to->groupNames(), array_keys($to->people)]);
        // chosen on its own as well: they get it
        $this->assertCount(3, Recipients::of($this->pick(['all'], ['2ο Δημοτικό'], ['2ο Δημοτικό']))->people);
        $this->assertSame([], Recipients::of(['groups' => [999, 'x', null, ['y']], 'contacts' => 'z', 'typed' => [['a']]])->people);
        $this->assertCount(3, $this->groups['all']->contacts()->get(), 'the group itself is as it was');

        // found without accents, by another name, an address or the code; groups first
        $names = fn (string $q) => [Recipients::find($q)['groups']->pluck('name')->all(), Recipients::find($q)['contacts']->pluck('name')->all()];
        $this->assertSame([['Δημοτικά'], ['1ο Δημοτικό', '2ο Δημοτικό']], $names('δημοτικ'));
        $this->assertSame([[], ['Νηπιαγωγείο Άνω Πόλης']], $names('ΑΝΩ νηπ'));
        $this->assertSame([[], ['1ο Δημοτικό']], $names('πρωτο'));
        $this->assertSame([[], ['1ο Δημοτικό']], $names('9010001'));
        $this->assertSame([[], ['Τμήμα Προσωπικού']], $names('tmima@'));
        $this->assertSame([[], []], $names('  '));
    }

    public function test_registered_and_forwarded_in_one_step(): void
    {
        $user = $this->writer();
        $this->contacts['Τμήμα Προσωπικού']->update(['user_id' => $user->id]);
        $inbox = $this->inbox()->call('askForward', 1, true)->assertHasErrors('forms.1.fakelos')->assertNotDispatched('forward-open');
        $inbox->set('forms.1.fakelos', 'Φ.1')->set('forms.1.thema', 'Θέμα πρωτοκόλλου')->call('askForward', 1, true)->assertHasNoErrors()
            ->assertDispatched('forward-open', mode: 'register', id: 1, subject: 'Θέμα πρωτοκόλλου', similar: []);
        $this->assertSame(0, Forward::count(), 'nothing yet');

        $box = $this->box(ForwardBox::REGISTER, 1, 'Θέμα πρωτοκόλλου')->call('addGroup', $this->groups['all']->id)->call('addContact', $this->contacts['Τμήμα Προσωπικού']->id)
            ->assertSee('σε 4 παραλήπτες')->assertSee($user->name)->set('assign.'.$user->id, 'd')->set('note', 'Προς ενέργεια')->call('send')->assertSet('problem', null)->assertDispatched('forward-register');
        $this->assertSame([0, 0], [Forward::count(), Protocol::count()], 'the inbox does it');

        $inbox->call('registerAndForward', 1, $box->get('pick'), $box->get('assign'), $box->get('subject'), $box->get('note'))->assertHasNoErrors()->assertDispatched('forward-hidden')->assertSee('Προωθείται');
        $p = Protocol::sole();
        $f = Forward::sole();
        $this->assertSame([$p->protocolnum.'/14-12-2026 Θέμα πρωτοκόλλου', $p->id, 4, ['Όλα τα σχολεία'], 'Προς ενέργεια', $this->who->id],
            [$f->subject, $f->protocol_id, $f->total, $f->groups, $f->note, $f->user_id]);
        $this->assertSame([[$user->id, 'd']], $p->assignments->map(fn ($a) => [(int) $a->user_id, $a->type])->all());
        $this->assertSame(['tmima@office.test'], $f->recipients()->where('linked', true)->pluck('address')->all());
        $this->assertSame(2, $f->batches()->count(), 'whoever gets the link, in a message of their own');
        $this->assertSame('', trim((string) $p->out_to.$p->out_perilipsi), 'Εξερχόμενο is never filled');
        $raw = Storage::disk('local')->get($f->path());
        $this->assertStringContainsString('/home/'.$p->id, ForwardMessage::of($f, $raw, true)->getTextBody());
        $this->assertStringNotContainsString('/home/', ForwardMessage::of($f, $raw)->getTextBody());
        $this->assertArrayNotHasKey(1, $this->mailbox->messages);
        $this->assertSame($p->id, AuditEntry::where('action', 'forward_asked')->sole()->protocol_id);

        // again: done
        $inbox->call('registerAndForward', 1, $box->get('pick'));
        $this->assertSame([1, 1], [Forward::count(), Protocol::count()]);
    }

    public function test_refused_by_the_form_nothing_is_sent_and_the_assignment_is_not_left_behind(): void
    {
        $user = $this->writer();
        $this->contacts['Τμήμα Προσωπικού']->update(['user_id' => $user->id]);
        $inbox = $this->inbox()->set('forms.1.fakelos', 'Φ.1')->set('forms.1.in_date', '99/99/2026')
            ->call('registerAndForward', 1, $this->pick([], ['Τμήμα Προσωπικού']), [$user->id => 'e'])->assertHasErrors('forms.1.in_date')->assertDispatched('forward-hidden')->assertSet('forms.1.inform', []);
        $this->assertSame([0, 0], [Forward::count(), Protocol::count()]);

        // the outbox would refuse: nothing is registered either
        $this->travel(1)->hours();
        $inbox->set('forms.1.in_date', '14/12/2026')->call('registerAndForward', 1, $this->pick(['all']))->assertHasErrors('forms.1.form')->assertSee('scheduler');
        SchedulerHeartbeat::beat();
        $inbox->call('registerAndForward', 1, $this->pick())->assertHasErrors('forms.1.form');
        $this->assertSame([0, 0], [Forward::count(), Protocol::count()]);

        // a user nobody chose is not assigned, whatever the browser says
        $inbox->call('registerAndForward', 1, $this->pick(['all']), [$user->id => 'd'])->assertHasNoErrors();
        $this->assertCount(0, Protocol::sole()->assignments);
    }

    public function test_a_similar_protocol_is_said_in_the_dialog(): void
    {
        $old = $this->saveProtocol($this->admin(), ['thema' => 'Message 2'])->protocol;
        $inbox = $this->inbox()->set('forms.2.fakelos', 'Φ.1');
        $inbox->call('registerAndForward', 2, $this->pick(['dim']))->assertHasErrors('forms.2.similar');   // nobody told the user yet
        $this->assertSame(0, Forward::count());
        $inbox->call('askForward', 2, true)->assertDispatched('forward-open', similar: ["{$old->protocolnum}/2026"]);
        Livewire::actingAs($this->who)->test(ForwardBox::class)->call('open', 'register', 2, 'Message 2', ["{$old->protocolnum}/2026"])->assertSee('Υπάρχει ήδη πρωτόκολλο');
        $inbox->call('registerAndForward', 2, $this->pick(['dim']))->assertHasNoErrors();
        $this->assertSame(2, Forward::sole()->total);
    }

    public function test_forwarded_without_a_protocol_and_read(): void
    {
        $this->inbox()->call('askForward', 2, false)->assertDispatched('forward-open', mode: 'only', id: 2, subject: 'Message 2');
        $box = $this->box(ForwardBox::ONLY, 2, 'Message 2')->call('send')->assertSet('problem', 'Επιλέξτε τουλάχιστον έναν παραλήπτη.')
            ->set('find', 'mia@other.test')->assertSee('Προσθήκη:')->call('addTyped')->assertSee('σε 1 παραλήπτη')->call('send')->assertDispatched('forwarded', uid: 2, read: true)->assertDispatched('forward-hidden');
        $f = Forward::sole();
        $this->assertSame(['Message 2', null, ['mia@other.test'], []], [$f->subject, $f->protocol_id, $this->addresses($f), $f->groups]);
        $this->assertSame(0, Protocol::count());
        $box->assertSet('mode', '')->assertSet('pick.typed', []);
        $this->inbox()->assertSee('Προωθείται')->call('forwarded', 2, true)->assertSee('Μεταφέρθηκε στα αναγνωσμένα');
        $this->assertArrayNotHasKey(2, $this->mailbox->messages);
        $this->inbox()->call('forwarded', 3, false);
        $this->assertArrayHasKey(3, $this->mailbox->messages);
    }

    public function test_an_e_mail_forwarded_before_says_so_and_can_be_taken_back(): void
    {
        $this->box(ForwardBox::ONLY, 3, 'Message 3')->call('addGroup', $this->groups['dim']->id)->call('send');
        $this->box(ForwardBox::ONLY, 3)->assertSee('Έχει ήδη προωθηθεί')->assertSee('14/12/2026 10:00, '.$this->who->name)->assertSee('Δημοτικά');
        $this->box(ForwardBox::ONLY, 1)->assertDontSee('Έχει ήδη προωθηθεί');
        $key = EmailInbox::sourceKey($this->mailbox->id(), $this->mailbox->uidValidity(), 3);
        $note = Livewire::actingAs($this->who)->test(ForwardedNote::class, ['source' => $key])->assertSee('σε 2 παραλήπτες · Δημοτικά')->assertSee('Αναίρεση');
        $f = Forward::sole();
        $note->call('cancel', $f->id + 1)->assertNotFound();
        Livewire::actingAs($this->who)->test(ForwardedNote::class, ['source' => $key])->call('cancel', $f->id)->assertDontSee('Δημοτικά');
        $this->assertSame(2, $f->recipients()->where('status', ForwardRecipient::CANCELLED)->count());
        $this->box(ForwardBox::ONLY, 3)->assertDontSee('Έχει ήδη προωθηθεί');
    }

    public function test_from_the_protocol_as_it_came_or_as_the_page_kept(): void
    {
        $user = $this->writer();
        $this->contacts['Τμήμα Προσωπικού']->update(['user_id' => $user->id]);
        foreach ([1 => 'eml', 2 => ''] as $uid => $as) {
            $this->setting('saveEmailAs', $as);
            $this->inbox()->set("forms.$uid.fakelos", 'Φ.1')->call('register', $uid)->assertHasNoErrors()->assertSeeHtml('data-action="forward-registered"');
            $p = Protocol::orderByDesc('id')->first();
            // files somebody added later never go out, whatever they are called
            $this->saveProtocol($this->admin(), ['thema' => $p->thema, 'fakelos' => $p->fakelos, 'att1' => \Illuminate\Http\UploadedFile::fake()->createWithContent('123_internal.pdf', '%PDF-1.4 internal'),
                'att2' => \Illuminate\Http\UploadedFile::fake()->createWithContent('email_20261213_101010.eml', "Subject: internal\r\n\r\ninternal")], $p);
            $p->fresh()->forceFill(['in_arxi_ekdosis' => "Υπηρεσία <ypiresia$uid@example.test>"])->save();   // the test's form has it empty
            $p = $p->fresh();
            $this->assertCount(4, $p->attachments);
            $box = $this->box(ForwardBox::PROTOCOL, $p->id)->assertSet('subject', "{$p->protocolnum}/14-12-2026 Message $uid")->call('addContact', $this->contacts['Τμήμα Προσωπικού']->id)
                ->assertSee($user->name)->set('assign.'.$user->id, 'e')->call('send')->assertSet('problem', null)->assertDispatched('forward-added');
            $f = Forward::orderByDesc('id')->first();
            $this->assertSame([$p->id, "Υπηρεσία <ypiresia$uid@example.test>"], [$f->protocol_id, $f->original_from]);
            $mail = MailParser::parse(ForwardMessage::of($f, Storage::disk('local')->get($f->path()))->toString());
            $s = MailContent::summary($mail);
            $this->assertSame(["doc$uid.pdf"], array_column($s['attachments'], 'name'), $as);
            $this->assertStringContainsString("%PDF-1.4 $uid", MailContent::attachment($mail, $s['attachments'][0]['key'])['content']);
            $this->assertStringContainsString("Body $uid", $s['text']);
            $this->assertStringContainsString("ypiresia$uid@example.test", $s['text']);
            $this->assertSame([[$user->id, 'e']], $p->fresh()->assignments->map(fn ($a) => [(int) $a->user_id, $a->type])->all());
            $this->actingAs($this->who)->get('/home/'.$p->id)->assertOk()->assertSee('data-action="forward"', false)->assertSee('id="forward-dialog"', false)->assertSee('Προωθείται');
            // others who see the protocol read it, without a button
            $this->actingAs($this->reader())->get('/home/'.$p->id)->assertOk()->assertSee('Προωθείται')->assertDontSee('data-action="forward"', false)->assertDontSee('forwarded-undo');
        }
        // the file is gone from the disk: said, nothing sent
        $p->attachments->each(fn ($a) => Storage::disk()->delete($a->savedPath));
        $this->box(ForwardBox::PROTOCOL, $p->id)->call('addGroup', $this->groups['all']->id)->call('send')->assertSee('δεν βρέθηκε στον διακομιστή');
        $this->assertSame(2, Forward::count());

        $plain = $this->saveProtocol($this->admin(), ['thema' => 'χωρίς e-mail', 'att1' => \Illuminate\Http\UploadedFile::fake()->createWithContent('email_20261213_101010.eml', 'x')])->protocol;
        $this->assertNull(ProtocolEmail::file($plain));
        $this->actingAs($this->who)->get('/home/'.$plain->id)->assertDontSee('data-action="forward"', false);
        $this->setting(ContactsMode::SETTING, '0');
        $this->actingAs($this->who)->get('/home/'.$p->id)->assertDontSee('data-action="forward"', false)->assertDontSee('Προωθ');
    }

    public function test_a_file_put_over_the_e_mails_own_is_not_the_e_mails(): void
    {
        $this->setting('saveEmailAs', '');
        $this->inbox()->set('forms.1.fakelos', 'Φ.1')->call('register', 1);
        $p = Protocol::sole();
        $own = $p->attachments->firstWhere('name', 'doc1.pdf');
        $this->assertTrue($own->from_email);
        $this->saveProtocol($this->admin(), ['thema' => $p->thema, 'fakelos' => $p->fakelos, 'att1' => \Illuminate\Http\UploadedFile::fake()->createWithContent('0_doc1.pdf', '%PDF-1.4 other')], $p);
        $this->assertSame([$own->savedPath, false], [$own->fresh()->savedPath, $own->fresh()->from_email]);
        $this->assertSame([], MailContent::summary(MailParser::parse(ProtocolEmail::raw($p->fresh())))['attachments']);
    }

    public function test_the_same_number_in_another_folder_is_not_the_e_mail_the_user_saw(): void
    {
        $box = $this->box(ForwardBox::ONLY, 1)->call('addGroup', $this->groups['all']->id);
        // the administrator chose another folder of the mailbox; its e-mail 1 is shown in another tab
        $this->mailbox->validity = '99';
        $this->mailbox->messages[1] = str_replace('Message 1', 'Internal', $this->mailbox->messages[1]);
        $this->inbox()->assertSee('Internal');
        $box->call('send')->assertSee('Ανανέωση');
        $this->assertSame(0, Forward::count());
    }

    public function test_a_protocol_already_done_is_not_opened_again_by_an_assignment(): void
    {
        $user = $this->writer();
        $this->contacts['Τμήμα Προσωπικού']->update(['user_id' => $user->id]);
        $this->setting('saveEmailAs', 'eml');
        $this->inbox()->set('forms.1.fakelos', 'Φ.1')->call('register', 1);
        $p = Protocol::sole();
        $p->forceFill(['diekp_date' => '2026-12-14'])->save();
        $this->box(ForwardBox::PROTOCOL, $p->id)->call('addContact', $this->contacts['Τμήμα Προσωπικού']->id)->assertDontSee('Είναι χρήστες της εφαρμογής')->set('assign.'.$user->id, 'd')->call('send')->assertSet('problem', null);
        $this->assertNotNull($p->fresh()->diekp_date);
        $this->assertCount(0, $p->fresh()->assignments);
        $this->assertSame(1, Forward::count());
    }

    public function test_the_choice_as_a_new_group_and_the_groups_used_most_first(): void
    {
        $this->box(ForwardBox::ONLY, 1)->call('addGroup', $this->groups['all']->id)->call('member', $this->contacts['1ο Δημοτικό']->id)->call('addContact', $this->contacts['Τμήμα Προσωπικού']->id)
            ->set('newGroup', 'δημοτικα')->call('saveAsGroup')->assertSet('problem', 'Υπάρχει ήδη ομάδα με αυτό το όνομα.')
            ->set('newGroup', 'Ζητούμενα')->call('saveAsGroup')->assertSet('problem', null)->assertSee('Ζητούμενα (3)')->call('send');
        $group = ContactGroup::where('name', 'Ζητούμενα')->sole();
        $this->assertSame(['Νηπιαγωγείο Άνω Πόλης', 'Τμήμα Προσωπικού', '2ο Δημοτικό'], $group->contacts()->reorder()->orderByRaw('FIELD(contacts.name, "Νηπιαγωγείο Άνω Πόλης", "Τμήμα Προσωπικού", "2ο Δημοτικό")')->pluck('name')->all());
        $this->assertSame(1, AuditEntry::where(['action' => 'created', 'entity_type' => 'contact_group', 'entity_id' => $group->id])->count());
        foreach ([2, 3] as $uid) {
            $this->box(ForwardBox::ONLY, $uid)->call('addGroup', $this->groups['all']->id)->call('showMembers', $this->groups['all']->id)->assertSee('2ο Δημοτικό')->call('member', $this->contacts['2ο Δημοτικό']->id)->call('send');
        }
        $this->assertSame(['Όλα τα σχολεία', 'Ζητούμενα', 'Δημοτικά'], Recipients::offered($this->who)['groups']->pluck('name')->all());
        $this->assertSame([], Recipients::offered($this->who)['contacts']->all());
        $this->assertSame('Δημοτικά', Recipients::offered($this->admin())['groups'][0]->name, 'each user their own');
    }

    public function test_an_e_mail_that_is_only_its_headers_or_gone_is_refused(): void
    {
        $this->inbox();
        $this->box(ForwardBox::ONLY, 99)->call('addGroup', $this->groups['all']->id)->call('send')->assertSee('δεν είναι πια διαθέσιμο');
        $this->expectException(ForwardRefused::class);
        ForwardBox::whole(\App\Services\Mail\ImapMailbox::TOO_LARGE_HEADER.": 1\r\n\r\n");
    }

    public function test_what_was_not_sent_is_said_on_the_inbox(): void
    {
        $this->box(ForwardBox::ONLY, 3)->call('addGroup', $this->groups['dim']->id)->call('send');
        $this->inbox()->assertDontSee('id="forwards-not-sent"', false);
        ForwardRecipient::query()->limit(1)->update(['status' => ForwardRecipient::REFUSED]);
        $this->assertSame(1, Outbox::attention());
        $this->inbox()->assertSee('id="forwards-not-sent"', false);
        $this->who = $this->writer();
        $this->inbox()->assertDontSee('id="forwards-not-sent"', false);
    }
}

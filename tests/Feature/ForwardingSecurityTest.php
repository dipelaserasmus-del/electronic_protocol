<?php

namespace Tests\Feature;

use App\Livewire\ContactsPage;
use App\Livewire\EmailInbox;
use App\Livewire\ForwardBox;
use App\Livewire\ForwardedNote;
use App\Livewire\ForwardsPage;
use App\Livewire\ForwardsStatus;
use App\Models\ContactGroup;
use App\Models\Forward;
use App\Models\Protocol;
use App\Services\Contacts\Directory;
use App\Services\Forwarding\ForwardMessage;
use App\Services\Forwarding\ForwardRefused;
use App\Services\Forwarding\Outbox;
use App\Support\ContactsMode;
use App\Support\SchedulerHeartbeat;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\FakeMailbox;

/**
 * FR07: the review before anyone turns forwarding on: who gets in, for each role and each choice of the setting; what an e-mail made to deceive
 * can do to the one that goes out; and that nothing goes to somebody, or carries an e-mail, the user did not see. Invented.
 */
class ForwardingSecurityTest extends FeatureTestCase
{
    private FakeMailbox $mailbox;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        SchedulerHeartbeat::beat();
        config(['imap.deferred_inbox' => false, 'mail.from.address' => 'office@sch.test', 'mail.from.name' => 'Υπηρεσία']);
        foreach (['defaultImapEmail' => 'default', 'emailNumFetch' => 5, 'emailFetchOrderDesc' => 0, 'allowwriterwadesemail' => '1'] as $k => $v) {
            $this->setting($k, $v);
        }
        $this->mailbox = FakeMailbox::install($this->app);
        $this->mailbox->messages[1] = self::mail('One', '<one@example.test>');
        $this->mailbox->messages[2] = self::mail('Two', '<two@example.test>');
    }

    private static function mail(string $subject, string $id, string $body = 'Body', string $type = 'text/plain', string $more = ''): string
    {
        return "From: Sender <sender@example.test>\r\nTo: office@sch.test\r\nCc: third@example.test\r\nSubject: $subject\r\nDate: Mon, 15 Jun 2026 09:30:00 +0300\r\nMessage-ID: $id\r\n{$more}MIME-Version: 1.0\r\n"
            ."Content-Type: $type; charset=utf-8\r\n\r\n$body\r\n";
    }

    public function test_every_door_for_every_role_and_every_choice_of_the_setting(): void
    {
        $forwarder = [200, 200, 403, 403, 403];
        $admin = [200, 403, 403, 403, 403];
        $closed = fn (array $on) => array_map(fn ($s) => $s === 200 ? 404 : $s, $on);
        $doors = [   // administrator, manager, assigner, writer, reader
            ContactsMode::FORWARDING => [ForwardsPage::class => $forwarder, ForwardBox::class => $forwarder, ContactsPage::class => $admin, '/forwards' => $forwarder, '/contacts' => $admin],
            ContactsMode::CONTACTS => [ForwardsPage::class => $closed($forwarder), ForwardBox::class => $closed($forwarder), ContactsPage::class => $admin, '/forwards' => $closed($forwarder), '/contacts' => $admin],
            '0' => [ForwardsPage::class => $closed($forwarder), ForwardBox::class => $closed($forwarder), ContactsPage::class => $closed($admin), '/forwards' => $closed($forwarder), '/contacts' => $closed($admin)],
        ];
        $users = [$this->admin(), $this->manager(), $this->assigner(), $this->writer(), $this->reader()];
        foreach ($doors as $mode => $of) {
            $this->setting(ContactsMode::SETTING, (string) $mode);
            foreach ($of as $door => $expected) {
                foreach ($users as $i => $user) {
                    $answer = str_starts_with($door, '/') ? $this->actingAs($user)->get($door) : Livewire::actingAs($user)->test($door);
                    try {
                        $answer->assertStatus($expected[$i]);
                    } catch (\PHPUnit\Framework\AssertionFailedError $e) {
                        $this->fail("$door as {$user->role->role}, setting «{$mode}»: ".strtok($e->getMessage(), "\n"));
                    }
                }
            }
            foreach ($users as $i => $user) {
                $may = (string) $mode === ContactsMode::FORWARDING && $i < 2;
                $page = $this->actingAs($user)->get('/home/list')->assertOk();
                $may ? $page->assertSee('/forwards') : $page->assertDontSee('/forwards');
                if ($i < 4) {
                    $inbox = Livewire::actingAs($user)->test(EmailInbox::class);
                    $may ? $inbox->assertSeeHtml('data-action="forward"') : $inbox->assertDontSeeHtml('data-action="forward"');
                }
                try {
                    Outbox::check($user, [['address' => 'a@b.test']]);
                    $this->assertTrue($may);
                } catch (ForwardRefused) {
                    $this->assertFalse($may);
                }
            }
        }
        $this->assertSame(0, Forward::count());
    }

    public function test_a_page_left_open_does_nothing_after_the_setting_or_the_role_changed(): void
    {
        foreach (['setting', 'role'] as $what) {
            $this->setting(ContactsMode::SETTING, ContactsMode::FORWARDING);
            $user = $this->manager();
            $forward = Outbox::add($user, self::mail('One', "<$what@example.test>"), "S $what", [['address' => 'a@b.test']]);
            $box = $this->box($user)->set('pick', ['typed' => ['x@y.test']]);
            $page = Livewire::actingAs($user)->test(ForwardsPage::class);
            $note = Livewire::actingAs($user)->test(ForwardedNote::class, ['source' => $forward->source_key])->assertSee('Προωθείται');
            $what === 'setting' ? $this->setting(ContactsMode::SETTING, '0') : $user->update(['role_id' => $this->reader()->role_id]);
            $user->unsetRelation('role');
            $refused = $what === 'setting' ? 404 : 403;
            $box->call('send')->assertStatus($refused);
            $page->call('cancel', $forward->id)->assertStatus($refused);
            $note->call('cancel', $forward->id)->assertForbidden();
            $this->assertSame(1, Outbox::waiting()['recipients'], $what);
            Outbox::cancelAll();
        }
    }

    /** The first page of the inbox, and the dialog opened from it as its button does */
    private function box(\App\Models\User $user, int $uid = 1): \Livewire\Features\SupportTesting\Testable
    {
        $from = null;
        Livewire::actingAs($user)->test(EmailInbox::class)->call('askForward', $uid, false)->assertDispatched('forward-open', function (string $name, array $p) use (&$from) {
            $from = $p;

            return true;
        });

        return Livewire::actingAs($user)->test(ForwardBox::class)->call('open', ...$from);
    }

    public function test_the_e_mail_cannot_hide_who_sent_it(): void
    {
        $shown = function (string $html): string {
            $mail = ForwardMessage::build(self::mail('S', '<h@example.test>', $html, 'text/html'), 'S', 'Το μήνυμά μας', 'tok');
            $this->assertStringContainsString('sender@example.test', $mail->getTextBody());
            $body = \Dom\HTMLDocument::createFromString((string) $mail->getHtmlBody(), LIBXML_NOERROR)->body;
            foreach ($body->querySelectorAll('style, script, title, template, textarea') as $x) {
                $x->remove();
            }
            $this->assertStringContainsString('Από: Sender <sender@example.test>', $body->textContent, $html);
            $this->assertStringContainsString('Το μήνυμά μας', $body->textContent, $html);
            $this->assertLessThan(strpos($body->textContent, 'CONTENT'), strpos($body->textContent, 'sender@example.test'), "above: $html");

            return (string) $mail->getHtmlBody();
        };
        $shown('<p>CONTENT</p>');
        $normal = $shown("<!DOCTYPE html>\r\n<!-- a --><html lang=\"el\"><head><meta charset=\"windows-1253\"><title>t</title><style>p{color:red}</style><!--[if mso]><xml><o:x/></xml><![endif]--></head>\r\n<body bgcolor=\"#fff\"><p>CONTENT</p></body></html>");
        $this->assertStringStartsWith('<!DOCTYPE html>', $normal, 'an ordinary one stays as it was');
        $this->assertMatchesRegularExpression('~<body bgcolor="#fff"><div ~', $normal);
        foreach (['<!-- <body> --><p>CONTENT</p>', '<html><!-- <body> --><body><p>CONTENT</p>', '<style>/* <body> */</style><p>CONTENT</p>', '<title><body></title><p>CONTENT</p>', '<p title="<body>">CONTENT</p>',
            '<p>CONTENT</p><!-- <body> -->', '<template><body></template><p>CONTENT</p>', '<textarea><body></textarea><p>CONTENT</p>', '<p>CONTENT<body><p>more', '<script>"<body>"</script><p>CONTENT</p>',
            '<html><head><meta name="x" content="<body>"></head><body><p>CONTENT</p></body>'] as $html) {
            $shown($html);
        }
        // a style of the e-mail for our lines: they say it themselves, and above any style sheet
        $this->assertStringContainsString('display:block!important', $shown('<style>div,p,body>*:first-child{display:none!important}</style><body><p>CONTENT</p>'));
    }

    public function test_nothing_of_the_e_mails_headers_goes_along_and_names_cannot_add_any(): void
    {
        $raw = "From: \"A\r\n B\" <sender@example.test>\r\nTo: office@sch.test\r\nCc: third@example.test\r\nBcc: hidden@example.test\r\nReply-To: evil@example.test\r\nReturn-Path: <evil@example.test>\r\nDisposition-Notification-To: evil@example.test\r\n"
            ."List-Unsubscribe: <http://evil.example.test>\r\nSubject: =?UTF-8?B?".base64_encode("X\r\nBcc: evil@example.test")."?=\r\nMessage-ID: <x@example.test>\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=b\r\n\r\n"
            ."--b\r\nContent-Type: text/plain\r\n\r\nBody\r\n--b\r\nContent-Type: text/html\r\nContent-Disposition: attachment; filename*=UTF-8''a%0D%0ABcc%3A%20evil%40example.test.html\r\n\r\n<b>x</b>\r\n--b--\r\n";
        $this->setting(ContactsMode::SETTING, ContactsMode::FORWARDING);
        $f = Outbox::add($this->manager(), $raw, "1/2026 X\r\nBcc: evil@example.test", [['address' => 'a@b.test', 'name' => "N\r\nBcc: evil@example.test"], ['address' => 'c@d.test']], ['note' => "note\r\n\r\nBcc: evil@example.test"]);
        $source = ForwardMessage::of($f, Storage::disk('local')->get($f->path()))->toString();
        [$head, $body] = explode("\r\n\r\n", $source, 2);
        $head = preg_replace('~\r\n[ \t]+~', ' ', $head);
        $this->assertDoesNotMatchRegularExpression('~^(Bcc|Cc|Return-Path|Disposition-Notification-To|List-Unsubscribe):~mi', $head."\r\n".preg_replace('~\r\n\r\n.*?(?=\r\n--)~s', '', $body));
        $this->assertMatchesRegularExpression('~^Reply-To: .*office@sch\.test~mi', $head);
        $this->assertMatchesRegularExpression('~^To: .*office@sch\.test~mi', $head);
        foreach (['third@example.test', 'hidden@example.test', 'a@b.test', 'c@d.test'] as $address) {
            $this->assertStringNotContainsString($address, quoted_printable_decode($source), 'nobody else is named');
        }
        foreach (["a@b.test\r\nRCPT TO:<x@y.test>", 'a@b.test,c@d.test', '<a@b.test>', 'a@b.test>', '"a b"@c.test'] as $bad) {
            try {
                Outbox::check($this->manager(), [['address' => $bad]]);
                $this->fail($bad);
            } catch (ForwardRefused) {
            }
        }
    }

    public function test_another_e_mail_with_the_same_message_id_is_another_e_mail(): void
    {
        $this->setting(ContactsMode::SETTING, ContactsMode::FORWARDING);
        $user = $this->manager();
        $to = [['address' => 'a@b.test']];
        $first = Outbox::add($user, self::mail('One', '<same@example.test>', 'Body A'), 'S', $to);
        $this->assertTrue($first->is(Outbox::add($user, self::mail('One', '<same@example.test>', 'Body A'), 'S', $to)), 'a second click');
        $second = Outbox::add($user, self::mail('One', '<same@example.test>', 'Body B'), 'S', $to);
        $this->assertFalse($first->is($second), 'a second e-mail is not lost without a word');
        $this->assertStringContainsString('Body B', Storage::disk('local')->get($second->path()));

        // from a protocol whose e-mail is made again each time: a second click is still one
        $p = $this->saveProtocol($this->admin(), ['thema' => 'x'])->protocol;
        $one = Outbox::add($user, self::mail('P', '<p@x.test>', 'boundary 1'), 'S', $to, ['protocol' => $p]);
        $this->assertTrue($one->is(Outbox::add($user, self::mail('P', '<p@x.test>', 'boundary 2'), 'S', $to, ['protocol' => $p])));
    }

    public function test_a_group_that_changed_while_the_dialog_was_open_is_shown_before_anything_goes(): void
    {
        $this->setting(ContactsMode::SETTING, ContactsMode::FORWARDING);
        $c = fn (string $n) => Directory::save(null, Directory::tidy(['name' => $n, 'addresses' => ["$n@sch.test"], 'kind' => 'school']))->id;
        $group = Directory::saveGroup(null, 'Σχολεία', [$c('a'), $c('b')]);
        $box = $this->box($this->manager())->call('addGroup', $group->id)->assertSee('σε 2 παραλήπτες');
        Directory::saveGroup(ContactGroup::find($group->id), 'Σχολεία', [...$group->contacts()->pluck('contacts.id'), $c('new')]);
        $box->call('send')->assertSee('άλλαξαν')->assertSee('σε 3 παραλήπτες');
        $this->assertSame(0, Forward::count());
        $box->call('send')->assertSet('problem', null);
        $this->assertSame(3, Forward::sole()->total);
    }

    public function test_the_kept_e_mails_are_not_served_and_a_reader_of_the_protocol_sees_no_addresses(): void
    {
        $this->setting(ContactsMode::SETTING, ContactsMode::FORWARDING);
        $p = $this->saveProtocol($this->admin(), ['thema' => 'x'])->protocol;
        $f = Outbox::add($this->manager(), self::mail('One', '<k@x.test>'), 'S', [['address' => 'secret-address@b.test', 'name' => 'Κάποιος'], ['address' => 'c@d.test']], ['protocol' => $p, 'groups' => ['Ομάδα']]);
        foreach (['/storage/forwards/', '/storage/private/forwards/', '/forwards/', '/storage/app/forwards/'] as $path) {
            $this->actingAs($this->admin())->get($path.$f->token.'.eml')->assertNotFound();
        }
        $this->actingAs($this->reader())->get('/home/'.$p->id)->assertOk()->assertSee('Ομάδα')->assertDontSee('secret-address')->assertDontSee('Κάποιος');
        $this->assertSame(1, Protocol::count());
    }
}

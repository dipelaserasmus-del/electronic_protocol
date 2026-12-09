<?php

namespace Tests\Feature;

use App\Livewire\SettingsPage;
use App\Models\Config;
use App\Services\Mail\MailboxConnector;
use App\Support\Mail\MailboxFailure;
use App\Support\SettingsCatalog;
use Livewire\Livewire;
use Webklex\IMAP\Facades\Client;

/**
 * R7i (owner, 2026-12-09): the seconds the mail server is given to connect and for each reply are chosen by an
 * administrator in Ρυθμίσεις → Εισερχόμενα: 30, 60 or 120, 60 by default. Was IMAP_TIMEOUT in .env (30), now gone.
 */
class ImapTimeoutSettingTest extends FeatureTestCase
{
    public function test_sixty_seconds_until_an_administrator_chooses(): void
    {
        $this->assertSame(60, MailboxFailure::timeout());
        foreach (['30' => 30, '60' => 60, '120' => 120, '45' => 60, 'abc' => 60, '' => 60, '0' => 60] as $stored => $seconds) {
            $this->setting('imapTimeout', $stored);
            $this->assertSame($seconds, MailboxFailure::timeout(), "stored «{$stored}»");
        }
    }

    public function test_chosen_in_the_inbox_section_of_the_settings(): void
    {
        $this->assertSame('inbox', SettingsCatalog::sectionOf('imapTimeout'));
        $this->assertSame(['30' => '30 δευτερόλεπτα', '60' => '60 δευτερόλεπτα (προεπιλογή)', '120' => '120 δευτερόλεπτα'],
            SettingsCatalog::all()['imapTimeout']['options']);

        $page = Livewire::actingAs($this->admin())->test(SettingsPage::class)->call('show', 'inbox')
            ->assertSee('id="s-imapTimeout"', false)->assertSee('Χρόνος αναμονής του διακομιστή email')
            ->assertSet('values.imapTimeout', '60');   // never stored: the default shows chosen

        $page->set('values.imapTimeout', '120')->call('save')->assertHasNoErrors();
        $this->assertSame('120', (string) Config::getConfigValueOf('imapTimeout'));
        $this->assertSame(120, MailboxFailure::timeout());

        foreach (['45', '', '600'] as $bad) {
            $page->set('values.imapTimeout', $bad)->call('save')->assertHasErrors('values.imapTimeout');
            $this->assertSame('120', (string) Config::getConfigValueOf('imapTimeout'), "«{$bad}» refused");
        }
    }

    public function test_the_mail_server_is_given_the_chosen_seconds(): void
    {
        // a port nothing listens on: the connection is refused at once, after the client got its timeout
        config(['imap.accounts.default.host' => '127.0.0.1', 'imap.accounts.default.port' => 1,
            'imap.accounts.default.encryption' => false, 'imap.accounts.default.validate_cert' => false]);
        foreach ([120, 30] as $seconds) {
            $this->setting('imapTimeout', (string) $seconds);
            foreach (['open' => fn ($c) => $c->open('default', 'INBOX'), 'folders' => fn ($c) => $c->folders('default')] as $call => $run) {
                try {
                    $run(new MailboxConnector());
                    $this->fail('the connection should have been refused');
                } catch (\Throwable) {
                }
                $this->assertSame($seconds, Client::account('default')->timeout, "$call, $seconds s");
            }
        }
    }

    public function test_no_longer_in_env(): void
    {
        // (the library adds its own default, 30, to every account: MailboxConnector sets the setting over it)
        $this->assertArrayNotHasKey('timeout', (require base_path('config/imap.php'))['accounts']['default']);
        $this->assertStringNotContainsString('IMAP_TIMEOUT', file_get_contents(base_path('.env.example')));
        $this->assertDoesNotMatchRegularExpression("~env\('(TEST_)?IMAP_TIMEOUT'~", file_get_contents(base_path('config/imap.php')));
    }
}

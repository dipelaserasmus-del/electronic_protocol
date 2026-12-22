<?php

namespace Tests\Feature;

use App\Livewire\EmailInbox;
use App\Support\UserPreferences;
use Livewire\Livewire;
use Tests\Support\FakeMailbox;

/** R5zw (owner, 2026-12-22): the widths of the inbox's columns, dragged by the user, saved per user as shares of the page. */
class InboxPanesTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->setting('defaultImapEmail', 'default');
        config(['imap.deferred_inbox' => false]);
        FakeMailbox::install($this->app)->messages = [1 => "From: Δοκιμαστής <tester@example.test>\r\nTo: protocol@school.test\r\nDate: Wed, 04 Nov 2026 10:11:00 +0200\r\nSubject: One\r\n\r\nΚείμενο.\r\n"];
    }

    public function test_the_widths_are_saved_checked_and_drawn_by_the_server(): void
    {
        [$user, $other] = [$this->writer(), $this->writer()];
        $this->actingAs($user)->get('/inbox')->assertOk()->assertDontSee('--inbox-list', false);
        $save = fn (string $key, mixed $value) => $this->actingAs($user->fresh())->postJson('/preferences', compact('key', 'value'));
        $save('inboxListWidth', 183)->assertOk();
        $save('inboxMailWidth', 450)->assertOk();
        foreach ([9, 951, 18.3, '183', 'wide', [183], true] as $bad) {
            $save('inboxListWidth', $bad)->assertStatus(422);
        }
        $save('inboxMailWidth', 85)->assertOk();   // 20rem of a 3840px screen: the least the page allows there
        $save('inboxMailWidth', 450)->assertOk();
        $save('inboxMailWidth', '45%;color:red')->assertStatus(422);

        $this->actingAs($user->fresh())->get('/inbox')->assertSee('style="--inbox-list: 18.3%;--inbox-mail: 45%"', false);
        $this->assertSame('', UserPreferences::inboxWidths($other->fresh()), 'per user');
        $save('narrowWidth', 80)->assertOk();
        $this->actingAs($user->fresh())->get('/inbox')->assertSee('style="--narrow-width: 80rem;--inbox-list: 18.3%;', false);

        $save('inboxListWidth', null)->assertOk();   // the original width again
        $this->assertSame('--inbox-mail: 45%;', UserPreferences::inboxWidths($user->fresh()));
    }

    public function test_the_borders_are_there_only_beside_the_form(): void
    {
        $user = $this->writer();
        $this->assertStringNotContainsString('inbox-divider', Livewire::actingAs($user)->test(EmailInbox::class)->html());
        UserPreferences::set($user, 'inboxMail', 'beside');
        $html = Livewire::actingAs($user->fresh())->test(EmailInbox::class)->html();
        $this->assertSame(2, substr_count($html, 'role="separator"'));
        $this->assertMatchesRegularExpression('~data-pane="list".*data-pane="mail"~s', $html);
    }
}

<?php

namespace Tests\Feature;

use App\Support\UserPreferences;
use Tests\Support\FakeMailbox;

/**
 * R5zr (owner, 2026-12-18): an e-mail's text and HTML in one place, with a switch between them (as on a phone); the choice
 * is the user's own (preference inboxPart: html by default, or text), the same for every e-mail of the page, below the
 * form and in the pane beside it. R5c's two folds (Κείμενο, Εμφάνιση HTML), remembered by the browser, are gone.
 * Messages: one with both parts, one with text only, one with HTML only (invented, as the synthetic e-mails).
 */
class InboxPartTest extends FeatureTestCase
{
    private FakeMailbox $mailbox;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setting('defaultImapEmail', 'default');
        $this->setting('emailNumFetch', 3);
        $this->setting('emailFetchOrderDesc', 0);
        $this->setting('inboxSeasonal', '0');
        $this->mailbox = FakeMailbox::install($this->app);
        config(['imap.deferred_inbox' => false]);
        $head = "From: Δοκιμαστής <tester@example.test>\r\nTo: protocol@school.test\r\nDate: Wed, 04 Nov 2026 10:15:00 +0200\r\nMIME-Version: 1.0\r\n";
        $this->mailbox->messages[1] = $head."Subject: Both parts\r\nContent-Type: multipart/alternative; boundary=\"b1\"\r\n\r\n"
            ."--b1\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nΤο κείμενο του πρώτου.\r\n"
            ."--b1\r\nContent-Type: text/html; charset=utf-8\r\n\r\n<p>Το <b>HTML</b> του πρώτου.</p>\r\n--b1--\r\n";
        $this->mailbox->messages[2] = $head."Subject: Text only\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nΜόνο κείμενο εδώ.\r\n";
        $this->mailbox->messages[3] = $head."Subject: HTML only\r\nContent-Type: text/html; charset=utf-8\r\n\r\n<p>Μόνο HTML εδώ.</p>\r\n";
    }

    /** the e-mail's part section in the card below the form of $uid */
    private function part(string $html, int $uid): string
    {
        $start = strpos($html, 'id="msg-'.$uid.'"');
        $this->assertNotFalse($start, "e-mail $uid on the page");
        $from = strpos($html, '<section class="inbox-part"', $start);
        $this->assertNotFalse($from, "e-mail $uid has its part");
        return substr($html, $from, strpos($html, '</section>', $from) - $from);
    }

    public function test_html_by_default_with_a_switch_to_the_text(): void
    {
        $user = $this->writer();
        $html = $this->actingAs($user)->get('/inbox')->assertOk()->getContent();

        $both = $this->part($html, 1);
        $this->assertStringContainsString('data-part-shown="html"', $both);
        $this->assertMatchesRegularExpression('~<input type="checkbox" role="switch" class="inbox-part-switch" data-part-switch[^>]*\schecked[\s>]~s', $both);
        $this->assertMatchesRegularExpression('~<div class="inbox-text" x-show="shown\(\) === \'text\'"\s+style="display: none"~', $both, 'the text hidden');
        $this->assertMatchesRegularExpression('~<div x-show="shown\(\) === \'html\'"\s+wire:ignore>~', $both, 'the HTML shown');
        $this->assertStringContainsString('Το κείμενο του πρώτου.', $both);
        $this->assertStringContainsString('/viewEmailHtml/1', $both);
        $this->assertStringContainsString('>Κείμενο</span>', $both);
        $this->assertStringContainsString('>HTML</span>', $both);
        // R5c's folds are gone
        $this->assertStringNotContainsString('data-part-toggle', $html);
        $this->assertStringNotContainsString('Εμφάνιση HTML</button>', $html);

        // one part only: that one, no switch, whatever the choice
        foreach ([[2, 'text', 'Μόνο κείμενο εδώ.'], [3, 'html', '/viewEmailHtml/3']] as [$uid, $shown, $sees]) {
            $one = $this->part($html, $uid);
            $this->assertStringContainsString('data-part-shown="'.$shown.'"', $one, "e-mail $uid");
            $this->assertStringNotContainsString('data-part-switch', $one, "e-mail $uid");
            $this->assertStringContainsString($sees, $one);
            $this->assertStringNotContainsString('style="display: none"', $one, "e-mail $uid: its only part shown");
        }
    }

    public function test_the_choice_is_saved_per_user_and_shows_the_text(): void
    {
        $user = $this->writer();
        $this->assertSame('html', UserPreferences::inboxPart($user));
        $this->actingAs($user)->postJson('/preferences', ['key' => 'inboxPart', 'value' => 'plain'])->assertStatus(422);
        $this->actingAs($user)->postJson('/preferences', ['key' => 'inboxPart', 'value' => 'text'])->assertOk();
        $this->assertSame('text', $user->fresh()->preferences['inboxPart']);

        $html = $this->actingAs($user->fresh())->get('/inbox')->assertOk()->getContent();
        $both = $this->part($html, 1);
        $this->assertStringContainsString('data-part-shown="text"', $both);
        $this->assertStringContainsString("x-data=\"inboxPart('text', true)\"", $both);
        $this->assertDoesNotMatchRegularExpression('~data-part-switch[^>]*\schecked[\s>]~s', $both);
        $this->assertMatchesRegularExpression('~<div class="inbox-text" x-show="shown\(\) === \'text\'"\s*>~', $both, 'the text shown');
        $this->assertMatchesRegularExpression('~<div x-show="shown\(\) === \'html\'"\s+style="display: none"\s+wire:ignore>~', $both, 'the HTML hidden');
        // the e-mail with HTML only still shows it
        $this->assertStringContainsString('data-part-shown="html"', $this->part($html, 3));

        // another user keeps the default
        $other = $this->writer();
        $this->assertStringContainsString('data-part-shown="html"', $this->part($this->actingAs($other)->get('/inbox')->getContent(), 1));
    }

    public function test_the_pane_beside_the_form_follows_the_same_choice(): void
    {
        $user = $this->writer();
        $this->actingAs($user)->postJson('/preferences', ['key' => 'inboxMail', 'value' => 'beside'])->assertOk();
        $this->actingAs($user)->postJson('/preferences', ['key' => 'inboxPart', 'value' => 'text'])->assertOk();
        $html = $this->actingAs($user->fresh())->get('/inbox')->assertOk()->getContent();
        $pane = substr($html, strpos($html, 'id="pane-1"'));
        $from = strpos($pane, '<section class="inbox-part"');
        $this->assertStringContainsString('data-part-shown="text"', substr($pane, $from, 200));
        $this->assertSame(2, substr_count($html, "inboxPart('text', true)"), 'the e-mail with both parts: below the form and in the pane');
    }
}

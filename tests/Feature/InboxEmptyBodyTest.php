<?php

namespace Tests\Feature;

use App\Livewire\EmailInbox;
use App\Support\Mail\MailContent;
use App\Support\Mail\MailParser;
use Livewire\Livewire;
use Tests\Support\FakeMailbox;
use Tests\Support\LivewireBlocks;

/**
 * R5zc (owner, 2026-12-09): some e-mails arrive with no text at all (often files only). The inbox says so where the text
 * would be, below the form and in the pane beside it (R5zb), so an empty space is not taken for an e-mail that did not
 * show. Messages: invented, built here.
 */
class InboxEmptyBodyTest extends FeatureTestCase
{
    use LivewireBlocks;

    private FakeMailbox $mailbox;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setting('defaultImapEmail', 'default');
        $this->setting('emailNumFetch', 10);
        $this->setting('emailFetchOrderDesc', 0);
        $this->setting('inboxSeasonal', '0');
        $this->mailbox = FakeMailbox::install($this->app);
        config(['imap.deferred_inbox' => false]);
        $this->mailbox->messages = [
            1 => $this->eml('Μόνο συνημμένο', 'multipart/mixed; boundary="b1"', implode("\r\n", ['--b1',
                'Content-Type: application/pdf; name="aitisi.pdf"', 'Content-Disposition: attachment; filename="aitisi.pdf"',
                'Content-Transfer-Encoding: base64', '', base64_encode("%PDF-1.4\n%%EOF\n"), '--b1--'])),
            2 => $this->eml('Κενές γραμμές', 'text/plain; charset=utf-8', "\r\n   \r\n\t\r\n"),
            3 => $this->eml('Κενό HTML', 'text/html; charset=utf-8',
                '<html><head><title>x</title><style>p{color:red}</style></head><body><p>&nbsp;</p><br><div> </div><!-- υπογραφή --></body></html>'),
            4 => $this->eml('Μόνο εικόνα', 'text/html; charset=utf-8', '<html><body><img src="https://example.org/afisa.png" alt=""></body></html>'),
            5 => $this->eml('Με κείμενο', 'text/plain; charset=utf-8', 'Καλημέρα σας, στέλνουμε την αίτηση.'),
        ];
    }

    private function eml(string $subject, string $type, string $body): string
    {
        return implode("\r\n", ['From: grafeio@example.org', 'To: protocol@example.org',
            'Subject: =?UTF-8?B?'.base64_encode($subject).'?=', 'Date: Thu, 05 Mar 2026 10:15:00 +0200', 'MIME-Version: 1.0',
            'Content-Type: '.$type, '', $body, '']);
    }

    public function test_the_summary_tells_an_email_with_nothing_to_read(): void
    {
        $empty = fn (int $uid) => MailContent::summary(MailParser::parse($this->mailbox->messages[$uid]))['empty'];
        $this->assertTrue($empty(1), 'a file only');
        $this->assertTrue($empty(2), 'blank lines only');
        $this->assertTrue($empty(3), 'an HTML part with empty tags, &nbsp; and a comment');
        $this->assertFalse($empty(4), 'a picture is something to see');
        $this->assertFalse($empty(5));

        // Codex review: a text part of a no-break space and an HTML part of &nbsp; (multipart/alternative) is empty too
        $alternative = $this->eml('Εναλλακτικό κενό', 'multipart/alternative; boundary="a1"', implode("\r\n", ['--a1',
            'Content-Type: text/plain; charset=utf-8', 'Content-Transfer-Encoding: 8bit', '', "\u{00A0}\u{200B}\r\n", '--a1',
            'Content-Type: text/html; charset=utf-8', '', '<p>&nbsp;</p>', '--a1--']));
        $this->assertTrue(MailContent::summary(MailParser::parse($alternative))['empty']);
        $this->assertTrue(MailContent::blank(" \u{00A0}\t\u{200B}\u{FEFF}\n"));
        $this->assertFalse(MailContent::blank("\u{00A0}Ναι"));
        $this->assertFalse(MailContent::htmlShowsSomething(" \n"));
        $this->assertFalse(MailContent::htmlShowsSomething('<div>&nbsp;&#8203;</div><p></p>'));
        $this->assertTrue(MailContent::htmlShowsSomething('<td background="x.png"></td>'));
        $this->assertTrue(MailContent::htmlShowsSomething('<p>Ευχαριστώ</p>'));
    }

    public function test_the_page_says_the_email_has_no_text_below_the_form_and_in_the_pane(): void
    {
        $user = $this->writer();
        foreach (['below', 'beside'] as $place) {
            $this->actingAs($user)->postJson('/preferences', ['key' => 'inboxMail', 'value' => $place])->assertOk();
            $html = Livewire::actingAs($user->fresh())->test(EmailInbox::class)->html();
            $this->assertBlocksPair($html, $place);

            $copies = $place === 'beside' ? 2 : 1;   // beside: below the form (narrow page) and in the pane
            $this->assertSame(3 * $copies, substr_count($html, 'data-empty-body'), "$place: e-mails 1, 2 and 3");
            $this->assertSame($copies, substr_count($html, 'Ο αποστολέας έστειλε μόνο τα συνημμένα του.'), 'e-mail 1 has a file');
            $this->assertSame(2 * $copies, substr_count($html, 'Ο αποστολέας το έστειλε κενό.'), 'e-mails 2 and 3 have none');
            $this->assertSame(3 * $copies, substr_count($html, 'Δεν πρόκειται για σφάλμα εμφάνισης.'));
            // the blank HTML: no empty frame, only a link to it; the picture still in its frame
            $this->assertSame($copies, substr_count($html, 'Άνοιγμα του (κενού) HTML σε νέα καρτέλα'), 'e-mail 3');
            $this->assertStringNotContainsString('/viewEmailHtml/3"', preg_replace('~<a [^>]*/viewEmailHtml/3"[^>]*>~', '', $html));
            $this->assertStringContainsString('/viewEmailHtml/4"', $html);
            $this->assertStringContainsString('Καλημέρα σας, στέλνουμε την αίτηση.', $html);
        }
    }

    /** Codex review on #329: a regex that gives up (PCRE's backtrack limit) leaves the HTML «something», never hidden */
    public function test_html_too_large_for_the_regex_still_counts_as_something(): void
    {
        $html = '<html><head><style>'.str_repeat('p{color:red} ', 2000).'</style></head><body><p>Η αίτηση επισυνάπτεται.</p></body></html>';
        $limits = [ini_get('pcre.backtrack_limit'), ini_get('pcre.jit')];
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '100');
        try {
            $this->assertNull(@preg_replace('~<(head|style|script|title)\b[^>]*>.*?</\1\s*>|<!--.*?-->~is', '', $html), 'the limit is reached');
            $this->assertTrue(MailContent::htmlShowsSomething($html));
        } finally {
            ini_set('pcre.backtrack_limit', $limits[0]);
            ini_set('pcre.jit', $limits[1]);
        }
    }
}

<?php

namespace Tests\Feature;

use App\Livewire\EmailInbox;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\FakeMailbox;

/**
 * R5a: the inbox page with an in-memory mailbox (FakeMailbox) instead of an IMAP server. Messages are the committed
 * synthetic e-mails (tests/fixtures/emails/synthetic, invented data).
 */
class InboxTest extends FeatureTestCase
{
    private FakeMailbox $mailbox;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setting('defaultImapEmail', 'default');
        $this->setting('emailNumFetch', 3);
        $this->setting('emailFetchOrderDesc', 0);
        // HD01: these tests read the envelopes' exact classes on any day; the holiday touch (season-<name>), which
        // depends on the date, has its own tests with fixed dates (SeasonalEnvelopesTest)
        $this->setting('inboxSeasonal', '0');
        $this->mailbox = FakeMailbox::install($this->app);
        // R5m: the inbox page is deferred (placeholder first); these tests are about the loaded page (InboxLoadingTest: the wait)
        config(['imap.deferred_inbox' => false]);
        foreach (array_slice(glob(base_path('tests/fixtures/emails/synthetic/*.eml')), 0, 8) as $i => $file) {
            $this->mailbox->messages[$i + 1] = file_get_contents($file);   // UIDs 1..8
        }
    }

    public function test_messages_are_downloaded_once_then_read_from_the_cache(): void
    {
        $user = $this->writer();

        $this->actingAs($user)->get('/inbox')->assertOk()->assertSee('1–3 από 8');
        $this->assertSame([[1, 2, 3]], $this->mailbox->fetches, 'first visit: the 3 messages of the page, in one request');

        $this->actingAs($user)->get('/inbox')->assertOk();
        $this->actingAs($this->writer())->get('/inbox')->assertOk();   // also another user
        $this->assertSame([[1, 2, 3]], $this->mailbox->fetches, 'later visits download nothing');

        $this->actingAs($user)->get('/inbox?page=2')->assertOk();
        $this->assertSame([4, 5, 6], $this->mailbox->fetches[1], 'another page: only its messages');
        $this->actingAs($user)->get('/inbox?page=3')->assertOk();
        $this->assertSame([7, 8], $this->mailbox->fetches[2]);

        $this->mailbox->messages[9] = $this->mailbox->messages[1];   // a new e-mail arrives
        $this->setting('emailFetchOrderDesc', 1);
        $this->actingAs($user)->get('/inbox')->assertOk();
        $this->assertSame([9], $this->mailbox->fetches[3], 'newest first (9, 8, 7): only the new message is downloaded');
    }

    /**
     * R5v (owner, 2026-11-26): «11–20 από 55» only at the pager, not again at the top; the order is each user's choice,
     * back to the first page. R3m (owner, 2026-12-02): chosen under ⚙ (no longer a link next to the count).
     */
    public function test_each_user_chooses_the_order_under_the_gear_and_the_range_is_shown_once(): void
    {
        $user = $this->writer();
        $html = $this->actingAs($user)->get('/inbox?page=2')->assertOk()->getContent();
        $top = substr($html, strpos($html, 'id="inbox-count"'), 900);
        $top = substr($top, 0, strpos($top, '</span>'));
        $this->assertStringNotContainsString('από 8', $top, 'the range is at the pager only');
        $this->assertStringContainsString('data-total="8"', $top);
        $this->assertStringNotContainsString('id="inbox-order"', $html, 'the order is no longer next to the count');
        $menu = substr($html, strpos($html, 'id="page-prefs"'));
        $this->assertMatchesRegularExpression('~data-preference="inboxOrder" data-value="oldest"[^>]*aria-pressed="true"~', $menu);
        $this->assertMatchesRegularExpression('~data-preference="inboxOrder" data-value="newest"[^>]*aria-pressed="false"~', $menu);
        $this->assertStringContainsString('Σειρά των e-mail', $menu);
        $this->assertStringContainsString('Εμφάνιση 4–6 από 8', $html, 'the range at the pager');

        $page = Livewire::actingAs($user)->test(EmailInbox::class)->call('gotoPage', 2)->assertSet('uids', [4, 5, 6]);
        $this->actingAs($user)->postJson('/preferences', ['key' => 'inboxOrder', 'value' => 'newest'])->assertOk();
        $page->dispatch('inbox-order-changed')->assertSet('page', 1)->assertSet('uids', [8, 7, 6]);
        $this->assertSame('newest', $user->fresh()->preferences['inboxOrder']);
        $this->assertMatchesRegularExpression('~data-value="newest"[^>]*aria-pressed="true"~', $this->actingAs($user->fresh())->get('/inbox')->getContent());
        $this->actingAs($user)->postJson('/preferences', ['key' => 'inboxOrder', 'value' => 'oldest'])->assertOk();
        $page->dispatch('inbox-order-changed')->assertSet('uids', [1, 2, 3]);   // and back
        Livewire::actingAs($this->writer())->test(EmailInbox::class)->assertSet('uids', [1, 2, 3]);   // another user: the setting
        $this->setting('emailFetchOrderDesc', 1);
        Livewire::actingAs($user->fresh())->test(EmailInbox::class)->assertSet('uids', [1, 2, 3]);   // the own choice wins
        Livewire::actingAs($this->writer())->test(EmailInbox::class)->assertSet('uids', [8, 7, 6]);
    }

    /** R5w (owner, 2026-11-26): the round ↑ «back to the top» of the list (R2m) on the inbox page too. */
    public function test_the_inbox_has_the_back_to_top_button(): void
    {
        $this->actingAs($this->writer())->get('/inbox')->assertOk()
            ->assertSee('data-scroll-top', false)->assertSee('aria-label="Στην αρχή της σελίδας"', false);
    }

    public function test_cache_keeps_only_what_is_still_in_the_inbox_and_follows_uidvalidity(): void
    {
        $user = $this->writer();
        $this->actingAs($user)->get('/inbox')->assertOk();
        $this->assertCount(3, $this->cachedFiles());

        unset($this->mailbox->messages[2]);   // registered / moved by someone
        $this->actingAs($user)->get('/inbox')->assertOk();
        $this->assertCount(3, $this->cachedFiles(), 'UID 2 gone, UID 4 now on the page');
        $this->assertFalse(collect($this->cachedFiles())->contains(fn ($f) => str_ends_with($f, '/2.eml')));

        // the server rebuilt the folder: same UIDs may now be other messages → everything is downloaded again
        $this->mailbox->validity = '2002';
        $this->mailbox->fetches = [];
        $this->actingAs($user)->get('/inbox')->assertOk();
        $this->assertSame([[1, 3, 4]], $this->mailbox->fetches);
        $this->assertSame([], array_filter($this->cachedFiles(), fn ($f) => str_contains($f, '/1001/')), 'old UIDVALIDITY removed');
    }

    /**
     * Review finding on R5a: expiry must not remove what another request is writing (".part") or has just added (a
     * UID newer than this request's list); it now runs under the download lock and leaves both alone.
     */
    public function test_expiry_leaves_files_of_concurrent_requests_alone(): void
    {
        $cache = app(\App\Services\Mail\MailCache::class);
        $cache->put('test/INBOX', '1001', 1, 'one');
        $cache->put('test/INBOX', '1001', 2, 'two (registered meanwhile)');
        $cache->put('test/INBOX', '1001', 9, 'nine (arrived after this list)');
        $dir = 'mail-cache/'.basename(dirname(Storage::disk('local')->allFiles('mail-cache')[0], 2)).'/1001';
        Storage::disk('local')->put("$dir/5.eml.abcd.part", 'being written');
        Storage::disk('local')->put("$dir/6.eml.dead.part", 'left by a crashed request');
        touch(Storage::disk('local')->path("$dir/6.eml.dead.part"), time() - 7200);

        $cache->keepOnly('test/INBOX', '1001', [1, 3]);

        $this->assertNotNull($cache->get('test/INBOX', '1001', 1));
        $this->assertNull($cache->get('test/INBOX', '1001', 2), 'no longer in the inbox');
        $this->assertNotNull($cache->get('test/INBOX', '1001', 9), 'newer than the list: kept');
        $this->assertTrue(Storage::disk('local')->exists("$dir/5.eml.abcd.part"), 'being written: kept');
        $this->assertFalse(Storage::disk('local')->exists("$dir/6.eml.dead.part"), 'hour-old leftover removed');
    }

    public function test_page_shows_decoded_greek_and_writes_nothing_to_public_tmp(): void
    {
        $user = $this->writer();
        $old = public_path('tmp/u'.$user->id);
        $othersOld = public_path('tmp/u'.($user->id + 1000));   // another user's, never visiting again
        $other = public_path('tmp/other-z35.txt');
        foreach ([$old, $othersOld] as $dir) {
            @mkdir($dir, 0777, true);
            file_put_contents("$dir/1.eml", 'copy left by the old inbox');
        }
        file_put_contents($other, 'not a copy of the old inbox');

        try {
            $page = $this->actingAs($user)->get('/inbox')->assertOk();

            $page->assertSee('Διεύθυνση Π.Ε. Δοκιμής');   // 01: UTF-8 sender
            $page->assertSee('Πρόσκληση σε επιμορφωτική ημερίδα εκπαιδευτικών');
            $page->assertDontSee('??');
            $this->assertDirectoryDoesNotExist($old, 'the old public copies are removed');
            $this->assertDirectoryDoesNotExist($othersOld, 'also those of other users');
            $this->assertFileExists($other, 'other files are left alone');
            $this->assertSame([], glob(public_path('tmp/*'), GLOB_ONLYDIR), 'no per-user copies in public/tmp');
        } finally {
            @unlink($other);
            @rmdir(public_path('tmp'));
        }
    }

    /**
     * Z36 (review of Z35 P3): removing the old copies is a clean-up, never a reason to fail. Two requests cleaning at once
     * (one deletes a folder the other is listing) made sign-out or the inbox page answer 500, and the sign-out then
     * left the user signed in.
     */
    public function test_a_failing_clean_up_of_old_copies_does_not_stop_the_page_or_the_sign_out(): void
    {
        $user = $this->writer();
        @mkdir(public_path('tmp/u'.$user->id), 0777, true);
        File::partialMock()->shouldReceive('directories')->andThrow(new \Symfony\Component\Finder\Exception\DirectoryNotFoundException('gone meanwhile'));

        try {
            $this->actingAs($user)->get('/inbox')->assertOk();
            $this->post('/logout')->assertRedirect();
            $this->assertGuest();
        } finally {
            @rmdir(public_path('tmp/u'.$user->id));
            @rmdir(public_path('tmp'));
        }
    }

    /**
     * Z35 (P3, P10, penetration test): the «tmp» disk under the web root is gone; the old copies are still removed (on
     * opening the inbox, and the user's own on signing out), then public/tmp itself once nothing else is in it, so no
     * world-writable folder stays under public/ (nginx refuses /tmp/ anyway: ServerConfigTest).
     */
    public function test_the_old_public_copies_and_then_their_folder_are_removed(): void
    {
        $this->assertNull(config('filesystems.disks.tmp'), 'no disk under public/');
        [$user, $other] = [$this->writer(), $this->writer()];
        foreach ([$user, $other] as $u) {
            @mkdir(public_path("tmp/u{$u->id}"), 0777, true);
            file_put_contents(public_path("tmp/u{$u->id}/1.html"), '<script>copy left by the old inbox</script>');
        }

        try {
            $this->actingAs($user)->post('/logout')->assertRedirect();
            $this->assertDirectoryDoesNotExist(public_path("tmp/u{$user->id}"), 'signing out removes the own copies');
            $this->assertDirectoryExists(public_path("tmp/u{$other->id}"), 'not the other user\'s');

            $this->actingAs($other)->get('/inbox')->assertOk();
            $this->assertDirectoryDoesNotExist(public_path('tmp'), 'nothing left: the folder goes too');
            $this->actingAs($other)->get('/inbox')->assertOk();   // and nothing fails without it
        } finally {
            foreach ([$user, $other] as $u) {
                @unlink(public_path("tmp/u{$u->id}/1.html"));
                @rmdir(public_path("tmp/u{$u->id}"));
            }
            @rmdir(public_path('tmp'));
        }
    }

    /** Owner's "??" case: the synthetic e-mail 09 has its sender name split inside the letter "ί". */
    public function test_sender_name_split_inside_a_letter_is_shown_correctly(): void
    {
        $this->mailbox->messages = [9 => file_get_contents(base_path('tests/fixtures/emails/synthetic/09-sender-split-inside-letter.eml'))];

        $page = $this->actingAs($this->writer())->get('/inbox')->assertOk();

        $page->assertSee('Σύλλογος Διδασκόντων Γυμνασίου Δοκιμής');
        $page->assertDontSee('??');
    }

    public function test_html_preview_is_served_to_inbox_users_only_in_a_sandbox(): void
    {
        $this->mailbox->messages = [7 => $this->htmlEml()];
        $user = $this->writer();
        $this->actingAs($user)->get('/inbox')->assertOk()->assertSee('/viewEmailHtml/7', false);

        $html = $this->actingAs($user)->get('/viewEmailHtml/7')->assertOk();
        $html->assertSee('<b>σύσκεψη</b>', false);
        $this->assertStringStartsWith('sandbox', $html->headers->get('Content-Security-Policy'));
        // Z03: nothing from outside (default-src 'none': no scripts; pictures only inside the e-mail)
        $this->assertStringContainsString("default-src 'none'", $html->headers->get('Content-Security-Policy'));
        $this->assertDoesNotMatchRegularExpression('~img-src[^;]*https?:~', $html->headers->get('Content-Security-Policy'), 'no tracking pictures');
        $this->assertStringNotContainsString('allow-scripts', $html->headers->get('Content-Security-Policy'));

        $this->actingAs($user)->get('/viewEmailHtml/8')->assertNotFound();
        $this->setting('allowedEmailUsers', 'someone-else');
        $this->actingAs($user)->get('/viewEmailHtml/7')->assertRedirect();   // no inbox access
        auth()->logout();
        $this->get('/viewEmailHtml/7')->assertRedirect('/login');
    }

    /**
     * Z39 (found in the Z33 review): an e-mail whose bodies say `charset=windows-1253` but hold UTF-8 Greek (bytes such
     * as 0x9A that Windows-1253 lacks) made the parser throw: the inbox listed it as «δεν μπορεί να διαβαστεί», its
     * HTML frame (/viewEmailHtml) gave a 500 and registering it failed. It is read as UTF-8: listed with its text,
     * shown in the frame, registered with its text in the copy kept as a page.
     */
    public function test_an_email_whose_bodies_are_mislabelled_is_shown_and_registered(): void
    {
        $this->setting('saveEmailAs', '');
        $this->mailbox->messages = [7 => implode("\r\n", ['From: grafeio@example.org', 'To: protocol@example.org',
            'Subject: =?windows-1253?B?'.base64_encode(iconv('UTF-8', 'WINDOWS-1253', 'Σύσκεψη')).'?=',
            'Date: Thu, 05 Mar 2026 10:15:00 +0200', 'MIME-Version: 1.0', 'Content-Type: multipart/alternative; boundary="b"', '',
            '--b', 'Content-Type: text/plain; charset=windows-1253', 'Content-Transfer-Encoding: 8bit', '',
            'Καλημέρα, η σύσκεψη του Κ.Ε.Σ.Υ. είναι αύριο.', '--b', 'Content-Type: text/html; charset="windows-1253"',
            'Content-Transfer-Encoding: 8bit', '', '<html><head><meta charset="windows-1253"></head><body><p>Καλημέρα, η <b>σύσκεψη</b> του Κ.Ε.Σ.Υ. είναι αύριο.</p></body></html>',
            '--b--', ''])];
        $user = $this->writer();

        $this->actingAs($user)->get('/inbox')->assertOk()->assertSee('Σύσκεψη')
            ->assertSee('Καλημέρα, η σύσκεψη του Κ.Ε.Σ.Υ. είναι αύριο.')->assertDontSee('δεν μπορεί να διαβαστεί')
            ->assertSee('/viewEmailHtml/7', false);

        $html = $this->actingAs($user)->get('/viewEmailHtml/7')->assertOk();
        $this->assertStringContainsString('<p>Καλημέρα, η <b>σύσκεψη</b> του Κ.Ε.Σ.Υ. είναι αύριο.</p>', $html->getContent());
        $this->assertSame('text/html; charset=utf-8', $html->headers->get('Content-Type'));

        Livewire::actingAs($user)->test(EmailInbox::class)->set('forms.7.fakelos', 'Φ.1')->call('register', 7, false)->assertHasNoErrors();
        $page = \App\Models\Attachment::where('mimeType', 'text/html')->sole();
        $this->assertStringContainsString('Καλημέρα, η σύσκεψη του Κ.Ε.Σ.Υ. είναι αύριο.', Storage::get($page->savedPath));
        $this->assertSame([[7, 'INBOX.inProtocol']], $this->mailbox->moves);
    }

    /**
     * Z33 (C19): the frame's CSP does not cover DNS prefetching and preconnect hints, nor a refresh: a sender's
     * `<link rel="dns-prefetch" href="//u123.track.example">` made the browser look the name up when the e-mail was
     * drawn, telling the sender when it was opened. They are removed from the HTML (as the .eml preview does), and the
     * response turns DNS prefetching off.
     */
    public function test_html_preview_asks_nothing_from_outside_through_hints(): void
    {
        $this->mailbox->messages = [7 => iconv('UTF-8', 'WINDOWS-1253', implode("\r\n", ['From: grafeio@example.org', 'To: protocol@example.org', 'Subject: HTML',
            'Date: Thu, 05 Mar 2026 10:15:00 +0200', 'MIME-Version: 1.0', 'Content-Type: text/html; charset=windows-1253', '',
            '<html><head><meta charset="windows-1253"><link rel="dns-prefetch" href="//u123.track.example">',
            '<LINK REL=preconnect HREF="https://u123.track.example"><link rel="prefetch" href="https://track.example/p.gif"/>',
            '<meta http-equiv="refresh" content="0;url=https://track.example/o"><base href="https://track.example/">',
            '<style>p { color: navy }</style></head><body><p>Καλημέρα, <b>σύσκεψη</b></p>',
            '<iframe src="https://track.example/f"></iframe><object data="https://track.example/o.swf"></object></body></html>', '']))];
        $user = $this->writer();
        $this->actingAs($user)->get('/inbox')->assertOk();

        $html = $this->actingAs($user)->get('/viewEmailHtml/7')->assertOk();

        $this->assertSame('off', $html->headers->get('X-DNS-Prefetch-Control'));
        $body = $html->getContent();
        $this->assertStringNotContainsStringIgnoringCase('track.example', $body, 'no link, meta refresh, base, frame or object left');
        $this->assertStringNotContainsStringIgnoringCase('<link', $body);
        $this->assertStringContainsString('<style>p { color: navy }</style>', $body, 'the e-mail\'s own styles stay');
        $this->assertStringContainsString('<b>σύσκεψη</b>', $body);
    }

    /**
     * Z33 review (R18): the summaries are cached for 7 days. Z33 (C14) reads a body without a charset as UTF-8 or
     * Windows-1253 (before: ISO-8859-1, «ÊáëçìÝñá»), so a summary cached before it is not used: the e-mail is read
     * again, and «Κείμενο» and Περίληψη get the right text, not what the older version cached.
     */
    public function test_summaries_cached_before_the_body_charset_fix_are_not_used(): void
    {
        $text = 'Καλημέρα σας, στέλνουμε τον πίνακα.';
        $bytes = iconv('UTF-8', 'WINDOWS-1253', $text);
        $this->mailbox->messages = [4 => implode("\r\n", ['From: grafeio@example.org', 'To: protocol@example.org', 'Subject: Πίνακας',
            'Date: Thu, 05 Mar 2026 10:15:00 +0200', 'MIME-Version: 1.0', 'Content-Type: text/plain', 'Content-Transfer-Encoding: 8bit',
            '', $bytes, ''])];
        $mojibake = iconv('ISO-8859-1', 'UTF-8', $bytes);
        $old = \App\Support\Mail\MailContent::summary(\App\Support\Mail\MailParser::parse($this->mailbox->messages[4]));
        $old['text'] = $mojibake;   // what the version before C14 cached
        \Illuminate\Support\Facades\Cache::put('inbox-summary:3:'.sha1($this->mailbox->id()).':'.$this->mailbox->uidValidity().':4', $old, now()->addDays(7));

        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class)->assertSet('uids', [4]);

        $page->assertSee($text)->assertDontSee($mojibake);
    }

    public function test_attachment_is_served_with_its_greek_name_to_inbox_users_only(): void
    {
        $user = $this->writer();
        $this->actingAs($user)->get('/inbox')->assertOk();

        $pdf = $this->actingAs($user)->get('/viewEmailAttachment/1/0')->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringContainsString("filename*=utf-8''".rawurlencode('Πρόσκληση ημερίδας 2026.pdf'), $pdf->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('inline;', $pdf->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $pdf->headers->get('X-Content-Type-Options'));
        // R4a: no sandbox for a PDF (Chrome refuses to show sandboxed PDFs); risky types: SafeFileTest
        $this->actingAs($user)->get('/viewEmailAttachment/1/9')->assertNotFound();

        $this->setting('allowedEmailUsers', 'someone-else');
        $this->actingAs($user)->get('/viewEmailAttachment/1/0')->assertRedirect();
    }

    /**
     * Z33 review (R17): an e-mail's .txt opens from Εισερχόμενα with the charset of its bytes (Z33, C13: the bytes as
     * sent, no longer turned into UTF-8), or the charset its part declares: before, «charset=utf-8» over Windows-1253
     * or ISO-8859-7 bytes showed garbage.
     */
    public function test_a_text_attachment_opens_with_its_own_charset(): void
    {
        $text = "Ανακοίνωση: Άδεια εκπαιδευτικών\n";
        $part = fn (string $type, string $name, string $bytes) => ['--b', "Content-Type: $type; name=\"$name\"",
            "Content-Disposition: attachment; filename=\"$name\"", 'Content-Transfer-Encoding: base64', '', chunk_split(base64_encode($bytes))];
        $this->mailbox->messages = [5 => implode("\r\n", array_merge(['From: grafeio@example.org', 'To: protocol@example.org', 'Subject: TXT',
            'Date: Thu, 05 Mar 2026 10:15:00 +0200', 'MIME-Version: 1.0', 'Content-Type: multipart/mixed; boundary="b"', '',
            '--b', 'Content-Type: text/plain; charset=utf-8', '', 'Σας στέλνω τις ανακοινώσεις.'],
            $part('text/plain', 'nea.txt', $text), $part('text/plain; charset=windows-1253', 'palia.txt', iconv('UTF-8', 'WINDOWS-1253', $text)),
            $part('text/plain; charset=iso-8859-7', 'iso.txt', iconv('UTF-8', 'ISO-8859-7', $text)),
            $part('text/plain', 'xoris.txt', iconv('UTF-8', 'WINDOWS-1253', $text)), ['--b--', '']))];
        $user = $this->writer();
        $this->actingAs($user)->get('/inbox')->assertOk();

        $type = fn (int $key) => $this->actingAs($user)->get("/viewEmailAttachment/5/$key")->assertOk()->headers->get('Content-Type');
        $this->assertSame('text/plain; charset=utf-8', $type(0));
        $this->assertSame('text/plain; charset=windows-1253', $type(1));
        $this->assertSame('text/plain; charset=iso-8859-7', $type(2), 'as declared: Ά is another byte in ISO-8859-7');
        $this->assertSame('text/plain; charset=windows-1253', $type(3), 'no charset, not UTF-8: Greek of older programs');
    }

    /** R4c: an e-mail's attachments have 👁 (‹ › within the e-mail); converted ones are previewed for inbox users only */
    public function test_attachments_are_previewed_for_inbox_users_only(): void
    {
        $csv = iconv('UTF-8', 'WINDOWS-1253', "Επώνυμο;Όνομα\nΔοκιμής;Μαρία\n");
        $this->mailbox->messages = [5 => implode("\r\n", ['From: grafeio@example.org', 'To: protocol@example.org', 'Subject: CSV',
            'Date: Thu, 05 Mar 2026 10:15:00 +0200', 'MIME-Version: 1.0', 'Content-Type: multipart/mixed; boundary="b"', '',
            '--b', 'Content-Type: text/plain; charset=utf-8', '', 'Σας στέλνω τον πίνακα.', '--b',
            'Content-Type: text/csv; name="pinakas.csv"', 'Content-Disposition: attachment; filename="pinakas.csv"',
            'Content-Transfer-Encoding: base64', '', chunk_split(base64_encode($csv)), '--b--', ''])];
        $user = $this->writer();
        $page = Livewire::actingAs($user)->test(EmailInbox::class);
        $page->assertSeeHtml('data-preview-kind="text" data-preview-src="' . url('/previewEmailAttachment/5/0') . '"')
            ->assertSeeHtml('data-preview-group="mail-5"');

        $this->actingAs($user)->get('/inbox')->assertOk();
        $r = $this->actingAs($user)->get('/previewEmailAttachment/5/0')->assertOk()->assertSee('Δοκιμής;Μαρία');
        $this->assertStringStartsWith('sandbox;', $r->headers->get('Content-Security-Policy'));
        $this->actingAs($user)->get('/previewEmailAttachment/5/9')->assertNotFound();

        $this->setting('allowedEmailUsers', 'someone-else');
        $this->actingAs($user)->get('/previewEmailAttachment/5/0')->assertRedirect();
    }

    /** R5c: the page says so itself (before: back to the previous page with a pop-up) */
    public function test_unreachable_mail_server_shows_a_reference_code(): void
    {
        $this->mailbox->unreachable = true;

        $page = $this->actingAs($this->writer())->get('/inbox')->assertOk();

        $page->assertSee('Η σύνδεση με τον λογαριασμό email απέτυχε');
        $this->assertMatchesRegularExpression('/Κωδικός σφάλματος: E-[A-Z0-9]{6}/', $page->getContent());
    }

    /**
     * R5c: one page of the inbox: a list of its e-mails on the left (links to each message), each message with its
     * form, its attachments (type and size from the MIME structure) and its text/HTML in sections that open and close.
     */
    public function test_page_lists_its_messages_with_attachments_and_sections(): void
    {
        $this->setting('emailNumFetch', 8);
        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class);

        $html = $page->html();
        foreach (range(1, 8) as $uid) {
            $this->assertStringContainsString('href="#msg-'.$uid.'"', $html, "sidebar link to $uid");
            $this->assertStringContainsString('id="msg-'.$uid.'"', $html);
        }
        $page->assertSee('Πρόσκληση ημερίδας 2026.pdf')            // 01: attachment name
            ->assertSeeHtml('data-part-switch')->assertSeeHtml('data-part-shown="html"')   // R5zr: one switch, HTML by default
            ->assertSeeHtml('/viewEmailAttachment/1/0');
        // size of the decoded attachment, as stored (not of its base64 text)
        $size = strlen(\App\Support\Mail\MailContent::attachment(\App\Support\Mail\MailParser::parse($this->mailbox->messages[1]), '0')['content']);
        $page->assertSee(\App\Support\FileBadge::size($size));
        // the form is filled in from the e-mail (the old inbox's defaults)
        $this->assertStringStartsWith('Διεύθυνση Π.Ε. Δοκιμής <', $page->get('forms.1.in_arxi_ekdosis'));
        $this->assertSame([true], $page->get('forms.1.files'), 'attachments ticked');
    }

    public function test_pages_and_an_emptied_page_goes_back_to_the_first(): void
    {
        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class);
        $this->assertSame([1, 2, 3], $page->get('uids'));
        $page->call('gotoPage', 3);
        $this->assertSame([7, 8], $page->get('uids'));
        $page->assertSee('Σελίδα 3 από 3');

        // the last page's e-mails were registered by someone else meanwhile
        unset($this->mailbox->messages[7], $this->mailbox->messages[8]);
        $page->call('refresh');
        $this->assertSame(1, $page->get('page'));
        $this->assertSame([1, 2, 3], $page->get('uids'));
    }

    public function test_mark_as_read_moves_the_email_and_says_so_in_its_place(): void
    {
        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class);

        $page->call('markRead', 2)->assertHasNoErrors()->assertSee('Μεταφέρθηκε στα αναγνωσμένα');
        $this->assertSame([[2, 'INBOX.beenRead']], $this->mailbox->moves);
        $page->call('markRead', 2);   // twice: nothing more
        $this->assertCount(1, $this->mailbox->moves);
        $page->call('markRead', 99);  // not on this page: nothing
        $this->assertCount(1, $this->mailbox->moves);

        $this->mailbox->refuseMoves = true;
        $page->call('markRead', 3)->assertHasErrors('forms.3.form');
    }

    /** R5c: registering on the page: the result in the e-mail's place, an error at its field (the e-mail stays). */
    public function test_register_shows_the_result_or_the_error_in_place(): void
    {
        $this->setting('protocolValidate', 1);
        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class);

        // 01 has an attachment: without a folder it is not registered, and the page says why at the folder
        $page->call('register', 1, false)->assertHasErrors('forms.1.fakelos');
        $this->assertSame(0, \App\Models\Protocol::count());
        $page->set('forms.1.thema', '')->set('forms.1.fakelos', 'Φ.1')->set('forms.1.fakelos', 'Φ.1')->call('register', 1, false)->assertHasErrors('forms.1.thema');

        $page->set('forms.1.thema', 'Ημερίδα')->set('forms.1.fakelos', 'Φ.1')->call('register', 1, false)->assertHasNoErrors();
        $p = \App\Models\Protocol::sole();
        $page->assertSeeHtml("Καταχωρίστηκε με αριθμό <strong>{$p->protocolnum}/{$p->etos}</strong>")->assertSeeHtml('/home/'.$p->id);
        $this->assertSame([[1, 'INBOX.inProtocol']], $this->mailbox->moves);
        $page->set('forms.1.fakelos', 'Φ.1')->call('register', 1, false);   // pressed again: no second protocol
        $this->assertSame(1, \App\Models\Protocol::count());
    }

    /**
     * R5x (owner, 2026-11-26): a registered e-mail's envelope is marked; a new one is not. R5y (owner, 2026-11-27): green
     * (is-saved), and one moved to «Αναγνωσμένα» grey (is-read); each tells the page to follow the e-mail (inbox-done).
     */
    public function test_a_registered_email_is_marked_in_any_look(): void
    {
        $this->setting('protocolValidate', 1);
        $this->setting('inboxEnvelope', 'airmail');
        $user = $this->writer();
        $page = Livewire::actingAs($user)->test(EmailInbox::class);
        $this->assertStringNotContainsString('is-saved', $page->html(), 'nothing registered yet');

        $this->assertStringNotContainsString('is-read', $page->html());

        $page->set('forms.1.fakelos', 'Φ.1')->set('forms.1.thema', 'Ημερίδα')->call('register', 1, false)->assertHasNoErrors()
            ->assertDispatched('inbox-done', uid: 1);
        $page->call('markRead', 2)->assertHasNoErrors()->assertDispatched('inbox-done', uid: 2);
        $html = $page->html();
        $this->assertSame(1, substr_count($html, 'is-saved'), 'only the registered one, not the one moved to «read»');
        $this->assertMatchesRegularExpression('~class="inbox-envelope inbox-envelope-airmail is-saved" wire:key="env-1"~', $html);
        $this->assertMatchesRegularExpression('~class="inbox-envelope inbox-envelope-airmail is-read" wire:key="env-2"~', $html);
        $this->assertSame(1, substr_count($html, 'is-read'));

        $this->actingAs($user)->postJson('/preferences', ['key' => 'envelope', 'value' => 'none'])->assertOk();
        $html = $page->call('envelopeChanged')->html();
        $this->assertMatchesRegularExpression('~class="inbox-noenvelope is-saved" wire:key="env-1"~', $html);
        $this->assertMatchesRegularExpression('~class="inbox-noenvelope is-read" wire:key="env-2"~', $html);
        $this->assertSame(1, substr_count($html, 'is-saved'));
    }

    /** R5zm (owner, 2026-12-16): the stamp button only when one of the protocol's files takes a stamp (not an .eml alone) */
    public function test_no_stamp_button_for_a_protocol_with_only_its_email(): void
    {
        $this->setting('protocolValidate', 0);
        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class)->set('forms.1.files', [])
            ->set('forms.1.fakelos', 'Φ.1')->call('register', 1, false)->assertHasNoErrors();
        $html = $page->html();
        $this->assertStringContainsString('inbox-saved-files', $html, 'the e-mail itself is listed');
        $this->assertStringContainsString('.eml', $html);
        $this->assertStringNotContainsString('saved-stamp-1-input', $html);
        $this->assertStringNotContainsString('pane-stamp-1-input', $html);
    }

    /**
     * R5t (owner, 2026-11-25): an e-mail's attachments have no number before registering: the preview window has no
     * «Με σφραγίδα» for them; once registered, the protocol's files are listed with 👁 and the switch
     */
    public function test_files_are_stamped_only_after_registering(): void
    {
        $this->setting('protocolValidate', 1);
        $page = Livewire::actingAs($creator = $this->writer())->test(EmailInbox::class);
        $other = Livewire::actingAs($otherWriter = $this->writer())->test(EmailInbox::class);   // another writer, the same e-mails on screen
        $this->actingAs($creator);   // Livewire tests share one signed-in user: each click as its own user
        $before = $page->html();
        $this->assertStringContainsString('data-preview-kind="pdf"', $before, 'e-mail 1 has a PDF');
        $this->assertStringNotContainsString('data-preview-stampable', $before);
        $this->assertStringNotContainsString('inbox-saved-files', $before);

        $page->set('forms.1.fakelos', 'Φ.1')->set('forms.1.thema', 'Ημερίδα')->call('register', 1, false)->assertHasNoErrors();
        $p = \App\Models\Protocol::sole();
        $html = $page->html();
        $saved = substr($html, strpos($html, 'inbox-saved-files'));
        $saved = substr($saved, 0, strpos($saved, 'inbox-done-actions'));
        $pdf = \App\Models\Attachment::where('protocol_id', $p->id)->where('name', 'like', '%.pdf')->sole();
        $this->assertStringContainsString("Τα αρχεία του πρωτοκόλλου {$p->protocolnum}/{$p->etos}", $saved);
        $this->assertStringContainsString('id="saved-stamp-1-input" data-stamp-toggle', $saved);
        $this->assertMatchesRegularExpression('~data-preview-kind="pdf" data-preview-src="'.preg_quote(url('/download/'.$pdf->id), '~').'".*?data-preview-group="saved-'.$p->id.'".*?data-preview-stampable="1"~s', $saved);
        $this->assertSame(\App\Models\Attachment::where('protocol_id', $p->id)->count(), substr_count($saved, 'inbox-saved-file"'), 'every file, the e-mail itself too');
        $this->assertStringNotContainsString('data-preview-stamp-later', $saved, 'R5z: registered: the real switch');
        // R5zf (owner, 2026-12-11): the e-mail as it arrived (Εμφάνιση email) promises no stamp to come: it has its number
        $card = substr($html, strpos($html, 'id="msg-1"'));
        $card = substr($card, 0, strpos($card, '</article>'));
        $this->assertStringContainsString('/viewEmailAttachment/1/', $card, 'the e-mail as it arrived is in its card');
        $this->assertStringNotContainsString('data-preview-stamp-later', $card, 'registered: nothing greyed out in its card');
        // the window's switch: in the page, hidden or shown by preview.js per file
        $this->assertStringContainsString('id="preview-stamp"', $this->actingAs($this->writer())->get('/inbox')->getContent());

        // review of R5t: another user told «already registered» sees its files only if they may see the protocol
        $this->setting('limitProtocolAccessList', 1);
        $this->actingAs($otherWriter);   // R5zm: what the form offered them is theirs (their own name as Παραλήπτης)
        $other->set('forms.1.fakelos', 'Φ.1')->set('forms.1.keywords', 'δική μου')->call('register', 1, false);
        $this->assertStringContainsString('Η φόρμα σας ΔΕΝ καταχωρίστηκε', $other->html());
        // R5zm: what they typed, but not what the protocol has: not theirs to see
        $this->assertSame([['Φάκελος', 'Φ.1', null], ['Λέξεις κλειδιά', 'δική μου', null]], $other->get('done')[1]['lost']);
        $this->assertStringNotContainsString('Στο πρωτόκολλο</th>', $other->html());
        $this->assertStringNotContainsString('inbox-saved-files', $other->html(), 'not the creator nor assigned: no file names');
        $this->setting('limitProtocolAccessList', 0);
        $this->assertStringContainsString('inbox-saved-files', $other->call('envelopeChanged')->html(), 'without the limit: as the list shows it');

        // in the trash since: no files to show
        app(\App\Services\Protocols\ProtocolTrash::class)->trash($this->admin(), $p);
        $this->assertStringNotContainsString('inbox-saved-files', $page->call('envelopeChanged')->html());
    }

    /** R5s (owner, 2026-11-25): every e-mail needs a folder, with or without attachments (before: only with ticked files) */
    public function test_every_email_needs_a_folder(): void
    {
        $this->setting('protocolValidate', 1);
        $this->setting('alwaysShowFakelosInViewEmails', 0);   // the old setting, off: no longer matters
        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class);

        // attachments unticked (registered before without a folder)
        $page->set('forms.1.files', [])->call('register', 1, false)->assertHasErrors('forms.1.fakelos');
        $this->assertSame('Για να καταχωρίσετε ένα email επιλέξτε Φάκελο.', $page->errors()->first('forms.1.fakelos'));
        // and with the receipt, and «register anyway»: the same
        $page->set('forms.1.reply_to_email', 'sender@example.org')->call('register', 1, true)->assertHasErrors('forms.1.fakelos');
        $page->call('register', 1, false, true)->assertHasErrors('forms.1.fakelos');
        $this->assertSame(0, \App\Models\Protocol::count());
        // with ticked files: said so
        $page->set('forms.2.files', ['0' => true])->call('register', 2, false)->assertHasErrors('forms.2.fakelos');

        // the service refuses it too, whoever calls it
        try {
            \App\Services\Mail\EmailRegistration::checkFolder(['fakelos' => ' '], []);
            $this->fail('no folder accepted');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('fakelos', $e->errors());
        }

        // a folder: registered
        $page->set('forms.1.fakelos', 'Φ.1')->call('register', 1, false)->assertHasNoErrors();
        $this->assertSame('Φ.1', \App\Models\Protocol::sole()->fakelos);

        // the inbox's folder picker has no «— Χωρίς φάκελο»; the setting is gone from Ρυθμίσεις
        $this->assertStringContainsString("folderPicker({ model: 'forms.2.fakelos', choices: [] })", $page->html());
        $this->assertArrayNotHasKey('alwaysShowFakelosInViewEmails', collect(\App\Support\SettingsCatalog::groups())->flatMap(fn ($g) => $g['settings'])->all());
    }

    /** R5r (owner, 2026-11-25): refused: the reason right above the buttons, and the browser is told to show it */
    public function test_a_refused_registration_says_why_above_the_buttons(): void
    {
        $this->setting('protocolValidate', 1);
        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class);

        $page->call('register', 1, false)->assertHasErrors('forms.1.fakelos')->assertDispatched('inbox-register-refused', uid: 1);
        $html = $page->html();
        $form = substr($html, strpos($html, 'id="msg-1"'), strpos($html, 'id="mail-1"') - strpos($html, 'id="msg-1"'));
        $this->assertMatchesRegularExpression('~inbox-register-error.*?Δεν καταχωρίστηκε\.</strong>\s*Για να καταχωρίσετε email με συνημμένα.*?data-goto-invalid="1".*?</div>.*?data-action="register"~s', $form);
        $this->assertStringContainsString('invalid-feedback', $form, 'and at the field, as before');
        $this->assertStringNotContainsString('inbox-register-error', substr($html, strpos($html, 'id="msg-2"')), 'only that e-mail');
        // the notice «Καταχωρίζεται…» and the spinners wait half a second (a quick refusal does not flash them)
        $this->assertMatchesRegularExpression('~inbox-saving" role="status" style="display: none" wire:loading\.flex\.delay\.longer~', $form);
        // R5y (owner, 2026-11-27): one spinner only, in that notice; the buttons are only disabled while it runs
        $this->assertSame(1, substr_count($form, 'class="spinner-border '));
        $this->assertMatchesRegularExpression('~data-action="register">\s*<i class="bi bi-journal-plus" aria-hidden="true"></i> Καταχώριση~', $form);
        $this->assertMatchesRegularExpression('~wire:loading.attr="disabled" wire:target="register,markRead" data-action="register"~', $form);

        // fixed and registered: no message, no event
        $page->set('forms.1.fakelos', 'Φ.1')->set('forms.1.thema', 'Ημερίδα')->set('forms.1.fakelos', 'Φ.1')->call('register', 1, false)
            ->assertHasNoErrors()->assertNotDispatched('inbox-register-refused');
        $this->assertStringNotContainsString('inbox-register-error', $page->html());
    }

    /** The move after registering fails: the protocol is registered, the page says not to register it again. */
    public function test_failed_move_after_registering_is_a_warning(): void
    {
        $this->mailbox->refuseMoves = true;
        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class);

        $page->set('forms.1.files.0', false)->set('forms.1.fakelos', 'Φ.1')->call('register', 1, false)->assertHasNoErrors();

        $this->assertSame(1, \App\Models\Protocol::count());
        $page->assertSee('μην το καταχωρίσετε ξανά');
        // review of R5f: the e-mail is still in the inbox: the badge says so (8), it is not lowered to 7
        $page->assertDispatched('inbox-count', count: 8);
    }

    public function test_receipt_needs_an_address_and_is_sent_to_it(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class);
        $page->set('forms.2.reply_to_email', '')->set('forms.2.fakelos', 'Φ.1')->call('register', 2, true)->assertHasErrors('forms.2.reply_to_email');
        $this->assertSame(0, \App\Models\Protocol::count());

        $page->set('forms.2.reply_to_email', 'sender@example.org')->set('forms.2.files', [])->set('forms.2.fakelos', 'Φ.1')->call('register', 2, true)->assertHasNoErrors();
        $this->assertStringContainsString('απόδειξη παραλαβής σε sender@example.org', \App\Models\Protocol::sole()->paratiriseis);
    }

    /** R6m: «Αποστολή απόδειξης για κάθε e-mail» is kept by the server too, not only by hiding «Καταχώριση» */
    public function test_always_receipt_is_enforced_on_the_server(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $this->setting('alwaysSendReceitForEmails', '1');
        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class);
        $page->set('forms.2.reply_to_email', '')->set('forms.2.fakelos', 'Φ.1')->call('register', 2, false)->assertHasErrors('forms.2.reply_to_email');
        $this->assertSame(0, \App\Models\Protocol::count());
        $page->set('forms.2.reply_to_email', 'sender@example.org')->set('forms.2.files', [])->call('register', 2, false)->assertHasNoErrors();
        $this->assertStringContainsString('απόδειξη παραλαβής σε sender@example.org', \App\Models\Protocol::sole()->paratiriseis);
    }

    /** Readers, users without inbox access and logged-out visitors get neither the page nor its actions. */
    public function test_only_writers_with_inbox_access(): void
    {
        $this->actingAs($this->writer())->get('/inbox')->assertOk()->assertSeeLivewire(EmailInbox::class);
        $this->actingAs($this->writer())->get('/viewEmails?imap_page=2')->assertRedirect('/inbox?page=2');
        $this->actingAs($this->reader())->get('/inbox')->assertRedirect();
        Livewire::actingAs($this->reader())->test(EmailInbox::class)->assertForbidden();

        $writer = $this->writer();
        $page = Livewire::actingAs($writer)->test(EmailInbox::class);
        $this->setting('allowedEmailUsers', 'someone-else');
        $page->set('forms.1.fakelos', 'Φ.1')->assertForbidden();   // Z17c: every request checks, not only «Καταχώριση»
        $this->actingAs($writer)->get('/inbox')->assertRedirect();
        auth()->logout();
        $this->get('/inbox')->assertRedirect('/login');
    }

    /**
     * Review of R5c: users who may choose the number (administrators, checks off) or the date (allowWriterChangeDate)
     * register e-mails too: the number is given on save, dated today. Before the fix: refused on fields the page lacks.
     */
    public function test_users_who_may_choose_number_or_date_register_too(): void
    {
        $this->setting('protocolValidate', 0);
        $this->setting('allowWriterChangeDate', 1);
        foreach ([[$this->admin(), 2], [$this->writer(), 3]] as [$user, $uid]) {
            Livewire::actingAs($user)->test(EmailInbox::class)->set("forms.$uid.files", [])->set("forms.$uid.fakelos", 'Φ.1')->call('register', $uid, false)->assertHasNoErrors();
        }
        $this->assertSame(2, \App\Models\Protocol::count());
        foreach (\App\Models\Protocol::all() as $p) {
            $this->assertSame((int) now()->year, (int) $p->etos);
            $this->assertSame(now()->format('Y-m-d'), $p->dateOf('protocoldate')->format('Y-m-d'));
        }
    }

    /**
     * R5m (owner, 2026-11-23: the cache must be safe for several users): two users with the same page open click the
     * same e-mail. The second sees who registered it and its number, and no second protocol is made.
     */
    public function test_an_email_is_registered_once_whoever_has_it_on_screen(): void
    {
        $this->setting('protocolValidate', 0);
        $anna = \App\Models\User::factory()->writer()->create(['name' => 'Άννα Δοκιμαστική']);
        $first = Livewire::actingAs($anna)->test(EmailInbox::class)->set('forms.2.files', []);
        $second = Livewire::actingAs($writer = $this->writer())->test(EmailInbox::class)->set('forms.2.files', []);   // opened before

        $this->actingAs($anna);   // each click as its own user (one request each in the browser)
        $first->set('forms.2.fakelos', 'Φ.1')->call('register', 2, false)->assertHasNoErrors();
        $this->assertSame(1, \App\Models\Protocol::count());
        $this->actingAs($writer);
        $label = $first->get('done')[2]['label'];

        $second->set('forms.2.fakelos', 'Φ.1')->call('register', 2, true)->assertHasNoErrors()
            ->assertSee('Η φόρμα σας ΔΕΝ καταχωρίστηκε')->assertSee('από τον χρήστη Άννα Δοκιμαστική')->assertSee($label)
            ->assertSee('Ό,τι είχατε συμπληρώσει υπάρχει ήδη στο πρωτόκολλο.');   // R5zm: the same folder
        $second->set('forms.2.fakelos', 'Φ.1')->call('register', 2, false, true);   // not even "register anyway"
        $this->assertSame(1, \App\Models\Protocol::count());

        // marked read by one user: another's register does nothing either
        $third = Livewire::actingAs($writer)->test(EmailInbox::class)->set('forms.3.files', []);
        $this->actingAs($anna);
        $first->call('markRead', 3)->assertHasNoErrors();
        $this->actingAs($writer);
        $third->set('forms.3.fakelos', 'Φ.1')->call('register', 3, false)->assertSee('Το email είχε ήδη μεταφερθεί στα αναγνωσμένα (Άννα Δοκιμαστική).');
        $this->assertSame(1, \App\Models\Protocol::count());
    }

    /**
     * Review of R5m: registered, but the move failed (the e-mail stays in the inbox on purpose). «Αναγνωσμένο» still
     * moves it out, as before the claims; it is never registered again.
     */
    public function test_a_registered_email_whose_move_failed_can_still_be_marked_read(): void
    {
        $this->setting('protocolValidate', 0);
        $this->mailbox->refuseMoves = true;
        Livewire::actingAs($this->writer())->test(EmailInbox::class)->set('forms.2.files', [])
            ->set('forms.2.fakelos', 'Φ.1')->call('register', 2, false)->assertSee('το πρωτόκολλο έχει ήδη καταχωριστεί');
        $this->assertSame(1, \App\Models\Protocol::count());
        $this->assertSame([], $this->mailbox->moves);

        $this->mailbox->refuseMoves = false;   // the server works again; the e-mail is still in the inbox
        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class);
        $page->call('markRead', 2)->assertHasNoErrors()->assertSee('μεταφέρθηκε τώρα στα αναγνωσμένα');
        $this->assertSame([[2, \App\Services\Mail\MailFolders::read()]], $this->mailbox->moves);
        $this->assertSame('registered', $page->get('done')[2]['type']);

        // and it is still never registered again
        Livewire::actingAs($this->writer())->test(EmailInbox::class)->set('forms.2.files', [])->set('forms.2.fakelos', 'Φ.1')->call('register', 2, false, true);
        $this->assertSame(1, \App\Models\Protocol::count());
    }

    /**
     * Z33 (C18): «registered once» does not wait for the mail server. The claim is recorded as soon as the protocol is
     * saved, before the e-mail is moved: a request killed during a slow move (nginx 180 s, PHP-FPM 200 s) left a protocol,
     * the e-mail in the inbox and no claim, so it could be registered again. And the claim's lock outlives the request.
     */
    public function test_an_email_is_claimed_as_registered_before_it_is_moved(): void
    {
        $this->setting('protocolValidate', 0);
        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class)->set('forms.2.files', []);
        $claims = app(\App\Services\Mail\InboxClaims::class);
        $atMove = null;
        $this->mailbox->beforeMove = function () use (&$atMove, $claims, $page) {
            $atMove = $claims->done($page->get('mailboxId'), $page->get('uidValidity'), 2);
        };

        $page->set('forms.2.fakelos', 'Φ.1')->call('register', 2, false)->assertHasNoErrors();

        $p = \App\Models\Protocol::sole();
        $this->assertSame('registered', $atMove['type'] ?? null, 'claimed before the move');
        $this->assertSame("{$p->protocolnum}/{$p->etos}", $atMove['label']);
        $this->assertNotSame('', $atMove['user']);

        $fpm = preg_match('/request_terminate_timeout = (\d+)s/', file_get_contents(base_path('Dockerfile')), $m) ? (int) $m[1] : 0;
        $this->assertGreaterThan(0, $fpm);
        $this->assertGreaterThan($fpm, (new \ReflectionClassConstant(\App\Services\Mail\InboxClaims::class, 'LOCK_SECONDS'))->getValue(),
            'the lock lasts longer than any request may run');
    }

    /** R5m: while one user's registration runs, another's click on the same e-mail is told to wait */
    public function test_an_email_being_registered_by_another_user_waits(): void
    {
        $this->setting('protocolValidate', 0);
        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class)->set('forms.2.files', []);
        $lock = app(\App\Services\Mail\InboxClaims::class)->lock($page->get('mailboxId'), $page->get('uidValidity'), 2);
        $this->assertTrue($lock->get());   // someone else holds it

        $page->set('forms.2.fakelos', 'Φ.1')->call('register', 2, false)->assertHasErrors('forms.2.form')
            ->assertSee('Άλλος χρήστης καταχωρίζει αυτή τη στιγμή αυτό το email.');
        $page->call('markRead', 2)->assertHasErrors('forms.2.form');
        $this->assertSame(0, \App\Models\Protocol::count());

        $lock->release();
        $page->set('forms.2.fakelos', 'Φ.1')->call('register', 2, false)->assertHasNoErrors();
        $this->assertSame(1, \App\Models\Protocol::count());
    }

    /**
     * R5o (owner, 2026-11-23): the form has the protocol form's sections and colours: Εισερχόμενο (green), Εξερχόμενο
     * (blue, folded); the HTML opens in a new tab from an icon next to «Εμφάνιση HTML»; no "✓ = …" note.
     */
    public function test_the_form_has_incoming_and_folded_outgoing_sections(): void
    {
        $this->setting('emailNumFetch', 8);
        $html = Livewire::actingAs($this->writer())->test(EmailInbox::class)->html();

        $this->assertStringContainsString('data-section="incoming"', $html);
        $this->assertMatchesRegularExpression('~<legend class="card-header[^"]*bg-success-subtle[^"]*">Εισερχόμενο</legend>~', $html);
        $this->assertMatchesRegularExpression('~data-section="outgoing">\s*<legend class="card-header[^"]*bg-info-subtle~', $html);
        $this->assertStringContainsString('id="f-2-out_to"', $html);
        $this->assertStringContainsString('id="f-2-out_date"', $html);
        $this->assertStringContainsString('id="f-2-out_perilipsi"', $html);
        $this->assertMatchesRegularExpression('~id="out-2" x-show="open"\s+style="display: none"~', $html);   // folded
        $this->assertStringContainsString('class="btn btn-sm btn-link px-1 text-reset inbox-html-tab"', $html);
        $this->assertStringNotContainsString('HTML σε νέα καρτέλα</', $html);
        $this->assertStringNotContainsString('αποθηκεύεται με το πρωτόκολλο', $html);
        // the list on the left shows each e-mail's place, as its header; headers are lavender (inbox-message-head)
        // (R5zv: the number alone, the total is in the pager and in the e-mail's «N από M»)
        $this->assertSame(8, substr_count($html, 'inbox-sidebar-n"'));
        $this->assertMatchesRegularExpression('~inbox-sidebar-n">1</span>~', $html);
        $this->assertMatchesRegularExpression('~inbox-sidebar-n">8</span>~', $html);
        $this->assertSame(8, substr_count($html, 'card-header d-flex flex-wrap gap-2 align-items-baseline inbox-message-head'));
        // R5p (replaces R5o's thin line): each e-mail in an envelope, «N από M», the sender and the date on its strip
        $this->assertSame(8, substr_count($html, 'class="inbox-envelope inbox-envelope-airmail"'));
        $this->assertStringNotContainsString('inbox-sep', $html);
        $this->assertMatchesRegularExpression('~<span class="inbox-envelope-n">2 από 8</span>~', $html);
    }

    /** R5p: the three looks (setting inboxEnvelope); an unknown value falls back to air mail */
    public function test_the_envelope_look_follows_the_setting(): void
    {
        $this->setting('emailNumFetch', 2);
        foreach (['paper' => 'paper', 'plain' => 'plain', 'airmail' => 'airmail', 'nonsense' => 'airmail'] as $value => $class) {
            $this->setting('inboxEnvelope', $value);
            $html = Livewire::actingAs($this->writer())->test(EmailInbox::class)->html();
            $this->assertSame(2, substr_count($html, "class=\"inbox-envelope inbox-envelope-$class\""), $value);
        }
        // the sender and the date on the strip
        $this->assertMatchesRegularExpression('~<span class="inbox-envelope-from text-truncate">[^<]+~', $html);
        $this->assertMatchesRegularExpression('~<span class="inbox-envelope-date text-nowrap">\d{2}/\d{2}/\d{4} \d{2}:\d{2}</span>~', $html);
    }

    /**
     * R5za (owner, 2026-12-08): with an envelope look, «N από M» and the date are shown once, on the envelope's strip;
     * the e-mail's header keeps them only for screen readers (the strip is aria-hidden). «none» has no strip: the header
     * shows them.
     */
    public function test_an_envelope_shows_the_place_and_the_date_once(): void
    {
        $this->setting('emailNumFetch', 2);
        $user = $this->writer();
        $head = '~<header class="card-header[^"]*inbox-message-head">\s*(.*?)</header>~s';
        foreach (['airmail', 'paper', 'plain'] as $look) {
            $this->actingAs($user)->postJson('/preferences', ['key' => 'envelope', 'value' => $look])->assertOk();
            $html = Livewire::actingAs($user->fresh())->test(EmailInbox::class)->html();
            $this->assertSame(2, substr_count($html, '<span class="inbox-envelope-n">'), $look);
            $this->assertSame(2, substr_count($html, 'inbox-envelope-date text-nowrap">'), $look);
            preg_match_all($head, $html, $heads);
            $this->assertCount(2, $heads[1], $look);
            foreach ($heads[1] as $h) {
                $this->assertMatchesRegularExpression('~<span class="visually-hidden">\d+ από 8</span>~', $h, $look);
                $this->assertMatchesRegularExpression('~<small class="visually-hidden">\d{2}/\d{2}/\d{4} \d{2}:\d{2}:\d{2}</small>~', $h, $look);
                $this->assertStringNotContainsString('badge', $h, "$look: no visible «N από M» in the header");
                $this->assertStringContainsString('inbox-subject', $h, $look);
            }
        }
        $this->actingAs($user)->postJson('/preferences', ['key' => 'envelope', 'value' => 'none'])->assertOk();
        $html = Livewire::actingAs($user->fresh())->test(EmailInbox::class)->html();
        preg_match_all($head, $html, $heads);
        $this->assertCount(2, $heads[1]);
        $this->assertMatchesRegularExpression('~<span class="badge text-bg-primary">1 από 8</span>~', $heads[1][0], 'none: the header shows it');
        $this->assertMatchesRegularExpression('~<small class="text-body-secondary text-nowrap">\d{2}/\d{2}/\d{4} \d{2}:\d{2}:\d{2}</small>~', $heads[1][0]);
        $this->assertStringNotContainsString('visually-hidden', $heads[1][0]);
    }

    /** R5q (owner, 2026-11-25): each user's own look, from the user menu; «none» = R5o's thin line; the setting is the default */
    public function test_each_user_chooses_the_look_and_none_is_the_line(): void
    {
        $this->setting('emailNumFetch', 2);
        $this->setting('inboxEnvelope', 'paper');
        [$a, $b] = [$this->writer(), $this->writer()];
        $look = fn ($u) => Livewire::actingAs($u->fresh())->test(EmailInbox::class)->html();

        $this->assertSame(2, substr_count($look($a), 'class="inbox-envelope inbox-envelope-paper"'), 'not chosen: the setting');
        $this->actingAs($a)->postJson('/preferences', ['key' => 'envelope', 'value' => 'none'])->assertOk();
        $html = $look($a);
        $this->assertStringNotContainsString('inbox-envelope-', $html);
        $this->assertSame(1, substr_count($html, 'class="inbox-sep"'), 'between the two e-mails only');
        $this->assertMatchesRegularExpression('~<span class="inbox-sep-label">.*?2 από 8.*?</span>~s', $html);
        $this->assertSame(2, substr_count($html, 'class="inbox-noenvelope"'));
        $this->assertSame(2, substr_count($look($b), 'class="inbox-envelope inbox-envelope-paper"'), 'another user keeps the default');

        $this->actingAs($a)->postJson('/preferences', ['key' => 'envelope', 'value' => 'plain'])->assertOk();
        $this->assertSame(2, substr_count($look($a), 'class="inbox-envelope inbox-envelope-plain"'));
        $this->actingAs($a)->postJson('/preferences', ['key' => 'envelope', 'value' => 'lace'])->assertStatus(422);
        $this->actingAs($b)->postJson('/preferences', ['key' => 'envelope', 'value' => 'airmail'])->assertOk();
        $this->actingAs($b)->postJson('/preferences', ['key' => 'envelope', 'value' => null])->assertOk();   // back to the setting
        $this->assertArrayNotHasKey('envelope', $b->fresh()->preferences ?? []);
        $this->setting('inboxEnvelope', 'none');   // «Καμία» as the default too
        $this->assertSame(1, substr_count($look($b), 'class="inbox-sep"'));

        // a choice made with the inbox open draws it again
        Livewire::actingAs($a->fresh())->test(EmailInbox::class)->dispatch('envelope-changed')->assertSee('inbox-envelope-plain', false);

        // the four looks, the chosen one pressed; R5u (owner, 2026-11-25): only on the inbox's page. R3l (owner,
        // 2026-11-30): under ⚙ right after «Ανανέωση», with a tooltip; not in the user menu
        $menu = $this->actingAs($a->fresh())->get('/inbox')->getContent();
        $this->assertMatchesRegularExpression('~Ανανέωση\s*(?:<span (?:(?!</button>).)*)?</button>\s*(<!--\[if BLOCK\]><!\[endif\]-->)?<div class="dropdown page-prefs" wire:ignore>~s', $menu);
        $this->assertMatchesRegularExpression('~data-pref-tip="envelope" title="Πώς ξεχωρίζουν[^"]*".*?Εμφάνιση των e-mail.*?data-value="none".*?Καμία.*?data-value="airmail".*?data-value="paper".*?data-value="plain"~s', $menu);
        $this->assertStringNotContainsString('data-preference="home"', $menu, 'Αρχική σελίδα: only on the list');
        $userMenu = substr($menu, strpos($menu, 'user-menu"'));
        $this->assertStringNotContainsString('Εμφάνιση των e-mail', substr($userMenu, 0, strpos($userMenu, '</nav>')));
        $this->assertMatchesRegularExpression('~data-preference="envelope" data-value="plain"[^>]*aria-pressed="true"~', $menu);
        $this->assertStringNotContainsString('Εμφάνιση των e-mail', $this->actingAs($this->reader())->get('/about')->getContent());
        foreach (['/about', '/home/list', '/home'] as $page) {
            $this->assertStringNotContainsString('Εμφάνιση των e-mail', $this->actingAs($a->fresh())->get($page)->getContent(), "not on $page");
        }
    }

    /** R5o: an outgoing document from the inbox: its Εξερχόμενο fields are saved; a missing one opens the section */
    public function test_outgoing_fields_are_registered_and_an_error_opens_their_section(): void
    {
        $this->setting('protocolValidate', 1);   // the protocol's checks: an outgoing document needs its date
        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class)->set('forms.2.files', [])
            ->set('forms.2.out_to', 'Διεύθυνση Δοκιμών')->set('forms.2.fakelos', 'Φ.1')->call('register', 2, false)
            ->assertHasErrors('forms.2.out_date');
        $this->assertMatchesRegularExpression('~id="out-2" x-show="open"\s*>~', $page->html());   // open, with its error
        $this->assertSame(0, \App\Models\Protocol::count());

        $page->set('forms.2.out_date', '20/11/2026')->set('forms.2.out_perilipsi', 'Διαβιβαστικό')->set('forms.2.fakelos', 'Φ.1')->call('register', 2, false)
            ->assertHasNoErrors();
        $p = \App\Models\Protocol::sole();
        // R5o (owner): in the list on the left the number, with ✓, under the e-mail's time
        $this->assertMatchesRegularExpression('~inbox-sidebar-when">\s*<small[^>]*>[^<]+</small>(?:(?!</div>).)*?<span class="badge text-bg-success inbox-sidebar-done"><i class="bi bi-check-lg" aria-hidden="true"></i> '
            .preg_quote($p->protocolnum.'/'.$p->etos, '~').'</span>~s', $page->html());
        $this->assertSame('Διεύθυνση Δοκιμών', $p->out_to);
        $this->assertSame('2026-11-20', $p->dateOf('out_date')->format('Y-m-d'));
        $this->assertSame('Διαβιβαστικό', $p->out_perilipsi);
    }

    /**
     * Review of R5o: an outgoing document with «Διεκπεραίωση» needs «Διεκπεραιώθηκε την» (protocol checks); the inbox
     * has the field in Εξερχόμενο, so it can be registered (the error was shown with nowhere to fix it).
     */
    public function test_outgoing_with_a_handler_asks_for_the_completion_date_in_its_section(): void
    {
        $this->setting('protocolValidate', 1);
        $handler = $this->writer();
        $page = Livewire::actingAs($this->admin())->test(EmailInbox::class)->set('forms.2.files', [])
            ->set('forms.2.out_to', 'Διεύθυνση Δοκιμών')->set('forms.2.out_date', '20/11/2026')
            ->set('forms.2.handle', [$handler->id])
            ->set('forms.2.fakelos', 'Φ.1')->call('register', 2, false)->assertHasErrors('forms.2.diekp_date');
        $html = $page->html();
        $this->assertStringContainsString('id="f-2-diekp_date"', $html);
        $this->assertMatchesRegularExpression('~id="out-2" x-show="open"\s*>~', $html);   // open, with its error
        // review of R5r: the date field itself is marked, with its message (the error is the e-mail's, forms.2.diekp_date),
        // so «Μετάβαση στο πεδίο» finds it
        $this->assertMatchesRegularExpression('~class="form-control text-center\s+is-invalid\s*" id="f-2-diekp_date"~', $html);
        $this->assertMatchesRegularExpression('~id="f-2-diekp_date".*?<div class="invalid-feedback">(?!Μη έγκυρη)[^<]+</div>~s', $html);
        $this->assertDoesNotMatchRegularExpression('~is-invalid\s*" id="f-2-(in_date|out_date)"~', $html, 'only the date that is wrong');
        $this->assertSame(2, substr_count($html, $page->errors()->first('forms.2.diekp_date')), 'at the field and above the buttons (R5r), no more');
        $this->assertSame(0, \App\Models\Protocol::count());

        $page->set('forms.2.diekp_date', '21/11/2026')->set('forms.2.fakelos', 'Φ.1')->call('register', 2, false)->assertHasNoErrors();
        $this->assertSame('2026-11-21', \App\Models\Protocol::sole()->dateOf('diekp_date')->format('Y-m-d'));
    }

    /** R5d: the same document registered before: a notice with links, and a second explicit click registers it. */
    public function test_similar_protocol_is_shown_and_needs_a_second_click(): void
    {
        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class);
        $old = \App\Models\Protocol::factory()->number(7)->create(['thema' => $page->get('forms.2.thema')]);
        $page->call('refresh')->assertSee('Υπάρχει ήδη πρωτόκολλο με το ίδιο θέμα')->assertSeeHtml('/home/'.$old->id);

        $page->set('forms.2.fakelos', 'Φ.1')->call('register', 2, false)->assertHasErrors('forms.2.similar')->assertSeeHtml('data-action="register-anyway"');
        // R5k: the yellow button too is disabled during a save; R5y: without a spinner of its own (the notice has it)
        $this->assertMatchesRegularExpression('~data-action="register-anyway"\s+wire:click="register\(2, false, true\)" wire:loading.attr="disabled" wire:target="register,markRead">\s*Ναι, καταχώριση</button>~', $page->html());
        $this->assertStringContainsString('wire:target="register(2, false), register(2, true), register(2, false, true), register(2, true, true)"', $page->html(), 'the notice of this e-mail');
        $this->assertSame(1, \App\Models\Protocol::count(), 'not registered yet');

        $page->set('forms.2.fakelos', 'Φ.1')->call('register', 2, false, true)->assertHasNoErrors();
        $this->assertSame(2, \App\Models\Protocol::count());
    }

    /** R5d: keywords as tags with suggestions from the subject; they are registered with the protocol. */
    public function test_keywords_as_tags_with_suggestions_from_the_subject(): void
    {
        \App\Models\Protocol::factory()->create(['keywords' => 'ημερίδα, Επιμόρφωση']);
        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class);   // 01: «Πρόσκληση σε επιμορφωτική ημερίδα εκπαιδευτικών»

        $page->assertSeeHtml('data-suggest="ημερίδα"')->assertSeeHtml('data-suggest="επιμορφωτική"');
        $page->call('addTag', 'keywords', 'ημερίδα', 1)->call('addTag', 'keywords', 'σεμινάριο, ΕΚΔΡΟΜΗ', 1)
            ->call('removeTag', 'keywords', 2, 1);
        $this->assertSame('ημερίδα, σεμινάριο', $page->get('forms.1.keywords'));
        $page->assertDontSeeHtml('data-suggest="ημερίδα"');   // chosen: no longer offered

        $page->set('forms.1.files.0', false)->set('forms.1.fakelos', 'Φ.1')->call('register', 1, false)->assertHasNoErrors();
        $this->assertSame('ημερίδα, σεμινάριο', \App\Models\Protocol::latest('id')->first()->keywords);
        $page->call('addTag', 'thema', 'x', 2)->assertStatus(400);   // only keywords
    }

    /** R5d: an e-mail without a subject offers its attachment's name, and takes it if left empty. */
    public function test_email_without_subject_takes_its_attachments_name(): void
    {
        $this->mailbox->messages = [5 => str_replace("Subject: Αίτηση\r\n", '', $this->attachmentEml('Βεβαίωση_σπουδών 2026.pdf'))];
        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class);

        $page->assertSeeHtml('placeholder="Βεβαίωση σπουδών 2026"')->assertSee('Το email δεν έχει θέμα');
        $page->set('forms.5.files.0', false)->set('forms.5.fakelos', 'Φ.1')->call('register', 5, false)->assertHasNoErrors();
        $this->assertSame('Βεβαίωση σπουδών 2026', \App\Models\Protocol::sole()->thema);
    }

    /** Review of R5d: the duplicate check uses the subject the protocol will get from the attachment. */
    public function test_duplicate_check_uses_the_subject_taken_from_the_attachment(): void
    {
        \App\Models\Protocol::factory()->number(3)->create(['thema' => 'Βεβαίωση σπουδών 2026']);
        $this->mailbox->messages = [5 => str_replace("Subject: Αίτηση\r\n", '', $this->attachmentEml('Βεβαίωση_σπουδών 2026.pdf'))];
        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class);

        $page->assertSee('Υπάρχει ήδη πρωτόκολλο με το ίδιο θέμα');
        $page->set('forms.5.files.0', false)->set('forms.5.fakelos', 'Φ.1')->call('register', 5, false)->assertHasErrors('forms.5.similar');
        $this->assertSame(1, \App\Models\Protocol::count());
    }

    /** R5e (owner, 2026-11-19): keyword suggestions from the attachments' names too, with accents from earlier subjects. */
    public function test_keyword_suggestions_from_the_file_names(): void
    {
        \App\Models\Protocol::factory()->number(1)->create(['thema' => 'Ιατρική γνωμάτευση για αναρρωτική άδεια']);
        $this->mailbox->messages = [6 => $this->attachmentEml('ΙΑΤΡΙΚΗ ΓΝΩΜΑΤΕΥΣΗ.pdf')];

        $suggested = Livewire::actingAs($this->writer())->test(EmailInbox::class)->viewData('extra')[6]['suggested'];

        $this->assertContains(['ιατρική', false], $suggested);
        $this->assertContains(['γνωμάτευση', false], $suggested);
    }

    /** R5e (owner, 2026-11-19): Ημ/νία εισερχ. is the app's date field ("9" → the 9th of this month, ◀ ▶, calendar). */
    public function test_the_incoming_date_is_the_apps_date_field(): void
    {
        $this->mailbox->messages = [6 => $this->attachmentEml('έγγραφο.pdf')];
        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class);
        $html = $page->html();
        $field = substr($html, strpos($html, 'for="f-6-in_date"'), 2500);
        $this->assertStringContainsString('data-date-input', $field);
        $this->assertStringContainsString('data-date-action="today"', $field);
        $this->assertStringContainsString('Ημ/νία εισερχ.', $field);

        $page->set('forms.6.fakelos', 'Φ.1')->set('forms.6.in_date', '9')->set('forms.6.fakelos', 'Φ.1')->call('register', 6, false)->assertHasNoErrors();
        $this->assertSame(now()->setDay(9)->toDateString(), \App\Models\Protocol::where('thema', 'Αίτηση')->firstOrFail()->dateOf('in_date')->toDateString());
    }

    private function attachmentEml(string $name): string
    {
        return implode("\r\n", ['From: grafeio@example.org', 'To: protocol@example.org', 'Subject: Αίτηση',
            'Date: Thu, 05 Mar 2026 10:15:00 +0200', 'MIME-Version: 1.0', 'Content-Type: multipart/mixed; boundary="b"', '',
            '--b', 'Content-Type: text/plain; charset=utf-8', '', 'Καλημέρα', '--b', 'Content-Type: application/pdf',
            "Content-Disposition: attachment; filename*=UTF-8''".rawurlencode($name), 'Content-Transfer-Encoding: base64', '',
            base64_encode("%PDF-1.4\nfake\n%%EOF\n"), '--b--', '']);
    }

    /**
     * R5z (owner, 2026-12-01): before registering, the preview window shows «Με σφραγίδα» greyed out, with a tooltip,
     * for an attachment of a type that takes the stamp (PDF here), not for one that does not (xls)
     */
    public function test_stamp_is_shown_greyed_out_before_registering(): void
    {
        $tnef = (new \Tests\Support\TnefBuilder(1253))->messageClass('IPM.Note')->body('Σας στέλνω την αίτηση.')
            ->attachment('AITHSH~1.PDF', "%PDF-1.4\nfake\n%%EOF\n", 'Αίτηση άδειας.pdf', 'application/pdf')
            ->attachment('PINAKAS.XLS', 'xls bytes', 'Πίνακας μαθητών.xls')->bytes();
        $this->mailbox->messages = [6 => $this->winmailEml($tnef)];
        $html = Livewire::actingAs($this->writer())->test(EmailInbox::class)->html();

        $this->assertMatchesRegularExpression('~data-preview-name="Αίτηση άδειας.pdf"[^>]*data-preview-stamp-later="1"~u', $html);
        $this->assertDoesNotMatchRegularExpression('~data-preview-name="Πίνακας μαθητών.xls"[^>]*data-preview-stamp-later~u', $html);
        $this->assertStringNotContainsString('data-preview-stampable', $html);

        // the window's greyed-out switch: in the page, shown by preview.js for such a file
        $page = $this->actingAs($this->writer())->get('/inbox')->getContent();
        $this->assertMatchesRegularExpression('~id="preview-stamp-later-input" disabled title="Η σφραγίδα θα είναι διαθέσιμη αφού αποδοθεί αριθμός πρωτοκόλλου."~u', $page);
    }

    /**
     * R5zg (Codex review on #372): two attachments with the same name, registered: each saved file's row carries the key of
     * the attachment it came from (the stored name keeps it), so the open preview turns to the right one, never by name
     */
    public function test_saved_files_carry_the_key_of_their_attachment(): void
    {
        $this->setting('protocolValidate', 1);
        $tnef = (new \Tests\Support\TnefBuilder(1253))->messageClass('IPM.Note')->body('Δύο εκθέσεις.')
            ->attachment('EKTHESI1.PDF', "%PDF-1.4\nfirst\n%%EOF\n", 'Έκθεση.pdf', 'application/pdf')
            ->attachment('EKTHESI2.PDF', "%PDF-1.4\nsecond\n%%EOF\n", 'Έκθεση.pdf', 'application/pdf')->bytes();
        $this->mailbox->messages = [6 => $this->winmailEml($tnef)];
        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class);
        preg_match_all('~/viewEmailAttachment/6/([^"/]+)"~', $page->html(), $m);
        $keys = array_values(array_unique($m[1]));
        $this->assertCount(2, $keys, 'two attachments, one name');

        $html = $page->set('forms.6.fakelos', 'Φ.1')->set('forms.6.thema', 'Δύο εκθέσεις')->call('register', 6, false)->assertHasNoErrors()->html();
        $p = \App\Models\Protocol::sole();
        foreach (\App\Models\Attachment::where('protocol_id', $p->id)->where('name', 'Έκθεση.pdf')->get() as $a) {
            $key = explode('_', basename($a->savedPath))[1];
            $this->assertContains($key, $keys);
            $this->assertMatchesRegularExpression('~data-mail-key="'.preg_quote($key, '~').'"(?:(?!inbox-saved-file").)*?'.preg_quote(url('/download/'.$a->id), '~').'~s', $html, "the row of attachment $key is its own file");
        }
        foreach ($keys as $key) {
            $this->assertStringContainsString('data-mail-key="'.$key.'"', $html, "attachment $key has its saved row");
        }
    }

    /**
     * R5zf (owner, 2026-12-11): «Σήμανση ως αναγνωσμένο» only moves an e-mail out of the way; it never gets a number, so
     * its files promise no stamp «once a protocol number is given»
     */
    public function test_a_read_email_promises_no_stamp(): void
    {
        $tnef = (new \Tests\Support\TnefBuilder(1253))->messageClass('IPM.Note')->body('Σας στέλνω την αίτηση.')
            ->attachment('AITHSH~1.PDF', "%PDF-1.4\nfake\n%%EOF\n", 'Αίτηση άδειας.pdf', 'application/pdf')->bytes();
        $this->mailbox->messages = [6 => $this->winmailEml($tnef)];
        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class);
        $this->assertStringContainsString('data-preview-stamp-later="1"', $page->html(), 'before: the promise');
        $html = $page->call('markRead', 6)->assertSee('Μεταφέρθηκε στα αναγνωσμένα')->html();
        $this->assertStringContainsString('data-preview-name="Αίτηση άδειας.pdf"', $html, 'its files still open');
        $this->assertStringNotContainsString('data-preview-stamp-later', $html);
        $this->assertStringNotContainsString('data-preview-stampable', $html);
    }

    /** R5b: a winmail.dat is opened: its files are shown (type, size), registered instead of it, its text used. */
    public function test_winmail_files_are_shown_and_registered_instead_of_it(): void
    {
        $tnef = (new \Tests\Support\TnefBuilder(1253))->messageClass('IPM.Note')->body('Σας στέλνω την αίτηση.')
            ->attachment('AITHSH~1.PDF', "%PDF-1.4\nfake\n%%EOF\n", 'Αίτηση άδειας.pdf', 'application/pdf')
            ->attachment('PINAKAS.XLS', 'xls bytes', 'Πίνακας μαθητών.xls')->bytes();
        $this->mailbox->messages = [6 => $this->winmailEml($tnef)];
        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class);

        $page->assertSee('Αίτηση άδειας.pdf')->assertSee('Πίνακας μαθητών.xls')->assertDontSee('winmail.dat</a>', false)
            ->assertSee('Το email ήρθε ως')->assertSeeHtml('/viewEmailAttachment/6/0-1');
        $this->assertSame(['0-0' => true, '0-1' => true], $page->get('forms.6.files'));
        $this->assertSame('Σας στέλνω την αίτηση.', $page->get('forms.6.in_perilipsi'), 'the text inside, for Περίληψη');

        $file = $this->get('/viewEmailAttachment/6/0-1')->assertOk();
        $this->assertStringContainsString("filename*=utf-8''".rawurlencode('Πίνακας μαθητών.xls'), $file->headers->get('Content-Disposition'));
        $this->assertSame('xls bytes', $file->getContent());
        $page->set('forms.6.fakelos', 'Φ.1')->set('forms.6.files.0-1', false)->set('forms.6.fakelos', 'Φ.1')->call('register', 6, false)->assertHasNoErrors();
        $names = \App\Models\Attachment::orderBy('id')->pluck('name')->all();
        $this->assertSame('Αίτηση άδειας.pdf', $names[1]);
        $this->assertCount(2, $names, 'the e-mail + the ticked file (not winmail.dat)');
        $pdf = \App\Models\Attachment::where('name', 'Αίτηση άδειας.pdf')->sole();
        $this->assertStringEndsWith('_0-0_Αίτηση άδειας.pdf', $pdf->savedPath);
        $this->assertSame("%PDF-1.4\nfake\n%%EOF\n", Storage::get($pdf->savedPath));
    }

    /** R5b: a read receipt (winmail.dat only): no file to store, its details are the text. A broken one: a plain file. */
    public function test_read_receipt_and_broken_winmail(): void
    {
        $receipt = (new \Tests\Support\TnefBuilder())->messageClass('IPM.Microsoft Mail.Read Receipt')
            ->properties([[\Tests\Support\TnefBuilder::STRING8, 0x1001, 'Ανάγνωση μηνύματος:'], [\Tests\Support\TnefBuilder::STRING8, 0x0049, 'Ημερίδα']])->bytes();
        $this->mailbox->messages = [6 => $this->winmailEml($receipt), 7 => $this->winmailEml('not tnef at all')];
        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class);

        $page->assertSee('Αναφορά ανάγνωσης')->assertSee('Θέμα: Ημερίδα');
        $this->assertSame([], $page->get('forms.6.files'));
        $this->assertSame(['0' => true], $page->get('forms.7.files'), 'unreadable: winmail.dat itself, as before');
        $page->set('forms.6.fakelos', 'Φ.1')->call('register', 6, false)->assertHasNoErrors();
        $this->assertStringStartsWith('Αναφορά: Ανάγνωση μηνύματος:', \App\Models\Protocol::sole()->in_perilipsi);
    }

    /** Review of R5b: the e-mail kept as a page (saveEmailAs empty) has a winmail.dat's text, which is otherwise lost. */
    public function test_email_kept_as_a_page_has_the_winmail_text(): void
    {
        $this->setting('saveEmailAs', '');
        $tnef = (new \Tests\Support\TnefBuilder(1253))->messageClass('IPM.Note')->body('Το πλήρες κείμενο του μηνύματος από το Outlook.')->bytes();
        $this->mailbox->messages = [6 => $this->winmailEml($tnef)];

        Livewire::actingAs($this->writer())->test(EmailInbox::class)->set('forms.6.fakelos', 'Φ.1')->call('register', 6, false)->assertHasNoErrors();

        $page = \App\Models\Attachment::where('mimeType', 'text/html')->sole();
        $this->assertStringContainsString('Το πλήρες κείμενο του μηνύματος από το Outlook.', Storage::get($page->savedPath));
    }

    /** Second review of R5b: the page kept the inbox's text, cut at 100 000 characters; it keeps the whole text. */
    public function test_email_kept_as_a_page_has_its_whole_text(): void
    {
        $this->setting('saveEmailAs', '');
        $text = str_repeat("Γραμμή κειμένου της αναφοράς.\n", 4000).'ΤΕΛΟΣ ΚΕΙΜΕΝΟΥ';   // over MailContent::TEXT_MAX
        $this->assertGreaterThan(\App\Support\Mail\MailContent::TEXT_MAX, mb_strlen($text));
        $this->mailbox->messages = [6 => implode("\r\n", ['From: grafeio@example.org', 'To: protocol@example.org',
            'Subject: =?UTF-8?B?'.base64_encode('Μεγάλη αναφορά').'?=', 'Date: Thu, 05 Mar 2026 10:15:00 +0200', 'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=utf-8', 'Content-Transfer-Encoding: base64', '', chunk_split(base64_encode($text)), ''])];

        Livewire::actingAs($this->writer())->test(EmailInbox::class)->set('forms.6.fakelos', 'Φ.1')->call('register', 6, false)->assertHasNoErrors();

        $page = \App\Models\Attachment::where('mimeType', 'text/html')->sole();
        $this->assertStringContainsString('ΤΕΛΟΣ ΚΕΙΜΕΝΟΥ', Storage::get($page->savedPath));
    }

    private function winmailEml(string $tnef): string
    {
        return implode("\r\n", ['From: =?UTF-8?B?'.base64_encode('Γραφείο Δοκιμής').'?= <grafeio@example.test>', 'To: protocol@example.org',
            'Subject: =?UTF-8?B?'.base64_encode('Αίτηση (Outlook)').'?=', 'Date: Thu, 05 Mar 2026 10:15:00 +0200', 'MIME-Version: 1.0',
            'Content-Type: application/ms-tnef; name="winmail.dat"', 'Content-Disposition: attachment; filename="winmail.dat"',
            'Content-Transfer-Encoding: base64', '', chunk_split(base64_encode($tnef)), '']);
    }

    /** @return list<string> */
    private function cachedFiles(): array
    {
        return Storage::disk('local')->allFiles('mail-cache');
    }

    private function htmlEml(): string
    {
        return implode("\r\n", ['From: grafeio@example.org', 'To: protocol@example.org', 'Subject: HTML',
            'Date: Thu, 05 Mar 2026 10:15:00 +0200', 'MIME-Version: 1.0', 'Content-Type: text/html; charset=utf-8', '',
            '<p>Καλημέρα, <b>σύσκεψη</b></p><script>alert(1)</script>', '']);
    }

    /**
     * R5f (owner, 2026-11-20): the red badge next to Εισερχόμενα counts every e-mail in the inbox. One count for all
     * users, asked from the mail server at most once a minute; an e-mail leaving the inbox (any user) refreshes it.
     */
    public function test_the_top_bar_badge_counts_the_inbox_for_everybody(): void
    {
        \Illuminate\Support\Facades\Cache::forget(\App\Services\Mail\InboxCount::KEY);
        [$a, $b] = [$this->writer(), $this->writer()];

        $this->actingAs($a)->getJson('/inbox/count')->assertOk()->assertJsonPath('count', 8);
        $this->mailbox->messages[50] = $this->mailbox->messages[1];
        $this->actingAs($b)->getJson('/inbox/count')->assertJsonPath('count', 8);   // the same minute: the shared count, no new question

        // the badge, drawn on any page from the shared count
        $this->assertMatchesRegularExpression('~data-inbox-count="'.preg_quote(url('/inbox/count'), '~').'"\s+title="8 e-mail στα Εισερχόμενα"\s*>8</span>~',
            $this->actingAs($b)->get('/about')->assertOk()->getContent());

        // user A opens the inbox (counted again: 9) and marks one as read; B's next check says 8
        $page = Livewire::actingAs($a)->test(EmailInbox::class)->assertDispatched('inbox-count', count: 9);
        $page->call('markRead', 2)->assertDispatched('inbox-count', count: 8);
        $this->actingAs($b)->getJson('/inbox/count')->assertJsonPath('count', 8);

        // empty: no badge
        $this->mailbox->messages = [];
        \Illuminate\Support\Facades\Cache::forget(\App\Services\Mail\InboxCount::KEY);
        $this->actingAs($b)->getJson('/inbox/count')->assertJsonPath('count', 0);
        $this->assertMatchesRegularExpression('~data-inbox-count="[^"]+"\s+hidden\s*>\s*</span>~', $this->actingAs($b)->get('/about')->getContent());

        // only for who uses the inbox
        $this->actingAs($this->reader())->get('/inbox/count')->assertRedirect();
        $this->actingAs($this->reader())->get('/about')->assertDontSee('data-inbox-count', false);
    }

    /** R5g (owner, 2026-11-20): every e-mail can be reached: the list pager above and below, and in the list on the left. */
    public function test_every_page_of_the_inbox_can_be_reached(): void
    {
        $user = $this->writer();
        $html = $this->actingAs($user)->get('/inbox')->assertOk()->getContent();
        $this->assertStringContainsString('id="pager-top"', $html);
        $this->assertStringContainsString('id="pager-bottom"', $html);
        $this->assertMatchesRegularExpression('~inbox-sidebar-pager.*?Σελίδα 1 από 3.*?1–3 από 8~s', $html);
        $this->assertSame(2, substr_count($html, 'data-pager="select"'), 'a page choice in both pagers');
        $this->assertMatchesRegularExpression('~data-pager="select".*?<option value="3"\s*>3</option>~s', $html, 'every page offered');

        $page = Livewire::actingAs($user)->test(EmailInbox::class);
        $page->call('nextPage')->assertSet('page', 2)->assertSet('uids', [4, 5, 6]);
        $page->call('gotoPage', 3, 'page')->assertSet('uids', [7, 8])->assertSee('Σελίδα 3 από 3');
        $page->call('previousPage')->assertSet('page', 2);
        $page->call('gotoPage', 99)->assertSet('page', 3)->assertSet('uids', [7, 8]);
        $page->call('gotoPage', 1)->assertSet('uids', [1, 2, 3]);

        // one page only: no pagers
        $this->setting('emailNumFetch', 20);
        $html = $this->actingAs($user)->get('/inbox')->assertOk()->getContent();
        $this->assertStringNotContainsString('id="pager-top"', $html);
        $this->assertStringNotContainsString('inbox-sidebar-pager', $html);
    }

    /** R5i (owner, 2026-11-20): a long Προς list (dozens of schools) shows three and "και άλλοι N"; short ones in full. */
    public function test_a_long_list_of_recipients_is_folded(): void
    {
        $this->mailbox->messages = [
            12 => file_get_contents(base_path('tests/fixtures/emails/synthetic/12-many-recipients.eml')),
            7 => file_get_contents(base_path('tests/fixtures/emails/synthetic/07-long-subject-plain-only.eml')),
        ];
        $html = preg_replace('~<!--\[if (END)?BLOCK\]><!\[endif\]-->~', '', $this->actingAs($this->writer())->get('/inbox')->assertOk()->getContent());

        $this->assertMatchesRegularExpression('~data-addresses="to"\s+x-data="\{ all: false \}"\s*>\s*<span>school01@example.test, school02@example.test, school03@example.test</span><span x-show="all" x-cloak>, school04@example.test~', $html);
        $this->assertStringContainsString('και άλλοι 38 ▾', $html);
        $this->assertMatchesRegularExpression('~data-addresses="cc"\s*>\s*Τμήμα Δοκιμής &lt;dept@example.test&gt;, Γραφείο Δοκιμής &lt;office@example.test&gt;\s*</dd>~', $html, 'two: in full');
        $this->assertMatchesRegularExpression('~data-addresses="to"\s*>\s*Γραμματεία Σχολείου &lt;protocol@school.test&gt;\s*</dd>~', $html, 'one: in full');
    }

    /** R5j (owner, 2026-11-20): files above the buttons; the e-mail shows Από, Προς, Θέμα as an e-mail program does. */
    public function test_files_above_the_buttons_and_the_subject_in_the_mail(): void
    {
        $this->mailbox->messages = [1 => file_get_contents(base_path('tests/fixtures/emails/synthetic/04-multiple-attachments.eml'))];
        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class);
        $html = preg_replace('~<!--\[if (END)?BLOCK\]><!\[endif\]-->~', '', $page->html());
        $article = substr($html, strpos($html, 'id="msg-1"'));

        $files = strpos($article, 'class="inbox-attachments');
        $this->assertNotFalse($files);
        $this->assertLessThan(strpos($article, 'data-action="register"'), $files, 'the files above Καταχώριση');
        $this->assertSame(1, substr_count($article, 'class="inbox-attachments'), 'once');
        $this->assertMatchesRegularExpression('~<dt class="col-sm-2">Προς</dt>.*?<dt class="col-sm-2">Θέμα</dt><dd[^>]*inbox-mail-subject">[^<]+</dd>~s', $article);

        // read: no buttons, the files stay in the e-mail
        $page->call('markRead', 1);
        $article = substr($html = $page->html(), strpos($html, 'id="msg-1"'));
        $this->assertGreaterThan(strpos($article, 'inbox-mail small'), strpos($article, 'class="inbox-attachments'));
    }

    /** R5l (owner, 2026-11-20): a registered / read e-mail folds; «Εμφάνιση email» opens it, «Επόμενο email» goes on. */
    public function test_a_done_email_folds_with_a_way_to_open_it_or_go_on(): void
    {
        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class);   // UIDs 1, 2, 3 on the page
        $page->call('markRead', 1);
        $html = $page->html();
        $first = substr($html, strpos($html, 'id="msg-1"'));
        $first = substr($first, 0, strpos($first, '</article>'));

        $this->assertMatchesRegularExpression('~class="card shadow-sm inbox-message\s+is-done\s*"\s+id="msg-1"~', $html);
        $this->assertStringContainsString('data-action="show-mail"', $first);
        $this->assertStringContainsString('x-on:click="go(2)" data-action="next-mail"', $first, 'the next one still waiting');
        $this->assertStringContainsString('id="mail-1"', $first, 'the e-mail is still there, folded by CSS');

        $page->call('markRead', 3);
        $last = substr($html = $page->html(), strpos($html, 'id="msg-3"'));
        $this->assertStringNotContainsString('data-action="next-mail"', substr($last, 0, strpos($last, '</article>')), 'none left after it');
    }

    /** Review of R5f: while one request counts (holds the lock), the others do not ask the mail server too. */
    public function test_the_badge_count_is_asked_once_at_a_time(): void
    {
        \Illuminate\Support\Facades\Cache::forget(\App\Services\Mail\InboxCount::KEY);
        \App\Services\Mail\InboxCount::$lockWait = 1;
        $lock = \Illuminate\Support\Facades\Cache::lock(\App\Services\Mail\InboxCount::KEY.':lock', 10);
        $this->assertTrue($lock->get(), 'another request is counting');
        try {
            $this->actingAs($this->writer())->getJson('/inbox/count')->assertOk()->assertJsonPath('count', null);
            $this->assertSame(0, $this->mailbox->searches, 'it waited, then did not ask the server itself');

            \App\Services\Mail\InboxCount::put(8);   // the other request finished
            $this->actingAs($this->writer())->getJson('/inbox/count')->assertJsonPath('count', 8);
            $this->assertSame(0, $this->mailbox->searches);
        } finally {
            $lock->release();
            \App\Services\Mail\InboxCount::$lockWait = 10;
        }
        \Illuminate\Support\Facades\Cache::forget(\App\Services\Mail\InboxCount::KEY);
        $this->actingAs($this->writer())->getJson('/inbox/count')->assertJsonPath('count', 8);
        $this->assertSame(1, $this->mailbox->searches, 'free: one request asks');
    }

    /** Review of R5f: after an action the badge is the inbox's real count (others' work, a move that failed). */
    public function test_the_badge_after_an_action_is_counted_not_worked_out(): void
    {
        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class);   // 8 when the page was loaded
        unset($this->mailbox->messages[4], $this->mailbox->messages[5], $this->mailbox->messages[6], $this->mailbox->messages[7], $this->mailbox->messages[8]);   // another user
        $page->call('markRead', 1)->assertDispatched('inbox-count', count: 2);
    }

    /** R5zi (owner, 2026-12-12): the open page can tell that e-mails arrived after its list was read */
    public function test_the_page_and_the_minutes_check_tell_the_newest_email(): void
    {
        $again = fn () => \Illuminate\Support\Facades\Cache::forget(\App\Services\Mail\InboxCount::KEY);
        $user = $this->writer();
        $page = Livewire::actingAs($user)->test(EmailInbox::class)->assertSet('uids', [1, 2, 3])
            ->assertSet('newest', 8);   // of the whole inbox, not of the page shown
        $box = $page->get('box');
        $this->assertMatchesRegularExpression('~^[0-9a-f]{12}$~', $box);
        $again();
        $this->actingAs($user)->getJson('/inbox/count')->assertExactJson(['count' => 8, 'newest' => 8, 'box' => $box]);

        // one registered or read, one arrived: the same count, but a newer e-mail
        $this->mailbox->messages[50] = $this->mailbox->messages[1];
        $page->call('markRead', 2)->assertDispatched('inbox-count', count: 8)
            ->assertDispatched('inbox-newest', newest: 50, box: $box)
            ->assertSet('newest', 8);   // the list itself was not read again
        $this->actingAs($user)->getJson('/inbox/count')->assertExactJson(['count' => 8, 'newest' => 50, 'box' => $box]);
        $page->call('refresh')->assertSet('newest', 50)->assertDispatched('inbox-newest', newest: 50, box: $box);

        // an empty inbox
        $this->mailbox->messages = [];
        $again();
        $this->actingAs($user)->getJson('/inbox/count')->assertExactJson(['count' => 0, 'newest' => 0, 'box' => $box]);
    }
}

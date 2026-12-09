<?php

namespace Tests\Feature;

use App\Livewire\EmailInbox;
use App\Models\Attachment;
use App\Models\Protocol;
use Livewire\Livewire;
use Tests\Support\FakeMailbox;

/**
 * R5zb (owner, 2026-12-08): each user chooses under ⚙ whether the inbox shows the e-mail below its form (default, as
 * before) or beside it, in a pane on the right that follows the form being worked on. The page decides by its real width
 * whether the pane fits (app.scss, checked in the browser tests); here: what the server draws for each choice.
 * Messages: the committed synthetic e-mails (tests/fixtures/emails/synthetic, invented data), as InboxTest.
 */
class InboxBesideTest extends FeatureTestCase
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
        foreach (array_slice(glob(base_path('tests/fixtures/emails/synthetic/*.eml')), 0, 8) as $i => $file) {
            $this->mailbox->messages[$i + 1] = file_get_contents($file);   // UIDs 1..8; 1 and 3 have a file and HTML
        }
    }

    private function beside($user, bool $on = true): void
    {
        $this->actingAs($user)->postJson('/preferences', ['key' => 'inboxMail', 'value' => $on ? 'beside' : 'below'])->assertOk();
    }

    public function test_the_email_stays_below_its_form_until_the_user_chooses_beside(): void
    {
        $user = $this->writer();
        $html = $this->actingAs($user)->get('/inbox')->assertOk()->getContent();
        $this->assertStringNotContainsString('inbox-beside', $html, 'default: as before');
        $this->assertStringNotContainsString('id="inbox-reading"', $html);
        $this->assertStringNotContainsString('data-action="to-pane"', $html);
        $this->assertSame(3, substr_count($html, 'class="card-body border-top inbox-mail small"'), 'the e-mail below each form');
        // the choice under ⚙, after the order; the old layout pressed; the note for a page too narrow
        $menu = substr($html, strpos($html, 'id="page-prefs"'));
        $this->assertMatchesRegularExpression('~data-preference="inboxMail" data-value="below"[^>]*aria-pressed="true"~', $menu);
        $this->assertMatchesRegularExpression('~data-preference="inboxMail" data-value="beside"[^>]*aria-pressed="false"~', $menu);
        // R5zd: the owner's words (heading, both choices, the tooltip)
        $this->assertStringContainsString('Περιεχόμενο των email', $menu);
        $this->assertStringContainsString('Κάτω από τη φόρμα</button>', preg_replace('~\s*<i [^>]*preference-check[^>]*></i>~', '</button>', $menu) ?? '');
        $this->assertStringContainsString('Δίπλα στη φόρμα, εφόσον υπάρχει χώρος', $menu);
        $this->assertStringNotContainsString('όπως πριν', $menu);
        $this->assertStringContainsString('Καθορίζει το μέρος της οθόνης όπου εμφανίζεται το περιεχόμενο ενός email', $menu);
        $this->assertStringContainsString('id="inbox-mail-nofit"', $menu);
        $this->assertLessThan(strpos($menu, 'data-preference="inboxMail"'), strpos($menu, 'data-preference="inboxOrder"'));
        $this->actingAs($user)->postJson('/preferences', ['key' => 'inboxMail', 'value' => 'right'])->assertStatus(422);
        $this->assertArrayNotHasKey('inboxMail', $user->fresh()->preferences ?? []);

        $this->beside($user);
        $this->assertSame('beside', $user->fresh()->preferences['inboxMail']);
        $html = $this->actingAs($user->fresh())->get('/inbox')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('~ class="inbox-page\s+inbox-beside\s*" x-data="inboxPage"~', $html);
        $this->assertMatchesRegularExpression('~data-preference="inboxMail" data-value="beside"[^>]*aria-pressed="true"~', $html);
        // the pane after the forms (Tab goes from form to form), one section per e-mail, the first one shown
        $this->assertGreaterThan(strrpos($html, 'class="card shadow-sm inbox-message'), strpos($html, 'id="inbox-reading"'));
        $this->assertSame(3, substr_count($html, 'class="card shadow-sm inbox-pane-mail'));
        $this->assertMatchesRegularExpression('~id="pane-1"[^>]*x-show="pane === 1"(?![^>]*display: none)~', $html);
        $this->assertMatchesRegularExpression('~id="pane-2"[^>]*style="display: none"~', $html);
        // still below each form too: the page shows one of the two by its width (a narrow window: as before)
        $this->assertSame(3, substr_count($html, 'class="card-body border-top inbox-mail small"'));
        // the e-mail in the pane: Από, its files to open (group of their own), without the ✓, which stay in the form only
        $pane = substr($html, strpos($html, 'id="inbox-reading"'));
        $this->assertStringContainsString('<dt class="col-sm-2">Από</dt>', $pane);
        $this->assertStringContainsString('data-preview-group="pane-1"', $pane);
        $this->assertStringNotContainsString('type="checkbox" class="form-check-input mt-0" id="f-', $pane);
        $this->assertMatchesRegularExpression('~data-tick="f-1-file-[^"]+"~', $pane);
        preg_match_all('~id="(f-\d+-file-[^"]+)"~', $html, $ticks);
        $this->assertNotEmpty($ticks[1]);
        $this->assertSame(array_unique($ticks[1]), $ticks[1], 'each ✓ once on the page');
    }

    public function test_the_skip_to_the_pane_follows_each_waiting_form(): void
    {
        $user = $this->writer();
        $this->beside($user);
        $html = Livewire::actingAs($user->fresh())->test(EmailInbox::class)->html();
        $this->assertSame(3, substr_count($html, 'data-action="to-pane"'), 'one per form');
        // after the form's last button, before the next e-mail
        foreach ([1, 2, 3] as $uid) {
            $form = substr($html, strpos($html, 'id="msg-'.$uid.'"'));
            $form = substr($form, 0, strpos($form, '</form>'));
            $this->assertGreaterThan(strpos($form, 'data-action="mark-read"'), strpos($form, 'x-on:click="toPane('.$uid.')"'), "e-mail $uid");
        }
    }

    /** The HTML frames load when they come into view: the hidden copy (below the form or in the pane) loads nothing */
    public function test_with_the_pane_the_html_frames_wait_until_they_are_seen(): void
    {
        $user = $this->writer();
        $src = ' src="'.url('/viewEmailHtml/1').'"';   // not data-src
        $this->assertSame(1, substr_count(Livewire::actingAs($user)->test(EmailInbox::class)->html(), $src), 'below: as before');
        $this->beside($user);
        $html = Livewire::actingAs($user->fresh())->test(EmailInbox::class)->html();
        $this->assertSame(0, substr_count($html, $src));
        $this->assertSame(2, substr_count($html, 'data-src="'.url('/viewEmailHtml/1').'"'), 'below the form and in the pane');
        $this->assertStringContainsString('x-intersect.once="$el.src || ($el.src = $el.dataset.src)"', $html);
    }

    public function test_an_attachment_left_unticked_says_so_in_the_pane(): void
    {
        $user = $this->writer();
        $this->beside($user);
        $page = Livewire::actingAs($user->fresh())->test(EmailInbox::class);
        $keys = array_keys(array_filter($page->get('forms.1.files')));
        $this->assertNotEmpty($keys);
        $row = fn (string $html) => preg_match('~<li class="inbox-attachment[^"]*"[^>]*data-tick="f-1-file-'.preg_quote($keys[0], '~').'"~', $html, $m) ? $m[0] : '';
        $this->assertStringNotContainsString('is-off', $row($page->html()));
        $page->set('forms.1.files.'.$keys[0], false);
        $this->assertStringContainsString('is-off', $row($page->html()));
        $this->assertStringContainsString('δεν θα αποθηκευτεί', $page->html());
    }

    /**
     * Registered: the pane turns green as the e-mail (R5y), with the number and the protocol's files with «Με σφραγίδα»
     * (R5t), the e-mail itself folded (R5l); the card says the files are on the right (its own list for a narrow page).
     * Moved to «Αναγνωσμένα»: grey. The files only for whoever may see the protocol, as in the card (review of R5t).
     */
    public function test_the_pane_of_a_registered_email_is_green_with_the_protocols_files_to_print(): void
    {
        $this->setting('protocolValidate', 1);
        $user = $this->writer();
        $this->beside($user);
        $other = $this->writer();   // another writer with the same e-mails on screen
        $this->beside($other);
        $seen = Livewire::actingAs($other->fresh())->test(EmailInbox::class);
        $page = Livewire::actingAs($user->fresh())->test(EmailInbox::class);
        $page->set('forms.1.fakelos', 'Φ.1')->set('forms.1.thema', 'Ημερίδα')->call('register', 1, false)->assertHasNoErrors();
        $page->call('markRead', 2);
        $p = Protocol::sole();
        $html = $page->html();

        $pane1 = $this->section($html, 'pane-1');
        $this->assertMatchesRegularExpression('~class="card shadow-sm inbox-pane-mail is-saved"~', $pane1);
        $this->assertStringContainsString("Πρωτόκολλο {$p->protocolnum}/{$p->etos}", $pane1);
        $this->assertStringContainsString("Καταχωρίστηκε με αριθμό <strong>{$p->protocolnum}/{$p->etos}</strong>", $pane1);
        $this->assertStringContainsString('id="pane-stamp-1-input" data-stamp-toggle', $pane1);
        $this->assertStringContainsString('data-preview-group="pane-saved-'.$p->id.'"', $pane1);
        $this->assertMatchesRegularExpression('~data-preview-group="pane-saved-'.$p->id.'".*?data-preview-stampable="1"~s', $pane1);
        $this->assertSame(Attachment::where('protocol_id', $p->id)->count(), substr_count($pane1, 'inbox-saved-file"'));
        $this->assertStringContainsString('data-action="pane-show-mail"', $pane1);
        $this->assertMatchesRegularExpression('~class="inbox-pane-content inbox-pane-folded" id="pane-mail-1" x-show="mailShown\[1\]"~', $pane1, 'R5l: folded');

        // the card: the same files for a narrow page, and the line saying they are on the right
        $card = $this->section($html, 'msg-1', 'article');
        $this->assertStringContainsString('<div class="inbox-beside-off">', $card);
        $this->assertStringContainsString('id="saved-stamp-1-input"', $card);
        $this->assertStringContainsString('inbox-saved-beside', $card);
        $this->assertStringContainsString('x-on:click="toggleMail(1)"', $card);
        $this->assertStringContainsString('aria-controls="mail-1 pane-mail-1"', $card, 'review: the e-mail it opens is in the pane too');
        $this->assertStringContainsString('aria-controls="pane-mail-1"', $pane1);
        $this->assertStringContainsString('id="pane-mail-1"', $pane1);

        $pane2 = $this->section($html, 'pane-2');
        $this->assertMatchesRegularExpression('~class="card shadow-sm inbox-pane-mail is-read"~', $pane2);
        $this->assertStringContainsString('Μεταφέρθηκε στα αναγνωσμένα', $pane2);

        // the other writer, who may not see the protocol (Περιορισμός λίστας): no file names in the pane either
        $this->setting('limitProtocolAccessList', 1);
        auth()->setUser($other->fresh());   // the signed-in user of the requests below (Livewire tests share one)
        $seen->set('forms.1.fakelos', 'Φ.1')->call('register', 1, false);
        $this->assertStringContainsString('είχε ήδη καταχωριστεί', $seen->html());
        $this->assertMatchesRegularExpression('~class="card shadow-sm inbox-pane-mail is-saved"~', $this->section($seen->html(), 'pane-1'));
        $this->assertStringNotContainsString('inbox-saved-files', $seen->html(), 'not the creator nor assigned: no file names, card nor pane');
        $this->setting('limitProtocolAccessList', 0);
        $this->assertStringContainsString('data-saved-files="pane"', $seen->call('envelopeChanged')->html(), 'without the limit: as the list shows it');
    }

    public function test_switching_back_draws_the_page_as_before(): void
    {
        $user = $this->writer();
        $this->beside($user);
        $page = Livewire::actingAs($user->fresh())->test(EmailInbox::class);
        $this->assertStringContainsString('id="inbox-reading"', $page->html());
        $this->beside($user, false);
        auth()->setUser($user->fresh());
        $html = $page->dispatch('inbox-mail-changed')->html();
        $this->assertStringNotContainsString('id="inbox-reading"', $html);
        $this->assertStringNotContainsString('inbox-beside', $html);
        $this->assertStringContainsString('src="'.url('/viewEmailHtml/1').'"', $html);
    }

    /**
     * Livewire marks every @if / @foreach block with a pair of comments and redraws by them: a block that opens in one
     * element and ends in another (an @if / @else each opening the same wrapper; `@endforeach.` with no end marker) made
     * a later redraw fail half-way in the browser («reading 'before'»): after another user's registration, «Αναγνωσμένο»
     * no longer followed the e-mail (R5l). Every element's own child comments must pair up, in every state and look.
     */
    public function test_livewire_block_markers_pair_up_in_every_state(): void
    {
        $this->setting('protocolValidate', 1);
        $user = $this->writer();
        foreach (['below', 'beside'] as $place) {
            foreach (['airmail', 'none'] as $look) {
                $this->actingAs($user)->postJson('/preferences', ['key' => 'inboxMail', 'value' => $place])->assertOk();
                $this->actingAs($user)->postJson('/preferences', ['key' => 'envelope', 'value' => $look])->assertOk();
                $page = Livewire::actingAs($user->fresh())->test(EmailInbox::class);
                $this->assertBlocksPair($page->html(), "$place, $look, waiting");
                if (! Protocol::query()->exists()) {
                    $page->set('forms.1.fakelos', 'Φ.1')->set('forms.1.thema', 'Ημερίδα')->call('register', 1, false)->assertHasNoErrors();
                    $page->call('markRead', 2);
                }
                $this->assertBlocksPair($page->html(), "$place, $look, done");
                // another visit: the registered e-mail drawn done from the start, the same subject offered as «similar»
                $this->assertBlocksPair(Livewire::actingAs($user->fresh())->test(EmailInbox::class)->set('forms.3.thema', 'Ημερίδα')->html(), "$place, $look, again");
            }
        }
    }

    private function assertBlocksPair(string $html, string $label): void
    {
        $doc = new \DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR);
        libxml_clear_errors();
        $walk = function (\DOMNode $el, string $path) use (&$walk, $label) {
            $open = 0;
            foreach ($el->childNodes as $n) {
                if ($n instanceof \DOMComment) {
                    $open += trim($n->data) === '[if BLOCK]><![endif]' ? 1 : (trim($n->data) === '[if ENDBLOCK]><![endif]' ? -1 : 0);
                }
                if ($n instanceof \DOMElement) {
                    $walk($n, $path.' > '.$n->nodeName.($n->getAttribute('id') ? '#'.$n->getAttribute('id') : ''));
                }
            }
            $this->assertSame(0, $open, "$label: unpaired Livewire block markers in $path");
        };
        $walk($doc->documentElement, 'html');
    }

    /** the element with that id (pane-1, msg-1), up to the next one of the same kind (pane-2, msg-2) */
    private function section(string $html, string $id, string $tag = 'section'): string
    {
        $from = strpos($html, 'id="'.$id.'"');
        $this->assertNotFalse($from, $id);
        $start = strrpos(substr($html, 0, $from), '<'.$tag);
        $next = preg_match('~id="'.preg_quote(preg_replace('~\d+$~', '', $id), '~').'\d+"~', $html, $m, PREG_OFFSET_CAPTURE, $from + 1) ? $m[0][1] : false;
        return substr($html, $start, $next === false ? null : strrpos(substr($html, 0, $next), '<'.$tag) - $start);
    }
}

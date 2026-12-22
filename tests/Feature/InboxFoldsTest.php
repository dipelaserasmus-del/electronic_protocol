<?php

namespace Tests\Feature;

use App\Livewire\EmailInbox;
use App\Models\Protocol;
use App\Support\UserPreferences;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\FakeMailbox;

/**
 * R5zt (owner, 2026-12-22): in every e-mail's form Σχετικοί αριθμοί as in the protocol form; Σχετικοί, Παραλήπτης and
 * Τόπος έκδοσης folded in «Επιπλέον πεδία Εισερχόμενων»; Διατήρηση in «Ανάθεση και απόδειξη παραλαβής». The two folds are
 * open or closed in every form alike, per user. Invented e-mails.
 */
class InboxFoldsTest extends FeatureTestCase
{
    private FakeMailbox $mailbox;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setting('defaultImapEmail', 'default');
        $this->setting('emailNumFetch', 3);
        $this->setting('emailFetchOrderDesc', 0);
        $this->setting('yearInUse', '2026');
        $this->mailbox = FakeMailbox::install($this->app);
        config(['imap.deferred_inbox' => false]);
        foreach ([1, 2, 3] as $n) {
            $this->mailbox->messages[$n] = "From: Δοκιμαστής <tester@example.test>\r\nTo: protocol@school.test\r\nDate: Wed, 04 Nov 2026 10:1$n:00 +0200\r\n"
                ."MIME-Version: 1.0\r\nSubject: Message $n\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nΚείμενο $n.\r\n";
        }
    }

    /** the fold $key of the e-mail $uid: its opening tag and its content */
    private function fold(string $html, int $uid, string $key): array
    {
        $start = strpos($html, '<form', strpos($html, 'id="msg-'.$uid.'"'));
        $form = substr($html, $start, strpos($html, '</form>', $start) - $start);
        $this->assertSame(1, preg_match('~<details([^>]*data-fold="'.$key.'"[^>]*)>(.*?)</details>~s', $form, $m), "$key of $uid");
        return [$m[1], $m[2], $form];
    }

    private function isOpen(string $tag): bool
    {
        return (bool) preg_match('~\sopen(\s|$)~', $tag);
    }

    public function test_the_fields_are_in_their_folds_in_the_agreed_order(): void
    {
        $html = Livewire::actingAs($this->admin())->test(EmailInbox::class)->html();
        [$tag, $extra, $form] = $this->fold($html, 2, 'inboxExtra');
        $this->assertFalse($this->isOpen($tag), 'closed by default');
        $at = array_map(fn ($id) => strpos($extra, 'id="f-2-'.$id.'"'), ['sxetiko', 'in_paraliptis', 'in_topos_ekdosis']);
        $this->assertNotContains(false, $at);
        $this->assertSame($at, collect($at)->sort()->values()->all(), 'Σχετικοί, Παραλήπτης, Τόπος έκδοσης');
        $this->assertGreaterThan(strpos($form, 'id="f-2-in_perilipsi"'), strpos($form, 'data-fold="inboxExtra"'), 'at the end of Εισερχόμενο');
        $this->assertLessThan(strpos($form, 'data-section="outgoing"'), strpos($form, 'data-fold="inboxExtra"'));
        foreach (['in_paraliptis', 'in_topos_ekdosis', 'keep'] as $once) {
            $this->assertSame(1, substr_count($form, 'id="f-2-'.$once.'"'), $once);
        }

        [$tag, $assign] = $this->fold($html, 2, 'inboxAssign');
        $this->assertFalse($this->isOpen($tag));
        $this->assertGreaterThan(strpos($assign, 'id="f-2-diekp_eos"'), strpos($assign, 'id="f-2-keep"'), 'Διατήρηση under Διεκπεραίωση έως');
        $this->assertLessThan(strpos($assign, 'id="f-2-reply_to_email"'), strpos($assign, 'id="f-2-keep"'));

        // who may not assign has no Διεκπεραίωση έως: Διατήρηση is there, beside the receipt's address
        [, $assign] = $this->fold(Livewire::actingAs($this->writer())->test(EmailInbox::class)->html(), 2, 'inboxAssign');
        $this->assertStringNotContainsString('id="f-2-diekp_eos"', $assign);
        $this->assertStringContainsString('id="f-2-keep"', $assign);
    }

    public function test_each_fold_is_open_or_closed_in_every_form_per_user(): void
    {
        $user = $this->writer();
        $other = $this->admin();
        $this->actingAs($user)->postJson('/preferences', ['key' => 'inboxExtra', 'value' => 'maybe'])->assertStatus(422);
        $this->actingAs($user)->postJson('/preferences', ['key' => 'inboxExtra', 'value' => 'open'])->assertOk();
        $this->assertSame('open', UserPreferences::get($user->fresh(), 'inboxExtra'));

        $html = Livewire::actingAs($user->fresh())->test(EmailInbox::class)->html();
        foreach ([1, 2, 3] as $uid) {
            $this->assertTrue($this->isOpen($this->fold($html, $uid, 'inboxExtra')[0]), "e-mail $uid");
            $this->assertFalse($this->isOpen($this->fold($html, $uid, 'inboxAssign')[0]), "e-mail $uid: the other fold is its own choice");
        }
        $html = Livewire::actingAs($other)->test(EmailInbox::class)->html();
        $this->assertFalse($this->isOpen($this->fold($html, 1, 'inboxExtra')[0]), 'another user: closed');
    }

    public function test_related_numbers_are_tags_checked_against_the_protocols(): void
    {
        $user = $this->writer();
        $known = Protocol::factory()->create(['etos' => 2026, 'protocolnum' => 812, 'thema' => 'Known one', 'user_id' => $user->id]);
        $page = Livewire::actingAs($user)->test(EmailInbox::class)
            ->call('addTag', 'sxetiko', '812, 999812', 2)
            ->assertSet('forms.2.sxetiko', '812/2026, 999812/2026')
            ->assertSet('forms.1.sxetiko', '');
        [, $extra] = $this->fold($page->html(), 2, 'inboxExtra');
        $this->assertMatchesRegularExpression('~tag-ok"[^>]*data-tag="812/2026" title="Known one"~s', $extra);
        $this->assertStringContainsString(url('/home/'.$known->id), $extra);
        $this->assertMatchesRegularExpression('~tag-missing"[^>]*data-tag="999812/2026" title="Δεν υπάρχει πρωτόκολλο 999812/2026"~s', $extra);
        $this->assertStringContainsString("removeTag('sxetiko', 1, 2)", $extra);

        $page->call('editTag', 'sxetiko', 1, '5/2025', 2)->assertSet('forms.2.sxetiko', '812/2026, 5/2025')
            ->call('removeTag', 'sxetiko', 1, 2)->assertSet('forms.2.sxetiko', '812/2026')
            ->call('addTag', 'thema', 'x', 2)->assertStatus(400);
    }

    public function test_related_numbers_are_saved_with_the_protocol_both_ways(): void
    {
        $this->setting('saveCycleSxetiko', '1');
        $user = $this->admin();
        $known = Protocol::factory()->create(['etos' => 2026, 'protocolnum' => 813, 'thema' => 'Known', 'user_id' => $user->id, 'sxetiko' => null]);
        $page = Livewire::actingAs($user)->test(EmailInbox::class)
            ->set('forms.2.fakelos', 'Φ.1')
            ->call('addTag', 'sxetiko', '813', 2)
            ->call('register', 2)->assertHasNoErrors();
        $saved = Protocol::findOrFail($page->get('done')[2]['protocol_id']);
        $this->assertSame('813/2026', $saved->sxetiko);
        $this->assertStringContainsString($saved->protocolnum.'/2026', (string) $known->fresh()->sxetiko);
    }

    public function test_an_error_inside_a_closed_fold_opens_it_in_that_form_only(): void
    {
        $user = $this->writer();
        $page = Livewire::actingAs($user)->test(EmailInbox::class)
            ->set('forms.2.fakelos', 'Φ.1')
            ->set('forms.2.in_topos_ekdosis', str_repeat('α', 300))
            ->call('register', 2)->assertHasErrors('forms.2.in_topos_ekdosis');
        [$tag, $extra] = $this->fold($page->html(), 2, 'inboxExtra');
        $this->assertTrue($this->isOpen($tag));
        $this->assertStringContainsString('data-fold-error', $tag);
        $this->assertStringContainsString('invalid-feedback', $extra);
        $this->assertFalse($this->isOpen($this->fold($page->html(), 1, 'inboxExtra')[0]));
        $this->assertSame('closed', UserPreferences::get($user->fresh(), 'inboxExtra'), 'the choice is not changed');
    }

    public function test_the_related_numbers_of_the_page_are_looked_up_together(): void
    {
        $user = $this->admin();
        $page = Livewire::actingAs($user)->test(EmailInbox::class);
        foreach ([1, 2, 3] as $uid) {
            $page->call('addTag', 'sxetiko', "90$uid", $uid);
        }
        DB::enableQueryLog();
        $page->call('$refresh');
        $lookups = collect(DB::getQueryLog())->filter(fn ($q) => count(array_intersect([901, 902, 903], $q['bindings'])) > 0);
        DB::disableQueryLog();
        $this->assertCount(1, $lookups);
    }
}

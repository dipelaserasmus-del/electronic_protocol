<?php

namespace Tests\Feature;

use App\Livewire\EmailInbox;
use App\Livewire\InboxSyncStatus;
use App\Livewire\SettingsPage;
use App\Models\Attachment;
use App\Models\InboxMove;
use App\Models\Protocol;
use App\Models\User;
use App\Services\Mail\InboxCount;
use App\Services\Mail\InboxMover;
use App\Services\Mail\InboxMoves;
use App\Services\Mail\InboxSync;
use App\Services\Mail\MailFolders;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\FakeMailbox;
use Webklex\PHPIMAP\Exceptions\ImapServerErrorException;

/**
 * R5zk: registering and «Αναγνωσμένο» without the mail server, the e-mails moved later (InboxMoves, InboxTicket,
 * InboxMover); off by default. The same e-mail in several processes at once: InboxMoveLaterParallelTest.
 */
class InboxMoveLaterTest extends FeatureTestCase
{
    private FakeMailbox $mailbox;

    private User $anna;

    private User $bob;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-14 10:00', config('app.timezone')));
        foreach (['defaultImapEmail' => 'default', 'emailNumFetch' => 3, 'emailFetchOrderDesc' => 0, 'protocolValidate' => 0, 'inboxSeasonal' => '0',
            'inboxPreload' => '1', 'inboxMoveLater' => '1'] as $k => $v) {
            $this->setting($k, $v);
        }
        config(['imap.accounts.test' => ['host' => 'x']]);   // the fake mailbox's account
        $this->mailbox = FakeMailbox::install($this->app);
        $this->mailbox->folders['Άλλος'] = [];
        foreach (array_slice(glob(base_path('tests/fixtures/emails/synthetic/*.eml')), 0, 8) as $i => $file) {
            $this->mailbox->messages[$i + 1] = file_get_contents($file);
        }
        $this->anna = User::factory()->writer()->create(['name' => 'Άννα Δοκιμαστική']);
        $this->bob = User::factory()->writer()->create(['name' => 'Βασίλης Δοκιμαστικός']);
        app(InboxSync::class)->run();
    }

    private function open(User $user)
    {
        $this->actingAs($user);

        return Livewire::test(EmailInbox::class);
    }

    private function register($page, User $user, int $uid)
    {
        $this->actingAs($user);

        return $page->set("forms.$uid.files", [])->set("forms.$uid.fakelos", 'Φ.1')->call('register', $uid, false, true);
    }

    private function down(): void
    {
        $this->mailbox->failWith = new \RuntimeException('connection timed out');
    }

    private function move(): string
    {
        return app(InboxMover::class)->run();
    }

    private function row(int $uid): InboxMove
    {
        return InboxMove::where('uid', $uid)->firstOrFail();
    }

    /**
     * R5zm (owner, 2026-12-16): two users save the same e-mail half a second apart. The second one's form is not saved:
     * the card says so in amber, by whom it was registered, and what they had typed that the protocol does not have
     */
    public function test_the_second_of_two_saves_says_its_form_was_not_saved(): void
    {
        $a = $this->open($this->anna);
        $b = $this->open($this->bob);
        $this->register($a, $this->anna, 2)->assertHasNoErrors()->assertDontSee('ΔΕΝ καταχωρίστηκε')->assertDontSee('is-lost', false);
        $b->set('forms.2.in_perilipsi', 'Η περίληψη του δεύτερου');
        $html = $this->register($b, $this->bob, 2)->assertHasNoErrors()->assertSet('done.2.by_whom', true)->html();
        $this->assertSame(1, Protocol::count());
        $label = $b->get('done')[2]['label'];
        $this->assertStringContainsString('Η φόρμα σας ΔΕΝ καταχωρίστηκε', $html);
        $this->assertMatchesRegularExpression('~λίγο πριν από εσάς, <strong>από τον χρήστη Άννα Δοκιμαστική</strong> με αριθμό <strong>'.preg_quote($label, '~').'</strong>~u', $html);
        $this->assertStringContainsString('is-saved is-lost', $html, 'amber, not the green of a save of their own');
        $this->assertStringContainsString('text-bg-warning inbox-sidebar-done', $html);
        $this->assertSame([['Περίληψη εισερχομένου', 'Η περίληψη του δεύτερου', trim(Protocol::sole()->in_perilipsi)]], $b->get('done')[2]['lost']);
        $this->assertStringContainsString('Η περίληψη του δεύτερου', $html);
        $this->assertStringNotContainsString('δεν καταχωρίζεται ξανά', $html, 'said once, in the first line');

        // after «Ανανέωση» it is only a registered e-mail, by whom: no alarm any more
        $this->actingAs($this->bob);
        $again = $b->call('refresh')->html();
        $this->assertStringNotContainsString('ΔΕΝ καταχωρίστηκε', $again);
        $this->assertStringContainsString('Καταχωρίστηκε <strong>από τον χρήστη Άννα Δοκιμαστική</strong>', $again);
        // and to Anna her own save
        $this->actingAs($this->anna);
        $this->assertStringContainsString('Καταχωρίστηκε <strong>από εσάς</strong>', $this->open($this->anna)->html());
    }

    /** R5zm, Codex review on #409: the users chosen for Διεκπεραίωση / Ενημέρωση count too */
    public function test_the_users_chosen_by_the_second_save_are_listed_too(): void
    {
        $assigner = User::factory()->assigner()->create(['name' => 'Γιώργος Αναθέτης']);
        $handler = User::factory()->writer()->create(['name' => 'Ελένη Χειρίστρια']);
        $a = $this->open($this->anna);
        $b = $this->open($assigner);
        $this->register($a, $this->anna, 2)->assertHasNoErrors();
        $b->set('forms.2.handle', [$handler->id]);
        $this->register($b, $assigner, 2)->assertHasNoErrors();
        $this->assertSame([['Διεκπεραίωση', 'Ελένη Χειρίστρια', '']], $b->get('done')[2]['lost']);
        $this->assertStringNotContainsString('υπάρχει ήδη στο πρωτόκολλο', $b->html());
    }

    /** R5zm, Codex review on #409: attachments ticked by the second save and not kept by the first */
    public function test_attachments_ticked_by_the_second_save_are_listed_too(): void
    {
        $a = $this->open($this->anna);
        $b = $this->open($this->bob);
        $uid = collect($a->get('forms'))->search(fn ($f) => count((array) ($f['files'] ?? [])) >= 1);
        $this->assertNotFalse($uid, 'an e-mail with an attachment');
        $keys = array_keys($a->get('forms')[$uid]['files']);
        $this->register($a, $this->anna, $uid)->assertHasNoErrors();   // none of its attachments kept
        $this->actingAs($this->bob);
        $b->set("forms.$uid.fakelos", 'Φ.1')->call('register', $uid, false, true)->assertHasNoErrors();   // all of them ticked
        $lost = $b->get('done')[$uid]['lost'];
        $this->assertCount(1, $lost);
        [$label, $typed, $kept] = $lost[0];
        $this->assertSame('Συνημμένα', $label);
        $this->assertSame('κανένα', $kept);
        $this->assertNotSame('κανένα', $typed);
        $this->assertCount(count($keys), explode(', ', $typed));
        $this->assertContains(0, $keys, 'the first attachment\'s key is 0');

        // the same attachments ticked on both sides (key 0 included): nothing listed
        $c = $this->open($this->anna);
        $d = $this->open($this->bob);
        $next = collect($c->get('forms'))->keys()->first(fn ($k) => $k !== $uid && count((array) ($c->get('forms')[$k]['files'] ?? [])) >= 1);
        $this->assertNotNull($next, 'a second e-mail with an attachment');
        $this->actingAs($this->anna);
        $c->set("forms.$next.fakelos", 'Φ.1')->call('register', $next, false, true)->assertHasNoErrors();
        $this->actingAs($this->bob);
        $d->set("forms.$next.fakelos", 'Φ.1')->call('register', $next, false, true)->assertHasNoErrors();
        $this->assertSame([], $d->get('done')[$next]['lost']);
    }

    /** R5zm, Codex review on #409: Διατήρηση too, when users may choose it */
    public function test_a_retention_chosen_by_the_second_save_is_listed_too(): void
    {
        \App\Models\Config::setConfigValueOf('allowUserChangeKeepSelect', 1);
        $a = $this->open($this->anna);
        $b = $this->open($this->bob);
        $folders = \App\Models\Keepvalue::retentionOf('Φ.1');
        [$annas, $bobs] = $folders === '10' ? ['20', '30'] : ['10', '20'];
        $this->actingAs($this->anna);
        $a->set('forms.2.files', [])->set('forms.2.fakelos', 'Φ.1')->set('forms.2.keep', $annas)->call('register', 2, false, true)->assertHasNoErrors();
        // stored on the protocol's files (the e-mail itself at least), not on the protocol
        $this->assertSame($annas, (string) \App\Models\Attachment::where('protocol_id', Protocol::sole()->id)->value('keep'));
        $this->actingAs($this->bob);
        $b->set('forms.2.files', [])->set('forms.2.fakelos', 'Φ.1')->set('forms.2.keep', $bobs)->call('register', 2, false, true)->assertHasNoErrors();
        $this->assertSame([['Διατήρηση', $bobs, $annas]], $b->get('done')[2]['lost']);

        // the same retention as the protocol's: nothing lost (Codex review on #409: it read the protocol, always «—»)
        $this->actingAs($this->anna);
        $a->set('forms.3.files', [])->set('forms.3.fakelos', 'Φ.1')->set('forms.3.keep', $annas)->call('register', 3, false, true)->assertHasNoErrors();
        $this->actingAs($this->bob);
        $b->set('forms.3.files', [])->set('forms.3.fakelos', 'Φ.1')->set('forms.3.keep', $annas)->call('register', 3, false, true)->assertHasNoErrors();
        $this->assertSame([], $b->get('done')[3]['lost']);
    }

    /** the owner's question of 2026-12-12: three users, the mail server silent, two save the same e-mail */
    public function test_an_outage_from_beginning_to_end(): void
    {
        $this->down();
        $opened = count($this->mailbox->opened);
        $a = $this->open($this->anna);
        $b = $this->open($this->bob);
        $this->register($a, $this->anna, 2)->assertHasNoErrors()->assertSet('done.2.type', 'registered')->assertSee('Εκκρεμεί η μεταφορά του email')
            ->assertDispatched('inbox-count', count: 7);
        $this->register($b, $this->bob, 2)->assertHasNoErrors()->assertSee('Η φόρμα σας ΔΕΝ καταχωρίστηκε')->assertSee('από τον χρήστη Άννα Δοκιμαστική')
            ->assertDispatched('inbox-count', count: 7);
        $this->register($b, $this->bob, 3)->assertHasNoErrors()->assertDispatched('inbox-count', count: 6);
        $b->call('markRead', 1)->assertHasNoErrors()->assertSet('done.1.type', 'read')->assertDispatched('inbox-count', count: 5);
        $this->assertSame(2, Protocol::count());

        // a third user sees them as done, and cannot do them again
        $c = $this->open($this->writer())->assertSet('uids', [1, 2, 3])->assertSet('done.2.type', 'registered')->assertSet('done.1.type', 'read');
        $c->call('register', 2, false, true)->call('markRead', 2)->call('markRead', 3);
        $this->assertSame(2, Protocol::count());
        $this->assertSame(5, InboxCount::cached());
        $this->assertCount($opened, $this->mailbox->opened, 'nobody waited for the mail server');
        $this->assertSame([], $this->mailbox->moves);

        Log::spy();
        for ($m = 0; $m < 120; $m++) {
            $this->travel(1)->minutes();
            $this->artisan('inbox:sync');   // as the scheduler: the moves, then the download
        }
        Log::shouldHaveReceived('warning')->twice();   // two hours: one line about the moves, one about the download
        $this->assertSame(3, InboxMove::where('status', InboxMove::PENDING)->where('attempts', 0)->count());

        $this->mailbox->failWith = null;   // the server is back: nobody does anything
        $this->travel(10)->minutes();
        $this->artisan('inbox:sync')->assertSuccessful();
        $this->assertSame([[2, MailFolders::registered()], [3, MailFolders::registered()], [1, MailFolders::read()]], $this->mailbox->moves);
        $this->assertSame(3, InboxMove::where('status', InboxMove::MOVED)->count());
        $this->assertSame(5, InboxCount::cached());
        $this->assertSame([4, 5, 6], $this->open($this->anna)->get('uids'));
        $this->assertSame('none', $this->move());
    }

    public function test_off_by_default_it_works_as_before(): void
    {
        $this->setting('inboxMoveLater', null);
        $this->down();
        $this->register($this->open($this->anna), $this->anna, 2)->assertHasErrors('forms.2.form');
        $this->assertSame(0, Protocol::count());
        $this->mailbox->failWith = null;
        $this->register($this->open($this->anna), $this->anna, 2)->assertHasNoErrors();
        $this->assertSame([[2, MailFolders::registered()]], $this->mailbox->moves);
        $this->assertSame(0, InboxMove::count());
    }

    public function test_without_the_background_download_registering_does_not_wait_either(): void
    {
        $this->setting('inboxPreload', '0');
        $page = $this->open($this->anna)->call('connect');
        $this->down();
        $opened = count($this->mailbox->opened);
        $this->register($page, $this->anna, 2)->assertHasNoErrors()->assertSet('done.2.type', 'registered')->assertDispatched('inbox-count', count: 7);
        $this->assertCount($opened, $this->mailbox->opened);
        // «Ανανέωση» with the e-mail still on the server: not offered again
        $this->mailbox->failWith = null;
        $page->call('refresh')->assertSet('uids', [1, 2, 3])->assertSet('done.2.type', 'registered')->assertDispatched('inbox-count', count: 7);
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'inbox:sync'));
        $this->assertTrue($event->filtersPass($this->app), 'the scheduler comes for the moves alone');
        $this->artisan('inbox:sync')->assertSuccessful();
        $this->assertSame(InboxMove::MOVED, $this->row(2)->status);
    }

    public function test_turned_off_with_emails_waiting_they_are_still_moved_and_never_registered_again(): void
    {
        $this->register($this->open($this->anna), $this->anna, 2);
        $this->setting('inboxMoveLater', '0');
        $this->setting('inboxPreload', '0');
        $page = $this->open($this->bob)->call('connect')->assertSet('done.2.type', 'registered');
        $this->register($page, $this->bob, 2);
        $page->call('markRead', 2);
        $this->assertSame(1, Protocol::count());
        $this->assertSame([], $this->mailbox->moves, '«Αναγνωσμένο» does not send it to the wrong folder');
        $this->assertSame('ok', $this->move());
        $this->assertSame([[2, MailFolders::registered()]], $this->mailbox->moves);
    }

    public function test_a_page_opened_before_the_registration_learns_it_at_the_click(): void
    {
        $b = $this->open($this->bob);
        $this->register($this->open($this->anna), $this->anna, 2);
        $this->actingAs($this->bob);
        $b->call('markRead', 2)->assertSet('done.2.type', 'registered');
        $this->assertSame('registered', $this->row(2)->action);
    }

    /** without the cache's claims (cleared, expired) the database alone refuses */
    public function test_the_database_refuses_a_second_registration_and_no_number_is_used(): void
    {
        $this->register($this->open($this->anna), $this->anna, 2);
        $raw = $this->mailbox->messages[2];
        $ticket = fn (int $uid, string $validity = '1001') => InboxMoves::ticket('test/INBOX', $validity, $uid, $raw, 'x', $this->bob);
        foreach ([$ticket(2), $ticket(40), $ticket(2, '2002')] as $t) {   // the same UID; moved out and back; renumbered
            try {
                app(\App\Services\Mail\EmailRegistration::class)->register($this->bob, $raw, ['fakelos' => 'Φ.1', 'thema' => 'δεύτερο', 'diekperaiosi' => []], [], null, ticket: $t);
                $this->fail('registered twice');
            } catch (\App\Services\Mail\EmailAlreadyRegistered $e) {
                $this->assertSame('Άννα Δοκιμαστική', $e->move->user_name);
            }
        }
        $this->assertSame(1, Protocol::count());
        $this->assertSame(1, \App\Models\AuditEntry::where('action', 'created')->where('entity_type', 'protocol')->count());
        $this->register($this->open($this->bob), $this->bob, 3);
        $this->assertSame([1, 2], Protocol::orderBy('protocolnum')->pluck('protocolnum')->map(fn ($n) => (int) $n)->all());
    }

    public function test_a_file_that_cannot_be_stored_undoes_the_protocol_and_the_row(): void
    {
        $fail = true;
        Attachment::creating(function () use (&$fail) {
            if ($fail) {
                throw new \RuntimeException('disk full');
            }
        });
        $page = $this->open($this->anna);
        $this->register($page, $this->anna, 2)->assertHasErrors('forms.2.form')->assertSee('δεν καταχωρίστηκε και παραμένει');
        $this->assertSame([0, 0, 0], [Protocol::count(), InboxMove::count(), Attachment::withTrashed()->count()]);
        $fail = false;
        $this->register($page, $this->anna, 2)->assertHasNoErrors();
        $this->assertSame(1, Protocol::count());
    }

    public function test_a_move_whose_answer_was_lost_is_not_asked_again(): void
    {
        $this->register($this->open($this->anna), $this->anna, 2);
        $this->mailbox->loseAnswers = true;
        $this->assertSame('failed', $this->move());
        $this->assertSame(InboxMove::PENDING, $this->row(2)->status);
        $this->mailbox->loseAnswers = false;
        $this->travel(InboxMover::RETRY[0])->minutes();
        $this->assertSame('ok', $this->move());
        $this->assertSame(InboxMove::MOVED, $this->row(2)->status);
        $this->assertCount(1, $this->mailbox->moves);
    }

    public function test_an_email_moved_in_the_webmail_meanwhile(): void
    {
        $this->register($this->open($this->anna), $this->anna, 2);
        unset($this->mailbox->messages[2]);
        $this->assertSame('ok', $this->move());
        $this->assertSame(InboxMove::GONE, $this->row(2)->status);
        $this->assertSame([], $this->mailbox->moves);
        $this->assertSame(1, Protocol::count(), 'the protocol stays');
    }

    public function test_an_email_moved_out_and_back_in_the_webmail_is_found_again(): void
    {
        $this->register($this->open($this->anna), $this->anna, 2);
        $this->mailbox->messages[30] = $this->mailbox->messages[2];
        unset($this->mailbox->messages[2]);
        $this->move();
        $this->assertSame([[30, MailFolders::registered()]], $this->mailbox->moves);
        $this->assertSame(InboxMove::MOVED, $this->row(2)->status);
    }

    /** the server rebuilt its folder: every e-mail has another number; UID 2 is now another e-mail */
    public function test_a_renumbered_folder_never_moves_another_email(): void
    {
        $this->register($this->open($this->anna), $this->anna, 2);
        $this->register($this->open($this->anna), $this->anna, 3);
        $old = $this->mailbox->messages;
        $this->mailbox->validity = '2002';
        $this->mailbox->messages = [2 => $old[1], 3 => $old[4], 4 => $old[2], 5 => $old[3], 6 => $old[3]];   // 3 is there twice
        $this->assertSame('ok', $this->move());
        $this->assertSame([[4, MailFolders::registered()]], $this->mailbox->moves);
        $this->assertSame([InboxMove::MOVED, InboxMove::CHECK], [$this->row(2)->status, $this->row(3)->status]);
        $this->assertSame($old[1], $this->mailbox->messages[2]);

        // the administrator sees it, and closes it after looking
        $status = Livewire::actingAs($this->admin())->test(InboxSyncStatus::class)->assertSee('δεν αναγνωρίζεται με βεβαιότητα');
        $status->call('checked', $this->row(3)->id)->assertDontSee('δεν αναγνωρίζεται με βεβαιότητα');
        $this->assertSame(InboxMove::CLOSED, $this->row(3)->status);
    }

    public function test_a_refused_email_does_not_hold_back_the_others_and_is_given_to_the_administrator(): void
    {
        $page = $this->open($this->anna);
        $this->register($page, $this->anna, 2);
        $this->register($page, $this->anna, 3);
        $this->mailbox->beforeMove = fn (int $uid) => $uid === 2 ? throw new ImapServerErrorException('NO over quota') : null;
        for ($i = 0; $i < InboxMover::REFUSALS; $i++) {
            $this->assertSame('ok', $this->move());
            $this->travel(30)->minutes();
        }
        $this->assertSame(InboxMove::MOVED, $this->row(3)->status);
        $this->assertSame(InboxMove::CHECK, $this->row(2)->status);
        $this->assertStringContainsString('over quota', $this->row(2)->error);

        $this->mailbox->beforeMove = null;
        Livewire::actingAs($this->admin())->test(InboxSyncStatus::class)->assertSee('over quota')->call('retry', $this->row(2)->id);
        $this->assertSame('ok', $this->move());
        $this->assertSame(InboxMove::MOVED, $this->row(2)->status);
    }

    public function test_a_server_that_says_ok_without_moving_is_not_believed(): void
    {
        $this->register($this->open($this->anna), $this->anna, 2);
        $raw = $this->mailbox->messages[2];
        $this->mailbox->loseAnswers = false;
        $this->mailbox->beforeMove = fn () => null;
        $mailbox = $this->mailbox;
        $stays = new class($mailbox) implements \App\Services\Mail\Mailbox {
            public function __construct(private FakeMailbox $m) {}
            public function id(): string { return $this->m->id(); }
            public function uidValidity(): string { return $this->m->uidValidity(); }
            public function uidsSince(\DateTimeInterface $since): array { return $this->m->uidsSince($since); }
            public function fetchRaw(array $uids, bool $peek = false): iterable { return $this->m->fetchRaw($uids, $peek); }
            public function move(int $uid, string $folder): void {}
            public function has(int $uid): bool { return true; }
            public function findByMessageId(string $messageId): array { return []; }
            public function append(string $raw): void {}
        };
        $this->app->instance(\App\Services\Mail\MailboxConnector::class, new class($stays) extends \App\Services\Mail\MailboxConnector {
            public function __construct(private \App\Services\Mail\Mailbox $m) {}
            public function open(string $account, string $folder): \App\Services\Mail\Mailbox { return $this->m; }
        });
        $this->move();
        $this->assertSame(InboxMove::PENDING, $this->row(2)->status);
        $this->assertNotNull($this->row(2)->error);
    }

    /** registered with mistakes during an outage, deleted to be done again */
    public function test_a_deleted_protocol_gives_its_email_back(): void
    {
        $this->down();
        $page = $this->open($this->anna);
        $this->register($page, $this->anna, 2);
        Protocol::sole()->delete();
        $again = $this->open($this->bob)->assertSet('uids', [1, 2, 3]);
        $this->assertArrayNotHasKey(2, $again->get('done'));
        $this->register($again, $this->bob, 2)->assertHasNoErrors()->assertSet('done.2.type', 'registered');
        $this->assertSame('Βασίλης Δοκιμαστικός', $this->row(2)->user_name);

        // and the mover does not file an e-mail without a protocol
        Protocol::sole()->delete();
        $this->mailbox->failWith = null;
        $this->travel(15)->minutes();
        $this->move();
        $this->assertSame([], $this->mailbox->moves);
        $this->assertSame(0, InboxMove::count());
    }

    public function test_the_folder_changed_meanwhile_the_email_is_moved_from_where_it_was(): void
    {
        $this->register($this->open($this->anna), $this->anna, 2);
        $this->setting('inboxFolder', 'Άλλος');
        $this->mailbox->opened = [];
        $this->move();
        $this->assertSame(['INBOX'], $this->mailbox->opened);
        $this->assertSame(InboxMove::MOVED, $this->row(2)->status);
    }

    public function test_a_restore_stops_it(): void
    {
        $this->register($this->open($this->anna), $this->anna, 2);
        $this->app->maintenanceMode()->activate([]);
        try {
            $this->assertSame('stopped', $this->move());
        } finally {
            $this->app->maintenanceMode()->deactivate();
        }
        $this->assertSame([], $this->mailbox->moves);
    }

    public function test_the_files_stay_readable_and_the_protocol_has_them(): void
    {
        $this->actingAs($this->anna);
        $page = $this->open($this->anna)->set('forms.1.fakelos', 'Φ.1')->call('register', 1, false, true)->assertHasNoErrors();
        $protocol = Protocol::sole();
        $this->assertGreaterThan(1, $protocol->attachments()->count());
        foreach ($protocol->attachments as $a) {
            $this->assertTrue(Storage::exists($a->savedPath));
        }
        $this->assertSame($protocol->id, $page->get('done.1.protocol_id'));
    }

    public function test_old_rows_are_removed_but_open_ones_never(): void
    {
        $page = $this->open($this->anna);
        $this->register($page, $this->anna, 2);
        $this->register($page, $this->anna, 3);
        InboxMove::where('uid', 2)->update(['status' => InboxMove::CHECK]);
        $this->move();
        $this->travel(InboxMover::KEEP_DAYS + 1)->days();
        Cache::flush();
        app(InboxSync::class)->run();
        $this->register($this->open($this->anna), $this->anna, 4)->assertHasNoErrors()->assertSet('done.4.type', 'registered');
        $this->move();
        $this->assertEqualsCanonicalizing([2, 4], InboxMove::pluck('uid')->all());
    }

    /** review of R5zk: «Ανανέωση» that fails drew the registered e-mails as new ones */
    public function test_a_refresh_that_is_not_answered_keeps_what_was_registered(): void
    {
        $this->setting('inboxPreload', '0');
        $page = $this->open($this->anna)->call('connect');
        $this->down();
        $this->register($page, $this->anna, 2);
        $page->call('markRead', 1)->assertSee('Σημειώθηκε ως αναγνωσμένο, χωρίς πρωτόκολλο.')->assertDontSee('Μεταφέρθηκε στα αναγνωσμένα');
        $page->call('refresh')->assertSet('done.2.type', 'registered')->assertSet('done.1.type', 'read');
        $this->open($this->bob)->call('connect')->assertSet('done.2.type', 'registered')->assertSee('Εκκρεμεί η μεταφορά του email');
    }

    public function test_an_account_that_cannot_be_opened_does_not_hold_back_another(): void
    {
        $page = $this->open($this->anna);
        foreach ([2, 3, 4] as $uid) {
            $uid === 4 ? $page->call('gotoPage', 2) : null;
            $this->register($page, $this->anna, $uid);
        }
        config(['imap.accounts.old' => ['host' => 'x']]);
        $this->row(2)->update(['account' => 'old']);
        $this->row(3)->update(['account' => 'removed']);
        $mailbox = $this->mailbox;
        $this->app->instance(\App\Services\Mail\MailboxConnector::class, new class($mailbox) extends \App\Services\Mail\MailboxConnector {
            public function __construct(private FakeMailbox $m) {}
            public function open(string $account, string $folder): \App\Services\Mail\Mailbox
            {
                return $account === 'old' ? throw new \Webklex\PHPIMAP\Exceptions\AuthFailedException('no') : $this->m;
            }
        });
        $this->assertSame('failed', $this->move());
        $this->assertSame([InboxMove::PENDING, InboxMove::CHECK, InboxMove::MOVED], [$this->row(2)->status, $this->row(3)->status, $this->row(4)->status]);
        // the way out: the account is no longer the one in use
        Livewire::actingAs($this->admin())->test(InboxSyncStatus::class)->assertSee('αρνείται τη σύνδεση')->assertSee('δεν υπάρχει πια στις ρυθμίσεις')
            ->call('checked', $this->row(2)->id);
        $this->assertSame(InboxMove::CLOSED, $this->row(2)->status);
    }

    public function test_an_email_the_server_stops_at_goes_behind_the_others_and_then_to_the_administrator(): void
    {
        $page = $this->open($this->anna);
        $this->register($page, $this->anna, 2);
        $this->register($page, $this->anna, 3);
        $this->mailbox->beforeMove = fn (int $uid) => $uid === 2 ? throw new \RuntimeException('empty response') : null;
        $this->assertSame('failed', $this->move());
        $this->assertSame(InboxMove::PENDING, $this->row(3)->status);
        $this->travel(InboxMover::RETRY[0])->minutes();
        $this->move();
        $this->assertSame(InboxMove::MOVED, $this->row(3)->status, 'the second run begins with the other one');
        for ($i = 0; $i < InboxMover::HANGS; $i++) {
            $this->travel(60)->minutes();
            $this->move();
        }
        $this->assertSame(InboxMove::CHECK, $this->row(2)->status);
        $this->assertSame(0, $this->row(2)->refusals);
    }

    public function test_a_run_that_was_ended_is_followed_by_a_wait_and_the_download_goes_on(): void
    {
        $this->register($this->open($this->anna), $this->anna, 2);
        Cache::forever(InboxSync::key('moves'), ['running' => now()->getTimestamp()]);   // as a killed process leaves it
        $opened = count($this->mailbox->opened);
        $this->assertSame('wait', $this->move());
        $this->assertCount($opened, $this->mailbox->opened);
        $this->travel(InboxMover::RETRY[0])->minutes();
        $this->assertSame('ok', $this->move());
        $this->assertNull(InboxMover::state()['running']);
    }

    /** the same e-mail came twice, directly and through a list: one Message-ID, two contents */
    public function test_a_second_copy_is_not_taken_for_the_one_that_left(): void
    {
        $this->register($this->open($this->anna), $this->anna, 2);
        $this->mailbox->messages[30] = "Received: from list.example.test\r\n".$this->mailbox->messages[2];
        unset($this->mailbox->messages[2]);
        $this->assertSame('ok', $this->move());
        $this->assertSame(InboxMove::GONE, $this->row(2)->status);
        $this->assertSame([], $this->mailbox->moves);
    }

    public function test_a_protocol_deleted_after_its_email_was_looked_at_gives_it_back(): void
    {
        $this->register($this->open($this->anna), $this->anna, 2);
        $this->row(2)->update(['status' => InboxMove::CHECK]);
        Livewire::actingAs($this->admin())->test(InboxSyncStatus::class)->call('checked', $this->row(2)->id);
        Protocol::sole()->delete();
        $this->register($this->open($this->bob), $this->bob, 2)->assertHasNoErrors();
        $this->assertSame('Βασίλης Δοκιμαστικός', $this->row(2)->user_name);

        // the folder was renumbered and the protocol deleted: the old row does not say «registered» for ever
        $this->row(2)->update(['status' => InboxMove::CHECK, 'message_key' => 'old', 'uid_validity' => '1']);
        Protocol::sole()->delete();
        $this->register($this->open($this->anna), $this->anna, 2)->assertHasNoErrors()->assertSet('done.2.type', 'registered');
        $this->assertSame([1, 1], [Protocol::count(), InboxMove::count()]);
    }

    public function test_the_trash_takes_the_waiting_email_with_the_protocol_and_gives_it_back(): void
    {
        $trash = app(\App\Services\Protocols\ProtocolTrash::class);
        $this->register($this->open($this->anna), $this->anna, 2);
        $t = $trash->trash($this->anna, Protocol::sole());
        $this->assertSame(0, InboxMove::count());
        $this->assertArrayNotHasKey(2, $this->open($this->bob)->get('done'));
        $trash->restore($this->anna, $t->fresh());
        $this->assertSame(InboxMove::PENDING, $this->row(2)->status);
        $this->register($this->open($this->bob), $this->bob, 2);
        $this->assertSame(1, Protocol::count(), 'restored: registered again');

        // registered by someone else while it was in the trash: that one keeps the e-mail
        $t = $trash->trash($this->anna, Protocol::sole());
        $this->register($this->open($this->bob), $this->bob, 2)->assertHasNoErrors();
        $trash->restore($this->anna, $t->fresh());
        $this->assertSame(2, Protocol::count());
        $this->assertSame('Βασίλης Δοκιμαστικός', $this->row(2)->user_name);
        $this->assertSame('ok', $this->move());
        $this->assertCount(1, $this->mailbox->moves);
    }

    /** registered before the setting was turned on, its move had failed */
    public function test_read_after_a_failed_move_keeps_its_protocol(): void
    {
        $this->setting('inboxMoveLater', '0');
        $this->mailbox->refuseMoves = true;
        $page = $this->open($this->anna);
        $this->register($page, $this->anna, 2);
        $label = $page->get('done.2.label');
        $this->setting('inboxMoveLater', '1');
        $page->call('markRead', 2)->assertSet('done.2.label', $label)->assertSee('θα μεταφερθεί στα αναγνωσμένα')->assertSee('Εκκρεμεί η μεταφορά του email');
        $this->open($this->bob)->assertSet('done.2.type', 'registered')->assertSet('done.2.label', $label);
        $this->assertSame(1, Protocol::count());
    }

    public function test_the_way_back_to_the_old_version_warns_about_waiting_emails(): void
    {
        $this->register($this->open($this->anna), $this->anna, 2);
        $path = storage_path('framework/testing/r5zk-export.sql');
        @mkdir(dirname($path), 0777, true);
        $notes = app(\App\Services\Legacy\LegacyExporter::class)->export($path)['notes'];
        @unlink($path);
        $this->assertSame(1, $notes['emails_waiting']);
    }

    /** Codex on #378: moved under its new number, a page showing either number could register it again */
    public function test_a_renumbered_email_is_not_registered_again_after_it_was_moved(): void
    {
        $this->setting('inboxPreload', '0');
        $old = $this->open($this->bob)->call('connect');
        $this->register($this->open($this->anna)->call('connect'), $this->anna, 2);
        $this->mailbox->validity = '2002';
        $new = $this->open($this->bob)->call('connect')->assertSet('uidValidity', '2002');
        $this->assertSame('ok', $this->move());
        $this->assertSame([[2, MailFolders::registered()]], $this->mailbox->moves);
        foreach ([$old, $new] as $page) {
            $this->register($page, $this->bob, 2)->assertSet('done.2.type', 'registered');
        }
        $this->assertSame(1, Protocol::count());
        $this->assertSame(0, InboxMove::whereIn('status', InboxMove::OPEN)->count());
    }

    /** the move failed after the second row was written, and then the protocol was deleted: both rows go */
    public function test_a_renumbered_email_whose_protocol_is_deleted_is_given_back(): void
    {
        $this->register($this->open($this->anna), $this->anna, 2);
        $this->mailbox->validity = '2002';
        $this->mailbox->beforeMove = fn () => throw new ImapServerErrorException('NO');
        $this->move();
        $this->assertSame(2, InboxMove::count());
        Protocol::sole()->delete();
        $this->setting('inboxPreload', '0');
        $page = $this->open($this->bob)->call('connect');
        $this->assertArrayNotHasKey(2, $page->get('done'));
        $this->assertSame(0, InboxMove::count());
        $this->register($page, $this->bob, 2)->assertHasNoErrors();
        $this->assertSame(1, Protocol::count());
    }

    /** Codex on #378: a run killed at an e-mail began with the same one every time */
    public function test_a_run_ended_at_an_email_begins_with_the_others(): void
    {
        $page = $this->open($this->anna);
        $this->register($page, $this->anna, 2);
        $this->register($page, $this->anna, 3);
        $seen = null;
        $this->mailbox->beforeMove = function () use (&$seen) { $seen ??= InboxMover::state(); };
        $this->row(3)->update(['next_try_at' => now()->addHour()]);
        $this->row(2)->update(['attempts' => 0]);
        $this->mailbox->refuseMoves = true;
        $this->move();
        $this->assertSame($this->row(2)->id, $seen['row'], 'written down before the server is asked');

        InboxMove::query()->update(['attempts' => 0, 'next_try_at' => null]);
        Cache::forever(InboxSync::key('moves'), $seen);   // as a killed process leaves it
        $this->mailbox->refuseMoves = false;
        $this->assertSame('wait', $this->move());
        $this->assertSame(1, $this->row(2)->attempts);
        $this->travel(InboxMover::RETRY[0])->minutes();
        $this->assertSame('ok', $this->move());
        $this->assertSame([3, 2], array_column($this->mailbox->moves, 0));
    }

    public function test_the_administrator_is_told_what_to_expect(): void
    {
        $html = Livewire::actingAs($this->admin())->test(SettingsPage::class)->set('section', 'inbox')->html();
        foreach (['Καταχώριση χωρίς αναμονή του διακομιστή email', 'Στο webmail το email φαίνεται ακόμη στα εισερχόμενα', 'Αν διαγράψετε το πρωτόκολλο πριν μεταφερθεί το email', 'κλειστές από προεπιλογή'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
    }
}

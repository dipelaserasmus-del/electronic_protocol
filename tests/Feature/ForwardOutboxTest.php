<?php

namespace Tests\Feature;

use App\Livewire\ForwardsPage;
use App\Livewire\ForwardsStatus;
use App\Livewire\SettingsPage;
use App\Models\AuditEntry;
use App\Models\Forward;
use App\Models\ForwardBatch;
use App\Models\ForwardRecipient;
use App\Models\User;
use App\Services\Forwarding\ForwardLimits;
use App\Services\Forwarding\ForwardRefused;
use App\Services\Forwarding\Outbox;
use App\Services\Forwarding\SendingPause;
use App\Services\Forwarding\SentCopies;
use App\Support\ContactsMode;
use App\Support\Mail\MailContent;
use App\Support\Mail\MailParser;
use App\Support\SchedulerHeartbeat;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\FakeMailbox;

/** FR04: the outbox of forwarded e-mails, with a real SMTP conversation (tests/Support/smtp-server.php). Invented addresses. */
class ForwardOutboxTest extends FeatureTestCase
{
    private const RAW = "From: =?UTF-8?B?zqXPgM63z4HOtc+Dzq/OsQ==?= <ypiresia@example.gov.test>\r\nTo: office@sch.test\r\nSubject: =?UTF-8?B?zpXOs866z43Ous67zrnOv8+C?=\r\n"
        ."Date: Mon, 15 Jun 2026 09:30:00 +0300\r\nMessage-ID: <orig-1@example.gov.test>\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"b\"\r\n\r\n"
        ."--b\r\nContent-Type: text/plain; charset=utf-8\r\nContent-Transfer-Encoding: base64\r\n\r\nzprOsc67zrfOvM6tz4HOsQ==\r\n"
        ."--b\r\nContent-Type: application/pdf; name=\"doc.pdf\"\r\nContent-Disposition: attachment; filename=\"doc.pdf\"\r\nContent-Transfer-Encoding: base64\r\n\r\nJVBERi0xLjQK\r\n--b--\r\n";

    private string $dir;

    /** @var resource */
    private $server;

    private User $who;

    private FakeMailbox $mailbox;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/smtp-'.bin2hex(random_bytes(6));
        mkdir($this->dir);
        $this->smtp('ok');
        $this->server = proc_open([PHP_BINARY, base_path('tests/Support/smtp-server.php'), $this->dir], [], $pipes);
        for ($i = 0; $i < 100 && ! is_file($this->dir.'/port'); $i++) {
            usleep(50000);
        }
        config(['mail.mailers.smtp' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => (int) file_get_contents($this->dir.'/port'), 'timeout' => 1], 'mail.default' => 'smtp',
            'mail.from.address' => 'office@mail.sch.test', 'mail.from.name' => 'Υπηρεσία']);
        Mail::purge('smtp');
        Storage::fake('local');
        $this->setting(ContactsMode::SETTING, ContactsMode::FORWARDING);
        $this->setting('defaultImapEmail', 'default');
        $this->mailbox = FakeMailbox::install($this->app);
        $this->mailbox->folders['INBOX.Sent'] = ['\\HasNoChildren', '\\Sent'];
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-06-15 10:00:00', config('app.timezone')));
        SchedulerHeartbeat::beat();
        $this->who = $this->manager();
    }

    protected function tearDown(): void
    {
        proc_terminate($this->server, 9);
        proc_close($this->server);
        array_map('unlink', glob($this->dir.'/*'));
        rmdir($this->dir);
        parent::tearDown();
    }

    private function smtp(string $mode, array $addresses = []): void
    {
        file_put_contents($this->dir.'/mode', $mode);
        file_put_contents($this->dir.'/addresses', json_encode($addresses));
    }

    /** @return list<list<string>> the recipients of each e-mail the server took */
    private function envelopes(): array
    {
        return is_file($this->dir.'/envelopes') ? array_map(fn ($l) => json_decode($l, true), file($this->dir.'/envelopes', FILE_IGNORE_NEW_LINES)) : [];
    }

    private function pass(int $n, string $unit): void
    {
        $this->travel($n)->{$unit}();
        SchedulerHeartbeat::beat();
        Cache::put(Outbox::key('here'), now()->getTimestamp());   // the scheduler came every minute of it
    }

    private function runNow(): string
    {
        return app(Outbox::class)->run();
    }

    /** @param int|list<string> $to */
    private function forward(int|array $to, string $raw = self::RAW, array $more = []): Forward
    {
        $to = is_int($to) ? array_map(fn ($i) => sprintf('s%03d@sch.test', $i), range(1, $to)) : $to;

        return Outbox::add($this->who, $raw, '10040/15-06-2026 Εγκύκλιος', array_map(fn ($a) => ['address' => $a, 'name' => 'Σχολείο '.$a], $to), $more);
    }

    /** @return array<string, int> */
    private function people(Forward $f): array
    {
        return $f->recipients()->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status')->sortKeys()->all();
    }

    public function test_a_forward_waits_for_the_undo_then_goes_in_messages_whose_recipients_do_not_see_each_other(): void
    {
        $this->setting('forwardPerMessage', '50');
        $f = $this->forward(120, more: ['groups' => ['Όλα τα σχολεία'], 'note' => 'Για ενημέρωση']);
        $this->assertSame('ok', $this->runNow());
        $this->assertSame([], $this->envelopes(), 'not before the time to take it back');
        $this->pass(1, 'minutes');
        $this->assertSame('ok', $this->runNow());
        $this->assertSame([50, 50, 20], array_map(count(...), $this->envelopes()));
        $this->assertCount(120, array_unique(array_merge(...$this->envelopes())));
        $this->assertSame(['sent' => 120], $this->people($f));

        $got = MailParser::parse((string) file_get_contents($this->dir.'/text'));
        $summary = MailContent::summary($got);
        $this->assertSame(['office@mail.sch.test', 'office@mail.sch.test', '10040/15-06-2026 Εγκύκλιος', ['Υπηρεσία <office@mail.sch.test>'], ['doc.pdf']],
            [$summary['from_email'], $summary['reply_to'], $summary['subject'], $summary['to'], array_column($summary['attachments'], 'name')]);
        foreach (['Για ενημέρωση', 'Από: Υπηρεσία <ypiresia@example.gov.test>', 'Ημερομηνία: 15/06/2026 09:30', 'Θέμα: Εγκύκλιος', 'Καλημέρα'] as $part) {
            $this->assertStringContainsString($part, $summary['text']);
        }
        $this->assertStringNotContainsString('s001@sch.test', (string) file_get_contents($this->dir.'/text'));
        $this->assertCount(1, array_unique(file($this->dir.'/ids')), 'one Message-ID');

        // one copy in the sent folder, with everybody; then the e-mail itself is let go
        $this->assertSame(['INBOX.Sent'], $this->mailbox->appended);
        $copy = reset($this->mailbox->messages);
        $this->assertSame(120, preg_match_all('/<s\d{3}@sch\.test>/', $copy));
        $this->assertSame(Forward::COPY_DONE, $f->refresh()->copy);
        $this->assertSame([], Storage::disk('local')->files('forwards'));
        $this->assertSame('none', $this->runNow());
        $this->assertCount(3, $this->envelopes());

        $entry = AuditEntry::where('action', 'forward_asked')->sole();
        $this->assertSame([120, 'Όλα τα σχολεία'], [$entry->changes['recipients'][1], $entry->changes['groups'][1]]);
        $this->assertStringContainsString('s120@sch.test', $entry->changes['addresses'][1]);
    }

    public function test_one_recipient_sees_their_own_address(): void
    {
        $this->forward(['mia@sch.test']);
        $this->pass(1, 'minutes');
        $this->runNow();
        $this->assertSame(['Σχολείο mia@sch.test <mia@sch.test>'], MailContent::summary(MailParser::parse((string) file_get_contents($this->dir.'/text')))['to']);
    }

    public function test_it_is_refused_when_off_for_others_and_when_something_is_wrong(): void
    {
        $refused = function (string $why, \Closure $do) {
            try {
                $do();
                $this->fail('not refused: '.$why);
            } catch (ForwardRefused $e) {
                $this->assertStringContainsString($why, $e->getMessage());
            }
        };
        foreach ([null, '0', 'contacts', 'κάτι'] as $mode) {
            $this->setting(ContactsMode::SETTING, $mode);
            $refused('δεν είναι ενεργοποιημένη', fn () => $this->forward(1));
        }
        $this->setting(ContactsMode::SETTING, ContactsMode::FORWARDING);
        foreach (['assigner', 'writer', 'reader'] as $role) {
            $this->who = $this->$role();
            $refused('δικαίωμα', fn () => $this->forward(1));
        }
        $this->who = $this->admin();
        $refused('τουλάχιστον έναν', fn () => $this->forward([]));
        $refused('Μη έγκυρη', fn () => $this->forward(['a@sch.test', "b@sch.test\r\nBcc: x@y.test"]));
        $this->setting('forwardMaxMb', '1');
        $refused('πολύ μεγάλο', fn () => $this->forward(1, str_replace('JVBERi0xLjQK', chunk_split(base64_encode(random_bytes(1100000))), self::RAW)));
        $this->travel(1)->hours();
        $refused('scheduler', fn () => $this->forward(1));
        $this->assertSame([0, 0, []], [Forward::count(), ForwardBatch::count(), Storage::disk('local')->files('forwards')]);
    }

    public function test_the_same_address_once_and_a_second_click_is_the_same_forward(): void
    {
        $f = $this->forward(['A@sch.test', 'a@SCH.test', 'b@sch.test']);
        $this->assertSame(2, $f->total);
        $this->assertSame($f->id, $this->forward(['b@sch.test', 'a@sch.test'])->id);
        $this->assertNotSame($f->id, $this->forward(['b@sch.test'])->id);
        $this->pass(1, 'minutes');
        $this->runNow();
        $this->assertCount(2, $this->envelopes());
        $this->assertNotSame($f->id, $this->forward(['b@sch.test', 'a@sch.test'])->id, 'sent: a new one, asked by a person');
        $this->assertCount(3, Outbox::before(Outbox::sourceKey(self::RAW)));
    }

    public function test_undo_until_the_scheduler_has_it_and_then_only_the_rest(): void
    {
        $f = $this->forward(3);
        $this->assertSame(3, Outbox::cancel($f->id));
        $this->pass(5, 'minutes');
        $this->assertSame('none', $this->runNow());
        $this->assertSame([[], ['cancelled' => 3], []], [$this->envelopes(), $this->people($f), Storage::disk('local')->files('forwards')]);
        $this->assertCount(0, Outbox::before(Outbox::sourceKey(self::RAW)));
        $this->assertSame(1, AuditEntry::where('action', 'forward_cancelled')->count());

        $this->setting('forwardPerMessage', '50');
        $this->setting('forwardPerHour', '100');
        $f = $this->forward(150);
        $this->pass(1, 'minutes');
        $this->assertSame('full', $this->runNow());
        $this->assertSame(50, Outbox::cancel($f->id));
        $this->assertSame(['cancelled' => 50, 'sent' => 100], $this->people($f));
        $this->assertSame(Forward::COPY_PENDING, $f->refresh()->copy);
        $this->assertSame(0, Outbox::cancel($f->id));
    }

    public function test_an_address_the_server_refuses_is_set_aside_and_the_others_get_it(): void
    {
        $this->smtp('ok', ['s002@sch.test' => '550 5.1.1 no such user', 's004@sch.test' => '451 4.2.1 try later']);
        $f = $this->forward(5);
        $this->pass(1, 'minutes');
        $this->assertSame('ok', $this->runNow());
        $this->assertSame([['s001@sch.test', 's003@sch.test', 's005@sch.test']], $this->envelopes());
        $this->assertSame(['refused' => 1, 'sent' => 3, 'waiting' => 1], $this->people($f));
        $this->assertStringContainsString('no such user', $f->recipients()->where('status', 'refused')->value('error'));
        $this->assertSame([], $this->mailbox->appended, 'the copy waits for the last one');

        $this->pass(59, 'minutes');
        $this->runNow();
        $this->assertCount(1, $this->envelopes());
        $this->smtp('ok', ['s002@sch.test' => '550 5.1.1 no such user']);
        $this->pass(2, 'minutes');
        $this->runNow();
        $this->assertSame(['s004@sch.test'], $this->envelopes()[1]);
        $this->assertCount(1, $this->mailbox->appended);
        $this->assertNotSame([], Storage::disk('local')->files('forwards'), 'kept: somebody may ask for the refused one again');

        // a person: again, then lets it be
        $page = Livewire::actingAs($this->who)->test(ForwardsPage::class)->assertSee('δεν στάλθηκε σε 1')->call('toggle', $f->id)->assertSee('no such user')->call('retry', $f->id);
        $this->runNow();
        $this->assertSame(['refused' => 1, 'sent' => 4], $this->people($f));
        $page->call('seen', $f->id);
        $this->assertSame([], Storage::disk('local')->files('forwards'));
        $this->assertCount(0, Outbox::open());
        $this->assertCount(2, $this->envelopes(), 'nobody got it twice');
    }

    public function test_an_address_refused_for_now_again_and_again_is_given_up(): void
    {
        $this->smtp('ok', ['s001@sch.test' => '451 4.2.1 try later']);
        $f = $this->forward(1);
        for ($i = 0; $i < 4; $i++) {
            $this->pass(3, 'hours');
            $this->runNow();
        }
        $this->assertSame(['refused' => 1], $this->people($f));
        $this->assertSame(3, count(file($this->dir.'/connections')));
    }

    public function test_a_silent_server_holds_everybody_and_nothing_is_lost(): void
    {
        $this->smtp('silent');
        $a = $this->forward(2);
        $b = $this->forward(['x@sch.test']);
        $this->pass(1, 'minutes');
        $this->assertSame('failed', $this->runNow());
        $this->assertSame('wait', $this->runNow());
        $this->assertCount(1, file($this->dir.'/connections'), 'one try for all');
        $this->smtp('ok');
        $this->pass(20, 'minutes');
        $this->assertSame('ok', $this->runNow());
        $this->assertSame([['sent' => 2], ['sent' => 1]], [$this->people($a), $this->people($b)]);
        $this->assertNull(SendingPause::state()['since']);
    }

    /** what must never happen: a group gets the same e-mail twice because the server's answer was lost */
    public function test_what_may_have_been_sent_is_never_sent_again_by_itself(): void
    {
        $this->setting('forwardPerMessage', '2');
        $this->smtp('unsure');
        $f = $this->forward(4);
        $this->pass(1, 'minutes');
        $this->assertSame('failed', $this->runNow());
        $this->assertSame(['check' => 2, 'waiting' => 2], $this->people($f));
        $this->smtp('ok');
        $this->pass(30, 'minutes');
        $this->runNow();
        $this->pass(30, 'minutes');
        $this->runNow();
        $this->assertSame(['check' => 2, 'sent' => 2], $this->people($f));
        $this->assertCount(2, $this->envelopes());

        Livewire::actingAs($this->admin())->test(ForwardsPage::class)->assertSee('δεν είναι βέβαιο αν στάλθηκε σε 2')->call('retry', $f->id);
        $this->runNow();
        $this->assertSame(['sent' => 4], $this->people($f));
        $this->assertCount(1, $this->mailbox->appended, 'one copy');
    }

    public function test_a_process_that_ended_a_restored_backup_and_a_scheduler_that_was_away_are_left_to_a_person(): void
    {
        $f = $this->forward(1);
        ForwardBatch::query()->update(['status' => ForwardBatch::SENDING, 'next_try_at' => now()]);
        $this->pass(5, 'minutes');
        $this->runNow();
        $this->assertSame(['waiting' => 1], $this->people($f), 'it may still be at it');
        $this->pass(10, 'minutes');
        $this->runNow();
        $this->assertSame(['check' => 1], $this->people($f));

        $g = $this->forward(2);
        Cache::flush();
        SchedulerHeartbeat::beat();
        $this->pass(2, 'minutes');
        $this->runNow();
        $this->assertSame(['check' => 2], $this->people($g), 'no permit');

        $h = $this->forward(3);
        $this->travel(20)->minutes();
        SchedulerHeartbeat::beat();
        $this->runNow();
        $this->assertSame(['check' => 3], $this->people($h), 'nobody was here');
        $this->assertSame([], $this->envelopes());
    }

    public function test_an_e_mail_refused_as_spam_is_not_tried_with_the_other_batches(): void
    {
        $this->setting('forwardPerMessage', '2');
        $this->smtp('spam');
        $f = $this->forward(6);
        $this->pass(1, 'minutes');
        $this->assertSame('failed', $this->runNow());
        $this->assertSame(['failed' => 6], $this->people($f));
        $this->assertCount(1, file($this->dir.'/refused'));
        $this->assertTrue(SendingPause::state()['blocked']);
        $this->assertSame([], $this->mailbox->appended);
    }

    public function test_the_account_refused_is_a_long_pause_and_the_receipts_pause_counts_too(): void
    {
        $this->smtp('login');
        $f = $this->forward(1);
        $this->pass(1, 'minutes');
        $this->assertSame('failed', $this->runNow());
        $this->pass(50, 'minutes');
        $this->assertSame('wait', $this->runNow());
        $this->smtp('ok');
        $this->pass(15, 'minutes');
        $this->assertSame('ok', $this->runNow());
        $this->assertSame(['sent' => 1], $this->people($f));

        $this->forward(['z@sch.test']);
        $this->pass(1, 'minutes');
        Cache::put(\App\Services\Mail\ReceiptRetries::key('state'), ['next_at' => now()->addHour()->getTimestamp()], 7200);
        $this->assertSame('wait', $this->runNow());
    }

    public function test_an_address_that_seems_to_speak_of_the_account_holds_everybody_once_then_is_set_aside(): void
    {
        $this->smtp('ok', ['s001@sch.test' => '554 5.7.1 recipient address rejected: access denied']);
        $f = $this->forward(3);
        $this->pass(1, 'minutes');
        $this->assertSame('failed', $this->runNow());
        $this->pass(61, 'minutes');
        $this->assertSame('ok', $this->runNow());
        $this->assertSame(['refused' => 1, 'sent' => 2], $this->people($f));
    }

    public function test_the_limits_count_recipients_and_small_forwards_go_first(): void
    {
        $this->setting('forwardPerMessage', '50');
        $this->setting('forwardPerHour', '100');
        $large = $this->forward(150);
        $small = $this->forward(['one@sch.test']);
        $this->pass(1, 'minutes');
        $this->assertSame('full', $this->runNow());
        $this->assertSame(['sent' => 1], $this->people($small));
        $this->assertSame(['sent' => 50, 'waiting' => 100], $this->people($large), '1 + 50, and 50 more would be 101');
        $this->pass(30, 'minutes');
        $this->assertSame('full', $this->runNow());
        $this->pass(31, 'minutes');
        $this->assertSame('ok', $this->runNow());
        $this->assertSame(['sent' => 150], $this->people($large));

        // other providers have their own limit; the office's network goes on
        $this->setting('forwardPerHour', '1000');
        $this->setting('forwardPerDayOther', '100');
        $out = $this->forward(array_map(fn ($i) => "u$i@other.test", range(1, 120)));
        $this->pass(1, 'minutes');
        $this->assertSame('full', $this->runNow());
        $this->assertSame(['sent' => 100, 'waiting' => 20], $this->people($out));
        $in = $this->forward(70);
        $this->pass(1, 'minutes');
        $this->runNow();
        $this->assertSame(['sent' => 70], $this->people($in));
        $this->assertSame([false, false, true], array_map(ForwardLimits::isOther(...), ['a@sch.test', 'b@dim.x.SCH.test', 'c@notsch.test']));
        $this->setting('forwardPerHour', 'πολλά');
        $this->assertSame(1000, ForwardLimits::of('forwardPerHour'));
    }

    public function test_one_that_fits_goes_however_many_wait_for_the_limit_before_it(): void
    {
        $this->setting('forwardPerMessage', '10');
        $this->setting('forwardPerDayOther', '100');
        $sent = $this->forward(array_map(fn ($i) => "a$i@other.test", range(1, 100)));
        $this->pass(1, 'minutes');
        $this->runNow();
        $this->assertSame(['sent' => 100], $this->people($sent));
        $large = $this->forward(array_map(fn ($i) => "u$i@other.test", range(1, 520)));   // 52 messages, none fits today
        $this->pass(1, 'minutes');
        $own = $this->forward(20);
        $this->pass(1, 'minutes');
        $this->assertSame('full', $this->runNow());
        $this->assertSame([['waiting' => 520], ['sent' => 20]], [$this->people($large), $this->people($own)]);
    }

    public function test_nothing_is_tried_after_two_days(): void
    {
        $this->smtp('silent');
        $f = $this->forward(2);
        $this->pass(49, 'hours');
        $this->runNow();
        $this->assertSame(['failed' => 2], $this->people($f));
        $this->assertFileDoesNotExist($this->dir.'/connections');
        $this->assertFalse(Outbox::anyWork(), 'looked at today');
        $this->pass(31, 'days');
        Cache::forget(Outbox::key('tidied'));
        $this->assertTrue(Outbox::anyWork(), 'the scheduler comes also when nothing waits');
        $this->artisan('forwards:send')->assertSuccessful();
        $this->assertSame([], Storage::disk('local')->files('forwards'), 'let go after a month');
        $this->assertSame(1, Forward::count(), 'the record stays');
    }

    public function test_the_copy_in_the_sent_folder_never_sends_again_and_is_put_once(): void
    {
        $this->mailbox->unreachable = true;
        $f = $this->forward(2);
        $this->pass(1, 'minutes');
        $this->runNow();
        $this->assertSame([Forward::COPY_PENDING, 1], [$f->refresh()->copy, $f->copy_tries]);
        $this->mailbox->unreachable = false;
        $this->mailbox->loseAnswers = true;   // put there, and the answer lost
        $this->assertTrue(Outbox::anyWork());
        $this->pass(3, 'minutes');
        $this->runNow();
        $this->assertSame(Forward::COPY_PENDING, $f->refresh()->copy);
        $this->mailbox->loseAnswers = false;
        $this->pass(10, 'minutes');
        $this->runNow();
        $this->assertSame(Forward::COPY_DONE, $f->refresh()->copy);
        $this->assertCount(1, $this->mailbox->appended);
        $this->assertCount(1, $this->envelopes());
        $this->assertFalse(Outbox::anyWork());

        // no such folder: given up in the end, and said
        $this->setting(SentCopies::SETTING, 'INBOX.Nowhere');
        $g = $this->forward(['q@sch.test']);
        for ($i = 0; $i < 10; $i++) {
            $this->pass(13, 'hours');
            $this->runNow();
        }
        $this->assertSame(['sent' => 1], $this->people($g));
        $this->assertSame(Forward::COPY_FAILED, $g->refresh()->copy);
        Livewire::actingAs($this->who)->test(ForwardsPage::class)->assertSee('δεν μπήκε αντίγραφο στα απεσταλμένα');
        $this->assertSame([], Storage::disk('local')->files('forwards'));
    }

    public function test_the_sent_folder_is_found_by_its_mark_or_its_name(): void
    {
        $folder = fn (string $path, array $flags = []) => ['path' => $path, 'delimiter' => '.', 'flags' => $flags];
        $this->assertSame('INBOX.x', SentCopies::find([$folder('INBOX'), $folder('INBOX.Sent'), $folder('INBOX.x', ['\\Sent'])]));
        $this->assertSame('INBOX.Sent', SentCopies::find([$folder('INBOX.sentinel'), $folder('INBOX.Sent')]));
        $this->assertSame('INBOX.'.mb_convert_encoding('Απεσταλμένα', 'UTF7-IMAP', 'UTF-8'), SentCopies::find([$folder('INBOX.'.mb_convert_encoding('Απεσταλμένα', 'UTF7-IMAP', 'UTF-8'))]));
        $this->assertNull(SentCopies::find([$folder('INBOX'), $folder('INBOX.Sent', ['\\NoSelect'])]));
    }

    public function test_html_keeps_its_pictures_and_says_who_sent_it(): void
    {
        $raw = "From: a@example.gov.test\r\nSubject: x\r\nMessage-ID: <h@example.gov.test>\r\nMIME-Version: 1.0\r\nContent-Type: multipart/related; boundary=\"b\"\r\n\r\n"
            ."--b\r\nContent-Type: text/html; charset=iso-8859-7\r\n\r\n<html><head><meta charset=\"iso-8859-7\"></head><body class=\"m\"><p>".mb_convert_encoding('Γεια', 'ISO-8859-7', 'UTF-8')."</p><img src=\"cid:logo\"></body></html>\r\n"
            ."--b\r\nContent-Type: image/png; name=\"logo.png\"\r\nContent-ID: <logo>\r\nContent-Disposition: inline; filename=\"logo.png\"\r\nContent-Transfer-Encoding: base64\r\n\r\niVBORw0KGgo=\r\n--b--\r\n";
        $f = Outbox::add($this->who, $raw, 'x', [['address' => 'a@sch.test']], ['note' => '<b>σημείωμα</b>']);
        $this->pass(1, 'minutes');
        $this->runNow();
        $mail = MailParser::parse((string) file_get_contents($this->dir.'/text'));
        $html = (string) MailContent::html($mail);
        $this->assertStringContainsString('Γεια', $html);
        $this->assertStringContainsString('<b>Από:</b> a@example.gov.test', $html);
        $this->assertStringContainsString('&lt;b&gt;σημείωμα', $html);
        $this->assertStringNotContainsString('iso-8859-7', $html);
        $this->assertSame(1, preg_match('/cid:(\S+?)"/', $html, $m));
        $this->assertSame($m[1], trim((string) $mail->getAttachmentPart(0)->getContentId(), '<>'));
        $this->assertStringNotContainsString('cid:logo', $html);
        $this->assertSame(['sent' => 1], $this->people($f));
    }

    public function test_the_page_is_for_those_who_forward_and_only_while_it_is_on(): void
    {
        $f = $this->forward(2);
        foreach (['admin', 'manager'] as $role) {
            $this->actingAs($this->$role())->get('/forwards')->assertOk()->assertSee('10040/15-06-2026')->assertSee('Αναίρεση');
            $this->get('/home/list')->assertSee('/forwards"', false);
        }
        foreach (['assigner', 'writer', 'reader'] as $role) {
            Livewire::actingAs($this->$role())->test(ForwardsPage::class)->assertForbidden();
            $this->actingAs($this->$role())->get('/home/list')->assertDontSee('/forwards"', false);
        }
        $page = Livewire::actingAs($this->admin())->test(ForwardsPage::class);
        $this->setting(ContactsMode::SETTING, ContactsMode::CONTACTS);
        $page->call('cancel', $f->id)->assertNotFound();
        Livewire::actingAs($this->admin())->test(ForwardsPage::class)->assertNotFound();
        $this->actingAs($this->admin())->get('/home/list')->assertDontSee('/forwards"', false);
        $this->assertSame(['waiting' => 2], $this->people($f));
    }

    public function test_turned_off_with_forwards_waiting_the_administrator_decides(): void
    {
        $f = $this->forward(2);
        $page = Livewire::withQueryParams(['section' => 'contacts'])->actingAs($this->admin())->test(SettingsPage::class)->set('values.'.ContactsMode::SETTING, ContactsMode::CONTACTS)->call('save')
            ->assertSet('forwardsLeft', ['forwards' => 1, 'recipients' => 2])->assertSee('Περιμένει να σταλεί μία προώθηση');
        $this->assertTrue(ContactsMode::forwarding(), 'not before the answer');
        $page->call('turnForwardingOff', false);
        $this->assertFalse(ContactsMode::forwarding());
        Livewire::actingAs($this->admin())->test(ForwardsStatus::class)->assertSee('παραλήπτες');
        $this->pass(1, 'minutes');
        $this->runNow();
        $this->assertSame(['sent' => 2], $this->people($f), 'let go');
        $this->assertSame(0, Outbox::retry($f->id));

        $this->setting(ContactsMode::SETTING, ContactsMode::FORWARDING);
        $g = $this->forward(3);
        Livewire::withQueryParams(['section' => 'contacts'])->actingAs($this->admin())->test(SettingsPage::class)->set('values.'.ContactsMode::SETTING, '0')->call('turnForwardingOff', true)
            ->assertSet('forwardsLeft', null)->call('save')->call('turnForwardingOff', true);
        $this->assertSame([false, ['cancelled' => 3]], [ContactsMode::forwarding(), $this->people($g)]);
        Livewire::actingAs($this->manager())->test(ForwardsStatus::class)->assertForbidden();
    }

    public function test_the_scheduler_runs_it_only_when_there_is_work_and_the_old_version_never(): void
    {
        $this->artisan('forwards:send')->expectsOutput('forwards:send: none')->assertSuccessful();
        $this->assertFalse(Outbox::anyWork());
        $f = $this->forward(1);
        $this->assertTrue(Outbox::anyWork());
        $path = $this->dir.'/x.sql';
        $this->assertSame(1, app(\App\Services\Legacy\LegacyExporter::class)->export($path)['notes']['forwards_waiting']);
        $this->pass(1, 'minutes');
        $this->artisan('forwards:send')->assertSuccessful();
        $this->assertSame(['check' => 1], $this->people($f));
        $this->assertSame([], $this->envelopes());
    }
}

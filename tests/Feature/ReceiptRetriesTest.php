<?php

namespace Tests\Feature;

use App\Livewire\ProtocolForm;
use App\Livewire\ReceiptRetriesStatus;
use App\Livewire\SettingsPage;
use App\Models\Protocol;
use App\Models\ReceiptRetry;
use App\Services\Mail\ReceiptRetries;
use App\Services\Protocols\ProtocolTrash;
use App\Services\Protocols\ProtocolWriter;
use App\Support\SchedulerHeartbeat;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

/** R5zl: receipts that were not sent, sent later by the scheduler; with a real SMTP conversation (tests/Support/smtp-server.php) */
class ReceiptRetriesTest extends FeatureTestCase
{
    private string $dir;

    /** @var resource */
    private $server;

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
        config(['mail.mailers.smtp' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => (int) file_get_contents($this->dir.'/port'), 'timeout' => 1], 'mail.default' => 'smtp']);
        Mail::purge('smtp');
        $this->setting('receiptRetry', '1');
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-06-15 10:00:00', config('app.timezone')));
        SchedulerHeartbeat::beat();
    }

    protected function tearDown(): void
    {
        proc_terminate($this->server, 9);
        proc_close($this->server);
        array_map('unlink', glob($this->dir.'/*'));
        rmdir($this->dir);
        parent::tearDown();
    }

    private function smtp(string $mode): void
    {
        file_put_contents($this->dir.'/mode', $mode);
        Mail::purge('smtp');   // each in a conversation of its own
    }

    private function pass(int $n, string $unit): void
    {
        $this->travel($n)->{$unit}();
        SchedulerHeartbeat::beat();
        Cache::put(ReceiptRetries::key('here'), now()->getTimestamp());   // the scheduler came every minute of it
    }

    /** @return list<string> the recipients of the e-mails the server took */
    private function mails(): array
    {
        return is_file($this->dir.'/mails') ? file($this->dir.'/mails', FILE_IGNORE_NEW_LINES) : [];
    }

    private function connections(): int
    {
        return is_file($this->dir.'/connections') ? count(file($this->dir.'/connections')) : 0;
    }

    private function save(string $to = 'sender@example.test')
    {
        return $this->saveProtocol($this->writer(), ['protocolnum' => '', 'reply_to_email' => $to]);
    }

    private function sendWaiting(): string
    {
        return app(ReceiptRetries::class)->run();
    }

    public function test_an_outage_of_three_hours_from_beginning_to_end(): void
    {
        $this->smtp('silent');
        $first = $this->save('one@example.test');
        $this->assertSame([], $first->warnings);
        $this->assertStringContainsString('Θα σταλεί αυτόματα', implode(' ', $first->messages));
        $asked = $this->connections();
        $second = $this->save('two@example.test');
        $this->assertStringContainsString('Θα σταλεί αυτόματα', implode(' ', $second->messages));
        $this->assertSame($asked, $this->connections(), 'the second save does not wait for the silent server');
        $this->assertSame(2, ReceiptRetry::where('status', ReceiptRetry::PENDING)->count());

        Log::spy();
        for ($m = 0; $m < 180; $m += 15) {
            $this->pass(15, 'minutes');
            $this->assertSame('failed', $this->sendWaiting());
        }
        Log::shouldNotHaveReceived('error');
        $this->assertSame(2, ReceiptRetry::where('status', ReceiptRetry::PENDING)->where('attempts', 0)->count());
        $this->assertSame([], $this->mails());

        $this->smtp('ok');
        $this->pass(15, 'minutes');
        $this->assertSame('ok', $this->sendWaiting());
        $this->assertEqualsCanonicalizing(['one@example.test', 'two@example.test'], $this->mails());
        $this->assertSame('none', $this->sendWaiting());
        $p = $first->protocol->fresh();
        $this->assertStringContainsString(now()->format('d/m/Y H:i').':00 απόδειξη παραλαβής σε one@example.test', $p->paratiriseis, 'the time it was really sent');
        $this->assertSame(1, substr_count($p->paratiriseis, 'απόδειξη παραλαβής'));
    }

    public function test_off_by_default_it_is_a_warning_as_before(): void
    {
        $this->setting('receiptRetry', null);
        $this->smtp('silent');
        $result = $this->save();
        $this->assertStringContainsString('Μη δυνατή αποστολή βεβαίωσης καταχώρισης με email σε sender@example.test', implode(' ', $result->warnings));
        $this->assertSame(0, ReceiptRetry::count());
        $this->assertFalse(ReceiptRetries::holding());
    }

    /** what must never happen: the same receipt twice because the server's answer was lost */
    public function test_an_email_that_may_have_been_sent_is_never_sent_again_by_itself(): void
    {
        $this->smtp('unsure');
        $result = $this->save();
        $this->assertStringContainsString('Δεν είναι βέβαιο αν στάλθηκε', implode(' ', $result->warnings));
        $this->assertSame(ReceiptRetry::CHECK, ReceiptRetry::sole()->status);
        $this->smtp('ok');
        $this->pass(1, 'hours');
        $this->assertSame('none', $this->sendWaiting());
        $this->assertCount(1, $this->mails());

        // the same from the scheduler
        $this->smtp('silent');
        $this->save('two@example.test');
        $this->smtp('unsure');
        $this->pass(1, 'hours');
        $this->sendWaiting();
        $this->smtp('ok');
        $this->pass(1, 'hours');
        $this->sendWaiting();
        $this->assertSame(['sender@example.test', 'two@example.test'], $this->mails());
        $this->assertSame(2, ReceiptRetry::where('status', ReceiptRetry::CHECK)->count());

        // a person decides
        Livewire::actingAs($this->admin())->test(ReceiptRetriesStatus::class)->assertSee('Δεν είναι βέβαιο αν στάλθηκε')
            ->call('retry', ReceiptRetry::where('to_address', 'two@example.test')->value('id'));
        $this->assertSame('ok', $this->sendWaiting());
        $this->assertCount(3, $this->mails());
    }

    public function test_a_process_that_ended_while_sending_is_left_to_a_person(): void
    {
        $this->smtp('silent');
        $this->save();
        ReceiptRetry::query()->update(['status' => ReceiptRetry::SENDING, 'next_try_at' => now()]);
        $this->smtp('ok');
        $this->pass(1, 'hours');
        $this->sendWaiting();
        $this->assertSame(ReceiptRetry::CHECK, ReceiptRetry::sole()->status);
        $this->assertSame([], $this->mails());
    }

    public function test_a_wrong_address_or_a_refused_email_is_not_tried_again(): void
    {
        foreach (['refuse', 'spam'] as $mode) {
            $this->smtp($mode);
            $result = $this->save("$mode@example.test");
            $this->assertStringContainsString('Μη δυνατή αποστολή', implode(' ', $result->warnings), $mode);
        }
        $this->assertSame(0, ReceiptRetry::count());

        $this->smtp('silent');
        $this->save('wrong@example.test');
        $this->smtp('refuse');
        $this->pass(1, 'hours');
        $this->assertSame('failed', $this->sendWaiting(), 'the third refusal in a row: everybody stops');
        $this->assertSame(ReceiptRetry::FAILED, ReceiptRetry::sole()->status);
        $this->assertStringContainsString('no such user', ReceiptRetry::sole()->error);
    }

    /** asking again and again is what would mark the office as a sender of spam */
    public function test_a_limit_or_a_refused_login_stops_everything_for_hours(): void
    {
        foreach (['login', 'policy', 'limit', 'rate'] as $mode) {
            ReceiptRetry::query()->delete();
            ReceiptRetries::askNow();
            $this->smtp($mode);
            $this->save("$mode@example.test");
            $this->assertTrue(ReceiptRetries::holding(), $mode);
            $before = $this->connections();
            for ($i = 0; $i < 3; $i++) {
                $this->save("$mode$i@example.test");
            }
            for ($m = 0; $m < 24 * 12; $m++) {   // a day, every five minutes
                $this->pass(5, 'minutes');
                $this->sendWaiting();
            }
            $this->assertLessThanOrEqual(6, $this->connections() - $before, "$mode: a handful of tries in a whole day");
            $this->assertGreaterThanOrEqual(2, ReceiptRetry::where('status', ReceiptRetry::PENDING)->count(), $mode);
        }
        Livewire::actingAs($this->admin())->test(ReceiptRetriesStatus::class)->assertSee('Για να μη θεωρηθεί');
        $waiting = ReceiptRetry::where('status', ReceiptRetry::PENDING)->count();
        $this->smtp('ok');
        for ($m = 0; $m < 20; $m++) {
            $this->pass(1, 'hours');
            $this->sendWaiting();
        }
        $this->assertCount($waiting, $this->mails());
        $this->assertCount($waiting, array_unique($this->mails()));
    }

    public function test_an_address_that_hangs_does_not_hold_back_the_others(): void
    {
        $this->smtp('silent');
        $this->save('one@example.test');
        $this->save('two@example.test');
        $this->smtp('hang-rcpt');
        $this->pass(1, 'hours');
        $this->assertSame('failed', $this->sendWaiting());
        $this->smtp('ok');
        $this->pass(1, 'hours');
        $this->sendWaiting();
        $this->assertSame('two@example.test', $this->mails()[0]);
        $this->assertCount(2, $this->mails());
    }

    public function test_a_restored_backup_does_not_send_again_what_was_sent(): void
    {
        $this->smtp('silent');
        $this->save();
        $backup = ReceiptRetry::sole()->getAttributes();
        $this->smtp('ok');
        $this->pass(1, 'hours');
        $this->sendWaiting();
        $this->assertCount(1, $this->mails());
        ReceiptRetry::query()->delete();
        ReceiptRetry::query()->insert($backup);
        $this->sendWaiting();
        $this->assertCount(1, $this->mails());
        $this->assertSame(ReceiptRetry::CHECK, ReceiptRetry::sole()->status);
    }

    public function test_nothing_is_sent_for_a_deleted_protocol_or_after_two_days(): void
    {
        $this->smtp('silent');
        $deleted = $this->save('one@example.test');
        $this->save('two@example.test');
        app(ProtocolTrash::class)->trash($this->admin(), $deleted->protocol);
        ReceiptRetry::where('to_address', 'two@example.test')->update(['expires_at' => now()->addMinute()]);
        $this->smtp('ok');
        $this->pass(1, 'hours');
        $this->sendWaiting();
        $this->assertSame([], $this->mails());
        $this->assertSame(2, ReceiptRetry::where('status', ReceiptRetry::FAILED)->count());
        Livewire::actingAs($this->admin())->test(ReceiptRetriesStatus::class)->assertSee('Το πρωτόκολλο διαγράφηκε')->assertSee('Δεν στάλθηκε μέσα σε 48 ώρες');
    }

    public function test_the_button_and_the_waiting_receipt_send_it_once(): void
    {
        $this->smtp('silent');
        $p = $this->save()->protocol;
        $form = Livewire::actingAs($this->writer())->test(ProtocolForm::class, ['protocol' => $p->fresh()])->assertSee('θα σταλεί αυτόματα μόλις απαντήσει');
        $form->set('receiptEmail', 'sender@example.test')->call('sendReceipt')->assertDispatched('toast', type: 'info')->assertSet('receiptEmail', '');
        $this->assertSame(1, ReceiptRetry::count(), 'one waits for each address');
        $this->assertStringNotContainsString('απόδειξη', (string) $form->get('form.paratiriseis'));

        $this->smtp('ok');
        $this->pass(ReceiptRetries::RETRY[0] + 3, 'minutes');
        $form->set('receiptEmail', 'sender@example.test')->call('sendReceipt')->assertDispatched('toast', type: 'success')->assertDontSee('θα σταλεί αυτόματα μόλις απαντήσει');
        $this->pass(1, 'hours');
        $this->assertSame('none', $this->sendWaiting());
        $this->assertCount(1, $this->mails());
    }

    public function test_turned_off_what_waits_is_sent_unless_an_administrator_says_no(): void
    {
        $this->smtp('silent');
        $this->save('one@example.test');
        $this->save('two@example.test');
        $this->setting('receiptRetry', '0');
        Livewire::actingAs($this->admin())->test(ReceiptRetriesStatus::class)->assertSee('two@example.test')
            ->call('close', ReceiptRetry::where('to_address', 'two@example.test')->value('id'))->assertDontSee('two@example.test');
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'receipts:retry'));
        $this->assertTrue($event->filtersPass($this->app));
        $this->smtp('ok');
        $this->pass(1, 'hours');
        $this->artisan('receipts:retry')->assertSuccessful();
        $this->assertSame(['one@example.test'], $this->mails());
        $this->assertFalse($event->filtersPass($this->app));
    }

    public function test_slowly_and_not_during_a_restore(): void
    {
        $p = Protocol::factory()->number(1)->create();
        $all = ReceiptRetries::PER_HOUR + 5;
        for ($i = 0; $i < $all; $i++) {
            ReceiptRetries::add($p, "n$i@example.test", null, $this->writer());
        }
        $this->app->maintenanceMode()->activate([]);
        try {
            $this->assertSame('stopped', $this->sendWaiting());
        } finally {
            $this->app->maintenanceMode()->deactivate();
        }
        $this->sendWaiting();
        $this->assertCount(ReceiptRetries::PER_RUN, $this->mails());
        for ($m = 0; $m < 55; $m++) {
            $this->pass(1, 'minutes');
            $this->sendWaiting();
        }
        $this->assertCount(ReceiptRetries::PER_HOUR, $this->mails());
        for ($m = 0; $m < 20; $m++) {
            $this->pass(1, 'minutes');
            $this->sendWaiting();
        }
        $this->assertCount($all, $this->mails());
        $this->assertCount($all, array_unique($this->mails()));
    }

    /** review: the button, while the same receipt waits and the server takes the e-mail without confirming it */
    public function test_the_button_takes_the_waiting_receipt_with_it(): void
    {
        $this->smtp('silent');
        $p = $this->save()->protocol;
        $this->setting('receiptRetry', '0');   // what waits is looked after whatever the setting is
        $this->smtp('unsure');
        $this->pass(1, 'hours');
        $form = Livewire::actingAs($this->writer())->test(ProtocolForm::class, ['protocol' => $p->fresh()]);
        $form->set('receiptEmail', 'sender@example.test')->call('sendReceipt')->assertDispatched('toast', type: 'error');
        $this->assertSame(ReceiptRetry::CHECK, ReceiptRetry::sole()->status);
        $this->smtp('ok');
        $this->pass(1, 'hours');
        $this->sendWaiting();
        $this->assertCount(1, $this->mails());

        // a person sends it again, knowingly: the first press asks
        $form->set('receiptEmail', 'sender@example.test')->call('sendReceipt')->assertDispatched('toast', type: 'error');
        $this->assertCount(1, $this->mails());
        $form->call('sendReceipt')->assertDispatched('toast', type: 'success');
        $this->assertSame(ReceiptRetry::CLOSED, ReceiptRetry::sole()->status);
    }

    public function test_the_button_while_the_scheduler_sends_it_does_not_send_it_too(): void
    {
        $this->smtp('silent');
        $p = $this->save()->protocol;
        ReceiptRetry::query()->update(['status' => ReceiptRetry::SENDING, 'next_try_at' => now()]);
        $this->smtp('ok');
        Cache::flush();
        SchedulerHeartbeat::beat();
        Livewire::actingAs($this->writer())->test(ProtocolForm::class, ['protocol' => $p->fresh()])->set('receiptEmail', 'SENDER@example.test')
            ->call('sendReceipt')->assertDispatched('toast', type: 'info');
        $this->assertSame([], $this->mails());
    }

    public function test_a_server_that_never_confirms_costs_one_receipt_not_all(): void
    {
        $this->smtp('silent');
        for ($i = 0; $i < 4; $i++) {
            $this->save("n$i@example.test");
        }
        $this->smtp('unsure');
        $this->pass(1, 'hours');
        $this->assertSame('failed', $this->sendWaiting());
        $this->assertSame('wait', $this->sendWaiting());
        $this->assertSame(1, ReceiptRetry::where('status', ReceiptRetry::CHECK)->count());
        $this->assertSame(3, ReceiptRetry::where('status', ReceiptRetry::PENDING)->count());
    }

    public function test_refused_for_now_is_tried_twice_more_and_then_left_to_a_person(): void
    {
        $this->smtp('later');
        $this->assertSame([], $this->save()->warnings);
        $before = $this->connections();
        for ($h = 0; $h < 40; $h++) {
            $this->pass(1, 'hours');
            $this->sendWaiting();
        }
        $this->assertSame(2, $this->connections() - $before);
        $this->assertSame(ReceiptRetry::FAILED, ReceiptRetry::sole()->status);
    }

    /** a receipt the server calls spam is never given to it again, and everybody stops for a while */
    public function test_a_receipt_refused_as_spam_is_offered_once(): void
    {
        $this->smtp('silent');
        $this->save();
        $this->smtp('spam');
        for ($h = 0; $h < 40; $h++) {
            $this->pass(1, 'hours');
            $this->sendWaiting();
        }
        $this->assertCount(1, file($this->dir.'/refused'));
        $this->assertSame(ReceiptRetry::FAILED, ReceiptRetry::sole()->status);
    }

    /** two people, or two tabs, for the same protocol and address: the second sends nothing and queues nothing */
    public function test_one_at_a_time_for_a_protocol_and_address(): void
    {
        $p = Protocol::factory()->number(1)->create();
        config(['database.connections.other' => config('database.connections.'.config('database.default'))]);
        $name = 'receipt:'.sha1(ReceiptRetries::key('lock').$p->id.':'.sha1('sender@example.test'));
        $this->assertSame(1, (int) \DB::connection('other')->selectOne('SELECT GET_LOCK(?, 0) AS got', [$name])->got);
        $result = app(ProtocolWriter::class)->emailReceipt($this->writer(), $p, 'Sender@example.test');
        $this->assertStringContainsString('στέλνεται αυτή τη στιγμή', (string) $result->receiptLater);
        $this->assertSame([[], 0], [$this->mails(), ReceiptRetry::count()]);
        \DB::connection('other')->disconnect();
        app(ProtocolWriter::class)->emailReceipt($this->writer(), $p, 'sender@example.test');
        $this->assertCount(1, $this->mails());
    }

    /** the whole computer put back to an older state (database and cache together), or a server that was off */
    public function test_nothing_is_sent_by_itself_after_nobody_was_here(): void
    {
        $this->smtp('silent');
        $this->save();
        $this->smtp('ok');
        $this->travel(5)->hours();
        SchedulerHeartbeat::beat();
        $this->sendWaiting();
        $this->assertSame([], $this->mails());
        $this->assertSame(ReceiptRetry::CHECK, ReceiptRetry::sole()->status);
        // a receipt that begins to wait after a quiet time is not mistaken for that
        $this->smtp('silent');
        ReceiptRetries::askNow();
        $this->save('two@example.test');
        $this->smtp('ok');
        $this->travel(ReceiptRetries::RETRY[0] + 1)->minutes();
        SchedulerHeartbeat::beat();
        $this->sendWaiting();
        $this->assertSame(['two@example.test'], $this->mails());
    }

    /** to the old version, where they may be sent by hand, and back */
    public function test_after_the_old_version_a_person_decides(): void
    {
        $this->smtp('silent');
        $this->save();
        $path = storage_path('framework/testing/r5zl-export.sql');
        @mkdir(dirname($path), 0777, true);
        $this->assertSame(1, app(\App\Services\Legacy\LegacyExporter::class)->export($path)['notes']['receipts_waiting']);
        @unlink($path);
        $this->smtp('ok');
        $this->pass(1, 'hours');
        $this->sendWaiting();
        $this->assertSame([], $this->mails());
        $this->assertSame(ReceiptRetry::CHECK, ReceiptRetry::sole()->status);
    }

    /** the application sent it while the user's own save was under way */
    public function test_a_save_that_ends_after_the_application_sent_it_asks_too(): void
    {
        $this->smtp('silent');
        $p = $this->save()->protocol;
        $form = Livewire::actingAs($this->admin())->test(ProtocolForm::class, ['protocol' => $p->fresh()])->set('receiptEmail', 'sender@example.test');
        $this->smtp('ok');
        $this->pass(1, 'hours');
        $this->sendWaiting();
        $form->set('form.thema', 'Άλλο θέμα')->call('saveAndSendReceipt');
        $this->assertCount(1, $this->mails());
    }

    public function test_without_the_scheduler_nothing_is_promised(): void
    {
        $this->travel(1)->hours();   // no beat
        $this->smtp('silent');
        $result = $this->save();
        $this->assertStringContainsString('Μη δυνατή αποστολή', implode(' ', $result->warnings));
        $this->assertSame(0, ReceiptRetry::count());
        $this->assertFalse(ReceiptRetries::holding());
    }

    public function test_a_restored_backup_does_not_send_what_was_sent_with_the_button_or_cancelled(): void
    {
        $this->smtp('silent');
        $p = $this->save('one@example.test')->protocol;
        $this->save('two@example.test');
        $backup = ReceiptRetry::query()->get()->map->getAttributes()->all();
        ReceiptRetries::close(ReceiptRetry::where('to_address', 'two@example.test')->value('id'));
        $this->smtp('ok');
        $this->pass(1, 'hours');
        app(ProtocolWriter::class)->emailReceipt($this->writer(), $p->fresh(), 'one@example.test');
        $this->assertCount(1, $this->mails());
        ReceiptRetry::query()->delete();
        ReceiptRetry::query()->insert($backup);
        $this->sendWaiting();
        $this->assertCount(1, $this->mails());
        $this->assertSame(2, ReceiptRetry::where('status', ReceiptRetry::CHECK)->count());
    }

    public function test_who_was_told_it_would_be_sent_learns_that_it_was_not(): void
    {
        $this->setting('defaultImapEmail', 'default');
        $this->setting('inboxPreload', '0');
        \Tests\Support\FakeMailbox::install($this->app);
        $anna = $this->writer();
        $this->smtp('silent');
        $p = $this->saveProtocol($anna, ['protocolnum' => '', 'reply_to_email' => 'wrong@example.test'])->protocol;
        $this->smtp('refuse');
        $this->pass(1, 'hours');
        $this->sendWaiting();
        $this->assertNull(ReceiptRetries::state()['failing_since'], 'it answered');
        $page = fn ($user) => Livewire::actingAs($user)->test(\App\Livewire\EmailInbox::class);
        $page($anna)->assertSee('wrong@example.test');
        $page($this->admin())->assertSee('wrong@example.test');
        $page($this->writer())->assertDontSee('wrong@example.test');
        Livewire::actingAs($anna)->test(ProtocolForm::class, ['protocol' => $p->fresh()])->assertSee('δεν στάλθηκε.');
    }

    /**
     * Owner (2026-12-12): «zero chance that a delayed receipt is sent multiple times». Whatever the server does with the
     * first delayed attempt, and whatever is lost afterwards, it takes the e-mail's text at most once without a person.
     */
    public function test_zero_chance_of_a_second_one(): void
    {
        $lose = [
            'nothing' => fn () => null,
            'the cache' => fn () => Cache::flush(),
            'the database of after' => fn (array $rows) => [ReceiptRetry::query()->delete(), ReceiptRetry::query()->insert($rows)],
            'both' => fn (array $rows) => [ReceiptRetry::query()->delete(), ReceiptRetry::query()->insert($rows), Cache::flush()],
        ];
        foreach (['ok', 'unsure', 'data-later', 'spam'] as $mode) {
            foreach ($lose as $what => $how) {
                ReceiptRetry::query()->delete();
                ReceiptRetries::askNow();
                @unlink($this->dir.'/mails');
                $this->smtp('silent');
                $this->save();
                $rows = ReceiptRetry::query()->get()->map->getAttributes()->all();
                $this->smtp($mode);
                $this->pass(1, 'hours');
                $this->sendWaiting();
                $how($rows);
                $this->smtp('ok');
                for ($h = 0; $h < 60; $h += 4) {
                    $this->pass(4, 'hours');
                    $this->sendWaiting();
                }
                $this->assertCount($mode === 'spam' ? 0 : 1, $this->mails(), "$mode, then lost: $what");
                $this->assertSame(0, ReceiptRetry::whereIn('status', ReceiptRetry::WAITING)->count());
            }
        }
    }

    /** a database copied to another computer, or a cache cleared while one waits: not sure, so not sent */
    public function test_without_its_permit_nothing_is_sent(): void
    {
        $this->smtp('silent');
        $this->save();
        Cache::flush();
        $this->smtp('ok');
        $this->pass(1, 'hours');
        $this->sendWaiting();
        $this->assertSame([], $this->mails());
        $this->assertSame(ReceiptRetry::CHECK, ReceiptRetry::sole()->status);
        $this->assertSame('none', $this->sendWaiting());
    }

    public function test_two_schedulers_at_once_send_it_once(): void
    {
        $this->smtp('silent');
        $this->save();
        $row = ReceiptRetry::sole();
        $this->smtp('ok');
        $this->pass(1, 'hours');
        $this->sendWaiting();
        ReceiptRetry::query()->update(['status' => ReceiptRetry::PENDING, 'open_key' => $row->open_key]);   // as if the other had read it before
        $this->sendWaiting();
        $this->assertCount(1, $this->mails());
        $this->assertSame(['<receipt.'.$row->token.'@'.substr(strrchr((string) config('mail.from.address'), '@'), 1).'>'], file($this->dir.'/ids', FILE_IGNORE_NEW_LINES));
    }

    /** a page opened before the application sent it */
    public function test_a_user_is_asked_before_a_second_one(): void
    {
        $this->smtp('silent');
        $p = $this->save()->protocol;
        $form = Livewire::actingAs($this->writer())->test(ProtocolForm::class, ['protocol' => $p->fresh()])->set('receiptEmail', 'sender@example.test');
        $this->smtp('ok');
        $this->pass(1, 'hours');
        $this->sendWaiting();
        $form->call('sendReceipt')->assertDispatched('toast', type: 'error');
        $this->assertCount(1, $this->mails());
        $form->call('sendReceipt')->assertDispatched('toast', type: 'success');
        $this->assertCount(2, $this->mails(), 'the second press is their decision');
    }

    public function test_send_again_works_the_next_day_and_closes_the_older_ones(): void
    {
        $p = $this->save('other@example.test')->protocol;
        foreach ([ReceiptRetry::CHECK, ReceiptRetry::FAILED] as $status) {
            ReceiptRetries::add($p, 'sender@example.test', null, null, $status);
        }
        $this->travel(20)->hours();   // nothing waited: the scheduler had nothing to come for
        SchedulerHeartbeat::beat();
        [$old, $id] = ReceiptRetry::orderBy('id')->pluck('id')->all();
        Livewire::actingAs($this->admin())->test(ReceiptRetriesStatus::class)->call('retry', $id);
        $this->travel(1)->minutes();
        SchedulerHeartbeat::beat();
        $this->sendWaiting();
        $this->assertSame(['other@example.test', 'sender@example.test'], $this->mails());
        $this->assertFalse(ReceiptRetries::retry($old), 'it has its receipt');
        $this->assertCount(0, ReceiptRetries::open());
    }

    public function test_two_administrators_sending_again_at_once_for_the_same_address_leave_one_waiting(): void
    {
        // Z54 (Codex review R08): two rows for the same protocol and address, «Αποστολή ξανά» on each at the same moment;
        // both passed the check for one waiting, and the second save met the unique open_key: an error page
        $p = $this->save('other@example.test')->protocol;
        foreach ([ReceiptRetry::CHECK, ReceiptRetry::FAILED] as $status) {
            ReceiptRetries::add($p, 'sender@example.test', null, null, $status);
        }
        $this->travel(20)->hours();
        SchedulerHeartbeat::beat();
        [$first, $second] = ReceiptRetry::orderBy('id')->pluck('id')->all();
        $permits = [];
        $raced = false;
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Cache\Events\KeyWritten::class, function ($e) use (&$permits, &$raced, $first) {
            if (! str_starts_with($e->key, 'receipt-permit:')) {
                return;
            }
            $permits[] = $e->key;
            if (! $raced) {
                $raced = true;   // the other administrator's press commits between this one's check and its save
                $this->assertTrue(ReceiptRetries::retry($first));
            }
        });

        $this->assertTrue(ReceiptRetries::retry($second), 'no error: the other one waits');

        $this->assertSame([ReceiptRetry::PENDING, ReceiptRetry::CLOSED],
            [ReceiptRetry::find($first)->status, ReceiptRetry::find($second)->status]);
        $this->assertCount(2, $permits);
        $kept = array_values(array_filter($permits, fn ($key) => Cache::has($key)));
        $this->assertSame(['receipt-permit:'.ReceiptRetry::find($first)->token], $kept, 'the permit not used is taken back');
        $this->travel(1)->minutes();
        SchedulerHeartbeat::beat();
        $this->sendWaiting();
        $this->assertSame(['other@example.test', 'sender@example.test'], $this->mails(), 'sent once');
    }

    public function test_with_unsaved_changes_the_second_press_sends_it(): void
    {
        $this->smtp('silent');
        $p = $this->save()->protocol;
        $this->smtp('ok');
        $this->pass(1, 'hours');
        $this->sendWaiting();
        $form = Livewire::actingAs($this->admin())->test(ProtocolForm::class, ['protocol' => $p->fresh()])
            ->set('receiptEmail', 'sender@example.test')->set('form.thema', 'Άλλο θέμα');
        $form->call('saveAndSendReceipt')->assertNoRedirect()->assertDispatched('toast', type: 'error');
        $this->assertCount(1, $this->mails());
        $form->call('saveAndSendReceipt')->assertRedirect();
        $this->assertCount(2, $this->mails());
        $this->assertSame('Άλλο θέμα', $p->fresh()->thema);
    }

    /** the scheduler stopped for good in the middle of a send: the button must not say «being sent» for ever */
    public function test_a_send_that_was_cut_off_does_not_block_the_button(): void
    {
        $this->smtp('silent');
        $p = $this->save()->protocol;
        ReceiptRetry::query()->update(['status' => ReceiptRetry::SENDING, 'next_try_at' => now()]);
        $this->smtp('ok');
        $this->travel(10)->minutes();   // no heartbeat
        $form = Livewire::actingAs($this->writer())->test(ProtocolForm::class, ['protocol' => $p->fresh()])->set('receiptEmail', 'sender@example.test');
        $form->call('sendReceipt')->assertDispatched('toast', type: 'error');
        $this->assertSame([], $this->mails());
        $form->call('sendReceipt')->assertDispatched('toast', type: 'success');
        $this->assertCount(1, $this->mails());
    }

    public function test_a_refused_login_is_known_also_when_the_connection_closes(): void
    {
        $of = function (string $said, string $message, int $code = 0): string {
            $e = $code > 0 ? new \Symfony\Component\Mailer\Exception\UnexpectedResponseException($message, $code) : new \Symfony\Component\Mailer\Exception\TransportException($message);
            $e->appendDebug($said);

            return \App\Services\Mail\SendFailure::of($e);
        };
        $this->assertSame('blocked', $of("[t] > AUTH PLAIN x\n[t] < 535 5.7.8 no\n[t] > RSET\n[t] > AUTH LOGIN\n", 'Unable to write bytes on the wire.'));
        $this->assertSame('blocked', $of("[t] < 550 Access denied\n", 'Expected response code "220" but got code "550".', 550));
        $this->assertSame('server', $of("[t] > AUTH PLAIN x\n", 'Connection to "x" timed out.'), 'silent, not refused');
        $this->assertSame('server', $of('', 'Connection could not be established'));
        $this->assertSame('unsure', $of("[t] > RCPT TO:<a>\n[t] < 250 ok\n[t] > DATA\n", 'Connection to "x" timed out.'));
    }

    /** Codex on #379: a backup restored after the application sent it, and a user's button before the scheduler's next run */
    public function test_after_a_restore_the_button_asks_and_a_failure_does_not_send_it_by_itself(): void
    {
        foreach (['ok', 'silent', 'later', 'login'] as $mode) {   // what the server does with the user's own attempt
            ReceiptRetry::query()->delete();
            ReceiptRetries::askNow();
            @unlink($this->dir.'/mails');
            $this->smtp('silent');
            $p = $this->save()->protocol;
            $backup = ReceiptRetry::query()->get()->map->getAttributes()->all();
            $this->smtp('ok');
            $this->pass(1, 'hours');
            $this->sendWaiting();
            $this->assertCount(1, $this->mails());
            ReceiptRetry::query()->delete();
            ReceiptRetry::query()->insert($backup);

            $this->smtp($mode);
            $form = Livewire::actingAs($this->writer())->test(ProtocolForm::class, ['protocol' => $p->fresh()])->set('receiptEmail', 'sender@example.test');
            $form->call('sendReceipt')->assertDispatched('toast', type: 'error');   // «μπορεί να έχει ήδη σταλεί»
            $this->assertSame(ReceiptRetry::CHECK, ReceiptRetry::sole()->status, $mode);
            $this->smtp('ok');
            for ($h = 0; $h < 30; $h++) {
                $this->pass(2, 'hours');
                $this->sendWaiting();
            }
            $this->assertCount(1, $this->mails(), "$mode: nobody pressed a second time");
        }
    }

    /** the same with the cache put back as well (an image of the whole computer) */
    public function test_after_a_whole_computer_was_put_back_the_button_asks(): void
    {
        $this->smtp('silent');
        $p = $this->save()->protocol;
        $this->smtp('ok');
        $this->travel(3)->hours();
        Livewire::actingAs($this->writer())->test(ProtocolForm::class, ['protocol' => $p->fresh()])->set('receiptEmail', 'sender@example.test')
            ->call('sendReceipt')->assertDispatched('toast', type: 'error');
        $this->assertSame([], $this->mails());
        $this->assertSame(ReceiptRetry::CHECK, ReceiptRetry::sole()->status);
    }

    public function test_the_administrator_is_told_what_to_expect(): void
    {
        $html = Livewire::actingAs($this->admin())->test(SettingsPage::class)->set('section', 'notifications')->html();
        foreach (['Αυτόματη αποστολή αργότερα', 'κλειστή από προεπιλογή', 'μόνο τις αποδείξεις παραλαβής', 'Στέλνεται μόνο ό,τι σίγουρα δεν στάλθηκε, και μία φορά'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
    }
}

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
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-14 10:00:00', config('app.timezone')));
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
            $this->travel(15)->minutes();
            $this->assertSame('failed', $this->sendWaiting());
        }
        Log::shouldNotHaveReceived('error');
        $this->assertSame(2, ReceiptRetry::where('status', ReceiptRetry::PENDING)->where('attempts', 0)->count());
        $this->assertSame([], $this->mails());

        $this->smtp('ok');
        $this->travel(15)->minutes();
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
        $this->travel(1)->hours();
        $this->assertSame('none', $this->sendWaiting());
        $this->assertCount(1, $this->mails());

        // the same from the scheduler
        $this->smtp('silent');
        $this->save('two@example.test');
        $this->smtp('unsure');
        $this->travel(1)->hours();
        $this->sendWaiting();
        $this->smtp('ok');
        $this->travel(1)->hours();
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
        $this->travel(1)->hours();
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
        $this->travel(1)->hours();
        $this->assertSame('ok', $this->sendWaiting());
        $this->assertSame(ReceiptRetry::FAILED, ReceiptRetry::sole()->status);
        $this->assertStringContainsString('no such user', ReceiptRetry::sole()->error);
    }

    /** the account's limit, or a refused login, is not the address's fault */
    public function test_a_limit_or_a_refused_login_waits_and_stops_the_run(): void
    {
        $this->smtp('login');
        $this->assertSame([], $this->save()->warnings);
        $this->assertTrue(ReceiptRetries::holding());
        for ($i = 0; $i < 5; $i++) {
            $this->save("n$i@example.test");
        }
        $this->smtp('policy');
        $this->travel(1)->hours();
        $before = $this->connections();
        $this->assertSame('failed', $this->sendWaiting());
        $this->assertLessThanOrEqual(ReceiptRetries::IN_A_ROW, $this->connections() - $before);
        $this->assertSame(6, ReceiptRetry::where('status', ReceiptRetry::PENDING)->count());
        $this->smtp('ok');
        for ($i = 0; $i < 4; $i++) {
            $this->travel(1)->hours();
            $this->sendWaiting();
        }
        $this->assertCount(6, array_unique($this->mails()));
        $this->assertCount(6, $this->mails());
    }

    public function test_an_address_that_hangs_does_not_hold_back_the_others(): void
    {
        $this->smtp('silent');
        $this->save('one@example.test');
        $this->save('two@example.test');
        $this->smtp('hang-rcpt');
        $this->travel(1)->hours();
        $this->assertSame('failed', $this->sendWaiting());
        $this->smtp('ok');
        $this->travel(1)->hours();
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
        $this->travel(1)->hours();
        $this->sendWaiting();
        $this->assertCount(1, $this->mails());
        ReceiptRetry::query()->delete();
        ReceiptRetry::query()->insert($backup);
        $this->assertSame('ok', $this->sendWaiting());
        $this->assertCount(1, $this->mails());
        $this->assertSame(ReceiptRetry::SENT, ReceiptRetry::sole()->status);
    }

    public function test_nothing_is_sent_for_a_deleted_protocol_or_after_two_days(): void
    {
        $this->smtp('silent');
        $deleted = $this->save('one@example.test');
        $this->save('two@example.test');
        app(ProtocolTrash::class)->trash($this->admin(), $deleted->protocol);
        ReceiptRetry::where('to_address', 'two@example.test')->update(['expires_at' => now()->addMinute()]);
        $this->smtp('ok');
        $this->travel(1)->hours();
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
        $this->travel(ReceiptRetries::RETRY[0] + 1)->minutes();
        $form->set('receiptEmail', 'sender@example.test')->call('sendReceipt')->assertDispatched('toast', type: 'success')->assertDontSee('θα σταλεί αυτόματα μόλις απαντήσει');
        $this->travel(1)->hours();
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
        $this->travel(1)->hours();
        $this->artisan('receipts:retry')->assertSuccessful();
        $this->assertSame(['one@example.test'], $this->mails());
        $this->assertFalse($event->filtersPass($this->app));
    }

    public function test_slowly_and_not_during_a_restore(): void
    {
        $p = Protocol::factory()->number(1)->create();
        for ($i = 0; $i < ReceiptRetries::PER_RUN + 3; $i++) {
            ReceiptRetries::add($p, "n$i@example.test", null, $this->writer());
        }
        $this->app->maintenanceMode()->activate([]);
        try {
            $this->assertSame('stopped', $this->sendWaiting());
        } finally {
            $this->app->maintenanceMode()->deactivate();
        }
        $this->assertSame('ok', $this->sendWaiting());
        $this->assertCount(ReceiptRetries::PER_RUN, $this->mails());
        ReceiptRetry::where('status', ReceiptRetry::SENT)->limit(1)->get()->each(function ($r) {   // the hour's limit is reached
            for ($i = 0; $i < ReceiptRetries::PER_HOUR; $i++) {
                ReceiptRetry::create(['token' => (string) \Illuminate\Support\Str::uuid()] + \Illuminate\Support\Arr::except($r->getAttributes(), ['id']));
            }
        });
        $this->sendWaiting();
        $this->assertCount(ReceiptRetries::PER_RUN, $this->mails());
        $this->travel(61)->minutes();
        $this->sendWaiting();
        $this->assertCount(ReceiptRetries::PER_RUN + 3, $this->mails());
    }

    public function test_the_administrator_is_told_what_to_expect(): void
    {
        $html = Livewire::actingAs($this->admin())->test(SettingsPage::class)->set('section', 'notifications')->html();
        foreach (['Αυτόματη αποστολή αργότερα', 'κλειστή από προεπιλογή', 'μόνο τις αποδείξεις παραλαβής', 'Στέλνεται ξανά μόνο ό,τι σίγουρα δεν στάλθηκε'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
    }
}

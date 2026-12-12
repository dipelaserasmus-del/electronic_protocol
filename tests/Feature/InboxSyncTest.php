<?php

namespace Tests\Feature;

use App\Livewire\EmailInbox;
use App\Livewire\InboxSyncStatus;
use App\Livewire\SettingsPage;
use App\Services\Mail\InboxCount;
use App\Services\Mail\InboxSync;
use App\Services\Mail\MailboxConnector;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\FakeMailbox;

/**
 * R5zj: the whole inbox downloaded in the background (InboxSync) and the page reading it without the mail server; off by
 * default, and then everything as before.
 */
class InboxSyncTest extends FeatureTestCase
{
    private FakeMailbox $mailbox;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-14 10:00', config('app.timezone')));   // a Monday, in the working hours
        foreach (['defaultImapEmail' => 'default', 'emailNumFetch' => 3, 'emailFetchOrderDesc' => 0, 'protocolValidate' => 0, 'inboxSeasonal' => '0', 'inboxPreload' => '1'] as $k => $v) {
            $this->setting($k, $v);
        }
        $this->mailbox = FakeMailbox::install($this->app);
        foreach (array_slice(glob(base_path('tests/fixtures/emails/synthetic/*.eml')), 0, 8) as $i => $file) {
            $this->mailbox->messages[$i + 1] = file_get_contents($file);
        }
    }

    protected function tearDown(): void
    {
        InboxSync::$freeSpace = null;
        parent::tearDown();
    }

    private function sync(): string
    {
        return app(InboxSync::class)->run();
    }

    private function inbox()
    {
        return Livewire::actingAs($this->writer())->test(EmailInbox::class);
    }

    private function down(): void
    {
        $this->mailbox->failWith = new \RuntimeException('connection timed out');
    }

    public function test_off_by_default_nothing_is_downloaded_and_the_page_asks_the_server(): void
    {
        $this->setting('inboxPreload', null);   // never chosen
        $this->assertFalse(InboxSync::enabled());
        $this->assertSame('off', $this->sync());
        $this->assertSame([], $this->mailbox->opened);
        $this->inbox()->assertSet('connecting', true)->call('connect')->assertSet('uids', [1, 2, 3]);
        $this->assertSame([], $this->mailbox->peeked, 'a page visit downloads as before');
    }

    public function test_everything_is_downloaded_once_newest_first_without_marking_it_read(): void
    {
        $this->assertSame('ok', $this->sync());
        $this->assertSame([8, 7, 6, 5, 4, 3, 2, 1], $this->mailbox->downloaded());
        $this->assertSame($this->mailbox->downloaded(), $this->mailbox->peeked);

        $this->assertSame('wait', $this->sync(), 'not every minute');
        $this->travel(InboxSync::EVERY)->minutes();
        $this->mailbox->messages[9] = $this->mailbox->messages[1];
        $this->assertSame('ok', $this->sync());
        $this->assertSame([9], array_slice($this->mailbox->downloaded(), 8), 'only the new one');
    }

    public function test_the_page_its_pages_and_the_badge_never_ask_a_server_that_is_down(): void
    {
        $this->sync();
        $this->down();
        $opened = count($this->mailbox->opened);

        $page = $this->inbox()->assertSet('connecting', false)->assertSet('uids', [1, 2, 3])->assertSet('total', 8)
            ->assertDontSee('id="inbox-connecting"', false)->assertDontSee('id="inbox-silent"', false);
        $page->call('gotoPage', 2)->assertSet('page', 2)->assertSet('uids', [4, 5, 6])->assertSet('failure', null);
        $page->call('nextPage')->assertSet('page', 3)->assertSet('uids', [7, 8]);
        $page->call('gotoPage', 9)->assertSet('page', 3);
        $this->assertSame(8, app(InboxCount::class)->check()['count']);
        $this->assertCount($opened, $this->mailbox->opened);

        // the next check finds out: the page says since when, and still works
        $this->travel(InboxSync::EVERY)->minutes();
        $this->assertSame('failed', $this->sync());
        $this->inbox()->assertSet('uids', [1, 2, 3])->assertSee('id="inbox-silent"', false)->assertSee('δεν απαντά από τις 10:02');
    }

    public function test_after_a_failed_refresh_the_pages_are_still_read_in_order(): void
    {
        $this->sync();
        $this->down();
        $page = $this->inbox()->call('refresh');
        $this->assertNotNull($page->get('failure'));
        $page->call('gotoPage', 2)->assertSet('page', 2)->assertSet('uids', [4, 5, 6])->assertSet('failure', null);
        $page->call('gotoPage', 3)->assertSet('page', 3)->assertSet('uids', [7, 8]);
    }

    public function test_a_failed_refresh_shows_what_was_downloaded_meanwhile(): void
    {
        $this->setting('emailNumFetch', 20);
        $this->sync();
        $page = $this->inbox();
        $this->mailbox->messages[9] = $this->mailbox->messages[1];
        $this->travel(InboxSync::EVERY)->minutes();
        $this->sync();
        $this->down();
        $page->call('refresh')->assertSet('uids', fn ($uids) => in_array(9, $uids, true))->assertSet('newest', 9);
        $this->assertNotNull($page->get('failure'), 'and says that the server did not answer');
    }

    public function test_a_server_lost_half_way_leaves_what_was_downloaded_and_the_page_says_what_is_missing(): void
    {
        $this->mailbox->beforeFetch = function (array $uids) {
            if ($uids === [5]) {
                throw new \RuntimeException('connection timed out');
            }
        };
        $this->assertSame('failed', $this->sync());
        $opened = count($this->mailbox->opened);
        $page = $this->inbox()->assertSet('uids', [])->assertSet('missing', 3)->assertSet('total', 8)->assertSee('3 email αυτής της σελίδας δεν έχουν');
        $page->call('gotoPage', 2)->assertSet('uids', [6])->assertSet('missing', 2);
        $page->call('gotoPage', 3)->assertSet('uids', [7, 8])->assertSet('missing', 0);
        $this->assertCount($opened, $this->mailbox->opened);

        $this->mailbox->beforeFetch = null;   // back: goes on with the rest only
        $this->travel(InboxSync::RETRY[0])->minutes();
        $this->assertSame('ok', $this->sync());
        $this->assertSame([8, 7, 6, 5, 4, 3, 2, 1], $this->mailbox->downloaded());
    }

    public function test_an_outage_is_logged_once_and_the_server_is_left_alone_for_longer(): void
    {
        $this->sync();
        $this->down();
        Log::spy();
        $tries = 0;
        for ($m = 0; $m < 180; $m++) {   // three hours, a run a minute
            $this->travel(1)->minutes();
            $tries += $this->sync() === 'failed' ? 1 : 0;
            $this->assertTrue(InboxSync::active(), "minute $m: the page still reads what was downloaded");
        }
        $this->assertLessThanOrEqual(19, $tries);
        $this->assertGreaterThanOrEqual(17, $tries);
        Log::shouldHaveReceived('warning')->once();
        Log::shouldNotHaveReceived('error');

        $this->mailbox->failWith = null;
        $this->travel(InboxSync::RETRY[1])->minutes();
        $this->assertSame('ok', $this->sync());
        Log::shouldHaveReceived('info')->once();
        $this->assertNull(InboxSync::state()['failing_since']);
    }

    public function test_without_the_scheduler_the_page_asks_the_server_as_before(): void
    {
        $this->sync();
        $this->travel(InboxSync::ALIVE_MINUTES + 1)->minutes();
        $this->inbox()->assertSet('connecting', true)->call('connect')->assertSet('connecting', false);
        $this->assertGreaterThan(1, count($this->mailbox->opened));
    }

    public function test_a_registered_email_leaves_everybodys_list_and_badge_at_once(): void
    {
        $this->sync();
        $this->inbox()->set('forms.2.files', [])->set('forms.2.fakelos', 'Φ.1')->call('register', 2, false)->assertHasNoErrors()
            ->assertDispatched('inbox-count', count: 7);
        $this->assertSame([1, 3, 4, 5, 6, 7, 8], InboxSync::snapshot()['all']);
        $this->inbox()->assertSet('uids', [1, 3, 4])->assertSet('total', 7);
    }

    public function test_a_failed_move_keeps_the_email_in_the_list_as_done(): void
    {
        $this->sync();
        $this->mailbox->refuseMoves = true;
        $this->inbox()->set('forms.2.files', [])->set('forms.2.fakelos', 'Φ.1')->call('register', 2, false);
        $this->assertContains(2, InboxSync::snapshot()['all']);
        $this->mailbox->refuseMoves = false;
        $page = $this->inbox()->assertSet('done.2.type', 'registered')->assertSee('παραμένει στα εισερχόμενα');
        $page->call('register', 2, false, true);
        $this->assertSame(1, \App\Models\Protocol::count(), 'never registered again');
        $page->call('markRead', 2)->assertHasNoErrors()->assertSee('μεταφέρθηκε τώρα στα αναγνωσμένα')->assertDontSee('παραμένει στα εισερχόμενα');
        $this->assertNotContains(2, InboxSync::snapshot()['all']);
    }

    /** the list is made when a long download starts: what a colleague registers meanwhile must not come back */
    public function test_an_email_registered_during_the_download_does_not_come_back(): void
    {
        $this->mailbox->beforeFetch = function (array $uids) {
            if ($uids === [4]) {
                unset($this->mailbox->messages[6]);
            }
        };
        $this->sync();
        $this->assertSame([1, 2, 3, 4, 5, 7, 8], InboxSync::snapshot()['all']);
    }

    public function test_another_folder_chosen_during_a_run_stops_it(): void
    {
        $this->mailbox->folders['INBOX.Σχολεία'] = [];
        $this->mailbox->beforeFetch = fn (array $uids) => $uids === [6] ? $this->setting('inboxFolder', 'INBOX.Σχολεία') : null;
        $this->assertSame('stopped', $this->sync());
        $this->assertSame([8, 7, 6], $this->mailbox->downloaded());
        $this->assertNull(InboxSync::snapshot(), 'nothing of the old folder under the new one');
    }

    public function test_it_stops_for_a_restore_and_for_a_full_disk(): void
    {
        $this->app->maintenanceMode()->activate([]);
        try {
            $this->assertSame('stopped', $this->sync());
        } finally {
            $this->app->maintenanceMode()->deactivate();
        }
        $this->assertSame([], $this->mailbox->opened);

        InboxSync::$freeSpace = fn () => 1024.0;
        $this->assertSame('stopped', $this->sync());
        $this->assertSame([], $this->mailbox->downloaded());
        Livewire::actingAs($this->admin())->test(InboxSyncStatus::class)->assertSee('δεν έχει αρκετό χώρο')->assertSee('8 δεν έχουν κατέβει ακόμη');
    }

    /** review of R5zj: the clean-up came after the downloads, so a full disk stayed full */
    public function test_on_a_full_disk_the_emails_that_left_still_make_room(): void
    {
        $this->assertSame('ok', $this->sync());
        $files = fn () => collect(Storage::allFiles('mail-cache'))->map(fn ($f) => (int) basename($f, '.eml'))->sort()->values()->all();
        $this->assertSame(range(1, 8), $files());
        unset($this->mailbox->messages[2]);
        $this->mailbox->messages[9] = $this->mailbox->messages[1];
        foreach (Storage::allFiles('mail-cache') as $f) {
            touch(Storage::path($f), time() - InboxSync::GRACE - 60);
        }
        InboxSync::$freeSpace = fn () => 1024.0;
        $this->travel(InboxSync::EVERY)->minutes();
        $this->assertSame('stopped', $this->sync());
        $this->assertSame([1, 3, 4, 5, 6, 7, 8], $files());
    }

    public function test_an_email_that_kills_the_process_twice_is_left_out_and_the_others_go_on(): void
    {
        $die = fn () => Cache::put(InboxSync::key('working'), 'test/INBOX 1001 8', 600);   // as left by a process that ended there
        $die();
        $this->sync();
        $this->assertContains(8, $this->mailbox->downloaded(), 'once: a restart of the container');

        Storage::deleteDirectory('mail-cache');
        $this->mailbox->fetches = [];
        $this->travel(InboxSync::EVERY)->minutes();
        Cache::put(InboxSync::key('ended-once'), 'test/INBOX 1001 8', 600);
        $die();
        $this->assertSame('ok', $this->sync());
        $this->assertSame([7, 6, 5, 4, 3, 2, 1], $this->mailbox->downloaded());
        Livewire::actingAs($this->admin())->test(InboxSyncStatus::class)->assertSee('παραλείπονται για δύο ώρες: 1');
    }

    public function test_a_server_without_uidvalidity_never_empties_what_was_downloaded(): void
    {
        $this->sync();
        $this->travel(InboxSync::EVERY)->minutes();
        $this->mailbox->validity = '0';
        $this->assertSame('failed', $this->sync());
        $this->assertCount(8, Storage::allFiles('mail-cache'));
        $this->assertSame('1001', InboxSync::snapshot()['uidValidity']);
    }

    public function test_a_folder_that_is_gone_is_said_by_the_page(): void
    {
        $this->sync();
        unset($this->mailbox->folders['INBOX']);
        $this->travel(InboxSync::EVERY)->minutes();
        $this->assertSame('failed', $this->sync());
        $this->assertFalse(InboxSync::active());
        $this->inbox()->call('connect')->assertSet('failureKind', 'folder');
    }

    public function test_outside_the_working_hours_it_checks_less_often(): void
    {
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-14 22:00', config('app.timezone')));
        $this->sync();
        $this->travel(InboxSync::EVERY)->minutes();
        $this->assertSame('wait', $this->sync());
        $this->travel(InboxSync::EVERY_QUIET)->minutes();
        $this->assertSame('ok', $this->sync());
        $this->setting('workDays', '');
        $this->travel(InboxSync::EVERY_QUIET)->minutes();
        $this->sync();
        $this->travel(InboxSync::EVERY)->minutes();
        $this->assertSame('ok', $this->sync(), 'no working days: the same all day');
    }

    /** the demo and the real-data copy share the cache folder: one's silent server must not hold back the other */
    public function test_its_mutex_and_state_belong_to_one_database(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'inbox:sync'));
        $this->assertSame(InboxSync::key('mutex'), $event->mutexName());
        $this->assertTrue($event->withoutOverlapping && $event->runInBackground);
        $before = InboxSync::key('mutex');
        config(['database.connections.'.config('database.default').'.database' => 'another']);
        $this->assertNotSame($before, InboxSync::key('mutex'));
    }

    public function test_the_administrator_is_told_what_to_expect_and_turning_it_on_starts_at_once(): void
    {
        $this->setting('inboxPreload', '0');
        Cache::forever(InboxSync::key('state'), ['next_at' => now()->addHour()->getTimestamp()]);
        Livewire::actingAs($this->admin())->test(SettingsPage::class, ['section' => 'inbox'])->set('section', 'inbox')
            ->assertSee('id="part-offline-notice"', false)->assertSee('κλειστές από προεπιλογή')->assertSee('μετακινήσει ή διαγράψει ένα email από το webmail')
            ->set('values.inboxPreload', '1')->call('save')->assertHasNoErrors();
        $this->assertTrue(InboxSync::enabled());
        $this->assertSame('ok', $this->sync());
    }

    /** review: one e-mail the server cannot give held back every older one, with a false outage on every page */
    public function test_an_email_the_server_cannot_give_does_not_hold_back_the_others(): void
    {
        $this->mailbox->beforeFetch = fn (array $uids) => $uids === [5] ? throw new \RuntimeException('NO internal error') : null;
        $this->assertSame('failed', $this->sync());
        $this->travel(InboxSync::RETRY[0])->minutes();
        $this->assertSame('failed', $this->sync());
        $this->travel(InboxSync::RETRY[1])->minutes();
        $this->assertSame('ok', $this->sync());
        $this->assertSame([8, 7, 6, 4, 3, 2, 1], $this->mailbox->downloaded());
        $this->assertNull(InboxSync::state()['failing_since']);
        $this->inbox()->call('gotoPage', 2)->assertSet('uids', [4, 6])->assertSet('missing', 1);
        // two hours later it is tried again
        $this->mailbox->beforeFetch = null;
        $this->travel(InboxSync::SKIP_MINUTES)->minutes();
        $this->sync();
        $this->assertContains(5, $this->mailbox->downloaded());
    }

    /** review: a server that sends a byte now and then: the run is ended by its time limit and nothing said so */
    public function test_a_run_ended_by_its_time_limit_is_an_outage(): void
    {
        $this->sync();
        Cache::forever(InboxSync::key('state'), ['running' => now()->addMinutes(2)->getTimestamp(), 'next_at' => 0] + InboxSync::state());
        $this->travel(17)->minutes();
        $this->down();
        $this->sync();
        $this->assertSame(\Carbon\CarbonImmutable::parse('2026-12-14 10:02', config('app.timezone'))->getTimestamp(), InboxSync::state()['failing_since']);
        $this->assertSame(2, InboxSync::state()['failures']);
    }

    /** review: the next check counted from the end of a run of some seconds: every 3 minutes instead of 2 */
    public function test_the_checks_come_at_the_minutes_they_say(): void
    {
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-14 10:00:02', config('app.timezone')));
        $this->mailbox->beforeFetch = fn () => $this->travel(1)->seconds();
        $this->sync();
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-14 10:01:02', config('app.timezone')));
        $this->assertSame('wait', $this->sync());
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-14 10:02:02', config('app.timezone')));
        $this->assertSame('ok', $this->sync());
    }

    public function test_check_now_during_a_run_is_not_lost(): void
    {
        $this->mailbox->beforeFetch = fn (array $uids) => $uids === [3] ? InboxSync::askNow() : null;
        $this->sync();
        $this->assertSame('ok', $this->sync());
    }

    public function test_a_successful_refresh_ends_the_notice(): void
    {
        $this->sync();
        $this->down();
        $this->travel(InboxSync::EVERY)->minutes();
        $this->sync();
        $page = $this->inbox()->assertSee('id="inbox-silent"', false);
        $this->mailbox->failWith = null;
        $page->call('refresh')->assertSet('failure', null)->assertDontSee('id="inbox-silent"', false);
        $this->assertSame('ok', $this->sync(), 'and the download goes on at once');
    }

    public function test_a_refused_login_is_not_called_silence(): void
    {
        $this->sync();
        $this->mailbox->failWith = new \Webklex\PHPIMAP\Exceptions\AuthFailedException('login failed');
        $this->travel(InboxSync::EVERY)->minutes();
        $this->sync();
        $this->inbox()->assertSee('δεν δέχεται τη σύνδεση του λογαριασμού')->assertDontSee('δεν απαντά από τις');
        Livewire::actingAs($this->admin())->test(InboxSyncStatus::class)->assertSee('δεν δέχεται τη σύνδεση του λογαριασμού');
    }

    /** review: the files of e-mails that left, or of a folder no longer used, stayed on the disk */
    public function test_files_are_removed_when_the_emails_left_and_when_the_folder_changes(): void
    {
        $this->sync();
        $left = fn (int $uid) => collect(Storage::allFiles('mail-cache'))->contains(fn ($f) => str_ends_with($f, "/1001/$uid.eml"));
        $this->inbox()->set('forms.2.files', [])->set('forms.2.fakelos', 'Φ.1')->call('register', 2, false)->assertHasNoErrors();
        foreach (Storage::allFiles('mail-cache') as $f) {   // downloaded hours ago; 2 left now
            if (! str_ends_with($f, '/2.eml')) {
                touch(Storage::path($f), time() - 7200);
            }
        }
        $this->travel(InboxSync::EVERY)->minutes();
        $this->sync();
        $this->assertTrue($left(2), 'still open on the page of whoever registered it');
        touch(Storage::path(collect(Storage::allFiles('mail-cache'))->first(fn ($f) => str_ends_with($f, '/2.eml'))), time() - 7200);

        $this->mailbox->messages = [];   // everything done: nothing stays
        $this->travel(InboxSync::EVERY)->minutes();
        $this->sync();
        $this->assertSame([], Storage::allFiles('mail-cache'));

        $this->mailbox->messages = [1 => file_get_contents(glob(base_path('tests/fixtures/emails/synthetic/*.eml'))[0])];
        $this->travel(InboxSync::EVERY)->minutes();
        $this->sync();
        $this->mailbox->folders['INBOX.Σχολεία'] = [];
        $this->setting('inboxFolder', 'INBOX.Σχολεία');
        InboxSync::reset();
        $this->sync();
        $this->assertCount(1, Storage::allFiles('mail-cache'), 'the old folder\'s files are gone');
    }
}

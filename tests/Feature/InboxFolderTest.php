<?php

namespace Tests\Feature;

use App\Livewire\EmailInbox;
use App\Livewire\SettingsPage;
use App\Models\Config;
use App\Services\Mail\InboxCount;
use App\Services\Mail\MailFolders;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Livewire\Livewire;
use Tests\Support\FakeMailbox;

/**
 * R7c (owner, 2026-12-05): an administrator chooses the folder of the mail account that Εισερχόμενα reads, for every
 * user (Ρυθμίσεις → Λογαριασμός εισερχομένων → «Φάκελος εισερχομένων»); its name is shown on the page to everyone;
 * a folder gone from the server is said, never created or replaced by another; the folders e-mails move to come from
 * .env. Mailbox: FakeMailbox (invented e-mails, tests/fixtures/emails/synthetic).
 */
class InboxFolderTest extends FeatureTestCase
{
    private FakeMailbox $mailbox;

    /** «INBOX.Σχολεία» as an IMAP server lists it (modified UTF-7) */
    private string $schools;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setting('defaultImapEmail', 'default');
        $this->setting('emailNumFetch', 3);
        $this->setting('inboxSeasonal', '0');
        config(['imap.deferred_inbox' => false]);
        Cache::forget(InboxCount::KEY);
        $this->mailbox = FakeMailbox::install($this->app);
        $this->schools = 'INBOX.'.mb_convert_encoding('Σχολεία', 'UTF7-IMAP', 'UTF-8');
        $this->mailbox->folders += [
            $this->schools => ['\\HasNoChildren'],
            'INBOX.Σωματεία' => ['\\HasNoChildren'],   // a server that lists UTF-8 names as they are
            'Sent' => ['\\HasNoChildren', '\\Sent'],
            'Trash' => ['\\HasNoChildren'],            // not marked: known by its name
            'Archive' => ['\\Noselect', '\\HasChildren'],
            'Archive.2025' => ['\\HasNoChildren'],
        ];
        foreach (array_slice(glob(base_path('tests/fixtures/emails/synthetic/*.eml')), 0, 2) as $i => $file) {
            $this->mailbox->messages[$i + 1] = file_get_contents($file);
        }
    }

    public function test_without_a_choice_the_inbox_reads_inbox_and_says_so(): void
    {
        $this->assertSame('INBOX', MailFolders::source());
        $this->actingAs($this->writer())->get('/inbox')->assertOk()->assertSeeInOrder(['id="inbox-folder"', 'Φάκελος: INBOX'], false);
        $this->assertSame(['INBOX'], array_values(array_unique($this->mailbox->opened)));
    }

    public function test_every_user_reads_the_chosen_folder_and_sees_its_name(): void
    {
        $this->setting(MailFolders::SETTING, $this->schools);

        foreach ([$this->writer(), $this->assigner(), $this->manager(), $this->admin()] as $user) {
            $this->mailbox->opened = [];
            $this->actingAs($user)->get('/inbox')->assertOk()->assertSee('Φάκελος: INBOX.Σχολεία');
            $this->assertSame([$this->schools], array_values(array_unique($this->mailbox->opened)), $user->username);
        }
        // the top bar's count is of that folder too
        $this->mailbox->opened = [];
        Cache::forget(InboxCount::KEY);
        $this->actingAs($this->writer())->getJson('/inbox/count')->assertExactJson(['count' => 2]);
        $this->assertSame([$this->schools], $this->mailbox->opened);
    }

    public function test_registered_and_read_emails_move_to_the_folders_of_env(): void
    {
        config(['imap.folders.registered' => 'Protocol.registered', 'imap.folders.read' => 'Protocol.read']);
        $this->setting(MailFolders::SETTING, $this->schools);
        $page = Livewire::actingAs($this->admin())->test(EmailInbox::class);

        $page->set('forms.1.fakelos', 'Φ.1')->set('forms.1.thema', 'R7c από υποφάκελο')->call('register', 1)->assertHasNoErrors();
        $page->call('markRead', 2);

        $this->assertSame([[1, 'Protocol.registered'], [2, 'Protocol.read']], $this->mailbox->moves);
        $this->assertSame(1, DB::table('protocols')->where('thema', 'R7c από υποφάκελο')->count());
    }

    /** Review of R7c: a page opened on one folder never acts on the same UID of the folder chosen since */
    public function test_a_page_left_open_on_the_old_folder_neither_registers_nor_moves(): void
    {
        $page = Livewire::actingAs($this->admin())->test(EmailInbox::class);   // INBOX, UIDs 1 and 2
        $this->setting(MailFolders::SETTING, $this->schools);                   // meanwhile, by another administrator

        $page->set('forms.1.fakelos', 'Φ.1')->set('forms.1.thema', 'R7c παλιά σελίδα')->call('register', 1)
            ->assertHasErrors('forms.1.form')->assertSee('Ο φάκελος των Εισερχομένων άλλαξε');
        $page->call('markRead', 2)->assertHasErrors('forms.2.form');

        $this->assertSame([], $this->mailbox->moves, 'nothing moved in the new folder');
        $this->assertSame(0, DB::table('protocols')->where('thema', 'R7c παλιά σελίδα')->count());

        $page->call('refresh');   // the new folder: now it works
        $page->set('forms.1.fakelos', 'Φ.1')->set('forms.1.thema', 'R7c νέα σελίδα')->call('register', 1)->assertHasNoErrors();
        $this->assertSame([[1, MailFolders::registered()]], $this->mailbox->moves);
    }

    public function test_a_folder_gone_from_the_server_is_said_and_never_created_or_replaced(): void
    {
        $this->actingAs($this->writer())->get('/inbox')->assertOk();   // the last e-mails of INBOX are known
        $this->setting(MailFolders::SETTING, 'INBOX.Παλιός');
        $this->mailbox->opened = [];

        $html = $this->actingAs($this->writer())->get('/inbox')->assertOk()->getContent();
        $this->assertStringContainsString('data-kind="folder"', $html);
        $this->assertStringContainsString('Ο φάκελος «INBOX.Παλιός» δεν βρέθηκε στον λογαριασμό email.', $html);
        $this->assertStringNotContainsString('Κωδικός σφάλματος', $html, 'not an error of the application');
        $this->assertStringNotContainsString('data-uid=', $html, 'no e-mails, neither INBOX\'s nor the last ones');
        $this->assertSame([], $this->mailbox->opened, 'INBOX was not opened instead');
        $this->assertArrayNotHasKey('INBOX.Παλιός', $this->mailbox->folders, 'not created');

        Cache::forget(InboxCount::KEY);
        $this->actingAs($this->writer())->getJson('/inbox/count')->assertExactJson(['count' => null]);
    }

    /**
     * R7g (found in Z25's logs): the folder disappears between the list being shown and a click on «Καταχώριση» or
     * «Αναγνωσμένο». The page says what the refresh says (the folder is gone), not a connection error with a code,
     * and nothing is logged: an expected condition, as on the refresh (R7c)
     */
    public function test_a_folder_gone_before_an_action_is_said_and_not_logged(): void
    {
        foreach (['register', 'markRead'] as $action) {
            $this->setting(MailFolders::SETTING, $this->schools);
            $this->mailbox->folders[$this->schools] = ['\\HasNoChildren'];
            $page = Livewire::actingAs($this->admin())->test(EmailInbox::class)->assertSee('data-uid="1"', false);
            unset($this->mailbox->folders[$this->schools]);   // deleted on the server meanwhile
            Exceptions::fake();
            InboxCount::put(2);

            $page->set('forms.1.fakelos', 'Φ.1')->set('forms.1.thema', "R7g $action")->call($action, 1)
                ->assertSee('data-kind="folder"', false)
                ->assertSee('Ο φάκελος «INBOX.Σχολεία» δεν βρέθηκε στον λογαριασμό email.')
                ->assertDontSee('Η σύνδεση με τον λογαριασμό email απέτυχε')
                ->assertDontSee('Το email δεν μεταφέρθηκε στα αναγνωσμένα')
                ->assertDontSee('Κωδικός σφάλματος')
                ->assertDontSee('data-uid="1"', false);   // its e-mails can no longer be registered or moved

            Exceptions::assertNothingReported();
            $this->assertSame([], $this->mailbox->moves, $action);
            $this->assertSame(0, DB::table('protocols')->where('thema', "R7g $action")->count(), $action);
            $this->assertNull(InboxCount::cached(), 'the count of the gone folder is forgotten');
        }
    }

    /** R7g: the refresh that finds the folder gone neither logs it nor makes up an error code nobody can look up */
    public function test_a_folder_gone_on_refresh_is_not_logged_and_has_no_error_code(): void
    {
        $this->setting(MailFolders::SETTING, 'INBOX.Παλιός');
        Exceptions::fake();

        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class)->assertSee('data-kind="folder"', false);

        Exceptions::assertNothingReported();
        $this->assertStringNotContainsString('E-', (string) $page->get('failure'));
        $this->assertFalse(request()->attributes->has('error_id'), 'no error code made up for a log entry that is never written');
    }

    public function test_the_settings_offer_the_servers_folders_but_not_the_done_sent_or_trash_ones(): void
    {
        $page = Livewire::actingAs($this->admin())->test(SettingsPage::class)->call('show', 'mailbox')
            ->assertSee('id="s-inboxFolder"', false)->assertSee('INBOX (προεπιλογή)');
        $page->call('loadMailFolders');

        $this->assertSame(['Archive.2025' => 'Archive.2025', $this->schools => 'INBOX.Σχολεία', 'INBOX.Σωματεία' => 'INBOX.Σωματεία'],
            $page->get('mailFolders'), 'in the order of their names, in Greek');
        $page->assertSee('<option value="'.e($this->schools).'">INBOX.Σχολεία</option>', false);

        // the server listed once, then from the cache; «Ανανέωση λίστας» asks again
        $page->call('loadMailFolders');
        $this->assertSame(1, $this->mailbox->listed);
        $page->call('loadMailFolders', true);
        $this->assertSame(2, $this->mailbox->listed);
    }

    public function test_the_folders_the_emails_move_to_are_never_offered_whatever_env_names(): void
    {
        config(['imap.folders.registered' => 'INBOX/Σχολεία']);   // a server that also accepts «/»
        $listed = array_map(fn ($p) => ['path' => $p, 'delimiter' => '.', 'flags' => $this->mailbox->folders[$p]], array_keys($this->mailbox->folders));

        // INBOX.Σχολεία is where registered e-mails go now; INBOX.inProtocol is then an ordinary folder
        $this->assertSame(['Archive.2025', 'INBOX.inProtocol', 'INBOX.Σωματεία'], array_keys(MailFolders::choosable($listed)));
        $this->assertArrayNotHasKey('INBOX.Σωματεία', MailFolders::choosable([['path' => 'INBOX.Σωματεία', 'delimiter' => '.', 'flags' => ['\\Junk']]]));
    }

    public function test_an_administrator_saves_a_folder_the_server_has_and_the_count_follows(): void
    {
        InboxCount::put(99);
        Livewire::actingAs($this->admin())->test(SettingsPage::class)->call('show', 'mailbox')
            ->set('values.inboxFolder', $this->schools)->call('save')->assertHasNoErrors();

        $this->assertSame($this->schools, Config::getConfigValueOf(MailFolders::SETTING));
        $this->assertNull(InboxCount::cached(), 'the count of the old folder is forgotten');
        $this->assertTrue(DB::table('audit_log')->where('entity_type', 'setting')->where('context', 'like', '%inboxFolder%')->exists(), 'in Ιστορικό ενεργειών');

        // back to INBOX: the empty value, no server needed
        $this->mailbox->unreachable = true;
        Livewire::actingAs($this->admin())->test(SettingsPage::class)->call('show', 'mailbox')
            ->set('values.inboxFolder', '')->call('save')->assertHasNoErrors();
        $this->assertSame('INBOX', MailFolders::source());
    }

    public function test_a_folder_the_server_does_not_offer_is_refused(): void
    {
        foreach (['INBOX.Ανύπαρκτος', 'INBOX.inProtocol', 'Sent', 'Archive', 'INBOX'] as $folder) {
            Livewire::actingAs($this->admin())->test(SettingsPage::class)->call('show', 'mailbox')
                ->set('values.inboxFolder', $folder)->call('save')->assertHasErrors('values.inboxFolder');
            $this->assertNull(Config::getConfigValueOf(MailFolders::SETTING), $folder);
        }
    }

    public function test_a_server_that_does_not_answer_saves_no_new_folder_but_the_rest_of_the_section(): void
    {
        $this->setting(MailFolders::SETTING, $this->schools);
        $this->mailbox->unreachable = true;

        $page = Livewire::actingAs($this->admin())->test(SettingsPage::class)->call('show', 'mailbox')->call('loadMailFolders');
        $this->assertSame('Οι φάκελοι δεν διαβάστηκαν: ο διακομιστής email δεν απάντησε. Δοκιμάστε «Ανανέωση λίστας» σε λίγο.', $page->get('mailFoldersError'));
        $page->assertSee('<option value="'.e($this->schools).'">INBOX.Σχολεία</option>', false);   // the saved one stays chosen

        $page->set('values.allowedEmailUsers', 'writer1')->call('save')->assertHasNoErrors();   // unchanged folder: no server
        $this->assertSame('writer1', Config::getConfigValueOf('allowedEmailUsers'));

        $page->set('values.inboxFolder', 'INBOX.Σωματεία')->call('save')->assertHasErrors('values.inboxFolder');
        $this->assertSame($this->schools, Config::getConfigValueOf(MailFolders::SETTING));
    }

    public function test_only_administrators_choose_the_folder(): void
    {
        foreach ([$this->manager(), $this->assigner(), $this->writer()] as $user) {
            Livewire::actingAs($user)->test(SettingsPage::class)->assertForbidden();
            $this->assertNotSame(200, $this->actingAs($user)->get('/settings?section=mailbox')->status(), $user->username);
        }
        $this->assertNull(Config::getConfigValueOf(MailFolders::SETTING));
    }

    public function test_the_old_accounts_become_the_env_account_and_come_back_on_the_way_back(): void
    {
        $migration = require database_path('migrations/2026_12_05_000005_imap_account_from_env.php');

        foreach (['sch', 'gmail'] as $old) {
            $this->setting('defaultImapEmail', $old);
            DB::table('configs')->where('key', 'legacyImapAccount')->delete();
            $migration->up();
            $migration->up();   // again (an adopted installation): nothing more
            $this->assertSame('default', Config::getConfigValueOf('defaultImapEmail'));
            $this->assertSame($old, Config::getConfigValueOf('legacyImapAccount'));
            $migration->down();
            $this->assertSame($old, Config::getConfigValueOf('defaultImapEmail'));
            $this->assertNull(Config::getConfigValueOf('legacyImapAccount'));
        }
        foreach (['', 'default', 'test'] as $kept) {
            $this->setting('defaultImapEmail', $kept);
            $migration->up();
            $this->assertSame($kept, (string) Config::getConfigValueOf('defaultImapEmail'));
            $this->assertNull(Config::getConfigValueOf('legacyImapAccount'));
        }
    }
}

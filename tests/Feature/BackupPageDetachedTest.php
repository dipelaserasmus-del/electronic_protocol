<?php

namespace Tests\Feature;

use App\Livewire\BackupPage;
use App\Models\DetachedYear;
use App\Models\FullBackup;
use App\Services\Archive\DetachedYears;
use App\Services\Backups\BackupNotifier;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Tests\Support\DetachedYearsFixture;

/**
 * AR01c: the backups page and the full backup's e-mail say which years are detached to ΑΡΙΑΔΝΗ (not in the backups any
 * more, or still in them), where the archive is, and that its second copy is the administrators' job.
 */
class BackupPageDetachedTest extends FeatureTestCase
{
    use DetachedYearsFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00'));
        $this->useArchive();
        $this->setting('ariadneUrl', 'http://archive.example.test');
    }

    protected function tearDown(): void
    {
        $this->dropArchive();
        parent::tearDown();
    }

    public function test_no_note_when_nothing_is_frozen(): void
    {
        Livewire::actingAs($this->admin())->test(BackupPage::class)->assertDontSeeHtml('id="detached-years"')->assertDontSee('χωρίς 2019');
    }

    public function test_the_note_the_badge_the_restore_line_and_the_e_mail(): void
    {
        $admin = $this->admin();
        $older = FullBackup::create(['kind' => 'manual', 'status' => FullBackup::OK, 'requested_at' => now()->subDays(3),
            'finished_at' => now()->subDays(3), 'name' => 'full-2026-12-04_100000', 'directory' => '/nowhere']);
        $this->travel(1)->minutes();
        $this->detach(2019, DetachedYear::REMOVED);
        $this->detach(2020);
        $this->travel(1)->minutes();
        $newer = FullBackup::create(['kind' => 'manual', 'status' => FullBackup::OK, 'requested_at' => now(), 'finished_at' => now(),
            'name' => 'full-2026-12-07_100300', 'directory' => '/nowhere']);

        $page = Livewire::actingAs($admin)->test(BackupPage::class)
            ->assertSeeHtml('id="detached-years"')
            ->assertSee('Αποσπασμένα έτη: 2019.')->assertSee('Κλειδωμένα, ακόμη μέσα στα αντίγραφα: 2020.')
            ->assertSee($this->archiveRoot)->assertSee('http://archive.example.test')
            ->assertSee('Το δεύτερο αντίγραφο του αρχείου είναι ευθύνη των διαχειριστών')
            ->assertSeeHtml('href="'.url('/old-years').'"')->assertSeeHtml('wire:confirm="Νέο πλήρες αντίγραφο.');
        $html = $page->html();
        $this->assertMatchesRegularExpression('~data-id="'.$older->id.'".*?full-without-year.*?χωρίς 2019~s', $html);
        $this->assertDoesNotMatchRegularExpression('~data-id="'.$newer->id.'"[^<]*>(?:(?!full-row).)*?full-without-year~s', $html);
        $page->call('askRestore', $older->id)->assertSee('Τα αποσπασμένα έτη δεν επανέρχονται');

        app(BackupNotifier::class)->sendFull($newer);
        $body = $this->sentMails('intra-mail')->last()->getOriginalMessage()->getHtmlBody();
        $this->assertStringContainsString('Αποσπασμένα έτη: 2019.', html_entity_decode($body));
        $this->assertStringContainsString('Κλειδωμένα, ακόμη μέσα στα αντίγραφα: 2020.', html_entity_decode($body));
    }

    public function test_the_detach_e_mail_goes_to_every_active_administrator(): void
    {
        $quiet = $this->admin();
        \App\Support\UserPreferences::set($quiet, 'backupMail', 'off');
        $this->admin();
        config(['backups.notify_emails' => 'sysop@example.org']);
        DetachedYears::notify(2019, 'reapplied', ['Αντίγραφο: full-x']);
        $to = $this->sentMails('intra-mail')->map(fn ($m) => $m->getOriginalMessage()->getTo()[0]->getAddress())->all();
        $this->assertContains($quiet->email, $to, 'also an administrator who turned the backup e-mails off');
        $this->assertContains('sysop@example.org', $to);
    }
}

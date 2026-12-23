<?php

namespace Tests\Feature;

use App\Livewire;
use App\Models\User;
use Livewire\Livewire as LivewireTest;

/**
 * Z06: a Livewire component's actions arrive at Livewire's own endpoint (POST livewire-…/update), which takes no
 * role middleware: the route of the page that shows the component guards only the first opening. So every
 * component of a restricted page refuses, by itself, the users its page refuses (and `mount()` alone is not enough:
 * the check must also run on later requests, in `boot()` or in each action). The routes' side: RouteAccessTest.
 */
class LivewireAccessTest extends FeatureTestCase
{
    /** component => the roles refused, as the page's route or the component's rule says (S08: 'manager' Υπεύθυνος Πρωτοκόλλου) */
    private const REFUSED = [
        Livewire\ArchivePage::class => ['manager', 'assigner', 'writer', 'reader'],
        Livewire\AuditHistory::class => ['manager', 'assigner', 'writer', 'reader'],
        Livewire\BackupPage::class => ['manager', 'assigner', 'writer', 'reader'],
        Livewire\LogViewer::class => ['manager', 'assigner', 'writer', 'reader'],
        Livewire\FolderSuggestions::class => ['manager', 'assigner', 'writer', 'reader'],   // FS02
        Livewire\SendersPage::class => ['manager', 'assigner', 'writer', 'reader'],   // FR03
        Livewire\ContactsPage::class => ['manager', 'assigner', 'writer', 'reader'],   // FR02 (and ContactsTest: refused to everyone while off)
        Livewire\ForwardsPage::class => ['assigner', 'writer', 'reader'],   // FR04 (ForwardOutboxTest: and to everyone while off)
        Livewire\ForwardBox::class => ['assigner', 'writer', 'reader'],   // FR08 (ForwardFromInboxTest)
        Livewire\ForwardsStatus::class => ['manager', 'assigner', 'writer', 'reader'],
        Livewire\BrandingPage::class => ['manager', 'assigner', 'writer', 'reader'],   // W03
        Livewire\SettingsPage::class => ['manager', 'assigner', 'writer', 'reader'],
        Livewire\InboxSyncStatus::class => ['manager', 'assigner', 'writer', 'reader'],   // R5zj
        Livewire\ReceiptRetriesStatus::class => ['manager', 'assigner', 'writer', 'reader'],   // R5zl
        Livewire\UserAdmin::class => ['manager', 'assigner', 'writer', 'reader'],
        Livewire\IntegrityChecks::class => ['reader'],
        Livewire\TrashPage::class => ['reader'],
        Livewire\EmailInbox::class => ['reader'],
    ];

    public function test_each_restricted_component_refuses_the_users_its_page_refuses(): void
    {
        foreach (self::REFUSED as $component => $roles) {
            foreach ($roles as $role) {
                LivewireTest::actingAs($this->$role())->test($component)->assertForbidden();
            }
        }
    }

    public function test_the_print_page_refuses_writers_and_readers_under_the_list_limit(): void
    {
        $this->setting('limitProtocolAccessList', 1);
        foreach (['writer', 'reader'] as $role) {
            LivewireTest::actingAs($this->$role())->test(Livewire\PrintPage::class)->assertForbidden();
        }
        LivewireTest::actingAs($this->assigner())->test(Livewire\PrintPage::class)->assertOk();
        LivewireTest::actingAs($this->manager())->test(Livewire\PrintPage::class)->assertOk();   // S08: never limited
        LivewireTest::actingAs($this->admin())->test(Livewire\PrintPage::class)->assertOk();
    }

    public function test_the_print_page_checks_the_limit_on_every_request_not_only_when_opened(): void
    {
        $writer = $this->writer();
        $page = LivewireTest::actingAs($writer)->test(Livewire\PrintPage::class)->assertOk();

        $this->setting('limitProtocolAccessList', 1);   // the limit turned on while the page was open
        $page->set('from', '1')->assertForbidden();
    }

    public function test_without_the_limit_writers_and_readers_print_the_book(): void
    {
        $this->setting('limitProtocolAccessList', 0);
        LivewireTest::actingAs($this->writer())->test(Livewire\PrintPage::class)->assertOk();
        LivewireTest::actingAs($this->reader())->test(Livewire\PrintPage::class)->assertOk();
    }
}

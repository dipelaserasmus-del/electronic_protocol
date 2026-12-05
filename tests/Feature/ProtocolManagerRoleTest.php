<?php

namespace Tests\Feature;

use App\Livewire\ProtocolForm;
use App\Livewire\TrashPage;
use App\Models\Attachment;
use App\Models\Protocol;
use App\Models\TrashedProtocol;
use App\Models\User;
use App\Policies\ProtocolPolicy;
use App\Services\Attachments\Trash;
use App\Services\Integrity\Checks;
use App\Services\NumberGaps;
use App\Services\ProtocolNumbering;
use App\Services\Protocols\ProtocolAccess;
use App\Services\Protocols\ProtocolTrash;
use App\Support\Navigation;
use App\Support\Roles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

/**
 * S08 (owner, 2026-12-05): the fifth role, «Υπεύθυνος Πρωτοκόλλου». Αναγνώστης < Συγγραφέας < Αναθέτων <
 * Υπεύθυνος Πρωτοκόλλου < Διαχειριστής: the administrator's powers over protocols (every field, no edit limits;
 * number, date and delete only with «Έλεγχοι καταχώρισης» off, as for the administrator; the gaps; restoring
 * anything from the trash), and no administration. The gaps are no longer the assigners'.
 */
class ProtocolManagerRoleTest extends FeatureTestCase
{
    private const ROLES = ['admin', 'manager', 'assigner', 'writer', 'reader'];

    /**
     * Every protocol rule for all five roles, with the strictest settings: the list limited, nobody else may edit, a
     * time limit long passed, the checks on (then off for number / date / delete).
     */
    public function test_what_each_of_the_five_roles_may_do(): void
    {
        $this->setting('limitProtocolAccessList', 1);
        $this->setting('allowWriterUpdateProtocol', 0);
        $this->setting('allowWriterUpdateProtocolTimeInMinutes', 1);
        $this->setting('allowWriterChangeDate', 0);
        $this->setting('protocolValidate', 1);
        $other = $this->admin();
        $p = Protocol::factory()->number(1)->create(['user_id' => $other->id, 'thema' => 'Ξένο θέμα',
            'created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3)]);

        $expected = [
            //            view   create update delete assign complete limited others checks gaps   trash  purge  number date   canDelete
            'admin'    => [true,  true,  true,  true,  true,  true,    false,  true,  true,  true,  true,  true,  false, false, false],
            'manager'  => [true,  true,  true,  true,  true,  true,    false,  true,  true,  true,  true,  false, false, false, false],
            'assigner' => [true,  true,  false, false, true,  true,    false,  true,  true,  false, true,  false, false, false, false],
            'writer'   => [false, true,  false, false, false, false,   true,   false, true,  false, true,  false, false, false, false],
            'reader'   => [false, false, false, false, false, false,   true,   false, false, false, false, false, false, false, false],
        ];
        $actual = fn (User $u) => [
            Gate::forUser($u)->allows('view', $p), Gate::forUser($u)->allows('create', Protocol::class),
            Gate::forUser($u)->allows('update', $p), Gate::forUser($u)->allows('delete', $p),
            Gate::forUser($u)->allows('assign', $p), Gate::forUser($u)->allows('complete', $p),
            ProtocolPolicy::isLimited($u), $this->seesOthersLists($u), Checks::allowed($u), Checks::seesGaps($u),
            ProtocolTrash::mayOpen($u), ProtocolTrash::mayPurge($u),
            app(ProtocolNumbering::class)->userMayChooseNumber($u), ProtocolAccess::for($u, $p)->date, ProtocolAccess::for($u, $p)->canDelete,
        ];
        foreach (self::ROLES as $role) {
            $this->assertSame($expected[$role], $actual($this->$role()), "the rules of the role $role (checks on)");
        }

        // «Έλεγχοι καταχώρισης» off: number, date and the delete button for the administrator and the manager only
        $this->setting('protocolValidate', 0);
        foreach (self::ROLES as $role) {
            $u = $this->$role();
            $may = in_array($role, ['admin', 'manager'], true);
            $access = ProtocolAccess::for($u, $p);
            $this->assertSame([$may, $may, $may], [app(ProtocolNumbering::class)->userMayChooseNumber($u), $access->date, $access->canDelete],
                "number, date, delete for $role (checks off)");
        }
    }

    public function test_the_manager_changes_every_field_of_any_protocol_whatever_the_edit_settings(): void
    {
        $this->setting('allowWriterUpdateProtocol', 0);
        $this->setting('allowWriterUpdateProtocolTimeInMinutes', 1);
        $p = Protocol::factory()->number(4)->incoming()->outgoing()->create(['user_id' => $this->writer()->id, 'thema' => 'Παλιό θέμα',
            'created_at' => now()->subDays(10), 'updated_at' => now()->subDays(10)]);
        $manager = $this->manager();

        $access = ProtocolAccess::for($manager, $p);
        $this->assertSame([true, true, true, true, true, 0], [$access->canSave, $access->head, $access->in, $access->out, $access->canAssign, $access->secondsLeft],
            'every section open, no countdown');
        $this->saveProtocol($manager, ['protocolnum' => 4, 'etos' => $p->etos, 'protocoldate' => $p->dateOf('protocoldate')->format('d/m/Y'),
            'thema' => 'Νέο θέμα από τον Υπεύθυνο'], $p);
        $this->assertSame('Νέο θέμα από τον Υπεύθυνο', $p->fresh()->thema);
        $this->assertSame((int) $p->user_id, (int) $p->fresh()->user_id, 'the registrant stays whoever saves');

        // the assigner, with the same settings, may not
        $this->assertSaveForbidden(fn () => $this->saveProtocol($this->assigner(), ['protocolnum' => 4, 'thema' => 'όχι'], $p));
    }

    public function test_the_manager_fills_a_gap_and_deletes_only_with_the_checks_off(): void
    {
        $year = now()->year;
        foreach ([1, 2, 4] as $n) {
            Protocol::factory()->number($n, $year)->onDate(now()->format('Ymd'))->create();
        }
        $manager = $this->manager();

        // checks on: the number is given on save, the gap stays; no delete
        $this->setting('protocolValidate', 1);
        $this->saveProtocol($manager, ['protocolnum' => 3, 'protocolnum_proposed' => 5, 'thema' => 'Όχι στο κενό']);
        $this->assertDatabaseHas('protocols', ['protocolnum' => 5, 'thema' => 'Όχι στο κενό']);
        $this->assertSame([$year => [3]], app(NumberGaps::class)->find());
        $four = Protocol::where('protocolnum', 4)->firstOrFail();
        Livewire::actingAs($manager)->test(ProtocolForm::class, ['protocol' => $four])->call('deleteProtocol')->assertForbidden();

        // checks off: the gap's link, the chosen number, the delete
        $this->setting('protocolValidate', 0);
        $this->actingAs($manager)->get('/home/list')->assertSee('Κενά στην αρίθμηση')->assertSee('/home?num=3', false);
        $this->actingAs($manager)->get('/home?num=3')->assertSee('value="3"', false);
        $this->saveProtocol($manager, ['protocolnum' => 3, 'protocolnum_proposed' => 6, 'thema' => 'Συμπλήρωση κενού']);
        $this->assertDatabaseHas('protocols', ['protocolnum' => 3, 'etos' => $year, 'thema' => 'Συμπλήρωση κενού']);
        $this->assertSame([], app(NumberGaps::class)->find());

        Livewire::actingAs($manager)->test(ProtocolForm::class, ['protocol' => $four])
            ->call('deleteProtocol')->assertRedirect(url('/home/list'));
        $this->assertNull(Protocol::find($four->id));
        $this->assertTrue(TrashedProtocol::where('protocolnum', 4)->exists(), 'to the trash');
    }

    /** owner, 2026-12-05: the gaps are for those who can fill them; the assigners cannot */
    public function test_the_gaps_show_for_the_administrator_and_the_manager_only(): void
    {
        $year = now()->year;
        foreach ([1, 2, 4] as $n) {
            Protocol::factory()->number($n, $year)->onDate(now()->format('Ymd'))->create();
        }
        foreach (self::ROLES as $role) {
            $html = $this->actingAs($this->$role())->get('/home/list')->assertOk()->getContent();
            $this->assertSame(in_array($role, ['admin', 'manager'], true), str_contains($html, 'Κενά στην αρίθμηση'), "gaps band for $role");
        }
        $html = Livewire::actingAs($this->assigner())->test(\App\Livewire\ProtocolList::class)->call('sortBy', 'protocolnum')->html();
        $this->assertStringNotContainsString('class="gap-row"', $html, 'no «ΚΕΝΟ» rows for the assigner');
        $html = Livewire::actingAs($this->manager())->test(\App\Livewire\ProtocolList::class)->call('sortBy', 'protocolnum')->html();
        $this->assertStringContainsString('class="gap-row"', $html, '«ΚΕΝΟ» rows for the manager');
    }

    public function test_the_manager_restores_anything_from_the_trash_but_never_empties_it(): void
    {
        $this->setting('protocolValidate', 0);
        $admin = $this->admin();
        $p = Protocol::factory()->number(7)->create(['user_id' => $admin->id]);
        $t = app(ProtocolTrash::class)->trash($admin, $p);
        $q = Protocol::factory()->number(8)->create(['user_id' => $admin->id]);
        $file = Attachment::factory()->withFile()->create(['protocol_id' => $q->id]);
        app(Trash::class)->trash($file, $admin);
        $manager = $this->manager();

        $this->assertTrue(ProtocolTrash::visibleTo($manager)->whereKey($t->id)->exists(), 'sees the protocols others deleted');
        $this->assertTrue(ProtocolTrash::mayRestore($manager, $t));
        $this->assertTrue(Trash::maySee($manager, $file->fresh()) && Trash::mayRestore($manager, $file->fresh()), 'and the files');
        $this->assertFalse(ProtocolTrash::visibleTo($this->assigner())->whereKey($t->id)->exists(), 'the assigner: only their own');

        $page = Livewire::actingAs($manager)->test(TrashPage::class);
        $page->assertDontSee('Εμφανίζονται μόνο όσα καταχωρίσατε εσείς')->assertDontSee('Οριστική διαγραφή');
        $page->call('purgeProtocol', $t->id)->assertForbidden();
        Livewire::actingAs($manager)->test(TrashPage::class)->call('purge', $file->id)->assertForbidden();
        Livewire::actingAs($manager)->test(TrashPage::class)->call('purgeAll')->assertForbidden();

        Livewire::actingAs($manager)->test(TrashPage::class)->call('restoreProtocol', $t->id);
        $this->assertTrue(Protocol::where('protocolnum', 7)->exists(), 'restored');
        Livewire::actingAs($manager)->test(TrashPage::class)->call('restore', $file->id);
        $this->assertFalse($file->fresh()->trashed());
    }

    public function test_the_manager_has_no_administration(): void
    {
        $manager = $this->manager();
        $groups = Navigation::manage($manager);
        $this->assertArrayNotHasKey('Διαχείριση', $groups);
        $files = array_column($groups['Φάκελοι και αρχεία'], 'label');
        $this->assertSame(['Φάκελοι και διατήρηση', 'Έλεγχοι πρωτοκόλλου', 'Κάδος'], $files, 'no Εκκαθάριση');
        $this->assertArrayHasKey('Εκτύπωση', $groups);
        foreach (['/users', '/settings', '/backups', '/logs', '/history', '/arxeio'] as $page) {
            $this->assertNotSame(200, $this->actingAs($manager)->get($page)->getStatusCode(), "$page is refused");
        }
        Livewire::actingAs($manager)->test(\App\Livewire\FolderAdmin::class)->assertDontSee('Νέος φάκελος');
    }

    public function test_the_role_on_the_users_page_and_its_home_page(): void
    {
        $roles = \App\Services\Users\UserAccounts::roles()->pluck('role')->all();
        $this->assertSame([Roles::ADMIN, Roles::MANAGER, Roles::ASSIGNER, Roles::WRITER, Roles::READER], $roles, 'most rights first');
        // its id: 5 on a fresh installation, the next free one after the way back and forward again (LegacyExportTest
        // leaves such a database to the tests after it): the code finds it by name, and its home page is the default
        $this->assertNotSame('', Roles::describe(Roles::MANAGER));

        $manager = $this->manager();
        $this->assertSame(url('/home/list'), Navigation::landing($manager));
        $this->actingAs($this->admin())->get('/users')->assertOk()->assertSee('Υπεύθυνος Πρωτοκόλλου');
    }

    public function test_the_migration_adds_the_role_once_and_never_to_an_empty_table(): void
    {
        $migration = require database_path('migrations/2026_12_05_000004_add_protocol_manager_role.php');

        $migration->up();   // again, as a restore or the monthly test restore runs it
        $this->assertSame(1, DB::table('roles')->where('role', Roles::MANAGER)->count());

        $manager = $this->manager();
        $migration->down();   // its users fall back to Αναθέτων
        $this->assertFalse(DB::table('roles')->where('role', Roles::MANAGER)->exists());
        $this->assertSame(Roles::ASSIGNER, $manager->fresh()->role->role);

        $migration->up();   // an older installation (four roles)
        $this->assertSame(1, DB::table('roles')->where('role', Roles::MANAGER)->count());

        DB::table('roles')->delete();
        $migration->up();   // a fresh installation: the seeder gives all five, in order
        $this->assertSame(0, DB::table('roles')->count());
    }

    private function seesOthersLists(User $u): bool
    {
        return collect(Navigation::for($u)[1]['children'])->contains(fn ($c) => ($c['header'] ?? null) === 'Όλοι οι χρήστες');
    }
}

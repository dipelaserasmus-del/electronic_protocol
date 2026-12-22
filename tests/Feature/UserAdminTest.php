<?php

namespace Tests\Feature;

use App\Livewire\UserAdmin;
use App\Models\Protocol;
use App\Models\User;
use App\Support\Roles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

/** R6a: the users page (App\Livewire\UserAdmin) and its rules (App\Services\Users\UserAccounts). */
class UserAdminTest extends FeatureTestCase
{
    private function roleId(string $role): int
    {
        return (int) \App\Models\Role::whereRole($role)->value('id');
    }

    private function page(User $admin, array $params = [])
    {
        return Livewire::actingAs($admin)->test(UserAdmin::class, $params);
    }

    public function test_only_administrators_open_the_page(): void
    {
        $this->actingAs($this->admin())->get('/users')->assertOk()->assertSee('Χρήστες')->assertSee('Ρόλοι');
        foreach ([$this->assigner(), $this->writer(), $this->reader()] as $u) {
            $this->actingAs($u)->get('/users')->assertRedirect('/home');
        }
    }

    public function test_old_write_routes_are_gone(): void
    {
        $admin = $this->admin();
        $other = $this->writer();
        $this->actingAs($admin)->get('/users/del/'.$other->id)->assertNotFound();
        $this->assertNotNull($other->fresh());
        $this->actingAs($admin)->post('/users', ['name' => 'x'])->assertStatus(405);
    }

    public function test_adds_a_user(): void
    {
        $this->page($this->admin())
            ->call('create')
            ->set('form.name', 'Νέα Χρήστρια')->set('form.username', 'nea')->set('form.email', 'nea@example.org')
            ->set('form.role_id', (string) $this->roleId(Roles::WRITER))
            ->set('form.password', 'secret123')->set('form.password_confirmation', 'secret123')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('toast')
            ->assertSet('formOpen', false);

        $u = User::where('username', 'nea')->firstOrFail();
        $this->assertSame(1, (int) $u->active);
        $this->assertTrue(Hash::check('secret123', $u->password));
        $this->assertSame($this->roleId(Roles::WRITER), (int) $u->role_id);
    }

    public function test_new_user_needs_a_long_enough_confirmed_password_and_a_free_username(): void
    {
        $this->writer()->forceFill(['username' => 'taken'])->save();
        $this->page($this->admin())
            ->call('create')
            ->set('form.name', 'Χ')->set('form.username', 'taken')->set('form.email', 'not-an-email')
            ->set('form.password', 'short')->set('form.password_confirmation', 'other')
            ->call('save')
            ->assertHasErrors(['form.username', 'form.email', 'form.role_id', 'form.password']);

        $this->page($this->admin())
            ->call('create')
            ->set('form.name', 'Χ')->set('form.username', 'two words')->set('form.email', 'x@example.org')
            ->set('form.role_id', (string) $this->roleId(Roles::WRITER))
            ->set('form.password', 'longenough')->set('form.password_confirmation', 'longenough')
            ->call('save')
            ->assertHasErrors(['form.username']);
    }

    public function test_editing_keeps_the_password_when_left_empty_and_ends_sessions_when_changed(): void
    {
        $admin = $this->admin();
        $u = $this->writer();
        $old = $u->password;
        DB::table('sessions')->insert(['id' => 'sess-1', 'user_id' => $u->id, 'payload' => '', 'last_activity' => time()]);

        $this->page($admin)->call('edit', $u->id)->set('form.name', 'Άλλο Όνομα')->call('save')->assertHasNoErrors();
        $this->assertSame('Άλλο Όνομα', $u->fresh()->name);
        $this->assertSame($old, $u->fresh()->password);
        $this->assertSame(1, DB::table('sessions')->where('user_id', $u->id)->count());

        $this->page($admin)->call('edit', $u->id)
            ->set('form.password', 'newpass123')->set('form.password_confirmation', 'newpass123')->call('save')->assertHasNoErrors();
        $this->assertTrue(Hash::check('newpass123', $u->fresh()->password));
        $this->assertSame(0, DB::table('sessions')->where('user_id', $u->id)->count());
    }

    public function test_users_id_address_opens_that_user(): void
    {
        $u = $this->writer();
        $this->page($this->admin(), ['user' => $u->id])
            ->assertSet('editing', $u->id)->assertSet('formOpen', true)->assertSet('form.username', $u->username);
        $this->actingAs($this->admin())->get('/users/'.$u->id)->assertOk()->assertSee('Επεξεργασία: '.$u->name);
    }

    public function test_the_last_active_administrator_cannot_be_demoted_deactivated_or_deleted(): void
    {
        $admin = $this->admin();
        $other = $this->admin();   // two administrators: "other" may lose the role…
        $this->page($admin)->call('edit', $other->id)->set('form.role_id', (string) $this->roleId(Roles::WRITER))->call('save')->assertHasNoErrors();

        // …now $admin is the only one; a second administrator edits it: refused (would leave none)
        $second = $this->admin();
        $second->forceFill(['active' => null])->save();   // inactive administrators don't count
        $accounts = app(\App\Services\Users\UserAccounts::class);
        try {
            $accounts->save($admin, ['name' => $admin->name, 'username' => $admin->username, 'email' => $admin->email,
                'role_id' => $this->roleId(Roles::ADMIN), 'active' => false], $other);
            $this->fail('the last active administrator was deactivated');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertStringContainsString('τουλάχιστον ένας ενεργός Διαχειριστής', $e->errors()['active'][0]);
        }
        $this->assertSame('Είναι ο μόνος ενεργός Διαχειριστής.', $accounts->cannotDelete($admin, $other));
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        try {
            $accounts->delete($admin, $other);
        } finally {
            $this->assertNotNull($admin->fresh());
        }
    }

    public function test_nobody_deactivates_demotes_or_deletes_themselves(): void
    {
        $admin = $this->admin();
        $this->admin();   // another administrator exists, still refused
        $this->page($admin)->call('edit', $admin->id)->set('form.active', false)->call('save')->assertHasErrors(['form.active']);
        $this->page($admin)->call('edit', $admin->id)->set('form.role_id', (string) $this->roleId(Roles::READER))->call('save')->assertHasErrors(['form.role_id']);
        $this->page($admin)->call('delete', $admin->id)->assertDispatched('toast', type: 'error');
        $this->assertSame(1, (int) $admin->fresh()->active);
        $this->assertSame($this->roleId(Roles::ADMIN), (int) $admin->fresh()->role_id);
    }

    public function test_a_user_with_protocols_is_deactivated_not_deleted(): void
    {
        $admin = $this->admin();
        $u = $this->writer();
        Protocol::factory()->create(['user_id' => $u->id]);
        $this->page($admin)->call('delete', $u->id)->assertDispatched('toast', type: 'error');
        $this->assertNotNull($u->fresh());
        $this->assertStringContainsString('απενεργοποιήστε', app(\App\Services\Users\UserAccounts::class)->cannotDelete($u, $admin));

        $free = $this->writer();
        DB::table('sessions')->insert(['id' => 'sess-2', 'user_id' => $free->id, 'payload' => '', 'last_activity' => time()]);
        $this->page($admin)->call('delete', $free->id)->assertDispatched('toast', type: 'success');
        $this->assertNull($free->fresh());
        $this->assertSame(0, DB::table('sessions')->where('user_id', $free->id)->count());
    }

    public function test_an_inactive_user_cannot_log_in(): void
    {
        $u = User::factory()->writer()->inactive()->create(['username' => 'gone']);
        $this->post('/login', ['username' => 'gone', 'password' => 'password'])->assertSessionHasErrors('username');
        $this->assertGuest();

        $u->forceFill(['active' => 1])->save();
        $this->post('/login', ['username' => 'gone', 'password' => 'password']);
        $this->assertAuthenticatedAs($u);
    }

    public function test_a_user_deactivated_while_logged_in_is_logged_out_on_the_next_request(): void
    {
        $u = User::factory()->writer()->create(['username' => 'leaving']);
        $this->post('/login', ['username' => 'leaving', 'password' => 'password']);
        $this->assertAuthenticatedAs($u);
        $this->app['auth']->forgetGuards();   // the next request reads the user again, as a real one does
        $u->forceFill(['active' => null])->save();
        $this->get('/home/list')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_search_and_filters(): void
    {
        $admin = $this->admin();
        // V07 (CI on PR #359): fixed e-mails, since the search also reads them and a random one («berge.alexandro@…») matched «alex»
        User::factory()->writer()->create(['name' => 'Αλέξης Δοκιμαστικός', 'username' => 'alexis', 'email' => 'alexis@school.test']);
        User::factory()->reader()->inactive()->create(['name' => 'Βασιλική Ανενεργή', 'username' => 'vasiliki', 'email' => 'vasiliki@school.test']);

        $this->page($admin)->set('search', 'alex')->assertSee('Αλέξης Δοκιμαστικός')->assertDontSee('Βασιλική Ανενεργή');
        $this->page($admin)->set('stateFilter', 'inactive')->assertSee('Βασιλική Ανενεργή')->assertDontSee('Αλέξης Δοκιμαστικός');
        $this->page($admin)->set('roleFilter', (string) $this->roleId(Roles::READER))->assertSee('Βασιλική Ανενεργή')->assertDontSee('Αλέξης Δοκιμαστικός');
        $this->page($admin)->set('search', '%')->assertDontSee('Αλέξης Δοκιμαστικός');   // LIKE wildcards are escaped
    }

    public function test_actions_refuse_non_administrators(): void
    {
        $writer = $this->writer();
        $victim = $this->reader();
        Livewire::actingAs($writer)->test(UserAdmin::class)->assertForbidden();
        $this->assertNotNull($victim->fresh());
    }

    /** Review of R6a: the page's queries do not grow with the number of users (counts loaded for the page at once) */
    public function test_the_number_of_queries_does_not_grow_with_the_users(): void
    {
        $admin = $this->admin();
        $queries = function () use ($admin) {
            \Illuminate\Support\Facades\DB::flushQueryLog();
            \Illuminate\Support\Facades\DB::enableQueryLog();
            $this->page($admin)->assertOk();
            return count(\Illuminate\Support\Facades\DB::getQueryLog());
        };
        User::factory()->writer()->count(3)->create()->each(fn ($u) => Protocol::factory()->create(['user_id' => $u->id]));
        $queries();   // the first render also fills per-request caches
        $few = $queries();
        User::factory()->writer()->count(12)->create()->each(fn ($u) => Protocol::factory()->create(['user_id' => $u->id]));
        $this->assertSame($few, $queries());
    }

    /** S09: the last activity stays when the session is gone; it was read from the open sessions only */
    public function test_the_last_activity_stays_after_the_session_is_gone(): void
    {
        $writer = $this->writer();
        \Carbon\Carbon::setTestNow('2026-12-01 10:00:00');
        $this->actingAs($writer->fresh())->get('/home/list')->assertOk();
        DB::table('sessions')->delete();
        $this->assertSame('2026-12-01 10:00:00', (string) $writer->fresh()->last_seen_at);

        $this->page($this->admin())->set('search', $writer->username)->assertSee('01/12/2026 10:00');
    }

    public function test_the_last_activity_is_written_at_most_every_five_minutes_and_is_no_change_of_the_account(): void
    {
        $writer = $this->writer();
        $changed = (string) $writer->fresh()->updated_at;
        $entries = \App\Models\AuditEntry::where('action', 'updated')->count();
        foreach (['10:00:00' => '10:00:00', '10:04:00' => '10:00:00', '10:06:00' => '10:06:00'] as $at => $kept) {
            \Carbon\Carbon::setTestNow("2026-12-01 $at");
            $this->actingAs($writer->fresh())->get('/home/list')->assertOk();
            $this->assertSame("2026-12-01 $kept", (string) $writer->fresh()->last_seen_at, $at);
        }
        $this->assertSame($changed, (string) $writer->fresh()->updated_at);
        $this->assertSame($entries, \App\Models\AuditEntry::where('action', 'updated')->count());
    }

    public function test_active_accounts_unused_for_long_are_marked_and_found(): void
    {
        $admin = $this->admin();
        \Carbon\Carbon::setTestNow('2026-12-22 10:00:00');
        $make = function (string $name, ?string $seen, string $created = '2026-01-10', bool $active = true): void {
            $u = User::factory()->writer()->create(['name' => $name, 'username' => $name, 'email' => "$name@school.test"] + ($active ? [] : ['active' => null]));
            DB::table('users')->where('id', $u->id)->update(['last_seen_at' => $seen, 'created_at' => $created]);
        };
        $make('palios', '2026-08-01 09:00:00');
        $make('oriakos', '2026-09-23 10:00:00');   // 90 days: not more
        $make('prosfatos', '2026-12-20 09:00:00');
        $make('agnostos', null);
        $make('kainourgios', null, '2026-12-20');
        $make('anenergos', '2026-02-01 09:00:00', active: false);

        $all = $this->page($admin);
        $this->assertSame(1, substr_count($all->html(), 'user-idle'));
        $all->assertSee('χωρίς κίνηση 143 ημέρες')->assertSee('δεν έχει καταγραφεί');

        $idle = $this->page($admin)->set('stateFilter', 'idle');
        $idle->assertSee('palios')->assertSee('agnostos');
        foreach (['oriakos', 'prosfatos', 'kainourgios', 'anenergos'] as $not) {
            $idle->assertDontSee($not);
        }
    }

    /** S09: between a code update and its migration the page requests go on without the column */
    public function test_a_user_read_without_the_column_is_not_written(): void
    {
        $writer = $this->writer();
        $attributes = $writer->fresh()->getAttributes();
        unset($attributes['last_seen_at']);
        \App\Support\LastSeen::touch((new User)->setRawAttributes($attributes, true));
        $this->assertNull($writer->fresh()->last_seen_at);
    }

    /** S09: the migration fills in what is known: the latest sign-in or the open session, in Greek time */
    public function test_the_one_time_fill_takes_the_latest_sign_in_or_open_session(): void
    {
        [$signedIn, $open, $never] = [$this->writer(), $this->writer(), $this->writer()];
        foreach (['2026-11-20 08:00:00', '2026-11-25 09:30:00'] as $at) {
            DB::table('audit_log')->insert(['action' => 'login', 'user_id' => $signedIn->id, 'created_at' => $at]);
        }
        DB::table('audit_log')->insert(['action' => 'login', 'user_id' => $open->id, 'created_at' => '2026-11-20 08:00:00']);
        DB::table('sessions')->insert(['id' => 's09', 'user_id' => $open->id, 'payload' => '',
            'last_activity' => \Carbon\Carbon::parse('2026-11-26 11:00:00')->timestamp]);

        \App\Support\LastSeen::fillFromHistory();
        $this->assertSame('2026-11-25 09:30:00', (string) $signedIn->fresh()->last_seen_at);
        $this->assertSame('2026-11-26 11:00:00', (string) $open->fresh()->last_seen_at);
        $this->assertNull($never->fresh()->last_seen_at);
    }
}

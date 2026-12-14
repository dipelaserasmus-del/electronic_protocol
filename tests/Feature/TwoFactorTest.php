<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\LoginController;
use App\Livewire\UserAdmin;
use App\Models\AuditEntry;
use App\Models\User;
use App\Services\Auth\TwoFactor;
use App\Support\SettingsCatalog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;

/**
 * S06 (owner, 2026-12-03): two-step sign-in with a 6-digit code from an authenticator app. Off by default; an
 * administrator requires it per user; any user may turn it on; a lost phone = the administrator resets it (or the
 * command); a computer may be remembered for 5 days.
 */
class TwoFactorTest extends FeatureTestCase
{
    private const SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    private function on(): void
    {
        $this->setting(TwoFactor::SETTING, '1');
    }

    private function withTwoFactor(array $attributes = []): User
    {
        return User::factory()->writer()->create($attributes + [
            'two_factor_secret' => self::SECRET, 'two_factor_confirmed_at' => Carbon::now()->subDay(),
        ]);
    }

    private function signIn(User $user, array $extra = [])
    {
        return $this->post('/login', ['username' => $user->username, 'password' => 'password'] + $extra);
    }

    /**
     * A code for another 30-second step than the current one (±1 step is accepted). The library reads the real clock,
     * not Carbon's: travel() does not give a new code, the next step's code does.
     */
    private function codeAt(int $offsetSteps, string $secret = self::SECRET): string
    {
        $g = new \PragmaRX\Google2FA\Google2FA();

        return $g->oathTotp($secret, $g->getTimestamp() + $offsetSteps);
    }

    /** The «remembered» cookie's plain value: the test client encrypts the cookies it sends */
    private function trustCookie($response): string
    {
        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === TwoFactor::TRUST_COOKIE);
        $this->assertNotNull($cookie, 'the «remembered» cookie is set');

        return \Illuminate\Cookie\CookieValuePrefix::remove(decrypt($cookie->getValue(), false));
    }

    // ---- off by default -------------------------------------------------------------------------------------------

    public function test_off_by_default_nobody_is_asked_and_the_page_is_not_there(): void
    {
        $this->assertFalse(TwoFactor::enabled());
        $this->assertSame('0', SettingsCatalog::values()[TwoFactor::SETTING]);
        $user = $this->withTwoFactor(['two_factor_required' => true]);

        $this->signIn($user)->assertRedirect(LoginController::HOME);
        $this->get('/home/list')->assertOk()->assertDontSee('Έλεγχος δύο βημάτων…');
        $this->get('/account/two-factor')->assertNotFound();
    }

    public function test_the_setting_is_in_its_own_section_of_the_settings_page(): void
    {
        $this->assertContains(TwoFactor::SETTING, SettingsCatalog::SECTIONS['security'][4]);
    }

    // ---- the code after the password ------------------------------------------------------------------------------

    public function test_with_2fa_the_password_alone_reaches_only_the_code_page(): void
    {
        $this->on();
        $user = $this->withTwoFactor();

        $this->signIn($user)->assertRedirect(LoginController::HOME);
        $this->assertAuthenticatedAs($user);
        $this->get(LoginController::HOME)->assertRedirect(route('two-factor.challenge'));
        $this->get('/home/list')->assertRedirect(route('two-factor.challenge'));
        $this->get('/users')->assertRedirect(route('two-factor.challenge'));
        $this->get('/two-factor')->assertOk()->assertSee('Κωδικός από την εφαρμογή')
            ->assertDontSee('Έξοδος</button></form>', false)   // no user menu while the code is owed
            ->assertDontSee('id="app-nav"', false);
        $this->get('/about')->assertOk();
    }

    public function test_livewire_requests_are_refused_until_the_code(): void
    {
        $this->on();
        $this->signIn($this->withTwoFactor());

        // Livewire's own endpoint has a per-installation path: any request with its header is answered the same way
        $this->withHeaders(['X-Livewire' => 'true'])->get('/home/list')->assertStatus(401);
    }

    public function test_the_right_code_opens_the_page_that_was_asked_for_with_a_new_session(): void
    {
        $this->on();
        $user = $this->withTwoFactor();
        $this->signIn($user);
        $this->get('/users')->assertRedirect(route('two-factor.challenge'));
        $before = session()->getId();

        $this->post('/two-factor', ['code' => TwoFactor::currentCode(self::SECRET)])->assertRedirect(url('/users'));

        $this->assertNotSame($before, session()->getId());
        $this->assertSame($user->id, session(TwoFactor::PASSED));
        $this->get('/home/list')->assertOk();
        $this->assertNotNull($user->fresh()->two_factor_last_step);
    }

    public function test_a_code_with_spaces_is_accepted(): void
    {
        $this->on();
        $this->signIn($this->withTwoFactor());
        $code = TwoFactor::currentCode(self::SECRET);

        $this->post('/two-factor', ['code' => substr($code, 0, 3).' '.substr($code, 3)])->assertRedirect();
        $this->get('/home/list')->assertOk();
    }

    public function test_a_wrong_code_is_refused_and_logged(): void
    {
        $this->on();
        $user = $this->withTwoFactor();
        $this->signIn($user);

        $this->from('/two-factor')->post('/two-factor', ['code' => '000000'])->assertRedirect('/two-factor')->assertSessionHasErrors('code');
        $this->post('/two-factor', ['code' => 'abcdef'])->assertSessionHasErrors('code');
        $this->get('/home/list')->assertRedirect(route('two-factor.challenge'));
        $this->assertSame(2, AuditEntry::where('action', 'two_factor_failed')->where('entity_id', $user->id)->count());
    }

    public function test_a_code_cannot_be_used_twice(): void
    {
        $this->on();
        $user = $this->withTwoFactor();
        $code = TwoFactor::currentCode(self::SECRET);
        $this->signIn($user);
        $this->post('/two-factor', ['code' => $code])->assertRedirect();
        $this->post('/logout');

        $this->signIn($user);
        $this->post('/two-factor', ['code' => $code])->assertSessionHasErrors('code');
        $this->get('/home/list')->assertRedirect(route('two-factor.challenge'));
    }

    public function test_the_previous_steps_code_is_still_accepted_but_not_older_ones(): void
    {
        $this->on();
        $this->signIn($this->withTwoFactor());

        $this->post('/two-factor', ['code' => $this->codeAt(-3)])->assertSessionHasErrors('code');
        $this->post('/two-factor', ['code' => $this->codeAt(-1)])->assertSessionDoesntHaveErrors();
    }

    public function test_after_five_wrong_codes_even_the_right_one_waits_and_the_wait_is_logged_once(): void
    {
        $this->on();
        $user = $this->withTwoFactor();
        $this->signIn($user);
        for ($i = 0; $i < TwoFactor::MAX_PER_MINUTE; $i++) {
            $this->post('/two-factor', ['code' => '000000']);
        }

        $this->post('/two-factor', ['code' => TwoFactor::currentCode(self::SECRET)])->assertSessionHasErrors('code');
        $this->post('/two-factor', ['code' => TwoFactor::currentCode(self::SECRET)])->assertSessionHasErrors('code');
        $this->get('/home/list')->assertRedirect(route('two-factor.challenge'));
        $this->assertSame(1, AuditEntry::where('action', 'two_factor_locked')->where('entity_id', $user->id)->count());

        $this->travel(61)->seconds();
        $this->post('/two-factor', ['code' => TwoFactor::currentCode(self::SECRET)])->assertSessionDoesntHaveErrors();
    }

    /**
     * Z33 (C1): a code's try is counted before the code is checked, so codes sent at the same moment cannot all pass the
     * counter; a right code gives its try back (only wrong ones count, as before)
     */
    public function test_a_code_s_try_is_counted_before_the_code_is_checked(): void
    {
        $user = $this->withTwoFactor();
        for ($i = 0; $i < TwoFactor::MAX_PER_MINUTE; $i++) {
            $this->assertSame(0, TwoFactor::reserveTry($user), 'the 5 tries of the minute');   // none checked yet
        }
        $this->assertGreaterThan(0, TwoFactor::reserveTry($user), 'a sixth at the same moment waits');

        \Illuminate\Support\Facades\RateLimiter::clear('two-factor:'.$user->id);
        \Illuminate\Support\Facades\RateLimiter::clear('two-factor-period:'.$user->id);
        $this->on();
        $this->signIn($user);
        $this->post('/two-factor', ['code' => TwoFactor::currentCode(self::SECRET)])->assertSessionDoesntHaveErrors();
        $this->assertSame(0, \Illuminate\Support\Facades\RateLimiter::attempts('two-factor-period:'.$user->id), 'a right code counts nothing');
    }

    /** Review of Z33 (R1): a counter another request held too long is not given a try back that it never counted */
    public function test_a_counter_held_by_another_request_loses_no_try(): void
    {
        $user = $this->withTwoFactor();
        TwoFactor::reserveTry($user);
        TwoFactor::reserveTry($user);   // two wrong codes
        \Illuminate\Support\Facades\Cache::lock('counter:'.sha1('two-factor-period:'.$user->id), 5)->get();   // a stalled request
        \Illuminate\Support\Sleep::fake(syncWithCarbon: true);

        $this->assertGreaterThan(0, TwoFactor::reserveTry($user), 'a counter that cannot be changed refuses');
        $this->assertSame(2, \Illuminate\Support\Facades\RateLimiter::attempts('two-factor:'.$user->id));
        $this->assertSame(2, \Illuminate\Support\Facades\RateLimiter::attempts('two-factor-period:'.$user->id), 'the two wrong codes stay counted');
    }

    // ---- every way into a session needs the code -----------------------------------------------------------------

    public function test_a_session_without_the_code_reaches_nothing_whatever_signed_it_in(): void
    {
        $this->on();
        $user = $this->withTwoFactor();

        // as «Να με θυμάσαι» or any other sign-in would leave it: signed in, no code in this session
        $this->actingAs($user)->get('/home/list')->assertRedirect(route('two-factor.challenge'));
    }

    public function test_the_password_reset_link_does_not_skip_the_code(): void
    {
        $this->on();
        $user = $this->withTwoFactor(['email' => 'me@example.test']);
        $token = Password::broker()->createToken($user);

        $this->post('/password/reset', ['token' => $token, 'username' => $user->username,
            'password' => 'νέος-κωδικός-1', 'password_confirmation' => 'νέος-κωδικός-1'])->assertRedirect('/home/list');
        $this->get('/home/list')->assertRedirect(route('two-factor.challenge'));
    }

    public function test_an_inactive_user_is_signed_out_before_the_code_page(): void
    {
        $this->on();
        $user = $this->withTwoFactor();
        $this->signIn($user);
        $user->forceFill(['active' => null])->saveQuietly();
        $this->app['auth']->forgetGuards();   // the next request reads the user again, as a real one does

        $this->get('/two-factor')->assertRedirect('/login');
        $this->assertGuest();
    }

    // ---- remembering the computer ---------------------------------------------------------------------------------

    public function test_a_remembered_computer_is_not_asked_for_five_days(): void
    {
        $this->on();
        $user = $this->withTwoFactor();
        $this->signIn($user);
        $response = $this->post('/two-factor', ['code' => TwoFactor::currentCode(self::SECRET), 'remember_device' => '1']);
        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === TwoFactor::TRUST_COOKIE);
        $this->assertEqualsWithDelta(time() + 5 * 86400, $cookie->getExpiresTime(), 5);
        $value = $this->trustCookie($response);
        $this->post('/logout');

        $this->signIn($user);
        $this->withCookie(TwoFactor::TRUST_COOKIE, $value)->get('/home/list')->assertOk();

        $this->post('/logout');
        $this->travel(5)->days();
        $this->travel(1)->minutes();
        $this->signIn($user);
        $this->withCookie(TwoFactor::TRUST_COOKIE, $value)->get('/home/list')->assertRedirect(route('two-factor.challenge'));
    }

    public function test_the_remembered_computer_is_forgotten_when_the_key_changes(): void
    {
        $this->on();
        $user = $this->withTwoFactor();
        $this->signIn($user);
        $response = $this->post('/two-factor', ['code' => TwoFactor::currentCode(self::SECRET), 'remember_device' => '1']);
        $value = $this->trustCookie($response);
        $this->post('/logout');

        $user->forceFill(['two_factor_secret' => 'KRSXG5CTMVRXEZLUKRSXG5CTMVRXEZLU'])->saveQuietly();
        $this->signIn($user);
        $this->withCookie(TwoFactor::TRUST_COOKIE, $value)->get('/home/list')->assertRedirect(route('two-factor.challenge'));
    }

    public function test_another_users_remembered_computer_does_not_count(): void
    {
        $this->on();
        $first = $this->withTwoFactor();
        $second = $this->withTwoFactor();
        $this->signIn($first);
        $response = $this->post('/two-factor', ['code' => TwoFactor::currentCode(self::SECRET), 'remember_device' => '1']);
        $value = $this->trustCookie($response);
        $this->post('/logout');

        $this->signIn($second);
        $this->withCookie(TwoFactor::TRUST_COOKIE, $value)->get('/home/list')->assertRedirect(route('two-factor.challenge'));
    }

    // ---- setting it up --------------------------------------------------------------------------------------------

    public function test_required_by_the_administrator_the_set_up_comes_right_after_the_password(): void
    {
        $this->on();
        $user = User::factory()->writer()->create(['two_factor_required' => true]);
        $this->signIn($user);

        $this->get('/home/list')->assertRedirect(route('two-factor.setup'));
        $this->get('/two-factor')->assertRedirect(route('two-factor.setup'));
        $page = $this->get('/two-factor/setup')->assertOk()->assertSee('Ο Διαχειριστής ζήτησε')->assertSee('<svg', false);
        $secret = str_replace(' ', '', session(TwoFactor::PENDING));
        $page->assertSee(TwoFactor::grouped($secret));

        $this->post('/two-factor/setup', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/two-factor/setup', ['code' => TwoFactor::currentCode($secret)])->assertRedirect(url('/home/list'));

        $user->refresh();
        $this->assertTrue($user->hasTwoFactor());
        $this->assertSame($secret, $user->two_factor_secret);
        $this->get('/home/list')->assertOk();
        $this->assertTrue(AuditEntry::where('action', 'two_factor_enabled')->where('entity_id', $user->id)->exists());
    }

    public function test_a_user_turns_it_on_and_off_from_the_own_page(): void
    {
        $this->on();
        $user = $this->writer();
        $this->signIn($user);
        $this->get('/home/list')->assertOk()->assertSee('Έλεγχος δύο βημάτων…');
        $this->get('/account/two-factor')->assertOk()->assertSee('Δεν είναι ενεργός');

        $this->get('/two-factor/setup')->assertOk()->assertDontSee('Ο Διαχειριστής ζήτησε');
        $secret = session(TwoFactor::PENDING);
        // the same code sent again below: asking the clock twice gave a new, unused code when a 30-second step ended
        // between the two lines (seen in CI on #335)
        $setupCode = TwoFactor::currentCode($secret);
        $this->post('/two-factor/setup', ['code' => $setupCode])
            ->assertRedirect(route('two-factor.settings'))->assertSessionHas('status');
        $this->assertTrue($user->fresh()->hasTwoFactor());
        $this->get('/home/list')->assertOk();   // this session already gave the code

        $this->post('/account/two-factor/disable', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/account/two-factor/disable', ['code' => $setupCode])->assertSessionHasErrors('code');   // used already
        $this->post('/account/two-factor/disable', ['code' => $this->codeAt(1, $secret)])->assertRedirect(route('two-factor.settings'));
        $this->assertFalse($user->fresh()->hasTwoFactor());
        $this->assertTrue(AuditEntry::where('action', 'two_factor_disabled')->where('entity_id', $user->id)->exists());
    }

    public function test_a_required_one_cannot_be_turned_off_by_the_user(): void
    {
        $this->on();
        $user = $this->withTwoFactor(['two_factor_required' => true]);
        $this->signIn($user);
        $this->post('/two-factor', ['code' => TwoFactor::currentCode(self::SECRET)]);

        $this->get('/account/two-factor')->assertOk()->assertSee('υποχρεωτικό')->assertDontSee('Απενεργοποίηση</button>', false);
        $this->post('/account/two-factor/disable', ['code' => $this->codeAt(1)])->assertSessionHasErrors('code');
        $this->assertTrue($user->fresh()->hasTwoFactor());
    }

    public function test_the_key_is_stored_encrypted_and_never_shown_or_logged(): void
    {
        $user = $this->withTwoFactor();

        $raw = DB::table('users')->where('id', $user->id)->value('two_factor_secret');
        $this->assertNotSame(self::SECRET, $raw);
        $this->assertStringNotContainsString(self::SECRET, $raw);
        $this->assertArrayNotHasKey('two_factor_secret', $user->toArray());
        $user->forceFill(['two_factor_secret' => 'KRSXG5CTMVRXEZLUKRSXG5CTMVRXEZLU', 'name' => 'Άλλο όνομα'])->save();
        $this->assertStringNotContainsString('KRSXG5', json_encode(AuditEntry::latest('id')->first()->changes));
    }

    // ---- the administrator ----------------------------------------------------------------------------------------

    public function test_the_administrator_requires_it_per_user_and_it_is_logged(): void
    {
        $this->on();
        $admin = $this->admin();
        $user = $this->writer();

        Livewire::actingAs($admin)->test(UserAdmin::class)->call('edit', $user->id)
            ->assertSee('Έλεγχος δύο βημάτων υποχρεωτικός')
            ->set('form.two_factor_required', true)->call('save')->assertHasNoErrors();

        $this->assertTrue($user->fresh()->two_factor_required);
        $this->assertTrue(AuditEntry::where('action', 'updated')->where('entity_type', 'user')->where('entity_id', $user->id)
            ->get()->contains(fn ($e) => array_key_exists('two_factor_required', (array) $e->changes)));
    }

    public function test_the_administrator_resets_a_lost_phone(): void
    {
        $this->on();
        $admin = $this->admin();
        $user = $this->withTwoFactor(['two_factor_required' => true]);

        Livewire::actingAs($admin)->test(UserAdmin::class)->call('edit', $user->id)
            ->assertSee('Επαναφορά (χάθηκε το κινητό)')->call('resetTwoFactor', $user->id);

        $this->assertFalse($user->fresh()->hasTwoFactor());
        $this->assertTrue($user->fresh()->two_factor_required, 'still required: set up again at the next sign-in');
        $this->assertSame($admin->id, AuditEntry::where('action', 'two_factor_reset')->where('entity_id', $user->id)->value('user_id'));

        $this->post('/logout');
        $this->signIn($user);
        $this->get('/home/list')->assertRedirect(route('two-factor.setup'));
    }

    public function test_only_administrators_reset_it(): void
    {
        $user = $this->withTwoFactor();

        Livewire::actingAs($this->writer())->test(UserAdmin::class)->assertForbidden();
        $this->assertTrue($user->fresh()->hasTwoFactor());
    }

    public function test_the_command_resets_the_last_administrator(): void
    {
        $admin = User::factory()->admin()->create(['two_factor_secret' => self::SECRET, 'two_factor_confirmed_at' => Carbon::now()]);

        $this->artisan('users:reset-2fa', ['username' => $admin->username])->assertSuccessful();
        $this->artisan('users:reset-2fa', ['username' => 'nobody'])->assertFailed();

        $this->assertFalse($admin->fresh()->hasTwoFactor());
        $this->assertTrue(AuditEntry::where('action', 'two_factor_reset')->where('entity_id', $admin->id)->exists());
    }

    // ---- a new APP_KEY on the server ------------------------------------------------------------------------------

    /** a key stored as an older APP_KEY left it: it cannot be decrypted any more */
    private function withOldKeysSecret(array $attributes = []): User
    {
        $user = $this->withTwoFactor($attributes);
        $old = new \Illuminate\Encryption\Encrypter(random_bytes(32), 'AES-256-CBC');
        DB::table('users')->where('id', $user->id)->update(['two_factor_secret' => $old->encrypt(self::SECRET, false)]);

        return $user->fresh();
    }

    public function test_after_a_new_app_key_the_code_page_says_to_ask_for_a_reset_and_nothing_breaks(): void
    {
        $this->on();
        $user = $this->withOldKeysSecret();
        $this->assertTrue($user->hasTwoFactor());

        $this->signIn($user);
        $this->get('/home/list')->assertRedirect(route('two-factor.challenge'));
        $this->get('/two-factor')->assertOk()->assertSee('πρέπει να ρυθμιστεί ξανά');
        $this->post('/two-factor', ['code' => TwoFactor::currentCode(self::SECRET)])->assertSessionHasErrors('code');
        $this->get('/home/list')->assertRedirect(route('two-factor.challenge'));
    }

    public function test_after_a_new_app_key_the_command_resets_everyone(): void
    {
        $this->on();
        $first = $this->withOldKeysSecret(['two_factor_required' => true]);
        $second = $this->withOldKeysSecret();
        $without = $this->writer();

        $this->artisan('users:reset-2fa', ['--all' => true])->expectsOutputToContain('reset for 2 users')->assertSuccessful();
        $this->artisan('users:reset-2fa')->assertFailed();

        $this->assertFalse($first->fresh()->hasTwoFactor());
        $this->assertFalse($second->fresh()->hasTwoFactor());
        $this->assertSame(2, AuditEntry::where('action', 'two_factor_reset')->count());
        $this->signIn($first);
        $this->get('/home/list')->assertRedirect(route('two-factor.setup'));
        $this->post('/logout');
        $this->signIn($without);
        $this->get('/home/list')->assertOk();
    }

    // ---- review of S06: two requests at the same moment ----------------------------------------------------------

    public function test_a_step_is_taken_once_even_by_a_request_that_read_the_user_before(): void
    {
        $user = $this->withTwoFactor(['two_factor_last_step' => 100]);
        $stale = User::find($user->id);   // a second request, loaded before the first one saved

        $this->assertTrue(TwoFactor::consumeStep($user, 101));
        $this->assertFalse(TwoFactor::consumeStep($stale, 101), 'the same code in the other request');
        $this->assertFalse(TwoFactor::consumeStep($stale, 100), 'an older step never overwrites a newer one');
        $this->assertSame(101, $user->fresh()->two_factor_last_step);
        $this->assertTrue(TwoFactor::consumeStep($stale, 102));
    }

    public function test_the_code_page_refuses_a_code_another_request_just_took(): void
    {
        $this->on();
        $user = $this->withTwoFactor();
        $this->signIn($user);
        $g = new \PragmaRX\Google2FA\Google2FA();
        // the other request took the current step between this one's check and its save
        DB::table('users')->where('id', $user->id)->update(['two_factor_last_step' => $g->getTimestamp() + 1]);

        $this->post('/two-factor', ['code' => TwoFactor::currentCode(self::SECRET)])->assertSessionHasErrors('code');
        $this->get('/home/list')->assertRedirect(route('two-factor.challenge'));
    }

    public function test_a_second_set_up_sent_at_the_same_moment_does_not_replace_the_key(): void
    {
        $this->on();
        $user = $this->writer();
        $this->signIn($user);
        $this->get('/two-factor/setup');
        $secret = session(TwoFactor::PENDING);
        // another request of the same user confirmed another key first
        // (a copy of the row, so the signed-in user this request holds still has none, as a simultaneous request would)
        User::find($user->id)->forceFill(['two_factor_secret' => 'KRSXG5CTMVRXEZLUKRSXG5CTMVRXEZLU', 'two_factor_confirmed_at' => Carbon::now()])->saveQuietly();

        $this->post('/two-factor/setup', ['code' => TwoFactor::currentCode($secret)])->assertRedirect(route('two-factor.settings'));
        $this->assertSame('KRSXG5CTMVRXEZLUKRSXG5CTMVRXEZLU', $user->fresh()->two_factor_secret);
    }
}

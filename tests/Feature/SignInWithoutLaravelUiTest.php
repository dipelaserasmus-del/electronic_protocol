<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\LoginController;
use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Password;

/**
 * S05 (owner, 2026-12-03): sign-in, sign-out, the new password and the first registration run on Laravel's own Auth,
 * RateLimiter and password broker; laravel/ui is gone. These tests pin what its traits did and the app relied on.
 */
class SignInWithoutLaravelUiTest extends FeatureTestCase
{
    public function test_laravel_ui_is_not_installed(): void
    {
        $this->assertFalse(class_exists(\Laravel\Ui\UiServiceProvider::class));
        $this->assertFalse(trait_exists(\Illuminate\Foundation\Auth\AuthenticatesUsers::class));
    }

    public function test_sign_in_goes_to_the_update_check_with_a_new_session(): void
    {
        $user = $this->writer();
        $this->get('/login');
        $before = session()->getId();

        $this->post('/login', ['username' => $user->username, 'password' => 'password'])
            ->assertRedirect(LoginController::HOME);

        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($before, session()->getId(), 'a new session id against session fixation');
        $this->assertNotNull(session('auth.password_confirmed_at'));
    }

    public function test_sign_in_returns_to_the_page_that_was_asked_for(): void
    {
        $user = $this->writer();
        $this->get('/home/list')->assertRedirect('/login');

        $this->post('/login', ['username' => $user->username, 'password' => 'password'])->assertRedirect('/home/list');
    }

    public function test_remember_me_sets_the_remember_cookie_only_when_ticked(): void
    {
        $user = $this->writer();

        $without = $this->post('/login', ['username' => $user->username, 'password' => 'password']);
        $this->assertNull($this->rememberCookie($without));
        $this->post('/logout');

        $with = $this->post('/login', ['username' => $user->username, 'password' => 'password', 'remember' => 'on']);
        $this->assertNotNull($this->rememberCookie($with));
    }

    public function test_an_inactive_account_and_a_wrong_password_get_the_same_answer(): void
    {
        $inactive = User::factory()->writer()->create(['active' => null]);
        $active = $this->writer();

        $this->from('/login')->post('/login', ['username' => $inactive->username, 'password' => 'password'])
            ->assertRedirect('/login')->assertSessionHasErrors(['username' => trans('auth.failed')]);
        $this->from('/login')->post('/login', ['username' => $active->username, 'password' => 'wrong'])
            ->assertSessionHasErrors(['username' => trans('auth.failed')]);
        $this->assertGuest();
    }

    public function test_the_sixth_wrong_password_in_a_minute_waits_and_fires_the_lockout_event(): void
    {
        Event::fake([Lockout::class]);
        $user = $this->writer();
        for ($i = 0; $i < LoginController::MAX_ATTEMPTS; $i++) {
            $this->post('/login', ['username' => $user->username, 'password' => 'wrong']);
        }

        $this->post('/login', ['username' => $user->username, 'password' => 'password'])->assertStatus(302)
            ->assertSessionHasErrors('username');
        $this->assertGuest();
        Event::assertDispatched(Lockout::class);
    }

    public function test_sign_out_ends_the_session_and_goes_to_the_first_page(): void
    {
        $this->actingAs($this->writer());

        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_a_new_password_signs_in_opens_the_list_and_fires_the_event(): void
    {
        Event::fake([PasswordReset::class]);
        $user = User::factory()->writer()->create(['email' => 'me@example.test']);
        $oldRemember = $user->remember_token;
        $token = Password::broker()->createToken($user);

        $this->post('/password/reset', ['token' => $token, 'username' => $user->username,
            'password' => 'νέος-κωδικός-1', 'password_confirmation' => 'νέος-κωδικός-1'])
            ->assertRedirect('/home/list')->assertSessionHas('status', trans(Password::PASSWORD_RESET));

        $this->assertAuthenticatedAs($user);
        $user->refresh();
        $this->assertTrue(password_verify('νέος-κωδικός-1', $user->password));
        $this->assertNotSame($oldRemember, $user->remember_token, 'remembered computers must sign in again');
        Event::assertDispatched(PasswordReset::class);
    }

    public function test_a_new_password_needs_the_confirmation_and_eight_characters(): void
    {
        $user = User::factory()->writer()->create(['email' => 'me@example.test']);
        $token = Password::broker()->createToken($user);

        $this->from('/password/reset')->post('/password/reset', ['token' => $token, 'username' => $user->username,
            'password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->from('/password/reset')->post('/password/reset', ['token' => $token, 'username' => $user->username,
            'password' => 'long-enough-1', 'password_confirmation' => 'other-value-1'])->assertSessionHasErrors('password');
        $this->assertGuest();
    }

    public function test_the_first_registration_signs_in_and_fires_the_event(): void
    {
        Event::fake([Registered::class]);

        $this->post('/register', [
            'name' => 'Πρώτος Διαχειριστής', 'username' => 'first', 'email' => 'first@school.test',
            'password' => 'secret123', 'password_confirmation' => 'secret123',
        ])->assertRedirect('/home/list');

        $this->assertAuthenticatedAs(User::where('username', 'first')->first());
        Event::assertDispatched(Registered::class);
    }

    private function rememberCookie($response): ?string
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if (str_starts_with($cookie->getName(), 'remember_web_')) {
                return $cookie->getValue();
            }
        }

        return null;
    }
}

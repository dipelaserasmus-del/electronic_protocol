<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Z35 (P8, penetration test): «Να με θυμάσαι» gave a cookie of 400 days (Laravel's default), which signs the browser
 * in again long after its session expired: on a shared office PC, or for whoever copied the cookie, for over a year.
 * Now AUTH_REMEMBER_DAYS (default 30), and 0 turns the box off.
 */
class RememberMeTest extends FeatureTestCase
{
    private function signIn(User $user): \Illuminate\Testing\TestResponse
    {
        return $this->from('/login')->post('/login', ['username' => $user->username, 'password' => 'σωστός', 'remember' => 'on']);
    }

    private function recaller(\Illuminate\Testing\TestResponse $response): ?\Symfony\Component\HttpFoundation\Cookie
    {
        return $response->getCookie(Auth::guard('web')->getRecallerName(), false);
    }

    public function test_the_remember_cookie_lasts_30_days_by_default(): void
    {
        $this->assertSame(30, config('auth.remember_days'));
        $cookie = $this->recaller($this->signIn(User::factory()->writer()->create(['password' => bcrypt('σωστός')]))->assertRedirect());

        $this->assertNotNull($cookie, 'a «Να με θυμάσαι» cookie is given');
        $this->assertEqualsWithDelta(time() + 30 * 86400, $cookie->getExpiresTime(), 120, 'it lasts 30 days, not 400');
        $this->assertTrue($cookie->isHttpOnly());
    }

    public function test_the_days_come_from_the_setting(): void
    {
        config(['auth.guards.web.remember' => 7 * 24 * 60, 'auth.remember_days' => 7]);   // as AUTH_REMEMBER_DAYS=7
        Auth::forgetGuards();
        $cookie = $this->recaller($this->signIn(User::factory()->writer()->create(['password' => bcrypt('σωστός')])));

        $this->assertEqualsWithDelta(time() + 7 * 86400, $cookie->getExpiresTime(), 120);
    }

    public function test_zero_turns_it_off(): void
    {
        config(['auth.remember_days' => 0]);
        $this->get('/login')->assertOk()->assertDontSee('Να με θυμάσαι')->assertDontSee('name="remember"', false);

        $user = User::factory()->writer()->create(['password' => bcrypt('σωστός')]);
        $response = $this->signIn($user)->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->assertNull($this->recaller($response), 'no cookie, even when the box is sent anyway');
        $this->assertNull($user->fresh()->remember_token);
    }

    public function test_the_template_s_value_is_read_as_the_config_reads_it(): void
    {
        foreach (['' => 30, '0' => 0, '14' => 14, '-3' => 0, 'x' => 30] as $written => $days) {
            putenv("AUTH_REMEMBER_DAYS=$written");
            $_ENV['AUTH_REMEMBER_DAYS'] = $_SERVER['AUTH_REMEMBER_DAYS'] = (string) $written;
            try {
                $config = require base_path('config/auth.php');
            } finally {
                putenv('AUTH_REMEMBER_DAYS');
                unset($_ENV['AUTH_REMEMBER_DAYS'], $_SERVER['AUTH_REMEMBER_DAYS']);
            }
            $this->assertSame($days, $config['remember_days'], "AUTH_REMEMBER_DAYS=$written");
            $this->assertSame(max(1, $days) * 1440, $config['guards']['web']['remember']);
        }
    }

    /** Another browser: no session, nobody signed in */
    private function freshBrowser(): void
    {
        Auth::forgetGuards();
        $this->flushSession();
        $this->defaultCookies = $this->unencryptedCookies = [];
    }

    /** A browser with only the «Να με θυμάσαι» cookie (no session) opens a page: is it signed in? */
    private function signedInWithOnly(string $cookie): bool
    {
        $this->freshBrowser();
        $response = $this->withUnencryptedCookie(Auth::guard('web')->getRecallerName(), $cookie)->get('/home/list');
        $signedIn = Auth::guard('web')->check();
        $this->assertSame($signedIn, ! str_ends_with((string) $response->headers->get('Location'), '/login'));
        $this->defaultCookies = $this->unencryptedCookies = [];

        return $signedIn;
    }

    /**
     * Z36 (review of Z35 P8): the days bind the server too. The cookie's own expiry binds only the browser that got
     * it; a copied cookie (the same value sent by another program) was accepted for as long as the token stayed.
     */
    public function test_a_copied_cookie_signs_nobody_in_after_the_days(): void
    {
        $user = User::factory()->writer()->create(['password' => bcrypt('σωστός')]);
        $cookie = $this->recaller($this->signIn($user))->getValue();
        $this->assertNotNull($user->fresh()->remember_set_at, 'the time the token was made');

        $this->travel(29)->days();
        $this->assertTrue($this->signedInWithOnly($cookie), 'within the days');

        $this->travel(2)->days();
        $this->assertFalse($this->signedInWithOnly($cookie), 'after the days');
        $this->assertNull($user->fresh()->remember_token, 'the old token is dropped');

        // the user signs in again with the box: a new token, and its own 30 days
        $this->freshBrowser();
        $fresh = $this->recaller($this->signIn($user))->getValue();
        $this->assertTrue($this->signedInWithOnly($fresh));
        $this->assertFalse($this->signedInWithOnly($cookie));
    }

    public function test_a_password_sign_in_never_reuses_an_old_token(): void
    {
        $user = User::factory()->writer()->create(['password' => bcrypt('σωστός')]);
        $first = $this->recaller($this->signIn($user))->getValue();
        $old = $user->fresh()->remember_token;

        $this->travel(31)->days();
        $this->freshBrowser();
        $this->signIn($user)->assertRedirect();   // another PC, with the box: the first cookie must not come back to life
        $this->assertAuthenticatedAs($user);

        $this->assertNotSame($old, $user->fresh()->remember_token);
        $this->assertEqualsWithDelta(now()->timestamp, $user->fresh()->remember_set_at->timestamp, 5);
        $this->assertFalse($this->signedInWithOnly($first));
    }

    public function test_a_token_made_before_this_check_has_no_time_and_is_refused(): void
    {
        $user = User::factory()->writer()->create(['password' => bcrypt('σωστός')]);
        $cookie = $this->recaller($this->signIn($user))->getValue();
        $this->assertTrue($this->signedInWithOnly($cookie));
        \Illuminate\Support\Facades\DB::table('users')->where('id', $user->id)->update(['remember_set_at' => null]);

        $this->assertFalse($this->signedInWithOnly($cookie));
    }

    public function test_signing_out_drops_the_token_and_zero_refuses_every_cookie(): void
    {
        $user = User::factory()->writer()->create(['password' => bcrypt('σωστός')]);
        $cookie = $this->recaller($this->signIn($user))->getValue();
        $this->post('/logout');
        $this->assertNull($user->fresh()->remember_token);
        $this->assertNull($user->fresh()->remember_set_at);
        $this->assertFalse($this->signedInWithOnly($cookie));

        $this->freshBrowser();
        $cookie = $this->recaller($this->signIn($user))->getValue();
        $this->assertTrue($this->signedInWithOnly($cookie));
        config(['auth.remember_days' => 0]);   // the owner turns it off: cookies already given stop at once
        $this->assertFalse($this->signedInWithOnly($cookie));
    }

    public function test_the_tokens_time_is_not_in_the_audit_log(): void
    {
        $user = User::factory()->writer()->create(['password' => bcrypt('σωστός')]);
        $this->signIn($user);
        $this->post('/logout');
        $this->assertSame(0, \App\Models\AuditEntry::query()->where('changes', 'like', '%remember%')->count());
    }

    /** Between a code update and its `migrate` (no column yet) signing in and out works as before */
    public function test_without_the_column_it_works_as_before(): void
    {
        $user = User::factory()->writer()->create(['password' => bcrypt('σωστός')]);
        // as RememberLimit::ready() answers without the column (no DDL here: it would end the test's transaction)
        (new \ReflectionProperty(\App\Services\Auth\RememberLimit::class, 'ready'))->setValue(null, false);
        try {
            $cookie = $this->recaller($this->signIn($user)->assertRedirect())->getValue();
            $this->assertTrue($this->signedInWithOnly($cookie));
            $this->post('/logout')->assertRedirect();
            $this->assertGuest();
            $this->assertNull($user->fresh()->remember_set_at, 'nothing written to a column that is not there');
        } finally {
            \App\Services\Auth\RememberLimit::reset();
        }
    }
}

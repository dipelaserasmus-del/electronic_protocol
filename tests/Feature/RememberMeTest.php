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
}

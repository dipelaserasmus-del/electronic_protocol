<?php

namespace Tests\Feature;

use App\Models\AuditEntry;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Services\Auth\SignInCounters;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

/**
 * Z17a (second security review): sign-in by scripts (password spraying, one name from many addresses), the reset of
 * a password by e-mail (accounts sharing an e-mail, other sessions), sessions kept alive, sign-out without a session.
 */
class SignInLimitsTest extends FeatureTestCase
{
    private function wrong(string $username, string $ip = '10.0.0.1'): \Illuminate\Testing\TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->from('/login')
            ->post('/login', ['username' => $username, 'password' => 'λάθος-κωδικός']);
    }

    private function right(User $user, string $ip = '10.0.0.1'): \Illuminate\Testing\TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->from('/login')
            ->post('/login', ['username' => $user->username, 'password' => 'σωστός-κωδικός']);
    }

    private function account(): User
    {
        return User::factory()->writer()->create(['password' => bcrypt('σωστός-κωδικός')]);
    }

    public function test_one_address_trying_many_user_names_is_stopped(): void
    {
        config(['auth.login_limits.per_ip' => 4]);
        $victim = $this->account();
        foreach (['anna', 'babis', 'giorgos', 'dimitra'] as $name) {
            $this->wrong($name)->assertSessionHasErrors('username');   // one wrong password each: the «user name + address» counter never fills
        }

        $this->right($victim)->assertSessionHasErrors('username');
        $this->assertGuest();
        $this->assertStringContainsString('δευτερόλεπτα', session('errors')->first('username'));

        $this->right($victim, '10.0.0.2')->assertRedirect();   // another address is not affected
        $this->assertAuthenticatedAs($victim);
    }

    public function test_one_user_name_tried_from_many_addresses_is_stopped(): void
    {
        config(['auth.login_limits.per_user' => 4]);
        $victim = $this->account();
        foreach (['10.0.0.1', '10.0.0.2', '10.0.0.3', '10.0.0.4'] as $ip) {
            $this->wrong(strtoupper($victim->username), $ip);   // the letter case does not give a new counter
        }

        $this->right($victim, '10.0.0.9')->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    /** Review of Z17a: a typed name equal to a counter's prefix gave the «user name + address» key the per-address key's value */
    public function test_a_typed_name_cannot_share_a_counter_with_the_address(): void
    {
        config(['auth.login_limits.per_ip' => 3]);
        $victim = $this->account();
        for ($i = 0; $i < 3; $i++) {
            $this->wrong('login-ip');   // before the fix: one shared counter, forgotten after a minute
            $this->travel(61)->seconds();   // the one-minute «user name + address» counter runs out each time
        }

        $this->right($victim)->assertSessionHasErrors('username');   // 3 wrong from one address in 15 minutes: full
        $this->assertGuest();
    }

    /**
     * Z33 (C2, third security review): MySQL's collation finds the account «sysadm» for the typed name «ßysadm» (ß = s),
     * while the counter's key turned ß into «ss»: each spelling had a counter of its own for the same password. The
     * counter now belongs to the account the name finds.
     */
    public function test_another_spelling_of_the_same_account_counts_on_the_same_counter(): void
    {
        config(['auth.login_limits.per_user' => 4]);
        $victim = User::factory()->writer()->create(['username' => 'sysadm', 'password' => bcrypt('σωστός-κωδικός')]);
        $this->assertSame($victim->id, User::where('username', 'ßyßadm')->value('id'), 'the database takes ß for s');
        foreach (['sysadm' => '10.0.0.1', 'ßysadm' => '10.0.0.2', 'syßadm' => '10.0.0.3', 'ßyßadm' => '10.0.0.4'] as $name => $ip) {
            $this->wrong($name, $ip)->assertSessionHasErrors('username');
        }

        $this->right($victim, '10.0.0.9')->assertSessionHasErrors('username');   // 4 wrong for this account: full
        $this->assertGuest();
    }

    /**
     * Review of Z33 (R2): a name with an account counted for the account (the database's comparison: «ß» = «s»), a name
     * without one as transliterated («ß» = «ss»): five wrong tries for «sfoo» and one for «ßfoo» were refused only when
     * «sfoo» existed, so the answer told a script which user names exist. Every name now counts the database's way.
     */
    public function test_the_counters_do_not_tell_whether_a_user_name_exists(): void
    {
        $this->freezeTime();   // the same seconds in both answers
        User::factory()->writer()->create(['username' => 'sfoo']);
        $answers = [];
        foreach (['sfoo' => '10.0.0.1', 'sbar' => '10.0.0.2'] as $name => $ip) {   // «sbar» has no account
            for ($i = 0; $i < SignInCounters::MAX_ATTEMPTS; $i++) {
                $this->wrong($name, $ip);
            }
            $this->wrong('ß'.substr($name, 1), $ip)->assertSessionHasErrors('username');
            $answers[$name] = session('errors')->first('username');
        }

        $this->assertStringContainsString('δευτερόλεπτα', $answers['sfoo'], 'the sixth try for the account waits');
        $this->assertSame($answers['sfoo'], $answers['sbar'], 'the same answer for a name without an account');
    }

    /**
     * Review of Z33 (R1): a counter another request held too long was not raised, yet the refused try was given back on
     * every counter, that one too: a wrong try recorded by another request was lost (the counters got looser). Only
     * what this try counted is given back.
     */
    public function test_a_counter_held_by_another_request_loses_no_try(): void
    {
        $victim = $this->account();
        $this->wrong($victim->username, '10.0.0.1');
        $this->wrong($victim->username, '10.0.0.2');
        $keys = array_keys(SignInCounters::for(\Illuminate\Http\Request::create('/login', 'POST', ['username' => $victim->username], server: ['REMOTE_ADDR' => '10.0.0.3'])));
        $counts = fn () => array_map(fn ($key) => \Illuminate\Support\Facades\RateLimiter::attempts($key), $keys);
        $this->assertSame([0, 2, 0], $counts(), '«name + address», name, address');

        // another request stopped (stalled, killed) inside its change of the per-name counter: its lock lives 5 seconds
        \Illuminate\Support\Facades\Cache::lock('counter:'.sha1($keys[1]), 5)->get();
        \Illuminate\Support\Sleep::fake(syncWithCarbon: true);   // the waits for the lock pass the clock on
        $this->right($victim, '10.0.0.3')->assertSessionHasErrors('username');
        $this->assertGuest();

        $this->assertSame([0, 2, 0], $counts(), 'the refused try is given back where it was counted, nowhere else');
    }

    /**
     * Z33 (C1, third security review): a try is counted before the password is checked, so tries sent at the same
     * moment cannot all pass a counter that none of them has raised yet; a right password then takes its try back.
     */
    public function test_a_try_is_counted_before_the_password_is_checked(): void
    {
        $victim = $this->account();
        $seen = [];
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Attempting::class, function () use (&$seen) {
            $seen[] = array_map(fn ($key) => \Illuminate\Support\Facades\RateLimiter::attempts($key), array_keys(SignInCounters::for(request())));
        });

        $this->wrong($victim->username);
        $this->assertSame([[1, 1, 1]], $seen, 'counted while the password is being checked');

        $this->right($victim)->assertRedirect();
        $this->assertSame([2, 2, 2], $seen[1]);
        $after = array_map(fn ($key) => \Illuminate\Support\Facades\RateLimiter::attempts($key),
            array_keys(SignInCounters::for(\Illuminate\Http\Request::create('/login', 'POST', ['username' => $victim->username], server: ['REMOTE_ADDR' => '10.0.0.1']))));
        $this->assertSame([0, 1, 1], $after, 'the right password counts nothing; the «name + address» minute is cleared');
    }

    /**
     * Z33 (C1): the file cache's increment is a read and then a write, so parallel tries overwrote each other's count.
     * Six processes at once, each counting 40 tries on one key of a file cache: every try is counted.
     */
    public function test_tries_counted_at_the_same_moment_are_all_counted(): void
    {
        $dir = sys_get_temp_dir().'/ep-counters-'.bin2hex(random_bytes(4));
        mkdir($dir);
        try {
            $base = base_path();
            file_put_contents("$dir/count.php", <<<PHP
                <?php
                require '$base/vendor/autoload.php';
                \$app = require '$base/bootstrap/app.php';
                \$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
                config(['cache.default' => 'file', 'cache.stores.file.path' => '$dir/cache', 'cache.stores.file.lock_path' => '$dir/cache']);
                foreach (['cache', 'cache.store', Illuminate\Cache\RateLimiter::class] as \$bound) { \$app->forgetInstance(\$bound); }
                Illuminate\Support\Facades\Facade::clearResolvedInstances();
                touch('$dir/ready-'.getmypid());
                while (! file_exists('$dir/go')) { usleep(1000); }
                for (\$i = 0; \$i < 40; \$i++) {
                    App\Services\Auth\SignInCounters::reserve(['parallel' => [100000, 900]]);
                }
                PHP);
            $env = ['APP_ENV' => 'testing', 'APP_CONFIG_CACHE' => "$dir/config.php"];
            $processes = [];
            for ($p = 0; $p < 6; $p++) {
                $processes[] = $process = new \Symfony\Component\Process\Process([PHP_BINARY, "$dir/count.php"], $base, $env, timeout: 120);
                $process->start();
            }
            for ($wait = 0; count(glob("$dir/ready-*")) < 6 && $wait < 600; $wait++) {
                usleep(100000);   // all six started and waiting
            }
            touch("$dir/go");
            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
            }
            config(['cache.default' => 'file', 'cache.stores.file.path' => "$dir/cache", 'cache.stores.file.lock_path' => "$dir/cache"]);
            foreach (['cache', 'cache.store', \Illuminate\Cache\RateLimiter::class] as $bound) {
                app()->forgetInstance($bound);
            }
            \Illuminate\Support\Facades\Facade::clearResolvedInstances();
            $this->assertSame(240, \Illuminate\Support\Facades\RateLimiter::attempts('parallel'));
        } finally {
            \Illuminate\Support\Facades\File::deleteDirectory($dir);
        }
    }

    /** Review of Z17a: the token's key must fit password_resets.email (255) for the longest user name allowed */
    public function test_a_reset_works_for_the_longest_user_name(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $user = User::factory()->writer()->create(['username' => str_repeat('u', 255), 'email' => 'long@example.test']);

        $this->post('/password/email', ['email' => 'long@example.test'])->assertRedirect();

        \Illuminate\Support\Facades\Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_the_real_user_s_sign_in_does_not_reset_the_counters_of_a_script(): void
    {
        config(['auth.login_limits.per_user' => 3]);
        $victim = $this->account();
        $this->wrong($victim->username, '10.0.0.1');
        $this->wrong($victim->username, '10.0.0.2');
        $this->right($victim, '10.0.0.3')->assertRedirect();   // 2 of 3: the user still signs in
        $this->assertAuthenticatedAs($victim);
        auth()->logout();

        $this->wrong($victim->username, '10.0.0.4');
        $this->right($victim, '10.0.0.3')->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_a_counter_set_to_zero_is_off(): void
    {
        config(['auth.login_limits.per_ip' => 0, 'auth.login_limits.per_user' => 0]);
        $victim = $this->account();
        for ($i = 0; $i < 30; $i++) {
            $this->wrong("user$i");
        }
        $this->right($victim)->assertRedirect();
        $this->assertAuthenticatedAs($victim);
    }

    /** The templates leave the keys empty: empty is the default, not 0 (off) */
    public function test_empty_values_in_the_env_keep_the_defaults_and_zero_turns_off(): void
    {
        foreach (['' => 20, '0' => 0, '7' => 7] as $env => $expected) {
            putenv("LOGIN_MAX_PER_USER=$env");
            $_ENV['LOGIN_MAX_PER_USER'] = $_SERVER['LOGIN_MAX_PER_USER'] = (string) $env;
            try {
                $this->refreshApplication();
                $this->assertSame($expected, config('auth.login_limits.per_user'), "«{$env}»");
            } finally {
                putenv('LOGIN_MAX_PER_USER');
                unset($_ENV['LOGIN_MAX_PER_USER'], $_SERVER['LOGIN_MAX_PER_USER']);
            }
        }
        $this->refreshApplication();
    }

    public function test_a_refused_sign_in_is_in_the_audit_log_once_per_period(): void
    {
        config(['auth.login_limits.per_ip' => 2]);
        $victim = $this->account();
        $this->wrong('x1');
        $this->wrong('x2');
        $this->right($victim);
        $this->right($victim);

        $locked = AuditEntry::where('action', 'login_locked')->get();
        $this->assertCount(1, $locked, 'one entry, not one per refused try');
        $this->assertSame($victim->id, (int) $locked->first()->entity_id);
    }

    public function test_a_star_in_trusted_proxies_trusts_nobody(): void
    {
        foreach (['*', ' * ', '0.0.0.0/0'] as $env) {
            putenv("TRUSTED_PROXIES=$env");
            $_ENV['TRUSTED_PROXIES'] = $_SERVER['TRUSTED_PROXIES'] = $env;
            try {
                $this->refreshApplication();
                $this->assertSame([], config('trustedproxy.proxies'), $env);   // Z33 (C41): configuration, not bootstrap
                $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])->withHeaders(['X-Forwarded-For' => '203.0.113.7'])
                    ->get('/login')->assertOk();
                $this->assertSame('10.0.0.9', request()->ip(), "$env: the forwarded address is not believed");
            } finally {
                putenv('TRUSTED_PROXIES');
                unset($_ENV['TRUSTED_PROXIES'], $_SERVER['TRUSTED_PROXIES']);
            }
        }
        $this->refreshApplication();
    }

    /** Two accounts with one office e-mail: each gets its own link, and one's link cannot reset the other */
    public function test_a_reset_link_works_only_for_the_account_it_was_sent_for(): void
    {
        Notification::fake();
        $clerk = User::factory()->writer()->create(['email' => 'office@example.test']);
        $admin = User::factory()->admin()->create(['email' => 'office@example.test', 'password' => bcrypt('του-διαχειριστή')]);
        User::factory()->writer()->create(['email' => 'office@example.test', 'active' => null]);   // inactive: no link

        $this->post('/password/email', ['email' => 'office@example.test'])->assertRedirect();

        $tokens = [];
        Notification::assertSentToTimes($clerk, ResetPasswordNotification::class, 1);
        Notification::assertSentToTimes($admin, ResetPasswordNotification::class, 1);
        Notification::assertCount(2);
        Notification::assertSentTo($clerk, ResetPasswordNotification::class, function ($n) use (&$tokens, $clerk) {
            $tokens['clerk'] = $n->token;
            $this->assertStringContainsString('username='.$clerk->username, $n->toMail($clerk)->actionUrl);

            return true;
        });

        $stolen = $this->from('/password/reset')->post('/password/reset', ['token' => $tokens['clerk'], 'username' => $admin->username,
            'password' => 'νέος-κωδικός-1', 'password_confirmation' => 'νέος-κωδικός-1']);
        $stolen->assertSessionHasErrors(['username' => trans(Password::INVALID_TOKEN)]);
        $this->assertGuest();
        $this->assertTrue(password_verify('του-διαχειριστή', $admin->fresh()->password), 'the administrator keeps the password');
    }

    public function test_a_reset_ends_the_other_sessions_and_is_in_the_audit_log(): void
    {
        $user = User::factory()->writer()->create(['email' => 'me@example.test']);
        DB::table('sessions')->insert(['id' => 'elsewhere', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $token = Password::broker()->createToken($user);

        $this->post('/password/reset', ['token' => $token, 'username' => $user->username,
            'password' => 'νέος-κωδικός-1', 'password_confirmation' => 'νέος-κωδικός-1'])->assertRedirect();

        $this->assertAuthenticatedAs($user);
        $this->assertFalse(DB::table('sessions')->where('id', 'elsewhere')->exists(), 'the session on the other computer ended');
        // exists, not a count: FeatureTestCase::setUp() boots AppServiceProvider again, so in tests each listener runs twice
        $this->assertTrue(AuditEntry::where('action', 'password_reset')->where('entity_id', $user->id)->exists());
    }

    public function test_the_reset_form_does_not_tell_which_user_names_exist(): void
    {
        $user = User::factory()->writer()->create();
        $fields = ['token' => 'wrong', 'password' => 'νέος-κωδικός-1', 'password_confirmation' => 'νέος-κωδικός-1'];

        $known = $this->from('/password/reset')->post('/password/reset', $fields + ['username' => $user->username]);
        $unknown = $this->from('/password/reset')->post('/password/reset', $fields + ['username' => 'nobody-here']);

        $known->assertSessionHasErrors(['username' => trans(Password::INVALID_TOKEN)]);
        $unknown->assertSessionHasErrors(['username' => trans(Password::INVALID_TOKEN)]);
    }

    public function test_an_inactive_account_gets_no_new_password(): void
    {
        $user = User::factory()->writer()->create(['active' => null]);
        $token = Password::broker()->createToken($user);

        $this->from('/password/reset')->post('/password/reset', ['token' => $token, 'username' => $user->username,
            'password' => 'νέος-κωδικός-1', 'password_confirmation' => 'νέος-κωδικός-1'])->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    /** The masthead and footer of the reset e-mail name this site even when the request named another */
    public function test_the_reset_e_mail_names_only_this_site(): void
    {
        config(['app.url' => 'http://protocol.school.test']);
        $user = User::factory()->writer()->create();
        $this->app->instance('request', \Illuminate\Http\Request::create('http://evil.example/password/email', 'POST'));
        app('url')->setRequest(app('request'));
        $this->assertSame('http://evil.example', url('/'), 'the request names another site');
        $html = (string) (new ResetPasswordNotification('t'))->toMail($user)->render();

        $this->assertStringContainsString('http://protocol.school.test', $html);
        $this->assertStringNotContainsString('evil.example', $html);
    }

    /** A session left open on another computer is not kept alive by the user's work elsewhere */
    public function test_a_request_keeps_only_its_own_session_alive(): void
    {
        $user = $this->writer();
        $old = time() - 3 * 3600;
        DB::table('sessions')->insert(['id' => 'forgotten', 'user_id' => $user->id, 'payload' => '', 'last_activity' => $old]);

        $this->actingAs($user)->get('/home/list')->assertOk();

        $this->assertSame($old, (int) DB::table('sessions')->where('id', 'forgotten')->value('last_activity'));
    }

    public function test_signing_out_without_a_session_is_not_an_error(): void
    {
        $this->post('/logout')->assertRedirect();
    }

    /** Z17e: asking for a reset link is in the history: per account a link went to, and an unknown e-mail once */
    public function test_reset_link_requests_are_in_the_audit_log(): void
    {
        Notification::fake();
        $user = User::factory()->writer()->create(['email' => 'me@example.test']);

        $this->post('/password/email', ['email' => 'me@example.test']);
        $this->post('/password/email', ['email' => 'nobody@example.test']);
        $this->post('/password/email', ['email' => 'nobody@example.test']);   // once per address and computer

        $requested = AuditEntry::where('action', 'password_reset_requested')->get();
        $this->assertTrue($requested->contains(fn ($e) => (int) $e->entity_id === $user->id && $e->user_id === null), 'the account, nobody as the doer');
        $this->assertSame(1, $requested->filter(fn ($e) => ($e->context['typed'] ?? null) === 'nobody@example.test')->count());
    }

    /** Z17e: a refused new password (wrong link, unknown user name) is in the history, once per name and computer */
    public function test_failed_resets_are_in_the_audit_log(): void
    {
        $user = User::factory()->writer()->create();
        $fields = ['token' => 'wrong', 'password' => 'νέος-κωδικός-1', 'password_confirmation' => 'νέος-κωδικός-1'];
        $this->from('/password/reset')->post('/password/reset', $fields + ['username' => $user->username]);
        $this->from('/password/reset')->post('/password/reset', $fields + ['username' => $user->username]);
        $this->from('/password/reset')->post('/password/reset', $fields + ['username' => 'nobody-here']);

        $failed = AuditEntry::where('action', 'password_reset_failed')->get();
        $this->assertSame(1, $failed->where('entity_id', $user->id)->count());
        $this->assertSame(1, $failed->filter(fn ($e) => ($e->context['typed'] ?? null) === 'nobody-here')->count());
    }

    /**
     * Z17e review: a user name may be 255 characters long; the history shows only its first 100, but the account (and
     * the once-per-period check) uses the whole name, so a long name is not lost nor given to another account whose
     * name is its first 100 characters
     */
    public function test_long_user_names_are_not_cut_before_finding_the_account(): void
    {
        config(['auth.login_limits.per_ip' => 2]);
        $long = User::factory()->writer()->create(['username' => str_repeat('u', 255), 'password' => bcrypt('σωστός-κωδικός')]);
        $prefix = User::factory()->writer()->create(['username' => str_repeat('u', 100)]);
        $fields = ['token' => 'wrong', 'password' => 'νέος-κωδικός-1', 'password_confirmation' => 'νέος-κωδικός-1'];

        $this->from('/password/reset')->post('/password/reset', $fields + ['username' => $long->username]);
        $this->from('/password/reset')->post('/password/reset', $fields + ['username' => $prefix->username]);
        $failed = AuditEntry::where('action', 'password_reset_failed')->get();
        $this->assertSame(1, $failed->where('entity_id', $long->id)->count(), 'the long name is its own account');
        $this->assertSame(1, $failed->where('entity_id', $prefix->id)->count(), 'not merged with the long one');
        $this->assertSame(100, mb_strlen($failed->firstWhere('entity_id', $long->id)->context['typed']));

        $this->wrong('x1');
        $this->wrong('x2');
        $this->right($long);
        $locked = AuditEntry::where('action', 'login_locked')->get();
        $this->assertSame([$long->id], $locked->pluck('entity_id')->map(fn ($id) => (int) $id)->unique()->values()->all());
    }

    /** Z17e: an upload refused by the server (too large for nginx) is said in Greek, naming «αρχείο» */
    public function test_a_failed_upload_is_said_in_greek(): void
    {
        $this->assertStringStartsWith('Το αρχείο δεν ανέβηκε', trans('validation.uploaded', ['attribute' => trans('validation.attributes.picked')]));
    }
}

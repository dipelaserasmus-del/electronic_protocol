<?php

namespace Tests\Feature;

use App\Http\Middleware\SecurityHeaders;
use App\Models\Attachment;
use App\Models\Protocol;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/** Z02: security headers, the page rule (CSP), the session cookie over HTTPS, sign-in and password-reset limits. */
class SecurityHeadersTest extends FeatureTestCase
{
    public function test_pages_get_the_security_headers_and_the_page_rule(): void
    {
        foreach (['/login', '/home/list'] as $page) {
            if ($page !== '/login') {
                $this->actingAs($this->admin());
            }
            $response = $this->get($page)->assertOk()
                ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'SAMEORIGIN')
                ->assertHeader('Referrer-Policy', 'same-origin')->assertHeader('Permissions-Policy')
                ->assertHeaderMissing('Strict-Transport-Security');   // plain HTTP: no HSTS
            $csp = $response->headers->get('Content-Security-Policy');
            foreach (["default-src 'self'", "object-src 'none'", "frame-ancestors 'self'", "base-uri 'self'", "connect-src 'self'"] as $rule) {
                $this->assertStringContainsString($rule, $csp, "$page: $rule");
            }
            $this->assertDoesNotMatchRegularExpression('~(script|style)-src[^;]*(https?:|\*)~', $csp, 'no scripts or styles from other sites');
        }
    }

    public function test_files_keep_their_own_rule_and_pdfs_get_none(): void
    {
        Storage::fake();
        $this->setting('putStamp', 0);
        $admin = $this->admin();
        $p = Protocol::factory()->create();
        $text = Attachment::factory()->create(['protocol_id' => $p->id, 'name' => 'σημείωμα.txt', 'mimeType' => 'text/plain', 'savedPath' => 'arxeio/t/a.txt']);
        Storage::put('arxeio/t/a.txt', 'κείμενο');
        $pdf = Attachment::factory()->withFile()->create(['protocol_id' => $p->id, 'name' => 'έγγραφο.pdf']);

        $this->actingAs($admin)->get('/download/'.$text->id)->assertOk()
            ->assertHeader('Content-Security-Policy', "sandbox; default-src 'none'")->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($admin)->get('/download/'.$pdf->id)->assertOk()
            ->assertHeaderMissing('Content-Security-Policy')   // a CSP can stop the browser's PDF viewer
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN');   // the preview frames it from this site
    }

    public function test_over_https_the_cookie_is_secure_and_hsts_is_sent(): void
    {
        config(['session.secure' => null]);
        $secure = $this->get('https://localhost/login')->assertOk()->assertHeader('Strict-Transport-Security', 'max-age=31536000');
        $this->assertTrue(collect($secure->headers->getCookies())->every(fn ($c) => $c->isSecure()), 'every cookie Secure over HTTPS');

        config(['session.secure' => null]);
        $plain = $this->get('http://localhost/login')->assertOk();
        $this->assertTrue(collect($plain->headers->getCookies())->every(fn ($c) => ! $c->isSecure()), 'plain HTTP keeps working');
        $this->assertTrue(collect($plain->headers->getCookies())->firstWhere(fn ($c) => str_contains($c->getName(), 'session'))->isHttpOnly());
    }

    /**
     * Z33 (C45): a signed-in user's pages are not kept by the browser (no-store), so after «Έξοδος» the Back button on a
     * shared PC asks the server (and gets the sign-in page) instead of showing the previous user's page; the sign-out
     * also tells the browser to drop what it cached of this site. Livewire marks its own pages so; the printouts and
     * the other plain pages were «no-cache» only, which the Back button does not ask about.
     */
    public function test_signed_in_pages_are_not_kept_and_the_sign_out_clears_the_cache(): void
    {
        $user = $this->admin();
        $protocol = $this->saveProtocol($user, ['thema' => 'Απόρρητο θέμα'])->protocol;
        foreach (['/home/list', '/printed?etosForMany='.$protocol->etos, '/receipt/'.$protocol->id, '/about'] as $url) {
            $cache = (string) $this->actingAs($user)->get($url)->assertOk()->headers->get('Cache-Control');
            $this->assertStringContainsString('no-store', $cache, $url);
            $this->assertStringContainsString('private', $cache, $url);
        }
        $this->assertStringNotContainsString('no-store', (string) $this->get('/up')->headers->get('Cache-Control'), 'only signed-in pages');

        $this->post('/logout')->assertRedirect('/')->assertHeader('Clear-Site-Data', '"cache"');
        $this->assertGuest();
        $this->get('/home/list')->assertRedirect('/login');
    }

    /** Z33 (C3): «SESSION_SECURE_COOKIE=» written empty, as the guides say, is automatic too (env() reads it as '') */
    public function test_an_empty_secure_cookie_setting_is_automatic(): void
    {
        foreach (['' => null, 'true' => true, 'false' => false] as $env => $expected) {
            putenv("SESSION_SECURE_COOKIE=$env");
            $_ENV['SESSION_SECURE_COOKIE'] = $_SERVER['SESSION_SECURE_COOKIE'] = $env;
            try {
                $this->refreshApplication();
                $this->assertSame($expected, config('session.secure'), "«{$env}»");
            } finally {
                putenv('SESSION_SECURE_COOKIE');
                unset($_ENV['SESSION_SECURE_COOKIE'], $_SERVER['SESSION_SECURE_COOKIE']);
            }
        }

        putenv('SESSION_SECURE_COOKIE=');
        $_ENV['SESSION_SECURE_COOKIE'] = $_SERVER['SESSION_SECURE_COOKIE'] = '';
        try {
            $this->refreshApplication();
            $secure = $this->get('https://localhost/login')->assertOk();
            $this->assertTrue(collect($secure->headers->getCookies())->every(fn ($c) => $c->isSecure()), 'every cookie Secure over HTTPS');
        } finally {
            putenv('SESSION_SECURE_COOKIE');
            unset($_ENV['SESSION_SECURE_COOKIE'], $_SERVER['SESSION_SECURE_COOKIE']);
        }
        $this->refreshApplication();
    }

    /** Review of Z04: HTTPS done by a reverse proxy is seen only when the proxy is trusted (TRUSTED_PROXIES) */
    public function test_https_at_a_trusted_proxy_is_seen_and_an_untrusted_one_is_ignored(): void
    {
        config(['session.secure' => null]);
        $plain = $this->withHeaders(['X-Forwarded-Proto' => 'https'])->get('/login')->assertOk();
        $plain->assertSee('action="http://localhost/login"', false)->assertHeaderMissing('Strict-Transport-Security');

        \Illuminate\Http\Middleware\TrustProxies::at('*');
        try {
            config(['session.secure' => null]);
            $proxied = $this->withHeaders(['X-Forwarded-Proto' => 'https'])->get('/login')->assertOk();
            $proxied->assertSee('action="https://localhost/login"', false)->assertHeader('Strict-Transport-Security');
            $this->assertTrue(collect($proxied->headers->getCookies())->every(fn ($c) => $c->isSecure()));
        } finally {
            \Illuminate\Http\Middleware\TrustProxies::flushState();
        }
    }

    /** Z33 (C41): the list is configuration (`config/trustedproxy.php`), read when a request is handled */
    public function test_trusted_proxies_are_read_from_the_env_into_the_configuration(): void
    {
        $this->assertSame([], config('trustedproxy.proxies'), 'empty by default: no proxy trusted');

        foreach (['*' => [], '10.0.0.1, 172.16.0.0/12' => ['10.0.0.1', '172.16.0.0/12']] as $env => $expected) {   // Z17a: «*» trusts none
            putenv("TRUSTED_PROXIES=$env");
            $_ENV['TRUSTED_PROXIES'] = $_SERVER['TRUSTED_PROXIES'] = $env;
            try {
                $this->refreshApplication();
                $this->assertSame($expected, config('trustedproxy.proxies'));
            } finally {
                putenv('TRUSTED_PROXIES');
                unset($_ENV['TRUSTED_PROXIES'], $_SERVER['TRUSTED_PROXIES']);
            }
        }
        $this->refreshApplication();
    }

    /**
     * Z33 (C41): the value written only in the .env file reaches a web request. bootstrap/app.php read it with env()
     * while the HTTP kernel was being made, before the kernel loads .env, so on PHP-FPM it was always empty: the
     * tests above put it in the process's environment, which hid that. Here a separate PHP process does what
     * public/index.php does, with TRUSTED_PROXIES only in an .env file.
     */
    public function test_trusted_proxies_in_the_env_file_apply_to_a_web_request(): void
    {
        $dir = sys_get_temp_dir().'/ep-proxy-'.bin2hex(random_bytes(4));
        mkdir($dir);
        try {
            file_put_contents("$dir/.env", "TRUSTED_PROXIES=10.9.8.7\nAPP_EXTRA_HOSTS=school.test\n");   // Z35 (P7): a name it answers to
            $base = base_path();
            file_put_contents("$dir/index.php", <<<PHP
                <?php
                require '$base/vendor/autoload.php';
                \$app = require '$base/bootstrap/app.php';
                \$app->useEnvironmentPath('$dir');
                \$kernel = \$app->make(Illuminate\Contracts\Http\Kernel::class);   // as public/index.php: before .env is read
                \$request = Illuminate\Http\Request::create('http://school.test/up', 'GET', server: [
                    'REMOTE_ADDR' => '10.9.8.7', 'HTTP_X_FORWARDED_FOR' => '203.0.113.5', 'HTTP_X_FORWARDED_PROTO' => 'https',
                ]);
                \$response = \$kernel->handle(\$request);
                echo json_encode(['status' => \$response->getStatusCode(), 'ip' => \$request->ip(), 'secure' => \$request->isSecure()]);
                PHP);
            $env = ['TRUSTED_PROXIES' => false, 'APP_ENV' => 'testing', 'APP_CONFIG_CACHE' => "$dir/config.php"];
            $process = new \Symfony\Component\Process\Process([PHP_BINARY, "$dir/index.php"], $base, $env);
            $process->mustRun();
            $this->assertSame(['status' => 200, 'ip' => '203.0.113.5', 'secure' => true],
                json_decode($process->getOutput(), true), $process->getOutput().$process->getErrorOutput());
        } finally {
            \Illuminate\Support\Facades\File::deleteDirectory($dir);
        }
    }

    public function test_a_user_name_is_locked_after_five_wrong_passwords(): void
    {
        $user = User::factory()->writer()->create(['password' => bcrypt('σωστός')]);
        for ($i = 0; $i < 5; $i++) {
            $this->from('/login')->post('/login', ['username' => $user->username, 'password' => 'λάθος'])->assertSessionHasErrors('username');
        }
        $locked = $this->from('/login')->post('/login', ['username' => $user->username, 'password' => 'σωστός']);
        $locked->assertSessionHasErrors('username');
        $this->assertGuest();
        $this->assertStringContainsString('δευτερόλεπτα', session('errors')->first('username'), 'even the right password waits');
    }

    public function test_password_reset_forms_are_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/password/email', ['email' => "x$i@example.test"])->assertStatus(302);
        }
        $this->post('/password/email', ['email' => 'x@example.test'])->assertStatus(429);
        for ($i = 0; $i < 5; $i++) {
            $this->post('/password/reset', ['token' => 'x', 'username' => 'x', 'password' => 'x', 'password_confirmation' => 'x'])->assertStatus(302);
        }
        $this->post('/password/reset', ['token' => 'x'])->assertStatus(429);
    }

    /** Z02: each limited route counts on its own (Laravel's plain throttle counts them all in one bucket per user) */
    public function test_one_route_s_limit_does_not_use_up_another_s(): void
    {
        $this->actingAs($this->admin());
        for ($i = 0; $i < 31; $i++) {
            $this->getJson('/search/suggest?q=abc')->assertOk();
        }
        $this->assertNotSame(429, $this->getJson('/inbox/count')->status(), 'the badge (30 a minute) is not refused because of the search box');
    }

    /**
     * Z29: the development debug bar is not written into a document with its own rule (an e-mail's HTML in its sandboxed
     * frame): its stylesheet is blocked there, so it showed as text inside the e-mail and the browser tests saw the
     * blocked stylesheet now and then. Pages with the application's rule keep it.
     */
    public function test_the_debug_bar_stays_out_of_documents_with_their_own_rule(): void
    {
        $bar = new class
        {
            public bool $enabled = true;

            public function disable(): void
            {
                $this->enabled = false;
            }
        };
        $this->app->instance('debugbar', $bar);
        \Illuminate\Support\Facades\Route::middleware('web')->get('/z29-own-rule', fn () => response('<p>email</p>')
            ->header('Content-Type', 'text/html; charset=utf-8')->header('Content-Security-Policy', "sandbox; default-src 'none'"));
        \Illuminate\Support\Facades\Route::middleware('web')->get('/z29-page', fn () => response('<p>page</p>'));

        $this->get('/z29-page')->assertOk()->assertHeader('Content-Security-Policy', SecurityHeaders::policy());
        $this->assertTrue($bar->enabled, 'a page of the application keeps the bar');
        $this->get('/z29-own-rule')->assertOk()->assertHeader('Content-Security-Policy', "sandbox; default-src 'none'");
        $this->assertFalse($bar->enabled, 'a document with its own rule gets no bar');
    }

    public function test_the_saved_copy_of_an_e_mail_asks_no_other_site(): void
    {
        $this->assertStringNotContainsString('maxcdn', file_get_contents(resource_path('views/viewEmail.blade.php')));
        $this->assertStringNotContainsString('fonts.googleapis', file_get_contents(resource_path('views/errors/503.blade.php')));
        // LIC01 (owner, 2026-12-04): the donation button is gone from «Πληροφορίες», so no other site is allowed at all
        $this->assertStringNotContainsString('paypal', SecurityHeaders::policy());
        $this->assertStringNotContainsString('paypal', file_get_contents(resource_path('views/about.blade.php')));
    }
}

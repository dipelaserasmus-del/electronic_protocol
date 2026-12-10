<?php

namespace Tests\Feature;

use App\Http\Middleware\TrustedHosts;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;

/**
 * Z35 (P7, penetration test): the server answers only to its own names. It answered to any Host, so a page on the
 * internet could point its own name at the office server (DNS rebinding) and use the application as a page of its
 * own site, and every absolute address the application wrote followed the asked name.
 */
class TrustedHostsTest extends FeatureTestCase
{
    public function test_another_name_is_refused_before_any_page_is_built(): void
    {
        $response = $this->withServerVariables(['HTTP_HOST' => 'rebind.attacker.example'])->get('http://rebind.attacker.example/login');

        $response->assertStatus(400);
        $this->assertStringNotContainsString('rebind.attacker.example', $response->getContent(), 'no address follows the asked name');
        $this->assertStringStartsWith('text/plain', (string) $response->headers->get('Content-Type'));
        $this->assertNull($response->headers->get('Location'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'), 'the security headers still apply');

        // a signed-in page and a POST alike: nothing reaches the application
        $this->actingAs($this->writer());
        $this->withServerVariables(['HTTP_HOST' => 'evil.example'])->get('http://evil.example/home/list')->assertStatus(400);
        $this->withServerVariables(['HTTP_HOST' => 'evil.example:8080'])->post('http://evil.example:8080/login', ['username' => 'x', 'password' => 'y'])
            ->assertStatus(400);
        // a look-alike of an allowed name; the health check's address too
        $this->get('http://localhost.evil.example/up')->assertStatus(400);
        $this->get('http://evil.example/up')->assertStatus(400);
    }

    /** Z36 (review of Z35 P7): the system operator can find the refused name in the log, once an hour per name */
    public function test_a_refused_name_is_written_to_the_log_once_an_hour(): void
    {
        $lines = $this->warnings();
        $this->get('http://grammateia-pc.school.local/login')->assertStatus(400);
        $this->get('http://grammateia-pc.school.local/home/list')->assertStatus(400);
        $this->get('http://other.example/login')->assertStatus(400);

        $this->assertSame([
            "Refused a request for the name «grammateia-pc.school.local»: add it to APP_EXTRA_HOSTS if it is this server's.",
            "Refused a request for the name «other.example»: add it to APP_EXTRA_HOSTS if it is this server's.",
        ], $lines->getArrayCopy());
        $this->travel(61)->minutes();
        $this->get('http://grammateia-pc.school.local/login')->assertStatus(400);
        $this->assertCount(3, $lines, 'an hour later: once more');
    }

    /** ... and a flood of made-up names writes at most 30 lines an hour */
    public function test_many_refused_names_write_at_most_thirty_lines_an_hour(): void
    {
        $lines = $this->warnings();
        for ($i = 0; $i < 40; $i++) {
            $this->get("http://n{$i}.example/login")->assertStatus(400);
        }
        $this->assertCount(30, $lines);
    }

    /** @return \ArrayObject<int, string> the warnings logged from now on */
    private function warnings(): \ArrayObject
    {
        $lines = new \ArrayObject();
        Event::listen(MessageLogged::class, function (MessageLogged $e) use ($lines) {
            if ($e->level === 'warning') {
                $lines[] = $e->message;
            }
        });

        return $lines;
    }

    public function test_app_url_s_name_the_extra_names_and_the_server_s_own_names_are_answered(): void
    {
        config(['app.url' => 'http://protocol.school.test', 'app.extra_hosts' => ['192.168.1.10', 'Server.School.Test:8090']]);

        foreach (['protocol.school.test', 'PROTOCOL.school.test:8080', '192.168.1.10', 'server.school.test', 'server.school.test.',
            'localhost:8080', '127.0.0.1:8081', 'localhost:8090', '[::1]:8080', 'host.docker.internal:8080'] as $host) {
            $this->get("http://$host/login")->assertOk();
        }
        $this->get('http://192.168.1.11/login')->assertStatus(400);
    }

    public function test_names_are_read_as_the_request_s_host_is(): void
    {
        $this->assertSame('192.168.1.10', TrustedHosts::name('http://192.168.1.10:8080/'));
        $this->assertSame('server.school.gr', TrustedHosts::name(' Server.School.gr. '));
        $this->assertSame('server.school.gr', TrustedHosts::name('server.school.gr:80'));
        $this->assertSame('[fe80::1]', TrustedHosts::name('fe80::1'));
        $this->assertSame('[fe80::1]', TrustedHosts::name('[fe80::1]:8080'));
        $this->assertSame('', TrustedHosts::name(''));

        config(['app.url' => 'http://localhost:8080', 'app.extra_hosts' => []]);
        $this->assertSame(TrustedHosts::ALWAYS, TrustedHosts::allowed(), 'the development stack: nothing else');
    }

    /** As public/index.php: the value in the .env file reaches a web request (env() in bootstrap/app.php would not, Z33 C41) */
    public function test_the_extra_names_in_the_env_file_apply_to_a_web_request(): void
    {
        $dir = sys_get_temp_dir().'/ep-hosts-'.bin2hex(random_bytes(4));
        mkdir($dir);
        try {
            file_put_contents("$dir/.env", "APP_URL=http://protocol.school.test\nAPP_EXTRA_HOSTS=\"192.168.1.10, server.school.test\"\n");
            $base = base_path();
            file_put_contents("$dir/index.php", <<<PHP
                <?php
                require '$base/vendor/autoload.php';
                \$app = require '$base/bootstrap/app.php';
                \$app->useEnvironmentPath('$dir');
                \$kernel = \$app->make(Illuminate\Contracts\Http\Kernel::class);   // as public/index.php: before .env is read
                \$codes = [];
                foreach (['protocol.school.test', '192.168.1.10', 'server.school.test', 'localhost', 'attacker.example'] as \$host) {
                    \$codes[\$host] = \$kernel->handle(Illuminate\Http\Request::create("http://\$host/up"))->getStatusCode();
                }
                echo json_encode(\$codes);
                PHP);
            $env = ['APP_URL' => false, 'APP_EXTRA_HOSTS' => false, 'APP_ENV' => 'testing', 'APP_CONFIG_CACHE' => "$dir/config.php"];
            $process = new \Symfony\Component\Process\Process([PHP_BINARY, "$dir/index.php"], $base, $env);
            $process->mustRun();
            $this->assertSame(['protocol.school.test' => 200, '192.168.1.10' => 200, 'server.school.test' => 200, 'localhost' => 200,
                'attacker.example' => 400], json_decode($process->getOutput(), true), $process->getOutput().$process->getErrorOutput());
        } finally {
            \Illuminate\Support\Facades\File::deleteDirectory($dir);
        }
    }
}

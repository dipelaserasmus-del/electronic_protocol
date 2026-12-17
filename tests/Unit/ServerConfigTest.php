<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Z17d (second security review): the shipped server settings. The image (Dockerfile) and nginx's configuration are
 * files of the repository; these tests keep the settings the review asked for. The running stack is checked by the
 * browser test e2e/tests/security-headers.spec.js (headers, refused paths).
 */
class ServerConfigTest extends TestCase
{
    private function file(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2).'/'.$path);
    }

    public function test_php_runs_enough_workers_with_a_time_limit_and_hides_its_version(): void
    {
        $docker = $this->file('Dockerfile');
        $this->assertMatchesRegularExpression('~pm\.max_children = (1[0-9]|[2-9][0-9])\b~', $docker, 'more than Ubuntu\'s 5 workers');
        $this->assertStringContainsString('request_terminate_timeout = 200s', $docker);
        $this->assertStringContainsString('pm.max_requests = 500', $docker);
        $this->assertMatchesRegularExpression('~^expose_php\s*=\s*Off~mi', $this->file('docker/php/local.ini'));
    }

    /**
     * F09, F10, F11: Ubuntu's mirrors failed the image build three ways (one hung, one answered 404 for a security
     * update, one was half way through an update). The image keeps the three answers: timeouts and retries, the main
     * archive when security.ubuntu.com fails, indexes by their hash and `apt-get update` tried again.
     */
    public function test_the_image_build_survives_an_ubuntu_mirror_that_is_slow_missing_files_or_being_updated(): void
    {
        $docker = $this->file('Dockerfile');
        $this->assertStringContainsString('Acquire::Retries "5"', $docker, 'F09');
        $this->assertStringContainsString('Acquire::http::Timeout "30"', $docker, 'F09');
        $this->assertStringContainsString('Acquire::By-Hash "force"', $docker, 'F11: indexes by their hash');
        $this->assertStringContainsString('sed -i "s|http://security.ubuntu.com/ubuntu/|$main|" "$sources"', $docker, 'F10');
        $this->assertMatchesRegularExpression('~apt_update\(\) \{\s*\\\\\s*for pause in 30 60 120 240 stop; do~', $docker, 'F11: five tries');
        $this->assertDoesNotMatchRegularExpression('~&& apt-get update\b~', $docker, 'F11: every apt-get update goes through apt_update');
        $this->assertSame(2, substr_count($docker, '&& apt_update'), 'F11: both updates (the first and F10\'s) are tried again');
    }

    public function test_nginx_runs_only_the_entry_point_hides_dot_files_and_its_version(): void
    {
        $nginx = (string) preg_replace('/\s+/', ' ', $this->file('docker/nginx/conf.d/app.conf'));
        $this->assertStringContainsString('server_tokens off;', $nginx);
        $this->assertStringContainsString('location = /index.php {', $nginx, 'PHP only for the entry point');
        $this->assertStringContainsString('location ~ \\.php$ { return 404; }', $nginx, 'any other .php: 404');
        $this->assertStringContainsString('location ~ /\\.(?!well-known/) { return 404; }', $nginx, 'hidden files: 404');
        $this->assertSame(1, substr_count($nginx, 'fastcgi_pass $php_upstream;'), 'one place hands requests to PHP');
    }

    /**
     * Z35 (P3, P10, penetration test): nothing under /tmp/ is served (the old inbox's public copies), and the files nginx
     * sends itself (build assets, fonts, pictures, robots.txt, the HTML manual) carry the headers PHP responses get
     * from SecurityHeaders. Only in the static locations: add_header there does not reach the PHP location, so PHP's
     * own headers are not doubled, and the PHP location has none of its own (nginx would drop the server's).
     */
    public function test_nginx_serves_nothing_from_tmp_and_static_files_with_the_security_headers(): void
    {
        $nginx = (string) preg_replace('/\s+/', ' ', $this->file('docker/nginx/conf.d/app.conf'));
        $this->assertStringContainsString('location ^~ /tmp/ { return 404; }', $nginx);
        $headers = ['add_header X-Content-Type-Options nosniff always;', 'add_header X-Frame-Options SAMEORIGIN always;',
            'add_header Referrer-Policy same-origin always;'];
        foreach (['location / {', 'location /manual/ {'] as $static) {
            $this->assertMatchesRegularExpression('~'.preg_quote($static, '~').'([^}]*)}~', $nginx);
            preg_match('~'.preg_quote($static, '~').'([^}]*)}~', $nginx, $m);
            $this->assertStringContainsString('try_files $uri $uri/ /index.php?$query_string;', $m[1], $static);
            foreach ($headers as $header) {
                $this->assertStringContainsString($header, $m[1], $static);
            }
        }
        preg_match('~location /manual/ \{([^}]*)}~', $nginx, $m);
        $this->assertMatchesRegularExpression("~add_header Content-Security-Policy \"default-src 'none';[^\"]*frame-ancestors 'self'\" always;~", $m[1], 'the manual: no script, framed only here');
        preg_match('~location = /index.php \{([^}]*)}~', $nginx, $m);
        $this->assertStringNotContainsString('add_header', $m[1], 'PHP sets its own (SecurityHeaders)');
        $server = (string) preg_replace('~location[^{]*\{[^}]*}~', '', $nginx);
        $this->assertStringNotContainsString('add_header', $server, 'none at the server level: they would reach PHP\'s responses too');
    }

    /** Z35 (P3, P10): no disk under the web root, and nothing there is made world-writable */
    public function test_no_disk_or_writable_folder_under_the_web_root(): void
    {
        $this->assertDoesNotMatchRegularExpression("~'root'\s*=>\s*public_path\(~", $this->file('config/filesystems.php'));
        foreach (['dev.sh', 'README.md', 'docs/DEPLOYMENT.md', 'docs/LOCAL-REAL-DATA.md', 'docs/manual/sysops/install.md',
            'docs/manual/sysops/troubleshooting.md', 'docs/manual/sysops/moving-from-the-old-version.md', 'docker-compose.real.yml'] as $file) {
            $this->assertStringNotContainsString('public/tmp', $this->file($file), $file);
        }
        $this->assertFileDoesNotExist(dirname(__DIR__, 2).'/public/tmp/dummy');
    }
}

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

    public function test_nginx_runs_only_the_entry_point_hides_dot_files_and_its_version(): void
    {
        $nginx = (string) preg_replace('/\s+/', ' ', $this->file('docker/nginx/conf.d/app.conf'));
        $this->assertStringContainsString('server_tokens off;', $nginx);
        $this->assertStringContainsString('location = /index.php {', $nginx, 'PHP only for the entry point');
        $this->assertStringContainsString('location ~ \\.php$ { return 404; }', $nginx, 'any other .php: 404');
        $this->assertStringContainsString('location ~ /\\.(?!well-known/) { return 404; }', $nginx, 'hidden files: 404');
        $this->assertSame(1, substr_count($nginx, 'fastcgi_pass $php_upstream;'), 'one place hands requests to PHP');
    }
}

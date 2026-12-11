<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Z33 (C40): the real-data copy (`./dev.sh real`, docker-compose.yml + docker-compose.real.yml) holds the production
 * database. Its published ports listened on every network interface (Docker binds 0.0.0.0 and skips ufw/firewalld), with
 * passwords from this public repository: anyone on the same Wi-Fi or school LAN could dump the database, open the
 * debug bar's stored requests (the bar is gone since V07) or read the caught e-mails. Every port of the copy is
 * published on this computer only.
 *
 * Z44 (owner, 2026-12-11): the owner may open the web page alone to the network with APP_BIND=0.0.0.0 in .env.real;
 * unset, it is this computer only. The database and the caught e-mails never follow it.
 */
class RealCopyComposeTest extends TestCase
{
    private function file(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2).'/'.$path);
    }

    /** @return array<string, list<string>> service => its `ports:` lines, as written */
    private function ports(string $yaml): array
    {
        $out = [];
        $service = null;
        $inPorts = false;
        foreach (preg_split('/\R/', $yaml) as $line) {
            if (preg_match('/^  ([a-z][\w-]*):\s*$/', $line, $m)) {
                $service = $m[1];
                $inPorts = false;
                continue;
            }
            if (preg_match('/^    ports:/', $line)) {
                $inPorts = true;
                $out[$service] ??= [];
                continue;
            }
            if ($inPorts && preg_match('/^      - (.+)$/', $line, $m)) {
                $out[$service][] = trim($m[1], " \"'");
                continue;
            }
            if (! preg_match('/^\s*(#.*)?$/', $line) && ! preg_match('/^      /', $line)) {
                $inPorts = false;
            }
        }

        return $out;
    }

    public function test_every_port_of_the_real_copy_is_published_on_this_computer_only(): void
    {
        $real = $this->file('docker-compose.real.yml');
        $ports = $this->ports($real);

        // the database, the mail catcher, and the application itself (its base file publishes nginx on every interface,
        // as a server must: the copy replaces that list instead of adding to it)
        foreach (['db', 'mailpit', 'nginx'] as $service) {
            $this->assertNotEmpty($ports[$service] ?? [], "$service publishes its port in docker-compose.real.yml");
        }
        foreach ($ports as $service => $lines) {
            foreach ($lines as $line) {
                if ($service === 'nginx') {   // Z44: the owner's choice, this computer when not set
                    $this->assertSame('${APP_BIND:-127.0.0.1}:${APP_PORT:-8081}:80', $line, "$service: $line");
                } else {
                    $this->assertStringStartsWith('127.0.0.1:', $line, "$service: $line");
                }
            }
        }
        $this->assertMatchesRegularExpression('/^APP_BIND=127\.0\.0\.1$/m', $this->file('.env.real.example'),
            'a new .env.real starts on this computer only (Z44)');
        $this->assertMatchesRegularExpression('/^  nginx:\n(    .*\n)*?    ports: !override\n/m', $real,
            'Compose adds the ports of two files together: without !override the base file\'s 0.0.0.0 stays');

        // every service of the base file that publishes a port is replaced in the copy
        foreach (array_keys($this->ports($this->file('docker-compose.yml'))) as $service) {
            $this->assertArrayHasKey($service, $ports, "$service publishes a port in docker-compose.yml");
        }
    }
}

<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * R7c (owner, 2026-12-05): every setting of an installation is in one file, .env, and none needs a change in the code
 * (the old version had the mailbox's server and password in config/imap.php and its folders in config/imapFolders.php).
 * So every value the code reads is in the template .env.example and explained in the system operator's configuration
 * page, except Laravel's own options this application does not use and the developers' keys.
 */
class EnvTemplateTest extends TestCase
{
    /**
     * Laravel's own options, read by its config files but not by this application's set-up (Redis, S3, Pusher…; or
     * left at Laravel's default on purpose). Listed by prefix or name: a new key of the application never matches.
     */
    private const FRAMEWORK = ['AWS_', 'REDIS_', 'MEMCACHED_', 'PUSHER_', 'MAILGUN_', 'POSTMARK_', 'SQS_', 'DYNAMODB_',
        'PAPERTRAIL_', 'LOG_SLACK_WEBHOOK_URL', 'LOG_STDERR_FORMATTER', 'DATABASE_URL', 'DB_SOCKET', 'DB_FOREIGN_KEYS',
        'MYSQL_ATTR_SSL_CA', 'CACHE_PREFIX', 'CACHE_DRIVER', 'BROADCAST_DRIVER', 'FILESYSTEM_CLOUD', 'FILESYSTEM_DRIVER',
        'QUEUE_FAILED_DRIVER', 'SESSION_CONNECTION', 'SESSION_STORE', 'LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK',
        'MAIL_ENCRYPTION', 'MAIL_LOG_CHANNEL', 'SESSION_COOKIE', 'VIEW_COMPILED_PATH'];

    /** the developers' copies only (configuration.md, «Keys for development only») */
    private const DEVELOPMENT = ['TEST_IMAP_', 'TEST_SMTP_', 'TEST_MAIL_ONLY_TO', 'ASSETS_AUTO_BUILD'];

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /** @return list<string> every key the application and docker-compose.yml read */
    private static function used(): array
    {
        $keys = [];
        foreach (['config', 'app', 'routes', 'bootstrap', 'database'] as $dir) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::root().'/'.$dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if ($file->getExtension() === 'php' && preg_match_all('/\benv\(\s*[\'"]([A-Z0-9_]+)[\'"]/', (string) file_get_contents($file->getPathname()), $m)) {
                    array_push($keys, ...$m[1]);
                }
            }
        }
        preg_match_all('/\$\{([A-Z0-9_]+)/', (string) file_get_contents(self::root().'/docker-compose.yml'), $m);
        array_push($keys, ...$m[1]);

        return array_values(array_unique($keys));
    }

    private static function listedIn(string $key, array $list): bool
    {
        foreach ($list as $entry) {
            if ($key === $entry || (str_ends_with($entry, '_') && str_starts_with($key, $entry))) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> the keys of .env.example, also those shown commented out («# KEY=default») */
    private static function template(): array
    {
        preg_match_all('/^#?\s*([A-Z][A-Z0-9_]+)=/m', (string) file_get_contents(self::root().'/.env.example'), $m);

        return $m[1];
    }

    public function test_every_key_the_application_reads_is_in_the_template_and_explained(): void
    {
        $template = self::template();
        $page = (string) file_get_contents(self::root().'/docs/manual/sysops/configuration.md');
        $greek = (string) file_get_contents(self::root().'/docs/manual/el/sysops/configuration.md');   // GR01
        $missing = $unexplained = $unexplainedInGreek = [];
        foreach (self::used() as $key) {
            if (self::listedIn($key, self::FRAMEWORK) || self::listedIn($key, self::DEVELOPMENT)) {
                continue;
            }
            if (! in_array($key, $template, true)) {
                $missing[] = $key;
            }
            if (! str_contains($page, "`$key`")) {
                $unexplained[] = $key;
            }
            if (! str_contains($greek, "`$key`")) {
                $unexplainedInGreek[] = $key;
            }
        }
        $this->assertSame([], $missing, 'Add these to .env.example (commented out with their default if rarely changed).');
        $this->assertSame([], $unexplained, 'Explain these in docs/manual/sysops/configuration.md.');
        $this->assertSame([], $unexplainedInGreek, 'Explain these in docs/manual/el/sysops/configuration.md too.');
    }

    public function test_the_template_names_only_keys_that_are_read(): void
    {
        $used = self::used();
        $this->assertSame([], array_values(array_diff(self::template(), $used)), '.env.example names keys nothing reads.');
    }

    public function test_no_installation_value_is_written_in_the_code(): void
    {
        $this->assertFileDoesNotExist(self::root().'/config/imapFolders.php');
        $imap = (string) file_get_contents(self::root().'/config/imap.php');
        // every account's server and credentials come from .env (the old 'gmail' / 'sch' accounts had them typed in)
        preg_match_all("/'(host|username|password)'\s*+=>\s*+(?!env\()/", $imap, $m);
        $this->assertSame([], $m[0], 'config/imap.php: an account value not read from .env');
    }
}

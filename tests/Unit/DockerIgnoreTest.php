<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Z33 (C23): the image is built on the server, from the code folder (`docker compose up -d --build`, `./ops.sh update`
 * when Dockerfile or docker/ changed). That folder also holds .env (passwords, APP_KEY, BACKUP_KEY), every attachment,
 * the in-app full backups, the years' packages and the off-PC copies: none of them may go into the build context or an
 * image layer (a build would copy gigabytes, and the image would keep secrets and documents after they are deleted).
 * At runtime the code folder is mounted over /var/www/html, so the image needs none of them.
 */
class DockerIgnoreTest extends TestCase
{
    /** @return list<string> */
    private function rules(): array
    {
        $lines = file(dirname(__DIR__, 2).'/.dockerignore', FILE_IGNORE_NEW_LINES) ?: [];

        return array_values(array_filter(array_map('trim', $lines), fn ($l) => $l !== '' && ! str_starts_with($l, '#')));
    }

    /** Docker's rule: the last pattern that matches decides (a «!» pattern takes the path back in) */
    private function ignored(string $path): bool
    {
        $ignored = false;
        foreach ($this->rules() as $rule) {
            $negate = str_starts_with($rule, '!');
            $pattern = ltrim($negate ? substr($rule, 1) : $rule, '/');
            // a pattern matches the path itself or any folder above it (Go's filepath.Match: * stays inside one folder)
            $parts = explode('/', $path);
            for ($i = count($parts); $i >= 1; $i--) {
                if (fnmatch($pattern, implode('/', array_slice($parts, 0, $i)), FNM_PATHNAME)) {
                    $ignored = ! $negate;
                    break;
                }
            }
        }

        return $ignored;
    }

    public function test_secrets_and_data_never_reach_the_image(): void
    {
        foreach (['.env', '.env.before-backup-key-2026-12-05_101500', '.env.real', '.env.backup',
            'storage/app/arxeio/Φ.1/1-a.pdf', 'storage/app/arxeio/backups/full-backups/store/ab/abcd',
            'storage/app/arxeio/backups/full-backups/exports/full-2026-12-04_210000/database.sql.gz',
            'storage/app/stamp/emblem.png', 'storage/app-before-restore-2026-12-04_210000/arxeio/x.pdf',
            'storage/archive/2019/year.sqlite', 'storage/offsite/full-backups/copies/x/manifest.json',
            'storage/framework/backup-abc.sql.gz', 'storage/framework/dumpcnfXYZ', 'storage/framework/testing/disks/local/x',
            'storage/debugbar/x.json', 'storage/logs/laravel-2026-12-04.log', 'storage/oauth-private.key',
            'local-data/db/protocol.sql', 'docker/dev/mail-preload/protocol@school.test/INBOX/1.eml',
            '.claude/worktrees/z1/.env'] as $path) {
            $this->assertTrue($this->ignored($path), "$path must stay out of the image");
        }
    }

    public function test_the_code_and_the_folder_skeleton_still_go_in(): void
    {
        foreach (['.env.example', '.env.real.example', 'app/Models/Protocol.php', 'artisan', 'composer.json',
            'resources/modern/app.js', 'docker/app/entrypoint.sh', 'storage/app/.gitignore', 'storage/framework/.gitignore'] as $path) {
            $this->assertFalse($this->ignored($path), "$path is needed in the image");
        }
    }
}

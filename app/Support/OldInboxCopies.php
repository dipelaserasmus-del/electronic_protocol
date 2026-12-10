<?php

namespace App\Support;

use Illuminate\Support\Facades\File;

/**
 * The copies of e-mails that the old inbox (before R5a) wrote to public/tmp/u<user id>/: they could be opened without
 * signing in. Nothing writes there since R5a; these leftovers are removed when the inbox opens (every user's) and on
 * signing out (the user's own). Z35 (P3, P10, penetration test): the «tmp» disk rooted in the web root is gone (no code
 * can write a file there that nginx would serve), and once nothing else is in public/tmp the folder goes too, so no
 * world-writable folder stays under public/. nginx refuses /tmp/ in any case (docker/nginx/conf.d/app.conf).
 */
final class OldInboxCopies
{
    public static function dir(): string
    {
        return public_path('tmp');
    }

    /** Removes the old copies of $userId (null: of every user), then public/tmp itself when it is left empty. */
    public static function remove(?int $userId = null): void
    {
        // Z36 (review of Z35 P3): a clean-up only. Two requests cleaning at once (one deletes a folder the other lists)
        // made the inbox page or the sign-out answer 500; a failure is logged and the next visit tries again.
        try {
            self::clean($userId);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Old inbox copies in public/tmp not removed: '.$e->getMessage());
        }
    }

    private static function clean(?int $userId): void
    {
        $dir = self::dir();
        if (! is_dir($dir) || is_link($dir)) {
            return;
        }
        foreach (File::directories($dir) as $path) {
            $name = basename($path);
            if (! is_link($path) && preg_match('/^u\d+$/', $name) && ($userId === null || $name === 'u'.$userId)) {
                File::deleteDirectory($path);
            }
        }
        if (count(scandir($dir) ?: ['.', '..', 'unreadable']) === 2) {
            @rmdir($dir);   // a mount point (an old docker-compose.real.yml) stays: harmless, nginx refuses /tmp/
        }
    }
}

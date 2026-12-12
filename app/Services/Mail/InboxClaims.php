<?php

namespace App\Services\Mail;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;

/**
 * R5m: one e-mail is registered (or marked read) once, whoever has it on screen. Several users may have the same inbox
 * page open, also an older copy of it; the cached e-mail stays readable until the next visit, so without this two
 * quick clicks could make two protocols of one e-mail.
 *
 *   lock()     — taken while one user registers / marks an e-mail; a second user waits for nothing and is told so
 *   done()     — what happened to an e-mail already (protocol number, by whom), for 7 days
 *   remember() — written right after a registration / "read" succeeded (Z33: a registration also as soon as its
 *                protocol is saved, before the e-mail is moved)
 *
 * Keys are per mailbox, UIDVALIDITY and UID (a UID means the same message only within one UIDVALIDITY).
 * R6s: and per generation: a restore of a full backup raises it (forgetAll()), so a claim naming a protocol the
 * restore removed no longer blocks registering that e-mail again (the claims live in the cache, not in the database).
 */
final class InboxClaims
{
    /**
     * Longest a registration may hold an e-mail, in seconds (attachments, mail server move); then it expires. Z33 (C18):
     * longer than any request may run (PHP-FPM's request_terminate_timeout, 200 s in the Dockerfile; nginx 180 s): at
     * 180 s a second user could register the e-mail while the first request was still saving or moving it.
     */
    private const LOCK_SECONDS = 240;

    private const KEEP_DAYS = 7;

    public function lock(string $mailboxId, string $uidValidity, int $uid): Lock
    {
        return Cache::lock('inbox-claim-lock:'.self::key($mailboxId, $uidValidity, $uid), self::LOCK_SECONDS);
    }

    /** @return array<string, mixed>|null the state the page shows for a done e-mail, plus 'user' (who did it) */
    public function done(string $mailboxId, string $uidValidity, int $uid): ?array
    {
        $state = Cache::get('inbox-claim:'.self::generation().':'.self::key($mailboxId, $uidValidity, $uid));

        return is_array($state) ? $state : null;
    }

    /** @param array<string, mixed> $state */
    public function remember(string $mailboxId, string $uidValidity, int $uid, array $state): void
    {
        Cache::put('inbox-claim:'.self::generation().':'.self::key($mailboxId, $uidValidity, $uid), $state, now()->addDays(self::KEEP_DAYS));
    }

    /** R5zk: its protocol was deleted before the e-mail was moved: it may be registered again */
    public function forget(string $mailboxId, string $uidValidity, int $uid): void
    {
        Cache::forget('inbox-claim:'.self::generation().':'.self::key($mailboxId, $uidValidity, $uid));
    }

    /** R6s: every claim forgotten at once (after a restore replaced the database); the old ones expire by themselves */
    public static function forgetAll(): void
    {
        Cache::forever(self::generationKey(), self::generation() + 1);
    }

    private static function generation(): int
    {
        return (int) Cache::get(self::generationKey(), 0);
    }

    /** Per database (as SchedulerHeartbeat::key()): the demo and the real copy share the cache folder */
    private static function generationKey(): string
    {
        $c = config('database.connections.'.config('database.default'));

        return 'inbox-claims-generation:'.($c['host'] ?? '').'/'.($c['database'] ?? '');
    }

    /** R5zk: also the unique key of inbox_moves */
    public static function key(string $mailboxId, string $uidValidity, int $uid): string
    {
        return sha1($mailboxId).":$uidValidity:$uid";
    }
}

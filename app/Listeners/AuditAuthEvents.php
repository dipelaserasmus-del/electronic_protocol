<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\Audit\AuditLog;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Cache;

/**
 * X01: sign-ins in the audit log. A failed sign-in keeps only the user name that was typed (never the password) and,
 * as its entity, the account it belongs to when there is one.
 */
final class AuditAuthEvents
{
    public function login(Login $event): void
    {
        $user = $event->user instanceof User ? $event->user : null;
        AuditLog::record('login', 'user', $user?->id, context: array_filter(['remember' => $event->remember]), user: $user);
    }

    public function logout(Logout $event): void
    {
        $user = $event->user instanceof User ? $event->user : null;
        AuditLog::record('logout', 'user', $user?->id, user: $user, asSignedIn: false);
    }

    public function failed(Failed $event): void
    {
        $user = $event->user instanceof User ? $event->user : null;
        $typed = (string) ($event->credentials['username'] ?? $event->credentials['email'] ?? '');
        // nobody signed in: the entry names the account tried (entity) and what was typed, not who typed it
        AuditLog::record('login_failed', 'user', $user?->id, context: ['typed' => mb_substr($typed, 0, 100)], asSignedIn: false);
    }

    /**
     * Z17a: a sign-in refused because too many wrong passwords came (from this address, or for this user name): one
     * entry per user name and address in a counting period, not one per refused try (a script would fill the log).
     */
    public function lockout(Lockout $event): void
    {
        $typed = mb_substr(trim((string) $event->request->input('username')), 0, 100);
        $ip = (string) $event->request->ip();
        if (! self::once('lockout', $typed, $ip)) {
            return;
        }
        $user = $typed === '' ? null : User::where('username', $typed)->first();
        AuditLog::record('login_locked', 'user', $user?->id, context: ['typed' => $typed], asSignedIn: false);
    }

    /** Z17a: a password changed through «Ξέχασα τον κωδικό» (the user's other sessions are ended: ResetPasswordController) */
    public function passwordReset(PasswordReset $event): void
    {
        $user = $event->user instanceof User ? $event->user : null;
        AuditLog::record('password_reset', 'user', $user?->id, user: $user, asSignedIn: false);
    }

    /**
     * Z17e: true the first time in a counting period (auth.login_limits.minutes) for this kind, typed name and
     * address: an entry that a script could repeat is written once per period, not once per try.
     */
    public static function once(string $kind, string $typed, string $ip): bool
    {
        $minutes = max(1, (int) config('auth.login_limits.minutes', 15));

        return Cache::add("audit-{$kind}|".sha1(mb_strtolower($typed).'|'.$ip), 1, $minutes * 60);
    }
}

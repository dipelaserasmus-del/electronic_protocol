<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * The counters against password and code guessing (Z17a sign-in, S06 two-step codes), counted so that requests sent
 * at the same moment cannot get past them.
 *
 * Z33 (C1, third security review): the counters were checked first and raised only after the password (or code) was
 * found wrong, and the file cache's increment is a read and then a write. Tries sent in parallel all passed a counter
 * none of them had raised yet (12 PHP workers: 12 at a time), and their raises overwrote each other, so a script got
 * several times the 20 passwords in 15 minutes. Now a try is counted first (reserve), each change of a counter under
 * a lock of its own, and a try that turns out not to count (a right password or code, a try refused while waiting)
 * is given back (release): in the end only wrong ones count, as before.
 */
final class SignInCounters
{
    /** seconds a change of a counter waits for another request's change of the same counter */
    private const LOCK_WAIT = 5;

    /** «user name + address» (laravel/ui's numbers, kept): 5 wrong passwords a minute */
    public const MAX_ATTEMPTS = 5;

    public const DECAY_MINUTES = 1;

    /**
     * The sign-in form's counters for this request, the «user name + address» counter first; 0 turns a longer counter
     * off (`auth.login_limits`, Z17a).
     *
     * Z33 (C2): the user name counts for the account it finds, with the database's own comparison (MySQL's collation
     * takes «ß» for «s», and ignores case and trailing spaces), so another spelling of the same account is the same
     * counter; a name without an account counts as typed, folded to lower case and Latin letters.
     *
     * @return array<string, array{int, int}> key => [maximum, seconds]
     */
    public static function for(Request $request): array
    {
        $typed = trim((string) $request->input('username'));
        $id = $typed === '' || mb_strlen($typed) > 255 ? null : User::where('username', $typed)->value('id');
        $who = sha1($id !== null ? "user#$id" : 'name:'.Str::transliterate(Str::lower($typed)));
        $limits = (array) config('auth.login_limits', []);
        $long = 60 * max(1, (int) ($limits['minutes'] ?? 15));

        // review of Z17a: hashed, so no typed name can make one key equal to another's
        return array_filter([
            'login:'.$who.'|'.$request->ip() => [self::MAX_ATTEMPTS, self::DECAY_MINUTES * 60],
            'login-user:'.$who => [(int) ($limits['per_user'] ?? 0), $long],
            'login-ip:'.sha1((string) $request->ip()) => [(int) ($limits['per_ip'] ?? 0), $long],
        ], fn (array $counter) => $counter[0] > 0);
    }

    /**
     * Counts this try on every counter; the seconds to wait when one of them is now past its maximum (0: go on).
     * A counter that cannot be changed (another request holds it for too long) refuses: it never lets a try through
     * uncounted.
     *
     * @param  array<string, array{int, int}>  $counters  key => [maximum, seconds]
     */
    public static function reserve(array $counters): int
    {
        $wait = 0;
        foreach ($counters as $key => [$max, $seconds]) {
            try {
                $hits = self::locked($key, fn () => RateLimiter::increment($key, $seconds));
            } catch (LockTimeoutException) {
                $wait = max($wait, $seconds);

                continue;
            }
            if ($hits > $max) {
                $wait = max($wait, RateLimiter::availableIn($key), 1);
            }
        }

        return $wait;
    }

    /**
     * Gives this try back on the counters (it did not count); never below 0.
     *
     * @param  array<string, array{int, int}>  $counters  key => [maximum, seconds]
     */
    public static function release(array $counters): void
    {
        foreach ($counters as $key => [, $seconds]) {
            try {
                self::locked($key, function () use ($key, $seconds) {
                    if (RateLimiter::attempts($key) > 0) {
                        RateLimiter::decrement($key, $seconds);
                    }
                });
            } catch (LockTimeoutException) {
                // the try stays counted: a little stricter, never looser
            }
        }
    }

    private static function locked(string $key, \Closure $change): mixed
    {
        return Cache::lock('counter:'.sha1($key), self::LOCK_WAIT)->block(self::LOCK_WAIT, $change);
    }
}

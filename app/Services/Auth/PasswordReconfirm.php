<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The signed-in user's password typed again to confirm a grave action (restoring a full backup, R6s; the steps of
 * detaching a year, AR01b), with a limit on wrong passwords.
 *
 * Z35 (P12, penetration test): the restore form checked the password with no limit, so whoever held an administrator's
 * session (a copied cookie, a computer left unlocked; the 2FA code is not asked again) could guess that administrator's
 * password at several a second, unnoticed, and keep it after the session ended. YearDetach had its own limit; both now
 * share this one: 5 wrong a minute per action, and 20 in 15 minutes per user for every action together (as the sign-in
 * form's per-user counter, Z17a). Counted before the check on SignInCounters (Z33 C1: tries sent at the same moment
 * cannot all pass); a right password is given back here and a refused try by SignInCounters::reserve(), so only wrong
 * ones count. Wrong ones are not
 * audited (neither were YearDetach's).
 */
final class PasswordReconfirm
{
    public const PER_MINUTE = 5;

    public const PER_PERIOD = 20;

    public const PERIOD_MINUTES = 15;

    /**
     * @param  string  $action  the minute's counter's name, e.g. «restore», «year-detach» (key `<action>-password:<id>`)
     * @return string|null why it is refused: a wrong password, or too many wrong ones (both name «κωδικ», as the pages
     *                     put them under the password field)
     */
    public static function check(User $user, string $password, string $action): ?string
    {
        $counters = self::counters($user, $action);
        if ($wait = SignInCounters::reserve($counters)) {   // a refused try is given back by reserve() itself (R1)
            return 'Πολλές λανθασμένες προσπάθειες κωδικού: δοκιμάστε σε '.$wait.' δευτερόλεπτα.';
        }
        if (! Hash::check($password, (string) $user->password)) {
            return 'Λάθος κωδικός.';
        }
        SignInCounters::release($counters);
        RateLimiter::clear(array_key_first($counters));   // the minute's counter starts again; the longer one runs out

        return null;
    }

    /** @return array<string, array{int, int}> key => [maximum, seconds] */
    private static function counters(User $user, string $action): array
    {
        return [
            $action.'-password:'.$user->id => [self::PER_MINUTE, 60],
            'password-reconfirm:'.$user->id => [self::PER_PERIOD, self::PERIOD_MINUTES * 60],
        ];
    }
}

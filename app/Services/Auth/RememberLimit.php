<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Z36 (review of Z35 P8): «Να με θυμάσαι» lasts AUTH_REMEMBER_DAYS on the server too.
 *
 * Z35 set the cookie's expiry, which only the browser that got it keeps. Laravel checks nothing but the cookie's token
 * against users.remember_token, and the token stayed the same until a sign-out, a password change or a deactivation:
 * a copied cookie (from a shared PC, a backup of a browser profile) signed in for as long as that. Now:
 * - users.remember_set_at is the time the token was made (User::booted, whenever remember_token changes);
 * - a cookie whose token is older than the days (or any, with 0) is refused, and the token is dropped
 *   (RememberLimitedUserProvider::retrieveByToken), so the next sign-in with the box gives a new one;
 * - a sign-in with the password drops an old token before Laravel reuses it for the new cookie (Validated event);
 * - signing out drops the token (Logout event): the next «Να με θυμάσαι» starts its days then, not at the sign-out.
 * A token without a time (made before Z36) counts as old. Until `migrate` adds the column (the minutes between a code
 * update and its migration) everything works as before Z36.
 */
final class RememberLimit
{
    private static ?bool $ready = null;

    /** the column exists (asked once a process) */
    public static function ready(): bool
    {
        return self::$ready ??= \Illuminate\Support\Facades\Schema::hasColumn('users', 'remember_set_at');
    }

    /** after `migrate` in the same process (tests, a restore) */
    public static function reset(): void
    {
        self::$ready = null;
    }

    public static function days(): int
    {
        return max(0, (int) config('auth.remember_days', 30));
    }

    public static function expired(User $user): bool
    {
        if (empty($user->getRememberToken()) || ! self::ready()) {
            return false;
        }
        $made = $user->remember_set_at;

        return self::days() === 0 || $made === null || $made->lte(now()->subDays(self::days()));
    }

    /** Drops the user's token (every remembered browser signs in again); updated_at and the audit log are left alone */
    public static function forget(User $user): void
    {
        $values = self::ready() ? ['remember_token' => null, 'remember_set_at' => null] : ['remember_token' => null];
        DB::table($user->getTable())->where($user->getKeyName(), $user->getKey())->update($values);
        $user->forceFill($values)->syncOriginalAttributes(array_keys($values));
    }

    /** Validated: the password was right; an old token is dropped before the new cookie would reuse it */
    public static function validated(\Illuminate\Auth\Events\Validated $event): void
    {
        if ($event->user instanceof User && self::expired($event->user)) {
            self::forget($event->user);
        }
    }

    public static function loggedOut(\Illuminate\Auth\Events\Logout $event): void
    {
        if ($event->user instanceof User && ! empty($event->user->getRememberToken())) {
            self::forget($event->user);
        }
    }
}

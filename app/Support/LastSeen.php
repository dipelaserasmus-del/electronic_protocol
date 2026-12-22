<?php

namespace App\Support;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * S09 (owner, 2026-12-22): when each user last used the application, in users.last_seen_at. The sessions table knew it only
 * while the session was there, so an account unused for months looked like one that signed out yesterday.
 * Written by TouchUserActivity on a signed-in request, at most once in EVERY_MINUTES; straight to the table: it is no
 * change of the account (no updated_at, no entry in the history).
 */
final class LastSeen
{
    public const EVERY_MINUTES = 5;

    /** An active account without activity for more days than these is marked on the users page. Nothing else happens. */
    public const IDLE_DAYS = 90;

    public static function touch(User $user): void
    {
        // the column is not there between a code update and its migration: the user was read without it
        if (! array_key_exists('last_seen_at', $user->getAttributes())) {
            return;
        }
        $now = Carbon::now();
        if ($user->last_seen_at === null || $user->last_seen_at->lt($now->copy()->subMinutes(self::EVERY_MINUTES))) {
            DB::table('users')->where('id', $user->id)->update(['last_seen_at' => $now]);
        }
    }

    /** The migration's one-time fill: each user's latest sign-in of the audit log or activity of a session still open */
    public static function fillFromHistory(): void
    {
        $seen = [];
        if (Schema::hasTable('audit_log')) {
            $seen = DB::table('audit_log')->where('action', 'login')->whereNotNull('user_id')
                ->groupBy('user_id')->selectRaw('user_id, MAX(created_at) AS t')->pluck('t', 'user_id')->all();
        }
        if (Schema::hasTable('sessions')) {
            $open = DB::table('sessions')->whereNotNull('user_id')
                ->groupBy('user_id')->selectRaw('user_id, MAX(last_activity) AS t')->pluck('t', 'user_id');
            foreach ($open as $id => $t) {
                // in PHP, not FROM_UNIXTIME(): MySQL's clock is in UTC, the application writes Greek time
                $at = Carbon::createFromTimestamp($t, config('app.timezone'))->format('Y-m-d H:i:s');
                $seen[$id] = max($at, $seen[$id] ?? '');
            }
        }
        foreach ($seen as $id => $at) {
            DB::table('users')->where('id', $id)->whereNull('last_seen_at')->update(['last_seen_at' => $at]);
        }
    }

    /** Days since an active user's last activity when they are more than IDLE_DAYS, else null (also when none is known) */
    public static function idleDays(User $user): ?int
    {
        if (! $user->active || $user->last_seen_at === null) {
            return null;
        }
        $days = (int) $user->last_seen_at->diffInDays(Carbon::now());

        return $days > self::IDLE_DAYS ? $days : null;
    }

    /**
     * Active users to look at: idle, or with no activity known, except an account added in the last IDLE_DAYS days.
     *
     * @param  Builder<User>  $query
     */
    public static function whereIdle(Builder $query): void
    {
        $since = Carbon::now()->subDays(self::IDLE_DAYS + 1);
        $query->whereNotNull('active')->where(fn ($w) => $w->where('last_seen_at', '<=', $since)
            ->orWhere(fn ($n) => $n->whereNull('last_seen_at')
                ->where(fn ($c) => $c->whereNull('created_at')->orWhere('created_at', '<=', $since))));
    }
}

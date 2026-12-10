<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Signing in and out.
 *
 * S05 (owner, 2026-12-03): written here on Laravel's own Auth and RateLimiter instead of laravel/ui's
 * AuthenticatesUsers / ThrottlesLogins traits (the package is gone); the behaviour is the same: the user name and
 * password, only active accounts, 5 wrong tries a minute per «user name + address» plus Z17a's two longer counters,
 * the Lockout event (audit log), a new session id, the page the user asked for or /chkForUpdates.
 */
class LoginController extends Controller implements HasMiddleware
{
    /** Where a user goes after signing in, when no other page was asked for */
    public const HOME = '/chkForUpdates';

    /** Wrong passwords per «user name + address» within DECAY_MINUTES (laravel/ui's numbers, kept) */
    public const MAX_ATTEMPTS = 5;

    public const DECAY_MINUTES = 1;

    /** Who may use this controller (was the constructor's \$this->middleware(), N02). */
    public static function middleware(): array
    {
        return [
            new Middleware('guest', except: ['logout']),
        ];
    }

    public function showLoginForm()
    {
        $allowregister = \App\Support\Registration::isOpen();
        return view('welcome', compact('allowregister'));   // W01: the first page and the sign-in form in one
    }

    public function login(Request $request)
    {
        $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        if ($this->hasTooManyLoginAttempts($request)) {
            event(new Lockout($request));
            $this->sendLockoutResponse($request);
        }

        if (Auth::attempt($this->credentials($request), $request->boolean('remember'))) {
            $request->session()->put('auth.password_confirmed_at', time());

            return $this->sendLoginResponse($request);
        }

        $this->incrementLoginAttempts($request);

        throw ValidationException::withMessages(['username' => [trans('auth.failed')]]);
    }

    /**
     * R6a: only active accounts log in ("Ενεργός" on the users page). Before, the box only hid the user from
     * the assignment lists: an inactive user could still log in.
     */
    private function credentials(Request $request): array
    {
        return $request->only('username', 'password') + ['active' => fn ($query) => $query->whereNotNull('active')];
    }

    private function sendLoginResponse(Request $request)
    {
        $request->session()->regenerate();
        $this->clearLoginAttempts($request);

        return $request->wantsJson() ? new JsonResponse([], 204) : redirect()->intended(self::HOME);
    }

    /** The «user name + address» counter (the key laravel/ui used, so counts already running keep counting) */
    private function throttleKey(Request $request): string
    {
        return Str::transliterate(Str::lower((string) $request->input('username')).'|'.$request->ip());
    }

    /**
     * Z17a (second security review): the «user name + address» counter alone let a script try one password on every
     * user name from one address (password spraying), or one user name from many addresses, without limit. Two more
     * counters, each kept for `auth.login_limits.minutes`: per user name from any address and per address for any user
     * name. Only wrong passwords count; a wait refuses the right password too (otherwise the answer would tell the
     * script when it found it). 0 turns a counter off (an installation that sees every visitor at one address:
     * DEPLOYMENT.md).
     *
     * @return array<string, int> key => maximum, the «user name + address» counter first
     */
    private function loginCounters(Request $request): array
    {
        $name = Str::transliterate(Str::lower(trim((string) $request->input('username'))));
        $limits = (array) config('auth.login_limits', []);

        // review of Z17a: hashed, so the keys never contain «|»: the first key is «<typed name>|<address>», and a
        // typed name «login-ip» made it equal to the per-address key (one counter, reset every minute)
        return array_filter([
            $this->throttleKey($request) => self::MAX_ATTEMPTS,
            'login-user:'.sha1($name) => (int) ($limits['per_user'] ?? 0),
            'login-ip:'.sha1((string) $request->ip()) => (int) ($limits['per_ip'] ?? 0),
        ], fn (int $max) => $max > 0);
    }

    private function hasTooManyLoginAttempts(Request $request): bool
    {
        foreach ($this->loginCounters($request) as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return true;
            }
        }

        return false;
    }

    private function incrementLoginAttempts(Request $request): void
    {
        $long = 60 * max(1, (int) config('auth.login_limits.minutes', 15));
        $first = $this->throttleKey($request);
        foreach (array_keys($this->loginCounters($request)) as $key) {
            RateLimiter::hit($key, $key === $first ? self::DECAY_MINUTES * 60 : $long);
        }
    }

    /** The longest wait of the counters that are full (the message says how long) */
    private function sendLockoutResponse(Request $request): never
    {
        $seconds = 0;
        foreach ($this->loginCounters($request) as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $seconds = max($seconds, RateLimiter::availableIn($key));
            }
        }

        throw ValidationException::withMessages([
            'username' => [trans('auth.throttle', ['seconds' => $seconds, 'minutes' => ceil($seconds / 60)])],
        ])->status(429);
    }

    /**
     * A right password clears only the «user name + address» counter (as before): the other two run out by
     * themselves, so the real user's sign-in does not give a script spread over many addresses a fresh start.
     */
    private function clearLoginAttempts(Request $request): void
    {
        RateLimiter::clear($this->throttleKey($request));
    }

    /** Signing out also deletes the user's copies of inbox e-mails in the tmp disk (u<id>) */
    public function logout(Request $request)
    {
        // Z17a: a sign-out without a signed-in user (session expired, a second tab) ended in a 500 on the missing user
        if ($id = Auth::id()) {
            Storage::disk('tmp')->deleteDirectory('u' . $id);
        }

        Auth::guard()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Z33 (C45): the browser drops what it cached of this site (the pages it may show with the Back button); not
        // "storage", which would also forget each browser's screen choices (the notepad keeps nothing for another user)
        $response = $request->wantsJson() ? new JsonResponse([], 204) : redirect('/');
        $response->headers->set('Clear-Site-Data', '"cache"');

        return $response;
    }
}

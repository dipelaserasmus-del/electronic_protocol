<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\SignInCounters;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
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

    /** Wrong passwords per «user name + address» within DECAY_MINUTES (laravel/ui's numbers, kept; SignInCounters) */
    public const MAX_ATTEMPTS = SignInCounters::MAX_ATTEMPTS;

    public const DECAY_MINUTES = SignInCounters::DECAY_MINUTES;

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

        // Z33 (C1): the try is counted before the password is checked (SignInCounters), so tries sent at the same
        // moment cannot all pass; a try refused while waiting (by reserve() itself) and a right password are given back:
        // only wrong ones count
        $counters = SignInCounters::for($request);
        if ($wait = SignInCounters::reserve($counters)) {
            event(new Lockout($request));
            $this->sendLockoutResponse($wait);
        }

        // Z35 (P8): «Να με θυμάσαι» lasts AUTH_REMEMBER_DAYS (config/auth.php), and not at all when that is 0
        $remember = $request->boolean('remember') && (int) config('auth.remember_days') > 0;
        if (Auth::attempt($this->credentials($request), $remember)) {
            $request->session()->put('auth.password_confirmed_at', time());
            SignInCounters::release($counters);

            return $this->sendLoginResponse($request, array_key_first($counters));
        }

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

    /**
     * A right password clears only the «user name + address» counter (as before): the other two run out by
     * themselves, so the real user's sign-in does not give a script spread over many addresses a fresh start.
     */
    private function sendLoginResponse(Request $request, ?string $nameAndAddress)
    {
        $request->session()->regenerate();
        if ($nameAndAddress !== null) {
            RateLimiter::clear($nameAndAddress);
        }

        return $request->wantsJson() ? new JsonResponse([], 204) : redirect()->intended(self::HOME);
    }

    /**
     * Z17a (second security review): the «user name + address» counter alone let a script try one password on every
     * user name from one address (password spraying), or one user name from many addresses, without limit; two more
     * counters, per user name from any address and per address for any user name (SignInCounters::for()). A wait
     * refuses the right password too (otherwise the answer would tell the script when it found it). The message says
     * the longest wait of the counters that are full.
     */
    private function sendLockoutResponse(int $seconds): never
    {
        throw ValidationException::withMessages([
            'username' => [trans('auth.throttle', ['seconds' => $seconds, 'minutes' => ceil($seconds / 60)])],
        ])->status(429);
    }

    /** Signing out also deletes the user's copies of inbox e-mails the old inbox left in public/tmp/u<id> */
    public function logout(Request $request)
    {
        // Z17a: a sign-out without a signed-in user (session expired, a second tab) ended in a 500 on the missing user
        $id = Auth::id();
        Auth::guard()->logout();
        $request->session()->invalidate();
        if ($id) {
            \App\Support\OldInboxCopies::remove($id);   // Z36: after the sign-out, which a failure here can never undo
        }
        $request->session()->regenerateToken();

        // Z33 (C45): the browser drops what it cached of this site (the pages it may show with the Back button); not
        // "storage", which would also forget each browser's screen choices (the notepad keeps nothing for another user)
        $response = $request->wantsJson() ? new JsonResponse([], 204) : redirect('/');
        $response->headers->set('Clear-Site-Data', '"cache"');

        return $response;
    }
}

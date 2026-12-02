<?php

namespace App\Http\Controllers\Auth;

use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller implements HasMiddleware
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
    */

    use AuthenticatesUsers;

    /**
     * Where to redirect users after login.
     *
     * @var string
     */
    protected $redirectTo = '/chkForUpdates';

    /** Who may use this controller (was the constructor's \$this->middleware(), N02). */
    public static function middleware(): array
    {
        return [
            new Middleware('guest', except: ['logout']),
        ];
    }

    /**
    * παρακαπτω το AuthenticatesUsers.php να χρησιμοποιεί username αντί για email
    **/
    public function username()
    {
        return 'username';
    }

    /**
     * R6a: only active accounts log in ("Ενεργός" on the users page). Before, the box only hid the user from
     * the assignment lists: an inactive user could still log in.
     */
    protected function credentials(Request $request)
    {
        return $request->only($this->username(), 'password') + ['active' => fn ($query) => $query->whereNotNull('active')];
    }

    /**
     * Z17a (second security review): laravel/ui counts wrong passwords per «user name + address» only (5, then a
     * minute's wait), so a script could try one password on every user name from one address (password spraying), or
     * one user name from many addresses, without limit. Two more counters, each kept for `auth.login_limits.minutes`:
     * per user name from any address and per address for any user name. Only wrong passwords count; a wait refuses
     * the right password too (otherwise the answer would tell the script when it found it). 0 turns a counter off
     * (an installation that sees every visitor at one address: DEPLOYMENT.md).
     *
     * @return array<string, int> key => maximum, laravel/ui's «user name + address» counter first
     */
    private function loginCounters(Request $request): array
    {
        $name = Str::transliterate(Str::lower(trim((string) $request->input($this->username()))));
        $limits = (array) config('auth.login_limits', []);

        // review of Z17a: hashed, so the keys never contain «|»: laravel/ui's key is «<typed name>|<address>», and a
        // typed name «login-ip» made it equal to the per-address key (one counter, reset every minute)
        return array_filter([
            $this->throttleKey($request) => $this->maxAttempts(),
            'login-user:'.sha1($name) => (int) ($limits['per_user'] ?? 0),
            'login-ip:'.sha1((string) $request->ip()) => (int) ($limits['per_ip'] ?? 0),
        ], fn (int $max) => $max > 0);
    }

    protected function hasTooManyLoginAttempts(Request $request)
    {
        foreach ($this->loginCounters($request) as $key => $max) {
            if ($this->limiter()->tooManyAttempts($key, $max)) {
                return true;
            }
        }

        return false;
    }

    protected function incrementLoginAttempts(Request $request)
    {
        $long = 60 * max(1, (int) config('auth.login_limits.minutes', 15));
        $first = $this->throttleKey($request);
        foreach (array_keys($this->loginCounters($request)) as $key) {
            $this->limiter()->hit($key, $key === $first ? $this->decayMinutes() * 60 : $long);
        }
    }

    /** The longest wait of the counters that are full (the message says how long) */
    protected function sendLockoutResponse(Request $request)
    {
        $seconds = 0;
        foreach ($this->loginCounters($request) as $key => $max) {
            if ($this->limiter()->tooManyAttempts($key, $max)) {
                $seconds = max($seconds, $this->limiter()->availableIn($key));
            }
        }

        throw ValidationException::withMessages([
            $this->username() => [trans('auth.throttle', ['seconds' => $seconds, 'minutes' => ceil($seconds / 60)])],
        ])->status(429);
    }

    /**
     * A right password clears only the «user name + address» counter (as before): the other two run out by
     * themselves, so the real user's sign-in does not give a script spread over many addresses a fresh start.
     */
    protected function clearLoginAttempts(Request $request)
    {
        $this->limiter()->clear($this->throttleKey($request));
    }

    public function showLoginForm()
    {
        $allowregister = \App\Support\Registration::isOpen();
        return view('welcome', compact('allowregister'));   // W01: the first page and the sign-in form in one
    }

    /**
     * GΘ
     * ΕΚΑΝΑ OVERIDE ΓΙΑ ΝΑ ΔΙΑΓΡΑΦΩ ΤΑ MAIL ΣΤΟΝ public/tmp
     * 
     * Log the user out of the application.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\RedirectResponse|\Illuminate\Http\JsonResponse
     */
    public function logout(Request $request)
    {
        // Z17a: a sign-out without a signed-in user (session expired, a second tab) ended in a 500 on the missing user
        if ($id = Auth()->id()) {
            Storage::disk('tmp')->deleteDirectory('u' . $id);
        }

        $this->guard()->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        if ($response = $this->loggedOut($request)) {
            return $response;
        }

        return $request->wantsJson()
            ? new JsonResponse([], 204)
            : redirect('/');
    }


}

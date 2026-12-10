<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Audit\AuditLog;
use App\Services\Auth\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * S06 (owner, 2026-12-03): the pages of two-step sign-in.
 * - /two-factor: the code after the password (TwoFactorGate sends the user here), «remember this computer for 5 days»;
 * - /two-factor/setup: a new key as a QR code and as text, confirmed with a first code (when an administrator requires
 *   it, right after the password; otherwise from the user's own page);
 * - /account/two-factor: the user's own page (user menu): turn it on, or off with a current code unless required.
 * Wrong codes: TwoFactor's counters (5 a minute, 20 in 15 minutes per user), each in the audit log.
 */
class TwoFactorController extends Controller
{
    // ---- the code after the password ------------------------------------------------------------------------------

    public function challenge(Request $request)
    {
        $user = $request->user();
        if ($done = $this->notPending($request, $user)) {
            return $done;
        }
        if (TwoFactor::needsSetup($user)) {
            return redirect()->route('two-factor.setup');
        }

        return view('auth.two-factor.challenge', ['days' => TwoFactor::TRUST_DAYS, 'unreadable' => TwoFactor::secretOf($user) === null]);
    }

    public function verify(Request $request)
    {
        $user = $request->user();
        if ($done = $this->notPending($request, $user)) {
            return $done;
        }
        if (TwoFactor::needsSetup($user)) {
            return redirect()->route('two-factor.setup');
        }

        $step = $this->checkCode($request, $user, (string) TwoFactor::secretOf($user), $user->two_factor_last_step);
        $this->consume($user, $step);
        TwoFactor::markPassed($request, $user);
        if ($request->boolean('remember_device')) {
            TwoFactor::trust($request, $user);
        }

        return redirect()->intended(LoginController::HOME);
    }

    // ---- setting it up --------------------------------------------------------------------------------------------

    public function setup(Request $request)
    {
        $user = $request->user();
        abort_unless(TwoFactor::enabled(), 404);
        if ($user->hasTwoFactor()) {
            return redirect()->route('two-factor.settings');
        }

        $secret = $request->session()->get(TwoFactor::PENDING);
        if (! is_string($secret) || $secret === '') {
            $secret = TwoFactor::newSecret();
            $request->session()->put(TwoFactor::PENDING, $secret);
        }

        return view('auth.two-factor.setup', [
            'qr' => TwoFactor::qrSvg($user, $secret),
            'key' => TwoFactor::grouped($secret),
            'required' => TwoFactor::needsSetup($user),
            'username' => $user->username,
        ]);
    }

    public function confirm(Request $request)
    {
        $user = $request->user();
        abort_unless(TwoFactor::enabled(), 404);
        if ($user->hasTwoFactor()) {
            return redirect()->route('two-factor.settings');
        }
        $secret = $request->session()->get(TwoFactor::PENDING);
        if (! is_string($secret) || $secret === '') {
            return redirect()->route('two-factor.setup');
        }
        $required = TwoFactor::needsSetup($user);

        $step = $this->checkCode($request, $user, $secret, null);
        // review of S06: one conditional update, so a second set-up sent at the same moment cannot replace the key
        $saved = User::whereKey($user->id)->whereNull('two_factor_confirmed_at')->toBase()->update([
            'two_factor_secret' => \Illuminate\Support\Facades\Crypt::encryptString($secret),
            'two_factor_confirmed_at' => Carbon::now(),
            'two_factor_last_step' => $step,
        ]);
        if ($saved !== 1) {
            return redirect()->route('two-factor.settings');
        }
        $user->refresh();
        AuditLog::record('two_factor_enabled', 'user', $user->id, context: ['username' => $user->username], user: $user);
        TwoFactor::markPassed($request, $user);

        return $required
            ? redirect()->intended(LoginController::HOME)
            : redirect()->route('two-factor.settings')->with('status', 'Ο έλεγχος δύο βημάτων ενεργοποιήθηκε.');
    }

    // ---- the user's own page --------------------------------------------------------------------------------------

    public function settings(Request $request)
    {
        abort_unless(TwoFactor::enabled(), 404);
        $user = $request->user();

        return view('auth.two-factor.settings', ['user' => $user]);
    }

    public function disable(Request $request)
    {
        abort_unless(TwoFactor::enabled(), 404);
        $user = $request->user();
        if (! $user->hasTwoFactor()) {
            return redirect()->route('two-factor.settings');
        }
        if ($user->two_factor_required) {
            throw ValidationException::withMessages(['code' => 'Ο Διαχειριστής έχει ορίσει τον έλεγχο δύο βημάτων υποχρεωτικό για τον λογαριασμό σας.']);
        }

        $step = $this->checkCode($request, $user, (string) TwoFactor::secretOf($user), $user->two_factor_last_step);
        $this->consume($user, $step);
        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null])->saveQuietly();
        AuditLog::record('two_factor_disabled', 'user', $user->id, context: ['username' => $user->username], user: $user);

        return redirect()->route('two-factor.settings')->with('status', 'Ο έλεγχος δύο βημάτων απενεργοποιήθηκε.');
    }

    // ---- shared ---------------------------------------------------------------------------------------------------

    /** Nothing to ask (2FA does not apply, or this session already gave the code): where the user was going */
    private function notPending(Request $request, User $user): ?RedirectResponse
    {
        return TwoFactor::pending($request, $user) ? null : redirect()->intended(LoginController::HOME);
    }

    /**
     * The typed code against $secret, newer than $lastStep; returns its step. A wrong code counts (and goes to the
     * log); while too many were wrong, even the right one waits (the answer must not tell a script it found it).
     */
    private function checkCode(Request $request, User $user, string $secret, ?int $lastStep): int
    {
        $request->validate(['code' => 'required|string|max:20'], ['code.required' => 'Γράψτε τον κωδικό της εφαρμογής.']);

        // Z33 (C1): counted before the check (TwoFactor::reserveTry), so codes sent at the same moment cannot all pass
        if ($wait = TwoFactor::reserveTry($user)) {
            $this->recordLock($user);
            $this->fail($wait);
        }

        $step = TwoFactor::verify($secret, (string) $request->input('code'), $lastStep);
        if ($step === null) {   // a wrong code: its try stays counted
            AuditLog::record('two_factor_failed', 'user', $user->id, context: ['username' => $user->username], user: $user);
            if ($wait = TwoFactor::waitSeconds($user)) {
                $this->recordLock($user);
                $this->fail($wait);
            }
            throw ValidationException::withMessages(['code' => 'Ο κωδικός δεν είναι σωστός ή έχει ήδη χρησιμοποιηθεί. Γράψτε τον τρέχοντα κωδικό της εφαρμογής.']);
        }
        TwoFactor::clearFailures($user);

        return $step;
    }

    /** The accepted code's step, taken atomically; another request took it first = the code was already used */
    private function consume(User $user, int $step): void
    {
        if (! TwoFactor::consumeStep($user, $step)) {
            throw ValidationException::withMessages(['code' => 'Ο κωδικός δεν είναι σωστός ή έχει ήδη χρησιμοποιηθεί. Γράψτε τον τρέχοντα κωδικό της εφαρμογής.']);
        }
    }

    /** One «two_factor_locked» entry per user and period (as login_locked, Z17a) */
    private function recordLock(User $user): void
    {
        if (Cache::add('two-factor-locked-logged:'.$user->id, true, TwoFactor::PERIOD_MINUTES * 60)) {
            AuditLog::record('two_factor_locked', 'user', $user->id, context: ['username' => $user->username], user: $user);
        }
    }

    private function fail(int $seconds): never
    {
        throw ValidationException::withMessages([
            'code' => trans('auth.throttle', ['seconds' => $seconds, 'minutes' => ceil($seconds / 60)]),
        ])->status(429);
    }
}

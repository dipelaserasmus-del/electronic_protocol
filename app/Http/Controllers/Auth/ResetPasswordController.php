<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Listeners\AuditAuthEvents;
use App\Services\Audit\AuditLog;
use App\Services\Users\UserAccounts;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * The link of the e-mail: a new password for the account.
 *
 * S05 (owner, 2026-12-03): on Laravel's password broker directly, without laravel/ui's ResetsPasswords trait; the
 * behaviour is the same (the new password signs the user in and opens the list).
 */
class ResetPasswordController extends Controller implements HasMiddleware
{
    /** Where the user goes after the new password */
    public const HOME = '/home/list';

    /** Who may use this controller (was the constructor's \$this->middleware(), N02). */
    public static function middleware(): array
    {
        return [
            new Middleware('guest'),
        ];
    }

    public function showResetForm(Request $request)
    {
        // Z33 (C4): a crafted link with lists (token[]=…) shows an empty form, not a server error
        $text = fn (string $key) => is_string($value = $request->query($key)) ? $value : '';

        return view('auth.passwords.reset')->with(['token' => $text('token'), 'username' => $text('username')]);
    }

    public function reset(Request $request)
    {
        $request->validate([
            'token' => 'required|string',   // Z33 (C4): a list (token[]=, username[]=) was a server error
            'username' => 'required|string|max:255',
            'password' => 'required|confirmed|min:8',
        ]);

        // Z17a: only an active account gets a new password (an inactive one could not sign in with it anyway)
        $credentials = $request->only('username', 'password', 'password_confirmation', 'token')
            + ['active' => fn ($query) => $query->whereNotNull('active')];

        $response = Password::broker()->reset($credentials, fn ($user, $password) => $this->resetPassword($user, $password));

        if ($response === Password::PASSWORD_RESET) {
            return $request->wantsJson()
                ? new JsonResponse(['message' => trans($response)], 200)
                : redirect(self::HOME)->with('status', trans($response));
        }

        // Z17a: one answer for an unknown user name and a wrong or expired token (the user name message told a script
        // which names exist), shown under «Όνομα χρήστη»
        $message = trans($response === Password::INVALID_USER ? Password::INVALID_TOKEN : $response);
        // Z17e: a refused new password (wrong or expired link, unknown user name) is in Ιστορικό ενεργειών, once per
        // user name and computer in 15 minutes (the form takes 5 a minute; a script from many computers would fill it)
        // (review: the whole name finds the account and counts the period, names are up to 255 characters; only what
        // the history shows is cut to 100)
        $typed = trim((string) $request->input('username'));
        if (AuditAuthEvents::once('reset-failed', $typed, (string) $request->ip())) {
            $user = AuditAuthEvents::account($typed);
            AuditLog::record('password_reset_failed', 'user', $user?->id, context: ['typed' => mb_substr($typed, 0, 100)], asSignedIn: false);
        }

        return \App\Support\SafeBack::redirect('/password/reset')   // Z33 (C43): never to another site
            ->withInput($request->only('username'))
            ->withErrors(['username' => $message]);
    }

    /**
     * Z17a (second security review): a new password ends the user's other sessions, as a change on the users page
     * does (UserAccounts::save): someone who suspects that another person is signed in as them resets the password,
     * and that other session must not live on.
     */
    private function resetPassword($user, string $password): void
    {
        UserAccounts::endSessions($user);

        $user->password = Hash::make($password);
        $user->setRememberToken(Str::random(60));
        $user->save();

        event(new PasswordReset($user));

        Auth::guard()->login($user);
    }
}

<?php

namespace App\Http\Controllers\Auth;

use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\ResetsPasswords;
use Illuminate\Http\Request;

class ResetPasswordController extends Controller implements HasMiddleware
{
    /*
    |--------------------------------------------------------------------------
    | Password Reset Controller
    |--------------------------------------------------------------------------
    |
    | This controller is responsible for handling password reset requests
    | and uses a simple trait to include this behavior. You're free to
    | explore this trait and override any methods you wish to tweak.
    |
    */

    use ResetsPasswords {
        resetPassword as traitResetPassword;
    }

    /**
     * Where to redirect users after resetting their password.
     *
     * @var string
     */
    protected $redirectTo = '/home/list';

    /** Who may use this controller (was the constructor's \$this->middleware(), N02). */
    public static function middleware(): array
    {
        return [
            new Middleware('guest'),
        ];
    }

    // εχω κάνει override τις functions από το trait ResetsPasswords
    public function showResetForm(Request $request, $token = null)
    {

        return view('auth.passwords.reset')->with(
            ['token' => $request->token, 'username' => $request->username]
        );
    }

    protected function rules()
    {
        return [
            'token' => 'required',
            'username' => 'required',
            'password' => 'required|confirmed|min:8',
        ];
    }

    /** Z17a: only an active account gets a new password (an inactive one could not sign in with it anyway) */
    protected function credentials(Request $request)
    {
        return $request->only(
            'username',
            'password',
            'password_confirmation',
            'token'
        ) + ['active' => fn ($query) => $query->whereNotNull('active')];
    }

    /**
     * Z17a (second security review): a new password ends the user's other sessions, as a change on the users page
     * does (UserAccounts::save): someone who suspects that another person is signed in as them resets the password,
     * and that other session must not live on.
     */
    protected function resetPassword($user, $password)
    {
        \App\Services\Users\UserAccounts::endSessions($user);
        $this->traitResetPassword($user, $password);
    }

    /**
     * Z17a: one answer for an unknown user name and a wrong or expired token (the user name message told a script
     * which names exist), shown under «Όνομα χρήστη» (laravel/ui put it under an «email» field this form does not
     * have, so nothing was shown).
     */
    protected function sendResetFailedResponse(Request $request, $response)
    {
        $message = $response === \Illuminate\Support\Facades\Password::INVALID_USER ? trans(\Illuminate\Support\Facades\Password::INVALID_TOKEN) : trans($response);
        // Z17e: a refused new password (wrong or expired link, unknown user name) is in Ιστορικό ενεργειών, once per
        // user name and computer in 15 minutes (the form takes 5 a minute; a script from many computers would fill it)
        // (review: the whole name finds the account and counts the period, names are up to 255 characters; only what
        // the history shows is cut to 100)
        $typed = trim((string) $request->input('username'));
        if (\App\Listeners\AuditAuthEvents::once('reset-failed', $typed, (string) $request->ip())) {
            $user = \App\Listeners\AuditAuthEvents::account($typed);
            \App\Services\Audit\AuditLog::record('password_reset_failed', 'user', $user?->id, context: ['typed' => mb_substr($typed, 0, 100)], asSignedIn: false);
        }

        return redirect()->back()
            ->withInput($request->only('username'))
            ->withErrors(['username' => $message]);
    }


}

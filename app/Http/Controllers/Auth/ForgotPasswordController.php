<?php

namespace App\Http\Controllers\Auth;

use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\SendsPasswordResetEmails;

class ForgotPasswordController extends Controller implements HasMiddleware
{
    /*
    |--------------------------------------------------------------------------
    | Password Reset Controller
    |--------------------------------------------------------------------------
    |
    | This controller is responsible for handling password reset emails and
    | includes a trait which assists in sending these notifications from
    | your application to your users. Feel free to explore this trait.
    |
    */

    use SendsPasswordResetEmails;

    /** Who may use this controller (was the constructor's \$this->middleware(), N02). */
    public static function middleware(): array
    {
        return [
            new Middleware('guest'),
        ];
    }

    public function showLinkRequestForm()
    {
        $allowregister = \App\Support\Registration::isOpen();

        return view('auth.passwords.email', compact('allowregister'));
    }

    /**
     * Z17a (second security review): a link for every active account with this e-mail (several accounts may share an
     * office mailbox; Laravel sent one only for the first it found), each with its own token (User::getEmailForPasswordReset).
     * At most one a minute per account (the broker's throttle), at most 10 accounts.
     */
    public function sendResetLinkEmail(\Illuminate\Http\Request $request)
    {
        $this->validateEmail($request);
        $users = \App\Models\User::where('email', (string) $request->input('email'))->whereNotNull('active')->limit(10)->get();
        foreach ($users as $user) {
            $this->broker()->sendResetLink(['username' => $user->username]);
        }

        return $this->sendResetLinkResponse($request, \Illuminate\Support\Facades\Password::RESET_LINK_SENT);
    }

    /**
     * Z03 (security review): the same answer whether the e-mail has an account or not (and when one was just sent), so
     * the form does not tell who has an account here
     */
    protected function sendResetLinkResponse(\Illuminate\Http\Request $request, $response)
    {
        return back()->with('status', self::SAME_ANSWER);
    }

    protected function sendResetLinkFailedResponse(\Illuminate\Http\Request $request, $response)
    {
        return back()->with('status', self::SAME_ANSWER);
    }

    public const SAME_ANSWER = 'Αν το e-mail ανήκει σε λογαριασμό, στάλθηκε σε αυτό σύνδεσμος για νέο κωδικό.';
}

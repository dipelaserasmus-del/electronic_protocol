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

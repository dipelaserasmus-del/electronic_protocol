<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Password;

/**
 * «Ξεχάσατε τον κωδικό;»: the e-mail with a link for a new password.
 *
 * S05 (owner, 2026-12-03): on Laravel's password broker directly, without laravel/ui's SendsPasswordResetEmails trait.
 */
class ForgotPasswordController extends Controller implements HasMiddleware
{
    public const SAME_ANSWER = 'Αν το e-mail ανήκει σε λογαριασμό, στάλθηκε σε αυτό σύνδεσμος για νέο κωδικό.';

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
     *
     * Z03 (security review): the same answer whether the e-mail has an account or not (and when one was just sent), so
     * the form does not tell who has an account here.
     */
    public function sendResetLinkEmail(Request $request)
    {
        $request->validate(['email' => 'required|email']);

        $users = User::where('email', (string) $request->input('email'))->whereNotNull('active')->limit(10)->get();
        foreach ($users as $user) {
            Password::broker()->sendResetLink(['username' => $user->username]);
        }

        return back()->with('status', self::SAME_ANSWER);
    }
}

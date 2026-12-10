<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Listeners\AuditAuthEvents;
use App\Services\Audit\AuditLog;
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
     *
     * Z35 (P13, penetration test): and in the same time. A known address took about 200 ms longer (the token's hash and
     * the e-mail sent while the browser waited; a real mail server adds more), so the answer's time told who has an
     * account. Now the answer is given before anything is looked up: the lookup, the links and the history's entries are
     * done after the response has gone (Laravel's defer(): PHP-FPM closes the connection first), so both paths answer
     * after the same work, the validation alone.
     */
    public function sendResetLinkEmail(Request $request)
    {
        $request->validate(['email' => 'required|email']);

        $email = (string) $request->input('email');
        $ip = (string) $request->ip();
        \Illuminate\Support\defer(fn () => self::sendLinks($email, $ip), always: true);

        return \App\Support\SafeBack::redirect('/password/resetForm')->with('status', self::SAME_ANSWER);   // Z33 (C43)
    }

    /** Z35 (P13): after the response; a failure (the mail server) is logged, never shown, and the next account still gets its link */
    public static function sendLinks(string $email, string $ip): void
    {
        $users = User::where('email', $email)->whereNotNull('active')->limit(10)->get();
        foreach ($users as $user) {
            try {
                // Z17e: each link sent is in Ιστορικό ενεργειών (the broker sends at most one a minute per account)
                if (Password::broker()->sendResetLink(['username' => $user->username]) === Password::RESET_LINK_SENT) {
                    AuditLog::record('password_reset_requested', 'user', $user->id, asSignedIn: false);   // anyone may ask: the account is what it is about, not who asked
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
        // Z17e: an e-mail without an active account too (someone trying addresses), once per address and computer in 15 minutes
        $typed = trim($email);   // the whole address counts the period, the history shows 100
        if ($users->isEmpty() && AuditAuthEvents::once('reset-request', $typed, $ip)) {
            AuditLog::record('password_reset_requested', 'user', null, context: ['typed' => mb_substr($typed, 0, 100)], asSignedIn: false);
        }
    }
}

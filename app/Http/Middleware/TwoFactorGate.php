<?php

namespace App\Http\Middleware;

use App\Services\Auth\TwoFactor;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * S06: a signed-in user to whom two-step sign-in applies reaches only the code page (or the set-up page, when an
 * administrator requires it and it is not set up yet), sign-out and the public pages, until a code is accepted in
 * this session or the browser is remembered for this user (5 days). Runs on every web request after EnsureActiveUser,
 * so no route can be forgotten: the sign-in form, «Να με θυμάσαι», the password-reset link and Livewire all pass here.
 */
class TwoFactorGate
{
    /** Route names reachable before the code */
    private const OPEN = ['two-factor.challenge', 'two-factor.verify', 'two-factor.setup', 'two-factor.confirm', 'logout'];

    /** Public paths (they need no sign-in anyway) */
    private const PUBLIC = ['about', 'brand/*', 'up'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();
        if (! $user || ! TwoFactor::applies($user) || TwoFactor::passed($request, $user)) {
            return $next($request);
        }
        if (! TwoFactor::needsSetup($user) && TwoFactor::trusted($request, $user)) {
            $request->session()->put(TwoFactor::PASSED, $user->id);   // a remembered computer: no new session id needed

            return $next($request);
        }
        if (in_array($request->route()?->getName(), self::OPEN, true) || $request->is(...self::PUBLIC)) {
            return $next($request);
        }
        if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
            abort(401);
        }
        if ($request->isMethod('GET')) {
            redirect()->setIntendedUrl($request->fullUrl());
        }

        return redirect()->route(TwoFactor::needsSetup($user) ? 'two-factor.setup' : 'two-factor.challenge');
    }
}

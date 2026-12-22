<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class TouchUserActivity
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Αν ο χρήστης είναι συνδεδεμένος, ανανέωσε το session timestamp του.
        // Z17a (second security review): only this session's row. Touching every row of the user kept a session left
        // open on another computer (or a stolen cookie) alive for ever while the user worked elsewhere.
        if (Auth::check() && $request->hasSession()) {
            DB::table(config('session.table') ?: 'sessions')
                ->where('id', $request->session()->getId())
                ->where('user_id', Auth::id())
                ->update(['last_activity' => time()]);
            \App\Support\LastSeen::touch(Auth::user());   // S09: kept after the session is gone
        }

        return $next($request);
    }
}

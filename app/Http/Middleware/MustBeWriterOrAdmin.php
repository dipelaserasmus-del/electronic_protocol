<?php

namespace App\Http\Middleware;

use Closure;

class MustBeWriterOrAdmin
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next, $url)
    {
        $user = $request->user();

        if (\App\Support\Roles::writes($user)) {   // S08: every role but the reader, the Υπεύθυνος Πρωτοκόλλου too
            return $next($request);
        }
        return redirect($url);
    }
}

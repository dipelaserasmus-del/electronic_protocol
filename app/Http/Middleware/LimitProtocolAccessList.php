<?php

namespace App\Http\Middleware;

use Closure;
use App\Policies\ProtocolPolicy;

/**
 * «Περιορισμός λίστας» (setting limitProtocolAccessList): writers and readers see only their own and their assigned
 * protocols, so pages of the whole book (printing) send them back. The rule: ProtocolPolicy::isLimited (Z06: one
 * place, also used by the Livewire components of those pages).
 */
class LimitProtocolAccessList
{
    public function handle($request, Closure $next)
    {
        if (ProtocolPolicy::isLimited($request->user())) {
            return \App\Support\SafeBack::redirect();   // Z33 (C43): never to another site
        }

        return $next($request);
    }
}

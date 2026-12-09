<?php

namespace App\Http\Middleware;

use App\Exceptions\Handler;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Z31 (B07: «diagnose random timeouts / 500s with request ids»): every line the application logs during a request
 * carries the request's reference code (request_id, the same «E-XXXXXX» an error page shows, Handler::errorId()), so the
 * lines of one request can be found together in Αρχεία καταγραφής; the response says it in X-Request-Id. The log stays in
 * Laravel's plain format: the log viewer (R6e) reads those lines.
 */
class RequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        Log::shareContext(['request_id' => Handler::errorId()]);
        $response = $next($request);
        $response->headers->set('X-Request-Id', Handler::errorId());

        return $response;
    }
}

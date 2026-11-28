<?php

use App\Http\Middleware\LimitProtocolAccessList;
use App\Http\Middleware\MustBeAdmin;
use App\Http\Middleware\MustBeWriterOrAdmin;
use App\Http\Middleware\ProtocolEmail;
use App\Http\Middleware\PurgeTrashDaily;
use App\Http\Middleware\RedirectAfterLogin;
use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\TouchUserActivity;
use App\Support\Home;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // logged-in user opens /login → their home page (R3e: their choice, or the role's)
        $middleware->redirectUsersTo(fn () => auth()->user() ? \App\Support\Navigation::landing(auth()->user()) : Home::LIST);
        $middleware->web(append: [EnsureActiveUser::class, TouchUserActivity::class, PurgeTrashDaily::class]);   // R6a: EnsureActiveUser
        $middleware->prepend(\App\Http\Middleware\SecurityHeaders::class);   // Z02: every response; before the session starts
        // review of Z04: HTTPS done by another server in front (a reverse proxy) is seen only when that server is
        // trusted: TRUSTED_PROXIES in .env, «*» or addresses / ranges separated by commas; empty (default) trusts none
        if (($proxies = trim((string) env('TRUSTED_PROXIES', ''))) !== '') {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }
        $middleware->alias([
            'admin' => MustBeAdmin::class,
            'writer' => MustBeWriterOrAdmin::class,
            'email' => ProtocolEmail::class,
            'limitList' => LimitProtocolAccessList::class,
            'redirectAfterLogin' => RedirectAfterLogin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })
    ->create();

// B04 error pages (reference code, details for administrators only) live in App\Exceptions\Handler.
$app->singleton(Illuminate\Contracts\Debug\ExceptionHandler::class, App\Exceptions\Handler::class);

return $app;

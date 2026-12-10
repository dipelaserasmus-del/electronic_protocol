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
        // R6a: EnsureActiveUser; S06: TwoFactorGate right after it (an inactive user is signed out first)
        $middleware->web(append: [EnsureActiveUser::class, \App\Http\Middleware\TwoFactorGate::class, TouchUserActivity::class, PurgeTrashDaily::class]);
        $middleware->prepend(\App\Http\Middleware\SecurityHeaders::class);   // Z02: every response; before the session starts
        $middleware->prepend(\App\Http\Middleware\RequestId::class);   // Z31 (B07): the request's code on its log lines
        // review of Z04: HTTPS done by another server in front (a reverse proxy) is seen only when that server is
        // trusted: TRUSTED_PROXIES in .env. Z33 (C41): read in config/trustedproxy.php (Laravel's TrustProxies reads
        // it for each request); an env() here ran before .env was loaded, so the setting never applied on the server.
        // Z35 (P7): the server answers only to its own names (APP_URL, APP_EXTRA_HOSTS, localhost); appended, so after
        // TrustProxies. Not Laravel's trustHosts(): see the class.
        $middleware->append(\App\Http\Middleware\TrustedHosts::class);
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

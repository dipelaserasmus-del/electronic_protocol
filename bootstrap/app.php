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
        // trusted: TRUSTED_PROXIES in .env, addresses / ranges separated by commas; empty (default) trusts none.
        // Z17a (second security review): «*» is no longer accepted (trusts none): it trusted every sender, so anyone could
        // name their own address in X-Forwarded-For and start the sign-in limits afresh with each try
        $proxies = array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))),
            fn (string $p) => $p !== '' && $p !== '*' && ! str_contains($p, '0.0.0.0/0') && $p !== '::/0'));
        if ($proxies !== []) {
            $middleware->trustProxies(at: $proxies);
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

<?php

namespace Tests\Feature;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;

/**
 * N02 safety net: which middleware (login, admin, writer, e-mail, list limit, throttle…) guards each route.
 * Restructuring routes/controllers must not silently drop a guard, so the full list per route is compared with
 * a committed snapshot (tests/Feature/snapshots/route-middleware.json). A deliberate change: run the suite with
 * UPDATE_ROUTE_SNAPSHOT=1 and review the diff of the JSON file.
 */
class RouteAccessTest extends FeatureTestCase
{
    private const SNAPSHOT = __DIR__.'/snapshots/route-middleware.json';

    /** Routes a visitor may open without logging in. */
    private const PUBLIC = [
        'GET /', 'GET about', 'GET login', 'POST login', 'POST logout', 'GET register', 'POST register',
        'GET brand/{file}',   // W03: the administrator's own logo and banner (the first page is the sign-in page)
        'GET password/resetForm', 'POST password/email', 'GET password/reset', 'POST password/reset',
    ];

    /**
     * Z06: Livewire's own endpoints (every component's actions, uploads) take no login middleware: each component
     * checks the user itself (LivewireAccessTest). They are in the snapshot so a change to their middleware is seen.
     */
    private const LIVEWIRE = ['POST livewire-*/update', 'POST livewire-*/upload-file', 'GET livewire-*/preview-file/{filename}'];

    public function test_every_route_keeps_its_middleware(): void
    {
        $actual = $this->routeMiddleware();

        if (getenv('UPDATE_ROUTE_SNAPSHOT')) {
            @mkdir(dirname(self::SNAPSHOT), 0777, true);
            file_put_contents(self::SNAPSHOT, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        }

        $expected = json_decode(file_get_contents(self::SNAPSHOT), true);
        $this->assertSame($expected, $actual);
    }

    public function test_every_non_public_route_requires_login(): void
    {
        foreach ($this->routeMiddleware() as $route => $middleware) {
            if (in_array($route, self::PUBLIC, true) || in_array($route, self::LIVEWIRE, true)) {
                continue;
            }
            $this->assertContains('auth', $middleware, "$route must require login");
        }
    }

    public function test_guest_is_sent_to_login_from_protected_pages(): void
    {
        foreach ($this->appRoutes() as $key => $route) {
            if (in_array($key, self::PUBLIC, true) || in_array($key, self::LIVEWIRE, true)) {
                continue;
            }
            $uri = '/'.ltrim(preg_replace('/\{[^}]+\}/', '1', $route->uri()), '/');
            $method = strtolower($route->methods()[0]);
            $this->$method($uri)->assertRedirect('/login');
        }
    }

    /**
     * Was RedirectIfAuthenticated + RouteServiceProvider::HOME; now redirectUsersTo() in bootstrap/app.php.
     * R3e (owner, 2026-11-20): on their home page: their choice, or their role's (config/landing-page.php).
     */
    public function test_logged_in_user_opening_login_lands_on_their_home_page(): void
    {
        $this->actingAs($this->admin())->get('/login')->assertRedirect('/home/list');
        $writer = $this->writer();
        $this->actingAs($writer)->get('/login')->assertRedirect(config('landing-page.page.3'));
        \App\Support\UserPreferences::set($writer, 'home', 'e');
        $this->actingAs($writer->fresh())->get('/login')->assertRedirect('/home/list/e');
    }

    public function test_the_snapshot_holds_the_view_routes_and_livewire_endpoints(): void
    {
        $routes = array_keys($this->routeMiddleware());
        foreach (['GET checks', 'GET history', 'GET folder-suggestions', 'GET branding', ...self::LIVEWIRE] as $route) {
            $this->assertContains($route, $routes, "$route is not checked");
        }
    }

    /**
     * "METHOD uri" => sorted, de-duplicated middleware of every route served by app controllers / closures, by
     * Route::view (Z06) and Livewire's endpoints (Z06; their prefix, a hash, written as livewire-*).
     */
    private function routeMiddleware(): array
    {
        $map = [];
        foreach ($this->appRoutes() as $key => $route) {
            $middleware = array_values(array_unique(array_map(fn ($m) => is_string($m) ? $m : get_class($m), $route->gatherMiddleware())));
            sort($middleware);
            $map[$key] = $middleware;
        }
        ksort($map);

        return $map;
    }

    /** @return array<string, Route> */
    private function appRoutes(): array
    {
        $routes = [];
        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            $action = ltrim($route->getActionName(), '\\');
            $livewire = preg_match('#^livewire-[0-9a-f]+/(update|upload-file|preview-file/\{filename\})$#', $route->uri());
            if (! str_starts_with($action, 'App\\') && $action !== 'Closure'
                && $action !== \Illuminate\Routing\ViewController::class && ! $livewire) {
                continue;   // vendor routes (debugbar, storage, health check, Livewire's scripts)
            }
            if ($action === 'Closure' && $route->uri() !== '/') {
                continue;
            }
            $method = collect($route->methods())->reject(fn ($m) => $m === 'HEAD')->first();
            $routes[$method.' '.preg_replace('#^livewire-[0-9a-f]+/#', 'livewire-*/', $route->uri())] = $route;
        }

        return $routes;
    }
}

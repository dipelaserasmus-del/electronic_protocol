<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Z35 (P7, penetration test): the server answers only to its own names.
 *
 * It answered to any name in the request's Host. A page on the internet opened by someone in the office could then use
 * «DNS rebinding»: its own name (attacker.example) is made to point at the server's address in the office, and the
 * browser treats the application as a page of that site, which the page's script may read and drive (sign-in tries
 * from the victim's computer, every page that needs no sign-in). Every absolute address the application wrote (forms,
 * redirects, styles) also followed the asked name. A browser always sends the name of the page's own address, which a
 * site cannot choose to be the school's, so refusing every other name ends both.
 *
 * Allowed: the name of APP_URL, the names in APP_EXTRA_HOSTS (`app.extra_hosts`: the server's IP address, when the
 * users type its name, and the other way round), and ALWAYS. The port is not compared (8080, 8081, 8090 all work).
 * Anything else is 400 with a short text, before the session starts and before any page is built.
 *
 * Laravel's own TrustHosts is not used: it only sets Symfony's list, which is checked when an address is built (a
 * page that builds none answered anyway), it is off in the `local` environment and in tests, and it answers 404.
 * The list is read from configuration for each request (never env() here: bootstrap/app.php runs before .env is
 * loaded, Z33 C41). Appended to the global middleware, so after TrustProxies: behind a trusted proxy the name is the
 * one it forwards (X-Forwarded-Host).
 */
final class TrustedHosts
{
    /**
     * Always allowed: the server itself (on-server checks, the development and rehearsal stacks at localhost:8080, 8081,
     * 8090) and Docker's name for the computer (the browser tests on a Mac). No other site's page can make a browser
     * send one of these: they are its own names for the computer it runs on.
     */
    public const ALWAYS = ['localhost', '127.0.0.1', '[::1]', 'host.docker.internal'];

    public const REFUSED = "400 Bad Request: this server does not answer to that name.\n"
        ."Η διεύθυνση δεν είναι αυτή του Ηλεκτρονικού Πρωτοκόλλου. Ο διαχειριστής του διακομιστή τη δηλώνει στο APP_URL ή στο APP_EXTRA_HOSTS.\n";

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $host = rtrim($request->getHost(), '.');   // «server.school.gr.» is the same name
        } catch (SuspiciousOperationException) {
            $host = '';   // characters no host name has
        }
        if ($host === '' || ! in_array($host, self::allowed(), true)) {
            self::note($host);

            return response(self::REFUSED, 400, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        return $next($request);
    }

    /**
     * Z36 (review of Z35 P7): the refused name goes to the application's log (storage/logs, Αρχεία καταγραφής), so the
     * system operator sees which name to add to APP_EXTRA_HOSTS (nginx's access log does not keep the Host). Once per
     * name an hour and at most 30 names an hour, so a flood of requests cannot fill the log; only the characters of a
     * host name, at most 100.
     */
    private static function note(string $host): void
    {
        $shown = substr((string) preg_replace('/[^a-z0-9.:\[\]_-]/', '?', strtolower($host)), 0, 100);
        $shown = $shown === '' ? '(no valid name)' : $shown;
        try {
            if (Cache::add('trusted-hosts.refused.'.sha1($shown), true, 3600)
                && RateLimiter::attempt('trusted-hosts.refused', 30, fn () => true, 3600)) {
                Log::warning("Refused a request for the name «{$shown}»: add it to APP_EXTRA_HOSTS if it is this server's.");
            }
        } catch (\Throwable) {
            // the note is a help only; the refusal stands
        }
    }

    /** @return list<string> the names this server answers to, lower case, without port */
    public static function allowed(): array
    {
        $names = [(string) config('app.url'), ...array_map('strval', (array) config('app.extra_hosts', [])), ...self::ALWAYS];

        return array_values(array_unique(array_filter(array_map(self::name(...), $names), fn (string $n) => $n !== '')));
    }

    /**
     * A name as written in .env, as the request's host would be: «http://192.168.1.10:8080/» → «192.168.1.10»,
     * «Server.School.gr» → «server.school.gr», «fe80::1» → «[fe80::1]» (Symfony keeps an IPv6 address in brackets).
     */
    public static function name(string $written): string
    {
        $name = strtolower(trim($written));
        if (str_contains($name, '://')) {
            $name = (string) parse_url($name, PHP_URL_HOST);
        }
        $name = (string) preg_replace('~/.*$~', '', $name);   // a path
        if (preg_match('/^(\[[^\]]+\])(?::\d+)?$/', $name, $m)) {
            return $m[1];
        }
        if (substr_count($name, ':') > 1) {
            return '['.$name.']';
        }

        return rtrim((string) preg_replace('/:\d*$/', '', $name), '.');
    }
}

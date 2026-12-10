<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Z02: security headers on every response, and the session cookie marked Secure when the site is reached over HTTPS.
 *
 * - On every response: no MIME sniffing, frames only from this site, the address sent to other sites only as this
 *   site's name, no camera / microphone / location; Strict-Transport-Security over HTTPS only (an office server
 *   reached over plain HTTP must stay reachable).
 * - On HTML pages without a rule of their own, a Content-Security-Policy (CSP): scripts, styles, pictures, fonts,
 *   frames and requests only from this site; no plugins; forms only to this site; the page framed only by this site.
 *   Responses that set their own, stricter rule keep it: an e-mail's HTML (InboxController), previews
 *   (Attachments\Preview), files (SafeFile). PDFs and pictures get none: a CSP on a PDF can stop the browser's viewer.
 *
 * Livewire and Alpine evaluate the pages' expressions and add inline scripts, so script-src needs 'unsafe-inline'
 * 'unsafe-eval': the rule keeps scripts from other sites out, not inline ones (Alpine's CSP build would need every
 * x-on / x-data expression rewritten; see docs/reports/Z02.md).
 */
final class SecurityHeaders
{
    public static function policy(): string
    {
        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' 'unsafe-eval'",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob:",
            "font-src 'self' data:",
            "connect-src 'self'",
            "frame-src 'self' blob:",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
        ]);
    }

    public function handle(Request $request, Closure $next): Response
    {
        // SESSION_SECURE_COOKIE empty: Secure exactly when this request came over HTTPS (set before the session starts)
        if (config('session.secure') === null && $request->isSecure()) {
            config(['session.secure' => true]);
        }

        $response = $next($request);

        $headers = $response->headers;
        $defaults = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'same-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
        ];
        foreach ($defaults as $name => $value) {
            if (! $headers->has($name)) {
                $headers->set($name, $value);
            }
        }
        if ($request->isSecure() && ! $headers->has('Strict-Transport-Security')) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000');
        }
        // Z29: a response with its own, stricter rule is a document of its own (an e-mail's HTML in its sandboxed frame, a
        // preview, a file): the development debug bar must not be written into it. Its stylesheet, a link, is blocked
        // there, so the bar showed as plain text inside the e-mail, made the frame taller and moved the inbox (and the
        // browser tests reported the blocked stylesheet as the inbox page breaking its rule). Not installed in production.
        if ($headers->has('Content-Security-Policy') && app()->bound('debugbar')) {
            app('debugbar')->disable();
        }
        $html = str_starts_with(strtolower((string) $headers->get('Content-Type', 'text/html')), 'text/html');
        if (! $headers->has('Content-Security-Policy') && $html) {
            $headers->set('Content-Security-Policy', self::policy());
        }
        // Z33 (C45, third security review): a signed-in user's pages are not kept by the browser, so on a shared PC the
        // Back button after «Έξοδος» asks the server (the sign-in page) instead of showing the previous user's protocol,
        // printout or inbox. Livewire marks its own pages so; the printouts and other plain pages were only «no-cache».
        if ($html && $request->hasSession() && $request->user() !== null) {
            $headers->addCacheControlDirective('no-store');
            $headers->addCacheControlDirective('private');
        }

        return $response;
    }
}

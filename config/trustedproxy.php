<?php

/*
 * The other server in front of this one that does HTTPS (a reverse proxy), whose X-Forwarded-* headers are believed:
 * TRUSTED_PROXIES in .env, addresses / ranges separated by commas; empty (the default) trusts none.
 *
 * Z33 (C41): read here, as configuration, and not with env() in bootstrap/app.php: that closure runs while
 * public/index.php makes the HTTP kernel, before the kernel loads .env, so on the server the value was always empty
 * and the setting did nothing. Laravel's TrustProxies middleware reads `trustedproxy.proxies` for each request.
 *
 * Z17a (second security review): «*» (and «0.0.0.0/0», «::/0») is not accepted (trusts none): it trusted every sender,
 * so anyone could name their own address in X-Forwarded-For and start the sign-in limits afresh with each try.
 */
return [
    'proxies' => array_values(array_filter(
        array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))),
        fn (string $p) => $p !== '' && $p !== '*' && ! str_contains($p, '0.0.0.0/0') && $p !== '::/0',
    )),
];

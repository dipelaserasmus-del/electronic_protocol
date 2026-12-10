<?php

namespace App\Support;

/**
 * W02 (owner, 2026-12-01): the user manual as HTML pages, built from docs/manual/*.md by `php artisan manual:build`
 * into public/manual/ (static files: the web server sends them, no sign-in). The first page links to it only once
 * it is built; until then the link says «σύντομα». GR01: the link opens the Greek edition (manual/el/) when it is
 * there. Guide: docs/MANUAL-HTML.md.
 */
final class Manual
{
    public const DIR = 'manual';

    /** GR01: the Greek edition's folder inside the manual (docs/manual/el → public/manual/el). */
    public const GREEK = 'el';

    public static function isBuilt(): bool
    {
        return is_file(public_path(self::DIR.'/index.html'));
    }

    /** The manual's first page, in Greek when the Greek edition is there; null while it is not built. */
    public static function url(): ?string
    {
        if (! self::isBuilt()) {
            return null;
        }

        return is_file(public_path(self::DIR.'/'.self::GREEK.'/index.html'))
            ? asset(self::DIR.'/'.self::GREEK.'/index.html')
            : asset(self::DIR.'/index.html');
    }
}

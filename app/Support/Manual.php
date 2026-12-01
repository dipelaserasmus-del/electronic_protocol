<?php

namespace App\Support;

/**
 * W02 (owner, 2026-12-01): the user manual as HTML pages, built from docs/manual/*.md by `php artisan manual:build`
 * into public/manual/ (static files: the web server sends them, no sign-in). The first page links to it only once
 * it is built; until then the link says «σύντομα». Guide: docs/MANUAL-HTML.md.
 */
final class Manual
{
    public const DIR = 'manual';

    public static function isBuilt(): bool
    {
        return is_file(public_path(self::DIR.'/index.html'));
    }

    /** The manual's first page, or null while it is not built. */
    public static function url(): ?string
    {
        return self::isBuilt() ? asset(self::DIR.'/index.html') : null;
    }
}

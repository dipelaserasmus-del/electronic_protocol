<?php

namespace App\Support;

use App\Models\User;

/**
 * W02 (owner, 2026-12-01): the user manual as HTML pages, built from docs/manual/*.md by `php artisan manual:build`
 * into public/manual/ (static files: the web server sends them, no sign-in). The first page links to it only once
 * it is built; until then the link says «σύντομα». GR01: the link opens the Greek edition (manual/el/) when it is
 * there. R3r: the user menu links to the parts for the user's role (forUser()). Guide: docs/MANUAL-HTML.md.
 */
final class Manual
{
    public const DIR = 'manual';

    /** GR01: the Greek edition's folder inside the manual (docs/manual/el → public/manual/el). */
    public const GREEK = 'el';

    /** R3r: the manual's parts (folders) and their titles. */
    private const PARTS = [
        'admin' => 'Εγχειρίδιο διαχειριστή',
        'user' => 'Εγχειρίδιο χρήστη',
        'sysops' => 'Εγχειρίδιο διακομιστή',
    ];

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

    /**
     * R3r (owner, 2026-12-13): the manuals linked from the user menu, by the user's role: all three parts for
     * Διαχειριστής (their own first), the user manual for every other role (its first page says what each may do). Each
     * in Greek when that page is there, else in English; none while the manual is not built.
     *
     * @return array<string, array{label: string, url: string}> part (its folder) => link
     */
    public static function forUser(User $user): array
    {
        $parts = $user->role?->role === Navigation::ADMIN ? ['admin', 'user', 'sysops'] : ['user'];
        $links = [];
        foreach ($parts as $part) {
            foreach ([self::DIR.'/'.self::GREEK, self::DIR] as $edition) {
                $page = "$edition/$part/index.html";
                if (is_file(public_path($page))) {
                    $links[$part] = ['label' => self::PARTS[$part], 'url' => asset($page)];
                    break;
                }
            }
        }

        return $links;
    }
}

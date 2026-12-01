<?php

namespace App\Support;

use App\Models\Config;

/**
 * W01 (owner, 2026-12-01): the institution's logo and banner. One setting, `showLogo` (Ρυθμίσεις → Υπηρεσία/Οργανισμός),
 * on unless an administrator turns it off: the logo at the top left of every page and the banner above the sign-in form.
 *
 * The pictures are files in public/images/brand/ (WebP, made small for a fast first load; see docs/BRANDING.md):
 * another institution replaces those files, or turns the setting off.
 */
final class Branding
{
    public const SETTING = 'showLogo';

    public const DIR = 'images/brand';

    /** Never stored (fresh installation, or a row without a value) counts as on. */
    public static function showLogo(): bool
    {
        $value = Config::getConfigValueOf(self::SETTING);

        return $value === null || $value === '' || (bool) $value;
    }

    public static function asset(string $file): string
    {
        return asset(self::DIR.'/'.$file);
    }
}

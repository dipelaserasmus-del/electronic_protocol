<?php

namespace App\Support;

use App\Models\Config;
use Illuminate\Support\Facades\Storage;

/**
 * W01 (owner, 2026-12-01): the institution's logo and banner. One setting, `showLogo` (Ρυθμίσεις → Υπηρεσία/Οργανισμός),
 * on unless an administrator turns it off: the logo at the top left of every page and the banner above the sign-in form.
 *
 * The pictures are small WebP files (see docs/BRANDING.md): those that came with the application in
 * public/images/brand/, or (W03) the administrator's own, made from an upload (Διαχείριση → Λογότυπο και banner,
 * App\Services\Branding\BrandImages) into storage/app/brand/ and served by /brand/{file} with their version in the address.
 */
final class Branding
{
    public const SETTING = 'showLogo';

    public const DIR = 'images/brand';

    public const STORE = 'brand';   // W03: on the "local" disk (storage/app/brand)

    /** Never stored (fresh installation, or a row without a value) counts as on. */
    public static function showLogo(): bool
    {
        $value = Config::getConfigValueOf(self::SETTING);

        return $value === null || $value === '' || (bool) $value;
    }

    public static function asset(string $file): string
    {
        $own = self::own(str_starts_with($file, 'logo') ? 'logo' : 'banner');

        return $own ? url('/brand/'.$file).'?v='.$own['v'] : asset(self::DIR.'/'.$file);
    }

    /**
     * W03: the administrator's own logo or banner: ['v' => version] (the banner also 'w', 'h' as drawn at 2000 px wide
     * and 'paper', its edges' colour); null = the pictures that came with the application. Read once per request.
     */
    public static function own(string $kind): ?array
    {
        $all = once(function () {
            $rows = Config::whereIn('key', ['brandLogo', 'brandBanner'])->pluck('value', 'key')->all();
            $own = [];
            // the files must be there too: a database restored on a server without storage/app/brand keeps the
            // application's own pictures instead of broken ones
            foreach (['logo' => ['brandLogo', 'logo-48.webp'], 'banner' => ['brandBanner', 'banner-1200.webp']] as $k => [$key, $file]) {
                $meta = json_decode((string) ($rows[$key] ?? ''), true);
                $own[$k] = is_array($meta) && ! empty($meta['v']) && Storage::exists(self::STORE.'/'.$file) ? $meta : null;
            }

            return $own;
        });

        return $all[$kind === 'logo' ? 'logo' : 'banner'];
    }

    /** The banner's size for the page's width / height attributes (nothing moves while it loads) */
    public static function bannerSize(): array
    {
        $own = self::own('banner');

        return $own ? [(int) $own['w'], (int) $own['h']] : [2000, 400];
    }
}

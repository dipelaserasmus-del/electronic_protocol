<?php

namespace App\Services\Branding;

use App\Models\Config;
use App\Support\Branding;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Once;

/**
 * W03 (owner, 2026-12-01): the administrator's own logo and banner (Διαχείριση → Λογότυπο και banner). The uploaded
 * picture is checked (type by its content, size, shape), made into the small WebP files the pages use (the same names
 * as the files in public/images/brand) under storage/app/brand, and the setting brandLogo / brandBanner records the
 * version (and the banner's size and paper colour). The uploaded file itself is not kept.
 */
final class BrandImages
{
    public const MAX_KB = 5120;   // 5 MB, as the stamp's emblem

    public const MAX_PIXELS = 36_000_000;   // 6000 × 6000

    public const LOGO_MIN = 144;   // the largest logo file (3× screens)

    public const BANNER_MIN_WIDTH = 1200;

    public const BANNER_RATIO = [3.0, 8.0];   // width / height; W01's banner is 5:1

    public const QUALITY = 85;

    public const FILES = [
        'logo' => ['logo-48.webp' => 48, 'logo-96.webp' => 96, 'logo-144.webp' => 144],
        'banner' => ['banner-640.webp' => 640, 'banner-1200.webp' => 1200, 'banner-2000.webp' => 2000, 'background.webp' => 0],
    ];

    public const SETTING = ['logo' => 'brandLogo', 'banner' => 'brandBanner'];

    /** Why this picture cannot be used, in words for the administrator; null when it can. */
    public static function problem(string $path, string $kind): ?string
    {
        $info = @getimagesize($path);   // the content, not only the name
        if (! $info || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) {
            return 'Το αρχείο δεν είναι εικόνα PNG, JPG ή WEBP.';
        }
        [$w, $h] = $info;
        if ($w * $h > self::MAX_PIXELS) {
            return "Η εικόνα είναι πολύ μεγάλη ({$w} × {$h}): έως 6000 × 6000 pixels.";
        }
        // review of W03: a damaged file whose header is intact passes getimagesize(); GD must be able to read it all
        $img = @imagecreatefromstring((string) file_get_contents($path));
        if (! $img) {
            return 'Η εικόνα δεν διαβάζεται: το αρχείο είναι κατεστραμμένο ή ελλιπές. Δοκιμάστε να το αποθηκεύσετε ξανά ως PNG ή JPG.';
        }
        unset($img);
        if ($kind === 'logo') {
            return min($w, $h) < self::LOGO_MIN
                ? "Το λογότυπο είναι πολύ μικρό ({$w} × {$h}): τουλάχιστον ".self::LOGO_MIN.' × '.self::LOGO_MIN.' pixels, ιδανικά 512 × 512.'
                : null;
        }
        $ratio = $w / max(1, $h);
        if ($ratio < self::BANNER_RATIO[0] || $ratio > self::BANNER_RATIO[1]) {
            return "Το banner πρέπει να είναι οριζόντια λωρίδα, από 3 έως 8 φορές πιο φαρδύ από ψηλό (αυτό είναι {$w} × {$h}). Ιδανικά 2000 × 400.";
        }
        if ($w < self::BANNER_MIN_WIDTH) {
            return "Το banner είναι πολύ μικρό ({$w} × {$h}): πλάτος τουλάχιστον ".self::BANNER_MIN_WIDTH.' pixels, ιδανικά 2000.';
        }

        return null;
    }

    /** W03: the picture as it will be shown, small (logo 144 px, banner 1200 px wide), as a data: address for the page */
    public static function preview(string $path, string $kind): ?string
    {
        $files = self::make($path, $kind, $kind === 'logo' ? ['logo-144.webp'] : ['banner-1200.webp']);

        return $files ? 'data:image/webp;base64,'.base64_encode(reset($files)) : null;
    }

    /** Make the WebP files of $kind from the picture at $path and record the new version. Call problem() first. */
    public static function store(string $path, string $kind): void
    {
        $files = self::make($path, $kind, array_keys(self::FILES[$kind]), $meta);
        if (! $files) {
            throw new \RuntimeException('unreadable picture');
        }
        foreach ($files as $file => $bytes) {
            Storage::put(Branding::STORE.'/'.$file, $bytes);
        }
        Config::setConfigValueOf(self::SETTING[$kind], json_encode($meta));
        Once::flush();
    }

    /** the WebP files named in $only (file => bytes); null when the picture cannot be read */
    private static function make(string $path, string $kind, array $only, ?array &$meta = null): ?array
    {
        $src = @imagecreatefromstring((string) file_get_contents($path));
        if (! $src) {
            return null;
        }
        imagepalettetotruecolor($src);
        $w = imagesx($src);
        $h = imagesy($src);
        $files = [];
        if ($kind === 'logo') {
            $side = max($w, $h);   // not square: centred, the rest transparent
            foreach (array_intersect_key(self::FILES['logo'], array_flip($only)) as $file => $size) {
                $img = self::canvas($size, $size);
                $scale = $size / $side;
                imagecopyresampled($img, $src, (int) round(($side - $w) / 2 * $scale), (int) round(($side - $h) / 2 * $scale), 0, 0,
                    (int) round($w * $scale), (int) round($h * $scale), $w, $h);
                $files[$file] = self::webp($img);
            }
            $meta = ['v' => self::version()];
        } else {
            foreach (array_intersect_key(self::FILES['banner'], array_flip($only)) as $file => $width) {
                if ($width === 0) {
                    continue;
                }
                $height = max(1, (int) round($h * $width / $w));
                $img = self::canvas($width, $height);
                imagecopyresampled($img, $src, 0, 0, 0, 0, $width, $height, $w, $h);
                $files[$file] = self::webp($img);
            }
            [$left, $right] = [self::edgeColour($src, 0), self::edgeColour($src, $w - max(1, (int) ($w * .04)))];
            if (in_array('background.webp', $only, true)) {
                $files['background.webp'] = self::webp(self::gradient($left, $right));
            }
            $paper = array_map(fn ($a, $b) => (int) round(($a + $b) / 2), $left, $right);
            $meta = ['v' => self::version(), 'w' => 2000, 'h' => (int) round($h * 2000 / $w), 'paper' => vsprintf('#%02x%02x%02x', $paper)];
        }
        return $files;
    }

    /** Back to the pictures that came with the application (public/images/brand). */
    public static function reset(string $kind): void
    {
        foreach (array_keys(self::FILES[$kind]) as $file) {
            Storage::delete(Branding::STORE.'/'.$file);
        }
        Config::setConfigValueOf(self::SETTING[$kind], '');
        Once::flush();
    }

    private static function version(): string
    {
        return base_convert((string) (int) (microtime(true) * 1000), 10, 36);
    }

    private static function canvas(int $w, int $h): \GdImage
    {
        $img = imagecreatetruecolor($w, $h);
        imagealphablending($img, false);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
        imagesavealpha($img, true);

        return $img;
    }

    private static function webp(\GdImage $img): string
    {
        ob_start();
        imagewebp($img, null, self::QUALITY);

        return (string) ob_get_clean();
    }

    /** The average colour of a strip 4% wide from column $x, see-through parts counted as white (the page's paper). */
    private static function edgeColour(\GdImage $src, int $x0): array
    {
        $w = imagesx($src);
        $h = imagesy($src);
        $strip = max(1, (int) ($w * .04));
        $sum = [0, 0, 0];
        $n = 0;
        $stepX = max(1, intdiv($strip, 12));
        $stepY = max(1, intdiv($h, 40));
        for ($x = $x0; $x < min($w, $x0 + $strip); $x += $stepX) {
            for ($y = 0; $y < $h; $y += $stepY) {
                $c = imagecolorat($src, $x, $y);
                $alpha = (($c >> 24) & 0x7F) / 127;   // 0 opaque … 1 see-through
                foreach ([16, 8, 0] as $i => $shift) {
                    $sum[$i] += (($c >> $shift) & 0xFF) * (1 - $alpha) + 255 * $alpha;
                }
                $n++;
            }
        }

        return array_map(fn ($s) => (int) round($s / max(1, $n)), $sum);
    }

    /** The first page's background: the banner's left edge colour to its right edge colour, as W01's paper */
    private static function gradient(array $left, array $right): \GdImage
    {
        $img = imagecreatetruecolor(1000, 600);
        for ($x = 0; $x < 1000; $x++) {
            $t = $x / 999;
            $c = array_map(fn ($a, $b) => (int) round($a + ($b - $a) * $t), $left, $right);
            imageline($img, $x, 0, $x, 599, imagecolorallocate($img, ...$c));
        }

        return $img;
    }
}

<?php

namespace App\Services\Attachments;

use App\Services\Stamp\Pdf\PdfException;
use App\Services\Stamp\Pdf\PdfName;
use App\Services\Stamp\Pdf\PdfParser;
use App\Services\Stamp\Pdf\PdfReader;
use App\Services\Stamp\Pdf\PdfRef;
use App\Services\Stamp\Pdf\PdfStream;

/**
 * PC01 (owner, 2026-12-07): how much one PDF could shrink if its scanned pictures were stored at a lower resolution
 * and JPEG quality, and whether it may be touched at all. Only reads: nothing is written anywhere.
 *
 * - **Left alone**: a signature or document timestamp (`/ByteRange`, `/Sig`, `/DocTimeStamp`; rewriting the file
 *   breaks them), certification (`/Perms`), encryption, a form with fields, files embedded in the PDF, PDF/A. The
 *   signature check reads the raw bytes, so it works even when the reader below does not understand the file: a
 *   signature's `/Contents` is patched in at a fixed place after hashing, so it is never inside a packed stream.
 * - **Pictures**: every image XObject of every page (and of forms drawn on it, 3 levels down), once each. Its
 *   resolution is measured against the page it is on (an image as large as the page: a scan). Grey and colour
 *   pictures above the target resolution are scaled down; all of them are encoded again as JPEG at the target quality
 *   **for real with GD** (`$try`), and the smaller of old and new counts. Black-and-white pictures (1 bit) are
 *   estimated by area only (above 300 dpi). Kinds GD cannot rebuild (CMYK, JPEG 2000, indexed, 16 bit, other
 *   packings) are counted as unchanged: the estimate is low rather than high.
 * - Pictures not tried (`$try` false, or larger than MAX_PIXELS) get `estimate` null and a `bucket`: the
 *   report projects them from the tried ones of the same kind and resolution.
 */
final class PdfSizeAnalysis
{
    /** reasons a file is left as it is, in the order they are checked */
    public const SKIP_REASONS = ['signed', 'encrypted', 'form', 'embedded', 'pdfa', 'unreadable'];

    /**
     * the largest picture tried for real: a colour A3 page at 600 dpi is 70 megapixels (GD keeps 4 bytes a pixel:
     * about 320 MB; the command raises PHP's memory limit to match). Larger ones are projected.
     */
    public const MAX_PIXELS = 80_000_000;

    /** black-and-white pictures stay at 300 dpi (what Ghostscript's /ebook and /printer keep too) */
    public const BILEVEL_DPI = 300;

    public function __construct(public readonly int $dpi = 200, public readonly int $quality = 80)
    {
    }

    /**
     * `loose`: read by the looser pass (the strict reader refused the file, e.g. a damaged cross-reference table).
     *
     * @return array{skip: ?string, pages: int, imageBytes: int, loose: bool, images: list<array{kind: string, bytes: int, dpi: float, bucket: string, estimate: ?int}>}
     */
    public function analyse(string $pdf, bool $try): array
    {
        $result = ['skip' => null, 'pages' => 0, 'imageBytes' => 0, 'loose' => false, 'images' => []];
        if (self::signed($pdf)) {
            return ['skip' => 'signed'] + $result;
        }
        try {
            $reader = new PdfReader($pdf);
            if ($reader->encrypted()) {
                return ['skip' => 'encrypted'] + $result;
            }
            $root = $reader->resolve($reader->trailer['Root']);
            $root = is_array($root) ? $root : [];
            $form = $reader->resolve($root['AcroForm'] ?? null);
            if (is_array($form) && (array) $reader->resolve($form['Fields'] ?? []) !== []) {
                return ['skip' => 'form'] + $result;
            }
            $names = $reader->resolve($root['Names'] ?? null);
            if (is_array($names) && isset($names['EmbeddedFiles'])) {
                return ['skip' => 'embedded'] + $result;
            }
            if (preg_match('/pdfaid:part/i', $pdf) || self::pdfaMetadata($reader, $root)) {
                return ['skip' => 'pdfa'] + $result;
            }
            $pages = $reader->pages();
            $found = [];   // object number => [stream, page width in, page height in]
            $forms = [];
            foreach ($pages as [, $page, $inherited]) {
                [$w, $h] = self::pageInches($reader, $page['CropBox'] ?? $inherited['CropBox'] ?? $page['MediaBox'] ?? $inherited['MediaBox'] ?? null);
                $resources = $reader->resolve($page['Resources'] ?? $inherited['Resources'] ?? null);
                $this->collect($reader, $resources, $w, $h, $found, $forms, 0);
            }
        } catch (PdfException|\ValueError|\TypeError) {
            $loose = $this->loose($pdf);
            if (is_string($loose)) {
                return ['skip' => $loose] + $result;
            }
            [$pages, $found] = $loose;
            $reader = null;
            $result['loose'] = true;
        }

        $result['pages'] = count($pages);
        try {
            foreach ($found as [$stream, $pw, $ph]) {
                $image = $this->image($reader, $stream, $pw, $ph, $try);
                $result['imageBytes'] += $image['bytes'];
                $result['images'][] = $image;
            }
        } catch (PdfException|\ValueError|\TypeError) {
            // a picture's property that cannot be read (Codex review on #303): the file as a whole is not understood
            return ['skip' => 'unreadable', 'pages' => 0, 'imageBytes' => 0, 'loose' => false, 'images' => []];
        }
        return $result;
    }

    /**
     * the catalog's XMP metadata names PDF/A, also when its stream is packed (Codex review on #303: the raw-byte search
     * cannot see inside it)
     */
    private static function pdfaMetadata(PdfReader $reader, array $root): bool
    {
        $meta = $reader->resolve($root['Metadata'] ?? null);
        if (! $meta instanceof PdfStream || ! isset($meta->dict['Filter'])) {
            return false;   // unpacked metadata is in the raw bytes, already searched
        }
        try {
            return (bool) preg_match('/pdfaid:part/i', $reader->decode($meta));
        } catch (PdfException) {
            return false;
        }
    }

    /**
     * a signature, a document timestamp or certification anywhere in the file (raw bytes). A failure of the pattern
     * engine on a large file (false) counts as signed: a signature must never be missed.
     */
    public static function signed(string $pdf): bool
    {
        return str_contains($pdf, '/ByteRange') || str_contains($pdf, '/DocTimeStamp')
            || preg_match('~/Type\s*/Sig\b|/Perms\s*<<~', $pdf) !== 0;
    }

    /**
     * When the strict reader refuses a file: its objects found in the raw bytes. An image is a stream, and streams are
     * never packed inside object streams, so every picture is found; all of them are measured against the first
     * MediaBox (A4 without one). The checks of analyse() are made on the raw bytes too. A skip reason, or [pages, found].
     *
     * @return string|array{0: list<mixed>, 1: array<int, array{0: PdfStream, 1: float, 2: float}>}
     */
    private function loose(string $pdf): string|array
    {
        if (! str_contains(substr($pdf, 0, 1024), '%PDF-')) {
            return 'unreadable';
        }
        if (preg_match('~/Encrypt\s*(\d+\s+\d+\s+R|<<)~', $pdf)) {
            return 'encrypted';
        }
        if (preg_match('~/Fields\s*\[\s*\d~', $pdf)) {
            return 'form';
        }
        if (str_contains($pdf, '/EmbeddedFiles')) {
            return 'embedded';
        }
        if (preg_match('/pdfaid:part/i', $pdf)) {
            return 'pdfa';
        }
        $pages = preg_match_all('~/Type\s*/Page(?![a-zA-Z])~', $pdf);
        if ($pages < 1) {
            return 'unreadable';
        }
        [$pw, $ph] = [595 / 72, 842 / 72];
        if (preg_match('~/MediaBox\s*\[\s*([-\d.]+)\s+([-\d.]+)\s+([-\d.]+)\s+([-\d.]+)\s*\]~', $pdf, $m)) {
            [$pw, $ph] = [abs((float) $m[3] - (float) $m[1]) / 72, abs((float) $m[4] - (float) $m[2]) / 72];
        }
        $found = [];
        preg_match_all('~(\d+)\s+\d+\s+obj\b~', $pdf, $objects, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
        foreach ($objects as $o) {
            $at = $o[0][1] + strlen($o[0][0]);
            $head = substr($pdf, $at, 4096);
            $end = strpos($head, 'stream');
            if ($end === false || ! preg_match('~/Subtype\s*/Image\b~', substr($head, 0, $end))) {
                continue;
            }
            try {
                $p = new PdfParser($pdf, $at);
                $dict = $p->value();
                $p->skipSpace();
                if (! is_array($dict) || substr($pdf, $p->pos, 6) !== 'stream') {
                    continue;
                }
                $start = $p->pos + 6 + (substr($pdf, $p->pos + 6, 2) === "\r\n" ? 2 : (in_array($pdf[$p->pos + 6] ?? '', ["\r", "\n"], true) ? 1 : 0));
                $length = $dict['Length'] ?? null;
                if (is_int($length) && substr($pdf, $start + $length, 40) !== '' && preg_match('~^\s*endstream~', substr($pdf, $start + $length, 40))) {
                    $data = substr($pdf, $start, $length);
                } else {
                    $stop = strpos($pdf, 'endstream', $start);
                    if ($stop === false) {
                        continue;
                    }
                    $data = rtrim(substr($pdf, $start, $stop - $start), "\r\n");
                }
                $found[(int) $o[1][0]] = [new PdfStream($dict, $data), $pw, $ph];
            } catch (PdfException|\ValueError|\TypeError) {
                continue;
            }
        }
        return [array_fill(0, $pages, null), $found];
    }

    /** the image XObjects of a resource dictionary, and of the forms it draws, up to 3 levels down */
    private function collect(PdfReader $reader, mixed $resources, float $pw, float $ph, array &$found, array &$forms, int $depth): void
    {
        $resources = $reader->resolve($resources);
        if (! is_array($resources) || $depth > 3) {
            return;
        }
        $xobjects = $reader->resolve($resources['XObject'] ?? null);
        if (! is_array($xobjects)) {
            return;
        }
        foreach ($xobjects as $ref) {
            if (! $ref instanceof PdfRef || isset($found[$ref->num]) || isset($forms[$ref->num])) {
                continue;
            }
            $object = $reader->object($ref->num);
            if (! $object instanceof PdfStream) {
                continue;
            }
            $subtype = $object->dict['Subtype'] ?? null;
            if ($subtype instanceof PdfName && $subtype->name === 'Image') {
                $found[$ref->num] = [$object, $pw, $ph];
            } elseif ($subtype instanceof PdfName && $subtype->name === 'Form') {
                $forms[$ref->num] = true;   // a form drawn twice is followed once
                $this->collect($reader, $object->dict['Resources'] ?? null, $pw, $ph, $found, $forms, $depth + 1);
            }
        }
    }

    /** @return array{kind: string, bytes: int, dpi: float, bucket: string, estimate: ?int} */
    private function image(?PdfReader $reader, PdfStream $s, float $pw, float $ph, bool $try): array
    {
        $res = fn (mixed $v) => $reader ? $reader->resolve($v) : $v;
        $d = $s->dict;
        $bytes = strlen($s->data);
        $w = (int) $res($d['Width'] ?? 0);
        $h = (int) $res($d['Height'] ?? 0);
        // the resolution against the page, matching the long side with the long side (a page turned by /Rotate or
        // a landscape scan); the smaller of the two, so a logo is never taken for a high-resolution scan
        $dpi = ($w > 0 && $h > 0 && $pw > 0 && $ph > 0)
            ? min(max($w, $h) / max($pw, $ph), min($w, $h) / min($pw, $ph))
            : 0.0;
        $filters = $res($d['Filter'] ?? []);
        $filters = array_map(fn ($f) => $f instanceof PdfName ? $f->name : '?', $filters instanceof PdfName ? [$filters] : (array) $filters);
        $bpc = (int) $res($d['BitsPerComponent'] ?? 8);
        $mask = ($res($d['ImageMask'] ?? false)) === true;
        $comps = self::components($reader, $d['ColorSpace'] ?? null);

        // a predictor PdfReader::decode() does not undo (TIFF Predictor 2): the unpacked bytes are not the picture, so it
        // is counted as unchanged (Codex review on #303); PNG predictors (10 and above) are undone
        $parms = $res($d['DecodeParms'] ?? null);
        $parms = is_array($parms) && array_is_list($parms) ? $parms : [$parms];
        $predictor = max(array_map(fn ($p) => is_array($p) ? (int) $res($p['Predictor'] ?? 1) : 1, $parms ?: [null]));
        $kind = match (true) {
            $mask || $bpc === 1 => 'bilevel',
            $predictor > 1 && $predictor < 10 && ! in_array('DCTDecode', $filters, true) => 'other',
            $bpc !== 8 || $comps === null || in_array('JPXDecode', $filters, true) => 'other',
            $filters === ['DCTDecode'] && $comps <= 3 => $comps === 1 ? 'grey-jpeg' : 'colour-jpeg',
            $filters !== [] && array_diff($filters, ['FlateDecode']) === [] && $comps <= 3 => $comps === 1 ? 'grey-raw' : 'colour-raw',
            default => 'other',
        };
        $image = ['kind' => $kind, 'bytes' => $bytes, 'dpi' => round($dpi, 1), 'bucket' => $kind . '|' . self::dpiBucket($dpi), 'estimate' => null];

        if ($kind === 'other' || $dpi <= 0) {
            $image['estimate'] = $bytes;   // not touched: counted as it is
        } elseif ($kind === 'bilevel') {
            $image['estimate'] = $dpi > self::BILEVEL_DPI * 1.1 ? (int) ceil($bytes * (self::BILEVEL_DPI / $dpi) ** 2) : $bytes;
        } elseif ($try && $w * $h <= self::MAX_PIXELS && ($reader || str_ends_with($kind, 'jpeg'))) {
            $scale = $dpi > $this->dpi * 1.1 ? $this->dpi / $dpi : 1.0;
            $new = str_ends_with($kind, 'jpeg')
                ? $this->reencode(@imagecreatefromstring($s->data) ?: null, $scale)
                : $this->reencodeRaw($reader, $s, $w, $h, $comps, $scale);
            $image['estimate'] = $new === null ? $bytes : min($bytes, $new);
        }
        return $image;
    }

    /** colour components of a colour space we can rebuild (grey, RGB, CMYK, ICC with /N), else null */
    private static function components(?PdfReader $reader, mixed $cs): ?int
    {
        $res = fn (mixed $v) => $reader ? $reader->resolve($v) : $v;
        $cs = $res($cs);
        if ($cs instanceof PdfName) {
            return match ($cs->name) { 'DeviceGray', 'G', 'CalGray' => 1, 'DeviceRGB', 'RGB', 'CalRGB' => 3, 'DeviceCMYK', 'CMYK' => 4, default => null };
        }
        if (is_array($cs) && ($cs[0] ?? null) instanceof PdfName) {
            if ($cs[0]->name === 'ICCBased') {
                $profile = $res($cs[1] ?? null);
                $n = $profile instanceof PdfStream ? (int) $res($profile->dict['N'] ?? 0) : 0;
                return in_array($n, [1, 3, 4], true) ? $n : null;
            }
            if ($cs[0]->name === 'CalGray') {
                return 1;
            }
            if ($cs[0]->name === 'CalRGB') {
                return 3;
            }
        }
        return null;   // Indexed, Separation, DeviceN, Lab, …
    }

    /** the resolution band a picture is projected by */
    public static function dpiBucket(float $dpi): string
    {
        return match (true) {
            $dpi <= 0 => 'unknown',
            $dpi <= 160 => 'up to 160 dpi',
            $dpi <= 250 => '160–250 dpi',
            $dpi <= 350 => '250–350 dpi',
            $dpi <= 500 => '350–500 dpi',
            default => 'over 500 dpi',
        };
    }

    /** bytes of a picture scaled by $scale and saved as JPEG at the target quality; null when GD cannot read it */
    private function reencode(?\GdImage $img, float $scale): ?int
    {
        if (! $img) {
            return null;
        }
        if ($scale < 1) {
            $scaled = imagescale($img, max(1, (int) round(imagesx($img) * $scale)), max(1, (int) round(imagesy($img) * $scale)), IMG_BILINEAR_FIXED);
            imagedestroy($img);
            if (! $scaled) {
                return null;
            }
            $img = $scaled;
        }
        ob_start();
        $ok = imagejpeg($img, null, $this->quality);
        $out = (string) ob_get_clean();
        imagedestroy($img);
        return $ok ? strlen($out) : null;
    }

    /**
     * an unpacked (Flate) grey or RGB picture handed to GD as a BMP. A BMP wants its rows bottom-up and its pixels as
     * BGR: the whole buffer reversed gives both (Codex review on #303: swapping red and blue does change a JPEG's
     * size), with every row mirrored, which GD's imageflip() then undoes; the picture GD measures is the PDF's own.
     */
    private function reencodeRaw(PdfReader $reader, PdfStream $s, int $w, int $h, int $comps, float $scale): ?int
    {
        try {
            $raw = $reader->decode($s);
        } catch (PdfException) {
            return null;
        }
        $row = $w * $comps;
        if (strlen($raw) < $row * $h) {
            return null;
        }
        $pad = str_repeat("\0", (4 - $row % 4) % 4);
        $rows = str_split(strrev(substr($raw, 0, $row * $h)), $row);
        unset($raw);
        $pixels = implode($pad, $rows) . $pad;   // each row padded to 4 bytes
        unset($rows);
        $palette = $comps === 1 ? implode('', array_map(fn ($i) => str_repeat(chr($i), 3) . "\0", range(0, 255))) : '';
        $offset = 54 + strlen($palette);
        $bmp = 'BM' . pack('VvvV', $offset + strlen($pixels), 0, 0, $offset)
            . pack('VVVvvVVVVVV', 40, $w, $h, 1, $comps * 8, 0, strlen($pixels), 2835, 2835, $comps === 1 ? 256 : 0, 0)
            . $palette . $pixels;
        unset($pixels);
        $img = @imagecreatefromstring($bmp) ?: null;
        unset($bmp);
        if ($img && ! imageflip($img, IMG_FLIP_HORIZONTAL)) {
            return null;
        }
        return $this->reencode($img, $scale);
    }

    /** a page box in inches: [width, height] */
    private static function pageInches(PdfReader $reader, mixed $box): array
    {
        $box = $reader->resolve($box);
        if (! is_array($box) || count($box) < 4) {
            return [595 / 72, 842 / 72];   // A4, the usual page
        }
        $b = array_map(fn ($v) => (float) $reader->resolve($v), array_values($box));
        return [abs($b[2] - $b[0]) / 72, abs($b[3] - $b[1]) / 72];
    }
}

<?php

namespace App\Support;

use Symfony\Component\Mime\MimeTypes;

/**
 * F08: names of stored attachment files.
 *
 * Linux (the Docker production stack, also on Windows via WSL 2) allows 255 *bytes* per file name; a Greek letter takes
 * 2 bytes and an emoji 4. Names used to be cut at 120 *characters*, so a long Greek name plus the "num-date_" prefix
 * did not fit and the file was not written. Stored names are now cut by bytes, on a character boundary, keeping the
 * extension. The name shown in the app (attachments.name) is not shortened beyond the column's size.
 */
final class FileNames
{
    /** Linux limit for one file name (ext4, also Docker volumes on WSL 2). */
    public const MAX_BYTES = 255;

    /** Longest name shown in the app (attachments.name is VARCHAR(255) characters). */
    public const MAX_CHARS = 200;

    /** attachments.savedPath is VARCHAR(255) characters and holds "<folder>/<stored name>". */
    public const MAX_PATH_CHARS = 255;

    /**
     * Z41: the longest new stored path ("arxeio/<folder>/<name>"). Windows refuses a whole path past 260 characters
     * (Explorer, copy, older programs), so a copy must leave room for the folder it goes into: 99 characters, e.g.
     * «D:\protocol-backups\full-2026-12-10_0300\files\» (the export to folders) or a whole storage\app folder.
     */
    public const PORTABLE_PATH_CHARS = 160;

    /** Codex review on #353: the least of a name a shortened stored name keeps, even when its folder leaves no room. */
    public const MIN_BASE_CHARS = 20;

    /** Name shown for an attachment that has no usable name of its own. */
    public const FALLBACK = 'συνημμένο';

    /**
     * The name without characters that are illegal or unsafe in file names (as before: replaced by "-"). A name
     * without any usable character keeps its extension; a missing name becomes "συνημμένο" + the extension of its type.
     *
     * Z35 (P2, P5, penetration test): no \p{C} code point is left: controls (C0 and C1) become "-", and the invisible
     * ones (format characters such as the zero-width space, LRM / RLM, the bidi overrides and isolates, the byte-order
     * mark; private-use and unassigned code points) are dropped. Flysystem refuses a path with any of them, so an
     * e-mail whose attachment had one was not registered and a file picked in Νέο was not stored; a right-to-left
     * override also showed «Report<RLO>cod.pdf» as «Reportfdp.doc».
     *
     * Z41 (owner, 2026-12-10: the same name on any file system and OS, a plain copy keeps it): the name is Unicode NFC (a
     * Mac writes «ί» as ι + a combining accent, NFD: another name than the same one typed on Windows or Linux), and it
     * never ends in a dot or a space (Windows drops them, so «Αίτηση.» was copied as «Αίτηση» or refused).
     */
    public static function clean(?string $name, ?string $mimeType = null): string
    {
        $name = (string) $name;
        if (class_exists(\Normalizer::class)) {
            $name = \Normalizer::normalize($name, \Normalizer::FORM_C) ?: $name;
        }
        $name = preg_replace(
            '~[<>:"/\\\\|?*]|\p{Cc}|[\xA0\xAD]|[#\[\]@!$&\'()+,;=]|[{}^\~`]~u',
            '-',
            $name
        ) ?? '';
        $name = preg_replace('~\p{C}+~u', '', $name) ?? '';
        $name = rtrim(trim($name), ' .');
        $dot = strrpos($name, '.');
        $extension = $dot === false ? '' : trim(substr($name, $dot + 1), ' -');
        $base = $dot === false ? $name : substr($name, 0, $dot);
        $name = ltrim($name, '.-');   // no ".", ".." or hidden files
        if (trim($base, ' .-') === '') {
            if ($extension === '' && $mimeType) {
                $extension = MimeTypes::getDefault()->getExtensions(strtolower($mimeType))[0] ?? '';
            }
            $name = self::FALLBACK.($extension !== '' ? '.'.$extension : '');
        }

        return self::shorten($name, self::MAX_CHARS);   // review finding: keep the extension
    }

    /** $name in at most $chars characters, the extension kept. */
    private static function shorten(string $name, int $chars): string
    {
        if (mb_strlen($name) <= $chars) {
            return $name;
        }
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $extension = ($extension !== '' && mb_strlen($extension) <= 10) ? '.'.$extension : '';
        $base = $extension === '' ? $name : mb_substr($name, 0, -mb_strlen($extension));

        return rtrim(mb_substr($base, 0, max(1, $chars - mb_strlen($extension))), ' .-').$extension;
    }

    /**
     * $prefix + $name, shortened so that it fits in MAX_BYTES bytes and, together with "$dir/", in $maxPath characters
     * (Z41: PORTABLE_PATH_CHARS; before, the MAX_PATH_CHARS-character savedPath column). The extension is kept and a
     * character is never cut in half.
     *
     * Codex review on #353: a shortened name ends in a mark of the whole name («~3fa9c1»), so two names cut alike stay
     * two stored names (the second upload «replaced» the first, R4f) and the same name gives the same stored name. A
     * folder that leaves (almost) no room still keeps MIN_BASE_CHARS of the name, within the column. $mark false: the
     * name as it was stored before Z41 (with $maxPath MAX_PATH_CHARS), to find a file stored then.
     */
    public static function fit(string $prefix, string $name, string $dir = '', int $maxPath = self::PORTABLE_PATH_CHARS, bool $mark = true): string
    {
        $dirChars = $dir === '' ? 0 : mb_strlen(rtrim($dir, '/')) + 1;
        $chars = $maxPath - $dirChars;
        $full = $prefix.$name;
        if (strlen($full) <= self::MAX_BYTES && mb_strlen($full) <= $chars) {
            return $full;
        }
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $extension = ($extension !== '' && strlen($extension) <= 10) ? '.'.$extension : '';
        $base = $extension === '' ? $name : substr($name, 0, -strlen($extension));
        $tag = $mark ? '~'.substr(sha1($name), 0, 6) : '';

        $bytes = self::MAX_BYTES - strlen($prefix) - strlen($extension) - strlen($tag);
        $chars -= mb_strlen($prefix) + mb_strlen($extension) + mb_strlen($tag);
        if ($mark && $chars < self::MIN_BASE_CHARS) {
            // Codex review on #353: a folder that leaves the budget (almost) no room (a long code accepted before Z41):
            // the column is the limit, as before; a name that fits it stays whole
            if (strlen($full) <= self::MAX_BYTES && mb_strlen($full) <= self::MAX_PATH_CHARS - $dirChars) {
                return $full;
            }
            $chars = min(self::MIN_BASE_CHARS, self::MAX_PATH_CHARS - $dirChars - mb_strlen($prefix) - mb_strlen($extension) - mb_strlen($tag));
        }
        $base = mb_strcut($base, 0, max(0, $bytes), 'UTF-8');                 // bytes, whole characters
        $base = rtrim(mb_substr($base, 0, max(0, $chars)), ' .-');

        $fitted = $prefix.($base === '' ? self::FALLBACK : $base).$tag.$extension;
        // never past the column where the rule before Z41 fitted (Codex review on #353): that rule, then
        if ($mark && mb_strlen($fitted) > self::MAX_PATH_CHARS - $dirChars) {
            return self::fit($prefix, $name, $dir, self::MAX_PATH_CHARS, false);
        }

        return $fitted;
    }

    /**
     * Z41: a path as Windows compares it: capitals ignored (its simple upper case of each letter: «ς» and «σ» are «Σ»,
     * «ά» is «Ά»), Unicode NFC.
     */
    public static function windowsKey(string $path): string
    {
        if (class_exists(\Normalizer::class)) {
            $path = \Normalizer::normalize($path, \Normalizer::FORM_C) ?: $path;
        }

        return mb_convert_case($path, MB_CASE_UPPER_SIMPLE, 'UTF-8');
    }

    /**
     * Z41: another path already in use that is $path in other capitals («…_Report.pdf» for «…_report.pdf»), so the two
     * would be one file on a Windows disk: one of $others (this save's), or an attachment's (also in the trash). Null
     * when there is none; $path itself does not count.
     *
     * @param  iterable<string>  $others
     */
    public static function sameOnWindows(string $path, iterable $others = []): ?string
    {
        $key = self::windowsKey($path);
        foreach ($others as $other) {
            if ((string) $other !== $path && self::windowsKey((string) $other) === $key) {
                return (string) $other;
            }
        }
        // the column's collation (utf8mb4_general_ci) already ignores capitals: its matches, compared as Windows does
        foreach (\App\Models\Attachment::withTrashed()->where('savedPath', $path)->pluck('savedPath') as $other) {
            if ((string) $other !== $path && self::windowsKey((string) $other) === $key) {
                return (string) $other;
            }
        }

        return null;
    }

    /**
     * $path in the storage disk, or "name (2).ext", "name (3).ext" … when a file is already there: nothing is
     * overwritten (R4b's trash; D07's folder merge). The suffix fits too: MAX_BYTES per name, MAX_PATH_CHARS per path,
     * and Z41's PORTABLE_PATH_CHARS. Z41: a path in other capitals counts as taken (one name on Windows).
     *
     * @param  iterable<string>  $others  paths taken but maybe not stored yet (this save's)
     */
    public static function available(string $path, iterable $others = []): string
    {
        $others = is_array($others) ? $others : iterator_to_array($others, false);
        $taken = fn (string $p): bool => \Illuminate\Support\Facades\Storage::exists($p) || in_array($p, $others, true)
            || self::sameOnWindows($p, $others) !== null;
        if (! $taken($path)) {
            return $path;
        }
        $info = pathinfo($path);
        $ext = isset($info['extension']) ? '.'.$info['extension'] : '';
        for ($i = 2; ; $i++) {
            $suffix = " ($i)".$ext;
            $base = $info['filename'];
            $max = min(self::MAX_PATH_CHARS, max(self::PORTABLE_PATH_CHARS, mb_strlen($path)));   // never longer than it was
            while ($base !== '' && (strlen($base.$suffix) > self::MAX_BYTES
                || mb_strlen($info['dirname'].'/'.$base.$suffix) > $max)) {
                $base = mb_substr($base, 0, -1);
            }
            $candidate = $info['dirname'].'/'.rtrim($base, ' .').$suffix;
            if (! $taken($candidate)) {
                return $candidate;
            }
        }
    }
}

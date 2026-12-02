<?php

namespace App\Support;

/**
 * Z17b (second security review): Word, Excel and OpenDocument files are zip archives. PhpWord and PhpSpreadsheet read
 * each part whole into memory, so a small file that unpacks to gigabytes (an «archive bomb»: a few KB of zeros
 * compressed) ran the server out of memory, a fatal error no try/catch sees, every time the file was previewed or
 * stamped. The sizes the archive declares are checked first; a file over the limits is not opened (the preview says
 * so, the stamp leaves the file as it is). Not a zip (an old .xls): nothing to check here.
 */
final class PackedFile
{
    /** Most bytes all the parts may unpack to (config attachments.unpacked_max_mb) */
    public static function maxBytes(): int
    {
        return max(1, (int) config('attachments.unpacked_max_mb', 150)) * 1024 * 1024;
    }

    /** More parts than any real document has */
    public const MAX_ENTRIES = 10000;

    public static function tooLarge(string $path): bool
    {
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            return false;
        }
        try {
            if ($zip->numFiles > self::MAX_ENTRIES) {
                return true;
            }
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $total += (int) ($zip->statIndex($i)['size'] ?? 0);
                if ($total > self::maxBytes()) {
                    return true;
                }
            }

            return false;
        } finally {
            $zip->close();
        }
    }
}

<?php

namespace App\Support;

/**
 * Z03 (security review): a Word file (docx) may link a picture «External»ly: PhpWord then reads that address as the
 * document gives it, a file of the server (another protocol's scan) or a web address the server would request, and
 * puts the picture into the preview or the stamped copy. The previews and the stamp ask here first; such a document
 * is previewed without pictures and not stamped. Pictures inside the file (the usual case) are not affected; OpenDocument
 * (odt) pictures are never loaded from outside the file by PhpWord.
 */
final class OfficeImages
{
    public static function hasExternal(string $path): bool
    {
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            return false;   // not a docx: PhpWord refuses it anyway
        }
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (! str_ends_with(strtolower($name), '.rels')) {
                    continue;
                }
                foreach (self::relationships((string) $zip->getFromIndex($i)) as $rel) {
                    if (stripos($rel, 'TargetMode="External"') !== false && preg_match('~Type="[^"]*/image"~i', $rel)) {
                        return true;
                    }
                }
            }
        } finally {
            $zip->close();
        }

        return false;
    }

    /** @return list<string> each <Relationship …> element as text (attributes in any order, ' or ") */
    private static function relationships(string $xml): array
    {
        preg_match_all('~<(?:\w+:)?Relationship\b[^>]*>~i', str_replace("'", '"', $xml), $m);

        return $m[0];
    }
}

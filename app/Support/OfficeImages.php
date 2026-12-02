<?php

namespace App\Support;

/**
 * Z03 (security review): a Word file (docx) may point a picture at an «External» relationship: PhpWord then reads that
 * target as the document gives it, a file of the server (another protocol's scan) or a web address the server would
 * request, and puts the picture into the preview or the stamped copy. The previews and the stamp ask here first; such
 * a document is previewed without pictures and not stamped. Pictures inside the file (the usual case) and ordinary
 * hyperlinks are not affected; OpenDocument (odt) pictures are never loaded from outside the file by PhpWord.
 *
 * How PhpWord does it (Reader\Word2007\AbstractPart, w:pict → v:imagedata r:id): it takes the relationship of that id
 * in the part's .rels, whatever its declared Type, and uses its Target as it is when TargetMode is "External". So this
 * reads the XML as XML (review of Z03: matching the text missed `TargetMode = "External"` and `Extern&#97;l`): the
 * relationships whose decoded TargetMode is External, and whether any picture element of the same part refers to one.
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
            // Z17b (second security review): pairing each «X/_rels/Y.rels» with the part «X/Y» missed what PhpWord
            // does: it reads the main part named in _rels/.rels (any name) with the relationships of
            // word/_rels/document.xml.rels, and a header in a sub-folder with word/_rels/sub/h.xml.rels (which the
            // old pattern never matched). So: the External ids of every .rels file at any depth, the picture
            // references of every other part; any id in both and the document is treated as unsafe. (An id of an
            // ordinary external hyperlink that happens to equal a picture's id in another part also counts: such a
            // document is only previewed without pictures and not stamped.)
            // Review of Z17b: every part is a candidate whatever its name (PhpWord reads a part by its relationship's
            // target, so a header may be named «header1.png»); a part is read only when it starts like XML («<»),
            // and nothing over PART_MAX is read at all (relationships included): such a document counts as unsafe.
            $external = [];
            $parts = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                $rels = (bool) preg_match('~(^|/)_rels/.+\.rels$~i', $name);
                if (! self::startsLikeXml($zip, $i)) {
                    continue;   // a picture, a font, binary data: no relationship, no picture element inside
                }
                if ((int) ($zip->statIndex($i)['size'] ?? 0) > self::PART_MAX) {
                    return true;   // too large to read here: PhpWord might still read it
                }
                if ($rels) {
                    $external = array_merge($external, self::externalIds((string) $zip->getFromIndex($i)));
                } else {
                    $parts[] = $i;
                }
            }
            if ($external === []) {
                return false;
            }
            foreach ($parts as $i) {
                if (array_intersect(self::pictureReferences((string) $zip->getFromIndex($i)), $external) !== []) {
                    return true;
                }
            }
        } finally {
            $zip->close();
        }

        return false;
    }

    /** The part's first bytes, past a byte-order mark and white space, are «<» (read from a stream: nothing is unpacked whole) */
    private static function startsLikeXml(\ZipArchive $zip, int $i): bool
    {
        $stream = $zip->getStreamIndex($i);
        if ($stream === false) {
            return true;   // cannot tell: read it (and its size is checked)
        }
        $head = (string) fread($stream, 512);
        fclose($stream);

        return str_starts_with(ltrim(preg_replace('/^\xEF\xBB\xBF/', '', $head) ?? $head), '<');
    }

    /** Parts larger than this are not read to look for pictures (the document is then treated as unsafe) */
    private const PART_MAX = 32 * 1024 * 1024;

    /** @return list<string> the Ids of the relationships whose (decoded) TargetMode is External */
    private static function externalIds(string $xml): array
    {
        $ids = [];
        foreach (self::elements($xml, 'Relationship') as $rel) {
            if (strcasecmp(trim($rel->getAttribute('TargetMode')), 'External') === 0) {
                $ids[] = $rel->getAttribute('Id');
            }
        }

        return $ids;
    }

    /** @return list<string> every attribute value of every picture element (v:imagedata; whatever the prefix) */
    private static function pictureReferences(string $xml): array
    {
        $values = [];
        foreach (self::elements($xml, 'imagedata') as $element) {
            foreach ($element->attributes ?? [] as $attribute) {
                $values[] = $attribute->value;
            }
        }

        return $values;
    }

    /** @return list<\DOMElement> elements of this local name, any namespace; no network, no entity loading */
    private static function elements(string $xml, string $localName): array
    {
        $dom = new \DOMDocument();
        if ($xml === '' || ! @$dom->loadXML($xml, LIBXML_NONET)) {
            return [];
        }
        $found = [];
        foreach ($dom->getElementsByTagNameNS('*', $localName) as $element) {
            $found[] = $element;
        }
        foreach ($dom->getElementsByTagName($localName) as $element) {   // no namespace
            if (! in_array($element, $found, true)) {
                $found[] = $element;
            }
        }

        return $found;
    }
}

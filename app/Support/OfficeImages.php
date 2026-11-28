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
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $rels = (string) $zip->getNameIndex($i);
                // word/_rels/document.xml.rels belongs to word/document.xml (any part, any letter case)
                if (! preg_match('~^(.*?)_rels/([^/]+)\.rels$~i', $rels, $m)) {
                    continue;
                }
                $external = self::externalIds((string) $zip->getFromIndex($i));
                if ($external === []) {
                    continue;
                }
                $part = $zip->getFromName($m[1].$m[2]);
                if ($part === false || array_intersect(self::pictureReferences($part), $external) !== []) {
                    return true;   // a part we cannot read is treated as unsafe: PhpWord might still read it
                }
            }
        } finally {
            $zip->close();
        }

        return false;
    }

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

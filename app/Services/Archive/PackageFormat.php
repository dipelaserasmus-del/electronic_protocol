<?php

namespace App\Services\Archive;

use App\Support\FileNames;
use App\Support\TagList;

/**
 * AR00 (owner, 2026-12-07): the year package, format 1 — the contract between ΘΗΣΕΑΣ, which writes a package for each
 * protocol year it detaches, and ΑΡΙΑΔΝΗ, the read-only archive that reads them. The spec is docs/ARCHIVE-PACKAGE.md;
 * the tables of year.sqlite and the manifest's JSON schema are in resources/archive-format/1/ (copied as they are into
 * the ariadne repository). A package is a plain folder that also opens with no application at all.
 */
final class PackageFormat
{
    public const FORMAT = 1;

    public const KIND = 'year-package';

    /** Every package has these, at its top. */
    public const REQUIRED = ['index.html', 'README.txt', 'manifest.json', 'SHA256SUMS', 'year.sqlite', 'register.csv'];

    /** A stored file's name (after the "<seq>-" prefix) is at most this many characters: Windows' 260-character paths. */
    public const NAME_CHARS = 80;

    /** Names Windows refuses for a file, whatever the extension. */
    private const WINDOWS_RESERVED = '/^(con|prn|aux|nul|com[1-9]|lpt[1-9])(\..*)?$/i';

    public static function directory(): string
    {
        return resource_path('archive-format/'.self::FORMAT);
    }

    /** The tables of year.sqlite (SQL for SQLite). */
    public static function schemaSql(): string
    {
        return (string) file_get_contents(self::directory().'/year.sql');
    }

    /** @return array<string, mixed> the JSON schema of manifest.json */
    public static function manifestSchema(): array
    {
        return json_decode((string) file_get_contents(self::directory().'/manifest.schema.json'), true, 64, JSON_THROW_ON_ERROR);
    }

    /**
     * How text is compared and searched, the same in every reader (PHP here and in ΑΡΙΑΔΝΗ, JavaScript in the
     * package's index.html): Unicode NFD, the combining marks removed, lower case, final ς as σ — as ΘΗΣΕΑΣ's own
     * search (TagList::fold). "ΑΊΤΗΣΗ" and "αιτηση" are the same word.
     */
    public static function fold(string $text): string
    {
        return TagList::fold($text);
    }

    /** A protocol's page in the package. */
    public static function protocolPage(int $number): string
    {
        return sprintf('protocols/%05d.html', $number);
    }

    /**
     * Where an attachment's file goes: files/<YYYY-MM of the protocol's date>/<number>/<seq>-<name>; a deleted
     * protocol's files under files/deleted/<its id>/. Month folders: 60,000 files in one folder are slow in Explorer.
     */
    public static function filePath(?string $date, ?int $number, int $seq, string $name, ?int $deletedProtocol = null): string
    {
        $folder = $number === null
            ? 'deleted/'.(int) $deletedProtocol
            : (preg_match('/^\d{4}-\d{2}/', (string) $date) ? substr((string) $date, 0, 7) : 'undated').sprintf('/%05d', $number);

        return 'files/'.$folder.'/'.$seq.'-'.self::fileName($name);
    }

    /** A name safe on Windows, macOS and Linux, at most NAME_CHARS characters, the extension kept. */
    public static function fileName(string $name): string
    {
        $name = FileNames::clean($name);
        if (mb_strlen($name) > self::NAME_CHARS) {
            $extension = pathinfo($name, PATHINFO_EXTENSION);
            $extension = ($extension !== '' && mb_strlen($extension) <= 10) ? '.'.$extension : '';
            $base = $extension === '' ? $name : mb_substr($name, 0, -mb_strlen($extension));
            $name = rtrim(mb_substr($base, 0, self::NAME_CHARS - mb_strlen($extension)), ' .-').$extension;
        }
        $name = rtrim($name, ' .');   // Windows drops trailing dots and spaces

        return preg_match(self::WINDOWS_RESERVED, $name) ? '_'.$name : $name;
    }
}

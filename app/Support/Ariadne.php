<?php

namespace App\Support;

use App\Models\Config;

/**
 * AR01c: links to ΑΡΙΑΔΝΗ, the read-only archive of old years (its own application; Ρυθμίσεις → «Αρχείο παλαιών ετών»,
 * setting ariadneUrl). Its addresses: <base>, <base>/<year>, <base>/<year>/protocol/<number>. Null when not set.
 */
final class Ariadne
{
    public static function url(?int $year = null, ?int $number = null): ?string
    {
        $base = rtrim(trim((string) Config::getConfigValueOf('ariadneUrl')), '/');
        if ($base === '' || ! preg_match('~^https?://~i', $base)) {
            return null;
        }
        if ($year === null) {
            return $base;
        }

        return $base.'/'.$year.($number !== null ? '/protocol/'.$number : '');
    }
}

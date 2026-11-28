<?php

namespace App\Casts;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Z01d: a DATE column as a date (D04 made the columns DATE; LegacyYmdDate showed them to the old code as 20260105
 * until the screens were rebuilt). Reading gives a CarbonImmutable at the start of the day, or null. Writing takes a
 * date or a "Y-m-d" string and stores "Y-m-d" (no time: the audit log shows the date as it is in the column).
 *
 * The old form 20260105 (an integer or 8 digits, as fixtures and old data write it) is still taken as that day:
 * Laravel's own 'date' cast would read it as a Unix time, a day of 1970, without an error. Anything else (a typed
 * "05/01/2026") is refused with an exception, never stored as a wrong date; typed dates are turned into dates first
 * (App\Support\DateInput, ProtocolWriter).
 */
final class DateOnly implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?CarbonImmutable
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) ? CarbonImmutable::parse(substr($value, 0, 10))->startOfDay() : null;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return self::column($value, $key);
    }

    /** The column's value for a date, a "Y-m-d" string (a DATETIME's time is dropped), Ymd (20260105) or nothing */
    public static function column(mixed $value, string $key = 'date'): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        if (is_string($value) && preg_match('/^(\d{4}-\d{2}-\d{2})(?:[ T]00:00(?::00)?)?$/', $value, $m)) {
            return $m[1];
        }
        if ((is_int($value) || is_string($value)) && preg_match('/^(\d{4})(\d{2})(\d{2})$/', (string) $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return "$m[1]-$m[2]-$m[3]";
        }
        throw new \InvalidArgumentException("$key: a date or Y-m-d is expected, not ".var_export($value, true));
    }
}

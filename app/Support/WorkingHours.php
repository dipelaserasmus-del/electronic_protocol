<?php

namespace App\Support;

use App\Models\Config;
use Carbon\CarbonImmutable;

/**
 * Z26 (owner, 2026-12-09): the office's working hours. The scheduler's own jobs (the daily and the scheduled full backup,
 * the monthly test restore, the clean-ups of the trash, the audit log and the log files) never start during them, nor in
 * the LEAD_MINUTES before they begin, so the server and the application stay quick for the users: a job due then, or
 * missed while the server was off, waits until they end. What an administrator asks for on a page («… τώρα») runs at once.
 *
 * Ρυθμίσεις → Αντίγραφα ασφαλείας → Ωράριο λειτουργίας: the days (default Monday to Friday) and the hours (default
 * 07:00–17:00). No day chosen: no working hours, every job at its own time.
 */
final class WorkingHours
{
    public const DEFAULT_DAYS = '1,2,3,4,5';

    public const DEFAULT_START = '07:00';

    public const DEFAULT_END = '17:00';

    /** A job does not start this close to the start of the working hours either (a long one would run into them) */
    public const LEAD_MINUTES = 60;

    public const DAY_NAMES = [1 => 'Δευτέρα', 2 => 'Τρίτη', 3 => 'Τετάρτη', 4 => 'Πέμπτη', 5 => 'Παρασκευή', 6 => 'Σάββατο', 7 => 'Κυριακή'];

    public const DAY_SHORT = [1 => 'Δε', 2 => 'Τρ', 3 => 'Τε', 4 => 'Πε', 5 => 'Πα', 6 => 'Σα', 7 => 'Κυ'];

    /** @return array<string, string> the times offered: every half hour of the day */
    public static function times(): array
    {
        $times = [];
        for ($m = 0; $m < 24 * 60; $m += 30) {
            $t = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
            $times[$t] = $t;
        }

        return $times;
    }

    /** @return list<int> the working days, ISO numbers (1 Monday … 7 Sunday); empty: no working hours */
    public static function days(): array
    {
        try {
            $v = Config::getConfigValueOf('workDays');
        } catch (\Throwable) {
            $v = null;   // no database (docs, a migration still to run): the defaults
        }

        return self::parseDays($v === null ? self::DEFAULT_DAYS : (string) $v);
    }

    /** @return list<int> */
    public static function parseDays(string $value): array
    {
        $days = array_values(array_unique(array_map('intval', array_filter(explode(',', $value), fn ($d) => preg_match('/^[1-7]$/', trim($d)) === 1))));
        sort($days);

        return $days;
    }

    public static function start(): string
    {
        return self::time('workStart', self::DEFAULT_START);
    }

    public static function end(): string
    {
        return self::time('workEnd', self::DEFAULT_END);
    }

    private static function time(string $key, string $default): string
    {
        try {
            $t = (string) Config::getConfigValueOf($key);
        } catch (\Throwable) {
            $t = '';
        }

        return isset(self::times()[$t]) ? $t : $default;
    }

    /** The working hours, for the pages: «Δευτέρα–Παρασκευή 07:00–17:00», or null when there are none */
    public static function label(): ?string
    {
        $days = self::days();
        if ($days === []) {
            return null;
        }
        $consecutive = $days === range($days[0], end($days));
        $names = $consecutive && count($days) > 2
            ? self::DAY_NAMES[$days[0]].'–'.self::DAY_NAMES[end($days)]
            : implode(', ', array_map(fn ($d) => self::DAY_NAMES[$d], $days));

        return $names.' '.self::start().'–'.self::end();
    }

    /**
     * The scheduler's jobs wait now: a working day, from LEAD_MINUTES before the start to the end of the hours.
     * Hours that end before they start (e.g. 22:00–06:00) run past midnight.
     */
    public static function holds(?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();
        $days = self::days();
        if ($days === []) {
            return false;
        }
        [$from, $to] = [self::minutes(self::start()) - self::LEAD_MINUTES, self::minutes(self::end())];
        // today's working period, and yesterday's when it runs past midnight; a lead before 00:00 is yesterday's evening
        foreach ([0, 1, -1] as $offset) {
            $day = $now->startOfDay()->addDays($offset);
            if (! in_array($day->dayOfWeekIso, $days, true)) {
                continue;
            }
            $begin = $day->addMinutes($from);
            $finish = $day->addMinutes($to <= self::minutes(self::start()) ? $to + 24 * 60 : $to);
            if ($now->greaterThanOrEqualTo($begin) && $now->lessThan($finish)) {
                return true;
            }
        }

        return false;
    }

    /** The first moment at or after $t when the jobs may run (the end of the working hours it falls in) */
    public static function nextFree(CarbonImmutable $t): CarbonImmutable
    {
        // at most a week of working days in a row, checked every quarter of an hour; hours are on the half hour
        for ($i = 0; $i < 7 * 24 * 4 && self::holds($t); $i++) {
            $t = $t->addMinutes(15)->setSecond(0);
            $t = $t->setTime($t->hour, intdiv($t->minute, 15) * 15);
        }

        return $t;
    }

    private static function minutes(string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm));

        return $h * 60 + $m;
    }
}

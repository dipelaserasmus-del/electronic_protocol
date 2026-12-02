<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * HD01 (owner, 2026-12-02): the holiday periods that give the inbox's envelopes a small seasonal touch, counted in Greek
 * time, first and last day included:
 * - christmas: 1 December – 15 January (named after the year it starts: 10 January 2027 is «christmas-2026»);
 * - easter: Orthodox Easter Sunday −15 days to +1 day (Easter Monday);
 * - summer: 1 June – 30 August.
 * They never overlap (Orthodox Easter is 4 April – 8 May in 1900–2099). Outside them: no period (null).
 */
final class Season
{
    public const TIMEZONE = 'Europe/Athens';

    /** name => the switch's label in the inbox's ⚙ */
    public const LABELS = [
        'christmas' => 'Χριστουγεννιάτικος στολισμός',
        'easter' => 'Πασχαλινός στολισμός',
        'summer' => 'Καλοκαιρινός στολισμός',
    ];

    /**
     * The period of the given moment (now if none): its name and an id that tells one year's period from the next
     * (e.g. «easter-2027»), or null outside the periods.
     *
     * @return array{name: string, id: string}|null
     */
    public static function at(?CarbonInterface $moment = null): ?array
    {
        $day = CarbonImmutable::instance($moment ?? CarbonImmutable::now())->setTimezone(self::TIMEZONE)->startOfDay();
        $year = $day->year;
        $md = $day->format('m-d');

        if ($md >= '12-01') {
            return self::period('christmas', $year);
        }
        if ($md <= '01-15') {
            return self::period('christmas', $year - 1);
        }
        if ($md >= '06-01' && $md <= '08-30') {
            return self::period('summer', $year);
        }
        $easter = self::orthodoxEaster($year);
        if ($day->betweenIncluded($easter->subDays(15), $easter->addDay())) {
            return self::period('easter', $year);
        }
        return null;
    }

    /**
     * Orthodox Easter Sunday of a year, as a Gregorian date: Meeus' Julian algorithm, then + 13 days (the difference
     * between the two calendars from 1900 to 2099). No PHP extension needed.
     */
    public static function orthodoxEaster(int $year): CarbonImmutable
    {
        $a = $year % 4;
        $b = $year % 7;
        $c = $year % 19;
        $d = (19 * $c + 15) % 30;
        $e = (2 * $a + 4 * $b - $d + 34) % 7;
        $month = intdiv($d + $e + 114, 31);
        $day = (($d + $e + 114) % 31) + 1;

        return CarbonImmutable::create($year, $month, $day, 0, 0, 0, self::TIMEZONE)->addDays(13);
    }

    /** @return array{name: string, id: string} */
    private static function period(string $name, int $year): array
    {
        return ['name' => $name, 'id' => $name.'-'.$year];
    }
}

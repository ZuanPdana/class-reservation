<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Converts between UTC storage and the Asia/Jakarta calendar shown to users.
 */
class LocalTime
{
    public const TIMEZONE = 'Asia/Jakarta';

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TIMEZONE);
    }

    public static function toLocal(CarbonInterface $moment): CarbonImmutable
    {
        return CarbonImmutable::instance($moment)->setTimezone(self::TIMEZONE);
    }

    /**
     * Parses a local Y-m-d date, falling back to today for empty or invalid input.
     */
    public static function parseDate(?string $date): CarbonImmutable
    {
        if ($date !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
            [$year, $month, $day] = array_map('intval', explode('-', $date));

            if (checkdate($month, $day, $year)) {
                return CarbonImmutable::create($year, $month, $day, 0, 0, 0, self::TIMEZONE);
            }
        }

        return self::now()->startOfDay();
    }

    public static function fromInput(string $date, string $time): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d H:i', $date.' '.$time, self::TIMEZONE)->utc();
    }

    /**
     * Half-open [start, end) UTC bounds of a local calendar day.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function dayBounds(CarbonInterface $localDate): array
    {
        $start = self::toLocal($localDate)->startOfDay();

        return [$start->utc(), $start->addDay()->utc()];
    }

    public static function date(CarbonInterface $moment): string
    {
        return self::toLocal($moment)->isoFormat('dddd, D MMMM YYYY');
    }

    public static function shortDate(CarbonInterface $moment): string
    {
        return self::toLocal($moment)->isoFormat('ddd, D MMM YYYY');
    }

    public static function time(CarbonInterface $moment): string
    {
        return self::toLocal($moment)->format('H.i');
    }

    public static function dateTime(CarbonInterface $moment): string
    {
        return self::toLocal($moment)->isoFormat('D MMM YYYY, HH.mm').' WIB';
    }

    /**
     * Formats an interval such as "09.00–10.00 WIB", showing both dates when it spans days.
     */
    public static function range(CarbonInterface $start, CarbonInterface $end): string
    {
        $localStart = self::toLocal($start);
        $localEnd = self::toLocal($end);
        $endsAtMidnight = $localEnd->format('H:i') === '00:00' && $localEnd->subDay()->isSameDay($localStart);

        if ($localStart->isSameDay($localEnd)) {
            return $localStart->format('H.i').'–'.$localEnd->format('H.i').' WIB';
        }

        if ($endsAtMidnight) {
            return $localStart->format('H.i').'–24.00 WIB';
        }

        return $localStart->isoFormat('D MMM HH.mm').'–'.$localEnd->isoFormat('D MMM HH.mm').' WIB';
    }

    public static function age(CarbonInterface $moment): string
    {
        return $moment->diffForHumans();
    }
}

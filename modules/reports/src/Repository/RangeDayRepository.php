<?php

declare(strict_types=1);

namespace App\Reports\Repository;

use App\Reports\Entity\RangePreset;
use App\Reports\Entity\ReportRange;
use DateTimeImmutable;
use DateTimeZone;

use function checkdate;
use function date_create_immutable;
use function date_default_timezone_get;
use function intdiv;
use function preg_match;
use function sprintf;
use function substr;
use function timezone_open;

/**
 * The days a report's range is made of (#21), worked out from today in PHP (#50), as the `report_calendar` and
 * `report_ranges` views worked them out from the database's `current_date`: the four presets, whether a text is a day
 * a range may name (2000-01-01 to the end of next year), a day's number and the day after, and the instant a day starts
 * in the clock's zone, which a timestamp is held to a day by. The arithmetic is in integers, as AIC's `ReportBuckets`
 * does it, so no relative date string and no time zone's daylight saving enters a count of days.
 */
final readonly class RangeDayRepository
{
    /**
     * The first day a range may name.
     */
    private const string FIRST = '2000-01-01';

    /**
     * @param string $today The clock's today, `YYYY-MM-DD`.
     *
     * @return list<RangePreset> This month, last month, this quarter and this year, in that order.
     */
    public function presets(string $today): array
    {
        $year = (int) substr($today, 0, 4);
        $month = (int) substr($today, 5, 2);
        $quarter = intdiv($month - 1, 3) * 3 + 1;

        return [
            new RangePreset('This month', $this->thisMonth($today)),
            new RangePreset('Last month', $this->months($year, $month - 1, 1)),
            new RangePreset('This quarter', $this->months($year, $quarter, 3)),
            new RangePreset('This year', $this->months($year, 1, 12)),
        ];
    }

    /**
     * @param string $today The clock's today, `YYYY-MM-DD`.
     *
     * @return ReportRange Its month, from the first day to the last: the range a report shows when none is asked for.
     */
    public function thisMonth(string $today): ReportRange
    {
        return $this->months((int) substr($today, 0, 4), (int) substr($today, 5, 2), 1);
    }

    /**
     * @param string $text  Text a request gave as a day.
     * @param string $today The clock's today, `YYYY-MM-DD`.
     *
     * @return bool Whether it is a real day, `YYYY-MM-DD`, from 2000-01-01 to the last day of next year.
     */
    public function isDay(string $text, string $today): bool
    {
        if (preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $text) !== 1) {
            return false;
        }

        $last = ((int) substr($today, 0, 4) + 1) . '-12-31';

        return checkdate((int) substr($text, 5, 2), (int) substr($text, 8, 2), (int) substr($text, 0, 4))
            && $text >= self::FIRST
            && $text <= $last;
    }

    /**
     * @param string $day A real day, `YYYY-MM-DD`.
     *
     * @return int Its number: the days from 1970-01-01 to it, counted in the civil calendar, so two days' numbers differ
     *             by the whole days between them whatever the time zone.
     */
    public function number(string $day): int
    {
        $year = (int) substr($day, 0, 4);
        $month = (int) substr($day, 5, 2);
        $date = (int) substr($day, 8, 2);
        $shifted = $month <= 2
            ? $year - 1
            : $year;
        $era = intdiv($shifted >= 0 ? $shifted : $shifted - 399, 400);
        $yearOfEra = $shifted - $era * 400;
        $dayOfYear = intdiv(153 * ($month > 2 ? $month - 3 : $month + 9) + 2, 5) + $date - 1;
        $dayOfEra = $yearOfEra * 365 + intdiv($yearOfEra, 4) - intdiv($yearOfEra, 100) + $dayOfYear;

        return $era * 146_097 + $dayOfEra - 719_468;
    }

    /**
     * @param string $day A real day, `YYYY-MM-DD`.
     *
     * @return string The day after it, `YYYY-MM-DD`.
     */
    public function next(string $day): string
    {
        $year = (int) substr($day, 0, 4);
        $month = (int) substr($day, 5, 2);
        $date = (int) substr($day, 8, 2) + 1;

        if (!checkdate($month, $date, $year)) {
            $date = 1;
            $month += 1;
        }

        if ($month > 12) {
            $month = 1;
            $year += 1;
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $date);
    }

    /**
     * @param string $day A real day, `YYYY-MM-DD`.
     *
     * @return string Its first instant in PHP's default time zone, the clock's, `YYYY-MM-DD HH:MM:SS+HH:MM`, as a
     *                Timestamp or CreatedAt condition takes it; the day itself when it does not parse, which a real
     *                day always does.
     */
    public function start(string $day): string
    {
        $midnight = date_create_immutable($day . ' 00:00:00');

        return $midnight instanceof DateTimeImmutable
            ? $midnight->format('Y-m-d H:i:sP')
            : $day;
    }

    /**
     * @param DateTimeImmutable $instant An instant, in whatever zone the database gave it.
     *
     * @return string Its day in PHP's default time zone, the clock's, `YYYY-MM-DD`.
     */
    public function dayOf(DateTimeImmutable $instant): string
    {
        $zone = timezone_open(date_default_timezone_get());

        return $zone instanceof DateTimeZone
            ? $instant->setTimezone($zone)->format('Y-m-d')
            : $instant->format('Y-m-d');
    }

    /**
     * @param int $year  A year.
     * @param int $month Its first month, 1 to 12, or 0 for December of the year before.
     * @param int $span  How many months, 1 or more.
     *
     * @return ReportRange From the first day of that month to the last day of the last month of the span.
     */
    private function months(int $year, int $month, int $span): ReportRange
    {
        $first = $year * 12 + $month - 1;
        $last = $first + $span - 1;
        $lastYear = intdiv($last, 12);
        $lastMonth = $last % 12 + 1;
        $lastDay = 31;

        while (!checkdate($lastMonth, $lastDay, $lastYear)) {
            $lastDay -= 1;
        }

        return new ReportRange(
            sprintf('%04d-%02d-01', intdiv($first, 12), $first % 12 + 1),
            sprintf('%04d-%02d-%02d', $lastYear, $lastMonth, $lastDay),
        );
    }
}

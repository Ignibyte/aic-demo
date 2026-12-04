<?php

declare(strict_types=1);

namespace App\Reports\Repository;

use AIC\Clock\Application\ClockDates;
use App\Reports\Entity\RangePreset;
use App\Reports\Entity\ReportRange;

/**
 * The days a report's range is made of (#21), from the clock's today (#50): the presets, whether a day is one a range
 * may name, and today itself, which a vehicle still on the lot is counted to. `RangeDayRepository`
 * works each out in PHP, as the `report_ranges` and `report_calendar` views once did in SQL from the database's
 * `current_date`.
 */
final readonly class RangeRepository
{
    /**
     * @param ClockDates         $clockDates         The clock's today.
     * @param RangeDayRepository $rangeDayRepository The days, from today.
     */
    public function __construct(
        private ClockDates $clockDates,
        private RangeDayRepository $rangeDayRepository,
    ) {
    }

    /**
     * @return list<RangePreset> This month, last month, this quarter and this year, in that order.
     */
    public function presets(): array
    {
        return $this->rangeDayRepository->presets($this->today());
    }

    /**
     * @return ReportRange This month, the range a report shows when none is asked for.
     */
    public function standard(): ReportRange
    {
        return $this->rangeDayRepository->thisMonth($this->today());
    }

    /**
     * @param string $day Text a request gave as a day.
     *
     * @return bool Whether it is a real day, `YYYY-MM-DD`, from 2000-01-01 to the end of next year.
     */
    public function isDay(string $day): bool
    {
        return $this->rangeDayRepository->isDay($day, $this->today());
    }

    /**
     * @return string The clock's today, `YYYY-MM-DD`.
     */
    public function today(): string
    {
        return $this->clockDates->today();
    }
}

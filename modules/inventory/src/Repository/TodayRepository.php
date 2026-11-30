<?php

declare(strict_types=1);

namespace App\Inventory\Repository;

use AIC\Clock\Application\ClockDates;

/**
 * Today (#14, #50): the vehicle form's first date and its last model year, the sale form's day and the dashboard's
 * version count from it. It is the clock's today, `ClockDates::today()`, so no view and no SQL is needed; exported, as
 * sales, leads, panels and the dashboard read it.
 */
final readonly class TodayRepository
{
    /**
     * @param ClockDates $clockDates The clock's dates.
     */
    public function __construct(
        private ClockDates $clockDates,
    ) {
    }

    /**
     * @return string The clock's today, `YYYY-MM-DD`.
     */
    public function today(): string
    {
        return $this->clockDates->today();
    }
}

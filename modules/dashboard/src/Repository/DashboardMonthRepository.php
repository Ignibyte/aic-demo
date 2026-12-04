<?php

declare(strict_types=1);

namespace App\Dashboard\Repository;

use App\Dashboard\Entity\MonthSales;

use function intdiv;
use function sprintf;
use function substr;

/**
 * The dashboard's months, worked out from today (#50), as the `dashboard_months` view worked them out from the
 * database's `current_date`: a month some months back by its key (`YYYY-MM`), its first day, and its names on the
 * chart, in English as Postgres's `to_char()` wrote them. The arithmetic is in integers, so no relative date string and
 * no time zone enters it. A repository of its own, so `SalesFigureRepository` takes it as #388 asks.
 */
final readonly class DashboardMonthRepository
{
    /**
     * How many months the chart shows, this one included.
     */
    public const int SHOWN = 12;

    /**
     * Each month's name, January first.
     */
    private const array NAMES = [
        'January', 'February', 'March', 'April', 'May', 'June',
        'July', 'August', 'September', 'October', 'November', 'December',
    ];

    /**
     * @param string $today A day, `YYYY-MM-DD`.
     * @param int    $back  How many months before its month, 0 for its own.
     *
     * @return string That month, `YYYY-MM`.
     */
    public function key(string $today, int $back): string
    {
        $months = (int) substr($today, 0, 4) * 12 + (int) substr($today, 5, 2) - 1 - $back;

        return sprintf('%04d-%02d', intdiv($months, 12), $months % 12 + 1);
    }

    /**
     * @param string $today A day, `YYYY-MM-DD`.
     *
     * @return string The first day of the chart's first month, eleven before today's, `YYYY-MM-DD`.
     */
    public function firstDay(string $today): string
    {
        return $this->key($today, self::SHOWN - 1) . '-01';
    }

    /**
     * @param string $key   A month, `YYYY-MM`.
     * @param bool   $first Whether it is the chart's first month.
     * @param int    $sales How many sales it had.
     *
     * @return MonthSales It on the chart: its short name (`Jun`), its year on the first month and on January, its full
     *                    name (`June 2026`) and its sales.
     */
    public function month(string $key, bool $first, int $sales): MonthSales
    {
        $number = (int) substr($key, 5, 2);
        $name = self::NAMES[$number - 1] ?? '';
        $year = substr($key, 0, 4);
        $note = $first || $number === 1
            ? $year
            : '';

        return new MonthSales(substr($name, 0, 3), $note, $name . ' ' . $year, $sales);
    }
}

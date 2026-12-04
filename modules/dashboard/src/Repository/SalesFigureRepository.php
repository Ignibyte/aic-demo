<?php

declare(strict_types=1);

namespace App\Dashboard\Repository;

use AIC\Database\Contracts\QueryException;
use AIC\Database\Contracts\Row;
use AIC\Entity\Application\EntityStore;
use AIC\Entity\Application\ReportBuckets;
use AIC\Entity\Domain\Aggregate;
use AIC\Entity\Domain\AggregateFunction;
use AIC\Entity\Domain\Comparison;
use AIC\Entity\Domain\Condition;
use AIC\Entity\Domain\DateBucket;
use AIC\Entity\Domain\Grouping;
use App\Dashboard\Entity\Figure;
use App\Dashboard\Entity\MonthSales;
use App\Sales\Entity\SaleTable;
use InvalidArgumentException;

use function usort;

/**
 * The dashboard's figures about the sales (#14, #50), each a report (`EntityTotals::report()`) over sales' exported
 * entity type against the clock's today, as the `dashboard_tiles`, `dashboard_months` and `dashboard_salespeople` views
 * once counted them: this month's and last month's sales and revenue, in one row; the sales of each of the last twelve
 * months, filled by `ReportBuckets::fill()`; and each salesperson's revenue over those months.
 */
final readonly class SalesFigureRepository
{
    /**
     * @param EntityStore              $entityStore              The entity store.
     * @param DashboardMonthRepository $dashboardMonthRepository The months, from today.
     * @param SaleTable                $saleTable                The `sales` entity type, sales'.
     */
    public function __construct(
        private EntityStore $entityStore,
        private DashboardMonthRepository $dashboardMonthRepository,
        private SaleTable $saleTable = new SaleTable(),
    ) {
    }

    /**
     * @param string $today The clock's today.
     *
     * @throws QueryException           When the query fails, or the report gives no row, which it always gives.
     * @throws InvalidArgumentException When the entity type or the report is malformed.
     *
     * @return Row This month's `sales` and `revenue`, and last month's `last_sales` and `last_revenue`; each sum as text.
     */
    public function tiles(string $today): Row
    {
        $thisMonth = $this->month($today, 0);
        $lastMonth = $this->month($today, 1);
        $row = $this->entityStore->query($this->saleTable->type())->totals()->report([], [
            new Aggregate('sales', AggregateFunction::Count, '', $thisMonth),
            new Aggregate('last_sales', AggregateFunction::Count, '', $lastMonth),
            new Aggregate('revenue', AggregateFunction::Sum, 'price', $thisMonth),
            new Aggregate('last_revenue', AggregateFunction::Sum, 'price', $lastMonth),
        ])->first();

        if (!$row instanceof Row) {
            throw new QueryException("The sales' report gave no row.");
        }

        return $row;
    }

    /**
     * @param string $today The clock's today.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type or the report is malformed.
     *
     * @return list<MonthSales> The last twelve months, the oldest first, 0 sales for a month without one.
     */
    public function months(string $today): array
    {
        $firstDay = $this->dashboardMonthRepository->firstDay($today);
        $rows = $this->entityStore->query($this->saleTable->type())
            ->where('sold_on', $firstDay, Comparison::GreaterOrEqual)
            ->totals()
            ->report([new Grouping('month', 'sold_on', DateBucket::Month)], [new Aggregate('sales', AggregateFunction::Count)]);
        $months = [];

        foreach ((new ReportBuckets())->fill($rows, 'month', DateBucket::Month, $firstDay, $today, ['sales' => 0]) as $row) {
            $months[] = $this->monthSales($row, $months === []);
        }

        return $months;
    }

    /**
     * @param string $today The clock's today.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type or the report is malformed.
     *
     * @return list<Figure> Each salesperson's revenue over the last twelve months in whole dollars, the most first, then
     *                      by name.
     */
    public function salespeople(string $today): array
    {
        $rows = $this->entityStore->query($this->saleTable->type())
            ->with('salesperson_id', 'u')
            ->where('sold_on', $this->dashboardMonthRepository->firstDay($today), Comparison::GreaterOrEqual)
            ->totals()
            ->report(
                [new Grouping('name', 'u.name'), new Grouping('salesperson_id', 'salesperson_id')],
                [new Aggregate('amount', AggregateFunction::Sum, 'price')],
            );
        $figures = [];

        foreach ($rows as $row) {
            $figures[] = new Figure($row->string('name'), (int) $row->string('amount'));
        }

        usort($figures, static fn (Figure $one, Figure $other): int => $other->amount <=> $one->amount);

        return $figures;
    }

    /**
     * @param string $today A day, `YYYY-MM-DD`.
     * @param int    $back  How many months before its own.
     *
     * @return list<Condition> A sale in that month: on or after its first day, before the next month's.
     */
    private function month(string $today, int $back): array
    {
        return [
            new Condition('sold_on', $this->dashboardMonthRepository->key($today, $back) . '-01', Comparison::GreaterOrEqual),
            new Condition('sold_on', $this->dashboardMonthRepository->key($today, $back - 1) . '-01', Comparison::LessThan),
        ];
    }

    /**
     * Reads the row through a native `Row` parameter: elephc types a row taken straight from a loop too loosely to pass
     * its columns on (as reports' `ReportRepository` reads its rows).
     *
     * @param Row  $row   A month's row, found or filled.
     * @param bool $first Whether it is the chart's first month.
     *
     * @throws QueryException When a column is missing.
     *
     * @return MonthSales The month on the chart.
     */
    private function monthSales(Row $row, bool $first): MonthSales
    {
        return $this->dashboardMonthRepository->month($row->string('month'), $first, $row->int('sales'));
    }
}

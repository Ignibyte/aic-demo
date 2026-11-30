<?php

declare(strict_types=1);

namespace App\Reports\Repository;

use AIC\Database\Contracts\QueryException;
use AIC\Database\Contracts\Row;
use AIC\Entity\Application\EntityQuery;
use AIC\Entity\Application\EntityStore;
use AIC\Entity\Application\ReportBuckets;
use AIC\Entity\Domain\Aggregate;
use AIC\Entity\Domain\AggregateFunction;
use AIC\Entity\Domain\Comparison;
use AIC\Entity\Domain\DateBucket;
use AIC\Entity\Domain\Grouping;
use App\Reports\Entity\ReportFigure;
use App\Reports\Entity\ReportRange;
use App\Sales\Entity\SaleTable;
use InvalidArgumentException;

use function substr;
use function usort;

/**
 * The sales reports for a range (#21, #50): sales by month and revenue and units by salesperson, each a report
 * (`EntityTotals::report()`) over the sales made in the range, through sales' exported entity type, so the database
 * counts and sums them as the `report_sales` view once let it.
 */
final readonly class SaleFigureRepository
{
    /**
     * Each month's name, January first.
     */
    private const array MONTHS = [
        'January', 'February', 'March', 'April', 'May', 'June',
        'July', 'August', 'September', 'October', 'November', 'December',
    ];

    /**
     * @param EntityStore $entityStore The entity store.
     * @param SaleTable   $saleTable   The `sales` entity type, sales'.
     */
    public function __construct(
        private EntityStore $entityStore,
        private SaleTable $saleTable = new SaleTable(),
    ) {
    }

    /**
     * @param ReportRange $reportRange A range.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type or the report is malformed.
     *
     * @return list<ReportFigure> Every month the range touches, the oldest first, with the sales made in the range and
     *                            their revenue; 0 for none.
     */
    public function months(ReportRange $reportRange): array
    {
        $rows = $this->sold($reportRange)->totals()->report([new Grouping('month', 'sold_on', DateBucket::Month)], [
            new Aggregate('sales', AggregateFunction::Count),
            new Aggregate('revenue', AggregateFunction::Sum, 'price'),
        ]);
        $filled = (new ReportBuckets())->fill($rows, 'month', DateBucket::Month, $reportRange->from, $reportRange->until, [
            'revenue' => '0',
            'sales' => 0,
        ]);
        $figures = [];

        foreach ($filled as $row) {
            $figures[] = $this->month($row);
        }

        return $figures;
    }

    /**
     * @param ReportRange $reportRange A range.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type or the report is malformed.
     *
     * @return list<ReportFigure> Each salesperson who sold in the range, by login, with their name, units and revenue:
     *                            the most revenue first, then by login.
     */
    public function salespeople(ReportRange $reportRange): array
    {
        $rows = $this->sold($reportRange)->with('salesperson_id', 'u')->totals()->report(
            [new Grouping('login', 'u.email'), new Grouping('name', 'u.name')],
            [new Aggregate('units', AggregateFunction::Count), new Aggregate('revenue', AggregateFunction::Sum, 'price')],
        );
        $figures = [];

        foreach ($rows as $row) {
            $figures[] = $this->figure($row, 'login', 'name', 'units', 'revenue');
        }

        usort($figures, static fn (ReportFigure $one, ReportFigure $other): int => $other->amount <=> $one->amount);

        return $figures;
    }

    /**
     * @param Row $row A month's row, found or filled by `ReportBuckets::fill()`.
     *
     * @throws QueryException When a column is missing.
     *
     * @return ReportFigure The month, by its key, with its name, its sales and their revenue.
     */
    private function month(Row $row): ReportFigure
    {
        $month = $row->string('month');
        $label = (self::MONTHS[(int) substr($month, 5, 2) - 1] ?? '') . ' ' . substr($month, 0, 4);

        return new ReportFigure($month, $label, $row->int('sales'), (int) $row->string('revenue'));
    }

    /**
     * @param ReportRange $reportRange A range.
     *
     * @throws InvalidArgumentException When the entity type is malformed.
     *
     * @return EntityQuery The sales made in it.
     */
    private function sold(ReportRange $reportRange): EntityQuery
    {
        return $this->entityStore->query($this->saleTable->type())
            ->where('sold_on', $reportRange->from, Comparison::GreaterOrEqual)
            ->where('sold_on', $reportRange->until, Comparison::LessOrEqual);
    }

    /**
     * Reads the row through a native `Row` parameter: elephc types a row taken straight from a loop over `rows()` too
     * loosely to pass its columns on (as `ReportRepository` reads its rows).
     *
     * @param Row    $row    A report's row.
     * @param string $key    Its key's column.
     * @param string $label  Its label's column.
     * @param string $count  Its count's column.
     * @param string $amount Its sum's column, whole dollars as text.
     *
     * @throws QueryException When a column is missing.
     *
     * @return ReportFigure The line.
     */
    private function figure(Row $row, string $key, string $label, string $count, string $amount): ReportFigure
    {
        return new ReportFigure($row->string($key), $row->string($label), $row->int($count), (int) $row->string($amount));
    }
}

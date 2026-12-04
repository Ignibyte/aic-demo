<?php

declare(strict_types=1);

namespace App\Reports\Repository;

use AIC\Clock\Application\ClockDates;
use AIC\Database\Contracts\QueryException;
use AIC\Database\Contracts\Row;
use AIC\Entity\Application\EntityStore;
use AIC\Entity\Domain\Aggregate;
use AIC\Entity\Domain\AggregateFunction;
use AIC\Entity\Domain\Comparison;
use AIC\Entity\Domain\Grouping;
use App\Inventory\Entity\VehicleTable;
use App\Leads\Entity\LeadTable;
use App\Reports\Entity\DayFigures;
use App\Sales\Entity\SaleTable;
use InvalidArgumentException;

use function array_sum;

/**
 * The daily digest's figures (#20, #50): today's sales and their revenue, the leads that came in by kind, and the
 * vehicles added, each a report or a count against the clock's today, as the `report_day` view once counted them
 * against `current_date`. A lead came in today when its `created_at` is from today's start, in the clock's zone, to
 * tomorrow's.
 */
final readonly class DayFigureRepository
{
    /**
     * @param EntityStore        $entityStore        The entity store.
     * @param ClockDates         $clockDates         The clock's today.
     * @param RangeDayRepository $rangeDayRepository A day's instants.
     * @param VehicleTable       $vehicleTable       The `vehicles` entity type, inventory's.
     * @param SaleTable          $saleTable          The `sales` entity type, sales'.
     * @param LeadTable          $leadTable          The `leads` entity type, leads'.
     */
    public function __construct(
        private EntityStore $entityStore,
        private ClockDates $clockDates,
        private RangeDayRepository $rangeDayRepository,
        private VehicleTable $vehicleTable = new VehicleTable(),
        private SaleTable $saleTable = new SaleTable(),
        private LeadTable $leadTable = new LeadTable(),
    ) {
    }

    /**
     * @throws QueryException           When a query fails, or the sales' report gives no row, which it always gives.
     * @throws InvalidArgumentException When an entity type or a report is malformed.
     *
     * @return DayFigures The clock's today and its figures.
     */
    public function day(): DayFigures
    {
        $today = $this->clockDates->today();
        $sales = $this->entityStore->query($this->saleTable->type())
            ->where('sold_on', $today)
            ->totals()
            ->report([], [new Aggregate('sales', AggregateFunction::Count), new Aggregate('revenue', AggregateFunction::Sum, 'price')])
            ->first();

        if (!$sales instanceof Row) {
            throw new QueryException("The day's sales report gave no row.");
        }

        $leads = $this->leadsOn($today);
        $newStock = $this->entityStore->query($this->vehicleTable->type())->where('added_on', $today)->totals()->count();

        return new DayFigures(
            $today,
            $sales->int('sales'),
            (int) $sales->string('revenue'),
            array_sum($leads),
            $leads['inquiry'] ?? 0,
            $leads['test_drive'] ?? 0,
            $newStock,
        );
    }

    /**
     * @param string $day A day, `YYYY-MM-DD`.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type or the report is malformed.
     *
     * @return array<string, int> The leads that came in that day, in the clock's zone, by their kind.
     */
    private function leadsOn(string $day): array
    {
        $rows = $this->entityStore->query($this->leadTable->type())
            ->where('created_at', $this->rangeDayRepository->start($day), Comparison::GreaterOrEqual)
            ->where('created_at', $this->rangeDayRepository->start($this->rangeDayRepository->next($day)), Comparison::LessThan)
            ->totals()
            ->report([new Grouping('kind', 'kind')], [new Aggregate('leads', AggregateFunction::Count)]);
        $leads = [];

        foreach ($rows as $row) {
            $leads[$row->string('kind')] = $row->int('leads');
        }

        return $leads;
    }
}

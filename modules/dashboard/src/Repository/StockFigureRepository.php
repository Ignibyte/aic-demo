<?php

declare(strict_types=1);

namespace App\Dashboard\Repository;

use AIC\Database\Contracts\QueryException;
use AIC\Database\Contracts\Row;
use AIC\Entity\Application\EntityStore;
use AIC\Entity\Domain\Aggregate;
use AIC\Entity\Domain\AggregateFunction;
use AIC\Entity\Domain\CalendarDay;
use AIC\Entity\Domain\Comparison;
use AIC\Entity\Domain\Condition;
use AIC\Entity\Domain\DaysBetween;
use AIC\Entity\Domain\Grouping;
use App\Dashboard\Entity\Figure;
use App\Inventory\Entity\VehicleTable;
use App\Inventory\Enum\VehicleStatus;
use InvalidArgumentException;

use function usort;

/**
 * The dashboard's figures about the vehicles (#14, #50), each a report (`EntityTotals::report()`) over inventory's
 * exported entity type, as the `dashboard_tiles` and `dashboard_makes` views once counted them: the stock tiles, in one
 * row, and the vehicles not sold per make.
 */
final readonly class StockFigureRepository
{
    /**
     * @param EntityStore  $entityStore  The entity store.
     * @param VehicleTable $vehicleTable The `vehicles` entity type, inventory's.
     */
    public function __construct(
        private EntityStore $entityStore,
        private VehicleTable $vehicleTable = new VehicleTable(),
    ) {
    }

    /**
     * @param string $today The clock's today, which the days on the lot count to.
     *
     * @throws QueryException           When the query fails, or the report gives no row, which it always gives.
     * @throws InvalidArgumentException When the entity type or the report is malformed.
     *
     * @return Row The vehicles `in_stock` and `on_hold`, those `not_sold` and their average `days` on the lot, rounded in
     *             SQL, as text; null for none.
     */
    public function stock(string $today): Row
    {
        $notSold = [new Condition('status', VehicleStatus::Sold->value, Comparison::NotEquals)];
        $row = $this->entityStore->query($this->vehicleTable->type())->totals()->report([], [
            new Aggregate('in_stock', AggregateFunction::Count, '', [new Condition('status', VehicleStatus::InStock->value)]),
            new Aggregate('on_hold', AggregateFunction::Count, '', [new Condition('status', VehicleStatus::OnHold->value)]),
            new Aggregate('not_sold', AggregateFunction::Count, '', $notSold),
            new Aggregate('days', AggregateFunction::Average, new DaysBetween('added_on', new CalendarDay($today)), $notSold),
        ])->first();

        if (!$row instanceof Row) {
            throw new QueryException("The vehicles' report gave no row.");
        }

        return $row;
    }

    /**
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type or the report is malformed.
     *
     * @return list<Figure> The vehicles not sold per make, the most first, then by make.
     */
    public function makes(): array
    {
        $rows = $this->entityStore->query($this->vehicleTable->type())
            ->where('status', VehicleStatus::Sold->value, Comparison::NotEquals)
            ->totals()
            ->report([new Grouping('make', 'make')], [new Aggregate('amount', AggregateFunction::Count)]);
        $figures = [];

        foreach ($rows as $row) {
            $figures[] = new Figure($row->string('make'), $row->int('amount'));
        }

        usort($figures, static fn (Figure $one, Figure $other): int => $other->amount <=> $one->amount);

        return $figures;
    }
}

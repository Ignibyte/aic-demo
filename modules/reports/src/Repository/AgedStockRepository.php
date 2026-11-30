<?php

declare(strict_types=1);

namespace App\Reports\Repository;

use AIC\Clock\Application\ClockDates;
use AIC\Database\Contracts\QueryException;
use AIC\Database\Contracts\Row;
use AIC\Entity\Application\EntityStore;
use AIC\Entity\Domain\Aggregate;
use AIC\Entity\Domain\AggregateFunction;
use AIC\Entity\Domain\CalendarDay;
use AIC\Entity\Domain\Comparison;
use AIC\Entity\Domain\DaysBetween;
use AIC\Entity\Domain\Grouping;
use App\Inventory\Entity\VehicleTable;
use App\Inventory\Enum\VehicleStatus;
use App\Reports\Entity\AgedVehicle;
use InvalidArgumentException;

use function strcmp;
use function trim;
use function usort;

/**
 * The aged vehicles (#20, #50): a report over the vehicles not sold, each with its days on the lot as the database
 * counts them, `DaysBetween(added_on, today)` against the clock's today, as the `report_aged_stock` view once did
 * against `current_date`. A report's groupings come back as text, so the order, the longest first and then by VIN, is
 * sorted here on the days as numbers; the title is joined here too.
 */
final readonly class AgedStockRepository
{
    /**
     * @param EntityStore  $entityStore  The entity store.
     * @param ClockDates   $clockDates   The clock's today.
     * @param VehicleTable $vehicleTable The `vehicles` entity type, inventory's.
     */
    public function __construct(
        private EntityStore $entityStore,
        private ClockDates $clockDates,
        private VehicleTable $vehicleTable = new VehicleTable(),
    ) {
    }

    /**
     * @param int $days The threshold.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type or the report is malformed.
     *
     * @return list<AgedVehicle> The vehicles not sold on the lot more days than the threshold, the longest first, then by
     *                           VIN.
     */
    public function agedStock(int $days): array
    {
        $daysBetween = new DaysBetween('added_on', new CalendarDay($this->clockDates->today()));
        $rows = $this->entityStore->query($this->vehicleTable->type())
            ->where('status', VehicleStatus::Sold->value, Comparison::NotEquals)
            ->totals()
            ->report([
                new Grouping('days', $daysBetween),
                new Grouping('vin', 'vin'),
                new Grouping('year', 'year'),
                new Grouping('make', 'make'),
                new Grouping('model', 'model'),
                new Grouping('trim', 'trim'),
                new Grouping('list_price', 'list_price'),
            ], [new Aggregate('vehicles', AggregateFunction::Count)]);
        $vehicles = [];

        foreach ($rows as $row) {
            $vehicles[] = $this->agedVehicle($row);
        }

        return self::longestFirst($vehicles, $days);
    }

    /**
     * Reads the row through a native `Row` parameter: elephc types a row taken straight from a loop over `rows()` too
     * loosely to pass its columns on (as sales' `SaleChoiceRepository` reads its rows).
     *
     * @param Row $row A row of the aged-stock report: a vehicle's days, VIN, year, make, model, trim and list price.
     *
     * @throws QueryException When a column is missing.
     *
     * @return AgedVehicle The vehicle.
     */
    private function agedVehicle(Row $row): AgedVehicle
    {
        $title = trim($row->string('year') . ' ' . $row->string('make') . ' ' . $row->string('model') . ' ' . $row->string('trim'), ' ');

        return new AgedVehicle($title, $row->string('vin'), (int) $row->string('days'), (int) $row->string('list_price'));
    }

    /**
     * @param list<AgedVehicle> $vehicles The vehicles not sold.
     * @param int               $days     The threshold.
     *
     * @return list<AgedVehicle> Those on the lot more days than it, the longest first, then by VIN.
     */
    private static function longestFirst(array $vehicles, int $days): array
    {
        $aged = [];

        foreach ($vehicles as $vehicle) {
            if ($vehicle->days <= $days) {
                continue;
            }

            $aged[] = $vehicle;
        }

        usort($aged, static function (AgedVehicle $one, AgedVehicle $other): int {
            $byDays = $other->days <=> $one->days;

            return $byDays !== 0
                ? $byDays
                : strcmp($one->vin, $other->vin);
        });

        return $aged;
    }
}

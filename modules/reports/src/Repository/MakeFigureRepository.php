<?php

declare(strict_types=1);

namespace App\Reports\Repository;

use AIC\Database\Contracts\QueryException;
use AIC\Database\Contracts\Row;
use AIC\Entity\Application\EntityStore;
use AIC\Entity\Domain\Comparison;
use App\Inventory\Entity\VehicleTable;
use App\Inventory\Enum\VehicleStatus;
use App\Reports\Entity\ReportFigure;
use App\Reports\Entity\ReportRange;
use App\Sales\Entity\SaleTable;
use InvalidArgumentException;

use function in_array;
use function round;
use function usort;

/**
 * The inventory-by-make report for a range (#21, #50): each make with vehicles on the lot at some time in it. The day a
 * vehicle left falls back to today, which no query says, so it is worked out here from the rows read: its sale's day,
 * or for one marked sold without a sale the day it last changed, in the clock's zone, else today, as the
 * `report_stock` view once worked it out in SQL. The vehicles are read in the database's order of make, so equal
 * counts keep that order.
 */
final readonly class MakeFigureRepository
{
    /**
     * @param EntityStore        $entityStore        The entity store.
     * @param RangeDayRepository $rangeDayRepository Day numbers, and an instant's day.
     * @param VehicleTable       $vehicleTable       The `vehicles` entity type, inventory's.
     * @param SaleTable          $saleTable          The `sales` entity type, sales'.
     */
    public function __construct(
        private EntityStore $entityStore,
        private RangeDayRepository $rangeDayRepository,
        private VehicleTable $vehicleTable = new VehicleTable(),
        private SaleTable $saleTable = new SaleTable(),
    ) {
    }

    /**
     * @param ReportRange $reportRange A range.
     * @param string      $today       The clock's today, which a vehicle still on the lot is counted to.
     *
     * @throws QueryException           When a query fails.
     * @throws InvalidArgumentException When an entity type is malformed.
     *
     * @return list<ReportFigure> Each make with vehicles come by the range's last day and not gone before its first, with
     *                            how many and their average days on the lot, rounded half away from zero: the most
     *                            first, then by make.
     */
    public function makes(ReportRange $reportRange, string $today): array
    {
        $soldOn = $this->soldOn($reportRange);
        $rows = $this->entityStore->query($this->vehicleTable->type())
            ->where('added_on', $reportRange->until, Comparison::LessOrEqual)
            ->orderBy('make')
            ->orderBy('id')
            ->rows();
        $stays = [];

        foreach ($rows as $row) {
            $leftOn = $soldOn[$row->int('id')] ?? $this->leftOn($row, $today);

            if ($leftOn < $reportRange->from) {
                continue;
            }

            $days = $this->rangeDayRepository->number($leftOn) - $this->rangeDayRepository->number($row->string('added_on'));
            $stays[] = ['make' => $row->string('make'), 'days' => $days];
        }

        return $this->byMake($stays);
    }

    /**
     * @param ReportRange $reportRange A range.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type is malformed.
     *
     * @return array<int, string> The day each vehicle on the lot by the range's last day was sold, by the vehicle's id.
     */
    private function soldOn(ReportRange $reportRange): array
    {
        $rows = $this->entityStore->query($this->saleTable->type())
            ->with('vehicle_id', 'v')
            ->where('v.added_on', $reportRange->until, Comparison::LessOrEqual)
            ->rows();
        $soldOn = [];

        foreach ($rows as $row) {
            $soldOn[$row->int('vehicle_id')] = $row->string('sold_on');
        }

        return $soldOn;
    }

    /**
     * @param Row    $row   A vehicle with no sale.
     * @param string $today The clock's today.
     *
     * @throws QueryException When a column is missing.
     *
     * @return string The day it left the lot: for one marked sold, the day it last changed, in the clock's zone; for any
     *                other, today.
     */
    private function leftOn(Row $row, string $today): string
    {
        return $row->string('status') === VehicleStatus::Sold->value
            ? $this->rangeDayRepository->dayOf($row->dateTime('updated_at'))
            : $today;
    }

    /**
     * The makes come from their own list, not the counts' keys: PHP turns a key that is a numeric string into an int,
     * so a make named `300` would come back as one.
     *
     * @param list<array{make: string, days: int}> $stays Each vehicle's make and days on the lot, by make.
     *
     * @return list<ReportFigure> Each make, its vehicles and their average days, the most first.
     */
    private function byMake(array $stays): array
    {
        $makes = [];
        $counts = [];
        $days = [];

        foreach ($stays as $stay) {
            $make = $stay['make'];
            $makes = in_array($make, $makes, true)
                ? $makes
                : [...$makes, $make];
            $counts[$make] = ($counts[$make] ?? 0) + 1;
            $days[$make] = ($days[$make] ?? 0) + $stay['days'];
        }

        $figures = [];

        foreach ($makes as $make) {
            $count = $counts[$make] ?? 1;
            $figures[] = new ReportFigure($make, $make, $count, (int) round(($days[$make] ?? 0) / $count));
        }

        usort($figures, static fn (ReportFigure $one, ReportFigure $other): int => $other->count <=> $one->count);

        return $figures;
    }
}

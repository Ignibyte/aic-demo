<?php

declare(strict_types=1);

namespace App\Holds\Repository;

use AIC\Clock\Application\ClockDates;
use AIC\Database\Contracts\QueryException;
use AIC\Entity\Application\EntityStore;
use App\Holds\Entity\HoldTable;
use App\Holds\Entity\HoldTrace;
use App\Holds\Enum\HoldStatus;
use InvalidArgumentException;

/**
 * A vehicle's holds as its page shows them (#31): the newest first, whatever their status, and their version, which
 * the leads and holds panel polls. Each read joins a hold to its car, its customer and who placed it, and a hold's 48
 * hours are held against the clock (`ClockDates::daysAgo(2)`, #50). It is apart from `HoldRepository` because panels'
 * plugin is built with no arguments and reads through the `EntityStore` it is handed, and placing a hold takes AIC's
 * `Transactions`.
 * Made by `bin/aic make:repository` (AIC #389), then filled in.
 */
final readonly class HoldTraceRepository
{
    /**
     * @param EntityStore       $entityStore       The entity store.
     * @param ClockDates        $clockDates        The clock a hold's 48 hours are held against.
     * @param HoldRowRepository $holdRowRepository Reads a joined row into a hold's trace.
     * @param HoldTable         $holdTable         The holds' entity type.
     */
    public function __construct(
        private EntityStore $entityStore,
        private ClockDates $clockDates,
        private HoldRowRepository $holdRowRepository,
        private HoldTable $holdTable = new HoldTable(),
    ) {
    }

    /**
     * @param string $vin   A vehicle's VIN.
     * @param int    $limit How many to read, at least 1.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type is malformed or the limit is below 1.
     *
     * @return list<HoldTrace> Its newest holds, whatever their status, at most `$limit`, newest first.
     */
    public function forVehicle(string $vin, int $limit): array
    {
        $traces = [];
        $rows = $this->entityStore->query($this->holdTable->type())
            ->with('vehicle_id', 'v')
            ->with('customer_id', 'c', true)
            ->with('placed_by', 'u', true)
            ->where('v.vin', $vin)
            ->orderByDescending('id')
            ->limit($limit)
            ->rows();
        $cutOff = $this->clockDates->daysAgo(2);

        foreach ($rows as $row) {
            $traces[] = $this->holdRowRepository->trace($row, $cutOff);
        }

        return $traces;
    }

    /**
     * @param string $vin A vehicle's VIN.
     *
     * @throws QueryException           When a query fails.
     * @throws InvalidArgumentException When an entity type is malformed.
     *
     * @return string What its holds are now: their count, the newest `updated_at` among them and how many active ones
     *                have passed their time, so a hold placed, released, sold or expired changes it.
     */
    public function version(string $vin): string
    {
        $entityQuery = $this->entityStore->query($this->holdTable->type())
            ->with('vehicle_id', 'v')
            ->where('v.vin', $vin);
        $expired = $this->entityStore->query($this->holdTable->type())
            ->with('vehicle_id', 'v')
            ->where('v.vin', $vin)
            ->where('status', HoldStatus::Active->value);
        $this->holdRowRepository->pastTime($expired, $this->clockDates->daysAgo(2));

        $updated = $entityQuery->totals()->max('updated_at') ?? '';

        return $entityQuery->totals()->count() . '.' . $updated . '.' . $expired->totals()->count();
    }
}

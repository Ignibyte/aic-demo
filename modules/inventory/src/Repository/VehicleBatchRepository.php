<?php

declare(strict_types=1);

namespace App\Inventory\Repository;

use AIC\Database\Contracts\QueryException;
use AIC\Entity\Application\EntityStore;
use AIC\Entity\Application\Transactions;
use AIC\Entity\Domain\Comparison;
use App\Inventory\Entity\BulkEdit;
use App\Inventory\Entity\BulkOutcome;
use App\Inventory\Entity\Vehicle;
use App\Inventory\Entity\VehicleTable;
use App\Inventory\Enum\VehicleStatus;
use Closure;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Throwable;

/**
 * The vehicles a bulk edit acts on (#29), by their VINs, through the entity store: one transaction around the batch,
 * the batch's vehicles read `FOR UPDATE` inside it, so no other write changes them between the checks and the change,
 * and each change made to all of them by one statement; the transaction answers what its work found as a
 * `BulkOutcome` (#388). It also reads them back after the change, for the answer, and gives their ids, by which the
 * bulk edit reads a delete's photos before it and forgets their files after it, as a single delete does (#16).
 */
final readonly class VehicleBatchRepository
{
    /**
     * @param EntityStore          $entityStore          The entity store.
     * @param Transactions         $transactions         Runs the batch and answers what it found.
     * @param VehicleRowRepository $vehicleRowRepository Reads a row into a vehicle.
     * @param VehicleTable         $vehicleTable         The `vehicles` entity type.
     */
    public function __construct(
        private EntityStore $entityStore,
        private Transactions $transactions,
        private VehicleRowRepository $vehicleRowRepository,
        private VehicleTable $vehicleTable = new VehicleTable(),
    ) {
    }

    /**
     * @param Closure(): BulkOutcome $work The batch's reads, checks and writes, made together or not at all.
     *
     * @throws Throwable Whatever the work throws, after the transaction is rolled back.
     *
     * @return BulkOutcome What the work found, once committed.
     */
    public function transaction(Closure $work): BulkOutcome
    {
        $bulkOutcome = $this->transactions->value($work);

        if (!$bulkOutcome instanceof BulkOutcome) {
            throw new LogicException("A bulk edit's work answers a BulkOutcome.");
        }

        return $bulkOutcome;
    }

    /**
     * @param list<string> $vins The batch's VINs, at least one.
     *
     * @throws RuntimeException         When the query fails (`QueryException`), or a stored status is no status.
     * @throws InvalidArgumentException When the list is empty, or the entity type is malformed.
     *
     * @return list<Vehicle> The vehicles that have them, by VIN, each row locked until the transaction ends.
     */
    public function locked(array $vins): array
    {
        $vehicles = [];

        // In VIN order, so two batches that share vehicles lock them in the same order and do not deadlock.
        $rows = $this->entityStore->query($this->vehicleTable->type())
            ->whereIn('vin', $vins)
            ->orderBy('vin')
            ->forUpdate()
            ->rows();

        foreach ($rows as $row) {
            $vehicles[] = $this->vehicleRowRepository->vehicle($row);
        }

        return $vehicles;
    }

    /**
     * @param list<string> $vins The batch's VINs, at least one.
     *
     * @throws RuntimeException         When the query fails (`QueryException`), or a stored status is no status.
     * @throws InvalidArgumentException When the list is empty, or the entity type is malformed.
     *
     * @return list<Vehicle> The vehicles that have them, by VIN, as they stand now.
     */
    public function vehicles(array $vins): array
    {
        $vehicles = [];

        foreach ($this->entityStore->query($this->vehicleTable->type())->whereIn('vin', $vins)->rows() as $row) {
            $vehicles[] = $this->vehicleRowRepository->vehicle($row);
        }

        return $vehicles;
    }

    /**
     * @param BulkEdit $bulkEdit A bulk edit checked for every one of its vehicles, confirmed when it deletes.
     *
     * @throws QueryException           When the statement fails.
     * @throws InvalidArgumentException When it has no VIN, or the entity type is malformed.
     */
    public function apply(BulkEdit $bulkEdit): void
    {
        $entityQuery = $this->entityStore->query($this->vehicleTable->type())->whereIn('vin', $bulkEdit->vins);
        $vehicleStatus = $bulkEdit->vehicleStatus;
        $vehicleLocation = $bulkEdit->vehicleLocation;

        if ($vehicleStatus !== null) {
            $entityQuery->changes()->update(['status' => $vehicleStatus->value]);
        }

        if ($vehicleLocation !== null) {
            $entityQuery->changes()->update(['location' => $vehicleLocation->value]);
        }

        if (!$bulkEdit->deletes()) {
            return;
        }

        // A sold vehicle is kept, as a single delete keeps it; the checks refused one before this was reached.
        $entityQuery->where('status', VehicleStatus::Sold->value, Comparison::NotEquals)->changes()->delete();
    }

    /**
     * @param list<string> $vins The batch's VINs.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When the entity type is malformed.
     *
     * @return list<int> The ids of the vehicles that have them, which their photos refer to.
     */
    public function ids(array $vins): array
    {
        $vehicleIds = [];

        foreach ($this->entityStore->query($this->vehicleTable->type())->whereIn('vin', $vins)->rows() as $row) {
            $vehicleIds[] = $row->int('id');
        }

        return $vehicleIds;
    }
}

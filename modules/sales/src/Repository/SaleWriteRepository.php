<?php

declare(strict_types=1);

namespace App\Sales\Repository;

use AIC\Database\Contracts\QueryException;
use AIC\Database\Contracts\Row;
use AIC\Entity\Application\EntityStore;
use App\Holds\Repository\HoldRepository;
use App\Inventory\Enum\VehicleStatus;
use App\Inventory\Repository\VehicleStatusRepository;
use App\Sales\Entity\Sale;
use App\Sales\Entity\SaleDetails;
use App\Sales\Entity\SaleTable;
use InvalidArgumentException;

/**
 * A sale's two writes as they run inside a transaction (#14): recording a sale and voiding one, each answering the id
 * it wrote, which `SaleRecordRepository` returns from `Transactions::value()` as a `SaleWrite`. Its static closure
 * calls one method on this repository, the shape the native compiler takes for a closure (framework/docs/native.md). A vehicle on
 * hold (#20) sells only to the hold's customer, asked under the vehicle's lock, and that sale ends the hold.
 */
final readonly class SaleWriteRepository
{
    /**
     * @param EntityStore             $entityStore             The entity store.
     * @param VehicleStatusRepository $vehicleStatusRepository Locks and changes the vehicle's status, inventory's.
     * @param HoldRepository          $holdRepository          The vehicle's hold, holds'.
     * @param SaleTable               $saleTable               The `sales` entity type.
     */
    public function __construct(
        private EntityStore $entityStore,
        private VehicleStatusRepository $vehicleStatusRepository,
        private HoldRepository $holdRepository,
        private SaleTable $saleTable = new SaleTable(),
    ) {
    }

    /**
     * Locks the vehicle, gives up when it is gone or sold or held for another customer, inserts the sale unless its
     * vehicle has one, marks the vehicle sold and ends its hold.
     *
     * @param SaleDetails $saleDetails A checked sale.
     *
     * @throws QueryException           When a statement fails.
     * @throws InvalidArgumentException When a value does not fit its field.
     *
     * @return int The new sale's id; 0 when nothing was written.
     */
    public function record(SaleDetails $saleDetails): int
    {
        if (!$this->vehicleStatusRepository->lockSellable($saleDetails->vehicleId)) {
            return 0;
        }

        if ($this->holdRepository->heldForAnother($saleDetails->vehicleId, $saleDetails->customerId)) {
            return 0;
        }

        $id = $this->entityStore->insertIfAbsent($this->saleTable->type(), [
            'customer_id' => $saleDetails->customerId,
            'price' => $saleDetails->price,
            'salesperson_id' => $saleDetails->salespersonId,
            'sold_on' => $saleDetails->soldOn,
            'vehicle_id' => $saleDetails->vehicleId,
        ], 'vehicle_id');

        if ($id === null) {
            return 0;
        }

        $this->vehicleStatusRepository->mark($saleDetails->vehicleId, VehicleStatus::Sold);
        $this->holdRepository->endForSale($saleDetails->vehicleId);

        return $id;
    }

    /**
     * Locks the sale, deletes it and puts its vehicle back in stock; nothing when the sale is gone.
     *
     * @param Sale $sale A recorded sale.
     *
     * @throws QueryException           When a statement fails.
     * @throws InvalidArgumentException When the entity type is malformed.
     *
     * @return int The voided sale's vehicle's id; 0 when the sale was gone.
     */
    public function void(Sale $sale): int
    {
        $row = $this->entityStore->query($this->saleTable->type())->where('id', $sale->id)->forUpdate()->first();

        if (!$row instanceof Row) {
            return 0;
        }

        $vehicleId = $row->int('vehicle_id');
        $this->entityStore->query($this->saleTable->type())->where('id', $sale->id)->changes()->delete();
        $this->vehicleStatusRepository->mark($vehicleId, VehicleStatus::InStock);

        return $vehicleId;
    }
}

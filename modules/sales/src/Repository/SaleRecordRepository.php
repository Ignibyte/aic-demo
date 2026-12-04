<?php

declare(strict_types=1);

namespace App\Sales\Repository;

use AIC\Database\Contracts\QueryException;
use AIC\Entity\Application\Transactions;
use App\Sales\Entity\Sale;
use App\Sales\Entity\SaleDetails;
use App\Sales\Entity\SaleWrite;
use InvalidArgumentException;
use Throwable;

/**
 * One sale at a time (#14): by its id, through `SaleRowRepository`, and the two writes, each one transaction that keeps
 * the vehicle's status in step through inventory's `VehicleStatusRepository`: recording a sale locks the vehicle and
 * marks it sold, and voiding one puts it back in stock. `Transactions::value()` runs each and answers the id it wrote
 * as a `SaleWrite`. A transaction's closure is static and calls one method of the `SaleWriteRepository` it takes as a
 * local, as AIC's own repositories write a closure.
 */
final readonly class SaleRecordRepository
{
    /**
     * @param Transactions        $transactions        Runs each write and answers what it wrote.
     * @param SaleWriteRepository $saleWriteRepository The writes, over the vehicles' statuses and their holds.
     * @param SaleRowRepository   $saleRowRepository   The joined sales, and a row of them read into a sale.
     */
    public function __construct(
        private Transactions $transactions,
        private SaleWriteRepository $saleWriteRepository,
        private SaleRowRepository $saleRowRepository,
    ) {
    }

    /**
     * @param int $id A sale's id.
     *
     * @throws QueryException           When the query fails.
     * @throws InvalidArgumentException When an entity type or a join is malformed.
     *
     * @return Sale|null The sale with it; null when none has it.
     */
    public function find(int $id): ?Sale
    {
        return $this->saleRowRepository->find($id);
    }

    /**
     * @param SaleDetails $saleDetails A checked sale.
     *
     * @throws Throwable When a statement fails; the transaction is rolled back first.
     *
     * @return int|null The new sale's id; null when its vehicle is gone, already sold, has a sale or is held for another
     *                  customer, and nothing changed.
     */
    public function record(SaleDetails $saleDetails): ?int
    {
        $saleWriteRepository = $this->saleWriteRepository;
        $saleWrite = $this->transactions->value(
            static fn (): SaleWrite => new SaleWrite($saleWriteRepository->record($saleDetails)),
        );

        return $saleWrite instanceof SaleWrite && $saleWrite->id !== 0
            ? $saleWrite->id
            : null;
    }

    /**
     * @param Sale $sale A recorded sale.
     *
     * @throws Throwable When a statement fails; the transaction is rolled back first.
     *
     * @return bool Whether it was voided and its vehicle put back in stock; false when it was gone already.
     */
    public function void(Sale $sale): bool
    {
        $saleWriteRepository = $this->saleWriteRepository;
        $saleWrite = $this->transactions->value(
            static fn (): SaleWrite => new SaleWrite($saleWriteRepository->void($sale)),
        );

        return $saleWrite instanceof SaleWrite && $saleWrite->id !== 0;
    }
}

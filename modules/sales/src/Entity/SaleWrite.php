<?php

declare(strict_types=1);

namespace App\Sales\Entity;

/**
 * What a sale's transaction wrote (#14): `SaleRecordRepository` runs the write `SaleWriteRepository` makes through
 * `Transactions::value()`, which answers this value once the transaction has committed.
 */
final readonly class SaleWrite
{
    /**
     * @param int $id The id the transaction wrote: a new sale's, or the vehicle a voided sale named; 0 for nothing.
     */
    public function __construct(
        public int $id,
    ) {
    }
}

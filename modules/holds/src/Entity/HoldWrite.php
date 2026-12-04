<?php

declare(strict_types=1);

namespace App\Holds\Entity;

/**
 * What a hold's transaction wrote (#20): `HoldRepository::place()` runs its write through `Transactions::value()`,
 * which answers this value once the transaction has committed, as sales' `SaleWrite` does.
 */
final readonly class HoldWrite
{
    /**
     * @param int $id The hold the transaction placed; 0 when it wrote nothing.
     */
    public function __construct(
        public int $id,
    ) {
    }
}

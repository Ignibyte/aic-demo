<?php

declare(strict_types=1);

namespace App\Inventory\Entity;

/**
 * What a bulk edit's transaction found (#29): the vehicles it read for update and why any of them was refused, which
 * the work answers through `Transactions::value()` and the bulk edit reads once the transaction has committed. No
 * refusal means the change was written.
 */
final readonly class BulkOutcome
{
    /**
     * @param list<Vehicle>         $vehicles The vehicles the transaction read, by VIN, before any change.
     * @param array<string, string> $refusals Why each refused VIN was refused; empty when the change was written.
     */
    public function __construct(
        public array $vehicles,
        public array $refusals,
    ) {
    }
}

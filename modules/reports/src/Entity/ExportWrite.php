<?php

declare(strict_types=1);

namespace App\Reports\Entity;

/**
 * What an export's transaction wrote (#21): `ExportPosts` stores the export and queues its job in one
 * `Transactions::value()`, whose closure answers this, so the new export's id comes back once the transaction has
 * committed.
 */
final readonly class ExportWrite
{
    /**
     * @param int $id The export the transaction stored.
     */
    public function __construct(
        public int $id,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace App\Leads\Entity;

/**
 * What recording a lead wrote (#18), as the value its transaction answers: `LeadRepository` runs the write in
 * `Transactions::value()` (AIC #388), which commits and returns it.
 */
final readonly class LeadWrite
{
    /**
     * @param int $id The new lead's id.
     */
    public function __construct(
        public int $id,
    ) {
    }
}

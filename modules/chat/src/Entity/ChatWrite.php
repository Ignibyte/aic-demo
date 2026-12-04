<?php

declare(strict_types=1);

namespace App\Chat\Entity;

/**
 * What a chat's transaction wrote (#32), as the value it answers: `ChatRepository::written()` runs the work in
 * `Transactions::value()` (AIC #388), which commits and returns it, as leads' `LeadWrite` does.
 */
final readonly class ChatWrite
{
    /**
     * @param int $written The new chat's id, the message's seq, or 1 for a chat ended; 0 when nothing was written.
     */
    public function __construct(
        public int $written,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace App\Inventory\Entity;

/**
 * The audit of a bulk edit (#29), which each active sales manager finds in their inbox: who did what, each vehicle by
 * title and VIN, and the list it links to. `BulkAuditNotices` writes it and sends it.
 */
final readonly class BulkAudit
{
    /**
     * @param string $subject The audit's subject (`Bulk edit: Set 3 vehicles to On hold.`).
     * @param string $body    The audit's text: who did what, each vehicle on a line, and the list's link.
     */
    public function __construct(
        public string $subject,
        public string $body,
    ) {
    }
}
